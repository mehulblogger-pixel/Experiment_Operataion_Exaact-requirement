<?php
// ============================================================================
//  Impartiality — the clause a Type A inspection body exists to satisfy
//
//  ISO/IEC 17020 §4.1. Everything else in the standard is about doing the work
//  properly; this is about being ENTITLED to do it at all. An inspection body
//  that cannot show it identified and dealt with threats to its independence
//  is not an inspection body, whatever the quality of its reports.
//
//  The 2026 edition made this heavier, not lighter. Threats now explicitly
//  include those arising from ORGANISATIONAL RELATIONSHIPS, from OUTSOURCING,
//  and from FINANCIAL PRESSURE — the last of which is the one bodies find
//  hardest to write down honestly, because it means "this client is 40% of the
//  branch's revenue and everybody knows it".
//
//  Three things this file makes true:
//
//   1. A DECLARATION EXISTS, PER PERSON, WITH A DATE. Not a policy on a wall —
//      a dated statement by a named individual that renews.
//   2. A DECLARED THREAT IS A RECORD, NOT A CONVERSATION. Who it involves,
//      which kind of threat it is, what was decided, by whom, and when it is
//      reviewed again.
//   3. AN UNRESOLVED THREAT STOPS THE ALLOCATION. A register nobody acts on is
//      worse than no register — it proves the body knew.
//
//  Deliberately NOT done: scoring impartiality out of ten, or any automatic
//  judgement about whether a relationship is acceptable. That is a decision for
//  a person who can be held to it, and the record's job is to show they took it.
// ============================================================================

// The kinds of threat §4.1 asks a body to consider. The last three are what
// 2026 added weight to.
const IMP_THREATS = [
    'SELF_INTEREST' => 'Self-interest — we gain from a particular outcome',
    'SELF_REVIEW'   => 'Self-review — we would be checking our own work or advice',
    'ADVOCACY'      => 'Advocacy — we have promoted the client or the item',
    'FAMILIARITY'   => 'Familiarity — a personal or long relationship with those involved',
    'INTIMIDATION'  => 'Intimidation — pressure, real or felt, to reach a conclusion',
    'ORGANISATIONAL'=> 'Organisational — ownership, control or shared management',
    'OUTSOURCING'   => 'Outsourcing — a subcontractor’s own interests',
    'FINANCIAL'     => 'Financial pressure — dependence on this client’s income',
];

const IMP_STATUS = [
    'OPEN'         => 'Open — not yet decided',
    'MITIGATED'    => 'Mitigated — safeguards in place',
    'ACCEPTED'     => 'Accepted — residual risk judged acceptable',
    'UNACCEPTABLE' => 'Unacceptable — we must not do this work',
];

// Statuses in which the body has NOT cleared the threat. Work is refused.
const IMP_BLOCKING = ['OPEN', 'UNACCEPTABLE'];

// 2026 replaced Type A / B / C with Type A / Type non-A.
const IB_TYPES = [
    'A'     => 'Type A — independent third party',
    'NON_A' => 'Type non-A — supplier, user or otherwise not fully independent',
];

function impartiality_migrate() {
    static $doneAt = -1; if ($doneAt === db_epoch()) return; $doneAt = db_epoch();
    $pdo = db(); $pk = pk_clause();
    // The periodic statement by a named person.
    $pdo->exec("CREATE TABLE IF NOT EXISTS impartiality_declarations (
        id $pk, person_kind VARCHAR(20) DEFAULT 'INSPECTOR', person_id INT,
        declared_on VARCHAR(20) DEFAULT '', valid_to VARCHAR(20) DEFAULT '',
        has_conflicts INT DEFAULT 0, statement VARCHAR(2000) DEFAULT '',
        signed_name VARCHAR(150) DEFAULT '', created_at VARCHAR(30) DEFAULT '')");
    // The register of threats and what was decided about each.
    $pdo->exec("CREATE TABLE IF NOT EXISTS impartiality_threats (
        id $pk, threat_kind VARCHAR(30) DEFAULT 'SELF_INTEREST',
        person_kind VARCHAR(20) DEFAULT 'INSPECTOR', person_id INT NULL,
        partner_id INT NULL, office_id INT NULL,
        description VARCHAR(2000) DEFAULT '', raised_by VARCHAR(150) DEFAULT '',
        raised_on VARCHAR(20) DEFAULT '',
        status VARCHAR(20) DEFAULT 'OPEN', safeguards VARCHAR(2000) DEFAULT '',
        decided_by VARCHAR(150) DEFAULT '', decided_on VARCHAR(20) DEFAULT '',
        review_on VARCHAR(20) DEFAULT '', created_at VARCHAR(30) DEFAULT '')");
    // The per-deputation declaration, kept on the job because that is the
    // record an assessor pulls when they pick one inspection at random.
    ensure_column('jobs', 'impartiality_ok', 'INT DEFAULT 0');
    ensure_column('jobs', 'impartiality_note', "VARCHAR(1000) DEFAULT ''");
    ensure_column('jobs', 'impartiality_by', "VARCHAR(150) DEFAULT ''");
    ensure_column('jobs', 'impartiality_at', "VARCHAR(30) DEFAULT ''");
    // V69 (owner, 10 Dec 2026) — a declaration the person made themselves (SELF) or one a manager
    // recorded for them (''), and the answers to each question.
    ensure_column('impartiality_declarations', 'source', "VARCHAR(20) DEFAULT ''");
    ensure_column('impartiality_declarations', 'answers', "TEXT NULL");
    // V69 — the engineer's own confirmation on each job, at punch-in / site check-in.
    ensure_column('jobs', 'impartiality_eng_ok', 'INT DEFAULT 0');
    ensure_column('jobs', 'impartiality_eng_by', "VARCHAR(150) DEFAULT ''");
    ensure_column('jobs', 'impartiality_eng_at', "VARCHAR(30) DEFAULT ''");
    ensure_column('jobs', 'impartiality_eng_conflict', "VARCHAR(1000) DEFAULT ''");
    ensure_column('jobs', 'impartiality_eng_ids', "VARCHAR(255) DEFAULT ''");   // ",3,7," — each engineer who confirmed
    ensure_column('jobs', 'impartiality_eng_conflict_id', 'INT NULL');            // who declared the conflict
}

