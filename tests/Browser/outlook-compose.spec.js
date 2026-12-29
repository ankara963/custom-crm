import { expect } from '@playwright/test';
import { shot, test } from './fixtures';

const from = 'support@example.test';
const target = 'maya@example.test';
const person = (address) => ({ emailAddress: { address } });
const button = (scope, name) => scope.getByRole('button', { name, exact: true }).first();

async function mailbox(page, session, messages = []) {
    const posted = [];
    const identity = {
        connected: true,
        configured: true,
        from,
        aliases: ['alias@example.test'],
        account: 'qa',
        sync: { last_success: null, failed: false },
        templates: [
            {
                name: 'Quote follow-up',
                subject: 'Quote {{quote_number}}',
                body: 'Hello {{name}}, about {{service}}',
            },
        ],
    };
    const records = [1, 2].map((id) => ({
        name: 'Maya Chen',
        email: target,
        version: String(id).repeat(64),
        contact_id: 1,
        lead_id: id,
        deal_id: id,
        url: '/deals/' + id,
        stage: 'Pending',
        service: 'Test service',
        quote_number: '#' + id,
    }));
    const drafts = new Map();
    await page.route('**/outlook/api/**', (route) => {
        const req = route.request();
        const { pathname, searchParams } = new URL(req.url());
        const op = pathname.split('/').at(-1);
        const ok = (data, extra = {}) =>
            route.fulfill({ json: { data, status: 200, cursor: null, ...extra } });
        if (req.method() === 'GET') {
            if (op === 'check') return ok(identity);
            if (op === 'folders') return ok({ value: [{ id: 'inbox', displayName: 'Inbox' }] });
            if (op === 'messages') return ok({ value: messages });
            if (op === 'message') {
                const id = searchParams.get('message_id');
                return ok(drafts.get(id) || messages.find((item) => item.id === id));
            }
            if (op === 'follow-up') {
                expect(searchParams.get('recipient')).toBe('1');
                return ok({
                    operation: 'send',
                    recipient: target,
                    subject: 'Case notes',
                    message_id: null,
                    outreach: null,
                });
            }
            if (op === 'attachments') return ok({ value: [] });
        }
        const data = req.postDataJSON();
        if (op === 'records') return ok(records);
        if (op === 'context') return ok({ matches: [], addresses: [], linked: null });
        if (op === 'reminders') return ok([]);
        if (op === 'links') return ok(data.ids.map(() => 'unlinked'));
        posted.push({ op, ...data });
        if (op === 'send') return ok(null, { event_id: data.outreach ? 17 : null, status: 202 });
        if (op === 'reminder') return ok({ state: 'waiting' });
        if (op === 'draft') {
            drafts.set('shared', {
                id: 'shared',
                isDraft: true,
                version: '1'.repeat(64),
                from: person(from),
                subject: data.subject,
                toRecipients: data.to.map(person),
                body: { content: data.body },
                files: [],
            });
            return ok({ id: 'shared' });
        }
        if (op === 'add-attachment') {
            const draft = drafts.get(data.message_id);
            if (posted.filter((entry) => entry.op === op).length === 1) {
                return route.fulfill({
                    status: 422,
                    json: { reason: 'invalid_file', message: 'Attachment refused.' },
                });
            }
            Object.assign(draft, {
                version: '2'.repeat(64),
                hasAttachments: true,
                files: [{ id: 'test', name: data.name, size: 5 }],
            });
            return ok({ id: 'test' });
        }
        if (op === 'send-draft') {
            const draft = drafts.get(data.message_id);
            Object.assign(draft, {
                version: '3'.repeat(64),
                subject: 'Edited by another user',
                ccRecipients: [person('other@example.test')],
            });
            return route.fulfill({
                status: 409,
                json: { reason: 'draft_changed', message: 'The shared draft changed.' },
            });
        }
        return route.fulfill({ status: 404, json: { message: 'Unexpected operation' } });
    });
    await session.signIn('alex');
    await page.goto('/outlook');
    const dialog = page.getByRole('dialog');
    return { posted, dialog, inside: (name) => button(dialog, name), start: button(page, 'New email') };
}

test('Closing a reverted draft restores focus, and review resists a double click and repeated Enter at 320px', async ({
    page,
    session,
}) => {
    await page.setViewportSize({ width: 320, height: 680 });
    const { posted, dialog, inside, start } = await mailbox(page, session);
    await start.click();
    const to = dialog.getByLabel('To', { exact: true });
    await to.fill('may');
    await page.keyboard.press('Escape');
    await inside('Keep editing').click();
    await expect(to).toHaveValue('may');
    await to.clear();
    await inside('Cancel').click();
    await expect(dialog).toHaveCount(0);
    await expect(start).toBeFocused();

    await start.click();
    await to.fill(target);
    await dialog.getByLabel('Subject', { exact: true }).fill('Appointment');
    await dialog.getByLabel('Message', { exact: true }).fill('Does tomorrow work?');
    await inside('Review email').dblclick();
    await expect(dialog.getByRole('heading', { name: 'Review email' })).toBeFocused();
    await expect(inside('Confirm send')).toBeEnabled();
    await page.keyboard.press('Enter');
    await expect(inside('Confirm send')).toBeInViewport();
    await expect(dialog).toContainText('Mailbox only');
    await expect(dialog).toContainText(from);
    await shot(page, 'outlook-review-phone');
    expect(await dialog.evaluate((el) => el.scrollWidth <= el.clientWidth)).toBe(true);
    await inside('Edit').click();
    await page.keyboard.press('Escape');
    await inside('Discard changes').click();
    expect(posted).toEqual([]);
});

