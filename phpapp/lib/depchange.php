<?php
// ============================================================================
//  Deputation changes — owner, 4 Dec 2026 (pictures W2M47Z9n, "It is ok you can
//  proceed"). One "Plan & changes" card on every deputation:
//
//    Extend · End early · Suspend / Resume      — the CONTRACTING office does it;
//                                                 the executing office REQUESTS it
//    Change engineer (a date range, a reason)   — the EXECUTING office (its people)
//    Add an engineer (in addition)              — only on the contracting office's
//                                                 instruction (it is chargeable to the
//                                                 client); the executing office may
//                                                 ask for one, nothing is added until
//                                                 the contracting office agrees
//
//  A same-office deputation: that one office does everything, nothing to request.
//
//  What follows by itself (owner's answers 1 A, 3 A, 4 A; suspension 1 A):
//    · the deputation's dates — extended days added after the end (Sundays and
//      holidays stepped over), days after an early end dropped, suspended days
//      dropped (sched_resolve() reads extend_until / billing_stop_on / the
//      suspension history, so every board, register and reminder agrees)
//    · the engineer shows free on days he no longer works, busy on days added
//    · credit = the (agreed) rate × the real days; client value follows its unit
//    · an extension beyond the days the order sold needs a reason; beyond the
//      contract's validity it is refused; a deputation ended early is not extended
//    · each change and request is in History and in the card's own list
//
//  Request status (dep_changes.status): PENDING → DONE / DECLINED / WITHDRAWN
//  (owner, 4 Dec: "Ok"). A direct action is written straight as DONE.
//  No new permission: the contracting office acts with the right to close /
//  coordinate deputations (ops.job.close or coordinator level) in its own scope;
//  the executing office with the allocation right (job_allocate_role_can()).
// ============================================================================

const DC_KINDS = [
    'EXTEND'     => 'Extended',
    'END_EARLY'  => 'Ended early',
    'SUSPEND'    => 'Suspended',
    'RESUME'     => 'Resumed',
    'CHANGE_ENG' => 'Engineer changed',
    'ADD_ENG'    => 'Engineer added',
];
const DC_ENG_REASONS = ['SICK' => 'Sick', 'EMERGENCY' => 'Emergency', 'LEAVE' => 'Leave', 'CLIENT' => 'Client request', 'OTHER' => 'Other'];
const DC_STATUSES = ['PENDING' => 'Pending', 'DONE' => 'Done', 'DECLINED' => 'Declined', 'WITHDRAWN' => 'Withdrawn'];

function dc_migrate() {
    static $done = false; if ($done) return; $done = true;
    if (!function_exists('ensure_column')) return;
    $pk = function_exists('pk_clause') ? pk_clause() : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    db()->exec("CREATE TABLE IF NOT EXISTS dep_changes (
        id $pk, job_id INT, call_id INT, kind VARCHAR(20) DEFAULT '', status VARCHAR(12) DEFAULT 'DONE',
        is_request INT DEFAULT 0, from_office_id INT NULL, to_office_id INT NULL,
        params TEXT, summary VARCHAR(400) DEFAULT '', reason VARCHAR(500) DEFAULT '',
        by_name VARCHAR(150) DEFAULT '', at VARCHAR(30) DEFAULT '',
        decided_by VARCHAR(150) DEFAULT '', decided_at VARCHAR(30) DEFAULT '', decline_reason VARCHAR(400) DEFAULT '',
        result_job_id INT NULL)");
    ensure_column('jobs', 'extend_until', "VARCHAR(10) DEFAULT ''");          // working days are added up to this date
    ensure_column('dep_changes', 'by_office_id', 'INT NULL');                  // owner, 5 Dec 2026 (Q5): which of the two offices made the change
    ensure_column('dep_changes', 'seen_at', "VARCHAR(30) DEFAULT ''");         // … and when the OTHER office opened it ("new" until then)
    ensure_column('dep_changes', 'seen_by', "VARCHAR(150) DEFAULT ''");
    ensure_column('jobs', 'extra_of_job_id', 'INT NULL');                      // an engineer added in addition to that deputation
    ensure_column('jobs', 'extra_charged', 'INT DEFAULT 1');
    ensure_column('jobs', 'extra_reason', "VARCHAR(400) DEFAULT ''");
    ensure_column('jobs', 'plan_dates', 'TEXT');
    ensure_column('jobs', 'dc_auto_invoice', 'DECIMAL(14,2) NULL');           // the client value this card last worked out (so a typed value is never overwritten)                               // a visit-days deputation's own planned days, kept when a change drops some
    if (function_exists('pdso_migrate')) pdso_migrate();                       // dep_status_events — the suspension history
    if (function_exists('billunit_migrate')) billunit_migrate();               // billing_stop_on / billing_stop_kind
}

// ---- who ------------------------------------------------------------------------------------
function dc_hold_office($job, $call = null) {
    $h = (int)($job['contracting_office_id'] ?? 0);
    if (!$h && $call) $h = (int)(($call['contracting_office_id'] ?? 0) ?: ($call['ibo_office_id'] ?? 0));
    return $h;
}
function dc_exec_office($job, $call = null) { return (int)(($job['executing_office_id'] ?? 0) ?: ($call['executing_office_id'] ?? 0)); }
function dc_is_cross($job, $call = null) { $e = dc_exec_office($job, $call); $h = dc_hold_office($job, $call); return $e && $h && $e !== $h; }
//  The contracting office: extend, end early, suspend / resume, instruct an extra engineer.
function dc_can_contract($job, $call = null) {
    if (is_master()) return true;
    if (!(is_coordinator_level() || can('ops.job.close'))) return false;
    $h = dc_hold_office($job, $call) ?: dc_exec_office($job, $call);
    return $h > 0 && scope_allows($h, $job['sbu'] ?? null);
}
//  The executing office: change engineer, add the instructed engineer, request the rest.
function dc_can_exec($job, $call = null) {
    if (is_master()) return true;
    if (!job_allocate_role_can()) return false;
    $e = dc_exec_office($job, $call);
    return $e > 0 && scope_allows($e, $job['sbu'] ?? null);
}
function dc_office_name($id) { return $id ? (string)(ops_val("SELECT name FROM offices WHERE id=?", [(int)$id]) ?: 'Office #' . (int)$id) : ''; }
function dc_who() { return function_exists('user_name') && function_exists('current_user') ? (string)user_name(current_user()) : 'system'; }

// ---- the dates (called from sched_resolve) -----------------------------------------------------
//  Suspended days of one deputation, from its status history (the same history the client's
//  billing reads). Not when the contract charges for suspension.
function dc_suspended_days($jobId, $chargeSuspension = 0) {
    $jobId = (int)$jobId; if (!$jobId || $chargeSuspension) return [];
    $out = []; $from = null;
    try { $ev = ops_all("SELECT new_status, at FROM dep_status_events WHERE job_id=? ORDER BY at, id", [$jobId]) ?: []; } catch (Throwable $e) { $ev = []; }
    $mark = function ($a, $b) use (&$out) { for ($t = strtotime($a); $t !== false && $t < strtotime($b); $t += 86400) $out[date('Y-m-d', $t)] = true; };
    foreach ($ev as $r) {
        $d = substr((string)$r['at'], 0, 10);
        if (strtoupper((string)$r['new_status']) === 'SUSPENDED') { if ($from === null) $from = $d; }
        elseif ($from !== null) { $mark($from, $d); $from = null; }
    }
    if ($from !== null) $mark($from, date('Y-m-d', strtotime('+3 years')));
    return $out;
}
//  Extension, early end and suspension applied to a deputation's dates. Only for a
//  deputation row (it has a job code, or the save passes _job_id) — a call is untouched.
function dc_apply_to_dates(array $row, array $dates, $office, $forced, array &$extra) {
    $isJob = isset($row['job_code']) || !empty($row['_job_id']);
    if (!$isJob || !$dates || !empty($row['_nochange'])) return $dates;
    $orig = $dates;
    $ext = substr(trim((string)($row['extend_until'] ?? '')), 0, 10);
    if ($ext !== '' && $ext > end($dates)) {
        for ($t = strtotime(end($dates) . ' +1 day'); $t !== false && $t <= strtotime($ext); $t += 86400) {
            $d = date('Y-m-d', $t);
            if (!function_exists('is_working_day') || is_working_day($d, $office, $forced)) $dates[] = $d;
        }
    }
    $stop = substr(trim((string)($row['billing_stop_on'] ?? '')), 0, 10);
    if ($stop !== '') $dates = array_values(array_filter($dates, fn($d) => $d <= $stop));
    $jid = (int)(($row['_job_id'] ?? 0) ?: (isset($row['job_code']) ? ($row['id'] ?? 0) : 0));
    //  '_nosus' — the plan with its extension and early end but WITHOUT the suspensions (to count
    //  what a suspension takes out and has to give back).
    $sus = !empty($row['_nosus']) ? [] : dc_suspended_days($jid, (int)($row['billing_charge_suspension'] ?? 0));
    if ($sus) $dates = array_values(array_filter($dates, fn($d) => !isset($sus[$d])));
    //  A posting whose days changed: its man-months follow the days kept in each month —
    //  a part month pro-rata (min-days basis: days ÷ the minimum, capped at one; calendar
    //  basis: days ÷ the month's working days).
    if ($dates !== $orig && ($extra['manmonths'] ?? null) !== null) {
        $min = max(1, (int)($extra['min_days'] ?? 26)); $basis = (string)($extra['basis'] ?? 'CALENDAR');
        $byMonth = []; foreach ($dates as $d) $byMonth[substr($d, 0, 7)] = ($byMonth[substr($d, 0, 7)] ?? 0) + 1;
        $avail = []; foreach (($extra['manmonths'] ?? []) as $m) $avail[$m['month']] = (int)$m['working_days'];
        $claim = 0.0;
        foreach ($byMonth as $ym => $n) {
            if ($basis === 'MIN_DAYS') $u = min(1.0, $n / $min);
            else {
                $w = $avail[$ym] ?? 0;
                if (!$w) { for ($t = strtotime($ym . '-01'); date('Y-m', $t) === $ym; $t += 86400) if (!function_exists('is_working_day') || is_working_day(date('Y-m-d', $t), $office, $forced)) $w++; }
                $u = $w ? min(1.0, $n / $w) : 0.0;
            }
            $claim += round($u, 4);
        }
        $extra['claimable'] = round($claim, 4);
    }
    return $dates;
}

