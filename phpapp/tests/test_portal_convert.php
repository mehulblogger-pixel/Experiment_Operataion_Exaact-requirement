<?php
// Accepting a portal request raises the actual call (open item P1).
//  Owner, 6 Dec 2026 ("no ₹0 call"): it now opens the New inspection call form,
//  filled in from the request; the request is linked when that form is saved.
t_section('portal request -> call (P1)');

portal_migrate();

// A client, and a request they raised through the portal.
db()->prepare("INSERT INTO business_partners (display_name, legal_name, is_client, created_at)
    VALUES (?,?,?,?)")->execute(['Nirma Ltd', 'Nirma Limited', 1, date('c')]);
$pid = (int)db()->lastInsertId();
db()->prepare("INSERT INTO portal_requests (partner_id, subject, detail, site, wanted_on, contact_name, contact_phone, status, created_at)
    VALUES (?,?,?,?,?,?,?,'NEW',?)")
    ->execute([$pid, 'Third-party inspection of pressure vessels', 'Two vessels at the Bharuch plant, hydro + NDT.',
               'Bharuch works', '2026-09-15', 'R. Shah', '9800000000', date('c')]);
$reqId = (int)db()->lastInsertId();
$req = ops_one("SELECT * FROM portal_requests WHERE id=?", [$reqId]);
$calls0 = (int)ops_val("SELECT COUNT(*) FROM calls");

// Convert it: the form's address, and nothing inserted.
[$callId, $err, $url] = portal_request_to_call($req);
t_ok($callId === 0 && $err === '' && $url === '/call-new?from_request=' . $reqId, 'converting opens the New inspection call form for the request');
t_eq((int)ops_val("SELECT COUNT(*) FROM calls"), $calls0, 'no call is made by the conversion itself');

// What the form opens with.
$pre = call_prefill_from_request($req);
t_eq((int)$pre['client_id'], $pid, 'the form carries the client from the request');
t_eq($pre['inspection_required_date'], '2026-09-15', 'the wanted-by date carries across');
t_ok(strpos((string)$pre['notes'], 'pressure vessels') !== false, 'the client brief is folded into the call notes');
t_ok(strpos((string)$pre['notes'], 'Bharuch works') !== false, 'the site is recorded on the call');
t_ok(strpos((string)$pre['notes'], 'R. Shah') !== false, 'the client contact is recorded on the call');
t_eq((int)$pre['from_request'], $reqId, 'the form remembers the request, to link it on save');

// Saving the form links the two (as the handler does after its own checks).
db()->prepare("INSERT INTO calls (call_code, client_id, billable_rate, status, created_at) VALUES (?,?,?,'OPEN',?)")
    ->execute(['PC-' . getmypid(), $pid, 8000, date('c')]);
$newCall = (int)db()->lastInsertId();
call_new_link_origin($newCall, ['client_id' => $pid, 'from_request' => $reqId]);
$req2 = ops_one("SELECT * FROM portal_requests WHERE id=?", [$reqId]);
t_ok((int)$req2['call_id'] === $newCall && $req2['status'] === 'CONVERTED', 'on save the request is linked to the call and marked Arranged');
[$again, $err2] = portal_request_to_call($req2);
t_eq($again, $newCall, 'converting an already-linked request reuses the same call — never a duplicate');
call_new_link_origin($newCall + 1000, ['client_id' => $pid, 'from_request' => $reqId]);
t_eq((int)ops_val("SELECT call_id FROM portal_requests WHERE id=?", [$reqId]), $newCall, 'a second call never re-links an arranged request');

// A null/missing request is refused cleanly.
[$z, $ze] = portal_request_to_call(null);
t_ok($z === 0 && $ze !== '', 'a missing request is refused, not fatal');
db()->prepare("DELETE FROM calls WHERE id=?")->execute([$newCall]);
