# Plan — V61 demo numbers + demo data, V62 twelve small security fixes (9 Dec 2026)

Status: **approved 9 Dec 2026** — owner: "Then you can proceed" after the plan with recommendations (all recommended
options taken: revenue = MIS revenue; utilisation = field people, elapsed days; MIS invoiced with GST beside received;
TAT / win rate kept with clear names; Response stage ends at allocation for same-office calls; "Revenue billed" only
with the money tick; win year = the report's quote-date rule). Owner's note: the live site has not been updated for
~2 months; opstest and the demo site are the two sites in use. Build V61 first, then V62.
Audit: read-only review of 2026.11.60; every figure reproduced on a fresh demo (₹19.35 L, ₹12.53 L / ₹10.76 L,
₹4.32 L, 14.3%, 137, "273 failed"). Paths are under phpapp/.

## V61 — demo numbers (existing vs needed)

| # | Figure | Today (existing) | Root cause | Fix (reuse) | Kind |
|---|---|---|---|---|---|
| 1 | Home "Sales won (FY)" ₹19.35 L | views/dashboard.php:398-405, 409, 476, 517 — all years, with GST | no FY filter; with GST (breaks DEF-06 before-GST) | one function from ops_crm_reports (lib/crm.php:6052-6094, crm_quote_before_gst, scope_quote_clause) used by Home and report | bug; date rule = owner (default: as the report, quote date) |
| 2 | Home Outstanding ₹12.53 L vs Receivables ₹10.76 L | lib/ops.php:2692 ops_invoicing_counts (jobs.invoice_amount, unpaid at full value) | part-paid invoice counted in full (AHM/2627/0013) | ar_rows()→ar_by_client()→ar_totals() (lib/receivables.php); fix comment receivables.php:22-25 | bug |
| 3 | Home "Revenue booked (FY)" ₹4.32 L | dashboard.php:496-512 sums jobs.expected_credit | inter-office credit, not revenue | A: mis_summary()['tot']['revenue'] (₹61.58 L demo) — recommended; B: invoices issued before GST (₹59.42 L); C: rename | owner's choice |
| 4a | Utilisation 14.3% / 5–17% / avg | mis.php:243, 262; schedboard.php:32-53; ops.php:12744-12753 + reports.php:133,148 | denominator = all active people (incl. office staff) × whole FY incl. future months | recommended: field people only, elapsed working days; board keeps forward "load" but is named so; reports.php label bug ("this month") | owner's choice |
| 4b | TAT 3 ways | T1 ops.php:10957, 12650-12661; T2 tapi.php:162-176; T3 tosrm.php:1685-1768, tapi.php:983-1062 | different things measured | keep, give each a distinct plain name | owner's choice (default: names) |
| 4c | rating rule | lib/rating.php:62 compares to the job's own tat_days (actual) | late report always "on time" | compare to setting tat_threshold_days | bug; confirm intent |
| 4d | Win rate 4 ways | dashboard.php:409; crm.php:6085; opportunities.php:333 opp_win_rate; sales_simple.php:380-434 | quotes vs deals, periods | Home uses the report's FY rule (with #1); deals keep opp_win_rate; names say "quotes" / "deals" | default |
| 5 | BM KPI strip 137 = company | lib/connect_kpi.php:61-102 (no scope) | missing scope | scope_clause('j.executing_office_id','j.sbu'); scope_clause('d.office_id','d.sbu'); scope_office_clause('office_id') | bug |
| 5b | "Revenue billed" on that strip | gated only by connect_enabled() | money shown without a money tick | show only to people with the existing money-view tick (route_door_ok) | owner's choice (default) |

## V61 — demo data

| # | Issue | Cause | Fix |
|---|---|---|---|
| 6a | SLA ~99% missed | seed: received 4 days before visit vs example target 2 (demosite.php:484, 743); closure ≥8 vs 5; Response stage never ends on same-office calls (forwarded_at only on forward, ops.php:7022) — real data too | seed realistic dates; Response stage ends at allocation (calls.allocated_at) for same-office calls (owner's choice, default); demo_finish_job fills tat_days as ops.php:10957 |
| 6b | no sales deals | demo has 0 leads/deals | demo_story_more: lead_create(), opp_create(), opp_move() — some won, some lost |
| 6c | "273 failed" e-mails | email_failed_count() (ops.php:12558) counts held test/demo mails | exclude held rows; show "held — test/demo copy" |
| 6d | Mumbai received > invoiced | MIS invoiced before GST (mis.php:177) vs received with GST (mis.php:178, 206) | A (recommended): show invoiced with GST beside received; revenue stays before GST. B: received without GST |

Test: extend tests/test_demo_site.php — Home won = report; Home outstanding = Receivables = financial_rollup;
BM strip = own branch; MIS invoiced/received same basis; held mails not "failed"; deals exist; SLA sensible.
Unchecked: mis_jobs blank-date handling (mis.php:52); sx_period active_fy vs current_fy.

## V62 — twelve small security fixes (register section 5)

| R | Fix (reuse) | Owner/users notice |
|---|---|---|
| R-16 | /setup-db "fix" state needs a one-time code written to the protected data folder (tenant_safe_data_dir); new install unchanged | one extra box only when the DB password is wrong |
| R-07 | admin_sync_from_config keeps must-change unless the config password passes setup_admin_pass_problem; ensure_admin re-activates only if no other active superuser; setup asks for admin password on all choices; reset-admin.txt read from the data folder, empty file refused | recovery file goes in exaact_data folder |
| R-15 | diagnose.php: deploy-check's signed-in admin gate; remove ?pin and savelocal (keep file — deploy-check lists every PHP) | nothing |
| R-23 | cron.php / cron_ads.php over the web only with cron_key (hash_equals); CLI unchanged; refresh.php behind admin sign-in | /refresh.php needs sign-in |
| R-09 | registration documents via send_uploaded_file + file_real_kind; refuse declared text/html | nothing |
| R-19 | safe_url() (http/https/mailto; www.→https://) at the 6 link fields | typed www. links start working |
| R-21 | csv_cell_safe() in csv_download + 4 writers (numbers / +91 phones untouched); importers strip leading ' | nothing |
| R-20 | lookup/master/custom-field deletes become POST buttons | nothing |
| R-17 | job_scope_require / scope_allows on bill-file/add/delete, invoice line add/delete, issue/cancel, set-branch | branch people refused only via direct links to other branches |
| R-08 | one base-address helper (public_base_url → superadmin_main_address → host); saved at first Master Admin HTTPS sign-in | nothing |
| R-39 | seed-demo / seed-scenario load only on test copy/demo (app_is_test_copy); remove allowed everywhere | "Load demo data" buttons gone on LIVE |
| R-24 | separate page cache, cleared at login screen; Clear-Site-Data "cache" on logout; skip no-store | nothing |

Not in this plan (owner decides first): R-04, R-05 (2FA), R-06 (backups); licence and scale items.
