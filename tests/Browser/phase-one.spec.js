import { expect } from '@playwright/test';
import { test, shot } from './fixtures';
import { listFlow } from './list-flow';
import { matches } from './matches';

test('Personal list, keyboard, row restoration and privacy', async ({ page, session }) => {
    await listFlow(page, session.signIn, session.signOut);
});
test('Maya repeat request, explicit choice and Save and new', async ({ page, session }) => {
    await matches(page, session.signIn, session.signOut);
});

test('Getzy referral, ownership handoff, history, park, restore and two admin resets', async ({
    page,
    session,
    demo,
}) => {
    const button = (name) => page.getByRole('button', { name, exact: true });
    const dialog = page.getByRole('dialog');
    const main = page.getByRole('main');
    const field = (name) => dialog.getByLabel(name);
    const email = 'casey@example.test';
    await page.goto('/login');
    await shot(page, 'login');
    await session.signIn('sam');
    await shot(page, 'home');
    await button('Create lead').click();
    await field('Full name').fill('Casey Chen');
    await field('Email').fill(email);
    await dialog.getByRole('radio', { name: 'Broker referral' }).check();
    await field('Owner').selectOption({ label: 'Alex' });
    await field('Referred by').selectOption({ label: 'Getzy' });
    await field('Service interest').selectOption({ label: 'Inquiry removal' });
    await shot(page, 'quick');
    await dialog.getByRole('button', { name: /Full form/ }).click();
    await field('Next action').fill('Confirm details');
    await button('Save').dblclick();
    await expect(main.getByRole('heading', { name: 'Casey Chen' })).toBeVisible();
    await expect(main.getByText('Alex', { exact: true })).toBeVisible();
    await session.signOut();
    await session.signIn('alex');
    const search = page.getByRole('combobox', { name: 'Global search' });
    await search.fill(email.toUpperCase());
    await expect(page.getByRole('option', { name: /Casey Chen/ })).toBeVisible();
    await search.press('Enter');
    await button('Change owner').click();
    await field('New owner').selectOption({ label: 'Sam' });
    await dialog.getByRole('button', { name: 'Change owner' }).click();
    await expect(dialog).toHaveCount(0);
    await page.reload();
    await expect(main.getByText('Sam', { exact: true })).toHaveCount(2);
    await expect(main.getByRole('link', { name: 'Getzy' })).toBeVisible();
    await shot(page, 'detail');
    await button('Timeline').click();
    await expect(main.getByText('Owner changed by Alex')).toHaveCount(1);
    await expect(main.getByText('Lead created by Sam')).toHaveCount(1);
    await button('Park lead').click();
    await expect(dialog).toContainText('Confirm details');
    await field('Reason for parking').fill('Waiting for a call');
    await button('Confirm and park').click();
    await expect(main.getByText('Waiting for a call').first()).toBeVisible();
    await page.reload();
    await expect(main.getByText('Paused action')).toBeVisible();
    await button('Restore lead').click();
    await field('Next action').fill('Call back');
    await field('Due date').fill('2027-01-16');
    await expect(dialog).toContainText('Confirm details');
    await expect(dialog).toContainText('1 activity will be canceled');
    await dialog.getByRole('button', { name: 'Review restore' }).click();
    await dialog.getByRole('button', { name: 'Restore lead' }).click();
    await expect(main.getByText('Call back', { exact: true })).toBeVisible();
    await page.reload();
    await expect(main).toContainText('Jan 16, 2027');
    const { query } = demo;
    expect(query("SELECT count(*) FROM leads WHERE email='casey@example.test'")).toBe('1');
    expect(
        query(
            "SELECT count(*) FROM lead_events e JOIN leads l ON l.id=e.lead_id WHERE l.email='casey@example.test' AND e.type='reassigned' AND e.actor_id=1 AND l.creator_id=2 AND l.owner_id=2 AND l.broker_id=1",
        ),
    ).toBe('1');
    await button('Account menu').click();
    await page.getByRole('link', { name: 'Setup' }).click();
    await button('Add broker').click();
    await field('Name').fill('Demo broker');
    await button('Save').click();
    await expect(main.getByText('Demo broker', { exact: true })).toBeVisible();
    for (let n = 0; n < 2; n++) {
        await button('Reset demo data').click();
        await expect(button('Reset demo')).toBeDisabled();
        await field('Type RESET').fill('RESET');
        await button('Reset demo').click();
        await expect(dialog).toHaveCount(0);
        await expect(main.getByText('Demo broker', { exact: true })).toHaveCount(0);
        expect(query('SELECT count(*) FROM leads')).toBe('24');
    }
});

