<?php
// ============================================================================
//  V67 (owner, 10 Dec 2026): "I want error proof, less work, fast and prompt, ease to
//  prepare and issue this all documents."
//  A · pending / hold never stop the report (they stop the Release Note); three hard stops
//  B · "✨ Prepare report" fills the boxes and suggests the result
//  C · a QAP Excel / CSV is read by its headings, no AI
//  D · Previously passed + Balance worked out both ways
//  G · "📤 Issue & send to client" with the supporting documents ticked; Distribution kept
//  H · while a reviewer / approver holds it only they send it back; the client's comment
//      lets the coordinator send it back (as the next revision)
// ============================================================================
t_section('V67 · error-proof, less work: prepare and issue reports');
$root = dirname(__DIR__);
$pdo = db(); $tag = 'v67' . getmypid();
if (function_exists('idems_migrate')) idems_migrate();
$engine = $GLOBALS['__test_engine'] ?? 'sqlite';
$env = $engine === 'sqlite'
    ? 'DB_DRIVER=sqlite SQLITE_PATH=' . escapeshellarg((string) getenv('SQLITE_PATH'))
    : 'DB_DRIVER=mysql DB_HOST=' . escapeshellarg((string) getenv('DB_HOST')) . ' DB_NAME=' . escapeshellarg((string) getenv('DB_NAME'))
      . ' DB_USER=' . escapeshellarg((string) getenv('DB_USER')) . ' DB_PASS=' . escapeshellarg((string) getenv('DB_PASS'));
$drive = function ($uid, $route, $method, array $get, array $post, array $needles = []) use ($root, $env) {
    $cmd = $env . ' php ' . escapeshellarg($root . '/tests/_sales_route_worker.php') . ' ' . (int) $uid . ' ' . escapeshellarg($route)
         . ' ' . $method . ' ' . escapeshellarg(json_encode((object) $get)) . ' ' . escapeshellarg(json_encode((object) $post)) . ' ' . escapeshellarg(json_encode($needles));
    $raw = (string) shell_exec($cmd . ' 2>&1');
    foreach (array_reverse(explode("\n", trim($raw))) as $l) { $d = json_decode(trim($l), true); if (is_array($d)) return $d; }
    return ['flash' => [], 'done' => 'no-json', 'error' => substr($raw, 0, 300)];
};
$flashText = fn($r) => implode(' | ', array_map(fn($f) => (string) ($f['text'] ?? $f[0] ?? ''), (array) ($r['flash'] ?? [])));

// ---- the inspection form ---------------------------------------------------------------
$pdo->prepare("INSERT INTO report_types (code, name) VALUES (?,?)")->execute(["I$tag", "IR $tag"]); $T = (int) $pdo->lastInsertId();
idems_install_inspection_sections($T);
$fields = idems_fields($T);
$tabs = idems_easy_tables($fields);
t_ok(!empty($tabs['items']) && !empty($tabs['scope']) && !empty($tabs['instruments']), 'the items, scope and instruments tables are found on the inspection form');
$ic = $tabs['items']['cols'] ?? [];
t_ok(!empty($ic['prev']) && !empty($ic['balance']) && !empty($ic['balance_offer']), 'D · the items table carries "Previously passed", "Balance" and "Balance in this offer"');
t_ok(strpos(IDEMS_PO_ITEMS_COLS, 'Previously passed Qty|number') !== false && strpos(IDEMS_PO_ITEMS_COLS_V66, 'Previously passed') === false, 'D · new forms get the two new columns; the V66 layout is kept for the one-time upgrade');
$ik = $tabs['items']['fkey'];

