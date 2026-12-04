<?php
// ============================================================================
//  Owner, 29 Nov 2026 (second message):
//    H  one, two or three inspection calls a day for one engineer, hours each,
//       together at most 8; half or full man-day
//    Z  a call worth ₹0 is not allocated
//    S  every deputation closed → the call reads Completed
//    M  test copy: "e-mail sent" says "(test copy — not sent)"
//    V  vendor from the quotation; other offices' vendors by name; nearest office
//    D  discipline filter lists everyone when nobody holds the discipline
// ============================================================================
t_section('Hours a day, ₹0 calls, Completed, test-copy mail, vendor (29 Nov 2026)');
$root = dirname(__DIR__);
$src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$pdo = db(); t_as_admin();
$keepH = setting_get('day_book_hours_max', ''); $keepN = setting_get('day_book_calls_max', '');

// ---- H · settings and the day load ------------------------------------------------
setting_set('day_book_hours_max', ''); setting_set('day_book_calls_max', '');
t_eq([day_book_hours_max(), day_book_calls_max()], [8.0, 3], 'H · the owner\'s figures are the starting values: 8 h and 3 calls a day');
t_eq(job_day_hours(['day_hours' => 0]), 8.0, 'H · a deputation with no hours typed takes the whole day (as before)');
t_eq(job_day_hours(['day_hours' => 3]), 3.0, 'H · … or the hours typed');
t_eq([job_day_factor(['day_unit' => 'HALF']), job_day_factor(['day_unit' => '']), job_day_factor(['day_unit' => 'FULL'])], [0.5, 1.0, 1.0], 'H · half man-day counts 0.5, full and blank count 1');

$pdo->prepare("INSERT INTO inspectors (name, status) VALUES ('ZZH Engineer','ACTIVE')")->execute(); $ins = (int) $pdo->lastInsertId();
$d = date('Y-m-d', strtotime('+40 days'));
$mk = function ($code, $hrs) use ($pdo, $ins, $d) {
    $pdo->prepare("INSERT INTO jobs (job_code, inspector_id, scheduled_date, engagement_type, day_hours, closed_flag) VALUES (?,?,?,'SINGLE',?,0)")->execute([$code, $ins, $d, $hrs]);
    return (int) $pdo->lastInsertId();
};
try {
    $j1 = $mk('ZZH-1', 3); $j2 = $mk('ZZH-2', 3);
    $L = inspector_day_load($ins, 0)[$d] ?? null;
    t_eq([(float) ($L['hours'] ?? 0), count($L['jobs'] ?? [])], [6.0, 2], 'H · two deputations of 3 h → 6 h on that day');
    t_eq(inspector_day_fits($ins, $d, 2, 0), '', 'H · a third of 2 h fits (8 h, 3 calls)');
    t_ok(strpos(inspector_day_fits($ins, $d, 3, 0), '2 h left') !== false, 'H · a third of 3 h does not (9 h > 8 h) — and says 2 h are left');
    $j3 = $mk('ZZH-3', 2);
    t_ok(strpos(inspector_day_fits($ins, $d, 0.5, 0) . '', 'at most 3 a day') !== false, 'H · a fourth call is refused even when the hours would fit');
    t_eq(inspector_day_fits($ins, $d, 2, $j3), '', 'H · editing one of them counts the others only (6 h + its own 2 h)');
    setting_set('day_book_calls_max', '4'); setting_set('day_book_hours_max', '10');
    t_eq(inspector_day_fits(9999999, $d, 3, 0), '', 'H · a free engineer always fits');
    t_ok(inspector_day_fits($ins, $d, 2, 0) === '', 'H · both limits are settings (10 h, 4 calls here)');
} finally {
    setting_set('day_book_hours_max', $keepH); setting_set('day_book_calls_max', $keepN);
    $pdo->prepare("DELETE FROM jobs WHERE inspector_id=?")->execute([$ins]);
    $pdo->prepare("DELETE FROM inspectors WHERE id=?")->execute([$ins]);
}
$ops = $src('lib/ops.php');
t_ok(strpos($ops, "\$why = function_exists('inspector_day_fits') ? inspector_day_fits((int)\$b['inspector_id'], \$d, \$myHrs, (int)(\$job['id'] ?? 0), (string)(\$b['shift'] ?? '')) : '';") !== false,   // + the shift (owner, 4 Dec 2026)
     'H · allocation saves only when the day still has room (server check)');
t_ok(strpos($ops, "\$mdQty = max(1, count(\$jdates)) * (function_exists('job_day_factor') ? job_day_factor(\$b) : 1);") !== false, 'H · a half man-day deputation is priced at 0.5 × rate a day');
t_ok(strpos($src('lib/billunits.php'), "'qty' => \$f, 'unit' => 'man-day', 'rate' => \$rate, 'amount' => round(\$f * \$rate, 2)") !== false, 'H · … and billed at 0.5 a day');
t_eq(job_mandays(['inspection_start_date' => '2026-12-01', 'inspection_end_date' => '2026-12-02', 'day_unit' => 'HALF']), 1.0, 'H · two half man-days = 1 man-day');
$jf = $src('views/ops/job_form.php');
t_ok(strpos($jf, 'name="day_hours"') !== false && strpos($jf, 'name="day_unit"') !== false, 'H · the allocation form asks the hours a day and full / half man-day');
t_ok(strpos($src('views/ops/settings.php'), 'name="day_book_hours_max"') !== false && strpos($src('views/ops/settings.php'), 'name="day_book_calls_max"') !== false, 'H · Settings shows both limits');

