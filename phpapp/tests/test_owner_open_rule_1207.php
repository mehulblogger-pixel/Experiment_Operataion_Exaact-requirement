<?php
// ============================================================================
//  Owner, 7 Dec 2026 — "Why does the Dashboard's Open inspection calls show 11 and the call
//  register All 20, with no Open filter at the top?" Answers given the same day:
//   1 — a call waiting for report sign-off counts as OPEN (the client has not got the final report);
//   2 — the register still opens on All;
//   3 — the Home box counts a call this office took and sent to another office to carry out,
//       so the box always equals the register's new Open chip.
//  One rule (lib/opskpi.php opk_call_open_sql): open = every register colour but Closed and Cancelled.
// ============================================================================
t_section('Owner 7 Dec — one rule for "open"; the register\'s Open chip; Home box = Open chip');
$root = dirname(__DIR__); $src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$pdo = db(); $tag = 'or' . getmypid(); $prev = $_SESSION ?? [];
$ids = ['usr' => [], 'off' => [], 'call' => [], 'job' => [], 'ins' => [], 'bp' => []];
tosrm_migrate(); tosrm_migrate_b();
try {
    $mkO = function ($c) use ($pdo, &$ids, $tag) { $pdo->prepare("INSERT INTO offices (code, name, city) VALUES (?,?,?)")->execute([$c . substr($tag, -3), "$c $tag", $c]); return $ids['off'][] = (int) $pdo->lastInsertId(); };
    $OA = $mkO('RA'); $OB = $mkO('RB');
    $pdo->prepare("INSERT INTO inspectors (name, emp_code, status, home_office_id, staff_kind, team_role) VALUES (?,?,?,?,?,?)")->execute(["Ravi $tag", 'R' . getmypid(), 'ACTIVE', $OA, 'ASSET', 'FIELD']); $ravi = $ids['ins'][] = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO users (username, first_name, last_name, role, is_active, home_office_id, email) VALUES (?,?,?,?,1,?,?)")->execute(["orCA_$tag", 'Coord', 'A', 'COORDINATOR', $OA, "orca_$tag@example.test"]); $cA = $ids['usr'][] = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO business_partners (legal_name, display_name) VALUES (?,?)")->execute(["Client $tag", "Client $tag"]); $cl = $ids['bp'][] = (int) $pdo->lastInsertId();
    $d3 = date('Y-m-d', strtotime('+3 day')); $dm = date('Y-m-d', strtotime('-3 day'));
    $mkC = function ($exec, $status = 'OPEN', $op = 'SCHEDULED') use ($pdo, &$ids, $tag, $cl, $OA, $d3) {
        $pdo->prepare("INSERT INTO calls (call_code, client_id, ibo_office_id, contracting_office_id, executing_office_id, status, op_status, inspection_required_date, call_received_date, created_at) VALUES (?,?,?,?,?,?,?,?,?,?)")
            ->execute(['OR' . count($ids['call']) . "-$tag", $cl, $OA, $OA, $exec, $status, $op, $d3, date('Y-m-d'), date('c')]); return $ids['call'][] = (int) $pdo->lastInsertId(); };
    $mkJ = function ($call, $d, $closed = 0, $appr = '') use ($pdo, &$ids, $tag, $ravi, $OA) {
        $pdo->prepare("INSERT INTO jobs (job_code, call_id, executing_office_id, contracting_office_id, inspector_id, scheduled_date, inspection_start_date, inspection_end_date, inspection_dates, closed_flag, report_approval, stage, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,'ALLOCATED',?)")
            ->execute(['ORJ' . count($ids['job']) . "-$tag", $call, $OA, $OA, $ravi, $d, $d, $d, $d, $closed, $appr, date('c')]); return $ids['job'][] = (int) $pdo->lastInsertId(); };
    //  Six calls taken by office A:
    $Csent  = $mkC($OB, 'OPEN', 'READY_TO_SCHEDULE');            // sent to office B to carry out, nobody on it yet
    $Csched = $mkC($OA); $mkJ($Csched, $d3);                      // A carries it out, engineer booked
    $Chold  = $mkC($OA, 'OPEN', 'ON_HOLD'); $mkJ($Chold, $d3);    // on hold
    $Csign  = $mkC($OA); $mkJ($Csign, $dm, 1, 'PENDING');         // inspection done, report waiting for sign-off
    $Cdone  = $mkC($OA); $mkJ($Cdone, $dm, 1, 'APPROVED');        // every deputation closed, report signed off — call not formally closed
    $Ccanc  = $mkC($OA, 'CANCELLED', 'CANCELLED');                // cancelled
    $mine = implode(',', $ids['call']);
    $stage = fn($id) => (string) ops_val("SELECT " . opk_stage_sql('c') . " FROM calls c WHERE c.id=?", [$id]);
    t_eq([$stage($Csent), $stage($Csched), $stage($Chold), $stage($Csign), $stage($Cdone), $stage($Ccanc)],
         ['WAIT_EXEC', 'SCHEDULED', 'HOLD', 'SIGNOFF', 'CLOSED', 'CANCELLED'], 'the six calls take the register colours expected');
    $isOpen = fn($id) => (int) ops_val("SELECT COUNT(*) FROM calls c WHERE c.id=? AND " . opk_call_open_sql('c'), [$id]) === 1;
    t_ok($isOpen($Csent) && $isOpen($Csched), 'open: waiting with the other office, and scheduled');
    t_ok($isOpen($Chold), 'open: on hold');
    t_ok($isOpen($Csign), 'open: report waiting for sign-off (answer 1)');
    t_ok(!$isOpen($Cdone), 'not open: every deputation closed and the report signed off — the register says Closed');
    t_ok(!$isOpen($Ccanc), 'not open: cancelled');
    t_eq((int) ops_val("SELECT COUNT(*) FROM calls c WHERE c.id IN ($mine) AND " . opk_call_pred('open')), 4, 'the "open" figure (Home card definition) reads the same rule: 4 of the 6');
    t_eq((int) ops_val("SELECT COUNT(*) FROM calls c WHERE c.id IN ($mine) AND " . opk_call_pred('closed')), 1, '"Closed" is the register\'s Closed colour only (sign-off is not closed)');
    $wasLive = (int) ops_val("SELECT COUNT(*) FROM calls c WHERE c.id IN ($mine) AND " . opk_call_live_sql('c'));
    t_eq($wasLive, 5, '… before, the old reading counted 5 (the signed-off call was still "open" on Home) — the mismatch the owner saw');

    //  The coordinator of office A: Home box = register's Open chip, the call sent to office B included.
    $_SESSION['uid'] = $cA; current_user(true); ua(true);
    $regScope = opk_calls_register_scope();
    $chipAll  = (int) ops_val("SELECT COUNT(*) FROM calls c WHERE $regScope");
    $chipOpen = (int) ops_val("SELECT COUNT(*) FROM calls c WHERE $regScope AND " . opk_stage_sql('c') . " NOT IN ('CLOSED','CANCELLED')");
    t_eq(opk_count_open_calls(), $chipOpen, 'the Home box counts exactly the register\'s Open chip');
    t_ok((int) ops_val("SELECT COUNT(*) FROM calls c WHERE c.id=? AND $regScope", [$Csent]) === 1, '… and the call sent to the other office is in it (answer 3)');
    $d = cd_data();
    t_eq((int) $d['k']['open'], $chipOpen, 'the coordinator Home\'s "Open inspection calls" box shows that number');
    $pipeOpen = array_sum(array_map(fn($p) => (int) $p[1], array_filter($d['pipe'], fn($p) => strpos($p[0], 'Closed in') !== 0)));
    t_eq($pipeOpen, $chipOpen, '"Where every open inspection call stands" adds up to the same number');
    t_ok((bool) array_filter($d['pipe'], fn($p) => $p[0] === 'On hold' && (int) $p[1] >= 1), '… with an "On hold" box when a call is on hold');
    t_ok($chipAll > $chipOpen, 'All is bigger than Open (it also holds Closed and Cancelled)');

    //  The register: an Open chip, opened by the Home box; older ?f=open links land on it; All stays the default.
    t_ok(strpos($src('views/ops/coord_home.php'), "'/calls?st=OPEN'") !== false, 'the Home box opens the register on the Open chip');
    $v = $src('views/ops/calls.php');
    t_ok(strpos($v, "\$chipUrl('OPEN')") !== false && strpos($v, '>Open</span>') !== false, 'the register has an Open chip next to All');
    $o = $src('lib/ops.php');
    t_ok(strpos($o, "if (\$fStage === 'OPEN' && function_exists('opk_call_open_sql'))") !== false, '… which filters with the one rule');
    t_ok(strpos($o, "(\$_GET['f'] ?? '') === 'open'") !== false, '… and an older ?f=open link lands on it');
    $_GET = ['st' => 'OPEN']; $s = call_reg_seeing(call_reg_filters());
    t_ok(in_array('Open (not closed or cancelled)', $s['filters'], true), '"You are seeing" names the Open filter');
    $_GET = []; $s = call_reg_seeing(call_reg_filters());
    t_eq($s['filters'], [], 'with nothing chosen the register shows All, "no filter" (answer 2)');
    t_ok(strpos($src('views/dashboard.php'), "opk_call_open_sql('c')") !== false && strpos($src('lib/customer360.php'), "opk_call_open_sql('c')") !== false
         && strpos($src('lib/tosrm.php'), "opk_call_open_sql('c')") !== false && strpos($src('lib/rescap.php'), "opk_call_open_sql('c')") !== false,
         'every other "Open …" figure (dashboard, customer page, Operations home, scheduling board) reads the same rule');
    t_ok(strpos($src('../docs/03-object-lifecycles.md') . $src('../docs/04-flows/coordinator.md'), 'Owner, 7 Dec 2026') !== false, 'docs record the rule');
} finally {
    $_SESSION = $prev; $_GET = [];
    foreach ($ids['job'] as $j) $pdo->prepare("DELETE FROM jobs WHERE id=?")->execute([$j]);
    foreach ($ids['call'] as $c) $pdo->prepare("DELETE FROM calls WHERE id=?")->execute([$c]);
    foreach ($ids['usr'] as $u) $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$u]);
    foreach ($ids['ins'] as $i) $pdo->prepare("DELETE FROM inspectors WHERE id=?")->execute([$i]);
    foreach ($ids['bp'] as $b) $pdo->prepare("DELETE FROM business_partners WHERE id=?")->execute([$b]);
    foreach ($ids['off'] as $o2) $pdo->prepare("DELETE FROM offices WHERE id=?")->execute([$o2]);
}