// ---- D · balance both ways, previously passed from the earlier report ----------------------
$pdo->prepare("INSERT INTO business_partners (display_name, legal_name) VALUES (?,?)")->execute(["Client $tag", "Client $tag"]); $CL = (int) $pdo->lastInsertId();
$row = function ($po, $prev, $off, $pas, $rej, $hld) use ($ic) {
    $r = [$ic['po_sr'] => '1', $ic['desc'] => 'Gate valve 4"', $ic['po_qty'] => (string) $po, $ic['offered'] => (string) $off, $ic['passed'] => (string) $pas,
          $ic['rejected'] => (string) $rej, $ic['hold'] => (string) $hld];
    if ($prev !== null) $r[$ic['prev']] = (string) $prev;
    return $r;
};
$ins = function ($irn, $status, array $data) use ($pdo, $T, $tag, $CL) {
    $pdo->prepare("INSERT INTO report_docs (irn, type_code, report_type_id, status, data, deleted, client_id, po_ref, created_at, updated_at) VALUES (?,?,?,?,?,0,?,?,?,?)")
        ->execute([$irn, "I$tag", $T, $status, json_encode($data), $CL, "PO-$tag", date('c'), date('c')]);
    return (int) $pdo->lastInsertId();
};
$D1 = $ins("IR1-$tag", 'ISSUED', [$ik => [$row(100, 0, 40, 30, 0, 0)]]);
$pdo->prepare("UPDATE report_docs SET finalized=1 WHERE id=?")->execute([$D1]);
$D2 = $ins("IR2-$tag", 'DRAFT', []);
$doc2 = ops_one("SELECT * FROM report_docs WHERE id=?", [$D2]);
$out = idems_easy_fill_quantities($doc2, $fields, [$ik => [$row(100, null, 50, 45, 3, 2)]]);
$r2 = $out[$ik][0];
t_eq((string) $r2[$ic['prev']], '30', 'D · "Previously passed" fills in from the earlier report on the same PO (30)');
t_eq((string) $r2[$ic['balance']], '25', 'D · Balance = PO 100 − previously passed 30 − passed now 45 = 25');
t_eq((string) $r2[$ic['balance_offer']], '0', 'D · Balance in this offer = offered 50 − passed 45 − rejected 3 − hold 2 = 0');
t_ok(idems_easy_po_complete($fields, $out) === false, 'D · 25 still to come — the order is not complete (Interim)');
t_ok(idems_easy_po_complete($fields, [$ik => [$row(100, 30, 70, 70, 0, 0)]]) === true, 'D · everything passed — the order is complete (Final)');

// ---- A · the hard stops and the warnings --------------------------------------------------
$bad = [$ik => [$row(100, 30, 50, 45, 6, 2)]];      // 53 > 50 offered
$chk = idems_easy_adjust_checks([['key' => 'photos', 'label' => 'Photos', 'status' => 'FAIL', 'detail' => 'none']], $doc2, $fields, $bad);
$by = []; foreach ($chk as $c) $by[$c['key']] = $c;
t_eq($by['qty_sum']['status'] ?? '', 'FAIL', 'A · passed + rejected + hold above the offered quantity STOPS the report (' . ($by['qty_sum']['detail'] ?? '') . ')');
t_eq($by['photos']['status'] ?? '', 'WARN', 'A · no photos is a warning only — the report can still go');
$chk = idems_easy_adjust_checks([], $doc2, $fields, [$ik => []]);
$by = []; foreach ($chk as $c) $by[$c['key']] = $c;
t_eq($by['items']['status'] ?? '', 'FAIL', 'A · an empty item table STOPS the report');

// ---- B · Prepare report suggests the result -------------------------------------------------
$prep = idems_easy_prepare($doc2, [['description of activity' => 'Hydro test', 'disposition' => 'Rejected', 'observation' => 'leak at flange']], [], '');
t_eq($prep['result'] ?? '', 'REJECTED', 'B · a rejected activity → the suggested result is Rejected');
$prep = idems_easy_prepare($doc2, [['description of activity' => 'Visual', 'disposition' => 'Accepted', 'observation' => 'ok'], ['description of activity' => 'Hydro', 'disposition' => 'Hold', 'observation' => 'pending']], [], '');
t_eq($prep['result'] ?? '', 'ACCEPTED_COND', 'B · an activity on hold → Accepted with conditions');
t_ok(!empty($prep['boxes']), 'B · the text boxes come back filled for the inspector to read and edit');

// ---- C · QAP from a CSV, by its headings ----------------------------------------------------
$csv = "Sr No,Activity,Quantum of check,TPI,Acceptance criteria\n1,Raw material,,,\n,Chemical analysis,100%,R,ASTM A105\n,Visual check,100%,W,MSS SP-55\n";
$q = idems_easy_qap_from_sheet('text/csv', $csv, 'qap.csv');
t_eq(count($q), 3, 'C · three QAP rows read from the CSV');
t_eq(($q[1]['inspection_type'] ?? '') . '/' . ($q[2]['inspection_type'] ?? ''), 'Review/Witness', 'C · R / W codes become Review / Witness');
t_eq((string) ($q[1]['clause'] ?? ''), '1', 'C · the clause on a heading line carries down to the rows under it');

