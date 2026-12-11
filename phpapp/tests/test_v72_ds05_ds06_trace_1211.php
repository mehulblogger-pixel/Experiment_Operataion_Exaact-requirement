<?php
// ============================================================================
//  V72 (owner, 11 Dec 2026 — DS Demo story results)
//  DS-05 · "Engineer changes 1 — when the tile is clicked it does not take to that job or highlight
//          it": each Disruptions tile now opens the box showing only its own kind, every row naming
//          the job, its work order and client and (for an engineer change) old → new engineer.
//  DS-06 · "Trace takes to the full list but did not open that particular call": the trace page is
//          now about that ONE record — its own line only (not every work order under the same rate
//          quotation), the record named and marked, and the missing step shown in red.
// ============================================================================
t_section('V72 · DS-05 disruption tiles · DS-06 trace of one record');
$root = dirname(__DIR__);
$pdo = db(); $tag = 'v72' . getmypid();
$src = fn($f) => (string) file_get_contents($root . '/' . $f);
$now = date('c');
t_as_admin();
if (function_exists('tosrm_migrate_b')) tosrm_migrate_b();

// ---- a rate quotation with two work orders, one job each -----------------------------------------
$pdo->prepare("INSERT INTO business_partners (legal_name, display_name, is_client, status, created_at) VALUES (?,?,1,'ACTIVE',?)")->execute(["Cl $tag", "Cl $tag", $now]);
$CL = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO quotations (quote_no, rev, status, client_id, subject, created_at) VALUES (?,0,'ACCEPTED',?,?,?)")->execute(["Q-$tag", $CL, "Rate $tag", $now]);
$Q = (int) $pdo->lastInsertId();
$mkIns = function ($n) use ($pdo, $now) { $pdo->prepare("INSERT INTO inspectors (name, status, created_at) VALUES (?, 'ACTIVE', ?)")->execute([$n, $now]); return (int) $pdo->lastInsertId(); };
$I1 = $mkIns("Old $tag"); $I2 = $mkIns("New $tag");
$mkCall = function ($code) use ($pdo, $CL, $Q, $now) {
    $pdo->prepare("INSERT INTO calls (call_code, client_id, quotation_id, status, created_at) VALUES (?,?,?,'ALLOCATED',?)")->execute([$code, $CL, $Q, $now]);
    return (int) $pdo->lastInsertId(); };
$C1 = $mkCall("C1-$tag"); $C2 = $mkCall("C2-$tag");
$mkJob = function ($code, $call, $ins) use ($pdo, $now) {
    $pdo->prepare("INSERT INTO jobs (job_code, call_id, inspector_id, created_at) VALUES (?,?,?,?)")->execute([$code, $call, $ins, $now]);
    return (int) $pdo->lastInsertId(); };
$J1 = $mkJob("J1-$tag", $C1, $I2); $J2 = $mkJob("J2-$tag", $C2, $I1);

// ---- DS-06 · the trace of one job ---------------------------------------------------------------
$ids = fn($rows) => array_map(fn($r) => (int)$r['id'], $rows);
$full = chain_from(...chain_root('JOB', $J1));
t_ok(in_array($C2, $ids($full['CALL']), true), 'DS-06 · (the old way) walking down from the quotation brings in the OTHER work order too');
$f = chain_focus('JOB', $J1);
t_eq($ids($f['CALL']), [$C1], 'DS-06 · tracing a job shows only ITS work order');
t_eq($ids($f['JOB']), [$J1], 'DS-06 · … and only that job, not its "cousins" under the same rate quotation');
t_eq($ids($f['QUOTE']), [$Q], 'DS-06 · … with the quotation above it');
$path = []; chain_root('JOB', $J1, $path);
t_eq($path[0] ?? null, ['JOB', $J1], 'DS-06 · the climb is recorded, lowest first');
t_eq(chain_root('JOB', $J1), chain_root('JOB', $J1, $path), 'DS-06 · chain_root answers the same with or without the climb');

// an invoice on each job: tracing one invoice shows only that invoice
$mkInv = function ($no, $job) use ($pdo, $CL, $now) {
    $pdo->prepare("INSERT INTO invoices (invoice_no, partner_id, status, invoice_date, created_at) VALUES (?,?,'ISSUED',?,?)")->execute([$no, $CL, date('Y-m-d'), $now]);
    $iv = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO invoice_lines (invoice_id, job_id, description, amount) VALUES (?,?,'x',100)")->execute([$iv, $job]);
    return $iv; };
