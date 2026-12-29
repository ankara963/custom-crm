import { expect } from '@playwright/test';
import { randomUUID } from 'node:crypto';
import { mkdir, writeFile } from 'node:fs/promises';
import { join } from 'node:path';

export async function files(page, session, demo) {
    await session.signIn('alex');
    await page.goto('/contacts/2');
    const panel = page.getByRole('region', { name: 'Sample files' });
    const row = (name) => panel.getByRole('article').filter({ hasText: name });
    const restricted = row('Identification placeholder').getByRole('link', { name: 'Preview' });
    await expect(restricted).toBeVisible();
    const copied = await restricted.getAttribute('href');
    const other = await page.context().newPage();
    await other.goto(demo.url + copied);
    await expect(other.getByRole('heading', { name: 'Identification placeholder' })).toBeVisible();
    await other.goto(demo.url + '/');
    await session.signOut();
    await session.signIn('sam');
    await other.goBack();
    await expect(other.getByText('Identification placeholder')).toHaveCount(0);
    await other.close();
    const denied = await page.request.get(demo.url + copied);
    expect(denied.status()).toBe(404);
    await page.goto('/contacts/2');
    await expect(panel.getByRole('article')).toHaveCount(2);
    await expect(row('SAMPLE-0002')).toHaveCount(1);
    const search = panel.getByRole('searchbox');
    await search.fill('Identification');
    await expect(panel).toContainText('No matching samples');
    await search.clear();

    await panel.getByRole('button', { name: 'Add sample file' }).click();
    const dialog = page.getByRole('dialog');
    const template = dialog.getByLabel('Sample template');
    await expect(template).toBeFocused();
    await expect(template).not.toContainText('Social Security');
    await template.selectOption('credit_example');
    await dialog.getByLabel('Link to').selectOption('2');
    await dialog.getByRole('button', { name: 'Link sample' }).click();
    const report = row('Credit report example');
    await expect(report).toHaveCount(1);
    await page.goto('/deals/2');
    await expect(report).toBeVisible();
    await report.getByRole('button', { name: 'Change category' }).click();
    await expect(dialog.getByLabel('File category')).not.toContainText('Social Security');
    await dialog.getByLabel('File category').selectOption('agreement');
    await dialog.getByRole('button', { name: 'Save category' }).click();
    await expect(report).toContainText('Agreements');
    await report.getByRole('button', { name: 'Remove' }).click();
    await dialog.getByRole('button', { name: 'Cancel' }).click();
    await expect(report).toHaveCount(1);
    await report.getByRole('button', { name: 'Remove' }).click();
    await dialog.getByRole('button', { name: 'Remove link' }).click();
    await expect(panel.getByRole('article')).toHaveCount(2);
    await page.reload();
    await expect(row('SAMPLE-0002')).toHaveCount(1);
    await expect(report).toHaveCount(0);
    const download = page.waitForEvent('download');
    await row('SAMPLE-0002').getByRole('link', { name: 'PDF' }).click();
    const document = await download;
    expect(document.suggestedFilename()).toBe('SAMPLE-0002.pdf');
    expect(await document.failure()).toBeNull();

    // Exercise the real local print engine with long terms on a new version of Jo's quote.
    const generation = demo.query('SELECT generation FROM demo_states');
    const csrf = (await page.context().cookies()).find((cookie) => cookie.name === 'XSRF-TOKEN');
    const post = async (path, data) =>
        page.request.post(demo.url + path, {
            headers: { Accept: 'application/json', 'X-XSRF-TOKEN': decodeURIComponent(csrf.value) },
            maxRedirects: 0,
            data: { generation, request_key: randomUUID(), ...data },
        });
    demo.query("UPDATE services SET name='" + 'Sample'.repeat(20) + "' WHERE id=1");
    const revision = { deal_version: 1, current_quote_id: 3 };
    const rows = Array.from({ length: 60 }, (_, i) => ({
        amount: '10.00',
        kind: 'installment',
        due_date: new Date(Date.UTC(2027, i, 22)).toISOString().slice(0, 10),
    }));
    const draft = await post('/deals/3/quotes', {
        ...revision,
        amount: '600.00',
        payment_type: 'installments',
        rows,
    });
    expect(draft.status()).toBe(302);
    const id = Number(demo.query('SELECT id FROM quotes WHERE deal_id=3 AND version=2'));
    const given = await post('/quotes/' + id + '/give', {
        ...revision,
        deal_version: 2,
        revision: 1,
        channel: 'phone',
        occurred_at: '2027-01-15T12:00',
    });
    expect(given.status()).toBe(302);
    const close = await post('/deals/3/signature', {
        quote_id: id,
        occurred_at: '2027-01-15T12:00',
        reference: 'Print test',
    });
    expect(close.status()).toBe(200);
    const invoice = (await close.json()).invoice_id;
    expect(demo.query('SELECT count(*) FROM sample_files WHERE invoice_id=' + invoice)).toBe('1');
    const pdf = await page.request.get(demo.url + '/invoices/' + invoice + '/pdf?generation=' + generation);
    expect(pdf.status()).toBe(200);
    const buffer = await pdf.body();
    if (process.env.CRM_SHOTS) {
        await mkdir(process.env.CRM_SHOTS, { recursive: true });
        await writeFile(join(process.env.CRM_SHOTS, 'sample-long-invoice.pdf'), buffer);
    }
    const body = buffer.toString('latin1');
    expect(body).toMatch(/^%PDF-/);
    expect(body).toContain('(Installment 60)');
    expect(body).toContain('(2027-01-22)');
    expect(body).toContain('(2031-12-22)');
    expect(body.match(/\/Type\s*\/Page\b/g)?.length).toBeGreaterThan(1);
}
