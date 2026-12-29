# Leviosa Boost CRM | Staging QA and fixes

**29 December 2026 · Signed-in Chrome session · Alex, admin · [Staging site](https://custom-crm.on-forge.com/)**

**Verdict — The core sales flow works.** I entered a lead, scheduled a call, recorded its simulated outcome, converted the lead, gave a quote, recorded a fictional deposit, finished the job and reconciled the balance. The client history stayed connected. A rep can see a successful sale through from inquiry to collection. The main workflow gaps are what happens before setup, after a customer says no and when paid work needs an owner.

**Demo decision — Ready for a guided direct-sale walkthrough using the on-screen invoice.** Avoid promising PDF delivery, broker intake from the current directory, automatic logging of real communications or a complete loss process. Fix the PDF issue and prepare the missing directories before a free-form demo.

**Coding agent** — Start with S01 and S02. Keep the deployed six-link sidebar, including Outlook. The previous N01 patch is already reflected in staging. Do not apply it again. Use this report as the current browser evidence. Retain earlier test cases for paths not exercised here. Paths refer to the project root containing `artisan`. Confirm the deployed revision before changing code. Browser observations and local source clues are labeled separately.

## 1. What changed on staging

The workspace initially showed zero sales, leads and contacts. Both directory lists were empty. All test activity concerns one approved synthetic customer. Keep the test record identifiable and exclude it when presenting real revenue. Do not reset or purge the shared database.

| Item | Staging result |
|---|---|
| Service added | Quick credit repair, from the original brief. One active service was needed to make conversion possible. No broker was added. |
| Customer and source | [QA Riley Demo](https://custom-crm.on-forge.com/contacts/1) · Direct · Alex entered and owns the inquiry |
| Lead and history | [Inquiry 1](https://custom-crm.on-forge.com/leads/1) · 2:30 PM follow-up scheduled, one simulated call logged as Connected, no open callback left |
| Job | [QA Riley Demo - Quartz71](https://custom-crm.on-forge.com/deals/1) · New lead → Pending → Closed by payment → Completed |
| Proposal | [Quote 1, version 1](https://custom-crm.on-forge.com/quotes/1) · $1,000 · deposit and three installments of $250 each |
| Invoice | [SAMPLE-0001](https://custom-crm.on-forge.com/invoices/1) · part paid · single test receipt `QA-QUARTZ71-DEP` |
| Communications | One internal simulated email and its simulated reply. No external call, message, calendar write, real payment or agreement. |
| Dates | CRM clock was fixed at January 15, 2027, noon in New York. Outlook displayed the real calendar date, December 29, 2026. |

**Expected totals using the CRM's January time period**

| Check | Observed on staging |
|---|---|
| Booked, cash, receivable | $1,000 booked once, $250 cash once, $750 outstanding |
| Schedule | Deposit covered. $250 each due January 22, February 22 and March 22, 2027. Nothing overdue on January 15. |
| Sales by broker and service | One Direct sale and one Quick credit repair sale. Each is a view of the same $1,000. |
| Current pipeline | One Completed deal. Zero Work in progress. |
| Stage entries | One entry into each of the four stages. Four transitions represent one customer journey. |
| Collections | Outstanding amount links to the correct invoice. Overdue only excludes it. Clearing the filter restores the row. |

## 2. Fix before the client demo

### S01 · Invoice PDF fails twice

**Confirmed failure.** On the new invoice, Download PDF replaced the CRM with a plain error page. After completion I followed Reports → Collections → the $750 outstanding amount → the invoice and retried. The same error appeared. The client file preview opens the working invoice detail page. It does not prove PDF generation works.

> The sample invoice PDF is unavailable. Check the local browser installation and retry the download.

**Impact.** An employee cannot produce the client document from staging. The message points to the employee's browser, though the local implementation attempts to render the PDF on the server.

**Investigate and fix**

1. Match the staging request to a sanitized application exception. Separate invoice preparation, HTML rendering, process startup, browser launch, timeout and invalid output. The generic message alone does not identify the cause.
2. Local source hints are `app/Http/Controllers/InvoicePdfController.php`, `app/Support/InvoicePdf.php`, `resources/views/invoices/pdf.blade.php`, `resources/js/render-invoice.mjs` and `tests/Feature/InvoicePdfTest.php`. Confirm those paths match the deployed release. The reviewed controller reports a generic 503 on failure. No HTTP status was independently captured in the browser.
3. Check the runtime as the account that executes the web request. Verify the Node executable, renderer import, Playwright and matching browser availability, permissions, required system libraries and temporary storage. Check the deployment's production dependency installation. Use a synthetic fixture to exercise the actual renderer. Avoid exposing customer information or system paths in the UI.
4. Keep the invoice visible if download fails. Offer Retry with a short message and a support reference. Do not ask staff to install a browser. Preserve authorization and existing generation checks.
5. Add a post-deployment PDF check using an authenticated sample invoice. The local feature tests mock process execution. Keep those tests and add a real renderer check.

**Pass when** both invoice and report routes yield an opening PDF for SAMPLE-0001. Confirm it displays $1,000 total, $250 paid and $750 due with the correct schedule. A forced failure keeps the user on the invoice, creates no receipt and offers a retry.

### S02 · An unconfigured workspace leaves sales staff stuck

**Confirmed on first use.** Broker referral offered only “Choose a broker.” The Service interest picker had no services. A direct inquiry saved successfully. In Convert, even after selecting Create a new contact, Service contained only “Select a service” and the conversion button remained disabled. Adding Quick credit repair through Account → Setup immediately made conversion possible.

**Why it matters.** A new rep cannot tell whether setup is incomplete or they made a mistake. The local deployment guide deliberately starts a fresh MySQL workspace with empty directories. That explains why an empty workspace is possible. It does not explain the missing guidance to a rep.

**Implement**

1. On first use, tell an admin when there are zero active services or brokers. Explain the specific effect of each gap and link to the correct Setup section. Let an employee know who must configure it. Preserve the draft when returning.
2. For Broker referral with zero active brokers, show the missing prerequisite inline. Keep Direct and Unknown available for legitimate cases. Never silently assign a broker or turn a referral into a direct sale.
3. In Convert, replace an empty required menu with a clear explanation and recovery action. Keep historical references to archived entries intact. Make a newly activated option available without re-entering the lead.
4. Check `resources/js/Components/LeadForm.jsx`, `resources/js/Components/Convert.jsx`, `resources/js/Pages/Setup.jsx` and `resources/js/Pages/Home.jsx`. Test empty, archived-only and populated directories under both roles.

**Demo preparation** — Quick credit repair now exists. The remaining services in the brief are Maxed-out credit card relief, Inquiry removal, and Card stacking and business lines of credit as one service. The named broker candidates are Getzy, Aharon, Chaim Herman and Nissi. Confirm the active list with the owner before importing or activating entries. Keep test fixtures separate from approved configuration.

**Pass when** a new rep can tell exactly why a referral or a conversion is blocked, and an admin can finish setup and return to the same customer without losing work.

## 3. Make the workflow usable beyond the successful sale

### S03 · Give a declined quote a destination

**Observed.** Pending correctly flagged “Needs review · No next action.” The only destination offered by Move was Closed. I could schedule a follow-up or revise the quote. I found no way to record a final rejection. A declined deal can stay in the same queue as a serious prospect.

**Decision before coding.** Ask what should happen if the customer declines, postpones for a month or requests no more contact. The existing four stages describe the successful path. Keep them. Define the allowed outcome, reason, date, user, follow-up disposition, reopening rule and reporting treatment for each exception. Never count a refusal as a win or infer consent from a stage change.

**Immediate improvement.** Make “Needs review” actionable with a Schedule shortcut. Keep it visible in the review filter until follow-up or disposition is recorded. Do not schedule a call automatically.

**Pass when** a clear rejection cannot inflate booked sales, a postponement appears on the correct rep's date, and a contact restriction prevents unwanted outreach. Preserve quote history and any unrelated tasks.

### S04 · Show who owns the work after payment

**Observed.** Recording the deposit closed the deal and left “No action scheduled.” A manual Schedule button was available. Complete work was immediately available. The completion dialog warned that $750 was outstanding and offered an optional collections callback, defaulting to January 16 at 10 AM. The first unpaid installment was due January 22. I turned the callback off before confirming. The invoice remained open as intended.

**Recommendation.** Show a handoff at close with job owner, next work action and due date. Link it to the current activities system and the customer's files. For collections, show the next due amount and date beside the callback scheduler. Ask whether callbacks should default to tomorrow, the due date or a specified number of days beforehand. Do not block completion based on balance without an agreed rule.

**Pass when** a rep can identify who acts next on an accepted job. Completed work with debt stays in Collections, and an optional callback creates exactly one activity when requested.

### S05 · Make the deposit and installments read consistently

**Observed.** The $1,000 split originally gave $333.33, $333.33 and $333.34. Entering a $250 deposit left a temporary $1,250 schedule. Save was correctly blocked. Split equally repaired it. The quote called January 22 “Installment 1,” the payment dialog called it “Payment 2” and the invoice called it “2 · Installment.”

**Implement.** Explain “Split the remaining $750” beside the deposit and offer to rebalance automatically generated rows. Preserve manual edits until confirmed. Use one display policy across quote, payment, invoice and PDF. A deposit followed by three installments should read Deposit, Installment 1, Installment 2, Installment 3. Retain internal ledger positions. Start in `resources/js/Pages/Quotes/Edit.jsx`, `resources/js/Components/BillingActions.jsx` and `resources/js/Pages/Invoices/Show.jsx`.

**Pass when** every view uses the same dates, labels and cents. Keep the over-allocation guard. Also show an immediate warning for a payment above the available balance. A figure of $1,000.01 left the payment button enabled on this test. I corrected it before submitting, so server acceptance of an overpayment was never tested.

### S06 · Identify the sender and separate simulated activity from real Outlook

**Observed.** The deal showed the inbound simulated reply and outgoing message separately. Both showed “Performed by Alex · Recorded by Alex.” The collapsed timeline also credited Alex on the incoming reply. The Outlook workspace showed Connected and explicitly warned about real changes, while the CRM uses a fixed demo date.

**Implement.** Use From and To on messages alongside the staff recorder. For a simulated incoming example, label the sender as the fictional customer and the action as simulated by the employee. Keep the Outlook navigation link. Maintain a clear distinction between Log past email, Simulate email and Compose in Outlook. Never route the simulator through the real mailbox. Confirm actual mailbox-to-record matching separately with an authorized test mailbox.

**Pass when** a viewer can distinguish the sender, recipient, recorder, source and date without expanding each item. Verify one event for each direction and no external delivery from a simulated action.

### S07 · Help a rep return to the last customer

**Observed.** The dashboard showed $1,000 booked and one completed job but “Recently updated referrals” said “No linked inquiries yet.” This was a direct sale, so the referral-only list was legitimately empty. Empty Contacts offered Clear filters even before there were any customers. After conversion, the default Leads list was empty.

**Recommendation.** Keep the six main links. Add a small Recent customers or Recent work section on Home that includes direct clients, with a Broker referrals filter. Explain where converted leads went and link to Deals or Contacts. Empty contact directories should show how to create the first contact through lead conversion. Keep the dashboard accessible from the logo.

**Pass when** a returning rep can reach QA Riley Demo without remembering whether the record is still a lead. Preserve the separate broker view and avoid double counting converted inquiries.

## 4. Keep these verified improvements

- The admin sidebar showed Leads, Deals, Calls, Invoices, Reports and Outlook. Contacts and Brokers opened under Leads, All quotes under Deals, My tasks under Calls, and the logo returned Home.
- Intake allowed an explicit timed Call. It appeared once in Follow-ups, cleared after the simulated outcome and remained in the converted history. The initial note survived conversion.
- Searching only for `Quartz71` found the job and its quote separately. Opening the job from Invoices preserved Back to Invoices.
- A new inquiry for the existing customer preselected the correct contact. I canceled before creating a second inquiry.
- Draft stayed New lead. Marking the quote given moved it to Pending. One simulated receipt closed it and generated one invoice. Completed replaced Move with View invoice and retained the outstanding balance.
- Related connected the source inquiry, customer, accepted quote, invoice, activity and generated file. The file preview led to the working invoice detail.
- Home and Reports used All records. Service, broker, collections, current pipeline and historical stage counts reconciled. A direct sale appeared under Direct.

## 5. Take these questions into the demo

1. “When someone says no to a quote, where should it go? How is that different from call me next month?”
2. “Who owns the job immediately after the deposit? What must they check before work can begin or be marked complete?”
3. “This job is finished with $750 unpaid. Who follows up, and on what date?”
4. “If a customer comes back through another broker, should staff qualify them again or start a new deal immediately?”
5. “Which calls and emails must appear automatically? If a client has two jobs, how do you decide which one a reply belongs to?”
6. “Which broker names and services should every new workspace start with, and who keeps them current?”

**Limits of this run.** This was a Chrome walkthrough of staging as Alex. I did not test Sam's staging permissions, actual broker attribution with a populated directory, a second saved sale, signature-only close, duplicate or backdated receipts, real mail delivery or ingestion, real telephony, sensitive document access, or a mobile staging session. Keep those checks open. There were no changes to the application code or deployment.
