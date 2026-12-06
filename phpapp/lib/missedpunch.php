<?php
// ============================================================================
//  MISSED PUNCH — owner, 5 Dec 2026 (picture RE946kS9, answers "Ok · Configurable · Yes";
//  A1 "applicable to both arrival and departure", dashboard count → full list, inspection
//  history; C "never self-approved").
//
//  An engineer who forgot to punch IN or OUT on an inspection day of their own deputation asks
//  to add it: the day, arrival or departure, the actual time and why. A manager accepts or
//  rejects. Accepted, it becomes a site check-in marked "entered later" (flag LATE_ENTRY), so
//  arrival / departure, the close gate and the timesheet read it like any punch — and every
//  screen shows that it was not recorded on site.
//
//  Reuse: the punch is a site_visits row (lib/trust.php), the approvers are the people who may
//  approve a close without a check-in (can_close_attendance_missing(), never the engineer — C),
//  the History line is act_log on the deputation. New: only the request record itself.
//
//  Lifecycle (docs/03-object-lifecycles.md "Missed punch request"):
//    PENDING → ACCEPTED (manager)  · PENDING → REJECTED (manager, reason)
//    A rejected ask may be asked once more (owner: "Yes") — at most MP_MAX_ASKS per day and kind.
// ============================================================================

const MP_KINDS    = ['ENTRY' => 'arrival', 'EXIT' => 'departure'];
const MP_STATUS   = ['PENDING' => 'Waiting', 'ACCEPTED' => 'Accepted', 'REJECTED' => 'Rejected'];
const MP_MAX_ASKS = 2;          // the first ask and one more after a rejection (owner, 5 Dec 2026)
const MP_REASON_MIN = 10;

function mp_migrate() {
    static $doneAt = -1;
    if (function_exists('db_epoch')) { if ($doneAt === db_epoch()) return; $doneAt = db_epoch(); }
    $pk = function_exists('pk_clause') ? pk_clause() : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    db()->exec("CREATE TABLE IF NOT EXISTS punch_requests (
        id $pk, job_id INT, inspector_id INT, visit_date VARCHAR(10) DEFAULT '', kind VARCHAR(8) DEFAULT '',
        at_time VARCHAR(5) DEFAULT '', reason VARCHAR(500) DEFAULT '', status VARCHAR(10) DEFAULT 'PENDING',
        asked_by VARCHAR(150) DEFAULT '', asked_by_id INT NULL, asked_at VARCHAR(30) DEFAULT '',
        decided_by VARCHAR(150) DEFAULT '', decided_by_id INT NULL, decided_at VARCHAR(30) DEFAULT '',
        decide_reason VARCHAR(500) DEFAULT '', site_visit_id INT NULL)");
    try { db()->exec("CREATE INDEX ix_pr_job ON punch_requests (job_id)"); } catch (Throwable $e) {}
    try { db()->exec("CREATE INDEX ix_pr_status ON punch_requests (status)"); } catch (Throwable $e) {}
    //  The accepted punch keeps a pointer to its request, so the screens can say who approved it.
    if (function_exists('ensure_column')) ensure_column('site_visits', 'late_req_id', 'INT NULL');
}

//  How many days after the inspection day an engineer may still ask (Settings → Evidence review →
//  "Arriving and leaving"). Owner: "Configurable". The starting value is an example to change.
function mp_days_allowed() { return max(0, min(60, (int)setting_get('missed_punch_days', '3'))); }

function mp_kind_word($k) { return MP_KINDS[$k] ?? strtolower((string)$k); }
function mp_fd($d) { return function_exists('fdate') ? fdate($d) : $d; }

//  The site check-ins of one person on one day of one deputation: ['ENTRY' => 'HH:MM', 'EXIT' => 'HH:MM'].
function mp_day_punches($jobId, $inspectorId, $date) {
    $out = [];
    try {
        foreach (ops_all("SELECT kind, at FROM site_visits WHERE job_id=? AND (inspector_id=? OR inspector_id IS NULL) AND SUBSTR(at,1,10)=? ORDER BY at",
                         [(int)$jobId, (int)$inspectorId, (string)$date]) ?: [] as $v) {
            $k = (string)($v['kind'] ?? 'ENTRY');
            if (($k === 'ENTRY' || $k === 'EXIT') && !isset($out[$k])) $out[$k] = substr((string)$v['at'], 11, 5);
        }
    } catch (Throwable $e) {}
    return $out;
}

