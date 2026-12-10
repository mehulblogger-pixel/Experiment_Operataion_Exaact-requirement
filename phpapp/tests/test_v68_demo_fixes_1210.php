<?php
// ============================================================================
//  V68 (owner, 10 Dec 2026) — fixes from the owner's demo-week results (DM-01 … DM-25)
//  A · the client portal's "Recent activity" shows only that client's own issued reports
//      and invoices — never another client's invoice, a sales note or a draft
//  D · Business Unit P&L opens on the financial year to date when the month is not yet
//      calculated, and offers "All periods"
//  E · plain words, Costs & margins menu order, the register explains its whole-life total
//  F · phone cards keep a several-part value together
//  G · SLA targets can be edited; every change and removal goes to the History
//  plus: "Contract Number number" never doubles; asset files carry the version (no stale
//  phone cache); a hidden button stays hidden; the demo never shows an e-mail error
//  (The demo data — DEMO-IR-0106 ready to send, contract numbers linked — is checked in
//   test_demo_site.)
// ============================================================================
t_section('V68 · demo-week fixes: portal feed, BU P&L periods, plain words, SLA edit');
$root = dirname(__DIR__);
$pdo = db(); $tag = 'v68' . getmypid();
if (function_exists('act_migrate')) act_migrate();
$src = fn($f) => (string) file_get_contents($root . '/' . $f);

// ---- A · an invoice note belongs to the invoice's client ----------------------------------
$pdo->prepare("INSERT INTO business_partners (display_name, legal_name) VALUES (?,?)")->execute(["Alpha $tag", "Alpha $tag"]); $A = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO business_partners (display_name, legal_name) VALUES (?,?)")->execute(["Beta $tag", "Beta $tag"]); $B = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO invoices (invoice_no, partner_id, status, invoice_date, created_at) VALUES (?,?,?,?,?)")->execute(["INV-B-$tag", $B, 'ISSUED', '2026-12-02', date('c')]);
$invB = (int) $pdo->lastInsertId();
// a job whose id equals the invoice id would have been read before; make sure one points at Alpha
t_eq((int) act_partner_for('INVOICE', $invB), $B, 'A · an invoice note is filed under the client the invoice is made out to (not read as a job id)');

// the one-time repair moves old notes filed under the wrong client
$pdo->prepare("INSERT INTO activities (entity_kind, entity_id, partner_id, kind, subject, occurred_at, created_at) VALUES ('INVOICE',?,?,'SYSTEM',?,?,?)")
    ->execute([$invB, $A, "Invoice INV-B-$tag issued for ₹1,000", date('c'), date('c')]);
$wrongId = (int) $pdo->lastInsertId();
setting_set('act_inv_partner_v68', '');
act_repair_invoice_partner_v68();
t_eq((int) ops_val("SELECT partner_id FROM activities WHERE id=?", [$wrongId]), $B, 'A · the one-time repair moves an invoice note to the right client');
t_eq((string) setting_get('act_inv_partner_v68', ''), '1', 'A · … and runs only once');
t_ok((int) ops_val("SELECT COUNT(*) FROM activities WHERE kind='SYSTEM' AND subject LIKE 'Repair: % invoice note%'") >= 1, 'A · … and says what it moved in the History');

// the portal feed: Alpha sees only Alpha's issued report and Alpha's invoice
require_once $root . '/lib/connect_client_dash.php';
$pdo->prepare("INSERT INTO invoices (invoice_no, partner_id, status, invoice_date, created_at) VALUES (?,?,?,?,?)")->execute(["INV-A-$tag", $A, 'ISSUED', '2026-11-20', date('c')]);
$invA = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO report_docs (irn, type_code, status, client_id, finalized, issue_date, deleted, created_at, updated_at) VALUES (?,?,?,?,1,?,0,?,?)")
    ->execute(["IR-A-$tag", 'IR', 'ISSUED', $A, '2026-11-25', date('c'), date('c')]); $repA = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO report_docs (irn, type_code, status, client_id, finalized, deleted, created_at, updated_at) VALUES (?,?,?,?,0,0,?,?)")
    ->execute(["IR-A2-$tag", 'IR', 'DRAFT', $A, date('c'), date('c')]); $repA2 = (int) $pdo->lastInsertId();
