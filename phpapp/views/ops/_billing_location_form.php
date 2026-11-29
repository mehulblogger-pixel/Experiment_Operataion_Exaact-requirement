<?php
// THE one form that adds a billing address (a GSTIN + its office address) to a
// customer. It is shown in the Billing addresses box (master record and Sales
// customer page) AND on the master record's Addresses tab — one form, one save
// path (custid_add_location), so there are never two screens for the same thing
// (owner, 27 Nov 2026: A3). Since 29 Nov 2026 it is the address form every other
// address uses too (views/ops/_address_form.php), fixed to "Billing address":
// the same boxes — Street 1, Street 2, Town, Village, City, City (metro), District,
// PIN — with the GSTIN, whose State is read from it.
//   $pp     — the business_partners row
//   $blBack — 'partner' | 'customer' | 'addresses': where Add lands back
//   $blFid  — a prefix for the box ids, so the form can sit twice on one page
if (empty($pp)) return;
$af_p = $pp; $af_a = null; $af_type = 'BILLING';
$af_back = in_array($blBack ?? '', ['partner', 'customer', 'addresses'], true) ? $blBack : 'partner';
$af_fid = preg_replace('/[^a-z0-9-]/', '', (string) ($blFid ?? 'bl')) ?: 'bl';
include __DIR__ . '/_address_form.php';
?>
<p class="muted" style="margin:6px 0 0;font-size:12.5px">With the same GSTIN as one already listed, the address and city are needed so the two offices can be told apart. <?= e(Tlp('quote')) ?>, contracts, <?= e(Tlp('call')) ?> and invoices then choose which address they are billed to.</p>
