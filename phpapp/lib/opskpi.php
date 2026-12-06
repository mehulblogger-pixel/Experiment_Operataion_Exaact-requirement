<?php
// ============================================================================
//  OPERATIONS FIGURES — ONE DEFINITION EACH (Stage 1 B1 / B2 / B4)
//
//  Owner, 24 Nov 2026: "approve B0–B5, all as recommended". Stage 0 found the
//  same figure worked out in up to four places, each slightly differently:
//  "not yet scheduled" read 7 / 0 / 0 / 20 on four screens at the same moment,
//  "overdue" 27 / 13 / 0, "reports pending" 0 / 29 / 2. Each card opened an
//  unfiltered register, so the number on the card could never be checked.
//
//  This file is the one place each figure is defined. Every card, register
//  filter, MIS line and digest that shows the figure asks the SAME predicate
//  here, and each card opens its register filtered by that predicate under the
//  SAME branch scope — so the number on the card is the number of rows behind
//  it. Nothing here adds a status, a rule or a permission; it reads the
//  existing fields:
//
//    work order (calls)   op_status (lifecycle) or, when blank, the legacy
//                         status read the way tosrm_derive_status() reads it
//    job                  stage = CANCELLED (tosrm_assign_cancel), closed_flag,
//                         assign_state (TENTATIVE / CONFIRMED / RELEASED),
//                         accept_state (… / DECLINED), report fields
//
//  Definitions (the names the owner approved):
//    No engineer yet       a live work order, not done, with no job that has a
//                          person or a sub-contractor on it. A declined or
//                          released assignment does not count as "on it" (B4).
//    Work orders overdue   a live work order, not done, whose client's required
//                          date has passed.
//    Jobs overdue          an open, not-cancelled job whose planned end (else its
//                          scheduled date) has passed.
//    Reports awaiting      a closed job whose report still waits for the
//    sign-off              reporting manager's sign-off.
//    Reports to write      an open, not-cancelled job that needs reports (a
//                          frequency other than "No report") with at least one
//                          report MISSING today: a past inspection day without
//                          its own report (one report per inspection day) or a
//                          fixed period whose report is not in (daily, weekly,
//                          fortnightly, monthly, every N days — counted from the
//                          start date). TPIA Phase 1, owner 25 Nov 2026 (item 9):
//                          it no longer drops a job at its first report. The
//                          reading is ops_report_obligations() in lib/schedule.php.
//
//  "Live" = not closed, cancelled or rejected. "Done" = closed, or every
//  (not-cancelled) job under it closed — the rule the work-order page uses.
// ============================================================================

// The canonical work-order status as SQL — tosrm_call_status() in SQL form, so a
// count and the status pill on the row can never read two different statuses.
// A legacy open order that already has a person on a job reads ASSIGNED (B2: it
// is no longer "awaiting triage").
function opk_status_sql($a = 'c') {
    //  Owner, 29 Nov 2026 (Q-2): every deputation closed → COMPLETED by itself, unless the
    //  call already reads Completed / Report pending / On hold / a closing status.
    return "(CASE WHEN COALESCE($a.op_status,'') IN ('CLOSED','CANCELLED','REJECTED','ON_HOLD','COMPLETED','REPORT_PENDING') THEN $a.op_status"
         . " WHEN COALESCE($a.op_status,'')='' AND $a.status='CLOSED' THEN 'CLOSED'"
         . " WHEN COALESCE($a.op_status,'')='' AND $a.status='CANCELLED' THEN 'CANCELLED'"
         . " WHEN " . opk_call_done_sql($a) . " THEN 'COMPLETED'"
         . " WHEN COALESCE($a.op_status,'')<>'' THEN $a.op_status"
         . " WHEN $a.status='ALLOCATED' THEN 'ASSIGNED'"
         . " WHEN $a.status='FORWARDED' THEN 'READY_TO_SCHEDULE'"
         . " WHEN " . opk_has_person_sql($a) . " THEN 'ASSIGNED'"
         . " ELSE 'RECEIVED' END)";
}

// A job that still counts: not cancelled.
function opk_job_live_sql($j = 'j') { return "COALESCE($j.stage,'')<>'CANCELLED'"; }

