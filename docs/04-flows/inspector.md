# Flow — INSPECTOR

The field engineer: goes to site, checks in, does the inspection, writes and submits
the report, then closes the job and files their expense/time voucher. **Phone-first,
patchy 4G** (offline queue). Least-privilege: no permissions, `idems` module only
(`access.php:464-465,360`); identified by having an `inspector_id`. The phone-first field UI
(My Jobs, site check-in, My Voucher, the stripped job view) triggers on `is_field_inspector()`
— **INSPECTOR or SR_INSPECTOR** (a senior inspector who also does field work), or any
non-management login seated on an inspector record (R7).

```mermaid
flowchart TD
  A[Login → / dashboard<br/>inspector branch: My Jobs KPIs] --> B[/my-jobs → open a job/]
  B --> C[Site check-in<br/>arrival/departure punch]
  C --> D[/document-new?job=&call=<br/>prefilled → pick type → Save/]
  D --> E[/document-fill → write body/]
  E --> F[Submit for review<br/>completeness gate must pass]
  F --> G((Handoff: report → Vetter/Approver))
  B --> H[Close the day & confirm its expenses<br/>/job-close · own visit day → /voucher-day]
  H --> I((Handoff: closed job → Finance /to-bill))
  H --> J[/the claim for the period fills itself → Submit/]
  J --> K((Handoff: voucher → approver))
```