// ---- recompute a deputation after a change -------------------------------------------------------
//  Stored dates, the day-by-day engineer list, the client value and the credit follow the
//  change. The per-day engineers already set are kept. Returns [old, new] figures for History.
function dc_refresh($jobId) {
    dc_migrate();
    $job = ops_one("SELECT * FROM jobs WHERE id=?", [(int)$jobId]); if (!$job) return null;
    $call = ops_one("SELECT * FROM calls WHERE id=?", [(int)$job['call_id']]) ?: [];
    //  A visit-days deputation keeps the days it was planned with, so a suspension lifted
    //  later gives them back.
    if (($job['engagement_type'] ?? '') === 'MULTIPLE' && trim((string)($job['plan_dates'] ?? '')) === '' && trim((string)$job['inspection_dates']) !== '') {
        db()->prepare("UPDATE jobs SET plan_dates=? WHERE id=?")->execute([(string)$job['inspection_dates'], (int)$jobId]);
        $job['plan_dates'] = (string)$job['inspection_dates'];
    }
    $client = (int)($call['client_id'] ?? 0) ?: null; $office = dc_exec_office($job, $call) ?: null;
    $oldDates = array_values(array_filter(explode(',', (string)$job['inspection_dates'])));
    $old = ['days' => count($oldDates), 'credit' => (float)$job['expected_credit'], 'invoice' => (float)$job['invoice_value']];
    $r = sched_resolve($job, $office, null, $client);
    $dates = $r['dates'];
    $upd = ['inspection_dates' => implode(',', $dates), 'mandays' => 0];         // the man-days follow the dates
    if ($dates) { $upd['inspection_start_date'] = $dates[0]; $upd['inspection_end_date'] = end($dates); $upd['scheduled_date'] = $dates[0]; }
    $job2 = array_merge($job, $upd);
    //  Client value, in the unit of the client's price — only where it is the worked-out
    //  figure (a value typed by the contracting office is left as it is). An engineer added
    //  in addition and not charged to the client stays at 0.
    //  "Worked out" = the value the plan comes to, the value the stored days come to, or the
    //  value this card set last time.
    $oldJob = $job; $oldJob['mandays'] = 0;
    $inv = (float)$job['invoice_value'];
    $cands = [dc_client_value($oldJob, $call, sched_resolve(array_merge($job, ['_nochange' => 1]), $office, null, $client), $oldDates),
              dc_client_value($oldJob, $call, ['type' => ''], $oldDates), ($job['dc_auto_invoice'] ?? null) !== null ? (float)$job['dc_auto_invoice'] : null];
    $auto = $inv <= 0; foreach ($cands as $c) if ($c !== null && abs($c - $inv) < 0.5) $auto = true;
    $now = dc_client_value($job2, $call, $r, $dates);
    if (!empty($job['extra_of_job_id']) && empty($job['extra_charged'])) $upd['invoice_value'] = 0;
    elseif ($now !== null && $auto) { $upd['invoice_value'] = $now; $upd['dc_auto_invoice'] = $now; }
    //  Credit: the (agreed) rate × the real days, in the credit's own unit — not where it was typed over.
    if (dc_is_cross($job, $call) && (float)$job['credit_rate'] > 0 && trim((string)($job['credit_override_reason'] ?? '')) === '' && function_exists('credit_job_units')) {
        $cu = credit_job_units($job2, array_merge($call, ['credit_type' => (string)(($job['credit_type'] ?? '') ?: ($call['credit_type'] ?? ''))]));
        $upd['expected_credit'] = round((float)$job['credit_rate'] * $cu, 2);
        //  On hold from its first day: no day is on the plan, so nothing is credited until the new dates are set.
        if (!$dates && dc_suspension_open((int)$jobId) !== '') $upd['expected_credit'] = 0.0;
    }
    $cols = function_exists('existing_columns_only') ? existing_columns_only('jobs', array_keys($upd)) : array_keys($upd);
    $upd = array_intersect_key($upd, array_flip($cols));
    $set = implode(',', array_map(fn($k) => "$k=?", array_keys($upd)));
    db()->prepare("UPDATE jobs SET $set WHERE id=?")->execute(array_merge(array_values($upd), [(int)$jobId]));
    if (function_exists('job_visits_sync')) job_visits_sync((int)$jobId, (int)($job['inspector_id'] ?? 0));
    if (function_exists('billunit_on_job_changed')) { try { billunit_on_job_changed((int)$jobId); } catch (Throwable $e) {} }
    $new = ops_one("SELECT * FROM jobs WHERE id=?", [(int)$jobId]);
    return ['old' => $old, 'new' => ['days' => count($dates), 'credit' => (float)$new['expected_credit'], 'invoice' => (float)$new['invoice_value']], 'dates' => $dates, 'job' => $new];
}
//  The client value a deputation's days come to on its price: man-day price × the days
//  (a half man-day at its own half-day price), man-month price × the man-months.
//  null when the price is not per day / month (a lump sum stays as it is).
function dc_client_value($job, $call, array $r, array $dates) {
    $rate = (float)($call['billable_rate'] ?? 0); $basis = strtoupper((string)($call['billable_basis'] ?? ''));
    if ($rate <= 0 || !in_array($basis, ['MANDAY', 'MANMONTH'], true)) return null;
    $n = max(1, count($dates));
    if ($basis === 'MANMONTH') {
        $u = (($r['type'] ?? '') === 'MONTHLY' && (float)($r['claimable'] ?? 0) > 0) ? (float)$r['claimable']
           : round($n / max(1, (int)manmonth_rule($job, (int)($call['client_id'] ?? 0) ?: null)['min_days']), 4);
        return round($rate * $u, 2);
    }
    //  Owner, 4 Dec 2026: each night / Sunday / holiday at its multiplier (the higher when two apply).
    $w = (function_exists('sp_weighted_days') && $dates) ? sp_weighted_days($dates, sp_shift($job), dc_exec_office($job, $call) ?: null, sp_job_mults($job, 'client', $call), 1.0) : $n;
    if (function_exists('job_half_day_rate') && ($h = job_half_day_rate($job)) > 0) return round($h * $w, 2);
    return round($rate * $w * (function_exists('job_day_factor') ? job_day_factor($job) : 1), 2);
}

// ---- History ---------------------------------------------------------------------------------------
function dc_record($job, $kind, $summary, $reason, array $params = [], $status = 'DONE', $isReq = 0, $from = null, $to = null, $resultJob = null) {
    dc_migrate();
    db()->prepare("INSERT INTO dep_changes (job_id, call_id, kind, status, is_request, from_office_id, to_office_id, params, summary, reason, by_name, at, result_job_id)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)")
        ->execute([(int)$job['id'], (int)$job['call_id'], $kind, $status, $isReq, $from, $to, json_encode($params), mb_substr($summary, 0, 400), mb_substr((string)$reason, 0, 500), dc_who(), date('c'), $resultJob]);
    $id = (int)db()->lastInsertId();
    //  Owner, 5 Dec 2026 (Q5): a change DONE on a deputation two offices share is shown to the
    //  other office on its Home until somebody there opens it.
    if (!$isReq && $status === 'DONE') { try { $by = dc_acting_office($job); if ($by) db()->prepare("UPDATE dep_changes SET by_office_id=? WHERE id=?")->execute([$by, $id]); } catch (Throwable $e) {} }
    if (function_exists('idems_log')) { try { idems_log('job', (int)$job['id'], 'DEP_' . $kind . ($isReq ? '_REQUESTED' : ''), ['field' => 'deputation', 'new' => $summary, 'reason' => (string)$reason]); } catch (Throwable $e) {} }
    return $id;
}
//  Which of the two offices the signed-in person acted for (0 when one office does it all, or
//  the person stands above both — a Master Admin with no home office in either).
function dc_acting_office($job) {
    $call = ops_one("SELECT * FROM calls WHERE id=?", [(int)$job['call_id']]) ?: [];
    if (!dc_is_cross($job, $call)) return 0;
    $h = dc_hold_office($job, $call); $x = dc_exec_office($job, $call);
    $home = (int)((function_exists('current_user') && current_user()) ? (current_user()['home_office_id'] ?? 0) : 0);
    if ($home === $h || $home === $x) return $home;
    $offs = function_exists('scope_offices') ? scope_offices() : 'ALL';
    if ($offs !== 'ALL') { $o = array_map('intval', (array)$offs); if (in_array($h, $o, true) && !in_array($x, $o, true)) return $h; if (in_array($x, $o, true) && !in_array($h, $o, true)) return $x; }
    return 0;
}
//  Changes the OTHER office made on deputations I share with it, not opened here yet.
function dc_done_for_me($limit = 50) {
    dc_migrate();
    if (!(is_coordinator_level() || job_allocate_role_can() || can('ops.job.close'))) return [];
    $offs = function_exists('scope_offices') ? scope_offices() : 'ALL';
    if ($offs === 'ALL') return [];                                              // someone who stands above both offices is not "the other office"
    $mine = array_map('intval', (array)$offs); $out = [];
    $rows = ops_all("SELECT d.*, j.job_code, j.sbu, j.executing_office_id, COALESCE(j.contracting_office_id, c.contracting_office_id, c.ibo_office_id) hold_office_id
                       FROM dep_changes d JOIN jobs j ON j.id=d.job_id LEFT JOIN calls c ON c.id=j.call_id
                      WHERE d.is_request=0 AND d.status='DONE' AND COALESCE(d.by_office_id,0)>0 AND COALESCE(d.seen_at,'')='' ORDER BY d.id DESC LIMIT 400") ?: [];
    foreach ($rows as $r) {
        $h = (int)$r['hold_office_id']; $x = (int)$r['executing_office_id']; $by = (int)$r['by_office_id'];
        if (!$h || !$x || $h === $x || in_array($by, $mine, true)) continue;
        $other = $by === $h ? $x : $h;
        if (!in_array($other, $mine, true) || !scope_allows($other, $r['sbu'] ?? null)) continue;
        $r['by_office'] = dc_office_name($by); $out[] = $r;
        if (count($out) >= $limit) break;
    }
    return $out;
}
//  The other office opened the card: its "new" changes are seen.
function dc_mark_seen($job, $call) {
    if (!dc_is_cross($job, $call)) return;
    $me = dc_acting_office($job); if (!$me) return;
    try { db()->prepare("UPDATE dep_changes SET seen_at=?, seen_by=? WHERE job_id=? AND is_request=0 AND COALESCE(by_office_id,0)>0 AND by_office_id<>? AND COALESCE(seen_at,'')=''")
              ->execute([date('c'), dc_who(), (int)$job['id'], $me]); } catch (Throwable $e) {}
}
//  One Home line for the "Done by the other office" list.
function dc_done_card() {
    $rows = []; try { $rows = dc_done_for_me(6); } catch (Throwable $e) {}
    if (!$rows) return '';
    $e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES);
    $h = '<div class="cd-card dc-done"><div class="cd-hd"><h3>' . $e(ucfirst(Tl('job'))) . ' changes done by the other ' . $e(Tl('office')) . '</h3><span class="cd-badge">' . count($rows) . ' new</span></div><ul class="cd-act">';
    foreach ($rows as $r) $h .= '<li><a href="' . $e(dc_request_link($r)) . '"><span><b>' . $e($r['job_code']) . '</b> · ' . $e($r['by_office']) . ': ' . $e(DC_KINDS[$r['kind']] ?? $r['kind']) . ' — ' . $e(mb_strimwidth((string)$r['summary'], 0, 110, '…'))
        . '</span><span class="chev" aria-hidden="true"></span></a></li>';
    return $h . '</ul><p class="muted" style="font-size:12px;margin:6px 2px 0">For your information — nothing to answer. A line goes away once the ' . $e(Tl('job')) . ' is opened.</p></div>';
}
function dc_history($jobId) { dc_migrate(); return ops_all("SELECT * FROM dep_changes WHERE job_id=? ORDER BY id DESC", [(int)$jobId]) ?: []; }
function dc_money($v) { return function_exists('fmoney') ? fmoney($v) : number_format((float)$v, 2); }
function dc_fd($d) { return function_exists('fdate') ? fdate($d) : $d; }

