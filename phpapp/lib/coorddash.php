<?php
// ============================================================================
//  The coordinator's Home — owner's mock-ups of 2 Dec 2026 (phone + laptop),
//  approved "1 Ok layout · 2 A · 3 Ok · 4 Ok":
//    1  the layout as pictured (8 boxes; priorities · nudges · billing |
//       open calls by step · waiting for an engineer · 6 months | today's
//       schedule · availability · this month's deputations; on a phone: glance,
//       priorities, quick buttons, tabs Operations · People · Billing)
//    2  A — billing snapshot = the Money desk a coordinator already had (amounts
//       to invoice and to collect for their own office); never a yearly revenue
//       figure, never revenue on a chart (docs/01-roles.md says exactly this)
//    3  left out for now: time of day, projects / regions filters, PO balance,
//       separate Schedule button, "More" on the bottom bar
//    4  it is the Home of Coordinators and Assistant Managers; the Operations
//       page for managers is unchanged
//
//  REUSE: every figure is one the app already works out, with the rule of the
//  list it opens — lib/opskpi.php (calls / deputations), tosrm_pending_scheduling
//  and tosrm_schedule_register (lists), inspector_availability_summary (board),
//  ops_invoicing_counts (Money desk). Nothing here adds a status, a rule or a right.
//  Three counts are new readings of existing columns, no new data:
//    completed this month   jobs.closed_flag + closed_at in this month
//    client confirmation    jobs.client_confirm_required=1 and client_confirmed=0
//    finishing today        people on an open deputation whose last day is today
// ============================================================================

//  Who gets this page as Home (owner answer 4): Coordinators and Assistant Managers,
//  where Operations is part of the plan. Everyone else keeps their own home.
function coord_home_for($user = null) {
    $user = $user ?: (function_exists('current_user') ? current_user() : null);
    if (!$user) return false;
    if (function_exists('licence_enabled') && !licence_enabled('operations')) return false;
    return in_array((string)($user['role'] ?? ''), ['COORDINATOR', 'ASST_MANAGER'], true);
}

function cd_month_bounds($ym = null) {
    $ym = $ym ?: date('Y-m');
    return [$ym . '-01', date('Y-m-t', strtotime($ym . '-01'))];
}

