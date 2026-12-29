# Leviosa Boost CRM · Presenter runbook

**Local rehearsal only.** Use an isolated rehearsal database with the Outlook settings empty. Keep shared workspaces and real mailboxes out of the rehearsal. The [handoff](phase-04-handoff.md) records the engineering results. The owner has not completed or approved this walkthrough. Use only the fictional records below.

## Before the session

1. Open a terminal in the rehearsal copy of `custom-crm/app`. Verify the dedicated SQLite path and use `DEMO_NOW="2027-01-15 12:00:00"`. On a fresh checkout follow [First run](../../app/README.md#first-run) once. The demo uses SQLite, local accounts and a clock fixed at Friday, January 15, 2027, noon in New York.
2. Check `php artisan migrate:status --no-interaction`. All eight migrations should show **Ran**. If upgrading from Phase 3, the database is already ready. Run `npm run build` with the Vite dev server stopped. For invoice downloads, use the existing Node installation and Chrome, or install the Playwright browser once with `npx playwright install chromium`.
3. If the presenter has no local passwords yet, set them privately. Each command asks for a password and confirmation. Do not write them on the observation sheet or in the repository.

```sh
php artisan demo:password sam
php artisan demo:password alex
```

4. If the server is already running, use [Sign in](http://127.0.0.1:8031/login). Otherwise start it and leave the terminal open.

```sh
php artisan serve --host=127.0.0.1 --port=8031 --tries=1 --no-reload
```

5. Choose Alex (`alex@example.test`) to fill the email. Enter the local password. Open the account menu at top right, then **Setup → Reset demo data**. Type `RESET` and select **Reset demo**. **This discards both staff members’ rehearsal changes and personal views.** Never reset the shared workspace. A CRM reset cannot reverse any Outlook action. It preserves local passwords and the observation sheet. If the screen is unavailable, the equivalent command in a second terminal is

```sh
php artisan demo:reset --target=leviosa-demo
```

6. Reload all tabs. Home and Reports default to **All records**. Use `/?scope=walkthrough` for Home and `/reports?scope=walkthrough` for Reports in this script. Check **Four sample customers only**. In **Reports** choose **Sales by broker**, **Walkthrough**, **This month**, all services and sources. Verify the first row of the table below. The current demo date is visible in the sidebar. Use **Account → Sign out**, select Sam (`sam@example.test`) and enter Sam’s password. Start on Home. The sidebar is behind the menu button on narrow screens.
7. Copy the blank [observation sheet](decisions.md#owner-observations) outside the demo database. Ask the owner to think aloud. Record their first click before offering a hint. Mark a task assisted as soon as you guide them. Leave unobserved behavior blank.

The logo opens Home. Contacts and Brokers are under Leads. Use **Deals → All quotes** for proposal versions and **Calls → My tasks** for general tasks. Select the lead view or a saved view inside Leads. The Outlook link stays available to Alex. Leave it disconnected and use **Simulate email** on a record.

## Expected numbers

These are **January 1–15, 2027** results for **Walkthrough**. The last column is current workload in New lead, Pending, Closed, Completed order.

| Checkpoint | Won | Booked | Cash | Outstanding | Overdue | Completed in January | Getzy booked / cash | Current inquiries |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | --- | --- |
| After reset | 1 | $1,000 | $350 | $650 | $150 | 0 | $0 / $0 | 1 / 1 / 1 / 1 |
| Maya signs | 2 | $2,200 | $350 | $1,850 | $150 | 0 | $1,200 / $0 | 1 / 1 / 2 / 1 |
| Eli pays $150 and finishes | 2 | $2,200 | $500 | $1,700 | $0 | 1 | $1,200 / $0 | 1 / 1 / 1 / 2 |
| Jo rescheduled | 2 | $2,200 | $500 | $1,700 | $0 | 1 | $1,200 / $0 | 1 / 1 / 1 / 2 |

Maya’s older $300 Aharon sale belongs to December. Both of her inquiries remain visible. At the end there are four people, five inquiries and four converted deals. Rae is still unconverted. Eli owes $500 and Maya owes $1,200. Nothing is overdue on January 15. Selecting a linked number opens its supporting records. A historical invoice amount is shown at the selected cutoff. Opening the invoice itself shows today's ledger.

## Thirty minutes with the owner

Read the prompts only. The directions in the last column are presenter hints. Switch accounts yourself when needed. This script uses local actions only. Avoid **Compose in Outlook**. Staff confirm signatures and payments already received. No money is taken. Calls, replies, emails, documents and signatures are demonstrations.

| Time | Prompt | Presenter path and observation |
| --- | --- | --- |
| 0–3 | “Who do you need to call today?” | As Sam, choose **Today’s Calls**. Jo is due at 10 AM. Record the first click and any missing column. Leave the callback open. |
| 3–9 | “Getzy referred Maya again. Give her a $1,200 quote due January 22.” | **Create lead** or the plus icon. Enter Maya Torres and `maya@example.test`. **Link to Maya Torres**, **Broker referral**, **Getzy**, **Quick credit repair**, Save. Choose **Convert → Reuse Maya Torres → Convert lead**. Choose **Create quote**, $1,200, one payment due January 22. Save draft, **Mark quote given → Phone → Record quote given**. Confirm Pending and Getzy. Watch the point at which the owner expects conversion. |
| 9–13 | “Maya signed today but hasn’t paid. Update her record.” | On the new quote choose **Record signed agreement**. Leave January 15 at noon, enter reference *Maya demonstration* and confirm. **View invoice** shows $0 paid and $1,200 remaining. Ask what work starts at signature. Leave the December job alone. |
| 13–18 | “Eli paid the missing $150. What does he owe, and can you finish his job?” | **Invoices → Eli Reed**. Record payment of $150 on January 15 with reference *Eli demonstration*. Check $500 paid, $500 balance, $0 overdue. Download the sample PDF. Select **Complete work**, confirm completion and leave the optional callback off for this run. Ask who follows up on the remaining installments. |
| 18–22 | “Jo missed the call. Try again tomorrow. What if she declines?” | **Home → Today’s Calls → Simulated call → Start demo call → End**. Choose **No answer → Schedule callback**, Sam, January 16 at 10 AM. Save once. Verify one replacement under **Future**. Discuss a decline without changing Jo’s stage. **Calls → Cold calls → Newest first** shows Rae. Ask what staff expect to be transmitted. If helpful, show **Simulate email** on Jo with `jo@example.test`. Nothing is delivered. |
| 22–26 | “Show me Getzy’s January sales and the jobs behind the figure.” | Sign out, then sign in as Alex. Open **Reports → Sales by broker** and select **Walkthrough**. Click Getzy’s $1,200 under Booked. Maya is the only supporting job. Ask how the owner interprets $0 cash. Open the total cash to find three receipts, all for Eli. Check **Pipeline** against the four-card **Deals** board. |
| 26–30 | “Which three things would make you reopen Zoho tomorrow?” | Read back what you heard. Ask which decisions are accurate, what still needs evidence and who will answer each question. Record the answers and agreed follow-up dates only if supplied. Do not promise cost or delivery dates. |

## If a step fails

- **Sign-in or startup** — Use the local address above. Check `php artisan config:clear --no-interaction` and `php artisan migrate:status --no-interaction`. If migrations are pending on the designated demo, run `php artisan migrate --seed --no-interaction`. For missing compiled assets, run `npm ci` and `npm run build`. Reset a forgotten local password with the matching password command.
- **Wrong totals** — As Alex use **Clear filters** to reset to the current month, all sources, services and records. Reselect **Walkthrough** to compare the sample figures. Verify `DEMO_NOW="2027-01-15 12:00:00"` and `DEMO_TIMEZONE=America/New_York`. In **Pipeline** the period does not rewind current stages. **Stage entries** counts actual transitions during the period.
- **Interrupted save** — Reopen the same tab. Retry the pending action once with its original details. Check the job, invoice or callback history before starting a new command. After reset, use **Reload** and discard any stale form. A rejected payment does not require a new invoice.
- **Missing job or callback** — Find Maya by email in Contacts and select the Getzy job. Look up Eli by `SAMPLE-0002`. For Jo use `/calls?view=followups&staff=2&due=today` or change to **Future**. For Alex’s report open `/reports?view=broker&scope=walkthrough&range=month`.
- **Printing** — Retry the same download after checking Node and Chromium. A PDF failure does not reverse a receipt. Show the live invoice instead.
- **Cannot continue safely** — Stop the affected task, mark it blocked and record the role, route, build and exact symptom. Use the [captured screens](phase-04-handoff.md#sample-screens) only as a labeled illustration. Never call a screenshot a successful live result. Stop the session for incorrect totals, missing data, exposed restricted content or any unexpected delivery.
- **Afterwards** — Save the observation sheet before any reset. If you started the local server, use Control+C in its terminal to stop it. Keep the independent colleague check in [decisions.md](decisions.md#independent-runbook-check) open until a different person performs it.
