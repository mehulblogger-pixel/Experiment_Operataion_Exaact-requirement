<?php
// ============================================================================
//  OA-05 (owner, 12 Dec 2026: "Yes, build OA-05 as explained") — a man-month credit to the
//  executing office follows the engineer's attendance, month by month:
//    · 26-day client (MIN_DAYS): attended ÷ 26, never more than one man-month
//    · calendar client: attended ÷ that month's working days, never more than one man-month
//    · a day = an "arrived" punch on that deputation (an accepted missed punch is one too);
//      a Sunday worked counts; leaving punches and repeat punches on one day count once
//    · the client's bill does not change (3 A); a credit booked in full is never rewritten (4)
//    · only months that are over (or a closed deputation), only from the month set in Settings
//    · switched off (the default) nothing changes anywhere
// ============================================================================
t_section('OA-05 — man-month credit follows attendance');
$root = dirname(__DIR__);
$src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$pdo = db();
$tag = 'oa' . getmypid();
$prevSess = $_SESSION ?? [];
$ids = ['off' => [], 'usr' => [], 'job' => [], 'call' => [], 'bp' => [], 'inv' => []];
$prevSet = ['ioc_mm_attendance' => setting_get('ioc_mm_attendance', ''), 'ioc_mm_attendance_from' => setting_get('ioc_mm_attendance_from', '')];
if (function_exists('sched_migrate')) sched_migrate();
if (function_exists('trust_migrate')) trust_migrate();
if (function_exists('books_migrate')) books_migrate();
ioc_migrate(); credit_agree_migrate();
try {
    $mkO = function ($c) use ($pdo, &$ids, $tag) { $pdo->prepare("INSERT INTO offices (code, name, city) VALUES (?,?,?)")->execute([$c . substr($tag, -3), "$c $tag", $c]); return $ids['off'][] = (int) $pdo->lastInsertId(); };
    $AHM = $mkO('OA'); $MUM = $mkO('OM');
    $pdo->prepare("INSERT INTO users (username, first_name, role, is_active, home_office_id) VALUES (?,?,?,1,?)")->execute(["oaM_$tag", 'oaM', 'MASTER_ADMIN', $AHM]);
    $uM = $ids['usr'][] = (int) $pdo->lastInsertId();
    $_SESSION['uid'] = $uM; current_user(true); if (function_exists('ua')) ua(true);
    $mkBP = function ($basis, $min) use ($pdo, &$ids, $tag) {
        $pdo->prepare("INSERT INTO business_partners (code, legal_name, display_name, is_client, status, created_at) VALUES (?,?,?,1,'ACTIVE',?)")
            ->execute(['OAC' . count($ids['bp']) . $tag, "Client $basis $tag", "Client $basis $tag", date('c')]);
        $id = $ids['bp'][] = (int) $pdo->lastInsertId();
        $pdo->prepare("UPDATE business_partners SET manmonth_basis=?, manmonth_min_days=? WHERE id=?")->execute([$basis, $min, $id]);
        return $id; };
    $c26 = $mkBP('MIN_DAYS', 26); $cCal = $mkBP('CALENDAR', 26);
    $mkCall = function ($client) use ($pdo, &$ids, $tag, $AHM, $MUM) {
        $pdo->prepare("INSERT INTO calls (call_code, client_id, ibo_office_id, contracting_office_id, executing_office_id, credit_type, credit_rate, credit_status, created_at) VALUES (?,?,?,?,?,'MANMONTH',80000,'AGREED',?)")
            ->execute(['OAK' . count($ids['call']) . $tag, $client, $AHM, $AHM, $MUM, date('c')]);
        return $ids['call'][] = (int) $pdo->lastInsertId(); };
    //  A monthly posting of 2 months from 1 Mar 2026 — the owner's example months.
    $mkJob = function ($call, $start = '2026-02-01', $months = 2) use ($pdo, &$ids, $tag, $AHM, $MUM) {
        $pdo->prepare("INSERT INTO jobs (job_code, call_id, executing_office_id, contracting_office_id, engagement_type, months_count, scheduled_date, inspection_start_date,
                                         credit_type, credit_rate, expected_credit, invoice_value, closed_flag, stage, created_at) VALUES (?,?,?,?,'MONTHLY',?,?,?,'MANMONTH',80000,?,200000,0,'ALLOCATED',?)")
            ->execute(['OAJ' . count($ids['job']) . $tag, $call, $MUM, $AHM, $months, $start, $start, 80000 * $months, date('c')]);
        return $ids['job'][] = (int) $pdo->lastInsertId(); };
    $punch = function ($job, array $days, $kind = 'ENTRY') use ($pdo) {
        foreach ($days as $d) $pdo->prepare("INSERT INTO site_visits (job_id, kind, at, created_at) VALUES (?,?,?,?)")->execute([$job, $kind, $d . 'T09:15:00+05:30', date('c')]);
    };
    //  The first n working days of a month at the executing office (what an engineer would really attend).
    $work = function ($ym, $n = 99) use ($MUM) { $o = []; for ($t = strtotime("$ym-01"); date('Y-m', $t) === $ym; $t += 86400) { $d = date('Y-m-d', $t); if (is_working_day($d, $MUM)) $o[] = $d; } return array_slice($o, 0, $n); };
    $wd = fn($ym) => count($work($ym));
    $J = fn($id) => ops_one("SELECT * FROM jobs WHERE id=?", [$id]);
    $C = fn($id) => ops_one("SELECT * FROM calls WHERE id=?", [$id]);

    // ---- switched off: nothing changes ---------------------------------------------------------------
    setting_set('ioc_mm_attendance', '0');
    $k1 = $mkCall($c26); $j1 = $mkJob($k1, '2026-03-01', 2);
    $punch($j1, $work('2026-03', 22));
    t_eq(credit_attendance_months($J($j1), $C($k1)), null, 'switched off (the default): no attendance figures at all');
    t_eq(credit_attendance_refresh($j1), null, 'switched off: the stored credit is left as it is');
    t_eq((float) $J($j1)['expected_credit'], 160000.0, '… still ₹1,60,000 (2 man-months × ₹80,000)');

    // ---- 26-day client --------------------------------------------------------------------------------
    setting_set('ioc_mm_attendance', '1'); setting_set('ioc_mm_attendance_from', '2026-01');
    $punch($j1, [$work('2026-03')[0]]);                                    // a second punch on a day already counted
    $punch($j1, [$work('2026-03')[1]], 'EXIT');                           // leaving the site is not a day
    $a = credit_attendance_months($J($j1), $C($k1), '2026-12-12');
    t_eq([$a['months'][0]['attended'], $a['months'][0]['of'], $a['basis']], [22, 26, 'MIN_DAYS'], '26-day client, March: 22 of 26 days attended (a repeat punch and a leaving punch do not add a day)');
    t_eq(round(80000 * $a['months'][0]['units'], 2), 67692.31, '… March credit = 22 ÷ 26 × ₹80,000 = ₹67,692.31 (the owner\'s example)');
    t_eq($a['months'][1]['attended'], 0, 'April: no punch = 0 days (leave counts 0)');
    $nw = credit_attendance_refresh($j1);
    t_eq($nw, 67692.31, 'refresh: the stored credit becomes ₹67,692.31 (+ ₹0 for April)');
    $h = ops_one("SELECT action, reason FROM idems_audit WHERE entity='job' AND entity_id=? ORDER BY id DESC LIMIT 1", [$j1]);
    t_ok($h && $h['action'] === 'CREDIT_ATTENDANCE' && strpos($h['reason'], 'Mar 2026: 22 of 26 days attended') !== false, 'History says why: "Mar 2026: 22 of 26 days attended"');
    t_eq(credit_attendance_refresh($j1), null, 'refresh again: nothing changed, nothing written');

    //  A full month and more: never more than one man-month; a Sunday worked counts.
    $k2 = $mkCall($c26); $j2 = $mkJob($k2, '2026-03-01', 1);
    $all = []; for ($t = strtotime('2026-03-01'); date('Y-m', $t) === '2026-03'; $t += 86400) $all[] = date('Y-m-d', $t);
    $punch($j2, array_slice($all, 0, 28));                                // 28 days incl. Sundays
    $a2 = credit_attendance_months($J($j2), $C($k2), '2026-12-12');
    t_eq([$a2['months'][0]['attended'], $a2['units']], [28, 1.0], '28 days (Sundays included) → capped at exactly 1 man-month = ₹80,000');
    //  February, 24 working days, all attended (the owner's example: ₹73,846 — same as the plan).
    $k3 = $mkCall($c26); $j3 = $mkJob($k3, '2026-02-01', 1);
    $punch($j3, array_slice($work('2026-02'), 0, 24));
    $a3 = credit_attendance_months($J($j3), $C($k3), '2026-12-12');
    t_eq(round(80000 * $a3['units'], 2), round(80000 * min(24, $wd('2026-02')) / 26, 2), 'February, 24 attended → 24 ÷ 26 × ₹80,000 (₹73,846 when February holds 24 working days)');

    // ---- calendar client -------------------------------------------------------------------------------
    $k4 = $mkCall($cCal); $j4 = $mkJob($k4, '2026-03-01', 1);
    $punch($j4, $work('2026-03', 22));
    $a4 = credit_attendance_months($J($j4), $C($k4), '2026-12-12');
    t_eq([$a4['basis'], $a4['months'][0]['attended'], $a4['months'][0]['of']], ['CALENDAR', 22, $wd('2026-03')], 'calendar client, March: 22 of the month\'s ' . $wd('2026-03') . ' working days');
    t_eq(round(80000 * $a4['units'], 2), round(80000 * 22 / $wd('2026-03'), 2), '… credit = 22 ÷ working days × ₹80,000 (₹65,185 when March holds 27)');
    $k5 = $mkCall($cCal); $j5 = $mkJob($k5, '2026-02-01', 1);
    $punch($j5, $work('2026-02'));
    t_eq(credit_attendance_months($J($j5), $C($k5), '2026-12-12')['units'], 1.0, 'calendar client, February, every working day attended → one full man-month (₹80,000)');

    // ---- which months count ------------------------------------------------------------------------------
    $a5 = credit_attendance_months($J($j1), $C($k1), '2026-04-15');
    t_eq([$a5['months'][0]['counted'], $a5['months'][1]['counted'], $a5['months'][1]['units']], [true, false, 1.0], 'a month not over yet stays on its plan (April on 15 Apr = 1 planned man-month)');
    setting_set('ioc_mm_attendance_from', '2026-04');
    t_eq(credit_attendance_months($J($j1), $C($k1), '2026-12-12')['months'][0]['counted'], false, 'a month before "from the month" in Settings stays on its plan');
    setting_set('ioc_mm_attendance_from', '2026-01');
    $pdo->prepare("UPDATE jobs SET closed_flag=1 WHERE id=?")->execute([$j1]);
    t_eq(credit_attendance_months($J($j1), $C($k1), '2026-04-15')['months'][1]['counted'], true, 'a closed deputation counts its last month at once');
    $pdo->prepare("UPDATE jobs SET closed_flag=0 WHERE id=?")->execute([$j1]);
    t_ok(strpos(credit_attendance_line($a5['months'][1]), 'as planned (month not over yet)') !== false && strpos(credit_attendance_line($a['months'][0]), '22 of 26 days attended') !== false, 'the plain lines: "Mar 2026: 22 of 26 days attended …" / "Apr 2026: as planned (month not over yet)"');

    // ---- untouched: booked in full, typed over, man-day credit, same office --------------------------------
    $pdo->prepare("UPDATE jobs SET credit_received=1, expected_credit=160000 WHERE id=?")->execute([$j4]);
    t_eq(credit_attendance_refresh($j4), null, 'a credit booked in full is never rewritten (answer 4)');
    $pdo->prepare("UPDATE jobs SET credit_received=0, credit_override_reason='Agreed lump with Mumbai' WHERE id=?")->execute([$j4]);
    t_eq(credit_attendance_refresh($j4), null, 'a credit typed over with a reason is left as typed');
    $pdo->prepare("UPDATE jobs SET credit_override_reason='', credit_type='MANDAY' WHERE id=?")->execute([$j4]);
    $pdo->prepare("UPDATE calls SET credit_type='MANDAY' WHERE id=?")->execute([$k4]);
    t_eq(credit_attendance_months($J($j4), $C($k4)), null, 'a man-day credit is not touched (it already follows its days)');
    $pdo->prepare("UPDATE jobs SET executing_office_id=? WHERE id=?")->execute([$AHM, $j3]);
    t_eq(credit_attendance_refresh($j3), null, 'one office doing it all: no credit, nothing changes');

    // ---- the client's bill stays on the plan (3 A); booking uses the attendance figure --------------------
    t_eq((float) $J($j1)['invoice_value'], 200000.0, 'the client value is not touched (the bill stays on the plan — 3 A)');
    $pdo->prepare("UPDATE jobs SET expected_credit=160000, closed_flag=1 WHERE id=?")->execute([$j1]);
    $pdo->prepare("INSERT INTO invoices (invoice_no, office_id, invoice_date, subtotal, total, status, created_at) VALUES (?,?,?,?,?,'ISSUED',?)")->execute(['OAI' . $tag, $AHM, '2026-04-30', 200000, 236000, date('c')]);
    $inv = $ids['inv'][] = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO invoice_lines (invoice_id, job_id, amount, line_total) VALUES (?,?,?,?)")->execute([$inv, $j1, 200000, 236000]);
    ioc_book_invoice($inv);
    $bk = (float) ops_val("SELECT COALESCE(SUM(amount),0) FROM ioc_entries WHERE job_id=?", [$j1]);
    t_eq($bk, 67692.31, 'issuing the invoice books the attendance credit (₹67,692.31), not the planned ₹1,60,000');
    t_eq((float) $J($j1)['credit_received'], 1.0, '… and the deputation reads "Booked"');
    //  A later accepted missed punch does not rewrite the booked month — the difference is shown instead.
    $punch($j1, [$work('2026-03')[22] ?? '2026-03-31']);
    t_eq(credit_attendance_refresh($j1), null, 'a later accepted punch never rewrites a booked credit');
    $rows = array_values(array_filter(credit_dash_rows('2026-03-01', '2026-04-30'), fn($r) => $r['kind'] === 'job' && $r['id'] === $j1));
    t_ok($rows && abs((float) $rows[0]['att_value'] - round(80000 * 23 / 26, 2)) < 0.01 && abs((float) $rows[0]['booked']['booked'] - 67692.31) < 0.01,
         'the Inter-office credit page shows the new attendance figure (23 of 26) beside the ₹67,692.31 booked');
    t_ok(in_array('Mar 2026: 23 of 26 days attended (0.88 of a man-month)', $rows[0]['att'], true), 'each month\'s line: "Mar 2026: 23 of 26 days attended (0.88 of a man-month)"');
    t_ok(abs($rows[0]['months']['2026-03'] - round(80000 * 23 / 26, 2)) < 0.01 && abs($rows[0]['months']['2026-04']) < 0.01, 'the month bars follow each month\'s own attendance (April 0), not an even spread');

    // ---- wiring ------------------------------------------------------------------------------------------
    $st = $src('lib/settlement.php');
    t_ok(strpos($st, "if ((\$att = credit_attendance_months(\$job, \$call)) !== null) return \$att['units'];") !== false, 'the one unit rule (credit_job_units) uses attendance — so agreeing, saving and plan changes all follow it');
    t_ok(strpos($src('lib/ioc.php'), "credit_attendance_refresh((int)\$r['job_id'])") !== false, 'booking an invoice refreshes the credit first');
    t_ok(strpos($src('lib/ops.php'), "credit_attendance_refresh((int)\$job['id'])") !== false, 'closing a deputation counts its last month');
    t_ok(strpos($src('cron.php'), 'credit_attendance_refresh_all()') !== false, 'the nightly run brings running credits in line once a month is over');
    $sv = $src('views/ops/settings.php');
    t_ok(strpos($sv, 'name="ioc_mm_attendance"') !== false && strpos($sv, 'name="ioc_mm_attendance_from"') !== false && strpos($sv, '₹67,692') !== false, 'Settings: the switch and "from the month", with the owner\'s example');
    t_ok(strpos($src('views/ops/_credit_dash.php'), 'A Master Admin adjusts a booked credit with a reason.') !== false, 'the difference on a booked credit is shown with who may adjust it');
    t_ok(strpos($src('../docs/02-permission-matrix.md'), 'OA-05') !== false, 'Docs and code agree (no new permission)');
} finally {
    foreach ($prevSet as $k => $v) setting_set($k, $v);
    foreach ($ids['job'] as $i) { $pdo->prepare("DELETE FROM ioc_entries WHERE job_id=?")->execute([$i]); $pdo->prepare("DELETE FROM site_visits WHERE job_id=?")->execute([$i]); $pdo->prepare("DELETE FROM jobs WHERE id=?")->execute([$i]); }
    foreach ($ids['inv'] as $i) { $pdo->prepare("DELETE FROM invoice_lines WHERE invoice_id=?")->execute([$i]); $pdo->prepare("DELETE FROM invoices WHERE id=?")->execute([$i]); }
    foreach ($ids['call'] as $i) $pdo->prepare("DELETE FROM calls WHERE id=?")->execute([$i]);
    foreach ($ids['bp'] as $i) $pdo->prepare("DELETE FROM business_partners WHERE id=?")->execute([$i]);
    foreach ($ids['usr'] as $i) $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$i]);
    foreach ($ids['off'] as $i) $pdo->prepare("DELETE FROM offices WHERE id=?")->execute([$i]);
    $_SESSION = $prevSess; if (function_exists('current_user')) current_user(true); if (function_exists('ua')) ua(true);
}
