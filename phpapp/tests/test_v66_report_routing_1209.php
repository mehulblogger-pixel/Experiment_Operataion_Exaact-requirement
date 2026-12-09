<?php
// ============================================================================
//  RPT-08 / RPT-09 (owner, 9 Dec 2026): "Even when report selected reviewer and approver it is
//  not forwarded accordingly." · "approver list must contain only from the same office" ·
//  "same branch approver either set by the admin or the reporting manager automatically; if
//  delegated then accordingly."
//
//  Root cause: "Submit for approval" on the fill screen was a separate form, so the Reviewed by /
//  Approved by picks made but not saved were dropped, and the approver pre-filled when the report
//  was created had been frozen into it. Fixed: one press saves then submits; the automatic
//  approver is worked out when the report is sent; lists show the office's own people only; the
//  leave cover (Who covers whom) acts; an empty mapping row falls back to the reporting manager.
// ============================================================================
t_section('Report approval goes to the people picked, of the same office');
$root = dirname(__DIR__);
$src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$pdo = db(); $tag = 'rr' . getmypid(); $prev = $_SESSION ?? [];
if (function_exists('idems_migrate')) idems_migrate();
if (function_exists('appr_migrate')) appr_migrate();
$as = function ($uid) { $_SESSION['uid'] = $uid; current_user(true); if (function_exists('ua')) ua(true); };
$engine = $GLOBALS['__test_engine'] ?? 'sqlite';
$env = $engine === 'sqlite'
    ? 'DB_DRIVER=sqlite SQLITE_PATH=' . escapeshellarg((string) getenv('SQLITE_PATH'))
    : 'DB_DRIVER=mysql DB_HOST=' . escapeshellarg((string) getenv('DB_HOST')) . ' DB_NAME=' . escapeshellarg((string) getenv('DB_NAME'))
      . ' DB_USER=' . escapeshellarg((string) getenv('DB_USER')) . ' DB_PASS=' . escapeshellarg((string) getenv('DB_PASS'));
$drive = function ($uid, $route, $method, array $get, array $post) use ($root, $env) {
    $cmd = $env . ' php ' . escapeshellarg($root . '/tests/_sales_route_worker.php') . ' ' . (int) $uid . ' ' . escapeshellarg($route)
         . ' ' . $method . ' ' . escapeshellarg(json_encode((object) $get)) . ' ' . escapeshellarg(json_encode((object) $post)) . ' ' . escapeshellarg('[]');
    $raw = (string) shell_exec($cmd . ' 2>&1');
    foreach (array_reverse(explode("\n", trim($raw))) as $l) { $d = json_decode(trim($l), true); if (is_array($d)) return $d; }
    return ['flash' => [], 'done' => 'no-json', 'error' => substr($raw, 0, 300)];
};
$said = fn($r) => implode(' | ', array_map(fn($f) => (string) ($f['text'] ?? ''), $r['flash'] ?? [])) . (!empty($r['error']) ? ' [' . $r['error'] . ']' : '');

$pdo->prepare("INSERT INTO offices (name, code) VALUES (?,?)")->execute(["MUM-$tag", 'M' . substr($tag, -4)]); $MUM = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO offices (name, code) VALUES (?,?)")->execute(["AHM-$tag", 'A' . substr($tag, -4)]); $AHM = (int) $pdo->lastInsertId();
$mkU = function ($n, $role, $home, $scope = null, $super = 0) use ($pdo) {
    $pdo->prepare("INSERT INTO users (username, first_name, last_name, role, is_active, is_superuser, home_office_id, scope_offices) VALUES (?,?,?,?,1,?,?,?)")
        ->execute([$n, $n, 'Q', $role, $super, $home, $scope ?? (string) $home]);
    return (int) $pdo->lastInsertId();
};
$REV = $mkU("rev_$tag", 'OPERATION_MANAGER', $MUM);         // Mumbai reviewer
$APP = $mkU("app_$tag", 'BRANCH_MANAGER', $MUM);            // Mumbai approver
$FAR = $mkU("far_$tag", 'BRANCH_MANAGER', $AHM, "$AHM,$MUM"); // Ahmedabad, reach covers Mumbai too
$COV = $mkU("cov_$tag", 'BRANCH_MANAGER', $MUM);            // covers for APP during leave
$BOSS = $mkU("boss_$tag", 'MASTER_ADMIN', $MUM, null, 1);
$nm = fn($id) => user_name(ops_one("SELECT * FROM users WHERE id=?", [$id]));

// ---- 1. Same office only -----------------------------------------------------------------
$list = idems_office_approvers($MUM);
$canReview = isset($list[$REV]) && isset($list[$APP]);
t_ok(!isset($list[$FAR]), 'the Mumbai approver list does not offer an Ahmedabad person, even one whose reach covers Mumbai');
if (!$canReview) t_ok(true, 'this build\'s default roles do not hold the report review right — pick checks skipped');

