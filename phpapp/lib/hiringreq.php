<?php
// ============================================================================
//  EXAACT — HIRING REQUEST  (Phase 2 · M4)
//
//  The audit found one thing genuinely missing: a REQUEST LAYER.
//
//  A requisition is created directly, already OPEN — a status whose own label
//  reads "Open (approved, sourcing)" — and candidates can be attached to it at
//  once. Nothing distinguished "we would like to hire" from "this is approved,
//  start sourcing". That distinction is what this adds, and it is the only new
//  object M4 introduces.
//
//  WHAT THIS IS NOT. A hiring request is not a requisition, not a position, not
//  a candidate and not an approval. It is the business request to recruit:
//
//      Requestor -> Hiring Request -> [Phase 3 approval] -> Requisition -> execution
//
//  WHAT IS REUSED RATHER THAN REBUILT:
//    · Department      the canonical vocabulary from M2/M3 (identity, not text)
//    · Designation     the canonical vocabulary
//    · Position        the establishment, with its five-case manpower check
//    · Quantity        M3's model; see the note on authority below
//    · Branch          offices + the existing scope architecture
//    · Custom fields   the existing engine, entity 'hiring_request'
//    · Approval        recruit_approval_requests is entity-agnostic, so Phase 3
//                      plugs in without a new engine. M4 adds the hooks only.
//
//  QUANTITY AUTHORITY. Two numbers, because they are two facts:
//      hiring_requests.quantity   how many were ASKED for
//      requisitions.quantity      how many are being EXECUTED (M3's, unchanged)
//  Approval may cut ten to six; both numbers then matter, and neither is a copy
//  of the other. No third quantity exists.
// ============================================================================

// The request's own lifecycle — deliberately NOT the requisition's. A requisition
// says how execution is going; a request says whether execution may begin.
const HREQ_STATUS = [
    'DRAFT'        => 'Draft',
    'SUBMITTED'    => 'Submitted',
    'UNDER_REVIEW' => 'Under review',
    'APPROVED'     => 'Approved',
    'REJECTED'     => 'Rejected',
    'CANCELLED'    => 'Cancelled',
];
// The states from which recruitment may begin. Phase 3 will enforce the routing
// that reaches APPROVED; M4 only has to make the boundary expressible.
const HREQ_EXECUTABLE = ['APPROVED'];

// ===========================================================================
//  PHASE 3 · M4 — RE-APPROVAL & REQUISITION CONTROL
//
//  The lifecycle statuses above are UNCHANGED. docs/03-object-lifecycles.md is
//  the authority for them and M4 adds none: re-approval is an additive attribute
//  OF an approved request, so an approved request stays APPROVED throughout.
//
//      NONE         approved and unchanged                      executable
//      REQUIRED     approved, then materially changed           blocked
//      IN_PROGRESS  the re-approval chain is running            blocked
//      REAPPROVED   re-approved against the new snapshot        executable
//      REJECTED     the re-approval was refused                 blocked
//
//  Cancellation is not here — it is the lifecycle status CANCELLED.
const HREQ_REAPPROVAL = [
    'NONE'        => 'Approved',
    'REQUIRED'    => 'Re-approval required',
    'IN_PROGRESS' => 'Re-approval in progress',
    'REAPPROVED'  => 'Re-approved',
    'REJECTED'    => 'Re-approval rejected',
];
//  The states in which recruitment must NOT run.
const HREQ_REAPPROVAL_BLOCKS = ['REQUIRED', 'IN_PROGRESS', 'REJECTED'];

//  THE AUTHORITATIVE MATERIAL-CHANGE SET — docs/phase3/M4-MATERIAL-CHANGE-MATRIX.md.
//  One rule, one place. Nothing else in the product decides materiality.
//
//  'quantity' is deliberately absent: it is asymmetric and is judged by
//  hreq_material_diff() — an INCREASE spends authority nobody granted, a
//  DECREASE stays inside the approval. Treating them alike would force a
//  re-approval on a manager asking for fewer people, which teaches people to
//  route around the control.
const HREQ_MATERIAL_FIELDS = [
    'hiring_department_id'   => 'the department the person joins',
    'designation'            => 'the role',
    'grade'                  => 'the pay band',
    'position_id'            => 'the establishment seat',
    'new_position_requested' => 'whether a new seat is being asked for',
    'job_title'              => 'what was approved, in the approver\'s words',
    'employment_type'        => 'permanent, contract or temporary',
    'office_id'              => 'the branch the cost belongs to, and the approval chain',
    'work_location'          => 'where the person actually works',
    'client_id'              => 'the client contract it is billed against',
    'request_type'           => 'the basis on which it was authorised',
    'requested_by_id'        => 'the identity segregation of duties was judged against',
    //  GATE 3 FINDING (G3-1) — THE FLOOR ITSELF WAS NOT PROTECTED.
    //
    //  Gate 2 put these three on the REQUISITION's material list, with the reason
    //  "the floor candidates are judged against", and made the approved hiring
    //  request's values the A8 floor a requisition may not weaken. They were not on
    //  the REQUEST's own list, so the floor could be edited on an already-approved
    //  request with no proposal, no approval and no new version: the ceiling was
    //  guarded and the thing it was measured against was not.
    //
    //  That is also why a stricter hiring request could not reach a candidate at
    //  all — no version was ever created to be stricter THAN. This is an extension
    //  of a decision Gate 2 already took, in the only direction Gate 2 allows its
    //  material lists to move (add, never remove).
    'min_experience_years'   => 'the experience floor candidates are judged against',
    'min_qualification'      => 'the qualification floor candidates are judged against',
    'essential_skills'       => 'the skills a candidate must have to be eligible',
];

// Starter vocabularies. Each is created through the EXISTING lookup engine, so a
// customer can extend it on day one — none of these lists existed before.
const HREQ_PRIORITIES = [
    'LOW' => 'Low', 'NORMAL' => 'Normal', 'HIGH' => 'High',
    'URGENT' => 'Urgent', 'CRITICAL' => 'Critical',
];
const HREQ_EMPLOYMENT_TYPES = [
    'PERMANENT' => 'Permanent', 'CONTRACT' => 'Fixed-term contract',
    'TEMPORARY' => 'Temporary', 'PART_TIME' => 'Part time',
    'CONSULTANT' => 'Consultant / freelance', 'INTERN' => 'Intern / trainee',
];
// §8 asks for these request types. The application already has a configurable
// `requisition_type` list holding NEW and REPLACEMENT, so these EXTEND it rather
// than starting a second vocabulary for the same concept.
const HREQ_EXTRA_REQUEST_TYPES = [
    'ADDITIONAL_MANPOWER' => 'Additional manpower (same role, more people)',
    'TEMPORARY'           => 'Temporary / short-term need',
    'PROJECT'             => 'Project-specific requirement',
    'BACKFILL'            => 'Backfill (cover for leave / secondment)',
    'CONTRACT'            => 'Against a client contract',
    'OTHER'               => 'Other',
];

function hreq_migrate() {
    static $doneAt = -1; if ($doneAt === db_epoch()) return; $doneAt = db_epoch();
    $pk = (function_exists('db_driver') && db_driver() === 'mysql')
        ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    try {
        db()->exec("CREATE TABLE IF NOT EXISTS hiring_requests (
            id $pk,
            req_no VARCHAR(40) DEFAULT '',
            status VARCHAR(20) DEFAULT 'DRAFT',

            -- WHO is asking. A canonical identity, not a typed-in name (§6).
            requested_by_id INT NULL,
            requested_by_name VARCHAR(150) DEFAULT '',   -- display only; history keeps its own words
            requesting_department_id INT NULL,           -- the department ASKING

            -- WHAT is needed.
            hiring_department_id INT NULL,               -- the department the person will JOIN
            designation VARCHAR(60) DEFAULT '',
            grade VARCHAR(80) DEFAULT '',
            position_id INT NULL,                        -- an existing establishment seat…
            new_position_requested INT DEFAULT 0,        -- …or none, and one is being asked for (§15)
            job_title VARCHAR(200) DEFAULT '',
            job_description TEXT,                        -- specific to THIS request (§11)
            quantity INT DEFAULT 1,

            -- WHERE.
            office_id INT NULL,
            work_location VARCHAR(200) DEFAULT '',
            client_id INT NULL,
            project_ref VARCHAR(200) DEFAULT '',

            -- WHEN and HOW.
            required_by VARCHAR(20) DEFAULT '',
            employment_type VARCHAR(30) DEFAULT '',
            request_type VARCHAR(40) DEFAULT '',
            priority VARCHAR(20) DEFAULT 'NORMAL',

            -- WHY.
            reason VARCHAR(400) DEFAULT '',

            -- Approval boundary. M4 records the state; Phase 3 does the routing.
            approval_required INT DEFAULT 1,
            approval_ref VARCHAR(80) DEFAULT '',
            decided_by VARCHAR(150) DEFAULT '',
            decided_at VARCHAR(30) DEFAULT '',
            decision_note VARCHAR(400) DEFAULT '',

            -- What it meant when it was submitted, so a later master edit cannot
            -- silently change the business meaning of an approved request (§12).
            snapshot_json TEXT,
            submitted_at VARCHAR(30) DEFAULT '',

            created_by VARCHAR(150) DEFAULT '',
            created_at VARCHAR(30) DEFAULT '',
            updated_by VARCHAR(150) DEFAULT '',
            updated_at VARCHAR(30) DEFAULT '')");
        db()->exec("CREATE INDEX IF NOT EXISTS idx_hreq_status ON hiring_requests (status)");
        db()->exec("CREATE INDEX IF NOT EXISTS idx_hreq_office ON hiring_requests (office_id)");
        db()->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_hreq_no ON hiring_requests (req_no)");
    } catch (Throwable $e) {}

    // The execution record points back at the request it came from. Additive:
    // a requisition raised directly carries NULL, exactly as it always has (§19).
    //  WHAT IT WILL COST. Added after the fact, and that is the point: the
    //  request that goes through approval carried no money at all, so a manager
    //  approved headcount and learned the price afterwards, on a record created
    //  after their decision. These four are deliberately INDICATIVE — nobody
    //  knows the exact salary when raising a request, and demanding one would
    //  stall the flow. An estimate the approver can see beats an exact number
    //  they cannot.
    if (function_exists('ensure_column')) {
        foreach ([
            ['est_cost_per_person', 'DECIMAL(14,2) NULL'],   // per person, per period
            ['est_cost_basis',      "VARCHAR(20) DEFAULT ''"],// which period — REQ_RATE_BASIS
            ['est_duration_months', 'DECIMAL(8,2) NULL'],    // how long we carry it
            ['est_onetime_cost',    'DECIMAL(14,2) NULL'],   // mobilisation, agency fee…
            //  GATE 2 · D2 — THE CORE PERSON SPECIFICATION, entered once here and
            //  inherited by every requisition raised from this request. These three
            //  are the FLOOR a requisition may make stricter and may not drop below
            //  without change control (A8).
            //
            //  Nullable and defaultless on purpose: "no minimum stated" is a real
            //  answer and must never be read as a minimum of zero, which would turn
            //  every requirement into one with a floor nobody set.
            ['min_experience_years', 'DECIMAL(5,2) NULL'],
            ['min_qualification',    "VARCHAR(40) DEFAULT ''"],
            ['essential_skills',     "VARCHAR(600) DEFAULT ''"],
        ] as [$c, $t]) { try { ensure_column('hiring_requests', $c, $t); } catch (Throwable $e) {} }
    }

    if (function_exists('ensure_column')) {
        try { ensure_column('requisitions', 'hiring_request_id', 'INT NULL'); } catch (Throwable $e) {}
        //  M4 §4 — additive, idempotent, non-destructive, forward-only. Nothing is
        //  dropped or rewritten: an existing approved request keeps its status, its
        //  decision and its submitted snapshot, and simply gains 'NONE'.
        try { ensure_column('hiring_requests', 'reapproval_state',       "VARCHAR(20) DEFAULT 'NONE'"); } catch (Throwable $e) {}
        try { ensure_column('hiring_requests', 'approved_snapshot_json', 'TEXT'); } catch (Throwable $e) {}
        try { ensure_column('hiring_requests', 'approved_snapshot_at',   "VARCHAR(30) DEFAULT ''"); } catch (Throwable $e) {}
        try { ensure_column('hiring_requests', 'reapproval_started_at',  "VARCHAR(30) DEFAULT ''"); } catch (Throwable $e) {}
        //  ---- WHO IS BEING REPLACED (UAT A1, 2026-10-18) --------------------
        //
        //    "if there is a replacement then we must be able to add the left
        //     engineer details like name, department, reporting manager,
        //     revenue he was generating, automatically fetching his month
        //     salary and other details which hiring request approver must know.
        //     Research it well and make it more detailed."
        //
        //  A replacement request asked for none of it, so an approver was shown
        //  "Inspector x 1" with no way to tell a like-for-like backfill from a
        //  quiet upgrade, and no way to ask the question that actually decides
        //  a backfill: was this seat earning its keep?
        //
        //  What is STORED is only what a person entered. Everything the system
        //  already knows — designation, branch, manager, monthly cost, what the
        //  person was billing — is fetched from the team register and the job
        //  book rather than re-typed, because a figure typed by hand into a
        //  request is a figure nobody can audit.
        try { ensure_column('hiring_requests', 'replacing_inspector_id',    'INT'); } catch (Throwable $e) {}
        try { ensure_column('hiring_requests', 'replacing_last_working_day', "VARCHAR(20) DEFAULT ''"); } catch (Throwable $e) {}
        try { ensure_column('hiring_requests', 'replacing_reason',          "VARCHAR(80) DEFAULT ''"); } catch (Throwable $e) {}
        try { ensure_column('hiring_requests', 'replacement_justification', "VARCHAR(500) DEFAULT ''"); } catch (Throwable $e) {}
        //  The fetched figures are STAMPED when the request is saved, so what
        //  the approver saw cannot change afterwards because somebody edited a
        //  salary or a job was re-invoiced. Same discipline as the approved
        //  snapshot above.
        try { ensure_column('hiring_requests', 'replacing_snapshot_json',   'TEXT'); } catch (Throwable $e) {}
        //  UAT A1 — the structured form of the two requirement lines. The TEXT
        //  columns stay canonical (the floor, the snapshot and the version diff
        //  all read them); these hold the groups that generated that text, so
        //  reopening a request shows the builder the way it was filled in.
        try { ensure_column('hiring_requests', 'essential_skills_json',  'TEXT'); } catch (Throwable $e) {}
        try { ensure_column('hiring_requests', 'min_qualification_json', 'TEXT'); } catch (Throwable $e) {}
    }

    // Vocabularies, through the engine that already exists.
    if (function_exists('lk_ensure_type_map')) {
        try {
            lk_ensure_type_map('hr_priority', 'Hiring priority', HREQ_PRIORITIES, 'People');
            lk_ensure_type_map('employment_type', 'Employment type', HREQ_EMPLOYMENT_TYPES, 'People');
            lk_ensure_type_map('hiring_request_status', 'Hiring request status', HREQ_STATUS, 'People');
        } catch (Throwable $e) {}
    }
    // §8 — extend the request-type list the application already has.
    if (function_exists('lk_type') && function_exists('lk_ensure_value')) {
        try {
            if (lk_type('requisition_type'))
                foreach (HREQ_EXTRA_REQUEST_TYPES as $c => $l) lk_ensure_value('requisition_type', $c, $l);
        } catch (Throwable $e) {}
    }
}

function hreq_priorities()       { return lk_options_or('hr_priority', HREQ_PRIORITIES); }
function hreq_employment_types() { return lk_options_or('employment_type', HREQ_EMPLOYMENT_TYPES); }
function hreq_statuses()         { return lk_options_or('hiring_request_status', HREQ_STATUS); }
// The union of what the workspace's own list holds and the types M4 adds.
// hreq_migrate() persists the additions, but the lookup list is cached for the
// life of a request — so on the very request that first creates them, reading
// the list alone would still show the old two. The union makes it immediate and
// is a no-op from the next request onward.
function hreq_request_types() {
    $live = lk_options_or('requisition_type', defined('REQ_TYPES') ? REQ_TYPES : []);
    return $live + HREQ_EXTRA_REQUEST_TYPES;
}

