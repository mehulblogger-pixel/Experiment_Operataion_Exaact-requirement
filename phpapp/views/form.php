<?php $p = $partner; $picker = $picker ?? false;
  // What the boxes show: the record being edited, overlaid with what was just
  // typed when a save was refused — a refusal must never wipe the form (owner,
  // test book SAL-001: "all details vanish and we need to input all again").
  $old  = is_array($old ?? null) ? $old : [];
  $d    = array_merge(is_array($p) ? $p : [], $old);
  $redo = $p || $old;
  // A ticked box is posted, an unticked one is not — so after a refusal the
  // typed form decides, otherwise the saved record does.
  $tick = fn($k) => $old ? !empty($old[$k]) : !empty($p[$k] ?? 0);
  $canMoveOffice = is_master() || (function_exists('is_admin_level') && is_admin_level()); ?>
<h1><?= $p ? 'Edit ' . e(partner_name($p)) : 'New business partner' ?></h1>
<p class="sub">Client Code is generated automatically. Enter GSTIN once — PAN &amp; State fill in automatically.<?php if ($picker): ?> <span class="muted">Save and this window closes, selecting the new record on the form you came from.</span><?php endif; ?></p>
<?php if (!empty($error)): ?><div class="msg msg-error"><?= e($error) ?>
  <?php // Owner, 21 Nov 2026 (D1): the same PAN with a new GSTIN is the same company in
        // another state — offered as a billing location of it, never a second record.
    if (!empty($cidOffer)): ?>
    <label style="display:flex;gap:8px;align-items:flex-start;margin-top:8px;font-weight:600"><input type="checkbox" name="add_location_to" value="<?= (int) $cidOffer['id'] ?>" form="partner-form" style="margin-top:3px">
      Yes — add this GSTIN as a billing location of <?= e($cidOffer['name']) ?> (no new <?= e(Tl('client')) ?> is created). Tick and save again.</label>
  <?php elseif (!empty($dupOffer)): ?>
    <label style="display:flex;gap:8px;align-items:flex-start;margin-top:8px;font-weight:600"><input type="checkbox" name="dup_ok" value="1" form="partner-form" style="margin-top:3px">
      I have checked — it is a different company. Tick and save again.</label>
  <?php endif; ?>
</div><?php endif; ?>

<form method="post" id="partner-form" action="<?= $p ? '/partner-edit?id=' . (int)$p['id'] : '/partner-new' ?>" class="panel">
<?php //  Owner, 8 Dec 2026 — opened from a client's portal request ("+ Add a new vendor"). ?>
<?php if (!$p && (int)($d['from_request'] ?? 0) > 0): ?>
  <input type="hidden" name="from_request" value="<?= (int)$d['from_request'] ?>">
  <div class="msg msg-info" style="margin-top:0">Filled in from what the <?= e(Tl('client')) ?> typed on their portal request. Check it — the usual
    GSTIN, PAN and name checks run when you save. The address they gave is added to the new record, and the request then uses it.</div>
<?php endif; ?>
  <?php if ($picker): ?><input type="hidden" name="picker" value="1"><?php endif; ?>
