# Flow — BRANCH_MANAGER

Runs a single branch and owns its margin, people and delivery. Desk-first, laptop;
exec-board dashboard. Permissions: `access.php:443-444` (offices **OWN**, sbus ALL).
Its real approval surface is **contract openings** and **reports** — not quotes
(quote-approve is a Sales/Marketing permission, `access.php:459`).

```mermaid
flowchart TD
  A[Login → / dashboard<br/>exec board first + pending tasks] --> B{Pending task?}
  B -->|Contract endorsed by a manager| C[/contract-openings/]
  C --> D[Approve & open<br/>approver ≠ endorser]
  D --> E((Handoff: order floats to Operations))
  B -->|Reports to approve| F[/documents?mine=approve/]
  F --> G[Open report → Approve / Send back]
  B -->|People| H[/users own office · /hierarchy/]
  B -->|Run the branch| I[Dashboard figures<br/>revenue · utilisation · money desk]
```

**Landing:** `/` → `views/dashboard.php` exec order (`dashboard.php:391`): Business
overview (FY) → Sales pipeline → Money desk → Charts → Availability → Reports-awaiting-
approval → Quick → Pending scheduling. The "Your pending tasks" panel (`dashboard.php:389`)
is where its approval queues appear.

**Walkthrough:**
1. Land on the exec dashboard; read the pending-tasks panel.
2. **Approve a contract opening:** `/contract-openings` (`contracts.php:603`). After a manager has **endorsed** it, the Branch Manager **approves** it (`can_approve_contract_open()` true for BRANCH_MANAGER, `contracts.php:478-481`). Approval is blocked until endorsed and refuses the same person doing both (`contracts.php:663-670`).
3. **Approve/return reports:** "Reports awaiting your approval" (`dashboard.php:253`); with `idems.finalize` also "to issue" approved reports (`ops.php:6342`). `workforce.report.approve` covers report sign-off.
4. **People:** own-office logins `/users` (`users.manage.branch`, scope OWN), org chart `/hierarchy`.
5. **Run the branch:** the exec board shows revenue/YoY, utilisation, top clients and the money desk (`dashboard.php:328-382`).

**Decision points:**
- Contract opening: **endorse** vs **approve** vs **reject** (`contracts.php:643-687`); approve → `open_status='OPEN'` and floats the order (`contracts.php:660-677`).
- **The signatures are each company's own rule (owner, 13 Nov 2026).** What is described here is the standard rule. A company can change how many approvals a contract needs (two, one, none) and who gives each under **Admin → Approvals → Sales → Contract**. On the screen you are offered the one signature that is yours to give now, and you read — by name — who it is waiting for otherwise.
- **Your own branch only (owner, 29 Nov 2026).** You sign (first, middle or final) only the contracts of your own branch. A contract of another branch is signed by that branch's people or by someone with central / all-India rights (e.g. the Business Director); pressing a signature on it tells you so.
- Report: approve / send back; issue vs not (approver-may-not-issue, `idems.php:3521-3525`).
- Job-close manager override for a missing site check-in (`ops.php:5615-5628`).

**Handoff points (named):**
- **Manager (endorser) → Branch Manager:** an endorsed contract lands as "contracts to approve" on `/contract-openings` (`ops.php:6316`).
- **Branch Manager → Coordinator/Operations:** approving the opening flips the contract to OPEN and **floats the order to operations** (`crm_float_ops_packet`, `contracts.php:674-676`) — coordinators can now raise calls.
- **Inspector → Branch Manager:** submitted reports arrive in "reports to approve".

**Click-count — approve something:**
- **Contract opening:** pending-task card → `/contract-openings` (1) → **Approve** (1) = **2 clicks**.
- **Report:** pending-task card → `/documents?mine=approve` (1) → open report (1) → Approve (1) = **~3 clicks**.


## Cross-office money, and the jobs that lock themselves (ADR-005)

**What you see of a job another branch sold.** When your branch carries out work
for an order another branch holds, your revenue on it is the **inter-office
credit** — not the figure the client is billed. That is true on the work order,
on the job, in the registers and, since ADR-005, in **Reports**: the revenue
totals, the top-10 customers chart, the revenue-by-contract chart and the
business-unit split all read your branch's books, not the company's. Invoicing
and payment totals belong to the branch that raises the invoice.

Seniority does not change this. A branch manager sees their own branch's share,
the same as a coordinator. Only a master, or somebody whose scope is company-wide,
reads the company figure.

**Reopening a locked job.** A job locks itself two days after its inspection end
date. You can reopen it — you hold `workforce.report.approve`, which is what the
lock asks for — giving a reason and a number of days. A coordinator cannot: if the
person who missed the deadline can undo it, there is no deadline.

