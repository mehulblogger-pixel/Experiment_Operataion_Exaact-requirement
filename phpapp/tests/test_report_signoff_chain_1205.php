<?php
// ============================================================================
//  PH-15 b + PH-17 (owner, 5 Dec 2026 — Q1 "as per your recommendation", picture DSPF8c1b "Ok"):
//  the people picked under "Reviewed by" / "Approved by" in the sign-off block ARE the approval
//  steps (reviewer first, then approver); one place to decide; names before, during and after.
// ============================================================================
t_section('Report approval — sign-off picks are the steps, one decision box, names always');
$root = dirname(__DIR__);
$src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$pdo = db(); $tag = 'sc' . getmypid(); $prev = $_SESSION ?? [];
$ids = ['usr' => [], 'off' => [], 'typ' => [], 'fld' => [], 'rep' => []];
if (function_exists('idems_migrate')) idems_migrate();
$as = function ($uid) { $_SESSION['uid'] = $uid; current_user(true); if (function_exists('ua')) ua(true); };
try {
    $pdo->prepare("INSERT INTO offices (name, code) VALUES (?,?)")->execute(["O-$tag", 'SC' . substr($tag, -3)]);
    $O = $ids['off'][] = (int) $pdo->lastInsertId();
    $mkU = function ($n, $role) use ($pdo, &$ids, $O) {
        $pdo->prepare("INSERT INTO users (username, first_name, last_name, role, is_active, home_office_id, scope_offices) VALUES (?,?,?,?,1,?,?)")->execute([$n, $n, 'Q', $role, $O, (string) $O]);
        return $ids['usr'][] = (int) $pdo->lastInsertId();
    };
    $UR = $mkU("rev_$tag", 'OPERATION_MANAGER'); $UA = $mkU("app_$tag", 'BRANCH_MANAGER');
    $nmR = user_name(ops_one("SELECT * FROM users WHERE id=?", [$UR])); $nmA = user_name(ops_one("SELECT * FROM users WHERE id=?", [$UA]));
    $pdo->prepare("INSERT INTO report_types (code, name) VALUES (?,?)")->execute(["S$tag", "Type $tag"]);
    $T = $ids['typ'][] = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO report_fields (report_type_id, fkey, label, ftype, options, sort_order) VALUES (?,?,?,?,?,1)")->execute([$T, 'signoff', 'Sign-off', 'sigblock', "Prepared by\nReviewed by\nApproved by"]);
    $ids['fld'][] = (int) $pdo->lastInsertId();
    $mkDoc = function ($rev, $app) use ($pdo, &$ids, $T, $O, $tag) {
        $data = ['signoff' => ['Reviewed by' => ['name' => $rev, 'desig' => '', 'date' => ''], 'Approved by' => ['name' => $app, 'desig' => '', 'date' => '']]];
        $pdo->prepare("INSERT INTO report_docs (irn, type_code, report_type_id, office_id, status, data, deleted, created_at) VALUES (?,?,?,?, 'DRAFT', ?, 0, ?)")
            ->execute(['SC-' . count($ids['rep']) . $tag, "S$tag", $T, $O, json_encode($data), date('c')]);
        $id = $ids['rep'][] = (int) $pdo->lastInsertId();
        return ops_one("SELECT * FROM report_docs WHERE id=?", [$id]);
    };
    $okPeople = idems_signoff_people('approve', ['office_id' => $O, 'inspector_id' => 0, 'sbu' => '']);
    if (!isset($okPeople[$nmR]) || !isset($okPeople[$nmA])) {
        t_ok(true, 'this build\'s default roles do not hold the report review right — the pick tests are skipped');
    } else {
        $doc = $mkDoc($nmR, $nmA);
        $p = idems_signoff_picks($doc);
        t_ok($p['has_block'] && (int) $p['review']['uid'] === $UR && (int) $p['approve']['uid'] === $UA, 'the saved sign-off names resolve to their logins');
        $steps = idems_chain_steps($doc);
        t_eq(array_map(fn($s) => [$s['level'], $s['kind'], $s['user']], $steps), [[1, 'SIGNOFF_REVIEW', $UR], [2, 'SIGNOFF_APPROVE', $UA]], 'PH-15 b · the steps are: 1 the reviewer, 2 the approver');
        t_eq(idems_signoff_block($doc), '', 'two different listed people may be submitted');
        $fl = idems_approval_flow($doc, []);
        t_eq(array_map(fn($x) => [$x['word'], $x['name'], $x['status']], $fl['steps']), [['Reviewed by', $nmR, 'PLANNED'], ['Approved by', $nmA, 'PLANNED']], 'PH-17 · before it is submitted the names are already known');
        t_eq(idems_build_approval_chain($doc), 2, 'submit stores two steps (the "No approver could be resolved" refusal is gone)');
        $pdo->prepare("UPDATE report_docs SET status='UNDER_REVIEW', submitted_at=? WHERE id=?")->execute([date('c'), $doc['id']]);
        $doc = ops_one("SELECT * FROM report_docs WHERE id=?", [$doc['id']]);
        $as($UA); t_ok(!idems_can_act_step(idems_current_step($doc['id'])), 'the approver cannot act while the reviewer has not');
        $as($UR); $cur = idems_current_step($doc['id']);
        t_ok(idems_can_act_step($cur) && idems_step_word($cur) === 'Reviewed by', 'the reviewer acts first');
        $fl = idems_approval_flow($doc);
        t_eq([$fl['who'], $fl['pos']], [$nmR, 'step 1 of 2'], 'PH-17 · while waiting: who has it and which step');
        $prov = idems_provenance($doc); $by = []; foreach ($prov as $r) $by[$r['role']] = $r;
        t_ok(($by['Reviewed']['name'] ?? '') === $nmR && ($by['Reviewed']['state'] ?? '') === 'waiting' && ($by['Approved']['name'] ?? '') === $nmA,
             'PH-17 · "Who did what" names the reviewer (waiting) and the approver (next) — never just "pending"');
        ob_start(); idems_render_report_playbook($doc, idems_report_approvals((int) $doc['id']), true); $html = ob_get_clean();
        t_ok(strpos($html, 'Go to my decision') !== false && strpos($html, 'name="decision"') === false, 'PH-17 · the guide has no approve buttons — it opens the Approvals tab');
        $pdo->prepare("UPDATE report_approvals SET status='APPROVED', acted_by=?, acted_at=? WHERE id=?")->execute([$nmR, date('c'), $cur['id']]);
        $as($UA); $cur2 = idems_current_step($doc['id']);
        t_ok(idems_can_act_step($cur2) && idems_step_word($cur2) === 'Approved by', 'then the approver');
        //  the same person in both boxes — refused (question 2 of the picture; recommended)
        $same = $mkDoc($nmR, $nmR);
        t_ok(strpos(idems_signoff_block($same), 'same person') !== false, 'the same person as reviewer and approver is refused, with what to do');
        $bad = $mkDoc('Somebody Not Listed', $nmA);
        t_ok(strpos(idems_signoff_block($bad), 'not (or no longer) on the list') !== false, 'a name that is not on the list is refused, with what to do');
    }
    //  no sign-off picks → exactly the old route (approver under Edit details, rules, mapping)
    $pdo->prepare("INSERT INTO report_docs (irn, type_code, report_type_id, office_id, status, data, approver_user_id, deleted, created_at) VALUES (?,?,?,?, 'DRAFT', '[]', ?, 0, ?)")
        ->execute(["SC-N$tag", "S$tag", $T, $O, $UA, date('c')]);
    $ids['rep'][] = (int) $pdo->lastInsertId();
    $plain = ops_one("SELECT * FROM report_docs WHERE irn=?", ["SC-N$tag"]);
    t_eq(array_map(fn($s) => [$s['level'], $s['kind'], $s['user']], idems_chain_steps($plain)), [[1, 'REPORT_PICK', $UA]], 'nothing picked in the sign-off block: the approver under Edit details, as before');

    $dd = $src('views/ops/idems/doc_detail.php');
    t_ok(substr_count($dd, 'action="/document-approve"') === 1 && strpos($dd, 'id="my-decision"') !== false && strpos($dd, 'data-count="1"') !== false,
         'PH-17 · one approve form on the page ("Your decision"), and the Approvals tab shows a 1 while it waits for you');
    t_ok(strpos($dd, "!(!empty(\$canAct) && !empty(\$curStep) && !empty(\$approvals))") !== false, 'PH-17 · the person deciding does not also get the separate Send-back panel');
    t_ok(strpos($src('views/ops/idems/doc_form.php'), "idems_signoff_picks(\$doc)") !== false, 'PH-15 b · the second "Approver" box is not shown on a form with a sign-off block');
    t_ok(strpos($src('../docs/03-object-lifecycles.md'), 'SIGNOFF_REVIEW') !== false && strpos($src('../docs/02-permission-matrix.md'), 'idems_signoff_picks') !== false, 'Docs and code agree');
} finally {
    $_SESSION = $prev; if (function_exists('current_user')) current_user(true); if (function_exists('ua')) ua(true);
    foreach ($ids['rep'] as $i) { $pdo->prepare("DELETE FROM report_approvals WHERE report_doc_id=?")->execute([$i]); $pdo->prepare("DELETE FROM report_docs WHERE id=?")->execute([$i]); }
    foreach ($ids['fld'] as $i) $pdo->prepare("DELETE FROM report_fields WHERE id=?")->execute([$i]);
    foreach ($ids['typ'] as $i) $pdo->prepare("DELETE FROM report_types WHERE id=?")->execute([$i]);
    foreach ($ids['usr'] as $i) $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$i]);
    foreach ($ids['off'] as $i) $pdo->prepare("DELETE FROM offices WHERE id=?")->execute([$i]);
}
