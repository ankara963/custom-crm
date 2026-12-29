import { expect } from '@playwright/test';
import { test, shot } from './fixtures';

function hideDirectories(demo, archived) {
    const flag = archived ? 'active' : 'is_demo';
    demo.query('UPDATE brokers SET ' + flag + ' = 0');
    demo.query('UPDATE services SET ' + flag + ' = 0');
}

async function configure(page, directory, name, archived) {
    const dialog = page.getByRole('dialog');
    const opened = page.context().waitForEvent('page');
    await dialog.getByRole('link', { name: 'Set up ' + directory }).click();
    const setup = await opened;
    await expect(setup).toHaveURL(new RegExp('/setup#' + directory + '$'));
    const list = setup.locator('#' + directory);
    const form = setup.getByRole('dialog');
    if (archived) {
        await list.getByRole('button', { name: 'Edit ' + name }).click();
        await form.getByLabel('Active').check();
    } else {
        await list.getByRole('button', { name: 'Add ' + directory.slice(0, -1) }).click();
        await form.getByLabel('Name').fill(name);
    }
    await form.getByRole('button', { name: 'Save' }).click();
    await expect(list.getByText('Active', { exact: true })).toBeVisible();
    await setup.close();
}

for (const archived of [false, true]) {
    const state = archived ? 'archived-only' : 'empty';

    test(
        'Admin can recover from ' + state + ' directories with both drafts intact',
        async ({ page, demo, session }) => {
            hideDirectories(demo, archived);
            await session.signIn('alex');
            const main = page.getByRole('main');
            const dialog = page.getByRole('dialog');
            for (const directory of ['services', 'brokers']) {
                await expect(main.getByRole('link', { name: 'Set up ' + directory })).toHaveAttribute(
                    'href',
                    '/setup#' + directory,
                );
            }
            if (!archived) await shot(page, 'setup-home');
            await page.getByRole('button', { name: 'Create lead', exact: true }).click();
            await dialog.getByLabel('Full name').fill('Taylor Campbell');
            await dialog.getByLabel('Email').fill('campbell@example.test');
            await dialog.getByRole('radio', { name: 'Broker referral' }).check();
            const save = dialog.getByRole('button', { name: 'Save', exact: true });
            await expect(save).toBeDisabled();
            const broker = archived ? 'Getzy' : 'Example broker';
            await configure(page, 'brokers', broker, archived);
            await expect(dialog.getByLabel('Full name')).toHaveValue('Taylor Campbell');
            await expect(dialog.getByRole('radio', { name: 'Broker referral' })).toBeChecked();
            await dialog.getByLabel('Referred by').selectOption({ label: broker });
            await save.click();
            await main.getByRole('button', { name: 'Convert', exact: true }).click();
            await dialog.getByRole('radio', { name: /Create a new contact/ }).check();
            await dialog.getByLabel('Company').fill('Test Company');
            await dialog.getByLabel('Deal name').fill('Keep my custom title');
            await expect(dialog.getByRole('combobox', { name: 'Service', exact: true })).toHaveCount(0);
            await expect(dialog.getByRole('button', { name: 'Convert lead' })).toBeDisabled();
            const service = archived ? 'Quick credit repair' : 'Example service';
            await configure(page, 'services', service, archived);
            await dialog
                .getByRole('combobox', { name: 'Service', exact: true })
                .selectOption({ label: service });
            await expect(dialog.getByLabel('Company')).toHaveValue('Test Company');
            await expect(dialog.getByLabel('Deal name')).toHaveValue('Keep my custom title');
            await dialog.getByRole('button', { name: 'Convert lead' }).click();
            await expect(page).toHaveURL(/\/deals\/\d+$/);
            await expect(main.getByRole('heading', { name: 'Keep my custom title' })).toBeVisible();
            await page.goto('/');
            await expect(main.getByRole('region', { name: 'Workspace setup' })).toHaveCount(0);
        },
    );

    test(
        'Employee sees guidance for ' + state + ' directories and can still save a direct inquiry',
        async ({ page, demo, session }) => {
            hideDirectories(demo, archived);
            await page.setViewportSize({ width: 390, height: 844 });
            await session.signIn('sam');
            const main = page.getByRole('main');
            const notice = main.getByRole('region', { name: 'Workspace setup' });
            await expect(notice).toContainText('No active services');
            await expect(notice).toContainText('No active brokers');
            await expect(notice).toContainText('administrator');
            await expect(notice.getByRole('link')).toHaveCount(0);
            const dialog = page.getByRole('dialog');
            await page.getByRole('button', { name: 'Create lead', exact: true }).click();
            await dialog.getByLabel('Full name').fill('Taylor Campbell');
            await dialog.getByLabel('Phone').fill('202-555-0160');
            await dialog.getByRole('radio', { name: 'Broker referral' }).check();
            await expect(dialog).toContainText('No active brokers');
            await expect(dialog.getByRole('link', { name: /Set up/ })).toHaveCount(0);
            const save = dialog.getByRole('button', { name: 'Save', exact: true });
            await expect(save).toBeDisabled();
            await expect(dialog.getByRole('button', { name: 'Save and new' })).toBeDisabled();
            await dialog.getByRole('radio', { name: 'Unknown' }).check();
            await expect(save).toBeEnabled();
            await dialog.getByRole('radio', { name: 'Direct' }).check();
            await save.click();
            await main.getByRole('button', { name: 'Convert', exact: true }).click();
            await expect(dialog).toContainText('administrator');
            await expect(dialog.getByRole('link', { name: /Set up/ })).toHaveCount(0);
            await dialog.getByRole('radio', { name: /Create a new contact/ }).check();
            if (!archived) await shot(page, 'setup-employee-mobile');
            demo.query('UPDATE services SET active=1, is_demo=1 WHERE id=2');
            await dialog.getByRole('button', { name: 'Refresh options' }).click();
            await dialog
                .getByRole('combobox', { name: 'Service', exact: true })
                .selectOption({ label: 'Quick credit repair' });
            await expect(dialog.getByRole('button', { name: 'Convert lead' })).toBeEnabled();
        },
    );
}
