<?php
// ============================================================================
//  Operations test book, sheet "1 Intake" — release 1 (owner, 29 Nov 2026:
//  "OK for release 1" + decisions 1 "as per your recommendation", 3 "OK").
//
//    OK-08   an old call whose type of inspection is stored as words saves again
//    OK-07   only the office that RAISED a call edits it (and links it)
//    OA-01.1 the contracting office is one of the person's own offices
//    OA-03   the client's status shows the moment it is picked
//    OA-06   linking a contract brings its quotation
//    OA-07   contract number: another client's refused; unregistered → "Save
//            anyway" and a lasting note; the rate says where it came from
//    OK-03 / OK-04 / OA-01.3 / OA-05.2  the form speaks at once (source checks;
//            the browser run is in the robot)
// ============================================================================
t_section('Intake release 1 — inspection call (29 Nov 2026)');

$root = dirname(__DIR__);
$pdo = db();
t_as_admin();

// ---- OK-08 ------------------------------------------------------------------
[$o, $cur] = call_inspection_type_options('Third-party inspection');
t_eq($cur, 'Third-party inspection', 'OK-08 · a type stored as words is kept exactly as saved');
t_ok(isset($o['Third-party inspection']) && strpos($o['Third-party inspection'], '(as saved)') !== false, 'OK-08 · and it has its own option, marked "(as saved)"');
[$o2, $cur2] = call_inspection_type_options('final inspection');
t_eq($cur2, 'FINAL', 'OK-08 · words that match a list entry select that entry (FINAL)');
t_ok(!isset($o2['final inspection']), 'OK-08 · …without adding a second, duplicate option');
[, $cur3] = call_inspection_type_options('WITNESS');
t_eq($cur3, 'WITNESS', 'OK-08 · a code is left alone');
[$o4, $cur4] = call_inspection_type_options('');
t_ok($cur4 === '' && !isset($o4['OTHER']), 'OK-08 · empty stays empty; "Other" is added once by the form, not twice');
$form = (string) file_get_contents($root . '/views/ops/call_form.php');
t_ok(strpos($form, 'call_inspection_type_options($call[\'inspection_type\'] ?? \'\')') !== false, 'OK-08 · the form builds the box from it');

