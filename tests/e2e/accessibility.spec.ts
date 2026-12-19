import { test, expect, type Page } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';

// Accessibility: WCAG 2.2 level AA, checked with axe-core on the public pages, the portal and pages of the admin interface,
// at phone and desktop size (both projects of playwright.config.ts). docs/development/guidelines.md, section 3.
const TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'];

// Known exceptions – the only place for them. Each names the rule of axe-core, the part of the page (a CSS selector as
// axe reports it, matched as a substring; empty: anywhere) and why it is accepted for now. Remove an entry when it is fixed.
// December 2026: the first violation found, the contrast of white text on the Kasmin green of the
// buttons, was fixed in resources/css/app.css). Form: { rule: 'color-contrast', target: '.some-class', reason: '…' }.
// An exception may name the element by its markup instead (html, matched as a substring): axe reports the shortest selector that
// is unique on the page, so the same element has another target on another page (review of package 19b: the filter button on the
// outgoing payments was reported as ".fi-force-enabled").
const EXCEPTIONS: { rule: string; target: string; html?: string; reason: string }[] = [
    { rule: 'label-content-name-mismatch', target: 'button[title="Filter"]', html: '<button title="Filter" aria-label="Filter"', reason: 'filter button of Filament tables (vendor markup): its visible text is the count badge, its name "Filter"' },
    { rule: 'label-content-name-mismatch', target: 'button[title="Filtern"]', html: '<button title="Filtern" aria-label="Filtern"', reason: 'the same button in German' },
];

type Violation = { id: string; impact?: string | null; help: string; nodes: { target: unknown[]; html: string }[] };

function excepted(rule: string, target: string, html: string): boolean {
    return EXCEPTIONS.some((e) => e.rule === rule && (target.includes(e.target) || (e.html !== undefined && html.includes(e.html))));
}

// Runs axe-core on the page as it is now and fails with a readable list (rule, impact, element) of every violation
// that is not a known exception.
async function expectAccessible(page: Page, what: string) {
    await page.waitForLoadState('networkidle');
    const results = await new AxeBuilder({ page }).withTags(TAGS).analyze();
    const found = (results.violations as Violation[]).flatMap((v) => v.nodes
        .map((n) => ({ target: n.target.map(String).join(' '), html: n.html }))
        .filter((n) => !excepted(v.id, n.target, n.html))
        .map((n) => `${v.id} (${v.impact ?? 'n/a'}): ${v.help} – ${n.target} – ${n.html.slice(0, 160)}`));
    expect.soft(found, `accessibility of ${what}`).toEqual([]);
}

async function login(page: Page, link: string) {
    await page.goto(new URL(link).pathname);
    await page.locator('form button').first().click();
    await page.waitForURL(/\/(admin|portal)/);
}

test('public pages: start page, login, code page, sign-up, public form and calendar', async ({ page }) => {
    test.setTimeout(90_000);
    await page.goto('/');
    await expectAccessible(page, 'the start page');

    await page.goto('/login');
    await expectAccessible(page, 'the login page');
    await page.locator('input[type=email]').fill('nobody@example.org');
    await page.locator('button[type=submit], form button').first().click();
    await expect(page).toHaveURL(/\/login\/code/);
    await expectAccessible(page, 'the code page');

    await page.goto('/f/sign-up');
    await expectAccessible(page, 'the sign-up for legal guardians');

    // A public form: the second link of the start page (the demo data switches the sign-up form on). Without it the test
    // fails instead of leaving the form out without a word: a page that is not checked is not accessible by test.
    await page.goto('/');
    const form = page.locator('[data-start] a').nth(1);
    await expect(form, 'the start page links a public form (demo data)').toHaveCount(1);
    await form.click();
    await expect(page).toHaveURL(/\/f\/[a-z0-9-]+$/);
    await expectAccessible(page, 'a public form');
    // The form with the error messages of the server: sent empty, without the checks of the browser.
    await page.locator('form').last().evaluate((f) => f.setAttribute('novalidate', ''));
    await page.locator('form button').last().click();
    await page.waitForLoadState('load');
    await expectAccessible(page, 'a public form with errors');

    await page.goto('/calendar');
    await expectAccessible(page, 'the public calendar');
});

