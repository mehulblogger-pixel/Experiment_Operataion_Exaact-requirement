<?php
// ============================================================================
//  Cancel · Hold · Resume an inspection call — and telling the people on it.
//  Owner, 6 Dec 2026 ("All as recommended"):
//   2   "Cancel and hold shall be there, no delete option." — on every call, a reason each time.
//   (a) the office that holds the contract, coordinator level and above, cancels / holds / resumes.
//   (b) Cancel: nothing worked yet → its allocated deputations are cancelled with it; a day already
//       worked → refused ("Use Change dates → End early — the work done stays billable").
//   (c) Hold stops new allocation only; a running deputation is suspended with Change dates.
//   A   "How the last moment … of any deputation already confirmed will be communicated to the executing
//       office coordinator and the allocator. How it will be recorded." — the allocated engineer(s), the
//       executing office's coordinators and the allocator are told (Home + e-mail) and each presses Seen.
//   B   Cancelled on the morning of the inspection: after the cut-off (Settings, an example value), or once
//       the engineer has punched in, the coordinator chooses "Bill the client one visit as the contract
//       allows" or "No charge" with a reason. A charge is then entered by Finance (the existing "Add a
//       charge"), never by the system; the engineer may claim that day's travel.
//  No new status: ON_HOLD and CANCELLED are the call's existing lifecycle statuses (tosrm_set_status);
//  a deputation's cancel is the existing assignment cancel (tosrm_assign_cancel).
// ============================================================================

const CC_PARTIES = ['CLIENT' => 'The client asked', 'INTERNAL' => 'Our side'];
const CC_KINDS   = ['CANCEL' => 'Cancelled', 'HOLD' => 'Put on hold', 'RESUME' => 'Resumed'];

function cc_migrate() {
    static $doneAt = -1;
    if (function_exists('db_epoch')) { if ($doneAt === db_epoch()) return; $doneAt = db_epoch(); }
    $pk = function_exists('pk_clause') ? pk_clause() : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    db()->exec("CREATE TABLE IF NOT EXISTS call_notices (
        id $pk, call_id INT, job_id INT DEFAULT 0, kind VARCHAR(10) DEFAULT '', reason VARCHAR(500) DEFAULT '',
        party VARCHAR(10) DEFAULT '', late INT DEFAULT 0, late_date VARCHAR(10) DEFAULT '', charge VARCHAR(6) DEFAULT '',
        charge_reason VARCHAR(500) DEFAULT '', by_user_id INT NULL, by_name VARCHAR(150) DEFAULT '', at VARCHAR(30) DEFAULT '')");
    db()->exec("CREATE TABLE IF NOT EXISTS call_notice_to (
        id $pk, notice_id INT, user_id INT, why VARCHAR(40) DEFAULT '', emailed INT DEFAULT 0, seen_at VARCHAR(30) DEFAULT '')");
    try { db()->exec("CREATE INDEX ix_cnt_user ON call_notice_to (user_id)"); } catch (Throwable $e) {}
    try { db()->exec("CREATE INDEX ix_cn_call ON call_notices (call_id)"); } catch (Throwable $e) {}
}

//  Settings (Settings → Financial & norms). Example values, the owner sets the real ones.
function cc_cutoff() { $v = trim((string)setting_get('late_cancel_cutoff', '18:00')); return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) ? $v : '18:00'; }
function cc_preselect() { $v = strtoupper(trim((string)setting_get('late_cancel_preselect', ''))); return in_array($v, ['BILL', 'NONE'], true) ? $v : ''; }

//  May the signed-in person cancel / hold / resume this call? Whoever holds "Hold, resume or cancel"
//  (Coordinator, Assistant Manager, or anyone the Master Admin gave it to) in the office holding the
//  contract (the raising office), within branch scope; the Master Admin always.
function cc_can($call) {
    if (!$call) return false;
    if (function_exists('is_master') && is_master()) return true;
    //  Owner, 6 Dec 2026: "all three by coordinators or asst. manager only" — the right "Hold, resume
    //  or cancel" (ops.call.hold: Coordinator, Assistant Manager; the Master Admin may give it to
    //  anyone), and only in the office that holds the contract.
    return function_exists('can') && can('ops.call.hold')
        && function_exists('call_edit_scope_allows') && call_edit_scope_allows($call);
}
//  Owner, 6 Dec 2026 (answer 1 B): also tell the executing office's Operation Manager and Branch Manager.
//  A setting (Settings → Late cancellation), starting OFF.
function cc_tell_managers() { return function_exists('setting_get') && (string)setting_get('cc_tell_managers', '0') === '1'; }
function cc_state($call) { return strtoupper((string)(function_exists('tosrm_call_status') ? tosrm_call_status($call) : ($call['op_status'] ?? ''))); }
function cc_is_cancelled($call) { return cc_state($call) === 'CANCELLED'; }
function cc_is_on_hold($call) { return cc_state($call) === 'ON_HOLD'; }
//  The sentence the allocation form shows for a call it may not allocate ('' = may allocate).
function cc_alloc_block($call) {
    if (cc_is_cancelled($call)) return 'This ' . Tl('call') . ' is cancelled — it cannot be allocated.';
    if (cc_is_on_hold($call)) return 'This ' . Tl('call') . ' is on hold — resume it first, then allocate.';
    return '';
}

