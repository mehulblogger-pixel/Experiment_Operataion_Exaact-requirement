<?php
// ============================================================================
//  Owner, 7 Dec 2026 — "once we tick any accessibility to any person … it should show that screen on
//  the dashboard and left navigation menu accordingly". The screens and actions that opened by JOB
//  TITLE (coordinator level / manager level) now open by a TICK in Who can do what:
//    · Recruitment work            → the Recruitment edit tick (Director and SBU Head now hold it);
//    · close a visit day, no inspection, the advance, an expense line → the new tick "Close a visit day";
//    · Masters, attendance reconciliation, agency staff → their own view ticks (no change in who);
//    · settings pages (check-in, complaints, CAPA, audits, master lists, office costs, server check,
//      recruitment mode) → "Manage system settings" / "Configure the recruitment module";
//    · delete an enquiry           → the Enquiries delete tick.
// ============================================================================
t_section('Owner 7 Dec — job-title doors become ticks');
$root = dirname(__DIR__); $src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$pdo = db(); $tag = 'tk' . getmypid(); $prev = $_SESSION ?? []; $ids = [];
$prevGrid = setting_get('role_access', ''); $prevApplied = setting_get('access_owner_grants_applied', '');
try {
    $mkU = function ($n, $role, $perms = '') use ($pdo, &$ids) {
        $pdo->prepare("INSERT INTO users (username, first_name, role, is_active, permissions) VALUES (?,?,?,1,?)")->execute([$n, $n, $role, $perms]);
        return $ids[] = (int) $pdo->lastInsertId();
    };
    $as = function ($uid) { $_SESSION['uid'] = $uid; current_user(true); ua(true); };

    // 1. The new tick exists, with its words, in both lists, and in the "who can" map.
    t_ok(isset(PERMISSIONS['ops.job.dayactions']), 'the tick "Close a visit day" exists');
    t_ok(strpos(perm_label('ops.job.dayactions'), 'visit day') !== false, '… with a plain label');
    $inGroups = false; foreach (permission_groups() as $g) if (in_array('ops.job.dayactions', $g, true)) $inGroups = true;
    t_ok($inGroups, '… shown under Operations on the access screens');
    t_ok(strpos($src('lib/whocan.php'), "'ops.job.dayactions' => 'jobs'") !== false, '… and in the "who can do this" map');

    // 2. Nobody gains or loses on the day it ships: for every role, the new tick door lets in exactly
    //    the people the job-title door let in (role defaults, counting the module door the route has).
    $roles = array_keys(ORG_ROLES); $diff = [];
    foreach ($roles as $r) {
        if ($r === 'MASTER_ADMIN') continue;
        $u = $mkU("tk_{$r}_$tag", $r); $as($u);
        $coord = is_coordinator_level();
        $pairs = [
            'recruitment work' => [$coord && can('mod.hiring.view'),     hiring_can_edit()],
            'open a candidate' => [$coord && can('mod.hiring.view'),     hiring_can_view() && can('mod.hiring.view')],
            'close a visit day'=> [$coord && can('mod.jobs.view'),       job_dayactions_can() && can('mod.jobs.view')],
            'masters page'     => [$coord && can('mod.masters.view'),    can('mod.masters.view')],
            'attendance recon' => [$coord && can('mod.reconcile.view'),  can('mod.reconcile.view')],
        ];
        foreach ($pairs as $what => [$before, $after]) if ($before !== $after) $diff[] = "$r: $what " . ($before ? 'LOST' : 'GAINED');
    }
    t_ok(!$diff, 'every role keeps exactly what it could do: ' . ($diff ? implode('; ', $diff) : 'no change for any role'));

    $as($mkU("tkBD_$tag", 'BUSINESS_DIRECTOR'));
    t_ok(can('mod.hiring.edit') && can('ops.job.dayactions'), 'the Business Director holds "Recruitment: edit" and "Close a visit day" as ticks (untickable now)');
    $as($mkU("tkIN_$tag", 'INSPECTOR'));
    t_ok(!can('ops.job.dayactions') && !hiring_can_edit(), 'an Inspector holds neither (closes only their own day, as before)');

    // 3. Untick → gone; tick → open. The person's own ticks decide, not the job title.
    $as($mkU("tkCO0_$tag", 'COORDINATOR', '@diff,-ops.job.dayactions,-mod.hiring.edit,-mod.hiring.add'));
    t_ok(!job_dayactions_can() && !hiring_can_edit(), 'a Coordinator with those ticks taken off can no longer do them …');
    t_ok(!route_door_ok('/requisition-new'), '… and is not shown the New requisition link');
    $as($mkU("tkBDM_$tag", 'BUSINESS_DEV_MANAGER', '@diff,+ops.job.dayactions,+mod.hiring.view,+mod.hiring.add,+mod.hiring.edit'));
    t_ok(job_dayactions_can() && hiring_can_edit() && route_door_ok('/candidates'), 'a Business Development Manager given the ticks can do them and sees Recruitment');

    // 4. Saved grids and older frozen copies get the tick for exactly the people the job title let in.
    setting_set('role_access', json_encode(['COORDINATOR' => ['mod.jobs.view', 'mod.hiring.view', '@verbs2']]));
    $fd  = $mkU("tkFD_$tag", 'BUSINESS_DIRECTOR', 'mod.hiring.view,mod.jobs.view');
    $fd2 = $mkU("tkFD2_$tag", 'BUSINESS_DIRECTOR', 'mod.jobs.view');
    $fin = $mkU("tkFI_$tag", 'FINANCE', 'mod.jobs.view,mod.hiring.view');
    $applied = array_filter(explode(',', (string) $prevApplied), fn($x) => !in_array($x, ['DAYACTIONS-TICK-2026-12-07', 'HIRING-EDIT-TICK-2026-12-07'], true));
    setting_set('access_owner_grants_applied', implode(',', $applied));
    access_apply_owner_grants(true);
    $grid = json_decode((string) setting_get('role_access', ''), true);
    t_ok(in_array('ops.job.dayactions', $grid['COORDINATOR'], true) && in_array('mod.hiring.edit', $grid['COORDINATOR'], true), 'a SAVED Coordinator grid receives both ticks once');
    $p = fn($id) => (string) $pdo->query("SELECT permissions FROM users WHERE id=" . (int) $id)->fetchColumn();
    t_ok(strpos($p($fd), 'mod.hiring.edit') !== false && strpos($p($fd), 'ops.job.dayactions') !== false, 'a frozen Director copy that opens Recruitment receives both ticks');
    t_ok(strpos($p($fd2), 'mod.hiring.edit') === false && strpos($p($fd2), 'ops.job.dayactions') !== false, 'a Director copy without Recruitment gets no Recruitment tick (it never opened it)');
    t_ok(strpos($p($fin), 'ops.job.dayactions') === false && strpos($p($fin), 'mod.hiring.edit') === false, 'Finance (not a coordinator-level title) receives nothing');

    // 5. The owner's narrowing: settings pages only with the settings tick; enquiry delete only with its tick.
    setting_set('role_access', (string) $prevGrid);
    $as($mkU("tkBM_$tag", 'BRANCH_MANAGER'));
    t_ok(!can('settings.manage') && !route_door_ok('/preflight') && !route_door_ok('/lookups'), 'a Branch Manager no longer opens the server check or the master lists (settings pages)');
    $as($mkU("tkAD_$tag", 'ADMIN'));
    t_ok(route_door_ok('/preflight') && route_door_ok('/lookups') && route_door_ok('/masters'), 'an Admin (holds "Manage system settings") still does');
    $as($mkU("tkBAM_$tag", 'BRANCH_APP_MANAGER'));
    t_ok(!can('mod.inquiries.delete'), 'the Branch Application Manager does not hold Enquiries: delete, so it no longer deletes an enquiry');

    // 6. No job-title door is left on the converted handlers or their buttons.
    foreach (['lib/recruitpipe.php', 'lib/position.php', 'lib/recruit_iv.php', 'views/ops/candidate_detail.php', 'views/ops/requisition_list.php', 'views/ops/requisition_detail.php'] as $f)
        t_ok(!preg_match('/is_coordinator_level\(\)(?!.*can_see_salary)/', preg_replace('/.*can_see_salary.*\n/', '', $src($f))), "$f: no job-title door");
    foreach (['lib/audits.php', 'lib/complaints.php', 'lib/capa.php', 'lib/trust.php', 'lib/lookups.php', 'lib/preflight.php'] as $f)
        t_ok(strpos($src($f), "can('settings.manage')") !== false, "$f: settings page is the settings tick");
    t_ok(strpos($src('lib/crm.php'), "can('mod.inquiries.delete')") !== false, 'enquiry delete is the Enquiries delete tick');
    $ops = $src('lib/ops.php');
    t_ok(substr_count($ops, 'job_dayactions_can() || $ownDay') === 2 && strpos($ops, "job_dayactions_can() || can('data.credit')") !== false, 'visit day, no inspection and advance are the new tick (own day still allowed)');
    t_ok(isset(route_doors()['masters'], route_doors()['candidates'], route_doors()['preflight'], route_doors()['attendance-recon']), 'menus and links ask the same doors');
    // 7. Home strip and tiles follow the same rule as the menu.
    $as($mkU("tkBDH_$tag", 'BUSINESS_DEV_MANAGER'));
    $areas = array_column(home_area_list(), 'area');
    t_ok(in_array('sales', $areas, true) && !in_array('operations', $areas, true) && !in_array('admin', $areas, true), 'a Business Development Manager\'s Home lists Sales and not Operations or Admin');
    $as($mkU("tkBDH2_$tag", 'BUSINESS_DEV_MANAGER', '@diff,+mod.calls.view,+mod.jobs.view'));
    t_ok(in_array('operations', array_column(home_area_list(), 'area'), true) && menu_shows_operations(), '… tick Inspection calls for that person → Operations appears on Home and in the menu');
    $_SERVER['REQUEST_URI'] = '/'; $strip = home_screens_strip();
    t_ok(strpos($strip, 'Your screens') !== false && strpos($strip, 'href="/operations"') !== false, 'the Home strip draws one box per area, linking to the area page');
    $_SERVER['REQUEST_URI'] = '/calls'; t_ok(home_screens_strip() === '', '… and only on Home');
    $tilesOk = true;
    foreach (['operations', 'quality', 'reporting', 'money', 'insights', 'directory', 'admin', 'sales'] as $a) { $d = ops_area_def($a); if (!$d) continue;
        foreach ($d['sections'] as $sec) foreach ($sec['tiles'] as $tl) if (empty($tl['ext']) && !route_door_ok($tl['route'])) $tilesOk = false; }
    t_ok($tilesOk, 'no tile on any area page leads to a screen that would refuse this person');
    t_ok(strpos($src('views/layout_bottom.php'), 'home_screens_strip()') !== false && strpos($src('views/layout_top.php'), 'home_area_list()') !== false, 'the strip is on Home; an engineer\'s menu lists their other areas under More');
    t_ok(strpos($src('../docs/02-permission-matrix.md'), 'ops.job.dayactions') !== false, 'Docs record the new tick');
} finally {
    setting_set('role_access', (string) $prevGrid); setting_set('access_owner_grants_applied', (string) $prevApplied);
    $_SESSION = $prev; if (function_exists('current_user')) current_user(true); if (function_exists('ua')) ua(true);
    foreach ($ids as $i) $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$i]);
}