function mp_requests_for($jobId, $inspectorId = 0, $date = '', $kind = '') {
    mp_migrate();
    $w = 'job_id=?'; $a = [(int)$jobId];
    if ($inspectorId) { $w .= ' AND inspector_id=?'; $a[] = (int)$inspectorId; }
    if ($date !== '') { $w .= ' AND visit_date=?'; $a[] = $date; }
    if ($kind !== '') { $w .= ' AND kind=?'; $a[] = $kind; }
    return ops_all("SELECT * FROM punch_requests WHERE $w ORDER BY id", $a) ?: [];
}

//  The days and kinds this engineer may ask for on this deputation right now:
//  [['date' => …, 'kind' => 'ENTRY'|'EXIT', 'have' => [punches that day], 'asks' => n, 'last' => request|null]].
function mp_askable($job, $inspectorId, $today = null) {
    $today = $today ?: date('Y-m-d');
    if (!$job || !empty($job['closed_flag']) || (int)$inspectorId <= 0) return [];
    $days = function_exists('site_checkin_days') ? site_checkin_days($job, (int)$inspectorId) : [];
    $from = date('Y-m-d', strtotime($today . ' -' . mp_days_allowed() . ' day'));
    $out = [];
    foreach ($days as $d) {
        if ($d > $today || $d < $from) continue;
        $have = mp_day_punches((int)$job['id'], (int)$inspectorId, $d);
        foreach (['ENTRY', 'EXIT'] as $k) {
            if (isset($have[$k])) continue;
            //  Today, an arrival not yet punched is simply punched now — only a past day's is "missed".
            //  Today's departure is missed only once there is an arrival (else "Punch in first").
            if ($d === $today && ($k === 'ENTRY' || !isset($have['ENTRY']))) continue;
            $reqs = mp_requests_for((int)$job['id'], (int)$inspectorId, $d, $k);
            $last = $reqs ? end($reqs) : null;
            $out[] = ['date' => $d, 'kind' => $k, 'have' => $have, 'asks' => count($reqs), 'last' => $last];
        }
    }
    return $out;
}

//  '' when the engineer may ask for this day and kind now, else why not (one rule for the screen and the save).
function mp_ask_block($job, $inspectorId, $date, $kind, $time, $reason, $today = null) {
    $today = $today ?: date('Y-m-d');
    if (!isset(MP_KINDS[$kind])) return 'Say whether the arrival or the departure was missed.';
    if (!$job) return 'That ' . Tl('job') . ' could not be found.';
    if (!empty($job['closed_flag'])) return 'This ' . Tl('job') . ' is already closed.';
    if (!function_exists('site_checkin_is_assigned') || !site_checkin_is_assigned((int)$job['id'], (int)$inspectorId))
        return 'Only the ' . Tl('engineer') . ' who worked that day can ask to add a missed punch.';
    $ok = false;
    foreach (mp_askable($job, $inspectorId, $today) as $a) if ($a['date'] === $date && $a['kind'] === $kind) { $ok = $a; break; }
    if (!$ok) {
        $have = mp_day_punches((int)$job['id'], (int)$inspectorId, $date);
        if (isset($have[$kind])) return 'The ' . mp_kind_word($kind) . ' on ' . mp_fd($date) . ' is already recorded (' . $have[$kind] . ').';
        if ($date > $today) return 'A missed punch can be added only for a day that has passed.';
        if ($date < date('Y-m-d', strtotime($today . ' -' . mp_days_allowed() . ' day')))
            return 'A missed punch can be asked for up to ' . mp_days_allowed() . ' day(s) after the inspection day. After that, a manager closes the ' . Tl('job') . ' with a reason.';
        return mp_fd($date) . ' is not an inspection day of yours on this ' . Tl('job') . '.';
    }
    if ($ok['last'] && ($ok['last']['status'] ?? '') === 'PENDING')
        return 'You already asked to add this ' . mp_kind_word($kind) . ' — it is waiting for approval.';
    if ($ok['last'] && ($ok['last']['status'] ?? '') === 'ACCEPTED')
        return 'This ' . mp_kind_word($kind) . ' was already accepted.';
    if ($ok['asks'] >= MP_MAX_ASKS)
        return 'This ' . mp_kind_word($kind) . ' was rejected twice. Ask your manager to close the ' . Tl('job') . ' with a reason instead.';
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string)$time)) return 'Enter the actual time as hh:mm (for example 18:30).';
    if ($date === $today && $time > date('H:i')) return 'That time has not come yet today.';
    $have = $ok['have'];
    if ($kind === 'EXIT' && isset($have['ENTRY']) && $time <= $have['ENTRY']) return 'The departure must be after the arrival (' . $have['ENTRY'] . ').';
    if ($kind === 'ENTRY' && isset($have['EXIT']) && $time >= $have['EXIT']) return 'The arrival must be before the departure (' . $have['EXIT'] . ').';
    if (mb_strlen(trim((string)$reason)) < MP_REASON_MIN) return 'Say why it was missed (at least ' . MP_REASON_MIN . ' characters).';
    return '';
}