### Project costing — 14 Nov 2026

- **Settings are at the top** of a costing, four to a row: no scrolling to change Overhead, Negotiation or the default basis.
- **Each role has its own basis** — per man-month, per man-day or lump sum — so one costing can hold a man-month team and man-day specialists. The costing's basis is only the default for new roles.
- **An approved costing is reopened only by the highest-level approver** — or, when they are away, the person they delegated their approvals to, or someone above them. Nobody else: not a colleague at the same level, not the Master Admin, never the person who prepared it.
- **When a costing is sent back**, the preparer and everyone who had already approved it get an e-mail and a dashboard notice; after it is revised, every level approves it again.
- **Margin warning** — a role whose margin is more than 10 points above or below its target margin is flagged in amber at the top of the costing and in its row. You see it when you approve; it is a warning, never a block.
- **The costing number** reads `BRANCH/PC/year/month/number Rev 00` (e.g. `AHM/PC/2026-27/11/0007 Rev 00`), with the client and quotation beside it. When its quotation is revised, the costing's copy is the next revision (`Rev 01`, `Rev 02` …) and comes to you for approval again; the page links every earlier revision.

### Quotations (owner, 14 Nov 2026)

You approve; preparing and submitting is the sales team's. "Submit for approval" is no longer shown to
you on a draft — the page names who submits it. You sign when it is your turn (people who report to you
in the chain sign first; top management last).

### Assigned work and the costing tab (owner, 14 Nov 2026)

Enquiries and quotations assigned to people who report to you are yours to work on too; others you view.

### A submitted costing (owner, 14 Nov 2026)

You see every approval level at the top of the costing; you approve or send back — "Reopen as draft" is
only for the person who prepared it.

### Owner, 6 Dec 2026 — reopen a closed deputation; copy a quotation or a call

- **Reopen a closed deputation** (not the same as reopening a locked one, above): **Reopen** on the
  deputation page, with a reason, while it is not invoiced ("Cancel the invoice or raise a credit note
  first"). Never one you worked on as its engineer. History keeps the close and your reason.
- **Copy as a new quotation** (quotation page → Actions): a new number, Rev 00, a draft for the same or
  another client; its costing is copied as a new draft. It needs its own approval.
- **Copy this call** (call page): a new call filled from it; type the new dates.

### Owner, 11 Dec 2026 (V71) — client rejections on your Home
- **Needs attention → "Client rejections not sent back"** (red): reports a client rejected that the coordinator
  has not yet sent back to the inspector, for your own offices; opens Quality → Client acceptance (rejected).
  Shown only to people who may open that list (no new permission).
- The older tile under **Waiting on somebody** is renamed **"Client rejections not yet acknowledged"** — it
  counts rejections nobody has acknowledged on the Client acceptance list (the quality record), and stays after
  the send-back until someone acknowledges it. Two different jobs, two names.
- If you approved or issued the report yourself, you also get the 📬 line at the top of your Home.

### Owner, 11 Dec 2026 (V72) — Disruptions tiles and Trace show the one record
- **Operations → Disruptions & changes:** tapping a tile (Client cancelled, Engineer changes, Office cancelled,
  No-shows) opens "What happened, with reasons" showing only that kind, for the period picked. Each entry names
  the job (opens on its Plan & changes), its work order and client, for an engineer change "old → new
  engineer", who did it and the reason. "Show all" brings back every kind.
- **Where the flow is broken → Trace:** opens "The whole thread — <that record>": only that record's own line
  (its quotation, its work order, the job, its reports, invoices and money in — not every work order under the
  same rate quotation), the record marked "you traced this", an "Open <record>" button, and the missing step
  in red ("⚠ Missing — this is the broken handover"). Deals won and never ordered now trace the deal itself.

### Owner, 11 Dec 2026 (V73) — a nonconformity says its step and who does it
- Every place that mentions a nonconformity now says where it stands: "NCR-2026-0001 · step 1 of 4, with
  Kiran Shah (Quality Head)" — on Home (rejection line), the report page, Client acceptance and the
  nonconformity list. Once closed it reads "· closed".
- The nonconformity page has **How this nonconformity is closed**: 1 Contain → 2 Decide → 3 Corrective action
  (only if needed; always for a MAJOR one) → 4 Close. Steps 1, 2 and 4 are done by whoever holds "Close
  nonconformities" + Edit on Nonconformities (the Quality / Technical Head); anyone else sees "Waiting for
  <name>". If nobody holds those ticks, a red line says so and points to Who can do what.
- The client's rejection still raises the nonconformity automatically (owner's answer Q1a).
