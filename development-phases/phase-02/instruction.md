# Leviosa Boost CRM | Phase 2 of 4

## Activities, conversion, deals and quotes

Turn a saved lead into a trackable piece of work. A rep can follow up from Home, reuse a returning Contact, convert one inquiry into one Deal, prepare terms and mark the quote given. End the live sales path at Pending.

**Start here**  
Start from Phase 1. Verify sign-in for Alex and Sam, seeded referral choices, editable lead details, matching, ownership, parking and reset. Inspect how intake saves an optional next action. Preserve the existing data through migrations.

**Scope boundary**  
Build the visible four-column board. Only quote delivery advances live deals here. Closed and Completed may be read from sample history. Defer all live closing actions, invoice generation, receipt posting, completion, documents, provider previews and management reports.

**The demonstration that proves this phase**  
As Sam, complete Jo’s due call with No answer and schedule tomorrow. Reuse Maya’s existing contact for a new Getzy inquiry. Give the $1,200 quote. Reload the deal and verify one Pending transition, one open callback for Jo and no new invoice for Maya.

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

## Put the next action within reach

Start with one complete loop. Sam opens a callback from Home, records what happened, schedules the next attempt and sees the updated list. Wire this to persistent data before spending time on the board. The clock in every example is January 15, 2027 in `America/New_York`.

### 1. Extend the records without losing existing work

1. Inspect the inquiry, creation history, parking rules and optional next action from the first phase. Reuse stable IDs. If intake currently stores the next action as fields on an inquiry, migrate each populated entry into one task. Use the inquiry and original entry ID as a migration key. Run the migration runner twice on a disposable copy and verify identical task counts. Switch intake and edit forms to the same task writer.
2. Give a task an inquiry, kind, subject, assignee, due instant, state, revision and timestamps. Use `call` and `task` as kinds. Support open, paused, completed and canceled. Retain the previous due time in history when rescheduling. Keep an explicit link between a finished call task and its replacement. Only the assignee changes when reassigning a task.
3. Record each interaction against the inquiry with a stable ID, kind, direction when relevant, outcome, summary, participant, occurred time, recorded time, recording user and origin. Use the authenticated identity for the recording user. If Sam records Alex’s call, show both names. Validate that selected staff belong to the demo workspace. Keep the origin `manual` for this phase.
4. Use the existing history mechanism. Give each distinct event a stable identity and a link to its source. Group related events under one action ID so the timeline can show a call outcome with its replacement date on one expandable line. Changing tabs or resolving a contact link must never write another event.
5. Index task lookups by assignee, state and due instant. Index history by inquiry, occurred time and ID. Resolve the next action as the earliest open task across kinds, breaking ties by stable ID. Compute the last interaction from actual calls and email records. A rescheduled task should never appear as the last conversation.

### 2. Build the shared record page

Use the existing app frame and compact list controls. Put the name, stage, owner, preferred contact method, last interaction and next action above the fold. Keep **Edit**, **Add note**, **Log call** and **Schedule** in consistent positions. Open short forms in a side panel so staff can read the record while logging work.

- **Info** groups contact, assignment and referral details. Include anchors to Open Activities, Closed Activities and Notes. A completed or canceled task remains available with its actual disposition.
- **Timeline** orders entries by occurred time descending with a stable ID tie-break. Offer event type, staff and date filters. Include the year, local time, actor, outcome and source link. For a backdated entry, expose when it was recorded. Show an empty filtered result with **Clear filters**.
- **Log call** requires direction, staff member, occurrence time and outcome. Offer Connected, No answer and Left voicemail as editable demo choices. Keep a short summary field. A manual email entry captures direction, subject and outcome. Label the action **Log email** and keep it local. Require nonblank text for notes.
- **Schedule** asks for task or call, subject, assignee and local due date and time. Default the assignee to the inquiry owner. Validate the selected time against the business clock. Reject an invalid date, a nonexistent local time or a staff member who is inactive. For a repeated clock hour, request an explicit offset. Persist instants consistently and display them in the business zone.

Place the first field in focus, keep Tab inside an open dialog and let Escape return to the triggering control after a dirty-form warning. Keep multiline Enter for notes. During Save, disable repeat submission. On validation failure, preserve the inputs, focus the first invalid field and associate its message with that control. Keep the selected inquiry visible when the network fails.

### 3. Give Home and the queues one definition of due work

Derive today from the configured clock. Use local midnight through the next local midnight, excluding the latter. A callback earlier this morning remains in Today until the next business day under this proposed date-based rule. Compute overdue, today and future once on the server, then sort each group by due time and stable ID. Show a date label as well as color.

