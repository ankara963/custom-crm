import { expect } from '@playwright/test';

export async function listFlow(page, signIn, signOut) {
    const previousSize = page.viewportSize();
    await page.setViewportSize({ width: 1366, height: 580 });
    await signIn('sam');
    await page.goto('/leads');
    const view = page.getByRole('combobox', { name: 'Lead view' });
    const rows = page.getByRole('rowheader').getByRole('link');
    const results = page.getByRole('region', { name: 'Lead results' });
    const dialog = page.getByRole('dialog');
    const button = (name) => page.getByRole('button', { name, exact: true });
    const privateName = 'My broker referrals';
    await expect(rows).toHaveCount(10);

    // Start at global search and use the real tab order to reach the first lead.
    await page.getByRole('combobox', { name: 'Global search' }).focus();
    for (const control of [
        button('Create lead'),
        button('Full lead form'),
        view,
        page.getByLabel('Search leads'),
        rows.first(),
    ]) {
        for (let i = 0; i < 12 && !(await control.evaluate((el) => el === document.activeElement)); i++) {
            await page.keyboard.press('Tab');
        }
        await expect(control).toBeFocused();
    }

    await view.selectOption('mine');
    await expect(view).toHaveValue('mine');
    await button('Filters').click();
    await dialog.getByLabel('Source').selectOption('broker');
    await dialog.getByRole('button', { name: 'Apply' }).click();
    await expect(page).toHaveURL(/source=broker/);
    await button('Visible columns').click();
    await dialog.getByLabel('Entered by').check();
    await dialog.getByRole('button', { name: 'Apply' }).click();
    const creator = page.getByRole('columnheader', { name: 'Entered by' });
    await expect(creator).toBeVisible();
    await page.getByRole('button', { name: 'Lead name' }).click();
    await expect(page).toHaveURL(/sort=name/);
    await button('Save view').click();
    await dialog.getByLabel('View name').fill(privateName);
    await dialog.getByRole('button', { name: 'Save view' }).click();
    await expect(page).toHaveURL(/leads\?saved=\d+$/);
    await expect(dialog).toHaveCount(0);
    const savedUrl = page.url();

    await page.getByLabel('Rows per page').selectOption('20');
    await expect(page).toHaveURL(/per_page=20/);
    await expect.poll(() => rows.count()).toBeGreaterThan(10);
    const listUrl = page.url();
    const order = await rows.allTextContents();
    await rows.last().scrollIntoViewIfNeeded();
    const y = await page.evaluate(() => window.scrollY);
    expect(y).toBeGreaterThan(0);
    await rows.last().click();
    await page.getByRole('link', { name: 'Back to Leads' }).click();
    await expect(page).toHaveURL(listUrl);
    await expect(rows.last()).toBeFocused();
    await expect(rows).toHaveText(order);
    await expect.poll(() => page.evaluate(() => window.scrollY)).toBe(y);

    await page.getByLabel('Search leads').fill('no-results@example.test');
    await expect(results.getByText('No leads match this view')).toBeVisible();
    await results.getByRole('button', { name: 'Clear filters' }).click();
    await expect(rows.first()).toBeVisible();
    await signOut();

    await signIn('alex');
    await page.goto(savedUrl);
    await expect(page.getByText(/Some settings were unavailable/)).toBeVisible();
    await expect(view.locator('option', { hasText: privateName })).toHaveCount(0);
    await expect(creator).toHaveCount(0);
    await signOut();

    await signIn('sam');
    await page.goto('/leads');
    await view.selectOption({ label: privateName });
    await expect(page).toHaveURL(savedUrl);
    await expect(creator).toBeVisible();
    await expect(rows).toHaveText(order.slice(0, 10));
    await button('Manage view').click();
    await dialog.getByRole('button', { name: 'Remove view' }).click();
    await page
        .getByRole('dialog', { name: 'Remove personal view?' })
        .getByRole('button', { name: 'Remove view' })
        .click();
    await expect(page).toHaveURL(/\/leads$/);
    await expect(view.locator('option', { hasText: privateName })).toHaveCount(0);
    await signOut();
    if (previousSize) await page.setViewportSize(previousSize);
}
