<?php
// ============================================================================
//  Owner's decisions of 6 Dec 2026 — E (no ₹0 call: the doors that made a call by
//  themselves) and H (client portal: own data only, drop-downs, routed to the
//  contracting office's coordinators).
//   E · the portal request and the deal's "Raise order" open the normal New inspection
//       call form pre-filled; on save the request / deal is linked. A repeating schedule
//       is made from a complete call ("Repeat this call"); every generated call is a full
//       copy, after the call form's checks; (g) old free-form schedules are paused.
//   H · the request form offers only this client's contracts, lines, vendors and those
//       vendors' addresses ("Other vendor — type the name" allowed), fills the contact
//       from the login, has no executing office, and goes only to the coordinators of
//       the office holding the contract (else the client's home branch).
// ============================================================================
t_section('Owner 6 Dec (E, H) — calls only through the call form; repeat a complete call; the client portal sees and asks with its own data');
$root = dirname(__DIR__); $src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$pdo = db(); $tag = 'cd' . getmypid();
$ids = ['bp' => [], 'off' => [], 'users' => [], 'cu' => [], 'ct' => [], 'q' => [], 'ql' => [], 'qloc' => [], 'addr' => [], 'calls' => [], 'req' => [], 'opp' => [], 'rec' => [], 'inv' => [], 'rep' => []];
portal_migrate(); tosrm_migrate_d(); if (function_exists('opp_migrate')) opp_migrate(); if (function_exists('books_migrate')) books_migrate();
$asStaff = function ($uid) { unset($_SESSION['cuid']); $_SESSION['uid'] = (int) $uid; current_user(true); ua(true); };
$asNobody = function () { unset($_SESSION['uid'], $_SESSION['cuid']); current_user(true); ua(true); };
$asClient = function ($cuid) { unset($_SESSION['uid']); current_user(true); ua(true); $_SESSION['cuid'] = (int) $cuid; if (function_exists('auth_bind_identity')) auth_bind_identity('cuid'); };
$ins = function ($table, array $row) use ($pdo) {
    $pdo->prepare("INSERT INTO $table (" . implode(',', array_keys($row)) . ") VALUES (" . implode(',', array_fill(0, count($row), '?')) . ")")->execute(array_values($row));
    return (int) $pdo->lastInsertId();
};
try {
    // ---- the world: two offices, two clients, their vendors, a contract held by office Y ----
    $X = $ids['off'][] = $ins('offices', ['code' => 'X' . $tag, 'name' => 'Home ' . $tag, 'city' => 'X', 'is_ahmedabad' => 0]);
    $Y = $ids['off'][] = $ins('offices', ['code' => 'Y' . $tag, 'name' => 'Contract ' . $tag, 'city' => 'Y', 'is_ahmedabad' => 0]);
    $bp = function ($name, $client, $vendor, $home = null) use ($ins, &$ids) {
        return $ids['bp'][] = $ins('business_partners', ['legal_name' => $name, 'display_name' => $name, 'is_client' => $client, 'is_vendor' => $vendor,
            'status' => 'ACTIVE', 'home_branch_id' => $home, 'created_at' => date('c')]);
    };
    $A = $bp("Client A $tag", 1, 0, $X); $B = $bp("Client B $tag", 1, 0, $X);
    $V1 = $bp("Vendor One $tag", 0, 1); $V2 = $bp("Vendor Two $tag", 0, 1); $V3 = $bp("Vendor Three $tag", 0, 1); $V9 = $bp("Vendor Nine $tag", 0, 1);
    $a1 = $ids['addr'][] = $ins('partner_addresses', ['partner_id' => $V1, 'label' => 'Works 1', 'line1' => 'Plot 4', 'city' => 'Vapi']);
    $a9 = $ids['addr'][] = $ins('partner_addresses', ['partner_id' => $V9, 'label' => 'Works 9', 'line1' => 'Plot 9', 'city' => 'Pune']);
    $qA = $ids['q'][] = $ins('quotations', ['quote_no' => 'QA-' . $tag, 'client_id' => $A, 'vendor_id' => $V1, 'status' => 'ACCEPTED', 'office_id' => $Y, 'sbu' => 'IND', 'created_at' => date('c')]);
    $qB = $ids['q'][] = $ins('quotations', ['quote_no' => 'QB-' . $tag, 'client_id' => $B, 'vendor_id' => $V9, 'status' => 'ACCEPTED', 'created_at' => date('c')]);
    $l1 = $ids['ql'][] = $ins('quote_lines', ['quote_id' => $qA, 'line_no' => 1, 'description' => 'Final inspection of valves', 'qty' => 10, 'unit' => 'MANDAY', 'rate' => 9000, 'sbu' => 'IND', 'activity_id' => 1]);
    $l2 = $ids['ql'][] = $ins('quote_lines', ['quote_id' => $qA, 'line_no' => 2, 'description' => 'Stage inspection of castings', 'qty' => 5, 'unit' => 'MANDAY', 'rate' => 7000]);
    $lB = $ids['ql'][] = $ins('quote_lines', ['quote_id' => $qB, 'line_no' => 1, 'description' => 'B line', 'qty' => 1, 'unit' => 'MANDAY', 'rate' => 1]);
    $ids['qloc'][] = $ins('quote_locations', ['quote_id' => $qA, 'label' => 'Site 2', 'vendor_id' => $V2]);
    $ctA = $ids['ct'][] = $ins('partner_contracts', ['partner_id' => $A, 'contract_number' => 'CT-A-' . $tag, 'title' => 'Valves', 'start_date' => date('Y-m-d', strtotime('-30 day')),
        'end_date' => date('Y-m-d', strtotime('+200 day')), 'is_active' => 1, 'open_status' => 'OPEN', 'quotation_id' => $qA, 'branch_id' => $Y, 'sbu' => 'IND']);
    $ctB = $ids['ct'][] = $ins('partner_contracts', ['partner_id' => $B, 'contract_number' => 'CT-B-' . $tag, 'is_active' => 1, 'open_status' => 'OPEN', 'quotation_id' => $qB, 'branch_id' => $X]);
    $pdo->prepare("UPDATE quotations SET contract_id=?, contract_number=? WHERE id=?")->execute([$ctA, 'CT-A-' . $tag, $qA]);
    $cA = $ids['calls'][] = $ins('calls', ['call_code' => 'CA-' . $tag, 'client_id' => $A, 'vendor_id' => $V3, 'status' => 'OPEN', 'billable_rate' => 5000, 'created_at' => date('c')]);
    $cB = $ids['calls'][] = $ins('calls', ['call_code' => 'CB-' . $tag, 'client_id' => $B, 'vendor_id' => $V9, 'status' => 'OPEN', 'billable_rate' => 5000, 'created_at' => date('c')]);
    $user = function ($key, $role, $office) use ($ins, &$ids, $tag) {
        return $ids['users'][] = $ins('users', ['username' => $tag . '_' . $key, 'first_name' => ucfirst($key), 'last_name' => 'T', 'email' => $key . '.' . $tag . '@example.test',
            'role' => $role, 'is_active' => 1, 'home_office_id' => $office, 'scope_offices' => '']);
    };
    $coY = $user('coy', 'COORDINATOR', $Y); $coX = $user('cox', 'COORDINATOR', $X); $omY = $user('omy', 'OPERATION_MANAGER', $Y); $adm = $user('adm', 'ADMIN', null);
    $pc = $ins('partner_contacts', ['partner_id' => $A, 'name' => 'Rita Shah', 'email' => 'rita.' . $tag . '@example.test', 'mobile' => '98200 11111']);
    $cuA = $ids['cu'][] = $ins('client_users', ['partner_id' => $A, 'contact_id' => $pc, 'email' => 'rita.' . $tag . '@example.test', 'name' => 'Rita Shah',
        'password_hash' => 'x', 'is_active' => 1, 'must_change' => 0, 'perms' => '', 'created_at' => date('c')]);
    $cuB = $ids['cu'][] = $ins('client_users', ['partner_id' => $B, 'email' => 'b.' . $tag . '@example.test', 'name' => 'Bob', 'password_hash' => 'x',
        'is_active' => 1, 'must_change' => 0, 'perms' => '', 'created_at' => date('c')]);

    // ===================== H · the request form: own data only ==================
    $asClient($cuA);
    t_eq(portal_partner_id(), $A, 'signed in as Client A\'s person');
    $vids = portal_req_vendor_ids(); sort($vids); $want = [$V1, $V2, $V3]; sort($want);
    t_eq($vids, $want, 'vendors offered = only those on A\'s own quotations (and their sites), contracts and past calls — not B\'s vendor');
    t_eq(array_map('intval', array_column(portal_req_contracts(), 'id')), [$ctA], 'contracts offered = only A\'s own open contract');
    t_eq(array_column(portal_req_lines(portal_req_contracts())[$ctA] ?? [], 'label'), ['Final inspection of valves', 'Stage inspection of castings'], '"What to inspect" = that contract\'s own lines (no rate shown)');
    t_eq(portal_req_sites([$V9]), [], 'another client\'s vendor\'s addresses are never offered');
    t_eq(array_column(portal_req_sites([$V1])[$V1] ?? [], 'id'), [$a1], 'the site list is that vendor\'s own addresses');
    t_eq(portal_req_contact(), ['name' => 'Rita Shah', 'phone' => '98200 11111'], 'contact name and telephone are filled from the login');
    //  Owner, 8 Dec 2026: the product to inspect is asked on every request (lib/productitem.php).
    $piG = function_exists('pitem_groups') ? pitem_groups() : []; $pi0 = $piG ? (int) array_key_first(reset($piG)['items']) : 0;
    $good = ['contract_id' => $ctA, 'quote_line_id' => $l1, 'vendor_id' => $V1, 'site_address_id' => $a1, 'wanted_on' => date('Y-m-d', strtotime('+5 day')), 'product_item_id' => $pi0];
    $n0 = (int) ops_val("SELECT COUNT(*) FROM portal_requests");
    t_ok(portal_request_create(array_merge($good, ['vendor_id' => $V9, 'site_address_id' => 0])) !== '', 'another client\'s vendor typed into the post is refused');
    t_ok(portal_request_create(array_merge($good, ['contract_id' => $ctB])) !== '', 'another client\'s contract is refused');
    t_ok(portal_request_create(array_merge($good, ['quote_line_id' => $lB])) !== '', 'a line that is not on the chosen contract is refused');
    t_ok(portal_request_create(array_merge($good, ['site_address_id' => $a9])) !== '', 'a site that is not the chosen vendor\'s address is refused');
    t_ok(stripos(portal_request_create(array_merge($good, ['vendor_id' => 'OTHER', 'vendor_other' => '', 'site_address_id' => 0])), 'type the name') !== false, '"Other vendor" needs the name typed');
    t_eq((int) ops_val("SELECT COUNT(*) FROM portal_requests"), $n0, 'nothing refused was written');
    t_eq(portal_request_create(array_merge($good, ['executing_office_id' => $X, 'contact_name' => 'Somebody else'])), '', 'a request from the drop-downs is sent');
    $r1 = ops_one("SELECT * FROM portal_requests WHERE partner_id=? ORDER BY id DESC LIMIT 1", [$A]); $ids['req'][] = (int) $r1['id'];
    t_ok((int) $r1['office_id'] === $Y && (int) $r1['contract_id'] === $ctA && (int) $r1['quote_line_id'] === $l1 && (int) $r1['vendor_id'] === $V1,
        'it is routed to the office holding the contract (not the client\'s home branch), with the contract, line and vendor');
    t_ok($r1['contact_name'] === 'Rita Shah' && $r1['contact_phone'] === '98200 11111', 'the contact comes from the login, whatever the post says');
    t_eq(portal_request_create(['inspection_type' => (string) array_key_first(portal_req_types()), 'vendor_id' => 'OTHER', 'vendor_other' => 'New Forge ' . $tag,
        'wanted_on' => date('Y-m-d', strtotime('+6 day')), 'product_item_id' => $pi0]), '', 'with no contract: an inspection type from the list and "Other vendor — type the name"');
    $r2 = ops_one("SELECT * FROM portal_requests WHERE partner_id=? ORDER BY id DESC LIMIT 1", [$A]); $ids['req'][] = (int) $r2['id'];
    t_ok((int) $r2['office_id'] === $X && $r2['vendor_other'] === 'New Forge ' . $tag, '… which goes to the client\'s home branch, the other vendor\'s name kept for the coordinator to set up');
    $view = $src('views/portal/request.php');
    t_ok(stripos($view, 'executing') === false && strpos($view, 'name="contact_name"') === false && strpos($view, 'name="subject"') === false,
        'the form has no executing office, no typed contact and no free "what do you need" box — drop-downs only');
    //  Owner, 8 Dec 2026: "Other vendor — type the name" became "+ Add a new vendor" with the full details.
    t_ok(strpos($view, '+ Add a new <?= e(Tl(\'vendor\')) ?>') !== false, 'the vendor list ends with "+ Add a new vendor"');

    // ---- every portal page lists only this client's data ----
    t_eq(array_map('intval', array_column(portal_calls(), 'id')), [$cA], 'calls: only A\'s');
    t_ok(portal_call($cB) === null && portal_jobs($cB) === [], 'B\'s call and its jobs cannot be opened by id');
    t_ok(!array_filter(portal_requests_mine(), fn($r) => (int) $r['partner_id'] !== $A), 'requests: only A\'s');
    t_ok(!array_filter(portal_invoices(), fn($r) => ($r['call_code'] ?? '') === 'CB-' . $tag), 'invoices: none of B\'s');
    $asClient($cuB);
    t_eq(array_map('intval', array_column(portal_calls(), 'id')), [$cB], 'signed in as B: only B\'s calls');
    t_ok(!in_array($V1, portal_req_vendor_ids(), true) && portal_req_contracts() && (int) portal_req_contracts()[0]['id'] === $ctB, 'B sees only B\'s vendor and contract');
    t_eq(array_filter(portal_requests_mine(), fn($r) => (int) $r['partner_id'] === $A), [], 'B never sees A\'s requests');
    $lib = $src('lib/portal.php');
    foreach (['portal_calls', 'portal_call', 'portal_reports', 'portal_report', 'portal_invoices_register', 'portal_invoices', 'portal_requests_mine',
              'portal_req_contracts', 'portal_req_vendor_ids', 'portal_req_contact'] as $fn) {
        $p = strpos($lib, "function $fn("); $body = $p === false ? '' : substr($lib, $p, 1200);
        t_ok($body !== '' && (strpos($body, 'portal_partner_id()') !== false || strpos($body, 'portal_user()') !== false), "$fn() takes the client from the session");
    }

    // ---- routed only to the contracting office's coordinators ----
    $rcpt = array_map('intval', array_column(portal_request_recipients($Y), 'id'));
    t_ok(in_array($coY, $rcpt, true) && !in_array($coX, $rcpt, true) && !in_array($adm, $rcpt, true) && !in_array($omY, $rcpt, true),
        'the request goes to the coordinator(s) of the office holding the contract only — not the home branch, not admins');
    t_ok(strpos(coordinator_emails(), 'adm.' . $tag) !== false, 'coordinator_emails() still gives its other callers what it always did');
    $asStaff($coY);
    t_ok(in_array((int) $r1['id'], array_map('intval', array_column(portal_request_waiting_for_me(), 'id')), true), '"Your pending tasks": the contracting office\'s coordinator sees it');
    $labels = implode(' | ', array_column(ops_pending_tasks(), 'label'));
    t_ok(strpos($labels, 'client request') !== false, '… as "client request(s) to arrange"');
    $asStaff($coX);
    t_ok(!in_array((int) $r1['id'], array_map('intval', array_column(portal_request_waiting_for_me(), 'id')), true), 'the client\'s home-branch coordinator does not get the contract office\'s request');

    // ===================== E · portal request → the pre-filled call form ==================
    [$cid0, $e0, $url] = portal_request_to_call($r1);
    t_ok($cid0 === 0 && $e0 === '' && $url === '/call-new?from_request=' . (int) $r1['id'], 'Accept & raise the call opens /call-new pre-filled — it inserts nothing');
    $asStaff($coY);
    [$pre, $perr] = call_origin_prefill('request', (int) $r1['id']);
    t_ok($perr === '' && (int) $pre['client_id'] === $A && $pre['contract_number'] === 'CT-A-' . $tag && (int) $pre['quotation_id'] === $qA
        && (int) $pre['quote_line_id'] === $l1 && (int) $pre['vendor_id'] === $V1 && (int) $pre['ibo_office_id'] === $Y
        && $pre['inspection_required_date'] === $r1['wanted_on'] && strpos($pre['notes'], 'Works 1') !== false,
        'the form opens with the client, contract, quotation, line, vendor, site, contracting office and date');
    $asStaff($coX);
    [, $perrX] = call_origin_prefill('request', (int) $r1['id']);
    t_ok($perrX !== '', 'another office\'s coordinator cannot open it by typing the id');
    $o = $src('lib/ops.php');
    t_ok(strpos($o, "call_new_link_origin((int)\$id, \$b)") !== false && strpos($o, '[$entryErr, $entryBad] = call_entry_problems($b, $call);') !== false,
        'the form\'s own checks run before the save, and the request / deal is linked after it');
    $cNew = $ids['calls'][] = $ins('calls', ['call_code' => 'CN-' . $tag, 'client_id' => $A, 'billable_rate' => 9000, 'status' => 'OPEN', 'created_at' => date('c')]);
    call_new_link_origin($cNew, ['client_id' => $B, 'from_request' => (int) $r1['id']]);
    t_eq((int) ops_val("SELECT COALESCE(call_id,0) FROM portal_requests WHERE id=?", [(int) $r1['id']]), 0, 'a call for another client is never linked to the request');
    call_new_link_origin($cNew, ['client_id' => $A, 'from_request' => (int) $r1['id']]);
    $rr = ops_one("SELECT * FROM portal_requests WHERE id=?", [(int) $r1['id']]);
    t_ok((int) $rr['call_id'] === $cNew && $rr['status'] === 'CONVERTED', 'on save the request is linked (portal_requests.call_id) and Arranged');
    t_ok(strpos($src('lib/portal.php'), 'INSERT INTO calls') === false, 'the portal has no way left to insert a call');

    // ===================== E · the deal's "Raise order" ==================
    if (function_exists('opp_order_prefill') && function_exists('licence_enabled') && licence_enabled('operations')) {
        $asStaff($adm);
        $op = $ids['opp'][] = $ins('opportunities', ['ref' => 'D-' . $tag, 'name' => 'Deal ' . $tag, 'partner_id' => $A, 'status' => 'WON', 'office_id' => $Y, 'sbu' => 'IND',
            'requirement' => 'Valves', 'created_at' => date('c')]);
        $ins('opportunity_quotes', ['opportunity_id' => $op, 'quotation_id' => $qB === 0 ? 0 : $qA, 'linked_at' => date('c')]);
        $pdo->prepare("UPDATE quote_lines SET quote_id=? WHERE id=?")->execute([0, $l2]);   // the quotation now has ONE line
        $calls0 = (int) ops_val("SELECT COUNT(*) FROM calls");
        $ro = opp_raise_order($op, ['executing_office_id' => $X, 'inspection_required_date' => date('Y-m-d', strtotime('+9 day'))]);
        t_ok(!empty($ro['ok']) && strpos($ro['url'], '/call-new?from_opp=' . $op) === 0 && (int) ops_val("SELECT COUNT(*) FROM calls") === $calls0,
            '"Raise order" opens /call-new pre-filled from the deal — it inserts nothing');
        $pp = opp_order_prefill($op, ['executing_office_id' => $X]);
        t_ok((int) $pp['call']['client_id'] === $A && (int) $pp['call']['quotation_id'] === $qA && (int) $pp['call']['quote_line_id'] === $l1
            && (float) $pp['call']['billable_rate'] === 9000.0 && $pp['call']['billable_basis'] === 'MANDAY' && (int) $pp['call']['ibo_office_id'] === $Y
            && (int) $pp['call']['executing_office_id'] === $X && $pp['call']['contract_number'] === 'CT-A-' . $tag,
            'the form opens with the customer, quotation and its one line (rate, unit), the contract and both offices');
        $cOrd = $ids['calls'][] = $ins('calls', ['call_code' => 'CO-' . $tag, 'client_id' => $A, 'billable_rate' => 9000, 'status' => 'OPEN', 'created_at' => date('c')]);
        call_new_link_origin($cOrd, ['client_id' => $A, 'from_opp' => $op, 'quotation_id' => $qA]);
        $od = ops_one("SELECT call_id, won_quotation_id FROM opportunities WHERE id=?", [$op]);
        t_ok((int) $od['call_id'] === $cOrd && (int) $od['won_quotation_id'] === $qA, 'on save the deal is linked (opportunities.call_id) exactly as before');
        t_ok(!empty(opp_raise_order($op, [])['err']), 'a deal whose order is raised cannot open a second one');
        $pdo->prepare("UPDATE quote_lines SET quote_id=? WHERE id=?")->execute([$qA, $l2]);
    } else t_ok(true, 'operations not licensed here — the deal door is skipped');
    t_ok(strpos($src('lib/opportunities.php'), 'INSERT INTO calls') === false, 'the deal has no way left to insert a call');

    // ===================== E · repeat a complete call ==================
    $asStaff($coY);
    $full = ['client_id' => $A, 'vendor_id' => $V1, 'ibo_office_id' => $Y, 'executing_office_id' => $Y, 'sbu' => 'IND', 'activity_id' => 1,
        'inspection_type' => 'TPI', 'engagement_type' => 'SINGLE', 'billable_rate' => 9000, 'billable_basis' => 'MANDAY', 'billable_qty' => 1, 'billable_value' => 9000,
        'contract_number' => 'CT-A-' . $tag, 'quotation_id' => $qA, 'quote_line_id' => $l1, 'deliverables' => 'IR', 'reporting_frequency' => 'DAILY',
        'call_received_date' => date('Y-m-d', strtotime('-20 day')), 'inspection_required_date' => date('Y-m-d', strtotime('-15 day')),
        'inspection_dates' => date('Y-m-d', strtotime('-15 day')), 'client_call_ref' => 'PO-77', 'status' => 'OPEN', 'created_at' => date('c')];
    $src1 = $ids['calls'][] = $ins('calls', array_merge($full, ['call_code' => 'RS-' . $tag]));
    $pf = call_prefill_from_call($src1);
    t_ok(!isset($pf['id']) && !isset($pf['call_code']) && !isset($pf['status']) && !isset($pf['inspection_required_date']) && !isset($pf['inspection_dates'])
        && !isset($pf['call_received_date']) && !isset($pf['client_call_ref']), 'call_prefill_from_call(): no id, number, status or dates');
    t_ok((int) $pf['vendor_id'] === $V1 && (int) $pf['quote_line_id'] === $l1 && (float) $pf['billable_rate'] === 9000.0 && $pf['engagement_type'] === 'SINGLE'
        && $pf['deliverables'] === 'IR' && (int) $pf['executing_office_id'] === $Y, '… and every other field of the call (vendor, line, rate, shape, report types, offices)');
    $zero = $ids['calls'][] = $ins('calls', array_merge($full, ['call_code' => 'RZ-' . $tag, 'billable_rate' => 0, 'billable_value' => 0]));
    [$rz, $ez] = tosrm_recurring_from_call($zero, ['frequency' => 'MONTHLY', 'start_date' => date('Y-m-d')]);
    t_ok($rz === 0 && stripos($ez, 'unit rate') !== false, 'a ₹0 call cannot be repeated');
    $half = $ids['calls'][] = $ins('calls', array_merge($full, ['call_code' => 'RH-' . $tag, 'activity_id' => null]));
    [$rh, $eh] = tosrm_recurring_from_call($half, ['frequency' => 'MONTHLY', 'start_date' => date('Y-m-d')]);
    t_ok($rh === 0 && stripos($eh, 'Activity code') !== false, 'an incomplete call cannot be repeated — it names the missing box');
    [$rid, $re] = tosrm_recurring_from_call($src1, ['frequency' => 'WEEKLY', 'interval_n' => 1, 'start_date' => date('Y-m-d')]);
    $ids['rec'][] = $rid;
    t_ok($rid > 0 && $re === '', '"Repeat this call" makes a weekly schedule from the complete call');
    $rec = ops_one("SELECT * FROM recurring_services WHERE id=?", [$rid]);
    $n1 = (int) ops_val("SELECT COUNT(*) FROM calls");
    $g1 = tosrm_recurring_generate($rec); if ($g1) $ids['calls'][] = $g1;
    $gc = ops_one("SELECT * FROM calls WHERE id=?", [$g1]);
    t_ok($g1 > 0 && (int) ops_val("SELECT COUNT(*) FROM calls") === $n1 + 1, 'on its date one call is made');
    t_ok($gc && $gc['call_code'] !== 'RS-' . $tag && trim((string) $gc['call_code']) !== '', '… with its own call number');
    $same = true; foreach (['client_id', 'vendor_id', 'ibo_office_id', 'executing_office_id', 'contract_number', 'quotation_id', 'quote_line_id', 'billable_rate', 'billable_basis',
                            'engagement_type', 'deliverables', 'sbu', 'activity_id', 'inspection_type'] as $k) if ((string) $gc[$k] !== (string) ops_val("SELECT $k FROM calls WHERE id=?", [$src1])) $same = false;
    t_ok($same, '… a full copy of the source call (client, vendor, offices, contract, quotation, line, rate, unit, shape, report types)');
    t_ok($gc['inspection_required_date'] === date('Y-m-d') && $gc['inspection_dates'] === date('Y-m-d') && (float) $gc['billable_value'] === 9000.0 && (string) $gc['client_call_ref'] === '',
        '… with the new date, its value worked out, and not the old request\'s call number');
    t_ok($gc['source'] === 'RECURRING' && (int) $gc['generated_by_recurring_id'] === $rid, '… tagged as generated');
    // checks before generation
    $rec = ops_one("SELECT * FROM recurring_services WHERE id=?", [$rid]);
    $pdo->prepare("UPDATE partner_contracts SET end_date=? WHERE id=?")->execute([date('Y-m-d', strtotime('-1 day')), $ctA]);
    $pdo->prepare("UPDATE recurring_services SET next_run=? WHERE id=?")->execute([date('Y-m-d'), $rid]);
    $n2 = (int) ops_val("SELECT COUNT(*) FROM calls");
    t_eq(tosrm_recurring_generate(ops_one("SELECT * FROM recurring_services WHERE id=?", [$rid])), 0, 'contract expired → no call is made');
    $rec = ops_one("SELECT * FROM recurring_services WHERE id=?", [$rid]);
    t_ok((int) ops_val("SELECT COUNT(*) FROM calls") === $n2 && stripos($rec['last_problem'], 'expired') !== false && $rec['next_run'] === date('Y-m-d'),
        '… the reason is kept on the schedule and it keeps its date');
    $probs = tosrm_recurring_problems_for_me();
    t_ok(in_array($rid, array_map('intval', array_column($probs, 'id')), true), 'the coordinator sees it in "Your pending tasks"');
    t_ok(strpos(implode(' | ', array_column(ops_pending_tasks(), 'label')), 'not made') !== false, '… as "repeating call(s) not made" with the reason');
    $pdo->prepare("UPDATE partner_contracts SET end_date=? WHERE id=?")->execute([date('Y-m-d', strtotime('+200 day')), $ctA]);
    $pdo->prepare("UPDATE quote_lines SET qty=0 WHERE quote_id=?")->execute([$qA]);
    $pdo->prepare("UPDATE partner_contracts SET qty_total=? WHERE id=?")->execute([0.5, $ctA]);
    $pdo->prepare("INSERT INTO jobs (call_id, quotation_id, mandays, created_at) VALUES (?,?,?,?)")->execute([$src1, $qA, 1, date('c')]); $jUsed = (int) $pdo->lastInsertId();
    t_eq(tosrm_recurring_generate(ops_one("SELECT * FROM recurring_services WHERE id=?", [$rid])), 0, 'quantity used up → no call is made');
    t_ok(stripos((string) ops_val("SELECT last_problem FROM recurring_services WHERE id=?", [$rid]), 'used up') !== false, '… and it says so');
    $pdo->prepare("DELETE FROM jobs WHERE id=?")->execute([$jUsed]);
    $pdo->prepare("UPDATE partner_contracts SET qty_total=NULL WHERE id=?")->execute([$ctA]);
    $pdo->prepare("UPDATE quote_lines SET qty=10 WHERE id=?")->execute([$l1]);
    $pdo->prepare("UPDATE calls SET billable_rate=0, billable_value=0 WHERE id=?")->execute([$src1]);
    t_eq(tosrm_recurring_generate(ops_one("SELECT * FROM recurring_services WHERE id=?", [$rid])), 0, 'rate 0 on the source call → no call is made');
    t_ok(stripos((string) ops_val("SELECT last_problem FROM recurring_services WHERE id=?", [$rid]), cur_sym() . '0') !== false, '… and it says why');
    $pdo->prepare("UPDATE calls SET billable_rate=9000 WHERE id=?")->execute([$src1]);
    $g2 = tosrm_recurring_generate(ops_one("SELECT * FROM recurring_services WHERE id=?", [$rid])); if ($g2) $ids['calls'][] = $g2;
    t_ok($g2 > 0 && (string) ops_val("SELECT last_problem FROM recurring_services WHERE id=?", [$rid]) === '', 'once fixed, the call is made and the reason clears');
    // (g) old free-form schedules
    $old = $ids['rec'][] = $ins('recurring_services', ['client_id' => $A, 'title' => 'Old ' . $tag, 'template' => '{}', 'frequency' => 'MONTHLY', 'interval_n' => 1,
        'start_date' => date('Y-m-d'), 'end_date' => '', 'next_run' => date('Y-m-d'), 'active' => 1, 'source_call_id' => 0, 'created_at' => date('c')]);
    $n3 = (int) ops_val("SELECT COUNT(*) FROM calls");
    t_eq(tosrm_recurring_generate(ops_one("SELECT * FROM recurring_services WHERE id=?", [$old])), 0, '(g) an old free-form schedule makes nothing');
    $or = ops_one("SELECT active, paused_note FROM recurring_services WHERE id=?", [$old]);
    t_ok((int) $or['active'] === 0 && $or['paused_note'] === 'Make again from a call' && (int) ops_val("SELECT COUNT(*) FROM calls") === $n3, '… it is paused with the note "Make again from a call"');
    $t = $src('lib/tosrm.php');
    t_ok(strpos($t, "WHERE COALESCE(source_call_id,0)=0 AND COALESCE(paused_note,'')=''") !== false, '… and every old one is paused on upgrade');
    t_ok(strpos($t, 'This old schedule stays paused') !== false, '… and cannot be resumed');
    t_eq(tosrm_recurring_create(['title' => 'free form', 'client_id' => $A, 'template' => ['inspection_type' => 'TPI']]), 0, 'the free form with no call is no longer accepted');
    $cd = $src('views/ops/call_detail.php');
    t_ok(strpos($cd, 'Repeat this <?= e(Tl(\'call\')) ?>') !== false && strpos($cd, 'name="source_call_id"') !== false && strpos($cd, 'action="/recurring"') !== false,
        'the call page has "Repeat this call" (frequency, every, first date, last date)');
    t_ok(strpos($src('views/ops/recurring.php'), 'name="title"') === false, 'the old free form is gone from the Recurring screen');

    // ---- docs ----
    $doc = $src('../docs/02-permission-matrix.md') . $src('../docs/03-object-lifecycles.md') . $src('../docs/04-flows/coordinator.md') . $src('../docs/04-flows/portals-client-and-vendor.md');
    //  The coordinator Home has its own short action list: the request and a repeat not made are on it too.
    $ch = $src('views/ops/coord_home.php');
    t_ok(strpos($ch, 'portal_request_waiting_for_me()') !== false && strpos($ch, 'Client requests from the portal to arrange') !== false
        && strpos($ch, 'tosrm_recurring_problems_for_me()') !== false, 'Coordinator Home lists client portal requests to arrange and repeating calls not made');
    t_ok(substr_count($doc, 'Owner, 6 Dec 2026 — the doors that make a call, and the client portal') >= 4, 'Docs and code agree (permission matrix, lifecycles, coordinator and portal flows)');
} finally {
    $asNobody();
    $del = function ($table, $list) use ($pdo) { foreach (array_filter(array_map('intval', $list)) as $i) $pdo->prepare("DELETE FROM $table WHERE id=?")->execute([$i]); };
    foreach ($ids['req'] as $i) $pdo->prepare("DELETE FROM portal_requests WHERE id=?")->execute([(int) $i]);
    $pdo->prepare("DELETE FROM portal_requests WHERE partner_id IN (" . implode(',', array_map('intval', $ids['bp'] ?: [0])) . ")")->execute();
    $del('recurring_services', $ids['rec']); $del('calls', $ids['calls']);
    if ($ids['bp']) $pdo->exec("DELETE FROM calls WHERE client_id IN (" . implode(',', array_map('intval', $ids['bp'])) . ")");
    foreach ($ids['opp'] as $i) { $pdo->prepare("DELETE FROM opportunity_quotes WHERE opportunity_id=?")->execute([(int) $i]); $pdo->prepare("DELETE FROM opportunities WHERE id=?")->execute([(int) $i]); }
    $del('client_users', $ids['cu']); $del('partner_contracts', $ids['ct']); $del('quote_lines', $ids['ql']); $del('quote_locations', $ids['qloc']); $del('quotations', $ids['q']);
    $del('partner_addresses', $ids['addr']); $del('users', $ids['users']);
    if ($ids['bp']) $pdo->exec("DELETE FROM partner_contacts WHERE partner_id IN (" . implode(',', array_map('intval', $ids['bp'])) . ")");
    $del('business_partners', $ids['bp']); $del('offices', $ids['off']);
}
