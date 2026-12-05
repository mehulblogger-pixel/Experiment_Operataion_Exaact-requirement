<?php
// ============================================================================
//  Missed punch (owner, 5 Dec 2026 — picture RE946kS9; "Ok · Configurable · Yes"):
//  the engineer asks to add a forgotten arrival / departure; a manager (never the engineer)
//  accepts or rejects; one more ask after a rejection; the close waits; accepted = a site
//  check-in marked "entered later" that the close gate and the timesheet read.
// ============================================================================
t_section('Missed punch — ask, decide, one more ask, close waits, entered later');
$root = dirname(__DIR__);
$src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$pdo = db(); $tag = 'mp' . getmypid(); $prev = $_SESSION ?? [];
$ids = ['usr' => [], 'ins' => [], 'job' => []];
$oldDays = setting_get('missed_punch_days', '3');
mp_migrate();
try {
    $pdo->prepare("INSERT INTO inspectors (name, emp_code, status, staff_kind, team_role) VALUES (?,?,'ACTIVE','ASSET','FIELD')")->execute(["Eng $tag", 'M1']);
    $E = $ids['ins'][] = (int) $pdo->lastInsertId();
    $mkU = function ($n, $role, $insp) use ($pdo, &$ids) { $pdo->prepare("INSERT INTO users (username, first_name, role, is_active, inspector_id) VALUES (?,?,?,1,?)")->execute([$n, $n, $role, $insp]); return $ids['usr'][] = (int) $pdo->lastInsertId(); };
    $UE = $mkU("eng_$tag", 'INSPECTOR', $E); $UM = $mkU("bm_$tag", 'BRANCH_MANAGER', null);
    $pdo->prepare("UPDATE inspectors SET reports_to_id=? WHERE id=?")->execute([$UM, $E]);
    $y = date('Y-m-d', strtotime('-1 day')); $old = date('Y-m-d', strtotime('-9 day'));
    $mkJob = function ($d) use ($pdo, &$ids, $E, $tag) {
        $pdo->prepare("INSERT INTO jobs (job_code, inspector_id, engagement_type, scheduled_date, inspection_start_date, inspection_end_date, inspection_dates, closed_flag, stage, created_at) VALUES (?,?, 'SINGLE', ?,?,?,?,0,'ALLOCATED',?)")
            ->execute(['MPJ' . count($ids['job']) . $tag, $E, $d, $d, $d, $d, date('c')]);
        return $ids['job'][] = (int) $pdo->lastInsertId();
    };
    $J = $mkJob($y); $JOld = $mkJob($old);
    $pdo->prepare("INSERT INTO site_visits (job_id, inspector_id, kind, at, flags, note, by_user, created_at) VALUES (?,?,'ENTRY',?, '', '', 'eng', ?)")->execute([$J, $E, $y . 'T09:05:00' . date('P'), date('c')]);
    $job = fn($id) => ops_one("SELECT * FROM jobs WHERE id=?", [$id]);
    $as = function ($uid) { $_SESSION['uid'] = $uid; current_user(true); if (function_exists('ua')) ua(true); };

    $as($UE);
    setting_set('missed_punch_days', '3');
    $ask = mp_askable($job($J), $E);
    t_eq(array_map(fn($a) => [$a['date'], $a['kind']], $ask), [[$y, 'EXIT']], 'yesterday: arrival on site, the departure is the one missing to ask for');
    t_ok(mp_ask_block($job($J), $E, $y, 'ENTRY', '08:00', 'reason long enough') !== '', 'an arrival already recorded on site cannot be asked for again');
    t_ok(strpos(mp_ask_block($job($J), $E, $y, 'EXIT', '08:30', 'Battery died at the gate'), 'after the arrival') !== false, 'a departure before the arrival is refused');
    t_ok(strpos(mp_ask_block($job($J), $E, $y, 'EXIT', '18:30', 'short'), 'at least') !== false, 'the reason is required');
    t_ok(strpos(mp_ask_block($job($JOld), $E, $old, 'ENTRY', '09:00', 'Battery died at the gate'), 'up to 3 day(s)') !== false, 'older than the allowed days (setting: 3) is refused');
    setting_set('missed_punch_days', '10');
    t_eq(mp_ask_block($job($JOld), $E, $old, 'ENTRY', '09:00', 'Battery died at the gate'), '', 'the number of days is a setting (10 → 9 days ago is allowed)');
    setting_set('missed_punch_days', '3');

    [$r1, $why] = mp_ask($job($J), $E, $y, 'EXIT', '18:30', 'Battery died at the plant gate');
    t_ok($r1 > 0 && $why === '', 'the engineer asks: departure 18:30 with a reason');
    t_ok(strpos(mp_ask_block($job($J), $E, $y, 'EXIT', '18:40', 'Battery died at the plant gate'), 'waiting for approval') !== false, 'while it waits, the same day and kind cannot be asked twice');
    t_ok(strpos(mp_close_block($job($J)), 'waiting for a manager') !== false, 'the deputation cannot be closed while it waits');
    t_ok(!mp_can_decide(ops_one("SELECT * FROM punch_requests WHERE id=?", [$r1])) && mp_decide($r1, true) !== '', 'the engineer cannot accept their own request (C)');

    $as($UM);
    t_eq(array_column(mp_waiting_for_me(), 'id'), [$r1], 'the manager sees it under "Missed punches to approve"');
    t_ok(strpos(mp_decide($r1, false, ''), 'Say why') !== false, 'rejecting needs a reason');
    t_eq(mp_decide($r1, false, 'Gate register shows 17:10'), '', 'rejected with a reason');
    $as($UE);
    t_ok(mp_ask_block($job($J), $E, $y, 'EXIT', '17:10', 'Corrected to the gate register time') === '', 'after one rejection the engineer may ask once more (owner: Yes)');
    [$r2] = mp_ask($job($J), $E, $y, 'EXIT', '17:10', 'Corrected to the gate register time');
    $as($UM);
    t_eq(mp_decide($r2, true), '', 'the manager accepts the second ask');
    $sv = ops_one("SELECT * FROM site_visits WHERE late_req_id=?", [$r2]);
    t_ok($sv && $sv['kind'] === 'EXIT' && substr($sv['at'], 0, 16) === $y . 'T17:10' && strpos($sv['flags'], 'LATE_ENTRY') !== false, 'accepted: a departure at 17:10 is added, marked "entered later"');
    t_eq([site_visit_close_missing($job($J)), mp_close_block($job($J))], [[], ''], 'the close is no longer held: arrival and departure are both on record');
    t_ok(strpos(mp_visit_label($sv), 'Entered later — approved by') === 0, 'the deputation shows who approved it');
    $hist = (int) ops_val("SELECT COUNT(*) FROM activities WHERE entity_kind='JOB' AND entity_id=? AND subject LIKE 'Missed departure%'", [$J]);
    t_ok($hist >= 4, 'every ask and decision is in History (' . $hist . ' lines)');
    $ts = timesheet_build($E, $y, $y);
    t_ok(($ts['rows'][0]['minutes'] ?? 0) === 485 && !empty($ts['rows'][0]['late']), 'the timesheet counts 09:05 – 17:10 (8 h 05) and says "entered later"');

    t_ok(strpos($src('lib/ops.php'), "'/missed-punches', 'warn', 'do'") !== false && strpos($src('views/ops/coord_home.php'), "'Missed punches to approve'") !== false, 'the count is on the Operations and Coordinator home');
    t_ok(strpos($src('../docs/03-object-lifecycles.md'), 'Missed punch request') !== false && strpos($src('../docs/02-permission-matrix.md'), 'mp_can_decide') !== false, 'Docs and code agree');
} finally {
    setting_set('missed_punch_days', $oldDays);
    $_SESSION = $prev; if (function_exists('current_user')) current_user(true); if (function_exists('ua')) ua(true);
    foreach ($ids['job'] as $i) { $pdo->prepare("DELETE FROM site_visits WHERE job_id=?")->execute([$i]); $pdo->prepare("DELETE FROM punch_requests WHERE job_id=?")->execute([$i]); $pdo->prepare("DELETE FROM jobs WHERE id=?")->execute([$i]); }
    foreach ($ids['usr'] as $i) $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$i]);
    foreach ($ids['ins'] as $i) $pdo->prepare("DELETE FROM inspectors WHERE id=?")->execute([$i]);
}
