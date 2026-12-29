import { test as base, expect } from '@playwright/test';
import { execFileSync, spawn } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { existsSync, readdirSync, mkdtempSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { resolve, join } from 'node:path';
import { createServer } from 'node:net';

async function localPort() {
    const socket = createServer();
    await new Promise((ok, fail) => socket.once('error', fail).listen(0, '127.0.0.1', ok));
    const { port } = socket.address();
    await new Promise((ok) => socket.close(ok));
    return port;
}

// Each scenario gets a fresh application, session database and throwaway staff passwords.
export const test = base.extend({
    legacySales: [false, { option: true }],
    demo: async ({ legacySales }, use) => {
        if (existsSync('public/hot') || existsSync('bootstrap/cache/config.php')) {
            throw new Error('Stop Vite and run php artisan config:clear before the browser tests.');
        }
        const port = await localPort();
        const url = 'http://127.0.0.1:' + port;
        const dir = mkdtempSync(join(tmpdir(), 'leviosa-'));
        const database = join(dir, 'leviosa-demo.sqlite');
        const env = {
            ...process.env,
            APP_ENV: 'testing',
            OUTLOOK_FORWARDER_BASE_URL: '',
            OUTLOOK_FORWARDER_API_KEY: '',
            APP_DEBUG: 'false',
            APP_URL: url,
            APP_KEY: 'base64:' + randomBytes(32).toString('base64'),
            DB_CONNECTION: 'sqlite',
            DB_DATABASE: database,
            DB_URL: '',
            SESSION_DRIVER: 'database',
            CACHE_STORE: 'database',
            QUEUE_CONNECTION: 'sync',
            BCRYPT_ROUNDS: '4',
            DEMO_TIMEZONE: 'America/New_York',
            DEMO_NOW: '2027-01-15 12:00:00',
        };
        const passwords = {};
        const servers = [];
        try {
            writeFileSync(database, '');
            const migrate = (paths = []) =>
                execFileSync('php', ['artisan', 'migrate', '--seed', '--force', '-n', ...paths], { env });
            const phaseTwo = legacySales
                ? readdirSync('database/migrations')
                      .filter((name) => name.endsWith('.php') && name < '2026_12_29')
                      .map((name) => '--path=database/migrations/' + name)
                : [];
            migrate(phaseTwo);
            for (const staff of ['sam', 'alex']) {
                passwords[staff] = randomBytes(20).toString('hex');
                execFileSync('php', ['artisan', 'demo:password', staff, '--stdin', '-n'], {
                    env,
                    input: passwords[staff] + '\n',
                });
            }
            async function startServer(port) {
                const address = 'http://127.0.0.1:' + port;
                const server = spawn(
                    'php',
                    [
                        '-S',
                        '127.0.0.1:' + port,
                        resolve('vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'),
                    ],
                    { cwd: 'public', env: { ...env, APP_URL: address }, stdio: 'ignore' },
                );
                servers.push(server);
                await expect
                    .poll(async () =>
                        fetch(address + '/login')
                            .then((r) => r.status)
                            .catch(() => 0),
                    )
                    .toBe(200);
                return address;
            }
            await startServer(port);
            const secondServer = async () => startServer(await localPort());
            const query = (sql) =>
                execFileSync(
                    'php',
                    [
                        '-r',
                        'echo (new PDO("sqlite:".$argv[1]))->query($argv[2])->fetchColumn();',
                        database,
                        sql,
                    ],
                    { encoding: 'utf8' },
                );
            await use({ url, passwords, query, secondServer, migrate, dir });
        } finally {
            for (const server of servers) server.kill();
            rmSync(dir, { force: true, recursive: true });
        }
    },
    baseURL: async ({ demo }, use) => use(demo.url),
    session: async ({ page, demo }, use) => {
        const errors = [];
        page.on('pageerror', (e) => errors.push(e.message));
        page.on('response', (r) => {
            if (r.status() >= 500) errors.push(r.status() + ' ' + r.url());
        });
        const signIn = async (staff, target = page) => {
            await target.goto('/login');
            await target.getByRole('button', { name: new RegExp(staff, 'i') }).click();
            await target.locator('#password').fill(demo.passwords[staff]);
            await target.getByRole('button', { name: 'Sign in', exact: true }).click();
            await expect(target.getByRole('heading', { name: /Good afternoon/ })).toBeVisible();
        };
        const signOut = async () => {
            await page.getByRole('button', { name: 'Account menu' }).click();
            await page.getByRole('button', { name: 'Sign out' }).click();
            await expect(page.getByRole('heading', { name: 'Welcome back' })).toBeVisible();
        };
        await use({ signIn, signOut });
        expect(errors).toEqual([]);
    },
});

export async function shot(page, name) {
    if (process.env.CRM_SHOTS)
        await page.screenshot({ path: join(process.env.CRM_SHOTS, name + '.png'), animations: 'disabled' });
}
