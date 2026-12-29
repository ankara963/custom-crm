# Leviosa Boost CRM | Four coding-agent assignments

Use these in the same application repository, one phase at a time. The folder numbers are the new build order. The 98 work items and 42 acceptance checks keep their original IDs for the existing tracker. No separate PDF or spreadsheet is required to run an assignment.

| Run | Give the agent | Original items | Stop when you can demonstrate |
| --- | --- | --- | --- |
| 1 | [Foundation and intake](phase-01/instruction.md) | 01–04 | Sam saves a broker referral, finds it again, reassigns it and preserves the original attribution. |
| 2 | [Activities, deals and quotes](phase-02/instruction.md) | 05–07 | Jo gets a callback and returning client Maya gets a new quote without a duplicate person. |
| 3 | [Billing, files and previews](phase-03/instruction.md) | 08–10 | A sale closes once, a payment updates a sample invoice and a completed job retains its balance. |
| 4 | [Reports, QA and owner demo](phase-04/instruction.md) | 11–14 | Every number matches its source records. A presenter can reset, rehearse and collect actual client decisions. |

## Start the first coding session

Unpack the folder at the root of your target application. Keep the four subfolders separate because each file is named `instruction.md`. If you use attachments, supply only the current phase's file along with access to the same project. Use this prompt.

> Read Leviosa-CRM-Phases/phase-01/instruction.md and implement Phase 1 in this repository. Inspect the project first. Work through the code, migrations, sample data and tests. Check your work against the listed acceptance IDs. Create the requested phase handoff and stop before Phase 2. Tell me how to run and demonstrate what you built.

For later sessions, change the phase number in the prompt. Keep the existing project, run the earlier tests and read the previous handoff in `docs/leviosa/`. If the app already has CRM features, keep the working pieces and implement only the gaps.

## How to use the first demo

The end of Phase 2 is a useful early review. Give the client the keyboard and ask him to find a callback, enter a repeat referral and provide a quote. Watch where he looks for Convert. If he normally stays in Leads, adjust the action placement before building more sales screens. The full rehearsal is in Phase 4.

Treat provider connections, real documents, production migration and the actual meeting as separate work. The plan uses Zoho's documented patterns and a fictional dataset. It does not assume access to the owner's configuration. The proposed conversion point, role split, currency, timezone and invoice policy are editable assumptions.

## If you prefer fewer sessions

- **Three sessions** — Run 1, then 2, then 3 and 4 together.
- **Two sessions** — Run 1 and 2 together, then 3 and 4 together.

When combining, explicitly tell the agent to run both named files sequentially. Keep each acceptance checkpoint. Stop at a material failing prerequisite and report it instead of silently building on broken behavior.
