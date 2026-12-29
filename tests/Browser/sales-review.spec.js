import { expect } from '@playwright/test';
import { test, shot } from './fixtures';

function sameView(original) {
    const url = new URL(original);
    url.searchParams.sort();
    return (current) => {
        current.searchParams.sort();
        return current.href === url.href;
    };
}

test('global search finds a specific job and proposal while keeping the originating view', async ({
    page,
    session,
    demo,
}) => {
    demo.query("update deals set name='AuditQ9Blue' where id=3");
    await session.signIn('sam');
    await page.goto('/contacts?q=jo&owner=2');
    const contacts = page.url();
    const search = page.getByRole('combobox', { name: /Global search.*deals.*quotes/i });
    const results = page.getByRole('listbox', { name: 'Search results' });
    await search.fill('Unmatched-99441');
    await expect(results).toContainText('No matching records');
    await search.press('Escape');
    await expect(results).toHaveCount(0);
    await search.fill('AuditQ9Blue');
    await expect(results.getByRole('option')).toHaveCount(2);
    await expect(results).toContainText('Given / awaiting decision');
    await search.press('Enter');
    await expect(page).toHaveURL(/\/deals\/3\?/);
    await page.getByRole('link', { name: 'Back to Contacts' }).click();
    await expect(page).toHaveURL(sameView(contacts));

    await page.goto('/deals?layout=list&view=progress&owner=2&page=1');
    const deals = page.url();
    await search.fill('AuditQ9Blue');
    await expect(results.getByRole('option')).toHaveCount(2);
    await search.press('ArrowDown');
    await expect(results.getByRole('option', { selected: true })).toContainText('Quote #3');
    await shot(page, 'global-sales-search');
    await search.press('Enter');
    await expect(page).toHaveURL(/\/quotes\/3\?/);
    await page.getByRole('link', { name: 'Back to Deals' }).click();
    await expect(page).toHaveURL(sameView(deals));
    await page.goto('/deals');
    await expect(page.getByRole('link', { name: /21 open leads/i })).toBeVisible();
    await shot(page, 'deal-board');
});

test('the versions list protects read-only drafts and links accepted quotes to the right invoice', async ({
    page,
    session,
    demo,
}) => {
    await session.signIn('alex');
    demo.query(
        "insert into quotes (id,deal_id,version,status,amount_cents,payment_type,created_by,is_demo,created_at,updated_at) values(4,2,2,'draft',75000,'full',2,1,'2027-01-15 15:00','2027-01-15 15:00')",
    );
    await page.goto('/quotes');
    const status = page.getByLabel('Quote status');
    await expect(
        page.getByRole('listitem').getByText('Superseded / read-only', { exact: true }),
    ).toBeVisible();
    await shot(page, 'quote-states');
    await status.selectOption('draft');
    await expect(page.getByRole('main')).toContainText('No matching quotes.');
    await status.selectOption('accepted');
    const eli = page.getByRole('listitem').filter({ hasText: 'Eli Reed' });
    await expect(eli).toHaveCount(1);
    await eli.getByRole('link', { name: 'View invoice' }).click();
    await expect(page).toHaveURL(/\/invoices\/2\?/);
    await page.goto('/quotes/4');
    await expect(page.getByRole('main')).toContainText('Superseded / read-only');
    await expect(page.getByRole('button', { name: 'Mark quote given' })).toHaveCount(0);
    await expect(page.getByRole('link', { name: 'Edit draft' })).toHaveCount(0);
});