//  Deputations still alive on a call (not closed, not cancelled).
function cc_live_jobs($callId) {
    return ops_all("SELECT * FROM jobs WHERE call_id=? AND COALESCE(closed_flag,0)=0 AND UPPER(COALESCE(stage,''))<>'CANCELLED' ORDER BY id", [(int)$callId]) ?: [];
}
//  Days of a deputation already worked and closed (a "No inspection" day is not work done).
function cc_worked_days($jobId) {
    try { return array_map(fn($r) => substr((string)$r['visit_date'], 0, 10),
        ops_all("SELECT visit_date FROM job_visits WHERE job_id=? AND UPPER(COALESCE(status,''))='DONE'", [(int)$jobId]) ?: []); }
    catch (Throwable $e) { return []; }
}
//  The open planned days of a deputation, oldest first.
function cc_open_days($job) {
    $done = [];
    try { foreach (ops_all("SELECT visit_date, status FROM job_visits WHERE job_id=?", [(int)$job['id']]) ?: [] as $v)
        if (in_array(strtoupper((string)$v['status']), ['DONE', 'NO_INSPECTION'], true)) $done[substr((string)$v['visit_date'], 0, 10)] = true; } catch (Throwable $e) {}
    $d = array_values(array_filter(array_map('trim', explode(',', (string)($job['inspection_dates'] ?? '')))));
    if (!$d && !empty($job['scheduled_date'])) $d = [substr((string)$job['scheduled_date'], 0, 10)];
    sort($d);
    return array_values(array_filter($d, fn($x) => !isset($done[$x])));
}
//  Late = the next open day is today, or tomorrow and the cut-off time has passed, or the engineer has
//  already punched in today. Returns that day ('' = not late).
function cc_late_day($job, $now = null) {
    $now = $now ?: time(); $today = date('Y-m-d', $now); $tom = date('Y-m-d', $now + 86400);
    try { if ((int)ops_val("SELECT COUNT(*) FROM site_visits WHERE job_id=? AND kind='ENTRY' AND substr(at,1,10)=?", [(int)$job['id'], $today]) > 0) return $today; } catch (Throwable $e) {}
    foreach (cc_open_days($job) as $d) {
        if ($d < $today) continue;
        if ($d === $today) return $d;
        if ($d === $tom && date('H:i', $now) >= cc_cutoff()) return $d;
        break;
    }
    return '';
}

//  Who is told about a change on a deputation (owner, 6 Dec 2026: "only to Coordinator, Inspector and if
//  required to ops manager and branch manager"): its engineer(s) (also those on a day of the day plan
//  still to come) and the executing office's Coordinators — the person who allocated it too when that
//  person is a Coordinator. The Operation Manager and Branch Manager of that office only when the
//  setting "Also tell the Operation Manager and Branch Manager" is on (cc_tell_managers(), starts off).
function cc_recipients($job) {
    $out = [];   // user_id => why
    $add = function ($uid, $why) use (&$out) { $uid = (int)$uid; if ($uid > 0 && !isset($out[$uid])) $out[$uid] = $why; };
    $ins = [(int)($job['inspector_id'] ?? 0)];
    try { foreach (ops_all("SELECT DISTINCT inspector_id FROM job_visits WHERE job_id=? AND substr(visit_date,1,10)>=?", [(int)$job['id'], date('Y-m-d')]) ?: [] as $r) $ins[] = (int)$r['inspector_id']; } catch (Throwable $e) {}
    foreach (array_unique(array_filter($ins)) as $iid)
        foreach (ops_all("SELECT id FROM users WHERE inspector_id=? AND is_active=1", [$iid]) ?: [] as $u) $add($u['id'], 'engineer');
    $exe = function_exists('call_exec_office') ? (int)call_exec_office(ops_one("SELECT * FROM calls WHERE id=?", [(int)$job['call_id']]) ?: []) : (int)($job['executing_office_id'] ?? 0);
    if (!$exe) $exe = (int)($job['executing_office_id'] ?? 0);
    if ($exe && function_exists('office_coordinators'))
        foreach (office_coordinators($exe) as $u) if (($u['role'] ?? '') === 'COORDINATOR') $add($u['id'], 'executing office');
    if ($exe && cc_tell_managers())
        foreach (ops_all("SELECT id FROM users WHERE is_active=1 AND home_office_id=? AND role IN ('OPERATION_MANAGER','BRANCH_MANAGER')", [$exe]) ?: [] as $u) $add($u['id'], 'manager');
    $by = trim((string)($job['created_by'] ?? ''));
    if ($by !== '') foreach (ops_all("SELECT id, first_name, last_name, username, role FROM users WHERE is_active=1") ?: [] as $u)
        if (strcasecmp(trim($u['first_name'] . ' ' . $u['last_name']), $by) === 0 || strcasecmp((string)$u['username'], $by) === 0) {
            if (($u['role'] ?? '') === 'COORDINATOR') $add($u['id'], 'allocated it');
            break;
        }
    unset($out[(int)(current_user()['id'] ?? 0)]);   // the person making the change knows
    return $out;
}

