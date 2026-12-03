<?php
// ============================================================================
//  CR-02 (owner, 3 Dec 2026) — the inter-office credit and the client value are
//  counted in the unit each price is in.
//    · a 3-month posting on a man-day price = its working days (e.g. 78), never "3"
//    · on a man-month price = the claimable man-months (3); a single day on a
//      man-month price = 1 ÷ the days of a man-month (answer 2 B), typed over by hand
//    · credit per man-day × man-days, per man-month × man-months; the worked-out
//      total may be typed over WITH a reason, kept in History (answer 1 B)
//    · "credit you require" is answered only by the executing office
// ============================================================================
t_section('CR-02 — credit and client value in the unit of each price; typed-over credit needs a reason');
$root = dirname(__DIR__);
$src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$pdo = db();
$tag = 'cu' . getmypid();
$prevSess = $_SESSION ?? [];
$ids = ['usr' => [], 'off' => []];
if (function_exists('sched_migrate')) sched_migrate();

try {
    // ---- counting ---------------------------------------------------------------------------
    $row = ['engagement_type' => 'MONTHLY', 'months_count' => 3, 'inspection_required_date' => '2027-03-01', 'manmonth_basis' => 'CALENDAR', 'manmonth_min_days' => 26];
    $sr = sched_resolve($row);
    $days = count($sr['dates']);
    t_ok($days > 60 && $days < 92, "a 3-month posting holds its working days ($days)");
    t_eq(sched_billing_units('MANDAY', $sr, $row), (float) $days, 'man-day price × a 3-month posting = its working days, not 3');
    t_eq(sched_billing_units('MANMONTH', $sr, $row), 3.0, 'man-month price × a 3-month posting = 3 claimable man-months');
    $one = ['engagement_type' => 'SINGLE', 'inspection_required_date' => '2027-03-02', 'manmonth_basis' => 'CALENDAR', 'manmonth_min_days' => 26];
    $s1 = sched_resolve($one);
    t_eq(sched_billing_units('MANDAY', $s1, $one), 1.0, 'a single day on a man-day price = 1');
    t_eq(sched_billing_units('MANMONTH', $s1, $one), round(1 / 26, 4), 'a single day on a man-month price = 1 ÷ 26 (the days of a man-month in force — answer 2 B)');
    $one22 = $one; $one22['manmonth_min_days'] = 22;
    t_eq(sched_billing_units('MANMONTH', $s1, $one22), round(1 / 22, 4), 'the days of a man-month follow the setting in force (22 here), nothing typed in the code');
    t_eq(sched_billing_units('LOT', $sr, $row), 1.0, 'a lump sum is one unit');
    t_eq(credit_units('MANDAY', 'MANDAY', $s1, 3, $one), 3.0, 'same unit as the client price → the client quantity (typed 3 stays 3)');
    t_eq(credit_units('MANMONTH', 'MANDAY', $sr, $days, $row), 3.0, 'man-month credit on a man-day price → its own man-months (3), not the 78 days');
    t_eq(credit_units('MANDAY', 'MANMONTH', $sr, 3, $row), (float) $days, 'man-day credit on a man-month price → the working days, not 3');

    // ---- the credit: worked out, typed over only with a reason -----------------------------------
    $b = ['credit_type' => 'MANDAY', 'credit_rate' => '6000', 'expected_credit' => '', 'expected_credit_auto' => '1'];
    t_eq([credit_work_out($b, 78), $b['expected_credit']], ['', 468000.0], 'worked out: 6,000 × 78 man-days = 4,68,000');
    $b = ['credit_type' => 'MANMONTH', 'credit_rate' => '30000', 'expected_credit' => '', 'expected_credit_auto' => '1'];
    t_eq([credit_work_out($b, 3), $b['expected_credit']], ['', 90000.0], 'worked out: 30,000 × 3 man-months = 90,000');
    $b = ['credit_type' => 'MANDAY', 'credit_rate' => '6000', 'expected_credit' => '7000', 'expected_credit_auto' => '0', 'credit_override_reason' => ''];
    $err = credit_work_out($b, 1);
    t_ok(strpos($err, 'typed over (7,000.00 instead of the worked-out 6,000.00)') !== false, 'typed over without a reason → refused, saying both figures');
    $b['credit_override_reason'] = 'Travel agreed with Mumbai';
    t_eq([credit_work_out($b, 1), $b['expected_credit'], $b['credit_override_reason'], $b['_credit_worked']], ['', '7000', 'Travel agreed with Mumbai', 6000.0], 'typed over WITH a reason → kept as typed, with the reason');
    $b = ['credit_type' => 'MANDAY', 'credit_rate' => '6000', 'expected_credit' => '6000', 'expected_credit_auto' => '0', 'credit_override_reason' => 'x'];
    t_eq([credit_work_out($b, 1), $b['credit_override_reason']], ['', ''], 'typing the same figure as the worked-out one needs no reason (and keeps none)');
    $b = ['credit_type' => 'LOT', 'credit_rate' => '0', 'expected_credit' => '25000', 'expected_credit_auto' => '0'];
    t_eq([credit_work_out($b, 5), $b['expected_credit']], ['', '25000'], 'lump sum: the credit is what was typed, as before');

    // ---- the saves use the one rule -------------------------------------------------------------
    $ops = $src('lib/ops.php');
    t_ok(strpos($ops, "if (\$qty <= 0 || \$qtyAuto) \$qty = sched_billing_units((string)(\$b['billable_basis'] ?? ''), \$sr, \$b, \$clientIdQ);") !== false
      && strpos($ops, "if ((\$b['engagement_type'] ?? '') === 'MONTHLY' && (\$sr['claimable'] ?? 0) > 0)\n                \$qty = (float)\$sr['claimable'];") === false,
         'call save: the quantity follows the price unit; the old "posting = man-months whatever the price" line is gone');
    t_ok(strpos($ops, "\$crErr = credit_work_out(\$b, credit_units(") !== false && strpos($ops, "\$jCrErr = credit_work_out(\$b, \$jCrUnits);") !== false
      && strpos($ops, "\$b['invoice_value'] = round(\$unitRate * \$jUnits, 2);") !== false,
         'deputation save: client value and credit in their own units, typed-over credit needs a reason');
    t_ok(strpos($ops, "credit_override_log('call', (int)\$call['id'], \$b, \$call);") !== false && strpos($ops, "credit_override_log('job', (int)\$jobId, \$b);") !== false,
         'a typed-over credit goes to History with its reason');
    $js = $src('assets/js/app.js');
    t_ok(strpos($js, "var n = (typeof window.__schedDays === 'number' && window.__schedDays > 0) ? window.__schedDays : 1;") !== false
      && strpos($js, "window.__schedMM = Number(d.mmUnits) || 0;") !== false, 'screens: man-days are the working days; man-months are counted separately');
    $cf = $src('views/ops/call_form.php');
    t_ok(strpos($cf, "function qtyReset(why)") !== false && strpos($cf, "qtyReset('the basis changed')") !== false && strpos($cf, "qtyReset('the shape changed')") !== false,
         'call form: a quantity typed for one basis or shape goes back to the dates when either changes');
    t_ok(strpos($cf, 'name="credit_override_reason"') !== false && strpos($src('views/ops/job_form.php'), 'name="credit_override_reason"') !== false, 'call and deputation: the "why" box for a typed-over credit');

    // ---- "credit you require": the executing office only ---------------------------------------
    $mk = function ($code) use ($pdo, &$ids, $tag) { $pdo->prepare("INSERT INTO offices (code, name, city) VALUES (?,?,?)")->execute([$code . substr($tag, -3), "$code $tag", $code]); return $ids['off'][] = (int) $pdo->lastInsertId(); };
    $AHM = $mk('CA'); $MUM = $mk('CM');
    $mkU = function ($name, $off) use ($pdo, &$ids) { $pdo->prepare("INSERT INTO users (username, first_name, role, is_active, home_office_id) VALUES (?,?,?,1,?)")->execute([$name, $name, 'COORDINATOR', $off]); return $ids['usr'][] = (int) $pdo->lastInsertId(); };
    $uA = $mkU("cuA_$tag", $AHM); $uM = $mkU("cuM_$tag", $MUM);
    //  CR-03 (3 Dec 2026): a proposed credit waits for the executing office's answer first.
    $call = ['id' => 0, 'ibo_office_id' => $AHM, 'contracting_office_id' => $AHM, 'executing_office_id' => $MUM, 'sbu' => '',
             'credit_type' => 'MANDAY', 'credit_rate' => 6000, 'expected_credit' => 6000, 'credit_status' => 'PROPOSED'];
    $as = function ($uid) { $_SESSION['uid'] = $uid; current_user(true); ua(true); if (function_exists('scope_offices')) { try { scope_offices(true); } catch (Throwable $e) {} } };
    $as($uA); $a = call_credit_counter_allows($call);
    $as($uM); $m = call_credit_counter_allows($call);
    t_eq([$a, $m], [false, true], 'the contracting office (Ahmedabad) does not get "credit you require"; the executing office (Mumbai) does');
    t_ok(strpos($ops, "credit_act((int)\$call['id'], \$act") !== false
      && strpos($src('views/ops/call_detail.php'), "credit_can_act(\$call)): ?>") !== false, 'refused on save as well as hidden on the page');
} finally {
    $_SESSION = $prevSess; if (function_exists('current_user')) current_user(true); if (function_exists('ua')) ua(true);
    foreach ($ids['usr'] as $i) $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$i]);
    foreach ($ids['off'] as $i) $pdo->prepare("DELETE FROM offices WHERE id=?")->execute([$i]);
}
