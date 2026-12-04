<?php
// ============================================================================
//  Cumulative inter-office credit dashboard (owner, 4 Dec 2026 — pictures WVPui52t,
//  answers 1 A · 2 A · 3 A): a period (default this financial year), cards that add up
//  the credit, each credit split over its inspection dates (1 A), "Expected" for calls
//  not yet allocated (2 A), the full list behind every number and an Excel with the
//  engineer and the invoice number (3 A). Same gate and branch scope as the credit table.
// ============================================================================
t_section('Inter-office credit dashboard — period, cards, months, offices, the full list');
$root = dirname(__DIR__);
$src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$pdo = db(); $tag = 'cd' . getmypid(); $prevSess = $_SESSION ?? [];
$ids = ['usr' => [], 'off' => [], 'call' => [], 'job' => [], 'ins' => []];
if (function_exists('sched_migrate')) sched_migrate();
credit_agree_migrate();
try {
    // ---- the period ---------------------------------------------------------------------------
    $fy = credit_dash_period([]);
    $y = (int)date('Y') - ((int)date('n') < 4 ? 1 : 0);
    t_eq([$fy['key'], $fy['from'], $fy['to']], ['fy', "$y-04-01", ($y + 1) . '-03-31'], 'default period: this financial year, April to March');
    t_eq([credit_dash_period(['p' => 'month'])['from'], credit_dash_period(['p' => 'month'])['to']], [date('Y-m-01'), date('Y-m-t')], 'This month');
    t_eq(credit_dash_period(['p' => 'custom', 'from' => '2027-01-10', 'to' => '2027-01-20'])['from'], '2027-01-10', 'Custom dates');
    t_eq(credit_dash_period(['p' => 'custom', 'from' => '2027-02-01', 'to' => '2027-01-01'])['key'], 'fy', 'Custom dates the wrong way round fall back to the financial year');

    // ---- fixtures: Ahmedabad, Mumbai, Delhi --------------------------------------------------------
    $mkO = function ($c) use ($pdo, &$ids, $tag) { $pdo->prepare("INSERT INTO offices (code, name, city) VALUES (?,?,?)")->execute([$c . substr($tag, -3), "$c $tag", $c]); return $ids['off'][] = (int) $pdo->lastInsertId(); };
    $AHM = $mkO('XA'); $MUM = $mkO('XM'); $DEL = $mkO('XD');
    $mkU = function ($n, $off) use ($pdo, &$ids) { $pdo->prepare("INSERT INTO users (username, first_name, role, is_active, home_office_id) VALUES (?,?,'COORDINATOR',1,?)")->execute([$n, $n, $off]); return $ids['usr'][] = (int) $pdo->lastInsertId(); };
    $uA = $mkU("cdA_$tag", $AHM); $uD = $mkU("cdD_$tag", $DEL);
    $as = function ($uid) { $_SESSION['uid'] = $uid; current_user(true); ua(true); if (function_exists('scope_offices')) { try { scope_offices(true); } catch (Throwable $e) {} } };
    $pdo->prepare("INSERT INTO inspectors (name, emp_code, status, home_office_id, staff_kind, team_role) VALUES (?,?,'ACTIVE',?,'ASSET','FIELD')")->execute(["Ravi $tag", 'X1', $MUM]); $R = $ids['ins'][] = (int) $pdo->lastInsertId();
    $mkCall = function ($code, $hold, $exe, $dates, $rate, $status = 'AGREED') use ($pdo, &$ids) {
        $f = ['call_code' => $code, 'ibo_office_id' => $hold, 'contracting_office_id' => $hold, 'executing_office_id' => $exe, 'status' => 'FORWARDED', 'engagement_type' => 'MULTIPLE',
              'inspection_dates' => implode(',', $dates), 'inspection_required_date' => $dates[0], 'billable_basis' => 'MANDAY', 'billable_rate' => 10000,
              'credit_type' => 'MANDAY', 'credit_rate' => $rate, 'expected_credit' => $rate * count($dates), 'credit_status' => $status, 'created_at' => date('c')];
        $pdo->prepare("INSERT INTO calls (" . implode(',', array_keys($f)) . ") VALUES (" . implode(',', array_fill(0, count($f), '?')) . ")")->execute(array_values($f));
        return $ids['call'][] = (int) $pdo->lastInsertId();
    };
    $mkJob = function ($call, $hold, $exe, $dates, $rate, $closed, $recv, $inv = '') use ($pdo, &$ids, $R, $tag) {
        $pdo->prepare("INSERT INTO jobs (job_code, call_id, executing_office_id, contracting_office_id, inspector_id, engagement_type, scheduled_date, inspection_dates, closed_flag, credit_received, credit_type, credit_rate, expected_credit, invoice_number, stage, created_at)
                       VALUES (?,?,?,?,?,'MULTIPLE',?,?,?,?,'MANDAY',?,?,?,'ALLOCATED',?)")
            ->execute(['XJ' . count($ids['job']) . $tag, $call, $exe, $hold, $R, $dates[0], implode(',', $dates), $closed, $recv, $rate, $rate * count($dates), $inv, date('c')]);
        return $ids['job'][] = (int) $pdo->lastInsertId();
    };
    $d = fn($m, $dd) => sprintf('%d-%02d-%02d', $m < 4 ? $y + 1 : $y, $m, $dd);
    //  Ahmedabad gives Mumbai: 4 days across two months, running (2 in Oct, 2 in Nov) — 6,000 a day.
    $c1 = $mkCall("CX1-$tag", $AHM, $MUM, [$d(10, 30), $d(10, 31), $d(11, 2), $d(11, 3)], 6000); $mkJob($c1, $AHM, $MUM, [$d(10, 30), $d(10, 31), $d(11, 2), $d(11, 3)], 6000, 0, 0);
    //  Mumbai gives Ahmedabad (Ahmedabad receives): settled, May, with an invoice number.
    $c2 = $mkCall("CX2-$tag", $MUM, $AHM, [$d(5, 4), $d(5, 5)], 5000); $mkJob($c2, $MUM, $AHM, [$d(5, 4), $d(5, 5)], 5000, 1, 1, "INV-$tag");
    //  Ahmedabad gives Delhi: completed, pending.
    $c3 = $mkCall("CX3-$tag", $AHM, $DEL, [$d(8, 10)], 7000); $mkJob($c3, $AHM, $DEL, [$d(8, 10)], 7000, 1, 0);
    //  Ahmedabad → Mumbai, countered, not allocated yet → Expected (answer 2 A).
    $mkCall("CX4-$tag", $AHM, $MUM, [$d(2, 15), $d(2, 16)], 5500, 'COUNTERED');

    // ---- Ahmedabad's dashboard ---------------------------------------------------------------------
    $as($uA);
    $rows = array_values(array_filter(credit_dash_rows($fy['from'], $fy['to']), fn($r) => strpos($r['call_code'], $tag) !== false));
    $me = [$AHM];
    $sum = fn($k) => credit_dash_sum($rows, $k, $me);
    t_eq([$sum('receive')['amt'], $sum('give')['amt']], [10000.0, 24000.0 + 7000.0 + 11000.0], 'To receive 10,000 (work Ahmedabad did for Mumbai, settled); To give 42,000 (Mumbai 24,000 · Delhi 7,000 · expected 11,000)');
    t_eq([$sum('running')['amt'], $sum('pending')['amt'], $sum('received')['amt'], $sum('expected')['amt'], $sum('notagreed')['amt']], [24000.0, 7000.0, 10000.0, 11000.0, 11000.0],
         'Running 24,000 · Pending 7,000 · Settled 10,000 · Expected 11,000 · Not agreed yet 11,000');
    $mon = credit_dash_months($rows, $me, $fy['from'], $fy['to']);
    t_eq([$mon[substr($d(10, 1), 0, 7)]['running'], $mon[substr($d(11, 1), 0, 7)]['running']], [12000.0, 12000.0], 'a credit is split over its inspection dates: 12,000 in October, 12,000 in November (answer 1 A)');
    $oct = credit_dash_period(['p' => 'custom', 'from' => $d(10, 1), 'to' => $d(10, 31)]);
    $octRows = array_values(array_filter(credit_dash_rows($oct['from'], $oct['to']), fn($r) => strpos($r['call_code'], $tag) !== false));
    t_eq([credit_dash_sum($octRows, 'give', $me)['amt'], $octRows[0]['days_in'], $octRows[0]['days_all'], $octRows[0]['credit_total']], [12000.0, 2, 4, 24000.0], 'October only: 2 of its 4 days → 12,000 of 24,000');
    $by = []; foreach (credit_dash_offices($rows, $me) as $o) $by[$o['id']] = [$o['receive'], $o['give'], $o['net']];
    t_eq([$by[$MUM] ?? null, $by[$DEL] ?? null], [[10000.0, 35000.0, -25000.0], [0.0, 7000.0, -7000.0]], 'By office: Mumbai receive 10,000 / give 35,000 / net −25,000; Delhi give 7,000');
    $list = array_values(array_filter($rows, fn($r) => credit_dash_match($r, 'give', $me, $MUM)));
    t_eq(array_map(fn($r) => $r['kind'], $list), ['job', 'call'], 'tapping "give" for Mumbai lists the deputation and the call not yet allocated');
    $x = credit_dash_export_rows(array_values(array_filter($rows, fn($r) => credit_dash_match($r, 'receive', $me))));
    t_ok(in_array(ucfirst(Tl('engineer')), $x[0], true) && in_array('Invoice no.', $x[0], true) && $x[1][14] === "Ravi $tag" && $x[1][15] === "INV-$tag", 'the Excel has the engineer and the invoice number (answer 3 A)');

    // ---- scope: Delhi sees only its own -------------------------------------------------------------
    $as($uD);
    $dRows = array_values(array_filter(credit_dash_rows($fy['from'], $fy['to']), fn($r) => strpos($r['call_code'], $tag) !== false));
    t_eq(array_column($dRows, 'call_code'), ["CX3-$tag"], 'Delhi sees only the credit with Delhi — nothing of Ahmedabad ↔ Mumbai');

    // ---- wiring ----------------------------------------------------------------------------------------
    t_ok(strpos($src('views/ops/inter_office_credit.php'), "require __DIR__ . '/_credit_dash.php';") !== false && strpos($src('lib/settlement.php'), "tapi_xlsx(\$x, 'Inter-office credit')") !== false,
         'the dashboard is on the Inter-office credit page; the list downloads as Excel');
    t_ok(strpos($src('../docs/04-flows/coordinator.md'), 'Inter-office credit dashboard') !== false, 'Docs and code agree (coordinator flow)');
} finally {
    $_SESSION = $prevSess; if (function_exists('current_user')) current_user(true); if (function_exists('ua')) ua(true);
    foreach ($ids['job'] as $i) $pdo->prepare("DELETE FROM jobs WHERE id=?")->execute([$i]);
    foreach ($ids['call'] as $i) $pdo->prepare("DELETE FROM calls WHERE id=?")->execute([$i]);
    foreach ($ids['ins'] as $i) $pdo->prepare("DELETE FROM inspectors WHERE id=?")->execute([$i]);
    foreach ($ids['usr'] as $i) $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$i]);
    foreach ($ids['off'] as $i) $pdo->prepare("DELETE FROM offices WHERE id=?")->execute([$i]);
}
