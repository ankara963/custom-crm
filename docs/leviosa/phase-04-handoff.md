# Leviosa Boost CRM · Phase 4 handoff

**Original Phase 4 rehearsal. Owner review pending.** The earlier build from December 29, 2026 at 06:19:37 Manila time uses `app-B9BqtC24.js` and `Reports-BL7Hux2q.js`. The rehearsal clock is January 15, 2027 in New York. This document records engineering evidence against the [Phase 4 brief](../../development-phases/phase-04/instruction.md). There is no production release, live provider, import, push, meeting or owner acceptance.

## QA update

The [QA instructions](../../fixes.md) were applied locally. This update supersedes the earlier rehearsal below. Use the [current runbook](demo.md) and [API reference](../../../stage-bloom-forge/docs/API_DOCS.md). No new dependencies or migrations are needed. The existing local data and Outlook mailbox were left intact.

### N01 · Navigation

The logo returns to Home. Leads contains Contacts and Brokers. Deals contains All quotes. Calls contains My tasks. Both staff roles retain Invoices. Alex also sees Reports and Outlook, including when disconnected. Setup stays in the account menu. The expanded, compact and mobile navigation share the same list. [Admin Home](screens/qa-home.png) · [Mobile drawer](screens/qa-mobile-nav.png)

### F01–F13 · Implemented changes

| Fix | Result | Evidence |
| --- | --- | --- |
| F01 | Calls, tasks, lead lists, record headers, simulations and CRM-prefilled Outlook use current destinations. Removed channels stay empty. Changes to an open composer or a newly linked draft block an outdated send. Intake details remain visible as history. | [Call history](screens/outreach-history.png) |
| F02 | Older receipts are allocated by received date and ID against the oldest installments. January 12 shows $500 paid, $500 outstanding and $0 overdue even when January 14 was posted first. Changed splits are logged. | [January 12 cash](screens/qa-cutoff.png) · [January 15 ledger](screens/qa-backdated.png) · [Printed sample](screens/qa-printed.png) |
| F03 | A second ordinary submission with matching invoice, day, amount and normalized reference shows the original receipt and recorder. The $50 example leaves $400 cash and a $600 balance. | [Second tab](screens/qa-duplicate-payment.png) |
| F04 | Default Home and Reports show $1,800 booked, $350 collected and $1,450 outstanding after the $800 fifth sale. Explicit Walkthrough keeps $1,000, $350 and $650. Filter and paging context survives drill-down. | [Scripted rehearsal](screens/qa-walkthrough.png) |
| F05 | All deals, Work in progress and Needs review distinguish completed jobs and pending work without a next action. The board links to open leads. Keyboard and drag actions respect the same evidence rules. Stopping calls does not close a deal. | [Deals](screens/deal-board.png) |
| F06 | Current workload follows the converted deal’s service. The intake shows Original interest. Accepted revenue retains frozen service and broker. | [Current pipeline](screens/qa-pipeline.png) |
| F07 | Search finds jobs and quote versions, displays identifying context and returns to the original filtered list. | [Search](screens/global-sales-search.png) |
| F08 | New inquiry identifies the returning customer. Conversion rechecks matches, preselects linked reuse and summarizes the job before saving. | [Conversion](screens/qa-repeat.png) |
| F09 | Intake distinguishes a general reminder from a scheduled call with assignee, future local time, clock-change validation and one follow-up. | [Timed call](screens/qa-call-intake.png) |
| F10 | Related links the source, contact, versions, invoice, permitted files, activities and other work. Contacts list jobs separately from unconverted inquiries. The broker directory explains Open leads. | [Related](screens/qa-related.png) |
| F11 | Accepted quotes link to their invoices. Awaiting decisions, editable drafts and read-only versions are distinct. | [Quote filters](screens/quote-states.png) |
| F12 | Restore lists each paused item, assignee, due time, planned result and cancellation count before confirming. History distinguishes the performer, recorder and next assignee. | [Mobile review](screens/restore-review.png) |
| F13 | Logging past email, simulating mail and composing in Outlook are distinct. Setup holds configuration help. Real and rehearsal dates are explicit. Gateway fakes cover acceptance, rejection, timeout, retry and disconnection. | [Disconnected Outlook](screens/qa-outlook.png) |

