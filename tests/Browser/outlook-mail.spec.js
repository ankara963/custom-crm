import { expect } from '@playwright/test';
import { test, shot } from './fixtures';

const recipient = (address, name) => ({ emailAddress: { address, name } });

async function openMailbox(page, session, linked = false) {
    const writes = [];
    const inbox = [
        {
            id: 'mail+1/=',
            parentFolderId: 'inbox',
            from: linked
                ? recipient('jo@example.test', 'Jo Park')
                : recipient('nora@example.test', 'Nora Diaz'),
            replyTo: linked ? [] : [recipient('office@example.test')],
            toRecipients: [recipient('team@example.test')],
            subject: 'Thursday appointment',
            receivedDateTime: '2027-01-15T16:45:00Z',
            isRead: false,
            bodyPreview: 'Can we move our call to Thursday afternoon?',
            body: {
                content:
                    'Hi Alex,\n\nCan we move our call to Thursday afternoon? I’m available after 2 pm.\n\nThanks,\nNora',
            },
        },
        {
            id: 'mail2',
            parentFolderId: 'inbox',
            from: recipient('lee@example.test', 'Lee Wilson'),
            subject: 'Updated paperwork',
            receivedDateTime: '2027-01-14T18:00:00Z',
            isRead: true,
            bodyPreview: 'I have the new forms ready for review.',
        },
    ];
    const older = {
        id: 'older',
        parentFolderId: 'inbox',
        subject: 'February schedule',
        body: { content: '<strong>Team meeting</strong>' },
    };
    const folders = [
        { id: 'inbox', displayName: 'Inbox', unreadItemCount: 1 },
        { id: 'archive', displayName: 'Archive' },
    ];
    let draft;
    let attachment;
    await page.route('**/outlook/api/**', (route) => {
        const request = route.request();
        const { pathname, searchParams } = new URL(request.url());
        const operation = pathname.split('/').at(-1);
        const ok = (data, cursor = null, status = 200) => route.fulfill({ json: { data, cursor, status } });
        if (request.method() === 'GET') {
            const id = searchParams.get('message_id');
            if (operation === 'check')
                return ok({
                    configured: true,
                    connected: true,
                    from: 'team@example.test',
                    account: 'qa',
                    sync: { last_success: null, failed: false },
                });
            if (operation === 'folders') return ok({ value: folders });
            if (operation === 'messages') {
                const folder = searchParams.get('folder_id');
                if (folder === 'inbox' && searchParams.get('cursor') === 'next+page/=')
                    return ok({ value: [older] });
                return ok(
                    { value: inbox.filter((message) => !folder || message.parentFolderId === folder) },
                    folder === 'inbox' ? 'next+page/=' : null,
                );
            }
            if (operation === 'message') {
                const message = [...inbox, older, draft].find((item) => item?.id === id);
                if (searchParams.has('event_id'))
                    return ok({
                        ...inbox[0],
                        direction: 'inbound',
                        outreach: {
                            lead_id: 3,
                            contact_id: 3,
                            deal_id: 3,
                            name: 'Jo Park',
                            email: 'jo@example.test',
                            version: 'f'.repeat(64),
                        },
                    });
                if (message)
                    return ok({
                        ...message,
                        direction: message.isDraft ? 'draft' : 'inbound',
                        files: attachment ? [attachment] : [],
                        version: 'f'.repeat(64),
                    });
            }
            if (operation === 'attachments' && id === 'draft1')
                return ok({ value: attachment ? [attachment] : [] });
            if (
                operation === 'attachment' &&
                id === 'draft1' &&
                searchParams.get('attachment_id') === 'file1'
            )
                return ok(attachment);
            return route.fulfill({ status: 404, json: { message: 'Unknown mailbox item' } });
        }

        const body = request.postDataJSON();
        if (operation === 'sync') {
            expect(body).toEqual({});
            return ok({ sent: 1, received: 1 });
        }
        if (operation === 'context') return ok({ matches: [], linked: null, addresses: [] });
        if (operation === 'reminders' || operation === 'records') return ok([]);
        writes.push({ operation, ...body });
        if (operation === 'draft' || operation === 'update-draft') {
            draft = {
                id: 'draft1',
                isDraft: true,
                subject: body.subject,
                body: { content: body.body },
                toRecipients: body.to.map((address) => recipient(address)),
            };
            return ok({ id: draft.id });
        }
        if (operation === 'add-attachment') {
            attachment = { id: 'file1', name: body.name, contentBytes: body.content_bytes, size: 5 };
            draft.hasAttachments = true;
            return ok({ id: attachment.id });
        }
        if (operation === 'move')
            inbox.find((item) => item.id === body.message_id).parentFolderId = body.destination_id;
        if (operation === 'delete-message')
            inbox.splice(
                inbox.findIndex((item) => item.id === body.message_id),
                1,
            );
        if (operation === 'send' && body.subject === 'Unconfirmed') return route.abort('timedout');
        return ok(null, null, 202);
    });
    await session.signIn('alex');
    await page.goto('/outlook');
    await expect(page.getByRole('button', { name: /Thursday appointment/ })).toBeVisible();

    const dialog = page.getByRole('dialog');
    return {
        writes,
        dialog,
        reader: page.getByRole('article', { name: 'Message details' }),
        button: (name) => page.getByRole('button', { name, exact: true }),
        inside: (name) => dialog.getByRole('button', { name, exact: true }),
        field: (name) => dialog.getByLabel(name, { exact: true }),
    };
}

