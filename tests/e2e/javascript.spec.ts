import { test, expect } from '@playwright/test';

// 0.45: the admin interface needs JavaScript. Without it, the login on the way to the admin interface and every page of the
// admin interface are covered by a notice; the login for the portal only shows a hint and stays usable.
test.describe('without JavaScript', () => {
    test.use({ javaScriptEnabled: false });

    test('the way to the admin interface is covered by a notice, the login for the portal is not', async ({ page }) => {
        await page.goto('/admin');
        await page.waitForURL(/\/login/);
        const notice = page.locator('[data-needs-javascript]');
        await expect(notice).toBeVisible();
        await expect(notice).toContainText(/JavaScript/);
        await expect(page.locator('input[name=email]')).toBeHidden();

        await page.context().clearCookies();
        await page.goto('/login');
        await expect(page.locator('[data-needs-javascript]')).toHaveCount(0);
        await expect(page.locator('[data-needs-javascript-hint]')).toBeVisible();
        await expect(page.locator('input[name=email]')).toBeVisible();
    });

    // What a script shows as soon as it is needed has to be there without one: the name of "another person" and the texts of choices.
    test('a form of the portal has every field', async ({ page }, testInfo) => {
        const link = process.env[`KASMIN_NOJS_${testInfo.project.name.toUpperCase()}`];
        test.skip(!link, 'no login link given');
        await page.goto(new URL(link as string).pathname);
        await page.locator('form button').first().click();
        await expect(page).toHaveURL(/\/portal/);
        await page.goto((await page.locator('a[href*="/portal/children/"]').first().getAttribute('href')) as string);
        const forms = await page.locator('a[href*="/forms/"]').evaluateAll((links) => [...new Set(links.map((a) => (a as HTMLAnchorElement).href))]);
        expect(forms.length).toBeGreaterThan(0);
        let persons = 0;
        for (const url of forms) {
            await page.goto(url);
            for (const field of await page.locator('input[name^="other["], [data-choice-text] textarea').all()) {
                await expect(field).toBeVisible();
                await expect(field).toBeEnabled();
                persons += (await field.getAttribute('name'))?.startsWith('other[') ? 1 : 0;
            }
        }
        expect(persons).toBeGreaterThan(0);
    });
});
