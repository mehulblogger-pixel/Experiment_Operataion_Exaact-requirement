<?php
// ============================================================================
//  Deputation changes (owner, 4 Dec 2026 — pictures W2M47Z9n, "It is ok you can
//  proceed"). Ahmedabad holds the contract, Mumbai does the work:
//    · Extend / Suspend / End early — Ahmedabad does it; Mumbai asks (Pending →
//      Done / Declined / Withdrawn); the dates, the engineer's free days, the
//      credit (agreed rate × the real days) and the client value follow
//    · Change engineer — Mumbai, for a date range, with a reason; days, credit
//      and client value unchanged; the first engineer is free on those days
//    · Add an engineer — only on Ahmedabad's instruction (chargeable to the
//      client); Mumbai may ask, nothing is added until Ahmedabad agrees;
//      not charged → needs a reason, the credit stays
//    · Mumbai cannot change the length behind Ahmedabad's back on the save
// ============================================================================
t_section('Deputation changes — extend, suspend, end early, change / add an engineer between two offices');
$root = dirname(__DIR__);
$src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$pdo = db();
$tag = 'dc' . getmypid();
$prevSess = $_SESSION ?? [];
$ids = ['usr' => [], 'off' => [], 'call' => [], 'job' => [], 'ins' => []];
if (function_exists('sched_migrate')) sched_migrate();
dc_migrate();

