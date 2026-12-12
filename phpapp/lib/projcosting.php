<?php
// ============================================================================
//  PROJECT COSTING — the bid / deputation cost build-up.
//
//  A costing sheet is a whole-project estimate: several ROLE lines (Manager,
//  Shift Engineer, …), each built up from configurable cost heads (personnel,
//  transport, food, accommodation, site allowance, PPE, capex, misc), then
//  loaded with overhead / insurance / bad-debt / contingency, turned into a
//  man-month / man-day / lump sell rate with a negotiation margin, multiplied
//  by the BOQ quantity, and rolled up to a project revenue / cost / margin.
//
//  It is deliberately module-neutral: the SAME sheet is reachable from CRM (to
//  price a manpower quotation) and from Recruitment (to budget the roles it has
//  to fill). Everything a vendor might change — the cost heads, the loading
//  percentages, the bases — is configurable (Masters + Settings). Additive:
//  new tables only, nothing existing is touched.
// ============================================================================

// How the sell side is measured. LONG = per man-month × BOQ months (the Excel
// case); DAILY = per man-day × days; FIXED = a lump sum for the whole scope.
const PC_BASES = [
    'LONG'  => 'Long — per man-month × BOQ',
    'DAILY' => 'Daily deputation — per man-day',
    'FIXED' => 'Short / fixed — lump sum',
];

const PC_STATUS = [
    'DRAFT'     => 'Draft',
    'SUBMITTED' => 'Submitted for approval',
    'APPROVED'  => 'Approved',
    'REJECTED'  => 'Sent back',
];

// The default cost-head catalogue — mirrors the client's own sheet. Kept
// separate so the Masters registration can reference it without recursing.
function pc_head_defaults() {
    return [
        'PERSONNEL'     => 'Personnel / salary',
        'STATUTORY'     => 'Statutory (PF/ESIC/bonus/leave)',
        'TRANSPORT'     => 'Transport / travel',
        'ACCOMMODATION' => 'Accommodation / rentals',
        'FOOD'          => 'Food / meal allowance',
        'SITE_ALLOWANCE'=> 'Site allowance',
        'PPE'           => 'PPE / safety kit',
        'UNIFORM'       => 'Uniform / clean-room wearables',
        'CAPEX'         => 'Capital / equipment (amortised)',
        'TOOLS'         => 'Tools & testing equipment',
        'CALIBRATION'   => 'Calibration of instruments/tools',
        'CONSUMABLES'   => 'Consumables & spares',
        'COMMUNICATION' => 'Communication / SIM / data',
        'MEDICAL'       => 'Medical / PCC / fitness',
        'TRAINING'      => 'Training & induction',
        'HOUSEKEEPING'  => 'Housekeeping / general items',
        'INSURANCE_LINE'=> 'Insurance (per person)',
        'MISC'          => 'Miscellaneous / other',
    ];
}
// The live catalogue — a vendor can rename / add / remove heads under
// Masters → "Costing head"; the defaults are the fallback.
function pc_heads() {
    return function_exists('lk_options_or') ? lk_options_or('projcosting_head', pc_head_defaults()) : pc_head_defaults();
}

// The loading percentages and the default negotiation margin. Settings-backed,
// so the finance team sets them once and every new sheet inherits them.
function pc_defaults() {
    $g = fn($k, $d) => function_exists('setting_get') ? (float)setting_get($k, $d) : $d;
    return [
        'overhead_pct'    => $g('costing_overhead_pct', 8),
        'insurance_pct'   => $g('costing_insurance_pct', 0.5),
        'baddebt_pct'     => $g('costing_baddebt_pct', 0),
        'contingency_pct' => $g('costing_contingency_pct', 0.5),
        'negotiation_pct' => $g('costing_negotiation_pct', 5),
        'food_per_day'    => $g('costing_food_per_day', 250),
    ];
}

function pc_migrate() {
    static $doneAt = -1; if ($doneAt === db_epoch()) return; $doneAt = db_epoch();
    $pk = function_exists('pk_clause') ? pk_clause() : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    try {
        db()->exec("CREATE TABLE IF NOT EXISTS project_costings (
            id $pk,
            code VARCHAR(40) DEFAULT '', title VARCHAR(200) DEFAULT '',
            client_id INT NULL, office_id INT NULL, site VARCHAR(200) DEFAULT '',
            basis VARCHAR(16) DEFAULT 'LONG', load_on VARCHAR(8) DEFAULT 'COST',
            overhead_pct DECIMAL(6,3) DEFAULT 0, insurance_pct DECIMAL(6,3) DEFAULT 0,
            baddebt_pct DECIMAL(6,3) DEFAULT 0, contingency_pct DECIMAL(6,3) DEFAULT 0,
            negotiation_pct DECIMAL(6,3) DEFAULT 0,
            status VARCHAR(16) DEFAULT 'DRAFT',
            approval_ref VARCHAR(120) DEFAULT '', approved_by VARCHAR(150) DEFAULT '',
            approved_at VARCHAR(30) DEFAULT '', reject_note VARCHAR(400) DEFAULT '',
            quote_id INT NULL, opportunity_id INT NULL, requisition_id INT NULL,
            inclusions TEXT, exclusions TEXT, notes TEXT,
            exp_revenue DECIMAL(18,2) DEFAULT 0, exp_cost DECIMAL(18,2) DEFAULT 0, exp_profit DECIMAL(18,2) DEFAULT 0,
            created_by VARCHAR(150) DEFAULT '', created_at VARCHAR(30) DEFAULT '', updated_at VARCHAR(30) DEFAULT '')");
        // One row per approval level the costing must pass (owner, 20 Oct 2026:
        // "approval level as of quotation shall be applicable").
        db()->exec("CREATE TABLE IF NOT EXISTS project_costing_approvals (
            id $pk, costing_id INT NOT NULL, level INT DEFAULT 1,
            approver_role VARCHAR(40) DEFAULT '', approver_user_id INT NULL,
            status VARCHAR(12) DEFAULT 'PENDING', acted_by VARCHAR(150) DEFAULT '', acted_at VARCHAR(30) DEFAULT '',
            remarks VARCHAR(400) DEFAULT '')");
        db()->exec("CREATE TABLE IF NOT EXISTS project_costing_lines (
            id $pk,
            costing_id INT NOT NULL, seq INT DEFAULT 0,
            group_label VARCHAR(120) DEFAULT '', role_label VARCHAR(160) DEFAULT '',
            heads TEXT,                                  -- JSON {head_code: amount/month}
            boq_qty DECIMAL(12,2) DEFAULT 0,             -- man-months / man-days / 1
            target_margin DECIMAL(6,2) DEFAULT 0,        -- % used to derive the sell rate
            rate_manual DECIMAL(16,2) DEFAULT 0,         -- overrides the derived rate when > 0
            oneoff DECIMAL(14,2) DEFAULT 0,              -- one-time mobilisation cost / person
            created_at VARCHAR(30) DEFAULT '')");
    } catch (Throwable $e) {}
    // Additive columns for older installs.
    foreach ([['project_costings','requisition_id','INT NULL'],
              ['project_costings','load_on',"VARCHAR(8) DEFAULT 'COST'"],
              ['project_costing_lines','oneoff',"DECIMAL(14,2) DEFAULT 0"],
              // Who prepared it, by id — the owner's rule D-11 B: its author never approves it.
              ['project_costings','created_by_user_id','INT NULL'],
              // Owner, 20 Oct 2026: a costing is tagged with the enquiry or lead it
              // prices, and its business unit decides which SBU Head approves it.
              ['project_costings','inquiry_id','INT NULL'],
              ['project_costings','lead_id','INT NULL'],
              ['project_costings','sbu',"VARCHAR(20) DEFAULT ''"],
              // Owner, 9 Nov 2026 — how many people each role needs, so a hiring
              // request raised from it asks for the right number.
              ['project_costing_lines','headcount',"INT DEFAULT 1"],
              // Owner, 9 Nov 2026 — the role's flexible list of cost heads
              // (lib/costing_heads.php): amount / % / qty × rate / formula,
              // per month / day / year / one time, with remarks.
              ['project_costing_lines','spec',"TEXT"],
              // Owner, 12 Nov 2026 — which approval level a step came from, so a
              // change of approver reaches the costings already waiting.
              ['project_costing_approvals','rule_id',"INT DEFAULT 0"],
              // Owner, 14 Nov 2026 — "Basis shall be per role": a role's own basis
              // (LONG / DAILY / FIXED); blank = the costing's default (older roles).
              ['project_costing_lines','basis',"VARCHAR(16) DEFAULT ''"],
              // Who signed a level, by id — so the one who gave the last approval (and
              // those at or above that level) can be found, and told of a send-back.
              ['project_costing_approvals','acted_by_id',"INT NULL"],
              // Owner, 14 Nov 2026 — "every costing must have a unique number … when the costing is
              // revised it must have a revision number starting from Rev. 01". The number without
              // its revision (shared by every revision of one costing) and the revision itself.
              ['project_costings','base_code',"VARCHAR(40) DEFAULT ''"],
              ['project_costings','rev',"INT DEFAULT 0"]] as $c) {
        if (function_exists('ensure_column')) ensure_column($c[0], $c[1], $c[2]);
    }
}

// Who may open / edit costings: anyone who works either side of it (sells or
// hires) plus management. Cross-module by design, like the advisor.
// MILESTONE 7. A costing sheet is a SALES or HIRING artefact — it prices a
// manpower quotation or budgets the roles a requisition has to fill. It is
// module-neutral between those two, which is why the guards below name both.
//
// What it is not is free. pc_can() fell back to is_admin_level() || is_master()
// with no module question, and the whole project-costing family is absent from
// the route map, so neither the screen nor the printable sheet
// (/project-costing-print) ever met the entitlement gate. A company with neither
// module could open and print client names, cost build-ups, margins and sell
// rates.
//
// Asked once here, so the screen and the printed export can never disagree:
// ops_projcosting() requires pc_can() before it dispatches any of its routes,
// the print route included.
function pc_modules_live() {
    if (!function_exists('licence_module_live')) return true;
    foreach (['quotes', 'inquiries', 'hiring'] as $m) if (licence_module_live($m)) return true;
    return false;   // neither Sales & CRM nor People & hiring — nothing to price
}
//  Foundation A (owner, 21 Nov 2026, Q7): Project costing is a feature of its own
//  — "View project costings" and "Prepare project costings" — instead of riding on
//  Quotations, Enquiries or Recruitment or on a management job title. On day one
//  each is on for exactly the people the old rule let in (docs/02 19r). Approving
//  is unchanged: the approval levels decide it (pc_can_approve, pc_can_act).
function pc_can() {
    if (!pc_modules_live()) return false;
    return function_exists('can') && (can('costing.view') || (function_exists('is_master') && is_master()));
}
function pc_can_edit() {
    if (!pc_modules_live()) return false;
    return function_exists('can') && (can('costing.prepare') || (function_exists('is_master') && is_master()));
}
function pc_can_approve() {
    if (!pc_modules_live()) return false;
    return (function_exists('is_admin_level') && is_admin_level()) || (function_exists('is_master') && is_master())
        || (function_exists('can') && can('crm.quote.approve'));
}

// D-11 B (the owner, 20 Oct 2026: "No") — the person who prepared a costing never
// approves it, whatever their role. Older sheets carry only the author's name.
function pc_is_author($h) {
    $u = current_user(); $me = (int)($u['id'] ?? 0);
    if (!empty($h['created_by_user_id'])) return $me > 0 && (int)$h['created_by_user_id'] === $me;
    return $me > 0 && trim((string)($h['created_by'] ?? '')) !== '' && trim((string)$h['created_by']) === user_name($u);
}
// The enquiry or lead a costing is made for, and what it fills in. Branch scope
// applies: you tag only an enquiry or lead you can see.
function pc_link_source($inqId, $leadId) {
    $out = [];
    if ($inqId) {
        $i = ops_one("SELECT * FROM crm_inquiries WHERE id=?", [(int)$inqId]);
        if (!$i || (function_exists('crm_inquiry_in_scope') && !crm_inquiry_in_scope($i))) return ['err' => 'That enquiry is not one you can see.'];
        $out = ['client_id' => (int)($i['client_id'] ?? 0), 'office_id' => (int)($i['office_id'] ?? 0), 'sbu' => (string)($i['sbu'] ?? ''),
                'title' => trim((string)($i['subject'] ?? '')) ?: (string)($i['inquiry_no'] ?? ''), 'lead_id' => (int)($i['lead_id'] ?? 0)];
    }
    if ($leadId) {
        $l = function_exists('lead_row') ? lead_row((int)$leadId) : null;
        if (!$l || (function_exists('scope_office_allows') && !scope_office_allows($l['office_id'] ?? null))) return ['err' => 'That lead is not one you can see.'];
        $out += ['client_id' => (int)($l['partner_id'] ?? 0), 'office_id' => (int)($l['office_id'] ?? 0), 'sbu' => (string)($l['sbu'] ?? ''),
                 'title' => trim((string)$l['company_name'] . ((string)($l['requirement'] ?? '') !== '' ? ' — ' . mb_substr((string)$l['requirement'], 0, 80) : ''))];
        $out['lead_id'] = (int)$leadId;
    }
    return $out;
}

// ---- Approval levels: the quotation levels, applied to the costing -----------
//  The owner, 20 Oct 2026: "project costing is mandatory … approval level as of
//  quotation shall be applicable." Submitting builds the same steps a quotation
//  of the costing's sell value (before tax) and business unit would need — the
//  levels on Set up Sales, in order, each going to the people over the
//  costing's branch and business unit (crm_role_approvers_for). Its author never
//  signs (D-11 B). With no levels set up, one step: anyone who may approve.
function pc_value($h) {
    $r = pc_rollup((int)$h['id']);
    return $r ? (float)$r['totals']['revenue'] : (float)($h['exp_revenue'] ?? 0);
}
function pc_as_quote($h) {
    return ['subtotal' => pc_value($h), 'sbu' => (string)($h['sbu'] ?? ''), 'office_id' => $h['office_id'] ?? null];
}
function pc_build_approvals($h) {
    $pdo = db(); $id = (int)$h['id'];
    $pdo->prepare("DELETE FROM project_costing_approvals WHERE costing_id=?")->execute([$id]);
    $steps = function_exists('crm_quote_rule_steps') ? crm_quote_rule_steps(pc_as_quote($h)) : [];
    $ins = $pdo->prepare("INSERT INTO project_costing_approvals (costing_id, level, approver_role, approver_user_id, status, rule_id) VALUES (?,?,?,?,'PENDING',?)");
    if (!$steps) { $ins->execute([$id, 1, '', null, 0]); return 1; }
    foreach ($steps as $s) {
        $role = (string)($s['approver_role'] ?? ''); $uid = ($s['approver_user_id'] ?? null) ?: null;
        if ($role === 'REPORTS_TO') {   // the author's reporting manager, N levels up
            $uid = (!empty($h['created_by_user_id']) && function_exists('reporting_manager_at')) ? (reporting_manager_at((int)$h['created_by_user_id'], (int)$s['level']) ?: null) : null;
            $role = '';
        }
        $ins->execute([$id, (int)$s['level'], $role, $uid, (int)($s['id'] ?? 0)]);
    }
    return count($steps);
}
function pc_steps($id) {
    return ops_all("SELECT * FROM project_costing_approvals WHERE costing_id=? ORDER BY level, id", [(int)$id]) ?: [];
}
function pc_current_level($id) {
    return (int)ops_val("SELECT MIN(level) FROM project_costing_approvals WHERE costing_id=? AND status='PENDING'", [(int)$id]);
}
// The people a step waits for (named person, the role over the costing, or anyone who may approve).
function pc_step_people($step, $h) {
    if (!empty($step['approver_user_id'])) {
        $u = ops_one("SELECT id, username, first_name, last_name, email, role FROM users WHERE id=? AND is_active=1", [(int)$step['approver_user_id']]);
        //  One person, one level (27 Nov 2026): the named approver already signed another level of
        //  this costing — anyone else who may approve signs this one (the fallback below).
        if ($u && strtoupper((string)($step['status'] ?? 'PENDING')) === 'PENDING' && !empty($h['id'])
            && in_array((int)$u['id'], pc_signed_other_levels((int)$h['id'], (int)($step['level'] ?? 0)), true))
            return pc_step_people(['approver_role' => '', 'approver_user_id' => null] + $step, $h);
        return $u ? [$u] : [];
    }
    $roles = [];
    if (($step['approver_role'] ?? '') !== '') $roles = [(string)$step['approver_role']];
    else foreach (ORG_ROLES as $rk => $rl) if (in_array('crm.quote.approve', role_perms($rk) ?: [], true) || in_array($rk, defined('MGMT_ROLES') ? MGMT_ROLES : [], true)) $roles[] = $rk;
    $people = function_exists('crm_role_approvers_for') ? crm_role_approvers_for($roles, pc_as_quote($h)) : [];
    $author = (int)($h['created_by_user_id'] ?? 0);
    $out = array_values(array_filter($people, fn($u) => (int)$u['id'] !== $author));
    //  One person, one level (owner, 27 Nov 2026, decision 1): on a waiting level, whoever already
    //  signed another level of this costing is left out. When that leaves nobody, the fallback just
    //  below (anyone else who may approve) applies, and the Master Admin can always sign.
    if (strtoupper((string)($step['status'] ?? 'PENDING')) === 'PENDING' && !empty($h['id'])) {
        $signedOther = pc_signed_other_levels((int)$h['id'], (int)($step['level'] ?? 0));
        if ($signedOther) $out = array_values(array_filter($out, fn($u) => !in_array((int)$u['id'], $signedOther, true)));
        //  The fallback ("anyone else who may approve") never pulls in a person who holds another
        //  waiting level of this costing — signing here would lock them out of their own level
        //  (same "free person" idea as the quotation). If that leaves nobody, keep the list as it was.
        if (trim((string)($step['approver_role'] ?? '')) === '' && empty($step['approver_user_id']) && $out) {
            $busy = [];
            foreach (pc_steps((int)$h['id']) as $o) {
                if ((int)($o['level'] ?? 0) === (int)($step['level'] ?? 0)) continue;
                if (strtoupper((string)($o['status'] ?? 'PENDING')) !== 'PENDING') continue;
                if (trim((string)($o['approver_role'] ?? '')) === '' && empty($o['approver_user_id'])) continue;
                foreach (pc_step_people($o, $h) as $p) $busy[] = (int)$p['id'];
            }
            $free = array_values(array_filter($out, fn($u) => !in_array((int)$u['id'], $busy, true)));
            if ($free) $out = $free;
        }
    }
    //  The author is the only person holding this level (a Marketing Manager who
    //  prepared it, at a "Marketing Manager" level): it may not wait forever on
    //  someone who can never sign it — anyone else who may approve signs instead.
    if (!$out && $roles && ($step['approver_role'] ?? '') !== '')
        return pc_step_people(['approver_role' => '', 'approver_user_id' => null] + $step, $h);
    return $out;
}
//  The people who signed a level of this costing other than $level (by id; older rows by name).
function pc_signed_other_levels($costingId, $level) {
    $ids = [];
    try {
        foreach (ops_all("SELECT level, acted_by, acted_by_id FROM project_costing_approvals WHERE costing_id=? AND status='APPROVED'", [(int)$costingId]) ?: [] as $r) {
            if ((int)$r['level'] === (int)$level) continue;
            if (!empty($r['acted_by_id'])) { $ids[] = (int)$r['acted_by_id']; continue; }
            $nm = trim((string)($r['acted_by'] ?? '')); if ($nm === '') continue;
            foreach (ops_all("SELECT id, username, first_name, last_name FROM users") ?: [] as $u) if (user_name($u) === $nm) $ids[] = (int)$u['id'];
        }
    } catch (Throwable $e) {}
    return array_values(array_unique($ids));
}
// The levels that may sign now: the lowest waiting one, or — when the company
// chose that all levels sign at the same time (Set up Sales) — every waiting one.
//  Top management signs last, and nobody before the people who report to them (owner, 14 Nov 2026) —
//  the one rule the quotation uses (appr_open_levels in lib/crm.php).
function pc_open_levels($id) {
    if (function_exists('appr_open_levels')) {
        $h = pc_get($id);
        return $h ? appr_open_levels(pc_steps((int)$id), fn($s) => pc_step_people($s, $h)) : [];
    }
    $l = pc_current_level($id);
    return $l ? [$l] : [];
}
//  The levels that sign last on this costing (top management, else the highest level).
function pc_last_levels($id) {
    $h = pc_get($id);
    return ($h && function_exists('appr_last_levels')) ? appr_last_levels(pc_steps((int)$id), fn($s) => pc_step_people($s, $h)) : [];
}
// The lowest open level the person signed in may sign (0 = none).
function pc_my_level($h) {
    if ((string)($h['status'] ?? '') !== 'SUBMITTED' || pc_is_author($h)) return 0;
    $open = pc_open_levels((int)$h['id']); if (!$open) return 0;
    if (function_exists('is_master') && is_master()) return $open[0];
    $me = (int)(current_user()['id'] ?? 0);
    foreach ($open as $lvl) foreach (pc_steps((int)$h['id']) as $s) {
        if ((int)$s['level'] !== $lvl || $s['status'] !== 'PENDING') continue;
        foreach (pc_step_people($s, $h) as $u) if ((int)$u['id'] === $me) return $lvl;
    }
    return 0;
}
// May the person signed in sign this costing now?
function pc_can_act($h) {
    if ((string)($h['status'] ?? '') !== 'SUBMITTED' || pc_is_author($h)) return false;
    if (!pc_steps((int)$h['id'])) return pc_can_approve();   // submitted before levels existed: the old rule
    return pc_my_level($h) > 0;
}
// Sign the level that is mine. Returns 'APPROVED' when nothing is left, else 'NEXT'.
function pc_sign_level($h, $ref = '') {
    $id = (int)$h['id']; $lvl = pc_my_level($h) ?: (pc_open_levels($id)[0] ?? pc_current_level($id)); $me = current_user();
    if ($lvl) db()->prepare("UPDATE project_costing_approvals SET status='APPROVED', acted_by=?, acted_by_id=?, acted_at=?, remarks=? WHERE costing_id=? AND level=? AND status='PENDING'")
        ->execute([user_name($me), (int)($me['id'] ?? 0) ?: null, date('c'), substr(trim((string)$ref), 0, 400), $id, $lvl]);
    $refTxt = trim((string)$ref) !== '' ? ' · ref ' . trim((string)$ref) : '';
    if (pc_current_level($id)) {
        pc_trail($id, 'Level ' . $lvl . ' approved by ' . user_name($me) . $refTxt, pc_waiting_words(pc_get($id)));
        return 'NEXT';
    }
    db()->prepare("UPDATE project_costings SET status='APPROVED', approved_by=?, approved_at=?, approval_ref=?, updated_at=? WHERE id=?")
        ->execute([user_name($me), date('c'), trim((string)$ref), date('c'), $id]);
    pc_trail($id, ($lvl ? 'Level ' . $lvl . ' approved by ' . user_name($me) . $refTxt . ' — ' : '') . 'costing fully approved', 'A quotation can now be made from it.');
    return 'APPROVED';
}
//  THE COSTING'S TRAIL (owner, 13 Nov 2026: "we must have a trail that who has created the
//  costing, who has approved and what is pending"). Every step is written to the costing's own
//  history: created, submitted (and to whom), each level signed, sent back (with the reason),
//  reopened, quotation made. A resubmission rebuilds the levels, so earlier rounds live here
//  and nowhere else. Recording only — it decides nothing and changes no approval rule.
function pc_trail($id, $subject, $body = '') {
    if (!function_exists('act_log')) return;
    try { act_log('PROJECT_COSTING', (int)$id, 'SYSTEM', $subject, ['body' => (string)$body, 'auto' => 1]); } catch (Throwable $e) {}
}
//  "Level 2 — Marketing Manager (Asha Rao, Vikram Shah)": who a level waits for, in words.
function pc_level_words($step, $h, $limit = 3) {
    $who = array_map('user_name', array_slice(pc_step_people($step, $h), 0, $limit));
    $name = !empty($step['approver_user_id']) ? '' : ((string)($step['approver_role'] ?? '') !== '' ? (ORG_ROLES[$step['approver_role']] ?? $step['approver_role']) : 'anyone who may approve');
    return 'Level ' . (int)$step['level'] . ' — ' . ($name !== '' ? $name . ($who ? ' (' . implode(', ', $who) . ')' : '') : ($who ? implode(', ', $who) : 'nobody active holds it'));
}
//  THE LEVELS IT WILL NEED, BEFORE IT IS SUBMITTED (owner, 14 Nov 2026: "Yes, show the levels before
//  submitting the costing"). The same steps pc_build_approvals() would write — the quotation levels for
//  this costing's value (before tax) and business unit — worked out without writing anything.
function pc_preview_levels($h) {
    $steps = function_exists('crm_quote_rule_steps') ? crm_quote_rule_steps(pc_as_quote($h)) : [];
    if (!$steps) return [pc_level_words(['level' => 1, 'approver_role' => '', 'approver_user_id' => null, 'status' => 'PENDING'], $h)];
    $out = []; $ps = [];
    foreach ($steps as $st) {
        $role = (string)($st['approver_role'] ?? ''); $uid = ($st['approver_user_id'] ?? null) ?: null;
        if ($role === 'REPORTS_TO') {
            $uid = (!empty($h['created_by_user_id']) && function_exists('reporting_manager_at')) ? (reporting_manager_at((int)$h['created_by_user_id'], (int)$st['level']) ?: null) : null;
            $role = '';
        }
        $ps[] = ['level' => (int)$st['level'], 'approver_role' => $role, 'approver_user_id' => $uid, 'status' => 'PENDING'];
    }
    //  In the order they will sign: top management last (owner, 14 Nov 2026).
    $lastL = (count($ps) > 1 && function_exists('appr_last_levels')) ? appr_last_levels($ps, fn($x) => pc_step_people($x, $h)) : [];
    usort($ps, fn($a, $b) => [in_array($a['level'], $lastL, true) ? 1 : 0, $a['level']] <=> [in_array($b['level'], $lastL, true) ? 1 : 0, $b['level']]);
    foreach ($ps as $p) $out[] = pc_level_words($p, $h) . (in_array($p['level'], $lastL, true) ? ' — signs last' : '');
    return $out;
}

