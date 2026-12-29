# Leviosa Boost CRM | Phase 3 of 4

## Billing, completion, files and communication previews

Extend Pending deals through acceptance and delivery. Record a signature or sample receipt, generate one invoice, track installments, complete work independently of any balance, and demonstrate a call and email without transmitting anything.

**Start here**  
Start from Phase 2. Confirm conversion preserves one inquiry ID, current quote versions cannot be silently replaced, and manual call outcomes use an atomic task update. Use the same actions for all entry points.

**Scope boundary**  
Stop with reconciled receipts, accessible sample PDFs, controlled fictional files and clearly simulated calls and mail. Leave organization reports, dashboard reconciliation and the full owner rehearsal for Phase 4. No actual telephony, email delivery, payment processor, file upload or signing integration.

**The demonstration that proves this phase**  
Prove both closing orders on separate jobs. As Sam, record Eli’s missing $150, finish his work with $500 outstanding, download the sample invoice and simulate a missed call for Jo. As Alex, verify a sample that is restricted for Sam.

## Execution rules for the coding agent

- Implement this phase in the application repository. Read project instructions, manifests, lockfiles, migrations, current changes and nearby tests first. Preserve unrelated edits. Work within the existing stack and conventions. Do not stop after writing a plan.
- Use the previous handoff when available. If it is missing, verify prerequisites in the code and tests. Repair a narrow prerequisite defect if needed and report it. If the prior application is absent, identify the missing phase rather than fabricating a replacement or pretending to pass its tests.
- Implement one usable flow at a time across data, server actions, UI and tests. Validate input and access on the server. Test successes, failures, refresh and duplicate submission. Keep the app runnable between steps. Use additive migrations and isolated test storage.
- Follow the existing Zoho-style mental model. Retain module names, saved lists, Quick Create, record actions, Info, Timeline and related records where introduced. His actual Zoho layout is unverified. Keep navigation order, visible columns and provisional rules easy to change.
- Work only on fictional records. Keep a visible demo indicator. No real client files, credentials in source, live provider calls, customer data imports, actual charges, external messages, pushes or deployments. Keep mock actions clearly labeled in history as well as on the button.
- Resolve routine implementation choices locally. Put uncertain business decisions in the decision log and continue with the reversible defaults below. A client answer is unnecessary for a local rehearsal.

## Shared record rules

The business calls its four stages **New lead → Pending → Closed → Completed**. A Lead represents one service inquiry. A Contact represents a person. A Deal represents commercial terms for one converted inquiry. A single person may return with another inquiry. Keep one authoritative stage per inquiry.

| Business event | Expected outcome |
| --- | --- |
| First contact | Create New lead once. Link a known person only after a deliberate match. |
| Convert | Link or create a Contact and one Deal. Preserve the stage, referral, creator and history. |
| Give a quote | First given version advances to Pending. Saving a draft leaves the current stage unchanged. |
| Record signature or first positive receipt | First valid acceptance marks Closed once. Demo default uses one invoice per accepted deal. |
| Finish work | Move Closed to Completed with explicit confirmation. Outstanding money and callback tasks remain visible. |
| Park open work | Store a separate flag and reason. Retain the previous stage. This is a reversible proposal for declined inquiries. |

Treat Referred by as the external broker, Entered by as the originating employee, and Owner as the current responsible employee. Keep task assignees distinct. Use a single service per inquiry for the demo. Do not calculate commissions. These choices, conversion at quote time and one invoice per deal are questions to validate with the owner.

## Stable rehearsal data

Use USD integer cents and date-only due dates. For a reproducible demo, use January 15, 2027 at noon in `America/New_York` as the initial business clock. Keep the timezone configurable. Use stable fixture keys independent of database sequence numbers. Reset must restore the following starting state before any walkthrough actions.