$addAct = function ($kind, $id, $partner, $k, $subj) use ($pdo) {
    $pdo->prepare("INSERT INTO activities (entity_kind, entity_id, partner_id, kind, subject, occurred_at, created_at) VALUES (?,?,?,?,?,?,?)")
        ->execute([$kind, $id, $partner, $k, $subj, date('c'), date('c')]);
};
$addAct('INVOICE', $invA, $A, 'SYSTEM', "Invoice INV-A-$tag issued for ₹2,000");
$addAct('INVOICE', $invB, $A, 'SYSTEM', "Invoice INV-B-$tag issued for ₹9,999");     // another client's invoice wrongly filed
$addAct('REPORT', $repA, $A, 'SYSTEM', "Report IR-A-$tag issued");
$addAct('REPORT', $repA2, $A, 'SYSTEM', "Report IR-A2-$tag submitted");             // not issued yet
$addAct('PARTNER', $A, $A, 'NOTE', "Sales: discuss rate revision $tag");             // internal sales note
$addAct('INVOICE', $invA, $A, 'NOTE', "Chase payment $tag");                         // internal note on the invoice
$feed = implode(' | ', array_map(fn($r) => (string) $r['subject'], connect_client_dash_acts($A, 50)));
t_ok(strpos($feed, "INV-A-$tag issued") !== false && strpos($feed, "IR-A-$tag issued") !== false, 'A · the client sees its own invoice and its own issued report');
t_ok(strpos($feed, "INV-B-$tag") === false, 'A · … never another client\'s invoice, even one filed under it by mistake');
t_ok(strpos($feed, "IR-A2-$tag") === false, 'A · … never a report that is not issued yet');
t_ok(strpos($feed, "Sales: discuss") === false && strpos($feed, "Chase payment") === false, 'A · … never an internal sales note or a note on the invoice');
$row = null; foreach (connect_client_dash_acts($A, 50) as $r) if (strpos((string) $r['subject'], "INV-A-$tag") !== false) $row = $r;
t_eq(substr((string) ($row['occurred_at'] ?? ''), 0, 10), '2026-11-20', 'A · the date shown is the invoice date, not the day the note was written');

// ---- D · Business Unit P&L: all periods, year to date -------------------------------------
$fy = current_fy();
$GLOBALS['__costing_fy_opts'] = fy_options();
$all = costing_span_months('all', $fy, (int) date('Y'), (int) date('n'));
$ytd = costing_span_months('ytd', $fy, (int) date('Y'), (int) date('n'));
t_ok(count($all) >= count($ytd) && end($all) === [(int) date('Y'), (int) date('n')], 'D · "All periods" adds up every month on file up to this month (' . count($all) . ' months)');
t_eq(costing_span_label('all', $fy, 2026, 12), 'all periods', 'D · … and says so in the title');
t_eq(costing_span_label('ytd', '2026-27', 2026, 12), 'FY 2026-27 to date', 'D · the year to date is named plainly');
$c = $src('lib/costing.php');
t_ok(strpos($c, "!cost_run_status((int)\$yr, (int)\$mon, \$sel)) ? 'ytd' : 'month'") !== false, 'D · opened with no choice, it shows the year to date when the month is not calculated yet (no false "100%")');
$v = $src('views/ops/sbu_pl.php');
t_ok(strpos($v, 'All periods') !== false && strpos($v, 'autoSpan') !== false, 'D · the Show list offers All periods, and a note says why it opened on the year');
t_ok(strpos($v, '<details class="panel fold"') !== false && strpos($v, 'Why this profit differs') !== false, 'D · the accountant\'s reconciliation is folded away in plain words');

// ---- E · plain words, menu order, register explains its total ------------------------------
$pl = $src('views/ops/profitability_list.php');
$plSeen = (string) preg_replace('/<\?(php|=).*?\?>/s', '', $pl);     // the words on screen, not the code
t_ok(strpos($plSeen, '§28') === false && stripos($plSeen, 'canonical') === false && strpos($plSeen, 'One profit everywhere') !== false, 'E · the register speaks plainly — no "§28", no "canonical"');
t_ok(strpos($pl, 'Work value') !== false && strpos($pl, 'of the work value') !== false, 'E · a "Work value" tile shows what the profit is worked out on');
t_ok(strpos($pl, "outFy") !== false && strpos($src('lib/ops.php'), "'outFy' => \$outFy") !== false, 'E · the register names the work dated outside this financial year, so its total is not read as a mistake');
t_ok(strpos($src('views/ops/command_centre.php'), '(§27)') === false, 'E · the command centre has no section numbers');
$ar = $src('lib/areas.php');
$p1 = strpos($ar, "'/call-profit'"); $p2 = strpos($ar, "'/sbu-pl'", $p1 ?: 0); $p3 = strpos($ar, "'/profitability'", $p2 ?: 0);
t_ok($p1 !== false && $p2 !== false && $p3 !== false && $p1 < $p2 && $p2 < $p3, 'E · Costs & margins lists Profit by work order first, then the BU P&L, then the register (same ticks)');

