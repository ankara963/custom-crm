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
        const lookup = request.url().endsWith('/records');
        if (!lookup) calls.push(request.method());
        return route.fulfill({
            json: {
                status: 200,
                cursor: null,
                data: check
                    ? { connected: true, configured: true, from: 'team@example.test' }
                    : lookup
                      ? []
                      : { value: [] },
            },
        });
    });
    const button = (name) => page.getByRole('button', { name, exact: true });
    await button('Timeline').click();
    await page.getByLabel('Activity origin').selectOption('Manual');
    await button('Send email').click();
    await expect(page.getByRole('dialog', { name: 'New message' })).toBeVisible();
    await expect(page.locator('#mail-to')).toHaveValue(/@example\.test$/);
    await expect(page).toHaveURL(/\/leads\/3$/);
    await expect(page.locator('#mail-to')).toHaveAttribute('readonly', '');
    await expect(page.getByRole('dialog')).not.toContainText('Simulate');
    await expect(page.getByRole('dialog')).toContainText('Deal #3');
    await expect(page.getByLabel('Subject', { exact: true })).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(button('Send email')).toBeFocused();
    await expect(page.getByLabel('Activity origin')).toHaveValue('Manual');
    await page.goto('/contacts/1');
    await button('Emails').click();
    await button('Send email').click();
    await expect(page.locator('#mail-to')).toHaveValue(/@example\.test$/);
    await expect(page).toHaveURL(/\/contacts\/1$/);
    await expect(page.getByRole('dialog')).toContainText('Contact only');
    await button('Cancel').click();
    await expect(button('Send email')).toBeFocused();
    await page.reload();
    await expect(page.getByRole('dialog')).toHaveCount(0);
    expect(calls).not.toContain('POST');
});

