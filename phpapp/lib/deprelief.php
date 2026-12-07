<?php
// ============================================================================
//  PERSON LEAVING A LONG-TERM DEPUTATION — reliever or replacement (owner, 7 Dec 2026)
//
//    "If during long term deputation if any person is leaving or reliever is to be
//     deputed same shall be available on Recruitment and Operations respectively.
//     But new recruitment shall be by permission of the manager or person managing
//     that deputation."
//
//  Answers (7 Dec 2026): the deputation's manager is the coordinator named on the
//  call OR the reporting manager of the person who raised it — either one's OK is
//  enough, and nobody decides their own request. That OK is the only approval: the
//  workspace's general hiring chain is not run for these replacements.
//
//  REUSE GATE (CLAUDE.md, 17 Nov 2026) — what is reused and what is new:
//    · the deputation           = the existing Resident / site posting job (lib/pdso.php)
//    · "Replacement required"   = the existing deputation status REPLACEMENT_REQ
//    · the replacement hire     = the existing hiring request, type REPLACEMENT, with the
//                                 leaver, last day and reason it already records
//                                 (hiring request → requisition → candidates → offer)
//    · a reliever put on        = the existing site / rotation history (dep_site_history,
//                                 kind RELIEVER); the engineer is changed on the job with the
//                                 existing re-assign step
//    · the decision writer      = hreq_apply_decision(), the one writer of a hiring decision
//    NEW: dep_relief — one row per "person leaving" on a deputation. No existing record holds
//    who is leaving, which way it will be covered and how far that has got; the status alone
//    (REPLACEMENT_REQ) says only that something is wrong. Lifecycle OPEN → COVERED / CANCELLED
//    (docs/03-object-lifecycles.md, "Person leaving a deputation").
//
//  RIGHTS (docs/02-permission-matrix.md): raising, covering and cancelling ask the existing
//  "Edit jobs" tick (mod.jobs.edit) on a deputation the person can see. Deciding a
//  replacement asks WHO you are for that deputation (its coordinator / the raiser's manager),
//  not a tick and not a job title. No new permission.
// ============================================================================

const DEP_RELIEF_MODES = [
    'RELIEVER' => 'Reliever from our own team',
    'RECRUIT'  => 'Recruit a new person',
];
const DEP_RELIEF_STATUS = ['OPEN' => 'Open', 'COVERED' => 'Covered', 'CANCELLED' => 'Cancelled'];

function dep_relief_migrate() {
    static $doneAt = -1; $ep = function_exists('db_epoch') ? db_epoch() : 0; if ($doneAt === $ep) return; $doneAt = $ep;
    $pk = function_exists('pk_clause') ? pk_clause() : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    try {
        db()->exec("CREATE TABLE IF NOT EXISTS dep_relief (
            id $pk, job_id INT NOT NULL, leaving_inspector_id INT NULL, last_day VARCHAR(10) DEFAULT '',
            reason VARCHAR(30) DEFAULT '', note VARCHAR(500) DEFAULT '', mode VARCHAR(12) DEFAULT 'RELIEVER',
            status VARCHAR(12) DEFAULT 'OPEN', hiring_request_id INT NULL, reliever_inspector_id INT NULL,
            covered_from VARCHAR(10) DEFAULT '', created_by_id INT NULL, created_by VARCHAR(120) DEFAULT '',
            created_at VARCHAR(30) DEFAULT '', closed_by VARCHAR(120) DEFAULT '', closed_at VARCHAR(30) DEFAULT '',
            close_note VARCHAR(500) DEFAULT '')");
    } catch (Throwable $e) { /* never break a page load */ }
}

function dep_relief_who() {
    $u = function_exists('current_user') ? current_user() : null;
    if (!$u) return 'system';
    $n = trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? ''));
    return $n !== '' ? $n : (string)($u['username'] ?? 'system');
}
function dep_relief_reasons() {
    return function_exists('hreq_leaver_reasons') ? hreq_leaver_reasons() : ['RESIGNED' => 'Resigned', 'CONTRACT_ENDED' => 'Contract ended', 'OTHER' => 'Other'];
}