test('Outlook · sync linked history without sending a message', async ({ page, session }) => {
    const { writes, button } = await openMailbox(page, session);
    await button('Sync CRM history').click();
    await expect(
        page.getByText('History updated. Confirmed 1 sent message and linked 1 reply.'),
    ).toBeVisible();
    await expect(button('Sync CRM history')).toBeEnabled();
    expect(writes).toEqual([]);
});

test('Outlook · open a linked customer reply from the deal timeline and review before sending', async ({
    page,
    session,
    demo,
}) => {
    demo.seedOutlook();
    const { writes, dialog, button, inside, field } = await openMailbox(page, session, true);
    await page.goto('/deals/3');
    await button('Timeline').click();
    const event = page.locator('main summary').filter({ hasText: 'Outlook' });
    await expect(event).toHaveCount(1);
    await expect(event).toContainText('Jo Park');
    await expect(event).toContainText('Received');
    const reply = page.getByRole('button', { name: 'Reply in Outlook' });
    if (!(await reply.isVisible())) await event.click();
    await reply.click();
    await expect(dialog).toContainText('jo@example.test');
    await field('Message').fill('Thanks for your response.');
    await inside('Review email').click();
    await expect(inside('Confirm send')).toBeVisible();
    expect(writes).toEqual([]);
});

test('Outlook · open folder pages safely and confirm replies, forwards, moves and deletions', async ({
    page,
    session,
}) => {
    const { writes, dialog, reader, button, inside, field } = await openMailbox(page, session);
    const folder = page.getByLabel('Mail folder', { exact: true });
    await folder.selectOption('inbox');
    await button('Next page').click();
    await page.getByRole('button', { name: /February schedule/ }).click();
    await expect(reader).toContainText('<strong>Team meeting</strong>');
    await expect(reader.getByText('Team meeting', { exact: true })).toHaveCount(0);
    await button('Previous page').click();
    const appointment = page.getByRole('button', { name: /Thursday appointment/ });
    await appointment.click();
    await expect(reader).toContainText('available after 2 pm');
    await shot(page, 'outlook-mail');

    await button('Reply').click();
    await field('Message').fill('Thursday works.');
    await inside('Review email').click();
    await expect(dialog).toContainText('office@example.test');
    expect(writes).toEqual([]);
    await inside('Confirm send').click();
    await expect(dialog).toHaveCount(0);
    expect(writes[0]).toMatchObject({
        operation: 'reply',
        message_id: 'mail+1/=',
        comment: 'Thursday works.',
    });

    await button('Forward').click();
    await field('To').fill('staff@example.test');
    await inside('Review email').click();
    await expect(dialog).toContainText('staff@example.test');
    await inside('Confirm send').click();
    await expect(dialog).toHaveCount(0);
    expect(writes[1]).toMatchObject({
        operation: 'forward',
        message_id: 'mail+1/=',
        to: ['staff@example.test'],
    });

    await button('Move').click();
    await field('Move to folder').selectOption('archive');
    expect(writes).toHaveLength(2);
    await inside('Confirm move').click();
    await expect(appointment).toHaveCount(0);
    await folder.selectOption('archive');
    await appointment.click();
    await button('Delete').click();
    await expect(dialog).toContainText('Thursday appointment');
    expect(writes).toHaveLength(3);
    await inside('Confirm delete').click();
    await expect(page.getByText('No messages on this page.')).toBeVisible();
    expect(writes[2]).toMatchObject({ operation: 'move', message_id: 'mail+1/=', destination_id: 'archive' });
    expect(writes[3]).toMatchObject({ operation: 'delete-message', message_id: 'mail+1/=' });
    expect(writes.every((call) => call.confirmed === true)).toBe(true);
});

