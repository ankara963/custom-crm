# Leviosa Boost CRM · Phase 1 handoff

**Ready for local rehearsal** · December 29, 2026. The sample staff, leads, contacts and brokers are fictional. The supplied [phase instructions](../../development-phases/phase-01/instruction.md) and [Outlook guide](../../outlook-crm-integration.md) are unchanged. Outlook remains disconnected. No external messages, data imports, charges, push or deployment took place.

## Delivered behavior

All implementation paths below are relative to [app/](../../app/). The CRM uses the existing Laravel application with session authentication, Inertia 3, React 19, Vite, Tailwind 4, local Inter fonts and SQLite.

| Tracker | What to review | Main files |
| --- | --- | --- |
| 01.1–01.7 | Daily workflow, second referral, stage boundaries, five sketches and owner questions | [Workflow](workflow.md), [decision log](decisions.md) |
| 02.1–02.7 | Staff sign-in, roles, deterministic samples, business clock, outbound restrictions, isolated reset | `app/Support/{BusinessClock,DemoDataset}.php`, `app/Providers/AppServiceProvider.php`, `app/Console/Commands/`, `app/Http/Middleware/`, `config/leviosa.php`, `database/seeders/DatabaseSeeder.php` |
| 03.1–03.7 | Collapsible navigation, linked counts, recent referrals, grouped keyboard search, filters, columns, ordering, pagination, private saved views and return focus | `resources/js/Components/{Layout,GlobalSearch,ModuleToolbar,ReferralTable}.jsx`, `resources/js/Pages/{Home,Brokers,Related,Leads/Index}.jsx`, `app/Support/LeadQuery.php` |
| 04.1–04.7 | Quick Create, full entry, matches, editing, immutable referral and creator, explicit ownership changes, parking and restoration | `resources/js/Components/LeadForm.jsx`, `resources/js/Pages/{Leads/Show,Setup}.jsx`, `app/Http/Requests/`, `app/Support/{ContactKeys,LeadMatches}.php`, `app/Http/Controllers/{LeadController,CatalogController}.php` |

Screens from the browser tests show [Home](screens/home.png), [My Open Leads](screens/leads.png), [mobile leads](screens/mobile-leads.png) and [the Getzy record after reassignment](screens/detail.png).

**Routes.** `routes/web.php` contains 23 declarations. `bootstrap/app.php` and `app/Http/Middleware/HandleInertiaRequests.php` provide the web middleware, shared page data and error handling. `resources/views/app.blade.php` loads `resources/js/app.jsx`, `resources/css/app.css` and the React pages through `vite.config.js`. The workspace API reference is `stage-bloom-forge/docs/API_DOCS.md` under “Leviosa Boost CRM”.

| Audience | Methods and paths |
| --- | --- |
| Guests and staff | Guests use `GET /login` and `POST /login`. Staff use `POST /logout`. |
| Active staff | `GET /`, `GET /leads`, `GET /leads/{lead}`, `GET /contacts/{contact}`, `GET /brokers`, `GET /brokers/{broker}` |
| Staff lookups | `GET /search` and `GET /leads/matches` return JSON. |
| Staff writes | `POST /leads`, `PATCH /leads/{lead}`, `PATCH /leads/{lead}/owner`, `POST /leads/{lead}/park`, `POST /leads/{lead}/restore` |
| Own views only | `POST /views`, `PATCH /views/{view}`, `DELETE /views/{view}` |
| Alex only | `GET /setup`, `POST /setup/{directory}` and `PATCH /setup/{directory}/{id}` for brokers or services, `POST /setup/reset` |

**Schema and matching.** The additive migration is `database/migrations/2026_12_28_211945_create_demo_crm_tables.php`. Eloquent models live in `app/Models/`.

