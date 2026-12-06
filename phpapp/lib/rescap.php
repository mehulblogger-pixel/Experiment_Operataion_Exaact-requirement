<?php
// ============================================================================
//  RESOURCE SCREENS — Availability · Capacity · Register (owner, 3 Dec 2026).
//
//  The owner's three phone pictures, built in the Operations-home look and
//  approved with eight answers:
//    1  the look as pictured; tab strip Availability · Capacity · Register · Board
//    2  A — demand counted in DAYS from each waiting call's own dates
//         (sched_resolve(): one day, a run of days, chosen dates, a pattern,
//         a month; a call sold per half man-day counts ½ a day)
//    3  A — "project" is the client
//    4  an Office filter (not region) for now
//    5  a Qualification filter from the engineer's skills and VALID certificates
//    6  A — Allocate from a person's card: pick a waiting call, its own
//         allocation screen opens with this engineer already chosen
//    7  Availability, Capacity and Register offered for the phone bottom bar
//    8  they replace /availability and /capacity-outlook (same addresses, same
//       gates); the Register is its own page under the Capacity outlook's gate
//
//  Every figure is read from what the app already records, through the
//  existing engines — nothing is typed again, nothing new is stored:
//    people & day status     inspector_availability(), availability_matrix(), free_window()
//    free inspector-days     tosrm_capacity_horizon() (unchanged — its figures are reused)
//    calls waiting           sched_unallocated_calls() (the "No engineer yet" rule)
//    a call's days           sched_resolve(), call_line_day_unit() for a half man-day
//    deputations booked      jobs with a person that hold them (res_job_holds_sql), sched_resolve()
//    hold state              tosrm_assign_state() — Tentative = Held, else Booked
//    valid certificates      inspector_certs + credential_status() (Valid / Expiring soon)
//
//  It adds no permission, no status and no transition: each page is opened by
//  the handler and the gate it already had (lib/workforce.php, lib/tosrm.php).
// ============================================================================

//  How far ahead a person's free run is read — on the Availability cards and in the
//  board's "Who is free on a date" check, so the two always agree. Owner, 3 Dec 2026
//  (answer 4 A, "30 days is ok"): a company setting on Settings → Display & terms,
//  starting at 30 days, kept between 1 and 365 (the range of the certificate warning
//  window). Changes are kept in History (lib/ops.php settings save).
const RC_LOOKAHEAD_DEFAULT = 30;
function rc_lookahead_days() {
    $d = function_exists('setting_get') ? (int) setting_get('availability_lookahead_days', (string) RC_LOOKAHEAD_DEFAULT) : RC_LOOKAHEAD_DEFAULT;
    return ($d >= 1 && $d <= 365) ? $d : RC_LOOKAHEAD_DEFAULT;
}

//  Who may open the Capacity outlook — and so the Register, which takes the very same
//  gate (owner, answer 8): the check ops_tosrm_admin() makes, plus the route's Jobs
//  module gate. Grants nothing; it only says what the dispatcher already decides.
function rc_capacity_can() {
    $gate = (function_exists('can') && can('mod.calls.edit')) || (function_exists('is_coordinator_level') && is_coordinator_level()) || (function_exists('is_master') && is_master());
    //  The route's module gate (ops_route_module_map: Jobs) — asked of a Master Admin too,
    //  exactly as the dispatcher asks it, so a plan without Operations never shows it.
    return $gate && (!function_exists('can') || can('mod.jobs.view'));
}

//  ISO weeks of a span: [label, from, to, n].
function rc_weeks($from, $to) {
    $out = [];
    foreach (day_span($from, $to) as $d) {
        $wk = date('o-\WW', strtotime($d));
        if (!isset($out[$wk])) $out[$wk] = ['label' => $wk, 'from' => $d, 'to' => $d];
        $out[$wk]['to'] = $d;
    }
    $i = 0; foreach ($out as &$w) $w['n'] = ++$i;
    unset($w);
    return $out;
}

