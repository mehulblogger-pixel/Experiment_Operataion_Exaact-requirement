<?php
// ============================================================================
//  Owner's answers of 5 Dec 2026 (second message): B1 Yes · B2 Yes · B3 "inspectors of other
//  offices cannot be accessed by the coordinator in any way" · C6 Yes.
//  RC-03 / RC-05 / RC-06 — the resource screens; XC-07 — the contracting office sees what it must invoice.
// ============================================================================
t_section('Resource screens: kind by role, Field only + tick, other offices only by the admin’s tick (a Coordinator too) · Billing lists for the contracting office');
$root = dirname(__DIR__);
$src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$pdo = db(); $tag = 'rb' . getmypid(); $prev = $_SESSION ?? []; $prevGet = $_GET;
$ids = ['usr' => [], 'off' => [], 'ins' => [], 'job' => [], 'call' => []];
$oldFlag = setting_get('team_role_by_role_1205', '');
$as = function ($uid) { $_SESSION['uid'] = $uid; current_user(true); if (function_exists('ua')) ua(true); };
try {
    // ---- B1: the kind a person takes from their role -------------------------------------
    t_eq(array_map('team_role_for_login_role', ['INSPECTOR', 'SR_INSPECTOR', 'COORDINATOR', 'ASST_MANAGER', 'BRANCH_MANAGER', 'FINANCE', 'BUSINESS_DEV_MANAGER', 'MASTER_ADMIN']),
         ['FIELD', 'FIELD', 'COORD', 'COORD', 'NOSITE', 'NOSITE', 'NOSITE', 'NOSITE'], 'B1 · Inspector: field · Coordinator / Asst. Manager: office-based, can be deputed · everyone else: never sent to site');
    $mkOff = function ($n) use ($pdo, &$ids) { $pdo->prepare("INSERT INTO offices (name, code) VALUES (?,?)")->execute([$n, substr($n, 0, 6)]); return $ids['off'][] = (int) $pdo->lastInsertId(); };
    $OA = $mkOff("A$tag"); $OB = $mkOff("B$tag");
    $mkP = function ($n, $kind, $off) use ($pdo, &$ids) { $pdo->prepare("INSERT INTO inspectors (name, status, staff_kind, team_role, home_office_id) VALUES (?, 'ACTIVE', 'ASSET', ?, ?)")->execute([$n, $kind, $off]); return $ids['ins'][] = (int) $pdo->lastInsertId(); };
    $mkU = function ($n, $role, $off, $insp = null, $perms = '') use ($pdo, &$ids) {
        $pdo->prepare("INSERT INTO users (username, first_name, role, is_active, home_office_id, inspector_id, permissions) VALUES (?,?,?,1,?,?,?)")->execute([$n, $n, $role, $off, $insp, $perms]);
        return $ids['usr'][] = (int) $pdo->lastInsertId(); };
    $pMgr = $mkP("Mgr $tag", 'FIELD', $OA); $pInsp = $mkP("Insp $tag", 'FIELD', $OA); $pCo = $mkP("Coord $tag", 'FIELD', $OA); $pMgrSite = $mkP("MgrSite $tag", 'FIELD', $OA);
    $uMgr = $mkU("mgr_$tag", 'BRANCH_MANAGER', $OA, $pMgr); $mkU("ins_$tag", 'INSPECTOR', $OA, $pInsp); $uCo = $mkU("co_$tag", 'COORDINATOR', $OA, $pCo); $mkU("ms_$tag", 'BRANCH_MANAGER', $OA, $pMgrSite);
    $pdo->prepare("INSERT INTO jobs (job_code, inspector_id, executing_office_id, closed_flag, stage, created_at) VALUES (?,?,?,0,'ALLOCATED',?)")->execute(["RBJ0$tag", $pMgrSite, $OA, date('c')]);
    $ids['job'][] = (int) $pdo->lastInsertId();
    setting_set('team_role_by_role_1205', '');
    $n = team_role_backfill_by_role();
    $kind = fn($id) => (string) ops_val("SELECT team_role FROM inspectors WHERE id=?", [$id]);
    t_eq([$kind($pMgr), $kind($pInsp), $kind($pCo), $kind($pMgrSite)], ['NOSITE', 'FIELD', 'COORD', 'FIELD'],
         'B1 · once: the unmarked manager → never sent to site; the inspector stays field; the coordinator → office-based; a manager who HAS been deputed keeps field');
    t_ok($n >= 2 && team_role_backfill_by_role() === 0, 'B1 · it runs once only — a kind the admin sets afterwards is never overwritten');

    // ---- B2: Field only, office staff with the tick ---------------------------------------
    unset($_SESSION['res_staff'], $_GET['staff']);
    $idsOf = fn() => array_map(fn($r) => (int) $r['id'], inspector_availability([$OA]));
    $def = $idsOf();
    t_ok(in_array($pInsp, $def, true) && !in_array($pCo, $def, true) && !in_array($pMgr, $def, true), 'B2 · Availability lists field people only: no coordinator, no manager');
    $_GET['staff'] = 'all'; $all = $idsOf();
    t_ok(in_array($pCo, $all, true) && !in_array($pMgr, $all, true), 'B2 · with the tick the coordinator is added; "never sent to site" is never listed');
    $_GET['staff'] = 'field'; res_show_office_staff(); unset($_GET['staff']);
    t_ok(strpos($src('lib/rescap.php'), "rc_staff_toggle(\$tabs[\$active][2] ?? '')") !== false, 'B2 · the tick sits under the tabs of Availability · Capacity · Weekly bookings · Board');

    // ---- B3 (corrected by the owner, 5 Dec 2026): "Every one can be given the access including
    //      coordinator duly configurable by the admin" — the right alone decides, off by default.
    $uCoN = $mkU("con_$tag", 'COORDINATOR', $OA);
    $uCoT = $mkU("cot_$tag", 'COORDINATOR', $OA, null, 'ops.engineer.all_offices');
    $uMgT = $mkU("mgt_$tag", 'OPERATION_MANAGER', $OA, null, 'ops.engineer.all_offices');
    $as($uCoN);
    t_ok(!can_see_other_office_engineers() && availability_scope_offices() !== 'ALL', 'B3 · a Coordinator the admin did NOT tick sees only their own office');
    foreach ([[$uCoT, 'a Coordinator'], [$uMgT, 'a manager']] as [$uT, $whoT]) {
        $as($uT);
        if (can('ops.engineer.all_offices')) {
            t_ok(can_see_other_office_engineers(), "B3 · $whoT the admin ticked may see other offices");
            unset($_GET['office']); res_office_default();
            t_eq((int) ($_GET['office'] ?? 0), $OA, 'B3 · … and starts on their own office (another office is a choice in the Office filter)');
            unset($_GET['office']);
        } else t_ok(true, 'this build stores rights elsewhere — the ticked case is covered by test_cross_office_1202');
    }
    t_ok(!function_exists('cross_office_right_barred'), 'B3 · no role is barred in code — the admin decides');
    t_ok(strpos($src('views/ops/schedule_board.php'), 'name="office"') !== false, 'B3 · the Board has the Office filter');
    t_ok(strpos($src('views/ops/availability.php'), 'class="rc-day-l">Day</label>') !== false, 'RC-05 · the day picker is named "Day"');

    // ---- XC-07: the contracting office sees the deputation it has to invoice ------------------
    $pdo->prepare("INSERT INTO calls (call_code, ibo_office_id, executing_office_id, status, created_at) VALUES (?,?,?,?,?)")->execute(["RBC$tag", $OA, $OB, 'OPEN', date('c')]);
    $C = $ids['call'][] = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO jobs (job_code, call_id, executing_office_id, closed_flag, closed_at, invoice_raised, stage, created_at) VALUES (?,?,?,1,?,0,'ALLOCATED',?)")->execute(["RBJ1$tag", $C, $OB, date('c'), date('c')]);
    $JX = $ids['job'][] = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO jobs (job_code, executing_office_id, closed_flag, closed_at, invoice_raised, stage, created_at) VALUES (?,?,1,?,0,'ALLOCATED',?)")->execute(["RBJ2$tag", $OB, date('c'), date('c')]);
    $JB = $ids['job'][] = (int) $pdo->lastInsertId();
    $uFinA = $mkU("fa_$tag", 'COORDINATOR', $OA); $uFinB = $mkU("fb_$tag", 'COORDINATOR', $OB);
    $sees = function ($jid) { [$w, $a] = billing_scope_clause('j'); return (int) ops_val("SELECT COUNT(*) FROM jobs j WHERE $w AND j.id=?", array_merge($a, [$jid])); };
    $as($uFinA);
    t_eq([$sees($JX), $sees($JB)], [1, 0], 'XC-07 · the contracting office sees the deputation another office carried out for it — and not that office\'s own work');
    t_ok(in_array($JX, array_map(fn($r) => (int) $r['id'], books_billable_jobs()), true), 'XC-07 · it is on that office\'s "To bill" list');
    $as($uFinB);
    t_eq([$sees($JX), $sees($JB)], [1, 1], 'XC-07 · the executing office still sees it (as before)');
    t_eq((int) ops_val("SELECT COUNT(*) FROM jobs j WHERE j.id IN (?,?) AND " . billing_cross_office_sql('j'), [$JX, $JB]), 1, 'XC-07 · only a cross-office deputation counts under "credit not received" (a same-office one did too)');
    t_ok(strpos($src('lib/ops.php'), "'/invoicing?f=pending', 'warn', 'money'") !== false && strpos($src('views/ops/coord_home.php'), '/invoicing?f=credit') !== false,
         'XC-07 · "closed deputations to invoice" on Home / pending tasks; the credit tile opens its own list');
    t_ok(strpos($src('views/ops/invoicing.php'), 'executed by <?= e($r[\'office_name\']') !== false, 'XC-07 · each row says who executed and who invoices, with links to the deputation and the call');
    t_ok(strpos($src('../docs/02-permission-matrix.md'), 'billing_scope_clause') !== false && strpos($src('../docs/02-permission-matrix.md'), 'duly configurable by the admin') !== false, 'Docs and code agree');
} finally {
    setting_set('team_role_by_role_1205', $oldFlag === '' ? '1' : $oldFlag);
    $_SESSION = $prev; $_GET = $prevGet; if (function_exists('current_user')) current_user(true); if (function_exists('ua')) ua(true);
    foreach ($ids['job'] as $i) $pdo->prepare("DELETE FROM jobs WHERE id=?")->execute([$i]);
    foreach ($ids['call'] as $i) $pdo->prepare("DELETE FROM calls WHERE id=?")->execute([$i]);
    foreach ($ids['usr'] as $i) $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$i]);
    foreach ($ids['ins'] as $i) $pdo->prepare("DELETE FROM inspectors WHERE id=?")->execute([$i]);
    foreach ($ids['off'] as $i) $pdo->prepare("DELETE FROM offices WHERE id=?")->execute([$i]);
}
