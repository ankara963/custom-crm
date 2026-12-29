# Leviosa Boost CRM · Phase 2 handoff

Ready for a local sales walkthrough through **Pending**. Use [the walkthrough](workflow.md) with fictional data. The [Phase 2 instructions](../../development-phases/phase-02/instruction.md) and [Outlook guide](../../outlook-crm-integration.md) remain unchanged.

## Delivered behavior

Sam can work from Home, schedule a callback, convert one inquiry, reuse a contact and record a given quote. A manual email log or a given quote records what staff did elsewhere. Nothing is sent. Closed and Completed are visible as seeded history. This phase adds no acceptance, billing, posting, completion action, provider integration, reporting or deployment.

Paths in the tables are relative to [the Laravel project](../../app/). Frontend filenames below are under `resources/js/`.

| Tracker | Delivered | Main implementation |
| --- | --- | --- |
| 05.1, 05.2 | Shared lead and deal header, Info, related work, grouped and filterable Timeline with sources, actor, occurrence and recording times | `WorkspaceController`, `Pages/Leads/Show.jsx`, `Components/Timeline.jsx`, `History` |
| 05.3, 05.4 | Local note, call and email panels. Schedule, reschedule, reassign, cancel and complete. Park pauses work. Restore selects calls and asks for new times. | `ActivityController`, `ActivityRequest`, `ActivityWriter`, `NextAction`, `LeadController`, `Components/ActivityPanel.jsx` and `LeadForm.jsx` |
| 05.5, 05.6, 05.7 | Cold calls, follow-ups, tasks, overdue and Home use shared filters. A completed attempt can point to one replacement. | `ActivityQueue`, `ActivityQueueController`, `Pages/Home.jsx`, `Pages/Activities.jsx`, `Components/Layout.jsx` |
| 06.1, 06.2, 06.3 | Read-only conversion preview, deliberate contact choice, one deal per inquiry, version checks and preserved history. Converted Leads links to the new records. | `ConversionController`, `ActionReceipt`, `LeadQuery`, `Components/Convert.jsx`, `Pages/Leads/Index.jsx` |
| 06.4 | Search contacts, edit a verified profile separately, start a new inquiry and filter activity by job. Open the job first to log work. | `ContactController`, `Pages/Contacts.jsx`, `Pages/Related.jsx`, `Components/EditContact.jsx` |
| 06.5, 06.6, 06.7 | List and four-column Kanban with shared filters, keyboard and drag actions. Counts and quoted values cover all matches. Drafts stay separate. | `DealController`, `DealStages`, `Pages/Deals.jsx`, `Components/MoveDeal.jsx` |
| 07.1, 07.2, 07.3, 07.4 | Pay in full, optional deposit, installments, editable date-only rows, live difference and exact-cent server checks | `QuoteRequest`, `QuoteTerms`, `Pages/Quotes/Edit.jsx` and `terms.js` |
| 07.5, 07.6, 07.7 | One editable draft, given revisions, current version, comparison, job and contact lists, printable customer copy without staff notes or broker | `QuoteController`, `QuoteWorkflow`, `Pages/Quotes/{Index,Show}.jsx`, `Components/QuoteVersions.jsx`, `resources/views/quotes/preview.blade.php` |

### Routes and access

`routes/web.php` loads `routes/activities.php`, `routes/deals.php` and `routes/quotes.php` inside the active demo staff group. All sales writes require session authentication, CSRF and the current generation. Phase 2 forms include a UUID retry key and the applicable record version or revision. See the workspace [API reference](../../../stage-bloom-forge/docs/API_DOCS.md) under Leviosa Boost CRM for payloads, response examples and errors.

| Area | Read | Write |
| --- | --- | --- |
| Home and records | `GET /`, `/leads?view=converted`, `/leads/{lead}`, `/deals/{deal}` | Existing intake, edit, assignment, park and restore routes now share task state. |
| Activities | `GET /calls`, `/tasks` | `POST /leads/{lead}/interactions`, `/leads/{lead}/tasks`, `/leads/{lead}/tasks/{task}/{action}` with reschedule, reassign, cancel or complete |
| Contacts and deals | `GET /contacts`, `/contacts/{contact}`, `/leads/{lead}/conversion`, `/deals` | `PATCH /contacts/{contact}`, `POST /leads/{lead}/convert`, `POST /deals/{deal}/move` |
| Quotes | `GET /quotes`, `/deals/{deal}/quote`, `/quotes/{quote}`, `/quotes/{quote}/preview` | `POST /deals/{deal}/quotes`, `PATCH /quotes/{quote}`, `POST /quotes/{quote}/give` |

### Migration and samples

[2026_12_28_213633_add_sales_workflow.php](../../app/database/migrations/2026_12_28_213633_add_sales_workflow.php) adds profile ownership, company and revision fields, event action and source references, and six tables. Models and factories for tasks, interactions, deals, quotes and rows live in `app/Models` and `database/factories`. `action_receipts` stores successful operations. SQLite uses immediate write transactions and a five-second busy timeout to serialize conflicting local submissions.

