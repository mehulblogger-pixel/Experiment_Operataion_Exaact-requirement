<?php
// ============================================================================
//  Owner, 5 Dec 2026 (test book PH-15, JOB-00013 closed with only an arrival):
//   B — a close a manager approved without a check-in is shown on the deputation and in
//       History; a closed deputation no longer says "needs a departure check-in".
//   C — the engineer on the deputation never approves their own missing check-in, even
//       when that person is also an administrator.
//   F — the check-in time reads "03 Dec 2026, 17:14", not "2026-12-03T17:14".
// ============================================================================
t_section('Missing check-in at close — shown, in History, never self-approved; readable time');
$root = dirname(__DIR__);
$src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$pdo = db(); $tag = 'ao' . getmypid(); $prev = $_SESSION ?? [];
$ids = ['usr' => [], 'ins' => [], 'job' => []];
try {
    $pdo->prepare("INSERT INTO inspectors (name, emp_code, status, staff_kind, team_role) VALUES (?,?,'ACTIVE','ASSET','FIELD')")->execute(["Eng $tag", 'A1']);
    $E = $ids['ins'][] = (int) $pdo->lastInsertId();
    $mkU = function ($n, $role, $insp) use ($pdo, &$ids) { $pdo->prepare("INSERT INTO users (username, first_name, role, is_active, inspector_id) VALUES (?,?,?,1,?)")->execute([$n, $n, $role, $insp]); return $ids['usr'][] = (int) $pdo->lastInsertId(); };
    $selfAdmin = $mkU("selfadm_$tag", 'ADMIN', $E);       // an administrator who is ALSO the engineer
    $otherMgr  = $mkU("ombm_$tag", 'BRANCH_MANAGER', null);
    $pdo->prepare("INSERT INTO jobs (job_code, inspector_id, scheduled_date, closed_flag, stage, created_at) VALUES (?,?,?,0,'ALLOCATED',?)")->execute(["AOJ-$tag", $E, date('Y-m-d'), date('c')]);
    $J = $ids['job'][] = (int) $pdo->lastInsertId();
    $job = ops_one("SELECT * FROM jobs WHERE id=?", [$J]);
    $as = function ($uid) { $_SESSION['uid'] = $uid; current_user(true); if (function_exists('ua')) ua(true); };

    $as($selfAdmin);
    t_ok(attendance_is_own_job($job) && !can_close_attendance_missing($job), 'C · the engineer on the deputation — even an administrator — cannot approve their own missing check-in');
    $as($otherMgr);
    t_ok(!attendance_is_own_job($job) && can_close_attendance_missing($job), 'C · another manager (branch manager) still can, with a reason');

    $ops = $src('lib/ops.php'); $v = $src('views/ops/job_detail.php');
    t_ok(strpos($ops, "'Closed without ' . implode(' and ', \$attMiss) . ' — approved by '") !== false, 'B · the approved close is written to History with its reason');
    t_ok(strpos($v, 'Closed without a complete site check-in — approved by') !== false
         && strpos($v, "\$ciMiss = empty(\$job['closed_flag']) && function_exists('site_visit_close_missing')") !== false,
         'B · a closed deputation shows who approved and why, and no longer says "needs a departure check-in"');
    t_ok(strpos($v, "fdate(substr((string)\$v['at'], 0, 10)) . ', ' . substr((string)\$v['at'], 11, 5)") !== false, 'F · the check-in time reads like "03 Dec 2026, 17:14"');
} finally {
    $_SESSION = $prev; if (function_exists('current_user')) current_user(true); if (function_exists('ua')) ua(true);
    foreach ($ids['job'] as $i) $pdo->prepare("DELETE FROM jobs WHERE id=?")->execute([$i]);
    foreach ($ids['usr'] as $i) $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$i]);
    foreach ($ids['ins'] as $i) $pdo->prepare("DELETE FROM inspectors WHERE id=?")->execute([$i]);
}