//  Record one change and tell everyone on it. $job may be null for a call with no live deputation.
function cc_record($call, $job, $kind, $reason, $party, $late = '', $charge = '', $chargeReason = '') {
    cc_migrate();
    $u = current_user(); $who = function_exists('user_name') ? user_name($u) : '';
    db()->prepare("INSERT INTO call_notices (call_id, job_id, kind, reason, party, late, late_date, charge, charge_reason, by_user_id, by_name, at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)")
        ->execute([(int)$call['id'], (int)($job['id'] ?? 0), $kind, mb_substr($reason, 0, 500), $party, $late !== '' ? 1 : 0, $late, $charge, mb_substr($chargeReason, 0, 500),
                   (int)($u['id'] ?? 0) ?: null, $who, date('c')]);
    $nid = (int)db()->lastInsertId();
    $told = [];
    if ($job) foreach (cc_recipients($job) as $uid => $why) {
        $usr = ops_one("SELECT id, email, first_name, last_name, username FROM users WHERE id=?", [$uid]); if (!$usr) continue;
        $mailed = 0;
        if (trim((string)$usr['email']) !== '' && function_exists('ops_mail')) {
            try { $mailed = ops_mail((string)$usr['email'], strtoupper(CC_KINDS[$kind]) . ': ' . $call['call_code'] . ($job ? ' / ' . $job['job_code'] : ''),
                CC_KINDS[$kind] . ' by ' . $who . ' on ' . date('d M Y H:i') . ".\nReason: " . $reason . ' (' . (CC_PARTIES[$party] ?? $party) . ')'
                . ($kind === 'CANCEL' ? "\n\nDo not go to site for this " . Tl('job') . '.' : ($kind === 'HOLD' ? "\n\nThe work is on hold until it is resumed." : "\n\nThe work goes ahead — check the dates on the " . Tl('job') . '.'))
                . "\n\nOpen the app and press \"Seen\" on your Home.", '', 'callnotice') ? 1 : 0; } catch (Throwable $e) {}
        }
        db()->prepare("INSERT INTO call_notice_to (notice_id, user_id, why, emailed) VALUES (?,?,?,?)")->execute([$nid, $uid, $why, $mailed]);
        $told[] = (function_exists('user_row_name') ? user_row_name($usr) : $usr['username']) . ' (' . $why . ')';
    }
    $line = CC_KINDS[$kind] . ' by ' . $who . ' — ' . $reason . ' (' . (CC_PARTIES[$party] ?? $party) . ')'
        . ($late !== '' ? ' · late cancellation (' . fdate($late) . '): ' . ($charge === 'BILL' ? 'bill the client one visit as the contract allows' : 'no charge — ' . $chargeReason) : '')
        . ($told ? ' · told: ' . implode(', ', $told) : '');
    if (function_exists('act_log')) {
        try { act_log('CALL', (int)$call['id'], 'SYSTEM', $line, ['auto' => 1]); } catch (Throwable $e) {}
        if ($job) { try { act_log('JOB', (int)$job['id'], 'SYSTEM', $line, ['auto' => 1]); } catch (Throwable $e) {} }
    }
    return $nid;
}