- **Team** — Alex is the demo admin and Sam is the employee. Sam owns the example call queue. Both can work on fictional sales records. Only Alex can reset the demo and manage the directory.
- **Services** — Maxed-out credit card relief, Quick credit repair, Inquiry removal, and Card stacking and business lines of credit. Keep the last service as one option.
- **Brokers** — Getzy, Aharon, Chaim Herman and Nissi. Keep this list editable. Also support Direct and Unknown as separate sources.
- **Scope** — Create four named people plus 20 background inquiries with fictional contact details. Give each named example an explicit walkthrough key and propagate it to any repeat inquiry. Isolate background data from walkthrough reports. Use reserved email addresses and fictional phone numbers only.

| Key and person | Contact | Starting record |
| --- | --- | --- |
| maya · Maya Torres | maya@example.test · +1 202 555 0101 | Aharon referred a $300 Inquiry removal job, signed and fully paid in December 2026 and completed that month. No new Getzy job exists at reset. |
| eli · Eli Reed | eli@example.test · +1 202 555 0102 | Nissi referred a $1,000 Quick credit repair job signed January 2. Paid $250 on January 2 and $100 on January 10. Four $250 rows are due January 2, January 10, February 10 and March 10. |
| jo · Jo Park | jo@example.test · +1 202 555 0103 | Direct. $600 Maxed-out credit card relief quote given January 12. Pending, with no invoice. Sam has one open callback for January 15 at 10 a.m. |
| rae · Rae Lin | rae@example.test · +1 202 555 0104 | Chaim Herman referred an unconverted inquiry on January 14 for Card stacking and business lines of credit. Sam owns it. No prior call or open scheduled call. |

Add the portions of the fixtures supported by the current schema. Seed real linked records for already implemented features. In Phase 1 preserve the people, inquiry keys and prior ownership or source. In Phase 2 represent prior deals, activities and quote history. In Phase 3 add the actual demonstration ledger and completion facts. In Phase 4 calculate all reports from those rows. Never hardcode fixture amounts into a screen or a production query.

Use explicit event times in chronological order when creating the samples. An example history is Maya quoted December 8, accepted and paid December 9 and completed December 15. Eli was quoted January 1 before acceptance. Jo’s one-payment quote can use January 22 as the proposed due date. Keep fictional setup dates documented and editable.

## Extend the existing records before changing any screens

Trace one given quote through its inquiry, contact, deal, schedule and timeline. Trace a manual call through the task service and Home. Locate the shared authorization policy, business clock, transaction helper, seed builder, file area and request retry mechanism. Reuse their conventions. Run the conversion, quote revision, callback and parked-lead tests against the previous schema first. Capture their results so regressions are distinguishable from existing failures.

Add migrations in dependency order. Keep previous IDs, routes, saved filters, task links and quote versions intact. Introduce nullable fields before enforcing new relationships. Backfill legacy call and email entries with manual origin only when their history supports that classification. Preserve an unknown origin for anything ambiguous. Never infer acceptance from conversion, a given quote, a deposit schedule or the presence of a sample agreement. Inspect any existing Closed or Completed fixtures and rebuild their explicit financial history in the fixture builder. Flag unexplained historical gaps without inventing receipts.

| Record | Persistent evidence and constraints |
| --- | --- |
| Deal | Reference the accepted quote version. Store first close instant, cause, frozen total, service, source kind, optional broker and display labels. Store completion time, actor and note separately. Read stage from the inquiry. |
| Signature confirmation | Keep one staff confirmation per accepted deal with reference, occurrence time, recorded time and authenticated actor. Never capture a signature image. |
| Invoice | Make deal ID and human-readable sample number independently unique. Store the issue date, quote version, display name, service, currency and agreed total at acceptance. |
| Due row | Copy sequence, type, business due date and positive amount. Enforce unique sequence per invoice. Keep the deposit as one row. |
| Receipt | Reference one invoice. Store positive amount, received date, reference, actor, recorded time and request identifier. Keep receipts append-only. |
| Allocation | Link one receipt to one due row on the same invoice. Require a positive amount and one link per pair. Enforce matching invoice IDs with composite references or equivalent checks. |
| Timeline | Reference each underlying action once by event kind and source ID. Enforce one first-close transition and one completion per inquiry. Keep event time separate from insertion time. |

