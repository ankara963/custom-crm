# Leviosa Boost CRM • Whole-app QA and coding instructions

**Reviewed 29 December 2026** · Laravel / Inertia / React · Synthetic sales demo · Paths below start at the Laravel project root, the folder containing `artisan`.

**Verdict.** Simplify the sidebar and keep the underlying CRM records. A returning customer, a refused quote and a corrected payment expose the main weaknesses. A polished run with the four sample people can hide those gaps. The highest priorities are accurate destinations for calls and email, reliable collections, and figures that include newly created business.

**Agent assignment.** Work in the existing app. Read the current project instructions and check for concurrent changes, especially Outlook. Reproduce each issue on a fresh test database, add a failing test for the desired result, make the smallest coherent change, and rerun the relevant journeys. Treat items marked **Decision** as questions for the business owner. Implement the clearly separated fixes without waiting for those answers. Do not reset the shared workspace or use a real mailbox.

## N01 • Simplify the sidebar and retain Outlook

**Start here for the navigation change.** The navigation patch at the end of this document is independent of F01–F13. Apply only N01 for a navigation-only assignment. Keep the existing sales logic, routes, data, user permissions, mailbox integration and dashboard. No migrations or data resets are needed.

| Who | Workspace links in order |
|---|---|
| Alex, admin | Leads · Deals · Calls · Invoices · Reports · **Outlook** |
| Sam, employee | Leads · Deals · Calls · Invoices |

**Outlook stays in the main sidebar** whenever `canOutlook` is true, even if the shared mailbox is disconnected. Keep `canReport` independent. Connection status controls the Outlook page contents. Retain the navigation item through all later email and setup changes, including F13.

| Former sidebar entry | How to reach it after the change |
|---|---|
| Home | Select the Leviosa logo. Keep the existing dashboard as the landing page. Give the logo a Home tooltip and accessible name. |
| Contacts | Leads → Contacts. Keep global lookup, customer files and the links on individual records. |
| Brokers | Leads → Brokers. Keep the referral picker, broker history and admin directory editing. |
| Quotes | Deals → All quotes. Keep individual proposals and revisions attached to the deal. |
| Tasks | Calls → My tasks. Keep Home's My Tasks and My Overdue shortcuts. |
| Lead views | Use the Lead view selector and saved views on Leads. Remove the duplicate heading, divider and five global shortcuts. |

**Acceptance checks**

1. The expanded sidebar, compact icons and mobile drawer use the same ordered list. Setup stays under Account. No extra More menu or empty divider appears.
2. Contacts and Brokers highlight Leads. Quotes highlights Deals. Tasks highlights Calls. The logo returns to Home and closes the mobile drawer. Keyboard and screen-reader users can still identify all controls.
3. Both roles can open the four relocated pages from their parent sections. Test direct links, Back, lead filters and saved views. No page or database record is deleted.
4. A disconnected admin can open Outlook. Sam's restricted pages stay protected. Keep both the UI gates and existing server authorization.
5. Rebuild assets using `npm run build` inside `app/`. On a test machine with a working Chromium installation, run `npm run test:browser -- layouts.spec.js journey.spec.js outlook.spec.js`. Recheck at 390px and desktop widths.

**Test evidence for N01** — In an isolated copy, the production build succeeded and 31 targeted backend tests passed with 1,100 assertions. Manual browser checks covered the six admin links, the four employee links, compact navigation, all four relocated destinations, current-section highlights, disconnected Outlook and the 390px mobile drawer and Home link. The updated Playwright test was discovered by the runner. Its automated execution remains unverified. The patch passed a dry run against the project files. Apply it in the working project to make the change visible there.

## 1. Implementation order

| Order | Work | Required outcome |
|---|---|---|
| 0 | N01 · Sidebar | Keep Outlook and the five core admin destinations. Move secondary links into their relevant pages. |
| 1 | F01–F04 · High priority | A corrected customer can be reached safely, reporting includes new sales, and collections withstand duplicate and backdated entries. |
| 2 | F05–F09 · Before a free-form client demo | Deal controls reflect real actions, service totals reconcile, search works, and returning clients and callbacks have clear paths. |
| 3 | F10–F13 · Workflow cleanup | Related information is easy to find, quote status is honest, staff work is traceable, and email modes are distinct. |
| 4 | Decision register and release checks | Record the client's answers before changing loss, reopening, permissions, or integration policy. Include test evidence in the handoff. |

If the demo happens first, use **Reports → All demo data** after entering a new customer. Use **Schedule → Call** for a timed callback. Keep Outlook disconnected and use the simulated actions. Walk through a declined quote as a question. Do not demo a real send, a backdated collection, or a receipt correction as a finished feature.

## 2. Scope and evidence

- The supplied site on port 8001 reached sign-in. The authenticated review used an isolated copy of the local project with its own seeded SQLite data and disposable Alex and Sam accounts. The business clock was January 15, 2027, noon in America/New_York. All scenario dates below are fixture dates.
- **Browser** means observed in the signed-in desktop UI. I reviewed Home, Leads, Contacts, Deals, Tasks, Calls, Quotes, Invoices, Brokers, Reports, Outlook disconnected, Setup, account controls and selected detail views. I completed one simulated follow-up and checked the resulting queue, record, timeline and board.
- **Probe** means independently reproduced through application requests or database assertions on an isolated test database. Seven focused Pest scenarios recorded the current behavior. Some scenarios cover multiple findings. Passing a diagnostic assertion only confirms the observation.
- **Code** means traced in source or existing regression tests. **Recommendation** means an improvement to usability or policy that should be evaluated separately.
- The existing backend suite passed **212 tests with 5,642 assertions**. The production frontend build passed. The full Playwright suite could not run because Chromium aborted at macOS launch. Manual browser coverage does not establish mobile, full keyboard, every validation path, PDF rendering on the presenter’s machine, or connected Outlook delivery. No real email, telephone call or meeting was initiated. No changes were made to the original app or database.