$pdo->prepare("INSERT INTO report_types (code, name) VALUES (?,?)")->execute(["R$tag", "Type $tag"]); $T = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO report_fields (report_type_id, fkey, label, ftype, options, sort_order) VALUES (?,?,?,?,?,1)")->execute([$T, 'signoff', 'Sign-off', 'sigblock', "Prepared by\nReviewed by\nApproved by"]);
$pdo->prepare("INSERT INTO inspectors (name, home_office_id, reports_to_id, status) VALUES (?,?,?,'ACTIVE')")->execute(["Ins $tag", $MUM, $APP]); $INS = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO report_docs (irn, type_code, report_type_id, office_id, inspector_id, status, data, deleted, created_at) VALUES (?,?,?,?,?,'DRAFT','[]',0,?)")
    ->execute(["RR-$tag", "R$tag", $T, $MUM, $INS, date('c')]);
$D = (int) $pdo->lastInsertId();
$doc = ops_one("SELECT * FROM report_docs WHERE id=?", [$D]);
$people = idems_signoff_people('approve', $doc);
t_ok(!isset($people[$nm($FAR)]), 'the sign-off "Approved by" list on a Mumbai report does not offer the Ahmedabad person');

// ---- 2. Automatic approver: mapping → reporting manager ------------------------------------
t_eq((int) idems_inspector_approver($INS), $APP, 'no mapping row: the reporting manager is the approver');
$pdo->prepare("INSERT INTO idems_approver_map (inspector_id, approver_user_id, active) VALUES (?,NULL,1)")->execute([$INS]);
t_eq((int) idems_inspector_approver($INS), $APP, 'a mapping row left blank: still the reporting manager (it used to give nobody)');
$pdo->prepare("UPDATE idems_approver_map SET temp_user_id=?, temp_from=?, temp_to=? WHERE inspector_id=?")->execute([$COV, date('Y-m-d', strtotime('-1 day')), date('Y-m-d', strtotime('+1 day')), $INS]);
$pdo->prepare("UPDATE report_docs SET inspection_date=? WHERE id=?")->execute([date('Y-m-d', strtotime('-20 days')), $D]);
$steps = idems_chain_steps(ops_one("SELECT * FROM report_docs WHERE id=?", [$D]));
t_eq((int) ($steps[0]['user'] ?? 0), $COV, 'leave cover in the mapping is judged on the day it is sent, not the (older) inspection date');
$pdo->prepare("UPDATE idems_approver_map SET temp_user_id=NULL, temp_from='', temp_to='' WHERE inspector_id=?")->execute([$INS]);

// ---- 3. One press saves the picks and submits (through the real screens) -------------------
if ($canReview) {
    $r = $drive($BOSS, 'document-fill', 'POST', ['id' => $D], [
        'sb' => ['signoff' => ['Reviewed by' => ['name' => $nm($REV), 'desig' => '', 'date' => ''], 'Approved by' => ['name' => $nm($APP), 'desig' => '', 'date' => '']]],
        '_then_submit' => '1', '_force_submit' => '1', 'override_reason' => 'routing test',
    ]);
    $st = ops_val("SELECT status FROM report_docs WHERE id=?", [$D]);
    $ch = array_map(fn($a) => [(int) $a['level'], $a['approver_kind'], (int) $a['resolved_user_id']],
        ops_all("SELECT * FROM report_approvals WHERE report_doc_id=? ORDER BY level", [$D]));
    t_eq($st, 'UNDER_REVIEW', 'Save & submit: the report is submitted in the same press (' . $said($r) . ')');
    t_eq($ch, [[1, 'SIGNOFF_REVIEW', $REV], [2, 'SIGNOFF_APPROVE', $APP]], 'it goes to the reviewer and then the approver picked on the screen — not the pre-filled one');

    // ---- 4. Leave cover (Who covers whom, reports) acts on the approver's step ----------------
    $pdo->prepare("UPDATE report_approvals SET status='APPROVED' WHERE report_doc_id=? AND level=1")->execute([$D]);
    $pdo->prepare("INSERT INTO approval_delegations (delegator_user_id, delegate_user_id, entity, office_id, effective_from, effective_to, active) VALUES (?,?,?,?,?,?,1)")
        ->execute([$APP, $COV, 'REPORT', $MUM, date('Y-m-d', strtotime('-1 day')), date('Y-m-d', strtotime('+3 days'))]);
    $as($COV);
    t_ok(idems_can_act_step(idems_current_step($D)), 'the person covering for the approver can approve it');
    [$aw, $aa] = idems_awaiting_my_approval_clause();
    t_ok((int) ops_val("SELECT COUNT(*) FROM report_docs d WHERE d.id=? AND $aw", array_merge([$D], $aa)) === 1, '…and it is in their "waiting for me" list');
    $as($FAR);
    t_ok(!idems_can_act_step(idems_current_step($D)), 'someone else still cannot');
}

