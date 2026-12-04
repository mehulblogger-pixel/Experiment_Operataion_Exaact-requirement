<?php
// ============================================================================
//  Call register (owner, 4 Dec 2026 — picture 2m223KMK v2, "Yes proceed"): one colour per
//  call worked out from what is already recorded (no new status), "Waiting with" + days,
//  the next step (never typed), the inspection dates, "Completed on", "N days late" as a
//  tag (not a colour), Show 10 … 100 remembered per person, the way in from the
//  Operations home and the menu, and "Weekly bookings" (was "Register").
// ============================================================================
t_section('Call register — colours, waiting with, dates, late tag, page size, ways in');
$root = dirname(__DIR__);
$src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$pdo = db(); $tag = 'cr' . getmypid();
$ids = ['off' => [], 'call' => [], 'job' => [], 'ins' => []];
$T = date('Y-m-d'); $d = fn($n) => date('Y-m-d', strtotime("$n day"));
try {
    $mkO = function ($c) use ($pdo, &$ids, $tag) { $pdo->prepare("INSERT INTO offices (code, name, city) VALUES (?,?,?)")->execute([$c . substr($tag, -3), "$c $tag", $c]); return $ids['off'][] = (int) $pdo->lastInsertId(); };
    $A = $mkO('RA'); $B = $mkO('RB');
    $pdo->prepare("INSERT INTO inspectors (name, emp_code, status, home_office_id, staff_kind, team_role) VALUES (?,?,'ACTIVE',?,'ASSET','FIELD')")->execute(["Eng $tag", 'R1', $A]); $E = $ids['ins'][] = (int) $pdo->lastInsertId();
    $mkCall = function ($code, $exe, array $x = []) use ($pdo, &$ids, $A) {
        $f = array_merge(['call_code' => $code, 'ibo_office_id' => $A, 'contracting_office_id' => $A, 'executing_office_id' => $exe, 'status' => $exe && $exe !== $A ? 'FORWARDED' : 'OPEN',
              'engagement_type' => 'SINGLE', 'call_received_date' => date('Y-m-d', strtotime('-5 day')), 'created_at' => date('c')], $x);
        $pdo->prepare("INSERT INTO calls (" . implode(',', array_keys($f)) . ") VALUES (" . implode(',', array_fill(0, count($f), '?')) . ")")->execute(array_values($f));
        return $ids['call'][] = (int) $pdo->lastInsertId();
    };
    $mkJob = function ($call, $start, $end, array $x = []) use ($pdo, &$ids, $E, $A) {
        $dates = []; for ($t = strtotime($start); $t <= strtotime($end); $t += 86400) $dates[] = date('Y-m-d', $t);
        $f = array_merge(['job_code' => 'RJ' . count($ids['job']) . getmypid(), 'call_id' => $call, 'executing_office_id' => $A, 'inspector_id' => $E, 'engagement_type' => 'MULTIPLE',
              'scheduled_date' => $start, 'inspection_start_date' => $start, 'inspection_end_date' => $end, 'inspection_dates' => implode(',', $dates),
              'closed_flag' => 0, 'stage' => 'ALLOCATED', 'created_at' => date('c')], $x);
        $pdo->prepare("INSERT INTO jobs (" . implode(',', array_keys($f)) . ") VALUES (" . implode(',', array_fill(0, count($f), '?')) . ")")->execute(array_values($f));
        return $ids['job'][] = (int) $pdo->lastInsertId();
    };
    $c1 = $mkCall("C1-$tag", $A);                                                    // nobody on it, our own office
    $c2 = $mkCall("C2-$tag", $B, ['forwarded_at' => $d(-3) . 'T10:00:00']);           // forwarded to B, nobody on it
    $c3 = $mkCall("C3-$tag", $A); $mkJob($c3, $d(5), $d(7));                          // starts in 5 days
    $c4 = $mkCall("C4-$tag", $A); $mkJob($c4, $d(-1), $d(1));                         // day 2 of 3
    $c5 = $mkCall("C5-$tag", $A, ['inspection_required_date' => $d(-4)]); $mkJob($c5, $d(-6), $d(-2));   // over, not closed, 4 days late
    $c6 = $mkCall("C6-$tag", $A); $mkJob($c6, $d(-9), $d(-8), ['closed_flag' => 1, 'closed_at' => $d(-6) . 'T12:00:00', 'report_approval' => 'PENDING']);
    $c7 = $mkCall("C7-$tag", $A); $mkJob($c7, $d(-9), $d(-8), ['closed_flag' => 1, 'closed_at' => $d(-1) . 'T12:00:00', 'report_approval' => 'APPROVED']);
    $c8 = $mkCall("C8-$tag", $A, ['op_status' => 'ON_HOLD']);
    $c9 = $mkCall("C9-$tag", $A); $mkJob($c9, $d(-9), $d(-8), ['closed_flag' => 1, 'closed_at' => $d(-2) . 'T09:00:00', 'report_approval' => '']);   // no report needed

    $stage = fn($id) => (string) ops_val("SELECT " . opk_stage_sql('c') . " FROM calls c WHERE c.id=?", [$id]);
    t_eq(array_map($stage, [$c1, $c2, $c3, $c4, $c5, $c6, $c7, $c8, $c9]),
         ['WAIT_CONTRACT', 'WAIT_EXEC', 'SCHEDULED', 'RUNNING', 'TO_CLOSE', 'SIGNOFF', 'CLOSED', 'HOLD', 'CLOSED'],
         'each call gets its colour: waiting (contracting / executing), scheduled, running, to close, report sign-off, closed, on hold; no report needed = closed');

    //  What the row says beyond its colour — read exactly as the register reads it.
    $facts = function ($id) use ($pdo) {
        $c = ops_one("SELECT c.*, " . opk_stage_sql('c') . " opk_stage, " . opk_status_sql('c') . " opk_status, eo.name exec_office_name, io2.name ibo_office_name
                      FROM calls c LEFT JOIN offices eo ON eo.id=c.executing_office_id LEFT JOIN offices io2 ON io2.id=c.ibo_office_id WHERE c.id=?", [$id]);
        return call_reg_facts($c, ops_all("SELECT * FROM jobs WHERE call_id=?", [$id]));
    };
    $f1 = $facts($c1); $f2 = $facts($c2); $f4 = $facts($c4); $f5 = $facts($c5); $f6 = $facts($c6); $f7 = $facts($c7); $f3 = $facts($c3);
    t_eq([$f1['with'], $f1['since'], $f1['next']], ["RA $tag", 5, 'allocate engineer'], 'waiting with our own office for 5 days (since received) — next: allocate engineer');
    t_eq([$f2['with'], $f2['since'], $f2['next']], ["RB $tag", 3, 'allocate engineer'], 'forwarded to the other office 3 days ago — waiting with that office, next: allocate engineer');
    t_eq([$f3['start'], $f3['end'], $f3['days'], $f3['with']], [$d(5), $d(7), 3, ''], 'scheduled: the dates and their number; nobody is waited on');
    t_eq([$f4['day_now'], $f4['days']], [2, 3], 'running: day 2 of 3');
    t_eq([$f5['since'], $f5['next'], $f5['late']], [2, 'close deputation', 4], 'to close: 2 days since the last day; next: close deputation; 4 days late (a tag, not a colour)');
    t_eq([$f6['since'], $f6['next'], $f6['completed'], $f6['late']], [6, 'sign off report', '', null], 'report sign-off: 6 days since it was closed; never "late"; not yet "completed"');
    t_eq([$f7['completed'], $f7['with']], [$d(-1), ''], 'closed: "Completed on" is the day the last deputation was closed');

    //  Wiring: the register pages, counts every colour, offers the Excel, and is reachable.
    $ops = $src('lib/ops.php'); $v = $src('views/ops/calls.php');
    t_ok(strpos($ops, '$perSizes = range(10, 100, 10);') !== false && strpos($ops, "dt_pref_set('dt.calls.per'") !== false, 'Show 10 / 20 / … / 100 calls, remembered for each person');
    t_ok(strpos($ops, 'GROUP BY st') !== false && strpos($ops, "\$limitSql = \$exporting ? ''") !== false, 'the colours count every call under the search; the Excel takes every row, not one page');
    t_ok(strpos($v, 'class="stg-chips"') !== false && strpos($v, 'href="/calls?f=wo_overdue"') !== false && strpos($v, "'export'=>'xlsx'") !== false, 'colour chips, the Overdue chip and Excel on the register');
    t_ok(strpos($src('assets/css/app.css'), '.stg-chips{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:8px}') !== false, 'phone: the chips sit in a neat two-column grid (never sideways scrolling)');
    t_ok(substr(call_register_label(), -9) === ' register', 'the menu and the page say "… register" in the company\'s own word');
    t_ok(strpos($src('views/ops/operations_home.php'), "'<a class=\"sxw-bt\" href=\"/calls\">'") !== false, 'the Operations home has a button straight to the register');
    t_eq(area_bn_look('/schedule-register', 'x')[0], 'Weekly bookings', 'the weekly demand / booked / free tab is "Weekly bookings" (was "Register")');
    t_ok(strpos($src('../docs/04-flows/coordinator.md'), '**Call register (owner, 4 Dec 2026') !== false && strpos($src('../docs/03-object-lifecycles.md'), 'Call register colours') !== false,
         'Docs and code agree (coordinator flow, lifecycles: colours are read, not a new status)');
} finally {
    foreach ($ids['job'] as $i) $pdo->prepare("DELETE FROM jobs WHERE id=?")->execute([$i]);
    foreach ($ids['call'] as $i) $pdo->prepare("DELETE FROM calls WHERE id=?")->execute([$i]);
    foreach ($ids['ins'] as $i) $pdo->prepare("DELETE FROM inspectors WHERE id=?")->execute([$i]);
    foreach ($ids['off'] as $i) $pdo->prepare("DELETE FROM offices WHERE id=?")->execute([$i]);
}
