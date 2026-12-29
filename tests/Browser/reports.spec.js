import { test, shot } from './fixtures';
import { expect } from '@playwright/test';

test('11 · Alex can follow historical receipts in a new tab and return to the same cutoff', async ({
    page,
    session,
    context,
}) => {
    await session.signIn('alex');
    const main = page.getByRole('main');
    const management = page.getByRole('region', { name: 'Management' });
    for (const value of ['$1,000.00', '$350.00', '$650.00']) await expect(management).toContainText(value);
    await shot(page, 'phase4-home');
    await management.getByRole('link', { name: 'View reports' }).click();
    await expect(page.getByRole('link', { name: 'Reports', exact: true })).toHaveAttribute(
        'aria-current',
        'page',
    );
    await expect(main.getByRole('row').filter({ hasText: 'Nissi' })).toContainText('$150.00');
    await main.getByLabel('Report', { exact: true }).selectOption('collections');
    await expect(main.getByRole('heading', { name: 'Collections' })).toBeVisible();
    await main.getByLabel('Date range').selectOption('custom');
    await main.getByLabel('Start date').fill('2027-01-02');
    await main.getByLabel('End date').fill('2027-01-02');
    await main.getByRole('button', { name: 'Apply dates' }).click();
    const row = main.getByRole('row').filter({ hasText: 'Eli Reed' });
    await expect(row).toContainText('$750.00');
    await main.getByLabel('Referral source').selectOption({ label: 'Nissi' });
    await expect(page).toHaveURL(/source=4/);
    await page.reload();
    await expect(row).toContainText('$750.00');
    const summary = page.url();
    const amount = row.getByRole('link', { name: /Cash collected/ });
    await expect(amount).toHaveText('$250.00');
    const detail = await context.newPage();
    await detail.goto(await amount.getAttribute('href'));
    await expect(detail.getByRole('row').filter({ hasText: 'Eli Reed' })).toContainText('Receipt #2');
    await expect(detail.getByRole('main')).toContainText('Jan 2, 2027');
    await expect(detail.getByRole('main')).toContainText('current ledger');
    await detail.getByRole('link', { name: 'Eli Reed' }).click();
    await expect(detail).toHaveURL(/invoices\/2.+#receipt-2/);
    await expect(detail.locator('#receipt-2')).toContainText('$250.00');
    await detail.getByRole('link', { name: 'Back to Reports' }).click();
    await expect(detail.getByRole('heading', { name: /Cash collected/ })).toBeVisible();
    await detail.close();
    await row.getByRole('link', { name: /Outstanding/ }).click();
    await expect(page).toHaveURL(/metric=outstanding/);
    await expect(main.getByRole('table')).toContainText('$750.00');
    await page.goBack();
    await expect(page).toHaveURL(summary);
    await expect(row).toContainText('$750.00');
    await page.goForward();
    await expect(main.getByRole('heading', { name: /Outstanding/ })).toBeVisible();
    await main.getByRole('link', { name: 'Clear filters' }).click();
    await expect(page).toHaveURL(/\/reports$/);
    await expect(main.getByLabel('Scope')).toHaveValue('all');
    await session.signOut();
    await session.signIn('sam');
    await expect(management).toHaveCount(0);
    await expect(page.getByRole('link', { name: 'Reports', exact: true })).toHaveCount(0);
    expect((await page.request.get(summary)).status()).toBe(403);
    await page.goBack();
    await expect(main.getByRole('heading', { name: 'Sales by broker' })).toHaveCount(0);
});

test('11 · Stale filters, retry, invalid dates and genuine empty results', async ({ page, session }) => {
    await session.signIn('alex');
    await page.goto('/?scope=walkthrough');
    await expect(page.getByRole('region', { name: 'Management' })).toContainText(
        'Four sample customers only',
    );
    await page.getByRole('link', { name: 'View reports' }).click();
    await expect(page.getByLabel('Scope')).toHaveValue('walkthrough');
    await page.getByRole('link', { name: 'Show everyone' }).click();
    await expect(page.getByLabel('Scope')).toHaveValue('all');
    await page.goBack();
    await expect(page.getByLabel('Scope')).toHaveValue('walkthrough');
    const main = page.getByRole('main');
    const report = main.getByLabel('Report', { exact: true });
    let release;
    const pending = new Promise((resolve) => {
        release = resolve;
    });
    await page.route(
        /\/reports\?.*view=service/,
        async (route) => {
            await pending;
            await route.continue().catch(() => {});
        },
        { times: 1 },
    );
    const delayed = page.waitForRequest(/view=service/);
    await report.selectOption('service');
    await delayed;
    await expect(main.getByRole('status', { name: 'Updating results' })).toBeVisible();
    await report.selectOption('pipeline');
    await expect(main.getByRole('heading', { name: 'Pipeline' })).toBeVisible();
    release();
    await expect(
        main
            .getByRole('row')
            .filter({ hasText: 'Grand total' })
            .getByRole('link', { name: /Non-parked inquiries/ }),
    ).toHaveText('4');
    await page.route(/\/reports\?.*scope=all/, (route) => route.abort(), { times: 1 });
    await main.getByLabel('Scope').selectOption('all');
    await expect(main.getByRole('alert')).toContainText('Unable to refresh');
    await main.getByRole('button', { name: 'Retry' }).click();
    const active = main
        .getByRole('row')
        .filter({ hasText: 'Grand total' })
        .getByRole('link', { name: /Non-parked inquiries/ });
    await expect(active).not.toHaveText('4');
    await active.click();
    await expect(main.getByRole('button', { name: 'Next' })).toBeEnabled();
    await main.getByRole('button', { name: 'Next' }).click();
    await expect(main).toContainText('Page 2 of 2');
    await main.getByRole('link', { name: 'Clear filters' }).click();
    await expect(report).toHaveValue('broker');
    await main.getByLabel('Date range').selectOption('custom');
    await main.getByLabel('Start date').fill('2027-01-11');
    await main.getByLabel('End date').fill('2027-01-03');
    await main.getByRole('button', { name: 'Apply dates' }).click();
    await expect(main.getByRole('alert')).toContainText('on or after');
    await expect(main.getByLabel('End date')).toHaveAttribute('aria-invalid', 'true');
    await main.getByLabel('End date').fill('2027-01-15');
    await main.getByRole('button', { name: 'Apply dates' }).click();
    await expect(main.getByRole('table')).toContainText('$650.00');
    await main.getByLabel('Referral source').selectOption('unknown');
    await expect(main.getByRole('heading', { name: 'No matching records' })).toBeVisible();
    await main.getByRole('link', { name: 'Reset report' }).click();
    await expect(main.getByRole('table')).toContainText('$1,000.00');
});

test('11 and 12.B · Management, summaries and source tables at five layout widths', async ({
    page,
    session,
}) => {
    await session.signIn('alex');
    for (const [key, path] of Object.entries({
        home: '/',
        broker: '/reports',
        service: '/reports?view=service',
        pipeline: '/reports?view=pipeline',
        entries: '/reports?view=entries&scope=all',
        collections: '/reports?view=collections&range=custom&from=2027-01-01&to=2027-01-15',
        receipts: '/reports?metric=cash',
        invoice: '/reports?metric=outstanding',
        stages: '/reports?view=entries&metric=entries',
    })) {
        await page.goto(path);
        await expect(page.locator('main table').first()).toBeVisible();
        for (const width of [1440, 1280, 768, 720, 390]) {
            await page.setViewportSize({ width, height: width === 720 ? 480 : 900 });
            const clipped = await page.evaluate(() => {
                const problems = [];
                if (document.documentElement.scrollWidth > innerWidth) problems.push('page');
                for (const node of document.querySelectorAll(
                    'main select, main button, main input, main .panel, main a.btn',
                )) {
                    const rect = node.getBoundingClientRect();
                    if (rect.right > innerWidth + 1 || rect.x < -1)
                        problems.push(node.outerHTML.slice(0, 100));
                }
                return problems;
            });
            expect.soft(clipped, path + ' @ ' + width).toEqual([]);
            if (width === 390 && ['home', 'broker', 'collections', 'receipts'].includes(key))
                await shot(page, 'phase4-mobile-' + key);
            if (width === 1280 && ['pipeline', 'entries', 'collections'].includes(key))
                await shot(page, 'phase4-' + key);
        }
    }
});

test('12 · A payment form opened before two resets cannot alter the restored report', async ({
    page,
    session,
    context,
    demo,
}) => {
    await session.signIn('alex');
    const previous = await context.newPage();
    await previous.goto('/invoices/2');
    await previous.getByRole('button', { name: 'Record payment' }).click();
    const form = previous.getByRole('dialog');
    await form.getByLabel('Amount received (USD)').fill('150');
    await form.getByLabel('Payment reference').fill('Stale example');
    await page.goto('/setup');
    for (let attempt = 0; attempt < 2; attempt++) {
        await page.getByRole('button', { name: 'Reset demo data' }).click();
        await page.getByLabel('Type RESET').fill('RESET');
        await page.getByRole('button', { name: 'Reset demo', exact: true }).click();
        await expect(page.getByRole('dialog')).toHaveCount(0);
        expect(demo.query('select count(*) from receipts')).toBe('3');
    }
    await form.getByRole('button', { name: 'Save payment' }).click();
    await expect(previous.getByRole('alert')).toContainText('The demo has been reset.');
    await expect(form).toHaveCount(0);
    await previous.getByRole('button', { name: 'Reload', exact: true }).click();
    await expect(previous.getByRole('main').locator('dl')).toContainText('Balance$650.00');
    await previous.close();
    await page.goto('/reports');
    const total = page.getByRole('row').filter({ hasText: 'Grand total' });
    for (const amount of ['$1,000.00', '$350.00', '$650.00', '$150.00'])
        await expect(total).toContainText(amount);
    expect(demo.query("select count(*) from receipts where reference='Stale example'")).toBe('0');
});