//  EVERY LEVEL, IN THE ORDER THEY SIGN, WITH WHERE EACH STANDS (owner, 14 Nov 2026, SAL-188: "No exact
//  approval list is provided … the green line at the head shows 3 levels approval pending; history at the
//  bottom shows which"). [[words, state], …] — state: DONE · NOW · LATER · BACK.
function pc_levels_status($h) {
    $steps = pc_steps((int)$h['id']); if (!$steps) return [];
    $open = pc_open_levels((int)$h['id']); $last = pc_last_levels((int)$h['id']);
    usort($steps, fn($a, $b) => [in_array((int)$a['level'], $last, true) ? 1 : 0, (int)$a['level'], (int)$a['id']] <=> [in_array((int)$b['level'], $last, true) ? 1 : 0, (int)$b['level'], (int)$b['id']]);
    $out = []; $multi = count(array_unique(array_map(fn($s) => (int)$s['level'], $steps))) > 1;
    foreach ($steps as $s) {
        $w = pc_level_words($s, $h);
        if ($multi && in_array((int)$s['level'], $last, true)) $w .= ' — signs last';
        if ($s['status'] === 'APPROVED') $out[] = [$w . ': ✓ approved by ' . $s['acted_by'] . (trim((string)$s['acted_at']) !== '' ? ', ' . fdate(substr((string)$s['acted_at'], 0, 10)) : ''), 'DONE'];
        elseif ($s['status'] === 'REJECTED') $out[] = [$w . ': ↩ sent back by ' . $s['acted_by'], 'BACK'];
        elseif (in_array((int)$s['level'], $open, true)) $out[] = [$w . ': ⏳ waiting — with them now', 'NOW'];
        else $out[] = [$w . ': after the levels before it', 'LATER'];
    }
    return $out;
}
//  What the costing is waiting for now, in one line ('' when nothing is pending).
function pc_waiting_words($h) {
    $st = (string)($h['status'] ?? '');
    if ($st === 'DRAFT')    return 'Not submitted yet — ' . ($h['created_by'] ?: 'its author') . ' submits it for approval when it is ready.';
    if ($st === 'REJECTED') return 'Sent back — it is changed and submitted again before a quotation can be made.';
    if ($st !== 'SUBMITTED') return '';
    $open = pc_open_levels((int)$h['id']); $out = []; $later = [];
    $lastL = pc_last_levels((int)$h['id']);
    foreach (pc_steps((int)$h['id']) as $s) {
        if ($s['status'] !== 'PENDING') continue;
        if (in_array((int)$s['level'], $open, true)) $out[] = pc_level_words($s, $h);
        elseif (in_array((int)$s['level'], $lastL, true)) $later[] = pc_level_words($s, $h);
    }
    return $out ? 'Waiting for ' . implode('; ', $out) . ($later ? '; then, last, ' . implode('; ', array_unique($later)) : '') . '.' : 'Waiting for approval.';
}

//  WHO MAY REOPEN AN APPROVED COSTING (owner, 14 Nov 2026: "Costing once approved shall not be able to
//  open as a draft by who has prepared it. It shall be only the highest authority who has last approved
//  it"; for when that person is away: "Any one at Z level who is delegated his work or designation
//  above Z"; and, seeing the button still offered: "only the highest level approver can open the
//  costing. No one else"). Z = the approver of the HIGHEST level that approved it. Allowed: Z; someone
//  Z has delegated quotation approvals to; someone above Z in Z's reporting line. Nobody else — not a
//  colleague at Z's level without a delegation, not the Master Admin, never the person who prepared it.
//  (Once its quotation has gone for approval nobody may reopen it — pc_quote_lock_reason.)
function pc_last_approval($h) {
    $steps = pc_steps((int)$h['id']); $last = null;
    //  The one who signed last: top management when it is in the chain (it signs last — 14 Nov 2026),
    //  otherwise the highest level.
    $lastL = pc_last_levels((int)$h['id']);
    $rank = fn($st) => [in_array((int)$st['level'], $lastL, true) ? 1 : 0, (int)$st['level']];
    foreach ($steps as $st) if ($st['status'] === 'APPROVED' && (!$last || $rank($st) >= $rank($last))) $last = $st;
    //  Approved before levels were kept: the one named as having approved it.
    if (!$last && trim((string)($h['approved_by'] ?? '')) !== '') $last = ['level' => 0, 'acted_by' => (string)$h['approved_by'], 'acted_by_id' => 0, 'status' => 'APPROVED'];
    if (!$last) return null;
    $uid = (int)($last['acted_by_id'] ?? 0);
    if (!$uid && trim((string)$last['acted_by']) !== '')               // signed before ids were kept: find by name
        foreach (ops_all("SELECT * FROM users WHERE is_active=1") ?: [] as $u) if (user_name($u) === (string)$last['acted_by']) { $uid = (int)$u['id']; break; }
    return ['step' => $last, 'user_id' => $uid];
}
function pc_reopeners($h) {
    $out = [];                                                          // user id => why
    $la = pc_last_approval($h); if (!$la) return $out;
    $author = (int)($h['created_by_user_id'] ?? 0);
    if ($la['user_id']) $out[$la['user_id']] = 'gave the highest approval';
    if ($la['user_id'] && function_exists('appr_delegates_of'))
        foreach (appr_delegates_of($la['user_id'], 'QUOTE', $h['office_id'] ?? null) as $d) $out[(int)$d] = $out[(int)$d] ?? 'covering for them';
    if ($la['user_id'] && function_exists('reporting_chain'))
        foreach (reporting_chain($la['user_id']) as $m) if (!empty($m['user_id'])) $out[(int)$m['user_id']] = $out[(int)$m['user_id']] ?? 'above them';
    unset($out[$author]);
    return $out;
}
function pc_can_reopen_approved($h) {
    if ((string)($h['status'] ?? '') !== 'APPROVED') return true;
    $me = (int)(current_user()['id'] ?? 0);
    if (!$me || $me === (int)($h['created_by_user_id'] ?? 0)) return false;
    return isset(pc_reopeners($h)[$me]);                                 // no exception for the Master Admin (14 Nov 2026)
}
function pc_reopen_who_words($h) {
    $la = pc_last_approval($h);
    $name = $la && $la['user_id'] ? user_name(ops_one("SELECT * FROM users WHERE id=?", [$la['user_id']]) ?: []) : ($la['step']['acted_by'] ?? 'the last approver');
    return 'Only ' . ($name ?: 'the highest-level approver') . ', who gave the highest approval, may reopen an approved costing — or, when they are away, the person they delegated their approvals to, or someone above them. Nobody else, including the person who prepared it.';
}
//  SENT BACK — who is told (owner, 14 Nov 2026: "If Z rejects then it shall also open as a draft and
//  notification shall be sent to the Y"; "Dashboard and email"). The preparer, to revise it, and every
//  approver who had already signed this round, because it will come back to them.
function pc_sendback_people($h) {
    $ids = [];
    if (!empty($h['created_by_user_id'])) $ids[(int)$h['created_by_user_id']] = 'prepared it';
    foreach (pc_steps((int)$h['id']) as $st) if ($st['status'] === 'APPROVED') {
        $uid = (int)($st['acted_by_id'] ?? 0);
        if (!$uid) foreach (ops_all("SELECT * FROM users WHERE is_active=1") ?: [] as $u) if (user_name($u) === (string)$st['acted_by']) { $uid = (int)$u['id']; break; }
        if ($uid) $ids[$uid] = $ids[$uid] ?? 'approved level ' . (int)$st['level'];
    }
    return $ids;
}
//  Dashboard: costings sent back that are mine to revise, or that I had approved (until resubmitted).
function pc_sent_back_for_me() {
    if (!pc_modules_live()) return ['revise' => [], 'approved' => []];
    $me = (int)(current_user()['id'] ?? 0); $out = ['revise' => [], 'approved' => []];
    if (!$me) return $out;
    foreach (ops_all("SELECT * FROM project_costings WHERE status='REJECTED' ORDER BY updated_at DESC LIMIT 200") ?: [] as $h) {
        if ((int)($h['created_by_user_id'] ?? 0) === $me) { $out['revise'][] = $h; continue; }
        if (isset(pc_sendback_people($h)[$me])) $out['approved'][] = $h;
    }
    return $out;
}

// Costings waiting at a level the person signed in may sign (for Approvals).
function pc_waiting_on_me() {
    if (!pc_modules_live()) return [];
    pc_migrate();
    $out = [];
    foreach (ops_all("SELECT * FROM project_costings WHERE status='SUBMITTED' ORDER BY updated_at DESC LIMIT 300") ?: [] as $h)
        if (pc_can_act($h)) $out[] = $h;
    return $out;
}

// How a costing may move — `docs/03-object-lifecycles.md` §Project costing.
// Returns '' when allowed, else the sentence that says why not.
function pc_transition_problem($h, $route) {
    $st = (string)($h['status'] ?? 'DRAFT');
    switch ($route) {
        case 'project-costing-submit':
            if (!in_array($st, ['DRAFT', 'REJECTED'], true)) return 'Only a draft or a sent-back costing can be submitted.';
            if (!pc_lines((int)$h['id'])) return 'Add at least one role before submitting.';
            return '';
        case 'project-costing-approve':
            if ($st !== 'SUBMITTED') return 'Only a submitted costing can be approved — this one is ' . strtolower(PC_STATUS[$st] ?? $st) . '.';
            if (pc_is_author($h)) return 'You prepared this costing, so someone else must approve it.';
            if (!pc_can_act($h)) return 'This costing is waiting for someone else at its current approval level.';
            return '';
        case 'project-costing-reject':
            if ($st !== 'SUBMITTED') return 'Only a submitted costing can be sent back.';
            if (!pc_can_act($h)) return 'Only an approver at its current level can send it back.';
            if (trim((string)($_POST['reject_note'] ?? '')) === '') return 'Say why it is being sent back, so its author knows what to change.';
            return '';
        case 'project-costing-reopen':
            if ($st === 'DRAFT') return 'This costing is already a draft.';
            if (($why = pc_quote_lock_reason($h)) !== '') return 'Not reopened — ' . $why;
            return '';
    }
    return '';
}

