import { expect } from '@playwright/test';
import { test, shot } from './fixtures';

test('F03 · Two tabs can review a matching receipt without posting it twice', async ({
    page,
    session,
    demo,
}) => {
    await session.signIn('sam');
    const other = await page.context().newPage();
    try {
        for (const tab of [page, other]) {
            await tab.goto('/invoices/2');
            await tab.getByRole('button', { name: 'Record payment' }).click();
            const dialog = tab.getByRole('dialog');
            await dialog.getByLabel('Amount received (USD)').fill('50');
            await dialog.getByLabel('Payment reference').fill(tab === page ? 'REF-1001' : '  ref-1001  ');
        }

        await page.getByRole('button', { name: 'Save payment' }).dblclick();
        await expect(page.getByRole('dialog')).toHaveCount(0);
        await other.getByRole('button', { name: 'Save payment' }).click();
        const conflict = other.getByRole('dialog', { name: 'Payment already recorded' });
        await expect(conflict.getByRole('alert')).toBeFocused();
        await expect(conflict).toContainText('Recorded by Sam');
        await expect(conflict).toContainText('REF-1001');
        await expect(conflict.getByRole('button', { name: 'Save payment' })).toHaveCount(0);
        await shot(other, 'qa-duplicate-payment');
        await conflict.getByRole('link', { name: 'Review payment history' }).click();
        await expect(other).toHaveURL(/\/invoices\/2#payment-history$/);
        await expect(other.getByRole('heading', { name: 'REF-1001' })).toHaveCount(1);
        await expect(other.getByRole('main').locator('dl')).toContainText('Balance$600.00');

        await other.getByRole('button', { name: 'Record payment' }).click();
        await other.getByLabel('Amount received (USD)').fill('50');
        await other.getByLabel('Payment reference').fill('Not received');
        await other.getByRole('button', { name: 'Cancel' }).click();
        expect(
            demo.query("SELECT count(*) FROM receipts WHERE invoice_id=2 AND received_on='2027-01-15'"),
        ).toBe('1');
        expect(demo.query('SELECT sum(amount_cents) FROM receipts WHERE invoice_id=2')).toBe('40000');
    } finally {
        await other.close();
    }
});

test('F02 · Backdated receipts match the schedule, cash history and printed invoice', async ({
    page,
    session,
}) => {
    await session.signIn('alex');
    await page.goto('/invoices/2');
    const main = page.getByRole('main');
    for (const day of ['14', '11']) {
        await main.getByRole('button', { name: 'Record payment' }).click();
        const dialog = page.getByRole('dialog');
        await dialog.getByLabel('Amount received (USD)').fill('150');
        await dialog.getByLabel('Received on').fill('2027-01-' + day);
        await dialog.getByLabel('Payment reference').fill('TEST-' + day);
        await dialog.getByRole('button', { name: 'Save payment' }).click();
        await expect(dialog).toHaveCount(0);
    }
    const summary = main.locator('dl').first();
    for (const amount of ['Paid$650.00', 'Balance$350.00', 'Overdue$0.00'])
        await expect(summary).toContainText(amount);
    await shot(page, 'qa-backdated');
    const download = page.waitForEvent('download', { timeout: 18000 });
    await main.getByRole('link', { name: 'Download PDF' }).click();
    const invoice = await download;
    expect(await invoice.failure()).toBeNull();
    if (process.env.CRM_SHOTS) await invoice.saveAs(process.env.CRM_SHOTS + '/qa-backdated.pdf');
    await page.goto('/reports?view=collections&range=custom&from=2027-01-01&to=2027-01-12');
    const row = main.getByRole('row').filter({ hasText: 'Eli Reed' });
    await expect(row.getByRole('link', { name: /Cash collected/ })).toHaveText('$500.00');
    await expect(row.getByRole('link', { name: /Outstanding/ })).toHaveText('$500.00');
    await expect(row.getByRole('cell', { name: '$0.00', exact: true })).toHaveCount(1);
    await row.getByRole('link', { name: /Cash collected/ }).click();
    await expect(main.getByRole('table')).toContainText('TEST-11');
    await expect(main.getByRole('table')).not.toContainText('TEST-14');
    await shot(page, 'qa-cutoff');
});
