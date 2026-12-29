import { expect } from '@playwright/test';
import { test } from './fixtures';

const button = (within, name) => within.getByRole('button', { name, exact: true });

test('A rep can defer a deal, resume it, then record a refusal without making the old quote payable', async ({
    page,
    session,
    demo,
}) => {
    await session.signIn('sam');
    await page.goto('/deals/3');
    const follow = page.getByRole('region', { name: 'Follow-up' });
    const dialog = page.getByRole('dialog');
    await button(follow, 'Postpone').click();
    await dialog.getByLabel(/Follow-up date and time/).fill('2027-02-15T10:30');
    await dialog.getByRole('combobox', { name: 'Assignee' }).selectOption({ label: 'Alex' });
    await button(dialog, 'Postpone').click();
    await expect(follow).toContainText('Postponed · Feb 15, 2027');
    await expect(button(page, 'Simulated call')).toBeDisabled();
    await button(page, 'Emails').click();
    await button(page, 'Demo tools').click();
    await expect(button(page, 'Simulate email')).toBeDisabled();
    await expect(button(page, 'Send email')).toHaveCount(0);
    await button(page, 'Info').click();
    await expect(page.getByRole('link', { name: 'Revise quote' })).toHaveCount(0);
    await expect(page.locator('#open')).toContainText('Alex');
    await expect(button(page.locator('#open'), 'Reschedule')).toHaveCount(0);
    await button(follow, 'Resume follow-up').click();
    await button(dialog, 'Resume follow-up').click();
    await expect(button(page, 'Simulated call')).toBeEnabled();
    await button(follow, 'Decline quote').click();
    await expect(button(dialog, 'Decline quote')).toBeDisabled();
    await dialog.getByLabel('Reason').fill('Customer declined this proposal.');
    await button(dialog, 'Decline quote').click();
    await expect(follow).toContainText('Declined');
    await expect(follow).toContainText('Customer declined this proposal.');
    await button(follow, 'Reopen deal').click();
    await button(dialog, 'Reopen deal').click();
    await expect(page.getByRole('link', { name: 'Revise quote' })).toBeVisible();
    await expect(button(page, 'Record payment')).toHaveCount(0);
    await expect(button(page, 'Schedule')).toBeVisible();
    expect(demo.query('SELECT count(*) FROM quotes WHERE deal_id=3 AND declined_at IS NOT NULL')).toBe('1');
    await page.goto('/quotes');
    await page.getByLabel('Quote status').selectOption('declined');
    await expect(page.getByRole('main')).toContainText('Jo Park');
});

test('Do not contact blocks sales actions, preserves inbound logging and requires permission to allow contact', async ({
    page,
    session,
    demo,
}) => {
    await session.signIn('alex');
    await page.setViewportSize({ width: 390, height: 844 });
    const follow = page.getByRole('region', { name: 'Follow-up' });
    const dialog = page.getByRole('dialog');
    await page.goto('/contacts/' + demo.query('SELECT contact_id FROM deals WHERE id=3'));
    await button(follow, 'Do not contact').click();
    await button(dialog, 'Do not contact').click();
    await expect(follow).toContainText('Outbound contact is blocked');
    await page.goto('/deals/3');
    await expect(follow).toContainText('Do not contact');
    await button(page, 'Emails').click();
    await button(page, 'Demo tools').click();
    await expect(button(page, 'Simulate email')).toBeDisabled();
    await expect(button(page, 'Send email')).toHaveCount(0);
    await button(page, 'Info').click();
    await button(page, 'Schedule').click();
    await expect(dialog.getByLabel('Activity type')).toBeDisabled();
    await expect(dialog.getByLabel('Activity type')).toHaveValue('task');
    await button(dialog, 'Back').click();
    await button(page, 'Log call').click();
    await expect(dialog.getByLabel('Direction')).toHaveValue('inbound');
    await expect(dialog.getByLabel('Direction')).toBeDisabled();
    await expect(dialog.getByRole('option', { name: 'Schedule callback' })).toHaveCount(0);
    await dialog.getByLabel('Outcome').selectOption('Connected');
    await button(dialog, 'Save').click();
    await expect(dialog).toHaveCount(0);
    expect(demo.query('SELECT direction FROM interactions WHERE lead_id=3 ORDER BY id DESC LIMIT 1')).toBe(
        'inbound',
    );
    await button(follow, 'Restore contact permission').click();
    await expect(button(dialog, 'Restore contact permission')).toBeDisabled();
    await dialog
        .getByLabel('Documented permission')
        .fill('Customer requested follow-up during an inbound call today.');
    await button(dialog, 'Restore contact permission').click();
    await button(page, 'Emails').click();
    await button(page, 'Demo tools').click();
    await expect(button(page, 'Simulate email')).toBeEnabled();
});
