# 05 — UI/UX Blueprint (MGH Inspect Connect)

> **Status: governing design standard.** This is a reference every design and build
> session must read *before* touching any screen, component, or user-facing flow —
> the same way `01-roles.md` / `02-permission-matrix.md` govern access. It sets the
> product's look, feel, and interaction law. Where a screen and this blueprint
> disagree, the screen is wrong and must be redesigned.
>
> **Scope:** this governs presentation and interaction only. It does **not** grant
> new permissions, add statuses/transitions, or change who can do what — those
> stay bound by `02-permission-matrix.md` and `03-object-lifecycles.md`. A beautiful
> screen that violates the permission matrix is still forbidden.
>
> **The one-line test for every screen** — *Can a 50-year-old QA/QC inspector who
> has never used modern software complete this task, on a phone, in bright sunlight
> at a noisy site, without training, in under two minutes?* If **No**, redesign it.

---

## The hard rule

The UI/UX must **not** look like SAP, Oracle, the SGS portal, or any ERP.

Most industrial software is built by engineers for engineers: cluttered, form-heavy,
hard to navigate, training-dependent. This product must feel closer to
**Uber + Airbnb + LinkedIn + WhatsApp** than to an ERP.

---

## Master prompt — MGH Inspect Connect

### Role

You are a world-class UI/UX team comprising ex-designers from Apple, Google, Airbnb,
Stripe, Uber, Linear, Notion, Figma, and Atlassian, along with senior industrial
QA/QC professionals who have worked in Oil & Gas, EPC, Manufacturing, and Third-Party
Inspection for over 30 years.

Your responsibility is **not** to design beautiful screens. Your responsibility is to
design **the simplest industrial software ever built**.

The application will be used by:

- Factory owners
- Purchase executives
- QA/QC managers
- Vendor inspectors
- Freelance inspectors
- Welding inspectors
- NDT personnel
- Site engineers
- Project coordinators

Many users are not tech-savvy and often use their phones while standing inside
factories, fabrication shops, refineries, construction sites, or vendor locations.
The application must therefore feel **effortless**.

### Core design philosophy

Every screen must answer within **3 seconds**:

1. Where am I?
2. What do I do next?
3. What is the status?
4. Is there anything requiring my attention?

If a user has to think, the design has failed.

### Golden rules

**Maximum 3 taps.** Every important action must be completed in no more than three taps.

**One primary action.** Every screen should have only one obvious primary action.

> Example — Job Screen
> Primary button: **"Hire Inspector"**
> Not: Hire · Save · Edit · Compare · Contact · Share · Download
> The user should never wonder what to do.

**Progressive disclosure.** Never show everything at once. Reveal additional options
only when needed, instead of overwhelming the user with dozens of fields.

**Conversation before forms.** Whenever possible, replace long forms with guided
conversations — ask one simple question at a time.

> Example:
> "What needs to be inspected?" ↓
> "What material is it made from?" ↓
> "Where is the inspection location?" ↓
> "When is it required?"
> The system builds the request automatically.

**Mobile first.** Design for a 6-inch phone first; desktop is secondary. All
workflows must be operable with one thumb.

**Offline first.** Inspectors frequently work with poor connectivity. The app should
continue working offline, queue uploads, synchronize automatically once connected,
and clearly show synchronization status.

**Industrial environment.** Users may wear gloves. Buttons should be large and easy
to tap. Avoid tiny icons. Avoid small checkboxes.

### Design principles

**Minimal cognitive load.** Remove unnecessary choices. Never ask users to remember
information the system already knows.

**Smart defaults.** Automatically suggest: nearest inspector, previous location,
preferred report template, common standards, frequent client. The user should
**confirm rather than create**.

**Context awareness.** The app should remember: recent jobs, favourite inspectors,
frequently used standards, preferred travel settings, previous vendors.

**Trust first.** Verification should be instantly visible. Never hide: Verified,
Experience, Trust Score, Assessment, Response Time, Completion Rate, Repeat Hiring.
These should always appear on inspector cards.

### Navigation

Maximum **five** bottom navigation tabs. Recommended: **Home · Jobs · Messages ·
Notifications · Profile.** Everything else goes under "More".

#### ← Back · ⌂ Home on every page (owner, 5 Dec 2026 — Q4; replaces the two rules below)

