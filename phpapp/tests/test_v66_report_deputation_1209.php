<?php
// ============================================================================
//  RPT-08 (owner, 9 Dec 2026): "every deputation shall have one report" · "inspection start date
//  and time with end date with time shall be there, for single day also".
//  Owner's choice: a per client / per job option — the reporting frequency
//  "One report for the whole deputation" (DEPUTATION). The report carries the inspection start
//  (date + time) and end (date + time), filled from the site check-in / check-out.
// ============================================================================
t_section('One report for the whole deputation, with inspection start and end');
$root = dirname(__DIR__);
$pdo = db(); $tag = 'dp' . getmypid();
foreach (['sched_migrate', 'trust_migrate', 'idems_migrate'] as $m) if (function_exists($m)) $m();
$engine = $GLOBALS['__test_engine'] ?? 'sqlite';
$env = $engine === 'sqlite'
    ? 'DB_DRIVER=sqlite SQLITE_PATH=' . escapeshellarg((string) getenv('SQLITE_PATH'))
    : 'DB_DRIVER=mysql DB_HOST=' . escapeshellarg((string) getenv('DB_HOST')) . ' DB_NAME=' . escapeshellarg((string) getenv('DB_NAME'))
      . ' DB_USER=' . escapeshellarg((string) getenv('DB_USER')) . ' DB_PASS=' . escapeshellarg((string) getenv('DB_PASS'));
$drive = function ($uid, $route, $method, array $get, array $post, array $needles = []) use ($root, $env) {
    $cmd = $env . ' php ' . escapeshellarg($root . '/tests/_sales_route_worker.php') . ' ' . (int) $uid . ' ' . escapeshellarg($route)
         . ' ' . $method . ' ' . escapeshellarg(json_encode((object) $get)) . ' ' . escapeshellarg(json_encode((object) $post)) . ' ' . escapeshellarg(json_encode($needles));
    $raw = (string) shell_exec($cmd . ' 2>&1');
    foreach (array_reverse(explode("\n", trim($raw))) as $l) { $d = json_decode(trim($l), true); if (is_array($d)) return $d; }
    return ['flash' => [], 'done' => 'no-json', 'error' => substr($raw, 0, 300)];
};
$said = fn($r) => implode(' | ', array_map(fn($f) => (string) ($f['text'] ?? ''), $r['flash'] ?? [])) . (!empty($r['error']) ? ' [' . $r['error'] . ']' : '');
$d = fn($n) => date('Y-m-d', strtotime(($n >= 0 ? '+' : '') . $n . ' day'));

// ---- 1. The choice exists, on the job's own list too ------------------------------------
t_ok(isset(REPORT_FREQ['DEPUTATION']), 'the reporting frequency list has "One report for the whole deputation"');
$opts = function_exists('lk_options_or') ? lk_options_or('reporting_frequency', REPORT_FREQ) : REPORT_FREQ;
t_ok(isset($opts['DEPUTATION']), 'the editable reporting-frequency list (the job form\'s dropdown) offers it too');

// ---- 2. What the job owes: one report, due on the last day -------------------------------
$pdo->prepare("INSERT INTO offices (name, code) VALUES (?,?)")->execute(["DP-$tag", 'D' . substr($tag, -4)]); $OFF = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO inspectors (name, home_office_id, status) VALUES (?,?,'ACTIVE')")->execute(["Ins $tag", $OFF]); $INS = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO calls (call_code, executing_office_id) VALUES (?,?)")->execute(["C-$tag", $OFF]); $CALL = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO jobs (job_code, call_id, inspector_id, executing_office_id, reporting_frequency, inspection_start_date, inspection_end_date, created_at) VALUES (?,?,?,?,?,?,?,?)")
    ->execute(["J-$tag", $CALL, $INS, $OFF, 'DEPUTATION', $d(-3), $d(1), date('c')]);
