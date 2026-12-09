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

### The owner's answers (9 Dec 2026)

| # | Answer | What it means here |
|---|---|---|
| BOSS-7 | **BOSS makes its own number.** It does not take one from us. | For a BOSS company, Accounts types BOSS's number into Contracts to register ("their number"); our BRANCH/C/FY generator is not used for them. |
| BOSS-8 | **Yes — work may start before the BOSS number exists, depending on the client relationship and urgency.** | Urgent work can run on a temporary number; when BOSS's number arrives it replaces the temporary one everywhere (the existing contract correction moves every linked record). Who decides "urgent", and whether a reason is recorded, is still open (BOSS-12). |
| BOSS-9 | **Vouchers live in a separate application, from preparation to approval, already linked to BOSS.** | Our voucher screens are switched off for that company. Open: whether per-job expense totals should come back from that application so profit per job stays complete (BOSS-13). |
| BOSS-10 | **Accountants share Excel sheets from BOSS for payment follow-up.** | Proposal: upload that same sheet here so ageing, Customer 360, client holds and payment reminders stay current — no extra work for Accounts. Needs a sample sheet. |
| BOSS-11 | **Client master can be both; today it is BOSS.** | BOSS stays the master for billing identity (name, GSTIN, billing addresses, credit terms); matching by GSTIN. |
| BOSS-6 | **Finance** sends the data to Accounts. | When built, the new "Send to accounting" tick is given to Finance; docs/02-permission-matrix.md is updated in the same commit. |

Still open before building the BOSS file: BOSS-1 (product and version), BOSS-2 (import format / sample
files), BOSS-3 (whether invoice numbers come back, and how), BOSS-5 (codes).

| Q | Question | Why it matters |
|---|---|---|
| BOSS-12 | Who may start work before the BOSS number arrives, and must a reason be recorded? | Decides whether a temporary number needs a manager's OK, and how it is listed until replaced. |
| BOSS-13 | Name of the voucher application, and can it export approved / paid claims per job (Excel)? | Without it, profit per job here shows engineer time but not expenses for that company. |

### Built — 2026.11.60 (owner, 9 Dec 2026: "Ok please proceed but don't complicate the things")

Two small pieces, both reusing what exists (no new permission, no new status, no new table):

1. **Settings question "Who gives a new contract its number?"** (Admin → Approvals, also Set up Sales → "Opening a contract"; setting
   `contract_numbers_from`: `here` = default, unchanged; `accounts` = "Our accounts system gives it").
   Who may change it: the same people who may change the contract approval rule (`contract_rule_editable()`:
   `settings.manage` or master). When set to `accounts`, every registration path — the quotation's amber box and
   one-click panel, Contracts to register (deal), the client's Contract numbers tab / new-contract pop-up, and a
   group-company contract — refuses a blank number with "Type the contract number your accounts system gave",
   and the "Generate automatically" tick is not shown. Example: Finance types `BOSS/2026/0042`; it is registered
   exactly as typed and goes through the same signatures as before.
2. **Accounts' reminder list** on Contracts to register: "Work already started without a contract number" —
   every OPEN work order (inside the person's branch / business-unit scope) whose contract is not in the register:
   no number and no quotation behind it, or a number the coordinator typed that was never registered. Columns:
   work order, client, started, days waiting, coordinator, number typed, and "Register the contract" (the existing
   new-contract form for that client). The row leaves the list by itself once the contract is registered and the
   number is on the work order (the coordinator uses the existing "link the work order" step). A list only: it
   is behind the screen's existing door (`crm.contract.register` or master); the work-order link is drawn only
   for someone who may open it (`links_only_open()`).

Not built (kept simple, as asked): approval or reason for starting early (BOSS-12 stays open — today the
coordinator's existing "Save anyway" for an unregistered number is the only step).

## Impact

Apart from the two pieces above, nothing changes in the software until BOSS-1 and BOSS-2 are answered. When they are, a plan with an
"existing vs needed" table and examples goes to the owner for OK before any code.

## Owner's decision, 9 Dec 2026 — no code tied to BOSS for now

"Don't hardcoded code to boss now." EXAACT stays neutral about the accounts program:

- Screens and messages say "your accounts system", never a program's name. (The one exception is the help
  line under "Who gives a new contract its number?", which gives BOSS only as an example; the owner may ask
  for it to be removed.)
- No BOSS export (expense claims, work done, attendance, vendor costs) is built now. When a customer needs a
  file for its accounts program, the layout is taken from that customer's sample import file and kept as a
  setting, not written into the code for one program. BOSS-1 to BOSS-5 and BOSS-12, BOSS-13 stay open until then.

Also decided the same day (enterprise assessment): AWS hosting is the customer's scope. The customer's AWS
team builds, runs and pays for it; EXAACT supplies a package that runs on it, an install guide, a health
check and support.