`NextAction::migrateEntries()` imports each populated reminder using the inquiry and original creation event as a stable key. Existing undated reminders use 5 PM on the intake day. Parked reminders become paused. The lead columns mirror the earliest open task ordered by due instant then ID. The intake form creates a general task. Use Schedule to create a timed call.

`app/Support/DemoDataset.php` and `SalesFixtures.php` restore four contacts, 24 inquiries, 14 tasks, three deals, three given quotes, six proposed rows and 37 events. Dates below use New York time.

| Walkthrough | Reset state |
| --- | --- |
| Maya | Aharon, Inquiry removal. $300 given December 8, 2026, due December 9. Closed December 9, Completed December 15. No Getzy inquiry at reset. |
| Eli | Nissi, Quick credit repair. $1,000 given January 1, 2027, Closed January 2. $250 due January 2, January 10, February 10 and March 10. |
| Jo | Direct, Maxed-out credit card relief. $600 given January 12 at 10 AM, due January 22. Pending. Callback scheduled at 10:15 AM for Sam on January 15 at 10 AM. |
| Rae | Chaim Herman, Card stacking and business lines of credit. Unconverted January 14 inquiry with no call. |

Sample terms represent proposed payments only. There is no invoice or receipt ledger. The walkthrough keys keep named examples separate from background inquiries.

### Sample screens

[Home](screens/phase2-home.png) · [Follow-ups](screens/phase2-calls.png) · [Phone call form](screens/phase2-mobile-log.png) · [Contact](screens/phase2-contact.png) · [Deals board](screens/phase2-board.png) · [Deal record](screens/phase2-deal.png) · [Quote revision](screens/phase2-terms.png)

## Run locally

Use PHP 8.4.1+ with SQLite, Composer 2 and Node 22.12+ with npm. For a fresh checkout run these commands from `custom-crm`.

```sh
cd app
composer install
cp -n .env.example .env
php artisan key:generate
touch database/leviosa-demo.sqlite
php artisan migrate --seed
npm ci
npm run build
```

The current Phase 1 workspace already had its key, dependencies, server and database. The in-place upgrade used `php artisan migrate --seed --no-interaction` and `npm run build` in `app/`. Use `DB_DATABASE=database/leviosa-demo.sqlite` and leave `DB_URL` unset. Keep the original app key.

For first sign-in set each password privately. Skip password setup for accounts you already configured. Only start the server if it is stopped.

```sh
php artisan demo:password sam
php artisan demo:password alex
php artisan serve --host=127.0.0.1 --port=8031 --tries=1 --no-reload
```