## 3. Module placement after N01

| Area | Entry point | What to preserve |
|---|---|---|
| Leads | Sidebar | Intake, broker, employee who entered the lead, owner, service interest and dated next action. Use the local view selector. |
| Deals | Sidebar | Service, quoted price, terms, installments and progress. Explain why open leads and converted jobs have different counts. |
| Calls | Sidebar | Cold calls, follow-ups, outcomes, timestamps and the person who made each call. |
| Invoices | Sidebar | Payment terms, cash received, amount due, balance and collections. |
| Reports | Sidebar for authorized users | Period counts, sales by service and broker, cash and outstanding balances with drill-downs. |
| Outlook | Sidebar for authorized users, including while disconnected | Shared mail and calendar. Keep real and simulated actions distinct. |
| Home | Logo and default landing page | My work and organization totals, each with a clear scope. |
| Contacts and Brokers | Inside Leads | A single customer history across multiple jobs. A separate referral source per inquiry. |
| Quotes | Inside Deals | Draft, given and accepted proposal versions. |
| Tasks | Inside Calls and on Home | General tasks and overdue work remain available alongside the calling workflow. |
| Setup | Account menu | Directory administration, staff access rules and explicit reset confirmation. |
| Timeline, related records and files | Inside each record | Contact history, documents and jobs stay close to the person and relevant transaction. |

**Zoho comparison.** Lead conversion, contacts, deals, calls, tasks and quotes already use familiar concepts. The high-value differences are a missing unsuccessful outcome, the route to another deal for an existing person, cross-module search and the contents of Related. Do not introduce Accounts, Products, Forecasts, a separate fulfillment app or commission accounting merely to fill out the menu. Add them only for a demonstrated workflow.

**Preserve the brief.** New lead begins at first contact. A given quote moves a job to Pending. A signed agreement **or** a qualifying payment closes it once. A separate work action marks Completed. A draft alone cannot advance a deal. Do not infer payment from a signature or a zero balance from completion. Keep service, broker at acceptance, amount and terms stable on historical sales. Keep all four services, including the combined card stacking and business lines of credit service.

## 4. High-priority corrections

### F01 • Use current contact details for outreach

**Probe + code · Risk of reaching the wrong person.** Edit contact 3, Jo Park, to `qa-new@example.test` and a phone ending in 0196. Compare the recipient returned by `/outlook?contact=3` and `/outlook?lead=3`. The contact entry returned the new email. The deal entry returned the original email. The follow-up queue at `/calls?view=followups&staff=2&due=today` still returned a number ending in 0103. This was visible in the data sent to the UI with Outlook disconnected.

**Implement**

1. Introduce one server-side rule for current outreach details. Resolve the authorized job, linked person and channel together. For an unlinked inquiry use its own details. For a linked person use current contact details, with the historical inquiry values explicitly labeled where shown.
2. If the current channel was removed, show “No current phone” or “No current email” and require a review. Never silently fall back to a removed address. Surface a conflict when a job has different instructions. Recheck the destination before a real send if the record changed while the composer was open.
3. Use the same result in Calls, Tasks, contact and deal headers, email prefill, previews and call dialogs. Preserve the original inquiry, past activity and accepted documents. Do not bulk overwrite historical rows.
4. Keep live Outlook permissions unchanged. Never send to test the fix.

**Start in** `app/Http/Controllers/ContactController.php`, `app/Http/Controllers/OutlookController.php`, `app/Http/Controllers/ActivityQueueController.php`, `resources/js/Pages/Leads/Show.jsx`, `resources/js/Components/CommunicationPreviews.jsx` and `resources/js/Components/ActivityPanel.jsx`.

**Pass when** the edited details agree across all entry points, the old details remain available in history, an empty channel blocks outreach, and another customer's record is unaffected. Test both roles, an unlinked lead, a returning contact with two jobs and an edit made while a draft is open.

### F02 • Reconcile historical overdue amounts after a backdated receipt

**Probe · Incorrect historical collection balance.** Begin from Eli Reed's `SAMPLE-0002`, a $1,000 invoice with four $250 installments. It has $250 received January 2 and $100 received January 10. Enter $150 received January 14, then another $150 received January 11. Use separate references. Run Collections for January 1–12.

| As of January 12 | Observed | Expected under oldest-due-first allocation |
|---|---:|---:|
| Paid | $500 | $500 |
| Outstanding | $500 | $500 |
| Overdue | $150 | $0 |

The January 14 entry consumes the oldest unpaid installment first. The January 11 entry goes to a later installment. The report then excludes the January 14 receipt while retaining the other receipt's allocation. This leaves a false arrears figure for January 12.

**Implement**

1. Keep the all-time balance check under the invoice transaction lock so later receipts still prevent overpayment. Store and calculate integer cents.
2. For a requested cutoff, apply only eligible receipts in received-date order, breaking ties by stable receipt ID. Apply each to installments in due-date, position and ID order. Use a common calculation for the schedule, available payment splits, overdue, next due, summary and drill-down.
3. Reconcile current and stored splits with that rule. Preserve original receipt amount, dates, reference, recorder and identity. Keep an audit trail if allocations change. Detect existing discrepancies before any repair and produce a reviewable dry run. Do not silently rewrite issued documents or past receipts.
4. If backdating must be restricted, obtain the client's cutoff rule first. While interpretation is unresolved, flag disputed historical arrears before anyone uses them for collections.

**Start in** `app/Support/InvoiceLedger.php` (`post`), `app/Support/InvoiceSummary.php` (`forInvoice`), `app/Support/ReportQuery.php`, `app/Support/InvoicePdf.php` and `tests/Feature/InvoiceLedgerTest.php`.

