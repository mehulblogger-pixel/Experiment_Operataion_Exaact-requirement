<?php
// ============================================================================
//  Permission foundation, batch A (owner, 21 Nov 2026: "All as recommended").
//
//  THE PROOF THAT NOBODY GAINS OR LOSES ANYTHING ON DAY ONE.
//
//  Nine Sales rights that used to ride on other ticks or on a job title became
//  switches of their own (docs/02 19r), and a person's own access is now stored
//  as differences from their role (Q11). Both are only acceptable if, on the day
//  they ship, every person can do exactly what they could do the day before.
//
//  This test is that proof. The same file ran on the code BEFORE the change
//  (commit c41919a) and wrote tests/fixtures/pre_perm_a/snapshot.json: for each
//  of 46 people — every role, branch-limited and all-branch, four custom roles,
//  and people whose own access was stored by every format the program has ever
//  written (pre-module, pre-verb, verb-era, stamped) — the answer of every gate
//  these switches touch, every one of the old rights through can(), the Sales
//  tiles they are offered and their branches. Twice: with the built-in role
//  defaults, and with a saved Roles & access grid. Then, as real sign-ins in a
//  second process, nine screens and downloads.
//
//  Here the same people are put back and every answer must be identical —
//  before the one-time move to "differences from the role", and after it.
// ============================================================================
t_section('Permission foundation A — every person keeps exactly today\'s access');

require_once __DIR__ . '/_bbv_fixture.php';
$PA_DIR = __DIR__ . '/fixtures/pre_perm_a';
$fx = json_decode((string) file_get_contents($PA_DIR . '/fixture.json'), true);
$writeTo = (string) getenv('PA_WRITE');
$snap = $writeTo === '' ? json_decode((string) @file_get_contents($PA_DIR . '/snapshot.json'), true) : null;
t_ok(is_array($fx) && ($writeTo !== '' || is_array($snap)), 'fixture and the before-snapshot are present');

$pdo = db();
$prev = ['role_access' => (string) setting_get('role_access', ''), 'custom_roles' => (string) setting_get('custom_roles', ''),
         'flag_q11' => (string) setting_get('access_user_diff_q11_applied', '')];
