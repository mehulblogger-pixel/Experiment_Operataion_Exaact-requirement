# Flow — COORDINATOR

The operational engine of a branch: takes a live contract from Accounts, raises
inspection calls against it, allocates and schedules inspectors, and closes jobs.
Desk-first, laptop; scheduling-first dashboard (`dashboard.php:66,395`).
Permissions: `access.php:453-455`.

```mermaid
flowchart TD
  A[Login → / dashboard<br/>scheduling-first] --> B{Work to start?}
  B -->|New call needed| C[/raise-call/]
  C --> D["Pick client → contract list<br/>only OPEN contracts shown"]
  D --> E["/call-new?contract_id=…<br/>prefilled from contract + quote"]
  E --> F[Save → Call created]
  B -->|Call ready to schedule| G[Pending scheduling card → Allocate]
  F --> G
  G --> H["/job-new?call=…<br/>pick inspector, dates auto"]
  H --> I[Save → Job with inspector_id]
  I --> J((Handoff: appears in Inspector's /my-jobs))
  B -->|Chase / reschedule| K[/schedule board/]
```

**Landing:** `/` → `views/dashboard.php`, scheduling-first order (`dashboard.php:395`):
Quick-actions → Pending scheduling → Availability → Reports-awaiting-approval → Money →
Charts. Both work-starters live on this first screen.

