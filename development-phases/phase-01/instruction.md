# Leviosa Boost CRM | Phase 1 of 4

## Foundation, navigation and lead intake

Build the first runnable slice of the Leviosa Boost CRM prototype. A staff member can sign in, find a returning customer, record a referral, assign an owner, filter the list, open the saved record and recover it after a refresh.

**Start here**  
Start in the actual application repository. The only prerequisite is an editable project directory. A new project is acceptable. Do not wait for a client account or further specifications.

**Scope boundary**  
Stop after a working lead record with accurate attribution and a reversible next action. Full queues, conversion, the deal board, quotes, invoicing, communication previews and reporting belong to later builds.

**The demonstration that proves this phase**  
As Sam, create a new Getzy referral assigned to Alex. Find it by email, change ownership, reload it and show that creator and broker are unchanged. Show the equivalent Direct lead and the duplicate warning for Maya. Reset only the isolated sample dataset.

## Execution rules for the coding agent

- Implement this phase in the application repository. Read project instructions, manifests, lockfiles, migrations, current changes and nearby tests first. Preserve unrelated edits. Work within the existing stack and conventions. Do not stop after writing a plan.
- This phase has no prerequisite build. If the repository contains only the instruction pack, treat it as a new application. Keep the pack intact. Scaffold safely without overwriting other files.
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

## 1. Establish what the owner will recognize

Start by tracing one person's work. A broker refers a prospect. A staff member enters the referral, assigns it, phones the prospect and sets a next action. Another employee gives a quote. A signature or payment wins the job. Work and collections may finish on different dates. Write down a second path in which a former customer returns with a different broker.

Create `docs/leviosa/workflow.md` in the application repository. Keep it short enough to use during review. Include these five screen sketches as annotated descriptions, wireframes or links to existing components. Only implement the current phase's actions.

| Screen | First useful action | Where it leads | Back behavior |
| --- | --- | --- | --- |
| Home | Open My open leads | Leads scoped to this owner | Restore Home |
| Leads | Open a row or choose Create Lead | Lead detail or form | Preserve filters, order and page |
| Record | Change owner and save | Refreshed details and dated change | Keep the same record selected |
| Deals, later | Select a stage action | Quote, accept or complete as appropriate | On cancel retain the original card |
| Invoice, later | Check a payment or balance | Receipt and due rows | Return to the same job |

In the workflow note distinguish brief requirements, Zoho conventions, provisional choices and questions. Show where the business uses the four stages. Mark conversion timing, reporting basis, broker attribution, and rejected quotes for observation. Keep an initial decision log in `docs/leviosa/decisions.md` outside demo reset. Use one row per question with an ID, source, owner, assumption, test task, priority, decision, date and effect on work. Use Unresolved for unknowns.

## 2. Set up the application without depending on the client

1. Inspect the repository and run a baseline build and relevant existing tests. Document failures that were already present. Use the current framework, routes, UI library, migration style and package manager wherever they exist.
2. If the target application directory is empty and no stack has been chosen, a practical fallback is one Laravel web application, Blade views, the project's frontend build pipeline, framework sessions and a local SQLite demo database. Use the available supported runtime and installed tools. A different existing stack takes precedence. Do not initialize a second app inside a working one.
3. Add an example configuration that points to isolated disposable storage. Document local setup, migration, seed, run, lint, tests and reset commands. Do not commit credentials. Prefix sample exports and identifiers so they are visibly artificial.
4. Introduce a business clock with a configurable timezone and injectable date. Use it for the demo's Today filter and stored business events. Keep real session expiration and system timestamps separate. Store event instants consistently and format them in the selected zone.
5. Provide local fakes for outward actions. Make transport calls fail a demo test. No provider sign-in, cloud sync or real inbox is needed to open the app. Ensure backend jobs and retry workers cannot contact external services in demo mode.

## 3. Prove sign-in, authorization and reset first

Create two authenticated staff users with a local credential setup method documented in the README. Provide sign-in, sign-out, unauthenticated redirect and clear feedback on failed login. Reuse framework request protection and session rotation. Do not build registration, invitation flows, organization switching or a general role designer.

| Capability | Alex, admin | Sam, employee |
| --- | --- | --- |
| View fictional sales records and search | Yes | Yes |
| Add, edit, reassign, park and restore leads | Yes | Yes |
| Select an active service or broker | Yes | Yes |
| Edit the directory or run demo reset | Yes | No |
| Read or change another user's private list preferences | No | No |

