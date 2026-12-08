<?php
// ============================================================================
//  Owner, 29 Nov 2026 (after release 3):
//    1  an inspection call needs a vendor / site, OR the tick "Inspection is at
//       the client's own premises" (the tick fills the box with the client)
//    2  clicking a "Suggested inspection engineer" puts that person in the
//       "Inspection engineer" box — also when the discipline filter had hidden them
// ============================================================================
t_section('Ops fixes after release 3 (29 Nov 2026)');
$root = dirname(__DIR__);
$src = fn($rel) => (string) file_get_contents($root . '/' . $rel);

// ---- 1 · vendor / site ----------------------------------------------------------
$req = call_required_fields();
t_ok(isset($req['vendor_id']), '1 · vendor / site is one of the red-* boxes');
$full = ['client_id' => 5, 'vendor_id' => '', 'sbu' => 'IND', 'activity_id' => 3, 'inspection_type' => 'TPI', 'call_received_date' => date('Y-m-d'),
         'inspection_required_date' => date('Y-m-d'), 'engagement_type' => 'SINGLE', 'billable_rate' => '1000', 'billable_basis' => 'MANDAY'];
[$m, $bad] = call_required_problems($full, null);
t_eq($bad, ['vendor_id'], '1 · a new call with no vendor / site is not saved');
t_ok(strpos($m, 'Please fill in: ') === 0 && strpos($m, 'Nothing was saved yet') !== false, '1 · … and the message says which box and that nothing was saved: ' . $m);
$full['vendor_id'] = 5;   // the client itself = "own premises" tick
t_eq(call_required_problems($full, null), ['', []], '1 · the client as the site (the own-premises tick) is accepted');
$old = ['id' => 9, 'client_id' => 5, 'vendor_id' => ''];
t_eq(call_required_problems(['client_id' => 5], $old)[1], [], '1 · an OLD call that never had a site stays editable');
$form = $src('views/ops/call_form.php');
t_ok(strpos($form, 'id="vendor_sel" name="vendor_id"<?= $rq(\'vendor_id\') ?>') !== false, '1 · the form marks the box with the red * and the browser check');
t_ok(strpos($form, 'or tick the box if the inspection is at the') !== false, '1 · the help line under the box says pick a site or tick the box');
t_ok(strpos($form, 'vendorSel.value = cid;') !== false, '1 · the tick fills the site box with the client');

// ---- 2 · suggested engineer chip ---------------------------------------------------
$js = $src('assets/js/app.js');
t_ok(strpos($js, "select.addEventListener('change', function () { if (document.activeElement !== input) input.value = cur(); });") !== false,
     '2 · a searchable box shows whatever the screen picked (it no longer keeps the old name)');
$jf = $src('views/ops/job_form.php');
t_ok(strpos($jf, "if (!opt) { if (window.inspShowPerson) window.inspShowPerson(id);") !== false && strpos($jf, 'window.inspShowPerson = function(id){') !== false,
     '2 · a chip for someone the filters hid switches their group (and disciplines) on, then picks them');

// ---- 3 · Money / Timing tabs open by themselves -------------------------------------
$cd = $src('views/ops/call_detail.php');
t_ok(strpos($cd, '<details class="fold" id="credit" data-tab="Money" open>') !== false && strpos($cd, '<details class="fold" data-tab="Timing &amp; SLA" open>') !== false,
     '3 · the Money and Timing & SLA tabs show their content without another click');
t_ok(strpos($cd, "\$seeRev    = function_exists('can_see_revenue')") !== false, '3 · who sees the client value in Money is unchanged (revenue right)');

// ---- 4 · hidden client-site box stays empty -------------------------------------------
t_ok(strpos($js, "if (siteShown()) autoPick(site, rows);") !== false, '4 · the client\'s site is only picked for a resident / site posting');
t_ok(strpos($js, "insp.addEventListener('change', function () { toggleOther(); toggleSite(true); });") !== false && strpos($js, "toggleOther(); toggleSite();") !== false,
     '4 · changing the type empties it; opening a saved call leaves it as saved');

// ---- 5 · on site since … / Left site ------------------------------------------------------
$jd = $src('views/ops/job_detail.php');
t_ok(strpos($jd, '<div class="step">On site since <?= e($jArrivedAt) ?>.</div>') !== false && strpos($jd, "'Arrived on site at ' . \$jArrivedAt") !== false,
     '5 · after Arrived on site the deputation says "On site since …", not "not recorded yet"');
t_ok(strpos($jd, "\$jOnSite = (\$jw['minutes'] ?? null) !== null;") !== false, '5 · a visit is still complete only with arrival AND departure');
t_ok(strpos($src('lib/trust.php'), "['EXIT' => 'Left site — recorded.'") !== false, '5 · "Left site" says Left site, not "Checked in"');

// ---- 6 · invoice from To bill carries the customer's terms and the contract ----------------
$bu = $src('lib/booksui.php');
t_ok(strpos($bu, "\$carry = books_carry_for((int)(\$in['partner_id'] ?? 0), array_map('intval', (array)\$in['jobs']));") !== false
     && strpos($bu, "\$r = books_invoice_create(\$in);") !== false, '6 · To bill → Draft invoice fills terms, credit days, contract and PO from the customer and the work');
$pdo = db(); t_as_admin();
$pdo->prepare("INSERT INTO business_partners (code,legal_name,display_name,is_client,status,created_at,payment_terms,credit_days) VALUES ('ZZB-1','ZZ Billco','ZZ Billco',1,'ACTIVE',?,'30 days from invoice',30)")->execute([date('c')]);
$bp = (int) $pdo->lastInsertId();
try {
    $carry = books_carry_for($bp, []);
    t_eq([$carry['payment_terms'], (int)$carry['credit_days']], ['30 days from invoice', 30], '6 · the customer\'s agreed terms are what the draft takes');
    $r = books_invoice_create(['partner_id' => $bp, 'payment_terms' => $carry['payment_terms'], 'credit_days' => $carry['credit_days']]);
    $inv = ops_one("SELECT invoice_date, due_date FROM invoices WHERE id=?", [(int)($r['id'] ?? 0)]);
    t_eq($inv['due_date'] ?? '', date('Y-m-d', strtotime(($inv['invoice_date'] ?? date('Y-m-d')) . ' +30 days')), '6 · … so it falls due 30 days after the invoice date, not the same day');
} finally {
    $pdo->prepare("DELETE FROM invoices WHERE partner_id=?")->execute([$bp]);
    $pdo->prepare("DELETE FROM business_partners WHERE id=?")->execute([$bp]);
}

// ---- 7 · test people: Reports to is the manager's login ------------------------------------
t_ok(strpos($src('lib/seed_testpack.php'), 'UPDATE inspectors SET reports_to_id=? WHERE id=(SELECT inspector_id FROM users WHERE id=?)")->execute([$uid[$p[6]], $uid[$p[0]]])') !== false,
     '7 · "Set up the test people" stores the manager\'s login as Reports to');
$doc = (string) file_get_contents(dirname($root) . '/docs/02-permission-matrix.md');
t_ok(strpos($doc, '19ab8.') !== false, 'docs/02 records these fixes (no permission changed)');
if (function_exists('t_as_nobody')) t_as_nobody();
