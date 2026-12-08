<?php
  $act = activity_options_by_sbu();
  // Dates already on the call, padded so the coordinator always has a spare box.
  $curDates = call_dates_parse($call['inspection_dates'] ?? '');
  if (!$curDates && !empty($call['inspection_required_date'])) $curDates = [$call['inspection_required_date']];
  $curWd = array_filter(array_map('intval', explode(',', (string)($call['schedule_weekdays'] ?? ''))));
  //  Red-* boxes (owner, 28/29 Nov 2026): checked by Next/Save in the browser and
  //  again on the server (call_required_problems). On an old call a box that was
  //  never filled is not demanded — only a new call, or emptying one, is stopped.
  $reqF = function_exists('call_required_fields') ? call_required_fields() : [];
  $rq = function ($k) use ($reqF, $isEdit, $call) {
      if (!isset($reqF[$k])) return '';
      return (!$isEdit || trim((string)($call[$k] ?? '')) !== '') ? ' data-required' : '';
  };
  $ex = credit_explainer($call['ibo_office_id'] ?? (current_user()['home_office_id'] ?? null), $call['executing_office_id'] ?? null);
?>
<div class="master-head">
  <div><h1><?= $isEdit ? 'Edit ' . e(Tl('call')) . ' ' . e($call['call_code']) : ucfirst(T_NEW('call')) ?></h1>
    <p class="sub" style="margin:2px 0 0">Create a new <?= e(Tl('call')) ?> for a <?= e(Tl('client')) ?> <?= e(Tl('quote')) ?> / order. Boxes marked <span class="req">*</span> must be filled.</p></div>
</div>
<?php if (!empty($error)): ?><div class="msg msg-error" id="call_err"><?= e($error) ?></div><?php endif; ?>
<?php // A message at the top of a form this long, with nothing marked on the form
      // itself, reads as "Save is not working". Ring the boxes that stopped it and
      // put the person in front of the first one. ?>
<?php if (!empty($errorFields)): ?>
<script>
// Deferred: this block sits at the TOP of the form, so the fields it has to
// mark do not exist yet when it runs.
document.addEventListener('DOMContentLoaded', function () {
  var names = <?= json_encode(array_values((array)$errorFields)) ?>;
  var first = null;
  names.forEach(function (n) {
    var el = document.querySelector('[name="' + n + '"]');
    if (!el) return;
    // the searchable dropdowns hide the real select, so mark what is on screen
    var box = el.parentNode && el.parentNode.querySelector('input.form-control');
    var mark = box || el;
    mark.classList.add('field-bad');
    var ff = mark.closest('.ff');
    if (ff) ff.classList.add('ff-bad');
    if (!first) first = mark;
    // A field inside a section the form keeps collapsed cannot be filled in
    // while it is hidden — open whatever it lives in.
    for (var n = mark; n && n !== document.body; n = n.parentNode)
      if (n.style && n.style.display === 'none') n.style.display = '';
    var clear = function () { mark.classList.remove('field-bad'); if (ff) ff.classList.remove('ff-bad'); };
    mark.addEventListener('input', clear);
    mark.addEventListener('change', clear);
    el.addEventListener('change', clear);
  });
  // If the first bad box sits on a tab that is not the open one, switch to it —
  // otherwise the person is looking at a page with no visible error.
  if (first) {
    var pane = first.closest('[data-tab]');
    if (pane) {
      var label = pane.getAttribute('data-tab');
      var bar = pane.closest('[data-tabs]');
      bar = bar ? bar.previousElementSibling : null;   // the tab bar the engine inserts
      if (bar && bar.classList.contains('tabbar')) {
        Array.prototype.forEach.call(bar.querySelectorAll('.tabbtn'), function (b) {
          var t = ((b.querySelector('.st-lab') || b).textContent || '').replace(/\s+/g, ' ').trim();
          if (t === (label || '').replace(/\s+/g, ' ').trim()) b.click();
        });
      }
    }
  }
  var msg = document.getElementById('call_err');
  if (msg) msg.scrollIntoView({ behavior: 'smooth', block: 'center' });
  if (first) setTimeout(function () { try { first.focus({ preventScroll: true }); } catch (e) { first.focus(); } }, 350);
});
</script>
<?php endif; ?>

<?php if (!$isEdit && !empty($call['_copy_of'])): //  "Copy this call" (owner, 6 Dec 2026, decision I) ?>
<div class="panel" role="status" style="border-left:4px solid var(--brand)">
  Copied from <?= e(Tl('call')) ?> <b><?= e($call['_copy_of']) ?></b> — the same <?= e(Tl('client')) ?>, contract, line, vendor, site, offices, rate and unit.
  <b>Type the new dates.</b> A new number is given when you save, and every check of this form applies.
</div>
<?php endif; ?>
<form method="post" action="<?= $isEdit ? '/call-edit?id=' . (int)$call['id'] : '/call-new' ?>" class="panel">
<?php // R9 — optimistic-lock baseline: the row version this form was opened against, so
      // a concurrent save by someone else is refused instead of silently overwritten. ?>
<input type="hidden" name="row_version" value="<?= e($call['updated_at'] ?? '') ?>">
<?php // Owner, 6 Dec 2026 — opened from a client's portal request or a won deal: linked to it on save. ?>
<?php if (!$isEdit && (int)($call['from_request'] ?? 0) > 0): ?>
  <input type="hidden" name="from_request" value="<?= (int)$call['from_request'] ?>">
  <p class="msg msg-info" style="margin:0 0 10px">Filled in from the <?= e(Tl('client')) ?>’s portal request. Check it, add the unit rate and anything missing, then save — the request is linked to this <?= e(Tl('call')) ?> when you save.</p>
<?php endif; ?>
<?php if (!$isEdit && (int)($call['from_opp'] ?? 0) > 0): ?>
  <input type="hidden" name="from_opp" value="<?= (int)$call['from_opp'] ?>">
  <p class="msg msg-info" style="margin:0 0 10px">Filled in from the won <?= e(Tl('opportunity')) ?>. Check it, add the unit rate and anything missing, then save — the <?= e(Tl('opportunity')) ?> is linked to this <?= e(Tl('call')) ?> when you save.</p>
<?php endif; ?>