// ---- G · Issue & send to client -----------------------------------------------------------
$BOSS = (int) ops_val("SELECT id FROM users WHERE is_superuser=1 AND is_active=1 ORDER BY id LIMIT 1");
$D3 = $ins("IR3-$tag", 'APPROVED', [$ik => [$row(100, 30, 70, 70, 0, 0)]]);
$pdo->prepare("INSERT INTO report_approvals (report_doc_id, level, status, acted_by, acted_at) VALUES (?,1,'APPROVED','Approver',?)")->execute([$D3, date('c')]);
$pdo->prepare("INSERT INTO report_files (report_doc_id,field_key,kind,file_name,mime,data,created_by,created_at) VALUES (?,?,?,?,?,?,?,?)")
    ->execute([$D3, '', 'file', 'MTC heat 4471.pdf', 'application/pdf', base64_encode('%PDF-1.4 test certificate'), 'test', date('c')]);
$F1 = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO report_files (report_doc_id,field_key,kind,file_name,mime,data,created_by,created_at) VALUES (?,?,?,?,?,?,?,?)")
    ->execute([$D3, 'photos', 'photo', 'p1.jpg', 'image/jpeg', base64_encode('jpg'), 'test', date('c')]);
$sf = idems_easy_send_files($D3);
t_eq(implode(',', array_column($sf, 'file_name')), 'MTC heat 4471.pdf', 'G · supporting documents offered: the attached files (photos are already inside the report)');
if ($BOSS) {
    $p = $drive($BOSS, 'document', 'GET', ['id' => $D3], [], ['id="issue-send"', 'MTC heat 4471.pdf', '📤 Issue &amp; send']);
    t_ok(!empty($p['has']['id="issue-send"']) && !empty($p['has']['MTC heat 4471.pdf']), 'G · an approved report shows "Issue & send to client" with the document to tick' . (!empty($p['error']) ? ' — ' . $p['error'] : ''));
    $r = $drive($BOSS, 'document-finalize', 'POST', ['id' => $D3], ['send' => '1', 'send_to' => ['buyer@example.com'], 'send_extra' => 'site@example.com, not-an-email', 'send_files' => [$F1], 'send_note' => 'As discussed.']);
    $d3 = ops_one("SELECT * FROM report_docs WHERE id=?", [$D3]);
    t_ok(!empty($d3['finalized']) && $d3['status'] === 'ISSUED', 'G · the report is issued' . ($flashText($r) ? ' — ' . $flashText($r) : ''));
    $dist = idems_easy_distribution($d3);
    t_eq(implode(',', $dist['to'] ?? []), 'buyer@example.com,site@example.com', 'G · Distribution kept on the report: the ticked client and the extra address (a wrong one is left out)');
    t_eq(implode(',', $dist['files'] ?? []), 'MTC heat 4471.pdf', 'G · Distribution lists the documents sent with it');
    $log = ops_one("SELECT * FROM idems_audit WHERE entity='report_doc' AND entity_id=? AND action IN ('CLIENT_SENT','CLIENT_SEND_FAILED') ORDER BY id DESC LIMIT 1", [$D3]);
    t_ok($log && strpos((string) ($log['new_value'] ?? $log['detail'] ?? json_encode($log)), 'MTC heat 4471.pdf') !== false, 'G · the History says what was sent and to whom');
    // In process: the e-mail carries the report PDF and the ticked document.
    $got = [];
    $GLOBALS['__mail_capture'] = function ($to, $subject, $body, $kind, $att = []) use (&$got) { $got[] = ['to' => $to, 'att' => array_column((array) $att, 'name'), 'body' => $body]; };
    $_SESSION['uid'] = $BOSS; current_user(true);
    idems_easy_send_to_client($d3, ['buyer@example.com'], [$F1], '');
    unset($GLOBALS['__mail_capture']);
    t_eq(implode(',', $got[0]['att'] ?? []), "IR3-$tag.pdf,MTC heat 4471.pdf", 'G · the e-mail attaches the report PDF and the ticked document');
    t_ok(strpos((string) ($got[0]['body'] ?? ''), '2. MTC heat 4471.pdf') !== false, 'G · the e-mail lists what is attached');
}
t_ok(strpos((string) file_get_contents($root . '/views/ops/coord_home.php'), "idems_easy_ready_to_send_count") !== false
     && strpos((string) file_get_contents($root . '/lib/ops.php'), "idems_easy_ready_to_send_count") !== false,
     'G · the coordinator\'s Home box and "Your pending tasks" use the same count of approved reports to send');

