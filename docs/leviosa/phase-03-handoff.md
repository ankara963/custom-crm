# Leviosa Boost CRM · Phase 3 handoff

**Ready for a local rehearsal.** All nine [Phase 3 acceptance cases](../../development-phases/phase-03/instruction.md) passed. Everything here uses fictional data. The app records staff confirmations and sample receipts. No live signing, charging, uploading, calling, recording or email delivery is connected. No push or deployment was made.

## 1. Delivered behavior

All code paths below are relative to `custom-crm/app`. See the [walkthrough](workflow.md) and [canonical API reference](../../../stage-bloom-forge/docs/API_DOCS.md) for the request examples, access rules and failure responses.

| Tracker | What to try | Routes and implementation |
| --- | --- | --- |
| 08.1, 08.2, 08.3 | Accept a given quote from the quote, job, keyboard Move menu or board drop. Review terms, record the agreement or first receipt, and open the single invoice. A changed quote requires review. Retrying a lost response recovers the original result. | `GET /deals/{deal}/billing`, `POST /deals/{deal}/signature` and `POST /deals/{deal}/receipts`. See `routes/billing.php`, `app/Http/Requests/BillingRequest.php`, `app/Support/BillingWorkflow.php`, `ActionReceipt.php`, `DealStages.php` and `resources/js/Components/BillingActions.jsx` and `MoveDeal.jsx`. |
| 08.4, 08.5, 08.6, 08.7 | Search by invoice number, filter by customer, payment state and overdue, and expand allocation evidence under each receipt. A rejected overpayment shows the current maximum. Printing is independent of saving a payment. | `GET /invoices`, `GET /invoices/{invoice}` and `GET /search`. See `routes/web.php`, `app/Http/Controllers/InvoiceController.php`, `app/Support/InvoiceLedger.php`, `InvoiceSummary.php`, `BillingView.php` and `resources/js/Pages/Invoices/{Index,Show}.jsx`. |
| 09.1, 09.6, 09.7 | Check owner, service, close date, next activity and balance in Closed work. Finish a job with optional notes and a collections callback. Find it under Completed and take another receipt. | `GET /deals?view=closed` or `?view=completed`, `POST /deals/{deal}/complete`, contact, inquiry and job pages. See `DealController.php`, `WorkspaceController.php`, `BillingWorkflow.php` and `resources/js/Pages/{Deals,Related,Leads/Show}.jsx`. |
| 09.2, 09.3, 09.4, 09.5 | Link a catalog sample to a contact or job. Preview it, correct the category or confirm removal. A generated invoice link remains read-only and always prints current amounts. Both template and category must be visible to the user. | `GET/POST /contacts/{contact}/files`, `PATCH/DELETE /contacts/{contact}/files/{file}`, `GET` on its `/preview` or `/download`, `GET /invoices/{invoice}/pdf`. Reads need `?generation=<current-uuid>`. See `routes/files.php`, `SampleFileController.php`, `SampleCatalog.php`, `SampleFiles.jsx`, `InvoicePdf.php`, `resources/js/render-invoice.mjs` and `resources/views/invoices/pdf.blade.php`. |
| 10.1, 10.2, 10.3, 10.4 | Reopen a simulated call, end it, then save the outcome with any replacement callback together. Cancellation creates no completed event. One employee can have one active preview across tabs for 30 real minutes. | `GET /leads/{lead}/previews` and `POST` on its `/start`, `/end`, `/finish` and `/cancel` paths. See `routes/previews.php`, `CommunicationPreviewController.php`, `CommunicationPreview.php`, `ActivityWriter.php` and `resources/js/Pages/Activities.jsx`. |
| 10.5, 10.6, 10.7 | Save private revisions, simulate sending once, add a separate fictional reply and filter Timeline by origin. Try the failure option before saving a call outcome or draft. | `POST /leads/{lead}/previews/draft`, `/send` and `/reply` under the same prefix. See `resources/js/Components/CommunicationPreviews.jsx` and `Timeline.jsx`. Manual, simulated and unknown history stay distinguishable. |

**Additive migrations** in `database/migrations` run in this order.

1. `2026_12_29_000101_create_demo_billing.php` adds deal snapshots and completion evidence, signatures, invoice numbering, invoices, dues, receipts, allocations and event constraints. `BillingFixtures` restores explicit prior sales. A Closed or Completed deal with missing evidence receives a review flag.
2. `2026_12_29_000102_create_sample_files_table.php` adds sample links and `FileFixtures` attaches the generated invoices and fictional examples.
3. `2026_12_29_000103_create_communication_previews.php` adds call sessions and email drafts. Uncorroborated legacy call and email origins are marked unknown.

**Sample screens from the browser tests**

