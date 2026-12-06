<?php
// ============================================================================
//  Leads and the pipeline — blueprint 001 P2
//
//  You sell to companies that are not yet on the master; that answer is what
//  makes this a real table rather than a thin one. A lead is somebody we are
//  chasing before they are a customer, and the whole point is that the moment
//  they become one, NOTHING IS RETYPED.
//
//  Five rules make this a pipeline rather than a list of names. Each exists
//  because leaving it out is how CRM data rots:
//
//   1. **Stages are configurable, per pipeline.** A manufacturer's stages are
//      not an inspection body's. Nothing here hard-codes a sales process — the
//      stages are rows, and a pipeline belongs to a business unit or to
//      everybody. This is the universal requirement, applied to the one place
//      most CRMs hard-code.
//   2. **Winning a lead means converting it, not ticking a box.** A lead moved
//      to a WON stage MUST produce a customer and an inquiry. Otherwise "won"
//      is a word in a column and the funnel it fed is empty — which is exactly
//      the disconnection you called out.
//   3. **Losing a lead needs a reason from the list.** Reusing the same
//      lost-reason master the quotations already use, so win/loss analysis
//      spans the whole funnel instead of two incompatible vocabularies.
//   4. **Duplicates are caught on the way in.** The application already knows
//      how to spot a partner by GSTIN, PAN, TAN and normalised name. A lead
//      for a company we already deal with should say so before somebody builds
//      a parallel relationship with them.
//   5. **Time in stage is recorded, not inferred.** "How long does a lead sit
//      in negotiation" is the question a sales manager actually asks, and it
//      is unanswerable from a status column alone.
//
//  Scoring is deliberately a RULES ENGINE, not "AI". It reads what is on the
//  record — value, recency, stage, whether anybody has spoken to them — and
//  says which rule fired. A score whose reasoning cannot be read is a score
//  nobody trusts, and there is no outcome history to learn from yet anyway.
// ============================================================================

const LEAD_STATUS = [
    'OPEN'      => 'Open',
    'CONVERTED' => 'Won — customer',   // owner, 12 Nov 2026: "converted" meant nothing to a user
    'LOST'      => 'Lost',
];

// A stage is one of three kinds. The names are the customer's; the kinds are
// what the software reasons about, so a pipeline can be renamed freely without
// breaking the rules.
const STAGE_KINDS = [
    'OPEN' => 'Still in play',
    'WON'  => 'Won — converts to a customer',
    'LOST' => 'Lost',
];

// Shipped as a starting point for a brand-new installation. Editable, and a
// business that wants seven stages called something else just changes them.
const LEAD_DEFAULT_STAGES = [
    ['New',           'OPEN', 10,  7],
    ['Contacted',     'OPEN', 25,  7],
    ['Qualified',     'OPEN', 45, 14],
    ['Proposal sent', 'OPEN', 65, 14],
    ['Negotiation',   'OPEN', 80, 10],
    ['Won',           'WON',  100, 0],
    ['Lost',          'LOST', 0,   0],
];

// Field #7 — how manpower is deputed on a lead. Man-day = a short assignment
// billed by the day, no fixed site; man-month = people placed at the customer's
// site for a period, so the site details are required.
const LEAD_DEPUTATION = [
    'MANDAY'   => 'Man-day (short assignment)',
    'MANMONTH' => 'Man-month (site deputation)',
];

const LEAD_SOURCES = [
    'REFERRAL'   => 'Referral',
    'WEBSITE'    => 'Website',
    'CALL_IN'    => 'They telephoned us',
    'EMAIL_IN'   => 'They e-mailed us',
    'CAMPAIGN'   => 'Campaign',
    'EXHIBITION' => 'Exhibition or event',
    'EXISTING'   => 'An existing customer',
    'TENDER'     => 'Tender or public notice',
    'COLD'       => 'We approached them',
    'OTHER'      => 'Other',
];

// What a file attached to a lead can be. The kinds mirror the quote's, so a
// document filed against a lead carries the same meaning once the lead becomes
// a quote and the file travels with it.
const LEAD_FILE_KINDS = [
    'REQUIREMENT' => 'Requirement / RFQ from the customer',
    'ATTACHMENT'  => 'General attachment',
    'SPEC'        => 'Specification / drawing / QAP',
    'EMAIL'       => 'E-mail / correspondence',
    'OTHER'       => 'Other',
];
const LEAD_FILE_MAX = 8388608; // 8 MB per file, same ceiling as a quote's files.

function leads_migrate() {
    static $doneAt = -1; if ($doneAt === db_epoch()) return; $doneAt = db_epoch();
    $pdo = db(); $pk = pk_clause();
    $pdo->exec("CREATE TABLE IF NOT EXISTS pipelines (
        id $pk, name VARCHAR(120) DEFAULT '', entity_kind VARCHAR(20) DEFAULT 'LEAD',
        sbu VARCHAR(20) DEFAULT '', is_default INT DEFAULT 0, active INT DEFAULT 1,
        created_by VARCHAR(150) DEFAULT '', created_at VARCHAR(30) DEFAULT '')");
    $pdo->exec("CREATE TABLE IF NOT EXISTS pipeline_stages (
        id $pk, pipeline_id INT, seq INT DEFAULT 0, name VARCHAR(120) DEFAULT '',
        kind VARCHAR(10) DEFAULT 'OPEN', probability INT DEFAULT 0,
        sla_days INT DEFAULT 0, active INT DEFAULT 1)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS leads (
        id $pk, ref VARCHAR(40) DEFAULT '',
        pipeline_id INT NULL, stage_id INT NULL,
        company_name VARCHAR(200) DEFAULT '',
        partner_id INT NULL,
        contact_name VARCHAR(150) DEFAULT '', contact_email VARCHAR(200) DEFAULT '',
        contact_phone VARCHAR(60) DEFAULT '',
        source VARCHAR(20) DEFAULT '', source_note VARCHAR(200) DEFAULT '',
        requirement TEXT,
        value DECIMAL(16,2) DEFAULT 0, expected_close VARCHAR(20) DEFAULT '',
        owner_user_id INT NULL, owner_name VARCHAR(150) DEFAULT '',
        office_id INT NULL, sbu VARCHAR(20) DEFAULT '',
        status VARCHAR(20) DEFAULT 'OPEN',
        stage_since VARCHAR(30) DEFAULT '',
        next_action_on VARCHAR(20) DEFAULT '', next_action VARCHAR(255) DEFAULT '',
        lost_reason VARCHAR(40) DEFAULT '', lost_note VARCHAR(500) DEFAULT '',
        converted_partner_id INT NULL, converted_inquiry_id INT NULL,
        converted_at VARCHAR(30) DEFAULT '', converted_by VARCHAR(150) DEFAULT '',
        created_by VARCHAR(150) DEFAULT '', created_at VARCHAR(30) DEFAULT '',
        updated_at VARCHAR(30) DEFAULT '')");
    // Time in stage is recorded as it happens. Deriving it later from an audit
    // log is guesswork, and "how long do we sit in negotiation" is the question
    // a sales manager actually asks.
    $pdo->exec("CREATE TABLE IF NOT EXISTS lead_stage_history (
        id $pk, lead_id INT, from_stage_id INT NULL, to_stage_id INT NULL,
        from_name VARCHAR(120) DEFAULT '', to_name VARCHAR(120) DEFAULT '',
        days_in_previous INT DEFAULT 0,
        moved_by VARCHAR(150) DEFAULT '', moved_at VARCHAR(30) DEFAULT '')");
    // Documents filed against a lead — the customer's RFQ, a spec, an e-mail
    // thread. Any number, each up to 8 MB, stored in-row as base64 exactly like
    // a quote's files. They stay for future reference and travel onto the quote
    // when one is raised from the lead. `carried_to_quote` stops a file being
    // copied onto the same quote twice.
    $pdo->exec("CREATE TABLE IF NOT EXISTS lead_files (
        id $pk, lead_id INT, kind VARCHAR(20) DEFAULT 'ATTACHMENT',
        file_name VARCHAR(200) DEFAULT '', mime VARCHAR(100) DEFAULT '', file_data LONGTEXT,
        note VARCHAR(255) DEFAULT '', carried_to_quote INT DEFAULT 0,
        uploaded_by VARCHAR(150) DEFAULT '', uploaded_at VARCHAR(30) DEFAULT '')");
    if (function_exists('act_index')) act_index('lead_files', 'idx_lead_files', '(lead_id)');
    // Preferred way to reach them. A lead you keep ringing who only ever answers
    // on WhatsApp is a lead you are annoying, not chasing. Added on an existing
    // database, so ensure_column, not a schema change nobody would re-run.
    if (function_exists('ensure_column')) {
        ensure_column('leads', 'pref_contact', "VARCHAR(20) DEFAULT ''");
        // Field #7 — manpower-deputation intake. A lead can be for man-day work
        // (a short assignment, no fixed site) or a man-month deputation (people
        // placed at the customer's site, which therefore needs the site details).
        ensure_column('leads', 'deputation_kind', "VARCHAR(10) DEFAULT ''");   // '' | MANDAY | MANMONTH
        ensure_column('leads', 'manpower_count',  "INT DEFAULT 0");
        ensure_column('leads', 'manpower_skills', "TEXT");                     // skills / qualifications sought
        ensure_column('leads', 'site_location',   "VARCHAR(300) DEFAULT ''");  // required for a man-month deputation
        // The next step agreed ON EACH CONTACT, kept with that contact (owner, 12 Nov
        // 2026: "log every contact made … with its details as a list"). The lead's own
        // next_action still holds only the latest one, which drives the follow-up list.
        if (function_exists('act_migrate')) {
            act_migrate();
            ensure_column('activities', 'next_step', "VARCHAR(255) DEFAULT ''");
            ensure_column('activities', 'next_step_on', "VARCHAR(10) DEFAULT ''");
        }
    }
    // Owner, 20 Oct 2026: reassigning a lead needs a manager's approval. One row
    // per request: PENDING → APPROVED | REJECTED | CANCELLED (docs/03).
    $pdo->exec("CREATE TABLE IF NOT EXISTS lead_reassign_requests (
        id $pk, lead_id INT, from_user_id INT NULL, to_user_id INT NULL,
        reason VARCHAR(500) DEFAULT '', requested_by_id INT NULL, requested_by VARCHAR(150) DEFAULT '',
        status VARCHAR(12) DEFAULT 'PENDING', decided_by VARCHAR(150) DEFAULT '', decided_at VARCHAR(30) DEFAULT '',
        decision_note VARCHAR(500) DEFAULT '', created_at VARCHAR(30) DEFAULT '')");
    if (function_exists('act_index')) {
        act_index('lead_reassign_requests', 'idx_lrr_lead', '(lead_id, status)');
        act_index('leads', 'idx_lead_stage', '(stage_id, status)');
        act_index('leads', 'idx_lead_owner', '(owner_user_id, status)');
        act_index('lead_stage_history', 'idx_lsh_lead', '(lead_id)');
    }
    if (function_exists('lk_ensure_type_map')) lk_ensure_type_map('lead_source', 'Lead source', LEAD_SOURCES, 'leads');
    leads_seed_default_pipeline();
}

