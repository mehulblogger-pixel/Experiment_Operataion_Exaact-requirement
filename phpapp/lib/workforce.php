<?php
// ============================================================================
//  Workforce — daily inspector availability board, weekly-working-day config,
//  and the 8.5-hour daily working-hours cap.
//  Reuses the existing inspectors / jobs / voucher_entries tables.
// ============================================================================

// ============================================================================
//  OPERATIONAL STATUS — the one workforce vocabulary                  (Gate 5)
// ============================================================================
//  `inspectors.status` is the single authoritative answer to one business
//  question: MAY THIS PERSON BE GIVEN WORK TODAY. There is no second status
//  column, no parallel workforce lifecycle, and Gate 5 does not add one.
//
//  Until now that vocabulary was written down nowhere. Two values were implied
//  by a single dropdown on the Inspectors form, and spelled as bare string
//  literals in seventeen separate reads. This names them in one place so the
//  next person does not have to grep for them.
//
//    ACTIVE           on the team and available for work
//    PENDING_JOINING  hired, but their first day has not happened yet
//    INACTIVE         no longer working with us
//
//  WHY A THIRD VALUE RATHER THAN REUSING `INACTIVE`
//  A joiner and a leaver are not the same business fact. The joiner is somebody
//  HR must chase to a start date; the leaver is somebody who is finished. If
//  both read INACTIVE then the joining follow-up list cannot be built at all,
//  and a brand-new hire appears on screen as though they had been deactivated —
//  which is what an operations manager would quite reasonably escalate. Two
//  different facts sharing one label is precisely the defect the earlier gates
//  were spent removing, so it is not reintroduced here.
//
//  WHY THIS NEEDS NO CHANGE TO ANY READER
//  Every operational read in the product asks POSITIVELY for ACTIVE — either
//  `status='ACTIVE'`, or the blank-tolerant
//  `COALESCE(NULLIF(status,''),'ACTIVE')='ACTIVE'`, or `COALESCE(status,'ACTIVE')`.
//  Not one of them asks `status<>'ACTIVE'` and not one treats "not active" as
//  "has left". A new value is therefore excluded from scheduling, allocation,
//  availability and capacity the moment it exists — excluded by the rule the
//  code already states, rather than by seventeen new conditions that would each
//  have to be kept in step forever. That is what makes this the smallest safe
//  correction rather than a rewrite.
const WF_ST_ACTIVE   = 'ACTIVE';
const WF_ST_JOINING  = 'PENDING_JOINING';
const WF_ST_INACTIVE = 'INACTIVE';

function wf_statuses() {
    return [
        WF_ST_ACTIVE   => 'Active',
        WF_ST_JOINING  => 'Joining pending',
        WF_ST_INACTIVE => 'Inactive',
    ];
}
function wf_status_label($code) {
    $c = strtoupper(trim((string)$code));
    if ($c === '') $c = WF_ST_ACTIVE;            // a blank status has always meant active
    return wf_statuses()[$c] ?? $c;
}
//  Pill tone. Joining pending is deliberately 'warn', not 'bad': it is a
//  perfectly healthy state that simply needs a follow-up, and colouring it like
//  a failure would teach people to ignore the colour.
function wf_status_tone($code) {
    $c = strtoupper(trim((string)$code));
    if ($c === '') $c = WF_ST_ACTIVE;
    if ($c === WF_ST_ACTIVE)   return 'ok';
    if ($c === WF_ST_JOINING)  return 'warn';
    if ($c === WF_ST_INACTIVE) return 'mut';
    return 'mut';
}

//  The canonical "is this person operationally active" test, in PHP and in SQL.
//
//  Both deliberately REPRODUCE the behaviour already in the code rather than
//  changing it: a blank or missing status still reads as ACTIVE (field-finding
//  #26 — a person with no explicit status is a working person, because every
//  screen that deactivates somebody writes a real non-empty value). Tightening
//  that here would quietly drop existing people off the roster, which is a
//  different change from the one Gate 5 is for.
function wf_is_active($status) {
    $c = strtoupper(trim((string)$status));
    return ($c === '' ? WF_ST_ACTIVE : $c) === WF_ST_ACTIVE;
}
function wf_active_sql($alias = '') {
    $p = $alias === '' ? '' : rtrim($alias, '.') . '.';
    return "COALESCE(NULLIF(" . $p . "status,''),'" . WF_ST_ACTIVE . "')='" . WF_ST_ACTIVE . "'";
}

//  HAS THIS PERSON LEFT? — deliberately NOT the opposite of wf_is_active().
//
//  This is the correction that made the third status value safe. "Not available
//  for work" and "has left the company" were the same test everywhere the kit
//  recovery features asked the question — `COALESCE(status,'ACTIVE')<>'ACTIVE'`
//  — because with only two values they WERE the same thing. With a joiner in the
//  vocabulary they are not: somebody issued a laptop and an ID card a week before
//  their first day would have been reported as a leaver with unreturned company
//  property, and chased for it. Leaving is INACTIVE and nothing else.
function wf_has_left($status) {
    return strtoupper(trim((string)$status)) === WF_ST_INACTIVE;
}
function wf_left_sql($alias = '') {
    $p = $alias === '' ? '' : rtrim($alias, '.') . '.';
    return "UPPER(TRIM(COALESCE(" . $p . "status,'')))='" . WF_ST_INACTIVE . "'";
}

// ----------------------------------------------------------------------------
//  JOINING — the one activation boundary
// ----------------------------------------------------------------------------
//  A person becomes operationally ACTIVE when they JOIN, and at no other
//  moment. Accepting an offer creates the team member — the record, the
//  employee number, the branch and the reporting line all exist from
//  acceptance, because that is what makes identity continuous and what the
//  joining screen needs in order to have somebody to mark as joined — but it
//  does not put them to work.
//
//  There is exactly ONE joining mechanism in this product (the `candidate-joined`
//  route) and this is its workforce half. It lives here, as a function, for two
//  reasons: the transition is then testable without going through HTTP, and a
//  second caller inherits the SAME rule instead of growing a second one.
//
//  Both directions are CONDITIONAL on the status they expect to find, which is
//  what makes them idempotent and what stops them overruling a human decision:
//
//   • activating promotes ONLY a PENDING_JOINING row. Somebody an administrator
//     has since marked INACTIVE — they resigned before their start date, say —
//     stays INACTIVE. Recording their joining must not quietly bring a leaver
//     back onto the roster.
//   • standing down demotes ONLY an ACTIVE row, so clearing the joining of
//     somebody already INACTIVE changes nothing.
//
//  Each returns TRUE only when it actually moved the row, so the caller can
//  tell a real transition from a repeat and say something truthful on screen.
function wf_join_activate($inspectorId, $note = '') {
    return wf_status_move((int)$inspectorId, WF_ST_JOINING, WF_ST_ACTIVE,
        'Started work' . ($note !== '' ? ' — ' . $note : '') . '. Now available for scheduling and allocation.');
}
function wf_join_stand_down($inspectorId, $note = '') {
    return wf_status_move((int)$inspectorId, WF_ST_ACTIVE, WF_ST_JOINING,
        'Joining record removed' . ($note !== '' ? ' — ' . $note : '')
        . '. Still hired, but not available for scheduling or allocation until their joining is recorded.');
}

//  The single conditional write both directions share.
//
//  The UPDATE carries its own precondition, so two processes recording the same
//  joining at the same instant do not both "succeed": the second matches no row
//  and reports no transition. The check is not done in PHP first, because a PHP
//  check answers from a value read a moment ago and the database answers from
//  the row as it is now.
//
//  TRIM/UPPER are applied in SQL as well as in PHP so a value typed by hand into
//  a database tool ('pending_joining ') still matches. Both engines support them.
function wf_status_move($inspectorId, $from, $to, $subject) {
    $inspectorId = (int)$inspectorId;
    if ($inspectorId <= 0) return false;
    $st = db()->prepare("UPDATE inspectors SET status=? WHERE id=? AND UPPER(TRIM(COALESCE(status,'')))=?");
    $st->execute([$to, $inspectorId, $from]);
    if ($st->rowCount() < 1) return false;
    //  Audit INSIDE the caller's transaction so the record and its evidence
    //  stand or fall together — but never allowed to break the transition
    //  (invariant I41: a failed observation is not a failed business change).
    if (function_exists('act_log')) {
        try { act_log('INSPECTOR', $inspectorId, 'SYSTEM', $subject); } catch (Throwable $e) {}
    }
    return true;
}

