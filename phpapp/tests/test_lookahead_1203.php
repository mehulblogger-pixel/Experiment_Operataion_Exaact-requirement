<?php
// ============================================================================
//  Owner, 3 Dec 2026 — answer 4 A, "30 days is ok": how far ahead Availability
//  reads each person's calendar is a company setting (Settings → Display & terms),
//  starting at 30 days, 1–365, every change in History. One number for both the
//  Availability cards ("Free for the next N days") and the board's "Who is free on
//  a date" check, so the two always agree.
// ============================================================================
t_section('Owner 3 Dec 2026 — Availability look-ahead is a setting (starts at 30 days)');
$root = dirname(__DIR__);
$src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
if (!function_exists('view')) { function view($tpl, $data = []) { $GLOBALS['__nv'] = $data; $GLOBALS['__nv_tpl'] = $tpl; } }
$pdo = db();
$tag = 'la' . getmypid();
$prevSess = $_SESSION ?? []; $prevGet = $_GET; $prevPost = $_POST; $prevReq = $_REQUEST;
$prevAh = (string) setting_get('availability_lookahead_days', '');
$ids = ['usr' => [], 'ins' => [], 'off' => []];
if (function_exists('sched_migrate')) sched_migrate();

try {
    // ---- the setting itself --------------------------------------------------------------
    setting_set('availability_lookahead_days', '');
    t_eq(rc_lookahead_days(), 30, 'Starts at 30 days (owner: "30 days is ok")');
    setting_set('availability_lookahead_days', '60');
    t_eq(rc_lookahead_days(), 60, 'A saved number is used (60)');
    foreach (['0', '366', '-5', 'abc'] as $bad) { setting_set('availability_lookahead_days', $bad); t_eq(rc_lookahead_days(), 30, "An impossible value ($bad) falls back to 30"); }

    // ---- fixtures: one office, one coordinator, two field engineers -------------------------
    $pdo->prepare("INSERT INTO offices (code, name, city) VALUES (?,?,?)")->execute(['LA' . substr($tag, -3), "LA Office $tag", 'Vadodara']);
    $O = $ids['off'][] = (int) $pdo->lastInsertId();
    $mkIns = function ($name) use ($pdo, &$ids, $O) {
        $pdo->prepare("INSERT INTO inspectors (name, emp_code, status, home_office_id, staff_kind, team_role) VALUES (?,?,?,?,?,?)")->execute([$name, 'L' . count($ids['ins']), 'ACTIVE', $O, 'ASSET', 'FIELD']);
        return $ids['ins'][] = (int) $pdo->lastInsertId();
    };
    $Free = $mkIns("LA Free $tag"); $Busy = $mkIns("LA Busy $tag");
    $today = date('Y-m-d');
    $d = fn($n) => date('Y-m-d', strtotime($today . " +$n days"));
    //  Busy is on leave on day 20 only — inside a 30-day look-ahead, outside a 10-day one.
    $pdo->prepare("INSERT INTO inspector_day_status (inspector_id, day, status, note, set_by, created_at) VALUES (?,?,?,?,?,?)")->execute([$Busy, $d(20), 'LEAVE', 'la', 'test', date('c')]);
    $pdo->prepare("INSERT INTO users (username, first_name, role, is_active, home_office_id) VALUES (?,?,?,1,?)")->execute(["co_$tag", "co_$tag", 'COORDINATOR', $O]);
    $co = $ids['usr'][] = (int) $pdo->lastInsertId();
    $_SESSION['uid'] = $co; current_user(true); ua(true);

    // ---- Availability cards follow the setting ----------------------------------------------
    setting_set('availability_lookahead_days', '30');
    $w = rc_person_windows([['id' => $Free], ['id' => $Busy]], [$O], $today);
    t_eq([$w[$Free]['horizon'], rc_window_text($w[$Free])], [30, 'Free for the next 30 days'], 'Card · nothing booked in 30 days → "Free for the next 30 days"');
    t_ok(strpos(rc_window_text($w[$Busy]), 'busy from ' . fdate($d(20))) !== false, 'Card · leave on day 20 is inside 30 days → "Free till … · busy from ' . fdate($d(20)) . '"');
    setting_set('availability_lookahead_days', '10');
    $w = rc_person_windows([['id' => $Free], ['id' => $Busy]], [$O], $today);
    t_eq([rc_window_text($w[$Free]), rc_window_text($w[$Busy])], ['Free for the next 10 days', 'Free for the next 10 days'], 'Card · at 10 days the leave on day 20 is beyond the look-ahead');

    // ---- "Who is free on a date" uses the same number ---------------------------------------
    $check = function ($days) {
        $_GET = ['day' => date('Y-m-d'), 'check_from' => date('Y-m-d'), 'check_days' => (string) $days]; $_REQUEST = $_GET; $_POST = [];
        $GLOBALS['__nv'] = null; ops_inspector_availability('GET');
        $rows = $GLOBALS['__nv']['check']['rows'] ?? [];
        $out = []; foreach ($rows as $r) $out[(int) $r['id']] = $r; return [$out, $GLOBALS['__nv']['check'] ?? null];
    };
    setting_set('availability_lookahead_days', '30');
    [$rows] = $check(1);
    t_eq([$rows[$Free]['win']['run'] ?? null, $rows[$Busy]['win']['next_busy'] ?? null], [30, $d(20)], 'Who is free on a date · reads 30 days ahead and sees the leave on day 20');
    setting_set('availability_lookahead_days', '10');
    [$rows] = $check(1);
    t_eq([$rows[$Free]['win']['run'] ?? null, $rows[$Busy]['win']['next_busy'] ?? null], [10, ''], 'Who is free on a date · at 10 days it reads 10 days, the same as the cards');
    //  Edge: a run asked for longer than the look-ahead is still checked in full.
    setting_set('availability_lookahead_days', '5');
    [$rows, $c] = $check(25);
    t_ok($c && count($c['span']) === 25 && !empty($rows[$Free]['covers']) && empty($rows[$Busy]['covers']),
         'Edge · asking for 25 days with a 5-day look-ahead still checks all 25 (the leave on day 20 stops Busy)');

    // ---- Settings → Display & terms: the field, the 1–365 rule, History ---------------------
    $view = $src('views/ops/settings.php');
    t_ok(strpos($view, 'name="availability_lookahead_days" min="1" max="365" required value="<?= (int) rc_lookahead_days() ?>"') !== false, 'Settings · "Availability looks ahead [ N ] days" on Display & terms');
    $ops = $src('lib/ops.php');
    t_ok(strpos($ops, "if (\$ah < 1 || \$ah > 365) flash('Availability look-ahead not changed: pick a number of days between 1 and 365") !== false
      && strpos($ops, "idems_log('setting', 0, 'AVAILABILITY_LOOKAHEAD', ['field' => 'availability_lookahead_days', 'old' => \$oldAh, 'new' => \$ah])") !== false,
         'Settings · 0 or 400 is refused with the reason; every change is kept in History (old → new)');
    t_ok(strpos($ops, "ops_require(can('settings.manage'), 'Only admins can change settings.')") !== false, 'Settings · saved by the same people as the rest of Settings — no new right');
    t_ok(strpos($src('views/ops/availability.php'), 'Looks ahead <?= (int) rc_lookahead_days() ?> days') !== false && strpos($src('lib/workforce.php'), "+45 days") === false,
         'No 45 typed anywhere: the note and the check both read the setting');
    t_ok(strpos($src('../docs/02-permission-matrix.md'), 'availability_lookahead_days') !== false, 'Docs and code agree (permission matrix ¹⁵ᶜ)');
} finally {
    setting_set('availability_lookahead_days', $prevAh);
    $_SESSION = $prevSess; $_GET = $prevGet; $_POST = $prevPost; $_REQUEST = $prevReq;
    if (function_exists('current_user')) current_user(true); if (function_exists('ua')) ua(true);
    foreach ($ids['ins'] as $i) { $pdo->prepare("DELETE FROM inspector_day_status WHERE inspector_id=?")->execute([$i]); $pdo->prepare("DELETE FROM inspectors WHERE id=?")->execute([$i]); }
    foreach ($ids['usr'] as $i) $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$i]);
    foreach ($ids['off'] as $i) $pdo->prepare("DELETE FROM offices WHERE id=?")->execute([$i]);
}