// A job somebody is actually on: a person or a sub-contractor firm, the hold not
// released and the acceptance not declined (B4 — declined work goes back to the queue).
function opk_job_staffed_sql($j = 'j') {
    return "(" . opk_job_live_sql($j) . " AND ($j.inspector_id IS NOT NULL OR $j.subcon_id IS NOT NULL)"
         . " AND COALESCE($j.assign_state,'')<>'RELEASED' AND COALESCE($j.accept_state,'')<>'DECLINED')";
}
function opk_has_person_sql($a = 'c') {
    return "EXISTS (SELECT 1 FROM jobs jp WHERE jp.call_id=$a.id AND " . opk_job_staffed_sql('jp') . ")";
}

// Live = not closed / cancelled / rejected, on either status field.
function opk_call_live_sql($a = 'c') {
    return "($a.status NOT IN ('CLOSED','CANCELLED') AND COALESCE($a.op_status,'') NOT IN ('CLOSED','CANCELLED','REJECTED'))";
}
//  Owner, 7 Dec 2026 — ONE meaning of "open", read off the register's own colours: a call is open
//  unless the register shows it Closed or Cancelled. On hold and Report sign-off count as open (the
//  client has not yet got the final report). Every "Open …" figure and the register's Open chip use this.
function opk_call_open_sql($a = 'c') {
    return "(" . opk_stage_sql($a) . " NOT IN ('CLOSED','CANCELLED'))";
}
//  What the register shows this person (its office rule — contracting OR executing office — and
//  business unit), so a box that says "Open …" counts exactly the register's Open chip (owner, 7 Dec 2026:
//  a call Ahmedabad took and sent to Mumbai to carry out is still one of Ahmedabad's open calls).
function opk_calls_register_scope() {
    $parts = [];
    if (function_exists('call_office_clause')) { [$w] = call_office_clause('c.executing_office_id', 'c.ibo_office_id'); if ($w !== '1=1') $parts[] = $w; }
    $sbu = function_exists('scope_sbus') ? scope_sbus() : 'ALL';
    if ($sbu !== 'ALL' && is_array($sbu) && $sbu) {
        $parts[] = "c.sbu IN (" . implode(',', array_map(function ($s) { return db()->quote((string) $s); }, $sbu)) . ")";
    }
    return $parts ? '(' . implode(' AND ', $parts) . ')' : '1=1';
}
function opk_count_open_calls() {
    try { return (int) ops_val("SELECT COUNT(*) FROM calls c WHERE " . opk_calls_register_scope() . " AND " . opk_call_open_sql('c')); } catch (Throwable $e) { return 0; }
}

// Done = every not-cancelled job under it is closed (and it has at least one).
function opk_call_done_sql($a = 'c') {
    return "(EXISTS (SELECT 1 FROM jobs jd WHERE jd.call_id=$a.id AND " . opk_job_live_sql('jd') . ")"
         . " AND NOT EXISTS (SELECT 1 FROM jobs jd2 WHERE jd2.call_id=$a.id AND " . opk_job_live_sql('jd2') . " AND COALESCE(jd2.closed_flag,0)=0))";
}

