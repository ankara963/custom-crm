import { test as base, expect } from '@playwright/test';
import { execFileSync, spawn } from 'node:child_process';
import { randomBytes, randomUUID } from 'node:crypto';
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
    emptyWorkspace: [false, { option: true }],
    testCalling: [false, { option: true }],
    demo: async ({ legacySales, emptyWorkspace, testCalling }, use) => {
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
            OUTLOOK_MAILBOX_ID: '',
            OUTLOOK_MAILBOX_ADDRESS: '',
            OUTLOOK_MAILBOX_ALIASES: '',
            CRM_DOCUMENT_ROOT: join(dir, 'private-documents'),
            CRM_DOCUMENT_MAX_KB: '5120',
            CALLING_ADAPTER: testCalling ? 'Tests\\Fakes\\CallProvider' : '',
            CALLING_ACCOUNT: testCalling ? 'qa' : '',
            CALLING_WEBHOOK_SECRET: testCalling ? randomBytes(32).toString('hex') : '',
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
                execFileSync('php', ['artisan', 'migrate', ...(emptyWorkspace ? [] : ['--seed']), '--force', '-n', ...paths], { env });
            const phaseTwo = legacySales
                ? readdirSync('database/migrations')
                      .filter((name) => name.endsWith('.php') && name < '2026_12_29')
                      .map((name) => '--path=database/migrations/' + name)
                : [];
            migrate(phaseTwo);
            if (emptyWorkspace) {
                // Match a newly initialized server without touching the configured application database.
                const sql = `
                    INSERT INTO demo_states (target, generation) VALUES ('leviosa-demo', '${randomUUID()}');
                    INSERT INTO users (demo_account, name, email, role, active, password) VALUES
                        ('alex', 'Alex', 'alex@example.test', 'admin', 1, ''),
                        ('sam', 'Sam', 'sam@example.test', 'employee', 1, '');
                    INSERT INTO invoice_counters (is_demo, last_number) VALUES (1, 0);`;
                execFileSync('php', ['-r', '(new PDO("sqlite:".$argv[1]))->exec($argv[2]);', database, sql]);
            }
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
            const seedOutlook = () =>
                execFileSync(
                    'php',
                    [
                        '-r',
                        String.raw`
                            require 'vendor/autoload.php';
                            $app = require 'bootstrap/app.php';
                            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
                            $lead = App\Models\Lead::findOrFail(3);
                            $history = app(App\Support\OutlookHistory::class);
                            $context = $history->track(['lead_id' => 3, 'version' => App\Support\Outreach::for($lead)['version']]);
                            $id = $history->begin($context, App\Models\User::findOrFail(1));
                            Illuminate\Support\Facades\DB::table('outlook_events')->where('id', $id)->update([
                                'direction' => 'inbound', 'outcome' => 'received',
                                'reply_ref' => Illuminate\Support\Facades\Crypt::encryptString('mail+1/='),
                            ]);
                        `,
                    ],
                    { env },
                );
            await use({ url, passwords, query, secondServer, migrate, dir, seedOutlook, hookSecret: env.CALLING_WEBHOOK_SECRET });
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
