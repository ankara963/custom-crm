# Leviosa Boost CRM

The Phase 4 CRM runs locally with Laravel 13, Inertia 3, React 19, Tailwind 4 and SQLite. Use fictional inquiries only. The sample clock starts at noon on Friday, January 15, 2027 in New York.

## MySQL server deployment

Use a dedicated MySQL 8.0.13+ database with InnoDB, PHP's PDO MySQL extension, and a migration account permitted to create triggers. Configure `DB_CONNECTION=mysql`, the server database credentials, `APP_ENV=production`, `APP_DEBUG=false` and the correct HTTPS `APP_URL`. Set `DEMO_NOW=now` for current dates. Preserve the existing `APP_KEY`. Point the web root at `public/`.

Run from the repository root containing `artisan` after installing Composer and npm dependencies. The same steps resume the original error 1824 on `deals.current_quote_id`. Keep the existing tables and migration history intact.

```sh
php artisan config:cache
php artisan migrate --force
npm run build
```

On first setup, run `php artisan db:seed --force`, then `php artisan demo:password alex` and, if needed, `php artisan demo:password sam` in an interactive terminal. On MySQL the seeder initializes the workspace and the two staff accounts with random passwords. It leaves existing initialized workspaces alone. No sample sales, customers or directories are imported. Alex can add services and brokers in **Account → Setup**. Sample resets are disabled on MySQL. The existing sample invoices, simulated calls and two staff roles still apply.

## Local SQLite first run

Use PHP 8.4.1 or later with SQLite, Composer 2 and Node 22.12+ with npm. Tested with PHP 8.5.8 and Node 22.23.2. From the root of `custom-crm` on a new checkout, run

```sh
composer install
cp -n .env.example .env
php artisan key:generate
touch database/leviosa-demo.sqlite
php artisan migrate --seed
npm ci
npm run build
```

Keep `APP_ENV=local`, `DB_CONNECTION=sqlite` and `DB_DATABASE=database/leviosa-demo.sqlite`. Use a separate empty database for this demo. Leave `DB_URL` unset. Keep the existing app key and staff passwords on ordinary restarts.

PDF downloads require Node on the PHP process PATH and Playwright Chromium or Google Chrome. If needed, run `npx playwright install chromium` after `npm ci`.

## Upgrade a Phase 3 demo

Run `npm run build` in the repository root. Phase 4 reads the existing records and requires no schema migration or reset. Alex can open **Reports** and follow the amounts on Home to the individual records. Sam keeps the work queue. See the [30-minute runbook](docs/leviosa/demo.md) for the full sequence and expected totals.

## Upgrade a Phase 1 or Phase 2 demo

From the repository root, run `php artisan migrate --seed` followed by `npm run build`. This preserves the original inquiries and imports their next actions as tasks. The sample jobs gain linked deals and given quotes. Phase 3 adds billing history for the matching sample jobs and preserves existing drafts, tasks and views. Skip reset unless you want to discard the rehearsal changes.

## Staff access

From the repository root set passwords privately once, then start Laravel.

```sh
php artisan demo:password sam
php artisan demo:password alex
php artisan serve --host=127.0.0.1 --port=8031
```