// The deputation (job + call), only when it is a Resident / site posting AND the signed-in
// person's office rule lets them see it — the same office rule as the Projects list.
function dep_relief_job($jobId) {
    $jobId = (int)$jobId; if ($jobId <= 0) return null;
    $w = 'j.id=?'; $a = [$jobId];
    if (function_exists('call_office_clause')) {
        [$sw, $sa] = call_office_clause('COALESCE(j.executing_office_id, c.executing_office_id, c.ibo_office_id)',
                                        'COALESCE(j.contracting_office_id, c.contracting_office_id, c.ibo_office_id)');
        $w .= ' AND ' . $sw; $a = array_merge($a, $sa);
    }
    $row = ops_one("SELECT j.*, c.client_id, c.coordinator_id call_coordinator_id, c.call_code, c.inspection_type call_type,
                           COALESCE(j.executing_office_id, c.executing_office_id, c.ibo_office_id) run_office_id,
                           COALESCE(NULLIF(bp.display_name,''), bp.legal_name) client_name
                    FROM jobs j LEFT JOIN calls c ON c.id=j.call_id LEFT JOIN business_partners bp ON bp.id=c.client_id
                    WHERE $w", $a);
    if (!$row) return null;
    $isDep = function_exists('pdso_is_deputation') && pdso_is_deputation($row, ['inspection_type' => $row['call_type'] ?? '']);
    return $isDep ? $row : null;
}

// May the signed-in person raise / cover / cancel on this deputation? The Edit jobs tick.
function dep_relief_can_act($jobOrId) {
    if (function_exists('pdso_enabled') && !pdso_enabled()) return false;
    if (!function_exists('can') || !can('mod.jobs.edit')) return false;
    $job = is_array($jobOrId) ? $jobOrId : dep_relief_job($jobOrId);
    return (bool)$job;
}

function dep_relief_get($id) {
    dep_relief_migrate();
    return ops_one("SELECT * FROM dep_relief WHERE id=?", [(int)$id]) ?: null;
}
function dep_relief_for_hreq($hreqId) {
    if ((int)$hreqId <= 0) return null;
    dep_relief_migrate();
    try { return ops_one("SELECT * FROM dep_relief WHERE hiring_request_id=? ORDER BY id DESC LIMIT 1", [(int)$hreqId]) ?: null; }
    catch (Throwable $e) { return null; }
}

// WHO MAY GIVE THE OK: the coordinator named on the call, and the reporting manager of the
// person who raised it. The raiser is never on the list (nobody decides their own request).
// Returns [user_id => why].
function dep_relief_deciders(array $relief) {
    $out = [];
    $job = ops_one("SELECT j.id, c.coordinator_id FROM jobs j LEFT JOIN calls c ON c.id=j.call_id WHERE j.id=?", [(int)$relief['job_id']]);
    $coord = (int)($job['coordinator_id'] ?? 0);
    if ($coord) $out[$coord] = 'coordinator of this deputation';
    $raiser = (int)($relief['created_by_id'] ?? 0);
    if ($raiser && function_exists('reporting_manager_at') && ($m = (int)(reporting_manager_at($raiser, 1) ?: 0)))
        $out[$m] = isset($out[$m]) ? $out[$m] . ' and reporting manager of the person who raised it' : 'reporting manager of the person who raised it';
    unset($out[$raiser]);
    foreach (array_keys($out) as $uid) {
        $u = ops_one("SELECT is_active FROM users WHERE id=?", [$uid]);
        if (!$u || (int)$u['is_active'] !== 1) unset($out[$uid]);
    }
    return $out;
}
function dep_relief_decider_names(array $relief) {
    $names = [];
    foreach (dep_relief_deciders($relief) as $uid => $why) {
        $u = ops_one("SELECT first_name, last_name, username FROM users WHERE id=?", [$uid]);
        if ($u) $names[] = (trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? '')) ?: $u['username']) . ' (' . $why . ')';
    }
    return $names;
}
function dep_relief_may_decide(array $relief) {
    $me = function_exists('current_user') ? (int)(current_user()['id'] ?? 0) : 0;
    return $me > 0 && isset(dep_relief_deciders($relief)[$me]);
}

