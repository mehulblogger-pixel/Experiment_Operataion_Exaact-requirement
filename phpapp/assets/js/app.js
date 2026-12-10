(function () {
  "use strict";

  // ---- Live GSTIN -> PAN + State autofill on the partner form ----
  var STATES = {"01":"Jammu & Kashmir","02":"Himachal Pradesh","03":"Punjab","04":"Chandigarh","05":"Uttarakhand","06":"Haryana","07":"Delhi","08":"Rajasthan","09":"Uttar Pradesh","10":"Bihar","11":"Sikkim","12":"Arunachal Pradesh","13":"Nagaland","14":"Manipur","15":"Mizoram","16":"Tripura","17":"Meghalaya","18":"Assam","19":"West Bengal","20":"Jharkhand","21":"Odisha","22":"Chhattisgarh","23":"Madhya Pradesh","24":"Gujarat","25":"Daman & Diu","26":"Dadra & Nagar Haveli","27":"Maharashtra","28":"Andhra Pradesh (Old)","29":"Karnataka","30":"Goa","31":"Lakshadweep","32":"Kerala","33":"Tamil Nadu","34":"Puducherry","35":"Andaman & Nicobar","36":"Telangana","37":"Andhra Pradesh","38":"Ladakh"};
  //  One state list for every GSTIN box (the billing-address form reads it too).
  window.EXAACT_GST_STATES = STATES;

  function gstAutofill() {
    var gstin = document.querySelector('input[name="gstin"]');
    var panOut = document.getElementById('pan_display');
    var stateOut = document.getElementById('state_display');
    if (!gstin) return;
    function apply() {
      var g = (gstin.value || '').toUpperCase().replace(/\s+/g, '');
      var pan = '', state = '';
      if (g.length >= 12) {
        var p = g.substring(2, 12);
        if (/^[A-Z]{5}[0-9]{4}[A-Z]$/.test(p)) pan = p;
      }
      if (g.length >= 2) state = STATES[g.substring(0, 2)] || '';
      if (panOut) panOut.value = pan;
      if (stateOut) stateOut.value = state;
    }
    gstin.addEventListener('input', apply);
    gstin.addEventListener('blur', function () { gstin.value = gstin.value.toUpperCase().replace(/\s+/g, ''); });
    apply();
  }

  // ---- Searchable dropdowns (type to filter) ----
  function enhanceSelect(select) {
    if (select.dataset.enh === '1' || select.multiple) return;
    select.dataset.enh = '1';
    var wrap = document.createElement('div'); wrap.className = 'ss-wrap';
    var input = document.createElement('input'); input.type = 'text'; input.className = 'form-control'; input.autocomplete = 'off';
    var list = document.createElement('div'); list.className = 'ss-list'; list.style.display = 'none';
    select.style.display = 'none';
    select.parentNode.insertBefore(wrap, select);
    wrap.appendChild(input); wrap.appendChild(list); wrap.appendChild(select);
    function cur() { var o = select.options[select.selectedIndex]; return o ? o.textContent.trim() : ''; }
    input.value = cur();
    //  Owner, 29 Nov 2026: clicking a "Suggested inspection engineer" set the hidden
    //  list but the box on screen kept showing the old name, so nothing seemed to
    //  happen. The visible box now follows ANY change to the list — made by the
    //  person or by the screen — unless the person is typing in it right now.
    select.addEventListener('change', function () { if (document.activeElement !== input) input.value = cur(); });
    //  Owner, 8 Dec 2026 (N-15, "Copy this call": the boxes showed other names). Lists that a
    //  screen REBUILDS in the background (quotations of a client, lines of a quotation, sites of
    //  a vendor …) replace their options without a change event, so the visible box kept the old
    //  text while the form held another value. The box now follows its own list whenever the
    //  list itself changes — on every screen, not one cascade at a time.
    if (window.MutationObserver) {
      new MutationObserver(function () { if (document.activeElement !== input) input.value = cur(); })
        .observe(select, { childList: true, subtree: true });
    }

    // Setting select.value in script does NOT fire a change event. Without this
    // every cascade hanging off a searchable dropdown was dead: choosing a
    // client never fetched its quotations, choosing a quotation never pulled the
    // line items, and the inter-office credit panel kept describing the offices
    // as they were when the page loaded while the save validated the new ones.
    function pick(opt, label) {
      select.value = opt.value;
      input.value = label;
      list.style.display = 'none';
      select.dispatchEvent(new Event('input',  { bubbles: true }));
      select.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function items() { return list.querySelectorAll('.ss-item:not(.ss-none):not(.ss-off)'); }
    function highlight(i) {
      var all = items();
      Array.prototype.forEach.call(all, function (el) { el.classList.remove('ss-on'); });
      if (i >= 0 && all[i]) { all[i].classList.add('ss-on'); all[i].scrollIntoView({ block: 'nearest' }); }
    }
    function build(f) {
      list.innerHTML = ''; f = (f || '').toLowerCase(); var n = 0;
      Array.prototype.forEach.call(select.options, function (opt) {
        var label = opt.textContent.trim();
        if (f && label.toLowerCase().indexOf(f) === -1) return;
        if (opt.hidden) return;                       // a list that hides an option does not offer it
        var it = document.createElement('div'); it.className = 'ss-item'; it.textContent = label || '—';
        //  Owner, 8 Dec 2026: an option the screen shows but does not allow (disabled) is drawn
        //  greyed and cannot be chosen — by mouse or keyboard — the way a native list behaves.
        if (opt.disabled) { it.classList.add('ss-off'); it.setAttribute('aria-disabled', 'true');
          it.addEventListener('mousedown', function (e) { e.preventDefault(); }); list.appendChild(it); n++; return; }
        if (opt.value === select.value) it.classList.add('ss-on');
        it.addEventListener('mousedown', function (e) { e.preventDefault(); pick(opt, label); });
        list.appendChild(it); n++;
      });
      if (!n) { var d = document.createElement('div'); d.className = 'ss-item ss-none'; d.textContent = 'No matches'; list.appendChild(d); }
    }

    // Keyboard: arrows move, Enter or Space chooses, Escape closes. A dropdown
    // that can only be driven with a mouse is unusable for anyone entering a
    // long form at speed.
    input.addEventListener('keydown', function (e) {
      var open = list.style.display !== 'none';
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        if (!open) { build(''); list.style.display = 'block'; }
        e.preventDefault();
        var all = items(); if (!all.length) return;
        var i = -1;
        Array.prototype.forEach.call(all, function (el, k) { if (el.classList.contains('ss-on')) i = k; });
        i = e.key === 'ArrowDown' ? Math.min(i + 1, all.length - 1) : Math.max(i - 1, 0);
        highlight(i);
      } else if (e.key === 'Enter' || (e.key === ' ' && input.value === '')) {
        if (!open) return;
        var on = list.querySelector('.ss-item.ss-on');
        if (on) { e.preventDefault(); on.dispatchEvent(new MouseEvent('mousedown')); }
      } else if (e.key === 'Escape') {
        list.style.display = 'none'; input.value = cur();
      } else if (e.key === 'Tab') {
        // Tabbing away with something highlighted takes it, as a native select would.
        var sel = list.querySelector('.ss-item.ss-on');
        if (open && sel && input.value !== cur()) sel.dispatchEvent(new MouseEvent('mousedown'));
      }
    });
    // Choosing a value keeps the focus on the box (the option is taken on
    // mousedown, with the default prevented). That meant `focus` never fired
    // again, so clicking the box a second time did nothing at all and the list
    // could not be reopened without tabbing away first. Click now toggles, the
    // way a real <select> does.
    input.addEventListener('mousedown', function () {
      if (list.style.display === 'none') { build(''); list.style.display = 'block'; input.select(); }
      else { list.style.display = 'none'; }
    });
    input.addEventListener('focus', function () { input.select(); build(''); list.style.display = 'block'; });
    input.addEventListener('input', function () { build(input.value); list.style.display = 'block'; highlight(0); });
    input.addEventListener('blur', function () { setTimeout(function () { list.style.display = 'none'; input.value = cur(); }, 150); });
  }

  // ---- Free-text combo (suggestions, but a new value is allowed) ----------
  // For fields like product category, where the list is a helpful memory of what
  // the office has used before rather than a closed set. It replaces the native
  // <input list="..."> datalist, whose popup the browser draws itself: narrow,
  // dark on some platforms, and impossible to theme. This one is the app's own
  // panel — full field width, theme colours, and it keeps whatever is typed.
  function enhanceCombo(input) {
    if (input.dataset.enh === '1') return;
    input.dataset.enh = '1';
    var opts = [];
    var src = input.getAttribute('list');
    if (src) {
      var dl = document.getElementById(src);
      if (dl) {
        Array.prototype.forEach.call(dl.querySelectorAll('option'), function (o) {
          var v = (o.value || o.textContent || '').trim();
          if (v) opts.push(v);
        });
        input.removeAttribute('list');          // stop the native popup entirely
        dl.parentNode && dl.parentNode.removeChild(dl);
      }
    }
    var wrap = document.createElement('div'); wrap.className = 'ss-wrap';
    var list = document.createElement('div'); list.className = 'ss-list'; list.style.display = 'none';
    input.parentNode.insertBefore(wrap, input);
    wrap.appendChild(input); wrap.appendChild(list);

    function esc(s) { return s.replace(/[&<>"]/g, function (c) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]; }); }
    function mark(label, f) {
      if (!f) return esc(label);
      var i = label.toLowerCase().indexOf(f.toLowerCase());
      if (i < 0) return esc(label);
      return esc(label.slice(0, i)) + '<b>' + esc(label.slice(i, i + f.length)) + '</b>' + esc(label.slice(i + f.length));
    }
    function pick(v) { input.value = v; list.style.display = 'none'; input.dispatchEvent(new Event('change', {bubbles:true})); }
    function build() {
      var f = input.value.trim(), lf = f.toLowerCase(), n = 0;
      list.innerHTML = '';
      opts.forEach(function (label) {
        if (f && label.toLowerCase().indexOf(lf) === -1) return;
        var it = document.createElement('div');
        it.className = 'ss-item'; it.innerHTML = mark(label, f);
        it.addEventListener('mousedown', function (e) { e.preventDefault(); pick(label); });
        list.appendChild(it); n++;
      });
      // Typing something new is a valid answer here, so say so rather than
      // showing a dead "no matches" and leaving the user unsure it will save.
      var exact = opts.some(function (o) { return o.toLowerCase() === lf; });
      if (f && !exact) {
        var nw = document.createElement('div');
        nw.className = 'ss-item ss-new'; nw.textContent = 'Use “' + f + '” — new category';
        nw.addEventListener('mousedown', function (e) { e.preventDefault(); pick(f); });
        list.appendChild(nw); n++;
      }
      if (!n) {
        var d = document.createElement('div'); d.className = 'ss-item ss-none';
        d.textContent = 'Start typing to add one'; list.appendChild(d);
      }
    }
    // Same reopening fault as the searchable select above — click toggles.
    input.addEventListener('mousedown', function () {
      if (list.style.display === 'none') { build(); list.style.display = 'block'; }
      else { list.style.display = 'none'; }
    });
    input.addEventListener('focus', function () { build(); list.style.display = 'block'; });
    input.addEventListener('input', function () { build(); list.style.display = 'block'; });
    input.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') { list.style.display = 'none'; return; }
      var items = list.querySelectorAll('.ss-item:not(.ss-none)');
      if (!items.length || list.style.display === 'none') return;
      var cur = list.querySelector('.ss-item.ss-on'), i = -1;
      Array.prototype.forEach.call(items, function (it, k) { if (it === cur) i = k; });
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        i = e.key === 'ArrowDown' ? Math.min(i + 1, items.length - 1) : Math.max(i - 1, 0);
        if (cur) cur.classList.remove('ss-on');
        items[i].classList.add('ss-on'); items[i].scrollIntoView({block:'nearest'});
      } else if (e.key === 'Enter' && cur) {
        e.preventDefault(); cur.dispatchEvent(new MouseEvent('mousedown'));
      }
    });
    input.addEventListener('blur', function () { setTimeout(function () { list.style.display = 'none'; }, 150); });
  }

  // ---- Cascading (dependent) master-list dropdowns ----
  // A .cascade block holds one <select class="cascade-sel" data-level> per level.
  // When a parent select changes, the next level repopulates with only the
  // values whose parent matches the chosen value; deeper levels reset.
  function initCascades() {
    var data = window.LKDATA || {};
    Array.prototype.forEach.call(document.querySelectorAll('.cascade'), function (block) {
      var field = block.getAttribute('data-field');
      var meta = data[field];
      if (!meta) return;
      var sels = block.querySelectorAll('select.cascade-sel');
      function fill(level) {
        var sel = sels[level];
        if (!sel) return;
        var parentVal = level === 0 ? null : parseInt(sels[level - 1].value || '0', 10) || null;
        var keep = sel.value;
        // wipe options except the placeholder (first)
        while (sel.options.length > 1) sel.remove(1);
        (meta.byType[level] || []).forEach(function (o) {
          if (level > 0 && o.parent !== parentVal) return;
          var op = document.createElement('option');
          op.value = o.id; op.textContent = o.label;
          if (String(o.id) === String(keep)) op.selected = true;
          sel.appendChild(op);
        });
      }
      Array.prototype.forEach.call(sels, function (sel, i) {
        sel.addEventListener('change', function () {
          for (var d = i + 1; d < sels.length; d++) { sels[d].value = ''; fill(d); }
        });
      });
    });
  }

  // Set a select's value, adding the option if needed, and refresh a searchable wrapper.
  function setSelectValue(select, value, label) {
    if (!select) return;
    var found = false;
    Array.prototype.forEach.call(select.options, function (o) { if (o.value == value) found = true; });
    if (!found) { var op = document.createElement('option'); op.value = value; op.textContent = label; select.appendChild(op); }
    select.value = value;
    // if wrapped by the searchable enhancer, update its visible input text
    if (select.dataset.enh === '1' && select.parentNode && select.parentNode.className === 'ss-wrap') {
      var inp = select.parentNode.querySelector('input.form-control');
      if (inp) inp.value = label;
    }
    select.dispatchEvent(new Event('change'));
  }

  // ---- Activity dropdown linked to the chosen business unit (parent → Activity) ----
  // The word itself is whatever Settings → Terminology says; the page publishes
  // it as window.TERM_SBU so this file never hard-codes a business noun.
  function SBU_WORD() { return window.TERM_SBU || 'business unit'; }

  function initActivity() {
    var sbu = document.getElementById('sbu_sel');
    var act = document.getElementById('activity_sel');
    if (!sbu || !act || !window.ACTIVITY) return;
    function fill(keepId) {
      var code = sbu.value;
      var opts = window.ACTIVITY[code] || [];
      act.innerHTML = '<option value="">' + (code ? 'Select activity…' : '— pick ' + SBU_WORD() + ' first —') + '</option>';
      opts.forEach(function (o) {
        var op = document.createElement('option'); op.value = o.id; op.textContent = o.label;
        if (String(o.id) === String(keepId)) op.selected = true;
        act.appendChild(op);
      });
    }
    var initial = act.value;
    fill(initial);
    sbu.addEventListener('change', function () { fill(''); });
    window._activityFill = fill; // so quick-add can refresh after adding
  }

  // ---- Call: deputation-site + PO/line-item pickers, and "Other" type ----
  function fillSelect(sel, rows, keep) {
    if (!sel) return;
    sel.innerHTML = '<option value="">—</option>';
    rows.forEach(function (r) {
      var o = document.createElement('option'); o.value = r.id; o.textContent = r.label;
      // Carry the commercial detail on the option itself, so choosing a line can
      // price the call without another round trip.
      if (r.rate !== undefined && r.rate !== null) o.dataset.rate = r.rate;
      if (r.unit) o.dataset.unit = r.unit;
      if (r.balance !== undefined) o.dataset.balance = r.balance;
      if (String(r.id) === String(keep)) o.selected = true;
      sel.appendChild(o);
    });
  }
  function initCallLinks() {
    var client = document.getElementById('client_sel');
    var insp = document.getElementById('insp_sel');
    var siteFf = document.getElementById('site_ff');
    var site = document.getElementById('site_sel');
    var po = document.getElementById('po_sel');
    var poLine = document.getElementById('po_line_sel');
    var other = document.getElementById('insp_other');
    if (!client && !insp) return;
    function toggleOther() { if (other && insp) other.style.display = insp.value === 'OTHER' ? 'block' : 'none'; }
    //  Owner's test, 29 Nov 2026: the client's site box is only for a resident / site
    //  posting. It is hidden for every other type, but a client with ONE address had
    //  it picked silently — so an inspection at the vendor's works printed the
    //  client's head office as the "Place of inspection". Hidden now means empty.
    function siteShown() { return !!(siteFf && insp && insp.value === 'DEPUTATION'); }
    //  (A saved call opened for editing keeps what it has — only changing the type clears it.)
    function toggleSite(clear) { if (siteFf && insp) { siteFf.style.display = siteShown() ? 'block' : 'none'; if (clear && !siteShown() && site && site.value) { site.value = ''; site.dispatchEvent(new Event('change', { bubbles: true })); } } }
    if (insp) insp.addEventListener('change', function () { toggleOther(); toggleSite(true); });
    toggleOther(); toggleSite();
    // §g — a list the user still has to open is not "automatically selected".
    // When there is exactly one sensible answer, take it and fire change so the
    // next cascade runs; otherwise leave the choice alone.
    function autoPick(sel, rows) {
      if (!sel || sel.value) return false;
      var real = rows.filter(function (r) { return r && r.id; });
      if (real.length !== 1) return false;
      sel.value = String(real[0].id);
      sel.dispatchEvent(new Event('change', { bubbles: true }));
      return true;
    }
    function poLineNote(hint) {
      var n = document.getElementById('po_line_note');
      if (!n) {
        var host = poLine && poLine.closest ? poLine.closest('.ff') : null;
        if (!host) return;
        n = document.createElement('small'); n.id = 'po_line_note';
        host.appendChild(n);
      }
      n.textContent = '';
      n.className = hint ? 'down' : 'muted';
      if (!hint) return;
      n.appendChild(document.createTextNode(hint.text + ' '));
      if (hint.url) {
        var a = document.createElement('a');
        a.href = hint.url; a.target = '_blank'; a.textContent = hint.link || 'Open';
        n.appendChild(a);
      }
    }
    function loadPoLines(keep) {
      if (!poLine) return;
      if (!po || !po.value) { fillSelect(poLine, [], ''); poLineNote(null); return; }
      fetch('/po-lines?id=' + encodeURIComponent(po.value), {headers:{'X-Requested-With':'fetch'}})
        .then(function (r) { return r.json(); })
        .then(function (data) {
          // The endpoint answers with {lines, hint}; older callers were handed a
          // bare array, so accept both rather than break on a cached script.
          var rows = (data && data.lines) ? data.lines : (Array.isArray(data) ? data : []);
          var hint = (data && data.hint) ? data.hint : null;
          fillSelect(poLine, rows, keep || poLine.value);
          // An order with no lines looks exactly like a broken dropdown, and the
          // note underneath is hidden by the open list at the moment somebody is
          // staring at it. So the reason goes INSIDE the list as well, where the
          // eye already is.
          if (!rows.length && hint) {
            var o = document.createElement('option');
            o.value = ''; o.disabled = true;
            o.textContent = '— no line items on this order —';
            poLine.appendChild(o);
          }
          poLineNote(rows.length ? null : hint);
          // autoPick fires change, which prices it; if a line was already chosen
          // server-side there is no change event, so price it explicitly.
          if (!autoPick(poLine, rows) && poLine.value) priceFromPoLine();
        })
        .catch(function () {});
    }
    function loadClientLinks() {
      var id = client ? client.value : '';
      if (!id) { fillSelect(site, [], ''); fillSelect(po, [], ''); fillSelect(poLine, [], ''); return; }
      if (site) fetch('/partner-sites?id=' + encodeURIComponent(id), {headers:{'X-Requested-With':'fetch'}}).then(function (r) { return r.json(); }).then(function (rows) { fillSelect(site, rows, site.value); if (siteShown()) autoPick(site, rows); }).catch(function () {});
      if (po) fetch('/partner-pos?id=' + encodeURIComponent(id), {headers:{'X-Requested-With':'fetch'}}).then(function (r) { return r.json(); })
        .then(function (rows) {
          fillSelect(po, rows, po.value);
          // One live order for this client is the normal case for an ARC, and
          // picking it also pulls its line items in.
          if (!autoPick(po, rows)) loadPoLines();
        }).catch(function () {});
    }
    // §l — the value billable comes off the purchase order: the line's own rate,
    // times the units this call uses. Typing it again is how a call ends up
    // billed at a figure the order never carried.
    function priceFromPoLine() {
      if (!poLine) return;
      var o = poLine.options[poLine.selectedIndex];
      if (!o || !o.value) return;
      var rateBox = document.getElementById('billable_rate'),
          basis = document.getElementById('billable_basis'),
          qtyBox = document.getElementById('billable_qty'),
          note = document.getElementById('po_bal_note');
      if (rateBox && o.dataset.rate) rateBox.value = o.dataset.rate;
      if (basis && o.dataset.unit) {
        var has = Array.prototype.some.call(basis.options, function (x) { return x.value === o.dataset.unit; });
        if (has) { basis.value = o.dataset.unit; basis.dispatchEvent(new Event('change', { bubbles: true })); }
      }
      if (window.__recalcBillable) window.__recalcBillable();
      // Asking for more than the order has left is not refused — the order may be
      // topped up — but nobody should find out at invoicing.
      if (note) {
        var bal = parseFloat(o.dataset.balance || 'NaN'), q = parseFloat(qtyBox ? qtyBox.value : '0');
        if (!isNaN(bal)) {
          note.textContent = q > bal
            ? '⚠ This ' + (window.__callWord || 'call') + ' uses ' + q + ' but only ' + bal + ' is left on that PO line.'
            : bal + ' left on this PO line after ' + (q || 0) + ' used here.';
          note.className = q > bal ? 'down' : 'muted';
        }
      }
    }
    if (poLine) poLine.addEventListener('change', priceFromPoLine);
    if (client) client.addEventListener('change', loadClientLinks);
    if (po && poLine) po.addEventListener('change', function () { loadPoLines(); });
    // On an existing call the selects are already filled server-side; still load
    // the dependent lists so the line dropdown is not empty on first open.
    if (po && po.value) loadPoLines(poLine ? poLine.value : '');
  }

  // ---- "+ Add new" client / vendor / sub-con / agency ----------------------
  // Opens the REAL Directory partner form (the same one under Directory →
  // Client/Vendor master) in a small window, then selects the new record on the
  // form you came from. Works on any page with a "+ Add new" link, whether or
  // not the lightweight quick-add modal is present (the quote form has no modal).
  var PARTNER_KIND_ROLE = { client: 'is_client', vendor: 'is_vendor', subcon: 'is_vendor', agency: 'is_vendor' };
  function initPartnerPicker() {
    var FALLBACK_ID = { client: 'client_sel', vendor: 'vendor_sel', agency: 'agency_sel' };
    var pending = null, win = null;

    function targetsFor(link, kind) {
      var sel = link.getAttribute('data-target');
      if (sel) return Array.prototype.slice.call(document.querySelectorAll(sel));
      // inside a repeating site row → that row's own vendor select
      var row = link.closest ? link.closest('.locrow') : null;
      if (row) { var s = row.querySelector('select.loc-vendor'); if (s) return [s]; }
      var id = FALLBACK_ID[kind], el = id && document.getElementById(id);
      return el ? [el] : [];
    }

    Array.prototype.forEach.call(document.querySelectorAll('.addlink[data-qa]'), function (link) {
      var kind = link.getAttribute('data-qa');
      if (!PARTNER_KIND_ROLE[kind]) return;      // office/product/activity stay on the modal
      link.addEventListener('click', function (e) {
        e.preventDefault();
        pending = { targets: targetsFor(link, kind) };
        var url = '/partner-new?role=' + encodeURIComponent(PARTNER_KIND_ROLE[kind]) + '&picker=1';
        // Carry the company name the user already typed on the form they came
        // from (client/lead name box, or the typed text of a searchable picker)
        // so the new record is not re-keyed. Clients only — a vendor add is
        // usually a fresh site.
        if (kind === 'client') {
          var nm = '';
          var box = document.querySelector('#client_name, [name="client_name"], [name="company_name"]');
          if (box && box.value) nm = box.value;
          if (!nm) {
            var tgt = (pending.targets && pending.targets[0]) || null;
            var typed = tgt && tgt.closest ? tgt.closest('.ff, .field, div') : null;
            var q = typed ? typed.querySelector('input.ss-search, input[type="search"]') : null;
            if (q && q.value) nm = q.value;
          }
          if (nm) url += '&prefill=' + encodeURIComponent(nm.trim());
          // Carry the contact person too (from the lead / inquiry / quote form),
          // so the new client's primary contact is filled in, not re-keyed.
          var cget = function (names) {
            for (var i = 0; i < names.length; i++) {
              var el = document.querySelector(names[i]);
              if (el && el.value && el.value.trim()) return el.value.trim();
            }
            return '';
          };
          var cN = cget(['#contact_name', '[name="contact_name"]', '[name="loc_contact[]"]']);
          var cE = cget(['#contact_email', '[name="contact_email"]']);
          var cM = cget(['#contact_mobile', '[name="contact_mobile"]', '[name="contact_phone"]']);
          if (cN) url += '&contact_name=' + encodeURIComponent(cN);
          if (cE) url += '&contact_email=' + encodeURIComponent(cE);
          if (cM) url += '&contact_mobile=' + encodeURIComponent(cM);
        }
        // Field #10 — open the add form as an in-page popup (iframe modal) rather
        // than a separate browser window. You never leave the call/quote form you
        // were filling, so nothing you typed is lost; on save the picker posts
        // {exaact:partner-added} to this page (window.parent) and the dropdown
        // selects it (see the message handler below). Falls back to a window only
        // if the modal helper is somehow unavailable (old cached script).
        var title = kind === 'vendor' ? 'Add vendor' : (kind === 'client' ? 'Add client' : 'Add');
        if (typeof openEmbed === 'function') {
          pending.embed = true;
          openEmbed(url, title);
        } else {
          win = window.open(url, 'exaactPartnerPicker', 'width=900,height=920,menubar=no,toolbar=no,scrollbars=yes');
          if (win) win.focus();
          else window.location.href = url;       // popups blocked → just navigate
        }
      });
    });

    window.addEventListener('message', function (ev) {
      if (ev.origin !== window.location.origin) return;
      var d = ev.data;
      if (!d || d.type !== 'exaact:partner-added') return;
      var id = d.id, name = d.name || ('#' + id);
      var aimed = (pending && pending.targets) ? pending.targets : [];
      aimed.forEach(function (s) { setSelectValue(s, id, name); });
      // Keep every other matching dropdown in sync, so the new record is also
      // pickable elsewhere (e.g. per-site vendor lists after adding at the top).
      var groups = [];
      if (d.roles && d.roles.vendor) groups.push('select[name="vendor_id"]', 'select.loc-vendor', 'select[name="loc_vendor[]"]');
      if (d.roles && d.roles.client) groups.push('#client_id', 'select[name="client_id"]', 'select[name="partner_id"]', '#client_sel');
      groups.forEach(function (gsel) {
        Array.prototype.forEach.call(document.querySelectorAll(gsel), function (s) {
          if (aimed.indexOf(s) >= 0) return;
          var has = false;
          Array.prototype.forEach.call(s.options, function (o) { if (o.value == id) has = true; });
          if (!has) { var op = document.createElement('option'); op.value = id; op.textContent = name; s.appendChild(op); }
        });
      });
      // Close the in-page popup (if that is how it was opened) WITHOUT reloading —
      // the host is a form in progress, so a reload would throw away what the user
      // has typed. The dropdown was already updated above, so there is nothing to
      // refresh. A separate window (fallback path) is simply closed.
      var wasEmbed = pending && pending.embed;
      pending = null;
      if (wasEmbed && typeof closeEmbed === 'function') { closeEmbed(false); }
      try { if (win && !win.closed) win.close(); } catch (e2) {}
    });
  }

  // ---- Quick-add ("+ Add new") modal on the New Call form ----
  function initQuickAdd() {
    var back = document.getElementById('qa_back');
    if (!back) return;
    var kind = '', targetId = '';
    var byId = function (id) { return document.getElementById(id); };
    function show(sel) { Array.prototype.forEach.call(document.querySelectorAll(sel), function (n) { n.style.display = 'block'; }); }
    function hideAll() { Array.prototype.forEach.call(document.querySelectorAll('.qa-field'), function (n) { n.style.display = 'none'; }); }
    // §b — the details a client or site cannot be worked against without. A site
    // is not invoiced and is rarely e-mailed, so it is asked for less.
    var CV_FIELDS = ['qa_gstin', 'qa_pan', 'qa_line1', 'qa_qcity', 'qa_state', 'qa_pname', 'qa_pmob', 'qa_pmail'];
    function open(k) {
      kind = k; hideAll(); byId('qa_err').style.display = 'none';
      byId('qa_name').value = '';
      CV_FIELDS.forEach(function (id) { if (byId(id)) byId(id).value = ''; });
      var titles = { client: 'Add Client', vendor: 'Add Vendor', office: 'Add Executing office', product: 'Add Product category', activity: 'Add Activity code', agency: 'Add Agency (sub-con / HR)' };
      byId('qa_title').textContent = titles[k] || 'Add';
      targetId = { client: 'client_sel', vendor: 'vendor_sel', office: 'exec_sel', product: 'product_sel', activity: 'activity_sel', agency: 'agency_sel' }[k];
      if (k === 'client' || k === 'vendor') {
        show('.qa-cv'); if (byId('qa_both')) byId('qa_both').checked = false;
        var isClient = (k === 'client');
        ['qa_req_addr', 'qa_req_city', 'qa_req_mail'].forEach(function (id) {
          if (byId(id)) byId(id).style.display = (id === 'qa_req_mail' && !isClient) ? 'none' : '';
        });
        if (byId('qa_cv_note')) byId('qa_cv_note').textContent = isClient
          ? 'A client is invoiced and visited, so the tax identity, an address and somebody to ring are required now — not later.'
          : 'The engineer travels to this site and reports to this person, so an address and a contact are required now.';
      }
      if (k === 'office') show('.qa-office');
      if (k === 'activity') show('.qa-activity');
      back.style.display = 'flex'; byId('qa_name').focus();
    }
    // The master screen reads the PAN and the state straight out of the GSTIN
    // as it is typed. Quick-add asked for the same GSTIN and then made people
    // work them out themselves, which is how a vendor ends up with no PAN.
    (function () {
      var g = byId('qa_gstin');
      if (!g) return;
      g.addEventListener('input', function () {
        var v = (g.value || '').toUpperCase().replace(/\s+/g, '');
        var pan = byId('qa_pan'), st = byId('qa_state');
        if (v.length >= 12 && pan) {
          var p = v.substring(2, 12);
          if (/^[A-Z]{5}[0-9]{4}[A-Z]$/.test(p)) pan.value = p;
        }
        if (v.length >= 2 && st) {
          var name = STATES[v.substring(0, 2)] || '';
          if (name) {
            st.value = name;
            // the searchable widget hides the real select, so tell it
            st.dispatchEvent(new Event('change', { bubbles: true }));
            var wrap = st.parentNode, box = wrap && wrap.querySelector('input');
            if (box) box.value = name;
          }
        }
      });
      g.addEventListener('blur', function () { g.value = (g.value || '').toUpperCase().replace(/\s+/g, ''); });
    })();
    function close() { back.style.display = 'none'; }
    Array.prototype.forEach.call(document.querySelectorAll('.addlink'), function (a) {
      // Client / vendor / sub-con / agency now open the real Directory form
      // (initPartnerPicker) instead of this cut-down modal.
      if (PARTNER_KIND_ROLE[a.getAttribute('data-qa')]) return;
      a.addEventListener('click', function (e) { e.preventDefault(); open(a.getAttribute('data-qa')); });
    });
    byId('qa_cancel').addEventListener('click', close);
    back.addEventListener('click', function (e) { if (e.target === back) close(); });
    byId('qa_save').addEventListener('click', function () {
      var name = byId('qa_name').value.trim();
      if (!name) { byId('qa_err').textContent = 'Enter a name.'; byId('qa_err').style.display = 'block'; return; }
      var k = kind;
      var body = new URLSearchParams(); body.append('name', name);
      // Posted without a form, so the token the server stamps into forms is not
      // here — it is read off the page instead. Without it the save is refused.
      var csrfMeta = document.querySelector('meta[name="csrf-token"]');
      if (csrfMeta) body.append('_csrf', csrfMeta.getAttribute('content') || '');
      if (k === 'client' || k === 'vendor') {
        var val = function (id) { return byId(id) ? byId(id).value.trim() : ''; };
        var isClient = (k === 'client') || (byId('qa_both') && byId('qa_both').checked);
        var need = [];
        if (isClient && !val('qa_gstin') && !val('qa_pan')) need.push('a GSTIN or a PAN');
        if (!val('qa_line1') && !val('qa_qcity')) need.push('an address');
        if (!val('qa_pname')) need.push('a contact person');
        if (!val('qa_pmob')) need.push('a mobile number');
        if (isClient && !val('qa_pmail')) need.push('an e-mail address');
        if (need.length) {
          byId('qa_err').textContent = 'Enter ' + (need.length === 1 ? need[0]
            : need.slice(0, -1).join(', ') + ' and ' + need[need.length - 1])
            + '. These are needed before the work can be sent out or billed.';
          byId('qa_err').style.display = 'block'; return;
        }
        CV_FIELDS.forEach(function (id) { body.append(id.replace('qa_', ''), val(id)); });
        if (byId('qa_both') && byId('qa_both').checked) k = 'both';
      }
      if (k === 'office') {
        body.append('code', byId('qa_code').value); body.append('city', byId('qa_city').value);
        body.append('coordinator_name', byId('qa_cname').value); body.append('coordinator_email', byId('qa_cemail').value);
        body.append('manager_name', byId('qa_mname').value); body.append('manager_email', byId('qa_memail').value);
      }
      if (k === 'activity') { var s = byId('sbu_sel'); if (!s || !s.value) { byId('qa_err').textContent = 'Pick a ' + SBU_WORD() + ' on the form first.'; byId('qa_err').style.display = 'block'; return; } body.append('sbu', s.value); }
      fetch('/quick-add?kind=' + encodeURIComponent(k), { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: body.toString() })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          if (!res.ok) { byId('qa_err').textContent = res.error || 'Could not add.'; byId('qa_err').style.display = 'block'; return; }
          // It may have found the company already on file and used that one. Say
          // so — silently picking a different record than the one just typed is
          // how people end up not trusting the box.
          if (res.note) { try { alert(res.note); } catch (e) {} }
          if (k === 'both') {
            setSelectValue(byId('client_sel'), res.id, res.label);
            setSelectValue(byId('vendor_sel'), res.id, res.label);
          } else if (k === 'activity') {
            // Register the new code into the business-unit → activity map, so it
            // survives a re-fill of the cascade (changing the unit and back). A
            // bare appended <option> was dropped the next time the list rebuilt,
            // which read as "pick a business unit first".
            var sbuSel = byId('sbu_sel');
            var code = sbuSel ? sbuSel.value : '';
            if (code && window.ACTIVITY) {
              if (!window.ACTIVITY[code]) window.ACTIVITY[code] = [];
              var dup = window.ACTIVITY[code].some(function (o) { return String(o.id) === String(res.id); });
              if (!dup) window.ACTIVITY[code].push({ id: res.id, label: res.label });
            }
            if (typeof window._activityFill === 'function') { window._activityFill(res.id); }
            else { var act = byId('activity_sel'); var op = document.createElement('option'); op.value = res.id; op.textContent = res.label; op.selected = true; act.appendChild(op); }
          } else {
            setSelectValue(byId(targetId), res.id, res.label);
          }
          close();
        })
        .catch(function () { byId('qa_err').textContent = 'Network error.'; byId('qa_err').style.display = 'block'; });
    });
  }

  // ---- Reporting frequency: show the "every N days" box only for Custom ----
  function initCustomFreq() {
    var sel = document.getElementById('freq_sel');
    var wrap = document.getElementById('custom_days_wrap');
    if (!sel || !wrap) return;
    function toggle() { wrap.style.display = sel.value === 'CUSTOM' ? '' : 'none'; }
    sel.addEventListener('change', toggle);
    toggle();
  }

  // ---- Narrow Type-of-inspection to the selected client's configured types ----
  function initClientInspection() {
    var client = document.getElementById('client_sel');
    var insp = document.getElementById('insp_sel');
    if (!client || !insp || !window.INSPTYPES) return;
    var all = window.INSPTYPES;
    function rebuild(codes) {
      var keep = insp.value;
      var use = (codes && codes.length) ? codes : Object.keys(all);
      insp.innerHTML = '<option value="">—</option>';
      use.forEach(function (c) {
        if (!all[c]) return;
        var op = document.createElement('option'); op.value = c; op.textContent = all[c];
        if (c === keep) op.selected = true;
        insp.appendChild(op);
      });
      // reflect into the searchable wrapper, if any
      if (insp.dataset.enh === '1' && insp.parentNode && insp.parentNode.className === 'ss-wrap') {
        var inpEl = insp.parentNode.querySelector('input.form-control');
        if (inpEl) inpEl.value = insp.options[insp.selectedIndex] ? insp.options[insp.selectedIndex].textContent : '';
      }
    }
    function load() {
      var id = client.value;
      if (!id) { rebuild(null); return; }
      fetch('/partner-meta?id=' + encodeURIComponent(id), {headers:{'X-Requested-With':'fetch'}})
        .then(function (r) { return r.json(); })
        .then(function (res) { rebuild(res.inspection_types || []); })
        .catch(function () { rebuild(null); });
    }
    client.addEventListener('change', load);
  }

  // ---- Inspector: skills checkboxes driven by the chosen trade ----
  function initTradeSkills() {
    var trade = document.getElementById('trade_sel');
    var box = document.getElementById('skills_box');
    if (!trade || !box || !window.SKILLS) return;
    var selected = window.SKILLS_SELECTED || [];
    function render() {
      var tid = trade.value;
      var list = (tid && window.SKILLS[tid]) ? window.SKILLS[tid] : [];
      if (!list.length) { box.innerHTML = '<span class="muted">' + (tid ? 'No skills under this trade yet — add them under Skill.' : 'Pick a trade to see its skills.') + '</span>'; return; }
      var html = '<div class="checkgrid">';
      list.forEach(function (s) {
        var on = selected.indexOf(s.id) !== -1 ? 'checked' : '';
        html += '<label class="chk"><input type="checkbox" name="skill_ids[]" value="' + s.id + '" ' + on + '> ' + s.label + '</label>';
      });
      html += '</div>';
      box.innerHTML = html;
    }
    trade.addEventListener('change', function () { selected = []; render(); });
    render();
  }

  // ---- Auto-fill Display name from Legal name (until user edits it) ----
  function initDisplayName() {
    var legal = document.querySelector('input[name="legal_name"]');
    var disp = document.querySelector('input[name="display_name"]');
    if (!legal || !disp) return;
    var touched = disp.value.trim() !== '';
    disp.addEventListener('input', function () { touched = true; });
    legal.addEventListener('input', function () { if (!touched) disp.value = legal.value; });
  }

  // ---- Make credit mandatory (visibly) when a call crosses offices ----------
  //
  //  This used to require the credit whenever ANY executing office was chosen —
  //  including when it was the same office that holds the contract, in which
  //  case there is no inter-office credit and the whole box is hidden. A
  //  required field inside a hidden container is the one thing a browser will
  //  neither submit nor complain about: the button goes dead, silently, and
  //  stays dead. That is what "Save inspection call is not working" was.
  function initForwardCredit() {
    var exec = document.getElementById('exec_sel');
    var ibo = document.getElementById('ibo_sel');
    var credit = document.querySelector('input[name="expected_credit"]');
    if (!exec || !credit) return;
    function sync() {
      var e = exec.value || '', m = ibo ? (ibo.value || '') : '';
      // exactly the condition that shows the box — one office doing its own
      // work owes itself nothing
      var on = e !== '' && e !== m;
      credit.required = on;
      var ff = credit.closest ? credit.closest('.ff') : null;
      var lbl = ff && ff.querySelector('label');
      if (lbl) {
        var star = lbl.querySelector('.req-star');
        if (on && !star) {
          var sp = document.createElement('span');
          sp.className = 'req-star'; sp.style.color = 'var(--bad)'; sp.textContent = ' ★ required';
          lbl.appendChild(sp);
        } else if (!on && star) star.remove();
      }
      credit.style.borderColor = on ? 'var(--warn)' : '';
    }
    exec.addEventListener('change', sync);
    if (ibo) ibo.addEventListener('change', sync);
    sync();
  }

  // ---- Save must never fail silently ---------------------------------------
  //
  //  A browser refuses to submit a form holding an invalid field, and tries to
  //  point at it. If that field is not on screen it cannot point at anything —
  //  so it refuses, says nothing, and the button appears dead. Every searchable
  //  dropdown in this app hides its real <select> behind a text box, so ANY
  //  required dropdown was one empty answer away from killing the whole form,
  //  with nothing on screen and nothing in the log to say why.
  //
  //  The previous attempt at this listened for the form's submit event and took
  //  the requirement off anything hidden. It could never have worked: the
  //  browser blocks BEFORE submit fires, so the listener never ran. That is the
  //  bug being fixed here, and it is why "Save is not working" came back.
  //
  //  So the browser's own checking is switched off entirely and done here
  //  instead, where it can be seen:
  //    · a field that is on screen and wrong  — rung in red, scrolled to, named
  //      in a message above the form. The form does not submit.
  //    · a field that is off screen           — let through to the server, which
  //      checks it anyway and answers with a message that opens the section it
  //      lives in. Better a clear refusal from the server than a dead button.
  //  Either way something happens when Save is pressed. That is the whole point.
  // DEF-SAL-002 — name a box by the words the person SEES next to it, never by its code
  // (waiver_reason, l_qty[], confirm, make). In a table, "Qty on line 2" is the column
  // heading plus the row. Only as a last resort is the code turned into plain words.
  function cleanText(n) {
    var c = n.cloneNode(true);
    Array.prototype.forEach.call(c.querySelectorAll('a, button, .muted, small, input, select, textarea'), function (x) {
      x.parentNode.removeChild(x);
    });
    return c.textContent.replace(/\s+/g, ' ').trim().replace(/[\s*:—-]+$/, '');
  }
  function fieldLabel(el) {
    var t = '';
    if (el.id) { try { var lf = document.querySelector('label[for="' + el.id.replace(/"/g, '\\"') + '"]'); if (lf) t = cleanText(lf); } catch (e) {} }
    if (!t && el.type === 'radio') {
      var grp = el.closest ? el.closest('fieldset, .ff, .radio-group, .ff-check') : null;
      var lg = null;
      if (grp) { lg = grp.querySelector('legend'); if (!lg) Array.prototype.some.call(grp.querySelectorAll('label'), function (l) { if (!l.querySelector('input')) { lg = l; return true; } return false; }); }
      if (lg) t = cleanText(lg);
    }
    if (!t) { var ff = el.closest ? el.closest('.ff') : null; var lab = ff ? ff.querySelector('label') : null; if (lab) t = cleanText(lab); }
    if (!t) { var wrap = el.closest ? el.closest('label') : null; if (wrap) t = cleanText(wrap); }
    if (!t) t = (el.getAttribute('aria-label') || el.getAttribute('title') || '').trim();
    var td = el.closest ? el.closest('td') : null, tr = td ? td.parentNode : null, table = tr ? tr.closest('table') : null;
    if (td && table) {
      if (!t) {
        var idx = Array.prototype.indexOf.call(tr.children, td);
        var head = table.querySelector('thead tr');
        var th = head && head.children[idx] ? cleanText(head.children[idx]) : '';
        if (th) t = th;
      }
      var body = tr.parentNode, rows = Array.prototype.filter.call(body.children, function (r) { return r.tagName === 'TR'; });
      var n = rows.indexOf(tr) + 1;
      if (t && n > 0 && table.querySelector('thead') && !/ on line \d+$/.test(t)) t += ' on line ' + n;   // a list of lines: say which line
    }
    if (!t) t = (el.getAttribute('placeholder') || '').trim();
    if (!t && el.name) {
      t = el.name.replace(/\[\]$/, '').replace(/\[.*?\]/g, '').replace(/^l_/, '').replace(/_/g, ' ').trim();
      t = t ? t.charAt(0).toUpperCase() + t.slice(1) : '';
    }
    return t || 'a box';
  }
  // Word the refusal from the browser's own reason, not always "still needs filling in".
  function problemOf(el) {
    var v = el.validity || {}, nm = fieldLabel(el);
    // A box may say in its own words what is missing (data-msg), e.g. a confirmation tick.
    if (el.getAttribute && el.getAttribute('data-msg') && (v.valueMissing || v.customError)) return el.getAttribute('data-msg').replace(/[.\s]+$/, '');
    var nice = function (x) { return /^\d{4}-\d{2}-\d{2}$/.test(x) ? new Date(x + 'T00:00:00').toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }) : x; };
    if (v.valueMissing) return (el.type === 'radio' || el.tagName === 'SELECT') ? nm + ' needs a choice' : (el.type === 'checkbox' ? nm + ' needs ticking' : nm + ' still needs filling in');
    if (v.rangeUnderflow) return nm + ' cannot be ' + (el.type === 'date' ? 'before ' : 'below ') + nice(el.min);
    if (v.rangeOverflow) return nm + ' cannot be ' + (el.type === 'date' ? 'after ' : 'above ') + nice(el.max);
    if (v.badInput) return nm + ' must be a number';
    if (v.typeMismatch) return nm + (el.type === 'email' ? ' is not an e-mail address' : (el.type === 'url' ? ' is not a web address' : ' is not in the right form'));
    if (v.patternMismatch) return nm + ' is not in the right form' + (el.title ? ' (' + el.title + ')' : '');
    if (v.tooShort) return nm + ' is too short (at least ' + el.minLength + ' characters)';
    if (v.tooLong) return nm + ' is too long (at most ' + el.maxLength + ' characters)';
    if (v.stepMismatch) return nm + ' must be in steps of ' + el.step;
    if (v.customError && el.validationMessage) return nm + ': ' + el.validationMessage;
    return nm + ' is not right yet';
  }
  function onScreen(el) {
    return !!(el && (el.offsetWidth || el.offsetHeight || (el.getClientRects && el.getClientRects().length)));
  }
  // What the person actually sees for this control. A searchable dropdown is a
  // hidden <select> with a visible text box next to it; marking the select in
  // red would mark nothing.
  function shownAs(el) {
    if (onScreen(el)) return el;
    var wrap = el.closest ? el.closest('.ss-wrap') : null;
    var box = wrap ? wrap.querySelector('input') : null;
    return (box && onScreen(box)) ? box : null;
  }
  function clearMarks(f) {
    Array.prototype.forEach.call(f.querySelectorAll('.field-bad'), function (n) { n.classList.remove('field-bad'); });
    Array.prototype.forEach.call(f.querySelectorAll('.ff-bad'), function (n) { n.classList.remove('ff-bad'); });
    var old = f.querySelector('.guard-msg');
    if (old && old.parentNode) old.parentNode.removeChild(old);
  }
  function showProblems(f, bad) {
    // One message per box: a group of radio buttons (or same-named boxes) is ONE question.
    var seen = {}, names = [];
    bad.forEach(function (b) {
      var key = (b.el.type === 'radio' && b.el.name) ? 'r:' + b.el.name : null;
      if (key && seen[key]) return; if (key) seen[key] = 1;
      var p = problemOf(b.el); if (names.indexOf(p) < 0) names.push(p);
    });
    var box = document.createElement('div');
    box.className = 'msg msg-error guard-msg';
    box.setAttribute('role', 'alert');
    box.textContent = names.length === 1
      ? 'Nothing has been saved — ' + names[0] + '.'
      : 'Nothing has been saved — ' + names.length + ' boxes need attention: ' + names.join('; ') + '.';
    f.insertBefore(box, f.firstChild);
    bad.forEach(function (b) {
      b.mark.classList.add('field-bad');
      var ff = b.mark.closest ? b.mark.closest('.ff') : null;
      if (ff) ff.classList.add('ff-bad');
      var clear = function () {
        b.mark.classList.remove('field-bad');
        if (ff) ff.classList.remove('ff-bad');
      };
      b.mark.addEventListener('input', clear);
      b.mark.addEventListener('change', clear);
      b.el.addEventListener('change', clear);
    });
    //  Several boxes on several panels can fail at once, and the guard opened
    //  each one's panel as it went — so the LAST would be in front while the
    //  message names the first. Re-reveal the first, BEFORE scrolling, so the
    //  panel change cannot shift the page out from under the scroll.
    revealField(bad[0].el);
    box.scrollIntoView({ behavior: 'smooth', block: 'center' });
    var first = bad[0].mark;
    setTimeout(function () { try { first.focus({ preventScroll: true }); } catch (e) { first.focus(); } }, 350);
  }
  function initFormGuard() {
    Array.prototype.forEach.call(document.querySelectorAll('form'), function (f) {
      if (f.dataset.guard === '1') return;
      f.dataset.guard = '1';
      // The browser must never make this decision, because it cannot always
      // show its reasons.
      f.noValidate = true;
      f.addEventListener('submit', function (e) {
        clearMarks(f);
        var bad = [];
        Array.prototype.forEach.call(f.elements, function (el) {
          if (el.disabled || el.type === 'hidden' || el.type === 'submit'
              || el.type === 'button' || el.type === 'reset') return;
          //  The checkValidity() call on the next line is what brings a failing
          //  box back on screen, and it is deliberate. Calling it FIRES the
          //  element's own 'invalid' event, which revealField() listens for
          //  (see initTabValidation) — so by the time shownAs() runs, the box's
          //  fold has been opened and its panel brought to the front. Do not
          //  "tidy" this into a cached validity flag: that would stop the event
          //  firing, and a box that is folded away or on another panel would go
          //  back to being posted blind for the server to refuse. A mutation
          //  test proved an explicit revealField(el) here is redundant, so it
          //  is not repeated.
          if (!el.checkValidity || el.checkValidity()) return;
          var mark = shownAs(el);
          if (!mark) return;                 // genuinely unreachable: the server judges it
          bad.push({ el: el, mark: mark });
        });
        if (!bad.length) return;             // let it save
        e.preventDefault();
        // Stop the one-shot-ticket handler too, or it greys the button and
        // writes "Saving…" over a form that is not going anywhere.
        e.stopImmediatePropagation();
        showProblems(f, bad);
      });
    });
  }

  // ---- The shape of the engagement decides which boxes exist ---------------
  //
  //  Five shapes, and each needs different answers. A single-day call needs one
  //  date; a continuous one needs a number of days; multiple dates need the
  //  dates themselves. Showing all of it at once is what made this screen
  //  unreadable, so everything not belonging to the chosen shape is taken off
  //  the page — not merely greyed, taken off, so it cannot be filled in by
  //  accident and cannot block the save.
  //
  //  The dates, the end date and the working-day arithmetic are NOT worked out
  //  here. They are asked of the server, because Sundays and each branch's own
  //  public holidays are its rules, and a second copy of a rule in JavaScript is
  //  a second rule that will drift.
  var PAT_N_LABEL = {
    PER_WEEK: 'Visits each week',
    EVERY_N: 'Every how many days?',
    WEEKDAYS: '', FORTNIGHT: '', MONTHLY_1: '',
  };
  var ENG_HINT = {
    SINGLE: 'One visit, on one day.',
    CONTINUOUS: 'The engineer is there day after day — say how many working days.',
    MULTIPLE: 'The client names the days. It runs from the earliest to the latest.',
    PATTERN: 'Worked out from how it repeats and the date it runs until.',
    MONTHLY: 'A posting at the works, on a man-month basis.',
  };
  function initEngagement() {
    var sel = document.getElementById('eng_sel');
    if (!sel) return;
    var out = document.getElementById('sched_out');
    var hint = document.getElementById('eng_hint');
    var form = sel.form;

    function applyShape() {
      var t = sel.value || 'SINGLE';
      Array.prototype.forEach.call(document.querySelectorAll('.eng-box'), function (b) {
        var mine = (b.getAttribute('data-for') || '').split(',').indexOf(t) >= 0;
        b.style.display = mine ? '' : 'none';
        // Out of sight means out of the form: a box for a shape nobody chose
        // must not be posted and must never hold up a save.
        Array.prototype.forEach.call(b.querySelectorAll('input, select'), function (el) {
          el.disabled = !mine;
        });
      });
      if (hint) hint.textContent = ENG_HINT[t] || '';
      // Within a pattern, only some kinds need a number.
      var pk = document.getElementById('pattern_kind');
      if (pk) {
        var lab = PAT_N_LABEL[pk.value] || '';
        var nBox = document.getElementById('pat_n_box');
        var wdBox = document.getElementById('pat_wd_box');
        if (nBox) {
          nBox.style.display = (t === 'PATTERN' && lab) ? '' : 'none';
          var n = document.getElementById('pattern_n'); if (n) n.disabled = !(t === 'PATTERN' && lab);
          var nl = document.getElementById('pat_n_label'); if (nl && lab) nl.textContent = lab;
        }
        if (wdBox) {
          var wantWd = (t === 'PATTERN' && pk.value === 'WEEKDAYS');
          wdBox.style.display = wantWd ? '' : 'none';
          Array.prototype.forEach.call(wdBox.querySelectorAll('input'), function (el) { el.disabled = !wantWd; });
        }
      }
    }

    var timer = null;
    //  Owner, 4 Dec 2026: the Sundays / holidays ticked to be worked. Kept here (seeded from
    //  the saved record) so a tick survives every refresh of the panel, and can be unticked.
    var forcedSet = {};
    ((out && out.getAttribute('data-forced')) || '').split(',').forEach(function (f) { f = f.trim(); if (f) forcedSet[f] = 1; });
    function preview() {
      if (!out) return;
      var t = sel.value || 'SINGLE';
      var start = (document.getElementById('req_date') || document.getElementById('sched_date') || {}).value || '';
      var body = new URLSearchParams();
      body.set('engagement_type', t);
      body.set('start', start);
      body.set('days_count', (document.getElementById('days_count') || {}).value || '');
      body.set('months_count', (document.getElementById('months_count') || {}).value || '');
      body.set('pattern_kind', (document.getElementById('pattern_kind') || {}).value || '');
      body.set('pattern_n', (document.getElementById('pattern_n') || {}).value || '');
      body.set('schedule_end_date', (document.getElementById('schedule_end_date') || {}).value || '');
      var off = document.getElementById('exec_sel') || document.querySelector('[name=executing_office_id]');
      if (off && off.value) body.set('office', off.value);
      Array.prototype.forEach.call(document.querySelectorAll('[name="schedule_weekdays[]"]:checked'), function (c) {
        body.append('schedule_weekdays[]', c.value);
      });
      Array.prototype.forEach.call(document.querySelectorAll('[name="inspection_dates[]"]'), function (d) {
        if (d.value) body.append('inspection_dates[]', d.value);
      });
      var insp = document.getElementById('insp_pick') || document.querySelector('[name=inspector_id]');
      if (insp && insp.value) body.set('inspector', insp.value);
      var cli = document.getElementById('client_sel') || document.querySelector('[name=client_id]');
      if (cli && cli.value) body.set('client', cli.value);
      var mb = document.querySelector('[name=manmonth_basis]');
      if (mb && mb.value) body.set('manmonth_basis', mb.value);
      var md = document.querySelector('[name=manmonth_min_days]');
      if (md && md.value) body.set('manmonth_min_days', md.value);
      // Days the coordinator has decided to work despite the calendar.
      Array.prototype.forEach.call(document.querySelectorAll('.forceday'), function (c) {
        if (c.checked) forcedSet[c.value] = 1; else delete forcedSet[c.value];
      });
      Object.keys(forcedSet).forEach(function (f) { body.append('force_dates[]', f); });
      var jobId = (document.querySelector('[name=_job_id]') || {}).value;
      if (jobId) body.set('job', jobId);
      var jf = document.getElementById('jobform');
      if (jf && jf.getAttribute('data-call')) body.set('call', jf.getAttribute('data-call'));
      // Owner, 29 Nov 2026 — the hours a day this deputation takes (blank = the whole day).
      var dh = document.getElementById('day_hours');
      if (dh && dh.value) body.set('day_hours', dh.value);
      // Owner, 4 Dec 2026 — the shift: never day and night on one date, never a day after a night.
      var shf = document.querySelector('input[name=shift]:checked');
      if (shf) body.set('shift', shf.value);
      // AL-10 (a): free / busy for every suggested engineer on these dates.
      Array.prototype.forEach.call(document.querySelectorAll('.sugg-chip[data-insp]'), function (c) { body.append('cands[]', c.getAttribute('data-insp')); });
      // Every POST carries the one-per-session ticket; without it the request is
      // turned away as a forgery and the panel simply never appears.
      var tok = document.querySelector('input[name=_csrf]');
      if (tok) body.set('_csrf', tok.value);

      fetch('/sched-preview', { method: 'POST', body: body })
        .then(function (r) { return r.json(); })
        .then(function (d) { render(d); try { document.dispatchEvent(new CustomEvent('sched:preview', { detail: d })); } catch (e) {} })
        .catch(function () {});
    }
    function render(d) {
      if (!d || !d.count) {
        out.style.display = 'none';
        window.__schedCount = 0; window.__schedWord = ''; window.__schedDays = 0; window.__schedMM = 0; window.__schedType = '';
        if (window.__recalcBillable) window.__recalcBillable();
        if (window.__recalcJobPrice) window.__recalcJobPrice();
        return;
      }
      out.style.display = '';
      out.className = 'msg ' + (d.clashes ? 'msg-warning' : 'msg-success');
      var bits = ['<strong>' + d.label + '</strong> — '];
      if (d.count === 1) bits.push(d.startPretty + '.');
      else bits.push(d.startPretty + ' to <strong>' + d.endPretty + '</strong>, ' + d.count + ' inspection day(s). ');
      if (d.note) bits.push('<span class="muted">' + d.note + '.</span>');
      if (d.days && d.days.length && d.count <= 40) {
        bits.push('<div style="margin-top:6px;display:flex;gap:6px;flex-wrap:wrap">');
        d.days.forEach(function (x) {
          var cls = !x.free ? 'p-bad' : 'p-ok';
          var t = x.weekday + ' ' + x.pretty + (x.busy ? ' — ' + x.busy : (x.booked ? ' — ' + x.booked : ''));
          bits.push('<span class="pill ' + cls + '">' + t + '</span>');
        });
        bits.push('</div>');
      }
      if (d.clashes) {
        bits.push('<div style="margin-top:6px"><strong>' + d.clashes +
          ' date(s) clash with what that engineer is already doing.</strong> ');
        var alts = [];
        (d.days || []).forEach(function (x) {
          if (x.free || !x.alternatives || !x.alternatives.length) return;
          alts.push(x.pretty + ': ' + x.alternatives.map(function (a) { return a.name + (a.elig_label ? ' (' + a.elig_label + ')' : ''); }).join(', '));
        });
        bits.push(alts.length ? 'Free instead — ' + alts.join('; ') + '.' : 'Nobody else in this branch is free either.');
        bits.push('</div>');
      }
      // A posting is billed in man-months, and how many are claimable is not
      // the number of months on the calendar. Show the working.
      if (d.type === 'MONTHLY' && d.manmonths && d.manmonths.length) {
        var mm = ['<table class="grid" style="margin-top:8px"><tr><th>Month</th>'
          + '<th style="text-align:right">Working days</th><th style="text-align:right">Man-months</th></tr>'];
        d.manmonths.forEach(function (m) {
          mm.push('<tr><td>' + m.label + '</td><td style="text-align:right">' + m.working_days + '</td>'
            + '<td style="text-align:right"><strong>' + m.units.toFixed(2) + '</strong>'
            + (m.short ? ' <span class="pill p-warn">short — pro-rata</span>' : '') + '</td></tr>');
        });
        mm.push('<tr><td colspan="2" style="text-align:right"><strong>Claimable</strong></td>'
          + '<td style="text-align:right"><strong>' + Number(d.claimable).toFixed(2) + '</strong></td></tr></table>');
        mm.push('<div class="muted" style="margin-top:4px">'
          + (d.basis === 'MIN_DAYS'
              ? 'A man-month here is a minimum of ' + d.minDays + ' working days: below that it is pro-rata, above it is still one.'
              : 'A man-month here is the calendar month, whatever the working days come to.')
          + ' Taken from ' + (d.basisFrom || 'the default') + '.</div>');
        bits.push(mm.join(''));
      }
      // Sundays and holidays inside the run. The engagement steps over them on
      // its own; ticking one puts it back, which is the coordinator's call and
      // nobody else's.
      if (d.skipped && d.skipped.length) {
        var sk = ['<div style="margin-top:8px"><strong>Sundays &amp; holidays in this run</strong> '
          + '<span class="muted">— tick any day the ' + (window.__engineerWord || 'engineer')
          + ' will work anyway (the end date moves back); untick it to step over it again.</span>'
          + '<div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:4px">'];
        d.skipped.forEach(function (x) {
          sk.push('<label class="ff-check"><input type="checkbox" class="forceday" name="force_dates[]" value="'
            + x.date + '"' + (x.forced ? ' checked' : '') + '> ' + x.weekday + ' ' + x.pretty + ' <span class="muted">(' + x.why
            + (x.forced ? ' — will work' : '') + ')</span></label>');
        });
        sk.push('</div></div>');
        bits.push(sk.join(''));
      }
      // The panel is drawn, so its tick boxes now speak for the Sundays / holidays to work.
      bits.push('<input type="hidden" name="force_dates_seen" value="1">');
      out.innerHTML = bits.join('');
      // What this engagement comes to in billable units, published for the
      // pricing box. A run of six days is six man-days; a posting is however
      // many man-months are actually claimable, which is not the same as the
      // number of months deputed.
      //  CR-02 (owner, 3 Dec 2026): both counts, so each price takes its own unit — the
      //  working days for a man-day price, the man-months for a man-month price.
      window.__schedDays = d.count || 0;
      // Owner, 4 Dec 2026 — the days at their night / Sunday / holiday multipliers (0 = none special).
      window.__spW = Number(d.spW) || 0; window.__spWc = Number(d.spWc) || 0;
      window.__schedMM = Number(d.mmUnits) || 0;
      window.__schedMMDays = Number(d.mmDays) || 0;
      window.__schedType = d.type || '';
      if (d.type === 'MONTHLY' && typeof d.claimable === 'number' && d.claimable > 0) {
        window.__schedCount = d.claimable;
        window.__schedWord = 'claimable man-months';
      } else if (d.count > 0) {
        window.__schedCount = d.count;
        window.__schedWord = 'counted from the ' + d.count + ' inspection day(s)';
      } else {
        window.__schedCount = 0;
        window.__schedWord = '';
      }
      if (window.__recalcBillable) window.__recalcBillable();
      if (window.__recalcJobPrice) window.__recalcJobPrice();
      // Anything already forced stays ticked when the panel is redrawn.
      (d.forced || []).forEach(function (f) {
        var c = out.querySelector('.forceday[value="' + f + '"]');
        if (c) c.checked = true;
      });
      Array.prototype.forEach.call(out.querySelectorAll('.forceday'), function (c) {
        c.addEventListener('change', later);
      });
      perVisit(d);
    }
    // A run of named dates may be covered by more than one engineer — the
    // client asked for the 1st, 5th and 12th, and whoever is free takes each.
    // Only on the allocate screen, where there is somebody to choose from.
    function perVisit(d) {
      var host = document.getElementById('visit_rows');
      var pick = document.getElementById('insp_pick');
      if (!host || !pick) return;
      var wants = (d.type === 'MULTIPLE' || d.type === 'PATTERN' || d.type === 'CONTINUOUS')
                  && d.days && d.days.length > 1 && d.days.length <= 40;
      host.style.display = wants ? '' : 'none';
      if (!wants) { host.innerHTML = ''; return; }
      var chosen = {};
      Array.prototype.forEach.call(host.querySelectorAll('select'), function (s) {
        chosen[s.getAttribute('data-date')] = s.value;
      });
      var rows = ['<div class="ff ff-wide" style="margin:0"><label>Who goes on each day '
        + '<span class="muted">— leave as is to send the same engineer</span></label></div>'
        + '<table class="grid"><tr><th>Date</th><th>Engineer</th><th></th></tr>'];
      d.days.forEach(function (x) {
        var opts = '';
        Array.prototype.forEach.call(pick.options, function (o) {
          var sel = String(chosen[x.date] || pick.value) === String(o.value) ? ' selected' : '';
          opts += '<option value="' + o.value + '"' + sel + '>' + o.textContent.trim() + '</option>';
        });
        var note = !x.working ? '<span class="pill p-mut">' + x.why + '</span>'
                 : (x.busy ? '<span class="pill p-bad">' + x.busy + '</span>'
                           : '<span class="pill p-ok">free</span>');
        rows.push('<tr><td>' + x.weekday + ' ' + x.pretty + '</td>'
          + '<td><select class="form-control" data-date="' + x.date
          + '" name="visit_inspector[' + x.date + ']">' + opts + '</select></td>'
          + '<td>' + note + '</td></tr>');
      });
      rows.push('</table>');
      host.innerHTML = rows.join('');
    }
    function later() { clearTimeout(timer); timer = setTimeout(preview, 250); }

    sel.addEventListener('change', function () { applyShape(); later(); });
    if (form) {
      form.addEventListener('change', later);
      form.addEventListener('input', later);
    }
    var pk = document.getElementById('pattern_kind');
    if (pk) pk.addEventListener('change', applyShape);

    // "+ Add another date" — one more line, not a wall of empty boxes.
    var add = document.getElementById('adddate_call') || document.getElementById('adddate');
    var boxEl = document.getElementById('datebox');
    if (add && boxEl) {
      add.addEventListener('click', function () {
        var n = boxEl.querySelectorAll('.dateline').length + 1;
        var wrap = document.createElement('div');
        wrap.className = 'ff dateline';
        wrap.style.maxWidth = '280px';
        wrap.innerHTML = '<label>Date ' + n + '</label>'
          + '<input class="form-control" type="date" name="inspection_dates[]">';
        boxEl.appendChild(wrap);
        wrap.querySelector('input').focus();
      });
    }
    applyShape();
    later();
  }

  // ---- The deputation's value follows its man-days ------------------------
  //
  //  The man-days ARE the quantity. Entering six of them and watching the money
  //  sit at one day's rate is how a deputation gets invoiced short — the value
  //  was carried over from the call once, when the call was still a single day,
  //  and then never followed anything. Rate × man-days, live, and still typed
  //  over when this one is billed some other way.
  function initJobPrice() {
    var rate = document.getElementById('j_rate'),
        md   = document.getElementById('j_mandays'),
        inv  = document.getElementById('j_invoice'),
        auto = document.getElementById('j_invoice_auto'),
        note = document.getElementById('inv_note'),
        mdNote = document.getElementById('md_note');
    if (!md || !inv) return;
    var touched = auto ? auto.value === '0' : false;
    inv.addEventListener('input', function () {
      touched = true; if (auto) auto.value = '0';
      if (note) note.textContent = 'Typed by hand — it will be saved exactly as entered.';
    });
    // Man-days of 0 means "count them from the dates", and the schedule knows
    // how many that is.
    // Owner, 29 Nov 2026 — a half man-day deputation counts each day as 0.5.
    var dUnit = document.getElementById('day_unit'), dHrs = document.getElementById('day_hours');
    var unitTouched = false;
    function factor() { return (dUnit && dUnit.value === 'HALF') ? 0.5 : 1; }
    // The half man-day price from the quotation / client order (owner, 29 Nov 2026).
    function halfRate() { return dUnit ? parseFloat(dUnit.getAttribute('data-half-rate') || '0') : 0; }
    function days() {
      var typed = parseFloat(md.value || '0');
      if (typed > 0) return typed;
      //  CR-02 (owner, 3 Dec 2026): the man-days are the WORKING DAYS — a three-month posting
      //  is its 78 days, never "3" (the man-months it comes to are counted separately).
      var n = (typeof window.__schedDays === 'number' && window.__schedDays > 0) ? window.__schedDays : 1;
      return n * factor();
    }
    //  The man-months these dates come to: claimable on a posting; otherwise the man-days ÷ the
    //  days of a man-month in force (answer 2 B). Typed man-days are converted the same way.
    function months() {
      var typed = parseFloat(md.value || '0'), per = window.__schedMMDays || 26;
      if (typed > 0) return Math.round(typed / per * 10000) / 10000;
      return window.__schedMM > 0 ? window.__schedMM : Math.round(days() / per * 10000) / 10000;
    }
    function basisCode() { return rate ? (rate.getAttribute('data-basis-code') || '') : ''; }
    //  The client price is counted in its own unit: per man-month × man-months, else × man-days.
    //  Owner, 4 Dec 2026: on a per-day price each night / Sunday / holiday counts at its multiplier.
    function wDays(side) {
      if (parseFloat(md.value || '0') > 0) return days();
      var w = side === 'credit' ? window.__spWc : window.__spW;
      return (typeof w === 'number' && w > 0) ? Math.round(w * factor() * 10000) / 10000 : days();
    }
    function units() { return basisCode() === 'MANMONTH' ? months() : wDays('client'); }
    if (dUnit) dUnit.addEventListener('change', function () { unitTouched = true; recalc(); creditRecalc(); });
    // Owner, 2 Dec 2026: hours only plan the engineer's day (several calls in one day) —
    // they never change full / half man-day billing. That is chosen, not worked out.
    if (dHrs && dUnit) dHrs.addEventListener('input', function () { recalc(); creditRecalc(); });
    function recalc() {
      var d = days();
      if (mdNote) mdNote.textContent = parseFloat(md.value || '0') > 0
        ? '' : 'Counted from the dates — ' + d + ' man-day(s)' + (factor() < 1 ? ' (half man-days)' : '') + '.';
      var r = parseFloat(rate ? rate.value || '0' : '0');
      if (touched) return;
      if (!(r > 0) && !(factor() < 1 && halfRate() > 0)) {
        if (note) note.textContent = 'No unit rate on the ' + (window.__callWord || 'call') + ' — enter the value by hand.';
        return;
      }
      var hr = halfRate();
      if (factor() < 1 && hr > 0) {
        var hd = Math.round(wDays('client') / 0.5 * 100) / 100;
        inv.value = (Math.round(hr * hd * 100) / 100).toFixed(2);
        if (note) note.textContent = hr.toLocaleString() + ' per half man-day × ' + hd + ' = ' + inv.value
                                   + '. Type over it if this one is billed differently.';
        return;
      }
      var u = units();
      inv.value = (Math.round(r * u * 100) / 100).toFixed(2);
      var basis = (rate.getAttribute('data-basis') || 'unit').toLowerCase();
      if (note) note.textContent = r.toLocaleString() + ' per ' + basis + ' × ' + u + ' = ' + inv.value
                                 + (basisCode() !== 'MANMONTH' && window.__spW > 0 ? ' (nights / Sundays / holidays at their rates)' : '')
                                 + '. Type over it if this one is billed differently.';
    }
    // ---- the credit, priced the same way, and then the revenue -------------
    var cRate = document.getElementById('j_credit_rate'),
        cTot  = document.getElementById('j_credit'),
        cAuto = document.getElementById('j_credit_auto'),
        cNote = document.getElementById('j_credit_note'),
        revBox = document.getElementById('j_rev'),
        isCross = (document.getElementById('j_is_cross') || {}).value === '1';
    var cTouched = cAuto ? cAuto.value === '0' : false;
    //  CR-02 (owner, 3 Dec 2026): the credit per man-day × the man-days, or per man-month × the
    //  man-months, as the credit type says; typed over only with the reason why (answer 1 B).
    var cType = document.getElementById('j_credit_type'), cLab = document.getElementById('j_credit_rate_lab'),
        cWhyFf = document.getElementById('j_credit_reason_ff'), cWhy = document.getElementById('j_credit_reason'),
        cReset = document.getElementById('j_credit_reset');
    var labBase = cLab ? cLab.textContent.replace(/^Credit per man-day/, '') : '';
    function cKind() { var t = cType ? cType.value : ''; return t === '' ? 'MANDAY' : t; }
    function cPerUnit() { var k = cKind(); return k === 'MANDAY' || k === 'MANMONTH'; }
    function cUnits() { return cKind() === 'MANMONTH' ? months() : wDays('credit'); }
    var cLast = cKind();
    //  CR-03 — a credit agreed on the call is locked: always the agreed rate × the days.
    if (cTot && cTot.dataset.locked === '1') { cTouched = false; if (cAuto) cAuto.value = '1'; }
    if (cType) cType.addEventListener('change', function () {
      if (cKind() !== cLast) { if (cRate) cRate.value = ''; cTouched = false; if (cAuto) cAuto.value = '1'; if (cTot) cTot.value = ''; if (cWhy) cWhy.value = ''; }
      cLast = cKind(); creditRecalc();
    });
    if (cTot) cTot.addEventListener('input', function () {
      cTouched = true; if (cAuto) cAuto.value = '0';
      creditRecalc();
    });
    if (cReset) cReset.addEventListener('click', function (e) { e.preventDefault(); cTouched = false; if (cAuto) cAuto.value = '1'; if (cWhy) cWhy.value = ''; creditRecalc(); });
    function creditRecalc() {
      if (!cTot || !cRate) return;
      var month = cKind() === 'MANMONTH', u = cUnits(), r = parseFloat(cRate.value || '0');
      if (cLab) cLab.textContent = 'Credit per ' + (month ? 'man-month' : 'man-day') + labBase;
      var worked = Math.round(r * u * 100) / 100, why = false, w = month ? ' man-month(s)' : ' man-day(s)';
      if (!cPerUnit()) { if (cNote && cTouched) cNote.textContent = 'Typed by hand — saved exactly as entered.'; }
      else if (!cTouched && r > 0) {
        cTot.value = worked.toFixed(2);
        if (cNote) cNote.textContent = r.toLocaleString() + ' per' + (month ? ' man-month' : ' man-day') + ' × ' + u + ' = ' + cTot.value
          + '. Type over it if this one is credited differently.';
      } else if (cTouched && r > 0) {
        why = Math.abs(parseFloat(cTot.value || '0') - worked) >= 0.005;
        if (cNote) cNote.textContent = why ? 'Typed over — worked out it is ' + r.toLocaleString() + ' × ' + u + w + ' = ' + worked.toLocaleString() + '. Say why below.'
          : 'Same as the worked-out figure.';
      }
      if (cWhyFf) cWhyFf.hidden = !why;
      if (cWhy) cWhy.required = why;
      revenue();
    }
    // Invoice − credit. The one figure a branch is judged on; the box is only
    // on the page for somebody allowed to see it.
    function revenue() {
      if (!revBox) return;
      var inv = parseFloat(inv0() || '0');
      var cred = isCross ? (parseFloat(cTot ? cTot.value || '0' : '0') || 0) : 0;
      if (!(inv > 0)) { revBox.style.display = 'none'; return; }
      var rev = Math.round((inv - cred) * 100) / 100;
      var money = function (v) { return v.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
      revBox.style.display = '';
      revBox.className = 'msg ' + (rev < 0 ? 'msg-error' : 'msg-success');
      revBox.innerHTML = isCross
        ? '<strong>Revenue to the ' + (window.__officeWord || 'office') + ' holding the order: ' + money(rev) + '</strong>'
          + ' <span class="muted">— total invoice ' + money(inv) + ' less the ' + money(cred)
          + ' credited across. The executing ' + (window.__officeWord || 'office') + ' books the '
          + money(cred) + '; the two add back to the invoice.</span>'
          + (rev < 0 ? '<div><strong>The credit is more than the invoice.</strong> Check both figures.</div>' : '')
        : '<strong>Revenue: ' + money(rev) + '</strong>'
          + ' <span class="muted">— one ' + (window.__officeWord || 'office') + ' holds the order and does the work,'
          + ' so the whole invoice value is its revenue.</span>';
    }
    function inv0() { return inv ? inv.value : '0'; }
    if (cRate) cRate.addEventListener('input', creditRecalc);
    if (inv) inv.addEventListener('input', revenue);

    var baseRecalc = recalc;
    recalc = function () { baseRecalc(); creditRecalc(); };

    md.addEventListener('input', recalc);
    md.addEventListener('change', recalc);
    // The schedule preview changes the day count when man-days is left at 0.
    document.addEventListener('sched:updated', recalc);
    window.__recalcJobPrice = recalc;
    recalc();
  }

  // ---- "Other (add new)…" on a dropdown reveals a text box ----
  function initOtherNew() {
    Array.prototype.forEach.call(document.querySelectorAll('input[data-newfor]'), function (inp) {
      var sel = document.querySelector('[name="' + inp.getAttribute('data-newfor') + '"]');
      if (!sel) return;
      function sync() { inp.style.display = (sel.value === '__new__') ? 'block' : 'none'; if (sel.value !== '__new__') inp.value = ''; }
      sel.addEventListener('change', sync); sync();
    });
  }

  // ---- Sub-contractor ⇒ also a Vendor (manpower supplier) ----
  function initSubconVendor() {
    var sc = document.getElementById('is_subcon');
    var ven = document.getElementById('is_vendor');
    if (!sc || !ven) return;
    sc.addEventListener('change', function () { if (sc.checked) ven.checked = true; });
  }

  // ---- Registration: number auto-fills from the company's GSTIN/PAN/TAN/CIN ----
  function initRegAutofill() {
    var doc = document.getElementById('reg_doc');
    var num = document.getElementById('reg_number');
    if (!doc || !num || !window.REGDATA) return;
    function sync() { var v = window.REGDATA[doc.value]; if (v && !num.value) num.value = v; }
    doc.addEventListener('change', function () { var v = window.REGDATA[doc.value] || ''; num.value = v; });
    sync();
  }

  // ---- Trade → Skill as a single dropdown (PO line items) ----
  function initSkillSelect() {
    var trade = document.getElementById('trade_sel');
    var skill = document.getElementById('skill_sel');
    if (!trade || !skill || !window.SKILLS) return;
    trade.addEventListener('change', function () {
      var list = window.SKILLS[trade.value] || [];
      skill.innerHTML = '<option value="">' + (trade.value ? 'Select sub-category…' : '— pick trade —') + '</option>';
      list.forEach(function (s) { var o = document.createElement('option'); o.value = s.id; o.textContent = s.label; skill.appendChild(o); });
    });
  }

  // ---- One submission, one record ------------------------------------------
  // Every POST form gets a one-shot ticket. The server spends it on the first
  // submission and turns away any replay carrying the same one — a double-click,
  // a browser retry, a refresh-and-resend, or the offline queue re-sending an
  // entry whose reply never arrived. Reloading the page mints a new ticket, so
  // deliberately entering the same thing twice still works.
  function ftUid() {
    if (window.crypto && crypto.randomUUID) return crypto.randomUUID();
    return 'ft-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 12);
  }
  function initOnceOnly() {
    var uid = ftUid;
    Array.prototype.forEach.call(document.querySelectorAll('form'), function (f) {
      var method = (f.getAttribute('method') || 'get').toLowerCase();
      if (method !== 'post') return;
      if (f.querySelector('input[name=_ft]')) return;
      var t = document.createElement('input');
      t.type = 'hidden'; t.name = '_ft'; t.value = uid();
      f.appendChild(t);
      f.addEventListener('submit', function () {
        // Grey the button so the second click has nothing to hit. The form is
        // already on its way, so this only ever hides a duplicate.
        Array.prototype.forEach.call(f.querySelectorAll('button[type=submit], input[type=submit]'), function (b) {
          setTimeout(function () { b.disabled = true; b.dataset.wasLabel = b.textContent; if (b.tagName === 'BUTTON') b.textContent = 'Saving…'; }, 0);
        });
        // If the browser comes back to this page (bfcache / back button) the
        // buttons must work again, and the ticket must be a fresh one.
        setTimeout(function () {
          Array.prototype.forEach.call(f.querySelectorAll('button[type=submit], input[type=submit]'), function (b) {
            if (!b.disabled) return;
            b.disabled = false; if (b.dataset.wasLabel) b.textContent = b.dataset.wasLabel;
          });
          t.value = uid();
        }, 12000);
      });
    });
  }
  // Coming back with the back button restores the page from cache with its
  // spent ticket and its greyed buttons. Both have to be reset or the screen
  // looks broken and a genuine second entry would be refused.
  window.addEventListener('pageshow', function (e) {
    if (!e.persisted) return;
    initOnceOnly();
    Array.prototype.forEach.call(document.querySelectorAll('form input[name=_ft]'), function (t) { t.value = ftUid(); });
    Array.prototype.forEach.call(document.querySelectorAll('button[type=submit][disabled], input[type=submit][disabled]'), function (b) {
      b.disabled = false;
      if (b.dataset.wasLabel) b.textContent = b.dataset.wasLabel;
    });
  });

  // ---- The shared register (lib/datatable.php) ------------------------------
  // Deliberately small. Sorting, paging, filtering and choosing columns are all
  // links and forms that work with JavaScript switched off, so the only things
  // left here are the two that genuinely need it: a select-all box, and telling
  // somebody how many rows a destructive button is about to act on.
  function initDataTables() {
    Array.prototype.forEach.call(document.querySelectorAll('input[data-dt-all]'), function (all) {
      var key = all.getAttribute('data-dt-all');
      var rows = function () {
        return document.querySelectorAll('input[data-dt-row="' + key + '"]');
      };
      all.addEventListener('change', function () {
        Array.prototype.forEach.call(rows(), function (b) { b.checked = all.checked; });
      });
      // Ticking rows by hand has to move the header box too, including the
      // in-between state — a half-filled box that says "all" is a lie.
      Array.prototype.forEach.call(rows(), function (b) {
        b.addEventListener('change', function () {
          var list = rows(), on = 0;
          Array.prototype.forEach.call(list, function (x) { if (x.checked) on++; });
          all.checked = on === list.length && on > 0;
          all.indeterminate = on > 0 && on < list.length;
        });
      });
    });
  }

  // Named on the button, so a bulk action states the count before it runs and a
  // button pressed with nothing ticked says so instead of quietly doing nothing.
  window.dtConfirm = function (btn, key, message) {
    var n = document.querySelectorAll('input[data-dt-row="' + key + '"]:checked').length;
    if (!n) { alert('Tick the rows you want this to apply to first.'); return false; }
    return confirm(message.replace('%d', n) + '\n\n' + n + ' row' + (n === 1 ? '' : 's') + ' selected.');
  };

  // "/" jumps to the record search from anywhere — but never while somebody is
  // typing into a field, which is the mistake that makes this shortcut hated.
  function initSearchKey() {
    var box = document.getElementById('gsearch');
    if (!box) return;
    document.addEventListener('keydown', function (ev) {
      if (ev.key !== '/' || ev.ctrlKey || ev.metaKey || ev.altKey) return;
      var t = ev.target, tag = (t && t.tagName || '').toLowerCase();
      if (tag === 'input' || tag === 'textarea' || tag === 'select' || (t && t.isContentEditable)) return;
      ev.preventDefault();
      box.focus();
      box.select();
    });
  }

  function init() {
    initDataTables();
    initSearchKey();
    // First, so its submit listener runs before the one-shot ticket greys the
    // button: listeners on the same element fire in the order they were added.
    initFormGuard();
    initOnceOnly();
    gstAutofill();
    initDisplayName();
    initSkillSelect();
    initForwardCredit();
    initSubconVendor();
    initRegAutofill();
    initOtherNew();
    initCascades();
    initActivity();
    initCustomFreq();
    initEngagement();
    initJobPrice();
    initClientInspection();
    initCallLinks();
    initTradeSkills();
    initQuickAdd();
    initPartnerPicker();
    Array.prototype.forEach.call(document.querySelectorAll('select.searchable'), enhanceSelect);
    // Any text input wired to a datalist becomes the themed combo instead.
    Array.prototype.forEach.call(document.querySelectorAll('input.combo, input[list]'), enhanceCombo);
    initSectionTabs();
    initTabRowFit();
    initTabValidation();
    initTabAnchors();
    initModuleCrumb();
    initFeatOff();
    initResponsiveTables();
    initEmbedModals();
    initPasswordReveal();
  }

  // Every password field gets a "Show / Hide" toggle, app-wide, from one place —
  // so a person can always check what they typed before submitting. Skips a
  // field that already has its own toggle (the sign-in page) or opts out with
  // data-noreveal. Purely visual; the field's name/value/validation are untouched.
  function initPasswordReveal() {
    Array.prototype.forEach.call(document.querySelectorAll('input[type="password"]'), function (inp) {
      if (inp.getAttribute('data-noreveal') !== null) return;
      if (inp.getAttribute('data-pwreveal') !== null) return;         // already enhanced
      var host = inp.parentNode;
      if (!host) return;
      // If a hand-built toggle already sits next to it (e.g. the login card's
      // ".eye" button), leave that one in charge.
      if (host.querySelector('.eye, .pw-eye')) return;
      inp.setAttribute('data-pwreveal', '1');
      // Make room on the right so the toggle never overlaps typed characters.
      var cs = window.getComputedStyle(host);
      if (cs && cs.position === 'static') host.style.position = 'relative';
      inp.style.paddingRight = '58px';
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'pw-eye';
      btn.textContent = 'Show';
      btn.setAttribute('aria-label', 'Show password');
      btn.setAttribute('tabindex', '-1');                              // don't interrupt tabbing to the submit button
      btn.style.cssText = 'position:absolute;right:8px;top:50%;transform:translateY(-50%);' +
        'border:none;background:none;cursor:pointer;font-size:11px;font-weight:700;letter-spacing:.03em;' +
        'color:var(--muted);padding:6px;line-height:1;z-index:2';
      btn.addEventListener('click', function () {
        var show = inp.type === 'password';
        inp.type = show ? 'text' : 'password';
        btn.textContent = show ? 'Hide' : 'Show';
        btn.setAttribute('aria-label', (show ? 'Hide' : 'Show') + ' password');
      });
      host.appendChild(btn);
    });
  }

  // ---- In-page popups (Field #9/#10) --------------------------------------
  // A [data-embed="/url"] trigger opens the existing screen at that URL in a modal iframe ON TOP of the
  // current page — so a coordinator can add a site address or raise a call without leaving where they are.
  // The embedded screen renders bare (embed=1); when it saves, its redirect posts {embedDone} back here and
  // the popup closes and refreshes the host so the new record shows. No page you were working on is lost.
  function initEmbedModals() {
    if (window.__embedInit) return; window.__embedInit = 1;
    document.addEventListener('click', function (e) {
      var t = e.target.closest ? e.target.closest('[data-embed]') : null;
      if (!t) return;
      e.preventDefault();
      // data-embed-keep: the host page holds unsaved typing (a quotation being
      // written), so a save in the popup must NOT reload it. The host is told
      // instead, with an 'embed:done' event, and updates itself.
      window.__embedKeep = t.getAttribute('data-embed-keep') !== null;
      openEmbed(t.getAttribute('data-embed'), t.getAttribute('data-embed-title') || t.textContent.trim());
    });
    window.addEventListener('message', function (ev) {
      if (ev.data && ev.data.embedDone) {
        if (window.__embedKeep) {
          closeEmbed(false);
          try { document.dispatchEvent(new CustomEvent('embed:done', { detail: ev.data })); } catch (_) {}
        } else closeEmbed(true);
      }
    });
  }
  function openEmbed(url, title) {
    if (!url) return;
    closeEmbed(false);
    var src = url + (url.indexOf('?') >= 0 ? '&' : '?') + 'embed=1';
    var back = document.createElement('div');
    back.className = 'embed-backdrop'; back.id = 'embed-backdrop';
    var dlg = document.createElement('div'); dlg.className = 'embed-dialog';
    var head = document.createElement('div'); head.className = 'embed-head';
    var h = document.createElement('span'); h.textContent = title || 'Add';
    var x = document.createElement('button'); x.type = 'button'; x.className = 'embed-x'; x.setAttribute('aria-label', 'Close'); x.innerHTML = '&times;';
    var frame = document.createElement('iframe'); frame.className = 'embed-frame'; frame.src = src; frame.title = title || 'Add';
    head.appendChild(h); head.appendChild(x);
    dlg.appendChild(head); dlg.appendChild(frame);
    back.appendChild(dlg);
    document.body.appendChild(back);
    document.body.style.overflow = 'hidden';
    back.addEventListener('click', function (e) { if (e.target === back) closeEmbed(false); });
    x.addEventListener('click', function () { closeEmbed(false); });
    document.addEventListener('keydown', embedEsc);
    setTimeout(function () { try { x.focus(); } catch (_) {} }, 40);
  }
  function embedEsc(e) { if (e.key === 'Escape') closeEmbed(false); }
  function closeEmbed(done) {
    var b = document.getElementById('embed-backdrop');
    if (b) b.parentNode.removeChild(b);
    document.body.style.overflow = '';
    document.removeEventListener('keydown', embedEsc);
    // A popup the host keeps its typing under (data-embed-keep) and that was simply closed: tell the
    // host, so it can refresh what the popup changed (the quotation's Costing tab, 14 Nov 2026).
    if (b && !done && window.__embedKeep) { try { document.dispatchEvent(new CustomEvent('embed:closed')); } catch (_) {} }
    // A save closes AND refreshes the host so the just-added record is on screen.
    if (done) { try { location.reload(); } catch (_) {} }
  }

  // The breadcrumb on a register read "Home › Opportunities" — nothing took you
  // back to the area it lives in. The left menu already knows which area is
  // open (its item is highlighted), so slot that area in right after Home:
  // "Home › Sales › Opportunities", and the middle crumb returns to the area
  // home. One place, every screen — no per-page breadcrumb to maintain.
  // Plan 42 step A (owner, 18 Nov 2026) — a screen switched off for this company:
  // links and buttons that would open it are hidden on every page. The server
  // refuses the screen anyway (lib/features.php); this only keeps it out of sight.
  // Same rule as feat_family_match(): "lead" covers lead, leads, lead-new.
  function initFeatOff() {
    var raw = document.body && document.body.getAttribute('data-feat-off');
    if (!raw) return;
    var rules; try { rules = JSON.parse(raw); } catch (e) { return; }
    if (!rules || !rules.length) return;
    function esc(x) { return String(x).replace(/[.*+?^${}()|[\]\\]/g, '\\$&'); }
    function fam(route, stem) {
      if (!stem) return false;
      if (route === stem) return true;
      // Only the screen and its singular / plural (lead, leads): a "-child" screen may
      // belong to another module, which only the server can tell (it refuses those).
      var tail = '(s|es|ies|y)?$';
      return new RegExp('^' + esc(stem) + tail).test(route);
    }
    function blocked(href) {
      var u; try { u = new URL(href, location.href); } catch (e) { return false; }
      if (u.origin !== location.origin) return false;
      var route = u.pathname.replace(/^\/+|\/+$/g, '');
      if (route === '' || route.indexOf('workspace/setup') === 0 || route.indexOf('m/') === 0) return false;
      var full = '/' + route + (u.search || '');
      for (var i = 0; i < rules.length; i++) {
        var r = rules[i];
        if (r.k) { if (full === r.k) return true; continue; }
        if (route !== r.p && !fam(route, r.s)) continue;
        var kept = false;
        for (var j = 0; j < (r.x || []).length; j++) if (fam(route, r.x[j])) { kept = true; break; }
        if (!kept) return true;
      }
      return false;
    }
    Array.prototype.forEach.call(document.querySelectorAll('a[href], button[formaction]'), function (el) {
      var href = el.getAttribute('href') || el.getAttribute('formaction');
      if (!href || href.charAt(0) === '#' || /^(mailto|tel|javascript):/i.test(href)) return;
      if (blocked(href)) el.style.display = 'none';
    });
  }

  function initModuleCrumb() {
    var crumbs = document.querySelector('.crumbs');
    if (!crumbs) return;
    var AREAS = ['/sales', '/operations', '/quality', '/reporting', '/money', '/insights', '/directory', '/admin'];
    var active = null;
    Array.prototype.forEach.call(document.querySelectorAll('.side-nav a.s-item.on'), function (a) {
      if (!active && AREAS.indexOf(a.getAttribute('href')) !== -1) active = a;
    });
    if (!active) return;
    var href = active.getAttribute('href');
    if (window.location.pathname === href) return;          // already on the area home
    if (crumbs.querySelector('a[href="' + href + '"]')) return;  // area crumb already present
    //  The trail already names ANOTHER area (a screen placed under Admin while its module's
    //  menu item is under Operations, e.g. Expense setup): one area per trail, never two —
    //  "Home › Operations › Admin › Expense setup" sent the owner to a different screen (18 Nov 2026).
    for (var ai = 0; ai < AREAS.length; ai++) if (crumbs.querySelector('a[href="' + AREAS[ai] + '"]')) return;
    var home = crumbs.querySelector('a');
    if (!home || home.getAttribute('href') !== '/') return;  // only augment the standard Home › … crumb
    var labelEl = active.querySelector('span:not(.s-ic)');
    var label = (labelEl ? labelEl.textContent : active.textContent).trim();
    if (!label) return;
    var mod = document.createElement('a');
    mod.setAttribute('href', href);
    mod.textContent = label;
    home.parentNode.insertBefore(document.createTextNode(' › '), home.nextSibling);
    home.parentNode.insertBefore(mod, home.nextSibling.nextSibling);
  }

  // An in-page link (#contract, #revisions …) whose target has been tucked
  // onto a tab that is not open would jump to nothing. Catch the click, bring
  // that tab to the front, then scroll to the target inside it.
  function initTabAnchors() {
    document.addEventListener('click', function (e) {
      var a = e.target.closest && e.target.closest('a[href^="#"]');
      if (!a) return;
      var id = a.getAttribute('href').slice(1);
      if (!id) return;
      var tgt = document.getElementById(id) ||
                document.querySelector('[name="' + (window.CSS && CSS.escape ? CSS.escape(id) : id) + '"]');
      if (!tgt) return;
      var pane = tgt.closest && tgt.closest('[data-tab]');
      if (!pane || !pane.hidden) return;         // already visible — let the browser handle it
      revealField(tgt);
      setTimeout(function () { try { tgt.scrollIntoView({ behavior: 'smooth', block: 'start' }); } catch (_) {} }, 60);
    });
  }

  // A required box that is not on screen would fail its check with nothing to
  // show why — the Save button just does nothing. Catch that: when a field
  // reports itself invalid, bring it back into view first, so the person is
  // looking at the box being complained about. "Not on screen" has two causes
  // and this handles both: a panel that is not the open one, and a fold that is
  // not open.
  function revealField(el) {
    if (!el || !el.closest) return;
    //  B6 — a required control inside a CLOSED <details> cannot be focused, so
    //  the browser's own check fails with nothing on screen and the Save button
    //  simply does nothing ("An invalid form control is not focusable"). Open
    //  every <details> above the field first. This guards the folds added to the
    //  team-member form, every other details.fold on a form, and a field an
    //  admin makes required through the Form Designer after folding it away.
    var d = el.closest('details');
    while (d) { if (!d.open) d.open = true; d = d.parentElement && d.parentElement.closest('details'); }
    var pane = el.closest('[data-tab]');
    if (!pane) return;
    var wrap = pane.closest('[data-tabs]');
    var bar = wrap ? wrap.previousElementSibling : null;
    if (!bar || !bar.classList.contains('tabbar')) return;
    var want = (pane.getAttribute('data-tab') || '').replace(/\s+/g, ' ').trim();
    Array.prototype.forEach.call(bar.querySelectorAll('.tabbtn'), function (b) {
      var t = ((b.querySelector('.st-lab') || b).textContent || '').replace(/\s+/g, ' ').trim();
      // the count badge is appended after the label, so match on the start
      if (t === want || t.indexOf(want) === 0) { if (!b.classList.contains('on')) b.click(); }
    });
  }
  function initTabValidation() {
    // Capturing, because 'invalid' does not bubble. The browser fires it for
    // every invalid control then focuses the first — switching its tab here,
    // before that focus lands, is what makes the field visible to receive it.
    document.addEventListener('invalid', function (e) {
      if (e.target && e.target.closest) revealField(e.target);
    }, true);
  }

  // ---- Responsive tables --------------------------------------------------
  // A wide register that scrolls sideways on a phone reads as unfinished. This
  // copies each column's heading onto its cells (data-label); the stylesheet
  // then turns every row into a labelled card on a narrow screen — Field: value
  // — so nothing scrolls sideways and every value keeps its name. Entry grids
  // (tables that contain a field) are left alone, and with JavaScript off the
  // table simply falls back to the old scroll-in-a-box.
  //  How many DIFFERENT columns of this table hold an editable field?
  //   0 — a plain data table
  //   1 — a register with one action column (status picker, note box, tick box)
  //   2+ — a grid people type across, which must keep its columns side by side
  //  Stops counting at two: the caller only cares whether it is more than one,
  //  and the availability board is 80 rows deep.
  function fieldColumnCount(t) {
    var SEL = 'input:not([type=hidden]):not([type=submit]):not([type=button]), select, textarea';
    var seen = {}, n = 0;
    for (var r = 0; r < t.rows.length; r++) {
      var cells = t.rows[r].cells;
      for (var i = 0; i < cells.length; i++) {
        if (seen[i]) continue;
        if (cells[i].querySelector(SEL)) { seen[i] = 1; if (++n > 1) return n; }
      }
    }
    return n;
  }

  function initResponsiveTables() {
    var tables = document.querySelectorAll('table.grid, table.dt, table.tbl');
    Array.prototype.forEach.call(tables, function (t) {
      if (t.dataset.rtReady) return;
      // An entry grid (has editable fields) is left alone; a data table with an
      // inline action form (only hidden inputs + a submit button) is fine to card.
      //
      //  B7 — that sentence is the rule, but the old test did not implement it:
      //  it skipped ANY table holding ANY field. That took four registers out of
      //  the card layout and left them scrolling sideways inside their own box,
      //  with no hint that more columns existed — the availability board showed
      //  a bare list of names with the status and the Set-status control off
      //  screen; the report-review screen could not show WHY a report came back;
      //  contract openings hid the stage; and the to-bill list hid the value.
      //  Each of those is a register carrying ONE control per row, which is
      //  exactly the "inline action form" case the sentence says to card.
      //
      //  So ask the question the sentence actually asks: do people type ACROSS
      //  the row, or is there a single column of controls? Fields spread over
      //  two or more columns is a real entry grid and stays a table.
      if (fieldColumnCount(t) > 1) return;
      var head = t.querySelector('thead tr');
      if (!head) { for (var i = 0; i < t.rows.length; i++) { if (t.rows[i].querySelector('th')) { head = t.rows[i]; break; } } }
      if (!head) return;
      //  A label | value table ("Who to talk to | Mr X | Telephone | 98…") has
      //  its headings BESIDE the values, not above them. Treating its first row
      //  as the column names put the first row's values — a contact's name and
      //  mobile — over every other card on a phone (owner, 19 Nov 2026, lead
      //  page). Such a table is recognised by a heading row that also holds a
      //  value cell; each value then takes the heading just before it.
      if (head.querySelector('td') && head.querySelector('th')) {
        t.dataset.rtReady = '1';
        Array.prototype.forEach.call(t.rows, function (tr) {
          var lab = '';
          Array.prototype.forEach.call(tr.cells, function (c) {
            if (c.tagName === 'TH') { lab = c.textContent.trim(); c.classList.add('rt-kvth'); }
            else if (lab && !c.hasAttribute('data-label')) { c.setAttribute('data-label', lab); lab = ''; }
          });
        });
        t.classList.add('rtable', 'rt-kv');
        return;
      }
      var labels = Array.prototype.map.call(head.cells, function (c) { return c.textContent.trim(); });
      if (!labels.some(function (s) { return s; })) return;      // headerless layout table — leave it
      t.dataset.rtReady = '1';
      head.classList.add('rt-head');
      Array.prototype.forEach.call(t.rows, function (tr) {
        if (tr === head) return;
        Array.prototype.forEach.call(tr.cells, function (td, idx) {
          if (td.tagName === 'TD' && (td.colSpan || 1) <= 1 && labels[idx] && !td.hasAttribute('data-label')) {
            td.setAttribute('data-label', labels[idx]);
          }
        });
      });
      t.classList.add('rtable');
      wrapCardValues(t);
    });
  }
  //  Owner, 10 Dec 2026 (V68-F) — on a phone each cell is a flex row "label | value". A value made
  //  of several pieces (a bold title, a line break, a grey detail) became several flex columns
  //  side by side, squeezed to a word each ("Engi-neer cha-nge"). One wrapper keeps the value a
  //  single block that wraps normally. Cells holding a form control are left exactly as they are.
  function wrapCardValues(t) {
    Array.prototype.forEach.call(t.querySelectorAll('td[data-label]'), function (td) {
      if (td.querySelector('.rt-val, form, input, select, textarea, button')) return;
      var parts = 0;
      Array.prototype.forEach.call(td.childNodes, function (n) {
        if (n.nodeType === 1 || (n.nodeType === 3 && n.textContent.trim() !== '')) parts++;
      });
      if (parts < 2) return;
      var w = document.createElement('div'); w.className = 'rt-val';
      while (td.firstChild) w.appendChild(td.firstChild);
      td.appendChild(w);
    });
  }

  // ---- Section tabs -------------------------------------------------------
  // Progressive enhancement: a container marked [data-tabs] whose direct
  // children carry [data-tab="Label"] becomes a row of tabs at the top with
  // one panel shown at a time — turning a long vertical screen into a few
  // short ones, the same on a phone as on a desktop. The open tab is kept in
  // the URL hash so a refresh or a shared link lands on the same one. With no
  // JavaScript every panel simply shows, so nothing is ever hidden from
  // someone who cannot run this.
  // ---- Jump to a tab, then to something on it ------------------------------
  //  <a data-tab-go="Contacts" href="#log"> opens the "Contacts" tab, then
  //  scrolls to #log (opening it when it is a <details>). data-log-method="CALL"
  //  also ticks that "How" in the one log form, so "Log call" lands ready to type.
  document.addEventListener('click', function (ev) {
    var a = ev.target && ev.target.closest ? ev.target.closest('[data-tab-go]') : null;
    if (!a) return;
    var want = a.getAttribute('data-tab-go'), btn = null;
    Array.prototype.forEach.call(document.querySelectorAll('.tabbar [role="tab"]'), function (b) {
      var sp = b.querySelector('span:not(.tabcnt)');
      if (!btn && ((sp ? sp.textContent : b.textContent) || '').trim() === want) btn = b;
    });
    if (!btn) return;
    ev.preventDefault();
    btn.click();
    var href = a.getAttribute('href') || '', t = null;
    if (href.charAt(0) === '#' && href.length > 1) { try { t = document.querySelector(href); } catch (e) { t = null; } }
    var m = a.getAttribute('data-log-method');
    setTimeout(function () {
      try {
        if (t) {
          if (t.tagName === 'DETAILS') t.open = true;
          var inner = t.querySelector ? t.querySelector('details') : null;
          if (m) {
            var r = (t.tagName === 'DETAILS' ? t : (inner || t)).querySelector('input[name="method"][value="' + m + '"]');
            if (r) { r.checked = true; r.dispatchEvent(new Event('change', { bubbles: true })); }
          }
          t.scrollIntoView({ behavior: 'smooth', block: 'start' });
          var f = t.querySelector ? t.querySelector('textarea, input:not([type=hidden]):not([type=radio])') : null;
          if (f && m) f.focus({ preventScroll: true });
        }
      } catch (e) {}
    }, 40);
  });

  //  Owner, 8 Dec 2026 ("tabs are not inline on laptop"): a tab row stays on ONE line whenever its
  //  tabs fit (the CSS lets them tighten); only when they cannot — a small laptop, many tabs — it is
  //  marked .tab-wrap and laid out as tidy, evenly filled rows. Re-checked when the window resizes.
  function initTabRowFit() {
    var rows = Array.prototype.filter.call(document.querySelectorAll('.tabbar'), function (t) {
      return !t.classList.contains('stepper') && !t.classList.contains('rec-tabs');
    });
    if (!rows.length) return;
    function fit() {
      rows.forEach(function (t) {
        t.classList.remove('tab-wrap');
        if (!t.offsetParent) return;
        if (t.scrollWidth > t.clientWidth + 1) t.classList.add('tab-wrap');
      });
    }
    fit();
    var timer = null;
    window.addEventListener('resize', function () { clearTimeout(timer); timer = setTimeout(fit, 120); });
    document.addEventListener('click', function (e) { if (e.target.closest && e.target.closest('.tabbtn')) setTimeout(fit, 0); });
  }

  function initSectionTabs() {
    var wraps = document.querySelectorAll('[data-tabs]');
    Array.prototype.forEach.call(wraps, function (wrap) {
      if (wrap.dataset.tabsReady) return;
      // Collect tab panels: every [data-tab] inside the wrap that is not itself
      // nested inside another [data-tab]. Panels sharing a label are one tab, so
      // a detail screen can group scattered panels into a handful of tabs.
      var panels = Array.prototype.slice.call(wrap.querySelectorAll('[data-tab]')).filter(function (el) {
        var p = el.parentElement;
        while (p && p !== wrap) { if (p.hasAttribute('data-tab')) return false; p = p.parentElement; }
        return true;
      });
      if (panels.length < 2) return;
      var groups = [], byLabel = {};
      panels.forEach(function (p) {
        var lab = p.getAttribute('data-tab') || 'More';
        if (!byLabel[lab]) { byLabel[lab] = { label: lab, panels: [], count: 0, icon: '' }; groups.push(byLabel[lab]); }
        //  A record page (views/ops/_rec_ui.php) gives each tab a line icon; the
        //  markup is a fixed icon from the server, never anything a user typed.
        if (!byLabel[lab].icon && p.getAttribute('data-tab-icon')) byLabel[lab].icon = p.getAttribute('data-tab-icon');
        byLabel[lab].panels.push(p);
        var c = parseInt(p.getAttribute('data-count') || '0', 10); if (c > 0) byLabel[lab].count += c;
      });
      if (groups.length < 2) return;               // one group is not worth a tab bar
      // An explicit order wins over first-appearance — needed where the panels
      // that decide a screen's default tab are conditional and may not render.
      var order = wrap.getAttribute('data-tabs-order');
      if (order) {
        var ord = order.split(',').map(function (s) { return s.trim(); });
        var rank = function (lab) { var i = ord.indexOf(lab); return i < 0 ? 1e6 : i; };
        groups.sort(function (a, b) { return rank(a.label) - rank(b.label); });
      }
      wrap.dataset.tabsReady = '1';
      var key = wrap.getAttribute('data-tabs-key') || 'tab';
      var slug = function (s) { return String(s).toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, ''); };
      var bar = document.createElement('div');
      //  A form may ask for the numbered step bar (owner's picture, 28 Nov 2026):
      //  circles 1..n, a tick on every step already passed, the open one bold.
      //  data-tabs-style="numbered" (owner, 29 Nov 2026 — release 2, the call page):
      //  the same circles and line on a RECORD page, where the tabs are not a
      //  sequence — so no tick on the tabs before the open one, and counts shown.
      var isNumbered = wrap.getAttribute('data-tabs-style') === 'numbered';
      var isStepper = wrap.getAttribute('data-tabs-style') === 'stepper' || isNumbered;
      bar.className = 'tabbar' + (isStepper ? ' stepper' : '') + (isNumbered ? ' numbered' : '') + (wrap.getAttribute('data-tabs-class') ? ' ' + wrap.getAttribute('data-tabs-class') : '');
      bar.setAttribute('role', 'tablist');
      var btns = [];
      groups.forEach(function (g, i) {
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'tabbtn';
        b.setAttribute('role', 'tab');
        var safe = g.label.replace(/&/g, '&amp;').replace(/</g, '&lt;');
        if (isStepper) b.innerHTML = '<span class="st-num" aria-hidden="true">' + (i + 1) + '</span><span class="st-lab">' + safe
          + (isNumbered && g.count > 0 ? ' <span class="tabcnt">' + g.count + '</span>' : '') + '</span>';
        else b.innerHTML = (g.icon ? '<svg class="rec-i" viewBox="0 0 24 24" aria-hidden="true">' + g.icon + '</svg>' : '')
          + '<span>' + safe + '</span>' + (g.count > 0 ? ' <span class="tabcnt">' + g.count + '</span>' : '');
        b.addEventListener('click', function () { show(i, true); });
        bar.appendChild(b);
        btns.push(b);
      });
      wrap.parentNode.insertBefore(bar, wrap);

      // A form marked .form-tabs is walked through like a wizard: Back and Next
      // at the foot move between panels one at a time, and the real Save button
      // only appears on the last one. Nothing is lost moving between panels —
      // every field stays in the DOM, merely hidden — so a value typed on step
      // one is still there, and still submitted, when Save is pressed on step six.
      var isForm = wrap.classList.contains('form-tabs');
      //  data-tabs-save="ready" (owner, 29 Nov 2026 — OA-01.3): Save is on every
      //  step, greyed until every box marked * is filled, and the line under it
      //  names what is still needed and on which step. Pressing the grey Save
      //  takes the person to the first missing box instead of doing nothing.
      var saveReady = wrap.getAttribute('data-tabs-save') === 'ready';
      var saveAlways = wrap.getAttribute('data-tabs-save') === 'always' || saveReady;
      //  The hint under an early Save is the screen's own (data-tabs-save-hint);
      //  without one the original wording for a person's record is used.
      var saveHintText = wrap.getAttribute('data-tabs-save-hint');
      var curIdx = 0, backBtn = null, nextBtn = null, stepOut = null, actions = null, saveHint = null;
      if (isForm) {
        actions = wrap.parentNode.querySelector('.fs-actions');   // the Save / Cancel row
        var nav = document.createElement('div'); nav.className = 'fs-nav';
        backBtn = document.createElement('button'); backBtn.type = 'button';
        backBtn.className = 'btn secondary fs-back'; backBtn.innerHTML = '← Back';
        nextBtn = document.createElement('button'); nextBtn.type = 'button';
        nextBtn.className = 'btn fs-next'; nextBtn.innerHTML = 'Next →';
        stepOut = document.createElement('span'); stepOut.className = 'fs-step muted';
        var right = document.createElement('div'); right.className = 'fs-nav-right';
        right.appendChild(nextBtn);
        if (actions) right.appendChild(actions);                  // fold Save / Cancel into the nav
        if (saveAlways) {
          saveHint = document.createElement('div');
          saveHint.className = 'muted fs-savehint';
          saveHint.style.cssText = 'font-size:12px;flex-basis:100%;margin-top:6px';
        }
        nav.appendChild(backBtn); nav.appendChild(stepOut); nav.appendChild(right);
        if (saveHint) nav.appendChild(saveHint);
        wrap.appendChild(nav);
        var goto = function (i) {
          show(i, true);
          // Land the person at the top of the new panel, not halfway down it.
          try { bar.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); } catch (e) {}
        };
        backBtn.addEventListener('click', function () { goto(Math.max(0, curIdx - 1)); });

        //  ---- VALIDATION HAS TO KNOW ABOUT STEPS (UAT A7) -------------------
        //
        //  A required field on a HIDDEN panel cannot be reported by the browser:
        //  Chrome refuses to focus it and logs "An invalid form control ... is
        //  not focusable", then does nothing. The form simply will not submit
        //  and the screen says nothing about why — which reads as a dead button.
        //
        //  So two rules, both about showing the person the field in question:
        //    · Next checks the panel being left, so a missing answer is caught
        //      where it is asked rather than four steps later;
        //    · Save opens whichever panel holds the first invalid field and
        //      focuses it, then lets the browser say its piece.
        //
        //  The owner asked for the save button to be "activated when minimum
        //  required information is completed". This is that, done so the person
        //  is told WHICH answer is missing instead of being left with an inert
        //  button and no explanation.
        var panelOf = function (el) {
          for (var i = 0; i < groups.length; i++)
            for (var j = 0; j < groups[i].panels.length; j++)
              if (groups[i].panels[j].contains(el)) return i;
          return -1;
        };
        var firstInvalid = function (scope) {
          var all = scope.querySelectorAll('input, select, textarea');
          for (var i = 0; i < all.length; i++) {
            var el = all[i];
            if (el.disabled || el.type === 'hidden') continue;
            if (typeof el.checkValidity === 'function' && !el.checkValidity()) return el;
          }
          return null;
        };
        //  OK-04 (owner, 29 Nov 2026 — "nothing is refused"): the browser's own
        //  bubble for a value it refuses (a rate above the company limit, say)
        //  shows for a moment and is gone, so the step simply did not move. The
        //  box is now ringed in red with the reason written under it, and it
        //  stays until the value is put right. A box may carry its own wording
        //  in data-invalid-msg; else the browser's reason is used.
        var markInvalid = function (el) {
          var ff = el.closest('.ff'); if (!ff) return;
          ff.classList.add('ff-bad', 'ff-invalid'); el.classList.add('field-bad');
          var m = ff.querySelector('.req-msg');
          if (!m) { m = document.createElement('small'); m.className = 'req-msg'; ff.appendChild(m); }
          m.textContent = el.getAttribute('data-invalid-msg') || el.validationMessage || 'This value cannot be saved.';
          var clear = function () { if (el.checkValidity && !el.checkValidity()) return;
            ff.classList.remove('ff-bad', 'ff-invalid'); el.classList.remove('field-bad');
            var mm = ff.querySelector('.req-msg'); if (mm) mm.remove(); };
          el.addEventListener('input', clear); el.addEventListener('change', clear);
        };
        var complain = function (el) {
          var p = panelOf(el);
          if (p >= 0 && p !== curIdx) goto(p);
          markInvalid(el);
          setTimeout(function () { try { el.focus({ preventScroll: false }); } catch (e) { try { el.focus(); } catch (e2) {} } }, 50);
        };

        //  ---- MUST-FILL BOXES (data-required) — owner, 28/29 Nov 2026 ----
        //  A box marked with the red * is checked when Next or Save is pressed.
        //  It is done here rather than with the browser's own "required", because
        //  the searchable dropdowns hide the real list and the browser then
        //  cannot point at it. The box is ringed and says what is missing; the
        //  server checks the same boxes again on Save.
        var shownIn = function (el, panel) {
          for (var n = el; n && n !== panel && n !== wrap; n = n.parentElement)
            if (n.hidden || (n.style && n.style.display === 'none')) return false;
          return true;
        };
        var reqMissing = function (scope) {
          var all = scope.querySelectorAll('[data-required]');
          for (var i = 0; i < all.length; i++) {
            var el = all[i], ff = el.closest('.ff') || el;
            if (el.disabled || !shownIn(ff, scope)) continue;
            if (String(el.value || '').trim() === '') return el;
          }
          return null;
        };
        var markReq = function (el) {
          var ff = el.closest('.ff'); if (!ff) return null;
          ff.classList.add('ff-bad');
          var box = ff.querySelector('input.form-control:not([type=hidden])') || el;
          box.classList.add('field-bad');
          if (!ff.querySelector('.req-msg')) {
            var m = document.createElement('small'); m.className = 'req-msg';
            m.textContent = 'Please fill this in — it is needed to save.';
            ff.appendChild(m);
          }
          var clear = function () { if (String(el.value || '').trim() === '') return;
            ff.classList.remove('ff-bad'); box.classList.remove('field-bad');
            var mm = ff.querySelector('.req-msg'); if (mm) mm.remove(); };
          el.addEventListener('change', clear); box.addEventListener('input', clear);
          return box;
        };
        var complainReq = function (el) {
          var p = panelOf(el);
          if (p >= 0 && p !== curIdx) goto(p);
          var box = markReq(el) || el;
          setTimeout(function () { try { box.focus(); } catch (e) {} }, 50);
        };

        nextBtn.addEventListener('click', function () {
          var panels = groups[curIdx].panels, bad = null;
          for (var i = 0; i < panels.length && !bad; i++) bad = reqMissing(panels[i]);
          if (bad) { complainReq(bad); return; }
          for (var i2 = 0; i2 < panels.length && !bad; i2++) bad = firstInvalid(panels[i2]);
          if (bad) { complain(bad); return; }
          goto(Math.min(groups.length - 1, curIdx + 1));
        });

        //  A wizard form usually WRAPS the panels (the <form> is outside the
        //  tab container), so the enclosing form is hooked as well as any inside.
        var wizForms = Array.prototype.slice.call(wrap.querySelectorAll('form'));
        if (wrap.closest('form') && wizForms.indexOf(wrap.closest('form')) < 0) wizForms.push(wrap.closest('form'));
        wizForms.forEach(function (f) {
          f.addEventListener('submit', function (ev) {
            for (var gi = 0; gi < groups.length; gi++)
              for (var pj = 0; pj < groups[gi].panels.length; pj++) {
                var rq = reqMissing(groups[gi].panels[pj]);
                if (rq) { ev.preventDefault(); complainReq(rq); return; }
              }
            if (f.checkValidity && !f.checkValidity()) {
              var bad = firstInvalid(wrap);
              if (bad) { ev.preventDefault(); complain(bad); }
            }
          });
        });
        //  ---- SAVE READY (data-tabs-save="ready") ------------------------------
        //  Every missing * box across all steps, by its label and step number.
        var labelOf = function (el) {
          var ff = el.closest('.ff'), lab = ff && ff.querySelector('label');
          if (!lab) return el.name || 'a box';
          var c = lab.cloneNode(true);
          Array.prototype.forEach.call(c.querySelectorAll('.muted, .req, a, small'), function (x) { x.remove(); });
          return c.textContent.replace(/\s+/g, ' ').replace(/[*:]/g, '').trim() || el.name;
        };
        var allMissing = function () {
          var out = [];
          for (var gi = 0; gi < groups.length; gi++)
            for (var pj = 0; pj < groups[gi].panels.length; pj++) {
              var all = groups[gi].panels[pj].querySelectorAll('[data-required]');
              for (var k = 0; k < all.length; k++) {
                var el = all[k], ff = el.closest('.ff') || el;
                if (el.disabled || !shownIn(ff, groups[gi].panels[pj])) continue;
                if (String(el.value || '').trim() === '') out.push({ el: el, step: gi + 1 });
              }
            }
          return out;
        };
        var refreshReady = null;
        if (saveReady && actions) {
          var saveBtn = actions.querySelector('button[type=submit]');
          refreshReady = function () {
            if (!saveBtn) return;
            var miss = allMissing(), last = curIdx === groups.length - 1;
            saveBtn.classList.toggle('is-off', miss.length > 0);
            saveBtn.setAttribute('aria-disabled', miss.length ? 'true' : 'false');
            if (!saveHint) return;
            if (miss.length) saveHint.textContent = 'Still needed to save: ' + miss.slice(0, 6).map(function (m) { return labelOf(m.el) + ' (step ' + m.step + ')'; }).join(', ')
              + (miss.length > 6 ? ' and ' + (miss.length - 6) + ' more' : '') + '.';
            else saveHint.textContent = last ? '' : (saveHintText !== null ? saveHintText : 'Every box marked * is filled — you can save now, or carry on through the steps.');
          };
          if (saveBtn) saveBtn.addEventListener('click', function (ev) {
            var miss = allMissing();
            if (miss.length) { ev.preventDefault(); complainReq(miss[0].el); }
          });
          var rt = null, later = function () { clearTimeout(rt); rt = setTimeout(refreshReady, 120); };
          wrap.addEventListener('input', later); wrap.addEventListener('change', later);
          var hostForm = wrap.closest('form'); if (hostForm) { hostForm.addEventListener('input', later); hostForm.addEventListener('change', later); }
        }
      }

      //  CARRY THE OPEN PANEL THROUGH A SUBMIT.
      //
      //  Pressing any button used to redirect to a bare path, and the browser
      //  landed on panel one — so a person working on Offer was thrown back to
      //  Overview by every button on the screen. The server cannot know which
      //  panel they were on unless the form tells it, so every form inside the
      //  wrap carries the open panel's slug and this screen's hash key. PHP's
      //  redirect() reads them back and re-opens that panel.
      function stampForms(slugLabel) {
        Array.prototype.forEach.call(wrap.querySelectorAll('form'), function (f) {
          var set = function (name, val) {
            var el = f.querySelector('input[name="' + name + '"]');
            if (!el) {
              el = document.createElement('input');
              el.type = 'hidden'; el.name = name;
              f.appendChild(el);
            }
            el.value = val;
          };
          set('_tab', slugLabel);
          set('_tabkey', key);
        });
      }

      function show(i, push) {
        curIdx = i;
        groups.forEach(function (g, j) { g.panels.forEach(function (p) { p.hidden = j !== i; }); });
        btns.forEach(function (b, j) { b.classList.toggle('on', j === i); b.classList.toggle('done', isStepper && !isNumbered && j < i); b.setAttribute('aria-selected', j === i ? 'true' : 'false'); });
        if (isForm) {
          var last = i === groups.length - 1;
          backBtn.style.visibility = i > 0 ? 'visible' : 'hidden';
          nextBtn.style.display = last ? 'none' : '';
          //  SAVE-FROM-ANY-STEP (data-tabs-save="always").
          //
          //  A strict wizard hides Save until the last panel, which is right when
          //  every step is needed to make a valid record. It is wrong where the
          //  first step is already enough and the rest is enrichment — a recruiter
          //  loading forty CVs must not walk four panels each time.
          //
          //  But the version of this that caused the complaint was worse than
          //  either: no Back, no Next, no step count, and a live Save button under
          //  panel one, so the form LOOKED like four steps and behaved like one.
          //  People pressed Save on step one without ever learning the other three
          //  existed. This mode keeps Save reachable AND shows the sequence, and
          //  the label below says what pressing it early actually does.
          if (actions) actions.style.display = (last || saveAlways) ? '' : 'none';
          stepOut.textContent = 'Step ' + (i + 1) + ' of ' + groups.length + (isStepper ? ' — ' + groups[i].label.replace(/&amp;/g, '&') : '');
          if (isStepper) { bar.style.setProperty('--st-pct', Math.round((i + 1) * 100 / groups.length) + '%'); bar.setAttribute('data-step', 'Step ' + (i + 1) + ' of ' + groups.length + ' — ' + groups[i].label.replace(/&amp;/g, '&')); }
          if (refreshReady) refreshReady();
          else if (saveAlways && saveHint && saveHintText !== null)
            saveHint.textContent = last ? '' : saveHintText;
          else if (saveAlways && saveHint)
            saveHint.textContent = last ? '' : ('You can save now — the remaining '
              + (groups.length - 1 - i) + ' section' + ((groups.length - 1 - i) === 1 ? '' : 's')
              + ' can be filled in later on this person\'s page.');
        }
        stampForms(slug(groups[i].label));
        if (push) { try { history.replaceState(null, '', '#' + key + '=' + slug(groups[i].label)); } catch (e) {} }
      }
      var want = 0;
      //  FORGIVING ON THE WAY IN, exact on the way out.
      //
      //  Three server redirects already tried to preserve the panel and wrote
      //  "#tab=Offer" — the generic key instead of this screen's ("ct"), and the
      //  LABEL instead of the slug. Both mismatched, so the hash was ignored and
      //  the person landed on panel one anyway; the attempt looked like it worked
      //  because the address bar showed the right thing.
      //
      //  So: accept this screen's key or the generic "tab", and match a panel by
      //  its slug OR its label, ignoring case. Anything that names a real panel
      //  opens it. What we WRITE stays exactly one canonical form.
      var m = (location.hash || '').match(new RegExp('(?:^#|[#&])(?:' + key + '|tab)=([^&]+)', 'i'));
      if (m) {
        var wanted = decodeURIComponent(m[1]).toLowerCase();
        groups.forEach(function (g, j) {
          if (slug(g.label) === wanted || String(g.label).toLowerCase() === wanted) want = j;
        });
      }
      // Field-finding #20 — also honour a bare element-id hash (e.g. /job?id=5#holdpoints). The hold /
      // witness handler, and other in-page links, redirect to an element that lives ON a tab; without this
      // the page opened on the first tab (Overview) and the target panel stayed hidden — reading as "it
      // went back to the main screen" and the change "not reflected". Find which tab contains the target
      // and open that one, then bring it into view.
      var hashEl = null;
      if (!m && location.hash && location.hash.length > 1) {
        try { hashEl = wrap.querySelector(location.hash); } catch (e) { hashEl = null; }
        if (hashEl) groups.forEach(function (g, j) {
          g.panels.forEach(function (p) { if (p === hashEl || p.contains(hashEl)) want = j; });
        });
      }
      show(want, false);
      // A jump straight to a folded panel opens it (e.g. the Expenses chip).
      if (hashEl && hashEl.tagName === 'DETAILS') hashEl.open = true;
      if (hashEl) setTimeout(function () {
        try { if (hashEl.tagName === 'DETAILS') hashEl.open = true;
          //  A section folded inside another fold (e.g. the lifecycle inside "More") opens every fold around it.
          for (var up = hashEl.parentElement; up; up = up.parentElement) if (up.tagName === 'DETAILS') up.open = true;
          hashEl.scrollIntoView({ behavior: 'smooth', block: 'start' }); } catch (_) {}
      }, 80);
    });
  }

  if (document.readyState !== 'loading') init();
  else document.addEventListener('DOMContentLoaded', init);
})();

