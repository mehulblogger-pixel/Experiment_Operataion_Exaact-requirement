<?php
  //  Owner, 6 Dec 2026 — "All data related to them shall be autofilled or drop down." Every list
  //  here is this client's own: its open contracts, each contract's own lines, the vendors on its
  //  own quotations / contracts / past calls, and those vendors' addresses. The client never picks an office.
  $p = $posted ?? [];
  $sel = fn($k, $v) => ((string)($p[$k] ?? '') === (string)$v) ? ' selected' : '';
  $lab = 'display:block;font-size:13px;color:var(--muted);margin:14px 0 5px';
?>
<h2 class="ptitle">Ask us for an inspection</h2>
<p class="plead">Pick what you need and when. A coordinator of the office that looks after your order picks it up,
  works out the engineer, and comes back to you — this form does not book anybody, and nothing is charged by sending it.</p>

<?php if (!empty($err)): ?><div class="pmsg err"><?= e($err) ?></div><?php endif; ?>

<form method="post" action="/portal/request" class="pcard" style="max-width:720px" id="preq" enctype="multipart/form-data">
  <label style="<?= $lab ?>;margin-top:0" for="rct">Your contract / order</label>
  <select class="form-control" id="rct" name="contract_id">
    <option value="">— A new piece of work (no contract) —</option>
    <?php foreach ($contracts as $c): ?>
      <option value="<?= (int)$c['id'] ?>"<?= $sel('contract_id', $c['id']) ?>><?= e(trim($c['contract_number'] . (trim((string)$c['title']) !== '' ? ' — ' . $c['title'] : ''))) ?><?= trim((string)$c['end_date']) !== '' ? ' (valid to ' . e(fdate($c['end_date'])) . ')' : '' ?></option>
    <?php endforeach; ?>
  </select>

  <label style="<?= $lab ?>" for="rline">What is to be inspected *</label>
  <select class="form-control" id="rline" name="quote_line_id">
    <option value="">— pick —</option>
    <?php foreach ($contracts as $c): if (empty($lines[(int)$c['id']])) continue; ?>
      <optgroup label="<?= e($c['contract_number']) ?>" data-ct="<?= (int)$c['id'] ?>">
        <?php foreach ($lines[(int)$c['id']] as $l): ?><option value="<?= (int)$l['id'] ?>"<?= $sel('quote_line_id', $l['id']) ?>><?= e($l['label']) ?></option><?php endforeach; ?>
      </optgroup>
    <?php endforeach; ?>
  </select>
  <select class="form-control" id="rtype" name="inspection_type" style="margin-top:6px">
    <option value="">— pick —</option>
    <?php foreach ($types as $k => $v): ?><option value="<?= e($k) ?>"<?= $sel('inspection_type', $k) ?>><?= e($v) ?></option><?php endforeach; ?>
  </select>

  <?php //  Owner, 8 Dec 2026 — the product to be inspected (Tubes, Pressure vessels …): the items
        //  under each product group, from Masters; "Other" for anything not listed. ?>
  <?php if (function_exists('pitem_groups') && pitem_groups()): ?>
  <label style="<?= $lab ?>" for="rpi">Product to inspect *</label>
  <select class="form-control" id="rpi" name="product_item_id">
    <option value="">— pick —</option>
    <?= pitem_options_html((int)($p['product_item_id'] ?? 0)) ?>
    <option value="OTHER"<?= $sel('product_item_id', 'OTHER') ?>>Other — type it</option>
  </select>
  <label style="<?= $lab ?>;margin-top:8px;font-weight:400" for="rpio">Not in the list? Type it here</label>
  <input class="form-control" id="rpio" name="product_item_other" maxlength="150"
         value="<?= e((string)($p['product_item_other'] ?? '')) ?>" placeholder="e.g. Boiler tubes, seamless">
  <p class="pnote" style="margin:4px 0 0">Our coordinator adds it to the list, so next time you can pick it.</p>
  <?php endif; ?>

  <div style="display:grid;gap:0 14px;grid-template-columns:repeat(auto-fit,minmax(220px,1fr))">
    <div>
      <label style="<?= $lab ?>" for="rven"><?= e(T('vendor')) ?> (where it is made) *</label>
      <select class="form-control" id="rven" name="vendor_id">
        <option value="">— pick —</option>
        <?php foreach ($vendors as $v): ?><option value="<?= (int)$v['id'] ?>"<?= $sel('vendor_id', $v['id']) ?>><?= e($v['name']) ?></option><?php endforeach; ?>
        <option value="NEW"<?= $sel('vendor_id', 'NEW') ?>>+ Add a new <?= e(Tl('vendor')) ?></option>
      </select>
    </div>
    <div>
      <label style="<?= $lab ?>" for="rsite">Site (the <?= e(Tl('vendor')) ?>’s address)</label>
      <select class="form-control" id="rsite" name="site_address_id">
        <option value="">— pick —</option>
        <?php foreach ($vendors as $v): if (empty($sites[(int)$v['id']])) continue; ?>
          <optgroup label="<?= e($v['name']) ?>" data-ven="<?= (int)$v['id'] ?>">
            <?php foreach ($sites[(int)$v['id']] as $s): ?><option value="<?= (int)$s['id'] ?>"<?= $sel('site_address_id', $s['id']) ?>><?= e($s['label']) ?></option><?php endforeach; ?>
          </optgroup>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label style="<?= $lab ?>" for="rwhen">Wanted by *</label>
      <input class="form-control" id="rwhen" name="wanted_on" type="date" min="<?= e(date('Y-m-d')) ?>" value="<?= e((string)($p['wanted_on'] ?? '')) ?>" required>
    </div>
    <div>
      <span style="<?= $lab ?>">Who to speak to</span>
      <div class="pnote" style="padding:8px 0"><?= e(($who['name'] ?? '') ?: '—') ?><?= ($who['phone'] ?? '') !== '' ? ' · ' . e($who['phone']) : '' ?></div>
    </div>
  </div>

  <?php //  Owner, 8 Dec 2026 — "+ Add a new vendor": the same boxes and checks our own staff use
        //  (lib/portalvendor.php). Our coordinator checks it before it joins our vendor register. ?>
  <fieldset id="rnv" class="pcard" style="margin-top:14px;padding:14px 16px;border:1px solid var(--line,#e5e7eb)">
    <legend style="font-weight:600;padding:0 6px">New <?= e(Tl('vendor')) ?></legend>
    <p class="pnote" style="margin-top:0">Our coordinator checks these details before the <?= e(Tl('vendor')) ?> is added to our register.
      If it is one of your <?= e(Tlp('vendor')) ?> already, pick it from the list above instead.</p>
    <label style="<?= $lab ?>;margin-top:0" for="nv_name"><?= e(T('vendor')) ?> name *</label>
    <input class="form-control" id="nv_name" name="nv_name" maxlength="200" value="<?= e((string)($p['nv_name'] ?? '')) ?>" placeholder="e.g. Shreeram Fabricators Pvt Ltd">
    <label style="<?= $lab ?>" for="nv_gstin">GSTIN <span style="font-weight:400">(optional)</span></label>
    <input class="form-control" id="nv_gstin" name="nv_gstin" maxlength="20" value="<?= e((string)($p['nv_gstin'] ?? '')) ?>" placeholder="15 characters, e.g. <?= e(defined('GSTIN_EXAMPLE') ? GSTIN_EXAMPLE : '') ?>" oninput="var p=this.selectionStart;this.value=this.value.toUpperCase();this.setSelectionRange(p,p)">
    <div class="pnv-addr" style="display:grid;gap:0 14px;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));margin-top:6px">
      <?php //  After a refused send the boxes keep what was typed — the city comes back from its list pick. ?>
      <?= function_exists('addr_fields_html') ? addr_fields_html($p ? array_merge($p, function_exists('addr_from_post') ? addr_from_post($p) : []) : [], 'nv') : '' ?>
    </div>
    <div style="display:grid;gap:0 14px;grid-template-columns:repeat(auto-fit,minmax(200px,1fr))">
      <div><label style="<?= $lab ?>" for="nv_contact">Person to speak to *</label>
        <input class="form-control" id="nv_contact" name="nv_contact" maxlength="150" value="<?= e((string)($p['nv_contact'] ?? '')) ?>" placeholder="e.g. Mr. R. Shah"></div>
      <div><label style="<?= $lab ?>" for="nv_mobile">Mobile</label>
        <input class="form-control" id="nv_mobile" name="nv_mobile" maxlength="20" inputmode="tel" value="<?= e((string)($p['nv_mobile'] ?? '')) ?>" placeholder="10 digits"></div>
      <div><label style="<?= $lab ?>" for="nv_email">E-mail</label>
        <input class="form-control" id="nv_email" name="nv_email" type="email" maxlength="200" value="<?= e((string)($p['nv_email'] ?? '')) ?>"></div>
    </div>
    <p class="pnote" style="margin:4px 0 0">Mobile or e-mail — one is enough.</p>
    <label style="<?= $lab ?>" for="nv_location">Location <span style="font-weight:400">(optional)</span></label>
    <input class="form-control" id="nv_location" name="nv_location" maxlength="500" value="<?= e((string)($p['nv_location'] ?? '')) ?>" placeholder="Paste a Google Maps link, or “latitude, longitude”">
    <input type="hidden" name="nv_lat" id="nv_lat" value="<?= e((string)($p['nv_lat'] ?? '')) ?>"><input type="hidden" name="nv_lon" id="nv_lon" value="<?= e((string)($p['nv_lon'] ?? '')) ?>">
    <button type="button" class="btn secondary" id="nv_here" style="margin-top:6px">📍 I am at the <?= e(Tl('vendor')) ?>’s works now</button>
    <span class="pnote" id="nv_here_tx"></span>
  </fieldset>

  <?php //  Owner, 8 Dec 2026 — documents on every request: PO, QAP, drawings, ITP, photos. ?>
  <label style="<?= $lab ?>" for="rdocs">Documents <span style="font-weight:400">(optional — purchase order, QAP / ITP, drawings, photos)</span></label>
  <input class="form-control" id="rdocs" name="docs[]" type="file" multiple
         accept=".pdf,.jpg,.jpeg,.png,.webp,.heic,.gif,.tif,.tiff,.doc,.docx,.xls,.xlsx,.csv,.txt,.dwg,.dxf">
  <p class="pnote" style="margin:4px 0 0">Several files at once, up to <?= (int)(function_exists('upload_effective_max_mb') ? upload_effective_max_mb() : 12) ?> MB each.
    Photos are made smaller automatically; PDF, Word, Excel and drawings are kept as they are. If you sent something wrong, tell us in the box below.</p>
  <div id="rdocs_list" class="pnote"></div>

  <label style="<?= $lab ?>" for="rdet">Anything else we should know <span style="font-weight:400">(optional)</span></label>
  <textarea class="form-control" id="rdet" name="detail" rows="3" placeholder="e.g. quantity offered, access to the site"><?= e((string)($p['detail'] ?? '')) ?></textarea>

  <button class="btn" type="submit" style="margin-top:18px">Send it</button>
