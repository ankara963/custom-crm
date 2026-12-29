import { expect } from '@playwright/test';

export async function activities(page, session, demo) {
    await session.signIn('sam');
    const main = page.getByRole('main');
    const today = main.getByRole('link', { name: /Today.s Calls/i });
    await today.click();
    await expect(page).toHaveURL(/\/calls\?.*due=today/);
    const jo = main.getByRole('listitem').filter({ hasText: 'Jo Park' });
    await expect(jo).toContainText('10:00 AM');
    await jo.getByRole('button', { name: 'Log call' }).click();
    const panel = page.getByRole('dialog', { name: 'Log call' });
    const field = (name) => panel.getByLabel(name, { exact: true });
    const save = panel.getByRole('button', { name: 'Save' });
    await expect(field('Direction')).toBeFocused();
    await field('Outcome').selectOption('No answer');
    await save.click();
    await expect(field('Next step')).toBeFocused();
    await expect(field('Outcome')).toHaveValue('No answer');
    await field('Next step').selectOption('callback');
    await field('Due date and time').fill('2027-01-16T10:00');
    await expect(field('Assignee')).toHaveValue('2');
    await save.click();
    await expect(panel).toHaveCount(0);
    await expect(jo).toHaveCount(0);
    await page.reload();
    await expect(main.getByRole('listitem')).toHaveCount(0);
    expect(demo.query("SELECT COUNT(*) FROM tasks WHERE lead_id = 3 AND kind='call' AND state='open'")).toBe(
        '1',
    );
    expect(demo.query("SELECT COUNT(*) FROM interactions WHERE task_id = 1 AND outcome='No answer'")).toBe(
        '1',
    );

    await main.getByLabel('Due date').selectOption('future');
    await expect(jo).toContainText('Jan 16, 2027');
    await expect(jo).toContainText('No answer');
    await expect(jo).toContainText('Sam');
    const selected = page.url();
    await jo.getByRole('link', { name: 'Jo Park' }).click();
    await expect(page).toHaveURL(/\/leads\/3\?.*task=\d+/);
    await page.reload();
    const logged = main.locator('#interactions');
    await expect(logged).toContainText('No answer');
    await expect(logged).toContainText('Recorded by Sam');
    await expect(logged).toContainText('Jan 15, 2027');
    await main.getByRole('button', { name: 'Timeline', exact: true }).click();
    const attempt = main.locator('summary').filter({ hasText: 'Call logged' });
    await expect(attempt).toHaveCount(1);
    await expect(attempt).toContainText('Sam');
    await expect(attempt).toContainText('Jan 15, 2027');
    await expect(attempt).toContainText('No answer');
    await expect(attempt).toContainText('Next call Jan 16');
    await attempt.click();
    await expect(main.getByRole('link', { name: /Open interaction/ })).toBeVisible();
    await main.getByRole('button', { name: 'Info', exact: true }).click();
    await expect(logged).toContainText('No answer');
    await page.getByRole('link', { name: 'Back to Calls' }).click();
    await expect(page).toHaveURL(selected);
    await expect(jo.getByRole('link', { name: 'Jo Park' })).toBeFocused();

    await main.getByLabel('Queue', { exact: true }).selectOption('cold');
    await expect(page).toHaveURL(/view=cold/);
    await main.getByLabel('Sort', { exact: true }).selectOption('desc');
    const rae = main.getByRole('listitem').filter({ hasText: 'Rae Lin' });
    await rae.getByRole('button', { name: 'Schedule call' }).click();
    const schedule = page.getByRole('dialog', { name: 'Schedule' });
    await schedule.getByLabel('Subject').fill('First call for Rae');
    await schedule.getByLabel('Due date and time').fill('2027-01-15T15:00');
    await schedule.getByRole('button', { name: 'Save' }).click();
    await expect(rae).toHaveCount(0);
    await page.goto('/');
    await today.click();
    await expect(rae).toContainText('First call for Rae');
    await expect(jo).toHaveCount(0);
    await session.signOut();
}