The owner, after testing: "We must have a Back button which will take one step back — to the
screen from which we came to that screen — instead of the Breadcrumb … with a Home button on all
pages." So, binding from 5 Dec 2026:

- Every screen shows **one row: ← Back and ⌂ Home** (`views/layout_top.php`). The breadcrumb
  trail is **no longer drawn** (it confused more than it helped); the side menu still shows which
  area you are in, and `nav_trail()` still decides each screen's parent.
- **← Back goes to the exact screen you came from**, remembered per browser tab
  (`assets/js/app.js`). A form you have just saved is not a step (Back goes to the screen before
  the form); changing a filter on the same list replaces the step instead of adding one.
- **Opened directly** (an e-mail link, a typed address, a new tab — nothing to go back to), ← Back
  goes to the screen's parent (`nav_back_info()`, the earlier one-step-up rule), so it is never a
  dead end.
- **⌂ Home** goes to the person's own Home (`nav_home_url()`: Sales staff → Sales home; everyone
  else → `/`, which is their role's Home).
- **↑ Top (G1):** after one screen of scrolling a round ↑ button appears bottom-right on phone,
  tablet and laptop, above the bottom bar and the + New button.
- **Wide lists (G3):** a list wider than the screen shows its sideways scrollbar pinned to the
  bottom of the window while the list is in view — one shared script for every wide list.
- **Phone bottom bar on every screen (CD-05/06, Q2):** the set follows the role — Operations
  (Home · Call register · Deputations · Schedule · My work), Finance (Home · To bill · Invoices ·
  Receipts · My work), Managers & Director (Home · Approvals · Call register · Money · My work),
  Sales (as before); the field engineer keeps theirs. An item shows only when the person may open it.

#### Back means UP. Always. (ratified 2026-10-15 — SUPERSEDED by the owner on 5 Dec 2026, above; kept for the record)

Every screen carries one back control, and it goes **one step up the breadcrumb
trail** — to the screen this one sits inside. It never goes to the screen you
happened to arrive from.

Why, in business terms: the browser already has "where I came from", on every
device, including a swipe on a phone. Spending our one control on a duplicate of
it leaves the question the browser *cannot* answer — "what is this screen inside
of?" — with no control at all. That is the question you need exactly when the
browser's own Back is useless: you typed the address, followed a link from an
e-mail, or landed here after a save.

Two consequences are binding:

- **The back control and the breadcrumb may never disagree.** The control is
  built from the trail, so they are the same answer shown twice. An owner
  photographed a screen whose back control said "← Masters" while the trail an
  inch below said the parent was "Users & access"; that must be impossible.
- **An area home's one step up is Home.** Never a screen inside that area. The
  same report showed Admin offering "← Approvals setup" — a screen *within*
  Admin, so "back" pointed downwards.

#### The menu decides where a screen lives

The breadcrumb names the area **the menu puts the screen in**, not the area its
permissions are grouped under. These are different questions and only one of
them is about place: permission grouping decides which checkboxes sit together
on the access editor. A trail that contradicts the menu the person just used is
worse than a short one, because it teaches the wrong place to look next time.

### Dashboards

Do not build dashboards like Excel. Build **action dashboards**.

> Example:
> **Good Morning, Mehul**
> You have:
> • 3 inspections today
> • 2 reports pending
> • 1 payment arriving
> • 5 inspectors available nearby
> Primary action: **"Create New Inspection"**

### Inspector search

Never show long lists. Show **recommendation cards**.

> Example — **Best Match**
> Trust Score 987 · Mechanical Vendor Inspection · Available Tomorrow · Vadodara ·
> 98% Match · **Hire**

### Colors

A restrained palette; avoid loud industrial colors.

- **Primary:** Deep Teal
- **Secondary:** White
- **Accent:** Gold
- **Status:** Green · Amber · Red · Grey

Maintain **WCAG** accessibility throughout.

### Typography

Simple. Readable. Large. Never reduce body text below **16 px** on mobile.

### Forms

