<?php
// ============================================================================
//  The client accepts or rejects the report
//
//  Until now a report was issued and that was the end of it, as far as the
//  software was concerned. What the client thought of it happened entirely in
//  e-mail: "please revise section 4", "we cannot accept this", "approved,
//  release the material". None of it reached the system, so:
//
//   - nobody could answer "which reports are sitting unanswered at a client?"
//   - a rejection had nowhere to land, and so became somebody's inbox
//   - re-issues happened with no record of what prompted them
//   - the turnaround measured internally stopped at issue, which is not when
//     the job is actually finished from the client's side
//
//  So the client now decides, in the portal, against a specific revision.
//
//  Five things worth knowing about how this is built:
//
//   1. **The decision is against a REVISION, not the report.** A rejected
//      report gets corrected and re-issued as Rev 1, and Rev 1 needs its own
//      answer. Holding the decision on `report_docs` alone would mean the
//      correction silently inherits an acceptance, or a rejection follows a
//      report that has already been fixed. So the decisions are a table, and
//      the current state is derived from the newest row for the current rev.
//   2. **A rejection raises a nonconformity, automatically.** That is the whole
//      point of the previous commit. A client telling us the work is wrong is
//      exactly the population that used to be invisible.
//   3. **Nothing is auto-accepted by time.** A silent client is not an
//      approving client, and a rule that says otherwise is the kind of thing
//      that gets discovered during a dispute. Silence is reported as silence,
//      with its age.
//   4. **The client cannot change their mind by clicking twice.** A decision is
//      recorded once per revision; changing it needs somebody at our end to
//      re-issue, which creates a new revision to decide on. Otherwise the
//      audit trail says whatever the last click said.
//   5. **Acceptance is not release.** A client accepting the report does not
//      alter the release status, the payment hold or anything else. It records
//      their opinion, which is a different fact.
// ============================================================================

const RCR_DECISIONS = ['ACCEPTED' => 'Accepted', 'REJECTED' => 'Rejected'];

// Researched against what clients actually send back on inspection reports.
// A fixed list makes the rejections countable; "Other" keeps it honest.
const RCR_REASONS = [
    'FACTUAL'     => 'Something in it is factually wrong',
    'INCOMPLETE'  => 'Scope not fully covered — something we asked for is missing',
    'EVIDENCE'    => 'Photographs or evidence missing or unclear',
    'FORMAT'      => 'Wrong format, template or missing signature/stamp',
    'DETAILS'     => 'Wrong reference details (PO, drawing, heat/serial numbers)',
    'CONCLUSION'  => 'We disagree with the conclusion',
    'LATE'        => 'Too late to be of use',
    'OTHER'       => 'Other (please say)',
];

function rcr_migrate() {
    static $doneAt = -1; if ($doneAt === db_epoch()) return; $doneAt = db_epoch();
    $pdo = db(); $pk = pk_clause();
    // One row per decision per revision. Never overwritten — a re-issue that
    // followed a rejection has to be able to show what the rejection said.
    $pdo->exec("CREATE TABLE IF NOT EXISTS report_client_reviews (
        id $pk, report_doc_id INT, rev INT DEFAULT 0, partner_id INT,
        client_user_id INT NULL, decided_by_name VARCHAR(150) DEFAULT '',
        decided_by_email VARCHAR(200) DEFAULT '',
        decision VARCHAR(20) DEFAULT '', reason VARCHAR(30) DEFAULT '', note TEXT,
        ncr_id INT NULL, ncr_ref VARCHAR(40) DEFAULT '',
        ack_by VARCHAR(150) DEFAULT '', ack_at VARCHAR(30) DEFAULT '', ack_note VARCHAR(1000) DEFAULT '',
        ip VARCHAR(60) DEFAULT '', decided_at VARCHAR(30) DEFAULT '')");
    // Denormalised so a register can be listed and sorted without a subquery
    // per row. The table above stays the record; these two are a cache.
    ensure_column('report_docs', 'client_decision', "VARCHAR(20) DEFAULT ''");
    ensure_column('report_docs', 'client_decision_at', "VARCHAR(30) DEFAULT ''");
}

