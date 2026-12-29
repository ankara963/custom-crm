import { expect } from '@playwright/test';
import { test, shot } from './fixtures';
import { activities } from './activities';
import { deals, maya } from './deals';
import { quotes } from './quotes';

test('05 · Call Jo, record No answer and schedule Rae from the cold queue', async ({ page, session, demo }) =>
    activities(page, session, demo));
test('06 · Convert Rae and try drag and keyboard moves', async ({ page, session, demo }) =>
    deals(page, session, demo));
test('06–07 · Maya returns through Getzy for a $1,200 quote', async ({ page, session, demo }) =>
    maya(page, session, demo));
test('07 · Edit installment terms and give a revision', async ({ page, session, demo }) =>
    quotes(page, session, demo));

test('05–07 · Sales pages fit a phone and the call panel stays usable', async ({ page, session }) => {
    await session.signIn('sam');
    const screens = [
        ['/', 'home'],
        ['/calls?view=followups&staff=2&due=today', 'calls'],
        ['/deals', 'board'],
        ['/deals/3', 'deal'],
        ['/deals/3/quote', 'terms'],
        ['/quotes', 'quotes'],
        ['/contacts/1', 'contact'],
        ['/leads?view=converted', 'converted'],
    ];
    for (const mobile of [false, true]) {
        if (mobile) await page.setViewportSize({ width: 390, height: 844 });
        for (const [path, name] of screens) {
            await page.goto(path);
            await expect(page.locator('main h1')).toBeVisible();
            await page.evaluate(() => document.fonts.ready);
            await shot(page, 'phase2-' + (mobile ? 'mobile-' : '') + name);
            expect
                .soft(await page.evaluate(() => document.documentElement.scrollWidth), path)
                .toBeLessThanOrEqual(page.viewportSize().width);
            if (mobile && name === 'calls') {
                const open = page.getByRole('button', { name: 'Log call' }).first();
                await open.click();
                await expect(page.getByLabel('Direction', { exact: true })).toBeFocused();
                await shot(page, 'phase2-mobile-log');
                await page.keyboard.press('Escape');
                await expect(open).toBeFocused();
            }
        }
    }
});

test('05 · The deal header can complete the scheduled call or record a separate call', async ({
    page,
    session,
    demo,
}) => {
    await session.signIn('sam');
    await page.goto('/deals/3');
    for (const separate of [true, false]) {
        await page.getByRole('button', { name: 'Log call', exact: true }).first().click();
        const panel = page.getByRole('dialog');
        const choice = panel.getByLabel('Scheduled call to complete');
        await expect(choice).toHaveValue('1');
        if (separate) await choice.selectOption('');
        await panel.getByLabel('Outcome').selectOption('Connected');
        await panel.getByRole('button', { name: 'Save', exact: true }).click();
        await expect(panel).toHaveCount(0);
        await page.reload();
        expect(demo.query('SELECT state FROM tasks WHERE id=1')).toBe(separate ? 'open' : 'completed');
    }
    expect(demo.query('SELECT count(*) FROM interactions WHERE task_id=1')).toBe('1');
    const schedule = page.getByRole('button', { name: 'Schedule', exact: true });
    const panel = page.getByRole('dialog');
    await expect(schedule).toBeVisible();
    await page.goto('/deals?view=review');
    await schedule.click();
    await expect(panel.getByLabel('Activity type')).toHaveValue('task');
    await panel.getByRole('button', { name: 'Close activity' }).click();
    await expect(page.getByText('Needs review · No next action')).toBeVisible();
    expect(demo.query("SELECT count(*) FROM tasks WHERE lead_id=3 AND state='open'")).toBe('0');
    await page.goto('/deals?view=review&layout=list');
    await schedule.click();
    await panel.getByLabel('Subject').fill('Review the proposal');
    await panel.getByLabel('Assignee').selectOption({ label: 'Alex' });
    await panel.getByLabel('Due date and time').fill('2027-02-15T10:00');
    await panel.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(panel).toHaveCount(0);
    await expect(page.getByRole('link', { name: 'Jo Park' })).toHaveCount(0);
    await page.goto('/deals');
    const pending = page.locator('[data-stage="Pending"]');
    await expect(pending).toContainText('Review the proposal');
    await expect(pending).toContainText('Alex · Feb 15, 2027');
    expect(demo.query("SELECT kind FROM tasks WHERE lead_id=3 AND state='open'")).toBe('task');
});

test('05.C · Enter a broker referral and find the assigned callback on Home', async ({ page, session }) => {
    await session.signIn('sam');
    const panel = page.getByRole('dialog');
    await page.getByRole('button', { name: 'Create lead' }).click();
    await panel.getByLabel('Full name').fill('River Vale');
    await panel.getByLabel('Email').fill('river@example.test');
    await panel.getByLabel('Phone').fill('2025550199');
    await panel.getByRole('radio', { name: 'Broker referral' }).check();
    await panel.getByLabel('Referred by').selectOption({ label: 'Getzy' });
    await panel.getByRole('button', { name: 'Save', exact: true }).click();
    await page.getByRole('button', { name: 'Schedule', exact: true }).click();
    await panel.getByLabel('Activity type').selectOption('call');
    await panel.getByLabel('Subject').fill('Review the referral');
    await panel.getByLabel('Assignee').selectOption({ label: 'Alex' });
    await panel.getByLabel('Due date and time').fill('2027-01-15T16:30');
    await panel.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(panel).toHaveCount(0);
    await session.signOut();
    await session.signIn('alex');
    await page.getByRole('link', { name: /Today.s Calls/i }).click();
    const row = page.getByRole('main').getByRole('listitem').filter({ hasText: 'River Vale' });
    await expect(row).toContainText('Review the referral');
    await expect(row).toContainText('4:30 PM');
});