// ---- checks shared by the actions ---------------------------------------------------------------------
//  Days the engineer is not free on (another deputation, leave) — '' when free on all.
function dc_busy_on($inspectorId, array $dates, $exceptJobId, $hours = 0, $shift = '') {
    $busy = [];
    if (!$inspectorId || !function_exists('inspector_day_fits')) return $busy;
    $h = $hours > 0 ? $hours : (function_exists('day_book_hours_max') ? day_book_hours_max() : 8);
    foreach ($dates as $d) { $w = inspector_day_fits((int)$inspectorId, $d, $h, (int)$exceptJobId, (string)$shift); if ($w !== '') $busy[$d] = $w; }
    return $busy;
}
function dc_late_reason_needed($date) { return substr((string)$date, 0, 10) < date('Y-m-d'); }

// ---- EXTEND -----------------------------------------------------------------------------------------------
//  Preview (no change) or do it. $mode 'DAYS' (n working days) or 'DATE' (to date).
function dc_extend_plan($job, $mode, $n, $toDate) {
    $call = ops_one("SELECT * FROM calls WHERE id=?", [(int)$job['call_id']]) ?: [];
    $cur = array_values(array_filter(explode(',', (string)$job['inspection_dates'])));
    if (!$cur) return ['error' => 'This ' . Tl('job') . ' has no dates yet.'];
    if (trim((string)($job['billing_stop_on'] ?? '')) !== '') return ['error' => 'This ' . Tl('job') . ' was ended early on ' . dc_fd($job['billing_stop_on']) . ' — allocate a new ' . Tl('job') . ' for further days.'];
    if (!empty($job['closed_flag'])) return ['error' => 'This ' . Tl('job') . ' is closed.'];
    $office = dc_exec_office($job, $call) ?: null; $last = end($cur);
    $add = [];
    $t = strtotime($last . ' +1 day'); $guard = 0;
    while ($guard++ < 800) {
        $d = date('Y-m-d', $t); $t += 86400;
        if ($mode === 'DATE' && $d > $toDate) break;
        if (function_exists('is_working_day') && !is_working_day($d, $office)) continue;
        $add[] = $d;
        if ($mode !== 'DATE' && count($add) >= (int)$n) break;
    }
    if (!$add) return ['error' => $mode === 'DATE' ? 'Pick a date after the present end (' . dc_fd($last) . ').' : 'Type how many working days to add.'];
    $newEnd = end($add);
    $out = ['add' => $add, 'from' => $add[0], 'to' => $newEnd, 'total' => count($cur) + count($add), 'warn' => '', 'error' => ''];
    //  Contract validity — refused, as for the call (call_schedule_limit_error()).
    if (function_exists('call_contract_end') && ($end = call_contract_end($call)) !== '' && $newEnd > $end)
        return ['error' => 'The contract is valid only up to ' . dc_fd($end) . '. Extend the contract first, or extend only up to that date.'] + $out;
    //  The engineers of those days must be free (the last day's engineer carries on).
    $who = (int)$job['inspector_id'];
    try { $lv = ops_one("SELECT inspector_id FROM job_visits WHERE job_id=? AND substr(visit_date,1,10)=?", [(int)$job['id'], $last]); if ($lv && (int)$lv['inspector_id']) $who = (int)$lv['inspector_id']; } catch (Throwable $e) {}
    $busy = dc_busy_on($who, $add, (int)$job['id'], (float)($job['day_hours'] ?? 0), (string)($job['shift'] ?? ''));
    $out['engineer'] = $who; $out['busy'] = $busy;
    if ($busy) $out['error'] = (string)ops_val("SELECT name FROM inspectors WHERE id=?", [$who]) . ' is not free on ' . implode(', ', array_map('dc_fd', array_slice(array_keys($busy), 0, 6))) . (count($busy) > 6 ? ' …' : '')
        . '. Pick another end date, or ask the executing ' . Tl('office') . ' to put another engineer on those days.';
    //  Beyond what the order sold — allowed with a reason (owner 3 A).
    if (function_exists('call_ordered_days') && ($ord = call_ordered_days($call)) !== null) {
        $all = (int)ops_val("SELECT COALESCE(SUM(LENGTH(inspection_dates) - LENGTH(REPLACE(inspection_dates, ',', '')) + 1),0) FROM jobs WHERE call_id=? AND COALESCE(inspection_dates,'')<>'' AND COALESCE(extra_of_job_id,0)=0", [(int)$job['call_id']]);
        if ($all + count($add) > $ord) $out['warn'] = 'The client\'s order sold ' . $ord . ' day(s); this makes ' . ($all + count($add)) . '. Say why (kept in History).';
    }
    //  What it does to the money.
    $rate = (float)$job['credit_rate'];
    $out['credit_now'] = (float)$job['expected_credit'];
    $out['credit_new'] = dc_is_cross($job, $call) && $rate > 0 ? round((float)$job['expected_credit'] + $rate * (strtoupper((string)$job['credit_type']) === 'MANMONTH' ? count($add) / max(1, (int)manmonth_rule($job, (int)($call['client_id'] ?? 0) ?: null)['min_days']) : count($add)), 2) : null;
    return $out;
}
function dc_extend($job, $mode, $n, $toDate, $reason, $asRequestId = 0) {
    $p = dc_extend_plan($job, $mode, $n, $toDate);
    if (($p['error'] ?? '') !== '') return $p['error'];
    $reason = trim((string)$reason);
    if ($p['warn'] !== '' && $reason === '') return $p['warn'];
    db()->prepare("UPDATE jobs SET extend_until=? WHERE id=?")->execute([$p['to'], (int)$job['id']]);
    $res = dc_refresh((int)$job['id']);
    $sum = '+' . count($p['add']) . ' working day(s), ' . dc_fd($p['from']) . ' – ' . dc_fd($p['to']) . ' · now ' . count($res['dates']) . ' days'
         . ($res['old']['credit'] != $res['new']['credit'] ? ' · credit ' . dc_money($res['old']['credit']) . ' → ' . dc_money($res['new']['credit']) : '');
    dc_record($job, 'EXTEND', $sum, $reason, ['to' => $p['to'], 'add' => count($p['add']), 'beyond_order' => $p['warn'] !== '', 'request' => (int)$asRequestId]);
    if (function_exists('send_assignment_email')) { try { send_assignment_email((int)$job['id']); } catch (Throwable $e) {} }
    return '';
}

// ---- END EARLY ------------------------------------------------------------------------------------------
function dc_end_plan($job, $date) {
    $date = substr(trim((string)$date), 0, 10);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) return ['error' => 'Give the last working day.'];
    if (!empty($job['closed_flag'])) return ['error' => 'This ' . Tl('job') . ' is closed.'];
    if (trim((string)($job['billing_stop_on'] ?? '')) !== '') return ['error' => 'This ' . Tl('job') . ' already ended early on ' . dc_fd($job['billing_stop_on']) . '.'];
    $cur = array_values(array_filter(explode(',', (string)$job['inspection_dates'])));
    if ($cur && $date < $cur[0]) return ['error' => 'The last working day cannot be before the ' . Tl('job') . ' started (' . dc_fd($cur[0]) . ').'];
    if ($cur && $date >= end($cur)) return ['error' => 'That is on or after the planned end (' . dc_fd(end($cur)) . ') — nothing to end early.'];
    $kept = array_values(array_filter($cur, fn($d) => $d <= $date));
    $rate = (float)$job['credit_rate'];
    $call = ops_one("SELECT * FROM calls WHERE id=?", [(int)$job['call_id']]) ?: [];
    $creditNew = dc_is_cross($job, $call) && $rate > 0 && strtoupper((string)$job['credit_type']) !== 'MANMONTH' ? round($rate * count($kept) * (function_exists('job_day_factor') ? job_day_factor($job) : 1), 2) : null;
    return ['error' => '', 'date' => $date, 'worked' => count($kept), 'dropped' => count($cur) - count($kept), 'free_from' => date('Y-m-d', strtotime($date . ' +1 day')),
            'credit_now' => (float)$job['expected_credit'], 'credit_new' => $creditNew];
}
function dc_end_early($job, $date, $kind, $reason, $asRequestId = 0) {
    $p = dc_end_plan($job, $date); if ($p['error'] !== '') return $p['error'];
    $kinds = defined('BILLUNIT_STOP_KINDS') ? BILLUNIT_STOP_KINDS : ['TERMINATED' => 'Terminated', 'COMPLETED_EARLY' => 'Completed early', 'DEMOBILIZED' => 'Demobilised'];
    if (!isset($kinds[$kind])) return 'Say whether it was terminated, completed early or demobilised.';
    if (trim((string)$reason) === '') return 'Say why — this is the record of the early end.';
    //  Works without the Money module too: billing (when it is there) is stopped by its own rule.
    if (function_exists('billunit_end_early')) { $e = billunit_end_early((int)$job['id'], $p['date'], $kind, $reason); if ($e !== '') return $e; }
    else db()->prepare("UPDATE jobs SET billing_stop_on=?, billing_stop_kind=?, billing_stop_reason=? WHERE id=?")->execute([$p['date'], $kind, mb_substr($reason, 0, 400), (int)$job['id']]);
    $res = dc_refresh((int)$job['id']);
    dc_record($job, 'END_EARLY', $kinds[$kind] . ' · last working day ' . dc_fd($p['date']) . ' · ' . count($res['dates']) . ' days worked'
        . ($res['old']['credit'] != $res['new']['credit'] ? ' · credit ' . dc_money($res['old']['credit']) . ' → ' . dc_money($res['new']['credit']) : ''), $reason,
        ['date' => $p['date'], 'kind' => $kind, 'request' => (int)$asRequestId]);
    return '';
}

