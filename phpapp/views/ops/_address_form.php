<?php
// ============================================================================
//  THE address form (owner, 29 Nov 2026) — add or change any address of a
//  client, vendor or site, on the Addresses tab, the Billing addresses box and
//  the Sales customer page. One set of boxes (lib/address.php), in one order:
//    Type · Name · [GSTIN when it is a billing address]
//    Street 1 · Street 2 · Town · Village · City (+ Add your city) ·
//    City (metro) · District · State · PIN code
//  A billing address takes its State from its GSTIN, so State is not asked
//  twice. Saved through ONE path per kind: an ordinary address by
//  /partner-add (add) or /partner-address-edit (change); a billing address by
//  custid_add_location() / custid_update_location(), which check the GSTIN.
//
//  In:  $af_p    — the business_partners row
//       $af_a    — the address being changed, or null to add one
//       $af_back — 'addresses' | 'partner' | 'customer': where Save lands
//       $af_fid  — a unique prefix for the box ids (the form can sit twice on a page)
//       $af_type — 'BILLING' to fix the form to a billing address (Billing box)
// ============================================================================
if (empty($af_p) || !function_exists('addr_fields_html')) return;
addr_migrate();
$af_a    = $af_a ?? null;
$af_back = in_array($af_back ?? '', ['addresses', 'partner', 'customer'], true) ? $af_back : 'addresses';
$af_fid  = preg_replace('/[^a-z0-9-]/i', '', (string) ($af_fid ?? 'af')) ?: 'af';
$af_type = (string) ($af_type ?? '');
$afEdit  = is_array($af_a) && !empty($af_a['id']);
$afClient = !empty($af_p['is_client']);
$afBillRow = $afEdit && (int) ($af_a['is_billing'] ?? 0) === 1;
$afPan = strtoupper(trim((string) ($af_p['pan'] ?? '')));
$afCanBill = $afClient && trim((string) ($af_p['gstin'] ?? '')) !== '' && function_exists('custid_can_edit') && custid_can_edit($af_p);
$afLockBill = $afBillRow || ($af_type === 'BILLING' && !$afEdit);
$afTypes = lk_options_or('address_type', ADDRESS_TYPES);
//  A client's billing address always carries a GSTIN: it is offered only where one can be
//  typed, and an ordinary address is changed, never turned into one.
if (!$afCanBill || $afEdit) unset($afTypes['BILLING']);
if ($afEdit) {
    $afAction = $afBillRow ? '/partner-billing-location?id=' . (int) $af_p['id'] : '/partner-address-edit?id=' . (int) $af_p['id'];
} else {
    $afAction = $afLockBill ? '/partner-billing-location?id=' . (int) $af_p['id'] : '/partner-add?id=' . (int) $af_p['id'] . '&kind=address';
}
$afCurType = $afEdit ? (string) $af_a['address_type'] : '';
?>
<form method="post" action="<?= e($afAction) ?>" class="inline-add addr-form" data-af-form style="margin-top:8px">
  <input type="hidden" name="back" value="<?= e($af_back) ?>">
  <?php if ($afEdit && $afBillRow): ?><input type="hidden" name="do" value="update"><input type="hidden" name="loc" value="<?= (int) $af_a['id'] ?>">
  <?php elseif ($afEdit): ?><input type="hidden" name="addr" value="<?= (int) $af_a['id'] ?>">
  <?php elseif ($afLockBill): ?><input type="hidden" name="do" value="add"><?php endif; ?>

  <?php if ($afLockBill): ?>
    <input type="hidden" name="address_type" value="BILLING">
    <div class="ff"><label>Type</label><input class="form-control" value="Billing address" readonly></div>
  <?php else: ?>
    <div class="ff"><label for="<?= $af_fid ?>-type">Type</label>
      <select class="form-control" id="<?= $af_fid ?>-type" name="address_type" data-af-type>
        <?php foreach ($afTypes as $k => $v): ?><option value="<?= e($k) ?>"<?= $k === $afCurType ? ' selected' : '' ?>><?= e($k === 'BILLING' ? $v . ' (with its GSTIN)' : $v) ?></option><?php endforeach; ?>
      </select></div>
  <?php endif; ?>
  <div class="ff"><label for="<?= $af_fid ?>-label">Name <span class="muted">— optional</span></label>
    <input class="form-control" id="<?= $af_fid ?>-label" name="label" maxlength="150" value="<?= e((string) ($af_a['label'] ?? '')) ?>" placeholder="e.g. Mumbai plant"></div>

  <?php if ($afBillRow): ?>
    <div class="ff ff-wide"><label>GSTIN <span class="muted">(stays — it is what this address is)</span></label>
      <input class="form-control" value="<?= e(clean_gstin($af_a['gstin'] ?? '')) ?> · <?= e((string) ($af_a['state'] ?? '')) ?>" readonly></div>
  <?php elseif ($afCanBill && !$afEdit): ?>
    <div class="ff ff-wide" data-af-bill<?= $afLockBill ? '' : ' hidden' ?>><label for="<?= $af_fid ?>-gstin">GSTIN</label>
      <input class="form-control" id="<?= $af_fid ?>-gstin" name="gstin" maxlength="20"<?= $afLockBill ? ' required' : '' ?> data-gstin-check autocomplete="off"
             data-gstin-who="<?= (int) $af_p['id'] ?>" data-gstin-pan="<?= e($afPan) ?>"
             placeholder="e.g. <?= e($af_p['gstin']) ?>" title="Copy it from that state's GST certificate (state code + <?= e($afPan ?: 'the PAN') ?> + 3 characters) — the last character is a check, so a made-up number is refused" style="text-transform:uppercase">
      <span class="ff-help gstin-state" aria-live="polite"></span>
      <span class="ff-help gstin-hint" aria-live="polite"></span>
      <span class="ff-help gstin-who" aria-live="polite" style="color:var(--danger,#b42318)"></span>
      <small class="muted"><b>Office in another state</b> — type that state's own GSTIN. <b>Another office in the same state</b> — type the same GSTIN (<?= e($af_p['gstin']) ?>) and that office's address. The GSTIN must carry the PAN <?= e($afPan ?: '—') ?>; its State is read from it.</small></div>
  <?php endif; ?>

  <?= addr_fields_html($af_a ?: [], $af_fid, ['state_from_gstin' => $afLockBill]) ?>

  <button class="btn small" type="submit"><?= $afEdit ? 'Save address' : ($afLockBill ? 'Add billing address' : 'Add address') ?></button>
</form>