<?php // OA-01.3 (owner, 29 Nov 2026) — Save on every step, grey until every * box is filled. ?>
<div data-tabs data-tabs-key="callform" data-tabs-style="stepper" data-tabs-save="ready"<?= $isEdit ? ' data-tabs-save-hint="Save keeps every step as it is — you do not need to go through the rest."' : '' ?> class="form-tabs">
<section class="fs-pane" data-tab="<?= e(T('client')) ?> &amp; <?= e(Tl('quote')) ?>">
  <h3 class="tab-sub" style="margin-top:0">1. <?= e(T('client')) ?> &amp; <?= e(Tl('quote')) ?></h3>
  <?php // §b — a party added in a hurry has a name and nothing else. Say so here,
        // while the client is still on the phone, rather than three weeks later
        // when the engineer is at the gate with nobody to ring. ?>
  <div id="party_gaps" style="display:none;margin:0 0 12px"></div>
  <div class="form-grid">
    <div class="ff"><label><?= e(T('client')) ?><span class="req" aria-hidden="true">*</span> <a href="#" class="addlink" data-qa="client">+ Add new</a></label>
      <select class="form-control searchable" id="client_sel" name="client_id"<?= $rq('client_id') ?>><option value="">—</option>
        <?php foreach ($clients as $c): ?><option value="<?= (int)$c['id'] ?>" <?= ($call && $call['client_id']==$c['id'])?'selected':'' ?>><?= e(pname($c)) ?></option><?php endforeach; ?>
      </select>
      <?php // OA-03 (owner, 29 Nov 2026): the client's status shows the moment it is
            //  picked — not only when Save is pressed. Facts only: status, reason,
            //  the date of their last call. ?>
      <div class="msg cf-flag" id="client_flag" hidden></div>
      <script>(function(){ var F = <?= json_encode(call_client_flags($clients) ?: new stdClass, JSON_UNESCAPED_UNICODE) ?>, isEdit = <?= $isEdit ? 'true' : 'false' ?>,
        c = document.getElementById('client_sel'), box = document.getElementById('client_flag'); if (!c || !box) return;
        var show = function(){ var f = F[c.value]; box.className = 'msg cf-flag';
          if (!c.value || !f) { box.hidden = !c.value; if (c.value) { box.classList.add('msg-info'); box.textContent = 'No earlier <?= e(Tl('call')) ?> for this <?= e(Tl('client')) ?>.'; } return; }
          var t = f.txt || '';
          if (f.lvl === 'stop') { box.classList.add(isEdit ? 'msg-warning' : 'msg-error'); t = (isEdit ? 'Note: ' : '⛔ ') + t + (isEdit ? ' Editing this <?= e(Tl('call')) ?> is still allowed.' : ''); }
          else box.classList.add('msg-info');
          if (f.last) t += (t ? ' ' : '') + 'Last <?= e(Tl('call')) ?>: ' + f.last + '.';
          box.textContent = t; box.hidden = false; };
        c.addEventListener('change', show); show(); })();</script></div>
    <div class="ff"><label><?= e(T('quote')) ?> <span class="muted">— what was sold</span></label>
      <select class="form-control searchable" id="quote_sel" name="quotation_id" data-cur="<?= (int)($call['quotation_id'] ?? 0) ?>">
        <option value="">— pick a <?= e(Tl('client')) ?> first —</option>
      </select>
      <small class="muted">Accepted, approved or sent <?= e(Tlp('quote')) ?> for this <?= e(Tl('client')) ?>.</small></div>
    <?php // Read-only ONLY while a quotation is driving it. On a direct call there
          // is no cascade to fill it, and a call drawing down against a live ARC
          // still has a contract number the client will quote back at you — a
          // locked, permanently blank box made that impossible to record. ?>
    <?php // One quotation → one contract → many calls. A call INHERITS its contract
          //  number and never creates a new one, so once it is carried from the
          //  contract the box is locked. It stays typeable only for a genuinely
          //  direct call / ARC draw-down that has no contract yet. ?>
    <?php $cnInherited = trim((string)($call['contract_number'] ?? '')) !== ''; ?>
    <div class="ff"><label>Contract number <span class="muted" id="cn_hint"><?= $cnInherited ? '— inherited from the contract' : '— from the ' . e(Tl('quote')) ?></span></label>
      <input class="form-control" id="contract_no" name="contract_number" value="<?= e($call['contract_number'] ?? '') ?>"
             <?= $cnInherited ? 'readonly style="background:var(--soft)"' : '' ?>
             placeholder="pick a <?= e(Tl('quote')) ?>, or type it for a direct <?= e(Tl('call')) ?>">
      <small class="muted" id="cn_note" style="display:none">Typed by hand — no <?= e(Tl('quote')) ?> is driving this <?= e(Tl('call')) ?>.</small>
      <?php if ($cnInherited): ?><small class="muted">A <?= e(Tl('call')) ?> inherits its contract number — it never creates a new one.</small><?php endif; ?>
      <?php // OA-07 (owner, 29 Nov 2026): a number not in the register (or a contract not
            //  yet opened, for Master Admin) is saved only after this tick. ?>
      <?php if (!empty($contractAck['field'])): ?>
        <label class="chk" style="margin-top:6px"><input type="checkbox" name="<?= e($contractAck['field']) ?>" value="1"> <?= e($contractAck['text']) ?></label>
      <?php endif; ?></div>

    <div class="ff ff-wide"><label>Line item on the <?= e(Tl('quote')) ?> <span class="muted">— which part of the order this <?= e(Tl('call')) ?> draws on</span></label>
      <select class="form-control searchable" id="qline_sel" name="quote_line_id" data-cur="<?= (int)($call['quote_line_id'] ?? 0) ?>">
        <option value="">— whole <?= e(Tl('quote')) ?> —</option>
      </select></div>

    <?php // The site is very often the client's own premises — a manufacturer who
          // buys inspection of their own works. That partner is a client AND the
          // site, so it is offered here in one tick rather than making somebody
          // go and flag the client as a vendor first. ?>
    <div class="ff"><label><?= e(T('vendor')) ?> / <?= e(Tl('manufacturer')) ?> (site)<span class="req" aria-hidden="true">*</span> <a href="#" class="addlink" data-qa="vendor">+ Add new</a></label>
      <select class="form-control searchable" id="vendor_sel" name="vendor_id"<?= $rq('vendor_id') ?>><option value="">—</option>
        <?php foreach ($vendors as $v): ?><option value="<?= (int)$v['id'] ?>" data-office="<?= (int)($v['home_branch_id'] ?? 0) ?>" <?= ($call && $call['vendor_id']==$v['id'])?'selected':'' ?>><?= e(pname($v)) ?></option><?php endforeach; ?>
      </select>
      <label class="chk" style="margin-top:5px"><input type="checkbox" id="site_is_client">
        Inspection is at the <?= e(Tl('client')) ?>'s own premises</label>
      <small class="muted">Pick the <?= e(Tl('vendor')) ?> / site, or tick the box if the inspection is at the <?= e(Tl('client')) ?>'s own works.</small>
      <small class="muted" id="sic_note" style="display:none">The <?= e(Tl('client')) ?> is recorded as the site too.</small>
      <small class="muted" id="vendor_q_note" hidden></small></div>
    <?php //  Owner, 1 Dec 2026 (phone screens): the optional references fold under one line so the
          //  boxes that must be filled stay together. Open when anything in it is already filled
          //  or needs attention. Every box is still here. ?>
    <?php $optOpen = !empty($dupRef) || trim((string)($call['client_call_ref'] ?? '') . ($call['offered_scope'] ?? '') . ($call['folder_link'] ?? '') . ($call['supply_po_ref'] ?? '')) !== ''
                     || (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'); ?>
    <details class="ff ff-wide opt-fold"<?= $optOpen ? ' open' : '' ?>>
    <summary>Optional — <?= e(Tl('client')) ?>'s references (call no., purchase orders, lot, shared folder)</summary>
    <div class="form-grid">
    <?php //  TPIA Phase 1 (owner, 25 Nov 2026) — typed by our coordinator from the
          //  client's request. All optional; a new lot or stage is a new call. ?>
    <div class="ff"><label for="client_call_ref"><?= e(T('client')) ?>'s inspection call no. <span class="muted">— optional</span></label>
      <input class="form-control" id="client_call_ref" name="client_call_ref" maxlength="80" value="<?= e($call['client_call_ref'] ?? '') ?>" placeholder="e.g. IC-778">
      <small class="muted">The number the <?= e(Tl('client')) ?> gave this request. Searchable; a repeat only warns.</small></div>
    <?php //  Order chain — other POs (owner, 25 Nov 2026, Q1 Option B). One line per
          //  link: who ordered on whom, the PO no. and the role of the party ordered
          //  on. All optional; empty lines are ignored. The PO above stays the main PO.
          if (function_exists('pochain_roles')):
            $pcRoles = pochain_roles();
            if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['pc_present'])) {
                $pcRows = [];
                $pcN = max(count((array)($_POST['pc_by'] ?? [])), count((array)($_POST['pc_po'] ?? [])));
                for ($i = 0; $i < $pcN; $i++) $pcRows[] = ['placed_by' => (string)(($_POST['pc_by'] ?? [])[$i] ?? ''), 'placed_on' => (string)(($_POST['pc_on'] ?? [])[$i] ?? ''),
                    'po_no' => (string)(($_POST['pc_po'] ?? [])[$i] ?? ''), 'role_code' => (string)(($_POST['pc_role'] ?? [])[$i] ?? '')];
            } else $pcRows = !empty($call['id']) ? pochain_lines((int)$call['id']) : [];
            $pcRows[] = ['placed_by' => '', 'placed_on' => '', 'po_no' => '', 'role_code' => '']; ?>
    <div class="ff ff-wide" id="po_chain">
      <input type="hidden" name="pc_present" value="1">
      <label>Purchase orders <span class="muted">— optional</span></label>
      <small class="muted" style="display:block;margin-bottom:6px">When the order passed through several hands, e.g. IOCL → L&amp;T → KSB → ABC Castings: one line per order. The PO above stays the main one.</small>
      <div class="ff" style="max-width:420px;margin:0 0 10px"><label for="supply_po_ref">Main PO no. <span class="muted">— the <?= e(Tl('client')) ?>'s PO on the <?= e(Tl('manufacturer')) ?>; optional</span></label>
        <input class="form-control" id="supply_po_ref" name="supply_po_ref" maxlength="80" value="<?= e($call['supply_po_ref'] ?? '') ?>" placeholder="e.g. PO-4587">
        <small class="muted">Printed as the P.O. on every <?= e(Tl('report')) ?> of this <?= e(Tl('call')) ?>.</small></div>
      <div id="pc_rows">
        <?php foreach ($pcRows as $pr): ?>
        <div class="pc-row">
          <div class="pc-cell"><span class="pc-lab">Placed by</span><input class="form-control" name="pc_by[]" maxlength="150" value="<?= e($pr['placed_by']) ?>" placeholder="e.g. IOCL" aria-label="Placed by"></div>
          <div class="pc-cell"><span class="pc-lab">Placed on</span><input class="form-control" name="pc_on[]" maxlength="150" value="<?= e($pr['placed_on']) ?>" placeholder="e.g. L&amp;T" aria-label="Placed on"></div>
          <div class="pc-cell"><span class="pc-lab">PO no.</span><input class="form-control" name="pc_po[]" maxlength="80" value="<?= e($pr['po_no']) ?>" placeholder="e.g. PO-IOC-1001" aria-label="PO no."></div>
          <div class="pc-cell"><span class="pc-lab">Role of "placed on"</span><select class="form-control" name="pc_role[]" aria-label="Role of the party ordered on">
            <option value="">—</option>
            <?php foreach ($pcRoles as $rk => $rl): ?><option value="<?= e($rk) ?>" <?= (string)$pr['role_code'] === (string)$rk ? 'selected' : '' ?>><?= e($rl) ?></option><?php endforeach; ?>
          </select></div>
          <button type="button" class="btn small secondary pc-del" title="Clear this line" aria-label="Clear this line">✕</button>
        </div>
        <?php endforeach; ?>
      </div>
      <button type="button" class="btn small secondary" id="pc_add" style="margin-top:6px">+ Add another PO</button>
    </div>
    <style>
      #po_chain .pc-row{display:grid;grid-template-columns:1fr 1fr 1fr 1fr auto;gap:8px;align-items:end;margin-bottom:8px}
      #po_chain .pc-cell{min-width:0}
      #po_chain .pc-lab{display:block;font-size:11.5px;color:var(--muted);margin-bottom:2px}
      @media (max-width:700px){
        #po_chain .pc-row{grid-template-columns:1fr;gap:6px;padding:8px;border:1px solid var(--border);border-radius:8px}
        #po_chain .pc-del{justify-self:start}
      }
    </style>
    <script>
    (function(){
      var box = document.getElementById('pc_rows'), add = document.getElementById('pc_add');
      if (!box || !add) return;
      add.addEventListener('click', function(){
        var rows = box.querySelectorAll('.pc-row'); var c = rows[rows.length-1].cloneNode(true);
        c.querySelectorAll('input').forEach(function(i){ i.value=''; }); c.querySelectorAll('select').forEach(function(s){ s.selectedIndex=0; });
        box.appendChild(c); var f = c.querySelector('input'); if (f) f.focus();
      });
      box.addEventListener('click', function(ev){
        var b = ev.target.closest('.pc-del'); if (!b) return;
        var row = b.closest('.pc-row');
        if (box.querySelectorAll('.pc-row').length > 1) row.remove();
        else { row.querySelectorAll('input').forEach(function(i){ i.value=''; }); row.querySelectorAll('select').forEach(function(s){ s.selectedIndex=0; }); }
      });
    })();
    </script>
    <?php endif; ?>
    <div class="ff ff-wide"><label for="offered_scope">Lot / stage / quantity offered <span class="muted">— optional</span></label>
      <input class="form-control" id="offered_scope" name="offered_scope" maxlength="255" value="<?= e($call['offered_scope'] ?? '') ?>" placeholder="e.g. Lot 1 — 40 of 100 valves, final stage">
      <small class="muted">From the <?= e(Tl('client')) ?>'s request. Shown on the <?= e(Tl('call')) ?>, its <?= e(Tlp('job')) ?> and <?= e(Tlp('report')) ?>.</small></div>
    <?php if (!empty($dupRef)): ?>
    <div class="ff ff-wide" id="dup_ref_box"><div class="msg msg-warning" style="margin:0">
      <b><?= e(T('client')) ?>'s call no. <?= e($dupRef['ref']) ?> is already on <?= count($dupRef['rows']) + (int)$dupRef['hidden'] ?> other <?= e(Tl('call')) ?><?= count($dupRef['rows']) + (int)$dupRef['hidden'] === 1 ? '' : 's' ?>:</b>
      <?php foreach ($dupRef['rows'] as $i => $dr): ?><?= $i ? ', ' : ' ' ?><a href="/call?id=<?= (int)$dr['id'] ?>" target="_blank" rel="noopener"><?= e($dr['call_code']) ?></a><?php endforeach; ?>
      <?php if ((int)$dupRef['hidden'] > 0): ?> <span class="muted">(+<?= (int)$dupRef['hidden'] ?> outside your branch)</span><?php endif; ?>.
      Nothing is merged. If this is a separate request (another lot or stage), tick below and save again.
      <label class="chk" style="margin-top:6px"><input type="checkbox" name="client_ref_dup_ok" value="1"> Save anyway — this is a separate <?= e(Tl('call')) ?></label>
    </div></div>
    <?php endif; ?>
    <div class="ff ff-wide"><label>Shared folder / drive link <span class="muted">— the client's papers and our working files</span></label>
      <input class="form-control" type="url" name="folder_link" value="<?= e($call['folder_link'] ?? '') ?>" placeholder="https://…  (SharePoint, Google Drive, OneDrive)">
      <small class="muted">Travels with the <?= e(Tl('job')) ?>, so the <?= e(Tl('engineer')) ?> gets it too.</small></div>
    </div></details>
  </div>

