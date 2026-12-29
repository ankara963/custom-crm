# Leviosa Boost CRM — Build instructions

Implement the requirements below in the existing CRM. Start with a working checkout, reproduce gaps, make the changes, and run the acceptance tests. Preserve behavior that already passes. Prioritize usable client files, automatic communication history and the built-in dialer.

## 1. Work in the existing application

- Start at the repository root containing `artisan`. Follow `AGENTS.md` and the existing Laravel, Inertia, React and Tailwind conventions. Inspect the current branch before editing.
- Keep the six admin navigation items **Leads, Deals, Calls, Invoices, Reports and Outlook**. Keep Contacts and Brokers under Leads, Quotes under Deals, and My tasks under Calls. Preserve role-based visibility and existing saved views.
- Reuse the existing records, forms, policies, action receipts and history. Use additive migrations compatible with local SQLite and server MySQL. Preserve IDs, quote versions, invoice allocations, existing file links and historical attribution.
- Keep the prototype usable without external services. Keep simulated activities clearly labeled and isolated from live actions. Preserve contact restrictions and permission checks on every new action.
- Use isolated databases and synthetic fixtures for tests. Do not reset a shared database, activate unconfirmed brokers, send real messages, place external calls or upload actual identity documents during development.

## 2. Configure services, referrals and intake

**Start with** `SetupServicesTest.php`, `CatalogController.php`, `LeadController.php`, `ConversionController.php` and the existing Setup and lead forms.

1. Reuse the existing service setup command. Run `php artisan crm:setup-services --dry-run` against the intended test database, inspect the preview, then run `php artisan crm:setup-services` in that environment. Verify a second run creates no duplicates and leaves brokers and customers untouched.
2. Make these four services selectable at intake and conversion. Keep the final entry as one service.

   - Maxed-out credit card relief
   - Quick credit repair
   - Inquiry removal
   - Card stacking and business lines of credit

3. Keep the broker directory editable in Setup. Use **Getzy, Aharon, Chaim Herman and Nissi** as local broker fixtures. Leave the shared broker directory unchanged.
4. Keep **Referred by** as the selected broker, **Entered by** as the authenticated staff member who created the inquiry, and **Owner** as the current assignee. Set the creator on the server. Reassignment and conversion must preserve the original creator and referral.
5. When a required directory is empty, explain the missing setup inline and preserve form input. Link admins to Setup. Keep Direct and Unknown distinct. Never silently change a referral to Direct.
6. Retain client name, phone, email, service, source and notes when converting. Reuse a selected existing contact without merging unrelated inquiries or jobs.

**Pass when** Sam enters a Getzy referral, assigns it to Alex and converts it. The new deal retains the correct client, service and notes. The creator is Sam and the referring broker is Getzy. A separate direct lead converts without a broker.

## 3. Complete the four-stage sales flow

**Start with** `DealStages.php`, `QuoteWorkflow.php`, `QuoteTerms.php` and `BillingWorkflow.php`. Apply transition rules on the server across every entry point.

| Stage | Trigger | Required behavior |
|---|---|---|
| New lead | First contact | Create one inquiry. Conversion and a draft quote leave the stage unchanged. |
| Pending | A quote is given to the client | Record the version, channel, employee and time. Keep earlier versions available. |
| Closed | A signed agreement is recorded **or** a valid payment is received | Accept the applicable quote, record the first closing event, book the sale once and generate one invoice using the existing billing flow. |
| Completed | Staff explicitly confirm that the work is finished | Keep the invoice, receipt history and unpaid balance available. Further payments leave the job Completed. |

- Preserve the existing manual signed-agreement action. Associate evidence with the correct customer, deal and quote version. Uploading an unsigned agreement alone must leave the stage unchanged.
- Retain the quoted amount, payment type, optional deposit, installment amounts, due dates and notes. Support payment in full and installments. Calculate using integer cents. Require the deposit plus remaining installments to equal the quote total.
- Generate invoice terms from the accepted quote. Show total, amount paid, remaining balance and dated installments. Reuse the existing ledger and duplicate protection. A retried submission or later signature must never create a second sale or invoice.
- Keep one generated invoice link under the customer’s files. Verify the existing PDF renderer with `php artisan invoices:check-pdf`. Test downloads from both invoice detail and the Collections drilldown. A failed download must leave the invoice visible with a retry action.

**Pass when** a $1,000 signed deal with no payment shows $1,000 booked, $0 paid and $1,000 outstanding. In a separate test, a $250 deposit closes a $1,000 deal without a signature. Three $250 installments remain. Recording a later signature and completing the job leave $750 outstanding. The final three receipts reduce it to zero.

## 4. Implement private client document uploads

**Start with** `SampleCatalog.php`, `SampleFileRequest.php`, `SampleFileController.php` and `SampleFiles.jsx`. The existing catalog links sample templates. Add an actual upload path while preserving the sample workflow.

1. In the existing client Files area, support **ID, Social Security card, Credit reports, Invoices and Agreements**. Distinguish uploaded files, generated invoices and samples.
2. Store file bytes privately behind authenticated access. Keep an opaque storage key, client ID, optional deal ID, category, original display name, validated media type, size, uploader and timestamp. Reject a deal belonging to another client.
3. Validate size and actual file type server-side. Support PDF, JPEG and PNG for the prototype. Keep limits configurable. Clean up partial writes after failures. Never expose storage paths or include document contents in logs, activity summaries or search.
4. Enforce category and record access on listing, upload, preview, download and any changes. Preserve the current admin-only restriction for ID and Social Security card. Check both original and destination categories when reclassifying.
5. Keep the contact view complete and each deal view scoped to its own files. Preserve generated invoice links and referenced agreement evidence. Record permitted file actions in history without exposing restricted metadata.