// ---- SUSPEND / RESUME (the deputation status history — the client's billing reads it too) ---------------
function dc_suspension_open($jobId) {
    try { $last = ops_one("SELECT new_status, at FROM dep_status_events WHERE job_id=? ORDER BY at DESC, id DESC LIMIT 1", [(int)$jobId]); } catch (Throwable $e) { $last = null; }
    return $last && strtoupper((string)$last['new_status']) === 'SUSPENDED' ? substr((string)$last['at'], 0, 10) : '';
}
function dc_status_event($jobId, $new, $date, $reason) {
    $old = (string)(ops_val("SELECT dep_status FROM jobs WHERE id=?", [(int)$jobId]) ?: '');
    db()->prepare("INSERT INTO dep_status_events (job_id,old_status,new_status,reason,actor,at) VALUES (?,?,?,?,?,?)")
        ->execute([(int)$jobId, $old, $new, (string)$reason, function_exists('pdso_actor') ? pdso_actor() : dc_who(), $date . 'T00:00:00']);
    if ($date <= date('Y-m-d')) db()->prepare("UPDATE jobs SET dep_status=? WHERE id=?")->execute([$new, (int)$jobId]);
}
//  ---- Owner, 5 Dec 2026 (DC-01 / DC-05, answers Q1–Q3) ---------------------------------------------
//  "When we suspend the call of 3 days for 01 day it cancels the complete call … It was three and
//   now it shows no call dates." Three real-life cases, all under Suspend / Resume:
//    · a day (or some days) is not possible and the date work resumes is known —
//        "do it later" (the default, Q2): the same number of days, moved to after the end;
//        "drop it": the call becomes shorter;
//    · on hold — the client will give the new date: the remaining days are KEPT as "to re-date"
//        (never "0 days"); the engineer is free at once; Resume sets the new dates and gives
//        every one of those days back (Q3: the same engineer, if free).
//  Nothing is stored that was not stored before: the suspension is the same two status events,
//  the days given back are the same jobs.extend_until an Extend writes.
//
//  The plan with its extension and early end, without the suspensions.
function dc_plan_nosus($job) {
    $call = ops_one("SELECT * FROM calls WHERE id=?", [(int)$job['call_id']]) ?: [];
    return sched_resolve(array_merge($job, ['_nosus' => 1]), dc_exec_office($job, $call) ?: null, null, (int)($call['client_id'] ?? 0) ?: null)['dates'];
}
//  On hold: how many days wait for a new date (0 when not on hold).
function dc_redate_count($job) {
    $since = dc_suspension_open((int)$job['id']); if ($since === '') return 0;
    return count(array_filter(dc_plan_nosus($job), fn($d) => $d >= $since));
}
//  The working days that give $n days back after $after (and after the present end): the
//  engineer must be free on them and the contract still valid. ['add'=>[…],'to'=>…,'error'=>…].
function dc_makeup_plan($job, $n, $after) {
    $n = (int)$n; if ($n <= 0) return ['add' => [], 'to' => '', 'error' => ''];
    $call = ops_one("SELECT * FROM calls WHERE id=?", [(int)$job['call_id']]) ?: [];
    $office = dc_exec_office($job, $call) ?: null;
    $plan = dc_plan_nosus($job); $base = max($plan ? end($plan) : '', (string)$after);
    if ($base === '') return ['add' => [], 'to' => '', 'error' => 'This ' . Tl('job') . ' has no dates yet.'];
    $add = []; $t = strtotime($base . ' +1 day'); $guard = 0;
    while (count($add) < $n && $guard++ < 800) { $d = date('Y-m-d', $t); $t += 86400; if (function_exists('is_working_day') && !is_working_day($d, $office)) continue; $add[] = $d; }
    $out = ['add' => $add, 'to' => end($add), 'error' => ''];
    if (function_exists('call_contract_end') && ($end = call_contract_end($call)) !== '' && $out['to'] > $end)
        return ['error' => 'The contract is valid only up to ' . dc_fd($end) . ' — the days cannot be moved beyond it. Drop them instead, or extend the contract first.'] + $out;
    $who = (int)$job['inspector_id'];
    $busy = $who ? dc_busy_on($who, $add, (int)$job['id'], (float)($job['day_hours'] ?? 0), (string)($job['shift'] ?? '')) : [];
    if ($busy) $out['error'] = (string)ops_val("SELECT name FROM inspectors WHERE id=?", [$who]) . ' is not free on ' . implode(', ', array_map('dc_fd', array_slice(array_keys($busy), 0, 6)))
        . '. Pick another date, or use Change engineer for those days first.';
    return $out;
}
//  What a suspension would do — nothing is written. $resume '' = on hold (new date awaited).
//  ['error','now'=>[…],'after'=>[…],'out'=>[days taken out],'add'=>[days given back],'to','redate'=>n].
function dc_suspend_plan($job, $from, $resume, $later) {
    dc_migrate();
    $from = substr(trim((string)$from), 0, 10); $resume = substr(trim((string)$resume), 0, 10);
    $now = array_values(array_filter(explode(',', (string)$job['inspection_dates'])));
    $out = ['error' => '', 'now' => $now, 'after' => $now, 'out' => [], 'add' => [], 'to' => '', 'redate' => 0];
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) return ['error' => 'Give the first day that is not possible.'] + $out;
    if ($resume !== '' && $resume <= $from) return ['error' => 'The work resumes after the suspension starts.'] + $out;
    if (!empty($job['closed_flag'])) return ['error' => 'This ' . Tl('job') . ' is closed.'] + $out;
    if (trim((string)($job['billing_stop_on'] ?? '')) !== '') return ['error' => 'This ' . Tl('job') . ' was ended early on ' . dc_fd($job['billing_stop_on']) . '.'] + $out;
    if (dc_suspension_open((int)$job['id']) !== '') return ['error' => 'It is already on hold — use Resume to set the new dates first.'] + $out;
    try { $later0 = (string)(ops_val("SELECT MAX(at) FROM dep_status_events WHERE job_id=?", [(int)$job['id']]) ?: ''); } catch (Throwable $e) { $later0 = ''; }
    if ($later0 !== '' && substr($later0, 0, 10) >= $from) return ['error' => 'A suspension is already recorded up to ' . dc_fd(substr($later0, 0, 10)) . '. Pick a later day.'] + $out;
    $take = array_values(array_filter($now, fn($d) => $d >= $from && ($resume === '' || $d < $resume)));
    if (!$take) return ['error' => 'No working day of this ' . Tl('job') . ' falls ' . ($resume === '' ? 'on or after ' . dc_fd($from) : 'between ' . dc_fd($from) . ' and ' . dc_fd(date('Y-m-d', strtotime($resume . ' -1 day')))) . ' — nothing to suspend.'] + $out;
    $closed = []; foreach (job_visits((int)$job['id']) as $v) if (in_array(strtoupper((string)$v['status']), ['DONE', 'NO_INSPECTION'], true)) $closed[substr((string)$v['visit_date'], 0, 10)] = true;
    foreach ($take as $d) if (isset($closed[$d])) return ['error' => dc_fd($d) . ' is already worked and closed — it cannot be suspended.'] + $out;
    $out['out'] = $take; $out['after'] = array_values(array_diff($now, $take));
    if ($resume === '') { $out['redate'] = count($take); return $out; }                      // on hold: kept "to re-date"
    if ($later) {
        $m = dc_makeup_plan($job, count($take), date('Y-m-d', strtotime($resume . ' -1 day')));
        if ($m['error'] !== '') return ['error' => $m['error']] + $out;
        $out['add'] = $m['add']; $out['to'] = $m['to']; $out['after'] = array_values(array_merge($out['after'], $m['add']));
    }
    return $out;
}
function dc_suspend($job, $from, $resume, $reason, $asRequestId = 0, $later = false) {
    $from = substr(trim((string)$from), 0, 10); $resume = substr(trim((string)$resume), 0, 10);
    if (trim((string)$reason) === '') return 'Say why it is suspended.';
    $p = dc_suspend_plan($job, $from, $resume, $later);
    if ($p['error'] !== '') return $p['error'];
    dc_status_event((int)$job['id'], 'SUSPENDED', $from, $reason);
    if ($resume !== '') dc_status_event((int)$job['id'], 'ACTIVE', $resume, 'Resume as planned');
    if ($p['to'] !== '') db()->prepare("UPDATE jobs SET extend_until=? WHERE id=?")->execute([$p['to'], (int)$job['id']]);
    $res = dc_refresh((int)$job['id']);
    $n = count($p['out']);
    $sum = $resume === '' ? 'On hold from ' . dc_fd($from) . ' — ' . $n . ' day' . ($n === 1 ? '' : 's') . ' to re-date when the new date is known'
         : $n . ' day' . ($n === 1 ? '' : 's') . ' not possible (' . implode(', ', array_map('dc_fd', array_slice($p['out'], 0, 6))) . ($n > 6 ? ' …' : '') . ') — '
           . ($p['add'] ? 'done later on ' . implode(', ', array_map('dc_fd', array_slice($p['add'], 0, 6))) . (count($p['add']) > 6 ? ' …' : '') : 'dropped');
    dc_record($job, 'SUSPEND', $sum . ' · ' . count($res['dates']) . ' days now'
        . ($res['old']['credit'] != $res['new']['credit'] ? ' · credit ' . dc_money($res['old']['credit']) . ' → ' . dc_money($res['new']['credit']) : ''), $reason,
        ['from' => $from, 'resume' => $resume, 'later' => $later ? 1 : 0, 'request' => (int)$asRequestId]);
    if (function_exists('send_assignment_email')) { try { send_assignment_email((int)$job['id']); } catch (Throwable $e) {} }
    return '';
}
//  What setting the new date would do — nothing is written. Every day that waited is given back.
function dc_resume_plan($job, $date) {
    $date = substr(trim((string)$date), 0, 10);
    $now = array_values(array_filter(explode(',', (string)$job['inspection_dates'])));
    $out = ['error' => '', 'now' => $now, 'after' => $now, 'add' => [], 'to' => '', 'redate' => 0];
    $since = dc_suspension_open((int)$job['id']);
    if ($since === '') return ['error' => 'It is not on hold.'] + $out;
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date <= $since) return ['error' => 'The work resumes after it was put on hold (' . dc_fd($since) . ').'] + $out;
    $plan = dc_plan_nosus($job);
    $wait = array_values(array_filter($plan, fn($d) => $d >= $since)); $out['redate'] = count($wait);
    $back = array_values(array_filter($wait, fn($d) => $d >= $date));                          // planned days on / after the new date come back by themselves
    $lost = count($wait) - count($back);
    $who = (int)$job['inspector_id'];
    $busy = ($who && $back) ? dc_busy_on($who, $back, (int)$job['id'], (float)($job['day_hours'] ?? 0), (string)($job['shift'] ?? '')) : [];
    if ($busy) return ['error' => (string)ops_val("SELECT name FROM inspectors WHERE id=?", [$who]) . ' is not free on ' . implode(', ', array_map('dc_fd', array_slice(array_keys($busy), 0, 6))) . '. Pick another date, or use Change engineer first.'] + $out;
    $m = dc_makeup_plan($job, $lost, date('Y-m-d', strtotime($date . ' -1 day')));
    if ($m['error'] !== '') return ['error' => $m['error']] + $out;
    $out['add'] = array_values(array_merge($back, $m['add'])); $out['to'] = $m['to'];
    $out['after'] = array_values(array_merge($now, $out['add'])); sort($out['after']);
    return $out;
}
function dc_resume($job, $date, $reason, $asRequestId = 0) {
    $date = substr(trim((string)$date), 0, 10);
    $p = dc_resume_plan($job, $date);
    if ($p['error'] !== '') return $p['error'];
    dc_status_event((int)$job['id'], 'ACTIVE', $date, $reason ?: 'Resumed');
    if ($p['to'] !== '') db()->prepare("UPDATE jobs SET extend_until=? WHERE id=?")->execute([$p['to'], (int)$job['id']]);
    $res = dc_refresh((int)$job['id']);
    $n = count($p['add']);
    dc_record($job, 'RESUME', 'New dates set — work resumes ' . dc_fd($date) . ($n ? ' · ' . $n . ' day' . ($n === 1 ? '' : 's') . ' given back (' . dc_fd($p['add'][0]) . ($n > 1 ? ' – ' . dc_fd(end($p['add'])) : '') . ')' : '')
        . ' · ' . count($res['dates']) . ' days now', $reason, ['date' => $date, 'request' => (int)$asRequestId]);
    if (function_exists('send_assignment_email')) { try { send_assignment_email((int)$job['id']); } catch (Throwable $e) {} }
    return '';
}
//  Deputations on hold, by call — for the Call register and the call page: [call_id => [['job_id','job_code','since','n'], …]].
function dc_on_hold_map() {
    dc_migrate(); $out = [];
    try {
        $rows = ops_all("SELECT j.* FROM jobs j WHERE COALESCE(j.closed_flag,0)=0 AND COALESCE(j.stage,'')<>'CANCELLED'
                            AND (SELECT e.new_status FROM dep_status_events e WHERE e.job_id=j.id ORDER BY e.at DESC, e.id DESC LIMIT 1) = 'SUSPENDED'") ?: [];
    } catch (Throwable $e) { $rows = []; }
    foreach ($rows as $j) $out[(int)$j['call_id']][] = ['job_id' => (int)$j['id'], 'job_code' => (string)$j['job_code'], 'since' => dc_suspension_open((int)$j['id']), 'n' => dc_redate_count($j)];
    return $out;
}

// ---- CHANGE ENGINEER (a date range; the days, billing and credit stay the same) ----------------------
function dc_change_engineer($job, $from, $to, $inspectorId, $reasonCode, $note, $lateWhy = '') {
    dc_migrate();
    $from = substr(trim((string)$from), 0, 10); $to = substr(trim((string)$to), 0, 10) ?: $from;
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || $to < $from) return 'Give the dates — from and to.';
    if (!isset(DC_ENG_REASONS[$reasonCode])) return 'Say why the engineer changes.';
    if ($reasonCode === 'OTHER' && trim((string)$note) === '') return 'Say why the engineer changes.';
    $inspectorId = (int)$inspectorId; if ($inspectorId <= 0) return 'Pick the engineer who takes over.';
    $call0 = ops_one("SELECT * FROM calls WHERE id=?", [(int)$job['call_id']]) ?: [];
    if (!dc_engineer_allowed($inspectorId, $job, $call0)) return 'That person cannot be sent on this ' . Tl('job') . ' (another office\'s engineer, or never sent to site).';
    if (!empty($job['closed_flag'])) return 'This ' . Tl('job') . ' is closed.';
    if (dc_late_reason_needed($from) && trim((string)$lateWhy) === '') return 'Those days are already past — say why this is entered late.';
    $allDates = array_values(array_filter(explode(',', (string)$job['inspection_dates'])));
    $dates = array_values(array_filter($allDates, fn($d) => $d >= $from && $d <= $to));
    if (!$dates) return 'No working day of this ' . Tl('job') . ' falls between ' . dc_fd($from) . ' and ' . dc_fd($to) . '.';
    //  A day already worked and closed keeps the engineer who worked it.
    $closed = []; foreach (job_visits((int)$job['id']) as $v) if (in_array(strtoupper((string)$v['status']), ['DONE', 'NO_INSPECTION'], true)) $closed[substr((string)$v['visit_date'], 0, 10)] = true;
    $dates = array_values(array_filter($dates, fn($d) => !isset($closed[$d])));
    if (!$dates) return 'Every day in that range is already closed — the engineer who worked it stays on record.';
    $busy = dc_busy_on($inspectorId, $dates, (int)$job['id'], (float)($job['day_hours'] ?? 0), (string)($job['shift'] ?? ''));
    if ($busy) return (string)ops_val("SELECT name FROM inspectors WHERE id=?", [$inspectorId]) . ' is not free on ' . implode(', ', array_map('dc_fd', array_slice(array_keys($busy), 0, 6))) . ' — ' . reset($busy) . '. Pick someone else, or other dates.';
    $per = array_fill_keys($dates, $inspectorId);
    //  The whole deputation (every day not yet closed) → the deputation's engineer changes too.
    $open = array_values(array_filter($allDates, fn($d) => !isset($closed[$d])));
    $single = count($allDates) <= 1 || $dates === $open;
    $was = (string)ops_val("SELECT name FROM inspectors WHERE id=?", [(int)$job['inspector_id']]);
    if ($single && function_exists('tosrm_reassign')) tosrm_reassign((int)$job['id'], $inspectorId, DC_ENG_REASONS[$reasonCode] . ($note !== '' ? ' — ' . $note : ''));
    if (function_exists('job_visits_sync')) job_visits_sync((int)$job['id'], (int)($single ? $inspectorId : $job['inspector_id']), $per);
    $name = (string)ops_val("SELECT name FROM inspectors WHERE id=?", [$inspectorId]);
    dc_record($job, 'CHANGE_ENG', dc_fd($dates[0]) . ($dates[0] !== end($dates) ? ' – ' . dc_fd(end($dates)) : '') . ' (' . count($dates) . ' day' . (count($dates) === 1 ? '' : 's') . ') · ' . ($was ?: '—') . ' → ' . $name,
        DC_ENG_REASONS[$reasonCode] . ($note !== '' ? ' — ' . $note : '') . ($lateWhy !== '' ? ' · entered late: ' . $lateWhy : ''), ['from' => $from, 'to' => $to, 'inspector_id' => $inspectorId, 'reason' => $reasonCode]);
    if (function_exists('send_per_date_assignment_emails')) { try { send_per_date_assignment_emails((int)$job['id'], [$inspectorId]); } catch (Throwable $e) {} }
    return '';
}

