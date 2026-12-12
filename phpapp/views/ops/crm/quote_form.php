<?php
// Stage 4 of the Sales redesign (owner, 21 Nov 2026) — the quote form (approved design s4-quoteedit) in the Sales
// workspace look: the Sales bar on a laptop, the bottom bar on a phone, the record-page
// cards. Every field, button, link and rule below is the one it had (the old page is kept
// in tests/fixtures/pre_stage4/); only the frame around it changed.
require_once __DIR__ . '/../_sxw_ui.php';
$__sxq4 = !(function_exists('is_embed') && is_embed());   // never inside the in-page popup
?>
<?php if ($__sxq4): ?><div class="rec sxw has-bn sxq sxq4"><?php sxw_nav('/quotes'); ?><?php endif; ?>
<?php
  $isEdit = (bool)$q;
  $preLead = $preLead ?? null;
  $preClient = $preClient ?? null;   // Field #2 — pre-selected client (e.g. from the PO tab)
  // A save that was refused draws the form again from what was posted, so
  // nothing typed is lost (Sales audit SA-26). It wins over the stored record.
  $posted = $posted ?? null;
  $inqId  = $posted['inquiry_id'] ?? ($q['inquiry_id'] ?? ($preInq['id'] ?? ''));
  $g = function($k, $d = '') use ($q, $preInq, $preLead, $preClient, $posted) {
    if ($posted && array_key_exists($k, $posted)) return $posted[$k];
    if ($q && isset($q[$k])) return $q[$k];
    if ($preInq && isset($preInq[$k])) return $preInq[$k];
    if ($preLead && isset($preLead[$k]) && $preLead[$k] !== '') return $preLead[$k];
    if ($preClient && isset($preClient[$k]) && $preClient[$k] !== '') return $preClient[$k];
    return $d;
  };
  $rows    = $lines ?: [[]];
  $locRows = $locations ?: [[]];
  $curTypes = array_filter(explode(',', (string)$g('inspection_types')));
  $curOffs  = array_filter(explode(',', (string)$g('exec_office_ids')));
  $terms    = $posted && array_key_exists('terms_conditions', $posted) ? (string)$posted['terms_conditions']
            : ($isEdit ? (string)($q['terms_conditions'] ?? '') : '');
  //  The company's standard terms are offered on a NEW quotation only. On an edit the box shows
  //  exactly what is saved (and printed) — filling the default in there made an unchanged Save
  //  look like a change of terms and cancelled an approval (owner, 26 Nov 2026, DEF-02).
  if (trim($terms) === '' && !$posted && !$isEdit) $terms = $defaultTerms;
?>
<div class="master-head">
  <div><h1><?= $isEdit ? 'Edit — ' . e(quote_label($q)) : ucfirst(T_NEW('quote')) ?></h1>
    <p class="sub" style="margin:2px 0 0"><?= $preInq ? 'From ' . e(Tl('inquiry')) . ' ' . e($preInq['inquiry_no']) . '. ' : '' ?><?= $preLead ? 'From lead ' . e($preLead['ref']) . ' — company, contact and requirement carried across. ' : '' ?>Fill the header, add the sites, then the line items. The <?= e(Tl('quote')) ?> number is generated on save.</p></div>
  <a class="btn secondary" href="<?= e(nav_back($cur)) ?>">← <?= e(nav_back_label($cur)) ?></a>
</div>

<form method="post" action="/<?= $isEdit ? 'quote-edit?id=' . (int)$q['id'] : 'quote-new' ?>" class="panel" id="qform">
  <?php if ($inqId !== ''): ?><input type="hidden" name="inquiry_id" value="<?= (int)$inqId ?>"><?php endif; ?>
  <?php if ($preLead): ?><input type="hidden" name="lead_id" value="<?= (int)$preLead['id'] ?>"><?php endif; ?>
  <?php if (!$isEdit): ?><input type="hidden" name="form_once" value="<?= e((string)($posted['form_once'] ?? bin2hex(random_bytes(12)))) ?>"><?php endif; ?>
  <?php if (!$isEdit && !empty($dupOf)): ?>
    <div class="msg" style="margin-bottom:12px;display:flex;gap:12px;flex-wrap:wrap;align-items:center">
      <a class="btn small" href="/quote?id=<?= (int)$dupOf['id'] ?>">Open <?= e($dupOf['quote_no']) ?></a>
      <label style="display:flex;gap:6px;align-items:center"><input type="checkbox" name="dup_ok" value="1"> Save it as a separate <?= e(Tl('quote')) ?></label>
    </div>
  <?php endif; ?>
  <?php if ($isEdit): ?><input type="hidden" name="row_version" value="<?= e((string)($posted['row_version'] ?? ($q['updated_at'] ?? ''))) ?>"><?php endif; ?>

<div data-tabs data-tabs-key="quoteform" class="form-tabs">
<section class="fs-pane" data-tab="<?= e(T('client')) ?> &amp; header">
  <h3 class="tab-sub" style="margin-top:0"><?= e(T('client')) ?> &amp; header</h3>
  <div class="form-grid">
    <div class="ff"><label><?= e(T('client')) ?> <?php if (!function_exists('partner_can_add') || partner_can_add()): ?><a href="#" class="addlink" data-qa="client" data-target="#client_id">+ Add new</a><?php endif; ?></label>
      <select class="form-control searchable" name="client_id" id="client_id"><option value="">— not on file, type the name —</option>
        <?php foreach ($clients as $cl): ?><option value="<?= (int)$cl['id'] ?>" <?= (string)$g('client_id')===(string)$cl['id']?'selected':'' ?>><?= e($cl['display_name'] ?: $cl['legal_name']) ?></option><?php endforeach; ?>
      </select></div>
    <div class="ff"><label>…or <?= e(Tl('client')) ?> name <span class="muted" id="cn_hint"></span></label>
      <input class="form-control" name="client_name" id="client_name" value="<?= e($g('client_name')) ?>"></div>
    <?php // Billed at which of the customer's GST registrations — shown only for a customer
          // with more than one billing location (owner, 21 Nov 2026: D1). CGST + SGST or
          // IGST, and the invoices raised from this quotation, follow it.
      $locMap = function_exists('custid_location_map') ? custid_location_map() : []; ?>
    <?php if ($locMap): ?>
    <div class="ff" id="bill_loc_ff" hidden><label for="billing_address_id">Billing location</label>
      <select class="form-control" name="billing_address_id" id="billing_address_id" data-cur="<?= (int) ($posted['billing_address_id'] ?? ($q['billing_address_id'] ?? 0)) ?>"></select></div>
    <script>(function(){ var map = <?= json_encode($locMap, JSON_UNESCAPED_UNICODE) ?>, c = document.getElementById('client_id'), s = document.getElementById('billing_address_id'), ff = document.getElementById('bill_loc_ff');
      if (!c || !s || !ff) return; var cur = s.getAttribute('data-cur');
      function sync(){ var l = map[c.value] || []; s.innerHTML = ''; l.forEach(function(o){ var op = document.createElement('option'); op.value = o[0]; op.textContent = o[1]; if (String(o[0]) === cur) op.selected = true; s.appendChild(op); });
        ff.hidden = l.length < 2; s.disabled = l.length < 2; }
      c.addEventListener('change', sync); sync(); })();</script>
    <?php endif; ?>
    <div class="ff"><label><?= e(T('sbu')) ?> (primary)</label>
      <select class="form-control searchable" name="sbu"><option value="">—</option>
        <?php foreach ($sbuOpts as $k=>$v): ?><option value="<?= e($k) ?>" <?= $g('sbu')===$k?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>

    <div class="ff" id="contact_pick_ff" style="display:none"><label>Which contact? <span class="muted">— this client has several</span></label>
      <select class="form-control" id="contact_pick"><option value="">— choose a contact —</option></select></div>
    <div class="ff"><label>Contact person</label><input class="form-control" name="contact_name" id="contact_name" value="<?= e($g('contact_name')) ?>"></div>
    <div class="ff"><label>Contact e-mail</label><input class="form-control" type="email" name="contact_email" id="contact_email" value="<?= e($g('contact_email')) ?>"></div>
    <div class="ff"><label>Contact mobile</label><input class="form-control" name="contact_mobile" id="contact_mobile" value="<?= e($g('contact_mobile')) ?>"></div>

    <div class="ff ff-wide"><label>Subject / scope title</label><input class="form-control" name="subject" maxlength="255" value="<?= e($g('subject')) ?>" placeholder="e.g. Third-party inspection services — pipeline project"></div>

    <?php // What we have already quoted this customer and its group. Filled by
          // JS from /quote-client when a customer is known, so it also updates
          // the moment you pick a different customer above. Empty and invisible
          // until then. ?>
    <div class="ff ff-wide" id="qhist" style="display:none"></div>

    <div class="ff ff-wide"><label>Types of inspection requested <span class="muted">— same list the <?= e(Tl('call')) ?> uses<span id="it_narrow"></span></span></label>
      <div class="chip-row pickbox" id="itypes">
        <?php foreach ($svcOpts as $k=>$v): ?>
          <label class="ff-check" data-code="<?= e($k) ?>"><input type="checkbox" name="inspection_types[]" value="<?= e($k) ?>" <?= in_array($k,$curTypes,true)?'checked':'' ?>> <?= e($v) ?></label>
        <?php endforeach; ?>
      </div></div>

    <div class="ff"><label>Product category <span class="muted">— spelling is unified automatically</span></label>
      <input class="form-control" name="product_category" list="prodcats" value="<?= e(product_cat_label($g('product_category'))) ?>" placeholder="e.g. Transformers">
      <datalist id="prodcats"><?php foreach ($prodCats as $pc): ?><option value="<?= e($pc) ?>"><?php endforeach; ?></datalist></div>
    <div class="ff"><label>Where did this <?= e(Tl('quote')) ?> come from?</label>
      <select class="form-control" name="origin" id="origin">
        <?php foreach ($origins as $k=>$v): ?><option value="<?= e($k) ?>" <?= $g('origin','OWN')===$k?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?>
      </select></div>
    <div class="ff origin-extra"><label>Portal / reference <span class="muted">— for a <?= e(Tl('quote')) ?> submitted outside our format</span></label>
      <input class="form-control" name="origin_portal" value="<?= e($g('origin_portal')) ?>" placeholder="e.g. GeM, client SRM portal">
      <input class="form-control" name="origin_ref" value="<?= e($g('origin_ref')) ?>" placeholder="their reference / bid no." style="margin-top:6px"></div>
  </div>

