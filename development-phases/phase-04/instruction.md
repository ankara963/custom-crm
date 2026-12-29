# Leviosa Boost CRM | Phase 4 of 4

## Reporting, release checks and the owner demo

Connect reports to the actual records, make every figure explainable, verify the entire prototype and prepare a 30-minute discovery meeting. Keep engineering results and human decisions separate.

**Start here**  
Start from Phase 3. Inspect earlier handoffs, the role policy, manual and simulated timeline events, frozen first-close facts, date rules, reset mechanism and sample PDF behavior. Use the existing backend as the only source of report data.

**Scope boundary**  
Finish at a verified local prototype and a review package. Only implement feedback already provided and clearly authorized within scope. An owner meeting, production estimates, migration, vendor onboarding and deployment are separate steps.

**The demonstration that proves this phase**  
Reset, run the full four-person walkthrough and display the records behind each total. A new Getzy signature raises bookings to $2,200. Eli’s receipt raises cash to $500. The open balance is $1,700. The overdue amount falls to zero.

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

## 1. Establish the starting state before adding dashboards

Use the same application, staff accounts and business clock as the previous phases. Confirm that a lead can be converted, a quote can be given, the first acceptance can create an invoice, a partial receipt can be allocated and a completed job can retain a balance. Confirm that all outbound actions are still simulated. Run the existing tests first. Record any inherited failure separately from a newly introduced defect.

Inspect the schema and existing read services for inquiry stage history, deal attribution frozen at close, invoice dues, payments, allocations, task visibility and document permissions. Record the actual table and field mappings in your handoff. Build on those records. A UI-only chart with hardcoded totals or a second ledger would make the rehearsal meaningless.

The development goal is a demo-ready build that can explain every reported number. The human goal is to learn how the client actually uses Zoho. Finish the software, fixtures, tests and rehearsal materials independently. Leave human review marked pending unless authorized meeting evidence is available.

## 2. Implement the report calculations before the screens

Create a shared query service or equivalent. It accepts the viewer, business date range, filters, metric and grouping. Return the interpreted period, scope, unit, aggregate, relevant record identifiers or drill-down query and a plain-language definition. Authorize the viewer first and apply the same visible-record rules to summary and detail.

| Metric | Unit and event | Calculation |
| --- | --- | --- |
| Current pipeline | Inquiry ID at the current demo time | Count each inquiry once at its latest stage. Exclude parked work by default. Include both unconverted leads and converted jobs. Label the snapshot as current and keep a separate Parked count. |
| Entered a stage | Distinct inquiry ID per stage within the selected period | Count actual dated stage transitions, including initial New lead. Conversion is not a stage change. A job can legitimately appear in more than one stage column. |
| Won jobs | Deal ID with first close in the period | Count one first acceptance per deal. Retain it even after completion. |
| Booked amount | Frozen total at the first close | Sum the accepted amount exactly once per won job. Neither deposits nor revised drafts add booked value. |
| Cash collected | Individual posted receipt dated in the period | Sum each receipt once, even when allocated to multiple dues. Payments on old sales belong in their own receipt period. |
| Outstanding | Invoice issued by the selected end date | Sum original invoice amounts less all qualifying receipts through that day. Ignore the selected start date for this balance. Include completed jobs. |
| Overdue | Unpaid portions at the selected end date | Use the Phase 3 invoice calculation on dues dated strictly before that day. A payment received later cannot reduce an earlier historical balance. |
| Completed work | Inquiry ID with completion event in range | Count jobs finished in the period. A $0 balance alone never finishes a job. |

Use the chosen business timezone. For event timestamps, compute local midnight on the start day and local midnight on the day following the inclusive end. Convert both bounds to stored instants. Use a start-inclusive and end-exclusive comparison. Compare true date-only fields to calendar days without a UTC date conversion. Reject malformed, reversed and unsupported future ranges with a clear error. Cap current presets at the demo date and display that date. Implement Today, This week, This month and Custom. Use Monday as week start. A current snapshot must not change when only a historical period filter changes.

Aggregate bookings, receipts and invoice balances separately before combining by stable broker or service ID. If one source has zero activity for a dimension, keep the dimension and fill the missing measure with zero. A real zero and an unavailable metric need different labels. Never use a sum of distinct dollar amounts to remove duplicates, since two real jobs can have the same price. Test identical-price jobs and a split receipt explicitly.

For a won job, use frozen broker, source and service on the deal. Keep Direct and Unknown separate. Preserve deactivated brokers in historical results. For workload views use the current inquiry source and interest. Name each grouping clearly. An employee who entered or owns the lead does not automatically earn its referral credit.

## 3. Add useful Reports and Home screens

