import { expect } from '@playwright/test';
import { test, shot } from './fixtures';

const screens = [
    '/login',
    '/leads',
    '/leads?view=converted',
    '/leads/4',
    '/contacts',
    '/contacts/2',
    '/calls?staff=2',
    '/calls?view=cold&staff=2',
    '/tasks',
    '/deals',
    '/deals?layout=list',
    '/deals/3',
    '/deals/3/quote',
    '/quotes',
    '/quotes/3',
    '/quotes/3/preview',
    '/invoices',
    '/invoices/2',
    '/brokers',
    '/brokers/1',
    '/setup',
];
const sizes = [
    [1440, 960],
    [1280, 800],
    [768, 1024],
    [390, 844],
    [720, 480],
];

test('12.B · CRM screens keep actions and long service names within the page at each width', async ({
    page,
    session,
    demo,
}) => {
    const service = 'Business'.repeat(15);
    demo.query("UPDATE services SET name='" + service + "' WHERE id=1");
    for (const path of screens) {
        if (path === '/leads') await session.signIn('alex');
        await page.goto(path);
        await expect(page.locator('main h1'), path).toBeVisible();
        await page.evaluate(() => document.fonts.ready);
        if (path === '/deals') await expect(page.getByRole('main')).toContainText(service);
        for (const [width, height] of sizes) {
            await page.setViewportSize({ width, height });
            const issues = await page.evaluate(() => {
                const clipped = [];
                if (document.documentElement.scrollWidth > innerWidth) clipped.push('document overflow');
                for (const el of document.querySelectorAll(
                    'main button,main a.btn,main select, main .panel',
                )) {
                    if (!el.clientWidth || el.closest('table')) continue;
                    const rect = el.getBoundingClientRect();
                    if (
                        rect.x < -1 ||
                        rect.right > innerWidth + 1 ||
                        (el.tagName !== 'SELECT' &&
                            el.scrollWidth > el.clientWidth + 1 &&
                            getComputedStyle(el).overflowX === 'hidden')
                    )
                        clipped.push(el.getAttribute('aria-label') || el.innerText.slice(0, 48));
                }
                return clipped;
            });
            expect.soft(issues, path + ' at ' + width + 'px').toEqual([]);
            if (path === '/leads?view=converted' && width === 1280) {
                const table = page.getByRole('table');
                const name = table.getByRole('rowheader').first();
                const start = (await name.boundingBox()).x;
                await table.evaluate((el) => (el.parentElement.scrollLeft = el.scrollWidth));
                expect((await name.boundingBox()).x).toBeCloseTo(start, 0);
                await expect(table.getByRole('link', { name: 'Deal', exact: true }).first()).toBeInViewport();
            }
            if (
                [
                    '/deals',
                    '/calls?view=cold&staff=2',
                    '/quotes/3',
                    '/invoices',
                    '/leads?view=converted',
                    '/setup',
                ].includes(path)
            ) {
                await shot(page, 'phase4-' + path.slice(1).replace(/[^a-z0-9]/g, '-') + '-' + width);
            }
        }
    }
});

async function tabTo(page, locator) {
    await expect(locator).toBeVisible();
    for (let i = 0; i < 60; i++) {
        if (await locator.evaluate((el) => document.activeElement === el)) return;
        await page.keyboard.press('Tab');
    }
    await expect(locator).toBeFocused();
}