Use integer USD cents throughout storage, actions and tests. Interpret entered business dates in `America/New_York` with the demo clock on `2027-01-15`. Store instants in UTC and preserve date-only values as dates. Reuse the configured clock in validators, PDF rendering and test factories. Avoid silently converting a local due date to the previous day.

## Implement one transaction for the first signature or receipt

Expose equivalent application actions to `recordSignature(dealId, quoteVersionId, occurredAt, reference, requestKey)` and `recordReceipt(dealId, quoteVersionId, amountCents, receivedOn, reference, requestKey)`. Pass the current demo dataset generation with mutations so an old browser tab cannot write into a restored dataset. Resolve identity and permissions on the server. Ignore client-supplied authors, totals or desired stage.

1. Authenticate, authorize the specific deal, check the dataset generation and normalize the input. Require a real calendar date on or before the demo date. For a first receipt on a date-only form, use its local business date for comparison with the given date. For same-day acceptance, record a closing instant no earlier than the given event. Block acceptance before the quote was given and later receipts before invoice issue. Explain these provisional limits at the relevant field.
2. Generate a request key once per form submission and retain it through timeout, refresh recovery and retry. Within a transaction, claim a unique key scoped to dataset, actor and action. Compare the normalized payload with any existing claim. Return the saved result IDs for an identical committed request. Reject reuse with changed data. Wait for an in-flight identical request or return a retryable response. Roll back unsuccessful claims with the transaction.
3. Lock the inquiry, deal, relevant quote and existing invoice in the same order for every mutation. Recheck authorization, relationships, parking status, selected version and stage. Reject a stale or unrelated version with a link to review current terms. Never switch the selected amount behind the user's back.
4. For first acceptance require Pending and the current given version. Revalidate positive ordered schedule rows and exact equality to the quoted total. Freeze that version, its terms and the deal's attribution. Preserve Direct and Unknown as distinct sources. Reserve a unique sample invoice number using a transactional counter or database sequence. If the database lacks row locks, use its serialized write transactions, uniqueness constraints and bounded retries to enforce the same outcome. Create the invoice and due rows. Set the first close instant and cause, transition the inquiry to Closed and append one stage event.
5. For an already accepted deal, reuse the existing invoice and frozen version. Allow a later signature after payment or a receipt after completion. Return the original confirmation for an equivalent second signature. Explain conflicting signature evidence without overwriting the original. Keep the original close instant and completed stage untouched.
6. Save the signature evidence or run the receipt allocation below in this same transaction. Record the corresponding timeline entry, persist the result IDs and commit. Roll back all writes on any failure, including a failed allocation or event insert. Render PDFs on demand after commit so a print failure can be retried independently.

Serialize competing quote revision and acceptance actions against the same deal. Reject edits or new revisions once accepted. Preserve prior versions for inspection. On a race between payment and signature, let the second valid action attach its own evidence to the winning invoice. If both actions claim the final unpaid amount, recheck the balance after locking and reject the excess request.

## Allocate cash and expose one calculation to every view

Parse a decimal input string exactly. Accept up to two fractional digits and reject blanks, zero, negative amounts, unsupported precision, nonnumeric values and overflow. Never parse money through binary floating point. Read the invoice and all posted receipts under the transaction lock. Reject amounts above the current remaining cents and return the maximum allowed.

Order dues by date then sequence. For each row calculate its original amount less existing allocations. Apply the lesser of that remainder and the unallocated receipt amount. Skip zero portions. Insert each resulting allocation and decrease the unallocated receipt amount until zero. Assert the new allocations sum to the receipt, every row stays within its face value and all invoice allocations reconcile to all receipts. Abort on any discrepancy. Permit early payment against future rows. Keep the allocation evidence visible beneath each receipt.

Implement `invoiceSummary(invoiceId, asOfDate)` as a shared read model. Exclude invoices issued after the cutoff. Consider only receipts received through the cutoff and allocations belonging to those receipts. Sum receipts independently from dues so a payment split across three rows contributes once. Calculate the following fields for invoice detail, related lists, printing and later reports.