// The work-order figures: key => [card label, what it counts, SQL predicate on calls c].
function opk_call_defs() {
    //  Owner, 29 Nov 2026 — one name for each thing: the company's own words for
    //  an inspection call and a deputation (Settings → terminology), never "work
    //  order" / "job" typed in.
    $cP  = function_exists('Tlp') ? Tlp('call') : 'inspection calls';  $cPU = function_exists('TP') ? TP('call') : 'Inspection calls';
    $jP  = function_exists('Tlp') ? Tlp('job')  : 'deputations';       $jPU = function_exists('TP') ? TP('job')  : 'Deputations';
    $jL  = function_exists('Tl')  ? Tl('job')   : 'deputation';
    $live = opk_call_live_sql('c'); $done = opk_call_done_sql('c'); $st = opk_status_sql('c');
    $today = date('Y-m-d');
    return [
        'new'           => ['New requests', 'awaiting triage, nobody on it yet',
                            "$live AND $st IN ('RECEIVED','DRAFT','UNDER_REVIEW') AND NOT " . opk_has_person_sql('c')],
        'no_engineer'   => ['No engineer yet', $cP . ' with nobody on a ' . $jL,
                            "$live AND NOT $done AND NOT " . opk_has_person_sql('c')],
        'clarification' => ['Clarification open', 'asked, not yet answered',
                            "$live AND EXISTS (SELECT 1 FROM call_clarifications cc WHERE cc.call_id=c.id AND cc.status='OPEN')"],
        'ready'         => ['Ready to schedule', 'marked ready for scheduling',
                            "$live AND $st='READY_TO_SCHEDULE'"],
        'wo_overdue'    => [$cPU . ' overdue', "client's required date passed",
                            "$live AND NOT $done AND COALESCE(c.inspection_required_date,'')<>'' AND c.inspection_required_date<'" . $today . "'"],
        //  Owner, 1 Dec 2026 (phone screens, question 2): the "closed" chip on the register
        //  filters like the others — the same reading as opk_progress_label()'s "Closed".
        //  Owner, 7 Dec 2026 — "closed" is the register's Closed colour (a report still waiting for
        //  sign-off is open, not closed).
        'closed'        => ['Closed', 'every ' . $jL . ' closed and the report signed off, or the ' . (function_exists('Tl') ? Tl('call') : 'inspection call') . ' closed',
                            "(" . opk_stage_sql('c') . " = 'CLOSED')"],
        //  CD-02 (owner, 5 Dec 2026): the coordinator's "Open inspection calls" box opens exactly
        //  what it counts — every call not closed, cancelled or rejected.
        //  Owner, 7 Dec 2026 — the register's Open chip: not Closed or Cancelled (on hold and
        //  report sign-off count as open).
        'open'          => ['Open ' . $cP, 'not closed or cancelled — on hold and report sign-off count as open', opk_call_open_sql('c')],
        'critical'      => ['Critical', 'flagged priority, still open',
                            "$live AND NOT $done AND c.priority='CRITICAL'"],
    ];
}

// The job figures: key => [label, what it counts, SQL predicate on jobs j].
function opk_job_defs() {
    //  Owner, 29 Nov 2026 — one name for each thing: the company's own words for
    //  an inspection call and a deputation (Settings → terminology), never "work
    //  order" / "job" typed in.
    $cP  = function_exists('Tlp') ? Tlp('call') : 'inspection calls';  $cPU = function_exists('TP') ? TP('call') : 'Inspection calls';
    $jP  = function_exists('Tlp') ? Tlp('job')  : 'deputations';       $jPU = function_exists('TP') ? TP('job')  : 'Deputations';
    $jL  = function_exists('Tl')  ? Tl('job')   : 'deputation';
    $today = date('Y-m-d');
    $live = opk_job_live_sql('j');
    return [
        'today'        => ["Today's services", 'scheduled for today', "$live AND j.scheduled_date='" . $today . "'"],
        'jobs_overdue' => [$jPU . ' overdue', 'planned end passed, still open',
                           "$live AND COALESCE(j.closed_flag,0)=0 AND COALESCE(NULLIF(j.inspection_end_date,''), j.scheduled_date,'')<>''"
                           . " AND COALESCE(NULLIF(j.inspection_end_date,''), j.scheduled_date)<'" . $today . "'"],
        //  CD-02 (owner, 5 Dec 2026): the "Deputations closed this month" box and the list it
        //  opens read the same rule — closed on a date in this calendar month.
        'closed_month' => [$jPU . ' closed this month', 'closed between ' . date('j M', strtotime(date('Y-m-01'))) . ' and ' . date('j M', strtotime(date('Y-m-t'))),
                           "COALESCE(j.closed_flag,0)=1 AND SUBSTR(COALESCE(j.closed_at,''),1,10) BETWEEN '" . date('Y-m-01') . "' AND '" . date('Y-m-t') . "'"],
        'signoff'      => ['Reports awaiting sign-off', 'closed ' . $jP . ', report not yet signed off',
                           "COALESCE(j.closed_flag,0)=1 AND j.report_approval='PENDING'"],
        // The predicate is built by opk_to_write_sql() only when it is asked for
        // (it reads every open job's reports) — opk_job_pred('to_write').
        'to_write'     => ['Reports to write', 'open ' . $jP . ' with a report missing (a day or a period)', null],
    ];
}

