# 03 — Object Lifecycles

The real statuses each core object can hold and the transitions between them, with
the role/permission that triggers each. Extracted from the schema + code — including
**vestigial fields** (defined but never advanced) and **unguarded transitions**,
which are called out and repeated in `99-gaps-and-risks.md`.

Paths are relative to `phpapp/`.

---

## Call

A call carries **two** status columns:

- **Legacy `calls.status`** (`ops.php:153`) — in normal operation it only ever reaches
  `OPEN → FORWARDED → ALLOCATED`. **`CLOSED` is read as a guard but never written by
  app code** (only by seed data) — treat it as vestigial (`ops.php:5175`, `:6459` read it; no write).
- **`calls.op_status`** (`tosrm.php:77`) — the richer TOSRM service-request lifecycle
  (`CALL_STATUSES`, `tosrm.php:26-42`), set by a manual picker that now follows
  **forward-rank transition rules** (R6 fixed): forward/same-phase moves, ON_HOLD/CANCELLED
  from any live status, REJECTED only in intake, terminal states have no exit; a manager may
  override with a reason.

### Legacy `calls.status` (what actually moves)

```mermaid
stateDiagram-v2
  [*] --> OPEN : call-new, no executing office · ops.call.create/master (ops.php:3983, guard 3695)
  [*] --> FORWARDED : call-new, with executing office · ops.call.create/master (ops.php:3983)
  OPEN --> FORWARDED : call-edit sets executing office · ops.call.create/master (ops.php:3961)
  FORWARDED --> ALLOCATED : job-new allocates a job · is_coordinator_level (ops.php:5440, guard 5163)
  OPEN --> ALLOCATED : job-new allocates a job · is_coordinator_level (ops.php:5440)
  note right of ALLOCATED
    CLOSED exists in the constant but is never
    written by the app (only seed data). tosrm.php:75-76
  end note
```

### `calls.op_status` (TOSRM — rank-based transitions, R6)

Any user passing `tosrm_can_edit()` (master, or `mod.calls.edit`/`ops.job.allocate`,
or coordinator-level; **inspectors refused** — `tosrm.php:216-227`) can advance a call
via `call-status`. The active statuses carry a forward **rank** (`tosrm_status_rank`):
`tosrm_set_status` now allows only a **legal next step** (`tosrm_can_transition` /
`tosrm_allowed_next`) — forward or same-phase, ON_HOLD/CANCELLED from any live status,
REJECTED only in intake — and the picker lists only those. The terminal states
(CLOSED / REJECTED / CANCELLED) have **no exit**. A manager (`is_admin_level`) may
**override with a reason**, recorded as `[override]` in history. Every change writes an
audit row (`tosrm.php`). When blank it is *derived* from the legacy status + jobs
(`tosrm_derive_status()`). A legacy open order with somebody on a live job derives
ASSIGNED. A declined, released or cancelled assignment does not count (Stage 1 B2).

**Entering READY_TO_SCHEDULE (Stage 1 B3, owner 24 Nov 2026):** the move is allowed
only when `tosrm_call_ready()` is true. That means the mandatory details are
complete, or the existing validation override was recorded with a reason. A
transition override does not skip this check. The status list itself is
unchanged.

**Completed by itself (owner, 29 Nov 2026, Q-2 "Yes"):** a call whose every (not cancelled)
deputation is closed — and that has at least one — reads **COMPLETED** (`tosrm_call_work_done()`,
`opk_status_sql()`), whether its status was blank or a status picked by hand that is still before
Completed. On hold, Report pending, Completed and the closing statuses are left as they are.
CLOSED is still set by a person. No status is added.

> States (by rank): RECEIVED/DRAFT (1) → UNDER_REVIEW/CLARIFICATION (2) → ACCEPTED (3)
> → READY_TO_SCHEDULE (4) → SCHEDULED (5) → ASSIGNED (6) → IN_PROGRESS (7) →
> COMPLETED/REPORT_PENDING (8) → CLOSED (9); plus ON_HOLD, REJECTED, CANCELLED
> (`tosrm.php:26-42`).

---

### Call register colours — owner, 4 Dec 2026 (read, NOT a status)

The Call register shows one colour per call (`opk_stage_sql()` / `OPK_STAGES`, `lib/opskpi.php`).
It is **derived on every read** from the fields above and the deputations' existing fields
(`closed_flag`, `report_approval`, `inspection_start_date` / `inspection_end_date`, staffed or not);
nothing is written, no status or transition is added. In order: HOLD (call cancelled / rejected /
on hold) → SIGNOFF (every live deputation closed and one has `report_approval='PENDING'`) → CLOSED
(call closed, or every live deputation closed) → WAIT_EXEC / WAIT_CONTRACT (nobody on a deputation;
executing office set and different from the contracting office = executing) → TO_CLOSE (an open
deputation's end date passed) → SCHEDULED (no open deputation has started) → RUNNING.
"Overdue" (`wo_overdue`) is an independent tag, not one of these.

## Missed punch request (`punch_requests.status`) — owner, 5 Dec 2026

An engineer who forgot to punch IN or OUT on an inspection day of their own deputation asks to add
it (day, arrival or departure, the actual time, why), up to `missed_punch_days` days after that day
(a setting, starting value 3 — an example the company changes). `lib/missedpunch.php`.

```mermaid
stateDiagram-v2
  [*] --> PENDING : missed-punch do=ask · the engineer on that day (site_checkin_is_assigned) · mp_ask_block()
  PENDING --> ACCEPTED : do=accept · mp_can_decide() — never the engineer · writes a site_visits row flag LATE_ENTRY
  PENDING --> REJECTED : do=reject · mp_can_decide() · reason required
  REJECTED --> [*] : the engineer may ask once more (owner: "Yes") — at most 2 asks per day and kind
  ACCEPTED --> [*]
```

While a request is PENDING the deputation cannot be closed (`mp_close_block()`, checked before any
manager override). Every ask and decision is a History line on the deputation.

## Inter-office credit agreement (`calls.credit_status`) — owner, 3 Dec 2026 (CR-03)

Only on a call whose contracting office and executing office differ. Code: `lib/settlement.php`.

| From | To | Who | How |
|---|---|---|---|
| — / '' | **PROPOSED** | contracting office | saves the call with a credit (per man-day / per man-month rate, or a lump-sum total); waits for the executing office |
| PROPOSED / COUNTERED | **COUNTERED** | the office whose turn it is | "Counter" with another figure; the turn passes to the other office |
| PROPOSED / COUNTERED | **AGREED** | the office whose turn it is | "Agree to ₹X" — the figure on the table becomes the credit |
| AGREED | **PROPOSED** | Master Admin only | "Reopen" with a written reason (owner); the executing office answers first |
| AGREED | PROPOSED | (automatic) | the work moves to another executing office — the agreement was between other offices |

- **AGREED is locked:** the basis and the rate cannot be changed on the call, on any deputation of
  the call, or in the credit box; the **total follows the real days** (rate × days, owner answer 1 A).
- The office whose turn it is sees it in "Your pending tasks" / "Today's priorities" (owner: Yes).
- Every step (proposed, countered, agreed, reopened) is written to History (`idems_audit`,
  `CREDIT_PROPOSED / CREDIT_COUNTERED / CREDIT_AGREED / CREDIT_REOPENED`) and listed on the call page.
- An older call with a credit and an empty status reads as PROPOSED, waiting for the executing office.
- ~~"Credit received" stays Finance's tick on the deputation (owner answer 2 A)~~ — **superseded by the
  owner on 5 Dec 2026 (XC-05, answer C2): nobody ticks it; see "Booking the credit" below.** The credit
  table counts **Running** (deputation not closed) apart from **Completed** = Booked + Not booked yet.

### Booking the credit — by itself, when the invoice is issued (owner, 5 Dec 2026: XC-05, C1–C5)

**No status is added.** The agreement status above is unchanged. What is added is a dated record,
`ioc_entries` (`lib/ioc.php`), one line per invoice and deputation — `BOOK`, `REVERSE`, `ADJUST` are
the kinds of line, not statuses of anything.

- **C1 — booked at issue.** Issuing an invoice (`books_issue()`) books, for every cross-office
  deputation on it, the agreed credit **from the office that issued the invoice to the office that did
  the work**, dated the **invoice date** (C5). Example: Ahmedabad invoices ₹50,000 for a call Mumbai
  carried out, agreed credit ₹30,000 → Mumbai + ₹30,000, Ahmedabad ₹50,000 − ₹30,000 = ₹20,000.
- **C2 — no tick.** `jobs.credit_received` is no longer typed by anyone; it is the mirror of the
  booking (1 = the whole agreed credit is booked) so every list that read it keeps working. A tick
  Finance made before this rule is left as it is.
- **C3 — cancel and month-by-month.** Cancelling the invoice (`books_cancel()`) adds a `REVERSE` line
  for what it booked, on the same date. A posting billed by several invoices books invoice by
  invoice: a bill in between books the same share of the credit as that bill is of the deputation's
  agreed client value; the bill that completes a closed deputation books everything still unbooked.
- **C4 — change.** After booking, only a **Master Admin** changes the amount, with a reason
  (`POST /credit-adjust`, `ioc_adjust()`); it is written as its own `ADJUST` line — the first booking
  is never overwritten — and to History (`CREDIT_BOOK / CREDIT_REVERSE / CREDIT_ADJUST`).
- **Not booked, on purpose:** a credit still **Proposed / Countered** (it books the moment the two
  offices agree, against the invoices already issued — `ioc_book_for_call()`); a deputation one office
  holds and does itself; an invoice the **executing office raised itself** (nothing moves between
  offices); a draft invoice (its page says what issuing it will book).
- **Invoice raised outside EXAACT** and recorded by hand on the deputation: the credit follows that
  record the same way (`ioc_sync_hand()`) — booked on the typed invoice date when "Invoice raised" is
  saved, taken back when the tick is removed.
- **Once, at the update:** every live invoice issued before this rule that carries a cross-office
  deputation is booked on its own invoice date (`ioc_backfill_once()`).
- **Open questions recorded, not guessed:** (a) a **credit note** against an invoice does not reduce
  the booked credit by itself — a Master Admin adjusts it if the two offices agree; (b) when the
  executing office raises the invoice itself, what the contracting office should receive is not
  defined; (c) the management P&L (MIS) and the month-end cost run still count a deputation in the
  month its inspection finished — only the new "Revenue by office — by invoice date" table counts by
  invoice month.

## Deputation change requests (`dep_changes.status`) — owner, 4 Dec 2026

A deputation can be **extended**, **suspended / resumed**, **ended early**, have its **engineer
changed** for a date range, or get an **extra engineer**. Code: `lib/depchange.php`; screen: the
"Plan & changes" card on the deputation page (and on the call page for the contracting office).

| Change | Done by | The executing office (when another office holds the contract) |
|---|---|---|
| Extend · Suspend / Resume · End early | contracting office | **asks** — a request to the contracting office |
| Change engineer (a date range, with a reason) | executing office | does it |
| Add an engineer (in addition, chargeable) | executing office, **only on the contracting office's instruction** | may ask; nothing is added until the contracting office agrees |

A same-office deputation: that office does everything; there is nothing to request.

| From | To | Who | How |
|---|---|---|---|
| — | **PENDING** | the asking office | "Ask to extend / suspend / end early", "Ask for an extra engineer", or (contracting office) the instruction to add one — with a reason |
| PENDING | **DONE** | the office it is addressed to | "Review & do it" (the change is made), "Agree" (an extra-engineer request becomes an instruction to the executing office), "Add the engineer" (the instruction is carried out) |
| PENDING | **DECLINED** | the office it is addressed to | "Decline" with a reason the other office reads |
| PENDING | **WITHDRAWN** | the asking office | "Withdraw" |

A change made directly is written as **DONE**. Every change and request is in History
(`idems_audit`, `DEP_EXTEND`, `DEP_END_EARLY`, `DEP_SUSPEND`, `DEP_RESUME`, `DEP_CHANGE_ENG`,
`DEP_ADD_ENG`, `DEP_REQUEST_*`) and in the card's own list. The office a request waits for sees it
in "Today's priorities" / "Your pending tasks".

What follows by itself (no new job status; the job keeps its own lifecycle below):

- **Extend** (`jobs.extend_until`): working days are added after the end; Sundays / holidays are
  stepped over. Beyond the days the order sold → allowed with a reason (owner 3 A). Beyond the
  contract's validity → refused. A deputation ended early is not extended ("allocate a new one").
- **Suspend** (the existing deputation status history `dep_status_events`, the one client billing
  reads): suspended days drop out; the engineer is free on them; the credit excludes them; the end
  date stays — Extend adds days back (owner 1 A).
- **End early** (the existing `billing_stop_on` / `billunit_end_early()`, now also without the Money
  module): days after the last working day drop; the engineer is free from the next day.
- After each: credit = the (agreed) rate × the real days (typed-over credit is left alone);
  the client value follows its unit where it was the worked-out figure.
- **Change engineer** changes only who works those days (`job_visits`); days, credit and client
  value stay. A day already closed keeps whoever worked it. The whole remaining run → the
  deputation's engineer changes too (the earlier one kept in the assignment history).
- **Extra engineer** = a linked deputation (`jobs.extra_of_job_id`) of his own: credit = rate × his
  days; the client is charged unless the contracting office unticked it, with a reason (owner 2 A).
  A replacement is "Change engineer", never an extra one.


### Owner, 7 Dec 2026 — portal sign-in links say why they fail; late cancellation says why there is no choice
- **Portal sign-in links** (invitation, "New link", "Forgot your password?") keep their lengths: seven
  days for an invitation or new link, one hour for a password link. Their end is now compared as a real
  time (never as text), and each e-mail says until when the link works.
- **A link that no longer works says exactly why and when:** replaced by a newer one (asking again
  replaces the earlier link), already used to set the password, or expired. The fate is kept in the
  portal trail (`portal_audit`, actions LINK_ISSUED / LINK_REPLACED / LINK_USED) under a short
  fingerprint of the token — never the link itself.
- **The Client portal register** shows, under each address, the last sign-in e-mail: sent (when) or
  NOT sent (with the reason), read from the Notification log.
- **Portal → Team:** a colleague invited by a client's own admin is e-mailed the invitation too.
- **Late cancellation (Q-49):** the rule is unchanged — Bill / No charge is asked only when late (the
  inspection is today, or tomorrow after the cut-off, or the engineer is already on site). Every other
  deputation on the call is named on the Cancel form with its next inspection day and "not a late
  cancellation, so there is nothing to charge". No new status.

### Owner, 7 Dec 2026 — extra engineer, Business unit filter, call vs job number, Availability
- **Extra engineer — the executing office chooses the person.** When the executing office asks, it
  picks the person in the request (field staff, or back office who can be sent to site — never
  "never sent to site"); the person is checked free on those days before the request is sent. The
  contracting office sees the name and answers **Agree** (charge the client or not, with a reason) or
  **Decline**. Agree adds the linked deputation at once and e-mails the person the call details — no
  further step. If the person is no longer free when Agree is pressed, the agreement stands and the
  executing office is asked to pick another person (the existing instruction, no second approval).
  When the contracting office asks first, the executing office picks and adds the person as before.
  No new status: the request is PENDING → DONE / DECLINED / WITHDRAWN as already listed above.
- **Business unit filter** on the Call register and the Inspection assignment register, among the
  units the person may see; shown only to people who see more than one. "You are seeing" names it.
- **Call number vs job number.** The call number is the client's order (what, where, by when; billed
  against it). The job number (JOB-…) is one engineer sent for a set of days against that call —
  reports, check-in, expenses and the inter-office credit sit on it. One call can have several jobs
  (an extra engineer, a combined visit). The job register and job page show the call number beside
  the job number.
- **Availability:** "Several days" opens its From … To … box under that person; the separate box at
  the bottom of the page is gone. Where the day can be set, the status drop-down is the status (the
  same words are not shown twice).

### Owner, 7 Dec 2026 — one meaning of "open" for an inspection call
- **Open = every register colour except Closed and Cancelled.** Waiting (either office), Scheduled,
  Running, To close, **Report sign-off** and **On hold** are all open — a call whose report still waits
  for sign-off is open because the client has not yet got the final report (owner's answer 1).
  One rule in code: `opk_call_open_sql()` (lib/opskpi.php), read off the register's colours.
- **Closed** (the figure and the chip) = the register's Closed colour: every deputation closed and the
  report signed off, or the call itself closed. No new status — the colours already in the register.
- **The register** has an **Open** chip next to **All**; it still opens on **All** (answer 2). An older
  `?f=open` link lands on the Open chip; "You are seeing" says "Open (not closed or cancelled)".
- **The coordinator Home's "Open inspection calls" box** counts exactly the register's Open chip — the
  register's own reach (contracting OR executing office, business unit), so a call this office took and
  sent to another office to carry out is counted (answer 3). "Where every open inspection call stands"
  adds up to the same number, with an "On hold" box when there is one. The work boxes (waiting for an
  engineer, due today, overdue, reports) stay on the office's own desk, as before.
- Every other "Open …" figure (the main dashboard, the customer page, the Operations home's register
  tile, the scheduling board) reads the same rule. Grants nothing; changes no status or transition.

### Owner, 6 Dec 2026 — test results on 2026.11.43: who holds, who is told, the register

**No status is added; no transition changes.** Hold / Resume / Cancel: Coordinator and Assistant Manager of the
office holding the contract (right `ops.call.hold`), the Master Admin, and whoever the Master Admin gives the
right to. "Seen": the engineer(s) and the executing office's Coordinators; its Operation Manager and Branch
Manager only with the setting "Also tell the Operation Manager and Branch Manager" (starts off). The call page
has real **Put on hold / ▶ Resume / ✕ Cancel** buttons; the deputation page says "This inspection call is on
hold" (or cancelled) with the reason and, for those who may, **Resume**. The call register counts **On hold**
and **Cancelled** as two separate chips (no new status — two colours of the same statuses) and filters by
office (contracting / executing / either), month or From–To on the received or inspection date, saying "You
are seeing: …" with Clear filters. A lead or deal that cannot be deleted says why instead of a Delete button.
The portal invitation link is e-mailed.

### Owner, 6 Dec 2026 — Cancel · Hold · Resume an inspection call; who is told; late cancellation

**No status is added.** ON_HOLD and CANCELLED are the call's existing lifecycle statuses
(`tosrm_set_status()`); a deputation is cancelled with the existing assignment cancel (`tosrm_assign_cancel()`).
What changed (`lib/callcancel.php`, approved "All as recommended"):

- **On every call, no Delete.** "Cancel and hold shall be there, no delete option." The call page has
  **Put on hold**, **Resume** and **Cancel inspection call**, each with a reason and who asked (the client /
  our side). An inspection call is never deleted — by anyone; the old Delete route only says to use Cancel.
- **Cancel.** Refused when a deputation already has a day worked ("Use Change dates → End early — the work
  done stays billable"). Otherwise its allocated deputations are cancelled with it and the engineers are free.
  Terminal: a cancelled call is never allocated, held or resumed; new work is a copy of the call.
- **Hold → Resume.** On hold, nothing new is allocated; a running deputation keeps its days (suspend it with
  Change dates → Suspend → On hold). Resume returns the call to the status it had before the hold.
  The Status & questions panel's status picker uses the same two doors.
- **Who is told, and the record.** Every Cancel / Hold / Resume of a call with live deputations is written to
  `call_notices` and told (`call_notice_to`) to the allocated engineer(s) — also a day-plan engineer still to
  come —, the executing office's Coordinators and the person who allocated it when a Coordinator (test results,
  below): a red card on Home with
  **Seen**, a line in "Your pending tasks", and an e-mail (Notification log). The call page shows each change,
  who was told and when each pressed Seen; History of the call and the deputation says the same.
- **Late cancellation.** A deputation due today, or tomorrow after the cut-off time (Settings, starting
  value 18:00 — an example), or whose engineer has already punched in, is a late cancellation: the
  coordinator must choose "Bill the client one visit as the contract allows" or "No charge" with a reason
  (Settings may pre-tick one; starting value: nothing ticked). "Bill" puts "late cancellation to bill" in
  Finance's pending tasks; Finance enters the charge with the existing "Add a charge" — the system never
  invents it. The engineer may claim that day's travel either way.

### Owner, 6 Dec 2026 — leave, ₹0 calls, deleting leads and deals, GST (answers to the faults the code reading found)

**No status is added and none is changed.** Four rules are enforced where they were only partly enforced:

- **Leave blocks booking.** "If Ravi is on leave on a particular date he cannot be allocated a call on that
  date." A day marked **On leave** on Availability (set by the coordinator, also in advance) or the engineer's
  own "On leave" mark (mirrored onto Availability) refuses every way of booking him that day: allocation
  (also each day of the day-by-day plan), Change engineer, Add an engineer, Extend, Resume, Reassign and the
  combined-visit chain — one guard, `inspector_day_fits()` → `inspector_leave_on()`. The double-booking
  override does not cover a leave day. Only "On leave" blocks; Training, In office, Work from home, On
  travel do not.
- **No inspection call at ₹0.** "Zero shall not at all be possible. Inspection call of any type cannot be
  saved." The call form refuses a save — new or old, any shape of the engagement — when the unit rate and the
  value are both 0 or blank ("Type the unit rate — an inspection call cannot be worth ₹0."). An older call
  saved at ₹0 before this rule stays as it is and asks for its rate the next time it is saved; it still cannot
  be allocated.
- **A lead or a deal is deleted only when nothing commercial hangs on it.** A lead: no deal, enquiry,
  quotation or project costing made from it (`lead_commercial_links()`). A deal: not won, no quotation
  (attached, or raised off its lead — the same list the deal page shows), no project costing, no order, no
  contract (`opp_commercial_links()`). Otherwise: "… — it is part of the record and cannot be deleted. Mark it
  lost instead …".
- **No GST in a client PO's or a contract's value.** Registering a PO with lines from the quotation, adding a
  line, or taking the lines from the quotation again sums the amounts before GST; the contract value rolled up
  from its POs is therefore before GST too. Values stored before this rule are not changed here.

### Owner, 6 Dec 2026 — leave for a range, half day, contracts with GST

**No status is added and none is changed.**

- **A range of days.** Availability marks a day kind (On leave, Half day, Training, In office, Work from home,
  On travel — or Available, which takes the marks off) for every day From … To … in one go, also in advance.
  Each day is the same one-row mark as before (`inspector_day_status`); a To before the From, or more than a
  year (a typing-slip guard), is refused.
- **Leave on a day already allocated.** The leave is saved. The deputation is not changed by itself: its
  executing office's coordinator sees "JOB-… — <engineer> on leave on <date>, change the engineer" in "Your
  pending tasks" and on the Coordinator Home until the engineer is changed for those days (Change engineer)
  or the leave is taken off. It is read live (`leave_allocation_clashes()`), so nothing has to be cleared; a
  closed, cancelled, released or declined deputation raises nothing.
- **Half day.** A day marked Half day takes bookings only up to the half-day hours — the person's own figure,
  else Settings → "Hours on the half day" (`half_day_hours`); a full-day booking (no hours typed) is refused
  that day (`inspector_day_fits()` → `inspector_day_cap()`).
- **Contracts whose value may include GST.** A contract is listed for Finance when its PO lines carry GST and
  either the contract value equals its POs' totals with GST or a PO's own value does. Nothing changes by
  itself; the value is corrected through the normal amendment (two signatures), the old figure kept.

### Owner, 6 Dec 2026 — the doors that make a call, and the client portal (decisions E and H)

**No status is added and none is changed.**

- **Client portal request** (NEW → ACCEPTED → CONVERTED, or DECLINED — unchanged). "Accept & raise the call"
  records it **Accepted — being arranged** and opens the New inspection call form filled in from it (client,
  wanted-by date, the brief, vendor and site, contract / quotation / line, the contracting office). Nothing is
  made until that form is saved; the save links the call (`portal_requests.call_id`) and the request becomes
  **Arranged** (CONVERTED). Leaving the form leaves it Accepted, with "Raise the call now". A request is
  routed when it is sent: `office_id` = the office holding its contract, else the client's home branch.
- **Won deal → order.** "Raise order" opens the same form filled in from the deal (customer, quotation and —
  when it has one line — that line's rate and unit, contract number, the deal's branch as contracting office,
  the executing branch chosen, the wanted-by date). The save links the deal (`opportunities.call_id`,
  `won_quotation_id`) exactly as before; a deal with an order cannot open a second.
- **Recurring schedule** (Active / Paused — unchanged). Made only from a complete call ("Repeat this call":
  frequency, every N, first date, last date; `recurring_services.source_call_id`). On each date a full copy of
  that call is made (`call_prefill_from_call()`: client, vendor, site, offices, contract / quotation / line,
  rate, unit, shape, report types …) with its own number (`call_code_next()`) and the dates moved to that day,
  quantity and value worked out as the form does. **Before** making it, the form's checks: client on hold,
  dates and rate (no ₹0), the red-* boxes, contract open, not expired, quantity not used up, the dates within
  the contract. If one fails, **no call is made**, the schedule keeps its date and the reason
  (`last_problem`) shows on the Recurring screen ("Not made — why") and in "Your pending tasks"; once fixed it
  makes the call and the reason clears. (g) A schedule from the old free form (no call to copy) is Paused with
  the note **"Make again from a call"** and cannot be resumed.
- (f) Old ₹0 calls stay as they are.

### Owner, 6 Dec 2026 — copy a quotation or a call, reopen a closed deputation, a group company's contract (decisions I, J, K; "All as recommended")

- **Copy as a new quotation.** A new quotation, not a revision: a new number, **Rev 00**, status **Draft**,
  every line, site and billing milestone copied, for the same client or another one picked; it goes
  through its own approval. Nothing of the original's progress travels (enquiry, lead, contract, order,
  approvals, sending, answer). (m) Its project costing is copied too, as a new **Draft** costing with its
  own number (Rev 00). The original quotation and costing are not touched; both Histories say so. No
  status is added.
