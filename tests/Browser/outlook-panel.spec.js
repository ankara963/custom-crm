import { expect } from '@playwright/test';
import { test, shot } from './fixtures';

const button = (scope, name) => scope.getByRole('button', { name, exact: true });
const person = (address, name) => ({ emailAddress: { address, name } });
const png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';
const subject = 'Discuss options with Jo';
const rowName = 'Appointment request';

async function openPanel(page, session, demo, unknown = false) {
    const message = {
        id: 'office1',
        direction: 'inbound',
        parentFolderId: 'inbox',
        subject: rowName,
        isRead: true,
        from: unknown ? person('casey@example.test', 'Casey Jordan') : person('jo@example.test', 'Jo Park'),
        toRecipients: [person('team@example.test', 'Team')],
        receivedDateTime: '2027-01-15T16:45:00Z',
        body: { content: 'Can we speak about my quote tomorrow?' },
        hasAttachments: !unknown,
    };
    const file = { id: 'att1', name: 'test-pixel.png', contentType: 'image/png', size: 68 };
    if (!unknown) message.files = [file];
    const observed = [];
    await page.route('**/outlook/api/**', (route) => {
        const request = route.request();
        const operation = new URL(request.url()).pathname.split('/').at(-1);
        const ok = (data) => route.fulfill({ json: { data, status: 200, cursor: null } });
        if (operation === 'check')
            return ok({
                connected: true,
                configured: true,
                from: 'team@example.test',
                account: 'office',
                aliases: [],
                sync: { last_success: null, failed: false },
            });
        if (operation === 'folders')
            return ok({ value: [{ id: 'inbox', displayName: 'Inbox', unreadItemCount: 0 }] });
        if (operation === 'messages') return ok({ value: [message] });
        if (operation === 'message') return ok(message);
        if (operation === 'attachments') return ok({ value: [file] });
        if (operation === 'attachment') return ok({ ...file, contentBytes: png });
        if (operation === 'reminders') return ok([]);
        if (operation === 'links') return ok([unknown ? 'unlinked' : 'deal']);
        if (operation === 'context') {
            expect(request.postDataJSON()).toEqual({ message_id: message.id });
            const next = demo.query(
                "SELECT subject FROM tasks WHERE lead_id=3 AND state='open' ORDER BY due_at LIMIT 1",
            );
            const linked = unknown
                ? null
                : {
                      name: 'Jo Park',
                      email: 'jo@example.test',
                      phone: '+1 202 555 0103',
                      contact_id: 3,
                      lead_id: 3,
                      deal_id: 3,
                      url: '/deals/3',
                      label: 'Credit card relief · #3',
                      owner: 'Sam',
                      owner_id: 2,
                      stage: 'Pending',
                      next: next
                          ? {
                                subject: next,
                                assignee_id: 2,
                                due_at: next === subject ? '2027-01-16T15:15:00Z' : '2027-01-20T15:00:00Z',
                            }
                          : null,
                  };
            return ok({
                linked,
                blocked: false,
                matches: [],
                addresses: [message.from.emailAddress.address],
                revision: 'f'.repeat(64),
            });
        }
        observed.push(operation);
        return route.fulfill({ status: 404, json: { message: 'Unexpected operation' } });
    });
    await session.signIn('alex');
    await page.goto('/outlook');
    const row = page.getByRole('button', { name: new RegExp(rowName) });
    const reader = page.getByRole('article', { name: 'Message details' });
    const panel = page.getByRole('complementary', { name: 'CRM details' });
    await row.click();
    await expect(reader).toContainText('Can we speak about my quote tomorrow?');
    return { row, reader, panel, observed, dialog: page.getByRole('dialog') };
}

test('CRM details keeps the selected message through real note and callback saves and a phone round trip', async ({
    page,
    session,
    demo,
}) => {
    await page.setViewportSize({ width: 1360, height: 900 });
    demo.query("UPDATE tasks SET due_at='2027-01-20 15:00:00' WHERE lead_id=3 AND state='open'");
    const { row, reader, panel, dialog, observed } = await openPanel(page, session, demo);
    await expect(panel.getByRole('link', { name: /Open deal/ })).toHaveAttribute(
        'href',
        '/deals/3?return_to=/outlook',
    );
    await expect(panel).toContainText('Owner · Sam');
    await expect(panel).toContainText('Pending');
    await button(panel, 'Add note').click();
    await dialog.getByLabel('Note', { exact: true }).fill('Discuss the preferred appointment time.');
    await button(dialog, 'Save').click();
    await expect(dialog).toHaveCount(0);
    await expect(row).toHaveAttribute('aria-current', 'true');
    expect(
        demo.query(
            "SELECT count(*) FROM interactions WHERE kind='note' AND lead_id=3 AND summary='Discuss the preferred appointment time.'",
        ),
    ).toBe('1');
    await button(panel, 'Schedule follow-up').click();
    await dialog.getByLabel('Activity type').selectOption('call');
    await dialog.getByLabel('Subject').fill(subject);
    await dialog.getByLabel('Assignee').selectOption('2');
    await dialog.getByLabel('Due date and time').fill('2027-01-16T10:15');
    await button(dialog, 'Save').click();
    await expect(panel).toContainText(subject);
    await expect(row).toHaveAttribute('aria-current', 'true');
    expect(
        demo.query(
            "SELECT count(*) FROM tasks WHERE kind='call' AND lead_id=3 AND assignee_id=2 AND state='open' AND subject='Discuss options with Jo' AND due_at='2027-01-16 15:15:00'",
        ),
    ).toBe('1');
    await expect(reader).toContainText(rowName);
    await shot(page, 'outlook-linked-job');
    await page.reload();
    await expect(panel).toContainText(subject);
    await page.setViewportSize({ width: 320, height: 740 });
    await button(reader, 'CRM details').click();
    await expect(panel).toContainText(subject);
    await expect(panel.getByRole('heading', { name: 'CRM details' })).toBeFocused();
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(320);
    await shot(page, 'outlook-linked-phone');
    await button(panel, 'Back to message').click();
    await expect(reader).toContainText(rowName);
    await button(reader, 'Back to messages').click();
    await expect(row).toBeVisible();
    expect(observed).toEqual([]);
});