function rcr_missing_table(Throwable $e) {
    $m = $e->getMessage();
    return stripos($m, 'no such table') !== false || stripos($m, "doesn't exist") !== false;
}
function rcr_try($fn, $fallback = []) {
    try { return $fn(); } catch (Throwable $e) { if (!rcr_missing_table($e)) throw $e; return $fallback; }
}

// ---- Reading ---------------------------------------------------------------
// Every decision ever taken on this report, newest first.
function rcr_history($docId) {
    rcr_migrate();
    return rcr_try(fn() => ops_all(
        "SELECT * FROM report_client_reviews WHERE report_doc_id=? ORDER BY id DESC", [(int)$docId]));
}

// The decision that applies to the revision currently issued — which is the
// only one that means anything. An older rev's acceptance is history.
function rcr_current($doc) {
    rcr_migrate();
    $rev = (int)($doc['rev'] ?? 0);
    return rcr_try(fn() => ops_one(
        "SELECT * FROM report_client_reviews WHERE report_doc_id=? AND rev=? ORDER BY id DESC LIMIT 1",
        [(int)$doc['id'], $rev]), null) ?: null;
}

// Can this revision still be decided on? Issued, and not already answered.
function rcr_awaiting($doc) {
    if (empty($doc['finalized'])) return false;
    return rcr_current($doc) === null;
}

// How long the client has been sitting on it. Reported, never acted on: a
// silent client is not an approving one.
function rcr_waiting_days($doc, $today = null) {
    $issued = substr((string)($doc['finalized_at'] ?: $doc['issue_date']), 0, 10);
    if ($issued === '') return null;
    $today = $today ?: date('Y-m-d');
    return (int)floor((strtotime($today) - strtotime($issued)) / 86400);
}

