<?php
// ============================================================================
//  Owner, 6 Dec 2026 ("All as recommended"): Cancel · Hold · Resume on every call, no Delete;
//  the people on it are told and press Seen; a late cancellation asks "bill one visit" or "no charge".
// ============================================================================
t_section('Cancel · Hold · Resume a call — everyone told, Seen recorded, late cancellation, no Delete');
$root = dirname(__DIR__); $src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$pdo = db(); $tag = 'cc' . getmypid(); $prev = $_SESSION ?? [];
$ids = ['usr' => [], 'off' => [], 'call' => [], 'job' => [], 'ins' => [], 'bp' => []];
tosrm_migrate(); tosrm_migrate_b(); cc_migrate(); if (function_exists('trust_migrate')) trust_migrate();
try {
    $mkO = function ($c) use ($pdo, &$ids, $tag) { $pdo->prepare("INSERT INTO offices (code, name, city) VALUES (?,?,?)")->execute([$c . substr($tag, -3), "$c $tag", $c]); return $ids['off'][] = (int) $pdo->lastInsertId(); };
    $OA = $mkO('CA'); $OB = $mkO('CB');
    $mkI = function ($n, $off) use ($pdo, &$ids) { $pdo->prepare("INSERT INTO inspectors (name, emp_code, status, home_office_id, staff_kind, team_role) VALUES (?,?,?,?,?,?)")->execute([$n, 'C' . count($ids['ins']) . getmypid(), 'ACTIVE', $off, 'ASSET', 'FIELD']); return $ids['ins'][] = (int) $pdo->lastInsertId(); };
    $mkU = function ($n, $role, $off, $ins = null) use ($pdo, &$ids) { $pdo->prepare("INSERT INTO users (username, first_name, last_name, role, is_active, home_office_id, inspector_id, email) VALUES (?,?,?,?,1,?,?,?)")->execute([$n, $n, '', $role, $off, $ins, $n . '@example.test']); return $ids['usr'][] = (int) $pdo->lastInsertId(); };
    $ravi = $mkI("Ravi $tag", $OB);
    $uA = $mkU("ccA_$tag", 'COORDINATOR', $OA); $uB = $mkU("ccB_$tag", 'COORDINATOR', $OB); $uE = $mkU("ccE_$tag", 'INSPECTOR', $OB, $ravi);
    $uBM = $mkU("ccBM_$tag", 'BRANCH_MANAGER', $OB);
    $as = function ($uid) { $_SESSION['uid'] = $uid; current_user(true); ua(true); if (function_exists('scope_offices')) { try { scope_offices(true); } catch (Throwable $e) {} } };
    $pdo->prepare("INSERT INTO business_partners (legal_name, display_name) VALUES (?,?)")->execute(["Client $tag", "Client $tag"]); $cl = $ids['bp'][] = (int) $pdo->lastInsertId();
    $d3 = date('Y-m-d', strtotime('+3 day'));
    $mkC = function ($d) use ($pdo, &$ids, $tag, $cl, $OA, $OB) {
        $pdo->prepare("INSERT INTO calls (call_code, client_id, ibo_office_id, contracting_office_id, executing_office_id, status, op_status, inspection_required_date, billable_rate, billable_value, created_at) VALUES (?,?,?,?,?,'OPEN','SCHEDULED',?,8000,8000,?)")
            ->execute(['CC' . count($ids['call']) . "-$tag", $cl, $OA, $OA, $OB, $d, date('c')]); return $ids['call'][] = (int) $pdo->lastInsertId(); };
    $mkJ = function ($call, $d) use ($pdo, &$ids, $tag, $ravi, $OA, $OB, $uB) {
        $pdo->prepare("INSERT INTO jobs (job_code, call_id, executing_office_id, contracting_office_id, inspector_id, scheduled_date, inspection_start_date, inspection_end_date, inspection_dates, closed_flag, stage, created_by, created_at) VALUES (?,?,?,?,?,?,?,?,?,0,'ALLOCATED',?,?)")
            ->execute(['CCJ' . count($ids['job']) . "-$tag", $call, $OB, $OA, $ravi, $d, $d, $d, $d, "ccB_$tag", date('c')]);
        $id = $ids['job'][] = (int) $pdo->lastInsertId(); if (function_exists('job_visits_sync')) job_visits_sync($id, $ravi); return $id; };
    $cl1 = fn($id) => ops_one("SELECT * FROM calls WHERE id=?", [$id]);
    $C1 = $mkC($d3); $J1 = $mkJ($C1, $d3);

    // ---- who may
    $as($uB);
    t_ok(!cc_can($cl1($C1)), 'the executing office (Mumbai) cannot cancel or hold — it only sees the status');
    $as($uE); t_ok(!cc_can($cl1($C1)), 'nor can the engineer');
    $as($uA); t_ok(cc_can($cl1($C1)), 'the office holding the contract, coordinator level, can');

    // ---- hold
    t_ok(strpos(cc_hold($C1, 'no', 'CLIENT'), 'at least 5') !== false, 'a reason is required');
    t_eq(cc_hold($C1, 'Client: material not ready', 'CLIENT'), '', 'put on hold');
    t_ok(cc_is_on_hold($cl1($C1)) && strpos(cc_alloc_block($cl1($C1)), 'on hold') !== false, '(c) a call on hold cannot be allocated');
    $to = ops_all("SELECT t.user_id, t.why FROM call_notice_to t JOIN call_notices n ON n.id=t.notice_id WHERE n.call_id=? AND n.kind='HOLD'", [$C1]);
    $who = array_column($to, 'why', 'user_id');
    t_ok(isset($who[$uE]) && $who[$uE] === 'engineer' && isset($who[$uB]) && $who[$uB] !== '' && !isset($who[$uBM]),
         'A · the engineer and the executing office\'s coordinator are told (not every manager)');
    $as($uE);
    $mine = cc_pending_for_me();
    t_ok(count($mine) === 1 && strpos(cc_card(), 'On hold — do not go') !== false, 'the engineer\'s Home shows the change with a Seen button');
    t_ok(cc_mark_seen((int) $mine[0]['to_id']) && cc_pending_for_me() === [], '… Seen clears it');
    t_ok((string) ops_val("SELECT seen_at FROM call_notice_to WHERE user_id=? AND notice_id=?", [$uE, (int) $mine[0]['id']]) !== '', '… and the time he saw it is recorded');
    $as($uA);
    t_ok(strpos(cc_panel($cl1($C1)), 'not seen yet') !== false && strpos(cc_panel($cl1($C1)), 'Seen ') !== false, 'the call page shows who was told and who has seen it');

    // ---- resume
    t_eq(cc_resume($C1, 'Client confirmed material ready'), '', 'resumed');
    t_eq(cc_state($cl1($C1)), 'SCHEDULED', '… back to the status it had before the hold');
    t_eq(cc_alloc_block($cl1($C1)), '', '… and it can be allocated again');

    // ---- cancel: a worked day refuses; otherwise the deputations go with it
    $C2 = $mkC($d3); $J2 = $mkJ($C2, $d3);
    $pdo->prepare("UPDATE job_visits SET status='DONE' WHERE job_id=?")->execute([$J2]);
    t_ok(strpos(cc_cancel($C2, 'Client stopped the order', 'CLIENT'), 'End early') !== false, '(b) a call with a day already worked cannot be cancelled — use End early');
    t_eq(cc_cancel($C1, 'Client stopped the order', 'CLIENT'), '', '(b) nothing worked yet: cancelled');
    t_ok(cc_is_cancelled($cl1($C1)) && strtoupper((string) ops_val("SELECT stage FROM jobs WHERE id=?", [$J1])) === 'CANCELLED', '… its deputation is cancelled with it, the engineer is free');
    t_ok(strpos(cc_alloc_block($cl1($C1)), 'cancelled') !== false, 'a cancelled call cannot be allocated');
    t_ok(strpos(cc_hold($C1, 'try a hold now', 'CLIENT'), 'cannot be put on hold') !== false, 'a cancelled call cannot be put on hold');

    // ---- late cancellation: the day before after the cut-off, or on the day
    $today = date('Y-m-d');
    $C3 = $mkC($today); $J3 = $mkJ($C3, $today);
    t_eq(cc_late_day(ops_one("SELECT * FROM jobs WHERE id=?", [$J3])), $today, 'B · a deputation due today is a late cancellation');
    $tom = date('Y-m-d', strtotime('+1 day')); $C4 = $mkC($tom); $J4 = $mkJ($C4, $tom);
    $job4 = ops_one("SELECT * FROM jobs WHERE id=?", [$J4]);
    t_eq(cc_late_day($job4, strtotime(date('Y-m-d') . ' 10:00')), '', '… due tomorrow, cancelled at 10:00 today: not late');
    t_eq(cc_late_day($job4, strtotime(date('Y-m-d') . ' 19:00')), $tom, '… due tomorrow, cancelled at 19:00 today (after the 18:00 cut-off): late');
    t_ok(strpos(cc_cancel($C3, 'Client: plant shutdown', 'CLIENT'), 'late cancellation') !== false, 'a late cancellation needs the choice');
    t_ok(strpos(cc_cancel($C3, 'Client: plant shutdown', 'CLIENT', [$J3 => ['charge' => 'NONE', 'why' => '']]), 'not charged') !== false, '"No charge" needs a reason');
    t_eq(cc_cancel($C3, 'Client: plant shutdown', 'CLIENT', [$J3 => ['charge' => 'BILL']]), '', '"Bill the client one visit" accepted');
    t_ok(in_array($J3, array_map(fn($r) => (int) $r['job_id'], cc_to_bill()), true), '… Finance sees "late cancellation to bill" until the charge is added');
    t_ok(cc_late_claim_ok($J3, $today) && !cc_late_claim_ok($J1, $d3), '… and the engineer may claim that day\'s travel (only on a late cancellation)');

    // ---- no Delete
    $o = $src('lib/ops.php'); $cd = $src('views/ops/call_detail.php');
    t_ok(strpos($o, "is never deleted — use Cancel") !== false && strpos($o, 'DELETE FROM calls WHERE id=?') === false, '2 · the delete route deletes nothing — it says to use Cancel');
    t_ok(strpos($cd, 'Delete call') === false && strpos($src('lib/access.php'), "'ops.call.delete' =>") === false, '2 · no Delete button, and the "Delete calls" right is gone');
    t_ok(strpos($src('lib/tosrm.php'), "cc_cancel(\$callId") !== false, 'cancelling from the Status & questions panel goes through the same door');
    t_ok(strpos($src('lib/expenses.php'), 'cc_late_claim_ok') !== false && strpos($src('views/ops/settings.php'), 'late_cancel_cutoff') !== false, 'the travel claim and the cut-off setting are wired');
    $doc = $src('../docs/02-permission-matrix.md') . $src('../docs/03-object-lifecycles.md') . $src('../docs/04-flows/coordinator.md');
    t_ok(strpos($doc, 'Cancel · Hold · Resume') !== false && strpos($doc, 'call_notices') !== false && strpos($doc, 'late cancellation') !== false, 'Docs and code agree');
} finally {
    foreach ($ids['job'] as $i) foreach (['job_visits', 'assignment_events', 'site_visits', 'jobs'] as $t) { try { $pdo->prepare("DELETE FROM $t WHERE " . ($t === 'jobs' ? 'id' : 'job_id') . "=?")->execute([$i]); } catch (Throwable $e) {} }
    foreach ($ids['call'] as $i) { foreach (ops_all("SELECT id FROM call_notices WHERE call_id=?", [$i]) ?: [] as $n) $pdo->prepare("DELETE FROM call_notice_to WHERE notice_id=?")->execute([(int) $n['id']]);
        foreach (['call_notices', 'call_status_events'] as $t) { try { $pdo->prepare("DELETE FROM $t WHERE call_id=?")->execute([$i]); } catch (Throwable $e) {} }
        $pdo->prepare("DELETE FROM calls WHERE id=?")->execute([$i]); }
    foreach (['usr' => 'users', 'ins' => 'inspectors', 'bp' => 'business_partners', 'off' => 'offices'] as $k => $t) foreach ($ids[$k] as $i) $pdo->prepare("DELETE FROM $t WHERE id=?")->execute([$i]);
    $_SESSION = $prev; if (function_exists('current_user')) current_user(true); if (function_exists('ua')) ua(true);
}