- **Copy this call.** Opens the New inspection call form filled from the call (same contract, quotation
  line, vendor, site, offices, rate, unit, engagement shape); the dates are typed new; a new call number
  is given on save; every check of the form applies. The new call starts like any new call.
- **Reopen a closed deputation — a new transition, Closed → Open** (the Job diagram below). Operation
  Manager, Branch Manager and above, and the Master Admin — never the deputation's own engineer; a
  reason is required; only while it is **not invoiced** (an invoice line that is not cancelled, or a
  booked inter-office credit: "Cancel the invoice or raise a credit note first"). `closed_flag` goes back
  to 0 and the deputation is back in the open lists; the close stays in History with
  "Reopened by … because …" and the date it had been closed; a billing candidate still waiting from the
  close is withdrawn and made again at the next close. A deputation past its close-by date is given the
  usual window to close (the "days to close" setting), as an Unlock records it. It is closed again the
  normal way, with every check of the close. Hold → Resume is unchanged (call status + Change dates →
  Resume).
- **A group company's own contract (fault 7).** A call raised on a group company's contract registered
  under the same rate quotation is checked at allocation, and on the call page, against **that**
  contract's end date and quantity (`contract_state($quoteId, null, $call)`), not only the quotation's
  main contract. Without a quantity of its own, the quotation's quantity is shared as before. No state
  is added.

### Combined visit — several calls at one vendor, one trip (owner, 5–6 Dec 2026; D1–D3, Q1–Q4)

**No status is added and none is changed.** A combined visit is not a new object with its own
lifecycle: it is a number written on the deputations that belong together (`jobs.visit_code`, e.g.
`V-0001`) plus one mark for the deputation that carries the journey (`jobs.visit_travel`). Each
deputation keeps its own call, client, dates, stage, report, invoice and credit, and moves through
its own lifecycle exactly as before (`lib/visit.php`).

- **What may be combined.** Deputations with the SAME engineer, at the SAME vendor and vendor site,
  carried out by the SAME office, sharing at least one day; the clients may be the same or different.
  Not a closed or cancelled deputation, and not two deputations already on two different visits.
- **How it is made.** (a) *At allocation* — the form lists the other open calls at that vendor: those
  on the same day can be ticked, those on another day are shown but not tickable. After Save, each
  ticked call opens in the same form with the engineer already chosen ("call 2 of 3"); each one is
  saved — and checked — on its own, and may be skipped. (b) *Afterwards* — "Link as one visit" on a
  deputation offers the deputations that qualify.
- **One punch.** The engineer checks in and out once; the arrival / departure is copied to the other
  deputations of the visit that are theirs and due that day, each copy marked "One punch for combined
  visit V-…". A deputation whose day it is not gets no copy. A missed arrival or departure a manager
  accepts later is copied the same way, for its own day. The timesheet counts the time on site once
  (overlapping periods are not added up), and the calls of one visit are not flagged as overlapping.
- **The journey is claimed once (D2).** It starts on the first call; the coordinator may move it to
  another live call of the visit. An expense day on any other call of the visit takes no travel line.
- **When the travel call is cancelled or taken out (Q4).** One live call left → the travel moves to
  it by itself (written in History). Several left → nobody carries it until the coordinator picks
  ("Your pending tasks" says so) and, until then, no call of the visit takes a travel claim. If the
  remaining clients do not pay travel, the journey is still claimed once on the picked call and no
  client is charged for it — it is our cost. There is no "claimed in advance" case: an expense can be
  entered only for a day already worked and closed.
- **A visit of several days — the journey day by day.** Only the calls of the visit worked on a
  given day share that day's journey: it is claimed on the travel call when that call is worked that
  day; on a day the travel call is not worked, on the first call of the visit worked that day; a call
  that is the only one of the visit on a day claims its own journey as usual.
- **An engineer or a date changes afterwards.** A combined visit is one engineer on a shared day. A
  call whose engineer is changed, or which is moved to a day it no longer shares with the travel call
  (Change engineer, Change dates …), leaves the visit by itself — History says why — and is an
  ordinary call again; it can be linked again when it matches (`visit_misfits()` / `visit_tidy()`).
- **Taking a call out / what is left.** A call taken out keeps its engineer, dates and report. A
  visit left with one live call is an ordinary single call again (no visit box); its number stays on
  the record. Every link, take-out and travel move is written to the deputation's History.
- **Money and reports (D1, D3).** Each client is billed as sold; nothing about rates, invoices or
  inter-office credit changes. One report per call, daily or at the end as that client requires.

### Change dates — suspend a day, on hold, resume (owner, 5 Dec 2026: DC-01 / DC-05, answers Q1–Q3)

**No status is added and none is changed.** A suspension is still the two events it always was
(`dep_status_events`: SUSPENDED, then ACTIVE); the days given back are the same `jobs.extend_until`
an Extend writes. What changed is what the two actions DO and how the screen names them. The card
has one **Change dates** button whose drop-down holds **Extend · Suspend · Resume · End early**
(Q1); each opens its own reason-and-dates box with a "now → after" line before saving.

- **Suspend — a day (or some days) is not possible, and the date work resumes is known.** The days
  are taken out and, by default (Q2), **done later**: the same number of working days is added after
  the present last day. Example: 8 · 9 · 10 Dec, 9 Dec not possible → 8 · 10 · 11 Dec, still 3 days.
  The other choice is **Drop it** → 8 · 10 Dec, 2 days, and the client value and credit follow the
  days as before. The engineer must be free on the day added and the contract still valid, or it is
  refused before anything is written.
- **Suspend — on hold, the client will give the new date.** Every remaining day from that date is
  taken off the plan and KEPT as "**N days to re-date**" (never "0 days" or "no dates"); the engineer
  is free at once (Q3). The card, the Call register row and the call page say "On hold · N days to
  re-date" with the way in to set the dates.
- **Resume** (only while on hold) asks for the date work resumes and gives every waiting day back from
  it: planned days on or after that date return by themselves; the others are added as working days
  after. The same engineer stays if free (Q3); if not, it is refused with the days named ("use Change
  engineer first").
- **Refused:** a suspension that touches no working day of the deputation; a day already worked and
  closed; a second suspension while one is recorded on or after that date; a deputation closed or
  ended early.
- **Extend** and **End early** work as before. A deputation called off before any day is worked is a
  cancellation — More → Assignment lifecycle → Cancel (unchanged).
- **Done by the other office (Q5).** A change made (not requested) on a deputation two offices share
  records which office made it (`dep_changes.by_office_id`) and is listed on the OTHER office's Home
  and pending tasks until somebody there opens the deputation (`seen_at`). Information only.
- **The site-posting sections (Q4)** — lifecycle, mobilization checklist and readiness, site register,
  activity timesheet, attendance approval — show only on a **Resident / site posting** (job type or
  call type). A suspension on an ordinary inspection no longer switches them on.

## Shifts and special-day rates — owner, 4 Dec 2026

No new status. Code: `lib/specialdays.php`.

- **Shift** on every deputation and every added engineer: Full day (default) · Day · Night
  (`jobs.shift`). Full day counts as a day shift.
- **One engineer, one shift a date** (answer 2 A): never Day and Night on the same date; never a
  Day shift the morning after a Night shift (`sp_rest_clash()` inside `inspector_day_fits()`, so
  allocation, change engineer, extend and add an engineer all refuse it, saying why).
- **Special-day multipliers** — night shift, weekly off (Sunday), public holiday (the office's
  holiday list): Settings (starting values, 1.0 = the same rate) → the quotation (`quotations.sp_*`)
  → the call (`calls.sp_*`, changed only by the office that raises the call). Every figure can be
  typed over; a figure on the call that differs from its quotation shows in yellow with both
  figures (owner: many TPI agencies quote 1.5× and do not charge it).
- **Credit** uses the same figures unless the issuing office changes them (`calls.cr_sp_*`,
  answer 1); they lock with the agreed credit (CR-03).
- A day that is both night and a holiday / Sunday takes the **higher** multiplier, never both
  (answer 3 A). Only prices per man-day / half man-day are multiplied; a man-month or lump-sum
  price already covers every day.
- A deputation keeps the figures copied on to it at allocation (`jobs.sp_*`, `jobs.cr_sp_*`).
  A change on the call flows to its **open** deputations; a closed one never changes; changing
  Settings or the quotation later never alters a call or deputation already made. Every change is
  in History (`SPECIAL_DAY_RATES`).

## New vendor on a portal request (`portal_requests.nv_status`) — owner, 8 Dec 2026

A client's "+ Add a new vendor" on the request form (`lib/portalvendor.php`). Nothing is written to the vendor register here.

| From | To | Who | Effect |
|---|---|---|---|
| — | **PENDING** | Client user with "Ask for a new job" | The vendor's name, GSTIN, address, contact, location are kept on the request, checked as staff check them; a duplicate of the client's own vendor is refused; a register-wide match is noted for our coordinator only. |
| PENDING | **LINKED** | Staff who may add vendors | "Use …": the request points at the vendor already on the register. Nothing is created. |
| PENDING | **ADDED** | Staff who may add vendors | "Add to vendor master" opens Directory → New filled in; when it saves, the client's address is added to the new vendor and the request points at it. |

LINKED and ADDED are final. The request's own status (NEW → ACCEPTED / CONVERTED / DECLINED) is unchanged; documents sent
with the request move to the call when the call is raised from it.

## Person leaving a deputation (`dep_relief.status`) — owner, 7 Dec 2026

One row per person leaving a long-term deputation (Resident / site posting), `lib/deprelief.php`.

| From | To | Who | Effect |
|---|---|---|---|
| — | **OPEN** | Edit jobs tick, deputation in their offices | Who, last day, why, and how it is filled: *Reliever from our own team* or *Recruit a new person*. The deputation's status becomes **Replacement required** (existing `REPLACEMENT_REQ`). *Recruit* raises a Replacement hiring request (SUBMITTED) waiting on the call's coordinator or the raiser's reporting manager. |
| OPEN | OPEN | That coordinator / manager | Approve → the hiring request is APPROVED and appears on Recruitment ("Deputation replacements — approved, to recruit") until a requisition is made from it. Refuse (reason required) → REJECTED; Operations puts a reliever on or cancels. |
| OPEN | **COVERED** | Edit jobs tick | Who takes over and from when (not the leaver); a RELIEVER line in the site history; the deputation returns to **Active** when nothing else is open. The engineer on the job itself is changed with the existing Change engineer / Re-assign. |
| OPEN | **CANCELLED** | Edit jobs tick | Reason required. A waiting or approved hiring request is withdrawn (CANCELLED) — refused if Recruitment has already opened a requisition from it (Recruitment closes that first). The deputation returns to **Active** when nothing else is open. |

COVERED and CANCELLED are final; nothing is deleted.

## Asset issue (`asset_issues.status`) — owner, 7 Dec 2026

`ISSUED` → `RETURNED` | `LOST` | `DAMAGED` (Return / write off, unchanged) · `ISSUED` → **`CANCELLED`** (new, owner's
answer 7 Dec 2026: "Cancel with reason"). Cancel is for a line entered by mistake; it needs a reason (at least a few
words), records who and when (`cancelled_by`, `cancelled_on`, `cancel_reason`), is written to History, and the line
stays in the register shown as *Cancelled (entered by mistake)*. Only an `ISSUED` line can be cancelled; nothing
leaves `CANCELLED`. Who: the tick "Issue, acknowledge, return and cancel assets" (`assets.manage`). There is no
delete: the old hidden `/asset-issue-delete` (no button, erased the row) is removed.

## Job

The real job lifecycle is driven by **`closed_flag`** (`ops.php:163`) +
**`report_approval`** (`ops.php:445`) + **`invoice_raised`** (`ops.php:428`). The rich
`jobs.stage` field (`JOB_STAGES`, `ops.php:32`) is **vestigial**: the only write anywhere
is `stage='CANCELLED'` (`tosrm.php:656`); it never advances through the intermediate stages.

```mermaid
stateDiagram-v2
  [*] --> Open : job-new allocates · is_coordinator_level (ops.php:5163)
  Open --> Closed : job-close · is_master OR ops.job.close OR job owner (R2), then business-rule blocks (ops.php job-close)
  Closed --> ReportPending : report produced at close → report_approval=PENDING (ops.php:5666)
  ReportPending --> ReportApproved : report-approve (approve) · can_approve_report (workforce.php:700-704)
  ReportPending --> ReportRejected : report-approve (reject) · can_approve_report (workforce.php:700-704)
  Closed --> Invoiced : job-bill/job-invoice · finance.reconcile/invoicing/master; needs Closed (ops.php:5514,5518)
  Closed --> Open : job-reopen · OM / BM / Admin / Master Admin, never its own engineer; reason; not invoiced (owner, 6 Dec 2026, J)
  Invoiced --> [*]
```

- **`job-close` is gated on who may close** (R2): Master Admin, the right `ops.job.close`
  (coordinators, branch / operation managers), or the job's own assigned engineer — for the
  form (GET) and the save (POST) alike — and then by the business blocks (deadline lock,
  bills on file, site check-in, open visit-days, final docs). Corrected 22 Nov 2026: this
  line used to say it had no permission check (Operations test book finding F-OP-06).
- Re-close is refused if already closed (`ops.php:5573`).
- **A terminated job closes without its final documents** (owner, 8 Nov 2026). The close
  gate that asks for the Final Inspection Report and Release Note (§WO-6,
  `job_final_docs_missing()`) does not apply to a job whose early end is **TERMINATED**
  (`jobs.billing_stop_kind`); closing it records `CLOSED_TERMINATED` in the job's activity.
  Completed-early and demobilised jobs still need both — **when ticked** (next point).
- **Closing without a report on file** (owner, 27 Nov 2026, decision 3 — step one). When no report
  is on file for a job — no report document written on it, no report link on the job or on a closed
  visit day, and none pasted on the close form — the close form warns *"No report is on file"* and
  the close is refused until a reason is given (at least 10 characters; `job_close_needs_report_reason()`).
  A job agreed with *No report* (NOREPORT) or one ended as TERMINATED is not asked. The job then closes
  as usual (`closed_flag=1` — **no new status**), with `closed_no_report_reason / _by / _at` kept on the
  job, *"Closed without a report — by …"* in its History, and no report date, TAT or report sign-off
  (there is no report to sign off). A report written on the job **afterwards** is accepted (as for any
  closed job), recorded in its History as *"Report … uploaded after closing without a report — by …"*,
  and the branch's Operations Manager is e-mailed (`job_report_added_after_noreport_close()`; docs/02 19ac).
  Blocking a late upload until a manager approves it (a new approval and a *Closed – report waived*
  state) is **not** built — a later step only if real use shows the need.
- **Release Note only when released; FIR except after an abortive visit** (owner, 28 Nov 2026,
  "as recommended"). A ticked Release Note is required at close only when the material was actually
  released — the latest report on the job (not a Release Note) says Accepted / Accepted with
  observations, or Released / Released with observations. Otherwise the job closes **without** it and
  the close form asks *"Why no Release Note?"* from the Masters list `job_no_rn_reason` (example labels:
  Abortive visit · Hold point not cleared · Rejected — not released · Balance activity pending · Other).
  The reason is chosen by itself when the record shows it: last visit day closed as *No inspection* →
  Abortive visit (its No-inspection reason is shown); report result Hold → Hold point not cleared;
  Rejected or release status Not released / Pending → Rejected — not released. Otherwise the person picks
  one and writes what is pending (at least 10 characters). A ticked Final Inspection Report stays
  required, except after an abortive visit. Kept on the job as `closed_no_rn_reason / closed_no_rn_note`
  and `closed_no_fir`, with *"Closed without a Release Note — …"* (and *"Closed without a Final Inspection
  Report — Abortive visit"*) in its History, and shown on the closed job page. **No new status**; who may
  close is unchanged; the Release Note for that material comes from the next visit or job. When no report
  at all is on file, the no-report reason above covers it (one reason, not two).
- **Final documents only when ticked** (TPIA Phase 1 / D7, owner 25 Nov 2026). The
  Final Inspection Report is asked for only when "Final Report" (`FINAL_REP`, or the
  `FIR` type) is ticked in the job's "Types of report required" (else its call's); the
  Release Note only when "Release Note" (`RN`) or "Inspection Release Note" (`IRN`) is
  ticked (`job_final_docs_wanted()`). Nothing ticked → nothing demanded. The company
  switch `require_final_docs_on_close`, the TERMINATED exit and the "No report" exit are
  unchanged. No new status. After any early end, visit days
  dated after the end date no longer hold the job open (`job_visits_open_days()`); days up
  to it still do. No new status.
- **Visit day (`job_visits.status`)** — one row per planned day of a multi-day job
  (§WO-8). TPIA Phase 1 (owner 25 Nov 2026, D8) adds one status, **NO_INSPECTION**:

  ```mermaid
  stateDiagram-v2
    [*] --> PLANNED : job_visits_sync() from the job's dates · or a new date when a day is moved
    PLANNED --> DONE : job-visit-close · the day's own report (or a link); none needed on a "No report" job
    PLANNED --> NO_INSPECTION : job-visit-no-inspection · reason from the editable list + note
    DONE --> [*]
    NO_INSPECTION --> [*]
  ```

  - **DONE** needs the day's OWN report (TPIA item 5): *one report per inspection
    day* / *daily* — a report on the job dated that day (and that day's engineer's);
    a periodic frequency — the report of the fixed period the day falls in; a job
    owing one report — any report on the job, as before. A **"No report"** job closes
    its days without a report (item 6). Who may: the job-visit-close gate (docs/02).
  - **NO_INSPECTION** (material not ready, postponed by manufacturer or client,
    cancelled by client, access refused, other — the `visit_no_insp_reason` list,
    editable in Masters). Same people as DONE. Keeps the planned date, the reason,
    the note, who and when; writes the job's History. Optional **new date**: a new
    PLANNED day carrying `moved_from` (and an `assignment_events` RESCHEDULE row) —
    the original day is never moved or deleted. No report is owed for the day, it
    does not hold the job open (`job_visits_open_days()`), and it is never billed
    (only DONE days earn a man-day).
  - Both end states are final: a closed day is never overwritten (closing it again
    is refused). A schedule change never deletes a DONE, NO_INSPECTION or moved day.
- **Deputation page — one Next-step card (owner, 29 Nov 2026).** The page shows one stage bar
  (Allocated → On site → Report → Closed → Invoiced) read from the same derived stage the
  register uses (`job_stage_key()`) plus `invoice_raised`, and a "Before this deputation can be
  closed" checklist built from the close gates above (`job_visits_open_days()`,
  `job_final_docs_missing()`, `job_bills_missing()`, the close deadline). Display only — **no
  status, transition or close rule changed.**