- `users` adds demo account, active flag and role. `demo_states` stores the target and current generation. Every CRM write after login checks that generation except logout. Reset rotates it in the same transaction as restoring the samples.
- `contacts` represents people. `leads` represents individual service requests. Each lead has its own contact snapshot and unique key. A confirmed repeat can share a contact and walkthrough key. Creating a lead never silently creates or updates a contact. The four walkthrough keys are `maya`, `eli`, `jo` and `rae`. The 20 background inquiries have no walkthrough key.
- Email matching trims and lowercases. Phone matching keeps digits and drops a leading 1 from 11-digit US numbers. The original display value stays on the record. Exact matches on either field prompt a deliberate link or separate inquiry. Names alone never link. Global search permits partial matches.
- `brokers` and `services` store stable codes, unique normalized names and active flags. `leads.broker_id` is referral credit, `creator_id` is the original staff member and `owner_id` is current responsibility. A Direct or Unknown source has no broker. A creator-scoped request key and payload hash protect retries. Updates check `version`.
- `lead_events` stores the actor, changes, business time in UTC and a separate system timestamp. Equal business times use event ID order. `personal_views` stores validated filters, columns and ordering by user and module.
- `leads.stage` is the only business stage. `converted_at` and `parked_at` are separate. Open excludes both. `next_action` and optional date-only `next_action_date` live on the lead. Parking retains the paused action and reason. Restoring requires a fresh action. No reminders are sent.

## Run locally

From the root of `custom-crm`, use the following on a **fresh checkout** with PHP 8.4.1+, SQLite, Composer 2, Node 22.12+ and npm. The current workspace is already migrated, seeded and built. Only set the two passwords privately on this machine.

```sh
cd app
composer install
cp -n .env.example .env
php artisan key:generate
touch database/leviosa-demo.sqlite
php artisan migrate --seed
npm ci
npm run build
php artisan demo:password sam
php artisan demo:password alex
php artisan serve --host=127.0.0.1 --port=8031 --tries=1 --no-reload
```