**Pass when** entering the two new receipts in either order gives the same totals. On January 10 show $350 paid, $650 outstanding and $150 due that day. On January 12 show $500 paid, $500 outstanding and $0 overdue. On January 15 show $650 paid, $350 outstanding and $0 overdue. Include same-day receipts, split amounts, a rejected overpayment and a cutoff before issue. Compare PDFs and screen totals at the same effective date.

### F03 • Prevent accidental duplicate receipts from a fresh form

**Probe · Duplicate posting risk.** Start from the original invoice again. Submit $50 on January 15 with reference `REF-1001`. Open a fresh payment form and submit the same values with a new request key. Two receipts are stored. January cash changes from $350 to $450. One intended payment would have produced $400. Existing protection against resubmitting the same request key addresses a different case.

**Implement**

1. Keep request-key protection. Within the same locked transaction, check for a matching invoice, trimmed normalized reference, amount in cents and date. Show the matching receipt, its recorder and a safe return action before allowing another entry.
2. Stop an ordinary repeat before the second write. Recheck on submission from another tab. Preserve legitimate split payments and different customers using the same reference. Avoid a global unique constraint on free text.
3. **Decision** — Confirm who may override a match and whether references are unique by provider. Until then, surface the match for review. Do not invent a refund, deletion or reversal policy.

**Start in** `resources/js/Components/BillingActions.jsx`, `app/Support/BillingWorkflow.php`, `app/Support/InvoiceLedger.php`, `app/Support/ActionReceipt.php`, `routes/billing.php` and `tests/Feature/BillingWorkflowTest.php`.

**Pass when** one receipt remains after retry, double-click or a second ordinary submission. Cash is $400 and balance is $600. A distinct authorized receipt still posts. Test two tabs, normalized whitespace, different references, canceled confirmation and a stale invoice balance.

### F04 • Include newly created business in default totals

**Browser + probe · Intentional demo filter with a misleading effect.** Alex's Home says “Walkthrough.” Default Reports uses that same scope, limited to the four sample identities. Create a fifth person with a direct source, convert, give a full $800 quote due January 22, then record a signed agreement on January 15 with no payment. Home and default Reports stayed at $1,000 booked. `/reports?scope=all` showed $1,800. The sale exists.

**Implement**

1. Default Home and Reports to all authorized demo records. Preserve an explicit `scope=walkthrough` for the scripted four-person rehearsal. Update the demo runbook and existing tests to use that scope intentionally.
2. Derive the label and link from the actual filter. The management component currently hardcodes “Walkthrough.” Show a visible “Four sample customers only” label and a one-click way to show everyone when that subset is selected.
3. Carry the scope, metric, date range and grouping through drill-down, paging and Back. Define what Clear filters resets. Keep the sales dashboard admin-only.

**Start in** `app/Support/ReportFilters.php`, `app/Support/ReportQuery.php`, `app/Http/Controllers/WorkspaceController.php`, `resources/js/Components/ReportTable.jsx`, `resources/js/Pages/Reports.jsx` and `tests/Feature/ReportQueryTest.php`.

**Pass when** the fifth customer appears once under Direct. Home and default Reports show $1,800 booked, $350 cash and $1,450 outstanding. Explicit Walkthrough retains $1,000, $350 and $650. The employee view still excludes management totals.

## 5. Workflow fixes for a Zoho-familiar demo

### F05 • Remove misleading deal controls and expose unresolved work

**Browser + probe + code.** The seed has 21 open leads, three converted deals and zero cards under New lead in Deals. The default “Active deals” includes Maya's Completed job. Maya's Move dialog offers earlier stages although completion is terminal. “Parked deals” is empty. Parking Jo through the application is rejected because she is converted. Conversion is also blocked for a parked lead.

**Rehearsal.** As Sam, open Calls → Jo → Simulated call → Start demo call → End. Choose Connected and Stop attempts, record a declined price and save. Sam's queue fell from one to zero. The completed activity and timeline recorded a simulated interaction. Jo remained Pending at $600 with no next action. There is no clear way to mark the opportunity unsuccessful. Stopping a call sequence alone does not establish that a sale was lost.

**Implement now**

1. Rename the existing inclusive view “All deals” if it keeps Completed. Add a clear filter for work in progress. Label Closed as accepted work awaiting completion in supporting text. Give the unconverted inquiries a link to Leads alongside the board's New lead count. Keep the four stages.
2. Hide the unreachable Parked deals filter. Keep **Leads → Parked**. Gracefully handle bookmarked `/deals?view=parked` links. Use one server-defined set of allowed actions for drag targets, the keyboard Move control and the detail page. Replace Move on Completed with View invoice where applicable. Never allow dragging to bypass evidence.
3. Flag Pending jobs with no next action for review. Show when calls were explicitly stopped. Never make that flag auto-schedule outreach. Rename the current Pipeline report’s “Active” metric to describe all non-parked inquiries if it continues to include Completed. Show open pipeline separately if requested.
4. **Decision** — Ask whether declined, postponed and do-not-contact mean different things. If approved, store the outcome, reason, actor, date and any agreed follow-up separately from the four-stage history. Define what happens to existing calls, general tasks, quoted totals, reports and reopening before implementing a loss transition. Never treat rejection as a successful close.

**Start in** `app/Http/Controllers/DealController.php`, `app/Http/Controllers/LeadController.php`, `app/Http/Controllers/ConversionController.php`, `app/Support/DealStages.php`, `app/Support/ReportQuery.php`, `resources/js/Pages/Deals.jsx` and `resources/js/Components/MoveDeal.jsx`.

**Pass when** the three sample deals are easy to reconcile with Leads, Maya has no invalid transitions, Jo can be found for review without an automatic callback, and Eli can be completed without erasing his balance. Verify list, board, keyboard and direct requests.

### F06 • Fix disagreement about the service being sold

**Probe + code.** Convert Rae Lin's linked inquiry 4. Choose Reuse, contact 4, service 2 (Quick credit repair), deal name `AuditQ9Blue`. The initial interest was service 4 (Card stacking and business lines of credit). The board finds the new job under service 2. The Pipeline report shows zero New lead entries for service 2 and one for service 4. Operational report dimensions read the inquiry interest.