**Walkthrough (plain English):**
1. Land on the dashboard; the "Pending scheduling" cards and a "Raise call" quick action are right there (`dashboard.php:201,222`).
2. **Raise a call:** open `/raise-call` → pick the client (the dropdown auto-submits and lists that client's **OPEN** contracts only, `raise_call.php:11`, `ops.php:3573`) → press "Raise call ▶" on the contract row → `/call-new?contract_id=…` (`raise_call.php:60`).
3. The call form arrives **prefilled** from the contract and its originating quote — client, contract #, business unit, activity, managing office, nominated coordinator (`ops.php:3727-3758`) — and inherits the previous call's format on the same contract (`ops.php:3772-3783`). Save.
4. **Allocate a job:** from a "Pending scheduling" card press **Allocate** → `/job-new?call=…` (`ops.php:5162`) → name the inspector (or subcontractor), dates resolve from the engagement type (`ops.php:5246`). Save → the job now carries `inspector_id`.
5. Optionally manage the day-by-day plan on the **schedule board** (`/schedule`).

**Decision points:**
- Raise from a contract vs a **direct call with no contract** (`raise_call.php:30,65`).
- A call under a registered contract can be raised **only once that contract is OPEN** — a PENDING one is blocked (`ops.php:3792-3801`).
- Client **HOLD/BLOCK**: BLOCKED stops a non-manager, HOLD warns (`ops.php:3803-3815`).
- **Cross-office** call → the inter-office credit (₹) must be entered before save (`ops.php:3822-3834`).
- A **contracting-office** coordinator cannot allocate — only the **executing** office does (`call_can_allocate`, `ops.php:5183-5190`).
- **Only the raising (contracting) office edits a call** (owner, 29 Nov 2026 — `call_edit_scope_allows()`); the executing office opens, allocates and runs it. The contracting office box offers only your own offices; another branch does the work through the executing office.
- **Contract number (29 Nov 2026):** another client's number is refused; a number not in the register saves only after "Save anyway" and stays flagged on the call; the client's status / hold shows the moment the client is picked.

**When the contracting and the executing office are the same (owner's question, 29 Nov 2026):**
the coordinator of that one office raises the call, leaves "Executing office" as "the same office",
and allocates it from the call page (+ Allocate deputation) — nothing is forwarded and no credit
passes between offices; the client value is the call's rate × man-days. When they differ, the
contracting office raises the call, it is forwarded to the executing office, and only the
executing office's coordinators allocate (`call_can_allocate()`); they see the credit proposed
and may counter it.

**Quantity and credit — each price in its own unit (owner, 3 Dec 2026, CR-02; answers 1 B and 2 B):**
- The quantity follows the unit of the **client price**, never the shape of the engagement:
  a 3-month posting on a **man-day** price = its working days (e.g. 78 → 10,500 × 78 = 8,19,000);
  on a **man-month** price = the claimable man-months (3 → 55,000 × 3 = 1,65,000). A single day on a
  man-month price = 1 ÷ the days of a man-month in force (call, else client, else Settings — e.g.
  1/26). Lump sum / per document / other = 1. The quantity can be typed over; changing the basis or
  the shape puts it back to what the dates give.
- The **credit** is counted in its own unit: per man-day × the man-days, per man-month × the
  man-months ("Credit per man-month" box). Switching man-day ⇄ man-month clears the credit to be
  entered again. The worked-out total **may be typed over with a reason** ("Why is the credit
  different?") — kept on the call / deputation and in History (`CREDIT_TYPED_OVER`). Same rules on the
  deputation screen and in both saves (`sched_billing_units()`, `credit_work_out()`).
- **Agreeing the credit (owner, 3 Dec 2026, CR-03):** the contracting office proposes the credit
  on the call; the executing office **agrees or counters**; then the contracting office agrees or
  counters back, and so on — only the office whose turn it is sees the buttons (call page →
  Money). Once **agreed** it is locked on the call and on every deputation: the rate stays, the
  total follows the real days. Only a Master Admin can reopen it, with a reason. The office whose
  turn it is sees it in "Today's priorities" / "Your pending tasks".
- **Inter-office credit page** (`/inter-office-credit`, Operations menu): "Credit you will
  receive" and "Credit you must give" per office — Running · Completed · Booked · Not booked yet;
  tap an amount for its calls (call, deputation, client, vendor / site, dates, days, agreed credit,
  booked · invoice). **Nobody ticks "Credit received" any more (owner, 5 Dec 2026):** the credit is
  booked by itself, on the invoice date, the moment the invoice is issued, and taken back if the
  invoice is cancelled. Each call and deputation carries one clickable trail —
  **Closed → Invoiced → Credit → Paid** — so the office that raised a call sees what is still to
  be billed without opening the other office's deputation.
- **Inter-office credit dashboard (owner, 4 Dec 2026)** — Operations → Work → Inter-office credit
  (Finance: Money home). A period (this month · last month · this financial year, the default ·
  custom) and five cards — To receive · To give · Running · Not booked yet · Not agreed yet
  (whole company for someone who sees every office: Total · Running · Not booked yet · Booked · Not
  agreed). Each credit is shared over its inspection dates, so a deputation running into the next
  month counts in both (answer 1 A). Calls with a credit and no deputation yet show as
  **Expected** (answer 2 A). Month bars and a by-office table (we receive · we give · net). Tapping
  any card, month or amount opens the **full list, one row per inspection** (or per call) with
  status / search filters and **Download Excel** (with the engineer and the invoice number,
  answer 3 A). The every-pair table and "Waiting for your answer" stay below. Read-only.
- **Resource screens and billing (owner, 5 Dec 2026, second message).** Availability, Capacity,
  Weekly bookings and the Board show **field engineers of your own office only**; the tick "Also show
  office staff who can be deputed" adds coordinators and back-office people who can be sent. You
  see and depute another office's engineers only if the admin has given you the right "other
  offices' engineers" (off for everyone until the admin ticks it; owner, 5 Dec 2026) — and even
  then every resource screen opens on your own office first. The day
  picker on Availability is named "Day". Billing: a closed deputation that **another office carried
  out for one of your calls** is now on your Billing snapshot, Invoice tracker and "To bill" (marked
  "executed by … · invoiced by …", with how long it has been closed), and counted under "closed
  deputations to invoice" in Your pending tasks.
- **Sheet 10 results (owner, 5 Dec 2026).** The Home boxes open exactly what they count:
  **Open inspection calls** → Call register showing open calls only (`/calls?f=open`);
  **Deputations closed this month** (was "Completed this month") → the deputations closed this
  calendar month (`/jobs?f=closed_month`). On a phone the bottom bar (Home · Call register ·
  Deputations · Schedule · My work) is on every screen, Billing and Money included. Every page has
  **← Back** (the screen you came from) and **⌂ Home** in place of the breadcrumb, a **↑** button once
  you scroll down, and a wide list keeps its sideways scrollbar at the bottom of the window. A closed
  deputation not yet invoiced shows its last circle red, **Invoice pending** (a draft invoice still
  counts as pending), then green **Invoiced**. On a report, "Reviewed by" / "Approved by" list only
  people of the deputation's executing office.
- **Call register (owner, 4 Dec 2026 — picture 2m223KMK v2).** Operations home → **Call register**
  button (also Work ▾ → Call register, the Operations tile and the phone bar). Each call has one
  colour, worked out from what is already recorded — **Waiting – contracting office** (nobody on it,
  not forwarded) · **Waiting – executing office** (forwarded, nobody on it) · **Scheduled** (first
  inspection date ahead) · **Running** · **To close** (a deputation's last date passed, not closed) ·
  **Report sign-off** (every deputation closed, a report not signed off) · **Closed** (closed and
  signed off, or no report needed) · **On hold / cancelled**. "Overdue" stays its own chip and a red
  "N days late" tag on the row, never a colour. Each colour chip counts every call under the search
  (not only the page) and filters the list. Main columns: call (client no. / PO, required by) ·
  client → vendor · engineer · **Waiting with** (office · days, with the next step worked out:
  allocate or forward / allocate engineer / close deputation / sign off report — nobody types it) ·
  **Scheduled** (from → to, N days, "day k of N" while running) · **Completed on** (the day the last
  deputation was closed) · Stage. Everything else stays under Columns (the old status is "Lifecycle
  status"). **Show 10 / 20 … 100 calls** a page, remembered per person; **Excel** downloads every row
  under the chosen colour and search. On a phone the chips sit in a two-column grid (no sideways
  scrolling) and each card shows the colour top-right. The resource tab that was called "Register"
  is now **Weekly bookings** (demand / booked / free by week) so the two are not confused. Read-only:
  no permission or status is added; the register's own gate and branch scope are unchanged.
- **At invoicing** the invoicing list and the deputation's Money tab show the invoice value, the
  credit to the executing office and (for people who see revenue) the revenue left.
- **Owner, 7 Dec 2026 — My site work.** Anyone whose login is linked to a team record that can be sent
  to site (field, or back office who can be deputed — any role: a Manager, a Coordinator…) gets a
  "My site work" group in the left menu (My jobs, My vouchers / Expenses, My reports if they may see
  reports) and, when they have an assignment from today on, a "Your site work" card on Home. Their own
  menu and Home stay as they are; site check-in already appears for them on the day.
- **Owner, 7 Dec 2026 — extra engineer.** When your office does the work and needs an extra engineer,
  press **Ask for an extra engineer**, pick the person, the dates and why. The contracting office sees
  the name and presses Agree — the person is added and e-mailed the call details; nothing more to do.
  Registers: a **Business unit** filter (if you see more than one); the job register shows each job's
  call number. Availability: **Several days** opens right under the person.
- **Owner, 7 Dec 2026 — "open" means one thing.** Your Home box "Open inspection calls" and the register's new
  **Open** chip always show the same number: every call not Closed or Cancelled (report sign-off and on hold
  count as open), including a call your office took and sent to another office to carry out. Tap the box
  and the register opens on Open; from the menu it still opens on All.
- **Owner, 6 Dec 2026 — test results.** Only you (Coordinator) or your Assistant Manager — and the Master Admin,
  or someone the Master Admin gave the right to — use **Put on hold / ▶ Resume / ✕ Cancel**, now real buttons on
  the call page; the deputation page shows "This inspection call is on hold" with Resume. The "Seen" card goes
  to the engineer and the executing office's Coordinators (Operation / Branch Manager only if Settings says so).
  The call register: separate **On hold** and **Cancelled** chips, and — if you see more than one office —
  Office, Month and From–To filters; the line "You are seeing: …" says whose calls are listed and which filters
  are on (Clear filters). Inviting a client contact to the portal now e-mails them the link.
- **Cancel · Hold · Resume (owner, 6 Dec 2026).** The call page (Overview) has **Put on hold**, **Resume**
  and **Cancel inspection call** — reason and who asked, every time; there is no Delete. Cancel takes the
  allocated deputations with it; if a day was already worked it is refused (use Change dates → End early). On
  hold, nothing new is allocated. Everyone on the call — the engineer, the executing office's coordinators and
  whoever allocated it — gets a red card on Home and an e-mail and presses **Seen**; the call page lists who was
  told and when each saw it. Cancelled late (on the day, or after the cut-off the evening before, or once the
  engineer is on site): choose "Bill the client one visit as the contract allows" (Finance adds the charge) or
  "No charge" with a reason.
- **Combined visit — several calls at one vendor in one trip (owner, 5–6 Dec 2026).** When you
  allocate a call, the form shows **"Other calls at this vendor"**: tick the ones on the same day
  (same client or another client) and Save. The next ticked call opens by itself with the same
  engineer already chosen ("call 2 of 3") — check it and Save, or skip it. The deputations then carry
  one visit number (e.g. V-0001), shown as 🔗 on the Call register, the call and the deputation.
  Calls already allocated apart to the same engineer, vendor site and day can be tied with **Link as
  one visit** on the deputation. The engineer punches in and out **once** for the whole visit. The
  journey is **claimed once**, on the call marked "Travel claimed here" — the first call unless you
  choose another with **Claim travel here**. If that call is cancelled or taken out: one call left →
  the travel moves to it by itself; several left → "Your pending tasks" asks you to pick. **Take
  out** removes one call from the visit; it keeps its engineer, dates and report. Each client is
  billed as sold and each call has its own report. If you later change the engineer or the day of
  one call so that it no longer matches the others, that call leaves the visit by itself (its
  History says why) — link it again once it matches.
- **Change dates (owner, 5 Dec 2026).** The card has one **Change dates** button; its drop-down
  holds Extend · Suspend · Resume · End early. *Suspend*: a day is not possible → "do it later"
  (pre-selected; the number of days stays, e.g. 8 · 9 · 10 Dec → 8 · 10 · 11 Dec) or "drop it"; or
  *on hold* when the client will give the new date — the remaining days wait as "N days to re-date",
  the engineer is free, and the card, the Call register and the call page show "On hold" with **Set
  the new dates**. *Resume* gives every waiting day back from the new date. Each box shows
  "now → after" before you save. Do not cancel a call and raise a new one for a change of dates.
  Changes the other office already made on a deputation you share are listed on Home ("done by the
  other office") until you open the deputation. The Call register says how long a call is ("3 days ·
  8–10 Dec") and, apart from it, how long it has waited ("Engineer not allocated · waiting 1 day").
- **Changing a running deputation (owner, 4 Dec 2026) — the "Plan & changes" card** on the
  deputation page (the contracting office finds it on the call page, under the deputations):
  a day-by-day strip coloured by engineer, the working days, the credit, and five buttons:
  - **Change engineer** (executing office) — from / to, who takes over, why (sick, emergency,
    leave, client request, other). Works for any length, man-month postings included. The new
    engineer is checked for every day; the first one shows free on those days. Days, credit and
    the client's bill do not change. A past day needs a "why entered late".
  - **Add an engineer** — in addition to the present one, so the client is charged: only on the
    contracting office's instruction ("Ahmedabad instructs, Mumbai picks the person"). Mumbai may
    ask first; nothing is added until Ahmedabad agrees. Ahmedabad may untick "Charge the client"
    with a reason; Mumbai is credited for his days either way. He gets a linked deputation of his own.
  - **Extend** — by N working days or to a date; Sundays / holidays stepped over; uses the agreed
    rate; beyond the days sold needs a reason; beyond the contract's validity is refused.
  - **Suspend / Resume** — the engineer is free during the suspension and those days are not
    credited; the end date stays (extend to add days back).
  - **End early** — last working day, what happened (terminated / completed early / demobilised)
    and why; credit = rate × days worked; the engineer is free from the next day. Works without
    the Money module.
  Extend / Suspend / End early are done by the **contracting office**; the executing office sees
  "Ask to …" buttons and the answer on the card. Requests wait on the other office's Home.
  Assignment lifecycle, Readiness & confirmation and the Communication log are unchanged, under
  **More**; the lifecycle's Reassign now points to Change engineer.
- **Shifts and special-day rates (owner, 4 Dec 2026).** Allocating: three buttons beside the
  hours — Full day (already chosen) · Day · 🌙 Night. The same engineer is never put on the day
  and the night shift of one date, nor on a day shift the morning after a night; the screen says
  why. A day engineer and a night engineer on one job = the deputation on Day and one extra
  engineer on Night (still only on the contracting office's instruction). The call and the
  quotation each carry one folded line — "Special days: night 1.5× · Sunday 1.5× · holiday 2.0×
  (from the quotation) — Change"; open it only to change a figure (a figure different from the
  quotation turns yellow and shows both). Settings → Display & terms holds the starting values
  (1.0 until changed). The Plan & changes card shows the shift and, when a day is special, a
  small table of days × kind × client value / credit.
- **Sundays & holidays in a run (owner, 4 Dec 2026).** Under the dates, "Sundays & holidays in
  this run" lists every Sunday / public holiday inside the run with a tick box: tick any day the
  engineer will work anyway (the end date moves back, and the Sunday / holiday rate applies);
  untick it to step over it again. A ticked day stays listed and ticked through every change on
  the screen, is saved exactly as shown, and is still ticked when the record is opened again.
  (Before this fix a ticked day vanished from the list, could not be unticked, and was dropped
  by the next change or the Save.) On a cross-office deputation the length — and so these
  ticks — still changes only through the Plan & changes card.

**Several calls in one day (owner, 29 Nov 2026):** on allocation, "Hours on site each day" and
"Counted as" (full / half man-day). One engineer may take up to 3 calls a day whose hours add up
to at most 8 (both Settings → Financial & norms). Blank hours = the whole day. A call worth ₹0
is not allocated until its unit rate is typed.

**Vendor (owner, 29 Nov 2026):** taken from the quotation when it names one; otherwise picked
(other offices' vendors are listed by name with the office they sit near) or added with
"+ Add new", stating its nearest executing office — which then fills the call's executing office.

**Handoff points (named):**
- **Coordinator → Inspector:** the moment a job is allocated with an `inspector_id`, it appears in that inspector's **My Jobs** (`/my-jobs`, `ops.php:5917`) and their dashboard KPIs.
- **Upstream (Finance/Branch Manager → Coordinator):** the coordinator can only raise a call after Accounts registered the contract and the Branch Manager opened it; "won quotes without a contract number" shows on the exec/coordinator dashboard (`dashboard.php:290-315`).

**What the work-order form already knows (ADR-004):** a work order raised from a
contract opens with the contract's **purchase order**, the line still open on it,
and the **rate the client actually agreed** — so the commercials are read off the
order rather than typed from memory. Only what is unambiguous is filled: one order
on the contract, one line with balance left. Two of either and nothing is assumed,
because a guess there becomes a wrong rate on a real invoice; a fully consumed line
is never offered. The form says which order it read from.

The reverse holds too: a work order with **no** contract or purchase order on it
shows a "link this to what it was sold under" panel offering that client's open
contracts and active orders in a click — and linking the order also joins it to the
contract, so the *next* work order fills itself in. Only **open** contracts with
time and quantity left are offered (the scheduling gate would refuse the rest).
Both directions close once anything on the work order has been **invoiced**: the
invoice carries its own copy of the number, and the remedy for a wrong one is a
credit note, not a re-link. `ops.call.create` throughout — the same right that
raises a work order — enforced at the write, not only hidden from the screen.

**Another office's client (ADR-005):** a coordinator can see WHO another branch's
client is — that is how you know who you are dealing with when the work is shared
— but not their contact people, their site addresses, their commercial terms,
their contracts or their purchase orders, and nothing on the record can be
changed. The screen says whose client it is and which office to ask. The work
orders listed on it are only the ones this office is part of, by the same
two-office rule the register uses. A client with no branch set belongs to nobody
and stays fully open, which is how every existing record kept working.

**If a job will not let you edit it:** it has locked itself, two days after its
inspection end date — dates, man-days, expenses and credit are fixed from then
on. Reports and photographs can still be uploaded. A coordinator cannot reopen it
(the deadline is on you); the branch manager can. That is deliberate, not a
fault.

**Closing a job no longer records the engineer's expenses (Expenses Phase 1,
owner 17 Nov 2026).** The engineer confirms each day's expenses himself when he
closes the day on his own job — travel and allowances come from his band or
profile — and they go straight into his expense claim, counted once in profit.
When you close an engineer's job (or a visit day of it), no expense is recorded
for him: the day shows on his claim as "needs its expenses confirmed". Old
job-closure expenses stay on the job and in profit as before. As the N+1 of an
engineer whose claim missed a deadline, you may reopen it once he asks, with a
reason; you approve or send back his claim, but never change it (V2).

**Inspection reports of a shared work order (owner, 16 Nov 2026 — B4, B5, C2):**
the office that issues a report and the office that carries out its work order
open and edit it; the office that sold the work order (contracting office) may
also open it and edit it before it is submitted — each such edit is written to the
report's History. *New report → Start from an inspection call* offers only your
office's work orders. When a report you carry out has been submitted, is at
vetting, under review or approved, **Approvals → Send back to the inspector**
(with a reason) returns it to Draft so the inspector can correct it; an approved
report then goes through approval again from the start. An issued report is
never reopened: **More ▾ → Reissue as new revision** makes R1, R2 … for the
inspector to correct, and it is approved and issued again. Someone acting for you
through Approval delegation can do the same while you are away.

**Report batch of 17 Nov 2026 (`QA-REPORTS/V51/29` — Change 1, points 4–6, §B):**
- When an approver **rejects or sends back** a report, the approvers after them no
  longer see it waiting; it reappears from level 1 when the inspector resubmits. An
  old browser tab cannot approve it ("no longer waiting for approval").
- **Reissue as new revision** is also offered to the **issuing** office's
  Coordinator (or above), when the issuing office is not the executing office.
- The **contracting** office edits a draft but does not submit it — the issuing or
  executing office (or the report's own inspector) submits.
- On an **approved or issued** report, **⏭ Start next stage report** (choose the
  inspector: those allocated to the work order, else your executing office's
  inspectors) makes the next report of the series, filled in from this one, as a
  Draft for that inspector. Offered to a Coordinator (or above) of the issuing or
  executing office.

**If Reassign says "choose a different resource":** it is asking you to pick
somebody. The box opens on nobody and no longer offers whoever currently holds
the job — who that is, is written beside it. There is no limit on how many times
a job can be reassigned.

**Click-count — most common task:**
- **Raise a call from a contract:** `/raise-call` (1) → select client (1) → "Raise call ▶" (1) → Save prefilled form (1) = **~4 clicks**.
- **Allocate a job:** landing "Allocate" (1) → pick inspector (1) → "Allocate" submit (1) = **~3 clicks**.

**Screen de-clutter (C2):** the **call form** keeps the common path short by showing the
advanced field groups only when they apply — the cross-office **credit** fields appear
only for a cross-office call (`#crossbox`), and the **pattern / monthly / multi-date**
fields appear only for that engagement shape (`.eng-box[data-for]`) — a contextual toggle
rather than a blanket "More options" fold. On the **job detail**, the *Hold & witness
points* panel is now a fold that auto-opens only when a point is OPEN (action needed) and
stays collapsed — with the count in its summary — otherwise, so the Reports & QA tab is not
filled by an add-form when there is nothing to act on.

## Change, 19 Oct 2026 — recording a nonconformity

On the owner's rule (Q-B1), a coordinator — and every role above coordinator
level — may **record** a nonconformity: **Quality & Accreditation →
Nonconformity workspace → + Raise a nonconformity** (the tile shows when the
inspection pack is switched on), or **+ Raise a nonconformity** on a job's
*Quality — nonconformities* panel, or on a complaint. They can read the register. They cannot record containment,
decide the disposition, open the corrective action or close it; those stay with
the Quality Head, the Technical Head and administrators. See
`docs/02-permission-matrix.md` footnote 20.

### Billing milestones (owner, 12 Nov 2026)

On a contract billed by milestones (Contract → "Billing by milestones"), the coordinator — or a
Branch / Operation Manager — presses **"✓ Mark reached"** when a stage is done. They give the date
(never in the future), what proves it, and optionally a proof file. That makes the milestone ready to bill for Finance. A mistaken mark can be undone, with a reason, until it is on an
invoice. Same right as closing a job (`ops.job.close`), within their own branch. See
`docs/03-object-lifecycles.md`, "Billing milestone".

### A contract has been opened — raise the work order (owner, 13 Nov 2026)

When a contract is approved and opened, it now reaches you: the dashboard shows
**"contract opened — raise the work order"** (one contract: the button opens the work-order form
filled in from it; several: it opens the list), and **Raise a work order** (`/raise-call`) lists
"Newly opened — no work order raised yet" at the top, one **▶ Raise work order** press each. A
contract leaves the list when its first work order is raised. Only contracts inside your branch
scope are shown, and only to people who may already raise a work order (`ops.call.create`).

### Newly opened contracts — when they show, and putting one aside (owner, 14 Nov 2026)

"Newly opened — no work order raised yet" (Raise a call, and your dashboard) lists a contract from its
**start date** until its **end date**. One that starts later is listed under "Starting later"; one that
ended without work drops off. If the client has no work yet, open "No work yet — remind me later", pick the
date it should come back (and a note if you like) and press "Put aside" — it returns on that date by
itself, or press "Back on the list now".

### Marketplace and the client/vendor portals — your own office (owner, 17 Nov 2026, batch 2)

- On a Marketplace requirement, **"Put forward one of your own team"** and the suggested matches offer
  **your own office's team members** only; another office's person cannot be put forward by a typed id.
  Professionals on the Marketplace are offered as before. Company-wide roles see everyone.
- Your team members have **no passport** — passports belong to Marketplace professionals. The old
  "Team passports" screen is gone.
- **Client requests** ("What clients have asked for") and the **vendor portal people** list show your
  own office's clients and vendors only. **"New link"** for a vendor person is e-mailed to them; you
  are told only whether it was sent. See doc 02, "Batch 2".

### Half man-day — only when it was sold (owner, 29 Nov 2026)

- On **+ Allocate deputation**, "Billed as" offers **Half man-day — ₹price** only when the client's order line, the call's quotation or the quotation its contract was made from has a **Half man-day** line with its own price. You may still choose **Full man-day** when the client is charged the full day.
- Otherwise it reads **Full man-day**, and the hours you type only book the engineer's day (up to 3 calls and 8 h a day).
- Example: quotation has Man-day ₹8,000 and Half man-day ₹4,500 → 3 h on 5 Dec, Half → billed 1 half man-day × ₹4,500. Quotation with only Man-day ₹8,000 → billed 1 man-day × ₹8,000; the 3 h only hold the engineer's diary.

### 1 Dec 2026 — what changed on your screens

- Vendors are listed by their plain name; picking one sets the executing office (e.g. Sahyadri Castings → Mumbai) and the coordinator list then shows only that office's people.
- On a phone the call page tabs are a grid — all six visible, tap any.
- Only "Your pending tasks" on your home screens.

## Owner, 2 Dec 2026 — allocation
- The engineer list shows **field engineers**; office people who can be deputed appear with **Show everyone**; a person marked **Back office — never sent to site** is never offered and is refused.
  - **Owner, 8 Dec 2026 (2026.11.56):** "Show everyone" is replaced by four buttons, one per **Which team** group —
    *Field engineers · Coordinator / office · Back office · Never sent to site* — each with how many people it holds.
    Several can be on at once; **Field engineers** is on when the form opens. "Never sent to site" people are listed
    **greyed and cannot be picked** ("change their team to allow site work"); the save still refuses them. With a
    discipline chosen, **Show other disciplines too** brings back people of other disciplines.
- The **scheduled date and hours** are at the top of "Who does it"; each suggested engineer shows **free / busy** for those dates and changes as the date changes.
- A date **before today** needs **"Why is this entered late?"** — kept in History.


## Owner, 2 Dec 2026 — a call another office holds
- You are offered **your own office's engineers** only. Another office's engineers appear only for someone the admin gave **"See and depute other offices' engineers"** — with a tick "Show … of other offices", each marked with its office; the inter-office credit then applies.
- On a call **another office holds**, you see only your **inter-office credit**: no client rate, no invoice value, and the quotation is shown by number, **fixed by the contracting office**. When both offices are the same, you see everything as before.
- The **Availability** board shows your own office; with the right above it shows every office (who is free, with what discipline), and you can still change the day only for your own office's people.


## Owner, 2 Dec 2026 — your Home (coordinator dashboard)
- **Home** (`/`) is your dashboard — the same for Assistant Managers. Every number opens the list it counts.
- **Laptop:** eight boxes (open calls · waiting for an engineer · due today · overdue · reports to write · reports to sign off · completed this month · ready to bill), then three columns: today's priorities, needs a nudge, billing snapshot | where every open call stands, calls waiting for an engineer (Allocate), the last 6 months | today's schedule, engineer availability, this month's deputations.
- **Phone:** today at a glance (6 boxes), today's priorities, today's schedule and availability, four buttons (New inspection call · Allocate · Schedule · Reports) and three tabs: Operations · People · Billing. The bottom bar's **Home** is this page.
- **Billing snapshot** = your Money desk: deputations ready to bill (₹ to invoice), invoices awaiting payment (₹ outstanding), past due date, inter-office credit not received — your own office only. No yearly revenue, no revenue on a chart.
- Allocating gives the engineer **and** the date in one step, so "to schedule" and "unallocated" are one number: **waiting for an engineer**.

## Owner, 3 Dec 2026 — Availability · Capacity · Register
The three resource screens are in the Operations-home look, with one tab strip: **Availability · Capacity · Register · Board**. Same addresses and the same people may open them; no new right (doc 02, ¹⁵ᶜ).
- **Availability** (`/availability`): four boxes — free today · on a deputation · on leave · office / training / other. Search, **Office**, **Discipline** and **Qualification** (a skill such as UT · PT · Visual, or a **valid** certificate — an expired, rejected or superseded one does not count). Tabs **Free today** and **Everyone**; each person is a card: initials, name and code, office city, discipline, skill chips, how long they stay free ("Free till 10 Dec · busy from 11 Dec" or "Free for the next 30 days"), their status, **Set status** (Everyone tab; your own office's people only) and **Allocate**. Below the cards, as before: the day picker (‹ date › Today), More filters (business unit, status), the not-yet-joined people, **Free to allocate** (free today and tomorrow), **Who is free on a date — and for how long**, the month grid and **External — confirm with agency**.
- **Allocate from a card:** lists the calls waiting for an engineer that your office allocates; pick one and its allocation screen opens with that engineer already chosen (`/job-new?call=…&inspector=…`). Saving runs every check as before (busy day, certificates, other office, value). Someone the picker does not offer is not forced in — the screen says so.
- **Capacity** (`/capacity-outlook`): From / To / Office / Show, four boxes (free engineer-days · days on deputations · demand days · days short), a week-by-week chart and the same week table, which now also shows **Demand days** (the waiting calls counted in days from their own dates — one day, a run, chosen dates or a pattern; a call sold per half man-day counts ½) and **Gap days** (demand days − free days).
- **Register** (`/schedule-register`): deputations with a person on them, week by week — **Demand · Booked · Free** days with **OK** (free covers demand) · **Partial** (covers some) · **Shortage** (covers none); tabs By week · By client ("project" = the client) · By engineer · **List** (the Schedule register that used to sit in the Operations home, which now links here). Status filter: Booked (confirmed) / Held (tentative).
- The admin may put **Availability, Capacity and Register** on the phone bottom bar (Settings → Display & terms → Phone bottom bar), e.g. Home · Availability · Capacity · Register · My work.
- **How far ahead** (owner, 3 Dec 2026, answer 4 A — "30 days is ok"): the cards' "Free for the next N days" and **Who is free on a date** read each person's calendar the same number of days ahead — a company setting, **Settings → Display & terms → Availability looks ahead [ 30 ] days** (1–365; refused otherwise; each change kept in History, old → new). A check asked for more days than that still checks every day asked for.
- **Owner's answers of 3 Dec 2026 to the open questions:** 1 A — OK / Partial / Shortage stay as they are, no percentage rule; 2 A — Qualification counts a skill **or** a valid certificate; 3 A — Capacity has no Discipline filter (a call does not record a discipline); 4 A — the look-ahead is the setting above.

- **Missed punches to approve (owner, 5 Dec 2026).** When an engineer forgot to punch in or out,
  they ask from the deputation (Schedule & site): the day, arrival or departure, the actual time and
  why. Operation managers, branch managers, admins and the engineer's reporting manager see the
  count "Missed punches to approve" on the Operations / Coordinator home; it opens the list (engineer,
  deputation · call, client · site, day, missed, time asked, reason, asked) with Accept / Reject
  (reject needs a reason the engineer sees). Accepted, the punch is added marked "entered later —
  approved by …"; it counts in the timesheet, marked. The deputation cannot be closed while one is
  waiting. Nobody approves their own. Coordinators see the requests on the deputation but do not
  decide them.

## Owner, 6 Dec 2026 — leave for a range, half day, contracts with GST
- **Leave for several days, in advance.** Availability → **Mark leave or another day for several days — From … To …**
  (or **Several days** on a person's card in Everyone): pick the engineer, On leave (or Half day, Training, In office,
  Work from home, On travel; Available takes the marks off), From, To, an optional note → **Save for these days**.
  Only your own office's people are offered.
- **Leave on a day already allocated.** The leave is saved and the message names the deputation. Until you change
  the engineer for those days (open the deputation → Plan & changes → **Change engineer**) or the leave is taken off,
  "JOB-… — Ravi on leave on 10 Dec 2026, change the engineer" stays in **Your pending tasks** and at the top of
  **Today's priorities** on your Home.
- **Half day.** An engineer marked Half day can be booked only up to the half-day hours (Settings → "Hours on the
  half day", or the person's own figure on their login). Type the hours a day on the allocation; a full day is refused.

## Owner, 6 Dec 2026 — the doors that make a call, and the client portal
- **A client's portal request** comes to you only if your office holds its contract (else the client's home
  branch): an e-mail and "client request(s) to arrange" in Your pending tasks. On Client portal → "What clients
  have asked for", **Accept & raise the call** opens the New inspection call form already filled in (client,
  date, brief, vendor, site, contract, line, your office). Type the unit rate if it is not there and save — the
  request is linked and shows "Arranged" to the client. If the client chose "Other vendor", set that vendor up
  first.
- **A won deal's "Raise order"** opens the same form filled in from the deal; save it and the deal is linked.
- **Repeat this call** (call page, Overview): on a complete call choose how often, the first date and (if you
  want) the last date. Each date makes a copy with its own number. If the contract has expired, its quantity is
  used up or the rate is ₹0, no call is made and "repeating call(s) not made — why" shows in Your pending
  tasks; fix it and it carries on. Old schedules made without a call are paused: "Make again from a call".

### Owner, 6 Dec 2026 — copy a call; who reopens a closed deputation

- **Copy this call** (call page, beside "Edit call") opens the New inspection call form filled from that
  call — the same client, contract, line, vendor, site, offices, rate, unit and shape. Type the new dates
  and save; the new call gets its own number and every check of the form applies.
- A **closed** deputation is reopened by the Operation Manager or Branch Manager (or above), with a reason,
  while it is not invoiced — not by a coordinator. Ask them.
- A call raised on a **group company's own contract** is checked against that contract's dates and
  quantity when you allocate.

## Owner, 10 Dec 2026 — issue & send a report; who sends a report back (version 2026.11.67)

- **📤 Issue & send to client.** On an approved report, a person with the issue tick (`idems.finalize`, as
  before — no new permission) sees one panel: the client's e-mail addresses (ticked), a box for other
  addresses (vendor, site, PMC), the supporting documents attached to the report (ticked), and an optional
  message. **Issue & send** issues the report and sends one e-mail with the report PDF and the ticked
  documents. Who it went to and which documents went is kept on the report and printed as **Distribution**.
  **Issue only** keeps the old way (the client gets the usual portal notice). The approver ≠ issuer rule,
  the approval chain and the quality / calibration checks stop issue exactly as before.
- **Your Home** shows "Approved — ready to send to the client" with the same count as "Your pending tasks →
  reports awaiting issue"; only someone with the issue tick sees it.
- **Sending back:** while the report is with the reviewer / approver, only they send it back; your Send back
  panel says who has it. Once it is approved you may send it back (as before). After it is issued, when the
  client rejects it or writes a comment, the report shows the comment and **↩ Send back to the inspector
  (Rev N)** — the existing new-revision step; the issued copy stays on file, unchanged.
- **Release Note:** the inspection report number with its revision and date, and *Completely / Partially
  released*, are filled in; only lines released now are listed. One tick on the Release Note's fill screen —
  **Carry forward all activities from all past reports (as per QAP)** — brings every activity of the order,
  each with the report it was done in, and "N of M QAP activities completed" (against the approved QAP when
  the QAP is a spreadsheet, else against the activities reported).

### Owner, 10 Dec 2026 (V69) — an engineer declares a conflict at punch-in

- Your Home's **Today's priorities** shows "JOB-… — <engineer> declared a conflict, change the engineer" (and
  you get an e-mail when you are the call's coordinator). The job page shows the red line with what they said.
  Allocate another engineer; the line goes as soon as someone else is on the job. Until Quality decides the
  conflict, the same engineer cannot be put back on that company's work (the existing allocation stop).
- Your own tick at allocation ("No conflict of interest") stays as before. The job's Site check-in panel now
  shows both: **coordinator ✓ … · engineer ✓ … at punch-in**.

### Owner, 11 Dec 2026 (V70) — a client rejects an issued report; the Assignment register
- When a client **rejects** an issued report on the portal, your **Home → Today's priorities** shows
  "📬 IR-… rejected by <client person> (<client>): '<their note>' — send it back to the inspector", on top,
  until you press **↩ Send back to the inspector (Rev N)** on the report. It is the same list as Quality →
  Client acceptance, shown to the people who may open that list (no new permission).
- The e-mail about a client's decision now goes to the **e-mail addresses** of the report's author, approver
  and issuer (it was addressed to their names, so it never arrived); on a rejection the work order's
  coordinator is added.
- **Assignment register** (every job with its engineer, date and whether they accepted): Operations → tab
  **Backlog & registers**; also by name in **Go to…** and in the Operations **Work ▾** menu, which open it
  directly. Each job's own assignments stay on its **Plan & changes** tab.

### Owner, 11 Dec 2026 (V71) — the rejection is shown in the app to everyone involved
- Your 📬 line (V70) is unchanged. When you press **↩ Send back to the inspector (Rev N)**, the engineer is
  told in the app (below); the approver's and issuer's lines and the managers' tile go away.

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
  Kiran Shah (Quality Head)" — on your Home rejection line ("· NCR-… · step 1 of 4"), the report page, Client acceptance and the
  nonconformity list. Once closed it reads "· closed".
- The nonconformity page has **How this nonconformity is closed**: 1 Contain → 2 Decide → 3 Corrective action
  (only if needed; always for a MAJOR one) → 4 Close. Steps 1, 2 and 4 are done by whoever holds "Close
  nonconformities" + Edit on Nonconformities (the Quality / Technical Head); anyone else sees "Waiting for
  <name>". If nobody holds those ticks, a red line says so and points to Who can do what.
- The client's rejection still raises the nonconformity automatically (owner's answer Q1a).

### Owner, 11 Dec 2026 (V73) — Issue & send: say what went, add a document for this e-mail
- After **Issue & send** the message names every document: "…with the report PDF and 2 documents: Mill test
  certificate.pdf, Packing list.pdf". Untick a file and it does not go.
- **+ Add a document to this e-mail:** up to 5 files (PDF, picture, Word, Excel, CSV, text; the Settings upload
  limit each). They go with this e-mail only — the approved report is not changed. A file of another kind stops
  the issue: "Nothing was issued…", so nothing goes half-way.
- The issued report shows **📤 Sent to the client**: to whom, how, by whom, when, and each document (an added one
  marked "added for this e-mail only" with its size and fingerprint).