// "Reports to write" as SQL on jobs j: the open, reporting jobs that the one
// reading (ops_report_obligations) finds a report missing for today. Worked out
// in PHP over the open reporting jobs, then handed back as an id list, so every
// card, register filter and list that already used the SQL keeps working.
function opk_to_write_pre_sql($j = 'j') {
    return opk_job_live_sql($j) . " AND COALESCE($j.closed_flag,0)=0 AND COALESCE($j.reporting_frequency,'') NOT IN ('','NOREPORT')";
}
function opk_to_write_ids($today = null) {
    if (!function_exists('ops_jobs_missing_reports')) return [];
    try { $jobs = ops_all("SELECT j.* FROM jobs j WHERE " . opk_to_write_pre_sql('j')) ?: []; } catch (Throwable $e) { return []; }
    return array_keys(ops_jobs_missing_reports($jobs, $today));
}
function opk_to_write_sql($today = null) {
    $ids = opk_to_write_ids($today);
    return '(' . opk_to_write_pre_sql('j') . ' AND ' . ($ids ? 'j.id IN (' . implode(',', array_map('intval', $ids)) . ')' : '1=0') . ')';
}

// Branch scope used by BOTH the Operations-home card and the filtered register it
// opens — the executing office's desk (DEF-OPS-002 rule), exactly as the cards
// always counted. A register opened without a figure keeps its own wider scope.
function opk_calls_scope() {
    $off = function_exists('tosrm_office_scope') ? tosrm_office_scope() : 'ALL';
    return function_exists('tosrm_call_office_sql') ? tosrm_call_office_sql($off, 'c') : '1=1';
}
// What a card may count = what the register it opens may show: the executing desk
// above AND the register's own visibility rule (office + business unit). Grants
// nothing — a card can only ever be the same or smaller than before.
function opk_calls_visible_scope($offices = null) {
    $parts = [$offices === null ? opk_calls_scope()
              : (function_exists('tosrm_call_office_sql') ? tosrm_call_office_sql($offices, 'c') : '1=1')];
    if (function_exists('call_office_clause')) {
        [$w] = call_office_clause('c.executing_office_id', 'c.ibo_office_id');
        if ($w !== '1=1') $parts[] = $w;
    }
    $sbu = function_exists('scope_sbus') ? scope_sbus() : 'ALL';
    if ($sbu !== 'ALL' && is_array($sbu) && $sbu) {
        $parts[] = "c.sbu IN (" . implode(',', array_map(function ($s) { return db()->quote((string) $s); }, $sbu)) . ")";
    }
    return '(' . implode(' AND ', $parts) . ')';
}
// Jobs: the jobs register's own scope (office + business unit), card and list alike.
function opk_jobs_scope() {
    return function_exists('scope_clause') ? scope_clause('j.executing_office_id', 'j.sbu') : ['1=1', []];
}

function opk_call_pred($key) { $d = opk_call_defs(); return $d[$key][2] ?? null; }
function opk_job_pred($key)  {
    if ($key === 'to_write') return opk_to_write_sql();
    $d = opk_job_defs();  return $d[$key][2] ?? null;
}

// $offices: the executing-office desk the caller already resolved (the Operations
// home passes tosrm_office_scope(), which is what the filtered register uses).
function opk_count_calls($key, $offices = null) {
    $p = opk_call_pred($key); if ($p === null) return 0;
    try { return (int) ops_val("SELECT COUNT(*) FROM calls c WHERE " . opk_calls_visible_scope($offices) . " AND $p"); } catch (Throwable $e) { return 0; }
}
function opk_count_jobs($key) {
    $p = opk_job_pred($key); if ($p === null) return 0;
    [$w, $a] = opk_jobs_scope();
    try { return (int) ops_val("SELECT COUNT(*) FROM jobs j WHERE $w AND $p", $a); } catch (Throwable $e) { return 0; }
}
// One inspector's own jobs (no branch scope — they are theirs).
function opk_count_my_jobs($key, $inspectorId) {
    $p = opk_job_pred($key); if ($p === null || (int) $inspectorId <= 0) return 0;
    try { return (int) ops_val("SELECT COUNT(*) FROM jobs j WHERE j.inspector_id=? AND $p", [(int) $inspectorId]); } catch (Throwable $e) { return 0; }
}