**Implement** — Preserve “Original interest” on intake. For a current pipeline by service, use the linked deal service when it exists and fall back to inquiry interest before conversion. Eager-load the required relationship in the workload query. Label the dimension in the report and drill-down. Preserve accepted service and broker for historical financial reporting. Keep a separate explicit interest-based view if the client wants demand reporting. Do not pretend to have the service at a historical stage event if it was never stored.

**Start in** `app/Support/ReportQuery.php` (`inquiries`, `dimension`), `app/Http/Controllers/ConversionController.php`, `app/Http/Controllers/DealController.php` and `resources/js/Pages/Reports.jsx`.

**Pass when** the converted job counts once under Quick credit repair in the current pipeline, the original interest is still visible, and later directory edits cannot rewrite the service on an accepted invoice. Cover an unconverted inquiry, no service, a changed service and an archived service.

### F07 • Search for a deal or quote from any page

**Probe + code.** After F06's setup, `/deals?q=AuditQ9Blue&service=2` returns one deal. `/search?q=AuditQ9Blue` returns no results. The global search enumerates leads, contacts, brokers and invoices. It also rewrites a return destination of `/contacts` to `/leads`.

**Implement** — Add permission-filtered Deals and Quotes groups with capped results and identifying context. Search by deal title, customer and an existing quote identifier or displayed version in context. Show job, stage or quote status to distinguish repeat work. Retain existing phone, email, broker and invoice matches, keyboard navigation, debounce and stale-response handling. Pass a validated internal return destination preserving the original list, filters, layout and page. Update the placeholder and accessible label.

**Start in** `app/Http/Controllers/SearchController.php`, `resources/js/Components/GlobalSearch.jsx` and return-path validation in the relevant detail controllers.

**Pass when** the unique title opens the correct deal, a quote search opens the right version, and Back restores the actual filtered list. Test keyboard selection and Escape, two jobs for one person, a query with no results and both roles.

### F08 • Make repeat business easier without duplicating the contact

**Browser + code + recommendation.** Contact → New inquiry pre-fills the person and selects the linked match correctly. The modal then says “Create lead.” The later Convert form starts with no choice and offers creating a new contact again. Global “Create” always opens lead intake. A user who starts in Contacts can lose track of the existing relationship.

**Implement now** — Label the global action “Create lead” if it has only one destination. Keep “New inquiry for [person]” in the contact flow. Carry the selected person into conversion, preselect Reuse after fresh server validation and display the person, new service, referring broker and owner before save. Require a deliberate change to create a separate person. Preserve match review when a contact has changed since the form opened.

**Decision** — If the client regards known customers as already qualified, add **New deal** on the contact. Use the existing inquiry creation and conversion rules in one transaction. Keep one fresh inquiry and one deal per job, distinct referral attribution, one recorded conversion and a safe retry. Keep New inquiry for uncertain work. Never reopen the earlier deal automatically.

**Start in** `resources/js/Components/Layout.jsx`, `resources/js/Pages/Related.jsx`, `resources/js/Components/LeadForm.jsx`, `resources/js/Components/Convert.jsx`, `app/Http/Controllers/LeadController.php` and `app/Http/Controllers/ConversionController.php`.

**Pass when** Maya's original $300 Aharon job remains Completed and a $1,200 Getzy inquiry becomes a second deal on the same person. Check one contact, two jobs and an unchanged first invoice. Entered by, owner and broker must stay distinct. Retry the final request and verify no extra records.

### F09 • Distinguish a scheduled call from a general task at intake

**Browser + probe.** The full lead form suggests “Call to confirm details” and explains the 5 PM default. Entering that exact phrase for a phone lead due today creates a general task. The lead remains in Cold calls and lacks a scheduled follow-up. The words are free text. Reps may believe a call has been scheduled.

**Implement** — Add an explicit Task / Call choice beside Next action. Reuse Schedule's assignee, business-local date, time and validation for calls. Keep the existing default for general tasks and older payloads. Do not infer type from words or create a task and a call for one action. Validate a usable phone or show how to add one. Make the queue destination visible before save. Update the existing next-action projection from the activity.

**Start in** `resources/js/Components/LeadForm.jsx`, `resources/js/Components/ActivityPanel.jsx`, `app/Support/NextAction.php`, `app/Support/ActivityWriter.php`, `app/Support/ActivityQueue.php` and `app/Http/Controllers/ActivityQueueController.php`.

**Pass when** a new call assigned to Sam for today appears once in Sam's Follow-ups and Today’s Calls, leaves Cold calls, and remains visible on the record. A general task containing the word “call” stays a task. Try no action, no phone, a different assignee, a callback after no answer, and a time around a New York daylight-saving change.

**Decision** — The demo clock was noon, yet a 10 AM call was labeled Today with zero My Overdue. The code uses the start of the day as the cutoff. Confirm whether a missed call becomes late at its scheduled time or the next day. If time-sensitive, use one shared rule for counts, labels, queue rows and filters.

## 6. Cleanup and integration boundaries

### F10 • Put related work where staff look for it

**Browser + code.** Jo has a current $600 quote under Info. Her deal's Related tab says “No linked inquiries yet” under Other inquiries. On her contact the same converted request appears in both Related jobs and Inquiries. The broker directory's “Open” count excludes converted and parked records, including pending converted work.

**Implement** — Give Related separate links and counts for the contact, source inquiry, quote versions, invoice, sample files, activities and other jobs where access permits. Use the same data as Info or provide anchor links. Keep the activity summary on Info. On a contact, show each job once and place unconverted inquiries in their own view. Label the broker column “Open leads” and explain the definition. Add a distinct link to converted jobs if useful. Avoid a second broker editor outside Setup.