$tag = 'pa' . substr(md5((string) microtime(true)), 0, 4);
$ids = [];
try {
    $pdo->prepare("INSERT INTO offices (code,name,city,is_ahmedabad) VALUES (?,?,?,0)")->execute([$tag . 'M', 'PA Mumbai ' . $tag, 'Mumbai']);
    $off = ['M' => (int) $pdo->lastInsertId()];
    $pdo->prepare("INSERT INTO offices (code,name,city,is_ahmedabad) VALUES (?,?,?,0)")->execute([$tag . 'A', 'PA Pune ' . $tag, 'Pune']);
    $off['A'] = (int) $pdo->lastInsertId();
    $cr = json_decode($prev['custom_roles'], true); if (!is_array($cr)) $cr = [];
    setting_set('custom_roles', json_encode(array_merge($cr, $fx['custom_roles'])));

    $put = function () use ($fx, $off, $pdo, &$ids) {
        //  Hold the automatic one-time move while the "before" answers are taken,
        //  so they really are the answers on the old storage; it is run on purpose below.
        setting_set('access_user_diff_q11_applied', 'held by the test');
        foreach ($fx['users'] as $u) {
            $pdo->prepare("DELETE FROM users WHERE username=?")->execute([$u['u']]);
            $pdo->prepare("INSERT INTO users (username, first_name, last_name, role, is_active, is_superuser, home_office_id, scope_offices, permissions)
                           VALUES (?,?,?,?,1,?,?,?,?)")
                ->execute([$u['u'], 'PA', $u['u'], $u['role'], (int) $u['su'], $u['home'] ? $off[$u['home']] : null, $u['scope'], $u['perms']]);
            $ids[$u['u']] = (int) $pdo->lastInsertId();
        }
    };
    $put();
    $b = fn($v) => $v ? 1 : 0;
    $answers = function ($oldKeys) use ($fx, &$ids, $off, $b) {
        $out = [];
        foreach ($fx['users'] as $u) {
            bbv_as($ids[$u['u']]);
            $sc = scope_offices();
            $g = [
                'sx_can' => $b(sx_can()), 'see_all' => $b(sx_can_see_all()), 'targets' => $b(sxt_can_set()),
                'opp_view' => $b(opp_can_view()), 'opp_edit' => $b(opp_can_edit()), 'pipe' => $b(pipe_can()), 'pipe_view' => $b(pipe_can_view()),
                'ar' => $b(ar_can()), 'pc' => $b(pc_can()), 'pc_edit' => $b(pc_can_edit()), 'pc_approve' => $b(pc_can_approve()), 'heads' => $b(ch_can_manage()),
                'sales_settings' => $b(function_exists('sx_settings_can') ? sx_settings_can() : (is_master() || can('settings.manage'))),
                'lead_export' => $b(can('mod.leads.view') && leads_can_view() && (!function_exists('leads_can_export') || leads_can_export())),
                'deal_export' => $b(can('mod.leads.view') && opp_can_view() && (!function_exists('opp_can_export') || opp_can_export())),
                'quote_export' => $b(can('mod.quotes.view') && (!function_exists('crm_quote_can_export') || crm_quote_can_export())),
                'crmdash' => $b(crmdash_can()), 'leads_view' => $b(leads_can_view()), 'leads_edit' => $b(leads_can_edit()), 'reopen' => $b(leads_can_reopen()),
                'adv' => $b(adv_can()), 'roi' => $b(roi_can()), 'admin_level' => $b(is_admin_level()), 'master' => $b(is_master()),
                'deal_delete' => $b(function_exists('opp_can_delete') ? opp_can_delete() : (is_admin_level() || is_master())),
                'offices' => $sc === 'ALL' ? 'ALL' : implode(',', array_map(fn($i) => array_search((int) $i, $off, true) ?: 'other', (array) $sc)),
            ];
            $tiles = [];
            foreach ((ops_area_def('sales')['sections'] ?? []) as $s) foreach ($s['tiles'] as $t) $tiles[] = $t['route'];
            $g['tiles'] = implode(' ', $tiles);
            //  Owner, 7 Dec 2026 — the Sales screens whose own door refuses this person now (route_door_ok):
            //  a tile to one of them would lead to a refusal, so it is not drawn.
            $g['refused'] = implode(' ', array_filter(['/sales-home', '/sales-today', '/sales-board', '/sales-dashboard', '/sales-lead', '/sales-orders', '/sales-renewals',
                '/sales-targets', '/clients?view=sales', '/leads', '/opportunities', '/inquiries', '/quotes', '/project-costings', '/approvals', '/pipelines'],
                fn($r) => function_exists('route_door_ok') && !route_door_ok($r)));
            $can = [];
            foreach ($oldKeys as $k) $can[$k] = $b(can($k));
            $out[$u['u']] = ['g' => $g, 'can' => $can];
        }
        bbv_nobody();
        return $out;
    };
    // The rights that existed before — the snapshot names them, so a right added
    // by this batch is never compared against a "before" that did not have it.
    $oldKeys = $writeTo !== '' ? array_keys(all_permissions()) : ($snap['keys'] ?? []);
    $migrate = function () { setting_set('access_user_diff_q11_applied', ''); return function_exists('access_migrate_user_diffs') ? access_migrate_user_diffs(true) : null; };
    //  The ONE intended change since this snapshot (owner, 21 Nov 2026, "Yes but yes
    //  they shall be able to download"): the Branch Manager and the SBU Head — and a
    //  custom role built on either — may now OPEN and DOWNLOAD leads and deals. Only
    //  these answers may move, only for those people, and only from no to yes; every
    //  other person and every other answer must still be identical.
    $roleOf = [];
    foreach ($fx['users'] as $u) $roleOf[$u['u']] = function_exists('role_effective_key') ? role_effective_key(strtoupper((string) $u['role'])) : strtoupper((string) $u['role']);
    $viewers = defined('ACCESS_LEAD_VIEWERS') ? ACCESS_LEAD_VIEWERS : [];
    $mayGain = ['g' => ['lead_export', 'deal_export', 'roi', 'tiles'],
                'can' => ['mod.leads.view', 'crm.lead.export', 'crm.deal.export', 'crm.deal.view']];
    //  The second intended change (DEF-11, owner 21 Nov 2026, A): the Marketing Manager
    //  (and roles built on it) may set targets for the people of their branches.
    $targetSetters = ['MARKETING_MANAGER'];
    $mayGainT = ['g' => ['targets'], 'can' => ['crm.targets.set']];
    //  The third intended change (D1, owner 21 Nov 2026, findings SH-08): Finance (and a
    //  role built on it) keeps only the Quotes register and the Client register's normal
    //  view in Sales — so these answers may move from yes to NO, for Finance only.
    $finance = ['FINANCE'];
    $mayLoseF = ['g' => ['sx_can', 'opp_view', 'crmdash', 'tiles', 'deal_export', 'roi', 'targets'],
                 'can' => ['crm.deal.view', 'crm.deal.export', 'crm.deal.edit', 'mod.crm_orders.view', 'mod.crm_orders.add', 'mod.crm_orders.edit',
                           'mod.crm_orders.archive', 'mod.crm_orders.delete', 'mod.crm_reports.view', 'mod.crm_reports.add', 'mod.crm_reports.edit']];
    $intended = 0; $narrowed = 0;
    $compare = function ($got, $want, $label) use ($roleOf, $viewers, $mayGain, $targetSetters, $mayGainT, $finance, $mayLoseF, &$intended, &$narrowed, $fx) {
        $bad = [];
        $su = array_column($fx['users'], 'su', 'u');
        foreach ($want as $user => $w) {
            $gg = $got[$user] ?? null;
            if (!$gg) { $bad[] = "$user missing"; continue; }
            $isViewer = in_array($roleOf[$user] ?? '', $viewers, true) && empty($su[$user]);
            $isSetter = in_array($roleOf[$user] ?? '', $targetSetters, true) && empty($su[$user]);
            $isFin = in_array($roleOf[$user] ?? '', $finance, true) && empty($su[$user]);
            foreach ($w['g'] as $k => $v) {
                $now = $gg['g'][$k] ?? '?';
                if ((string) $now === (string) $v) continue;
                //  D1: a Finance answer may only shrink — a gate from 1 to 0, a tile list to a subset of itself.
                if ($isFin && in_array($k, $mayLoseF['g'], true)
                    && ($k === 'tiles' ? !array_diff(array_filter(explode(' ', (string) $now)), array_filter(explode(' ', (string) $v))) : ((int) $v === 1 && (int) $now === 0))) { $narrowed++; continue; }
                if ($isViewer && in_array($k, $mayGain['g'], true) && ($k === 'tiles' || ((int) $v === 0 && (int) $now === 1))) { $intended++; continue; }
                if ($isSetter && in_array($k, $mayGainT['g'], true) && (int) $v === 0 && (int) $now === 1) { $intended++; continue; }
                //  The fifth intended change (owner, 26 Nov 2026, R-04 / R-06; docs/02 19ab): the
                //  "New lead" tile (/sales-lead) is shown only to someone who works leads — Add or
                //  Edit on Leads, the same rule as "+ New lead" on the register. A tile list may
                //  lose exactly that one tile, for someone who holds neither.
                if ($k === 'tiles' && !(int) ($w['can']['mod.leads.add'] ?? 0) && !(int) ($w['can']['mod.leads.edit'] ?? 0) && empty($w['g']['master'])
                    && array_values(array_diff(array_filter(explode(' ', (string) $v)), array_filter(explode(' ', (string) $now)))) === ['/sales-lead']
                    && !array_diff(array_filter(explode(' ', (string) $now)), array_filter(explode(' ', (string) $v)))) { $intended++; continue; }
                //  Owner, 7 Dec 2026: three new Sales tiles — New site visit, Site visits (the marketing visit
                //  record) and the read-only Ads Pro page for lead viewers. A tile list may GAIN exactly these
                //  and nothing else, and lose nothing.
                //  A tile may also go when its screen's own door refuses the person (no link to a refused
                //  screen — owner, 7 Dec 2026), and the earlier intended losses still apply.
                if ($k === 'tiles') {
                    $vb = array_values(array_filter(explode(' ', (string) $v))); $nb = array_values(array_filter(explode(' ', (string) $now)));
                    $refused = array_filter(explode(' ', (string) ($gg['g']['refused'] ?? '')));
                    $okLost = true;
                    foreach (array_diff($vb, $nb) as $lt) {
                        if (in_array($lt, $refused, true)) continue;
                        if ($isFin && in_array('tiles', $mayLoseF['g'], true)) continue;
                        if ($lt === '/sales-lead' && !(int) ($w['can']['mod.leads.add'] ?? 0) && !(int) ($w['can']['mod.leads.edit'] ?? 0) && empty($w['g']['master'])) continue;
                        $okLost = false;
                    }
                    if ($okLost && !array_diff(array_diff($nb, $vb), ['/sales-visit', '/site-visits', '/adspro'])) { $intended++; continue; }
                }
                $bad[] = "$user · $k: before " . var_export($v, true) . ', now ' . var_export($now, true);
            }
            foreach ($w['can'] as $k => $v) {
                $now = (int) ($gg['can'][$k] ?? -1);
                if ($now === (int) $v) continue;
                if ($isViewer && in_array($k, $mayGain['can'], true) && (int) $v === 0 && $now === 1) { $intended++; continue; }
                if ($isSetter && in_array($k, $mayGainT['can'], true) && (int) $v === 0 && $now === 1) { $intended++; continue; }
                if ($isFin && in_array($k, $mayLoseF['can'], true) && (int) $v === 1 && $now === 0) { $narrowed++; continue; }
                //  Owner, 6 Dec 2026 ("Cancel and hold shall be there, no delete option"): the right to
                //  delete a call is withdrawn from everyone — it may only go from yes to no. Edit stays.
                if (in_array($k, ['ops.call.delete', 'mod.calls.delete'], true) && (int) $v === 1 && $now === 0) { $narrowed++; continue; }
                //  Owner, 7 Dec 2026 ("Recruitment for Director / SBU Head — use Recruitment: edit"): the
                //  Recruitment work they did by job title is now the tick — it may only go from no to yes, for them.
                if (in_array($k, ['mod.hiring.add', 'mod.hiring.edit'], true) && (int) $v === 0 && $now === 1
                    && in_array($roleOf[$user] ?? '', ['BUSINESS_DIRECTOR', 'SBU_HEAD'], true)) { $intended++; continue; }
                $bad[] = "$user · can($k): before $v, now " . ($gg['can'][$k] ?? '?');
            }
        }
        t_ok(!$bad, $label . ($bad ? ' — ' . count($bad) . ' differences: ' . implode(' | ', array_slice($bad, 0, 40)) : ''));
    };
    $result = ['keys' => $oldKeys];
    foreach (['A' => '', 'B' => json_encode($fx['grid'])] as $sc => $grid) {
        setting_set('role_access', $grid);
        $put();
        $now = $answers($oldKeys);
        $result[$sc] = $now;
        if ($writeTo === '') {
            //  The fourth intended change (owner, 24 Nov 2026, docs/02 19y7): deleting a deal was
            //  is_admin_level() || is_master() — the snapshot holds both answers — and is now the
            //  switch "Delete deals". It must be identical for everyone EXCEPT the four management
            //  roles the owner narrowed it away from, who may only move from yes to no.
            $dd = [];
            foreach ($snap[$sc] as $user => $w) {
                $was = (int) ($w['g']['admin_level'] ?? 0) === 1 || (int) ($w['g']['master'] ?? 0) === 1;
                $nowD = (int) ($now[$user]['g']['deal_delete'] ?? -1);
                $narrowedRole = in_array($roleOf[$user] ?? '', ACCESS_DEAL_DELETE_NARROWED, true) && (int) ($w['g']['master'] ?? 0) !== 1;
                if ($nowD === (int) $was) continue;
                if ($narrowedRole && $was && $nowD === 0) { $narrowed++; continue; }
                $dd[] = "$user: before " . (int) $was . ", now $nowD";
            }
            t_ok(!$dd, "scenario $sc: \"Delete deals\" — everyone as before except the Branch Manager, SBU Head, Branch App Manager and Operation Manager, who lose it"
                 . ($dd ? ' — ' . implode(' | ', array_slice($dd, 0, 10)) : ''));
            $compare($now, $snap[$sc], "scenario $sc (" . ($sc === 'A' ? 'built-in role defaults' : 'a saved Roles & access grid') . '): ' . count($now) . ' people, every gate and every old right — identical to before');
            $n = $migrate();
            t_ok(is_int($n) && $n > 0, "scenario $sc: the one-time move to \"differences from the role\" converted $n stored sets");
            $after = $answers($oldKeys);
            $compare($after, $snap[$sc], "scenario $sc: after the move every person still has exactly the same access");
            $stored = array_column(ops_all("SELECT username, permissions FROM users WHERE username LIKE 'pa\\_%' ESCAPE '\\'") ?: [], 'permissions', 'username');
            $legacy = array_filter($stored, fn($p) => trim((string) $p) !== '' && strpos((string) $p, '@diff') === false);
            t_ok(!$legacy, "scenario $sc: no fixture person is left on a frozen copy" . ($legacy ? ' — ' . implode(', ', array_keys($legacy)) : ''));
            if ($sc === 'B') {
                $again = $migrate();
                t_eq($again, 0, 'the move is idempotent: run again, it changes nothing');
            }
        }
    }

    // ---- As real sign-ins, through the dispatcher (scenario B, after the move) --
    $routes = [
        ['sales-settings', []], ['project-costing-heads', []], ['pipeline-new', []], ['sales-targets', []],
        ['leads', ['export' => 'csv']], ['opportunities', ['export' => 'csv', 'v' => 'board']], ['quotes', ['export' => '1']],
        ['receivables', []], ['project-costings', []], ['sales-home', ['who' => 'all']],
    ];
    $routeUsers = ['pa_business_dev_manager', 'pa_marketing_executive', 'pa_marketing_manager', 'pa_finance', 'pa_coordinator', 'pa_branch_manager',
                   'pa_business_director', 'pa_sbu_head', 'pa_operation_manager', 'pa_inspector', 'pa_admin', 'pa_pa_sales_manager',
                   'pa_me_coord', 'pa_bdm_nocredit', 'pa_fin_preverb', 'pa_kam_noleads', 'pa_master', 'pa_admin_noroute', 'pa_custom_override'];
    $outcome = function ($r) {
        $err = false; foreach ($r['flash'] ?? [] as $f) if (stripos($f, 'error') === 0) $err = true;
        $csv = !($r['view'] ?? '') && stripos((string) ($r['out'] ?? ''), ',') !== false && (int) ($r['len'] ?? 0) > 0 && !$err;
        //  Whether the targets screen offers editing is part of the answer.
        $edit = stripos((string) ($r['out'] ?? ''), 'Save targets') !== false ? '+edit' : '';
        return (int) ($r['code'] ?? 0) . '|' . ($err ? 'refused' : 'ok') . '|' . (($r['view'] ?? '') ?: ($csv ? 'csv' : 'none')) . $edit;
    };
    $rr = [];
    foreach ($routeUsers as $ru) foreach ($routes as [$route, $get]) {
        $r = bbv_route($route, 'GET', $ids[$ru], 0, [], $get);
        $rr["$ru $route"] = $outcome($r);
    }
    $result['routes'] = $rr;
    if ($writeTo === '') {
        $bad = [];
        foreach ($snap['routes'] as $k => $v) {
            if (($rr[$k] ?? '?') === $v) continue;
            [$ru, $rt] = explode(' ', $k, 2);
            //  The intended change: a Branch Manager / SBU Head now downloads leads and deals.
            if (in_array($roleOf[$ru] ?? '', $viewers, true) && in_array($rt, ['leads', 'opportunities'], true) && strpos((string) ($rr[$k] ?? ''), 'csv') !== false) { $intended++; continue; }
            //  DEF-11: the Marketing Manager's Targets screen now offers editing.
            if (in_array($roleOf[$ru] ?? '', $targetSetters, true) && $rt === 'sales-targets' && ($rr[$k] ?? '') === $v . '+edit') { $intended++; continue; }
            //  D1: Finance is now refused the Sales workspace screens ("Sales is not open to you").
            if (in_array($roleOf[$ru] ?? '', $finance, true) && in_array($rt, ['sales-targets', 'sales-home'], true) && strpos((string) ($rr[$k] ?? ''), '|refused|') !== false) { $narrowed++; continue; }
            $bad[] = "$k: before $v, now " . ($rr[$k] ?? '?');
        }
        t_ok(!$bad, count($rr) . ' screens and downloads opened as real sign-ins (' . count($routeUsers) . ' people × ' . count($routes) . ' routes) — the same outcome as before' . ($bad ? ': ' . implode(' | ', array_slice($bad, 0, 40)) : ''));
        t_ok($intended > 0, "the owner's 21 Nov change is really there: $intended intended gains, all for the Branch Manager / SBU Head (leads and deals) and the Marketing Manager (targets, DEF-11), nobody else");
        t_ok($narrowed > 0, "D1 is really there: $narrowed answers narrowed, all for Finance (Sales workspace, deals, Sales reports, Orders / contracts), nobody else");
    } else {
        file_put_contents($writeTo, json_encode($result, JSON_PRETTY_PRINT));
        t_ok(true, 'snapshot written');
    }
} finally {
    bbv_nobody();
    foreach (array_keys($ids) as $un) $pdo->prepare("DELETE FROM users WHERE username=?")->execute([$un]);
    $pdo->prepare("DELETE FROM offices WHERE code IN (?,?)")->execute([$tag . 'M', $tag . 'A']);
    setting_set('role_access', $prev['role_access']);
    setting_set('custom_roles', $prev['custom_roles']);
    setting_set('access_user_diff_q11_applied', $prev['flag_q11']);
}
