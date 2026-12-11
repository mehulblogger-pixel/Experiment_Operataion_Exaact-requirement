# Flow — FINANCE

Accounts: registers contracts off won quotes, raises and issues GST invoices, records
receipts, and reconciles credit. Desk-first, laptop; money-first dashboard. Scope
**ALL offices / ALL SBUs**. Permissions: `access.php:462-463`. Has **no** ops
create/allocate/close, so it sees money tiles, not ops KPIs (`dashboard.php:60-99`).

```mermaid
flowchart TD
  A[Login → / dashboard<br/>money desk first] --> B{Task}
  B -->|Won quote, no contract| C[/quote?id=…#contract → Register/]
  C --> D((Handoff: order floats to Operations after opening))
  B -->|Job closed| E[/to-bill → tick jobs/]
  E --> F[/invoice-new → draft/]
  F --> G[/invoice?id=… → Issue/]
  G --> H[Ledger + ageing]
  B -->|Money received| I[/receipts → new → allocate/]
  B -->|Chase| J[/receivables ageing · /tally export/]
```

**Landing:** `/` → `views/dashboard.php` money-first order (`dashboard.php:394`): Money
desk (invoice pending / awaiting payment / overdue / credit not booked yet, `:156-163`) →
Charts → … The pending-tasks panel shows "contracts to register" (`ops.php:6306`).

**Walkthrough:** the five accounts screens are one tabbed **Billing workspace**
(`booksui.php:26-46`): To bill → Invoices → Money in → Ageing → Export.
1. Land on the Money desk.
2. **Register a contract** (sales→accounts handoff): from "won quotes without a contract number" → `/quote?id=…#contract` "Register" → POST `/quote-contract` (`crm.php:1828`, gated `crm.contract.register`). Registers the client + contract number and e-mails the ops packet. The handoff is now explicit on the quote: sales see a "✓ Won — handed to Accounts" wall (C1) and the accepted quote is locked to them; Finance is the "This is yours to do — register…" side of the same panel. **After registering**, the message says what happens next under the company's own rule (Admin → Approvals → Sales → Contract): "registered — it is waiting for approval. Waiting for the first signature — *names*…", or "registered and open" when the company asks for no approval. The quotation's top line reads "contract … is waiting for approval" until it opens.
   - **Direct wins (no quotation) — changed 13 Nov 2026:** Finance registers these on its own screen, **Contracts to register** (`/contracts-to-register`; dashboard task "won deals to register" or the "Register" button on the won-deals panel): one press gives the next number; "Enter it differently" takes the client's own number, dates and branch. Finance does not open the deal (it may not). A deal won *through a quotation* is not listed here — its contract is registered on the quotation. *(Before: the button opened the deal page, which the standard Finance login cannot open, and the handler refused Finance as well.)* Earlier text, kept for the code references: a deal Won *without* a quote is handed to Accounts from the opportunity ("Send to Accounts to register the contract"); it appears in the dashboard's **"won deals without a quote waiting for a contract"** queue, and the contract is registered by POST from `/opportunity?id=…` (POST `/opportunity-contract`, `opportunities.php`, gated `crm.contract.register`). This runs the **same** PENDING→endorse→approve→OPEN lifecycle; the contract links back to the deal, and calls are raised from the OPEN contract. So both quoted and direct wins reach Finance the same way.
   - **One click, and nothing re-typed (ADR-004):** the register panel generates the number (`BRANCH/C/FY/NNNNN`) and reads the value, dates, subject and billing branch off what is already recorded — the client's **purchase order** first (it is the document that commits the money), then the quotation, then the client record. Each figure is shown with the document it came from. No end date is invented: a quotation's validity is how long the *price* stood. Two unattached purchase orders on the client and **neither** is assumed — both are offered. The fields are still there, folded away, for the case where something genuinely differs.
   - **Duplicates (ADR-004):** the same number against a **different** party is refused; a number over 40 characters is refused (`invoice_lines.contract_number` is `VARCHAR(40)`); the same number against the **same** party reuses that contract and says so (rate-contract draw-down); a punctuation-or-case variant, or a different number covering the same dates, is **warned** about. The warning is answered by the server while the number is being typed (`/contract-no-check`), and one function — `contract_duplicate_check()` — serves all three registration paths.
   - **Correcting a wrong number (ADR-004):** `/contract-renumber` on the contract screen, same `crm.contract.register` right. It moves the number on the contract **and** on every record filed under it — quotations, work orders, jobs, invoices, invoice lines, billable events, cost allocations and the engagement key — in one transaction or none. The screen states what would move before the button is pressed. It refuses to become a merge: a number already in use is rejected rather than combined. `/contract-delete` sits beside it and still refuses once work or a purchase order is recorded under the contract — close it instead.
   - **Group companies (one rate quote → many contracts):** a rate quotation stays **one primary contract** by default, but Accounts can register **additional contracts for related group companies** under the same quote (POST `/quote-add-contract`, `crm.php` `crm_add_group_contract`), each a normal PENDING→endorse→approve→OPEN contract at the same rates, for a subsidiary billing on its own number. The eligible companies are the client's group tree (`partner_group_ids`); the primary `contract_id` is untouched, and each group contract points back via `partner_contracts.quotation_id`. Quotes are **not** mandatory per order — the invariant is *order → contract → rate-basis*.
