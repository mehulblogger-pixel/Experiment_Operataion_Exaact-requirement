<?php
// ============================================================================
//  Owner's Sheet 10 results, 5 Dec 2026 (answers Q1–Q4, "Ok please proceed"):
//  PH-15 a/c, CD-02, CD-05/06, SL-01/03/04/05, UD-01, UD-08, G1, G2, G3.
//  (PH-15 b and PH-17 — the report approval steps — follow the owner's OK on the picture.)
// ============================================================================
t_section('Sheet 10 — counts = lists, set-up panel, step circles, bottom bar, Back · Home, ↑ Top, wide lists');
$root = dirname(__DIR__);
$src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$pdo = db(); $tag = 's10' . getmypid(); $prev = $_SESSION ?? [];
$ids = ['usr' => [], 'off' => [], 'job' => [], 'rep' => []];
if (function_exists('idems_migrate')) idems_migrate();
$as = function ($uid) { $_SESSION['uid'] = $uid; current_user(true); if (function_exists('ua')) ua(true); };
try {
    // ---- PH-15 (a): sign-off people come from the executing office only -------------------
    $mkOff = function ($n) use ($pdo, &$ids) { $pdo->prepare("INSERT INTO offices (name, code) VALUES (?,?)")->execute([$n, substr($n, 0, 6)]); return $ids['off'][] = (int) $pdo->lastInsertId(); };
    $OA = $mkOff("A-$tag"); $OB = $mkOff("B-$tag");
    $mkU = function ($n, $role, $off) use ($pdo, &$ids) {
        $pdo->prepare("INSERT INTO users (username, first_name, last_name, role, is_active, home_office_id, scope_offices) VALUES (?,?,?,?,1,?,?)")->execute([$n, $n, 'X', $role, $off, (string) $off]);
        return $ids['usr'][] = (int) $pdo->lastInsertId();
    };
    $UA = $mkU("bmA_$tag", 'BRANCH_MANAGER', $OA); $UB = $mkU("bmB_$tag", 'BRANCH_MANAGER', $OB);
    $pdo->prepare("INSERT INTO jobs (job_code, executing_office_id, closed_flag, stage, created_at) VALUES (?,?,0,'ALLOCATED',?)")->execute(["S10J-$tag", $OA, date('c')]);
    $J = $ids['job'][] = (int) $pdo->lastInsertId();
    $doc = ['id' => 0, 'job_id' => $J, 'office_id' => $OA, 'inspector_id' => 0, 'sbu' => ''];
    $ppl = idems_signoff_people('review', $doc);
    $names = implode('|', array_keys($ppl));
    $hasA = strpos($names, "bmA_$tag") !== false; $hasB = strpos($names, "bmB_$tag") !== false;
    t_ok(!$hasB, 'PH-15 a · a Branch Manager of another office is not offered as "Reviewed by"');
    t_ok($hasA || !in_array('idems.finalize', (array) user_effective_perms(ops_one("SELECT * FROM users WHERE id=?", [$UA])), true),
         'PH-15 a · the executing office\'s own Branch Manager is offered (when they hold the report review right)');
    t_ok(strpos($src('lib/idems.php'), "user_scope_covers(\$u, \$exOff, \$exSbu)") !== false, 'PH-15 a · the rule is the person\'s office scope on the executing office');

    // ---- PH-15 (c): Invoice pending red → Invoiced green ---------------------------------
    $jd = $src('views/ops/job_detail.php');
    t_ok(strpos($jd, "'Invoice pending' : 'Invoiced'") !== false && strpos($jd, "i.status='DRAFT'") !== false && strpos($jd, "' blocked'") !== false,
         'PH-15 c · closed, not invoiced: the last circle is red "Invoice pending" (a draft invoice still pending, named)');
    t_ok(strpos($src('assets/css/app.css'), '.tabbar.stepper:not(.numbered) .tabbtn.blocked .st-num{background:var(--bad)') !== false, 'PH-15 c · red circle style');

    // ---- CD-02: every box = its list ------------------------------------------------------
    t_ok(opk_call_pred('open') !== null && opk_job_pred('closed_month') !== null, 'CD-02 · "open" calls and "closed this month" are register filters');
    $ch = $src('views/ops/coord_home.php');
    t_ok(strpos($ch, "'/calls?st=OPEN'") !== false /* owner, 7 Dec 2026: the register's Open chip */ && strpos($ch, "'/jobs?f=closed_month'") !== false && strpos($ch, "' closed this month'") !== false,
         'CD-02 · the boxes open their own filter; "Completed this month" is now "Deputations closed this month"');
    $cd = $src('lib/coorddash.php');
    t_ok(strpos($cd, "'open'       => opk_count_open_calls()") !== false /* owner, 7 Dec 2026: = the register's Open chip */ && strpos($cd, "opk_count_jobs('closed_month')") !== false, 'CD-02 · the box counts with the very filter its list uses');
    $pdo->prepare("UPDATE jobs SET closed_flag=1, closed_at=? WHERE id=?")->execute([date('Y-m-d') . 'T10:00:00', $J]);
    $n = (int) ops_val("SELECT COUNT(*) FROM jobs j WHERE j.id=? AND " . opk_job_pred('closed_month'), [$J]);
    $pdo->prepare("UPDATE jobs SET closed_at=? WHERE id=?")->execute([date('Y-m-d', strtotime('first day of last month')) . 'T10:00:00', $J]);
    $n2 = (int) ops_val("SELECT COUNT(*) FROM jobs j WHERE j.id=? AND " . opk_job_pred('closed_month'), [$J]);
    t_eq([$n, $n2], [1, 0], 'CD-02 · closed today counts; closed last month does not');

    // ---- SL-01 / SL-04 / SL-03 -----------------------------------------------------------
    t_ok(strpos($src('views/dashboard.php'), "(function_exists('cockpit_can') ? cockpit_can() : false)") !== false
         && strpos($src('views/dashboard.php'), 'href="/workspace/setup">Continue set-up') !== false,
         'SL-01/04 · "Finish setting up" only for who can finish it; with a Continue set-up button');
    $as($UA);
    t_ok(!cockpit_can(), 'SL-01 · a Branch Manager is not a set-up person');
    t_ok(ops_landing_decide(current_user(), false, true)['mode'] !== 'cockpit', 'SL-03 · nobody is redirected to the Admin set-up page at sign-in');
    $sb = stepbar(array_map(fn($i) => ['short' => "S$i", 'state' => 'todo'], range(1, 10)));
    t_ok(strpos($sb, '--half:5') !== false && substr_count($sb, 'sbar-row2') === 1, 'SL-03 · ten circles wrap onto two rows of five (no sideways slide)');
    $css = $src('assets/css/app.css');
    t_ok(strpos($css, '.sbar-many .sbar-track{grid-template-columns:repeat(var(--half),minmax(0,1fr))') !== false && strpos($css, 'scroll-snap-type:x proximity') === false,
         'SL-03 · the sideways slide is gone');
    t_ok(strpos($css, '.sbar-cap{font-size:12.5px;font-weight:700;line-height:1.25;max-width:100%;overflow-wrap:break-word') !== false, 'SL-05 · a long name stays inside its own column');

    // ---- UD-08 / UD-01 -------------------------------------------------------------------
    $pdo->prepare("INSERT INTO report_docs (job_id, office_id, status, finalized, finalized_at, rn_to_issue, type_code, deleted) VALUES (?,?, 'ISSUED', 1, ?, 1, 'IR', 0)")->execute([$J, $OA, date('c')]);
    $R = $ids['rep'][] = (int) $pdo->lastInsertId();
    t_eq((int) ops_val("SELECT COUNT(*) FROM report_docs d WHERE d.id=? AND " . idems_rn_pending_sql('d'), [$R]), 1, 'UD-08 · issued + marked for a Release Note + none raised = Release Note pending');
    $pdo->prepare("INSERT INTO report_docs (job_id, status, type_code, release_of_id, deleted) VALUES (?, 'DRAFT', 'RN', ?, 0)")->execute([$J, $R]);
    $ids['rep'][] = (int) $pdo->lastInsertId();
    t_eq((int) ops_val("SELECT COUNT(*) FROM report_docs d WHERE d.id=? AND " . idems_rn_pending_sql('d'), [$R]), 0, 'UD-08 · once its Release Note is raised it leaves the list');
    t_ok(strpos($src('lib/ops.php'), "'/documents?rn=pending', 'info'") !== false && strpos($src('lib/idems.php'), "(\$_GET['rn'] ?? '') === 'pending'") !== false,
         'UD-08 · the My Work count opens the register filtered to them');
    $k = idems_reporting_kpis();
    t_eq(array_keys($k), ['draft', 'mine', 'appr', 'issued', 'rn'], 'UD-01 · Reporting home: In draft · Waiting for my approval · Approved, not issued · Issued this month · Release Note pending');
    t_ok($k['rn'][3] === '/documents?rn=pending' && $k['issued'][3] === '/documents?issued=month', 'UD-01 · each card opens its own list');
    t_ok(strpos($src('views/ops/area_home.php'), "idems_reporting_kpis()") !== false, 'UD-01 · drawn on the Reporting home with the one KPI card');

    // ---- CD-05 / CD-06: the bottom bar by role on every screen -----------------------------
    $roleArea = fn($r) => area_bn_role_area(['role' => $r]);
    t_eq(array_map($roleArea, ['COORDINATOR', 'FINANCE', 'BRANCH_MANAGER', 'BUSINESS_DIRECTOR', 'MARKETING_EXECUTIVE']),
         ['operations', 'money', 'managers', 'managers', 'sales'], 'CD-05/06 · Operations · Finance · Managers · Managers · Sales');
    t_eq(area_bn_routes('money', 'office'), ['/', '/to-bill', '/invoices', '/receipts', '/my-work'], 'CD-05/06 · Finance: Home · To bill · Invoices · Receipts · My work');
    t_eq(area_bn_routes('managers', 'office'), ['/', '/approvals', '/calls', '/money', '/my-work'], 'CD-05/06 · Managers & Director: Home · Approvals · Call register · Money · My work');
    t_ok(strpos($src('views/layout_bottom.php'), "sxw_bottom('/' . (\$cur") !== false && strpos($src('views/ops/_sxw_ui.php'), "__sxw_bn_drawn") !== false,
         'CD-05/06 · drawn on every office screen, once');
    t_ok(isset(AREA_BN_SETS['money']) && isset(AREA_BN_SETS['managers']), 'CD-05/06 · the admin can change each set in Settings');

    // ---- G1 / G2 / G3 --------------------------------------------------------------------
    $lt = $src('views/layout_top.php'); $js = $src('assets/js/app.js');
    t_ok(strpos($lt, 'id="pgBack"') !== false && strpos($lt, 'crumb-home') !== false && strpos($lt, '<nav class="crumbs"') === false,
         'G2 · ← Back and ⌂ Home on every page; the breadcrumb is no longer drawn');
    t_ok(strpos($js, "sessionStorage.setItem(K") !== false && strpos($js, "exPosted") !== false, 'G2 · Back remembers the screens of this tab and skips a saved form');
    t_eq(nav_home_url(), '/', 'G2 · Home for a Branch Manager is /');
    t_ok(strpos($js, "up.className = 'to-top'") !== false && strpos($css, '.to-top{position:fixed') !== false, 'G1 · ↑ Top button');
    t_ok(strpos($js, "fl.className = 'hs-float'") !== false && strpos($css, '.hs-float{position:fixed') !== false, 'G3 · the wide list\'s sideways scrollbar is pinned to the bottom of the window');

    t_ok(strpos($src('../docs/02-permission-matrix.md'), "Owner's Sheet 10 results of 5 Dec 2026") !== false
         && strpos($src('../docs/05-ui-ux-blueprint.md'), '← Back · ⌂ Home on every page') !== false, 'Docs and code agree');
} finally {
    $_SESSION = $prev; if (function_exists('current_user')) current_user(true); if (function_exists('ua')) ua(true);
    foreach ($ids['rep'] as $i) $pdo->prepare("DELETE FROM report_docs WHERE id=?")->execute([$i]);
    foreach ($ids['job'] as $i) $pdo->prepare("DELETE FROM jobs WHERE id=?")->execute([$i]);
    foreach ($ids['usr'] as $i) $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$i]);
    foreach ($ids['off'] as $i) $pdo->prepare("DELETE FROM offices WHERE id=?")->execute([$i]);
}