</section>
<section class="fs-pane" data-tab="Offices">
  <h3 class="tab-sub" style="margin-top:0">Executing <?= e(TP('office')) ?> <span class="muted">— who will actually do the work</span></h3>
  <div class="form-grid">
    <div class="ff"><label>Primary / owning <?= e(T('office')) ?></label>
      <?php //  DC-08 (owner, 12 Dec 2026): the owning office is one of the person's own (any, with
            //  all-office access); a new quotation starts on their home office. "Also executed by"
            //  below still offers every office.
            $ownOff = $ownOffices ?? $offices; $curOff = (string)$g('office_id', $q ? '' : (string)(crm_quote_default_office() ?: '')); ?>
      <select class="form-control searchable" name="office_id"><option value="">—</option>
        <?php foreach ($ownOff as $o): ?><option value="<?= (int)$o['id'] ?>" <?= $curOff===(string)$o['id']?'selected':'' ?>><?= e($o['name']) ?></option><?php endforeach; ?></select>
      <small class="muted">Owns the <?= e(Tl('quote')) ?> and the follow-up — your own <?= e(Tl('office')) ?>.</small></div>
    <div class="ff ff-wide"><label>Also executed by <span class="muted">— tick every other <?= e(T('office')) ?> that will work on it</span></label>
      <div class="chip-row pickbox">
        <?php foreach ($offices as $o): ?>
          <label class="ff-check"><input type="checkbox" name="exec_office_ids[]" value="<?= (int)$o['id'] ?>" <?= in_array((string)$o['id'],$curOffs,true)?'checked':'' ?>> <?= e($o['name']) ?></label>
        <?php endforeach; ?>
      </div>
      <small class="muted">Each line item can then be assigned to one of these, so revenue and inter-<?= e(T('office')) ?> credit split correctly.</small></div>
  </div>

  <?php // Owner, 1 Dec 2026 (Q-01): WHERE the inspection is decides the sites. At vendor works →
        // pick one or more vendors here and the Sites tab gets a row per vendor with its address.
        // At the client's own premises → no vendor; the Sites tab takes the client's address.
        // The first vendor stays the quotation's vendor (carried to the inspection call); every
        // vendor is kept on its own site row (quote_locations.vendor_id) — nothing new is stored.
        $qVend = (int)($g('vendor_id') ?: 0); $qVendIds = $qVend ? [$qVend] : []; $qLocHas = false;
        foreach ($locRows as $L) { if ((int)($L['vendor_id'] ?? 0) && !in_array((int)$L['vendor_id'], $qVendIds, true)) $qVendIds[] = (int)$L['vendor_id'];
                                   if (trim((string)($L['label'] ?? '') . ($L['line1'] ?? '') . ($L['city'] ?? '')) !== '') $qLocHas = true; }
        $qWhere = (!$qVendIds && $qLocHas) ? 'CLIENT' : 'VENDOR';
        $qVName = []; foreach (($vendors ?? []) as $vd) $qVName[(int)$vd['id']] = $vd['display_name'] ?: $vd['legal_name']; ?>
  <h3 class="tab-sub">Where is the inspection?</h3>
  <div class="form-grid">
    <div class="ff ff-wide"><div class="chip-row pickbox" role="radiogroup" aria-label="Where is the inspection?">
      <label class="ff-check"><input type="radio" name="insp_where" value="VENDOR" <?= $qWhere === 'VENDOR' ? 'checked' : '' ?>> At <?= e(Tl('vendor')) ?> / <?= e(Tl('manufacturer')) ?> works</label>
      <label class="ff-check"><input type="radio" name="insp_where" value="CLIENT" <?= $qWhere === 'CLIENT' ? 'checked' : '' ?>> At the <?= e(Tl('client')) ?>'s own premises — no <?= e(Tl('vendor')) ?></label>
    </div></div>
    <div class="ff ff-wide" id="qv_wrap"<?= $qWhere === 'CLIENT' ? ' hidden' : '' ?>><label><?= e(TP('vendor')) ?> <span class="muted">— pick one or more; each gets its own site row with its address</span> <a href="#" class="addlink" data-qa="vendor" data-target="#qv_pick">+ Add new</a></label>
      <input type="hidden" name="vendor_id" id="qv_main" value="<?= $qVend ?: '' ?>">
      <div id="qv_chips" class="chip-row" style="margin-bottom:6px">
        <?php foreach ($qVendIds as $vid): ?><span class="pill p-info qv-chip" data-id="<?= $vid ?>" style="font-size:12.5px"><?= e($qVName[$vid] ?? ('#' . $vid)) ?> <button type="button" class="qv-x" aria-label="Remove" style="border:0;background:none;cursor:pointer;font-weight:700">✕</button></span><?php endforeach; ?>
      </div>
      <select class="form-control searchable" id="qv_pick"><option value="">— add a <?= e(Tl('vendor')) ?> —</option>
        <?php foreach (($vendors ?? []) as $vd): ?><option value="<?= (int)$vd['id'] ?>"><?= e($vd['display_name'] ?: $vd['legal_name']) ?></option><?php endforeach; ?>
      </select>
      <small class="muted">The first one is the main <?= e(Tl('vendor')) ?> carried to the <?= e(Tl('call')) ?>.</small></div>
  </div>