3. **To bill:** `/to-bill` (`booksui.php:123-151`) pools closed, un-invoiced jobs by customer → contract/project, filterable by closed month.
4. **Raise & issue an invoice:** tick jobs → "Draft this project" carries the work onto the draft (`booksui.php:207-216`) → review lines on `/invoice?id=` → **Issue** (`/invoice-issue`, `ops_require($canIssue)`, `booksui.php:256-262`) — enters the ledger and ageing, taking the branch's next number.
   - **Inter-office credit books by itself (owner, 5 Dec 2026 — XC-05).** When the invoice carries a deputation another office carried out, **Issue** books the agreed credit to that office on the invoice date, and **Cancel** takes it back (`lib/ioc.php`). The invoice page shows it in an "Inter-office credit — internal, never printed for the client" panel: who gives, who receives, the agreed amount, what this invoice books (a draft says what issuing it will book). Finance does **not** tick "credit received" any more. Only a Master Admin can change a booked amount, with a reason. The Inter-office credit page shows each booking with its invoice number and, for people who see revenue, "Revenue by office — by invoice date".
5. **Receipts (money in):** `/receipts` → `/receipt-new` records a receipt (`booksui.php:303-318`) → `/receipt-allocate` spreads it across open invoices (`:320-331`).
6. **Ageing & export:** `/receivables` (`ops.php:2526`), credit reconciliation (`finance.reconcile`), Tally export `/tally` (`ops.php:2528`).

**Decision points:**
- Invoice rhythm off the same pool: per call / per month / per project (`booksui.php:125-150`).
- Issue vs cancel (`books_can_cancel`, `booksui.php:264`); credit note (`:339`).
- Refused lines (a deputation already on another invoice) are reported, not dropped (`booksui.php:217-224`).
- A same-office call bills from the **contract's branch** so it always has a numbering series (invoice office resolution `invoice_office_for`, `ops.php`).

- **Expense claims (Expenses Phase 1, owner 17 Nov 2026):** Finance sees a claim when it reaches the Finance level of its chain, in the offices it covers; it **approves at its level** (always last) or **sends back with a reason** — it never changes a line (V2). Anything unusual (a different distance, an amount above a limit, a "no bill" line over its daily limit) is listed in amber at the top. After APPROVED, **Mark paid** asks for the **advance** already paid to the person (E6); left blank, an advance already on an older voucher is kept. The amount paid (total − advance − office-incurred) is written to History.

**Handoff points (named):**
- **Operations → Finance:** a closed job (`closed_flag=1`) appears in **/to-bill** (`books_billable_jobs`, `booksui.php:123`).
- **Sales → Finance:** accepted quotes without a contract number surface as "contracts to register" (`ops.php:6306`).
- **Finance → Operations:** registering + opening the contract floats the order back for calls (see the Branch Manager flow).

**Reconciliation worklists (read-only — change no figure):**
- **Revenue reconciliation** — `/revenue-reconciliation` (`revrecon.php`, Money → Billing): where a job's legacy invoice figure (`jobs.invoice_amount`) matches neither the net nor gross books-ledger total. Gated to `can_see_salary` / `finance.reconcile` / master.
- **Cost reconciliation** — `/cost-reconciliation` (`costrecon.php`, Money → Costs & margins): where a job's legacy sub-contractor cost (`jobs.subcon_cost`) disagrees with what a committed month-end cost run put in the ledger (`cost_allocations` `SUBCON`). Same gate. CLI: `php tools/cost-reconciliation.php --list`.
- Both surface a live count on the system-status attention band. Driving each to **green** is the gate before any legacy reader is switched onto the ledger (a deliberate, separately-validated step — never part of the detector).