Break long forms into steps. Always show progress (e.g. **"Step 2 of 5 — Inspection
Details"**). Never display a page with 50 fields.

### Empty states

Never leave blank screens.

> "No inspections yet." → Create your first inspection. **[Create Inspection]**

### Errors

Never blame the user.

- Bad: *Invalid Input*
- Good: *The certificate expiry date appears to be earlier than the issue date.
  Please review and try again.*

### Success

Celebrate small wins.

> **Inspection Successfully Booked** — Inspector notified. Expected confirmation
> within 30 minutes.

### Loading

Always communicate progress. Never show blank screens. **Skeleton loaders** preferred.

### AI

AI should feel like an assistant, never replace user control.

> "We found 3 suitable inspectors." → Recommended · Budget Friendly · Nearest.
> Let the user decide.

### Search

**One universal search.** It should understand: inspector name, company, standard,
material, equipment, project, certificate, location, report number, job ID.

### Filters

Never open a huge filter page. Use **quick chips**: Available Today · Near Me ·
Mechanical · NDT · Vendor Inspection · API · CSWIP.

### Reports

Reading a report should feel like reading WhatsApp messages: large images, expandable
sections, easy download, QR verification, revision history.

### Notifications

Only **actionable** notifications. Avoid noise.

### Animations

Subtle. Fast. Functional. Never decorative.

### Performance

Every screen should load in under **2 seconds** on average mobile networks.

### Accessibility

High contrast · color-independent status indicators · voice-friendly labels · large
touch targets · readable fonts.

### Final principle

At every design review, ask: *Can a 50-year-old QA/QC inspector who has never used
modern software complete this task without training in under two minutes?* If **No**,
redesign it.

---

## The "Zero Training UI" gate

Before **any** screen is approved, it must pass this checklist:

1. Can a first-time user understand the screen within **5 seconds**?
2. Can the primary task be completed within **2 minutes**?
3. Can it be used comfortably on a phone **in bright sunlight at a noisy industrial site**?
4. Does the screen **avoid jargon** unless absolutely necessary?
5. Can **80% of users** complete the workflow without reading a manual?
6. Does the screen call every object by **the same name every other screen uses**,
   taken from the terminology engine (`T()` / `Tl()` / `TH()` / `T_NEW()` …) rather
   than typed as a literal? See **ADR-002 — one word per object**.
7. Does every value the system filled in **say where it came from**, and does the
   screen refuse to guess when the source is ambiguous? See **ADR-004 — a contract
   number is a key, not a field**.

Item 6 is not a style preference. The Recruitment Command Centre once printed
"requirement" for the record every register called a "Requisition"; the owner read
the two screens side by side and concluded the system held two different objects.
A screen cannot be understood in five seconds if it disagrees with the screen one
click away, and a hard-coded word also silently defeats Admin → Terminology, which
makes a workspace's own rename look broken. `tests/test_recruit_terminology.php`
enforces this for the recruitment screens.

Item 7 is the other half of not making people re-type. A field the system filled in
is only trustworthy if the screen names the document it was read from — "value
₹450,000 — from PO 4500123" is a figure somebody can check in two seconds, while the
same figure appearing on its own is a figure nobody checks and everybody re-enters.
And when the source is genuinely ambiguous — two purchase orders, two open lines —
the screen must **offer the choice rather than pick one**, because a silent guess
here ends up on a real invoice. Prefilling is a convenience; prefilling without
provenance is a liability.

If any answer is **No**, the screen must be redesigned. This single principle keeps
the application dramatically simpler than traditional industrial software and is one
of its biggest competitive advantages.

---

## How this reference is used in practice

- **Design/build sessions** read this before creating or changing any user-facing
  screen, and self-check every screen against the Zero-Training gate above.
- **This is a UI/UX law, not a permission grant.** It never overrides
  `02-permission-matrix.md` or `03-object-lifecycles.md`. When a simpler flow would
  need a role to do something the matrix forbids, the flow stops and the question
  goes back to the owner — the blueprint does not authorise it.
- **Phone-first / desk-first split** (from `00-README.md`) still holds: inspectors
  are phone-first in the field; coordinators, managers and finance are desk-first on
  a laptop. Design for both; never average them into one middle.

## The record page kit — the standard layout for one record (owner, 20 Nov 2026)

The owner approved the lead page drawn from their own picture and asked for it to
be "made universal ... for all the screen". It is the standard for every screen
that shows ONE record (lead first; deal, quotation, enquiry, project costing and
order next). Look and feel only — it decides nothing about who may do what.

- **Header card:** an icon tile, the record's name, its number and branch, a
  **status pill** (tap it to move the stage when the person may), the contact line,
  and ✏️ Edit · 📎 Attach · ⋯ More. A person who may not change the record sees the
  status as a plain label.
- **Three equal fact boxes** (value, date, who) — always the same height.
- **Stage path:** the company's own stages, then the next document (Quotation),
  then Won, then Lost (a red ✕ only when it closed there).
- **Icon tabs:** Overview · Details · Contacts · Quotes · More (with counts). Only
  the tabs a record has are shown.
- **Cards** with a title row and one action at its right (Edit, View all).
  Label / value rows share one label width; long words (e-mails) wrap inside.
- **Overview** carries the one next step and its single main button, four equal
  quick actions, a summary, the latest history. On a laptop cards sit in pairs of
  the same height; on a phone they stack in one column.
- **Closed records:** a locked card says why it closed (never editable — reopening
  is the way to change it); a won record shows a green banner with links onward.
  Figures that only mean something while open (e.g. "How promising") are hidden.
- Built with `views/ops/_rec_ui.php` (helpers and the one line-icon set) and the
  "RECORD PAGE KIT" block in `assets/css/app.css`. Never set a column count as an
  inline `grid-template-columns` — pass `--n` instead (the phone stylesheet
  collapses inline grids to one column).

### The Sales workspace screens (owner, 21 Nov 2026 — Sales redesign Stage 1)

Sales home (the Sales Command Centre), Today / My work, the Pipeline board and the
Sales dashboard share one look, built on the record page kit above. Look and feel
only: every figure, list and permission comes from the same handlers as before.

- **Sales section bar** (laptop and tablet): one dark-teal bar listing the Sales
  screens the person may open (read from the Sales area itself, `ops_area_def`),
  plus "All Sales screens" (/sales). It is the only dark-teal element; the app's
  own menu and header are not restyled.
- **Phone bottom bar** on these four screens: Home · Leads · Pipeline · Actions
  (Today) · Reports (Sales dashboard), each only when the person may open it and
  its feature is on. It never covers content (the page keeps room below).
- **Figure tiles:** status colours only (red overdue, amber due/warning, blue
  information, green won/on track, teal renewals, grey neutral); a tile that opens
  a screen is a link; numbers are written out, never only on hover.
- **Person filter:** Me · Everyone, and a list of salespeople — the same addresses
  as before (?who=…), managers only.
- **Long lists** (Today's follow-ups): a searchable, sortable table on a wide page,
  cards with Call · WhatsApp · Log on a narrow one; deals and leads in one list,
  each row marked Deal / Lead.
- **Board:** a Leads / Deals switch, a box per stage (count · value · win %) and a
  Total box; on a phone, tap a stage box to see its cards. No drag-and-drop — a
  stage is changed on the record, as before.
- Built with `views/ops/_sxw_ui.php` and the "SALES WORKSPACE" block in
  `assets/css/app.css`. The left menu's "Sales" opens Sales home for a person who
  may open it; everyone else still lands on /sales, which keeps working.

**Stage 2 — the lead screens (owner, 21 Nov 2026).** The leads register, the full lead
form, the quick lead, the lead → customer screen and the lead page carry the same
Sales bar and phone bottom bar ("SALES — LEADS" block in `app.css`):
- **Register:** six figure tiles (the "Not pursued" count included), one control row
  (Board · List, year, status on the list, pipeline on the board, find, one CSV),
  a board of stage columns that stack on a phone, and the shared register for the
  list with Call · WhatsApp · Log on each open lead and "Preview first" for bulk actions.
  Codes are shown in words (a lead's source).
- **Forms:** numbered steps (later steps fold on a phone until used), a right-hand
  column that says what happens next, and the buttons at the end of the form — never
  floating over it on a phone. A possible duplicate is shown under step 1 with an
  explicit "save it anyway" choice; nothing typed is lost after a refused save.

**Stage 3 — enquiries and deals (owner, 21 Nov 2026).** The inquiries register, the inquiry's
new read-only page, the inquiry form, the deals register, the deal page and the new-deal form
carry the Sales bar and phone bottom bar ("SALES — ENQUIRIES AND DEALS" block in `app.css`):
- **Registers:** figure tiles that say their period; one control row; the inquiries register on
  the shared register (paging, sorting, Columns, CSV); the deals board stacks on a phone and has
  a pipeline picker; the year picker only where it applies (the list).
- **Record pages** (inquiry, deal) use the record-page kit like the lead page: header card with
  status, contact and actions; three fact boxes; the stage path (deal); tabs — inquiry: Overview,
  Details, Quotes, History; deal: Overview, Quotes, Actions, History (the log form and timeline
  now inside History). Quotation statuses are always words, never codes. What a won deal is
  waiting on (the order raised, the contract's state, or "add the customer first" with its short
  form) sits above the tabs so it shows whichever tab is open; a win lands on Actions (the next
  step), a loss on Overview (why it was lost).
- **Forms** (inquiry, new deal): numbered sections, an action bar that says where you land after
  saving, the company's own extra fields above the buttons.

**Stage 4 — quotations, costing, templates, approvals (owner, 21 Nov 2026).** The quotation
register and page, the quotation form, external quotation, templates, approval rules and
delegations, the pre-order checklist, costing (list, page, heads) and the Quotation report carry
the Sales bar and phone bottom bar ("SALES — QUOTATIONS…" block in `app.css`); the Approvals inbox
uses the record-page look without the Sales bar (it serves every module):
- **Register:** figure tiles, one row of view tabs with "Awaiting your approval" and "To register a
  contract", the shared register (paging, sorting, Columns) with owner / branch / unit filters;
  values **before GST first**, the total with GST beside each (DEF-06).
- **Quotation page:** a header card (status, versions, PDF / Word / Edit / Raise) and three figures —
  Before GST, With GST, Validity; every panel and tab below as before; "Withdraw to draft" for the
  preparer; earlier revisions' files listed "from Rev NN" (DEF-05).
- **Other Stage 4 screens** keep their page head and panels inside the Sales frame (never inside
  the in-page popup).
- **Approvals inbox:** figure tiles per queue; quotations decided in the row (Approve / Reject with
  a comment); contract openings signed in the row; deals held at a stage and lead hand-overs as before.

## The step bar — the standard for every list of steps (owner, 2 Dec 2026)

The owner asked for every long, stacked "how to get this done" box to become one
row of numbered circles ("a circle with number and … a small comment of the stage
… when clicked it shows what is pending, how to do it"), "across all modules".
Approved on the Step Bar proposal page with answers 1–5 all "Yes". Look and feel
only — the steps, their order, their states, texts and buttons, and who may act
are decided by the module as before.

- **One circle per step** with its number, a **short name** under it and a
  **one-word state**: Done (green ✓) · Do now (brand colour with a ring) ·
  Blocked (red !) · Next (grey) · Info (grey, dashed). The line between two
  circles turns green once the step before it is done.
- **Tap a circle** to open that step's detail under the row ("Step n of N", what
  is pending, and the same button as before); tap it again to close. The step to
  do now opens by itself, so its button needs no tap. Left / Right arrows move
  along for keyboard users.
- **A finished record** (report issued, deputation closed, quotation won) shows
  every circle green with its green note under it, and nothing open.
- **Phone:** all circles stay on one row (six fit at 390 px); the button in the
  detail becomes full width. With **more than six** circles (dashboard "Finish
  setting up" has ten) the row slides sideways inside its box, every name at a
  readable width; the page itself never scrolls sideways.
- **Short names (owner's answer 4):** report — Opened · Fill in · Signature ·
  Submit · (Vetting) · Approval · Issue · (Release Note); deputation — Engineer ·
  Commit · Visit date · Confirm client · Readiness · Hand off; quotation — Build &
  submit · Approval · Send · Answer · Contract no. · Raise call.
- **The long explanation** under each title is not deleted: it sits behind
  "ⓘ How this works".
- **Where it is used:** the report, deputation and quotation playbooks; the report
  Approvals tab and the voucher approval chain (one circle per approver / level).
  The bars that already went across — the deputation stage bar, the form steppers
  (new inspection call, allocation), the quotation's top steps, requisition steps,
  the lead / deal / candidate stage strips and the lead "where it goes" path — take
  the same circles and colours.
- **Added 2 Dec 2026 (owner, answers 1 Ok · 2 Ok · 4 Ok):** Welcome "Getting
  started" and the admin's Setup page "Get started" (Profile · Team · People · First
  call · Requirement · Bench); the admin dashboard "Finish setting up" and Org
  hierarchy "Start here — in this order" (`ops_setup_bar()`); the contract
  signatures on the contract page and in the Approvals list (one circle per
  signature: Signed · Waiting · Next; the list shows the row only); the costing
  approval trail (Prepared · Submitted · one circle per level · Quotation; "Sent
  back" is red). **Left as lists on purpose:** the platform go-live checklist (14
  separate checks), "Before this job can be closed" and invoice readiness
  (conditions, not steps), checklists you tick yourself, and the hiring-request
  approvals table.
- Built with `stepbar()` in `lib/stepbar.php` and the "STEP BAR STANDARD" block in
  `assets/css/app.css` (tap handling in `assets/js/app.js`). A new screen with a
  list of steps calls `stepbar()`; it never draws its own.

## Tabs on a laptop — one line (owner, 8 Dec 2026, version 2026.11.57)

The owner reported "Tabs are not inline on laptop". Look and feel only — no tab,
screen, permission or rule is added, removed or renamed.

- **A plain row of tabs** (Admin, Settings, Quality, …) stays on **one line** on a
  laptop (701 px and wider): each tab takes only the room its name needs. Admin's
  nine tabs fit on one line from about 1280 px.
- **When the names really do not fit** (Admin on a 1024 px screen), the row falls
  into **two tidy rows** of equal-width tabs instead — never a tab cut off, never a
  page that scrolls sideways. The page re-checks this when the window is resized.
- **The numbered steps on the call page** (Call · Documents · …): on a small laptop
  (701–1199 px) the number sits above the name, so all the numbered steps fit on one line.
- **The allocation form's group buttons** (Field engineers · Coordinator / office ·
  Back office · Never sent to site) have their own full-width line above the Team
  Member box, so they read as one row; the call summary beside the form shrinks so
  the form never scrolls sideways at 1024 px.
- **Version 2026.11.58 (owner, 8 Dec 2026 — "field team members, coordinator /
  office, never sent to site … not in single line on laptop"):** many laptops are set
  to show everything 125–150 % larger, which leaves the form only about 530 px. From
  701 px the four buttons now **never drop to a second line**: each button gets
  narrower and, only when needed, its name takes two lines inside the button (for
  example "Coordinator / office (2)" becomes "Coordinator /" over "office (2)"). The
  count always stays with the last word.
- **Phones are unchanged** (the tab rows wrap or slide as before). Found while
  checking: the Settings tiles pushed a 390 px phone screen 33 px sideways; long
  descriptions are now shortened with "…" instead.
- Built with the "Plain tab rows on a laptop" rules in `assets/css/app.css` and
  `initTabRowFit()` in `assets/js/app.js`.

## Phone rules — one menu, menus that never leave the screen (owner, 2 Dec 2026)

From the owner's phone pictures of the test copy (answers 1 Yes — as symbols at the
bottom · 2–6 OK). Look and feel only.

- **One side menu for every role.** The ☰ menu lists the screens (it scrolls); at its
  bottom, always in view, is one row of symbols with a one-word caption —
  ✎ Signature · 🔑 Password · 🛡 Two-step · ⎋ Logout — and under it the person's
  name. The round initials button (top right) is shown for every role on a phone
  and opens this menu. The open menu covers the TEST COPY strip.
- **Nothing may make a phone page wider than the screen.** A "More ▾" list (and the
  register's "Columns" chooser) opens on a phone as a card from the bottom of the
  screen, full width with a margin; tapping the dimmed part closes it. A page
  wider than the phone makes the browser shrink everything — the cause of the
  "cut" menu and bottom bar in the owner's pictures.
- **Step circles sit on one line** even when a name takes two lines.
- **A page with a bottom bar keeps room for it** (the last line is never under it).
- **One bottom-bar look** for every role: the line-icon set of `views/ops/_rec_ui.php`,
  the same sizes and the same highlight (Sales, Operations and the field engineer).
- **Calendars:** seven equal columns at every width. On a phone a day is a square
  with its date and a count (amber = to do, green = all done); tapping a day lists
  its jobs under the calendar. On a laptop each day shows its jobs, one line each.
- Built in the "PHONE FIXES" block of `assets/css/app.css`, `views/layout_top.php`,
  `views/layout_bottom.php` and `views/ops/my_jobs.php`.

## One design for the whole app (owner, 3 Dec 2026)

The owner asked for one universal design — "colour theme, steps bar and so on" — and
approved the plan in stages: **U1** (colours, buttons, status labels, KPI cards), then
**U2** (tabs, page titles, step bars and progress bars), then module by module (finish
the look → owner tests → the module is locked). The client, vendor and professional
portals and the public pages keep their own look for now (owner, answer 3 B). Printed
documents (invoice, voucher, credit note, costing print) keep their paper look.

**Mobile first.** Every screen is designed for the phone first, then laid out for the
tablet and the laptop; the layout must be the best one for each, never an average.

### One KPI card (owner, 3 Dec 2026)

- A colour **strip on top** holds the name (up to 2 lines) and the icon; the **white
  area below** holds the number (one line) and a short note (up to 2 lines), both
  **centred and large**. Longer text ends in "…".
- **Every card is the same height** (`--kpi-h`). Rows of cards: **2 a row on a phone,
  4 equal cards filling the row on a tablet or laptop** (owner's answer B).
- **Full text:** on a laptop, resting the mouse on a cut card shows its full text
  (`assets/js/app.js`); on a phone the tap opens the card's list, whose title is the
  full name.
- **Card colours are fixed** (`--kpi-*`): green / amber / red / blue for meaning and
  five set colours for plain counts. They do **not** follow the company theme; every
  other colour does.
- One rule in `assets/css/app.css` ("ONE KPI CARD") and one helper
  (`sxw_kpi()` / `sxw_kpi_html()` in `views/ops/_sxw_ui.php`) draw every card. The
  coordinator Home, engineer Home, My Work, job and report pages, Reports, Recruitment,
  GST invoices, Analytics, MIS, Connect, Super-admin, the Recruitment command centre
  and the queue cards (`.qcard`) all use it. The record pages' fact strip
  (`rec_kpis()`) is not a KPI card and stays as it is.

### One colour set (owner, 3 Dec 2026 — "no hardcoding of any colour")

Every colour on a company screen is one of the named colours in `assets/css/app.css`
("ONE COLOUR SET"). The theme (Settings → Branding & theme) sets brand, background,
surface, text, lines and muted text; the meaning colours (green, amber, red, blue,
purple, gold, each with a light background, a line and an ink shade) and ten chart
colours (`--chart-1…10`) are defined once. Older private names (`--teal`, `--good`,
`--warn-soft` …) point at the one set. A new screen never types a colour.
Deliberately left as typed colours: e-mails (an e-mail program cannot read the
theme), printed documents, the colour pickers and live preview in Settings, the theme
presets themselves, colours saved as data, and the portals / public pages.

### Buttons and status labels (owner, 3 Dec 2026)

- **Three kinds of button**, each normal or small: **main** (`.btn`, filled),
  **second** (`.btn.secondary`, outline — older screens also write `ghost`, `sec`,
  `btn-ghost`), **danger** (`.btn.danger` / `btn-danger`). Small = `.btn.small`
  (also `sm`, `xs`, `btn-sm`). **The content of every button is centred.**
- **One status label**: the rounded `.pill` in five colours (ok, warn, bad, info,
  muted). The older `.badge RED / AMBER / GREEN` and the screens' own label styles
  take the same size and colours.

### Coming in U2 (approved, not yet built)

Tabs: **underline tabs with a count** (as on Sales Today, `.sxw-tabs`) — owner's
answer 2 A. Page titles: the Operations-home title. Step bars: the circles step bar
everywhere, plus one progress bar.

## Resource screens follow the Operations-home look (owner, 3 Dec 2026)

- The resource screens — Availability, Capacity, Register — follow the Operations-home look: the area bar, one tab strip (Availability · Capacity · Register · Board, `rc_tabs()` in `lib/rescap.php`), the one KPI card (`sxw_kpi()`), cards and folds, named colours only ("RESOURCE SCREENS" block in `assets/css/app.css`), and the phone bottom bar.

## The client portal wears the staff frame (owner, 11 Dec 2026, version 2026.11.73)
- `views/portal/top.php` draws the same `.shell / .side / .s-item / .topbar-slim` frame as the staff app, so a
  client and a coordinator see one product. The portal keeps its own file (it must never include the staff
  menu); only portal addresses are linked, each behind its `pcan()` rule.
- Phone: the bottom tab bar `.pbot` (at most four screens the person holds + More). Sign-in and other pages
  without a signed-in person keep the plain centred layout.
- The overview reuses the shared KPI card (`connect_kpi_render`) — the five tiles lay out 3 + 2 on a laptop by
  the house tile rule, 2 a row on a phone; nothing is a full-width tile.