test('06.A · Two staff convert the same inquiry through independent servers', async ({
    browser,
    page,
    session,
    demo,
}) => {
    const id = demo.query(
        "select l.id from leads l join tasks t on t.lead_id=l.id where l.converted_at is null and l.contact_id is null and l.service_id is not null and t.state='open' limit 1",
    );
    expect(id).not.toEqual('');
    const other = await browser.newPage({ baseURL: await demo.secondServer() });
    try {
        await Promise.all([session.signIn('sam'), session.signIn('alex', other)]);
        const actors = [page, other];
        await Promise.all(
            actors.map(async (actor) => {
                await actor.goto('/leads/' + id);
                await actor.getByRole('button', { name: 'Convert', exact: true }).click();
                await actor.getByRole('radio', { name: /Create a new contact/ }).check();
            }),
        );
        await Promise.all(actors.map((actor) => actor.getByRole('button', { name: 'Convert lead' }).click()));
        for (const actor of actors) await expect(actor).toHaveURL(/\/deals\/\d+$/);
        expect(new URL(page.url()).pathname).toBe(new URL(other.url()).pathname);
        expect(demo.query('SELECT count(*) FROM contacts')).toBe('5');
        expect(demo.query('SELECT count(*) FROM deals WHERE lead_id=' + id)).toBe('1');
        expect(demo.query("SELECT count(*) FROM tasks WHERE state='open' AND lead_id=" + id)).toBe('1');
    } finally {
        await other.close();
    }
});

test('Related connects each deal to its paperwork and keeps converted work out of open inquiries', async ({
    page,
    session,
}) => {
    await session.signIn('sam');
    const main = page.getByRole('main');
    await page.goto('/deals/3');
    await main.getByRole('button', { name: 'Related', exact: true }).click();
    await expect(main.getByRole('link', { name: /Source inquiry/ })).toHaveAttribute('href', /^\/leads\/3/);
    await expect(main.getByRole('heading', { name: 'Quote versions 1' })).toBeVisible();
    await shot(page, 'qa-related');
    await main.getByRole('link', { name: /Version 1/ }).click();
    await expect(page).toHaveURL(/\/quotes\/3\?/);
    await page.goto('/deals/2');
    await main.getByRole('button', { name: 'Related', exact: true }).click();
    await expect(main.getByRole('region', { name: 'Sample files' })).not.toContainText(
        'Identification placeholder',
    );
    await main.getByRole('link', { name: /Invoice · SAMPLE-0002/ }).click();
    await expect(page).toHaveURL(/\/invoices\/2/);
    await page.goto('/contacts/2');
    await expect(main.getByRole('heading', { name: 'Unconverted inquiries 0' })).toBeVisible();
    await expect(main.getByRole('heading', { name: 'Related jobs 1' })).toBeVisible();
    await expect(main.locator('a[href^="/leads/2"]')).toHaveCount(0);
});

test('A returning customer starts a timed call and reuses the reviewed person', async ({
    page,
    session,
    demo,
}) => {
    await session.signIn('alex');
    await page.goto('/contacts/1');
    await page.getByRole('button', { name: 'New inquiry', exact: true }).click();
    const dialog = page.getByRole('dialog');
    await expect(dialog).toHaveAccessibleName('New inquiry for Maya Torres');
    await dialog.getByRole('radio', { name: /Link to Maya/ }).check();
    await dialog.getByRole('radio', { name: 'Broker referral' }).check();
    await dialog.getByLabel('Referred by').selectOption({ label: 'Getzy' });
    await dialog.getByLabel('Service interest').selectOption({ label: 'Quick credit repair' });
    await dialog.getByRole('radio', { name: 'Call', exact: true }).check();
    await dialog.getByLabel('Next action').fill('Discuss terms');
    await dialog.getByLabel('Assignee').selectOption({ label: 'Sam' });
    await dialog.getByLabel('Due date and time').fill('2027-01-15T14:30');
    await shot(page, 'qa-call-intake');
    await dialog.getByRole('button', { name: 'Save', exact: true }).click();
    await page.getByRole('button', { name: 'Convert', exact: true }).click();
    await expect(dialog.getByRole('radio', { name: /Reuse Maya Torres/ })).toBeChecked();
    await expect(dialog).toContainText('Getzy');
    await shot(page, 'qa-repeat');
    await dialog.getByRole('button', { name: 'Convert lead' }).click();
    await expect(page).toHaveURL(/\/deals\/\d+$/);
    expect(demo.query('SELECT count(*) FROM contacts')).toBe('4');
    await page.goto('/calls?view=followups&staff=2&due=today');
    await expect(page.getByRole('main')).toContainText('Maya Torres');
});