// Data health (Stage 1 B3): open jobs whose report frequency is blank or not one of the
// listed values — shown for a person to correct; nothing is changed automatically and no
// new value is added. Under the jobs register's scope. Returns ['n'=>int, 'jobs'=>[...]].
function opk_freq_health($limit = 8) {
    $keys = array_keys(defined('REPORT_FREQ') ? REPORT_FREQ : []);
    if (!$keys) return ['n' => 0, 'jobs' => []];
    $in = implode(',', array_map(function ($k) { return db()->quote((string) $k); }, $keys));
    [$w, $a] = opk_jobs_scope();
    $cond = opk_job_live_sql('j') . " AND COALESCE(j.closed_flag,0)=0 AND COALESCE(j.reporting_frequency,'') NOT IN ($in)";
    try {
        $n = (int) ops_val("SELECT COUNT(*) FROM jobs j WHERE $w AND $cond", $a);
        $jobs = $n ? (ops_all("SELECT j.id, j.job_code, j.reporting_frequency FROM jobs j WHERE $w AND $cond ORDER BY j.id DESC LIMIT " . max(1, (int) $limit), $a) ?: []) : [];
        return ['n' => $n, 'jobs' => $jobs];
    } catch (Throwable $e) { return ['n' => 0, 'jobs' => []]; }
}
function opk_freq_health_html() {
    $h = opk_freq_health();
    if (!$h['n']) return '';
    $links = [];
    foreach ($h['jobs'] as $j) $links[] = '<a href="/job?id=' . (int) $j['id'] . '">' . e($j['job_code']) . '</a>'
        . ' <span class="muted">(' . e(($j['reporting_frequency'] ?? '') !== '' ? $j['reporting_frequency'] : 'blank') . ')</span>';
    return '<p class="msg msg-warning" style="margin:0 0 12px;font-size:13px"><b>Data health:</b> ' . (int) $h['n']
         . ' open job' . ($h['n'] === 1 ? '' : 's') . ' with a report frequency that is not on the list — open each and pick one'
         . ' (until then a blank one is not counted in "Reports to write"; any other value is counted as needing a report): ' . implode(', ', $links) . ($h['n'] > count($h['jobs']) ? ' …' : '') . '</p>';
}

// Where each card opens: the register, filtered by the same predicate.
function opk_href($key) {
    if (array_key_exists($key, opk_call_defs())) return '/calls?f=' . $key;
    if (array_key_exists($key, opk_job_defs()))  return '/jobs?f=' . $key;
    return '/operations';
}
function opk_label($key) {
    $d = opk_call_defs() + opk_job_defs();
    return $d[$key][0] ?? $key;
}
function opk_hint($key) {
    $d = opk_call_defs() + opk_job_defs();
    return $d[$key][1] ?? '';
}

// Work-order progress, in words — ONE reading for the register row, its chips, the
// CSV and the detail page (Stage 0 S1-07: the screen said "In progress" while the CSV
// and the counts each read it differently). Uses the flags the register selects
// (opk_status / opk_done / opk_no_engineer); falls back to the row's own fields.
function opk_progress_label(array $c) {
    $st = (string)($c['opk_status'] ?? (function_exists('tosrm_call_status') ? tosrm_call_status($c) : ($c['status'] ?? '')));
    if ($st === 'CANCELLED' || ($c['status'] ?? '') === 'CANCELLED') return 'Cancelled';
    if ($st === 'REJECTED') return 'Rejected';
    $done = isset($c['opk_done']) ? (int)$c['opk_done'] === 1
          : ((int)($c['job_count'] ?? 0) > 0 && (int)($c['closed_count'] ?? 0) === (int)($c['job_count'] ?? 0));
    if ($st === 'CLOSED' || ($c['status'] ?? '') === 'CLOSED' || $done) return 'Closed';
    if (isset($c['opk_no_engineer']) ? (int)$c['opk_no_engineer'] === 1 : (int)($c['job_count'] ?? 0) === 0) return 'No engineer yet';
    return 'In progress';
}