// ---- Writing ---------------------------------------------------------------
// Called from the portal. $doc must already have been fetched through
// portal_report(), which is what proves it belongs to the signed-in client —
// this function does not re-check ownership and must never be given a report
// that was not fetched that way.
function rcr_decide($doc, array $b, $clientUser) {
    rcr_migrate();
    $decision = (string)($b['decision'] ?? '');
    if (!isset(RCR_DECISIONS[$decision])) return 'Choose whether you are accepting or rejecting the report.';
    if (empty($doc['finalized'])) return 'That report has not been issued.';
    if (rcr_current($doc) !== null)
        return 'A decision has already been recorded for this revision. If it needs to change, ask us to re-issue it.';

    $reason = (string)($b['reason'] ?? '');
    $note   = trim((string)($b['note'] ?? ''));
    if ($decision === 'REJECTED') {
        if (!isset(RCR_REASONS[$reason])) return 'Please say why the report is being rejected.';
        // Without this a rejection is "REJECTED / OTHER" and nobody at our end
        // knows what to fix — which is the e-mail problem all over again.
        if ($note === '') return 'Please tell us what needs to change — a reason on its own is not enough to act on.';
    } else {
        $reason = '';
    }

    $rev = (int)($doc['rev'] ?? 0);
    db()->prepare("INSERT INTO report_client_reviews
        (report_doc_id,rev,partner_id,client_user_id,decided_by_name,decided_by_email,
         decision,reason,note,ip,decided_at)
        VALUES (?,?,?,?,?,?,?,?,?,?,?)")
        ->execute([(int)$doc['id'], $rev, (int)($clientUser['partner_id'] ?? 0),
                   (int)($clientUser['id'] ?? 0),
                   substr((string)($clientUser['name'] ?? ''), 0, 150),
                   substr((string)($clientUser['email'] ?? ''), 0, 200),
                   $decision, $reason, $note,
                   function_exists('client_ip') ? client_ip() : '', date('c')]);
    $reviewId = (int)db()->lastInsertId();
    try {
        db()->prepare("UPDATE report_docs SET client_decision=?, client_decision_at=? WHERE id=?")
            ->execute([$decision, date('c'), (int)$doc['id']]);
    } catch (Throwable $e) { if (!rcr_missing_table($e)) throw $e; }

    if (function_exists('act_log'))
        act_log('REPORT', (int)$doc['id'], 'SYSTEM',
                'Report ' . $doc['irn'] . ' ' . strtolower(RCR_DECISIONS[$decision]) . ' by the client',
                ['auto' => 1, 'direction' => 'IN', 'partner_id' => (int)($doc['client_id'] ?? 0) ?: null,
                 'with_whom' => (string)($clientUser['name'] ?? ''),
                 'outcome' => strtolower(RCR_DECISIONS[$decision]),
                 'body' => $decision === 'REJECTED' ? (RCR_REASONS[$reason] ?? '') . "\n\n" . $note : '']);
    if ($decision === 'REJECTED') rcr_raise_ncr($doc, $reviewId, $reason, $note, $clientUser);
    rcr_notify($doc, $decision, $reason, $note, $clientUser);
    if (function_exists('portal_log'))
        portal_log('REPORT_' . $decision, ($doc['irn'] ?? '') . ($reason ? ' — ' . $reason : ''));
    return '';
}

// A client saying the work is wrong is a nonconformity. It is raised
// automatically because the alternative — hoping somebody reads the e-mail and
// remembers to open one — is exactly what was happening before.
function rcr_raise_ncr($doc, $reviewId, $reason, $note, $clientUser) {
    if (!function_exists('ncr_create')) return 0;
    $client = trim((string)($clientUser['display_name'] ?: $clientUser['legal_name'] ?? ''));
    $id = ncr_create([
        'source'        => 'CLIENT',
        'source_note'   => 'Report ' . ($doc['irn'] ?? '') . ' rejected by ' . ($clientUser['name'] ?? 'the client'),
        'report_doc_id' => (int)$doc['id'],
        'job_id'        => (int)($doc['job_id'] ?? 0),
        'partner_id'    => (int)($doc['client_id'] ?? 0),
        'office_id'     => (int)($doc['office_id'] ?? 0),
        'sbu'           => (string)($doc['sbu'] ?? ''),
        'title'         => 'Report ' . ($doc['irn'] ?? '') . ' rejected by ' . ($client ?: 'the client'),
        // Severity is deliberately NOT derived from the reason. A client
        // rejecting a report is not automatically a major nonconformity —
        // "wrong PO number" and "we disagree with the conclusion" are not the
        // same event, and grading them by rule would be guessing. Somebody
        // reads it and decides.
        'severity'      => 'MINOR',
        'description'   => "The client rejected this report through the portal.\n\n"
                         . 'Reason given: ' . (RCR_REASONS[$reason] ?? $reason) . "\n\n"
                         . "What they said:\n" . $note,
        'detected_by'   => ($clientUser['name'] ?? '') . ' (client)',
    ]);
    if ($id) {
        $ref = (string)ops_val("SELECT ref FROM nonconformities WHERE id=?", [(int)$id]);
        db()->prepare("UPDATE report_client_reviews SET ncr_id=?, ncr_ref=? WHERE id=?")
            ->execute([(int)$id, $ref, (int)$reviewId]);
    }
    return (int)$id;
}

// Tell the people who can act. The report's author and approver first, then
// the branch — a rejection that only reaches a shared inbox is a rejection
// nobody owns.
function rcr_notify($doc, $decision, $reason, $note, $clientUser) {
    if (!function_exists('ops_mail')) return;
    $to = rcr_notify_addresses($doc, $decision === 'REJECTED');
    if (!$to) return;
    $verb = $decision === 'ACCEPTED' ? 'accepted' : 'REJECTED';
    $body = "Report {$doc['irn']} has been $verb by the client.\n\n"
          . 'By: ' . ($clientUser['name'] ?? '') . ' <' . ($clientUser['email'] ?? '') . ">\n";
    if ($decision === 'REJECTED')
        $body .= 'Reason: ' . (RCR_REASONS[$reason] ?? $reason) . "\n\nWhat they said:\n" . $note
               . "\n\nA nonconformity has been raised automatically. Open it to record what happens to the report.";
    foreach ($to as $t) {
        try { ops_mail($t, "Report {$doc['irn']} $verb by the client", $body); }
        catch (Throwable $e) { /* the decision is recorded whether or not the mail goes */ }
    }
}

//  V70 (owner, 11 Dec 2026, DW-12 "Neha did not receive any notification"): the e-mail was
//  addressed to the people's NAMES ("Neha Shah"), kept on the report as words, so it could never
//  arrive. Each name is now looked up to that person's e-mail on their user record (active users
//  only), the report's own user ids are used where they are kept, and the coordinator of the work
//  order is added on a rejection — the person who sends the report back to the inspector.
function rcr_notify_addresses($doc, $withCoordinator = true) {
    $ids = [];
    foreach (['created_by_user_id', 'approver_user_id'] as $k) if (!empty($doc[$k])) $ids[] = (int)$doc[$k];
    if ($withCoordinator && !empty($doc['call_id'])) {
        try { $c = (int)ops_val("SELECT coordinator_id FROM calls WHERE id=?", [(int)$doc['call_id']]); if ($c) $ids[] = $c; }
        catch (Throwable $e) {}
    }
    $names = [];
    foreach ([$doc['created_by'] ?? '', $doc['finalized_by'] ?? '', $doc['approved_by'] ?? ''] as $n)
        if (($n = strtolower(trim((string)$n))) !== '') $names[$n] = true;
    $to = [];
    try {
        foreach (ops_all("SELECT id, username, first_name, last_name, email FROM users WHERE COALESCE(is_active,1)=1 AND COALESCE(email,'')<>''") ?: [] as $u) {
            $nm = strtolower(trim(user_name($u)));
            if (in_array((int)$u['id'], $ids, true) || isset($names[$nm]) || isset($names[strtolower((string)$u['username'])]))
                $to[strtolower(trim((string)$u['email']))] = trim((string)$u['email']);
        }
    } catch (Throwable $e) {}
    return array_values($to);
}

//  V70 (DW-12): reports a client rejected that nobody has sent back to the inspector yet — the
//  current revision rejected and no next revision started. Scoped like the register; shown as a
//  line on the coordinator's Home until "↩ Send back to the inspector (Rev n)" is pressed.
function rcr_rejected_to_send_back($limit = 20) {
    rcr_migrate();
    [$w, $a] = scope_clause('d.office_id', 'd.sbu');
    return rcr_try(fn() => ops_all(
        "SELECT r.id, r.note, r.reason, r.decided_by_name, r.decided_at, r.ncr_id, d.id doc_id, d.irn,
                COALESCE(NULLIF(bp.display_name,''), bp.legal_name) client_name
         FROM report_client_reviews r
         JOIN report_docs d ON d.id = r.report_doc_id AND r.rev = COALESCE(d.rev,0)
         LEFT JOIN business_partners bp ON bp.id = d.client_id
         WHERE $w AND r.decision='REJECTED' AND COALESCE(d.deleted,0)=0
           AND COALESCE(d.revised_by_id,0)=0
         ORDER BY r.id DESC LIMIT " . max(1, (int)$limit), $a));
}

//  V71 (owner, 11 Dec 2026 — "it must be shown on the dashboard also in application"):
//  A revision the coordinator started because the client rejected the issued report
//  ("↩ Send back to the inspector (Rev n)") — a DRAFT whose previous revision carries a client
//  rejection. It is the engineer's to correct, so it counts as "Returned for correction".
function rcr_client_revision_sql($a = 'd') {
    return "($a.status='DRAFT' AND COALESCE($a.revises_id,0)>0 AND EXISTS (SELECT 1 FROM report_client_reviews rr"
         . " JOIN report_docs pd ON pd.id = rr.report_doc_id WHERE pd.id = $a.revises_id"
         . " AND rr.rev = COALESCE(pd.rev,0) AND rr.decision='REJECTED'))";
}

//  The engineer's own revisions to correct after a client rejection, with what the client said.
function rcr_my_client_revisions($insId, $limit = 5) {
    if ((int)$insId <= 0) return [];
    rcr_migrate();
    return rcr_try(fn() => ops_all(
        "SELECT d.id, d.irn, rr.note, rr.decided_by_name, COALESCE(NULLIF(bp.display_name,''), bp.legal_name) client_name
         FROM report_docs d
         JOIN report_docs pd ON pd.id = d.revises_id
         JOIN report_client_reviews rr ON rr.report_doc_id = pd.id AND rr.rev = COALESCE(pd.rev,0) AND rr.decision='REJECTED'
         LEFT JOIN business_partners bp ON bp.id = d.client_id
         WHERE COALESCE(d.deleted,0)=0 AND d.inspector_id=? AND " . rcr_client_revision_sql('d') . "
         ORDER BY d.id DESC LIMIT " . max(1, (int)$limit), [(int)$insId])) ?: [];
}

//  Reports this person approved or issued that a client rejected, not yet sent back to the
//  inspector — their own reports, so no office scope and no extra door. The author (the engineer)
//  is told once it is sent back (rcr_my_client_revisions), when there is something to do.
function rcr_rejected_for_me($user = null, $limit = 5) {
    $user = $user ?: (function_exists('current_user') ? current_user() : null);
    if (!$user) return [];
    rcr_migrate();
    $nm = strtolower(trim(user_name($user)));
    if ($nm === '') $nm = "\x01";   // a nameless account must never match blank approver fields
    return rcr_try(fn() => ops_all(
        "SELECT r.id, r.note, r.decided_by_name, r.ncr_id, d.id doc_id, d.irn,
                COALESCE(NULLIF(bp.display_name,''), bp.legal_name) client_name,
                CASE WHEN LOWER(COALESCE(d.finalized_by,''))=? THEN 'issued' ELSE 'approved' END my_part
         FROM report_client_reviews r
         JOIN report_docs d ON d.id = r.report_doc_id AND r.rev = COALESCE(d.rev,0)
         LEFT JOIN business_partners bp ON bp.id = d.client_id
         WHERE r.decision='REJECTED' AND COALESCE(d.deleted,0)=0 AND COALESCE(d.revised_by_id,0)=0
           AND (COALESCE(d.approver_user_id,0)=? OR LOWER(COALESCE(d.approved_by,''))=? OR LOWER(COALESCE(d.finalized_by,''))=?)
         ORDER BY r.id DESC LIMIT " . max(1, (int)$limit),
        [$nm, (int)($user['id'] ?? 0), $nm, $nm])) ?: [];
}

// Somebody at our end has seen it. Separate from the nonconformity, because
// acknowledging a rejection and fixing it are different acts.
function rcr_acknowledge($reviewId, $note = '') {
    rcr_migrate();
    db()->prepare("UPDATE report_client_reviews SET ack_by=?, ack_at=?, ack_note=? WHERE id=?")
        ->execute([user_name(current_user()), date('c'), substr(trim((string)$note), 0, 1000), (int)$reviewId]);
}

// ---- The staff-side register ----------------------------------------------
// What is sitting at a client unanswered, and what came back rejected. Scoped
// like every other register.
function rcr_pending($limit = 200) {
    rcr_migrate();
    [$w, $a] = scope_clause('d.office_id', 'd.sbu');
    return rcr_try(fn() => ops_all(
        "SELECT d.id, d.irn, d.title, d.rev, d.finalized_at, d.issue_date, d.office_id,
                bp.display_name, bp.legal_name, o.name office_name
         FROM report_docs d
         LEFT JOIN business_partners bp ON bp.id = d.client_id
         LEFT JOIN offices o ON o.id = d.office_id
         WHERE $w AND d.finalized=1 AND COALESCE(d.deleted,0)=0
           AND NOT EXISTS (SELECT 1 FROM report_client_reviews r
                           WHERE r.report_doc_id = d.id AND r.rev = d.rev)
         ORDER BY COALESCE(NULLIF(d.finalized_at,''), d.issue_date) ASC
         LIMIT " . max(1, (int)$limit), $a));
}

function rcr_rejected($limit = 200) {
    rcr_migrate();
    [$w, $a] = scope_clause('d.office_id', 'd.sbu');
    return rcr_try(fn() => ops_all(
        "SELECT r.*, d.irn, d.title, d.office_id, o.name office_name,
                bp.display_name, bp.legal_name
         FROM report_client_reviews r
         JOIN report_docs d ON d.id = r.report_doc_id
         LEFT JOIN business_partners bp ON bp.id = d.client_id
         LEFT JOIN offices o ON o.id = d.office_id
         WHERE $w AND r.decision='REJECTED'
         ORDER BY r.id DESC LIMIT " . max(1, (int)$limit), $a));
}

function rcr_counts() {
    rcr_migrate();
    return [
        'awaiting' => count(rcr_pending(1000)),
        'rejected' => count(array_filter(rcr_rejected(1000), fn($r) => trim((string)$r['ack_at']) === '')),
    ];
}

// ---- The staff screen ------------------------------------------------------
function rcr_can_view() { return can('mod.idems.view') || can('mod.ncr.view') || is_master_of(['idems','ncr']); }

function ops_report_reviews($route, $method) {
    ops_require(rcr_can_view(), 'You cannot open the client-acceptance register.');
    rcr_migrate();

    if ($route === 'report-ack' && $method === 'POST') {
        ops_require(can('mod.idems.edit') || can('mod.ncr.edit') || is_master_of(['idems','ncr']),
                    'You cannot acknowledge a client decision.');
        rcr_acknowledge((int)($_POST['id'] ?? 0), (string)($_POST['note'] ?? ''));
        flash('Acknowledged. The nonconformity, if one was raised, still has to be worked through on its own.');
        redirect('/report-reviews?f=rejected');
    }

    $f = $_GET['f'] ?? 'awaiting';
    $pending  = rcr_pending();
    $rejected = rcr_rejected();
    if (wants_csv()) {
        if ($f === 'rejected') {
            $csv = [['Report','Rev','Client','Branch','Reason','What they said','By','When','Nonconformity','Acknowledged']];
            foreach ($rejected as $r)
                $csv[] = [$r['irn'], $r['rev'], $r['display_name'] ?: $r['legal_name'], $r['office_name'],
                          RCR_REASONS[$r['reason']] ?? $r['reason'], $r['note'],
                          $r['decided_by_name'], substr((string)$r['decided_at'], 0, 10),
                          $r['ncr_ref'], substr((string)$r['ack_at'], 0, 10)];
        } else {
            $csv = [['Report','Rev','Title','Client','Branch','Issued','Days waiting']];
            foreach ($pending as $r)
                $csv[] = [$r['irn'], $r['rev'], $r['title'], $r['display_name'] ?: $r['legal_name'],
                          $r['office_name'], substr((string)($r['finalized_at'] ?: $r['issue_date']), 0, 10),
                          rcr_waiting_days($r)];
        }
        csv_download('client-acceptance-' . $f . '-' . date('Y-m-d') . '.csv', $csv);
    }
    view('ops/report_reviews', ['f' => $f, 'pending' => $pending, 'rejected' => $rejected,
                                'canAck' => can('mod.idems.edit') || can('mod.ncr.edit') || is_master_of(['idems','ncr'])]);
    return true;
}

// ============================================================================
//  A client raises a complaint, or appeals a decision, from the portal
//
//  ISO/IEC 17020 §7.5 requires a documented complaints process available to
//  any interested party, and §7.6 an appeal against a decision. Both existed
//  as a staff register and a public policy page — but a client had no way to
//  actually lodge one. They e-mailed somebody, and whether it reached the
//  register depended on whether that person typed it in. The population most
//  at risk of going unrecorded was the one the clause is about.
//
//  Two things worth knowing:
//
//   1. **An appeal is against a decision, not a mood.** §7.6 means appealing
//      the outcome of something we decided — so the form only offers appeals
//      against that client's own complaints that have actually been decided.
//      Anything else is a fresh complaint, which is a different clause.
//   2. **The client sees status, never the investigation.** Who we assigned it
//      to, what the engineer said in their defence, and the internal
//      correspondence are not theirs. What is theirs is: we have it, we
//      acknowledged it on this date, and here is the outcome we wrote to you
//      about.
// ============================================================================

function pcmp_can() { return function_exists('cmp_create') && function_exists('portal_partner_id'); }

// This client's own complaints and appeals, newest first.
function pcmp_mine($limit = 100) {
    if (!pcmp_can()) return [];
    $pid = portal_partner_id();
    if (!$pid) return [];
    return rcr_try(fn() => ops_all(
        "SELECT id, ref, kind, subject, received_on, acknowledged_on, status, outcome,
                decided_on, notified_on, appeal_of_id
         FROM complaints WHERE partner_id = ? ORDER BY id DESC LIMIT " . max(1, (int)$limit), [$pid]));
}

// Only decided complaints of this client can be appealed — §7.6 is an appeal
// against a decision, and there is nothing to appeal until one has been made.
function pcmp_appealable() {
    if (!pcmp_can()) return [];
    $pid = portal_partner_id();
    if (!$pid) return [];
    return rcr_try(fn() => ops_all(
        "SELECT id, ref, subject, outcome, decided_on FROM complaints
         WHERE partner_id = ? AND kind = 'COMPLAINT' AND outcome <> 'PENDING' AND decided_on <> ''
         ORDER BY id DESC LIMIT 50", [$pid]));
}

function pcmp_create(array $b, $clientUser) {
    if (!pcmp_can()) return 'Complaints cannot be raised here at the moment.';
    $subject = trim((string)($b['subject'] ?? ''));
    $detail  = trim((string)($b['description'] ?? ''));
    if ($subject === '') return 'Please give it a one-line subject.';
    if ($detail === '')  return 'Please tell us what happened.';

    $appealOf = (int)($b['appeal_of_id'] ?? 0);
    if ($appealOf) {
        // Never trust the id in the form: it must be one of THIS client's own
        // decided complaints, or an appeal could be attached to somebody else's.
        $ok = false;
        foreach (pcmp_appealable() as $c) if ((int)$c['id'] === $appealOf) { $ok = true; break; }
        if (!$ok) return 'That is not one of your decided complaints, so it cannot be appealed.';
    }

    // Land it with the branch that did the work, when the client names a job.
    $office = null; $jobId = null;
    if (($b['job_id'] ?? '') !== '') {
        $jobId = (int)$b['job_id'];
        $j = rcr_try(fn() => ops_one(
            "SELECT j.id, j.executing_office_id FROM jobs j
             LEFT JOIN calls c ON c.id = j.call_id
             WHERE j.id = ? AND c.client_id = ?", [$jobId, portal_partner_id()]), null);
        if (!$j) { $jobId = null; }                       // not theirs — drop it silently
        else $office = $j['executing_office_id'] !== null ? (int)$j['executing_office_id'] : null;
    }

    $id = cmp_create([
        'kind'         => $appealOf ? 'APPEAL' : 'COMPLAINT',
        'appeal_of_id' => $appealOf,
        'source'       => 'CLIENT',
        'channel'      => 'PORTAL',
        'partner_id'   => portal_partner_id(),
        'complainant_name'  => (string)($clientUser['name'] ?? ''),
        'complainant_email' => (string)($clientUser['email'] ?? ''),
        'complainant_phone' => substr(trim((string)($b['phone'] ?? '')), 0, 60),
        'subject'      => $subject,
        'description'  => $detail,
        'job_id'       => $jobId,
        'report_irn'   => substr(trim((string)($b['report_irn'] ?? '')), 0, 120),
        'office_id'    => $office,
        'received_by'  => ($clientUser['name'] ?? 'A client') . ' (client portal)',
    ]);
    if (!$id) return 'Sorry — that could not be recorded. Please try again.';
    if (function_exists('portal_log')) portal_log($appealOf ? 'APPEAL_RAISED' : 'COMPLAINT_RAISED', $subject);
    pcmp_notify($id, $appealOf > 0, $clientUser);
    return '';
}

// §7.5.3: a complaint has to be acknowledged. Telling the office at once is
// what makes that possible, and the deadline is already counted by the
// complaints register itself.
function pcmp_notify($complaintId, $isAppeal, $clientUser) {
    if (!function_exists('ops_mail') || !function_exists('cmp_row')) return;
    $c = cmp_row($complaintId);
    if (!$c) return;
    $to = [];
    foreach (ops_all("SELECT email FROM users WHERE is_active=1 AND email <> ''") as $u) {
        // Everyone who can decide one. Deliberately not a single inbox: an
        // acknowledgement deadline that depends on one person reading their
        // mail is a deadline that gets missed while they are on leave.
        $to[] = $u['email'];
    }
    $to = array_slice(array_values(array_unique($to)), 0, 25);
    $what = $isAppeal ? 'An appeal' : 'A complaint';
    foreach ($to as $t) {
        try {
            ops_mail($t, "$what has been raised in the client portal — {$c['ref']}",
                "$what was raised by " . ($clientUser['name'] ?? '') . " of "
                . (portal_client_name() ?: 'a client') . ".\n\n"
                . "Reference: {$c['ref']}\nSubject: {$c['subject']}\n\n{$c['description']}\n\n"
                . "It must be acknowledged within the period set in the complaints policy. "
                . "Open the complaints register to record the acknowledgement.");
        } catch (Throwable $e) { /* the complaint is recorded whether or not the mail goes */ }
    }
}
