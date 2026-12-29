import { expect } from '@playwright/test';
import { test, shot } from './fixtures';

test('Review every paused activity, cancel safely and restore once on mobile', async ({
    page,
    session,
    demo,
}) => {
    await session.signIn('sam');
    await page.goto('/leads/4');
    const dialog = page.getByRole('dialog');
    const button = (name) => page.getByRole('button', { name, exact: true });
    const save = (name) => dialog.getByRole('button', { name, exact: true });
    for (const [subject, kind] of [
        ['Call one', 'call'],
        ['Call two', 'call'],
        ['Review file', 'task'],
    ]) {
        await button('Schedule').click();
        await dialog.getByLabel('Activity type').selectOption(kind);
        await dialog.getByLabel('Subject').fill(subject);
        await dialog.getByLabel('Due date and time').fill('2027-01-16T11:00');
        await save('Save').click();
        await expect(dialog).toHaveCount(0);
    }
    await button('Park lead').click();
    await dialog.getByLabel('Reason for parking').fill('Customer request');
    await save('Confirm and park').click();
    await page.setViewportSize({ width: 390, height: 844 });
    for (const canceled of [true, false]) {
        await button('Restore lead').click();
        await expect(dialog).toContainText('Review file');
        await expect(dialog).toContainText('3 activities will be canceled');
        await dialog.getByLabel(/Resume Call one/).check();
        await dialog.getByLabel('New call date and time').fill('2027-01-17T09:00');
        await dialog.getByLabel('Next action').fill('Review service');
        await save('Review restore').click();
        await expect(dialog).toContainText('2 activities will be canceled');
        await expect(dialog).toContainText('Call two');
        await expect(dialog).toContainText('Jan 16, 2027');
        await expect(dialog).toContainText('Sam');
        await shot(page, 'restore-review');
        expect(await dialog.evaluate((el) => el.scrollWidth <= el.clientWidth)).toBe(true);
        if (canceled) {
            await save('Cancel').click();
            await expect(dialog).toHaveCount(0);
            expect(demo.query("SELECT COUNT(*) FROM tasks WHERE lead_id=4 AND state='paused'")).toBe('3');
        } else {
            await save('Restore lead').click();
            await expect(dialog).toHaveCount(0);
        }
    }
    expect(demo.query("SELECT COUNT(*) FROM tasks WHERE lead_id=4 AND state='canceled'")).toBe('2');
    expect(demo.query("SELECT COUNT(*) FROM tasks WHERE lead_id=4 AND state='open'")).toBe('2');
});

test('Contact changes reach the queue and the call history distinguishes the recorder', async ({
    page,
    session,
}) => {
    await session.signIn('alex');
    await page.goto('/contacts/3');
    const dialog = page.getByRole('dialog');
    const button = (name) => page.getByRole('button', { name, exact: true });
    await button('Edit profile').click();
    await dialog.getByLabel('Phone', { exact: true }).fill('2025550196');
    await dialog.getByLabel('Email', { exact: true }).fill('new@example.test');
    await dialog.getByRole('button', { name: 'Save changes' }).click();
    await expect(dialog).toHaveCount(0);
    await page.goto('/deals/3');
    await expect(page.getByRole('main')).toContainText('new@example.test');
    await expect(page.getByRole('main')).toContainText('Original inquiry email');
    await button('Emails').click();
    await expect(button('Log email')).toBeVisible();
    await button('Demo tools').click();
    await button('Simulate email').click();
    await expect(dialog.getByLabel('Fictional recipient')).toHaveValue('new@example.test');
    await page.keyboard.press('Escape');
    await page.goto('/calls?staff=2&due=today');
    await expect(page.getByRole('main')).toContainText('2025550196');
    await button('Log call').click();
    await expect(dialog).toContainText('2025550196');
    await expect(dialog.getByLabel('Performed by')).toHaveValue('2');
    await expect(dialog).toContainText('Recorded by Alex');
    await dialog.getByLabel('Outcome').selectOption('Connected');
    await dialog.getByRole('button', { name: 'Save' }).click();
    await expect(dialog).toHaveCount(0);
    await page.goto('/leads/3');
    await button('Timeline').click();
    const summary = page.locator('summary').filter({ hasText: 'Call logged' });
    await expect(summary).toContainText('Performed by Sam');
    await expect(summary).toContainText('Recorded by Alex');
    await shot(page, 'outreach-history');
});