**Start in** `resources/js/Pages/Leads/Show.jsx`, `resources/js/Pages/Related.jsx`, `resources/js/Pages/Brokers.jsx`, `resources/js/Components/SampleFiles.jsx` and `app/Http/Controllers/WorkspaceController.php`.

**Pass when** Jo's Related tab opens her quote, Eli's opens his invoice, one converted request isn't presented as two outstanding jobs, and staff without restricted file access see no restricted filenames or counts. For Nissi, the original fixtures show five referrals and four open leads. The fifth is Eli's Closed work.

### F11 • Distinguish accepted quotes and superseded drafts

**Browser + code + existing test.** Quotes labels Jo's pending version and Eli's accepted version “Given · Current.” The existing billing workflow test also allows version 1 to be accepted while version 2 remains a read-only draft. The list filters by raw draft status, so an unusable draft looks actionable.

**Implement** — Compute a display state from the accepted quote ID, current given version, draft state and deal stage. Label Accepted, Given / awaiting decision, Draft, or Superseded / read-only. Preserve accepted rows and historical version numbers. Exclude unusable drafts from actionable Drafts, while keeping them in All versions. Link the accepted version to the correct invoice. Do not change the acceptance evidence.

**Start in** `app/Http/Controllers/QuoteController.php`, `resources/js/Components/QuoteVersions.jsx`, `resources/js/Pages/Quotes/Index.jsx`, `resources/js/Pages/Quotes/Show.jsx` and `tests/Feature/BillingWorkflowTest.php`.

**Pass when** giving v1, saving a v2 draft and accepting v1 produces one invoice for v1, one accepted badge and zero editable drafts for that deal. Direct attempts to give v2 remain blocked. The board and reports count the agreed value once.

### F12 • Make activity ownership and restoration explicit

**Code + recommendation.** Restoring a parked lead lets staff resume selected calls with new times. The UI warns that everything else is canceled, and the server cancels all remaining paused activities, including general tasks. Manual call logging on an assigned task defaults to its assignee. Simulated activity uses the actual actor. The queue pages focus on open work. Individual history lives on a record.

**Implement now** — Before restoring, list every paused call and task with owner, due time and proposed result. Display the number that will be canceled and retain a review step. Show “Performed by” separately from “Recorded by” when logging for another rep. Consistently display the responsible person and the action taken in history. Label the current queues as open work.

**Decision** — Confirm whether general tasks should be resumable, who gets call credit and whether the supervisor needs a cross-customer Completed activities view. If requested, add an activity history filter by staff, date, type and outcome using the same interaction records. Avoid another independent activity database.

**Start in** `app/Http/Controllers/LeadController.php` (`restore`), `resources/js/Pages/Leads/Show.jsx`, `resources/js/Components/ActivityPanel.jsx`, `app/Support/ActivityWriter.php`, `app/Support/CommunicationPreview.php` and `resources/js/Pages/Activities.jsx`.

**Pass when** parking and restoring a lead with two calls and one task makes the fate of all three visible before save, canceling the dialog changes nothing, and a repeated submit cannot duplicate the replacement task. Test Alex logging a call assigned to Sam. History should distinguish performer, recorder and next assignee.

### F13 • Separate communication previews from actual Outlook activity

**Browser + code · Connected behavior unverified.** Alex can see Log email, Email preview and Email with Outlook. Sam lacks the Outlook workspace. With no connection the Outlook page shows server configuration instructions. The reviewed Outlook action handler stores request receipts and the entry link pre-fills a recipient. I found no confirmed path from a successful Outlook send to a single job-level interaction. The simulation does create CRM history. A mailbox request receipt alone is insufficient evidence of CRM logging or delivery.

**Implement now**

1. Distinguish “Log past email,” “Simulate email” and “Compose in Outlook.” In an unconnected rehearsal, show status without exposing environment instructions in the day-to-day workflow. Keep connection setup in the admin area and preserve the Outlook sidebar link even when disconnected. Keep simulation controls and artificial failure toggles out of real send flows.
2. Keep simulated communications visibly marked on timelines. Make the difference between the demo date and the real calendar date explicit. Warn that resetting sample data cannot undo mailbox or calendar actions.
3. Recheck the current integration code before editing. Add gateway-fake tests for success, failure, uncertain timeout, repeated request and no connection. Preserve confirmation, local permissions and existing duplicate-send protection. Do not connect a mailbox or send messages during QA.

**Decision** — Confirm whether automatic logging includes outgoing mail, replies, phone calls, calendar events or all four. Agree who may view a shared inbox and what metadata can appear on a CRM record. If approved, carry authorized contact and job context through a send. For multiple possible jobs, ask for the correct link. On confirmed provider acceptance create one minimal interaction keyed to the operation, attribute it to the actor and label it accurately. Never mark an uncertain result delivered, match on email alone, or copy full bodies and attachments into demo records. Handle an incoming reply as its own deduplicated event. Keep real communications separate from resettable demo data.

**Start in** `app/Http/Controllers/OutlookController.php`, `app/Support/OutlookActions.php`, `app/Support/OutlookGateway.php`, `resources/js/Pages/Outlook.jsx`, `resources/js/Components/OutlookComposer.jsx`, `resources/js/Components/CommunicationPreviews.jsx` and `tests/Feature/OutlookTest.php`.

**Pass when** Sam cannot access admin Outlook operations, simulations only affect the synthetic timeline, no external actions occur during tests, and the approved real integration path creates at most one correctly linked record per accepted action. A rejected write must never appear successful.

## 7. Questions for the owner before extending the workflow

Ask the owner to use the keyboard. Record what they try first, the expected end state, who can act and one exception. Leave each answer open until confirmed.

