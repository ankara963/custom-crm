import { expect } from '@playwright/test';
import { test as base, shot } from './fixtures';
import { chromium } from 'playwright';
import { mkdirSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';

const nativeZoom = process.env.CRM_NATIVE_ZOOM === '1';
// Optional native zoom check. The profile lives only in the disposable fixture directory.
const test = nativeZoom
    ? base.extend({
          page: async ({ demo }, use) => {
              const profile = join(demo.dir, 'chrome');
              mkdirSync(join(profile, 'Default'), { recursive: true });
              writeFileSync(
                  join(profile, 'Default', 'Preferences'),
                  JSON.stringify({
                      partition: { default_zoom_level: { x: Math.log(2) / Math.log(1.2) } },
                  }),
              );
              const context = await chromium.launchPersistentContext(profile, {
                  headless: true,
                  channel: 'chrome',
                  baseURL: demo.url,
                  viewport: { width: 1440, height: 960 },
              });
              try {
                  const page = context.pages()[0];
                  await page.goto('/login');
                  const dimensions = () =>
                      page.evaluate(() => [innerWidth, innerHeight, outerWidth, devicePixelRatio]);
                  expect(await dimensions()).toEqual([720, 480, 1440, 2]);
                  await use(page);
                  expect(await dimensions()).toEqual([720, 480, 1440, 2]);
              } finally {
                  await context.close();
              }
          },
      })
    : base;

// Traverse the real tab order. Locator.press() would focus even an unreachable control.
function controls(page, keyboard) {
    const button = (name, scope = page) => scope.getByRole('button', { name, exact: true });
    const dialog = page.getByRole('dialog');
    const field = (name) => dialog.getByLabel(name);
    async function tabTo(target) {
        await expect(target).toBeVisible();
        await expect(target).toBeEnabled();
        for (let i = 0; i < 80; i++) {
            if (await target.evaluate((el) => el === document.activeElement)) return;
            await page.keyboard.press('Tab');
        }
        throw new Error('Tab cannot reach ' + target);
    }
    async function activate(target, key = 'Enter') {
        if (!keyboard) return target.click();
        await tabTo(target);
        await page.keyboard.press(key);
    }
    async function enter(target, value) {
        if (!keyboard) return target.fill(value);
        await tabTo(target);
        await page.keyboard.insertText(value);
    }
    async function choose(target, label) {
        if (!keyboard) return target.selectOption({ label });
        await tabTo(target);
        await page.keyboard.press(label[0].toLowerCase());
        await expect(target.locator('option:checked')).toHaveText(label);
    }
    async function navigate(name) {
        if (await button('Open navigation').isVisible()) await activate(button('Open navigation'));
        const target =
            name === 'Home'
                ? page.getByRole('link', { name: 'Leviosa Boost CRM Home', exact: true })
                : page
                      .getByRole('navigation', { name: 'Workspace' })
                      .getByRole('link', { name, exact: true });
        await activate(target);
    }
    return { dialog, button, field, activate, enter, choose, navigate };
}

for (const keyboard of [false, true]) {
    const description = nativeZoom
        ? (keyboard ? 'keyboard' : 'pointer') + ' at native 200%'
        : keyboard
          ? 'keyboard only at 200% equivalent'
          : 'desktop pointer';
    test.describe(description, () => {
        // The 1440 x 960 display at twice the scale provides a 720 x 480 layout viewport.
        if (keyboard && !nativeZoom)
            test.use({ viewport: { width: 720, height: 480 }, deviceScaleFactor: 2 });
        test('12.A–B · Reset, sign Maya, finish Eli, call Jo and reconcile the four people', async ({
            page,
            session,
            demo,
        }) => {
            const external = [];
            await page.context().route('**/*', (route) => {
                const { origin } = new URL(route.request().url());
                if (origin === demo.url) return route.continue();
                external.push(origin);
                return route.abort();
            });
            const main = page.getByRole('main');
            const { dialog, button, field, activate, enter, choose, navigate } = controls(page, keyboard);
            const submit = (name) => activate(button(name, dialog));
            async function downloadInvoice(person) {
                const pending = page.waitForEvent('download', { timeout: 18000 });
                await activate(main.getByRole('link', { name: 'Download PDF' }));
                const file = await pending;
                expect(await file.failure()).toBeNull();
                if (!keyboard && process.env.CRM_SHOTS)
                    await file.saveAs(join(process.env.CRM_SHOTS, 'phase4-' + person + '.pdf'));
            }
            const jo = main.getByRole('listitem').filter({ hasText: 'Jo Park' });
            async function signIn(staff) {
                if (!keyboard) return session.signIn(staff);
                await activate(page.getByRole('button', { name: new RegExp(staff, 'i') }));
                await enter(page.getByLabel('Password', { exact: true }), demo.passwords[staff]);
                await activate(button('Sign in'));
                await expect(main.getByRole('heading', { name: /Good afternoon/ })).toBeVisible();
            }
            async function switchTo(staff) {
                await activate(button('Account menu'));
                await activate(button('Sign out'));
                await expect(main.getByRole('heading', { name: 'Welcome back' })).toBeVisible();
                await signIn(staff);
            }
            await test.step('Reset with Alex, then find Jo in Sam’s queue', async () => {
                await page.goto('/login');
                await signIn('alex');
                await activate(button('Account menu'));
                await activate(page.getByRole('link', { name: 'Setup' }));
                await activate(button('Reset demo data'));
                await enter(field('Type RESET'), 'RESET');
                await submit('Reset demo');
                await expect(dialog).toHaveCount(0);
                expect(demo.query('select count(*) from leads')).toBe('24');
                await switchTo('sam');
                await activate(main.getByRole('link', { name: /Today.s Calls/ }));
                await expect(jo).toContainText('10:00 AM');
            });
            await test.step('Link Getzy’s referral, give Maya a quote, then record her agreement', async () => {
                await activate(button('Create lead'));
                await enter(field('Full name'), 'Maya Torres');
                await enter(field('Email'), 'maya@example.test');
                await activate(dialog.getByRole('radio', { name: /Link to Maya Torres/ }), 'Space');
                await activate(dialog.getByRole('radio', { name: 'Broker referral' }), 'Space');
                await choose(field('Referred by'), 'Getzy');
                await choose(field('Service interest'), 'Quick credit repair');
                await submit('Save');
                await activate(button('Convert', main));
                await activate(dialog.getByRole('radio', { name: /Reuse Maya Torres/ }), 'Space');
                await submit('Convert lead');
                await activate(main.getByRole('link', { name: 'Create quote' }));
                await enter(main.getByLabel('Quote amount (USD)'), '1200');
                await expect(main.getByLabel(/due date/i)).toHaveValue('2027-01-22');
                await activate(button('Save draft'));
                await activate(button('Mark quote given'));
                await choose(field('Channel'), 'Phone');
                await submit('Record quote given');
                await expect(main).toContainText('Pending');
                await expect(main).toContainText('Getzy');
                await activate(button('Record signed agreement', main));
                await expect(field('Signed at')).toHaveValue('2027-01-15T12:00');
                await enter(field('Agreement reference'), 'Maya demonstration');
                await submit('Confirm agreement');
                await expect(dialog).toHaveCount(0);
                await activate(page.getByRole('link', { name: 'View invoice', exact: true }));
                await expect(page).toHaveURL(/\/invoices\/\d+$/);
                await expect(main.locator('dl')).toContainText('Balance$1,200.00');
                await expect(main.locator('dl')).toContainText('Paid$0.00');
                await downloadInvoice('maya');
                expect(demo.query("select count(*) from leads where walkthrough_key='maya'")).toBe('2');
            });
            await test.step('Catch up Eli’s overdue payment and finish his work with a balance', async () => {
                await navigate('Invoices');
                await activate(main.getByRole('link', { name: /Eli Reed/ }));
                await expect(page).toHaveURL(/\/invoices\/\d+/);
                await expect(main.locator('dl')).toContainText('Overdue$150.00');
                await activate(button('Record payment', main));
                await enter(field('Amount received (USD)'), '150');
                await expect(field('Received on')).toHaveValue('2027-01-15');
                await enter(field('Payment reference'), 'Eli demonstration');
                await submit('Save payment');
                await expect(main.locator('dl')).toContainText('Overdue$0.00');
                await expect(main.locator('dl')).toContainText('Paid$500.00');
                await downloadInvoice('eli');
                await activate(button('Complete work', main));
                await activate(field('I confirm the work is complete.'), 'Space');
                await submit('Confirm completion');
                await expect(main).toContainText('Work completed');
                await expect(main.locator('dl')).toContainText('Balance$500.00');
            });
            await test.step('Reschedule Jo and verify Rae is outside the converted board', async () => {
                await navigate('Home');
                await activate(main.getByRole('link', { name: /Today.s Calls/ }));
                await activate(button('Simulated call', jo));
                await submit('Start demo call');
                await submit('End');
                await choose(field('Outcome'), 'No answer');
                await choose(field('Next step'), 'Schedule callback');
                await expect(field('Due date and time')).toHaveValue('2027-01-16T10:00');
                await submit('Save simulated call');
                await expect(jo).toHaveCount(0);
                await choose(main.getByLabel('Due date'), 'Future');
                await expect(jo).toContainText('Jan 16, 2027');
                await expect(jo).toContainText('Simulated · No answer');
                await choose(main.getByLabel('Queue', { exact: true }), 'Cold calls');
                await expect(page).toHaveURL(/view=cold/);
                await choose(main.getByLabel('Sort', { exact: true }), 'Newest first');
                await expect(main).toContainText('Rae Lin');
                await navigate('Deals');
                await expect(main.getByRole('article')).toHaveCount(4);
                await expect(main.getByRole('article', { name: /Maya Torres/ })).toHaveCount(2);
                await expect(main).not.toContainText('Rae Lin');
                await expect(main.getByRole('region', { name: 'Completed', exact: true })).toContainText(
                    'Balance $500.00',
                );
                expect(demo.query('select count(*) from contacts')).toBe('4');
                expect(demo.query('select count(*) from leads where walkthrough_key is not null')).toBe('5');
                if (!keyboard) await shot(page, 'phase4-board');
                await switchTo('alex');
            });
            await test.step('Reconcile Alex’s totals with Getzy’s only January agreement', async () => {
                for (const amount of ['$2,200.00', '$500.00', '$1,700.00'])
                    await expect(main).toContainText(amount);
                await navigate('Reports');
                await expect(page).toHaveURL(/\/reports/);
                await choose(main.getByLabel('Scope'), 'Walkthrough');
                await expect(main).toContainText('Four sample customers only');
                const getzy = main.getByRole('row').filter({ hasText: 'Getzy' });
                const booked = getzy.getByRole('link', { name: /booked/i }).filter({ hasText: '$1,200.00' });
                await expect(booked).toBeVisible();
                await expect(getzy).toContainText('$0.00');
                if (!keyboard) {
                    if (!nativeZoom)
                        await expect(
                            page.getByRole('link', { name: 'Reports', exact: true }),
                        ).toHaveAttribute('aria-current', 'page');
                    await shot(page, 'phase4-walkthrough');
                }
                await activate(booked);
                await expect(page).toHaveURL(/metric=booked/);
                const deal = main.getByRole('row').filter({ hasText: 'Maya Torres' });
                await expect(deal).toHaveCount(1);
                await expect(deal).toContainText('$1,200.00');
                if (!keyboard) await shot(page, 'phase4-getzy');
            });
            expect(external).toEqual([]);
        });
    });
}