| Surface | Inclusion rule | Action |
| --- | --- | --- |
| Cold calls | Active unconverted inquiries with a phone number, no recorded call and no open scheduled call. Filter on inquiry owner. | Open the lead, log the first attempt or schedule a call. |
| Follow-ups | One row per open scheduled call on active work, including a first attempt with a scheduled time. Filter on task assignee. | Open that exact task with its inquiry and previous outcome. |
| My Overdue | My open calls and general tasks due before today. | Open the combined overdue list. |
| Today’s Calls | My open scheduled calls due today. | Open Follow-ups with my assignee and today selected. |
| My Tasks | My open general tasks across dates. | Open Tasks sorted by due group. |

Exclude parked inquiries and paused tasks from active work. An open collections callback remains eligible after job completion. Demand a linked inquiry on every call or task. An overdue general task can appear in two Home views. Never add those counts together. For cold calls without a due time, use oldest intake first. If a phone number is missing, keep the inquiry searchable and explain the missing number on its record. Preserve an explicitly assigned caller when the inquiry owner changes.

Reuse the same filter object for each count, list and deep link. Preserve selected view, assignee, sort and page when entering a record. On return, restore focus to its row or the next available row. After the final row, show a clear end state. Do not advance while an edit is incomplete.

### 4. Make saving an outcome recoverable

Implement separate actions for scheduling, rescheduling without an attempt, canceling, completing and logging an attempt. A reschedule updates the same open task. A completed attempt creates history, even if no one answered.

1. For **No answer**, require either a later callback with assignee or **Stop attempts** with a reason. Stopping a call sequence leaves the inquiry stage intact. Offer Park separately for a declined inquiry. On restore, ask which paused calls to resume and confirm new due dates.
2. Send a fresh request ID for each deliberate submission. Reuse it after a timeout. Store each successful result with actor, operation and payload fingerprint in the same transaction as its writes. Reject a reused key with changed input. Check access before replaying a result.
3. Lock the inquiry and relevant task in a consistent order. Verify the task belongs to that inquiry, remains open and matches the expected revision. For a first cold call without a task, recheck eligibility. A second operator working from a stale row gets the latest outcome and a refresh option.
4. Save the interaction, complete the attempted task if present, create the optional replacement, append history and store the result together. Roll everything back if any step fails. Return the interaction ID and next task ID. Refresh the record header, queue rows, Home counts and timeline from persisted state.
5. Exercise Jo’s case as Sam. Set **No answer** and choose January 16 at 10 a.m. Force the replacement insert to fail. Confirm today’s task is still open with no stray history. Retry successfully, then replay the request. Expect one finished attempt, one future call, a decrease of one in Today’s Calls and no change to Jo’s $600 Pending deal. Reset before continuing.

## Convert once and keep the complete history

### 5. Show exactly what Convert will create

Offer **Convert** on an active, unconverted lead. The preview reads current values without writing. Show the proposed contact, job name, service, source, broker, owner and existing activities. Suggest a name from the person and service. Require a service before confirmation. Keep company optional. Make the effect clear with a summary such as “Reuse Maya Torres and create one Quick credit repair deal.”

| Input | Destination and rule |
| --- | --- |
| Name, normalized phone and email | Suggest matching contacts. Show conflicting fields side by side. Require a deliberate reuse or create choice. Preserve the original intake snapshot. |
| Existing contact | Link the selected ID and preserve the current profile. Offer a separate edit for a verified change. Never silently overwrite an existing phone or email. |
| Service and job name | Initialize this deal. Preserve any historical job’s own service and amount. |
| Owner, creator and referral | Use the inquiry owner for the deal’s worklist. Retain Entered by and Referred by on this inquiry. A returning client can have a different broker. |
| Calls, notes and tasks | Continue looking these up by inquiry ID. Keep original actors, assignees, due times and links. |

Use radio choices for matches with keyboard navigation, visible contact methods and a link to inspect open work. If several people share a phone, keep confirmation disabled until one is selected or the employee explicitly chooses a new contact. Cancel must leave the source record untouched.

### 6. Commit conversion and expose both routes back

1. Pass the inquiry ID, expected revision, selected contact or new-contact values, service, name and request ID. Authorize and lock the inquiry. Resolve an identical retry to its saved result. If a deal already exists, return its links and explain that conversion already happened. Never apply changed terms as part of a retry.
2. Recheck active state, owner, service and candidate visibility. If contact details changed since the preview, require review. Save the contact link, one deal, conversion timestamp and actor, and a conversion history event in one transaction. Enforce a unique deal per inquiry. On concurrent submission, roll back the losing transaction including its contact insert and return the committed result.
3. Keep the canonical inquiry stage unchanged. Remove the converted record from active Leads and link the original entry in **Converted Leads** to its Contact and Deal. Preserve old bookmarks. Open the new deal with **Create quote** available.
4. Build **Contacts** with current details, owner, related jobs, activity history and **New inquiry**. When an action needs an inquiry and the contact has multiple jobs, require an explicit job choice. Filter by job on the contact timeline. Deal history must show only its own inquiry.
5. Rehearse a second inquiry for Maya via Getzy. Reuse her existing contact. Confirm the previous Aharon job still shows $300 and Completed. Add a note to the new job and check both timelines. Force a failure after contact creation on a different lead and prove that retrying leaves one contact, one deal and the original task.