- Show paid as qualifying receipts and balance as original total minus paid. Return Unpaid, Part paid or Paid according to these two values.
- Sum remaining portions with a due date strictly before the selected day into overdue. Show Due today separately. Preserve Part paid when a portion is also overdue.
- Return the earliest still-open obligation with its date and unpaid amount. Explicitly mark it overdue when applicable. Show no next due date once fully paid.
- Expose the first-close amount and receipt amounts as separate dated facts with frozen service and referral references. Keep completion independent. Leave grouping and report navigation to the reporting pass.

## Connect forms, invoices and the board

Wire the same actions to the given quote, deal header, keyboard Move menu and drag destination. On a proposed move to Closed, offer Record signed agreement and Record payment. Show customer, service, version, total, schedule and resulting stage before confirmation. Explain that a signature records staff confirmation and a payment records fictional funds already received. Use reference, date and amount fields as appropriate. Never ask for account or card details.

Keep the card in its persisted column until success. On cancellation restore focus to the triggering control. On validation failure retain input, associate errors with fields and focus the first invalid field. For an outdated version show the selected and current values side by side. Require review and a fresh submission. On success refresh affected related lists, board totals, timeline and search results. Announce the outcome with a focusable invoice link. Avoid a duplicate success event on replay.

Activate Invoices in the existing navigation. Support number search and filters for customer, payment state and overdue. Show the due schedule, receipt history and allocations in invoice detail. Generate a printable, selectable-text PDF with SAMPLE on every page, invoice number, issue date, customer, service, total, paid, balance, overdue and remaining schedule. Keep payment links and internal notes out. Repeat table headings after page breaks, preserve currency alignment and check long service names. Use the same calculation for every fresh download. Serve a retryable error if generation fails.

## Complete work without clearing the ledger

Add a Closed work saved view showing owner, service, first close date, next task and balance. Reuse the task editor for the next work item. In Complete work, show the open balance in text, ask for explicit confirmation and offer an optional internal note and collections callback. Require an assignee and valid due time when a callback is selected.

Implement `completeWork(dealId, note, optionalCallback, requestKey)`. Lock and validate the deal and inquiry. Accept only Closed work, returning existing completion evidence on a retry. Save the authenticated employee, completion instant, note, stage change, timeline evidence and any chosen task together. If task creation fails, leave work Closed and keep the user's entries. Preserve every existing task, receipt, file, broker link and invoice. Remove the job from the open work view, expose it under Completed and keep its outstanding balance actionable. Ensure the callback queue can still surface collections for a completed job.

## Enforce sample file permissions at every entry point

Use the five categories ID, Social Security card, Credit reports, Invoices and Agreements. Create a contact file reference with category, approved template key, optional deal or invoice link, added time, actor and source. Verify that linked records belong to the same contact. A contact view may aggregate authorized samples across jobs. A deal view must exclude another job's private attachments. Reuse one generated invoice reference per invoice and resolve its current PDF on demand.

Offer Add sample file with a local catalog of visibly fictional placeholders. Reject arbitrary paths, URLs, file bytes and unknown templates on the server. Allow preview, category correction and confirmed removal of user-added sample links. Keep generated invoices read-only here. Changing or removing a sample agreement must never alter signature status.

For the provisional demo policy, let Alex access all five categories. Restrict ID and Social Security card previews to Alex. Allow Sam the other fictional categories. Authorize both template and category so changing a label cannot expose restricted content. Check source and target permissions for edits. Filter restricted items before counts, search, timeline and related-list serialization. Recheck permissions for direct preview and download requests. Keep templates outside public assets and prevent cached previews from surviving sign-out. Test copied links and mismatched contact IDs.

## Build local communication previews on the existing activity service

Launch the Simulated call panel from a record or queue. Resolve the inquiry and optional task, show phone label, last note and linked deal when available. Support unconverted inquiries. Offer Start demo call, End and Cancel. Enforce one active session per employee across tabs with a stable session ID, start time and expiry. Use a monotonic elapsed timer for display while business timestamps follow the demo clock. Allow recovery or cancellation after interruption. Keep elapsed seconds out of live screen-reader announcements.