// ============================================================================
//  THE CALL REGISTER'S COLOURS — owner, 4 Dec 2026 (picture 2m223KMK v2, "Yes
//  proceed"). One colour per call, worked out from what the call and its
//  deputations already record: no new status, no new field, nothing typed.
//  The order of the CASE is the order of the questions a coordinator asks:
//    on hold / cancelled → report still to sign off → closed → nobody on it yet
//    (whose desk: contracting or executing office) → a deputation over but not
//    closed → not started yet → otherwise running.
//  "Overdue" is NOT a colour: a red "N days late" tag on any colour, as before
//  (opk_call_defs()['wo_overdue']).
// ============================================================================
const OPK_STAGES = [
    //  key            label                            short (phone)          css      next step (worked out, never typed)
    'WAIT_CONTRACT' => ['Waiting – contracting office', 'Waiting – contracting', 'stg-wc', 'allocate or forward'],
    'WAIT_EXEC'     => ['Waiting – executing office',   'Waiting – executing',   'stg-we', 'allocate engineer'],
    'SCHEDULED'     => ['Scheduled',                    'Scheduled',             'stg-sc', ''],
    'RUNNING'       => ['Running',                      'Running',               'stg-ru', ''],
    'TO_CLOSE'      => ['To close',                     'To close',              'stg-tc', 'close deputation'],
    'SIGNOFF'       => ['Report sign-off',              'Report sign-off',       'stg-so', 'sign off report'],
    'CLOSED'        => ['Closed',                       'Closed',                'stg-cl', ''],
    //  Owner, 6 Dec 2026: "Even when call is cancelled it is not shown in the filter" — two chips.
    'HOLD'          => ['On hold',                      'On hold',               'stg-ho', 'resume'],
    'CANCELLED'     => ['Cancelled',                    'Cancelled',             'stg-ca', ''],
];

function opk_stage_sql($a = 'c') {
    $today = date('Y-m-d');
    $st = opk_status_sql($a); $done = opk_call_done_sql($a); $live = opk_job_live_sql('js');
    $signoff = "EXISTS (SELECT 1 FROM jobs js WHERE js.call_id=$a.id AND $live AND COALESCE(js.closed_flag,0)=1 AND js.report_approval='PENDING')";
    $endPassed = "EXISTS (SELECT 1 FROM jobs js WHERE js.call_id=$a.id AND $live AND COALESCE(js.closed_flag,0)=0"
               . " AND COALESCE(NULLIF(js.inspection_end_date,''), js.scheduled_date,'')<>''"
               . " AND COALESCE(NULLIF(js.inspection_end_date,''), js.scheduled_date)<'$today')";
    $notStarted = "NOT EXISTS (SELECT 1 FROM jobs js WHERE js.call_id=$a.id AND $live AND COALESCE(js.closed_flag,0)=0"
               . " AND COALESCE(NULLIF(js.inspection_start_date,''), js.scheduled_date,'')<>''"
               . " AND COALESCE(NULLIF(js.inspection_start_date,''), js.scheduled_date)<='$today')";
    return "(CASE"
         . " WHEN COALESCE($a.status,'')='CANCELLED' OR $st IN ('CANCELLED','REJECTED') THEN 'CANCELLED'"
         . " WHEN $st='ON_HOLD' THEN 'HOLD'"
         . " WHEN $done AND $signoff THEN 'SIGNOFF'"
         . " WHEN COALESCE($a.status,'')='CLOSED' OR $st='CLOSED' OR $done THEN 'CLOSED'"
         . " WHEN NOT " . opk_has_person_sql($a) . " THEN (CASE WHEN COALESCE($a.executing_office_id,0)<>0"
         .      " AND $a.executing_office_id<>COALESCE($a.ibo_office_id,0) THEN 'WAIT_EXEC' ELSE 'WAIT_CONTRACT' END)"
         . " WHEN $endPassed THEN 'TO_CLOSE'"
         . " WHEN $notStarted THEN 'SCHEDULED'"
         . " ELSE 'RUNNING' END)";
}
function opk_stage_label($k, $short = false) { return OPK_STAGES[$k][$short ? 1 : 0] ?? (string)$k; }
function opk_stage_css($k)                    { return OPK_STAGES[$k][2] ?? 'stg-ru'; }

//  The register's name in menus and on its page (owner, 4 Dec 2026: "Call Register").
//  The last word of the company's own term, so "Inspection Call" reads "Call register"
//  and a company that says "Work Order" reads "Order register".
function call_register_label() {
    $t = function_exists('T') ? trim((string)T('call')) : 'Call';
    $w = $t !== '' ? preg_split('/\s+/', $t) : ['Call'];
    return term_head((string)end($w)) . ' register';
}

