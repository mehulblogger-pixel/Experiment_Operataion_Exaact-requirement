<?php
// ============================================================================
//  V71 (owner, 11 Dec 2026 — "It is not about the email it must be shown on the dashboard also
//  in application right??"). A client's rejection of an issued report is shown in the app:
//   1. the engineer, once the coordinator has sent it back as the next revision — Home line,
//      "Returned for correction" in My Work, and the banner on the report;
//   2. whoever approved or issued it — a Home line until it is sent back;
//   3. managers with the Client acceptance door — "Client rejections not sent back" under
//      Needs attention (their own offices).
//  No new permission and no new status: the revision is the existing DRAFT made by "Send back".
// ============================================================================
t_section('V71 · client rejection shown in the app (engineer, approver/issuer, managers)');
$root = dirname(__DIR__);
$pdo = db(); $tag = 'v71' . getmypid();
$src = fn($f) => (string) file_get_contents($root . '/' . $f);
$now = date('c');
t_as_admin();
rcr_migrate();
if (function_exists('idems_migrate')) idems_migrate();

// ---- the people -------------------------------------------------------------------------------
$pdo->prepare("INSERT INTO inspectors (name, status, created_at) VALUES (?, 'ACTIVE', ?)")->execute(["Eng $tag", $now]);
$INS = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO inspectors (name, status, created_at) VALUES (?, 'ACTIVE', ?)")->execute(["Other $tag", $now]);
$INS2 = (int) $pdo->lastInsertId();
$mkUser = function ($first, $last, $role, $insId = null) use ($pdo, $tag) {
    $pdo->prepare("INSERT INTO users (username, password_hash, first_name, last_name, email, role, is_active, inspector_id) VALUES (?,?,?,?,?,?,1,?)")
        ->execute([strtolower($first) . $tag, 'x', $first, $last, strtolower($first) . ".$tag@example.test", $role, $insId]);
    return (int) $pdo->lastInsertId();
};
$uAppr  = $mkUser('Appr' . $tag, 'Checker', 'SR_INSPECTOR');
$uIssue = $mkUser('Iss' . $tag, 'Signer', 'OPERATION_MANAGER');
$uNone  = $mkUser('None' . $tag, 'Bystander', 'SR_INSPECTOR');
$appr  = ops_one("SELECT * FROM users WHERE id=?", [$uAppr]);
$issue = ops_one("SELECT * FROM users WHERE id=?", [$uIssue]);
$none  = ops_one("SELECT * FROM users WHERE id=?", [$uNone]);

$pdo->prepare("INSERT INTO business_partners (legal_name, display_name, is_client, status, created_at) VALUES (?,?,1,'ACTIVE',?)")->execute(["Cl $tag", "Cl $tag", $now]);
$CL = (int) $pdo->lastInsertId();

