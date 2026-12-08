<?php
// New site visit (owner, 7 Dec 2026) — phone first: who you met, when, where, why, what was said,
// what happens next. Saved by sv_save() (lib/sitevisit.php) onto the customer's one timeline.
require_once __DIR__ . '/_sxw_ui.php';
$v = fn($k, $d = '') => e((string) ($old[$k] ?? $d));
$today = date('Y-m-d');
?>
<div class="rec sxw has-bn sxl sxl-form sv-form">
  <?php sxw_nav('/sales-visit'); ?>
  <?php sxw_head('New site visit', 'Whom you met, when and why — management sees it in Site visits; the customer\'s page shows it on its timeline.', 'pin',
                 '<div class="sxw-ctl"><a class="sxw-bt" href="/site-visits">Site visits ›</a></div>'); ?>
  <?php if ($err !== ''): ?><div class="sxl-ban bad" role="alert"><span class="ic"><?= rec_icon('alert') ?></span><div class="tx"><?= e($err) ?></div></div><?php endif; ?>

  <form method="post" action="/sales-visit" enctype="multipart/form-data" id="sv-form">
    <input type="hidden" name="lead" value="<?= (int) $pre['lead'] ?>">
    <input type="hidden" name="deal" value="<?= (int) $pre['deal'] ?>">
    <input type="hidden" name="lat" id="sv-lat" value="<?= $v('lat') ?>">
    <input type="hidden" name="lon" id="sv-lon" value="<?= $v('lon') ?>">
    <input type="hidden" name="accuracy" id="sv-acc" value="<?= $v('accuracy') ?>">

    <section class="rec-card">
      <h2 class="sv-h">1 · Where</h2>
      <?php if ($preLabel !== ''): ?>
        <p class="sv-pre">For <b><?= e($preLabel) ?></b></p>
      <?php else: ?>
      <div class="form-grid">
        <div class="ff ff-wide"><label for="sv-cust">Customer</label>
          <select class="form-control searchable" name="partner_id" id="sv-cust">
            <option value="">— a company not yet our customer (type it below) —</option>
            <?php foreach ($customers as $c): $nm = trim((string) ($c['display_name'] ?: $c['legal_name'])); ?>
              <option value="<?= (int) $c['id'] ?>"<?= (int) ($old['partner_id'] ?? $pre['partner_id']) === (int) $c['id'] ? ' selected' : '' ?>><?= e($nm) ?></option>
            <?php endforeach; ?></select></div>
        <div class="ff ff-wide" id="sv-newco"><label for="sv-co">Company visited (if not in the list)</label>
          <input class="form-control" name="company_name" id="sv-co" maxlength="200" value="<?= $v('company_name') ?>" placeholder="e.g. Shree Ram Fabricators">
          <?php if ($canLead): ?>
          <label class="sv-chk"><input type="checkbox" name="make_lead" value="1"<?= !empty($old['make_lead']) ? ' checked' : '' ?>> Also add it as a new lead (needs a 10-digit mobile below)</label>
          <label class="sv-chk"><input type="checkbox" name="confirm_lead" value="1"> It is new — add the lead even if a similar one exists</label>
          <?php endif; ?></div>
      </div>
      <?php endif; ?>
      <div class="form-grid">
        <div class="ff ff-wide"><label for="sv-place">Place / site address</label>
          <input class="form-control" name="place" id="sv-place" maxlength="300" value="<?= $v('place') ?>" placeholder="e.g. Plant 2, GIDC Vatva, Ahmedabad"></div>
      </div>
      <div class="sv-loc">
        <button type="button" class="btn secondary small" id="sv-here">📍 I'm here — note my location and time</button>
        <span class="muted" id="sv-loc-tx"><?= ($old['lat'] ?? '') !== '' ? 'Location noted.' : 'Optional. Your phone asks once; a laptop or a refusal still saves the visit, marked "no location".' ?></span>
      </div>
    </section>

    <section class="rec-card">
      <h2 class="sv-h">2 · When</h2>
      <div class="form-grid">
        <div class="ff"><label for="sv-date">Date *</label><input class="form-control" type="date" name="visit_date" id="sv-date" required max="<?= e($today) ?>" value="<?= $v('visit_date', $today) ?>"></div>
        <div class="ff"><label for="sv-in">Arrived *</label><input class="form-control" type="time" name="time_in" id="sv-in" required value="<?= $v('time_in') ?>"></div>
        <div class="ff"><label for="sv-out">Left</label><input class="form-control" type="time" name="time_out" id="sv-out" value="<?= $v('time_out') ?>">
          <small class="muted">Fill when you leave — or later today.</small></div>
      </div>
    </section>

    <section class="rec-card">
      <h2 class="sv-h">3 · Whom you met</h2>
      <div class="form-grid">
        <div class="ff"><label for="sv-met">Name *</label><input class="form-control" name="met_name" id="sv-met" required maxlength="150" value="<?= $v('met_name') ?>" placeholder="e.g. Mr. R. Shah"></div>
        <div class="ff"><label for="sv-des">Designation</label><input class="form-control" name="met_designation" id="sv-des" maxlength="120" value="<?= $v('met_designation') ?>" placeholder="e.g. Purchase Manager"></div>
        <div class="ff"><label for="sv-ph">Phone</label><input class="form-control" type="tel" name="met_phone" id="sv-ph" maxlength="40" value="<?= $v('met_phone') ?>" inputmode="tel"></div>
        <div class="ff"><label for="sv-em">E-mail</label><input class="form-control" type="email" name="met_email" id="sv-em" maxlength="200" value="<?= $v('met_email') ?>"></div>
        <div class="ff ff-wide"><label for="sv-card">Visiting card (photo, optional)</label>
          <input class="form-control" type="file" name="card" id="sv-card" accept="image/jpeg,image/png,image/webp" capture="environment">
          <small class="muted">Phone or e-mail is needed (one is enough). The person is added to the customer's contacts if they are not on it yet.</small></div>
      </div>
      <?php //  Owner, 8 Dec 2026 (N-40): everyone else met on the same visit. ?>
      <div id="sv-more">
        <?php foreach ((array) ($old['more_name'] ?? []) as $i => $mn): if (trim((string) $mn) === '') continue; ?>
        <div class="form-grid sv-more-row">
          <div class="ff"><label>Name</label><input class="form-control" name="more_name[]" maxlength="150" value="<?= e((string) $mn) ?>"></div>
          <div class="ff"><label>Designation</label><input class="form-control" name="more_designation[]" maxlength="120" value="<?= e((string) (($old['more_designation'] ?? [])[$i] ?? '')) ?>"></div>
          <div class="ff"><label>Phone</label><input class="form-control" type="tel" name="more_phone[]" maxlength="40" inputmode="tel" value="<?= e((string) (($old['more_phone'] ?? [])[$i] ?? '')) ?>"></div>
          <div class="ff"><label>E-mail</label><input class="form-control" type="email" name="more_email[]" maxlength="200" value="<?= e((string) (($old['more_email'] ?? [])[$i] ?? '')) ?>"></div>
        </div>
        <?php endforeach; ?>
      </div>
      <template id="sv-more-tpl">
        <div class="form-grid sv-more-row">
          <div class="ff"><label>Name</label><input class="form-control" name="more_name[]" maxlength="150" placeholder="e.g. Ms. A. Mehta"></div>
          <div class="ff"><label>Designation</label><input class="form-control" name="more_designation[]" maxlength="120" placeholder="e.g. QA Manager"></div>
          <div class="ff"><label>Phone</label><input class="form-control" type="tel" name="more_phone[]" maxlength="40" inputmode="tel"></div>
          <div class="ff"><label>E-mail</label><input class="form-control" type="email" name="more_email[]" maxlength="200"></div>
        </div>
      </template>
      <button type="button" class="btn secondary small" id="sv-more-add" style="margin-top:8px">+ Add another person met</button>
    </section>

    <section class="rec-card">
      <h2 class="sv-h">4 · Why, and what was said</h2>
      <div class="form-grid">
        <div class="ff ff-wide"><label for="sv-pur">Purpose *</label>
          <select class="form-control" name="purpose" id="sv-pur" required><option value="">— choose —</option>
            <?php foreach ($purposes as $k => $lab): ?><option value="<?= e($k) ?>"<?= ($old['purpose'] ?? '') === $k ? ' selected' : '' ?>><?= e($lab) ?></option><?php endforeach; ?></select></div>
        <div class="ff ff-wide"><label for="sv-sum">What was discussed *</label>
          <textarea class="form-control" name="summary" id="sv-sum" rows="3" required placeholder="e.g. Asked for third-party inspection of 4 pressure vessels in January; wants our rate per man-day."><?= $v('summary') ?></textarea></div>
        <div class="ff"><label for="sv-next">Next step</label><input class="form-control" name="next_step" id="sv-next" maxlength="255" value="<?= $v('next_step') ?>" placeholder="e.g. Send quotation"></div>
        <div class="ff"><label for="sv-non">By when</label><input class="form-control" type="date" name="next_on" id="sv-non" value="<?= $v('next_on') ?>"></div>
      </div>
    </section>

    <div class="sxl-act">
      <span class="sp">Saved on the customer's timeline and in Site visits.</span>
      <a class="btn secondary" href="/site-visits">Cancel</a>
      <button class="btn" type="submit">Save site visit</button>
    </div>
  </form>