function hreq_now() { return function_exists('now_iso') ? now_iso() : date('c'); }
function hreq_who() {
    if (!function_exists('current_user')) return '';
    $u = current_user(); if (!$u) return '';
    return function_exists('user_name') ? (string) user_name($u) : (string) ($u['username'] ?? '');
}

// ---- Terminology lock (M4 correction §1) -----------------------------------
//  THREE DIFFERENT BUSINESS OBJECTS, THREE DIFFERENT WORDS. The application
//  holds three things a person could loosely call a "requirement", and they are
//  not the same thing, not the same table and not the same lifecycle:
//
//    HIRING REQUEST           hiring_requests   the business ASK to recruit
//    RECRUITMENT REQUISITION  requisitions      the approved EXECUTION record
//    MARKETPLACE REQUIREMENT  cx_requirements   a CLIENT-POSTED demand (Connect)
//
//  None of them is being renamed, merged or replaced. What is fixed here is the
//  WORD ON THE SCREEN: a bare, unexplained "Requirement" must never appear on a
//  recruitment screen, because a workspace that also uses the marketplace would
//  have no way of telling which of the three it is looking at.
//
//  A workspace may still choose its own word for the execution record through
//  the EXISTING terminology engine (Settings → Terminology; the recruitment
//  industry pack does exactly that). If the word it chooses is the bare
//  "Requirement", it is QUALIFIED here — "Recruitment Requirement" — rather than
//  shown plain. Nothing else about its chosen vocabulary is touched.
const HREQ_TERMS = [
    'request'     => ['Hiring Request', 'Hiring Requests'],
    'requisition' => ['Recruitment Requisition', 'Recruitment Requisitions'],
    'marketplace' => ['Marketplace Requirement', 'Marketplace Requirements'],
];
// The words that are ambiguous on their own and must always carry a qualifier.
const HREQ_AMBIGUOUS = ['requirement', 'requirements'];

function hreq_label($what = 'request', $plural = false) {
    $i = $plural ? 1 : 0;
    if ($what === 'requisition') {
        // Honour the workspace's own word, then qualify it if it is ambiguous.
        $own = function_exists('T') ? trim((string) ($plural ? TP('requisition') : T('requisition'))) : '';
        if ($own === '') return HREQ_TERMS['requisition'][$i];
        if (in_array(mb_strtolower($own), HREQ_AMBIGUOUS, true)) return 'Recruitment ' . $own;
        return $own;
    }
    return HREQ_TERMS[$what][$i] ?? HREQ_TERMS['request'][$i];
}

// ---- Capability model (M4 correction §2) -----------------------------------
//  WHO MAY RAISE A HIRING REQUEST IS A CAPABILITY QUESTION, NOT A ROLE-NAME ONE.
//
//  M4 first shipped this gate as is_coordinator_level() — a role BAND. That was
//  wrong twice over. It named roles rather than the right, and the band it names
//  (the seven management roles + Asst. Manager + Coordinator) is WIDER than the
//  permission matrix: docs/02-permission-matrix.md gives Asst. Manager no hiring
//  right at all, yet the band let one raise a request.
//
//  The capability already exists and it is not a new permission. ACCESS_MODULES
//  generates mod.<module>.view and mod.<module>.edit for every module; they are
//  granted per role AND per user on Settings → Roles & permissions, and they are
//  enforced through the same can() choke point as every other right — licence
//  first, then master, then the granted set. 'hiring' is one of those modules:
//
//      VIEW    mod.hiring.view   already enforced for these routes by
//                                ops_module_gate() before dispatch
//      CREATE  mod.hiring.edit   the existing "may add / edit in recruitment"
//      EDIT    mod.hiring.edit   right — the very capability project costing
//      SUBMIT  mod.hiring.edit   already requires before it may create a
//      CANCEL  mod.hiring.edit   requisition (projcosting.php)
//      DECIDE  hreq_can_decide() — deliberately NOT the same right
//
//  No new permission is introduced, and no second permission system is created.
//  Asking can() rather than a role band also means the request layer now obeys
//  the module licence, which a role-name check never did.
function hreq_can_view()   { return function_exists('can') && can('mod.hiring.view'); }
function hreq_can_create() { return hreq_deputation_write() || (function_exists('can') && can('mod.hiring.edit')); }

//  Owner, 7 Dec 2026 — a person leaving a long-term deputation. The replacement request is
//  RAISED FROM OPERATIONS by someone holding the "Edit jobs" tick on that deputation
//  (dep_relief_raise(), lib/deprelief.php), who may hold no recruitment tick at all. For the
//  length of that one call — and only inside the two functions below — the request layer
//  accepts the write; every other rule of hreq_save()/hreq_submit() (scope, validation,
//  snapshot, audit) still runs. The flag is never set by a route and is off by default.
function hreq_deputation_write($on = null) { static $f = false; if ($on !== null) $f = (bool) $on; return $f; }
//  Create, link (callback, so the link exists before submit) and submit. [ok, msg, id].
function hreq_raise_for_deputation(array $post, callable $link) {
    hreq_deputation_write(true);
    try {
        [$ok, $msg, $id] = hreq_save(0, $post);
        if (!$ok) return [false, $msg, 0];
        $link((int) $id);
        if (function_exists('act_log'))
            act_log('HIRING_REQUEST', (int) $id, 'SYSTEM', 'Raised from a long-term deputation (person leaving) — decided by the deputation\'s manager', ['auto' => 1]);
        [$ok2, $msg2] = hreq_submit((int) $id);
        return $ok2 ? [true, $msg2, (int) $id] : [false, $msg2, (int) $id];
    } finally { hreq_deputation_write(false); }
}
//  THE THIRD AUDITED DECISION GATE (owner, 7 Dec 2026). A replacement for a person leaving a
//  long-term deputation is decided by that deputation's manager ONLY — the coordinator named on
//  the call or the raiser's reporting manager (dep_relief_may_decide()). Authority here is WHO
//  you are for that deputation, not a tick; segregation of duties is the same rule as the other
//  two gates; the writer is the one writer, hreq_apply_decision().
function hreq_decide_for_deputation($id, $approve, $note = '') {
    hreq_migrate();
    $r = hreq_get($id); if (!$r) return [false, 'That hiring request no longer exists.'];
    $rel = function_exists('dep_relief_for_hreq') ? dep_relief_for_hreq((int) $id) : null;
    if (!$rel) return [false, 'This hiring request is not a deputation replacement.'];
    if (!function_exists('dep_relief_may_decide') || !dep_relief_may_decide($rel))
        return [false, 'Only the coordinator of this deputation or the reporting manager of the person who raised it may decide — and not the person who raised it.'];
    if (hreq_segregation_blocks($r)) return [false, 'You raised this request, so somebody else has to decide it.'];
    return hreq_apply_decision($id, $approve ? 'APPROVED' : 'REJECTED', hreq_who(), $note, 'DEPUTATION MANAGER');
}
//  The few facts a deputation screen shows about its replacement request — read here, in the
//  layer that owns the table, so no other file reads hiring_requests (M4 §D).
function hreq_brief($id) {
    if ((int) $id <= 0) return null;
    hreq_migrate();
    try { return ops_one("SELECT id, req_no, status, decided_by, decision_note, job_title, office_id FROM hiring_requests WHERE id=?", [(int) $id]) ?: null; }
    catch (Throwable $e) { return null; }
}
//  Withdraw it when the person is not leaving after all — never once Recruitment has opened
//  a requisition from it (that is Recruitment's to close).
function hreq_cancel_for_deputation($id, $note) {
    $r = hreq_get($id); if (!$r) return [true, 'Already gone.'];
    if (in_array(strtoupper((string) $r['status']), ['CANCELLED', 'REJECTED'], true)) return [true, 'Nothing to withdraw.'];
    $rq = hreq_requisitions((int) $id);
    if ($rq) return [false, 'Recruitment has already opened ' . (string) ($rq[0]['req_code'] ?? '') . ' (' . (function_exists('Tl') ? Tl('requisition') : '') . ') for this replacement — ask Recruitment to close it first, then cancel here.'];
    hreq_deputation_write(true);
    try { return hreq_cancel((int) $id, $note); } finally { hreq_deputation_write(false); }
}

//  Approval authority is held APART from creation authority on purpose — that
//  separation is the whole point of a request layer. Deciding therefore stays
//  where the application already puts recruitment approval: a management act
//  (an offer is approved by is_admin_level(), recruit_offer.php). Phase 3
//  replaces this caller with the configured approval matrix; until it does, the
//  right is not widened and it is not the create right.
//
//  The module question is asked FIRST, and that is not decoration. M10 keeps a
//  permanent guard that signs in as a master holding core administration alone
//  and calls every gate predicate in lib/; anything that still opens has escaped
//  the licence. Written as is_admin_level() alone this gate opened — a role band
//  knows nothing about what the workspace has bought. Asking can() first puts it
//  back behind licence -> module -> capability, like every other right.
function hreq_can_decide() {
    if (!hreq_can_view()) return false;
    return function_exists('is_admin_level') && is_admin_level();
}

//  Segregation of duties. The requestor must not also be the approver. The
//  canonical requestor relationship is hiring_requests.requested_by_id → users.id,
//  so that is what is compared — not a name, not a role.
//
//  There is ONE exception, and it is the one the application already states
//  elsewhere: a master. A single-administrator workspace has nobody else to
//  approve, and the same standing exception is written into report finalisation
//  ("the approver and the issuer cannot be the same", idems.php). It is an
//  exception to SEGREGATION only — the licence, the module capability and the
//  branch scope all still apply above it.
//  Branch scope, asked at the write as well as on the route. Found by mutation
//  testing: disabling hreq_scope_gate() entirely broke nothing, because the only
//  thing holding the gate in place was a source-level assertion, and the acts
//  that follow it — submit, decide, cancel, convert — trusted the route to have
//  asked. A route gate is the right place to REFUSE EARLY; it is not the right
//  place to be the only check.
function hreq_in_scope($r) {
    if (!is_array($r) || !function_exists('scope_allows')) return true;
    return (bool) scope_allows($r['office_id'] ?? null, null);
}

function hreq_is_own_request($r) {
    if (!is_array($r) || !function_exists('current_user')) return false;
    $u = current_user(); if (!$u) return false;
    $me = (int) ($u['id'] ?? 0);
    return $me > 0 && (int) ($r['requested_by_id'] ?? 0) === $me;
}
//  Phase 3 · M1 — the segregation rule alone, so the approval chain and the
//  direct decision ask exactly the same question. One rule, two readers. The
//  master exception is M4's, stated once, here, and neither broadened nor
//  narrowed by M1.
function hreq_segregation_blocks($r) {
    $row = is_array($r) ? $r : hreq_get($r);
    if (!hreq_is_own_request($row)) return false;          // not your own request: nothing to decide here

    //  GATE 4 — THE MASTER EXCEPTION IS NOW THE ORGANISATION'S DECISION.
    //
    //  This line used to read `if (is_master()) return false;` — unconditional, in
    //  every organisation, with nothing recorded when it was used. A superuser could
    //  always approve their own request and no customer could switch that off.
    //
    //  It is now asked of the organisation's configuration, in the one place Gate 4
    //  holds that question, and a master who uses the exception is AUDITED. The
    //  shape of this function is unchanged — one rule, two readers — and so is its
    //  answer whenever the organisation has the exception enabled, which is what
    //  every existing workspace is migrated to.
    if (function_exists('appr_self_allowed') && appr_self_allowed()) return false;
    if (function_exists('is_master') && is_master()
        && function_exists('appr_self_master_exception') && appr_self_master_exception()) {
        if (function_exists('appr_audit_self_exception'))
            appr_audit_self_exception(['entity' => 'HIRING_REQUEST', 'entity_id' => (int) ($row['id'] ?? 0), 'id' => 0],
                (int) ($row['requested_by_id'] ?? 0),
                (int) ((current_user()['id'] ?? 0)), ['path' => 'DIRECT']);
        return false;
    }
    return true;
}
//  GATE 4 — HAS THIS ORGANISATION EVER RAISED A HIRING REQUEST?
//
//  Asked by Gate 4's one-time migration, which needs to know whether people have
//  already been working under the old self-approval behaviour before it decides
//  what to preserve. It lives HERE because this file owns the table: the migration
//  asking the question directly would have put a second reader of hiring_requests
//  outside this layer, which the M4 suite checks for and which Gate 2 established
//  the pattern for — ask the owner, never widen the guard.
function hreq_any_exists() {
    hreq_migrate();
    try { return (int) ops_val("SELECT COUNT(*) FROM hiring_requests") > 0; }
    catch (Throwable $e) { return false; }
}

function hreq_may_decide($r) {
    if (!hreq_can_decide()) return false;
    return !hreq_segregation_blocks($r);
}

// ---- The approval chain (Phase 3 · M1) -------------------------------------
//  The chain currently open against this request, or null. The engine is
//  entity-agnostic, so this is a read of the existing tables — not a new store.
function hreq_approval($id) {
    if (!function_exists('appr_open')) return null;
    $open = appr_open('HIRING_REQUEST', (int) $id);
    if ($open) return $open;
    try { return ops_one("SELECT * FROM recruit_approval_requests WHERE entity='HIRING_REQUEST' AND entity_id=? ORDER BY id DESC LIMIT 1", [(int) $id]) ?: null; }
    catch (Throwable $e) { return null; }
}
// Its steps, for the history panel. Empty when no chain was ever started.
function hreq_approval_steps($id) {
    $a = hreq_approval($id);
    return ($a && function_exists('appr_steps')) ? appr_steps((int) $a['id']) : [];
}
// What the rule matcher is given. Department goes through the canonical label so
// a rule written in the customer's own words still matches (M3).
function hreq_appr_ctx(array $r) {
    $deptLbl = '';
    if (!empty($r['hiring_department_id']) && function_exists('vocab_value') && ($v = vocab_value((int) $r['hiring_department_id'])))
        $deptLbl = (string) ($v['code'] !== '' ? $v['code'] : $v['label']);
    return [
        'department'  => $deptLbl,
        'sbu'         => '',
        'grade'       => (string) ($r['grade'] ?? ''),
        'position'    => (string) ($r['designation'] ?? ''),
        'position_id' => (int) ($r['position_id'] ?? 0),
        // M2 — the branch dimension. A customer can now write "Ahmedabad hires
        // need the branch manager", and the quantity is what an amount band
        // reads for a hiring request: headcount, not money.
        'office_id'   => (int) ($r['office_id'] ?? 0),
        'amount'      => (int) ($r['quantity'] ?? 0),
        //  MONEY IS A SEPARATE KEY, ON PURPOSE.
        //
        //  'amount' above has always meant HEADCOUNT for a hiring request, and
        //  customers have written amount-band rules against it ("more than five
        //  people needs the director"). Now that a request carries a cost, it is
        //  tempting to make 'amount' the money — and that would silently change
        //  the meaning of every band already configured, turning "5 people" into
        //  "5 rupees". So the commitment arrives beside it under its own name,
        //  and routing by value stays an explicit choice rather than something
        //  that happens to a customer overnight.
        'commitment'  => function_exists('hreq_commitment') ? hreq_commitment($r)['total'] : 0.0,
    ];
}

function hreq_get($id) {
    hreq_migrate();
    try { $r = ops_one("SELECT * FROM hiring_requests WHERE id=?", [(int) $id]); }
    catch (Throwable $e) { return null; }
    return $r ?: null;
}

// Its own stable reference, distinct from the requisition's (§21, §22).
function hreq_next_no() {
    hreq_migrate();
    $yr = date('Y');
    try {
        $last = ops_val("SELECT req_no FROM hiring_requests WHERE req_no LIKE ? ORDER BY req_no DESC LIMIT 1", ["HRQ-$yr-%"]);
    } catch (Throwable $e) { $last = null; }
    $seq = ($last && preg_match('/-(\d{6})$/', (string) $last, $m)) ? (int) $m[1] + 1 : 1;
    return sprintf('HRQ-%s-%06d', $yr, $seq);
}