/*  ---- THE INTERVIEW PANEL PICKER (UAT A9) --------------------------------
    Search + department filter over the panel checkboxes. The list is a FILTER,
    never a gate: everybody stays one click away under "All departments",
    because the right technical interviewer for a role very often holds no
    recruitment access at all. Ticked people are never hidden — losing sight of
    somebody you have already chosen is how a panel gets booked wrong. */
(function () {
  function wire(form) {
    var find = form.querySelector('.ivp-find'),
        dept = form.querySelector('.ivp-dept'),
        none = form.querySelector('.ivp-none');
    if (!find && !dept) return;
    function apply() {
      var q = (find && find.value || '').trim().toLowerCase(),
          d = (dept && dept.value) || '', shown = 0;
      form.querySelectorAll('.ivp-grp').forEach(function (g) {
        var any = 0;
        g.querySelectorAll('.ivp-row').forEach(function (r) {
          var box = r.querySelector('input[type="checkbox"]');
          var hit = (!q || (r.getAttribute('data-nm') || '').indexOf(q) >= 0)
                 && (!d || g.getAttribute('data-dept') === d);
          //  Always keep a chosen person visible.
          if (box && box.checked) hit = true;
          r.style.display = hit ? '' : 'none';
          if (hit) any++;
        });
        g.style.display = any ? '' : 'none';
        shown += any;
      });
      if (none) none.style.display = shown ? 'none' : '';
    }
    if (find) find.addEventListener('input', apply);
    if (dept) dept.addEventListener('change', apply);
    form.addEventListener('change', function (e) {
      if (e.target && e.target.type === 'checkbox') apply();
    });
    apply();
  }
  function init() { document.querySelectorAll('form').forEach(wire); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();

/*  ---- THE REQUIREMENT BUILDER (UAT A1) ------------------------------------
    Rows of "must have all of / any one of" + a comma list. Rows are joined by
    AND. A live preview under them shows the sentence being built, because the
    whole complaint was that people could not SEE what the requirement said:

        CSWIP 3.1 AND (B.E. Mechanical OR Diploma with 10 years)

    The server regenerates that same sentence from the same rows on save --
    this preview is a courtesy, never the source of what is stored. */
(function () {
  function sentence(box) {
    var parts = [], rows = [];
    box.querySelectorAll('.rqb-row').forEach(function (row) {
      var mode = row.querySelector('select').value,
          raw  = row.querySelector('input').value || '',
          items = raw.split(',').map(function (s) { return s.trim(); }).filter(Boolean);
      if (!items.length) return;
      rows.push({ mode: mode, items: items });
    });
    //  Must match hreq_req_groups_text() EXACTLY. A preview that disagrees with
    //  what is stored is worse than no preview: a plain "all of" list stays a
    //  comma list, because those two columns are material fields and rewriting
    //  an existing one would demand re-approval for a change nobody made.
    var single = rows.length === 1;
    rows.forEach(function (g) {
      if (g.items.length === 1) { parts.push(g.items[0]); return; }
      var joined = g.items.join(g.mode === 'ANY' ? ' OR ' : ', ');
      parts.push(single ? joined : '(' + joined + ')');
    });
    return parts.join(' AND ');
  }
  function sync(box) {
    var out = box.querySelector('.rqb-preview');
    if (!out) return;
    var s = sentence(box);
    out.innerHTML = s ? 'Reads as: <b>' + s.replace(/[<>&]/g, '') + '</b>' : '';
    //  Keep the field the save handler has always read in step with the rows.
    //  The server regenerates it from the rows regardless; this only means the
    //  form still carries the name, and a submit with scripting disabled does
    //  not silently blank an existing requirement.
    var mirror = box.getAttribute('data-rqb') === 'skills_grp'
               ? document.getElementById('hq_skills_text') : null;
    if (mirror) mirror.value = s;
    //  One row left is not removable: a builder you can empty into nothing
    //  leaves no way back to typing anything at all.
    var rows = box.querySelectorAll('.rqb-row');
    rows.forEach(function (r) {
      var del = r.querySelector('.rqb-del');
      if (del) del.style.visibility = rows.length > 1 ? '' : 'hidden';
    });
  }
  function wire(box) {
    box.addEventListener('input',  function () { sync(box); });
    box.addEventListener('change', function () { sync(box); });
    box.addEventListener('click', function (e) {
      var add = e.target.closest('.rqb-add'), del = e.target.closest('.rqb-del');
      if (add) {
        var first = box.querySelector('.rqb-row'), copy = first.cloneNode(true);
        copy.querySelector('input').value = '';
        copy.querySelector('select').selectedIndex = 0;
        first.parentNode.insertBefore(copy, add);
        copy.querySelector('input').focus();
        sync(box);
      } else if (del) {
        if (box.querySelectorAll('.rqb-row').length > 1) { del.closest('.rqb-row').remove(); sync(box); }
      }
    });
    sync(box);
  }
  function init() { document.querySelectorAll('[data-rqb]').forEach(wire); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();

// DEF-SAL-027 — jump links (#costing, #approvals …) must land BELOW the sticky top bar. Its height
// differs between a laptop (~70px) and a phone (~159px, it wraps), so measure it and publish it as
// --topbar-h for scroll-margin-top rules.
(function () {
  function measure() {
    var h = 0;
    document.querySelectorAll('.topbar, .topbar-slim').forEach(function (el) {
      var cs = window.getComputedStyle(el);
      if (cs.display === 'none' || (cs.position !== 'sticky' && cs.position !== 'fixed')) return;
      var r = el.getBoundingClientRect(); if (r.bottom > h) h = r.bottom;
    });
    if (h > 0) { document.documentElement.style.setProperty('--topbar-h', Math.round(h) + 'px'); document.documentElement.setAttribute('data-topbar-h', '1'); }
  }
  function init() { measure(); window.addEventListener('resize', measure); window.addEventListener('orientationchange', measure); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();

// DEF-SAL-003 — refuse a file the server would drop BEFORE it is sent: the person learns the limit
// at once instead of waiting for an upload that can never arrive.
(function () {
  document.addEventListener('change', function (ev) {
    var inp = ev.target;
    if (!inp || inp.tagName !== 'INPUT' || inp.type !== 'file' || !inp.files) return;
    //  The whole upload must fit the server's request limit (with a little room for the form),
    //  and each file the screen's own limit (data-max-bytes, e.g. 8 MB — exactly 8 MB is allowed).
    var max = parseInt((document.body && document.body.getAttribute('data-upload-max')) || '0', 10);
    var per = parseInt(inp.getAttribute('data-max-bytes') || '0', 10);
    if (!(max > 0) && !(per > 0)) return;
    var total = 0, big = 0; for (var i = 0; i < inp.files.length; i++) { total += inp.files[i].size; if (inp.files[i].size > big) big = inp.files[i].size; }
    var tooBig = (per > 0 && big > per) ? big : ((max > 0 && total > max * 0.98) ? total : 0);
    if (per > 0 && big > per) max = per;
    if (!tooBig) { inp.setCustomValidity(''); var old = inp.parentNode && inp.parentNode.querySelector('.upload-too-large'); if (old) old.parentNode.removeChild(old); return; }
    var mb = Math.floor(max / 1048576), have = (tooBig / 1048576).toFixed(1);
    var msg = 'That file is too large (' + have + ' MB) — the limit is ' + mb + ' MB. Choose a smaller file or compress it';
    //  Keep the choice but mark it wrong: Save is then refused with this reason (the form guard),
    //  instead of silently saving the rest without the file.
    inp.setCustomValidity(msg);
    var note = inp.parentNode && inp.parentNode.querySelector('.upload-too-large');
    if (!note && inp.parentNode) { note = document.createElement('div'); note.className = 'msg msg-error upload-too-large'; note.setAttribute('role', 'alert'); note.style.marginTop = '6px'; inp.parentNode.insertBefore(note, inp.nextSibling); }
    if (note) note.textContent = msg;
  }, true);
})();

// DEF-SAL-036 — put back what was typed before the session timed out. Fills boxes by name in the
// page's forms; list boxes (name="x[]") are filled in order into the rows that exist. A box the
// person has already changed is left alone. Says so at the top of the form.
(function () {
  var data = window.__formRetry;
  if (!data || typeof data !== 'object') return;
  function fill() {
    var done = 0, target = null;
    Object.keys(data).forEach(function (name) {
      var val = data[name];
      var list = Array.isArray(val) || (val && typeof val === 'object') ? Object.keys(val).map(function (k) { return val[k]; }) : null;
      var els = document.querySelectorAll('form [name="' + (list ? name + '[]' : name).replace(/"/g, '\\"') + '"]');
      if (!els.length && list) els = document.querySelectorAll('form [name="' + name.replace(/"/g, '\\"') + '"]');
      Array.prototype.forEach.call(els, function (el, i) {
        var v = list ? list[i] : val;
        if (v === undefined || v === null || el.type === 'hidden' || el.type === 'file' || el.type === 'password') return;
        //  A page that puts the typing back itself (the lead page's edit form) marks its area,
        //  so the other forms on it are not filled with what was typed into that one.
        if (el.closest && el.closest('[data-retry-skip]')) return;
        if (el.type === 'checkbox' || el.type === 'radio') {
          var want = list ? list.map(String).indexOf(String(el.value)) >= 0 : String(v) === String(el.value);
          if (el.checked !== want) { el.checked = want; done++; }
        } else if (String(el.value) !== String(v)) { el.value = String(v); done++; el.dispatchEvent(new Event('change', { bubbles: true })); }
        if (!target) target = el.form;
      });
    });
    if (done && target && !target.querySelector('.retry-note')) {
      var n = document.createElement('div'); n.className = 'msg msg-warning retry-note'; n.setAttribute('role', 'status');
      n.textContent = 'What you typed before you were signed out has been put back. Check it, then press the button again.';
      target.insertBefore(n, target.firstChild);
    }
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fill); else fill();
})();
// Record menus (owner test J5-01, 21 Nov 2026): the ⋯ menu and the stage menu on a
// record page are <details class="rec-menu">. Opening one closes any other; a click
// outside an open menu, or Esc, closes it. Shared here so every record page behaves
// the same.
(function () {
  "use strict";
  function openMenus() { return document.querySelectorAll('details.rec-menu[open]'); }
  document.addEventListener('toggle', function (e) {
    var d = e.target;
    if (!d || !d.matches || !d.matches('details.rec-menu') || !d.open) return;
    Array.prototype.forEach.call(openMenus(), function (o) { if (o !== d && !o.contains(d) && !d.contains(o)) o.open = false; });
  }, true);
  document.addEventListener('click', function (e) {
    Array.prototype.forEach.call(openMenus(), function (o) { if (!o.contains(e.target)) o.open = false; });
  });
  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') return;
    Array.prototype.forEach.call(openMenus(), function (o) {
      var hadFocus = o.contains(document.activeElement);
      o.open = false;
      var s = o.querySelector('summary'); if (s && hadFocus) s.focus();
    });
  });
})();

// ---- Punch from the phone bottom bar (owner, 22 Nov 2026 — Operations answer 3) ----------
//  "Ease of access to mark Punch in and punch out easily from mobile and laptop." The bottom
//  bar's Punch button (lib/areas.php area_bn_punch) drives the SAME punch bar at the top of the
//  page (lib/trust.php punch_bar): same photo, same location, same server checks — it only saves
//  the scroll. Where the page has no punch bar (the job page keeps its own check-in panel), the
//  link opens My Work at the punch bar instead.
(function () {
  document.addEventListener('click', function (e) {
    var a = e.target && e.target.closest ? e.target.closest('a[data-punch]') : null;
    if (!a) return;
    var bar = document.getElementById('punchBar');
    if (!bar) return;   // follow the link to /my-work#punchBar
    e.preventDefault();
    try { bar.scrollIntoView({ behavior: 'smooth', block: 'center' }); } catch (x) { bar.scrollIntoView(); }
    var photo = bar.querySelector('input[type=file][name=photo]');
    if (photo && !(photo.files && photo.files.length)) { photo.click(); return; }   // a photo is required first
    var next = a.getAttribute('data-punch');
    var btn = document.getElementById(next === 'EXIT' ? 'pbOut' : 'pbIn');
    if (btn && !btn.disabled) btn.click();
  });
})();

// Owner, 22 Nov 2026 (findings LR-05, 7e): "Copy" beside a phone number — a laptop cannot
// dial a tel: link, so the number is copied instead. Works without the clipboard API too.
(function () {
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest ? ev.target.closest('[data-copy]') : null;
    if (!b) return;
    ev.preventDefault();
    var txt = b.getAttribute('data-copy') || '', lab = b.querySelector('span');
    var done = function () { if (lab) { var was = lab.textContent; lab.textContent = 'Copied'; setTimeout(function () { lab.textContent = was; }, 1500); } };
    var fallback = function () {
      var ta = document.createElement('textarea'); ta.value = txt; ta.setAttribute('readonly', '');
      ta.style.position = 'fixed'; ta.style.opacity = '0'; document.body.appendChild(ta); ta.select();
      try { document.execCommand('copy'); done(); } catch (e) {} document.body.removeChild(ta);
    };
    if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(txt).then(done, fallback); else fallback();
  });
})();

// ---- GSTIN boxes marked data-gstin-check (owner test Q-15, 23 Nov 2026) ----
//  A pasted GSTIN can carry a no-break or zero-width space, a dash or lower case; they are
//  dropped as you type (the server does the same), and the GSTN check character is tested
//  at once, so a mistyped or made-up number is named before Save, not after.
(function () {
  var CS = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';
  function checkChar(f) {
    var sum = 0;
    for (var i = 0; i < 14; i++) { var c = CS.indexOf(f.charAt(i)); if (c < 0) return ''; var p = c * (i % 2 ? 2 : 1); sum += Math.floor(p / 36) + p % 36; }
    return CS.charAt((36 - sum % 36) % 36);
  }
  //  Owner test BL-07 (27 Nov 2026): "who already has this GSTIN?" is asked the moment a
  //  complete, valid GSTIN is typed or pasted — not only after the whole form is saved.
  //  Read-only; the server answers only those who would be told the same on Save.
  var whoTimer = null, whoSeq = 0;
  window.exaactGstinWho = function (gstin, exclude, cb) {
    if (whoTimer) clearTimeout(whoTimer);
    var seq = ++whoSeq;
    whoTimer = setTimeout(function () {
      if (!window.fetch) return;
      var body = new URLSearchParams(); body.append('gstin', gstin); body.append('exclude', String(exclude || 0));
      var m = document.querySelector('meta[name="csrf-token"]'); if (m) body.append('_csrf', m.getAttribute('content') || '');
      fetch('/gstin-who', { method: 'POST', body: body, credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (j) { if (seq === whoSeq && j) cb(j); })
        .catch(function () { /* the check on Save still runs */ });
    }, 350);
  };
  document.addEventListener('input', function (ev) {
    var g = ev.target; if (!g || !g.hasAttribute || !g.hasAttribute('data-gstin-check')) return;
    var raw = g.value || '', v = raw.toUpperCase().replace(/[^0-9A-Z]/g, '').substr(0, 15); if (v !== raw) g.value = v;
    var box = g.parentNode; if (!box) return;
    var hint = box.querySelector('.gstin-hint'), stOut = box.querySelector('.gstin-state'), who = box.querySelector('.gstin-who');
    var ok = v.length === 15 && checkChar(v.substr(0, 14)) === v.charAt(14);
    //  BL-03: the state is read from the GSTIN — show it, read-only, as soon as it is known.
    var states = window.EXAACT_GST_STATES || {};
    if (stOut) stOut.textContent = v.length >= 2 && states[v.substr(0, 2)] ? 'State: ' + states[v.substr(0, 2)] + ' (from the GSTIN)' : '';
    if (hint) hint.textContent = !v.length ? '' : (v.length !== 15 ? 'A GSTIN is 15 characters (' + v.length + ' typed).'
      : (ok ? 'Its check character is right.'
        : 'The last character does not match the rest — a typing mistake, or a made-up number. Copy it again from the GST certificate.'));
    if (!who) return;
    who.textContent = '';
    if (!ok) return;
    var pan = (g.getAttribute('data-gstin-pan') || '').toUpperCase();
    if (pan && v.substr(2, 10) !== pan) {
      who.textContent = 'This GSTIN carries the PAN ' + v.substr(2, 10) + ', but this record’s PAN is ' + pan + ' — a different PAN is a different company.';
      return;
    }
    if (g.hasAttribute('data-gstin-who')) window.exaactGstinWho(v, g.getAttribute('data-gstin-who'), function (j) {
      if ((g.value || '').toUpperCase().replace(/[^0-9A-Z]/g, '') === v) who.textContent = j.text || '';
    });
  });
})();

// ---- Customer match as you type, and the ✓ of the chosen customer (owner, 28 Nov 2026) ----
//  "If in quick lead when the name is typed and it matched to any of our existing customer it
//  shall show while typing itself that this customer exist, select it. Else is ok." A box with
//  data-cust-match="<selector of the form's customer field>" asks /customer-match (read-only,
//  the person's own client list) and offers "Use this customer"; the chosen one shows as
//  "✓ CL-0012 · Testline Pumps Pvt Ltd  change". A select with data-cust-chip shows the ✓ too.
(function () {
  function post(params, cb) {
    if (!window.fetch) return;
    var body = new URLSearchParams();
    Object.keys(params).forEach(function (k) { body.append(k, params[k]); });
    var m = document.querySelector('meta[name="csrf-token"]'); if (m) body.append('_csrf', m.getAttribute('content') || '');
    fetch('/customer-match', { method: 'POST', body: body, credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.ok ? r.json() : null; }).then(function (j) { if (j) cb(j); }).catch(function () {});
  }
  function anchorOf(field) {   // where the ✓ goes: after the searchable wrapper, else after the box
    var p = field.parentNode;
    return (p && p.className === 'ss-wrap') ? p : field;
  }
  function chipFor(field) {
    var a = anchorOf(field), c = a.nextElementSibling;
    if (c && c.classList && c.classList.contains('cm-chip')) return c;
    c = document.createElement('div'); c.className = 'cm-chip'; c.hidden = true; c.setAttribute('role', 'status');
    a.parentNode.insertBefore(c, a.nextSibling);
    return c;
  }
  function showChip(field, m) {
    var c = chipFor(field);
    c.textContent = '';
    if (!m) { c.hidden = true; return; }
    var t = document.createElement('span'); t.className = 'cm-ok'; t.textContent = '✓ ' + (m.code ? m.code + ' · ' : '') + m.name;
    var x = document.createElement('a'); x.href = '#'; x.className = 'cm-change'; x.textContent = 'change';
    x.addEventListener('click', function (ev) { ev.preventDefault(); setField(field, null); });
    c.appendChild(t); c.appendChild(document.createTextNode(' ')); c.appendChild(x); c.hidden = false;
  }
  function setField(field, m) {
    if (field.tagName === 'SELECT') {
      if (m) {
        var found = false;
        Array.prototype.forEach.call(field.options, function (o) { if (String(o.value) === String(m.id)) found = true; });
        if (!found) { var op = document.createElement('option'); op.value = m.id; op.textContent = m.name; field.appendChild(op); }
      }
      field._cmPicked = m || null;
      field.value = m ? String(m.id) : '';
      if (field.dataset.enh === '1' && field.parentNode && field.parentNode.className === 'ss-wrap') {
        var inp = field.parentNode.querySelector('input.form-control'); if (inp) inp.value = m ? m.name : '';
      }
      field.dispatchEvent(new Event('change', { bubbles: true }));
    } else {
      field._cmPicked = m || null;
      field.value = m ? String(m.id) : '';
    }
    showChip(field, m);
  }
  function hintFor(box) {
    var h = box.nextElementSibling;
    if (h && h.classList && h.classList.contains('cm-hint')) return h;
    h = document.createElement('div'); h.className = 'cm-hint'; h.hidden = true; h.setAttribute('aria-live', 'polite');
    box.parentNode.insertBefore(h, box.nextSibling);
    return h;
  }
  function wire(box) {
    var field = document.querySelector(box.getAttribute('data-cust-match'));
    if (!field) return;
    var hint = hintFor(box), timer = null, seq = 0;
    box.addEventListener('input', function () {
      //  The quick lead keeps the customer in a hidden field: typing another name lets it go.
      if (field.tagName !== 'SELECT' && field.value && field._cmPicked && (box.value || '').trim() !== field._cmPicked.name) setField(field, null);
      clearTimeout(timer);
      var v = (box.value || '').trim();
      if (v.length < 3 || field.value) { hint.hidden = true; hint.textContent = ''; return; }
      var my = ++seq;
      timer = setTimeout(function () {
        post({ name: v }, function (j) {
          if (my !== seq) return;
          var rows = (j && j.matches) || [];
          hint.textContent = '';
          if (!rows.length) { hint.hidden = true; return; }
          rows.slice(0, 3).forEach(function (m) {
            var row = document.createElement('div'); row.className = 'cm-row';
            var b = document.createElement('b'); b.textContent = m.name;
            row.appendChild(b);
            row.appendChild(document.createTextNode(' (' + [m.code, m.city].filter(Boolean).join(', ') + ') is already a customer — '));
            var u = document.createElement('button'); u.type = 'button'; u.className = 'btn small'; u.textContent = 'Use this customer';
            u.addEventListener('click', function () {
              setField(field, m);
              if (box.hasAttribute('data-cust-clear')) box.value = ''; else box.value = m.name;
              hint.hidden = true; hint.textContent = '';
            });
            row.appendChild(u); hint.appendChild(row);
          });
          hint.hidden = false;
        });
      }, 350);
    });
  }
  function chipOnChange(sel) {
    function refresh() {
      if (!sel.value) { sel._cmPicked = null; showChip(sel, null); return; }
      if (sel._cmPicked && String(sel._cmPicked.id) === String(sel.value)) { showChip(sel, sel._cmPicked); return; }
      post({ id: sel.value }, function (j) { if (j && j.customer && String(j.customer.id) === String(sel.value)) { sel._cmPicked = j.customer; showChip(sel, j.customer); } });
    }
    sel.addEventListener('change', refresh);
    if (sel.value) refresh();
  }
  function init() {
    Array.prototype.forEach.call(document.querySelectorAll('[data-cust-match]'), wire);
    Array.prototype.forEach.call(document.querySelectorAll('select[data-cust-chip]'), chipOnChange);
    //  The quick lead's hidden customer, kept on a page that came back (e.g. "Save anyway").
    Array.prototype.forEach.call(document.querySelectorAll('[data-cust-match]'), function (box) {
      var f = document.querySelector(box.getAttribute('data-cust-match'));
      if (f && f.tagName !== 'SELECT' && f.value) post({ id: f.value }, function (j) { if (j && j.customer) { f._cmPicked = j.customer; showChip(f, j.customer); } });
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();

// ---- Boxes in a row sit on one line (owner, 29 Nov 2026) --------------------
// In a form grid, a long label used to push its box lower than the boxes beside
// it. Every label in a row is given the height of the tallest one in that row,
// with its text sitting at the bottom, so the boxes line up. Nothing is hidden
// or shortened. Re-run whenever the layout can change: load, resize, a tab or
// step being opened, a conditional box appearing. A phone shows one box per row,
// so there is nothing to line up there.
(function () {
  var pending = false;
  function align() {
    pending = false;
    //  The short add / change forms (.inline-add: contracts, addresses) line up the same
    //  way (owner, 29 Nov 2026: "Contract number and Title box are not aligned").
    var grids = document.querySelectorAll('.form-grid, .inline-add');
    Array.prototype.forEach.call(grids, function (g) {
      var items = Array.prototype.filter.call(g.children, function (c) {
        return c.classList && c.classList.contains('ff') && !c.classList.contains('ff-wide') && !c.classList.contains('ff-check');
      });
      var labs = items.map(function (c) {
        var l = c.firstElementChild;
        return (l && l.tagName === 'LABEL') ? l : null;
      });
      labs.forEach(function (l) { if (l) { l.style.minHeight = ''; l.classList.remove('ff-lab-aligned'); } });
      g.classList.remove('ff-rows-aligned');
      if (window.innerWidth < 701) return;
      //  The boxes start under labels of one height, so the row lines up at the top —
      //  a grey note under one box then no longer lifts that box above its neighbours.
      if (g.classList.contains('inline-add')) g.classList.add('ff-rows-aligned');
      var rows = {};
      items.forEach(function (c, i) {
        if (!labs[i] || c.offsetParent === null) return;
        var top = Math.round(c.getBoundingClientRect().top);
        (rows[top] = rows[top] || []).push(labs[i]);
      });
      Object.keys(rows).forEach(function (t) {
        var r = rows[t]; if (r.length < 2) return;
        var h = 0; r.forEach(function (l) { h = Math.max(h, l.getBoundingClientRect().height); });
        r.forEach(function (l) { l.classList.add('ff-lab-aligned'); l.style.minHeight = Math.ceil(h) + 'px'; });
      });
    });
  }
  function soon() { if (!pending) { pending = true; (window.requestAnimationFrame || setTimeout)(align); } }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', soon); else soon();
  window.addEventListener('load', soon);
  window.addEventListener('resize', soon);
  document.addEventListener('click', function () { setTimeout(soon, 30); }, true);
  document.addEventListener('change', function () { setTimeout(soon, 30); }, true);
  window.alignFormRows = soon;
})();

// ---- One address form (owner, 29 Nov 2026) ----------------------------------
// City: pick it from the list, or "+ Add your city" opens a box to type one
// that is not listed (it is offered to everybody from then on). Type: choosing
// "Billing address" opens its GSTIN box (needed then) and drops the State box,
// because the State is read from the GSTIN. A link to #addr-edit-… opens that
// address's Edit. Nothing here decides what is saved — the server reads the
// same boxes on every screen (lib/address.php).
(function () {
  var ADD = '__add__';
  function syncCity(sel) {
    var box = document.getElementById(sel.getAttribute('data-city-pick'));
    if (!box) return;
    var adding = sel.value === ADD;
    box.hidden = !adding;
    var note = box.parentNode && box.parentNode.querySelector('.city-add-note');
    if (note) note.hidden = !adding;
    if (adding) { box.required = true; } else { box.required = false; box.value = ''; }
    return adding;
  }
  function syncType(sel) {
    var form = sel.closest('form'); if (!form) return;
    var bill = sel.value === 'BILLING';
    Array.prototype.forEach.call(form.querySelectorAll('[data-af-bill]'), function (el) {
      el.hidden = !bill;
      Array.prototype.forEach.call(el.querySelectorAll('input[name="gstin"]'), function (i) { i.required = bill; if (!bill) i.value = ''; });
    });
    Array.prototype.forEach.call(form.querySelectorAll('[data-af-state]'), function (el) { el.hidden = bill; });
    var btn = form.querySelector('button[type="submit"]');
    if (btn && !form.querySelector('input[name="addr"],input[name="loc"]')) btn.textContent = bill ? 'Add billing address' : 'Add address';
  }
  document.addEventListener('change', function (e) {
    var t = e.target;
    if (t && t.matches && t.matches('select[data-city-pick]')) { if (syncCity(t)) { var b = document.getElementById(t.getAttribute('data-city-pick')); if (b) b.focus(); } }
    if (t && t.matches && t.matches('select[data-af-type]')) syncType(t);
  });
  function init() {
    Array.prototype.forEach.call(document.querySelectorAll('select[data-city-pick]'), function (s) {
      var box = document.getElementById(s.getAttribute('data-city-pick'));
      if (box && s.value === ADD) { box.hidden = false; box.required = true; }
    });
    Array.prototype.forEach.call(document.querySelectorAll('select[data-af-type]'), syncType);
    var h = location.hash || '';
    if (/^#addr-edit-\d+$/.test(h)) {
      var d = document.querySelector(h);
      if (d && d.tagName === 'DETAILS') { d.open = true; setTimeout(function () { try { d.scrollIntoView({ behavior: 'smooth', block: 'start' }); } catch (_) {} }, 80); }
    }
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();

// ---- Operations top menus (owner, 29 Nov 2026 — OB-01 remark) ----------------------
//  "When one is clicked it opens the drop down and it does not close till it is
//  clicked again, and if all four are opened all remain open." Opening one now
//  closes the others; a click anywhere else, or Esc, closes them all.
(function () {
  function closeAll(except) {
    document.querySelectorAll('details.sxw-grp[open]').forEach(function (d) { if (d !== except) d.removeAttribute('open'); });
  }
  document.addEventListener('toggle', function (e) {
    var d = e.target; if (d && d.matches && d.matches('details.sxw-grp') && d.open) closeAll(d);
  }, true);
  document.addEventListener('click', function (e) {
    if (!e.target.closest || !e.target.closest('details.sxw-grp')) closeAll(null);
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeAll(null); });
})();


/* ---- Phone (owner's OK, 1 Dec 2026): the linked-records strip (Lead · Deal · Enquiry ·
        Quotation · Contract · …) folds into ONE line, "Linked records (n)", so the page's
        own title is on the first screen. Tap it to see all of them. Laptop unchanged. ---- */
(function () {
  function init() {
    var isPhone = window.matchMedia && window.matchMedia('(max-width:700px)').matches;
    //  Owner, 2 Dec 2026: for a field engineer the sales links (Lead · Deal · Enquiry · Invoice …)
    //  fold on a laptop too — one tap away, nothing removed.
    var fieldEng = document.body && document.body.classList.contains('inspector');
    if (!isPhone && !fieldEng) return;
    if (!isPhone) { foldChains(); return; }
    //  Any <details class="ph-fold" open> is open on a laptop and folded on a phone.
    document.querySelectorAll('details.ph-fold[open]').forEach(function (d) { d.removeAttribute('open'); });
    foldChains();
  }
  function foldChains() {
    document.querySelectorAll('nav.chain').forEach(function (nav) {
      if (nav.dataset.folded) return; nav.dataset.folded = '1';
      var n = nav.querySelectorAll('.chain-step:not(.chain-none)').length;
      var b = document.createElement('button'); b.type = 'button'; b.className = 'chain-fold-btn';
      b.setAttribute('aria-expanded', 'false');
      b.innerHTML = '<span>🔗 Linked records <b>(' + n + ')</b></span><span aria-hidden="true">▾</span>';
      nav.parentNode.insertBefore(b, nav); nav.classList.add('chain-folded');
      b.addEventListener('click', function () { var open = nav.classList.toggle('chain-folded') === false; b.setAttribute('aria-expanded', open ? 'true' : 'false'); });
    });
  }

  // ---- The step bar (lib/stepbar.php; owner, 2 Dec 2026) ----------------------
  // Tap a circle to open that step's detail below the row; tap it again to close
  // it. Left / Right arrows move between circles. One handler for every bar.
  function sbarSelect(bar, i) {
    var steps = bar.querySelectorAll('[data-sbar-i]'), panels = bar.querySelectorAll('.sbar-panel');
    for (var k = 0; k < steps.length; k++) {
      var on = k === i;
      steps[k].classList.toggle('sel', on);
      steps[k].setAttribute('aria-selected', on ? 'true' : 'false');
      steps[k].setAttribute('tabindex', (on || (i < 0 && k === 0)) ? '0' : '-1');
      if (panels[k]) panels[k].hidden = !on;
    }
  }
  document.addEventListener('click', function (e) {
    var b = e.target && e.target.closest ? e.target.closest('button[data-sbar-i]') : null; if (!b) return;
    var bar = b.closest('[data-sbar]'); if (!bar) return;
    sbarSelect(bar, b.classList.contains('sel') ? -1 : +b.getAttribute('data-sbar-i'));
  });
  document.addEventListener('keydown', function (e) {
    if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') return;
    var b = e.target && e.target.closest ? e.target.closest('button[data-sbar-i]') : null; if (!b) return;
    var bar = b.closest('[data-sbar]'); var steps = bar ? bar.querySelectorAll('[data-sbar-i]') : []; if (!steps.length) return;
    var i = +b.getAttribute('data-sbar-i') + (e.key === 'ArrowRight' ? 1 : -1);
    i = (i + steps.length) % steps.length; e.preventDefault(); sbarSelect(bar, i); steps[i].focus();
  });
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();

/* Owner, 3 Dec 2026: a KPI card whose name, number or note is cut short ("…")
   shows its full text when the mouse rests on it. */
(function(){function fill(){document.querySelectorAll('.kpi').forEach(function(c){if(c.hasAttribute('title'))return;
  var cut=false,parts=[];c.querySelectorAll('.k,.k-lab,.l,.v,.k-val,.d,.k-sub,.dd').forEach(function(e){var t=(e.textContent||'').trim();if(t)parts.push(t);
  if(e.scrollHeight-e.clientHeight>3||e.scrollWidth-e.clientWidth>1)cut=true;});if(cut)c.setAttribute('title',parts.join(' — '));});}
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',fill);else fill();window.addEventListener('resize',function(){clearTimeout(fill.t);fill.t=setTimeout(fill,300);});})();

/* ============================================================================
   G2 (owner, 5 Dec 2026, Q4): "← Back" takes ONE step back — to the exact screen you came
   from — and "⌂ Home" sits beside it on every page (views/layout_top.php draws both).
   The steps are remembered per browser tab (sessionStorage), so two tabs never mix.
   · A form you just saved is not a step: after Save, Back goes to the screen before the form.
   · Changing a filter on the same list replaces the step instead of adding one.
   · Opened directly (nothing remembered), Back goes to the screen's parent (data-parent).
   ============================================================================ */
(function () {
  var K = 'exTrail', P = 'exPosted', here = location.pathname + location.search, t = [];
  function load() { try { t = JSON.parse(sessionStorage.getItem(K) || '[]'); if (!Array.isArray(t)) t = []; } catch (e) { t = []; } }
  function save() { try { sessionStorage.setItem(K, JSON.stringify(t.slice(-40))); } catch (e) {} }
  function path(u) { return String(u).split('?')[0]; }
  function hasId(u) { return /[?&](id|call|job|q)=/.test(String(u)); }
  load();
  try { if (/\/login(\?|$)/.test(document.referrer || '')) t = []; } catch (e) {}
  var posted = null; try { posted = sessionStorage.getItem(P); sessionStorage.removeItem(P); } catch (e) {}
  if (posted && posted !== here && t.length && t[t.length - 1] === posted) t.pop();
  var top = t[t.length - 1];
  if (top !== here) {
    if (t.length > 1 && t[t.length - 2] === here) t.pop();                         // came back with the browser's own Back
    else if (top && path(top) === path(here) && !hasId(top) && !hasId(here)) t[t.length - 1] = here;   // same list, other filter
    else t.push(here);
  }
  save();
  document.addEventListener('submit', function (e) {
    var f = e.target; if (f && String(f.method || '').toLowerCase() === 'post') { try { sessionStorage.setItem(P, here); } catch (x) {} }
  }, true);
  var b = document.getElementById('pgBack');
  if (b) b.addEventListener('click', function (ev) {
    load();
    if (t.length > 1 && t[t.length - 1] === here) { ev.preventDefault(); t.pop(); var prev = t[t.length - 1]; save(); location.href = prev; }
  });
})();

/* ============================================================================
   G1 (owner, 5 Dec 2026): "↑ Top" — once you have scrolled down a long page a small round
   button at the bottom-right takes you back to the top; it sits above the + New button and
   the phone bottom bar, on phone, tablet and laptop.
   G3 (owner, 5 Dec 2026): a list wider than the screen gets a sideways scrollbar pinned to
   the bottom of the window while the list is in view — no need to scroll to the end of a
   long list to move sideways. One shared fix for every wide list.
   ============================================================================ */
(function () {
  function barH() {
    var h = 0; document.querySelectorAll('.sxw-bn, .botnav').forEach(function (n) {
      if (getComputedStyle(n).display === 'none' || getComputedStyle(n).position !== 'fixed') return;
      var r = n.getBoundingClientRect(); if (r.height && r.bottom >= window.innerHeight - 2) h = Math.max(h, r.height);
    }); return h;
  }
  // ---- G1 ↑ Top
  var up = document.createElement('button');
  up.type = 'button'; up.className = 'to-top'; up.id = 'toTop'; up.hidden = true;
  up.setAttribute('aria-label', 'Go to the top of the page'); up.title = 'Go to the top';
  up.innerHTML = '<span aria-hidden="true">↑</span>';
  up.addEventListener('click', function () { window.scrollTo({ top: 0, behavior: 'smooth' }); var m = document.querySelector('main'); if (m) { m.setAttribute('tabindex', '-1'); m.focus({ preventScroll: true }); } });
  document.body.appendChild(up);
  // ---- G3 floating sideways scrollbar
  var fl = document.createElement('div'); fl.className = 'hs-float'; fl.hidden = true; fl.setAttribute('aria-hidden', 'true');
  var inner = document.createElement('div'); fl.appendChild(inner); document.body.appendChild(fl);
  var cur = null, lock = false;
  function wrappers() {
    var out = [];
    document.querySelectorAll('main table').forEach(function (tb) {
      var p = tb.parentElement;
      while (p && p.tagName !== 'MAIN') {
        var ox = getComputedStyle(p).overflowX;
        if (ox === 'auto' || ox === 'scroll') { if (out.indexOf(p) < 0) out.push(p); break; }
        p = p.parentElement;
      }
    });
    return out;
  }
  var list = [];
  function place() {
    var vh = window.innerHeight, b = barH(), pick = null;
    for (var i = 0; i < list.length; i++) {
      var w = list[i]; if (w.scrollWidth - w.clientWidth < 8) continue;
      var r = w.getBoundingClientRect();
      if (r.top < vh - b - 40 && r.bottom > vh - b) { pick = w; break; }   // its own scrollbar is below the fold
    }
    if (pick !== cur) { if (cur) cur.removeEventListener('scroll', fromWrap); cur = pick; if (cur) cur.addEventListener('scroll', fromWrap, { passive: true }); }
    if (!cur) { fl.hidden = true; } else {
      var rr = cur.getBoundingClientRect();
      fl.hidden = false; fl.style.left = Math.max(0, rr.left) + 'px'; fl.style.width = Math.min(rr.width, window.innerWidth - Math.max(0, rr.left)) + 'px';
      fl.style.bottom = b + 'px'; inner.style.width = cur.scrollWidth + 'px'; inner.style.height = '1px';
      if (!lock) fl.scrollLeft = cur.scrollLeft;
    }
    // ↑ Top: shown after one screen of scrolling; above the bar, the floating scrollbar and a + New button
    var show = window.scrollY > Math.max(500, vh * 0.8); up.hidden = !show;
    if (show) {
      var off = b + (fl.hidden ? 0 : fl.offsetHeight) + 16;
      document.querySelectorAll('.fab-new').forEach(function (f) {
        var cs = getComputedStyle(f); if (cs.position !== 'fixed' || cs.display === 'none') return;
        var r2 = f.getBoundingClientRect(); if (r2.right > window.innerWidth - 90) off = Math.max(off, window.innerHeight - r2.top + 12);
      });
      up.style.bottom = off + 'px';
    }
  }
  function fromWrap() { if (lock || !cur) return; lock = true; fl.scrollLeft = cur.scrollLeft; requestAnimationFrame(function () { lock = false; }); }
  fl.addEventListener('scroll', function () { if (lock || !cur) return; lock = true; cur.scrollLeft = fl.scrollLeft; requestAnimationFrame(function () { lock = false; }); }, { passive: true });
  var tick = false; function sched() { if (tick) return; tick = true; requestAnimationFrame(function () { tick = false; place(); }); }
  function init() { list = wrappers(); place(); }
  window.addEventListener('scroll', sched, { passive: true });
  window.addEventListener('resize', function () { list = wrappers(); sched(); });
  document.addEventListener('toggle', function () { list = wrappers(); sched(); }, true);   // <details> opened
  document.addEventListener('click', function () { setTimeout(function () { list = wrappers(); sched(); }, 60); });   // tabs switched
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
  window.addEventListener('load', init);
})();

// ---------------------------------------------------------------------------
//  Tile numbers always readable (owner, 9 Dec 2026: "₹10.… or ₹3.5… is not at all valuable").
//  Every KPI tile prints its number big; when a number is wider than its tile, the number is
//  made smaller step by step until the WHOLE number fits — it is never cut off with "…".
//  If even the smallest size does not fit (a very narrow tile), it wraps onto two lines.
//  Runs on load, on resize and whenever a tile is redrawn (screens that update themselves).
// ---------------------------------------------------------------------------
(function () {
  var SEL = '.kpi .v, .kpi .k-val, .qcard .qn, .rec-kpi .v, .sx .sxk-v';
  var MIN = 15;
  //  Measured on the tile itself: with the number on one line, is it wider than its box? Only the
  //  number's style is changed (never the page's content), so redrawing watchers are not woken.
  function fit(el) {
    if (!el || !el.isConnected || el.offsetParent === null) return;
    el.style.fontSize = ''; el.style.whiteSpace = 'nowrap';
    var cs = getComputedStyle(el), base = parseFloat(cs.fontSize) || 36, size = base;
    //  Exact widths, not the browser's rounded ones: the browser cuts with "…" even when the number is a
    //  fraction of a pixel too wide (9 Dec: "₹64,95,2…", "₹7,95,185.…"). Keep 2px spare.
    var room = el.clientWidth - (parseFloat(cs.paddingLeft) || 0) - (parseFloat(cs.paddingRight) || 0) - 2;
    for (var i = 0; i < 8 && textW(el) > room && size > MIN; i++) {
      size = Math.max(MIN, Math.floor(size * room / textW(el) * 10) / 10);
      el.style.fontSize = size + 'px';
    }
    if (textW(el) > room) el.style.whiteSpace = 'normal';   // a very narrow tile: two lines, never "…"
    if (!el.title) { var t = el.textContent.trim(); if (t) el.title = t; }
  }
  function textW(el) {   // the number's own drawn width, to a fraction of a pixel
    var r = document.createRange(); r.selectNodeContents(el); return r.getBoundingClientRect().width;
  }
  function all() { document.querySelectorAll(SEL).forEach(fit); }
  var t = null; function soon() { if (t) return; t = setTimeout(function () { t = null; all(); }, 80); }
  function init() {
    all();
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(all);
    if (window.MutationObserver) new MutationObserver(function (ms) {
      for (var i = 0; i < ms.length; i++) { var n = ms[i].target; if (n.nodeType !== 1) n = n.parentNode;
        if (n && n.closest && (n.closest('.kpi, .qcard, .rec-kpi, .sx') || (n.querySelector && n.querySelector('.kpi, .qcard')))) { soon(); return; } }
    }).observe(document.body, { childList: true, subtree: true, characterData: true });
  }
  window.addEventListener('resize', soon);
  window.addEventListener('load', all);
  document.addEventListener('toggle', soon, true);
  document.addEventListener('click', function () { setTimeout(soon, 60); });
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();

// ---------------------------------------------------------------------------
//  A wide table scrolls inside its own box (owner, 9 Dec 2026: on a tablet or a
//  small laptop the Users and Complaints tables pushed the whole page sideways).
//  Each data table is put once in a <div class="tbl-scroll"> unless something
//  around it already scrolls. On a phone the same tables still show as cards.
// ---------------------------------------------------------------------------
(function () {
  function wrap() {
    document.querySelectorAll('table.dt, table.grid, table.tbl, table.rtable').forEach(function (t) {
      var p = t.parentElement;
      if (!p || t.dataset.tblWrapped || p.classList.contains('tbl-scroll')) return;
      var ox = getComputedStyle(p).overflowX;
      if (ox === 'auto' || ox === 'scroll') return;
      t.dataset.tblWrapped = '1';
      var d = document.createElement('div'); d.className = 'tbl-scroll';
      p.insertBefore(d, t); d.appendChild(t);
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', wrap); else wrap();
})();