$JOB = (int) $pdo->lastInsertId();
foreach ([-3, -2, -1, 0, 1] as $k) $pdo->prepare("INSERT INTO job_visits (job_id, inspector_id, visit_date) VALUES (?,?,?)")->execute([$JOB, $INS, $d($k)]);
$job = ops_one("SELECT * FROM jobs WHERE id=?", [$JOB]);
$o = ops_report_obligations($job);
t_eq($o['kind'] . '/' . $o['total'], 'DEPUTATION/1', 'a five-day deputation owes ONE report (not five)');
t_eq($o['items'][0]['to'] ?? '', $d(1), 'that one report is due on the last day of the deputation');
t_eq((int) $o['missing'], 0, 'while the deputation is still running nothing shows as missing');
t_ok(strpos(ops_report_progress_line($job), 'One report for the whole deputation: still to write') === 0, 'the job page says plainly: one report for the whole deputation, still to write');

// ---- 3. Closing the days ------------------------------------------------------------------
[$rid, $why] = job_visit_day_report($job, $d(-2), $INS);
t_eq($rid, -1, 'a day before the last closes without the report (the one report is written at the end)');
[$rid, $why] = job_visit_day_report($job, $d(1), $INS);
t_ok($rid === 0 && stripos($why, 'last day of the deputation') !== false, 'the LAST day cannot be closed until the one report exists: ' . $why);

$pdo->prepare("INSERT INTO report_types (code, name) VALUES (?,?)")->execute(["Q$tag", "Type $tag"]); $T = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO report_docs (irn, type_code, report_type_id, job_id, call_id, office_id, inspector_id, status, data, deleted, inspection_date, created_at) VALUES (?,?,?,?,?,?,?,'SUBMITTED','[]',0,?,?)")
    ->execute(["DP-$tag", "Q$tag", $T, $JOB, $CALL, $OFF, $INS, $d(-3), date('c')]);
$DOC = (int) $pdo->lastInsertId();
[$rid, $why] = job_visit_day_report($job, $d(1), $INS);
t_eq($rid, $DOC, 'with the report written, the last day closes with that same report');
[$rid, $why] = job_visit_day_report($job, $d(-1), $INS);
t_eq($rid, $DOC, 'and so does every other day — one report covers them all');
$o = ops_report_obligations($job);
t_eq((int) $o['met'] . '/' . (int) $o['total'], '1/1', 'the job\'s report count reads 1 of 1');

// ---- 4. A second report for the same deputation is stopped --------------------------------
$twin = idems_existing_twin(['report_type_id' => $T, 'job_id' => $JOB, 'inspection_date' => $d(0)]);
t_ok($twin && (int) $twin['id'] === $DOC && !empty($twin['deputation']), 'a second report of the same type on another day is caught — it points to the existing report');
$pdo->prepare("UPDATE jobs SET reporting_frequency='PER_DAY' WHERE id=?")->execute([$JOB]);
t_ok(!idems_existing_twin(['report_type_id' => $T, 'job_id' => $JOB, 'inspection_date' => $d(0)]), 'on a per-day job the next day\'s report is still allowed (unchanged)');
$pdo->prepare("UPDATE jobs SET reporting_frequency='DEPUTATION' WHERE id=?")->execute([$JOB]);

// ---- 5. Start / end date-time ------------------------------------------------------------
[$err] = idems_window_clean($d(0), '10:00', $d(-1), '17:00');
t_ok(stripos($err, 'end date is before') !== false, 'an end date before the start date is refused');
[$err] = idems_window_clean($d(0), '15:00', $d(0), '09:00');
t_ok(stripos($err, 'end time is before') !== false, 'on one day, an end time before the start time is refused');
[$err, $st, $ed, $et] = idems_window_clean($d(0), '10:00', '', '17:30');
t_ok($err === '' && $st === '10:00' && $et === '17:30', 'a one-day inspection: start and end time with the end date left blank is fine');
[$err, $st] = idems_window_clean($d(0), '25:99', '', '');
t_ok($err === '' && $st === '', 'a nonsense time is dropped, not stored');
$txt = idems_window_text(['inspection_date' => '2026-12-07', 'inspection_start_time' => '10:00', 'inspection_end_date' => '2026-12-09', 'inspection_end_time' => '17:30']);
t_ok(strpos($txt, '10:00') !== false && strpos($txt, '17:30') !== false && strpos($txt, '(3 days)') !== false, 'the report shows the period with both times and the day count: ' . $txt);
t_eq(idems_window_text(['inspection_date' => '2026-12-07']), '', 'an older report with only a date shows just its date (no empty "period" line)');

