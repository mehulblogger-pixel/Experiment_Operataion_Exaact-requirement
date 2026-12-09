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

## Extension (owner's question, 9 Dec 2026) — contract opening, vouchers, invoicing, follow-up

The owner asked how the four commercial steps would work with BOSS. Nothing below is decided or built;
it is the proposal put to the owner and the extra questions it raises.

**Proposed principle: one number, made once.** Whichever system makes the contract (BOSS) number, the
other only copies it. Every line exchanged carries that number and our own reference (job, voucher,
report IRN), so nothing is matched by name.

| Step | Proposed: done in EXAACT | Proposed: done in BOSS | Comes back to EXAACT |
|---|---|---|---|
| Contract opening | Quotation won + client PO → one-click contract request (ADR-004 fields) | Opens the contract / project number | The BOSS number, stamped on the contract, work orders and jobs |
| Vouchers | Claim on the phone, approved by manager → finance against the job | Pays the claim | Paid date and payment reference |
| Invoicing | Work done for billing (billable events: job, date, man-days, rate, PO, IRN) | Raises the invoice | Invoice number, date, amount |
| Follow-up | Ageing, Customer 360, client holds, payment reminders keep working | Records receipts | Paid / part-paid status |

Proposed connection: start with an exchange of files (works with any BOSS; reuses the Tally export's
"sent once, undo a batch" bookkeeping), and switch to automatic sending through the existing integration
queue only if BOSS has an API. A direct link into BOSS's database is not proposed.

### Extra open questions (do not guess)

| Q | Question | Why it matters |
|---|---|---|
| BOSS-7 | Which system makes the contract number — BOSS, or EXAACT (ADR-004 one-click) with BOSS accepting it? | Decides whether ADR-004's generator stays on for a BOSS company. |
| BOSS-8 | May a work order be allocated before the BOSS number exists? | If not, operations waits on accounts; if yes, the job is linked when the number arrives. |
| BOSS-9 | Are vouchers approved in EXAACT and only paid in BOSS, or approved again in BOSS? | Decides which approval steps stay on here. |
| BOSS-10 | Who chases payments, and from which system? Does BOSS send receipts back (daily, or as they happen)? | Without receipts coming back, ageing, client holds and payment reminders here go stale. |
| BOSS-11 | Which system is the master for the client record (name, GSTIN, billing addresses, credit terms)? | Decides the matching key and which side may edit it. |

## Impact

Nothing changes in the software until BOSS-1 and BOSS-2 are answered. When they are, a plan with an
"existing vs needed" table and examples goes to the owner for OK before any code.
