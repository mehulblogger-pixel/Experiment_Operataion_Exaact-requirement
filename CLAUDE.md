# CLAUDE.md

Guidance for any AI/coding session working on this repository.

## Roles and flows — read before building anything

Before implementing any feature, read `docs/01-roles.md`,
`docs/02-permission-matrix.md` and the relevant `docs/04-flows/<role>.md`.
Before creating or changing any user-facing screen, also read
`docs/05-ui-ux-blueprint.md` — the governing UI/UX standard.

Hard rules:

- Never grant a role a permission that is not in `docs/02-permission-matrix.md`.
  If a feature needs a new permission, stop and ask.
- Never add a status or transition that is not in `docs/03-object-lifecycles.md`
  without asking.
- When a change alters who can do what, update `docs/` in the same commit as the
  code. The docs and the code must never disagree.
- Inspectors are phone-first in the field. Coordinators, managers and finance are
  desk-first on a laptop. Design for both; never average them into one middle.
- The UI/UX must never look like an ERP (SAP/Oracle/SGS portal). Every user-facing
  screen must pass the "Zero Training UI" gate in `docs/05-ui-ux-blueprint.md`.
  The blueprint governs look/feel/interaction only — it grants no permissions and
  never overrides the permission matrix or object lifecycles above.

## Ticks decide what a person sees — the owner's standing rule (7 Dec 2026)

- **Tick a screen for a person (or their designation) in "Who can do what" → it shows in their left
  menu and on their Home. Untick → it is gone from both.** Technical, techno-commercial and commercial
  staff are only different sets of ticks; nothing is built per role or designation.
- No screen opens by role level alone (Coordinator level / Admin level): every screen's door is a tick.
- No link is ever drawn to a screen the person would be refused (`route_door_ok()` / `links_only_open()`
  in lib/areas.php). A new screen registers its door there; its menu tile and Home box use the same check.
- Moving a screen onto a tick must not take it from anyone silently: compare who opens it before and
  after, and show the owner every name that would lose it before switching.

## Test copy and going live — the owner's standing instruction (24 Oct 2026)

The owner tests every change on the TEST COPY (https://opstest.mghaiapps.com,
folder `opstest.mghaiapps.com/exaact_test/app` + `exaact_data_test`) before the
LIVE site (https://operations.mghaiapps.com). Both run the SAME code from the
working branch; only each site's own `config.local.php` decides test mode.

- **Owner, 30 Nov 2026: every module is tested on the test copy first, one module
  at a time, with a manual test book (no test data; the owner's results and a
  retest sheet filled into it) — only then is the live site updated.** Do not
  offer or prepare a live update while modules remain untested.
- **The DEMO site (owner, 8 Dec 2026)** is a third install for showing clients: the same zip,
  its own database, `config.local.php` with `'demo_copy' => true`, made-up records only
  (Settings → Demo for clients → Prepare / Reset demo, Master Admin only). Never copy live or
  opstest data or files to it, and never point it at another site's database.
- **When the owner says testing is complete, ASK them first:** "Shall I prepare
  the live update?" Do not upload, merge or package for live without that yes.
- **The update package (zip) for either site must NEVER contain:**
  `config.local.php`, `tenants.php`, the `tests/` folder, any `*.sqlite`, or the
  `exaact_data*` / `exaact_backups*` folders. Leaving them out is what keeps the
  test copy in test mode and the live site live — and stops a site losing its
  settings or data. Never tell the owner to copy files from the opstest folder
  to the live folder.
- **Give the owner the live checklist** (`docs/go-live-guide.md`, section
  "Updating the live site after testing"): back up first, upload and extract
  the zip in the live app folder only, leave those files alone, open
  `/deploy-check.php`, confirm no red TEST COPY bar, switch to live Razorpay
  keys, one small real payment and refund. If anything is wrong, restore the
  backup.

## How changes are made — the owner's working rules (17 Nov 2026)

The owner approved these after reviewing an enhancement prompt; they apply to
every module, not only vouchers.

- **Improve what exists. Reuse what exists. Extend only what is missing.** Never
  build a second copy of a master, a voucher type, an approval workflow or a
  screen that already exists.
- **Existing-functionality Reuse Gate.** Before creating any new table, column
  group, route, screen, setting or workflow, write down: the existing equivalent,
  why it cannot be reused or extended, the exact gap, and the maintenance cost of
  the new piece. Put this in the change plan the owner approves.
- **Audit first, then a plan with an "existing vs needed" table, then the owner's
  OK, then code.** Explain every change with an example before touching the test
  copy (owner, 16 Nov 2026).
- **Nothing hard-coded.** Rates, allowances, limits, deadlines, periods and
  approval authorities are settings (per band/level, with a per-person override
  where the owner asked for it). Example values in designs are marked as
  examples.
- **Never overwrite historical or approved records.** Rate changes carry an
  effective-from date; older records keep the value that applied then. Every
  financial change is traceable in History/audit.
- **Simplicity over coverage.** Features are added in phases only when real use
  shows the need (voucher plan: Phase 1 now, Phase 2 after 2–3 months of claims,
  Phase 3 only if Phase 2 shows the need). Every screen must still pass the
  Zero Training UI gate in `docs/05-ui-ux-blueprint.md`.
- **Who tests what.** The automatic suite and the robot check every rule,
  permission, number and edge case before each zip. The owner only does a short
  acceptance check list per module (about 10–15 checks), on opstest.

## The owner's open list (9 Dec 2026)

When the owner says "finish all the work" (or asks what is left), start from the section
"OWNER'S OPEN LIST" at the top of `phpapp/PENDING.md`. Keep it current: tick items off there in the
same commit that finishes them, and add new open items there.
