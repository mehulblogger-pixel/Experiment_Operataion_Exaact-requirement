<?php
// ============================================================================
//  Owner, 7 Dec 2026 — four answers ("Yes, as described" to each):
//   1 — Extra engineer: the executing office picks the person when it asks; the contracting
//       office sees the name and Agrees; the person is added at once and e-mailed.
//   2 — A Business unit filter on the Call register and the Inspection assignment register.
//   3 — Call number vs job number: the job register and job page show the call beside the job.
//   4 — Availability: "Several days" opens under the person; the bottom box is gone.
// ============================================================================
t_section('Owner 7 Dec — extra engineer picked by the executing office; Business unit filter; call beside job; Availability');
$root = dirname(__DIR__); $src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$pdo = db(); $tag = 'xb' . getmypid(); $prev = $_SESSION ?? [];
$ids = ['usr' => [], 'off' => [], 'call' => [], 'job' => [], 'ins' => []];
if (function_exists('sched_migrate')) sched_migrate();
dc_migrate();
try {
    $mkO = function ($c) use ($pdo, &$ids, $tag) { $pdo->prepare("INSERT INTO offices (code, name, city) VALUES (?,?,?)")->execute([$c . substr($tag, -3), "$c $tag", $c]); return $ids['off'][] = (int) $pdo->lastInsertId(); };
    $MUM = $mkO('XM'); $AHM = $mkO('XA');                                   // Mumbai holds the contract, Ahmedabad does the work
    $mkU = function ($n, $role, $off) use ($pdo, &$ids) { $pdo->prepare("INSERT INTO users (username, first_name, role, is_active, home_office_id) VALUES (?,?,?,1,?)")->execute([$n, $n, $role, $off]); return $ids['usr'][] = (int) $pdo->lastInsertId(); };
    $uM = $mkU("xbM_$tag", 'COORDINATOR', $MUM); $uA = $mkU("xbA_$tag", 'COORDINATOR', $AHM);
    $as = function ($uid) { $_SESSION['uid'] = $uid; current_user(true); ua(true); if (function_exists('scope_offices')) { try { scope_offices(true); } catch (Throwable $e) {} } };
    $mkI = function ($n, $off, $role = 'FIELD') use ($pdo, &$ids) { $pdo->prepare("INSERT INTO inspectors (name, emp_code, status, home_office_id, staff_kind, team_role) VALUES (?,?,?,?,?,?)")->execute([$n, 'X' . count($ids['ins']) . getmypid(), 'ACTIVE', $off, 'ASSET', $role]); return $ids['ins'][] = (int) $pdo->lastInsertId(); };
    $Insp2 = $mkI("Insp2 $tag", $AHM); $Bam = $mkI("Bam $tag", $AHM); $Office = $mkI("Office $tag", $AHM, 'OFFICE'); $NoSite = $mkI("NoSite $tag", $AHM, 'NOSITE'); $MumEng = $mkI("MumEng $tag", $MUM);
    $f = ['call_code' => "XB-$tag", 'ibo_office_id' => $MUM, 'contracting_office_id' => $MUM, 'executing_office_id' => $AHM, 'status' => 'ALLOCATED', 'sbu' => 'IND',
          'engagement_type' => 'CONTINUOUS', 'days_count' => 10, 'inspection_required_date' => '2027-04-01', 'billable_basis' => 'MANDAY', 'billable_rate' => 9000,
          'billable_qty' => 10, 'billable_value' => 90000, 'credit_type' => 'MANDAY', 'credit_rate' => 4500, 'expected_credit' => 45000, 'credit_status' => 'AGREED', 'created_at' => date('c')];
    $pdo->prepare("INSERT INTO calls (" . implode(',', array_keys($f)) . ") VALUES (" . implode(',', array_fill(0, count($f), '?')) . ")")->execute(array_values($f));
    $C = $ids['call'][] = (int) $pdo->lastInsertId();
    $plan = sched_resolve(['engagement_type' => 'CONTINUOUS', 'days_count' => 10, 'scheduled_date' => '2027-04-01'], $AHM)['dates'];
    $pdo->prepare("INSERT INTO jobs (job_code, call_id, executing_office_id, contracting_office_id, inspector_id, engagement_type, days_count, scheduled_date, inspection_start_date, inspection_end_date, inspection_dates, closed_flag, credit_type, credit_rate, expected_credit, invoice_value, stage, sbu, created_at)
                   VALUES (?,?,?,?,?,'CONTINUOUS',10,'2027-04-01',?,?,?,0,'MANDAY',4500,45000,90000,'ALLOCATED','IND',?)")
        ->execute(["XBJ-$tag", $C, $AHM, $MUM, $Insp2, $plan[0], end($plan), implode(',', $plan), date('c')]);
    $J = $ids['job'][] = (int) $pdo->lastInsertId(); job_visits_sync($J, $Insp2);
    $job = fn() => ops_one("SELECT * FROM jobs WHERE id=?", [$J]); $call = fn() => ops_one("SELECT * FROM calls WHERE id=?", [$C]);
    $d = '2027-04-06';

    // ---- 1 · the executing office picks the person when it asks -------------------------------------
    $as($uA);
    t_ok(dc_can_exec($job(), $call()) && !dc_can_contract($job(), $call()), 'Ahmedabad does the work (picks people), Mumbai holds the contract');
    t_ok(strpos(dc_extra_check($job(), [$d], 0), 'Pick the extra engineer') === 0, 'asking without a person is refused: "Pick the extra engineer — your office chooses the person."');
    t_ok(strpos(dc_extra_check($job(), [$d], $Insp2), 'already on this') !== false, 'the engineer already on it cannot be the extra one');
    t_ok(dc_extra_check($job(), [$d], $NoSite) !== '', 'back office "never sent to site" cannot be picked');
    t_eq(dc_extra_check($job(), [$d], $Office), '', 'back office who can be deputed can be picked');
    t_eq(dc_extra_check($job(), [$d], $Bam), '', 'Bam is free on 6 Apr — can be picked');
    t_ok(in_array($Office, array_map(fn($i) => (int) $i['id'], dc_engineer_choices($job(), $call())), true) && !in_array($NoSite, array_map(fn($i) => (int) $i['id'], dc_engineer_choices($job(), $call())), true),
         'the "Who" list offers field and deputable back office, never "never sent to site"');
    //  Bam busy on another job that day → told before sending
    $pdo->prepare("INSERT INTO jobs (job_code, call_id, executing_office_id, inspector_id, scheduled_date, inspection_start_date, inspection_end_date, inspection_dates, closed_flag, stage, created_at) VALUES (?,?,?,?,?,?,?,?,0,'ALLOCATED',?)")
        ->execute(["XBB-$tag", $C, $AHM, $Bam, '2027-04-08', '2027-04-08', '2027-04-08', '2027-04-08', date('c')]);
    $Jb = $ids['job'][] = (int) $pdo->lastInsertId(); job_visits_sync($Jb, $Bam);
    t_ok(strpos(dc_extra_check($job(), ['2027-04-08'], $Bam), 'is not free on') !== false, 'a person busy on a requested day is refused before sending ("… is not free on 08 Apr …")');

    //  The request carries the person; its words name them
    $rp = ['dates' => [$d], 'charged' => 1, 'ask' => 1, 'inspector_id' => $Bam];
    t_eq(dc_request($job(), 'ADD_ENG', $rp, 'Vendor requested a second inspector'), '', 'Ahmedabad asks Mumbai for Bam on 6 Apr');
    t_eq((int) ops_val("SELECT COUNT(*) FROM jobs WHERE extra_of_job_id=?", [$J]), 0, 'nothing is added until Mumbai agrees');
    $req = ops_one("SELECT * FROM dep_changes WHERE job_id=? AND is_request=1 AND status='PENDING' AND kind='ADD_ENG' ORDER BY id DESC", [$J]);
    t_ok(strpos((string) $req['summary'], "Bam $tag as an extra engineer") === 0, 'Mumbai reads the name: "Bam … as an extra engineer on 06 Apr 2027"');

    //  Mumbai agrees — the person is added at once, checked as Ahmedabad's choice (Mumbai cannot see Ahmedabad's people)
    $as($uM);
    t_ok(dc_can_contract($job(), $call()) && !dc_can_exec($job(), $call()), 'Mumbai holds the contract and does not pick people');
    [$code, $err] = dc_add_engineer($job(), [$d], $Bam, true, 'Vendor requested a second inspector', (int) $req['id'], '', true);
    t_eq($err, '', 'Agree adds Bam at once (' . $code . ') — Mumbai does not pick anyone');
    $x = ops_one("SELECT * FROM jobs WHERE job_code=?", [$code]); if ($x) $ids['job'][] = (int) $x['id'];
    t_eq([(int) $x['inspector_id'], (int) $x['extra_of_job_id'], (string) $x['inspection_dates']], [$Bam, $J, $d], 'linked extra assignment: Bam, 6 Apr');
    t_ok(isset(inspector_day_load($Bam)[$d]), 'Bam shows busy on 6 Apr');
    $o = $src('lib/depchange.php');
    t_ok(strpos($o, "dc_add_engineer(\$job, (array)(\$rp['dates'] ?? []), \$who, !empty(\$rp['charged'])") !== false && strpos($o, "send_assignment_email(\$newId)") !== false,
         'the Agree path adds the named person and e-mails them the call details');
    t_ok(strpos($o, "is asked to pick another person") !== false, 'if the person is no longer free, Agree stands and Ahmedabad is asked to pick another person');
    [$c3, $e3] = dc_add_engineer($job(), [$d], $NoSite, true, 'x', 0, '', true);
    t_ok($e3 !== '', '… and even then a "never sent to site" person is never added');
    $v = $src('views/ops/_dep_changes.php');
    t_ok(strpos($v, "<?php if (\$dcX && (!\$dcCross || !\$dcC)): ?>") !== false, 'the Ask form has the "Who" picker for the executing office; the contracting office never picks');

    // ---- 2 · Business unit filter -------------------------------------------------------------------
    $as($uA);
    $opts = reg_sbu_options();
    t_ok(count($opts) >= 1, 'the units this person may see are offered');
    $_GET = ['sbu' => 'IND']; $rf = call_reg_filters();
    t_ok($rf['sbu'] === 'IND' && in_array(['c.sbu = ?', ['IND']], $rf['sql'], true), 'Call register: Business unit = Industrial becomes a condition');
    t_ok(in_array($opts['IND'] ?? 'IND', call_reg_seeing($rf)['filters'], true), '"You are seeing" names the unit');
    $_GET = ['sbu' => 'NOPE']; t_eq(call_reg_filters()['sbu'], '', 'a unit the person may not see is ignored');
    $_GET = [];
    t_ok(strpos($src('views/ops/calls.php'), "count(\$regF['sbus'] ?? []) > 1") !== false && strpos($src('views/ops/jobs.php'), "count(\$sbuOpts ?? []) > 1") !== false,
         'both registers show the drop-down only to people who see more than one unit');
    t_ok(strpos($src('lib/ops.php'), "if (\$fSbu !== '') { \$where .= \" AND j.sbu=?\"; \$args[] = \$fSbu; }") !== false, 'Inspection assignment register filters on the unit');

    // ---- 3 · call number beside job number ----------------------------------------------------------
    t_ok(strpos($src('views/ops/jobs.php'), "<?= e(Tl('call')) ?> <?= e(\$j['call_code']) ?></a>") !== false, 'the assignment register shows each job\'s call number (a link to the call)');
    t_ok(strpos($src('views/ops/job_detail.php'), '$jCallCode') !== false, 'the job page names its call under the job number');
    t_ok(strpos($src('lib/ops.php'), "[TH('job'), T('call'), T('client')") !== false, 'the download carries the call number too');

    // ---- 4 · Availability ---------------------------------------------------------------------------
    $av = $src('views/ops/availability.php');
    t_ok(strpos($av, 'id="rcRange"') === false && strpos($av, "'<form method=\"post\" action=\"/availability\" class=\"av-sev rc-f\" id=\"av-sev-' . \$id") !== false,
         '"Several days" opens a From … To … box under that person; the bottom box is gone');
    t_ok(strpos($av, "(\$full && !\$dis ? ' hidden' : '')") !== false, 'where the day can be set, the drop-down is the status (the label is not shown twice)');
    t_ok(strpos($src('lib/workforce.php'), "'#av-row-' . (int)(\$_POST['inspector_id'] ?? 0)") !== false, 'after saving you are back on that person');
    t_ok(strpos($src('../docs/03-object-lifecycles.md'), 'extra engineer, Business unit filter, call vs job number, Availability') !== false
         && strpos($src('../docs/02-permission-matrix.md'), 'the executing office always') !== false, 'Docs and code agree');
} finally {
    $_SESSION = $prev; $_GET = []; if (function_exists('current_user')) current_user(true); if (function_exists('ua')) ua(true);
    foreach ($ids['job'] as $i) { $pdo->prepare("DELETE FROM job_visits WHERE job_id=?")->execute([$i]); $pdo->prepare("DELETE FROM dep_status_events WHERE job_id=?")->execute([$i]); $pdo->prepare("DELETE FROM dep_changes WHERE job_id=?")->execute([$i]); $pdo->prepare("DELETE FROM jobs WHERE id=?")->execute([$i]); }
    foreach ($ids['call'] as $i) $pdo->prepare("DELETE FROM calls WHERE id=?")->execute([$i]);
    foreach ($ids['ins'] as $i) $pdo->prepare("DELETE FROM inspectors WHERE id=?")->execute([$i]);
    foreach ($ids['usr'] as $i) $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$i]);
    foreach ($ids['off'] as $i) $pdo->prepare("DELETE FROM offices WHERE id=?")->execute([$i]);
}