// From the site check-in / check-out
$ins = function ($kind, $at) use ($pdo, $JOB, $INS) {
    $pdo->prepare("INSERT INTO site_visits (job_id, inspector_id, kind, at, created_at) VALUES (?,?,?,?,?)")->execute([$JOB, $INS, $kind, $at, $at]);
};
$ins('ENTRY', date('c', strtotime($d(-3) . ' 09:40')));
$ins('EXIT', date('c', strtotime($d(-3) . ' 18:05')));
$ins('ENTRY', date('c', strtotime($d(-1) . ' 10:15')));
$ins('EXIT', date('c', strtotime($d(-1) . ' 17:20')));
$w = idems_window_from_checkins($JOB, $INS);
t_eq(implode(' ', $w), $d(-3) . ' 09:40 ' . $d(-1) . ' 17:20', 'start = the first check-in, end = the last check-out');

// ---- 6. Through the real screens ---------------------------------------------------------
$BOSS = (int) ops_val("SELECT id FROM users WHERE is_superuser=1 AND is_active=1 ORDER BY id LIMIT 1");
if ($BOSS) {
    $r = $drive($BOSS, 'document-new', 'GET', ['job' => $JOB], [], ['Inspection start and end', 'inspection_start_time', 'inspection_end_time', 'already exists', 'DP-' . $tag]);
    t_ok(!empty($r['has']['Inspection start and end']) && !empty($r['has']['inspection_start_time']) && !empty($r['has']['inspection_end_time']),
        'the report form has start date + time and end date + time' . $said($r));
    t_ok(!empty($r['has']['already exists']) && !empty($r['has']['DP-' . $tag]), 'opening a new report on a deputation that already has its report says so, with a link to it');
    $r = $drive($BOSS, 'document-new', 'POST', [], ['report_type_id' => $T, 'job_id' => $JOB, 'call_id' => $CALL, 'office_id' => $OFF, 'inspector_id' => $INS,
        'inspection_date' => $d(0), 'inspection_start_time' => '10:00', 'inspection_end_date' => $d(-1), 'inspection_end_time' => '17:00']);
    t_ok(stripos($said($r), 'end date is before') !== false, 'saving a report whose end is before its start is refused with a plain message: ' . $said($r));
    $n = (int) ops_val("SELECT COUNT(*) FROM report_docs WHERE job_id=? AND deleted=0", [$JOB]);
    $r = $drive($BOSS, 'document-new', 'POST', [], ['report_type_id' => $T, 'job_id' => $JOB, 'call_id' => $CALL, 'office_id' => $OFF, 'inspector_id' => $INS,
        'inspection_date' => $d(0), 'inspection_start_time' => '10:00', 'inspection_end_date' => $d(0), 'inspection_end_time' => '17:00']);
    t_eq((int) ops_val("SELECT COUNT(*) FROM report_docs WHERE job_id=? AND deleted=0", [$JOB]), $n, 'a second report for the same deputation is not created: ' . $said($r));
    t_ok(stripos($said($r), 'one report for the whole deputation') !== false, 'and the message says why, pointing to the existing report');
    // Edit the existing one: the times are saved and shown
    $r = $drive($BOSS, 'document-edit', 'POST', ['id' => $DOC], ['report_type_id' => $T, 'job_id' => $JOB, 'call_id' => $CALL, 'office_id' => $OFF, 'inspector_id' => $INS,
        'inspection_date' => $d(-3), 'inspection_start_time' => '09:40', 'inspection_end_date' => $d(-1), 'inspection_end_time' => '17:20']);
    $row = ops_one("SELECT inspection_start_time, inspection_end_date, inspection_end_time FROM report_docs WHERE id=?", [$DOC]);
    t_eq(implode(' ', $row ?: []), '09:40 ' . $d(-1) . ' 17:20', 'editing the report saves the start time and end date + time' . ($row ? '' : $said($r)));
    $r = $drive($BOSS, 'document', 'GET', ['id' => $DOC], [], ['Inspection period', '09:40', '17:20']);
    t_ok(!empty($r['has']['Inspection period']) && !empty($r['has']['17:20']), 'the report page shows the inspection period' . $said($r));
} else t_ok(true, 'no super-user in this test database — screen checks skipped');
