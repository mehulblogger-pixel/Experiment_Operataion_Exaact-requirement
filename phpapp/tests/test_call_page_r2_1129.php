<?php
// ============================================================================
//  Release 2 — the inspection call page as drawn (owner, 29 Nov 2026: "OK, go
//  ahead and build release 2 as drawn") + OA-04 one hold label + OA-01.2.
//  Nothing deleted: every function the old boxes had is still on the page.
// ============================================================================
t_section('Release 2 — call page layout, one hold label, step 6 line (29 Nov 2026)');

$root = dirname(__DIR__);
$det  = (string) file_get_contents($root . '/views/ops/call_detail.php');
$js   = (string) file_get_contents($root . '/assets/js/app.js');
$css  = (string) file_get_contents($root . '/assets/css/app.css');
$form = (string) file_get_contents($root . '/views/ops/call_form.php');

// ---- 1 header card -----------------------------------------------------------
t_ok(strpos($det, 'class="cd-head"') !== false && strpos($det, 'class="cd-meta"') !== false, '1 · one header card: number, status, client, offices, dates');
t_ok(strpos($det, 'details class="cd-more"') !== false && strpos($det, '✉️ Open in Outlook') !== false,
     '1 · Open in Outlook kept, under "⋯ More"');
//  Owner, 6 Dec 2026: "Cancel and hold shall be there, no delete option" — Delete call is gone.
t_ok(strpos($det, 'Delete call') === false && strpos($det, 'cc_panel($call)') !== false, '1 · no Delete call — Cancel · Hold instead');

// ---- 2 next step (reuses the playbook's steps, the existing .nowband) ------------
t_ok(strpos($det, 'class="nowband cd-next"') !== false && strpos($det, 'tosrm_call_playbook($call)') !== false, '2 · one next-step line, read from the playbook\'s own four steps (no second copy of the logic)');
t_ok(strpos($det, 'tosrm_render_call_playbook') === false, '2 · the big Order playbook box is replaced by that line');
t_ok(strpos($det, 'Carried out by') !== false, '2 · a contracting-office viewer is still told who carries the work out');

// ---- 3 sold under -------------------------------------------------------------------
t_ok(strpos($det, 'class="cd-sold"') !== false && substr_count($det, 'class="cd-cell"') === 3, '3 · one "Sold under" card with three boxes: contract, quotation, PO');
t_ok(substr_count($det, 'action="/call-link-commercial"') === 2, '3 · link the contract and the PO from their own box (same route as before)');
t_ok(strpos($det, 'action="/contract-override"') !== false && strpos($det, 'Request an exception') !== false, '3 · the exception request for an expired / used-up contract is kept');
t_ok(strpos($det, "'UNREGISTERED'") !== false && strpos($det, 'Contract not in the register') !== false, '3 · "not in the register" shows in the contract box');
foreach (['No quotation is linked to this order', 'Link this <?= e(Tl(\'call\')) ?> to what it was sold under', '⚠ Contract number not available', 'Nothing has been given out yet'] as $gone)
    t_ok(strpos($det, $gone) === false, '3 · old full-width box gone: "' . strip_tags($gone) . '"');

// ---- 4 numbered tabs ------------------------------------------------------------------
t_ok(strpos($det, 'data-tabs-style="numbered"') !== false, '4 · numbered tabs (circles joined by a line)');
t_ok(strpos($js, "var isNumbered = wrap.getAttribute('data-tabs-style') === 'numbered'") !== false && strpos($js, 'isStepper && !isNumbered && j < i') !== false,
     '4 · a record page gets no ticks on earlier tabs — they are not a sequence');
t_ok(strpos($css, '.tabbar.stepper.numbered') !== false, '4 · its own look, also on a phone (scrolls sideways)');
t_ok(strpos($det, 'data-tab="Communication"') !== false && strpos($det, 'tosrm_render_comms') !== false, '4 · Communication has its own tab');
t_ok(strpos($det, 'data-tab="Status &amp; questions"') !== false && strpos($det, 'tosrm_render_call_panel') !== false && strpos($det, '$statusTab') !== false,
     '4 · the service request is the "Status & questions" tab, only when call_status_tab_shown()');
