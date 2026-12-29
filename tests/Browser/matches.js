import { expect } from '@playwright/test';

export async function matches(page, signIn, signOut) {
    await signIn('sam');
    const origin = page.url();
    await page.getByRole('button', { name: 'Create lead' }).click();
    const form = page.getByRole('dialog');
    const name = form.getByLabel('Full name');
    const email = form.getByLabel('Email');
    const save = form.getByRole('button', { name: 'Save', exact: true });
    await expect(name).toBeFocused();
    await expect(form.getByLabel('Owner')).toHaveValue('2');
    await name.fill('Maya Torres – second inquiry');
    await form.getByRole('radio', { name: 'Direct' }).check();
    await email.fill('MAYA@example.test');

    const person = form.getByRole('radio', { name: /Link to Maya Torres/ });
    await expect(person).toBeVisible();
    await expect(person).not.toBeChecked();
    await expect(form.getByRole('link', { name: /Aharon.*Completed/ }).first()).toBeVisible();
    await save.click();
    await expect(form.getByText(/Review the matching records/)).toBeVisible();
    await expect(email).toHaveValue('MAYA@example.test');
    await person.check();
    await form.getByRole('button', { name: 'Save and new' }).click();

    await expect(name).toHaveValue('');
    await expect(name).toBeFocused();
    await expect(email).toHaveValue('');
    await expect(form.getByRole('radio', { name: 'Direct' })).not.toBeChecked();
    await expect(page).toHaveURL(origin);
    await name.fill('Adrian Bloom');
    await email.fill('adrian.bloom@example.test');
    await form.getByRole('radio', { name: 'Unknown' }).check();
    await form.getByRole('button', { name: /Full form/ }).click();
    await expect(name).toHaveValue('Adrian Bloom');
    await form.getByLabel('Note').fill('Test the new inquiry independently.');
    await save.click();
    await expect(page).toHaveURL(/\/leads\/\d+(?:\?|$)/);
    await expect(page.getByRole('main')).toContainText('Adrian Bloom');

    await page.goto(new URL('/contacts/1', origin).href);
    const records = page.getByRole('main');
    await expect(records).toContainText('Maya Torres – second inquiry');
    await expect(records).toContainText('Aharon');
    await expect(records).not.toContainText('Adrian Bloom');
    await signOut();
}