| Scenario to show | Ask in the demo | Implementation affected |
|---|---|---|
| Jo rejects the $600 offer | “She chose someone else. Where should this go? What changes if she says call next month, or never call me again?” | Loss vs pause, contact preferences, tasks, reporting and reopen rules |
| Maya returns through Getzy | “Would you start a new deal on Maya or qualify her again? Who gets credit for each job?” | Contact reuse, broker per job, staff attribution |
| Two services in one visit | “If one service finishes first, how do you quote, invoice and finish each one?” | Separate deals vs bundles and partial completion |
| Signed with no money | “Does a signature win the sale? Can work start before a deposit? Who owns the next step?” | Sales evidence, fulfillment, checklist and responsibility |
| Eli finishes with $650 due | “Where would you find the remaining balance tomorrow? Who keeps following up?” | Completed work, collections and reminders |
| Mistyped or late payment | “Who can backdate, correct or reverse a receipt? Can two real payments share a reference?” | Allocation, audit trail and override permissions |
| Sam's overdue callback | “Is a 10 AM callback late at noon? If Alex calls for Sam, who gets credit?” | Queue time rules and activity attribution |
| Monthly broker totals | “Does ‘sales’ mean agreed price or cash received? Should a service change affect older reports?” | KPI names, attribution dates and historical data |
| Staff access and communications | “Who can see all customers, record payments, finish work, open sensitive files and read the mailbox? Which calls and replies should appear automatically?” | Role matrix, shared inbox, timeline and integrations |

## 8. Regression and handoff checklist

Use separate throwaway data for each independent money scenario. For Pest feature tests use the project’s seeded test setup and business clock. Include the current demo generation, fresh request keys for distinct actions, matching version tokens and the current conversion review where required. Use the same key only when testing a retry. Never copy local secrets into fixtures.

| Journey | Required checks |
|---|---|
| Navigation | Check N01 for both roles. Open the four secondary pages, use the logo to return Home, and verify the Outlook link remains visible for an authorized user without a connection. |
| Sign-in and setup | Test both roles and direct route permissions. Check personal views remain private. Exercise reset only in a disposable fixture, including invalid confirmation and stale forms. |
| Intake to second job | Verify a direct lead and a broker referral. Test duplicate contact review, conversion, repeat work, reassignment, history, saved views, search and browser Back. |
| Quote to collection | Exercise draft, given, revised, acceptance by signature, acceptance by first payment, completion with debt, final payment, duplicate retry and historical cutoff. Check one invoice per deal and totals in cents. |
| Daily work | Exercise cold call, scheduled call, no answer, callback, stop attempts, general task, parking and restore. Verify one timeline entry per interaction and correct open counts. |
| Reports | Check both scopes, day and month boundaries, pipeline vs entries, broker and service totals, invoice drill-down and the fifth customer's sale. Compare like-for-like dates and scopes. |
| Files and communication | Check permitted sample previews and restricted access. Verify PDF totals and sample labels. Use fake Outlook and local simulation only. Do not put real identity or credit documents into the prototype. |
| Interface | Check desktop and a narrow viewport, keyboard-only movement, 200% zoom, dialog focus return, no hidden actions, visible error text, disabled controls and empty states. |

From the Laravel project root, follow the current README for the test environment. Use a clean test copy for the browser runner, with the Vite development server stopped on that copy, compiled assets and the supported Chromium installation.

```sh
php artisan test --compact --group=reports
php artisan test --compact
npm run build
npm run test:browser
```

Extend existing tests where possible, including `tests/Feature/DealBoardTest.php`, `tests/Feature/DealConversionTest.php`, `tests/Feature/InvoiceLedgerTest.php`, `tests/Feature/ReportQueryTest.php`, `tests/Browser/journey.spec.js` and `tests/Browser/reports.spec.js`. Do not weaken tests to mask a changed default. Assert both the all-data path and the explicit four-customer rehearsal.

**Return to the developer** — Report N01 separately. List each F-number fixed, deferred or already addressed, changed files, tests and actual outcomes, any migration or repair steps, remaining product decisions and screenshots of the changed screens. Call out blocked checks explicitly. Do not claim live calling, email delivery, file readiness or full Zoho parity from a synthetic demo.

## 9. Official Zoho workflow references

Use the client's four stages and service model as the business rules. The references below explain the familiar behavior used for comparison.

