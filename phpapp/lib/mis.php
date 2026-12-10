<?php
// ===========================================================================
//  One set of numbers, one place they come from
//
//  Before this, three screens counted inspections three slightly different
//  ways — one by scheduled date, one by closure, one by invoice — and each was
//  defensible on its own. Put side by side they made the system look wrong.
//
//  So every figure below is built from ONE filtered set of jobs, chosen ONCE,
//  by ONE rule:
//
//    · a job belongs to the month its inspection FINISHED
//      (falling back to when it started, then to when it was scheduled)
//    · the INVOICE VALUE is what the client is charged — the bill if one has
//      been raised, otherwise the figure agreed on the order or quotation
//    · REVENUE is what a branch keeps out of that: the whole invoice value
//      where one branch holds the order and does the work, and invoice less
//      the credit passed over where two branches are involved. Filter to a
//      branch and you get that branch's share; leave it unfiltered and you get
//      the company's, which is the invoice value itself
//    · direct cost is the engineer's time on it, its expenses and its sub-con
//    · the shared cost of the branch is NOT pushed onto a job — that sits on
//      the Business Unit line, from the month-end run
//
//  Anything that wants a different rule has to say so on the screen.
// ===========================================================================

// What can be narrowed. Everything is optional; nothing here is a code list —
// the values come from the masters and from the records themselves.
function mis_filters() {
    $fyOpts = fy_options();
    $fy = (string)($_GET['fy'] ?? current_fy());
    if (!in_array($fy, $fyOpts, true)) $fy = in_array(current_fy(), $fyOpts, true) ? current_fy() : ($fyOpts[0] ?? current_fy());
    $months = fy_months($fy);
    $ym = (string)($_GET['m'] ?? '');
    if ($ym !== '' && !isset($months[$ym])) $ym = '';
    [$from, $to] = fy_month_range($fy, $ym);
    return [
        'fy' => $fy, 'm' => $ym, 'from' => $from, 'to' => $to,
        'months' => $months, 'fyOpts' => $fyOpts,
        'sbu'      => trim((string)($_GET['sbu'] ?? '')),
        'activity' => trim((string)($_GET['activity'] ?? '')),
        'office'   => (int)($_GET['office'] ?? 0),      // executing branch
        'ibo'      => (int)($_GET['ibo'] ?? 0),         // contracting / managing office
        'inspector'=> (int)($_GET['inspector'] ?? 0),
        'client'   => (int)($_GET['client'] ?? 0),
    ];
}