</section>
<section class="fs-pane" data-tab="Sites">
  <h3 class="tab-sub" style="margin-top:0">Sites <span class="muted">— add every location the work covers</span></h3>
  <div class="tbl-scroll" style="overflow-x:auto">
  <table class="dt" id="locs">
    <thead><tr>
      <th style="min-width:130px">Name / label</th><th style="min-width:130px">Type</th>
      <th style="min-width:150px">Vendor (site) <span class="muted">— optional</span></th>
      <th style="min-width:200px">Address line 1</th><th style="min-width:160px">Line 2</th>
      <th style="min-width:130px">City</th><th style="min-width:130px">State</th><th style="min-width:90px">PIN</th>
      <th style="min-width:140px">Site contact</th><th style="min-width:130px">Mobile</th>
      <th style="min-width:140px">Nearest <?= e(T('office')) ?></th><th></th>
    </tr></thead>
    <tbody>
    <?php foreach ($locRows as $L): ?>
    <tr class="locrow">
      <td><input type="hidden" name="loc_id[]" value="<?= (int)($L['id'] ?? 0) ?>">
          <input class="form-control" name="loc_label[]" value="<?= e($L['label'] ?? '') ?>" placeholder="e.g. Vapi works"></td>
      <td><select class="form-control" name="loc_type[]">
            <?php foreach ($locTypes as $k=>$v): ?><option value="<?= e($k) ?>" <?= (($L['location_type'] ?? 'SITE')===$k)?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?>
          </select></td>
      <td><select class="form-control loc-vendor" name="loc_vendor[]">
            <option value="">— not a vendor site / decide later —</option>
            <?php foreach (($vendors ?? []) as $vd): ?><option value="<?= (int)$vd['id'] ?>" <?= ((string)($L['vendor_id'] ?? '')===(string)$vd['id'])?'selected':'' ?>><?= e($vd['display_name'] ?: $vd['legal_name']) ?></option><?php endforeach; ?>
          </select></td>
      <td><input class="form-control" name="loc_line1[]" value="<?= e($L['line1'] ?? '') ?>" placeholder="Plot / building / street"></td>
      <td><input class="form-control" name="loc_line2[]" value="<?= e($L['line2'] ?? '') ?>" placeholder="Area / landmark"></td>
      <td><input class="form-control" name="loc_city[]" value="<?= e($L['city'] ?? '') ?>"></td>
      <td><input class="form-control" name="loc_state[]" value="<?= e($L['state'] ?? '') ?>"></td>
      <td><input class="form-control" name="loc_pin[]" value="<?= e($L['pincode'] ?? '') ?>"></td>
      <td><input class="form-control" name="loc_contact[]" value="<?= e($L['contact_name'] ?? '') ?>"></td>
      <td><input class="form-control" name="loc_mobile[]" value="<?= e($L['contact_mobile'] ?? '') ?>"></td>
      <td><select class="form-control" name="loc_office[]"><option value="">—</option>
            <?php foreach ($offices as $o): ?><option value="<?= (int)$o['id'] ?>" <?= ((string)($L['office_id'] ?? '')===(string)$o['id'])?'selected':'' ?>><?= e($o['name']) ?></option><?php endforeach; ?>
          </select>
          <input type="hidden" name="loc_country[]" value="<?= e($L['country'] ?? 'India') ?>"></td>
      <td><button type="button" class="btn small danger locrm" title="Remove this site">✕</button></td>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <div style="margin:8px 0"><button type="button" class="btn small secondary" id="addloc">+ Add site</button>
    <span class="muted" style="margin-left:8px">Each line item below picks the site it belongs to.</span></div>

</section>
<section class="fs-pane" data-tab="Commercials">
  <h3 class="tab-sub" style="margin-top:0">Commercials</h3>
  <div class="form-grid">
    <div class="ff"><label>Validity (days)</label><input class="form-control" type="number" name="validity_days" value="<?= e($g('validity_days','30')) ?>"></div>
    <div class="ff"><label>Currency</label><input class="form-control" name="currency" value="<?= e($g('currency','INR')) ?>"></div>
    <div class="ff"><label>GST %</label><input class="form-control" type="number" step="0.01" min="0" max="100" id="gst_pct" name="gst_pct" value="<?= e($g('gst_pct','18')) ?>"></div>

    <?php // A plain select on purpose. As a .searchable select the enhancer
          // replaced it with a text box and hid the real control, so the terms
          // fetched from the client master were set on the hidden select but the
          // visible box still read "— select —". The list is short and closed. ?>
    <div class="ff"><label>Payment terms</label>
      <select class="form-control" name="payment_terms">
        <option value="">— select —</option>
        <?php $pt = (string)$g('payment_terms'); $known = false;
              foreach ($payTerms as $k=>$v) { if ($pt === $v || $pt === $k) $known = true; } ?>
        <?php foreach ($payTerms as $k=>$v): ?>
          <option value="<?= e($v) ?>" <?= ($pt === $v || $pt === $k)?'selected':'' ?>><?= e($v) ?></option>
        <?php endforeach; ?>
        <?php if ($pt !== '' && !$known): ?><option value="<?= e($pt) ?>" selected><?= e($pt) ?> (existing)</option><?php endif; ?>
      </select>
      <small class="muted">Edit the list under Masters → Sales → Payment term.</small></div>
    <?php // Owner, 4 Dec 2026 — special-day rates for this client, one folded line (1 = the normal rate). ?>
    <?php if (function_exists('sp_render_line')): ?>
    <div class="ff ff-wide"><?= sp_render_line((array)($q ?? []), sp_defaults(), 'company starting values') ?></div>
    <?php endif; ?>
    <div class="ff"><label>Advance %</label><input class="form-control" type="number" step="0.01" name="advance_pct" value="<?= e($g('advance_pct','0')) ?>"></div>
    <div class="ff" style="align-self:end">
      <label class="chk"><input type="checkbox" name="advance_required" value="1" <?= $g('advance_required')?'checked':'' ?>> Advance required <span class="muted">before scheduling</span></label>
      <label class="chk" style="margin-top:6px"><input type="checkbox" name="report_vs_payment" value="1" <?= $g('report_vs_payment')?'checked':'' ?>> Report only against payment</label>
    </div>
    <?php
      // Default to whoever is writing the quote, if they have a signature on
      // file. Leaving it blank fell through to the company signature, which is
      // right as a fallback but wrong as a default for a named salesperson.
      $meId  = (int)(current_user()['id'] ?? 0);
      $mineOnFile = false;
      foreach ($signatories as $s) if ((int)$s['id'] === $meId) $mineOnFile = true;
      $sigSel = (string)$g('signatory_user_id');
      if ($sigSel === '' && !$isEdit && $mineOnFile) $sigSel = (string)$meId;
    ?>
    <div class="ff"><label>Signed by <span class="muted">— the stored signature goes on the PDF</span></label>
      <select class="form-control searchable" name="signatory_user_id">
        <option value="">— use the company signature —</option>
        <?php foreach ($signatories as $s): $nm = trim(($s['first_name'] ?? '') . ' ' . ($s['last_name'] ?? '')) ?: $s['username']; ?>
          <option value="<?= (int)$s['id'] ?>" <?= $sigSel===(string)$s['id']?'selected':'' ?>><?= e($nm) ?><?= (int)$s['id']===$meId ? ' (you)' : '' ?></option>
        <?php endforeach; ?>
      </select>
      <small class="muted">
        <?php if (!$signatories): ?>
          Nobody has a signature on file yet — the PDF falls back to the company signature.
        <?php elseif (!$mineOnFile): ?>
          Yours is not on file yet.
        <?php endif; ?>
        <?php // Opens on top of this quotation, so nothing typed is lost; on save the
              // popup closes and "Signed by" picks the new signature (owner, test book
              // MOD-SAL: "it saves but does not return to the quote"). ?>
        <a href="/my-signature" data-embed="/my-signature" data-embed-title="Your signature" data-embed-keep id="q-mysig">Upload or draw your signature →</a>
        <?php if (can('crm.template.manage') || is_master()): ?>
          · <a href="/crm-templates#signature">company signature</a>
        <?php endif; ?>
      </small></div>
  </div>
  <script>
  document.addEventListener('embed:done', function (ev) {
    var u = (ev.detail && ev.detail.url) || '';
    if (u.indexOf('/my-signature') !== 0) return;
    var sel = document.querySelector('select[name="signatory_user_id"]'); if (!sel) return;
    var me = <?= json_encode((string) $meId) ?>, name = <?= json_encode(trim((current_user()['first_name'] ?? '') . ' ' . (current_user()['last_name'] ?? '')) ?: (string) (current_user()['username'] ?? 'You')) ?>;
    var opt = sel.querySelector('option[value="' + me + '"]');
    if (!opt) { opt = document.createElement('option'); opt.value = me; opt.textContent = name + ' (you)'; sel.appendChild(opt); }
    sel.value = me;
    try { sel.dispatchEvent(new Event('change', { bubbles: true })); } catch (_) {}
    var a = document.getElementById('q-mysig');
    if (a) { var n = document.createElement('span'); n.textContent = ' ✓ Your signature is saved and selected.'; n.style.color = '#047857'; a.parentNode.insertBefore(n, a.nextSibling); }
  });
  </script>

