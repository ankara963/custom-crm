# Leviosa Boost CRM · Sales walkthrough

Use fictional records only. The demo opens on January 15, 2027 at noon in New York. The [intake brief](../../development-phases/phase-01/instruction.md), [sales brief](../../development-phases/phase-02/instruction.md) and [billing brief](../../development-phases/phase-03/instruction.md) define the business stages and attribution. The module names, Create lead, saved views, Info and Timeline follow the brief’s Zoho conventions. The owner’s actual Zoho layout and daily routine still need review.

## Follow one referral

1. **Sam** chooses **Create lead**, enters Robin Vale and `robin.vale@example.test` and `2025550199`, selects **Broker referral**, **Getzy** and owner **Alex**. Expand the full form and choose **Task** with *Call to confirm service* as the next action. To schedule a timed follow-up instead, choose **Call**, an assignee and a future local date and time. Save opens one **New lead**. Find it again by email.
2. **Alex** opens **My Open Leads**, opens Robin, changes the owner to **Sam** and reloads. Check **Referred by** Getzy, **Entered by** Sam and **Owner** Sam. Timeline shows Alex made the change. Returning to Alex’s list should explain why Robin left the view.
3. **Sam** opens **Schedule** and assigns a call. The original intake task stays assigned to Alex. The record shows the earliest open task or call. To pause work, park the open lead with a reason. Restore it from **Leads → Parked**, choose which calls to keep and give each a future time. Check the cancellation count and each activity owner before confirming. Unselected paused activities move to Closed Activities with a cancellation reason.
4. **Alex** opens **Convert**, chooses a service and reviews the contact choices. Create one contact and one deal. Check **Converted Leads** for the original entry. The stage stays **New lead** until the first quote is given.

## Try a callback

Sam opens **Today’s Calls** and chooses **Log call** on Jo Park. Pick **No answer** and schedule January 16 at 10 AM for Sam. The January 15 list loses one row. Select future dates to find a single callback, open its record and expand the call under Timeline. Jo’s $600 deal stays Pending.

## Try a return visit

Sam starts a lead for Maya Torres with `MAYA@example.test`. Inspect the existing inquiry, then choose **Link to Maya Torres** and select Getzy for the new referral. Save and check her contact. It should show December’s **Completed** Aharon referral and a separate **New lead** for Getzy. A matching name alone never links people. For a walk-in, try a different fictional email and **Direct**. Use **Unknown** only when the source is unclear.

Open Maya’s Getzy lead. **Convert** with Quick credit repair and review the preselected **Reuse Maya Torres** option. Add a note to the new deal. Create a $1,200 pay-in-full draft due January 22. Open **Preview** to check the customer copy. **Mark quote given** records the channel and date locally. Reload the job. It should show Pending once. Her older job stays Completed at $300 and its timeline excludes the new note.

A returning client can also start under **Leads → Contacts → New inquiry**. Reuse keeps each job’s broker, owner and invoice separate. On the job open **Related** for the contact, source inquiry, versions, invoice, visible samples and other work. Check Alex’s **Reports** for new business under **All records**. Select **Walkthrough** only for the four fixture customers.

## Screens to review

| Screen | First action and result | Return or cancel |
| --- | --- | --- |
| Home | Open **Today’s Calls**, **My Tasks** or **My Overdue**. | Use the queue filters to narrow the list. |
| Leads | Open a row or create a lead. Save opens the record. | Back restores the list and focus. |
| Calls and Tasks | Schedule, complete or reassign an activity. | The row moves when it no longer matches. |
| Contacts | Inspect the profile, related jobs and timeline. | Open a specific job before logging activity. |
| Deals | Try moving a New lead to Pending. | Cancel keeps the original card and totals in place. |
| Quotes | Compare draft terms with the current given version. | Only recording a given revision replaces the quoted value. |

Alex manages the directories and demo reset under **Account → Setup**.

## Observe before deciding

Ask the owner to pick the first list of the day, point to where conversion belongs, identify which broker earns credit for Maya’s return, handle a rejected quote and distinguish booked work from cash received. The proposed timing and handling above remain provisional. Record answers in the [decision log](decisions.md).

## Close two jobs in opposite orders

Use two separate fictional converted inquiries. Give each a $1,000 quote dated January 15 with four $250 installments. Staff only record events. No money changes hands.

1. On the first quote, choose **Record signed agreement**. Use the current business time and a fictional reference. Open the invoice and check **Unpaid**. Choose **Record payment** for $250. The original invoice now shows **Part paid** and $750 due.
2. On the second job, use **Move** on the Pending card and record the $250 first. Open the job and record the signed agreement. Refresh. The same invoice shows one receipt, $750 due and the original close date. A new quote revision is unavailable on either job.

## Finish Eli’s work and keep collecting

Start with Eli’s seeded job. Open **Invoices**, filter for **Part paid** and **Overdue only**. On SAMPLE-0002, enter $150 received January 15 with reference *Sample catch-up*. The second installment clears. Verify $500 paid, $500 due, $0 overdue and $250 next due February 10 on the invoice. Download the current PDF. A $501 payment fails, leaving your entry available to correct.

Find Eli in **Deals → Closed work**. Try moving him to Completed, then cancel. Open his record, confirm **Complete work** and choose a collections callback assigned to Sam for January 18 at 10 AM. Verify the job in **Completed**, the callback under future calls and the same outstanding balance on Eli’s contact. You can still record a receipt after completion.

Open Eli’s contact as Alex and preview the fictional ID. Sign out, then sign in as Sam and retry that link. The ID is unavailable. Sam can open the generated invoice and add an agreement sample. Removing the sample leaves the signature confirmation intact.

## Rehearse a communication without sending anything

Use the original Jo callback before the manual example above, or work from the replacement scheduled there. Open **Simulated call** from her row, start and end the demo, choose **No answer** and schedule a future callback. Select **Simulate next save failure**. Retry with your notes intact and check the one completed call and one replacement. Cancel a first call on Rae and verify no activity appeared.

On Jo’s job, open **Simulate email**, use `jo@example.test`, enter a subject and body and select the given quote. Save a draft. Check that no sent entry appears. Simulate sending, then add the fictional reply. Use Timeline to distinguish the two simulated entries from manual logs.