// ---- an issued report, approved by one person and issued by another ----------------------------
$pdo->prepare("INSERT INTO report_docs (irn, status, finalized, client_id, inspector_id, rev, deleted, created_by, approved_by, approver_user_id, finalized_by, created_at, updated_at)
               VALUES (?, 'ISSUED', 1, ?, ?, 0, 0, ?, ?, ?, ?, ?, ?)")
    ->execute(["IR-$tag", $CL, $INS, "Eng $tag", "Appr$tag Checker", $uAppr, "Iss$tag Signer", $now, $now]);
$DOC = (int) $pdo->lastInsertId();
$mine = fn($u) => array_values(array_filter(rcr_rejected_for_me($u, 50), fn($r) => (int)$r['doc_id'] === $DOC));
$sendBack = fn() => array_values(array_filter(rcr_rejected_to_send_back(500), fn($r) => (int)$r['doc_id'] === $DOC));
$attn = function () { foreach (attention_summary() as $a) if ($a['key'] === 'client_rejected') return $a; return null; };

t_eq(count($mine($appr)), 0, '2 · nothing on the approver\'s Home while the client has not answered');
$pdo->prepare("INSERT INTO report_client_reviews (report_doc_id, rev, partner_id, decided_by_name, decision, reason, note, decided_at) VALUES (?,0,?,?,'ACCEPTED','',?,?)")
    ->execute([$DOC, $CL, 'Client Person', '', $now]);
t_eq(count($mine($appr)), 0, '2 · … nor when the client ACCEPTED it');
$pdo->prepare("DELETE FROM report_client_reviews WHERE report_doc_id=?")->execute([$DOC]);

// ---- the client rejects it --------------------------------------------------------------------
$pdo->prepare("INSERT INTO report_client_reviews (report_doc_id, rev, partner_id, decided_by_name, decision, reason, note, decided_at) VALUES (?,0,?,?,'REJECTED','OTHER',?,?)")
    ->execute([$DOC, $CL, 'Client Person', 'Please add the heat numbers (example)', $now]);

$a = $mine($appr);
t_eq(count($a), 1, '2 · the approver sees the rejection on their Home');
t_eq($a[0]['my_part'] ?? '', 'approved', '2 · … worded "you approved it"');
t_eq($a[0]['note'] ?? '', 'Please add the heat numbers (example)', '2 · … with the client\'s own words');
$i = $mine($issue);
t_eq(count($i), 1, '2 · the person who issued it sees it too');
t_eq($i[0]['my_part'] ?? '', 'issued', '2 · … worded "you issued it"');
t_eq(count($mine($none)), 0, '2 · somebody who neither approved nor issued it does not');
$blank = $none; $blank['first_name'] = ''; $blank['last_name'] = ''; $blank['username'] = '';
$pdo->prepare("UPDATE report_docs SET approved_by='' WHERE id=?")->execute([$DOC]);
t_eq(count(array_filter(rcr_rejected_for_me($blank, 50), fn($r) => (int)$r['doc_id'] === $DOC)), 0, '2 · a nameless account never matches a blank "approved by"');
$pdo->prepare("UPDATE report_docs SET approved_by=? WHERE id=?")->execute(["Appr$tag Checker", $DOC]);

$t = $attn();
t_ok($t !== null && $t['n'] >= 1, '3 · managers: "Client rejections not sent back" under Needs attention');
t_eq([$t['url'] ?? '', $t['sev'] ?? ''], ['/report-reviews?f=rejected', 'risk'], '3 · … red, and it opens the rejected list');
t_eq(count(rcr_my_client_revisions($INS, 50)), 0, '1 · the engineer is not told yet — nothing for them to correct until it is sent back');

// ---- the coordinator sends it back: Rev 1 is the existing DRAFT revision ------------------------
$pdo->prepare("INSERT INTO report_docs (irn, status, finalized, client_id, inspector_id, rev, deleted, revises_id, created_at, updated_at)
               VALUES (?, 'DRAFT', 0, ?, ?, 1, 0, ?, ?, ?)")->execute(["IR-$tag/R1", $CL, $INS, $DOC, $now, $now]);
$R1 = (int) $pdo->lastInsertId();
$pdo->prepare("UPDATE report_docs SET revised_by_id=? WHERE id=?")->execute([$R1, $DOC]);

t_eq(count($mine($appr)) + count($mine($issue)), 0, '2 · once sent back, the approver/issuer lines go');
t_eq(count($sendBack()), 0, '3 · … and it leaves the managers\' count');
$e = rcr_my_client_revisions($INS, 50);
t_eq(array_column($e, 'id'), [$R1], '1 · the engineer now sees Rev 1 on their Home');
t_eq($e[0]['note'] ?? '', 'Please add the heat numbers (example)', '1 · … with what the client wrote');
t_eq(count(rcr_my_client_revisions($INS2, 50)), 0, '1 · … and only the engineer on the report');

$n = (int) ops_val("SELECT COUNT(*) FROM report_docs d WHERE d.id=? AND " . rcr_client_revision_sql('d'), [$R1]);
t_eq($n, 1, '1 · Rev 1 counts as "returned for correction"');
$ret = idems_latest_return(ops_one("SELECT * FROM report_docs WHERE id=?", [$R1]));
t_eq($ret['kind'] ?? '', 'client', '1 · the report page shows "rejected by the client after issue"');
t_ok(strpos((string)($ret['reason'] ?? ''), 'heat numbers') !== false && strpos((string)($ret['by'] ?? ''), '(client)') !== false, '1 · … with the client\'s note and name');

// ---- the engineer submits: the line goes -------------------------------------------------------
$pdo->prepare("UPDATE report_docs SET status='SUBMITTED' WHERE id=?")->execute([$R1]);
t_eq(count(rcr_my_client_revisions($INS, 50)), 0, '1 · once submitted again, the engineer\'s line goes');
t_eq((int) ops_val("SELECT COUNT(*) FROM report_docs d WHERE d.id=? AND " . rcr_client_revision_sql('d'), [$R1]), 0, '1 · … and it is no longer "returned for correction"');

// ---- an ordinary new revision (no client rejection) is not counted ------------------------------
$pdo->prepare("INSERT INTO report_docs (irn, status, finalized, client_id, inspector_id, rev, deleted, created_at, updated_at) VALUES (?, 'ISSUED', 1, ?, ?, 0, 0, ?, ?)")
    ->execute(["IR2-$tag", $CL, $INS, $now, $now]);
$D2 = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO report_docs (irn, status, finalized, client_id, inspector_id, rev, deleted, revises_id, created_at, updated_at) VALUES (?, 'DRAFT', 0, ?, ?, 1, 0, ?, ?, ?)")
    ->execute(["IR2-$tag/R1", $CL, $INS, $D2, $now, $now]);
$D2R = (int) $pdo->lastInsertId();
t_eq((int) ops_val("SELECT COUNT(*) FROM report_docs d WHERE d.id=? AND " . rcr_client_revision_sql('d'), [$D2R]), 0, '1 · a revision nobody rejected is not "returned"');

// ---- the screens use these, behind existing doors ------------------------------------------------
$dash = $src('views/dashboard.php');
t_ok(strpos($dash, 'rcr_my_client_revisions(') !== false && strpos($dash, 'Correct it and submit again.') !== false, '1 · the Home line for the engineer');
t_ok(strpos($dash, 'rcr_rejected_for_me(') !== false && strpos($dash, 'The coordinator sends it back to the inspector.') !== false, '2 · the Home line for the approver/issuer');
t_ok(strpos($dash, "'Client rejections not yet acknowledged'") !== false, '3 · the older tile now says what it counts (not yet acknowledged)');
$ops = $src('lib/ops.php');
t_ok(preg_match("/rcr_can_view\(\) && function_exists\('rcr_rejected_to_send_back'\)/", $ops) === 1, '3 · the Needs attention tile sits behind the Client acceptance door (no new permission)');
t_ok(strpos($src('lib/idems.php'), "rcr_client_revision_sql('d')") !== false, '1 · "Returned for correction" in My Work includes it');
t_ok(strpos($src('views/ops/idems/doc_detail.php'), "'client'=>'rejected by the client after issue") !== false, '1 · the report banner wording');