// Needs one login link of a demo legal guardian per project (created by the CI job): KASMIN_A11Y_PORTAL_DESKTOP and
// KASMIN_A11Y_PORTAL_PHONE. Skipped when not set.
test('portal: overview, a child, profile and emergency contacts', async ({ page }, testInfo) => {
    test.setTimeout(90_000);
    const link = process.env[`KASMIN_A11Y_PORTAL_${testInfo.project.name.toUpperCase()}`];
    test.skip(!link, 'no login link given');

    await login(page, link as string);
    await expect(page).toHaveURL(/\/portal/);
    await expectAccessible(page, 'the portal');
    // The legal guardian of the demo data has children: a missing child page fails the test instead of being left out.
    const children = page.locator('a[href*="/portal/children/"]');
    await expect(children.first(), 'the portal links a child (demo data)').toBeVisible();
    const child = await children.first().getAttribute('href');
    expect(child, 'the link of the child').toBeTruthy();
    for (const path of [child as string, '/portal/profile', '/portal/emergency-contacts']) {
        const response = await page.goto(new URL(path, page.url()).pathname);
        expect(response?.status(), path).toBe(200);
        expect(new URL(page.url()).pathname, `${path}: no redirect away from the portal`).toMatch(/^\/portal/);
        await expectAccessible(page, path);
    }
});

// Needs one login link of an administrator per project (created by the CI job): KASMIN_A11Y_ADMIN_DESKTOP and
// KASMIN_A11Y_ADMIN_PHONE. Skipped when not set.
// Package 19: the overview of the chart of accounts, the view to edit it (drag and drop with buttons for the keyboard) and the
// opening balance sheet. Package 19b: the list of the bookings (origin symbols, debit and credit to unfold, "Record a booking"),
// a section with tabs (Bank) and the booking period at the top of the menu. Package 20: the templates of invoices and letters
// and the editor of the standard invoice (1, made by the migration): blocks with buttons to move them, the preview, its notes.
// N11: the functions of the global settings, mails that wait for an approval, letters to print, expense claims.
const ADMIN_PAGES = ['', '/people', '/people/create', '/events', '/invoices', '/settings/organisation', '/accounts', '/accounts/edit', '/accounting/opening-balance',
    '/journal-entries', '/outgoing-payments', '/document-templates', '/document-templates/1/edit', '/settings/global', '/held-mails', '/letters', '/expense-claims'];

// Pages with many texts in our own views: the tasks, the status of the system, backups, reports and sums.
const DARK_PAGES = ['', '/people', '/system', '/backups', '/reports', '/accounting/opening-balance', '/settings/global'];

test('admin interface: dashboard, lists and forms', async ({ page }, testInfo) => {
    test.setTimeout(180_000);
    const link = process.env[`KASMIN_A11Y_ADMIN_${testInfo.project.name.toUpperCase()}`];
    test.skip(!link, 'no login link given');

    await login(page, link as string);
    // The lists of an event are a tab of it (N11, 44).
    await page.goto('/admin/events');
    const lists = new URL((await page.locator('a[href$="/lists"]').first().getAttribute('href')) as string).pathname.replace('/admin', '');
    for (const path of [...ADMIN_PAGES, lists]) {
        const response = await page.goto('/admin' + path);
        expect(response?.status(), path).toBe(200);
        expect(new URL(page.url()).pathname, 'no redirect to the login').toBe('/admin' + path);
        await expectAccessible(page, '/admin' + path);
    }

    // The dark theme, which the admin interface takes over from the device: our own views bring their colours along.
    await page.emulateMedia({ colorScheme: 'dark' });
    for (const path of DARK_PAGES) {
        await page.goto('/admin' + path);
        await expect(page.locator('html'), 'the dark theme is on').toHaveClass(/\bdark\b/);
        await expectAccessible(page, '/admin' + path + ' in the dark theme');
    }
});