</div>
<script>
(function () {
  var add = document.getElementById('sv-more-add'), tpl = document.getElementById('sv-more-tpl'), more = document.getElementById('sv-more');
  if (add && tpl && more) add.addEventListener('click', function () { more.appendChild(tpl.content.cloneNode(true)); var r = more.lastElementChild; if (r) { var f = r.querySelector('input'); if (f) f.focus(); } });
})();
(function () {
  var cust = document.getElementById('sv-cust'), box = document.getElementById('sv-newco');
  function sync() { if (cust && box) box.hidden = cust.value !== ''; }
  if (cust) { cust.addEventListener('change', sync); sync(); }
  var b = document.getElementById('sv-here'), tx = document.getElementById('sv-loc-tx');
  if (!b) return;
  b.addEventListener('click', function () {
    var tin = document.getElementById('sv-in');
    if (tin && !tin.value) { var d = new Date(); tin.value = ('0' + d.getHours()).slice(-2) + ':' + ('0' + d.getMinutes()).slice(-2); }
    if (!navigator.geolocation) { tx.textContent = 'This device cannot give a location — the visit saves without it.'; return; }
    tx.textContent = 'Asking the phone for its location…';
    navigator.geolocation.getCurrentPosition(function (p) {
      document.getElementById('sv-lat').value = p.coords.latitude.toFixed(7);
      document.getElementById('sv-lon').value = p.coords.longitude.toFixed(7);
      document.getElementById('sv-acc').value = Math.round(p.coords.accuracy);
      tx.textContent = 'Location noted (within about ' + Math.round(p.coords.accuracy) + ' m) and arrival time filled.';
    }, function () { tx.textContent = 'No location (refused or unavailable) — the visit still saves, marked "no location".'; },
    { enableHighAccuracy: true, timeout: 15000, maximumAge: 60000 });
  });
})();
</script>