//  ---- The three actions ------------------------------------------------------------------------------
//  $late: [job_id => ['charge' => 'BILL'|'NONE', 'why' => '…']] for the deputations a late cancel touches.
function cc_cancel($callId, $reason, $party, array $late = []) {
    cc_migrate();
    $call = ops_one("SELECT * FROM calls WHERE id=?", [(int)$callId]); if (!$call) return 'That ' . Tl('call') . ' no longer exists.';
    if (!cc_can($call)) return 'Only a coordinator or assistant manager of the office that holds the contract (or the Master Admin) can cancel this ' . Tl('call') . '.';
    $reason = trim((string)$reason); if (mb_strlen($reason) < 5) return 'Say why it is cancelled (at least 5 characters).';
    if (!isset(CC_PARTIES[$party])) return 'Say who asked for it — the client or our side.';
    $st = cc_state($call);
    if (in_array($st, ['CANCELLED', 'CLOSED', 'REJECTED'], true)) return 'This ' . Tl('call') . ' is already ' . strtolower((tosrm_status_options()[$st] ?? $st)) . '.';
    $jobs = cc_live_jobs((int)$callId);
    foreach ($jobs as $j) if (cc_worked_days((int)$j['id']))
        return $j['job_code'] . ' already has a day worked (' . implode(', ', array_map('fdate', cc_worked_days((int)$j['id']))) . '). '
             . 'Use Change dates → End early on it — the work done stays billable. Then cancel the ' . Tl('call') . '.';
    foreach ($jobs as $j) {
        $ld = cc_late_day($j);
        if ($ld === '') continue;
        $c = strtoupper((string)($late[(int)$j['id']]['charge'] ?? ''));
        if (!in_array($c, ['BILL', 'NONE'], true)) return 'This is a late cancellation for ' . $j['job_code'] . ' (' . fdate($ld) . '): choose "Bill the client one visit as the contract allows" or "No charge".';
        if ($c === 'NONE' && mb_strlen(trim((string)($late[(int)$j['id']]['why'] ?? ''))) < 5) return 'Say why ' . $j['job_code'] . "'s late cancellation is not charged.";
    }
    foreach ($jobs as $j) {
        $ld = cc_late_day($j);
        tosrm_assign_cancel((int)$j['id'], $reason, $party);
        cc_record($call, $j, 'CANCEL', $reason, $party, $ld, $ld !== '' ? strtoupper((string)$late[(int)$j['id']]['charge']) : '', trim((string)($late[(int)$j['id']]['why'] ?? '')));
    }
    tosrm_set_status((int)$callId, 'CANCELLED', $reason, '', true);
    if (!$jobs) cc_record($call, null, 'CANCEL', $reason, $party);
    return '';
}
function cc_hold($callId, $reason, $party) {
    cc_migrate();
    $call = ops_one("SELECT * FROM calls WHERE id=?", [(int)$callId]); if (!$call) return 'That ' . Tl('call') . ' no longer exists.';
    if (!cc_can($call)) return 'Only a coordinator or assistant manager of the office that holds the contract (or the Master Admin) can put this ' . Tl('call') . ' on hold.';
    $reason = trim((string)$reason); if (mb_strlen($reason) < 5) return 'Say why it is put on hold (at least 5 characters).';
    if (!isset(CC_PARTIES[$party])) return 'Say who asked for it — the client or our side.';
    $st = cc_state($call);
    if ($st === 'ON_HOLD') return 'This ' . Tl('call') . ' is already on hold.';
    if (in_array($st, ['CANCELLED', 'CLOSED', 'REJECTED'], true)) return 'This ' . Tl('call') . ' is ' . strtolower((tosrm_status_options()[$st] ?? $st)) . ' — it cannot be put on hold.';
    if (!tosrm_set_status((int)$callId, 'ON_HOLD', $reason, '', true)) return 'The ' . Tl('call') . ' could not be put on hold.';
    $jobs = cc_live_jobs((int)$callId);
    foreach ($jobs as $j) cc_record($call, $j, 'HOLD', $reason, $party);
    if (!$jobs) cc_record($call, null, 'HOLD', $reason, $party);
    return '';
}
function cc_resume($callId, $reason) {
    cc_migrate();
    $call = ops_one("SELECT * FROM calls WHERE id=?", [(int)$callId]); if (!$call) return 'That ' . Tl('call') . ' no longer exists.';
    if (!cc_can($call)) return 'Only a coordinator or assistant manager of the office that holds the contract (or the Master Admin) can resume this ' . Tl('call') . '.';
    if (!cc_is_on_hold($call)) return 'This ' . Tl('call') . ' is not on hold.';
    $reason = trim((string)$reason); if (mb_strlen($reason) < 5) return 'Say why it is resumed (at least 5 characters).';
    //  Back to where it was before the hold.
    $prev = (string)ops_val("SELECT old_status FROM call_status_events WHERE call_id=? AND new_status='ON_HOLD' ORDER BY id DESC LIMIT 1", [(int)$callId]);
    if ($prev === '' || in_array($prev, ['ON_HOLD', 'CANCELLED', 'CLOSED', 'REJECTED'], true)) $prev = 'RECEIVED';
    if (!tosrm_set_status((int)$callId, $prev, $reason, '', true)) return 'The ' . Tl('call') . ' could not be resumed.';
    $jobs = cc_live_jobs((int)$callId);
    foreach ($jobs as $j) cc_record($call, $j, 'RESUME', $reason, 'INTERNAL');
    if (!$jobs) cc_record($call, null, 'RESUME', $reason, 'INTERNAL');
    return '';
}