function mp_ask($job, $inspectorId, $date, $kind, $time, $reason) {
    mp_migrate();
    if (($why = mp_ask_block($job, $inspectorId, $date, $kind, $time, $reason)) !== '') return [0, $why];
    $u = current_user();
    db()->prepare("INSERT INTO punch_requests (job_id, inspector_id, visit_date, kind, at_time, reason, status, asked_by, asked_by_id, asked_at)
                   VALUES (?,?,?,?,?,?, 'PENDING', ?,?,?)")
        ->execute([(int)$job['id'], (int)$inspectorId, $date, $kind, $time, mb_substr(trim((string)$reason), 0, 500), user_name($u), (int)($u['id'] ?? 0) ?: null, date('c')]);
    $id = (int)db()->lastInsertId();
    if (function_exists('act_log'))
        try { act_log('JOB', (int)$job['id'], 'SYSTEM', 'Missed ' . mp_kind_word($kind) . ' asked by ' . user_name($u) . ' — ' . mp_fd($date) . ', ' . $time,
                      ['auto' => 1, 'body' => 'Reason: ' . trim((string)$reason)]); } catch (Throwable $e) {}
    return [$id, ''];
}

//  May the signed-in person accept or reject this request? The managers who may approve a close
//  without a check-in, within their office scope (or the engineer's own reporting manager) —
//  never the engineer themself (owner, 5 Dec 2026 — C).
function mp_can_decide($req, $job = null) {
    $job = $job ?: ops_one("SELECT * FROM jobs WHERE id=?", [(int)($req['job_id'] ?? 0)]);
    if (!$job) return false;
    $me = (int)(function_exists('my_inspector_id') ? (my_inspector_id() ?: 0) : 0);
    if ($me && $me === (int)($req['inspector_id'] ?? 0)) return false;
    if (!function_exists('can_close_attendance_missing') || !can_close_attendance_missing($job)) return false;
    if (function_exists('is_master') && is_master()) return true;
    $uid = (int)(current_user()['id'] ?? 0);
    $rm = (int)ops_val("SELECT reports_to_id FROM inspectors WHERE id=?", [(int)($req['inspector_id'] ?? 0)]);
    if ($rm && $rm === $uid) return true;
    return !function_exists('scope_allows') || scope_allows($job['executing_office_id'] ?? null, $job['sbu'] ?? null);
}

//  Accept: the punch is written as a site check-in marked "entered later"; reject: the reason is kept.
function mp_decide($reqId, $accept, $why = '') {
    mp_migrate();
    $r = ops_one("SELECT * FROM punch_requests WHERE id=?", [(int)$reqId]);
    if (!$r) return 'That request could not be found.';
    if (($r['status'] ?? '') !== 'PENDING') return 'This request was already ' . strtolower(MP_STATUS[$r['status']] ?? $r['status']) . '.';
    $job = ops_one("SELECT * FROM jobs WHERE id=?", [(int)$r['job_id']]);
    if (!mp_can_decide($r, $job)) return 'You cannot decide this request' . ((int)(my_inspector_id() ?: 0) === (int)$r['inspector_id'] ? ' — it is your own.' : '.');
    $u = current_user(); $who = user_name($u); $now = date('c');
    if (!$accept) {
        if (mb_strlen(trim((string)$why)) < 5) return 'Say why it is rejected — the ' . Tl('engineer') . ' will see it.';
        db()->prepare("UPDATE punch_requests SET status='REJECTED', decided_by=?, decided_by_id=?, decided_at=?, decide_reason=? WHERE id=? AND status='PENDING'")
            ->execute([$who, (int)($u['id'] ?? 0) ?: null, $now, mb_substr(trim((string)$why), 0, 500), (int)$r['id']]);
        if (function_exists('act_log'))
            try { act_log('JOB', (int)$r['job_id'], 'SYSTEM', 'Missed ' . mp_kind_word($r['kind']) . ' of ' . mp_fd($r['visit_date']) . ' rejected by ' . $who,
                          ['auto' => 1, 'body' => 'Reason: ' . trim((string)$why)]); } catch (Throwable $e) {}
        return '';
    }
    //  The same day may meanwhile have been punched (e.g. today's arrival) — then nothing is added twice.
    $have = mp_day_punches((int)$r['job_id'], (int)$r['inspector_id'], $r['visit_date']);
    if (isset($have[$r['kind']])) return 'The ' . mp_kind_word($r['kind']) . ' on ' . mp_fd($r['visit_date']) . ' is already recorded (' . $have[$r['kind']] . '). Reject this request instead.';
    $at = $r['visit_date'] . 'T' . $r['at_time'] . ':00' . date('P', strtotime($r['visit_date'] . ' ' . $r['at_time']));
    db()->prepare("INSERT INTO site_visits (job_id, inspector_id, kind, at, flags, note, by_user, created_at, late_req_id) VALUES (?,?,?,?,?,?,?,?,?)")
        ->execute([(int)$r['job_id'], (int)$r['inspector_id'], $r['kind'], $at, 'LATE_ENTRY', mb_substr((string)$r['reason'], 0, 400),
                   (string)$r['asked_by'], $now, (int)$r['id']]);
    $svId = (int)db()->lastInsertId();
    //  Combined visit (owner, 6 Dec 2026): one arrival / departure counts for every call of the visit
    //  that was the engineer's that day — the accepted punch too, marked "entered later" on each.
    if (function_exists('visit_punch_fanout')) { try { visit_punch_fanout((int)$r['job_id'], (int)$r['inspector_id'], (string)$r['kind'], $svId); } catch (Throwable $e) {} }
    db()->prepare("UPDATE punch_requests SET status='ACCEPTED', decided_by=?, decided_by_id=?, decided_at=?, site_visit_id=? WHERE id=? AND status='PENDING'")
        ->execute([$who, (int)($u['id'] ?? 0) ?: null, $now, $svId, (int)$r['id']]);
    if (function_exists('act_log'))
        try { act_log('JOB', (int)$r['job_id'], 'SYSTEM', 'Missed ' . mp_kind_word($r['kind']) . ' of ' . mp_fd($r['visit_date']) . ' (' . $r['at_time'] . ') accepted by ' . $who,
                      ['auto' => 1, 'body' => 'Entered later — not recorded on site. Asked by ' . $r['asked_by'] . ': ' . $r['reason']]); } catch (Throwable $e) {}
    return '';
}

//  The requests the signed-in person may decide (the dashboard count and the list).
function mp_waiting_for_me() {
    mp_migrate();
    $out = [];
    try {
        foreach (ops_all("SELECT p.*, j.job_code, j.call_id, j.executing_office_id, j.sbu, j.inspector_id job_insp, i.name engineer,
                                 c.call_code, bp.legal_name client_name, bp.display_name client_disp, v.legal_name vendor_name
                          FROM punch_requests p JOIN jobs j ON j.id=p.job_id
                          LEFT JOIN inspectors i ON i.id=p.inspector_id
                          LEFT JOIN calls c ON c.id=j.call_id
                          LEFT JOIN business_partners bp ON bp.id=c.client_id
                          LEFT JOIN business_partners v ON v.id=c.vendor_id
                          WHERE p.status='PENDING' ORDER BY p.id") ?: [] as $r) {
            if (mp_can_decide($r)) { $r['have'] = mp_day_punches((int)$r['job_id'], (int)$r['inspector_id'], $r['visit_date']); $out[] = $r; }
        }
    } catch (Throwable $e) {}
    return $out;
}

//  Pending requests on a deputation — the close waits for them (picture: "While waiting").
function mp_close_block($job) {
    if (!$job) return '';
    mp_migrate();
    $p = ops_all("SELECT * FROM punch_requests WHERE job_id=? AND status='PENDING' ORDER BY id", [(int)$job['id']]) ?: [];
    if (!$p) return '';
    $bits = array_map(fn($r) => 'missed ' . mp_kind_word($r['kind']) . ' of ' . mp_fd($r['visit_date']), $p);
    return 'This ' . Tl('job') . ' cannot be closed yet: ' . implode(', ', $bits) . ' ' . (count($p) > 1 ? 'are' : 'is')
         . ' waiting for a manager to accept or reject ' . (count($p) > 1 ? 'them' : 'it') . ' (Missed punches to approve).';
}

//  "Entered later — approved by X on date" for a site check-in row, '' for a real one.
function mp_visit_label($v) {
    if (empty($v['late_req_id'])) return '';
    $r = ops_one("SELECT decided_by, decided_at FROM punch_requests WHERE id=?", [(int)$v['late_req_id']]);
    return 'Entered later — approved by ' . (string)($r['decided_by'] ?? '') . (!empty($r['decided_at']) ? ', ' . mp_fd(substr((string)$r['decided_at'], 0, 10)) : '');
}

// ---- The screen actions -------------------------------------------------------------------------
//  POST /missed-punch  (do=ask | accept | reject)   ·   GET /missed-punches  (the list behind the count)
function ops_missed_punch($route, $method) {
    mp_migrate();
    if ($route === 'missed-punches') {
        $rows = mp_waiting_for_me();
        view('ops/missed_punches', ['rows' => $rows]);
        return true;
    }
    if ($method !== 'POST') { redirect('/missed-punches'); }
    $do = (string)($_POST['do'] ?? '');
    if ($do === 'ask') {
        $jobId = (int)($_POST['job_id'] ?? 0);
        $job = ops_one("SELECT * FROM jobs WHERE id=?", [$jobId]);
        $insp = function_exists('punch_user_inspector_id') ? (int)punch_user_inspector_id() : (int)(my_inspector_id() ?: 0);
        [$id, $why] = mp_ask($job, $insp, (string)($_POST['date'] ?? ''), strtoupper((string)($_POST['kind'] ?? '')),
                             trim((string)($_POST['time'] ?? '')), (string)($_POST['reason'] ?? ''));
        flash($why !== '' ? $why : 'Sent for approval. Your manager sees it under "Missed punches to approve".', $why !== '' ? 'error' : 'success');
        redirect('/job?id=' . $jobId . '#checkin');
    }
    if ($do === 'accept' || $do === 'reject') {
        $why = mp_decide((int)($_POST['id'] ?? 0), $do === 'accept', (string)($_POST['why'] ?? ''));
        flash($why !== '' ? $why : ($do === 'accept' ? 'Accepted — added to the ' . Tl('job') . ' as "entered later".' : 'Rejected — the ' . Tl('engineer') . ' sees your reason.'), $why !== '' ? 'error' : 'success');
        redirect((string)($_POST['back'] ?? '') === 'job' ? '/job?id=' . (int)($_POST['job_id'] ?? 0) . '#checkin' : '/missed-punches');
    }
    redirect('/missed-punches');
}
