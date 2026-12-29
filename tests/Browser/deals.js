import { expect } from '@playwright/test';

export async function deals(page, session, demo) {
    await session.signIn('sam');
    await page.goto('/leads/4');
    const convert = page.getByRole('button', { name: 'Convert', exact: true });
    await convert.click();
    const dialog = page.getByRole('dialog');
    const reuse = dialog.getByRole('radio', { name: /Reuse Rae Lin/ });
    await expect(reuse).toBeVisible();
    const confirm = dialog.getByRole('button', { name: 'Convert lead' });
    await expect(reuse).toBeChecked();
    await expect(confirm).toBeEnabled();
    await page.keyboard.press('Escape');
    await expect(dialog).toHaveCount(0);
    expect(demo.query('SELECT count(*) FROM deals')).toBe('3');
    await convert.click();
    await reuse.check();
    await expect(dialog.getByLabel('Deal name')).toHaveValue(/Rae Lin/);
    await confirm.click();
    await expect(page).toHaveURL(/\/deals\/\d+$/);
    expect(demo.query('SELECT count(*) FROM contacts')).toBe('4');
    expect(demo.query('SELECT count(*) FROM deals WHERE lead_id=4 AND contact_id=4')).toBe('1');

    await page.goto('/deals');
    const newColumn = page.getByRole('region', { name: 'New lead', exact: true });
    const closed = page.getByRole('region', { name: 'Closed', exact: true });
    const card = newColumn.getByRole('article', { name: /Rae Lin/ });
    const move = card.getByRole('button', { name: /Move/ });
    const total = await closed.innerText();
    await card.dragTo(closed);
    await expect(dialog).toHaveCount(0);
    await expect(page.getByRole('article', { name: /Maya Torres/ })).toHaveAttribute('draggable', 'false');
    await expect(
        page.getByRole('article', { name: /Maya Torres/ }).getByRole('button', { name: /Move/ }),
    ).toHaveCount(0);
    await expect(
        page.getByRole('article', { name: /Maya Torres/ }).getByRole('link', { name: 'View invoice' }),
    ).toBeVisible();
    await card.dragTo(page.getByRole('region', { name: 'Pending', exact: true }));
    await expect(dialog.getByLabel('Move to')).toHaveValue('Pending');
    await expect(dialog).toContainText(/until you mark the quote given/);
    await dialog.getByRole('button', { name: 'Cancel' }).click();
    await expect(move).toBeFocused();
    await expect(card).toBeVisible();
    expect(await closed.innerText()).toBe(total);

    await page.keyboard.press('Enter');
    const stage = dialog.getByLabel('Move to');
    await expect(stage).toBeFocused();
    await stage.press('p');
    await expect(stage).toHaveValue('Pending');
    await page.keyboard.press('Tab');
    await page.keyboard.press('Tab');
    await expect(dialog.getByRole('button', { name: 'Open quote' })).toBeFocused();
    await page.keyboard.press('Enter');
    await expect(page).toHaveURL(/\/deals\/\d+\/quote\?/);
    await page.getByRole('button', { name: 'Cancel', exact: true }).click();
    await expect(page).toHaveURL(/\/deals$/);
    await expect(move).toBeFocused();
    await page.reload();
    await expect(card).toBeVisible();
    expect(demo.query('SELECT stage FROM leads WHERE id=4')).toBe('New lead');
    await page.getByRole('button', { name: 'List', exact: true }).click();
    await expect(page.getByRole('table')).toContainText('Rae Lin');
    await page.goto('/contacts?q=rae');
    await page.getByRole('link', { name: 'Open Rae Lin' }).click();
    await page.getByRole('button', { name: 'Edit profile' }).click();
    await dialog.getByLabel('Email', { exact: true }).fill('rae.lin@example.test');
    await dialog.getByRole('button', { name: 'Save changes' }).click();
    await expect(page.getByRole('main')).toContainText('rae.lin@example.test');
    expect(demo.query('SELECT email FROM leads WHERE id=4')).toBe('rae@example.test');
    await session.signOut();
}

export async function maya(page, session, demo) {
    await session.signIn('sam');
    const dialog = page.getByRole('dialog');
    const main = page.getByRole('main');
    await page.getByRole('button', { name: 'Create lead' }).click();
    await dialog.getByLabel('Full name').fill('Maya Torres');
    await dialog.getByLabel('Email').fill('maya@example.test');
    await dialog.getByRole('radio', { name: /Link to Maya Torres/ }).check();
    await dialog.getByRole('radio', { name: 'Broker referral' }).check();
    await dialog.getByLabel('Referred by').selectOption({ label: 'Getzy' });
    await dialog.getByLabel('Service interest').selectOption({ label: 'Quick credit repair' });
    await dialog.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page).toHaveURL(/\/leads\/\d+/);
    await main.getByRole('button', { name: 'Convert', exact: true }).click();
    await dialog.getByRole('radio', { name: /Reuse Maya Torres/ }).check();
    await dialog.getByRole('button', { name: 'Convert lead' }).click();
    await expect(page).toHaveURL(/\/deals\/\d+$/);
    const dealId = Number(page.url().split('/').at(-1));
    await main.getByRole('button', { name: 'Add note' }).click();
    const note = 'Confirm only this Getzy referral';
    await dialog.getByLabel('Note', { exact: true }).fill(note);
    await dialog.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(dialog).toHaveCount(0);
    await expect(main).toContainText(note);

    await main.getByRole('link', { name: 'Create quote' }).click();
    await main.getByLabel('Quote amount (USD)').fill('1200');
    await main.getByLabel(/due date/i).fill('2027-01-22');
    await main.getByRole('button', { name: 'Save draft' }).click();
    await main.getByRole('button', { name: 'Mark quote given' }).click();
    await dialog.getByLabel('Channel').selectOption('phone');
    await dialog.getByRole('button', { name: 'Record quote given' }).click();
    await expect(page).toHaveURL('/deals/' + dealId);
    await page.reload();
    await expect(main).toContainText('Pending');
    await expect(main).toContainText('Getzy');

    expect(demo.query('SELECT count(*) FROM contacts')).toBe('4');
    expect(demo.query('SELECT count(*) FROM deals WHERE contact_id=1')).toBe('2');
    expect(
        demo.query(
            "SELECT count(*) FROM lead_events e JOIN deals d ON d.lead_id=e.lead_id WHERE e.type='pending' AND d.id=" +
                dealId,
        ),
    ).toBe('1');
    expect(
        demo.query(
            'SELECT amount_cents FROM quotes JOIN deals ON deals.current_quote_id=quotes.id WHERE deals.id=' +
                dealId,
        ),
    ).toBe('120000');
    expect(
        demo.query(
            'SELECT amount_cents FROM quotes JOIN deals ON deals.current_quote_id=quotes.id WHERE deals.id=1',
        ),
    ).toBe('30000');
    await page.goto('/deals/1');
    await expect(main).toContainText('Aharon');
    await expect(main).toContainText('Completed');
    await expect(main).not.toContainText(note);
    await page.goto('/contacts/1');
    await expect(main).toContainText('Getzy');
    await expect(main).toContainText('Aharon');
    await page.goto('/deals');
    const pending = page.getByRole('region', { name: 'Pending', exact: true });
    await expect(pending.getByRole('article')).toHaveCount(2);
    await expect(pending).toContainText('$1,800.00');
    await session.signOut();
}
