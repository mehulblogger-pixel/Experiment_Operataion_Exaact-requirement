# ADR-006 — When a company keeps its books in BOSS, we send raw data; BOSS does the money

Status: **Decided in principle (owner, 7 Dec 2026). Not built.** Waiting for BOSS's data format.

## The owner's words

> "All commercial data is processed in their software only. Every raw data is sent and then it processes
> invoices, voucher payments and so on."

The company's own system is called **BOSS**. Its project numbers already live in this software
(`boss_numbers` per client; `jobs.boss_id`; profitability is already reported per BOSS number).

## Decisions (owner, 7 Dec 2026)

| # | Question | Answer |
|---|---|---|
| 1 | What raw data goes to BOSS? | **All four:** work done for billing; staff expense claims; attendance / timesheet; vendor / subcontractor costs. |
| 2 | Should BOSS's results come back (invoice number, paid / not paid)? | **Yes, if BOSS can send them.** |
| 3 | Our own invoicing and payment screens for such a company? | **Switched off for that company** (a company setting "Accounts are kept in BOSS"). Work and expenses are still recorded here and sent. Other companies keep our invoicing. |
| 4 | File or automatic? | **Not known yet** — the owner will ask the company's accountant / the BOSS vendor. |

## What already exists and will be reused (Reuse Gate)

- **BOSS numbers** on clients and jobs — every line sent carries its BOSS number.
- **Billable events** (`billable_events`) — every closed working day / man-day with job, rate and quantity:
  the raw "work done for billing".
- **Vouchers** (`vouchers`, `voucher_entries`) — each claim line with date, job, head, amount, receipt, and
  the approval trail (DRAFT → SUBMITTED → APPROVED → PAID).
- **Attendance and timesheet** — voucher days (site / office / leave), punch and site check-in records.
- **Vendor costs** — sub-contractor cost on jobs (committed cost ledger).
- **The integration queue** (`lib/webhookq.php`, `integration_outbox`) — dedupe, retries, recorded
  outcome; sending is OFF until a channel is wired. The MGH Books bridge (`lib/booksbridge.php`) already
  follows the same pattern, including status flowing back.
- **Feature switches** — to hide our invoicing / receipts / payment screens for that company.
- **The Tally export** — the same "sent once, undo a batch" bookkeeping is reused for a BOSS file.

## Open questions (must be answered before building — do not guess)

| Q | Question | Why it matters |
|---|---|---|
| BOSS-1 | Who makes BOSS (vendor / product name, version)? | There are several programs called "BOSS"; the format depends on which. |
| BOSS-2 | Which import format does BOSS accept — Excel / CSV layout, XML, or an API? A sample file for each of the four kinds of data. | Decides columns and names; nothing can be built correctly without it. |
| BOSS-3 | Does BOSS give back invoice number and paid status (file or API)? | Decision 2 depends on it. |
| BOSS-4 | When should each kind of data be sent — e.g. work done when the day is closed or when the report is approved; expenses when approved or when paid? | Decides which status triggers a line. |
| BOSS-5 | How does BOSS identify people, clients and vendors — employee code, GSTIN, its own codes? | Decides the matching keys (mapping table if codes differ). |
| BOSS-6 | Who may send / download the data? A new tick ("Send to accounting") would need the owner's approval. | Permission matrix rule: no new permission without asking. |

## Impact

Nothing changes in the software until BOSS-1 and BOSS-2 are answered. When they are, a plan with an
"existing vs needed" table and examples goes to the owner for OK before any code.
