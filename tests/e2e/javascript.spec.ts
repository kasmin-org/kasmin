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
});