function cd_data() {
    $off   = function_exists('tosrm_office_scope') ? tosrm_office_scope() : 'ALL';
    $today = date('Y-m-d');
    [$m0, $m1] = cd_month_bounds();
    [$jw, $ja] = opk_jobs_scope();
    $cScope = opk_calls_visible_scope($off);
    $num = function ($sql, $a = []) { try { return (int) ops_val($sql, $a); } catch (Throwable $e) { return 0; } };

    $k = [
        //  Owner, 7 Dec 2026: the same calls as the register's Open chip — including a call this office
        //  took and sent to another office to carry out. The work boxes below stay on this office's desk.
        'open'       => opk_count_open_calls(),
        'no_engineer'=> opk_count_calls('no_engineer', $off),
        'ready'      => opk_count_calls('ready', $off),
        'clar'       => opk_count_calls('clarification', $off),
        'wo_overdue' => opk_count_calls('wo_overdue', $off),
        'critical'   => opk_count_calls('critical', $off),
        'today'      => opk_count_jobs('today'),
        'jobs_overdue' => opk_count_jobs('jobs_overdue'),
        'to_write'   => opk_count_jobs('to_write'),
        'signoff'    => opk_count_jobs('signoff'),
        'done_month' => opk_count_jobs('closed_month'),
        //  Client confirmation asked for and not yet given, on an open deputation (data: jobs.client_confirm_*).
        'confirm'    => $num("SELECT COUNT(*) FROM jobs j WHERE $jw AND " . opk_job_live_sql('j') . " AND COALESCE(j.closed_flag,0)=0 AND COALESCE(j.client_confirm_required,0)=1 AND COALESCE(j.client_confirmed,0)=0", $ja),
    ];

    //  Pipeline: every open inspection call by where it stands now (the call lifecycle,
    //  docs/03), and the calls closed this month. Owner, 7 Dec 2026: the same open calls the
    //  "Open inspection calls" box counts (the register's Open chip), so its boxes add up to it.
    $st = opk_status_sql('c');
    $rScope = opk_calls_register_scope();
    $rows = [];
    try { $rows = ops_all("SELECT $st st, COUNT(*) n FROM calls c WHERE $rScope AND " . opk_call_open_sql('c') . " GROUP BY $st") ?: []; } catch (Throwable $e) {}
    $closedM = $num("SELECT COUNT(*) FROM calls c WHERE $rScope AND " . opk_call_pred('closed') . " AND SUBSTR(COALESCE(NULLIF(c.updated_at,''), c.created_at),1,10) BETWEEN ? AND ?", [$m0, $m1]);
    $by = []; foreach ($rows as $r) $by[(string) $r['st']] = (int) $r['n'];
    $sum = fn(...$keys) => array_sum(array_map(fn($x) => $by[$x] ?? 0, $keys));
    //  Anything the named boxes do not take (an unusual or older status) is shown as Received,
    //  never dropped — the boxes always add up to the open count.
    $named = ['RECEIVED', 'DRAFT', 'UNDER_REVIEW', 'CLARIFICATION', 'ACCEPTED', 'READY_TO_SCHEDULE', 'SCHEDULED', 'ASSIGNED', 'IN_PROGRESS', 'COMPLETED', 'REPORT_PENDING', 'ON_HOLD'];
    $other = array_sum(array_map(fn($x) => in_array($x, $named, true) ? 0 : $by[$x], array_keys($by)));
    $pipe = [
        ['Received',        $sum('RECEIVED', 'DRAFT', 'UNDER_REVIEW', 'CLARIFICATION', 'ACCEPTED') + $other, 'info'],
        ['Ready to schedule', $sum('READY_TO_SCHEDULE'), 'warn'],
        ['Engineer allocated', $sum('SCHEDULED', 'ASSIGNED'), 'info'],
        ['In progress',     $sum('IN_PROGRESS'), 'info'],
        ['Report pending',  $sum('COMPLETED', 'REPORT_PENDING'), 'purple'],
    ];
    //  On hold is open but outside the flow — its own box, shown only when there is one.
    if ($sum('ON_HOLD') > 0) $pipe[] = ['On hold', $sum('ON_HOLD'), 'warn'];
    $pipe[] = ['Closed in ' . date('M'), $closedM, 'ok'];

    //  Deputations scheduled this month, by where they stand (job status donut).
    $live = opk_job_live_sql('j'); $ov = opk_job_pred('jobs_overdue');
    $donut = [
        'Closed'      => $num("SELECT COUNT(*) FROM jobs j WHERE $jw AND $live AND j.scheduled_date BETWEEN ? AND ? AND COALESCE(j.closed_flag,0)=1", array_merge($ja, [$m0, $m1])),
        'Overdue'     => $num("SELECT COUNT(*) FROM jobs j WHERE $jw AND j.scheduled_date BETWEEN ? AND ? AND $ov", array_merge($ja, [$m0, $m1])),
        'In progress' => $num("SELECT COUNT(*) FROM jobs j WHERE $jw AND $live AND j.scheduled_date BETWEEN ? AND ? AND COALESCE(j.closed_flag,0)=0 AND j.scheduled_date<=? AND NOT ($ov)", array_merge($ja, [$m0, $m1, $today])),
        'Not started' => $num("SELECT COUNT(*) FROM jobs j WHERE $jw AND $live AND j.scheduled_date BETWEEN ? AND ? AND COALESCE(j.closed_flag,0)=0 AND j.scheduled_date>?", array_merge($ja, [$m0, $m1, $today])),
    ];

    //  Trend: last 6 months — calls received and deputations closed.
    $trend = [];
    for ($i = 5; $i >= 0; $i--) {
        $ym = date('Y-m', strtotime(date('Y-m-01') . " -$i months")); [$a, $b] = cd_month_bounds($ym);
        $trend[] = ['m' => date('M', strtotime($ym . '-01')),
            'rec'  => $num("SELECT COUNT(*) FROM calls c WHERE $cScope AND COALESCE(NULLIF(SUBSTR(c.call_received_date,1,10),''), SUBSTR(c.created_at,1,10)) BETWEEN ? AND ?", [$a, $b]),
            'done' => $num("SELECT COUNT(*) FROM jobs j WHERE $jw AND COALESCE(j.closed_flag,0)=1 AND SUBSTR(COALESCE(j.closed_at,''),1,10) BETWEEN ? AND ?", array_merge($ja, [$a, $b]))];
    }

    //  Lists.
    $pending = function_exists('tosrm_pending_scheduling') ? tosrm_pending_scheduling($off, 5) : [];
    $sched   = function_exists('tosrm_schedule_register') ? tosrm_schedule_register($off, $today, $today) : [];
    $availOff = function_exists('availability_scope_offices') ? availability_scope_offices() : 'ALL';
    $avail = function_exists('inspector_availability_summary') ? inspector_availability_summary($availOff, $today) : [];
    //  "Finishing today": people on a deputation whose last day is today.
    $avail['ENDING'] = $num("SELECT COUNT(DISTINCT j.inspector_id) FROM jobs j WHERE $jw AND $live AND COALESCE(j.closed_flag,0)=0 AND j.inspector_id IS NOT NULL
                              AND COALESCE(NULLIF(j.inspection_end_date,''), j.scheduled_date)=?", array_merge($ja, [$today]));

    //  Money (owner answer 2 A) — the Money desk the coordinator already had, under the
    //  dashboard's own gate (views/dashboard.php $showMoney): amounts to invoice and to
    //  collect for their own office. No yearly revenue, no revenue on a chart.
    $showMoney = (!function_exists('licence_module_live') || licence_module_live('invoicing'))
                 && (can('data.credit') || can('finance.reconcile'));
    $money = $showMoney && function_exists('ops_invoicing_counts') ? ops_invoicing_counts() : null;

    //  Alerts: named records that need a nudge.
    $alerts = [];
    try {
        foreach (ops_all("SELECT c.id, c.call_code, c.inspection_required_date d, COALESCE(NULLIF(bp.display_name,''), bp.legal_name) client FROM calls c LEFT JOIN business_partners bp ON bp.id=c.client_id WHERE $cScope AND " . opk_call_pred('wo_overdue') . " ORDER BY c.inspection_required_date LIMIT 2") ?: [] as $r)
            $alerts[] = ['bad', 'Overdue: ' . $r['call_code'] . ' — ' . $r['client'] . ' (needed by ' . fdate($r['d']) . ')', '/call?id=' . (int) $r['id']];
        foreach (ops_all("SELECT j.id, j.job_code, j.scheduled_date d, COALESCE(NULLIF(bp.display_name,''), bp.legal_name) client FROM jobs j JOIN calls c ON c.id=j.call_id LEFT JOIN business_partners bp ON bp.id=c.client_id WHERE $jw AND $live AND COALESCE(j.closed_flag,0)=0 AND COALESCE(j.client_confirm_required,0)=1 AND COALESCE(j.client_confirmed,0)=0 ORDER BY j.scheduled_date LIMIT 2", $ja) ?: [] as $r)
            $alerts[] = ['warn', 'Client confirmation pending: ' . $r['job_code'] . ' — ' . $r['client'] . ' (' . fdate($r['d']) . ')', '/job?id=' . (int) $r['id']];
        foreach (ops_all("SELECT c.id, c.call_code, COALESCE(NULLIF(bp.display_name,''), bp.legal_name) client FROM calls c LEFT JOIN business_partners bp ON bp.id=c.client_id WHERE $cScope AND " . opk_call_pred('clarification') . " LIMIT 2") ?: [] as $r)
            $alerts[] = ['info', 'Clarification open: ' . $r['call_code'] . ' — ' . $r['client'], '/call?id=' . (int) $r['id']];
    } catch (Throwable $e) {}
    if (function_exists('contracts_expiring_count') && (can('crm.contract.register') || can('mod.clients.view'))) {
        $n = contracts_expiring_count(); if ($n) $alerts[] = ['info', $n . ' contract' . ($n === 1 ? '' : 's') . ' expiring soon', '/contracts'];
    }

    return compact('k', 'pipe', 'donut', 'trend', 'pending', 'sched', 'avail', 'money', 'alerts');
}

function ops_coord_home() {
    return view('ops/coord_home', ['d' => cd_data()]);
}
