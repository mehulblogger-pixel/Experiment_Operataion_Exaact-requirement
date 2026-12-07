<?php
// ============================================================================
//  Owner, 7 Dec 2026 — (1) Recruitment shows no operations jobs; (2) Operations → Projects lists
//  only long-term deputations (Resident / site posting), with filters; (3) a person leaving a
//  deputation: a reliever stays in Operations, a replacement reaches Recruitment only after the
//  deputation's coordinator or the raiser's reporting manager approves — and nobody else.
// ============================================================================
t_section('Owner 7 Dec — Projects tab, person leaving, Recruitment without operations jobs');
$root = dirname(__DIR__); $src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$pdo = db(); $tag = 'dr' . getmypid(); $prev = $_SESSION ?? [];
$ids = ['off' => [], 'usr' => [], 'ins' => [], 'call' => [], 'job' => [], 'bp' => []];
pdso_migrate(); dep_relief_migrate(); if (function_exists('hreq_migrate')) hreq_migrate();
try {
    $pdo->prepare("INSERT INTO offices (code, name, city) VALUES (?,?,?)")->execute(['DR' . substr($tag, -3), "DR Office $tag", 'DR']);
    $OFF = $ids['off'][] = (int) $pdo->lastInsertId();
    $mkU = function ($n, $role, $perms = '', $reportsTo = null) use ($pdo, &$ids, $OFF) {
        $pdo->prepare("INSERT INTO users (username, first_name, last_name, email, role, is_active, permissions, home_office_id, reports_to_id) VALUES (?,?,?,?,?,1,?,?,?)")
            ->execute([$n, 'DR', $n, "$n@example.test", $role, $perms, $OFF, $reportsTo]);
        return $ids['usr'][] = (int) $pdo->lastInsertId();
    };
    $as = function ($uid) { $_SESSION['uid'] = $uid; current_user(true); ua(true); if (function_exists('scope_offices')) { try { scope_offices(true); } catch (Throwable $e) {} } };
    $mgr   = $mkU("drMgr_$tag", 'OPERATION_MANAGER');
    $coord = $mkU("drCoord_$tag", 'ASST_MANAGER', '', $mgr);   // holds Edit jobs, no recruitment tick
    $dcoord = $mkU("drDepCoord_$tag", 'COORDINATOR');          // named on the call: manages the deputation
    $other = $mkU("drOther_$tag", 'OPERATION_MANAGER');       // a manager with no link to this deputation
    $fin   = $mkU("drMkt_$tag", 'MARKETING_EXECUTIVE');      // no calls / jobs tick
    $mkI = function ($n) use ($pdo, &$ids, $OFF) { $pdo->prepare("INSERT INTO inspectors (name, emp_code, status, home_office_id, team_role, designation) VALUES (?,?,'ACTIVE',?,'FIELD','QC Engineer')")->execute([$n, 'D' . count($ids['ins']) . getmypid(), $OFF]); return $ids['ins'][] = (int) $pdo->lastInsertId(); };
    $ravi = $mkI("Ravi $tag"); $amit = $mkI("Amit $tag"); $kiran = $mkI("Kiran $tag");
    $pdo->prepare("INSERT INTO business_partners (legal_name, display_name, is_client, home_branch_id) VALUES (?,?,1,?)")->execute(["Reliance DR $tag", "Reliance DR $tag", $OFF]);
    $CL = $ids['bp'][] = (int) $pdo->lastInsertId();
    $mkCall = function ($code, $type, $coordId = null) use ($pdo, &$ids, $OFF, $CL) {
        $pdo->prepare("INSERT INTO calls (call_code, client_id, ibo_office_id, contracting_office_id, executing_office_id, status, inspection_type, coordinator_id, created_at) VALUES (?,?,?,?,?,'ALLOCATED',?,?,?)")
            ->execute([$code, $CL, $OFF, $OFF, $OFF, $type, $coordId, date('c')]);
        return $ids['call'][] = (int) $pdo->lastInsertId();
    };
    $mkJob = function ($code, $call, $insp, $from, $to, $type = 'INSPECTION', $dep = '') use ($pdo, &$ids, $OFF) {
        $pdo->prepare("INSERT INTO jobs (job_code, call_id, executing_office_id, contracting_office_id, inspector_id, job_type, scheduled_date, inspection_start_date, inspection_end_date, closed_flag, stage, dep_status, dep_site, created_at) VALUES (?,?,?,?,?,?,?,?,?,0,'ALLOCATED',?,?,?)")
            ->execute([$code, $call, $OFF, $OFF, $insp, $type, $from, $from, $to, $dep, 'Dahej plant', date('c')]);
        return $ids['job'][] = (int) $pdo->lastInsertId();
    };
    $d = fn($n) => date('Y-m-d', strtotime(($n >= 0 ? '+' : '') . $n . ' days'));
    // A 6-month posting ending in 12 days; a man-day inspection ending in 3 days that somebody suspended.
    $depCall = $mkCall("DRC-$tag", 'DEPUTATION', $dcoord);
    $DEP = $mkJob("DRJ-$tag", $depCall, $ravi, $d(-170), $d(12), 'DEPUTATION', 'ACTIVE');
    $insCall = $mkCall("DRI-$tag", 'INSPECTION');
    $INS = $mkJob("DRM-$tag", $insCall, $amit, $d(0), $d(3), 'INSPECTION', 'SUSPENDED');
    $OLD = $mkJob("DRO-$tag", $mkCall("DRD-$tag", 'DEPUTATION', $dcoord), $kiran, $d(-200), $d(-4), 'DEPUTATION', 'ACTIVE');   // end date passed, still open

    // 1 — Recruitment carries no operations jobs.
    $as($mgr);
    $rd = recruit_data();
    t_ok(!isset($rd['t_expiring']) && !isset($rd['r_urgent']) && !isset($rd['o_freeing']) && !isset($rd['o_extensions']) && !isset($rd['expiring']),
         'Recruitment has no "deployments ending / freeing up / up for extension" lists any more');
    t_ok(strpos($src('views/ops/_recruit_triage.php'), "/job?id=") === false && strpos($src('views/ops/recruitment_home.php'), "/job?id=") === false,
         'neither Recruitment page links to an inspection job');

    // 2 — the Projects list: only Resident / site postings.
    $codes = fn($rows) => array_column($rows, 'job_code');
    $all = pdso_deputations(['open' => 1, 'q' => $tag]);
    t_ok(in_array("DRJ-$tag", $codes($all), true) && in_array("DRO-$tag", $codes($all), true), 'the long-term deputations are listed');
    t_ok(!in_array("DRM-$tag", $codes($all), true), 'a man-day inspection is not listed, even after somebody pressed Suspend on it');
    $end = pdso_deputations(['ending' => 15, 'q' => $tag]);
    t_ok($codes($end) === ["DRJ-$tag"], '"Ending within 15 days" shows the posting ending in 12 days only');
    t_ok($codes(pdso_deputations(['ending' => 7, 'q' => $tag])) === [], '… and not within 7 days');
    t_ok($codes(pdso_deputations(['overdue' => 1, 'q' => $tag])) === ["DRO-$tag"], '"End date passed" shows the open posting whose end date is behind us');
    $row = $end[0];
    t_ok((int) $row['days_left'] === 12 && $row['client_name'] === "Reliance DR $tag" && $row['person_name'] === "Ravi $tag" && $row['dep_site'] === 'Dahej plant',
         'each row carries client, site, person and days left (12)');
    t_ok($codes(pdso_deputations(['inspector_id' => $kiran, 'q' => $tag])) === ["DRO-$tag"] && $codes(pdso_deputations(['client_id' => $CL, 'open' => 1, 'q' => $tag])) !== [],
         'filters by person and by client work');
    t_ok(route_door_ok('/deputations'), 'an Operations manager (jobs ticks) has the Projects door …');
    $as($fin); t_ok(!route_door_ok('/deputations'), '… a Marketing Executive (no calls / jobs tick) has not, so no link either');
    $as($mgr);
    t_ok(in_array('/deputations', area_bar_groups('operations')['Work'], true), 'Projects sits in the Operations bar, under Work');

    // 3a — a reliever from our own team: stays in Operations.
    $as($coord);
    t_ok(can('mod.jobs.edit') && !can('mod.hiring.edit'), 'the Assistant Manager holds Edit jobs and no recruitment tick');
    t_ok(!dep_relief_raise($INS, ['leaving_inspector_id' => $amit, 'last_day' => $d(2), 'reason' => 'RESIGNED', 'mode' => 'RELIEVER'])[0], 'a man-day inspection has no "person leaving"');
    foreach ([['leaving_inspector_id' => 0], ['last_day' => 'soon'], ['reason' => 'NOPE'], ['mode' => 'MAYBE']] as $bad)
        t_ok(!dep_relief_raise($OLD, array_merge(['leaving_inspector_id' => $kiran, 'last_day' => $d(5), 'reason' => 'RESIGNED', 'mode' => 'RELIEVER'], $bad))[0], 'refused: ' . json_encode($bad));
    [$ok, $msg, $r1] = dep_relief_raise($OLD, ['leaving_inspector_id' => $kiran, 'last_day' => $d(5), 'reason' => 'CONTRACT_ENDED', 'mode' => 'RELIEVER']);
    t_ok($ok && pdso_status_of($OLD) === 'REPLACEMENT_REQ', 'recorded: the deputation reads "Replacement required"');
    t_ok(!dep_relief_raise($OLD, ['leaving_inspector_id' => $kiran, 'last_day' => $d(5), 'reason' => 'RESIGNED', 'mode' => 'RELIEVER'])[0], 'the same person cannot be recorded twice');
    t_ok(in_array($r1, array_column(dep_relief_open_rows(), 'id'), true), 'it is in Operations → Projects under "Person leaving"');
    t_ok(!dep_relief_cover($r1, $kiran, $d(5))[0], 'the person leaving cannot be their own reliever');
    [$ok] = dep_relief_cover($r1, $amit, $d(5));
    t_ok($ok && dep_relief_get($r1)['status'] === 'COVERED' && pdso_status_of($OLD) === 'ACTIVE', 'covered by Amit: the record closes and the deputation is Active again');
    t_ok((int) $pdo->query("SELECT COUNT(*) FROM dep_site_history WHERE job_id=$OLD AND inspector_id=$amit AND kind='RELIEVER'")->fetchColumn() === 1, 'the site history shows Amit took over');

    // 3b — recruit a new person: Recruitment sees it only after the deputation's manager approves.
    [$ok, $msg, $r2] = dep_relief_raise($DEP, ['leaving_inspector_id' => $ravi, 'last_day' => $d(20), 'reason' => 'RESIGNED', 'mode' => 'RECRUIT', 'note' => 'Serving notice']);
    $rel = dep_relief_get($r2); $hid = (int) $rel['hiring_request_id'];
    $h = $pdo->query("SELECT * FROM hiring_requests WHERE id=$hid")->fetch(PDO::FETCH_ASSOC);
    t_ok($ok && $hid > 0, 'someone with no recruitment tick raised the replacement from the deputation');
    t_ok($h && $h['request_type'] === 'REPLACEMENT' && (int) $h['replacing_inspector_id'] === $ravi && $h['replacing_last_working_day'] === $d(20) && $h['project_ref'] === "DRJ-$tag",
         'the hiring request is a Replacement, filled from the deputation (who, last day, deputation number)');
    t_ok($h['status'] === 'SUBMITTED' && (!function_exists('appr_open') || !appr_open('HIRING_REQUEST', $hid)), 'it waits for the deputation\'s manager — the general hiring chain is not started');
    t_ok(!in_array($r2, array_column(dep_relief_for_recruitment(50), 'id'), true), 'Recruitment does not see it yet');
    t_ok(!hreq_deputation_write(), 'the one-call write permission is off again afterwards');
    $who = dep_relief_deciders($rel);
    t_ok(isset($who[$dcoord]) && isset($who[$mgr]) && !isset($who[$coord]) && count($who) === 2, 'who may decide: the coordinator named on the call and the raiser\'s reporting manager — not the raiser');
    t_ok(!dep_relief_decide($r2, true)[0], 'the raiser cannot approve their own request');
    $as($other); t_ok(!dep_relief_decide($r2, true)[0] && !dep_relief_waiting_on_me(), 'another manager can neither approve it nor sees it waiting');
    $as($mgr);
    t_ok(in_array($r2, array_column(dep_relief_waiting_on_me(), 'id'), true), 'the raiser\'s manager sees it in Approvals');
    t_ok(!hreq_decide($hid, true)[0], 'it cannot be decided from the hiring request page around the deputation\'s manager');
    t_ok(!dep_relief_decide($r2, false, '')[0], 'refusing needs a reason');
    $as($dcoord);
    t_ok(in_array($r2, array_column(dep_relief_waiting_on_me(), 'id'), true), 'the deputation\'s coordinator sees it in Approvals too');
    [$ok] = dep_relief_decide($r2, true, 'Go ahead');
    t_ok($ok && $pdo->query("SELECT status FROM hiring_requests WHERE id=$hid")->fetchColumn() === 'APPROVED', 'one OK is enough: approved');
    $as($mgr);
    t_ok(!dep_relief_waiting_on_me() || !in_array($r2, array_column(dep_relief_waiting_on_me(), 'id'), true), '… and it leaves the other approver\'s inbox');
    $forRec = dep_relief_for_recruitment(50);
    t_ok(in_array($r2, array_column($forRec, 'id'), true), 'now Recruitment sees it: "Deputation replacements — approved, to recruit"');
    t_ok(in_array($r2, array_column(recruit_data()['t_dep_repl'], 'id'), true), 'on the Recruitment page\'s Today list');

    // 3c — not leaving after all: the request is withdrawn.
    $as($coord);
    t_ok(!dep_relief_cancel($r2, '')[0], 'cancelling needs a reason');
    [$ok] = dep_relief_cancel($r2, 'Resignation withdrawn');
    t_ok($ok && $pdo->query("SELECT status FROM hiring_requests WHERE id=$hid")->fetchColumn() === 'CANCELLED' && pdso_status_of($DEP) === 'ACTIVE',
         'cancelled: the replacement request is withdrawn and the deputation is Active again');
    t_ok(!in_array($r2, array_column(dep_relief_for_recruitment(50), 'id'), true), 'and it is gone from Recruitment');

    // Docs and code agree.
    t_ok(strpos($src('../docs/02-permission-matrix.md'), 'dep_relief') !== false && strpos($src('../docs/03-object-lifecycles.md'), 'Person leaving a deputation') !== false,
         'Docs record the Projects tab, the person-leaving record and who decides');
} finally {
    $_SESSION = $prev; if (function_exists('current_user')) current_user(true); if (function_exists('ua')) ua(true);
    foreach ($ids['job'] as $j) {
        $hs = $pdo->query("SELECT hiring_request_id FROM dep_relief WHERE job_id=" . (int) $j)->fetchAll(PDO::FETCH_COLUMN);
        foreach ($hs as $h) if ((int) $h) $pdo->prepare("DELETE FROM hiring_requests WHERE id=?")->execute([(int) $h]);
        foreach (['dep_relief', 'dep_status_events', 'dep_site_history'] as $t) $pdo->prepare("DELETE FROM $t WHERE job_id=?")->execute([$j]);
        $pdo->prepare("DELETE FROM jobs WHERE id=?")->execute([$j]);
    }
    foreach ($ids['call'] as $i) $pdo->prepare("DELETE FROM calls WHERE id=?")->execute([$i]);
    foreach ($ids['bp'] as $i) $pdo->prepare("DELETE FROM business_partners WHERE id=?")->execute([$i]);
    foreach ($ids['ins'] as $i) $pdo->prepare("DELETE FROM inspectors WHERE id=?")->execute([$i]);
    foreach ($ids['usr'] as $i) $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$i]);
    foreach ($ids['off'] as $i) $pdo->prepare("DELETE FROM offices WHERE id=?")->execute([$i]);
}