</form>
<script>
(function () {
  var ct = document.getElementById('rct'), line = document.getElementById('rline'), type = document.getElementById('rtype'),
      ven = document.getElementById('rven'), nv = document.getElementById('rnv'), site = document.getElementById('rsite'),
      pi = document.getElementById('rpi'), pio = document.getElementById('rpio');
  if (!ct || !line || !ven || !site) return;
  function showGroups(sel, attr, val) {
    var any = false;
    Array.prototype.forEach.call(sel.querySelectorAll('optgroup'), function (g) {
      var on = g.getAttribute(attr) === String(val); g.hidden = !on; g.disabled = !on; if (on) any = true;
    });
    var cur = sel.options[sel.selectedIndex]; if (cur && cur.parentNode.tagName === 'OPTGROUP' && cur.parentNode.disabled) sel.value = '';
    return any;
  }
  function onCt() { var has = showGroups(line, 'data-ct', ct.value); line.hidden = !has; line.disabled = !has; type.hidden = has; type.disabled = has; }
  function onVen() {
    var isNew = ven.value === 'NEW';
    if (nv) { nv.hidden = !isNew; Array.prototype.forEach.call(nv.querySelectorAll('input,select'), function (el) { el.disabled = !isNew; }); }
    ['nv_name', 'nv-line1', 'nv_contact'].forEach(function (id) { var el = document.getElementById(id); if (el) el.required = isNew; });
    var has = showGroups(site, 'data-ven', ven.value); site.disabled = !has || isNew;
    site.parentNode.hidden = isNew;
  }
  //  Owner, 8 Dec 2026 (N-57 / N-59): the "type it" box is always there; typing in it sets the list
  //  to "Other", picking from the list empties it.
  function onPi() { if (!pi || !pio) return; pi.required = pio.value.trim() === ''; pio.required = pi.value === 'OTHER'; if (pi.value !== 'OTHER' && pi.value !== '') pio.value = ''; }
  if (pio) pio.addEventListener('input', function () { if (pio.value.trim() !== '' && pi) pi.value = 'OTHER'; onPi(); });
  ct.addEventListener('change', onCt); ven.addEventListener('change', onVen); if (pi) { pi.required = true; pi.addEventListener('change', onPi); }
  onCt(); onVen(); onPi();
  // City: "+ Add your city" opens the box to type it (the same boxes staff use).
  Array.prototype.forEach.call(document.querySelectorAll('[data-city-pick]'), function (s) {
    var box = document.getElementById(s.getAttribute('data-city-pick')), note = s.parentNode.querySelector('.city-add-note');
    function sync() { var add = s.value === <?= json_encode(defined('ADDR_ADD_CITY') ? ADDR_ADD_CITY : '__ADD__') ?>; if (box) { box.hidden = !add; box.required = add && !s.disabled; } if (note) note.hidden = !add; }
    s.addEventListener('change', sync); sync();
  });
  // "I am at the works now": the phone's position, only when the client presses it.
  var here = document.getElementById('nv_here'), tx = document.getElementById('nv_here_tx');
  if (here) here.addEventListener('click', function () {
    if (!navigator.geolocation) { tx.textContent = ' This device cannot give a location — paste a map link instead.'; return; }
    tx.textContent = ' Asking the phone for its location…';
    navigator.geolocation.getCurrentPosition(function (p) {
      document.getElementById('nv_lat').value = p.coords.latitude.toFixed(7); document.getElementById('nv_lon').value = p.coords.longitude.toFixed(7);
      document.getElementById('nv_location').value = p.coords.latitude.toFixed(6) + ', ' + p.coords.longitude.toFixed(6);
      tx.textContent = ' Location noted (within about ' + Math.round(p.coords.accuracy) + ' m).';
    }, function () { tx.textContent = ' No location (refused or unavailable) — you can paste a map link instead.'; }, { enableHighAccuracy: true, timeout: 15000 });
  });
  // The files chosen, by name and size, before sending. Photos are made smaller HERE, in the
  // browser, before they travel (owner, 8 Dec 2026: "compressed and uploaded") — so a 5 MB phone
  // photo is sent as a few hundred KB and fits the hosting's upload limit. Anything the browser
  // cannot redraw (HEIC on most phones, PDF, Word …) is sent as it is; the server checks it again.
  var docs = document.getElementById('rdocs'), dl = document.getElementById('rdocs_list'), busy = false;
  var size = function (n) { return n >= 1048576 ? (n / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(n / 1024)) + ' KB'; };
  function shrink(f) {
    return new Promise(function (ok) {
      if (!/^image\/(jpeg|png|webp)$/i.test(f.type) || f.size < 400 * 1024 || !window.createImageBitmap) return ok(f);
      createImageBitmap(f).then(function (bm) {
        var max = 2400, k = Math.min(1, max / Math.max(bm.width, bm.height));
        var c = document.createElement('canvas'); c.width = Math.round(bm.width * k); c.height = Math.round(bm.height * k);
        c.getContext('2d').drawImage(bm, 0, 0, c.width, c.height);
        c.toBlob(function (b) {
          if (!b || b.size >= f.size) return ok(f);
          ok(new File([b], f.name.replace(/\.(png|webp)$/i, '.jpg'), { type: 'image/jpeg', lastModified: Date.now() }));
        }, 'image/jpeg', 0.82);
      }).catch(function () { ok(f); });
    });
  }
  if (docs && dl) docs.addEventListener('change', function () {
    if (busy) return;
    var orig = Array.prototype.slice.call(docs.files);
    dl.textContent = orig.length ? 'Preparing ' + orig.length + ' file(s)…' : '';
    Promise.all(orig.map(shrink)).then(function (out) {
      try { if (window.DataTransfer) { var dt = new DataTransfer(); out.forEach(function (f) { dt.items.add(f); }); busy = true; docs.files = dt.files; busy = false; } } catch (e) { out = orig; }
      var t = out.map(function (f, i) { return f.name + ' (' + size(f.size) + (f.size < orig[i].size ? ', made smaller from ' + size(orig[i].size) : '') + ')'; });
      dl.textContent = t.length ? t.length + ' chosen: ' + t.join(' · ') : '';
    });
  });
})();
</script>