Open [Sign in](http://127.0.0.1:8031/login). Selecting an account fills its email. Enter the corresponding password you just chose. Seeded accounts start with random passwords. The setup command accepts 10–72 bytes with a hidden confirmation. Run it again to change an account's password.

| Account | Access |
| --- | --- |
| `sam@example.test` | Employee. Can manage inquiries, calls, tasks, contacts, deals, quotes, invoices, work completion and communication previews. Can access fictional credit reports, agreements and invoices. |
| `alex@example.test` | Admin. Same sales access plus the shared Outlook workspace, organization reporting, restricted ID and Social Security card samples and **Account → Setup** for brokers, services and reset. |

Each employee has private saved views. Both see the same sample sales records. On subsequent starts, only the serve command is needed. For live frontend edits run `npm run dev` in a second terminal. The local sales demo works without a mail service, Outlook account or queue worker.

## Connect the optional Outlook workspace

The integration in [the forwarding guide](outlook-crm-integration.md) uses one shared account. Alex alone can access it. Every connected action affects that mailbox. **Log past email** records prior correspondence. **Simulate email** stays local and marks its timeline entries as simulated.

1. In the forwarding app, connect the intended mailbox and create a named key. Copy it privately. Use the test API address for development.
2. Set `OUTLOOK_FORWARDER_BASE_URL` to the forwarding site’s HTTPS origin or the full API address ending in `/api/public/outlook`. The CRM adds the path automatically for a bare origin. Set `OUTLOOK_FORWARDER_API_KEY` to that key in `.env`. Keep both server-side. Do not add `/v1.0` or another Outlook prefix. Leave both blank to disable the integration.
3. From the repository root run `php artisan config:clear` and `php artisan outlook:check`. The command reads at most one message ID without printing mail data. Verify the read under the expected key in the forwarding app’s request log. An empty mailbox is valid. Existing Phase 4 installs only need `npm run build` to refresh assets. There is no new migration.
4. Sign in as Alex and open **Outlook**. Each visit checks read access. **Compose in Outlook** on a lead, deal or contact pre-fills a new message. Check the current recipient before confirming a real send. If contact details change, reopen the composer from the updated record. CRM-linked drafts are checked again before sending. Older, unlinked drafts remain independent. Demo addresses ending in `.test` are fictional. To attach a file, save the draft, then choose **Add attachment**. The upload limit is 1.5 MiB per file. HTML messages display as plain text. Review the formatting warning before editing an HTML draft.
5. **Calendar** uses the current week in `DEMO_TIMEZONE`, independent of the simulated sales clock. Check availability without booking or create a calendar entry without guests. Editing or deleting an existing meeting can notify its attendees.

An accepted send still needs delivery verification. If a write times out, inspect Sent Items, Drafts or the calendar and the forwarding log before taking further action. Each confirmed action has a unique request ID. The CRM preserves a fingerprint and an encrypted result for duplicate protection. It keeps mail bodies and attachments out of the demo records. Resetting the demo leaves the Outlook mailbox, calendar and these receipts intact.

To rotate the key, configure a replacement, clear the configuration cache, verify the read and its log entry, then revoke the old key. Keep this local demo private. Its sample accounts and reset controls are for local use.

## Find work and review totals

The Leviosa logo opens Home. Find Contacts and Brokers under Leads, All quotes under Deals, and My tasks under Calls. Account holds Setup. Alex also sees Reports and Outlook while disconnected.

At intake, **Task** creates a general reminder when you supply a next action. Choose **Call**, an assignee and a future local date and time for a scheduled follow-up. Calls need a current phone number. Check **Deals → Needs review** for Pending work without a next action.

Home and Reports include all authorized records by default. Use `/?scope=walkthrough` and `/reports?scope=walkthrough` for the four sample customers only. **Clear filters** resets to Sales by broker, all records, this month, all services and sources. The [QA handoff](docs/leviosa/phase-04-handoff.md#qa-update) lists the tested changes and remaining owner decisions.

## Reconcile a payment

A second submission matching an invoice, reference, amount and payment date stops for review. Check the existing receipt and recorder in payment history. Backdated receipts are applied in date order to the oldest unpaid installments. Any changed splits appear in the timeline. If a historical split warning appears, pause collections on that invoice and run `php artisan invoices:reconcile` for a read-only comparison. The [API reference](../stage-bloom-forge/docs/API_DOCS.md) documents the separate, confirmed repair for one invoice. No migration or reset is required for these fixes.

## Rehearse the handoff

Sign in as Sam and create a **Broker referral** with Getzy, owner Alex and a unique fictional email. Sign in as Alex, search by that email and change the owner to Sam. Reload and check **Info** and **Timeline**. For a returning client, enter `MAYA@example.test` and inspect the existing Aharon inquiry before choosing whether to link a new inquiry.

Start on **Today’s Calls** and log Jo’s **No answer** with a January 16 callback. For Maya’s new Getzy inquiry choose **Convert**, reuse her contact and save a $1,200 pay-in-full draft due January 22. Select **Mark quote given** and choose a channel to record it. The job moves to Pending. Local logs and printable previews send no messages. Record a signed agreement or a fictional payment on the given quote to close the sale once.

For the Phase 3 walkthrough, start with the original fixtures. In **Invoices**, open Eli’s **SAMPLE-0002** and record $150 received January 15 with a fictional reference. Expect $500 paid, $500 remaining and $0 overdue. Download the sample PDF. Choose **Deals → Closed work**, open Eli and confirm **Complete work** with a collections callback. The callback stays open. Try **Simulated call** on Jo before logging any manual outcome. Open Eli’s contact as Alex and Sam to compare sample file access. No real payments, documents, signatures, calls or email delivery are involved.

## Local SQLite reset

`php artisan db:seed` leaves an initialized demo alone. To intentionally restore the original records, Alex can use **Account → Setup → Reset demo data** and type `RESET`. The local CLI equivalent is

```sh
php artisan demo:reset --target=leviosa-demo
```

This clears both staff members’ demo changes, event history and personal views and restores the sample directories, four contacts, 24 inquiries, 14 tasks, three deals, three given quotes, six quote rows, 42 history events, two signatures, two invoices, five dues, three receipts, three allocations and five sample files. It clears recorded interactions, call previews, simulated email drafts and demo action receipts. Old forms and download links expire. Staff sign-ins survive. Reload any tabs opened before reset. The configured business clock is independent of sign-in expiration. Change `DEMO_TIMEZONE` or `DEMO_NOW` in `.env` to rehearse a different time. Fixture dates are set in `app/Support/DemoDataset.php`, `SalesFixtures.php`, `BillingFixtures.php` and `FileFixtures.php`.

## Verify

Stop the Vite dev server first. The browser tests serve the compiled build on a local port. Install Chromium once with `npx playwright install chromium` if neither the matching Playwright Chromium nor Google Chrome is installed.

```sh
php artisan config:clear
composer validate --no-check-publish
vendor/bin/pint --format agent
php artisan test --compact --group=reports
php artisan test --compact
npm run build
npm run test:browser
```

For the MySQL migration, recovery and staff tests, set `CRM_TEST_MYSQL_SOCKET` to the Unix socket of a disposable MySQL server, then run `php artisan test --compact tests/Feature/MySqlDeploymentTest.php`. Set `CRM_TEST_MYSQL_USER` and `CRM_TEST_MYSQL_PASSWORD` as needed. Each test creates and removes a unique temporary database. Without that socket, the MySQL tests are skipped.

For a native 200% zoom check with Google Chrome installed, run `CRM_NATIVE_ZOOM=1 npm run test:browser -- journey.spec.js`. It uses a fresh temporary profile. Pest uses in-memory SQLite. Each Playwright scenario creates its own temporary SQLite file, staff passwords, server and browser context. Set `CRM_SHOTS` to a local folder to save extra screenshots of the fictional walkthrough. Automated tests disable live forwarding. The CRM blocks unconfigured Laravel HTTP requests, uses memory-only Laravel mail and runs jobs synchronously. Only the configured Outlook client can reach the forwarding app.

[Workflow](docs/leviosa/workflow.md) · [Decision log](docs/leviosa/decisions.md) · [Phase 1 handoff](docs/leviosa/phase-01-handoff.md) · [Phase 2 handoff](docs/leviosa/phase-02-handoff.md) · [Phase 3 handoff](docs/leviosa/phase-03-handoff.md) · [Phase 4 handoff](docs/leviosa/phase-04-handoff.md) · [Draft next scope](docs/leviosa/next-scope.md)
