import { test, expect, type Locator, type Page } from '@playwright/test';

// The dashboard is arranged with the mouse, the keyboard and – on a phone – with the menu of each block; every change is stored at once and can be
// taken back. The CI instance is English. Needs one login link of an administrator per project: KASMIN_DASHBOARD_DESKTOP and
// KASMIN_DASHBOARD_PHONE. Skipped when not set. Both may run at the same time as the same person: the computer arranges the personal area, the phone
// the general one, and each leaves the standard behind.

const areaOf = (project: string) => (project === 'phone' ? 'general' : 'personal');

async function start(page: Page, project: string) {
    const link = process.env[`KASMIN_DASHBOARD_${project.toUpperCase()}`];
    test.skip(!link, 'no login link given');
    await page.goto(new URL(link as string).pathname);
    await page.locator('form button').first().click();
    await page.waitForURL(/\/admin/);
    await page.getByRole('button', { name: 'Arrange dashboard' }).click();
    await expect(page.locator('[data-arranging]')).toBeVisible();

    const area = page.locator(`[data-dashboard-area="${areaOf(project)}"]`);
    const block = (type: string) => area.locator(`[data-type="${type}"]`);
    const order = () => area.locator('[data-block]').evaluateAll((all) => all.map((e) => (e as HTMLElement).dataset.type));
    const saved = (change: () => Promise<unknown>) => Promise.all([page.waitForResponse((r) => /livewire.*update/.test(r.url()) && r.ok()), change()]);
    const add = async (type: string) => {
        await area.getByRole('button', { name: 'Add a block' }).click();
        await page.locator(`[data-add="${type}"]`).click();
        await expect(block(type)).toBeVisible();
        await expect(page.locator('.fi-modal-window')).toBeHidden();
    };
    const done = async () => {
        await page.locator('[data-arranging]').getByRole('button', { name: 'Done' }).click();
        await expect(page.locator('[data-arranging]')).toBeHidden();
    };
    const reset = area.getByRole('button', { name: 'Restore the standard' });
    const restore = async () => {
        await reset.click();
        await page.locator('.fi-modal-window button[type="submit"]').click();
        await expect(reset).toBeHidden();
    };
    if (await reset.isVisible()) {
        await restore(); // left behind by a run that failed
    }

    return { area, block, order, saved, add, done, restore };
}

/** "Undo" of the message about a move, not of the one before it (a block was added), which is just closing. */
const undoMove = (page: Page) => page.locator('.fi-no-notification').filter({ has: page.getByText('Saved', { exact: true }) }).getByRole('button', { name: 'Undo' });

/**
 * Types a note and waits until the block itself says that it is saved: just after the page was opened other blocks still load, so an answer of the
 * server alone may be theirs. Alpine removes x-cloak when it is ready; what was typed before would not be saved.
 */
async function write(notes: Locator, text: string) {
    await expect(notes.locator('[x-cloak]')).toHaveCount(0);
    await notes.locator('textarea').fill(text);
    await notes.locator('textarea').blur();
    await expect(notes.getByText('Saved', { exact: true })).toBeVisible();
}

/** Writes a note, opens the page again and looks: it is there, nothing overlaps and nothing scrolls sideways. */
async function note(page: Page, { area, block }: Awaited<ReturnType<typeof start>>) {
    const field = block('notes').locator('textarea');
    await write(block('notes'), 'Key at the caretaker');
    await page.reload();
    await expect(field).toHaveValue('Key at the caretaker');
    await expect(page.locator('.kasmin-block-loading')).toHaveCount(0);
    const boxes = await area.locator('[data-block]').evaluateAll((all) => all.map((e) => e.getBoundingClientRect().toJSON()));
    for (const [i, a] of boxes.entries()) {
        for (const b of boxes.slice(i + 1)) {
            expect(a.left < b.right - 1 && b.left < a.right - 1 && a.top < b.bottom - 1 && b.top < a.bottom - 1).toBe(false);
        }
    }
    expect(await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)).toBeLessThanOrEqual(0);
    await page.getByRole('button', { name: 'Arrange dashboard' }).click();
}