Verify permissions in the server action itself. A hidden menu item alone is insufficient. Set creator and timestamps from the session and server. Reject or ignore spoofed read-only values. Preserve the signed-in actor on the event even if the assignment changes.

Build an idempotent seed mechanism and an explicit reset. Check the environment and the database's demo marker or identifier before any deletion. A reset from the UI requires admin authorization and a confirmation describing what will be cleared. A command-line reset requires an explicit demo target. Never run reset on every start. Limit it to sample rows and generated sample files. Rotate a demo generation token at each reset and reject stale form submissions from earlier generations. Recover safely if a seed step fails. Verify a second reset restores the same IDs, dates and counts. Keep separate test storage.

## 4. Implement the smallest persistent data model

Apply migrations using the project's existing naming conventions. Add stable identifiers and foreign keys where appropriate. Persist these concepts now. Later stages can extend them through ordinary migrations.

| Concept | Required state and invariants |
| --- | --- |
| Staff | Display name, login identity, role, active flag. Keep deactivated staff in history. |
| Broker and service | Stable code, display name, active flag. Prevent duplicate normalized names in each directory. Archive instead of deleting referenced rows. |
| Person or Contact | Stable ID, name, optional email and phone, normalized matching keys. Seed existing contacts for matches. A fresh lead does not automatically become a Contact. |
| Inquiry, shown as Lead | Name and contact snapshot, contact ID if matched, interest, source, broker ID, creator, owner, stage, creation instant, optional next action, parking state and reason. Retain original attribution. |
| Deal link | Allow at most one deal per inquiry. If creating the base table now, keep it minimal. Stage belongs to the inquiry and is displayed by the linked deal. |
| History | Inquiry ID, event ID, actor, event type, occurred time, recorded time and relevant old/new values. Include a single initial New lead event. |
| Personal view | User, module, view name, allowed filters, visible columns, sort field and direction. Store validated values, never executable expressions. |

Index normalized phone and email, owner with status, broker, creation date and the lookup used for next action. Represent a missing quote as unknown. Preserve original phone display separately from its matching value. An optional next action may use a minimal task table now or a field migrated into a task in Phase 2. Choose one authoritative place and document that choice.

## 5. Build the Zoho-style shell and lists

Use a compact working layout. Put Home and modules in a single left navigation area. Put global search, + Create, the sample-data marker and the signed-in user at the top. Keep labels and ordering in one configuration. Support a redacted Zoho screenshot later without rewriting view logic. Use Leviosa branding and original icons or installed components. Set the planned order to Home, Leads, Contacts, Deals, Tasks, Calls, Quotes, Invoices, Brokers and Reports. Keep Setup in the account menu.

- Show functional Home, Leads and Brokers pages now. Put catalog settings and reset under admin Setup. Expose a read-only contact match when a returning person is found. Introduce the remaining modules as their corresponding actions are implemented. Avoid dead sidebar links.
- Design the normal desktop view around a 220–240 px collapsible sidebar, 52–60 px top bar, compact 40–48 px table rows and readable 14–16 px text. These are starting dimensions. Accommodate zoom, narrow windows, long names and keyboard focus. Preserve information density without cropping the action menu.
- Make Home useful immediately with counts and links to My open leads and New this week. Show recently updated referrals. Every count and destination must share its underlying filter. Reserve Today's calls and tasks for Phase 2.
- Use one reusable module toolbar. Include the current view, matching count, filter and sort controls, visible columns, primary Create action and clear selection state. Use accessible labels for icon actions. Distinguish loading, no records, no matches, server error and denied access.
- Default Leads columns to name, preferred contact, interest, referrer, owner, next action and created date. Include Entered by in the column picker. Sort ties by a stable ID. Show dates in business time. Keep the row action and name visible on a small screen.
- Provide All Open Leads, My Open Leads, New This Week and Parked. Define open as unconverted and unparked. For this prototype use Monday as the week start. Keep a personal saved view after logout and return. Do not leak it to the second account.
- Store page, sort, filters and selected view in the URL. Retain scroll position and selected row on return. Normalize outdated saved criteria, label any reset and provide Clear filters. Bound page size and allowlist sortable fields.
- Search names, email and normalized phone. Group visible results by module. Include owner and a distinguishing contact hint. Debounce requests, ignore stale responses, support arrow keys, Enter and Escape. Apply server permission filters before returning suggestions.