// ---- Raise ---------------------------------------------------------------------
//  $post: leaving_inspector_id, last_day (Y-m-d), reason, mode (RELIEVER|RECRUIT), note.
//  Returns [ok, message, relief_id].
function dep_relief_raise($jobId, array $post) {
    dep_relief_migrate();
    $job = dep_relief_job($jobId);
    if (!$job) return [false, 'This is not a long-term deputation you can see.', 0];
    if (!dep_relief_can_act($job)) return [false, 'You need the "Edit jobs" tick to record a person leaving.', 0];
    if ((int)($job['closed_flag'] ?? 0) === 1) return [false, 'This deputation is closed.', 0];
    $who = (int)($post['leaving_inspector_id'] ?? 0);
    if ($who <= 0) return [false, 'Choose who is leaving.', 0];
    $p = ops_one("SELECT id, name, designation FROM inspectors WHERE id=?", [$who]);
    if (!$p) return [false, 'That person is not in the team register.', 0];
    $day = substr(trim((string)($post['last_day'] ?? '')), 0, 10);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) || strtotime($day) === false) return [false, 'Enter the last working day on this deputation.', 0];
    $reason = strtoupper(trim((string)($post['reason'] ?? '')));
    if (!isset(dep_relief_reasons()[$reason])) return [false, 'Choose why the person is leaving.', 0];
    $mode = strtoupper(trim((string)($post['mode'] ?? '')));
    if (!isset(DEP_RELIEF_MODES[$mode])) return [false, 'Choose how the place will be filled: a reliever from our team, or recruit a new person.', 0];
    $note = substr(trim((string)($post['note'] ?? '')), 0, 500);
    if (ops_val("SELECT id FROM dep_relief WHERE job_id=? AND leaving_inspector_id=? AND status='OPEN'", [(int)$job['id'], $who]))
        return [false, $p['name'] . ' is already recorded as leaving this deputation.', 0];

    $u = function_exists('current_user') ? current_user() : null;
    db()->prepare("INSERT INTO dep_relief (job_id, leaving_inspector_id, last_day, reason, note, mode, status, created_by_id, created_by, created_at)
                   VALUES (?,?,?,?,?,?,'OPEN',?,?,?)")
        ->execute([(int)$job['id'], $who, $day, $reason, $note, $mode, (int)($u['id'] ?? 0) ?: null, dep_relief_who(), date('c')]);
    $rid = (int)db()->lastInsertId();
    $line = $p['name'] . ' leaving on ' . date('d M Y', strtotime($day)) . ' (' . dep_relief_reasons()[$reason] . ') — ' . DEP_RELIEF_MODES[$mode];
    if (function_exists('pdso_set_status')) pdso_set_status((int)$job['id'], 'REPLACEMENT_REQ', $line);
    if (function_exists('act_log')) try { act_log('JOB', (int)$job['id'], 'SYSTEM', 'Person leaving: ' . $line); } catch (Throwable $e) {}

    if ($mode !== 'RECRUIT') return [true, 'Recorded. It is in Operations → Projects under "Reliever needed" until a reliever is put on.', $rid];

    // RECRUIT — a replacement hiring request, filled from the deputation, sent to the
    // deputation's manager. It reaches Recruitment only once that manager approves.
    if (!function_exists('hreq_raise_for_deputation')) return [true, 'Recorded, but hiring requests are not available in this workspace.', $rid];
    $title = trim((string)($p['designation'] ?? '')) !== '' ? $p['designation'] : 'Replacement engineer';
    [$ok, $msg, $hid] = hreq_raise_for_deputation([
        'job_title' => $title . ' — replacement for ' . $p['name'],
        'designation' => (string)($p['designation'] ?? ''),
        'quantity' => 1,
        'office_id' => (int)($job['run_office_id'] ?? 0) ?: '',
        'client_id' => (int)($job['client_id'] ?? 0) ?: '',
        'work_location' => (string)($job['dep_site'] ?? ''),
        'project_ref' => (string)($job['job_code'] ?? ''),
        'required_by' => $day,
        'request_type' => 'REPLACEMENT',
        'replacing_inspector_id' => $who,
        'replacing_last_working_day' => $day,
        'replacing_reason' => $reason,
        'replacement_justification' => $note,
        'reason' => 'Long-term deputation ' . $job['job_code'] . ($job['client_name'] ? ' at ' . $job['client_name'] : '') . ': ' . $p['name'] . ' is leaving on ' . date('d M Y', strtotime($day)) . '.',
        'approval_required' => 1,
    ], function ($newId) use ($rid) {
        db()->prepare("UPDATE dep_relief SET hiring_request_id=? WHERE id=?")->execute([(int)$newId, $rid]);
    });
    if (!$ok) {
        //  Keep the record honest: the person IS leaving; only the request failed.
        db()->prepare("UPDATE dep_relief SET mode='RELIEVER', close_note=? WHERE id=?")->execute(['Hiring request not created: ' . $msg, $rid]);
        return [false, 'The person leaving is recorded, but the replacement request could not be made: ' . $msg, $rid];
    }
    $rel = dep_relief_get($rid);
    $names = dep_relief_decider_names($rel);
    dep_relief_mail_deciders($rel, $job, $p);
    return [true, $names
        ? 'Recorded. The replacement goes to Recruitment once ' . implode(' or ', $names) . ' approves it.'
        : 'Recorded — but nobody can approve the replacement yet: name a coordinator on the call, or give the person who raised it a reporting manager.', $rid];
}

