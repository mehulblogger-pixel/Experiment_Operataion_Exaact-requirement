<?php
// ============================================================================
//  Owner's decisions of 6 Dec 2026 ("All as recommended"):
//   I  "Copy as a new quotation" (new number, Rev 00, Draft, every line, same or another client,
//      its own approval; (m) its project costing copied as a new draft) and "Copy this call".
//   J  Reopen a closed deputation — OM / BM and above, never its own engineer, a reason, only while
//      not invoiced; History keeps the close; the "use Unlock" message is corrected.
//   K  Fault 7 — a call on a group company's own contract is checked against THAT contract.
// ============================================================================
t_section('Owner 6 Dec (b) — copy a quotation / a call, reopen a closed deputation, a group company\'s contract');
$root = dirname(__DIR__); $src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$pdo = db(); $tag = 'cr' . getmypid(); $prev = $_SESSION ?? [];
$ids = ['bp' => [], 'q' => [], 'pc' => [], 'call' => [], 'job' => [], 'usr' => [], 'ins' => [], 'ct' => [], 'inv' => [], 'ioc' => []];
$as = function ($uid) { $_SESSION['uid'] = $uid; current_user(true); if (function_exists('ua')) ua(true); };
if (function_exists('pc_migrate')) pc_migrate(); if (function_exists('books_migrate')) books_migrate();
if (function_exists('ioc_migrate')) ioc_migrate(); if (function_exists('joblock_migrate')) joblock_migrate();
try {
    $mkBp = function ($n) use ($pdo, &$ids) { $pdo->prepare("INSERT INTO business_partners (legal_name, display_name, is_client, status) VALUES (?,?,1,'ACTIVE')")->execute([$n, $n]); return $ids['bp'][] = (int) $pdo->lastInsertId(); };
    $cliA = $mkBp("Copy Client A $tag"); $cliB = $mkBp("Copy Client B $tag");
    $admin = t_as_admin();

    // ---- I · copy as a new quotation ---------------------------------------------------------
    $pdo->prepare("INSERT INTO quotations (quote_no, rev, is_current, client_id, client_name, contact_name, subject, status, gst_pct, contract_number, inquiry_id, created_by, created_at)
                   VALUES (?,0,1,?,?,?,?, 'ACCEPTED', 18, ?, 777, 'test', ?)")->execute(["QC-$tag", $cliA, "Copy Client A $tag", 'Mr A', 'Third-party inspection', "CN-$tag", date('c')]);
    $Q = $ids['q'][] = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO quote_locations (quote_id, label, location_type, line1, sort_order) VALUES (?,?,?,?,0)")->execute([$Q, 'Works', 'SITE', 'Plot 1']);
    $L = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO quote_lines (quote_id, line_no, description, qty, unit, rate, amount, location_id) VALUES (?,1,'Inspection',10,'MANDAY',8000,80000,?)")->execute([$Q, $L]);
    $pdo->prepare("INSERT INTO quote_lines (quote_id, line_no, description, qty, unit, rate, amount) VALUES (?,2,'Travel',1,'LUMP',5000,5000)")->execute([$Q]);
    $pdo->prepare("INSERT INTO project_costings (code, base_code, rev, title, client_id, status, quote_id, inquiry_id, created_by, created_at) VALUES (?,?,0,?,?, 'APPROVED', ?, 777, 'test', ?)")
        ->execute(["GEN/PC/T/12/9$tag Rev 00", "GEN/PC/T/12/9$tag", 'Costing', $cliA, $Q, date('c')]);
    $PC = $ids['pc'][] = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO project_costing_lines (costing_id, seq, role_label, boq_qty) VALUES (?,1,'Inspector',10)")->execute([$PC]);

    $made = crm_quote_make_copy(crm_quote_get($Q), null);
    $N = $ids['q'][] = (int) $made['id'];
    $nq = crm_quote_get($N);
    t_ok($nq['quote_no'] !== "QC-$tag" && (int) $nq['rev'] === 0 && empty($nq['parent_id']) && (int) $nq['is_current'] === 1, 'I · the copy has a new number of its own, Rev 00 — not a revision');
    t_eq((string) $nq['status'], 'DRAFT', 'I · it starts as a Draft, so it goes through its own approval');
    t_ok((int) $nq['client_id'] === $cliA && $nq['contact_name'] === 'Mr A' && $nq['subject'] === 'Third-party inspection', 'I · the same client, contact and subject when no other client is picked');
    t_ok((string) $nq['contract_number'] === '' && empty($nq['inquiry_id']), 'I · nothing of the original\'s order travels (its contract number, its enquiry)');
    $nl = crm_quote_lines($N); $nlocs = crm_quote_locations($N);
    t_ok(count($nl) === 2 && count($nlocs) === 1 && (int) $nl[0]['location_id'] === (int) $nlocs[0]['id'], 'I · every line and site copied; a line points at the NEW copy of its site');
    t_eq(round((float) $nq['subtotal'], 2), 85000.0, 'I · its totals are worked out (₹85,000 before GST)');
    $npc = ops_one("SELECT * FROM project_costings WHERE quote_id=?", [$N]);
    if ($npc) $ids['pc'][] = (int) $npc['id'];
    t_ok($npc && (string) $npc['status'] === 'DRAFT' && (int) $npc['rev'] === 0 && strpos((string) $npc['code'], "9$tag") === false && empty($npc['inquiry_id']),
        '(m) its project costing is copied as a new DRAFT with a number of its own (Rev 00), not tied to the old enquiry');
    t_eq((int) ops_val("SELECT COUNT(*) FROM project_costing_lines WHERE costing_id=?", [(int) ($npc['id'] ?? 0)]), 1, '(m) … with every role of the costing');
    t_ok((string) ops_val("SELECT status FROM project_costings WHERE id=?", [$PC]) === 'APPROVED' && (string) crm_quote_get($Q)['status'] === 'ACCEPTED', 'I · the original quotation and costing are not touched');
    t_ok((int) ops_val("SELECT COUNT(*) FROM quote_revisions WHERE quote_id=? AND summary LIKE ?", [$N, '%copied from%']) === 1
      && (int) ops_val("SELECT COUNT(*) FROM quote_revisions WHERE quote_id=? AND summary LIKE ?", [$Q, '%Copied as a new%']) === 1, 'I · both Histories say what was copied from what');

    $made2 = crm_quote_make_copy(crm_quote_get($Q), $cliB);
    $N2 = $ids['q'][] = (int) $made2['id'];
    $nq2 = crm_quote_get($N2);
    t_ok((int) $nq2['client_id'] === $cliB && $nq2['client_name'] === "Copy Client B $tag" && (string) $nq2['contact_name'] === '', 'I · for another client: their name, and none of the first client\'s contact');
    t_ok($nq2['quote_no'] !== $nq['quote_no'], 'I · each copy gets its own number');
    $npc2 = ops_one("SELECT * FROM project_costings WHERE quote_id=?", [$N2]);
    if ($npc2) $ids['pc'][] = (int) $npc2['id'];
    t_ok($npc2 && (int) $npc2['client_id'] === $cliB, '(m) … and its costing is for that client');
    $crm = $src('lib/crm.php');
    t_ok(strpos($crm, "\$route === 'quote-copy' && \$method === 'POST'") !== false && strpos($crm, "ops_require(crm_quote_can_create()") !== false
      && strpos($src('lib/ops.php'), "'quote-copy'=>'quotes'") !== false, 'I · the copy is a POST, open to whoever may create a quotation (no new permission)');
    t_ok(strpos($src('views/ops/crm/quote_detail.php'), 'Copy as a new <?= e(Tl(\'quote\')) ?>') !== false, 'I · the quotation page offers "Copy as a new quotation"');
    t_ok(strpos($src('lib/projcosting.php'), 'return pc_copy_costing($src, $newQuoteId, false);') !== false, 'I · a revision and a copy use the ONE costing copier');

    // ---- I · copy this call ------------------------------------------------------------------
    $pdo->prepare("INSERT INTO calls (call_code, client_id, vendor_id, quotation_id, quote_line_id, contract_number, billable_rate, billable_basis, engagement_type,
                   call_received_date, inspection_required_date, inspection_dates, status, client_call_ref, created_by, created_at)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
        ->execute(["CC-$tag", $cliA, $cliB, $Q, 5, "CN-$tag", 8000, 'MANDAY', 'DAYS', '2026-12-01', '2026-12-05', '2026-12-05', 'ALLOCATED', 'PO-77', 'test', date('c')]);
    $C = $ids['call'][] = (int) $pdo->lastInsertId();
    $pf = call_prefill_from_call($C);
    t_ok((int) $pf['client_id'] === $cliA && (int) $pf['vendor_id'] === $cliB && (int) $pf['quotation_id'] === $Q && (int) $pf['quote_line_id'] === 5
      && (string) $pf['contract_number'] === "CN-$tag" && (float) $pf['billable_rate'] === 8000.0 && (string) $pf['engagement_type'] === 'DAYS',
        'Copy this call · the same client, vendor, quotation and line, contract, rate, unit and shape are filled');
    t_ok(!isset($pf['id']) && !isset($pf['call_code']) && !isset($pf['call_received_date']) && !isset($pf['inspection_required_date'])
      && !isset($pf['inspection_dates']) && !isset($pf['status']) && !isset($pf['client_call_ref']), 'Copy this call · no id, number, dates, status or the client\'s own reference — those are new');
    t_eq(call_prefill_from_call(999999999), [], 'Copy this call · nothing for a call that does not exist');
    t_ok(empty(call_form_vars($pf)['isEdit']), 'Copy this call · the form opens as a NEW call (saved with a new number)');
    $ops = $src('lib/ops.php');
    t_ok(strpos($ops, "\$call = call_prefill_from_call((int)\$copyOf['id']);") !== false && strpos($ops, "ops_require(call_edit_scope_allows(\$copyOf)") !== false,
        'Copy this call · /call-new?copy= fills the form from the call — only the office holding the contract (owner, 8 Dec 2026)');
    t_ok(strpos($src('views/ops/call_detail.php'), '/call-new?copy=<?= (int)$call[\'id\'] ?>') !== false, 'Copy this call · the call page offers it');

    // ---- J · reopen a closed deputation ------------------------------------------------------
    $pdo->prepare("INSERT INTO inspectors (name, emp_code, status, staff_kind, team_role) VALUES (?,?,'ACTIVE','ASSET','FIELD')")->execute(["Eng $tag", 'E' . $tag]);
    $E = $ids['ins'][] = (int) $pdo->lastInsertId();
    $mkU = function ($n, $role, $insp = null) use ($pdo, &$ids) { $pdo->prepare("INSERT INTO users (username, first_name, role, is_active, inspector_id) VALUES (?,?,?,1,?)")->execute([$n, $n, $role, $insp]); return $ids['usr'][] = (int) $pdo->lastInsertId(); };
    $om = $mkU("om_$tag", 'OPERATION_MANAGER'); $bm = $mkU("bm_$tag", 'BRANCH_MANAGER'); $co = $mkU("co_$tag", 'COORDINATOR');
    $fin = $mkU("fin_$tag", 'FINANCE'); $selfOm = $mkU("selfom_$tag", 'OPERATION_MANAGER', $E);
    $pdo->prepare("INSERT INTO jobs (job_code, call_id, inspector_id, scheduled_date, inspection_end_date, closed_flag, closed_at, stage, created_at) VALUES (?,?,?,?,?,1,?,'ALLOCATED',?)")
        ->execute(["RJ-$tag", $C, $E, date('Y-m-d', strtotime('-30 day')), date('Y-m-d', strtotime('-30 day')), date('c'), date('c')]);   // long past its close-by date
    $J = $ids['job'][] = (int) $pdo->lastInsertId();
    $job = fn() => ops_one("SELECT * FROM jobs WHERE id=?", [$J]);
    $as($om);  t_ok(job_reopen_role_can($job()), 'J · an Operation Manager may reopen a closed deputation');
    $as($bm);  t_ok(job_reopen_role_can($job()), 'J · … a Branch Manager too');
    $as($co);  t_ok(!job_reopen_role_can($job()), 'J · a Coordinator may not');
    $as($fin); t_ok(!job_reopen_role_can($job()), 'J · nor Finance');
    $as($selfOm); t_ok(!job_reopen_role_can($job()), 'J · never the deputation\'s own engineer, even holding a manager\'s role');
    $as($om);
    t_eq(job_reopen_problem($job()), '', 'J · a closed deputation with no invoice may be reopened');
    $pdo->prepare("INSERT INTO invoices (invoice_no, status) VALUES (?, 'ISSUED')")->execute(["INV-$tag"]);
    $I = $ids['inv'][] = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO invoice_lines (invoice_id, job_id, amount) VALUES (?,?,1000)")->execute([$I, $J]);
    $why = job_reopen_problem($job());
    t_ok(strpos($why, 'Cancel the invoice or raise a credit note first') !== false && strpos($why, "INV-$tag") !== false, 'J · invoiced → "Cancel the invoice or raise a credit note first" (naming the invoice)');
    t_ok(job_reopen($J, 'client asked for one more report') !== '' && (int) $job()['closed_flag'] === 1, 'J · … and the reopen is refused; it stays closed');
    $pdo->prepare("UPDATE invoices SET status='CANCELLED' WHERE id=?")->execute([$I]);
    t_eq(job_reopen_problem($job()), '', 'J · once the invoice is cancelled it may be reopened');
    $pdo->prepare("INSERT INTO ioc_entries (job_id, kind, amount, created_at) VALUES (?, 'BOOK', 2500, ?)")->execute([$J, date('c')]);
    $ids['ioc'][] = (int) $pdo->lastInsertId();
    t_ok(strpos(job_reopen_problem($job()), 'inter-office credit is booked') !== false, 'J · a booked inter-office credit stops it too');
    $pdo->prepare("INSERT INTO ioc_entries (job_id, kind, amount, created_at) VALUES (?, 'REVERSE', -2500, ?)")->execute([$J, date('c')]);
    $ids['ioc'][] = (int) $pdo->lastInsertId();
    t_eq(job_reopen_problem($job()), '', 'J · … until it is reversed');
    t_ok(job_reopen($J, 'no') !== '' && (int) $job()['closed_flag'] === 1, 'J · a reason is required');
    $closedAt = (string) $job()['closed_at'];
    t_eq(job_reopen($J, 'client asked for one more report'), '', 'J · reopened with a reason');
    $jr = $job();
    t_ok((int) $jr['closed_flag'] === 0, 'J · closed_flag is cleared — it is back in the open lists');
    $hist = ops_one("SELECT subject, body FROM activities WHERE entity_kind='JOB' AND entity_id=? AND subject LIKE 'Reopened by %' ORDER BY id DESC LIMIT 1", [$J]);
    t_ok($hist && strpos((string) $hist['subject'], 'because client asked for one more report') !== false && strpos((string) $hist['body'], 'It had been closed on ' . fdate(substr($closedAt, 0, 10))) !== false,
        'J · History: "Reopened by … because …", with the date it had been closed');
    t_ok(strpos(job_reopen_problem($jr), 'is not closed') !== false, 'J · an open deputation has nothing to reopen');
    t_ok(!job_lock_state($jr)['locked'], 'J · past its close-by date it is not left locked — it can be closed again');
    t_eq(substr_count($ops, 'use Unlock'), 0, 'J · the wrong "to reopen it, use Unlock" message is gone');
    t_ok(strpos($ops, 'uses "Reopen" on the') !== false && strpos($ops, "case \$route === 'job-reopen':") !== false && strpos($ops, "'job-reopen'=>'jobs'") !== false,
        'J · it points at Reopen, and the Reopen route is wired');
    $jv = $src('views/ops/job_detail.php');
    t_ok(strpos($jv, 'action="/job-reopen?id=') !== false && strpos($jv, 'job_reopen_role_can($job)') !== false, 'J · the deputation page offers Reopen only to those who may');
    t_ok(strpos($src('lib/joblock.php'), "['OPERATION_MANAGER', 'BRANCH_MANAGER', 'ADMIN', 'MASTER_ADMIN']") !== false
      && strpos($src('lib/trust.php'), "['OPERATION_MANAGER', 'BRANCH_MANAGER', 'ADMIN', 'MASTER_ADMIN']") !== false, 'J · the same manager roles as approving a close without a check-in — no new permission key');

    // ---- K · a group company's own contract ---------------------------------------------------
    $as($admin);
    $parent = $mkBp("Group Parent $tag"); $sub = $mkBp("Group Sub $tag");
    $pdo->prepare("INSERT INTO partner_contracts (partner_id, contract_number, title, start_date, end_date, open_status, is_active) VALUES (?,?,?,?,?, 'OPEN', 1)")
        ->execute([$parent, "MAIN-$tag", 'Main', date('Y-m-d', strtotime('-60 day')), date('Y-m-d', strtotime('+200 day'))]);
    $CM = $ids['ct'][] = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO quotations (quote_no, rev, is_current, client_id, subject, status, contract_id, contract_number, created_at) VALUES (?,0,1,?,?, 'ACCEPTED', ?, ?, ?)")
        ->execute(["QG-$tag", $parent, 'Rate quotation', $CM, "MAIN-$tag", date('c')]);
    $QG = $ids['q'][] = (int) $pdo->lastInsertId();
    $pdo->prepare("UPDATE partner_contracts SET quotation_id=? WHERE id=?")->execute([$QG, $CM]);
    $pdo->prepare("INSERT INTO partner_contracts (partner_id, contract_number, title, start_date, end_date, open_status, is_active, quotation_id) VALUES (?,?,?,?,?, 'OPEN', 1, ?)")
        ->execute([$sub, "GRP-$tag", 'Group', date('Y-m-d', strtotime('-60 day')), date('Y-m-d', strtotime('-3 day')), $QG]);
    $CG = $ids['ct'][] = (int) $pdo->lastInsertId();
    $callG = ['client_id' => $sub, 'quotation_id' => $QG, 'contract_number' => "GRP-$tag"];
    $callP = ['client_id' => $parent, 'quotation_id' => $QG, 'contract_number' => "MAIN-$tag"];
    t_ok(!contract_state_blocks(contract_state($QG)['state']), 'K · before: the quotation\'s main contract is open and in date');
    $stG = contract_state($QG, null, $callG);
    t_ok($stG['state'] === 'EXPIRED' && (int) $stG['contract_id'] === $CG, 'K · a call on the group company\'s own contract is checked against THAT contract — it has expired');
    $g = contract_gate($QG, $callG);
    t_ok(!$g['allowed'] && strpos($g['reason'], "GRP-$tag") !== false, 'K · so allocating on it is refused, naming that contract');
    t_ok(contract_gate($QG, $callP)['allowed'], 'K · a call on the main contract is unchanged');
    t_eq(contract_state_row(ops_one("SELECT * FROM partner_contracts WHERE id=?", [$CG]))['state'], 'EXPIRED', 'K · the group contract\'s own page reads its own dates too');
    $pdo->prepare("UPDATE partner_contracts SET end_date=?, qty_total=2 WHERE id=?")->execute([date('Y-m-d', strtotime('+90 day')), $CG]);
    $pdo->prepare("INSERT INTO calls (call_code, client_id, quotation_id, contract_number, created_at) VALUES (?,?,?,?,?)")->execute(["CG-$tag", $sub, $QG, "GRP-$tag", date('c')]);
    $CGc = $ids['call'][] = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO jobs (job_code, call_id, mandays, closed_flag, created_at) VALUES (?,?,2,1,?)")->execute(["GJ-$tag", $CGc, date('c')]);
    $ids['job'][] = (int) $pdo->lastInsertId();
    t_eq(contract_state($QG, null, $callG)['state'], 'EXHAUSTED', 'K · a group contract with its own quantity counts the work done under it (2 of 2 used)');
    t_ok(strpos($ops, 'contract_gate($gateQid, $call)') !== false && strpos($src('views/ops/call_detail.php'), 'contract_gate($cqid, $call)') !== false, 'K · allocation and the call page pass the call to the gate');

    // ---- the docs say it ----------------------------------------------------------------------
    $doc = $src('../docs/02-permission-matrix.md') . $src('../docs/03-object-lifecycles.md');
    t_ok(strpos($doc, 'Owner, 6 Dec 2026 — copy a quotation or a call, reopen a closed deputation, a group company') !== false
      && strpos($src('../docs/03-object-lifecycles.md'), 'Closed --> Open : job-reopen') !== false
      && strpos($src('../docs/04-flows/operation_manager.md'), 'Reopen a closed deputation') !== false, 'Docs and code agree');
} finally {
    $_SESSION = $prev; if (function_exists('current_user')) current_user(true); if (function_exists('ua')) ua(true);
    foreach ($ids['ioc'] as $i) $pdo->prepare("DELETE FROM ioc_entries WHERE id=?")->execute([$i]);
    foreach ($ids['inv'] as $i) { $pdo->prepare("DELETE FROM invoice_lines WHERE invoice_id=?")->execute([$i]); $pdo->prepare("DELETE FROM invoices WHERE id=?")->execute([$i]); }
    foreach ($ids['job'] as $i) { $pdo->prepare("DELETE FROM activities WHERE entity_kind='JOB' AND entity_id=?")->execute([$i]); $pdo->prepare("DELETE FROM jobs WHERE id=?")->execute([$i]); }
    foreach ($ids['call'] as $i) $pdo->prepare("DELETE FROM calls WHERE id=?")->execute([$i]);
    foreach ($ids['pc'] as $i) { $pdo->prepare("DELETE FROM project_costing_lines WHERE costing_id=?")->execute([$i]); $pdo->prepare("DELETE FROM project_costings WHERE id=?")->execute([$i]); }
    foreach ($ids['q'] as $i) foreach (['quote_lines', 'quote_locations', 'quote_revisions'] as $t) $pdo->prepare("DELETE FROM $t WHERE quote_id=?")->execute([$i]);
    foreach ($ids['q'] as $i) $pdo->prepare("DELETE FROM quotations WHERE id=?")->execute([$i]);
    foreach ($ids['ct'] as $i) $pdo->prepare("DELETE FROM partner_contracts WHERE id=?")->execute([$i]);
    foreach ($ids['usr'] as $i) $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$i]);
    foreach ($ids['ins'] as $i) $pdo->prepare("DELETE FROM inspectors WHERE id=?")->execute([$i]);
    foreach ($ids['bp'] as $i) $pdo->prepare("DELETE FROM business_partners WHERE id=?")->execute([$i]);
}