foreach (['The order', '&amp; people', "'s references", 'Notes'] as $g) t_ok(strpos($det, '<h4>') !== false && strpos($det, $g) !== false, '4 · Overview group: ' . html_entity_decode($g));
foreach (['client_call_ref', 'supply_po_ref', 'pochain_lines', 'offered_scope', 'ops_report_progress_line', 'custom_display', 'chargeable_head_labels', 'custid_call_location', 'site_address_id'] as $k)
    t_ok(strpos($det, $k) !== false, '4 · nothing dropped from the Overview: ' . $k);
t_ok(strpos($det, 'chain_history_panel') !== false && strpos($det, 'tosrm_render_call_sla') !== false && strpos($det, 'data-tab="Money"') !== false, '4 · Money, Timing & SLA and Inspection history kept');

// ---- the portal rule ----------------------------------------------------------------------
$pdo = db();
t_as_admin();
$pdo->prepare("INSERT INTO business_partners (code,legal_name,display_name,is_client,status,created_at) VALUES ('ZZR2A','ZZR2 Portal Co','ZZR2 Portal Co',1,'ACTIVE',?)")->execute([date('c')]);
$withPortal = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO business_partners (code,legal_name,display_name,is_client,status,created_at) VALUES ('ZZR2B','ZZR2 Plain Co','ZZR2 Plain Co',1,'ACTIVE',?)")->execute([date('c')]);
$plain = (int) $pdo->lastInsertId();
try {
    if (function_exists('portal_migrate')) portal_migrate();
    $pdo->prepare("INSERT INTO client_users (partner_id,email,name,is_active,created_at) VALUES (?,?,?,1,?)")->execute([$withPortal, 'zzr2@tb-test.example', 'ZZR2 portal', date('c')]);
    t_ok(call_status_tab_shown(['id' => 0, 'client_id' => $withPortal]), 'portal · a client with an active portal login gets "Status & questions"');
    t_ok(!call_status_tab_shown(['id' => 0, 'client_id' => $plain]), 'portal · a client without one does not — the coordinator is not shown it');
    $pdo->prepare("UPDATE client_users SET is_active=0 WHERE partner_id=?")->execute([$withPortal]);
    t_ok(!call_status_tab_shown(['id' => 0, 'client_id' => $withPortal]), 'portal · a switched-off portal login does not count');
} finally {
    $pdo->prepare("DELETE FROM client_users WHERE partner_id IN (?,?)")->execute([$withPortal, $plain]);
    $pdo->prepare("DELETE FROM business_partners WHERE id IN (?,?)")->execute([$withPortal, $plain]);
}

// ---- OA-04 and OA-01.2 ------------------------------------------------------------------------
t_eq(PARTNER_HOLD_STATES['BLOCKED'], 'On hold', 'OA-04 · a stored BLOCKED reads "On hold"');
t_ok(!isset(PARTNER_HOLD_OFFER['BLOCKED']), 'OA-04 · "Blocked" is no longer offered');
$holds = (string) file_get_contents($root . '/views/ops/client_holds.php');
t_ok(strpos($holds, 'PARTNER_HOLD_OFFER') !== false, 'OA-04 · the Client holds screen offers the one list');
t_ok(strpos($form, 'id="rt_from"') !== false && strpos($form, "'Reports for: '") !== false, 'OA-01.2 · step 6 says "Reports for: <service line> (chosen in step 2) · change"');

// ---- docs agree ---------------------------------------------------------------------------------
$doc2 = (string) file_get_contents(dirname($root) . '/docs/02-permission-matrix.md');
$doc3 = (string) file_get_contents(dirname($root) . '/docs/03-object-lifecycles.md');
t_ok(strpos($doc2, 'call_status_tab_shown') !== false, 'docs/02 records who sees "Status & questions"');
t_ok(strpos($doc3, '"Blocked" is no longer made') !== false, 'docs/03 records the one hold label');
if (function_exists('t_as_nobody')) t_as_nobody();