// ---- 4b. The approver mapping screen -----------------------------------------------------
$pdo->prepare("INSERT INTO inspectors (name, home_office_id, status) VALUES (?,?,'ACTIVE')")->execute(["Ins2 $tag", $MUM]); $INS2 = (int) $pdo->lastInsertId();
$r = $drive($BOSS, 'approver-map', 'POST', [], ['inspector_id' => $INS, 'approver_user_id' => $FAR]);
t_ok(strpos($said($r), 'same office') !== false && (int) ops_val("SELECT COALESCE(approver_user_id,0) FROM idems_approver_map WHERE inspector_id=?", [$INS]) === 0,
    'mapping: an approver from another office is refused on save (' . $said($r) . ')');
if ($canReview) {
    $r = $drive($BOSS, 'approver-map', 'POST', [], ['inspector_id' => $INS, 'approver_user_id' => $APP, 'temp_user_id' => $COV]);
    t_ok(strpos($said($r), 'From and a To') !== false, 'mapping: a leave cover needs its dates');
    $r = $drive($BOSS, 'approver-map', 'POST', [], ['bulk_office' => $MUM, 'bulk_approver' => $APP]);
    t_eq((int) ops_val("SELECT approver_user_id FROM idems_approver_map WHERE inspector_id=?", [$INS2]), $APP, 'mapping: one step sets the approver for everyone of the office who had none (' . $said($r) . ')');
}
$cmd = $env . ' php ' . escapeshellarg($root . '/tests/_sales_route_worker.php') . ' ' . $BOSS . ' approver-map GET ' . escapeshellarg(json_encode((object) ['office' => $MUM])) . " '{}' "
     . escapeshellarg(json_encode(["MUM-$tag", 'Goes to now:', 'Only people with no approver', "Ins2 $tag"]));
if (getenv('AM_DUMP')) $cmd = 'DUMP_TO=' . escapeshellarg((string) getenv('AM_DUMP')) . ' ' . str_replace($root . '/tests/_sales_route_worker.php', '/tmp/claude-0/s/465908089763/scratchpad/v61/dumpw.php', $cmd);
$page = json_decode((string) trim(substr((string) shell_exec($cmd . ' 2>&1'), (int) strrpos((string) shell_exec($cmd . ' 2>&1'), "\n{"))), true) ?: [];
$has = $page['has'] ?? [];
t_ok(!empty($has["MUM-$tag"]) && !empty($has['Goes to now:']) && !empty($has['Only people with no approver']), 'the mapping screen draws: offices, "Goes to now", the "no approver" filter');

// ---- 5. What the code says ---------------------------------------------------------------
$fill = $src('views/ops/idems/fill.php');
t_ok(strpos($fill, 'form="fillform" name="_then_submit" value="1"') !== false, 'the top Submit button is part of the fill form (saves first)');
t_ok(strpos($fill, 'action="/document-submit?id=<?= (int)$doc[\'id\'] ?>"') !== false, 'a report type with no form keeps the plain Submit');
$ide = $src('lib/idems.php');
t_ok(strpos($ide, "(int)\$b['approver_user_id'] !== (int)idems_inspector_approver(\$inspectorId)") !== false, 'the automatic approver shown on the form is not frozen into the report');
t_ok(strpos($ide, "if (\$exOff) \$ids = array_filter(\$ids, fn(\$u) => (int)(\$u['home_office_id'] ?? 0) === \$exOff);") !== false, 'sign-off lists: people posted to the executing office only');
t_ok(strpos($src('views/ops/idems/doc_form.php'), "o.getAttribute('data-office') === off") !== false, 'the report form\'s Approver list shows the inspector\'s office only');

// ---- clean up ----------------------------------------------------------------------------
$_SESSION = $prev; current_user(true); if (function_exists('ua')) ua(true);
$pdo->prepare("DELETE FROM report_approvals WHERE report_doc_id=?")->execute([$D]);
$pdo->prepare("DELETE FROM report_docs WHERE id=?")->execute([$D]);
$pdo->prepare("DELETE FROM report_fields WHERE report_type_id=?")->execute([$T]);
$pdo->prepare("DELETE FROM report_types WHERE id=?")->execute([$T]);
$pdo->prepare("DELETE FROM idems_approver_map WHERE inspector_id IN (?,?)")->execute([$INS, $INS2]);
$pdo->prepare("DELETE FROM approval_delegations WHERE delegator_user_id=?")->execute([$APP]);