$V1 = $mkInv("INV1-$tag", $J1); $V1b = $mkInv("INV1b-$tag", $J1); $V2 = $mkInv("INV2-$tag", $J2);
$fi = chain_focus('INVOICE', $V1);
t_eq($ids($fi['INVOICE']), [$V1], 'DS-06 · tracing an invoice shows only that invoice');
t_eq($ids($fi['JOB']), [$J1], 'DS-06 · … under its own job');
t_eq($ids(chain_focus('JOB', $J1)['INVOICE']), [$V1, $V1b], 'DS-06 · tracing the job shows all of ITS invoices (not the other job\'s)');

// gap → kind and missing stage
t_eq(CHAIN_GAP_TRACE['job_no_invoice'], ['JOB', 'INVOICE'], 'DS-06 · "Work closed and never billed" traces a job; Invoice is the missing step');
t_eq(CHAIN_GAP_TRACE['won_no_order'][0], 'OPPORTUNITY', 'DS-06 · "Deals won and never ordered" traces the DEAL (it opened a job with a deal\'s id)');
foreach (chain_gaps() as $k => $g) t_ok(isset(CHAIN_GAP_TRACE[$k]), "DS-06 · every gap has its trace kind ($k)");
$fg = $src('views/ops/flow_gaps.php');
t_ok(strpos($fg, "CHAIN_GAP_TRACE[\$k][0]") !== false && strpos($fg, '&amp;gap=') !== false, 'DS-06 · each Trace button carries its record kind and the gap');
$tv = $src('views/ops/trace.php');
t_ok(strpos($tv, 'The whole thread — <?= e($meRef) ?>') !== false, 'DS-06 · the trace page is titled with the record');
t_ok(strpos($tv, 'you traced this') !== false && strpos($tv, 'Missing — this is the broken handover') !== false, 'DS-06 · the record is marked; the missing step is in red');
t_ok(strpos($src('lib/chain.php'), "'chain' => chain_focus(\$kind, \$id)") !== false, 'DS-06 · /trace uses the one-record view');

// ---- DS-05 · disruption tiles ---------------------------------------------------------------------
$pdo->prepare("INSERT INTO assignment_events (job_id, kind, party, reason, at, actor, old_inspector_id, new_inspector_id) VALUES (?,?,?,?,?,?,?,?)")
    ->execute([$J1, 'REASSIGN', '', 'Leave (example)', date('Y-m-d H:i:s'), 'coord', $I1, $I2]);
$pdo->prepare("INSERT INTO assignment_events (job_id, kind, party, reason, at, actor) VALUES (?,?,?,?,?,?)")
    ->execute([$J2, 'CANCEL', 'CLIENT', 'Client postponed (example)', date('Y-m-d H:i:s'), 'coord']);
$d = tosrm_disruptions(null, '', '');
$mine = array_values(array_filter($d['rows'], fn($r) => in_array((int)$r['job_id'], [$J1, $J2], true)));
t_eq(count($mine), 2, 'DS-05 · both changes are in the period\'s rows');
$re = array_values(array_filter($mine, fn($r) => tosrm_disruption_kind($r) === 'REASSIGN'))[0] ?? [];
t_eq([$re['call_code'] ?? '', $re['client_name'] ?? '', $re['old_name'] ?? '', $re['new_name'] ?? ''], ["C1-$tag", "Cl $tag", "Old $tag", "New $tag"],
     'DS-05 · an engineer change names its work order, client, and who it went from and to');
$h = tosrm_disruptions_html($d, 'this year', false, 'REASSIGN', '/operations?dz=ALL#dz');
t_ok(strpos($h, "J1-$tag") !== false && strpos($h, "J2-$tag") === false, 'DS-05 · the Engineer changes tile lists only engineer changes');
t_ok(strpos($h, "Old $tag → New $tag") !== false && strpos($h, "C1-$tag · Cl $tag") !== false, 'DS-05 · … showing "old → new" and the work order · client');
t_ok(strpos($h, 'Showing <b>engineer changes</b> only') !== false && strpos($h, 'Show all') !== false, 'DS-05 · … says it is filtered, with Show all');
t_ok(strpos($h, '/job?id=' . $J1 . '#plan') !== false, 'DS-05 · the job opens on its Plan & changes');
$hc = tosrm_disruptions_html($d, '', false, 'CLIENT');
t_ok(strpos($hc, "J2-$tag") !== false && strpos($hc, "J1-$tag") === false, 'DS-05 · the Client cancelled tile lists only client cancellations');
$hw = tosrm_disruptions_html($d, '', true);
t_ok(strpos($hw, '<table class="grid"') !== false, 'DS-05 · the wide dashboards keep their table');
$oh = $src('views/ops/operations_home.php');
t_ok(strpos($oh, "\$dzHref('REASSIGN')") !== false && strpos($oh, "id=\"dz\"<?= \$dzOpen ? ' open' : '' ?>") !== false, 'DS-05 · each tile links to its own list and the box opens');