### Verification and data handling

The final production asset build, Composer validation, Pint and Prettier passed. Pest passed **268 tests with 6,951 assertions**, including **31 reporting tests with 2,719 assertions**. Playwright passed **48 of 48** browser checks. Two additional native 200% Chrome journeys passed with pointer and keyboard input. Layout checks covered desktop through 390 pixels. The printed January 15 sample matched the on-screen $650 paid, $350 balance and $0 overdue. All eight existing migrations were already applied.

The QA runs use in-memory or temporary SQLite databases, disposable logins and mock Outlook responses. No live calls, delivery, production file intake or owner acceptance were tested. Older unlinked Outlook drafts remain standalone. Do not assume a message was delivered because the provider accepted it.

The read-only `php artisan invoices:reconcile --no-interaction` check found no differences in the configured local workspace. No repair was run. In another installation review the dry run first. A repair requires one invoice ID, an active admin ID and confirmation. It records the old and new splits without modifying receipt amounts or issued terms.

### Open decisions

The [owner questions in section 7](../../fixes.md) remain unanswered. No override, refund, reversal or new backdating policy was added. A decline, postponement or stop request has no new loss or reopening transition. Returning customers still start with a new inquiry. General tasks remain non-resumable. Deadlines still use the business-day boundary. Call credit, broader staff permissions, automatic Outlook history, multiple services and fulfillment rules require owner decisions. Record answers in the [decision log](decisions.md).

### Changed files

The following paths are relative to `custom-crm/app`. Navigation also updates the browser walkthrough. `README.md`, the runbook, this handoff, `docs/leviosa/workflow.md` and the workspace API reference describe the changes.

- `app/Console/Commands` — `ReconcileInvoices.php`
- `app/Http/Controllers` — `ActivityQueueController.php`, `DealController.php`, `LeadController.php`, `LeadListController.php`, `OutlookController.php`, `QuoteController.php`, `SearchController.php`, `WorkspaceController.php`
- `app/Http/Middleware` — `HandleInertiaRequests.php`
- `app/Http/Requests` — `LeadRequest.php`, `OutlookRequest.php`, `PreviewRequest.php`
- `app/Models` — `Invoice.php`
- `app/Support` — `ActivityQueue.php`, `ActivityWriter.php`, `CommunicationPreview.php`, `DealStages.php`, `InvoiceLedger.php`, `InvoiceSummary.php`, `LeadQuery.php`, `OutlookActions.php`, `OutlookGateway.php`, `Outreach.php`, `QuoteView.php`, `RecordReturn.php`, `ReportFilters.php`, `ReportQuery.php`
- `resources/js/Components` — `ActivityPanel.jsx`, `BillingActions.jsx`, `Common.jsx`, `CommunicationPreviews.jsx`, `Convert.jsx`, `GlobalSearch.jsx`, `Layout.jsx`, `LeadForm.jsx`, `MoveDeal.jsx`, `OutlookComposer.jsx`, `OutlookMail.jsx`, `QuoteVersions.jsx`, `ReportTable.jsx`, `SalesFilters.jsx`, `Timeline.jsx`
- `resources/js/Pages` — `Activities.jsx`, `Brokers.jsx`, `Deals.jsx`, `Outlook.jsx`, `Related.jsx`, `Reports.jsx`, `Setup.jsx`
- `resources/js/Pages/Leads` — `Index.jsx`, `Show.jsx`
- `resources/js/Pages/Invoices` — `Index.jsx`, `Show.jsx`
- `resources/js/Pages/Quotes` — `Index.jsx`, `Show.jsx`
- `resources/views/invoices` — `pdf.blade.php`
- `tests/Feature` — `ActivitiesTest.php`, `ActivityQueueTest.php`, `BillingWorkflowTest.php`, `InvoiceLedgerTest.php`, `InvoicePdfTest.php`, `LeadIntakeTest.php`, `OutlookTest.php`, `OutreachTest.php`, `ReportQueryTest.php`, `SalesReviewTest.php`, `SalesWorkflowTest.php`, `WorkspaceTest.php`
- `tests/Browser` — `deals.js`, `journey.spec.js`, `layouts.spec.js`, `list-flow.js`, `matches.js`, `outlook.spec.js`, `outreach.spec.js`, `payments.spec.js`, `phase-one.spec.js`, `phase-two.spec.js`, `previews.js`, `reports.spec.js`, `sales-review.spec.js`