// ---- Z · ₹0 call ---------------------------------------------------------------------
t_ok(call_value_missing(['billable_rate' => 0, 'billable_value' => 0]) && !call_value_missing(['billable_rate' => 8000]) && !call_value_missing(['billable_value' => 500]),
     'Z · a call with no rate and no value is worth ₹0');
t_ok(strpos($ops, "if (\$call && !\$job && function_exists('call_value_missing') && call_value_missing(\$call)) {") !== false, 'Z · a ₹0 call is not allocated (a deputation already made is untouched)');

// ---- S · Completed -----------------------------------------------------------------------
$pdo->prepare("INSERT INTO calls (call_code, status, created_at) VALUES ('ZZS-1','ALLOCATED',?)")->execute([date('c')]); $cid = (int) $pdo->lastInsertId();
try {
    $pdo->prepare("INSERT INTO jobs (job_code, call_id, closed_flag) VALUES ('ZZS-J1',?,1)")->execute([$cid]);
    $pdo->prepare("INSERT INTO jobs (job_code, call_id, closed_flag) VALUES ('ZZS-J2',?,0)")->execute([$cid]);
    $c = ops_one("SELECT * FROM calls WHERE id=?", [$cid]);
    t_eq(tosrm_call_status($c), 'ASSIGNED', 'S · one deputation still open → Assigned');
    $pdo->prepare("UPDATE jobs SET closed_flag=1 WHERE call_id=?")->execute([$cid]);
    t_eq(tosrm_call_status($c), 'COMPLETED', 'S · every deputation closed → Completed, by itself');
    t_eq((string) ops_val("SELECT " . opk_status_sql('c') . " FROM calls c WHERE c.id=?", [$cid]), 'COMPLETED', 'S · the register reads the same');
    $c['op_status'] = 'ON_HOLD'; t_eq(tosrm_call_status($c), 'ON_HOLD', 'S · a call put On hold stays On hold');
    $c['op_status'] = 'SCHEDULED'; t_eq(tosrm_call_status($c), 'COMPLETED', 'S · a status picked by hand before Completed moves on');
} finally {
    $pdo->prepare("DELETE FROM jobs WHERE call_id=?")->execute([$cid]);
    $pdo->prepare("DELETE FROM calls WHERE id=?")->execute([$cid]);
}

// ---- M · test-copy mail wording ----------------------------------------------------------
$keepFlash = $_SESSION['flash'] ?? null; $_SESSION['flash'] = [];
$_SESSION['APP_MAIL_HELD'] = 1;
flash('JOB-1 allocated. Assignment email sent to the inspection engineer.'); flash('Saved.'); flash('e-mail could not be sent now');
t_eq(array_column(take_flash(), 'text'), ['JOB-1 allocated. Assignment email sent to the inspection engineer. (test copy — not sent)', 'Saved.', 'e-mail could not be sent now'],
     'M · "e-mail sent" says "(test copy — not sent)" when the request held one back; other messages unchanged');
unset($GLOBALS['APP_MAIL_HELD'], $_SESSION['APP_MAIL_HELD']);
flash('JOB-1 allocated. Assignment email sent to the inspection engineer.');
t_eq(array_column(take_flash(), 'text'), ['JOB-1 allocated. Assignment email sent to the inspection engineer.'], 'M · nothing held back (the live site) → unchanged');
t_ok(strpos($src('lib/ops.php'), "\$_SESSION['APP_MAIL_HELD'] = 1;") !== false, 'M · only a mail actually held back on a test copy marks it');
$_SESSION['flash'] = $keepFlash ?? [];

// ---- V · vendor ------------------------------------------------------------------------------
t_ok(strpos($ops, "'vendors' => vendors_for_call()") !== false && function_exists('vendors_for_call'), 'V · the call\'s vendor box lists other offices\' vendors by name too');
t_ok(strpos($ops, "'vendor_id'        => \$qv = ") !== false, 'V · the quotation\'s vendor comes to the call');
$cf = $src('views/ops/call_form.php');
t_ok(strpos($cf, 'data-office="<?= (int)($v[\'home_branch_id\'] ?? 0) ?>"') !== false && strpos($cf, "Filled from the vendor\\'s nearest executing office") !== false,
     'V · picking a vendor fills the executing office with its nearest office (new call, not chosen by hand)');
t_ok(strpos($src('views/form.php'), "'Nearest executing'") !== false, 'V · a vendor\'s office is called "Nearest executing office"');

// ---- D · discipline filter ---------------------------------------------------------------------
t_ok(strpos($jf, 'var showAll = box.checked || (want && holders === 0);') !== false, 'D · nobody holds the discipline → everyone is listed, with a note');

$doc = (string) file_get_contents(dirname($root) . '/docs/02-permission-matrix.md');
t_ok(strpos($doc, '19ab9.') !== false, 'docs/02 records these answers');
t_ok(strpos((string) file_get_contents(dirname($root) . '/docs/03-object-lifecycles.md'), 'Completed by itself (owner, 29 Nov 2026') !== false, 'docs/03 records Completed by itself');
if (function_exists('t_as_nobody')) t_as_nobody();