**Click-count — most common task:**
- **Issue an invoice:** `/to-bill` (1) → tick job(s) (1) → "Draft invoice" (1) → **Issue** (1) = **~4 clicks** for a single-job invoice.
- **Record a receipt:** `/receipts` (1) → New receipt (1) → fill + Save (1) → Allocate (1) = **~4 clicks**.

## Change, 19 Oct 2026 — the vendor register

On the owner's answer (Q-G), Finance opens **Directory → Vendor register** (also listed under **Operations → Vendors**), read only, to
see who it is paying. Finance does not edit vendors. See
`docs/02-permission-matrix.md` footnote 5ᵃ.

## Change, 19 Oct 2026 — the client register

On the owner's answer (Q-K), Finance also opens **Directory → Client register**,
read only, to look up the customer it is invoicing or chasing. Finance does not
add or edit clients.

### Billing milestones (owner, 12 Nov 2026)

A reached milestone appears under **Money → Billable events → Due to bill**, and as
"milestones ready to bill" on My Work. Tick it and raise the invoice as for any due unit. The
invoice carries the full milestone value and its GST. With retention, it shows "Less: retention …
payable when … is reached" and "Payable now". Receivables does not age or chase the retention
until that milestone is reached. Finance does not mark milestones reached. Finance may change an
open contract's schedule only by amendment (two signatures).

### Registering from a won quotation — one press (owner, 13 Nov 2026)

Open a won quotation (dashboard task or **Contracts to register**). The amber box at the top has
**✓ Register the contract — next number**: one press registers it and tells you who signs next.
When the client already has another contract, the box takes you to the panel instead, so you can
check before adding a second one. The playbook lower down no longer repeats a "Register contract"
button. You are not offered a link to the deal or the lead the quotation came from — Accounts may
not open the sales pipeline, so the reference is shown as plain text and Back goes to the quotation
register. Same right as before (`crm.contract.register`), same approval afterwards.

### Owner, 6 Dec 2026 — leave for a range, half day, contracts with GST

**Contracts to register** now ends with **Contracts whose value may include GST**: contracts saved before the
no-GST rule whose value (or one of whose client POs' values) equals the PO lines' totals WITH GST. Each row
shows the value now, the value before GST and why it is listed. **Open & correct** opens the contract; correct the
value with **Edit contract** — on an open contract that is an amendment with a reason and the usual signatures.
Nothing is changed by itself. "Your pending tasks" shows how many are waiting. Same right as before
(`crm.contract.register`).

### Owner, 10 Dec 2026 (V69) — Work done and Billed are two different numbers

- **Work done** is what profit is worked out on: the fee for the work done in the period. A job running across
  months has its fee **and its costs** split by its calendar days in each month (e.g. DEMO-J-103, 11 Dec 2026 –
  10 Jun 2027, ₹14,40,000: FY 2026-27 carries 111 of 182 days = ₹8,78,242). Jobs that ended before the
  "Split by days from" date (Office finance → percentages; 1 Apr 2026 unless changed) keep counting whole in
  the month they ended, so figures already reported do not move.
- **Billed (invoices)** counts only issued invoices (issued / part-paid / paid), by **invoice date**, before GST,
  less credit notes by their date. **Work done, not yet billed** is the work done up to the end of the period
  that has not been invoiced yet, job by job (an advance on one job never hides another).
- Shown on the Management dashboard, the Business Unit P&L and Profit by work order ("X of Y days in this
  period" on a split job); the director's Home tile reads **Work done (FY)**.

### Owner, 11 Dec 2026 (V70) — two tiles
- **Management dashboard:** **Work done, not yet billed** is its own tile (amount, jobs to invoice, "up to"
  date) — it was a small line under Billed. Same figure as on the BU P&L.
- **Inter-office credit:** an **Expected** tile — credit on work orders not allocated yet, naming them
  (e.g. ₹9,000 · DEMO-C-201). Running + Not booked yet + Booked + Expected now add up to the Total credit.