Open [the local sign-in page](http://127.0.0.1:8031/login). Use `sam@example.test` as employee or `alex@example.test` as admin. Each account starts with a random password. The commands prompt twice without echoing it. On ordinary restarts only run the serve command. Port 8000 was already occupied during verification.

Use `APP_ENV=local` and the dedicated `database/leviosa-demo.sqlite` from `.env.example`. `DEMO_NOW` defaults to January 15, 2027 at 12 noon in `DEMO_TIMEZONE=America/New_York`. The week starts Monday. The clock is fixed for rehearsal and independent of session expiration. Sample dates, sources and prior stage events can be edited in `app/Support/DemoDataset.php`.

Run `php artisan demo:reset --target=leviosa-demo` or use Alex’s **Account → Setup → Reset demo data** and type `RESET`. This intentionally replaces both staff members’ sample edits, directories, linked records and history, and clears personal views. Staff IDs and passwords survive. Refresh open tabs afterward. Running `php artisan db:seed` alone leaves initialized records intact.

For checks from `app/`, stop Vite first. Use the matching Playwright Chromium or installed Chrome. If neither exists, install Chromium once with `npx playwright install chromium`.

```sh
php artisan config:clear
composer validate --no-check-publish
vendor/bin/pint --test --format agent
php artisan route:list --except-vendor
php artisan test --compact
npm run build
npm run test:browser
```

## Verification

Baseline before implementation was green with two starter tests and a successful Vite build. The starter build had a nonblocking optional font warning. The final build uses a local font and passed. Composer validation and Pint passed. Route inspection returned 23 application routes. Pest passed 56 tests with 930 assertions. Six Playwright scenarios passed on desktop Chrome and a 390 × 844 viewport. The local server returned the Login page with its compiled JS. Full sign-ins used isolated temporary accounts. No personal passwords were set on the persistent demo.

Pest tests are in `tests/Feature` and `tests/Unit`. Browser scenarios and helpers are in `tests/Browser/phase-one.spec.js`, `list-flow.js` and `matches.js` with `playwright.config.js`. They create separate temporary databases. The persistent demo was checked separately for the original 24 leads, four contacts, four brokers, four services, 30 events and two staff.

| ID | Result | Evidence |
| --- | --- | --- |
| 01.A | Pass | [Workflow](workflow.md) follows Robin from referral to completion, and Maya through a second referral. Later actions are described on paper. |
| 01.B | Pass | Five screen sketches describe first action and return behavior. Only Home, Leads and Brokers appear as active modules. Deals and Invoice actions remain hidden. |
| 01.C | Pass | The Getzy handoff browser scenario runs with generated local passwords and no provider connection. |
| 02.A | Pass | `DemoFoundationTest` compares consecutive resets. The Getzy browser scenario reloads edits, queries the database and performs two admin resets. |
| 02.B | Pass | `WorkspaceTest` denies Sam’s direct directory writes. `DemoFoundationTest` denies Sam’s reset. Browser scenarios exercise Alex’s archive and reset actions. |
| 02.C | Pass | `DemoFoundationTest` blocks outgoing Laravel HTTP from the app and a job, checks memory-only mail and rejects SMTP. |
| 03.A | Pass | “Personal list, keyboard, row restoration and privacy” restores position, order, filters and private columns across return and login. “Write failure” checks removal from My Open Leads with a notice. |
| 03.B | Pass | `WorkspaceTest` checks scoped search across modules. “Getzy referral” finds the mixed-case email. The list scenario clears a no-match search. |
| 03.C | Pass | “Personal list” tabs from global search to Create and the first row. Desktop and mobile captures show long interests kept separate from next actions. |
| 04.A | Pass | “Getzy referral” verifies one lead, one transfer by Alex, creator Sam, owner Sam and broker Getzy in SQLite and after reload. |
| 04.B | Pass | “Small screen” corrects a missing broker to Direct. “Getzy referral” double-clicks Save. `LeadIntakeTest` checks null broker ID, identical retries and conflicting payloads. |
| 04.C | Pass | “Maya repeat request” requires a choice and checks the contact’s separate inquiries. `LeadIntakeTest` checks conflicting matches and the original referral. |

The browser suite also induced an event insert failure, verified rollback and retried with the form intact. A second tab saved a newer edit and the stale tab was required to reload. The saved-view removal crash found during testing was corrected before the final run.

## Open decisions

These are provisional choices awaiting the owner. The [decision log](decisions.md) has individual tasks, owners, priority and impact.

| Current behavior and impact | Owner question | Smallest likely change |
| --- | --- | --- |
| Home opens first. Both staff share sample sales access. | Where does the day start and what should each role see? | Adjust landing route, module order, filters or authorization rules. |
| An inquiry has one service and one broker. Returning contacts can have different referral sources. | Does each inquiry receive its own referral credit? Can it have two services? | Confirm attribution rules before reporting. Add a service relation only if needed. |
| Only unconverted work can be parked. Conversion at quote preparation is a proposal. | When is a lead converted and how should rejected quotes be handled? | Agree on conversion and decline actions before adding deals. |
| One next action follows the inquiry when ownership changes. | Can the callback belong to someone else? | Migrate the single action into an assigned task during Phase 2. |
| Prior samples show historical stages without a financial ledger. | What proves acceptance and which date counts toward sales? | Confirm the event and reporting rules before introducing money records. |

## Next handoff

No technical blocker remains for the local intake walkthrough. Reuse `app/Models/Lead.php`, its stable key, contact link, original referral, creator and `events()`. A later deal should have one unique `lead_id` and read the existing stage. Preserve the existing inquiry when adding conversion. Build tasks from the lead’s next action and preserve the paused history. Reuse `BusinessClock`, `LeadQuery`, the existing staff session, generation checks, `Layout`, `ModuleToolbar`, personal views and record tabs.

Phase 2 still owns calls, tasks, conversion, deals and quote history. Billing, reporting and any Outlook integration remain outside this build. The actual Zoho layout and business decisions await review. No live environment was tested.
