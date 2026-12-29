import { createHmac } from 'node:crypto';
import { expect } from '@playwright/test';
import { test } from './fixtures';

async function providerEvent(page, demo, state, deliveries = 1) {
    const key = demo.query('SELECT call_key FROM live_calls');
    const timestamp = Math.floor(Date.now() / 1000).toString();
    const data = JSON.stringify({
        account: 'qa',
        call_key: key,
        provider_id: 'fake-' + key,
        state,
        occurred_at: new Date().toISOString(),
    });
    const signature = createHmac('sha256', demo.hookSecret)
        .update(timestamp + '.' + data)
        .digest('hex');
    for (let delivery = 0; delivery < deliveries; delivery++) {
        const response = await page.request.post(demo.url + '/webhooks/calls', {
            data,
            headers: {
                'Content-Type': 'application/json',
                'X-Call-Timestamp': timestamp,
                'X-Call-Signature': signature,
            },
        });
        expect(response.status()).toBe(204);
    }
}

async function dial(page, row) {
    await row.getByRole('button', { name: 'Dial', exact: true }).click();
    const dialog = page.getByRole('dialog', { name: 'Live call' });
    await dialog.getByRole('button', { name: 'Start call' }).click();
    await expect(dialog).toContainText('Ringing');
    return dialog;
}

test('the calls queue explains when live dialing is unavailable', async ({ page, session }) => {
    await session.signIn('sam');
    await page.goto('/calls');
    await expect(page.getByRole('main')).toContainText('Live dialing unavailable');
});

test.describe('live dialing with the test provider', () => {
    test.use({ testCalling: true });

    test('a missed scheduled call and duplicate event produce one history entry and one callback', async ({
        page,
        session,
        demo,
    }) => {
        await session.signIn('sam');
        await page.goto('/calls?view=followups&staff=2&due=today');
        const main = page.getByRole('main');
        const jo = main.getByRole('listitem').filter({ hasText: 'Jo Park' });
        const dialog = await dial(page, jo);
        await providerEvent(page, demo, 'no_answer', 2);
        await expect(dialog).toContainText('No answer', { timeout: 10000 });
        await dialog.getByLabel('Call notes').fill('Try again tomorrow morning');
        await dialog.getByLabel('Schedule callback').check();
        await dialog.getByLabel('Callback date and time').fill('2027-01-16T11:00');
        await dialog.getByRole('button', { name: 'Save follow-up' }).click();
        await expect(dialog).toHaveCount(0);
        await expect(jo).toHaveCount(0);
        expect(demo.query('SELECT COUNT(*) FROM live_calls')).toBe('1');
        expect(
            demo.query("SELECT COUNT(*) FROM tasks WHERE lead_id=3 AND kind='call' AND state='open'"),
        ).toBe('1');
        await main.getByLabel('Due date').selectOption('future');
        await expect(jo).toContainText('Jan 16, 2027');
        await expect(jo).toContainText('11:00 AM');
        await expect(jo).toContainText(/Dialer\s*·\s*No answer/);
        await jo.getByRole('link', { name: 'Jo Park' }).click();
        await main.getByRole('button', { name: 'Timeline', exact: true }).click();
        const history = main.locator('summary').filter({ hasText: 'Dialer' });
        await expect(history).toHaveCount(1);
        await expect(history).toContainText('No answer');
        await history.click();
        await expect(main.locator('details[open]').getByText('Try again tomorrow morning')).toBeVisible();
    });

    test('the assigned rep can dial from the contact and schedule after refreshing a completed call', async ({
        page,
        session,
        demo,
    }) => {
        demo.query('UPDATE leads SET owner_id=1 WHERE id=3');
        await session.signIn('sam');
        await page.goto('/contacts/3');
        const main = page.getByRole('main');
        const dialog = await dial(page, main);
        await providerEvent(page, demo, 'busy');
        await expect(dialog).toContainText('Busy', { timeout: 10000 });
        await page.goto('/deals/3');
        await main.getByRole('button', { name: 'Add call follow-up' }).click();
        await dialog.getByLabel('Schedule callback').check();
        await dialog.getByLabel('Callback date and time').fill('2027-01-18T13:00');
        await dialog.getByRole('button', { name: 'Save follow-up' }).click();
        await expect(dialog).toHaveCount(0);
        await expect(main.locator('#open')).toContainText('Jan 18, 2027');
        expect(demo.query('SELECT task_id FROM live_calls')).toBe('1');
        expect(
            demo.query("SELECT count(*) FROM tasks WHERE lead_id=3 AND state='open' AND kind='call'"),
        ).toBe('1');
    });

    test('an active call outside the current queue still supports one follow-up', async ({
        page,
        session,
        demo,
    }) => {
        await session.signIn('sam');
        await page.goto('/calls?view=followups&staff=2&due=today');
        const main = page.getByRole('main');
        const dialog = await dial(page, main.getByRole('listitem').filter({ hasText: 'Jo Park' }));
        await dialog.getByRole('button', { name: 'Minimize' }).click();
        await page.goto('/calls?view=cold&staff=2');
        await main.getByRole('button', { name: 'View call' }).click();
        await providerEvent(page, demo, 'no_answer');
        await expect(dialog).toContainText('No answer', { timeout: 10000 });
        await dialog.getByLabel('Schedule callback').check();
        await dialog.getByLabel('Callback date and time').fill('2027-01-16T12:00');
        await dialog.getByRole('button', { name: 'Save follow-up' }).click();
        await expect(dialog).toHaveCount(0);
        await expect(main.getByRole('button', { name: 'View call' })).toHaveCount(0);
        expect(
            demo.query("SELECT count(*) FROM tasks WHERE lead_id=3 AND kind='call' AND state='open'"),
        ).toBe('1');
        expect(demo.query('SELECT count(*) FROM live_calls WHERE callback_task_id IS NOT NULL')).toBe('1');
    });

    test('a cold call can be resumed after refresh and ended without dialing twice', async ({
        page,
        session,
        demo,
    }) => {
        await session.signIn('sam');
        await page.goto('/calls?view=cold&staff=2&sort=desc');
        const rae = page.getByRole('main').getByRole('listitem').filter({ hasText: 'Rae Lin' });
        const dialog = await dial(page, rae);
        await dialog.getByRole('button', { name: 'Close', exact: true }).click();
        await expect(dialog).toHaveCount(0);
        await page.reload();
        await rae.getByRole('button', { name: 'View call' }).click();
        await expect(dialog).toContainText('Ringing');
        await providerEvent(page, demo, 'connected');
        await expect(dialog).toContainText('Connected', { timeout: 10000 });
        await dialog.getByRole('button', { name: 'End call' }).click();
        await expect(dialog).toContainText('Completed');
        expect(demo.query('SELECT COUNT(*) FROM live_calls')).toBe('1');
        expect(
            demo.query(
                "SELECT COUNT(*) FROM live_calls WHERE actor_id=2 AND lead_id=4 AND state='completed' AND connected_at IS NOT NULL AND ended_at IS NOT NULL",
            ),
        ).toBe('1');
    });
});