1. Activate Reports in the existing sidebar. Provide a compact selector for Pipeline, Stage entries, Sales by service, Sales by broker and Collections. Keep the layout consistent with the Leads and Deals toolbar. Reuse the view picker, date controls, filters and clear-all behavior.
2. Put the active range, timezone, scope, grouping and record type beside the report title. Include the Walkthrough scope for the four example people and a distinct All demo data scope. Drive this through stable fixture membership or identity links. A typed search for four names is insufficient. Returning inquiries linked to Maya must inherit walkthrough membership.
3. Display the grouped results as an accessible table first. Right-align amounts with two decimals. Supply row and grand totals, meaningful column labels, a text definition for each metric and a compact loading state. Optional charts use the same rows and link to the same drill-downs. A chart must never be the only representation.
4. Link every nonzero count or amount to the corresponding underlying records, including the group, period, metric, scope and active filters. A booked amount opens deals. Cash opens receipts. An outstanding total opens invoices at the selected cutoff. Preserve the historical cutoff when opening details, or explicitly distinguish the current ledger from the historical amount.
5. Preserve filters in the route. Support a direct refresh, a new tab, Back and forward navigation. Include Clear filters, Retry and a permission-aware empty state. Ignore stale responses after rapid filter changes. Totals apply to all matching rows, independently of the displayed page size.
6. Keep Sam's Home focused on overdue items, scheduled calls and assigned work. Give Alex a management section with booked sales, cash collected, open balance, completed jobs and a service or broker breakdown. Use Alex for organization-wide reporting in the prototype. Document this as a temporary permission choice. Keep Sam's operational lists functional.
7. Verify the actual server endpoints, exports if already present, and saved view links enforce the same viewer scope. No identity document preview or file content belongs in a report. Do not add a report designer, external analytics integration, or spreadsheet export just to complete this phase.

## 4. Build deterministic reporting tests

Run the following as a separate test group. Use a fresh sample dataset, the Walkthrough filter and January 1–15, 2027. Keep the four original people and follow the same order as the owner demo. Assert raw integer cents, rendered currency and the IDs in every drill-down.

| Metric | Fresh reset | After Maya signs | After Eli pays $150 and completes |
| --- | --- | --- | --- |
| January won jobs | 1 | 2 | 2 |
| January booked | $1,000 | $2,200 | $2,200 |
| January cash | $350 | $350 | $500 |
| Balance at Jan 15 | $650 | $1,850 | $1,700 |
| Overdue at Jan 15 | $150 | $150 | $0 |
| January completions | 0 | 0 | 1 |
| Getzy booked and collected | $0 and $0 | $1,200 and $0 | $1,200 and $0 |
| Current counts in stage order | 1 / 1 / 1 / 1 | 1 / 1 / 2 / 1 | 1 / 1 / 1 / 2 |

Start a new Getzy referral linked to Maya. Convert and give a $1,200 Quick credit repair quote due January 22. Record the signature on January 15. Record Eli's catch-up receipt on January 15 and mark his work complete. Log Jo's unanswered call and reschedule for January 16. Confirm this last operation changes the callback queue and leaves financial totals unchanged.

Add these independent cases outside the four-person walkthrough. Restore the baseline after each.

- Move the test clock into February. Close a job in January and pay it in February. Verify the January close is counted once, February cash is correct and January outstanding remains unchanged.
- Give a quote at the last local minute of one month. Accept it at the first instant of the next. Check stage entries, sales and both drill-downs.
- Reassign a won job and deactivate its original broker. Historical source credit stays unchanged. A Direct job and an Unknown job remain separate rows.
- Post one $400 receipt across two $250 installments. Its allocations are $250 and $150. Cash is $400. Job quantity remains one. Verify zero-result periods and a filter that removes every row.
- Verify four people can account for five requests after Maya returns. The converted-only board has four cards at the end. Rae remains outside it.

## 5. Run end-to-end regression and visual checks

Automate core paths with the existing test runner and browser tooling. Prefer stable user-facing selectors and accessible names. Use independent database connections for contention tests. Exercise real backend handlers with local fakes at the external boundaries. Add the following scenarios even if the happy path already passes.

| Area | Failure or action | Must hold |
| --- | --- | --- |
| Signing and payment | Run both orders, retry a request and race two staff on one remaining balance | One closing event and one invoice. Each valid receipt posts once. Excess is rejected. |
| Transaction recovery | Fail invoice creation or a receipt allocation | No partial close or stray receipt remains. Retry succeeds once. |
| Version conflict | Accept an old quote from a second tab | No stale acceptance. The user sees the current version and can review it. |
| Full payment | Pay the entire amount before recording the signature | Paid, $0 due and still Closed until work is finished. |
| Missed callback | Fail the replacement task insert or cancel a preview | No phantom call or lost queue item. A successful retry creates one replacement. |
| File restrictions | As Sam, try an admin-only preview via copied URL, search, related lists and Back after sign-out | Restricted content does not appear. Allowed samples still work. |
| Reset | Reset twice, then submit a form left open before reset | Baseline restored both times. The old form cannot change fresh data. |
| External effects | Exercise every call, email, signing, document and receipt preview | No real delivery, upload, charge, signing or external provider request occurs. |