test('Outlook · save an incomplete draft, edit, attach a file and send after review', async ({
    page,
    session,
}) => {
    const { writes, dialog, reader, button, inside, field } = await openMailbox(page, session);
    await button('New email').click();
    await field('Message').fill('See the notes attached.');
    await inside('Save to shared Drafts').click();
    await inside('Done').click();
    await expect(reader).toContainText('See the notes attached.');
    expect(writes[0]).toMatchObject({ operation: 'draft', to: [], subject: '' });
    await button('Edit draft').click();
    await field('To').fill('nora@example.test');
    await field('Subject').fill('Meeting notes');
    await inside('Save to shared Drafts').click();
    await inside('Done').click();
    await expect(reader).toContainText('Meeting notes');
    expect(writes[1]).toMatchObject({
        operation: 'update-draft',
        message_id: 'draft1',
        to: ['nora@example.test'],
    });
    await button('Add attachment').click();
    await dialog
        .getByLabel(/File to attach/)
        .setInputFiles({ name: 'notes.txt', mimeType: 'text/plain', buffer: Buffer.from('Hello') });
    expect(writes).toHaveLength(2);
    await inside('Add attachment').click();
    const download = page.waitForEvent('download');
    await reader.getByRole('button', { name: /notes.txt/ }).click();
    expect((await download).suggestedFilename()).toBe('notes.txt');
    expect(writes[2]).toMatchObject({
        operation: 'add-attachment',
        message_id: 'draft1',
        content_bytes: 'SGVsbG8=',
    });
    await button('Send draft').click();
    await expect(dialog).toContainText('nora@example.test');
    await expect(dialog).toContainText('notes.txt');
    expect(writes).toHaveLength(3);
    await inside('Confirm send').click();
    await expect(page.getByText('Accepted by Outlook.')).toBeVisible();
    expect(writes[3]).toMatchObject({ operation: 'send-draft', message_id: 'draft1', confirmed: true });
});

test('Outlook · review recipients on mobile and block repeat sending after a timeout', async ({
    page,
    session,
}) => {
    await page.setViewportSize({ width: 390, height: 844 });
    const { writes, dialog, button, inside, field } = await openMailbox(page, session);
    async function compose(subject) {
        await button('New email').click();
        await field('To').fill('nora@example.test,lee@example.test');
        await field('Subject').fill(subject);
        await field('Message').fill('Can we talk tomorrow?');
        await inside('Review email').click();
        await expect(dialog).toContainText('nora@example.test, lee@example.test');
    }
    await compose('Follow-up');
    expect(await dialog.evaluate((el) => el.scrollWidth <= el.clientWidth)).toBe(true);
    expect(writes).toEqual([]);
    await inside('Confirm send').click();
    await expect(page.getByText('Accepted by Outlook.')).toBeVisible();
    expect(writes[0]).toMatchObject({
        operation: 'send',
        to: ['nora@example.test', 'lee@example.test'],
        subject: 'Follow-up',
        body: 'Can we talk tomorrow?',
        confirmed: true,
        request_key: expect.any(String),
    });
    await compose('Unconfirmed');
    await inside('Confirm send').click();
    await expect(dialog.getByRole('alert')).toContainText(
        'Check the shared mailbox in Outlook before trying again.',
    );
    await expect(field('Message')).toHaveValue('Can we talk tomorrow?');
    await expect(field('Subject')).toHaveValue('Unconfirmed');
    await expect(inside('Review email')).toBeDisabled();
    await inside('Check Sent Items').click();
    await expect(button('Sent')).toHaveAttribute('aria-pressed', 'true');
    expect(writes).toHaveLength(2);
});