//  WHO IS HIRED BUT HAS NOT STARTED, in the offices a board is showing.
//
//  D2 (Gate 6). The availability board excludes a joining-pending person, which
//  is correct — and says nothing, which is not. A coordinator who knows an
//  engineer was hired opens the board, cannot find them, and has no way to tell
//  apart "nobody was hired", "hired and not joined yet", "joined and on leave"
//  and "my filters are hiding them". A silent absence is the most likely reason
//  somebody concludes the product has lost their data.
//
//  This counts them so the board can SAY so. It deliberately mirrors
//  inspector_availability()'s own scope rules — same office set, same
//  non-subcontractor rule — because a count drawn from a different population
//  than the board would be worse than no count at all. It changes no
//  qualification: the board's roster query is untouched.
//  WHO HAS BEEN HIRED BUT HAS NOT STARTED YET?
//
//  Returns their team-member ids, keyed by id so a caller can test membership in
//  one step rather than scanning a list per person.
//
//  This exists because the shared team-member readers deliberately do NOT return
//  the status column, and a report that must leave out people who cannot yet work
//  needs to know who they are WITHOUT changing what those shared readers mean to
//  the dozen screens that use them. One small keyed read answers the question for
//  the whole page.
//
//  SUBCON is excluded for the same reason it is excluded everywhere else in this
//  file: a subcontractor is not a person on our joining pipeline.
function wf_joining_pending_ids() {
    $out = [];
    try {
        $rows = ops_all("SELECT id FROM inspectors
                          WHERE UPPER(TRIM(COALESCE(status,'')))='" . WF_ST_JOINING . "'
                            AND COALESCE(staff_kind,'ASSET')<>'SUBCON'") ?: [];
    } catch (Throwable $e) { return $out; }
    foreach ($rows as $r) $out[(int) $r['id']] = true;
    return $out;
}

//  WHO they are, not merely how many. The availability board said "3 people have
//  been hired but not yet joined — See who →", which makes a coordinator leave
//  the board to answer the one question the board exists to answer. The UAT step
//  states the expectation plainly: they are NAMED as awaited, and not offered as
//  bookable. Naming them costs one query and saves a round trip.
//
//  Deliberately SEPARATE from the bookable roster rather than merged into it:
//  the roster drives scheduling, and Gate 5's whole point is that a person who
//  has not started cannot be given work. Being kept off jobs is not the same as
//  being hidden — which is exactly why they belong on the screen, in their own
//  group, with no controls.
function wf_joining_pending_people($offices, $limit = 50) {
    $where = "UPPER(TRIM(COALESCE(i.status,'')))='" . WF_ST_JOINING . "' AND COALESCE(i.staff_kind,'ASSET')<>'SUBCON'";
    if (is_array($offices)) {
        if (!$offices) return [];
        $where .= ' AND (i.home_office_id IN (' . implode(',', array_map('intval', $offices)) . '))';
    }
    try {
        return ops_all("SELECT i.id, i.name, i.home_office_id, o.name AS office_name
                          FROM inspectors i LEFT JOIN offices o ON o.id = i.home_office_id
                         WHERE $where ORDER BY i.name LIMIT " . max(1, (int) $limit)) ?: [];
    } catch (Throwable $e) { return []; }
}

function wf_joining_pending_in_offices($offices) {
    $where = "UPPER(TRIM(COALESCE(status,'')))='" . WF_ST_JOINING . "' AND COALESCE(staff_kind,'ASSET')<>'SUBCON'";
    if (is_array($offices)) {
        if (!$offices) return 0;
        $in = implode(',', array_map('intval', $offices));
        $where .= " AND (home_office_id IN ($in))";
    }
    try { return (int) ops_val("SELECT COUNT(*) FROM inspectors WHERE $where"); }
    catch (Throwable $e) { return 0; }
}

// ----------------------------------------------------------------------------
//  EXISTING DATA — classify before changing anything
// ----------------------------------------------------------------------------
//  Installs that already ran the old code hold people who were made ACTIVE the
//  moment they accepted an offer. Some of those have since genuinely started
//  work; some never arrived. Guessing between them is not acceptable, so this
//  CLASSIFIES first and reports what it found, and it changes nothing at all
//  unless it is explicitly told to.
//
//  wf_joining_survey() is READ-ONLY. It is the thing to run first, and on a live
//  database it is the thing to run INSTEAD, until somebody has read the figures
//  and decided.
//
//  The six groups it returns:
//    recruited             people whose team record came from a recruitment hire
//    recruited_active      …of those, currently ACTIVE
//    reclassify            ACTIVE, from recruitment, NO joining date, and no
//                          evidence of ever having worked — safe to correct
//    ambiguous             ACTIVE, no joining date, but they HAVE worked (a job
//                          or an attendance record). The joining date is simply
//                          missing; the person plainly started. NEVER touched —
//                          demoting them would take a working colleague off the
//                          roster, which is a worse error than the one being
//                          fixed. Reported for a human to backfill the date.
//    direct_active         ACTIVE with no recruitment record at all — added
//                          through the Masters door. Legitimate, and out of
//                          scope by construction: this migration can only ever
//                          touch somebody who has a candidate record.
//    already_pending       already correct (a repeat run, or new data)
function wf_joining_survey() {
    $one = function ($sql) { try { return (int)ops_val($sql); } catch (Throwable $e) { return -1; } };
    $A = wf_active_sql('i');
    $noJoin = "(c.joined_at IS NULL OR c.joined_at='')";
    //  "Has this person ever actually worked?" — the evidence that settles an
    //  otherwise unclassifiable row. Tables are probed, not assumed: a workspace
    //  that never enabled attendance simply has no attendance evidence.
    $worked = [];
    foreach ([['jobs', 'inspector_id'], ['attendance', 'inspector_id']] as [$t, $col]) {
        try { ops_val("SELECT COUNT(*) FROM $t WHERE $col IS NOT NULL"); $worked[] = "EXISTS (SELECT 1 FROM $t w WHERE w.$col=i.id)"; }
        catch (Throwable $e) { /* table absent in this workspace — no evidence from it */ }
    }
    $W = $worked ? '(' . implode(' OR ', $worked) . ')' : '1=0';
    $J = "FROM inspectors i JOIN candidates c ON c.inspector_id=i.id";
    return [
        'recruited'        => $one("SELECT COUNT(DISTINCT i.id) $J"),
        'recruited_active' => $one("SELECT COUNT(DISTINCT i.id) $J WHERE $A"),
        'reclassify'       => $one("SELECT COUNT(DISTINCT i.id) $J WHERE $A AND $noJoin AND NOT $W"),
        'ambiguous'        => $one("SELECT COUNT(DISTINCT i.id) $J WHERE $A AND $noJoin AND $W"),
        'already_pending'  => $one("SELECT COUNT(DISTINCT i.id) $J WHERE UPPER(TRIM(COALESCE(i.status,'')))='" . WF_ST_JOINING . "'"),
        'direct_active'    => $one("SELECT COUNT(*) FROM inspectors i WHERE " . wf_active_sql('i')
                                   . " AND NOT EXISTS (SELECT 1 FROM candidates c WHERE c.inspector_id=i.id)"),
        'ids_reclassify'   => wf_joining_ids($A, $noJoin, $W, false),
        'ids_ambiguous'    => wf_joining_ids($A, $noJoin, $W, true),
    ];
}
function wf_joining_ids($A, $noJoin, $W, $worked) {
    try {
        $rows = ops_all("SELECT DISTINCT i.id, i.name, i.emp_code, c.id cand_id, c.cand_code, c.stage
                           FROM inspectors i JOIN candidates c ON c.inspector_id=i.id
                          WHERE $A AND $noJoin AND " . ($worked ? $W : "NOT $W") . " ORDER BY i.id");
        return $rows ?: [];
    } catch (Throwable $e) { return []; }
}

//  THE MIGRATION. Additive, forward-only, idempotent, non-destructive, audited —
//  and a DRY RUN unless $apply is passed true, because this touches real people's
//  records and the instruction for this gate is explicit that existing data is
//  not to be changed blindly. It is deliberately NOT wired into boot(): nothing
//  reclassifies anybody as a side effect of somebody opening a page.
//
//  It can only ever move ACTIVE → PENDING_JOINING, only for a person with a
//  recruitment record, no joining date and no history of having worked, and only
//  one row at a time under that row's own precondition. It never deletes, never
//  touches a leaver, and never touches somebody added through the Masters door.
function wf_joining_migrate($apply = false) {
    $s = wf_joining_survey();
    $out = ['applied' => 0, 'skipped_ambiguous' => count($s['ids_ambiguous']),
            'dry_run' => !$apply, 'survey' => $s];
    if (!$apply || !$s['ids_reclassify']) return $out;
    foreach ($s['ids_reclassify'] as $r) {
        $moved = wf_status_move((int)$r['id'], WF_ST_ACTIVE, WF_ST_JOINING,
            'Corrected to “Joining pending” — hired through recruitment (' . ($r['cand_code'] ?: ('candidate #' . (int)$r['cand_id']))
            . ') with no joining date recorded and no work history, so they were never operationally active.');
        if ($moved) $out['applied']++;
    }
    //  The run itself is recorded in the organisation's configuration ledger, so
    //  "who changed these people and when" is answerable later.
    if (function_exists('setting_set')) {
        try { setting_set('wf_joining_migrated_at', date('c') . ' (' . $out['applied'] . ' corrected, '
              . $out['skipped_ambiguous'] . ' left for review)'); } catch (Throwable $e) {}
    }
    return $out;
}

function avail_status_options() { return lk_options_or('avail_status', AVAIL_STATUS); }
function avail_label($code) { $o = avail_status_options(); return $o[$code] ?? ($code ?: '—'); }
// Tone for the pill / card colour.
function avail_tone($code) {
    switch ($code) {
        case 'AVAILABLE': return 'ok';
        case 'ON_JOB':    return 'info';
        case 'LEAVE':     return 'bad';
        case 'HALF_DAY':  return 'warn';
        case 'TRAINING': case 'WFH': case 'TRAVEL': case 'OFFICE': return 'warn';
    }
    return 'mut';
}

// Weekly working days for a person: 5 (Mon–Fri), 5.5 (alternate Saturdays off),
// or 6 (Mon–Sat). Returns working days in the given month after Sundays + holidays,
// then removes Saturdays (or half of them) to match the person's pattern.
function working_days_for($weekly, $year = null, $month = null) {
    $year = $year ?: (int)date('Y'); $month = $month ?: (int)date('n');
    $base = working_days_in_month($year, $month);   // days − Sundays − holidays (Mon–Sat)
    $weekly = (float)$weekly;
    if ($weekly >= 6 || $weekly <= 0) return $base;
    // count Saturdays in the month
    $days = (int)date('t', mktime(0, 0, 0, $month, 1, $year)); $sat = 0;
    for ($d = 1; $d <= $days; $d++) if ((int)date('w', mktime(0, 0, 0, $month, $d, $year)) === 6) $sat++;
    $remove = $weekly <= 5 ? $sat : (int)floor($sat / 2);   // 5 → all Sat off; 5.5 → alternate Sat off
    $wd = $base - $remove;
    return $wd > 0 ? $wd : $base;
}
// The standard working norm (weekly days + hours) for a designation at an office.
// Resolution is most-specific first: (designation, office) → (designation, any) →
// (office default, i.e. designation '') → (global '' + any) → hard default 6d/48h.
function work_norm($designation, $officeId = null) {
    $designation = (string)$designation; $officeId = $officeId ? (int)$officeId : null;
    $tries = [];
    if ($designation !== '' && $officeId) $tries[] = ['designation' => $designation, 'office_id' => $officeId];
    if ($designation !== '')              $tries[] = ['designation' => $designation, 'office_id' => null];
    if ($officeId)                        $tries[] = ['designation' => '',           'office_id' => $officeId];
    $tries[]                                        = ['designation' => '',           'office_id' => null];
    foreach ($tries as $t) {
        if ($t['office_id'] === null)
            $r = ops_one("SELECT weekly_days, weekly_hours FROM work_norms WHERE designation=? AND office_id IS NULL", [$t['designation']]);
        else
            $r = ops_one("SELECT weekly_days, weekly_hours FROM work_norms WHERE designation=? AND office_id=?", [$t['designation'], $t['office_id']]);
        if ($r) return ['weekly_days' => (float)$r['weekly_days'], 'weekly_hours' => (float)$r['weekly_hours']];
    }
    return ['weekly_days' => 6.0, 'weekly_hours' => 48.0];
}
// Effective weekly working days for an inspector: their own value if explicitly set
// (non-default), otherwise the designation×office norm.
function inspector_weekly_days($ins) {
    $w = (float)($ins['weekly_working_days'] ?? 0);
    if ($w > 0 && abs($w - 6) > 0.001) return $w;   // person explicitly chose 5 or 5.5
    $norm = work_norm($ins['designation'] ?? '', $ins['home_office_id'] ?? null);
    return $norm['weekly_days'] ?: ($w > 0 ? $w : 6);
}

// ---------------------------------------------------------------------------
//  How long a person's week actually is
//
//  A 5.5-day week is five full days plus one half day. The half day is a real
//  half day of its own length — four hours here — not half of a full one, which
//  would be 4.25. Guessing it wrong is a quarter of an hour a week per person
//  in every utilisation figure, so it is typed rather than derived.
// ---------------------------------------------------------------------------
function company_daily_hours()    { $v = (float)setting_get('daily_hours_cap', 8.5); return $v > 0 ? $v : 8.5; }
function company_half_day_hours() { $v = (float)setting_get('half_day_hours', 4);    return $v > 0 ? $v : 4; }
function person_daily_hours($u) {
    $v = (float)($u['daily_hours'] ?? 0);
    return $v > 0 ? $v : company_daily_hours();
}
function person_half_day_hours($u) {
    $v = (float)($u['half_day_hours'] ?? 0);
    return $v > 0 ? $v : company_half_day_hours();
}
function person_weekly_hours($u) {
    $days = (float)($u['weekly_working_days'] ?? 6);
    if ($days <= 0) $days = 6;
    $full = floor($days);                                  // 5.5 → five full days
    $hrs  = $full * person_daily_hours($u);
    if ($days - $full > 0.001) $hrs += person_half_day_hours($u);   // plus the half day
    return round($hrs, 2);
}
// "5 full days of 8.5 h plus a half day of 4 h — 46.5 h a week"
function person_week_text($u) {
    $days = (float)($u['weekly_working_days'] ?? 6);
    $full = floor($days);
    $t = $full . ' full day' . ($full == 1 ? '' : 's') . ' of ' . rtrim(rtrim(nf(person_daily_hours($u), 2), '0'), '.') . ' h';
    if ($days - $full > 0.001)
        $t .= ' plus a half day of ' . rtrim(rtrim(nf(person_half_day_hours($u), 2), '0'), '.') . ' h';
    return $t . ' — ' . rtrim(rtrim(nf(person_weekly_hours($u), 2), '0'), '.') . ' h a week';
}

// ---- Work-norms master editor -------------------------------------------
function ops_work_norms($method) {
    ops_require(is_master() || can('master.manage'), 'You cannot edit working norms.');
    $pdo = db();
    if ($method === 'POST') {
        $do = $_POST['_do'] ?? 'save';
        if ($do === 'del') {
            $pdo->prepare("DELETE FROM work_norms WHERE id=?")->execute([(int)($_POST['id'] ?? 0)]);
            flash('Working norm removed.');
            redirect('/work-norms');
        }
        $desig = trim($_POST['designation'] ?? '');
        $office = ($_POST['office_id'] ?? '') !== '' ? (int)$_POST['office_id'] : null;
        $wd = (float)($_POST['weekly_days'] ?? 6); if ($wd <= 0 || $wd > 7) $wd = 6;
        $wh = (float)($_POST['weekly_hours'] ?? 48); if ($wh <= 0 || $wh > 84) $wh = 48;
        // upsert on (designation, office)
        if ($office === null)
            $ex = ops_one("SELECT id FROM work_norms WHERE designation=? AND office_id IS NULL", [$desig]);
        else
            $ex = ops_one("SELECT id FROM work_norms WHERE designation=? AND office_id=?", [$desig, $office]);
        if ($ex) $pdo->prepare("UPDATE work_norms SET weekly_days=?, weekly_hours=?, updated_by=?, updated_at=? WHERE id=?")
            ->execute([$wd, $wh, user_name(current_user()), date('c'), $ex['id']]);
        else $pdo->prepare("INSERT INTO work_norms (designation,office_id,weekly_days,weekly_hours,updated_by,updated_at) VALUES (?,?,?,?,?,?)")
            ->execute([$desig, $office, $wd, $wh, user_name(current_user()), date('c')]);
        flash('Working norm saved.');
        redirect('/work-norms');
    }
    $rows = ops_all("SELECT w.*, o.name office_name FROM work_norms w LEFT JOIN offices o ON o.id=w.office_id ORDER BY w.designation, o.name");
    view('ops/work_norms', ['rows' => $rows,
        'offices' => ops_all("SELECT id, name FROM offices ORDER BY is_ahmedabad DESC, name"),
        'designations' => lk_options_or('designation', DESIGNATIONS)]);
    return true;
}

// -------------------------------------------------------------------------
//  ONE RESOURCE CLASSIFICATION (Stage 1 B4, owner 24 Nov 2026; Stage 0 S1-09/S4-01)
//
//  Built on the three existing fields — nothing new is stored:
//    staff_kind  ASSET (our person) · FREELANCER · SUBCON
//    roll_type   OWN · AGENCY (agency payroll — still a company-controlled person)
//    team_role   FIELD · COORD · OFFICE
//  A RESOURCE for availability, the board, suggestions and capacity is the field team
//  plus coordinators. In-house (own roll) and agency-payroll staff are company-
//  controlled. Freelancers and sub-contractors are EXTERNAL: shown in their own group
//  ("External — confirm with agency") and never counted as free capacity, because
//  the company does not control their diary. The allocate picker is unchanged —
//  everyone stays deputable there (owner rule).
// -------------------------------------------------------------------------
function res_class($p) {
    $kind = strtoupper((string) ($p['staff_kind'] ?? 'ASSET')) ?: 'ASSET';
    $roll = strtoupper((string) ($p['roll_type'] ?? 'OWN')) ?: 'OWN';
    $role = strtoupper((string) ($p['team_role'] ?? 'FIELD')) ?: 'FIELD';
    if (in_array($kind, ['FREELANCER', 'SUBCON'], true)) $grp = ['EXTERNAL', $kind === 'SUBCON' ? 'Sub-contractor' : 'Freelancer (external)'];
    elseif ($roll === 'AGENCY') $grp = ['AGENCY_PAYROLL', 'Agency payroll'];
    else $grp = ['INHOUSE', 'In-house'];
    return ['group' => $grp[0], 'label' => $grp[1], 'company' => $grp[0] !== 'EXTERNAL',
            'resource' => $role === 'FIELD' || (in_array($role, ['COORD', 'OFFICE'], true) && res_show_office_staff())];
}
// SQL twins (alias '' or 'i.'): company-controlled, and field team + coordinators.
function res_company_sql($a = '')  { return "COALESCE({$a}staff_kind,'ASSET') NOT IN ('FREELANCER','SUBCON')"; }
//  RC-03 / RC-06 (owner, 5 Dec 2026 — B2 "Yes"): Availability, Capacity, Weekly bookings and
//  the Board show FIELD people only; the tick "Also show office staff who can be deputed"
//  adds the coordinators and back-office people who can be sent. "Never sent to site" never.
function res_resource_sql($a = '') {
    $k = res_show_office_staff() ? "'FIELD','COORD','OFFICE'" : "'FIELD'";
    return "COALESCE(NULLIF({$a}team_role,''),'FIELD') IN ($k)";
}
//  The tick, remembered for the person while they are signed in (?staff=all / ?staff=field).
function res_show_office_staff() {
    if (isset($_GET['staff'])) $_SESSION['res_staff'] = $_GET['staff'] === 'all' ? 'all' : 'field';
    return ($_SESSION['res_staff'] ?? 'field') === 'all';
}
//  B3: a manager who holds "See and depute other offices' engineers" starts on their OWN
//  office; another office is a choice in the Office filter (blank = all offices). Called at
//  the top of the four resource screens, which all read ?office=.
function res_office_default() {
    if (isset($_GET['office'])) return;
    if (!function_exists('availability_scope_offices') || availability_scope_offices() !== 'ALL') return;
    $home = (int) (function_exists('current_user') ? (current_user()['home_office_id'] ?? 0) : 0);
    if ($home) $_GET['office'] = (string) $home;
}
// A job that really occupies its person: not cancelled, hold not released, not declined
// (Stage 0 S1-10 — a declined / released engineer still showed ON JOB).
function res_job_holds_sql($j = '') {
    return "COALESCE({$j}stage,'')<>'CANCELLED' AND COALESCE({$j}assign_state,'')<>'RELEASED' AND COALESCE({$j}accept_state,'')<>'DECLINED'";
}
// External people for the availability page's own group (never counted as free).
function availability_external($offices) {
    $where = "status='ACTIVE' AND COALESCE(staff_kind,'ASSET') IN ('FREELANCER','SUBCON')";
    if (is_array($offices)) {
        if (!$offices) return [];
        $where .= " AND (home_office_id IN (" . implode(',', array_map('intval', $offices)) . ") OR COALESCE(home_office_id,0)=0)";
    }
    try { return ops_all("SELECT id, name, emp_code, staff_kind, roll_type, agency_name FROM inspectors WHERE $where ORDER BY name") ?: []; }
    catch (Throwable $e) { return []; }
}

// -------------------------------------------------------------------------
//  Availability board
// -------------------------------------------------------------------------
// Inspector ids that are occupied by an active (open) job on $day.
function inspectors_on_job($day) {
    $rows = ops_all("SELECT DISTINCT inspector_id FROM jobs
        WHERE inspector_id IS NOT NULL AND closed_flag=0 AND " . res_job_holds_sql() . " AND (
            scheduled_date = ?
            OR (inspection_start_date <> '' AND inspection_start_date <= ? AND (inspection_end_date='' OR inspection_end_date >= ?))
            OR (scheduled_date <> '' AND scheduled_date <= ? AND inspection_end_date <> '' AND inspection_end_date >= ?)
        )", [$day, $day, $day, $day, $day]);
    $ids = [];
    foreach ($rows as $r) $ids[(int)$r['inspector_id']] = true;
    return $ids;
}
// Manual per-day status overrides for a set of inspectors on $day.
function inspector_day_overrides($day) {
    $out = [];
    foreach (ops_all("SELECT inspector_id, status, note FROM inspector_day_status WHERE day=?", [$day]) as $r)
        $out[(int)$r['inspector_id']] = ['status' => $r['status'], 'note' => $r['note']];
    return $out;
}
// Build the availability list for the given offices (int[] | 'ALL') on $day.
// Each row: inspector + effective status (manual override wins, else ON_JOB if on a
// job today, else AVAILABLE) + note + today's job code(s).
function inspector_availability($offices, $day = null) {
    $day = $day ?: date('Y-m-d');
    //  Stage 1 B4 — resources only (field team + coordinators), company-controlled only.
    $where = "status='ACTIVE' AND " . res_company_sql() . " AND " . res_resource_sql();
    $args = [];
    if (is_array($offices)) {
        if (!$offices) return [];
        $in = implode(',', array_map('intval', $offices));
        $where .= " AND (home_office_id IN ($in))";
    }
    if (function_exists('ensure_column')) ensure_column('inspectors', 'trade_id', 'INT NULL');
    $ins = ops_all("SELECT id, name, emp_code, home_office_id, sbu, weekly_working_days, mobile, email, trade_id
        FROM inspectors WHERE $where ORDER BY name", $args);
    if (!$ins) return [];
    $onJob = inspectors_on_job($day);
    $ov = inspector_day_overrides($day);
    // today's job code(s) per inspector (for the "on job" detail)
    $jobs = [];
    foreach (ops_all("SELECT inspector_id, job_code, scheduled_date FROM jobs
        WHERE inspector_id IS NOT NULL AND closed_flag=0 AND " . res_job_holds_sql() . " AND (
            scheduled_date=? OR (inspection_start_date<>'' AND inspection_start_date<=? AND (inspection_end_date='' OR inspection_end_date>=?))
        )", [$day, $day, $day]) as $j) $jobs[(int)$j['inspector_id']][] = $j['job_code'];
    $out = [];
    foreach ($ins as $i) {
        $id = (int)$i['id'];
        $manual = $ov[$id]['status'] ?? '';
        $eff = $manual ?: (isset($onJob[$id]) ? 'ON_JOB' : 'AVAILABLE');
        $out[] = $i + [
            'eff_status' => $eff,
            'manual'     => $manual,
            'note'       => $ov[$id]['note'] ?? '',
            'job_codes'  => $jobs[$id] ?? [],
        ];
    }
    return $out;
}
// Summary counts for the dashboard chip.
// ---------------------------------------------------------------------------
//  Looking ahead, not just at today
//
//  A call arrives now and asks for three days next week. The board has to answer
//  two questions the day view cannot: who is free on that date, and for how long
//  are they free from there. These read the same two sources as the day view —
//  allocated deputations, and the coordinator's manual day statuses — so a
//  person is never shown free on a day the board itself calls busy.
// ---------------------------------------------------------------------------

// Every day between two dates, capped so a careless range cannot run away.
function day_span($from, $to, $cap = 120) {
    $a = strtotime((string)$from); $b = strtotime((string)$to);
    if (!$a || !$b || $b < $a) return [];
    $out = []; $t = $a;
    while ($t <= $b && count($out) < $cap) { $out[] = date('Y-m-d', $t); $t = strtotime('+1 day', $t); }
    return $out;
}

// status per inspector per day across a span: [inspectorId][day] => STATUS.
// One query per source for the whole span rather than one per day.
function availability_matrix($offices, $from, $to) {
    $days = day_span($from, $to);
    if (!$days) return [[], [], [], []];
    $people = inspector_availability($offices, $from);       // roster + today's detail
    if (!$people) return [[], $days, [], []];
    $ids = array_map(fn($p) => (int)$p['id'], $people);
    $inIds = implode(',', $ids);
    $first = $days[0]; $last = end($days);

    // Manual statuses the coordinator has set anywhere in the span.
    $manual = [];
    foreach (ops_all("SELECT inspector_id, day, status FROM inspector_day_status
                      WHERE day>=? AND day<=? AND inspector_id IN ($inIds)", [$first, $last]) as $r)
        $manual[(int)$r['inspector_id']][$r['day']] = $r['status'];

    // Days taken by an open deputation — a single scheduled day, a start/end
    // period, or any of the visit dates now held on the deputation.
    $busy = []; $busyId = [];   // busyId: inspector_id => day => job id, for a direct link to the job
    foreach (ops_all("SELECT id, inspector_id, job_code, scheduled_date, inspection_start_date, inspection_end_date, inspection_dates
                      FROM jobs WHERE inspector_id IS NOT NULL AND closed_flag=0 AND " . res_job_holds_sql() . " AND inspector_id IN ($inIds)") as $j) {
        $iid = (int)$j['inspector_id'];
        $mark = function ($d) use (&$busy, &$busyId, $iid, $j, $first, $last) {
            if ($d === '' || $d < $first || $d > $last) return;
            $busy[$iid][$d] = $j['job_code'];
            $busyId[$iid][$d] = (int)$j['id'];
        };
        //  Owner, 4 Dec 2026 (deputation changes): the stored working days are the truth —
        //  an extension adds days, an early end or a suspension drops them — and a day
        //  handed to another engineer ("Change engineer") is not this person's. The
        //  start..end span is read only for an older deputation that has no day list.
        $handed = function_exists('sched_days_handed_over') ? sched_days_handed_over((int)$j['id'], $iid) : [];
        $list = call_dates_parse($j['inspection_dates'] ?? '');
        if (!$list) {
            $mark((string)$j['scheduled_date']);
            $s = (string)$j['inspection_start_date']; $e = (string)$j['inspection_end_date'];
            if ($s !== '') foreach (day_span(max($s, $first), min($e !== '' ? $e : $s, $last)) as $d) $mark($d);
        }
        foreach ($list as $d) if (!isset($handed[$d])) $mark($d);
    }
    //  Days another engineer covers on someone else's deputation (a visit names him).
    try {
        foreach (ops_all("SELECT v.visit_date, v.inspector_id, j.id, j.job_code FROM job_visits v JOIN jobs j ON j.id=v.job_id
                          WHERE v.inspector_id IN ($inIds) AND COALESCE(j.inspector_id,0)<>v.inspector_id AND j.closed_flag=0 AND " . res_job_holds_sql('j.') . "
                            AND substr(v.visit_date,1,10)>=? AND substr(v.visit_date,1,10)<=?", [$first, $last]) as $v) {
            $d = substr((string)$v['visit_date'], 0, 10); $iid = (int)$v['inspector_id'];
            $busy[$iid][$d] = $v['job_code']; $busyId[$iid][$d] = (int)$v['id'];
        }
    } catch (Throwable $e) {}

    $matrix = [];
    foreach ($people as $p) {
        $id = (int)$p['id'];
        foreach ($days as $d) {
            $matrix[$id][$d] = $manual[$id][$d] ?? (isset($busy[$id][$d]) ? 'ON_JOB' : 'AVAILABLE');
        }
    }
    return [$matrix, $days, $people, $busy, $busyId];
}

// From $start, how many consecutive days is this person free, and what stops
// them? Answers "he is free from the 3rd for four days, then he is on JOB-0142".
function free_window($matrix, $inspectorId, $start, $days) {
    $id = (int)$inspectorId;
    $i = array_search($start, $days, true);
    if ($i === false) return ['free' => false, 'run' => 0, 'until' => '', 'next_busy' => '', 'next_reason' => ''];
    if (($matrix[$id][$start] ?? 'AVAILABLE') !== 'AVAILABLE')
        return ['free' => false, 'run' => 0, 'until' => '', 'next_busy' => $start, 'next_reason' => $matrix[$id][$start] ?? ''];
    $run = 0; $until = $start; $nextBusy = ''; $reason = '';
    for ($k = $i; $k < count($days); $k++) {
        $d = $days[$k];
        if (($matrix[$id][$d] ?? 'AVAILABLE') === 'AVAILABLE') { $run++; $until = $d; }
        else { $nextBusy = $d; $reason = $matrix[$id][$d]; break; }
    }
    return ['free' => true, 'run' => $run, 'until' => $until, 'next_busy' => $nextBusy, 'next_reason' => $reason];
}

// Who is free for EVERY day of a span — the question a coordinator asks when a
// call needs three days from the 10th.
function free_for_span($matrix, $people, array $span) {
    $out = [];
    foreach ($people as $p) {
        $id = (int)$p['id']; $ok = true;
        foreach ($span as $d) if (($matrix[$id][$d] ?? 'AVAILABLE') !== 'AVAILABLE') { $ok = false; break; }
        if ($ok) $out[] = $p;
    }
    return $out;
}

function inspector_availability_summary($offices, $day = null) {
    $rows = inspector_availability($offices, $day);
    $c = ['total' => count($rows), 'AVAILABLE' => 0, 'ON_JOB' => 0, 'LEAVE' => 0, 'OTHER' => 0];
    foreach ($rows as $r) {
        $s = $r['eff_status'];
        if (isset($c[$s])) $c[$s]++;
        elseif ($s === 'AVAILABLE' || $s === 'ON_JOB' || $s === 'LEAVE') $c[$s]++;
        else $c['OTHER']++;
    }
    return $c;
}
// Can the current user manage the availability board? (coordinator / manager level)
function can_manage_availability() {
    return is_master() || can('workforce.availability') || is_coordinator_level() || is_admin_level() || can('ops.job.allocate');
}
// Offices in the viewer's scope (int[] | 'ALL').
function availability_scope_offices() {
    //  Owner, 2 Dec 2026: with the admin-given right "See and depute other offices' engineers"
    //  a manager sees every office on this board — who is free, with what discipline.
    if (function_exists('can_see_other_office_engineers') && can_see_other_office_engineers()) return 'ALL';
    $s = scope_offices();
    return $s;
}
// Who may CHANGE an engineer's day status here: only for their own office(s) — seeing another
// office's people on the board (the right above) never lets you mark them.
function availability_can_set($inspId) {
    if (function_exists('is_master') && is_master()) return true;
    $s = function_exists('scope_offices') ? scope_offices() : 'ALL';
    if ($s === 'ALL') return true;
    $h = (int)ops_val("SELECT COALESCE(home_office_id,0) FROM inspectors WHERE id=?", [(int)$inspId]);
    return $h === 0 || in_array($h, array_map('intval', (array)$s), true);
}

//  Mark one engineer's day kind for every day From … To … (owner, 6 Dec 2026: "mark On leave for
//  a From … To … range in one go, in advance"; the same for the other day kinds). AVAILABLE and
//  ON_JOB clear the mark (the system derives those); any other kind stores one row a day.
//  A day already allocated is still marked; the clashes come back (leave_allocation_clashes()).
//  The 366-day ceiling is a typing-slip guard, not a rule about leave.
function availability_mark_days($inspectorId, $from, $to, $status, $note = '') {
    $id = (int)$inspectorId;
    $ok = fn($d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$d) && strtotime((string)$d) !== false;
    if (!$ok($from) || !$ok($to)) return ['error' => 'Type the From and To dates.'];
    if ($to < $from) return ['error' => 'The To date is before the From date.'];
    $n = (int)round((strtotime($to) - strtotime($from)) / 86400) + 1;
    if ($n > 366) return ['error' => 'That is ' . $n . ' days — a range can be at most a year. Check the dates.'];
    if (!isset(avail_status_options()[$status])) $status = 'AVAILABLE';
    $pdo = db(); $by = function_exists('user_name') ? user_name(current_user()) : '';
    for ($i = 0; $i < $n; $i++) {
        $d = date('Y-m-d', strtotime($from . ' +' . $i . ' day'));
        $pdo->prepare("DELETE FROM inspector_day_status WHERE inspector_id=? AND day=?")->execute([$id, $d]);
        if ($status !== 'AVAILABLE' && $status !== 'ON_JOB')
            $pdo->prepare("INSERT INTO inspector_day_status (inspector_id,day,status,note,set_by,created_at) VALUES (?,?,?,?,?,?)")
                ->execute([$id, $d, $status, (string)$note, $by, date('c')]);
    }
    $clashes = ($status === 'LEAVE' && function_exists('leave_allocation_clashes')) ? leave_allocation_clashes($id, $from, $to) : [];
    return ['days' => $n, 'from' => $from, 'to' => $to, 'clashes' => $clashes];
}

// -------------------------------------------------------------------------
//  Handler: set one inspector's status (AJAX / form post) + full board page
// -------------------------------------------------------------------------
function ops_inspector_availability($method) {
    ops_require(can_manage_availability(), 'You cannot manage ' . Tl('engineer') . ' availability.');
    $day = $_REQUEST['day'] ?? date('Y-m-d');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) $day = date('Y-m-d');
    if ($method === 'POST') {
        $id = (int)($_POST['inspector_id'] ?? 0);
        $status = $_POST['status'] ?? 'AVAILABLE';
        $note = trim($_POST['note'] ?? '');
        if (!isset(avail_status_options()[$status])) $status = 'AVAILABLE';
        $ajax = !empty($_POST['ajax']);
        //  Owner, 6 Dec 2026: a From … To … range in one go (in advance) — the range form sends
        //  from / to; the per-person select sends the board's day only.
        $from = trim((string)($_POST['from'] ?? '')) ?: $day;
        $to   = trim((string)($_POST['to'] ?? '')) ?: $from;
        $back = '/availability?day=' . urlencode($day) . (!empty($_POST['range']) ? '#av-row-' . (int)($_POST['inspector_id'] ?? 0) : '');   // owner, 7 Dec 2026: back to that person
        $fail = function ($msg) use ($ajax, $back) {
            if ($ajax) { header('Content-Type: application/json'); echo json_encode(['ok' => false, 'error' => $msg]); return true; }
            flash($msg, 'error'); redirect($back);
        };
        if ($id && !availability_can_set($id)) return $fail('Another office\'s ' . Tl('engineer') . ' — their own office sets their day.');
        if (!empty($_POST['range']) && !$id) return $fail('Pick the ' . Tl('engineer') . '.');
        $res = ['days' => 0, 'clashes' => []];
        if ($id) {
            $res = availability_mark_days($id, $from, $to, $status, $note);
            if (!empty($res['error'])) return $fail($res['error']);
        }
        $warn = '';
        if ($res['clashes']) $warn = 'Saved — but ' . implode('; ', array_map('leave_clash_text', $res['clashes']))
            . '. It stays in "Your pending tasks" for the coordinator of the executing office until the ' . Tl('engineer') . ' is changed or the leave is taken off.';
        if ($ajax) { header('Content-Type: application/json'); echo json_encode(['ok' => true, 'status' => $status, 'label' => avail_label($status), 'warn' => $warn]); return true; }
        $who = $id ? (string)(ops_val("SELECT name FROM inspectors WHERE id=?", [$id]) ?: '') : '';
        $span = $res['days'] > 1 ? fdate($res['from']) . ' to ' . fdate($res['to']) . ' (' . $res['days'] . ' days)' : fdate($res['from'] ?? $from);
        flash($id ? ($status === 'AVAILABLE' ? 'Marks cleared for ' : avail_label($status) . ' saved for ') . $who . ', ' . $span . '.' : 'Availability updated.');
        if ($warn !== '') flash($warn, 'warning');
        redirect($back);
    }
    res_office_default();   // B3 — own office first for a manager with the other-offices right
    $offices = availability_scope_offices();
    $rows = inspector_availability($offices, $day);

    // §d — narrow the board the way a coordinator looks at it.
    $fOffice = (int)($_GET['office'] ?? 0);
    $fSbu    = trim($_GET['sbu'] ?? '');
    $fStatus = trim($_GET['status'] ?? '');
    $fTrade  = (int)($_GET['trade'] ?? 0);   // §d — narrow to one discipline
    $fq      = trim($_GET['q'] ?? '');
    $filtered = array_values(array_filter($rows, function ($r) use ($fOffice, $fSbu, $fStatus, $fTrade, $fq) {
        if ($fOffice && (int)($r['home_office_id'] ?? 0) !== $fOffice) return false;
        if ($fSbu !== '' && strpos(',' . ($r['sbu'] ?? '') . ',', ',' . $fSbu . ',') === false) return false;
        if ($fStatus !== '' && ($r['eff_status'] ?? '') !== $fStatus) return false;
        if ($fTrade && (int)($r['trade_id'] ?? 0) !== $fTrade) return false;
        if ($fq !== '' && stripos(($r['name'] ?? '') . ' ' . ($r['emp_code'] ?? ''), $fq) === false) return false;
        return true;
    }));

    //  Owner, 3 Dec 2026 (answer 5) — narrow to one qualification: a skill, or a VALID
    //  certificate the person holds (lib/rescap.php). The choices are what people in view hold.
    $fQual = trim((string)($_GET['qual'] ?? ''));
    $quals = function_exists('rc_person_quals') ? rc_person_quals(array_map(fn($r) => (int)$r['id'], $rows)) : [];
    if ($fQual !== '' && function_exists('rc_filter_qual')) $filtered = rc_filter_qual($filtered, $fQual, $quals);

    // §b — "free to allocate" means free today AND tomorrow, so the coordinator
    // is not handed somebody who is gone in the morning.
    $tomorrow = date('Y-m-d', strtotime($day . ' +1 day'));
    [$m2, $d2] = availability_matrix($offices, $day, $tomorrow);
    $freeBoth = [];
    foreach ($filtered as $r) {
        $id = (int)$r['id'];
        if (($m2[$id][$day] ?? '') === 'AVAILABLE' && ($m2[$id][$tomorrow] ?? '') === 'AVAILABLE') $freeBoth[] = $r;
    }

    // §c — check a date, and for how long each person is free from it. Optionally
    // require a run of N days, which answers "who can take three days from the 10th".
    $chkFrom = trim($_GET['check_from'] ?? '');
    $chkDays = max(1, min(30, (int)($_GET['check_days'] ?? 1)));
    $check = null;
    if ($chkFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $chkFrom)) {
        //  The look-ahead is the company setting (owner, 3 Dec 2026 — lib/rescap.php), never
        //  shorter than the run asked for, so "free for all N days" is always really checked.
        $ahead = max($chkDays, function_exists('rc_lookahead_days') ? rc_lookahead_days() : 30);
        $horizon = date('Y-m-d', strtotime($chkFrom . ' +' . ($ahead - 1) . ' days'));
        [$mC, $dC, $peopleC] = availability_matrix($offices, $chkFrom, $horizon);
        $span = array_slice($dC, 0, $chkDays);
        $peopleC = array_values(array_filter($peopleC, function ($p) use ($fOffice, $fSbu, $fTrade, $fq) {
            if ($fOffice && (int)($p['home_office_id'] ?? 0) !== $fOffice) return false;
            if ($fSbu !== '' && strpos(',' . ($p['sbu'] ?? '') . ',', ',' . $fSbu . ',') === false) return false;
            if ($fTrade && (int)($p['trade_id'] ?? 0) !== $fTrade) return false;
            if ($fq !== '' && stripos(($p['name'] ?? '') . ' ' . ($p['emp_code'] ?? ''), $fq) === false) return false;
            return true;
        }));
        if ($fQual !== '' && function_exists('rc_filter_qual')) $peopleC = rc_filter_qual($peopleC, $fQual, $quals);
        $coverIds = [];
        foreach (free_for_span($mC, $peopleC, $span) as $c) $coverIds[(int)$c['id']] = true;
        $rowsC = [];
        foreach ($peopleC as $p) {
            $w = free_window($mC, (int)$p['id'], $chkFrom, $dC);
            $rowsC[] = $p + ['win' => $w, 'covers' => isset($coverIds[(int)$p['id']])];
        }
        // longest free run first — the most useful person at the top
        usort($rowsC, fn($a, $b) => ($b['win']['run'] ?? 0) <=> ($a['win']['run'] ?? 0));
        $check = ['from' => $chkFrom, 'days' => $chkDays, 'span' => $span, 'rows' => $rowsC,
                  'fit' => count(array_filter($rowsC, fn($r) => ($r['win']['run'] ?? 0) >= $chkDays))];
    }

    // §d — a month grid, so a whole month's cover can be seen at once.
    $month = trim($_GET['month'] ?? '');
    $grid = null;
    if ($month !== '' && preg_match('/^\d{4}-\d{2}$/', $month)) {
        $mFrom = $month . '-01';
        $mTo   = date('Y-m-t', strtotime($mFrom));
        [$mG, $dG, $peopleG] = availability_matrix($offices, $mFrom, $mTo);
        $peopleG = array_values(array_filter($peopleG, function ($p) use ($fOffice, $fSbu, $fTrade, $fq) {
            if ($fOffice && (int)($p['home_office_id'] ?? 0) !== $fOffice) return false;
            if ($fSbu !== '' && strpos(',' . ($p['sbu'] ?? '') . ',', ',' . $fSbu . ',') === false) return false;
            if ($fTrade && (int)($p['trade_id'] ?? 0) !== $fTrade) return false;
            if ($fq !== '' && stripos(($p['name'] ?? '') . ' ' . ($p['emp_code'] ?? ''), $fq) === false) return false;
            return true;
        }));
        if ($fQual !== '' && function_exists('rc_filter_qual')) $peopleG = rc_filter_qual($peopleG, $fQual, $quals);
        $grid = ['month' => $month, 'days' => $dG, 'people' => $peopleG, 'matrix' => $mG];
    }

    //  D2 — how many people in this scope are hired but have not started. The
    //  board explains their absence instead of leaving it silent.
    $joiningPending = function_exists('wf_joining_pending_in_offices') ? wf_joining_pending_in_offices($offices) : 0;
    $joiningPendingPeople = function_exists('wf_joining_pending_people') ? wf_joining_pending_people($offices) : [];

    //  Owner, 3 Dec 2026 — the person cards: how long each stays free from this day
    //  (free_window over the board's look-ahead) and, answer 6, the calls waiting for an
    //  engineer that this person could be put on (only for someone who may allocate).
    $windows = function_exists('rc_person_windows') ? rc_person_windows($filtered, $offices, $day) : [];
    $allocFor = (int)($_GET['alloc'] ?? 0);
    $allocPerson = null;
    if ($allocFor) foreach ($rows as $r) if ((int)$r['id'] === $allocFor) { $allocPerson = $r; break; }
    $canAlloc = function_exists('job_allocate_role_can') && job_allocate_role_can();
    $allocCalls = ($allocPerson && $canAlloc && function_exists('rc_alloc_calls')) ? rc_alloc_calls(function_exists('tosrm_office_scope') ? tosrm_office_scope() : $offices) : [];

    view('ops/availability', [
        'rows' => $filtered, 'allRows' => $rows, 'day' => $day, 'offices' => $offices,
        'joiningPending' => $joiningPending,
        'joiningPendingPeople' => $joiningPendingPeople,
        'freeBoth' => $freeBoth, 'tomorrow' => $tomorrow,
        'check' => $check, 'grid' => $grid, 'month' => $month,
        'officeList' => offices_list(), 'sbuOpts' => lk_options_or('sbu', OPS_SBUS),
        'tradeOpts' => function_exists('trade_options') ? trade_options() : [],
        'fOffice' => $fOffice, 'fSbu' => $fSbu, 'fStatus' => $fStatus, 'fTrade' => $fTrade, 'fq' => $fq,
        'chkFrom' => $chkFrom, 'chkDays' => $chkDays,
        'external' => function_exists('availability_external') ? availability_external($offices) : [],   // Stage 1 B4
        //  Owner, 3 Dec 2026 — the new cards, the Qualification filter and Allocate (lib/rescap.php).
        'fQual' => $fQual, 'quals' => $quals,
        'qualOpts' => function_exists('rc_qual_options') ? rc_qual_options($quals) : ['skills' => [], 'certs' => []],
        'windows' => $windows, 'canAlloc' => $canAlloc, 'allocPerson' => $allocPerson, 'allocCalls' => $allocCalls,
        'scopeOffices' => function_exists('rc_office_options') ? rc_office_options($offices) : offices_list(),
        'markFor' => (int)($_GET['mark'] ?? 0),   // owner, 6 Dec 2026 — "Several days" on a card opens the range form for that person
    ]);
    return true;
}

// -------------------------------------------------------------------------
//  8.5-hour daily cap — sum a person's logged working hours on a date.
//  Hours live on voucher_entries.hours. Returns the total EXCLUDING $exceptId.
// -------------------------------------------------------------------------
function inspector_hours_on($inspectorId, $day, $exceptEntryId = 0) {
    if (!$inspectorId || !$day) return 0.0;
    // voucher_entries has no inspector_id; it hangs off vouchers → inspector.
    $sql = "SELECT COALESCE(SUM(e.hours),0) FROM voucher_entries e
            JOIN vouchers v ON v.id=e.voucher_id
            WHERE v.inspector_id=? AND e.entry_date=?";
    $args = [$inspectorId, $day];
    if ($exceptEntryId) { $sql .= " AND e.id<>?"; $args[] = $exceptEntryId; }
    return (float)ops_val($sql, $args);
}
// True if adding $addHours to $day would exceed the cap; returns [ok, existing, cap].
function hours_within_cap($inspectorId, $day, $addHours, $exceptEntryId = 0) {
    $existing = inspector_hours_on($inspectorId, $day, $exceptEntryId);
    $total = $existing + (float)$addHours; $cap = hours_cap();
    return [$total <= $cap + 0.001, $existing, $cap, $total];
}

// -------------------------------------------------------------------------
//  Automated MIS digest — a periodic ops + sales summary e-mailed to leadership.
//  Called from cron.php (weekly on Mondays, monthly on the 1st).
// -------------------------------------------------------------------------
function leadership_emails() {
    $rows = ops_all("SELECT email FROM users WHERE role IN ('BUSINESS_DIRECTOR','SBU_HEAD','BRANCH_MANAGER','MASTER_ADMIN','ADMIN') AND email<>'' AND is_active=1");
    return implode(',', array_filter(array_column($rows, 'email')));
}
function ops_run_mis_digest($period = 'weekly') {
    $to = leadership_emails();
    if (!$to) return 0;
    $today = date('Y-m-d');
    $since = $period === 'monthly' ? date('Y-m-d', strtotime('-1 month')) : date('Y-m-d', strtotime('-7 days'));
    $v = fn($sql, $a = []) => (float)ops_val($sql, $a);
    //  Stage 1 B1/B2: the digest reads the same definitions as the Operations home
    //  (lib/opskpi.php): a cancelled job is not open; overdue = "Jobs overdue";
    //  reports = "Reports awaiting sign-off" (closed jobs, sign-off pending).
    $openJobs   = (int)$v("SELECT COUNT(*) FROM jobs j WHERE j.closed_flag=0 AND COALESCE(j.stage,'')<>'CANCELLED'");
    $overdue    = function_exists('opk_job_pred')
        ? (int)$v("SELECT COUNT(*) FROM jobs j WHERE " . opk_job_pred('jobs_overdue'))
        : (int)$v("SELECT COUNT(*) FROM jobs WHERE closed_flag=0 AND ((inspection_end_date<>'' AND inspection_end_date<?) OR (inspection_end_date='' AND scheduled_date<>'' AND scheduled_date<?))", [$today, $today]);
    $closed     = (int)$v("SELECT COUNT(*) FROM jobs WHERE closed_flag=1 AND closed_at>=?", [$since]);
    $repPending = function_exists('opk_job_pred')
        ? (int)$v("SELECT COUNT(*) FROM jobs j WHERE " . opk_job_pred('signoff'))
        : (int)$v("SELECT COUNT(*) FROM jobs WHERE report_approval='PENDING'");
    $newCalls   = (int)$v("SELECT COUNT(*) FROM calls WHERE call_received_date>=?", [$since]);
    // sales (guard if CRM not present)
    $hasQuotes  = (int)$v("SELECT COUNT(*) FROM quotations");
    $qOpen = $qWon = $qLost = 0; $wonVal = 0.0;
    if ($hasQuotes >= 0) {
        $qOpen = (int)$v("SELECT COUNT(*) FROM quotations WHERE is_current=1 AND status IN ('DRAFT','PENDING_APPROVAL','APPROVED','SENT')");
        $qWon  = (int)$v("SELECT COUNT(*) FROM quotations WHERE is_current=1 AND status='ACCEPTED' AND updated_at>=?", [$since]);
        $qLost = (int)$v("SELECT COUNT(*) FROM quotations WHERE is_current=1 AND status IN ('LOST','EXPIRED') AND updated_at>=?", [$since]);
        $wonVal= $v("SELECT COALESCE(SUM(total_amount),0) FROM quotations WHERE is_current=1 AND status='ACCEPTED' AND updated_at>=?", [$since]);
    }
    $unbilled    = $v("SELECT COALESCE(SUM(COALESCE(NULLIF(invoice_value,0), expected_credit)),0) FROM jobs WHERE closed_flag=1 AND invoice_raised=0");
    $label = $period === 'monthly' ? 'Monthly' : 'Weekly';
    $body = "$label management summary — " . app_name() . "\nPeriod: since $since\n\n"
        . "OPERATIONS\n"
        . "  Open jobs: $openJobs  (jobs overdue: $overdue)\n"
        . "  Jobs closed in period: $closed\n"
        . "  New calls in period: $newCalls\n"
        . "  Reports awaiting sign-off: $repPending\n\n"
        . "SALES / CRM\n"
        . "  Open quotations: $qOpen\n"
        . "  Won in period: $qWon  (₹" . nf($wonVal, 0) . ")\n"
        . "  Lost/expired in period: $qLost\n\n"
        . "MONEY\n"
        . "  Unbilled (closed, not invoiced): ₹" . nf($unbilled, 0) . "\n\n"
        . "Open the dashboard for details.\n\n" . app_name();
    ops_mail($to, "$label MIS summary — " . app_name() . " ($today)", $body, '', 'mis_digest');
    return 1;
}

// -------------------------------------------------------------------------
//  Reporting-manager chain + organisation hierarchy (N+1 automatic)
// -------------------------------------------------------------------------
function user_display_name($u) {
    $n = trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? ''));
    return $n !== '' ? $n : ($u['username'] ?? '—');
}
// The direct reporting manager of a user, as a normalised entry:
//   ['user_id'=>?, 'name'=>, 'position'=>, 'email'=>, 'role'=>]
// A linked system user wins; otherwise the manual name/position/email is used.
function user_manager_entry($u) {
    if (!empty($u['reports_to_id'])) {
        $m = ops_one("SELECT * FROM users WHERE id=?", [(int)$u['reports_to_id']]);
        if ($m) return [
            'user_id' => (int)$m['id'], 'name' => user_display_name($m),
            'position' => $m['position_title'] ?: (ORG_ROLES[$m['role']] ?? $m['role']),
            'email' => $m['email'] ?? '', 'role' => $m['role'] ?? '',
        ];
    }
    if (trim((string)($u['reports_to_name'] ?? '')) !== '' || trim((string)($u['reports_to_email'] ?? '')) !== '') {
        return ['user_id' => null, 'name' => $u['reports_to_name'] ?: '(manager)',
            'position' => $u['reports_to_position'] ?? '', 'email' => $u['reports_to_email'] ?? '', 'role' => ''];
    }
    return null;
}
// Ordered chain of managers above a user (direct manager first), cycle-guarded.
function reporting_chain($userId, $maxDepth = 12) {
    $chain = []; $seen = [(int)$userId => true];
    $u = ops_one("SELECT * FROM users WHERE id=?", [(int)$userId]);
    while ($u && $maxDepth-- > 0) {
        $m = user_manager_entry($u);
        if (!$m) break;
        $chain[] = $m;
        if (empty($m['user_id']) || isset($seen[(int)$m['user_id']])) break;   // manual manager ends the chain; cycle stops it
        $seen[(int)$m['user_id']] = true;
        $u = ops_one("SELECT * FROM users WHERE id=?", [(int)$m['user_id']]);
    }
    return $chain;
}
// The system-user id of the manager N levels above $userId (1 = direct), or null.
function reporting_manager_at($userId, $level = 1) {
    $chain = reporting_chain($userId);
    $idx = max(1, (int)$level) - 1;
    return isset($chain[$idx]) ? ($chain[$idx]['user_id'] ?? null) : null;
}
// Build the org tree (roots = users with no manager). Returns [rootNodes], each
// node = user row + 'children'=>[]. Users are matched by reports_to_id only
// (manual managers without a login are shown as a label on the child).
function org_hierarchy_tree() {
    $users = ops_all("SELECT id, first_name, last_name, username, role, position_title, home_office_id, email, reports_to_id, reports_to_name, reports_to_position, is_active FROM users WHERE is_active=1 ORDER BY role, first_name");
    $byId = []; $children = [];
    foreach ($users as $u) { $u['children'] = []; $byId[(int)$u['id']] = $u; }
    $roots = [];
    foreach ($byId as $id => $u) {
        $pid = (int)($u['reports_to_id'] ?? 0);
        if ($pid && isset($byId[$pid])) $children[$pid][] = $id;
        else $roots[] = $id;
    }
    $build = function($id) use (&$build, &$byId, &$children) {
        $node = $byId[$id];
        foreach ($children[$id] ?? [] as $cid) $node['children'][] = $build($cid);
        return $node;
    };
    // order roots: directors first
    $out = [];
    foreach ($roots as $id) $out[] = $build($id);
    return $out;
}

// -------------------------------------------------------------------------
//  Handler: organisation hierarchy (view / print the N+1 chart)
// -------------------------------------------------------------------------
// ---------------------------------------------------------------------------
//  Placing people in the chain
//
//  The chart can only be a tree if people actually have a reporting manager. On
//  a fresh install nobody does, so every person is a root and the chart is a
//  flat row of boxes. This proposes the obvious chain from the role ladder —
//  each role reports to the one above it, preferring somebody in the same
//  office — so the org can be arranged in one click and then corrected by hand.
// ---------------------------------------------------------------------------
function org_role_ladder() {
    return [
        'SBU_HEAD'             => ['BUSINESS_DIRECTOR'],
        'BRANCH_MANAGER'       => ['SBU_HEAD', 'BUSINESS_DIRECTOR'],
        'BRANCH_APP_MANAGER'   => ['BRANCH_MANAGER', 'SBU_HEAD'],
        'OPERATION_MANAGER'    => ['BRANCH_MANAGER', 'SBU_HEAD'],
        'ASST_MANAGER'         => ['OPERATION_MANAGER', 'BRANCH_MANAGER'],
        'COORDINATOR'          => ['ASST_MANAGER', 'OPERATION_MANAGER', 'BRANCH_MANAGER'],
        'INSPECTOR'            => ['COORDINATOR', 'OPERATION_MANAGER', 'BRANCH_MANAGER'],
        'BUSINESS_DEV_MANAGER' => ['BUSINESS_DIRECTOR'],
        'KEY_ACCOUNTS_MANAGER' => ['BUSINESS_DEV_MANAGER', 'BUSINESS_DIRECTOR'],
        'MARKETING_MANAGER'    => ['BUSINESS_DEV_MANAGER', 'BUSINESS_DIRECTOR'],
        'MARKETING_EXECUTIVE'  => ['MARKETING_MANAGER', 'BUSINESS_DEV_MANAGER'],
        'FINANCE'              => ['BUSINESS_DIRECTOR'],
    ];
}
// Work out who each unplaced person should report to. Returns the proposals;
// nothing is written unless $apply is true, so it can be previewed first.
function org_auto_arrange($apply = false, $onlyUnplaced = true) {
    $users = ops_all("SELECT id, first_name, last_name, username, role, home_office_id, reports_to_id FROM users WHERE is_active=1");
    $byRole = [];
    foreach ($users as $u) $byRole[$u['role']][] = $u;
    $ladder = org_role_ladder();
    $name = fn($u) => trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? '')) ?: $u['username'];
    $out = [];
    foreach ($users as $u) {
        if ($onlyUnplaced && (int)($u['reports_to_id'] ?? 0)) continue;
        $cands = $ladder[$u['role']] ?? [];
        $pick = null;
        foreach ($cands as $r) {
            $pool = $byRole[$r] ?? [];
            if (!$pool) continue;
            // same office first — a coordinator reports to their own branch manager
            foreach ($pool as $p) {
                if ((int)$p['id'] === (int)$u['id']) continue;
                if ((int)($p['home_office_id'] ?? 0) && (int)$p['home_office_id'] === (int)($u['home_office_id'] ?? 0)) { $pick = $p; break 2; }
            }
            foreach ($pool as $p) { if ((int)$p['id'] !== (int)$u['id']) { $pick = $p; break 2; } }
        }
        if (!$pick) continue;   // nobody above them exists — they stay a root
        $out[] = ['user_id' => (int)$u['id'], 'user' => $name($u), 'role' => $u['role'],
                  'manager_id' => (int)$pick['id'], 'manager' => $name($pick), 'manager_role' => $pick['role']];
    }
    if ($apply) {
        $st = db()->prepare("UPDATE users SET reports_to_id=?, reports_to_name=?, reports_to_position=? WHERE id=?");
        foreach ($out as $p)
            $st->execute([$p['manager_id'], $p['manager'], ORG_ROLES[$p['manager_role']] ?? $p['manager_role'], $p['user_id']]);
    }
    return $out;
}
// Count everyone underneath a node, so a card can say "4 direct · 17 total".
function org_count_below(&$node) {
    $total = 0;
    foreach ($node['children'] as &$c) { $total += 1 + org_count_below($c); }
    unset($c);
    $node['direct_n'] = count($node['children']);
    $node['total_n']  = $total;
    return $total;
}

// The organisation screen itself now lives in lib/orgadmin.php as
// ops_hierarchy_screen(): the chart, the office tree, the bulk people editor
// and the spreadsheet round-trip are tabs over one set of data, so what you
// look at is what you edit. The tree/ladder helpers above are shared by both.

// -------------------------------------------------------------------------
//  Inspection report approval — routes a closed job's report to the
//  inspector's reporting manager (falls back to any manager in scope).
// -------------------------------------------------------------------------
// The system-user id who should approve this job's report (inspector's manager).
function report_approver_user_id($job) {
    $insId = (int)($job['inspector_id'] ?? 0);
    if (!$insId) return null;
    $rt = ops_val("SELECT reports_to_id FROM inspectors WHERE id=?", [$insId]);
    return $rt ? (int)$rt : null;
}
// E-mail of an inspector's reporting manager (for overdue-report escalation).
function inspector_manager_email($inspectorId) {
    $rt = $inspectorId ? ops_val("SELECT reports_to_id FROM inspectors WHERE id=?", [(int)$inspectorId]) : null;
    if (!$rt) return '';
    return (string)ops_val("SELECT email FROM users WHERE id=? AND is_active=1", [(int)$rt]);
}
function report_approval_notify($jobId) {
    $job = ops_one("SELECT j.*, i.name inspector_name FROM jobs j LEFT JOIN inspectors i ON i.id=j.inspector_id WHERE j.id=?", [$jobId]);
    if (!$job) return;
    $uid = report_approver_user_id($job);
    $to = $uid ? ops_val("SELECT email FROM users WHERE id=?", [$uid]) : '';
    // manager_emails() already returns a comma-separated STRING, not a list.
    // imploding it crashed the whole job-closure flow the moment an inspector's
    // approver had no e-mail address on file.
    if (!$to) $to = (string)manager_emails();
    if (!$to) return;
    $subj = 'Report approval: ' . $job['job_code'];
    $body = "Inspector " . ($job['inspector_name'] ?: '—') . " has closed job " . $job['job_code']
        . " and uploaded the report (" . ($job['report_upload_date'] ?: '—') . ").\n\n"
        . "Please review and approve it in the system → Jobs → " . $job['job_code'] . ".\n\n" . app_name();
    ops_mail($to, $subj, $body, '', 'report_approval');
}
// Can the current user approve this job's report?
function can_approve_report($job) {
    if (is_master()) return true;
    if (($job['report_approval'] ?? '') !== 'PENDING') return false;
    $uid = report_approver_user_id($job);
    if ($uid && (int)$uid === (int)(current_user()['id'] ?? 0)) return true;
    if (can('workforce.report.approve')) return true;
    // otherwise a manager who can allocate/close jobs in scope may approve
    return can('ops.job.close') && (is_admin_level() || is_coordinator_level());
}
// Jobs whose report awaits the current user's approval (in scope).
function jobs_awaiting_report_approval($limit = 50) {
    [$where, $args] = scope_clause('j.executing_office_id', 'j.sbu');
    $me = (int)(current_user()['id'] ?? 0);
    $rows = ops_all("SELECT j.id, j.job_code, j.report_upload_date, j.sbu, j.inspector_id,
            i.name inspector_name, i.reports_to_id
        FROM jobs j LEFT JOIN inspectors i ON i.id=j.inspector_id
        WHERE j.report_approval='PENDING' AND $where ORDER BY j.report_upload_date DESC", $args);
    if (is_master()) return array_slice($rows, 0, $limit);
    // keep only those I can approve (my direct reports, or manager fallback)
    $out = [];
    $blanket = can('workforce.report.approve') || (can('ops.job.close') && (is_admin_level() || is_coordinator_level()));
    foreach ($rows as $r) {
        if ((int)($r['reports_to_id'] ?? 0) === $me) { $out[] = $r; continue; }
        if ($blanket) $out[] = $r;
    }
    return array_slice($out, 0, $limit);
}
function ops_report_approve($method) {
    if ($method !== 'POST') { redirect('/jobs'); }
    $job = ops_one("SELECT * FROM jobs WHERE id=?", [(int)($_POST['id'] ?? $_GET['id'] ?? 0)]);
    if (!$job) { http_response_code(404); view('notfound'); return true; }
    ops_require(can_approve_report($job), 'You are not the approver for this report.');
    if (function_exists('job_scope_require')) job_scope_require($job, 'sign off the report of');
    $decision = ($_POST['decision'] ?? '') === 'reject' ? 'REJECTED' : 'APPROVED';
    $note = trim($_POST['note'] ?? '');
    db()->prepare("UPDATE jobs SET report_approval=?, report_approved_by=?, report_approved_at=?, report_approval_note=? WHERE id=?")
        ->execute([$decision, user_name(current_user()), date('c'), $note, $job['id']]);
    flash('Report ' . ($decision === 'APPROVED' ? 'approved' : 'sent back') . ' for ' . $job['job_code'] . '.');
    redirect('/job?id=' . $job['id']);
    return true;
}

// ---------------------------------------------------------------------------
//  B4 — WHERE THIS TEAM MEMBER CAME FROM.
//
//  The chain candidate → hired → workforce is visible in ONE direction: the
//  candidate screen says "Hired — this candidate is now Team Member #12". From
//  the team member's own screen there was nothing at all, so a coordinator
//  looking at a person could not see which requirement they were recruited
//  against, or that they came through recruitment rather than being added by
//  hand.
//
//  Nothing new is stored. The link already exists as candidates.inspector_id;
//  this reads it the other way round. Returns null when the person was not
//  hired through recruitment, which is a real and common case (the Masters
//  door adds people directly) and is said rather than guessed at.
function workforce_origin($inspectorId) {
    $inspectorId = (int) $inspectorId;
    if ($inspectorId <= 0) return null;
    try {
        $c = ops_one("SELECT id, cand_code, first_name, last_name, stage, joined_at, requisition_id
                        FROM candidates WHERE inspector_id=? ORDER BY id LIMIT 1", [$inspectorId]);
    } catch (Throwable $e) { return null; }
    if (!$c) return null;
    $req = null;
    if (!empty($c['requisition_id'])) {
        try { $req = ops_one("SELECT id, req_code FROM requisitions WHERE id=?", [(int) $c['requisition_id']]); }
        catch (Throwable $e) { $req = null; }
    }
    return ['candidate' => $c, 'requisition' => $req ?: null];
}