test('unknown senders prefill only the reviewed identity and leave the inbox unchanged on cancel', async ({
    page,
    session,
    demo,
}) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    const before = demo.query('SELECT count(*) FROM leads');
    const { panel, row, dialog, observed } = await openPanel(page, session, demo, true);
    await expect(panel.getByLabel('Find record')).toBeVisible();
    await button(panel, 'Create lead').click();
    await expect(dialog.getByLabel(/Full name/)).toHaveValue('Casey Jordan');
    await expect(dialog.getByLabel('Email', { exact: true })).toHaveValue('casey@example.test');
    await expect(dialog.getByLabel('Phone', { exact: true })).toHaveValue('');
    await button(dialog, 'Close lead form').click();
    await expect(dialog).toHaveCount(0);
    await expect(row).toHaveAttribute('aria-current', 'true');
    expect(demo.query('SELECT count(*) FROM leads')).toBe(before);
    expect(observed).toEqual([]);
});

test('saving an Outlook file requires an explicit category and preserves the chosen linked job', async ({
    page,
    session,
    demo,
}) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    const { reader, dialog, row, observed } = await openPanel(page, session, demo);
    await button(reader, 'Save to client').click();
    await expect(dialog).toContainText('Save to Jo Park');
    await expect(dialog.getByLabel('File category')).toHaveValue('');
    expect(demo.query('SELECT count(*) FROM client_documents')).toBe('0');
    await dialog.getByLabel('File category').selectOption('credit');
    await dialog.getByLabel('Link to').selectOption('3');
    await button(dialog, 'Upload file').click();
    await expect(dialog).toHaveCount(0);
    expect(
        demo.query(
            "SELECT count(*) FROM client_documents WHERE contact_id=3 AND deal_id=3 AND category='credit'",
        ),
    ).toBe('1');
    await expect(row).toHaveAttribute('aria-current', 'true');
    expect(observed).toEqual([]);
});

test('Laptop reader collapses CRM before squeezing text and creating a reviewed lead preserves the selection', async ({
    page,
    session,
    demo,
}) => {
    await page.setViewportSize({ width: 1180, height: 820 });
    const { reader, panel, row, dialog, observed } = await openPanel(page, session, demo, true);
    await expect(panel).toHaveCount(0);
    await button(reader, 'CRM details').click();
    await button(panel, 'Create lead').click();
    await dialog.getByRole('radio', { name: 'Unknown' }).check();
    await button(dialog, 'Save').click();
    await expect(dialog).toHaveCount(0);
    await expect(row).toHaveAttribute('aria-current', 'true');
    expect(
        demo.query(
            "SELECT COUNT(*) FROM leads WHERE email='casey@example.test' AND name='Casey Jordan' AND source='unknown'",
        ),
    ).toBe('1');
    expect(observed).toEqual([]);
});

test.describe('Outlook 200% layout', () => {
    test.use({ viewport: { width: 720, height: 480 }, deviceScaleFactor: 2 });
    test('keyboard moves from selection to details and back at double density', async ({
        page,
        session,
        demo,
    }) => {
        const { row, reader, panel } = await openPanel(page, session, demo);
        const tabTo = async (target) => {
            for (let i = 0; i < 25; i++) {
                if (await target.evaluate((node) => node === document.activeElement)) return;
                await page.keyboard.press('Tab');
            }
            throw new Error('Could not reach ' + target);
        };
        const control = button(reader, 'CRM details');
        await tabTo(control);
        await page.keyboard.press('Enter');
        await expect(panel.getByRole('heading', { name: 'CRM details' })).toBeFocused();
        await tabTo(button(panel, 'Schedule follow-up'));
        await page.keyboard.press('Enter');
        await expect(page.getByRole('dialog')).toBeVisible();
        await page.keyboard.press('Escape');
        await expect(page.getByRole('dialog')).toHaveCount(0);
        await button(panel, 'Back to message').press('Enter');
        await expect(control).toBeFocused();
        await button(reader, 'Back to messages').press('Enter');
        await expect(row).toBeFocused();
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(720);
    });
});