<div data-tabs data-tabs-key="partnerform" class="form-tabs">
<section class="fs-pane" data-tab="Identity &amp; roles">
  <h3 class="tab-sub" style="margin-top:0">Identity &amp; roles</h3>
  <div class="form-grid">
    <?php // A client added from a lead / inquiry / quote arrives with the company
          // name it was typed against, so it is not re-keyed (Salesforce-style
          // carry-over). Only used when creating; an existing record wins. ?>
    <div class="ff"><label>Legal name *</label><input class="form-control" name="legal_name" required value="<?= e(($d['legal_name'] ?? '') ?: (string)($_GET['prefill'] ?? '')) ?>"></div>
    <div class="ff"><label>Display name <span class="muted">(auto from legal, editable)</span></label><input class="form-control" name="display_name" value="<?= e($d['display_name'] ?? '') ?>"></div>
    <?php // Primary contact — captured at creation (and carried from the lead /
          // inquiry / quote this client was added from) so it lands on the client
          // master straight away. More contacts are added on the client's Contacts
          // tab afterwards. Only offered while creating a new record. ?>
    <?php if (!$p): ?>
    <div class="ff"><label>Primary contact <span class="muted">— optional; more can be added later</span></label>
      <input class="form-control" name="contact_name" value="<?= e((string)($old['contact_name'] ?? $_GET['contact_name'] ?? '')) ?>" placeholder="Contact person"></div>
    <div class="ff"><label>Contact e-mail</label><input class="form-control" type="email" name="contact_email" value="<?= e((string)($old['contact_email'] ?? $_GET['contact_email'] ?? '')) ?>" placeholder="name@company.com"></div>
    <div class="ff"><label>Contact mobile</label><input class="form-control" name="contact_mobile" value="<?= e((string)($old['contact_mobile'] ?? $_GET['contact_mobile'] ?? '')) ?>" placeholder="Phone / mobile"></div>
    <?php endif; ?>
    <?php if (!$p): $branchWord = ($defaultRole === 'is_vendor') ? 'Nearest executing' : 'Contracting'; ?>
    <div class="ff"><label><span id="branch_word"><?= $branchWord ?></span> office <span class="muted">(drives the code)</span></label>
      <select class="form-control searchable" name="home_branch_id">
        <?php foreach (($offices ?? []) as $o): ?><option value="<?= (int)$o['id'] ?>" <?= (isset($old['home_branch_id']) ? (string) $old['home_branch_id'] === (string) $o['id'] : $o['code']==='AHM') ? 'selected' : '' ?>><?= e($o['name']) ?> (<?= e($o['code']) ?>)</option><?php endforeach; ?>
      </select><small class="muted">Code will look like <strong>AHM-<?= substr(date('Y'),2,2) ?>-NAME-00001</strong>.</small></div>
    <?php else: ?>
    <div class="ff"><label>Code</label><input class="form-control readonly-field" value="<?= e($p['code']) ?>" readonly></div>
    <?php $curOff = (string) ($d['home_branch_id'] ?? ''); ?>
    <div class="ff"><label>Contracting / executing office</label>
      <?php if ($canMoveOffice): ?>
      <select class="form-control searchable" name="home_branch_id">
        <option value="">— no office (every office sees it) —</option>
        <?php foreach (($offices ?? []) as $o): ?><option value="<?= (int)$o['id'] ?>" <?= (string)$o['id'] === $curOff ? 'selected' : '' ?>><?= e($o['name']) ?> (<?= e($o['code']) ?>)</option><?php endforeach; ?>
      </select><small class="muted">Moving it to another office keeps the code — the code is already printed on quotations and invoices.</small>
      <?php else: $offName = '—'; foreach (($offices ?? []) as $o) if ((string)$o['id'] === $curOff) $offName = $o['name'] . ' (' . $o['code'] . ')'; ?>
      <input class="form-control readonly-field" value="<?= e($offName) ?>" readonly><small class="muted">Only an administrator can move a <?= e(Tl('client')) ?> to another office.</small>
      <?php endif; ?></div>
    <?php endif; ?>
    <div class="ff ff-wide"><label>Roles</label>
      <div class="checkgrid" style="grid-template-columns:repeat(3,minmax(150px,1fr));">
        <label class="chk"><input type="checkbox" id="is_client" name="is_client" <?= ($redo ? $tick('is_client') : ($defaultRole==='is_client')) ? 'checked' : '' ?>> Is a Client</label>
        <label class="chk"><input type="checkbox" id="is_vendor" name="is_vendor" <?= ($redo ? $tick('is_vendor') : ($defaultRole==='is_vendor')) ? 'checked' : '' ?>> Is a Vendor</label>
        <label class="chk"><input type="checkbox" id="is_subcon" name="is_subcontractor" <?= $tick('is_subcontractor') ? 'checked' : '' ?>> Is a Sub-contractor</label>
      </div>
      <small class="muted">Tick both Client and Vendor for a company that is both. A Sub-contractor (manpower supplier) is automatically also a Vendor.</small></div>
    <?php // The office and the "type" mean different things by role: a client is
          //  contracted with, a vendor is executed at. Say which, live, as the
          //  roles are ticked — and a sub-contractor counts as a vendor. ?>
    <script>(function(){
      // #ptype_word is rendered further down the form, so wait for the whole
      // form to exist before wiring the two labels up.
      function wire(){
        var cl = document.getElementById('is_client'),
            vn = document.getElementById('is_vendor'),
            sc = document.getElementById('is_subcon'),
            bw = document.getElementById('branch_word'),
            tw = document.getElementById('ptype_word');
        if (!vn) return;
        function sync(){
          var isCl = cl && cl.checked, isVn = vn.checked || (sc && sc.checked);
          if (bw) bw.textContent = (isVn && isCl) ? 'Contracting / Executing' : (isVn ? 'Nearest executing' : 'Contracting');
          if (tw) tw.textContent = (isVn && isCl) ? 'Partner' : (isVn ? 'Vendor' : 'Client');
        }
        [cl, vn, sc].forEach(function(el){ if (el) el.addEventListener('change', sync); });
        sync();
      }
      if (document.readyState !== 'loading') wire();
      else document.addEventListener('DOMContentLoaded', wire);
    })();</script>
    <div class="ff"><label><span id="ptype_word"><?= ($p ? ($p['is_vendor'] && !$p['is_client']) : ($defaultRole === 'is_vendor')) ? 'Vendor' : (($p && $p['is_client'] && $p['is_vendor']) ? 'Partner' : 'Client') ?></span> type</label><select class="form-control searchable" name="client_type"><option value="">—</option><?php foreach (lk_options_or('client_type', CLIENT_TYPES) as $k=>$v): ?><option value="<?= e($k) ?>" <?= (($d['client_type'] ?? '')===$k)?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?><option value="__new__">➕ Other (add new)…</option></select>
      <input class="form-control" name="client_type_new" placeholder="New client type" style="display:none;margin-top:6px" data-newfor="client_type"></div>
    <div class="ff"><label>Industry</label><select class="form-control searchable" name="industry"><option value="">—</option><?php foreach (lk_options_or('industry', INDUSTRIES) as $k=>$v): ?><option value="<?= e($k) ?>" <?= (($d['industry'] ?? '')===$k)?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?><option value="__new__">➕ Other (add new)…</option></select>
      <input class="form-control" name="industry_new" placeholder="New industry" style="display:none;margin-top:6px" data-newfor="industry"></div>
    <div class="ff"><label>Ownership type</label><select class="form-control" name="ownership_type"><option value="">—</option><?php foreach (lk_options_or('ownership', OWNERSHIP) as $k=>$v): ?><option value="<?= $k ?>" <?= (($d['ownership_type'] ?? '')===$k)?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
    <div class="ff"><label>Status</label><select class="form-control" name="status"><?php foreach (lk_options_or('partner_status', STATUSES) as $k=>$v): ?><option value="<?= $k ?>" <?= (($d['status'] ?? 'ACTIVE')===$k)?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
    <?php $needWhy = function_exists('partner_status_needs_reason') && partner_status_needs_reason($d['status'] ?? 'ACTIVE'); ?>
    <div class="ff" id="status_reason_box" style="<?= $needWhy ? '' : 'display:none' ?>"><label>Reason <span style="color:var(--bad)">*</span> <span class="muted">— why it is not Active</span></label>
      <input class="form-control" name="status_reason" maxlength="400" value="<?= e($d['status_reason'] ?? '') ?>" placeholder="e.g. Unpaid for 180 days / failed vendor audit / closed down"></div>
    <script>(function(){ var s=document.querySelector('select[name="status"]'), b=document.getElementById('status_reason_box');
      if(!s||!b) return; var i=b.querySelector('input');
      function sync(){ var need = ['','ACTIVE','PROSPECT'].indexOf(s.value) < 0; b.style.display = need ? '' : 'none'; if(i) i.required = need; }
      s.addEventListener('change', sync); sync(); })();</script>
  </div>