After End, collect Connected, No answer, Busy or Wrong number, notes and optional follow-up. Require a callback or stop reason for No answer. Submit `finishDemoCall(sessionId, outcome, notes, nextAction, requestKey)`. Lock the session and original task, validate that the task still belongs to the inquiry and remains actionable, and reuse the manual call transaction. Save one simulated activity with actor, start, end, duration and outcome. Complete the old callback, create any replacement and finish the session atomically. Enforce one completed activity per session. Leave the queue selection unchanged on failure. Advance only after success and refresh Home counts. Cancellation creates no completed activity.

Open Email preview with a fictional recipient, subject, plain-text body and optional quote from the same deal. Save drafts separately with author, inquiry, selected version and revision number. Reject stale overwrites and preserve the editor text. Simulate send must consume the selected draft revision once, append one outgoing preview and confirm that no message left the application. Provide a separate fictional incoming reply example. Keep drafts out of completed activity counts. Preserve manual versus simulated origin across all filters and history views.

Keep preview labels visible in dialogs, confirmations and timeline rows. Omit phone links, mail handlers, microphone access, transport clients, provider jobs and remote attachments. Disable external requests in the test environment and fail tests on any attempted delivery. Provide controlled demo-only failures for call and draft saves. Keep notes, recipient, selected job and retry key on failure. Verify keyboard operation, visible focus, readable status text, labeled fields and manageable dialogs on narrow screens.

## Prove isolation, recovery and compatibility

Run each test with a fresh fixture or isolated transaction. Assert stored evidence as well as displayed results. Exercise the actual request handlers for permissions, conflicts and retries.

- Upgrade a previous database containing a draft, a given quote, an open callback and manual history. Confirm their IDs, URLs, counts, origins and stages survive. Run the migration again through the normal migration runner.
- Race a signature with a first receipt in two independent sessions. Assert one invoice and one first close. Inject failure after invoice creation and again after allocation. Confirm complete rollback and a successful same-key retry. Simulate a lost success response and verify replay recovers the original IDs.
- Allocate 40,000 cents across two 25,000-cent dues. Assert allocations of 25,000 and 15,000. Check a historical cutoff before the receipt, the due-day boundary and full payoff. Race two final receipts and confirm no negative remainder.
- Verify Eli's invoice, printed output and completed job agree after the catch-up payment. Post a later fictional receipt and verify no new close. Test a cancelled completion and a failed collections callback independently.
- Open a restricted template as Alex, then sign in as Sam and retry by URL, search, recategorization and browser Back. Verify no protected preview appears. Confirm an ordinary invoice remains available.
- Interrupt Jo's callback replacement, retry and verify one activity plus one future task. Cancel a cold-call preview on Rae. Save, fail and retry an email draft, then simulate sending twice. Confirm the one outgoing event, separate reply and no external requests.
- Extend the guarded admin reset to restore invoice counters, due rows, allocations, confirmations, file links, tasks and sample histories together. Invalidate draft state, active sessions, command keys, old forms and cached PDFs. Reset twice and compare business records, stable IDs and baseline totals. Keep observation notes outside the reset. Re-run all earlier workflow tests before reporting results.

## Checklist mapped to the original tracker

These are work item IDs from the original 14-part plan. The folder number is the build sequence. Record results under the existing IDs. The instructions above define how to implement them.

### 08 · Close sales and record payments

- [ ] **08.1** Create both closing actions
- [ ] **08.2** Make closing atomic
- [ ] **08.3** Prevent duplicate financial rows
- [ ] **08.4** Generate the invoice
- [ ] **08.5** Post partial receipts
- [ ] **08.6** Separate payment labels
- [ ] **08.7** Handle exceptions deliberately

**Acceptance evidence**