// Half the CSS viewport at double density reproduces the layout of 1440 × 960 at 200% browser zoom.
for (const zoom of [1, 2]) {
    test.describe('Desktop at ' + zoom * 100 + '% layout', () => {
        test.use({ viewport: { width: 1440 / zoom, height: 960 / zoom }, deviceScaleFactor: zoom });
        test('12.A–B · Keyboard Move records full payment before signing and leaves the job Closed', async ({
            page,
            session,
            demo,
        }) => {
            await session.signIn('alex');
            await page.goto('/setup');
            await page.getByRole('button', { name: 'Reset demo data' }).click();
            await page.getByLabel('Type RESET').fill('RESET');
            await page.getByRole('button', { name: 'Reset demo', exact: true }).click();
            await expect(page.getByRole('dialog')).toHaveCount(0);
            await session.signOut();
            await session.signIn('sam');
            await page.goto('/deals');
            const dialog = page.getByRole('dialog');
            const move = page
                .getByRole('region', { name: 'Pending', exact: true })
                .getByRole('button', { name: /Move Jo Park/ });
            const press = (key) => page.keyboard.press(key);
            const activate = async (locator) => {
                await tabTo(page, locator);
                await press('Enter');
            };
            await activate(move);
            const stage = dialog.getByLabel('Move to');
            await expect(stage).toBeFocused();
            await expect(stage.getByRole('option')).toHaveText(['Select a stage', 'Closed']);
            await press('Escape');
            await expect(move).toBeFocused();
            await press('Enter');
            await expect(stage).toBeFocused();
            await press('c');
            await expect(stage).toHaveValue('Closed');
            await activate(dialog.getByRole('button', { name: 'Record payment' }));
            const amount = dialog.getByLabel('Amount received (USD)');
            await expect(amount).toBeFocused();
            await page.keyboard.type('601');
            const save = dialog.getByRole('button', { name: 'Save payment' });
            await expect(save).toBeDisabled();
            await expect(amount).toHaveAttribute('aria-invalid', 'true');
            await expect(amount).toBeFocused();
            await expect(dialog).toContainText('The maximum payment is $600.00.');
            await expect(save).toBeInViewport();
            await shot(page, 'phase4-payment-error-' + zoom);
            await press('ControlOrMeta+a');
            await page.keyboard.type('600');
            await expect(save).toBeEnabled();
            await tabTo(page, dialog.getByLabel('Payment reference'));
            await page.keyboard.type('Sample settlement');
            await activate(save);
            await expect(dialog).toHaveCount(0);
            const job = page
                .getByRole('region', { name: 'Closed', exact: true })
                .getByRole('article', { name: /Jo Park/ });
            await expect(job).toContainText('Balance $0.00');
            await activate(job.getByRole('link', { name: /Balance/ }));
            const main = page.getByRole('main');
            await expect(main).toContainText('Paid in full');
            await activate(main.getByRole('button', { name: 'Record signed agreement' }));
            await tabTo(page, dialog.getByLabel('Agreement reference'));
            await page.keyboard.type('Confirmed after payment');
            await activate(dialog.getByRole('button', { name: 'Confirm agreement' }));
            await expect(dialog).toHaveCount(0);
            await expect(main).toContainText('Confirmed after payment');
            await expect(main.getByRole('button', { name: 'Complete work', exact: true })).toBeEnabled();
            expect(demo.query('SELECT stage FROM leads WHERE id=3')).toBe('Closed');
            expect(demo.query('SELECT count(*) FROM invoices WHERE deal_id=3')).toBe('1');
            expect(
                demo.query(
                    'SELECT sum(amount_cents) FROM receipts WHERE invoice_id IN (SELECT id FROM invoices WHERE deal_id=3)',
                ),
            ).toBe('60000');
            const pdf = page.waitForEvent('download', { timeout: 18000 });
            await main.getByRole('link', { name: 'Download PDF' }).click();
            const download = await pdf;
            expect(await download.failure()).toBeNull();
            if (process.env.CRM_SHOTS && zoom === 1)
                await download.saveAs(process.env.CRM_SHOTS + '/phase4-payment-first.pdf');
            await session.signOut();
            await session.signIn('alex');
            await page.goto('/reports?source=direct');
            const total = main.getByRole('row').filter({ hasText: 'Grand total' });
            await expect(total.getByRole('link', { name: /Won jobs/ })).toHaveText('1');
            for (const measure of ['Booked', 'Cash collected']) {
                await expect(total.getByRole('link', { name: new RegExp(measure) })).toHaveText('$600.00');
            }
            await expect(total.getByRole('cell', { name: '$0.00' })).toHaveCount(2);
        });
    });
}

test('Workspace keeps the core routes and authorized Outlook with secondary pages inside their sections', async ({
    page,
    session,
}) => {
    const workspace = page.getByRole('navigation', { name: 'Workspace' });
    const main = page.getByRole('main');
    const link = (scope, name) => scope.getByRole('link', { name, exact: true });
    const common = ['Leads', 'Deals', 'Calls', 'Invoices'];
    const admin = [...common, 'Reports', 'Outlook'];
    async function expectLogo(scope, compact = false) {
        const image = scope.getByRole('img', { name: 'Leviosa Boost CRM' });
        await expect(image).toBeVisible();
        await expect(image).toHaveAttribute('src', compact ? '/leviosa.svg' : '/leviosa-boost.png');
        await expect.poll(() => image.evaluate((el) => el.naturalWidth)).toBeGreaterThan(0);
    }
    await page.setViewportSize({ width: 320, height: 700 });
    await page.goto('/login');
    await expectLogo(page);
    await expect(page.getByText('Demo data', { exact: true })).toBeInViewport({ ratio: 1 });
    await shot(page, 'login-narrow');
    await page.setViewportSize({ width: 1440, height: 960 });
    await session.signIn('sam');
    await expectLogo(page);
    async function checkSecondaryPages() {
        for (const [parent, shortcut, destination] of [
            ['Leads', 'Contacts', 'Contacts'],
            ['Leads', 'Brokers', 'Brokers'],
            ['Deals', 'All quotes', 'Quotes'],
            ['Calls', 'My tasks', 'Tasks'],
        ]) {
            await link(workspace, parent).click();
            await link(main, shortcut).click();
            await expect(main.getByRole('heading', { name: destination, exact: true })).toBeVisible();
            await expect(link(workspace, parent)).toHaveAttribute('aria-current', 'page');
        }
    }
    await expect(workspace.getByRole('link')).toHaveText(common);
    await checkSecondaryPages();
    await session.signOut();
    await session.signIn('alex');
    await expect(workspace.getByRole('link')).toHaveText(admin);
    await page.getByRole('button', { name: 'Toggle sidebar' }).click();
    await expectLogo(page, true);
    await shot(page, 'compact-sidebar');
    await expect(workspace.getByRole('link')).toHaveCount(admin.length);
    for (const name of admin) await expect(link(workspace, name)).toBeVisible();
    await checkSecondaryPages();
    await page.setViewportSize({ width: 390, height: 844 });
    await page.getByRole('button', { name: 'Open navigation' }).click();
    await expect(workspace.getByRole('link')).toHaveText(admin);
    await expectLogo(page.getByRole('dialog'));
    await shot(page, 'qa-mobile-nav');
    await link(page.getByRole('dialog'), 'Leviosa Boost CRM Home').click();
    await expect(page.getByRole('region', { name: 'My work' })).toBeVisible();
    await expect(page.getByRole('dialog')).toHaveCount(0);
});
