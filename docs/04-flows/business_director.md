# Flow — BUSINESS_DIRECTOR

The top executive: reads the whole business across every branch and unit but does not
run the desks. Desk-first. Scope **ALL/ALL**. Permissions: `access.php:439-440`
(all dashboards + all `data.*` figures + `org.hierarchy.view` + `idems.audit.view`).

```mermaid
flowchart TD
  A[Login → / dashboard<br/>exec board first] --> B[Company-wide figures<br/>revenue · YoY · utilisation · margin]
  B --> C[View every module read-only]
  B --> D[Endorse contract openings<br/>can_endorse_contract_open]
  B --> E[Org hierarchy · compliance audit log]
```

- **Landing:** `/` exec dashboard (`dashboard.php:391`).
- **Can:** view **every** module (except identity, stripped at `access.php:366-369`); read all money figures; view the compliance audit log; endorse contract openings (`contracts.php:473-477`).
- **The signatures are each company's own rule (owner, 13 Nov 2026).** What is described here is the standard rule. A company can change how many approvals a contract needs (two, one, none) and who gives each under **Admin → Approvals → Sales → Contract**. On the screen you are offered the one signature that is yours to give now, and you read — by name — who it is waiting for otherwise.
- **Any branch (owner, 29 Nov 2026).** With central / all-India rights you may sign the contracts of every branch; people whose role covers only their own branch sign only that branch's contracts.
- **Cannot (by default):** edit operational records, manage users, change **system settings** (no `settings.manage` — the settings tile is hidden, `areas.php:213`), or see identity documents.
- **Handoffs:** primarily a reader; endorsing a contract hands off to the Branch Manager.
- Most common task = read dashboards (0-click landing) and drill into figures.

### Approving a project costing — the trail (owner, 13 Nov 2026)

On a costing waiting for you, the band at the top says what it waits for, by name. The Approval box
shows who prepared it, who submitted it and each level with who signed and when; your signature (with
its reference, if you type one) and any send-back with its reason are recorded there and in "History
of this costing". "Create quotation" is not offered after your signature unless every level has
signed — with "all levels at the same time" the others still sign. Nothing about who approves changed.

### Project costing — 14 Nov 2026

- **Settings are at the top** of a costing, four to a row: no scrolling to change Overhead, Negotiation or the default basis.
- **Each role has its own basis** — per man-month, per man-day or lump sum — so one costing can hold a man-month team and man-day specialists. The costing's basis is only the default for new roles.
- **An approved costing is reopened only by the highest-level approver** — or, when they are away, the person they delegated their approvals to, or someone above them. Nobody else: not a colleague at the same level, not the Master Admin, never the person who prepared it.
- **When a costing is sent back**, the preparer and everyone who had already approved it get an e-mail and a dashboard notice; after it is revised, every level approves it again.
- **Margin warning** — a role whose margin is more than 10 points above or below its target margin is flagged in amber at the top of the costing and in its row. You see it when you approve; it is a warning, never a block.
- **The costing number** reads `BRANCH/PC/year/month/number Rev 00` (e.g. `AHM/PC/2026-27/11/0007 Rev 00`), with the client and quotation beside it. When its quotation is revised, the costing's copy is the next revision (`Rev 01`, `Rev 02` …) and comes to you for approval again; the page links every earlier revision.

### You approve last (owner, 14 Nov 2026)

"The business director in any case shall approve the quote at last only after approval of all the
other reporting directly or indirectly to him." Your level opens — and you are e-mailed — only once
every other level has signed, wherever your level sits in the setup, for quotations and project costings
alike. If one of them takes their approval back, yours is reset with it.

### A submitted costing (owner, 14 Nov 2026)

The list at the top shows every level and where it stands; yours is marked "signs last". Approvers do not
have "Reopen as draft" on a costing waiting for approval — send it back with a reason instead.

### Money screens (V68, owner, 10 Dec 2026)

Costs & margins lists, in this order: **Profit by work order** (one line per job, one financial year),
**Business Unit profit & loss** (is the branch ahead?), then the **Contract number register** (each contract's
whole life). Same ticks as before — nothing was taken from anyone.

- The BU P&L opens on the **financial year to date** when the chosen month has not been calculated on the
  month-end run yet (otherwise it would show revenue with ₹0 cost — a false 100%). "Show" also offers
  **One month, Financial year, Financial year to date, All periods**.
- The register shows a **Work value** tile (what profit is worked out on, billed or not) and names any work
  on its numbers dated outside this financial year — which is why its total can be above Profit by work order.

- **V69 (owner, 10 Dec 2026):** "Revenue billed" on the BU P&L was really work value — it now reads **Work
  done**, beside **Billed (invoices)** (by invoice date) and **Work done, not yet billed**. A long posting is
  split by days per month (see docs/04-flows/finance.md). Home's tile is **Work done (FY)**.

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