## 1. Delivered behavior

Paths below are relative to `custom-crm/app` unless stated otherwise. [API reference](../../../stage-bloom-forge/docs/API_DOCS.md) · [Presenter runbook](demo.md) · [Decision log](decisions.md) · [Next scope draft](next-scope.md).

| Tracker | Where to look | Result |
| --- | --- | --- |
| 11.1–11.3 | `app/Support/ReportFilters.php`, `ReportQuery.php`, `GET /reports?view=pipeline` and `?view=entries` | Today, Monday through today, month to date and custom dates. Current pipeline counts active requests once and shows parked work separately. Historical entries count actual transitions, including creation. |
| 11.4–11.5 | `GET /reports` or `?view=broker`, `?view=service` and `?view=collections` | Won jobs, first-close value, cash, outstanding, overdue and completion. Sales use frozen attribution. Collections group customers by contact ID. Select a nonzero figure for its records. Missing evidence shows Unavailable. |
| 11.6–11.7 | `routes/web.php`, `ReportController.php`, `WorkspaceController.php`, `HandleInertiaRequests.php`, `Pages/Home.jsx`, `Pages/Reports.jsx`, `Components/{Layout,ReportTable,ModuleToolbar,Common}.jsx` and `Pages/Invoices/Show.jsx` | The existing active Alex admin gate protects both report routes and read service. Alex’s Home shows all records by default. Select `/?scope=walkthrough` for just the four sample customers. Sam retains the operational queues. Detail URLs carry view, scope, period, filters, metric and optional group. Receipt links target the specific payment on the current invoice. Totals precede pagination. |
| 12.1–12.7 | `tests/Feature/ReportQueryTest.php`, `tests/Browser/{journey,layouts,reports}.spec.js`, `fixtures.js`, `files.js` | Isolated walkthrough, retries, stale data, simulated actions, role tests, financial reconciliation, accessibility and responsive checks. A second human operator remains outstanding. |
| 13.1–13.7 | `docs/leviosa/demo.md` and `decisions.md` in the project | Thirty-minute prompt sheet, expected checkpoints and blank observation rows. No owner attempts recorded. |
| 14.1–14.7 | `docs/leviosa/next-scope.md` and `decisions.md` | Draft work categories, provider and migration questions, acceptance template, open items and proposed follow-up agenda. Decisions and scheduling require actual feedback. |

No migration or new dependency was necessary. The eight existing migrations remain applied. There is no reporting ledger, spreadsheet export, report designer or external analytics connection. The setup and verification notes in `app/README.md` and the workspace API reference have been updated. The supplied phase instructions are unchanged.

### Record mapping