- **Inspection call — red-* boxes (owner, 28/29 Nov 2026, Q1).** A NEW inspection call needs
  client, business unit, activity code, type of inspection, received date, client's required date,
  shape of the engagement, unit rate and basis (`call_required_problems()`); an existing call is
  stopped only when one of those boxes is emptied. No new status.
- `report_approval`: `'' → PENDING` at close; `PENDING → APPROVED/REJECTED` via
  `report-approve` (`workforce.php:701-704`), gated by `can_approve_report` (master, the
  inspector's reporting manager, `workforce.report.approve`, or `ops.job.close`+admin/coord).

---

## Voucher

`vouchers.status` (`ops.php:217-225`) — **DRAFT → SUBMITTED → APPROVED → PAID**, with a
`reopen` back to DRAFT. A separate **month-freeze** overlay (`voucher_month_frozen()`
→ `cost_month_frozen()`, `costing.php:282`) locks *editing* regardless of status.
**No status was added** by the approval chain (branch batch R5, 16 Nov 2026): the chain
runs *inside* SUBMITTED, and a send-back returns to DRAFT.

```mermaid
stateDiagram-v2
  [*] --> DRAFT : find-or-create — your OWN claim for the period (anyone linked to a team member); nobody opens one for someone else (V2)
  DRAFT --> SUBMITTED : submit · the claimant only, within M days after the period; starts a new approval round
  SUBMITTED --> SUBMITTED : approve one level · the person (or delegate) at the current level · a level whose signer already signed an earlier one counts as signed
  SUBMITTED --> APPROVED : approve the LAST level · Finance (always last)
  SUBMITTED --> DRAFT : send back · whoever may sign the current level, reason REQUIRED
  APPROVED --> PAID : paid · Finance (offices it covers), Master Admin, Admin — never the claimant
  PAID --> DRAFT : reopen · Master Admin / Admin ONLY
  APPROVED --> DRAFT : reopen · Finance (offices it covers), Master Admin, Admin
  SUBMITTED --> DRAFT : reopen · Master Admin / Admin (approvers send back instead)
```

- **Periods (Expenses Phase 1, owner 17 Nov 2026 — E1).** A voucher is one person's claim
  for one **period**: weekly (Monday–Sunday), fortnightly (1–15, 16–end) or monthly — a
  company setting (`exp_claim_period`, default monthly). A period never crosses a month
  end; `vouchers.period_start` / `period_end` hold it and `month` stays the period's
  YYYY-MM, so the month freeze, the cost run and the reports read it as before. Every
  voucher made before periods existed is its whole month and keeps its lines and figures.
- **Lines come from closing the day (V1).** When the claimant closes a day on their own
  allocated job (job close, or their own visit day), its travel (usual km × rate) and
  per-day allowances become lines of the claim for that day's period, with job, client,
  site and date; bills (photo) and "no bill" lines (amount + note) are added to that day;
  fixed-per-month types are added once a month by themselves. Only the claimant adds,
  changes or removes a line, while DRAFT (V2). This is not a status change.
- **Deadlines (E4) — no new status.** A day's lines can be added or changed for **N** days
  after the day (`exp_day_deadline_days`), and the claim submitted within **M** days after
  its period ends (`exp_claim_deadline_days`); the owner's values are 8 and 8. After that the
  DRAFT is locked (like the month freeze). The claimant asks their **N+1**, who alone may
  reopen it with a reason — the existing *reopen to DRAFT*: it stays a DRAFT and is open
  again for M days (`deadline_open_until`), logged as `REOPENED` (level `DEADLINE`). A send-back
  also re-opens the correction window. Days and claims before the rules started
  (`exp_rules_from`) are never locked by them.
- **Paid (E6).** Finance enters the advance when it marks the claim Paid.
- **Actors (batch 2, owner 17 Nov 2026 — plan 29 Change 2, points 1–3, A, Q3).** Every
  individual raises, edits and submits **their own** voucher. Approving is the chain only.
  Reopen: an **approved** voucher by Finance (its offices) or the Master Admin / Admin; a
  **paid** one by the Master Admin / Admin only; nobody else — the Business Director and the
  Business Unit Head never reopen, and the claimant never reopens their own. **No status or
  transition was added**; only who may take the existing ones changed. Who may *see* a
  voucher (own + chain; Finance at its step; MA/AD all) is in `docs/02` footnote 3.
- **The chain (SUBMITTED → APPROVED)** — `lib/voucher_approval.php`. The levels and their
  **order** come from Admin → Approvals → Expense vouchers (Master Admin): reporting line
  **N+1 … N+4** (the claimant's "Reports to", then that person's, …), **role levels**
  (Business Director, Business Unit Head, Branch Manager, any custom role — any active holder
  covering the voucher's office signs, the first to approve), **Office Finance**, **Central
  Finance**, each needed above an amount the Master Admin sets (blank = always; never
  preset). Nothing is set when shipped; the default is **N+1, then Finance** (office
  Finance, else central Finance). Levels sign in the order set — the reporting line upwards,
  role levels wherever placed — and Finance signs last (office, then central). A shorter line
  stops at its highest person; no "Reports to", a role nobody holds for that office, or any
  level nobody can sign is signed by an administrator, who is warned. **No double signing:**
  a reporting-line or role level whose signer already signed an earlier level of this round
  counts as signed (an `ALREADY_SIGNED` row, "already signed at N+2"); never a Finance level.
  Each level signed is a row in `voucher_approval_log` for the current round
  (`vouchers.appr_round`); the voucher becomes APPROVED when the last required level signs.
  Who may sign each level is in `docs/02` footnote 3.
- **Send back (SUBMITTED → DRAFT)** — the owner's Q3: no "Rejected" status. The reason is
  mandatory, kept on the voucher (`sent_back_reason/_by/_at`, shown to the claimant until
  they resubmit) and in History. Resubmitting opens a new round, so **every level signs
  again** from N+1.
- **Vouchers already SUBMITTED before the chain** — round 0, no log rows: they start at the
  first level of the chain on their next action, with no conversion. A voucher with no
  recorded submitter (legacy) can be signed by anyone at the level except the claimant.
- **R5 fixed (earlier):** `reopen` checks the source status — a **PAID** voucher reopens only
  for the Master Admin / an Admin (batch 2; before: `is_admin_level`); APPROVED for Finance
  or an administrator; SUBMITTED for an administrator (before: coordinator level).
  **Segregation of duties** — the claimant and the submitter (`vouchers.submitted_by`) never
  sign a level, and one person signs one level of a voucher. Reopening clears the submitter
  and is recorded in History.
- **Paid (C3)** — Finance approves last and pays, so Finance marks Paid; coordinators no
  longer do.

---

## Enquiry (`crm_inquiries.status`) — it follows its quotation

Owner, 13 Nov 2026: *"Why inquiries does not have any pipeline or anything either like won or lost?"* —
answered **"Automatic Won/Lost"** and **"Only 'Dropped', with a reason"**. An enquiry is the register of
what a customer asked for; it gets **no pipeline of its own** (the lead and the deal have one). Its
outcome is read from its current quotations (`crm_inquiry_outcome()`), never typed.

```mermaid
stateDiagram-v2
  [*] --> OPEN : recorded (by hand, from a won lead, or imported)
  OPEN --> QUOTED : a quotation is raised for it
  QUOTED --> WON : one of its current quotations is ACCEPTED
  QUOTED --> LOST : every current quotation is LOST or EXPIRED
  LOST --> QUOTED : another quotation is raised and still out
  WON --> QUOTED : the accepted quotation is no longer current (a later revision is out)
  QUOTED --> OPEN : its only quotation is removed
  OPEN --> DROPPED : by hand — reason required; only while it has NO quotation
  DROPPED --> OPEN : reopened by hand
```

- **Automatic** (`crm_inquiry_sync()`): runs whenever one of its quotations records a change
  (`crm_log_change()`), when a quotation is created or accepted, when its own page opens, and for
  the whole register when the register opens (so older rows are corrected). Each change of outcome
  is written to the enquiry's history (`activities`, `INQUIRY`).
- **The received date cannot be in the future** (owner, 13 Nov 2026: "Inquiry received date in
  future must show a warning sign and shall not be recorded"). The form's calendar stops at today and
  shows a warning sign the moment a later date is typed; the save is refused with the reason, and so
  is a date that does not exist. Nothing is recorded.
- **Dropped** (`POST /inquiry-drop`): reason one of *We declined to quote* · *The client withdrew* ·
  *Duplicate enquiry* (`INQUIRY_DROP_REASONS`), with an optional note; who and when are stored
  (`drop_reason`, `drop_note`, `dropped_by`, `dropped_at`). Refused once any quotation exists — the
  enquiry then follows it; mark the quotation lost instead. **Reopen** (`POST /inquiry-reopen`) undoes
  a drop. Both are for whoever may already edit enquiries (`mod.inquiries.edit`) inside their branch.
- **The edit form no longer sets the status.** A new enquiry starts Open; saving keeps its status.
- **The register** shows what became of the enquiries in view (year, search, branch): enquiries,
  quoted, won (% of enquiries that became orders), lost · dropped, and the hit rate (won ÷ won + lost).
- Before 13 Nov 2026 the statuses were Open / Quoted / Dropped, set by a free dropdown, and an
  enquiry never learned whether its quotation was won.

## Quotation (`quotations.status`)

`QUOTE_STATUS` (`crm.php:129-138`) — **DRAFT, PENDING_APPROVAL, APPROVED, SENT, REJECTED,
ACCEPTED, LOST, EXPIRED**. `QUOTE_OPEN_STATES / PENDING / CLOSED` (`crm.php:140-142`) group
them for the §14 register views. A sent quotation is **immutable** — the way forward is a new
**revision** (`parent_id`/`rev`/`is_current`), which is a fresh DRAFT with its own approval.

```mermaid
stateDiagram-v2
  [*] --> DRAFT : quote-new / opp-create-quote · crm.quote.create/master
  [*] --> SENT : quote-external — a portal-lodged quote is registered SENT (or LOST), never ACCEPTED/APPROVED (20 Oct)
  DRAFT --> PENDING_APPROVAL : submit · the quote's editors or the person assigned · builds the chain from the rules
  REJECTED --> PENDING_APPROVAL : re-submit after correction · the earlier rejection stays in the history
  DRAFT --> APPROVED : submit when no approval is needed (D-03 "none") · or direct set by crm.quote.approve when no rule covers it
  PENDING_APPROVAL --> APPROVED : final chain step signed · step's approver, in branch scope, only while PENDING_APPROVAL
  PENDING_APPROVAL --> REJECTED : any level rejects, reason required · the chain ends there
  APPROVED --> PENDING_APPROVAL : retract before it leaves · quote_can_retract
  PENDING_APPROVAL --> DRAFT : a commercial or terms change on edit cancels the approval in progress (D-07)
  PENDING_APPROVAL --> DRAFT : withdraw to draft · the preparer only (crm_quote_is_mine), with a note, while not sent · open steps close as WITHDRAWN, approvers told (owner, 21 Nov 2026 — Sales Stage 4)
  APPROVED --> DRAFT : a commercial or terms change on edit cancels the approval (D-07)
  APPROVED --> SENT : send · crm.quote.send/master
  DRAFT --> SENT : send without approval — only when no rule covers its value and the company needs none (D-02/D-03)
  SENT --> ACCEPTED : the person assigned records the customer's yes (D-08) · lands client + wins deal + converts lead
  EXPIRED --> ACCEPTED : the same, after expiry · recorded as accepted-after-expiry
  SENT --> LOST : the person assigned, reason required
  DRAFT --> LOST : the person assigned, reason required (the deal died before it was sent)
  SENT --> EXPIRED : validity lapsed · crm_expire_quotes cron, no user
  SENT --> SENT : raise a revision (new rev, new DRAFT; this row is superseded and can no longer move)
  APPROVED --> APPROVED : "Create quotation" on a newer approved costing, choosing "Revise" — the same revise move from any live status (Draft, Pending approval, Approved, Sent, Expired, Rejected); new rev, new DRAFT at the costing's prices (owner, 15 Nov 2026)
  ACCEPTED --> [*] : final — no route moves it; Accounts registers the contract on the current revision
  LOST --> [*]
```

**Enforced at the server since 20 Oct 2026** (`crm_quote_transition_problem()`,
`lib/crm.php`): any move not drawn above is refused with a sentence saying why —
including DRAFT → ACCEPTED, ACCEPTED ↔ LOST, a typed EXPIRED / REJECTED / DRAFT,
any move of a superseded revision, and any approval step signed after the
quotation stopped waiting for approval. Before that date the diagram was
documentation only; the Sales audit (SA-01…SA-06) drove each of those moves
through the old code. Rule values are measured **before tax** (D-04). Every move
writes one line in the quotation's history (who, what, why).

- **Who signs when, inside PENDING_APPROVAL (owner, 14 Nov 2026: "top management or top approver shall
  approve the quote at last only whatever the level setup is").** The levels that may sign now are
  worked out by one rule (`appr_open_levels()`, also used by project costings): top management (a
  Business Director level, `APPR_TOP_ROLES`; without one, the highest level) signs last, after every
  other level; the other levels sign one after another or at the same time as Set up Sales says; at
  the same time, nobody signs before the people in the chain who report to them (People → reports
  to), and if a crossed setup would leave nobody able to sign, the whole group may. Only those levels
  are e-mailed and shown on their dashboard; each signature e-mails the levels it lets in. Taking an
  approval back also resets top management's later approval. No status or transition is added.
- **Withdraw to draft (owner, 21 Nov 2026 — Sales Stage 4, approved design pack).** A new move,
  PENDING_APPROVAL → DRAFT, for the person who prepared the quotation (the person it is assigned to,
  `crm_quote_is_mine()`), while it waits for approval and has not gone out, with a note. Its open
  approval steps are closed as WITHDRAWN (kept, never deleted); signatures already given stay on
  record until it is submitted again, which builds a fresh chain; the approvers it was waiting on are
  e-mailed; the history line names who withdrew it, why, and which levels had signed. A LOST mark
  still needs a draft or a sent quotation, so "withdraw it to draft first, then mark it lost" now
  has its button. `crm_quote_withdraw_problem()`, route `/quote-withdraw`, guard rail
  `tests/test_sales_stage4.php`.
- **One person, one level (owner, 27 Nov 2026, decision 1).** Inside PENDING_APPROVAL, whoever has already
  signed one level cannot sign another level of the same quotation — named, by role, as a cover or by
  escalation; a level left with nobody is opened at once to the level above (the D-11a escalation, reused)
  or, with nobody above, to the Master Admin. The same holds for a project costing's levels and for a
  recruitment approval request's levels (docs/02 19ac). No status or transition is added.
- **Send again (owner, 27 Nov 2026, QP-10).** A SENT quotation can be e-mailed to the client again from the
  company mailbox. It is not a move: the status stays SENT and History records who sent it again, to whom.
- **APPROVED → SENT by hand (14 Nov 2026).** Someone with `crm.quote.send` who sends the quotation from
  their own mailbox ("Open in Gmail" or the Outlook .eml) presses "✓ I have sent it — mark sent": the
  same APPROVED → SENT move, follow-ups start, and the client is not e-mailed again by the system. Not
  a new transition.
- **A revision is worked on one screen (owner, SAL-186, 14 Nov 2026: "if revision is raised at any stage,
  it must open the quote … with all the tabs … if there is any change in costing due to revision same shall
  be opened from the same screen no back and forth").** "Revise" opens the revision's edit screen with every
  tab and a **Costing** tab: the revision's own costing (its automatic copy, `… Rev 01`), its roles and
  prices, "✎ Change the costing" (the costing opens over the quotation and stays open while it is saved and
  submitted; closing it refreshes the tab) and "⇣ Take the costing's prices into the line items"
  (`pc_quote_line_rows()`, the same rule as "Create quotation"; saved with the quotation). No status or
  transition is added.
- **Assigned work (option C, 14 Nov 2026)** — who may move an enquiry or quotation is narrowed to its
  assignee and the people above them; the moves themselves are unchanged (see docs/02).
- **Immutable once SENT / sent_at set** (`quote_is_locked` `crm.php:959-973`) — not even the
  master edits it; only a revision moves forward (`canRevise` bypasses the lock, `crm.php:1498`).
- **Validity → EXPIRED** (Module 03): a SENT quote past `sent_at + validity_days` is stamped
  `EXPIRED` by the `crm_expire_quotes()` cron (`cron.php`); `validity_days=0`/blank never
  expires; a quote that became a contract is skipped. `quote_validity()` is the read-only
  computation; expiry never blocks accepting or revising. EXPIRED is its own closed state,
  counted separately from LOST.
- **Approval segregation** (Module 03): when an active `quote_approval_rules` row matches the
  amount/BU, the direct `quote-status → APPROVED` path is routed through the chain
  (`crm_quote_needs_chain` / `crm_quote_chain_satisfied`); a master may override, logged as a
  bypass. When no rule matches, the company's own answer decides (owner's rule D-03,
  setting `quote_unmatched_approval`): the **highest level's** approvers (the default,
  the owner's answer of 20 Oct; with no levels at all, any approver), **any** approver
  (the behaviour before 20 Oct), or **none** needed (it may be sent straight from DRAFT). Matching uses the value **before tax** (D-04).
- **Closed unlock** — ACCEPTED/LOST are locked; a time-boxed unlock is granted by the master
  only in answer to a `quote_edit_requests` row (`crm.php:1007`, `quote_is_locked` 968-971).
- **On acceptance the outcome propagates back up the funnel** (Field #8): the sync lands the
  client on the master (`quote_land_on_client`), wins the linked deal (`opp_move` → the pipeline's
  WON stage), and — when the quote was raised straight off a lead (`quotations.lead_id` set), or is
  linked to a deal that itself came from a lead — **converts that lead**
  (`lead_convert_on_quote_win`, `leads.php`): lead `OPEN → CONVERTED` with the customer,
  `converted_partner_id` and `converted_at` stamped, and the deal filled with the customer. No
  duplicate customer or inquiry is created (both already exist by acceptance time). A lead already
  `CONVERTED`/`LOST` is left alone (idempotent), and the whole propagation is best-effort — it
  never blocks the acceptance it rides on.
- **Which levels a quotation needs — the escalating chain** (owner's decision, 24 Oct 2026, test
  book SAL-003): a quotation is signed by the approval level its before-tax value falls in **and by
  every level below it**, in order (Branch Manager to ₹5,00,000, Marketing Manager to ₹25,00,000,
  Business Director above: a ₹30,00,000 quotation is signed by all three, a ₹2,00,000 one by the
  Branch Manager alone). A value on a shared boundary belongs to the lower level only. Levels that
  could apply to the same quotation may not overlap, and a higher range needs a higher level number
  — both refused at the save, in plain words (`crm_approval_band_problem()`). Project costings follow
  the same chain. No status or move is added; the steps are the same approval steps as before.
- **A level for one business unit** (owner, 12 Nov 2026 — an Industrial-only Level 4 was never
  reached): it applies when the quotation's primary business unit **or any of its lines** is that
  unit (`crm_quote_units()`), and its step goes to — and may be signed only by — the people over
  **that** unit (`quote_approvals.sbu`), even on a quotation whose primary unit is another. A
  quotation saved with no primary unit takes the unit of its biggest line, noted in its history.
  The quotation shows who comes after the person it is waiting with ("Then: …").
- **Waiting approvals follow a changed approver — every approval** (owner, 12 Nov 2026: "the pending
  quote must now show to Y not to the X automatically. This shall be the case to every approval").
  A step copies who approves when the item is submitted. When an approval setup changes who
  approves — another role or another named person — every step of that level **still PENDING**
  moves to the new approver at the moment of the save, with a line in the item's history; steps
  already approved, rejected or cancelled are never changed. This applies to: quotation and
  project-costing levels (`crm_level_reroute_pending`, steps remember their level in `rule_id`),
  recruitment approval levels (`appr_level_reroute_pending`: hiring requests, requisitions, offers
  …), deal stage gates (`gate_reroute_pending`), and report approvals — both a report rule's
  approver and an inspector's mapped approver (`idems_rule_reroute_pending`,
  `idems_map_reroute_pending`). An approver picked on a report itself is kept. No status or move
  is added; the step stays PENDING.
- **Approval steps sign in order** (owner's D-05, 20 Oct 2026): a level-2 step is refused while any
  level-1 step is still pending. A step waiting longer than the days set in Set up Sales
  (`quote_approval_escalate_days`) is opened to the next level's approvers as well (D-11a); a
  delegate may sign for an approver who is away. Neither adds a status or a move.
  **Owner, 21 Oct 2026 — "simultaneous approval":** Set up Sales asks *"When a quotation needs more
  than one level, how do the levels approve?"* (`quote_approval_mode`: one after another — default ·
  all at the same time). At the same time, every level is asked at once and may sign in any order;
  the quotation is APPROVED when all have signed; escalation does not apply (all are asked), and
  taking one approval back does not reset the others. Project costings follow the same answer.
  *Since 14 Nov 2026, in either answer, top management signs last and nobody signs before the people
  in the chain who report to them — see "Who signs when" below.*
- **When no approval is needed** (owner, 21 Oct 2026): a quotation goes DRAFT → APPROVED on submit,
  with the reason in its history, when the company has **no approval levels at all** (*"no approval
  chain → top management is not required"* — it used to wait for "anyone who may approve"), or when
  it was **made from an approved project costing at that costing's prices** (*"skip the second
  approval"* — the levels already signed the costing; a changed price is approved again), or when no
  level covers its value and Set up Sales says none is needed (D-03). `crm_quote_needs_approval()`.
- **A man-month quotation stands on an approved costing** (owner's D-11 A, 20 Oct 2026): the moves
  to PENDING_APPROVAL, APPROVED and SENT, and each approval signature, are refused while a quotation
  with a man-month line has no linked project costing in APPROVED (any revision's link counts),
  unless the company answers "the costing is optional" in Set up Sales (`quote_manmonth_costing`).
  A save that changes such a quotation's prices away from its costing is allowed only to its creator
  (or a master), with a note, written in its history. No status or move is added.
- **The contract-review checklist holds the moves towards the customer** (owner's D-10, 20 Oct
  2026): when the company requires every point (`preorder_checklist_require`), the moves to APPROVED,
  SENT and ACCEPTED, and every approval signature, are refused until every point is ticked or the
  checklist is waived. Submitting for approval is not held — the approver reviews it. A revision
  starts unticked and unwaived; an accepted, lost or expired quotation's checklist no longer changes.
  No status or move is added.

- **Draft copies and the Word copy (owner, 24 Nov 2026, Q-05 — "Yes as per recommendation").**
  Downloading changes no status. Until a quotation has cleared its approval (`crm_quote_doc_cleared()`:
  APPROVED, SENT or ACCEPTED; LOST / EXPIRED after it had cleared; or a DRAFT / REJECTED one the
  company's rules let go out with no approval — the same test the Send button uses), its PDF carries
  a large "DRAFT — NOT FOR CLIENT" on every page and its file name ends "-DRAFT"; the approved copy is
  unchanged. The editable Word copy is offered only once it has cleared, and only to holders of
  `crm.quote.send`. Every PDF and Word download writes one line to the quotation's History and its
  activity record (who, when, format, draft or approved copy). "Send from my mailbox"
  (`quote-compose`) is refused before it has cleared, like `quote-status → SENT`.
- **Unsigned drafts, superseded revisions, and an unchanged Save (owner, 26 Nov 2026 — "go ahead
  and fix everything as recommended").** No status or move is added.
  - A copy that has not cleared prints **"Unsigned draft"** where the authorised signatory's
    signature goes; the signature image is printed only on a cleared copy.
  - An earlier revision (`is_current = 0`, `crm_quote_superseded()`) prints **"SUPERSEDED — see
    Rev NN"** on every page (NN = the current revision) and its file name ends "-SUPERSEDED"; its
    Word copy and "Send from my mailbox" are refused (status moves on it were already refused).
  - **D-07 unchanged, made exact:** saving the edit form cancels an approval only when the commercial
    terms really change. The terms compare as text (line breaks and spaces at line ends do not count),
    the edit form no longer fills the company's standard terms into a quotation saved with none, and a
    quotation made from a project costing or a deal starts with the standard terms like one made on
    the form. Before this, an unchanged Save on such a quotation put an APPROVED one back to DRAFT.

## Project costing (`project_costings.status`)

Statuses as they have always been in the code (`PC_STATUS`, `lib/projcosting.php`); the moves were
unrestricted until 20 Oct 2026 and are now enforced by `pc_transition_problem()` (owner's D-11 B).

```mermaid
stateDiagram-v2
  [*] --> DRAFT : created — tagged with an enquiry, lead, deal, quotation or requisition (author recorded by id)
  DRAFT --> SUBMITTED : submit — at least one role; builds its approval levels
  REJECTED --> SUBMITTED : submit again — levels rebuilt
  SUBMITTED --> SUBMITTED : a level signs — the next level now waits
  SUBMITTED --> APPROVED : the last level signs — never its author
  SUBMITTED --> REJECTED : send back — a reason is required
  SUBMITTED --> DRAFT : reopen (withdraw)
  APPROVED --> DRAFT : reopen — the approval is withdrawn
  REJECTED --> DRAFT : reopen
```

- **Every move is written down, and "Create quotation" waits for APPROVED (owner, 13 Nov 2026:
  "we must have a trail that who has created the costing, who has approved and what is pending").**
  Each move above is recorded on the costing's own history (`pc_trail()` → `activities`,
  `PROJECT_COSTING`): created, submitted (with every level and who it waits for), each level signed
  (by whom, with its reference), sent back (by whom, and the reason), reopened, and the quotation
  made from it (by whom). A resubmission rebuilds the levels, so earlier rounds survive only there.
  The page shows the trail — prepared, submitted, each level, fully approved, quotation — and what it
  waits for now, by name; the full history is at its foot. "Create quotation" is drawn only when the
  costing is APPROVED; before that the page says what it waits for. (The route already refused a
  quotation from anything but an APPROVED costing — the button merely matched it.) No status or
  transition is added; with "all levels at the same time" (Set up Sales) the levels still sign together.
- **"Create quotation" asks: revise, or new (owner, 15 Nov 2026).** When the costing's enquiry, lead or
  deal (else the same client) has a live quotation, the person chooses: revise it — its next revision is
  made at this costing's prices and linked to this costing, the earlier revision and its costing stay as
  they were — or make a separate quotation, which its history records beside the live ones. No status is
  added; revising uses the existing revise move. Every quotation's history starts with who created it.

- **Tagged and levelled (owner, 20 Oct 2026):** *"tagged with that inquiry or lead … approval level as
  of quotation shall be applicable."* A new costing must be tagged with what it prices — an enquiry or
  a lead (which fill in customer, branch, business unit and title), or the deal, quotation or
  recruitment requisition it was made from. Submitting writes one `project_costing_approvals` row per
  level a **quotation** of the costing's sell value (before tax) and business unit would need — the
  levels on Set up Sales, in order; each level goes to the people over the costing's branch and
  business unit (`crm_role_approvers_for()`), never its author. With no levels set up: one step,
  anyone who may approve. A costing submitted before this has no rows and is approved as before.
  Sending back closes the round; reopening deletes it. No new status.
- A quotation is drafted from a costing only when it is APPROVED; the quotation belongs to the person
  who drafted it and carries the costing's enquiry, lead and business unit.
- Reopening an APPROVED costing clears who approved it and when, and writes a line in its quotation's
  history; that quotation cannot move forward again until the costing is approved again.
- **A salary break-up from the CTC, and one save for the page (owner, 13 Nov 2026).** On a role,
  "Quick start" builds the cost heads from one figure — what a person costs the company
  a month — using the company's own salary components (Recruitment → Compensation setup: Basic as a %
  of CTC, what follows Basic, the balancing component), solved by the same engine as the offer letter
  (`comp_solve_from_ctc` → `pc_heads_from_ctc`). Earnings become salary heads and employer contributions
  statutory heads; employee deductions are not a company cost and are left out. The heads add up to the
  CTC exactly and stay editable; the margin typed beside it sets the rate as before. No percentage is
  defined in the costing itself. **Either button on the page saves both boxes** — "Save settings" also
  saves a role being typed, "Add / Save role" also saves changed settings (`pc_settings_save`,
  `pc_role_save`); a role that cannot be saved is kept on the page. Nothing here changes a status.
- **The other way round — from the rate the client pays (owner, 13 Nov 2026: "both ways, but the
  screen shall not be very confusing").** Quick start asks one question — "I know the CTC" or "I know
  the rate the client pays" — and shows only that direction's box. The second takes the rate (for the
  sheet's unit: a man-month, a man-day, or the lump sum) and the margin wanted, and works back through
  the costing's own loadings and negotiation padding to the CTC the company can afford
  (`pc_ctc_from_rate`, which is `pc_line_calc` read backwards), then builds the same break-up from it.
  The CTC is rounded down to the rupee so the margin is never under the one asked; the role's fixed
  rate is set to the client's rate. When margin and loadings leave nothing for the pay it says so and
  builds nothing. Same gate (`pc_can_edit`), no new permission, no status.
- **How the price is built (owner, 13 Nov 2026: "is that considered in our costing or not? … why
  costing of manpower is not included in it").** The loadings box holds only what is added ON TOP of
  the manpower cost; the manpower cost itself comes from the roles. "How this price is built"
  (`pc_buildup()`), at the top of that box, lays the costing's own sum out in rupees: manpower cost
  (+ one-time costs) + each loading = your cost; + your margin = price before negotiation; +
  negotiation padding = price quoted. It is the same arithmetic as `pc_line_calc()` added over the
  roles, so its last line is always the costing's Project revenue. Display only — nothing is stored.
- **A costing stays with its quotation once the quotation is out (owner, 13 Nov 2026: "Once contract
  is made the costing shall not be unlinked" — "once won and/or has a contract", and from the moment
  it is sent: "that's the perfect thing").** `project-costing-attach` refuses to unlink or move a
  costing whose quotation has gone to the client (Sent), has been won (Accepted) or has a contract,
  and one whose deal is Won, has gone to Accounts or has a contract (`pc_unlink_block_quote`,
  `pc_unlink_block_deal`). The quotation and deal pages show "🔒 Stays linked — …" in place of
  "Unlink". Before that point unlinking is allowed and logged as before. To change the figures after
  that, raise a revision. This adds no status and no transition; it only closes a door.
- **Locked from the moment its quotation goes for approval (owner, 14 Nov 2026: "Even when the quote
  is approved still costing can be unlocked" — chose "Lock from: quote submitted for approval" and
  "Revision makes a new costing").** A costing prices the revision it is linked to and the later
  revisions that have no costing of their own (`pc_quote_lock_reason()`). Once any revision it prices
  is PENDING_APPROVAL, APPROVED, SENT, ACCEPTED or has a contract: `APPROVED → DRAFT` ("Reopen as
  draft") is refused and not offered, a DRAFT costing cannot be edited (`pc_locked()`), and it cannot be
  unlinked. Before that point nothing changed. The unlink lock of 13 Nov now also starts at approval.
- **Who may reopen an approved costing, and the send-back (owner, 14 Nov 2026: "Costing once approved
  shall not be able to open as a draft by who has prepared it. It shall be only the highest authority
  who has last approved it" — "Any one at Z level who is delegated his work or designation above Z" —
  "If Z rejects … notification shall be sent to the Y" — "Dashboard and email" — "Yes everyone
  approves again").** `APPROVED → DRAFT` (reopen) is allowed only to the approver of the highest level
  that approved it (Z, kept by id: `project_costing_approvals.acted_by_id`) — and, when Z is away, to
  someone Z has delegated quotation approvals to or someone above Z in Z's reporting line. Nobody
  else: not a colleague at Z's level without a delegation, not the Master Admin, never the preparer
  (`pc_can_reopen_approved()`; owner, 14 Nov 2026: "only the highest level approver can open the
  costing. No one else"). `SUBMITTED → REJECTED` (send back)
  now tells the preparer (to revise) and every approver who had already signed that round, by e-mail
  and on their dashboard until it is resubmitted (`pc_sendback_people()`, `pc_sent_back_for_me()`).
  A REJECTED costing is open for its preparer to revise, as before; resubmitting rebuilds every level,
  so all approve again. No status or transition is added.
- **The levels are shown before submitting (owner, 14 Nov 2026: "Yes, show the levels before submitting
  the costing").** A DRAFT or sent-back costing with roles shows "When submitted it goes to — value ₹…
  before GST" and the levels with who holds each (`pc_preview_levels()`: the same steps
  `pc_build_approvals()` writes, worked out without writing). It follows the value as roles change;
  the levels are fixed at submission. A display only — no status or transition.
- **Basis per role (owner, 14 Nov 2026: "Basis shall be per role").** Each role carries its own basis
  (`project_costing_lines.basis`: LONG man-month, DAILY man-day, FIXED lump sum); the costing's basis
  is the default for new roles and for roles saved before (blank). A role's cost heads, quantity, rate,
  revenue, quotation line unit, hiring request and requisition all use the role's basis
  (`pc_line_basis()`). Not a status — no lifecycle change.
- **Each figure typed once (owner, 14 Nov 2026: "Duplicate entries are not at all good for the user").**
  A role's price is set in one Price box: "Cost + my margin" (the rate follows; no fixed rate kept) or
  "The client's rate is fixed" (the client's rate is typed once, as the client pays it; the rate kept,
  `rate_manual`, is that rate before the costing's negotiation padding, so the quoted rate is exactly what
  was typed). One margin box, one quantity box. The costing has no "Default basis" box any more: each role
  chooses its basis, and a new role starts with the basis of the last role saved (`project_costings.basis`
  now records that; older roles without a basis are given the costing's basis first, so they never change).
- **SUBMITTED → DRAFT ("Reopen as draft") is its preparer's only (14 Nov 2026)** — approvers use Send back
  (SUBMITTED → REJECTED) with a reason. The top of a submitted costing lists every level in signing order,
  with designation, names and where each stands (`pc_levels_status()`); the submit message lists them too.
  No status or transition is added.
- **A revision gets its own costing — automatically, as the costing's next Rev (owner, 14 Nov 2026:
  "once the quote is revised … it shall be editable"; then "Yes" to making it automatically, and
  "when the costing is revised it must have a revision number starting from Rev. 01, 02 etc.").**
  When a quotation is revised (`quote-revise`) and the costing that priced the earlier revision is
  locked by it (gone for approval or beyond), the costing is copied at once — every setting and role —
  as a new DRAFT costing linked to the new revision (`pc_copy_for_revision()`), with the **same number
  and the next revision**: `… Rev 00` → `… Rev 01` → `… Rev 02` (`project_costings.base_code`, `rev`).
  It is prepared by whoever revised, so they cannot approve it (D-11 B). The original stays untouched
  as the record of the earlier price; both histories record the copy, and the costing page lists every
  revision with a link. The revision is priced by its copy (`crm_quote_costing()`), so a man-month
  revision goes forward once that copy is approved — whatever the revision was for. The copy is made
  only when the person revising holds the costing edit right (`pc_can_edit()`); otherwise, and for
  revisions raised before this, "✎ Change the costing for this revision" (`POST /project-costing-revise`)
  makes it on demand, as before. A costing that is not locked (still a draft) is not copied — it is
  changed in place. No status or transition is added: the copy is a new costing starting at DRAFT.
- **The costing number (owner, 14 Nov 2026: "every costing must have a unique number showing quote,
  client etc. … including the year date and month").** A new costing is numbered
  `BRANCH/PC/FY/MM/NNNN Rev 00` — e.g. `AHM/PC/2026-27/11/0007 Rev 00`: the office code (GEN when no
  office), "PC", the financial year, the month it was made, and a running number per branch per
  financial year (`pc_new_number()`). The number never changes; the client, the quotation (with its
  revision) and the enquiry are shown beside it on the page and the printed sheet (`pc_ref_words()`)
  rather than inside it, because a costing is often made before its quotation and its client can be
  picked later. Costings made before keep their old number (`PC-00012`); their revisions become
  `PC-00012 Rev 01`, `Rev 02` … Not a status — no lifecycle change.
- **Margin warning (owner, 14 Nov 2026: "warning for both high and low margin … + or - 10% … what is
  set").** A role whose margin is more than 10 percentage points above or below its target margin is
  flagged — on the roles table, in a box at the top of the costing (seen by the preparer and every
  approver who opens it) and live in the role editor (`pc_margin_check()`, `pc_margin_flags()`,
  `PC_MARGIN_BAND = 10`). The margin is read at the price **before** the negotiation padding (the
  padding is there to be given away). A role with no target margin is not checked. A warning only — it
  never stops a save, a submission or an approval. No status or transition.
- **Flexible cost heads (owner, 9 Nov 2026):** a role's cost build-up is a list of heads
  (`project_costing_lines.spec`, worked out by `lib/costing_heads.php`) — each an amount (the box is a
  calculator), a % of other heads (with an optional "counted up to" cap on the base and an optional
  "applies only up to" limit), quantity × rate, or a formula; entered per month, per day, per year or
  one time; grouped as salary / statutory / other cost; with a remark. Figures are kept monthly and
  shown in the sheet's unit, using the role's working days in a month; a one-time head counts once
  per person. The **salary** heads are the requisition's wage. Heads are copied from the dated
  library when added, so a later library change never alters a costing; a role saved before this keeps
  its old amounts until it is edited. Edits follow the costing's own lock (DRAFT / REJECTED only).
  No new status.
- **Recruitment from a costing (owner, 9 Nov 2026):** offered only when the costing is **APPROVED**
  **and** a revision of its quotation is **ACCEPTED** by the client (`pc_hire_gate()`); before that the
  costing page shows why, and the buttons are not there. Each role carries its **number of people**
  (`project_costing_lines.headcount`). *Raise hiring request* (one role, or every role) creates a
  **DRAFT** hiring request filled from the costing — role, people not yet asked for, client, branch,
  site, quotation and costing numbers, and the budget (loaded cost per person, billing rate, margin,
  duration, one-off) — linked by `hiring_requests.costing_line_id`; it then follows the hiring-request
  lifecycle below unchanged. A role can never be asked for more people than were costed (live
  requests plus requisitions raised directly). The requisition raised from such a request takes the
  costing's rate, margin and cost build-up as its budget (`pc_requisition_from_hreq()`). Where the
  workspace allows requisitions without a hiring request, *Requisition directly* is offered under the
  same rule, for the people not yet asked for. No new status.

---

## Lead (`leads.status`) and opportunity (`opportunities.status`) — closing and reopening

The stages are configurable per pipeline; the **status** follows the kind of stage
(`OPEN` · `WON` · `LOST`). Leads also have `CONVERTED` (a won lead becomes a customer and an
enquiry). Reopening is the owner's rule D-22 (20 Oct 2026, "Yes").

```mermaid
stateDiagram-v2
  [*] --> OPEN
  OPEN --> OPEN : move between open stages
  OPEN --> LOST : lead — the responsible person only, a listed reason AND remarks (owner, 20 Oct 2026)
  OPEN --> CONVERTED : lead — convert (a WON stage means convert)
  OPEN --> WON : deal — move to a WON stage
  LOST --> OPEN : reopen — a manager, with a reason, back to the stage it left (D-22)
  WON --> OPEN : deal reopen — a manager, with a reason, only while it is not yet an order or contract (D-22)
  CONVERTED --> [*]
```

- **A manager** is `leads_can_reopen()`: `mod.leads.edit`, `crm.quote.approve`, or a master of leads.
- **A won deal closes its lead** (owner, 12 Nov 2026 — a lead whose deal was won still showed Open /
  Qualified): moving a deal to a WON stage moves the lead it came from `OPEN → CONVERTED` (the existing
  transition) — to the deal's customer when it has one (no second customer or enquiry), otherwise by
  the ordinary conversion (`lead_close_for_won_deal`). Leads whose deal was won earlier are closed the
  next time the lead or the board is opened. No status or transition is added.
- **Plain words on screen** (owner, 12 Nov 2026 — *"terms like converted are unable to understand by
  any simple user"*): `CONVERTED` is shown as **"Won — customer"**, the convert screen reads *"They
  said yes — make {company} a customer"*, and new industry pipelines name their WON stage
  "Won — customer". Labels only — the status codes and transitions above are unchanged. The
  enquiry a won lead raises is assigned to the lead's owner (a typed owner name is matched to its
  login, else the person pressing the button) and carries the lead's branch, else that person's
  (`lead_enquiry_assignee`), so the register never shows it with nobody or no branch (SAL-016).
- **The lead page shows one next step** (owner, 12 Nov 2026): a three-step bar — talk to them,
  send a quotation, their answer — with one main button for where it stands. Stages, working it as a
  deal and the direct "they said yes" are optional and sit under "More". A quotation made from a
  lead sits under that lead (trail and Back return to the lead). No permission, status or
  transition is added.
- **The leads board's won and not-pursued columns** (owner, 12 Nov 2026 — *"the top KPI shows 2
  converted but the card shows none"*): the board drew OPEN leads only, so those columns were always
  empty. They now hold the leads closed in the chosen year, placed by **status** (`CONVERTED` → the
  pipeline's first WON stage, `LOST` → its first LOST stage — a lead won from an open stage keeps that
  stage id), at most 30 cards each with "+N more — see the list". The "Won" card counts the same
  year. **Open leads carry forward** (owner's decision, 12 Nov 2026: *"No open leads may be hidden for
  the new year"*): the board shows the open leads created in the chosen year **and** those created
  in earlier years that are still open, each marked "↻ Carried forward from FY …"; "Only leads created
  in FY …" hides the carried ones, and the board then says how many it is not showing. A lead created
  after the chosen year never appears on that year's board. The Open cards follow the same choice and
  say so. Display only.
- **A lost lead is not converted** — it is reopened first (it used to convert straight from LOST).
- A reopen is written in the record's history with who, the reason and why it had been closed,
  and adds a stage-history row; the lost reason is cleared so it no longer counts as lost.
- **Marking a lead lost** (owner, 20 Oct 2026: *"the responsible person must mark as lost with a
  valid reason and remarks"*): only the lead's owner (`lead_can_mark_lost()`; a lead nobody owns —
  anyone who may edit leads; a master always), with a reason from the lost-reason list **and**
  remarks, on the lead and in bulk alike (`lead_lost_problem()`). The bulk action used to fill in
  "No response" with no remarks.

### D3 — a deal reaches the quotation stage only with a quotation (owner, 21 Nov 2026, findings J4-02)

No status or transition is added: this is a **condition on the existing OPEN → OPEN stage move**. A deal moves to its funnel's **quotation stage, or any later OPEN stage**, only when a quotation is on the deal (`opp_quotes()` — linked, or raised off its lead), **or** the person ticks **"Sent outside EXAACT"** and writes why (kept in the deal's history). Moving to Won or Lost, and to stages before the quotation stage, are unchanged. **Which stage** is not a stage name: each industry template marks its own quotation step (`'quote'` in `INDUSTRY_TEMPLATES` — e.g. Quotation sent 50 %, Offer submitted 55 %, Proposal sent 45 %, Tender submitted 30 %; none for staffing or real estate), and a funnel's quotation stage is its first OPEN stage whose chance of winning reaches that step's (`opp_quote_stage()`), using the funnel's own template, else the company's industry, else the general template. Sending a quotation moves the linked deal forward to this same stage (unchanged behaviour, now the same rule). The approval replay of a stage gate is not asked again. Guard rail `tests/test_owner_decisions_d1_d3.php`.

### Lead reassignment request (`lead_reassign_requests.status`) — owner, 20 Oct 2026

*"Reassigning shall be done only after manager approval."* Giving a lead that **already has an
owner** to someone else is a request unless the person doing it is a manager over that lead.
The lead keeps its owner until the request is approved. Allocating a lead **nobody owns** is not
a reassignment and needs no approval.

```mermaid
stateDiagram-v2
  [*] --> PENDING : someone who is not a manager over the lead asks, with a reason
  PENDING --> APPROVED : a manager over the lead approves — the lead changes hands
  PENDING --> REJECTED : a manager rejects, with a reason — the lead stays
  PENDING --> CANCELLED : the lead closed or changed hands meanwhile, or a manager reassigned it directly
  APPROVED --> [*]
  REJECTED --> [*]
  CANCELLED --> [*]
```

- **A manager over the lead** (`lead_user_is_manager_for()`): the current owner's reporting
  manager (Reports to), or someone with sales-manager authority (`mod.leads.edit` or
  `crm.quote.approve`, as D-22) whose data scope covers the lead's branch and business unit;
  a master always. Such a person reassigns directly, with a reason kept in the history.
- The person who asked never decides it (unless a master). One request per lead at a time.
- Decided from **Approvals** (`/approval-lead-decide`) — the approving manager needs no right to
  open the lead register — or on the lead itself when they can open it.

## Customer trade block — the owner's rule D-12 (20 Oct 2026)

Not a lifecycle of its own: it reads the customer's two existing status fields and
adds **no new status**. A customer whose `business_partners.status` is
**BLACKLISTED, INACTIVE or ON_HOLD**, or whose `hold_status` is **HOLD or BLOCKED**,
gets **nothing new** (`partner_trade_block()`, `lib/ops.php`): no enquiry, no
quotation, no submission, approval, sending or acceptance of one, no contract, no
work order (from the form, from a won deal, or from "Accept & raise the call" on a client's portal request — DEF-FLOW-007, branch batch P5; the request stays open), no job. A quotation may still be
marked **lost**. Invoices for work already done, payment reminders and receipts
are untouched — that is the "payment reminder" the owner kept. A person unblocks
them: a manager clears the hold under **Client holds**; someone who may edit the
client record sets the status back to Active. Before this rule, BLACKLISTED and
INACTIVE stopped nothing, HOLD only warned, and BLOCKED stopped only a
non-manager's quotation or work order.

**One list (owner, 29 Nov 2026 — OA-04, release 2).** The hold offers only **On
hold** now; "Blocked" is no longer made (asking for it gives an ordinary hold). A
client already stored as BLOCKED keeps that value and its reason — nothing is
rewritten — reads "On hold" everywhere, and is refused new work exactly as above.
The customer status list is unchanged: Prospect · Active · Inactive · On hold ·
Blacklisted. No status is added.

---

## Contract opening (`partner_contracts.open_status`)

`CONTRACT_OPEN_STATES` (`contracts.php:462-467`) — **PENDING, OPEN, REJECTED, CLOSED**.
A deliberate two-signature model: **endorse** (a manager) then **approve** (the branch
manager), with segregation enforced (approver ≠ endorser unless master).

**A contract's value is BEFORE GST** (owner, 20 Nov 2026 — Sales pack A2: "No GST inclusion in
contract value"). When it is registered from a quotation the value offered is the quotation's
subtotal (a ₹10,00,000 + 18% quotation gives a ₹10,00,000 contract, not ₹11,80,000); a client PO
named on it gives its own value, typed before GST, and a PO filled from a quotation's lines takes
the lines' amounts before GST. GST is added on each invoice. Contracts registered before this
date keep the value they were registered with (never rewritten).

**Whose GST registration** (owner, 20 Nov 2026 — "Yes add Branch GSTIN … only one office or
multiple offices across India"): an office may carry its own GSTIN (`offices.gstin`, optional,
validated: 15 characters, a real state code, the company's PAN). A quotation, an invoice and the
Tally export of an office use that office's registration, else the nearest parent office's, else
the company's (`office_gst_registration()`); its first two digits are "our state" for the
CGST + SGST / IGST decision. An invoice stamps the GSTIN and state it was billed under while it is
a draft (`invoices.supplier_gstin`, `supplier_state`); an issued invoice is never rewritten.

A contract added from the **client record** (Contract Numbers → "＋ Add a contract", a pop-up;
owner, 9 Nov 2026) enters the same way: **PENDING**, with the company's next contract number when
none is typed, the client's branch, and who asked for it recorded. No new status.

```mermaid
stateDiagram-v2
  [*] --> PENDING : quote-contract registers a NEW number · crm.contract.register/master (crm.php:1866, guard 1830)
  [*] --> OPEN : re-use existing OPEN number (rate-contract draw-down) · crm.php:1861-1863
  [*] --> OPEN : registered by a company whose rule asks for NO approval · contract_after_register (owner, 13 Nov 2026)
  PENDING --> PENDING : first signature (only when the company asks for two or more) · can_endorse_contract_open
  PENDING --> PENDING : signature 2…N−1 of N, one after another (only when the company asks for three or more) · contract_sig_user_holds(slot) · the one before it given (owner, 24 Nov 2026, Q-08)
  PENDING --> OPEN : final approval · can_approve_contract_open; with two or more signatures: every earlier one given, and a different person unless the company allows one person to give more than one
  PENDING --> REJECTED : reject · endorse OR approve rights (contracts.php:679-683)
  OPEN --> CLOSED : idle auto-close cron (≥ idle days) · system, no user (contracts.php:543-546)
  REJECTED --> PENDING : reopen · crm.contract.register/master (contracts.php:689-692)
  CLOSED --> PENDING : reopen · crm.contract.register/master (contracts.php:689-692)
  OPEN --> [*]
```

- **One sale, one contract (owner, 13 Nov 2026).** A deal won because its quotation was accepted is
  with Accounts *through that quotation*: the contract is registered on the quotation
  (`quote-contract`), never a second time from the deal. `opp_send_to_accounts()` and
  `opp_register_contract()` refuse such a deal, it is absent from Accounts' "won deals without a
  quote" list, and its page shows the quotation and its contract instead of "Send to Accounts". The
  direct road (won with no accepted quotation → Send to Accounts → Accounts register from
  `/contracts-to-register`) is unchanged. No status or transition is added — one duplicate entry
  into PENDING is closed.
- **A deal may quote before its customer is on the master (owner, 13 Nov 2026).** `opp_create_quote()`
  no longer requires `opportunities.partner_id`: the quotation is drafted in the customer name typed
  on the deal (`quotations.client_id` NULL), exactly as a quotation made from a lead always was. The
  customer record is created at the same moment as before — when the quotation is ACCEPTED
  (`quote_land_on_client()`), which also puts the customer on the deal and wins it. A deal with no
  customer name at all is still refused. No status or transition is added, to the deal, the
  quotation or the customer; a prospect is simply no longer put on the client master before they
  have said yes. An open deal's top line now follows its newest quotation (`opp_quote_now()`:
  being prepared / waiting for approval / approved / sent) — a reading of the quotation's existing
  status, not a new one.
- **An opened contract is announced to operations (owner, 13 Nov 2026).** A contract that is OPEN
  through approval (`opened_at` set), active, and has no work order under its number is listed for
  the people who raise work orders (`contracts_awaiting_first_call()`), on the dashboard and at the
  top of "Raise a work order". It leaves the list when its first work order is raised. Nothing
  about the contract changes — this only reports it. *Open question for the owner, recorded rather
  than guessed:* whether a contract should also leave this list after some time with no work order
  (no period has been authorised, so none is applied).
- **Who signs is each company's own rule (owner, 13 Nov 2026)** — `contract_open_rule()`, set under
  Admin → Approvals → Sales → Contract: two approvals, one, or none; the roles and/or one named
  person for each; whether one person may give both. No status was added. The only new entry is
  "registered straight to OPEN" for a company that asks for no approval, which the owner approved
  ("none, one or two — Yes").
- **Any number of signatures, one after another (owner, 24 Nov 2026, Q-08 — "Yes"; from 26 Nov
  2026 "as many as needed").** The same screen asks for the number (0, 1, 2, 3 … — a technical safety
  limit of 50, `CONTRACT_SIG_HARD_LIMIT`, stops a typing slip; it is not a business rule). The first signature and the final
  approval keep their places and their columns (`mgr_endorsed_*`, `bm_approved_*`; on an amendment
  `endorsed_*` and the decision); the signatures in between are rows in `contract_signatures`
  (contract, amendment, slot, who, when). Order (`contract_sig_order()`): first → signature 2 →
  … → final approval; each waits for the one before it, and a signature
  posted out of turn is refused. Each is given by the roles and/or one named person the company
  sets (settings `contract_sig3…N_roles` / `_user`); until one is set, only the Master Admin can
  give it, and the settings say so. "May one person give more than one" still applies across all of
  them. A re-opening, or a change to the figures, billing terms or billing schedule before approval,
  voids the signatures in between (`voided_at` — kept, never deleted), as it withdraws the first.
  **No status is added**: the contract stays PENDING until the final approval opens it. Companies
  on none, one or two signatures — and every contract already signed — are unchanged.
- The STANDARD rule (a company that never answers) is what the code used to fix:
  `can_endorse_contract_open()` — master, or OPERATION_MANAGER / SBU_HEAD / ADMIN /
  BUSINESS_DIRECTOR, or `users.manage.branch`; `can_approve_contract_open()` — master, or
  BRANCH_MANAGER / BRANCH_APP_MANAGER; two different people.
- **One button per viewer** (`contract_open_stage()`, drawn by `views/ops/_contract_sign.php` on the
  quotation, the contract page and Contract openings): the signature that is theirs to give now.
  Someone who could give either signature but not both is treated as the final approver and is
  offered the first signature only as a quiet second choice (or as the main one when nobody else
  could give it). Everyone reads who it waits for, by name; when nobody holds a signature it says
  so and where to set it. A won quotation reads "contract … is waiting for approval" until it opens.
- An amendment to an OPEN contract follows the same rule (`contract_amend_stage()`); where the
  company asks for no approval to open, an amendment still takes the one final approval.
- Each action guards `status==='PENDING'` (endorse 645, approve 662, reject 681); reopen is
  the deliberate from-closed/rejected path — **enforced since 20 Oct 2026**: a reopen of an OPEN
  or PENDING contract is refused (it used to wipe both signatures of an open contract, SA-19).
- A change to the value, dates or quantity lines of a PENDING contract that is already endorsed
  withdraws the endorsement (it was given for other figures).

### Contract amendment (`contract_amendments.status`) — the owner's D-25, 20 Oct 2026

A change to the value, dates or quantity lines of an **OPEN** contract does not apply at once:
it is recorded as an amendment, with its reason and the old and new figures, and takes the same
two signatures as the opening. Title, business unit and notes are saved directly.
From 8 Nov 2026 (owner, Option 1) a change of an OPEN contract's **billing terms** (triggers and
billing period — when the client is invoiced) is the same kind of amendment: its old and new
terms are kept on it, the current terms stay in force until it is approved, and approval also
re-works out what is due on the contract's jobs. One amendment waits at a time. No new status.

```mermaid
stateDiagram-v2
  [*] --> PENDING : contract-edit on an OPEN contract with commercial changes + a reason · crm.contract.register/master
  PENDING --> PENDING : first signature (only when the company's rule asks for two or more) · can_endorse_contract_open
  PENDING --> PENDING : signature 2…N−1 of N, in order (Q-08, 24 Nov 2026; any number from 26 Nov 2026) · contract_sig_user_holds(slot) · kept apart from the opening's signatures (contract_signatures.amendment_id)
  PENDING --> APPROVED : final approval · can_approve_contract_open; with two or more: every earlier signature given, a different person unless the company allows one (or master) — the new figures replace the old, in one transaction
  PENDING --> REJECTED : reject, with a reason · endorse OR approve rights — the contract keeps its figures
  APPROVED --> [*]
  REJECTED --> [*]
```

- One amendment waits at a time; the old figures stay on the amendment row for good.
- The contract's own `open_status` does not change — no status is added to it.

---

## Inspection report (`report_docs.status`) — IDEMS

`IDEMS_STATUS` (`idems.php:59`) — **DRAFT, SUBMITTED, VETTING, UNDER_REVIEW, APPROVED,
ISSUED, REJECTED (label "Sent back"), ARCHIVED**. `finalized` flag (`idems.php:116`) locks
the row at issue. `ARCHIVED` is defined but never set (vestigial).

```mermaid
stateDiagram-v2
  [*] --> DRAFT : document-new · idems.edit/master (idems.php:4250, guard 4185)
  [*] --> DRAFT : document-next-stage — a NEW report continuing an APPROVED / ISSUED one (owner §B, 17 Nov 2026); no new status
  DRAFT --> VETTING : document-submit, vetting gate ON · idems_can_edit_doc (idems.php:4430)
  DRAFT --> UNDER_REVIEW : document-submit, no vetting gate · idems_can_edit_doc (idems.php:4446)
  VETTING --> UNDER_REVIEW : vet VETTED (auto-forward) · idems_can_vet = master/idems.finalize (idems.php:5892)
  VETTING --> DRAFT : vet RETURNED · idems_can_vet (idems.php:5875-5877)
  UNDER_REVIEW --> UNDER_REVIEW : approve, more chain levels · idems_can_act_step — only while UNDER_REVIEW (DEF-REP-016)
  UNDER_REVIEW --> APPROVED : approve, last level · idems_can_act_step (idems.php:5743)
  UNDER_REVIEW --> REJECTED : reject (remark required) · idems_can_act_step; later pending steps closed (DEF-REP-016)
  UNDER_REVIEW --> DRAFT : sendback (remark required) · idems_can_act_step; later pending steps closed (DEF-REP-016)
  VETTING --> DRAFT : document-reopen, reason required · idems_reopen_actor (executing-office Coordinator+ or delegate)
  UNDER_REVIEW --> DRAFT : document-reopen, reason required · idems_reopen_actor (executing-office Coordinator+ or delegate)
  APPROVED --> DRAFT : document-reopen, reason required · idems_reopen_actor — NEW (owner C2, 16 Nov 2026); approvals cleared, chain runs again on resubmit
  APPROVED --> ISSUED : document-finalize · idems.finalize/master, approver≠issuer (idems.php:4518, seg 4460)
  ISSUED --> [*] : locked (finalized=1); document-revise spawns a NEW DRAFT revision R1, R2 … · idems_revision_actor (executing or issuing office, point 4)
  REJECTED --> DRAFT : editable again (idems_status_allows_edit idems.php:3463)
```

> **Approval steps from the sign-off block (owner, 5 Dec 2026 — PH-15 b / PH-17; Q1 "as per your
> recommendation", picture "Ok"). No status and no transition is added.** When the report's form has a
> sign-off block and people are picked there, those people ARE the steps stored at submit
> (`idems_chain_steps()`): level 1 = "Reviewed by" (`approver_kind` `SIGNOFF_REVIEW`), then
> "Approved by" (`SIGNOFF_APPROVE`). The reviewer approving is the existing
> `UNDER_REVIEW --> UNDER_REVIEW : approve, more chain levels`; the approver approving is
> `UNDER_REVIEW --> APPROVED`. With no approver picked there, the approval part is what it always
> was (approver under Edit details → approval rules → the inspector's mapped approver). The same
> person in both boxes, or a name not on the executing office's list, is refused at submit with what
> to do (`idems_signoff_block()`).


**Reopening a report — the owner's 0.3 / C2 (16 Nov 2026, `QA-REPORTS/V51/27`).**
The inspector edits only in Draft / Sent back (unchanged). After submission,
approval or issue they edit again only when a **Coordinator-or-above of the
EXECUTING office** opens it — or the person acting for them through the existing
**Approval delegation** (a delegation for *everything*, for that office or for every
office; a quotation-only delegation does not reach reports; recruitment behaviour is
unchanged). "Executing office" = the job's executing office, else the work order's
(`calls.executing_office_id`, legacy `ibo_office_id`), else the report's own office.
The actor must also hold the report right (`mod.idems.edit` or `idems.finalize`),
so a Business Director (View) or a Branch Application Manager (config only) does not
gain it. Route `document-reopen` (`idems_reopen_actor()`, `IDEMS_REOPEN_STATES`):
- **SUBMITTED / VETTING / UNDER_REVIEW → DRAFT** — existing move, this actor added.
- **APPROVED → DRAFT** — **the one new move** (owner approved C2). The approvals given
  so far are cleared (`report_approvals` deleted, `approved_by/approved_at` blanked) and
  one "sent back" marker step is left, so the report reads "Returned for correction";
  on resubmit `idems_build_approval_chain()` runs the whole chain again from level 1.
- **ISSUED** → never reopened. A correction is a **new revision** (`document-revise`,
  Reporting A3 — the route was missing from the router and is now wired): R1, R2 … of
  the original number, a new DRAFT that goes through approval and issue again; the
  issued original never changes. Started by the same actor.
- A reason is mandatory; each send-back writes who, from which office (and for whom,
  under a delegation), when, from which stage and why to the report's History
  (`idems_audit` action `REOPEN`; a revision start is `REVISION_STARTED`).
- No status is added: DRAFT is the existing status. The existing approver send-back
  and the vetting return are unchanged.

**Report batch of 17 Nov 2026 (`QA-REPORTS/V51/29`, owner's go-ahead) — no status and
no transition added:**
- **Approve / reject / send back only while UNDER_REVIEW (Change 1, DEF-REP-016).**
  `ops_idems_approve()` refuses every decision (approve, reject, send back, delegate)
  unless the report is UNDER_REVIEW, and `idems_can_act_step()` asks the same, so no
  screen offers the buttons. On **reject** (→ REJECTED) and **send back** (→ DRAFT)
  every approval step still PENDING after the acting one is deleted
  (`idems_close_later_steps()`); the acting step stays (REJECTED / SENTBACK) so the
  inspector sees who and why. History: *"Rejected at level 1 by <name>: <reason>.
  The approval still waiting after it was closed: level 2 (<name>) …"*. Resubmit
  rebuilds the chain from level 1 (`idems_build_approval_chain()` clears
  `report_approvals`), exactly as before. Pending counts, the inbox, the approver
  re-routes and the SLA reminder all require UNDER_REVIEW.
- **Revision (point 4).** `document-revise` is also open to a Coordinator-or-above
  of the **issuing** office (`report_docs.office_id`) when it differs from the
  executing office, and to their delegate (`idems_revision_actor()`).
- **Submit (point 6).** DRAFT / REJECTED → VETTING / UNDER_REVIEW is no longer done by
  the **contracting** office (`idems_can_submit_doc()`); it may still edit before
  submission. The issuing or executing office, or the report's own inspector, submits.
- **Reading (point 5).** An Inspector opens only their own reports (inspector or
  creator); see `docs/02`, item 18.
- **Next stage report (§B).** `document-next-stage` on an **APPROVED or ISSUED** report
  **creates a new report** — it moves nothing: the new one starts as **DRAFT** (the
  existing first status), with the next number of the same IRN series
  (`idems_generate_irn()`, no contract token — the owner's Q1 is for later), the chosen
  inspector on it and the presser as creator, `report_docs.prev_stage_doc_id` = the
  earlier report. Copied: report type, title, client, vendor, work order, project,
  P.O., drawing, specifications, location, product / material, remarks and the form's
  data except result-like, photo / file / signature / sign-off / GPS fields, the
  inspection date, the inspector's name and report number fields and automatic "NA"
  blanks (`idems_next_stage_data()`). Empty: result, release status, inspection date,
  approver, photos and files, signatures, approvals. The earlier report's row is never
  changed; its page shows "Next stage: <IRN>" (found by `prev_stage_doc_id`), the new
  one "Continues from <IRN>", and both Histories record it (`NEXT_STAGE`,
  `CONTINUES_FROM`). Pressing again for the same inspector opens the one already made.


- **Segregation (new, this codebase):** at finalize, if the current user approved this
  report, issue is refused — approver ≠ issuer (`idems_issue_blocked_for_approver()`), master excepted.
  **Owner's decision (31 Oct 2026):** this is a company switch, `idems_sod_issue`, **ON by
  default**. Only a holder of `settings.manage` (an administrator) may turn it off — on
  Report types → *Review & issue rules* (`/vetting-checklist#issue-rule`), also listed on the
  *All approvals* setup screen and linked from the refusal. When off, the approver may issue;
  every such issue is written to the report's audit history as `SAME_PERSON_ISSUE`. No status
  or transition is added — APPROVED → ISSUED is unchanged.
  Finalize also needs full chain approval, a completeness gate, an AI-QA critical gate
  (`4473-4487`) and a calibration/authorisation gate (`4497-4503`).
- Editable only in '', DRAFT, REJECTED (`idems_status_allows_edit`, `idems.php:3463-3466`).
- **Who may open and edit (B4 / R2, owner 16 Nov 2026 — no status changed).** A report
  is opened (page, register, PDF, Word, files) and edited (details, body, submit) by its
  **issuing** office (`report_docs.office_id`) or the **executing** office of its work
  order / job; the **contracting** office (`contracting_office_id`, legacy `ibo_office_id`)
  may also open and edit it, but only before issue (Q6: editing stops at submission, as
  above), and each contracting-office edit is written to the History as
  *"Edited by <name> (<office> — contracting office): <fields> changed"*
  (`CONTRACTING_EDIT`). Anyone else is refused (`idems_doc_access()`). An Inspector edits
  only their own reports — the inspector on it, or its creator (`idems_is_own_report()`,
  `report_docs.created_by_user_id`) — and, since 17 Nov 2026 (point 5), **opens** only
  those too (except a report naming them as approver, and the Senior Inspector's
  vetting / issue work). The contracting office no longer submits (point 6). Issue
  rules are unchanged; approval runs only while UNDER_REVIEW (DEF-REP-016).

---

## Profitability — **computed, no lifecycle**

There is **no stored profitability record and no status**. The profitability screen
(`callprofit.php` `ops_call_profit()` `:59-97`) queries jobs/calls/expenses live and calls
`job_profit()` (`ops.php:1547+`), a pure calculator, summing in memory — no writes, no
table (grep for a profitability `CREATE TABLE` is empty). Access is a **read gate** only
(`data.profitability` / `data.revenue` / admin, `callprofit.php:62`). The only related
persisted state is the month-end **cost freeze** (`cost_month_frozen()`, `costing.php:282`),
which locks voucher/cost editing for a frozen month — an editing lock, not a status.

---

## Credential (held certificate) — verification & derived status (Slice P1)

A held credential (`inspector_certs`) now carries an **additive** verification
verdict `verify_status` (`competence.php` `competence_migrate()`), set by a
manager via `/cert-verify` (gated by `competence_can_authorise()` — admin-level or
master). It is **not** a workflow with transitions so much as a manager-set flag;
a blank value (the default on every existing row) reproduces the previous
date-only behaviour exactly.

- **`verify_status` values** (`CREDENTIAL_VERIFY_STATES`): `''` (not verified),
  `UNDER_VERIFICATION`, `VERIFIED`, `REJECTED`, `SUPERSEDED`.
- **Derived display status** (`credential_status()`, read-only —
  `CREDENTIAL_STATUS`): `VALID`, `EXPIRING` (within 45 days), `EXPIRED`,
  `UNDER_VERIFICATION`, `REJECTED`, `SUPERSEDED`, `MISSING`. `REJECTED` /
  `SUPERSEDED` stand regardless of dates; an expired certificate reads `EXPIRED`
  even while `UNDER_VERIFICATION`; `VERIFIED` classifies by date like a normal
  in-date credential.
- **No gate change.** The allocation gate (`competence_lapsed()` /
  `auth_block()`) is untouched — it still reads `is_mandatory` + `valid_to`. The
  derived status is display-only (the Credential Vault), not a new block.
- **No new permission** — reuses `competence_can_authorise()` for setting the
  verdict and `mod.competence.view` / `person.iddoc.view` for viewing.

---

## Billable event (`billable_events.status`) — Revamp P4

The operational→commercial bridge (`lib/billable.php`). One additive record per
approved operational occurrence, keyed idempotently by
`(source_module, source_kind, source_id)`. The **books ledger stays the money
truth**: a billed event is reconciled to the invoice that consumed it and never
invents money.

`BILLABLE_STATUS`: **PENDING → APPROVED → BILLED**, plus **CANCELLED** and
**DISPUTED**.

```mermaid
stateDiagram-v2
  [*] --> PENDING : derived by billable_events_sync() from a closed, not-yet-invoiced billable job (idempotent upsert)
  PENDING --> APPROVED : billable-approve · billable_can_manage (finance.reconcile / master)
  PENDING --> CANCELLED : billable-cancel (reason required)
  APPROVED --> DISPUTED : billable-dispute (reason required)
  APPROVED --> CANCELLED : billable-cancel (reason required)
  DISPUTED --> APPROVED : billable-approve (re-approve)
  DISPUTED --> CANCELLED : billable-cancel
  APPROVED --> BILLED : (job source) reconciliation — the source job becomes invoiced (books_invoices_for_job); amount taken from the invoice
  PENDING --> BILLED : (job source) reconciliation, if invoiced before review
  APPROVED --> BILLED : (non-job source) billable-bill — finance attests the invoice number (bill_ref); P4c
  APPROVED --> BILLED : (billing unit) the invoice holding the unit is ISSUED — billunit_reconcile_invoice()
  PENDING --> BILLED : (billing unit) same, if invoiced before review
  BILLED --> APPROVED : CONTROLLED REVERSAL — the invoice that billed it is CANCELLED (billunit_reverse(); negative bill-log row + audit)
  BILLED --> [*] : otherwise final, linked to invoice_id (reconciled) or bill_ref (attested)
  CANCELLED --> [*] : terminal
```

- **Billing units (owner's universal man-day / man-month billing rule, 31 Oct 2026;
  `lib/billunits.php`).** A unit is a billable event with a unique `unit_key`
  (`MD|job|inspector|date` one man-day, `MM|job|YYYY-MM` one man-month period,
  `MS|…` a document milestone, `MSC|contract|milestone` a reached billing milestone,
  `AD|…` an adjustment); `source_module='unit'`,
  `source_kind` = MANDAY / MANMONTH / MILESTONE / ADJUSTMENT. An invoice line carries
  `billable_event_id`, and a unit may sit on **only one invoice that is not
  cancelled** — the "billed exactly once" guarantee. `due_on` records when the
  contract's billing trigger lets the unit be billed; earned-but-not-due is visible
  and never lost (it is a date, **not a new status**). A job that has units cannot
  also be billed as a whole (`books_line_add` refuses), and a job already billed as
  a whole cannot have its units billed.
- **The one reversal (owner: "if an invoice is cancelled or credited, update its
  financial status through controlled reversal").** When the invoice that billed a
  unit — or a `JOB_CLOSED` event — is cancelled, the event returns BILLED → APPROVED
  with the reason, a negative `billable_bills` row and an audit entry, so the earned
  amount is billable again and never disappears. BILLED is still never set by hand.
- **Reconciliation is immediate:** issuing an invoice marks its units and any
  `JOB_CLOSED` events on it BILLED at once (`billunit_after_invoice_change()` from
  `books_issue`), not on the next manual sync.
- **How units are counted (stage 2, `billunit_generate_for_job()`).** Only for work
  orders whose `calls.billable_basis` is MANDAY or MANMONTH (lump sum and others keep
  the one `JOB_CLOSED` event per closed job). *Man-day:* one unit per visit day closed
  with its report (`job_visits` DONE — the existing §WO-8 per-day control); a job with
  no day-by-day plan earns one unit carrying its man-days when it is closed.
  *Man-month:* one unit per calendar month of the deployment (start/end dates, or the
  billing stop date), earned once the month is over or the deployment ends inside it;
  a part month is pro-rated by the existing man-month rule (`manmonth_rule()`:
  CALENDAR = days ÷ days in month, MIN_DAYS = working days ÷ agreed minimum, capped
  at 1). Rate = the work order's `billable_rate`. A job billed as a whole before units
  existed gets none. Worked, closed visit days are no longer deleted when the
  schedule moves (`job_visits_sync`).
- **When a unit is due (stage 3, `billunit_refresh_due_job()`).** Closure **always**
  makes every earned, unbilled unit due ("final billing"), and so does a billing stop
  date (termination / early end). Optional triggers, chosen on the contract
  (`partner_contracts.billing_triggers`), the work order (`calls.…`) or the job
  (`jobs.…`), most specific wins: PERIOD (monthly / fortnightly / weekly cut-off,
  `billing_period`), MM_PERIOD (each man-month period), FIR / RN (issue of the Final
  Inspection Report / Release Note makes the days up to it due), MANUAL (finance's
  "Bill now", reason required). Default: MM_PERIOD for a man-month deployment, none
  (closure) for man-day work — the business's practice before the engine. A unit is
  due at the earliest applicable trigger and is still billed once; a due date never
  moves later.
- **Early end, suspension, charges (stage 4).** *End early* (`billunit_end_early()`,
  the job-close right `ops.job.close` / master; reason required; job must be open)
  records `jobs.billing_stop_on` with TERMINATED / COMPLETED_EARLY / DEMOBILIZED:
  earning stops on that date, a part month is pro-rated, everything earned becomes
  due at once, and unbilled units dated after it are CANCELLED with the reason
  (already billed units are never touched). It is **not a job status** and does not
  close the job (the existing close gates are unchanged). *Suspension:* days a
  deputation was SUSPENDED (`dep_status_events`) are not earned unless
  `jobs.billing_charge_suspension` says the contract charges for them. *Charges*
  (termination, notice period, minimum commitment, demobilisation, milestone fee):
  `billunit_add_adjustment()`, finance only (`finance.reconcile`, D1), amount and
  reason entered — never invented by the system; billed once like any unit.
- **Reconciliation** (`billunit_reconciliation()`): per job — man-days, man-months,
  earned, billed, due and unbilled, earned but not yet due, disputed, charges,
  cancelled, outstanding, against the work-order value.
- **Raising the invoice.** "Raise invoice" on a job (`job-bill`) and adding a job to
  an invoice (`books_line_add`) put the job's **due, unbilled units** on it, one line
  each; an open job can be billed for what is already due. Nothing due → the draft is
  not left behind and the user is told what is waiting and why.
- **Job invoice columns** (`jobs.invoice_amount` …) are now recomputed from every
  issued, not-cancelled invoice of the job (`books_job_remirror()`), so a job billed
  month by month shows the sum — a single-invoice job reads exactly as before.

- **BILLED for a job source is never a manual transition** (`billable_allowed_next()`
  excludes it); it is set by `billable_events_sync()` when `books_invoices_for_job()`
  shows a non-cancelled invoice, taking the amount from the invoice.
- **BILLED for a non-job source (P4c)** — timesheet / placement, which have no
  automatic invoice linkage — is set by `billable_mark_billed()` via the
  `billable-bill` action, and **requires the invoice number** (`bill_ref`): finance
  attests the real invoice they raised, so the ledger still never claims BILLED
  without an invoice behind it. Only an APPROVED event can be billed this way.
- **Sources (`BILLABLE_SOURCES`):** `JOB_CLOSED` (inline hook + sync, job-invoice
  reconciled), `TIMESHEET_APPROVED` (inline hook on `pdso_att_approval_set_status`
  APPROVED; qty=man-days, amount priced at invoice), `PLACEMENT_FEE` (sync-derived
  from inspectors with `fee_status='CONFIRMED'` and a real `placement_fee`).
- **Permission:** reuses **`finance.reconcile`** (decision D1) via
  `billable_can_manage()`; viewing via `billable_can()` (`finance.reconcile` /
  `data.credit` / master). **No new permission** → `docs/02-permission-matrix.md`
  unchanged. Route gate maps to the existing `invoicing` module.
- **Idempotent:** re-running the sync refreshes only the derived fields while an
  event is still PENDING; a human decision (APPROVED/BILLED/CANCELLED/DISPUTED) is
  never overwritten.
- **Wired sources:** `JOB_CLOSED` (inline hook at job close + sync),
  `TIMESHEET_APPROVED` (hook), `PLACEMENT_FEE` (sync), `MARKETPLACE_AWARD`
  (`connect_bridge.php`), and the billing units above.

---

## Billing milestone (`billing_milestones.status`) — owner, 12 Nov 2026

Billing a project in stages (test book Profile F — construction / EPC). The owner approved the
proposal of 12 Nov 2026 as written: the schedule is set on the **quotation** and carried to the
**contract** when it is won; each milestone is **Planned → Reached**; the contract's coordinator or
a manager marks it reached; Finance bills it; optional **retention** is held from each bill and
payable at a chosen milestone (`lib/milestones.php`).

`MS_STATUS`: **PLANNED → ACHIEVED** ("Reached"). Billed / on an invoice is **not a status of the
milestone** — it is read from its billing unit (the ledger above), so it can never disagree with
the invoices.

```mermaid
stateDiagram-v2
  [*] --> PLANNED : schedule saved on the quotation (shares add up to 100%), copied to the contract once (ms_contract_ensure)
  PLANNED --> ACHIEVED : contract-milestones act=reach · ops.job.close / master, own branch · contract OPEN · date not in the future · note of what proves it (proof file optional)
  ACHIEVED --> PLANNED : act=undo · same right · a reason · only while its unit is on no invoice (and, for the release milestone, no retention collected)
  PLANNED --> [*] : replaced — by a direct save on a contract not yet open, or an approved amendment on an open one
```

- **Reached → one billing unit**, key `MSC|<contract>|<milestone>`, `source_kind` MILESTONE,
  amount = its share of the price **before GST** (the quotation's subtotal, or the contract's
  "price before GST"), **due the day it was reached**. From there it is an ordinary unit: billed
  once, only through an issued invoice, returned to "to be billed" if that invoice is cancelled.
  An undo clears the unit's due date (the unit stays — its key is unique) so it cannot be billed.
  Reaching it twice is impossible: only a PLANNED row becomes reached (one conditional update).
- **Retention** (optional % on the schedule, with exactly one milestone marked "releases
  retention"). Each milestone bill carries its **full value and GST**; the retained share
  (the % of the milestone value before GST) is shown on the invoice as "payable when … is reached"
  with "Payable now". Receivables neither ages nor chases it until the release milestone is
  reached; then it is due. *GST treatment — retention as part of the value of supply — is the
  usual Indian practice; the owner is asked to confirm it with the company's CA.*
- **Changing the schedule**: on a quotation, while it may be edited, and the change cancels an
  approval (it is in the commercial fingerprint); a revision carries the schedule. On a contract
  not yet open, a direct save (a manager's endorsement already given is withdrawn, as for billing
  terms). On an **open** contract, only as an **amendment** (two signatures, D-25); reached
  milestones never change. No status or transition is added to the contract or the amendment.

## Connect Requirement (`cx_requirements.status`) — marketplace (K2a)

A posted technical-manpower requirement in the marketplace folded into EXAACT
(`lib/connect_market.php`, `CX_REQ_TRANSITIONS`). Additive `cx_requirements` table;
no existing object touched.

> **DRAFT → OPEN → SHORTLISTING → AWARDED → CLOSED**, plus **CANCELLED** and
> **EXPIRED** as off-ramps.

- `DRAFT → OPEN` (post) · `DRAFT → CANCELLED`
- `OPEN → SHORTLISTING` · `OPEN → CLOSED` · `OPEN → CANCELLED` · `OPEN → EXPIRED`
- `SHORTLISTING → AWARDED` (via `cx_requirement_award`, which also accepts the
  chosen application) · `SHORTLISTING → OPEN` (reopen) · `SHORTLISTING → CLOSED` ·
  `SHORTLISTING → CANCELLED`
- `AWARDED → CLOSED`
- Terminal: `CLOSED`, `CANCELLED`, `EXPIRED`. Transitions are enforced by
  `cx_req_can_transition()`; an illegal move is refused, not applied.
- *Owner, 10 Nov 2026 ("very very complex") — no status or transition added:*
  **Award** on an `OPEN` requirement first takes the existing `OPEN → SHORTLISTING`
  step itself, and shortlisting an applicant on an `OPEN` requirement does the same,
  so the separate "Start shortlisting" press is no longer needed. On award, every
  other application still `APPLIED` or `SHORTLISTED` is moved to `REJECTED` and
  any `OFFERED` one to `WITHDRAWN` (existing transitions), and the award is written
  to the activity timeline (`CX_REQUIREMENT`).
- *Closing date — owner, 11 Nov 2026* ("there shall be some mechanism, research
  with respect to real world scenario") — no status or transition added; uses the
  existing `OPEN → EXPIRED`. When posted, a requirement gets `closes_on`: the day
  before the work starts, or after the open window (setting `cx_req_open_days`,
  default **30** days) if that is sooner or there is no start date. The poster
  (client portal) is reminded `cx_req_remind_days` before (default **3**), may
  extend it (+7 / +15 / +30 days or a date, up to a year) while `OPEN` or
  `SHORTLISTING`. The nightly run (`cron.php`, also at most hourly when the lists
  are opened) moves an `OPEN` requirement past its date to `EXPIRED` and closes its
  open applications (`APPLIED`/`SHORTLISTED` → `REJECTED`, `OFFERED` →
  `WITHDRAWN`); the client is told. A requirement in `SHORTLISTING` is **never**
  expired by the clock — the client is told a decision is due. Requirements posted
  before this existed get a date with at least seven days' notice. Both numbers
  are master-only settings on the Marketplace requirements page (defaults chosen
  from common job-board practice; the owner may change them).
- *Made from a requisition* (owner, 11 Nov 2026): "Post this to the Marketplace"
  on a requisition that is still being filled (`OPEN`, `PROPOSED`, `OFFERED`,
  `PARTIALLY_FILLED`) creates a requirement in **`DRAFT`** linked by
  `requisition_id`; the coordinator checks it and posts it (`DRAFT → OPEN`). One
  live requirement per requisition — pressing again opens it. No status added.
- *Corrections:* the details (title, client, place, work type, dates, positions,
  rates, description) may be changed while the requirement is `DRAFT`, `OPEN` or
  `SHORTLISTING` (`cx_requirement_update`, logged); the status does not change.
  Once `AWARDED` the details are fixed.
- *Booking and billing after closing:* the booking (`cx_engagements`) may be
  recorded, and "Send to billing" used, while the requirement is `AWARDED` **or**
  `CLOSED`. Billing uses the booked quantity × positions at the booking rate when a
  booking exists. A requirement is billed **one way only**: once its engagement
  vouchers have produced invoices, "Send to billing" is refused, and a voucher does
  not produce an invoice when the requirement already has a billable event.
  When a job passed from one person to a replacement, billing adds the bookings
  up: a live booking in full, one that ended early only for what was worked. A
  job whose only booking ended with nothing worked (a no-show) is not billed.

## Connect Application (`cx_applications.status`) — marketplace (K2a)

A professional's application to a requirement (`CX_APP_TRANSITIONS`). Additive
`cx_applications` table; one live application per professional per requirement.

> **APPLIED → SHORTLISTED → OFFERED → ACCEPTED**, plus **DECLINED**, **WITHDRAWN**,
> **REJECTED** as off-ramps.

- `APPLIED → SHORTLISTED | REJECTED | WITHDRAWN`
- `SHORTLISTED → OFFERED | REJECTED | WITHDRAWN`
- `OFFERED → ACCEPTED | DECLINED | WITHDRAWN`
- Terminal: `ACCEPTED`, `DECLINED`, `WITHDRAWN`, `REJECTED`. Enforced by
  `cx_app_can_transition()`. Awarding a requirement drives the chosen application
  to `ACCEPTED` via its legal path.
- **Replacement — owner, 11 Nov 2026** ("One person, one requirement award … if the
  professional who is awarded the job either cancels or is unable to attend … same
  can be awarded to the other professional"). A job is awarded to **one** person.
  When that person withdraws, does not turn up or cannot attend,
  `cx_requirement_replace()` gives the job to another applicant while the
  requirement **stays `AWARDED`** (no requirement status or transition added). Two
  application moves exist **only inside a replacement** (they are not in
  `CX_APP_TRANSITIONS`, so no screen can make them on their own):
  - `ACCEPTED → WITHDRAWN` for the person replaced (`replaced_at` stamped);
  - `REJECTED → SHORTLISTED` for an applicant who was closed **only because the job
    was awarded** (`closed_by_award = 1`), who then takes the normal path to
    `ACCEPTED`. An applicant the client actually turned down is never brought back.
  The replaced person's booking ends (`CANCELLED`, kind no-show / withdrawn /
  cancelled, with `worked_qty`), and a new booking for what is left is recorded at
  the replacement's own rate, linked by `replaces_engagement_id`. While a job's
  booking has ended without a replacement, people may be invited or put forward
  onto it again (`cx_requirement_takes_applicants`).

- **Permission (K2a):** the staff desk reuses existing **coordinator/master**
  gates (`connect_market_can()`) — **no new permission**; `docs/02-permission-matrix.md`
  unchanged. External self-service (client-portal post, vendor/inspector-portal
  apply) is **K2b**, where the new portal permissions will be added to the matrix
  with the owner's sign-off.

## Connect Engagement / Booking (`cx_engagements.status`) — marketplace (K20)

The booking created once a requirement is **AWARDED** — it captures the *basis* on
which the person is engaged (`lib/connect_engage.php`). Additive `cx_engagements`
table; one engagement per requirement (upsert). The **basis** is one of
`MAN_DAYS · MAN_MONTHS · DEPUTATION · CONTINUOUS · FREQUENCY` (a descriptor, not a
status). The **status** is the engagement's own lifecycle:

> **BOOKED → ACTIVE → COMPLETED**, plus **CANCELLED** as an off-ramp.

- `BOOKED → ACTIVE | CANCELLED`
- `ACTIVE → COMPLETED | CANCELLED`
- Terminal: `COMPLETED`, `CANCELLED`. Set via `connect_engage_set_status()`.
- Recorded/edited only after the requirement is `AWARDED`
  (`connect_engage_save_for_requirement()`); the subject is derived from the awarded
  application (professional / inspector / agency-bench). It does not replace the P4
  **billable event** — it enriches the award with the basis finance bills on.
- **Permission (K20):** the staff desk reuses **coordinator/master**
  (`connect_market_can()`) — **no new permission**; a professional sees only their
  own bookings (`/pro/bookings`, subject-scoped) and withdraws only their own live
  application. `docs/02-permission-matrix.md` records this.
- **Rate model & voucher cadence (K21):** the booking also carries how the rate is
  quoted — `rate_inclusive` = `INCLUSIVE` (the rate covers fee + travel / hotel /
  local conveyance / allowances) or `EXCLUSIVE` (fee only; those are reimbursed) —
  and `voucher_cadence` = `PER_DAY | PER_DEPLOYMENT`. Both are chosen by the client
  at posting (`cx_requirements.rate_inclusive / voucher_cadence`, via
  `cx_requirement_save_terms()`) and inherited by the booking. Descriptors, not
  statuses.

## Connect Engagement Voucher (`cx_engagement_vouchers.status`) — marketplace + on-roll (K21)

A claim the engaged person raises against their booking (`lib/connect_engvoucher.php`).
**ONE** model serves every case because the engagement's subject is already
`professional | inspector | bench`: a marketplace freelancer, an inspector on a
company/agency roll, or an agency-bench person all raise the same voucher. A voucher
= header + day/period lines; **fee = Σ(units × rate)**; **reimbursable = Σ(expense
heads)** *only* when the engagement is `EXCLUSIVE`; **grand = fee + reimbursable**.
Cadence (`PER_DAY | PER_DEPLOYMENT`) is inherited from the engagement.

> **DRAFT → SUBMITTED → APPROVED → PAID**, with **REJECTED** ("sent back") as a
> return path.

- `DRAFT → SUBMITTED` (needs at least one line)
- `SUBMITTED → APPROVED | REJECTED | DRAFT`
- `APPROVED → PAID | REJECTED`
- `REJECTED → DRAFT | SUBMITTED`
- Terminal: `PAID`. Transitions via `connect_engv_set_status()`; only a `DRAFT`
  accepts new/removed lines. On an `INCLUSIVE` engagement every expense head is
  forced to 0 (the rate already covers them).
- **Who reviews / approves**: for a **client-posted** marketplace engagement the
  **client** who posted the job is the reviewer — the platform is a matchmaker, not a
  paymaster. The client **returns for clarification** (`SUBMITTED → REJECTED`, with a
  note in `decided_note`) or **approves** (`SUBMITTED → APPROVED`); the professional
  reopens a returned voucher (`REJECTED → DRAFT`, which clears the note), revises and
  resubmits. For an **on-roll / bench** engagement the internal desk plays that role
  on the existing coordinator/master gate. Same states, no new status — only who is
  allowed to move them (client, via the `market.vouchers` portal permission, scoped
  to their own `poster_party_id`).
- **Platform commission** (matchmaker model): the platform charges a nominal
  commission on the **fee only** (never on reimbursed expenses), **shared between the two sides** (client share set by a master, default 50/50)
  between client and professional. Rate is the admin setting `connect_commission_pct`
  (default 5%). `connect_engv_recompute()` stores `commission_total`,
  `commission_client`, `commission_pro`, `client_payable` (= grand + client half) and
  `pro_net` (= grand − pro half) on the voucher. The platform takes no responsibility
  for the settlement — it only records it.
- **Settlement** (both sides confirm): after the client APPROVES, each side confirms
  payment — the client that it has paid (`client_paid_at`), the professional that it
  has received (`pro_received_at`). When **both** confirm, `settled_at` is stamped and
  the voucher moves to **PAID** (`connect_engv_confirm()`). A voucher already PAID by
  any path counts as settled (`connect_engv_is_settled()`).
- **Report release gate**: the professional uploads the inspection report deliverable
  (`cx_engagement_reports`); the **client can download it only once the engagement is
  cleared** — every APPROVED/PAID voucher on it is settled
  (`connect_engv_engagement_cleared()`). Until then the client portal serves HTTP 402
  and shows a locked state. No new permission.
- **Supporting documents** (receipts / bills): a voucher carries an additive
  `cx_engagement_voucher_files` set — the claimant attaches receipts to back the
  claim and the approver sees them with the voucher. Attachments may be added or
  removed only while the voucher is **DRAFT or SUBMITTED** (`connect_engv_can_attach`);
  once `APPROVED`/`PAID` the set is frozen with the decision. Uploads go through the
  shared `upload_reject_reason()` guard; a document may optionally be pinned to one
  day line. No new status and **no new permission** — the freelancer serves their own
  via `/pro/voucher-file`, the desk via `/connect-voucher-file` on the same
  marketplace gate.
- **New object lifecycle** (this table did not exist before K21); documented here in
  the same commit as the code. Additive `cx_engagement_vouchers` +
  `cx_engagement_voucher_lines`; **no new named permission** — a professional owns
  only their own vouchers (`/pro/vouchers`, subject-scoped), and the desk
  approves/pays on the same coordinator/master gate used for the marketplace.

## Connect Dispute (`cx_disputes.status`) — marketplace (K9b)

A concern raised on a marketplace engagement (`lib/connect_disputes.php`,
`CX_DISPUTE_TRANSITIONS`). Additive `cx_disputes` table; no existing object touched.

> **OPEN → UNDER_REVIEW → RESOLVED**, plus **WITHDRAWN** as an off-ramp.

- `OPEN → UNDER_REVIEW | RESOLVED | WITHDRAWN`
- `UNDER_REVIEW → RESOLVED | WITHDRAWN`
- Terminal: `RESOLVED` (records a resolution note + who/when), `WITHDRAWN`.
  Enforced by `cx_dispute_can_transition()`.

Categories: `PROCESS`, `COMMERCIAL`, `CONDUCT`, `FINDING`. **The M14 rule is
encoded:** a `FINDING` dispute (about whether the material passed or was rejected)
has `affects_fee = 0` — it is settled by review and **never** by withholding the
professional's fee (`cx_dispute_affects_fee()`). Staff gate reuses
coordinator/master (`connect_market_can`) — **no new permission**.

## Connect Rating-Integrity Dispute (`cx_rating_disputes.status`) — Review & Reputation

A concern raised about a **rating itself** (not the job): a party believes a rating
about them is unfair, factually wrong, retaliatory or fraudulent. Distinct from the
work/fee dispute above. `lib/connect_rating_disputes.php`,
`CX_RDISPUTE_TRANSITIONS`. Additive `cx_rating_disputes` table; the only existing
object touched is `cx_ratings`, gaining additive `hidden` / `moderation_note` columns
(a removed rating is **hidden, never deleted** — the record is kept for audit).

> **OPEN → UNDER_REVIEW → RESOLVED**, plus **WITHDRAWN** as an off-ramp.

- `OPEN → UNDER_REVIEW | RESOLVED | WITHDRAWN`
- `UNDER_REVIEW → RESOLVED | WITHDRAWN`
- Terminal: `RESOLVED` (records an **outcome** + note + who/when), `WITHDRAWN`.
  Enforced by `cx_rating_dispute_can_transition()`.

Categories: `UNFAIR`, `FACTUAL`, `RETALIATORY`, `FRAUDULENT`, `OTHER`. On `RESOLVED`
the desk records one outcome: **`UPHELD`** (the rating stands), **`ANNOTATED`** (a
public note is attached to the rating), or **`REMOVED`** (the rating's `hidden=1`, so
every reputation summary excludes it). Raising is done by the affected party
(professional via `/pro/reputation`, client via `/portal/reputation`, each scoped to
ratings **about themselves**) or by staff on their behalf — **no new permission** on
either side. The investigation desk (`/rating-disputes`) reuses the marketplace
moderation gate (`connect_market_can`) — **no new permission**, exactly like the K9b
dispute and the verification desk.

---

## Candidate (`candidates.stage`) — recruitment

The legacy hiring pipeline (technical-manpower deputation) is a fixed set of
stage keys, `CAND_STAGES` (`ops.php:70`):

```
RECEIVED → SUBMITTED → SHORTLISTED → INTERVIEW → OFFERED → ACCEPTED (hired)
                 │                                   │
                 └─────────────→ HOLD / REJECTED / WITHDRAWN / OFFER_DECLINED (terminal)
```

Every move is written to `candidate_events (from_stage, to_stage, remark, actor,
created_at)`; hire (`ACCEPTED`) may create an `inspectors` row via the identity
ledger (candidate → employee, no duplicate person). Guards: create/edit and
stage-move `is_coordinator_level()`. **This lifecycle is unchanged.**

**Dropping, and not joining (owner, 9 Nov 2026 — "an option if candidate is dropped
or has dropped at any stage, for whatsoever reason").** A move to REJECTED,
WITHDRAWN or OFFER_DECLINED is allowed from any stage and **needs a reason** — a drop
reason from the list, or a written remark; the drop point is filled in from where the
candidate was when left blank. One move is added with the owner's instruction:
**hired (ACCEPTED) → WITHDRAWN, "did not join"**, for a hired person who never
started — offered on the joining panel, refused once they have joined (that is a
leaver, recorded on the team record). Their team record, waiting to join
(`PENDING_JOINING`), becomes `INACTIVE` and the requirement's seat is recomputed.
**Joining** (`candidate-joined`): the expected date from the offer is shown and used
as the default once it has come; on joining, the person's department (the
candidate's, else the requirement's or its position's) is written onto their team
record (`inspectors.department`) and their login if it has none, and the Department
hub counts them.

**"Locked with an office" (Branch batch B6, owner 16 Nov 2026; lock rule of batch 2,
owner 17 Nov 2026) — derived, not a stage.** A candidate is *locked* with an office from
the **first interview scheduled** against that office's requisition (an interview that is
not cancelled — `interviews.requisition_id` records the requisition it was scheduled
for — or the candidate standing at an interview, offer or final stage), through offer,
onboarding and joining, until the process ends. Merely being **linked** to a requisition
does **not** lock: until the first interview every office sees the full candidate and may
take them on by linking them to its own requisition. Every office sees the badge
("Locked — in recruitment with <office>" / "Locked — onboarding with <office>"); no office
outside that one may open the candidate or work on them, and a second record of the same
person cannot be created there (`cand_other_office_block()`, `cand_lock_require()`,
`cand_duplicate_lock_block()`, see docs/02 footnote 8). A move to REJECTED, WITHDRAWN or
OFFER_DECLINED (including hired → WITHDRAWN, "did not join") ends the process: the lock is
lifted and the candidate is back in every office's pool and "Best matches". **Adds no
stage and no transition.**

**Public entry point (Phase 7 — additive).** Besides staff creation, a candidate
may now enter at the **same `RECEIVED` start** through the opt-in public careers
page (`careers.php`): a self-application creates the row with `source=CAREERS`,
linked to the advertised requisition, and logs the intake to `candidate_events`
like any other. No new stage or transition — only a new, unauthenticated *source*
of a `RECEIVED` candidate, guarded by a honeypot + per-requisition de-dupe.

### Configurable pipeline (Phase 2 — additive, data-driven)

A per-tenant pipeline engine (`recruitpipe.php`; tables `recruit_pipelines` +
`recruit_stages`) lets each customer define their **own** ordered stages instead
of the fixed keys above — so different companies run different selection
processes on one engine (brief §9, §45–46). Stages carry a `kind`
(step/gate/interview/offer/terminal), a responsible role, an optional SLA, and an
optional **condition** (`condition_field`/`op`/`value`) that makes a stage apply
only when the requisition matches (e.g. an L2 only for senior grades; a medical
only when required — brief §10). `recruitpipe_for($requisition)` resolves the
applicable pipeline (narrowest applicability match wins, else the default), and
`recruitpipe_effective_stages()` returns the stages that apply after conditions.

This is **configuration data, not new code statuses/transitions**: it adds no
status to `candidates.stage` and does not alter the lifecycle above. Configuration
is gated `is_admin_level()` (route `recruit-pipelines`) — no new permission. The
default seed is the client's 18-stage *Corporate Recruitment Workflow*
(Staff Requisition → … → Offer → Onboarding), shipped alongside *Simple* and
*Executive* templates.

**Phase 2b — the candidate runs on the configured pipeline.** A candidate's
position within its resolved pipeline is stored additively in
`candidates.pipeline_id` / `candidates.pipeline_stage_id`; the candidate screen
shows this as its primary tracker and moves along it via the `candidate-flow`
route (`is_coordinator_level()`), auditing each move to `candidate_events`. The
legacy `candidates.stage` is kept in **coarse sync** only at the interview →
`INTERVIEW` and offer → `OFFERED` milestones, and **never over a terminal legacy
stage** — so the loss/withdraw handling and the explicit Hire (create-inspector)
action are never disturbed. Terminal outcomes (hire, reject, withdraw) remain the
legacy `candidate-stage` control's job.

---

## Interview (`interviews.result`) — recruitment (Phase 4)

Interviews are a multi-round entity (many per candidate; rounds L1/L2/L3/HR/
Technical/Management/Panel/Client/Practical/Assessment). Each carries a scorecard
(competencies, rating 0–5, recommendation, comments).

```
SCHEDULED ─▶ PASS
        ├──▶ FAIL
        ├──▶ HOLD
        ├──▶ RE_INTERVIEW
        ├──▶ NO_SHOW
        └──▶ CANCELLED
```

A concluding result (PASS/FAIL/HOLD/NO_SHOW/CANCELLED) stamps `done_at`. Managed
by `is_coordinator_level()` (`recruit_iv.php`, route `candidate-interview`) — no
new permission. Additive; does not affect the candidate stage lifecycle.

## Candidate document (`candidate_docs.status`) — recruitment (Phase 4)

A structured document set with configurable types (`candidate_doc_type` master).
Sensitive types (salary, medical, identity, PAN) are download-restricted to
admin-level users.

```
NOT_REQUIRED   REQUIRED ─▶ REQUESTED ─▶ UPLOADED ─▶ UNDER_REVIEW ─▶ VERIFIED
                                            ▲                          │
                                            └──── RESUBMIT ◀── REJECTED ┘
VERIFIED ─▶ EXPIRED   (derived when a verified document is past its expiry date)
```

Managed by `is_coordinator_level()` (`recruit_iv.php`, route `candidate-doc`) — no
new permission. `EXPIRED` is a derived display status (`doc_effective_status`),
not stored. Additive.


**Owner's rules, 9 Nov 2026.** A booking needs a date and time, at least one
interviewer (people ticked from the list — several allowed — or a named outsider)
and, unless it is a phone call, a place or link; nobody (candidate or interviewer) is
booked twice at the same start time. **Levels go in order:** L2 may be booked only
once L1 has a result, L3 once L2 has; a lower level that ended Fail / No show / No
hire, or a skipped lower level, needs a written reason. A **re-interview** of a held
round needs the tick and a reason, and is a new attempt — the first result stays. A
recorded result is never put back to SCHEDULED, contradicting pairs (Pass + No hire,
Fail + Hire) are refused, and changing a recorded result needs a reason; every
schedule, result and change is written to the candidate's activity log. A booking can
be deleted only while it has no result and no scores. **One decision across levels**
(`iv_overall()`): each round's latest attempt counts and the highest level with a
result decides; a disagreement is shown as a conflict with three ways forward —
reject, a tie-break interview at a higher level (with a reason), or a re-interview of
the deciding level. The suggested move is offered once, never applied by itself. The
same person may sit on two levels (the recruiter is warned). No new status.
---

## Fulfilment allocation (`requisition_allocations.status`) — recruitment (Phase 4)

**One approved demand, fulfilled from several sources, staying one demand.**
Twenty approved positions filled ten from our own payroll, five through a
manpower agency and five through freelancers is still **one** requirement — not
three requirements that happen to look alike. An allocation is the promise that
one source will supply part of that one requirement's approved headcount.

An allocation **never** decides whether anybody holds a position. That is the
requisition's own lifecycle (M3) and the execution gate (M6). An allocation
decides only **which source is credited** with a person.

```
PLANNED ─▶ ACTIVE ─▶ FULFILLED          (states that still hold seats)
   │          │          │
   └──────────┴──────────┴──▶ RELEASED   (the source gives the rest back)
   └──────────┴──────────┴──▶ CANCELLED  (the source will not deliver)
```

- **PLANNED** — seats set aside for this source; nobody has arrived yet.
- **ACTIVE** — at least one person has arrived through this source.
- **FULFILLED** — everybody promised has arrived. **Not a closed state**: it is a
  live source that happens to be full, and it returns to ACTIVE by itself if a
  credited person later leaves a filled stage.
- **RELEASED** — the source gives its **undelivered** seats back to the
  requirement. **CANCELLED** — the source will not deliver at all.

ACTIVE and FULFILLED are **derived, never typed in** (`rful_sync_state()`): the
state is computed from how many credited people are in a filled stage, so the
state and the numbers cannot disagree. RELEASED and CANCELLED are chosen by a
person and are **terminal** — a closed allocation cannot be re-opened, resized or
credited with anybody new.

**Closing keeps what was delivered.** Closing pins `allocated_qty` down to
exactly the number of people that source has already delivered, so those seats
stay spent (they are filled) and only the undelivered remainder returns to the
requirement as sourceable capacity. History is never rewritten: a released
agency keeps the credit for whoever it did place.

**The quantities, and the invariant.** `AUTHORISED` is M3's approved headcount
(quantity less cancelled vacancies) — Phase 4 never writes it. `ALLOCATED` is the
sum of every allocation's `allocated_qty`. `SOURCED-FULFILLED` is the people in a
filled stage carrying an allocation link; `DIRECT-FULFILLED` is those in a filled
stage carrying none (the ADR-001 path, which stays legitimate). Then:

```
SOURCED-FULFILLED  ≤  ALLOCATED  ≤  AUTHORISED
ALLOCATED + DIRECT-FULFILLED (= COMMITTED)  ≤  AUTHORISED
```

The second line is why a seat somebody already filled directly cannot be promised
to a source. The one case where COMMITTED may exceed AUTHORISED is a direct
arrival landing **after** a promise was made — Phase 4 never refuses a joining
and never removes anybody, so the requirement is reported as **over-committed**
and a person trims it. It is shown, never silently corrected.

Adds **no new permission**: changing sourcing requires the same
`is_coordinator_level()` band the recruitment write routes already require, with
entitlement asked first and branch scope after. Adds no new status to any
existing object.

## Hiring request (`hiring_requests.status`) — recruitment (Phase 2 · M4)

The business **ask** to recruit, held apart from the requisition that executes
it. It answers one question: *may recruitment begin?* Not to be confused with a
**Recruitment Requisition** (`requisitions`, approved demand being executed) or a
**Marketplace Requirement** (`cx_requirements`, a client-posted demand) — the
three are defined in `phase2/M4-TERMINOLOGY-LOCK.md`.

```
DRAFT ─▶ SUBMITTED ─▶ UNDER_REVIEW ─▶ APPROVED ─▶ (raise a requisition)
  ▲        │             │       └─▶ REJECTED
  │        │             │              │
  │        │             │              └── reopen for correction ──┐
  └────────┴─────────────┴─────────▶ CANCELLED                      │
  └───────────────────────────────────────────────────────────────── ┘
```

- Values come from the `hiring_request_status` **lookup**, created through the
  existing lookup engine — not a hardcoded engine. **Phase 3 · M1** connected the
  request to the existing approval engine: on submit, where an administrator has
  configured a matching rule, a chain starts (`recruit_approval_requests`, entity
  `HIRING_REQUEST`), the request moves to **`UNDER_REVIEW`** and `approval_ref`
  records the chain. Where no rule matches it stays `SUBMITTED` and is decided
  directly, exactly as M4 behaved — a workspace that configured nothing is not
  forced into an approval process. No new status was added; `UNDER_REVIEW` **is**
  "approval pending".
- **`REJECTED` → `DRAFT` — reopen for correction** (added 2026-10-18, on the
  owner's UAT A1: *"Once Hiring Request is Rejected, it cannot be edited.
  Suppose there is mistake in period of something like that then it will be a
  problem or if there is any typo mistake."*). A rejected request was terminal,
  so one rejected because a duration was typed as 6 instead of 16 could only be
  abandoned and retyped — losing the discussion, the approval history and the
  record of why the company hired at all. `hreq_reopen()` performs it. Three
  properties keep it safe and all three are asserted in
  `tests/test_hreq_reopen.php`:
    - it returns the request to **`DRAFT`**, never to `APPROVED`. It must be
      submitted and decided again; there is no path from `REJECTED` to
      `APPROVED` that does not pass an approver.
    - the **rejection is not erased**. The decision, the decider and the note
      stay in the approval history, and the reopening is added to it with a
      mandatory reason — so the next approver can see it was rejected before,
      why, and what was changed.
    - it needs the **same right as raising a request** (`hreq_can_create()`) and
      obeys the same office scope. It grants nobody anything new, and any
      approval chain left open from the rejected round is closed so it cannot
      be acted on afterwards.
- **`APPROVED` is the only executable state** (`HREQ_EXECUTABLE`).
  `hreq_is_executable()` is the single question, and `hreq_to_requisition()` asks
  it **before it writes anything**: recruitment cannot begin from a `DRAFT` or a
  `SUBMITTED` request. A workspace with `approval_required = 0` goes from
  `DRAFT` straight to `APPROVED` on submit — the boundary still exists, it is
  simply satisfied at once.
- **Submitting takes a snapshot** (`snapshot_json`), so renaming a department or
  designation master afterwards cannot change what was approved.
- `APPROVED`, `REJECTED` and `CANCELLED` requests cannot be edited. The
  re-approval path for changing an approved request is **Phase 3**.
- **Rights.** Create / edit / submit / cancel / convert: `can('mod.hiring.edit')`,
  asked at each write, not only on the route. Decide **directly** (no chain
  matched): the module **and** `is_admin_level()`. Decide **through a chain**: be
  that step's approver — the named user or the configured role — which is
  configuration, not a hard-coded job title. Either way the **requestor may not
  decide their own request** (`requested_by_id`), with a master the single stated
  exception — segregation of duties, mirroring the IDEMS approver≠issuer rule —
  and branch scope (`hreq_in_scope()`) applies on top. A direct decision is
  refused while a chain is open: the chain is authoritative. Adds **no new
  permission**; see `02-permission-matrix.md` footnote 8.
- **One writer.** Both doors end at `hreq_apply_decision()`, which holds the state
  rule (only `SUBMITTED` / `UNDER_REVIEW` can be decided) and writes the audit
  entry, so a cancelled or already-decided request is refused whichever way the
  decision arrives. Approval history lives in the existing
  `recruit_approval_steps` — there is no second history store.
- One request may be executed as **many** requisitions
  (`requisitions.hiring_request_id`), and never for more than the approved
  quantity. A requisition raised directly carries `NULL` there, which is a
  supported route — see `phase2/M4-REQUISITION-PATHS.md` and the open decision
  `adr/ADR-001-direct-requisition-path.md`.

## Job offer (`job_offers.status`) — recruitment (Phase 5)

An offer is generated from an approved salary structure and moves through a
controlled lifecycle. **An unapproved offer can never be issued** (§32).

```
DRAFT ─▶ PENDING_APPROVAL ─▶ APPROVED ─▶ ISSUED ─▶ VIEWED ─▶ ACCEPTED
  │            │                │           │                    (→ onboarding)
  │            │                │           └──▶ DECLINED (reason) / EXPIRED
  └────────────┴────────────────┴──▶ WITHDRAWN  (any pre-accept state)
```

- Create / submit / issue / accept / decline / withdraw: `is_coordinator_level()`;
  **approve: `is_admin_level()`** (a manager). Route `candidate-offer`
  (`recruit_offer.php`). `offer_issue()` refuses unless the offer is `APPROVED`,
  generates the letter (`offer-letter` printable view) and coarse-syncs the
  candidate's legacy stage to `OFFERED`.
- **Against the costing (Part 3, owner, 9 Nov 2026).** When the candidate's
  requirement came from a costing role, DRAFT → PENDING_APPROVAL checks the offer's
  monthly CTC against that role at the quoted rate (`pc_cand_check()`): below the
  role's target margin, the submit needs a written reason (`job_offers.margin_note`),
  shown to the approver and logged. No new status or transition.
- **Salary structure** (`salary_structures`, versioned — a revision is a new row)
  and **HR discussion** (`hr_discussions`) are additive; salary figures are shown
  only to `can_see_salary()` (`data.salary`). Adds **no new permission**.
- **Onboarding hand-off (§34):** on `ACCEPTED` the candidate is completed through
  the existing `candidate-stage` → `ACCEPTED` + "add to workforce" path, which
  **reuses the same person** (candidate → inspector, no duplicate). This offer
  lifecycle does not itself create the employee.

## Approval request (`recruit_approval_requests.status`) — recruitment (Phase 6)

Recruitment approvals are **configurable, not hardcoded**. An administrator
defines *rules* (matched by entity — Requisition / Offer / Salary — and by
department / business unit / grade / position and a value band; the **narrowest
match wins**) and, per rule, a multi-*level* chain. Each level names an approver
role (or user), its own **SLA (days)**, a **reminder cadence** and an
**escalation** target.

At submit time a runtime **request** is opened with one **step** per level. The
request status:

```
PENDING ─▶ APPROVED        (every level approved → callback: entity approved)
   │
   └─────▶ REJECTED         (any level rejects → callback: entity reverted)
```

Per-step status: `PENDING ─▶ APPROVED` / `REJECTED`. The request's
`current_seq` names the level awaiting action; only that level's approver (role
match, named-user match, or a master) may act.

**Who may NOT act, whatever the chain says (Gate 4).** The person who raised the
request cannot decide it. This is asked at the single common choke point,
`appr_guard()`, for **every** entity — hiring request, requisition, offer, salary
structure, and Gate 2's two change entities — from the requester identity the engine
already records (the business object's own raiser id where it has one, the chain's
`requester_id` otherwise, and never a name). Before Gate 4 this guard returned
no-block for everything except a hiring request, so a person could approve their own
material change.

Two organisation settings govern it, both OFF for a new organisation:
`appr_self_approval` (may anyone decide their own?) and
`appr_self_master_exception` (may a superuser, when the first is off?). The second is
audited every time it is used. An **ADMIN role is not a superuser** and does not get
the exception. The policy in force when the chain opened is **stamped onto the
request** (`self_policy`), so reconfiguring the organisation never re-judges a
decision already in flight. Approving advances to the next
level; the final approval — or any rejection — fires a **callback** that updates
the underlying entity: `job_offers` → `APPROVED` (else back to `DRAFT`),
`requisitions` → `approved` (else `on_hold`). **An unapproved offer still can
never be issued** (§32) — the chain is the thing that approves it.

- Configure rules/levels: **`is_admin_level()`** (route `recruit-approvals`).
  Act on your own pending step: any signed-in approver whose role/id matches
  (route `my-approvals` — the approver inbox). Adds **no new permission**; it is
  additive to, and independent of, the platform's existing `/approval-rules`
  quote/report routing screen.
- **Reminders & escalations** run on the daily cron (`appr_tick()`): a step past
  its reminder date re-notifies the approver; a step past its SLA escalates once
  to the configured escalation role (or, if none, to management). Every
  notification is sent through the platform mailer (`ops_mail()`).
- The chain **coexists** with the manual admin approve on an offer: when no rule
  matches, `offer_submit()` leaves the offer in `PENDING_APPROVAL` for the
  existing `is_admin_level()` approve, so no tenant is forced to configure rules.

---

## Requirement change proposal (`requirement_change_proposals.status`) — recruitment (Gate 2)

An **approved** requirement — a Hiring Request or a Requisition — is immutable. A
change to something the approver authorised does not touch the record: it becomes a
**proposal**, and the approved version stays in force until somebody decides.

```
PENDING ─▶ APPROVED      (the change takes effect; a new approved version is recorded)
   │
   ├─────▶ REJECTED      (nothing changes; the proposal and its refused values are kept for ever)
   │
   └─────▶ WITHDRAWN     (the proposer stands it down; nothing changes)
```

- **One PENDING proposal per requirement**, enforced by the database (a
  `pending_key` that carries the requirement's identity only while the row is
  pending, under a unique index — portable across SQLite and MariaDB).
- A **reason is mandatory** to propose and to withdraw.
- A refused proposal is **never amended in place**: a further attempt is a new row,
  and the refused values remain available to prefill it.
- Approval is the **only** thing that moves an approved requirement's values, and it
  writes the record, the new version and the proposal's closure in one transaction.
- Routing uses the **existing** approval engine (`HREQ_CHANGE` / `REQ_CHANGE`), with
  the **proposed** values as context. "No matching rule" is **not** "approval off" —
  the proposal waits and the configuration gap is reported.
- While a proposal is pending, what recruitment may still do is configurable in four
  levels, expressed in the existing `REXEC_ACTIONS` vocabulary; the shipped default
  continues screening and interviewing and allows **no offer and no joining**.

---

## Requirement review (`candidate_reviews.status`) — recruitment (Gate 3)

When a **stricter** approved requirement version becomes effective, every candidate
still actively in that process is put in front of a human. This is the record of
that question and its answer. It belongs to **one candidate's one application**
(the candidate row *is* the candidate↔requirement relationship), never to a person:
the same human on two requirements has two rows and can be in review on one while
interviewing on the other. There is deliberately **no `candidates.review_required`
column**.

```
OPEN ─▶ CONTINUED     (a person with authority confirms they still meet it — reason required)
  │
  └───▶ REJECTED      (a person with authority rejects them — reason required, no further approval)
```

- **One OPEN review per relationship**, enforced by the database the same way the
  change proposal above is. A second stricter version while a review is open does
  not raise a second review; it moves the open one onto the newer version, because
  there is one decision to make and it must be made against the current bar.
- **Who it reaches (A1):** *all* active candidates on the affected process — no
  score, suitability or attribute of any kind exempts anybody, creates a review, or
  prevents one. The suitability figures shown on the screen are **evidence for the
  reviewer**, never a verdict.
- **Who it does not reach (A2):** anybody whose commitment was already made — an
  **issued** (or viewed, accepted) offer, or a joining. They stay on the version in
  force when that commitment was made, read from the version stamped on the offer at
  issue. A **draft** offer is still in scope.
- **A relaxed requirement raises nothing and reopens nobody.** A rejected candidate
  stays rejected until somebody deliberately reconsiders them.
- **Reject** lands on the organisation's own configured `closed` / not-proceeding
  off-ramp (preferring a *Not suitable* outcome where one is configured). There is
  no `REVIEW_REJECTED` state: a rejection is a rejection.
- **Deliberate reconsideration** returns the candidate to the stage recorded in the
  event ledger as the one they were on immediately **before** they were closed — not
  to the first stage — with a mandatory reason. The original rejection is appended
  to, never rewritten.
- Deciding a review requires **`hiring.review.clear`** plus recruitment scope.
  Being able to *see* a review confers no authority to decide it.
- While a review is open, an **offer** and a **joining** can never proceed; an
  organisation may optionally let screening and interviewing continue.

---

## Workforce operational status (`inspectors.status`) — Gate 5

**One column, one question: may this person be given work today.** There is no
second status column and no parallel workforce lifecycle. Adding one would be a
change, not a correction, and is explicitly out of scope.

| Status | Means | May be scheduled / allocated / counted |
|---|---|---|
| `ACTIVE` | on the team and available for work | **yes** |
| `PENDING_JOINING` | hired, but their first day has not happened yet | **no** |
| `INACTIVE` | no longer working with us | **no** |

A blank or missing status reads as `ACTIVE` (field-finding #26): every screen that
deactivates somebody writes a real non-empty value, so a person with no explicit
status is a working person.

**Transitions**

```
(offer accepted)  ──▶  PENDING_JOINING        rcv_convert()  — creates the team member
PENDING_JOINING   ──▶  ACTIVE                 wf_join_activate()   — joining recorded
ACTIVE            ──▶  PENDING_JOINING        wf_join_stand_down() — joining cleared
ACTIVE            ──▶  INACTIVE               a person, on the Inspector form
PENDING_JOINING   ──▶  INACTIVE               a person, on the Inspector form
INACTIVE          ──▶  ACTIVE                 a person, on the Inspector form
```

**Rules**

- Accepting an offer creates the team record — employee number, branch, identity
  link — and sets `PENDING_JOINING`. Acceptance never makes anybody operationally
  active. "Hired" and "joined" are different facts, and `candidates.joined_at` is
  what tells them apart.
- **Joining is the single activation boundary.** The only mechanism is the
  `candidate-joined` route; its workforce half is `wf_join_activate()`. The
  joining date and the status are written in one transaction.
- Both automatic transitions are **conditional on the status they expect to
  find**, so they are idempotent and cannot overrule a person's decision.
  Recording a joining for somebody since marked `INACTIVE` does not resurrect
  them, and the screen says so rather than reporting success.
- Clearing a joining returns the person to `PENDING_JOINING`. They remain hired.
- `PENDING_JOINING` is **not** "has left". Only `INACTIVE` is. The asset-recovery
  features ask `wf_has_left()`, never "not active", so a new starter issued a
  laptop before day one is not chased as a leaver.
- An accepted-but-not-joined person stays **visible** in the full team list and
  in the Next Action follow-up ("Mark as joined once they actually arrive"), while
  being excluded from scheduling, allocation and capacity.
- No permission changed. Recording or clearing a joining is coordinator-level
  plus recruitment scope, exactly as before Gate 5.
- **In reporting (Gate 6B).** The per-person utilisation breakdown on Reports
  leaves `PENDING_JOINING` people out, because the capacity denominator
  (`mis_available_days()`, `status='ACTIVE'`) never counted them: listing them gave
  a row of zero days against a capacity that excluded them, which reads as either
  "this person is idle" or "this report is broken". The rule lives in
  `mis_person_utilisation()` beside that denominator so the two cannot drift
  apart. It is applied at that one report and **not** in `inspectors_list()`,
  which the requisition form, voucher list, timesheet and person-linking picker
  share and where somebody starting next week should appear. `INACTIVE` people are
  **not** excluded from the breakdown: a leaver may have worked during the period
  reported, and dropping their days would understate what was delivered.

---

## `tenant_requests.status` — public workspace signup (operations tenants)

A NEW inspection company applies for its **own operations workspace** from the
public `/get-started` page (off by default; the operator turns online registration
on from the Workspaces panel). The request lands as **PENDING** for the Super-Admin
to approve — the operations-side mirror of Connect B1 (an org applies for itself).
Additive `tenant_requests` table; **nothing existing is touched**. Provisioning only
ever **adds** a workspace (its own subdomain + database), never changes or deletes one.

> **PENDING → APPROVED → PROVISIONED**, plus **REJECTED** as an off-ramp.

- `PENDING → PROVISIONED` — **since 22 Oct 2026 every approval goes straight here.**
  Approving builds the company with `saas_company_create()` (the same builder the
  console and self sign-up use): its database (cPanel when connected, otherwise chosen
  automatically), **its owner's login** (the applicant's e-mail, a temporary password
  e-mailed to them, changed at first sign-in) and the same 30-day free trial as a self
  sign-up. Before, approval created no owner login and sent nothing.
- `PENDING → APPROVED` — no longer produced; kept so requests approved before
  22 Oct can still be finished by hand.
- `APPROVED → PROVISIONED` — operator finishes the manual two-click setup and marks it.
- `PENDING → REJECTED` — Super-Admin declines. Terminal.
- Terminal: `PROVISIONED` (workspace exists), `REJECTED`.

Approve/decline reuse **`can_manage_tenants()`** — Master Admin, on the base/control
domain only (a workspace can never reach the fleet). **No new permission.** Each
provisioned workspace has its own database and data, and its owner as its first
administrator; since 22 Oct 2026 its people sign in at the one product address with
their e-mail (the same as console-created companies), never at the marketplace door.

## Self-serve company — what it may do today (owner, 22 Oct 2026)

Computed on every request from the company's own settings (`saas_access_state()`,
`lib/selfserve.php`); applies **only** to companies that signed themselves up (or
whose request was approved after 22 Oct). A company created by hand on the
Companies console is not affected.

> **TRIAL → PAID** · **TRIAL → VIEW-ONLY** · **PAID → VIEW-ONLY** · **VIEW-ONLY → PAID** · **TRIAL / VIEW-ONLY (never paid) → DELETED**

- `TRIAL` — every module, for the trial days the platform owner set (30 by default).
  New files are refused once the trial storage limit (if one is set) is reached.
  *Storage is not a status:* in any state, a company at its storage allowance
  (trial MB, or the paid allowance in GB) cannot add new files and can do
  everything else; freeing space or adding storage lifts it at once.
- `PAID` — exactly the modules and logins bought, until the paid-until date.
  Plan changes follow the owner's Q-L rule as revised on 31 Oct 2026 (the way Zoho,
  Microsoft 365, Adobe and Freshworks bill): **adding** modules, logins or storage
  packs on the same billing period starts today and keeps the renewal date — only
  the difference is charged, for the days left, and everything ends on one date;
  switching **monthly ↔ yearly** starts a new period today with credit for the
  unused days; a **renewal** starts the day after the current period ends; a
  **smaller plan** is booked for that day, nothing is charged or refunded now, and
  everything paid for stays usable until then.
- `VIEW-ONLY` — the trial or paid period has ended. Everything opens, prints and
  exports; nothing new can be saved except paying for a plan. Never locked out.
- `DELETED` — only a company that has **never paid**, after no one has signed in for
  the deletion days (90 by default), with an e-mail warning every 15 days and at
  least one warning a full interval old. Recorded in `saas_deletions`. A company that
  has ever paid is never deleted automatically.

### Sign-up code (`selfserve_signups.status`)

> **CODE_SENT → CREATING → DONE**, plus **DUPLICATE**

- `CODE_SENT` — details given, a 6-digit code e-mailed (stored as a hash; valid 30
  minutes, 5 tries, "send a new code" resets both).
- `CREATING` — the right code was entered; claimed so a double press builds one company.
- `DONE` — the company exists; the password and code hashes are erased.
- `DUPLICATE` — the e-mail gained a workspace meanwhile; nothing created.

### Plan payment (`saas_orders.status`)

> **CREATED → PAID** · **PAID → PART_REFUNDED** · **PAID / PART_REFUNDED → REFUNDED** (owner, 8 Nov 2026)

- `CREATED` — the price was worked out and the payment window opened; what was
  ordered is recorded here.
- `PAID` — Razorpay's signature checked; exactly the recorded order applied, once. A
  repeated callback finds no CREATED order and changes nothing.
- No new status. The order also records the GST charged with it, and, when GST was
  charged, the moment it becomes `PAID` it takes the next platform tax-invoice number
  (`invoice_no`, one series per financial year). A replayed callback takes no second number.
- **GST invoice register.** The tax invoice is also written to the platform's GST invoice register
  (append-only). A **correction** to the buyer is a new entry for the same number that keeps what it
  replaced; the latest entry is the invoice as it stands. There is no new status, and an invoice
  is never deleted or renumbered.
- **Applied once, never lost (8 Nov 2026).** Every company payment — plan, add-ons and,
  from now on, AI actions (`kind='ai'`, which used to have no order and could be added twice
  by a repeated callback) — goes CREATED → PAID exactly once, by whichever comes first: the
  page that returns from Razorpay, Razorpay's signed notice (`/razorpay-webhook`), or the
  check that asks Razorpay about every order still CREATED (when the company opens Your
  subscription, when a payment cannot be confirmed, and nightly for every company). Only a
  captured payment of exactly the recorded amount is applied. What the company had just before
  is kept with the order (`before_json`), so a refund can put it back.
- `PART_REFUNDED` / `REFUNDED` — the platform owner refunded part / all of the payment
  (Super Admin → Companies → Manage → Payments & refunds). The owner's rules:
  - **No refunds as a rule** — every company has a free trial first.
  - **Bought by mistake** (extra logins, a module, storage, the wrong period): refunded only
    within **3 days** of paying (`saas_refund_days`, default 3).
  - **Paid twice for the same thing**: within **15 days** (`saas_refund_dup_days`, default 15 —
    owner, 8 Nov 2026).
  - **Our own error** (a wrong price, or it could not be switched on): any time, once the platform
    owner confirms it was ours.
  - **Full refund** ends what that payment bought, today: a renewal is cancelled (the plan ends
    on its earlier date); an addition is taken off (back to exactly what the company had before);
    the payment that started the paid plan leaves the company **VIEW-ONLY** (data only — the trial
    is not given back). Refused while a later payment changed the plan (refund that one first).
  - **Part refund** takes back exactly the chosen logins, modules or storage packs that payment
    added, at once; the rest of the plan runs to its date. Logins can never go below the people
    active — they are deactivated first.
  - AI actions are refunded as a whole; this month's unused top-up is taken off.
  - Money first: if Razorpay refuses, nothing changes. A refund is recorded once (`saas_refunds`,
    STARTED → DONE / FAILED; a form sent twice is refused), shown as a minus line in the
    company's Payment history, and e-mailed to the company's owner.
  - **GST credit note.** A refund of a payment that had a tax invoice issues a credit note
    (section 34 CGST Act) from its own series per financial year (`CN/2026-27/0001`), against
    the invoice's number and date, with the reduced taxable value and tax. It is written to the
    same register, nets off in the month's totals and the accountant's CSV, opens for printing,
    and is never corrected (its invoice is).
- **Paid twice for one order** (`saas_payment_extras.status`: **OPEN → REFUNDED**) — a second
  captured payment found for an order already PAID. Nothing was given for it, so the platform
  owner refunds it in full within 15 days of it arriving — after that only when the owner ticks
  that it was our own error; nothing else changes.

### The coordinator's "newly opened — no work order yet" list (owner, 14 Nov 2026 — options C + D)

An OPEN contract with no work order under its number is on the coordinator's list (Raise a call, and the
dashboard count) **from its start date until its end date** — an annual or rate contract signed for work
from a later date waits under "Starting later", and one that ended with no work drops off. A coordinator
can put one aside — "No work yet — remind me on <date>" (after today, not after the contract's end), with
an optional note (`partner_contracts.fresh_snooze_until/_note/_by`); it returns by itself on that date, or
at once with "Back on the list now". Not a contract status — the contract stays OPEN throughout.