test('blocks are moved and resized with the keyboard and the mouse', async ({ page }, testInfo) => {
    test.skip(testInfo.project.name !== 'desktop', 'a phone has one column');
    test.setTimeout(90_000);
    const dashboard = await start(page, testInfo.project.name);
    const { block, order, saved } = dashboard;
    await expect.poll(async () => (await order()).slice(0, 2)).toEqual(['tasks', 'events']);

    // The handle and the arrow keys; the focus stays on the handle.
    const grip = block('events').locator('.kasmin-grip');
    await grip.focus();
    await saved(() => page.keyboard.press('ArrowLeft'));
    await expect.poll(async () => (await order()).slice(0, 2)).toEqual(['events', 'tasks']);
    await expect(grip).toBeFocused();
    await undoMove(page).click();
    await expect.poll(async () => (await order()).slice(0, 2)).toEqual(['tasks', 'events']);

    // The corner gives the block a height of its own, the handle carries it to the right edge.
    await block('tasks').scrollIntoViewIfNeeded();
    const drag = async (from: string, dx: number, dy: number) => {
        const box = await block('tasks').locator(from).boundingBox();
        await page.mouse.move(box!.x + 8, box!.y + 8);
        await page.mouse.down();
        await page.mouse.move(box!.x + 8 + dx / 2, box!.y + 8 + dy / 2, { steps: 4 });
        await page.mouse.move(box!.x + 8 + dx, box!.y + 8 + dy, { steps: 4 });
        await page.mouse.up();
    };
    await saved(() => drag('.kasmin-resize', 5, 120));
    await expect(block('tasks')).not.toHaveAttribute('data-fit', /.*/);
    await saved(() => drag('.kasmin-grip', 900, 0));
    await expect(block('tasks')).toHaveAttribute('data-x', '8');

    await dashboard.add('notes');
    await dashboard.done();

    // The same note open twice: the second window does not overwrite what the first one wrote, and keeps what was typed in it.
    const other = await page.context().newPage();
    await other.goto('/admin');
    const second = other.locator('[data-dashboard-area="personal"] [data-type="notes"]');
    await expect(second.locator('textarea')).toHaveValue('');
    await write(block('notes'), 'First window');
    await expect(second.locator('[x-cloak]')).toHaveCount(0);
    await second.locator('textarea').fill('Second window');
    await second.locator('textarea').blur();
    await expect(second.locator('blockquote')).toHaveText('First window');
    await expect(second.locator('textarea')).toHaveValue('Second window');
    await second.getByRole('button', { name: 'Save my text' }).click();
    await expect(second.getByText('Saved', { exact: true })).toBeVisible();
    await other.reload();
    await expect(second.locator('textarea')).toHaveValue('Second window');
    await other.close();
    await page.reload();

    await note(page, dashboard);
    await dashboard.restore();
    await expect(block('notes')).toHaveCount(0);
});

test('on a phone the menu of a block moves it, and what administrators put into the general area appears', async ({ page }, testInfo) => {
    test.skip(testInfo.project.name !== 'phone', 'the menu for one column');
    test.setTimeout(90_000);
    const dashboard = await start(page, testInfo.project.name);
    const { block, order, saved } = dashboard;
    await dashboard.add('todo');
    await dashboard.add('notes');
    expect(await order()).toEqual(['todo', 'notes']);
    await block('notes').locator('.kasmin-block-menu button').first().click();
    await saved(() => block('notes').locator('[data-do="earlier"]').click());
    await expect.poll(order).toEqual(['notes', 'todo']);
    await undoMove(page).click();
    await expect.poll(order).toEqual(['todo', 'notes']);

    await dashboard.done();
    await note(page, dashboard);
    await dashboard.restore();
    expect(await order()).toEqual([]);
});