//  What a row of the register says beyond its colour: who it is waiting with and for
//  how long, the inspection dates, the day it was completed and how late it is.
//  $jobs = the call's deputations (any order); cancelled ones are ignored.
function call_reg_facts(array $c, array $jobs, $today = null) {
    $today = $today ?: date('Y-m-d');
    $k = (string)($c['opk_stage'] ?? '');
    $days = function ($from) use ($today) {
        $f = substr((string)$from, 0, 10);
        if ($f === '' || strtotime($f) === false) return null;
        return max(0, (int)floor((strtotime($today) - strtotime($f)) / 86400));
    };
    $live = array_values(array_filter($jobs, fn($j) => strtoupper((string)($j['stage'] ?? '')) !== 'CANCELLED'));
    $start = ''; $end = ''; $dates = []; $lastClosed = ''; $endOpenPassed = '';
    foreach ($live as $j) {
        $s = (string)(($j['inspection_start_date'] ?? '') ?: ($j['scheduled_date'] ?? ''));
        $e = (string)(($j['inspection_end_date'] ?? '') ?: ($j['scheduled_date'] ?? ''));
        if ($s !== '' && ($start === '' || $s < $start)) $start = $s;
        if ($e !== '' && $e > $end) $end = $e;
        $jd = function_exists('call_dates_parse') ? call_dates_parse((string)($j['inspection_dates'] ?? '')) : [];
        if (!$jd && $s !== '') $jd = [$s];
        foreach ($jd as $d) $dates[$d] = 1;
        $ca = substr((string)($j['closed_at'] ?? ''), 0, 10);
        if ((int)($j['closed_flag'] ?? 0) === 1 && $ca > $lastClosed) $lastClosed = $ca;
        if ((int)($j['closed_flag'] ?? 0) === 0 && $e !== '' && $e < $today && ($endOpenPassed === '' || $e < $endOpenPassed)) $endOpenPassed = $e;
    }
    ksort($dates);
    $n = count($dates); $done = count(array_filter(array_keys($dates), fn($d) => $d <= $today));
    $exec = (string)(($c['exec_office_name'] ?? '') ?: ($c['ibo_office_name'] ?? ''));
    $hold = (string)(($c['ibo_office_name'] ?? '') ?: $exec);
    $with = ''; $since = null; $note = '';
    if ($k === 'WAIT_CONTRACT') { $with = $hold; $since = $days(($c['call_received_date'] ?? '') ?: ($c['created_at'] ?? '')); }
    elseif ($k === 'WAIT_EXEC') { $with = $exec; $since = $days(($c['forwarded_at'] ?? '') ?: (($c['call_received_date'] ?? '') ?: ($c['created_at'] ?? '')));
                                  if (!empty($c['forwarded_at'])) $note = 'forwarded ' . (function_exists('fdate') ? fdate(substr((string)$c['forwarded_at'], 0, 10)) : substr((string)$c['forwarded_at'], 0, 10)); }
    elseif ($k === 'TO_CLOSE')  { $with = $exec; $since = $days($endOpenPassed); }
    elseif ($k === 'SIGNOFF')   { $with = $exec; $since = $days($lastClosed); }
    $next = OPK_STAGES[$k][3] ?? '';
    if ($k === 'WAIT_CONTRACT' && (int)($c['executing_office_id'] ?? 0) !== 0) $next = 'allocate engineer';
    $req = (string)($c['inspection_required_date'] ?? '');
    //  Late = the same reading as the "Overdue" chip (wo_overdue): live, not done, the
    //  client's required date passed — so an on-hold call can be late, a cancelled one not.
    $cancelled = ($c['status'] ?? '') === 'CANCELLED' || in_array((string)($c['opk_status'] ?? ''), ['CANCELLED', 'REJECTED', 'CLOSED'], true);
    $late = (!in_array($k, ['CLOSED', 'SIGNOFF'], true) && !$cancelled && ($c['status'] ?? '') !== 'CLOSED' && $req !== '' && $req < $today) ? $days($req) : null;
    return [
        'stage' => $k, 'with' => $with, 'since' => $since, 'note' => $note, 'next' => $next,
        'start' => $start, 'end' => $end, 'days' => $n, 'day_now' => $k === 'RUNNING' ? $done : null,
        'completed' => $k === 'CLOSED' ? $lastClosed : '', 'late' => $late,
    ];
}
