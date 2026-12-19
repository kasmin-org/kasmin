import { test, expect, type Page } from '@playwright/test';

// Feedback round 02e: the filters at the top of the tab Lists of an event are searchable selects (combobox). Typing filters the
// options, the keyboard (arrow keys, Enter, Escape) and a tap on the phone choose one, and only an entry of the list can
// be chosen. Needs one login link of an administrator per project: KASMIN_COMBOBOX_DESKTOP and KASMIN_COMBOBOX_PHONE.

async function login(page: Page, project: string) {
    const link = process.env[`KASMIN_COMBOBOX_${project.toUpperCase()}`];
    test.skip(!link, 'no login link given');
    await page.goto(new URL(link as string).pathname);
    await page.locator('form button').first().click();
    await page.waitForURL(/\/admin/);
}

test('the list of an event is chosen by typing, with the keyboard or by tapping', async ({ page }, testInfo) => {
    await login(page, testInfo.project.name);
    // The lists are a tab of the event, one click from the list of events.
    await page.goto('/admin/events');
    await page.goto((await page.locator('a[href$="/lists"]').first().getAttribute('href')) as string);
    const field = page.locator('#kasmin-combobox-list');
    const options = page.locator('#kasmin-combobox-list-list [role="option"]');
    const before = await field.inputValue();

    // Opening shows every list; typing the name of the last one leaves it as the first match.
    await field.click();
    await expect(field).toHaveAttribute('aria-expanded', 'true');
    const count = await options.count();
    expect(count).toBeGreaterThan(1);
    const target = ((await options.nth(count - 1).textContent()) ?? '').trim();
    await field.fill(target);
    await expect(options.first()).toHaveText(target);
    if (testInfo.project.name === 'phone') {
        await options.first().tap();
    } else {
        await page.keyboard.press('Enter');
    }
    await expect(field).toHaveValue(target);
    await expect(field).toHaveAttribute('aria-expanded', 'false');
    await page.waitForURL(/list=/);

    // Text that matches nothing cannot be chosen: Escape puts the chosen entry back.
    await field.click();
    await field.fill('zzzz-nothing');
    await expect(options).toHaveCount(0);
    await page.keyboard.press('Escape');
    await expect(field).toHaveValue(target);
    expect(target).not.toBe(before);

    // The page does not scroll sideways on the phone with the list open.
    await field.click();
    const wide = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(wide).toBeLessThanOrEqual(0);
});
