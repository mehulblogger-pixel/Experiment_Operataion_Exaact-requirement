<?php
// ============================================================================
//  Owner, 2 Dec 2026 — a call contracted by one office (e.g. Ahmedabad) and carried
//  out by another (e.g. Mumbai). Answers "1 Ok · 2 A · 3 Ok · 4 Ok — but if both
//  offices are the same all things shall be shown":
//    1  an office allocates only its OWN engineers;
//    2  the right 'ops.engineer.all_offices' ("See and depute other offices'
//       engineers") shows every office on the availability board AND lets the
//       holder allocate another office's engineer (inter-office credit applies);
//    3  the right is off for every role until the admin ticks it (Master Admin always);
//    4  the carrying-out office sees only its credit — no client price, no quotation
//       value, the quotation fixed; when both offices are the same, everything shows.
// ============================================================================
t_section('Owner 2 Dec 2026 — cross-office allocation: own engineers, admin-given right, credit only');
$root = dirname(__DIR__);
$src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$pdo = db();
$tag = 'xo' . getmypid();
$prevSess = $_SESSION ?? [];
$ids = ['off' => [], 'ins' => [], 'usr' => [], 'call' => []];
try {
    // Two offices: H (holds the contract) and E (carries it out).
    $pdo->prepare("INSERT INTO offices (code,name,city,is_ahmedabad) VALUES (?,?,?,0)")->execute([$tag . 'H', 'Holder ' . $tag, 'H']); $offH = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO offices (code,name,city,is_ahmedabad) VALUES (?,?,?,0)")->execute([$tag . 'E', 'Exec ' . $tag, 'E']); $offE = (int)$pdo->lastInsertId();
    $ids['off'] = [$offH, $offE];
    $mk = function ($name, $office) use ($pdo, &$ids) {
        $pdo->prepare("INSERT INTO inspectors (name, status, team_role, home_office_id) VALUES (?, 'ACTIVE', 'FIELD', ?)")->execute([$name, $office]);
        return $ids['ins'][] = (int)$pdo->lastInsertId();
    };
    $insH = $mk("H-eng $tag", $offH); $insE = $mk("E-eng $tag", $offE); $insN = $mk("No-office $tag", null);
    $mku = function ($u, $role, $office, $perms = '') use ($pdo, &$ids) {
        $pdo->prepare("INSERT INTO users (username, first_name, role, is_active, home_office_id, permissions) VALUES (?,?,?,1,?,?)")->execute([$u, $u, $role, $office, $perms]);
        return $ids['usr'][] = (int)$pdo->lastInsertId();
    };
    $coE = $mku("co_$tag", 'COORDINATOR', $offE);
    $bmE = $mku("bm_$tag", 'BRANCH_MANAGER', $offE, '@diff,+ops.engineer.all_offices');
    $pdo->prepare("INSERT INTO calls (call_code, contracting_office_id, executing_office_id, created_at) VALUES (?,?,?,?)")->execute(["X-$tag", $offH, $offE, date('c')]);
    $callX = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO calls (call_code, contracting_office_id, executing_office_id, created_at) VALUES (?,?,?,?)")->execute(["S-$tag", $offE, $offE, date('c')]);
    $callS = (int)$pdo->lastInsertId();
    $ids['call'] = [$callX, $callS];
    $cX = ops_one("SELECT * FROM calls WHERE id=?", [$callX]); $cS = ops_one("SELECT * FROM calls WHERE id=?", [$callS]);
    $as = function ($uid) { $_SESSION['uid'] = $uid; current_user(true); ua(true); };
    $listed = fn($vars) => array_map(fn($i) => (int)$i['id'], $vars['inspectors'] ?? []);

    // ---- 1: the coordinator of the carrying-out office ----
    $as($coE);
    t_ok(!can_see_other_office_engineers(), '3 · a coordinator does not have the right by default');
    $v = call_job_form_vars(null, $cX);
    t_ok(in_array($insE, $listed($v), true) && in_array($insN, $listed($v), true) && !in_array($insH, $listed($v), true),
         '1 · the carrying-out office is offered its own engineers (and anyone with no office) — never the holding office\'s');
    t_ok(!array_filter($v['suggestions'] ?? [], fn($s) => (int)$s['id'] === $insH), '1 · nor suggested');
    t_ok(inspector_is_other_office($insH, $offE) && !inspector_is_other_office($insE, $offE) && !inspector_is_other_office($insN, $offE), '1 · "another office" is worked out from the engineer\'s home office');
    t_eq(availability_scope_offices(), [$offE], '1 · the availability board shows only the coordinator\'s own office');
    // ---- 4: money ----
    $jcv = fn($c) => job_commercial_view(['id' => 0, 'call_id' => (int)$c['id'], 'executing_office_id' => (int)$c['executing_office_id'], 'contracting_office_id' => (int)$c['contracting_office_id'], 'invoice_value' => 0]);
    t_eq($jcv($cX), 'CREDIT_ONLY', '4 · on a call another office holds, the carrying-out office sees only its credit');
    t_eq($jcv($cS), 'FULL', '4 · owner: when both offices are the same, everything is shown');

    // ---- 2: a manager the admin gave the right ----
    $as($bmE);
    t_ok(can_see_other_office_engineers(), '2 · the admin-given right is honoured for that one person');
    $v2 = call_job_form_vars(null, $cX);
    $hRow = array_values(array_filter($v2['inspectors'], fn($i) => (int)$i['id'] === $insH));
    t_ok($hRow && $hRow[0]['other_office'] === 'Holder ' . $tag, '2 · with the right, the other office\'s engineer is offered, marked with that office');
    t_eq(availability_scope_offices(), 'ALL', '2 · with the right, the availability board shows every office');
    t_ok(!availability_can_set($insH) && availability_can_set($insE), '2 · …but only their own office\'s people can be marked (leave, on job)');
} finally {
    $_SESSION = $prevSess; if (function_exists('current_user')) current_user(true); if (function_exists('ua')) ua(true);
    foreach ($ids['call'] as $id) $pdo->prepare("DELETE FROM calls WHERE id=?")->execute([$id]);
    foreach ($ids['usr'] as $id) $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$id]);
    foreach ($ids['ins'] as $id) $pdo->prepare("DELETE FROM inspectors WHERE id=?")->execute([$id]);
    foreach ($ids['off'] as $id) $pdo->prepare("DELETE FROM offices WHERE id=?")->execute([$id]);
}

