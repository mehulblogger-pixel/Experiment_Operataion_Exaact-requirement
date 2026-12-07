<?php
// ============================================================================
//  Owner, 7 Dec 2026 — "if any Manager or person who can be deputed at site is scheduled for
//  inspection then his dashboard does not show anything in left menu like my jobs, assignments,
//  vouchers". Answer: anyone linked to a team record that can be sent to site gets "My site work"
//  in the menu and, when they have work, "Your site work" on Home. Grants nothing.
// ============================================================================
t_section('Owner 7 Dec — a desk person who can be sent to site sees their own site work');
$root = dirname(__DIR__); $src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$pdo = db(); $tag = 'sw' . getmypid(); $prev = $_SESSION ?? []; $ids = ['usr' => [], 'ins' => [], 'job' => []];
try {
    $mkI = function ($n, $role) use ($pdo, &$ids) { $pdo->prepare("INSERT INTO inspectors (name, emp_code, status, staff_kind, team_role) VALUES (?,?,'ACTIVE','ASSET',?)")->execute([$n, 'S' . count($ids['ins']) . getmypid(), $role]); return $ids['ins'][] = (int) $pdo->lastInsertId(); };
    $mkU = function ($n, $role, $ins) use ($pdo, &$ids) { $pdo->prepare("INSERT INTO users (username, first_name, role, is_active, inspector_id) VALUES (?,?,?,1,?)")->execute([$n, $n, $role, $ins]); return $ids['usr'][] = (int) $pdo->lastInsertId(); };
    $as = function ($uid) { $_SESSION['uid'] = $uid; current_user(true); ua(true); };
    $iOm = $mkI("OpsMgr $tag", 'OFFICE'); $iFin = $mkI("Finance $tag", 'NOSITE'); $iFld = $mkI("Field $tag", 'FIELD');
    $om = $mkU("swOM_$tag", 'OPERATION_MANAGER', $iOm); $fin = $mkU("swFIN_$tag", 'FINANCE', $iFin); $ins = $mkU("swINS_$tag", 'INSPECTOR', $iFld);
    $nolink = $mkU("swBM_$tag", 'BRANCH_MANAGER', null);
    $as($om);  t_ok(site_work_person(), 'an Operation Manager linked to a back-office record that can be deputed gets "My site work"');
    $as($fin); t_ok(!site_work_person(), 'Finance linked to a "never sent to site" record does not');
    $as($ins); t_ok(!site_work_person(), 'an Inspector keeps their own field menu (not a second group)');
    $as($nolink); t_ok(!site_work_person(), 'a login with no team record does not');
    //  Home card: only with work from today on
    $as($om); $_SERVER['REQUEST_URI'] = '/';
    t_eq(site_work_card(), '', 'no assignment → no Home card');
    $d = date('Y-m-d', strtotime('+1 day'));
    $pdo->prepare("INSERT INTO jobs (job_code, inspector_id, scheduled_date, inspection_start_date, inspection_end_date, inspection_dates, closed_flag, stage, created_at) VALUES (?,?,?,?,?,?,0,'ALLOCATED',?)")
        ->execute(["SWJ-$tag", $iOm, $d, $d, $d, $d, date('c')]); $ids['job'][] = (int) $pdo->lastInsertId();
    $card = site_work_card();
    //  Owner, 7 Dec 2026 (later the same day): the box is "Your today's work".
    t_ok(strpos($card, 'Your today\'s work') !== false && strpos($card, "SWJ-$tag") !== false && strpos($card, 'href="/my-jobs"') !== false, 'with an assignment tomorrow → "Your site work" lists it, with a link to My ' . Tlp('job'));
    $_SERVER['REQUEST_URI'] = '/calls'; t_eq(site_work_card(), '', '… on Home only, not on every screen');
    $_SERVER['REQUEST_URI'] = '/';
    $t = $src('views/layout_top.php');
    //  Owner, 7 Dec 2026 (later): the group shows only while there is site work ("Today's work"); My vouchers is on every menu.
    t_ok(strpos($t, "site_work_person() && function_exists('site_work_now') && site_work_now()): ?>") !== false && strpos($t, ">Today's work</div>") !== false && strpos($t, 'href="/my-jobs"') !== false && strpos($t, 'href="/vouchers"') !== false,
         'the menu group "My site work": My ' . Tlp('job') . ', My ' . Tlp('voucher') . ' / Expenses (and My ' . Tlp('report') . ' when they may see reports)');
    t_ok(strpos($t, "echo site_work_card();") !== false, 'the Home card sits at the top of the Home page');
    t_ok(strpos($src('../docs/04-flows/coordinator.md') . $src('../docs/02-permission-matrix.md'), 'My site work') !== false, 'Docs record it');
} finally {
    $_SESSION = $prev; $_SERVER['REQUEST_URI'] = '/'; if (function_exists('current_user')) current_user(true); if (function_exists('ua')) ua(true);
    foreach ($ids['job'] as $i) $pdo->prepare("DELETE FROM jobs WHERE id=?")->execute([$i]);
    foreach ($ids['usr'] as $i) $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$i]);
    foreach ($ids['ins'] as $i) $pdo->prepare("DELETE FROM inspectors WHERE id=?")->execute([$i]);
}