<h3 class="ptitle" style="font-size:16px;margin-top:30px">What you have asked us</h3>
<?php if (!$rows): ?>
  <p class="pempty">Nothing yet.</p>
<?php else: ?>
<div class="pscroll"><table class="ptable">
  <thead><tr><th>Asked</th><th>What for</th><th>Where</th><th>Wanted by</th><th>Where it stands</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td><?= e(fdate(substr((string)$r['created_at'], 0, 10))) ?></td>
      <td><?= e($r['subject']) ?>
        <?php $nDocs = function_exists('preq_files') ? count(preq_files((int)$r['id'])) : 0; if ($nDocs): ?><div class="pnote" style="margin-top:2px">📎 <?= $nDocs ?> document<?= $nDocs === 1 ? '' : 's' ?></div><?php endif; ?></td>
      <td><?= e($r['site'] ?: '—') ?>
        <?php if (!empty($r['nv_status']) && defined('PREQ_NV_STATUS')): ?><div class="pnote" style="margin-top:2px"><?= e(PREQ_NV_STATUS[$r['nv_status']] ?? '') ?></div><?php endif; ?></td>
      <td><?= e(fdate($r['wanted_on'])) ?></td>
      <td><?= e(PORTAL_REQ_STATUS[$r['status']] ?? $r['status']) ?>
        <?php if (!empty($r['reply'])): ?>
          <div class="pnote" style="margin-top:4px"><?= e($r['reply']) ?></div>
        <?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>