- [ ] **08.A** Signature first on $1,000 creates a Closed deal with $0 paid. A later $250 receipt leaves $750 due. There is one invoice and one booked sale.
- [ ] **08.B** Payment first on an identical deal closes it with $750 due. Retrying and then adding the signature produces one receipt and one invoice.
- [ ] **08.C** Eli pays $150 toward his overdue row. The invoice, PDF and related list show $500 paid, $500 remaining and $0 overdue. A $501 receipt is rejected.

**Question for the owner**  
Do you issue a single invoice or one per installment? Who records money received, and does the CRM ever collect the payment itself?

### 09 · Track finished work and client files

- [ ] **09.1** Create a handoff view
- [ ] **09.2** Link files to the right level
- [ ] **09.3** Simulate document intake
- [ ] **09.4** Reuse generated invoices
- [ ] **09.5** Demonstrate limited access
- [ ] **09.6** Implement Complete work
- [ ] **09.7** Preserve discoverability

**Acceptance evidence**

- [ ] **09.A** Complete Eli’s job after the catch-up receipt. The board moves one card, the invoice still shows $500 due and no extra sale appears.
- [ ] **09.B** A restricted sample cannot be previewed by Sam from a copied link. Alex can open it. A refreshed record lists each linked invoice once.
- [ ] **09.C** Completing an unaccepted quote is blocked. Cancelling the completion dialog leaves the stage, tasks and balance unchanged.

**Question for the owner**  
What has to happen between signing and finishing? Who may see each file, and can the job be finished while money is still owed?

### 10 · Preview calling and email

- [ ] **10.1** Add a clear preview mode
- [ ] **10.2** Build the call panel
- [ ] **10.3** Capture call outcomes
- [ ] **10.4** Reuse the activity model
- [ ] **10.5** Build an email preview
- [ ] **10.6** Show context in Timeline
- [ ] **10.7** Rehearse failure and retry

**Acceptance evidence**

- [ ] **10.A** One simulated call opened from Jo’s queue creates one completed call on the matching record and one future callback. No external call is placed.
- [ ] **10.B** Saving an email draft produces no sent activity. Simulate send creates one labeled item with the correct deal and no delivery claim.
- [ ] **10.C** Cancelling a preview creates no completed contact event. Retrying after an error preserves the entered notes and never skips a queue item.

**Question for the owner**  
Which phone system and mailbox do you use today? Do you need incoming calls, replies, recordings or only outgoing activity history?

## Reference behavior

Use the interaction patterns below as a reference if needed. The prototype runs without a Zoho account or API connection. These links do not describe the client’s personal settings.

- [Working with invoices](https://help.zoho.com/portal/en/kb/crm/manage-inventory/invoices/articles/invoices)
- [Call logging](https://help.zoho.com/portal/en/kb/crm/sales-force-automation/activities/articles/log-calls)
- [Record timeline](https://help.zoho.com/portal/en/kb/crm/manage-crm-data/timeline/articles/timeline-in-record-detail-page)

## Handoff and stopping rule

Before returning, run the project’s applicable lint, build, unit, integration and browser checks. Report actual commands and outcomes. If a tool is unavailable, use the nearest meaningful check and label the unverified portion. Do not edit the supplied instruction or pretend that a checklist is test evidence.

Create or update `docs/leviosa/phase-03-handoff.md` in the application repository. Include these sections in the file and summarize them in the final response.

1. **Delivered behavior** with routes, changed files, migrations, sample screens and relevant tracker IDs.
2. **Run locally** with the exact commands used for setup, start, sample sign-in method, reset and testing. Omit passwords and tokens.
3. **Verification** with each acceptance ID, Pass, Fail, Blocked or Awaiting owner, and a test name or reproducible observation. Include any pre-existing failures.
4. **Open decisions** with provisional behavior, user impact, owner question and the smallest likely change.
5. **Next handoff** with remaining blockers and records or actions that must be reused.

Do not start another phase in the same run unless explicitly requested. Stop here with a candid readiness statement.

Phase 4 needs first-close facts, service and broker snapshots, dated stage history, receipt and allocation queries, as-of balances, completion records and the sample reset command. State how to identify each contribution without multiplying amounts.
