import { test, expect } from '@playwright/test';

// Needs one login link of an administrator per project (created by the CI job, which switches the second factor off in
// its throwaway instance): KASMIN_ADMIN_DESKTOP and KASMIN_ADMIN_PHONE. Skipped when not set. The job also switches every
// function on (functions-on.php): the pages of one that is off answer 403.
const pages = ['', '/reports', '/privacy', '/audit-events', '/api-tokens', '/webhooks/create', '/import/people',
    '/people', '/events', '/invoices', '/payments', '/mailings', '/automations', '/automation-runs', '/settings/organisation', '/settings/invoices', '/settings/accounting', '/settings/global', '/system', '/backups', '/updates',
    '/duplicates', '/notifications', '/mail-templates', '/outgoing-mails', '/bad-addresses', '/archived-invoices', '/refunds', '/groups', '/forms', '/roles', '/membership-types',
    '/journal-entries', '/periods', '/organisations', '/supplier-invoices', '/fixed-assets', '/outgoing-payments', '/accounting/reports', '/accounting/reports?report=cash',
    '/cost-centers', '/funds', '/expense-claims', '/accounting/deposits', '/accounting/opening-balance', '/accounting/money', '/accounts',
    '/letters', '/held-mails', '/settings/newsletter', '/public-forms', '/public-submissions', '/calendar', '/person-fields', '/event-series', '/document-templates', '/mail-accounts', '/import-batches', '/webhooks',
    '/accounting/reports?report=assets', '/accounting/reports?report=budget', '/accounting/reports?report=payables', '/accounting/reports?report=fixed_assets', '/accounting/reports?report=journal'];

test('admin pages load without errors, styled and without horizontal scrolling', async ({ page }, testInfo) => {
    test.setTimeout(300_000);
    const link = process.env[`KASMIN_ADMIN_${testInfo.project.name.toUpperCase()}`];
    test.skip(!link, 'no login link given');
    const errors: string[] = [];
    page.on('pageerror', (e) => errors.push(e.message));

    await page.goto(new URL(link as string).pathname);
    await page.locator('form button').first().click();
    await page.waitForURL(/\/(admin|portal)/);
    // The lists of an event are a tab of it.
    await page.goto('/admin/events');
    const lists = new URL((await page.locator('a[href$="/lists"]').first().getAttribute('href')) as string).pathname.replace('/admin', '');
    for (const path of [...pages, lists, lists + '?list=attendance', lists + '?list=emergency']) {
        const response = await page.goto('/admin' + path);
        expect(response?.status(), path).toBe(200);
        const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
        expect(overflow, `horizontal scrolling on ${path}`).toBeLessThanOrEqual(0);
    }
    expect(errors).toEqual([]);

    // Opening a form is no change: no floating "Save", and no question before leaving. The e-mail sending page has password fields.
    await page.goto('/admin/people');
    const person = new URL((await page.locator('a[href*="/admin/people/"][href$="/edit"]').first().getAttribute('href')) as string).pathname.replace('/admin', '');
    for (const path of ['/mail-accounts', person, '/people/create', '/events/create', '/mailings/create', '/groups/create', '/webhooks/create', '/settings/global', '/settings/organisation', '/settings/invoices', '/settings/accounting', '/settings/newsletter']) {
        await page.goto('/admin' + path);
        await page.waitForTimeout(1500); // the floating "Save" compares every 600 ms
        await expect(page.locator('[data-floating-save-button]'), path).toBeHidden();
        const asks = await page.evaluate(() => !window.dispatchEvent(new Event('beforeunload', { cancelable: true })));
        expect(asks, `question before leaving ${path}`).toBe(false);
    }

    // The admin theme contains the utility classes of Kasmin's own views, e.g. the labels of the checks in the system status.
    await page.goto('/admin/system');
    const value = page.locator('span.text-xs.font-semibold').first();
    await expect(value).toBeVisible();
    expect(await value.evaluate((e) => Number(getComputedStyle(e).fontWeight))).toBeGreaterThanOrEqual(600);
});
