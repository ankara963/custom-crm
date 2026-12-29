import { randomUUID } from 'node:crypto';
import { expect } from '@playwright/test';
import { test, shot } from './fixtures';
import { checkInvoice } from './check-invoice.mjs';

test.use({ emptyWorkspace: true });

async function sampleSale(page, demo) {
    const cookie = (await page.context().cookies()).find((item) => item.name === 'XSRF-TOKEN');
    const generation = demo.query('SELECT generation FROM demo_states');
    const post = async (path, data) => {
        const result = await page.request.post(demo.url + path, {
            maxRedirects: 0,
            headers: { Accept: 'application/json', 'X-XSRF-TOKEN': decodeURIComponent(cookie.value) },
            data: { generation, request_key: randomUUID(), ...data },
        });
        expect([200, 302], await result.text()).toContain(result.status());
    };
    await post('/setup/services', { name: 'Quick credit repair' });
    await post('/leads', {
        name: 'QA Riley Demo',
        email: 'qa-riley@example.test',
        source: 'direct',
        service_id: 1,
        owner_id: 1,
    });
    const { review, lead } = await (await page.request.get(demo.url + '/leads/1/conversion')).json();
    await post('/leads/1/convert', {
        choice: 'new',
        service_id: 1,
        name: 'QA Riley Demo - Quartz71',
        review,
        version: lead.version,
    });
    await post('/deals/1/quotes', {
        deal_version: 1,
        current_quote_id: null,
        amount: '1000',
        payment_type: 'installments',
        rows: ['2027-01-15', '2027-01-22', '2027-02-22', '2027-03-22'].map((due_date, i) => ({
            due_date,
            kind: i ? 'installment' : 'deposit',
            amount: '250',
        })),
    });
    await post('/quotes/1/give', {
        deal_version: 2,
        current_quote_id: null,
        revision: 1,
        channel: 'phone',
        occurred_at: '2027-01-15T12:00',
    });
    await post('/deals/1/receipts', {
        quote_id: 1,
        amount: '250',
        received_on: '2027-01-15',
        reference: 'QA-QUARTZ71-DEP',
    });
    await post('/deals/1/complete', { quote_id: 1, confirmed: true, callback: false });
}

test('S01 · Both routes print the staged sample and a failed download leaves a retry on the invoice', async ({
    page,
    demo,
    session,
}) => {
    await session.signIn('alex');
    await sampleSale(page, demo);
    await checkInvoice(page, process.env.CRM_SHOTS);
    const other = await page.context().newPage();
    await other.goto('/invoices/1');
    await other.route(
        '**/invoices/1/pdf?*',
        (route) =>
            route.fulfill({
                status: 503,
                json: { reference: 'PDF-1234ABCDEF56', message: 'Private error details' },
            }),
        { times: 1 },
    );
    await other.getByRole('link', { name: 'Download PDF' }).click();
    await expect(other.getByRole('alert')).toContainText('PDF-1234ABCDEF56');
    await expect(other.getByRole('main')).not.toContainText('Private error details');
    await expect(other).toHaveURL(/\/invoices\/1$/);
    await shot(other, 'invoice-retry');
    await other.route(
        '**/invoices/1/pdf?*',
        (route) =>
            route.fulfill({ status: 200, contentType: 'application/pdf', body: '%PDF-1.4\ntruncated' }),
        { times: 1 },
    );
    await other.getByRole('button', { name: 'Retry' }).click();
    await expect(other.getByRole('alert')).toContainText('Download interrupted');
    await expect(other).toHaveURL(/\/invoices\/1$/);
    const pending = other.waitForEvent('download');
    await other.getByRole('button', { name: 'Retry' }).click();
    expect(await (await pending).failure()).toBeNull();
    expect(demo.query('SELECT count(*) FROM receipts')).toBe('1');
    expect(demo.query("SELECT count(*) FROM client_file_events WHERE action = 'Downloaded'")).toBe('3');
    await other.close();
});

test('S07 · Empty contacts explain conversion and the direct customer stays reachable after completion', async ({
    page,
    demo,
    session,
}) => {
    await session.signIn('alex');
    const main = page.getByRole('main');
    await page.goto('/contacts');
    await expect(main).toContainText('Convert a lead');
    await expect(main.getByText('Clear filters')).toHaveCount(0);
    await main.getByRole('link', { name: 'Open Leads' }).click();
    await expect(main).toContainText('No leads yet');
    await sampleSale(page, demo);
    await page.goto('/leads');
    await expect(main).toContainText('Converted leads move to Deals');
    await expect(main.getByRole('link', { name: 'View deals' })).toHaveAttribute('href', '/deals');
    await expect(main.getByRole('link', { name: 'View contacts' })).toHaveAttribute('href', '/contacts');
    await page.goto('/');
    const recent = main.getByRole('link', { name: 'QA Riley Demo', exact: true });
    await expect(recent).toHaveCount(1);
    await main.getByRole('link', { name: 'Exclude QA sale' }).click();
    await expect(main).toContainText('Scope excludes QA Riley Demo');
    const source = main.getByLabel('Recent work source');
    await source.selectOption('broker');
    await expect(recent).toHaveCount(0);
    await expect(main).toContainText('Scope excludes QA Riley Demo');
    await source.selectOption('all');
    await recent.click();
    await expect(page).toHaveURL(/\/deals\/1\?/);
    await expect(main).toContainText('Quartz71');
});
