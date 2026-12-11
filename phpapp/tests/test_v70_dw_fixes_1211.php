<?php
// ============================================================================
//  V70 (owner, 11 Dec 2026 — Demo week results)
//  DW-12 · a client's rejection reached nobody: the e-mail went to people's NAMES. It now goes to
//          their e-mail addresses (plus the work order's coordinator on a rejection), and the
//          coordinator's Home shows "📬 IR-… rejected by …" until the report is sent back.
//  DW-22 · "Work done, not yet billed" is its own tile on the Management dashboard.
//  DW-25 · Inter-office credit: an "Expected" tile naming the work order not allocated yet.
//  DW-14 · the Assignment register is found by name (Go to…) and in the Operations "Work" menu.
// ============================================================================
t_section('V70 · rejection notice, not-billed tile, expected credit tile, assignment register');
$root = dirname(__DIR__);
$pdo = db(); $tag = 'v70' . getmypid();
$src = fn($f) => (string) file_get_contents($root . '/' . $f);
$now = date('c');
t_as_admin();
rcr_migrate();
if (function_exists('idems_migrate')) idems_migrate();

// ---- DW-12 · who the rejection e-mail goes to ----------------------------------------------------
$mkUser = function ($first, $last, $email) use ($pdo, $tag) {
    $pdo->prepare("INSERT INTO users (username, password_hash, first_name, last_name, email, role, is_active) VALUES (?,?,?,?,?,'COORDINATOR',1)")
        ->execute([strtolower($first) . $tag, 'x', $first, $last, $email]);
    return (int) $pdo->lastInsertId();
};
$uAuth = $mkUser('Auth' . $tag, 'Writer', "auth.$tag@example.test");
$uAppr = $mkUser('Appr' . $tag, 'Checker', "appr.$tag@example.test");
$uCoord = $mkUser('Coord' . $tag, 'Desk', "coord.$tag@example.test");
$pdo->prepare("INSERT INTO business_partners (legal_name, display_name, is_client, status, created_at) VALUES (?,?,1,'ACTIVE',?)")->execute(["Cl $tag", "Cl $tag", $now]);
$CL = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO calls (call_code, client_id, coordinator_id, status, created_at) VALUES (?,?,?,'ALLOCATED',?)")->execute(["C-$tag", $CL, $uCoord, $now]);
$CALL = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO report_docs (irn, status, finalized, client_id, call_id, rev, deleted, created_by, approved_by, finalized_by, created_at, updated_at)
               VALUES (?, 'ISSUED', 1, ?, ?, 0, 0, ?, ?, ?, ?, ?)")
    ->execute(["IR-$tag", $CL, $CALL, "Auth$tag Writer", "Appr$tag Checker", "Appr$tag Checker", $now, $now]);
$DOC = (int) $pdo->lastInsertId();
$doc = ops_one("SELECT * FROM report_docs WHERE id=?", [$DOC]);

$to = rcr_notify_addresses($doc, true);
sort($to);
t_eq($to, ["appr.$tag@example.test", "auth.$tag@example.test", "coord.$tag@example.test"], 'DW-12 · a rejection goes to the author, approver/issuer and the work order\'s coordinator — by e-mail address');
t_ok(!array_filter($to, fn($a) => strpos($a, '@') === false), 'DW-12 · … never to a bare name (the fault: "Neha Shah" as the address)');
$toAcc = rcr_notify_addresses($doc, false);
t_ok(!in_array("coord.$tag@example.test", $toAcc, true) && in_array("auth.$tag@example.test", $toAcc, true), 'DW-12 · an acceptance does not add the coordinator (no extra mail)');
$pdo->prepare("UPDATE users SET is_active=0 WHERE id=?")->execute([$uAppr]);
t_ok(!in_array("appr.$tag@example.test", rcr_notify_addresses($doc, true), true), 'DW-12 · a person who has left (inactive) is not mailed');
$pdo->prepare("UPDATE users SET is_active=1 WHERE id=?")->execute([$uAppr]);

$sent = [];
$GLOBALS['__mail_capture'] = function ($t, $s) use (&$sent) { $sent[] = [$t, $s]; };
rcr_notify($doc, 'REJECTED', 'OTHER', 'Please add the heat numbers (example)', ['name' => 'Client Person', 'email' => 'cp@example.test']);
unset($GLOBALS['__mail_capture']);
$addrs = array_column($sent, 0); sort($addrs);
t_eq($addrs, ["appr.$tag@example.test", "auth.$tag@example.test", "coord.$tag@example.test"], 'DW-12 · rcr_notify() really sends to those three addresses');
t_ok(strpos((string)($sent[0][1] ?? ''), "IR-$tag REJECTED by the client") !== false, 'DW-12 · … with the report number and "REJECTED" in the subject');

