import { expect } from '@playwright/test';

export async function quotes(page, session, demo) {
    await session.signIn('sam');
    await page.goto('/deals/3/quote');
    const field = (name) => page.getByLabel(name, { exact: true });
    const button = (name) => page.getByRole('button', { name, exact: true });
    const payment = page.getByRole('combobox', { name: 'Payment type', exact: true });
    const save = button('Save draft');
    const installments = page.locator('input[id^="row-amount-"]');
    const pending = page.locator('[data-stage="Pending"]');
    const confirmNext = () => page.once('dialog', (dialog) => dialog.accept());

    await expect(field('Quote amount (USD)')).toHaveValue('600.00');
    await field('Quote amount (USD)').fill('1000');
    await expect(field('Pay in full amount')).toHaveValue('1000');
    await payment.selectOption('installments');
    await expect(installments).toHaveCount(3);
    for (const [i, value] of ['333.33', '333.33', '333.34'].entries()) {
        await expect(installments.nth(i)).toHaveValue(value);
    }

    await field('Installment 2 due date').fill('2027-02-25');
    await field('Installment 3 amount').fill('333.35');
    await expect(page.getByText('Over by $0.01')).toBeVisible();
    await expect(save).toBeDisabled();
    page.once('dialog', (dialog) => dialog.dismiss());
    await payment.selectOption('full');
    await expect(payment).toHaveValue('installments');
    await expect(field('Installment 2 due date')).toHaveValue('2027-02-25');
    await expect(field('Installment 3 amount')).toHaveValue('333.35');
    confirmNext();
    await payment.selectOption('full');
    await expect(installments).toHaveCount(1);

    await payment.selectOption('installments');
    await page.getByRole('checkbox', { name: 'Include deposit' }).check();
    await field('Deposit amount').fill('250');
    const splitBalance = button('Split the remaining $750.00');
    await expect(splitBalance).toBeVisible();
    await expect(page.getByText('Over by $250.00')).toBeVisible();
    await expect(save).toBeDisabled();
    await field('Installment 2 due date').fill('2027-02-25');
    await field('Installment 3 amount').fill('225');
    page.once('dialog', (dialog) => dialog.dismiss());
    await splitBalance.click();
    await expect(field('Installment 3 amount')).toHaveValue('225');
    confirmNext();
    await splitBalance.click();
    await expect(field('Installment 2 due date')).toHaveValue('2027-02-25');
    await expect(installments).toHaveCount(4);
    for (let i = 1; i <= 3; i++) await expect(installments.nth(i)).toHaveValue('250.00');
    await field('Installment 3 amount').fill('200');
    await expect(page.getByText('Remaining $50.00')).toBeVisible();
    await expect(save).toBeDisabled();
    await field('Installment 3 amount').fill('250');
    await page.getByRole('textbox', { name: 'Private notes' }).fill('Staff-only quote check');
    await save.click();
    await expect(page).toHaveURL(/\/quotes\/\d+$/);
    const draftUrl = page.url();
    await expect(page.getByText('Staff-only quote check')).toBeVisible();
    const preview = page.waitForEvent('popup');
    await page.getByRole('link', { name: 'Preview' }).click();
    const sample = await preview;
    await sample.emulateMedia({ media: 'print' });
    await expect(sample.locator('tbody tr')).toHaveCount(4);
    await expect(sample.locator('main')).toContainText('Jo Park');
    await expect(sample.locator('main')).not.toContainText('Staff-only quote check');
    await expect(sample.locator('main')).not.toContainText('Mark quote given');
    await sample.close();

    await page.goto('/deals?layout=kanban');
    await page.reload();
    await expect(pending.locator('header')).toContainText('$600.00');
    await expect(pending.getByText('Draft')).toBeVisible();

    await page.goto(draftUrl);
    await button('Mark quote given').click();
    const dialog = page.getByRole('dialog', { name: 'Mark quote given' });
    await expect(dialog).toContainText('$1,000.00');
    await dialog.getByLabel('Channel').selectOption('phone');
    await dialog.getByRole('button', { name: 'Record quote given' }).click();
    await expect(page).toHaveURL(/\/deals\/3$/);
    await button('Record payment').click();
    const receipt = page.getByRole('dialog', { name: 'Record payment' });
    await expect(receipt.getByRole('listitem')).toHaveText([
        /Deposit · Jan 15, 2027.*\$250.00/,
        /Installment 1 .*\$250.00/,
        /Installment 2 · Feb 25, 2027.*\$250.00/,
        /Installment 3 .*\$250.00/,
    ]);
    const amount = receipt.getByLabel('Amount received (USD)');
    await amount.fill('1000.01');
    await expect(button('Save payment')).toBeDisabled();
    await expect(receipt.getByRole('alert')).toContainText('$1,000.00');
    await amount.fill('250');
    await expect(button('Save payment')).toBeEnabled();
    await receipt.getByRole('button', { name: 'Cancel' }).click();
    await page.goto('/deals?layout=kanban');
    await expect(pending.locator('header')).toContainText('$1,000.00');
    await expect(pending.getByText('Draft')).toHaveCount(0);
    await page.goto('/quotes');
    await field('Search quotes').fill('Jo Park');
    await expect(page.getByRole('link', { name: /Jo Park.*Version/ })).toHaveCount(2);
    expect(demo.query("SELECT count(*) FROM lead_events WHERE lead_id=3 AND type='pending'")).toBe('1');

    // Stretch the printed customer copy on the disposable fixture only.
    const longName = 'Sample'.repeat(20);
    demo.query("UPDATE services SET name='" + longName + "' WHERE id=1");
    await page.goto('/deals/3/quote');
    await field('Number of installments').fill('48');
    confirmNext();
    await button('Split equally').click();
    await expect(installments).toHaveCount(49);
    await save.click();
    await expect(page).toHaveURL(/\/quotes\/\d+$/);
    await page.goto(page.url() + '/preview');
    await page.setViewportSize({ width: 620, height: 800 });
    await page.emulateMedia({ media: 'print' });
    await expect(page.getByRole('heading', { name: longName })).toBeVisible();
    await expect(page.locator('tbody tr')).toHaveCount(49);
    await expect(page.locator('tbody tr').last()).toContainText('Installment 48');
    expect(await page.locator('main').evaluate((el) => el.scrollWidth <= el.clientWidth)).toBe(true);
    const pdf = await page.pdf({ format: 'Letter' });
    expect(pdf.toString('latin1').match(/\/Type\s*\/Page\b/g)?.length).toBeGreaterThan(1);
}