test('Mail keeps a private, paged search through Calendar and restores the selected sent item', async ({
    page,
    session,
}) => {
    let account = 'qa';
    let refreshes = 0;
    const ids = [];
    const shared = recipient('team@example.test', 'Office');
    const sent = {
        id: 'out1',
        from: shared,
        toRecipients: [recipient('jo@example.test', 'Jo Park')],
        direction: 'outbound',
        subject: 'Requested quote',
        conversationId: 'threadQ',
        sentDateTime: '2027-01-15T16:45:00Z',
        body: { content: 'See quote version 2.' },
    };
    const answer = {
        ...sent,
        id: 'out2',
        subject: 'More details',
        bodyPreview: 'Requested details\nFrom: first email',
    };
    const inbox = {
        ...sent,
        id: 'in1',
        direction: 'inbound',
        subject: 'Inbox appointment',
        from: recipient('jo@example.test', 'Jo Park'),
        conversationId: 'other',
    };
    const older = {
        ...inbox,
        id: 'in2',
        subject: 'Archived response',
        hasAttachments: true,
        body: { content: 'Found on the second page.' },
    };
    await page.route('**/outlook/api/**', (route) => {
        const url = new URL(route.request().url());
        const op = url.pathname.split('/').at(-1);
        const ok = (data, cursor = null) => route.fulfill({ json: { data, cursor, status: 200 } });
        expect(url.href).not.toContain('Archived');
        if (op === 'check')
            return ok({ connected: true, configured: true, account, from: 'team@example.test' });
        if (op === 'folders')
            return ok({ value: [{ id: 'inbox', displayName: 'Inbox', unreadItemCount: ++refreshes }] });
        if (op === 'messages') {
            const folder = url.searchParams.get('folder_id');
            ids.push(folder);
            if (folder === 'sentitems') return ok({ value: [sent, answer] });
            if (folder === 'drafts') return ok({ value: [] });
            if (url.searchParams.get('cursor')) return ok({ value: [older] });
            return ok({ value: [inbox] }, 'next');
        }
        if (op === 'message')
            return ok(
                [sent, answer, inbox, older].find((item) => item.id === url.searchParams.get('message_id')),
            );
        if (op === 'context') return ok({ linked: null, matches: [], addresses: [] });
        if (op === 'reminders') return ok([]);
        return ok({ value: [] });
    });
    await session.signIn('alex');
    await page.goto('/outlook');
    const button = (name) => page.getByRole('button', { name, exact: true });
    await expect(page.getByText('Inbox appointment')).toBeVisible();
    expect(ids[0]).toBe('inbox');
    await button('Refresh mail').click();
    await expect(page.getByRole('button', { name: /Inbox 2/ })).toBeVisible();
    await button('Sent').click();
    const row = page.getByRole('button', { name: /To Jo Park.*Requested quote/ });
    await expect(page.getByText('2 messages in this conversation')).toBeVisible();
    await expect(page.getByText('first email')).toHaveCount(0);
    await row.click();
    await expect(page.getByText('See quote version 2.')).toBeVisible();
    const tab = (name) =>
        page.getByRole('navigation', { name: 'Outlook' }).getByRole('link', { name, exact: true });
    await tab('Calendar').click();
    await tab('Mail').click();
    await expect(row).toHaveAttribute('aria-current', 'true');
    await page.getByLabel('Search scope').selectOption('mailbox');
    const search = page.getByRole('searchbox', { name: 'Search mail' });
    await search.fill('Archived');
    await search.press('Enter');
    await page.getByRole('button', { name: /Archived response/ }).click();
    await expect(page.getByText('Found on the second page.')).toBeVisible();
    await expect(page).not.toHaveURL(/Archived/);
    await tab('Calendar').click();
    await tab('Mail').click();
    await expect(search).toHaveValue('Archived');
    await expect(page.getByText('Found on the second page.')).toBeVisible();
    await button('Clear search').click();
    await expect(row).toHaveAttribute('aria-current', 'true');
    await button('Drafts').click();
    await expect(page.getByText('No saved drafts')).toBeVisible();
    await expect(page.getByText('Select a message')).toHaveCount(0);
    account = 'different';
    await page.reload();
    await expect(page.getByText('Inbox appointment')).toBeVisible();
});

test('Legacy compose intent is consumed once and a new message starts outside the CRM', async ({
    page,
    session,
}) => {
    const { dialog, inside, button, writes } = await openMailbox(page, session);
    await page.goto('/outlook?lead=3');
    await expect(dialog).toContainText('Jo Park');
    await inside('Cancel').click();
    await expect(page).toHaveURL(/\/outlook$/);
    await button('New email').click();
    await expect(dialog).toContainText('Mailbox only');
    await expect(dialog.getByLabel('To', { exact: true })).toHaveValue('');
    await page.keyboard.press('Escape');
    await page.reload();
    await expect(button('New email')).toBeVisible();
    await expect(dialog).toHaveCount(0);
    expect(writes).toHaveLength(0);
});