## 6. Implement referral intake as a complete transaction

Build Quick Create and the full form on the same validation and save logic. Quick Create should open from any working module, preserve the prior context and focus the name. Expand to a full form without losing input. Support Save, Save and New, and Cancel. Warn before discarding edits. After a successful Save, open the resulting record.

1. Require a trimmed display name and at least one usable phone number or email. Validate whichever is supplied. Require an active owner and explicit source. Default the owner to the signed-in employee. Show Entered by as read-only. Keep service interest, note and next action optional.
2. Offer Broker referral, Direct and Unknown. Require an active broker only for a referral. Switching away must clear any stale broker selection. Reopening an existing record must still display an inactive historical broker.
3. On email or phone entry, offer likely existing Leads and Contacts. Match normalized email or phone, never name alone. If two different records match different fields, require an explicit choice. Show just enough context to distinguish them.
4. Let the rep open existing work or intentionally start a new inquiry linked to an existing person. Never overwrite the old job's broker, notes or intake snapshot. Reuse the contact only when explicitly chosen. Preserve work-in-progress if the duplicate check fails.
5. On save, authorize, validate, check the request key and write the inquiry, creation event, optional note and next action in one transaction. Scope retry keys to actor and operation. A repeated identical submission returns the first result. Reject a different payload reusing the same key.
6. Reassignment records old owner, new owner, actor and time. Keep referrer and creator untouched. Protect against two browser tabs silently replacing one another's edits with a version check and a reload option.
7. Park an open lead only with a reason. Show the paused next action and ask for confirmation. Exclude parked work from default active lists. Keep it discoverable. Restore its existing stage and request a fresh next action instead of firing an old reminder.

Expose broker detail with linked referrals, owner, entered date and current stage. Let Alex add, rename and deactivate brokers and services. Block invalid choices server-side and preserve historic references. No broker login or commission calculation is required.

## 7. Verify the result and prepare the next build

Exercise the critical path through the browser and assert persistence at the database or API layer. Keep tests in the repository. A screenshot is useful evidence for layout, but cannot establish transaction correctness.

| Try | Expected result |
| --- | --- |
| Sam enters a Getzy lead for Alex, then Alex changes ownership to Sam | Exactly one request, referrer Getzy, creator Sam, final owner Sam and one reassignment event with actor Alex. |
| Sam opens admin actions directly | Access denied, no row changed. An employee still sees allowed directory options. |
| Submit a broker referral without a broker, then switch to Direct | Inline error first. After correction the saved record has no broker ID. |
| Search Maya by mixed-case email and create a repeat request | One existing person and a new request. The older referral stays intact. |
| Trigger a write error after lead insert | No partial row or event remains. Form input survives. Retry succeeds once. |
| Filter to My Open Leads, edit a row and go back | Matching list state and position restored. A record moved to another owner disappears with an explanation. |
| Park and restore a lead, then refresh and reset twice | History survives refresh. Reset returns to the same fixtures and counts. |

Leave the database schema, matching rules, sample account access method, next-action storage choice and working test commands in the phase handoff. Phase 2 must be able to extend the existing inquiry without re-entering a lead or introducing a second stage field.

## Checklist mapped to the original tracker

These are work item IDs from the original 14-part plan. The folder number is the build sequence. Record results under the existing IDs. The instructions above define how to implement them.

### 01 · Map the Zoho workflow

- [ ] **01.1** Map the daily routine
- [ ] **01.2** Separate evidence from choices
- [ ] **01.3** Sketch five screens
- [ ] **01.4** Match his navigation
- [ ] **01.5** Define the conversion boundary
- [ ] **01.6** Limit the first release
- [ ] **01.7** Prepare a decision log

**Acceptance evidence**

- [ ] **01.A** A developer can trace one person's next click and expected outcome from intake to completion without needing a Zoho login.
- [ ] **01.B** Every visible control on the five sketches has a working action, a clearly labeled preview or a reason to stay hidden.
- [ ] **01.C** The initial intake and follow-up workflows can proceed without production records, a provider account or another client meeting.

**Question for the owner**  
Can you show me where you start your day in Zoho and which screen you use most often?

### 02 · Set up a resettable demo