### 7. Use one stage rule for the list, board and record

Provide **List** and **Kanban** under Deals with shared filters. Label the board **Deals only**. Render each active converted inquiry once, including the seeded Closed and Completed examples. Put parked jobs in their separate view. Keep the inquiry as the stage authority. A converted, unquoted job appears in New lead.

Show the client, service, owner, next action and current given quote amount. Use a dash for no given quote and show Draft separately when present. Column headers count matching deals and sum current given amounts once per deal across all result pages. Preserve those totals while a replacement draft is edited. Label this figure **Quoted value**.

Route dragging, the keyboard **Move** menu and record actions through the same transition handler. A request for Pending opens the quote workflow. The card stays put until the server confirms that a quote was given. Cancel restores focus and the original position. Explain why closing and completion are unavailable in this phase. Reject direct stage edits, skipped stages and changes to seeded finished jobs on the server. Test the same move with keyboard only and verify the column totals after reload.

## Prepare, check and give a versioned quote

### 8. Build the editor and a single terms calculator

Open **Create quote** from the deal. Show the linked contact and service, a USD amount field, payment type, due rows, private notes and a customer preview. Keep currency input as text until it parses exactly into integer cents. Reject negative or zero totals, malformed decimals and more than two fractional digits. Use the same validation rules on save and on giving the quote.

- **Pay in full** creates one full-price row with a date. Changing the total updates that row. A payment choice describes terms only.
- **Installments** allows one optional deposit row with its own date. Subtract the deposit once. Require a positive remainder and at least one installment. For an equal split, divide the remaining cents by the requested row count using integer division. Add the remainder to the last row. Reject a split that produces any zero row.
- Show editable amounts and date-only due dates in payment order. Require valid ascending dates under the demo default. Keep existing dates and manual amounts unless the employee confirms recalculation. Confirm before switching payment type if doing so discards rows. Cancel restores the previous selection and every row.
- Show **Scheduled**, **Remaining** or **Over by** as the employee types. Announce changes accessibly without moving focus. Require an exact sum for saved terms. A failed save leaves the unsaved values available for correction.

Test $1,000 as 100,000 cents. A $250 deposit leaves 75,000 cents for three $250 installments. Changing the last row to $200 should display $50 remaining. Without a deposit, three equal payments become $333.33, $333.33 and $333.34. Validate a tampered request with a duplicate deposit, an out-of-order date and an extra cent independently.

### 9. Preserve history when a quote changes

1. Under a deal lock, assign a unique version number to the first draft. Persist its ordered terms with stable row positions. Permit edits to the working draft with an expected revision. A draft save leaves the inquiry stage and current given version untouched.
2. For **Mark quote given**, show the exact version, customer, amount and schedule. Require a channel and occurrence time. Record the signed-in actor. Explain that this records an interaction only. Never claim the system delivered a message.
3. Recheck the deal, inquiry, draft revision, schedule and current version under lock. Store the given version and its timestamp, update the deal’s current given reference and append one quote event. On the first transition from New lead, also append the Pending stage event and update the inquiry atomically. Roll back all changes on failure. A replay returns the existing result.
4. **Revise** starts one replacement draft from the current immutable version. Show the previous total and changed dates beside it. A newly given revision replaces the current reference and preserves earlier versions for inspection. Leave the existing Pending event intact. Reject stale submissions from a second tab and show a comparison before any retry.
5. List versions under Quotes, Deal and Contact with job, version, total, status and date. Use **Preview** for a printable sample with customer details, service, amounts and due dates. Exclude internal notes, broker attribution and staff-only controls. Verify long service names and schedules print without clipping.
6. Give Maya a $1,200 single-payment quote due January 22. Confirm her new job moves to Pending once, its quoted value is $1,200 and no payment or invoice exists. In a separate test, edit a replacement draft and reload the board. The original amount remains until the revision is given. Verify a later closing action can identify the exact current given version and reject a stale selection.

## Checklist mapped to the original tracker

These are work item IDs from the original 14-part plan. The folder number is the build sequence. Record results under the existing IDs. The instructions above define how to implement them.

### 05 · Make follow-ups easy to find