function dep_relief_mail_deciders(array $rel, array $job, array $p) {
    if (!function_exists('ops_mail')) return;
    $to = [];
    foreach (array_keys(dep_relief_deciders($rel)) as $uid) {
        $e = (string)(ops_val("SELECT email FROM users WHERE id=?", [$uid]) ?: '');
        if ($e !== '') $to[] = $e;
    }
    if (!$to) return;
    $body = "A replacement hire waits for your OK.\n\nDeputation: " . $job['job_code'] . ($job['client_name'] ? ' — ' . $job['client_name'] : '')
          . "\nLeaving: " . $p['name'] . ' on ' . date('d M Y', strtotime((string)$rel['last_day']))
          . "\nRaised by: " . $rel['created_by'] . "\n\nOpen Approvals in the system to approve or refuse. Recruitment starts only after your OK.\n\n"
          . (function_exists('app_name') ? app_name() : '');
    try { ops_mail(implode(',', $to), 'Replacement for ' . $p['name'] . ' — your OK is needed', $body, '', 'dep_relief'); } catch (Throwable $e) {}
}

// ---- Decide (the deputation's manager) ------------------------------------------
function dep_relief_decide($id, $approve, $note = '') {
    $rel = dep_relief_get($id);
    if (!$rel || (int)$rel['hiring_request_id'] <= 0) return [false, 'That replacement request no longer exists.'];
    if ($rel['status'] !== 'OPEN') return [false, 'This person-leaving record is already ' . strtolower(DEP_RELIEF_STATUS[$rel['status']] ?? $rel['status']) . '.'];
    if (!dep_relief_may_decide($rel))
        return [false, 'Only the coordinator of this deputation or the reporting manager of the person who raised it may decide — and not the person who raised it.'];
    $note = trim((string)$note);
    if (!$approve && $note === '') return [false, 'Say why you are refusing — the person who raised it reads it.'];
    if (!function_exists('hreq_decide_for_deputation')) return [false, 'Hiring requests are not available here.'];
    [$ok, $msg] = hreq_decide_for_deputation((int)$rel['hiring_request_id'], $approve, $note);
    if (!$ok) return [false, $msg];
    if (function_exists('act_log')) try {
        act_log('JOB', (int)$rel['job_id'], 'SYSTEM', 'Replacement hire ' . ($approve ? 'approved' : 'refused') . ' by ' . dep_relief_who() . ($note !== '' ? ': ' . $note : ''));
    } catch (Throwable $e) {}
    return [true, $approve ? 'Approved — the replacement is now on Recruitment.' : 'Refused. Operations can put a reliever from our own team on instead.'];
}