try {
    $mkO = function ($c) use ($pdo, &$ids, $tag) { $pdo->prepare("INSERT INTO offices (code, name, city) VALUES (?,?,?)")->execute([$c . substr($tag, -3), "$c $tag", $c]); return $ids['off'][] = (int) $pdo->lastInsertId(); };
    $AHM = $mkO('DA'); $MUM = $mkO('DM');
    $mkU = function ($n, $role, $off) use ($pdo, &$ids) { $pdo->prepare("INSERT INTO users (username, first_name, role, is_active, home_office_id) VALUES (?,?,?,1,?)")->execute([$n, $n, $role, $off]); return $ids['usr'][] = (int) $pdo->lastInsertId(); };
    $uA = $mkU("dcA_$tag", 'COORDINATOR', $AHM); $uM = $mkU("dcM_$tag", 'COORDINATOR', $MUM);
    $as = function ($uid) { $_SESSION['uid'] = $uid; current_user(true); ua(true); if (function_exists('scope_offices')) { try { scope_offices(true); } catch (Throwable $e) {} } };
    $mkI = function ($n) use ($pdo, &$ids, $MUM) { $pdo->prepare("INSERT INTO inspectors (name, emp_code, status, home_office_id, staff_kind, team_role) VALUES (?,?,?,?,?,?)")->execute([$n, 'D' . count($ids['ins']), 'ACTIVE', $MUM, 'ASSET', 'FIELD']); return $ids['ins'][] = (int) $pdo->lastInsertId(); };
    $Ravi = $mkI("Ravi $tag"); $Sunil = $mkI("Sunil $tag"); $Amit = $mkI("Amit $tag");
    $f = ['call_code' => "DC-$tag", 'ibo_office_id' => $AHM, 'contracting_office_id' => $AHM, 'executing_office_id' => $MUM, 'status' => 'ALLOCATED',
          'engagement_type' => 'CONTINUOUS', 'days_count' => 10, 'inspection_required_date' => '2027-03-01', 'billable_basis' => 'MANDAY', 'billable_rate' => 10500,
          'billable_qty' => 10, 'billable_value' => 105000, 'credit_type' => 'MANDAY', 'credit_rate' => 6000, 'expected_credit' => 60000, 'credit_status' => 'AGREED', 'created_at' => date('c')];
    $pdo->prepare("INSERT INTO calls (" . implode(',', array_keys($f)) . ") VALUES (" . implode(',', array_fill(0, count($f), '?')) . ")")->execute(array_values($f));
    $C = $ids['call'][] = (int) $pdo->lastInsertId();
    $plan = sched_resolve(['engagement_type' => 'CONTINUOUS', 'days_count' => 10, 'scheduled_date' => '2027-03-01'], $MUM)['dates'];
    $pdo->prepare("INSERT INTO jobs (job_code, call_id, executing_office_id, contracting_office_id, inspector_id, engagement_type, days_count, scheduled_date, inspection_start_date, inspection_end_date, inspection_dates, closed_flag, credit_type, credit_rate, expected_credit, invoice_value, stage, created_at)
                   VALUES (?,?,?,?,?,'CONTINUOUS',10,'2027-03-01',?,?,?,0,'MANDAY',6000,60000,105000,'ALLOCATED',?)")
        ->execute(["DCJ-$tag", $C, $MUM, $AHM, $Ravi, $plan[0], end($plan), implode(',', $plan), date('c')]);
    $J = $ids['job'][] = (int) $pdo->lastInsertId();
    job_visits_sync($J, $Ravi);
    $job = fn() => ops_one("SELECT * FROM jobs WHERE id=?", [$J]);
    $days = fn() => array_values(array_filter(explode(',', (string) $job()['inspection_dates'])));
    t_eq([count($plan), $plan[0], end($plan)], [10, '2027-03-01', '2027-03-11'], 'the plan: 10 working days, 1–11 Mar 2027 (Sunday 7 Mar stepped over)');

    // ---- who does what -------------------------------------------------------------------------
    $as($uM);
    t_eq([dc_can_contract($job(), ops_one("SELECT * FROM calls WHERE id=?", [$C])), dc_can_exec($job(), ops_one("SELECT * FROM calls WHERE id=?", [$C]))], [false, true], 'Mumbai (does the work): changes the engineer, cannot extend / suspend / end');
    $as($uA);
    t_eq([dc_can_contract($job(), ops_one("SELECT * FROM calls WHERE id=?", [$C])), dc_can_exec($job(), ops_one("SELECT * FROM calls WHERE id=?", [$C]))], [true, false], 'Ahmedabad (holds the contract): extends / suspends / ends, does not pick engineers');

    // ---- Mumbai asks to extend; Ahmedabad is reminded and does it -----------------------------------
    $as($uM);
    t_eq(dc_request($job(), 'EXTEND', ['mode' => 'DAYS', 'n' => 5], ''), 'Say why — the other office reads it.', 'a request needs a reason');
    t_eq(dc_request($job(), 'EXTEND', ['mode' => 'DAYS', 'n' => 5], 'Client extended the pour by a week'), '', 'Mumbai asks Ahmedabad to extend by 5 working days');
    t_eq(count(dc_waiting_for_me()), 0, 'Mumbai is not asked to answer its own request');
    $as($uA);
    $w = dc_waiting_for_me();
    t_eq([count($w), $w[0]['kind'] ?? '', $w[0]['status'] ?? ''], [1, 'EXTEND', 'PENDING'], 'Ahmedabad sees it waiting (Home / pending tasks)');
    //  The engineer is busy on one of the new days → refused, saying when.
    $pdo->prepare("INSERT INTO jobs (job_code, call_id, executing_office_id, inspector_id, engagement_type, scheduled_date, inspection_dates, closed_flag, stage, created_at) VALUES (?,?,?,?,'SINGLE','2027-03-13','2027-03-13',0,'ALLOCATED',?)")
        ->execute(["DCX-$tag", $C, $MUM, $Ravi, date('c')]);
    $Other = $ids['job'][] = (int) $pdo->lastInsertId();
    $e = dc_extend($job(), 'DAYS', 5, '', 'Client extended the pour by a week', (int) $w[0]['id']);
    t_ok(strpos($e, 'is not free on') !== false && strpos($e, fdate('2027-03-13')) !== false, 'Extend refused: Ravi is on another job on 13 Mar ("' . $e . '")');
    $pdo->prepare("DELETE FROM jobs WHERE id=?")->execute([$Other]);
    t_eq(dc_extend($job(), 'DAYS', 5, '', 'Client extended the pour by a week', (int) $w[0]['id']), '', 'Ahmedabad extends by 5 working days');
    dc_request_close((int) $w[0]['id'], 'DONE');
    $d = $days(); $j = $job();
    t_eq([count($d), end($d), (float) $j['expected_credit'], (float) $j['invoice_value']], [15, '2027-03-17', 90000.0, 157500.0],
         '→ 15 days to 17 Mar (Sunday 14 stepped over); credit 6,000 × 15 = 90,000; client 10,500 × 15 = 1,57,500');
    t_eq(ops_val("SELECT status FROM dep_changes WHERE id=?", [(int) $w[0]['id']]), 'DONE', 'the request is Done');
    t_ok(isset(inspector_day_load($Ravi)['2027-03-16']), 'Ravi shows busy on the added days (16 Mar)');

    // ---- Change engineer for two days (Mumbai) ---------------------------------------------------------
    $as($uM);
    t_eq(dc_change_engineer($job(), '2027-03-03', '2027-03-04', $Sunil, '', ''), 'Say why the engineer changes.', 'Change engineer needs the reason');
    t_eq(dc_change_engineer($job(), '2027-03-03', '2027-03-04', $Sunil, 'SICK', 'fever'), '', 'Mumbai puts Sunil on 3–4 Mar (Ravi sick)');
    $v = []; foreach (job_visits($J) as $x) $v[substr($x['visit_date'], 0, 10)] = (int) $x['inspector_id'];
    t_eq([$v['2027-03-03'], $v['2027-03-04'], $v['2027-03-05'], (int) $job()['inspector_id']], [$Sunil, $Sunil, $Ravi, $Ravi], 'Sunil on 3–4 Mar, Ravi again from 5 Mar; Ravi stays the deputation\'s engineer');
    t_eq([(float) $job()['expected_credit'], (float) $job()['invoice_value'], count($days())], [90000.0, 157500.0, 15], 'days, credit and client value unchanged');
    $L = inspector_day_load($Ravi);
    t_ok(!isset($L['2027-03-03']) && isset($L['2027-03-05']), 'Ravi is free on 3 Mar, busy again on 5 Mar');
    t_ok(isset(inspector_day_load($Sunil)['2027-03-03']), 'Sunil is busy on 3 Mar');
    [$m] = availability_matrix([$MUM], '2027-03-02', '2027-03-06');
    t_eq([$m[$Ravi]['2027-03-03'] ?? '', $m[$Sunil]['2027-03-03'] ?? '', $m[$Ravi]['2027-03-05'] ?? ''], ['AVAILABLE', 'ON_JOB', 'ON_JOB'], 'Availability board: each day shows the engineer who works it');

    // ---- Suspend 9–10 Mar (Ahmedabad) --------------------------------------------------------------------
    $as($uA);
    t_eq(dc_suspend($job(), '2027-03-09', '2027-03-11', 'Client stopped the site for a statutory audit'), '', 'Ahmedabad suspends 9 Mar, work resumes 11 Mar');
    $d = $days();
    t_eq([count($d), in_array('2027-03-09', $d, true), in_array('2027-03-10', $d, true), end($d), (float) $job()['expected_credit']], [13, false, false, '2027-03-17', 78000.0],
         '→ 9 and 10 Mar dropped, the end date stays 17 Mar; credit 6,000 × 13 = 78,000 (answer 1 A)');
    t_ok(!isset(inspector_day_load($Ravi)['2027-03-09']), 'Ravi is free during the suspension');
    t_eq(dc_suspend($job(), '2027-03-12', '', 'again'), '', 'a second suspension after the first one closed is allowed');
    $pdo->prepare("DELETE FROM dep_status_events WHERE job_id=? AND at>=?")->execute([$J, '2027-03-12']); dc_refresh($J);
    t_eq(count($days()), 13, 'removing it restores the days');

    // ---- End early on 15 Mar --------------------------------------------------------------------------------
    t_eq(dc_end_early($job(), '2027-03-15', 'COMPLETED_EARLY', ''), 'Say why — this is the record of the early end.', 'End early needs a reason');
    t_eq(dc_end_early($job(), '2027-03-15', 'COMPLETED_EARLY', 'Fabrication finished ahead of plan'), '', 'Ahmedabad ends it early — last working day 15 Mar');
    $d = $days();
    t_eq([count($d), end($d), (float) $job()['expected_credit'], (float) $job()['invoice_value']], [11, '2027-03-15', 66000.0, 115500.0],
         '→ 11 days worked; credit 6,000 × 11 = 66,000; client 10,500 × 11 = 1,15,500');
    t_ok(!isset(inspector_day_load($Ravi)['2027-03-16']), 'Ravi is free from 16 Mar (the next day)');
    t_ok(strpos(dc_extend($job(), 'DAYS', 2, '', 'more'), 'allocate a new') !== false, 'a deputation ended early is not extended — "allocate a new …"');
    t_ok(strpos((string) dc_end_early($job(), '2027-03-12', 'TERMINATED', 'x'), 'already ended early') !== false, 'it cannot be ended early twice');

    // ---- Extra engineer: Mumbai asks → Ahmedabad agrees (not charged, with reason) → Mumbai adds -----------------
    $as($uM);
    t_eq(dc_request($job(), 'ADD_ENG', ['dates' => ['2027-03-05'], 'charged' => 1], 'Client wants a second shift on the pour'), '', 'Mumbai asks for an extra engineer on 5 Mar');
    t_eq((int) ops_val("SELECT COUNT(*) FROM jobs WHERE extra_of_job_id=?", [$J]), 0, 'nothing is added while Ahmedabad has not agreed');
    $as($uA);
    $rq = dc_waiting_for_me(); $rq = end($rq);
    t_eq([$rq['kind'], (int) $rq['from_office_id'], (int) $rq['to_office_id']], ['ADD_ENG', $MUM, $AHM], 'Ahmedabad is asked');
    $ops = $src('lib/depchange.php');
    t_ok(strpos($ops, "if (!\$rp['charged'] && \$rp['nocharge_reason'] === '') { \$err = 'Say why the client is not charged for the extra engineer.'; break; }") !== false, 'agreeing without charging the client needs a reason');
    dc_request_close((int) $rq['id'], 'DONE', 'Agreed');
    dc_record($job(), 'ADD_ENG', 'extra', 'Client wants a second shift on the pour', ['dates' => ['2027-03-05'], 'charged' => 0, 'nocharge_reason' => 'Goodwill — our delay'], 'PENDING', 1, $AHM, $MUM);
    $as($uM);
    $ins = dc_waiting_for_me(); $ins = end($ins);
    t_eq([$ins['kind'], (int) $ins['to_office_id']], ['ADD_ENG', $MUM], 'Mumbai now has Ahmedabad\'s instruction');
    [$code, $err] = dc_add_engineer($job(), ['2027-03-05'], $Ravi, false, 'x');
    t_ok(strpos($err, 'already on this') !== false, 'the same engineer cannot be the extra one');
    [$code, $err] = dc_add_engineer($job(), ['2027-03-05'], $Amit, false, 'Second shift · not charged: Goodwill', (int) $ins['id']);
    t_eq($err, '', 'Mumbai adds Amit for 5 Mar as instructed (' . $code . ')');
    $x = ops_one("SELECT * FROM jobs WHERE extra_of_job_id=?", [$J]); $ids['job'][] = (int) $x['id'];
    t_eq([(int) $x['inspector_id'], (string) $x['inspection_dates'], (float) $x['invoice_value'], (float) $x['expected_credit'], (int) $x['extra_charged']], [$Amit, '2027-03-05', 0.0, 6000.0, 0],
         'linked extra deputation: Amit, 5 Mar, client not charged (0), Mumbai still credited 6,000 (answer 2 A)');
    t_ok(isset(inspector_day_load($Amit)['2027-03-05']), 'Amit shows busy on 5 Mar');
    t_eq((float) $job()['expected_credit'], 66000.0, 'the main deputation\'s credit is untouched');
    $as($uA); [$c2, $e2] = dc_add_engineer($job(), ['2027-03-06'], $Sunil, true, 'Charged second engineer');
    $x2 = ops_one("SELECT * FROM jobs WHERE job_code=?", [$c2]); $ids['job'][] = (int) $x2['id'];
    t_eq([(float) $x2['invoice_value'], (float) $x2['expected_credit']], [10500.0, 6000.0], 'an extra engineer charged to the client: client 10,500, credit 6,000');

    // ---- the save, the screens, the docs ---------------------------------------------------------------------
    $as($uM);
    $call = ops_one("SELECT * FROM calls WHERE id=?", [$C]);
    t_ok(strpos(dc_length_change_block($job(), $call, array_slice($days(), 0, 8)), 'Ask to extend') !== false, 'Mumbai\'s ordinary save cannot shorten the deputation — "Ask to extend / Ask to end early"');
    t_eq(dc_length_change_block($job(), $call, $days()), '', 'saving the same days (e.g. a new engineer or hours) is fine');
    $as($uA); t_eq(dc_length_change_block($job(), $call, array_slice($days(), 0, 8)), '', 'Ahmedabad may change the length');
    $h = array_column(dc_history($J), 'kind');
    foreach (['EXTEND', 'CHANGE_ENG', 'SUSPEND', 'END_EARLY', 'ADD_ENG'] as $k) t_ok(in_array($k, $h, true), "History keeps the $k change");
    $o = $src('lib/ops.php');
    t_ok(strpos($o, "case \$route === 'dep-change':") !== false && strpos($o, "dc_length_change_block(\$job, \$call, \$jdates)") !== false, 'the card\'s actions and the save rule are wired');
    $jd = $src('views/ops/job_detail.php');
    t_ok(strpos($jd, "require __DIR__ . '/_dep_changes.php'") !== false && strpos($jd, 'assignment lifecycle · readiness &amp; confirmation · communication log') !== false,
         'deputation page: Plan & changes card; lifecycle, readiness and communication log kept under "More"');
    t_ok(strpos($src('views/ops/call_detail.php'), "\$dcBack = 'call'; require __DIR__ . '/_dep_changes.php';") !== false, 'call page: the contracting office acts on each deputation from here');
    t_ok(strpos($src('../docs/03-object-lifecycles.md'), '## Deputation change requests') !== false && strpos($src('../docs/02-permission-matrix.md'), 'dc_can_contract()') !== false,
         'Docs and code agree (lifecycle, permission matrix)');
} finally {
    $_SESSION = $prevSess; if (function_exists('current_user')) current_user(true); if (function_exists('ua')) ua(true);
    foreach ($ids['job'] as $i) { $pdo->prepare("DELETE FROM job_visits WHERE job_id=?")->execute([$i]); $pdo->prepare("DELETE FROM dep_status_events WHERE job_id=?")->execute([$i]); $pdo->prepare("DELETE FROM dep_changes WHERE job_id=?")->execute([$i]); $pdo->prepare("DELETE FROM jobs WHERE id=?")->execute([$i]); }
    foreach ($ids['call'] as $i) $pdo->prepare("DELETE FROM calls WHERE id=?")->execute([$i]);
    foreach ($ids['ins'] as $i) $pdo->prepare("DELETE FROM inspectors WHERE id=?")->execute([$i]);
    foreach ($ids['usr'] as $i) $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$i]);
    foreach ($ids['off'] as $i) $pdo->prepare("DELETE FROM offices WHERE id=?")->execute([$i]);
}