// May recruitment begin against this request? The whole point of the layer.
//  M4 §13 — THE AUTHORITATIVE RUNTIME BOUNDARY. There is no second one: every
//  execution path asks this, and it now weighs the re-approval attribute as well
//  as the lifecycle status.
function hreq_is_executable($req) {
    $r = is_array($req) ? $req : hreq_get($req);
    if (!$r) return false;
    if (empty($r['approval_required'])) return true;          // a workspace that does not require approval
    if (!in_array(strtoupper((string) $r['status']), HREQ_EXECUTABLE, true)) return false;
    return !in_array(hreq_reapproval_state($r), HREQ_REAPPROVAL_BLOCKS, true);
}

//  Why recruitment cannot run, in words a coordinator can act on. Returns '' when
//  it can — so a caller can use it directly as the refusal message.
function hreq_block_reason($req) {
    $r = is_array($req) ? $req : hreq_get($req);
    if (!$r) return 'That hiring request no longer exists.';
    if (hreq_is_executable($r)) return '';
    $st = hreq_reapproval_state($r);
    if (in_array($st, HREQ_REAPPROVAL_BLOCKS, true)) {
        if ($st === 'REJECTED')
            return 'The change to this approved request was not re-approved. Recruitment stays paused.';
        return 'This approved request has been changed in a way that needs re-approval. '
             . 'Recruitment is paused until it is re-approved.';
    }
    return 'This request is ' . strtolower((string) $r['status'])
         . '. Recruitment cannot start until it is approved.';
}

//  M4 §13/§17 — THE GATE EVERY EXECUTION PATH ASKS, given a requisition.
//  Returns '' when recruitment may proceed, or the reason it may not.
//
//  §16 / ADR-001 — a requisition raised directly carries hiring_request_id NULL.
//  It has no approved request to enforce against, and inventing an approved
//  headcount from nowhere would be a policy change, not a control. Such a
//  requisition proceeds, still subject to every existing RBAC, entitlement,
//  scope and business rule.
function hreq_req_block_reason($requisitionId) {
    $rid = (int) $requisitionId;
    if ($rid <= 0) return '';
    try { $row = ops_one("SELECT hiring_request_id FROM requisitions WHERE id=?", [$rid]); }
    catch (Throwable $e) { return ''; }
    $hid = (int) ($row['hiring_request_id'] ?? 0);
    if ($hid <= 0) return '';                       // ADR-001 — direct requisition
    return hreq_block_reason($hid);
}

// ============================================================================
//  ADR-001 — DECIDED. "Recruitment may only start from an approved request."
//
//  EXAACT has always had two ways into recruitment: the governed one (Hiring
//  Request → approval → Requisition) and the direct one (a Requisition raised
//  straight away, hiring_request_id NULL). ADR-001 left the choice to the owner
//  because it is a product policy, not a technical question: a manpower-services
//  business is authorised by its CLIENT'S order and needs the direct route,
//  while an employer hiring into its own establishment needs the approval to
//  BE the control. The owner has now chosen the second.
//
//  Implemented as ADR-001 recommended — option (c), a workspace policy — rather
//  than a hard-coded block, because the right answer differs per customer and
//  one database per tenant means each can hold its own. A workspace that needs
//  the direct route switches it off on Admin → System settings; nothing here is
//  irreversible.
//
//  THREE THINGS THIS DELIBERATELY DOES NOT DO:
//
//  1. It does not touch requisitions that ALREADY EXIST (ADR-001 consequence
//     §1, M4 §39). They stay valid, editable, recruitable and closeable. A
//     requirement raised before the policy was switched on is not retro-fitted
//     with an invented approval, and is not stranded either — inventing an
//     approved headcount from nowhere would be a fiction, and blocking work on
//     live requirements would be an outage.
//  2. It does not narrow any PERMISSION. The same people may create
//     requisitions; they must now start from an approved request. ADR-001's
//     option (d) — aligning the direct route's role band with the capability the
//     governed route uses — is a separate change needing its own regression
//     pass, and stays open.
//  3. It never blocks the GOVERNED route. hreq_to_requisition() is how an
//     approved request becomes a requisition, and gating that would close the
//     only door left.
//
//  Returns '' when creating is allowed, or the sentence to show the person.
// ============================================================================
function hreq_direct_path_allowed() {
    if (!function_exists('setting_get')) return true;
    // Default ENFORCED, per the owner's decision. A workspace that recruits on a
    // client's order rather than its own approval turns this off.
    return (string) setting_get('requisition_requires_request', '1') !== '1';
}

function hreq_direct_path_block_reason() {
    if (hreq_direct_path_allowed()) return '';
    $reqL = function_exists('hreq_label') ? mb_strtolower(hreq_label('requisition')) : 'requisition';
    $hrqL = function_exists('hreq_label') ? mb_strtolower(hreq_label('request'))     : 'hiring request';
    return 'This workspace starts recruitment from an approved ' . $hrqL . '. Raise a '
         . $hrqL . ', get it approved, then use “Start recruiting” on it — that creates the '
         . $reqL . ' for you, carrying the approved headcount across.';
}

//  M4 §14 — THE HEADCOUNT CEILING, for every write that can change executable
//  quantity. Returns '' when the quantity is allowed, or the refusal.
//
//  $exclude is the requisition being edited, so its own current seats are not
//  counted against it.
function hreq_qty_guard($hiringRequestId, $wantQty, $excludeRequisitionId = 0) {
    $hid = (int) $hiringRequestId;
    if ($hid <= 0) return '';                       // ADR-001 — nothing to enforce against
    $r = hreq_get($hid);
    if (!$r) return '';
    $approved = hreq_approved_qty($r);
    $others = 0;
    try {
        $others = (int) ops_val("SELECT COALESCE(SUM(quantity),0) FROM requisitions
                                 WHERE hiring_request_id=? AND id<>? AND UPPER(COALESCE(status,'')) <> 'CANCELLED'",
                                [$hid, (int) $excludeRequisitionId]);
    } catch (Throwable $e) { $others = 0; }
    $want = max(0, (int) $wantQty);
    if ($others + $want <= $approved) return '';
    $left = max(0, $approved - $others);
    return 'The approved headcount for this hiring request is ' . $approved
         . '. ' . ($others > 0 ? $others . ' already on other ' . (function_exists('Tlp') ? Tlp('requisition') : 'requisitions') . ', so ' : '')
         . 'only ' . $left . ' can be recruited here.';
}

//  The same ceiling, applied as a COMPENSATING check after a write that has
//  already happened. Two processes may both write and both then see the total
//  broken; both revert and both refuse, so the headcount is never over-allocated
//  — the worst case is a refusal that could in principle have succeeded, which is
//  the safe direction for a control of this kind (§25).
function hreq_qty_enforce_after_write($requisitionId, $previousQty) {
    $rid = (int) $requisitionId;
    try { $row = ops_one("SELECT hiring_request_id, quantity FROM requisitions WHERE id=?", [$rid]); }
    catch (Throwable $e) { return ''; }
    if (!$row) return '';
    $hid = (int) ($row['hiring_request_id'] ?? 0);
    if ($hid <= 0) return '';
    $why = hreq_qty_guard($hid, (int) $row['quantity'], $rid);
    if ($why === '') return '';
    try { db()->prepare("UPDATE requisitions SET quantity=? WHERE id=?")->execute([(int) $previousQty, $rid]); }
    catch (Throwable $e) {}
    if (function_exists('act_log'))
        act_log('HIRING_REQUEST', $hid, 'SYSTEM',
                'Refused: a requisition quantity change that would exceed the approved headcount',
                ['auto' => 1, 'outcome' => 'OVER_ALLOCATION_REFUSED']);
    return $why;
}

function hreq_reapproval_state($r) {
    $v = strtoupper(trim((string) (is_array($r) ? ($r['reapproval_state'] ?? '') : '')));
    return array_key_exists($v, HREQ_REAPPROVAL) ? $v : 'NONE';
}

//  The immutable approved snapshot — what the approver actually approved.
function hreq_approved_snapshot($r) {
    $raw = is_array($r) ? (string) ($r['approved_snapshot_json'] ?? '') : '';
    if ($raw === '') return null;
    $d = json_decode($raw, true);
    return is_array($d) ? $d : null;
}

//  M4 §6 — MATERIALITY IS JUDGED AGAINST THE APPROVED SNAPSHOT, never against
//  the previous edit. Ten harmless edits followed by one material one must still
//  be compared with what the approver saw.
//
//  Returns the list of material differences; empty means nothing material moved.
function hreq_material_diff($r, array $incoming = null) {
    $snap = hreq_approved_snapshot($r);
    if (!$snap || !is_array($snap['fields'] ?? null)) return [];   // never approved: nothing to invalidate
    $was  = $snap['fields'];
    $now  = is_array($incoming) ? ($incoming + (array) $r) : (array) $r;
    $out  = [];
    foreach (HREQ_MATERIAL_FIELDS as $f => $why) {
        $a = $was[$f] ?? null; $b = $now[$f] ?? null;
        //  Ids and flags compare as integers, text as trimmed strings, so a
        //  NULL/0/'' shuffle is not reported as a business change.
        $norm = fn($v) => is_numeric($v) ? (string) (int) $v : strtolower(trim((string) $v));
        if ($norm($a) !== $norm($b)) $out[$f] = ['was' => $a, 'now' => $b, 'why' => $why];
    }
    //  §7 — quantity, asymmetrically. Up is material; down is not, and both are
    //  audited by the caller either way.
    $qWas = (int) ($was['quantity'] ?? 0); $qNow = (int) ($now['quantity'] ?? $qWas);
    if ($qNow > $qWas)
        $out['quantity'] = ['was' => $qWas, 'now' => $qNow, 'why' => 'more headcount than was authorised'];

    //  WHAT IT COSTS, on exactly the same asymmetry and for exactly the same
    //  reason. An approver said yes to a commitment of a certain size; raising
    //  it afterwards spends authority nobody granted, and is the single easiest
    //  way to route around an approval. Lowering it stays inside what was
    //  approved, so it is allowed — and still audited, like a quantity cut.
    //
    //  Compared as ONE number rather than field by field, because the fields
    //  trade off against each other: halving the duration and doubling the rate
    //  changes nothing anybody would call a change, and would otherwise fire two
    //  material differences and a needless re-approval.
    if (function_exists('hreq_commitment')) {
        $cWas = hreq_commitment($was)['total'];
        $cNow = hreq_commitment($now)['total'];
        //  A rounding tail is not a business change.
        if ($cNow - $cWas > 0.01)
            $out['commitment'] = ['was' => $cWas, 'now' => $cNow,
                                  'why' => 'a larger financial commitment than was approved'];
    }
    return $out;
}

/**
 * What this request commits the company to, as one number.
 *
 *     quantity x cost per person x duration  +  one-time cost
 *
 * Computed, never stored, so it cannot drift away from the figures it is made
 * of. Returns `has` = false when nothing was estimated, which every screen uses
 * to say "not estimated" rather than to print a confident zero.
 *
 * A per-period rate needs a duration to mean anything; a FIXED basis is the
 * whole order and needs none. That mirrors the rule on placement commercials,
 * deliberately: the same business shapes apply at both ends of the journey.
 */
//  WHICH EMPLOYMENT TYPES HAVE NO END DATE.                  (UAT A1, 2026-10-18)
//
//    "When the employee is considered as permanant the period shall not be
//     required and yearly costing shall be considered. When it is fixed term
//     contract then months or something has to be entered."
//
//  Exactly right, and the form asked everybody the same question. "For how long
//  (months)" has no sensible answer for a permanent hire — somebody either
//  leaves it blank, and the estimate reads as one month of salary, or invents a
//  number, and the approver is shown a commitment nobody intends to end.
//
//  A permanent hire is costed the way every business actually costs one: ANNUAL
//  run-rate. The duration is not asked, it is 12 months by definition, and the
//  total is labelled as a yearly cost so nobody reads it as the whole liability.
function hreq_is_openended($employmentType) {
    return in_array(strtoupper((string) $employmentType), ['PERMANENT'], true);
}

function hreq_commitment($r) {
    $n = function ($v) { return ($v === null || $v === '') ? 0.0 : (float) $v; };
    $per     = $n($r['est_cost_per_person'] ?? null);
    $months  = $n($r['est_duration_months'] ?? null);
    $onetime = $n($r['est_onetime_cost'] ?? null);
    $qty     = max(1, (int) ($r['quantity'] ?? 1));
    $basis   = (string) ($r['est_cost_basis'] ?? '');
    $perPeriod = in_array($basis, ['MONTHLY', 'MANMONTH', 'MANDAY', 'DAILY'], true);

    //  OPEN-ENDED: twelve months, whatever the form holds. Computed here rather
    //  than trusted from the post, so a stale duration saved before the type was
    //  changed — or a crafted one — cannot show the approver a different number
    //  from the one the screen showed.
    $openEnded = hreq_is_openended($r['employment_type'] ?? '');
    if ($openEnded && $perPeriod) $months = 12.0;

    //  A rate with no duration is not multiplied by a guess. It contributes what
    //  it can be known to contribute — one period — and the screen says so.
    $periods = $perPeriod ? $months : 1.0;
    $partial = $perPeriod && $months <= 0;
    if ($partial) $periods = 1.0;

    $recurring = $per * $qty * ($periods > 0 ? $periods : 0);
    $total     = $recurring + ($onetime * ($onetime > 0 ? 1 : 0));

    return [
        'has'        => ($per > 0 || $onetime > 0),
        'per_person' => $per,
        'basis'      => $basis,
        'basis_label'=> defined('REQ_RATE_BASIS') ? (REQ_RATE_BASIS[$basis] ?? $basis) : $basis,
        'months'     => $months,
        'qty'        => $qty,
        'onetime'    => $onetime,
        'recurring'  => $recurring,
        'total'      => $total,
        'per_period' => $perPeriod,
        'partial'    => $partial && !$openEnded,   // a rate was given but no duration
        //  Open-ended hires are costed as an annual run-rate, and every screen
        //  that prints a total must say so rather than implying a finite
        //  commitment. $partial is forced off above: twelve months is not a
        //  missing answer, it is the definition.
        'open_ended' => $openEnded,
        'period_note'=> $openEnded
            ? 'per year — a permanent role has no end date, so this is the annual run-rate'
            : '',
    ];
}