Open [the local CRM](http://127.0.0.1:8031/login). Use `sam@example.test` as employee or `alex@example.test` as admin. The setup prompts use hidden input. Both staff can manage sales. Only Alex manages directories and the UI reset.

**Reset discards both staff members’ rehearsal changes and private views.** Run `php artisan demo:reset --target=leviosa-demo` or use Alex’s **Account → Setup → Reset demo data** and enter `RESET`. Passwords survive. Reload all tabs after the generation changes. Review `DEMO_NOW` and `DEMO_TIMEZONE` in the local environment before reproducing date-sensitive examples.

## Verification

Phase 1 baseline passed 56 Laravel tests with 930 assertions, six browser scenarios and the build. No pre-existing failure blocked this phase. On a disposable Phase 1 SQLite copy, two migration and seed runs produced identical linked rows. All 24 original inquiries kept IDs, keys, owner, referral, creator, version and stage. Thirteen reminders were imported exactly once. A rollback and reapply rehearsal revealed an extra Jo task. The corrected migration passed the repeat check before the local upgrade. Reset and failure tests ran only against isolated databases.

Run from `app/` with the Vite dev server stopped. The tests use in-memory SQLite or temporary files, locally generated test passwords and loopback PHP servers. No persistent passwords were set during verification.

```sh
php artisan config:clear
composer validate --no-check-publish
vendor/bin/pint --dirty --format agent
vendor/bin/pint --format agent
vendor/bin/pint --test --format agent
../../stage-bloom-forge/node_modules/.bin/prettier --check --single-quote --tab-width 4 --print-width 110 resources/js/app.jsx resources/js/Components/*.jsx resources/js/Pages/*.jsx resources/js/Pages/{Leads,Quotes}/*.jsx resources/js/Pages/Quotes/terms.js tests/Browser/*.js
php artisan test --compact
npm run build
CRM_SHOTS=/private/tmp/leviosa-shots npm run test:browser
php artisan migrate:status --no-interaction
php artisan route:list --except-vendor
```

Composer, Pint, the workspace Prettier check and Vite passed. **94 PHP tests passed with 1,989 assertions. All 14 Playwright scenarios passed.** All five migrations ran, and route inspection returned 42 application routes. The running local sign-in page returned the newly built JavaScript. The optional screenshot directory and workspace Prettier binary are local conveniences. Use `npm run test:browser` to run without screenshots. The browser check used Chromium at desktop and 390 × 844 viewport sizes. Physical phones and other browser engines remain unverified.

| Acceptance | Status | Evidence |
| --- | --- | --- |
| 05.A | Pass | `ActivitiesTest` forces a replacement failure, then retries and replays. The original stays open until success. One replacement is due January 16 at 10 AM. Today loses one row and the $600 Pending deal stays intact. |
| 05.B | Pass | `tests/Browser/activities.js` reloads Jo’s record, compares Calls, Info and Timeline, checks the interaction link and return focus. `ActivitiesTest` separates Sam as recorder from Alex as participant and checks both timestamps. |
| 05.C | Pass | `phase-two.spec.js` creates a Getzy referral as Sam, assigns Alex a 4:30 PM callback, switches users and finds it through Today’s Calls. `ActivityQueueTest` compares filters and counts. |
| 06.A | Pass | `DealConversionTest` covers rollback, retry, stable counts and open work. The independent-servers browser test submits the same inquiry as Sam and Alex. Both reach the same URL with one new contact, one deal and one open task. |
| 06.B | Pass | `tests/Browser/deals.js` creates Maya’s Getzy job, keeps four contacts, gives $1,200 due January 22 and reloads. One Pending event appears. The older $300 Completed Aharon job excludes the new note. `SalesWorkflowTest` checks the absence of invoices. |
| 06.C | Pass | `deals.js` cancels a drag to Closed, checks the column and restored focus, then opens and cancels the Pending workflow by keyboard. `DealBoardTest` checks totals across pages and rejects invalid moves. |
| 07.A | Pass | `tests/Browser/quotes.js` saves $250 down plus three $250 rows. Reducing the last to $200 shows $50 remaining and disables save. `QuoteWorkflowTest` rejects invalid stored terms at give time. |
| 07.B | Pass | `quotes.js` verifies $333.33, $333.33 and $333.34. Cancel preserves manual edits. Confirming one payment leaves one row. Extra cents, duplicate deposits and invalid order fail on the server. |
| 07.C | Pass | `QuoteWorkflowTest` checks one first Pending event, rollback, stale drafts, retry and superseded IDs. A replacement draft keeps $600 on Jo’s board until given, then displays $1,000. A 49-row preview with a 120-character service name rendered across multiple PDF pages without horizontal overflow. |

`SalesWorkflowTest` also checks two resets, stale generations, chosen calls on restore, task ordering and protected stages. `LocalTimeTest` and `ActivitiesTest` check missing and ambiguous local times. The browser run caught and verified fixes for conversion submission, error focus and duplicate note rendering.

## Open decisions

All items remain provisional. See the [decision log](decisions.md) for the review tasks.

| Owner question | Current user impact | Smallest likely change |
| --- | --- | --- |
| How often do we retry a missed call and where should it appear? | No answer requires a later callback or a reason to stop. Same-day calls stay in Today until midnight. | Adjust `ActivityRequest`, `ActivityPanel` and `ActivityQueue`. |
| How should undated and parked work return? | New tasks default to 5 PM or an hour from now after cutoff. Restore keeps chosen calls and cancels remaining paused activities. | Change `NextAction` and the restore form and handler. |
| When does conversion happen and what identifies an existing contact? | Convert before quoting. A linked ID, full name, phone or email can suggest a person. Staff must choose and verify profile edits separately. | Change `ConversionController` candidates and `Convert.jsx`. |
| Is there one service per deal and how are quotes given? | One service is required. Staff record phone, email, in person or other. No document or message goes out. | Adjust channel options in `QuoteRequest` and the dialog. Multiple services would require a change to terms and storage. |
| Which payment dates are acceptable? | First due date defaults to seven days away. Editable monthly dates must increase. One optional deposit and up to 120 total rows. | Update `terms.js` and `QuoteTerms` together. |

## Next handoff

The local walkthrough is ready. Owner decisions about acceptance evidence, invoices and declined quotes remain open. No Phase 3 actions were started.

- Reuse `App\Support\ActionReceipt::run(Request $request, string $operation, Closure $work): array` under `CurrentGeneration`. Keep the UUID on retries and compare the payload fingerprint. Write the result, history and business change in the same transaction. Lock the inquiry, then its deal, then the quote.
- `leads.stage` is authoritative. `deals.lead_id` is unique. Extend `App\Support\DealStages::assertCanRequest` alongside `assertCanQuote` and `markPending`. Keep drag, the keyboard Move button and the record on the same handler. Retain `DealBoardTest` and the focus checks in `deals.js`.
- Under those locks use `App\Support\QuoteWorkflow::currentGiven(Deal $deal, int $expectedId): Quote`. Read `deals.current_quote_id` and verify the exact given ID the operator reviewed. `quotes.version` is unique per deal. `revision` protects the single draft. Given rows are immutable. `App\Support\QuoteTerms::recheck(Quote $quote)` validates `amount_cents`, `payment_type` and the ordered `quote_rows` with one-based `position`, `kind`, `amount_cents` and `due_date`. Keep `QuoteWorkflowTest` for stale IDs.
- Continue using `App\Support\ActivityWriter::execute`, `ActivityQueue::forUser`, `NextAction::sync` and `History::record` with the original inquiry, signed-in actor, event source and shared action ID. Preserve follow-up tasks after a job completes. Retain `ActivityQueueTest`, `ActivitiesTest` and `SalesWorkflowTest` as regression coverage.
