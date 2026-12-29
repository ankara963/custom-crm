import { test, shot } from './fixtures';
import { expect } from '@playwright/test';
import { previews } from './previews';
import { files } from './files';
test('09.B · Restrict sample files and print a long schedule', async ({ page, session, demo }) =>
    files(page, session, demo));

test('10 · Simulated calls, failures, drafts and replies', async ({ page, session, demo }) =>
    previews(page, session, demo));

test('08.C–09.A · Eli catches up, completes work, and keeps an open balance and callback', async ({
    page,
    session,
    demo,
}) => {
    await session.signIn('sam');
    const main = page.getByRole('main');
    const dialog = page.getByRole('dialog');
    const btn = (name) => page.getByRole('button', { name, exact: true });
    const save = btn('Save payment');
    await page.goto('/invoices');
    await expect(main.getByRole('heading', { name: 'Invoices' })).toBeVisible();
    await shot(page, 'phase3-invoices');
    await main.getByLabel('Overdue only').check();
    await expect(main.getByRole('link', { name: /Maya Torres/ })).toHaveCount(0);
    await main.getByRole('link', { name: /Eli Reed/ }).click();
    await expect(main).toContainText('$150.00');
    const callback = dialog.getByLabel('Schedule a collections callback');
    const callbackTime = dialog.getByLabel('Callback date and time');
    await btn('Complete work').click();
    await expect(dialog).toContainText('Oldest unpaid amount · $150.00 due Jan 10, 2027');
    await expect(callback).not.toBeChecked();
    await callback.check();
    await expect(callbackTime).toHaveValue('2027-02-10T10:00');
    await btn('Cancel').click();
    expect(demo.query('select count(*) from tasks where lead_id=2')).toBe('0');
    await btn('Record payment').click();
    await dialog.getByLabel('Payment reference').fill('Catch-up sample');
    await save.click();
    const amount = dialog.getByLabel('Amount received (USD)');
    await expect(amount).toBeFocused();
    await amount.fill('150');
    await save.click();
    await expect(dialog).toHaveCount(0);
    await page.reload();
    await expect(main).toContainText('Catch-up sample');
    await expect(main).toContainText('Installment 2 · $150.00');
    await expect(main.locator('dl')).toContainText('Balance$500.00');
    await expect(main.locator('dl')).toContainText('Overdue$0.00');
    await shot(page, 'phase3-eli');
    await btn('Record payment').click();
    await amount.fill('501');
    await dialog.getByLabel('Payment reference').fill('Excess');
    await expect(save).toBeDisabled();
    await expect(amount).toHaveAttribute('aria-invalid', 'true');
    await expect(amount).toHaveValue('501');
    await dialog.getByRole('button', { name: 'Cancel' }).click();
    await page.goto('/deals?view=closed');
    const closed = page.locator('[data-stage="Closed"]');
    await expect(closed).toContainText('Balance $500.00');
    await closed.getByRole('article').dragTo(page.locator('[data-stage="Completed"]'));
    await dialog.getByRole('button', { name: 'Complete work' }).click();
    await expect(dialog).toContainText('$500.00');
    await expect(dialog).toContainText('Next payment · $250.00 due Feb 10, 2027');
    await btn('Cancel').click();
    await expect(closed.getByRole('button', { name: /Move/ })).toBeFocused();
    expect(demo.query('select stage from leads where id=2')).toBe('Closed');
    await closed.getByRole('link', { name: /View handoff/ }).click();
    const handoff = main.getByRole('region', { name: 'Work handoff' });
    await expect(handoff).toContainText('Job owner · Alex');
    await expect(handoff).toContainText('No action scheduled');
    await handoff.getByRole('button', { name: 'View activities' }).click();
    await expect(main.locator('#open')).toBeFocused();
    await handoff.getByRole('button', { name: 'Customer files' }).click();
    await expect(main.locator('#files')).toBeFocused();
    await handoff.getByRole('button', { name: 'Schedule' }).click();
    await dialog.getByLabel('Subject').fill('Check the signed paperwork');
    await dialog.getByLabel('Assignee').selectOption({ label: 'Sam' });
    await dialog.getByLabel('Due date and time').fill('2027-01-18T10:00');
    await dialog.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(handoff).toContainText('Next activity · Check the signed paperwork');
    await expect(handoff).toContainText('Jan 18, 2027, 10:00 AM · Sam');
    await btn('Complete work').click();
    await dialog.getByLabel('Internal note (optional)').fill('Rehearsal complete');
    await expect(callback).not.toBeChecked();
    await callback.check();
    await expect(callbackTime).toHaveValue('2027-02-10T10:00');
    await dialog.getByLabel('I confirm the work is complete.').check();
    await shot(page, 'phase3-complete');
    await btn('Confirm completion').click();
    await expect(dialog).toHaveCount(0);
    await expect(main).toContainText('Rehearsal complete');
    await page.reload();
    await expect(main).toContainText('Completed');
    await expect(main.locator('#open')).toContainText('Sam');
    await expect(main.locator('#open')).toContainText('Check the signed paperwork');
    expect(demo.query("select count(*) from tasks where lead_id=2 and kind='call' and state='open'")).toBe(
        '1',
    );
    await page.goto('/contacts/2');
    await expect(main).toContainText('Balance$500.00');
    await expect(main).toContainText('Overdue$0.00');
    await page.goto('/deals?view=completed');
    await expect(page.locator('[data-stage="Completed"]')).toContainText('Eli Reed');
    await page.goto('/calls?view=followups&staff=2&due=future');
    await expect(main).toContainText('Eli Reed');
    await page.goto('/invoices/2');
    const download = page.waitForEvent('download', { timeout: 18000 });
    await main.getByRole('link', { name: 'Download PDF' }).click();
    const pdf = await download;
    expect(await pdf.failure()).toBeNull();
    expect(pdf.suggestedFilename()).toMatch(/\.pdf$/i);
    expect(demo.query("select count(*) from lead_events where type='closed' and lead_id=2")).toBe('1');
    expect(demo.query('select sum(amount_cents) from receipts where invoice_id=2')).toBe('50000');
});

