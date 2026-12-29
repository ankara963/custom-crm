import { defineConfig } from '@playwright/test';
import { chromium } from 'playwright';
import { existsSync } from 'node:fs';

export default defineConfig({
    testDir: 'tests/Browser',
    timeout: 60000,
    workers: 1,
    reporter: 'list',
    use: {
        actionTimeout: 5500,
        browserName: 'chromium',
        channel: existsSync(chromium.executablePath()) ? 'chromium' : 'chrome',
        viewport: { width: 1440, height: 960 },
    },
});