// The one filtered set. Everything else on the screen is counted off this.
function mis_jobs(array $F) {
    //  V69 (owner, 10 Dec 2026): every job with work in the period; each carries its share (_share)
    //  — a job running across months counts the days that fall in the period (job_period_share).
    [$pw, $a] = job_period_sql($F['from'], $F['to'], 'j');
    $w = [$pw];
    if ($F['sbu'] !== '')      { $w[] = "j.sbu = ?";                 $a[] = $F['sbu']; }
    if ($F['activity'] !== '') { $w[] = "j.activity_id = ?";         $a[] = $F['activity']; }
    if ($F['office'])          { $w[] = "j.executing_office_id = ?"; $a[] = $F['office']; }
    if ($F['inspector'])       { $w[] = "j.inspector_id = ?";        $a[] = $F['inspector']; }
    if ($F['ibo'])             { $w[] = "COALESCE(c.contracting_office_id, c.ibo_office_id) = ?"; $a[] = $F['ibo']; }
    if ($F['client'])          { $w[] = "c.client_id = ?";           $a[] = $F['client']; }
    // Scope: a branch user sees their own branch, exactly as every register does.
    $scope = function_exists('scope_offices') ? scope_offices() : 'ALL';
    if ($scope !== 'ALL' && is_array($scope) && $scope) {
        $w[] = "j.executing_office_id IN (" . implode(',', array_map('intval', $scope)) . ")";
    }
    return jobs_with_share(ops_all("SELECT j.*, c.client_id, c.call_received_date, c.inspection_required_date,
                           c.forwarded_at, c.allocated_at, c.ibo_office_id,
                           -- aliased: j.* already carries contracting_office_id, and an
                           -- unaliased second column of the same name would overwrite it
                           -- with the call's, which may be blank on an older record.
                           c.contracting_office_id call_contracting_office_id,
                           i.name inspector_name, o.name office_name, o.code office_code,
                           p.legal_name, p.display_name, b.boss_number
                    FROM jobs j
                    LEFT JOIN calls c ON c.id = j.call_id
                    LEFT JOIN inspectors i ON i.id = j.inspector_id
                    LEFT JOIN offices o ON o.id = j.executing_office_id
                    LEFT JOIN business_partners p ON p.id = c.client_id
                    LEFT JOIN boss_numbers b ON b.id = j.boss_id
                    WHERE " . implode(' AND ', $w) . "
                    ORDER BY COALESCE(j.inspection_end_date, j.inspection_start_date, j.scheduled_date)", $a), $F['from'], $F['to']);
}

// Days between the date the client asked for and the date it was actually
// scheduled for. Positive = late. Null when either date is missing, because a
// guessed zero would quietly improve the average.
function mis_schedule_delay($j) {
    $want = trim((string)($j['inspection_required_date'] ?? ''));
    $got  = trim((string)($j['scheduled_date'] ?? $j['inspection_start_date'] ?? ''));
    if ($want === '' || $got === '') return null;
    $a = strtotime($want); $b = strtotime($got);
    if ($a === false || $b === false) return null;
    return (int)round(($b - $a) / 86400);
}

// Module 32 — the profit-engine consistency check. job_profit() is the canonical
// per-job P&L; its 'profit'/'cost' include overhead, voucher, other, contingency
// and the client-recovered credit. Two dashboards (this MIS screen and the SBU
// P&L contract table) re-derive a PARTIAL profit inline — credit − labour −
// expenses − subcon — dropping the rest, so they overstate profit versus the
// canonical engine and the management-reports screen (which reads $p['profit']).
// This measures every job both ways over the same population and reports the gap.
// It changes no displayed figure — it surfaces and quantifies the drift, honestly,
// the way the audit-chain verify surfaces a broken seal. Read-only.
function profit_reconciliation($F = null) {
    if (!is_array($F)) $F = [];
    $F += ['from' => '2000-01-01', 'to' => '2100-12-31', 'sbu' => '', 'activity' => '',
           'office' => 0, 'inspector' => 0, 'ibo' => 0, 'client' => 0];
    $jobs  = function_exists('mis_jobs') ? mis_jobs($F) : [];
    $scope = (int)($F['office'] ?: 0) ?: null;
    $out = ['jobs' => 0, 'drifting' => 0,
            'canonical_profit' => 0.0, 'partial_profit' => 0.0,
            'canonical_cost' => 0.0, 'partial_cost' => 0.0,
            'omitted' => ['overhead' => 0.0, 'voucher' => 0.0, 'other' => 0.0,
                          'contingency' => 0.0, 'recovered' => 0.0]];
    foreach ($jobs as $j) {
        $p = job_profit_period($j, $scope);
        $partialCost   = $p['labour'] + $p['expenses'] + $p['subcon'];   // the MIS / SBU-PL formula
        $partialProfit = $p['credit'] - $partialCost;
        $out['jobs']++;
        $out['canonical_profit'] += $p['profit'];
        $out['partial_profit']   += $partialProfit;
        $out['canonical_cost']   += $p['cost'];
        $out['partial_cost']     += $partialCost;
        $out['omitted']['overhead']    += $p['overhead'];
        $out['omitted']['voucher']     += $p['voucher'];
        $out['omitted']['other']       += $p['other'];
        $out['omitted']['contingency'] += $p['contingency'];
        $out['omitted']['recovered']   += $p['recovered'];
        if (round($p['profit'], 2) !== round($partialProfit, 2)) $out['drifting']++;
    }
    // The partial formula overstates profit by exactly the omitted net cost.
    $out['overstatement'] = round($out['partial_profit'] - $out['canonical_profit'], 2);
    $out['consistent']    = $out['drifting'] === 0;
    return $out;
}

// Everything the dashboard shows, from the one set of jobs.
// Margin, as a percentage of revenue — the first figure a director reads, so it
// has one definition: profit over revenue, one decimal, and NULL (shown as "—")
// when there is no revenue to divide by. Every screen and the CSV call this.
function mis_margin_pct($revenue, $profit) {
    $revenue = (float)$revenue;
    return $revenue > 0 ? round((float)$profit / $revenue * 100, 1) : null;
}

function mis_summary(array $F) {
    $jobs = mis_jobs($F);
    $blank = ['jobs'=>0, 'closed'=>0, 'open'=>0, 'mandays'=>0, 'revenue'=>0, 'labour'=>0,
              'expenses'=>0, 'subcon'=>0, 'cost'=>0, 'profit'=>0, 'late'=>0, 'delayDays'=>0,
              'delayCounted'=>0, 'invoiced'=>0, 'paid'=>0];
    $tot = $blank;
    $bySbu = []; $byActivity = []; $byOffice = []; $byInspector = []; $byIbo = [];
    $byClient = []; $byMonth = []; $byBoss = [];
    // MILESTONE 7. data.salary is an RBAC permission, not a module permission, so
    // it never asked whether this company has Money. The cost / profit / margin
    // columns it unlocks ARE Money (profitability) — and /mis is mapped to the
    // CORE reports module, so the route gate lets every company through.
    //
    // Set once here and carried in $S['seeSalary'] to BOTH the screen and the CSV,
    // so the report and its export can never disagree about what may be shown.
    // The MIS report itself is Operations data and is untouched: only the
    // profitability columns are withheld.
    $seeSalary = (!function_exists('licence_module_live') || licence_module_live('profitability'))
                 && function_exists('can_see_salary') && can_see_salary();
    // Phase 2 §28 — when the financial-truth switch is ON, cost/profit are the canonical engine's
    // (overhead, voucher, other, contingency and the client-recovered credit all included); when OFF
    // (default) they are the historical partial formula, unchanged. Only the two derived totals move —
    // the labour/expenses/subcon component columns stay the direct figures either way.
    $unified = function_exists('finance_truth_unified') ? finance_truth_unified() : false;
    // §28 (P9) — the invoiced figure honours the revenue reader switch. Ledger nets
    // for all these jobs are read once here so the per-job reader stays arithmetic.
    $ledgerMap = function_exists('revrecon_ledger_net_map') ? revrecon_ledger_net_map(array_map(fn($j) => (int)$j['id'], $jobs)) : [];
    $invOf = fn($j) => function_exists('job_invoiced_amount') ? job_invoiced_amount($j, $ledgerMap[(int)$j['id']] ?? 0) : (float)($j['invoice_amount'] ?? 0);
    // The same map primes job_money() inside job_profit(), so the revenue and the
    // invoiced columns of one row can never read two different sources.
    foreach ($jobs as &$j) $j['_ledger_net'] = $ledgerMap[(int)$j['id']] ?? 0.0; unset($j);

    $add = function (&$bucket, $key, $label, $j, $p, $delay) use ($blank, $unified, $invOf) {
        if ($key === '' || $key === null) { $key = '—'; $label = $label ?: '—'; }
        if (!isset($bucket[$key])) $bucket[$key] = $blank + ['label' => $label];
        $b = &$bucket[$key];
        $b['jobs']++;
        if (!empty($j['closed_flag'])) $b['closed']++; else $b['open']++;
        $b['mandays']  += $p['mandays'];
        $b['revenue']  += $p['credit'];
        $b['labour']   += $p['labour'];
        $b['expenses'] += $p['expenses'];
        $b['subcon']   += $p['subcon'];
        $b['cost']     += $unified ? $p['cost']   : ($p['labour'] + $p['expenses'] + $p['subcon']);
        $b['profit']   += $unified ? $p['profit'] : ($p['credit'] - $p['labour'] - $p['expenses'] - $p['subcon']);
        $b['invoiced'] += $invOf($j);
        $b['paid']     += (float)($j['payment_amount'] ?? 0);
        if ($delay !== null) { $b['delayCounted']++; $b['delayDays'] += $delay; if ($delay > 0) $b['late']++; }
    };

    // Narrowed to one branch, every figure is that branch's share; left wide,
    // it is the company's, and the two always add up.
    $scope = (int)($F['office'] ?? 0) ?: null;
    $fieldIds = mis_field_ids(); $fieldMandays = 0.0;   // utilisation counts field engineers' days only (V61 4a)
    foreach ($jobs as $j) {
        $raw = job_profit($j, $scope);
        $p = job_profit_scaled($raw, (float)($j['_share'] ?? 1.0));
        $delay = mis_schedule_delay($j);
        $month = substr((string)($j['inspection_end_date'] ?: $j['inspection_start_date'] ?: $j['scheduled_date']), 0, 7);

        $tot['jobs']++;
        if (!empty($j['closed_flag'])) $tot['closed']++; else $tot['open']++;
        $tot['mandays']  += $p['mandays'];
        if (isset($fieldIds[(int)($j['inspector_id'] ?? 0)])) $fieldMandays += $p['mandays'];
        $tot['revenue']  += $p['credit'];
        $tot['labour']   += $p['labour'];
        $tot['expenses'] += $p['expenses'];
        $tot['subcon']   += $p['subcon'];
        $tot['cost']     += $unified ? $p['cost']   : ($p['labour'] + $p['expenses'] + $p['subcon']);
        $tot['profit']   += $unified ? $p['profit'] : ($p['credit'] - $p['labour'] - $p['expenses'] - $p['subcon']);
        $tot['invoiced'] += $invOf($j);
        $tot['paid']     += (float)($j['payment_amount'] ?? 0);
        //  V61 item 6d (owner, 9 Dec 2026): money received is WITH GST, so it is shown beside the
        //  invoiced figure WITH GST (books total of the job's invoices; else the job's own invoice
        //  amount). Revenue and "invoiced" above stay before GST (owner, 5 Dec 2026).
        $g = function_exists('revrecon_ledger_gross') ? (float) revrecon_ledger_gross((int)$j['id']) : 0.0;
        if ($g <= 0 && !empty($j['invoice_raised'])) $g = (float)($j['invoice_amount'] ?? 0);
        $tot['invoicedGross'] = ($tot['invoicedGross'] ?? 0) + $g;
        if ($delay !== null) { $tot['delayCounted']++; $tot['delayDays'] += $delay; if ($delay > 0) $tot['late']++; }

        $add($bySbu,      (string)$j['sbu'], sbu_label($j['sbu']), $j, $p, $delay);
        $add($byActivity, (string)($j['activity_id'] ?? ''),
             $j['activity_id'] ? (lk_value_path($j['activity_id']) ?: (string)$j['activity_id']) : 'No activity code', $j, $p, $delay);
        $add($byOffice,   (string)($j['executing_office_id'] ?? ''), $j['office_name'] ?: 'No branch', $j, $p, $delay);
        $add($byInspector,(string)($j['inspector_id'] ?? ''), $j['inspector_name'] ?: 'Not allocated', $j, $p, $delay);
        $ibo = (int)($j['contracting_office_id'] ?: $j['ibo_office_id']);
        $add($byIbo,      (string)$ibo, $ibo ? (office_name($ibo) ?: '—') : 'No contracting ' . Tl('office'), $j, $p, $delay);
        $add($byClient,   (string)($j['client_id'] ?? ''),
             trim((string)($j['display_name'] ?: $j['legal_name'])) ?: 'No ' . Tl('client'), $j, $p, $delay);
        //  V69 — a job running across months lands in each month by its days there.
        if (function_exists('job_is_spread') && job_is_spread($j)) {
            [$js, $je] = job_span_dates($j);
            $m0 = substr(max($js, (string)$F['from']), 0, 7); $m1 = substr(min($je, (string)$F['to']), 0, 7);
            for ($mm = $m0; $mm <= $m1; $mm = date('Y-m', strtotime($mm . '-01 +1 month'))) {
                $ms = max($mm . '-01', (string)$F['from']); $me = min(date('Y-m-t', strtotime($mm . '-01')), (string)$F['to']);
                $shM = job_period_share($j, $ms, $me);
                if ($shM > 0) $add($byMonth, $mm, date('M Y', strtotime($mm . '-01')), $j, job_profit_scaled($raw, $shM), $mm === $month ? $delay : null);
            }
        } else
        $add($byMonth,    $month, $month ? date('M Y', strtotime($month . '-01')) : '—', $j, $p, $delay);
        $add($byBoss,     (string)($j['boss_id'] ?? ''), $j['boss_number'] ?: 'No ' . T_no('boss'), $j, $p, $delay);
    }

    // The shared cost of the branch, from the month-end run. Not pushed onto a
    // job — shown alongside, so the Business Unit line can be read both ways.
    $shared = mis_shared_by_sbu($F);

    $sortByProfit = function ($x) { uasort($x, function ($a, $b) { return $b['profit'] <=> $a['profit']; }); return $x; };
    $sortByJobs   = function ($x) { uasort($x, function ($a, $b) { return $b['jobs'] <=> $a['jobs']; }); return $x; };
    ksort($byMonth);

    $avail = mis_available_days($F);
    return [
        'jobs' => $jobs, 'tot' => $tot, 'seeSalary' => $seeSalary,
        'available' => $avail, 'fieldMandays' => round($fieldMandays, 1),
        'utilisation' => $avail > 0 ? round($fieldMandays / $avail * 100, 1) : null,
        'lastYear' => mis_last_year($F),
        'bySbu' => $sortByProfit($bySbu), 'byActivity' => $sortByProfit($byActivity),
        'byOffice' => $sortByProfit($byOffice), 'byInspector' => $sortByJobs($byInspector),
        'byIbo' => $sortByJobs($byIbo), 'byClient' => $sortByProfit($byClient),
        'byMonth' => $byMonth, 'byBoss' => $sortByProfit($byBoss),
        'shared' => $shared,
        'sharedTotal' => array_sum(array_column($shared, 'amount')),
        // V69 — Billed counts only once an invoice is issued, by its date (before GST, less credit notes).
        'billed' => billed_in_period($F['from'], $F['to'], (int)$F['office'], (int)$F['client'], (string)$F['sbu']),
        'notBilled' => mis_not_billed($F, min((string)$F['to'], date('Y-m-d'))),
    ];
}

// V69 (owner, 10 Dec 2026) — "Work done, not yet billed" up to a date: for every job with work
// on or before $to, the part of its fee already worked (day split, as profit uses) less what has
// been invoiced on that job, never below nothing on any one job. An advance on one job does not
// hide unbilled work on another. Same filters and scope as mis_jobs().
function mis_not_billed(array $F, $to = null) {
    $to = (string)($to ?? $F['to']);
    $G = $F; $G['from'] = '2000-01-01'; $G['to'] = $to;
    $jobs = mis_jobs($G);
    $ledgerMap = function_exists('revrecon_ledger_net_map') ? revrecon_ledger_net_map(array_map(fn($j) => (int)$j['id'], $jobs)) : [];
    $scope = !empty($F['office']) ? (int)$F['office'] : null;
    $amt = 0.0; $n = 0;
    foreach ($jobs as $j) {
        if (strtoupper((string)($j['dep_status'] ?? '')) === 'CANCELLED') continue;
        $m = job_money($j);
        $full = (float)$m['invoice'];
        if ($full <= 0) continue;
        $mine = $scope ? (float)job_revenue_for($j, $scope) : $full;
        if ($mine <= 0) continue;
        $billed = function_exists('job_invoiced_amount') ? (float)job_invoiced_amount($j, $ledgerMap[(int)$j['id']] ?? 0) : (float)($j['invoice_amount'] ?? 0);
        $left = max(0.0, $full * (float)$j['_share'] - $billed) * ($mine / $full);
        if ($left >= 0.5) { $amt += $left; $n++; }
    }
    return ['amount' => round($amt, 2), 'jobs' => $n, 'to' => $to];
}

// How many days the engineers in this period actually had. Utilisation is
// man-days worked against days available — without the second half it is a
// count, not a percentage, and a count cannot tell you whether a branch is
// stretched or idle.
// Utilisation for a date range, using EXACTLY the definition the management
// dashboard already uses — billable engineer-days over available engineer-days.
// Written as its own function so the director's home screen and the MIS screen
// can never drift apart and quote two different numbers for the same thing.
function mis_utilisation($from, $to, $officeId = 0, $inspectorId = 0) {
    $F = ['from' => $from, 'to' => $to, 'office' => (int)$officeId, 'inspector' => (int)$inspectorId];
    $avail = mis_available_days($F);
    // The days actually worked, over the same window and the same scope. The
    // revenue date used elsewhere is the inspection end, so it is used here too.
    [$w, $a] = scope_clause('j.executing_office_id', 'j.sbu');
    $rd = "COALESCE(NULLIF(j.inspection_end_date,''), NULLIF(j.scheduled_date,''), j.created_at)";
    //  V69 — a job running across months counts its days in this window (job_period_share).
    [$pw, $pa] = job_period_sql($from, $to, 'j');
    $sql = "SELECT * FROM jobs j WHERE $w AND (($rd >= ? AND $rd <= ?) OR $pw)";
    $args = array_merge($a, [$from, $to], $pa);
    if ($officeId)    { $sql .= " AND j.executing_office_id = ?"; $args[] = (int)$officeId; }
    if ($inspectorId) { $sql .= " AND j.inspector_id = ?";        $args[] = (int)$inspectorId; }
    $worked = 0.0; $field = mis_field_ids();
    foreach (ops_all($sql, $args) as $j) {
        if (!isset($field[(int)($j['inspector_id'] ?? 0)])) continue;
        if (job_is_spread($j)) { $worked += (float)job_mandays($j) * job_period_share($j, $from, $to); continue; }
        $d = substr((string)(($j['inspection_end_date'] ?? '') ?: (($j['scheduled_date'] ?? '') ?: ($j['created_at'] ?? ''))), 0, 10);
        if ($d >= substr((string)$from, 0, 10) && $d <= (string)$to) $worked += (float)job_mandays($j);
    }
    return [
        'worked'    => round($worked, 1),
        'available' => $avail,
        'pct'       => $avail > 0 ? round($worked / $avail * 100, 1) : null,
    ];
}

// ----------------------------------------------------------------------------
//  PER-PERSON UTILISATION — WHO APPEARS IN THE BREAKDOWN, AND WHY
// ----------------------------------------------------------------------------
//  This is the "how much of each person's month did we actually use" table on the
//  reports screen. It sits here, next to mis_available_days(), because the two
//  must agree about who counts: one is the numerator's row list, the other the
//  capacity denominator, and when they disagreed the screen contradicted itself.
//
//  R2 (Gate 6B) — SOMEBODY HIRED BUT NOT YET JOINED IS NOT IN THIS TABLE.
//
//  mis_available_days() counts only status='ACTIVE' people, so a joining-pending
//  person was never in the capacity figure — yet the breakdown listed them with
//  zero days used. A branch manager reads that row as either "this person is
//  sitting idle, chase them" (they cannot work yet — they have not started) or
//  "this report is wrong", and either way the rows that DO mean idle capacity are
//  harder to pick out of the list.
//
//  The exclusion is deliberately applied HERE and nowhere else. inspectors_list()
//  is shared by the requisition form, the voucher list, the person-linking picker
//  on the user form and the timesheet, where a person who starts next week SHOULD
//  appear — that is how their login and paperwork exist before day one. So this
//  one report, whose question does not apply to them, filters its own rows, and
//  the shared reader keeps the meaning every other screen depends on.
//
//  "Not yet available for work" is not "hidden from the business": the same
//  person stays on the team register, stays selectable in this screen's own
//  person filter, and is named on the availability board as hired but not yet
//  joined. A leaver is NOT excluded — they may well have worked during the period
//  being reported, and dropping their days would understate what was delivered.
//
//  @param array  $jobs        the period's execution records, already scoped
//  @param int    $workingDays working days in the period (the denominator)
//  @param string $filterInsp  the person filter; when set, only people with
//                             recorded days are listed
function mis_person_utilisation(array $jobs, $workingDays, $filterInsp = '') {
    $workingDays = (int) $workingDays;
    $notStartedYet = function_exists('wf_joining_pending_ids') ? wf_joining_pending_ids() : [];
    $out = [];
    $field = mis_field_ids();   // V61 4a: field engineers only, as the capacity denominator
    foreach (inspectors_list(false) as $ins) {
        if (isset($notStartedYet[(int) $ins['id']])) continue;
        if (!isset($field[(int) $ins['id']])) continue;
        $md = 0;
        foreach ($jobs as $j) if ($j['ins_id'] == $ins['id']) $md += job_mandays($j);
        if ($md > 0 || (string) $filterInsp === '') {
            $out[] = ['name' => $ins['name'], 'mandays' => $md, 'working' => $workingDays,
                      'pct' => $workingDays ? round($md / $workingDays * 100) : 0];
        }
    }
    return $out;
}

//  UTILISATION — ONE DEFINITION (owner, 9 Dec 2026 — V61 item 4a)
//  Field engineers only: our own people (not freelancers or sub-contractors) whose team role is
//  FIELD — the same "field team" rule as the availability board (res_resource_sql / res_company_sql
//  in lib/workforce.php). Coordinators, managers, finance and sales are not engineer capacity.
//  And only the working days that have passed: a year that is half over is measured against its
//  first half, not against months that have not happened yet.
function mis_field_sql($a = '') {
    $co = function_exists('res_company_sql') ? res_company_sql($a) : "COALESCE({$a}staff_kind,'ASSET') NOT IN ('FREELANCER','SUBCON')";
    return "COALESCE(NULLIF({$a}team_role,''),'FIELD')='FIELD' AND $co";
}
//  Ids of every field engineer (any status — a leaver's days in the period still count as worked).
function mis_field_ids() {
    static $ids = null;
    if ($ids === null) { $ids = []; foreach (ops_all("SELECT id FROM inspectors WHERE " . mis_field_sql()) ?: [] as $r) $ids[(int)$r['id']] = true; }
    return $ids;
}
//  Working days from $from to $to, never past today; whole months use working_days_in_month(),
//  a part month counts its own days (Sundays and holidays off, as working_days_in_month does).
function mis_working_days_elapsed($from, $to) {
    $today = date('Y-m-d');
    $to = substr((string)$to, 0, 10); $from = substr((string)$from, 0, 10);
    if ($to > $today) $to = $today;
    if ($from === '' || $to === '' || $to < $from) return 0;
    $days = 0; $ts = strtotime(date('Y-m-01', strtotime($from)));
    while ($ts <= strtotime($to)) {
        $mFirst = date('Y-m-01', $ts); $mLast = date('Y-m-t', $ts);
        if ($mFirst >= $from && $mLast <= $to) {
            $days += working_days_in_month((int)date('Y', $ts), (int)date('n', $ts));
        } else {
            $a = max($mFirst, $from); $b = min($mLast, $to);
            $hol = [];
            foreach (ops_all("SELECT hol_date FROM holidays WHERE hol_date>=? AND hol_date<=?", [$a, $b]) ?: [] as $h) $hol[substr((string)$h['hol_date'], 0, 10)] = true;
            for ($d = strtotime($a); $d <= strtotime($b); $d += 86400) {
                $ds = date('Y-m-d', $d);
                if ((int)date('w', $d) !== 0 && !isset($hol[$ds])) $days++;
            }
        }
        $ts = strtotime($mFirst . ' +1 month');
    }
    return $days;
}
function mis_available_days(array $F) {
    // The field engineers who appear in the period, or every active one when the
    // filter does not name a person.
    $w = ["status='ACTIVE'", mis_field_sql()]; $a = [];
    if ($F['inspector']) { $w[] = 'id = ?'; $a[] = $F['inspector']; }
    if ($F['office'])    { $w[] = 'home_office_id = ?'; $a[] = $F['office']; }
    $n = (int)ops_val("SELECT COUNT(*) FROM inspectors WHERE " . implode(' AND ', $w), $a);
    if (!$n) return 0;
    // Working days the filter covers that have already passed.
    return $n * mis_working_days_elapsed($F['from'], $F['to']);
}

// The same period, one year earlier. Everything else about the filter is kept,
// so "up on last year" means up on the same slice of last year and not on some
// other set of work.
function mis_last_year(array $F) {
    $back = function ($d) { return date('Y-m-d', strtotime($d . ' -1 year')); };
    $P = $F;
    $P['from'] = $back($F['from']);
    $P['to']   = $back($F['to']);
    $jobs = mis_jobs($P);
    $out = ['jobs' => 0, 'revenue' => 0, 'cost' => 0, 'profit' => 0, 'mandays' => 0,
            'from' => $P['from'], 'to' => $P['to']];
    $scope = (int)($P['office'] ?? 0) ?: null;
    foreach ($jobs as $j) {
        $p = job_profit_period($j, $scope);
        $out['jobs']++;
        $out['mandays'] += $p['mandays'];
        $out['revenue'] += $p['credit'];
        $out['cost']    += $p['labour'] + $p['expenses'] + $p['subcon'];
        $out['profit']  += $p['credit'] - $p['labour'] - $p['expenses'] - $p['subcon'];
    }
    return $out;
}
//  Revenue for a date range by the MIS rule above (owner, 9 Dec 2026 — V61 item 3): the Home
//  "Work done (FY)" (was "Revenue booked"), its year-on-year, "Against target" and "Top clients" read this, so Home
//  and MIS quote the same revenue. A person limited to one branch gets that branch's share, as the
//  MIS screen does when narrowed to a branch. Returns ['revenue' => float, 'byClient' => [name => v]].
function mis_revenue_period($from, $to) {
    $F = ['from' => $from, 'to' => $to, 'sbu' => '', 'activity' => '', 'office' => 0,
          'inspector' => 0, 'ibo' => 0, 'client' => 0];
    $sc = function_exists('scope_offices') ? scope_offices() : 'ALL';
    if (is_array($sc) && count($sc) === 1) $F['office'] = (int) reset($sc);
    $jobs = mis_jobs($F);
    $ledgerMap = function_exists('revrecon_ledger_net_map') ? revrecon_ledger_net_map(array_map(fn($j) => (int)$j['id'], $jobs)) : [];
    $scope = (int)$F['office'] ?: null;
    $out = ['revenue' => 0.0, 'byClient' => []];
    foreach ($jobs as $j) {
        $j['_ledger_net'] = $ledgerMap[(int)$j['id']] ?? 0.0;
        $v = (float) job_profit_period($j, $scope)['credit'];
        $out['revenue'] += $v;
        $name = trim((string)($j['display_name'] ?: $j['legal_name'])) ?: '—';
        $out['byClient'][$name] = ($out['byClient'][$name] ?? 0) + $v;
    }
    arsort($out['byClient']);
    return $out;
}
// "+18.4%" / "−6%" / '' when there is nothing to compare against.
function mis_change($now, $then) {
    $then = (float)$then;
    if (abs($then) < 0.005) return null;
    return round((((float)$now - $then) / abs($then)) * 100, 1);
}

// What the month-end run allocated to each Business Unit over the filtered period. This
// is the branch manager, the coordinator, the rent — the costs that belong to
// a business unit but not to any one job.
function mis_shared_by_sbu(array $F) {
    $months = [];
    $ts = strtotime($F['from']); $end = strtotime($F['to']);
    while ($ts <= $end) { $months[] = [(int)date('Y', $ts), (int)date('n', $ts)]; $ts = strtotime(date('Y-m-01', $ts) . ' +1 month'); }
    if (!$months) return [];
    $ors = []; $args = [];
    foreach ($months as [$y, $m]) { $ors[] = '(yr=? AND mon=?)'; $args[] = $y; $args[] = $m; }
    $w = '(' . implode(' OR ', $ors) . ')';
    if ($F['office']) { $w .= ' AND office_id = ?'; $args[] = $F['office']; }
    if ($F['sbu'] !== '') { $w .= ' AND sbu = ?'; $args[] = $F['sbu']; }
    // Only the costs that are NOT already on a job. A worked day and a
    // sub-contractor are both in the direct cost above; adding them again here
    // is the double count this screen exists to avoid.
    $w .= " AND source_kind NOT IN ('INSPECTOR_WORKED', 'SUBCON')";
    $rows = ops_all("SELECT sbu, COALESCE(SUM(amount),0) amount FROM cost_allocations WHERE $w GROUP BY sbu", $args);
    $out = [];
    foreach ($rows as $r) if ((float)$r['amount'] != 0) $out[(string)$r['sbu']] = ['amount' => (float)$r['amount']];
    return $out;
}

function sbu_label($code) {
    static $opts = null;
    if ($opts === null) $opts = lk_options_or('sbu', OPS_SBUS);
    $code = (string)$code;
    return $code === '' ? 'No ' . Tl('sbu') : ($opts[$code] ?? $code);
}
function office_name($id) {
    static $cache = [];
    $id = (int)$id; if (!$id) return '';
    if (!array_key_exists($id, $cache)) $cache[$id] = (string)ops_val("SELECT name FROM offices WHERE id=?", [$id]);
    return $cache[$id];
}

// ---------------------------------------------------------------------------
//  The screen
// ---------------------------------------------------------------------------
// The MIS puts operations and money side by side, so it is for people who may
// see both (owner, 10 Nov 2026: a Finance login with only the Financial
// dashboard ticked was shown it). Administrators and masters always.
function mis_can() {
    // It reads jobs and money: no Operations, nothing to show (and a master who
    // has bought only core administration is not let in either).
    if (function_exists('licence_enabled') && !licence_enabled('operations')) return false;
    return (function_exists('is_admin_level') && is_admin_level()) || (function_exists('is_master') && is_master())
        || (can('dash.operations') && can('dash.financial'));
}
function ops_mis($method) {
    ops_require(mis_can(), 'The management dashboard needs both the Operations and the Financial dashboard (Users → role → Insights).');
    $F = mis_filters();
    $S = mis_summary($F);

    if (($_GET['export'] ?? '') !== '') {
        mis_export($_GET['export'], $F, $S);
        return;
    }

    view('ops/mis', [
        'F' => $F, 'S' => $S,
        'sbuOpts' => lk_options_or('sbu', OPS_SBUS),
        'activityOpts' => mis_activity_options(),
        'offices' => ops_all("SELECT id, name, code FROM offices WHERE COALESCE(is_active,1)=1 ORDER BY is_ahmedabad DESC, name"),
        'inspectors' => ops_all("SELECT id, name FROM inspectors ORDER BY name"),
        'clients' => ops_all("SELECT id, legal_name, display_name FROM business_partners WHERE is_client=1 AND " . partner_office_sql() . " ORDER BY legal_name"),
    ]);
}

// Activity codes that have actually been used, so the filter is not a list of
// every code ever invented.
function mis_activity_options() {
    $rows = ops_all("SELECT DISTINCT activity_id FROM jobs WHERE activity_id IS NOT NULL");
    $out = [];
    foreach ($rows as $r) {
        $lbl = lk_value_path($r['activity_id']);
        if ($lbl) $out[(string)$r['activity_id']] = $lbl;
    }
    asort($out);
    return $out;
}

// Any table on the screen, as a spreadsheet. Same numbers, same filters — a
// figure that cannot be exported is a figure somebody will retype by hand.
function mis_export($what, array $F, array $S) {
    $sets = [
        'sbu'       => ['bySbu', T('sbu')],
        'activity'  => ['byActivity', 'Activity code'],
        'office'    => ['byOffice', T('office')],
        'inspector' => ['byInspector', TH('engineer')],
        'ibo'       => ['byIbo', 'Contracting ' . Tl('office')],
        'client'    => ['byClient', T('client')],
        'month'     => ['byMonth', 'Month'],
        'boss'      => ['byBoss', T('boss')],
    ];
    if (!isset($sets[$what])) { flash('Nothing to export.', 'error'); redirect('/mis'); }
    [$key, $label] = $sets[$what];
    $seeSalary = $S['seeSalary'];
    $head = [$label, 'Inspections', 'Closed', 'Open', 'Man-days', 'Work done', 'Late', 'Avg delay (days, minus = early)'];
    if ($seeSalary) $head = array_merge($head, ['Engineer time', 'Expenses', 'Sub-contractor', 'Total direct cost', 'Profit', 'Margin %']);
    $rows = [$head];
    foreach ($S[$key] as $r) {
        $line = [$r['label'], $r['jobs'], $r['closed'], $r['open'], round($r['mandays'], 2), round($r['revenue'], 2),
                 $r['late'], $r['delayCounted'] ? round($r['delayDays'] / $r['delayCounted'], 1) : ''];
        if ($seeSalary) $line = array_merge($line, [round($r['labour'], 2), round($r['expenses'], 2),
            round($r['subcon'], 2), round($r['cost'], 2), round($r['profit'], 2),
            mis_margin_pct($r['revenue'], $r['profit']) ?? '']);
        $rows[] = $line;
    }
    $name = 'mis-' . $what . '-' . $F['fy'] . ($F['m'] !== '' ? '-' . $F['m'] : '') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $name . '"');
    echo "\xEF\xBB\xBF";
    $fh = fopen('php://output', 'w');
    foreach ($rows as $r) fputcsv($fh, $r);
    fclose($fh);
}