| Contribution | Authoritative records and boundaries |
| --- | --- |
| Visibility | `ActiveStaff` and the `admin` gate from `AppServiceProvider` guard `/reports`. `ReportQuery::run` also checks the viewer. Eloquent’s `DemoRecord` scope restricts records to `is_demo`. Summary and details use the same contributing rows. Lead-only saved views grant no report access. No document previews, notes or file bytes are in report rows. |
| Person and inquiry | `contacts.id` identifies a person. `leads.id` identifies an inquiry. `leads.walkthrough_key` is maya, eli, jo or rae for the example group. Repeat links inherit it from the contact. `scope=all` includes the 20 background examples. `leads.stage` and `parked_at` describe current workload. Workload groups use the current deal service or the original interest before conversion, together with current `source` and `broker_id`. |
| Stage activity | `lead_events.lead_id`, `type`, `occurred_at` and `id`. Count created, pending, closed and completed once per inquiry per type in range. Ignore conversion, revisions, task and communication events. The same inquiry can enter multiple stages. |
| Job and booking | `deals.lead_id` links one job. Count `deals.id` once by `closed_at` and sum `accepted_total_cents`. Keep `accepted_quote_id`, `close_cause`, `accepted_service_id`, `accepted_service_name`, `accepted_source`, `accepted_broker_id` and `accepted_broker_name`. Distinct jobs can have identical prices. Direct and Unknown are separate. Ownership and broker activity status do not reassign a sale. |
| Cash | Sum `receipts.amount_cents` once per `receipts.id` dated by `received_on`. Link `invoice_id` to `invoices.id` and then `deal_id` to the frozen attribution. Split allocations never multiply cash. `action_receipts` only protects retries. |
| Balances | `InvoiceSummary::forInvoice` ignores invoices issued after the cutoff, applies eligible receipts in date and ID order to the oldest installments and compares the results with the stored allocations. Overdue excludes installments due on the cutoff itself. The start date does not change either balance. The detail page names the cutoff and its links explicitly open the current ledger. |
| Completion and activities | Count the inquiry linked to `deals.completed_at` once, regardless of payment status. `completed_by` and `completion_note` stay on the job. `tasks.lead_id`, `assignee_id`, `state` and `due_at` determine callbacks. `interactions.origin` distinguishes manual, simulated and unknown history. |
| Time and units | `BusinessClock` provides local time. `ReportFilters` converts the start midnight and midnight after the last selected day separately to UTC. The lower bound is inclusive and upper bound exclusive. Invoice dates, due dates and receipt dates stay calendar dates. Money is stored and aggregated as integer USD cents. |

### Sample screens

[Alex’s Home](screens/phase4-home.png) · [Current pipeline](screens/phase4-pipeline.png) · [Stage entries](screens/phase4-entries.png) · [Collections](screens/phase4-collections.png) · [Mobile report](screens/phase4-mobile-broker.png) · [Finished board](screens/phase4-board.png) · [Reconciled January sales](screens/phase4-walkthrough.png) · [Getzy detail](screens/phase4-getzy.png) · [Native 200% zoom](screens/phase4-zoom.png)

All evidence is from disposable fictional accounts. The reports for January use the four example people, while the stage entries screenshot demonstrates All demo data.

## 2. Run locally

Use the [runbook](demo.md) for the sign-in switch, preparation, fallback routes, recovery commands and expected totals. Requirements are PHP 8.4.1+ with SQLite, Composer, Node 22.12+ with npm and either Playwright Chromium or Google Chrome. For the optional native zoom run use Google Chrome.

From `custom-crm` on a **fresh checkout only**

```sh
cd app
composer install
cp -n .env.example .env
php artisan key:generate
touch database/leviosa-demo.sqlite
php artisan migrate --seed --no-interaction
npm ci
npm run build
```

On the existing Phase 3 installation only the build is needed. Keep the key and database. If no compatible browser is present, use `npx playwright install chromium`. For new passwords and local startup use

```sh
php artisan demo:password sam
php artisan demo:password alex
php artisan serve --host=127.0.0.1 --port=8031 --tries=1 --no-reload
```