// ---- DW-12 · the coordinator's Home line -----------------------------------------------------------
$pdo->prepare("INSERT INTO report_client_reviews (report_doc_id, rev, partner_id, decided_by_name, decision, reason, note, decided_at) VALUES (?,0,?,?,?,?,?,?)")
    ->execute([$DOC, $CL, 'Client Person', 'REJECTED', 'OTHER', 'Please add the heat numbers (example)', $now]);
$rows = array_values(array_filter(rcr_rejected_to_send_back(200), fn($r) => (int)$r['doc_id'] === $DOC));
t_eq(count($rows), 1, 'DW-12 · a rejected issued report is on the "send it back" list');
t_eq($rows[0]['note'] ?? '', 'Please add the heat numbers (example)', 'DW-12 · … with the client\'s own note');
$pdo->prepare("UPDATE report_docs SET revised_by_id=? WHERE id=?")->execute([999999, $DOC]);
t_eq(count(array_filter(rcr_rejected_to_send_back(200), fn($r) => (int)$r['doc_id'] === $DOC)), 0, 'DW-12 · once sent back (Rev n started) it leaves the list');
$pdo->prepare("UPDATE report_docs SET revised_by_id=NULL, rev=1 WHERE id=?")->execute([$DOC]);
t_eq(count(array_filter(rcr_rejected_to_send_back(200), fn($r) => (int)$r['doc_id'] === $DOC)), 0, 'DW-12 · a rejection of an older revision does not show against the new one');
$ch = $src('views/ops/coord_home.php');
t_ok(strpos($ch, 'rcr_rejected_to_send_back(') !== false && strpos($ch, 'rcr_can_view()') !== false, 'DW-12 · the coordinator Home line uses that list, behind the Client acceptance door (no new permission)');
t_ok(strpos($ch, "#client-comment") !== false, 'DW-12 · … and opens the report on its "Send back to the inspector" box');

// ---- DW-22 · Management dashboard tile ------------------------------------------------------------
$mv = $src('views/ops/mis.php');
t_ok(strpos($mv, '<span class="k-lab">Work done, not yet billed</span>') !== false, 'DW-22 · "Work done, not yet billed" is its own tile');
t_ok(strpos($mv, "\$S['notBilled']['amount']") !== false && strpos($mv, 'to invoice · up to') !== false, 'DW-22 · … showing the amount and the jobs to invoice');
t_ok(substr_count($mv, 'work done, not yet billed') === 0, 'DW-22 · … and no longer hidden as a small line under Billed');

// ---- DW-25 · Expected credit tile -----------------------------------------------------------------
$cd = $src('views/ops/_credit_dash.php');
t_ok(strpos($cd, "\$cards['expected'] = ['warn', 'Expected'") !== false, 'DW-25 · an "Expected" tile on Inter-office credit');
t_ok(strpos($cd, "not allocated yet'") !== false && strpos($cd, "implode(', ', \$exCodes)") !== false, 'DW-25 · … naming the work order(s) not allocated yet');
t_ok(strpos($cd, 'Includes <a') === false, 'DW-25 · the easy-to-miss sentence is replaced by the tile');
$rowsX = [['bucket' => 'expected', 'exe' => 1, 'hold' => 2, 'agreed' => true, 'credit_in' => 9000.0, 'call_code' => 'X-1'],
          ['bucket' => 'received', 'exe' => 1, 'hold' => 2, 'agreed' => true, 'credit_in' => 432000.0, 'call_code' => 'X-2']];
$all = credit_dash_sum($rowsX, 'all', null)['amt'];
$parts = credit_dash_sum($rowsX, 'running', null)['amt'] + credit_dash_sum($rowsX, 'pending', null)['amt'] + credit_dash_sum($rowsX, 'received', null)['amt'] + credit_dash_sum($rowsX, 'expected', null)['amt'];
t_eq($parts, $all, 'DW-25 · Running + Not booked yet + Booked + Expected add up to the Total (₹4,41,000 on the demo)');

// ---- DW-14 · Assignment register --------------------------------------------------------------------
$ex = area_bar_group_extras('operations');
t_eq($ex['Work'][0] ?? null, ['/operations#assignments', 'Assignment register', '/operations'], 'DW-14 · the Operations "Work" menu has "Assignment register"');
t_eq(area_bar_group_extras('sales'), [], 'DW-14 · … only on the Operations bar');
t_ok(strpos($src('views/ops/_sxw_ui.php'), 'isset($tiles[$xd])') !== false, 'DW-14 · … shown only to people who can open Operations (same tile check)');
$nav = array_filter(ops_nav_index(true), fn($e) => ($e['url'] ?? '') === '/operations#assignments');
t_ok(count($nav) === 1, 'DW-14 · "Assignment register" is found by name in Go to…');
t_ok(strpos($src('views/ops/_ops_registers.php'), 'id="assignments"') !== false, 'DW-14 · … and lands on the register itself (Backlog & registers tab)');
$t = array_values(array_filter(array_merge(...array_values(area_bar_groups('operations'))), fn($r) => strpos($r, '#') !== false));
t_eq($t, [], 'DW-14 · the screen groups still hold only real screens (every route in exactly one group)');