// ---- 3: nobody has the right by default ----
t_ok(isset(PERMISSIONS['ops.engineer.all_offices']), '3 · the right exists and appears in Admin → Roles & access');
$withIt = [];
//  "Admin (legacy)" is the old all-access, all-offices role — it holds every right exactly like Master Admin.
foreach (array_keys(ORG_ROLES) as $r) { if (in_array($r, ['MASTER_ADMIN', 'ADMIN'], true)) continue; $d = role_defaults_base($r); if (in_array('ops.engineer.all_offices', $d['perms'] ?? [], true)) $withIt[] = $r; }
t_eq($withIt, [], '3 · no role has it by default — the admin gives it (Master Admin / Admin (legacy) hold everything)');

// ---- the server, not only the screen ----
$ops = $src('lib/ops.php'); $jf = $src('views/ops/job_form.php');
t_ok(strpos($ops, "&& !can_see_other_office_engineers()\n                && inspector_is_other_office((int)\$b['inspector_id']") !== false, '1 · saving another office\'s engineer without the right is refused');
t_ok(strpos($ops, "if (\$jComm === 'CREDIT_ONLY') {\n                \$b['quotation_id'] = ") !== false, '3/4 · from the carrying-out office the save never changes the quotation or types a client price');
t_ok(strpos($jf, 'id="insp_show_xoff"') !== false && strpos($jf, " office' : '' ?>") !== false, '2 · the tick "Show … of other offices" and the office name on each such engineer');
t_ok(strpos($jf, "is held by the <b><?= e(\$mngName ?: 'contracting') ?></b> office") !== false && strpos($jf, '— fixed by the <?= e($mngName') !== false, '4 · the screen says who holds the price and that the quotation is fixed');