</section>
<section class="fs-pane" data-tab="What's inspected">
  <h3 class="tab-sub" style="margin-top:0">2. What is being inspected <span class="muted">— filled from the <?= e(Tl('quote')) ?>, change if this <?= e(Tl('call')) ?> differs</span></h3>
  <div class="form-grid">
    <div class="ff"><label><?= e(T('sbu')) ?><span class="req" aria-hidden="true">*</span></label>
      <select class="form-control" id="sbu_sel" name="sbu"<?= $rq('sbu') ?>><option value="">—</option>
        <?php foreach (lk_options_or('sbu', OPS_SBUS) as $k=>$v): ?><option value="<?= e($k) ?>" <?= ($call && $call['sbu']===$k)?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?>
      </select>
      <?php // Owner, 29 Nov 2026 — said beside the box when the quotation cannot settle it. ?>
      <div class="msg msg-warning" id="sbu_q_note" hidden style="margin:6px 0 0;padding:6px 10px;font-size:12.5px"></div></div>
    <div class="ff"><label>Activity code<span class="req" aria-hidden="true">*</span> <a href="#" class="addlink" data-qa="activity">+ Add new</a></label>
      <select class="form-control" id="activity_sel" name="activity_id"<?= $rq('activity_id') ?>><option value="">— pick <?= e(T('sbu')) ?> first —</option>
        <?php if ($call && ($call['activity_id']??null)) { $curAct = lk_value($call['activity_id']); if ($curAct) echo '<option value="'.(int)$curAct['id'].'" selected>'.e($curAct['label']).'</option>'; } ?>
      </select></div>
    <?php // §svc — the TPIA service line. It leads the form because it decides
          //  the report format the job will be given: pick "Vendor Audit" and the
          //  job is allocated the Vendor Audit Report format, and so on. Only the
          //  services switched on for this install appear.
          $svcFmt = [];
          foreach (svc_catalog() as $__s) {
              if (function_exists('svc_globally_active') && !svc_globally_active($__s['code'])) continue;
              $__pc = function_exists('svc_report_primary') ? svc_report_primary($__s['code']) : '';
              if ($__pc !== '') { $__nm = ops_val("SELECT name FROM report_types WHERE code=?", [$__pc]); $svcFmt[$__s['code']] = ['code' => $__pc, 'name' => $__nm ?: $__pc]; }
          } ?>
    <div class="ff"><label>Service line <span class="muted">(sets the report format)</span></label>
      <select class="form-control" id="service_sel" name="service_code"><option value="">—</option>
        <?php foreach (svc_catalog() as $__s): if (function_exists('svc_globally_active') && !svc_globally_active($__s['code'])) continue; ?>
          <option value="<?= e($__s['code']) ?>" <?= ($call && ($call['service_code']??'')===$__s['code'])?'selected':'' ?>><?= e($__s['name']) ?></option>
        <?php endforeach; ?>
      </select>
      <p class="muted" id="svc_fmt_hint" style="margin:6px 0 0;font-size:12px"></p>
      <script>
        window.SVC_FMT = <?= json_encode($svcFmt) ?>;
        (function(){ var sel=document.getElementById('service_sel'), h=document.getElementById('svc_fmt_hint');
          function upd(){ var f=window.SVC_FMT[sel.value];
            h.innerHTML = f ? ('→ Report format: <strong>'+f.name+'</strong> ('+f.code+') — allocated automatically. You can still tick different reports below.') : ''; }
          if(sel){ sel.addEventListener('change',upd); upd(); }
        })();
      </script>
    </div>
    <div class="ff"><label>Type of inspection<span class="req" aria-hidden="true">*</span> <span class="muted">(narrows to the <?= e(Tl('client')) ?>'s types)</span></label>
      <select class="form-control searchable" id="insp_sel" name="inspection_type"<?= $rq('inspection_type') ?>><option value="">—</option>
        <?php [$inspOpts, $inspCur] = call_inspection_type_options($call['inspection_type'] ?? ''); // OK-08 — the saved type always has its option
              foreach ($inspOpts as $k=>$v): ?><option value="<?= e($k) ?>" <?= ($inspCur !== '' && $inspCur === (string)$k)?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?>
        <option value="OTHER" <?= ($call && ($call['inspection_type']??'')==='OTHER')?'selected':'' ?>>Other (type below)…</option>
      </select>
      <input class="form-control" id="insp_other" name="inspection_type_other" value="<?= e($call['inspection_type_other'] ?? '') ?>" placeholder="Other inspection type" style="margin-top:6px;<?= ($call && ($call['inspection_type']??'')==='OTHER')?'':'display:none' ?>"></div>
    <div class="ff"><label>Product category <a href="#" class="addlink" data-qa="product">+ Add new</a></label>
      <select class="form-control searchable" id="product_sel" name="product_category"><option value="">—</option>
        <?php foreach (lk_options_or('product', PRODUCT_CATS) as $k=>$v): ?><option value="<?= e($k) ?>" <?= ($call && $call['product_category']===$k)?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?>
      </select></div>
    <?php //  Owner, 8 Dec 2026 — the product to inspect (Tubes, Pressure vessels …), the items under the group. Picking one sets its group. ?>
    <?php if (function_exists('pitem_groups') && pitem_groups()): ?>
    <div class="ff"><label for="pitem_sel">Product to inspect</label>
      <select class="form-control searchable" id="pitem_sel" name="product_item_id"><option value="">—</option><?= pitem_options_html((int)($call['product_item_id'] ?? 0)) ?></select></div>
    <?php endif; ?>
    <div class="ff"><label>Product (if "Others")</label><input class="form-control" name="product_other" value="<?= e($call['product_other'] ?? '') ?>"></div>
    <div class="ff" id="site_ff" style="<?= ($call && ($call['inspection_type']??'')==='DEPUTATION')?'':'display:none' ?>"><label>Site (<?= e(Tl('client')) ?>'s site)</label>
      <select class="form-control searchable" id="site_sel" name="site_address_id"><option value="">—</option>
        <?php if ($call && ($call['site_address_id']??null)) { $sa=ops_one("SELECT id,label,city FROM partner_addresses WHERE id=?", [$call['site_address_id']]); if ($sa) echo '<option value="'.(int)$sa['id'].'" selected>'.e(($sa['label']?:'Site').' '.$sa['city']).'</option>'; } ?>
      </select></div>
  </div>

  <?php // §when — five shapes of engagement, and only the boxes that shape needs.
        // Showing all of them at once meant the coordinator had to know which to
        // ignore, and the register could not say what had actually been asked
        // for. The end date, the visit count and the working-day arithmetic are
        // worked out on the server — Sundays and the branch's own public
        // holidays are not working days, and nobody should be counting those by
        // hand against a wall calendar. ?>
</section>
<section class="fs-pane" data-tab="When">
  <h3 class="tab-sub" style="margin-top:0">3. When</h3>
  <div class="form-grid">
    <div class="ff"><label><?= e(TH('call')) ?> received<span class="req" aria-hidden="true">*</span> <span class="muted">— the day the contracting <?= e(Tl('office')) ?> got it</span></label>
      <input class="form-control" type="date" name="call_received_date"<?= $rq('call_received_date') ?> max="<?= e(date('Y-m-d')) ?>" value="<?= e($call['call_received_date'] ?? date('Y-m-d')) ?>">
      <small class="req-msg" id="recv_date_msg" hidden></small></div>
    <div class="ff"><label><?= e(TH('client')) ?>'s required date<span class="req" aria-hidden="true">*</span> <span class="muted">— when they want it</span></label>
      <input class="form-control" type="date" id="req_date" name="inspection_required_date"<?= $rq('inspection_required_date') ?> value="<?= e($call['inspection_required_date'] ?? '') ?>">
      <small class="req-msg" id="req_date_msg" hidden></small></div>
    <?php // OK-03 (owner, 29 Nov 2026): the date rules the server applies on Save
          //  (Q-OP-01 received not after today, Q-OP-02 required not before received)
          //  now speak the moment a date is typed. A required date already in the
          //  past is only pointed out — it is not refused (no new rule). ?>
    <script>(function(){ var rc = document.querySelector('[name=call_received_date]'), rq = document.getElementById('req_date'),
        rm = document.getElementById('recv_date_msg'), qm = document.getElementById('req_date_msg'), today = <?= json_encode(date('Y-m-d')) ?>;
      if (!rc || !rq || !rm || !qm) return;
      var fd = function (d) { var p = String(d).split('-'); return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : d; };
      var say = function (el, box, txt, hard) { var ff = el.closest('.ff');
        box.textContent = txt; box.hidden = !txt; box.style.color = hard ? '' : 'var(--warn)';
        el.setCustomValidity(hard ? txt : ''); if (ff) ff.classList.toggle('ff-bad', !!(txt && hard)); if (ff) ff.classList.toggle('ff-invalid', !!(txt && hard)); };
      var check = function () { var r = rc.value, q = rq.value;
        if (r && r > today) say(rc, rm, 'The received date cannot be after today (' + fd(today) + ').', true); else say(rc, rm, '', false);
        if (q && r && q < r) say(rq, qm, 'The <?= e(Tl('client')) ?>\'s required date cannot be earlier than the received date (' + fd(r) + ').', true);
        else if (q && q < today) say(rq, qm, 'This date is already past (' + fd(q) + ') — please check it.', false);
        else say(rq, qm, '', false); };
      rc.addEventListener('change', check); rc.addEventListener('input', check); rq.addEventListener('change', check); rq.addEventListener('input', check);
      <?php if (!$isEdit): ?>check();<?php endif; ?> })();</script>
    <div class="ff"><label>Shape of the engagement<span class="req" aria-hidden="true">*</span></label>
      <select class="form-control" id="eng_sel" name="engagement_type"<?= $rq('engagement_type') ?>>
        <?php $curEng = ($call['engagement_type'] ?? '') ?: 'SINGLE';
              foreach (lk_options_or('engagement_type', engagement_types()) as $k => $v): ?>
          <option value="<?= e($k) ?>" <?= $curEng === $k ? 'selected' : '' ?>><?= e($v) ?></option>
        <?php endforeach; ?>
      </select>
      <small class="muted" id="eng_hint"></small></div>

    <?php // CONTINUOUS — the engineer is there day after day. Type how many. ?>
    <div class="ff eng-box" data-for="CONTINUOUS"><label>How many days, continuously?</label>
      <input class="form-control" type="number" min="1" max="365" id="days_count" name="days_count"
             value="<?= e(($call['days_count'] ?? '') ?: '') ?>" placeholder="e.g. 5, 10, 15">
      <small class="muted">Sundays and this <?= e(Tl('office')) ?>'s public holidays are stepped over, so the end date is a real one.</small></div>

    <?php // MONTHLY — a posting at the works, on a man-month basis. ?>
    <div class="ff eng-box" data-for="MONTHLY"><label>How many months on site?</label>
      <input class="form-control" type="number" min="1" max="36" id="months_count" name="months_count"
             value="<?= e(($call['months_count'] ?? '') ?: '') ?>" placeholder="e.g. 1, 3, 6">
      <small class="muted">The posting runs the 1st to the last day of the month, whatever day it starts.</small></div>
    <?php // What a man-month means here. Blank follows the client's record, and
          // that follows the company default in Settings. Only worth setting when
          // this one order differs from what the client normally agrees. ?>
    <div class="ff eng-box" data-for="MONTHLY"><label>Man-month basis <span class="muted">— blank follows the <?= e(Tl('client')) ?></span></label>
      <select class="form-control" name="manmonth_basis">
        <option value="">— as agreed with the <?= e(Tl('client')) ?> —</option>
        <?php $curMm = (string)($call['manmonth_basis'] ?? '');
              foreach (MANMONTH_BASES as $k => $v): ?>
          <option value="<?= e($k) ?>" <?= $curMm === $k ? 'selected' : '' ?>><?= e($v) ?></option>
        <?php endforeach; ?>
      </select></div>
    <div class="ff eng-box" data-for="MONTHLY"><label>Minimum working days</label>
      <input class="form-control" type="number" min="1" max="31" name="manmonth_min_days"
             value="<?= e((($call['manmonth_min_days'] ?? 0) ?: '')) ?>" placeholder="e.g. 26">
      <small class="muted">Only used on the minimum-days basis.</small></div>

    <?php // PATTERN — how it repeats, and until when. ?>
    <div class="ff eng-box" data-for="PATTERN"><label>How does it repeat?</label>
      <select class="form-control" id="pattern_kind" name="pattern_kind">
        <?php $curPk = ($call['pattern_kind'] ?? '') ?: 'WEEKDAYS';
              foreach (lk_options_or('pattern_kind', PATTERN_KINDS) as $k => $v): ?>
          <option value="<?= e($k) ?>" <?= $curPk === $k ? 'selected' : '' ?>><?= e($v) ?></option>
        <?php endforeach; ?>
      </select></div>
    <div class="ff eng-box" data-for="PATTERN" id="pat_n_box"><label id="pat_n_label">How many</label>
      <input class="form-control" type="number" min="1" max="30" id="pattern_n" name="pattern_n"
             value="<?= e(($call['pattern_n'] ?? '') ?: '') ?>"></div>
    <div class="ff ff-wide eng-box" data-for="PATTERN" id="pat_wd_box"><label>On these days</label>
      <div class="chip-row pickbox" style="max-height:none">
        <?php foreach (WEEKDAY_NAMES as $n => $nm): ?>
          <label class="ff-check"><input type="checkbox" name="schedule_weekdays[]" value="<?= $n ?>" <?= in_array($n, $curWd, true) ? 'checked' : '' ?>> <?= e($nm) ?></label>
        <?php endforeach; ?>
      </div></div>
    <div class="ff eng-box" data-for="PATTERN"><label>Repeat until</label>
      <input class="form-control" type="date" id="schedule_end_date" name="schedule_end_date" value="<?= e($call['schedule_end_date'] ?? '') ?>"></div>

    <?php // Travel days belong to the inspection they are travelling for. ?>
    <div class="ff ff-wide ff-check">
      <label><input type="checkbox" name="is_outstation" value="1"
        <?= !empty($call['is_outstation']) ? 'checked' : '' ?>> Outstation — the <?= e(Tl('engineer')) ?> travels to reach this site</label>
      <small class="muted">Travel days either side are then costed to this <?= e(Tl('sbu')) ?> and activity code rather than counted as non-chargeable.</small></div>
  </div>

  <?php // MULTIPLE — the client names the days. Two lines to begin with, and a
        // button that adds one more; a wall of empty date boxes is what made
        // this screen unreadable. ?>
  <div class="panel eng-box" data-for="MULTIPLE" style="background:var(--soft);margin:8px 0">
    <b>The dates the <?= e(Tl('client')) ?> has asked for</b>
    <span class="muted">— it starts on the earliest and ends on the latest; the days in between are not inspection days.</span>
    <div id="datebox" style="margin-top:8px">
      <?php $slots = max(2, count($curDates));
            for ($i = 0; $i < $slots; $i++): ?>
        <div class="ff dateline" style="max-width:280px">
          <label>Date <?= $i + 1 ?></label>
          <input class="form-control" type="date" name="inspection_dates[]" value="<?= e($curDates[$i] ?? '') ?>"></div>
      <?php endfor; ?>
    </div>
    <button type="button" class="btn small secondary" id="adddate_call">+ Add another date</button>
  </div>

  <?php // Whatever shape it is, this is what it comes to. Worked out by the
        // server as the boxes are filled, so nobody presses Save wondering. ?>
  <div class="msg" id="sched_out" style="display:none;margin:8px 0" data-forced="<?= e(implode(',', call_dates_parse((string)($call['force_dates'] ?? '')))) ?>"></div>

</section>
<section class="fs-pane" data-tab="Offices &amp; money">
  <h3 class="tab-sub" style="margin-top:0">4. Which <?= e(TP('office')) ?>, and the money between them</h3>
  <div class="form-grid">
    <?php // Bill to (owner, 29 Nov 2026): which of the client's billing addresses (GSTINs) this
          // call is invoiced at — set from the quotation / contract, chosen here once, and read by
          // the invoice raised from its deputation. Shown only when the client has more than one
          // (the same list and rule as the quotation's "Billing location"); none = the main one.
      $locMap = function_exists('custid_location_map') ? custid_location_map() : [];
      $billCur = !empty($call['id']) && function_exists('custid_call_location') ? custid_call_location($call) : 0; ?>
    <?php if ($locMap): ?>
    <div class="ff ff-wide" id="call_bill_ff" hidden><label for="call_bill_sel">Bill to <span class="muted">— which of the <?= e(Tl('client')) ?>'s billing addresses the invoice is made out to</span></label>
      <select class="form-control" name="billing_address_id" id="call_bill_sel" data-cur="<?= (int) $billCur ?>" style="max-width:640px;display:block"></select>
      <small class="muted" style="display:block;margin-top:4px">Set from the <?= e(Tl('quote')) ?> or contract. The invoice raised from this <?= e(Tl('call')) ?>'s <?= e(Tlp('job')) ?> uses it — nothing to change at invoice time.</small></div>
    <script>(function(){ var map = <?= json_encode($locMap, JSON_UNESCAPED_UNICODE) ?>, c = document.getElementById('client_sel'), s = document.getElementById('call_bill_sel'), ff = document.getElementById('call_bill_ff');
      if (!c || !s || !ff) return;
      function sync(){ var cur = s.getAttribute('data-cur'), l = map[c.value] || []; s.innerHTML = ''; l.forEach(function(o){ var op = document.createElement('option'); op.value = o[0]; op.textContent = o[1]; if (String(o[0]) === String(cur)) op.selected = true; s.appendChild(op); });
        ff.hidden = l.length < 2; s.disabled = l.length < 2; }
      window.__callBillFromQuote = function (id) { if (id === undefined || id === null) return; s.setAttribute('data-cur', String(id)); sync(); };
      c.addEventListener('change', function(){ s.setAttribute('data-cur', '0'); sync(); }); sync(); })();</script>
    <?php endif; ?>
    <div class="ff"><label>Contracting <?= e(T('office')) ?> <span class="muted">— who holds the order</span></label>
      <select class="form-control searchable" id="ibo_sel" name="ibo_office_id"><option value="">— my <?= e(T('office')) ?> —</option>
        <?php $iboCur = $call['ibo_office_id'] ?? (current_user()['home_office_id'] ?? null);
          //  OA-01.1 (owner, 29 Nov 2026) — only the offices this person works for.
          //  An office already on the call stays visible, marked, so nothing is
          //  silently changed; saving it is refused unless it is one of theirs.
          foreach (call_contracting_offices($offices, (int)$iboCur) as $o): $mine = scope_allows((int)$o['id']); ?><option value="<?= (int)$o['id'] ?>" <?= ($iboCur==$o['id'])?'selected':'' ?>><?= e($o['name']) ?><?= $mine ? '' : ' (not your ' . e(Tl('office')) . ')' ?></option><?php endforeach; ?>
      </select>
      <small class="muted">Only your own <?= e(Tlp('office')) ?>. Work done by another branch is sent there with the executing <?= e(Tl('office')) ?>.</small></div>
    <?php // One-line labels so the three office boxes line up (owner: "everything aligned"). ?>
    <div class="ff"><label>Executing <?= e(T('office')) ?> <span class="muted">— who does the work</span></label>
      <select class="form-control searchable" id="exec_sel" name="executing_office_id"><option value="">— the same <?= e(T('office')) ?> —</option>
        <?php foreach ($offices as $o): ?><option value="<?= (int)$o['id'] ?>" <?= ($call && ($call['executing_office_id']??null)==$o['id'])?'selected':'' ?>><?= e($o['name']) ?><?= $o['coordinator_name']?' · '.e($o['coordinator_name']):'' ?></option><?php endforeach; ?>
      </select>
      <small class="muted">Not listed? <a href="#" class="addlink" data-qa="office">+ Add new</a></small></div>
    <?php // Forward BY NAME. An office has several coordinators; handing the call
          // to "the office" is exactly how one lands with someone the raiser can no
          // longer find. The list narrows to the executing office's coordinators
          // (or this office's, when the work stays here). ?>
    <div class="ff" id="coord_wrap">
      <label>Forward to coordinator <span class="muted">— who owns it there</span></label>
      <select class="form-control searchable" id="coord_sel" name="coordinator_id">
        <option value="">— any coordinator in the <?= e(T('office')) ?> —</option>
      </select>
      <small class="muted">Leave blank to notify every coordinator in that <?= e(T('office')) ?>.</small>
    </div>
    <script>
    (function(){
      var COORDS = <?= json_encode($officeCoordinators ?? [], JSON_UNESCAPED_UNICODE) ?>;
      var HOME   = <?= (int)($homeOfficeId ?? 0) ?>;
      var CUR    = <?= (int)($call['coordinator_id'] ?? 0) ?>;
      var exec   = document.getElementById('exec_sel');
      var sel    = document.getElementById('coord_sel');
      var wrap   = document.getElementById('coord_wrap');
      if (!sel) return;
      function fill(){
        var oid = (exec && exec.value) ? parseInt(exec.value,10) : HOME;
        var list = (COORDS && COORDS[oid]) ? COORDS[oid] : [];
        var keep = CUR;
        sel.innerHTML = '<option value="">— any coordinator in the office —</option>';
        list.forEach(function(c){
          var o = document.createElement('option');
          o.value = c.id; o.textContent = c.name + (c.role ? ' · ' + c.role.replace(/_/g,' ').toLowerCase() : '');
          if (parseInt(c.id,10) === parseInt(keep,10)) o.selected = true;
          sel.appendChild(o);
        });
        // Nowhere to forward (office has no coordinators on file) — hide the row.
        if (wrap) wrap.style.display = list.length ? '' : 'none';
      }
      fill();
      if (exec) exec.addEventListener('change', function(){ CUR = 0; fill(); });
    })();
    </script>
    <?php if (!empty($showRegion)): ?>
    <div class="ff"><label>Region <span class="muted">— roll-up for <?= e(T('sbu')) ?> heads and the Business Director</span></label>
      <select class="form-control searchable" name="region"><option value="">—</option>
        <?php foreach (lk_options_or('region', OPS_REGIONS) as $k=>$v): ?><option value="<?= e($k) ?>" <?= ($call && $call['region']===$k)?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?>
      </select></div>
    <?php else: ?>
      <input type="hidden" name="region" value="<?= e($call['region'] ?? '') ?>">
    <?php endif; ?>
  </div>

  <div class="panel" id="moneybox" style="background:var(--soft);margin:8px 0">
    <div id="creditnote" class="muted" style="margin-bottom:8px"><?= e($ex['text']) ?></div>
    <?php // §13 — the rate is what was quoted, per unit. The quantity is how many
          // of those units this call is asking for, which for a day-priced order
          // is simply how many visit dates it has: one for a single day, the count
          // for several, and the expanded count for a repeating pattern. The value
          // is their product and is never typed, so 5,000 a man-day for two days
          // can only ever read 10,000. ?>
    <div class="form-grid" id="samebox">
      <div class="ff"><label>Unit rate — <strong>excluding GST</strong> (<?= e(cur_sym()) ?>)<span class="req" aria-hidden="true">*</span> <span class="muted">— as quoted</span></label>
        <input class="form-control" type="number" step="0.01" min="0"<?= function_exists('call_rate_max') && call_rate_max() > 0 ? ' max="' . e((string) call_rate_max()) . '"' : '' ?> id="billable_rate" name="billable_rate"<?= $rq('billable_rate') ?> value="<?= e($call['billable_rate'] ?? '') ?>"
               <?php if (function_exists('call_rate_max') && call_rate_max() > 0): ?>data-invalid-msg="Above the company's highest unit rate (<?= e(cur_sym() . nf(call_rate_max(), 0)) ?>, Settings → Financial &amp; norms). Correct the rate, or ask an administrator to change the limit."<?php endif; ?>>
        <?php // OA-07 (owner, 29 Nov 2026): a rate that appeared by itself says where it came from, right here. ?>
        <small class="muted" id="rate_src"<?= empty($call['_rate_from']) ? ' hidden' : '' ?>><?= !empty($call['_rate_from']) ? '✓ Taken from ' . e($call['_rate_from']) . '. Change it if this work is priced differently.' : '' ?></small></div>
      <div class="ff"><label>Basis<span class="req" aria-hidden="true">*</span> <span class="muted">— as quoted</span></label>
        <select class="form-control" id="billable_basis" name="billable_basis"<?= $rq('billable_basis') ?>><option value="">—</option>
          <?php foreach (lk_options_or('charge_unit', CHARGE_UNITS) as $k=>$v): ?><option value="<?= e($k) ?>" <?= ($call && ($call['billable_basis']??'')===$k)?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?>
        </select></div>
      <div class="ff"><label>Quantity <span class="muted" id="qty_hint">— counted from the visit dates</span></label>
        <input class="form-control" type="number" step="any" min="0" id="billable_qty" name="billable_qty" value="<?= e(($call['billable_qty'] ?? '') ?: '') ?>">
        <?php // Tells the server whether this figure was derived or typed. A repeating
              // pattern is expanded into dates on the server, so the browser cannot
              // know the count yet — when this is 1, the server recounts after
              // expanding and prices against that. ?>
        <input type="hidden" id="billable_qty_auto" name="billable_qty_auto" value="1">
        <small class="muted">Change it if this <?= e(Tl('call')) ?> is for a different number of units.</small></div>
      <div class="ff"><label>Value billable to the <?= e(Tl('client')) ?> (<?= e(cur_sym()) ?>, ex-GST) <span class="muted">— rate × quantity</span></label>
        <input class="form-control" type="number" step="0.01" id="billable_value" name="billable_value" value="<?= e($call['billable_value'] ?? '') ?>" readonly
               style="background:var(--soft);font-weight:700">
        <small class="muted" id="calc_note"></small></div>
    </div>
    <?php // §credit — the credit is agreed per man-day exactly as the client
          // charge is, so it is entered the same way and totalled the same way.
          // Only the total was ever stored, which is why a six-day deputation
          // could carry one day's credit with nothing on screen to show it. ?>
    <?php // OA-05 (owner, 29 Nov 2026 — release 3): the credit basis follows the quotation's
          //  unit. Man-day: type the credit per man-day; the total is worked out and cannot
          //  be typed over. Man-month (or lump sum / other): type the credit itself.
          //  Working a man-month out from attendance comes later, as agreed. ?>
    <?php // Owner, 4 Dec 2026 — special-day rates: one folded line, from the quotation, every figure
          // changeable; a figure different from the quotation shows in yellow with both. The credit
          // column only on a call between two offices (and locked with an agreed credit). ?>
    <?php if (function_exists('sp_render_line')):
          $spQ = (int)($call['quotation_id'] ?? 0);
          $spRef = sp_quote_mults($spQ);
          $spCross = !empty($call['id']) && (int)($call['executing_office_id'] ?? 0) && (int)(($call['contracting_office_id'] ?? 0) ?: ($call['ibo_office_id'] ?? 0)) && (int)$call['executing_office_id'] !== (int)(($call['contracting_office_id'] ?? 0) ?: ($call['ibo_office_id'] ?? 0));
          echo sp_render_line((array)$call, $spRef, $spQ ? 'from the ' . Tl('quote') : 'company starting values', $spCross, $spCross && function_exists('credit_is_agreed') && credit_is_agreed($call));
          endif; ?>
    <?php $crType = (string)($call['credit_type'] ?? ''); if ($crType === '' && in_array((string)($call['billable_basis'] ?? ''), ['MANDAY', 'MANMONTH'], true)) $crType = (string)$call['billable_basis']; ?>
    <div class="form-grid" id="crossbox" style="display:none">
      <div class="ff"><label>Credit basis <span class="muted">— follows the <?= e(Tl('quote')) ?></span></label>
        <select class="form-control" name="credit_type" id="credit_type"><option value="">—</option>
          <?php foreach (lk_options_or('credit_type', CREDIT_TYPES) as $k=>$v): ?><option value="<?= e($k) ?>" <?= $crType===$k?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?>
        </select></div>
      <?php // CR-02 (owner, 3 Dec 2026): the rate is per man-day OR per man-month, as the credit
            // basis says, and the total is worked out from it in the same unit. Answer 1 B: the
            // total may be typed over, with the reason why (kept on the call and in History). ?>
      <?php $crReason = (string)($call['credit_override_reason'] ?? '');
            //  CR-03 (owner, 3 Dec 2026): an agreed credit is locked — the rate stays, the total follows the dates.
            $crLocked = !empty($call['id']) && function_exists('credit_is_agreed') && credit_is_agreed($call); ?>
      <?php if ($crLocked): ?>
      <div class="ff ff-wide"><div class="msg msg-success" style="margin:0">🔒 Credit agreed between the two <?= e(Tlp('office')) ?>: <strong><?= e(fmoney(credit_offer_amount($call))) ?> <?= e(credit_unit_word($call)) ?></strong><?= trim((string)($call['credit_agreed_by'] ?? '')) !== '' ? ' — by ' . e($call['credit_agreed_by']) : '' ?>. It cannot be changed here; the total follows the dates.</div></div>
      <?php endif; ?>
      <div class="ff" id="credit_rate_ff"><label id="credit_rate_lab">Credit per man-day to the executing <?= e(T('office')) ?> (<?= e(cur_sym()) ?>)</label>
        <input class="form-control" type="number" step="0.01" min="0" id="credit_rate" name="credit_rate" value="<?= e(($call['credit_rate'] ?? '') ?: '') ?>">
        <small class="muted" id="credit_rate_help">What the executing branch is paid for each day.</small></div>
      <div class="ff"><label id="credit_total_lab">Total credit (<?= e(cur_sym()) ?>) <span class="muted">— worked out</span></label>
        <input class="form-control" type="number" step="0.01" min="0" id="credit_total" name="expected_credit" value="<?= e($call['expected_credit'] ?? '') ?>">
        <input type="hidden" id="credit_total_auto" name="expected_credit_auto" value="<?= (((float)($call['expected_credit'] ?? 0) > 0 && (float)($call['credit_rate'] ?? 0) <= 0) || $crReason !== '') ? '0' : '1' ?>">
        <small class="muted" id="credit_note"></small></div>
      <div class="ff ff-wide" id="credit_reason_ff"<?= $crReason === '' ? ' hidden' : '' ?>><label for="credit_reason">Why is the credit different from the worked-out figure?<span class="req" aria-hidden="true">*</span></label>
        <input class="form-control" id="credit_reason" name="credit_override_reason" maxlength="500" value="<?= e($crReason) ?>" placeholder="e.g. agreed with Mumbai on the phone — travel included">
        <small class="muted"><a href="#" id="credit_reset">Use the worked-out figure</a> · the reason is kept on the <?= e(Tl('call')) ?> and in History.</small></div>
      <div class="ff"><label>Total invoice value to the <?= e(Tl('client')) ?> (<?= e(cur_sym()) ?>, ex-GST)</label>
        <input class="form-control" type="number" step="0.01" id="billable_value_x" name="billable_value_x" value="<?= e($call['billable_value'] ?? '') ?>" disabled
               title="Worked out above from the rate and the quantity"></div>
    </div>
    <?php // §revenue — what this branch actually keeps. Held behind its own
          // permission: a coordinator has to see the credit to do the job and
          // has no business seeing what the branch earns on it. ?>
    <?php if (can_see_revenue()): ?>
      <div class="msg" id="rev_box" style="margin:8px 0"></div>
    <?php else: ?>
      <p class="muted" style="margin:8px 2px">The revenue on this <?= e(Tl('call')) ?> is not shown to your role.</p>
    <?php endif; ?>
  </div>

</section>
<section class="fs-pane" data-tab="Purchase order">
  <h3 class="tab-sub" style="margin-top:0">5. Against the <?= e(Tl('client')) ?>'s purchase order <span class="muted">(optional)</span></h3>
  <?php // Point 3 — when the order and its rate were read forward from the
        //  contract, say so. A rate that appears by itself is a rate nobody checks. ?>
  <?php if (!empty($call['_prefill_note'])): ?>
    <p class="muted" style="margin:0 2px 8px">✓ <?= e($call['_prefill_note']) ?> Change anything that is different for this piece of work.</p>
  <?php endif; ?>
  <div class="form-grid">
    <?php // When the client has not sent a formal PO, the work is still against a
          // line of OUR accepted quotation — offer those lines here so the call is
          // tied to what was quoted (quantity, rate) instead of being left loose. ?>
    <div class="ff"><label>Purchase order</label>
      <select class="form-control searchable" id="po_sel" name="po_id"><option value="">— open / none —</option>
        <?php if ($call && ($call['po_id']??null)) { $po=ops_one("SELECT id,po_number FROM partner_purchase_orders WHERE id=?", [$call['po_id']]); if ($po) echo '<option value="'.(int)$po['id'].'" selected>'.e($po['po_number']?:'Open order').'</option>'; } ?>
      </select>
      <small class="muted"><a id="po_add_link" href="#" target="_blank" style="display:none">＋ Record this <?= e(Tl('client')) ?>'s PO in the directory</a></small></div>
    <div class="ff"><label>PO line item <span class="muted">(tracks quantity)</span></label>
      <select class="form-control searchable" id="po_line_sel" name="po_line_item_id"><option value="">—</option>
        <?php if ($call && ($call['po_line_item_id']??null)) { $li=ops_one("SELECT id,description,rate,item_type,quantity,consumed FROM po_line_items WHERE id=?", [$call['po_line_item_id']]); if ($li) echo '<option value="'.(int)$li['id'].'" selected data-rate="'.e((string)$li['rate']).'" data-unit="'.e((string)$li['item_type']).'" data-balance="'.e((string)((float)$li['quantity'] - (float)$li['consumed'])).'">'.e($li['description']).'</option>'; } ?>
      </select>
      <?php // §l — what the order has left, against what this call is asking for. ?>
      <small class="muted" id="po_bal_note"></small></div>
    <div class="ff ff-wide"><label class="chk"><input type="checkbox" name="notify_manager" <?= ($call && !empty($call['notify_manager']))?'checked':'' ?>> Also e-mail the branch manager on forwarding</label></div>
    <div class="ff ff-wide"><label>Notes</label><input class="form-control" name="notes" value="<?= e($call['notes'] ?? '') ?>"></div>
    <?php render_custom_fields('call', $cfvals ?? []); ?>
  </div>

  <?php // §i — what the client is owed in the way of reporting is agreed when the
        // call is taken, not invented at allocation. Both fields are carried onto
        // every job raised from this call, so the engineer is asked for exactly
        // what was promised. ?>
</section>
<section class="fs-pane" data-tab="Reporting">
  <h3 class="tab-sub" style="margin-top:0">6. Reporting owed to the <?= e(Tl('client')) ?> <span class="muted">— carried onto the <?= e(TP('job')) ?></span></h3>
  <?php
    $callFreq  = $call['reporting_frequency'] ?? '';
    $callDays  = $call['report_custom_days'] ?? '';
    $callDeliv = array_values(array_filter(array_map('trim', explode(',', (string)($call['deliverables'] ?? '')))));
    $callChg   = chargeable_heads($call ?: []);
  ?>
  <div class="form-grid">
    <div class="ff"><label>Reporting frequency</label>
      <select class="form-control" id="call_freq_sel" name="reporting_frequency">
        <option value="">— decide at allocation —</option>
        <?php foreach (lk_options_or('reporting_frequency', REPORT_FREQ) as $k=>$v): ?>
          <option value="<?= e($k) ?>" <?= $callFreq===$k?'selected':'' ?>><?= e($v) ?></option>
        <?php endforeach; ?>
      </select>
      <small class="muted">How often the <?= e(Tl('engineer')) ?> must send progress in — shown on the <?= e(T_REG('call')) ?>.</small>
      <small class="muted" id="freq_suggest_note" style="display:none">Suggested for man-day work: one report for each inspection day. Change it if this <?= e(Tl('client')) ?> agreed otherwise.</small></div>
    <div class="ff" id="call_days_wrap" style="<?= $callFreq==='CUSTOM'?'':'display:none' ?>"><label>…every how many days?</label>
      <input class="form-control" type="number" min="1" name="report_custom_days" value="<?= e($callDays) ?>" placeholder="e.g. 3"></div>

    <div class="ff ff-wide"><label>Types of <?= e(TP('report')) ?> required</label>
      <?php // Owner, 28 Nov 2026: 90 tick boxes was the clutter. Show the types set for
            // the chosen service line (Masters → service line report list) plus anything
            // already ticked; the full list stays one click away, grouped by kind.
            $rtAll = []; try { foreach (ops_all("SELECT code, name, category FROM report_types WHERE active=1 ORDER BY sort_order, code") as $r) $rtAll[$r['code']] = $r; } catch (Throwable $e) {}
            if (!$rtAll) foreach (deliverable_options() as $k => $v) $rtAll[$k] = ['code' => $k, 'name' => $v, 'category' => ''];
            $svcMap = [];
            try { foreach (ops_all("SELECT DISTINCT service_code, report_type_code FROM service_report_map WHERE client_id IN (0,?)", [(int)($call['client_id'] ?? 0)]) as $r) $svcMap[$r['service_code']][] = $r['report_type_code']; } catch (Throwable $e) {}
            // What this company actually uses: per client and overall, from earlier calls.
            $rtUsedAll = []; $rtUsedCli = [];
            try { foreach (ops_all("SELECT client_id, deliverables FROM calls WHERE COALESCE(deliverables,'')<>'' ORDER BY id DESC LIMIT 800") as $r)
                    foreach (array_filter(array_map('trim', explode(',', (string)$r['deliverables']))) as $d) {
                        $rtUsedAll[$d] = ($rtUsedAll[$d] ?? 0) + 1; $rtUsedCli[(int)$r['client_id']][$d] = 1; } } catch (Throwable $e) {}
            arsort($rtUsedAll); $rtUsedAll = array_slice(array_keys($rtUsedAll), 0, 8);
            foreach ($rtUsedCli as $k => $v) $rtUsedCli[$k] = array_keys($v);
            $catLbl = ['TPIA_REPORT' => 'Inspection reports', 'INSPECTION' => 'Inspection (builder)', 'RELEASE' => 'Release & certificates', 'VENDOR' => 'Vendor & audits',
                       'DEPUTATION' => 'Deputation reports', 'SUMMARY' => 'Summaries', 'ISSUE' => 'Issues & deviations', 'ADMIN' => 'Time, travel & expenses']; ?>
      <?php // OA-01.2 (owner, 29 Nov 2026): one choice, shown in two places. The service line on
            //  step 2 CHOOSES the report format; this step shows what it gave and lets you add more. ?>
      <div class="msg msg-info" id="rt_from" hidden style="margin:0 0 8px;padding:6px 10px;font-size:13px"></div>
      <script>(function(){ var s = document.getElementById('service_sel'), box = document.getElementById('rt_from'); if (!s || !box) return;
        var go = function(){ var o = s.options[s.selectedIndex]; if (!s.value || !o) { box.hidden = true; return; }
          box.innerHTML = ''; var b = document.createElement('b'); b.textContent = o.textContent.trim();
          var a = document.createElement('a'); a.href = '#'; a.textContent = 'change'; a.addEventListener('click', function(e){ e.preventDefault();
            var t = [...document.querySelectorAll('.tabbar .tabbtn')][1]; if (t) t.click(); setTimeout(function(){ s.focus(); }, 80); });
          box.append('Reports for: ', b, ' (chosen in step 2) · ', a); box.hidden = false; };
        s.addEventListener('change', go); go(); })();</script>
      <div class="checkgrid" id="rt_pick"></div>
      <p class="muted" id="rt_none" style="margin:4px 0">Pick a service line in step 2 to see its usual reports here.</p>
      <small class="muted" style="display:block;margin:2px 0 4px">Shown: the reports set for the service line, the ones this <?= e(Tl('client')) ?> had before, and the ones used most.</small>
      <details class="rt-more" id="rt_more"><summary>Show all <?= count($rtAll) ?> report types</summary>
        <input class="form-control" id="rt_find" placeholder="Search report types…" style="max-width:320px;margin:4px 0 6px">
        <?php $byCat = []; foreach ($rtAll as $r) $byCat[$r['category'] ?: 'OTHER'][] = $r;
              foreach ($byCat as $cat => $list): ?>
          <div class="rt-group"><?= e($catLbl[$cat] ?? ucwords(strtolower(str_replace('_', ' ', $cat)))) ?></div>
          <div class="checkgrid rt-cat">
          <?php foreach ($list as $r): ?>
            <label class="chk" data-rt="<?= e($r['code']) ?>"><input type="checkbox" name="deliverables[]" value="<?= e($r['code']) ?>" <?= in_array($r['code'], $callDeliv, true)?'checked':'' ?>> <?= e($r['name']) ?></label>
          <?php endforeach; ?></div>
        <?php endforeach; ?>
      </details>
      <script>
      (function(){
        var USED = <?= json_encode($rtUsedAll) ?>, CLI = <?= json_encode($rtUsedCli ?: new stdClass) ?>, csel = document.getElementById('client_sel');
        var MAP = <?= json_encode($svcMap) ?>, pick = document.getElementById('rt_pick'), none = document.getElementById('rt_none');
        var svc = document.getElementById('service_sel'), find = document.getElementById('rt_find');
        var home = {}; Array.prototype.forEach.call(document.querySelectorAll('#rt_more label[data-rt]'), function (l) { home[l.getAttribute('data-rt')] = l.parentNode; });
        function sort() {
          var want = (MAP[svc && svc.value] || []).concat(CLI[csel && csel.value] || []);
          for (var u = 0; u < USED.length && want.length < 8; u++) if (want.indexOf(USED[u]) < 0) want.push(USED[u]);
          Array.prototype.forEach.call(document.querySelectorAll('label[data-rt]'), function (l) {
            var c = l.getAttribute('data-rt'), on = l.querySelector('input').checked || want.indexOf(c) >= 0;
            (on ? pick : home[c]).appendChild(l);
          });
          none.style.display = pick.children.length ? 'none' : '';
        }
        if (svc) svc.addEventListener('change', sort); if (csel) csel.addEventListener('change', sort);
        if (find) find.addEventListener('input', function () { var q = find.value.toLowerCase();
          Array.prototype.forEach.call(document.querySelectorAll('#rt_more label[data-rt]'), function (l) { l.style.display = l.textContent.toLowerCase().indexOf(q) >= 0 ? '' : 'none'; }); });
        sort();
      })();
      </script>
      <small class="muted">Each format ticked is handed to the <?= e(Tl('engineer')) ?> on every <?= e(Tl('job')) ?> raised from this <?= e(Tl('call')) ?>, and is the only list they can report against. Maintained in the <a href="/report-types" target="_blank"><?= e(Tl('report')) ?> types</a> register.</small></div>

    <div class="ff ff-wide"><label>Expenses the <?= e(Tl('client')) ?> pays for <span class="muted">(tick any number)</span></label>
      <div class="checkgrid">
        <?php foreach (chargeable_head_options() as $k=>$v): ?>
          <label class="chk"><input type="checkbox" name="chargeable_heads[]" value="<?= e($k) ?>" <?= in_array($k, $callChg, true)?'checked':'' ?>> <?= e($v) ?></label>
        <?php endforeach; ?>
      </div>
      <small class="muted">Travelling, lodging, boarding and the rest — tick whatever this <?= e(Tl('client')) ?> has agreed to reimburse on top of the fee. Anything ticked <strong>must have its bill uploaded</strong> before the <?= e(Tl('job')) ?> can be closed, and is then taken out of the cost when the profit is worked out. Headings come from the <a href="/lookup?key=expense_heading" target="_blank">expense headings</a> list.</small></div>
  </div>

</section>
</div><!-- /.form-tabs -->

  <div class="fs-actions" style="margin-top:16px;">
    <button class="btn" type="submit">Save <?= e(Tl('call')) ?></button>
    <a class="btn secondary" href="/calls">Cancel</a>
  </div>
</form>

<script>
(function(){
  // ---- §a.viii: say what the credit actually is, in the offices' own names ---
  var ibo=document.getElementById('ibo_sel'), ex=document.getElementById('exec_sel');
  var same=document.getElementById('samebox'), cross=document.getElementById('crossbox');
  var note=document.getElementById('creditnote');
  function offName(sel){ return sel.value ? sel.options[sel.selectedIndex].text.split(' · ')[0] : 'your office'; }
  function syncMoney(){
    var e=ex.value||'', m=ibo.value||'';
    var isSame = (e==='') || (e===m);
    same.style.display  = isSame ? '' : 'none';
    cross.style.display = isSame ? 'none' : '';
    note.textContent = isSame
      ? 'One office both holds the contract and does the work, so there is no inter-office credit — only the value billable to the client.'
      : (offName(ibo) + ' holds this contract and ' + offName(ex) + ' will do the work, so ' + offName(ibo)
         + ' gives ' + offName(ex) + ' a credit. Enter what ' + offName(ex) + ' is to receive — they can revert with the figure they need.');
  }
  ibo.addEventListener('change', function () { syncMoney(); if (window.__recalcCredit) window.__recalcCredit(); });
  ex.addEventListener('change', function () { syncMoney(); if (window.__recalcCredit) window.__recalcCredit(); });
  syncMoney();

  // ---- Owner, 29 Nov 2026 (Q-5): the vendor's nearest executing office ----------------
  // A vendor carries the office nearest to its works ("Nearest executing office" on its
  // record). Picking the vendor on a NEW call fills the executing office with it, while
  // nobody has chosen one by hand; the coordinator can still change it. Same as the
  // contracting office = "the same office". A saved call is never changed by this.
  var vSel=document.getElementById('vendor_sel'), exTouched=<?= !empty($call['id']) ? 'true' : 'false' ?>;
  var exNote=document.createElement('small'); exNote.className='muted'; exNote.hidden=true;
  var exFf = ex ? (ex.closest('.ff') || ex.parentNode) : null; if (exFf) exFf.appendChild(exNote);
  if (ex) ex.addEventListener('change', function(e){ if (e.isTrusted || !ex.__auto) exTouched=true; ex.__auto=false; });
  function vendorOffice(){
    if (!vSel || exTouched) return;
    var o=vSel.options[vSel.selectedIndex], off=o ? (o.dataset.office||'') : '';
    if (!off || off==='0' || !vSel.value || vSel.value===(document.getElementById('client_sel')||{}).value) { exNote.hidden=true; return; }
    var want = (off===String(ibo.value||'')) ? '' : off;
    if (ex.value!==want) { ex.__auto=true; ex.value=want; ex.dispatchEvent(new Event('change',{bubbles:true})); }
    var nm=''; Array.prototype.forEach.call(ex.options, function(x){ if (x.value===off) nm=x.text.split(' · ')[0]; });
    exNote.textContent = want ? ('Filled from the vendor\'s nearest executing office (' + nm + ') — change it if another office goes.')
                              : ('The vendor\'s nearest executing office is ' + (nm||'this office') + ' — the same office does the work.');
    exNote.hidden=false;
  }
  if (vSel) vSel.addEventListener('change', vendorOffice);

  // (the old date-grid toggle lived here; the engagement shape now decides
  //  which boxes exist at all — see initEngagement in app.js)

  // ---- §13: value billable = unit rate × quantity, always ---------------------
  // The quantity follows the visit dates unless somebody has deliberately typed
  // one, because that is what "how many days are there in between" means once a
  // pattern has been expanded into actual dates. A lump-sum order has no
  // quantity to count, so it stays at one.
  (function(){ var r=document.getElementById('billable_rate'), rs=document.getElementById('rate_src');
    if (r && rs) r.addEventListener('input', function(){ rs.hidden=true; }); })();
  var rateBox = document.getElementById('billable_rate'), qtyBox = document.getElementById('billable_qty'),
      valBox  = document.getElementById('billable_value'), basisSel = document.getElementById('billable_basis'),
      calcNote = document.getElementById('calc_note'), qtyHint = document.getElementById('qty_hint');
  var qtyTouched = false, qtySaved = 0, qtyResetNote = '';
  var qtyAuto = document.getElementById('billable_qty_auto');
  function markTouched(v){ qtyTouched = v; if (qtyAuto) qtyAuto.value = v ? '0' : '1'; }
  if (qtyBox) qtyBox.addEventListener('input', function(){ markTouched(true); recalc(); });
  function lumpSum(){ var b = basisSel ? basisSel.value : ''; return b === 'LOT' || b === 'DOC' || b === 'OTHER'; }
  // How many units this call is asking for. It used to be counted by looking
  // for filled-in date boxes on the page — which stopped working the moment the
  // form only shows the boxes the chosen shape needs: a continuous run of six
  // days has no date boxes at all, so the count read zero and the value stopped
  // calculating. The number now comes from the schedule itself, which is the
  // only thing that actually knows: six days is six, a posting is however many
  // man-months are claimable, and a lump sum is one.
  function datesCount(){
    if (typeof window.__schedDays === 'number' && window.__schedDays > 0) return window.__schedDays;
    var n = 0;
    Array.prototype.forEach.call(document.querySelectorAll('input[name="inspection_dates[]"]'), function(i){ if (i.value) n++; });
    return n;
  }
  //  CR-02 (owner, 3 Dec 2026): the count is in the unit the PRICE is in. A three-month
  //  posting on a man-day price is its working days (e.g. 78); on a man-month price its
  //  claimable man-months (e.g. 3). A single day on a man-month price is 1 ÷ the days of a
  //  man-month (answer 2 B) — and any of them can be typed over by hand.
  function unitsFor(basis){
    if (basis === 'LOT' || basis === 'DOC' || basis === 'OTHER') return 1;
    if (basis === 'MANMONTH') return (window.__schedMM > 0) ? window.__schedMM : 1;
    return Math.max(1, datesCount());
  }
  function unitsWord(basis){
    if (basis === 'LOT' || basis === 'DOC' || basis === 'OTHER') return 'a lump sum is one unit';
    if (basis === 'MANMONTH') return window.__schedType === 'MONTHLY' ? 'claimable man-months (' + unitsFor(basis) + ')'
      : datesCount() + ' working day(s) ÷ ' + (window.__schedMMDays || 26) + ' days a man-month (' + unitsFor(basis) + ')';
    return 'counted from the ' + datesCount() + ' working day(s) (' + datesCount() + ')';
  }
  // What to call those units on screen, so the hint is not lying about where
  // the figure came from.
  function countWord(){ return window.__schedWord || 'the visit dates'; }
  function recalc(){
    if (!rateBox || !qtyBox || !valBox) return;
    var bNow = basisSel ? basisSel.value : '';
    //  A saved call whose quantity is simply what the dates give is not "typed by hand".
    if (qtyTouched && qtySaved > 0 && window.__schedDays > 0 && Math.abs(qtySaved - unitsFor(bNow)) < 0.006) { markTouched(false); qtySaved = 0; }
    if (!qtyTouched) qtyBox.value = unitsFor(bNow);
    var r = parseFloat(rateBox.value || '0'), q = parseFloat(qtyBox.value || '0');
    if (!(r > 0)) { valBox.value = ''; if (calcNote) calcNote.textContent = 'Enter the unit rate.'; return; }
    if (!(q > 0)) q = 1;
    valBox.value = (Math.round(r * q * 100) / 100).toFixed(2);
    var unit = (basisSel && basisSel.value && basisSel.options[basisSel.selectedIndex])
             ? basisSel.options[basisSel.selectedIndex].text.toLowerCase() : 'unit';
    if (calcNote) calcNote.textContent = r.toLocaleString() + ' per ' + unit + ' × ' + q + ' = ' + valBox.value;
    if (qtyHint) qtyHint.textContent = qtyTouched ? '— entered by hand' : '— ' + (qtyResetNote || unitsWord(bNow));
    qtyResetNote = '';
    // The credit is priced off the same quantity, and the revenue off both.
    if (valueX) valueX.value = valBox.value;
    creditRecalc();
  }
  // ---- §credit / §revenue -------------------------------------------------
  //  The credit is agreed per man-day, exactly as the client charge is, and the
  //  quantity is the same quantity. So the same sum, and then the one figure
  //  that actually matters to a branch: what it keeps.
  var creditRate  = document.getElementById('credit_rate'),
      creditTotal = document.getElementById('credit_total'),
      creditAuto  = document.getElementById('credit_total_auto'),
      creditNote  = document.getElementById('credit_note'),
      valueX      = document.getElementById('billable_value_x'),
      revBox      = document.getElementById('rev_box');
  var creditTypeSel = document.getElementById('credit_type'),
      creditRateFf  = document.getElementById('credit_rate_ff'),
      creditRateLab = document.getElementById('credit_rate_lab'),
      creditRateHelp = document.getElementById('credit_rate_help'),
      creditLab     = document.getElementById('credit_total_lab'),
      creditReasonFf = document.getElementById('credit_reason_ff'),
      creditReason  = document.getElementById('credit_reason'),
      creditReset   = document.getElementById('credit_reset');
  var CUR = '<?= e(cur_sym()) ?>', EXW = <?= json_encode(Tl('office')) ?>;
  //  CR-02 (owner, 3 Dec 2026). Man-day or man-month (or no basis yet): rate × units, worked
  //  out — and typed over only with a reason (answer 1 B). Lump sum / other: typed.
  function creditKind() { var t = creditTypeSel ? creditTypeSel.value : ''; return t === '' ? 'MANDAY' : t; }
  function creditPerUnit() { var k = creditKind(); return k === 'MANDAY' || k === 'MANMONTH'; }
  var creditTyped = !!(creditAuto && creditAuto.value === '0');
  function creditUnits() {
    var k = creditKind(), b = basisSel ? basisSel.value : '';
    if (k === b) return parseFloat(qtyBox ? qtyBox.value || '0' : '0') || 1;
    return unitsFor(k);
  }
  function creditMode() {
    var perUnit = creditPerUnit(), month = creditKind() === 'MANMONTH';
    if (creditRateFf) creditRateFf.style.display = perUnit ? '' : 'none';
    if (creditRateLab) creditRateLab.textContent = 'Credit per ' + (month ? 'man-month' : 'man-day') + ' to the executing ' + EXW + ' (' + CUR + ')';
    if (creditRateHelp) creditRateHelp.textContent = month ? 'What the executing branch is paid for each man-month.' : 'What the executing branch is paid for each day.';
    if (creditTotal) { creditTotal.readOnly = false; creditTotal.style.fontWeight = perUnit && !creditTyped ? '700' : ''; }
    if (creditAuto) creditAuto.value = (perUnit && !creditTyped) ? '1' : '0';
    if (creditLab) creditLab.innerHTML = perUnit ? 'Total credit (' + CUR + ') <span class="muted">— worked out; type over it if agreed differently</span>'
      : 'Total credit (' + CUR + ') <span class="muted">— type it</span>';
  }
  // The credit basis follows the client's basis from the quotation, until the person picks one.
  var creditTypeTouched = !!(creditTypeSel && creditTypeSel.value);
  var lastKind = creditKind();
  //  Changing man-day ⇄ man-month starts the credit again: a per-day figure is not a per-month one.
  function creditKindChanged() {
    var k = creditKind();
    if (k !== lastKind) { if (creditRate) creditRate.value = ''; creditTyped = false; if (creditTotal) creditTotal.value = ''; if (creditReason) creditReason.value = ''; }
    lastKind = k; creditMode(); creditRecalc();
  }
  if (creditTypeSel) creditTypeSel.addEventListener('change', function () { creditTypeTouched = true; creditKindChanged(); });
  if (basisSel) basisSel.addEventListener('change', function () {
    if (creditTypeTouched || !creditTypeSel) return;
    if (basisSel.value === 'MANDAY' || basisSel.value === 'MANMONTH') { creditTypeSel.value = basisSel.value; creditKindChanged(); }
  });
  if (creditTotal) creditTotal.addEventListener('input', function () {
    if (creditPerUnit()) { creditTyped = true; creditMode(); }
    creditRecalc();
  });
  if (creditReset) creditReset.addEventListener('click', function (e) { e.preventDefault(); creditTyped = false; if (creditReason) creditReason.value = ''; creditMode(); creditRecalc(); });
  function creditRecalc() {
    if (!creditTotal) return;
    var q = creditUnits(), month = creditKind() === 'MANMONTH';
    var cr = parseFloat(creditRate ? creditRate.value || '0' : '0');
    var unitW = month ? ' man-month' : ' man-day', worked = Math.round(cr * q * 100) / 100;
    var showReason = false;
    if (creditPerUnit()) {
      if (cr > 0 && !creditTyped) {
        creditTotal.value = worked.toFixed(2);
        if (creditNote) creditNote.textContent = cr.toLocaleString() + ' × ' + q + unitW + (q === 1 ? '' : 's') + ' = ' + worked.toLocaleString()
          + '. Change the ' + (month ? 'months' : 'days') + ' or the dates and the total follows.';
      } else if (cr > 0 && creditTyped) {
        var typed = parseFloat(creditTotal.value || '0');
        showReason = Math.abs(typed - worked) >= 0.005;
        if (creditNote) creditNote.textContent = showReason ? 'Typed over — worked out it is ' + cr.toLocaleString() + ' × ' + q + unitW + (q === 1 ? '' : 's') + ' = ' + worked.toLocaleString() + '. Say why below.'
          : 'Same as the worked-out figure.';
      } else if (creditNote) {
        creditNote.textContent = 'Enter the credit per' + unitW + ' — the total is worked out.';
      }
    } else if (creditNote) {
      creditNote.textContent = 'Typed by you — saved exactly as entered.';
    }
    if (creditReasonFf) creditReasonFf.hidden = !showReason;
    if (creditReason) creditReason.required = showReason;
    showRevenue();
  }
  creditMode();
  //  CR-03 — an agreed credit is locked on the screen too (the save keeps it whatever is posted).
  if (<?= !empty($crLocked) ? 'true' : 'false' ?>) {
    if (creditRate) creditRate.readOnly = true;
    if (creditTotal) creditTotal.readOnly = true;
    if (creditTypeSel) creditTypeSel.disabled = true;
    [creditRate, creditTotal].forEach(function (b) { if (b) b.style.background = 'var(--soft)'; });
  }
  //  Invoice − credit. On a same-office call there is no credit, so the revenue
  //  is the whole invoice; the box only exists when it crosses offices.
  function showRevenue() {
    if (!revBox) return;
    var crossNow = cross && cross.style.display !== 'none';
    var inv = parseFloat(valBox ? valBox.value || '0' : '0');
    var cred = crossNow ? (parseFloat(creditTotal ? creditTotal.value || '0' : '0') || 0) : 0;
    if (!(inv > 0)) { revBox.style.display = 'none'; return; }
    var rev = Math.round((inv - cred) * 100) / 100;
    revBox.style.display = '';
    revBox.className = 'msg ' + (rev < 0 ? 'msg-error' : 'msg-success');
    var money = function (v) { return v.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
    revBox.innerHTML = crossNow
      ? '<strong>Revenue to this ' + (window.__officeWord || 'office') + ': ' + money(rev) + '</strong>'
        + ' <span class="muted">— total invoice ' + money(inv) + ' less the ' + money(cred)
        + ' credited to the executing ' + (window.__officeWord || 'office') + '.'
        + ' They book the ' + money(cred) + '; the two add back to the invoice.</span>'
        + (rev < 0 ? '<div><strong>The credit is more than the invoice.</strong> Check both figures.</div>' : '')
      : '<strong>Revenue to this ' + (window.__officeWord || 'office') + ': ' + money(rev) + '</strong>'
        + ' <span class="muted">— one ' + (window.__officeWord || 'office') + ' holds the order and does the work,'
        + ' so the whole invoice value is its revenue.</span>';
  }
  if (creditRate) creditRate.addEventListener('input', creditRecalc);
  window.__recalcCredit = creditRecalc;

  if (rateBox) rateBox.addEventListener('input', recalc);
  if (basisSel) basisSel.addEventListener('change', recalc);
  // The date lines and every other box that shapes the schedule are watched
  // by initEngagement, which re-prices through __recalcBillable when the
  // server comes back with the day count.
  // An existing call already has a quantity recorded; leave it alone.
  if (qtyBox && parseFloat(qtyBox.value || '0') > 0) { markTouched(true); qtySaved = parseFloat(qtyBox.value); }
  //  CR-02: a quantity typed for one basis or one shape means nothing for another — change
  //  either and it goes back to what the dates give (it can be typed over again).
  function qtyReset(why){ if (qtyTouched) { markTouched(false); qtySaved = 0; qtyResetNote = 'reset to the dates — ' + why; } }
  if (basisSel) basisSel.addEventListener('change', function(){ qtyReset('the basis changed'); recalc(); });
  var engSel = document.getElementById('eng_sel');
  if (engSel) engSel.addEventListener('change', function(){ qtyReset('the shape changed'); });
  recalc();
  window.__recalcBillable = recalc;

  // ---- §i: "every N days" only matters when the frequency is Custom ----------
  var freqSel = document.getElementById('call_freq_sel'), daysWrap = document.getElementById('call_days_wrap');
  if (freqSel && daysWrap) {
    freqSel.addEventListener('change', function(){
      daysWrap.style.display = freqSel.value === 'CUSTOM' ? '' : 'none';
    });
  }
  // ---- TPIA D5 (owner, 25 Nov 2026): man-day work suggests "One report per
  //      inspection day". Only a suggestion — made while the box is still
  //      blank and nobody has picked a frequency; any choice made by hand wins.
  if (freqSel && freqSel.querySelector('option[value="PER_DAY"]')) {
    var freqTouched = freqSel.value !== '';
    freqSel.addEventListener('change', function () { freqTouched = true; var n = document.getElementById('freq_suggest_note'); if (n) n.style.display = 'none'; });
    var suggestPerDay = function () {
      var b = document.getElementById('billable_basis'), ct = document.querySelector('select[name="credit_type"]');
      var manday = (b && b.value === 'MANDAY') || (ct && ct.value === 'MANDAY');
      if (!manday || freqTouched || freqSel.value !== '') return;
      freqSel.value = 'PER_DAY';
      var n = document.getElementById('freq_suggest_note'); if (n) n.style.display = '';
    };
    ['billable_basis'].forEach(function (id) { var el = document.getElementById(id); if (el) el.addEventListener('change', suggestPerDay); });
    var ctSel = document.querySelector('select[name="credit_type"]'); if (ctSel) ctSel.addEventListener('change', suggestPerDay);
    suggestPerDay();
  }

  // ---- §a.i / §a.ii / §a.iv: the quote drives the commercial fields ---------
  var clientSel=document.getElementById('client_sel'), qSel=document.getElementById('quote_sel'),
      lineSel=document.getElementById('qline_sel'), contractBox=document.getElementById('contract_no');

  function fillQuotes(keep){
    var want = keep ? (qSel.value || qSel.dataset.cur || '') : '';
    qSel.innerHTML = '';
    var o0=document.createElement('option'); o0.value='';
    o0.textContent = clientSel.value ? '— none / direct call —' : '— pick a client first —';
    qSel.appendChild(o0);
    if (!clientSel.value) { fillLines(null); return; }
    // The quotation already on the call is always asked for, so it stays picked.
    fetch('/client-quotes?id=' + encodeURIComponent(clientSel.value) + (want ? '&keep=' + encodeURIComponent(want) : ''))
      .then(function(r){ return r.json(); })
      .then(function(list){
        list.forEach(function(q){
          var el=document.createElement('option'); el.value=q.id; el.textContent=q.label;
          el.dataset.contract = q.contract_number || '';
          if (String(q.id) === String(want)) el.selected = true;
          qSel.appendChild(el);
        });
        if (qSel.value) loadQuote(true);
        else setContractMode(false);        // direct call — the box is the user's
      }).catch(function(){
        // The list could not load: keep the link the call already has, rather
        // than letting a save clear it.
        if (want) { var k=document.createElement('option'); k.value=want; k.textContent='The quotation already linked (list could not load)'; k.selected=true; qSel.appendChild(k); }
      });
  }
  function fillLines(ctx){
    var want = lineSel.value || lineSel.dataset.cur || '';
    lineSel.innerHTML='';
    var o0=document.createElement('option'); o0.value=''; o0.textContent='— whole quote —'; lineSel.appendChild(o0);
    if (!ctx || !ctx.lines) return;
    ctx.lines.forEach(function(l){
      var el=document.createElement('option'); el.value=l.id; el.textContent=l.label;
      el.dataset.sbu=l.sbu||''; el.dataset.service=l.service_type||'';
      el.dataset.activity=l.activity_id||''; el.dataset.amount=l.amount||''; el.dataset.unit=l.unit||'';
      el.dataset.rate=l.rate||''; el.dataset.qty=l.qty||'';
      if (String(l.id) === String(want)) el.selected = true;
      lineSel.appendChild(el);
    });
  }
  // ---- §11: the client's own works is the inspection site -------------------
  // Ticking this copies the client into the site box, adding the option if the
  // partner has never been used as a site before. The server flags them as a
  // site partner on save, so next time they are simply in the list.
  var sicBox = document.getElementById('site_is_client'), sicNote = document.getElementById('sic_note');
  function clientOptionLabel(){
    var o = clientSel.options[clientSel.selectedIndex];
    return o && o.value ? o.textContent.trim() : '';
  }
  function applySameAsClient(){
    if (!sicBox.checked) { sicNote.style.display = 'none'; return; }
    var cid = clientSel.value, label = clientOptionLabel();
    if (!cid) { sicBox.checked = false; alert('Pick the client first.'); return; }
    var found = false;
    Array.prototype.forEach.call(vendorSel.options, function(o){ if (o.value === cid) found = true; });
    if (!found) {
      var op = document.createElement('option');
      op.value = cid; op.textContent = label + ' (client)';
      vendorSel.appendChild(op);
    }
    vendorSel.value = cid;
    vendorSel.dispatchEvent(new Event('change', {bubbles:true}));
    sicNote.style.display = '';
  }
  var vendorSel = document.getElementById('vendor_sel');
  sicBox.addEventListener('change', applySameAsClient);
  // Untick it the moment somebody chooses a different site by hand.
  vendorSel.addEventListener('change', function(){
    if (sicBox.checked && vendorSel.value !== clientSel.value) {
      sicBox.checked = false; sicNote.style.display = 'none';
    }
  });
  // Reflect an already-saved call where the two are the same.
  if (vendorSel.value && vendorSel.value === clientSel.value) {
    sicBox.checked = true; sicNote.style.display = '';
  }

  function setIfEmpty(el, v){ if (el && v && !el.value) el.value = v; }
  // The contract box is owned by the quotation when one is chosen, and by the
  // user when one is not. Switching to "direct call" must NOT wipe a number the
  // user typed themselves — that was how a direct call against a live ARC ended
  // up with no contract reference at all.
  var cnHint = document.getElementById('cn_hint'), cnNote = document.getElementById('cn_note');
  function setContractMode(fromQuote, value){
    if (fromQuote) {
      contractBox.value = value || '';
      contractBox.readOnly = true;
      contractBox.style.background = 'var(--soft)';
      if (cnHint) cnHint.textContent = '— from the quotation';
      if (cnNote) cnNote.style.display = 'none';
    } else {
      contractBox.readOnly = false;
      contractBox.style.background = '';
      if (cnHint) cnHint.textContent = '— type it if this draws on an existing contract';
      if (cnNote) cnNote.style.display = '';
    }
  }
  function loadQuote(initial){
    var opt = qSel.options[qSel.selectedIndex];
    if (!qSel.value) { setContractMode(false); fillLines(null); return; }
    setContractMode(true, opt && opt.dataset.contract ? opt.dataset.contract : '');
    fetch('/quote-context?id=' + encodeURIComponent(qSel.value))
      .then(function(r){ return r.json(); })
      .then(function(ctx){
        if (!ctx) return;
        if (ctx.contract_number) contractBox.value = ctx.contract_number;
        // remembered so clearing the line falls back to the quote's own types
        window.__quoteTypes = ctx.inspection_types || null;
        // The product category is a header field on the quotation — one order,
        // one category — so it narrows off the quote rather than off the line.
        window.__quoteProduct = ctx.product_category || null;
        narrowToLine(null, window.__quoteTypes);
        // Carry the commercial terms across. On a fresh call fill everything; on
        // an existing one only fill blanks, so a deliberate change is not undone.
        // Owner, 29 Nov 2026 — the business unit comes from the quotation: its own box,
        // else its line items when they share one unit; otherwise say why it is blank.
        var sbu=document.getElementById('sbu_sel'), sbuNote=document.getElementById('sbu_q_note');
        var qUnit = ctx.sbu || ctx.unit || '';
        if (window.__callBillFromQuote && (!initial || !<?= !empty($call['id']) ? 'true' : 'false' ?>)) window.__callBillFromQuote(ctx.billing_address_id);
        if (sbu && qUnit && (!initial || !sbu.value)) { sbu.value = qUnit; sbu.dispatchEvent(new Event('change')); }
        if (sbuNote) {
          var why = '';
          if (!qUnit && ctx.units_label) why = 'This ' + (window.TERM_QUOTE || 'quotation') + ' covers ' + ctx.units_label + ' — pick the line item on step 1, or choose the ' + (window.TERM_SBU || 'business unit') + ' here.';
          else if (!qUnit) why = 'This ' + (window.TERM_QUOTE || 'quotation') + ' has no ' + (window.TERM_SBU || 'business unit') + ' — please choose one.';
          sbuNote.textContent = why; sbuNote.hidden = !why || (sbu && !!sbu.value);
        }
        var prod=document.getElementById('product_sel');
        if (prod && ctx.product_category) setIfEmpty(prod, ctx.product_category);
        // Owner, 29 Nov 2026 (Q-5): the vendor comes from the quotation when it names one;
        // otherwise it is picked or added by hand (+ Add new), with its nearest executing office.
        var vs=document.getElementById('vendor_sel'), vq=document.getElementById('vendor_q_note');
        if (vs && ctx.vendor_id && !vs.value) {
          var has=false; Array.prototype.forEach.call(vs.options, function(o){ if (o.value===String(ctx.vendor_id)) has=true; });
          if (!has) { var vo=document.createElement('option'); vo.value=String(ctx.vendor_id); vo.textContent=ctx.vendor_label||('Vendor #'+ctx.vendor_id); vo.dataset.office=String(ctx.vendor_office_id||''); vs.appendChild(vo); }
          vs.value=String(ctx.vendor_id); vs.dispatchEvent(new Event('change',{bubbles:true}));
          if (vq) { vq.textContent='From the ' + (window.TERM_QUOTE || 'quotation') + ' — change it if this call is at another works.'; vq.hidden=false; }
        } else if (vq && !ctx.vendor_id && !(vs && vs.value)) {
          vq.textContent='The ' + (window.TERM_QUOTE || 'quotation') + ' names no vendor — pick one, or "+ Add new" with its nearest executing office.'; vq.hidden=false;
        }
        var insp=document.getElementById('insp_sel');
        if (insp && ctx.inspection_types && ctx.inspection_types.length) setIfEmpty(insp, ctx.inspection_types[0]);
        // Deliberately NOT the quote total: that prices the whole order. A call
        // without a chosen line has no rate to inherit, so it is asked for.
        if (window.__recalcBillable) window.__recalcBillable();
        fillLines(ctx);
      }).catch(function(){});
  }
  // ---- §e: narrow the call's own dropdowns to what the order actually sold ---
  // The whole catalogue is the wrong list once a quotation line is chosen: that
  // line sold one service, at one product category. Offering everything is how
  // a call gets raised for work nobody quoted. The full list stays one click
  // away, because a client does occasionally ask for something extra.
  var INSP_ALL = null, PROD_ALL = null;
  function snapshot(sel){
    return Array.prototype.map.call(sel.options, function(o){
      return {v:o.value, t:o.textContent, s:o.selected};
    });
  }
  function rebuild(sel, all, allow, keep){
    if (!sel) return;
    var cur = keep || sel.value;
    sel.innerHTML = '';
    all.forEach(function(o){
      if (allow && o.v && allow.indexOf(o.v) === -1 && o.v !== cur) return;
      var op = document.createElement('option');
      op.value = o.v; op.textContent = o.t;
      if (o.v === cur) op.selected = true;
      sel.appendChild(op);
    });
    // The enhancer wraps the select in its own text input; rebuilding the
    // options behind it means that input has to be re-synced.
    var wrap = sel.closest('.ss-wrap');
    if (wrap) { var inp = wrap.querySelector('input'); if (inp) inp.value = sel.options[sel.selectedIndex] ? sel.options[sel.selectedIndex].textContent.trim() : ''; }
  }
  function narrowNote(sel, on, label){
    var ff = sel ? sel.closest('.ff') : null; if (!ff) return;
    var note = ff.querySelector('.narrow-note');
    if (!on) { if (note) note.remove(); return; }
    if (note) return;
    note = document.createElement('small');
    note.className = 'muted narrow-note';
    note.innerHTML = 'Limited to what the ' + label + ' sold. <a href="#">Show every option</a>';
    note.querySelector('a').addEventListener('click', function(e){
      e.preventDefault();
      if (sel.id === 'insp_sel' && INSP_ALL) rebuild(sel, INSP_ALL, null);
      if (sel.id === 'product_sel' && PROD_ALL) rebuild(sel, PROD_ALL, null);
      note.remove();
    });
    ff.appendChild(note);
  }
  function narrowToLine(o, ctxTypes){
    var insp = document.getElementById('insp_sel'), prod = document.getElementById('product_sel');
    if (insp && !INSP_ALL) INSP_ALL = snapshot(insp);
    if (prod && !PROD_ALL) PROD_ALL = snapshot(prod);
    // A chosen line pins one service; otherwise allow everything the quote sold.
    var allow = (o && o.dataset.service) ? [o.dataset.service]
              : (ctxTypes && ctxTypes.length ? ctxTypes : null);
    if (insp && allow) { rebuild(insp, INSP_ALL, allow, allow.length === 1 ? allow[0] : insp.value); narrowNote(insp, true, 'quotation'); }
    else if (insp && INSP_ALL) { rebuild(insp, INSP_ALL, null); narrowNote(insp, false); }
    // The category the order was priced against, pinned the same way.
    var pcat = window.__quoteProduct || null;
    // A category typed freehand on the quote is not in the master list; narrowing
    // to it would leave the box empty, so leave the full list alone instead.
    if (pcat && PROD_ALL && !PROD_ALL.some(function(o){ return o.v === pcat; })) pcat = null;
    if (prod && pcat) { rebuild(prod, PROD_ALL, [pcat], pcat); narrowNote(prod, true, 'quotation'); }
    else if (prod && PROD_ALL) { rebuild(prod, PROD_ALL, null); narrowNote(prod, false); }
  }

  // Choosing one line narrows the call to that part of the order.
  lineSel.addEventListener('change', function(){
    var o = lineSel.options[lineSel.selectedIndex];
    if (!o || !o.value) { narrowToLine(null, window.__quoteTypes || null); return; }
    narrowToLine(o, null);
    var sbu=document.getElementById('sbu_sel');
    if (sbu && o.dataset.sbu) { sbu.value=o.dataset.sbu; sbu.dispatchEvent(new Event('change')); }
    var insp=document.getElementById('insp_sel');
    if (insp && o.dataset.service) insp.value=o.dataset.service;
    // §g / §13 — the unit rate and the basis come off the chosen line. The value
    // is then this call's own quantity times that rate, never the line's total,
    // which prices the whole order rather than this one visit.
    var br=document.getElementById('billable_rate');
    if (br && o.dataset.rate) { br.value=o.dataset.rate;
      var rs=document.getElementById('rate_src'); if (rs) { rs.textContent='✓ Taken from the chosen line of the quotation. Change it if this work is priced differently.'; rs.hidden=false; } }
    var bb=document.getElementById('billable_basis');
    if (bb && o.dataset.unit) { bb.value=o.dataset.unit; bb.dispatchEvent(new Event('change', {bubbles:true})); }
    if (window.__recalcBillable) window.__recalcBillable();
    // the activity list is filled by the business-unit cascade; select afterwards
    if (o.dataset.activity) setTimeout(function(){
      var a=document.getElementById('activity_sel'); if (a) a.value=o.dataset.activity;
    }, 250);
  });
  // ---- §b: a new client's master must actually be filled in -----------------
  // The details are not optional — an order cannot be invoiced without a tax
  // identity, and an inspection cannot be carried out without an address and
  // somebody to ring. The call is still saved, so nothing typed is lost, but it
  // cannot be forwarded to an executing office until the master is complete.
  var gapBox = document.getElementById('party_gaps'), vendorSel = document.getElementById('vendor_sel');
  function gapsFor(sel, role, label) {
    if (!sel || !sel.value) return Promise.resolve(null);
    return fetch('/partner-gaps?role=' + role + '&id=' + encodeURIComponent(sel.value))
      .then(function(r){ return r.json(); })
      .then(function(g){ return (g && g.missing && g.missing.length) ? {g:g, label:label} : null; })
      .catch(function(){ return null; });
  }
  function checkGaps() {
    if (!gapBox) return;
    Promise.all([
      gapsFor(clientSel, 'client', '<?= e(Tl('client')) ?>'),
      gapsFor(vendorSel, 'site',   'site')
    ]).then(function(res){
      var bad = res.filter(Boolean);
      if (!bad.length) { gapBox.style.display = 'none'; gapBox.innerHTML = ''; return; }
      var html = '<div class="panel" style="margin:0;border:1px solid var(--warn);'
               + 'background:color-mix(in srgb,var(--warn) 8%,transparent)">'
               + '<b>⚠ The master record is not complete</b>';
      bad.forEach(function(b){
        var m = b.g.missing;
        var list = m.length === 1 ? m[0] : m.slice(0, -1).join(', ') + ' and ' + m[m.length - 1];
        html += '<div style="margin-top:6px">' + esc(b.g.name) + ' <span class="muted">(' + b.label + ')</span>'
             +  ' is missing ' + esc(list) + '. '
             +  '<a class="btn small secondary" href="' + b.g.url + '" target="_blank" rel="noopener">Complete it</a></div>';
      });
      html += '<div class="muted" style="margin-top:8px">Save this ' + '<?= e(Tl('call')) ?>'
           +  ' by all means — nothing typed is lost. It cannot be forwarded to an executing '
           +  '<?= e(Tl('office')) ?> until the details are in, because that is the point at which '
           +  'somebody has to travel there and somebody has to be invoiced.'
           +  ' <a href="#" id="gaps_recheck">Re-check</a></div></div>';
      gapBox.innerHTML = html;
      gapBox.style.display = '';
      var rc = document.getElementById('gaps_recheck');
      if (rc) rc.addEventListener('click', function(e){ e.preventDefault(); checkGaps(); });
    });
  }
  function esc(s){ var d = document.createElement('div'); d.textContent = s == null ? '' : s; return d.innerHTML; }

  // ---- §PO: the client's purchase orders flow into the call -----------------
  // Picking the client loads that client's purchase orders straight from the
  // directory; picking an order loads its line items and shows the balance left
  // on the chosen line. The endpoints (/partner-pos, /po-lines) already exist —
  // this wires the form to them so PO detail is a single source that flows in
  // from the directory instead of being re-typed (or left blank) here.
  var poSel = document.getElementById('po_sel'),
      poLineSel = document.getElementById('po_line_sel'),
      poBal = document.getElementById('po_bal_note');
  if (poSel) { poSel.dataset.cur = poSel.value || ''; }
  if (poLineSel) { poLineSel.dataset.cur = poLineSel.value || ''; }
  function updatePOBal(){
    if (!poLineSel || !poBal) return;
    var opt = poLineSel.options[poLineSel.selectedIndex];
    if (opt && opt.value && opt.dataset.balance !== undefined && opt.dataset.balance !== '') {
      poBal.textContent = 'Balance left on this line: ' + opt.dataset.balance + ' ' + (opt.dataset.unit || '');
    } else if (poLineSel.value) {
      poBal.textContent = '';
    }
  }
  function fillPOLines(keep){
    if (!poLineSel) return;
    var want = keep ? (poLineSel.value || poLineSel.dataset.cur || '') : '';
    poLineSel.innerHTML = '';
    var o0 = document.createElement('option'); o0.value=''; o0.textContent='—'; poLineSel.appendChild(o0);
    if (poBal) poBal.textContent = '';
    if (!poSel || !poSel.value) return;
    fetch('/po-lines?id=' + encodeURIComponent(poSel.value))
      .then(function(r){ return r.json(); })
      .then(function(res){
        var lines = (res && res.lines) || [];
        lines.forEach(function(l){
          var el=document.createElement('option'); el.value=l.id; el.textContent=l.label;
          el.dataset.rate = (l.rate==null?'':l.rate); el.dataset.unit = l.unit||'';
          el.dataset.balance = (l.balance==null?'':l.balance);
          if (String(l.id) === String(want)) el.selected = true;
          poLineSel.appendChild(el);
        });
        if (!lines.length && res && res.hint && poBal) {
          poBal.innerHTML = esc(res.hint.text || 'This order has no line items yet.')
            + (res.hint.url ? ' <a href="'+esc(res.hint.url)+'" target="_blank">'+esc(res.hint.link||'Open the order')+' →</a>' : '');
        }
        updatePOBal();
      }).catch(function(){});
  }
  function fillPOs(keep){
    if (!poSel) return;
    var want = keep ? (poSel.value || poSel.dataset.cur || '') : '';
    poSel.innerHTML = '';
    var o0=document.createElement('option'); o0.value='';
    o0.textContent = clientSel.value ? '— open / none —' : '— pick a client first —';
    poSel.appendChild(o0);
    var addLink = document.getElementById('po_add_link');
    if (addLink) {
      if (clientSel.value) { addLink.href = '/partner?id=' + encodeURIComponent(clientSel.value) + '&tab=purchase_orders'; addLink.style.display = ''; }
      else { addLink.style.display = 'none'; }
    }
    if (!clientSel.value) { fillPOLines(false); return; }
    fetch('/partner-pos?id=' + encodeURIComponent(clientSel.value))
      .then(function(r){ return r.json(); })
      .then(function(list){
        (list||[]).forEach(function(o){
          var el=document.createElement('option'); el.value=o.id; el.textContent=o.label;
          if (String(o.id) === String(want)) el.selected = true;
          poSel.appendChild(el);
        });
        fillPOLines(true);
      }).catch(function(){});
  }
  if (poSel) poSel.addEventListener('change', function(){ fillPOLines(false); });
  if (poLineSel) poLineSel.addEventListener('change', updatePOBal);

  clientSel.addEventListener('change', function(){ fillQuotes(false); fillPOs(false); checkGaps(); });
  if (vendorSel) vendorSel.addEventListener('change', checkGaps);
  qSel.addEventListener('change', function(){ loadQuote(false); });
  fillQuotes(true);
  fillPOs(true);
  checkGaps();
  // Coming back from the master in the other tab should not need a reload.
  window.addEventListener('focus', checkGaps);
})();
</script>

<!-- Quick-add modal -->
<div class="modal-back" id="qa_back" style="display:none;">
  <div class="modal">
    <h3 id="qa_title">Add</h3>
    <div class="ff"><label>Name *</label><input class="form-control" id="qa_name" autocomplete="off"></div>
    <?php // §b — a name on its own is not a master record. Ask for what operations
          // and accounts cannot work without, here, while the coordinator still
          // has the client on the phone. Everything else can be filled in later
          // on the full master screen. ?>
    <div class="qa-field qa-cv">
      <div class="ff"><label>GSTIN <span class="muted" id="qa_gstin_hint">— auto PAN / state</span></label><input class="form-control" id="qa_gstin"></div>
      <div class="ff"><label>PAN <span class="muted">— if there is no GSTIN</span></label><input class="form-control" id="qa_pan"></div>
      <div class="ff"><label>Address <span id="qa_req_addr">*</span></label><input class="form-control" id="qa_line1" placeholder="works / office address"></div>
      <div class="ff"><label>City <span id="qa_req_city">*</span></label><input class="form-control" id="qa_qcity"></div>
      <?php // The same state list the master screen uses. A typed state does not
            // match anything downstream, and a GSTIN already knows the answer. ?>
      <div class="ff"><label>State</label>
        <select class="form-control searchable" id="qa_state"><option value="">—</option>
          <?php foreach (lk_options_or('gst_state', GST_STATES) as $sc => $sn): ?><option value="<?= e($sn) ?>"><?= e($sn) ?></option><?php endforeach; ?>
        </select></div>
      <div class="ff"><label>Contact person <span>*</span></label><input class="form-control" id="qa_pname"></div>
      <div class="ff"><label>Mobile <span>*</span></label><input class="form-control" id="qa_pmob"></div>
      <div class="ff"><label>E-mail <span id="qa_req_mail">*</span></label><input class="form-control" id="qa_pmail"></div>
      <div class="ff ff-check"><input type="checkbox" id="qa_both"><label>Add to <strong>both</strong> <?= e(T('client')) ?> &amp; <?= e(T('vendor')) ?> lists</label></div>
      <p class="muted ff-wide" id="qa_cv_note" style="margin:2px 0 0"></p>
    </div>
    <div class="qa-field qa-office">
      <div class="ff"><label>Code</label><input class="form-control" id="qa_code"></div>
      <div class="ff"><label>City</label><input class="form-control" id="qa_city"></div>
      <div class="ff"><label>Coordinator name</label><input class="form-control" id="qa_cname"></div>
      <div class="ff"><label>Coordinator email</label><input class="form-control" id="qa_cemail"></div>
      <div class="ff"><label>Manager name</label><input class="form-control" id="qa_mname"></div>
      <div class="ff"><label>Manager email</label><input class="form-control" id="qa_memail"></div>
    </div>
    <div class="qa-field qa-activity"><p class="muted">Will be added under the <?= e(T('sbu')) ?> currently selected on the form.</p></div>
    <div id="qa_err" class="msg msg-error" style="display:none;"></div>
    <div style="margin-top:14px;display:flex;gap:8px;">
      <button class="btn" type="button" id="qa_save">Add &amp; select</button>
      <button class="btn secondary" type="button" id="qa_cancel">Cancel</button>
    </div>
  </div>
</div>
<script>window.ACTIVITY = <?= json_encode($act) ?>;
window.TERM_SBU = <?= json_encode(Tl('sbu')) ?>;
window.TERM_QUOTE = window.TERM_QUOTE || <?= json_encode(Tl('quote')) ?>;
(function(){ var s=document.getElementById('sbu_sel'), n=document.getElementById('sbu_q_note'); if (s && n) s.addEventListener('change', function(){ if (s.value) n.hidden = true; }); })();
window.__callWord = <?= json_encode(Tl('call')) ?>;
window.INSPTYPES = <?= json_encode(lk_options_or('inspection_type', INSPECTION_TYPES)) ?>;</script>

<?php // Form Designer — apply this company's label / order / hide / required overrides,
      // and move any field they added into the section they chose.
      if (function_exists("fd_overlay_html")) echo fd_overlay_html("call"); ?>
<script>
//  Owner, 8 Dec 2026 — picking a product to inspect sets its group; changing the group clears an item of another group.
(function () {
  var it = document.getElementById('pitem_sel'), gr = document.getElementById('product_sel');
  if (!it || !gr) return;
  function setGroup(v) { if (!v) return; gr.value = v; gr.dispatchEvent(new Event('change', { bubbles: true })); }
  it.addEventListener('change', function () { var o = it.options[it.selectedIndex]; if (o && o.getAttribute('data-group')) setGroup(o.getAttribute('data-group')); });
  gr.addEventListener('change', function () { var o = it.options[it.selectedIndex]; if (o && o.value && o.getAttribute('data-group') !== gr.value) { it.value = ''; it.dispatchEvent(new Event('change', { bubbles: true })); } });
})();
</script>
