import { test, expect, type Page } from '@playwright/test';

// 02d: the top bar of the admin interface fits on every common screen width – the areas never scroll sideways, the
// search shrinks to a button where it would not fit, and the logo leads to the dashboard. The CI instance is English
// (the longer names for the areas in most places); German was checked by hand with the same widths.
// Needs one login link of an administrator per project: KASMIN_NAV_DESKTOP and KASMIN_NAV_PHONE. Skipped when not set.

async function login(page: Page, project: string) {
    const link = process.env[`KASMIN_NAV_${project.toUpperCase()}`];
    test.skip(!link, 'no login link given');
    await page.goto(new URL(link as string).pathname);
    await page.locator('form button').first().click();
    await page.waitForURL(/\/admin/);
}

const overflow = (page: Page) => page.evaluate(() => {
    const areas = document.querySelector('[data-areas]') as HTMLElement;
    const bar = document.querySelector('.fi-topbar') as HTMLElement;
    const end = document.querySelector('.fi-topbar-end') as HTMLElement;
    return {
        areas: areas.scrollWidth - areas.clientWidth,
        bar: bar.scrollWidth - bar.clientWidth,
        // The areas end before the search, the bell and the user menu start.
        overlap: areas.getBoundingClientRect().right - end.getBoundingClientRect().left,
        page: document.documentElement.scrollWidth - window.innerWidth,
    };
});

test('the top bar fits on computer screens and the search opens from its button', async ({ page }, testInfo) => {
    test.skip(testInfo.project.name !== 'desktop', 'computer widths');
    test.setTimeout(120_000);
    await login(page, testInfo.project.name);

    for (const width of [1024, 1280, 1366, 1440, 1920]) {
        await page.setViewportSize({ width, height: 900 });
        await page.goto('/admin/people');
        const o = await overflow(page);
        expect(o.areas, `areas scroll at ${width} px`).toBeLessThanOrEqual(0);
        expect(o.bar, `top bar scrolls at ${width} px`).toBeLessThanOrEqual(0);
        expect(o.overlap, `areas run into the search at ${width} px`).toBeLessThanOrEqual(0);
        expect(o.page, `page scrolls at ${width} px`).toBeLessThanOrEqual(0);
        // No entry for the dashboard at the top: the logo leads to it.
        await expect(page.locator('[data-areas] a')).not.toContainText(['Dashboard']);
        await expect(page.locator('.fi-topbar a:has(img[data-brand])')).toHaveAttribute('href', /\/admin$/);

        const toggle = page.locator('[data-search-toggle]');
        const field = page.locator('.fi-topbar input[type="search"]');
        if (width < 1440) {
            await expect(toggle).toBeVisible();
            await toggle.click();
            await expect(field).toBeFocused();
            expect((await field.boundingBox())?.width ?? 0).toBeGreaterThan(200);
            await page.locator('main h1').first().click();
            await expect(toggle).toBeVisible();
            // The keyboard shortcut opens the collapsed field as well.
            await page.keyboard.press('Control+k');
            await expect(field).toBeFocused();
            expect((await field.boundingBox())?.width ?? 0).toBeGreaterThan(200);
        } else {
            await expect(toggle).toBeHidden();
            await expect(field).toBeVisible();
        }
    }

    // An area with a usual number of pages fits on a laptop screen without a scroll bar on the left.
    await page.setViewportSize({ width: 1366, height: 768 });
    await page.goto('/admin/events');
    const nav = await page.locator('.fi-sidebar-nav').evaluate((e) => e.scrollHeight - e.clientHeight);
    expect(nav, 'left navigation of the events scrolls at 1366 × 768').toBeLessThanOrEqual(0);
});

test('on the phone the dashboard is in the menu and the top bar does not scroll', async ({ page }, testInfo) => {
    test.skip(testInfo.project.name !== 'phone', 'phone width');
    await login(page, testInfo.project.name);
    await page.goto('/admin/people');
    const bar = await page.locator('.fi-topbar').evaluate((e) => e.scrollWidth - e.clientWidth);
    expect(bar).toBeLessThanOrEqual(0);
    await page.locator('.fi-topbar-open-sidebar-btn').click();
    const dashboard = page.locator('[data-areas-menu] a[href$="/admin"]');
    await expect(dashboard).toBeVisible();
    await dashboard.click();
    await page.waitForURL(/\/admin$/);
});