// ---- fixtures: two offices, two coordinators, a client each ----------------
$office = function ($name, $code) use ($pdo) {
    $ex = ops_one("SELECT id FROM offices WHERE name=?", [$name]);
    if ($ex) return (int) $ex['id'];
    $pdo->prepare("INSERT INTO offices (name, code, is_active) VALUES (?,?,1)")->execute([$name, $code]);
    return (int) $pdo->lastInsertId();
};
$ahm = $office('ZZI Ahmedabad', 'ZZIA');
$mum = $office('ZZI Mumbai', 'ZZIM');
$mkClient = function ($name, $branch, $status = 'ACTIVE', $hold = '') use ($pdo) {
    $pdo->prepare("INSERT INTO business_partners (code,legal_name,display_name,home_branch_id,is_client,status,hold_status,hold_reason,created_at)
                   VALUES (?,?,?,?,1,?,?,?,?)")
        ->execute(['ZI' . mt_rand(100000, 999999), $name, $name, $branch, $status, $hold, $hold ? 'ZZI reason' : '', date('c')]);
    return (int) $pdo->lastInsertId();
};
$cliA = $mkClient('ZZI Valves', $ahm);
$cliB = $mkClient('ZZI Refinery', $ahm);
$cliHold = $mkClient('ZZI Paused', $ahm, 'ACTIVE', 'HOLD');
$cliProspect = $mkClient('ZZI Prospect', $ahm, 'PROSPECT');
$mkUser = function ($username, $office) use ($pdo) {
    $pdo->prepare("INSERT INTO users (username,password_hash,first_name,last_name,role,is_superuser,is_active,home_office_id,scope_offices)
                   VALUES (?,?,'ZZI',?,'COORDINATOR',0,1,?,?)")
        ->execute([$username, password_hash('x' . bin2hex(random_bytes(6)), PASSWORD_BCRYPT), $username, $office, (string) $office]);
    return (int) $pdo->lastInsertId();
};
$ahmCo = $mkUser('zzi_ahm_coord', $ahm);
$mumCo = $mkUser('zzi_mum_coord', $mum);
$becomes = function ($id) { $_SESSION['uid'] = $id; current_user(true); ua(true); };
$mkCall = function ($code, $client, $ibo, $exec, array $f = []) use ($pdo) {
    $row = array_merge(['call_code' => $code, 'client_id' => $client, 'ibo_office_id' => $ibo, 'executing_office_id' => $exec,
                        'sbu' => '', 'status' => 'OPEN', 'created_at' => date('c')], $f);
    $pdo->prepare("INSERT INTO calls (" . implode(',', array_keys($row)) . ") VALUES (" . implode(',', array_fill(0, count($row), '?')) . ")")->execute(array_values($row));
    return (int) $pdo->lastInsertId();
};
$fwd = $mkCall('ZZI-CALL-1', $cliA, $ahm, $mum);          // raised by Ahmedabad, forwarded to Mumbai
$own = $mkCall('ZZI-CALL-2', $cliA, $ahm, $ahm);
$noIbo = $mkCall('ZZI-CALL-3', $cliA, null, $mum);       // never named a contracting office
$row = fn($id) => ops_one("SELECT * FROM calls WHERE id=?", [$id]);

try {
    // ---- OK-07 ----------------------------------------------------------------
    $becomes($mumCo);
    t_ok(!is_master(), 'ARMING · running as a real Mumbai coordinator');
    t_ok(call_view_scope_allows($row($fwd)), 'OK-07 · Mumbai still OPENS the Ahmedabad call forwarded to it');
    t_ok(call_exec_scope_allows($row($fwd)), 'OK-07 · …and still RUNS it (allocate, status)');
    t_ok(!call_edit_scope_allows($row($fwd)), 'OK-07 · …but does not EDIT it — only the raising office does');
    t_ok(call_edit_scope_allows($row($noIbo)), 'OK-07 · a call that never named a contracting office belongs to its executing office, as before');
    $becomes($ahmCo);
    t_ok(call_edit_scope_allows($row($fwd)) && call_edit_scope_allows($row($own)), 'OK-07 · Ahmedabad edits the calls it raised, forwarded or not');
    t_ok(!call_edit_scope_allows($row($noIbo)), 'OK-07 · and not a Mumbai call it did not raise');
    t_as_admin();
    t_ok(call_edit_scope_allows($row($fwd)), 'OK-07 · Master Admin unchanged');
    $ops = (string) file_get_contents($root . '/lib/ops.php');
    t_ok(preg_match("~route === 'call-edit'\).{0,900}call_edit_scope_allows\(\\\$call\)~s", $ops) === 1, 'OK-07 · the edit door asks it before the form is shown or saved');
    $ctr = (string) file_get_contents($root . '/lib/contracts.php');
    t_ok(strpos($ctr, "!call_edit_scope_allows(\$lc)") !== false, 'OK-07 · linking a contract / PO asks the same (it changes what the call was sold under)');
    $det = (string) file_get_contents($root . '/views/ops/call_detail.php');
    t_ok(substr_count($det, '$canEditCall') >= 4, 'OK-07 · the call page hides Edit / Set the quotation / Add it from the other office');

    // ---- OA-01.1 ----------------------------------------------------------------
    $becomes($ahmCo);
    $offs = ops_all("SELECT * FROM offices WHERE id IN (?,?)", [$ahm, $mum]);
    $ids = array_map(fn($o) => (int) $o['id'], call_contracting_offices($offs));
    t_eq($ids, [$ahm], 'OA-01.1 · an Ahmedabad coordinator is offered only Ahmedabad as the contracting office');
    $ids2 = array_map(fn($o) => (int) $o['id'], call_contracting_offices($offs, $mum));
    t_ok(in_array($mum, $ids2, true), 'OA-01.1 · an office already on the call stays visible (marked), so nothing changes silently');
    t_ok(strpos($ops, 'You can raise \' . Tlp(\'call\') . \' only for your own \'') !== false && strpos($ops, '$iboChanged && !scope_allows($mngOffice)') !== false,
         'OA-01.1 · the save refuses another office as contracting office, with the way forward (use the executing office)');

    // ---- OA-03 ------------------------------------------------------------------
    t_as_admin();
    $fl = call_client_flags(ops_all("SELECT id FROM business_partners WHERE legal_name LIKE 'ZZI %'"));
    t_ok(($fl[$cliHold]['lvl'] ?? '') === 'stop' && strpos($fl[$cliHold]['txt'], 'on hold') !== false, 'OA-03 · a client on hold is flagged "stop" with the reason, the same words as the save');
    t_ok(($fl[$cliProspect]['lvl'] ?? '') === 'info' && strpos($fl[$cliProspect]['txt'], 'Prospect') !== false, 'OA-03 · a prospect is shown as information, not a block');
    t_ok(!empty($fl[$cliA]['last']), 'OA-03 · a client with calls shows the date of the last one');
    t_ok(!isset($fl[$cliB]['lvl']) || $fl[$cliB]['lvl'] === '', 'OA-03 · an active client with nothing to say gets no warning');
    t_ok(strpos($form, 'id="client_flag"') !== false && strpos($form, 'call_client_flags($clients)') !== false, 'OA-03 · the form shows it under the client box on pick');

    // ---- OA-07: contract checks + note ------------------------------------------
    t_ok(strpos($ops, "belongs to ' . (\$owner ?: 'another '") !== false, 'OA-07 · another client\'s contract number is refused, naming its owner');
    t_ok(strpos($ops, "'contract_unreg_ok'") !== false && strpos($form, '$contractAck[\'field\']') !== false, 'OA-07 · an unregistered number needs the "Save anyway" tick');
    t_ok(strpos($ops, "'contract_open_ok'") !== false, 'OA-07 · Master Admin is asked to tick for a contract not yet opened, instead of the check being skipped silently');
    $g = call_contract_gap(['contract_number' => 'ZZI-NOT-REGISTERED-1', 'quotation_id' => 0]);
    t_eq($g['kind'] ?? '', 'UNREGISTERED', 'OA-07 · a call carrying an unregistered number keeps saying so');
    //  Release 2 (29 Nov 2026): shown inside the "Sold under" contract box.
    t_ok(strpos($det, 'Contract not in the register') !== false, 'OA-07 · named on the call page (contract box)');
    t_ok(strpos($form, 'id="rate_src"') !== false && strpos($ops, "\$call['_rate_from']") !== false, 'OA-07 · a rate filled from the PO says so under the rate box');

    // ---- OA-06: linking a contract brings its quotation -------------------------
    $pdo->prepare("INSERT INTO quotations (quote_no, rev, client_id, status, is_current, created_at) VALUES ('ZZI-Q-1',0,?, 'ACCEPTED',1,?)")->execute([$cliA, date('c')]);
    $qid = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO partner_contracts (partner_id, contract_number, quotation_id, open_status, is_active, start_date, end_date)
                   VALUES (?,?,?,'OPEN',1,?,?)")->execute([$cliA, 'ZZI-CT-1', $qid, date('Y-m-d', strtotime('-2 days')), date('Y-m-d', strtotime('+200 days'))]);
    $ctid = (int) $pdo->lastInsertId();
    $r = call_link_commercial($own, $ctid, 0);
    $after = $row($own);
    t_ok(!empty($r['ok']) && $after['contract_number'] === 'ZZI-CT-1' && (int) $after['quotation_id'] === $qid, 'OA-06 · linking the contract also sets its quotation');
    $pdo->prepare("UPDATE calls SET contract_number='', quotation_id=? WHERE id=?")->execute([$qid, $fwd]);
    call_link_commercial($fwd, $ctid, 0);
    t_eq((int) $row($fwd)['quotation_id'], $qid, 'OA-06 · a quotation already on the call is never replaced');

    // ---- the form speaks at once (browser run in the robot) ---------------------
    $js = (string) file_get_contents($root . '/assets/js/app.js');
    t_ok(strpos($form, 'data-tabs-save="ready"') !== false && strpos($js, "var saveReady = wrap.getAttribute('data-tabs-save') === 'ready'") !== false, 'OA-01.3 · Save on every step, grey until every * box is filled');
    t_ok(strpos($js, "'Still needed to save: '") !== false, 'OA-01.3 · the line under Save names what is missing and its step');
    t_ok(strpos($js, 'var markInvalid = function (el)') !== false && strpos($form, 'data-invalid-msg="Above the company') !== false, 'OK-04 · a refused rate is ringed with its reason, which stays on screen');
    t_ok(strpos($form, 'id="recv_date_msg"') !== false && strpos($form, 'id="req_date_msg"') !== false && strpos($form, 'already past') !== false, 'OK-03 · the two date rules speak as the date is typed; a past required date is pointed out, not refused');

    // ---- docs agree ---------------------------------------------------------------
    $doc = (string) file_get_contents(dirname($root) . '/docs/02-permission-matrix.md');
    t_ok(strpos($doc, 'call_edit_scope_allows') !== false, 'docs/02 records who may edit a call (raising office)');
} finally {
    t_as_admin();
    $pdo->exec("DELETE FROM calls WHERE call_code LIKE 'ZZI-CALL-%'");
    $pdo->exec("DELETE FROM partner_contracts WHERE contract_number LIKE 'ZZI-CT-%'");
    $pdo->exec("DELETE FROM quotations WHERE quote_no LIKE 'ZZI-Q-%'");
    $pdo->exec("DELETE FROM business_partners WHERE legal_name LIKE 'ZZI %'");
    $pdo->exec("DELETE FROM users WHERE username LIKE 'zzi_%'");
    $pdo->exec("DELETE FROM offices WHERE name LIKE 'ZZI %'");
    if (function_exists('t_as_nobody')) t_as_nobody();
}