//  A waiting call counts ½ a day when it was sold per half man-day (the call's
//  quotation line, HM-05) — the only half-day fact a call carries before allocation.
function rc_call_day_factor($call) {
    if (function_exists('call_line_day_unit')) {
        try { if ((call_line_day_unit($call)[0] ?? '') === 'HALF') return 0.5; } catch (Throwable $e) {}
    }
    return 1.0;
}

//  One waiting call's days inside a period, from its own dates (answer 2):
//  ['dates' => [...], 'factor' => 1|0.5, 'days' => count × factor].
function rc_call_days($call, $from, $to) {
    $r = function_exists('sched_resolve') ? sched_resolve($call, null, null, (int)($call['client_id'] ?? 0) ?: null) : ['dates' => []];
    $dates = array_values(array_filter((array)($r['dates'] ?? []), fn($d) => $d >= $from && $d <= $to));
    $f = rc_call_day_factor($call);
    return ['dates' => $dates, 'factor' => $f, 'days' => count($dates) * $f];
}

//  The calls waiting for an engineer — exactly the "No engineer yet" list
//  (sched_unallocated_calls), read back whole so each one's dates can be resolved.
function rc_waiting_calls($offices, $limit = 500) {
    $ids = array_map(fn($c) => (int)$c['id'], function_exists('sched_unallocated_calls') ? sched_unallocated_calls($offices, $limit) : []);
    if (!$ids) return [];
    try {
        return ops_all("SELECT c.*, COALESCE(NULLIF(bp.display_name,''), bp.legal_name) client_name
                        FROM calls c LEFT JOIN business_partners bp ON bp.id=c.client_id
                        WHERE c.id IN (" . implode(',', $ids) . ")
                        ORDER BY CASE WHEN c.inspection_required_date='' THEN 1 ELSE 0 END, c.inspection_required_date, c.id") ?: [];
    } catch (Throwable $e) { return []; }
}

//  OK · Partial · Shortage for a week (answer 2). No threshold of its own:
//  OK = the free days cover the demand; Partial = some of it; Shortage = none of it.
function rc_signal($demandDays, $freeDays) {
    if ($demandDays <= 0 || $freeDays >= $demandDays) return 'OK';
    return $freeDays > 0 ? 'PARTIAL' : 'SHORTAGE';
}
function rc_signal_pill($sig) {
    [$l, $c] = ['OK' => ['OK', 'p-ok'], 'PARTIAL' => ['Partial', 'p-warn'], 'SHORTAGE' => ['Shortage', 'p-bad']][$sig] ?? ['OK', 'p-ok'];
    return '<span class="sxw-due ' . $c . '">' . e($l) . '</span>';
}
//  1, 1.5, 2 — a day figure without trailing zeros.
function rc_fmt_days($v) { return rtrim(rtrim(number_format((float)$v, 1, '.', ''), '0'), '.'); }

//  Narrow the viewer's offices to one office (answer 4) — never wider than their scope.
function rc_office_scope($offices, $officeId) {
    $officeId = (int)$officeId;
    if (!$officeId) return $offices;
    if ($offices === 'ALL') return [$officeId];
    return in_array($officeId, array_map('intval', (array)$offices), true) ? [$officeId] : [];
}
//  The offices a filter offers: those in the viewer's scope.
function rc_office_options($offices) {
    $all = function_exists('offices_list') ? (offices_list() ?: []) : [];
    if ($offices === 'ALL') return $all;
    $in = array_map('intval', (array)$offices);
    return array_values(array_filter($all, fn($o) => in_array((int)$o['id'], $in, true)));
}

//  The Capacity outlook, week by week (answer 2). The existing figures are the existing
//  function's (tosrm_capacity_horizon: supply, demand calls, gap, tight) — unchanged —
//  and to each week this adds the days already on deputations, the DEMAND DAYS of the
//  calls waiting and the GAP in days (demand days − free days).
function rc_capacity($offices, $from, $to) {
    $weeks = [];
    foreach (rc_weeks($from, $to) as $wk => $w) $weeks[$wk] = $w + ['supply' => 0, 'demand' => 0, 'gap' => 0, 'tight' => false, 'job' => 0, 'demand_days' => 0.0, 'calls_in' => 0];
    if (function_exists('tosrm_capacity_horizon')) foreach (tosrm_capacity_horizon($offices, $from, $to) as $b) {
        if (isset($weeks[$b['label']])) foreach (['supply', 'demand', 'gap', 'tight'] as $k) $weeks[$b['label']][$k] = $b[$k];
    }
    //  Days already on a deputation (working days only — the same rule as supply).
    [$matrix, $days, $people] = availability_matrix($offices, $from, $to);
    $wd = [];
    foreach ($days as $d) {
        $wk = date('o-\WW', strtotime($d));
        foreach ($people as $p) {
            $o = (int)($p['home_office_id'] ?? 0) ?: null;
            $k = $d . ':' . (int)$o;
            $working = $wd[$k] ?? ($wd[$k] = function_exists('is_working_day') ? is_working_day($d, $o) : (date('N', strtotime($d)) < 6));
            if ($working && ($matrix[(int)$p['id']][$d] ?? '') === 'ON_JOB') $weeks[$wk]['job']++;
        }
    }
    //  Demand days: each waiting call's own dates inside the period.
    foreach (rc_waiting_calls($offices) as $c) {
        $cd = rc_call_days($c, $from, $to);
        $seen = [];
        foreach ($cd['dates'] as $d) {
            $wk = date('o-\WW', strtotime($d));
            if (!isset($weeks[$wk])) continue;
            $weeks[$wk]['demand_days'] += $cd['factor'];
            $seen[$wk] = true;
        }
        foreach (array_keys($seen) as $wk) $weeks[$wk]['calls_in']++;
    }
    foreach ($weeks as &$w) {
        $w['free'] = (int)$w['supply'];
        $w['gap_days'] = $w['demand_days'] - $w['free'];
        $w['signal'] = rc_signal($w['demand_days'], $w['free']);
    }
    unset($w);
    return array_values($weeks);
}

//  Deputations with a person on them whose working dates fall in the period —
//  the bookings of the Register. Held = Tentative, Booked = Confirmed.
function rc_bookings($offices, $from, $to, $held = '') {
    $w = function_exists('tosrm_call_office_sql') ? tosrm_call_office_sql($offices, 'c') : '1=1';
    try {
        $rows = ops_all("SELECT j.*, c.call_code, c.client_id, c.inspection_type call_inspection_type,
                                COALESCE(NULLIF(bp.display_name,''), bp.legal_name) client_name,
                                i.name inspector_name, i.staff_kind, s.agency subcon_agency
                         FROM jobs j JOIN calls c ON c.id=j.call_id
                         LEFT JOIN business_partners bp ON bp.id=c.client_id
                         LEFT JOIN inspectors i ON i.id=j.inspector_id
                         LEFT JOIN subcons s ON s.id=j.subcon_id
                         WHERE $w AND (j.inspector_id IS NOT NULL OR j.subcon_id IS NOT NULL) AND " . res_job_holds_sql('j.') . "
                           AND COALESCE(j.closed_flag,0)=0") ?: [];
    } catch (Throwable $e) { return []; }
    $out = [];
    foreach ($rows as $j) {
        $r = sched_resolve($j);
        $dates = array_values(array_filter($r['dates'] ?? [], fn($d) => $d >= $from && $d <= $to));
        if (!$dates) continue;
        $j['held'] = function_exists('tosrm_assign_state') ? tosrm_assign_state($j) : ((string)($j['assign_state'] ?? '') ?: 'CONFIRMED');
        if ($held === 'HELD' && $j['held'] !== 'TENTATIVE') continue;
        if ($held === 'BOOKED' && $j['held'] === 'TENTATIVE') continue;
        $f = function_exists('job_day_factor') ? job_day_factor($j) : 1.0;
        $j['in_dates'] = $dates; $j['factor'] = $f; $j['days_in'] = count($dates) * $f;
        $out[] = $j;
    }
    return $out;
}

//  The Register's week rows: Demand · Booked · Free days and OK / Partial / Shortage.
function rc_register_weeks(array $weeks, array $book) {
    foreach ($weeks as &$w) {
        $w['booked_days'] = 0.0; $w['jobs'] = [];
        foreach ($book as $j) {
            $n = count(array_filter($j['in_dates'], fn($d) => $d >= $w['from'] && $d <= $w['to']));
            if (!$n) continue;
            $w['booked_days'] += $n * $j['factor'];
            $w['jobs'][] = $j + ['wk_days' => $n * $j['factor']];
        }
    }
    unset($w);
    return $weeks;
}

// ---- Qualification filter (answer 5) ---------------------------------------
//  What each person holds that the filter can match on: their skills (Masters →
//  Skill, where VT is "Visual") and their VALID certificates — credential_status()
//  Valid or Expiring soon (an expired, rejected or superseded one does not count).
//  Returns [inspectorId => [key => label]]; keys are 's:<skill id>' / 'c:<name>'.
function rc_person_quals(array $ids) {
    $ids = array_values(array_filter(array_map('intval', $ids)));
    if (!$ids) return [];
    $in = implode(',', $ids);
    $out = []; $lk = [];
    try {
        foreach (ops_all("SELECT id, COALESCE(skill_ids,'') skill_ids FROM inspectors WHERE id IN ($in)") ?: [] as $r)
            foreach (array_filter(array_map('intval', explode(',', (string)$r['skill_ids']))) as $sid) {
                $v = array_key_exists($sid, $lk) ? $lk[$sid] : ($lk[$sid] = function_exists('lk_value') ? lk_value($sid) : null);
                if ($v && trim((string)$v['label']) !== '') $out[(int)$r['id']]['s:' . $sid] = (string)$v['label'];
            }
    } catch (Throwable $e) {}
    $lib = [];
    try { foreach (ops_all("SELECT id, code, name FROM qualifications") ?: [] as $q) $lib[(int)$q['id']] = trim((string)($q['name'] ?: $q['code'])); } catch (Throwable $e) {}
    try {
        $certs = ops_all("SELECT * FROM inspector_certs WHERE inspector_id IN ($in)") ?: [];
    } catch (Throwable $e) { $certs = []; }
    foreach ($certs as $c) {
        $st = function_exists('credential_status') ? credential_status($c) : (((string)($c['valid_to'] ?? '') === '' || $c['valid_to'] >= date('Y-m-d')) ? 'VALID' : 'EXPIRED');
        if (!in_array($st, ['VALID', 'EXPIRING'], true)) continue;
        $label = trim((string)(($lib[(int)($c['qualification_id'] ?? 0)] ?? '') ?: ($c['name'] ?? '')));
        if ($label === '') continue;
        $out[(int)$c['inspector_id']]['c:' . mb_strtolower($label)] = $label;
    }
    return $out;
}
//  The filter's choices — only what somebody in view actually holds: [key => label],
//  skills first then certificates, each alphabetical.
function rc_qual_options(array $quals) {
    $s = []; $c = [];
    foreach ($quals as $held) foreach ($held as $k => $l) { if ($k[0] === 's') $s[$k] = $l; else $c[$k] = $l; }
    asort($s, SORT_NATURAL | SORT_FLAG_CASE); asort($c, SORT_NATURAL | SORT_FLAG_CASE);
    return ['skills' => $s, 'certs' => $c];
}
function rc_filter_qual(array $people, $qual, array $quals) {
    $qual = (string)$qual;
    if ($qual === '') return $people;
    return array_values(array_filter($people, fn($p) => isset($quals[(int)$p['id']][$qual])));
}

// ---- Person cards ----------------------------------------------------------
//  For each person: how long they stay free from $day (free_window over the board's
//  look-ahead), or — when busy — the first day they are free again.
function rc_person_windows(array $people, $offices, $day) {
    $to = date('Y-m-d', strtotime($day . ' +' . (rc_lookahead_days() - 1) . ' days'));
    [$matrix, $days] = availability_matrix($offices, $day, $to);
    $out = [];
    foreach ($people as $p) {
        $id = (int)$p['id'];
        $w = free_window($matrix, $id, $day, $days);
        $w['horizon'] = count($days);
        $w['free_from'] = '';
        if (!$w['free']) foreach ($days as $d) if (($matrix[$id][$d] ?? 'AVAILABLE') === 'AVAILABLE') { $w['free_from'] = $d; break; }
        $out[$id] = $w;
    }
    return $out;
}
//  "Free till 10 Dec · busy from 11 Dec", or "Free for the next 30 days" (the look-ahead setting), or "Free from 12 Dec".
function rc_window_text($w) {
    if (!$w) return '';
    if (!empty($w['free'])) {
        if ((int)$w['run'] >= (int)($w['horizon'] ?? rc_lookahead_days())) return 'Free for the next ' . (int)($w['horizon'] ?? rc_lookahead_days()) . ' days';
        return 'Free till ' . fdate($w['until']) . ($w['next_busy'] !== '' ? ' · busy from ' . fdate($w['next_busy']) : '');
    }
    return !empty($w['free_from']) ? 'Free from ' . fdate($w['free_from']) : '';
}
function rc_initials($name) {
    $parts = array_slice(preg_split('/\s+/', trim((string)$name)) ?: [], 0, 2);
    return mb_strtoupper(implode('', array_map(fn($w) => mb_substr($w, 0, 1), $parts)));
}

//  Answer 6 — the calls this person could be put on: the calls waiting for an
//  engineer (tosrm_pending_scheduling, the "waiting for an engineer" list) that the
//  viewer's office may allocate (call_can_allocate). Picking one opens that call's
//  own allocation screen with the person chosen; saving runs every check as before.
function rc_alloc_calls($offices, $limit = 200) {   // the same default list length as tosrm_pending_scheduling()
    if (!function_exists('job_allocate_role_can') || !job_allocate_role_can()) return [];
    $pend = function_exists('tosrm_pending_scheduling') ? tosrm_pending_scheduling($offices, $limit) : [];
    if (!$pend) return [];
    $ids = implode(',', array_map(fn($r) => (int)$r['id'], $pend));
    $full = []; foreach (ops_all("SELECT * FROM calls WHERE id IN ($ids)") ?: [] as $c) $full[(int)$c['id']] = $c;
    $out = [];
    foreach ($pend as $r) {
        $c = $full[(int)$r['id']] ?? null;
        if (!$c || (function_exists('call_can_allocate') && !call_can_allocate($c))) continue;
        $r['when'] = function_exists('sched_summary') ? sched_summary($c) : (string)($r['inspection_required_date'] ?? '');
        $out[] = $r;
    }
    return $out;
}
function rc_alloc_href($callId, $inspectorId) { return '/job-new?call=' . (int)$callId . '&inspector=' . (int)$inspectorId; }

// ---- The tab strip (answer 1) ---------------------------------------------
//  Availability · Capacity · Register · Board, each shown only to someone its own
//  page admits. sched_tabs() draws this strip, so the Board shows it too.
function rc_tabs($active) {
    if (!function_exists('rec_icon')) require_once __DIR__ . '/../views/ops/_rec_ui.php';
    $jobs = !function_exists('can') || can('mod.jobs.view');   // the routes' Jobs module gate
    $tabs = [];
    if ($jobs && function_exists('can_manage_availability') && can_manage_availability()) $tabs['availability'] = ['users', 'Availability', '/availability'];
    if (rc_capacity_can()) {
        $tabs['capacity-outlook']  = ['chart', 'Capacity', '/capacity-outlook'];
        $tabs['schedule-register'] = ['list', 'Weekly bookings', '/schedule-register'];   // owner, 4 Dec 2026: was "Register" — confused with the Call register
    }
    if (function_exists('sched_board_can') && sched_board_can()) $tabs['schedule'] = ['cal', 'Board', '/schedule'];
    if (count($tabs) < 2) return;
    echo '<nav class="sxw-tabs rc-tabs" aria-label="Scheduling">';
    foreach ($tabs as $key => [$ic, $label, $href]) {
        $on = $key === $active;
        echo '<a href="' . e($href) . '"' . ($on ? ' class="on" aria-current="page"' : '') . '>' . rec_icon($ic, 's') . e($label) . '</a>';
    }
    echo '</nav>';
    rc_staff_toggle($tabs[$active][2] ?? '');
}
//  RC-03 / RC-06 (B2): one tick under the tabs of all four screens — Field people only, or
//  also the office staff who can be deputed. Keeps the rest of the address (day, office, dates).
function rc_staff_toggle($href) {
    if ($href === '' || !function_exists('res_show_office_staff')) return;
    $on = res_show_office_staff();
    $q = $_GET; unset($q['staff']); $q['staff'] = $on ? 'field' : 'all';
    $eng = function_exists('Tlp') ? Tlp('engineer') : 'engineers';
    echo '<p class="rc-staff"><a class="rc-tick' . ($on ? ' on' : '') . '" role="checkbox" aria-checked="' . ($on ? 'true' : 'false') . '" href="' . e($href . '?' . http_build_query($q)) . '">'
       . '<span aria-hidden="true">' . ($on ? '☑' : '☐') . '</span> Also show office staff who can be deputed</a>'
       . '<span class="muted"> — ' . ($on ? 'showing field ' . e($eng) . ', coordinators and back-office staff who can be sent to site.' : 'showing field ' . e($eng) . ' only.')
       . ' People marked “never sent to site” are never listed.</span></p>';
}

// ---- The Register page (answer 8) -----------------------------------------
//  /schedule-register — reached through ops_tosrm_admin(), the Capacity outlook's own
//  handler and gate. Also carries the Schedule register list that used to sit inside
//  the Operations home ("Backlog & registers"), so that list lives in one place.
function ops_rescap_register() {
    if (function_exists('res_office_default')) res_office_default();   // B3
    $scope = function_exists('availability_scope_offices') ? availability_scope_offices() : 'ALL';
    $fOffice = (int)($_GET['office'] ?? 0);
    $offices = rc_office_scope($scope, $fOffice);
    $from = trim((string)($_GET['from'] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) $from = date('Y-m-d');
    $to = trim((string)($_GET['to'] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) || $to < $from) $to = date('Y-m-d', strtotime($from . ' +27 days'));
    $held = strtoupper(trim((string)($_GET['st'] ?? '')));
    if (!in_array($held, ['BOOKED', 'HELD'], true)) $held = '';
    $book = rc_bookings($offices, $from, $to, $held);
    $weeks = rc_register_weeks(rc_capacity($offices, $from, $to), $book);
    $tosrmOff = $offices;   // the same desk the Operations home reads (tosrm_office_scope() is this scope)
    view('ops/schedule_register', [
        'weeks' => $weeks, 'book' => $book, 'from' => $from, 'to' => $to, 'held' => $held,
        'fOffice' => $fOffice, 'officeList' => rc_office_options($scope),
        'pending' => function_exists('tosrm_pending_scheduling') ? tosrm_pending_scheduling($tosrmOff, 5) : [],
        'waiting' => function_exists('opk_count_calls') ? opk_count_calls('no_engineer', $tosrmOff) : 0,
        'openCalls' => (int) (function_exists('opk_calls_visible_scope') ? ops_val("SELECT COUNT(*) FROM calls c WHERE " . opk_calls_visible_scope($tosrmOff) . " AND " . opk_call_open_sql('c')) : 0),   // owner, 7 Dec 2026: one open rule
        'schedule' => function_exists('tosrm_schedule_register') ? tosrm_schedule_register($tosrmOff, $from, $to) : [],
    ]);
    return true;
}
