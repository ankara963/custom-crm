import { expect } from '@playwright/test';
import { shot } from './fixtures';

export async function previews(page, session, demo) {
    const outbound = [];
    await page.route('**/*', (route) => {
        const url = route.request().url();
        if (new URL(url).origin === demo.url) return route.continue();
        outbound.push(url);
        return route.abort();
    });
    const button = (name) => page.getByRole('button', { name, exact: true });
    const dialog = page.getByRole('dialog');
    const inside = (name) => dialog.getByRole('button', { name, exact: true });
    const field = (name) => dialog.getByLabel(name, { exact: true });
    const jo = page.getByRole('main').getByRole('listitem').filter({ hasText: 'Jo Park' });
    await session.signIn('sam');
    await page.getByRole('link', { name: /Today.s Calls/ }).click();
    const launch = jo.getByRole('button', { name: 'Simulated call' });
    await launch.focus();
    await page.keyboard.press('Enter');
    await expect(inside('Start demo call')).toBeFocused();
    await page.keyboard.press('Enter');
    await expect(inside('End')).toBeVisible();
    await page.reload();
    await launch.click();
    await expect(inside('End')).toBeVisible();
    await inside('End').click();
    await expect(field('Outcome')).toBeFocused();
    await field('Outcome').selectOption('No answer');
    await field('Notes').fill('No response. Try again tomorrow.');
    await field('Next step').selectOption('callback');
    await field('Due date and time').fill('2027-01-16T10:00');
    await dialog.getByText('QA controls', { exact: true }).click();
    await field('Simulate next save failure').check();
    await shot(page, 'phase3-call');
    await inside('Save simulated call').click();
    await expect(dialog.getByRole('alert')).toContainText('Simulated save failure');
    await expect(field('Notes')).toHaveValue('No response. Try again tomorrow.');
    await expect(jo).toHaveCount(1);
    expect(demo.query('select state from tasks where id=1')).toBe('open');
    await inside('Save simulated call').click();
    await expect(jo).toHaveCount(0);
    await page.reload();
    expect(
        demo.query(
            "select count(*) from interactions where lead_id=3 and origin='simulated' and kind='call'",
        ),
    ).toBe('1');
    expect(demo.query("select count(*) from tasks where previous_task_id=1 and state='open'")).toBe('1');
    await page.getByRole('main').getByLabel('Due date').selectOption('future');
    await expect(jo).toContainText('Simulated · No answer');
    await page.goto('/leads/4');
    await button('Simulated call').click();
    await inside('Start demo call').click();
    await expect(inside('End')).toBeVisible();
    await inside('Cancel').click();
    await expect(dialog).toHaveCount(0);
    expect(demo.query('select count(*) from interactions where lead_id=4')).toBe('0');

    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/deals/3');
    await button('Emails').click();
    await button('Demo tools').click();
    await button('Simulate email').click();
    await expect(field('Fictional recipient')).toHaveValue('jo@example.test');
    await field('Subject').fill('Your sample schedule');
    await field('Message').fill('This is a local preview only.');
    await field('Quote version (optional)').selectOption('3');
    await dialog.getByText('QA controls', { exact: true }).click();
    await field('Simulate next save failure').check();
    await inside('Save draft').click();
    await expect(dialog.getByRole('alert')).toContainText('Simulated save failure');
    await expect(field('Message')).toHaveValue('This is a local preview only.');
    await expect(field('Fictional recipient')).toHaveValue('jo@example.test');
    await expect(field('Quote version (optional)')).toHaveValue('3');
    await inside('Save draft').click();
    await expect(dialog).toContainText('Preview draft saved');
    expect(demo.query("select count(*) from interactions where kind='email'")).toBe('0');
    await page.reload();
    await button('Emails').click();
    await button('Demo tools').click();
    await button('Simulate email').click();
    await expect(field('Message')).toHaveValue('This is a local preview only.');
    await shot(page, 'phase3-email');
    expect(await dialog.evaluate((el) => el.scrollWidth <= el.clientWidth)).toBe(true);
    await inside('Simulate send').click();
    await expect(dialog).toContainText('No message left the application.');
    const fromCustomer = 'From Fictional customer (jo@example.test) · To Sam';
    const toCustomer = 'From Sam · To Fictional customer (jo@example.test)';
    await expect(dialog).toContainText(fromCustomer);
    await inside('Simulate reply').click();
    await expect(dialog).toContainText('Simulated incoming reply recorded.');
    await inside('Close preview').click();
    await page.reload();
    await button('Info').click();
    const log = page.locator('#interactions');
    const incoming = log.getByRole('article').filter({ hasText: 'Simulated reply' });
    await expect(incoming).toContainText(fromCustomer);
    await expect(incoming).toContainText('Simulated and recorded by Sam');
    await expect(incoming).not.toContainText('Performed by');
    await expect(log.getByRole('article').filter({ hasText: 'Simulated send' })).toContainText(toCustomer);
    await expect(page.getByText('Last interaction', { exact: true }).locator('..')).toContainText(
        fromCustomer,
    );
    expect(
        demo.query(
            "select count(*) from interactions where direction='outbound' and kind='email' and origin='simulated'",
        ),
    ).toBe('1');
    expect(
        demo.query(
            "select count(*) from interactions where direction='inbound' and kind='email' and origin='simulated'",
        ),
    ).toBe('1');
    await button('Add note').click();
    await field('Note').fill('Review before a real conversation');
    await inside('Save').click();
    await expect(dialog).toHaveCount(0);
    await button('Timeline').click();
    const origin = page.getByLabel('Activity origin');
    const activity = page.locator('main summary');
    await origin.selectOption('Simulated');
    await expect(activity).toHaveCount(3);
    const reply = activity.filter({ hasText: 'Simulated reply' });
    await expect(reply).toContainText(fromCustomer);
    await expect(reply).toContainText('Simulated and recorded by Sam');
    await expect(reply.locator('time')).toContainText('Jan 15, 2027');
    await expect(reply).not.toContainText('Performed by');
    await expect(activity.filter({ hasText: 'Simulated send' })).toContainText(toCustomer);
    await reply.scrollIntoViewIfNeeded();
    await shot(page, 'staging-email-history');
    await expect(activity.filter({ hasText: 'No answer' })).toContainText('Next call Jan 16');
    await origin.selectOption('Manual');
    await expect(activity).toHaveCount(1);
    await expect(activity).toContainText('Review before a real conversation');
    await button('Emails').click();
    await button('Log email').click();
    await field('Direction').selectOption('inbound');
    await field('To (staff)').selectOption('1');
    await field('Subject').fill('Customer availability');
    await field('Outcome').fill('Confirmed');
    await inside('Save').click();
    await expect(dialog).toHaveCount(0);
    await page.goto('/contacts/3');
    await button('Timeline').click();
    const manual = activity.filter({ hasText: 'Customer availability' });
    await expect(manual).toContainText('From Jo Park · To Alex');
    await expect(manual).toContainText('Manual log · Recorded by Sam');
    await expect(manual.locator('time')).toContainText('Jan 15, 2027');
    expect(outbound).toEqual([]);
}