import { randomUUID } from 'node:crypto';

async function staffPost(page, demo) {
    const csrf = (await page.context().cookies()).find((row) => row.name === 'XSRF-TOKEN');
    const generation = demo.query('SELECT generation FROM demo_states');
    return (path, data) =>
        page.request.post(new URL(path, page.url()).toString(), {
            headers: { Accept: 'application/json', 'X-XSRF-TOKEN': decodeURIComponent(csrf.value) },
            maxRedirects: 0,
            data: { generation, request_key: randomUUID(), ...data },
        });
}

test('08 · Concurrent signature and first receipt share an invoice and only one final payment wins', async ({
    page,
    session,
    demo,
    browser,
}) => {
    const alex = await browser.newPage({ baseURL: await demo.secondServer() });
    try {
        await Promise.all([session.signIn('sam'), session.signIn('alex', alex)]);
        const samPost = await staffPost(page, demo);
        const alexPost = await staffPost(alex, demo);
        const receipt = {
            quote_id: 3,
            reference: 'First receipt',
            amount: '250.00',
            received_on: '2027-01-15',
            request_key: randomUUID(),
        };
        const [signed, paid] = await Promise.all([
            alexPost('/deals/3/signature', {
                quote_id: 3,
                reference: 'Agreement on file',
                occurred_at: '2027-01-15T12:00',
            }),
            samPost('/deals/3/receipts', receipt),
        ]);
        expect([signed.status(), paid.status()]).toEqual([200, 200]);
        const { invoice_id } = await paid.json();
        expect((await signed.json()).invoice_id).toBe(invoice_id);
        expect(await (await samPost('/deals/3/receipts', receipt)).json()).toEqual(await paid.json());
        const last = { quote_id: 3, received_on: '2027-01-15', reference: 'Final payment', amount: '350.00' };
        const responses = await Promise.all([
            samPost('/deals/3/receipts', last),
            alexPost('/deals/3/receipts', last),
        ]);
        expect(responses.map((r) => r.status()).sort()).toEqual([200, 422]);
        expect((await responses.find((r) => r.status() === 422).json()).errors.amount).toBeTruthy();
        expect(demo.query('select count(*) from invoices where deal_id=3')).toBe('1');
        expect(demo.query('select sum(amount_cents) from receipts where invoice_id=' + invoice_id)).toBe(
            '60000',
        );
        expect(demo.query('select sum(amount_cents) from allocations where invoice_id=' + invoice_id)).toBe(
            '60000',
        );
        expect(demo.query("select count(*) from lead_events where lead_id=3 and type='closed'")).toBe('1');
        expect(demo.query('select count(*) from signatures where deal_id=3')).toBe('1');
    } finally {
        await alex.close();
    }
});