// ---- ADD AN ENGINEER (in addition — a linked extra deputation on the same work) ---------------------
//  Only on the contracting office's instruction (owner). Charged to the client unless the
//  contracting office said otherwise, with a reason; the executing office gets the credit
//  for the man-day either way (owner, 4 Dec: 2 A).
function dc_add_engineer($job, array $dates, $inspectorId, $charged, $reason, $instructionId = 0, $shift = null, $execChose = false) {
    $shift = function_exists('sp_shift') ? sp_shift(['shift' => $shift ?? ($job['shift'] ?? '')]) : '';
    dc_migrate();
    $dates = array_values(array_unique(array_filter(array_map(fn($d) => substr(trim((string)$d), 0, 10), $dates), fn($d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d))));
    sort($dates);
    if (!$dates) return ['', 'Give the date(s) for the extra engineer.'];
    $inspectorId = (int)$inspectorId; if ($inspectorId <= 0) return ['', 'Pick the extra engineer.'];
    $call0 = ops_one("SELECT * FROM calls WHERE id=?", [(int)$job['call_id']]) ?: [];
    //  Owner, 7 Dec 2026: when the executing office named the person in its request, the contracting
    //  office's Agree adds that person — checked as the executing office's choice, not the agreer's view.
    if (!($execChose ? dc_engineer_allowed_for_exec($inspectorId, $job, $call0) : dc_engineer_allowed($inspectorId, $job, $call0))) return ['', 'That person cannot be sent on this ' . Tl('job') . ' (another office\'s engineer, or never sent to site).'];
    if ($inspectorId === (int)$job['inspector_id']) return ['', 'That engineer is already on this ' . Tl('job') . ' — pick another person.'];
    if (trim((string)$reason) === '') return ['', 'Say why an extra engineer is needed.'];
    $busy = dc_busy_on($inspectorId, $dates, 0, (float)($job['day_hours'] ?? 0), $shift);
    if ($busy) return ['', (string)ops_val("SELECT name FROM inspectors WHERE id=?", [$inspectorId]) . ' is not free on ' . implode(', ', array_map('dc_fd', array_keys($busy))) . ' — ' . reset($busy) . '.'];
    $copy = ['call_id', 'executing_office_id', 'contracting_office_id', 'inspection_type', 'service_code', 'activity_id', 'sbu', 'credit_type', 'credit_rate', 'credit_direction',
             'reporting_frequency', 'report_custom_days', 'deliverables', 'quotation_id', 'contract_number', 'folder_link', 'day_unit', 'day_hours', 'is_outstation', 'chargeable_heads', 'boss_id',
             'half_day_rate', 'sp_night', 'sp_weekoff', 'sp_holiday', 'cr_sp_night', 'cr_sp_weekoff', 'cr_sp_holiday'];
    $have = function_exists('existing_columns_only') ? existing_columns_only('jobs', $copy) : $copy;
    $cols = ['job_code', 'inspector_id', 'engagement_type', 'inspection_dates', 'scheduled_date', 'inspection_start_date', 'inspection_end_date', 'stage', 'closed_flag', 'extra_of_job_id', 'extra_charged', 'extra_reason', 'created_by', 'created_at', 'shift'];
    $vals = [ops_next_code('jobs', 'job_code', 'JOB'), $inspectorId, 'MULTIPLE', implode(',', $dates), $dates[0], $dates[0], end($dates), 'ALLOCATED', 0, (int)$job['id'], $charged ? 1 : 0, mb_substr($reason, 0, 400), dc_who(), date('c'), $shift];
    foreach ($have as $c) { $cols[] = $c; $vals[] = $job[$c] ?? null; }
    db()->prepare("INSERT INTO jobs (" . implode(',', $cols) . ") VALUES (" . implode(',', array_fill(0, count($cols), '?')) . ")")->execute($vals);
    $newId = (int)db()->lastInsertId();
    dc_refresh($newId);                                                        // its value and credit, by the same rule
    $new = ops_one("SELECT * FROM jobs WHERE id=?", [$newId]);
    $name = (string)ops_val("SELECT name FROM inspectors WHERE id=?", [$inspectorId]);
    dc_record($job, 'ADD_ENG', $name . ' in addition · ' . ($shift === 'NIGHT' ? 'night shift · ' : ($shift === 'DAY' ? 'day shift · ' : '')) . implode(', ', array_map('dc_fd', $dates)) . ' · ' . ($charged ? 'client charged' : 'not charged to the client')
        . ((float)$new['expected_credit'] > 0 ? ' · credit +' . dc_money($new['expected_credit']) : '') . ' · ' . $new['job_code'], $reason,
        ['dates' => $dates, 'inspector_id' => $inspectorId, 'charged' => $charged ? 1 : 0, 'instruction' => (int)$instructionId], 'DONE', 0, null, null, $newId);
    if (function_exists('send_assignment_email')) { try { send_assignment_email($newId); } catch (Throwable $e) {} }
    return [$new['job_code'], ''];
}
function dc_extras($jobId) { dc_migrate(); return ops_all("SELECT j.*, i.name inspector_name FROM jobs j LEFT JOIN inspectors i ON i.id=j.inspector_id WHERE j.extra_of_job_id=? ORDER BY j.inspection_start_date, j.id", [(int)$jobId]) ?: []; }

