<?php
// ============================================================================
//  Owner, 2 Dec 2026 — the coordinator's Home, from the owner's phone + laptop
//  mock-ups. Answers "1 Ok layout · 2 A · 3 Ok · 4 Ok":
//    1  the layout as pictured
//    2  A — billing snapshot = the Money desk they already had (amounts to invoice
//       and collect for their own office); no yearly revenue, no revenue on a chart
//    3  time of day, projects / regions filters, PO balance, a separate Schedule
//       button and "More" are left out for now
//    4  it is the Home of Coordinators and Assistant Managers
// ============================================================================
t_section('Owner 2 Dec 2026 — the coordinator dashboard');
$root = dirname(__DIR__);
$src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$pdo = db();
$tag = 'cd' . getmypid();
$prevSess = $_SESSION ?? [];
$ids = ['usr' => []];
try {
    $off = (int) ops_val("SELECT id FROM offices ORDER BY id LIMIT 1");
    $mku = function ($u, $role) use ($pdo, &$ids, $off) {
        $pdo->prepare("INSERT INTO users (username, first_name, role, is_active, home_office_id) VALUES (?,?,?,1,?)")->execute([$u, $u, $role, $off ?: null]);
        return $ids['usr'][] = (int) $pdo->lastInsertId();
    };
    $co = $mku("co_$tag", 'COORDINATOR'); $am = $mku("am_$tag", 'ASST_MANAGER'); $bm = $mku("bm_$tag", 'BRANCH_MANAGER'); $fi = $mku("fi_$tag", 'FINANCE');
    $as = function ($uid) { $_SESSION['uid'] = $uid; current_user(true); ua(true); };

    // ---- 4: who gets it as Home ----
    $who = [];
    foreach (['co' => $co, 'am' => $am, 'bm' => $bm, 'fi' => $fi] as $k => $uid) { $as($uid); $who[$k] = coord_home_for(); }
    t_eq($who, ['co' => true, 'am' => true, 'bm' => false, 'fi' => false], '4 · Home is the coordinator dashboard for Coordinators and Assistant Managers only');

    // ---- every figure = the list it opens ----
    $as($co);
    $d = cd_data(); $k = $d['k']; $offs = tosrm_office_scope();
    t_eq([$k['no_engineer'], $k['wo_overdue'], $k['clar'], $k['today'], $k['jobs_overdue'], $k['signoff']],
         [opk_count_calls('no_engineer', $offs), opk_count_calls('wo_overdue', $offs), opk_count_calls('clarification', $offs), opk_count_jobs('today'), opk_count_jobs('jobs_overdue'), opk_count_jobs('signoff')],
         '1 · each box is the count of the list it opens (lib/opskpi.php — same rule, same scope)');
    t_ok(count($d['pending']) <= 5 && count($d['pending']) <= $k['no_engineer'], '1 · "Waiting for an engineer" lists at most 5 of the calls the box counts');
    t_eq(count($d['pipe']), 6, '1 · where every open call stands: Received · Ready to schedule · Engineer allocated · In progress · Report pending · Closed this month');
    t_eq(count($d['trend']), 6, '1 · the last 6 months');
    t_ok(isset($d['avail']['AVAILABLE'], $d['avail']['ON_JOB'], $d['avail']['LEAVE'], $d['avail']['ENDING']), '1 · availability: free · on a deputation · on leave · finishing today');

    // ---- 2 A: money as the Money desk, never revenue ----
    t_ok(is_array($d['money']) && array_key_exists('unbilled', $d['money']) && array_key_exists('outstanding', $d['money']), '2 A · a coordinator (data.credit) sees the billing snapshot — the Money desk figures');
    $as($am);
    $amPerms = role_defaults_base('ASST_MANAGER')['perms'] ?? [];
    t_ok(!in_array('data.credit', $amPerms, true) && !in_array('finance.reconcile', $amPerms, true) && cd_data()['money'] === null,
         '2 A · an Assistant Manager (no money right) gets the same Home without the billing snapshot');
    $view = $src('views/ops/coord_home.php'); $lib = $src('lib/coorddash.php');
    t_ok(stripos($view, 'revenue') === false && stripos($lib, "can('data.revenue')") === false && strpos($lib, "invoice_value") === false,
         '2 A · no revenue figure anywhere on the page (no yearly revenue, no revenue on a chart)');
    t_ok(strpos($lib, "(can('data.credit') || can('finance.reconcile'))") !== false, '2 A · the billing snapshot uses the dashboard\'s own Money-desk gate — no new right');
} finally {
    $_SESSION = $prevSess; if (function_exists('current_user')) current_user(true); if (function_exists('ua')) ua(true);
    foreach ($ids['usr'] as $id) $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$id]);
}

// ---- wiring ----
t_ok(strpos($src('index.php'), "if (function_exists('coord_home_for') && coord_home_for()) return ops_coord_home();") !== false, '4 · Home (/) opens it, after the welcome / workspace landings as before');
t_ok(strpos($src('views/ops/_sxw_ui.php'), "if (\$coordHome && \$r === '/operations') \$r = '/';") !== false, '4 · on a phone the bottom bar\'s Home is this page');
$v = $src('views/ops/coord_home.php');
t_ok(strpos($v, 'class="cd-desk"') !== false && strpos($v, 'class="cd-phone"') !== false && strpos($v, 'data-cdt="ops"') !== false && strpos($v, 'data-cdt="res"') !== false,
     '1 · laptop layout and phone layout (tabs Operations · People · Billing)');
t_ok(strpos($v, '.cd-col>.cd-card:last-child{flex:1 1 auto') !== false && strpos($v, 'align-items:stretch') !== false, '1 · owner\'s note: the three columns end level — no empty space under a column');
t_ok(strpos($v, 'href="/job-new?call=') !== false && strpos($v, "'Allocate'") !== false, '3 · one Allocate button (engineer and date are given together)');
t_ok(strpos($src('assets/css/app.css'), 'text-align:center;line-height:1.15;min-width:0;overflow-wrap:normal}') !== false, '1 · a two-word bottom-bar label sits centred on two lines');
t_ok(strpos($src('../docs/01-roles.md'), 'Clarified 2 Dec 2026 (owner, answer A)') !== false && strpos($src('../docs/02-permission-matrix.md'), "The coordinator's Home (owner, 2 Dec 2026") !== false,
     'Docs and code agree (roles, permission matrix)');