// A brand-new installation gets one working pipeline rather than an empty
// screen that cannot be used until somebody reads the manual.
function leads_seed_default_pipeline() {
    try {
        if ((int)ops_val("SELECT COUNT(*) FROM pipelines") > 0) return;
        db()->prepare("INSERT INTO pipelines (name,entity_kind,is_default,active,created_by,created_at)
                       VALUES ('Sales pipeline','LEAD',1,1,'system',?)")->execute([date('c')]);
        $pid = (int)db()->lastInsertId();
        $st = db()->prepare("INSERT INTO pipeline_stages (pipeline_id,seq,name,kind,probability,sla_days,active)
                             VALUES (?,?,?,?,?,?,1)");
        foreach (LEAD_DEFAULT_STAGES as $i => [$n, $k, $p, $sla]) $st->execute([$pid, $i + 1, $n, $k, $p, $sla]);
    } catch (Throwable $e) { /* built on the next boot */ }
}

function leads_missing(Throwable $e) {
    $m = $e->getMessage();
    return stripos($m, 'no such table') !== false || stripos($m, "doesn't exist") !== false;
}
function leads_try($fn, $fb = []) {
    try { return $fn(); } catch (Throwable $e) { if (!leads_missing($e)) throw $e; return $fb; }
}

function leads_can_view() { return can('mod.leads.view') || can('mod.inquiries.view') || is_master_of(['leads','inquiries']); }
//  Foundation A (owner, 21 Nov 2026, Q6): downloading the lead list is its own
//  switch — on day one on for everyone who could open the list (docs/02 19r).
function leads_can_export() { return is_master() || can('crm.lead.export'); }
//  Owner, 21 Nov 2026: the Branch Manager and the SBU Head READ the lead and deal
//  screens (and download them) but never change them there. Their Enquiries edit
//  (which leads_can_edit() rides on) comes from a job-title Delete on Enquiries,
//  not from working leads — so the lead and deal screens also ask that the person
//  works leads: Add or Edit on Leads (every lead worker holds Add, D-01), or master.
function leads_works_leads() {
    return can('mod.leads.add') || can('mod.leads.edit') || is_master_of(['leads', 'inquiries']);
}
function leads_can_edit() { return can('mod.leads.edit') || can('mod.inquiries.edit') || is_master_of(['leads','inquiries']); }
// D-22 (the owner, 20 Oct 2026: "Yes") — a manager may reopen a lost lead or a
// closed deal, with a reason. "A manager" is someone who already holds sales-
// manager authority: whoever configures the pipelines, or approves quotations.
function leads_can_reopen() {
    if (function_exists('licence_module_live') && !licence_module_live('leads')) return false;   // no Sales, no leads to reopen
    return can('mod.leads.edit') || can('crm.quote.approve') || is_master_of(['leads']);
}
// The stage a record left when it was closed: the last move INTO a closed stage
// came from it. Else the pipeline's first open stage.
function closed_reopen_stage($histTable, $fk, $id, $pipelineId) {
    $prev = (int) ops_val("SELECT h.from_stage_id FROM $histTable h JOIN pipeline_stages s ON s.id=h.to_stage_id
                           WHERE h.$fk=? AND s.kind IN ('WON','LOST') ORDER BY h.id DESC LIMIT 1", [(int)$id]);
    if ($prev && ($st = stage_row($prev)) && ($st['kind'] ?? '') === 'OPEN') return $st;
    $first = (int) ops_val("SELECT id FROM pipeline_stages WHERE pipeline_id=? AND kind='OPEN' AND COALESCE(active,1)=1 ORDER BY seq, id LIMIT 1", [(int)$pipelineId]);
    return $first ? stage_row($first) : null;
}
function lead_reopen($leadId, $reason) {
    $l = lead_row($leadId);
    if (!$l) return ['err' => 'That lead no longer exists.'];
    if (!leads_can_reopen()) return ['err' => 'Only a manager can reopen a lost lead.'];
    if ($l['status'] !== 'LOST') return ['err' => 'Only a lost lead can be reopened — this one is ' . strtolower((string)$l['status']) . '.'];
    $reason = trim((string)$reason);
    if ($reason === '') return ['err' => 'Say why the lead is being reopened — it is written in its history.'];
    $to = closed_reopen_stage('lead_stage_history', 'lead_id', (int)$l['id'], (int)$l['pipeline_id']);
    if (!$to) return ['err' => 'This lead\'s pipeline has no open stage to return it to.'];
    db()->prepare("UPDATE leads SET status='OPEN', stage_id=?, stage_since=?, lost_reason='', lost_note='', updated_at=? WHERE id=?")
        ->execute([(int)$to['id'], date('c'), date('c'), (int)$l['id']]);
    lead_record_move($l, $to);
    if (function_exists('act_log'))
        act_log('LEAD', (int)$l['id'], 'SYSTEM', 'Lead ' . $l['ref'] . ' reopened by ' . user_name(current_user()) . ' — ' . $reason,
                ['auto' => 1, 'partner_id' => $l['partner_id'], 'body' => 'It had been lost: ' . trim((string)$l['lost_reason'] . ' ' . (string)$l['lost_note'])]);
    return ['ok' => true, 'stage' => $to['name']];
}

// ---- Who marks a lead lost, and who may hand it to someone else --------------
//  The owner, 20 Oct 2026: "if lead is lost the responsible person must mark as
//  lost with a valid reason and remarks. Reassigning shall be done only after
//  manager approval."
//
//  The responsible person is the lead's owner (the person it is allocated to).
//  A lead nobody owns yet may be closed by anyone who may edit leads. A master
//  may always act — the recovery when an owner has left.
function lead_can_mark_lost($l) {
    if (function_exists('is_master_of') && is_master_of(['leads'])) return true;
    $owner = (int)($l['owner_user_id'] ?? 0);
    if ($owner) return $owner === (int)(current_user()['id'] ?? 0);
    return leads_can_edit();
}
// ---- D2 (owner, 21 Nov 2026 — findings J5-01 / LR-05, "as recommended") -------
//  Who WORKS a lead or a deal — changes its stage, logs on it, edits it, files on
//  it, quotes or orders from it: the person handling it (its owner), the people
//  above them in "Reports to", and an administrator (Admin role, or Master Admin).
//  Everybody else who may see it reads it only. A record nobody owns (or whose
//  owner has left) is anybody's in the branch to pick up — the Q10 answer "a".
//  The same reporting-line rule as an assigned enquiry or quotation
//  (crm_assignee_allows(), owner 14 Nov 2026). Grants nothing: it only narrows who,
//  of those holding the edit right, acts on this one record.
function sales_record_can_work($ownerId) {
    if (function_exists('is_master') && is_master()) return true;
    $base = function_exists('role_effective_key') ? role_effective_key((string) user_role()) : (string) user_role();
    if ($base === 'ADMIN') return true;
    $ownerId = (int) $ownerId; $me = (int) (current_user()['id'] ?? 0);
    if (function_exists('crm_assignee_allows')) return crm_assignee_allows($ownerId);
    return !$ownerId || $ownerId === $me;
}
function sales_record_lock_words($ownerId) {
    $u = $ownerId ? ops_one("SELECT first_name, last_name, username FROM users WHERE id=?", [(int) $ownerId]) : null;
    $nm = $u ? (trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? '')) ?: (string) $u['username']) : 'its owner';
    return 'Only ' . $nm . ' or their manager can change this.';
}

// A valid reason is one on the lost-reason list; remarks are always required.
// DEF-SAL-025 — why LEADS are lost, for the Sales dashboard's "Why we lose" (it counted lost deals only).
function lead_loss_reasons($days = 365) {
    if (function_exists('leads_migrate')) leads_migrate();
    $cut = date('Y-m-d', strtotime("-$days days"));
    [$sw, $sa] = scope_sales_clause('l');
    $labels = function_exists('lk_options_or') ? lk_options_or('quote_lost_reason', QUOTE_LOST_REASONS) : QUOTE_LOST_REASONS;
    $out = [];
    try {
        foreach (ops_all("SELECT l.lost_reason, COUNT(*) n, COALESCE(SUM(l.value),0) v FROM leads l
                          WHERE $sw AND l.status='LOST' AND COALESCE(NULLIF(l.updated_at,''), l.created_at) >= ?
                          GROUP BY l.lost_reason ORDER BY n DESC", array_merge($sa, [$cut])) ?: [] as $r)
            $out[] = ['reason' => $labels[$r['lost_reason']] ?? ($r['lost_reason'] ?: 'Not recorded'), 'n' => (int)$r['n'], 'value' => (float)$r['v']];
    } catch (Throwable $e) {}
    return $out;
}

function lead_lost_problem($l, $reason, $note) {
    if (!lead_can_mark_lost($l)) return 'Only the person responsible for this lead (' . (trim((string)($l['owner_name'] ?? '')) ?: 'its owner')
        . ') can mark it lost. Ask them, or have it reassigned to you first.';
    $reasons = function_exists('lk_options_or') ? lk_options_or('quote_lost_reason', QUOTE_LOST_REASONS) : QUOTE_LOST_REASONS;
    if ((string)$reason === '' || !isset($reasons[(string)$reason])) return 'Pick why it was lost from the list — the reason is what makes win/loss analysis possible.';
    if (trim((string)$note) === '') return 'Add your remarks — what happened, in a sentence. Both the reason and the remarks are required.';
    return '';
}

// "A manager" for a reassignment: the current owner's reporting manager, or
// someone with sales-manager authority (D-22: configures the pipelines or
// approves quotations) whose branches and business units cover the lead. Never
// the person who asked, unless they are themselves such a manager.
function lead_user_is_manager_for($l, $u) {
    if (!$u) return false;
    if (!empty($u['is_superuser']) || strtoupper((string)($u['role'] ?? '')) === 'MASTER_ADMIN') return true;
    $owner = (int)($l['owner_user_id'] ?? 0);
    if ($owner && (int)ops_val("SELECT COALESCE(reports_to_id,0) FROM users WHERE id=?", [$owner]) === (int)$u['id']) return true;
    $perms = function_exists('user_effective_perms') ? user_effective_perms($u) : [];
    if (!in_array('mod.leads.edit', $perms, true) && !in_array('crm.quote.approve', $perms, true)) return false;
    return !function_exists('user_scope_covers') || user_scope_covers($u, $l['office_id'] ?? null, (string)($l['sbu'] ?? ''));
}
function lead_reassign_approvers($l, $exceptId = 0) {
    $out = [];
    foreach (ops_all("SELECT * FROM users WHERE is_active=1 AND COALESCE(is_superuser,0)=0 AND role<>'MASTER_ADMIN'") ?: [] as $u)
        if ((int)$u['id'] !== (int)$exceptId && lead_user_is_manager_for($l, $u)) $out[] = $u;
    return $out;
}
function lead_reassign_pending($leadId) {
    return leads_try(fn() => ops_one("SELECT * FROM lead_reassign_requests WHERE lead_id=? AND status='PENDING' ORDER BY id DESC LIMIT 1", [(int)$leadId]), null) ?: null;
}

// Change who a lead belongs to. Returns ['ok'=>'done'|'requested'] or ['err'=>…].
//   - nobody owns it yet         → allocated at once (that is allocation, not reassignment)
//   - the actor manages this lead → reassigned at once, with the reason in its history
//   - anyone else                 → a request; the lead stays with its owner until a manager approves
function lead_change_owner($leadId, $toUserId, $reason = '') {
    $l = lead_row($leadId);
    if (!$l) return ['err' => 'That lead no longer exists.'];
    $to = ops_one("SELECT * FROM users WHERE id=? AND is_active=1", [(int)$toUserId]);
    if (!$to) return ['err' => 'Choose an active person to give it to.'];
    $from = (int)($l['owner_user_id'] ?? 0);
    if ($from === (int)$to['id']) return ['ok' => 'same'];
    //  Owner, 26 Nov 2026 (LP-20): never to someone who could not open it afterwards.
    if (function_exists('sales_handover_problem') && ($hp = sales_handover_problem($to, (int)($l['office_id'] ?? 0), (string)($l['sbu'] ?? ''), 'lead')) !== '')
        return ['err' => $hp];
    $me = current_user(); $reason = trim((string)$reason);
    $apply = function () use ($l, $to, $reason, $me, $from) {
        db()->prepare("UPDATE leads SET owner_user_id=?, owner_name=?, updated_at=? WHERE id=?")
            ->execute([(int)$to['id'], substr(user_name($to), 0, 150), date('c'), (int)$l['id']]);
        if (function_exists('act_log'))
            act_log('LEAD', (int)$l['id'], 'OWNER', ($from ? 'Reassigned from ' . ($l['owner_name'] ?: 'its owner') . ' to ' : 'Allocated to ') . user_name($to)
                . ' by ' . user_name($me) . ($reason !== '' ? ' — ' . $reason : ''));
    };
    if (!$from) { $apply(); return ['ok' => 'done']; }
    if ($l['status'] !== 'OPEN') return ['err' => 'This lead is ' . strtolower((string)$l['status']) . ' — a closed lead is not reassigned.'];
    if ($reason === '') return ['err' => 'Say why it is being reassigned — the manager who approves it reads this.'];
    if (lead_user_is_manager_for($l, $me)) {
        $apply();
        leads_try(fn() => db()->prepare("UPDATE lead_reassign_requests SET status='CANCELLED', decided_by=?, decided_at=?, decision_note=? WHERE lead_id=? AND status='PENDING'")
            ->execute([user_name($me), date('c'), 'Reassigned directly by a manager', (int)$l['id']]), null);
        return ['ok' => 'done'];
    }
    if (lead_reassign_pending((int)$l['id'])) return ['err' => 'A reassignment of this lead is already waiting for a manager. It can be changed after that is decided.'];
    db()->prepare("INSERT INTO lead_reassign_requests (lead_id, from_user_id, to_user_id, reason, requested_by_id, requested_by, status, created_at)
                   VALUES (?,?,?,?,?,?,'PENDING',?)")
        ->execute([(int)$l['id'], $from, (int)$to['id'], substr($reason, 0, 500), (int)($me['id'] ?? 0), substr(user_name($me), 0, 150), date('c')]);
    if (function_exists('act_log'))
        act_log('LEAD', (int)$l['id'], 'OWNER', user_name($me) . ' asked to reassign it to ' . user_name($to) . ' — waiting for a manager — ' . $reason);
    foreach (lead_reassign_approvers($l, (int)($me['id'] ?? 0)) as $ap) {
        if (trim((string)($ap['email'] ?? '')) === '' || !function_exists('ops_mail')) continue;
        ops_mail($ap['email'], 'Approve a lead reassignment: ' . $l['ref'],
            "Hello,\n\n" . user_name($me) . " asks to reassign lead {$l['ref']} ({$l['company_name']}) from " . ($l['owner_name'] ?: 'its owner')
            . ' to ' . user_name($to) . ".\nReason: $reason\n\nOpen the lead in " . (function_exists('app_name') ? app_name() : 'the application') . " to approve or reject it.\n",
            '', 'LEAD_REASSIGN');
    }
    return ['ok' => 'requested'];
}

// A manager decides a waiting reassignment. Rejecting needs a reason.
function lead_reassign_decide($reqId, $approve, $note = '') {
    $r = leads_try(fn() => ops_one("SELECT * FROM lead_reassign_requests WHERE id=?", [(int)$reqId]), null);
    if (!$r || $r['status'] !== 'PENDING') return ['err' => 'That request has already been decided.'];
    $l = lead_row((int)$r['lead_id']); $me = current_user(); $note = trim((string)$note);
    if (!$l) return ['err' => 'That lead no longer exists.'];
    if (!lead_user_is_manager_for($l, $me)) return ['err' => 'Only a manager over this lead can decide its reassignment.'];
    if ((int)$r['requested_by_id'] === (int)($me['id'] ?? 0) && !(function_exists('is_master') && is_master()))
        return ['err' => 'You asked for this reassignment, so another manager decides it.'];
    $close = function ($status, $why) use ($r, $me) {
        db()->prepare("UPDATE lead_reassign_requests SET status=?, decided_by=?, decided_at=?, decision_note=? WHERE id=? AND status='PENDING'")
            ->execute([$status, user_name($me), date('c'), substr($why, 0, 500), (int)$r['id']]);
    };
    if (!$approve) {
        if ($note === '') return ['err' => 'Say why it is rejected — the person who asked reads this.'];
        $close('REJECTED', $note);
        if (function_exists('act_log')) act_log('LEAD', (int)$l['id'], 'OWNER', 'Reassignment rejected by ' . user_name($me) . ' — ' . $note);
        return ['ok' => 'rejected'];
    }
    // The lead moved on while the request waited: nothing to approve any more.
    if ($l['status'] !== 'OPEN' || (int)$l['owner_user_id'] !== (int)$r['from_user_id']) {
        $close('CANCELLED', 'The lead had changed since it was asked');
        return ['err' => 'The lead has changed since this was asked (closed, or given to someone else), so the request is closed.'];
    }
    $to = ops_one("SELECT * FROM users WHERE id=? AND is_active=1", [(int)$r['to_user_id']]);
    if (!$to) { $close('CANCELLED', 'The person it was to go to is no longer active'); return ['err' => 'That person is no longer active, so the request is closed.']; }
    //  Owner, 26 Nov 2026 (LP-20): a request asked before this rule still cannot hand the
    //  lead to someone who could not open it.
    if (function_exists('sales_handover_problem') && ($hp = sales_handover_problem($to, (int)($l['office_id'] ?? 0), (string)($l['sbu'] ?? ''), 'lead')) !== '') {
        $close('CANCELLED', $hp); return ['err' => $hp . ' The request is closed.'];
    }
    db()->prepare("UPDATE leads SET owner_user_id=?, owner_name=?, updated_at=? WHERE id=?")
        ->execute([(int)$to['id'], substr(user_name($to), 0, 150), date('c'), (int)$l['id']]);
    $close('APPROVED', $note);
    if (function_exists('act_log'))
        act_log('LEAD', (int)$l['id'], 'OWNER', 'Reassigned from ' . ($l['owner_name'] ?: 'its owner') . ' to ' . user_name($to)
            . ' — approved by ' . user_name($me) . ' (asked by ' . $r['requested_by'] . ': ' . $r['reason'] . ')' . ($note !== '' ? ' — ' . $note : ''));
    return ['ok' => 'approved'];
}
// The requests waiting on the person signed in (for the Approvals inbox).
function lead_reassign_waiting_on_me() {
    $me = current_user(); if (!$me) return [];
    $rows = leads_try(fn() => ops_all("SELECT r.*, l.ref, l.company_name, l.owner_name, l.office_id, l.sbu, l.owner_user_id, l.status lead_status
                                       FROM lead_reassign_requests r JOIN leads l ON l.id=r.lead_id WHERE r.status='PENDING' ORDER BY r.id"), []) ?: [];
    $out = [];
    foreach ($rows as $r) {
        if ((int)$r['requested_by_id'] === (int)$me['id'] && !(function_exists('is_master') && is_master())) continue;
        if (lead_user_is_manager_for($r, $me)) $out[] = $r;
    }
    return $out;
}

// ---- Pipelines and stages --------------------------------------------------
function pipelines_all($kind = 'LEAD') {
    leads_migrate();
    return leads_try(fn() => ops_all(
        "SELECT * FROM pipelines WHERE entity_kind=? AND active=1 ORDER BY is_default DESC, name", [$kind]));
}

function pipeline_default($kind = 'LEAD') {
    $all = pipelines_all($kind);
    return $all ? $all[0] : null;
}

function pipeline_stages($pipelineId) {
    leads_migrate();
    return leads_try(fn() => ops_all(
        "SELECT * FROM pipeline_stages WHERE pipeline_id=? AND active=1 ORDER BY seq, id", [(int)$pipelineId]));
}

function stage_row($stageId) {
    return leads_try(fn() => ops_one("SELECT * FROM pipeline_stages WHERE id=?", [(int)$stageId]), null) ?: null;
}

// ---- Reading ---------------------------------------------------------------
function lead_ref_next() {
    $y = date('Y');
    $n = (int)ops_val("SELECT COUNT(*) FROM leads WHERE ref LIKE ?", ["L-$y-%"]);
    do { $n++; $ref = sprintf('L-%s-%04d', $y, $n); }
    while ((int)ops_val("SELECT COUNT(*) FROM leads WHERE ref=?", [$ref]) > 0);
    return $ref;
}

// The filter, built once. Counting rows and fetching a page of them must ask
// the same question or the pager lies about how many pages there are.
function leads_where($filter = []) {
    [$sw, $sa] = scope_sales_clause('l');
    $w = [$sw]; $a = $sa;
    if (!empty($filter['status'])) { $w[] = 'l.status = ?'; $a[] = $filter['status']; }
    if (!empty($filter['open']))   { $w[] = "l.status = 'OPEN'"; }
    if (!empty($filter['pipeline'])) { $w[] = 'l.pipeline_id = ?'; $a[] = (int)$filter['pipeline']; }
    if (!empty($filter['owner']))  { $w[] = 'l.owner_user_id = ?'; $a[] = (int)$filter['owner']; }
    //  A KPI card's own rows (owner, 26 Nov 2026 — OS22-06): the ids the card counted.
    if (array_key_exists('ids', $filter)) {
        $ids = array_values(array_filter(array_map('intval', (array)$filter['ids'])));
        $w[] = $ids ? 'l.id IN (' . implode(',', $ids) . ')' : '1=0';
    }
    if (!empty($filter['q'])) {
        $w[] = '(l.company_name LIKE ? OR l.contact_name LIKE ? OR l.ref LIKE ? OR l.contact_email LIKE ?)';
        $like = '%' . $filter['q'] . '%'; array_push($a, $like, $like, $like, $like);
    }
    // Financial-year window (empty when "All years").
    if (!empty($filter['fy_from']))    { $w[] = 'l.created_at >= ?'; $a[] = $filter['fy_from']; }
    if (!empty($filter['fy_to_excl'])) { $w[] = 'l.created_at < ?';  $a[] = $filter['fy_to_excl']; }
    return [implode(' AND ', $w), $a];
}

const LEADS_FROM = "FROM leads l
         LEFT JOIN pipeline_stages s ON s.id = l.stage_id
         LEFT JOIN pipelines p ON p.id = l.pipeline_id
         LEFT JOIN offices o ON o.id = l.office_id
         LEFT JOIN business_partners bp ON bp.id = l.partner_id";

const LEADS_SELECT = "SELECT l.*, s.name stage_name, s.kind stage_kind, s.probability, s.sla_days, s.seq stage_seq,
                p.name pipeline_name, o.name office_name, bp.display_name, bp.legal_name ";

// $tail is an ORDER BY / LIMIT built by the register component from its own
// whitelist. Nothing from the address bar arrives here as SQL.
function leads_all($filter = [], $tail = '') {
    leads_migrate();
    [$w, $a] = leads_where($filter);
    $order = $tail ?: " ORDER BY (l.status='OPEN') DESC, s.seq, l.value DESC, l.id DESC";
    return leads_try(fn() => ops_all(LEADS_SELECT . LEADS_FROM . " WHERE $w" . $order, $a));
}

function leads_count($filter = []) {
    leads_migrate();
    [$w, $a] = leads_where($filter);
    return (int)leads_try(fn() => ops_val("SELECT COUNT(*) " . LEADS_FROM . " WHERE $w", $a), 0);
}

function lead_row($id) {
    leads_migrate();
    return leads_try(fn() => ops_one(
        "SELECT l.*, s.name stage_name, s.kind stage_kind, s.probability, s.sla_days,
                p.name pipeline_name, o.name office_name, bp.display_name, bp.legal_name
         FROM leads l
         LEFT JOIN pipeline_stages s ON s.id = l.stage_id
         LEFT JOIN pipelines p ON p.id = l.pipeline_id
         LEFT JOIN offices o ON o.id = l.office_id
         LEFT JOIN business_partners bp ON bp.id = l.partner_id
         WHERE l.id=?", [(int)$id]), null) ?: null;
}

function lead_history($id) {
    return leads_try(fn() => ops_all(
        "SELECT * FROM lead_stage_history WHERE lead_id=? ORDER BY id DESC", [(int)$id]));
}

// How long it has sat where it is. The number behind "this one has gone quiet".
function lead_days_in_stage($l, $today = null) {
    $since = trim((string)($l['stage_since'] ?? '')) ?: (string)($l['created_at'] ?? '');
    if ($since === '') return 0;
    return (int)floor(((strtotime($today ?: 'now')) - strtotime($since)) / 86400);
}

// Past the stage's own service level. Not "overdue" — a stage decides its own.
function lead_stalled($l, $today = null) {
    $sla = (int)($l['sla_days'] ?? 0);
    return ($l['status'] ?? '') === 'OPEN' && $sla > 0 && lead_days_in_stage($l, $today) > $sla;
}

// DEF-SAL-031 — an open lead whose "Expected to close" date has passed. It was not
// flagged anywhere, so a lead expected in 2019 looked as healthy as one due next month.
function lead_close_overdue($l, $today = null) {
    $ec = substr(trim((string)($l['expected_close'] ?? '')), 0, 10);
    return ($l['status'] ?? '') === 'OPEN' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $ec) && $ec < ($today ?: date('Y-m-d'));
}

// Module 17 — the open leads that need attention NOW: past their stage service
// level, or with a follow-up date (next_action_on) that has come and gone. The
// second signal finally reads next_action_on, which was stored and shown as "it
// drives your follow-up list" but which no query anywhere actually read. Read-only;
// a lead is never auto-closed — this is the weekly working list the owner clears.
function leads_due($today = null) {
    $today = $today ?: date('Y-m-d');
    $out = [];
    foreach (leads_all(['open' => 1]) as $l) {
        $reasons = [];
        if (lead_stalled($l, $today))
            $reasons[] = 'past its ' . (int)$l['sla_days'] . '-day stage service level';
        $na = substr(trim((string)($l['next_action_on'] ?? '')), 0, 10);
        if ($na !== '' && $na < $today)
            $reasons[] = 'follow-up was due ' . fdate($na) . (trim((string)($l['next_action'] ?? '')) !== '' ? ' — ' . $l['next_action'] : '');
        if (lead_close_overdue($l, $today))
            $reasons[] = 'expected to close by ' . fdate(substr((string)$l['expected_close'], 0, 10)) . ' — that date has passed';
        if (!$reasons) continue;
        $out[] = $l + ['due_reasons' => $reasons, 'due_days' => lead_days_in_stage($l, $today)];
    }
    usort($out, fn($a, $b) => (int)$b['due_days'] <=> (int)$a['due_days']);   // most urgent first
    return $out;
}
function leads_due_count($today = null) { return count(leads_due($today)); }

// ---- Scoring — a rules engine that shows its working ------------------------
// Deliberately not "AI". There is no outcome history to learn from yet, and a
// score whose reasoning cannot be read is a score nobody acts on. Every rule
// returns the sentence that justifies it.
function lead_score($l) {
    $score = 0; $why = [];
    $stageP = (int)($l['probability'] ?? 0);
    if ($stageP) { $score += (int)round($stageP * 0.4); $why[] = "stage suggests {$stageP}%"; }

    $val = (float)($l['value'] ?? 0);
    if ($val >= 1000000)   { $score += 20; $why[] = 'large value'; }
    elseif ($val >= 250000){ $score += 12; $why[] = 'good value'; }
    elseif ($val > 0)      { $score += 5;  $why[] = 'value recorded'; }
    else                   { $why[] = 'no value recorded'; }

    // Somebody actually talking to them is the strongest signal we have.
    //  DEF-21 (21 Nov 2026): this read only the conversations logged against the
    //  lead's CLIENT, so a lead with no client yet — most leads — said "nobody has
    //  logged a conversation" while its own History showed the call. It now takes
    //  the later of the two: the client's last touch (as before) and the last
    //  conversation logged on the lead itself.
    $touch = function_exists('act_last_touch') && !empty($l['partner_id'])
        ? act_last_touch((int)$l['partner_id']) : '';
    $own = !empty($l['id']) ? lead_last_conversation((int)$l['id']) : '';
    if ($own !== '' && ($touch === '' || strcmp(substr($own, 0, 19), substr($touch, 0, 19)) > 0)) $touch = $own;
    $days = $touch ? (int)floor((time() - strtotime($touch)) / 86400) : null;
    if ($days === null)   { $why[] = 'nobody has logged a conversation'; }
    elseif ($days <= 7)   { $score += 20; $why[] = 'spoken to this week'; }
    elseif ($days <= 30)  { $score += 10; $why[] = "last spoken to {$days} days ago"; }
    else                  { $score -= 10; $why[] = "silent for {$days} days"; }

    if (lead_stalled($l)) { $score -= 15; $why[] = 'past this stage\'s service level'; }
    if (trim((string)($l['expected_close'] ?? '')) !== '' && $l['expected_close'] >= date('Y-m-d')) {
        $score += 10; $why[] = 'has a close date in the future';
    }
    if (trim((string)($l['contact_email'] ?? '')) === '' && trim((string)($l['contact_phone'] ?? '')) === '') {
        $score -= 15; $why[] = 'no way to contact them';
    }
    return ['score' => max(0, min(100, $score)), 'why' => $why];
}

//  DEF-21 — the last conversation logged by a person on the lead itself: the same
//  entries its History shows as a call, WhatsApp, e-mail, meeting or site visit
//  (a "note to self" and the system's own lines are not a conversation).
const LEAD_CONVERSATION_KINDS = ['CALL', 'WHATSAPP', 'EMAIL', 'MEETING', 'VISIT'];
function lead_last_conversation($leadId) {
    if ((int)$leadId <= 0 || !function_exists('act_migrate')) return '';
    act_migrate();
    $in = "'" . implode("','", LEAD_CONVERSATION_KINDS) . "'";
    return (string)leads_try(fn() => ops_val("SELECT MAX(occurred_at) FROM activities
        WHERE entity_kind='LEAD' AND entity_id=? AND COALESCE(auto,0)=0 AND kind IN ($in)", [(int)$leadId]), '');
}

// ---- Writing ---------------------------------------------------------------
// Duplicate detection on the way in, reusing the engine the partner master
// already has, so a lead for a company we already deal with says so before
// somebody builds a parallel relationship.
function lead_possible_duplicate($company, $email = '') {
    $company = trim((string)$company);
    if ($company === '') return null;
    if (function_exists('find_duplicate_partner')) {
        $hit = find_duplicate_partner($company, '', '', '', 0);
        //  Batch 3 (F6) — the confidence travels with the answer so a caller can
        //  tell "this IS them" from "this might be them". Additive: the existing
        //  three keys are unchanged.
        if ($hit) return ['kind' => 'partner', 'by' => $hit['by'], 'row' => $hit['row'],
                          'confidence' => (string)($hit['confidence'] ?? 'POSSIBLE')];
    }
    //  Owner, 21 Nov 2026 (Q-02): "Sunrise Valves" is the same name as an open lead
    //  for "Sunrise Valves Pvt Ltd" — compared without Pvt Ltd / Ltd / LLP / Co / Inc
    //  and punctuation (normalize_name), as the customer list already is.
    $norm = normalize_name($company);
    if ($norm === '') return null;
    foreach (leads_try(fn() => ops_all("SELECT id, ref, company_name, status FROM leads WHERE status='OPEN' ORDER BY id"), []) ?: [] as $l)
        if (normalize_name($l['company_name']) === $norm) return ['kind' => 'lead', 'by' => 'name', 'row' => $l];
    return null;
}

//  The checks a lead's own boxes need, the same on create and on edit (test book
//  SALA-002 / SALA-003): a real calendar date (29 Feb 2027 and 2026-13-45 are not),
//  and a value that is not below zero. '' = fine.
function lead_real_date($d) {
    $d = trim((string)$d);
    return $d === '' || (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]));
}
function lead_fields_err(array $b) {
    if (array_key_exists('value', $b) && trim((string)$b['value']) !== '' && (!is_numeric(str_replace(',', '', (string)$b['value'])) || (float)str_replace(',', '', (string)$b['value']) < 0))
        return 'The value must be an amount of 0 or more.';
    foreach (['expected_close' => 'The expected close date', 'next_action_on' => 'The next follow-up date'] as $k => $w)
        if (array_key_exists($k, $b) && !lead_real_date($b[$k])) return $w . ' is not a real date.';
    return '';
}
//  D4 (owner, 21 Nov 2026 — findings QL-01, "as recommended"): ONE rule and ONE word,
//  "Mobile", for the number on Sales screens. An Indian mobile is 10 digits starting
//  6–9 (+91 / 0 in front is fine); a number of another country is written with + and
//  its code. '' = fine. $required: the quick lead must have one. Existing records are
//  not touched: an edit is checked only when the number itself is changed.
function sales_mobile_problem($phone, $required = false) {
    $phone = trim((string) $phone);
    if ($phone === '') return $required ? 'A mobile number is needed — 10 digits. It is how the lead is called and messaged.' : '';
    $d = preg_replace('/\D+/', '', $phone);
    if ($phone[0] === '+' && strpos(preg_replace('/\s+/', '', $phone), '+91') !== 0) return strlen($d) >= 8 ? '' : 'That mobile number looks short.';
    if (strlen($d) === 12 && substr($d, 0, 2) === '91') $d = substr($d, 2);
    if (strlen($d) === 11 && $d[0] === '0') $d = substr($d, 1);
    if (strlen($d) < 10) return 'That mobile number looks short — 10 digits, please.';
    if (strlen($d) > 10 || !preg_match('/^[6-9]/', $d))
        return 'That does not look like a mobile number — 10 digits starting 6, 7, 8 or 9 (a number in another country: start with + and its code).';
    return '';
}

//  DEF-15 (owner, 21 Nov 2026) — a lead's business unit, set on the forms. The
//  choices are the company's business units (Masters), narrowed to the units this
//  person's data scope covers, as the branch list is narrowed to their branches.
function lead_sbu_options() {
    $all = function_exists('lk_options_or') ? lk_options_or('sbu', OPS_SBUS) : OPS_SBUS;
    $mine = function_exists('scope_sbus') ? scope_sbus() : 'ALL';
    if (is_array($mine) && $mine && !(function_exists('is_master') && is_master()))
        $all = array_intersect_key($all, array_flip(array_map('strval', $mine)));
    return $all;
}
//  '' = fine. A unit that is not on the list, or outside the person's scope, is refused.
function lead_sbu_err($sbu) {
    $sbu = trim((string)$sbu);
    if ($sbu === '') return '';
    return isset(lead_sbu_options()[$sbu]) ? '' : 'That ' . (function_exists('Tl') ? Tl('sbu') : 'business unit') . ' is not one you can choose.';
}

//  Possible duplicates for the full lead form — the quick lead's own check
//  (sx_lead_dupes: same name, same mobile on an open lead, a contact with that
//  mobile), owner-approved backend item 1 (21 Nov 2026). When a client on the
//  master is picked, the client itself is not a duplicate: only an open lead for
//  it, or one with the same mobile, is.
function lead_form_dupes(array $b) {
    if (!function_exists('sx_lead_dupes')) return [];
    $company = trim((string)($b['company_name'] ?? ''));
    $phone = trim((string)($b['contact_phone'] ?? ''));
    $pid = (int)($b['partner_id'] ?? 0);
    if ($pid) {
        $bp = ops_one("SELECT id, display_name, legal_name FROM business_partners WHERE id=?", [$pid]);
        if ($bp) $company = (string)($bp['display_name'] ?: $bp['legal_name']);
    }
    if ($company === '' && $phone === '') return [];
    $out = sx_lead_dupes($company, $phone, $pid);
    if ($pid) {
        //  Owner, 28 Nov 2026: a customer has been CHOSEN — another customer of the same name
        //  is no duplicate of this lead (the person already said which one is meant).
        $out = array_values(array_filter($out, fn($d) => strpos((string)$d['url'], '/partner?id=') === false));
        foreach (leads_try(fn() => ops_all("SELECT id, ref, company_name FROM leads WHERE status='OPEN' AND partner_id=? LIMIT 3", [$pid]), []) ?: [] as $l) {
            $u = '/lead?id=' . (int)$l['id'];
            if (!array_filter($out, fn($d) => $d['url'] === $u)) $out[] = ['text' => 'An open lead for this ' . Tl('client') . ': ' . $l['ref'] . ' — ' . $l['company_name'], 'url' => $u];
        }
    }
    return array_slice($out, 0, 6);
}

//  Owner, 28 Nov 2026 — ONE step for the lead, deal and enquiry forms: a customer picked
//  with "Use this customer" ($b['use_partner']) is the customer; a typed name that is
//  exactly one customer's name is attached to it; two or more customers with that name
//  are asked about once, on the form ('many'); "It is a new company" ($b['new_company'])
//  keeps the typed name. $b is changed in place: its customer field gets the id.
function sales_link_typed(array &$b, $idKey, $nameKey) {
    if (!function_exists('partner_resolve_typed')) return [];
    $use = (int) ($b['use_partner'] ?? 0);
    if ((int) ($b[$idKey] ?? 0) > 0 && !$use) return [];
    $r = partner_resolve_typed((string) ($b[$nameKey] ?? ''), $use, !empty($b['new_company']));
    if (!empty($r['linked'])) {
        $m = $r['linked'];
        $b[$idKey] = (string) $m['id'];
        $b[$nameKey] = $m['name'];
        $r['note'] = empty($r['picked']) ? 'Linked to ' . partner_match_words($m) . ' (same name).' : '';
    }
    return $r;
}
//  The History line for an automatic link (the person picked nothing; the name matched).
function sales_link_note($kind, $id, array $lk) {
    if (empty($lk['linked']) || !empty($lk['picked']) || !function_exists('act_log') || $id <= 0) return;
    try { act_log($kind, (int) $id, 'SYSTEM', 'Linked to ' . partner_match_words($lk['linked']) . ' — the name typed is that customer\'s name.', ['auto' => 1, 'partner_id' => (int) $lk['linked']['id']]); }
    catch (Throwable $e) {}
}

function lead_create(array $b) {
    leads_migrate();

    // WHO WE ARE CHASING — a company already on the master, or a new name.
    //  Reported: the company field was a plain box, so an existing customer got
    //  re-typed (often mis-spelled) as if we had never heard of them, and the
    //  lead never linked back to the customer it was really for. The form now
    //  offers the client master as a dropdown. When one is picked its own name
    //  is authoritative — the free-text box is ignored, exactly as the quotation
    //  screen already does — so the lead points at the real customer and the
    //  name cannot drift. Type a name instead and it is a fresh company or a
    //  person, with no master link, which is the whole point of a lead.
    $partnerId = (int)($b['partner_id'] ?? 0);
    $company   = trim((string)($b['company_name'] ?? ''));
    if ($partnerId) {
        $bp = ops_one("SELECT id, display_name, legal_name FROM business_partners WHERE id=? AND is_client=1", [$partnerId]);
        if ($bp) $company = (string)($bp['display_name'] ?: $bp['legal_name']);
        else     $partnerId = 0;   // a stale id is not a customer; fall back to the typed name
    }
    if ($company === '') return ['err' => 'A lead needs a company or person to chase. Pick one from the master, or type a name.'];
    if (($e = lead_fields_err($b)) !== '') return ['err' => $e];
    //  A person opens leads only in an office they work for — else the lead is saved and
    //  at once "outside your office" to its own maker (test book SALA-001).
    if (($b['office_id'] ?? '') !== '' && current_user() && function_exists('scope_office_allows') && !scope_office_allows((int)$b['office_id']))
        return ['err' => 'You can open leads only for your own office / branch. Pick your office, or ask that office to open it.'];
    $b['partner_id'] = $partnerId ?: null;

    $pipe = (int)($b['pipeline_id'] ?? 0) ?: (int)(pipeline_default()['id'] ?? 0);
    $stages = pipeline_stages($pipe);
    if (!$stages) return ['err' => 'That pipeline has no stages. Add some first.'];
    $stage = (int)($b['stage_id'] ?? 0) ?: (int)$stages[0]['id'];

    // Field #7 — manpower deputation. Man-month places people on the customer's
    // site, so the site details are required; man-day (or none) needs no site.
    $dep  = strtoupper(trim((string)($b['deputation_kind'] ?? '')));
    if (!isset(LEAD_DEPUTATION[$dep])) $dep = '';
    $site = trim((string)($b['site_location'] ?? ''));
    if ($dep === 'MANMONTH' && $site === '')
        return ['err' => 'A man-month deputation places people on the customer’s site, so the site details are required. Add them, or choose man-day.'];
    if ($dep !== 'MANMONTH') $site = '';   // man-day / none carries no site
    $count = max(0, (int)($b['manpower_count'] ?? 0));
    // DEF-SAL-017 — a man-month deputation for nobody was saved without a word.
    if ($dep === 'MANMONTH' && $count < 1)
        return ['err' => 'A man-month deputation places people on the customer’s site — say how many (at least 1).'];
    $skills = trim((string)($b['manpower_skills'] ?? ''));

    $u = current_user();
    $ref = lead_ref_next();
    // Who it is allocated to. A posted id wins; otherwise it belongs to whoever
    // is entering it, which is the common case and the right default.
    $ownerId = ($b['owner_user_id'] ?? '') !== '' ? (int)$b['owner_user_id'] : (int)($u['id'] ?? 0);
    $ownerNm = '';
    if ($ownerId) {
        $ou = ops_one("SELECT * FROM users WHERE id=? AND is_active=1", [$ownerId]);
        if ($ou) $ownerNm = user_name($ou);
        else { $ownerId = (int)($u['id'] ?? 0); $ownerNm = $u ? user_name($u) : ''; }
        //  Owner, 26 Nov 2026 (LP-20): a lead given to someone else at once must go to a
        //  person who can open that branch's (and unit's) leads.
        $leadOffice = ($b['office_id'] ?? '') !== '' ? (int)$b['office_id'] : (int)($u['home_office_id'] ?? 0);
        if ($ou && $u && $ownerId !== (int)($u['id'] ?? 0) && function_exists('sales_handover_problem')
            && ($hp = sales_handover_problem($ou, $leadOffice, trim((string)($b['sbu'] ?? '')), 'lead')) !== '')
            return ['err' => $hp];
    }
    db()->prepare("INSERT INTO leads
        (ref,pipeline_id,stage_id,company_name,partner_id,contact_name,contact_email,contact_phone,
         source,source_note,requirement,value,expected_close,owner_user_id,owner_name,office_id,sbu,
         deputation_kind,manpower_count,manpower_skills,site_location,
         status,stage_since,next_action_on,next_action,created_by,created_at,updated_at)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?, 'OPEN', ?,?,?,?,?,?)")
        ->execute([$ref, $pipe, $stage, substr($company, 0, 200),
            (int)($b['partner_id'] ?? 0) ?: null,
            substr(trim((string)($b['contact_name'] ?? '')), 0, 150),
            substr(trim((string)($b['contact_email'] ?? '')), 0, 200),
            substr(trim((string)($b['contact_phone'] ?? '')), 0, 60),
            (string)($b['source'] ?? ''), substr(trim((string)($b['source_note'] ?? '')), 0, 200),
            (string)($b['requirement'] ?? ''),
            (float)($b['value'] ?? 0), (string)($b['expected_close'] ?? ''),
            // The id and the name must come from the SAME place or they drift:
            // allocate to Nisha and the row could still read "admin".
            $ownerId, substr($ownerNm, 0, 150),
            ($b['office_id'] ?? '') !== '' ? (int)$b['office_id'] : (($u['home_office_id'] ?? null) ?: null),
            (string)($b['sbu'] ?? ''),
            $dep, $count, $skills, substr($site, 0, 300),
            date('c'),
            (string)($b['next_action_on'] ?? ''), substr(trim((string)($b['next_action'] ?? '')), 0, 255),
            $u ? user_name($u) : 'system', date('c'), date('c')]);
    $id = (int)db()->lastInsertId();
    if (function_exists('custom_save')) custom_save('lead', $id, $b);
    if (function_exists('act_log'))
        act_log('LEAD', $id, 'SYSTEM', 'Lead ' . $ref . ' created — ' . $company,
                ['auto' => 1, 'partner_id' => (int)($b['partner_id'] ?? 0) ?: null,
                 'body' => (string)($b['requirement'] ?? '')]);
    // Tell Ads Pro this exists. Queued, never sent from here — a save must not
    // wait on another server, and must not fail because that server is down.
    if (function_exists('ads_queue_lead')) ads_queue_lead($id, 'Lead created');
    return ['id' => $id, 'ref' => $ref];
}

// The ways you can reach a prospect, and the sensible default follow-up gap for
// each. A phone call you say you will "follow up on" usually means in a couple
// of days; a WhatsApp, sooner. The gap only pre-fills a date the user can change.
const LEAD_CONTACT_METHODS = [
    'CALL'     => 'Telephone call',
    'WHATSAPP' => 'WhatsApp',
    'EMAIL'    => 'E-mail',
    'MEETING'  => 'Meeting',
    'VISIT'    => 'Site visit',
    'NOTE'     => 'Note to self',
];
// How the prospect prefers to be reached — a shorter list, because "meet me"
// is not a channel you pick up the phone and choose.
const LEAD_PREF_CONTACT = [
    'CALL'     => 'Telephone',
    'WHATSAPP' => 'WhatsApp',
    'EMAIL'    => 'E-mail',
];

// Logging a conversation — the thing a CRM is for and the thing this one could
// not do. It writes to the shared activity timeline (so it also shows on
// Customer 360) and, when a next step is given, sets the lead's follow-up so
// nobody has to remember it. Everything is optional except that SOMETHING was
// said: a blank note on a call is still a useful record that the call happened.
function lead_log_contact($leadId, array $b = []) {
    leads_migrate();
    $l = lead_row($leadId);
    if (!$l) return ['err' => 'That lead no longer exists.'];

    $method = (string)($b['method'] ?? 'CALL');
    if (!isset(LEAD_CONTACT_METHODS[$method])) $method = 'NOTE';
    $dir  = in_array(($b['direction'] ?? ''), ['IN', 'OUT'], true) ? (string)$b['direction'] : '';
    $note = trim((string)($b['note'] ?? ''));
    $when = trim((string)($b['occurred_on'] ?? '')) ?: date('Y-m-d');
    // A typed date is a day; the timeline sorts on a full timestamp, so keep the
    // time-of-day when the day is today and pin older days to their noon.
    $occurredAt = (substr($when, 0, 10) === date('Y-m-d')) ? date('c') : ($when . 'T12:00:00');

    // The method and the direction are shown as their own tags on the timeline,
    // so the subject need not repeat them — it carries who, which they do not.
    $who = trim((string)($b['with_whom'] ?? ''));
    $subject = $who !== '' ? $who : LEAD_CONTACT_METHODS[$method];

    if (function_exists('act_log'))
        act_log('LEAD', (int)$l['id'], $method, $subject, [
            'direction'  => $dir,
            'body'       => $note,
            'occurred_at'=> $occurredAt,
            'outcome'    => (string)($b['outcome'] ?? ''),
            'with_whom'  => $who ?? '',
            // How long it took — the raw material of the "effort to win" figure.
            'duration_mins' => max(0, (int)($b['time_spent'] ?? 0)),
            'partner_id' => $l['partner_id'] ?: null,
            'office_id'  => $l['office_id'] ?? '',
            'sbu'        => $l['sbu'] ?? '',
        ]);

    // The follow-up. If they told us the next step, record it on the lead so it
    // drives the "what needs chasing" list — this is the bit people forget.
    $nextAction = trim((string)($b['next_action'] ?? ''));
    $nextOn     = trim((string)($b['next_action_on'] ?? ''));
    // …and on the contact itself, so the list of contacts shows what was agreed each time.
    if ($nextAction !== '' || $nextOn !== '') {
        try {
            $aid = (int)ops_val("SELECT MAX(id) FROM activities WHERE entity_kind='LEAD' AND entity_id=? AND auto=0", [(int)$l['id']]);
            if ($aid) db()->prepare("UPDATE activities SET next_step=?, next_step_on=? WHERE id=?")
                          ->execute([mb_substr($nextAction, 0, 255), substr($nextOn, 0, 10), $aid]);
        } catch (Throwable $e) { /* the column arrives with the next migrate */ }
    }
    $sets = []; $args = [];
    if ($nextAction !== '' || $nextOn !== '') {
        $sets[] = 'next_action=?';    $args[] = substr($nextAction, 0, 255);
        $sets[] = 'next_action_on=?'; $args[] = $nextOn;
    }
    // Remember how they like to be reached, if the user set it here.
    if (isset(LEAD_PREF_CONTACT[$b['pref_contact'] ?? ''])) {
        $sets[] = 'pref_contact=?';   $args[] = (string)$b['pref_contact'];
    }
    if ($sets) {
        $args[] = date('c'); $args[] = (int)$l['id'];
        db()->prepare("UPDATE leads SET " . implode(',', $sets) . ", updated_at=? WHERE id=?")->execute($args);
    }
    return ['ok' => true];
}

// Every contact logged on a lead — calls, messages, meetings, visits, notes —
// newest first, with what was agreed each time. The system's own entries
// (created, moved, won) are History's, not Contacts'.
function lead_contacts($leadId) {
    if (!function_exists('act_migrate')) return [];
    $kinds = "'" . implode("','", array_keys(LEAD_CONTACT_METHODS)) . "'";
    try {
        return ops_all("SELECT * FROM activities WHERE entity_kind='LEAD' AND entity_id=? AND auto=0 AND kind IN ($kinds)
                        ORDER BY occurred_at DESC, id DESC LIMIT 300", [(int)$leadId]) ?: [];
    } catch (Throwable $e) { return []; }
}
const LEAD_CONTACT_ICONS = ['CALL' => '📞', 'WHATSAPP' => '💬', 'EMAIL' => '✉️', 'MEETING' => '🤝', 'VISIT' => '📍', 'NOTE' => '📝'];
// "15 minutes", "1 hour 30 minutes", "Half a day" — how long a contact took.
function lead_minutes_words($m) {
    $m = (int)$m; if ($m <= 0) return '';
    if ($m === 240) return 'Half a day'; if ($m === 480) return 'A full day';
    $h = intdiv($m, 60); $r = $m % 60;
    return trim(($h ? $h . ' hour' . ($h > 1 ? 's' : '') : '') . ($r ? ' ' . $r . ' minutes' : ''));
}

// Quotations raised from this lead. Tolerant on purpose: a Sales-off install
// has no quotations table, and a database whose CRM tables have not been
// migrated yet has the table but not the lead_id column. Either way this means
// "none to show", never a 500 — and it must NEVER run the CRM migration itself.
// It is called on every lead view, and migrating on a hot read path runs dozens
// of extra queries and holds the one database connection far longer, which on a
// shared server is exactly how "too many connections" is provoked. The column
// is created the ordinary way, the first time any quotation screen is opened.
function lead_quotes($leadId) {
    try {
        return ops_all("SELECT id, quote_no, rev, status, total_amount, created_at
                        FROM quotations WHERE lead_id=? ORDER BY id DESC", [(int)$leadId]);
    } catch (Throwable $e) { return []; }
}

// Files on a lead (metadata only — the base64 bytes are never loaded into a list).
function lead_files($leadId) {
    try {
        return ops_all("SELECT id, lead_id, kind, file_name, mime, note, uploaded_by, uploaded_at
                        FROM lead_files WHERE lead_id=? ORDER BY id", [(int)$leadId]);
    } catch (Throwable $e) { return []; }
}
//  Files sent with a lead — from its Documents panel, or with the new-lead forms
//  ("Attach files (optional)", owner 20 Nov 2026). One place stores them, so the
//  8 MB ceiling, the kinds and the History line are the same wherever they come in.
//  Returns [attached count, skipped "name (why)" list].
function lead_attach_uploads($leadId, $files, $kind = '', $note = '') {
    $kind = isset(LEAD_FILE_KINDS[$kind]) ? $kind : 'ATTACHMENT';
    $note = trim((string)$note);
    $n = 0; $skipped = [];
    if (!$files || !is_array($files['tmp_name'] ?? null)) return [0, []];
    foreach ($files['tmp_name'] as $i => $tmp) {
        if (!$tmp || !is_uploaded_file($tmp)) continue;
        $size = (int)($files['size'][$i] ?? 0);
        if ($size <= 0) { $skipped[] = $files['name'][$i] . ' (the file is empty)'; continue; }
        if ($size > LEAD_FILE_MAX) { $skipped[] = $files['name'][$i] . ' (over ' . round(LEAD_FILE_MAX / 1048576) . ' MB)'; continue; }
        db()->prepare("INSERT INTO lead_files (lead_id,kind,file_name,mime,file_data,note,uploaded_by,uploaded_at) VALUES (?,?,?,?,?,?,?,?)")
            ->execute([(int)$leadId, $kind, mb_substr((string)$files['name'][$i], 0, 200),
                (string)($files['type'][$i] ?? ''), base64_encode((string)file_get_contents($tmp)),
                $note, user_name(current_user()), date('c')]);
        $n++;
    }
    if ($n && function_exists('act_log')) act_log('LEAD', (int)$leadId, 'FILE', $n . ' ' . strtolower(LEAD_FILE_KINDS[$kind]) . ' file(s) attached');
    return [$n, $skipped];
}
// Copy a lead's attachments onto a quote raised from it, once each. Called when
// a quote is created/prefilled from a lead, so the papers stay with the quote
// for future reference. `carried_to_quote` guards against copying on a revision.
function lead_files_carry_to_quote($leadId, $quoteId) {
    if (!$leadId || !$quoteId) return 0;
    try {
        $rows = ops_all("SELECT * FROM lead_files WHERE lead_id=? AND carried_to_quote=0", [(int)$leadId]);
        if (!$rows) return 0;
        $ins = db()->prepare("INSERT INTO quote_files (quote_id,kind,file_name,mime,file_data,note,share_with_inspector,uploaded_by,uploaded_at) VALUES (?,?,?,?,?,?,?,?,?)");
        $mk  = db()->prepare("UPDATE lead_files SET carried_to_quote=1 WHERE id=?");
        $n = 0;
        foreach ($rows as $f) {
            // A lead's REQUIREMENT/SPEC map to the quote's CLIENT_DOC/INSP_DOC; the rest stay a general attachment.
            $qk = $f['kind'] === 'SPEC' ? 'INSP_DOC' : ($f['kind'] === 'REQUIREMENT' ? 'CLIENT_DOC' : 'ATTACHMENT');
            $note = trim('From lead — ' . ($f['note'] ?: LEAD_FILE_KINDS[$f['kind']] ?? ''));
            $ins->execute([(int)$quoteId, $qk, $f['file_name'], $f['mime'], $f['file_data'], substr($note, 0, 255), 1, $f['uploaded_by'], date('c')]);
            $mk->execute([(int)$f['id']]);
            $n++;
        }
        return $n;
    } catch (Throwable $e) { return 0; }
}

// Moving a stage is where the rules live.
function lead_move($leadId, $stageId, array $b = []) {
    $l = lead_row($leadId);
    if (!$l) return ['err' => 'That lead no longer exists.'];
    if ($l['status'] !== 'OPEN') return ['err' => 'That lead is already ' . strtolower($l['status']) . '.'];
    $to = stage_row($stageId);
    if (!$to || (int)$to['pipeline_id'] !== (int)$l['pipeline_id'])
        return ['err' => 'That stage does not belong to this lead\'s pipeline.'];

    // Same reason as the opportunity board: a move to the stage it already sits
    // in is not a move, and recording one resets the clock that the stalled-lead
    // figures count from.
    if ((int)$to['id'] === (int)$l['stage_id'])
        return ['err' => 'This lead is already at "' . $to['name'] . '".'];

    // Winning means converting. A lead marked won that produced no customer is
    // the disconnection this whole module exists to remove.
    if ($to['kind'] === 'WON') return ['convert' => true, 'stage_id' => (int)$to['id']];

    if ($to['kind'] === 'LOST') {
        $reason = (string)($b['lost_reason'] ?? '');
        $problem = lead_lost_problem($l, $reason, (string)($b['lost_note'] ?? ''));
        if ($problem !== '') return ['err' => $problem];
        db()->prepare("UPDATE leads SET status='LOST', stage_id=?, lost_reason=?, lost_note=?,
                       stage_since=?, updated_at=? WHERE id=?")
            ->execute([(int)$to['id'], $reason, substr(trim((string)($b['lost_note'] ?? '')), 0, 500),
                       date('c'), date('c'), (int)$l['id']]);
        lead_record_move($l, $to);
        if (function_exists('act_log'))
            act_log('LEAD', (int)$l['id'], 'SYSTEM', 'Lead ' . $l['ref'] . ' lost',
                    ['auto' => 1, 'partner_id' => $l['partner_id'], 'outcome' => 'lost',
                     'body' => (string)($b['lost_note'] ?? '')]);
        if (function_exists('ads_queue_lead')) ads_queue_lead((int)$l['id'], 'Marked lost');
        return ['ok' => true];
    }

    db()->prepare("UPDATE leads SET stage_id=?, stage_since=?, updated_at=? WHERE id=?")
        ->execute([(int)$to['id'], date('c'), date('c'), (int)$l['id']]);
    lead_record_move($l, $to);
    if (function_exists('act_log'))
        act_log('LEAD', (int)$l['id'], 'SYSTEM',
                'Lead ' . $l['ref'] . ' moved to ' . $to['name'],
                ['auto' => 1, 'partner_id' => $l['partner_id']]);
    // A stage move can change what Ads Pro should call this contact — a lead that
    // reaches a stage with real probability is "qualified" over there, and that is
    // what stops it being advertised to as a stranger.
    if (function_exists('ads_queue_lead')) ads_queue_lead((int)$l['id'], 'Moved to ' . $to['name']);
    return ['ok' => true];
}

function lead_record_move($l, $to) {
    db()->prepare("INSERT INTO lead_stage_history
        (lead_id,from_stage_id,to_stage_id,from_name,to_name,days_in_previous,moved_by,moved_at)
        VALUES (?,?,?,?,?,?,?,?)")
        ->execute([(int)$l['id'], (int)$l['stage_id'] ?: null, (int)$to['id'],
                   (string)($l['stage_name'] ?? ''), (string)$to['name'],
                   lead_days_in_stage($l), user_name(current_user()), date('c')]);
}

// ---- Conversion — the point of the whole module ----------------------------
// A won lead becomes a customer AND an inquiry, carrying everything across.
// Nothing is retyped, and the funnel that already exists picks it up.
function lead_convert($leadId, array $b = []) {
    $l = lead_row($leadId);
    if (!$l) return ['err' => 'That lead no longer exists.'];
    if ($l['status'] === 'CONVERTED') return ['err' => 'That lead is already won — it is a customer now.'];
    // A lost lead is closed: it is reopened, by a manager with a reason, before
    // it can become a customer (D-22). It used to convert straight from lost.
    if ($l['status'] === 'LOST') return ['err' => 'This lead is marked lost. A manager reopens it first, with a reason — then it can be converted.'];

    $pdo = db();
    // Claim the lead before creating anything. Two people pressing Convert at the
    // same moment both read "not converted" above and each created a customer and
    // an enquiry (Sales audit SA-18). The conversion stamp is set here, only if it
    // is empty — or older than two minutes, so a conversion that died half-way
    // never leaves the lead stuck — and only the request that set it carries on.
    $claim = $pdo->prepare("UPDATE leads SET converted_at=? WHERE id=? AND status<>'CONVERTED'
                            AND (COALESCE(converted_at,'')='' OR converted_at < ?)");
    $claim->execute([date('c'), (int)$l['id'], date('c', time() - 120)]);
    if ($claim->rowCount() !== 1) return ['err' => 'Someone else is making this lead a customer right now, or has just done it.'];
    // A refusal after the claim gives the lead back.
    $release = function (array $r) use ($pdo, $l) {
        $pdo->prepare("UPDATE leads SET converted_at='' WHERE id=? AND status<>'CONVERTED'")->execute([(int)$l['id']]);
        return $r;
    };
    $partnerId = (int)($b['partner_id'] ?? 0) ?: (int)($l['partner_id'] ?? 0);

    // Either attach to a customer somebody picked, or create one.
    if (!$partnerId) {
        $name = trim((string)($b['company_name'] ?? $l['company_name']));
        if ($name === '') return $release(['err' => 'The customer needs a name.']);
        //  Phase 6 · Batch 3 (F5) — the same guard the rest of the application
        //  uses. Unlike the quotation path, a PERSON is standing here, so an
        //  authoritative identifier stops and names the record: they can point
        //  the lead at the existing customer, which the lead screen already
        //  offers, and convert again. Converting anyway would build a parallel
        //  relationship — two records, two sets of calls, two sets of figures.
        $near = null;
        //  Owner, 21 Nov 2026 (D1–D4): winning a customer needs its GSTIN and PAN
        //  (or a recorded reason), matched against the central customer list: the
        //  same GSTIN is that customer; the same PAN with a new GSTIN is a billing
        //  location of it; a similar name is allowed and recorded.
        $res = custid_resolve_new_customer($name, $b);
        if (!empty($res['err'])) return $release(['err' => $res['err'], 'loc_offer' => (int) ($res['offer']['id'] ?? 0)]);
        if (!empty($res['attach'])) { $partnerId = (int) $res['attach']; goto lead_convert_have_partner; }
        $near = $res['near'] ?? null;
        $code = gen_partner_code(($l['office_id'] ?? '') !== '' ? (int) $l['office_id'] : null, $name); // the one numbering rule
        //  The customer belongs to the lead's branch (test book SALA-011); payment terms are asked on its record.
        $pdo->prepare("INSERT INTO business_partners (code,legal_name,display_name,is_client,is_vendor,status,state,created_at)
                       VALUES (?,?,?,1,0,'ACTIVE',?,?)")
            ->execute([$code, $name, $name, (string)($b['state'] ?? ''), date('c')]);
        $partnerId = (int)$pdo->lastInsertId();
        custid_save($partnerId, $res['cid']);
        if (!empty($l['office_id'])) { try { $pdo->prepare("UPDATE business_partners SET home_branch_id=? WHERE id=? AND home_branch_id IS NULL")->execute([(int)$l['office_id'], $partnerId]); } catch (Throwable $e) {} }
        if (function_exists('partner_audit_created'))
            partner_audit_created($partnerId, 'Created by converting lead ' . (string)$l['ref']
                . ($near ? '. It looks similar to ' . trim((string)($near['code'] ?? '')) . ' — '
                           . (string)($near['legal_name'] ?? '') . ', which was already on file'
                         : ''));
        // The contact comes across too, or somebody types it again tomorrow.
        if (trim((string)$l['contact_name']) !== '') {
            try {
                $pdo->prepare("INSERT INTO partner_contacts (partner_id,name,email,mobile,is_primary)
                               VALUES (?,?,?,?,1)")
                    ->execute([$partnerId, $l['contact_name'], $l['contact_email'], $l['contact_phone']]);
            } catch (Throwable $e) { /* contact shape differs on an older install */ }
            //  The same check the registration form runs: this person already
            //  listed for another firm (same mobile or e-mail) is FLAGGED, not refused.
            if (function_exists('partner_contact_clash') && function_exists('flash')) {
                try { $cl = partner_contact_clash((string) $l['contact_phone'], (string) $l['contact_email'], $partnerId);
                      if ($cl) flash(partner_contact_clash_msg($cl), 'warning'); } catch (Throwable $e) {}
            }
        }
    }
    lead_convert_have_partner:

    // And an inquiry, so the funnel that already exists takes over.
    //
    // THE SUBJECT HAS TO SAY WHAT THE WORK IS. It used to read "From lead
    // L-2026-0011", which tells a reader nothing and — because the quotation
    // form takes its subject straight off the inquiry — meant the scope was
    // typed out a second time on the quote, having already been typed on the
    // lead. Where the lead came from is recorded in the notes below and in the
    // record links, so the subject is free to carry the work itself.
    $subject = trim(preg_replace('/\s+/', ' ', (string)$l['requirement']));
    if ($subject === '') $subject = 'From lead ' . $l['ref'];
    elseif (mb_strlen($subject) > 180) $subject = mb_substr($subject, 0, 177) . '...';

    //  WHO THE ENQUIRY IS ASSIGNED TO, AND WHICH BRANCH (owner, SAL-016, 12 Nov
    //  2026: "does not show … assigned to the lead's owner … nor our branch").
    //  A lead's owner can be a typed name with no login behind it; the enquiry
    //  then had nobody. Never blank now: the lead's owner, else the login whose
    //  name matches the typed one, else whoever presses the button. The branch
    //  follows the same person.
    [$assignTo, $assignOffice] = lead_enquiry_assignee($l);

    $inqId = null;
    try {
        // The same numbering every other enquiry takes. "Count the rows and add
        // one" issued the same number twice and wrote a second number format.
        $no = function_exists('crm_next_inquiry_no') ? crm_next_inquiry_no()
            : 'INQ-' . date('ym') . '-' . str_pad((string)((int)ops_val("SELECT COUNT(*) FROM crm_inquiries") + 1), 3, '0', STR_PAD_LEFT);
        $pdo->prepare("INSERT INTO crm_inquiries
            (inquiry_no,client_id,client_name,contact_name,contact_email,contact_mobile,subject,
             service_requirement,sbu,source,received_date,assigned_to,status,notes,created_by,created_at,office_id)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?, 'OPEN', ?,?,?,?)")
            ->execute([$no, $partnerId, $l['company_name'], $l['contact_name'], $l['contact_email'],
                       $l['contact_phone'],
                       $subject,
                       //  The enquiry form requires a business unit: the lead's, else the one chosen on the convert screen (SALA-011).
                       (string)$l['requirement'], (string)($l['sbu'] ?: ($b['sbu'] ?? '')), (string)$l['source'],
                       // assigned_to holds a person's id — it was given the owner's NAME,
                       // so a converted enquiry showed nobody as its owner.
                       date('Y-m-d'), $assignTo,
                       'Became a customer from lead ' . $l['ref'] . '.', user_name(current_user()), date('c'),
                       // the lead's branch, else its owner's, else whoever converts it
                       $assignOffice]);
        $inqId = (int)$pdo->lastInsertId();
        // Record the origin as a real link, not just the note above. Best-effort:
        // an older install without the column must still convert the lead.
        try { $pdo->prepare("UPDATE crm_inquiries SET lead_id=? WHERE id=?")->execute([(int)$leadId, $inqId]); }
        catch (Throwable $e) { /* lead_id column not present yet */ }
    } catch (Throwable $e) { /* CRM tables not built on this install */ }

    //  A won lead sits on its funnel's Won stage, not the open stage it was on (test book SALA-015:
    //  the Leads CSV showed "New enquiry" with status "Won — customer").
    $stageId = (int)($b['stage_id'] ?? 0);
    $wonStage = (int)ops_val("SELECT id FROM pipeline_stages WHERE pipeline_id=? AND kind='WON' ORDER BY seq, id LIMIT 1", [(int)($l['pipeline_id'] ?? 0)]);
    if (!$stageId || (($sr = stage_row($stageId)) && ($sr['kind'] ?? '') !== 'WON') || !$sr) $stageId = $wonStage ?: (int)$l['stage_id'];
    $pdo->prepare("UPDATE leads SET status='CONVERTED', stage_id=?, partner_id=?, converted_partner_id=?,
                   converted_inquiry_id=?, converted_at=?, converted_by=?, stage_since=?, updated_at=? WHERE id=?")
        ->execute([$stageId, $partnerId, $partnerId, $inqId, date('c'),
                   user_name(current_user()), date('c'), date('c'), (int)$l['id']]);

    // THE DEAL ALREADY OPENED FROM THIS LEAD NEEDS THE CUSTOMER TOO. Opening an
    // opportunity happens BEFORE the lead is converted — that is the normal
    // order, you work the deal and only make them a customer when it is real.
    // But the opportunity was created with no partner_id and nothing ever went
    // back to fill it in, so a deal that came from a lead reached Won and
    // stopped dead: "no customer on the master yet, so an order has nowhere to
    // point", with no screen anywhere that could set one. The conversion knows
    // the answer; it just never told the deal.
    try {
        $pdo->prepare("UPDATE opportunities SET partner_id=?, partner_name=?, updated_at=?
                       WHERE lead_id=? AND (partner_id IS NULL OR partner_id=0)")
            ->execute([$partnerId, (string)$l['company_name'], date('c'), (int)$l['id']]);
    } catch (Throwable $e) { /* opportunities not built on this install */ }

    // Converted here means "customer" over there, and a customer must stop being
    // advertised to as a prospect. Also queue the enquiry the conversion raised.
    if (function_exists('ads_queue_lead')) ads_queue_lead((int)$l['id'], 'Converted to a customer');
    if ($inqId && function_exists('ads_queue_inquiry')) ads_queue_inquiry($inqId, 'Raised by a conversion');

    $toStage = stage_row($stageId);
    if ($toStage) lead_record_move($l, $toStage);
    if (function_exists('act_log'))
        act_log('LEAD', (int)$l['id'], 'SYSTEM',
                'Lead ' . $l['ref'] . ' converted' . ($inqId ? ' — inquiry raised' : ''),
                ['auto' => 1, 'partner_id' => $partnerId, 'outcome' => 'won']);
    return ['ok' => true, 'partner_id' => $partnerId, 'inquiry_id' => $inqId];
}

// A quotation raised straight off a lead (its lead_id set) that is now ACCEPTED
// IS the moment that lead became a customer — but nothing sent the outcome back
// to the lead, so it sat at "Qualified/Open" forever while its own quote was won,
// and every screen that judges conversion by status='CONVERTED' / converted_*
// showed it as still in play. The quote's acceptance already landed the customer
// and (if there was a deal) won it; this closes the lead the same way lead_convert
// does — WITHOUT creating a second customer or raising a duplicate inquiry, because
// by acceptance time the customer exists and the quote already carries the work.
// Idempotent (a lead already CONVERTED/LOST is left alone) and best-effort: this
// must never block the acceptance it rides on.
// Owner, 12 Nov 2026 — "Even when the lead is marked as won it still shows … to
// move ahead. Also it shows in the qualified? is that OK" — No. Winning the DEAL
// a lead became never touched the lead (only winning its quotation did), so it
// stayed Open at Qualified with "Open the deal →". A won deal now closes its
// lead as CONVERTED (docs/03: "a WON stage means convert"): with the deal's
// customer when it has one — no second customer, no second enquiry — otherwise
// by the ordinary conversion. Idempotent; never blocks the deal's own move.
// Returns '' when the lead is (now) converted or there is none, else why not.
function lead_close_for_won_deal($oppId) {
    try {
        $o = ops_one("SELECT id, lead_id, partner_id, status FROM opportunities WHERE id=?", [(int)$oppId]);
        if (!$o || (int)$o['lead_id'] <= 0 || (string)$o['status'] !== 'WON') return '';
        $l = lead_row((int)$o['lead_id']);
        if (!$l || in_array((string)$l['status'], ['CONVERTED', 'LOST'], true)) return '';
        if ((int)$o['partner_id'] > 0) { lead_convert_on_quote_win((int)$l['id'], (int)$o['partner_id']); return ''; }
        $r = lead_convert((int)$l['id'], []);
        if (!empty($r['err'])) return 'The deal is won, but its lead ' . ($l['ref'] ?? '') . ' could not be closed: ' . $r['err'] . ' Open the lead and convert it.';
        //  The deal gets the customer the conversion made.
        $pid = (int)(ops_val("SELECT converted_partner_id FROM leads WHERE id=?", [(int)$l['id']]) ?: 0);
        if ($pid) db()->prepare("UPDATE opportunities SET partner_id=?, partner_name=COALESCE(NULLIF(partner_name,''),?), updated_at=? WHERE id=? AND (partner_id IS NULL OR partner_id=0)")
                      ->execute([$pid, (string)$l['company_name'], date('c'), (int)$o['id']]);
        return '';
    } catch (Throwable $e) { return ''; }
}
// Leads whose deal was won before this rule existed: closed the next time the
// board or the lead is opened.
function lead_close_won_deals_sweep($leadId = 0) {
    try {
        $rows = ops_all("SELECT o.id FROM opportunities o JOIN leads l ON l.id=o.lead_id
                          WHERE o.status='WON' AND l.status NOT IN ('CONVERTED','LOST')" . ($leadId ? " AND l.id=?" : "") . " LIMIT 50", $leadId ? [(int)$leadId] : []) ?: [];
        foreach ($rows as $r) lead_close_for_won_deal((int)$r['id']);
    } catch (Throwable $e) {}
}
//  [user id, office id] for the enquiry a won lead raises — see lead_convert().
function lead_enquiry_assignee(array $l) {
    $uid = (int) ($l['owner_user_id'] ?? 0);
    $nm  = trim((string) ($l['owner_name'] ?? ''));
    if (!$uid && $nm !== '') {
        try {
            foreach (ops_all("SELECT id, first_name, last_name, username FROM users WHERE COALESCE(is_active,1)=1") ?: [] as $u) {
                $full = trim((string) $u['first_name'] . ' ' . (string) $u['last_name']);
                if (strcasecmp($full, $nm) === 0 || strcasecmp((string) $u['username'], $nm) === 0) { $uid = (int) $u['id']; break; }
            }
        } catch (Throwable $e) { /* users shape differs */ }
    }
    if (!$uid) $uid = (int) (current_user()['id'] ?? 0);
    $office = (int) ($l['office_id'] ?? 0);
    if (!$office && $uid) $office = (int) (ops_val("SELECT home_office_id FROM users WHERE id=?", [$uid]) ?: 0);
    if (!$office) $office = (int) (current_user()['home_office_id'] ?? 0);
    return [$uid ?: null, $office ?: null];
}
function lead_convert_on_quote_win($leadId, $partnerId, $inquiryId = null) {
    $leadId = (int)$leadId; $partnerId = (int)$partnerId;
    if (!$leadId || !$partnerId) return false;
    $l = lead_row($leadId);
    if (!$l) return false;
    if (in_array(($l['status'] ?? ''), ['CONVERTED', 'LOST'], true)) return false; // already settled
    $pdo = db();
    // Move to the lead pipeline's WON stage if it has one, so the board shows it
    // left the funnel — otherwise keep whatever stage it is on.
    $stageId = (int)($l['stage_id'] ?? 0);
    if (function_exists('pipeline_stages')) {
        foreach (pipeline_stages((int)($l['pipeline_id'] ?? 0)) as $st)
            if (($st['kind'] ?? '') === 'WON') { $stageId = (int)$st['id']; break; }
    }
    $who = user_name(current_user()) ?: 'System (quotation won)';
    $pdo->prepare("UPDATE leads SET status='CONVERTED', stage_id=?,
                       partner_id=COALESCE(NULLIF(partner_id,0),?),
                       converted_partner_id=?,
                       converted_inquiry_id=COALESCE(converted_inquiry_id,?),
                       converted_at=?, converted_by=?, stage_since=?, updated_at=? WHERE id=?")
        ->execute([$stageId ?: null, $partnerId, $partnerId,
                   $inquiryId ? (int)$inquiryId : null,
                   date('c'), $who, date('c'), date('c'), $leadId]);
    // The deal opened from this lead needs the customer too (mirrors lead_convert).
    try {
        $pdo->prepare("UPDATE opportunities SET partner_id=?, partner_name=?, updated_at=?
                       WHERE lead_id=? AND (partner_id IS NULL OR partner_id=0)")
            ->execute([$partnerId, (string)($l['company_name'] ?? ''), date('c'), $leadId]);
    } catch (Throwable $e) { /* opportunities not built on this install */ }
    // A converted lead is a customer now — stop advertising to it as a prospect.
    if (function_exists('ads_queue_lead')) ads_queue_lead($leadId, 'Converted — its quotation was won');
    $to = function_exists('stage_row') ? stage_row($stageId) : null;
    if ($to) lead_record_move($l, $to);
    if (function_exists('act_log'))
        act_log('LEAD', $leadId, 'SYSTEM',
                'Lead ' . ($l['ref'] ?? '') . ' converted — its quotation was accepted',
                ['auto' => 1, 'partner_id' => $partnerId, 'outcome' => 'won']);
    return true;
}

// ---- The board -------------------------------------------------------------
// Grouped by stage, which is how a pipeline is read.
//  How many closed (won / not pursued) cards a board column draws; the rest are
//  one click away in the list.
const LEAD_BOARD_CLOSED_CAP = 30;

function lead_board($pipelineId = 0, array $fyWin = [], $only = false) {
    leads_migrate();
    $pipe = $pipelineId ?: (int)(pipeline_default()['id'] ?? 0);
    // If no pipeline was explicitly chosen and the default one holds no open
    // leads, show the pipeline that actually has the work. Without this, leads
    // stranded on a previous pipeline — e.g. after an industry template made a
    // NEW default pipeline (existing leads keep their old one on purpose) —
    // silently vanish from the board while the list still shows them.
    if (!$pipelineId) {
        $openHere = (int) leads_try(fn() => ops_val("SELECT COUNT(*) FROM leads WHERE status='OPEN' AND pipeline_id=?", [$pipe]), 0);
        if ($openHere === 0) {
            $alt = leads_try(fn() => ops_val("SELECT pipeline_id FROM leads WHERE status='OPEN' AND pipeline_id IS NOT NULL GROUP BY pipeline_id ORDER BY COUNT(*) DESC LIMIT 1"), null);
            if ($alt) $pipe = (int)$alt;
        }
    }
    $stages = pipeline_stages($pipe);
    //  THE YEAR IS RESPECTED (owner, 12 Nov 2026: "When Lead board filter with
    //  years the lead / new inquiry does not respect. It shows of 2026-27 also").
    //  Open leads are those created in the chosen year, like the List. So that
    //  work still being chased never silently drops off the board when the
    //  financial year turns, the board counts the open leads of OTHER years and
    //  says so, with one click to see all years.
    //  CARRIED FORWARD (owner's decision, 12 Nov 2026: "No open leads may be
    //  hidden for the new year"): an open lead created in an EARLIER year stays on
    //  the board, marked with the year it came from. "Only leads created in FY …"
    //  ($only) hides them when the person wants just that year's leads; the board
    //  then says how many it is not showing. A lead created AFTER the chosen year
    //  never appears on an earlier year's board.
    $fyF = ['fy_from' => $fyWin['from'] ?? '', 'fy_to_excl' => $fyWin['to_excl'] ?? ''];
    $inYear = leads_all(['pipeline' => $pipe, 'open' => 1] + $fyF);
    $carried = [];
    if ($fyF['fy_from'] !== '')
        $carried = leads_all(['pipeline' => $pipe, 'open' => 1, 'fy_to_excl' => $fyF['fy_from']]);
    foreach ($carried as $i => $r) $carried[$i]['_carried_from'] = function_exists('fy_of') ? fy_of(substr((string)$r['created_at'], 0, 10)) : '';
    $rows = $only ? $inYear : array_merge($inYear, $carried);
    $otherYears = count($carried);
    $by = [];
    foreach ($stages as $s) $by[(int)$s['id']] = ['stage' => $s, 'leads' => [], 'value' => 0.0];
    foreach ($rows as $r) {
        $sid = (int)$r['stage_id'];
        if (!isset($by[$sid])) continue;
        $by[$sid]['leads'][] = $r;
        $by[$sid]['value'] += (float)$r['value'];
    }
    // Field #5 — which of these leads has already been "worked as a deal" (an
    // opportunity opened from it). Opening a deal correctly lands it on the
    // opportunity board, but the LEADS board — where the person is standing —
    // showed no sign of it, so the transfer looked like it had not happened.
    // Mark each card that has a deal, linking straight to it. One query for the
    // whole board (never per-card), and off the register's hot list path.
    if (function_exists('opp_try')) {
        $ids = [];
        foreach ($by as $col) foreach ($col['leads'] as $r) $ids[] = (int)$r['id'];
        if ($ids) {
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $deals = opp_try(fn() => ops_all(
                "SELECT lead_id, MAX(id) AS deal_id FROM opportunities
                 WHERE lead_id IN ($ph) GROUP BY lead_id", $ids), []);
            $map = [];
            foreach ($deals as $d) $map[(int)$d['lead_id']] = (int)$d['deal_id'];
            foreach ($by as $sid => $col)
                foreach ($col['leads'] as $i => $r)
                    $by[$sid]['leads'][$i]['deal_id'] = $map[(int)$r['id']] ?? 0;
        }
    }
    //  THE WON AND NOT-PURSUED COLUMNS (owner, 12 Nov 2026: "the top KPI shows 2
    //  converted but the card shows none"). The board loaded OPEN leads only, so
    //  those two columns were empty by construction while the card above counted
    //  every won lead. Closed leads of the chosen year now sit in them, placed by
    //  STATUS — a lead won from an open stage (a won quotation, a won deal) keeps
    //  that stage id, and must not reappear among the open cards.
    $wonCol = $lostCol = 0;
    foreach ($stages as $st) {
        if (!$wonCol && ($st['kind'] ?? '') === 'WON') $wonCol = (int)$st['id'];
        if (!$lostCol && ($st['kind'] ?? '') === 'LOST') $lostCol = (int)$st['id'];
    }
    foreach (['CONVERTED' => $wonCol, 'LOST' => $lostCol] as $status => $colId) {
        if (!$colId || !isset($by[$colId])) continue;
        $f = ['pipeline' => $pipe, 'status' => $status,
              'fy_from' => $fyWin['from'] ?? '', 'fy_to_excl' => $fyWin['to_excl'] ?? ''];
        $total = leads_count($f);
        if (!$total) continue;
        foreach (leads_all($f, " ORDER BY l.updated_at DESC, l.id DESC LIMIT " . LEAD_BOARD_CLOSED_CAP) as $r) {
            $r['_closed'] = $status;
            $by[$colId]['leads'][] = $r;
            $by[$colId]['value'] += (float)$r['value'];
        }
        $by[$colId]['total'] = $total + count(array_filter($by[$colId]['leads'], fn($x) => empty($x['_closed'])));
        $by[$colId]['more']  = max(0, $total - LEAD_BOARD_CLOSED_CAP);
        $by[$colId]['more_status'] = $status;
    }
    return ['pipeline' => $pipe, 'stages' => $stages, 'columns' => $by, 'other_years_open' => $otherYears, 'only' => (bool)$only];
}

//  $fyWin = ['from' => …, 'to_excl' => …] — the year the board shows (empty =
//  all years). Every card counts that same year, so the cards and the board agree.
//  OS22-06 / R-03 (owner, 26 Nov 2026: "under Leads no tiles are clickable"). Each
//  card on the register opens the list of exactly the leads it counted — the same
//  question leads_counts() / leads_due() ask, so the card's number and the rows the
//  list shows cannot disagree. Returns [filter, words] or null for an unknown card.
const LEAD_TILES = ['open' => 'open leads', 'stalled' => "open leads past their stage's service level",
                    'due' => 'leads that need attention now', 'won' => 'leads won — now customers', 'lost' => 'leads not pursued'];
function leads_tile_filter($tile, array $fyWin = [], $only = false) {
    $tile = (string)$tile;
    if (!isset(LEAD_TILES[$tile])) return null;
    $openF = ['open' => 1, 'fy_from' => $only ? ($fyWin['from'] ?? '') : '', 'fy_to_excl' => $fyWin['to_excl'] ?? ''];
    $yearF = ['fy_from' => $fyWin['from'] ?? '', 'fy_to_excl' => $fyWin['to_excl'] ?? ''];
    switch ($tile) {
        case 'open':    return [$openF, LEAD_TILES[$tile]];
        case 'stalled': return [['ids' => array_column(array_values(array_filter(leads_all($openF), 'lead_stalled')), 'id')], LEAD_TILES[$tile]];
        case 'due':     return [['ids' => array_column(leads_due(), 'id')], LEAD_TILES[$tile]];
        case 'won':     return [['status' => 'CONVERTED'] + $yearF, LEAD_TILES[$tile]];
        case 'lost':    return [['status' => 'LOST'] + $yearF, LEAD_TILES[$tile]];
    }
    return null;
}

function leads_counts(array $fyWin = [], $only = false) {
    leads_migrate();
    [$sw, $sa] = scope_sales_clause('l');
    $q = function ($extra, $args = []) use ($sw, $sa) {
        return leads_try(fn() => (int)ops_val("SELECT COUNT(*) FROM leads l WHERE $sw AND ($extra)", array_merge($sa, $args)), 0);
    };
    $fyw = ''; $fya = [];
    if (!empty($fyWin['from']))    { $fyw .= ' AND l.created_at >= ?'; $fya[] = $fyWin['from']; }
    if (!empty($fyWin['to_excl'])) { $fyw .= ' AND l.created_at < ?';  $fya[] = $fyWin['to_excl']; }
    // Open = created in the year, plus those carried forward from earlier years
    // unless the person asked for that year's leads only (as the board).
    $open = leads_all(['open' => 1, 'fy_from' => $only ? ($fyWin['from'] ?? '') : '', 'fy_to_excl' => $fyWin['to_excl'] ?? '']);
    $stalled = 0; $value = 0.0;
    foreach ($open as $l) { if (lead_stalled($l)) $stalled++; $value += (float)$l['value']; }
    return [
        'open' => count($open), 'value' => $value, 'stalled' => $stalled,
        'converted' => $q("l.status='CONVERTED'" . $fyw, $fya), 'lost' => $q("l.status='LOST'" . $fyw, $fya),
    ];
}

// ---- The register's columns -------------------------------------------------
// Sortable by anything a sales manager sorts by: biggest first, oldest in stage
// first, nearest expected close first. Each 'sort' is an expression this file
// wrote, which is why the sort key in the address bar can never be dangerous.
//  A lead's source in words ("They telephoned us"), not its code (CALL_IN) —
//  the same list the forms offer (Masters → lead sources). Sales Stage 2.
function lead_source_label($code) {
    $code = (string)$code;
    if ($code === '') return '';
    static $map = null;
    if ($map === null) $map = function_exists('lk_options_or') ? lk_options_or('lead_source', LEAD_SOURCES) : LEAD_SOURCES;
    return (string)($map[$code] ?? $code);
}

function leads_dt_columns() {
    return [
        'ref' => ['label' => 'Ref', 'sort' => 'l.ref', 'render' => fn($l) =>
            '<a href="/lead?id=' . (int)$l['id'] . '"><b>' . e($l['ref']) . '</b></a>'],
        'company' => ['label' => 'Company', 'sort' => 'l.company_name', 'render' => function ($l) {
            $h = e($l['company_name']);
            if ($l['contact_name']) $h .= '<br><span class="muted" style="font-size:12px">' . e($l['contact_name']) . '</span>';
            return $h;
        }],
        'stage' => ['label' => 'Stage', 'sort' => 's.seq', 'render' => fn($l) => e($l['stage_name'] ?: '—')],
        'value' => ['label' => 'Value', 'sort' => 'l.value', 'num' => true,
            'render' => fn($l) => $l['value'] ? e(fmoney($l['value'])) : '—'],
        'owner' => ['label' => 'Owner', 'sort' => 'l.owner_name',
            'render' => fn($l) => e($l['owner_name'] ?: '—')],
        'branch' => ['label' => 'Branch', 'sort' => 'o.name', 'optional' => true,
            'render' => fn($l) => e($l['office_name'] ?: '—')],
        'source' => ['label' => 'Source', 'sort' => 'l.source', 'optional' => true,
            'render' => fn($l) => e(lead_source_label($l['source']) ?: '—')],
        'close' => ['label' => 'Expected close', 'sort' => 'l.expected_close', 'optional' => true,
            'render' => fn($l) => $l['expected_close'] ? e(fdate($l['expected_close'])) : '—'],
        'instage' => ['label' => 'In stage', 'sort' => 'l.stage_since', 'num' => true,
            'render' => fn($l) => lead_days_in_stage($l) . ' d'
                . (lead_stalled($l) ? '<br><span class="pill p-bad">late</span>' : '')],
        // Score is computed in PHP by a rules engine, so it cannot be sorted in
        // SQL without duplicating the rules there — and two copies of a rule is
        // how the two drift apart. It stays unsortable rather than half-right.
        'score' => ['label' => 'Score', 'num' => true, 'render' => function ($l) {
            //  "How promising" means something only while it is being chased (owner, 20 Nov 2026:
            //  a lost lead still read 35/100). A won or lost lead shows a dash.
            if (($l['status'] ?? 'OPEN') !== 'OPEN') return '<span class="muted">—</span>';
            $sc = lead_score($l);
            return '<span class="pill ' . ($sc['score'] >= 60 ? 'p-ok' : ($sc['score'] >= 35 ? 'p-warn' : 'p-mut'))
                 . '">' . (int)$sc['score'] . '</span>';
        }],
        'status' => ['label' => 'Status', 'sort' => 'l.status', 'render' => fn($l) =>
            '<span class="pill ' . ($l['status'] === 'CONVERTED' ? 'p-ok' : ($l['status'] === 'LOST' ? 'p-bad' : 'p-warn'))
            . '">' . e(LEAD_STATUS[$l['status']] ?? $l['status']) . '</span>'],
        //  Sales Stage 2 (owner-approved design, 21 Nov 2026): call, WhatsApp and Log on
        //  each open lead — the same links Today gives. Log only for those who may edit leads.
        'act' => ['label' => 'Reach them', 'render' => function ($l) {
            if (($l['status'] ?? 'OPEN') !== 'OPEN') return '<span class="muted" style="font-size:12px">closed</span>';
            $h = function_exists('sxw_contact') ? sxw_contact((string)($l['contact_phone'] ?? ''), (string)$l['company_name']) : '';
            if (leads_can_edit() && function_exists('sx_log_url'))
                $h .= '<a class="sxw-ib" href="' . e(sx_log_url('LEAD', (int)$l['id'], '/leads?v=list')) . '" aria-label="Log activity on ' . e($l['company_name']) . '">'
                    . (function_exists('rec_icon') ? rec_icon('note') : '') . '<span>Log</span></a>';
            return '<div class="sxw-acts">' . $h . '</div>';
        }],
    ];
}

// Acting on a handful of leads at once. Both of these are things somebody does
// after a sales meeting — "these six are mine now", "these four went quiet" —
// and doing them one screen at a time is why they don't get done at all.
// The ONE eligibility rule for a bulk action on one lead, used by BOTH the preview
// (leads_bulk_plan) and the executor (leads_bulk) so the two can never disagree.
// Returns ['ok'=>bool, 'reason'=>string]. Assumes the id is already scope-allowed.
function leads_bulk_eligible($action, $id) {
    if ($action === 'lost') {
        // Already closed one way or another — skip rather than overwrite a
        // conversion with a loss.
        $l = lead_row((int)$id);
        if (!$l || $l['status'] !== 'OPEN') return ['ok' => false, 'reason' => 'already closed'];
        if (!lead_can_mark_lost($l)) return ['ok' => false, 'reason' => 'not yours — only the person responsible marks it lost'];
    }
    return ['ok' => true, 'reason' => ''];
}

// The scope-allowed subset of the ticked ids — a row hidden by branch scope must
// not become reachable by posting its id. Shared by preview and executor.
function leads_bulk_allowed(array $ids) {
    $ids = array_values(array_filter(array_map('intval', $ids)));
    if (!$ids) return [];
    [$w, $a] = leads_where([]);
    $in = implode(',', array_fill(0, count($ids), '?'));
    return array_map('intval', array_column(
        leads_try(fn() => ops_all("SELECT l.id " . LEADS_FROM . " WHERE ($w) AND l.id IN ($in)",
                                  array_merge($a, $ids))), 'id'));
}

// §48 preview: what a bulk action WOULD do, before it is committed. Same scope and
// same eligibility as the executor.
function leads_bulk_plan($action, array $ids) {
    $allowed = leads_bulk_allowed($ids);
    return bulk_plan($allowed, fn($id) => leads_bulk_eligible($action, $id));
}

function leads_bulk($action, array $ids) {
    $ids = array_values(array_filter(array_map('intval', $ids)));
    if (!$ids) return 'Nothing was ticked.';
    // Only leads this person can already see. A row hidden by branch scope must
    // not become reachable by posting its id.
    $allowed = leads_bulk_allowed($ids);
    if (!$allowed) return 'None of those are yours to change.';
    $u = current_user();
    $now = date('c');
    $n = 0; $asked = 0; $skip = [];
    foreach ($allowed as $id) {
        // Allocating to a colleague, not only to yourself. "Assign to me" was
        // the ONLY way to give a lead an owner from the register, which is the
        // opposite of what a manager standing over a list of new enquiries
        // actually needs to do.
        // Allocating and taking go through the one owner-change rule: a lead
        // nobody owns is allocated at once; one that has an owner is reassigned
        // at once only by a manager over it, otherwise it is asked for.
        if ($action === 'assign' || $action === 'mine') {
            $to = $action === 'mine' ? (int)$u['id'] : (int)($_POST['assign_to'] ?? 0);
            if (!$to) return 'Choose an active person to allocate these to.';
            $r = lead_change_owner($id, $to, (string)($_POST[$action === 'mine' ? 'reassign_reason_mine' : 'reassign_reason'] ?? ''));
            if (!empty($r['err'])) { $skip[] = $r['err']; continue; }
            if (($r['ok'] ?? '') === 'requested') $asked++; elseif (($r['ok'] ?? '') === 'done') $n++;
            continue;
        }
        if ($action === 'lost') {
            // Same eligibility the preview showed: skip a lead that is already
            // closed rather than overwrite a conversion with a loss.
            if (!leads_bulk_eligible('lost', $id)['ok']) continue;
            $lr = lead_row($id);
            $problem = lead_lost_problem($lr, (string)($_POST['lost_reason'] ?? ''), (string)($_POST['lost_note'] ?? ''));
            if ($problem !== '') return $problem;
            //  The same as losing one lead (test book SALA-013): it goes to its funnel's Lost stage,
            //  with a stage-history row, so a later reopen returns it to the stage it left.
            $lostStage = (int)ops_val("SELECT id FROM pipeline_stages WHERE pipeline_id=? AND kind='LOST' ORDER BY seq, id LIMIT 1", [(int)($lr['pipeline_id'] ?? 0)]);
            db()->prepare("UPDATE leads SET status='LOST', lost_reason=?, lost_note=?, updated_at=?" . ($lostStage ? ", stage_id=?, stage_since=?" : '') . " WHERE id=?")
               ->execute(array_merge([(string)$_POST['lost_reason'], mb_substr(trim((string)$_POST['lost_note']), 0, 500), $now],
                                     $lostStage ? [$lostStage, $now] : [], [$id]));
            if ($lostStage && ($ls = stage_row($lostStage))) lead_record_move($lr, $ls);
            if (function_exists('act_log')) act_log('LEAD', $id, 'STATUS', 'Marked lost in a bulk update');
            if (function_exists('ads_queue_lead')) ads_queue_lead($id, 'Marked lost in a bulk update');
            $n++;
        }
    }
    if ($action === 'assign' || $action === 'mine') {
        return $n . ' lead' . ($n === 1 ? '' : 's') . ' updated.'
             . ($asked ? ' ' . $asked . ' sent to a manager for approval (they had an owner).' : '')
             . ($skip ? ' ' . count($skip) . ' left alone: ' . implode(' ', array_unique($skip)) : '');
    }
    $skipped = count($allowed) - $n;
    return $n . ' lead' . ($n === 1 ? '' : 's') . ' updated.'
         . ($skipped > 0 ? ' ' . $skipped . ' left alone (already closed, or not yours to mark lost).' : '');
}

// ---- Screens ----------------------------------------------------------------
// M14 — ONE door for the whole module.
//
// The leads LIST has always scoped by branch (scope_office_clause). None of the
// dozen routes behind it did, so a coordinator in one branch could open, edit,
// move, convert, DELETE and download the files of another branch's lead simply
// by putting its id in the address. Guarding each route in turn would be twelve
// chances to forget one — and the next route added would be the thirteenth — so
// the check goes where the module is entered instead, the same shape as
// ops_module_gate() for entitlement.
//
// Two routes carry a lead_files id rather than a lead id; they are resolved to
// their parent lead, because a document is exactly as confidential as the lead
// it is filed against.
function lead_scope_gate($route) {
    $id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
    if ($id <= 0) return;                       // a list, a new form: no object named
    if ($route === 'lead-file' || $route === 'lead-file-delete') {
        $id = (int)leads_try(fn() => ops_val("SELECT lead_id FROM lead_files WHERE id=?", [$id]), 0);
        if ($id <= 0) return;                   // no such file — the route's own 404 answers
    }
    $row = leads_try(fn() => ops_one("SELECT office_id, sbu, owner_user_id FROM leads WHERE id=?", [$id]), false);
    if (!$row) return;                          // no such lead — let the route say "not found"
    $office = $row['office_id'];
    ops_require(scope_office_allows($office), 'This lead is outside your office / branch scope.');
    //  An SBU Head (every branch, some units) opens the leads of their units (owner, 21 Nov 2026).
    ops_require(!function_exists('scope_sales_allows') || scope_sales_allows($office, (string) ($row['sbu'] ?? '')),
                'This lead belongs to another business unit.');
    //  Q10 — a person set to "own" or "team" records opens only those (owner, 21 Nov 2026).
    ops_require(!function_exists('sales_owner_allows') || sales_owner_allows((int) ($row['owner_user_id'] ?? 0)),
                'This lead belongs to someone outside the records you see (your "whose records" setting).');
}

function ops_leads($route, $method) {
    lead_scope_gate($route);   // M14 — object-level branch scope, before anything reads an id
    ops_require(leads_can_view(), 'You cannot open the lead register.');
    //  Owner, 12 Nov 2026 — a lead whose deal was already won is closed now.
    if ($method === 'GET' && in_array($route, ['lead', 'leads'], true) && function_exists('lead_close_won_deals_sweep'))
        lead_close_won_deals_sweep($route === 'lead' ? (int)($_GET['id'] ?? 0) : 0);
    leads_migrate();
    $canEdit = leads_can_edit() && leads_works_leads();   // BM / SBU Head read only (owner, 21 Nov 2026)

    if ($route === 'leads-bulk' && $method === 'POST') {
        ops_require($canEdit, 'You cannot change a lead.');
        $action = (string)($_POST['bulk'] ?? '');
        // §48 — a dry-run: show exactly what would change, and what would be left
        // alone and why, WITHOUT committing anything. Same scope + eligibility as
        // the real run, so the preview and the result cannot disagree.
        if (!empty($_POST['preview'])) {
            $plan = leads_bulk_plan($action, (array)($_POST['ids'] ?? []));
            $verb = $action === 'lost' ? 'marked lost' : 'reassigned';
            //  Name the leads by their reference, not a bare count that reads like a number (SALA-013).
            $refOf = fn($id) => (string)(ops_val("SELECT ref FROM leads WHERE id=?", [(int)$id]) ?: ('#' . (int)$id));
            $names = function (array $ids) use ($refOf) { $r = array_map($refOf, array_slice($ids, 0, 12)); return implode(', ', $r) . (count($ids) > 12 ? ' and ' . (count($ids) - 12) . ' more' : ''); };
            $n = (int)$plan['apply_count'];
            $txt = $n ? $n . ' ' . ($n === 1 ? Tl('lead') : Tlp('lead')) . ' will be ' . $verb . ': ' . $names($plan['apply']) . '.' : 'None of the ticked ' . Tlp('lead') . ' would change.';
            foreach ($plan['skip'] as $s) $txt .= ' ' . $refOf($s['id']) . ' is left alone (' . $s['reason'] . ').';
            flash('Preview — nothing changed yet. ' . $txt, 'info');
            redirect_back('/leads?v=list');
        }
        $msg = leads_bulk($action, (array)($_POST['ids'] ?? []));
        // 'ok' is not one of the styled tags — it renders as an unstyled strip.
        flash($msg, strpos($msg, 'updated') === false ? 'error' : 'success');
        redirect_back('/leads?v=list');
    }

    if ($route === 'leads') {
        $view = $_GET['v'] ?? 'board';
        $cols = leads_dt_columns();
        $dt   = dt_state('leads', $cols, ['default_sort' => 'value', 'default_dir' => 'desc', 'per' => 50]);
        $fy   = fy_filter();
        $fyWin = $fy['all'] ? [] : ['from' => $fy['from'], 'to_excl' => $fy['to_excl']];
        $onlyYear = !$fy['all'] && !empty($_GET['only']);
        $filter = ['status' => (string)($_GET['status'] ?? ''), 'q' => $dt['q'],
                   'fy_from' => $fy['all'] ? '' : $fy['from'], 'fy_to_excl' => $fy['all'] ? '' : $fy['to_excl']];
        //  A KPI card was pressed (OS22-06): the list of exactly the leads it counted.
        $tile = (string)($_GET['tile'] ?? ''); $tileWords = '';
        if ($tile !== '' && ($tf = leads_tile_filter($tile, $fyWin, $onlyYear))) { $view = 'list'; $filter = $tf[0] + ['q' => $dt['q']]; $tileWords = $tf[1]; }
        else $tile = '';

        if (wants_csv()) {
            ops_require(leads_can_export(), 'Downloading the lead list needs the "Download leads to Excel / CSV" permission.');
            // The rows the screen shows (owner, 12 Nov 2026: "CSV file downloads but
            // it does not have any lead details in it" — the board showed the open
            // leads carried forward from last year, the file only the year's own).
            // The list exports every row its filters match; the board exports its
            // own leads: the year's open leads, those carried forward (unless "only
            // this year"), and the year's won and not-pursued — none capped.
            if ($view === 'list') {
                $rowsCsv = leads_all($filter);
            } else {
                $bd = lead_board((int)($_GET['pipeline'] ?? 0), $fyWin, $onlyYear);
                $rowsCsv = [];
                foreach ($bd['columns'] as $col) foreach ($col['leads'] as $r) if (empty($r['_closed'])) $rowsCsv[] = $r;
                foreach (['CONVERTED', 'LOST'] as $stc)
                    foreach (leads_all(['pipeline' => (int)$bd['pipeline'], 'status' => $stc, 'fy_from' => $fyWin['from'] ?? '', 'fy_to_excl' => $fyWin['to_excl'] ?? '']) as $r) $rowsCsv[] = $r;
            }
            $csv = [['Ref','Company','Contact','Stage','Status','Value','Owner','Branch','Source','Expected close','Days in stage','Score','Created on','Carried forward from']];
            foreach ($rowsCsv as $r) {
                $sc = ($r['status'] ?? 'OPEN') === 'OPEN' ? lead_score($r) : ['score' => ''];
                $csv[] = [$r['ref'], $r['company_name'], $r['contact_name'], $r['stage_name'], LEAD_STATUS[$r['status']] ?? $r['status'],
                          (float)$r['value'], $r['owner_name'], $r['office_name'], lead_source_label($r['source']),
                          $r['expected_close'], lead_days_in_stage($r), $sc['score'],
                          substr((string)$r['created_at'], 0, 10), !empty($r['_carried_from']) ? 'FY ' . $r['_carried_from'] : ''];
            }
            csv_download('leads-' . ($fy['all'] ? 'all-years' : 'FY' . $fy['fy']) . '-' . date('Y-m-d') . '.csv', $csv);
        }

        // The board needs every open lead to draw its columns; the list pages.
        // Only one of the two is fetched, so opening the board does not pay for
        // the list and the other way round.
        $rows = $total = null;
        if ($view === 'list') {
            $total = leads_count($filter);
            $rows  = leads_all($filter, dt_sql_tail($dt, $cols, "(l.status='OPEN') DESC, s.seq, l.value DESC, l.id DESC"));
        }
        view('ops/leads', [
            'view' => $view, 'rows' => $rows ?: [], 'total' => (int)$total, 'fy' => $fy['fy'],
            'dt' => $dt, 'cols' => $cols, 'counts' => leads_counts($fyWin, $onlyYear), 'dueCount' => leads_due_count(),
            'onlyYear' => $onlyYear, 'tile' => $tile, 'tileWords' => $tileWords,
            'board' => $view === 'list' ? ['pipeline' => null, 'stages' => [], 'columns' => []]
                                        : lead_board((int)($_GET['pipeline'] ?? 0), $fyWin, $onlyYear),
            'pipelines' => pipelines_all(), 'canEdit' => $canEdit,
            'lostReasons' => function_exists('lk_options_or') ? lk_options_or('quote_lost_reason', QUOTE_LOST_REASONS) : [],
            // The people a batch of leads can be allocated to from the register.
            'users' => ops_all("SELECT id, first_name, last_name, username FROM users
                                WHERE is_active=1 ORDER BY first_name, last_name"),
        ]);
        return true;
    }

    if ($route === 'lead') {
        $l = lead_row($_GET['id'] ?? 0);
        if (!$l) { http_response_code(404); view('notfound'); return true; }
        view('ops/lead_detail', [
            'l' => $l, 'score' => lead_score($l), 'history' => lead_history((int)$l['id']),
            'stages' => pipeline_stages((int)$l['pipeline_id']),
            'timeline' => function_exists('act_for_entity') ? act_for_entity('LEAD', (int)$l['id'], 50) : [],
            'contacts' => lead_contacts((int)$l['id']),
            'lostReasons' => function_exists('lk_options_or') ? lk_options_or('quote_lost_reason', QUOTE_LOST_REASONS) : [],
            // Quotations raised straight off this lead. Newest first, so the
            // current offer is at the top.
            'quotes' => lead_quotes((int)$l['id']),
            // Documents filed against this lead, and the kinds one can be.
            'files' => lead_files((int)$l['id']), 'fileKinds' => LEAD_FILE_KINDS,
            'canQuote' => function_exists('licence_enabled') && licence_enabled('sales')
                          && (can('crm.quote.create') || can('mod.quotes.edit') || is_master_of('quotes')),
            'methods' => LEAD_CONTACT_METHODS, 'prefMethods' => LEAD_PREF_CONTACT,
            'today' => date('Y-m-d'),
            // Effort so far — this lead's logged time plus the deal it became.
            'effort' => function_exists('act_effort') ? act_effort([
                ['LEAD', (int)$l['id']],
                ['OPPORTUNITY', (int)(function_exists('opp_try')
                    ? opp_try(fn() => ops_val("SELECT id FROM opportunities WHERE lead_id=? ORDER BY id DESC LIMIT 1", [(int)$l['id']]), 0)
                    : 0)],
            ]) : ['mins' => 0, 'touches' => 0],
            //  D2: someone who may edit leads but not THIS one reads it, with the reason.
            'canEdit' => $canEdit && sales_record_can_work((int) ($l['owner_user_id'] ?? 0)),
            'workNote' => $canEdit && !sales_record_can_work((int) ($l['owner_user_id'] ?? 0)) ? sales_record_lock_words((int) $l['owner_user_id']) : '',
            'days' => lead_days_in_stage($l), 'stalled' => lead_stalled($l),
            'sbus' => lead_sbu_options(),
            'clients' => ops_all("SELECT id, display_name, legal_name FROM business_partners WHERE is_client=1 AND " . partner_office_sql() . " ORDER BY COALESCE(display_name, legal_name) LIMIT 500"),
            // Who a lead can be allocated to. Active logins only — allocating
            // work to somebody who cannot sign in is the same as not allocating it.
            //  Owner, 26 Nov 2026 (LP-20): only people who could open this lead (its branch and
            //  unit), plus whoever holds it now.
            'users' => (function () use ($l) {
                $all = ops_all("SELECT id, first_name, last_name, username, role FROM users
                                WHERE is_active=1 ORDER BY first_name, last_name");
                return function_exists('sales_people_covering')
                    ? sales_people_covering($all, (int)($l['office_id'] ?? 0), (string)($l['sbu'] ?? ''), (int)($l['owner_user_id'] ?? 0)) : $all;
            })(),
        ]);
        return true;
    }

    // Downloading a lead's file needs only view rights (already checked above).
    if ($route === 'lead-file') {
        $f = ops_one("SELECT * FROM lead_files WHERE id=?", [(int)($_GET['id'] ?? 0)]);
        if (!$f) { http_response_code(404); echo 'Not found'; return true; }
        $bin = base64_decode((string)$f['file_data']);
        header('Content-Type: ' . ($f['mime'] ?: 'application/octet-stream'));
        header('Content-Disposition: ' . download_disposition((string)$f['file_name']));
        header('Content-Length: ' . strlen($bin));
        echo $bin; return true;
    }

    ops_require($canEdit, 'You cannot change a lead.');

    //  D2 (owner, 21 Nov 2026): working ONE lead — its stage, a log, its details, its
    //  files, turning it into a customer — is for the person handling it, the people
    //  above them and an administrator; everyone else reads it. Reopening a lost lead
    //  (a manager's act) and deleting (management) keep their own rules.
    $workLead = 0;
    if (in_array($route, ['lead-move', 'lead-edit', 'lead-contact', 'lead-convert'], true)) $workLead = (int) ($_POST['id'] ?? $_GET['id'] ?? 0);
    elseif ($route === 'lead-files') $workLead = (int) ($_GET['id'] ?? 0);
    elseif ($route === 'lead-file-delete') $workLead = (int) leads_try(fn() => ops_val("SELECT lead_id FROM lead_files WHERE id=?", [(int) ($_GET['id'] ?? 0)]), 0);
    if ($workLead > 0 && ($wl = leads_try(fn() => ops_one("SELECT owner_user_id, status FROM leads WHERE id=?", [$workLead]), null))
        && !($route === 'lead-convert' && $method !== 'POST' && ($wl['status'] ?? '') === 'CONVERTED')
        && !sales_record_can_work((int) ($wl['owner_user_id'] ?? 0))) {
        flash(sales_record_lock_words((int) ($wl['owner_user_id'] ?? 0)), 'error');
        redirect('/lead?id=' . $workLead);
    }

    // ---- Files attached to a lead — the customer's RFQ, specs, correspondence.
    if ($route === 'lead-files' && $method === 'POST') {
        $l = lead_row($_GET['id'] ?? 0);
        if (!$l) { http_response_code(404); view('notfound'); return true; }
        [$n, $skipped] = lead_attach_uploads((int)$l['id'], $_FILES['files'] ?? null, (string)($_POST['kind'] ?? ''), (string)($_POST['note'] ?? ''));
        flash($n ? ($n . ' file(s) attached.' . ($skipped ? ' Skipped: ' . implode(', ', $skipped) : '')) : ('Nothing uploaded.' . ($skipped ? ' Skipped: ' . implode(', ', $skipped) : '')), $n ? 'success' : 'error');
        redirect('/lead?id=' . (int)$l['id']);
    }
    if ($route === 'lead-file-delete' && $method === 'POST') {
        $f = ops_one("SELECT * FROM lead_files WHERE id=?", [(int)($_GET['id'] ?? 0)]);
        if (!$f) { flash('File not found.', 'error'); redirect('/leads'); }
        db()->prepare("DELETE FROM lead_files WHERE id=?")->execute([(int)$f['id']]);
        //  Removing is written in the lead's history, as attaching is (test book SALA-008).
        if (function_exists('act_log')) act_log('LEAD', (int)$f['lead_id'], 'FILE', 'File removed: ' . $f['file_name'] . ' (by ' . user_name(current_user()) . ')');
        flash('Attachment removed.');
        redirect('/lead?id=' . (int)$f['lead_id']);
    }

    if ($route === 'lead-new') {
        if ($method === 'POST') {
            $fileAgain = !empty($_FILES['files']['name'][0]) ? ' Choose the file(s) again — a browser never keeps a chosen file after a refused save.' : '';
            //  DEF-15 — the business unit, when given, must be one the person may choose.
            if (($se = lead_sbu_err($_POST['sbu'] ?? '')) !== '') { form_stash('lead-new', $_POST); flash($se . $fileAgain, 'error'); redirect('/lead-new'); }
            //  D4 (owner, 21 Nov 2026): a mobile or an e-mail, and a mobile that is one.
            $mp = sales_mobile_problem($_POST['contact_phone'] ?? '');
            if ($mp === '' && trim((string) ($_POST['contact_phone'] ?? '')) === '' && trim((string) ($_POST['contact_email'] ?? '')) === '')
                $mp = 'Give a mobile or an e-mail — a lead nobody can reach cannot be followed up.';
            if ($mp !== '') { form_stash('lead-new', $_POST); flash($mp . $fileAgain, 'error'); redirect('/lead-new'); }
            //  Owner, 28 Nov 2026: a typed name that is a customer of ours is attached to that
            //  customer — one exact match at once; two or more: asked here, once.
            $lk = sales_link_typed($_POST, 'partner_id', 'company_name');
            if (!empty($lk['many'])) {
                form_stash('lead-new', $_POST + ['_many' => '1']);
                flash('More than one customer on file is called “' . trim((string) $_POST['company_name']) . '” — pick which one at the top, or say it is a new company.' . $fileAgain, 'warning');
                redirect('/lead-new');
            }
            //  Backend item 1 — the quick lead's duplicate check, on save too. Nothing
            //  is saved; the form comes back with the matches and "Save anyway".
            if (empty($_POST['confirm']) && trim((string)($_POST['company_name'] ?? '')) . (string)($_POST['partner_id'] ?? '') !== '' && lead_form_dupes($_POST)) {
                form_stash('lead-new', $_POST + ['_dupcheck' => '1']);
                flash('This looks like one we already have — see the matches at the top. Open one of them, or press “Save anyway”.' . $fileAgain, 'warning');
                redirect('/lead-new');
            }
            $r = lead_create($_POST);
            if (!empty($r['err'])) { form_stash('lead-new', $_POST); flash($r['err'] . $fileAgain, 'error'); redirect('/lead-new'); }
            [$fn, $fsk] = lead_attach_uploads((int)$r['id'], $_FILES['files'] ?? null, (string)($_POST['file_kind'] ?? 'REQUIREMENT'), (string)($_POST['file_note'] ?? ''));
            sales_link_note('LEAD', (int) $r['id'], $lk);
            flash('Lead ' . $r['ref'] . ' created.' . (!empty($lk['note']) ? ' ' . $lk['note'] : '') . ($fn ? ' ' . $fn . ' file(s) attached.' : '') . ($fsk ? ' Not attached: ' . implode(', ', $fsk) . '.' : ''), $fsk ? 'warning' : 'success');
            redirect('/lead?id=' . $r['id']);
        }
        //  While typing (backend item 1): the form asks this same address for the
        //  quick lead's matches and shows them under step 1. Read-only; the same
        //  right as the form itself.
        if (($_GET['dupcheck'] ?? '') === '1') {
            header('Content-Type: application/json');
            echo json_encode(['dupes' => lead_form_dupes(['company_name' => (string)($_GET['company_name'] ?? ''),
                'contact_phone' => (string)($_GET['contact_phone'] ?? ''), 'partner_id' => (string)($_GET['partner_id'] ?? '')])]);
            return true;
        }
        // Warn about a company we already know, before anything is typed twice.
        $dup = ($_GET['company'] ?? '') !== '' ? lead_possible_duplicate((string)$_GET['company']) : null;
        //  After a save that found matches: the list again, and "Save anyway".
        $dupes = (form_is_retry() && form_old('_dupcheck', '') === '1')
            ? lead_form_dupes(['company_name' => form_old('company_name', ''), 'contact_phone' => form_old('contact_phone', ''), 'partner_id' => form_old('partner_id', '')]) : [];
        //  Owner, 28 Nov 2026: two or more customers with the typed name — which one?
        $picks = (form_is_retry() && form_old('_many', '') === '1')
            ? (partner_resolve_typed(form_old('company_name', ''))['many'] ?? []) : [];
        view('ops/lead_form', [
            'pipelines' => pipelines_all(), 'dup' => $dup, 'prefill' => $_GET, 'dupes' => $dupes, 'picks' => $picks,
            'sbus' => lead_sbu_options(),
            // The client master, so a company we already know is picked, not
            // re-typed. Individuals and brand-new companies are still typed.
            'clients' => function_exists('clients_list') ? clients_list() : [],
            //  Only the offices this person works for (docs/02: BDM, KAM and ME work in their own office).
            'offices' => array_values(array_filter(ops_all("SELECT id, name FROM offices ORDER BY name") ?: [], fn($of) => !function_exists('scope_office_allows') || scope_office_allows((int)$of['id']))),
            'sources' => function_exists('lk_options_or') ? lk_options_or('lead_source', LEAD_SOURCES) : LEAD_SOURCES,
            // Allocating at the moment of creation. Reported from a real test:
            // a lead was added and the only way to give it to somebody was
            // "Assign to me" on the register afterwards. Whoever takes the
            // enquiry is very often not the person who will chase it.
            'users' => ops_all("SELECT id, first_name, last_name, username FROM users
                                WHERE is_active=1 ORDER BY first_name, last_name"),
            // "Next thing to do" was a free-text box, so twenty people wrote
            // twenty versions of "send profile". A master list makes it
            // countable — and it stays typeable for the one that is not on it.
            'nextActions' => function_exists('lk_options') ? lk_options('next_action') : [],
        ]);
        return true;
    }

    if ($route === 'lead-move' && $method === 'POST') {
        $r = lead_move((int)($_POST['id'] ?? 0), (int)($_POST['stage_id'] ?? 0), $_POST);
        if (!empty($r['err'])) { flash($r['err'], 'error'); redirect('/lead?id=' . (int)($_POST['id'] ?? 0)); }
        if (!empty($r['convert'])) {
            flash('That stage means the lead is won — which means it becomes a customer. Confirm the details below; nothing is retyped.', 'warning');
            redirect('/lead-convert?id=' . (int)($_POST['id'] ?? 0) . '&stage_id=' . (int)$r['stage_id']);
        }
        flash('Moved.');
        redirect('/lead?id=' . (int)($_POST['id'] ?? 0));
    }

    if ($route === 'lead-reopen' && $method === 'POST') {
        $id = (int)($_POST['id'] ?? 0);
        $r = lead_reopen($id, (string)($_POST['reason'] ?? ''));
        flash(!empty($r['err']) ? $r['err'] : 'Reopened — back at "' . $r['stage'] . '".', !empty($r['err']) ? 'error' : 'success');
        redirect('/lead?id=' . $id);
    }

    if ($route === 'lead-convert') {
        $l = lead_row($_GET['id'] ?? $_POST['id'] ?? 0);
        if (!$l) { http_response_code(404); view('notfound'); return true; }
        if ($method === 'POST') {
            $r = lead_convert((int)$l['id'], $_POST);
            if (!empty($r['err'])) { flash($r['err'], 'error'); redirect('/lead-convert?id=' . (int)$l['id'] . (!empty($r['loc_offer']) ? '&loc=' . (int) $r['loc_offer'] : '')); }
            //  Owner, 12 Nov 2026 — plain words, and back to the lead, which now
            //  shows the customer and the enquiry it led to.
            flash('Done — ' . $l['company_name'] . ' is now a customer' . ($r['inquiry_id']
                ? ', and an ' . Tl('inquiry') . ' is raised for what they want. The ' . Tl('inquiry') . ' is in Sales → ' . Tlp('inquiry') . '.'
                : '.'));
            redirect('/lead?id=' . (int)$l['id']);
        }
        //  Owner test LC-01 (21 Nov 2026): opening this page again for a lead that is
        //  already a customer showed the whole form. It now says it is done and links
        //  to the customer and the inquiry; a POST is still refused by lead_convert().
        if (($l['status'] ?? '') === 'CONVERTED') {
            $cp = (int) ($l['converted_partner_id'] ?? 0) ?: (int) ($l['partner_id'] ?? 0);
            $ci = (int) ($l['converted_inquiry_id'] ?? 0);
            view('ops/lead_convert', ['l' => $l, 'done' => [
                'partner' => $cp ? ops_one("SELECT id, display_name, legal_name FROM business_partners WHERE id=?", [$cp]) : null,
                'inquiry' => $ci && function_exists('crm_inquiry_get') ? crm_inquiry_get($ci) : null,
            ]]);
            return true;
        }
        view('ops/lead_convert', [
            'l' => $l, 'stage_id' => (int)($_GET['stage_id'] ?? $l['stage_id']),
            'dup' => lead_possible_duplicate((string)$l['company_name']),
            'clients' => ops_all("SELECT id, display_name, legal_name FROM business_partners WHERE is_client=1 AND " . partner_office_sql() . " ORDER BY COALESCE(display_name, legal_name) LIMIT 500"),
        ]);
        return true;
    }

    if ($route === 'lead-edit' && $method === 'POST') {
        $id = (int)($_POST['id'] ?? 0);
        // Allocation, properly. Owner used to be a free-text box: you could type
        // any name at all, nothing linked to a real login, and owner_user_id —
        // which every "my leads" filter and every reminder reads — stayed empty.
        // A lead you cannot allocate is a lead nobody is accountable for.
        $ownerId = ($_POST['owner_user_id'] ?? '') !== '' ? (int)$_POST['owner_user_id'] : null;
        //  A refused save stays on the lead with the edit form open and everything typed
        //  kept (owner, 20 Nov 2026 — it used to land on a page that does not exist).
        $refuse = function ($msg) use ($id) {
            form_stash('lead', $_POST + ['_edit' => '1']);
            flash($msg, 'error');
            redirect('/lead?id=' . $id . '&edit=1#lead=details');
        };
        if ($ownerId && !ops_one("SELECT id FROM users WHERE id=? AND is_active=1", [$ownerId])) $refuse('That person is not an active user.');
        // The details save keeps the CURRENT owner; a different one is handled below.
        $cur = lead_row($id) ?: [];
        $keepOwnerId = (int)($cur['owner_user_id'] ?? 0) ?: null; $ownerNm = (string)($cur['owner_name'] ?? '');
        $pref = isset(LEAD_PREF_CONTACT[$_POST['pref_contact'] ?? '']) ? (string)$_POST['pref_contact'] : '';
        // Field #7 — manpower deputation, same rule as create: a man-month needs the site.
        //  DEF-19 (21 Nov 2026): a form that does not carry the deputation fields at
        //  all (an older page, a bookmark) used to save them as blank and wipe the
        //  lead's deputation. Not sent now means "leave as it is".
        $depSent = array_key_exists('deputation_kind', $_POST);
        $dep = $depSent ? strtoupper(trim((string)$_POST['deputation_kind'])) : strtoupper((string)($cur['deputation_kind'] ?? ''));
        if (!isset(LEAD_DEPUTATION[$dep])) $dep = '';
        $site = $depSent ? trim((string)($_POST['site_location'] ?? '')) : trim((string)($cur['site_location'] ?? ''));
        $mpCount = $depSent ? max(0, (int)($_POST['manpower_count'] ?? 0)) : max(0, (int)($cur['manpower_count'] ?? 0));
        $mpSkills = $depSent ? trim((string)($_POST['manpower_skills'] ?? '')) : trim((string)($cur['manpower_skills'] ?? ''));
        if ($depSent && $dep === 'MANMONTH' && $site === '') {
            $refuse('A man-month deputation places people on the customer’s site, so the site details are required. Add them, or choose man-day.');
        }
        if ($depSent && $dep === 'MANMONTH' && $mpCount < 1) {
            $refuse('A man-month deputation places people on the customer’s site — say how many (at least 1).');
        }
        if ($dep !== 'MANMONTH') $site = '';
        //  The same checks as when the lead was created (test book SALA-003).
        if (trim((string)($_POST['company_name'] ?? '')) === '') $refuse('A lead needs a company or person to chase.');
        if (($fe = lead_fields_err($_POST)) !== '') $refuse($fe);
        //  D4: a changed mobile must be one; an older number left as it is stays.
        if (array_key_exists('contact_phone', $_POST) && trim((string) $_POST['contact_phone']) !== trim((string) ($cur['contact_phone'] ?? ''))
            && ($mp = sales_mobile_problem($_POST['contact_phone'])) !== '') $refuse($mp);
        //  DEF-15 (owner, 21 Nov 2026) — the business unit, when the form sends it. Not
        //  sent (an older page) means "leave it as it is", as for the deputation fields.
        $sbuSent = array_key_exists('sbu', $_POST);
        $sbu = $sbuSent ? trim((string)$_POST['sbu']) : (string)($cur['sbu'] ?? '');
        if ($sbuSent && $sbu !== (string)($cur['sbu'] ?? '') && ($se = lead_sbu_err($sbu)) !== '') $refuse($se);
        db()->prepare("UPDATE leads SET company_name=?, contact_name=?, contact_email=?, contact_phone=?,
                       source=?, requirement=?, value=?, expected_close=?, owner_user_id=?, owner_name=?,
                       next_action_on=?, next_action=?, pref_contact=?,
                       deputation_kind=?, manpower_count=?, manpower_skills=?, site_location=?,
                       sbu=?, updated_at=? WHERE id=?")
            ->execute([mb_substr(trim((string)($_POST['company_name'] ?? '')), 0, 200),
                mb_substr(trim((string)($_POST['contact_name'] ?? '')), 0, 150),
                substr(trim((string)($_POST['contact_email'] ?? '')), 0, 200),
                substr(trim((string)($_POST['contact_phone'] ?? '')), 0, 60),
                (string)($_POST['source'] ?? ''), (string)($_POST['requirement'] ?? ''),
                (float)str_replace(',', '', (string)($_POST['value'] ?? 0)), (string)($_POST['expected_close'] ?? ''),
                $keepOwnerId, substr($ownerNm, 0, 150),
                (string)($_POST['next_action_on'] ?? ''),
                substr(trim((string)($_POST['next_action'] ?? '')), 0, 255),
                $pref,
                $dep, $mpCount,
                $mpSkills, substr($site, 0, 300),
                substr($sbu, 0, 20), date('c'), $id]);
        if (function_exists('ads_queue_lead')) ads_queue_lead($id, 'Details edited');
        // Who it belongs to changes through the one rule (manager approval),
        // never as a side effect of saving the other details.
        $ownerMsg = '';
        if ($ownerId && $ownerId !== (int)($cur['owner_user_id'] ?? 0)) {
            $r = lead_change_owner($id, $ownerId, (string)($_POST['reassign_reason'] ?? ''));
            $ownerMsg = !empty($r['err']) ? ' The owner was NOT changed: ' . $r['err']
                      : (($r['ok'] ?? '') === 'requested' ? ' The reassignment has been sent to a manager for approval; it stays with its owner until then.' : '');
        }
        flash('Saved.' . $ownerMsg, strpos($ownerMsg, 'NOT') !== false ? 'warning' : 'success');
        redirect('/lead?id=' . $id);
    }

    // Logging a conversation and, if given, the next follow-up. The one thing a
    // CRM must do that this one could not.
    if ($route === 'lead-contact' && $method === 'POST') {
        $id = (int)($_POST['id'] ?? 0);
        //  Retired as a screen (owner, 19 Nov 2026 — one log form, /sales-log). An
        //  old page or bookmark posting here still gets the same date checks.
        foreach (['occurred_on' => 'When it happened', 'next_action_on' => 'The next follow-up date'] as $dk => $dl) {
            $dv = trim((string)($_POST[$dk] ?? ''));
            if ($dv !== '' && function_exists('sx_is_date') && !sx_is_date($dv)) { flash($dl . ' is not a real date.', 'error'); redirect('/lead?id=' . $id); }
        }
        if (trim((string)($_POST['occurred_on'] ?? '')) > date('Y-m-d')) { flash('When it happened cannot be in the future.', 'error'); redirect('/lead?id=' . $id); }
        if (($no = trim((string)($_POST['next_action_on'] ?? ''))) !== '' && $no < date('Y-m-d')) { flash('The next follow-up cannot be in the past.', 'error'); redirect('/lead?id=' . $id); }
        $r = lead_log_contact($id, $_POST);
        if (!empty($r['err'])) { flash($r['err'], 'error'); redirect('/lead?id=' . $id); }
        flash('Logged. ' . (trim((string)($_POST['next_action'] ?? '')) !== ''
            ? 'The next step is on the lead.' : 'Add the next step whenever you know it.'));
        redirect('/lead?id=' . $id . '#lead=contacts');
    }

    // Deleting a lead. There was no way to do this at all, which is why the
    // register fills with test rows nobody can clear.
    //
    // A lead that has been CONVERTED is not deleted: an opportunity, an inquiry
    // or a customer downstream points back at it, and removing the row would
    // orphan real work and destroy the record of where a customer came from.
    // Those are marked lost instead, which is what the register already models.
    if ($route === 'lead-delete' && $method === 'POST') {
        ops_require(can('mod.leads.edit') || is_master(), 'You cannot delete leads.');
        $id = (int)($_POST['id'] ?? 0);
        $l  = $id ? ops_one("SELECT * FROM leads WHERE id=?", [$id]) : null;
        if (!$l) { flash('That lead no longer exists.', 'error'); redirect('/leads'); }
        if (($l['status'] ?? '') === 'CONVERTED' || !empty($l['converted_partner_id']) || !empty($l['converted_inquiry_id'])) {
            flash('This lead is already won — it is the record of where that customer came from. '
                . 'Mark it lost if it should not be chased, but it cannot be deleted.', 'error');
            redirect('/lead?id=' . $id);
        }
        //  Owner, 6 Dec 2026: "No deletion. It can only be deleted if no commercial activity is done."
        //  A lead that a deal, an enquiry, a quotation or a costing was made from is part of the record.
        if (($used = lead_commercial_links($id)) !== []) {
            flash('Lead ' . $l['ref'] . ' has ' . implode(', ', $used) . ' — it is part of the record and cannot be deleted. '
                . 'Mark it lost instead if it should not be chased.', 'error');
            redirect('/lead?id=' . $id);
        }
        if (function_exists('act_log')) act_log('LEAD', $id, 'DELETED', 'Lead ' . $l['ref'] . ' deleted — ' . $l['company_name'] . ' (by ' . user_name(current_user()) . ')', ['office_id' => (int)($l['office_id'] ?? 0) ?: '', 'sbu' => (string)($l['sbu'] ?? ''), 'match_name' => (string)($l['company_name'] ?? '')]);
        db()->prepare("DELETE FROM leads WHERE id=?")->execute([$id]);
        flash('Lead ' . $l['ref'] . ' deleted.');
        redirect('/leads');
    }
    redirect('/leads');
}

//  What commercial work hangs on a lead — a deal, an enquiry, a quotation or a project costing made
//  from it. Empty = nothing; only then may the lead be deleted (owner, 6 Dec 2026). Plain words, counted.
function lead_commercial_links($leadId) {
    $leadId = (int)$leadId; $out = [];
    $n = function ($sql) use ($leadId) { try { return (int)ops_val($sql, [$leadId]); } catch (Throwable $e) { return 0; } };
    foreach ([['SELECT COUNT(*) FROM opportunities WHERE lead_id=?', Tl('opportunity'), Tlp('opportunity')],
              ['SELECT COUNT(*) FROM crm_inquiries WHERE lead_id=?', 'enquiry', 'enquiries'],
              ['SELECT COUNT(*) FROM quotations WHERE lead_id=?', 'quotation', 'quotations'],
              ['SELECT COUNT(*) FROM project_costings WHERE lead_id=?', 'project costing', 'project costings']] as [$sql, $one, $many]) {
        $c = $n($sql); if ($c > 0) $out[] = $c . ' ' . ($c === 1 ? $one : $many);
    }
    return $out;
}