// ---- H · who sends back ---------------------------------------------------------------------
$D4 = $ins("IR4-$tag", 'UNDER_REVIEW', []);
$pdo->prepare("INSERT INTO report_approvals (report_doc_id, level, status) VALUES (?,1,'PENDING')")->execute([$D4]);
$w = idems_easy_with_reviewer(ops_one("SELECT * FROM report_docs WHERE id=?", [$D4]));
t_ok($w !== null, 'H · a report waiting on an approver is "with the reviewer / approver"');
$D5 = $ins("IR5-$tag", 'APPROVED', []);
t_ok(idems_easy_with_reviewer(ops_one("SELECT * FROM report_docs WHERE id=?", [$D5])) === null, 'H · once approved it is no longer with them — the coordinator may send it back');
$src = (string) file_get_contents($root . '/lib/idems.php');
t_ok(strpos($src, "!is_master() && function_exists('idems_easy_with_reviewer') && (\$wr = idems_easy_with_reviewer(\$doc))") !== false, 'H · the server refuses a coordinator\'s send back while an approver holds it');
$D6 = $ins("IR6-$tag", 'ISSUED', []);
$pdo->prepare("UPDATE report_docs SET finalized=1 WHERE id=?")->execute([$D6]);
$d6 = ops_one("SELECT * FROM report_docs WHERE id=?", [$D6]);
t_ok(idems_easy_client_comment($d6) === null, 'H · no client comment yet — nothing to send back');
if (function_exists('rcr_migrate')) {
    rcr_migrate();
    $pdo->prepare("INSERT INTO report_client_reviews (report_doc_id, rev, partner_id, decided_by_name, decision, reason, note, decided_at) VALUES (?,0,?,?,?,?,?,?)")
        ->execute([$D6, $CL, 'Buyer', 'REJECTED', 'DETAILS', 'Heat number wrong on item 2', date('c')]);
    t_ok(idems_easy_client_comment($d6) !== null, 'H · the client rejected it — the coordinator now sees "Send back to the inspector (Rev 1)"');
    if ($BOSS) {
        $p = $drive($BOSS, 'document', 'GET', ['id' => $D6], [], ['id="client-comment"', 'Heat number wrong on item 2', 'Send back to the inspector (Rev 1)']);
        t_ok(!empty($p['has']['id="client-comment"']) && !empty($p['has']['Heat number wrong on item 2']), 'H · the report screen shows the client\'s comment with the send-back button' . (!empty($p['error']) ? ' — ' . $p['error'] : ''));
    }
}

// ---- I · header facts fill in by themselves ---------------------------------------------------
$pdo->prepare("INSERT INTO calls (call_code, client_call_ref, created_at) VALUES (?,?,?)")->execute(["CL-$tag", "QA/CALL/77", date('c')]); $CALL = (int) $pdo->lastInsertId();
$H1 = $ins("H1-$tag", 'ISSUED', [$ik => [$row(100, 0, 40, 40, 0, 0)]]);
$pdo->prepare("UPDATE report_docs SET call_id=?, inspection_date='2026-12-01' WHERE id=?")->execute([$CALL, $H1]);
$H2 = $ins("H2-$tag", 'DRAFT', [$ik => [$row(100, 40, 30, 30, 0, 0)]]);
$pdo->prepare("UPDATE report_docs SET call_id=?, inspection_date='2026-12-08', inspection_end_date='2026-12-10' WHERE id=?")->execute([$CALL, $H2]);
$hf = idems_report_refs(ops_one("SELECT * FROM report_docs WHERE id=?", [$H2]));
t_eq($hf['Client call ref.'] ?? '', 'QA/CALL/77', 'I · the client\'s call reference prints by itself');
t_eq($hf['Last inspection'] ?? '', fdate('2026-12-01'), 'I · the date of the last inspection on this order prints by itself');
t_eq($hf['Inspection'] ?? '', 'Interim', 'I · 70 of 100 passed so far — the report says Interim');
t_eq($hf['Inspection days'] ?? '', '3', 'I · 8 to 10 Dec — 3 inspection days');