test('the Emails tab keeps two jobs separate and only previews linked Outlook mail for an admin', async ({
    page,
    session,
    demo,
}) => {
    demo.query("UPDATE leads SET contact_id=3, name='Jo Park', email='jo@example.test' WHERE id=2");
    demo.query("UPDATE deals SET contact_id=3, name='Second job' WHERE id=2");
    demo.seedOutlook();
    const requests = [];
    await page.route('**/outlook/api/**', (route) => {
        const url = new URL(route.request().url());
        requests.push(url);
        const data = url.pathname.endsWith('/check')
            ? { connected: true, configured: true, from: 'team@example.test' }
            : {
                  id: 'mail+1/=',
                  direction: 'inbound',
                  from: { emailAddress: { address: 'jo@example.test' } },
                  destinations: ['jo@example.test'],
                  subject: 'Availability',
                  body: { content: 'Thursday works.' },
                  outreach: {
                      name: 'Jo Park',
                      lead_id: 3,
                      contact_id: 3,
                      deal_id: 3,
                      version: 'qa',
                      email: 'jo@example.test',
                  },
              };
        return route.fulfill({ json: { data, cursor: null, status: 200 } });
    });
    const button = (name) => page.getByRole('button', { name, exact: true });
    const panel = page.getByRole('region', { name: 'Emails', exact: true });
    const dialog = page.getByRole('dialog');
    await session.signIn('sam');
    await page.goto('/contacts/3');
    await button('Emails').click();
    await expect(button('Send email')).toHaveCount(0);
    await expect(panel).not.toContainText('Outlook');
    await button('Log email').click();
    await dialog.getByRole('button', { name: /Deal #2/ }).click();
    await expect(dialog).toContainText('Deal #2');
    await dialog.getByLabel('Subject').fill('Earlier conversation');
    await dialog.getByLabel('Outcome').fill('Requested details');
    await dialog.getByLabel('Summary').fill('Fictional conversation.');
    await button('Save').click();
    await expect(panel).toContainText('Earlier conversation');
    await panel.getByRole('button', { name: /Earlier conversation/ }).click();
    await expect(panel).toContainText('Fictional conversation.');
    await expect(button('Reply')).toHaveCount(0);
    await panel.getByLabel('Filter emails by job').selectOption('3');
    await expect(panel).not.toContainText('Earlier conversation');
    await session.signOut();

    await session.signIn('alex');
    await page.goto('/deals/3');
    await button('Emails').click();
    await expect(button('This deal')).toHaveAttribute('aria-pressed', 'true');
    await expect(panel).toContainText('Outlook message');
    await expect(panel).not.toContainText('Earlier conversation');
    await button('All contact emails').click();
    await expect(panel).toContainText('Earlier conversation');
    await panel.getByLabel('Email source').selectOption('Outlook');
    await expect(panel).not.toContainText('Earlier conversation');
    expect(requests).toHaveLength(0);
    await button('This deal').click();
    await panel.getByRole('button', { name: /Outlook message/ }).click();
    await expect(panel).toContainText('Thursday works.');
    expect(requests).toHaveLength(1);
    expect(requests[0].searchParams.get('lead_id')).toBe('3');
    expect(requests[0].searchParams.get('event_id')).toBeTruthy();
    for (const width of [1440, 1024, 720, 390, 320]) {
        await page.setViewportSize({ width, height: 800 });
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
    }
    await button('Reply').scrollIntoViewIfNeeded();
    await shot(page, 'record-emails-phone');
    await button('Reply').click();
    await expect(dialog).toContainText('Deal #3');
    await expect(dialog.getByLabel('Message', { exact: true })).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(button('Reply')).toBeFocused();
    await expect(page).toHaveURL(/\/deals\/3$/);
    await expect(panel.getByLabel('Email source')).toHaveValue('Outlook');
    await expect(panel).toContainText('Thursday works.');
    await page.setViewportSize({ width: 1440, height: 900 });
    await shot(page, 'record-emails-desktop');
});

test('contact composition stays contact-only until a rep picks one specific job for the send', async ({
    page,
    session,
    demo,
}) => {
    demo.query("UPDATE leads SET contact_id=3, name='Jo Park', email='jo@example.test' WHERE id=2");
    demo.query("UPDATE deals SET contact_id=3, name='Second job' WHERE id=2");
    const writes = [];
    const customer = { email: 'jo@example.test', name: 'Jo Park', contact_id: 3 };
    await page.route('**/outlook/api/**', (route) => {
        const request = route.request();
        const operation = new URL(request.url()).pathname.split('/').at(-1);
        function ok(data, extra = {}) {
            return route.fulfill({ json: { data, cursor: null, status: 200, ...extra } });
        }
        if (operation === 'check')
            return ok({ from: 'team@example.test', configured: true, connected: true });
        if (operation === 'records') {
            expect(request.postDataJSON()).toEqual({ contact_id: 3 });
            return ok(
                [2, 3].map((id) => ({
                    ...customer,
                    lead_id: id,
                    deal_id: id,
                    version: String(id).repeat(64),
                    service: id === 2 ? 'Second job' : 'First job',
                })),
            );
        }
        writes.push({ operation, ...request.postDataJSON() });
        return ok(null, { status: 202, event_id: 14 });
    });
    await session.signIn('alex');
    await page.goto('/contacts/3');
    const button = (name) => page.getByRole('button', { name, exact: true });
    const dialog = page.getByRole('dialog');
    await button('Emails').click();
    const filter = page.getByLabel('Email source');
    await filter.selectOption('Outlook');
    await button('Send email').click();
    const association = dialog.getByLabel('Record email on');
    await expect(association).toHaveValue('');
    await expect(dialog.getByRole('link', { name: /Contact only/ })).toHaveAttribute('href', '/contacts/3');
    await association.selectOption('2');
    await dialog.getByLabel('Subject', { exact: true }).fill('Follow-up on your second job');
    await dialog.getByLabel('Message', { exact: true }).fill('Thanks for your time.');
    await button('Review email').click();
    await expect(dialog.getByRole('link', { name: /Deal #2/ })).toHaveAttribute('href', '/deals/2');
    expect(writes).toEqual([]);
    await button('Confirm send').click();
    await expect(dialog.getByRole('heading', { name: 'Accepted by Outlook' })).toBeVisible();
    expect(writes).toHaveLength(1);
    expect(writes[0]).toMatchObject({
        operation: 'send',
        to: ['jo@example.test'],
        outreach: { lead_id: 2, version: '2'.repeat(64) },
    });
    await button('Done').click();
    await expect(button('Send email')).toBeFocused();
    await expect(page).toHaveURL(/\/contacts\/3$/);
    await expect(filter).toHaveValue('Outlook');
    await button('Send email').click();
    await expect(association).toHaveValue('');
    await expect(dialog.getByLabel('Subject', { exact: true })).toHaveValue('');
    await button('Cancel').click();
    expect(writes).toHaveLength(1);
});
