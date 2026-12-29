import { chromium, expect } from '@playwright/test';
import { existsSync } from 'node:fs';
import { pathToFileURL } from 'node:url';

// Read-only check for the specific, approved staging fixture. Never create a sale on the target.
export async function checkInvoice(page, saveDir) {
    const main = page.getByRole('main');
    const origin = new URL(page.url()).origin;
    async function verify(source) {
        await expect(main.getByRole('heading', { name: 'Invoice SAMPLE-0001' })).toBeVisible();
        await expect(main).toContainText('QA Riley Demo');
        await expect(main).toContainText('QA-QUARTZ71-DEP');
        const amounts = main.locator('dl').first();
        for (const value of ['Total$1,000.00', 'Paid$250.00', 'Balance$750.00']) {
            await expect(amounts).toContainText(value);
        }
        for (const [index, date] of ['Jan 15', 'Jan 22', 'Feb 22', 'Mar 22'].entries()) {
            const row = main.getByRole('row').filter({ hasText: index ? 'Installment ' + index : 'Deposit' });
            await expect(row).toContainText(date);
            await expect(row).toContainText('$250.00');
        }
        const pending = page.waitForEvent('download', { timeout: 35000 });
        await main.getByRole('link', { name: 'Download PDF' }).click();
        const download = await pending;
        expect(download.suggestedFilename()).toBe('SAMPLE-0001.pdf');
        expect(await download.failure()).toBeNull();
        const chunks = [];
        for await (const chunk of await download.createReadStream()) chunks.push(chunk);
        const body = Buffer.concat(chunks).toString('latin1');
        expect(body.startsWith('%PDF-') && body.trimEnd().endsWith('%%EOF')).toBe(true);
        expect(/\/Type\s*\/Page\b/.test(body)).toBe(true);
        if (saveDir) await download.saveAs(saveDir + '/staging-' + source + '.pdf');
    }

    await page.goto(origin + '/invoices/1');
    await verify('invoice');
    await page.goto(
        origin + '/reports?view=collections&scope=all&range=custom&from=2027-01-01&to=2027-01-15',
    );
    const row = main.getByRole('row').filter({ hasText: 'QA Riley Demo' });
    await row.getByRole('link', { name: /Outstanding/ }).click();
    await main.getByRole('link', { name: 'QA Riley Demo', exact: true }).click();
    await verify('collections');
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
    const site = new URL(process.argv[2]);
    if (site.protocol !== 'https:' || site.username || site.password)
        throw new Error('Use the HTTPS site origin.');
    const browser = await chromium.launch({
        headless: false,
        channel: existsSync(chromium.executablePath()) ? 'chromium' : 'chrome',
    });
    try {
        const page = await browser.newPage();
        await page.goto(site.origin + '/login');
        console.log('Sign in privately as the QA admin in the browser. Waiting up to three minutes.');
        await page.waitForURL(site.origin + '/', { timeout: 180000 });
        await checkInvoice(page);
        console.log('Both invoice downloads passed.');
    } catch {
        process.exitCode = 1;
        console.error('Invoice check failed. Verify the QA fixture and check the invoice support reference.');
    } finally {
        await browser.close();
    }
}
