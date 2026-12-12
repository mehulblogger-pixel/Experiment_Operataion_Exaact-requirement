<?php
// Phase 2 §32 — inter-office settlement, as a READ-ONLY aggregation of what the profit engine already
// computes per job. On a cross-office job the executing office earns the credit (job_money()'s
// `expected_credit`) and the contracting office owes it; each job already carries a `credit_received`
// flag saying whether that has been settled. What was missing was the roll-up: "office A owes office B
// this much across N jobs, of which this much is still unsettled." This assembles that matrix from the
// SAME fields and the SAME cross/credit rule job_money() uses, so no new number is invented and no row
// is changed.

// The settlement matrix, scoped to what the viewer may see. Returns one row per
// (contracting office -> executing office) pair with the owed / settled / outstanding totals and job
// counts. Only cross-office CLOSED jobs with a credit contribute.
function settlement_matrix() {
    $all = function ($sql, $a = []) { try { return ops_all($sql, $a) ?: []; } catch (Throwable $e) { return []; } };
    [$jw, $ja] = function_exists('scope_clause') ? scope_clause('j.executing_office_id', 'j.sbu') : ['1=1', []];
    // Every closed job with the fields the cross/credit rule needs. Contracting office
    // falls back to the call, exactly as job_money() resolves it.
    $rows = $all(
        "SELECT j.id, j.executing_office_id,
                COALESCE(j.contracting_office_id,
                         (SELECT COALESCE(c.contracting_office_id, c.ibo_office_id) FROM calls c WHERE c.id=j.call_id)) contracting_office_id,
                COALESCE(j.expected_credit,0) expected_credit, COALESCE(j.credit_received,0) credit_received
           FROM jobs j
          WHERE $jw AND COALESCE(j.closed_flag,0)=1", $ja);

    $names = [];
    foreach ($all("SELECT id, name FROM offices") as $o) $names[(int)$o['id']] = (string)$o['name'];

    $pairs = [];
    foreach ($rows as $r) {
        $exe = (int)$r['executing_office_id']; $hold = (int)$r['contracting_office_id'];
        // Same cross rule as job_money(): only across two distinct offices.
        if (!$exe || !$hold || $exe === $hold) continue;
        $credit = (float)$r['expected_credit'];
        if ($credit <= 0) continue;                        // no money moving
        $key = $hold . '>' . $exe;
        if (!isset($pairs[$key])) $pairs[$key] = [
            'from_office_id' => $hold, 'to_office_id' => $exe,
            'from_office' => $names[$hold] ?? ('Office #' . $hold),
            'to_office'   => $names[$exe]  ?? ('Office #' . $exe),
            'owed' => 0.0, 'settled' => 0.0, 'outstanding' => 0.0, 'jobs' => 0, 'jobs_open' => 0];
        $pairs[$key]['owed'] += $credit;
        $pairs[$key]['jobs']++;
        if (!empty($r['credit_received'])) { $pairs[$key]['settled'] += $credit; }
        else { $pairs[$key]['outstanding'] += $credit; $pairs[$key]['jobs_open']++; }
    }
    foreach ($pairs as &$p) { $p['owed'] = round($p['owed'], 2); $p['settled'] = round($p['settled'], 2); $p['outstanding'] = round($p['outstanding'], 2); }
    unset($p);
    // Most outstanding first.
    usort($pairs, fn($a, $b) => $b['outstanding'] <=> $a['outstanding']);
    return array_values($pairs);
}

// Total inter-office credit still unsettled within the viewer's scope (a one-figure health signal).
function settlement_outstanding_total() {
    $t = 0.0; foreach (settlement_matrix() as $p) $t += (float)$p['outstanding']; return round($t, 2);
}

// The credit table on the invoicing / finance screen and on /inter-office-credit — CR-03
// (owner, 3 Dec 2026): Running apart from Completed (Received / Pending), every amount opens
// the calls behind it. Someone whose scope is the whole company sees each office pair; an
// office-scoped person sees "Credit you will receive" and "Credit you must give".
function settlement_render($title = 'Inter-office settlement') {
    if (!function_exists('settlement_ledger')) return;
    $pairs = settlement_ledger();
    $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
    echo '<div class="panel" id="iocredit"><h3 class="tab-sub" style="margin-top:0">' . $e($title) . '</h3>'
       . '<p class="muted" style="margin:0 0 8px;font-size:12.5px">The office that holds the contract gives the credit to the office that does the work. '
       . '<b>Running</b> = deputations still in progress · <b>Completed</b> = finished ones, split into <b>Booked</b> (the invoice is issued — the credit booked by itself on the invoice date) and <b>Not booked yet</b> (not invoiced yet, or the credit is still being agreed). Tap an amount for its ' . $e(Tlp('call')) . '.</p>';
    if (!$pairs) { echo '<p class="muted" style="margin:0">No inter-office credit yet.</p></div>'; return; }
    $offs = function_exists('scope_offices') ? scope_offices() : 'ALL';
    if ($offs === 'ALL') { echo settlement_ledger_table($pairs, 'all'); echo '</div>'; return; }
    $mine = array_map('intval', (array)$offs);
    $rec = array_values(array_filter($pairs, fn($p) => in_array((int)$p['to'], $mine, true)));
    $giv = array_values(array_filter($pairs, fn($p) => in_array((int)$p['from'], $mine, true)));
    echo '<h4 style="margin:10px 0 6px">Credit you will receive</h4>' . ($rec ? settlement_ledger_table($rec, 'receive') : '<p class="muted">Nothing to receive.</p>');
    echo '<h4 style="margin:14px 0 6px">Credit you must give</h4>' . ($giv ? settlement_ledger_table($giv, 'give') : '<p class="muted">Nothing to give.</p>');
    echo '</div>';
}

// ============================================================================
//  CR-03 (owner, 3 Dec 2026) — inter-office credit: agreed between the two
//  offices, then locked; and one table of what each office will receive and
//  must give. Owner's answers: 1 A — the agreed RATE is locked, the total
//  follows the real days; reopen = Master Admin only, with a reason; Finance
//  keeps ticking "Credit received" on the deputation; Running is counted apart
//  from Completed (Received / Pending); the office whose turn it is sees the
//  call in "Your pending tasks". No new permission: acting needs the credit
//  right a coordinator already has (data.credit) or coordinator level, and the
//  branch scope of the office whose turn it is.
//
//  Status (calls.credit_status): PROPOSED → (COUNTERED ⇄ COUNTERED)* → AGREED,
//  and AGREED → PROPOSED only by a Master Admin reopen. '' on an older call
//  reads as PROPOSED. calls.credit_offer is the figure on the table — per
//  man-day / per man-month for those bases, the total for a lump sum.
// ============================================================================
function credit_agree_migrate() {
    static $done = false; if ($done || !function_exists('ensure_column')) return; $done = true;
    ensure_column('calls', 'credit_offer', 'DECIMAL(14,2) DEFAULT 0');           // the figure now on the table
    ensure_column('calls', 'credit_turn_office_id', 'INT NULL');                  // whose answer is awaited
    ensure_column('calls', 'credit_agreed_at', "VARCHAR(30) DEFAULT ''");
    ensure_column('calls', 'credit_agreed_by', "VARCHAR(150) DEFAULT ''");
}
function credit_hold_office($row) { return (int)(($row['contracting_office_id'] ?? 0) ?: ($row['ibo_office_id'] ?? 0)); }
function credit_is_cross($call) { $e = (int)($call['executing_office_id'] ?? 0); $h = credit_hold_office($call); return $e > 0 && $h > 0 && $e !== $h; }
function credit_is_agreed($call) { return credit_is_cross($call) && strtoupper((string)($call['credit_status'] ?? '')) === 'AGREED'; }
function credit_per_unit($call) { $t = strtoupper(trim((string)($call['credit_type'] ?? ''))); return $t === '' || $t === 'MANDAY' || $t === 'MANMONTH'; }
function credit_unit_word($call) { $t = strtoupper(trim((string)($call['credit_type'] ?? ''))); return $t === 'MANMONTH' ? 'per man-month' : ($t === '' || $t === 'MANDAY' ? 'per man-day' : 'in total'); }
//  The figure on the table: the last offer, else the call's own proposal.
function credit_offer_amount($call) {
    if ((float)($call['credit_offer'] ?? 0) > 0) return (float)$call['credit_offer'];
    return credit_per_unit($call) && (float)($call['credit_rate'] ?? 0) > 0 ? (float)$call['credit_rate'] : (float)($call['expected_credit'] ?? 0);
}
//  Whose answer is awaited (0 when agreed / not cross / nothing proposed yet).
function credit_turn_office($call) {
    if (!credit_is_cross($call) || credit_is_agreed($call) || credit_offer_amount($call) <= 0) return 0;
    return (int)(($call['credit_turn_office_id'] ?? 0) ?: $call['executing_office_id']);
}
function credit_office_name($id) { return $id ? (string)(ops_val("SELECT name FROM offices WHERE id=?", [(int)$id]) ?: 'Office #' . (int)$id) : ''; }
//  May the signed-in person answer now? The credit right (or coordinator level) AND the
//  branch scope of the office whose turn it is.
function credit_can_act($call) {
    $turn = credit_turn_office($call);
    if (!$turn) return false;
    if (!(can('data.credit') || is_coordinator_level() || is_master())) return false;
    return scope_allows($turn, $call['sbu'] ?? null);
}
//  The units the credit rate is multiplied by — the same rule as the call save (CR-02).
function credit_call_units($call) {
    if (!function_exists('sched_resolve')) return 1.0;
    $sr = sched_resolve($call, ($call['executing_office_id'] ?? null) ?: null, null, (int)($call['client_id'] ?? 0) ?: null);
    $qty = (float)($call['billable_qty'] ?? 0);
    return credit_units($call['credit_type'] ?? '', (string)($call['billable_basis'] ?? ''), $sr, $qty, $call, (int)($call['client_id'] ?? 0) ?: null);
}
//  A deputation's units for the credit: per man-day → its man-days; per man-month → its man-months.
function credit_job_units($job, $call) {
    $row = $job + ['client_id' => $call['client_id'] ?? null];
    $sr = function_exists('sched_resolve') ? sched_resolve($row, ($job['executing_office_id'] ?? null) ?: ($call['executing_office_id'] ?? null), null, (int)($call['client_id'] ?? 0) ?: null) : ['dates' => []];
    $md = (float)($job['mandays'] ?? 0);
    $days = $md > 0 ? $md : max(1, count($sr['dates'] ?? [])) * (function_exists('job_day_factor') ? job_day_factor($job) : 1);
    //  Owner, 4 Dec 2026: per man-day, each night / Sunday / holiday at the credit's multiplier.
    if ($md <= 0 && !empty($sr['dates']) && function_exists('sp_weighted_days') && !empty($job['id']))
        $days = sp_weighted_days($sr['dates'], sp_shift($job), ($job['executing_office_id'] ?? null) ?: ($call['executing_office_id'] ?? null),
                                 sp_job_mults($job, 'credit', $call), function_exists('job_day_factor') ? job_day_factor($job) : 1);
    if (strtoupper((string)($call['credit_type'] ?? '')) === 'MANMONTH') {
        //  OA-05 (owner, 12 Dec 2026): a finished month counts the days the engineer was on site.
        if (($att = credit_attendance_months($job, $call)) !== null) return $att['units'];
        return $md > 0 ? round($md / max(1, (int)manmonth_rule($row, (int)($call['client_id'] ?? 0) ?: null)['min_days']), 4) : sched_manmonth_units($sr, $row, (int)($call['client_id'] ?? 0) ?: null);
    }
    return $days;
}

// ---- OA-05: a man-month credit follows the engineer's attendance --------------------------------
//  Owner, 12 Dec 2026 ("Yes, build OA-05 as explained"; answers 2 A, 3 A, 4):
//    · each client keeps its own man-month rule (manmonth_rule: the deputation, else the client,
//      else Settings) — MIN_DAYS: attended ÷ the minimum days (e.g. 26); CALENDAR: attended ÷ that
//      month's working days. Never more than one man-month for a month.
//    · a day counts when the engineer punched "arrived" on that deputation's site (an accepted
//      missed punch is a punch too); a Sunday or holiday worked counts; a day of leave does not.
//      A replacement engineer is his own deputation, so his days count there.
//    · only the credit follows attendance — the client's bill stays on the plan (3 A).
//    · a credit already booked is never rewritten: the difference is shown, and a Master Admin
//      adjusts it with a reason (4).
//  A month counts attendance once it is over (or the deputation is closed) and only from the month
//  set in Settings; every other month stays on its plan. Switched off, nothing changes anywhere.
//  REUSE GATE: no new table or column — the punches (site_visits), the man-month rule, the credit
//  rate and the booking (lib/ioc.php) all exist; two company settings switch it on and say from when.
function credit_att_on() { return function_exists('setting_get') && (string)setting_get('ioc_mm_attendance', '0') === '1'; }
function credit_att_from() { $f = function_exists('setting_get') ? (string)setting_get('ioc_mm_attendance_from', '') : ''; return preg_match('/^\d{4}-\d{2}$/', $f) ? $f : ''; }
//  The days an engineer arrived on this deputation's site, between two dates (each day once).
function credit_attended_dates($jobId, $from, $to) {
    if (!(int)$jobId) return [];
    try {
        $rows = ops_all("SELECT DISTINCT SUBSTR(at,1,10) d FROM site_visits WHERE job_id=? AND COALESCE(kind,'ENTRY')='ENTRY' AND SUBSTR(at,1,10) BETWEEN ? AND ? ORDER BY d",
                        [(int)$jobId, substr((string)$from, 0, 10), substr((string)$to, 0, 10)]) ?: [];
    } catch (Throwable $e) { return []; }
    return array_values(array_filter(array_map(fn($r) => (string)$r['d'], $rows)));
}
//  Month by month: planned units, and for a finished month the attended days and the units they
//  give. null when it does not apply (switched off, or not a man-month credit).
function credit_attendance_months($job, $call, $today = null) {
    if (!credit_att_on() || empty($job['id']) || !function_exists('sched_resolve')) return null;
    $ct = strtoupper(trim((string)(($job['credit_type'] ?? '') ?: ($call['credit_type'] ?? ''))));
    if ($ct !== 'MANMONTH') return null;
    $today = substr((string)($today ?: date('Y-m-d')), 0, 10);
    $client = (int)($call['client_id'] ?? 0) ?: null;
    $row = $job + ['client_id' => $client];
    $office = ($job['executing_office_id'] ?? null) ?: ($call['executing_office_id'] ?? null);
    $sr = sched_resolve($row, $office, null, $client);
    $rule = manmonth_rule($row, $client);
    $min = max(1, (int)$rule['min_days']);
    $plan = [];                                                    // month => planned units
    if (($sr['type'] ?? '') === 'MONTHLY' && !empty($sr['manmonths'])) {
        foreach ($sr['manmonths'] as $m) $plan[$m['month']] = (float)$m['units'];
    } else {
        foreach ((array)($sr['dates'] ?? []) as $d) { $ym = substr((string)$d, 0, 7); $plan[$ym] = ($plan[$ym] ?? 0) + 1 / $min; }
    }
    if (!$plan) return null;
    ksort($plan);
    $from = credit_att_from(); $closed = !empty($job['closed_flag']);
    $months = []; $total = 0.0;
    foreach ($plan as $ym => $pu) {
        $mFrom = $ym . '-01'; $mTo = date('Y-m-t', strtotime($mFrom));
        $counted = ($from === '' || $ym >= $from) && ($mTo < $today || $closed);
        $r = ['month' => $ym, 'label' => date('M Y', strtotime($mFrom)), 'planned' => $pu, 'counted' => $counted,
              'attended' => null, 'of' => null, 'units' => $pu, 'basis' => $rule['basis']];
        if ($counted) {
            $att = count(credit_attended_dates((int)$job['id'], $mFrom, $mTo));
            if ($rule['basis'] === 'MIN_DAYS') $of = $min;
            else { $of = 0; for ($t = strtotime($mFrom); $t <= strtotime($mTo); $t += 86400) if (is_working_day(date('Y-m-d', $t), $office, sched_forced($row))) $of++; $of = max(1, $of); }
            //  Not rounded: 22 ÷ 26 × ₹80,000 must give ₹67,692.31, not the ₹67,696 a rounded 0.8462 gives.
            $r['attended'] = $att; $r['of'] = $of; $r['units'] = min(1.0, $att / $of);
        }
        $total += $r['units']; $months[] = $r;
    }
    return ['units' => $total, 'months' => $months, 'basis' => $rule['basis'], 'min_days' => $min];
}
//  The plain line for a month: "Mar 2026: 22 of 27 days attended" / "Apr 2026: planned".
function credit_attendance_line(array $m) {
    return $m['counted'] ? $m['label'] . ': ' . (int)$m['attended'] . ' of ' . (int)$m['of'] . ' days attended' . ($m['units'] < $m['planned'] - 0.00005 ? ' (' . rtrim(rtrim(number_format($m['units'], 2), '0'), '.') . ' of a man-month)' : '')
                         : $m['label'] . ': as planned (month not over yet)';
}
//  Bring one deputation's stored credit in line with its attendance. Never touches a credit that
//  is booked in full, typed over with a reason, or on a deputation one office does alone.
//  Returns the new credit, or null when nothing changed.
function credit_attendance_refresh($jobId) {
    if (!credit_att_on()) return null;
    $job = ops_one("SELECT * FROM jobs WHERE id=?", [(int)$jobId]); if (!$job) return null;
    if (!empty($job['credit_received']) || trim((string)($job['credit_override_reason'] ?? '')) !== '' || (float)($job['credit_rate'] ?? 0) <= 0) return null;
    $call = ops_one("SELECT * FROM calls WHERE id=?", [(int)$job['call_id']]) ?: [];
    $exe = (int)(($job['executing_office_id'] ?? 0) ?: ($call['executing_office_id'] ?? 0));
    $hold = (int)(($job['contracting_office_id'] ?? 0) ?: credit_hold_office($call));
    if (!$exe || !$hold || $exe === $hold) return null;
    $att = credit_attendance_months($job, $call); if ($att === null) return null;
    $new = round((float)$job['credit_rate'] * $att['units'], 2);
    if (abs($new - (float)$job['expected_credit']) < 0.005) return null;
    db()->prepare("UPDATE jobs SET expected_credit=? WHERE id=?")->execute([$new, (int)$jobId]);
    $why = implode(' · ', array_map('credit_attendance_line', array_filter($att['months'], fn($m) => $m['counted'])));
    if (function_exists('idems_log')) { try { idems_log('job', (int)$jobId, 'CREDIT_ATTENDANCE', ['field' => 'inter-office credit',
        'old' => (string)$job['expected_credit'], 'new' => (string)$new, 'reason' => 'Man-month credit follows attendance — ' . mb_substr($why, 0, 340)]); } catch (Throwable $e) {} }
    return $new;
}
//  Nightly (cron.php): every running cross-office man-month credit, so the figures follow the
//  month that just ended without anybody pressing anything.
function credit_attendance_refresh_all() {
    if (!credit_att_on()) return 0;
    $n = 0;
    foreach (ops_all("SELECT j.id FROM jobs j JOIN calls c ON c.id=j.call_id
                      WHERE COALESCE(j.credit_received,0)=0 AND COALESCE(j.credit_rate,0)>0 AND COALESCE(j.stage,'')<>'CANCELLED'
                        AND UPPER(COALESCE(NULLIF(j.credit_type,''), c.credit_type, ''))='MANMONTH'") ?: [] as $r)
        if (credit_attendance_refresh((int)$r['id']) !== null) $n++;
    return $n;
}
function credit_log($callId, $action, $old, $new, $reason = '') {
    if (!function_exists('idems_log')) return;
    try { idems_log('call', (int)$callId, $action, ['field' => 'credit', 'old' => $old, 'new' => $new, 'reason' => $reason]); } catch (Throwable $e) {}
}
//  Apply the agreed credit: the rate is locked on the call and on every deputation not
//  yet settled; each total = the rate × its own real days (owner, answer 1 A).
function credit_apply_agreed($callId) {
    $pdo = db();
    $call = ops_one("SELECT * FROM calls WHERE id=?", [(int)$callId]); if (!$call) return;
    if (credit_per_unit($call)) {
        $rate = (float)$call['credit_rate'];
        $pdo->prepare("UPDATE calls SET expected_credit=?, credit_override_reason='' WHERE id=?")->execute([round($rate * credit_call_units($call), 2), $call['id']]);
        foreach (ops_all("SELECT * FROM jobs WHERE call_id=? AND COALESCE(credit_received,0)=0", [$call['id']]) as $j) {
            $exe = (int)($j['executing_office_id'] ?: $call['executing_office_id']);
            $jh = (int)(($j['contracting_office_id'] ?? 0) ?: credit_hold_office($call));
            if (!$exe || $exe === $jh) continue;                               // a same-office deputation has no credit
            $pdo->prepare("UPDATE jobs SET credit_rate=?, credit_type=?, expected_credit=?, credit_override_reason='' WHERE id=?")
                ->execute([$rate, (string)$call['credit_type'], round($rate * credit_job_units($j, $call), 2), $j['id']]);
        }
    }
}
//  One answer: AGREE the figure on the table, or COUNTER with another. Returns '' or why not.
function credit_act($callId, $action, $amount = 0.0) {
    credit_agree_migrate();
    $call = ops_one("SELECT * FROM calls WHERE id=?", [(int)$callId]);
    if (!$call || !credit_is_cross($call)) return 'This ' . Tl('call') . ' has no inter-office credit.';
    if (credit_is_agreed($call)) return 'The credit is already agreed and locked.';
    if (!credit_can_act($call)) return 'It is ' . credit_office_name(credit_turn_office($call)) . '\'s turn to answer.';
    $turn = credit_turn_office($call); $exe = (int)$call['executing_office_id']; $hold = credit_hold_office($call);
    $other = $turn === $exe ? $hold : $exe;
    $offer = credit_offer_amount($call); $who = user_name(current_user());
    $pdo = db();
    if ($action === 'AGREE') {
        $set = credit_per_unit($call) ? ['credit_rate' => $offer] : ['expected_credit' => $offer];
        $pdo->prepare("UPDATE calls SET " . key($set) . "=?, credit_offer=?, credit_status='AGREED', credit_turn_office_id=NULL, credit_agreed_at=?, credit_agreed_by=? WHERE id=?")
            ->execute([current($set), $offer, date('c'), $who . ' (' . credit_office_name($turn) . ')', $call['id']]);
        credit_apply_agreed($call['id']);
        //  XC-05: an invoice that went out while the credit was still being agreed books it now.
        if (function_exists('ioc_book_for_call')) { try { ioc_book_for_call((int)$call['id']); } catch (Throwable $e) {} }
        credit_log($call['id'], 'CREDIT_AGREED', '', nf($offer, 2) . ' ' . credit_unit_word($call), 'Agreed by ' . credit_office_name($turn));
        return '';
    }
    $amount = round((float)$amount, 2);
    if ($amount <= 0) return 'Type the credit you propose instead (more than 0).';
    if (abs($amount - $offer) < 0.005) return 'That is the same figure — press "Agree" instead.';
    $pdo->prepare("UPDATE calls SET credit_offer=?, credit_status='COUNTERED', credit_turn_office_id=?" . ($turn === $exe ? ", credit_required=?" : '') . " WHERE id=?")
        ->execute(array_merge([$amount, $other], $turn === $exe ? [$amount] : [], [$call['id']]));
    credit_log($call['id'], 'CREDIT_COUNTERED', nf($offer, 2), nf($amount, 2) . ' ' . credit_unit_word($call), credit_office_name($turn) . ' countered; waiting for ' . credit_office_name($other));
    return '';
}
//  Master Admin only, with a reason (owner): back to Proposed, the executing office answers first.
function credit_reopen($callId, $reason) {
    credit_agree_migrate();
    $call = ops_one("SELECT * FROM calls WHERE id=?", [(int)$callId]);
    if (!$call || !credit_is_agreed($call)) return 'Only an agreed credit can be reopened.';
    if (!is_master()) return 'Only a Master Admin can reopen an agreed credit.';
    $reason = trim((string)$reason); if ($reason === '') return 'Say why the agreed credit is reopened.';
    db()->prepare("UPDATE calls SET credit_status='PROPOSED', credit_turn_office_id=?, credit_agreed_at='', credit_agreed_by='' WHERE id=?")
        ->execute([(int)$call['executing_office_id'], $call['id']]);
    credit_log($call['id'], 'CREDIT_REOPENED', nf(credit_offer_amount($call), 2), 'PROPOSED', mb_substr($reason, 0, 400));
    return '';
}
//  After a call is saved by the contracting office: a new or changed credit is a (new)
//  proposal, waiting for the executing office. An agreed credit is never touched here.
function credit_after_call_save($callId, $old = null) {
    credit_agree_migrate();
    $call = ops_one("SELECT * FROM calls WHERE id=?", [(int)$callId]); if (!$call) return;
    if (!credit_is_cross($call)) {
        if (($call['credit_status'] ?? '') !== '') db()->prepare("UPDATE calls SET credit_status='', credit_offer=0, credit_turn_office_id=NULL WHERE id=?")->execute([$call['id']]);
        return;
    }
    if (credit_is_agreed($call)) {
        //  The work moved to another executing office: the agreement was between other offices.
        if ($old && (int)($old['executing_office_id'] ?? 0) !== (int)$call['executing_office_id'])
            db()->prepare("UPDATE calls SET credit_status='PROPOSED', credit_agreed_at='', credit_agreed_by='' WHERE id=?")->execute([$call['id']]);
        else { credit_apply_agreed($call['id']); return; }               // total follows the real days
        $call = ops_one("SELECT * FROM calls WHERE id=?", [(int)$callId]);
        $old = null;
    }
    $prop = credit_per_unit($call) && (float)$call['credit_rate'] > 0 ? (float)$call['credit_rate'] : (float)$call['expected_credit'];
    $was = $old ? (credit_per_unit($old) && (float)($old['credit_rate'] ?? 0) > 0 ? (float)$old['credit_rate'] : (float)($old['expected_credit'] ?? 0)) : null;
    $changed = $old === null || abs($prop - (float)$was) >= 0.005 || (string)($old['credit_type'] ?? '') !== (string)$call['credit_type']
            || (int)($old['executing_office_id'] ?? 0) !== (int)$call['executing_office_id'];
    if (!$changed && ($call['credit_status'] ?? '') !== '') return;
    if ($prop <= 0) return;
    db()->prepare("UPDATE calls SET credit_status='PROPOSED', credit_offer=?, credit_turn_office_id=? WHERE id=?")->execute([$prop, (int)$call['executing_office_id'], $call['id']]);
    credit_log($call['id'], 'CREDIT_PROPOSED', $was === null ? '' : nf((float)$was, 2), nf($prop, 2) . ' ' . credit_unit_word($call), credit_office_name(credit_hold_office($call)) . ' proposed; waiting for ' . credit_office_name((int)$call['executing_office_id']));
}
//  The offers so far, oldest first, for the call page.
function credit_history($callId) {
    try { return ops_all("SELECT action, old_value, new_value, reason, username, created_at FROM idems_audit WHERE entity='call' AND entity_id=? AND action IN ('CREDIT_PROPOSED','CREDIT_COUNTERED','CREDIT_AGREED','CREDIT_REOPENED') ORDER BY id", [(int)$callId]) ?: []; }
    catch (Throwable $e) { return []; }
}
//  Calls waiting for MY office's answer (pending tasks, and the top of the credit page).
function credit_waiting_for_me() {
    credit_agree_migrate();
    if (!(can('data.credit') || is_coordinator_level() || is_master())) return [];
    $rows = ops_all("SELECT c.*, bp.display_name, bp.legal_name FROM calls c LEFT JOIN business_partners bp ON bp.id=c.client_id
                      WHERE c.executing_office_id IS NOT NULL AND COALESCE(c.credit_status,'') IN ('PROPOSED','COUNTERED')
                        AND COALESCE(c.status,'') NOT IN ('CANCELLED','CLOSED','DELETED') ORDER BY c.id DESC");
    return array_values(array_filter($rows, 'credit_can_act'));
}

// ---- The credit table: what each office will receive and must give ---------------------------
//  Per deputation (any shape) across two offices with a credit: Running = not yet closed;
//  Completed = closed, split into Booked (credit_received = 1, the mirror of lib/ioc.php: the whole
//  agreed credit is booked against issued invoices) and Not booked yet.
//  A deputation is in exactly one of Running / Completed (owner: "different calculation").
function settlement_ledger_jobs($from = 0, $to = 0) {
    $offs = function_exists('scope_offices') ? scope_offices() : 'ALL';
    $rows = ops_all("SELECT j.id, j.job_code, j.call_id, j.executing_office_id, j.closed_flag, j.credit_received, j.expected_credit, j.credit_rate, j.credit_type,
                            j.inspection_dates, j.inspection_start_date, j.inspection_end_date, j.scheduled_date, j.mandays, j.engagement_type,
                            COALESCE(j.contracting_office_id, c.contracting_office_id, c.ibo_office_id) hold_office_id,
                            c.call_code, c.credit_status, bp.display_name client_disp, bp.legal_name client_name, v.legal_name vendor_name
                       FROM jobs j JOIN calls c ON c.id=j.call_id
                       LEFT JOIN business_partners bp ON bp.id=c.client_id LEFT JOIN business_partners v ON v.id=c.vendor_id
                      WHERE COALESCE(j.expected_credit,0) > 0 AND COALESCE(j.stage,'') <> 'CANCELLED'");
    $out = [];
    foreach ($rows as $r) {
        $e = (int)$r['executing_office_id']; $h = (int)$r['hold_office_id'];
        if (!$e || !$h || $e === $h) continue;
        if ($offs !== 'ALL' && !in_array($e, (array)$offs, true) && !in_array($h, (array)$offs, true)) continue;
        if ($from && $h !== (int)$from) continue;
        if ($to && $e !== (int)$to) continue;
        $r['bucket'] = empty($r['closed_flag']) ? 'running' : (!empty($r['credit_received']) ? 'received' : 'pending');
        $out[] = $r;
    }
    $bm = function_exists('ioc_booked_map') ? ioc_booked_map() : [];
    foreach ($out as &$o) $o['booked'] = $bm[(int)$o['id']] ?? null;
    unset($o);
    return $out;
}
//  Pairs (giving office → receiving office) with Running / Completed / Received / Pending.
function settlement_ledger() {
    $names = []; foreach (ops_all("SELECT id, name FROM offices") as $o) $names[(int)$o['id']] = (string)$o['name'];
    $p = [];
    foreach (settlement_ledger_jobs() as $r) {
        $h = (int)$r['hold_office_id']; $e = (int)$r['executing_office_id']; $k = "$h>$e";
        $p[$k] = $p[$k] ?? ['from' => $h, 'to' => $e, 'from_name' => $names[$h] ?? "Office #$h", 'to_name' => $names[$e] ?? "Office #$e",
                            'running' => 0.0, 'completed' => 0.0, 'received' => 0.0, 'pending' => 0.0, 'n' => 0];
        $amt = (float)$r['expected_credit'];
        if ($r['bucket'] === 'running') $p[$k]['running'] += $amt;
        else { $p[$k]['completed'] += $amt; $p[$k][$r['bucket']] += $amt; }
        $p[$k]['n']++;
    }
    foreach ($p as &$x) foreach (['running', 'completed', 'received', 'pending'] as $c) $x[$c] = round($x[$c], 2);
    unset($x);
    usort($p, fn($a, $b) => [$b['pending'], $b['running']] <=> [$a['pending'], $a['running']]);
    return array_values($p);
}
function settlement_ledger_table($pairs, $mode) {
    //  $mode: 'receive' (rows = the office that gives to me), 'give' (rows = the office I give to), 'all' (pairs).
    $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
    $cell = function ($amt, $from, $to, $k) use ($e) {
        if ($amt <= 0) return '<td class="num muted">—</td>';
        return '<td class="num"><a href="/inter-office-credit?from=' . (int)$from . '&amp;to=' . (int)$to . '&amp;k=' . $k . '">' . $e(fmoney($amt)) . '</a></td>';
    };
    $h = '<div class="dt-scroll"><table class="dt"><thead><tr>'
       . ($mode === 'all' ? '<th>Gives (holds the contract)</th><th>Receives (does the work)</th>' : '<th>' . ($mode === 'receive' ? 'From office' : 'To office') . '</th>')
       . '<th class="num">Running</th><th class="num">Completed</th><th class="num">Booked</th><th class="num">Not booked yet</th></tr></thead><tbody>';
    $t = ['running' => 0, 'completed' => 0, 'received' => 0, 'pending' => 0];
    foreach ($pairs as $x) {
        $h .= '<tr>' . ($mode === 'all' ? '<td>' . $e($x['from_name']) . '</td><td>' . $e($x['to_name']) . '</td>' : '<td><strong>' . $e($mode === 'receive' ? $x['from_name'] : $x['to_name']) . '</strong></td>');
        foreach (['running', 'completed', 'received', 'pending'] as $k) { $h .= $k === 'pending' && $x[$k] > 0 ? str_replace('<td class="num">', '<td class="num" style="font-weight:700">', $cell($x[$k], $x['from'], $x['to'], $k)) : $cell($x[$k], $x['from'], $x['to'], $k); $t[$k] += $x[$k]; }
        $h .= '</tr>';
    }
    $h .= '</tbody><tfoot><tr><th' . ($mode === 'all' ? ' colspan="2"' : '') . '>Total</th>';
    foreach ($t as $v) $h .= '<th class="num">' . $e(fmoney($v)) . '</th>';
    return $h . '</tr></tfoot></table></div>';
}

// ---- /inter-office-credit — the table, the calls behind an amount, and the calls waiting for
//      this office's answer. Opened by anyone who already sees the credit (data.credit), Finance
//      (finance.reconcile) and the Master Admin — no new right.
function credit_page_can() {
    //  Part of Operations: a plan without Operations has no inter-office credit (licence first).
    if (function_exists('licence_owner') && function_exists('licence_enabled') && ($ow = licence_owner('calls')) && !licence_enabled($ow)) return false;
    return can('data.credit') || can('finance.reconcile') || is_master();
}
function ops_inter_office_credit($method) {
    ops_require(credit_page_can(), 'You cannot see the inter-office credit.');
    credit_agree_migrate();
    $from = (int)($_GET['from'] ?? 0); $to = (int)($_GET['to'] ?? 0);
    $k = (string)($_GET['k'] ?? '');
    $list = null;
    if ($from && $to && in_array($k, ['running', 'completed', 'received', 'pending'], true)) {
        $list = array_values(array_filter(settlement_ledger_jobs($from, $to), fn($r) => $k === 'completed' ? $r['bucket'] !== 'running' : $r['bucket'] === $k));
        foreach ($list as &$r) {
            $d = array_values(array_filter(explode(',', (string)$r['inspection_dates'])));
            $r['_days'] = (float)$r['mandays'] > 0 ? (float)$r['mandays'] : max(1, count($d));
            $r['_from'] = $d ? $d[0] : ((string)$r['inspection_start_date'] ?: (string)$r['scheduled_date']);
            $r['_to'] = $d ? end($d) : ((string)$r['inspection_end_date'] ?: $r['_from']);
        }
        unset($r);
    }
    //  The cumulative dashboard and its full list (owner, 4 Dec 2026).
    $period = credit_dash_period($_GET); $me = credit_dash_me($_GET);
    $rows = credit_dash_rows($period['from'], $period['to']);
    $card = (string)($_GET['card'] ?? ''); $other = (int)($_GET['other'] ?? 0);
    $dlist = null;
    if (($_GET['view'] ?? '') === 'list') {
        if (!isset(CREDIT_DASH_CARDS[$card])) $card = 'all';
        $q = mb_strtolower(trim((string)($_GET['q'] ?? ''))); $st = (string)($_GET['st'] ?? '');
        $dlist = array_values(array_filter($rows, function ($r) use ($card, $me, $other, $q, $st) {
            if (!credit_dash_match($r, $card, $me, $other)) return false;
            if ($st !== '' && $r['bucket'] !== $st) return false;
            if ($q !== '' && mb_strpos(mb_strtolower($r['call_code'] . ' ' . $r['job_code'] . ' ' . $r['client'] . ' ' . $r['vendor'] . ' ' . $r['engineer']), $q) === false) return false;
            return true;
        }));
        $exp = (string)($_GET['export'] ?? '');
        if ($exp !== '') {
            $x = credit_dash_export_rows($dlist); $fn = 'inter-office-credit-' . $period['from'] . '-' . $period['to'];
            if (function_exists('idems_log')) { try { idems_log('setting', 0, 'CREDIT_LIST_EXPORT', ['field' => 'inter-office credit', 'new' => count($dlist) . ' rows · ' . $period['label']]); } catch (Throwable $e) {} }
            if ($exp === 'xlsx' && function_exists('tapi_xlsx') && ($bytes = tapi_xlsx($x, 'Inter-office credit')) !== null) {
                header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
                header('Content-Disposition: attachment; filename="' . $fn . '.xlsx"'); echo $bytes; return true;
            }
            csv_download($fn, $x); return true;
        }
    }
    view('ops/inter_office_credit', ['pairs' => settlement_ledger(), 'waiting' => credit_waiting_for_me(), 'list' => $list,
        'from' => $from, 'to' => $to, 'k' => $k, 'fromName' => credit_office_name($from), 'toName' => credit_office_name($to),
        'period' => $period, 'me' => $me, 'drows' => $rows, 'card' => $card, 'other' => $other, 'dlist' => $dlist,
        //  XC-05 / C5 (owner, 5 Dec 2026): revenue by office in the month of the invoice — only for someone who already sees revenue.
        'officeRev' => (function_exists('ioc_office_revenue') && function_exists('can_see_revenue') && can_see_revenue()) ? ioc_office_revenue($period['from'], $period['to']) : null]);
    return true;   // handled — the dispatcher shows "Not found" for a falsy answer
}

// ============================================================================
//  Cumulative credit dashboard (owner, 4 Dec 2026 — pictures WVPui52t, answers 1 A · 2 A · 3 A).
//  One row per deputation (and one "Expected" row per call with a credit and no deputation
//  yet — answer 2 A), each row's credit split over its inspection dates (answer 1 A: a
//  credit belongs to the month of the days worked). Read-only; the same gate and branch
//  scope as the credit table; no new right.
// ============================================================================
//  The period: ['from','to','label','key'] — this month, last month, this financial year
//  (April–March, the default), or custom dates.
function credit_dash_period(array $g) {
    $k = (string)($g['p'] ?? 'fy'); $t = time();
    if ($k === 'month')     { $f = date('Y-m-01', $t); $to = date('Y-m-t', $t); $l = date('M Y', $t); }
    elseif ($k === 'last')  { $p = strtotime('first day of last month', $t); $f = date('Y-m-01', $p); $to = date('Y-m-t', $p); $l = date('M Y', $p); }
    elseif ($k === 'custom' && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($g['from'] ?? '')) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($g['to'] ?? '')) && $g['from'] <= $g['to']) {
        $f = $g['from']; $to = $g['to']; $l = fdate($f) . ' – ' . fdate($to);
    } else {
        $k = 'fy'; $y = (int)date('Y', $t) - ((int)date('n', $t) < 4 ? 1 : 0);
        $f = "$y-04-01"; $to = ($y + 1) . '-03-31'; $l = 'FY ' . $y . '-' . substr((string)($y + 1), 2);
    }
    if (preg_match('/^\d{4}-\d{2}$/', (string)($g['month'] ?? ''))) {        // a month bar tapped
        $mf = $g['month'] . '-01'; $mt = date('Y-m-t', strtotime($mf));
        if ($mf >= $f && $mt <= $to) { $f = $mf; $to = $mt; $l = date('M Y', strtotime($mf)); }
    }
    return ['from' => $f, 'to' => $to, 'label' => $l, 'key' => $k];
}
//  Every credit row the viewer may see, with its share inside [from, to].
function credit_dash_rows($from, $to) {
    credit_agree_migrate();
    $offs = function_exists('scope_offices') ? scope_offices() : 'ALL';
    $names = []; foreach (ops_all("SELECT id, name FROM offices") as $o) $names[(int)$o['id']] = (string)$o['name'];
    $inScope = fn($h, $e) => $offs === 'ALL' || in_array($e, (array)$offs, true) || in_array($h, (array)$offs, true);
    $out = [];
    $add = function (array $r, array $dates, $total) use (&$out, $from, $to, $names) {
        sort($dates); $dates = array_values(array_unique($dates));
        $n = max(1, count($dates)); $per = $total / $n; $months = []; $inP = 0;
        foreach ($dates as $d) if ($d >= $from && $d <= $to) { $inP++; $m = substr($d, 0, 7); $months[$m] = ($months[$m] ?? 0) + $per; }
        if (!$inP) return;
        $r['dates'] = $dates; $r['first'] = $dates[0] ?? ''; $r['last'] = $dates ? end($dates) : '';
        $r['days_in'] = $inP; $r['days_all'] = count($dates);
        $r['credit_total'] = round($total, 2); $r['credit_in'] = round($per * $inP, 2);
        $r['months'] = array_map(fn($v) => round($v, 2), $months);
        $r['hold_name'] = $names[$r['hold']] ?? ('Office #' . $r['hold']); $r['exe_name'] = $names[$r['exe']] ?? ('Office #' . $r['exe']);
        $r['agreed'] = strtoupper((string)$r['credit_status']) === 'AGREED';
        $out[] = $r;
    };
    //  Deputations with a credit.
    foreach (ops_all("SELECT j.id, j.job_code, j.call_id, j.executing_office_id, j.closed_flag, j.credit_received, j.expected_credit, j.credit_rate, j.credit_type,
                             j.inspection_dates, j.inspection_start_date, j.inspection_end_date, j.scheduled_date, j.invoice_number, j.inspector_id,
                             COALESCE(j.contracting_office_id, c.contracting_office_id, c.ibo_office_id) hold_office_id,
                             c.call_code, c.credit_status, c.client_id, c.credit_type call_credit_type, bp.display_name client_disp, bp.legal_name client_name, v.legal_name vendor_name, i.name engineer
                        FROM jobs j JOIN calls c ON c.id=j.call_id
                        LEFT JOIN business_partners bp ON bp.id=c.client_id LEFT JOIN business_partners v ON v.id=c.vendor_id
                        LEFT JOIN inspectors i ON i.id=j.inspector_id
                       WHERE COALESCE(j.expected_credit,0) > 0 AND COALESCE(j.stage,'') <> 'CANCELLED'") ?: [] as $j) {
        $e = (int)$j['executing_office_id']; $h = (int)$j['hold_office_id'];
        if (!$e || !$h || $e === $h || !$inScope($h, $e)) continue;
        $dates = array_values(array_filter(explode(',', (string)$j['inspection_dates'])));
        if (!$dates) { $s = substr((string)(($j['inspection_start_date'] ?? '') ?: ($j['scheduled_date'] ?? '')), 0, 10); $en = substr((string)(($j['inspection_end_date'] ?? '') ?: $s), 0, 10);
                       if ($s !== '') for ($t = strtotime($s); $t !== false && $t <= strtotime($en) && count($dates) < 800; $t += 86400) $dates[] = date('Y-m-d', $t); }
        if (!$dates) continue;
        $bucket = empty($j['closed_flag']) ? 'running' : (!empty($j['credit_received']) ? 'received' : 'pending');
        //  OA-05: a man-month credit that follows attendance — its months, and the figure it comes to now.
        $att = null; $total = (float)$j['expected_credit']; $attVal = null;
        if (credit_att_on() && strtoupper((string)(($j['credit_type'] ?? '') ?: ($j['call_credit_type'] ?? ''))) === 'MANMONTH') {
            $fj = ops_one("SELECT * FROM jobs WHERE id=?", [(int)$j['id']]) ?: [];
            $fc = ops_one("SELECT * FROM calls WHERE id=?", [(int)$j['call_id']]) ?: [];
            if ($fj && ($att = credit_attendance_months($fj, $fc)) !== null && (float)$fj['credit_rate'] > 0) {
                $attVal = round((float)$fj['credit_rate'] * $att['units'], 2);
                //  Not yet booked in full and not typed over: the attendance figure is the credit.
                if (empty($fj['credit_received']) && trim((string)($fj['credit_override_reason'] ?? '')) === '') $total = $attVal;
            } else $att = null;
        }
        $n0 = count($out);
        $add(['kind' => 'job', 'id' => (int)$j['id'], 'job_code' => $j['job_code'], 'call_id' => (int)$j['call_id'], 'call_code' => $j['call_code'],
              'client' => ($j['client_disp'] ?: $j['client_name']) ?: '—', 'vendor' => $j['vendor_name'] ?: '—', 'hold' => $h, 'exe' => $e,
              'rate' => (float)$j['credit_rate'], 'credit_type' => (string)$j['credit_type'], 'credit_status' => (string)$j['credit_status'],
              'bucket' => $bucket, 'engineer' => (string)($j['engineer'] ?? ''), 'invoice_no' => (string)($j['invoice_number'] ?? '')], $dates, $total);
        if ($att !== null && count($out) > $n0) {
            //  The month bars and "credit in the period" follow each month's own units, not an even spread.
            $r = &$out[count($out) - 1];
            $rate = $att['units'] > 0 ? $attVal / $att['units'] : 0.0;
            $mm = []; $in = 0.0;
            foreach ($att['months'] as $m) { $mf = $m['month'] . '-01'; $mt = date('Y-m-t', strtotime($mf));
                if ($mt < $from || $mf > $to) continue; $v = round($rate * $m['units'], 2); $mm[$m['month']] = $v; $in += $v; }
            if ($mm) { $r['months'] = $mm; $r['credit_in'] = round($in, 2); }
            $r['att'] = array_map('credit_attendance_line', $att['months']);
            $r['att_value'] = $attVal;
            unset($r);
        }
    }
    //  Calls with a credit and no deputation yet — "Expected" (answer 2 A).
    foreach (ops_all("SELECT c.*, bp.display_name client_disp, bp.legal_name client_name, v.legal_name vendor_name
                        FROM calls c LEFT JOIN business_partners bp ON bp.id=c.client_id LEFT JOIN business_partners v ON v.id=c.vendor_id
                       WHERE (COALESCE(c.expected_credit,0) > 0 OR COALESCE(c.credit_rate,0) > 0)
                         AND COALESCE(c.status,'') NOT IN ('CANCELLED','CLOSED','DELETED')
                         AND NOT EXISTS (SELECT 1 FROM jobs j WHERE j.call_id=c.id AND COALESCE(j.stage,'') <> 'CANCELLED')") ?: [] as $c) {
        $e = (int)$c['executing_office_id']; $h = (int)(($c['contracting_office_id'] ?? 0) ?: ($c['ibo_office_id'] ?? 0));
        if (!$e || !$h || $e === $h || !$inScope($h, $e)) continue;
        $dates = function_exists('sched_resolve') ? sched_resolve($c, $e, null, (int)($c['client_id'] ?? 0) ?: null)['dates'] : [];
        if (!$dates && ($d0 = substr((string)($c['inspection_required_date'] ?? ''), 0, 10)) !== '') $dates = [$d0];
        if (!$dates) continue;
        $total = (float)$c['expected_credit'] > 0 ? (float)$c['expected_credit'] : (float)$c['credit_rate'] * credit_call_units($c);
        if ($total <= 0) continue;
        $add(['kind' => 'call', 'id' => 0, 'job_code' => '', 'call_id' => (int)$c['id'], 'call_code' => $c['call_code'],
              'client' => ($c['client_disp'] ?: $c['client_name']) ?: '—', 'vendor' => $c['vendor_name'] ?: '—', 'hold' => $h, 'exe' => $e,
              'rate' => (float)$c['credit_rate'], 'credit_type' => (string)$c['credit_type'], 'credit_status' => (string)$c['credit_status'],
              'bucket' => 'expected', 'engineer' => '', 'invoice_no' => ''], $dates, $total);
    }
    //  XC-05 (owner, 5 Dec 2026): what is booked against each deputation, and on which invoice.
    $bm = function_exists('ioc_booked_map') ? ioc_booked_map() : [];
    foreach ($out as &$o) { $o['booked'] = $o['kind'] === 'job' ? ($bm[$o['id']] ?? null) : null; }
    unset($o);
    usort($out, fn($a, $b) => [$a['first'], $a['call_code']] <=> [$b['first'], $b['call_code']]);
    return $out;
}
//  The offices the dashboard is "about": the one picked, else the viewer's own; null = the whole company.
function credit_dash_me(array $g) {
    $offs = function_exists('scope_offices') ? scope_offices() : 'ALL';
    $pick = (int)($g['office'] ?? 0);
    if ($pick && ($offs === 'ALL' || in_array($pick, array_map('intval', (array)$offs), true))) return [$pick];
    return $offs === 'ALL' ? null : array_map('intval', (array)$offs);
}
//  Does a row belong to a card / list filter?
function credit_dash_match(array $r, $card, $me, $other = 0) {
    $recv = $me !== null && in_array($r['exe'], $me, true); $give = $me !== null && in_array($r['hold'], $me, true);
    if ($me !== null && !$recv && !$give) return false;
    if ($other) { $cp = $me === null ? [$r['hold'], $r['exe']] : [$recv ? $r['hold'] : $r['exe']]; if (!in_array((int)$other, $cp, true)) return false; }
    switch ($card) {
        case 'receive':   return $recv;
        case 'give':      return $give;
        case 'running':   return $r['bucket'] === 'running';
        case 'pending':   return $r['bucket'] === 'pending';
        case 'received':  return $r['bucket'] === 'received';
        case 'expected':  return $r['bucket'] === 'expected';
        case 'notagreed': return !$r['agreed'];
    }
    return true;
}
function credit_dash_sum(array $rows, $card, $me, $other = 0) {
    $s = 0.0; $n = 0; foreach ($rows as $r) if (credit_dash_match($r, $card, $me, $other)) { $s += $r['credit_in']; $n++; }
    return ['amt' => round($s, 2), 'n' => $n];
}
//  Month bars: month => [received, pending, running, expected].
function credit_dash_months(array $rows, $me, $from, $to) {
    $m = [];
    for ($t = strtotime(substr($from, 0, 7) . '-01'); $t !== false && date('Y-m', $t) <= substr($to, 0, 7) && count($m) < 24; $t = strtotime('+1 month', $t))
        $m[date('Y-m', $t)] = ['received' => 0.0, 'pending' => 0.0, 'running' => 0.0, 'expected' => 0.0];
    foreach ($rows as $r) { if (!credit_dash_match($r, 'all', $me)) continue; foreach ($r['months'] as $ym => $v) if (isset($m[$ym])) $m[$ym][$r['bucket']] += $v; }
    return $m;
}
//  By the other office: we receive · we give · net (office view).
function credit_dash_offices(array $rows, $me) {
    $o = [];
    foreach ($rows as $r) {
        if ($me === null) continue;
        $recv = in_array($r['exe'], $me, true); $give = in_array($r['hold'], $me, true);
        if (!$recv && !$give) continue;
        $other = $recv ? $r['hold'] : $r['exe']; $nm = $recv ? $r['hold_name'] : $r['exe_name'];
        $o[$other] = $o[$other] ?? ['id' => $other, 'name' => $nm, 'receive' => 0.0, 'give' => 0.0];
        if ($recv) $o[$other]['receive'] += $r['credit_in']; else $o[$other]['give'] += $r['credit_in'];
    }
    foreach ($o as &$x) $x['net'] = round($x['receive'] - $x['give'], 2); unset($x);
    usort($o, fn($a, $b) => ($b['receive'] + $b['give']) <=> ($a['receive'] + $a['give']));
    return array_values($o);
}
//  The list, as the Excel / CSV rows (answer 3 A: with the engineer and the invoice number).
function credit_dash_export_rows(array $rows) {
    $out = [[T('call'), T('job'), T('client'), T('vendor') . ' / site', 'Gives (holds the contract)', 'Receives (does the work)', 'First date', 'Last date',
             'Days in period', 'Rate', 'Credit in period', 'Credit in all', 'Agreement', 'Status', ucfirst(Tl('engineer')), 'Invoice no.', 'Credit booked', 'Booked on (invoice date)']];
    foreach ($rows as $r) $out[] = [$r['call_code'], $r['job_code'] ?: 'not allocated yet', $r['client'], $r['vendor'], $r['hold_name'], $r['exe_name'],
        $r['first'], $r['last'], $r['days_in'], $r['rate'], $r['credit_in'], $r['credit_total'],
        $r['agreed'] ? 'Agreed' : ucfirst(strtolower((string)($r['credit_status'] ?: 'Proposed'))), credit_dash_status_word($r['bucket']), $r['engineer'], $r['invoice_no'],
        !empty($r['booked']) ? $r['booked']['booked'] : 0, !empty($r['booked']['invs']) ? implode(', ', array_map(fn($i) => $i['date'], $r['booked']['invs'])) : ''];
    return $out;
}
//  XC-05 (owner, 5 Dec 2026): nobody ticks "received" any more — a credit is Booked when its invoice is issued.
function credit_dash_status_word($b) { return ['running' => 'Running', 'pending' => 'Not booked yet', 'received' => 'Booked', 'expected' => 'Expected'][$b] ?? $b; }
const CREDIT_DASH_CARDS = ['receive' => 'To receive', 'give' => 'To give', 'running' => 'Running', 'pending' => 'Not booked yet', 'received' => 'Booked',
                           'expected' => 'Expected', 'notagreed' => 'Not agreed yet', 'all' => 'All credit'];