[Invoices](screens/phase3-invoices.png) · [Eli after $150](screens/phase3-eli.png) · [Complete work](screens/phase3-complete.png) · [Jo’s call](screens/phase3-call.png) · [Email preview](screens/phase3-email.png) · [Mobile invoice](screens/phase3-mobile-invoice.png) · [Mobile payment](screens/phase3-mobile-payment.png)

## 2. Run locally

Use PHP with SQLite, Composer and Node as listed in the [README](../../app/README.md). From `custom-crm` on a **new checkout only** run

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

For an **existing Phase 2 demo**, keep the app key, database, passwords and installed dependencies. In `app/` the upgrade used

```sh
php artisan migrate --seed --no-interaction
php artisan migrate:status --no-interaction
npm run build
```

Use `APP_ENV=local` and `DB_DATABASE=database/leviosa-demo.sqlite`. Keep Node on the PHP process PATH. For printing and tests, install a browser with `npx playwright install chromium` if Playwright Chromium and Google Chrome are both absent.

Use the hidden prompts below to set local passwords only when needed. Select Sam (`sam@example.test`) or Alex (`alex@example.test`) at [local sign-in](http://127.0.0.1:8031/login). No password is included in the repository.

```sh
php artisan demo:password sam
php artisan demo:password alex
php artisan serve --host=127.0.0.1 --port=8031 --tries=1 --no-reload
```

**Reset only when you intend to discard both employees’ rehearsal edits and saved views.** Alex can choose **Account → Setup → Reset demo data** and type `RESET`. The equivalent local command is `php artisan demo:reset --target=leviosa-demo`. Staff accounts and the decision log survive. Reload open tabs. Old forms, preview sessions, draft IDs, command keys and generated file URLs lose validity. Previously downloaded copies remain on the recipient’s device.

The starting clock is `2027-01-15 12:00:00` in `America/New_York`. Set `DEMO_NOW` and `DEMO_TIMEZONE` to change the rehearsal clock. Dates are editable in `app/Support/DemoDataset.php`, `SalesFixtures.php`, `BillingFixtures.php` and `FileFixtures.php`.

| Fixture | Starting evidence |
| --- | --- |
| Maya · Aharon | Quoted December 8, 2026. Signed and paid $300 December 9. Completed December 15. No second job yet. |
| Eli · Nissi | Quoted January 1, 2027. Signed January 2. Paid $250 January 2 and $100 January 10. Four $250 dues on January 2 and 10, February 10 and March 10. Balance $650 including $150 overdue. |
| Jo · Direct | Pending $600 given January 12, due January 22. One callback for Sam on January 15 at 10 AM. No invoice. |
| Rae · Chaim Herman | Unconverted January 14 inquiry with no previous attempt or scheduled call. |

## 3. Verification

The Phase 2 baseline passed 94 PHP tests with 1,989 assertions and 14 browser scenarios. No pre-existing failure blocked this work. Final checks ran from `custom-crm/app` with compiled assets and no Vite development server.

```sh
php artisan config:clear --no-interaction
composer validate --no-check-publish
php artisan route:list --except-vendor --no-interaction
vendor/bin/pint --dirty --format agent
vendor/bin/pint --format agent
../../stage-bloom-forge/node_modules/.bin/prettier --check --single-quote --tab-width 4 --print-width 110 resources/js/app.jsx resources/js/Components/*.jsx resources/js/Pages/*.jsx resources/js/Pages/{Leads,Quotes,Invoices}/*.jsx resources/js/Pages/Quotes/terms.js resources/js/render-invoice.mjs tests/Browser/*.js
php artisan test --compact
npm run build
CRM_SHOTS=/private/tmp/leviosa-shots npm run test:browser
```

- Composer, Pint, Prettier and Vite passed. Laravel listed 57 application routes. All eight migrations ran. The existing local database kept 24 inquiries, three deals, 14 tasks and three quotes, with no foreign key violations. The login page served the compiled asset. The sibling workspace supplies Prettier. No new runtime dependency was installed.
- Pest passed **129 tests and 2,834 assertions** against isolated SQLite. Playwright passed **22 scenarios** against disposable local databases, including all 14 earlier scenarios. Browser testing caught a missing quote status that hid the board action and an overdue filter that reverted. Both were corrected and retested.
- The browser upgrade scenario ran the standard migration and seed command twice on a Phase 2 database with a saved view, prior given quote and new draft, a callback and two historical emails. It checked IDs, stages, links, origin backfill, counters and original URLs. The persistent demo was upgraded without a reset.

| ID | Result | Evidence |
| --- | --- | --- |
| 08.A | Pass | `BillingWorkflowTest`, “08.A books a signature once”. A $1,000 signature creates one Closed sale, $0 paid. A later $250 receipt leaves $750 on the original invoice. |
| 08.B | Pass | `BillingWorkflowTest`, “08.B recovers a lost payment response”. Payment first on another $1,000 job, replay and signature produce one receipt and $750 due. `phase-three.spec.js` also interrupts a real response, reloads and retries from the board. |
| 08.C | Pass | `InvoicePdfTest`, `InvoiceViewsTest` and “Eli catches up” in Playwright. $150 clears the overdue amount. Invoice, contact and print inputs reconcile to $500 paid, $500 remaining and $0 overdue. A real PDF downloaded. $501 is rejected with focus on the retained amount. |
| 09.A | Pass | `BillingWorkflowTest` and “Eli catches up”. One move to Completed preserves $500 due and a future callback. A later payment leaves the original sale and completion unchanged. |
| 09.B | Pass | `SampleFileTest` and “Restrict sample files and print a long schedule”. Alex can open the ID. Sam cannot find, relabel or reopen it via copied URL or browser Back. The invoice remains accessible once. A 60-row schedule with a long service name produced multiple PDF pages with text mappings. |
| 09.C | Pass | `BillingWorkflowTest`, “09.C blocks premature or unconfirmed completion”. Failure while adding a callback rolls back completion. Cancelling a board drop returns focus to Move and preserves the job, balance and tasks. |
| 10.A | Pass | `CommunicationPreviewTest`, “10.A finishes Jo once” and `tests/Browser/previews.js`. Retrying the missed call completes one call and schedules one replacement. No external request. |
| 10.B | Pass | `CommunicationPreviewTest`, “10.B saves a private versioned draft”. No event on draft save, one outgoing simulated email for the selected job despite retry, one separate inbound example. |
| 10.C | Pass | `CommunicationPreviewTest`, “10.C enforces one recoverable preview” and `previews.js`. Cancelling Rae preserves the cold queue. A failed save keeps the current row and text. Retry advances once. |

Additional tests covered concurrent signature and receipt from independent servers, two competing final payments, stale quote comparison, rollback after invoice creation and allocation, a $400 payment split $250 and $150, cutoff dates, full payoff, two identical resets, stale generation rejection and phone layouts at 390 px.

## 4. Open decisions

These [provisional choices](decisions.md) support the rehearsal. They are awaiting owner review.

| Decision | Current behavior and impact | Owner question | Smallest likely change |
| --- | --- | --- | --- |
| D11, D21 | Both staff can confirm acceptance and log receipts. One invoice holds all installments. Funds apply to oldest dues first. | One invoice or one per installment? Who records receipts? Is collection ever required? | Adjust the write policy for staff restrictions. Multiple invoices would require changing the unique deal link and reconciliation. Collection needs separate scope. |
| D12, D22 | Staff can finish Closed work with money outstanding. Existing tasks stay open and a collections callback is optional. | What evidence or approval is required to finish, and can money remain due? | Change completion validation and the confirmation dialog together. |
| D23 | Alex alone sees ID and Social Security card samples. Sam sees the other three categories. | Who should have access to each category? | Update the shared catalog policy and permission tests. |
| D24 | Calls and email stay in the demo. No provider or mailbox is connected. | Which phone system and mailbox do staff use? Do they need incoming calls, recordings, replies or only outgoing activity? | Confirm the activity fields and directions first. Scope any real transport separately. |

## 5. Next handoff

No open technical blocker for the local rehearsal. Organization reporting, dashboard reconciliation and the full owner rehearsal remain in Phase 4. Reuse these records and actions.

- Use `leads.stage` for current stage and `lead_events.occurred_at` for dated transitions. Identify the inquiry by `leads.id`, including through conversion. Scope examples by `walkthrough_key`. Preserve repeated inquiries and keep background rows out of walkthrough totals.
- Count a booked sale once per `deals.id` at `closed_at`. Sum `accepted_total_cents` once. Use `accepted_quote_id`, `close_cause`, `accepted_service_id/name`, `accepted_source` and `accepted_broker_id/name`. Keep Direct and Unknown separate. Review `billing_gap` before including incomplete history. A signature after payment adds evidence only.
- Sum cash once per `receipts.id` by `received_on`, joining the invoice and deal for frozen attribution. Aggregate allocations separately per due or receipt. Joining raw receipts to dues multiplies money. `action_receipts` contains command retry results and contributes no cash.
- Reuse `InvoiceSummary::forInvoice($invoice, $asOf)` for dated balances. It excludes future invoices and later receipts, separates today from overdue and returns the next unpaid obligation. Keep local dates as dates and convert UTC instants to the business zone before grouping.
- Count completion once per deal by `completed_at`, using `completed_by` and `completion_note`. Use `BillingWorkflow::record`, `ActivityWriter` and `CommunicationPreview` for new actions. Keep `DemoDataset` and the guarded reset as the source of the baseline. At reset there are $1,300 in accepted sales, $650 in receipts, $650 outstanding, $150 overdue and one completed job.
