# Leviosa Boost CRM · Decision log

These are rehearsal assumptions from the [Phase 1](../../development-phases/phase-01/instruction.md), [Phase 2](../../development-phases/phase-02/instruction.md), [Phase 3](../../development-phases/phase-03/instruction.md) and [Phase 4](../../development-phases/phase-04/instruction.md) briefs. **Awaiting owner review.** No owner decisions have been recorded. The owner and priority columns below describe proposed reviewers and rehearsal priorities. Record agreed assignments separately. Update the decision and date together after review, keeping the ID stable. This file survives demo resets.

[Sales walkthrough](workflow.md) · [Presenter runbook](demo.md) · [Observation sheet](#owner-observations) · [Open tracker items](#open-tracker-items) · [Scope draft](next-scope.md)

## Decisions to validate

| ID | Question | Source | Owner | Assumption | Test task | Priority | Decision | Date | Effect on work |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| D01 | Where do you start your day? | 01 · Zoho workflow | Business owner | Home opens first. | Find your first follow-up without guidance. | High | Unresolved | Unresolved | Sets the landing page and module order. |
| D02 | Which filters and columns guide follow-up? | 03 · Lists | Business owner | My Open Leads excludes converted and parked work. Entered by is optional. | Recreate your daily view and reopen it after signing in again. | High | Unresolved | Unresolved | Changes default views and columns. |
| D03 | Who may view records, reassign work and change settings? | 02 · Access | Business owner | Both staff can work all sample leads. Alex alone manages Setup. Saved views stay private. | Assign Robin to Sam, then ask Sam to change a service. | High | Unresolved | Unresolved | Determines access rules for records, settings and future files. |
| D04 | Who gets referral credit when a client returns? | 04 · Attribution | Business owner | Each inquiry retains its own broker and creator through owner changes. | Compare Maya’s Aharon and Getzy referrals after reassignment. | High | Unresolved | Unresolved | Determines future broker reporting. No commissions are calculated. |
| D05 | Which broker and service names are missing? | 04 · Picklists | Business owner | The four sample brokers and four services are sufficient for rehearsal. | Find a referral source, a direct inquiry and an unknown source. | Medium | Unresolved | Unresolved | Update the directories while preserving historical links. |
| D06 | Should one inquiry cover multiple services? | Shared record rules | Business owner | Service interest is optional at intake. Conversion requires one service for the deal. | Describe a request for two services from the same person. | High | Unresolved | Unresolved | Affects intake, quote structure and service totals. |
| D07 | What proves that a returning caller is the same person? | 04 · Matching | Business owner | Matching email or phone suggests candidates. Staff choose the link. | Try Maya’s email with Eli’s phone and explain the choice. | High | Unresolved | Unresolved | Defines matching warnings and safe contact linking. |
| D08 | Who owns the next call after reassignment? | 04 · Follow-up | Business owner | Each task keeps its assigned employee when an inquiry changes hands. The lead shows the earliest open activity. | Move Robin to Sam while Alex is expected to call. | High | Unresolved | Unresolved | Determines whether changing the owner also offers to transfer tasks. |
| D09 | When should staff convert a lead? | 01 · Conversion boundary | Business owner | Convert at quote preparation, retain the inquiry and create one linked deal. | Point to where you would convert Robin and save a draft. | High | Unresolved | Unresolved | Sets the conversion action and when work leaves open leads. |
| D10 | What should happen to a rejected quote? | 01 and 04 · Declines | Business owner | Parking is reversible for unconverted leads. A rejected quoted deal has no agreed rule. | Compare a declined callback with a rejection after a quote was given. | High | Unresolved | Unresolved | Determines follow-up visibility and treatment of declined deals. |
| D11 | What records acceptance and triggers an invoice? | Shared record rules · Closed | Business owner | A signature or first positive receipt closes the deal once and creates one invoice. | Close two $1,000 jobs in opposite orders and inspect their invoices. | High | Unresolved | Unresolved | Defines acceptance evidence and duplicate billing checks. |
| D12 | Can work finish with a balance outstanding? | Shared record rules · Completed | Business owner | Staff confirm completion independently of collections. | Complete Eli with $500 outstanding and schedule collections. | High | Unresolved | Unresolved | Determines completion checks and continuing visibility of balances. |
| D13 | Which date and amount count as sales? | 01 · Reporting basis | Business owner | Separate booked value at close, cash on receipt and jobs on completion. | Place one sale, two receipts and completion in different months. | High | Unresolved | Unresolved | Defines report dates and totals without double counting. |
| D14 | Which timezone, week start and currency apply? | Stable rehearsal data and 03 · Lists | Business owner | New York time, Monday week start and USD for future billing. | Classify a Sunday evening lead and state the currency of a quote. | Medium | Unresolved | Unresolved | Sets calendar boundaries, displays and later billing defaults. |
| D15 | How often do we retry unanswered calls? | 05 · Follow-ups | Business owner | Sam either schedules a later attempt or stops with a reason. No automatic retry limit. | Record Jo’s No answer twice and find the next call. | High | Unresolved | Unresolved | Changes the outcome choices, suggested times and validation. |
| D16 | When is a task late and how should an undated intake action appear? | 05 · Due work | Business owner | Overdue starts next local midnight. Default task time is 5 PM, with one hour from now after that cutoff. | Find Jo’s 10 AM call at noon and add an undated task. | Medium | Unresolved | Unresolved | Changes the queue date boundaries and task defaults. |
| D17 | Which paused work should return? | 05 · Parking | Business owner | Choose calls with future times and write a fresh task. Other paused activities are canceled. | Park two calls and restore one. | High | Unresolved | Unresolved | Changes restore options and the cancellation rule. |
| D18 | How do staff confirm a returning person and who can correct contact details? | 06 · Conversion | Business owner | Offer linked ID or matching name, phone or email. Require an explicit choice. Profile edits are separate. | Compare two people sharing a phone. | High | Unresolved | Unresolved | Alters preview candidates and edit permissions. |
| D19 | Which channels count as giving a quote? | 07 · Given versions | Business owner | Staff record phone, email, in person or other. Only the first given quote moves to Pending. | Give Maya’s quote by phone and inspect the history. | High | Unresolved | Unresolved | Changes channel validation and whether evidence is required. |
| D20 | When should each installment fall? | 07 · Payment terms | Business owner | Start seven days out. Offer editable monthly dates, one optional first deposit and up to 120 total rows. Dates strictly increase. | Try a deposit, equal split and month-end dates. | Medium | Unresolved | Unresolved | Changes calendar defaults and validation in the editor and server. |
| D21 | Who may record money and does the CRM ever collect it? | 08 · Receipts | Business owner | Both staff can record fictional positive USD receipts on or after issue through today. Apply oldest dues first. | Post $150 for Eli and reject $501. | High | Unresolved | Unresolved | Changes permissions, allowed dates and allocation rules. No collection provider is connected. |
| D22 | What must be delivered before completion? | 09 · Work | Business owner | Require Closed and explicit confirmation. Notes and collections callbacks are optional. | Cancel once and then finish Eli with a callback. | High | Unresolved | Unresolved | May add mandatory evidence or staff review before completion. |
| D23 | Who should access each file type? | 09 · Sample files | Business owner | Alex sees all five categories. Sam sees credit reports, invoices and agreements. Check both original template and current category. | Retry an Alex-only ID link as Sam. | High | Unresolved | Unresolved | Determines catalog and download policy. Real documents need a separate design. |
| D24 | Which phone system and mailbox are used? Which directions, recordings or replies need logging? | 10 · Communication | Business owner | One local simulated call per employee for 30 minutes, drafts, one outgoing preview and an optional fictional reply. | Replace Jo’s callback and compare manual and simulated history. | Medium | Unresolved | Unresolved | Determines activity types and whether any future integration is needed. No recording or delivery in this demo. |
| D25 | When you ask what Getzy sold, which amount and date do you mean? | 11.4, 11.5, 13.6 | Open | Credit the broker and service at first acceptance. Show cash by receipt date, including later months. | Open Getzy’s $1,200 January booking and explain why January cash is $0. | High | Unresolved | Unresolved | Sets the broker measure, label and date used to find source records. |
| D26 | How do you count returning clients, conversions and parked inquiries? | 11.2, 11.3 | Open | Count each current inquiry once, with parked work separate. Count actual stage entries in the chosen dates. | Explain five inquiries for four people, including Rae outside the four converted jobs. | High | Unresolved | Unresolved | Determines workload labels, stage definitions and filters. |
| D27 | What can an employee see in reports and on Home? | 11.6, 12.5 | Open | Sam sees assigned work. Alex can open organization reports and the records behind totals. | Try the same report link under each role. | High | Unresolved | Unresolved | Determines navigation, server authorization and detail visibility. |
| D28 | How should a past-due installment and an unfinished job appear on a historical date? | 11.5, 11.7 | Open | The balance uses invoices and receipts through the cutoff. Only earlier due dates count as overdue. Completion keeps the balance. | Compare Eli before and after the $150 payment and reopen the earlier cutoff. | High | Unresolved | Unresolved | Changes as-of balances and collections priorities. |
| D29 | What would still send you back to Zoho tomorrow? | 13.7, 14.1, 14.5 | Open | Treat day-one screens, history and file requirements as open until the team describes the work. | Name three tasks and the oldest records needed to complete each one. | High | Unresolved | Unresolved | Defines which fixes, integrations and migration checks need scoping. |

## Owner observations

**No session observed.** Keep this sheet separate from automated tests and presenter rehearsals. Copy both tables for each actual session. Link the two rows by observation ID. Split a task into additional rows if it exposes more than one issue. Use fictional records throughout and omit client details and credentials.

Session date and build ________ · Participant role ________ · Observer ________

Ask for the expected outcome before offering a hint. Record the first click, the first hesitation and the person's words. After the attempt mark **Unaided** if the person finished independently, **Assisted** if a hint was needed, or **Blocked** if they could not finish. Leave unattempted tasks blank. A dash means no evidence yet.

| ID | Time and task | Working role · tracker IDs | Person’s words | Expected outcome | First click | First confusion | Hint given | Actual result | Outcome |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| O01 | 0–3 · Find today's calls | Sam · 13.2, 05.5 | — | — | — | — | — | — | — |
| O02 | 3–9 · Link Maya’s Getzy referral and give the quote | Sam · 13.3, 04.4, 06.2, 07.5 | — | — | — | — | — | — | — |
| O03 | 9–13 · Record Maya’s signature with no receipt | Sam · 13.3, 08.1 | — | — | — | — | — | — | — |
| O04 | 13–18 · Record Eli’s $150 and explain what happened to the money | Sam · 13.4, 08.5, 13.B | — | — | — | — | — | — | — |
| O05 | 13–18 · Finish Eli's job and identify who collects the balance | Sam · 13.4, 09.6 | — | — | — | — | — | — | — |
| O06 | 18–22 · Reschedule Jo and discuss a hypothetical refusal | Sam · 13.5, 05.6, 04.7 | — | — | — | — | — | — | — |
| O07 | 18–22 · Explain whether a call or email preview contacted anyone | Sam · 13.5, 10.1, 10.5, 13.B | — | — | — | — | — | — | — |
| O08 | 22–26 · Explain Getzy’s sales, cash and underlying records | Alex · 13.6, 11.4, 11.6 | — | — | — | — | — | — | — |
| O09 | 26–30 · Identify reasons to reopen Zoho and review three decisions | Owner · 13.7, 14.1 | — | — | — | — | — | — | — |

After each attempt, ask who else is affected. Separate a reproducible defect from a request for different behavior. Record one classification per finding using **Unresolved**, **Demo fix**, **Launch**, **Later** or **Out of scope**. Record the actual decision and its date only after confirmation. For each Launch decision complete the [acceptance record](next-scope.md#launch-acceptance-record) and link it here.

| ID | Questions | Affected role | Defect or request | Classification | Decision and date | Priority | Responsible person | Follow-up date | Evidence or retest |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| O01 | D01, D02, D16 | — | — | — | — | — | — | — | — |
| O02 | D04, D07, D09, D19 | — | — | — | — | — | — | — | — |
| O03 | D11 | — | — | — | — | — | — | — | — |
| O04 | D20, D21 | — | — | — | — | — | — | — | — |
| O05 | D12, D22, D28 | — | — | — | — | — | — | — | — |
| O06 | D08, D10, D15 | — | — | — | — | — | — | — | — |
| O07 | D24 | — | — | — | — | — | — | — | — |
| O08 | D04, D13, D14, D25–D28 | — | — | — | — | — | — | — | — |
| O09 | D29 | — | — | — | — | — | — | — | — |

## Open tracker items

Use these original IDs when transferring notes to the team tracker. No standalone tracker was supplied in this repository. See the [Phase 4 handoff](phase-04-handoff.md) for engineering checks. Keep the human items below open until the stated evidence exists.

| ID | Status | Notes |
| --- | --- | --- |
| 12.C | Awaiting second person | A colleague must use the runbook to sign in, find today’s calls and reset the demo. Record their role, build, date, hints and restored totals below. |
| 13.1 | Prepared · meeting pending | Runbook and observation sheet available. Participant, date and roles remain open. |
| 13.2–13.6, 13.A, 13.B | Awaiting owner | O01–O08 require actual attempts. Capture the distinction between recording a receipt and charging someone, and between a preview and delivery, in the participant's words. |
| 13.7 | Awaiting owner | O09 requires a read-back, corrections, agreed assignments and dates. The decision prompts for 13.C are ready. |
| 14.1–14.3, 14.A, 14.B | Awaiting owner | No owner feedback or authorized changes yet. Classify observed issues, document accepted Launch items and retest each approved change. |
| 14.4–14.6, 14.C | Draft ready · awaiting review | The scope draft separates dependencies. Provider access, migration needs, prices, dates and approval remain open. |
| 14.7 | Awaiting owner | A [follow-up agenda](next-scope.md#proposed-second-walkthrough) is available. No meeting has been scheduled. |

### Independent runbook check

| Date and build | Colleague role | Sign-in result | First click and calls found | Reset result and restored totals | Hints or blockers | Outcome and evidence |
| --- | --- | --- | --- | --- | --- | --- |
| — | — | — | — | — | — | — |