test('08 · A payment started from the board survives lost success and refresh, followed by a signature', async ({
    page,
    session,
    demo,
}) => {
    await session.signIn('sam');
    await page.goto('/deals');
    const pending = page.locator('[data-stage="Pending"]');
    const dialog = page.getByRole('dialog');
    const btn = (name) => dialog.getByRole('button', { name, exact: true });
    await pending.getByRole('button', { name: /Move/ }).press('Enter');
    await dialog.getByLabel('Move to').selectOption('Closed');
    await btn('Record payment').click();
    await dialog.getByLabel('Amount received (USD)').fill('250.00');
    await dialog.getByLabel('Payment reference').fill('Save once');
    await page.route(
        '**/deals/3/receipts',
        async (route) => {
            const response = await route.fetch({ maxRedirects: 0 });
            expect(response.status()).toBe(302);
            await route.abort();
        },
        { times: 1 },
    );
    await btn('Save payment').click();
    await expect(dialog.getByText(/last save was interrupted/)).toBeVisible();
    await page.reload();
    await expect(dialog.getByLabel('Amount received (USD)')).toHaveValue('250.00');
    await btn('Retry same submission').click();
    await expect(dialog).toHaveCount(0);
    await expect(page.locator('[data-stage="Closed"]')).toContainText('Jo Park');
    expect(demo.query("select count(*) from receipts where reference='Save once'")).toBe('1');
    await page.goto('/quotes/3');
    await page.getByRole('button', { name: 'Record signed agreement' }).click();
    await dialog.getByLabel('Agreement reference').fill('Signed later');
    await btn('Confirm agreement').click();
    await expect(dialog).toHaveCount(0);
    expect(demo.query('select count(*) from invoices where deal_id=3')).toBe('1');
    expect(demo.query('select close_cause from deals where id=3')).toBe('receipt');
    await expect(page.getByRole('main').getByRole('link', { name: 'View invoice' })).toBeVisible();
});

test('08 · Compare a stale version before signing the revised quote', async ({ page, session, demo }) => {
    await session.signIn('sam');
    await page.goto('/quotes/3');
    await page.getByRole('button', { name: 'Record signed agreement' }).click();
    const dialog = page.getByRole('dialog');
    await dialog.getByLabel('Agreement reference').fill('Stale form');
    const post = await staffPost(page, demo);
    const terms = {
        deal_version: 1,
        current_quote_id: 3,
        amount: '1000.00',
        payment_type: 'full',
        rows: [{ amount: '1000.00', kind: 'full', due_date: '2027-01-22' }],
    };
    expect((await post('/deals/3/quotes', terms)).status()).toBe(302);
    const draft = demo.query("select id from quotes where deal_id=3 and status='draft'");
    expect(
        (
            await post('/quotes/' + draft + '/give', {
                revision: 1,
                current_quote_id: 3,
                deal_version: 2,
                channel: 'phone',
                occurred_at: '2027-01-15T12:00',
            })
        ).status(),
    ).toBe(302);
    await dialog.getByRole('button', { name: 'Confirm agreement' }).click();
    await expect(dialog).toContainText('$600.00');
    await expect(dialog).toContainText('$1,000.00');
    await expect(dialog.getByRole('button', { name: 'Confirm agreement' })).toBeDisabled();
    expect(demo.query('select count(*) from invoices where deal_id=3')).toBe('0');
    await dialog.getByRole('link', { name: /Review latest deal/ }).click();
    await page.getByRole('button', { name: 'Record signed agreement' }).click();
    await dialog.getByLabel('Agreement reference').fill('Reviewed version 2');
    await dialog.getByRole('button', { name: 'Confirm agreement' }).click();
    await expect(dialog).toHaveCount(0);
    await expect(page.getByRole('main')).toContainText('Unpaid');
    await expect(page.getByRole('main')).toContainText('Balance$1,000.00');
    expect(demo.query('select quote_id from invoices where deal_id=3')).toBe(draft);
    await expect(page.getByRole('region', { name: 'Sample files' }).getByText(/SAMPLE-0003/)).toBeVisible();
});