- [ ] **02.1** Choose the smallest architecture
- [ ] **02.2** Separate the environment
- [ ] **02.3** Create staff access
- [ ] **02.4** Create the core records
- [ ] **02.5** Install reproducible fixtures
- [ ] **02.6** Build a reset command
- [ ] **02.7** Wire up tests

**Acceptance evidence**

- [ ] **02.A** A fresh install and two consecutive resets produce the same sample records and identifiers. A browser refresh preserves normal edits.
- [ ] **02.B** Sam cannot reset the dataset or change service settings even by opening the underlying action directly. Alex can do both.
- [ ] **02.C** The demo opens without provider credentials. An attempted outbound action cannot call an external service.

**Question for the owner**  
Who enters leads, who follows them up and who should be allowed to change settings or view client files?

### 03 · Build familiar navigation and lists

- [ ] **03.1** Build the application frame
- [ ] **03.2** Define the module order
- [ ] **03.3** Create the list template
- [ ] **03.4** Implement saved views
- [ ] **03.5** Implement search
- [ ] **03.6** Preserve context
- [ ] **03.7** Cover uncommon states

**Acceptance evidence**

- [ ] **03.A** Sam filters My Open Leads, opens a record and returns to the same rows in the same order. Reopening the saved view restores its columns.
- [ ] **03.B** Searching a fixture email returns the correct record. A no-match search offers a reset and no hidden record is exposed.
- [ ] **03.C** Keyboard navigation reaches search, Create and the first row. A long service name never covers the next action.

**Question for the owner**  
Which Zoho list, filters and columns do you rely on to decide what to work on next?

### 04 · Capture leads and referral credit

- [ ] **04.1** Seed the picklists
- [ ] **04.2** Design Quick Create
- [ ] **04.3** Add full create and edit
- [ ] **04.4** Detect likely matches
- [ ] **04.5** Persist the original request
- [ ] **04.6** Make reassignment explicit
- [ ] **04.7** Handle declined inquiries

**Acceptance evidence**

- [ ] **04.A** Sam enters a Getzy referral assigned to Alex. Reassigning it to Sam preserves Entered by Sam and Referred by Getzy.
- [ ] **04.B** A direct inquiry saves without a broker. A referral with no broker stays on the form with a field error. Double-clicking Save creates one lead.
- [ ] **04.C** Entering Maya's existing email offers the earlier contact. A second inquiry keeps her original job and source untouched.

**Question for the owner**  
When you say a broker entered a lead, do you mean the person who referred it, the employee who typed it, or both? Who is missing from the list?

## Reference behavior

Use the interaction patterns below as a reference if needed. The prototype runs without a Zoho account or API connection. These links do not describe the client’s personal settings.

- [Zoho navigation and Quick Create](https://help.zoho.com/portal/en/kb/crm/using-crm-for-everyone/transition-guide/articles/transitioning-to-the-improved-zoho-crm-for-everyone-interface)
- [Working with module views](https://help.zoho.com/portal/en/kb/crm/customize-crm-account/managing-module-views/articles/module-views)
- [Saved list views](https://help.zoho.com/portal/en/kb/crm/faqs/list-view/articles/faqs-list-views-in-zoho-crm)

## Handoff and stopping rule

Before returning, run the project’s applicable lint, build, unit, integration and browser checks. Report actual commands and outcomes. If a tool is unavailable, use the nearest meaningful check and label the unverified portion. Do not edit the supplied instruction or pretend that a checklist is test evidence.

Create or update `docs/leviosa/phase-01-handoff.md` in the application repository. Include these sections in the file and summarize them in the final response.

1. **Delivered behavior** with routes, changed files, migrations, sample screens and relevant tracker IDs.
2. **Run locally** with the exact commands used for setup, start, sample sign-in method, reset and testing. Omit passwords and tokens.
3. **Verification** with each acceptance ID, Pass, Fail, Blocked or Awaiting owner, and a test name or reproducible observation. Include any pre-existing failures.
4. **Open decisions** with provisional behavior, user impact, owner question and the smallest likely change.
5. **Next handoff** with remaining blockers and records or actions that must be reused.

Do not start another phase in the same run unless explicitly requested. Stop here with a candid readiness statement.

Phase 2 will use your signed-in staff, business clock, list and record components, stable inquiry keys, history and personal views. Document the exact paths and data relationships it should reuse.
