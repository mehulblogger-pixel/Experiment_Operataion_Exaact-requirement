# Flow — Client & Vendor Portals (summary)

These are **separate login worlds** with their own permission systems, **not** in
`ORG_ROLES`. This pass (Option A) summarises them; a full role-by-role treatment is
listed as follow-up work in `99-gaps-and-risks.md`.

## Connect — one public front door (`/connect`)

The single URL to share for the marketplace. `connect_front_route()` (dispatched in
`index.php` before `require_login`, view `views/ops/connect_front.php`) renders one
page with three "create account" paths — **professional** (`/pro/register`),
**hiring** (`/join?type=COMPANY`), **agency** (`/join?type=MANPOWER_AGENCY`) — and two
labelled sign-in buttons: **professional** (`/pro/login`) and **company/agency**
(`/portal/login`). The individual login/register pages cross-link back to it and to
each other, so nobody lands in the wrong world. It's a thin unifying door over the
existing engines — no auth or data model changed. When Connect is enabled, an
**unauthenticated visitor to the site root is sent to `/connect`** (the marketplace
is the public face); signed-in staff still get their dashboard at `/`, and reach
their own sign-in at `/login` (linked from Connect's footer). The redirect is
guarded by `connect_enabled()`, so a staff-only / fresh install is unaffected.

## Client portal
- **Engine:** `lib/portal.php`; screens `views/portal/*`; permission check `pcan()`;
  per-user rights managed at `views/ops/portal_users.php` / `portal_user_perms.php`.
- **Who:** a client's own staff. Two ways in — (1) **self-service**: a company or
  agency registers itself at the public **`/join`** page (`connect_org_register`),
  which **auto-approves** and immediately provisions a business-partner party, an
  ACTIVE `cx_organisations` record and a working portal login (no admin step —
  verify later); or (2) **invited** by the branch (`portal_invite`, the invitee
  sets their own password from the link). Individual freelancers use `/pro/register`
  instead. All three are marketplace-facing logins scoped to their own data.
- **Typical journey:** log in → dashboard → see **their own** calls, reports and
  invoices; raise a complaint; where enabled, **decide report acceptance**
  (`views/portal/report_decide.php`).
- **Hire manpower (Connect marketplace):** with the `market.post` right, a client
  posts a technical-manpower requirement straight to the open board
  (`views/portal/hire.php` → `cx_requirement_create(..., $post=true)`). The posting
  form carries the **engagement terms** the ops desk uses — **deputation basis**
  (man-days / man-months / long-term deputation / continuous / regular frequency),
  **rate model** (all-inclusive vs fee-only-expenses-extra) and **voucher cadence**
  (per-day vs per-deployment). These are stored on the requirement
  (`cx_requirement_save_terms`) and **inherited by the engagement** at booking, so
  the voucher model (K21) is fixed from the moment the client posts. The client then
  shortlists and awards its own applicants (`views/portal/hire_req.php`). This uses
  the existing `market.post` permission only — no new right is introduced.
  After awarding, the client **records the booking** on the same page ("Record your
  booking": how it is booked, how many days or months, from and to). The rate shown
  is the agreed one and only the company changes it; once the job has gone to
  billing the booking is locked (owner, 11 Nov 2026).
- **Review vouchers (Connect marketplace):** the platform is a **matchmaker**, not a
  paymaster — the professional claims their fee + **actual** expenses (with receipts,
  after the inspection; no advances), and the **client who posted the job** reviews
  the claim. On the awarded job (`portal/hire-req`) and the voucher page
  (`views/portal/voucher.php`) the client sees the fee, the day lines, the expense
  heads and the **receipts** (served ownership-scoped via `portal/voucher-file`), and
  either **returns it for clarification** with a note (→ the voucher's `REJECTED`
  state, note recorded; the professional reopens, revises and resubmits) or
  **approves** it (→ `APPROVED`). Gated by a new client-portal permission
  `market.vouchers`; ownership is by the voucher's `poster_party_id`, so a client
  only ever sees vouchers on its **own** posted jobs. No new voucher status — the
  client is simply the reviewer for a client-posted engagement.
- **Agency bench (Connect marketplace, self-service):** when the signed-in portal
  user's party is an **ACTIVE manpower/recruitment agency org** (`portal_agency_org`),
  a **“My bench”** tab appears (`views/portal/bench.php`, route `portal/bench`). The
  agency manages its **own private roster** (`cx_bench`, org-scoped), puts people
  forward to open requirements (`cx_bench_alloc`), and confirms/releases those
  allocations — reusing the same `connect_bench_*` engine the coordinator desk uses,
  scoped to the agency's own org id. A plain client never sees the tab (the route
  404s); one agency can never see another's roster. **No new permission** — the tab
  is gated by the data (being an agency), not a right. The **bench is private**: these
  people are never written to the shared self-listed pool (`cx_professionals`).
- **One person's reach (branch batch, 16 Nov 2026):** a person limited to some
  sites sees and approves the deputations and attendance periods of those sites
  only (DEF-CP-003), and every person's Alerts show only what that person may
  open — their portal permissions and site limit (DEF-CP-002). See doc 02,
  "The site limit and the alerts".
- **Staff side:** staff manage the portal people of their own office's clients
  only (company-wide roles: all). "New link" e-mails a fresh sign-in link to the
  client person; staff never see it. "Change permissions" edits exactly the
  person clicked (DEF-DIR-005, fixed at the root in `view()`: the page frame now
  runs in its own scope). "Accept & raise the call" is refused for a client on
  hold (D-12), and the request stays open (DEF-FLOW-007).
- **Batch 2 (owner, 17 Nov 2026):** "What clients have asked for" and every
  answer to a request are for the staff member's own office's clients only
  (company-wide roles: all) — point 11. A person limited to some sites now sees
  only those sites also in the portal assistant, the "reports to accept or
  reject" count and the dashboard's deputation and report tiles — point 12. See
  doc 02, "Batch 2".
- **Boundary:** a client sees only their own records — never other clients', never
  internal money/cost figures. Marketplace postings are scoped to the poster party
  (`cx_requirements_for_party`); an agency's bench and allocations are scoped to its
  org id.
- **Owner, 6 Dec 2026 — the doors that make a call, and the client portal.** "Ask us for an inspection" is
  drop-downs of the client's own data only: its own open contract / order (or "a new piece of work"); what to
  inspect = that contract's own lines (else the inspection-type list); the vendor = only the vendors on this
  client's own quotations (and their sites), contracts and past calls, plus **"Other vendor — type the name"**
  (the coordinator sets it up); the site = that vendor's own addresses; the wanted-by date; an optional note.
  Contact name and telephone come from the login. There is no executing office. The request goes only to the
  coordinators of the office holding the contract (else the client's home branch). Every list is read with the
  client from the session — a vendor, contract, line or site of another client typed into the post is refused.
  Checked page by page: calls, a call and its deputations, reports, invoices, requests and the new lists show
  only this client's data (guard rail `tests/test_call_doors_1206b.php`).

## Vendor portal
- **Engine:** `lib/cvp.php`; screens `views/vendor/*`; logins in `vendor_users`.
- **Who:** a vendor/manufacturer whose goods are inspected.
- **Typical journey:** log in → dashboard → see **their own** inspection activity and
  raised issues; respond to issues.
- **Boundary:** scoped strictly to that vendor's own activity.
- **Staff side (batch 2, owner, 17 Nov 2026 — point 10):** staff manage the
  vendor portal people of their own office's vendors only (company-wide roles:
  all), exactly like the client register. "New link" e-mails a fresh sign-in
  link to the vendor person; staff are told only whether it was sent and never
  see the link. A brand-new invitation still shows its link once.

## Marketplace professionals and passports

- **Only a Marketplace professional has a passport** (`/pro/profile`, shared as
  `/p/<token>` from the professional's dashboard). A company's own team members
  have none (owner, 17 Nov 2026 — plan 29, point 14 / D): the staff "Team
  passports" screen is gone, and an old link made for a team member shows "This
  passport is not available." A professional's passport is unchanged, also when
  that professional is linked to one of the company's team-member records.

> Because these use `pcan()` / `vendor_users` rather than the staff `can()` model, none
> of the staff permission matrix (doc 02) applies to them. Keep them documented
> separately so the two access surfaces are never conflated.

### Client portal "Recent activity" (V68, owner, 10 Dec 2026)

The client's Home shows only its **own** issued reports (issued, accepted / rejected by the client) and its
**own** invoices and credit notes — dated by the record's own date (invoice date, issue date, decision date).
It never shows the company's internal notes (sales notes, notes on an invoice, payment chasing), a report that
is not issued yet, or another client's record. Before V68 an invoice note could be filed under the wrong
client; that was fixed at the source and old notes were moved once (the move is in History).

### Client portal overview in the staff frame (V73, owner, 11 Dec 2026)
- The portal now has the same left menu and slim top bar as the staff Sales and Operations screens: the menu
  in three groups (Hiring · Inspections · Requests & account), the company name in the top bar, the 🔔 alerts
  bell with its count, the person's name and Sign out. On a phone: a bottom tab bar (Overview · Calls ·
  Reports · Invoices · More — "More" opens the full menu).
- The overview, in the owner's mockup order: greeting ("Good evening, Priya" · Administrator overview) → the KPI
  tiles (the staff colour-headed cards) → Awaiting your action (reports to accept or reject, overdue invoices) ·
  Technical manpower pool (if they may hire) · Recent activity → Operational summary (open work orders,
  reports issued, invoiced not settled, requests awaiting reply — each opens its list) → Latest reports and
  Open work orders side by side, with result / stage pills and "View all".
- Same figures as before, nothing new counted; there is no period picker because no figure is by period.
  The "Open concerns" tile opened a page that did not exist; it now opens Complaints & appeals.