test('Choosing one CRM job resolves its template and allows a private reminder after a linked send', async ({
    page,
    session,
}) => {
    const { posted, dialog, inside, start } = await mailbox(page, session);
    await start.click();
    await dialog.getByLabel('To', { exact: true }).fill(target);
    await expect(dialog).toContainText('Mailbox only');
    await dialog.getByRole('button', { name: /Maya Chen.*Deal #2/ }).click();
    await expect(dialog.getByRole('link', { name: /Deal #2/ })).toHaveAttribute('href', '/deals/2');
    await dialog.getByText('Insert template').click();
    await dialog.getByLabel('Email template').selectOption({ label: 'Quote follow-up' });
    await expect(dialog).toContainText('Hello Maya Chen, about Test service');
    await inside('Insert text').click();
    await expect(dialog.getByLabel('Subject')).toHaveValue('Quote #2');
    await shot(page, 'outlook-compose-desktop');
    await inside('Use a different recipient').click();
    await inside('Keep editing').click();
    await expect(dialog.getByLabel('To', { exact: true })).toHaveValue(target);
    await dialog.getByLabel('Subject').fill('Quote {{missing}}');
    await inside('Review email').click();
    await expect(dialog.getByRole('alert')).toContainText('template fields');
    await dialog.getByLabel('Subject').fill('Quote #2');
    await inside('Review email').click();
    await expect(dialog).toContainText('Linked to Maya Chen');
    expect(posted).toEqual([]);
    await inside('Confirm send').click();
    await expect(dialog.getByRole('heading', { name: 'Accepted by Outlook' })).toBeVisible();
    expect(posted[0]).toMatchObject({
        op: 'send',
        from,
        to: [target],
        outreach: { lead_id: 2, deal_id: 2, version: '2'.repeat(64) },
    });
    await dialog.getByLabel(/Deadline/).fill('2099-01-01T12:00');
    await inside('Set reminder').click();
    await expect(dialog).toContainText('Reply check scheduled');
    expect(posted[1]).toMatchObject({ op: 'reminder', event_id: 17, deadline: expect.stringMatching(/Z$/) });
    await inside('Done').click();
    expect(posted).toHaveLength(2);
});

test('Attachment retry reuses one shared draft and a changed copy requires another review', async ({
    page,
    session,
}) => {
    const { posted, dialog, inside, start } = await mailbox(page, session);
    await start.click();
    await dialog.getByLabel('To', { exact: true }).fill(target);
    await dialog.getByLabel('Subject').fill('Original');
    await dialog.getByLabel('Message', { exact: true }).fill('Notes attached');
    const chooser = page.waitForEvent('filechooser');
    await inside('Attach file').click();
    await (
        await chooser
    ).setFiles({ name: 'notes.txt', mimeType: 'text/plain', buffer: Buffer.from('Notes') });
    expect(posted).toEqual([]);
    await inside('Save to shared Drafts and attach').click();
    await expect(dialog.getByRole('alert')).toContainText('Attachment refused');
    await expect(dialog).toContainText('Saved to shared Drafts');
    await inside('Add attachment').click();
    await expect(dialog).toContainText('File added');
    await inside('Review email').click();
    await expect(dialog).toContainText('notes.txt');
    await expect(dialog).toContainText('5 bytes');
    await inside('Confirm send').click();
    await expect(dialog).toContainText('latest version');
    await expect(dialog.getByLabel('Subject')).toHaveValue('Edited by another user');
    await expect(inside('Confirm send')).toHaveCount(0);
    await inside('Review email').click();
    await expect(dialog).toContainText('other@example.test');
    expect(posted.map(({ op }) => op)).toEqual(['draft', 'add-attachment', 'add-attachment', 'send-draft']);
    expect(posted.at(-1)).toMatchObject({ message_id: 'shared', version: '2'.repeat(64) });
});

test('Following up on a sent message requires a recipient choice and never replies to an alias', async ({
    page,
    session,
}) => {
    const peers = ['nora@example.test', target];
    const sent = {
        id: 'sent',
        subject: 'Case notes',
        from: person('alias@example.test'),
        direction: 'outbound',
        toRecipients: peers.map(person),
        destinations: peers,
        ccRecipients: [person('copy@example.test')],
        sentDateTime: '2026-12-29T16:00:00Z',
        body: { content: 'Notes' },
        isRead: true,
    };
    const { posted, dialog, inside } = await mailbox(page, session, [sent]);
    await page.getByRole('button', { name: /Case notes/ }).click();
    await button(page, 'Follow up with recipient').click();
    await inside(target).click();
    await expect(dialog.getByLabel('To', { exact: true })).toHaveValue(target);
    await expect(dialog).toContainText('New email to the selected recipient');
    await dialog.getByLabel('Message', { exact: true }).fill('Is there anything else you need?');
    await inside('Review email').click();
    await expect(dialog).not.toContainText('copy@example.test');
    await inside('Confirm send').click();
    await expect(dialog).toHaveCount(0);
    expect(posted).toHaveLength(1);
    expect(posted[0]).toMatchObject({ op: 'send', from, to: [target], subject: sent.subject });
    expect(posted[0]).not.toHaveProperty('message_id');
});
