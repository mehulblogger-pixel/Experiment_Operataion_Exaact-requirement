# Flow — MASTER_ADMIN and ADMIN

These two are documented together because they share the same defaults (all
permissions, all modules, ALL/ALL scope — `access.php:437-438,328`); the difference is
the **master bypass**.

```mermaid
flowchart TD
  A[Login → / dashboard<br/>full exec board] --> B[Any area / any module]
  B --> C[MASTER only: Roles & permissions,<br/>Control panel, Super admin,<br/>module-licence toggle, seed/reset]
  B --> D[ADMIN: everything else]
```

## MASTER_ADMIN
- **Who:** the installation's root key (`is_superuser`). Meant to be one/few.
- **Can:** everything — `can()` returns true for all (`access.php:530`); admin-only tiles show (Roles & permissions `areas.php:209`, Control panel `:226`, Super admin); module-licence toggle and seed/reset are master-only (`ops.php:6812,2531+`).
- **Must never:** be routinely restricted or used for daily data entry — it has no guardrail. Keep it as the recovery key (see the recovery note in `99-gaps-and-risks.md`).

## Setting who approves what in Sales (owner, 13 Nov 2026)
- **Admin → Approvals → Sales** (`/sales-approvals`) — one tab for each approval in Sales:
  **Quotation** (the value levels, what happens above the top level, self-approval, one-after-another
  or together, escalation), **Project costing** (uses the quotation levels; whether a man-month
  quotation must come from an approved costing), **Contract** (how many approvals open a contract —
  two, one or none; which roles and/or one named person give each; whether one person may give
  both), **Deal stages** (the stage rules) and **Leads** (the rules in force, stated).
- Each tab says the rule in force in plain sentences, warns when a signature has nobody to give it,
  and is changed right there with "Save this rule". The same rules are the sections of
  **Sales → Set up Sales** — one copy, two ways in.
- The **Contract** rule is changed only by someone with `settings.manage` (or the Master Admin);
  others who can open the tab read it. Nothing here grants a permission: it chooses which existing
  people sign.
- **Company setup → Approvals** points a new company at the same place.

## ADMIN (legacy)
- **Who:** a full administrator that is **not** the super-user, so it is governed by permissions and **can be narrowed**. Also the fallback role for an unknown role string (`access.php:483`).
- **Can:** all areas and modules by default; but `is_master()`-only tiles (Roles & permissions, Control panel) are hidden unless also super-user.
- **Must never:** be assumed unbreakable — a per-user override or role change can strip it (this caused the recent lock-out). Always keep a real `MASTER_ADMIN` as the recovery key.
- **Recovery (if locked out with no master):** `reset-admin.txt` in the app folder, or `config.local.php` admin password change, or a phpMyAdmin `UPDATE users SET is_superuser=1 …` — see `99-gaps-and-risks.md`.

### Project costing — the Master Admin does not reopen an approved costing (owner, 14 Nov 2026)

"Only the highest level approver can open the costing. No one else." The Master Admin is not offered
"Reopen as draft" on an approved costing unless they gave its highest approval themselves (or are
that approver's delegate or above them in the reporting line).

**Switches for every screen (plan 42 step A, owner 18 Nov 2026).** Admin → **Modules & features**:
each module card now also lists **every screen** of that module with an on/off switch ("Screens in this
module", one Save per card), plus the switches that already existed on their own screens (pre-order
checklist, customer satisfaction, client / vendor portal, careers page — the same settings). Two
one-click layouts at the top, each showing exactly what changes before it is applied: **"Simple start"**
(Recruitment and Marketplace modules off; project costing, pipelines, pre-order checklist, MGH Books,
Business Unit P&L, cost reconciliation, Command Centre, What to fix and Where the flow is broken off) and
**"Back to <date>"** (exactly how the company was set up when this version first ran). A switched-off
screen is hidden from tiles, "Find a screen", the left menu and links, and refused by its address; its
records are kept. Installing the update changes nothing. Same people as the module switch.

**Expense claims (Expenses Phase 1, owner 17 Nov 2026).** The Master Admin sets the expense rules
at Admin → Approvals → Expense vouchers → *Claim period, deadlines, expense types and bands*
(`/voucher-rules`): the claim period (weekly / fortnightly / monthly), the two deadlines (a day's
expenses for N days; a claim within M days after its period — 8 and 8 to start), the distance
tolerance, the band list and what each band may claim (amounts, limits, from a date).
**Expense setup (owner, 18 Nov 2026)** — the same route is now ONE screen, Admin → **Expense setup**
(its own Admin tile; breadcrumb Home › Admin › Expense setup), with four tabs: 1 Claim rules ·
2 Expense types (added and changed here, vehicles per km included; the Masters lists "Expense heads" and
"Travel modes" send the Master Admin here, and stay as they were for anyone else allowed into Masters) ·
3 Bands = **the company's policy** for a level (one box per type: ₹/km, ₹/day, ₹/month, or the "up to"
amount of a bill) · 4 People = a **default band for each role** and each person's band (a band picked on
the person wins; blank follows the role). **A person cannot change his band's amounts.** His own top-up
("to adjust the salary") is a **personal allowance** — an expense type marked *personal*, switched on for
him alone with his amount and a from-date on his team-member record (tab **Expenses**), paid for each
closed site day or once a month, and always **added on top** of the band as its own line, marked
"personal", which everyone in the approval chain sees (owner's P2). A person with no band and no role
band keeps the old per-person rates. Master Admin only, as before — no new permission. The Master Admin and an Admin **view** every claim and may approve where
nobody else can, mark Paid and reopen as before — but since V2 they **no longer edit, submit or open
a claim for someone else**, and they do not reopen a claim locked by a deadline (only the claimant's N+1).


## Owner, 2 Dec 2026 — who is sent to setup at sign-in (answer A)
- While company setup is unfinished, **only the person who can finish it** (Master Admin, or anyone with "Manage settings") is sent to the **Setup** page once per sign-in. Its "Get started" steps are a row of circles.
- **Everyone else** (engineers, coordinators, managers, finance, sales) goes straight to their own Home — they are no longer shown the admin's "Invite your team · Raise your first work order" list. The Welcome page still opens if someone goes to it.