The password commands take private input. Skip them when the passwords are already set. Open [Sign in](http://127.0.0.1:8031/login) with Sam (`sam@example.test`) for daily work or Alex (`alex@example.test`) for [Reports](http://127.0.0.1:8031/reports) and Setup. To switch, use **Account → Sign out**. Choose **Setup → Reset demo data** as Alex and enter `RESET`, or run `php artisan demo:reset --target=leviosa-demo`. Reset discards both users’ demo edits and personal views. Tests reset disposable copies. The persistent local database was left intact.

## 3. Original Phase 4 verification

**Baseline** before the changes passed 129 Pest tests with 2,834 assertions and 22 Playwright scenarios. No pre-existing suite failures. The separate reporting group runs on fresh in-memory data. Every browser scenario runs against its own temporary SQLite file, local server and throwaway accounts. Stop Vite before the checks. Commands run from `custom-crm/app`

```sh
php artisan config:clear --no-interaction
php artisan migrate:status --no-interaction
php artisan route:list --except-vendor --no-interaction
composer validate --no-check-publish
vendor/bin/pint --dirty --format agent
vendor/bin/pint --format agent
../../stage-bloom-forge/node_modules/.bin/prettier --check --single-quote --tab-width 4 --print-width 110 resources/js/app.jsx resources/js/Components/*.jsx resources/js/Pages/*.jsx resources/js/Pages/{Leads,Quotes,Invoices}/*.jsx resources/js/Pages/Quotes/terms.js resources/js/render-invoice.mjs tests/Browser/*.js
php artisan test --compact --group=reports
php artisan test --compact
npm run build
CRM_SHOTS=/private/tmp/leviosa4-final npm run test:browser
CRM_SHOTS=/private/tmp/leviosa4-native-zoom CRM_NATIVE_ZOOM=1 npm run test:browser -- journey.spec.js --output=/private/tmp/leviosa4-zoom-results
```

- Composer, Pint, Prettier and the compiled build passed. All eight migrations were applied and 58 app routes registered. The local login page served the matching build. An unsigned report visit redirected to login.
- Reporting passed **23 tests and 2,285 assertions**, included in **152 PHP tests and 5,119 assertions** overall. Final Playwright result **31 of 31 passed**. Both additional native 200% zoom rehearsals passed. The requested 1440 × 960 viewport rendered as 720 × 480 CSS pixels at double density in disposable Chrome profiles. No desktop preferences were changed.
- Using macOS PDFKit, checked the generated sample totals and the long schedule. The 60 rows of $10 split across pages 1–15, 16–39 and 40–60 with repeated headings, SAMPLE labels and a readable 120-character service name. No private notes or payment links were included.

### Rehearsal evidence

This was an automated engineering run. No owner participated. Starting from a reset, January bookings moved from $1,000 to $2,200 when the second Maya inquiry was signed. Cash stayed $350 until Eli’s payment raised it to $500. The open balance moved from $650 to $1,850 to $1,700. Overdue fell from $150 to $0. Completing Eli preserved $500 due. Rescheduling Jo changed the callback queue without changing financial totals. Maya’s two jobs and Rae’s unconverted inquiry explain the final five inquiries across four people and four deals.

| Check | Status | Evidence or outstanding evidence |
| --- | --- | --- |
| 11.A | Pass | `ReportQueryTest`, “reconciles each January total” and “every nonzero baseline row”. One won job, $1,000 booked, $350 cash, $650 outstanding, $150 overdue and zero January completions. The December job is outside the period. Each nonzero baseline group and grand total opens exactly the expected IDs. |
| 11.B | Pass | `journey.spec.js` and the three checkpoints in `ReportQueryTest`. Getzy’s $1,200 opens only Maya’s new job. His cash is $0. January cash opens Eli’s three receipts. The four current-stage counts are 1, 1, 1 and 2. |
| 11.C | Pass | “Keeps a January booking and cutoff intact” verifies a January sale paid and completed in February. “Last local minute” verifies both sides of midnight. Other cases cover equal prices, one $400 receipt split $250 and $150, reassignment, inactive broker, Direct versus Unknown, parked work, empty and unavailable results. |
| 12.A | Pass | `journey.spec.js` verifies signature first from reset and prints Maya and Eli. `layouts.spec.js` resets, pays Jo $600 before signature, confirms one invoice, $0 due, Closed, and $600 booked and collected. `phase-three.spec.js` and `BillingWorkflowTest` cover competing staff, stale terms, retry, rollback after invoice or allocation failure and lost responses. |
| 12.B | Pass | Pointer and keyboard walkthroughs with actual zoom, responsive tests across 1440, 1280, 768, 720 and 390 CSS pixels, and keyboard Move instead of drag. `reports.spec.js` exercises direct URLs, navigation, new tab, stale requests, empty results, corrected dates, retry and two resets with an old payment form. |
| 12.C | Awaiting owner | No known technical blocker after the final checks. An independent colleague must sign in, find today’s queue and reset the demo using only the runbook. Record actions, hints and restored figures in the independent check. |
| 13.A | Awaiting owner | Record the participant’s first click, confusion, assistance and outcome for each task in O01–O09. |
| 13.B | Awaiting owner | Capture the owner’s explanation of recording versus charging and simulation versus delivery. Test isolation alone cannot demonstrate understanding. |
| 13.C | Pass | The decision log covers conversion, attribution, receipts, completion and reporting. Decisions remain open for the owner. |
| 14.A | Awaiting owner | No confirmed Launch items. For each future approval record owner, dependency, acceptance example and verification evidence in the draft. |
| 14.B | Awaiting owner | The engineering regression suite passed. No owner-authorized rule change exists to trace or retest. Each future change needs a decision ID, affected screens, report impact and repeat evidence. |
| 14.C | Pass | The scope draft separates core fixes, integrations, migration, operational readiness and optional work. Pricing and launch timing remain unknown. |

### Problems found and corrected

- `/calls?view=cold&staff=2` could push actions offscreen with a long service. `Pages/Activities.jsx` now wraps the text. [Corrected phone layout](screens/phase4-calls-view-cold-staff-2-390.png).
- `/leads?view=converted` overflowed at 1280 px. The visually hidden header stays inside its column in `Pages/Leads/Index.jsx`. The global search hint leaves room for its keyboard shortcut in `Components/GlobalSearch.jsx`. [Corrected list](screens/phase4-leads-view-converted-1280.png).
- The first full Phase 4 run caught intermittent keyboard focus loss after an overpayment in `/deals`. `Components/BillingActions.jsx` waits for the enabled invalid control to render. `npm run test:browser -- layouts.spec.js -g 'Keyboard Move' --repeat-each=3 --output=/private/tmp/leviosa4-focus` passed six consecutive checks. [Error and focus](screens/phase4-payment-error-2.png).
- `SampleFileTest` and `files.js` rechecked Alex-only samples by copied link, search, role switch, Back and category changes. `CommunicationPreviewTest` and `previews.js` rechecked failed replacements, cancellation, drafts and no delivery. Existing generation checks rejected old forms, cached URLs and interrupted commands.

## 4. Open decisions

| Current choice and impact | Owner question | Smallest likely change |
| --- | --- | --- |
| The first signature or positive receipt books the agreed price once. Cash follows receipt dates. | Does a broker’s monthly sales number mean accepted price, money received or both? | Adjust the primary column and wording. Keep both facts for reconciliation. |
| Home and Reports start with all authorized records. Alex alone sees management figures. | Who else needs totals and underlying records? | Change the shared permission only after the owner confirms access, then repeat role and drill-down checks. |
| Current stages exclude parked work and count repeat inquiries separately. Completion can leave a balance. | Which stages and historical dates match daily work? Who owns collections? | Adjust stage labels, queue defaults or completion prerequisites with new cutoff tests. |
| Integrations, real documents, client records, migration, pricing and scheduling remain unapproved. | Which functions or historical records are essential on day one? | Capture evidence and scope the smallest confirmed workflow before selection or estimates. |

## 5. Next handoff

The independent operator check and owner session are separate from this rehearsal. Use [the blank log](decisions.md#owner-observations), retain actual words and record the first hesitation. Classify observations only after feedback. Use the [draft acceptance template](next-scope.md#launch-acceptance-record) for confirmed requests and the [proposed follow-up](next-scope.md#proposed-second-walkthrough) if the owner schedules it. No owner was contacted and no meeting was arranged.

Preserve `ReportQuery` and `InvoiceSummary` as the source of rollups and balances. Reuse `BillingWorkflow`, `ActionReceipt`, `ActivityWriter`, `CommunicationPreview`, sample authorization, `DemoDataset` and the reset tests. Never derive sales from receipt counts, stage counts from conversion or cash from joined installment rows. No separate editable tracker was present. Open tracker IDs and reasons are in the [Notes table](decisions.md#open-tracker-items). This ends the four requested phases.
