<?php
// ============================================================================
//  Owner's test results of 6 Dec 2026 on 2026.11.43, and the answers that followed:
//   3 — "Seen" only to the Coordinator and the engineer (Operation / Branch Manager by a setting, off);
//       Hold / Resume / Cancel by Coordinators or Assistant Managers only; the Master Admin too, and
//       the Master Admin may give it to anyone (answer 3: "that can even be delegated").
//   5 — real Resume buttons (call page and deputation page); the register: separate On hold and
//       Cancelled chips, office / month / From–To filters, and "You are seeing: …".
//  15 — a lead or deal that cannot be deleted says why instead of offering a button.
//  16 — the portal invitation is e-mailed.
// ============================================================================
t_section('Owner results 6 Dec — who holds, who is told, Resume buttons, register filters, delete reason, portal invite e-mail');
$root = dirname(__DIR__); $src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$pdo = db(); $tag = 'oc' . getmypid(); $prev = $_SESSION ?? [];
$ids = ['usr' => [], 'off' => [], 'call' => [], 'job' => [], 'ins' => [], 'bp' => []];
tosrm_migrate(); tosrm_migrate_b(); cc_migrate();
$oldSet = setting_get('cc_tell_managers', '0');
try {
    // ---- 3 · who holds: the right and the roles ---------------------------------------------
    t_ok(isset(PERMISSIONS['ops.call.hold']), 'there is one named right "Hold, resume or cancel"');
    $has = fn($role) => in_array('ops.call.hold', role_defaults($role)['perms'], true);
    t_ok($has('COORDINATOR') && $has('ASST_MANAGER'), 'Coordinator and Assistant Manager hold it');
    t_ok(!$has('OPERATION_MANAGER') && !$has('BRANCH_MANAGER') && !$has('BUSINESS_DIRECTOR') && !$has('ADMIN') && !$has('SBU_HEAD'),
         '… the Operation Manager, Branch Manager, Director, SBU Head and company Admin do not');
    t_ok(isset(access_owner_grants()['CALL-HOLD-SWITCH-2026-12-06']), '… and it reaches roles that were customised and saved before');

    $mkO = function ($c) use ($pdo, &$ids, $tag) { $pdo->prepare("INSERT INTO offices (code, name, city) VALUES (?,?,?)")->execute([$c . substr($tag, -3), "$c $tag", $c]); return $ids['off'][] = (int) $pdo->lastInsertId(); };
    $OA = $mkO('OA'); $OB = $mkO('OB');
    $mkI = function ($n, $off) use ($pdo, &$ids) { $pdo->prepare("INSERT INTO inspectors (name, emp_code, status, home_office_id, staff_kind, team_role) VALUES (?,?,?,?,?,?)")->execute([$n, 'O' . count($ids['ins']) . getmypid(), 'ACTIVE', $off, 'ASSET', 'FIELD']); return $ids['ins'][] = (int) $pdo->lastInsertId(); };
    $mkU = function ($n, $role, $off, $ins = null, $perms = '') use ($pdo, &$ids) { $pdo->prepare("INSERT INTO users (username, first_name, last_name, role, is_active, home_office_id, inspector_id, email, permissions) VALUES (?,?,?,?,1,?,?,?,?)")->execute([$n, $n, '', $role, $off, $ins, $n . '@example.test', $perms]); return $ids['usr'][] = (int) $pdo->lastInsertId(); };
    $as = function ($uid) { $_SESSION['uid'] = $uid; current_user(true); ua(true); };
    $ravi = $mkI("Ravi $tag", $OB);
    $cA  = $mkU("ocCA_$tag", 'COORDINATOR', $OA);  $amA = $mkU("ocAMA_$tag", 'ASST_MANAGER', $OA);
    $cB  = $mkU("ocCB_$tag", 'COORDINATOR', $OB);  $amB = $mkU("ocAMB_$tag", 'ASST_MANAGER', $OB);
    $omB = $mkU("ocOMB_$tag", 'OPERATION_MANAGER', $OB); $bmB = $mkU("ocBMB_$tag", 'BRANCH_MANAGER', $OB);
    $omA = $mkU("ocOMA_$tag", 'OPERATION_MANAGER', $OA);
    $dir = $mkU("ocDIR_$tag", 'BUSINESS_DIRECTOR', $OA);
    $eng = $mkU("ocENG_$tag", 'INSPECTOR', $OB, $ravi);
    //  The Master Admin gives the right to one Operation Manager (a per-person tick in Who can do what).
    $omDel = $mkU("ocOMD_$tag", 'OPERATION_MANAGER', $OA, null,
                  perm_diff_from(array_values(array_unique(array_merge(role_perms('OPERATION_MANAGER'), ['ops.call.hold']))), 'OPERATION_MANAGER'));
    $pdo->prepare("INSERT INTO business_partners (legal_name, display_name) VALUES (?,?)")->execute(["Client $tag", "Client $tag"]); $cl = $ids['bp'][] = (int) $pdo->lastInsertId();
    $d3 = date('Y-m-d', strtotime('+3 day'));
    $mkC = function ($d) use ($pdo, &$ids, $tag, $cl, $OA, $OB) {
        $pdo->prepare("INSERT INTO calls (call_code, client_id, ibo_office_id, contracting_office_id, executing_office_id, status, op_status, inspection_required_date, call_received_date, billable_rate, billable_value, created_at) VALUES (?,?,?,?,?,'OPEN','SCHEDULED',?,?,8000,8000,?)")
            ->execute(['OC' . count($ids['call']) . "-$tag", $cl, $OA, $OA, $OB, $d, date('Y-m-d'), date('c')]); return $ids['call'][] = (int) $pdo->lastInsertId(); };
    $mkJ = function ($call, $d, $by) use ($pdo, &$ids, $tag, $ravi, $OA, $OB) {
        $pdo->prepare("INSERT INTO jobs (job_code, call_id, executing_office_id, contracting_office_id, inspector_id, scheduled_date, inspection_start_date, inspection_end_date, inspection_dates, closed_flag, stage, created_by, created_at) VALUES (?,?,?,?,?,?,?,?,?,0,'ALLOCATED',?,?)")
            ->execute(['OCJ' . count($ids['job']) . "-$tag", $call, $OB, $OA, $ravi, $d, $d, $d, $d, $by, date('c')]);
        $id = $ids['job'][] = (int) $pdo->lastInsertId(); if (function_exists('job_visits_sync')) job_visits_sync($id, $ravi); return $id; };
    $call = fn($id) => ops_one("SELECT * FROM calls WHERE id=?", [$id]);
    $C1 = $mkC($d3); $J1 = $mkJ($C1, $d3, "ocAMA_$tag");

    $as($cA);  t_ok(cc_can($call($C1)), 'the Coordinator of the office holding the contract may hold, resume and cancel');
    $as($amA); t_ok(cc_can($call($C1)), '… so may its Assistant Manager');
    $as($omA); t_ok(!cc_can($call($C1)), 'its Operation Manager may not');
    $as($dir); t_ok(!cc_can($call($C1)), 'the Director may not (answer 2)');
    $as($cB);  t_ok(!cc_can($call($C1)), 'the executing office\'s Coordinator may not (not its contract)');
    $as($omDel); t_ok(cc_can($call($C1)), 'an Operation Manager the Master Admin gave the right to, may (answer 3)');
    t_ok(strpos($src('lib/access.php'), 'and the Master Admin, who may give it to anyone else') !== false,
         '… the right says the Master Admin may give it to anyone');

    // ---- 3 · who is told -------------------------------------------------------------------
    setting_set('cc_tell_managers', '0');
    $as($cA); t_eq(cc_hold($C1, 'Client: material not ready', 'CLIENT'), '', 'put on hold by the Coordinator');
    $told = fn($kind) => array_column(ops_all("SELECT t.user_id, t.why FROM call_notice_to t JOIN call_notices n ON n.id=t.notice_id WHERE n.call_id=? AND n.kind=? ORDER BY n.id DESC", [$C1, $kind]) ?: [], 'why', 'user_id');
    $w = $told('HOLD');
    t_ok(isset($w[$eng]) && isset($w[$cB]), 'Seen goes to the engineer and the executing office\'s Coordinator');
    t_ok(!isset($w[$amB]) && !isset($w[$omB]) && !isset($w[$bmB]) && !isset($w[$dir]), '… not to its Assistant Manager, Operation Manager, Branch Manager or the Director');
    t_ok(!isset($w[$amA]), '… nor to the Assistant Manager who allocated it (only a Coordinator who allocated is told)');
    setting_set('cc_tell_managers', '1');
    t_eq(cc_resume($C1, 'Client confirmed the material'), '', 'resumed with the setting "Also tell the Operation Manager and Branch Manager" on');
    $w = $told('RESUME');
    t_ok(isset($w[$omB]) && isset($w[$bmB]) && isset($w[$eng]) && isset($w[$cB]), '… now the executing office\'s Operation Manager and Branch Manager are told too');
    setting_set('cc_tell_managers', '0');
    t_ok(strpos($src('views/ops/settings.php'), 'name="cc_tell_managers"') !== false && strpos($src('lib/ops.php'), "setting_set('cc_tell_managers'") !== false,
         'the setting is on Settings and saved; it starts off');

    // ---- 5 · buttons and the deputation page --------------------------------------------------
    $as($cA); t_eq(cc_hold($C1, 'Client: hold again for the test', 'CLIENT'), '', 'held again');
    $p = cc_panel($call($C1));
    t_ok(strpos($p, 'class="cc-act"') !== false && strpos($p, 'class="btn ">▶ Resume') !== false, 'the call page shows a real ▶ Resume button');
    $bar = cc_job_bar(ops_one("SELECT * FROM jobs WHERE id=?", [$J1]));
    t_ok(strpos($bar, 'is on hold') !== false && strpos($bar, '/call-resume') !== false, 'the deputation page says the call is on hold, with Resume, for the Coordinator');
    $as($dir); $bar = cc_job_bar(ops_one("SELECT * FROM jobs WHERE id=?", [$J1]));
    t_ok(strpos($bar, 'is on hold') !== false && strpos($bar, '/call-resume') === false, '… the Director sees that it is on hold, without the button');
    t_ok(strpos($src('views/ops/job_detail.php'), 'cc_job_bar($job)') !== false, 'the deputation page carries that line');

    // ---- 5 · register: separate chips, filters, "You are seeing" -----------------------------
    t_ok(isset(OPK_STAGES['HOLD'], OPK_STAGES['CANCELLED']) && OPK_STAGES['HOLD'][0] === 'On hold' && OPK_STAGES['CANCELLED'][0] === 'Cancelled', 'the register has an On hold chip and a Cancelled chip');
    $as($cA); $C2 = $mkC($d3); t_eq(cc_cancel($C2, 'Client stopped the order', 'CLIENT'), '', 'a second call cancelled');
    $st = fn($id) => (string) ops_val("SELECT " . opk_stage_sql('c') . " FROM calls c WHERE c.id=?", [$id]);
    t_eq($st($C1), 'HOLD', 'the held call counts under On hold');
    t_eq($st($C2), 'CANCELLED', 'the cancelled call counts under Cancelled');
    $as($dir);
    $_GET = ['oid' => (string) $OA, 'oas' => 'contracting', 'dbasis' => 'received', 'month' => date('Y-m')];
    $f = call_reg_filters();
    t_ok($f['oid'] === $OA && $f['from'] === date('Y-m-01') && $f['to'] === date('Y-m-t') && count($f['sql']) === 3, 'office + month become three conditions (office, first and last day)');
    $wSql = implode(' AND ', array_map(fn($x) => $x[0], $f['sql'])); $wArgs = array_merge(...array_map(fn($x) => $x[1], $f['sql']));
    $n = (int) ops_val("SELECT COUNT(*) FROM calls c WHERE c.id IN ($C1,$C2) AND $wSql", $wArgs);
    t_eq($n, 2, '… and both of this month\'s calls of that office are found');
    $_GET['oid'] = (string) $OB;
    $f = call_reg_filters(); $wSql = implode(' AND ', array_map(fn($x) => $x[0], $f['sql'])); $wArgs = array_merge(...array_map(fn($x) => $x[1], $f['sql']));
    t_eq((int) ops_val("SELECT COUNT(*) FROM calls c WHERE c.id IN ($C1,$C2) AND $wSql", $wArgs), 0, '… as contracting office the other office finds none');
    $seeing = call_reg_seeing($f);
    t_ok(strpos($seeing['reach'], 'all offices') !== false && $seeing['filters'], '"You are seeing: all offices …" and the filters in words, for the Director');
    $_GET = [];
    $as($cA); $seeing = call_reg_seeing(call_reg_filters());
    t_ok(strpos($seeing['reach'], 'all offices') === false && $seeing['filters'] === [], '… a Coordinator sees their own office named, and "no filter"');
    $v = $src('views/ops/calls.php');
    t_ok(strpos($v, 'name="oid"') !== false && strpos($v, 'type="month"') !== false && strpos($v, 'name="from"') !== false && strpos($v, 'Clear filters') !== false,
         'the register shows Office (for more than one office), Month, From–To and Clear filters');

    // ---- 15 · delete: the reason instead of the button --------------------------------------
    t_ok(strpos($src('views/ops/lead_detail.php'), 'Cannot be deleted') !== false && strpos($src('views/ops/lead_detail.php'), 'lead_commercial_links') !== false,
         'a lead with commercial work says "Cannot be deleted — … has …" instead of a Delete button');
    t_ok(strpos($src('views/ops/opportunity_detail.php'), 'Cannot be deleted') !== false && strpos($src('views/ops/opportunity_detail.php'), 'opp_commercial_links($o)') !== false,
         '… so does a deal');

    // ---- 16 · portal invitation e-mailed --------------------------------------------------------
    $pp = $src('lib/portal.php');
    t_ok(strpos($pp, 'function portal_send_invite') !== false && strpos($pp, 'portal_send_invite((int)$r[\'id\']') !== false,
         'the invitation link is e-mailed to the person invited');
    t_ok(strpos($pp, "your invitation to the client portal") !== false && strpos($pp, "'portal_reset'") !== false, '… as a sign-in message, so the e-mail log keeps no copy of the link');

    // ---- docs ------------------------------------------------------------------------------------
    $doc = $src('../docs/02-permission-matrix.md') . $src('../docs/03-object-lifecycles.md') . $src('../docs/04-flows/coordinator.md');
    t_ok(substr_count($doc, 'Owner, 6 Dec 2026 — test results') >= 3 && strpos($doc, 'ops.call.hold') !== false, 'Docs and code agree');
} finally {
    setting_set('cc_tell_managers', $oldSet);
    $_SESSION = $prev; $_GET = [];
    foreach ($ids['call'] as $c) { foreach (ops_all("SELECT id FROM call_notices WHERE call_id=?", [$c]) ?: [] as $n) $pdo->prepare("DELETE FROM call_notice_to WHERE notice_id=?")->execute([(int) $n['id']]);
        $pdo->prepare("DELETE FROM call_notices WHERE call_id=?")->execute([$c]); $pdo->prepare("DELETE FROM call_status_events WHERE call_id=?")->execute([$c]); }
    foreach ($ids['job'] as $j) { $pdo->prepare("DELETE FROM job_visits WHERE job_id=?")->execute([$j]); $pdo->prepare("DELETE FROM jobs WHERE id=?")->execute([$j]); }
    foreach (['call' => 'calls', 'ins' => 'inspectors', 'usr' => 'users', 'bp' => 'business_partners', 'off' => 'offices'] as $k => $t)
        foreach ($ids[$k] as $i) $pdo->prepare("DELETE FROM $t WHERE id=?")->execute([$i]);
}
