<?php
// ============================================================================
//  Combined visit — owner, 5 Dec 2026: "There is no option to combine the two inspection
//  calls either of same or different client / customer at the same manufacturer or vendor."
//  Picture GXXN7DgCYksihzxAhSJWHv; D1 each client billed as sold · D2 the coordinator
//  picks the call that carries the travel · D3 a report per call · Q1–Q3 Ok · Q4 settled
//  6 Dec ("advance claim on the inspection call cannot be done").
// ============================================================================
t_section('Combined visit — several calls at one vendor: tick, link, one punch, the journey claimed once');
$root = dirname(__DIR__);
$src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$pdo = db(); $tag = 'cv' . getmypid(); $prevSess = $_SESSION ?? [];
$ids = ['usr' => [], 'off' => [], 'call' => [], 'job' => [], 'ins' => [], 'bp' => []];
if (function_exists('sched_migrate')) sched_migrate();
visit_migrate(); if (function_exists('trust_migrate')) trust_migrate();
$today = date('Y-m-d');
//  Planning days must be working days (today may be a Sunday): next Wednesday, the Thursday after it, and a week later.
$d1 = date('Y-m-d', strtotime('next wednesday')); $tom = date('Y-m-d', strtotime($d1 . ' +1 day')); $far = date('Y-m-d', strtotime($d1 . ' +7 day'));
try {
    $mkO = function ($c) use ($pdo, &$ids, $tag) { $pdo->prepare("INSERT INTO offices (code, name, city) VALUES (?,?,?)")->execute([$c . substr($tag, -3), "$c $tag", $c]); return $ids['off'][] = (int) $pdo->lastInsertId(); };
    $OA = $mkO('VA'); $OB = $mkO('VB');
    $mkU = function ($n, $role, $off) use ($pdo, &$ids) { $pdo->prepare("INSERT INTO users (username, first_name, role, is_active, home_office_id) VALUES (?,?,?,1,?)")->execute([$n, $n, $role, $off]); return $ids['usr'][] = (int) $pdo->lastInsertId(); };
    $uM = $mkU("cvM_$tag", 'MASTER_ADMIN', $OA); $uA = $mkU("cvA_$tag", 'COORDINATOR', $OA); $uB = $mkU("cvB_$tag", 'COORDINATOR', $OB);
    $as = function ($uid) { $_SESSION['uid'] = $uid; current_user(true); ua(true); if (function_exists('scope_offices')) { try { scope_offices(true); } catch (Throwable $e) {} } };
    $mkP = function ($n) use ($pdo, &$ids) { $pdo->prepare("INSERT INTO business_partners (legal_name, display_name) VALUES (?,?)")->execute([$n, $n]); return $ids['bp'][] = (int) $pdo->lastInsertId(); };
    $Vend = $mkP("Rudra $tag"); $Vend2 = $mkP("Other $tag"); $Kesar = $mkP("Kesar $tag"); $Narm = $mkP("Narmada $tag");
    $mkI = function ($n) use ($pdo, &$ids, $OA) { $pdo->prepare("INSERT INTO inspectors (name, emp_code, status, home_office_id, staff_kind, team_role) VALUES (?,?,?,?,?,?)")->execute([$n, 'V' . count($ids['ins']), 'ACTIVE', $OA, 'ASSET', 'FIELD']); return $ids['ins'][] = (int) $pdo->lastInsertId(); };
    $Ravi = $mkI("Ravi $tag"); $Sunil = $mkI("Sunil $tag");
    $mkC = function ($client, $vendor, $date, $site = 0) use ($pdo, &$ids, $tag, $OA) {
        $pdo->prepare("INSERT INTO calls (call_code, client_id, vendor_id, site_address_id, ibo_office_id, contracting_office_id, executing_office_id, status, engagement_type, inspection_required_date, created_at, billable_rate, billable_value) VALUES (?,?,?,?,?,?,?,'OPEN','SINGLE',?,?,8000,8000)")
            ->execute(['CV' . count($ids['call']) . "-$tag", $client, $vendor, $site ?: null, $OA, $OA, $OA, $date, date('c')]);
        return $ids['call'][] = (int) $pdo->lastInsertId(); };
    $mkJ = function ($call, $who, $date, $hours = 3) use ($pdo, &$ids, $tag, $OA) {
        $pdo->prepare("INSERT INTO jobs (job_code, call_id, executing_office_id, contracting_office_id, inspector_id, engagement_type, scheduled_date, inspection_start_date, inspection_end_date, inspection_dates, day_hours, closed_flag, stage, created_at)
                       VALUES (?,?,?,?,?,'SINGLE',?,?,?,?,?,0,'ALLOCATED',?)")->execute(['CVJ' . count($ids['job']) . "-$tag", $call, $OA, $OA, $who, $date, $date, $date, $date, $hours, date('c')]);
        $id = $ids['job'][] = (int) $pdo->lastInsertId(); if (function_exists('job_visits_sync')) job_visits_sync($id, (int) $who); return $id; };
    $jb = fn($id) => ops_one("SELECT * FROM jobs WHERE id=?", [$id]);
    $cl = fn($id) => ops_one("SELECT * FROM calls WHERE id=?", [$id]);
    $as($uM);

    // ---- Q1: which calls are offered on the allocation form ------------------------------------
    $C1 = $mkC($Kesar, $Vend, $d1); $C2 = $mkC($Kesar, $Vend, $d1); $C3 = $mkC($Narm, $Vend, $d1);
    $C4 = $mkC($Kesar, $Vend, $far); $C5 = $mkC($Kesar, $Vend2, $d1); $C6 = $mkC($Narm, $Vend, $d1, 987654);
    $cand = visit_candidates($cl($C1), [$d1]);
    $same = array_map(fn($c) => (int) $c['id'], $cand['same']); $other = array_map(fn($c) => (int) $c['id'], $cand['other']);
    t_ok(in_array($C2, $same, true) && in_array($C3, $same, true), 'Q1 · calls at the same vendor on the same day are offered — the same client AND another client');
    t_ok(in_array($C4, $other, true) && !in_array($C4, $same, true), 'Q1 · a call on another day is shown, not tickable');
    t_ok(!in_array($C5, array_merge($same, $other), true) && !in_array($C6, array_merge($same, $other), true), 'Q1 · another vendor, or another site of the vendor, is not offered');
    //  a call the allocation form would turn away (worth nothing: no unit rate) is shown with the reason, not tickable
    $pdo->prepare("UPDATE calls SET billable_rate=0, billable_value=0 WHERE id=?")->execute([$C3]);
    $c0 = visit_candidates($cl($C1), [$d1]); $o0 = array_values(array_filter($c0['other'], fn($c) => (int) $c['id'] === $C3));
    t_ok(!in_array($C3, array_map(fn($c) => (int) $c['id'], $c0['same']), true) && $o0 && $o0[0]['_why'] === 'no unit rate yet', 'a call with no unit rate is shown as "no unit rate yet" and cannot be ticked');
    $pdo->prepare("UPDATE calls SET billable_rate=8000, billable_value=8000 WHERE id=?")->execute([$C3]);
    $panel = visit_form_panel($cl($C1), null);
    t_ok(strpos($panel, 'name="visit_calls[]" value="' . $C2 . '"') !== false && strpos($panel, 'another day') !== false && strpos($panel, 'value="' . $C4 . '"') === false, 'the allocation form shows the tick boxes; the other-day call has no tick');

    // ---- the guided allocation: each call through the same form, the engineer already chosen -------
    $J1 = $mkJ($C1, $Ravi, $d1);
    $next = visit_after_allocate($J1, $cl($C1), ['visit_calls' => [$C2, $C3, $C4, $C5]]);
    t_eq($next, '/job-new?call=' . $C2 . '&inspector=' . $Ravi . '&visit=1', 'after saving the first call the next ticked call opens with the engineer chosen (a call that was not offered is dropped)');
    $_GET['visit'] = 1; $ban = visit_form_panel($cl($C2), null); unset($_GET['visit']);
    t_ok(strpos($ban, 'name="visit_step" value="1"') !== false && strpos($ban, '2 of 3') !== false, '… its form says "call 2 of 3" and carries the step');
    $J2 = $mkJ($C2, $Ravi, $d1, 2);
    $next = visit_after_allocate($J2, $cl($C2), ['visit_step' => 1]);
    t_ok(strpos($next, '/job-new?call=' . $C3) === 0, '… then the third call');
    $J3 = $mkJ($C3, $Ravi, $d1);
    $next = visit_after_allocate($J3, $cl($C3), ['visit_step' => 1]);
    t_eq($next, '/job?id=' . $J1 . '#visit', '… and after the last one, back to the first deputation\'s visit box');
    $v = visit_info($jb($J1));
    t_ok($v && count($v['jobs']) === 3 && preg_match('/^V-\d{4}$/', $v['code']) === 1, 'one visit, three deputations, numbered V-0001 style');
    t_ok((int) $v['travel']['id'] === $J1 && !$v['needs_pick'], 'D2 · the travel starts on the first call');
    t_eq([(int) $jb($J1)['call_id'], (int) $jb($J2)['call_id'], (int) $jb($J3)['call_id']], [$C1, $C2, $C3], 'D1 / D3 · every call keeps its OWN deputation (its own report, invoice and client)');
    t_ok(isset(visit_call_map()[$C3]) && visit_call_map()[$C3]['n'] === 3, 'the Call register knows each call\'s visit and its size');

    // ---- D2: the coordinator picks the travel call; the journey is claimed once ---------------------
    t_eq(visit_travel_block($jb($J1)), '', 'the travel call may carry the journey');
    t_ok(strpos(visit_travel_block($jb($J2)), 'claimed once, on CVJ0-' . $tag) !== false, 'another call of the visit is told where the journey is claimed');
    t_eq(visit_set_travel($v['code'], $J3), '', 'the coordinator moves the travel to the other client\'s call');
    t_ok((int) visit_info($jb($J1))['travel']['id'] === $J3 && visit_travel_block($jb($J1)) !== '' && visit_travel_block($jb($J3)) === '', '… and only that call carries it now');

    // ---- Q4: the travel call is cancelled / taken out ---------------------------------------------
    tosrm_migrate_b();
    t_ok(tosrm_assign_cancel($J3, 'Client cancelled', 'CLIENT'), 'the call carrying the travel is cancelled');
    $v = visit_info($jb($J1));
    t_ok($v['needs_pick'] && $v['travel'] === null && count($v['live']) === 2, 'Q3 / Q4 · the other two calls stay on the visit; with several left the coordinator is asked to pick');
    t_ok(in_array($v['code'], array_column(visit_travel_to_pick(), 'code'), true), '… it is in "Your pending tasks"');
    t_ok(strpos(visit_travel_block($jb($J2)), 'has not picked') !== false, '… and until then no call takes a travel claim');
    t_eq(visit_set_travel($v['code'], $J2), '', 'the coordinator picks');
    t_eq(visit_unlink($J2), '', 'the travel call is taken out of the visit');
    $v1 = visit_info($jb($J1));
    t_ok($v1 === null && trim((string) $jb($J1)['visit_code']) !== '' && (int) $jb($J1)['visit_travel'] === 1, 'Q4 · one live call left: the travel moves to it by itself');

    // ---- linking calls that were allocated apart; the rules of a visit -----------------------------
    $C7 = $mkC($Kesar, $Vend, $tom); $C8 = $mkC($Narm, $Vend, $tom); $C9 = $mkC($Narm, $Vend, $tom); $C10 = $mkC($Narm, $Vend2, $tom); $C11 = $mkC($Narm, $Vend, $far);
    $J7 = $mkJ($C7, $Ravi, $tom); $J8 = $mkJ($C8, $Ravi, $tom); $J9 = $mkJ($C9, $Sunil, $tom); $J10 = $mkJ($C10, $Ravi, $tom); $J11 = $mkJ($C11, $Ravi, $far);
    t_eq(array_map(fn($r) => (int) $r['id'], visit_link_candidates($jb($J7))), [$J8], '"Link as one visit" offers only the same engineer, vendor site and day');
    t_ok(strpos(visit_link([$J7, $J9])[1], 'ONE') !== false, 'another engineer: refused');
    t_ok(strpos(visit_link([$J7, $J10])[1], 'SAME') !== false, 'another vendor: refused');
    t_ok(strpos(visit_link([$J7, $J11])[1], 'no day in common') !== false, 'no common day: refused');
    [$code2, $err] = visit_link([$J7, $J8]);
    t_ok($err === '' && $code2 !== '' && (int) $jb($J7)['visit_travel'] === 1, 'two calls allocated apart are linked; the first carries the travel');
    $as($uB);
    t_ok(strpos(visit_link([$J7, $J8])[1], 'outside your office') !== false && visit_set_travel($code2, $J8) !== '', 'a coordinator of another office cannot change the visit');
    $as($uA);
    t_eq(visit_set_travel($code2, $J8), '', 'the executing office\'s coordinator can (the same people who allocate — no new permission)');
    $as($uM);
    t_eq(visit_unlink($J8), '', 'one of two taken out');
    t_ok(trim((string) $jb($J7)['visit_code']) === '' && (int) $jb($J7)['visit_travel'] === 0, 'a visit left with one call is no longer a visit');

    // ---- Q2: one arrival and departure for the whole visit ---------------------------------------
    $C12 = $mkC($Kesar, $Vend, $today); $C13 = $mkC($Narm, $Vend, $today); $C14 = $mkC($Narm, $Vend, $today);
    $J12 = $mkJ($C12, $Sunil, $today); $J13 = $mkJ($C13, $Sunil, $today); $J14 = $mkJ($C14, $Sunil, $today);
    [$code3, $err] = visit_link([$J12, $J13, $J14]);
    $punch = function ($job, $kind) use ($pdo, $Sunil) { $pdo->prepare("INSERT INTO site_visits (job_id, inspector_id, kind, lat, lon, accuracy, at, flags, note, by_user, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)")
        ->execute([$job, $Sunil, $kind, 23.02, 72.57, 12, date('c'), '', '', 'test', date('c')]); };
    $punch($J12, 'ENTRY');
    t_eq(visit_punch_fanout($J12, $Sunil, 'ENTRY'), 2, 'Q2 · one arrival is recorded on the other two calls of the visit');
    t_ok(punch_state($J13, $Sunil)['in'] !== null && punch_state($J14, $Sunil)['in'] !== null && strpos((string) punch_state($J13, $Sunil)['in']['flags'], 'VISIT') !== false, '… each call shows "on site", marked as the visit\'s punch');
    t_eq(visit_punch_fanout($J12, $Sunil, 'ENTRY'), 0, '… and never twice');
    $punch($J13, 'EXIT');
    t_eq(visit_punch_fanout($J13, $Sunil, 'EXIT'), 2, 'the departure too, from whichever call it is tapped on');
    t_eq(punch_state($J12, $Sunil)['status'], 'DONE', '… the first call\'s day is complete');
    $J15 = $mkJ($mkC($Narm, $Vend, $today), $Sunil, $today);
    $punch($J15, 'ENTRY');
    t_eq(visit_punch_fanout($J15, $Sunil, 'ENTRY'), 0, 'a deputation that is on no visit punches only for itself');

    // ---- afterwards: an engineer or a date changes — the call leaves the visit by itself ------------
    $Anil = $mkI("Anil $tag"); $dx = date('Y-m-d', strtotime($d1 . ' +14 day')); $dy = date('Y-m-d', strtotime($d1 . ' +15 day')); $dz = date('Y-m-d', strtotime($d1 . ' +16 day'));
    $JA = $mkJ($mkC($Kesar, $Vend, $dx), $Anil, $dx); $JB = $mkJ($mkC($Narm, $Vend, $dx), $Anil, $dx); $JC = $mkJ($mkC($Narm, $Vend, $dx), $Anil, $dx);
    [$code4, $err] = visit_link([$JA, $JB, $JC]);
    $pdo->prepare("UPDATE jobs SET inspector_id=? WHERE id=?")->execute([$Sunil, $JC]);                      // Change engineer on one call
    $v4 = visit_info($jb($JA));
    t_ok($err === '' && $v4 && count($v4['live']) === 2 && trim((string) $jb($JC)['visit_code']) === '', 'a call whose engineer was changed leaves the visit by itself; the other two stay');
    t_ok(visit_info($jb($JC)) === null && visit_travel_block($jb($JC), $dx) === '', '… and it claims its own journey again');
    $pdo->prepare("UPDATE jobs SET scheduled_date=?, inspection_start_date=?, inspection_end_date=?, inspection_dates=? WHERE id=?")->execute([$dz, $dz, $dz, $dz, $JB]);   // Change dates on another
    t_ok(visit_info($jb($JA)) === null && trim((string) $jb($JA)['visit_code']) === '' && trim((string) $jb($JB)['visit_code']) === '', 'a call moved to a day the visit does not share leaves it; one call left is no longer a visit');

    // ---- the journey, day by day (a visit of several days) ----------------------------------------
    $setDays = function ($job, array $days) use ($pdo) { $pdo->prepare("UPDATE jobs SET scheduled_date=?, inspection_start_date=?, inspection_end_date=?, inspection_dates=? WHERE id=?")->execute([$days[0], $days[0], end($days), implode(',', $days), $job]); };
    $JD = $mkJ($mkC($Kesar, $Vend, $dx), $Anil, $dx); $JE = $mkJ($mkC($Narm, $Vend, $dy), $Anil, $dy); $JF = $mkJ($mkC($Narm, $Vend, $dy), $Anil, $dy);
    $setDays($JD, [$dx, $dy]); $setDays($JE, [$dy, $dz]); $setDays($JF, [$dy, $dz]);
    [$code5, $err] = visit_link([$JD, $JE, $JF], $JD);
    t_ok($err === '' && (int) $jb($JD)['visit_travel'] === 1, 'a visit of several days: the first call carries the travel');
    t_ok(visit_travel_block($jb($JE), $dy) !== '' && strpos(visit_travel_block($jb($JE), $dy), (string) $jb($JD)['job_code']) !== false, 'on a day the travel call is worked, the journey is claimed on it');
    t_eq(visit_travel_block($jb($JD), $dx), '', '… and on the travel call itself it is accepted');
    t_eq(visit_travel_block($jb($JE), $dz), '', 'on a day the travel call is NOT worked, the first call worked that day carries that day\'s journey');
    t_ok(strpos(visit_travel_block($jb($JF), $dz), (string) $jb($JE)['job_code']) !== false, '… and the other call of that day is told so — still once a day');
    //  a reliever for ONE day of one call (Change engineer for some days) made his own journey that day
    $pdo->prepare("DELETE FROM job_visits WHERE job_id=? AND substr(visit_date,1,10)=?")->execute([$JF, $dz]);
    $pdo->prepare("INSERT INTO job_visits (job_id, visit_date, inspector_id, status) VALUES (?,?,?,'PLANNED')")->execute([$JF, $dz, $Sunil]);
    t_ok(visit_travel_block($jb($JF), $dz, $Sunil) === '' && visit_travel_block($jb($JE), $dz, $Anil) === '', 'a reliever who came for one call on one day claims his own journey; the visit\'s engineer claims his');
    $setDays($JF, [$dy]); $setDays($JE, [$dy, $dz]);
    t_eq(visit_travel_block($jb($JE), $dz), '', 'a call that is the only one of the visit on a day claims its own journey');

    // ---- the hours of a visit day count once; an accepted missed punch counts for the whole visit --
    t_eq(timesheet_covered_minutes([['2026-12-01T10:00:00', '2026-12-01T16:00:00'], ['2026-12-01T10:00:00', '2026-12-01T16:00:00'], ['2026-12-01T10:00:00', '2026-12-01T16:00:00']]), 360,
         'three calls of one visit, 10:00 – 16:00 each: 6 hours on site, not 18');
    t_eq(timesheet_covered_minutes([['2026-12-01T09:00:00', '2026-12-01T11:00:00'], ['2026-12-01T13:00:00', '2026-12-01T15:30:00']]), 270, 'two separate calls at different hours still add up (2 h + 2 h 30)');
    $Mina = $mkI("Mina $tag"); $yd = date('Y-m-d', strtotime('-1 day'));
    $JM1 = $mkJ($mkC($Kesar, $Vend, $yd), $Mina, $yd); $JM2 = $mkJ($mkC($Narm, $Vend, $yd), $Mina, $yd);
    [$codeM, $err] = visit_link([$JM1, $JM2]);
    $pdo->prepare("INSERT INTO site_visits (job_id, inspector_id, kind, at, flags, note, by_user, created_at) VALUES (?,?,?,?,?,?,?,?)")
        ->execute([$JM1, $Mina, 'ENTRY', $yd . 'T10:00:00+05:30', '', '', 'test', date('c')]);
    t_eq(visit_punch_fanout($JM1, $Mina, 'ENTRY'), 1, 'yesterday\'s arrival on one call is copied to the other call of the visit');
    mp_migrate();
    [$reqId, $why] = mp_ask($jb($JM2), $Mina, $yd, 'EXIT', '16:00', 'Phone battery died on site');
    t_ok($reqId > 0 && $why === '', 'the engineer asks for the forgotten departure on the SECOND call (' . $why . ')');
    t_eq(mp_decide($reqId, true), '', 'a manager accepts it');
    $outA = punch_state($JM1, $Mina, $yd)['out'];
    t_ok($outA !== null && strpos((string) $outA['flags'], 'LATE_ENTRY') !== false && strpos((string) $outA['flags'], 'VISIT') !== false,
         '… and the departure is on the FIRST call too, marked "entered later" and "one punch" — neither call is left "departure missing"');
    t_eq(timesheet_build($Mina, $yd, $yd)['total_minutes'], 360, 'the timesheet shows that visit day as 6 hours, not 12');
    t_ok(!in_array('overlap', array_column(attend_anomalies($Mina, $yd, $yd), 'type'), true), 'the calls of one visit are not flagged as "jobs on the same day" overlapping');

    // ---- the screens and the wiring ---------------------------------------------------------------
    $box = visit_box($jb($J12), 'job');
    t_ok(strpos($box, 'Combined visit ' . $code3) !== false && strpos($box, 'Travel is claimed here') !== false && strpos($box, 'Claim travel here') !== false && strpos($box, 'Take out') !== false,
         'the visit box lists the calls with the travel call, "Claim travel here" and "Take out"');
    t_ok(strpos(visit_pill($jb($J12)), 'one punch') !== false, 'the engineer\'s card says "V-… · 3 calls · one punch"');
    t_ok(strpos($src('lib/ops.php'), 'visit_after_allocate((int)$jobId, $call, $_POST)') !== false && strpos($src('lib/trust.php'), 'visit_punch_fanout(') !== false
      && strpos($src('lib/expenses.php'), 'visit_travel_block($job, $date, (int) $insId)') !== false && strpos($src('lib/tosrm.php'), 'visit_tidy(') !== false, 'allocation, the punch, the expense day and Cancel all call the visit');
    t_ok(strpos($src('views/ops/job_form.php'), 'visit_form_panel($call, $job)') !== false && strpos($src('views/ops/job_detail.php'), "visit_box(\$job, 'job')") !== false
      && strpos($src('views/ops/calls.php'), 'visit_call_map()') !== false && strpos($src('views/ops/my_jobs.php'), 'visit_pill($j)') !== false, 'the form, the deputation, the register and the engineer\'s cards show it');
    t_ok(strpos($src('lib/ops.php'), "case \$route === 'visit':") !== false && strpos($src('lib/visit.php'), "ops_require(visit_who_may(\$job)") !== false, 'the visit actions are for the people who allocate that deputation');
    t_ok(strpos($src('views/ops/coord_home.php'), 'visit_travel_to_pick()') !== false && strpos($src('lib/ops.php'), 'visit_travel_to_pick()') !== false, 'the pick-the-travel reminder is on the coordinator Home and in "Your pending tasks"');
    t_ok(strpos($src('views/ops/job_detail.php'), "\$x !== 'VISIT'") !== false && strpos($src('views/ops/job_detail.php'), 'one punch</span>') !== false, 'a punch copied from another call of the visit is labelled, not shown as a warning');
    t_ok(strpos($src('lib/trust.php'), '$pbVisits') !== false && strpos($src('views/ops/_insp_home.php'), '$visitOf') !== false, 'the phone punch bar and My Schedule name the combined visit ("punch in and out once")');
    $doc = $src('../docs/02-permission-matrix.md') . $src('../docs/03-object-lifecycles.md') . $src('../docs/04-flows/coordinator.md');
    t_ok(strpos($doc, 'Combined visit') !== false && strpos($doc, 'visit_code') !== false && strpos($doc, 'claimed once') !== false, 'Docs and code agree');
} finally {
    unset($_SESSION['visit_queue']);
    foreach ($ids['job'] as $i) { foreach (['site_visits', 'job_visits', 'assignment_events', 'punch_requests'] as $t) { try { $pdo->prepare("DELETE FROM $t WHERE job_id=?")->execute([$i]); } catch (Throwable $e) {} } $pdo->prepare("DELETE FROM jobs WHERE id=?")->execute([$i]); }
    foreach ($ids['call'] as $i) $pdo->prepare("DELETE FROM calls WHERE id=?")->execute([$i]);
    foreach ($ids['ins'] as $i) $pdo->prepare("DELETE FROM inspectors WHERE id=?")->execute([$i]);
    foreach ($ids['bp'] as $i) $pdo->prepare("DELETE FROM business_partners WHERE id=?")->execute([$i]);
    foreach ($ids['usr'] as $i) $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$i]);
    foreach ($ids['off'] as $i) $pdo->prepare("DELETE FROM offices WHERE id=?")->execute([$i]);
    $_SESSION = $prevSess; if (function_exists('current_user')) current_user(true); if (function_exists('ua')) ua(true);
}