// ---- REQUESTS between the two offices ---------------------------------------------------------------
//  EXTEND / END_EARLY / SUSPEND / RESUME: executing → contracting (the contracting office does it).
//  ADD_ENG: contracting → executing is an INSTRUCTION (the executing office adds the person);
//           executing → contracting is a request for one (the contracting office agrees by
//           turning it into an instruction, or declines).
function dc_request($job, $kind, array $params, $reason) {
    dc_migrate();
    $call = ops_one("SELECT * FROM calls WHERE id=?", [(int)$job['call_id']]) ?: [];
    if (!isset(DC_KINDS[$kind]) || $kind === 'CHANGE_ENG') return 'That cannot be requested.';
    if (!dc_is_cross($job, $call)) return 'One office does this ' . Tl('job') . ' end to end — nothing to request.';
    if (trim((string)$reason) === '') return 'Say why — the other office reads it.';
    $exe = dc_exec_office($job, $call); $hold = dc_hold_office($job, $call);
    //  ADD_ENG from the contracting office is its instruction; everything else goes executing → contracting.
    if ($kind === 'ADD_ENG' && dc_can_contract($job, $call)) { $from = $hold; $to = $exe; }
    elseif (dc_can_exec($job, $call)) { $from = $exe; $to = $hold; }
    else return 'Only the two offices on this ' . Tl('job') . ' can ask.';
    if ($kind === 'ADD_ENG' && empty($params['dates'])) return 'Give the date(s) for the extra engineer.';
    dc_record($job, $kind, dc_request_words($kind, $params), $reason, $params, 'PENDING', 1, $from, $to);
    return '';
}
//  True when the person acts only for the executing office (not also for the contracting one).
function dc_can_exec_only($job, $call) { return dc_can_exec($job, $call) && !dc_can_contract($job, $call); }
function dc_request_words($kind, $p) {
    switch ($kind) {
        case 'EXTEND':    return 'Extend by ' . (($p['mode'] ?? 'DAYS') === 'DATE' ? 'to ' . dc_fd($p['to'] ?? '') : (int)($p['n'] ?? 0) . ' working day(s)');
        case 'END_EARLY': return 'End early — last working day ' . dc_fd($p['date'] ?? '');
        case 'SUSPEND':   return ($p['resume'] ?? '') === '' ? 'Put on hold from ' . dc_fd($p['from'] ?? '') . ' — the client will give the new date'
                               : 'Suspend ' . dc_fd($p['from'] ?? '') . ((($p['to'] ?? '') !== '' && $p['to'] !== ($p['from'] ?? '')) ? ' – ' . dc_fd($p['to']) : '') . ', work resumes ' . dc_fd($p['resume']) . ((string)($p['later'] ?? '0') === '1' ? ' · the days done later' : ' · the days dropped');
        case 'RESUME':    return 'Set the new dates — work resumes ' . dc_fd($p['date'] ?? '');
        case 'ADD_ENG':   return (!empty($p['inspector_id']) ? (string)ops_val("SELECT name FROM inspectors WHERE id=?", [(int)$p['inspector_id']]) . ' as an extra engineer' : 'An extra engineer') . (($p['shift'] ?? '') === 'NIGHT' ? ' (night shift)' : (($p['shift'] ?? '') === 'DAY' ? ' (day shift)' : '')) . ' on ' . implode(', ', array_map('dc_fd', (array)($p['dates'] ?? [])))
                               . (!empty($p['ask']) ? '' : (empty($p['charged']) ? ' (not charged to the client)' : ' (charged to the client)'));
    }
    return DC_KINDS[$kind] ?? $kind;
}
function dc_requests_for_job($jobId) { dc_migrate(); return ops_all("SELECT * FROM dep_changes WHERE job_id=? AND is_request=1 AND status='PENDING' ORDER BY id", [(int)$jobId]) ?: []; }
//  May the signed-in person answer this request? The office it is addressed to.
function dc_request_can_answer($req, $job, $call) {
    if (is_master()) return true;
    $to = (int)$req['to_office_id'];
    if ($to === dc_hold_office($job, $call)) return dc_can_contract($job, $call) && scope_allows($to, $job['sbu'] ?? null);
    return dc_can_exec($job, $call) && scope_allows($to, $job['sbu'] ?? null);
}
function dc_request_can_withdraw($req, $job, $call) {
    if (is_master()) return true;
    $from = (int)$req['from_office_id'];
    return $from > 0 && scope_allows($from, $job['sbu'] ?? null) && (dc_can_exec($job, $call) || dc_can_contract($job, $call));
}
function dc_request_close($reqId, $status, $why = '') {
    db()->prepare("UPDATE dep_changes SET status=?, decided_by=?, decided_at=?, decline_reason=? WHERE id=? AND status='PENDING'")
        ->execute([$status, dc_who(), date('c'), mb_substr((string)$why, 0, 400), (int)$reqId]);
    $r = ops_one("SELECT * FROM dep_changes WHERE id=?", [(int)$reqId]);
    if ($r && function_exists('idems_log')) { try { idems_log('job', (int)$r['job_id'], 'DEP_REQUEST_' . $status, ['field' => 'deputation', 'new' => $r['summary'], 'reason' => (string)$why]); } catch (Throwable $e) {} }
}
//  Requests waiting for MY office (Today's priorities / pending tasks).
function dc_waiting_for_me() {
    dc_migrate();
    $rows = ops_all("SELECT d.*, j.job_code, j.sbu, j.executing_office_id, j.contracting_office_id, j.call_id jcall FROM dep_changes d JOIN jobs j ON j.id=d.job_id
                      WHERE d.is_request=1 AND d.status='PENDING' ORDER BY d.id") ?: [];
    $out = [];
    foreach ($rows as $r) {
        $job = ops_one("SELECT * FROM jobs WHERE id=?", [(int)$r['job_id']]); if (!$job) continue;
        $call = ops_one("SELECT * FROM calls WHERE id=?", [(int)$job['call_id']]) ?: [];
        if (dc_request_can_answer($r, $job, $call)) $out[] = $r;
    }
    return $out;
}

// ---- The executing office must not change the length behind the contracting office's back ----------
//  Called from the deputation save: '' when allowed, else why not.
function dc_length_change_block($job, $call, array $newDates) {
    if (!$job || !dc_is_cross($job, $call) || dc_can_contract($job, $call)) return '';
    $old = array_values(array_filter(explode(',', (string)$job['inspection_dates'])));
    if (!$old || !$newDates) return '';
    if (count($old) === count($newDates) && end($old) === end($newDates) && $old[0] === $newDates[0]) return '';
    return 'The length of this ' . Tl('job') . ' is set by ' . dc_office_name(dc_hold_office($job, $call)) . ', which holds the contract. Use "Ask to extend" or "Ask to end early" on the Plan & changes card; the engineer, hours and other details you can change here.';
}

// ---- The screen actions (POST /dep-change?id=JOB, GET /dep-change-preview) -----------------------------
//  Either office acts on its own part; anyone else is refused. A deputation of a call the
//  contracting office holds is reached from the call page, so the contracting office does
//  not need the executing office's deputation page to act.
function dc_back($job) {
    $to = (string)($_POST['back'] ?? $_GET['back'] ?? '');
    return $to === 'call' ? '/call?id=' . (int)$job['call_id'] . '#plan-' . (int)$job['id'] : '/job?id=' . (int)$job['id'] . '#plan';
}
function ops_dep_change_preview() {
    dc_migrate();
    header('Content-Type: application/json');
    $job = ops_one("SELECT * FROM jobs WHERE id=?", [(int)($_GET['id'] ?? 0)]);
    $call = $job ? (ops_one("SELECT * FROM calls WHERE id=?", [(int)$job['call_id']]) ?: []) : [];
    if (!$job || !(dc_can_contract($job, $call) || dc_can_exec($job, $call))) { echo json_encode(['error' => 'Not allowed.']); return true; }
    $act = (string)($_GET['act'] ?? '');
    if ($act === 'extend') $p = dc_extend_plan($job, (string)($_GET['mode'] ?? 'DAYS'), (int)($_GET['n'] ?? 0), (string)($_GET['to'] ?? ''));
    elseif ($act === 'end') $p = dc_end_plan($job, (string)($_GET['date'] ?? ''));
    elseif ($act === 'suspend' || $act === 'resume') {
        if ($act === 'suspend') { $sp = dc_suspend_post($_GET); $p = dc_suspend_plan($job, $sp['from'], $sp['resume'], $sp['later'] === '1'); $p['hold'] = $sp['hold'] === '1'; }
        else $p = dc_resume_plan($job, (string)($_GET['date'] ?? ''));
        $fmt = function (array $d) { $n = count($d); if (!$n) return 'no days'; return $n <= 6 ? implode(', ', array_map('dc_fd', $d)) : dc_fd($d[0]) . ' – ' . dc_fd(end($d)); };
        $p = ['error' => $p['error'], 'hold' => !empty($p['hold']), 'now_n' => count($p['now']), 'after_n' => count($p['after']), 'now_txt' => $fmt($p['now']), 'after_txt' => $fmt($p['after']),
              'out_n' => count($p['out'] ?? []), 'add_n' => count($p['add']), 'add_txt' => $p['add'] ? $fmt($p['add']) : '', 'redate' => (int)$p['redate']];
        echo json_encode($p); return true;
    }
    else $p = ['error' => 'Unknown.'];
    foreach (['from', 'to', 'date', 'free_from'] as $k) if (!empty($p[$k])) $p[$k . '_txt'] = dc_fd($p[$k]);
    foreach (['credit_now', 'credit_new'] as $k) if (isset($p[$k]) && $p[$k] !== null) $p[$k . '_txt'] = dc_money($p[$k]);
    if (isset($p['busy'])) $p['busy'] = array_map('dc_fd', array_keys($p['busy']));
    $p['n_add'] = isset($p['add']) ? count($p['add']) : 0; unset($p['add']);
    echo json_encode($p); return true;
}
function ops_dep_change($method) {
    dc_migrate();
    $job = ops_one("SELECT * FROM jobs WHERE id=?", [(int)($_GET['id'] ?? 0)]);
    if (!$job) { http_response_code(404); view('notfound'); return true; }
    $call = ops_one("SELECT * FROM calls WHERE id=?", [(int)$job['call_id']]) ?: [];
    $C = dc_can_contract($job, $call); $X = dc_can_exec($job, $call); $cross = dc_is_cross($job, $call);
    ops_require($C || $X, 'Only the two offices on this ' . Tl('job') . ' can change it.');
    if ($method !== 'POST') redirect(dc_back($job));
    if (($why = job_lock_block($job)) !== '' && ($_POST['act'] ?? '') !== 'withdraw') { flash($why, 'error'); redirect(dc_back($job)); }
    $act = (string)($_POST['act'] ?? ''); $P = $_POST; $reason = trim((string)($P['reason'] ?? ''));
    $err = ''; $ok = '';
    //  The contracting office's own actions — on a same-office deputation, that office.
    $contractAct = function ($kind) use ($job, $call, $C, $X, $cross, $P, $reason) {
        $reqId = (int)($P['request_id'] ?? 0);
        if (!$C) {
            //  The executing office asks instead (owner: "he must ask contracting office").
            if (!$X || !$cross) return 'Only ' . dc_office_name(dc_hold_office($job, $call)) . ' can do this.';
            $params = dc_params_from_post($kind, $P, dc_exec_office($job, $call) ?: null);
            return dc_request($job, $kind, $params, $reason) ?: '__requested';
        }
        switch ($kind) {
            case 'EXTEND':    $e = dc_extend($job, (string)($P['mode'] ?? 'DAYS'), (int)($P['n'] ?? 0), (string)($P['to'] ?? ''), $reason, $reqId); break;
            case 'END_EARLY': $e = dc_end_early($job, (string)($P['date'] ?? ''), (string)($P['kind'] ?? ''), $reason, $reqId); break;
            case 'SUSPEND':   $sp = dc_suspend_post($P); $e = dc_suspend($job, $sp['from'], $sp['resume'], $reason, $reqId, $sp['later'] === '1'); break;
            case 'RESUME':    $e = dc_resume($job, (string)($P['date'] ?? ''), $reason, $reqId); break;
            default: $e = 'Unknown change.';
        }
        if ($e === '' && $reqId) dc_request_close($reqId, 'DONE');
        return $e;
    };
    switch ($act) {
        case 'extend': $err = $contractAct('EXTEND'); $ok = 'Extended.'; break;
        case 'end':    $err = $contractAct('END_EARLY'); $ok = 'Ended early — the engineer is free from the next day.'; break;
        case 'suspend':$err = $contractAct('SUSPEND'); $ok = !empty($P['hold']) && (string)$P['hold'] !== '0' ? 'On hold — the engineer is free; the remaining days wait for the new date (Change dates → Resume).' : 'Suspended — the engineer is free on those days.'; break;
        case 'resume': $err = $contractAct('RESUME'); $ok = 'New dates set — every day that waited is back on the plan.'; break;
        case 'change_eng':
            if (!$X) { $err = 'The engineer is changed by ' . dc_office_name(dc_exec_office($job, $call)) . ', which does the work.'; break; }
            $err = dc_change_engineer($job, (string)($P['from'] ?? ''), (string)($P['to'] ?? ''), (int)($P['inspector_id'] ?? 0), (string)($P['why'] ?? ''), trim((string)($P['note'] ?? '')), trim((string)($P['late_reason'] ?? '')));
            $ok = 'Engineer changed for those days; the credit and the client value are unchanged.'; break;
        case 'add_eng':
            //  Contracting office → an instruction to the executing office (or, on a same-office
            //  deputation, straight to the person). Executing office → a request to the contracting office.
            $params = dc_params_from_post('ADD_ENG', $P, dc_exec_office($job, $call) ?: null);
            if (!$params['dates']) { $err = 'Give the date(s) for the extra engineer.'; break; }
            if (empty($params['charged']) && trim((string)($P['nocharge_reason'] ?? '')) === '' && $C) { $err = 'Say why the client is not charged for the extra engineer.'; break; }
            if ($C && $X && !$cross) {
                [$code, $err] = dc_add_engineer($job, $params['dates'], (int)($P['inspector_id'] ?? 0), !empty($params['charged']), $reason . (empty($params['charged']) ? ' · not charged: ' . trim((string)$P['nocharge_reason']) : ''), 0, $params['shift'] ?? '');
                $ok = 'Extra engineer added (' . $code . ').'; break;
            }
            //  The executing office asks; whether the client is charged is the contracting office's say.
            //  Owner, 7 Dec 2026: the executing office names the person when it asks — checked now.
            if (!$C) {
                $params['ask'] = 1; $params['charged'] = 1; $params['nocharge_reason'] = '';
                $params['inspector_id'] = (int)($P['inspector_id'] ?? 0);
                if (($e0 = dc_extra_check($job, $params['dates'], $params['inspector_id'], $params['shift'] ?? '')) !== '') { $err = $e0; break; }
            }
            $err = dc_request($job, 'ADD_ENG', $params, $reason) ?: '__requested'; break;
        case 'fulfil_add':
            //  The executing office carries out the contracting office's instruction.
            $req = ops_one("SELECT * FROM dep_changes WHERE id=? AND job_id=? AND status='PENDING' AND is_request=1 AND kind='ADD_ENG'", [(int)($P['request_id'] ?? 0), (int)$job['id']]);
            if (!$req || (int)$req['to_office_id'] !== dc_exec_office($job, $call) || !$X) { $err = 'That instruction is not waiting for you.'; break; }
            $rp = json_decode((string)$req['params'], true) ?: [];
            [$code, $err] = dc_add_engineer($job, (array)($rp['dates'] ?? []), (int)($P['inspector_id'] ?? 0), !empty($rp['charged']), (string)$req['reason'] . (empty($rp['charged']) ? ' · not charged: ' . ($rp['nocharge_reason'] ?? '') : ''), (int)$req['id'], $rp['shift'] ?? '');
            if ($err === '') { dc_request_close((int)$req['id'], 'DONE'); $ok = 'Extra engineer added (' . $code . ') as ' . dc_office_name((int)$req['from_office_id']) . ' instructed.'; }
            break;
        case 'agree_add':
            //  The contracting office agrees to the executing office's request: it becomes an instruction.
            $req = ops_one("SELECT * FROM dep_changes WHERE id=? AND job_id=? AND status='PENDING' AND is_request=1 AND kind='ADD_ENG'", [(int)($P['request_id'] ?? 0), (int)$job['id']]);
            if (!$req || (int)$req['to_office_id'] !== dc_hold_office($job, $call) || !$C) { $err = 'That request is not waiting for you.'; break; }
            $rp = json_decode((string)$req['params'], true) ?: [];
            $rp['charged'] = !empty($P['charged']) ? 1 : 0; $rp['nocharge_reason'] = trim((string)($P['nocharge_reason'] ?? '')); unset($rp['ask']);
            if (!$rp['charged'] && $rp['nocharge_reason'] === '') { $err = 'Say why the client is not charged for the extra engineer.'; break; }
            dc_request_close((int)$req['id'], 'DONE', 'Agreed');
            //  Owner, 7 Dec 2026: the executing office named the person — Agree adds them at once and
            //  they get the call details by e-mail. If that person is no longer free, the agreement
            //  stands and the executing office is asked to pick another person (nothing else to approve).
            $who = (int)($rp['inspector_id'] ?? 0);
            if ($who > 0) {
                [$code, $e1] = dc_add_engineer($job, (array)($rp['dates'] ?? []), $who, !empty($rp['charged']), (string)$req['reason'] . (empty($rp['charged']) ? ' · not charged: ' . $rp['nocharge_reason'] : ''), (int)$req['id'], $rp['shift'] ?? '', true);
                if ($e1 === '') { $ok = 'Agreed — ' . (string)ops_val("SELECT name FROM inspectors WHERE id=?", [$who]) . ' is added (' . $code . ') and has been sent the ' . Tl('call') . ' details.'; break; }
                unset($rp['inspector_id']);
                dc_record($job, 'ADD_ENG', dc_request_words('ADD_ENG', $rp), (string)$req['reason'] . ' — agreed; ' . $e1 . ' Pick another person.', $rp, 'PENDING', 1, dc_hold_office($job, $call), dc_exec_office($job, $call));
                $ok = 'Agreed. ' . $e1 . ' ' . dc_office_name(dc_exec_office($job, $call)) . ' is asked to pick another person.'; break;
            }
            dc_record($job, 'ADD_ENG', dc_request_words('ADD_ENG', $rp), (string)$req['reason'], $rp, 'PENDING', 1, dc_hold_office($job, $call), dc_exec_office($job, $call));
            $ok = 'Agreed — ' . dc_office_name(dc_exec_office($job, $call)) . ' is asked to add the engineer.'; break;
        case 'decline':
            $req = ops_one("SELECT * FROM dep_changes WHERE id=? AND job_id=? AND status='PENDING' AND is_request=1", [(int)($P['request_id'] ?? 0), (int)$job['id']]);
            if (!$req || !dc_request_can_answer($req, $job, $call)) { $err = 'That request is not waiting for you.'; break; }
            if (trim((string)($P['decline_reason'] ?? '')) === '') { $err = 'Say why it is declined — the other office reads it.'; break; }
            dc_request_close((int)$req['id'], 'DECLINED', trim((string)$P['decline_reason'])); $ok = 'Declined; ' . dc_office_name((int)$req['from_office_id']) . ' sees why.'; break;
        case 'withdraw':
            $req = ops_one("SELECT * FROM dep_changes WHERE id=? AND job_id=? AND status='PENDING' AND is_request=1", [(int)($P['request_id'] ?? 0), (int)$job['id']]);
            if (!$req || !dc_request_can_withdraw($req, $job, $call)) { $err = 'Only the office that asked can withdraw it.'; break; }
            dc_request_close((int)$req['id'], 'WITHDRAWN', trim((string)($P['decline_reason'] ?? ''))); $ok = 'Withdrawn.'; break;
        default: $err = 'Unknown change.';
    }
    if ($err === '__requested') flash('Sent to ' . dc_office_name($act === 'add_eng' && $C ? dc_exec_office($job, $call) : dc_hold_office($job, $call)) . ' — it shows on their Home until they answer.');
    elseif ($err !== '') flash($err, 'error');
    else flash($ok);
    redirect(dc_back($job));
    return true;
}
//  The Suspend form: "hold" = on hold, new date awaited (no resume date); otherwise the days
//  from "from" to "to" (the last day not possible) and whether they are done later or dropped.
function dc_suspend_post(array $P) {
    $from = substr((string)($P['from'] ?? ''), 0, 10);
    $hold = !empty($P['hold']) && (string)$P['hold'] !== '0';
    $to = substr((string)($P['to'] ?? ''), 0, 10); if ($to === '' || $to < $from) $to = $from;
    $resume = $hold ? '' : (substr((string)($P['resume'] ?? ''), 0, 10) ?: ($from !== '' ? date('Y-m-d', strtotime($to . ' +1 day')) : ''));
    return ['from' => $from, 'resume' => $resume, 'to' => $hold ? '' : $to, 'hold' => $hold ? '1' : '0', 'later' => (!$hold && (string)($P['later'] ?? '1') !== '0') ? '1' : '0'];
}
function dc_params_from_post($kind, array $P, $office = null) {
    switch ($kind) {
        case 'EXTEND':    return ['mode' => ($P['mode'] ?? 'DAYS') === 'DATE' ? 'DATE' : 'DAYS', 'n' => (int)($P['n'] ?? 0), 'to' => substr((string)($P['to'] ?? ''), 0, 10)];
        case 'END_EARLY': return ['date' => substr((string)($P['date'] ?? ''), 0, 10), 'kind' => (string)($P['kind'] ?? '')];
        case 'SUSPEND':   return dc_suspend_post($P);
        case 'RESUME':    return ['date' => substr((string)($P['date'] ?? ''), 0, 10)];
        case 'ADD_ENG':
            $d = preg_split('/[\s,]+/', trim((string)($P['dates'] ?? ''))) ?: [];
            if (!empty($P['date_from'])) {                                       // a from–to range of working days
                $to = (string)(($P['date_to'] ?? '') ?: $P['date_from']);
                for ($t = strtotime((string)$P['date_from']); $t !== false && $t <= strtotime($to) && count($d) < 400; $t += 86400) {
                    $x = date('Y-m-d', $t);
                    if ($x === (string)$P['date_from'] || !function_exists('is_working_day') || is_working_day($x, $office)) $d[] = $x;   // Sundays / holidays inside the range stepped over
                }
            }
            $d = array_values(array_unique(array_filter($d, fn($x) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $x)))); sort($d);
            return ['dates' => $d, 'charged' => !empty($P['charged']) ? 1 : 0, 'nocharge_reason' => trim((string)($P['nocharge_reason'] ?? '')),
                    'shift' => function_exists('sp_shift') ? sp_shift(['shift' => $P['shift'] ?? '']) : ''];
    }
    return [];
}