//  ---- What people see --------------------------------------------------------------------------------
//  Changes I was told about and have not yet marked Seen.
function cc_pending_for_me() {
    cc_migrate();
    $uid = (int)(current_user()['id'] ?? 0); if (!$uid) return [];
    try {
        return ops_all("SELECT t.id to_id, n.*, c.call_code, j.job_code, j.inspection_dates FROM call_notice_to t JOIN call_notices n ON n.id=t.notice_id
                        JOIN calls c ON c.id=n.call_id LEFT JOIN jobs j ON j.id=n.job_id
                        WHERE t.user_id=? AND COALESCE(t.seen_at,'')='' ORDER BY n.id DESC LIMIT 30", [$uid]) ?: [];
    } catch (Throwable $e) { return []; }
}
function cc_mark_seen($toId) {
    cc_migrate();
    $uid = (int)(current_user()['id'] ?? 0);
    $r = ops_one("SELECT t.*, n.call_id, n.job_id, n.kind FROM call_notice_to t JOIN call_notices n ON n.id=t.notice_id WHERE t.id=? AND t.user_id=?", [(int)$toId, $uid]);
    if (!$r) return false;
    if ((string)$r['seen_at'] === '') {
        db()->prepare("UPDATE call_notice_to SET seen_at=? WHERE id=?")->execute([date('c'), (int)$toId]);
        if (function_exists('act_log')) {
            $line = (function_exists('user_name') ? user_name(current_user()) : '') . ' has seen: ' . strtolower(CC_KINDS[$r['kind']] ?? $r['kind']);
            try { act_log('CALL', (int)$r['call_id'], 'SYSTEM', $line, ['auto' => 1]); } catch (Throwable $e) {}
            if ((int)$r['job_id']) { try { act_log('JOB', (int)$r['job_id'], 'SYSTEM', $line, ['auto' => 1]); } catch (Throwable $e) {} }
        }
    }
    return true;
}
//  The red card on Home (engineer, coordinator, everyone told).
function cc_card() {
    $rows = cc_pending_for_me(); if (!$rows) return '';
    $e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES);
    $h = '<div class="cc-card" id="cc-card" role="alert"><div class="cc-hd"><b>⚠ ' . count($rows) . ' change' . (count($rows) === 1 ? '' : 's') . ' to your work</b> <span class="muted">— read it, then press Seen</span></div><ul>';
    foreach ($rows as $r) {
        $what = $r['kind'] === 'CANCEL' ? 'Cancelled — do not go to site' : ($r['kind'] === 'HOLD' ? 'On hold — do not go until it is resumed' : 'Resumed — the work goes ahead');
        $h .= '<li class="cc-' . strtolower($e($r['kind'])) . '"><div><b>' . $e($what) . '</b><br>'
            . ((int)$r['job_id'] ? '<a href="/job?id=' . (int)$r['job_id'] . '">' . $e($r['job_code']) . '</a> · ' : '') . '<a href="/call?id=' . (int)$r['call_id'] . '">' . $e($r['call_code']) . '</a>'
            . ' · ' . $e(CC_PARTIES[$r['party']] ?? '') . ': ' . $e($r['reason']) . '<br><small class="muted">by ' . $e($r['by_name']) . ', ' . $e(function_exists('fdate') ? fdate(substr((string)$r['at'], 0, 10)) : '') . ' ' . $e(substr((string)$r['at'], 11, 5)) . '</small></div>'
            . '<form method="post" action="/call-notice-seen" style="margin:0">' . (function_exists('csrf_field') ? csrf_field() : '') . '<input type="hidden" name="id" value="' . (int)$r['to_id'] . '"><button class="btn small" type="submit">Seen</button></form></li>';
    }
    return $h . '</ul></div>';
}
//  The call page: the three buttons (for those who may) and "Who was told".
function cc_panel($call) {
    cc_migrate();
    $e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES);
    $st = cc_state($call); $may = cc_can($call);
    $notices = ops_all("SELECT * FROM call_notices WHERE call_id=? ORDER BY id DESC", [(int)$call['id']]) ?: [];
    if (!$may && !$notices && !in_array($st, ['ON_HOLD', 'CANCELLED'], true)) return '';
    $csrf = function_exists('csrf_field') ? csrf_field() : '';
    $parties = ''; foreach (CC_PARTIES as $k => $v) $parties .= '<option value="' . $e($k) . '">' . $e($v) . '</option>';
    $h = '<div class="panel cc-panel" id="cancel-hold"><div class="ctitle" style="margin-top:0"><h3>Cancel · Hold</h3>';
    if ($st === 'CANCELLED') $h .= ' <span class="pill p-bad">Cancelled</span>'; elseif ($st === 'ON_HOLD') $h .= ' <span class="pill p-warn">On hold</span>';
    $h .= '</div>';
    if ($may && !in_array($st, ['CANCELLED', 'CLOSED', 'REJECTED'], true)) {
        $jobs = cc_live_jobs((int)$call['id']); $lateJobs = array_values(array_filter($jobs, fn($j) => cc_late_day($j) !== ''));
        //  Owner, 6 Dec 2026: "There is no button like resume" — real buttons; the form opens under them.
        $h .= '<div class="cc-acts">';
        $h .= '<details class="cc-act"><summary class="btn ' . ($st === 'ON_HOLD' ? '' : 'secondary') . '">' . ($st === 'ON_HOLD' ? '▶ Resume' : '⏸ Put on hold') . '</summary><form method="post" action="' . ($st === 'ON_HOLD' ? '/call-resume' : '/call-hold') . '" class="cc-form">' . $csrf
            . '<input type="hidden" name="call_id" value="' . (int)$call['id'] . '">'
            . ($st === 'ON_HOLD' ? '' : '<div class="ff"><label>Who asked</label><select class="form-control" name="party" required>' . $parties . '</select></div>')
            . '<div class="ff"><label>Reason</label><input class="form-control" name="reason" required minlength="5" placeholder="' . ($st === 'ON_HOLD' ? 'e.g. Client confirmed the material is ready' : 'e.g. Client: material not ready, new date to follow') . '"></div>'
            . '<p class="muted" style="font-size:12.5px;margin:4px 0 8px">' . ($st === 'ON_HOLD' ? 'The ' . Tl('call') . ' can be allocated again. Set the new dates on a suspended ' . Tl('job') . ' with Change dates → Resume.'
                : 'Nothing new can be allocated while it is on hold. A ' . Tl('job') . ' already running keeps its days — suspend it with Change dates → Suspend → On hold.') . ' Everyone on it is told.</p>'
            . '<button class="btn small" type="submit">' . ($st === 'ON_HOLD' ? 'Resume' : 'Put on hold') . '</button></form></details>';
        $h .= '<details class="cc-act"><summary class="btn secondary danger">✕ Cancel ' . $e(Tl('call')) . '</summary><form method="post" action="/call-cancel" class="cc-form">' . $csrf
            . '<input type="hidden" name="call_id" value="' . (int)$call['id'] . '">'
            . '<div class="ff"><label>Who asked</label><select class="form-control" name="party" required>' . $parties . '</select></div>'
            . '<div class="ff"><label>Reason</label><input class="form-control" name="reason" required minlength="5" placeholder="e.g. Client stopped the order"></div>';
        if ($jobs) $h .= '<p class="muted" style="font-size:12.5px;margin:4px 0 8px">' . count($jobs) . ' ' . $e(count($jobs) === 1 ? Tl('job') : Tlp('job')) . ' allocated (' . $e(implode(', ', array_column($jobs, 'job_code'))) . ') — cancelled with it, and the ' . $e(Tlp('engineer')) . ' are free. Everyone on it is told.</p>';
        //  Owner, 7 Dec 2026 (Q-49: "nothing to choose No charge or bill") — a deputation that is not a late
        //  cancellation says so, with its next day, instead of showing nothing.
        foreach ($jobs as $j) {
            if (cc_late_day($j) !== '') continue;
            $nx = ''; foreach (cc_open_days($j) as $d0) if ($d0 >= date('Y-m-d')) { $nx = $d0; break; }
            $h .= '<p class="muted cc-notlate" style="font-size:12.5px;margin:4px 0 8px">' . $e($j['job_code']) . ' — '
                . ($nx !== '' ? 'next inspection day ' . $e(fdate($nx)) : 'no inspection day left')
                . ': not a late cancellation, so there is nothing to charge. (Late = the inspection is today, or tomorrow after ' . $e(cc_cutoff()) . ', or the ' . $e(Tl('engineer')) . ' is already on site — then you choose “Bill the client one visit” or “No charge”.)</p>';
        }
        foreach ($lateJobs as $j) {
            $ld = cc_late_day($j); $pre = cc_preselect();
            $h .= '<div class="cc-late"><b>Late cancellation — ' . $e($j['job_code']) . ', ' . $e(fdate($ld)) . '</b> <small class="muted">(after ' . $e(cc_cutoff()) . ' the day before, or the ' . $e(Tl('engineer')) . ' is already on site)</small><br>'
                . '<label class="chk"><input type="radio" name="late[' . (int)$j['id'] . '][charge]" value="BILL" required' . ($pre === 'BILL' ? ' checked' : '') . '> Bill the client one visit as the contract allows — Finance adds the charge</label><br>'
                . '<label class="chk"><input type="radio" name="late[' . (int)$j['id'] . '][charge]" value="NONE"' . ($pre === 'NONE' ? ' checked' : '') . '> No charge — why:</label> '
                . '<input class="form-control" name="late[' . (int)$j['id'] . '][why]" placeholder="e.g. our engineer was not yet on the way" style="max-width:360px;display:inline-block">'
                . '<br><small class="muted">The ' . $e(Tl('engineer')) . ' may claim that day\'s travel either way.</small></div>';
        }
        $h .= '<button class="btn small danger" type="submit">Cancel ' . $e(Tl('call')) . '</button></form></details></div>';
    }
    if ($notices) {
        $h .= '<table class="dt" style="margin-top:10px"><thead><tr><th>When</th><th>What</th><th>Who asked · reason</th><th>Told — and Seen</th></tr></thead><tbody>';
        foreach ($notices as $n) {
            $to = ops_all("SELECT t.*, u.first_name, u.last_name, u.username FROM call_notice_to t LEFT JOIN users u ON u.id=t.user_id WHERE t.notice_id=? ORDER BY t.id", [(int)$n['id']]) ?: [];
            $tt = [];
            foreach ($to as $t) $tt[] = $e(trim($t['first_name'] . ' ' . $t['last_name']) ?: $t['username']) . ' <small class="muted">(' . $e($t['why']) . ')</small> '
                . ((string)$t['seen_at'] !== '' ? '<span class="pill p-ok" style="font-size:11px">Seen ' . $e(substr((string)$t['seen_at'], 11, 5)) . '</span>' : '<span class="pill p-warn" style="font-size:11px">not seen yet</span>');
            $jc = (int)$n['job_id'] ? (string)ops_val("SELECT job_code FROM jobs WHERE id=?", [(int)$n['job_id']]) : '';
            $h .= '<tr><td>' . $e(fdate(substr((string)$n['at'], 0, 10))) . ' ' . $e(substr((string)$n['at'], 11, 5)) . '<br><small class="muted">' . $e($n['by_name']) . '</small></td>'
                . '<td>' . $e(CC_KINDS[$n['kind']] ?? $n['kind']) . ($jc !== '' ? '<br><small>' . $e($jc) . '</small>' : '')
                . ((int)$n['late'] ? '<br><span class="pill p-warn" style="font-size:11px">late · ' . ($n['charge'] === 'BILL' ? 'bill one visit' : 'no charge') . '</span>' : '') . '</td>'
                . '<td>' . $e(CC_PARTIES[$n['party']] ?? '') . ' — ' . $e($n['reason']) . ((string)$n['charge_reason'] !== '' ? '<br><small class="muted">No charge: ' . $e($n['charge_reason']) . '</small>' : '') . '</td>'
                . '<td>' . ($tt ? implode('<br>', $tt) : '<span class="muted">nobody else was on it</span>') . '</td></tr>';
        }
        $h .= '</tbody></table>';
    }
    return $h . '</div>';
}