</section>
<section class="fs-pane" data-tab="Line items">
  <h3 class="tab-sub" style="margin-top:0">Line items</h3>
  <div class="tbl-scroll" style="overflow-x:auto">
  <table class="dt qlines" id="lines">
    <thead><tr>
      <th style="min-width:130px"><?= e(T('sbu')) ?></th><th style="min-width:150px">Activity</th>
      <th style="min-width:190px">Service <span class="muted" style="font-weight:400">— from the types above</span></th>
      <th style="min-width:220px">Description</th><th style="min-width:170px">Site</th>
      <th style="min-width:130px">Order</th>
      <th class="num" style="min-width:80px">Qty</th><th style="min-width:130px">Unit</th>
      <th class="num" style="min-width:110px">Rate <?= e(cur_sym()) ?></th>
      <th class="num" style="min-width:110px">Amount <?= e(cur_sym()) ?></th><th></th>
    </tr></thead>
    <tbody>
    <?php foreach ($rows as $ln): ?>
    <tr class="lrow">
      <td><select class="form-control l_sbu" name="l_sbu[]"><option value="">—</option><?php foreach ($sbuOpts as $k=>$v): ?><option value="<?= e($k) ?>" <?= ($ln['sbu'] ?? '')===$k?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?></select></td>
      <td><select class="form-control l_act" name="l_activity[]" data-cur="<?= (int)($ln['activity_id'] ?? 0) ?>"><option value="">— pick an <?= e(T('sbu')) ?> first —</option></select></td>
      <?php // A plain select on purpose. It was a .searchable select, which the
            // enhancer replaces with a text box — so it looked like a free-text
            // field, accepted typing, then silently reverted. The list is short
            // and closed; a real dropdown is the honest control. Its options are
            // rebuilt by JS from the "Types of inspection requested" ticked above,
            // so a line can never quote something outside the agreed scope. ?>
      <td><select class="form-control l_service" name="l_service[]" data-cur="<?= e($ln['service_type'] ?? '') ?>"></select></td>
      <td><input class="form-control" name="l_desc[]" value="<?= e($ln['description'] ?? '') ?>">
          <?php // Office is set once for the whole quote (Executing offices tab), not
                // per line — kept as a hidden value so existing quotes are preserved. ?>
          <input type="hidden" name="l_office[]" value="<?= e((string)($ln['office_id'] ?? '')) ?>">
          <?php // DEF-02 (21 Nov 2026): the line's sub-types and deliverables have no box on
                // this form any more, but crm_save_lines() rewrites every line from what is
                // posted — so without these two they were wiped on every save. Carried as
                // they are; a new line starts with both empty (the + Add line copy clears inputs). ?>
          <input type="hidden" name="l_subtypes[]" value="<?= e((string)($ln['subtypes'] ?? '')) ?>">
          <input type="hidden" name="l_deliv[]" value="<?= e((string)($ln['deliverables'] ?? '')) ?>"></td>
      <td><select class="form-control l_loc" name="l_location[]" data-cur="<?= e((string)($ln['location_id'] ?? '')) ?>"><option value="">— add a site above —</option></select></td>
      <td><select class="form-control" name="l_order[]"><?php foreach ($orderOpts as $k=>$v): ?><option value="<?= e($k) ?>" <?= (($ln['order_type'] ?? 'LINE')===$k)?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?></select></td>
      <td><input class="form-control num l_qty" type="number" step="0.01" min="0" name="l_qty[]" value="<?= e($ln['qty'] ?? '') ?>"></td>
      <td><select class="form-control" name="l_unit[]"><?php foreach ($unitOpts as $k=>$v): ?><option value="<?= e($k) ?>" <?= (($ln['unit'] ?? (function_exists('default_charge_unit') ? default_charge_unit() : 'MANDAY'))===$k)?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?></select></td>
      <td><input class="form-control num l_rate" type="number" step="0.01" name="l_rate[]" value="<?= e($ln['rate'] ?? '') ?>"></td>
      <td class="num l_amt"><?= isset($ln['amount']) ? nf((float)$ln['amount'], 2) : '0' ?></td>
      <td><button type="button" class="btn small danger lrm" title="Remove this line">✕</button></td>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <div style="margin:8px 0"><button type="button" class="btn small secondary" id="addrow">+ Add line</button></div>

  <div class="panel" style="max-width:340px;margin-left:auto;background:var(--soft)">
    <div style="display:flex;justify-content:space-between;padding:3px 0"><span class="muted">Subtotal</span><b><?= e(cur_sym()) ?><span id="t_sub">0</span></b></div>
    <div style="display:flex;justify-content:space-between;padding:3px 0"><span class="muted">GST (<span id="t_gp">18</span>%)</span><b><?= e(cur_sym()) ?><span id="t_gst">0</span></b></div>
    <div style="display:flex;justify-content:space-between;padding:6px 0;border-top:1px solid var(--line);font-size:16px"><span>Total</span><b><?= e(cur_sym()) ?><span id="t_tot">0</span></b></div>
  </div>

</section>
<?php //  THE COSTING, ON THIS SCREEN (owner, SAL-186, 14 Nov 2026: "if revision is raised at any stage, it
      //  must open the quote … with all the tabs … if there is any change in costing due to revision same
      //  shall be opened from the same screen no back and forth"). Drawn when the quotation has a costing. ?>
<?php if ($isEdit && function_exists('crm_quote_costing') && crm_quote_costing($q) && function_exists('pc_can') && pc_can()): ?>
<section class="fs-pane" data-tab="Costing" id="qe-costing">
  <h3 class="tab-sub" style="margin-top:0">Costing <span class="muted" style="font-weight:400;font-size:13px">— the project costing behind these prices</span></h3>
  <?php require __DIR__ . '/_quote_costing_tab.php'; ?>
</section>
<?php endif; ?>
<section class="fs-pane" data-tab="Terms">
  <h3 class="tab-sub" style="margin-top:0">Terms &amp; conditions <span class="muted">— the company default, edit for this <?= e(Tl('quote')) ?> if needed</span></h3>
  <textarea class="form-control" name="terms_conditions" rows="10" style="font-family:inherit"><?= e($terms) ?></textarea>
  <small class="muted">Change the default for every future <?= e(Tl('quote')) ?> under Settings.</small>
</section>
</div><!-- /.form-tabs -->

<?php // D-11 A — a quotation priced from a costing says why, when its prices move away from it.
  $fromCosting = ($isEdit && function_exists('crm_quote_costing')) ? crm_quote_costing($q) : null;
  if ($fromCosting): ?>
  <div class="panel" style="margin-top:16px">
    <label for="costing_note"><b>Why the prices differ from the costing</b> <span class="muted">— needed only if you change a price, quantity or unit away from costing <?= e($fromCosting['code']) ?>; kept in this <?= e(Tl('quote')) ?>'s history</span></label>
    <textarea class="form-control" id="costing_note" name="costing_note" rows="2" placeholder="For example: the customer asked for one fewer engineer; rate agreed with the branch manager"><?= e((string)($posted['costing_note'] ?? '')) ?></textarea>
  </div>
<?php endif; ?>
  <div class="fs-actions" style="margin-top:16px">
    <button class="btn" type="submit"><?= $isEdit ? 'Save ' . Tl('quote') : 'Create ' . Tl('quote') ?></button>
    <a class="btn secondary" href="<?= $isEdit ? '/quote?id=' . (int)$q['id'] : '/quotes' ?>">Cancel</a>
  </div>
</form>

