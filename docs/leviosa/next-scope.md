# Leviosa Boost CRM · Draft for owner review

**Awaiting discovery.** The local prototype uses fictional data. No Launch item, budget, delivery date, provider, migration or production release has been approved. This draft sets out decisions for a separate proposal. There is no automatic next phase.

Use the [presenter runbook](demo.md) to observe the work. Record what happened in the [decision log](decisions.md#owner-observations). Keep the [engineering results](phase-04-handoff.md) separate from owner acceptance.

## 1. Core workflow and fixes

Start with the tasks that would force staff back into Zoho. For each problem, record what the person tried, what they expected and the smallest change that would let them finish. The choices below remain open.

| Decision to make | Evidence to collect | Smallest change to consider if requested |
| --- | --- | --- |
| Daily work and declines · D01, D02, D08, D10, D15 | First click, missing column, callback owner, difference between an unanswered call and a rejected quote | Adjust the default list or outcome prompts. Define a declined deal separately before changing stages. |
| Returning clients · D04, D06, D07, D09, D18 | When the team converts an inquiry, how they match Maya and who receives attribution | Adjust the confirmation and matching prompts. Preserve separate jobs and their referral histories. |
| Billing and delivery · D11, D12, D20–D22 | Invoice count, who records receipts, permitted dates, completion evidence and responsibility for remaining balances | Change field validation or role checks first. Multiple invoices, reversals and charging need their own designs. |
| Reports · D13, D14, D25–D28 | Which date and amount define broker sales, how past balances are read and who may inspect the source rows | Clarify labels or default dates first. Reconcile any formula change against bookings, payments, balances and every affected detail view. |

Triage each observation as **Unresolved**, **Demo fix**, **Launch**, **Later** or **Out of scope**. Reproduce a defect on fictional records before proposing a repair. Treat a new business rule as a request. For an authorized change, save the earlier result, add regression coverage, repeat the affected task under each relevant role and compare source records and reports. Record the observed result and decision date separately.

### Launch acceptance record

There are currently **zero confirmed Launch items**. Copy this record for each item the owner confirms. Leave missing information open and flag it in the proposal.

| Field | Entry |
| --- | --- |
| Observation, decision and original tracker IDs | — |
| Confirmed behavior, affected role and reason it is needed on day one | — |
| Named responsible person, approval evidence and decision date | — |
| Given · starting records, permissions and dates | — |
| When · action and retry or failure case | — |
| Then · visible result, stored changes and amounts that must remain unchanged | — |
| Screens, reports, filters and underlying records affected | — |
| Required fields, history, files and access rules | — |
| Dependencies, unresolved questions and follow-up date | — |
| Verification method, build, evidence and independent reviewer | — |
| Observed result, remaining defects and owner acceptance | — |

## 2. Provider integrations

The demo records staff actions locally. A receipt records money already received. A preview places no call and delivers no mail. A recorded signature is staff confirmation. Decide which external actions are actually needed before selecting a provider. Named account owners, sandbox availability, usage volumes, fees and approval remain open for every row.

| Candidate | Ownership and test access to confirm | Failure handling to demonstrate in isolation | Costs to verify |
| --- | --- | --- | --- |
| Outlook mail and calendar | Identify the mailbox administrator and approved senders. Confirm a dedicated shared test mailbox, test endpoint and approved recipients. | Handle revoked access, disconnected mailbox and timeouts. Preserve drafts. Check prior send or event state before retrying. Distinguish provider acceptance from delivery. | Mailbox licenses, forwarding service, storage and support |
| Phone | Identify the number owner and call provider. Confirm test numbers and whether incoming calls, transfers or recordings are needed. | Simulate busy, no answer, disconnect and repeated provider events. Retain the original callback until its replacement saves. | Numbers, seats, minutes and any authorized recording storage |
| Payment or accounting | Ask who owns the merchant or accounting account and whether staff only need a manual receipt log. Request test mode details only if collection or synchronization is required. | Test declined, delayed, duplicate and disputed transactions. Match provider references to one receipt. Reconcile uncertain outcomes before any retry. | Processing, refunds, disputes, settlement and accounting licenses |
| Electronic signatures | Identify the contract owner and authorized signers. Confirm test templates and sandbox access. | Exercise cancellation, expiry, stale quote versions and duplicate completion events. Keep one first close when a receipt arrives first. | Seats, signature requests, archive and audit access |

The CRM now implements the [Outlook guide](../../outlook-crm-integration.md) as an optional admin workspace for one shared mailbox. The [setup instructions](../../app/README.md#connect-the-optional-outlook-workspace) describe the server credentials and read check. The simulated email workflow stays local. A pilot still needs an authorized mailbox, a working forwarding URL and key, a verified request log and controlled delivery and calendar checks. Do not repeat an uncertain send until the mailbox has been checked.

## 3. Migration and document intake

First ask which historical records the team must consult on day one, how far back they go and which system will remain authoritative. Request a **redacted field inventory** with labels, types, required fields, allowed values, source IDs, relationships, time zones, date ranges, counts and missing values. Leave client records, message bodies, attachments and access keys out of this review. The mappings below are suggestions pending the actual Zoho configuration.

| Inventory to request | Proposed mapping | Review before importing |
| --- | --- | --- |
| People, requests, staff, brokers and services | Contacts for people, Leads for individual inquiries, separate owner, creator, referrer and assignee | Counts by module and date, shared phones, missing IDs, repeat inquiries, inactive brokers, Direct and Unknown |
| Deals, stages, quotes and revisions | Preserve the inquiry link, dated transitions, given versions and first accepted terms | Stage history coverage, missing close evidence, services per deal, timezone, declined jobs and completion dates |
| Invoices, schedules, receipts and allocations | One record per source invoice and receipt, with separate due rows and allocations | Currency, precision, overpayments, credits, reversals, split payments and any multiple-invoice jobs |
| Tasks, notes, calls and email metadata | Preserve actor, assignee, inquiry link, dates, status and known origin | Open callbacks by employee, duplicates, ambiguous origin and visibility of private notes |
| Document metadata | Link authorized references at contact or job level using source IDs | Count files and bytes by type, format, size, category and age. Confirm actual formats such as PDF, JPEG or PNG. Identify missing links, versions and access restrictions. |

1. **Map and deduplicate.** Keep a source-to-target ID map and a batch reference. Use normalized email or phone only to suggest matches. Route ambiguous matches for human review. A returning client can have several genuine requests. Keep unsupported or missing evidence visible as exceptions.
2. **Rehearse separately.** After authorization, use an isolated test environment and a small redacted sample. Disable outbound activity. Load directories and people before linked work, history and financial records. Repeat the same batch to prove it creates no duplicates. Keep real files outside this exercise.
3. **Reconcile.** Compare record counts, rejected rows, missing links, task queues and history by period. Check first-close value by source and service, individual receipts, unpaid balances and overdue amounts at matching cutoffs. Trace discrepancies to source IDs. Require a named reviewer for exceptions and approval before any switch.
4. **Prepare fallback.** Agree who can stop the migration. Keep Zoho available and authoritative until reconciliation is accepted. Rehearse a backup restore and a batch rollback. Track changes made after the export so pending calls and receipts can be reconciled once if the team returns to Zoho.

**Genuine document intake requires separate approval.** The sample catalog has no real upload path. Determine which documents are necessary, whether a reference suffices, who can add, preview, download or remove each type, and which actions require audit history. Review file validation, quarantine, private storage, retention, deletion, legal holds and backup expiry with the responsible reviewers before handling real documents. Keep file contents out of reports.

## 4. Operational readiness

| Area | Evidence required before a production decision |
| --- | --- |
| Access | Named staff roles and record-level visibility rules, account provisioning and removal, sign-in recovery, session expiry, and tests denying unauthorized direct links and report details |
| Data protection | Approved retention and deletion responsibilities, restricted-document review, key management, redaction of logs, access audit and incident contact |
| Reliability | Target transaction volumes, concurrency tests, failure alerts, backup and restore rehearsal, agreed recovery objectives and support ownership |
| Release | Separate environments and credentials, removal of sample accounts and reset controls from production, training, rollback steps, go/no-go authority and a signed reconciliation |

## 5. Optional additions and proposal

Possible later requests include broker commissions, additional report layouts, exports, calendar synchronization, automated reminders and multiple services per inquiry. None is committed. Keep each separate from the minimum tasks the team confirms it needs to leave Zoho.

The next proposal should identify confirmed core work, provider options, migration volumes, operations, exclusions and optional items separately. For each, record the responsible person, dependencies, verification method, one-time effort, recurring costs and outstanding evidence. **Pricing, launch date and acceptance remain pending.**

### Proposed second walkthrough

The owner chooses the date and participants. No invitation has been sent.

| Minutes | Proposed task | Evidence to leave with |
| --- | --- | --- |
| 0–5 | Review the first session’s decisions and correct misunderstandings. | Agreed priorities and owners for open questions |
| 5–15 | Repeat the three highest-impact tasks without coaching. Include any authorized fixes. | First click, outcome, hint and remaining blocker for each role |
| 15–22 | Trace a broker sale, a later payment and a historical balance to their records. | Agreed definitions, cutoffs and access for reports |
| 22–27 | Review provider needs, redacted inventory, file policy and migration fallback. | Named contacts, missing evidence and proposed review dates |
| 27–30 | Read back day-one items, deferred requests and exclusions. | Confirmed decision records and the next action for each unresolved item |