// ---- Reads -----------------------------------------------------------------
function pc_get($id) { pc_migrate(); return ops_one("SELECT * FROM project_costings WHERE id=?", [(int)$id]) ?: null; }
function pc_lines($id) {
    pc_migrate();
    return ops_all("SELECT * FROM project_costing_lines WHERE costing_id=? ORDER BY seq, id", [(int)$id]) ?: [];
}
function pc_all($limit = 200, array $f = []) {
    pc_migrate();
    // M16 (product decision, Option B) — costings follow BRANCH SCOPE.
    //
    // A costing carries day rates, overheads, contingency, negotiation margin and
    // expected revenue: the commercially sensitive numbers. Until now this list
    // applied no scope at all, so every holder of the costing permission saw every
    // branch's margins. The business decision is that they should not, so the
    // register is scoped the same way leads, complaints and receipts are — by
    // office, with an UNASSIGNED costing still visible to everyone so that work
    // nobody has filed to a branch does not disappear.
    [$sw, $sa] = function_exists('scope_office_clause') ? scope_office_clause('c.office_id') : ['1=1', []];
    // MOD-REP (owner, 9 Nov 2026) — "if we unlink the costing from the quotation
    // it is lost". It never was deleted; the register simply gave no way to find
    // it. It can now be searched, and narrowed to the costings on no quotation.
    $q = trim((string)($f['q'] ?? ''));
    if ($q !== '') {
        $sw .= " AND (c.code LIKE ? OR c.title LIKE ? OR COALESCE(p.display_name,p.legal_name,'') LIKE ? OR COALESCE(qq.quote_no,'') LIKE ?)";
        $like = '%' . $q . '%'; array_push($sa, $like, $like, $like, $like);
    }
    if (($f['link'] ?? '') === 'none') $sw .= " AND COALESCE(c.quote_id,0)=0";
    //  One status, e.g. the dashboard's "costings sent back" (14 Nov 2026).
    if (isset(PC_STATUS[(string)($f['status'] ?? '')])) { $sw .= " AND c.status=?"; $sa[] = (string)$f['status']; }
    return ops_all("SELECT c.*, COALESCE(p.display_name,p.legal_name) client_name, qq.quote_no, qq.rev quote_rev
                    FROM project_costings c LEFT JOIN business_partners p ON p.id=c.client_id
                    LEFT JOIN quotations qq ON qq.id=c.quote_id
                    WHERE $sw
                    ORDER BY c.id DESC LIMIT " . (int)$limit, $sa) ?: [];
}
// The costing linked to a given quotation / opportunity (or null).
// A quotation's costing is the one linked to ANY of its revisions: a revision is
// the same quotation re-priced, so revising it must not make its costing vanish
// from the panel (the approval check already looked across revisions).
function pc_for_quote($qid) {
    pc_migrate(); if (!$qid) return null;
    $base = (int)(ops_val("SELECT COALESCE(NULLIF(parent_id,0), id) FROM quotations WHERE id=?", [(int)$qid]) ?: (int)$qid);
    return ops_one("SELECT * FROM project_costings WHERE quote_id IN (SELECT id FROM quotations WHERE id=? OR parent_id=?) OR quote_id=? ORDER BY id DESC LIMIT 1", [$base, $base, (int)$qid]) ?: null;
}
function pc_for_opportunity($oid) { pc_migrate(); return $oid ? (ops_one("SELECT * FROM project_costings WHERE opportunity_id=? ORDER BY id DESC LIMIT 1", [(int)$oid]) ?: null) : null; }

// Module 20 — the bid estimate behind a CONTRACT (a boss number). A boss number
// IS the contract number (created from the winning quotation), so the estimate is
// found by matching the boss number to the contract number carried on the quote
// the costing is linked to. Derived on read — no stored column, works for existing
// data — and prefers the APPROVED costing, then the latest. Null when a contract
// was won without a pre-award costing (a direct win, or legacy).
function pc_for_boss($bossId) {
    pc_migrate();
    $bossId = (int)$bossId; if (!$bossId) return null;
    $boss = ops_one("SELECT boss_number, client_id FROM boss_numbers WHERE id=?", [$bossId]);
    $num = trim((string)($boss['boss_number'] ?? ''));
    if ($num === '') return null;
    return ops_one(
        "SELECT pc.* FROM project_costings pc
         JOIN quotations q ON q.id = pc.quote_id
         WHERE q.contract_number = ?
         ORDER BY (pc.status='APPROVED') DESC, pc.id DESC LIMIT 1", [$num]) ?: null;
}

// Module 20 — Estimated (the bid) vs Actual (the delivered contract), side by
// side. Reuses the ONE canonical actuals engine (boss_profit) and the estimate's
// own rollup (exp_*); it invents no new margin number — variance is subtraction.
// Null when no bid estimate is linked to the contract.
function pc_estimate_vs_actual($bossId) {
    $pc = pc_for_boss($bossId);
    if (!$pc || !function_exists('boss_profit')) return null;
    $act = boss_profit((int)$bossId);
    $estRev = (float)($pc['exp_revenue'] ?? 0);
    $estCost = (float)($pc['exp_cost'] ?? 0);
    $estProfit = (float)($pc['exp_profit'] ?? ($estRev - $estCost));
    $estPct = $estRev > 0 ? round($estProfit / $estRev * 100, 1) : null;
    $actRev = (float)($act['revenue'] ?? 0);
    $actProfit = (float)($act['margin'] ?? 0);
    $actPct = $act['pct'] ?? null;
    return [
        'costing' => $pc,
        'est' => ['revenue' => $estRev, 'cost' => $estCost, 'profit' => $estProfit, 'pct' => $estPct],
        'act' => ['revenue' => $actRev, 'cost' => round($actRev - $actProfit, 2), 'profit' => $actProfit, 'pct' => $actPct],
        'var' => ['profit' => round($actProfit - $estProfit, 2),
                  'pct' => ($actPct !== null && $estPct !== null) ? round($actPct - $estPct, 1) : null],
    ];
}
// Costings not yet linked to any quote/opportunity — the "attach existing" list.
// $for 'quote': every costing on no quotation (one still tagged to a deal may be
// attached to that deal's quotation); 'opportunity': every costing on no deal.
// The same client's costings come first; branch scope as the register.
function pc_unlinked($limit = 100, $for = 'quote', $clientId = 0) {
    pc_migrate();
    [$sw, $sa] = function_exists('scope_office_clause') ? scope_office_clause('c.office_id') : ['1=1', []];
    $col = $for === 'opportunity' ? 'opportunity_id' : 'quote_id';
    array_unshift($sa, (int)$clientId);
    return ops_all("SELECT c.id, c.code, c.title, c.exp_revenue, c.status, COALESCE(p.display_name,p.legal_name) client_name
                    FROM project_costings c LEFT JOIN business_partners p ON p.id=c.client_id
                    WHERE COALESCE(c.$col,0)=0 AND $sw
                    ORDER BY (COALESCE(c.client_id,0)=?) DESC, c.id DESC LIMIT " . (int)$limit, $sa) ?: [];
}

// ---- The maths -------------------------------------------------------------
// One line's numbers, given the header (for the loading %s and basis).
//  A ROLE'S OWN BASIS (owner, 14 Nov 2026: "Basis shall be per role — long term deputation, man-day
//  deputation or short term deputation"). Blank on roles saved before: they follow the costing's default.
function pc_line_basis($line, $header) {
    $b = strtoupper((string)($line['basis'] ?? ''));
    if (isset(PC_BASES[$b])) return $b;
    $d = strtoupper((string)($header['basis'] ?? 'LONG'));
    return isset(PC_BASES[$d]) ? $d : 'LONG';
}
//  The costing as one role sees it — its own basis in place of the default.
function pc_hl($header, $line) { $header['basis'] = pc_line_basis($line, $header); return $header; }
function pc_basis_words($b) {
    return ['LONG' => ['per man-month', 'Man-months', '/man-month', 'MONTH'], 'DAILY' => ['per man-day', 'Man-days', '/man-day', 'DAY'],
            'FIXED' => ['per person', 'Units', '/lump', 'MONTH']][$b] ?? ['per man-month', 'Man-months', '/man-month', 'MONTH'];
}
function pc_line_calc($line, $header) {
    $basis = pc_line_basis($line, $header);
    $ev = null;
    if (trim((string)($line['spec'] ?? '')) !== '' && function_exists('ch_evaluate')) {
        // A role built from flexible heads: worked out by the heads engine, in
        // the sheet's own unit (per man-month, or per man-day on a daily sheet).
        $sp = ch_spec_of($line, $basis);
        $ev = ch_evaluate($sp['items'], ch_unit_for_basis($basis), $sp['dpm']);
        $heads = $ev['heads']; $direct = (float)$ev['direct']; $labels = $ev['labels'];
        $pay = (float)$ev['pay']; $oneoffPer = (float)$ev['once'];
    } else {
        $heads = json_decode((string)($line['heads'] ?? ''), true);
        if (!is_array($heads)) $heads = [];
        $direct = 0.0; foreach ($heads as $v) $direct += (float)$v;
        $names = pc_heads(); $labels = [];
        foreach ($heads as $k => $v) $labels[$k] = $names[$k] ?? $k;
        $pay = (float)($heads['PERSONNEL'] ?? 0); $oneoffPer = (float)($line['oneoff'] ?? 0);
    }

    $load = (float)($header['overhead_pct'] ?? 0) + (float)($header['insurance_pct'] ?? 0)
          + (float)($header['baddebt_pct'] ?? 0) + (float)($header['contingency_pct'] ?? 0);
    // Loadings can be recovered either as a % of the direct COST (the standard
    // build-up) or as a % of the SELL RATE (the client's own sheet: "overhead @
    // 8%" of the man-month rate). The base is set on the header.
    $onRate = strtoupper((string)($header['load_on'] ?? 'COST')) === 'RATE';
    $tm = (float)($line['target_margin'] ?? 0);
    $rate = (float)($line['rate_manual'] ?? 0);
    if ($onRate) {
        if ($rate <= 0) {
            $denom = 1 - $tm / 100 - $load / 100;
            $rate = ($tm > 0 && $denom > 0) ? $direct / $denom : $direct;
        }
        $loaded = $direct + $rate * $load / 100;         // cost = direct + loadings on the rate
    } else {
        $loaded = $direct * (1 + $load / 100);
        if ($rate <= 0) $rate = ($tm > 0 && $tm < 100) ? $loaded / (1 - $tm / 100) : $loaded;
    }
    $neg = (float)($header['negotiation_pct'] ?? 0);
    //  The rate the client is quoted is a figure in paise (as on the quotation line),
    //  so the revenue is that rate × the quantity — a fixed rate of ₹50,000 stays
    //  ₹50,000 and 10 man-months are ₹5,00,000, not ₹5,00,000.03 (test book SALA-058).
    $proposed = round($rate * (1 + $neg / 100), 2);

    $boq = max(0, (float)($line['boq_qty'] ?? 0));
    // The one-time cost is per person (the form always said so): it counts once
    // for each of the role's people.
    $oneoff = $oneoffPer * max(1, (int)($line['headcount'] ?? 1));
    if ($basis === 'FIXED') { $qty = 1; $revenue = $proposed; $cost = $loaded + $oneoff; }
    else                    { $qty = $boq; $revenue = $proposed * $qty; $cost = $loaded * $qty + $oneoff; }
    $profit = $revenue - $cost;
    $margin = $revenue > 0 ? $profit / $revenue * 100 : 0;

    return ['direct' => round($direct, 2), 'loaded' => round($loaded, 2),
            'rate' => round($rate, 2), 'proposed' => round($proposed, 2),
            'qty' => $qty, 'oneoff' => round($oneoffPer, 2), 'oneoff_total' => round($oneoff, 2),
            'revenue' => round($revenue, 2), 'cost' => round($cost, 2),
            'profit' => round($profit, 2), 'margin' => round($margin, 2), 'heads' => $heads,
            // What the person is paid (the salary heads) — the requisition's wage
            // and, later, what a hired candidate's actual pay is compared with.
            'pay' => round($pay, 2), 'labels' => $labels, 'eval' => $ev];
}

//  MARGIN OUTSIDE THE BAND (owner, 14 Nov 2026: "it must show the warning for both high and low
//  margin than required. That shall be above + or - 10% … what is set").
//  "What is set" = the role's target margin. The role's margin is read at its price BEFORE the
//  negotiation padding — the padding is there to be given away, so counting it would flag every role
//  on a costing with a large padding. The gap is in percentage points: a 20% target warns below 10%
//  and above 30%. A warning only — it never stops a save or a submission. No target set = no check.
const PC_MARGIN_BAND = 10;
function pc_margin_check($line, $header, $c = null) {
    $tm = (float)($line['target_margin'] ?? 0);
    if ($tm <= 0) return null;
    $c = $c ?: pc_line_calc($line, $header);
    $baseRev = pc_line_basis($line, $header) === 'FIXED' ? (float)$c['rate'] : (float)$c['rate'] * (float)$c['qty'];
    if ($baseRev <= 0) return null;
    $m = round(($baseRev - (float)$c['cost']) / $baseRev * 100, 2);
    $gap = round($m - $tm, 2);
    if (abs($gap) <= PC_MARGIN_BAND + 0.005) return null;
    $p = fn($v) => rtrim(rtrim(nf($v, 1), '0'), '.') . '%';
    $side = $gap > 0 ? 'HIGH' : 'LOW';
    return ['side' => $side, 'margin' => $m, 'target' => $tm, 'gap' => $gap,
            'words' => ($side === 'HIGH' ? 'Margin too high: ' : 'Margin too low: ') . $p($m) . ' against the ' . $p($tm) . ' set — '
                     . rtrim(rtrim(nf(abs($gap), 1), '0'), '.') . ' points ' . ($side === 'HIGH' ? 'above' : 'below')
                     . ' (allowed: ' . $p(max(0, $tm - PC_MARGIN_BAND)) . ' to ' . $p($tm + PC_MARGIN_BAND) . ', before negotiation padding).'];
}
//  Every role on the costing that is outside the band: [[role_label, check], …]
function pc_margin_flags($h, $lines = null) {
    $out = [];
    foreach (($lines ?? pc_lines((int)$h['id'])) as $ln) {
        $k = pc_margin_check($ln, $h);
        if ($k) $out[] = ['role' => (string)$ln['role_label'], 'line_id' => (int)($ln['id'] ?? 0), 'check' => $k];
    }
    return $out;
}

// Project rollup: totals + per-head totals across every line.
function pc_rollup($id) {
    $h = pc_get($id); if (!$h) return null;
    $lines = pc_lines($id);
    $tot = ['revenue' => 0, 'cost' => 0, 'profit' => 0, 'direct' => 0, 'oneoff' => 0, 'lines' => 0];
    $byHead = []; $labels = [];
    foreach ($lines as $ln) {
        $c = pc_line_calc($ln, $h);
        $tot['revenue'] += $c['revenue']; $tot['cost'] += $c['cost']; $tot['profit'] += $c['profit'];
        $tot['direct'] += $c['direct']; $tot['oneoff'] += $c['oneoff_total']; $tot['lines']++;
        foreach ($c['heads'] as $k => $v) $byHead[$k] = ($byHead[$k] ?? 0) + (float)$v;
        foreach ($c['labels'] as $k => $l) if (!isset($labels[$k])) $labels[$k] = $l;
    }
    $tot['margin'] = $tot['revenue'] > 0 ? round($tot['profit'] / $tot['revenue'] * 100, 2) : 0;
    // A head's column name: the role's own name for it, else the catalogue's.
    $labels += pc_heads();
    return ['header' => $h, 'lines' => $lines, 'totals' => $tot, 'by_head' => $byHead, 'labels' => $labels];
}

// Recompute and store the header's headline figures (for lists / links).
function pc_restamp($id) {
    $r = pc_rollup($id); if (!$r) return;
    // Keep each flexible role's stored amounts in step with its heads (a change
    // of basis turns per-month figures into per-day ones), for older readers.
    foreach ($r['lines'] as $ln) {
        if (trim((string)($ln['spec'] ?? '')) === '') continue;
        $c = pc_line_calc($ln, $r['header']);
        try { db()->prepare("UPDATE project_costing_lines SET heads=?, oneoff=? WHERE id=?")
                  ->execute([json_encode($c['heads'], JSON_UNESCAPED_UNICODE), $c['oneoff'], (int)$ln['id']]); } catch (Throwable $e) {}
    }
    try {
        db()->prepare("UPDATE project_costings SET exp_revenue=?, exp_cost=?, exp_profit=?, updated_at=? WHERE id=?")
            ->execute([$r['totals']['revenue'], $r['totals']['cost'], $r['totals']['profit'], date('c'), (int)$id]);
    } catch (Throwable $e) {}
}

// A locked (submitted/approved) sheet is read-only until sent back to draft.
function pc_locked($h) {
    return in_array((string)($h['status'] ?? 'DRAFT'), ['SUBMITTED', 'APPROVED'], true)
        || pc_quote_lock_reason($h) !== '';          // its quotation has gone for approval or beyond (14 Nov 2026)
}

// Basis → the unit word a quote line / requirement uses.
function pc_unit($basis) { return $basis === 'DAILY' ? 'MANDAY' : ($basis === 'FIXED' ? 'LOT' : 'MANMONTH'); }
function pc_req_basis($basis) { return $basis === 'DAILY' ? 'MANDAY' : ($basis === 'FIXED' ? 'FIXED' : 'MONTHLY'); }

// A costing started FROM a quotation begins with that quotation's man-month (or
// man-day) lines: the same description, quantity and — as the fixed sell rate —
// the price already quoted, with no negotiation buffer on top. The person then
// adds each role's cost heads and sees the real margin AT THAT PRICE (owner, test
// book MOD-SAL: "I have provided 1,20,000 per man-month in the quotation … I got
// rate as 1,23,418 which is not as per the quotation"). An empty costing used to
// work out its own rate from cost + target margin, and its own quantity.
// Returns the number of lines copied.
function pc_seed_from_quote($costingId, $quoteId) {
    $costingId = (int)$costingId; $quoteId = (int)$quoteId;
    if (!$costingId || !$quoteId) return 0;
    if ((int)ops_val("SELECT COUNT(*) FROM project_costing_lines WHERE costing_id=?", [$costingId])) return 0;   // never over a costing already filled
    $ql = ops_all("SELECT description, qty, unit, rate FROM quote_lines WHERE quote_id=? ORDER BY line_no, id", [$quoteId]) ?: [];
    $units = array_map(fn($l) => strtoupper((string)$l['unit']), $ql);
    $unit = in_array('MANMONTH', $units, true) ? 'MANMONTH' : (in_array('MANDAY', $units, true) ? 'MANDAY' : '');
    if ($unit === '') return 0;
    db()->prepare("UPDATE project_costings SET basis=?, negotiation_pct=0, updated_at=? WHERE id=?")
        ->execute([$unit === 'MANDAY' ? 'DAILY' : 'LONG', date('c'), $costingId]);
    $ins = db()->prepare("INSERT INTO project_costing_lines (costing_id,seq,group_label,role_label,heads,boq_qty,target_margin,rate_manual,oneoff,created_at) VALUES (?,?,'',?,'{}',?,0,?,0,?)");
    $n = 0;
    foreach ($ql as $l) {
        if (strtoupper((string)$l['unit']) !== $unit) continue;
        $ins->execute([$costingId, ++$n, mb_substr(trim((string)$l['description']) ?: 'Role', 0, 160), (float)$l['qty'], (float)$l['rate'], date('c')]);
    }
    if ($n) pc_restamp($costingId);
    return $n;
}

// Draft a quotation from a costing: one quote line per role, priced at the
// proposed rate × BOQ. Links the quote back to the costing. Returns ['id','no'].
//  The quotation lines a costing prices: one per role, in the role's own unit, at its quoted rate.
//  One answer for "Create quotation" and for the quote screen's "Take the costing's prices".
function pc_quote_line_rows($h, $lines = null) {
    $out = [];
    foreach (($lines ?? pc_lines((int)$h['id'])) as $ln) {
        $c = pc_line_calc($ln, $h);
        $lb = pc_line_basis($ln, $h);                       // each role in its own unit (14 Nov 2026)
        $out[] = ['desc' => trim(((string)$ln['group_label'] !== '' ? $ln['group_label'] . ' — ' : '') . (string)$ln['role_label']),
                  'qty' => ($lb === 'FIXED' ? 1 : (float)$ln['boq_qty']), 'unit' => pc_unit($lb),
                  'rate' => $c['proposed'], 'amount' => $c['revenue']];
    }
    return $out;
}
function pc_make_quote($roll) {
    $h = $roll['header']; $lines = $roll['lines'];
    if (empty($lines)) return ['err' => 'Add at least one role first.'];
    //  DC-08 (owner, 12 Dec 2026): a costing turns into a quotation only for a client this person
    //  may quote — never another office's client.
    if ((int)($h['client_id'] ?? 0) && function_exists('crm_client_quote_problem') && ($cp = crm_client_quote_problem((int)$h['client_id'])) !== '') return ['err' => $cp];
    try {
        $no = ops_next_code('quotations', 'quote_no', 'Q');
        $sub = 0;
        foreach ($lines as $ln) { $c = pc_line_calc($ln, $h); $sub += $c['revenue']; }
        $gstPct = 18; $gst = round($sub * $gstPct / 100, 2); $total = $sub + $gst;
        //  The customer's name: the master's, else the name typed on the enquiry or lead this costing
        //  was made for — a typed (not yet registered) customer is carried, not dropped (SALA-064).
        $cname = (int)$h['client_id'] ? (string)ops_val("SELECT COALESCE(NULLIF(display_name,''),legal_name) FROM business_partners WHERE id=?", [(int)$h['client_id']]) : '';
        if ($cname === '' && !empty($h['inquiry_id'])) $cname = (string)ops_val("SELECT client_name FROM crm_inquiries WHERE id=?", [(int)$h['inquiry_id']]);
        if ($cname === '' && !empty($h['lead_id'])) $cname = (string)ops_val("SELECT company_name FROM leads WHERE id=?", [(int)$h['lead_id']]);
        db()->prepare("INSERT INTO quotations (quote_no,rev,is_current,client_id,client_name,office_id,subject,site_location,
                        currency,validity_days,subtotal,gst_pct,gst_amount,total_amount,status,owner_id,created_by,created_at)
                       VALUES (?,0,1,?,?,?,?,?, 'INR',30,?,?,?,?, 'DRAFT',?,?,?)")
            ->execute([$no, (int)$h['client_id'] ?: null, $cname,
                (int)$h['office_id'] ?: null, (string)$h['title'], (string)$h['site'],
                $sub, $gstPct, $gst, $total, (int)(current_user()['id'] ?? 0) ?: null, user_name(current_user()), date('c')]);
        $qid = (int)db()->lastInsertId();
        if (function_exists('crm_quote_seed_terms')) crm_quote_seed_terms($qid);
        $n = 0;
        foreach (pc_quote_line_rows($h, $lines) as $r) {
            $n++;
            db()->prepare("INSERT INTO quote_lines (quote_id,line_no,description,order_type,qty,unit,rate,amount)
                           VALUES (?,?,?, 'LINE', ?,?,?,?)")
                ->execute([$qid, $n, $r['desc'], $r['qty'], $r['unit'], $r['rate'], $r['amount']]);
        }
        db()->prepare("UPDATE project_costings SET quote_id=? WHERE id=?")->execute([$qid, (int)$h['id']]);
        // The quotation belongs to the same enquiry, lead and business unit as
        // the costing it was made from — and is worked by its preparer.
        db()->prepare("UPDATE quotations SET inquiry_id=?, lead_id=?, sbu=? WHERE id=?")
            ->execute([(int)($h['inquiry_id'] ?? 0) ?: null, (int)($h['lead_id'] ?? 0) ?: null, (string)($h['sbu'] ?? ''), $qid]);
        if (function_exists('crm_log_created')) crm_log_created($qid, 'from costing ' . $h['code']);
        return ['id' => $qid, 'no' => $no];
    } catch (Throwable $e) { return ['err' => $e->getMessage()]; }
}

// ============================================================================
//  REVISE, OR A NEW QUOTATION? (owner, 15 Nov 2026: "Create quotation should ask revise or new",
//  and look at the same client too.) A costing made after a quotation already went out for the same
//  job used to make a SECOND quotation — two live offers for one job. "Create quotation" now offers
//  the live quotations of the same enquiry, lead or deal first, then the client's other live ones
//  (which may be another job), and the person chooses: revise one of them, or a separate quotation.
//  Live = its current revision is not won or lost.
// ============================================================================
const PC_LIVE_QUOTE_STATES = ['DRAFT', 'PENDING_APPROVAL', 'APPROVED', 'SENT', 'EXPIRED', 'REJECTED'];
function pc_quote_candidates(array $h) {
    $ph = implode(',', array_fill(0, count(PC_LIVE_QUOTE_STATES), '?'));
    [$sw, $sa] = function_exists('scope_office_clause') ? scope_office_clause('q.office_id') : ['1=1', []];
    $sql = "SELECT q.id, q.quote_no, q.rev, q.status, q.subtotal, q.total_amount, q.inquiry_id, q.lead_id, q.client_id, q.client_name, q.subject
            FROM quotations q WHERE q.is_current=1 AND q.status IN ($ph) AND $sw";
    $args = array_merge(PC_LIVE_QUOTE_STATES, $sa);
    $out = [];
    $add = function ($rows, $match) use (&$out) {
        foreach ($rows ?: [] as $r) if (!isset($out[(int)$r['id']])) { $r['match'] = $match; $out[(int)$r['id']] = $r; }
    };
    try {
        if (!empty($h['inquiry_id'])) $add(ops_all($sql . " AND q.inquiry_id=? ORDER BY q.id DESC", array_merge($args, [(int)$h['inquiry_id']])), 'inquiry');
        if (!empty($h['lead_id']))    $add(ops_all($sql . " AND q.lead_id=? ORDER BY q.id DESC", array_merge($args, [(int)$h['lead_id']])), 'lead');
        if (!empty($h['opportunity_id']) && function_exists('opp_quotes')) {
            $ids = array_values(array_filter(array_map(fn($r) => (int)($r['id'] ?? 0), opp_quotes((int)$h['opportunity_id']) ?: [])));
            if ($ids) $add(ops_all($sql . " AND q.quote_no IN (SELECT quote_no FROM quotations WHERE id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")) ORDER BY q.id DESC",
                                   array_merge($args, $ids)), 'deal');
        }
        if (!empty($h['client_id'])) $add(ops_all($sql . " AND q.client_id=? ORDER BY q.id DESC LIMIT 20", array_merge($args, [(int)$h['client_id']])), 'client');
    } catch (Throwable $e) {}
    return array_values($out);
}
//  How a candidate is described next to its choice.
function pc_candidate_words(array $c) {
    $st = function_exists('lk_options_or') && defined('QUOTE_STATUS') ? (lk_options_or('quote_status', QUOTE_STATUS)[$c['status']] ?? $c['status']) : $c['status'];
    $why = ['inquiry' => 'same enquiry', 'lead' => 'same lead', 'deal' => 'same deal', 'client' => 'same client — check it is the same job'][$c['match']] ?? '';
    return $c['quote_no'] . ' revision ' . (int)$c['rev'] . ' · ' . $st . ' · ' . (function_exists('fmoney') ? fmoney((float)$c['subtotal']) : nf((float)$c['subtotal'])) . ' before tax'
         . (trim((string)$c['subject']) !== '' ? ' · ' . $c['subject'] : '') . ' (' . $why . ')';
}
//  "Revise Q-…": the next revision of that quotation, priced by this costing — one line per role at its
//  rate and quantity, in its own unit. A role whose name matches a line of the quotation keeps that
//  line's site and settings. Lines that are not manpower (travel, consumables …) are kept as they were;
//  manpower lines the costing no longer has are dropped — the earlier revision keeps them, in the history.
//  The costing is linked to the new revision; the earlier revision and its costing stay as they were.
function pc_revise_quote_from_costing(array $roll, array $q) {
    $h = $roll['header']; $pdo = db();
    $made = crm_quote_make_revision($q, 'Re-priced from costing ' . $h['code'] . ' (' . count($roll['lines']) . ' role' . (count($roll['lines']) === 1 ? '' : 's')
          . ') — chosen instead of a separate ' . Tl('quote'));
    $nid = (int)$made['id'];
    $byName = [];
    foreach ($made['lines'] as $l) $byName[mb_strtolower(trim((string)$l['description']))] = $l;
    $carryCols = $made['lines'] ? array_values(array_diff(array_keys($made['lines'][0]), ['id', 'quote_id', 'line_no', 'description', 'qty', 'unit', 'rate', 'amount'])) : [];
    $rows = pc_quote_line_rows($h, $roll['lines']);
    $roleNames = array_map(fn($r) => mb_strtolower(trim($r['desc'])), $rows);
    $kept = [];
    foreach ($made['lines'] as $l)
        if (!in_array(mb_strtolower(trim((string)$l['description'])), $roleNames, true) && !in_array(strtoupper((string)$l['unit']), ['MANMONTH', 'MANDAY', 'LOT'], true)) $kept[] = $l;
    $dropped = count($made['lines']) - count($kept) - count(array_filter($rows, fn($r) => isset($byName[mb_strtolower(trim($r['desc']))])));
    $pdo->prepare("DELETE FROM quote_lines WHERE quote_id=?")->execute([$nid]);
    $n = 0; $matched = 0;
    $put = function (array $c) use ($pdo) {
        $cols = array_keys($c);
        $pdo->prepare("INSERT INTO quote_lines (" . implode(',', $cols) . ") VALUES (" . implode(',', array_fill(0, count($cols), '?')) . ")")->execute(array_values($c));
    };
    foreach ($rows as $r) {
        $c = ['quote_id' => $nid, 'line_no' => ++$n, 'description' => $r['desc'], 'qty' => $r['qty'], 'unit' => $r['unit'], 'rate' => $r['rate'], 'amount' => $r['amount']];
        $src = $byName[mb_strtolower(trim($r['desc']))] ?? null;
        if ($src) {
            $matched++;
            foreach ($carryCols as $k) {
                $v = $src[$k];
                if ($k === 'location_id' && $v !== null) $v = $made['locmap'][(int)$v] ?? null;   // the new revision's copy of the site
                $c[$k] = $v;
            }
        }
        if (empty($c['order_type'])) $c['order_type'] = 'LINE';
        $put($c);
    }
    foreach ($kept as $l) {
        $c = ['quote_id' => $nid, 'line_no' => ++$n];
        foreach (array_diff(array_keys($l), ['id', 'quote_id', 'line_no']) as $k) {
            $v = $l[$k];
            if ($k === 'location_id' && $v !== null) $v = $made['locmap'][(int)$v] ?? null;
            $c[$k] = $v;
        }
        $put($c);
    }
    crm_quote_recalc($nid);
    $pdo->prepare("UPDATE project_costings SET quote_id=?, updated_at=? WHERE id=?")->execute([$nid, date('c'), (int)$h['id']]);
    $me = user_name(current_user());
    crm_log_change($nid, 'Priced from costing ' . $h['code'] . ' by ' . $me . ': ' . count($rows) . ' line' . (count($rows) === 1 ? '' : 's') . ' at the costing\'s rates'
        . ($matched ? ' (' . $matched . ' kept their site and settings)' : '')
        . ($kept ? '; ' . count($kept) . ' other line' . (count($kept) === 1 ? '' : 's') . ' kept as before' : '')
        . ($dropped > 0 ? '; ' . $dropped . ' manpower line' . ($dropped === 1 ? '' : 's') . ' of the earlier revision not in this costing' : '')
        . '. The earlier revision and its costing stay as they were.');
    pc_trail((int)$h['id'], 'Priced ' . $q['quote_no'] . ' revision ' . (int)$made['rev'] . ' — chosen by ' . $me . ' instead of a separate ' . Tl('quote'));
    return ['id' => $nid, 'no' => (string)$q['quote_no'], 'rev' => (int)$made['rev'], 'kept' => count($kept)];
}

// Create a recruitment requirement from one role line. Carries the per-person
// economics (loaded cost, proposed rate, target margin); headcount/duration are
// left for the recruiter to set. Returns ['id','code'].
// ---------------------------------------------------------------------------
//  FROM A WON COSTING TO RECRUITMENT (owner, 9 Nov 2026)
//
//  "if quote is won or accepted by client then only the hiring request or
//  requisition button shall be shown" — and the request then goes through the
//  existing hiring-request approvals. So recruitment can start from a costing
//  only when (1) the costing is APPROVED and (2) a revision of its quotation is
//  ACCEPTED by the client. Each role asks for its own number of people, never
//  more than were costed, and carries the costing's budget into recruitment.
// ---------------------------------------------------------------------------

// The accepted revision of the costing's quotation, or null.
function pc_accepted_quote($h) {
    $qid = (int)($h['quote_id'] ?? 0); if (!$qid) return null;
    $q = ops_one("SELECT id, parent_id FROM quotations WHERE id=?", [$qid]); if (!$q) return null;
    $base = (int)($q['parent_id'] ?? 0) ?: (int)$q['id'];
    return ops_one("SELECT * FROM quotations WHERE (id=? OR parent_id=?) AND status='ACCEPTED' ORDER BY id DESC LIMIT 1", [$base, $base]) ?: null;
}
// '' when recruitment may start from this costing, or the reason it may not yet.
function pc_hire_gate($h) {
    if (strtoupper((string)($h['status'] ?? '')) !== 'APPROVED')
        return 'The costing must be approved first.';
    if (!(int)($h['quote_id'] ?? 0))
        return 'Create the quotation from this costing first — recruitment starts once the client accepts it.';
    if (!pc_accepted_quote($h)) {
        $q = ops_one("SELECT quote_no, status FROM quotations WHERE id=?", [(int)$h['quote_id']]);
        return 'Recruitment starts once the client accepts the quotation' . ($q ? ' (' . $q['quote_no'] . ' is ' . strtolower(str_replace('_', ' ', (string)$q['status'])) . ')' : '') . '.';
    }
    return '';
}
// How many of a role's people are already asked for: live hiring requests plus
// requisitions raised directly from the costing.
function pc_line_raised($lineId) {
    $n = 0;
    if (function_exists('hreq_costing_line_qty')) $n += hreq_costing_line_qty((int)$lineId);
    try { $n += (int)ops_val("SELECT COALESCE(SUM(quantity),0) FROM requisitions WHERE costing_line_id=? AND COALESCE(hiring_request_id,0)=0 AND UPPER(COALESCE(status,'')) <> 'CANCELLED'", [(int)$lineId]); } catch (Throwable $e) {}
    return $n;
}
function pc_line_people($ln) { return max(1, (int)($ln['headcount'] ?? 1)); }
// What has been raised from a role, for the costing page.
function pc_line_links($lineId) {
    $out = ['hreq' => [], 'req' => []];
    if (function_exists('hreq_for_costing_line')) $out['hreq'] = hreq_for_costing_line((int)$lineId);
    try { $out['req'] = ops_all("SELECT id, req_code, status, quantity FROM requisitions WHERE costing_line_id=? ORDER BY id", [(int)$lineId]) ?: []; } catch (Throwable $e) {}
    return $out;
}
function pc_link_migrate() {
    if (function_exists('hreq_costing_migrate')) hreq_costing_migrate();
    if (function_exists('req_migrate')) req_migrate();
    if (function_exists('ensure_column')) try { ensure_column('requisitions', 'costing_line_id', 'INT NULL'); } catch (Throwable $e) {}
}

// Raise a hiring request for one role of a won costing. It is created as a
// DRAFT, filled from the costing, for the people not yet asked for; the user
// checks it and submits it into the existing approvals. Returns [ok, msg, id].
function pc_raise_hiring_request($cid, $lineId) {
    $h = pc_get($cid); if (!$h) return [false, 'Costing not found.', 0];
    if (($why = pc_hire_gate($h)) !== '') return [false, $why, 0];
    $ln = ops_one("SELECT * FROM project_costing_lines WHERE id=? AND costing_id=?", [(int)$lineId, (int)$cid]);
    if (!$ln) return [false, 'Role not found.', 0];
    if (!function_exists('hreq_save')) return [false, 'Hiring requests are not available here.', 0];
    pc_link_migrate();
    $left = pc_line_people($ln) - pc_line_raised((int)$ln['id']);
    if ($left <= 0) return [false, 'All ' . pc_line_people($ln) . ' people for "' . $ln['role_label'] . '" are already asked for.', 0];
    $c = pc_line_calc($ln, $h);
    $q = pc_accepted_quote($h);
    $basis = pc_line_basis($ln, $h);
    $months = $basis === 'LONG' && (float)$ln['boq_qty'] > 0 ? round((float)$ln['boq_qty'] / pc_line_people($ln), 2) : null;
    $headsTxt = [];
    foreach ((array)$c['heads'] as $k => $v) $headsTxt[] = ($c['labels'][$k] ?? $k) . ': ' . nf((float)$v);
    [$ok, $msg, $id] = hreq_save(0, [
        'job_title' => trim(((string)$ln['group_label'] !== '' ? $ln['group_label'] . ' / ' : '') . $ln['role_label']),
        'quantity' => $left,
        'office_id' => (int)($h['office_id'] ?? 0) ?: '',
        'client_id' => (int)($h['client_id'] ?? 0) ?: '',
        'work_location' => (string)($h['site'] ?? ''),
        'project_ref' => trim(($q ? $q['quote_no'] . ' · ' : '') . $h['code']),
        'reason' => 'Quotation ' . ($q['quote_no'] ?? '') . ' accepted by the client — costing ' . $h['code'] . ', role "' . $ln['role_label'] . '".',
        'job_description' => 'Costed per person per ' . ($basis === 'DAILY' ? 'day' : 'month') . ': ' . implode(' · ', $headsTxt)
                           . '. Loaded cost ' . nf($c['loaded']) . ', billed at ' . nf($c['proposed'])
                           . ' (' . nf($c['margin'], 1) . '% margin).',
        'est_cost_per_person' => $c['loaded'],
        'est_cost_basis' => $basis === 'DAILY' ? 'MANDAY' : ($basis === 'FIXED' ? 'FIXED' : 'MONTHLY'),
        'est_duration_months' => $months,
        'est_onetime_cost' => (float)$c['oneoff'] > 0 ? (float)$c['oneoff'] : null,
    ]);
    if (!$ok) return [false, $msg, 0];
    hreq_link_costing((int)$id, (int)$cid, (int)$ln['id']);
    if (function_exists('act_log')) try { act_log('HIRING_REQUEST', (int)$id, 'SYSTEM', 'Raised from costing ' . $h['code'] . ' (role "' . $ln['role_label'] . '"), quotation ' . ($q['quote_no'] ?? '') . ' accepted'); } catch (Throwable $e) {}
    return [true, 'Hiring request created for ' . $left . ' × ' . $ln['role_label'] . '.', (int)$id];
}

// A requisition raised from a hiring request that came from a costing takes the
// costing's figures as its budget: the billing rate, the target margin and the
// cost build-up — so every hire is measured against what was priced to the client.
function pc_requisition_from_hreq($rid, array $hr) {
    $lineId = (int)($hr['costing_line_id'] ?? 0); if (!$lineId) return;
    $ln = ops_one("SELECT * FROM project_costing_lines WHERE id=?", [$lineId]); if (!$ln) return;
    $h = pc_get((int)$ln['costing_id']); if (!$h) return;
    pc_link_migrate();
    $c = pc_line_calc($ln, $h);
    $wage = (float)$c['pay'];          // the salary heads — what the person is paid
    $qty = (int)ops_val("SELECT quantity FROM requisitions WHERE id=?", [(int)$rid]) ?: 1;
    $b = ['quantity' => $qty, 'billing_rate' => $c['proposed'], 'budgeted_cost' => $c['loaded'], 'rate_basis' => pc_req_basis(pc_line_basis($ln, $h))];
    $com = function_exists('req_commercials') ? req_commercials($b) : ['revenue' => 0, 'profit' => 0];
    try {
        db()->prepare("UPDATE requisitions SET costing_line_id=?, billing_rate=?, target_margin=?, budgeted_cost=?, rate_basis=?,
                       sourcing_model=?, cost_wage=?, cost_reimburse=?, cost_oneoff=?, expected_revenue=?, expected_profit=? WHERE id=?")
            ->execute([$lineId, $c['proposed'], (float)$ln['target_margin'], $c['loaded'], pc_req_basis(pc_line_basis($ln, $h)),
                       'OWN_PAYROLL', $wage, max(0, $c['direct'] - $wage), (float)$c['oneoff'],
                       (float)($com['revenue'] ?? 0), (float)($com['profit'] ?? 0), (int)$rid]);
    } catch (Throwable $e) {}
}

function pc_make_requisition($cid, $lineId) {
    //  ADR-001 (decided) — a costing spawns a requisition on the DIRECT path, as
    //  the route's own comment says, so the workspace policy applies here too.
    //  Asked in the function rather than on the route, because this is the write.
    //  Leaving it out would have left the policy with a hole: anyone refused on
    //  the requisition form could raise the same requirement from a costing.
    //  ADR-001 consequence §3 asked whether costing counts as separately
    //  authorised; a costing is a COMMERCIAL estimate and carries no headcount
    //  approval, so it does not.
    if (function_exists('hreq_direct_path_block_reason')
        && ($pcDirect = hreq_direct_path_block_reason()) !== '') {
        return ['err' => $pcDirect];
    }
    $h = pc_get($cid); if (!$h) return ['err' => 'Costing not found.'];
    if (($why = pc_hire_gate($h)) !== '') return ['err' => $why];
    $ln = ops_one("SELECT * FROM project_costing_lines WHERE id=? AND costing_id=?", [(int)$lineId, (int)$cid]);
    if (!$ln) return ['err' => 'Role not found.'];
    if (!function_exists('req_migrate')) return ['err' => 'Recruitment module is not available.'];
    req_migrate();
    pc_link_migrate();
    $people = pc_line_people($ln) - pc_line_raised((int)$ln['id']);
    if ($people <= 0) return ['err' => 'All ' . pc_line_people($ln) . ' people for "' . $ln['role_label'] . '" are already asked for.'];
    $c = pc_line_calc($ln, $h);
    $wage = (float)$c['pay'];                         // the salary heads
    $reimb = max(0, $c['direct'] - $wage);            // everything else, recurring
    try {
        $code = ops_next_code('requisitions', 'req_code', 'REQ');
        $b = ['quantity' => $people, 'billing_rate' => $c['proposed'], 'budgeted_cost' => $c['loaded'],
              'rate_basis' => pc_req_basis(pc_line_basis($ln, $h))];
        $com = function_exists('req_commercials') ? req_commercials($b) : ['revenue' => 0, 'profit' => 0, 'months' => 0];
        db()->prepare("INSERT INTO requisitions
            (req_code, office_id, client_id, designation, project_site, req_type, status, quantity,
             billing_rate, rate_basis, target_margin, budgeted_cost,
             sourcing_model, cost_wage, cost_reimburse, cost_oneoff,
             expected_revenue, expected_profit, notes, created_by, created_at)
            VALUES (?,?,?,?,?, 'NEW', 'OPEN', " . (int)$people . ", ?,?,?,?, 'OWN_PAYROLL', ?,?,?, ?,?,?,?,?)")
            ->execute([$code, (int)$h['office_id'] ?: null, (int)$h['client_id'] ?: null,
                (string)$ln['role_label'], (string)$h['site'],
                $c['proposed'], pc_req_basis(pc_line_basis($ln, $h)), (float)$ln['target_margin'], $c['loaded'],
                $wage, $reimb, (float)$c['oneoff'],
                $com['revenue'], $com['profit'],
                'From costing ' . $h['code'] . ' · ' . trim(((string)$ln['group_label'] !== '' ? $ln['group_label'] . ' / ' : '') . $ln['role_label']),
                user_name(current_user()), date('c')]);
        $rid = (int)db()->lastInsertId();
        db()->prepare("UPDATE requisitions SET costing_line_id=? WHERE id=?")->execute([(int)$ln['id'], $rid]);
        return ['id' => $rid, 'code' => $code];
    } catch (Throwable $e) { return ['err' => $e->getMessage()]; }
}

// ---- Part 3 · the hired person's actual cost against the costing -------------
// Owner, 9 Nov 2026: "the rates of the candidates who are hired shall meet the
// margin as well as costing" — "Last candidate actual comparison. One at a time."
//
// A candidate recruited for a costed role (candidate → requisition → costing
// role) is measured one at a time: their actual monthly CTC (the offer, else the
// salary structure) takes the place of the costed salary + employer statutory
// heads; the role's other costs and its loadings stay; and the margin is
// worked out at the rate quoted to the client. The answer says whether the
// target margin still holds, and the highest CTC that keeps it.
function pc_cand_line(array $cand) {
    $rq = (int)($cand['requisition_id'] ?? 0); if (!$rq) return null;
    try { $lid = (int)ops_val("SELECT costing_line_id FROM requisitions WHERE id=?", [$rq]); } catch (Throwable $e) { return null; }
    if (!$lid) return null;
    $ln = ops_one("SELECT * FROM project_costing_lines WHERE id=?", [$lid]); if (!$ln) return null;
    $h = pc_get((int)$ln['costing_id']); if (!$h) return null;
    return [$ln, $h];
}
// The candidate's actual monthly CTC: the live offer's, else the salary
// structure's. [amount, source] or [null, ''].
function pc_cand_actual_ctc(array $cand) {
    $cid = (int)($cand['id'] ?? 0);
    if (function_exists('offer_current')) {
        $o = offer_current($cid);
        if ($o && !in_array((string)$o['status'], ['WITHDRAWN', 'DECLINED', 'EXPIRED'], true) && (float)$o['ctc'] > 0) return [(float)$o['ctc'], 'offer'];
    }
    if (function_exists('sal_current')) {
        $s = sal_current($cid);
        if ($s && (float)$s['gross_ctc'] > 0) return [(float)$s['gross_ctc'], 'salary structure'];
    }
    return [null, ''];
}
function pc_cand_check(array $cand, $ctcMonthly = null) {
    $pair = pc_cand_line($cand); if (!$pair) return null;
    [$ln, $h] = $pair;
    $src = 'given';
    if ($ctcMonthly === null) [$ctcMonthly, $src] = pc_cand_actual_ctc($cand);
    $c = pc_line_calc($ln, $h);
    $basis = pc_line_basis($ln, $h);
    $ev = $c['eval'] ?? null;
    $costedPS = $ev ? (float)$ev['by_grp']['PAY'] + (float)$ev['by_grp']['STAT']
                    : (float)($c['heads']['PERSONNEL'] ?? 0) + (float)($c['heads']['STATUTORY'] ?? 0);
    $dpm = $ev ? (float)$ev['dpm'] : (function_exists('ch_days_per_month') ? ch_days_per_month() : 26);
    $perDay = function_exists('ch_unit_for_basis') && ch_unit_for_basis($basis) === 'DAY';
    $L = (float)$h['overhead_pct'] + (float)$h['insurance_pct'] + (float)$h['baddebt_pct'] + (float)$h['contingency_pct'];
    $onRate = strtoupper((string)($h['load_on'] ?? 'COST')) === 'RATE';
    $R = (float)$c['proposed'];                       // what the client pays per unit
    $loadOf = fn($direct) => $onRate ? $direct + (float)$c['rate'] * $L / 100 : $direct * (1 + $L / 100);
    $marginOf = fn($loaded) => $R > 0 ? round(($R - $loaded) / $R * 100, 2) : 0.0;
    $costedMargin = $marginOf((float)$c['loaded']);
    $target = (float)$ln['target_margin'] > 0 ? (float)$ln['target_margin'] : $costedMargin;
    $other = (float)$c['direct'] - $costedPS;         // the role's costs that are not pay
    // The highest monthly CTC that keeps the target margin at the quoted rate.
    $maxLoaded = $R * (1 - $target / 100);
    $maxDirect = $onRate ? $maxLoaded - (float)$c['rate'] * $L / 100 : $maxLoaded / (1 + $L / 100);
    $maxUnit = $maxDirect - $other;
    $out = ['line' => $ln, 'costing' => $h, 'unit' => $perDay ? 'day' : 'month', 'dpm' => $dpm,
            'costed_pay' => round($perDay ? $costedPS * $dpm : $costedPS, 2), 'rate' => round($R, 2),
            'costed_margin' => $costedMargin, 'target' => round($target, 2),
            'max_ctc' => round(max(0, $perDay ? $maxUnit * $dpm : $maxUnit), 2),
            'ctc' => $ctcMonthly === null ? null : round((float)$ctcMonthly, 2), 'source' => $src,
            'margin' => null, 'verdict' => 'NONE'];
    if ($ctcMonthly === null) return $out;
    $actualUnit = $perDay ? (float)$ctcMonthly / max(1, $dpm) : (float)$ctcMonthly;
    $out['margin'] = $marginOf($loadOf($other + $actualUnit));
    $out['verdict'] = $out['margin'] <= 0 ? 'LOSS' : ($out['margin'] + 0.005 < $out['target'] ? 'LOW' : 'OK');
    return $out;
}
// The last candidate (most recent) recruited for a costing role who has an offer
// or a salary structure — "one at a time".
function pc_line_last_candidate($lineId) {
    try {
        $rows = ops_all("SELECT c.* FROM candidates c JOIN requisitions r ON r.id=c.requisition_id
                         WHERE r.costing_line_id=? ORDER BY c.id DESC LIMIT 20", [(int)$lineId]) ?: [];
    } catch (Throwable $e) { return null; }
    foreach ($rows as $cand) { [$ctc] = pc_cand_actual_ctc($cand); if ($ctc !== null) return $cand; }
    return null;
}
// One sentence for the verdict.
function pc_cand_verdict_text(array $k, $showPay = true) {
    $money = fn($v) => (function_exists('cur_sym') ? cur_sym() : '₹') . nf((float)$v, 0);
    $pct = fn($v) => rtrim(rtrim(nf((float)$v, 1), '0'), '.') . '%';
    if ($k['verdict'] === 'NONE') return 'No offer or salary structure yet' . ($showPay ? ' — pay up to ' . $money($k['max_ctc']) . ' a month keeps the ' . $pct($k['target']) . ' target margin.' : '.');
    $head = $k['verdict'] === 'OK' ? 'Within the costing' : ($k['verdict'] === 'LOW' ? 'Below the target margin' : 'Loss at the quoted rate');
    return $head . ': margin ' . $pct($k['margin']) . ' against the target ' . $pct($k['target'])
         . ($showPay ? ' (CTC ' . $money($k['ctc']) . ' a month; costed ' . $money($k['costed_pay']) . '; up to ' . $money($k['max_ctc']) . ' keeps the target).' : '.');
}

// ---- A role from the heads editor -------------------------------------------
// The role editor posts its heads as JSON (items_json) plus the role's own
// fields. Cleaned here for both the live preview and the save, so the figure
// the user watches while typing is the figure that is saved.
// Returns [line (a project_costing_lines-shaped row), errors[], evaluation].
function pc_line_from_post(array $p, array $h) {
    $raw = json_decode((string)($p['items_json'] ?? '[]'), true);
    if (!is_array($raw)) $raw = [];
    [$items, $errs] = ch_items_clean($raw);
    $dpm = (float)($p['dpm'] ?? 0); if ($dpm < 1 || $dpm > 31) $dpm = ch_days_per_month();
    $num = fn($k) => is_numeric($p[$k] ?? null) ? (float)$p[$k] : 0.0;
    $line = [
        'group_label' => mb_substr(trim((string)($p['group_label'] ?? '')), 0, 120),
        'role_label' => mb_substr(trim((string)($p['role_label'] ?? '')), 0, 160),
        'boq_qty' => max(0, $num('boq_qty')), 'target_margin' => $num('target_margin'),
        'rate_manual' => max(0, $num('rate_manual')), 'headcount' => max(1, (int)($p['headcount'] ?? 1)),
        'heads' => '{}', 'oneoff' => 0,
        'spec' => json_encode(['v' => 1, 'dpm' => $dpm, 'items' => $items], JSON_UNESCAPED_UNICODE),
        //  The role's own basis, chosen on the role (14 Nov 2026); else the costing's default.
        'basis' => isset(PC_BASES[strtoupper((string)($p['line_basis'] ?? ''))]) ? strtoupper((string)$p['line_basis']) : pc_line_basis([], $h),
    ];
    //  ONE PRICE BOX (owner, 14 Nov 2026: "Duplicate entries are not at all good for the user"): the role
    //  says how its price is set. Cost + margin → no fixed rate. The client's rate fixed → the rate the
    //  client pays is typed once; the rate kept is that rate before this costing's negotiation padding,
    //  so the price quoted is exactly what was typed. (A post without the choice keeps rate_manual as sent.)
    $pm = strtoupper((string)($p['price_mode'] ?? ''));
    if ($pm === 'MARGIN') $line['rate_manual'] = 0;
    elseif ($pm === 'RATE') {
        $qr = max(0, $num('rate_quoted')); $neg = (float)($h['negotiation_pct'] ?? 0);
        $line['rate_manual'] = $qr > 0 ? round($qr / (1 + $neg / 100), 2) : 0;
        if ($qr <= 0) $errs[] = 'Type the rate the ' . Tl('client') . ' pays — or choose "Cost + my margin".';
    }
    if ($line['role_label'] === '') $errs[] = 'Give the role a name.';
    if ($line['target_margin'] < 0 || $line['target_margin'] >= 100) $errs[] = 'The target margin must be from 0 up to (not including) 100%.';
    $ev = ch_evaluate($items, ch_unit_for_basis($line['basis']), $dpm);
    foreach ($ev['errors'] as $m) $errs[] = $m;
    return [$line, array_values(array_unique($errs)), $ev];
}

// ---- A costing stays with what it priced ---------------------------------------
//  Owner, 13 Nov 2026: "Once contract is made the costing shall not be unlinked"
//  — and, deciding the rule: locked from the moment the quotation is sent to the
//  customer, and once it is won or has a contract (any one of these). Before
//  that, unlinking stays allowed and is written in both histories. The same for
//  a deal: locked once it is won, handed to Accounts, or has a contract.
//  Returns '' when the link may still be removed, else the sentence that says why not.
function pc_unlink_block_quote($quoteId) {
    $one = $quoteId ? ops_one("SELECT id, parent_id FROM quotations WHERE id=?", [(int)$quoteId]) : null;
    if (!$one) return '';
    //  A revision is the same quotation re-priced (pc_for_quote), so the whole family
    //  counts: once ANY revision has gone out, the costing stays — whichever revision
    //  it happens to be stored against, and whichever one the user is looking at.
    $base = (int)($one['parent_id'] ?: $one['id']);
    $fam = ops_all("SELECT id, quote_no, rev, status, sent_at, contract_id, contract_number FROM quotations WHERE id=? OR parent_id=? ORDER BY rev DESC, id DESC", [$base, $base]);
    $tail = ' The costing is the record of how that price was worked out, so it stays linked. To change the price, raise a revision of the ' . Tl('quote') . '.';
    $name = fn($q) => (string)$q['quote_no'] . ((int)$q['rev'] > 0 ? ' (revision ' . (int)$q['rev'] . ')' : '');
    foreach ($fam as $q) if ((int)($q['contract_id'] ?? 0) || trim((string)($q['contract_number'] ?? '')) !== '')
        return $name($q) . ' has a contract' . (trim((string)($q['contract_number'] ?? '')) !== '' ? ' (' . $q['contract_number'] . ')' : '') . '.' . $tail;
    foreach ($fam as $q) if ((string)$q['status'] === 'ACCEPTED') return $name($q) . ' has been won — the ' . Tl('client') . ' accepted it.' . $tail;
    foreach ($fam as $q) if ((string)$q['status'] === 'SENT' || trim((string)($q['sent_at'] ?? '')) !== '')
        return $name($q) . ' has gone to the ' . Tl('client') . (trim((string)($q['sent_at'] ?? '')) !== '' ? ' (sent ' . fdate(substr((string)$q['sent_at'], 0, 10)) . ')' : '') . '.' . $tail;
    //  From 14 Nov 2026 the lock starts when the quotation goes for approval.
    foreach ($fam as $q) if ((string)$q['status'] === 'APPROVED') return $name($q) . ' has been approved.' . $tail;
    foreach ($fam as $q) if ((string)$q['status'] === 'PENDING_APPROVAL') return $name($q) . ' has gone for approval.' . $tail;
    return '';
}
//  WHICH COSTING PRICES WHICH REVISION, AND IS IT LOCKED (owner, 14 Nov 2026: "Even when the quote
//  is approved still costing can be unlocked" — answered "Lock from: quote submitted for approval"
//  and "Revision makes a new costing"). A costing prices the revision it is linked to and the later
//  revisions that have no costing of their own (and, for a costing stored against a later revision
//  only, the earlier ones with none). It is locked once any revision it prices has gone for approval,
//  been approved, sent, won or given a contract — the price stood on these figures. To change them,
//  raise a revision of the quotation: the revision gets its own copy of the costing, as a draft.
function pc_quote_lock_reason($h) {
    $qid = (int)($h['quote_id'] ?? 0); $cid = (int)($h['id'] ?? 0);
    if (!$qid) return '';
    try {
        $one = ops_one("SELECT id, parent_id FROM quotations WHERE id=?", [$qid]);
        if (!$one) return '';
        $base = (int)($one['parent_id'] ?: $one['id']);
        $fam = ops_all("SELECT id, quote_no, rev, status, sent_at, contract_id, contract_number FROM quotations WHERE id=? OR parent_id=? ORDER BY rev, id", [$base, $base]) ?: [];
        $ids = array_map(fn($r) => (int)$r['id'], $fam);
        $own = [];                                   // quotation id => the newest costing linked to it
        foreach (ops_all("SELECT id, quote_id FROM project_costings WHERE quote_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ") ORDER BY id", $ids) ?: [] as $c) $own[(int)$c['quote_id']] = (int)$c['id'];
        $mine = [];
        foreach ($fam as $i => $r) {
            $by = 0;
            for ($k = $i; $k >= 0 && !$by; $k--) $by = $own[(int)$fam[$k]['id']] ?? 0;          // the costing of this or an earlier revision
            for ($k = $i + 1; $k < count($fam) && !$by; $k++) $by = $own[(int)$fam[$k]['id']] ?? 0; // else a later one (older data)
            if ($by === $cid) $mine[] = $r;
        }
    } catch (Throwable $e) { return ''; }
    $tail = ' The costing is the record of how that price was worked out, so it is locked. To change the figures, raise a revision of the '
          . Tl('quote') . ' — the revision gets its own copy of this costing, to edit and approve.';
    $name = fn($q) => (string)$q['quote_no'] . ((int)$q['rev'] > 0 ? ' (revision ' . (int)$q['rev'] . ')' : '');
    foreach ($mine as $q) if ((int)($q['contract_id'] ?? 0) || trim((string)($q['contract_number'] ?? '')) !== '')
        return $name($q) . ' has a contract' . (trim((string)($q['contract_number'] ?? '')) !== '' ? ' (' . $q['contract_number'] . ')' : '') . '.' . $tail;
    foreach ($mine as $q) if ((string)$q['status'] === 'ACCEPTED') return $name($q) . ' has been won — the ' . Tl('client') . ' accepted it.' . $tail;
    foreach ($mine as $q) if ((string)$q['status'] === 'SENT' || trim((string)($q['sent_at'] ?? '')) !== '')
        return $name($q) . ' has gone to the ' . Tl('client') . (trim((string)($q['sent_at'] ?? '')) !== '' ? ' (sent ' . fdate(substr((string)$q['sent_at'], 0, 10)) . ')' : '') . '.' . $tail;
    foreach ($mine as $q) if ((string)$q['status'] === 'APPROVED') return $name($q) . ' has been approved.' . $tail;
    foreach ($mine as $q) if ((string)$q['status'] === 'PENDING_APPROVAL') return $name($q) . ' has gone for approval.' . $tail;
    return '';
}

//  THE COSTING NUMBER (owner, 14 Nov 2026: "every costing must have a unique number showing quote,
//  client etc. … including the year date and month … You can improvise it").
//
//      AHM/PC/2026-27/11/0007 Rev 00
//      │   │  │       │  │    └ revision — Rev 00 when made, Rev 01, 02 … each time it is revised
//      │   │  │       │  └ running number for that branch in that financial year
//      │   │  │       └ month it was made
//      │   │  └ financial year
//      │   └ "project costing"
//      └ the branch (office code; GEN when no office is set)
//
//  The client and the quotation are shown BESIDE the number (pc_ref_words), not inside it: a number
//  must never change once it is on paper, and a costing is often made before its quotation exists,
//  or its client is picked later. Costings made before this keep their old numbers (PC-00012); their
//  revisions become PC-00012 Rev 01, 02 …
function pc_new_number($officeId) {
    $br = 'GEN';
    if ($officeId) {
        $o = ops_one("SELECT code FROM offices WHERE id=?", [(int)$officeId]);
        $c = $o ? strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)$o['code'])) : '';
        if ($c !== '') $br = substr($c, 0, 10);
    }
    $fy = function_exists('fy_label') && function_exists('current_fy') ? fy_label(current_fy()) : date('Y');
    $stem = $br . '/PC/' . $fy . '/';
    //  the running number counts on through the year, whatever the month
    $max = 0;
    foreach (ops_all("SELECT base_code FROM project_costings WHERE base_code LIKE ?", [$stem . '%']) ?: [] as $r)
        if (preg_match('#^' . preg_quote($stem, '#') . '\d{2}/(\d+)$#', (string)$r['base_code'], $m)) $max = max($max, (int)$m[1]);
    for ($n = $max + 1; $n < $max + 200; $n++) {
        $base = $stem . date('m') . '/' . str_pad((string)$n, 4, '0', STR_PAD_LEFT);
        if (!ops_val("SELECT 1 FROM project_costings WHERE base_code=? OR code=? OR code LIKE ? LIMIT 1", [$base, $base, $base . ' Rev %'])) return $base;
    }
    return $stem . date('m') . '/' . date('His');
}
function pc_rev_label($rev) { return 'Rev ' . str_pad((string)max(0, (int)$rev), 2, '0', STR_PAD_LEFT); }
function pc_code_for($base, $rev) { return $base . ' ' . pc_rev_label($rev); }
//  The number every revision of this costing shares (older costings: their own code, less any "Rev nn").
function pc_base_of($h) {
    $b = trim((string)($h['base_code'] ?? ''));
    return $b !== '' ? $b : preg_replace('/ Rev \d+$/', '', (string)($h['code'] ?? ''));
}
//  What goes beside the number: the client, the quotation (and its revision) and the enquiry.
function pc_ref_words($h) {
    $bits = [];
    if (!empty($h['client_id'])) {
        $cn = ops_val("SELECT COALESCE(NULLIF(display_name,''), legal_name) FROM business_partners WHERE id=?", [(int)$h['client_id']]);
        if ($cn) $bits[] = (string)$cn;
    }
    if (!empty($h['quote_id'])) {
        $q = ops_one("SELECT quote_no, rev FROM quotations WHERE id=?", [(int)$h['quote_id']]);
        if ($q) $bits[] = Tl('quote') . ' ' . $q['quote_no'] . ((int)$q['rev'] > 0 ? ' rev ' . (int)$q['rev'] : '');
    }
    if (!empty($h['inquiry_id'])) {
        $no = ops_val("SELECT inquiry_no FROM crm_inquiries WHERE id=?", [(int)$h['inquiry_id']]);
        if ($no) $bits[] = 'enquiry ' . $no;
    }
    return implode(' · ', $bits);
}
//  Every revision of this costing, oldest first.
function pc_revisions($h) {
    $base = pc_base_of($h); if ($base === '') return [];
    return ops_all("SELECT id, code, rev, status, quote_id, created_at FROM project_costings
                    WHERE base_code=? OR (COALESCE(base_code,'')='' AND code=?) ORDER BY rev, id", [$base, $base]) ?: [];
}

//  A REVISION GETS ITS OWN COSTING (owner, 14 Nov 2026: "once the quote is revised for what so ever
//  reason and is required to revise the costing it shall be editable"). The costing that priced the
//  revised quotation is copied — every setting and every role — as a DRAFT linked to the new
//  revision, so it can be changed and approved; the original stays untouched as the record of the
//  price that went out. Only when that costing is locked or approved (an editable draft needs no copy).
function pc_copy_for_revision($fromQuoteId, $newQuoteId) {
    try {
        pc_migrate();
        $src = null;
        $base = (int) (ops_val("SELECT COALESCE(NULLIF(parent_id,0), id) FROM quotations WHERE id=?", [(int)$fromQuoteId]) ?: 0);
        if (!$base) return null;
        //  the costing that prices the revision being revised (the same rule as the lock)
        foreach (ops_all("SELECT * FROM project_costings WHERE quote_id IN (SELECT id FROM quotations WHERE id=? OR parent_id=?) ORDER BY id DESC", [$base, $base]) ?: [] as $c)
            if (pc_prices_quote($c, (int)$fromQuoteId)) { $src = $c; break; }
        if (!$src) return null;
        if (pc_quote_lock_reason($src) === '') return null;      // not held by its quotation: change it directly
        return pc_copy_costing($src, $newQuoteId, false);
    } catch (Throwable $e) { return null; }
}
//  THE ONE COSTING COPIER — every setting and every role, as a DRAFT linked to $newQuoteId.
//  $asNew = false: the same costing's next revision (Rev 01, 02 … — a quotation revision).
//  $asNew = true:  a costing of its own, a new number at Rev 00 — for "Copy as a new quotation"
//  (owner, 6 Dec 2026, decision I (m)); it belongs to the new quotation only, so the original's
//  enquiry, lead and deal links are not carried, and $set may name another client.
function pc_copy_costing(array $src, $newQuoteId, $asNew = false, array $set = []) {
    try {
        pc_migrate();
        $pdo = db(); $me = current_user();
        $skip = ['id', 'code', 'base_code', 'rev', 'status', 'quote_id', 'approved_by', 'approved_at', 'approval_ref', 'reject_note', 'created_by', 'created_by_user_id', 'created_at', 'updated_at'];
        if ($asNew) $skip = array_merge($skip, ['inquiry_id', 'lead_id', 'opportunity_id', 'requisition_id'], array_keys($set));
        $cols = array_values(array_diff(array_keys($src), $skip));
        if ($asNew) {
            $baseNo = pc_new_number((int)($src['office_id'] ?? 0)); $cRev = 0;
        } else {
            //  the same number, the next revision (owner, 14 Nov 2026: "Rev. 01, 02 etc.")
            $baseNo = pc_base_of($src);
            $cRev = 1 + (int) ops_val("SELECT MAX(COALESCE(rev,0)) FROM project_costings WHERE base_code=? OR code=?", [$baseNo, $baseNo]);
        }
        $code = pc_code_for($baseNo, $cRev);
        $rev = (int) ops_val("SELECT rev FROM quotations WHERE id=?", [(int)$newQuoteId]);
        $allCols = array_merge(['code', 'base_code', 'rev', 'status', 'quote_id', 'created_by', 'created_by_user_id', 'created_at', 'updated_at'], $cols, array_keys($set));
        $vals = array_merge([$code, $baseNo, $cRev, 'DRAFT', (int)$newQuoteId, user_name($me), (int)($me['id'] ?? 0) ?: null, date('c'), date('c')],
            array_map(fn($c) => $c === 'title' ? preg_replace('/ \(revision \d+\)$/', '', (string)$src[$c]) : $src[$c], $cols), array_values($set));
        $pdo->prepare("INSERT INTO project_costings (" . implode(',', $allCols) . ") VALUES (" . implode(',', array_fill(0, count($allCols), '?')) . ")")->execute($vals);
        $nid = (int)$pdo->lastInsertId();
        foreach (ops_all("SELECT * FROM project_costing_lines WHERE costing_id=? ORDER BY id", [(int)$src['id']]) ?: [] as $l) {
            $lc = array_values(array_diff(array_keys($l), ['id', 'costing_id']));
            $pdo->prepare("INSERT INTO project_costing_lines (costing_id," . implode(',', $lc) . ") VALUES (?," . implode(',', array_fill(0, count($lc), '?')) . ")")
                ->execute(array_merge([$nid], array_map(fn($c) => $l[$c], $lc)));
        }
        $qno = (string) ops_val("SELECT quote_no FROM quotations WHERE id=?", [(int)$newQuoteId]);
        $for = $asNew ? 'the new ' . Tl('quote') . ' ' . $qno : $qno . ' revision ' . $rev;
        pc_trail($nid, 'Costing ' . $code . ' copied from ' . $src['code'] . ' by ' . user_name($me) . ' for ' . $for, 'A draft — change the figures, then submit it for approval.');
        pc_trail((int)$src['id'], 'Copied to ' . $code . ' for ' . $for . ' by ' . user_name($me) . ($asNew ? ' — this costing is unchanged' : ' — this costing stays as the record of the earlier price'));
        return ['id' => $nid, 'code' => $code];
    } catch (Throwable $e) { return null; }
}
//  May this revision get an editable copy of its costing? '' = yes; otherwise why not.
function pc_revise_problem($quoteId) {
    $q = ops_one("SELECT id, quote_no, rev, status, is_current FROM quotations WHERE id=?", [(int)$quoteId]);
    if (!$q) return 'Quotation not found.';
    if (!(int)$q['is_current']) return 'This is an older revision — open the current one.';
    if (!in_array((string)$q['status'], ['DRAFT', 'REJECTED'], true)) return 'Only a revision still being prepared (a draft, or sent back) can have its costing changed — raise a revision first.';
    $c = function_exists('crm_quote_costing') ? crm_quote_costing(['id' => (int)$q['id'], 'parent_id' => ops_val("SELECT parent_id FROM quotations WHERE id=?", [(int)$q['id']])]) : null;
    if (!$c) return 'This quotation has no costing to change.';
    //  Only a costing held by its quotation (gone for approval or beyond) needs a copy. One that is
    //  not held is changed directly: a draft is already editable, an approved one is reopened as draft.
    if (pc_quote_lock_reason($c) === '')
        return in_array((string)$c['status'], ['SUBMITTED', 'APPROVED'], true)
            ? 'Its costing ' . $c['code'] . ' is not held by a ' . Tl('quote') . ' that went for approval — open it and use "Reopen as draft".'
            : 'Its costing ' . $c['code'] . ' is already editable — open it.';
    return '';
}
//  Does this costing price that quotation (by the same rule as the lock)?
function pc_prices_quote($c, $quoteId) {
    $one = ops_one("SELECT id, parent_id FROM quotations WHERE id=?", [(int)$quoteId]); if (!$one) return false;
    $base = (int)($one['parent_id'] ?: $one['id']);
    $fam = ops_all("SELECT id FROM quotations WHERE id=? OR parent_id=? ORDER BY rev, id", [$base, $base]) ?: [];
    $ids = array_map(fn($r) => (int)$r['id'], $fam);
    $own = []; foreach (ops_all("SELECT id, quote_id FROM project_costings WHERE quote_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ") ORDER BY id", $ids) ?: [] as $x) $own[(int)$x['quote_id']] = (int)$x['id'];
    $i = array_search((int)$quoteId, $ids, true); if ($i === false) return false;
    $by = 0;
    for ($k = $i; $k >= 0 && !$by; $k--) $by = $own[$ids[$k]] ?? 0;
    for ($k = $i + 1; $k < count($ids) && !$by; $k++) $by = $own[$ids[$k]] ?? 0;
    return $by === (int)$c['id'];
}

function pc_unlink_block_deal($oppId) {
    $o = $oppId ? ops_one("SELECT * FROM opportunities WHERE id=?", [(int)$oppId]) : null;
    if (!$o) return '';
    $ref = (string)($o['ref'] ?? 'This deal');
    $tail = ' The costing is the record of how it was priced, so it stays linked.';
    if ((int)($o['contract_id'] ?? 0)) return $ref . ' has a contract.' . $tail;
    if (trim((string)($o['sent_to_accounts_at'] ?? '')) !== '') return $ref . ' has been handed to Accounts to register the contract.' . $tail;
    if ((string)($o['status'] ?? '') === 'WON') return $ref . ' has been won.' . $tail;
    return '';
}

// ---- Saving, in one place ---------------------------------------------------
//  The costing page has two boxes — the role being built and the settings — and
//  each had its own button that saved ONLY its own box, discarding whatever was
//  typed in the other when the page reloaded (owner, 13 Nov 2026). Both buttons
//  now send both boxes; these two functions are what either of them calls.
function pc_settings_save(array $h, array $p) {
    $id = (int)$h['id'];
    db()->prepare("UPDATE project_costings SET title=?, client_id=?, office_id=?, site=?, basis=?, load_on=?,
        overhead_pct=?, insurance_pct=?, baddebt_pct=?, contingency_pct=?, negotiation_pct=?,
        inclusions=?, exclusions=?, notes=?, sbu=?, updated_at=? WHERE id=?")
        ->execute([trim((string)($p['title'] ?? $h['title'])), (int)($p['client_id'] ?? 0) ?: null,
            (int)($p['office_id'] ?? 0) ?: null, trim((string)($p['site'] ?? '')),
            strtoupper((string)($p['basis'] ?? $h['basis'])),
            strtoupper((string)($p['load_on'] ?? 'COST')) === 'RATE' ? 'RATE' : 'COST',
            (float)($p['overhead_pct'] ?? 0), (float)($p['insurance_pct'] ?? 0),
            (float)($p['baddebt_pct'] ?? 0), (float)($p['contingency_pct'] ?? 0),
            (float)($p['negotiation_pct'] ?? 0),
            trim((string)($p['inclusions'] ?? '')), trim((string)($p['exclusions'] ?? '')),
            trim((string)($p['notes'] ?? '')), substr(trim((string)($p['sbu'] ?? ($h['sbu'] ?? ''))), 0, 20), date('c'), $id]);
    pc_restamp($id);
}
// Did the page send a role worth saving — a name, or at least one head?
function pc_post_has_role(array $p) {
    if (!isset($p['items_json'])) return false;
    $raw = json_decode((string)$p['items_json'], true);
    return trim((string)($p['role_label'] ?? '')) !== '' || (is_array($raw) && count($raw) > 0);
}
// Save (add or update) the role in $p on costing $h. Returns
// ['errs' => [...], 'line_id' => int, 'role' => name]. With errors nothing is
// stored, and what was typed is kept for the page to show again.
function pc_role_save(array $h, array $p) {
    $cid = (int)$h['id']; $pdo = db();
    $lineId = (int)($p['line_id'] ?? 0);
    if ($lineId && !ops_one("SELECT id FROM project_costing_lines WHERE id=? AND costing_id=?", [$lineId, $cid])) $lineId = 0;
    [$line, $errs] = pc_line_from_post($p, $h);
    if ($errs) {
        // Keep what was typed, so nothing has to be entered twice.
        $_SESSION['pc_line_draft'][$cid] = ['line_id' => $lineId, 'post' => array_intersect_key($p,
            array_flip(['group_label', 'role_label', 'headcount', 'boq_qty', 'target_margin', 'rate_manual', 'dpm', 'items_json', 'line_basis', 'price_mode', 'rate_quoted']))];
        return ['errs' => $errs, 'line_id' => $lineId, 'role' => $line['role_label']];
    }
    $c = pc_line_calc($line, $h);
    $args = [$line['group_label'], $line['role_label'], json_encode($c['heads'], JSON_UNESCAPED_UNICODE), $line['boq_qty'],
             $line['target_margin'], $line['rate_manual'], $c['oneoff'], $line['headcount'], $line['spec'], $line['basis']];
    if ($lineId) {
        $pdo->prepare("UPDATE project_costing_lines SET group_label=?, role_label=?, heads=?, boq_qty=?, target_margin=?, rate_manual=?, oneoff=?, headcount=?, spec=?, basis=? WHERE id=? AND costing_id=?")
            ->execute(array_merge($args, [$lineId, $cid]));
    } else {
        $seq = (int)ops_val("SELECT COALESCE(MAX(seq),0)+1 FROM project_costing_lines WHERE costing_id=?", [$cid]);
        $pdo->prepare("INSERT INTO project_costing_lines (costing_id,seq,group_label,role_label,heads,boq_qty,target_margin,rate_manual,oneoff,headcount,spec,basis,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)")
            ->execute(array_merge([$cid, $seq], $args, [date('c')]));
        $lineId = (int)$pdo->lastInsertId();
    }
    unset($_SESSION['pc_line_draft'][$cid]);
    //  The next new role starts with this role's basis (there is no separate "default basis" box any more,
    //  14 Nov 2026). Roles saved before basis was per role carry the costing's basis; they are given it
    //  first, so changing the costing's basis never changes them.
    if ((string)$line['basis'] !== (string)($h['basis'] ?? '')) {
        $pdo->prepare("UPDATE project_costing_lines SET basis=? WHERE costing_id=? AND COALESCE(basis,'')=''")->execute([pc_line_basis([], $h), $cid]);
        $pdo->prepare("UPDATE project_costings SET basis=? WHERE id=?")->execute([(string)$line['basis'], $cid]);
    }
    pc_restamp($cid);
    return ['errs' => [], 'line_id' => $lineId, 'role' => $line['role_label']];
}

// ---- A salary structure from a CTC -------------------------------------------
//  Owner, 13 Nov 2026: "we must enter CTC, margin shall be entered and salary
//  structure shall be generated accordingly." The structure is NOT invented
//  here: it is the company's own salary components (Recruitment → Compensation
//  setup — Basic as a % of CTC, what follows Basic, the balancing component),
//  solved for the CTC by the same engine the offer letter uses
//  (comp_solve_from_ctc). What the company pays in — the earnings and the
//  employer's contributions — become the role's cost heads; what is deducted
//  from the employee's pay is not a cost to the company and is left out.
//  Returns ['items' => heads, 'ctc' => figure, 'note' => words] or ['err' => why].
function pc_heads_from_ctc($ctc) {
    if (!function_exists('comp_solve_from_ctc')) return ['err' => 'Salary components are not set up on this workspace.'];
    $ctc = round((float)$ctc, 2);
    $r = comp_solve_from_ctc($ctc);
    if (!empty($r['err'])) return ['err' => (string)$r['err']];
    $defs = array_values(array_filter(comp_defs(true), fn($d) => in_array($d['section'], ['EARNING', 'EMPLOYER'], true)));
    $amt = []; foreach ($r['lines'] as $l) $amt[(string)$l['code']] = (float)$l['amount'];
    // Short names the heads editor accepts, kept the company's own where they fit.
    $code = []; $taken = [];
    foreach ($defs as $d) {
        $c = strtoupper((string)$d['code']);
        if (!preg_match('/^[A-Z_][A-Z0-9_]{0,23}$/', $c) || in_array($c, CH_FUNCS, true) || in_array($c, $taken, true)) $c = ch_code_from((string)$d['name'], $taken);
        $code[(string)$d['code']] = $c; $taken[] = $c;
    }
    $grossOf = [];   // what a "% of gross" is a % of: the earnings worked out before it
    foreach ($defs as $d) if ($d['section'] === 'EARNING' && $d['calc'] !== 'PCT_GROSS' && ($amt[(string)$d['code']] ?? 0) > 0) $grossOf[] = $code[(string)$d['code']];
    $linked = []; $flat = [];
    foreach ($defs as $d) {
        $v = (float)($amt[(string)$d['code']] ?? 0);
        if ($v <= 0) continue;                                   // a component at nothing is not a head
        $base = ['code' => $code[(string)$d['code']], 'label' => (string)$d['name'], 'per' => 'MONTH',
                 'grp' => $d['section'] === 'EARNING' ? 'PAY' : 'STAT'];
        $flat[] = $base + ['type' => 'AMOUNT', 'amount' => $v, 'calc' => (string)$v];
        if ($d['calc'] === 'PCT_BASIC' && isset($code['BASIC']) && ($amt['BASIC'] ?? 0) > 0)
            $linked[] = $base + ['type' => 'PCT', 'pct' => (float)$d['rate'], 'of' => [$code['BASIC']]];
        elseif ($d['calc'] === 'PCT_GROSS' && $grossOf)
            $linked[] = $base + ['type' => 'PCT', 'pct' => (float)$d['rate'], 'of' => $grossOf];
        else $linked[] = $base + ['type' => 'AMOUNT', 'amount' => $v, 'calc' => (string)$v];
    }
    if (!$flat) return ['err' => 'No salary component came to an amount for this CTC. Check Compensation setup.'];
    // The heads keep their link to Basic (change Basic and HRA, PF follow) — but
    // only if they add up to the CTC exactly; otherwise plain amounts, which do.
    [$items] = ch_items_clean($linked);
    $ev = ch_evaluate($items, 'MONTH');
    if (!$ev['ok'] || abs((float)$ev['direct'] - $ctc) > 0.5) { [$items] = ch_items_clean($flat); }
    return ['items' => $items, 'ctc' => $ctc,
            'note' => 'Built from a CTC of ' . fmoney($ctc) . ' a month with your salary components — Basic is '
                    . rtrim(rtrim(nf(comp_basic_pct(), 2), '0'), '.') . '% of the CTC. Change any head; the totals follow.'];
}

//  HOW THE PRICE IS BUILT, IN RUPEES (owner, 13 Nov 2026: looking at the box of
//  percentages — "is that considered in our costing or not? If yes then where, and
//  why costing of manpower is not included in it"). The loadings ARE in every
//  figure on the page, but the box showed only percentages: never the manpower cost
//  they sit on, never the rupees they add. This is the same sum pc_line_calc()
//  does, added up over the roles and laid out as a ladder:
//      manpower cost (+ one-time costs) + each loading = your cost
//      + your margin = price before negotiation + negotiation padding = price quoted
//  Each loading's rupees are exact, not an estimate: a loading is its % of the same
//  base on every role (the manpower cost, or the rate when "applied on the rate").
//  Returns null when the costing has no role yet.
function pc_buildup($id) {
    $h = pc_get($id); if (!$h) return null;
    $lines = pc_lines($id); if (!$lines) return null;
    $onRate = strtoupper((string)($h['load_on'] ?? 'COST')) === 'RATE';
    $pcts = ['overhead_pct' => 'Overhead', 'insurance_pct' => 'Insurance', 'baddebt_pct' => 'Bad debt', 'contingency_pct' => 'Contingency'];
    $man = 0.0; $once = 0.0; $cost = 0.0; $atRate = 0.0; $quoted = 0.0; $base = 0.0;
    foreach ($lines as $ln) {
        $c = pc_line_calc($ln, $h); $q = (float)$c['qty'];
        $man += $c['direct'] * $q; $once += $c['oneoff_total']; $cost += $c['cost'];
        $atRate += $c['rate'] * $q; $quoted += $c['revenue'];
        $base += ($onRate ? $c['rate'] : $c['direct']) * $q;
    }
    $rows = [['kind' => 'start', 'label' => 'Manpower cost — all roles above', 'amount' => $man, 'note' => 'salary, statutory and other heads × the quantity']];
    if ($once > 0) $rows[] = ['kind' => 'add', 'label' => 'One-time costs', 'amount' => $once, 'note' => 'counted once for each person; no loading on them'];
    $loadSum = 0.0;
    foreach ($pcts as $k => $label) {
        $p = (float)($h[$k] ?? 0); if ($p == 0) continue;
        $amt = $base * $p / 100; $loadSum += $amt;
        $rows[] = ['kind' => 'add', 'label' => $label . ' ' . rtrim(rtrim(nf($p, 2), '0'), '.') . '%', 'amount' => $amt,
                   'note' => $onRate ? 'of the rate' : 'of the manpower cost'];
    }
    //  Whatever is left between the ladder and the costing's own total is rounding
    //  (each role is rounded to the paisa) — fold it into the total, never invent a line.
    $rows[] = ['kind' => 'total', 'label' => 'Your cost', 'amount' => $cost, 'note' => 'the "Project cost" at the top'];
    $rows[] = ['kind' => 'add', 'label' => 'Your margin', 'amount' => $atRate - $cost, 'note' => $atRate > 0 ? rtrim(rtrim(nf(($atRate - $cost) / $atRate * 100, 1), '0'), '.') . '% of the price before negotiation' : ''];
    $neg = (float)($h['negotiation_pct'] ?? 0);
    if ($neg != 0) {
        $rows[] = ['kind' => 'total', 'label' => 'Price before negotiation', 'amount' => $atRate, 'note' => ''];
        $rows[] = ['kind' => 'add', 'label' => 'Negotiation padding ' . rtrim(rtrim(nf($neg, 2), '0'), '.') . '%', 'amount' => $quoted - $atRate, 'note' => 'room to come down; it is price, not cost'];
    }
    $rows[] = ['kind' => 'grand', 'label' => 'Price quoted to the ' . Tl('client'), 'amount' => $quoted, 'note' => 'the "Project revenue" at the top'];
    return ['rows' => $rows, 'on_rate' => $onRate, 'manpower' => $man, 'cost' => $cost, 'quoted' => $quoted, 'loadings' => $loadSum];
}

//  THE OTHER WAY ROUND — from the rate the client pays (owner, 13 Nov 2026:
//  "Yes, both ways, but the screen shall not be very confusing"). Given the rate
//  for one unit of the sheet (a man-month, a man-day, or the lump sum) and the
//  margin wanted, work back through the costing's own loadings to what is left
//  for the person: the CTC a month the company can afford. It is pc_line_calc()
//  read backwards, so the two directions can never disagree:
//      what the costing may cost  = rate × (1 − margin)
//      loadings on COST:  direct  = that ÷ (1 + loadings)
//      loadings on RATE:  direct  = that − loadings × (rate before negotiation)
//  The CTC is rounded DOWN to the rupee, so the margin is never below the one asked.
//  Returns ['ctc', 'rate_manual' (the rate before the negotiation padding)] or ['err'].
function pc_ctc_from_rate($rate, $margin, array $h, $dpm = 0) {
    $rate = (float)$rate; $tm = (float)$margin;
    $unit = strtoupper((string)($h['basis'] ?? 'LONG')) === 'DAILY' ? 'a man-day' : (strtoupper((string)($h['basis'] ?? '')) === 'FIXED' ? 'for the job' : 'a man-month');
    if ($rate <= 0) return ['err' => 'Type the rate the ' . Tl('client') . ' pays first.'];
    if ($tm < 0 || $tm >= 100) return ['err' => 'The margin must be from 0 up to (not including) 100%.'];
    $load = (float)($h['overhead_pct'] ?? 0) + (float)($h['insurance_pct'] ?? 0) + (float)($h['baddebt_pct'] ?? 0) + (float)($h['contingency_pct'] ?? 0);
    $neg = (float)($h['negotiation_pct'] ?? 0);
    $before = $rate / (1 + $neg / 100);                      // the rate before the negotiation padding
    //  Owner, 13 Nov 2026: when the client's rate is FIXED the margin asked is the margin the costing
    //  shows at that rate (there is nothing left to negotiate). "Cost + my margin" adds the negotiation
    //  padding on top instead. The two questions differ on purpose (test book SALA-069: by design).
    $mayCost = $rate * (1 - $tm / 100);
    $direct = strtoupper((string)($h['load_on'] ?? 'COST')) === 'RATE' ? $mayCost - $before * $load / 100 : $mayCost / (1 + $load / 100);
    if (strtoupper((string)($h['basis'] ?? 'LONG')) === 'DAILY') {
        $dpm = (float)$dpm; if ($dpm < 1 || $dpm > 31) $dpm = ch_days_per_month();
        $direct *= $dpm;                                     // a day's cost → the month's CTC
    }
    $ctc = floor($direct);
    if ($ctc <= 0) return ['err' => 'At ' . fmoney($rate) . ' ' . $unit . ' with a ' . rtrim(rtrim(nf($tm, 2), '0'), '.') . '% margin and this costing\'s loadings ('
        . rtrim(rtrim(nf($load, 2), '0'), '.') . '%), nothing is left for the person\'s pay. Lower the margin, or check the rate.'];
    return ['ctc' => $ctc, 'rate_manual' => round($before, 2), 'unit' => $unit, 'negotiation_pct' => $neg];
}

// ---- Routing ---------------------------------------------------------------
// M16 — ONE door for the module, the same shape as lead_scope_gate() in leads.php.
// The routes name their costing as either `id` or `costing_id`; both are resolved
// here so no route can be reached with the other spelling. A line id is never the
// object being guarded — the costing it belongs to is.
function pc_scope_gate() {
    $id = (int)($_POST['costing_id'] ?? $_GET['costing_id'] ?? $_GET['id'] ?? $_POST['id'] ?? 0);
    if ($id <= 0) return;                       // a list, a new form: no costing named
    try { $office = ops_val("SELECT office_id FROM project_costings WHERE id=?", [$id]); }
    catch (Throwable $e) { return; }            // table not built yet — nothing to guard
    if ($office === false) return;              // no such costing — the route's own answer
    ops_require(scope_office_allows($office), 'This costing is outside your office / branch scope.');
}

function ops_projcosting($route, $method) {
    ops_require(pc_can(), 'You do not have access to project costing.');
    pc_scope_gate();   // M16 — object-level branch scope, before anything reads an id
    pc_migrate();
    $pdo = db();

    // ---- Create ----
    if ($route === 'project-costing-new' && $method === 'POST') {
        ops_require(pc_can_edit(), 'You cannot create a costing.');
        $d = pc_defaults();
        //  What the costing prices (owner, 20 Oct 2026: "tagged with that inquiry
        //  or lead"). An enquiry or lead fills in the customer, branch and
        //  business unit; a costing made from a deal, a quotation or a
        //  recruitment requisition is tagged by that instead. One is required —
        //  a costing tagged to nothing is a sheet nobody can find again.
        $inq = (int)($_POST['inquiry_id'] ?? 0); $lead = (int)($_POST['lead_id'] ?? 0);
        $src = pc_link_source($inq, $lead);
        if (!$inq && !$lead && !(int)($_POST['opportunity_id'] ?? 0) && !(int)($_POST['quote_id'] ?? 0) && !(int)($_POST['requisition_id'] ?? 0)) {
            flash('Say which enquiry or lead this costing is for — pick one under "For".', 'error'); redirect('/project-costings');
        }
        if (!empty($src['err'])) { flash($src['err'], 'error'); redirect('/project-costings'); }
        foreach (['client_id', 'office_id'] as $k) if (!(int)($_POST[$k] ?? 0) && !empty($src[$k])) $_POST[$k] = $src[$k];
        if (trim((string)($_POST['title'] ?? '')) === '' && !empty($src['title'])) $_POST['title'] = $src['title'];
        $baseNo = pc_new_number((int)($_POST['office_id'] ?? 0));
        $code = pc_code_for($baseNo, 0);
        $pdo->prepare("INSERT INTO project_costings
            (code,title,client_id,office_id,site,basis,overhead_pct,insurance_pct,baddebt_pct,contingency_pct,negotiation_pct,
             status,quote_id,opportunity_id,requisition_id,created_by,created_by_user_id,created_at)
            VALUES (?,?,?,?,?,?,?,?,?,?,?, 'DRAFT', ?,?,?,?,?,?)")
            ->execute([$code, trim((string)($_POST['title'] ?? '')) ?: 'Untitled costing',
                (int)($_POST['client_id'] ?? 0) ?: null, (int)($_POST['office_id'] ?? 0) ?: null,
                trim((string)($_POST['site'] ?? '')), strtoupper((string)($_POST['basis'] ?? 'LONG')),
                $d['overhead_pct'], $d['insurance_pct'], $d['baddebt_pct'], $d['contingency_pct'], $d['negotiation_pct'],
                (int)($_POST['quote_id'] ?? 0) ?: null, (int)($_POST['opportunity_id'] ?? 0) ?: null,
                (int)($_POST['requisition_id'] ?? 0) ?: null, user_name(current_user()), (int)(current_user()['id'] ?? 0) ?: null, date('c')]);
        $id = (int)$pdo->lastInsertId();
        $sbu = trim((string)($_POST['sbu'] ?? '')) ?: (string)($src['sbu'] ?? '');
        $pdo->prepare("UPDATE project_costings SET inquiry_id=?, lead_id=?, sbu=?, base_code=?, rev=0 WHERE id=?")
            ->execute([$inq ?: null, ($lead ?: (int)($src['lead_id'] ?? 0)) ?: null, substr($sbu, 0, 20), $baseNo, $id]);
        $seeded = (int)($_POST['quote_id'] ?? 0) ? pc_seed_from_quote($id, (int)$_POST['quote_id']) : 0;
        pc_trail($id, 'Costing ' . $code . ' created by ' . user_name(current_user()));
        flash($seeded ? "$code created from the quotation — its $seeded line" . ($seeded === 1 ? '' : 's') . " are in, at the quoted rate and quantity. Add each role's cost heads to see the margin at that price."
                      : "$code created — add the team roles and their cost heads.");
        redirect('/project-costing?id=' . $id);
    }

    // ---- Save header ----
    if ($route === 'project-costing-save' && $method === 'POST') {
        $id = (int)($_POST['id'] ?? 0); $h = pc_get($id);
        if (!$h) { flash('Costing not found.', 'error'); redirect('/project-costings'); }
        ops_require(pc_can_edit() && !pc_locked($h), 'This costing is locked.');
        pc_settings_save($h, $_POST);
        //  Owner, 13 Nov 2026 — "It said costing is saved but then it shows zero …
        //  Where the saved costing is gone." A role typed in the box above was
        //  thrown away, because this button saved the settings only. The page now
        //  sends the role along, and it is saved here too.
        $msg = 'Settings saved.'; $level = 'success'; $to = '/project-costing?id=' . $id;
        if (pc_post_has_role($_POST)) {
            $r = pc_role_save(pc_get($id), $_POST);
            if ($r['errs']) { $msg .= ' The role is not saved yet — ' . implode(' ', array_slice($r['errs'], 0, 4)); $level = 'error'; $to .= ($r['line_id'] ? '&edit=' . $r['line_id'] : '') . '#add-role'; }
            else $msg = 'Saved — the settings and the role "' . $r['role'] . '".';
        } elseif (!(int)ops_val("SELECT COUNT(*) FROM project_costing_lines WHERE costing_id=?", [$id])) {
            $msg .= ' No role has been added yet, so the totals stay at zero — add one under "＋ Add a role".'; $level = 'warning';
        }
        flash($msg, $level);
        redirect($to);
    }

    // ---- Costing heads: the library and the templates (Masters-level setup) ----
    // Owner, 9 Nov 2026 — "highly configurable as it changes with time". Who
    // changes them: the people who change the Masters lists (docs/02 row 12).
    // Template ids travel as tpl_id: pc_scope_gate() reads `id` as a costing.
    if ($route === 'project-costing-heads') {
        ch_migrate();
        $me = user_name(current_user());
        if ($method === 'POST') {
            ops_require(ch_can_manage(), 'Only an administrator can change the costing heads.');
            $do = (string)($_POST['do'] ?? '');
            $back = '/project-costing-heads';
            if ($do === 'head_save') {
                $raw = $_POST; $raw['of'] = (array)($_POST['of'] ?? []);
                $raw['calc'] = (string)($_POST['amount'] ?? '');
                [$ok, $res] = ch_library_save($raw, (string)($_POST['from'] ?? ''), $me);
                flash($ok ? 'Saved — new roles get this value from ' . fdate((string)$_POST['from']) . '. Costings already made keep the value they were priced with.' : $res, $ok ? 'success' : 'error');
                redirect($back . ($ok ? '#h-' . $res : '#edit'));
            }
            if ($do === 'head_active') {
                ch_library_set_active((string)($_POST['code'] ?? ''), !empty($_POST['on']), $me);
                flash(!empty($_POST['on']) ? 'Brought back.' : 'Retired — it is no longer offered for new roles; costings that use it keep it.');
                redirect($back);
            }
            if ($do === 'dpm') {
                $v = (float)($_POST['dpm'] ?? 0);
                if ($v < 1 || $v > 31) { flash('Working days in a month must be from 1 to 31.', 'error'); redirect($back); }
                setting_set('costing_days_per_month', (string)$v);
                if (function_exists('act_log')) try { act_log('COSTING_HEADS', 0, 'UPDATE', 'Working days in a month for costings set to ' . $v . ' by ' . $me, []); } catch (Throwable $e) {}
                flash('Saved — new roles use ' . $v . ' working days in a month (each role can still change it).');
                redirect($back);
            }
            if ($do === 'template_save' || $do === 'template_from_role') {
                $items = json_decode((string)($_POST['items_json'] ?? '[]'), true);
                [$ok, $res] = ch_template_save((int)($_POST['tpl_id'] ?? 0), (string)($_POST['name'] ?? ''), (string)($_POST['note'] ?? ''), is_array($items) ? $items : [], $me);
                flash($ok ? 'Template saved — pick it under "Start from a template" on any role.' : $res, $ok ? 'success' : 'error');
                $rb = (string)($_POST['back'] ?? '');
                redirect($do === 'template_from_role' && strpos($rb, '/project-costing?') === 0 ? $rb : $back . '#templates');
            }
            if ($do === 'template_active') {
                ch_template_set_active((int)($_POST['tpl_id'] ?? 0), !empty($_POST['on']), $me);
                flash(!empty($_POST['on']) ? 'Template brought back.' : 'Template removed.');
                redirect($back . '#templates');
            }
            redirect($back);
        }
        view('ops/costing_heads', ['lib' => ch_library('9999-12-31', true), 'today' => ch_library(null, true),
            'templates' => ch_templates(true), 'dpm' => ch_days_per_month(), 'canManage' => ch_can_manage(),
            'editCode' => strtoupper((string)($_GET['edit'] ?? ''))]);
        return true;
    }

    // ---- A salary structure from a CTC (nothing is saved) ----
    if ($route === 'project-costing-ctc-heads' && $method === 'POST') {
        header('Content-Type: application/json');
        if (!pc_can_edit()) { echo json_encode(['ok' => false, 'err' => 'You cannot edit costings.']); return true; }
        if (($_POST['mode'] ?? '') === 'rate') {
            // From the rate the client pays: work back to the CTC, then build it.
            $h = pc_get((int)($_POST['costing_id'] ?? 0));
            if (!$h) { echo json_encode(['ok' => false, 'err' => 'Costing not found.']); return true; }
            $b = pc_ctc_from_rate($_POST['rate'] ?? 0, $_POST['margin'] ?? 0, pc_hl($h, ['basis' => (string)($_POST['line_basis'] ?? '')]), $_POST['dpm'] ?? 0);
            if (!empty($b['err'])) { echo json_encode(['ok' => false, 'err' => $b['err']], JSON_UNESCAPED_UNICODE); return true; }
            $r = pc_heads_from_ctc($b['ctc']);
            if (empty($r['err'])) {
                $r['rate_manual'] = $b['rate_manual'];
                $r['note'] = 'At ' . fmoney((float)$_POST['rate']) . ' ' . $b['unit'] . ' and a ' . rtrim(rtrim(nf((float)$_POST['margin'], 2), '0'), '.')
                           . '% margin, you can afford a CTC of ' . fmoney($b['ctc']) . ' a month. The break-up below adds up to it; the rate is fixed at what the ' . Tl('client') . ' pays.'
                           //  The rate is typed once, as the client pays it (14 Nov 2026) — no second "fixed rate" box to explain.
                           . '';
            }
        } else {
            $r = pc_heads_from_ctc($_POST['ctc'] ?? 0);
        }
        echo json_encode(empty($r['err']) ? ['ok' => true] + $r : ['ok' => false, 'err' => $r['err']], JSON_UNESCAPED_UNICODE);
        return true;
    }

    // ---- Live figures while a role is being edited (nothing is saved) ----
    if ($route === 'project-costing-line-preview' && $method === 'POST') {
        $cid = (int)($_POST['costing_id'] ?? 0); $h = pc_get($cid);
        header('Content-Type: application/json');
        if (!$h) { echo json_encode(['ok' => false, 'errors' => ['Costing not found.']]); return true; }
        [$line, $errs, $ev] = pc_line_from_post($_POST, $h);
        $c = pc_line_calc($line, $h);
        echo json_encode(['ok' => !$errs, 'errors' => $errs, 'rows' => $ev['rows'], 'by_grp' => $ev['by_grp'],
            'direct' => $c['direct'], 'pay' => $c['pay'], 'once' => $c['oneoff'], 'loaded' => $c['loaded'], 'rate' => $c['proposed'],
            'revenue' => $c['revenue'], 'cost' => $c['cost'], 'profit' => $c['profit'], 'margin' => $c['margin'],
            'margin_warn' => ($mw = pc_margin_check($line, $h, $c)) ? $mw['words'] : '', 'margin_side' => $mw['side'] ?? ''], JSON_UNESCAPED_UNICODE);
        return true;
    }

    // ---- Add / edit a role line ----
    if ($route === 'project-costing-line-save' && $method === 'POST' && isset($_POST['items_json'])) {
        // The heads editor (owner, 9 Nov 2026).
        $cid = (int)($_POST['costing_id'] ?? 0); $h = pc_get($cid);
        if (!$h) { flash('Costing not found.', 'error'); redirect('/project-costings'); }
        ops_require(pc_can_edit() && !pc_locked($h), 'This costing is locked.');
        $lineId = (int)($_POST['line_id'] ?? 0);
        if ($lineId && !ops_one("SELECT id FROM project_costing_lines WHERE id=? AND costing_id=?", [$lineId, $cid])) { flash('Role not found.', 'error'); redirect('/project-costing?id=' . $cid); }
        // Settings changed in the box below travel with this button too (13 Nov 2026).
        $withSettings = !empty($_POST['with_settings']);
        if ($withSettings) { pc_settings_save($h, $_POST); $h = pc_get($cid); }
        $r = pc_role_save($h, $_POST);
        if ($r['errs']) {
            flash(($withSettings ? 'Settings saved. ' : '') . 'The role is not saved yet — ' . implode(' ', array_slice($r['errs'], 0, 4)), 'error');
            redirect('/project-costing?id=' . $cid . ($lineId ? '&edit=' . $lineId : '') . '#add-role');
        }
        flash(($lineId ? 'Role updated' : 'Role added') . ' — "' . $r['role'] . '"' . ($withSettings ? ', and the settings saved.' : '.'));
        redirect('/project-costing?id=' . $cid);
    }
    if ($route === 'project-costing-line-save' && $method === 'POST') {
        $cid = (int)($_POST['costing_id'] ?? 0); $h = pc_get($cid);
        if (!$h) { flash('Costing not found.', 'error'); redirect('/project-costings'); }
        ops_require(pc_can_edit() && !pc_locked($h), 'This costing is locked.');
        // Collect the per-head amounts (only heads that exist in the catalogue).
        $heads = [];
        foreach (array_keys(pc_heads()) as $hk) {
            $val = (float)($_POST['head'][$hk] ?? 0);
            if ($val != 0) $heads[$hk] = $val;
        }
        $lineId = (int)($_POST['line_id'] ?? 0);
        $args = [trim((string)($_POST['group_label'] ?? '')), trim((string)($_POST['role_label'] ?? 'Role')),
                 json_encode($heads, JSON_UNESCAPED_UNICODE), (float)($_POST['boq_qty'] ?? 0),
                 (float)($_POST['target_margin'] ?? 0), (float)($_POST['rate_manual'] ?? 0), (float)($_POST['oneoff'] ?? 0)];
        if ($lineId) {
            $pdo->prepare("UPDATE project_costing_lines SET group_label=?, role_label=?, heads=?, boq_qty=?, target_margin=?, rate_manual=?, oneoff=? WHERE id=? AND costing_id=?")
                ->execute(array_merge($args, [$lineId, $cid]));
        } else {
            $seq = (int)ops_val("SELECT COALESCE(MAX(seq),0)+1 FROM project_costing_lines WHERE costing_id=?", [$cid]);
            $pdo->prepare("INSERT INTO project_costing_lines (costing_id,seq,group_label,role_label,heads,boq_qty,target_margin,rate_manual,oneoff,created_at) VALUES (?,?,?,?,?,?,?,?,?,?)")
                ->execute(array_merge([$cid, $seq], $args, [date('c')]));
        }
        $lid = $lineId ?: (int)ops_val("SELECT MAX(id) FROM project_costing_lines WHERE costing_id=?", [$cid]);
        $pdo->prepare("UPDATE project_costing_lines SET headcount=? WHERE id=? AND costing_id=?")->execute([max(1, (int)($_POST['headcount'] ?? 1)), $lid, $cid]);
        pc_restamp($cid);
        flash('Role saved.');
        redirect('/project-costing?id=' . $cid);
    }

    // ---- Delete a line ----
    if ($route === 'project-costing-line-delete' && $method === 'POST') {
        $cid = (int)($_POST['costing_id'] ?? 0); $h = pc_get($cid);
        if ($h && pc_can_edit() && !pc_locked($h)) {
            $pdo->prepare("DELETE FROM project_costing_lines WHERE id=? AND costing_id=?")->execute([(int)($_POST['line_id'] ?? 0), $cid]);
            pc_restamp($cid);
            flash('Role removed.');
        } elseif ($h && pc_locked($h)) {
            //  Say why nothing happened (test book SALA-072).
            flash('This costing is locked (' . (function_exists('pc_lock_reason') ? (pc_lock_reason($h) ?: 'submitted for approval') : 'submitted for approval') . '), so its roles cannot be removed. Send it back to draft first.', 'error');
        } elseif ($h) flash('You cannot change this costing.', 'error');
        redirect('/project-costing?id=' . $cid);
    }

    // ---- Status transitions ----
    if (in_array($route, ['project-costing-submit', 'project-costing-approve', 'project-costing-reject', 'project-costing-reopen'], true) && $method === 'POST') {
        $id = (int)($_POST['id'] ?? 0); $h = pc_get($id);
        if (!$h) { flash('Costing not found.', 'error'); redirect('/project-costings'); }
        if (($why = pc_transition_problem($h, $route)) !== '') { flash($why, 'error'); redirect('/project-costing?id=' . $id); }
        if ($route === 'project-costing-submit') {
            ops_require(pc_can_edit(), 'You cannot submit this.');
            pc_restamp($id);
            $pdo->prepare("UPDATE project_costings SET status='SUBMITTED', updated_at=? WHERE id=?")->execute([date('c'), $id]);
            $n = pc_build_approvals(pc_get($id));
            // Tell the people the first level waits for.
            $h2 = pc_get($id); $open = pc_open_levels($id);
            foreach (pc_steps($id) as $s) {
                if (!in_array((int)$s['level'], $open, true)) continue;
                foreach (pc_step_people($s, $h2) as $ap) if (trim((string)($ap['email'] ?? '')) !== '' && function_exists('ops_mail'))
                    ops_mail($ap['email'], 'Approval needed: costing ' . $h2['code'], "Hello,\n\nProject costing {$h2['code']} — {$h2['title']} is waiting for your approval (level {$s['level']}).\nOpen it in " . (function_exists('app_name') ? app_name() : 'the application') . " to approve it or send it back with a reason.\n", '', 'COSTING_APPROVAL');
            }
            $together = function_exists('crm_approval_mode') && crm_approval_mode() === 'together';
            $lv = []; foreach (pc_steps($id) as $s) $lv[] = pc_level_words($s, $h2);
            pc_trail($id, 'Submitted for approval by ' . user_name(current_user()) . ' — ' . $n . ' level' . ($n === 1 ? '' : 's') . ($n > 1 ? ($together ? ', the others at the same time and the last one after them' : ', in order') : ''),
                implode("\n", $lv));
            flash('Costing submitted for approval — ' . $n . ' level' . ($n === 1 ? '' : 's') . ' to pass' . ($n > 1 ? ($together ? ', the others at the same time and the last one after them' : ', in order') : '')
                . ': ' . implode('; ', array_map(fn($x) => $x[0], pc_levels_status($h2))) . '.');
        } elseif ($route === 'project-costing-approve') {
            $openBefore = pc_open_levels($id);
            $r = pc_sign_level($h, (string)($_POST['approval_ref'] ?? ''));
            if ($r === 'APPROVED') flash('Costing approved — a quotation can now be made from it.');
            else {
                //  Tell whoever this signature has just let in (the next level, or top management last).
                $h2 = pc_get($id); $newly = array_diff(pc_open_levels($id), $openBefore); $lvl = implode(', ', pc_open_levels($id));
                foreach (pc_steps($id) as $s) if ($s['status'] === 'PENDING' && in_array((int)$s['level'], $newly, true))
                    foreach (pc_step_people($s, $h2) as $ap) if (trim((string)($ap['email'] ?? '')) !== '' && function_exists('ops_mail'))
                        ops_mail($ap['email'], 'Approval needed: costing ' . $h2['code'], "Hello,\n\nProject costing {$h2['code']} — {$h2['title']} has passed the level below and is waiting for your approval (level {$s['level']}).\n", '', 'COSTING_APPROVAL');
                flash('Your level is signed — it now waits for level ' . $lvl . '.');
            }
        } elseif ($route === 'project-costing-reject') {
            $lvl = pc_my_level($h) ?: pc_current_level($id);
            if ($lvl) $pdo->prepare("UPDATE project_costing_approvals SET status='REJECTED', acted_by=?, acted_at=?, remarks=? WHERE costing_id=? AND level=? AND status='PENDING'")
                ->execute([user_name(current_user()), date('c'), substr(trim((string)($_POST['reject_note'] ?? '')), 0, 400), $id, $lvl]);
            $pdo->prepare("UPDATE project_costings SET status='REJECTED', reject_note=?, updated_at=? WHERE id=?")
                ->execute([trim((string)($_POST['reject_note'] ?? '')), date('c'), $id]);
            pc_trail($id, ($lvl ? 'Level ' . $lvl . ': s' : 'S') . 'ent back by ' . user_name(current_user()), 'Reason: ' . trim((string)($_POST['reject_note'] ?? '')));
            //  Tell the preparer (to revise) and everyone who had already approved it (it comes back to them).
            $told = [];
            foreach (pc_sendback_people($h) as $uid => $why) {
                $u = ops_one("SELECT * FROM users WHERE id=? AND is_active=1", [(int)$uid]); if (!$u) continue;
                $told[] = user_name($u);
                if (trim((string)($u['email'] ?? '')) !== '' && function_exists('ops_mail'))
                    ops_mail($u['email'], 'Costing ' . $h['code'] . ' sent back — to be revised',
                        "Hello,\n\nProject costing {$h['code']} — {$h['title']} was sent back by " . user_name(current_user()) . ($lvl ? " at level $lvl" : '') . ".\n"
                        . 'Reason: ' . trim((string)($_POST['reject_note'] ?? '')) . "\n\n"
                        . ($why === 'prepared it' ? "It is open for you to revise and submit again.\n" : "You had approved it ($why). Once it is revised it comes back to every level, yours included.\n"), '', 'COSTING_APPROVAL');
            }
            if ($told) pc_trail($id, 'Told of the send-back: ' . implode(', ', $told));
            flash('Sent back with comments.' . ($told ? ' ' . implode(', ', $told) . ' ' . (count($told) === 1 ? 'has' : 'have') . ' been told.' : ''), 'warning');
        } else { // reopen to draft — an approval is for the figures approved, so it goes
            //  An approved costing: only the last approver's level or above (14 Nov 2026); otherwise the editors, as before.
            if ($h['status'] === 'APPROVED') ops_require(pc_can_reopen_approved($h), pc_reopen_who_words($h));
            //  Waiting for approval (owner, 14 Nov 2026: "Every approver has a button to reopen the draft"):
            //  only the person who prepared it takes it back; an approver sends it back, with a reason.
            elseif ($h['status'] === 'SUBMITTED') ops_require(pc_is_author($h), 'Only the person who prepared it (' . ($h['created_by'] ?: 'its preparer') . ') can take it back out of approval. As an approver, use "Send back" with a reason.');
            else ops_require(pc_can_edit(), 'You cannot reopen this.');
            $pdo->prepare("DELETE FROM project_costing_approvals WHERE costing_id=?")->execute([$id]);
            $pdo->prepare("UPDATE project_costings SET status='DRAFT', approved_by='', approved_at='', approval_ref='', updated_at=? WHERE id=?")->execute([date('c'), $id]);
            if ($h['status'] === 'APPROVED' && !empty($h['quote_id']) && function_exists('crm_log_change'))
                crm_log_change((int)$h['quote_id'], 'Costing ' . $h['code'] . ' was reopened by ' . user_name(current_user()) . ' — its approval was withdrawn.');
            pc_trail($id, 'Reopened as draft by ' . user_name(current_user()) . ($h['status'] === 'APPROVED' ? ' — its approval was withdrawn' : ($h['status'] === 'SUBMITTED' ? ' — taken back out of approval' : '')));
            flash($h['status'] === 'APPROVED' ? 'Reopened as draft — its approval was withdrawn; submit it again when it is ready.' : 'Reopened as draft.');
        }
        redirect('/project-costing?id=' . $id);
    }

    //  CHANGE THE COSTING FOR A REVISION (owner, 14 Nov 2026: "once the quote is revised … and is
    //  required to revise the costing it shall be editable"). Offered on a revision still being
    //  prepared (draft or sent back) whose costing is locked: it copies that costing as an editable
    //  draft for this revision. The original stays as the record of the earlier price.
    if ($route === 'project-costing-revise' && $method === 'POST') {
        $qid = (int)($_POST['quote_id'] ?? 0);
        $q = $qid ? ops_one("SELECT id, quote_no, rev, status, is_current FROM quotations WHERE id=?", [$qid]) : null;
        if (!$q) { flash('Quotation not found.', 'error'); redirect('/quotes'); }
        ops_require(pc_can_edit(), 'You cannot change costings.');
        $why = pc_revise_problem($qid);
        if ($why !== '') { flash($why, 'error'); redirect('/quote?id=' . $qid . '#costing'); }
        $r = pc_copy_for_revision($qid, $qid);
        if (!$r) { flash('The costing could not be copied.', 'error'); redirect('/quote?id=' . $qid . '#costing'); }
        if (function_exists('crm_log_change')) crm_log_change($qid, 'Costing ' . $r['code'] . ' copied for this revision by ' . user_name(current_user()) . ' — a draft to change and have approved.');
        flash('Costing ' . $r['code'] . ' made for ' . $q['quote_no'] . ' revision ' . (int)$q['rev'] . ' — a draft copy. Change the figures, then submit it for approval; the earlier costing stays as it was.');
        redirect('/project-costing?id=' . $r['id']);
    }

    // ---- Attach / detach a costing to an existing quotation or opportunity ----
    if ($route === 'project-costing-attach' && $method === 'POST') {
        $id = (int)($_POST['costing_id'] ?? 0); $h = pc_get($id);
        if (!$h) { flash('Costing not found.', 'error'); redirect('/project-costings'); }
        ops_require(pc_can_edit() || (function_exists('can') && (can('mod.quotes.edit') || can('mod.hiring.edit'))), 'You cannot link this costing.');
        $qid = isset($_POST['quote_id']) ? (int)$_POST['quote_id'] : null;
        $oid = isset($_POST['opportunity_id']) ? (int)$_POST['opportunity_id'] : null;
        $was = (int)($h['quote_id'] ?? 0); $wasOpp = (int)($h['opportunity_id'] ?? 0);
        $back = (string)($_POST['back'] ?? '');
        // Removing or moving a link that has become the record of a price (13 Nov 2026).
        $why = '';
        if ($qid !== null && $was && $qid !== $was) $why = pc_quote_lock_reason($h);
        if ($why === '' && $oid !== null && $wasOpp && $oid !== $wasOpp) $why = pc_unlink_block_deal($wasOpp);
        if ($why !== '') { flash('Not unlinked — ' . $why, 'error'); redirect($back !== '' ? $back : '/project-costing?id=' . $id); }
        if ($qid !== null) $pdo->prepare("UPDATE project_costings SET quote_id=?, updated_at=? WHERE id=?")->execute([$qid ?: null, date('c'), $id]);
        if ($oid !== null) $pdo->prepare("UPDATE project_costings SET opportunity_id=?, updated_at=? WHERE id=?")->execute([$oid ?: null, date('c'), $id]);
        // Every link and unlink is written down — on the costing, and in the
        // quotation's own history — so a costing unlinked by mistake can be traced
        // and attached again (MOD-REP, owner, 9 Nov 2026).
        $me = user_name(current_user());
        $what = $qid !== null ? ($qid ? 'linked to quotation #' . $qid : 'unlinked from quotation #' . $was) : ($oid ? 'linked to deal #' . $oid : 'unlinked from deal #' . $wasOpp);
        if (function_exists('act_log')) try { act_log('PROJECT_COSTING', $id, 'UPDATE', 'Costing ' . $h['code'] . ' ' . $what . ' by ' . $me, []); } catch (Throwable $e) {}
        if ($qid !== null && function_exists('crm_log_change')) {
            if ($was && !$qid) try { crm_log_change($was, 'Costing ' . $h['code'] . ' was unlinked by ' . $me . '. It is kept in Project costing (filter "Not on a quotation") and can be attached again from this quotation.'); } catch (Throwable $e) {}
            if ($qid) try { crm_log_change($qid, 'Costing ' . $h['code'] . ' was linked by ' . $me . '.'); } catch (Throwable $e) {}
        }
        flash(($qid || $oid) ? 'Costing ' . $h['code'] . ' linked.'
            : 'Costing ' . $h['code'] . ' unlinked — it is not deleted. Find it under Sales → Project costing ("Not on a quotation"), or attach it again with "attach existing…".');
        // Return to wherever the request came from.
        redirect($back !== '' ? $back : '/project-costing?id=' . $id);
    }

    // ---- Generate a quotation from the costing ----
    if ($route === 'project-costing-to-quote' && $method === 'POST') {
        $id = (int)($_POST['id'] ?? 0); $roll = pc_rollup($id);
        if (!$roll) { flash('Costing not found.', 'error'); redirect('/project-costings'); }
        ops_require(function_exists('can') && can('mod.quotes.edit'), 'You cannot create a quotation.');
        // D-11 (the owner, 20 Oct 2026) — a quotation is made only from an approved
        // costing: approval is what makes its prices the company's prices.
        if ((string)$roll['header']['status'] !== 'APPROVED') {
            flash('Make the quotation once this costing is approved — submit it for approval first.', 'error');
            redirect('/project-costing?id=' . $id);
        }
        if (!empty($roll['header']['quote_id'])) { flash('A quotation is already linked to this costing — open it with "View linked quotation".', 'warning'); redirect('/project-costing?id=' . $id . '#use'); }
        //  Revise, or a separate quotation? (owner, 15 Nov 2026) Asked whenever a live quotation exists
        //  for the same enquiry, lead, deal or client.
        $cands = pc_quote_candidates($roll['header']);
        $make = trim((string)($_POST['make'] ?? ''));
        if ($cands && $make === '') {
            flash('Choose first: revise one of the live ' . Tlp('quote') . ' listed, or make a separate new ' . Tl('quote') . '.', 'error');
            redirect('/project-costing?id=' . $id . '#use');
        }
        if (strncmp($make, 'rev:', 4) === 0) {
            $pick = (int)substr($make, 4);
            $cand = null; foreach ($cands as $c) if ((int)$c['id'] === $pick) $cand = $c;
            if (!$cand) { flash('That ' . Tl('quote') . ' can no longer be revised from here (it was won, lost or revised meanwhile). Choose again.', 'error'); redirect('/project-costing?id=' . $id . '#use'); }
            $q = crm_quote_get($pick);
            ops_require(can('crm.quote.create') || can('mod.quotes.edit') || is_master_of('quotes'), 'You cannot revise quotations.');
            if (!crm_quote_can_work($q)) { flash(crm_assignee_words((int)crm_quote_owner_user_id($q), Tl('quote')), 'error'); redirect('/project-costing?id=' . $id . '#use'); }
            $r = pc_revise_quote_from_costing($roll, $q);
            flash($r['no'] . ' revision ' . str_pad((string)$r['rev'], 2, '0', STR_PAD_LEFT) . ' made from this costing — one line per role at its prices. '
                . ($r['kept'] ? $r['kept'] . ' other line' . ($r['kept'] === 1 ? ' was' : 's were') . ' kept from the earlier revision; check them. ' : '')
                . 'The earlier revision stays in the history.');
            redirect('/quote?id=' . $r['id']);
        }
        $r = pc_make_quote($roll);
        if (!empty($r['id'])) {
            pc_trail($id, 'Quotation ' . $r['no'] . ' made from this costing by ' . user_name(current_user()));
            //  A separate quotation although others were live: written down, with the ones it stands beside.
            if ($cands) crm_log_change((int)$r['id'], 'Made as a separate ' . Tl('quote') . ' by ' . user_name(current_user()) . ', although '
                . implode(', ', array_map(fn($c) => $c['quote_no'] . ' (' . ['inquiry' => 'same enquiry', 'lead' => 'same lead', 'deal' => 'same deal', 'client' => 'same client'][$c['match']] . ')', $cands))
                . ' ' . (count($cands) === 1 ? 'was' : 'were') . ' live.');
            flash('Quotation ' . $r['no'] . ' drafted from this costing — review and send.'); redirect('/quote?id=' . $r['id']);
        }
        flash($r['err'] ?? 'Could not create the quotation.', 'error'); redirect('/project-costing?id=' . $id);
    }

    // ---- Raise a hiring request from a won costing (one role, or all) ----
    if ($route === 'project-costing-to-hreq' && $method === 'POST') {
        $cid = (int)($_POST['costing_id'] ?? 0);
        $h = pc_get($cid); if (!$h) { flash('Costing not found.', 'error'); redirect('/project-costings'); }
        ops_require(function_exists('hreq_can_create') ? hreq_can_create() : (function_exists('can') && can('mod.hiring.edit')), 'You cannot raise a hiring request.');
        $ids = !empty($_POST['all']) ? array_map(fn($r) => (int)$r['id'], pc_lines($cid)) : [(int)($_POST['line_id'] ?? 0)];
        $made = []; $msgs = [];
        foreach ($ids as $lid) {
            [$ok, $msg, $hid] = pc_raise_hiring_request($cid, $lid);
            if ($ok) $made[] = $hid; elseif (count($ids) === 1 || strpos($msg, 'already asked for') === false) $msgs[] = $msg;
        }
        if (count($made) === 1 && count($ids) === 1) { flash($msgs ? implode(' ', $msgs) : 'Hiring request created from this costing — check it and press Submit to send it for approval.'); redirect('/hiring-request?id=' . $made[0]); }
        if ($made) { flash(count($made) . ' hiring request(s) created — open each from this page, check it and press Submit to send it for approval.' . ($msgs ? ' ' . implode(' ', array_unique($msgs)) : '')); redirect('/project-costing?id=' . $cid . '#use'); }
        flash($msgs ? implode(' ', array_unique($msgs)) : 'Every role is already asked for.', 'error');
        redirect('/project-costing?id=' . $cid . '#use');
    }

    // ---- Spawn a recruitment requirement from one role line ----
    if ($route === 'project-costing-to-req' && $method === 'POST') {
        $cid = (int)($_POST['costing_id'] ?? 0); $lineId = (int)($_POST['line_id'] ?? 0);
        $h = pc_get($cid); if (!$h) { flash('Costing not found.', 'error'); redirect('/project-costings'); }
        // M4 correction §1 — name the object. A costing spawns a RECRUITMENT
        // REQUISITION (the direct path); it does not post a marketplace requirement.
        $pcLbl = function_exists('hreq_label') ? hreq_label('requisition') : 'Recruitment Requisition';
        ops_require(function_exists('can') && can('mod.hiring.edit'), 'You cannot create a ' . mb_strtolower($pcLbl) . '.');
        $r = pc_make_requisition($cid, $lineId);
        if (!empty($r['id'])) { flash($pcLbl . ' ' . $r['code'] . ' created from this role, for the people not yet asked for — check the duration.'); redirect('/requisition?id=' . $r['id']); }
        flash($r['err'] ?? ('Could not create the ' . mb_strtolower($pcLbl) . '.'), 'error'); redirect('/project-costing?id=' . $cid);
    }

    // ---- Printable sheet (PDF via the browser's Save-as-PDF) ----
    if ($route === 'project-costing-print') {
        $roll = pc_rollup((int)($_GET['id'] ?? 0));
        if (!$roll) { http_response_code(404); view('notfound'); return true; }
        $client = null;
        if (!empty($roll['header']['client_id'])) $client = ops_one("SELECT * FROM business_partners WHERE id=?", [(int)$roll['header']['client_id']]);
        $roll['client'] = $client; $roll['heads'] = $roll['labels'];
        require __DIR__ . '/../views/ops/project_costing_print.php';
        return true;
    }

    // ---- Views ----
    if ($route === 'project-costing') {
        $id = (int)($_GET['id'] ?? 0); $roll = pc_rollup($id);
        if (!$roll) { http_response_code(404); view('notfound'); return true; }
        pc_link_migrate();
        $chOn = function_exists('ch_library');
        //  Revise or new (15 Nov 2026): the live quotations this costing could revise instead.
        $qc = ((string)$roll['header']['status'] === 'APPROVED' && empty($roll['header']['quote_id'])) ? pc_quote_candidates($roll['header']) : [];
        view('ops/project_costing', ['roll' => $roll, 'heads' => pc_heads(), 'quoteCands' => $qc,
            'chLib' => $chOn ? ch_library() : [], 'chTpls' => $chOn ? ch_templates() : [], 'chManage' => $chOn && ch_can_manage(),
            'clients' => function_exists('clients_list') ? clients_list() : [],
            'offices' => function_exists('offices_list') ? offices_list() : []]);
        return true;
    }

    // list
    // The enquiries and leads a costing can be tagged with — open ones, in scope.
    [$ow, $oa] = function_exists('scope_office_clause') ? scope_office_clause('i.office_id') : ['1=1', []];
    $inqs = ops_all("SELECT i.id, i.inquiry_no, i.client_name, i.subject FROM crm_inquiries i
                     WHERE COALESCE(i.status,'OPEN') <> 'DROPPED' AND $ow ORDER BY i.id DESC LIMIT 300", $oa) ?: [];
    $leads = function_exists('leads_all') ? (leads_try(fn() => leads_all(['status' => 'OPEN'], ' LIMIT 300'), []) ?: []) : [];
    view('ops/project_costings', ['rows' => pc_all(200, ['q' => (string)($_GET['q'] ?? ''), 'link' => (string)($_GET['link'] ?? ''), 'status' => (string)($_GET['status'] ?? '')]),
        'filter' => ['q' => (string)($_GET['q'] ?? ''), 'link' => (string)($_GET['link'] ?? '')],
        'clients' => function_exists('clients_list') ? clients_list() : [],
        'offices' => function_exists('offices_list') ? offices_list() : [],
        'inquiries' => $inqs, 'leads' => $leads,
        'sbuOpts' => function_exists('lk_options_or') ? lk_options_or('sbu', OPS_SBUS) : [],
        'pre' => ['inquiry_id' => (int)($_GET['inquiry_id'] ?? 0), 'lead_id' => (int)($_GET['lead_id'] ?? 0)]]);
    return true;
}