<script>
(function(){
  // ---- data handed over from PHP ------------------------------------------
  var ACT_BY_SBU  = <?= json_encode($actBySbu) ?>;
  var CLIENT_TYPES= <?= json_encode($clientTypes) ?>;

  var tbody = document.querySelector('#lines tbody');
  var lbody = document.querySelector('#locs tbody');
  function nfmt(n){ n = Math.round((n || 0) * 100) / 100; return n.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }  // a quotation shows money to the paisa (DEF-SAL-018)

  // ---- §i / §ii: picking a client locks the free-text name and fills contacts
  var sel = document.getElementById('client_id'), nameBox = document.getElementById('client_name');
  var excludeQuote = <?= $isEdit ? (int)$q['id'] : 0 ?>;
  function syncClient(fill){
    var on = sel.value !== '';
    nameBox.disabled = on;
    nameBox.style.background = on ? 'var(--soft)' : '';
    document.getElementById('cn_hint').textContent = on ? '— using the selected ' + <?= json_encode(Tl('client')) ?> : '';
    if (on) nameBox.value = sel.options[sel.selectedIndex].text;
    narrowTypes();
    if (!on) { renderHistory([]); return; }
    // Fetch whenever a customer is known — on load too, not only on change — so
    // the group's quotation history is there before you price anything. Only
    // auto-fill the contact fields when the user actually picked (fill), never
    // on load, where it would clobber an edited quote.
    fetch('/quote-client?id=' + encodeURIComponent(sel.value) + '&exclude=' + excludeQuote)
      .then(function(r){ return r.json(); })
      .then(function(d){
        // A client can have several contacts. Offer a picker whenever there is
        // more than one, so the right person can be chosen — and say plainly that
        // there are several. Populated on load and on change alike.
        (function(){
          var ff = document.getElementById('contact_pick_ff'), pk = document.getElementById('contact_pick');
          var list = (d.contacts || []);
          if (!ff || !pk) return;
          if (list.length > 1) {
            pk.innerHTML = '<option value="">— choose a contact —</option>';
            list.forEach(function(c, i){
              var mob = (c.mobile || c.phone || '');
              var lbl = (c.name || 'Contact ' + (i+1)) + (c.designation ? ' · ' + c.designation : '') + (mob ? ' · ' + mob : '') + (c.is_primary ? ' (primary)' : '');
              var o = document.createElement('option');
              o.value = String(i); o.textContent = lbl; pk.appendChild(o);
            });
            pk.onchange = function(){
              var c = list[parseInt(pk.value, 10)]; if (!c) return;
              document.getElementById('contact_name').value  = c.name || '';
              document.getElementById('contact_email').value = c.email || '';
              document.getElementById('contact_mobile').value = (c.mobile || c.phone || '');
            };
            ff.style.display = '';
          } else { ff.style.display = 'none'; }
        })();
        if (fill) {
          [['contact_name','name'],['contact_email','email'],['contact_mobile','mobile']].forEach(function(p){
            var el = document.getElementById(p[0]);
            if (el && !el.value && d.contact && d.contact[p[1]]) el.value = d.contact[p[1]];
          });
          // Commercials agreed with this customer flow through from the master —
          // payment terms first — filled only when the field is still empty, so a
          // one-off change on this quote is never overwritten.
          if (d.commercials) {
            var pt = document.querySelector('select[name="payment_terms"]');
            if (pt && !pt.value && d.commercials.payment_terms) {
              var want = d.commercials.payment_terms, has = false, i;
              for (i = 0; i < pt.options.length; i++) { if (pt.options[i].value === want) { has = true; break; } }
              if (!has) { var o = document.createElement('option'); o.value = want; o.textContent = want + ' (from client)'; pt.appendChild(o); }
              pt.value = want;
              pt.dispatchEvent(new Event('change', { bubbles: true }));
            }
          }
          if (d.addresses && d.addresses.length) offerAddresses(d.addresses);
        }
        // Item 5 — line items default to the client's base office. Applied on
        // load too (not only on an interactive pick), but only to lines whose
        // office is still unset, so a saved or hand-picked office is never lost.
        clientHomeOffice = d.home_office || '';
        applyLineOffices();
        showClientBlock(d.blocked || '');
        renderHistory(d.history || []);
      }).catch(function(){});
  }
  // The client's base office, used as the default executing office on each line.
  var clientHomeOffice = '';
  function officeHasOption(sel, val){
    var ok = false;
    Array.prototype.forEach.call(sel.options, function(o){ if (o.value === val) ok = true; });
    return ok;
  }
  function applyLineOffices(){
    if (!clientHomeOffice) return;
    tbody.querySelectorAll('.lrow select[name="l_office[]"]').forEach(function(s){
      if (s.value === '' && officeHasOption(s, clientHomeOffice)) s.value = clientHomeOffice;
    });
  }

  // DC-08 (owner, 12 Dec 2026): another office's client cannot be quoted — say so at once,
  // next to the client, instead of only when Save is pressed.
  function showClientBlock(msg){
    var el = document.getElementById('client_block');
    if (!el) {
      el = document.createElement('div'); el.id = 'client_block'; el.className = 'msg msg-error'; el.setAttribute('role', 'alert');
      el.style.margin = '8px 0 0';
      var host = sel.closest('.ff') || sel.parentNode; host.appendChild(el);
    }
    el.textContent = msg; el.style.display = msg ? '' : 'none';
  }
  // "What we have already quoted this group." A group company's own name is
  // shown against its rows so subsidiaries are obvious; the customer you are
  // quoting shows no name because every unlabelled row is theirs.
  function renderHistory(list){
    var box = document.getElementById('qhist');
    if (!box) return;
    if (!list || !list.length) { box.style.display = 'none'; box.innerHTML = ''; return; }
    function esc(s){ return String(s == null ? '' : s).replace(/[&<>"]/g, function(c){ return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]; }); }
    // G2 (owner, 12 Dec 2026): every earlier quotation can open its lines — Service · Unit ·
    // Qty · Rate · Amount — under its own row; the first few, then "+n more — open it".
    var rows = list.map(function(h, i){
      var ln = h.lines || [], n = ln.length + (h.more || 0);
      var tog = n ? '<button type="button" class="btn small secondary qh-tog" aria-expanded="false" aria-controls="qhl' + i + '" data-n="' + n + '">▸ ' + n + ' line' + (n === 1 ? '' : 's') + '</button>'
                  : '<span class="muted" style="font-size:12px">no lines</span>';
      var sub = '';
      if (ln.length) {
        sub = '<tr id="qhl' + i + '" class="qh-lines" hidden><td colspan="6" style="background:var(--soft);padding:6px 10px">'
          + '<div style="overflow-x:auto"><table class="dt" style="margin:0;font-size:12.5px"><thead><tr>'
          + '<th>Service</th><th>Unit</th><th class="num">Qty</th><th class="num">Rate</th><th class="num">Amount</th></tr></thead><tbody>'
          + ln.map(function(l){
              return '<tr><td>' + esc(l.svc || '—') + (l.desc ? '<div class="muted" style="font-size:11.5px">' + esc(l.desc) + '</div>' : '') + '</td>'
                + '<td>' + esc(l.unit || '—') + '</td><td class="num">' + esc(l.qty) + '</td>'
                + '<td class="num">' + esc(l.rate) + '</td><td class="num">' + esc(l.amount) + '</td></tr>';
            }).join('')
          + (h.more ? '<tr><td colspan="5" class="muted"><a href="/quote?id=' + h.id + '" target="_blank">+' + h.more + ' more — open the quotation</a></td></tr>' : '')
          + '</tbody></table></div></td></tr>';
      }
      return '<tr>'
        + '<td><a href="/quote?id=' + h.id + '" target="_blank" style="white-space:nowrap">' + esc(h.no) + '</a>'
        + (h.company ? ' <span class="pill p-mut" style="font-size:11px">' + esc(h.company) + '</span>' : '')
        + (h.office ? ' <span class="pill p-info" style="font-size:11px" title="Raised by another office — you can read it">' + esc(h.office) + ' · read only</span>' : '') + '</td>'
        + '<td>' + esc(h.subject || '—') + '</td>'
        + '<td class="num">' + esc(h.value) + '</td>'
        + '<td><span class="pill p-mut" style="font-size:11px">' + esc(h.status) + '</span></td>'
        + '<td style="white-space:nowrap">' + esc(h.when) + '</td>'
        + '<td style="white-space:nowrap">' + tog + '</td>'
        + '</tr>' + sub;
    }).join('');
    box.innerHTML =
      '<div class="panel" style="margin:0;border-left:3px solid var(--brand)">'
      + '<h3 style="margin-top:0;font-size:14px">Already quoted to this ' + <?= json_encode(Tl('client')) ?> + ' &amp; its group '
      + '<span class="muted" style="font-weight:400">(' + list.length + ')</span></h3>'
      + '<p class="muted" style="font-size:12.5px;margin:0 0 8px">So you price with the full picture. A name against a row means it is a group company, not this one. Tap ▸ lines to see each line\'s unit, qty and rate. Opens in a new tab.</p>'
      + '<div style="overflow-x:auto"><table class="dt"><thead><tr>'
      + '<th>Quotation</th><th>Subject</th><th class="num">Value</th><th>Status</th><th>Raised</th><th>Lines</th>'
      + '</tr></thead><tbody>' + rows + '</tbody></table></div></div>';
    box.style.display = '';
    box.querySelectorAll('.qh-tog').forEach(function(b){
      b.addEventListener('click', function(){
        var r = document.getElementById(b.getAttribute('aria-controls')); if (!r) return;
        var open = r.hidden; r.hidden = !open; b.setAttribute('aria-expanded', open ? 'true' : 'false');
        var n = b.getAttribute('data-n'); b.textContent = (open ? '▾ ' : '▸ ') + n + ' line' + (n === '1' ? '' : 's');
      });
    });
  }
  // §v — narrow the inspection-type picker to what this client actually buys
  function narrowTypes(){
    var allow = CLIENT_TYPES[sel.value] || null;
    var n = 0;
    document.querySelectorAll('#itypes .ff-check').forEach(function(l){
      var ok = !allow || allow.indexOf(l.dataset.code) >= 0 || l.querySelector('input').checked;
      l.style.display = ok ? '' : 'none';
      if (ok) n++;
    });
    document.getElementById('it_narrow').textContent =
      allow ? ' · narrowed to this ' + <?= json_encode(Tl('client')) ?> + '’s ' + n + ' type(s)' : '';
  }
  sel.addEventListener('change', function(){ syncClient(true); });
  // On a NEW quote (e.g. raised from an opportunity) a client is already chosen
  // but the contact fields may be blank — fill them from the client master on
  // load too, so nobody has to re-pick the same client to pull its contact. Fill
  // only touches EMPTY fields, so anything carried from the opportunity is kept.
  // On an EDIT we never auto-fill, to avoid clobbering the saved quote.
  syncClient(<?= $isEdit ? 'false' : 'true' ?>);

  // offer the client's addresses as ready-made sites
  function norm(s){ return String(s == null ? '' : s).trim().toLowerCase(); }
  // Does a site row already hold this address? Matched on line 1 + city (or the
  // label when there is no street line) so the same address is not added twice.
  function addressAlreadyASite(a){
    var found = null;
    lbody.querySelectorAll('.locrow').forEach(function(tr){
      var l1 = norm(tr.querySelector('[name="loc_line1[]"]').value);
      var ct = norm(tr.querySelector('[name="loc_city[]"]').value);
      var lb = norm(tr.querySelector('[name="loc_label[]"]').value);
      var aL1 = norm(a.line1), aCt = norm(a.city), aLb = norm(a.label || a.address_type);
      var match = (aL1 && aL1 === l1 && aCt === ct) || (!aL1 && aLb && aLb === lb);
      if (match) found = tr;
    });
    return found;
  }
  function markChipAdded(b, on){
    if (on) { b.dataset.added = '1'; b.style.opacity = '0.5'; b.style.pointerEvents = 'none';
              b.textContent = b.textContent.replace(/^\+ /, '✓ '); }
    else    { delete b.dataset.added; b.style.opacity = ''; b.style.pointerEvents = '';
              b.textContent = b.textContent.replace(/^✓ /, '+ '); }
  }
  function offerAddresses(list){
    window.__qClientAddrs = list;   // for "At the client's own premises" (owner, 1 Dec 2026)
    if (document.getElementById('addrhint')) return;
    var d = document.createElement('div');
    d.id = 'addrhint'; d.className = 'panel'; d.style.margin = '8px 0';
    d.innerHTML = '<b>' + list.length + ' address(es) on file for this ' + <?= json_encode(Tl('client')) ?> + '.</b> '
                + '<span class="muted" style="font-size:12px">Click one to add it as a site — each is added once.</span><br>';
    list.forEach(function(a, i){
      var b = document.createElement('button');
      b.type='button'; b.className='btn small secondary'; b.style.margin='2px';
      b.textContent = '+ ' + (a.label || a.address_type || 'Address') + (a.city ? ' — ' + a.city : '');
      b.addEventListener('click', function(){
        if (b.dataset.added) return;               // already a site — do nothing
        var existing = addressAlreadyASite(a);
        var tr = existing || addLoc(a);
        if (tr) { tr._srcChip = b; markChipAdded(b, true); }
      });
      // If this address is already on the form (e.g. editing a saved quote), show
      // it as added from the start rather than letting it be added again.
      var pre = addressAlreadyASite(a);
      if (pre) { pre._srcChip = b; markChipAdded(b, true); }
      d.appendChild(b);
    });
    document.getElementById('locs').parentNode.parentNode.insertBefore(d, document.getElementById('locs').parentNode);
  }

  // ---- sites ---------------------------------------------------------------
  function blankLocRow(){
    var tr = lbody.querySelector('.locrow').cloneNode(true);
    tr.querySelectorAll('input').forEach(function(i){ i.value = i.name === 'loc_country[]' ? 'India' : ''; });
    tr.querySelectorAll('select').forEach(function(s){ s.selectedIndex = 0; });
    return tr;
  }
  function addLoc(a){
    var tr = blankLocRow();
    if (a) {
      var set = function(n, v){ var el = tr.querySelector('[name="'+n+'"]'); if (el && v) el.value = v; };
      set('loc_label[]', a.label || a.address_type); set('loc_line1[]', a.line1); set('loc_line2[]', a.line2);
      set('loc_city[]', a.city); set('loc_state[]', a.state); set('loc_pin[]', a.pincode);
    }
    lbody.appendChild(tr); wireLoc(tr); refreshLocPickers();
    return tr;
  }
  // Fill a site row's address from a picked vendor/address. A field is only
  // overwritten when it is empty or still holds what a previous auto-fill put
  // there — so switching the vendor updates the address, but anything typed by
  // hand is kept.
  function fillRowAddress(tr, addr, contact){
    var af = tr._autofill || {};
    function put(name, val){
      var el = tr.querySelector('[name="'+name+'"]'); if (!el) return;
      val = val || '';
      if (el.value === '' || el.value === (af[name] || '')) el.value = val;
      af[name] = val;
    }
    if (addr){
      put('loc_line1[]', addr.line1); put('loc_line2[]', addr.line2);
      put('loc_city[]', addr.city);   put('loc_state[]', addr.state);
      put('loc_pin[]', addr.pincode);
      var cty = tr.querySelector('[name="loc_country[]"]'); if (cty && addr.country) cty.value = addr.country;
    }
    if (contact){ put('loc_contact[]', contact.name); put('loc_mobile[]', contact.mobile); }
    tr._autofill = af;
    refreshLocPickers();
  }
  function wireLoc(tr){
    var rm = tr.querySelector('.locrm');
    if (rm) rm.addEventListener('click', function(){
      // If this row came from a client-address chip, re-enable that chip so the
      // address can be added again after it was removed.
      if (tr._srcChip) { markChipAdded(tr._srcChip, false); tr._srcChip = null; }
      if (lbody.querySelectorAll('.locrow').length > 1) tr.remove();
      else { tr.querySelectorAll('input').forEach(function(i){ if(i.name!=='loc_id[]') i.value=''; }); tr._autofill = null; }
      refreshLocPickers();
    });
    // Pick a vendor as the site → name the row after that vendor and mark it as
    // manufacturer works, so several sites at different vendors read clearly even
    // before their addresses are known ("site to be confirmed").
    var vsel = tr.querySelector('.loc-vendor');
    if (vsel) vsel.addEventListener('change', function(){
      var lab = tr.querySelector('[name="loc_label[]"]'), ty = tr.querySelector('[name="loc_type[]"]');
      if (vsel.value) {
        var nm = vsel.options[vsel.selectedIndex].text;
        if (lab && !lab.value) lab.value = nm;
        if (ty && (ty.value === 'SITE' || ty.value === 'TBD' || ty.value === '')) ty.value = 'WORKS';
        // items 1 & 3 — pull the vendor's registered address so the site details
        // fill themselves instead of being copied by hand.
        fetch('/partner-address?id=' + encodeURIComponent(vsel.value))
          .then(function(r){ return r.json(); })
          .then(function(d){ fillRowAddress(tr, d.address, d.contact); })
          .catch(function(){});
      }
      refreshLocPickers();
    });
    tr.querySelectorAll('input,select').forEach(function(el){ el.addEventListener('change', refreshLocPickers); });
  }
  // §viii / §xi — every line's Site dropdown lists the sites entered above.
  // With several sites this is how each line says which one it is for.
  function refreshLocPickers(){
    var opts = [];
    lbody.querySelectorAll('.locrow').forEach(function(tr, i){
      var id  = tr.querySelector('[name="loc_id[]"]').value || '';
      var lab = tr.querySelector('[name="loc_label[]"]').value;
      var city= tr.querySelector('[name="loc_city[]"]').value;
      var l1  = tr.querySelector('[name="loc_line1[]"]').value;
      var text = (lab || l1 || ('Site ' + (i+1))) + (city ? ' — ' + city : '');
      // A site not saved yet has no number, so it is offered by its place on the
      // form ("new:2"); the save turns that into the site it creates. A line can
      // be paired with a new site before the quotation is ever saved.
      if (lab || l1 || city) opts.push({ id: (id && id !== '0') ? id : ('new:' + i), text: text, idx: i });
    });
    tbody.querySelectorAll('.l_loc').forEach(function(s){
      var want = s.value || s.dataset.cur || '';
      s.innerHTML = '';
      var o0 = document.createElement('option'); o0.value=''; o0.textContent = opts.length ? '— pick a site —' : '— add a site above —';
      s.appendChild(o0);
      opts.forEach(function(o){
        var el = document.createElement('option');
        el.value = o.id; el.textContent = o.text;
        if (o.id && String(o.id) === String(want)) el.selected = true;
        s.appendChild(el);
      });
      // exactly one site: use it, so nobody has to pick on every line
      if (opts.length === 1 && opts[0].id && !want) s.value = opts[0].id;
    });
  }

  // ---- §x: activity depends on the line's business unit ------------------------------
  function fillAct(tr){
    var sbu = tr.querySelector('.l_sbu').value;
    var act = tr.querySelector('.l_act');
    var want = act.value || act.dataset.cur || '';
    var list = ACT_BY_SBU[sbu] || [];
    act.innerHTML = '';
    var o0 = document.createElement('option'); o0.value='';
    o0.textContent = sbu ? (list.length ? '— pick an activity —' : '— none set for this ' + <?= json_encode(T('sbu')) ?> + ' —')
                         : '— pick an ' + <?= json_encode(T('sbu')) ?> + ' first —';
    act.appendChild(o0);
    list.forEach(function(a){
      var el = document.createElement('option'); el.value = a.id; el.textContent = a.label;
      if (String(a.id) === String(want)) el.selected = true;
      act.appendChild(el);
    });
  }

  // ---- totals --------------------------------------------------------------
  function recalc(){
    var sub = 0;
    tbody.querySelectorAll('.lrow').forEach(function(tr){
      var q = parseFloat(tr.querySelector('.l_qty').value) || 0,
          r = parseFloat(tr.querySelector('.l_rate').value) || 0;
      //  Each line rounded to paise, as the saved quotation does (SALB-013): what is shown is what is saved.
      var a = Math.round(q * r * 100) / 100; tr.querySelector('.l_amt').textContent = nfmt(a); sub += a;
    });
    sub = Math.round(sub * 100) / 100;
    var gp = parseFloat(document.getElementById('gst_pct').value) || 0;
    var gst = Math.round(sub * gp) / 100;
    document.getElementById('t_sub').textContent = nfmt(sub);
    document.getElementById('t_gp').textContent  = gp;
    document.getElementById('t_gst').textContent = nfmt(gst);
    document.getElementById('t_tot').textContent = nfmt(sub + gst);
  }
  // ---- §10: a line's Service is whatever was ticked in the header ----------
  // The scope is agreed once, at the top, in "Types of inspection requested".
  // Every line then picks from exactly that set — so a line item can never quote
  // a service the client was not offered, and nobody has to remember the codes.
  var SVC_LABELS = <?= json_encode(array_map(fn($v) => (string)$v, $svcOpts)) ?>;
  function tickedTypes(){
    var out = [];
    document.querySelectorAll('#itypes input[type=checkbox]:checked').forEach(function(cb){ out.push(cb.value); });
    return out;
  }
  function fillService(tr){
    var sel = tr.querySelector('.l_service');
    if (!sel) return;
    var want = sel.value || sel.dataset.cur || '';
    var types = tickedTypes();
    sel.innerHTML = '';
    var o0 = document.createElement('option');
    o0.value = '';
    o0.textContent = types.length ? '— pick one —' : '— tick the types of inspection above —';
    sel.appendChild(o0);
    types.forEach(function(code){
      var op = document.createElement('option');
      op.value = code; op.textContent = SVC_LABELS[code] || code;
      if (code === want) op.selected = true;
      sel.appendChild(op);
    });
    // A saved line whose type was later un-ticked keeps its value rather than
    // being silently blanked, and says so, so the mismatch is visible.
    if (want && types.indexOf(want) === -1) {
      var op = document.createElement('option');
      op.value = want; op.textContent = (SVC_LABELS[want] || want) + ' — no longer in the header';
      op.selected = true;
      sel.appendChild(op);
    }
    sel.disabled = false;
  }
  function fillAllServices(){ tbody.querySelectorAll('.lrow').forEach(fillService); }
  document.querySelectorAll('#itypes input[type=checkbox]').forEach(function(cb){
    cb.addEventListener('change', fillAllServices);
  });

  function wireLine(tr){
    tr.querySelectorAll('.l_qty,.l_rate').forEach(function(el){ el.addEventListener('input', recalc); });
    tr.querySelector('.l_sbu').addEventListener('change', function(){ fillAct(tr); });
    fillService(tr);
    var rm = tr.querySelector('.lrm');
    if (rm) rm.addEventListener('click', function(){
      if (tbody.querySelectorAll('.lrow').length > 1) { tr.remove(); }
      else { tr.querySelectorAll('input').forEach(function(i){ i.value=''; }); }
      recalc();
    });
    fillAct(tr);
  }

  // ---- origin: the portal fields only matter for a quote we did not write ---
  var origin = document.getElementById('origin');
  function syncOrigin(){
    var ext = origin.value !== 'OWN';
    document.querySelectorAll('.origin-extra').forEach(function(el){ el.style.display = ext ? '' : 'none'; });
  }
  origin.addEventListener('change', syncOrigin); syncOrigin();

  lbody.querySelectorAll('.locrow').forEach(wireLoc);
  tbody.querySelectorAll('.lrow').forEach(wireLine);

  // ---- Owner, 1 Dec 2026 (Q-01): where the inspection is → the sites fill themselves ----
  (function(){
    var pick = document.getElementById('qv_pick'), chips = document.getElementById('qv_chips'),
        main = document.getElementById('qv_main'), wrap = document.getElementById('qv_wrap');
    if (!pick || !chips) return;
    function rowEmpty(tr){ var t = ''; tr.querySelectorAll('input[type=text],input:not([type])').forEach(function(i){ if (i.name !== 'loc_country[]') t += i.value; });
                           var v = tr.querySelector('.loc-vendor'); return !t.trim() && !(v && v.value); }
    function freeRow(){ var f = null; lbody.querySelectorAll('.locrow').forEach(function(tr){ if (!f && rowEmpty(tr)) f = tr; }); return f || addLoc(null); }
    function ids(){ return Array.prototype.map.call(chips.querySelectorAll('.qv-chip'), function(c){ return c.dataset.id; }); }
    function syncMain(){ var a = ids(); main.value = a.length ? a[0] : ''; }
    function vendorRow(id){ var f = null; lbody.querySelectorAll('.locrow').forEach(function(tr){ var v = tr.querySelector('.loc-vendor'); if (!f && v && v.value === String(id)) f = tr; }); return f; }
    // A vendor's other addresses as one-click chips under the Sites table.
    function offerVendorAddresses(id, name, list){
      if (!list || list.length < 2) return;
      var box = document.getElementById('qv_addr_' + id); if (box) box.remove();
      box = document.createElement('div'); box.id = 'qv_addr_' + id; box.className = 'panel'; box.style.margin = '6px 0';
      box.innerHTML = '<b>' + name + '</b> <span class="muted" style="font-size:12px">has ' + list.length + ' addresses — click one to add it as another site.</span><br>';
      list.slice(1).forEach(function(a){
        var b = document.createElement('button'); b.type = 'button'; b.className = 'btn small secondary'; b.style.margin = '2px';
        b.textContent = '+ ' + (a.label || 'Address') + (a.city ? ' — ' + a.city : '');
        b.addEventListener('click', function(){ if (b.dataset.added) return; var tr = addLoc(a); var v = tr.querySelector('.loc-vendor'); if (v) v.value = String(id);
          var ty = tr.querySelector('[name="loc_type[]"]'); if (ty) ty.value = 'WORKS'; tr._autoVendor = String(id); b.dataset.added = '1'; b.style.opacity = '.5'; refreshLocPickers(); });
        box.appendChild(b);
      });
      var t = document.getElementById('locs').parentNode; t.parentNode.insertBefore(box, t.nextSibling);
    }
    function addVendor(id, name, fromLoad){
      if (!id || ids().indexOf(String(id)) >= 0) return;
      var c = document.createElement('span'); c.className = 'pill p-info qv-chip'; c.dataset.id = id; c.style.fontSize = '12.5px';
      c.innerHTML = '<span></span> <button type="button" class="qv-x" aria-label="Remove" style="border:0;background:none;cursor:pointer;font-weight:700">✕</button>';
      c.firstChild.textContent = name; chips.appendChild(c); syncMain();
      if (fromLoad || vendorRow(id)) return;
      var tr = freeRow(), v = tr.querySelector('.loc-vendor');
      tr._autoVendor = String(id);
      if (v) { v.value = String(id); v.dispatchEvent(new Event('change', { bubbles: true })); }   // fills the address (wireLoc)
      fetch('/partner-address?id=' + encodeURIComponent(id)).then(function(r){ return r.json(); })
        .then(function(d){
          if (d.restricted) { var l1 = tr.querySelector('[name="loc_line1[]"]'); if (l1 && !l1.value) l1.placeholder = 'Type the address — it is kept by that vendor\'s own office'; }
          offerVendorAddresses(id, name, d.addresses || []); }).catch(function(){});
    }
    pick.addEventListener('change', function(){
      if (!pick.value) return; addVendor(pick.value, pick.options[pick.selectedIndex].text, false);
      pick.value = ''; pick.dispatchEvent(new Event('change', { bubbles: true }));
    });
    chips.addEventListener('click', function(e){
      var x = e.target.closest('.qv-x'); if (!x) return; var c = x.closest('.qv-chip'), id = c.dataset.id; c.remove(); syncMain();
      // rows this picker added for that vendor and nobody changed by hand go with it
      lbody.querySelectorAll('.locrow').forEach(function(tr){
        if (tr._autoVendor !== id) return;
        if (lbody.querySelectorAll('.locrow').length > 1) tr.remove();
        else { tr.querySelectorAll('input').forEach(function(i){ if (i.name !== 'loc_id[]' && i.name !== 'loc_country[]') i.value = ''; });
               tr.querySelectorAll('select').forEach(function(x){ x.selectedIndex = 0; }); tr._autoVendor = null; tr._autofill = null; }
      });
      var b = document.getElementById('qv_addr_' + id); if (b) b.remove(); refreshLocPickers();
    });
    document.querySelectorAll('input[name="insp_where"]').forEach(function(r){ r.addEventListener('change', function(){
      if (!r.checked) return;
      var client = r.value === 'CLIENT';
      wrap.hidden = client;
      if (client) {
        // no vendor at the client's own premises: the vendor chips and their rows go; the client's address comes in
        Array.prototype.forEach.call(chips.querySelectorAll('.qv-chip'), function(c){ c.querySelector('.qv-x').click(); });
        lbody.querySelectorAll('.loc-vendor').forEach(function(v){ v.value = ''; });
        var list = window.__qClientAddrs || [];
        if (list.length && !addressAlreadyASite(list[0])) {
          var tr = freeRow(), set = function(n, v){ var el = tr.querySelector('[name="' + n + '"]'); if (el && v) el.value = v; };
          set('loc_label[]', list[0].label || list[0].address_type || 'Client premises'); set('loc_line1[]', list[0].line1); set('loc_line2[]', list[0].line2);
          set('loc_city[]', list[0].city); set('loc_state[]', list[0].state); set('loc_pin[]', list[0].pincode);
          var ty = tr.querySelector('[name="loc_type[]"]'); if (ty) ty.value = 'PLANT';
          if (document.getElementById('addrhint')) { var ch = document.querySelector('#addrhint button'); if (ch) { tr._srcChip = ch; markChipAdded(ch, true); } }
          refreshLocPickers();
        }
      }
    }); });
  })();

  // ---- Owner, 1 Dec 2026 (Q-01): each line starts with the header's business unit ------
  (function(){
    var hdr = document.querySelector('select[name="sbu"]'); if (!hdr) return;
    var prev = hdr.value;
    function apply(tr, force){ var s = tr.querySelector('.l_sbu'); if (!s || !hdr.value) return;
      if (s.value === '' || (force && s.value === prev)) { s.value = hdr.value; s.dispatchEvent(new Event('change', { bubbles: true })); } }
    tbody.querySelectorAll('.lrow').forEach(function(tr){ apply(tr, false); });
    hdr.addEventListener('change', function(){ tbody.querySelectorAll('.lrow').forEach(function(tr){ apply(tr, true); }); prev = hdr.value; });
    document.getElementById('addrow').addEventListener('click', function(){ setTimeout(function(){ var rows = tbody.querySelectorAll('.lrow'); if (rows.length) apply(rows[rows.length - 1], false); }, 0); });
  })();
  document.getElementById('addloc').addEventListener('click', function(){ addLoc(null); });
  document.getElementById('addrow').addEventListener('click', function(){
    var tr = tbody.querySelector('.lrow').cloneNode(true);
    tr.querySelectorAll('input').forEach(function(i){ i.value=''; });
    //  A new line starts empty, but as a "line item" order unless chosen otherwise (SALB-014: it used
    //  to take the first option, "Open order (ARC / call-off)").
    tr.querySelectorAll('select').forEach(function(s){ s.selectedIndex=0; s.dataset.cur='';
      if (s.name === 'l_order[]') { for (var k = 0; k < s.options.length; k++) if (s.options[k].value === 'LINE') { s.selectedIndex = k; break; } } });
    tr.querySelector('.l_amt').textContent = '0';
    tbody.appendChild(tr); wireLine(tr); refreshLocPickers(); applyLineOffices();
  });
  document.getElementById('gst_pct').addEventListener('input', recalc);
  refreshLocPickers(); recalc();

  // ---- the Costing tab: change it in a popup, take its prices — all on this screen (SAL-186) ----
  var pcHost = document.getElementById('qe-costing');
  if (pcHost) {
    var qid = (pcHost.querySelector('#qe-costing-box') || {}).dataset ? pcHost.querySelector('#qe-costing-box').dataset.quote : '';
    var csrf = (document.querySelector('#qform input[name=_csrf]') || {}).value || '';
    function pcRefresh(then){
      fetch('/quote-costing-card?id=' + encodeURIComponent(qid), {credentials:'same-origin'}).then(function(r){ return r.ok ? r.text() : ''; }).then(function(html){
        if (!html) return;
        var box = pcHost.querySelector('#qe-costing-box'); if (box) box.outerHTML = html;
        if (then) then();
      }).catch(function(){});
    }
    document.addEventListener('embed:closed', function(){ pcRefresh(); });
    document.addEventListener('embed:done', function(){ pcRefresh(); });
    pcHost.addEventListener('click', function(ev){
      var cp = ev.target.closest('[data-qe-pc-copy]');
      if (cp) {
        ev.preventDefault(); cp.disabled = true;
        var fd = new FormData(); fd.append('_csrf', csrf); fd.append('quote_id', cp.getAttribute('data-qe-pc-copy'));
        fetch('/project-costing-revise', {method:'POST', body:fd, credentials:'same-origin'}).then(function(){
          pcRefresh(function(){ var b = pcHost.querySelector('[data-embed]'); if (b) b.click(); });
        }).catch(function(){ cp.disabled = false; });
        return;
      }
      if (!ev.target.closest('#qe-pc-take')) return;
      ev.preventDefault();
      fetch('/quote-costing-lines?id=' + encodeURIComponent(qid), {credentials:'same-origin'}).then(function(r){ return r.json(); }).then(function(j){
        if (!j || !j.ok || !j.lines) return;
        var rows = function(){ return Array.prototype.slice.call(tbody.querySelectorAll('.lrow')); };
        var norm = function(t){ return String(t || '').trim().toLowerCase(); };
        var done = 0, added = 0, used = [];
        j.lines.forEach(function(L){
          //  the line for this role: the same description, else the first empty line, else a new one
          var tr = rows().filter(function(r){ return used.indexOf(r) < 0 && norm(r.querySelector('[name="l_desc[]"]').value) === norm(L.desc); })[0]
                || rows().filter(function(r){ return used.indexOf(r) < 0 && !r.querySelector('[name="l_desc[]"]').value && !r.querySelector('.l_rate').value; })[0];
          if (!tr) { document.getElementById('addrow').click(); tr = rows()[rows().length - 1]; added++; }
          used.push(tr);
          tr.querySelector('[name="l_desc[]"]').value = L.desc;
          tr.querySelector('.l_qty').value = L.qty;
          tr.querySelector('.l_rate').value = L.rate;
          var u = tr.querySelector('[name="l_unit[]"]'); if (u && u.querySelector('option[value="' + L.unit + '"]')) u.value = L.unit;
          done++;
        });
        recalc();
        var other = rows().length - used.length;
        alert(done + ' line(s) now carry the prices of costing ' + j.code + (added ? ' (' + added + ' added)' : '') + '.'
          + (other > 0 ? ' ' + other + ' other line(s) were left as they are.' : '')
          + ' Press "Save" to keep them.');
        var lt = Array.prototype.filter.call(document.querySelectorAll('.tabbar .tabbtn'), function(b){ return b.textContent.trim().indexOf('Line items') === 0; })[0];
        if (lt) lt.click();
      }).catch(function(){});
    });
  }
})();
</script>
<?php if ($__sxq4): ?></div><?php sxw_bottom('/quotes'); ?><?php endif; ?>