**Pass when** an admin can upload and retrieve dummy files for all five categories after reload. An employee cannot discover or download restricted files, including through a direct request. Two jobs for the same client display the correct files. A rejected upload leaves no orphan file or broken record.

## 5. Connect call and email history

**Start with** `ActivityWriter.php`, `History.php`, `Interaction.php`, `Timeline.jsx` and the `DemoRecord` model concern.

- Render each communication once with channel, direction, actual sender or caller, recipient, date, time, employee, outcome and source. Display the recorder separately when different. Keep history accessible before and after conversion.
- Keep activity linked to the correct inquiry and customer. Link a job only when the association is explicit or unambiguous. Never guess between several clients or jobs.
- Existing demo models force demo scope. Keep that isolation intact. Store live provider events separately from resettable demo records and combine authorized history at read time. Keep live timestamps independent of the fixed rehearsal clock.
- Deduplicate provider events using the account and stable external identifiers. Handle retries and out-of-order updates. A timeout must not trigger a second external call or message.

### 5A. Calls and follow-ups

1. Extend `ActivityQueue.php`, `CommunicationPreview.php` and the existing Calls screen. Keep cold calls and scheduled follow-ups distinct. Show contact, current number, assigned rep, last outcome and next-action time.
2. Support calling from an eligible queue row or client record. Recheck permission, current number and contact restrictions immediately before dialing. Keep an invalid or restricted contact out of actionable call queues.
3. Implement an in-app dialer with a provider adapter. Use the configured provider where available. Support starting and ending calls, connection state, failure feedback and automatic logging of call attempts. Reuse the simulator as a separate test path.
4. Correlate provider updates with the initiating rep and CRM record. Validate provider callbacks. Update the same call across ringing, connection and completion. Capture no-answer, busy and failed outcomes. Let the rep add notes and a dated callback without re-entering the call.
5. Rescheduling must replace the open callback once. Completing an attempt must preserve its history and clear the consumed queue item. Use the CRM business timezone when displaying due times.
6. If no provider is configured, complete the adapter contract, UI, event handling and automated tests with a fake provider. Show live dialing as unavailable. Do not silently fall back to simulation.

**Pass when** a no-answer attempt creates one history entry and one requested callback. Replaying the provider event creates neither a duplicate call nor a second callback. A connected call that ends normally records one final outcome.

### 5B. Automatic Outlook logging

1. Extend `OutlookActions.php`, `OutlookGateway.php` and the existing Outlook forwarder. Preserve shared-mailbox permissions, recipient checks, send confirmation and request receipts.
2. Automatically record a successful CRM-linked send or reply on the correct timeline. Distinguish accepted, sent, failed and unknown outcomes using available provider evidence. Never claim delivery from acceptance alone.
3. Use available mailbox read or event support to reconcile sent items and replies for matched CRM conversations. Prefer explicit CRM context and message identifiers. Leave ambiguous matches unlinked. Prevent duplicate entries when a sent item later appears during synchronization.
4. Keep manual logs, simulations and Outlook activity visibly distinct. An incoming reply must show the customer as sender and the employee as recorder where applicable. Store only necessary event metadata. Preserve restrictions on mailbox contents, message bodies and attachments.

**Pass when** one confirmed send and its reply appear once each on the correct timeline. A draft creates no sent event. Replaying the action or syncing again creates no duplicate. An unrelated mailbox message stays outside customer history.

## 6. Reconcile reports

**Start with** `ReportQuery.php`, `ReportFilters.php` and `ReportQueryTest.php`.

- Display New lead, Pending, Closed and Completed entries by selected period. Keep current pipeline counts separate from historical entries. Conversion alone creates no additional stage entry.
- Show sale counts and amounts grouped by service and by referring broker. Keep Direct and Unknown separate. Preserve historical attribution after broker edits, reassignment or archival.
- Show booked value, payments received and outstanding balance separately. Use closing dates for bookings, receipt dates for collections and the report cutoff for balances. Apply the business timezone consistently.
- Verify each drilldown against its source records. Count each deal once per grouping. Never add broker and service breakdowns together to calculate overall revenue.

**Pass when** one referred $1,000 deal with a $250 deposit appears under its broker and its service. Overall booked value is $1,000, cash received is $250 and outstanding is $750. A payment in the following month changes that month’s collections without duplicating the original booking.

## 7. Verify and deliver

Use the repository’s isolated test configuration. Extend existing Pest and Playwright coverage for each changed workflow. Run these checks from the repository root.

```sh
php artisan test
npm run build
php artisan invoices:check-pdf
npm run test:browser
```

- Test both admin and employee access, an empty workspace, a populated workspace, a direct sale, a broker referral and a returning client with two jobs.
- Verify SQLite behavior and exercise new migrations against a disposable MySQL database when available. Never run destructive test resets on the shared server.
- Test external integrations through fakes first. Mark live dialing and mailbox logging verified only after an end-to-end test with authorized test accounts and destinations. Finish all independent work even if a provider is unavailable.
- Return a concise implementation summary listing changed files, migration or configuration steps, tests run, results and remaining external dependencies. Distinguish locally verified behavior from deployed behavior.
