# Leviosa Boost CRM — Outlook and email UX review

**30 December 2026 · Staging Chrome session · Admin · Coding agent handoff**

**Start on the customer record.** A sales rep checking a quote should be able to read earlier emails, send a reply and schedule a call without leaving the deal. A rep who starts in Outlook should see that same deal beside the message. Both routes must show where the correspondence will be recorded.

Keep **Outlook** in the current sidebar and **Mail / Calendar** inside it. Add **Emails** within the existing lead, contact and deal pages. Preserve the four deal stages, current role restrictions, Outlook forwarding service and follow-up queues. No new top-level email module or mailbox provider is needed.

Use the companion **Leviosa-Outlook-UX-Layouts.png** as a proposed desktop layout. Its examples are fictional. The top view is the first implementation priority. The lower view shows the proposed mailbox after the second pass.

## What the review establishes

| Evidence | Scope |
|---|---|
| **Browser** | Walked through [staging](https://custom-crm.on-forge.com/outlook) in the open Chrome work profile. Checked All messages, folder picker, Drafts, Sent Items, an already-read sent test message, Reply, Forward, blank and linked Compose, Calendar round-trip, cancellation, refresh, keyboard focus, contact and deal histories, past-email logging and simulation forms. |
| **Local source** | Inspected the current checkout at revision `8f2d88f`. Use it to locate changes. Verify deployment parity before relying on its behavior. Source review indicates linked Outlook logging already exists. |
| **Limits** | No live send, draft save, history sync, attachment upload, message move, delete, calendar change or CRM edit. Delivery, background sync, simultaneous editing, employee behavior and narrow-screen layouts need separate tests. No real mailbox text or addresses appear in this handoff. |

**Keep what worked.** Deal and contact compose prefilled the current address and locked it. The timeline distinguished the simulated customer from the staff recorder. Filtering by email reduced the test deal’s history to the two expected messages. The activity-origin picker included Outlook, Manual and Simulated. Manual logging and simulation both explained that no email would leave the app.

## Target flow using the existing functions

| When a rep starts here | Put these actions together | Reuse |
|---|---|---|
| Lead, contact or deal | **Emails → This deal / All contact emails → Read → Reply or Send email → Review → Confirm send**. Close back to the same record, tab and scroll position. | Current timeline, source and job filters, related records, Outlook composer and send confirmation. |
| Outlook inbox | **Inbox → Message → CRM details → Open deal, Add note or Schedule follow-up**. Preserve the selected row after each action. | Existing reader, CRM search, deal links, note and Schedule forms. |
| Unrecognized address | **Find record → Link existing** or **Create lead** with name and address prefilled. Show possible duplicates before saving. | Existing contact matching, lead creation and conversion rules. |
| Already-sent correspondence | **Emails → Log email**. Record direction, staff, date, outcome and summary. Label the entry Manual. Keep simulation in a separate demo menu. | Existing Log past email and Simulate email forms. |

Zoho CRM’s record-level Emails list is the baseline. Borrow the contextual details pane and follow-up shortcuts from Zoho SalesInbox selectively. The review does not assume the client previously enabled SalesInbox. See [Zoho record email history](https://help.zoho.com/portal/en/kb/crm/faqs/emails/articles/faq-working-with-emails), [deal association](https://help.zoho.com/portal/en/kb/crm/connect-with-customers/email/user-functions/articles/email-association-with-deal) and [SalesInbox navigation](https://help.zoho.com/portal/en/kb/crm/salesinbox/getting-started/articles/zoho-salesinbox-your-sales-focused-email-client).

## Pass 1 — Fix confusing and risky actions first

### E01 · High — Reply from Sent Items can point back to the sender

**Reproduced.** Open Sent Items, choose an already-read sent message and compare its From and To fields. On the item tested, Reply displayed the original sender as the destination instead of the original external recipient. Both sent rows also showed the same sender name. The review stopped at the displayed address.

**Implement**

- Show **To + recipients** and sent time for sent rows. Show **From + sender** and received time for inbound rows. Include direction in mixed lists. Show the time for same-day items.
- For received messages, honor the provider’s Reply-To information. For an outbound item, offer **Follow up with recipient**. Prefer replying to the latest relevant inbound message in that conversation. Otherwise create a clearly labeled new message for the selected external recipient. Preserve subject and CRM context where valid.
- Resolve direction using provider data and the connected mailbox identity, including known aliases. Never use display name alone. If several destinations exist, require explicit selection. Do not silently include copied recipients or the shared address.
- Verify the actual provider action matches the reviewed destination. Changing the displayed address alone cannot fix a provider reply operation.

**Pass when** received mail with a different Reply-To, a sent-only thread, an alias, multiple recipients and a deliberate self-addressed message each show the intended recipient before confirmation. Use fake provider assertions on the actual outgoing operation. [Microsoft reply behavior](https://learn.microsoft.com/en-us/graph/api/message-reply)

### E02 · High — The same URL can open two different composers

**Reproduced.** On the synthetic deal, select Timeline and filter to Email logged. Click Compose in Outlook. The recipient is locked. Cancel, then click Compose in the mailbox. The new form has a blank editable recipient and no link notice, while the URL still contains the original lead. Close it and reload. The original customer composer reopens. Browser Back returned to the deal’s Info view and lost the email filter.

**Implement**

1. Open the existing composer as a drawer over the originating record. Keep the same route, selected tab, filters and scroll. At narrow widths, use a full-screen sheet with a named return action.
2. Show **From**, **To** and an explicit **Linked to customer / deal**, **Contact only** or **Mailbox only** label on compose, review and saved draft reopen. Show a link to the record. Use a verified sending identity.
3. Consume one-time compose parameters when the action is closed. Reload must respect the closed state. Toolbar New email starts visibly unlinked. Never inherit a previous recipient silently.
4. When a contact has multiple jobs, offer an explicit deal picker. Never infer the job from the most recent activity alone. Revalidate permissions, current recipient, restrictions and association on the server.

**Pass when** Cancel, Escape, reload, Back, save, reopen and successful confirmation all preserve the intended scope. One linked message produces one eligible timeline entry. Unlinked messages stay outside unrelated records.

### E03 · High — The user cannot see the full effect of Send or Save draft

**Browser.** The generic composer showed To, Subject and Message. It lacked the sending mailbox address and CRM status. Attachments required saving a draft first. **Source.** The first Send advances to review. Save draft writes to the shared mailbox. Existing draft review only indicates that attachments exist.

- Rename the first action **Review email**. Use **Confirm send** only on the review step. Move keyboard focus to the review heading and prevent repeated clicks or keypresses from skipping review.
- Show the actual From address, To, any Cc/Bcc, subject, body, files with names and sizes, and CRM destination. Keep **Edit** available. Display conflicting-address warnings next to the affected recipient.
- Use **Save to shared Drafts** and show the saved state and time. Provide **Attach file** immediately. If a shared draft is required, explain that effect before creating one. Keep one draft open through upload and retry. Retain the existing file limit and plain-text conversion warning.
- Recheck a shared draft’s version and reviewed contents before sending. On a mismatch, reload the latest version for review. If the provider lacks version checks, compare the available current fields and describe the remaining race in tests. This is a source-review risk.
- Distinguish **Accepted by Outlook**, **Sent**, **Failed** and **Status unknown**. Offer **Check Sent Items** after an uncertain result. Never retry a send automatically. Keep existing duplicate-request protection.

**Pass when** the first action performs no send, changed drafts require fresh review, a failed attachment leaves a recoverable draft, and a timeout cannot create a second transmission. [Shared mailboxes](https://support.microsoft.com/en-us/outlook/sharing/open-and-use-a-shared-mailbox-in-outlook) · [Microsoft send status](https://learn.microsoft.com/en-us/graph/api/user-sendmail?view=graph-rest-1.0)

### E04 · Medium — Closing a composer creates unnecessary friction

**Reproduced.** Type a synthetic address fragment, press Escape and cancel the discard prompt. Input is preserved. Clear the field back to its original value, then Cancel. Chrome still asks to discard changes. After dismissal focus returned to the document and Tab moved to browser controls.

- Compare current fields and attachments with their initial or last-saved values. Only prompt for actual changes. Use explicit **Keep editing** and **Discard changes** choices. Discarding local edits must not delete a shared draft.
- Restore focus to the initiating button or the source record’s Emails heading. For a locked recipient, start typing focus in Subject. Keep Reply focused in Message.

**Pass when** an untouched or fully reverted form closes immediately. Real edits survive Keep editing. Keyboard users can continue at their previous location. [Fluent dialog guidance](https://fluent2.microsoft.design/components/web/react/core/dialog/usage/)

## Pass 2 — Make everyday email work like the familiar CRM

### E05 · High — Create a record-level Emails view

The deal’s Compose in Outlook link sits near billing actions. Log past email and Simulate email sit beside activities. History requires opening Timeline and choosing an event type. Bring the existing functionality together.

- Add **Emails** beside Info, Timeline and Related on the appropriate records. Use a shared filtered history component and the same action handlers. Keep Timeline as the complete audit trail.
- Default deals to **This deal** and offer **All contact emails** where permitted. On a contact, include filters for job and source. Show subject when available, direction, counterpart, source, status, staff and date. Manual or simulated entries must never trigger a live reply by accident.
- Preserve permissions. The local Outlook event payload omits subject and body. Show a metadata-only fallback when necessary. Fetch permitted previews on demand without copying the shared mailbox into ordinary CRM notes or exposing restricted data to employees.
- Keep **Send email** primary for users with live access, **Log email** secondary and **Simulate email** under Demo tools. Move **Simulate next save failure** to QA-only controls.

**Pass when** a rep sees the deal’s email history in one click and can start a linked email without leaving it. A contact with two jobs can switch scope without mixing either job’s correspondence.

### E06 · High — Give the reader a CRM details panel

The tested reader offered Reply, Forward, Move and Delete without a customer link or follow-up action. Add a collapsible right panel with the customer, owner, linked deal, stage, next action and existing **Schedule follow-up** and **Add note** forms.

| Match state | Display and behavior |
|---|---|
| Linked | Show the linked record and deal with **Open**, **Change** and an authorized **Unlink** action. Keep an audit record. Unlinking never deletes mail. |
| Possible match | Show candidate names and jobs. Require selection before associating the message. Same address alone is insufficient for ambiguous cases. |
| Unknown sender | Show **Find record** and **Create lead**. Prefill only the reviewed name and address. Never create a lead automatically. |
| Restricted | Respect the current role and contact preference. Hide privileged data. Allow permitted internal work without offering blocked outreach. |

**Pass when** an inbound message can lead to one assigned, dated follow-up in the existing queue. The selected message remains visible. Reopening the message shows that next action. [Zoho contextual actions](https://www.zoho.com/crm/help/email/salesinbox-quickstart-guide.html)

### E07 · Medium — Make mail easy to find and return to

**Reproduced.** Mail opened on All messages. Inbox, its unread count, Sent Items and Drafts were hidden in the folder menu. The only search covered CRM records. Switching from an open Sent Items message to Calendar and back reset Mail to All messages with no selection. Empty Drafts asked the user to select a nonexistent message.

- Put **Inbox**, **Sent**, **Drafts** and **Folders** above the list. Start on Inbox for a new session and remember the user’s last folder. Keep All messages available.
- Preserve folder, query, selection, page and scroll through Calendar, browser navigation and record visits. Scope state by account and user. Never store message bodies or private search strings in shareable URLs.
- Add **Search mail** with current folder or mailbox scope. Start with sender, recipient, subject, unread and attachments. Require provider-backed paging for mailbox-wide results. Label limited results **This page** until full search is supported.
- Put recent correspondence together by provider conversation ID where available. Keep an individual-message view and never group by subject alone. Show one short preview without quoted history. Use a concise accessible row name. Two accessibility labels in the test included over 240 characters.
- Use **No saved drafts** with **New email** for empty Drafts. Hide irrelevant paging and reader prompts when no items exist. Keep Delete away from frequent reply actions.

**Pass when** the selected Sent message survives a Calendar round-trip. Searching beyond the first page finds the expected result. Clearing a search restores the previous folder. [Outlook list patterns](https://support.microsoft.com/en-us/outlook/mail/change-how-the-message-list-is-displayed-in-outlook) · [Search scope](https://support.microsoft.com/en-us/outlook/training/search-and-filter-email)

### E08 · Medium — Explain Refresh, Sync history and the two clocks

- Label the refresh control **Refresh mail** and refresh folder counts as well as the list. Put **Sync CRM history** beside a last-successful-sync timestamp. Explain that it checks linked sent messages and matched replies. Do not imply that every email gets imported.
- Show mailbox connection and CRM sync as independent states. The local connection check reads a message ID. The local scheduler declares a five-minute interval. Display the last observed successful run, with **Never synced** or a failure state when appropriate.
- Show the shared mailbox identity and **Live Outlook** at the point of action. Put CRM simulation time in demo tools and identify the timezone on scheduled work. Avoid showing two competing dates throughout Mail.
- Announce synchronization, draft state, errors and search counts to assistive technology without stealing focus. [WCAG status messages](https://www.w3.org/WAI/WCAG22/Understanding/status-messages.html)

## Pass 3 — Useful additions after the core flow works

| Order | Addition | Reuse and boundary |
|---|---|---|
| 1 | CRM recipient suggestions | Use permitted lead and contact search. Show the address and possible job before linking. A manually typed address remains visibly mailbox-only until associated. |
| 2 | Remind me if no reply | After a linked send, let the rep select a deadline. Create one internal reminder only when no matching reply has arrived. If sync is stale, mark the result uncertain. Never send automated mail. |
| 3 | Sales filters | Add optional views for open deals, leads and contacts, and unlinked mail. Use existing stages and permissions. Keep them inside Outlook. |
| 4 | Templates and quote references | Reuse approved plain-text snippets for a quote, document request or payment follow-up. Preview resolved values and prevent sending unresolved placeholders. Never attach an identity document automatically. |
| 5 | Save attachment to client | Require a chosen client, category and optional job. Apply existing access and file validation. Add this only once the private upload path is verified. |

Zoho references for these additions include [recipient suggestions, templates and reminders](https://help.zoho.com/portal/en/kb/crm/salesinbox/emails/articles/compose-organize-and-configure-emails) and [SalesInbox views](https://help.zoho.com/portal/en/kb/crm/salesinbox/getting-started/articles/zoho-salesinbox-your-sales-focused-email-client). Start with the record list and panel. Defer mailbox-wide automation, tracking pixels, sentiment scoring and extra navigation.

## Engineering and verification

| Area | Existing implementation to inspect |
|---|---|
| Folder, reader, return state and sync | `resources/js/Pages/Outlook.jsx`, `resources/js/Components/OutlookMail.jsx` |
| Compose, review, draft and focus | `resources/js/Components/OutlookComposer.jsx`, `Common.jsx`, `CommunicationPreviews.jsx` |
| Linked events and visibility | `resources/js/Components/Timeline.jsx`, `app/Support/OutlookHistory.php`, `OutlookActions.php`, `OutlookGateway.php`, `routes/console.php` |
| Regression coverage | `tests/Feature/OutlookHistoryTest.php`, `OutlookTest.php`, `tests/Browser/outlook-mail.spec.js`, `outlook-calendar.spec.js` |

1. Test the current build with an isolated mailbox fake. Include two jobs for one contact, a duplicate address, an unknown sender, an opt-out, a changed email, a second user editing a shared draft, a timeout and a late reply.
2. Verify the two target flows as admin and employee. No extra mailbox permissions may be granted by a CRM link. Verify one event per authorized message, one follow-up per action and no data carried between customers or mailbox accounts.
3. Test wide desktop, laptop, 390 px, 320 px and 200% zoom. Collapse the details panel before squeezing the reader. At phone widths use list → message → CRM details and restore the previous selection on Back. Keep confirmation actions visible when the keyboard opens.
4. Verify keyboard-only operation, restored focus, accessible names and status announcements. Check interactive targets against the [WCAG 2.2 minimum and exceptions](https://www.w3.org/WAI/WCAG22/Understanding/target-size-minimum.html). Group related actions and separate destructive controls using [Fluent toolbar guidance](https://fluent2.microsoft.design/components/web/react/core/toolbar/usage).
5. Run the existing Outlook feature tests, frontend build and isolated browser suite. Use authorized test accounts for separate end-to-end verification. Report deployed observations, local test results and unavailable provider features separately.