Check the complete app at viewport widths 1440, 1280, 768 and 390 px. Run the desktop workflow at 200% zoom, then keyboard-only. Inspect button label centering, icon baselines, consistent dropdown styling, sticky columns, tab order, disabled states, clipping, long service names, error placement, focus return and scroll restoration. Verify that drag operations have a keyboard equivalent. On narrow screens keep the main action reachable and restrict horizontal scrolling to necessary tables. Open generated PDFs and inspect long schedules, totals, page boundaries, repeated table labels and SAMPLE markings.

Save evidence from fictional accounts only. Include the tested build identifier or timestamp, test commands, result counts and the relevant route or screenshot for any defect. Block a demo-ready claim for an incorrect total, data loss, an exposed restricted file, accidental outbound activity or a broken core journey. Fix those defects first. Repeat the full script from reset after the last correction. Do not call unexecuted checks passed.

## 6. Deliver a presenter runbook and an owner decision log

Create `docs/leviosa/demo.md` with actual local start, sign-in, reset and recovery commands, the sample role switch, tested build, current limitations, expected totals and a fallback route if one step fails. Keep instructions usable by a colleague who did not build the app. Keep sample screenshots private to the project. Extend `docs/leviosa/decisions.md` without deleting previous entries.

For each observed task capture the person's own words, expected outcome, actual result, first click, hint needed, affected role, original tracker ID, decision, priority, responsible person and follow-up date. Distinguish unaided, assisted and blocked. Leave unknown answers and owners open. Keep the log outside database reset. A rehearsal by the coding agent is never evidence of client acceptance.

### Run this 30-minute sequence with the owner

| Minutes | Give the owner this task | Watch for |
| --- | --- | --- |
| 0–3 | Find the people you need to call today. | First click, preferred Zoho list and missing columns. |
| 3–9 | Getzy referred Maya again. Quote $1,200 due January 22. | Converting a lead, matching a returning contact and referral credit. |
| 9–13 | Maya signed today but has paid nothing. Update her record. | Whether signature wins the job, starts work or triggers another action. |
| 13–18 | Eli paid the missing $150. Find his balance and finish his job. | Invoice structure, $500 remaining and ownership of collections. |
| 18–22 | Jo missed a call. Try again tomorrow. What if she declines? | Queue behavior and lost-lead expectations. Keep the decline hypothetical. |
| 22–26 | As Alex, show Getzy's January sales and the jobs behind them. | Whether the owner reads $1,200 booked or $0 cash and why. |
| 26–30 | Which things would make you reopen Zoho tomorrow? | Read back three decisions and agree who will answer the open items. |

### Stop at the right boundary

Before a meeting, complete the tested build, presenter runbook, blank observation rows and a clearly labeled rehearsal. Mark human-only checks **Awaiting owner** in the handoff. In the existing tracker leave those rows open with the reason in Notes. Do not invent answers or contact the client.

When authorized owner feedback is supplied, separate defects from new scope. Assign Unresolved, Demo fix, Launch, Later or Out of scope. For every confirmed Launch item write a Given/When/Then example, affected screens and reports, required data, dependency, owner and verification method. Rehearse changed tasks again. Record actual outcomes separately from proposed behavior.

Prepare `docs/leviosa/next-scope.md` as a draft. Split core fixes, provider integrations, migration, operational readiness and optional additions. Include provider ownership, sandbox availability, error handling and costs to verify. Include redacted field inventory, volume, file types, mapping, deduplication, test import, reconciliation and fallback for migration. Flag production access design, genuine document intake and retention decisions for separate review. Keep prices, launch dates and acceptance pending where evidence is missing. Do not connect providers, import real records or deploy as part of this instruction.

## Checklist mapped to the original tracker

These are work item IDs from the original 14-part plan. The folder number is the build sequence. Record results under the existing IDs. The instructions above define how to implement them.

Items 13 and 14 combine preparation with human review. Complete the rehearsal and draft documents now. Keep the second-person verification in 12.C open until it is actually observed. For 14.7 prepare a proposed follow-up agenda and leave scheduling to the owner. Leave any owner observation, meeting, approval or unconfirmed change open until actual feedback is supplied.

### 11 · Build reports the owner can verify

- [ ] **11.1** Define date filters
- [ ] **11.2** Report current workload
- [ ] **11.3** Report stage entries
- [ ] **11.4** Summarize sales
- [ ] **11.5** Summarize collections
- [ ] **11.6** Finish Home and drill-downs
- [ ] **11.7** Reconcile against examples

