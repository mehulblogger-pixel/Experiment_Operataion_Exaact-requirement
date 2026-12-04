<?php
// ============================================================================
//  Shifts and special-day rates (owner, 4 Dec 2026 — pictures 6k2C8N8t, "Ok proceed
//  with build"). Answers: shift for any deputed engineer; never day and night on one
//  date, never a day shift after a night (2 A); the higher multiplier when two apply
//  (3 A); Settings → quotation → call, every figure changeable, a change shown against
//  the quotation; the credit the same unless the issuing office changes it (1).
// ============================================================================
t_section('Shifts and special-day rates — night / Sunday / holiday, the engineer\'s rest');
$root = dirname(__DIR__);
$src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$pdo = db();
$tag = 'sd' . getmypid();
$prevSess = $_SESSION ?? [];
$prevSet = []; foreach (['sp_night', 'sp_weekoff', 'sp_holiday'] as $k) $prevSet[$k] = (string) setting_get($k, '');
$ids = ['usr' => [], 'off' => [], 'call' => [], 'job' => [], 'ins' => [], 'quote' => [], 'hol' => []];
if (function_exists('sched_migrate')) sched_migrate();
sp_migrate(); dc_migrate();

try {
    // ---- the figures and where they come from -----------------------------------------------
    foreach (['sp_night', 'sp_weekoff', 'sp_holiday'] as $k) setting_set($k, '');
    t_eq(sp_defaults(), ['night' => 1.0, 'weekoff' => 1.0, 'holiday' => 1.0], 'Settings start at 1.0 (the normal rate) until changed');
    t_eq([sp_clean('1.5'), sp_clean('2×'), sp_clean('0'), sp_clean('11'), sp_clean('abc'), sp_clean('')], [1.5, 2.0, null, null, null, null], 'a figure is above 0 and at most 10; anything else is not taken');
    setting_set('sp_night', '1.25');
    t_eq(sp_defaults()['night'], 1.25, 'a starting value changed in Settings is used');
    setting_set('sp_night', '');

    $mkO = function ($c) use ($pdo, &$ids, $tag) { $pdo->prepare("INSERT INTO offices (code, name, city) VALUES (?,?,?)")->execute([$c . substr($tag, -3), "$c $tag", $c]); return $ids['off'][] = (int) $pdo->lastInsertId(); };
    $AHM = $mkO('SA'); $MUM = $mkO('SM');
    $pdo->prepare("INSERT INTO holidays (hol_date, name, office_id) VALUES ('2027-03-10', ?, ?)")->execute(["Holi $tag", $MUM]); $ids['hol'][] = (int) $pdo->lastInsertId();
    office_holidays_flush();
    $mkU = function ($n, $off) use ($pdo, &$ids) { $pdo->prepare("INSERT INTO users (username, first_name, role, is_active, home_office_id) VALUES (?,?,'COORDINATOR',1,?)")->execute([$n, $n, $off]); return $ids['usr'][] = (int) $pdo->lastInsertId(); };
    $uA = $mkU("sdA_$tag", $AHM); $uM = $mkU("sdM_$tag", $MUM);
    $as = function ($uid) { $_SESSION['uid'] = $uid; current_user(true); ua(true); if (function_exists('scope_offices')) { try { scope_offices(true); } catch (Throwable $e) {} } };
    $mkI = function ($n) use ($pdo, &$ids, $MUM) { $pdo->prepare("INSERT INTO inspectors (name, emp_code, status, home_office_id, staff_kind, team_role) VALUES (?,?,?,?,?,?)")->execute([$n, 'S' . count($ids['ins']), 'ACTIVE', $MUM, 'ASSET', 'FIELD']); return $ids['ins'][] = (int) $pdo->lastInsertId(); };
    $Ravi = $mkI("Ravi $tag"); $Sunil = $mkI("Sunil $tag");

    $pdo->prepare("INSERT INTO quotations (quote_no, client_name, subject, status, sp_night, sp_weekoff, sp_holiday, created_at) VALUES (?,?,?,?,1.5,1.5,2.0,?)")->execute(["Q-$tag", 'Kesar', 'TPI', 'ACCEPTED', date('c')]);
    $Q = $ids['quote'][] = (int) $pdo->lastInsertId();
    t_eq(sp_quote_mults($Q), ['night' => 1.5, 'weekoff' => 1.5, 'holiday' => 2.0], 'the quotation\'s own figures: night 1.5 · Sunday 1.5 · holiday 2.0');
    $f = ['call_code' => "SD-$tag", 'ibo_office_id' => $AHM, 'contracting_office_id' => $AHM, 'executing_office_id' => $MUM, 'status' => 'ALLOCATED', 'quotation_id' => $Q,
          'engagement_type' => 'MULTIPLE', 'inspection_dates' => '2027-03-05', 'billable_basis' => 'MANDAY', 'billable_rate' => 10500, 'billable_qty' => 7, 'billable_value' => 73500,
          'credit_type' => 'MANDAY', 'credit_rate' => 6000, 'expected_credit' => 42000, 'credit_status' => 'PROPOSED', 'created_at' => date('c')];
    $pdo->prepare("INSERT INTO calls (" . implode(',', array_keys($f)) . ") VALUES (" . implode(',', array_fill(0, count($f), '?')) . ")")->execute(array_values($f));
    $C = $ids['call'][] = (int) $pdo->lastInsertId();
    $call = fn() => ops_one("SELECT * FROM calls WHERE id=?", [$C]);
    t_eq([sp_call_mults($call(), 'client'), sp_call_mults($call(), 'credit')], [sp_quote_mults($Q), sp_quote_mults($Q)], 'a new call takes the quotation\'s figures, and the credit the same (answer 1)');

    // ---- a 7-night run: Fri–Thu with a Sunday and a holiday (the owner's picture) ------------------
    $nights = '2027-03-05,2027-03-06,2027-03-07,2027-03-08,2027-03-09,2027-03-10,2027-03-11';
    $mkJ = function ($code, $ins, $dates, $shift) use ($pdo, &$ids, $C, $MUM, $AHM) {
        $d = explode(',', $dates);
        $pdo->prepare("INSERT INTO jobs (job_code, call_id, executing_office_id, contracting_office_id, inspector_id, engagement_type, scheduled_date, inspection_start_date, inspection_end_date, inspection_dates, closed_flag, credit_type, credit_rate, expected_credit, invoice_value, stage, shift, created_at)
                       VALUES (?,?,?,?,?,'MULTIPLE',?,?,?,?,0,'MANDAY',6000,0,0,'ALLOCATED',?,?)")->execute([$code, $C, $MUM, $AHM, $ins, $d[0], $d[0], end($d), $dates, $shift, date('c')]);
        $id = $ids['job'][] = (int) $pdo->lastInsertId(); sp_stamp_job($id); job_visits_sync($id, $ins); dc_refresh($id); return $id;
    };
    $J = $mkJ("SDJ-$tag", $Ravi, $nights, 'NIGHT');
    $j = ops_one("SELECT * FROM jobs WHERE id=?", [$J]);
    t_eq([sp_day_mult('2027-03-05', 'NIGHT', $MUM, sp_job_mults($j))[0], sp_day_mult('2027-03-07', 'NIGHT', $MUM, sp_job_mults($j))[0], sp_day_mult('2027-03-10', 'NIGHT', $MUM, sp_job_mults($j))[0]], [1.5, 1.5, 2.0],
         'a night 1.5×; a Sunday night 1.5×; a holiday night 2.0× — the higher of the two, never both (answer 3 A)');
    t_eq([(float) $j['invoice_value'], (float) $j['expected_credit']], [115500.0, 66000.0], '7 nights: client 1,15,500 (not 73,500); credit to Mumbai 66,000 — as in the picture');
    $bd = sp_breakdown($j); $lab = array_column($bd, 'days', 'label');
    t_eq([$lab['Night'] ?? 0, $lab['Night + Sunday'] ?? 0, $lab['Night + Holiday'] ?? 0], [5, 1, 1], 'the card\'s table: 5 nights · 1 Sunday night · 1 holiday night');

    // ---- the engineer's rest (answer 2 A) -----------------------------------------------------------
    t_ok(strpos(inspector_day_fits($Ravi, '2027-03-08', 8, 0, 'DAY'), 'night shift') !== false, 'Ravi on nights cannot also take a day shift on 8 Mar');
    t_ok(strpos(inspector_day_fits($Ravi, '2027-03-12', 8, 0, 'DAY'), 'needs rest') !== false, '… nor the day shift of 12 Mar, the morning after his last night');
    t_eq(inspector_day_fits($Ravi, '2027-03-04', 8, 0, ''), '', 'a Full-day shift on 4 Mar, the day before his first night, is allowed');
    t_eq(inspector_day_fits($Ravi, '2027-03-13', 8, 0, 'DAY'), '', 'a day shift two days later is fine');
    t_eq(inspector_day_fits($Sunil, '2027-03-08', 8, 0, 'DAY'), '', 'Sunil can take the day shift on 8 Mar');
    t_eq(dc_add_engineer($j, ['2027-03-08'], $Sunil, true, 'day cover', 0, 'DAY')[1], '', 'an extra engineer on the DAY shift beside the night (on the contracting office\'s word)');
    $x = ops_one("SELECT * FROM jobs WHERE extra_of_job_id=?", [$J]); $ids['job'][] = (int) $x['id'];
    t_eq([$x['shift'], (float) $x['invoice_value'], (float) $x['expected_credit']], ['DAY', 10500.0, 6000.0], 'his own deputation: Day shift, 1 normal day — client 10,500, credit 6,000');
    $e7 = dc_add_engineer($j, ['2027-03-07'], $Sunil, true, 'night too', 0, 'NIGHT')[1];
    t_ok(strpos($e7, 'not free') !== false && strpos($e7, 'needs rest') !== false, 'Sunil (day shift on 8 Mar) cannot take the night of 7 Mar — he needs rest before the day ("' . $e7 . '")');

    // ---- the call changes its figures (issuing office) — the open deputations follow ---------------
    $J2 = $mkJ("SDK-$tag", $Sunil, '2027-03-14,2027-03-15,2027-03-17', 'DAY');   // Sun 14, Mon 15, Wed 17 — a day shift
    t_eq((float) ops_val("SELECT invoice_value FROM jobs WHERE id=?", [$J2]), 36750.0, 'a day shift with a Sunday: 10,500 × (1.5 + 1 + 1) = 36,750');
    $as($uA);
    sp_call_save($C, ['sp_present' => '1', 'sp_night' => '1.5', 'sp_weekoff' => '1', 'sp_holiday' => '2', 'cr_sp_night' => '1.5', 'cr_sp_weekoff' => '1', 'cr_sp_holiday' => '2'], $call());
    $k2 = ops_one("SELECT * FROM jobs WHERE id=?", [$J2]);
    t_eq([(float) $k2['invoice_value'], (float) $k2['expected_credit']], [31500.0, 18000.0], 'Ahmedabad drops Sunday to 1.0 (competition) → client 31,500, credit 18,000 — the credit follows');
    sp_call_save($C, ['sp_present' => '1', 'sp_night' => '1.5', 'sp_weekoff' => '1', 'sp_holiday' => '2', 'cr_sp_night' => '1.5', 'cr_sp_weekoff' => '1.5', 'cr_sp_holiday' => '2'], $call());
    $k2 = ops_one("SELECT * FROM jobs WHERE id=?", [$J2]);
    t_eq([(float) $k2['invoice_value'], (float) $k2['expected_credit']], [31500.0, 21000.0], '… and gives Mumbai Sunday 1.5 on the credit only → client 31,500, credit 21,000');
    t_eq([sp_call_mults($call(), 'client')['weekoff'], sp_call_mults($call(), 'credit')['weekoff']], [1.0, 1.5], 'the call keeps both figures');
    $pdo->prepare("UPDATE calls SET credit_status='AGREED' WHERE id=?")->execute([$C]);
    sp_call_save($C, ['sp_present' => '1', 'sp_night' => '1.5', 'sp_weekoff' => '1', 'sp_holiday' => '2', 'cr_sp_night' => '3', 'cr_sp_weekoff' => '3', 'cr_sp_holiday' => '3'], $call());
    t_eq(sp_call_mults($call(), 'credit'), ['night' => 1.5, 'weekoff' => 1.5, 'holiday' => 2.0], 'once the credit is agreed, its figures are locked (a forced 3× is ignored)');
    $pdo->prepare("UPDATE jobs SET closed_flag=1 WHERE id=?")->execute([$J2]);
    $before = ops_one("SELECT invoice_value, sp_weekoff FROM jobs WHERE id=?", [$J2]);
    sp_call_save($C, ['sp_present' => '1', 'sp_night' => '1.5', 'sp_weekoff' => '2', 'sp_holiday' => '2'], $call());
    t_eq(ops_one("SELECT invoice_value, sp_weekoff FROM jobs WHERE id=?", [$J2]), $before, 'a closed deputation never changes when the call\'s figures change later');
    $q0 = sp_quote_mults($Q); setting_set('sp_holiday', '3');
    t_eq(sp_quote_mults($Q), $q0, 'changing Settings later does not touch a quotation that has its own figures');
    setting_set('sp_holiday', '');

    // ---- the screens and the rules are wired ----------------------------------------------------------
    $ops = $src('lib/ops.php');
    t_ok(strpos($ops, "inspector_day_fits((int)\$b['inspector_id'], \$d, \$myHrs, (int)(\$job['id'] ?? 0), (string)(\$b['shift'] ?? ''))") !== false, 'allocation save checks the shift and the rest');
    t_ok(strpos($ops, "\$jUnits = \$jBasis === 'MANMONTH' ? \$jMmUnits() : \$mdW;") !== false && strpos($ops, "sp_call_save((int)\$call['id'], \$b, \$call)") !== false, 'the deputation save prices special days; the call save keeps the figures');
    t_ok(strpos($src('views/ops/job_form.php'), 'name="shift"') !== false && strpos($src('views/ops/call_form.php'), 'sp_render_line(') !== false && strpos($src('views/ops/crm/quote_form.php'), 'sp_render_line(') !== false,
         'Shift buttons on the allocation form; one folded "Special days" line on the call and the quotation');
    t_ok(strpos($src('views/ops/settings.php'), 'name="sp_<?= e($k) ?>"') !== false && strpos($ops, "'SPECIAL_DAY_RATES'") !== false, 'Settings: the three starting values, every change in History');
    t_ok(strpos($src('lib/billunits.php'), "sp_day_mult(\$d, sp_shift(\$job)") !== false, 'Money: each billable day carries its multiplier and says why');
    t_ok(strpos(sp_render_line(['sp_weekoff' => 1.0], ['night' => 1.5, 'weekoff' => 1.5, 'holiday' => 2.0], 'from the quotation', true), 'data-ref="1.5"') !== false, 'the folded line compares each box with the quotation (yellow when different)');
    t_ok(strpos($src('../docs/03-object-lifecycles.md'), 'Shifts and special-day rates') !== false && strpos($src('../docs/02-permission-matrix.md'), 'sp_call_save()') !== false,
         'Docs and code agree (lifecycle, permission matrix)');
} finally {
    foreach ($prevSet as $k => $v) setting_set($k, $v);
    $_SESSION = $prevSess; if (function_exists('current_user')) current_user(true); if (function_exists('ua')) ua(true);
    foreach ($ids['job'] as $i) { $pdo->prepare("DELETE FROM job_visits WHERE job_id=?")->execute([$i]); $pdo->prepare("DELETE FROM dep_changes WHERE job_id=?")->execute([$i]); $pdo->prepare("DELETE FROM jobs WHERE id=?")->execute([$i]); }
    foreach ($ids['call'] as $i) $pdo->prepare("DELETE FROM calls WHERE id=?")->execute([$i]);
    foreach ($ids['quote'] as $i) $pdo->prepare("DELETE FROM quotations WHERE id=?")->execute([$i]);
    foreach ($ids['hol'] as $i) $pdo->prepare("DELETE FROM holidays WHERE id=?")->execute([$i]);
    foreach ($ids['ins'] as $i) $pdo->prepare("DELETE FROM inspectors WHERE id=?")->execute([$i]);
    foreach ($ids['usr'] as $i) $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$i]);
    foreach ($ids['off'] as $i) $pdo->prepare("DELETE FROM offices WHERE id=?")->execute([$i]);
    if (function_exists('office_holidays_flush')) office_holidays_flush();
}
