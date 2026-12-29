import { expect } from '@playwright/test';
import { test, shot } from './fixtures';

test('Outlook access follows the admin gate and missing credentials keep the mailbox closed', async ({
    page,
    session,
}) => {
    await session.signIn('sam');
    const nav = page.getByRole('link', { name: 'Outlook', exact: true });
    await expect(nav).toHaveCount(0);
    expect(
        (await page.request.get('/outlook/api/check', { headers: { Accept: 'application/json' } })).status(),
    ).toBe(403);
    await session.signOut();
    await session.signIn('alex');
    await nav.click();
    await expect(page.getByRole('heading', { name: 'Mailbox disconnected' })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Compose' })).toHaveCount(0);
    await page.getByRole('button', { name: 'Test connection' }).click();
    await expect(page.getByRole('link', { name: 'Mailbox setup' })).toBeVisible();
    await expect(page.getByText('OUTLOOK_FORWARDER_API_KEY', { exact: true })).toHaveCount(0);
    await shot(page, 'outlook-disconnected');
    await page.getByRole('link', { name: 'Mailbox setup' }).click();
    await expect(page.getByText('OUTLOOK_FORWARDER_API_KEY', { exact: true })).toBeVisible();
    await expect(page.getByText(/cannot undo/i).first()).toBeVisible();
    await shot(page, 'outlook-setup');
    await page.goto('/outlook');
    await page.setViewportSize({ width: 360, height: 780 });
    await expect(page.getByRole('button', { name: 'Test connection' })).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(360);
});

test('a lead can open an addressed Outlook draft without sending mail', async ({ page, session }) => {
    await session.signIn('alex');
    await page.goto('/leads/3');
    const calls = [];
    await page.route('**/outlook/api/**', (route) => {
        const request = route.request();
        const check = request.url().endsWith('/check');
        calls.push(request.method());
        return route.fulfill({
            json: {
                status: 200,
                cursor: null,
                data: check ? { connected: true, configured: true } : { value: [] },
            },
        });
    });
    await page.getByRole('link', { name: 'Compose in Outlook' }).click();
    await expect(page.getByRole('dialog', { name: 'New message' })).toBeVisible();
    await expect(page.locator('#mail-to')).toHaveValue(/@example\.test$/);
    await expect(page).toHaveURL(/\/outlook\?lead=3$/);
    await expect(page.locator('#mail-to')).toHaveAttribute('readonly', '');
    await expect(page.getByRole('dialog')).not.toContainText('Simulate');
    await expect(page.getByText(/real calendar/i)).toBeVisible();
    await page.goto('/contacts/1');
    await page.getByRole('link', { name: 'Compose in Outlook' }).click();
    await expect(page.locator('#mail-to')).toHaveValue(/@example\.test$/);
    await expect(page).toHaveURL(/\/outlook\?contact=1$/);
    expect(calls).not.toContain('POST');
});