//  Late cancellations Finance still has to bill (the coordinator chose "Bill the client one visit").
function cc_to_bill() {
    cc_migrate();
    try {
        return ops_all("SELECT n.*, j.job_code, c.call_code, c.billable_rate FROM call_notices n JOIN jobs j ON j.id=n.job_id JOIN calls c ON c.id=n.call_id
                        WHERE n.kind='CANCEL' AND n.late=1 AND n.charge='BILL'
                          AND NOT EXISTS (SELECT 1 FROM billable_events b WHERE b.job_id=n.job_id AND b.source_kind='ADJUSTMENT' AND b.created_at>=n.at)
                        ORDER BY n.id", []) ?: [];
    } catch (Throwable $e) { return []; }
}
//  May the engineer claim travel for this day of this (cancelled) deputation? Only a late cancellation.
function cc_late_claim_ok($jobId, $date) {
    cc_migrate();
    try { return (int)ops_val("SELECT COUNT(*) FROM call_notices WHERE job_id=? AND kind='CANCEL' AND late=1 AND late_date=?", [(int)$jobId, substr((string)$date, 0, 10)]) > 0; }
    catch (Throwable $e) { return false; }
}

//  Owner, 6 Dec 2026: "There is no button like resume on call or allocation" — the deputation page says
//  when its inspection call is on hold or cancelled, why, and offers Resume to whoever may.
function cc_job_bar($job) {
    if (!$job || !(int)($job['call_id'] ?? 0)) return '';
    cc_migrate();
    $call = ops_one("SELECT * FROM calls WHERE id=?", [(int)$job['call_id']]); if (!$call) return '';
    $st = cc_state($call); if (!in_array($st, ['ON_HOLD', 'CANCELLED'], true)) return '';
    $e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES);
    $n = ops_one("SELECT * FROM call_notices WHERE call_id=? AND kind=? ORDER BY id DESC LIMIT 1", [(int)$call['id'], $st === 'ON_HOLD' ? 'HOLD' : 'CANCEL']);
    $why = $n ? ' — ' . $e(CC_PARTIES[$n['party']] ?? '') . ': ' . $e($n['reason']) . ' <span class="muted">(' . $e($n['by_name']) . ', ' . $e(fdate(substr((string)$n['at'], 0, 10))) . ')</span>' : '';
    $h = '<div class="cc-hold-bar' . ($st === 'CANCELLED' ? ' cancelled' : '') . '"><div><b>' . ($st === 'ON_HOLD' ? '⏸ This ' . $e(Tl('call')) . ' is on hold' : '✕ This ' . $e(Tl('call')) . ' is cancelled') . '</b>' . $why
        . '<br><small class="muted">' . ($st === 'ON_HOLD' ? 'Nothing new can be allocated until it is resumed.' : 'Do not go to site. A new piece of work is a copy of the ' . $e(Tl('call')) . '.') . '</small></div>';
    if ($st === 'ON_HOLD' && cc_can($call))
        $h .= '<form method="post" action="/call-resume" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:0">' . (function_exists('csrf_field') ? csrf_field() : '')
            . '<input type="hidden" name="call_id" value="' . (int)$call['id'] . '">'
            . '<input class="form-control" name="reason" required minlength="5" placeholder="Why it is resumed" style="max-width:260px">'
            . '<button class="btn" type="submit">▶ Resume</button></form>';
    else $h .= '<a class="btn secondary" href="/call?id=' . (int)$call['id'] . '#cancel-hold">Open the ' . $e(Tl('call')) . '</a>';
    return $h . '</div>';
}