// ---- Cover (a reliever / the new person is on the deputation) --------------------
function dep_relief_cover($id, $relieverId, $from, $note = '') {
    $rel = dep_relief_get($id);
    if (!$rel) return [false, 'That record no longer exists.'];
    $job = dep_relief_job((int)$rel['job_id']);
    if (!$job || !dep_relief_can_act($job)) return [false, 'You need the "Edit jobs" tick on this deputation.'];
    if ($rel['status'] !== 'OPEN') return [false, 'This record is already ' . strtolower($rel['status']) . '.'];
    $p = ops_one("SELECT id, name FROM inspectors WHERE id=?", [(int)$relieverId]);
    if (!$p) return [false, 'Choose who is taking over.'];
    if ((int)$p['id'] === (int)$rel['leaving_inspector_id']) return [false, 'The person taking over cannot be the person who is leaving.'];
    $from = substr(trim((string)$from), 0, 10);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) return [false, 'Enter the date they take over.'];
    db()->prepare("UPDATE dep_relief SET status='COVERED', reliever_inspector_id=?, covered_from=?, closed_by=?, closed_at=?, close_note=? WHERE id=?")
        ->execute([(int)$p['id'], $from, dep_relief_who(), date('c'), substr(trim((string)$note), 0, 500), (int)$id]);
    try {
        db()->prepare("INSERT INTO dep_site_history (job_id,inspector_id,site,location,from_date,to_date,reason,kind,created_by,created_at) VALUES (?,?,?,?,?,?,?,?,?,?)")
            ->execute([(int)$rel['job_id'], (int)$p['id'], (string)($job['dep_site'] ?? ''), '', $from, '', 'Took over from ' . (ops_val("SELECT name FROM inspectors WHERE id=?", [(int)$rel['leaving_inspector_id']]) ?: '—'), 'RELIEVER', dep_relief_who(), date('c')]);
    } catch (Throwable $e) {}
    dep_relief_restore_status((int)$rel['job_id'], 'Covered: ' . $p['name'] . ' from ' . date('d M Y', strtotime($from)));
    if (function_exists('act_log')) try { act_log('JOB', (int)$rel['job_id'], 'SYSTEM', 'Person leaving covered — ' . $p['name'] . ' takes over from ' . date('d M Y', strtotime($from))); } catch (Throwable $e) {}
    $still = (int)($job['inspector_id'] ?? 0) === (int)$rel['leaving_inspector_id'];
    return [true, 'Marked covered.' . ($still ? ' Remember to change the engineer on the job itself (Re-assign on the job page).' : '')];
}

// ---- Cancel (the person is not leaving after all) --------------------------------
function dep_relief_cancel($id, $why) {
    $rel = dep_relief_get($id);
    if (!$rel) return [false, 'That record no longer exists.'];
    $job = dep_relief_job((int)$rel['job_id']);
    if (!$job || !dep_relief_can_act($job)) return [false, 'You need the "Edit jobs" tick on this deputation.'];
    if ($rel['status'] !== 'OPEN') return [false, 'This record is already ' . strtolower($rel['status']) . '.'];
    $why = trim((string)$why);
    if ($why === '') return [false, 'Say why it is cancelled.'];
    $hid = (int)$rel['hiring_request_id'];
    if ($hid > 0 && function_exists('hreq_cancel_for_deputation')) {
        [$ok, $msg] = hreq_cancel_for_deputation($hid, 'Person leaving cancelled on deputation ' . $job['job_code'] . ': ' . $why);
        if (!$ok) return [false, $msg];
    }
    db()->prepare("UPDATE dep_relief SET status='CANCELLED', closed_by=?, closed_at=?, close_note=? WHERE id=?")
        ->execute([dep_relief_who(), date('c'), substr($why, 0, 500), (int)$id]);
    dep_relief_restore_status((int)$rel['job_id'], 'Person leaving cancelled: ' . $why);
    if (function_exists('act_log')) try { act_log('JOB', (int)$rel['job_id'], 'SYSTEM', 'Person leaving cancelled: ' . $why); } catch (Throwable $e) {}
    return [true, 'Cancelled.' . ($hid ? ' The replacement request is withdrawn from Recruitment.' : '')];
}