**Landing:** `/` → `views/dashboard.php` **inspector branch** (`dashboard.php:23-43`):
attendance widget + the **personal KPI board** — the same universal
`connect_kpi_board`/`connect_kpi_render` engine that powers the client and
freelancer dashboards, here at `audience='inspector'` scope (own `inspector_id`):
**Active jobs · Reports to write · Jobs overdue · Ratings · Completed** (Stage 1 B1 names; the same definitions as the Operations home, `lib/opskpi.php`), with one-tap
attention chips (reports to write / jobs overdue) — plus quick-action cards ("All my
jobs", "My Voucher") and the "Your pending tasks" panel. Least-privilege: the
board shows **no money figure**; the monthly voucher stays a link, not a total.

**Walkthrough:**
1. Land on the personal dashboard; tap into **My Jobs** (`/my-jobs`) — job cards + a week/month schedule.
2. Open a job (`/job?id=`). *(An assigned inspector can open and act on their own job even without the jobs module, via the owner bypass in `ops_module_gate()`. **Whichever office runs the job** (owner, 9 Dec 2026): a Mumbai inspector allocated to an Ahmedabad order opens it, reads and attaches its QAP / ITP and sees its check-in photo — the job's own inspector, main or per-day, is never told it is "outside your office / branch scope". An inspector who is not on the job is still refused.)*
3. **Site check-in** — arrival/departure punch (`/site-checkin`, `job_detail.php:263`); the timesheet is built from these punches, geofenced if enabled (`job_detail.php:204-219`).
4. **New report** → `/document-new?job=&call=` (`job_detail.php:504`) — prefilled (client/vendor/PO/scope carried from the call), pick the report type, Save.
5. **Fill** → `/document-fill?id=` — write the body (dictation/AI-polish helpers available).
6. **Submit for review** → `/document-submit` (`idems.php:4392`). A completeness gate must pass first (`idems.php:4399-4409`); untouched text fields default to "NA".
7. **Close the day & confirm its expenses** (Expenses Phase 1, owner 17 Nov 2026 — design v3 screen 1). "Close the day" on `/my-jobs` or the job opens `/job-close`; a multi-day job's own visit day is closed on the job's day-by-day panel (the engineer allocated to that day may close it) and leads to `/voucher-day`. **Today's expenses** are already filled in: travel = the usual distance for that site × the rate of his band or profile, the per-day allowances that are "added by itself", and a tick box for each one "added when he ticks it" (e.g. *Outstation today*); each figure says where it came from. A different distance than the approved usual one needs a reason (the approver sees it in amber). **＋ Add a bill** (ticket, hotel, cab: amount + photo) or a "no bill" expense (auto-rickshaw, food: amount + a short note, within its daily limit) — only the types his band or profile allows. Then **Close the day** — "no expenses today" is fine. The lines go into his claim for the period by themselves, with job, client, site and date; nothing is written to the job's `expenses`. If a coordinator closed the job, the day appears on his claim as "needs its expenses confirmed".
8. **The claim** → `/vouchers` → the period (weekly, fortnightly or monthly — the company setting). One card per day and job (job no., client, site, amounts), the total on top, "It will go to: N+1 → … → Finance", then **Submit ₹…**. He can change or remove his own lines while it is a draft and within the deadlines (a day's expenses for 8 days after the day, the claim within 8 days after the period — the owner's values, settings). After a deadline it is locked: he taps **Ask to reopen** and only his N+1 can reopen it, with a reason. "Not for a job" types (e.g. a courier from home) appear under **＋ Add an expense** only when switched on for his band or for him. A bill needs its photo before he can submit. He no longer types the advance — Finance enters it when paying. An older month voucher still opens with its own figures, and its month sheet (hours, days off, amounts per head) stays available while it is a draft; "Pull working days" is kept there for those months.

**The job view is phone-first and stripped for the inspector.** The job screen
(`views/ops/job_detail.php`) is shared with coordinators and managers, so it carries
desk/commercial panels the field engineer neither needs nor can act on. For a user
whose role is `INSPECTOR` (`$fieldInspector`, `job_detail.php`) those panels are
**hidden, not merely collapsed**:
- the **communication log** (client/coordinator correspondence),
- the **"contract number not available"** notice (a commercial gap they cannot cause or clear — work is never actually blocked for it),
- the **client-bills** panel ("Charged to the client — bills required"),
- the whole **Expenses & profitability** fold (client-billable cost is the coordinator's; profitability is managers-only).

With nothing left on it, the **Money tab stops appearing** for the inspector, leaving
**Overview** (who to contact / where to go, full job details, client documents),
**Schedule & site** (site check-in, day-by-day plan) and **Reports & QA** (QAP,
report formats, hold/witness points, approval status). Their own travel and
out-of-pocket expenses are pointed to on the **Site check-in** panel ("Travel &
expenses go on your voucher"), so no inspector-facing guidance is lost by dropping
the Money tab. This is a **visibility** change only — no permission changes; a
coordinator, manager or anyone holding the money permissions still sees the full record.

**Decision points:**
- **Job close is gated by business rules:** report upload date required unless NOREPORT (`ops.php:5581`); the chargeable bill must be on file (`ops.php:5602`); both site check-ins must exist or the close is bounced (a manager can override with a recorded reason that dents the rating, §WO-9 `ops.php:5609-5628`).
- **Report path forks on the vetting gate:** Submit → `VETTING` (to a vetter first) if the gate is on, else straight to the approval chain (`idems.php:4428-4436`). The gate is a single admin switch — **Settings → Vetting checklist** (`/vetting-checklist`), "Require technical vetting before approval" (`vetting_gate_required`, off by default; Release Notes are always exempt). See `docs/edge-cases/07-vetting-review-approval.md §13`.
- **Release Note — not yet** (owner, 3 Dec 2026, answer C): on an issued report the blocked Release Note box is folded behind **Show**; its reasons and links are unchanged inside. "Create the Release Note" and "Open Release Note" stay open.
- **Read the draft before you submit:** the report detail's primary **"📄 Download draft"** button (and *More ▾ → PDF (draft)*) gives the inspector the report as a PDF **watermarked DRAFT** at any point before it is issued — no submit or approval needed. Read it over, then submit for review (`ops_idems_pdf`, `idems.php:7648`).

- **Your own reports only (R2, owner 16 Nov 2026; point 5, 17 Nov 2026):** you open, edit and submit the reports where you are the inspector, or which you created. Another inspector's report no longer opens at all — not its page, PDF, Word copy or files, and the register and search do not list it ("This is another inspector's report …"). The one exception is a report whose approval chain names you as an approver (and a Senior Inspector's vetting / issue work).
- **Next stage of a work order (owner, 17 Nov 2026 — `QA-REPORTS/V51/29` §B):** when you are allocated a job on a work order that already has an approved or issued report, your job page shows **Continue the previous stage → ⏭ Start next stage report**. It makes *your* report with the next number of that series, filled in from the previous one (client, vendor, P.O., project, drawing, specifications, location, form and findings); you add this stage's result, inspection date, photos and signature. It says "Continues from <IRN>"; the earlier report is not changed. A Coordinator can also start it for you.
- **After you submit, it is out of your hands:** to change a submitted, approved or issued report, ask a Coordinator (or above) of the executing office. They send it back to you with a reason (it shows in *Returned for correction*), or — once issued — start a new revision (R1, R2 …) for you to correct; it then goes through approval and issue again (C2 / 0.3).

- **Writing the report (owner, 9 Dec 2026 — RPT-04 … RPT-09, version 2026.11.66):**
  - **One press:** "Save & submit for approval" on the fill screen saves what is typed and picked (Reviewed by /
    Approved by) and then sends it — the picks are no longer lost.
  - **Inspection start and end:** date + time for both ends, on a one-day job too; filled from the site check-in
    and check-out; the end cannot be before the start. Shown on the report page, PDF and Word copy.
  - **One report for the whole deputation:** a reporting-frequency choice on the job (per client / job). The days
    before the last close without it; the last day needs it; a second report of the same type on that job is
    stopped with a link to the existing one.
  - **Fewer boxes:** two paragraph boxes are open; the now-and-then ones (hold points, general remarks) fold under
    "+ More boxes" (the form designer's "Hidden by default" tick) and print only when filled.
  - **✨ Write it up from the QAP points:** writes "Details of inspection carried out" from the scope / QAP rows (or
    from points typed one per line) — standard wording, or AI when AI is switched on; nothing is saved until the
    inspector saves; ↶ Undo puts the box back.
  - **Photos:** each photo shows as a thumbnail at once with a count; a file that did not attach is named; the
    date-time, GPS, job and name are stamped on the photo by the server.
  - **Completeness:** one list matching the "N of M" count; each missing thing has a Fix button that opens the
    right screen with every missing box marked red.
- **Error-proof, less work (owner, 10 Dec 2026 — version 2026.11.67).** No permission is added.
  - **Only three things stop a report:** the quantities do not add up (Passed + Rejected + Hold more than
    Offered), an instrument is out of calibration, or the item table is empty. Pending / on-hold activities,
    open hold points, NCRs and missing photos show **amber** — a warning you read; the report still goes.
    They stop the **Release Note** instead, until a next-stage report completes them.
  - **Four steps on the fill screen** (Fill → Prepare → Check → Submit). **✨ Prepare report** fills the
    inspection write-up (witnessed and documents-reviewed listed separately), the current hold points, the
    previous hold-point status and the conclusion, and suggests the result (Rejected if anything is rejected,
    Accepted with conditions if anything is pending / on hold, else Accepted). You read and edit; ↶ Undo.
  - **QAP on the report screen:** upload the QAP / ITP right there. An Excel or CSV QAP is read by its column
    headings (clause, sub-clause, activity, quantum, TPI W/H/R/V) without AI and fills the scope table.
  - **Quantities:** type only Offered / Passed / Rejected / Hold. *Previously passed* comes from the earlier
    reports of the same PO; *Balance Qty* = PO − previously passed − passed; *Balance in this offer* =
    offered − passed − rejected − hold.
  - **Same work order:** starting a report where an earlier one exists asks "Continue from IR-x?" (next stage —
    everything carried, passed quantities move to Previously passed). The old PO lock is now a question:
    continue as next stage, start a new report anyway, or open the existing one. Hold points follow the work
    order (every job on the call).
  - **Printed by itself:** client call ref., date of the last inspection, Interim / Final, inspection days; the
    open hold points / NCRs, the attachments list, the photo count and the distribution.
  - **Optional:** instruments table *Range* and *Calibrated by* columns; an *Attendees* box (folded until used).
  - **Who sends back:** while the report is with the reviewer / approver only they send it back (from "Your
    decision"). Once it is approved the coordinator may send it back; after it is issued, a client comment lets
    the coordinator send it back as the next revision.

**Handoff points (named):**
- **Inspector → Vetter/Approver:** on submit the report leaves the inspector and shows on the approver's dashboard "Reports awaiting your approval" and their pending tasks (`dashboard.php:253`, `ops.php:6336`). A rejected report returns as "to fix & resubmit" (`ops.php:6370`).
- **Inspector → Report issuer:** once approved, an `idems.finalize` holder sees "to issue" (`ops.php:6342`) and produces the locked PDF.
- **Inspector/Coordinator → Finance:** closing the job (`closed_flag=1`) makes it appear in Finance's **/to-bill** (`booksui.php:123`).
- **Approvers never edit (V2):** an approver, Finance, the Master Admin or an Admin approves or sends back with a reason; none of them changes his lines or submits for him.
- **Inspector → Voucher approver:** submitting the voucher starts its approval chain (branch batch R5): it shows as "vouchers to approve" for the person the inspector reports to (N+1), then — if the amount needs it — N+2 and above and any role level the Master Admin set (a Business Director above an amount, for example; someone already signed is not asked twice), then Finance. Each approver sees the voucher only once it reaches them; nobody sees it because of their role (`lib/voucher_approval.php`, `docs/02` footnote 3). An approver may send it back with a reason; the inspector sees the reason on the voucher and as "voucher sent back — correct it", corrects it and submits again.

**Click-count — fill & submit a report:** open job (1) → New report → Save (2) →
Fill report (1) → write body + Save (1) → Submit for review (1) = **~6 clicks** (form
and body pre-populated from the job).

## Owner, 2 Dec 2026 — field rules and screens

- **Site check-in / check-out only on an inspection day** of the deputation (never in advance, never afterwards); on any other day the job page shows the reason instead of "Record this". Switch: Settings → Evidence & check-in (on by default).
- **Not on a leave day:** a day marked *On leave* allows no site check-in or check-out; once a site arrival is recorded that day it cannot be marked *On leave*; *On site* can be marked only on a day a visit is due.
- **Report sign-off:** *Reviewed by* and *Approved by* are picked from the people who may review / approve reports; the designation fills itself.
- **Screens:** Home (attendance, four boxes, your pending tasks, my jobs, my schedule, quick links), My Jobs (My Schedule · To Do · Completed), My Work and My Voucher on one aligned grid. On a phone the initials button (top right) opens Signature, Change password, Two-step sign-in and Logout.
- The deputation and report pages open with four aligned boxes; sales links fold into "Linked records"; Back leads to My deputations / My reports.

- **Forgot to punch in or out (owner, 5 Dec 2026).** On the deputation → Schedule & site, a past
  inspection day with no arrival or no departure shows "… missing" and **Add missed arrival /
  departure**: enter the actual time and why, Send for approval. Your manager accepts or rejects (with
  a reason you see); after a rejection you may ask once more. Allowed up to the number of days your
  company set after the inspection day. You cannot approve your own; the deputation waits for the
  answer before it can be closed.
- **Combined visit (owner, 5–6 Dec 2026).** When the coordinator has put several calls at one vendor
  into one trip, each of those cards shows "🔗 V-… · N calls · one punch". Check in and check out
  **once** — it is recorded on every call of the visit that is yours and due that day. Write a report
  for each call. Claim the journey **once**, on the call the deputation page names ("the journey is
  claimed on …"); on the other calls the travel is left empty.
- **A call you are on is cancelled or put on hold (owner, 6 Dec 2026).** Your Home shows a red card
  "Cancelled — do not go to site" (or "On hold") with the reason, and you get an e-mail. Press **Seen** — the
  office sees that you have read it. If it was cancelled on the day, you may still claim that day's travel.


### Owner, 6 Dec 2026 — a closed deputation is reopened by a manager

- You cannot reopen your own closed deputation. If something must be corrected after you closed it, ask
  the Operation Manager or Branch Manager — they reopen it with a reason, while it is not invoiced.

### Owner, 10 Dec 2026 (V69) — impartiality: my declaration, and "no conflict" before punch-in

- **My impartiality declaration** (`/my-declaration`; Home shows "Your impartiality declaration is due" with
  **Make my declaration** when you have none, or when yours runs out within the reminder days — example 30).
  Four Yes/No questions (money interest; designed / made / supplied / serviced such items or worked for one of
  them in the last 2 years; a relative or close friend there; a gift our gift rule does not allow or pressure on
  a finding) and the promise (confidentiality, gifts, report pressure, declare new conflicts). A **Yes** names
  the company (from the list, or typed if it is not ours) and says what the link is. Valid for a year; you can
  **update it any time** — earlier ones are kept. A Yes with one of our clients or vendors goes to Quality as
  an open item, and until they decide it you are not put on that company's work.
- **Before your first punch-in on a job** (top bar **📍 Punch in**, or the job's Site check-in → Arrival) a box
  shows who is involved — the client, the vendor / manufacturer, the site and the end user (if a report names
  one). Tick **I have no money interest, past work or employment, relative or close friend, gift or pressure
  linked to any of them** and press **✓ Confirm and punch in**. It is recorded on the job with your name and
  the time, and not asked again on that job. If you do have one, press **I have a conflict**, choose the
  company and the kind, write a few words and **Send to my coordinator — do not start**: no arrival is
  recorded, your coordinator is told to change the engineer, and Quality has it on the register.

### Owner, 11 Dec 2026 (V71) — a client rejected your issued report
- Once the coordinator has sent it back to you (Rev N), your **Home** shows at the top
  "📝 IR-…/R1: the client rejected it ('<their note>'). Correct it and submit again." with **Open and correct**.
- The report is also in **My Work → Returned for correction**, and the report page shows
  "↩ Returned for correction — rejected by the client after issue … by <client person> (client)" with the reason.
- The line goes away when you submit the corrected revision. Nothing is shown before it is sent back
  (there is nothing for you to change until then).