//  ---- Routes ------------------------------------------------------------------------------------------
function ops_callcancel($route, $method) {
    cc_migrate();
    if ($method !== 'POST') { redirect('/calls'); return true; }
    if ($route === 'call-notice-seen') {
        cc_mark_seen((int)($_POST['id'] ?? 0));
        //  Back to the page the Seen was pressed on — this site's own path only, never another host.
        $ref = parse_url((string)($_SERVER['HTTP_REFERER'] ?? ''));
        $back = (string)($ref['path'] ?? '/');
        if ($back === '' || $back[0] !== '/' || str_starts_with($back, '//')) $back = '/';
        redirect($back . (isset($ref['query']) ? '?' . $ref['query'] : '')); return true;
    }
    $cid = (int)($_POST['call_id'] ?? 0);
    $call = ops_one("SELECT * FROM calls WHERE id=?", [$cid]);
    if (!$call) { http_response_code(404); view('notfound'); return true; }
    ops_require(cc_can($call), 'Only a coordinator or assistant manager of the office that holds the contract (or the Master Admin) can cancel, hold or resume this ' . Tl('call') . '.');
    $reason = (string)($_POST['reason'] ?? ''); $party = strtoupper((string)($_POST['party'] ?? ''));
    if ($route === 'call-cancel') { $err = cc_cancel($cid, $reason, $party, (array)($_POST['late'] ?? [])); $ok = ucfirst(Tl('call')) . ' cancelled. Everyone on it has been told.'; }
    elseif ($route === 'call-hold') { $err = cc_hold($cid, $reason, $party); $ok = ucfirst(Tl('call')) . ' put on hold. Everyone on it has been told.'; }
    else { $err = cc_resume($cid, $reason); $ok = ucfirst(Tl('call')) . ' resumed. Everyone on it has been told.'; }
    flash($err !== '' ? $err : $ok, $err !== '' ? 'error' : 'success');
    redirect('/call?id=' . $cid . '#cancel-hold');
    return true;
}