// Back to Active once nothing else is open — only from the status this module set.
function dep_relief_restore_status($jobId, $why) {
    if (!function_exists('pdso_set_status') || !function_exists('pdso_status_of')) return;
    if (pdso_status_of($jobId) !== 'REPLACEMENT_REQ') return;
    if ((int)ops_val("SELECT COUNT(*) FROM dep_relief WHERE job_id=? AND status='OPEN'", [(int)$jobId]) > 0) return;
    pdso_set_status((int)$jobId, 'ACTIVE', $why);
}

// ---- Readers ---------------------------------------------------------------------
//  Every record of one deputation, newest first, with names and the request's state.
function dep_relief_rows_for_job($jobId) {
    dep_relief_migrate();
    return dep_relief_decorate(ops_all("SELECT * FROM dep_relief WHERE job_id=? ORDER BY id DESC", [(int)$jobId]) ?: []);
}
//  OPEN records on the deputations this person can see (Operations → Projects).
function dep_relief_open_rows() {
    dep_relief_migrate();
    $w = "r.status='OPEN'"; $a = [];
    if (function_exists('call_office_clause')) {
        [$sw, $sa] = call_office_clause('COALESCE(j.executing_office_id, c.executing_office_id, c.ibo_office_id)',
                                        'COALESCE(j.contracting_office_id, c.contracting_office_id, c.ibo_office_id)');
        $w .= ' AND ' . $sw; $a = $sa;
    }
    try {
        return dep_relief_decorate(ops_all("SELECT r.* FROM dep_relief r JOIN jobs j ON j.id=r.job_id LEFT JOIN calls c ON c.id=j.call_id
                                            WHERE $w ORDER BY r.last_day, r.id", $a) ?: []);
    } catch (Throwable $e) { return []; }
}
function dep_relief_decorate(array $rows) {
    foreach ($rows as &$r) {
        $r['leaving_name'] = (string)(ops_val("SELECT name FROM inspectors WHERE id=?", [(int)$r['leaving_inspector_id']]) ?: '—');
        $r['reliever_name'] = (int)$r['reliever_inspector_id'] ? (string)(ops_val("SELECT name FROM inspectors WHERE id=?", [(int)$r['reliever_inspector_id']]) ?: '') : '';
        $j = ops_one("SELECT j.job_code, j.dep_site, COALESCE(NULLIF(bp.display_name,''), bp.legal_name) client_name
                      FROM jobs j LEFT JOIN calls c ON c.id=j.call_id LEFT JOIN business_partners bp ON bp.id=c.client_id WHERE j.id=?", [(int)$r['job_id']]) ?: [];
        $r['job_code'] = (string)($j['job_code'] ?? ''); $r['client_name'] = (string)($j['client_name'] ?? ''); $r['dep_site'] = (string)($j['dep_site'] ?? '');
        $r['hreq'] = (int)$r['hiring_request_id'] && function_exists('hreq_brief') ? hreq_brief((int)$r['hiring_request_id']) : null;
        $r['stage'] = dep_relief_stage($r);
    }
    unset($r);
    return $rows;
}
//  One plain sentence for where a record has got to.
function dep_relief_stage(array $r) {
    if ($r['status'] === 'COVERED') return ['Covered by ' . ($r['reliever_name'] ?: '—') . ' from ' . ($r['covered_from'] ? date('d M Y', strtotime($r['covered_from'])) : '—'), 'p-ok'];
    if ($r['status'] === 'CANCELLED') return ['Cancelled', 'p-mut'];
    if ($r['mode'] === 'RELIEVER') return ['Reliever needed', 'p-warn'];
    $st = strtoupper((string)($r['hreq']['status'] ?? ''));
    if ($st === 'SUBMITTED' || $st === 'UNDER_REVIEW' || $st === 'DRAFT') return ['Waiting for the deputation manager\'s OK', 'p-warn'];
    if ($st === 'REJECTED') return ['Replacement refused — put a reliever on, or cancel', 'p-bad'];
    if ($st === 'APPROVED') {
        $req = function_exists('hreq_requisitions') ? count(hreq_requisitions((int)$r['hiring_request_id'])) : 0;
        return [$req ? 'Recruitment is sourcing' : 'Approved — with Recruitment', 'p-info'];
    }
    return ['Recruit a new person', 'p-info'];
}

//  Approvals inbox: replacements waiting on THIS person.
function dep_relief_waiting_on_me() {
    $me = function_exists('current_user') ? (int)(current_user()['id'] ?? 0) : 0;
    if (!$me || !function_exists('hreq_brief')) return [];
    dep_relief_migrate();
    try { $rows = ops_all("SELECT * FROM dep_relief WHERE status='OPEN' AND mode='RECRUIT' AND hiring_request_id IS NOT NULL ORDER BY last_day") ?: []; }
    catch (Throwable $e) { return []; }
    $rows = array_values(array_filter($rows, function ($r) use ($me) {
        $h = hreq_brief((int)$r['hiring_request_id']);
        return $h && in_array(strtoupper((string)$h['status']), ['SUBMITTED', 'UNDER_REVIEW'], true) && isset(dep_relief_deciders($r)[$me]);
    }));
    return dep_relief_decorate($rows);
}

//  Recruitment's Today list: replacements APPROVED by the deputation's manager and not yet
//  turned into a requisition, in the recruiter's own offices (the request layer's own scope rule).
function dep_relief_for_recruitment($limit = 6) {
    if (!function_exists('hreq_brief')) return [];
    dep_relief_migrate();
    try { $rows = ops_all("SELECT * FROM dep_relief WHERE status='OPEN' AND mode='RECRUIT' AND hiring_request_id IS NOT NULL ORDER BY last_day") ?: []; }
    catch (Throwable $e) { return []; }
    $out = [];
    foreach ($rows as $r) {
        $h = hreq_brief((int)$r['hiring_request_id']);
        if (!$h || strtoupper((string)$h['status']) !== 'APPROVED') continue;
        if (function_exists('hreq_in_scope') && !hreq_in_scope($h)) continue;
        if (function_exists('hreq_requisitions') && hreq_requisitions((int)$h['id'])) continue;
        $out[] = $r + ['req_no' => $h['req_no'], 'job_title' => $h['job_title']];
        if (count($out) >= max(1, (int)$limit)) break;
    }
    return dep_relief_decorate($out);
}

// ---- Routes ------------------------------------------------------------------------
//  dep-relief-raise / dep-relief-decide / dep-relief-cover / dep-relief-cancel (POST).
function ops_dep_relief($route, $method) {
    if ($method !== 'POST') redirect('/deputations');
    if (!csrf_ok($_POST['_csrf'] ?? '')) { flash('That form had expired — please try again.', 'error'); redirect('/deputations'); }
    dep_relief_migrate();
    $back = (string)($_POST['back'] ?? '');
    $go = function ($jobId) use ($back) {
        if ($back === 'approvals') redirect('/approvals');
        if ($back === 'job' && $jobId) redirect('/job?id=' . (int)$jobId . '#relief');
        redirect('/deputations#relief');
    };
    if ($route === 'dep-relief-raise') {
        $jobId = (int)($_POST['job_id'] ?? 0);
        [$ok, $msg] = dep_relief_raise($jobId, $_POST);
        flash($msg, $ok ? 'success' : 'error'); $go($jobId);
    }
    $rel = dep_relief_get((int)($_POST['id'] ?? 0));
    if (!$rel) { flash('That record no longer exists.', 'error'); $go(0); }
    if ($route === 'dep-relief-decide') {
        [$ok, $msg] = dep_relief_decide((int)$rel['id'], ($_POST['decision'] ?? '') === 'approve', (string)($_POST['note'] ?? ''));
    } elseif ($route === 'dep-relief-cover') {
        [$ok, $msg] = dep_relief_cover((int)$rel['id'], (int)($_POST['reliever_inspector_id'] ?? 0), (string)($_POST['covered_from'] ?? ''), (string)($_POST['note'] ?? ''));
    } elseif ($route === 'dep-relief-cancel') {
        [$ok, $msg] = dep_relief_cancel((int)$rel['id'], (string)($_POST['why'] ?? ''));
    } else { $ok = false; $msg = 'Unknown action.'; }
    flash($msg, $ok ? 'success' : 'error'); $go((int)$rel['job_id']);
}
