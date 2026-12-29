import { chromium } from 'playwright';
import { existsSync } from 'node:fs';
import { text } from 'node:stream/consumers';

// Only accept the escaped local Blade rendering on stdin. No data URLs, assets or navigation.
const html = await text(process.stdin);
const browser = await chromium.launch({
    channel: existsSync(chromium.executablePath()) ? 'chromium' : 'chrome',
    timeout: 10000,
});
try {
    const context = await browser.newContext({
        offline: true,
        javaScriptEnabled: false,
        serviceWorkers: 'block',
    });
    await context.route('**/*', (route) => route.abort());
    const page = await context.newPage();
    await page.setContent(html, { waitUntil: 'load', timeout: 6000 });
    const pdf = await page.pdf({
        format: 'Letter',
        printBackground: true,
        tagged: true,
        margin: { top: '0.72in', bottom: '0.72in', left: '0.54in', right: '0.54in' },
        displayHeaderFooter: true,
        headerTemplate:
            '<div style="font: bold 10px Arial; color:#10604c; width:100%; margin:0 0.54in; display:flex; justify-content:space-between"><span>LEVIOSA BOOST</span><span>SAMPLE</span></div>',
        footerTemplate:
            '<div style="font: 10px Arial; width:100%; color:#465b55; margin:0 0.54in; display:flex; justify-content:space-between"><span>Fictional invoice for demonstration only. No payment is required.</span><span>Page <span class="pageNumber"></span> of <span class="totalPages"></span></span></div>',
    });
    process.stdout.write(pdf);
} finally {
    await browser.close();
}