// ---- "Contract Number number" never doubles -------------------------------------------------
t_eq(T_no('boss'), preg_match('/numbers?\s*$|nos?\.?\s*$/i', T('boss')) ? T('boss') : T('boss') . ' number', 'the term with "number" is never doubled ("' . T_no('boss') . '")');
foreach (['views/ops/sbu_pl.php', 'views/ops/cost_run.php', 'views/ops/user_form.php', 'views/ops/dedupe.php', 'lib/mis.php', 'lib/costing.php', 'lib/dedupe.php'] as $f)
    t_ok(!preg_match("/T\\('boss'\\)\\)? \\?>? ?(\\. ')? ?numbers?/", $src($f)), "… $f uses the no-doubling form");

// ---- F · phone cards ----------------------------------------------------------------------
t_ok(strpos($src('assets/js/app.js'), 'wrapCardValues') !== false && strpos($src('assets/css/app.css'), 'table.rtable td > .rt-val') !== false,
     'F · on the phone a several-part value (old → new, by whom) stays together on the right');
$css = $src('assets/css/app.css');
t_ok(strpos($css, '.btn[hidden]{display:none !important}') !== false, 'a button the page hides stays hidden (SLA "Cancel" before Edit, report "Undo" before Prepare)');
t_ok(strpos($css, '.kpi-row:has(> .kpi:nth-child(6):last-child)') !== false, 'a row of 5, 6 or 9 tiles sits in rows of three on the laptop — no tile left alone');

// ---- G · SLA targets: edit, History -----------------------------------------------------------
$before = (int) ops_val("SELECT COALESCE(MAX(id),0) FROM activities");
tosrm_sla_set($A, 'REPORT', 3, 'test');
tosrm_sla_set($A, 'REPORT', 5, 'test');
tosrm_sla_set($A, 'REPORT', 5, 'test');     // no change — nothing logged
$sid = (int) ops_val("SELECT id FROM sla_targets WHERE client_id=? AND stage='REPORT'", [$A]);
t_eq((int) ops_val("SELECT target_days FROM sla_targets WHERE id=?", [$sid]), 5, 'G · saving the same client + stage again changes the number (edit)');
$hist = array_map(fn($r) => (string) $r['subject'], ops_all("SELECT subject FROM activities WHERE id>? AND subject LIKE 'SLA target %' ORDER BY id", [$before]));
t_eq(count($hist), 2, 'G · the History keeps "set to 3" and "3 → 5" — and nothing for a save with no change');
t_ok(strpos($hist[1] ?? '', '3 → 5') !== false && strpos($hist[0] ?? '', "Alpha $tag") !== false, 'G · … with the client\'s name and old → new');
tosrm_sla_delete($sid);
t_ok((int) ops_val("SELECT COUNT(*) FROM activities WHERE id>? AND subject LIKE 'SLA target %removed' AND subject LIKE ?", [$before, "%Alpha $tag%"]) === 1,
     'G · removing a target is written to the History too, by client name');
$sv = $src('views/ops/sla_targets.php');
t_ok(strpos($sv, 'data-sla-cancel hidden') !== false && strpos($sv, 'Last changed') !== false && strpos($sv, '✎ Edit') !== false, 'G · each target has ✎ Edit and "Last changed"; Cancel shows only while editing');

// ---- the version on asset files (phones never keep an old screen after an update) -----------
t_eq(asset_v(), '?v=' . rawurlencode(APP_VERSION), 'asset_v() tags the CSS / JS with the version');
foreach (['views/layout_top.php', 'views/layout_bottom.php', 'views/portal/top.php', 'views/login_page.php'] as $f)
    t_ok(strpos($src($f), 'asset_v()') !== false, "… $f loads the files with the version tag");

// ---- the demo never shows an e-mail error ------------------------------------------------------
t_ok(strpos($src('lib/idems.php'), 'Demo site: no e-mail leaves this site.') !== false, 'on the demo, "Issue & send" says no e-mail leaves the demo — not an error a visiting client would worry about');