// ---- Save -----------------------------------------------------------------
// Returns [ok, message, id]. Validates against the real masters rather than
// trusting what the browser sent — a dropdown is not a security boundary (§37).
function hreq_save($id, array $post) {
    // The right is asked HERE, where the write happens, and not only on the
    // route — so a helper called directly, an AJAX handler added later or a
    // Phase-3 caller cannot reach the table around the capability (§5).
    if (!hreq_can_create())
        return [false, 'You do not have the right to raise or change a hiring request.', 0];
    hreq_migrate();
    $id = (int) $id;
    $existing = $id > 0 ? hreq_get($id) : null;
    if ($id > 0 && !$existing) return [false, 'That hiring request no longer exists.', 0];

    //  PHASE 3 · M4 — THE RE-APPROVAL PATH. An approved request used to be simply
    //  immutable ("…which is not built yet"). It can now be changed by anyone with
    //  the edit right, and what happens next depends entirely on WHAT changed,
    //  judged against the snapshot the approver actually approved.
    $wasApproved = $existing && strtoupper((string) $existing['status']) === 'APPROVED';
    if ($wasApproved) {
        //  §8 — approval_required is not a field, it is the CONTROL. Turning it off
        //  after approval would retire the approval entirely, so it is refused
        //  outright and no re-approval route is offered for it. A crafted POST
        //  reaches this line exactly as the form does.
        if (array_key_exists('approval_required', $post)
            && (int) !empty($post['approval_required']) !== (int) !empty($existing['approval_required'])) {
            if (function_exists('act_log'))
                act_log('HIRING_REQUEST', (int) $id, 'SYSTEM',
                        'Refused: an attempt to change the approval requirement on an approved request',
                        ['auto' => 1, 'outcome' => 'DENIED']);
            return [false, 'The approval requirement of an approved request cannot be changed.', 0];
        }
    }
    if ($existing && !$wasApproved && strtoupper((string) $existing['status']) === 'APPROVED')
        return [false, 'This request is approved.', 0];
    if ($existing && in_array(strtoupper((string) $existing['status']), ['REJECTED', 'CANCELLED'], true))
        return [false, 'A ' . strtolower($existing['status']) . ' request cannot be edited.', 0];
    if ($existing && !hreq_in_scope($existing))
        return [false, 'This hiring request is outside your office / branch scope.', 0];

    $qty = (int) ($post['quantity'] ?? 1);
    if ($qty <= 0) return [false, 'How many people are needed? Enter at least one.', 0];

    $title = trim((string) ($post['job_title'] ?? ''));
    if ($title === '') return [false, 'Say what is being requested.', 0];

    // Requestor — a canonical identity, checked against the register (§6, §43).
    //  requested_by_id -> users.id IS the requestor relationship. So it is filled
    //  from whoever is signed in when nothing was chosen, and a partial update
    //  that simply does not carry the field cannot silently erase it.
    $byId = (int) ($post['requested_by_id'] ?? 0) ?: null;
    if (!$byId && !array_key_exists('requested_by_id', $post) && $existing)
        $byId = (int) ($existing['requested_by_id'] ?? 0) ?: null;
    if (!$byId && !$existing && function_exists('current_user') && ($cu = current_user()))
        $byId = (int) ($cu['id'] ?? 0) ?: null;
    if ($byId) {
        try { $u = ops_one("SELECT id, is_active FROM users WHERE id=?", [$byId]); } catch (Throwable $e) { $u = null; }
        if (!$u) return [false, 'That requestor is not someone in this workspace.', 0];
    }
    // Departments — resolved through the canonical vocabulary, never free text.
    $deptId = function ($v) {
        $v = trim((string) $v); if ($v === '') return null;
        if (ctype_digit($v)) { $row = function_exists('vocab_value') ? vocab_value((int) $v) : null; }
        else { $row = function_exists('dept_of') ? dept_of($v) : null; }
        return $row ? (int) $row['id'] : null;
    };
    $reqDept = $deptId($post['requesting_department_id'] ?? '');
    $hirDept = $deptId($post['hiring_department_id'] ?? '');
    foreach ([['requesting_department_id', $reqDept], ['hiring_department_id', $hirDept]] as $d) {
        if (trim((string) ($post[$d[0]] ?? '')) !== '' && $d[1] === null)
            return [false, 'That department is not one this workspace knows.', 0];
        if ($d[1] !== null && function_exists('vocab_value')) {
            $row = vocab_value($d[1]);
            if (!$row || (int) $row['type_id'] !== (int) vocab_type_id('department'))
                return [false, 'That department is not a department.', 0];
            if ((int) ($row['active'] ?? 1) !== 1)
                return [false, 'That department is switched off and cannot be requested against.', 0];
        }
    }
    // Position — must exist, be active, and be one this user may act on.
    $posId = (int) ($post['position_id'] ?? 0) ?: null;
    if ($posId) {
        try { $p = ops_one("SELECT id, active, office_id FROM positions WHERE id=?", [$posId]); } catch (Throwable $e) { $p = null; }
        if (!$p) return [false, 'That position does not exist.', 0];
        if ((int) ($p['active'] ?? 1) !== 1) return [false, 'That position is switched off.', 0];
        if (function_exists('scope_office_allows') && !scope_office_allows($p['office_id'] ?? null))
            return [false, 'That position is outside your office / branch scope.', 0];
    }
    // A partial update that does not carry office_id must neither move the
    // request to "no branch" nor slip past the scope check by omission.
    $office = (int) ($post['office_id'] ?? 0) ?: null;
    if ($office === null && !array_key_exists('office_id', $post) && $existing)
        $office = (int) ($existing['office_id'] ?? 0) ?: null;
    if ($office !== null && function_exists('scope_allows') && !scope_allows($office, null))
        return [false, 'That branch is outside your office / branch scope.', 0];

    $reqBy = trim((string) ($post['required_by'] ?? ''));
    if ($reqBy !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', substr($reqBy, 0, 10)))
        return [false, 'The required-by date is not a date.', 0];

    $prio = strtoupper(trim((string) ($post['priority'] ?? 'NORMAL'))) ?: 'NORMAL';
    if (!isset(hreq_priorities()[$prio])) return [false, 'That is not a priority this workspace uses.', 0];
    $emp = strtoupper(trim((string) ($post['employment_type'] ?? '')));
    if ($emp !== '' && !isset(hreq_employment_types()[$emp])) return [false, 'That is not an employment type this workspace uses.', 0];
    $rtype = strtoupper(trim((string) ($post['request_type'] ?? '')));
    if ($rtype !== '' && !isset(hreq_request_types()[$rtype])) return [false, 'That is not a request type this workspace uses.', 0];

    //  The money. Indicative, optional, and never negative — a negative cost
    //  would read as income on every screen that sums these.
    $money = function ($k) use ($post) {
        $v = $post[$k] ?? null;
        return ($v === null || $v === '') ? null : (float) $v;
    };
    $estPer = $money('est_cost_per_person'); $estMonths = $money('est_duration_months');
    $estOne = $money('est_onetime_cost');
    foreach ([[$estPer, 'cost per person'], [$estMonths, 'duration'], [$estOne, 'one-time cost']] as [$v, $lbl])
        if ($v !== null && $v < 0) return [false, 'The ' . $lbl . ' cannot be a negative number.', 0];
    $estBasis = trim((string) ($post['est_cost_basis'] ?? ''));
    if ($estBasis !== '' && defined('REQ_RATE_BASIS') && !isset(REQ_RATE_BASIS[$estBasis]))
        return [false, 'That is not a rate basis this workspace uses.', 0];
    if ($estPer !== null && $estPer > 0 && $estBasis === '') $estBasis = 'MONTHLY';

    //  GATE 2 · R-23 — THE CORE PERSON SPECIFICATION, VALIDATED.
    //
    //  These three are the floor every requisition and every candidate review is
    //  judged against, so a value the comparison cannot read is worse than no
    //  value at all: rver_qual_rank() answers -1 for a code it does not know,
    //  which reads as "no minimum stated" and silently switches the protection
    //  off. A typo must therefore be refused here, not absorbed.
    $minQual = strtoupper(trim((string) ($post['min_qualification'] ?? '')));
    if ($minQual !== '') {
        $qualList = function_exists('rver_qual_options') ? rver_qual_options() : [];
        $qualKeys = array_map('strtoupper', array_map('strval', array_keys($qualList)));
        if (!in_array($minQual, $qualKeys, true))
            return [false, 'That is not a qualification level this workspace uses.', 0];
    }
    //  Years, not a lifetime. The column holds DECIMAL(5,2), so an unbounded
    //  number would be truncated by the database instead of questioned here, and
    //  a floor nobody can meet is a request that can never be filled.
    $minExp = null;
    if (array_key_exists('min_experience_years', $post)
        && trim((string) $post['min_experience_years']) !== '') {
        $minExp = (float) $post['min_experience_years'];
        if ($minExp < 0)  return [false, 'The minimum experience cannot be a negative number.', 0];
        if ($minExp > 60) return [false, 'Please enter the minimum experience in years (60 at most).', 0];
        $minExp = round($minExp, 2);
    }

    //  ---- UAT A1: the requirement builder, before the write ---------------
    //
    //  THE TEXT STAYS CANONICAL. essential_skills and min_qualification are
    //  material fields — the requisition's floor is measured against them, the
    //  approved snapshot carries them and the version diff decides re-approval
    //  from them. The builder GENERATES that text rather than replacing it, so
    //  every existing reader is untouched.
    //
    //  And a request saved WITHOUT the builder keeps whatever text it had:
    //  $skillGroups is empty, the old branch runs, and no existing approved
    //  request suddenly diffs as materially changed because the format moved.
    $skillGroups = hreq_req_groups_from_post($post, 'skills_grp');
    $qualGroups  = hreq_req_groups_from_post($post, 'qual_grp');
    $skillText   = $skillGroups ? mb_substr(hreq_req_groups_text($skillGroups), 0, 600) : '';
    $qualText    = $qualGroups  ? mb_substr(hreq_req_groups_text($qualGroups), 0, 200)  : $minQual;
    $skillJson   = $skillGroups ? (string) json_encode($skillGroups) : '';
    $qualJson    = $qualGroups  ? (string) json_encode($qualGroups)  : '';

    //  ---- the replacement block, worked out before the write --------------
    //  The snapshot is taken HERE rather than at render time, so what the
    //  approver is shown cannot change later because a salary was edited or a
    //  job re-invoiced. Taken only when a person is actually named, and only
    //  re-taken when the named person changes — editing a request's wording
    //  must not quietly restate last year's billing as this month's.
    $replId = hreq_is_replacement($rtype) ? (int) ($post['replacing_inspector_id'] ?? 0) : 0;
    $replLwd = $replId > 0 ? substr(trim((string) ($post['replacing_last_working_day'] ?? '')), 0, 10) : '';
    $replReason = '';
    if ($replId > 0) {
        $rr = strtoupper(trim((string) ($post['replacing_reason'] ?? '')));
        if ($rr !== '' && array_key_exists($rr, hreq_leaver_reasons())) $replReason = $rr;
    }
    $replWhy  = $replId > 0 ? substr(trim((string) ($post['replacement_justification'] ?? '')), 0, 500) : '';
    $replSnap = '';
    if ($replId > 0) {
        $wasSame = $existing && (int) ($existing['replacing_inspector_id'] ?? 0) === $replId
                   && trim((string) ($existing['replacing_snapshot_json'] ?? '')) !== '';
        $replSnap = $wasSame ? (string) $existing['replacing_snapshot_json']
                             : (string) json_encode(hreq_leaver_snapshot($replId));
    }

    $cols = [
        'status'                   => $existing ? (string) $existing['status'] : 'DRAFT',
        'requested_by_id'          => $byId,
        'requested_by_name'        => trim((string) ($post['requested_by_name'] ?? '')),
        'requesting_department_id' => $reqDept,
        'hiring_department_id'     => $hirDept,
        'designation'              => trim((string) ($post['designation'] ?? '')),
        'grade'                    => trim((string) ($post['grade'] ?? '')),
        'position_id'              => $posId,
        'new_position_requested'   => !empty($post['new_position_requested']) ? 1 : 0,
        'job_title'                => $title,
        'job_description'          => (string) ($post['job_description'] ?? ''),
        'quantity'                 => $qty,
        'office_id'                => $office,
        'work_location'            => trim((string) ($post['work_location'] ?? '')),
        'client_id'                => (int) ($post['client_id'] ?? 0) ?: null,
        'project_ref'              => trim((string) ($post['project_ref'] ?? '')),
        'required_by'              => substr($reqBy, 0, 10),
        'employment_type'          => $emp,
        'request_type'             => $rtype,
        //  ---- WHO IS BEING REPLACED (UAT A1) -----------------------------
        //  Cleared when the type is not a replacement, so changing a request
        //  from "replacement" to "new position" cannot leave a leaver silently
        //  attached to it and shown to an approver who is no longer being told
        //  about one. The fetched figures are stamped below.
        'replacing_inspector_id'    => $replId,
        'replacing_last_working_day'=> $replLwd,
        'replacing_reason'          => $replReason,
        'replacement_justification' => $replWhy,
        'replacing_snapshot_json'   => $replSnap,
        'priority'                 => $prio,
        'reason'                   => trim((string) ($post['reason'] ?? '')),
        'approval_required'        => isset($post['approval_required']) ? (int) !!$post['approval_required'] : 1,
        'est_cost_per_person'      => $estPer,
        'est_cost_basis'           => $estBasis,
        'est_duration_months'      => $estMonths,
        'est_onetime_cost'         => $estOne,
        //  GATE 2 · D2 — THE CORE PERSON SPECIFICATION. Entered once, here, on the
        //  request the approver signs, and inherited by every requisition raised
        //  from it. These three are the FLOOR a requisition may make stricter and
        //  may not drop below without change control (A8).
        //
        //  Nullable on purpose: a request that states no minimum has no floor, and
        //  an absent value must never be read as a floor of zero.
        'min_experience_years'     => $minExp,
        'min_qualification'        => $skillGroups ? $qualText   : $minQual,
        'essential_skills'         => $skillGroups ? $skillText  : mb_substr(trim((string) ($post['essential_skills'] ?? '')), 0, 600),
        'essential_skills_json'    => $skillJson,
        'min_qualification_json'   => $qualJson,
    ];
    $now = hreq_now(); $who = hreq_who();
    //  GATE 2 — AN APPROVED REQUIREMENT IS NOT EDITED IN PLACE.
    //
    //  M4 wrote the incoming values into the row and only THEN noticed the change
    //  was material. The approved snapshot survived in its column, so nothing was
    //  lost, but every screen, count and export then read the PROPOSED values as
    //  though an approver had agreed to them: a pending change was silently
    //  effective. That is the defect Gate 2 exists to remove.
    //
    //  So the classification happens BEFORE the write. A material change to an
    //  approved request becomes a PROPOSAL and this row is left exactly as the
    //  approver left it. A non-material change still takes the ordinary edit path
    //  below, which is what D7 allows.
    //
    //  The WHOLE submit becomes the proposal, not just its material parts.
    //  Splitting it would let somebody slip a material change into an otherwise
    //  harmless edit and have the remainder applied at once, leaving the record in
    //  a state no approver saw and no version records.
    if ($existing && $wasApproved && function_exists('rver_propose')) {
        $approvedFields = rver_approved_fields('HIRING_REQUEST', $id);
        if ($approvedFields === null) {
            //  Approved before Gate 2 and never versioned: adopt the snapshot it
            //  already has as version 1, so it has a floor to be judged against.
            rver_ensure_initial('HIRING_REQUEST', $id, $existing,
                                ['note' => 'Adopted from the approval snapshot taken before versioning']);
            $approvedFields = rver_approved_fields('HIRING_REQUEST', $id);
        }
        if (is_array($approvedFields)) {
            $proposedRow = rver_field_set('HIRING_REQUEST', $cols + (array) $existing);
            $g2diff = rver_diff('HIRING_REQUEST', $approvedFields, $proposedRow);
            if ($g2diff['is_material']) {
                //  Q10 — the reason is mandatory, and it is the caller's to supply.
                $why = trim((string) ($post['change_reason'] ?? ''));
                if ($why === '')
                    return [false, 'This change alters what was approved ('
                        . implode(', ', array_keys($g2diff['material']))
                        . '). Give a reason for the change so it can go to change control.', $id];
                [$pok, $pmsg] = rver_propose('HIRING_REQUEST', $id, $cols, $why,
                    is_array($post['change_docs'] ?? null) ? $post['change_docs'] : []);
                //  The row is deliberately NOT written on either outcome: a refused
                //  proposal must not leave the change half-applied.
                return [$pok, $pmsg, $id];
            }
        }
    }
    if ($existing) {
        $set = implode(',', array_map(fn($c) => "$c=?", array_keys($cols)));
        db()->prepare("UPDATE hiring_requests SET $set, updated_by=?, updated_at=? WHERE id=?")
            ->execute([...array_values($cols), $who, $now, $id]);
    } else {
        $keys = array_keys($cols);
        $ph = implode(',', array_fill(0, count($keys) + 4, '?'));
        db()->prepare("INSERT INTO hiring_requests (req_no," . implode(',', $keys) . ",created_by,created_at,updated_at) VALUES ($ph)")
            ->execute([hreq_next_no(), ...array_values($cols), $who, $now, $now]);
        $id = (int) db()->lastInsertId();
    }
    if (function_exists('custom_save')) custom_save('hiring_request', $id, $post);
    // AUDIT. This called activity_log() — a function that does not exist anywhere
    // in the application — so it was a silent no-op behind function_exists() and
    // nothing here was ever audited. act_log() is the real spine (M1 finding G).
    if (function_exists('act_log'))
        act_log('HIRING_REQUEST', $id, 'SYSTEM', ($existing ? 'Hiring request updated: ' : 'Hiring request raised: ') . $title, ['auto' => 1]);
    //  M4 §9/§10 — CLASSIFY THE CHANGE, against the APPROVED snapshot.
    if ($wasApproved) {
        $after = hreq_get($id);
        $diff  = hreq_material_diff($after);
        if (!$diff) {
            //  Non-material: allowed, still executable, and still audited. "Not
            //  material" means no re-approval, never no record.
            if (function_exists('act_log'))
                act_log('HIRING_REQUEST', (int) $id, 'SYSTEM',
                        'Approved request changed — nothing material; the approval still stands',
                        ['auto' => 1, 'outcome' => 'NON_MATERIAL']);
            return [true, 'Hiring request saved. The approval still stands.', $id];
        }
        [$ok, $msg] = hreq_require_reapproval($id, $diff);
        return [true, $msg, $id];
    }
    return [true, $existing ? 'Hiring request saved.' : 'Hiring request created.', $id];
}

//  GATE 2 — THE TWO WRITES THE VERSIONING ENGINE NEEDS, KEPT INSIDE THIS LAYER.
//
//  lib/reqversion.php owns requirement versioning for BOTH entities, but this file
//  owns the hiring_requests table — a boundary the M4 suite enforces by reading
//  every other library for SQL against it. Rather than widen that guard, the
//  engine asks here. One table, one owner, and the versioning engine stays
//  entity-agnostic.

//  Apply an approved version's field set to the record. Only real columns, never
//  the identity or the bookkeeping, and only ever called from rver_apply() inside
//  its transaction.
function hreq_apply_approved_version($id, array $fields, $version = 0) {
    $id = (int) $id;
    if (!hreq_write_version_fields($id, $fields)) return false;
    hreq_write_approved_snapshot($id, $fields, $version);
    //  ONE audit line for ONE act: the approved requirement moved to a new version.
    //  The versioning engine records the proposal's own history; this records that
    //  the RECORD changed, which is what this layer is accountable for.
    if (function_exists('act_log'))
        act_log('HIRING_REQUEST', $id, 'SYSTEM',
                'Approved version ' . (int) $version . ' applied to the record',
                ['auto' => 1, 'outcome' => 'VERSIONED', 'body' => json_encode(array_keys($fields))]);
    return true;
}

function hreq_write_version_fields($id, array $fields) {
    $id = (int) $id; if ($id <= 0 || !$fields) return false;
    $cols = [];
    foreach ($fields as $c => $v) {
        if (!preg_match('~^[a-z_][a-z0-9_]*$~', (string) $c)) continue;
        if (in_array($c, ['id', 'req_no', 'created_at', 'created_by'], true)) continue;
        $cols[$c] = $v;
    }
    if (!$cols) return false;
    $set = implode(',', array_map(fn($c) => "$c=?", array_keys($cols)));
    try {
        db()->prepare("UPDATE hiring_requests SET $set, updated_at=? WHERE id=?")
            ->execute([...array_values($cols), hreq_now(), $id]);
        return true;
    } catch (Throwable $e) { return false; }
}

//  Record the newly approved snapshot beside the version chain, so every existing
//  reader of approved_snapshot_json sees the approved values without being
//  rewritten. One authority, two readers.
function hreq_write_approved_snapshot($id, array $fields, $version = 0) {
    try {
        db()->prepare("UPDATE hiring_requests SET approved_snapshot_json=?, approved_snapshot_at=? WHERE id=?")
            ->execute([json_encode(['fields' => $fields, 'at' => hreq_now(), 'version' => (int) $version]),
                       hreq_now(), (int) $id]);
        return true;
    } catch (Throwable $e) { return false; }
}

//  Move the re-approval marker. The states are this layer's own vocabulary
//  (HREQ_REAPPROVAL), so an unknown one is refused rather than stored.
function hreq_set_reapproval($id, $state) {
    $state = strtoupper(trim((string) $state));
    if (!array_key_exists($state, HREQ_REAPPROVAL)) return false;
    try {
        db()->prepare("UPDATE hiring_requests SET reapproval_state=?, updated_at=? WHERE id=?")
            ->execute([$state, hreq_now(), (int) $id]);
    } catch (Throwable $e) { return false; }
    if (function_exists('act_log'))
        act_log('HIRING_REQUEST', (int) $id, 'SYSTEM',
                'Re-approval state is now ' . (HREQ_REAPPROVAL[$state] ?? $state),
                ['auto' => 1, 'outcome' => $state]);
    return true;
}

//  M4 §10 — a material change invalidates the standing approval and asks the
//  EXISTING approval engine for a new decision. It creates no approval mechanism
//  of its own: appr_start() is the same call hreq_submit() makes, so the matrix,
//  authority, delegation, scope, segregation, inbox, SLA and notifications are
//  the ones M1/M2/M3 already built and proved.
//
//  §25 — the move to REQUIRED is an atomic compare-and-swap, so two users saving
//  a material change at the same moment cannot both start a chain. Only the
//  winner proceeds; the loser finds the request already in re-approval, which is
//  the correct answer for it.
function hreq_require_reapproval($id, array $diff) {
    $id = (int) $id;
    $st = db()->prepare("UPDATE hiring_requests SET reapproval_state='REQUIRED', reapproval_started_at=?,
                         updated_at=? WHERE id=? AND COALESCE(reapproval_state,'NONE') IN ('NONE','REAPPROVED','REJECTED')");
    $st->execute([hreq_now(), hreq_now(), $id]);
    //  The new value always differs from the matched ones, so 0 rows can only mean
    //  another process got there first — never "the value was already identical".
    $won = $st->rowCount() > 0;

    $names = implode(', ', array_keys($diff));
    if (function_exists('act_log')) {
        if ($won) {
            act_log('HIRING_REQUEST', $id, 'SYSTEM',
                    'Material change after approval — re-approval required (' . $names . ')',
                    ['auto' => 1, 'outcome' => 'MATERIAL', 'body' => json_encode($diff)]);
            act_log('HIRING_REQUEST', $id, 'SYSTEM', 'Recruitment execution blocked pending re-approval',
                    ['auto' => 1, 'outcome' => 'BLOCKED']);
        } else {
            act_log('HIRING_REQUEST', $id, 'SYSTEM',
                    'Further material change while re-approval was already open (' . $names . ')',
                    ['auto' => 1, 'outcome' => 'MATERIAL', 'body' => json_encode($diff)]);
        }
    }
    if (!$won) return [true, 'Saved. This request is already awaiting re-approval.'];

    //  Hand it to the engine that already exists. If no rule matches, the request
    //  stays REQUIRED and is decided directly through hreq_apply_decision() —
    //  exactly the behaviour hreq_submit() has for a first approval.
    $started = false;
    if (function_exists('appr_start')) {
        try {
            //  The SAME call hreq_submit() makes, through the SAME context helper —
            //  so the matrix, authority, delegation, scope and segregation cannot
            //  drift apart between a first approval and a re-approval.
            $r = hreq_get($id);
            [$started, $apprId] = appr_start('HIRING_REQUEST', $id, hreq_appr_ctx($r),
                'Re-approval — hiring request ' . (string) ($r['req_no'] ?? '') . ' — ' . (string) ($r['job_title'] ?? ''),
                function_exists('hreq_commitment') ? hreq_commitment($r)['total'] : 0);
            if ($started && $apprId > 0)
                db()->prepare("UPDATE hiring_requests SET approval_ref=? WHERE id=?")->execute([(string) $apprId, $id]);
            $started = $started && $apprId > 0;
        } catch (Throwable $e) { $started = false; }
    }
    if ($started) {
        db()->prepare("UPDATE hiring_requests SET reapproval_state='IN_PROGRESS', updated_at=?
                       WHERE id=? AND reapproval_state='REQUIRED'")->execute([hreq_now(), $id]);
        if (function_exists('act_log'))
            act_log('HIRING_REQUEST', $id, 'SYSTEM', 'Re-approval submitted to the approval chain', ['auto' => 1]);
        return [true, 'Saved. This change needs re-approval, which has been sent to the approvers. '
                    . 'Recruitment is paused until it is approved.'];
    }
    return [true, 'Saved. This change needs re-approval before recruitment can continue.'];
}

// ---- Submit — takes the snapshot (§12) ------------------------------------
// What the request MEANT when it was sent. A later edit to the department or
// designation master cannot silently change the meaning of what was approved.
function hreq_snapshot(array $r) {
    $dept = fn($id) => ($id && function_exists('vocab_value') && ($v = vocab_value((int) $id)))
        ? (function_exists('vocab_display') ? vocab_display($v) : $v['label']) : '';
    $desig = function_exists('lk_options_or') ? lk_options_or('designation', defined('DESIGNATIONS') ? DESIGNATIONS : []) : [];
    $pos = null;
    if (!empty($r['position_id'])) { try { $pos = ops_one("SELECT code, name FROM positions WHERE id=?", [(int) $r['position_id']]); } catch (Throwable $e) {} }
    //  M4 §5 — the snapshot must answer "what exactly was approved?", so it keeps
    //  BOTH the words the approver saw (resolved labels, below) AND the raw
    //  comparable values materiality is judged on. It stores every user-editable
    //  field, not only the material ones: deciding materiality is a comparison
    //  OVER the snapshot, so the snapshot cannot be selective.
    $fields = [];
    foreach (['job_title','job_description','designation','grade','position_id','new_position_requested',
              'quantity','employment_type','work_location','required_by','priority','reason',
              'request_type','project_ref','office_id','client_id','hiring_department_id',
              'requesting_department_id','requested_by_id','requested_by_name','approval_required',
              'est_cost_per_person','est_cost_basis','est_duration_months','est_onetime_cost',
              //  GATE 2 — the core person specification is part of what was approved,
              //  so it is part of the snapshot a requisition's floor is judged against.
              'min_experience_years','min_qualification','essential_skills'] as $f)
        $fields[$f] = $r[$f] ?? null;

    return [
        'taken_at'             => hreq_now(),
        'fields'               => $fields,
        'job_title'            => (string) ($r['job_title'] ?? ''),
        'job_description'      => (string) ($r['job_description'] ?? ''),
        'designation'          => (string) ($r['designation'] ?? ''),
        'designation_display'  => (string) ($desig[$r['designation'] ?? ''] ?? ($r['designation'] ?? '')),
        'requesting_department'=> $dept($r['requesting_department_id'] ?? 0),
        'hiring_department'    => $dept($r['hiring_department_id'] ?? 0),
        'position'             => $pos ? trim(($pos['code'] ?? '') . ' ' . ($pos['name'] ?? '')) : '',
        'quantity'             => (int) ($r['quantity'] ?? 0),
        'grade'                => (string) ($r['grade'] ?? ''),
        'employment_type'      => (string) ($r['employment_type'] ?? ''),
        'work_location'        => (string) ($r['work_location'] ?? ''),
        'required_by'          => (string) ($r['required_by'] ?? ''),
        'priority'             => (string) ($r['priority'] ?? ''),
    ];
}

function hreq_submit($id) {
    if (!hreq_can_create()) return [false, 'You do not have the right to submit a hiring request.'];
    hreq_migrate();
    $r = hreq_get($id); if (!$r) return [false, 'That hiring request no longer exists.'];
    if (!hreq_in_scope($r)) return [false, 'This hiring request is outside your office / branch scope.'];
    $st = strtoupper((string) $r['status']);
    if ($st !== 'DRAFT') return [false, 'Only a draft can be submitted (this one is ' . strtolower($st) . ').'];
    if ((int) $r['quantity'] <= 0) return [false, 'Say how many people are needed before submitting.'];
    if (trim((string) $r['job_title']) === '') return [false, 'Say what is being requested before submitting.'];
    $next = empty($r['approval_required']) ? 'APPROVED' : 'SUBMITTED';
    // The snapshot is taken HERE, before the chain is started, so what the
    // approvers are shown and what the record says was approved are the same
    // thing — and a later edit to a master cannot change it (M4 §12).
    db()->prepare("UPDATE hiring_requests SET status=?, snapshot_json=?, submitted_at=?, updated_by=?, updated_at=? WHERE id=?")
        ->execute([$next, json_encode(hreq_snapshot($r)), hreq_now(), hreq_who(), hreq_now(), (int) $id]);
    if (function_exists('act_log'))
        act_log('HIRING_REQUEST', (int) $id, 'SYSTEM', 'Submitted for approval', ['auto' => 1]);

    // Phase 3 · M1 — hand the request to the EXISTING approval engine. A chain
    // starts only where an administrator has configured a rule that matches; if
    // none does, the request stays SUBMITTED and is decided directly, exactly as
    // M4 behaved. Nothing is forced on a workspace that has configured nothing.
    //  Owner, 7 Dec 2026: a replacement for a person leaving a long-term deputation is decided
    //  by that deputation's manager ONLY (dep_relief_decide()); the general chain is not run.
    $depLinked = function_exists('dep_relief_for_hreq') && dep_relief_for_hreq((int) $id);
    //  It stays SUBMITTED, waiting on that manager.
    if ($next === 'SUBMITTED' && !$depLinked && function_exists('appr_start')) {
        $fresh = hreq_get($id) ?: $r;
        [$started, $apprId] = appr_start('HIRING_REQUEST', (int) $id, hreq_appr_ctx($fresh),
                                         'Hiring request ' . (string) $r['req_no'] . ' — ' . (string) $r['job_title'],
                                         //  What the approver is being asked to commit. /my-approvals
                                         //  already renders this as "Value"; it was simply never sent.
                                         function_exists('hreq_commitment') ? hreq_commitment($fresh)['total'] : 0);
        if ($started && $apprId > 0) {
            db()->prepare("UPDATE hiring_requests SET status='UNDER_REVIEW', approval_ref=?, updated_at=? WHERE id=?")
                ->execute([(string) $apprId, hreq_now(), (int) $id]);
            if (function_exists('act_log'))
                act_log('HIRING_REQUEST', (int) $id, 'SYSTEM', 'Sent to its approvers (chain #' . (int) $apprId . ')', ['auto' => 1]);
            return [true, 'Request submitted — it is now with its approvers.'];
        }
    }
    return [true, $next === 'APPROVED' ? 'Request submitted — this workspace does not require approval, so it is ready.' : 'Request submitted for approval.'];
}

// ---- The ONE writer of a decision (Phase 3 · M1) ---------------------------
//  Both ways of deciding a hiring request come through here — the direct
//  decision (hreq_decide) and the approval chain (appr_callback) — so there is
//  one place that changes the approved/rejected state, one place that stamps who
//  decided and when, and one audit entry, whichever route was taken.
//
//  It deliberately does NOT ask the authority question. Its two callers each ask
//  it in the way that is right for them: hreq_decide() asks the capability, the
//  scope and the segregation rule; the chain asks appr_can_act() and appr_guard(),
//  which ask entitlement, scope and the same segregation rule. Both are audited
//  by the write-path test, and this function is not reachable from any route.
//
//  The STATE rule lives here, once, so neither route can approve something that
//  is no longer open for decision — a cancelled or already-decided request is
//  refused whichever way the decision arrives.
function hreq_apply_decision($id, $result, $by, $note = '', $source = 'DIRECT') {
    hreq_migrate();
    $r = hreq_get($id); if (!$r) return [false, 'That hiring request no longer exists.'];
    $st = strtoupper((string) $r['status']);
    //  M4 §11 — RE-APPROVAL USES THIS WRITER. There is no second decision writer:
    //  an approved request whose re-approval is running is decided here too, so
    //  authority, segregation, delegation and audit are the same code for both.
    $reSt = hreq_reapproval_state($r);
    $isReapproval = ($st === 'APPROVED' && in_array($reSt, ['REQUIRED', 'IN_PROGRESS'], true));
    //  ONE state gate for BOTH routes, before anything is written. A first
    //  approval is decided from SUBMITTED or UNDER_REVIEW; a re-approval is
    //  decided from APPROVED while its re-approval is open. Nothing else is
    //  decidable, and no write happens above this line.
    if (!$isReapproval && !in_array($st, ['SUBMITTED', 'UNDER_REVIEW'], true))
        return [false, 'Only a submitted request can be decided (this one is ' . strtolower($st) . ').'];
    if ($isReapproval) {
        $to  = strtoupper((string) $result) === 'APPROVED' ? 'APPROVED' : 'REJECTED';
        $who = trim((string) $by) !== '' ? (string) $by : hreq_who();
        //  PHASE 3 · M6 (adversarial pass 3) — THE DECISION IS A COMPARE-AND-SWAP.
        //
        //  The state gate above is a CHECK, and the write below used to be
        //  "WHERE id=?" — check-then-write, which is not atomic. Two approvers
        //  deciding the same re-approval at the same moment both passed the gate,
        //  both wrote, and BOTH WERE TOLD THEIR DECISION WAS RECORDED. Measured on
        //  MariaDB: two successes out of two processes, in two runs out of five,
        //  leaving one request carrying two contradictory decisions in its audit
        //  trail. SQLite hid it by serialising writers.
        //
        //  The swap adds the state the gate just checked to the WHERE, so only the
        //  process that still finds it there may write. The loser is told plainly
        //  and writes nothing — no state, no audit, no claim.
        $cas = " AND UPPER(COALESCE(status,''))='APPROVED'"
             . " AND UPPER(COALESCE(reapproval_state,'')) IN ('REQUIRED','IN_PROGRESS')";
        if ($to === 'APPROVED') {
            //  GATE 2 — THE DECISION IS WHERE THE CHANGE TAKES EFFECT.
            //
            //  The proposed values live on a proposal, not on this row, so
            //  re-snapshotting the row would capture the values the approver was
            //  replacing. The versioning engine applies the proposal: it writes the
            //  record, appends the new approved version and refreshes the snapshot,
            //  all in one transaction. If it cannot, nothing here claims it did.
            if (function_exists('rver_pending') && ($g2p = rver_pending('HIRING_REQUEST', (int) $id))) {
                [$g2ok, $g2msg] = rver_apply((int) $g2p['id'],
                    ['decided_by' => $who, 'note' => substr(trim((string) $note), 0, 400)]);
                if (!$g2ok) return [false, $g2msg];
                //  rver_apply() has set the state, the snapshot and the version; only
                //  the decision's own fields are left to record.
                db()->prepare("UPDATE hiring_requests SET decided_by=?, decided_at=?, decision_note=?,
                               updated_by=?, updated_at=? WHERE id=?")
                    ->execute([$who, hreq_now(), substr(trim((string) $note), 0, 400), $who, hreq_now(), (int) $id]);
                if (function_exists('act_log'))
                    act_log('HIRING_REQUEST', (int) $id, 'SYSTEM',
                            'Re-approval ' . $to . ' via ' . $source . ($who !== '' ? ' by ' . $who : ''),
                            ['auto' => 1, 'outcome' => $to, 'body' => trim((string) $note)]);
                return [true, 'Re-approval recorded — the change is now the approved '
                            . mb_strtolower(hreq_label('requisition')) . '.'];
            }
            //  No proposal: a re-approval opened before Gate 2, decided the old way.
            //  The snapshot is captured at the decision, never at submission.
            $stw = db()->prepare("UPDATE hiring_requests SET reapproval_state='REAPPROVED', decided_by=?, decided_at=?,
                           decision_note=?, approved_snapshot_json=?, approved_snapshot_at=?, updated_by=?, updated_at=? WHERE id=?" . $cas);
            $stw->execute([$who, hreq_now(), substr(trim((string) $note), 0, 400),
                           json_encode(hreq_snapshot($r)), hreq_now(), $who, hreq_now(), (int) $id]);
        } else {
            //  GATE 2 — a refused re-approval closes the proposal, keeps it on record
            //  for ever, and leaves the approved requirement untouched.
            //
            //  Symmetrical with the APPROVED branch above, and it has to be: the
            //  rejection is decided by rver_reject()'s own compare-and-swap on the
            //  proposal, which then moves the marker to REJECTED. Falling through to
            //  the $cas write below would find the marker already moved, match no
            //  rows, and report failure for a rejection that had in fact succeeded —
            //  which is how a race ends with BOTH processes saying they lost.
            if (function_exists('rver_pending') && ($g2p = rver_pending('HIRING_REQUEST', (int) $id))) {
                [$g2ok, $g2msg] = rver_reject((int) $g2p['id'], substr(trim((string) $note), 0, 400));
                if (!$g2ok) return [false, $g2msg];
                db()->prepare("UPDATE hiring_requests SET decided_by=?, decided_at=?, decision_note=?,
                               updated_by=?, updated_at=? WHERE id=?")
                    ->execute([$who, hreq_now(), substr(trim((string) $note), 0, 400), $who, hreq_now(), (int) $id]);
                if (function_exists('act_log'))
                    act_log('HIRING_REQUEST', (int) $id, 'SYSTEM',
                            'Re-approval ' . $to . ' via ' . $source . ($who !== '' ? ' by ' . $who : ''),
                            ['auto' => 1, 'outcome' => $to, 'body' => trim((string) $note)]);
                return [true, 'Re-approval rejected — the approved ' . mb_strtolower(hreq_label('requisition'))
                            . ' is unchanged.'];
            }
            $stw = db()->prepare("UPDATE hiring_requests SET reapproval_state='REJECTED', decided_by=?, decided_at=?,
                           decision_note=?, updated_by=?, updated_at=? WHERE id=?" . $cas);
            $stw->execute([$who, hreq_now(), substr(trim((string) $note), 0, 400), $who, hreq_now(), (int) $id]);
        }
        //  A matched row is always a changed row here — the gate above excludes
        //  every state this write sets — so no rows matched means one thing only.
        if ((int) $stw->rowCount() < 1)
            return [false, 'Somebody else decided this re-approval a moment ago. Open it again to see the decision.'];
        if (function_exists('act_log'))
            act_log('HIRING_REQUEST', (int) $id, 'SYSTEM',
                    ($to === 'APPROVED' ? 'Re-approved' : 'Re-approval rejected') . ' via ' . $source
                    . ($who !== '' ? ' by ' . $who : ''),
                    ['auto' => 1, 'outcome' => $to === 'APPROVED' ? 'REAPPROVED' : 'REAPPROVAL_REJECTED',
                     'body' => trim((string) $note)]);
        if (function_exists('act_log'))
            act_log('HIRING_REQUEST', (int) $id, 'SYSTEM',
                    $to === 'APPROVED' ? 'Recruitment execution restored' : 'Recruitment execution remains blocked',
                    ['auto' => 1]);
        return [true, $to === 'APPROVED' ? 'Change re-approved. Recruitment can continue.'
                                         : 'Change not re-approved. Recruitment stays paused.'];
    }
    $to = strtoupper((string) $result) === 'APPROVED' ? 'APPROVED' : 'REJECTED';
    $who = trim((string) $by) !== '' ? (string) $by : hreq_who();
    //  M4 §5/§11 — THE APPROVED SNAPSHOT IS TAKEN AT THE DECISION, not at submit.
    //  The submitted snapshot answers "what was sent"; only this answers "what did
    //  the approver approve?", and the two differ whenever anything moved in
    //  between. It is written once per approval and never overwritten by a later
    //  edit — a subsequent material change compares against it, it does not
    //  replace it.
    //  M6 — the same compare-and-swap on the first decision. Two approvers acting
    //  on one submitted request must produce one decision, not two.
    $cas1 = " AND UPPER(COALESCE(status,'')) IN ('SUBMITTED','UNDER_REVIEW')";
    if ($to === 'APPROVED') {
        $stw1 = db()->prepare("UPDATE hiring_requests SET status=?, decided_by=?, decided_at=?, decision_note=?,
                       approved_snapshot_json=?, approved_snapshot_at=?, reapproval_state=?, updated_by=?, updated_at=? WHERE id=?" . $cas1);
        $stw1->execute([$to, $who, hreq_now(), substr(trim((string) $note), 0, 400),
                       json_encode(hreq_snapshot($r)), hreq_now(),
                       hreq_reapproval_state($r) === 'NONE' ? 'NONE' : 'REAPPROVED',
                       $who, hreq_now(), (int) $id]);
    } else {
        $stw1 = db()->prepare("UPDATE hiring_requests SET status=?, decided_by=?, decided_at=?, decision_note=?, updated_by=?, updated_at=? WHERE id=?" . $cas1);
        $stw1->execute([$to, $who, hreq_now(), substr(trim((string) $note), 0, 400), $who, hreq_now(), (int) $id]);
    }
    if ((int) $stw1->rowCount() < 1)
        return [false, 'Somebody else decided this request a moment ago. Open it again to see the decision.'];
    //  GATE 2 — the first approved VERSION, recorded at the decision that created
    //  it. Version 1 is what every later change is judged against, and it is never
    //  overwritten: an approved change appends version 2.
    if ($to === 'APPROVED' && function_exists('rver_ensure_initial'))
        rver_ensure_initial('HIRING_REQUEST', (int) $id, hreq_get((int) $id),
            ['decided_by' => $who, 'approval_ref' => (string) ($r['approval_ref'] ?? ''),
             'note' => 'First approved version']);
    if (function_exists('act_log'))
        act_log('HIRING_REQUEST', (int) $id, 'SYSTEM',
                $to . ' via ' . $source . ($who !== '' ? ' by ' . $who : ''),
                ['auto' => 1, 'outcome' => $to, 'body' => trim((string) $note)]);
    return [true, $to === 'APPROVED' ? 'Request approved.' : 'Request rejected.'];
}

// The direct decision. Where an approval chain is running, the chain is
// authoritative and this refuses — otherwise the two could disagree about the
// same request.
function hreq_decide($id, $approve, $note = '') {
    hreq_migrate();
    $r = hreq_get($id); if (!$r) return [false, 'That hiring request no longer exists.'];
    if (!hreq_in_scope($r)) return [false, 'This hiring request is outside your office / branch scope.'];
    if (!hreq_can_decide()) return [false, 'You are not permitted to approve or reject a hiring request.'];
    // Segregation of duties — asked here, so no caller can decide around it.
    if (!hreq_may_decide($r))
        return [false, 'You raised this request, so somebody else has to decide it.'];
    // An open chain owns this decision. Deciding around it would leave the chain
    // pending against a request that had already moved.
    $open = function_exists('appr_open') ? appr_open('HIRING_REQUEST', (int) $id) : null;
    if ($open) return [false, 'This request is with its approvers. Decide it from My approvals.'];
    if (function_exists('dep_relief_for_hreq') && dep_relief_for_hreq((int) $id))
        return [false, 'This replacement is decided by the manager of its deputation (Approvals, or Operations → Projects).'];
    return hreq_apply_decision($id, $approve ? 'APPROVED' : 'REJECTED', hreq_who(), $note, 'DIRECT');
}

function hreq_cancel($id, $note = '') {
    if (!hreq_can_create()) return [false, 'You do not have the right to cancel a hiring request.'];
    hreq_migrate();
    $r = hreq_get($id); if (!$r) return [false, 'That hiring request no longer exists.'];
    if (!hreq_in_scope($r)) return [false, 'This hiring request is outside your office / branch scope.'];
    if (strtoupper((string) $r['status']) === 'CANCELLED') return [true, 'Already cancelled.'];
    db()->prepare("UPDATE hiring_requests SET status='CANCELLED', decision_note=?, updated_by=?, updated_at=? WHERE id=?")
        ->execute([substr(trim((string) $note), 0, 400), hreq_who(), hreq_now(), (int) $id]);
    // M1 CORRECTION — a cancelled request must not leave live approval work
    // behind it. M4 wrote this function before approval chains existed and M1
    // connected chains without revisiting it, so the step stayed in the
    // approver's inbox and acting on it reported a false success. Closing the
    // chain through the engine's own helper takes it out of the inbox, out of
    // the SLA reminders and out of reach of a decision, all at once.
    $closed = function_exists('appr_cancel_open')
        ? appr_cancel_open('HIRING_REQUEST', (int) $id, 'The hiring request was cancelled.') : 0;
    if (function_exists('act_log'))
        act_log('HIRING_REQUEST', (int) $id, 'SYSTEM',
                'Cancelled' . ($closed > 0 ? ' — approval withdrawn from its approvers' : ''),
                ['auto' => 1, 'outcome' => 'CANCELLED', 'body' => trim((string) $note)]);
    return [true, 'Request cancelled.'];
}

// ---- Reopening a rejected request (UAT A1, 2026-10-18) ---------------------
//
//    "Once Hiring Request is Rejected, it cannot be edited. Suppose there is
//     mistake in period of something like that then it will be a problem or if
//     there is any typo mistake."
//
//  He is right, and the shape of the fix matters. A rejected request was
//  terminal, so a request rejected because somebody typed 6 months instead of
//  16, or put the wrong branch, could only be abandoned and retyped from
//  scratch — losing the discussion, the approval history and the trail that
//  explains why the company hired at all.
//
//  The transition added is REJECTED -> DRAFT, and it is recorded in
//  docs/03-object-lifecycles.md in the same commit as this code. Three
//  properties make it safe, and each is here deliberately:
//
//    · IT DOES NOT UN-REJECT ANYTHING. The request returns to DRAFT — the
//      state it was in before anybody approved anything — so it must be
//      submitted and approved again on its own merits. There is no path from
//      REJECTED to APPROVED that does not pass an approver.
//    · THE REJECTION SURVIVES. The decision, who made it and their note stay
//      in the approval history; reopening adds an entry, it erases none. An
//      approver looking at the resubmission can see it was rejected before and
//      why, which is exactly what they need to judge it.
//    · IT IS THE SAME RIGHT AS RAISING ONE, plus the same office scope. It
//      grants nobody anything they did not already have.
function hreq_reopen($id, $why = '') {
    if (!hreq_can_create()) return [false, 'You do not have the right to reopen a hiring request.'];
    hreq_migrate();
    $r = hreq_get($id); if (!$r) return [false, 'That hiring request no longer exists.'];
    if (!hreq_in_scope($r)) return [false, 'This hiring request is outside your office / branch scope.'];
    $st = strtoupper((string) $r['status']);
    if ($st !== 'REJECTED')
        return [false, 'Only a rejected request can be reopened. This one is ' . $st . '.'];
    $why = trim((string) $why);
    if ($why === '')
        return [false, 'Say what you are correcting, so the approver who rejected it can see what changed.'];

    db()->prepare("UPDATE hiring_requests SET status='DRAFT', updated_by=?, updated_at=? WHERE id=?")
        ->execute([hreq_who(), hreq_now(), (int) $id]);
    //  Any approval chain from the rejected round is closed, so the old round
    //  cannot be acted on after the request has moved on.
    if (function_exists('appr_cancel_open'))
        appr_cancel_open('HIRING_REQUEST', (int) $id, 'The request was reopened for correction.');
    if (function_exists('act_log'))
        act_log('HIRING_REQUEST', (int) $id, 'SYSTEM',
                'Reopened for correction after rejection',
                ['auto' => 1, 'outcome' => 'DRAFT', 'body' => substr($why, 0, 400)]);
    return [true, 'Reopened as a draft. Correct it and submit it again — it needs a fresh approval, '
                . 'and the earlier rejection stays in its history.'];
}

// ---- Request -> Requisition (§18, §20) ------------------------------------
//  THE boundary this milestone exists to create: recruitment execution cannot
//  begin from a request that is not ready. M4 makes that refusable; Phase 3 adds
//  the routing that reaches APPROVED.
//
//  Cardinality is one request to MANY requisitions (§20). A request for ten
//  people may legitimately be executed as two requisitions of five in different
//  branches, so nothing here forces one-to-one. What is NOT allowed is
//  converting more people than were approved.
function hreq_requisitions($id) {
    hreq_migrate();
    try { return ops_all("SELECT * FROM requisitions WHERE hiring_request_id=? ORDER BY id", [(int) $id]); }
    catch (Throwable $e) { return []; }
}

// How many of the approved headcount are already being executed.
function hreq_converted_qty($id) {
    $n = 0;
    foreach (hreq_requisitions($id) as $r) {
        if (in_array(strtoupper((string) $r['status']), ['CANCELLED'], true)) continue;
        $n += max(1, (int) ($r['quantity'] ?? 1));
    }
    return $n;
}

//  M4 §14 — THE CEILING IS THE APPROVED FIGURE, not the figure on the row.
//
//  A material quantity increase is applied to the row immediately and invalidates
//  the approval (§10); the row therefore says 99 while the approver authorised 10.
//  Reading the row here would let an unapproved increase raise the ceiling the
//  moment it was typed, which is precisely the bypass M4 exists to stop. The
//  approved snapshot is the authority, and the row is used only where no approval
//  has happened yet (a workspace that requires none).
function hreq_approved_qty($r) {
    $r = is_array($r) ? $r : hreq_get($r);
    if (!$r) return 0;
    $snap = hreq_approved_snapshot($r);
    if ($snap && isset($snap['fields']['quantity'])) return max(0, (int) $snap['fields']['quantity']);
    return max(0, (int) ($r['quantity'] ?? 0));
}

function hreq_remaining_qty($id) {
    $r = hreq_get($id); if (!$r) return 0;
    return max(0, hreq_approved_qty($r) - hreq_converted_qty($id));
}

// Create the execution record. Returns [ok, message, requisitionId].
// ---- The link to a costing (owner, 9 Nov 2026) --------------------------------
// The hiring_requests table is read and written only here (M4 layer rule); the
// costing asks through these.
function hreq_costing_migrate() {
    hreq_migrate();
    if (function_exists('ensure_column')) foreach (['costing_id', 'costing_line_id'] as $c)
        try { ensure_column('hiring_requests', $c, 'INT NULL'); } catch (Throwable $e) {}
}
function hreq_link_costing($id, $costingId, $lineId) {
    hreq_costing_migrate();
    db()->prepare("UPDATE hiring_requests SET costing_id=?, costing_line_id=? WHERE id=?")->execute([(int) $costingId, (int) $lineId, (int) $id]);
    act_log('HIRING_REQUEST', (int) $id, 'SYSTEM', 'Linked to project costing #' . (int) $costingId . ', role #' . (int) $lineId, ['auto' => 1]);
}
// People already asked for on a costing role (requests not rejected or cancelled).
function hreq_costing_line_qty($lineId) {
    hreq_costing_migrate();
    try { return (int) ops_val("SELECT COALESCE(SUM(quantity),0) FROM hiring_requests WHERE costing_line_id=? AND UPPER(COALESCE(status,'')) NOT IN ('REJECTED','CANCELLED')", [(int) $lineId]); }
    catch (Throwable $e) { return 0; }
}
function hreq_for_costing_line($lineId) {
    hreq_costing_migrate();
    try { return ops_all("SELECT id, req_no, status, quantity FROM hiring_requests WHERE costing_line_id=? ORDER BY id", [(int) $lineId]) ?: []; }
    catch (Throwable $e) { return []; }
}

function hreq_to_requisition($id, $qty = 0) {
    if (!hreq_can_create())
        return [false, 'You do not have the right to raise a ' . (function_exists('Tl') ? Tl('requisition') : 'requisition') . ' from this request.', 0];
    hreq_migrate();
    if (function_exists('req_migrate')) req_migrate();
    $r = hreq_get($id); if (!$r) return [false, 'That hiring request no longer exists.', 0];
    if (!hreq_in_scope($r)) return [false, 'This hiring request is outside your office / branch scope.', 0];

    // The boundary. Nothing below runs for a request that is not ready.
    if (!hreq_is_executable($r))
        return [false, 'This request is ' . strtolower((string) $r['status'])
            . '. Recruitment cannot start until it is approved.', 0];

    $left = hreq_remaining_qty($id);
    if ($left <= 0) return [false, 'Every approved vacancy on this request is already being recruited.', 0];
    $qty = (int) $qty ?: $left;
    if ($qty > $left) return [false, 'Only ' . $left . ' of the approved headcount is left to recruit.', 0];

    // The department goes across as the canonical identity AND the text column,
    // exactly as a directly raised requisition now does.
    $deptCode = ''; $deptId = (int) ($r['hiring_department_id'] ?: $r['requesting_department_id'] ?: 0) ?: null;
    if ($deptId && function_exists('vocab_value')) { $v = vocab_value($deptId); if ($v) $deptCode = (string) $v['code']; }

    $code = function_exists('recruit_req_code')
        ? recruit_req_code((int) ($r['office_id'] ?? 0), (int) ($r['client_id'] ?? 0), date('Y-m-d'))
        : (function_exists('ops_next_code') ? ops_next_code('requisitions', 'req_code', 'REQ') : 'REQ-' . $id);

    //  THE APPROVED FIGURE BECOMES THE BUDGET BASELINE.
    //
    //  Without this the requisition starts with no budget, and the placement
    //  commercial approved later is measured against an estimate nobody
    //  approved. Carrying it across means the variance on every hire is against
    //  a number a named person actually said yes to.
    //
    //  Only what was approved is carried. A request with no estimate leaves the
    //  requisition's budget untouched at zero, exactly as it is today.
    $estCost  = ($r['est_cost_per_person'] ?? null) !== null ? (float) $r['est_cost_per_person'] : 0.0;
    $estBasis = (string) ($r['est_cost_basis'] ?? '') ?: 'MONTHLY';

    //  R-23 — THE APPROVED SPECIFICATION BECOMES THE REQUISITION'S STARTING POINT.
    //
    //  The floor only works if the requisition actually carries it. It did not:
    //  the three specification columns exist on requisitions, rver_floor_breaches()
    //  measures against them, and this insert left all three empty. Because
    //  "removing the requirement entirely" is the strongest weakening there is,
    //  an empty value counts as a breach — so a request that stated a minimum
    //  produced requisitions that breached their own parent's floor from the
    //  moment they were created, and a request that stated nothing produced a
    //  recruitment with no stated requirement at all.
    //
    //  The APPROVED version is carried across, never the live row: the floor is
    //  what a named person agreed to, which is the whole point of having one.
    //  A request with no approved version yet (or approved before Gate 2) falls
    //  back the same way rver_hr_floor() does, so the two always agree.
    $spec = function_exists('rver_approved_fields')
        ? rver_approved_fields('HIRING_REQUEST', (int) $id) : null;
    if (!is_array($spec)) {
        $snap = hreq_approved_snapshot($r);
        $spec = is_array($snap['fields'] ?? null) ? $snap['fields'] : $r;
    }
    $specExp  = ($spec['min_experience_years'] ?? null) !== null
                && trim((string) $spec['min_experience_years']) !== ''
                ? (float) $spec['min_experience_years'] : null;
    $specQual = strtoupper(trim((string) ($spec['min_qualification'] ?? '')));
    $specSkil = trim((string) ($spec['essential_skills'] ?? ''));

    db()->prepare("INSERT INTO requisitions
        (req_code, hiring_request_id, office_id, client_id, department, department_id, designation, grade,
         position_id, quantity, req_type, project_site, deploy_location, start_date, responsibilities,
         budgeted_cost, rate_basis,
         min_experience_years, min_qualification, essential_skills,
         status, approved_by, approval_date, created_by, created_at)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?, 'OPEN', ?, ?, ?, ?)")
        ->execute([$code, (int) $id, $r['office_id'], $r['client_id'], $deptCode, $deptId,
                   $r['designation'], $r['grade'], $r['position_id'], $qty, $r['request_type'],
                   $r['project_ref'], $r['work_location'], $r['required_by'], $r['job_description'],
                   $estCost, $estBasis,
                   $specExp, $specQual, $specSkil,
                   (string) $r['decided_by'], (string) substr((string) $r['decided_at'], 0, 10),
                   hreq_who(), hreq_now()]);
    $rid = (int) db()->lastInsertId();

    //  M4 §14/§25 — THE CEILING, RE-CHECKED AFTER THE INSERT.
    //
    //  The check above is check-then-insert, which is not atomic. Under real
    //  concurrency on MariaDB two processes both passed the check and both took
    //  the last seat: measured, 11 allocated against an approved 10. SQLite hid it
    //  because it serialises writers with a database-level lock — which is exactly
    //  why MariaDB is the authoritative engine.
    //
    //  The edit path already compensates after its write; creation now does the
    //  same. The row is inserted, the total is re-read, and a requisition that
    //  broke the ceiling is removed again. Two racing processes may both revert,
    //  which refuses an allocation that could in principle have succeeded — the
    //  safe direction for a headcount control, and never an over-allocation.
    $approvedNow = hreq_approved_qty($r);
    $totalNow = (int) ops_val("SELECT COALESCE(SUM(quantity),0) FROM requisitions
                               WHERE hiring_request_id=? AND UPPER(COALESCE(status,'')) <> 'CANCELLED'", [(int) $id]);
    if ($totalNow > $approvedNow) {
        try { db()->prepare("DELETE FROM requisitions WHERE id=?")->execute([$rid]); } catch (Throwable $e) {}
        if (function_exists('act_log'))
            act_log('HIRING_REQUEST', (int) $id, 'SYSTEM',
                    'Refused: a requisition that would have exceeded the approved headcount',
                    ['auto' => 1, 'outcome' => 'OVER_ALLOCATION_REFUSED']);
        return [false, 'Another user took the last of the approved headcount while this was being raised.', 0];
    }

    // Raised from a won costing: the requisition's budget is the costing's
    // (rate, margin, cost build-up), so every hire is measured against it.
    if (function_exists('pc_requisition_from_hreq')) pc_requisition_from_hreq($rid, $r);
    if (function_exists('reqf_sync')) reqf_sync($rid);
    if (function_exists('act_log'))
        act_log('HIRING_REQUEST', (int) $id, 'SYSTEM', 'Recruitment requisition ' . $code . ' raised for ' . $qty, ['auto' => 1]);
    return [true, (function_exists('TH') ? TH('requisition') : 'Requisition') . ' ' . $code
        . ' raised for ' . $qty . ' of the approved headcount.', $rid];
}

// ---- Scope (§35) ----------------------------------------------------------
// One door, the pattern M14 established and M3 extended to candidates. A hiring
// request belongs to a branch; a user may only act within their own.
//  The DECISION, kept separate from the REFUSAL. ops_require() redirects and
//  exits, which makes a gate impossible to ask a question of — so the question
//  is asked here, and answered with a reason or an empty string. That is what
//  the tests exercise; hreq_scope_gate() is the one-line refusal around it.
function hreq_scope_reason() {
    if (!function_exists('scope_allows')) return '';
    $id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
    if ($id > 0) {
        $r = hreq_get($id);
        if ($r && !scope_allows($r['office_id'] ?? null, null))
            return 'This hiring request is outside your office / branch scope.';
    }
    // A branch named on the way in must also be one they may use.
    $to = (int) ($_POST['office_id'] ?? 0);
    if ($to > 0 && !scope_allows($to, null)) return 'That branch is outside your office / branch scope.';
    return '';
}
function hreq_scope_gate() {
    $why = hreq_scope_reason();
    ops_require($why === '', $why);
}

// Only requests this user may see.
function hreq_list($status = '') {
    hreq_migrate();
    $w = []; $a = [];
    if ($status !== '') { $w[] = 'status=?'; $a[] = strtoupper($status); }
    if (function_exists('scope_office_clause')) {
        [$sw, $sa] = scope_office_clause('office_id');
        if ($sw && $sw !== '1=1') { $w[] = $sw; $a = array_merge($a, $sa); }
    }
    $sql = "SELECT * FROM hiring_requests" . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . " ORDER BY id DESC";
    try { return ops_all($sql, $a); } catch (Throwable $e) { return []; }
}

//  B8 — the one query global search needs, kept HERE because this layer owns
//  the table. test_m4_correction.php asserts that no file but this one reads or
//  writes hiring_requests, and that boundary is deliberate: it is what stops a
//  second door opening onto a record that carries an approval decision. Search
//  therefore asks the layer instead of reaching past it — the same way it asks
//  recruitment for rasg_cand_scope() and rcc_scope_req().
//
//  Scope and permission are the register's own. hreq_list() scopes by OFFICE
//  ONLY — no SBU clause — and this must match it exactly; adding an SBU
//  restriction here would hide requests from people the register shows them to.
//  The caller checks hreq_can_view(); this refuses anyway, so the function is
//  safe wherever it is called from.
function hreq_search($like, $limit = 6) {
    if (!hreq_can_view()) return [];
    hreq_migrate();
    $w = []; $a = [];
    if (function_exists('scope_office_clause')) {
        [$sw, $sa] = scope_office_clause('office_id');
        if ($sw && $sw !== '1=1') { $w[] = $sw; $a = array_merge($a, $sa); }
    }
    $w[] = '(req_no LIKE ? OR designation LIKE ? OR job_title LIKE ?)';
    array_push($a, $like, $like, $like);
    $n = max(1, (int) $limit);
    try {
        return ops_all("SELECT id, req_no, designation, job_title, status, requested_by_name
                        FROM hiring_requests WHERE " . implode(' AND ', $w) . "
                        ORDER BY id DESC LIMIT $n", $a);
    } catch (Throwable $e) { return []; }
}

// ---- Routes ---------------------------------------------------------------
//  One dispatcher, one door. Scope first, then permission, exactly as every
//  other register in the application does — no second access-control mechanism.
function ops_hiring_requests($route, $method) {
    // The house order, and the order the enforcement has to be read in:
    //   licence + module   ops_module_gate() — already ran, before dispatch
    //   capability         here, so a direct invocation cannot skip it
    //   object scope       here, before anything reads an id
    ops_require(hreq_can_view(), 'You do not have access to recruitment.');
    hreq_scope_gate();                       // M4 — branch scope, before anything reads an id
    hreq_migrate();
    $mayRaise  = hreq_can_create();          // CAPABILITY, not a role name (§2)
    $mayDecide = hreq_can_decide();

    if ($method === 'POST') {
        ops_require($mayRaise, 'You do not have the right to raise or change a hiring request.');
        $do = (string) ($_POST['do'] ?? '');
        $id = (int) ($_POST['id'] ?? 0);
        if ($do === 'save') {
            [$ok, $msg, $newId] = hreq_save($id, $_POST);
            flash($msg, $ok ? 'success' : 'error');
            redirect($ok ? '/hiring-request?id=' . $newId : '/hiring-requests'); return true;
        }
        if ($do === 'submit')  { [$ok, $msg] = hreq_submit($id);  flash($msg, $ok ? 'success' : 'error'); redirect('/hiring-request?id=' . $id); return true; }
        if ($do === 'cancel')  { [$ok, $msg] = hreq_cancel($id, (string) ($_POST['note'] ?? '')); flash($msg, $ok ? 'success' : 'error'); redirect('/hiring-request?id=' . $id); return true; }
        if ($do === 'reopen')  { [$ok, $msg] = hreq_reopen($id, (string) ($_POST['reopen_why'] ?? '')); flash($msg, $ok ? 'success' : 'error'); redirect('/hiring-request?id=' . $id); return true; }
        if ($do === 'decide') {
            // Recording a decision is an administrator's act. Phase 3 replaces
            // this with the approval engine; the state change stays here so both
            // go through one place.
            ops_require($mayDecide, 'You are not permitted to approve or reject a hiring request.');
            // Segregation of duties — the requestor is not the approver.
            ops_require(hreq_may_decide($id), 'You raised this request, so somebody else has to decide it.');
            //  THE DECISION MUST BE SAID, NOT INFERRED.
            //
            //  This read `=== 'approve'`, which made EVERYTHING ELSE a rejection:
            //  a missing parameter, a mis-cased value, a button whose value a
            //  browser or proxy dropped, a replayed form from an older build. A
            //  rejection is not the safe default — it ends the request, tells the
            //  requester they were turned down, and is not a state anybody can
            //  quietly take back. Doing nothing and saying why is the safe
            //  default, so an unrecognised decision is refused outright.
            $decision = strtolower(trim((string) ($_POST['decision'] ?? '')));
            if ($decision !== 'approve' && $decision !== 'reject') {
                flash('That decision did not come through — nothing has been changed. '
                    . 'Please press Approve or Reject again.', 'error');
                redirect('/hiring-request?id=' . $id); return true;
            }
            [$ok, $msg] = hreq_decide($id, $decision === 'approve', (string) ($_POST['note'] ?? ''));
            flash($msg, $ok ? 'success' : 'error'); redirect('/hiring-request?id=' . $id); return true;
        }
        if ($do === 'raise-requisition') {
            [$ok, $msg, $rid] = hreq_to_requisition($id, (int) ($_POST['qty'] ?? 0));
            flash($msg, $ok ? 'success' : 'error');
            redirect($ok ? '/requisition?id=' . $rid : '/hiring-request?id=' . $id); return true;
        }
    }

    if ($route === 'hiring-request') {
        $id = (int) ($_GET['id'] ?? 0);
        $r = $id > 0 ? hreq_get($id) : null;
        if ($id > 0 && !$r) { http_response_code(404); view('notfound'); return true; }
        // Asked again where the record is actually read. The gate above refuses
        // earlier and more kindly, but it must not be the only thing standing
        // between a bookmarked URL and another branch's request.
        ops_require(hreq_in_scope($r), 'This hiring request is outside your office / branch scope.');
        view('ops/hiring_request', [
            'req'        => $r,
            'mayRaise'   => $mayRaise,
            // What the screen offers is what the server would actually allow —
            // the segregation rule included. The button is not the boundary; it
            // simply stops offering an act that would be refused.
            'mayDecide'  => $mayDecide && ($r ? hreq_may_decide($r) : true),
            'requisitions' => $r ? hreq_requisitions($id) : [],
            'remaining'  => $r ? hreq_remaining_qty($id) : 0,
            'people'     => function_exists('rcc_users') ? rcc_users() : [],
            'offices'    => function_exists('offices_list') ? offices_list() : [],
            'positions'  => function_exists('positions_all') ? positions_all(true) : [],
        ]);
        return true;
    }
    view('ops/hiring_request_list', ['rows' => hreq_list((string) ($_GET['status'] ?? '')), 'mayRaise' => $mayRaise]);
    return true;
}

// ============================================================================
//  WHO IS BEING REPLACED — the facts an approver needs.      (UAT A1, 2026-10-18)
//
//    "if there is a replacement then we must be able to add the left engineer
//     details like name, department, reporting manager, revenue he was
//     generating, automatically fetching his month salary and other details
//     which hiring request approver must know."
//
//  Everything below is FETCHED, not asked. A requester types who is leaving,
//  when, and why; the designation, branch, reporting line, monthly cost and
//  what the person was billing come from the team register and the job book.
//  A cost typed by hand into a request is a number nobody can audit, and the
//  person raising a backfill is rarely the person who knows it.
//
//  MONEY OBEYS THE MATRIX. The salary figure needs data.salary and the billing
//  figure needs data.revenue — both permissions the matrix already defines.
//  A coordinator without them raises the request and simply does not see those
//  two lines; the approver, who normally holds them, does. Nothing here grants
//  anything, and no figure is smuggled into a field the viewer may not read.
// ============================================================================

//  Which request types are a replacement. BACKFILL is included deliberately:
//  covering somebody on leave or secondment asks exactly the same questions.
function hreq_is_replacement($requestType) {
    return in_array(strtoupper((string) $requestType), ['REPLACEMENT', 'BACKFILL'], true);
}

//  Why somebody left. A lookup so a workspace can use its own words.
function hreq_leaver_reasons() {
    $def = [
        'RESIGNED'       => 'Resigned',
        'CONTRACT_ENDED' => 'Contract ended',
        'TERMINATED'     => 'Terminated',
        'TRANSFERRED'    => 'Transferred to another branch / unit',
        'RETIRED'        => 'Retired',
        'ABSCONDED'      => 'Absconded / stopped attending',
        'ON_LEAVE'       => 'On long leave (this is a temporary backfill)',
        'OTHER'          => 'Other',
    ];
    return function_exists('lk_options_or') ? lk_options_or('leaver_reason', $def) : $def;
}

//  Everybody who could be the person being replaced. The team register, not the
//  user list: somebody can leave the company without ever having had a login.
function hreq_leaver_choices() {
    try {
        return ops_all("SELECT id, name, first_name, last_name, COALESCE(designation,'') designation,
                               COALESCE(sbu,'') sbu, COALESCE(status,'') status, home_office_id
                          FROM inspectors ORDER BY name, id");
    } catch (Throwable $e) { return []; }
}

//  WHAT THE PERSON WAS BILLING. Twelve months of their own jobs, from the job
//  book. Returned as nulls rather than zeros when it cannot be computed, so a
//  screen can say "not known" instead of printing a confident 0.
function hreq_leaver_billing($inspectorId, $months = 12) {
    $inspectorId = (int) $inspectorId;
    if ($inspectorId <= 0) return ['jobs' => null, 'revenue' => null, 'from' => null];
    $from = date('Y-m-d', strtotime('-' . max(1, (int) $months) . ' month'));
    try {
        $row = ops_one("SELECT COUNT(*) n, COALESCE(SUM(COALESCE(j.invoice_value,0)),0) v
                          FROM jobs j
                         WHERE j.inspector_id = ?
                           AND COALESCE(j.scheduled_date, substr(j.created_at,1,10)) >= ?", [$inspectorId, $from]);
    } catch (Throwable $e) { return ['jobs' => null, 'revenue' => null, 'from' => $from]; }
    return ['jobs' => (int) ($row['n'] ?? 0), 'revenue' => (float) ($row['v'] ?? 0), 'from' => $from];
}

//  The whole picture of the person being replaced, ready to render or to stamp.
//  Money keys are ABSENT — not zero, not null — when the viewer may not see
//  them, so a snapshot taken by somebody without the right cannot later leak a
//  figure to a screen that would happily print it.
function hreq_leaver_snapshot($inspectorId) {
    $inspectorId = (int) $inspectorId;
    if ($inspectorId <= 0) return [];
    try { $i = ops_one("SELECT * FROM inspectors WHERE id=?", [$inspectorId]); }
    catch (Throwable $e) { return []; }
    if (!$i) return [];

    $name = trim((string) ($i['name'] ?? ''));
    if ($name === '') $name = trim(($i['first_name'] ?? '') . ' ' . ($i['last_name'] ?? ''));

    $out = [
        'id'          => $inspectorId,
        'name'        => $name,
        'emp_code'    => (string) ($i['emp_code'] ?? ''),
        'designation' => (string) ($i['designation'] ?? ''),
        'department'  => (string) ($i['sbu'] ?? ''),
        'status'      => (string) ($i['status'] ?? ''),
        'taken_at'    => function_exists('now_iso') ? now_iso() : date('c'),
    ];

    //  Branch, in the workspace's own words.
    if (!empty($i['home_office_id']) && function_exists('office_name'))
        $out['branch'] = (string) office_name((int) $i['home_office_id']);

    //  Reporting line — who the seat answered to, which is who feels the gap.
    if (!empty($i['reports_to_id'])) {
        try {
            $m = ops_one("SELECT name, first_name, last_name FROM inspectors WHERE id=?", [(int) $i['reports_to_id']]);
            if ($m) {
                $mn = trim((string) ($m['name'] ?? ''));
                if ($mn === '') $mn = trim(($m['first_name'] ?? '') . ' ' . ($m['last_name'] ?? ''));
                if ($mn !== '') $out['reports_to'] = $mn;
            }
        } catch (Throwable $e) { /* a missing manager is not an error */ }
    }

    //  ---- money, only for eyes the matrix allows -------------------------
    $maySalary  = !function_exists('can') || can('data.salary');
    $mayRevenue = function_exists('can_see_revenue') ? can_see_revenue()
                 : (!function_exists('can') || can('data.revenue'));

    if ($maySalary && ($i['salary_ctc'] ?? null) !== null && (float) $i['salary_ctc'] > 0)
        $out['monthly_cost'] = (float) $i['salary_ctc'];

    if ($mayRevenue) {
        $b = hreq_leaver_billing($inspectorId, 12);
        if ($b['jobs'] !== null) {
            $out['jobs_12m']    = $b['jobs'];
            $out['revenue_12m'] = $b['revenue'];
            $out['billing_from']= $b['from'];
        }
    }
    return $out;
}

//  Read a stamped snapshot back. Returns [] for anything that is not one, so a
//  caller never has to guard the json_decode itself.
function hreq_leaver_stamped($r) {
    $j = (string) ($r['replacing_snapshot_json'] ?? '');
    if ($j === '') return [];
    $a = json_decode($j, true);
    return is_array($a) ? $a : [];
}

//  The fetched facts, as one block of HTML — used on the form while raising the
//  request AND on the read-only view the approver sees, so the two can never
//  describe the same person differently.
//
//  Money lines appear only when the snapshot HOLDS them, and
//  hreq_leaver_snapshot() only puts them there for a viewer the matrix allows.
//  A stamped snapshot taken by somebody with the rights is therefore still safe
//  to render to somebody without them — the keys are simply absent.
//  $stamped says whether this came from the request's saved snapshot or is a
//  live lookup. Without it the live preview told the requester the figures were
//  "as recorded when this request was saved" before they had saved anything,
//  which is a small lie that would teach somebody to distrust the bigger claim.
function hreq_leaver_facts_html($snap, $stamped = true) {
    if (!is_array($snap) || empty($snap['name'])) return '';
    $e = fn($x) => htmlspecialchars((string) $x, ENT_QUOTES);
    $money = function ($v) use ($e) {
        $sym = function_exists('cur_sym') ? cur_sym() : '';
        return $e($sym . nf((float) $v, 0));
    };
    $bits = [];
    $bits[] = '<b>' . $e($snap['name']) . '</b>'
            . ($snap['emp_code'] ?? '' ? ' <span class="muted">· ' . $e($snap['emp_code']) . '</span>' : '');
    if (($snap['designation'] ?? '') !== '') $bits[] = $e($snap['designation']);
    if (($snap['department'] ?? '')  !== '') $bits[] = $e($snap['department']);
    if (($snap['branch'] ?? '')      !== '') $bits[] = $e($snap['branch']);
    if (($snap['reports_to'] ?? '')  !== '') $bits[] = 'reports to ' . $e($snap['reports_to']);

    $line2 = [];
    if (isset($snap['monthly_cost']))
        $line2[] = 'Monthly cost <b>' . $money($snap['monthly_cost']) . '</b>';
    if (isset($snap['revenue_12m'])) {
        $line2[] = 'Billed <b>' . $money($snap['revenue_12m']) . '</b> over the last 12 months'
                 . (isset($snap['jobs_12m']) ? ' across ' . (int) $snap['jobs_12m'] . ' job'
                        . ((int) $snap['jobs_12m'] === 1 ? '' : 's') : '');
    }
    //  Say plainly when there is nothing to show, rather than printing a
    //  confident zero — "billed 0" and "we cannot see what they billed" are
    //  very different things to an approver.
    $note = $line2 ? '' : '<br><span class="muted" style="font-size:12px">No cost or billing figures are '
          . 'shown — either they are not recorded for this person, or they are not yours to see.</span>';

    return implode(' <span class="muted">·</span> ', $bits)
         . ($line2 ? '<br>' . implode(' <span class="muted">·</span> ', $line2) : '')
         . $note
         . ($stamped && ($snap['taken_at'] ?? '') !== ''
             ? '<br><span class="muted" style="font-size:11.5px">As recorded when this request was saved ('
               . htmlspecialchars(substr((string) $snap['taken_at'], 0, 10))
               . ') — later changes to their record do not rewrite what the approver saw.</span>'
             : ($stamped ? '' : '<br><span class="muted" style="font-size:11.5px">Read from their record and the '
               . 'job book just now. Saving this request stamps these figures, so the approver sees what you '
               . 'see here.</span>'));
}

// ============================================================================
//  "MUST HAVE ALL OF" vs "ANY ONE OF".                      (UAT A1, 2026-10-18)
//
//    "Still unable to add multiple skills, multiple qualification with and or
//     selection."
//
//  Both lines were a single box. "Welding inspection, CSWIP 3.1, offshore" was
//  read as three things a candidate must ALL have, with no way to say the thing
//  real requirements actually say:
//
//      CSWIP 3.1  AND  (B.E. Mechanical OR Diploma with 10 years)
//
//  So a recruiter either over-specified and screened out people who could do
//  the job, or under-specified and let through people who could not.
//
//  THE SHAPE: a requirement is a list of GROUPS, joined by AND. Inside a group
//  the items are joined by ALL or ANY. Two levels is enough for every real
//  requirement anybody writes down, and a third would cost more in confusion at
//  the keyboard than it buys in precision.
//
//  WHY THIS IS ADDITIVE, WHICH IS THE PART THAT MATTERS. essential_skills and
//  min_qualification are MATERIAL fields: the requisition's floor is measured
//  against them, the approved snapshot carries them, and the version diff
//  reports a change to them as needing re-approval. So the structure does not
//  replace the text — it GENERATES it. Every existing reader keeps working
//  unchanged, and a request saved without using the builder has its text
//  untouched, so no existing approved request suddenly diffs as changed.
// ============================================================================

//  Decode stored JSON into groups. Anything that is not a well-formed group
//  list yields [], so a corrupt or hand-edited value degrades to "no structure"
//  rather than to a fatal.
function hreq_req_groups_decode($json) {
    if (is_array($json)) { $a = $json; }
    else {
        $json = trim((string) $json);
        if ($json === '') return [];
        $a = json_decode($json, true);
    }
    if (!is_array($a)) return [];
    $out = [];
    foreach ($a as $g) {
        if (!is_array($g)) continue;
        $mode  = strtoupper((string) ($g['mode'] ?? 'ALL'));
        if ($mode !== 'ANY') $mode = 'ALL';
        $items = [];
        foreach ((array) ($g['items'] ?? []) as $it) {
            $it = trim((string) $it);
            if ($it !== '' && !in_array($it, $items, true)) $items[] = $it;
        }
        if ($items) $out[] = ['mode' => $mode, 'items' => $items];
    }
    return $out;
}

//  Groups -> the sentence a person reads, and the text the floor is measured
//  against.
//
//  A PLAIN "ALL OF" LIST STAYS A COMMA LIST, and that is not cosmetic. These
//  two columns are MATERIAL fields: a change to them sends an approved request
//  back for re-approval. Every request written before the builder existed holds
//  a comma list, because that is what the old box asked for — so if opening one
//  and saving it rewrote "Welding inspection, CSWIP 3.1" as "Welding inspection
//  AND CSWIP 3.1", the version diff would report a material change and demand
//  re-approval for a change nobody made.
//
//  Caught by round-tripping real stored values rather than by assuming. The
//  rules below keep that round trip exact:
//
//    one group, all of   ->  A, B, C          (unchanged from the old format)
//    one group, any of   ->  A OR B
//    several groups      ->  (A, B) AND (C OR D)
//
//  Brackets appear only where a reader would otherwise have to guess the
//  precedence.
function hreq_req_groups_text($groups) {
    $groups = hreq_req_groups_decode($groups);
    if (!$groups) return '';
    $single = count($groups) === 1;
    $parts = [];
    foreach ($groups as $g) {
        $n = count($g['items']);
        if ($n === 1) { $parts[] = $g['items'][0]; continue; }
        $joined = implode($g['mode'] === 'ANY' ? ' OR ' : ', ', $g['items']);
        $parts[] = $single ? $joined : '(' . $joined . ')';
    }
    return implode(' AND ', $parts);
}

//  Read the builder's rows off a POST. One row per group: a mode and a
//  comma-separated list. Returns [] when nothing was entered, which is how the
//  caller knows to leave the existing text alone.
function hreq_req_groups_from_post($post, $prefix) {
    $modes = (array) ($post[$prefix . '_mode'] ?? []);
    $lists = (array) ($post[$prefix . '_items'] ?? []);
    $groups = [];
    foreach ($lists as $i => $raw) {
        $items = array_values(array_filter(array_map('trim', explode(',', (string) $raw)), fn($x) => $x !== ''));
        if (!$items) continue;
        $groups[] = ['mode' => strtoupper((string) ($modes[$i] ?? 'ALL')) === 'ANY' ? 'ANY' : 'ALL',
                     'items' => $items];
    }
    return hreq_req_groups_decode($groups);
}

//  A plain text value, turned into the one group it means, so somebody opening
//  an old request sees their existing wording in the builder rather than an
//  empty form that would wipe it on save.
function hreq_req_groups_from_text($text) {
    $text = trim((string) $text);
    if ($text === '') return [];
    //  Already structured? Leave it alone rather than re-parsing our own output
    //  into something subtly different.
    if (strpos($text, ' AND ') !== false || strpos($text, ' OR ') !== false) return [];
    $items = array_values(array_filter(array_map('trim', explode(',', $text)), fn($x) => $x !== ''));
    return $items ? [['mode' => 'ALL', 'items' => $items]] : [];
}