</section>
<section class="fs-pane" data-tab="Tax &amp; terms">
  <h3 class="tab-sub" style="margin-top:0">Tax, registration &amp; terms</h3>
  <div class="form-grid">
    <?php // These are commercial / billing details. They are needed only for a
          // party you invoice — a client, or a company that is both. For a
          // vendor-only record (a site you inspect at, never bill) they are
          // hidden, so nobody is asked for a GSTIN or payment terms that will
          // never be used. Ticking "Is a Client" brings them back. §WO-1 ?>
    <div class="ff ff-wide" id="commercialVendorNote" style="display:none">
      <div class="msg msg-info" style="margin:0">Commercial &amp; billing details (GSTIN, PAN, payment terms…) are <b>not needed for a vendor</b> — a vendor is a site you inspect at, not a party you invoice. Tick <b>Is a Client</b> above if you also bill them, and these fields appear.</div>
    </div>
    <div id="commercialFields" style="display:contents">
    <?php // GSTIN, PAN, state — or the reason there is none (owner, 21 Nov 2026: D1–D4).
          // Required for a client; a vendor-only record keeps them optional. ?>
    <div class="ff ff-wide"><?php $cidVals = $d; $cidId = 'pf-cid'; $cidNote = 'One ' . Tl('client') . ' is one PAN. A further state it is registered in is added as a billing location on its record, not as a second ' . Tl('client') . '.'; include __DIR__ . '/ops/_custid_fields.php'; ?></div>
    <div class="ff"><label>CIN</label><input class="form-control" name="cin" value="<?= e($d['cin'] ?? '') ?>"></div>
    <div class="ff"><label>TAN</label><input class="form-control" name="tan" value="<?= e($d['tan'] ?? '') ?>"></div>
    <div class="ff"><label>MSME / Udyam</label><input class="form-control" name="msme_udyam" value="<?= e($d['msme_udyam'] ?? '') ?>"></div>
    <div class="ff"><label>Website</label><input class="form-control" name="website" value="<?= e($d['website'] ?? '') ?>"></div>
    <?php // Agreed once here, then carried onto every invoice for this customer.
          // Before this existed the invoice form asked for both on every single
          // bill, which is how one customer ends up on 30 days in March and 45
          // in April with nobody able to say which was right. ?>
    <?php // A dropdown from the Payment terms master (Masters → Payment term),
          // with the current value kept even if it is a custom one not in the list,
          // and a blank "— none —" so it is optional. Add new terms under Masters. ?>
    <div class="ff"><label>Payment terms <span id="pt_req" style="color:var(--bad);display:none">*</span><span class="muted">— carried onto their invoices</span></label>
      <?php $ptOpts = function_exists('lk_options_or') ? lk_options_or('payment_term', defined('PAYMENT_TERMS') ? PAYMENT_TERMS : []) : [];
            $ptCur = (string)($d['payment_terms'] ?? ''); ?>
      <select class="form-control searchable" name="payment_terms" id="pt_select">
        <option value="">— none —</option>
        <?php $ptSeen = false; foreach ($ptOpts as $k => $lab): $val = (string)$lab; if ($val === $ptCur) $ptSeen = true; ?>
          <option value="<?= e($val) ?>" <?= $val === $ptCur ? 'selected' : '' ?>><?= e($val) ?></option>
        <?php endforeach; ?>
        <?php if ($ptCur !== '' && !$ptSeen): ?><option value="<?= e($ptCur) ?>" selected><?= e($ptCur) ?> (current)</option><?php endif; ?>
      </select>
      <small class="muted" id="pt_hint">Add or edit options under <a href="/lookup?key=payment_term">Masters → Payment terms</a>.</small></div>
    <?php // §WO-1 — payment terms are required for a client, optional for a
          // vendor-only record. Reflect that as the roles are ticked. ?>
    <script>(function(){
      var cl=document.querySelector('input[name="is_client"]'),
          star=document.getElementById('pt_req'),
          hint=document.getElementById('pt_hint'),
          comm=document.getElementById('commercialFields'),
          note=document.getElementById('commercialVendorNote'),
          cw=<?= json_encode(strtolower(function_exists('Tl')?Tl('client'):'client')) ?>;
      if(!cl) return;
      function sync(){ var on=cl.checked;
        // Commercial / billing details belong to a client (or a both). For a
        // vendor-only record, hide the whole block and explain why.
        if(comm) comm.style.display = on ? 'contents' : 'none';
        if(note) note.style.display = on ? 'none' : '';
        if(star) star.style.display = on ? '' : 'none';
        if(hint) hint.innerHTML = on
          ? '<b>Required for a '+cw+'.</b> Add or edit options under <a href="/lookup?key=payment_term">Masters → Payment terms</a>.'
          : 'Add or edit options under <a href="/lookup?key=payment_term">Masters → Payment terms</a>. Not needed for a vendor-only record.';
      }
      cl.addEventListener('change', sync); sync();
    })();</script>
    <div class="ff"><label>Credit days <span class="muted">— sets the due date on their invoices</span></label>
      <input class="form-control" type="number" min="0" name="credit_days" value="<?= e((string)($d['credit_days'] ?? '')) ?>"
             placeholder="e.g. 45"></div>
    </div><!-- /#commercialFields -->
    <div class="ff ff-wide"><label>Description</label><input class="form-control" name="description" value="<?= e($d['description'] ?? '') ?>"></div>

    <?php // Site location for geofenced attendance — so an inspection engineer's
          // punch-in can be checked against the real site and a spoofed / fake-GPS
          // location is rejected. Optional: leave blank to keep the geofence off.
    ?>
  </div>