test('08–10 · Phone layouts and dialogs remain within the viewport', async ({ page, session }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await session.signIn('sam');
    for (const [path, label] of [
        ['/invoices', 'invoices'],
        ['/invoices/2', 'invoice'],
        ['/deals/2', 'deal'],
        ['/contacts/2', 'contact'],
        ['/calls', 'calls'],
    ]) {
        await page.goto(path);
        await expect(page.locator('main h1')).toBeVisible();
        await page.evaluate(() => document.fonts.ready);
        await shot(page, 'phase3-mobile-' + label);
        expect
            .soft(await page.evaluate(() => document.documentElement.scrollWidth), path)
            .toBeLessThanOrEqual(390);
        if (label === 'invoice') {
            await page.getByRole('button', { name: 'Record payment' }).click();
            await expect(page.getByLabel('Amount received (USD)')).toBeFocused();
            await shot(page, 'phase3-mobile-payment');
            await page.keyboard.press('Escape');
            await expect(page.getByRole('button', { name: 'Record payment' })).toBeFocused();
        }
    }
});

test.describe('Phase 2 upgrade', () => {
    test.use({ legacySales: true });
    test('keeps draft and given versions, callbacks, stages, saved views and prior interaction links after two migrations', async ({
        demo,
        session,
        page,
    }) => {
        const { query, migrate } = demo;
        expect(query('select count(*) from migrations')).toBe('5');
        query(
            "insert into quotes (id,deal_id,version,status,amount_cents,payment_type,created_by,is_demo,created_at,updated_at) values(4,3,2,'draft',75000,'full',2,1,'2027-01-15 15:00','2027-01-15 15:00')",
        );
        query(
            "insert into quote_rows (quote_id,position,kind,amount_cents,due_date,is_demo) values(4,1,'full',75000,'2027-01-25',1)",
        );
        query(
            "insert into interactions (id,lead_id,kind,direction,outcome,summary,participant_id,occurred_at,recorded_by,origin,is_demo,created_at) values (1,3,'email','outbound','Logged','Legacy note',2,'2027-01-13 14:00',2,'manual',1,'2027-01-13 14:30'),(2,4,'email','inbound','Seen','Unverified source',1,'2027-01-15 14:00',1,'manual',1,'2027-01-15 14:00')",
        );
        query(
            "insert into lead_events (lead_id,actor_id,type,occurred_at,changes,is_demo,action_id,source_id,source_type,created_at) values (3,2,'email','2027-01-13 14:00','{}',1,'earlier',1,'interaction','2027-01-13 14:30')",
        );
        query(
            `insert into personal_views (user_id,name,filters,columns,sort,direction,is_demo) values (2,'My leads','{"owner":2}','["name","stage"]','name','asc',1)`,
        );
        const before = () => [
            query('select generation from demo_states'),
            query("select group_concat(id || ':' || stage) from (select * from leads order by id)"),
            query(
                "select group_concat(id || ':' || status || ':' || version || ':' || amount_cents) from (select * from quotes order by id)",
            ),
            query(
                "select group_concat(id || ':' || state || ':' || due_at) from (select * from tasks order by id)",
            ),
            query('select count(*) from quote_rows'),
            query('select count(*) from interactions'),
            query("select name || ':' || filters || ':' || columns from personal_views where user_id=2"),
        ];
        const baseline = before();
        for (let i = 0; i < 2; i++) {
            migrate();
            expect(before()).toEqual(baseline);
            expect(query('select count(*) from invoices')).toBe('2');
            expect(query('select count(*) from invoices where deal_id=3')).toBe('0');
            expect(query('select origin from interactions where id=1')).toBe('manual');
            expect(query('select origin from interactions where id=2')).toBe('unknown');
            expect(query('select count(*) from lead_events')).toBe('43');
            expect(query('select count(*) from sample_files')).toBe('5');
            expect(query('select count(*) from pragma_foreign_key_check')).toBe('0');
        }
        await session.signIn('sam');
        await page.goto('/deals/3');
        await expect(page.locator('main')).toContainText('Pending');
        await expect(page.locator('main')).toContainText('Draft · $750.00');
        await expect(page.locator('#interactions')).toContainText('Legacy note');
        await page.goto('/leads/3?task=1');
        await expect(page.locator('#task-1')).toContainText('Follow up on the quote');
        await page.goto('/quotes/4');
        await expect(page.locator('main h1')).toContainText('Version 2');
        await page.goto('/quotes/3');
        await expect(page.locator('main h1')).toContainText('Version 1');
    });
});