- [Converting leads](https://help.zoho.com/portal/en/kb/crm/sales-force-automation/leads/articles/convert-leads) covers matching an existing contact during qualification.
- [Creating deals](https://help.zoho.com/portal/en/kb/crm/sales-force-automation/deal-management/articles/create-deals) covers creating individual opportunities, stage views and loss reasons.
- [Activities](https://help.zoho.com/portal/en/kb/crm/sales-force-automation/activities/articles/activities) covers tasks, calls and related activity history.
- [Searching records](https://help.zoho.com/portal/en/kb/crm/manage-crm-data/record-management/articles/search-records) explains module-spanning lookup.
- [Creating quotes](https://help.zoho.com/portal/en/kb/crm/manage-inventory/quotes/articles/create-quotes) describes quote records and their related information.

## 10. N01 implementation patch

Use this patch once. It contains the navigation change and its browser checks. Paths here are relative to the Git root containing `app/`. Check the current files for work in progress before applying it. If a change already exists, keep it and adapt only the missing pieces from N01. Avoid replacing concurrent work or forcing conflicting hunks.

When this Markdown file is in the repository root, the following commands extract the single diff into a temporary file and check it against the current working tree. Run them from that root. Review the diff and apply only after the check succeeds. For an attachment in a different folder, substitute its path in the extraction command.

```sh
nav_patch=$(mktemp)
sed -n '/^```diff$/,/^```$/p' Leviosa-CRM-QA-Fixes.md | sed '1d;$d' > "$nav_patch"
git apply --stat "$nav_patch"
git apply --check "$nav_patch" && git apply "$nav_patch"
```

```diff
diff --git a/app/resources/js/Components/Layout.jsx b/app/resources/js/Components/Layout.jsx
index b311fed..eae5db2 100644
--- a/app/resources/js/Components/Layout.jsx
+++ b/app/resources/js/Components/Layout.jsx
@@ -1,16 +1,10 @@
 import { Link, router, usePage } from '@inertiajs/react';
 import { createContext, useContext, useEffect, useRef, useState } from 'react';
 import {
-    House,
-    ContactRound,
     BriefcaseBusiness,
-    ListChecks,
     Phone,
-    FileText,
     ReceiptText,
-    BadgeCheck,
     UsersRound,
-    Handshake,
     CalendarDays,
     ChartNoAxesCombined,
     PanelLeft,
@@ -20,11 +14,7 @@ import {
     LogOut,
     Settings2,
     ChevronDown,
-    UserRound,
-    CalendarRange,
-    PauseCircle,
     CheckCircle2,
-    ListFilter,
     Mail,
 } from 'lucide-react';
 import { BillingProvider } from './BillingActions';
@@ -35,25 +25,19 @@ import { Avatar, DemoTag, Logo, pretty } from './Common';
 const FormContext = createContext(null);
 export const useLeadForm = () => useContext(FormContext);
 const modules = [
-    ['Home', '/', House],
     ['Leads', '/leads', UsersRound],
-    ['Contacts', '/contacts', ContactRound],
     ['Deals', '/deals', BriefcaseBusiness],
-    ['Tasks', '/tasks', ListChecks],
     ['Calls', '/calls', Phone],
-    ['Quotes', '/quotes', FileText],
     ['Invoices', '/invoices', ReceiptText],
-    ['Brokers', '/brokers', Handshake],
     ['Reports', '/reports', ChartNoAxesCombined],
     ['Outlook', '/outlook', Mail],
 ];
-const lists = [
-    ['All Open Leads', 'open', ListFilter],
-    ['My Open Leads', 'mine', UserRound],
-    ['New This Week', 'week', CalendarRange],
-    ['Parked', 'parked', PauseCircle],
-    ['Converted Leads', 'converted', BadgeCheck],
-];
+const parentSections = {
+    '/contacts': '/leads',
+    '/brokers': '/leads',
+    '/tasks': '/calls',
+    '/quotes': '/deals',
+};
 
 export default function Layout({ children }) {
     const {
@@ -74,15 +58,11 @@ export default function Layout({ children }) {
     const [notice, setNotice] = useState('');
     const accountRoot = useRef();
     const mobileDialog = useRef();
-    const parsed = new URL(url, location.origin);
-    const path = parsed.pathname;
+    const path = new URL(url, location.origin).pathname;
+    const section = '/' + path.split('/')[1];
+    const activeSection = parentSections[section] ?? section;
     const compact = small && !mobile;
     const rowKey = 'leviosa.return.' + user.id + '.' + generation;
-    const moduleName =
-        (path.startsWith('/contacts')
-            ? 'Contacts'
-            : modules.find(([, href]) => href && (path === href || path.startsWith(href + '/')))?.[0]) ||
-        'Setup';
     useEffect(() => {
         setMobile(false);
         setAccount(false);
@@ -155,7 +135,13 @@ export default function Layout({ children }) {
                     'flex h-[76px] items-center ' + (compact ? 'justify-center' : 'justify-between px-5')
                 }
             >
-                <Link href="/" onClick={() => setMobile(false)}>
+                <Link
+                    href="/"
+                    aria-label="Leviosa Boost CRM Home"
+                    title="Home"
+                    aria-current={path === '/' ? 'page' : undefined}
+                    onClick={() => setMobile(false)}
+                >
                     <Logo compact={compact} />
                 </Link>
                 {mobile && (
@@ -177,7 +163,7 @@ export default function Layout({ children }) {
                     .map(([name, href, Icon]) => (
                         <Link
                             key={name}
-                            aria-current={name === moduleName ? 'page' : undefined}
+                            aria-current={href === activeSection ? 'page' : undefined}
                             className={'nav-link ' + (compact ? 'justify-center' : '')}
                             onClick={() => setMobile(false)}
                             href={href}
@@ -188,27 +174,6 @@ export default function Layout({ children }) {
                             {!compact && name}
                         </Link>
                     ))}
-                <div className="mx-3 my-6 border-t" />
-                {!compact && <div className="eyebrow mb-3 ml-3">Lead views</div>}
-                {lists.map(([name, key, Icon]) => (
-                    <Link
-                        key={key}
-                        href={'/leads?view=' + key}
-                        className={
-                            'nav-link text-[13px] ' +
-                            (compact ? 'justify-center ' : '') +
-                            (path === '/leads' && parsed.searchParams.get('view') === key
-                                ? 'font-semibold text-brand'
-                                : 'font-normal')
-                        }
-                        onClick={() => setMobile(false)}
-                        title={name}
-                        aria-label={name}
-                    >
-                        <Icon size={16} />
-                        {!compact && name}
-                    </Link>
-                ))}
             </nav>
             <div className="mx-4 flex items-center gap-3 border-t px-2 py-5 text-muted" title={timezone}>
                 <CalendarDays size={18} />
diff --git a/app/resources/js/Components/SalesFilters.jsx b/app/resources/js/Components/SalesFilters.jsx
index 01ef7d4..fdfe9a1 100644
--- a/app/resources/js/Components/SalesFilters.jsx
+++ b/app/resources/js/Components/SalesFilters.jsx
@@ -3,13 +3,14 @@ import { Search } from 'lucide-react';
 import { useState } from 'react';
 import ModuleToolbar from '@/Components/ModuleToolbar';
 
-export function SalesFilters({ title, total, filters, change, view, children }) {
+export function SalesFilters({ title, total, filters, change, view, primary, children }) {
     const { staff } = usePage().props;
     const [query, setQuery] = useState(filters.q);
     return (
         <ModuleToolbar
             title={title}
             count={total}
+            primary={primary}
             view={view}
             search={
                 <form
diff --git a/app/resources/js/Pages/Activities.jsx b/app/resources/js/Pages/Activities.jsx
index fa2afe6..932221c 100644
--- a/app/resources/js/Pages/Activities.jsx
+++ b/app/resources/js/Pages/Activities.jsx
@@ -76,9 +76,14 @@ export default function Activities({ rows, filters, views, total, lastPage, peri
                 count={total}
                 busy={busy}
                 primary={
-                    <span className="hidden text-xs text-muted sm:block">
-                        {timezone.replaceAll('_', ' ')}
-                    </span>
+                    <div className="flex flex-wrap items-center gap-3">
+                        <span className="hidden text-xs text-muted sm:block">
+                            {timezone.replaceAll('_', ' ')}
+                        </span>
+                        <Link className="btn" href={calls ? '/tasks' : '/calls'}>
+                            {calls ? 'My tasks' : 'Calls'}
+                        </Link>
+                    </div>
                 }
                 view={
                     <select
diff --git a/app/resources/js/Pages/Deals.jsx b/app/resources/js/Pages/Deals.jsx
index 67b2b34..12011b3 100644
--- a/app/resources/js/Pages/Deals.jsx
+++ b/app/resources/js/Pages/Deals.jsx
@@ -260,6 +260,11 @@ export default function Deals({ deals, totals, total, filters, pages }) {
             <Head title="Deals" />
             <SalesFilters
                 title="Deals"
+                primary={
+                    <Link className="btn" href="/quotes">
+                        All quotes
+                    </Link>
+                }
                 total={total}
                 filters={filters}
                 change={change}
diff --git a/app/resources/js/Pages/Leads/Index.jsx b/app/resources/js/Pages/Leads/Index.jsx
index b3f65f0..2bed833 100644
--- a/app/resources/js/Pages/Leads/Index.jsx
+++ b/app/resources/js/Pages/Leads/Index.jsx
@@ -164,14 +164,22 @@ export default function Index({
                 count={total}
                 busy={busy}
                 primary={
-                    <button
-                        type="button"
-                        className="btn btn-primary"
-                        onClick={() => openLead({ full: true })}
-                    >
-                        <Plus size={16} />
-                        Create Lead
-                    </button>
+                    <div className="flex flex-wrap items-center gap-2">
+                        <Link className="btn" href="/contacts">
+                            Contacts
+                        </Link>
+                        <Link className="btn" href="/brokers">
+                            Brokers
+                        </Link>
+                        <button
+                            type="button"
+                            className="btn btn-primary"
+                            onClick={() => openLead({ full: true })}
+                        >
+                            <Plus size={16} />
+                            Create Lead
+                        </button>
+                    </div>
                 }
                 view={
                     <select
diff --git a/app/tests/Browser/journey.spec.js b/app/tests/Browser/journey.spec.js
index 129f201..2ed4d51 100644
--- a/app/tests/Browser/journey.spec.js
+++ b/app/tests/Browser/journey.spec.js
@@ -70,9 +70,11 @@ function controls(page, keyboard) {
     }
     async function navigate(name) {
         if (await button('Open navigation').isVisible()) await activate(button('Open navigation'));
-        await activate(
-            page.getByRole('navigation', { name: 'Workspace' }).getByRole('link', { name, exact: true }),
-        );
+        const target =
+            name === 'Home'
+                ? page.getByRole('link', { name: 'Leviosa Boost CRM Home', exact: true })
+                : page.getByRole('navigation', { name: 'Workspace' }).getByRole('link', { name, exact: true });
+        await activate(target);
     }
     return { dialog, button, field, activate, enter, choose, navigate };
 }
diff --git a/app/tests/Browser/layouts.spec.js b/app/tests/Browser/layouts.spec.js
index e2812de..d72dce2 100644
--- a/app/tests/Browser/layouts.spec.js
+++ b/app/tests/Browser/layouts.spec.js
@@ -193,3 +193,39 @@ for (const zoom of [1, 2]) {
         });
     });
 }
+
+test('Workspace keeps the core routes and authorized Outlook with secondary pages inside their sections', async ({
+    page,
+    session,
+}) => {
+    const workspace = page.getByRole('navigation', { name: 'Workspace' });
+    const main = page.getByRole('main');
+    const link = (scope, name) => scope.getByRole('link', { name, exact: true });
+    const common = ['Leads', 'Deals', 'Calls', 'Invoices'];
+    const admin = [...common, 'Reports', 'Outlook'];
+    await session.signIn('sam');
+    await expect(workspace.getByRole('link')).toHaveText(common);
+    await session.signOut();
+    await session.signIn('alex');
+    await expect(workspace.getByRole('link')).toHaveText(admin);
+    await page.getByRole('button', { name: 'Toggle sidebar' }).click();
+    await expect(workspace.getByRole('link')).toHaveCount(admin.length);
+    for (const name of admin) await expect(link(workspace, name)).toBeVisible();
+    for (const [parent, shortcut, destination] of [
+        ['Leads', 'Contacts', 'Contacts'],
+        ['Leads', 'Brokers', 'Brokers'],
+        ['Deals', 'All quotes', 'Quotes'],
+        ['Calls', 'My tasks', 'Tasks'],
+    ]) {
+        await link(workspace, parent).click();
+        await link(main, shortcut).click();
+        await expect(main.getByRole('heading', { name: destination, exact: true })).toBeVisible();
+        await expect(link(workspace, parent)).toHaveAttribute('aria-current', 'page');
+    }
+    await page.setViewportSize({ width: 390, height: 844 });
+    await page.getByRole('button', { name: 'Open navigation' }).click();
+    await expect(workspace.getByRole('link')).toHaveText(admin);
+    await link(page.getByRole('dialog'), 'Leviosa Boost CRM Home').click();
+    await expect(page.getByRole('region', { name: 'My work' })).toBeVisible();
+    await expect(page.getByRole('dialog')).toHaveCount(0);
+});
```