function imp_missing_table(Throwable $e) {
    $m = $e->getMessage();
    return stripos($m, 'no such table') !== false || stripos($m, "doesn't exist") !== false;
}

// ---- Which kind of body is this? -------------------------------------------
function ib_type() {
    $t = (string)setting_get('inspection_body_type', 'A');
    return isset(IB_TYPES[$t]) ? $t : 'A';
}
function ib_type_label() { return IB_TYPES[ib_type()]; }

// ---- Declarations -----------------------------------------------------------
function imp_declarations($personId, $kind = 'INSPECTOR') {
    try {
        return ops_all("SELECT * FROM impartiality_declarations WHERE person_kind=? AND person_id=?
                        ORDER BY declared_on DESC, id DESC", [$kind, (int)$personId]);
    } catch (Throwable $e) { if (imp_missing_table($e)) return []; throw $e; }
}

// The one in force today, or null. A declaration with no end date is treated as
// running for a year — a statement made once and never renewed is not a
// current statement, and saying so out loud is cheaper than arguing with an
// assessor about it.
function imp_current_declaration($personId, $kind = 'INSPECTOR', $onDate = null) {
    $onDate = $onDate ?: date('Y-m-d');
    foreach (imp_declarations($personId, $kind) as $d) {
        if ($d['declared_on'] !== '' && $d['declared_on'] > $onDate) continue;
        $to = $d['valid_to'] !== '' ? $d['valid_to']
            : ($d['declared_on'] !== '' ? date('Y-m-d', strtotime($d['declared_on'] . ' +1 year')) : '');
        if ($to !== '' && $to < $onDate) continue;
        return $d;
    }
    return null;
}

function imp_declaration_due($personId, $kind = 'INSPECTOR') {
    return imp_current_declaration($personId, $kind) === null;
}

// ---- V69: the person's own yearly declaration (owner, 10 Dec 2026, Option A) ------------
//  Self-service like "My signature": anyone signed in whose sign-in is linked to an engineer
//  record declares for themselves. No new tick (docs/02: self-service). A "yes" names the
//  company and says why; it becomes an OPEN threat on the register, which stops that work
//  under the existing rule (imp_block) until Quality decides it.
const IMP_SELF_QUESTIONS = [
    'money'    => ['q' => 'Do you, or a close family member, hold shares, a loan or any other money interest in a client, vendor or manufacturer we inspect for or at?',
                   'kind' => 'SELF_INTEREST'],
    'past'     => ['q' => 'In the last 2 years, have you designed, made, supplied, installed or serviced the kind of items you inspect for one of them — or worked for one of them?',
                   'kind' => 'SELF_REVIEW'],
    'family'   => ['q' => 'Does a close relative or close friend work for one of them?',
                   'kind' => 'FAMILIARITY'],
    'pressure' => ['q' => 'Has anyone offered you a gift, payment or favour that our gift rule does not allow, or pressed you to change a finding?',
                   'kind' => 'INTIMIDATION'],
];
// The commitment every declaration ends with (question 5) — a tick, not a yes/no.
const IMP_SELF_PROMISE = 'I will keep what I learn about clients, vendors and their work confidential, refuse any gift our gift rule does not allow, report any pressure at once, and declare any new conflict before I start the work.';

// Is impartiality in use here at all? Only an accredited pack has the register.
function imp_self_on() { return !function_exists('accredited_pack_on') || accredited_pack_on(); }
// How many days before a declaration runs out the person is reminded (a setting; example 30).
function imp_remind_days() { $n = (int)setting_get('imp_declaration_remind_days', 30); return ($n >= 0 && $n <= 365) ? $n : 30; }
// Where the person stands: current declaration, days left, and whether to remind them.
function imp_self_state($inspectorId) {
    $d = $inspectorId ? imp_current_declaration((int)$inspectorId) : null;
    $to = $d ? ($d['valid_to'] !== '' ? $d['valid_to'] : date('Y-m-d', strtotime($d['declared_on'] . ' +1 year'))) : '';
    $left = $to !== '' ? (int)floor((strtotime($to . ' 12:00') - strtotime(date('Y-m-d') . ' 12:00')) / 86400) : null;
    return ['current' => $d, 'valid_to' => $to, 'days_left' => $left,
            'remind' => $inspectorId && imp_self_on() && ($d === null || ($left !== null && $left <= imp_remind_days()))];
}

// Save a person's own declaration. $post holds ans_<key> ('yes'/'no'), who_<key> (partner id or
// ''), other_<key> (a name not in our lists) and why_<key>, plus promise=1. Returns '' or the error.
function imp_self_save($inspectorId, array $post, $userName, &$raised = null) {
    $raised = 0;
    $inspectorId = (int)$inspectorId;
    if (!$inspectorId) return 'Your sign-in is not linked to an engineer record, so there is nothing to declare here.';
    $answers = []; $raise = []; $notes = [];
    foreach (IMP_SELF_QUESTIONS as $k => $qq) {
        $a = (string)($post['ans_' . $k] ?? '');
        if ($a !== 'yes' && $a !== 'no') return 'Answer every question with Yes or No.';
        $row = ['q' => $qq['q'], 'a' => $a];
        if ($a === 'yes') {
            $pid = (int)($post['who_' . $k] ?? 0);
            $other = trim((string)($post['other_' . $k] ?? ''));
            $why = trim((string)($post['why_' . $k] ?? ''));
            if ($pid && !ops_val("SELECT id FROM business_partners WHERE id=?", [$pid])) $pid = 0;
            if (!$pid && $other === '') return 'For each "Yes", choose the company (or type its name if it is not in the list).';
            if ($why === '') return 'For each "Yes", say in a few words what the interest or relationship is.';
            $row += ['partner_id' => $pid ?: null, 'other' => substr($other, 0, 150), 'why' => substr($why, 0, 600)];
            $name = $pid ? (string)ops_val("SELECT COALESCE(NULLIF(display_name,''), legal_name) FROM business_partners WHERE id=?", [$pid]) : $other;
            $notes[] = strtok(IMP_THREATS[$qq['kind']], '—') . '— ' . $name . ': ' . $why;
            if ($pid) $raise[] = [$qq['kind'], $pid, $name, $why];
        }
        $answers[$k] = $row;
    }
    if (empty($post['promise'])) return 'Tick the last box to confirm the promise.';
    $answers['promise'] = ['q' => IMP_SELF_PROMISE, 'a' => 'yes'];
    $on = date('Y-m-d');
    $has = $notes ? 1 : 0;
    $stmt = $has ? implode("\n", $notes) : 'I have no interest or relationship to declare with any client, vendor or manufacturer we inspect for or at.';
    db()->prepare("INSERT INTO impartiality_declarations (person_kind,person_id,declared_on,valid_to,has_conflicts,statement,signed_name,created_at,source,answers)
                   VALUES ('INSPECTOR',?,?,?,?,?,?,?,'SELF',?)")
        ->execute([$inspectorId, $on, date('Y-m-d', strtotime($on . ' +1 year')), $has, substr($stmt, 0, 2000),
                   substr((string)$userName, 0, 150), date('c'), json_encode($answers, JSON_UNESCAPED_UNICODE)]);
    $office = ops_val("SELECT home_office_id FROM inspectors WHERE id=?", [$inspectorId]);
    foreach ($raise as [$kind, $pid, $name, $why]) {
        // One open entry per person, company and kind: declaring again does not pile up copies.
        $dup = ops_val("SELECT id FROM impartiality_threats WHERE person_id=? AND partner_id=? AND threat_kind=? AND status='OPEN'",
                       [$inspectorId, $pid, $kind]);
        if ($dup) continue;
        db()->prepare("INSERT INTO impartiality_threats (threat_kind,person_kind,person_id,partner_id,office_id,description,raised_by,raised_on,status,created_at)
                       VALUES (?,'INSPECTOR',?,?,?,?,?,?,'OPEN',?)")
            ->execute([$kind, $inspectorId, $pid, $office ?: null,
                       substr('Self-declared: ' . $why, 0, 2000), substr((string)$userName, 0, 150), $on, date('c')]);
        $raised++;
    }
    if ($raise && !$raised) $raised = count($raise);   // already open from before — still stopped
    if (function_exists('idems_log')) try { idems_log('inspector', $inspectorId, 'IMPARTIALITY_DECLARED', ['conflicts' => $has, 'raised' => count($raise)]); } catch (Throwable $e) {}
    return '';
}

function ops_my_declaration($method) {
    ops_require((bool)current_user(), 'Please log in.');
    $u = current_user();
    $insId = (int)($u['inspector_id'] ?? 0);
    impartiality_migrate();
    if ($method === 'POST') {
        $err = imp_self_save($insId, $_POST, user_name($u), $raised);
        if ($err !== '') {
            flash($err, 'error');
            view('ops/my_declaration', ['insId' => $insId, 'state' => imp_self_state($insId), 'post' => $_POST,
                 'history' => $insId ? imp_declarations($insId) : [], 'partners' => imp_self_partners()]);
            return true;
        }
        $st = imp_self_state($insId);
        flash($raised
            ? 'Thank you. Your declaration is saved. What you declared is now with Quality; until they decide it, you will not be put on that company\'s work.'
            : (!empty($st['current']['has_conflicts'])
                ? 'Thank you. Your declaration is saved and Quality can see it. That company is not one of our clients or vendors, so no work is stopped.'
                : 'Thank you. Your declaration is saved and runs to ' . fdate($st['valid_to']) . '.'));
        redirect('/my-declaration');
    }
    view('ops/my_declaration', ['insId' => $insId, 'state' => imp_self_state($insId), 'post' => [],
         'history' => $insId ? imp_declarations($insId) : [], 'partners' => imp_self_partners()]);
    return true;
}
// Clients and vendors, by name only (basic identity every office may see).
function imp_self_partners() {
    try {
        return ops_all("SELECT id, legal_name, display_name, is_client, is_vendor FROM business_partners
                        WHERE (is_client=1 OR is_vendor=1) ORDER BY COALESCE(NULLIF(display_name,''), legal_name)");
    } catch (Throwable $e) { return []; }
}

// ---- V69: the engineer's own confirmation on each job, before punch-in -------------------
//  Owner, 10 Dec 2026: the yearly declaration cannot know tomorrow's client, vendor, site or end
//  user — so before the first punch-in on a job the engineer sees exactly who is involved and
//  confirms "no interest or relationship". "I have a conflict" stops the punch-in, raises an OPEN
//  threat for Quality and tells the coordinator to change the engineer. The coordinator's own
//  tick at allocation (jobs.impartiality_ok) stays as it is.

// The jobs one punch-in covers: this one, plus the other calls of a combined visit.
function imp_job_group($job) {
    $out = [(int)$job['id'] => $job];
    if (function_exists('visit_info')) {
        try { $v = visit_info($job); foreach (($v['live'] ?? []) as $s) if (empty($s['closed_flag'])) $out[(int)$s['id']] = $s; }
        catch (Throwable $e) {}
    }
    return $out;
}
// Who is involved: [['role'=>'Client','name'=>…,'partner_id'=>…|null], …] — no repeats.
function imp_job_parties($job) {
    $out = []; $seen = [];
    $add = function ($role, $name, $pid = null) use (&$out, &$seen) {
        $name = trim((string)$name); if ($name === '') return;
        $k = $pid ? 'p' . (int)$pid : 'n' . strtolower($name);
        if (isset($seen[$k])) return; $seen[$k] = true;
        $out[] = ['role' => $role, 'name' => $name, 'partner_id' => $pid ? (int)$pid : null];
    };
    $pn = fn($id) => $id ? (string)ops_val("SELECT COALESCE(NULLIF(display_name,''), legal_name) FROM business_partners WHERE id=?", [(int)$id]) : '';
    foreach (imp_job_group($job) as $j) {
        $c = !empty($j['call_id']) ? (ops_one("SELECT client_id, vendor_id, site_address_id FROM calls WHERE id=?", [(int)$j['call_id']]) ?: []) : [];
        if (!empty($c['client_id'])) $add(T('client'), $pn($c['client_id']), $c['client_id']);
        if (!empty($c['vendor_id'])) $add(T('vendor') . ' / manufacturer', $pn($c['vendor_id']), $c['vendor_id']);
        $site = trim((string)($j['site_label'] ?? '')) ?: trim((string)($j['dep_site'] ?? ''));
        if ($site === '' && !empty($c['site_address_id'])) {
            try { $sa = ops_one("SELECT label, line1, city FROM partner_addresses WHERE id=?", [(int)$c['site_address_id']]);
                  if ($sa) $site = trim(implode(', ', array_filter([$sa['label'] ?? '', $sa['line1'] ?? '', $sa['city'] ?? '']))); }
            catch (Throwable $e) {}
        }
        if ($site !== '') $add('Site', $site);
        // The end user is written on the report, when there is one.
        try {
            foreach (ops_all("SELECT data FROM report_docs WHERE job_id=? ORDER BY id DESC LIMIT 3", [(int)$j['id']]) as $r) {
                $dd = json_decode((string)($r['data'] ?? ''), true);
                $eu = is_array($dd) ? trim((string)($dd['end_user'] ?? '')) : '';
                if ($eu !== '' && strtoupper($eu) !== 'NA') { $add('End user', $eu); break; }
            }
        } catch (Throwable $e) {}
    }
    return $out;
}
// Has this engineer confirmed on this job? (Every job of a combined visit is confirmed together.)
function imp_eng_confirmed($job, $inspectorId) {
    return strpos((string)($job['impartiality_eng_ids'] ?? ''), ',' . (int)$inspectorId . ',') !== false;
}
// Is the confirmation asked before this punch? Only for an arrival, only where impartiality is in use.
function imp_eng_needed($job, $inspectorId, $kind = 'ENTRY') {
    return $kind === 'ENTRY' && (int)$inspectorId > 0 && imp_self_on() && !imp_eng_confirmed($job, $inspectorId);
}
// The kinds an engineer can pick for a conflict on a job (the same four as the yearly questions).
function imp_eng_conflict_kinds() {
    return ['SELF_INTEREST' => 'A money interest', 'SELF_REVIEW' => 'I worked for them or made / supplied the item',
            'FAMILIARITY' => 'A relative or close friend there', 'INTIMIDATION' => 'A gift offered or pressure on me'];
}
// Check (and record) the confirmation for a punch-in. '' = go ahead; otherwise the refusal.
// $post: imp_ok=1, or imp_conflict=1 with imp_with (partner id or 'other'), imp_kind and imp_reason.
function imp_eng_check($job, $inspectorId, array $post) {
    impartiality_migrate();
    $who = (string)ops_val("SELECT name FROM inspectors WHERE id=?", [(int)$inspectorId]) ?: user_name(current_user());
    if (!empty($post['imp_conflict'])) {
        $reason = trim((string)($post['imp_reason'] ?? ''));
        if ($reason === '') return 'Say in a few words what the conflict is, so your coordinator and Quality can act on it.';
        $parties = imp_job_parties($job);
        $with = (string)($post['imp_with'] ?? '');
        $pid = null; $pname = '';
        foreach ($parties as $p) if ($p['partner_id'] && (string)$p['partner_id'] === $with) { $pid = $p['partner_id']; $pname = $p['name']; }
        if (!$pid) foreach ($parties as $p) if ($p['partner_id'] && $p['role'] === T('client')) { $pid = $p['partner_id']; $pname = $p['name']; break; }
        $kinds = imp_eng_conflict_kinds();
        $kind = isset($kinds[$post['imp_kind'] ?? '']) ? (string)$post['imp_kind'] : 'SELF_INTEREST';
        $code = (string)($job['job_code'] ?? ('#' . (int)$job['id']));
        $desc = 'Declared by ' . $who . ' at punch-in on ' . $code . ($pname !== '' ? ' (' . $pname . ')' : '') . ': ' . $reason;
        $dup = ops_val("SELECT id FROM impartiality_threats WHERE person_id=? AND COALESCE(partner_id,0)=? AND status='OPEN' AND description LIKE ?",
                       [(int)$inspectorId, (int)$pid, '%' . $code . '%']);
        // A threat with no company would count against every client (imp_blocking_for) — far wider than
        // what was declared — so it is raised only when the job names the company.
        if (!$dup && $pid)
            db()->prepare("INSERT INTO impartiality_threats (threat_kind,person_kind,person_id,partner_id,office_id,description,raised_by,raised_on,status,created_at)
                           VALUES (?,'INSPECTOR',?,?,?,?,?,?,'OPEN',?)")
                ->execute([$kind, (int)$inspectorId, $pid, ($job['executing_office_id'] ?? null) ?: null, substr($desc, 0, 2000),
                           substr($who, 0, 150), date('Y-m-d'), date('c')]);
        foreach (imp_job_group($job) as $j)
            db()->prepare("UPDATE jobs SET impartiality_eng_conflict=?, impartiality_eng_conflict_id=?, impartiality_eng_by=?, impartiality_eng_at=? WHERE id=?")
                ->execute([substr($reason, 0, 1000), (int)$inspectorId, substr($who, 0, 150), date('c'), (int)$j['id']]);
        if (function_exists('idems_log')) try { idems_log('job', (int)$job['id'], 'IMPARTIALITY_CONFLICT', ['inspector' => $who]); } catch (Throwable $e) {}
        imp_eng_tell_coordinator($job, $who, $pname, $reason);
        return 'Thank you — you have declared a conflict, so do not start this ' . Tl('job') . '. Your coordinator has been told to change the '
             . Tl('engineer') . ($pid ? ', and Quality has it on the impartiality register.' : '.');
    }
    if (empty($post['imp_ok']))
        return 'Before you punch in, confirm you have no interest or relationship with the companies on this ' . Tl('job') . ' — or tell us if you do.';
    foreach (imp_job_group($job) as $j) {
        $ids = (string)ops_val("SELECT impartiality_eng_ids FROM jobs WHERE id=?", [(int)$j['id']]);
        if (strpos($ids, ',' . (int)$inspectorId . ',') !== false) continue;
        $ids = ($ids === '' ? ',' : $ids) . (int)$inspectorId . ',';
        db()->prepare("UPDATE jobs SET impartiality_eng_ok=1, impartiality_eng_ids=?, impartiality_eng_by=?, impartiality_eng_at=? WHERE id=?")
            ->execute([substr($ids, 0, 255), substr($who, 0, 150), date('c'), (int)$j['id']]);
    }
    if (function_exists('idems_log')) try { idems_log('job', (int)$job['id'], 'IMPARTIALITY_CONFIRMED', ['inspector' => $who]); } catch (Throwable $e) {}
    return '';
}
// The box shown before the first punch-in on a job (hidden until "Punch in" is pressed). One per
// job that needs it; impGate() in imp_eng_js() opens the right one. '' when none is needed.
function imp_eng_box($job, $inspectorId) {
    if (!imp_eng_needed($job, $inspectorId)) return '';
    $e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    $parties = imp_job_parties($job);
    $jid = (int)$job['id'];
    ob_start(); ?>
    <div class="impbox" data-job="<?= $jid ?>" hidden role="group" aria-labelledby="impT<?= $jid ?>">
      <div class="impbox-h" id="impT<?= $jid ?>">🛡️ Before you start <?= $e($job['job_code'] ?? '') ?> — who is involved</div>
      <?php if ($parties): ?><ul class="impbox-l">
        <?php foreach ($parties as $p): ?><li><span class="muted"><?= $e($p['role']) ?>:</span> <strong><?= $e($p['name']) ?></strong></li><?php endforeach; ?>
      </ul><?php else: ?><p class="muted" style="margin:4px 0">No company is named on this <?= $e(Tl('job')) ?> yet.</p><?php endif; ?>
      <label class="impbox-ok"><input type="checkbox" name="imp_ok" value="1">
        <span>I have no money interest, past work or employment, relative or close friend, gift or pressure linked to any of them.</span></label>
      <div class="impbox-b">
        <button class="btn" type="button" data-imp-go>✓ Confirm and punch in</button>
        <button class="btn secondary" type="button" data-imp-conf>I have a conflict</button>
      </div>
      <div class="impbox-c" hidden>
        <input type="hidden" name="imp_conflict" value="">
        <div class="ff" style="margin:0"><label>With which company?</label>
          <select class="form-control" name="imp_with">
            <?php foreach ($parties as $p) if ($p['partner_id']): ?><option value="<?= (int)$p['partner_id'] ?>"><?= $e($p['role'] . ': ' . $p['name']) ?></option><?php endif; ?>
          </select></div>
        <div class="ff" style="margin:0"><label>What kind?</label>
          <select class="form-control" name="imp_kind">
            <?php foreach (imp_eng_conflict_kinds() as $k => $v): ?><option value="<?= $e($k) ?>"><?= $e($v) ?></option><?php endforeach; ?>
          </select></div>
        <div class="ff" style="margin:0"><label>In a few words</label>
          <textarea class="form-control" name="imp_reason" rows="2" maxlength="1000" placeholder="e.g. my brother is the QC engineer at this vendor"></textarea></div>
        <button class="btn" type="button" data-imp-send>Send to my coordinator — do not start</button>
      </div>
      <p class="impbox-m muted" aria-live="polite"></p>
    </div>
    <?php return ob_get_clean();
}
// The style and script for the box, once per page.
function imp_eng_js() {
    static $done = false; if ($done) return ''; $done = true;
    return <<<'H'
<style>
.impbox{flex-basis:100%;border:2px solid var(--warn-line,#f0c36d);background:var(--warn-soft,#fff8e6);border-radius:12px;padding:12px 14px;margin:8px 0;color:var(--ink)}
.impbox-h{font-weight:700;margin-bottom:6px}
.impbox-l{margin:0 0 8px;padding-left:18px;line-height:1.6}
.impbox-ok{display:flex;gap:10px;align-items:flex-start;font-weight:600;line-height:1.45}
.impbox-ok input{width:22px;height:22px;flex:none;margin-top:2px}
.impbox-b{display:flex;gap:8px;flex-wrap:wrap;margin-top:10px}
.impbox-c{display:grid;gap:8px;margin-top:10px}
.impbox-c[hidden],.impbox[hidden]{display:none}
@media (max-width:600px){.impbox-b .btn,.impbox-c .btn{width:100%;min-height:48px}}
</style>
<script>
// impGate(form, jobId, kind, go): true when the punch may go ahead now; otherwise it opens the
// job's box and calls go() once the engineer confirms.
window.impGate = function (form, jobId, kind, go) {
  var boxes = form.querySelectorAll('.impbox'), box = null;
  boxes.forEach(function (b) { var on = b.getAttribute('data-job') === String(jobId); if (on) box = b;
    b.hidden = !on || kind !== 'ENTRY'; b.querySelectorAll('input,select,textarea').forEach(function (i) { i.disabled = !on; }); });
  if (kind !== 'ENTRY' || !box) return true;
  var ok = box.querySelector('input[name=imp_ok]'), msg = box.querySelector('.impbox-m');
  if (ok.checked && box.getAttribute('data-done') === '1') return true;
  box.hidden = false; box.scrollIntoView({behavior: 'smooth', block: 'center'});
  box.querySelector('[data-imp-go]').onclick = function () {
    if (!ok.checked) { msg.textContent = 'Tick the box first — or press "I have a conflict".'; ok.focus(); return; }
    box.setAttribute('data-done', '1'); msg.textContent = ''; go();
  };
  box.querySelector('[data-imp-conf]').onclick = function () { box.querySelector('.impbox-c').hidden = false; ok.checked = false; };
  box.querySelector('[data-imp-send]').onclick = function () {
    var r = box.querySelector('textarea[name=imp_reason]');
    if (!r.value.trim()) { msg.textContent = 'Say in a few words what the conflict is.'; r.focus(); return; }
    box.querySelector('input[name=imp_conflict]').value = '1';
    var k = form.querySelector('[name=kind]'); if (k) k.value = 'ENTRY';
    form.submit();
  };
  return false;
};
</script>
H;
}

// Is the conflict still live? Only while the engineer who declared it is still on the job.
function imp_eng_conflict_live($job) {
    return trim((string)($job['impartiality_eng_conflict'] ?? '')) !== '' && empty($job['closed_flag'])
        && (int)($job['impartiality_eng_conflict_id'] ?? 0) > 0
        && (int)($job['impartiality_eng_conflict_id'] ?? 0) === (int)($job['inspector_id'] ?? 0);
}
// The jobs whose engineer declared a conflict and is still on them — for the coordinator's Home,
// only for a person who may allocate, in their own office scope.
function imp_eng_conflicts_for_me() {
    if (!(function_exists('is_master') && is_master()) && !(function_exists('job_allocate_role_can') ? job_allocate_role_can() : false)) return [];
    [$w, $a] = function_exists('scope_clause') ? scope_clause('j.executing_office_id', 'j.sbu') : ['1', []];
    try {
        return ops_all("SELECT j.id, j.job_code, j.impartiality_eng_by, j.impartiality_eng_conflict FROM jobs j
                        WHERE COALESCE(j.closed_flag,0)=0 AND COALESCE(j.impartiality_eng_conflict,'')<>''
                          AND j.impartiality_eng_conflict_id IS NOT NULL AND j.impartiality_eng_conflict_id = j.inspector_id AND $w
                        ORDER BY j.impartiality_eng_at DESC LIMIT 20", $a);
    } catch (Throwable $e) { return []; }
}

// The coordinator hears at once: an e-mail to the call's coordinator (the job page and Quality's
// register show it too).
function imp_eng_tell_coordinator($job, $who, $party, $reason) {
    try {
        $cid = !empty($job['call_id']) ? (int)ops_val("SELECT coordinator_id FROM calls WHERE id=?", [(int)$job['call_id']]) : 0;
        $to = $cid ? trim((string)ops_val("SELECT email FROM users WHERE id=? AND is_active=1", [$cid])) : '';
        if ($to === '' || !function_exists('ops_mail')) return;
        $code = (string)($job['job_code'] ?? '');
        ops_mail($to, 'Change the ' . Tl('engineer') . ' on ' . $code . ' — conflict declared',
            $who . ' has declared a conflict of interest on ' . $code . ($party !== '' ? ' (' . $party . ')' : '') . " and has not started the work.\n\n"
            . 'What they said: ' . $reason . "\n\nPlease allocate another " . Tl('engineer') . '. Quality has it on the impartiality register.' . "\n\n"
            . (function_exists('app_name') ? app_name() : ''), '', 'impartiality_conflict');
    } catch (Throwable $e) {}
}

// ---- The threat register ----------------------------------------------------
function imp_threats($filter = []) {
    $w = ['1=1']; $a = [];
    if (!empty($filter['person_id'])) { $w[] = 'person_id = ?';  $a[] = (int)$filter['person_id']; }
    if (!empty($filter['partner_id'])) { $w[] = 'partner_id = ?'; $a[] = (int)$filter['partner_id']; }
    if (!empty($filter['status']))     { $w[] = 'status = ?';     $a[] = $filter['status']; }
    try {
        return ops_all("SELECT * FROM impartiality_threats WHERE " . implode(' AND ', $w)
                     . " ORDER BY (status='OPEN') DESC, raised_on DESC, id DESC", $a);
    } catch (Throwable $e) { if (imp_missing_table($e)) return []; throw $e; }
}

// Threats that stand in the way of this person doing work for this party.
// A threat with no partner named is about the person generally and counts
// against every client — which is the point of raising it that way.
function imp_blocking_for($inspectorId, $partnerIds = []) {
    $partnerIds = array_values(array_filter(array_map('intval', (array)$partnerIds)));
    $out = [];
    foreach (imp_threats(['person_id' => (int)$inspectorId]) as $t) {
        if (!in_array($t['status'], IMP_BLOCKING, true)) continue;
        $p = (int)$t['partner_id'];
        if ($p === 0 || in_array($p, $partnerIds, true)) $out[] = $t;
    }
    return $out;
}

// The sentence shown when somebody must not take this work. '' when they may.
function imp_block($inspectorId, $partnerIds = [], $onDate = null) {
    if (!$inspectorId) return '';
    $bad = imp_blocking_for($inspectorId, $partnerIds);
    if (!$bad) return '';
    $who = ops_val("SELECT name FROM inspectors WHERE id=?", [(int)$inspectorId]) ?: 'This ' . Tl('engineer');
    $bits = [];
    foreach ($bad as $t) {
        $kind = IMP_THREATS[$t['threat_kind']] ?? $t['threat_kind'];
        $bits[] = strtok($kind, '—') . '(' . strtolower(IMP_STATUS[$t['status']] ?? $t['status']) . ')';
    }
    $ref = function_exists('accreditation_ref') ? accreditation_ref('impartiality') : 'ISO/IEC 17020 §4.1';
    if ($ref === '') $ref = 'The accreditation standard';
    return $who . ' has a declared threat to impartiality that has not been cleared for this work: '
         . implode('; ', $bits) . '. ' . $ref . ' — the body must resolve it, and record how, '
         . 'before the work is done.';
}

// Module 25 — the familiarity threshold: how many times the same inspector may serve
// the same client within 12 months before "consider rotation" is flagged. A setting,
// so a body can tune it; sensible default of 6.
function imp_familiarity_threshold() { $n = (int)setting_get('impartiality_familiarity_jobs', 6); return $n > 0 ? $n : 6; }

// Module 25 — a read-only impartiality verdict for choosing an inspector, mirroring the
// existing hard gate and adding the one COI signal that is genuinely computable from data
// we hold (repeated assignment / familiarity). Advisory: it never blocks — the declared-
// threat gate (imp_block) remains the one authoritative stop. Every probe is guarded.
// $ctx: client_id, vendor_id, on_date. Returns
// ['status'=>'CLEAR'|'REVIEW'|'CONFLICT', 'reasons'=>[{level,text}]].
function inspector_impartiality($inspectorId, $ctx = []) {
    $inspectorId = (int)$inspectorId;
    $status = 'CLEAR'; $reasons = [];
    if (!$inspectorId) return ['status' => $status, 'reasons' => $reasons];
    $rank = ['CLEAR' => 0, 'REVIEW' => 1, 'CONFLICT' => 2];
    $bump = function ($s) use (&$status, $rank) { if (($rank[$s] ?? 0) > ($rank[$status] ?? 0)) $status = $s; };
    $add  = function ($level, $text) use (&$reasons) { $reasons[] = ['level' => $level, 'text' => $text]; };
    $clientId = (int)($ctx['client_id'] ?? 0);
    $vendorId = (int)($ctx['vendor_id'] ?? 0);
    $onDate = trim((string)($ctx['on_date'] ?? '')) ?: date('Y-m-d');

    // CONFLICT — a declared blocking threat applies (mirrors imp_block exactly).
    try {
        foreach (imp_blocking_for($inspectorId, [$clientId, $vendorId]) as $t) {
            $bump('CONFLICT');
            $add('block', 'Declared threat: ' . (IMP_THREATS[$t['threat_kind']] ?? $t['threat_kind'])
                . ' (' . strtolower(IMP_STATUS[$t['status']] ?? $t['status']) . ')');
        }
    } catch (Throwable $e) {}

    // REVIEW — repeated assignment (familiarity) to this client within 12 months.
    if ($clientId) {
        try {
            $since = date('Y-m-d', strtotime($onDate . ' -12 months'));
            $n = (int)ops_val("SELECT COUNT(DISTINCT j.id) FROM jobs j JOIN calls c ON c.id=j.call_id
                               WHERE j.inspector_id=? AND c.client_id=? AND COALESCE(j.scheduled_date,'') >= ?",
                              [$inspectorId, $clientId, $since]);
            if ($n >= imp_familiarity_threshold()) {
                $bump('REVIEW');
                $add('warn', 'Familiarity — on this ' . Tl('client') . ' ' . $n . ' times in 12 months; consider rotation');
            }
        } catch (Throwable $e) {}
    }

    // REVIEW — no current impartiality declaration on file.
    try {
        if (function_exists('imp_declaration_due') && imp_declaration_due($inspectorId)) {
            $bump('REVIEW'); $add('warn', 'Impartiality declaration is due or expired');
        }
    } catch (Throwable $e) {}

    return ['status' => $status, 'reasons' => $reasons];
}

// Pill label + class for a verdict, for the allocation picker / register.
function inspector_impartiality_pill($status) {
    return [
        'CLEAR'    => ['✓ Clear', 'p-ok'],
        'REVIEW'   => ['⚠ Review', 'p-warn'],
        'CONFLICT' => ['⛔ Conflict', 'p-bad'],
    ][$status] ?? ['—', 'p-mut'];
}

// Is the per-deputation declaration outstanding? Only asked for once somebody
// is actually on the job — there is nothing to declare about an empty slot.
function imp_job_declaration_due($job) {
    if (empty($job['inspector_id'])) return false;
    return empty($job['impartiality_ok']);
}

// ---- How ready this body is on §4.1 ----------------------------------------
function imp_readiness() {
    $people = ops_all("SELECT id, name FROM inspectors WHERE status='ACTIVE'");
    $due = 0;
    foreach ($people as $p) if (imp_declaration_due($p['id'])) $due++;
    $open = count(imp_threats(['status' => 'OPEN']));
    $unacc = count(imp_threats(['status' => 'UNACCEPTABLE']));
    return [
        'people' => count($people), 'declaration_due' => $due,
        'open' => $open, 'unacceptable' => $unacc,
        'total' => count(imp_threats()),
        'type' => ib_type(), 'type_label' => ib_type_label(),
    ];
}

function imp_can_decide() { return is_admin_level() || is_master(); }

// ---- Screens ---------------------------------------------------------------
function ops_impartiality($route, $method) {
    ops_require(can('mod.competence.view') || is_master_of('competence') || (is_admin_level() && licence_enabled('operations')),
                'Only a manager can open the impartiality register.');

    if ($route === 'impartiality') {
        $people = ops_all("SELECT id, name, emp_code FROM inspectors WHERE status='ACTIVE' ORDER BY name");
        $rows = [];
        foreach ($people as $p)
            $rows[] = ['p' => $p, 'decl' => imp_current_declaration($p['id']),
                       'due' => imp_declaration_due($p['id']),
                       'threats' => count(imp_threats(['person_id' => $p['id']]))];
        view('ops/impartiality', [
            'ready' => imp_readiness(), 'people' => $rows,
            'threats' => imp_threats(), 'clients' => clients_list(),
            'inspectors' => $people, 'canDecide' => imp_can_decide(),
        ]);
        return true;
    }
    ops_require(imp_can_decide(), 'Only a manager can record or decide a threat to impartiality.');

    if ($route === 'imp-type' && $method === 'POST') {
        $t = (string)($_POST['ib_type'] ?? 'A');
        setting_set('inspection_body_type', isset(IB_TYPES[$t]) ? $t : 'A');
        flash('Recorded as ' . (IB_TYPES[$t] ?? IB_TYPES['A']) . '.');
        redirect('/impartiality');
    }
    if ($route === 'imp-remind' && $method === 'POST') {
        $n = (int)($_POST['days'] ?? 30);
        if ($n < 0 || $n > 365) { flash('Enter a number of days from 0 to 365.', 'error'); redirect('/impartiality'); }
        setting_set('imp_declaration_remind_days', (string)$n);
        flash('Saved. People are reminded ' . $n . ' ' . ($n === 1 ? 'day' : 'days') . ' before their declaration runs out.');
        redirect('/impartiality');
    }
    if ($route === 'imp-declare' && $method === 'POST') {
        $pid = (int)($_POST['person_id'] ?? 0);
        $on  = (string)($_POST['declared_on'] ?? date('Y-m-d'));
        $has = !empty($_POST['has_conflicts']) ? 1 : 0;
        $stmt = trim((string)($_POST['statement'] ?? ''));
        if ($has && $stmt === '') {
            flash('A declaration that there ARE conflicts has to say what they are.', 'error');
            redirect('/impartiality?i=' . $pid);
        }
        db()->prepare("INSERT INTO impartiality_declarations (person_kind,person_id,declared_on,valid_to,has_conflicts,statement,signed_name,created_at)
                       VALUES ('INSPECTOR',?,?,?,?,?,?,?)")
            ->execute([$pid, $on, (string)($_POST['valid_to'] ?? date('Y-m-d', strtotime($on . ' +1 year'))),
                       $has, substr($stmt, 0, 2000), user_name(current_user()), date('c')]);
        flash($has ? 'Declaration recorded. Raise each conflict on the register below so it can be decided.'
                   : 'Declaration recorded.');
        redirect('/impartiality?i=' . $pid);
    }
    if ($route === 'imp-threat-add' && $method === 'POST') {
        $kind = (string)($_POST['threat_kind'] ?? 'SELF_INTEREST');
        if (!isset(IMP_THREATS[$kind])) $kind = 'SELF_INTEREST';
        $desc = trim((string)($_POST['description'] ?? ''));
        if ($desc === '') { flash('Describe the threat — a register entry with no description proves nothing.', 'error'); redirect('/impartiality'); }
        db()->prepare("INSERT INTO impartiality_threats (threat_kind,person_kind,person_id,partner_id,office_id,description,raised_by,raised_on,status,created_at)
                       VALUES (?,'INSPECTOR',?,?,?,?,?,?, 'OPEN',?)")
            ->execute([$kind, ($_POST['person_id'] ?? '') !== '' ? (int)$_POST['person_id'] : null,
                       ($_POST['partner_id'] ?? '') !== '' ? (int)$_POST['partner_id'] : null,
                       ($_POST['office_id'] ?? '') !== '' ? (int)$_POST['office_id'] : null,
                       substr($desc, 0, 2000), user_name(current_user()),
                       (string)($_POST['raised_on'] ?? date('Y-m-d')), date('c')]);
        flash('Threat recorded as OPEN. Until it is decided, work it touches is refused.');
        redirect('/impartiality');
    }
    if ($route === 'imp-threat-decide' && $method === 'POST') {
        $t = ops_one("SELECT * FROM impartiality_threats WHERE id=?", [(int)($_POST['id'] ?? 0)]);
        $to = (string)($_POST['status'] ?? '');
        $safe = trim((string)($_POST['safeguards'] ?? ''));
        if (!$t || !isset(IMP_STATUS[$to])) redirect('/impartiality');
        // Clearing a threat without saying how is exactly the nonconformity the
        // clause exists to prevent, so it is refused.
        if (in_array($to, ['MITIGATED', 'ACCEPTED'], true) && $safe === '') {
            flash('Say what safeguards were put in place, or on what grounds the residual risk is acceptable. '
                . 'Clearing a threat without recording how is the finding §4.1 exists to prevent.', 'error');
            redirect('/impartiality');
        }
        db()->prepare("UPDATE impartiality_threats SET status=?, safeguards=?, decided_by=?, decided_on=?, review_on=? WHERE id=?")
            ->execute([$to, substr($safe, 0, 2000), user_name(current_user()), date('Y-m-d'),
                       (string)($_POST['review_on'] ?? ''), $t['id']]);
        flash('Recorded: ' . IMP_STATUS[$to] . '.');
        redirect('/impartiality');
    }
    redirect('/impartiality');
    return true;
}
