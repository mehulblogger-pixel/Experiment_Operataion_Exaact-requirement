# Flow — OPERATION_MANAGER

Head of delivery for a branch/unit: owns getting calls scheduled, jobs allocated and
reports out. Desk-first. Scope **OWN/OWN**. Permissions: `access.php:448-450`.

```mermaid
flowchart TD
  A[Login → / dashboard] --> B[Operations home / pending tasks]
  B --> C[Raise call / allocate job<br/>like the Coordinator]
  C --> D((Handoff → Inspector /my-jobs))
  B --> E[Endorse contract opening<br/>can_endorse_contract_open]
  E --> F((Handoff → Branch Manager approves))
  B --> G[Finalise/issue reports · approve reports<br/>idems.finalize · workforce.report.approve]
```

- **Landing:** `/` dashboard (ops emphasis). Does the full coordinator operational flow (raise call, allocate, close — see `coordinator.md`) plus management actions.
- **Endorses** contract openings (`can_endorse_contract_open()`, `contracts.php:473-477`) → handoff to the Branch Manager to approve.
- **The signatures are each company's own rule (owner, 13 Nov 2026).** What is described here is the standard rule. A company can change how many approvals a contract needs (two, one, none) and who gives each under **Admin → Approvals → Sales → Contract**. On the screen you are offered the one signature that is yours to give now, and you read — by name — who it is waiting for otherwise.
- **Your own branch only (owner, 29 Nov 2026).** If your company names your role as a signer, you sign only the contracts of the offices in your scope; another branch's contract is signed by its own people or by someone with central / all-India rights.
- **Approves reports** (`workforce.report.approve`) and can **finalise/issue** (`idems.finalize`) — subject to approver≠issuer (`idems.php:4460`).
- Sees profitability (`data.profitability`) and revenue, **not** salary or credit.
- **Must never:** manage users/settings; see salary/credit figures.
- Most common task = same as coordinator (raise call ~4 clicks / allocate ~3 clicks).

### Owner, 6 Dec 2026 — reopen a closed deputation, copy a call, a group company's contract

- **Reopen a closed deputation.** On a closed deputation, **Reopen** (top of the page) → say why → **Reopen it**.
  It goes back into the open deputations and is closed again the normal way; History keeps the close and
  "Reopened by … because …". Not while it is invoiced: "Cancel the invoice or raise a credit note first".
  Never on a deputation you worked on yourself — another manager reopens it. (Unlock is different: it hands
  back a **locked** deputation that was never closed.)
- **Copy this call** on the call page opens a new call filled from it — type the new dates, save.
- A call on a **group company's own contract** is checked against that contract's end date and quantity
  when you allocate.

### SLA targets (V68, owner, 10 Dec 2026)

Every target has **✎ Edit** (the client and stage stay; only the days and the note change) and shows who
changed it last and when. Setting, changing (old → new) and removing a target are all written to History by
client name, so the target in force on any date can be traced. Who can open the screen is unchanged.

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