test('Small screen, broker validation, direct lead and record edit', async ({ page, session }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/login');
    await shot(page, 'mobile-login');
    await session.signIn('sam');
    await shot(page, 'mobile-home');
    const dialog = page.getByRole('dialog');
    const main = page.getByRole('main');
    const button = (name) => page.getByRole('button', { name, exact: true });
    await button('Open navigation').click();
    await dialog.getByRole('link', { name: 'Leads', exact: true }).click();
    await expect(main.getByRole('heading', { name: 'Leads' })).toBeVisible();
    await shot(page, 'mobile-leads');
    await button('Full lead form').click();
    await dialog.getByLabel('Full name').fill('Taylor Lane');
    await dialog.getByLabel('Phone').fill('202-555-0199');
    await dialog.getByRole('radio', { name: 'Broker referral' }).check();
    await button('Save').click();
    await expect(dialog.getByText('Choose the referring broker.')).toBeVisible();
    await dialog.getByRole('radio', { name: 'Direct' }).check();
    await button('Save').click();
    await expect(main.getByRole('heading', { name: 'Taylor Lane' })).toBeVisible();
    await expect(main.getByText('Direct', { exact: true })).toBeVisible();
    await button('Edit lead').click();
    await dialog.getByLabel('Note').fill('Discuss options');
    await button('Save changes').click();
    await expect(main.getByText('Discuss options')).toBeVisible();
    await page.reload();
    await expect(main.getByText('Discuss options')).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(390);
    await page.getByRole('link', { name: 'Back to Leads' }).click();
    await expect(main.getByRole('link', { name: 'Taylor Lane' }).first()).toBeVisible();
});

test('Write failure retains input, conflicting edits are blocked and reassignment explains a missing row', async ({
    page,
    demo,
    session,
}) => {
    await session.signIn('sam');
    const button = (name) => page.getByRole('button', { name, exact: true });
    const dialog = page.getByRole('dialog');
    const main = page.getByRole('main');
    await page.goto('/leads?view=mine');
    await shot(page, 'leads');
    await button('Create lead').click();
    await dialog.getByLabel('Full name').fill('Sky Rivera');
    await dialog.getByLabel('Email').fill('sky@example.test');
    await dialog.getByRole('radio', { name: 'Direct' }).check();
    demo.query(
        "CREATE TRIGGER fail_once BEFORE INSERT ON lead_events BEGIN SELECT RAISE(ABORT, 'Synthetic demo failure'); END",
    );
    await button('Save').click();
    await expect(dialog.getByText(/Could not save this lead/)).toBeVisible();
    await expect(dialog.getByLabel('Full name')).toHaveValue('Sky Rivera');
    expect(demo.query("SELECT count(*) FROM leads WHERE email='sky@example.test'")).toBe('0');
    demo.query('DROP TRIGGER fail_once');
    await button('Save').click();
    await expect(main.getByRole('heading', { name: 'Sky Rivera' })).toBeVisible();
    expect(demo.query("SELECT count(*) FROM leads WHERE email='sky@example.test'")).toBe('1');
    await page.getByRole('link', { name: 'Back to Leads' }).click();
    const row = page.getByRole('rowheader').getByRole('link', { name: 'Sky Rivera' });
    await row.click();
    await button('Edit lead').click();
    await dialog.getByLabel('Note').fill('Old tab');
    const other = await page.context().newPage();
    await other.goto(page.url());
    await other.getByRole('button', { name: 'Edit lead' }).click();
    await other.getByLabel('Note').fill('Current note');
    await other.getByRole('button', { name: 'Save changes' }).click();
    await expect(other.getByRole('main')).toContainText('Current note');
    await other.close();
    await button('Save changes').click();
    await expect(dialog.getByText(/Someone changed this lead/)).toBeVisible();
    page.once('dialog', (message) => message.accept());
    await dialog.getByRole('button', { name: 'Reload' }).click();
    await expect(dialog).toHaveCount(0);
    await expect(main).toContainText('Current note');
    await button('Change owner').click();
    await dialog.getByLabel('New owner').selectOption({ label: 'Alex' });
    await dialog.getByRole('button', { name: 'Change owner' }).click();
    await expect(dialog).toHaveCount(0);
    await page.getByRole('link', { name: 'Back to Leads' }).click();
    await expect(page).toHaveURL(/leads\?view=mine$/);
    await expect(row).toHaveCount(0);
    await expect(page.getByText(/no longer matches/)).toBeVisible();
});

test('Directory filters and admin boundaries, archived broker remains on historical details', async ({
    page,
    session,
}) => {
    await session.signIn('sam');
    await page.goto('/setup');
    await expect(page.getByRole('heading', { name: /don’t have access/ })).toBeVisible();
    await page.goto('/brokers');
    await page.getByLabel('Search brokers').fill('Aharon');
    await expect(page.getByRole('rowheader')).toHaveCount(1);
    await page.getByRole('link', { name: 'Aharon', exact: true }).click();
    await page.getByRole('link', { name: 'Maya Torres', exact: true }).click();
    await expect(page.getByRole('main')).toContainText('Completed');
    await session.signOut();
    await session.signIn('alex');
    await page.goto('/setup');
    await page.getByRole('button', { name: 'Edit Aharon' }).click();
    await page.getByRole('dialog').getByLabel('Active').uncheck();
    await page.getByRole('dialog').getByRole('button', { name: 'Save' }).click();
    await expect(page.getByRole('main').getByText('Archived')).toBeVisible();
    await page.goto('/leads/1');
    await expect(page.getByRole('link', { name: 'Aharon (archived)' })).toBeVisible();
    await page.getByRole('button', { name: 'Create lead' }).click();
    await page.getByRole('radio', { name: 'Broker referral' }).check();
    await expect(page.getByLabel('Referred by').locator('option', { hasText: 'Aharon' })).toHaveCount(0);
});