</section>
<section class="fs-pane" data-tab="Site &amp; scope">
  <h3 class="tab-sub" style="margin-top:0">Site, scope &amp; contract terms</h3>
  <div class="form-grid">
    <div class="ff ff-wide">
      <label>📍 Site location <span class="muted">— for geofenced attendance; stops an inspector punching in on a fake GPS. Leave blank to switch it off.</span></label>
      <div class="grid" style="grid-template-columns:repeat(3,1fr);gap:10px;margin-top:6px">
        <div><span class="lab">Latitude</span><input class="form-control" type="number" step="any" id="site_lat" name="site_lat" placeholder="e.g. 23.0225" value="<?= e((string)($d['site_lat'] ?? '')) ?>"></div>
        <div><span class="lab">Longitude</span><input class="form-control" type="number" step="any" id="site_lon" name="site_lon" placeholder="e.g. 72.5714" value="<?= e((string)($d['site_lon'] ?? '')) ?>"></div>
        <div><span class="lab">Allowed radius (metres)</span><input class="form-control" type="number" min="0" id="geofence_m" name="geofence_m" placeholder="e.g. 150" value="<?= e((string)($d['geofence_m'] ?? '') ?: '') ?>"></div>
      </div>
      <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:8px;align-items:center">
        <button type="button" class="btn secondary" id="geo_here">Use this device's current location</button>
        <input class="form-control" id="geo_paste" placeholder="…or paste a Google Maps link or “23.0225, 72.5714”" style="flex:1;min-width:220px">
        <button type="button" class="btn secondary" id="geo_paste_btn">Read coordinates</button>
        <span class="muted" id="geo_msg"></span>
      </div>
      <?php // Locate from the company name / address, OR pick straight off an
            // interactive map — click / drag the pin and the latitude & longitude
            // fill in above automatically. No copy-pasting a Google Maps link. ?>
      <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:8px;align-items:center">
        <input class="form-control" id="geo_query" placeholder="…or find by company name / address — e.g. “Reliance, Jamnagar”" style="flex:1;min-width:220px">
        <button type="button" class="btn secondary" id="geo_find">🔎 Find on map</button>
        <button type="button" class="btn secondary" id="geo_pick">🗺️ Pick on map</button>
      </div>
      <div id="site_map" style="display:none;height:340px;margin-top:10px;border:1px solid var(--line);border-radius:10px;overflow:hidden;z-index:0"></div>
      <div id="site_map_hint" class="muted" style="display:none;font-size:12px;margin-top:5px">Click the map to drop the pin, or drag it — the latitude &amp; longitude fill in above automatically. Search a place in the box to jump there.</div>
    </div>
    <script>
    (function(){
      var lat=document.getElementById('site_lat'), lon=document.getElementById('site_lon'),
          msg=document.getElementById('geo_msg');
      function say(t){ if(msg) msg.textContent=t||''; }
      var here=document.getElementById('geo_here');
      if(here) here.addEventListener('click',function(){
        if(!navigator.geolocation){ say('This browser has no location support.'); return; }
        say('Locating…');
        navigator.geolocation.getCurrentPosition(function(pos){
          lat.value=pos.coords.latitude.toFixed(7); lon.value=pos.coords.longitude.toFixed(7);
          say('Set from this device (±'+Math.round(pos.coords.accuracy)+' m). Stand at the site for the best fix.');
        }, function(){ say('Could not read location — allow it in the browser, and use HTTPS.'); }, {enableHighAccuracy:true, timeout:10000});
      });
      var pb=document.getElementById('geo_paste_btn'), pbox=document.getElementById('geo_paste');
      function parse(s){
        if(!s) return null;
        var m=s.match(/@(-?\d+\.\d+),(-?\d+\.\d+)/) || s.match(/[?&]q=(-?\d+\.\d+),(-?\d+\.\d+)/)
            || s.match(/(-?\d{1,2}\.\d+)\s*,\s*(-?\d{1,3}\.\d+)/);
        return m ? {la:parseFloat(m[1]), lo:parseFloat(m[2])} : null;
      }
      if(pb) pb.addEventListener('click',function(){
        var c=parse(pbox.value||'');
        if(!c){ say('Could not find coordinates in that text.'); return; }
        lat.value=c.la.toFixed(7); lon.value=c.lo.toFixed(7); say('Coordinates read.');
      });

      // Pick straight off an interactive map (Leaflet + OpenStreetMap, no API
      // key). Search the company/address to fly there, then click or drag the pin
      // — the latitude & longitude fill in above automatically. Leaflet is loaded
      // only when the map is first opened, so the form is not slowed otherwise.
      var q=document.getElementById('geo_query'), find=document.getElementById('geo_find'),
          pick=document.getElementById('geo_pick'), mapDiv=document.getElementById('site_map'),
          mapHint=document.getElementById('site_map_hint');
      function guess(){
        var dn=document.querySelector('[name="display_name"]'), ln=document.querySelector('[name="legal_name"]'),
            st=document.getElementById('state_display')||document.querySelector('.cid-box [name="state"]');
        var nm=((dn&&dn.value)||(ln&&ln.value)||'').trim(), s=((st&&st.value)||'').trim();
        return (nm + (s?(', '+s):'') + ((nm||s)?', India':'')).replace(/^,\s*/,'').trim();
      }
      function setLL(la,lo){ lat.value=(+la).toFixed(7); lon.value=(+lo).toFixed(7); }
      if(q){ q.addEventListener('focus',function(){ if(!q.value) q.value=guess(); }); }

      var map=null, marker=null, leafletTried=false;
      function loadLeaflet(cb){
        if(window.L){ cb(); return; }
        if(leafletTried && !window.L){ /* retry allowed */ }
        leafletTried=true;
        var css=document.createElement('link'); css.rel='stylesheet';
        css.href='https://unpkg.com/leaflet@1.9.4/dist/leaflet.css'; document.head.appendChild(css);
        var s=document.createElement('script'); s.src='https://unpkg.com/leaflet@1.9.4/dist/leaflet.js';
        s.onload=function(){ cb(); };
        s.onerror=function(){ say('The map could not load (offline or blocked). Use “Find on map”, this device’s location, or paste a Google Maps link.'); };
        document.head.appendChild(s);
      }
      function placePin(la,lo,zoom){
        if(!map) return;
        marker.setLatLng([la,lo]); map.setView([la,lo], zoom||map.getZoom()); setLL(la,lo);
      }
      function openMap(cb){
        mapDiv.style.display='block'; mapHint.style.display='block';
        loadLeaflet(function(){
          if(!window.L){ return; }
          if(!map){
            var la=parseFloat(lat.value)||22.9734, lo=parseFloat(lon.value)||78.6569, z=(lat.value?15:5);
            map=L.map(mapDiv).setView([la,lo], z);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',
              {maxZoom:19, attribution:'© OpenStreetMap contributors'}).addTo(map);
            marker=L.marker([la,lo],{draggable:true}).addTo(map);
            marker.on('dragend',function(){ var p=marker.getLatLng(); setLL(p.lat,p.lng); say('Pin moved — coordinates set.'); });
            map.on('click',function(e){ marker.setLatLng(e.latlng); setLL(e.latlng.lat,e.latlng.lng); say('Pin placed — coordinates set.'); });
          }
          setTimeout(function(){ map.invalidateSize(); if(cb) cb(); }, 60);
        });
      }
      if(pick) pick.addEventListener('click',function(){ openMap(function(){ say('Click the map or drag the pin to set the site.'); }); });

      // "Find on map": geocode the query, open the map there and drop the pin.
      if(find) find.addEventListener('click',function(){
        var query=((q&&q.value)||'').trim() || guess();
        if(!query){ say('Type a company name or address to locate.'); return; }
        say('Searching the map…');
        fetch('https://nominatim.openstreetmap.org/search?format=json&limit=1&q='+encodeURIComponent(query),{headers:{'Accept':'application/json'}})
          .then(function(r){ return r.json(); })
          .then(function(a){
            if(a && a.length){
              var la=parseFloat(a[0].lat), lo=parseFloat(a[0].lon);
              setLL(la,lo);
              openMap(function(){ placePin(la,lo,15); });
              say('Found: '+String(a[0].display_name||query).slice(0,90)+' — drag the pin to fine-tune.');
            } else {
              openMap(function(){ say('No exact match — click the map to drop the pin where the site is.'); });
            }
          })
          .catch(function(){ openMap(function(){ say('Search unavailable — click the map to drop the pin where the site is.'); }); });
      });
    })();
    </script>

    <?php $selInsp = $old ? array_values(array_map('strval', (array) ($old['inspection_types'] ?? []))) : (($p && !empty($p['inspection_types'])) ? explode(',', $p['inspection_types']) : []); ?>
    <div class="ff ff-wide"><label>Types of inspection this client needs <span class="muted">— carried into new calls</span></label>
      <div class="checkgrid">
        <?php foreach (lk_options_or('inspection_type', INSPECTION_TYPES) as $k=>$v): ?>
          <label class="chk"><input type="checkbox" name="inspection_types[]" value="<?= e($k) ?>" <?= in_array($k, $selInsp, true)?'checked':'' ?>> <?= e($v) ?></label>
        <?php endforeach; ?>
      </div>
      <small class="muted">Tick all that apply. In a new call for this client the Type-of-inspection list is narrowed to these. Manage the master under <a href="/lookup?key=inspection_type">Type of inspection</a>.</small></div>
    <?php // §man-month — what this client's contract means by a man-month. Left
          // alone it follows the company default in Settings. Set here it applies
          // to every monthly deputation for this client, and a single deputation
          // can still override it. ?>
    <div class="ff"><label>What a man-month means for this <?= e(Tl('client')) ?></label>
      <select class="form-control" name="manmonth_basis">
        <option value="">— the company default —</option>
        <?php $mmb = (string)($d['manmonth_basis'] ?? '');
              foreach (MANMONTH_BASES as $k => $v): ?>
          <option value="<?= e($k) ?>" <?= $mmb === $k ? 'selected' : '' ?>><?= e($v) ?></option>
        <?php endforeach; ?>
      </select>
      <small class="muted">Only matters for monthly <?= e(Tlp('job')) ?>. The default is under <a href="/settings">Settings</a>.</small></div>
    <div class="ff"><label>Minimum working days in their man-month</label>
      <input class="form-control" type="number" min="1" max="31" name="manmonth_min_days"
             value="<?= e((($d['manmonth_min_days'] ?? 0) ?: '')) ?>" placeholder="e.g. 26">
      <small class="muted">Below this the month is claimable pro-rata; above it, it is still one man-month.</small></div>
    <?php if (function_exists('render_custom_fields')) render_custom_fields('partner', $pcfvals ?? []); ?>
  </div>
</section>
</div><!-- /.form-tabs -->
  <div class="fs-actions" style="margin-top:18px;">
    <button class="btn" type="submit">Save</button>
    <a class="btn secondary" href="<?= $p ? '/partner?id=' . (int)$p['id'] : '/clients' ?>">Cancel</a>
  </div>
</form>