// ---- What the card shows ------------------------------------------------------------------------
//  The engineers the executing office may put on: its own deputable people (another office's
//  only with the right the admin gives — the same rule as allocation).
function dc_engineer_choices($job, $call) {
    $exe = dc_exec_office($job, $call);
    $see = function_exists('can_see_other_office_engineers') && can_see_other_office_engineers();
    $out = [];
    foreach ((function_exists('inspectors_list') ? inspectors_list() : []) as $i) {
        if (function_exists('team_role_deputable') && !team_role_deputable($i['team_role'] ?? 'FIELD')) continue;
        $h = (int)($i['home_office_id'] ?? 0);
        if ($exe && $h > 0 && $h !== $exe && !$see) continue;
        $out[] = $i;
    }
    return $out;
}
//  The executing office's own choice: may be sent to site (field, or back office who can be deputed) and
//  belongs to the executing office (or to no office). Used when the contracting office agrees to a
//  person the executing office already picked (owner, 7 Dec 2026).
function dc_engineer_allowed_for_exec($inspectorId, $job, $call) {
    $i = ops_one("SELECT * FROM inspectors WHERE id=?", [(int)$inspectorId]); if (!$i) return false;
    if (function_exists('team_role_deputable') && !team_role_deputable($i['team_role'] ?? 'FIELD')) return false;
    if (strtoupper((string)($i['status'] ?? 'ACTIVE')) !== 'ACTIVE') return false;
    $exe = dc_exec_office($job, $call); $h = (int)($i['home_office_id'] ?? 0);
    return !$exe || $h === 0 || $h === $exe || dc_engineer_allowed($inspectorId, $job, $call);
}
//  Before the executing office sends its request: is the person it picked free on those days?
//  '' = fine, otherwise the reason (owner, 7 Dec 2026 — told before sending, not after).
function dc_extra_check($job, array $dates, $inspectorId, $shift = '') {
    $inspectorId = (int)$inspectorId; if ($inspectorId <= 0) return 'Pick the extra engineer — your office chooses the person.';
    $call = ops_one("SELECT * FROM calls WHERE id=?", [(int)$job['call_id']]) ?: [];
    if (!dc_engineer_allowed($inspectorId, $job, $call)) return 'That person cannot be sent on this ' . Tl('job') . ' (another office\'s engineer, or never sent to site).';
    if ($inspectorId === (int)$job['inspector_id']) return 'That engineer is already on this ' . Tl('job') . ' — pick another person.';
    $busy = dc_busy_on($inspectorId, $dates, 0, (float)($job['day_hours'] ?? 0), function_exists('sp_shift') ? sp_shift(['shift' => $shift ?: ($job['shift'] ?? '')]) : '');
    if ($busy) return (string)ops_val("SELECT name FROM inspectors WHERE id=?", [$inspectorId]) . ' is not free on ' . implode(', ', array_map('dc_fd', array_keys($busy))) . ' — ' . reset($busy) . '.';
    return '';
}
function dc_engineer_allowed($inspectorId, $job, $call) {
    foreach (dc_engineer_choices($job, $call) as $i) if ((int)$i['id'] === (int)$inspectorId) return true;
    return false;
}
//  One cell per calendar day from the first planned day to the last: who works it, or why not.
function dc_timeline($job) {
    $dates = array_values(array_filter(explode(',', (string)$job['inspection_dates'])));
    $plan = sched_resolve(array_merge($job, ['_nochange' => 1]), $job['executing_office_id'] ?? null)['dates'];
    if (!$dates && !$plan) return ['cells' => [], 'people' => []];
    $all = array_values(array_unique(array_merge($dates, $plan))); sort($all);
    $first = $all[0]; $last = end($all);
    $sus = dc_suspended_days((int)$job['id'], (int)($job['billing_charge_suspension'] ?? 0));
    $stop = trim((string)($job['billing_stop_on'] ?? ''));
    $planEnd = $plan ? end($plan) : $last;
    $who = []; foreach (job_visits((int)$job['id']) as $v) $who[substr((string)$v['visit_date'], 0, 10)] = [(int)$v['inspector_id'], (string)$v['inspector_name'], (string)$v['status']];
    $in = array_flip($dates); $people = []; $cells = [];
    $span = (int)round((strtotime($last) - strtotime($first)) / 86400) + 1;
    for ($k = 0; $k < min($span, 400); $k++) {
        $d = date('Y-m-d', strtotime($first . " +$k days"));
        $c = ['d' => $d, 'state' => 'off', 'who' => '', 'pid' => 0];
        if (isset($in[$d])) {
            [$pid, $name] = $who[$d] ?? [(int)$job['inspector_id'], ''];
            if (!isset($people[$pid])) $people[$pid] = ['name' => $name ?: (string)ops_val("SELECT name FROM inspectors WHERE id=?", [$pid]), 'n' => 0, 'idx' => count($people)];
            $people[$pid]['n']++;
            $c = ['d' => $d, 'state' => $d > $planEnd ? 'ext' : 'work', 'who' => $people[$pid]['name'], 'pid' => $pid, 'idx' => $people[$pid]['idx'], 'done' => (($who[$d][2] ?? '') === 'DONE')];
            //  Owner, 4 Dec 2026: a Sunday or holiday worked (the run pulled it in) is marked.
            if (function_exists('sp_day_kinds')) { $kk = sp_day_kinds($d, '', $job['executing_office_id'] ?? null); $c['hol'] = (bool)$kk; }
        } elseif (isset($sus[$d]) && in_array($d, $plan, true)) $c['state'] = 'sus';
        elseif ($stop !== '' && $d > $stop && in_array($d, $plan, true)) $c['state'] = 'cut';
        $cells[] = $c;
    }
    return ['cells' => $cells, 'people' => $people, 'first' => $first, 'last' => $last, 'plan_end' => $planEnd];
}
//  Where the deputation stands, in words.
function dc_state_words($job) {
    if (!empty($job['closed_flag'])) return ['Closed', 'p-mut'];
    if (trim((string)($job['billing_stop_on'] ?? '')) !== '') return ['Ended early · last day ' . dc_fd($job['billing_stop_on']), 'p-warn'];
    if (($s = dc_suspension_open((int)$job['id'])) !== '') { $n = dc_redate_count($job); return ['On hold since ' . dc_fd($s) . ' · ' . $n . ' day' . ($n === 1 ? '' : 's') . ' to re-date', 'p-bad']; }
    $d = array_values(array_filter(explode(',', (string)$job['inspection_dates'])));
    $t = date('Y-m-d');
    if ($d && $t < $d[0]) return ['Starts ' . dc_fd($d[0]), 'p-info'];
    if ($d && $t > end($d)) return ['Days over · ' . dc_fd(end($d)), 'p-mut'];
    return ['Running', 'p-ok'];
}
//  Where to answer a request: the deputation page for the office that can open it, else
//  the call page's card for that deputation.
function dc_request_link($r) {
    $job = ops_one("SELECT id, call_id, executing_office_id, sbu FROM jobs WHERE id=?", [(int)$r['job_id']]); if (!$job) return '/';
    return scope_allows($job['executing_office_id'] ?? null, $job['sbu'] ?? null) ? '/job?id=' . (int)$job['id'] . '#plan' : '/call?id=' . (int)$job['call_id'] . '#plan-' . (int)$job['id'];
}
