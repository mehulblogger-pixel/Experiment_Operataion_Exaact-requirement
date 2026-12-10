<?php
// ============================================================================
//  Owner's results of 8 Dec 2026 (zip 2026.11.50) — the fixes and answers:
//   N-15 copy a call: the boxes show what they hold; only the contracting office copies
//   N-31 "Can go to site?" on the user screen          N-40 several people met on a site visit
//   N-43 site postings apart from man-day inspections  N-44 a site visit fills a voucher line
//   N-57 the On site box before the first check-in; "Not in the list? Type it here"
//   N-58 next day's check-in after a missed check-out  N-59 the coordinator adds a typed product
//   N-63 the client is told when their request is scheduled; the call says where it came from
// ============================================================================
t_section('Owner 8 Dec results — copy, can go to site, people met, postings, vouchers, products, client told');
$root = dirname(__DIR__); $src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$pdo = db(); $tag = 'pr' . getmypid(); $prev = $_SESSION ?? [];
$ids = ['bp' => [], 'off' => [], 'users' => [], 'cu' => [], 'calls' => [], 'jobs' => [], 'req' => [], 'ins' => [], 'lv' => []];
portal_migrate(); pitem_migrate(); preq_migrate(); sv_migrate(); if (function_exists('trust_migrate')) trust_migrate();
$ins = function ($table, array $row) use ($pdo) {
    $pdo->prepare("INSERT INTO $table (" . implode(',', array_keys($row)) . ") VALUES (" . implode(',', array_fill(0, count($row), '?')) . ")")->execute(array_values($row));
    return (int) $pdo->lastInsertId();
};
$as = function ($uid) { unset($_SESSION['cuid']); $_SESSION['uid'] = (int) $uid; current_user(true); ua(true); if (function_exists('scope_offices')) { try { scope_offices(true); } catch (Throwable $e) {} } };
try {
    $M = $ids['off'][] = $ins('offices', ['code' => 'M' . substr($tag, -4), 'name' => 'Mumbai ' . $tag, 'city' => 'Mumbai', 'is_ahmedabad' => 0]);
    $A = $ids['off'][] = $ins('offices', ['code' => 'A' . substr($tag, -4), 'name' => 'Ahmedabad ' . $tag, 'city' => 'Ahmedabad', 'is_ahmedabad' => 0]);
    $user = function ($n, $role, $off) use ($ins, &$ids, $tag) { return $ids['users'][] = $ins('users', ['username' => $n . '_' . $tag, 'first_name' => ucfirst($n), 'last_name' => 'T', 'email' => $n . '.' . $tag . '@example.test', 'role' => $role, 'is_active' => 1, 'home_office_id' => $off, 'scope_offices' => '']); };
    $coM = $user('com', 'COORDINATOR', $M); $coA = $user('coa', 'COORDINATOR', $A); $mkt = $user('mkt', 'MARKETING_EXECUTIVE', $A);
    $cli = $ids['bp'][] = $ins('business_partners', ['legal_name' => "Konkan Chemicals $tag", 'display_name' => "Konkan Chemicals $tag", 'is_client' => 1, 'status' => 'ACTIVE', 'home_branch_id' => $M, 'created_at' => date('c')]);
    $ven = $ids['bp'][] = $ins('business_partners', ['legal_name' => "Rudra Forgings $tag", 'display_name' => "Rudra Forgings $tag", 'is_vendor' => 1, 'status' => 'ACTIVE', 'created_at' => date('c')]);
    // Mumbai holds the contract; Ahmedabad executes.
    $C = $ids['calls'][] = $ins('calls', ['call_code' => 'PRC-' . $tag, 'client_id' => $cli, 'vendor_id' => $ven, 'status' => 'ALLOCATED', 'ibo_office_id' => $M, 'contracting_office_id' => $M,
        'executing_office_id' => $A, 'inspection_type' => 'INSPECTION', 'product_category' => 'PIPE', 'created_at' => date('c')]);

    // ---- N-15 ----
    $as($coM); t_ok(call_edit_scope_allows(ops_one("SELECT * FROM calls WHERE id=?", [$C])), 'the contracting office (Mumbai) may copy its call');
    $as($coA); t_ok(!call_edit_scope_allows(ops_one("SELECT * FROM calls WHERE id=?", [$C])) && call_view_scope_allows(ops_one("SELECT * FROM calls WHERE id=?", [$C])),
                    'the executing office (Ahmedabad) sees the call but may not copy it');
    $ops = $src('lib/ops.php');
    t_ok(strpos($ops, "ops_require(call_edit_scope_allows(\$copyOf), 'Only the office holding the contract can copy this '") !== false
         && strpos($src('views/ops/call_detail.php'), 'call_edit_scope_allows($call))): ?><a class="btn secondary" href="/call-new?copy=') !== false,
         '… the button is not drawn for them, and the address refuses them');
    t_ok(strpos($src('assets/js/app.js'), 'new MutationObserver(function () { if (document.activeElement !== input) input.value = cur(); })') !== false,
         'every type-to-search box shows what it holds when a screen rebuilds its list (the copy showed other names)');

    // ---- N-31 ----
    $uf = $src('views/ops/user_form.php');
    t_ok(strpos($uf, '<?= e(TEAM_ROLE_LABEL) ?> <span class="muted">— <?= e(TEAM_ROLE_HINT) ?> (<?= e($tm[\'name\']) ?>)') !== false && strpos($uf, 'name="linked_team_role"') !== false && strpos($ops, "team_role_valid(\$b['linked_team_role'] ?? '')") !== false,
         'the user screen shows "Which team" for a login already linked to a team member, and saves it to that person');
    t_ok(strpos($ops, "(is_master() || can('mod.masters.edit'))) {") !== false, '… changed only by those who may edit Masters (where the team record lives); others see it with a link');

    // ---- N-40 ----
    $as($mkt);
    if (!sv_can_log()) { $pdo->prepare("UPDATE users SET permissions=? WHERE id=?")->execute(['@diff,+crm.followup.manage', $mkt]); $as($mkt); }
    $cliA = $ids['bp'][] = $ins('business_partners', ['legal_name' => "Kesar Process $tag", 'display_name' => "Kesar Process $tag", 'is_client' => 1, 'status' => 'ACTIVE', 'home_branch_id' => $A, 'created_at' => date('c')]);
    $ok = ['partner_id' => $cliA, 'visit_date' => date('Y-m-d'), 'time_in' => '11:00', 'met_name' => 'R. Shah', 'met_phone' => '9876543210', 'purpose' => (string) array_key_first(sv_purposes()),
           'summary' => 'Annual rate contract.', 'more_name' => ['A. Mehta', ''], 'more_designation' => ['QA Manager', ''], 'more_phone' => ['', ''], 'more_email' => ['amehta@konkan.test', '']];
    t_ok(!empty(sv_save(array_merge($ok, ['more_email' => ['', '']]))['err']), 'a second person with neither phone nor e-mail is refused, by name');
    t_ok(!empty(sv_save(array_merge($ok, ['more_email' => ['not-mail', '']]))['err']), 'a wrong e-mail for the second person is refused');
    $r = sv_save($ok); if (!empty($r['err'])) t_ok(false, 'visit refused: ' . $r['err']);
    $row = ops_one("SELECT * FROM sales_visits WHERE id=?", [(int) ($r['ok'] ?? 0)]);
    $more = json_decode((string) ($row['met_more'] ?? ''), true) ?: [];
    t_ok(!empty($r['ok']) && count($more) === 1 && $more[0]['name'] === 'A. Mehta', 'a visit saves with two people met (the empty extra row is ignored)');
    t_ok((int) $r['contact_added'] === 2 && (int) ops_val("SELECT COUNT(*) FROM partner_contacts WHERE partner_id=? AND name IN ('R. Shah','A. Mehta')", [$cliA]) === 2, 'both join the customer\'s contacts');
    t_ok(strpos((string) ops_val("SELECT with_whom FROM activities WHERE id=?", [(int) $row['activity_id']]), 'A. Mehta (QA Manager)') !== false, 'the timeline says who was met — both');

    // ---- N-43 ----
    $split = job_split_postings([['id' => 1, 'job_type' => 'DEPUTATION', 'call_type' => 'INSPECTION'], ['id' => 2, 'job_type' => 'INSPECTION', 'call_type' => 'DEPUTATION'], ['id' => 3, 'job_type' => 'INSPECTION', 'call_type' => 'INSPECTION']]);
    t_eq(array_keys($split), ['Site postings (long-term)', 'Inspections (man-day)'], 'Today\'s work and My jobs: postings first, then man-day inspections');
    t_eq(array_column($split['Site postings (long-term)'], 'id'), [1, 2], '… a posting job or a job of a posting call is a site posting; the rest are inspections');
    t_ok(strpos($src('views/ops/my_jobs.php'), 'job_split_postings($open)') !== false, 'My jobs uses the same split');

    // ---- N-44 ----
    $vd = $src('views/ops/voucher_detail.php');
    t_ok(strpos($vd, 'id="vqa-sv"') !== false && strpos($vd, 'From a site visit') !== false, 'a voucher\'s "Add an expense" offers the claimant\'s site visits; picking one fills the day and the note');

    // ---- N-57 / N-59 ----
    $pv = $src('views/portal/call.php');
    t_ok(strpos($pv, 'No arrival recorded yet') !== false, 'the client sees the On site box as soon as an engineer is on the call, before any check-in');
    t_ok(strpos($src('views/portal/request.php'), 'Not in the list? Type it here') !== false, 'the "type it" box is always there under the product list');
    $cu = $ids['cu'][] = $ins('client_users', ['partner_id' => $cli, 'email' => 'rita.' . $tag . '@example.test', 'name' => 'Rita', 'password_hash' => 'x', 'is_active' => 1, 'must_change' => 0, 'perms' => '', 'created_at' => date('c')]);
    unset($_SESSION['uid']); current_user(true); ua(true); $_SESSION['cuid'] = $cu; if (function_exists('auth_bind_identity')) auth_bind_identity('cuid');
    t_eq(portal_request_create(['product_item_id' => '', 'product_item_other' => 'Boiler tubes ' . $tag, 'inspection_type' => (string) array_key_first(portal_req_types()),
         'vendor_id' => (string) $ven, 'wanted_on' => date('Y-m-d', strtotime('+4 day'))]), '', 'typing a product without picking from the list is enough');
    $req = ops_one("SELECT * FROM portal_requests WHERE partner_id=? ORDER BY id DESC LIMIT 1", [$cli]); $ids['req'][] = (int) $req['id'];
    t_ok($req['product_item_other'] === 'Boiler tubes ' . $tag && !(int) $req['product_item_id'], '… kept for the coordinator');
    $as($mkt); t_ok(!preq_product_add((int) $req['id'], 'PIPE', 'Boiler tubes ' . $tag)[0], 'someone who does not raise calls cannot add it');
    $as($coM);
    [$okP, $msgP] = preq_product_add((int) $req['id'], 'PIPE', 'Boiler tubes ' . $tag);
    $newItem = (int) ops_val("SELECT product_item_id FROM portal_requests WHERE id=?", [(int) $req['id']]); $ids['lv'][] = $newItem;
    $p = pitem_get($newItem);
    t_ok($okP && $p && $p['label'] === 'Boiler tubes ' . $tag && $p['group'] === 'PIPE', 'the coordinator adds it in one click, under Pipes & Fittings; the request now uses it');
    t_ok(preq_product_add((int) $req['id'], 'PIPE', 'boiler tubes ' . $tag)[0] && (int) ops_val("SELECT COUNT(*) FROM lookup_values WHERE LOWER(label)=?", ['boiler tubes ' . $tag]) === 1, 'adding it again does not make a second one');

    // ---- N-63 ----
    $pdo->prepare("UPDATE portal_requests SET call_id=?, status='CONVERTED' WHERE id=?")->execute([$C, (int) $req['id']]);
    $pdo->prepare("INSERT INTO inspectors (name, email, status, home_office_id) VALUES (?,?, 'ACTIVE', ?)")->execute(["Ravi $tag", "ravi.$tag@example.test", $A]); $ravi = $ids['ins'][] = (int) $pdo->lastInsertId();
    $d0 = date('Y-m-d', strtotime('-1 day')); $d2 = date('Y-m-d', strtotime('+1 day'));
    $J = $ids['jobs'][] = $ins('jobs', ['job_code' => 'PRJ-' . $tag, 'call_id' => $C, 'inspector_id' => $ravi, 'executing_office_id' => $A, 'closed_flag' => 0, 'stage' => 'ALLOCATED',
        'scheduled_date' => $d0, 'inspection_start_date' => $d0, 'inspection_end_date' => $d2, 'inspection_dates' => $d0 . ',' . date('Y-m-d') . ',' . $d2, 'created_at' => date('c')]);
    $told = preq_tell_client_scheduled($J);
    t_ok(strpos($told, 'rita.' . $tag . '@example.test') !== false, 'scheduled: the client who asked is e-mailed (call, dates, engineer, place)');
    t_eq(preq_tell_client_scheduled($J), '', 'nothing changed — no second e-mail');
    $pdo->prepare("UPDATE jobs SET inspection_end_date=? WHERE id=?")->execute([date('Y-m-d', strtotime('+3 day')), $J]);
    t_ok(preq_tell_client_scheduled($J) !== '', 'the date changes — the client is told again');
    t_ok(strpos($ops, "preq_tell_client_scheduled((int)\$jobId)") !== false, 'it rides on the engineer\'s assignment e-mail, so allocation and every date / engineer change reach it');
    t_ok(strpos($src('views/ops/call_detail.php'), 'Came from') !== false, 'the call page says it came from the client portal');

    // ---- N-58 ----
    $ins('site_visits', ['job_id' => $J, 'inspector_id' => $ravi, 'kind' => 'ENTRY', 'lat' => 23.0, 'lon' => 72.5, 'at' => $d0 . 'T09:30:00+05:30', 'created_at' => date('c')]);   // yesterday: in, never out
    $why = site_checkin($J, ['kind' => 'ENTRY', 'gps' => '23.0001,72.5001,20', 'device_at' => date('c'), 'imp_ok' => '1'], null, $ravi);
    t_eq($why, '', 'yesterday\'s missed check-out does not stop today\'s check-in');
    t_eq(site_checkin($J, ['kind' => 'EXIT', 'gps' => '23.0001,72.5001,20', 'device_at' => date('c')], null, $ravi), '', '… and today\'s check-out');

    t_ok(strpos($src('../docs/02-permission-matrix.md'), 'Owner, 8 Dec 2026 — results of 2026.11.50') !== false, 'Docs and code agree');
} finally {
    $_SESSION = $prev; if (function_exists('current_user')) current_user(true); if (function_exists('ua')) ua(true);
    $del = function ($table, $list) use ($pdo) { foreach (array_filter(array_map('intval', $list)) as $i) $pdo->prepare("DELETE FROM $table WHERE id=?")->execute([$i]); };
    foreach ($ids['jobs'] as $j) $pdo->prepare("DELETE FROM site_visits WHERE job_id=?")->execute([(int) $j]);
    if ($ids['bp']) { $in = implode(',', array_map('intval', $ids['bp']));
        $pdo->exec("DELETE FROM portal_requests WHERE partner_id IN ($in)"); $pdo->exec("DELETE FROM partner_contacts WHERE partner_id IN ($in)");
        $pdo->exec("DELETE FROM sales_visits WHERE partner_id IN ($in)"); }
    $del('lookup_values', $ids['lv']); $del('jobs', $ids['jobs']); $del('calls', $ids['calls']); $del('client_users', $ids['cu']); $del('inspectors', $ids['ins']);
    $del('users', $ids['users']); $del('business_partners', $ids['bp']); $del('offices', $ids['off']);
}
