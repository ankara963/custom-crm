import { expect } from '@playwright/test';
import { test } from './fixtures';

const png = Buffer.from(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=',
    'base64',
);

test('Private uploads survive reload, respect job scope, and protect evidence and restricted categories', async ({
    page,
    session,
    demo,
}) => {
    await session.signIn('alex');
    await page.goto('/contacts/2');
    const panel = page.locator('#files');
    const dialog = page.getByRole('dialog');
    const button = (scope, name) => scope.getByRole('button', { name, exact: true });
    const row = (name) => panel.getByRole('article').filter({ hasText: name });
    for (const category of ['id', 'ss_card', 'credit', 'invoice', 'agreement']) {
        await button(panel, 'Upload file').click();
        await dialog.locator('input[type=file]').setInputFiles({
            name: category + '-dummy.png',
            mimeType: 'image/png',
            buffer: png,
        });
        await dialog.getByLabel('File category').selectOption(category);
        if (category !== 'credit') await dialog.getByLabel('Link to').selectOption('2');
        if (category === 'agreement') await dialog.getByLabel('Quote version').selectOption('2');
        await button(dialog, 'Upload file').click();
        await expect(dialog).toHaveCount(0);
        await expect(row(category + '-dummy.png')).toContainText('Uploaded');
    }
    await page.reload();
    await expect(row('credit-dummy.png')).toContainText('Contact only');
    const restricted = row('ss_card-dummy.png');
    const download = await restricted.getByRole('link', { name: 'Download' }).getAttribute('href');
    const preview = await restricted.getByRole('link', { name: 'Preview' }).getAttribute('href');
    for (const url of [preview, download]) {
        const response = await page.request.get(demo.url + url);
        expect(response.ok()).toBe(true);
        expect(await response.body()).toEqual(png);
    }
    await page.goto('/deals/2');
    const agreement = row('agreement-dummy.png');
    await expect(agreement).toContainText('Quote version 1');
    await expect(row('credit-dummy.png')).toHaveCount(0);
    await button(agreement, 'Link signed agreement').click();
    await button(dialog, 'Link evidence').click();
    await expect(agreement).toContainText('Signed agreement evidence');
    await expect(button(agreement, 'Change category')).toHaveCount(0);
    await expect(row('SAMPLE-0002')).toHaveCount(1);
    await panel.getByText('File history', { exact: true }).click();
    await expect(panel).toContainText('Linked signed agreement');
    await session.signOut();
    await session.signIn('sam');
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/contacts/2');
    await expect(agreement).toBeVisible();
    await panel.getByText('File history', { exact: true }).click();
    await expect(panel).not.toContainText('ss_card-dummy.png');
    await expect(panel).not.toContainText('id-dummy.png');
    for (const url of [preview, download]) {
        expect((await page.request.get(demo.url + url)).status()).toBe(404);
    }
    await button(panel, 'Upload file').click();
    await expect(dialog.getByLabel('File category')).not.toContainText('Social Security card');
});

test('upload size feedback preserves the selected job and category for retry', async ({
    page,
    session,
    demo,
}) => {
    await session.signIn('sam');
    const catalog = page.waitForResponse((response) => response.url().includes('/contacts/2/files?'));
    await page.goto('/contacts/2');
    const { max_kb: limit } = await (await catalog).json();
    const dialog = page.getByRole('dialog', { name: 'Upload a document' });
    await page.locator('#files').getByRole('button', { name: 'Upload file' }).click();
    const file = dialog.locator('input[type=file]');
    const submit = dialog.getByRole('button', { name: 'Upload file' });
    await dialog.getByLabel('File category').selectOption('agreement');
    await dialog.getByLabel('Link to').selectOption('2');
    await dialog.getByLabel('Quote version').selectOption('2');
    await file.setInputFiles({
        name: 'large.png',
        mimeType: 'image/png',
        buffer: Buffer.alloc(limit * 1024 + 1),
    });
    await expect(submit).toBeDisabled();
    await expect(dialog.getByRole('alert')).toContainText('Choose a smaller document');
    await file.setInputFiles({ name: 'rejected.png', mimeType: 'image/png', buffer: png });
    await page.route(
        '**/contacts/2/files/uploads',
        (route) => route.fulfill({ status: 413, body: 'Private server response' }),
        { times: 1 },
    );
    await submit.click();
    await expect(dialog.getByRole('alert')).toContainText('server rejected the upload size');
    await expect(dialog.getByLabel('File category')).toHaveValue('agreement');
    await expect(dialog.getByLabel('Link to')).toHaveValue('2');
    await expect(dialog.getByLabel('Quote version')).toHaveValue('2');
    expect(demo.query('SELECT count(*) FROM client_documents')).toBe('0');
    await file.setInputFiles({ name: 'retry.png', mimeType: 'image/png', buffer: png });
    await submit.click();
    await expect(dialog).toHaveCount(0);
    await expect(page.locator('#files').getByRole('article').filter({ hasText: 'retry.png' })).toContainText(
        'Quote version 1',
    );
    expect(demo.query('SELECT count(*) FROM client_documents')).toBe('1');
});
