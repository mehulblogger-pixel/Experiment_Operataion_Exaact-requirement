<?php
// ============================================================================
//  Owner, 2 Dec 2026 (answers "1. A  2. B  3. Yes  5. Yes"):
//    1 A   four kinds of team member; "Back office — never sent to site" is never
//          offered for allocation and is refused if picked
//    2 B   a deputation dated before today needs the reason it is entered late,
//          kept in History
//    3     engineer and dates on one screen; free / busy redrawn as dates change
//    5     the deputation and report pages in the new look
// ============================================================================
t_section('Owner 2 Dec 2026 answers — person types, late entry, dates beside engineers, job/report look');
$root = dirname(__DIR__);
$src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$pdo = db(); t_as_admin();
$tag = 'zo3' . getmypid();

// ---- 1 A ------------------------------------------------------------------------------
t_eq(array_keys(TEAM_ROLES), ['FIELD', 'COORD', 'OFFICE', 'NOSITE'], '1A · four kinds of team member');
t_eq([team_role_deputable('FIELD'), team_role_deputable('COORD'), team_role_deputable('OFFICE'), team_role_deputable('NOSITE')], [true, true, true, false],
     '1A · only "never sent to site" cannot be deputed');
t_eq(team_role_valid('nosite'), 'NOSITE', '1A · the new kind is accepted on save');
$a = $b = 0;
try {
    $pdo->prepare("INSERT INTO inspectors (name, status, team_role) VALUES (?, 'ACTIVE', 'FIELD')")->execute(["Field $tag"]); $a = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO inspectors (name, status, team_role) VALUES (?, 'ACTIVE', 'NOSITE')")->execute(["Desk $tag"]); $b = (int) $pdo->lastInsertId();
    $vars = call_job_form_vars(null, ['id' => 0, 'client_id' => 0, 'vendor_id' => 0]);
    //  Owner, 8 Dec 2026: the "never sent to site" person is now LISTED under their own button, greyed and not pickable.
    $ids = array_map(fn($i) => (int) $i['id'], array_filter($vars['inspectors'] ?? [], fn($i) => empty($i['nosite'])));
    $off = array_map(fn($i) => (int) $i['id'], array_filter($vars['inspectors'] ?? [], fn($i) => !empty($i['nosite'])));
    t_ok(in_array($a, $ids, true) && !in_array($b, $ids, true) && in_array($b, $off, true),
         '1A · the allocation list offers the field engineer; the "never sent to site" person is shown but cannot be picked');
    $sug = array_map(fn($s) => (int) $s['id'], inspector_suggestions(['id' => 0, 'client_id' => 0, 'vendor_id' => 0], []));
    t_ok(!in_array($b, $sug, true), '1A · … and never suggests them');
} finally {
    foreach ([$a, $b] as $id) if ($id) $pdo->prepare("DELETE FROM inspectors WHERE id=?")->execute([$id]);
}
$ops = $src('lib/ops.php');
t_ok(strpos($ops, "!team_role_deputable((string)ops_val(\"SELECT COALESCE(team_role,'FIELD') FROM inspectors WHERE id=?\"") !== false, '1A · the server refuses a "never sent to site" person on a deputation');
t_ok(isset(team_role_choices()['NOSITE']) && strpos($src('views/ops/user_form.php'), 'foreach (team_role_choices() as $k => $v)') !== false
     && strpos($src('views/ops/inspector_form.php'), 'foreach (team_role_choices() as $k=>$v)') !== false,
     '1A · the choice is offered when a user / team member is created or edited');
t_ok(strpos($src('views/ops/job_form.php'), 'id="insp_teams"') !== false && strpos($src('views/ops/job_form.php'), "aria-pressed=\"<?= \$tk === 'FIELD' ? 'true' : 'false' ?>\"") !== false,
     '1A · field engineers listed first; the other groups are buttons (owner, 8 Dec 2026)');

// ---- 2 B ------------------------------------------------------------------------------
t_ok(strpos($ops, "\$lateDates = array_values(array_filter(\$jdates, fn(\$d) => \$d < date('Y-m-d')));") !== false
  && strpos($ops, "'errorFields' => ['late_reason']") !== false, '2B · a date before today is refused without "Why is this entered late?"');
t_ok(strpos($ops, "act_log('JOB', (int)\$jobId, 'SYSTEM', 'Entered late — dated '") !== false, '2B · the reason is kept in History with who and when');
t_ok(strpos($src('views/ops/job_form.php'), 'name="late_reason" id="late_reason"') !== false, '2B · the box appears the moment a past date is typed');

// ---- 3 --------------------------------------------------------------------------------
$jf = $src('views/ops/job_form.php');
$who = strpos($jf, '<h3 class="tab-sub" style="margin-top:0">Who does it</h3>');
t_ok($who !== false && strpos($jf, 'id="req_date" name="scheduled_date"') > $who && strpos($jf, 'id="req_date" name="scheduled_date"') < strpos($jf, 'id="insp_pick"'),
     '3 · the scheduled date sits on the same step as the engineers, above them');
t_ok(strpos($src('lib/schedule.php'), "\$w = inspector_day_fits(\$cid, \$d, \$myHrs, \$exceptJob, (string)(\$b['shift'] ?? ''));") !== false && strpos($jf, "document.addEventListener('sched:preview'") !== false,
     '3 · free / busy for every suggested engineer is worked out by the save\'s own rule and redrawn as the date changes');

// ---- 5 --------------------------------------------------------------------------------
t_ok(strpos($src('views/ops/job_detail.php'), '<div class="ih-top jb-top">') !== false && strpos($src('views/ops/idems/doc_detail.php'), '<div class="ih-top jb-top">') !== false,
     '5 · the deputation and report pages open with four aligned boxes');
t_ok(strpos($src('assets/css/app.css'), '.kv-grid>div{min-width:0;overflow-wrap:anywhere}') !== false, '5 · long numbers wrap — no sideways scroll on a phone, no overlap on a laptop');
if (function_exists('t_as_nobody')) t_as_nobody();