**Acceptance evidence**

- [ ] **11.A** On the four-case January baseline, booked sales are $1,000 and cash received is $350. The prior $300 completed job is outside January.
- [ ] **11.B** After the scripted changes, booked value is $2,200 and cash is $500. Getzy has $1,200 booked and $0 collected. Each figure opens the correct rows.
- [ ] **11.C** A job closing in January and paid in February appears once in January sales and in February cash. Later completion leaves both intact.

**Question for the owner**  
When you ask how much a broker sold this month, do you mean accepted deal value, cash received or both? Which date do you use?

### 12 · Test the whole prototype

- [ ] **12.1** Automate the main journey
- [ ] **12.2** Test interrupted work
- [ ] **12.3** Review the interface
- [ ] **12.4** Check common screen sizes
- [ ] **12.5** Test role boundaries
- [ ] **12.6** Triage problems
- [ ] **12.7** Run a clean rehearsal

**Acceptance evidence**

- [ ] **12.A** Both scripted closing paths pass after a reset. The source rows, invoice, PDF, board totals and report calculations agree.
- [ ] **12.B** The main path works with keyboard and pointer. Long text, empty states and errors remain readable at the chosen test sizes.
- [ ] **12.C** There are no unresolved demo blockers. A second person can sign in, find today's calls and restore the starting point with the runbook.

**Question for the owner**  
What still takes you longer here than it does in Zoho, and which field or action do you instinctively look for first?

### 13 · Run the owner-led demo

- [ ] **13.1** Prepare the session
- [ ] **13.2** Begin with a familiar task
- [ ] **13.3** Test a repeat referral
- [ ] **13.4** Test collections and work
- [ ] **13.5** Test communication
- [ ] **13.6** Test owner reporting
- [ ] **13.7** Read decisions back

**Acceptance evidence**

- [ ] **13.A** For each major task, record whether the owner completed it unaided, needed a hint or could not finish. Capture the first point of confusion.
- [ ] **13.B** The owner sees the difference between a saved receipt and a charge, as well as between a preview and an actual sent message.
- [ ] **13.C** The decision log covers conversion, broker attribution, billing, work completion and reporting, with unresolved items clearly marked.

**Question for the owner**  
If you had to run tomorrow’s work here, which three things would force you to go back to Zoho?

### 14 · Turn feedback into a build scope

- [ ] **14.1** Classify every observation
- [ ] **14.2** Revise the smallest thing first
- [ ] **14.3** Write testable decisions
- [ ] **14.4** Scope live integrations
- [ ] **14.5** Scope migration and documents
- [ ] **14.6** Prepare the next proposal
- [ ] **14.7** Schedule the second walkthrough

**Acceptance evidence**

- [ ] **14.A** Every launch item has a named owner, dependency, acceptance example and evidence. Open questions remain visible and unpriced where scope is unclear.
- [ ] **14.B** Any changed business rule has a regression test and traceable impact on reports. Previously successful tasks still work.
- [ ] **14.C** The next proposal distinguishes prototype fixes, production work and optional follow-ons. The demo has no live-service or go-live claim.

**Question for the owner**  
Which Zoho features and historical records must work on day one, and what can wait until after the team switches?

## Reference behavior

Use the interaction patterns below as a reference if needed. The prototype runs without a Zoho account or API connection. These links do not describe the client’s personal settings.

- [Reports](https://help.zoho.com/portal/en/kb/crm/faqs/reports/articles/faqs-reports)
- [Module views](https://help.zoho.com/portal/en/kb/crm/customize-crm-account/managing-module-views/articles/module-views)

## Handoff and stopping rule

Before returning, run the project’s applicable lint, build, unit, integration and browser checks. Report actual commands and outcomes. If a tool is unavailable, use the nearest meaningful check and label the unverified portion. Do not edit the supplied instruction or pretend that a checklist is test evidence.

Create or update `docs/leviosa/phase-04-handoff.md` in the application repository. Include these sections in the file and summarize them in the final response.

1. **Delivered behavior** with routes, changed files, migrations, sample screens and relevant tracker IDs.
2. **Run locally** with the exact commands used for setup, start, sample sign-in method, reset and testing. Omit passwords and tokens.
3. **Verification** with each acceptance ID, Pass, Fail, Blocked or Awaiting owner, and a test name or reproducible observation. Include any pre-existing failures.
4. **Open decisions** with provisional behavior, user impact, owner question and the smallest likely change.
5. **Next handoff** with remaining blockers and records or actions that must be reused.

Do not start another phase in the same run unless explicitly requested. Stop here with a candid readiness statement.

There is no automatic fifth phase. Leave the runbook, decision log and next-scope draft in the repository. List outstanding human checks separately and identify the evidence each needs. Never present a rehearsal as client approval.
