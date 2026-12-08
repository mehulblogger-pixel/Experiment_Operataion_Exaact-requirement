<?php
// ============================================================================
//  Owner, 8 Dec 2026 — the client portal:
//   1 · "On site": arrival / leaving per engineer per day, within the site boundary or not —
//       never the position;
//   2 · the product to inspect (Tubes, Pressure vessels …) under the product groups;
//   3 · "+ Add a new vendor" with the staff checks; the client's own duplicate refused, a
//       register-wide match shown only to our coordinator; nothing enters the vendor
//       register until the coordinator adds it on the full form;
//   4 · documents on every request — checked, photos made smaller — going with the call.
// ============================================================================
t_section('Owner 8 Dec — client portal: on site, product to inspect, new vendor, documents');
$root = dirname(__DIR__); $src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$pdo = db(); $tag = 'pv' . getmypid(); $prev = $_SESSION ?? [];
$ids = ['bp' => [], 'off' => [], 'users' => [], 'cu' => [], 'calls' => [], 'jobs' => [], 'addr' => [], 'req' => [], 'tmp' => []];
portal_migrate(); pitem_migrate(); preq_migrate(); if (function_exists('trust_migrate')) trust_migrate(); if (function_exists('geofence_migrate')) geofence_migrate();
$ins = function ($table, array $row) use ($pdo) {
    $pdo->prepare("INSERT INTO $table (" . implode(',', array_keys($row)) . ") VALUES (" . implode(',', array_fill(0, count($row), '?')) . ")")->execute(array_values($row));
    return (int) $pdo->lastInsertId();
};
$asStaff = function ($uid) { unset($_SESSION['cuid']); $_SESSION['uid'] = (int) $uid; current_user(true); ua(true); };
$asClient = function ($cuid) { unset($_SESSION['uid']); current_user(true); ua(true); $_SESSION['cuid'] = (int) $cuid; if (function_exists('auth_bind_identity')) auth_bind_identity('cuid'); };
$gstin = function ($pan) { $f = '24' . $pan . '1Z'; return $f . commercial_gstin_check_char($f); };
$tmp = function ($bytes, $ext) use (&$ids) { $f = tempnam(sys_get_temp_dir(), 'pv') . '.' . $ext; file_put_contents($f, $bytes); $ids['tmp'][] = $f; return $f; };
try {
    $X = $ids['off'][] = $ins('offices', ['code' => 'P' . substr($tag, -4), 'name' => 'Office ' . $tag, 'city' => 'Vadodara', 'is_ahmedabad' => 0]);
    $bp = function ($name, $client, $vendor, $g = '') use ($ins, &$ids, $X) {
        return $ids['bp'][] = $ins('business_partners', ['legal_name' => $name, 'display_name' => $name, 'is_client' => $client, 'is_vendor' => $vendor, 'gstin' => $g,
            'status' => 'ACTIVE', 'home_branch_id' => $X, 'created_at' => date('c')]);
    };
    $A = $bp("Kesar Industries $tag", 1, 0);
    $own = $bp("Shreeram Fabricators Pvt Ltd $tag", 0, 1, $gstin('AAACS' . substr('1234', 0, 4) . 'F'));
    $other = $bp("Kaveri Forge $tag", 0, 1, $gstin('AAACK5678G'));            // another client's vendor
    $adm = $ids['users'][] = $ins('users', ['username' => 'adm_' . $tag, 'first_name' => 'Adm', 'last_name' => 'T', 'email' => 'adm.' . $tag . '@example.test', 'role' => 'MASTER_ADMIN', 'is_active' => 1]);
    $cu = $ids['cu'][] = $ins('client_users', ['partner_id' => $A, 'email' => 'rita.' . $tag . '@example.test', 'name' => 'Rita', 'password_hash' => 'x', 'is_active' => 1, 'must_change' => 0, 'perms' => '', 'created_at' => date('c')]);
    $C = $ids['calls'][] = $ins('calls', ['call_code' => 'PV-' . $tag, 'client_id' => $A, 'vendor_id' => $own, 'status' => 'ALLOCATED', 'ibo_office_id' => $X, 'executing_office_id' => $X, 'created_at' => date('c')]);
    $insp = $ids['users'][] = 0;
    $pdo->prepare("INSERT INTO inspectors (name, status) VALUES (?, 'ACTIVE')")->execute(["Ravi $tag"]); $ravi = (int) $pdo->lastInsertId();
    $J = $ids['jobs'][] = $ins('jobs', ['job_code' => 'PVJ-' . $tag, 'call_id' => $C, 'inspector_id' => $ravi, 'executing_office_id' => $X, 'closed_flag' => 0, 'stage' => 'ALLOCATED',
        'site_lat' => 22.3072, 'site_lon' => 73.1812, 'site_geofence_m' => 300, 'created_at' => date('c')]);

    // ---- 1 · On site ----
    $d = fn($n) => date('Y-m-d', strtotime("$n day"));
    $sv = function ($kind, $day, $time, $lat, $lon) use ($ins, $J, $ravi) { return $ins('site_visits', ['job_id' => $J, 'inspector_id' => $ravi, 'kind' => $kind, 'lat' => $lat, 'lon' => $lon, 'at' => $day . 'T' . $time . ':00+05:30', 'created_at' => date('c')]); };
    $sv('ENTRY', $d(-2), '09:42', 22.3080, 73.1815); $sv('INTERIM', $d(-2), '12:00', 22.3080, 73.1815); $sv('EXIT', $d(-2), '17:10', 22.3075, 73.1810);
    $sv('ENTRY', $d(-1), '10:05', 22.4000, 73.3000);                       // 14 km away, never checked out
    $sv('ENTRY', $d(0), '09:55', null, null);                               // no position, still there today
    $asClient($cu);
    $pres = portal_site_presence($C);
    t_eq(count($pres), 3, 'one line per engineer per day (the mid-visit check-in is not a line)');
    t_ok($pres[0]['in'] === '09:42' && $pres[0]['out'] === '17:10' && $pres[0]['where'] === 'IN', 'day 1: arrived 09:42, left 17:10, within the site boundary');
    t_ok($pres[1]['where'] === 'OUT' && $pres[1]['out_note'] === 'check-out not recorded', 'day 2: outside the boundary, and the missing check-out is said plainly');
    t_ok($pres[2]['where'] === 'NOLOC' && $pres[2]['out_note'] === 'still on site', 'today: no position sent — "location not recorded"; not yet left — "still on site"');
    $keys = array_unique(array_merge(...array_map('array_keys', $pres)));
    t_ok(!array_intersect($keys, ['lat', 'lon', 'distance', 'photo_data', 'accuracy']), 'the client is never given a position, a distance or a photo');
    $pdo->prepare("UPDATE jobs SET site_lat=NULL, site_lon=NULL WHERE id=?")->execute([$J]);
    t_ok(portal_site_presence($C)[0]['where'] === 'NOSITE', 'no site location on record — "site location not recorded", times still shown');
    $other2 = $bp("Other Client $tag", 1, 0); $cu2 = $ids['cu'][] = $ins('client_users', ['partner_id' => $other2, 'email' => 'o.' . $tag . '@example.test', 'name' => 'O', 'password_hash' => 'x', 'is_active' => 1, 'must_change' => 0, 'perms' => '', 'created_at' => date('c')]);
    $asClient($cu2); t_eq(portal_site_presence($C), [], 'another client sees nothing of this call');
    $lp = $src('lib/portal.php'); $at = strpos($lp, "case 'portal/call':");
    t_ok($at !== false && strpos(substr($lp, $at, 400), "portal_need('calls'") !== false && strpos(substr($lp, $at, 400), "'presence' => portal_site_presence(") !== false,
         'the call page shows it under the existing right "See work orders and visits"');

    // ---- 2 · Product to inspect ----
    $g = pitem_groups();
    $tubes = (int) (array_search('Tubes', $g['PIPE']['items'] ?? [], true) ?: 0);
    $pv = (int) (array_search('Pressure vessels', $g['MECH']['items'] ?? [], true) ?: 0);
    t_ok($tubes > 0 && $pv > 0, 'the list carries items under the product groups — Tubes under Pipes & Fittings, Pressure vessels under Mechanical equipment');
    $n = pitem_normalize(['product_item_id' => (string) $tubes, 'product_category' => 'VALVE']);
    t_ok($n['product_category'] === 'PIPE' && (int) $n['product_item_id'] === $tubes, 'picking Tubes files the call under its own group, whatever group was set');
    t_ok(strpos(pitem_call_label(['product_item_id' => $tubes, 'product_category' => 'PIPE']), 'Tubes (') === 0, 'a call reads "Tubes (Pipes & Fittings)"');
    t_eq(pitem_normalize(['product_item_id' => '999999999', 'product_category' => 'VALVE'])['product_category'], 'VALVE', 'an item that does not exist changes nothing');
    $seeded = (int) ops_val("SELECT COUNT(*) FROM lookup_values v JOIN lookup_types t ON t.id=v.type_id WHERE t.type_key='product_item'");
    setting_set('product_items_seeded', ''); pitem_seed_once();
    t_eq((int) ops_val("SELECT COUNT(*) FROM lookup_values v JOIN lookup_types t ON t.id=v.type_id WHERE t.type_key='product_item'"), $seeded, 'seeding again never adds an item twice');

    // ---- 3 · New vendor ----
    $asClient($cu);
    t_ok(in_array($own, portal_req_vendor_ids(), true) && !in_array($other, portal_req_vendor_ids(), true), 'the client\'s vendor list: its own vendor, not another client\'s');
    $nvOk = ['vendor_id' => 'NEW', 'nv_name' => 'Vishwa Tubes ' . $tag, 'line1' => 'Plot 12, GIDC', 'city_pick' => 'Vadodara', 'state' => 'Gujarat', 'pincode' => '390010',
             'nv_contact' => 'R. Shah', 'nv_mobile' => '+91 98250 12345', 'nv_email' => '', 'nv_location' => '22.3072, 73.1812',
             'product_item_id' => (string) $tubes, 'inspection_type' => (string) array_key_first(portal_req_types()), 'wanted_on' => $d(5)];
    $n0 = (int) ops_val("SELECT COUNT(*) FROM portal_requests");
    foreach ([['nv_name' => ''], ['nv_gstin' => '24AAACS1234F1Z9'], ['line1' => ''], ['city_pick' => '', 'city' => ''], ['pincode' => '39001'],
              ['nv_contact' => ''], ['nv_mobile' => '12345', 'nv_email' => ''], ['nv_mobile' => '', 'nv_email' => ''], ['nv_email' => 'not-mail', 'nv_mobile' => ''],
              ['nv_location' => 'somewhere nice'], ['product_item_id' => ''], ['product_item_id' => 'OTHER', 'product_item_other' => '']] as $bad)
        t_ok(portal_request_create(array_merge($nvOk, $bad)) !== '', 'refused: ' . json_encode($bad, JSON_UNESCAPED_UNICODE));
    $dupMsg = portal_request_create(array_merge($nvOk, ['nv_name' => 'Shreeram Fabricators ' . $tag]));
    t_ok(stripos($dupMsg, 'You already have') !== false && strpos($dupMsg, 'Shreeram Fabricators Pvt Ltd') !== false, 'the client\'s OWN vendor typed again ("… Pvt Ltd" left off) is refused, naming it');
    t_eq((int) ops_val("SELECT COUNT(*) FROM portal_requests"), $n0, 'nothing refused was written');
    $vendors0 = (int) ops_val("SELECT COUNT(*) FROM business_partners");
    t_eq(portal_request_create($nvOk), '', 'a complete new vendor is sent');
    $r1 = ops_one("SELECT * FROM portal_requests WHERE partner_id=? ORDER BY id DESC LIMIT 1", [$A]); $ids['req'][] = (int) $r1['id'];
    $nv = preq_nv($r1);
    t_ok($r1['nv_status'] === 'PENDING' && $nv['mobile'] === '9825012345' && $nv['city'] === 'Vadodara' && abs($nv['lat'] - 22.3072) < 0.0001, 'saved for our coordinator: mobile cleaned to 10 digits, city from the list, location read');
    t_ok((int) $r1['product_item_id'] === $tubes && stripos($r1['subject'], 'Tubes') === 0, 'with the product to inspect: Tubes');
    t_eq((int) ops_val("SELECT COUNT(*) FROM business_partners"), $vendors0, 'nothing was added to the vendor register');
    t_eq(portal_request_create(array_merge($nvOk, ['nv_name' => 'Kaveri Forge Private Limited', 'nv_gstin' => $gstin('AAACK5678G')])), '', 'another client\'s vendor (same GSTIN) typed in: sent, and the client is not told whose it is');
    $r2 = ops_one("SELECT * FROM portal_requests WHERE partner_id=? ORDER BY id DESC LIMIT 1", [$A]); $ids['req'][] = (int) $r2['id'];
    t_ok((int) $r2['nv_match_id'] === $other, '… our coordinator sees the possible match on our register');
    t_ok(strpos($src('views/portal/request.php'), 'nv_match') === false, 'the client\'s page never reads the match');

    // ---- the coordinator: use the vendor we have, or add on the full form ----
    $asStaff($adm);
    t_eq(preq_vendor_link((int) $r2['id'], $other), '', '"Use Kaveri Forge": the request now uses the vendor on our register');
    t_ok((int) ops_val("SELECT vendor_id FROM portal_requests WHERE id=?", [(int) $r2['id']]) === $other && ops_val("SELECT nv_status FROM portal_requests WHERE id=?", [(int) $r2['id']]) === 'LINKED', '… marked linked, nothing created');
    $old = preq_partner_form_old($r1);
    t_ok($old['legal_name'] === 'Vishwa Tubes ' . $tag && (int) $old['is_vendor'] === 1 && $old['contact_mobile'] === '9825012345' && (int) $old['from_request'] === (int) $r1['id'],
         '"Add to vendor master" opens the full Directory form filled in, as a vendor, carrying the request');
    $newV = $bp('Vishwa Tubes ' . $tag, 0, 1);                               // what the full form saves
    t_eq(preq_vendor_created($newV, (int) $r1['id']), 'Vishwa Tubes ' . $tag, 'after the form saved it …');
    $r1b = ops_one("SELECT * FROM portal_requests WHERE id=?", [(int) $r1['id']]);
    $addr = ops_one("SELECT * FROM partner_addresses WHERE id=?", [(int) $r1b['site_address_id']]); if ($addr) $ids['addr'][] = (int) $addr['id'];
    t_ok($r1b['nv_status'] === 'ADDED' && (int) $r1b['vendor_id'] === $newV && $addr && $addr['line1'] === 'Plot 12, GIDC' && $addr['pincode'] === '390010' && abs((float) $addr['site_lat'] - 22.3072) < 0.0001,
         '… the address the client gave is on the new vendor (with its location) and the request uses it');
    t_eq(preq_vendor_created($newV, (int) $r1['id']), '', 'a second save adds nothing more');
    $idx = $src('index.php');
    t_ok(strpos($idx, "preq_vendor_created((int)\$id, (int)\$b['from_request'])") !== false && strpos($idx, "'old' => preq_partner_form_old(\$pr)") !== false, 'the full form is the only way in — its GSTIN, PAN and name checks run on save');

    // ---- 4 · documents ----
    $asClient($cu);
    $img = imagecreatetruecolor(2600, 2000); for ($i = 0; $i < 4000; $i++) imagefilledrectangle($img, mt_rand(0, 2599), mt_rand(0, 1999), mt_rand(0, 2599), mt_rand(0, 1999), mt_rand(0, 0xFFFFFF));
    ob_start(); imagejpeg($img, null, 100); $jpg = ob_get_clean();
    $pdf = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n" . str_repeat(' ', 2000);
    $files = function (array $list) { $f = ['name' => [], 'type' => [], 'tmp_name' => [], 'error' => [], 'size' => []];
        foreach ($list as [$n, $t, $p]) { $f['name'][] = $n; $f['type'][] = $t; $f['tmp_name'][] = $p; $f['error'][] = 0; $f['size'][] = filesize($p); } return $f; };
    [$e1, $l1] = preq_files_from_upload($files([['site.exe', 'application/octet-stream', $tmp('MZ', 'exe')]]));
    t_ok($e1 !== '' && !$l1, 'a program file is refused');
    [$e2, $l2] = preq_files_from_upload($files([['PO 4471.pdf', 'application/pdf', $tmp($pdf, 'pdf')], ['weld.jpg', 'image/jpeg', $tmp($jpg, 'jpg')]]));
    t_ok($e2 === '' && count($l2) === 2, 'a PDF and a photo are accepted together');
    t_ok($l2[0]['bytes'] === $pdf, 'the PDF is kept exactly as sent');
    t_ok(strlen($l2[1]['bytes']) < (int) $l2[1]['orig'], 'the photo is made smaller (' . preq_size_text($l2[1]['orig']) . ' → ' . preq_size_text(strlen($l2[1]['bytes'])) . ')');
    $_FILES['docs'] = $files([['PO 4471.pdf', 'application/pdf', $tmp($pdf, 'pdf')], ['weld.jpg', 'image/jpeg', $tmp($jpg, 'jpg')]]);
    t_eq(portal_request_create(array_merge($nvOk, ['vendor_id' => (string) $own, 'site_address_id' => 0])), '', 'a request with two documents is sent');
    unset($_FILES['docs']);
    $r3 = ops_one("SELECT * FROM portal_requests WHERE partner_id=? ORDER BY id DESC LIMIT 1", [$A]); $ids['req'][] = (int) $r3['id'];
    t_eq(count(preq_files((int) $r3['id'])), 2, 'both documents are with the request');
    $asStaff($adm);
    $C2 = $ids['calls'][] = $ins('calls', ['call_code' => 'PV2-' . $tag, 'client_id' => $A, 'vendor_id' => $own, 'status' => 'OPEN', 'created_at' => date('c')]);
    call_new_link_origin($C2, ['client_id' => $A, 'from_request' => (int) $r3['id']]);
    t_eq(count(preq_files_for_call($C2)), 2, 'when the call is raised from the request, the documents go with it');
    t_ok(strpos($src('views/ops/call_detail.php'), 'preq_files_for_call') !== false && strpos($src('views/ops/portal_users.php'), 'preq_files(') !== false, 'staff see them on the request and on the call');

    t_ok(strpos($src('../docs/02-permission-matrix.md'), 'Owner, 8 Dec 2026 — client portal') !== false && strpos($src('../docs/03-object-lifecycles.md'), 'New vendor on a portal request') !== false,
         'Docs and code agree');
} finally {
    $_SESSION = $prev; unset($_FILES['docs']); if (function_exists('current_user')) current_user(true); if (function_exists('ua')) ua(true);
    $del = function ($table, $list) use ($pdo) { foreach (array_filter(array_map('intval', $list)) as $i) $pdo->prepare("DELETE FROM $table WHERE id=?")->execute([$i]); };
    foreach ($ids['req'] as $i) $pdo->prepare("DELETE FROM portal_request_files WHERE request_id=?")->execute([(int) $i]);
    if ($ids['bp']) $pdo->exec("DELETE FROM portal_requests WHERE partner_id IN (" . implode(',', array_map('intval', $ids['bp'])) . ")");
    foreach ($ids['jobs'] as $j) $pdo->prepare("DELETE FROM site_visits WHERE job_id=?")->execute([(int) $j]);
    $del('jobs', $ids['jobs']); $del('calls', $ids['calls']); $del('client_users', $ids['cu']); $del('partner_addresses', $ids['addr']);
    $del('users', array_filter($ids['users']));
    if (!empty($ravi)) $pdo->prepare("DELETE FROM inspectors WHERE id=?")->execute([$ravi]);
    $del('business_partners', $ids['bp']); $del('offices', $ids['off']);
    foreach ($ids['tmp'] as $f) @unlink($f);
}