- [ ] **05.1** Create the record header
- [ ] **05.2** Build Info and Timeline
- [ ] **05.3** Add notes and activity forms
- [ ] **05.4** Implement open activities
- [ ] **05.5** Build two call queues
- [ ] **05.6** Close the follow-up loop
- [ ] **05.7** Add the first Home screen

**Acceptance evidence**

- [ ] **05.A** Open Jo's due call, record No answer and reschedule it for tomorrow. The original is complete, the new call appears once and today's count falls by one.
- [ ] **05.B** Switch between Info, Timeline and Calls. The same actor, date and outcome appear everywhere after refresh.
- [ ] **05.C** A rep can enter a referral, assign a callback and find it again from Home without using the browser's search function.

**Question for the owner**  
When someone does not answer, how many times do you call again and where do you expect to see the next attempt?

### 06 · Convert leads and manage deals

- [ ] **06.1** Build a Convert preview
- [ ] **06.2** Commit the conversion once
- [ ] **06.3** Preserve the work history
- [ ] **06.4** Build Contacts
- [ ] **06.5** Build Deals list and Kanban
- [ ] **06.6** Handle stage changes consistently
- [ ] **06.7** Separate pipeline totals

**Acceptance evidence**

- [ ] **06.A** Convert one lead twice. One contact, one deal and one open task remain. The active Leads list loses one item and the Deals list gains one.
- [ ] **06.B** Convert a fresh inquiry for Maya using her existing contact. The contact has two jobs. Opening one job excludes notes belonging only to the other.
- [ ] **06.C** Cancel a drag to Closed. The card, count and amount remain unchanged. A keyboard user can reach the same action.

**Question for the owner**  
At what point do you press Convert in Zoho? Would you expect to keep quoting and closing from Leads instead?

### 07 · Quote the job and set terms

- [ ] **07.1** Create the quote form
- [ ] **07.2** Support one payment
- [ ] **07.3** Support installments
- [ ] **07.4** Validate on each change
- [ ] **07.5** Distinguish draft from given
- [ ] **07.6** Manage revised quotes
- [ ] **07.7** Connect the related lists

**Acceptance evidence**

- [ ] **07.A** A $1,000 quote with a $250 deposit and three $250 installments saves. A $950 schedule shows $50 missing and cannot be marked given.
- [ ] **07.B** Splitting $1,000 into three payments yields $333.33, $333.33 and $333.34. Switching to one payment clears the old schedule after confirmation.
- [ ] **07.C** A draft stays New lead. Marking the quote given creates one Pending event. Revisions preserve the previous quote and never create a second sale.

**Question for the owner**  
Do you give quotes verbally or send a document? Can one deal contain more than one service, and how do you set installment dates?

## Reference behavior

Use the interaction patterns below as a reference if needed. The prototype runs without a Zoho account or API connection. These links do not describe the client’s personal settings.

- [Lead conversion](https://help.zoho.com/portal/en/kb/crm/sales-force-automation/leads/articles/convert-leads)
- [Record details and related lists](https://help.zoho.com/portal/en/kb/crm/sales-force-automation/deal-management/articles/create-deals)
- [Record timeline](https://help.zoho.com/portal/en/kb/crm/manage-crm-data/timeline/articles/timeline-in-record-detail-page)
- [Kanban](https://help.zoho.com/portal/en/kb/crm/customize-crm-account/managing-module-views/articles/kanban-views)
- [Call logging](https://help.zoho.com/portal/en/kb/crm/sales-force-automation/activities/articles/log-calls)

## Handoff and stopping rule

Before returning, run the project’s applicable lint, build, unit, integration and browser checks. Report actual commands and outcomes. If a tool is unavailable, use the nearest meaningful check and label the unverified portion. Do not edit the supplied instruction or pretend that a checklist is test evidence.

Create or update `docs/leviosa/phase-02-handoff.md` in the application repository. Include these sections in the file and summarize them in the final response.

1. **Delivered behavior** with routes, changed files, migrations, sample screens and relevant tracker IDs.
2. **Run locally** with the exact commands used for setup, start, sample sign-in method, reset and testing. Omit passwords and tokens.
3. **Verification** with each acceptance ID, Pass, Fail, Blocked or Awaiting owner, and a test name or reproducible observation. Include any pre-existing failures.
4. **Open decisions** with provisional behavior, user impact, owner question and the smallest likely change.
5. **Next handoff** with remaining blockers and records or actions that must be reused.

Do not start another phase in the same run unless explicitly requested. Stop here with a candid readiness statement.

Phase 3 will use the current given quote ID and immutable ordered terms, stage action handler, task and timeline services, accessible board controls and retry keys. Record the exact service names, type or schema definitions and tests.