// ---- J · printed automatically ---------------------------------------------------------------
$pf = idems_easy_pdf_facts(ops_one("SELECT * FROM report_docs WHERE id=?", [$D3]), $fields, idems_doc_files($D3));
t_ok(in_array('1. MTC heat 4471.pdf', $pf['Attachments'] ?? [], true) && in_array('Photographs: 1', $pf['Attachments'] ?? [], true), 'J · the attachments list and the photo count print on the report');
if ($BOSS) t_eq($pf['Distribution'][0] ?? '', 'buyer@example.com', 'J · the distribution prints on the issued report (as last sent)');
t_eq($pf['Open hold / witness points and NCRs'][0] ?? '', 'Nil', 'J · no open hold points or NCRs — "Nil"');
t_ok(strpos($src, "idems_easy_pdf_facts(\$doc, \$fields, \$files)") !== false, 'J · the PDF prints them');

// ---- K · Release Note ------------------------------------------------------------------------
$rnT = idems_build_release_note();
t_ok((int) ops_val("SELECT COUNT(*) FROM report_fields WHERE report_type_id=? AND fkey IN ('release_extent','qap_completeness')", [$rnT]) === 2, 'K · the Release Note form has "Release" (completely / partially) and "QAP completeness"');
t_eq(idems_easy_ir_ref(['irn' => 'IR-9', 'rev' => 1, 'issue_date' => '2026-12-05']), 'IR-9 Rev 1 dated ' . fdate('2026-12-05'), 'K · the inspection report number carries its revision and date');
t_eq(count(idems_released_line_items([[ 'previously_passed_qty' => '10', 'passed_qty' => '0'], ['previously_passed_qty' => '0', 'passed_qty' => '5']])), 1, 'K · the Release Note lists only lines released now (Previously passed is not this release)');
$sk = $tabs['scope']['fkey']; $sc = $tabs['scope']['cols'];
$act = function ($cl, $d, $st) use ($sc) { return array_filter([$sc['clause'] => $cl, $sc['desc'] => $d, $sc['status'] => $st, $sc['dispo'] => $st === 'Pending' ? 'Hold' : 'Accepted']); };
$pdo->prepare("UPDATE report_docs SET data=? WHERE id=?")->execute([json_encode([$sk => [$act('1', 'Raw material check', 'Completed'), $act('2', 'Hydro test', 'Pending')]]), $H1]);
$H3 = $ins("H3-$tag", 'ISSUED', [$sk => [$act('2', 'Hydro test', 'Completed'), $act('3', 'Painting', 'Completed')]]);
$pdo->prepare("UPDATE report_docs SET call_id=? WHERE id=?")->execute([$CALL, $H3]);
$pdo->prepare("INSERT INTO report_docs (irn, type_code, report_type_id, status, data, deleted, client_id, call_id, created_at) VALUES (?,?,?,?,?,0,?,?,?)")
    ->execute(["RN-$tag", 'RN', $rnT, 'DRAFT', '{}', $CL, $CALL, date('c')]);
$RN = (int) $pdo->lastInsertId();
[$rd, $res] = idems_easy_rn_carry_all(ops_one("SELECT * FROM report_docs WHERE id=?", [$RN]), []);
t_eq($res['total'] . '/' . $res['done'], '3/3', 'K · the tick brings every activity of the order: 3 activities, the later report\'s "Completed" stands for the hydro test');
t_ok(strpos((string) ($rd['qap_completeness'] ?? ''), '3 of 3 activities completed') !== false, 'K · the completeness line is filled in: ' . ($rd['qap_completeness'] ?? ''));
$rnScope = idems_easy_tables(idems_fields($rnT))['scope'];
$hydro = array_values(array_filter($rd[$rnScope['fkey']] ?? [], fn($r) => in_array('Hydro test', $r, true)))[0] ?? [];
t_ok(strpos(implode(' ', $hydro), "H1-$tag") !== false && strpos(implode(' ', $hydro), "H3-$tag") !== false, 'K · each activity names the reports it was done in');

// ---- L · optional columns / box ---------------------------------------------------------------
t_ok(strpos(IDEMS_INSTR_COLS, "\nRange\n") !== false && strpos(IDEMS_INSTR_COLS, "\nCalibrated by\n") !== false, 'L · the instruments table has optional Range and Calibrated by columns');
t_eq((string) ops_val("SELECT table_cols FROM report_fields WHERE report_type_id=? AND fkey='instruments'", [$T]), IDEMS_INSTR_COLS, 'L · a new inspection form uses them');
t_eq((int) ops_val("SELECT hidden FROM report_fields WHERE report_type_id=? AND fkey='attendees'", [$T]), 1, 'L · an optional Attendees box is on the form, folded until used');
