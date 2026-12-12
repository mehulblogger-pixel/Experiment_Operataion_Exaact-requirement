<?php
  // Create / edit a report instance. IRN is generated automatically on create.
  // $pre carries everything already known from the chosen call / job.
  $pre = $pre ?? [];
  $v = function($field, $preKey = null) use ($doc, $pre) {
      if ($doc) return $doc[$field] ?? '';
      $preKey = $preKey ?: $field;
      return $pre[$preKey] ?? '';
  };
?>
<div class="master-head"><div><h1><?= e($doc ? ucfirst(T_EDIT('report')) : ucfirst(T_NEW('report'))) ?></h1>
  <p class="sub" style="margin:2px 0 0"><?= $doc ? 'IRN '.e($doc['irn']).' — the IRN never changes.' : 'The IRN (Inspection Reference Number) is generated automatically when you save.' ?></p></div></div>

<?php if (!$doc): ?>
<form method="get" action="/document-new" class="panel" style="display:flex;gap:8px;align-items:end;flex-wrap:wrap">
  <div class="ff" style="margin:0;flex:1;min-width:240px"><label>Start from a <?= e(Tl('call')) ?> <span class="muted">— everything known is filled in for you</span></label>
    <select class="form-control searchable" name="call" onchange="this.form.submit()"><option value="">— select a call —</option>
      <?php foreach (($calls ?? []) as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (string)($_GET['call'] ?? '')===(string)$c['id']?'selected':'' ?>><?= e($c['call_code']) ?><?= $c['client_nm'] ? ' · '.e($c['client_nm']) : '' ?></option><?php endforeach; ?>
    </select></div>
  <?php if (!empty($_GET['job'])): ?><input type="hidden" name="job" value="<?= (int)$_GET['job'] ?>"><?php endif; ?>
  <button class="btn small secondary" type="submit">Load</button>
</form>
<?php // V67 — this work order already has an approved / issued report: continue it (recommended).
      if (!empty($pre['stage_src'])): $ssrc = $pre['stage_src']; $sact = $pre['stage_act'] ?? ['as' => '']; ?>
<div class="panel" id="continue-stage" style="border:2px solid var(--ok)">
  <?php if (!empty($pre['stage_done'])): ?>
    <b>⏭ The next stage of <?= e($ssrc['irn']) ?> is already started for this <?= e(Tl('job')) ?>:</b>
    <a class="btn small" href="/document?id=<?= (int)$pre['stage_done']['id'] ?>">Open <?= e($pre['stage_done']['irn']) ?> →</a>
  <?php else: ?>
  <form method="post" action="/document-next-stage" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin:0">
    <input type="hidden" name="id" value="<?= (int)$ssrc['id'] ?>">
    <div style="flex:1 1 320px;min-width:0"><b>⏭ <?= e($ssrc['irn']) ?> is already on this <?= e(Tl('call')) ?></b> (<?= e(strtolower(IDEMS_STATUS[$ssrc['status']] ?? $ssrc['status'])) ?><?= $ssrc['inspector_name'] !== '' ? ', by ' . e($ssrc['inspector_name']) : '' ?>).
      <span class="muted">Continue from it and the new <?= e(Tl('report')) ?> starts with its items, QAP activities, observations and hold points — you only add this visit's work. <a href="/document?id=<?= (int)$ssrc['id'] ?>" target="_blank" rel="noopener">See <?= e($ssrc['irn']) ?></a></span></div>
    <?php if (($sact['as'] ?? '') === 'INSPECTOR'): ?>
      <input type="hidden" name="job_id" value="<?= (int)($pre['stage_job'] ?? 0) ?: (int)($sact['jobs'][0]['id'] ?? 0) ?>">
      <button class="btn" type="submit">⏭ Continue from <?= e($ssrc['irn']) ?> (recommended)</button>
    <?php elseif (($sact['as'] ?? '') === 'OFFICE'): ?>
      <select class="form-control" name="inspector_id" required style="width:auto">
        <?php foreach (($pre['stage_inspectors'] ?? []) as $iv): ?><option value="<?= (int)$iv['id'] ?>" <?= (int)$iv['id'] === (int)($pre['inspector_id'] ?? 0) ? 'selected' : '' ?>><?= e($iv['name']) ?></option><?php endforeach; ?>
      </select>
      <button class="btn" type="submit">⏭ Continue from <?= e($ssrc['irn']) ?> (recommended)</button>
    <?php else: ?>
      <span class="muted" style="font-size:12px">Ask the coordinator of the executing office to start the next stage for you.</span>
    <?php endif; ?>
  </form>
  <small class="muted" style="display:block;margin-top:6px">Or fill the form below for a separate, blank <?= e(Tl('report')) ?>.</small>
  <?php endif; ?>
</div>
<?php endif; ?>
<?php if (!empty($pre['stage_wip'])): $w = $pre['stage_wip']; ?>
<div class="msg-warning" style="margin-bottom:12px">ℹ <b><?= e($w['irn']) ?></b><?= !empty($w['inspector_name']) ? ' by ' . e($w['inspector_name']) : '' ?> on this <?= e(Tl('call')) ?> is still <?= e(strtolower(IDEMS_STATUS[$w['status']] ?? $w['status'])) ?>. Once it is approved you can continue from it here, with everything it records.</div>
<?php endif; ?>
<?php if ($pre): ?>
<div class="panel" style="border:1px solid var(--ok);background:color-mix(in srgb,var(--ok) 6%,transparent)">
  <b style="color:var(--ok)">✓ Prefilled from <?= e($pre['call_code'] ?? $pre['job_code'] ?? 'the call') ?></b>
  <span class="muted">— client, vendor, PO, site, product, <?= e(Tl("sbu")) ?>, office and dates have been carried across. Change anything below if needed.</span>
</div>
<?php endif; ?>
<?php endif; ?>

<form method="post" action="<?= $doc ? '/document-edit?id='.(int)$doc['id'] : '/document-new' ?>" class="panel">
  <input type="hidden" name="call_id" value="<?= (int)$v('call_id') ?>">
  <input type="hidden" name="job_id" value="<?= (int)$v('job_id') ?>">
  <?php // Field #27 (stage b) — continuing from a prior inspection: carry the source id
        //   so the created report seeds its scope from it and pulls its QAPs forward. ?>
  <?php if (!$doc && (int)$v('continue_from')): ?>
    <input type="hidden" name="continue_from" value="<?= (int)$v('continue_from') ?>">
    <div class="msg msg-ok" style="margin:0 0 12px">↩ <b>Continuing from <?= e($v('continue_irn')) ?></b> — its scope and QAP will be carried onto this report when you create it. You can edit everything after. To start blank instead, use <a href="/document-new?job=<?= (int)$v('job_id') ?><?= (int)$v('call_id') ? '&call='.(int)$v('call_id') : '' ?>">New report</a>.</div>
  <?php endif; ?>
  <h3 class="tab-sub" style="margin-top:0">Report</h3>
  <div class="form-grid">
    <?php
      $narrowed = isset($allTypes) && count($types) < count($allTypes);
      $freq = $pre['reporting_frequency'] ?? '';
      $freqLbl = $freq !== '' ? (lk_options_or('reporting_frequency', REPORT_FREQ)[$freq] ?? $freq) : '';
      if ($freq === 'CUSTOM' && !empty($pre['report_custom_days'])) $freqLbl .= ' (every ' . (int)$pre['report_custom_days'] . ' days)';
    ?>
    <div class="ff"><label>Report type *
      <?php if ($narrowed): ?><span class="muted">— limited to what this <?= e(Tl('job')) ?> owes</span><?php endif; ?></label>
      <select class="form-control searchable" name="report_type_id" required><option value="">— select —</option>
        <?php // §v — arriving from a deliverable on a job ("Write it") names the
              // format in the URL, so the engineer lands on the right one rather
              // than picking it out of a list they were meant to be narrowed to.
              $wantType = trim((string)($_GET['type'] ?? '')); ?>
        <?php $typeReady = $typeReady ?? []; ?>
        <?php // V76 — when this job owes exactly ONE report type, it is already picked (one less
              // step for the engineer); "Need a different one?" still offers the rest.
              $onlyOne = (!$doc && $wantType === '' && count($types) === 1) ? (int)(array_values($types)[0]["id"] ?? 0) : 0; ?>
        <?php foreach ($types as $t): $selT = $doc ? ((int)$doc['report_type_id'] === (int)$t['id']) : (($wantType !== '' && $t['code'] === $wantType) || $onlyOne === (int)$t['id']); $noForm = (($typeReady[(int)$t['id']] ?? 0) === 0); ?>
          <option value="<?= (int)$t['id'] ?>" <?= $selT?'selected':'' ?>><?= e($t['code']) ?> — <?= e($t['name']) ?><?= $noForm ? ' · (no form yet)' : '' ?></option><?php endforeach; ?>
      </select>
      <small class="muted">Types marked <b>(no form yet)</b> have no designed form — an admin needs to design one under Report types before it can be filled.</small>
      <?php if ($freqLbl !== ''): ?>
        <small class="muted">Reporting frequency on this <?= e(Tl('job')) ?>: <b><?= e($freqLbl) ?></b></small>
      <?php endif; ?>
      <?php if ($narrowed): ?>
        <small class="muted">Deliverables chosen at allocation: <?= e(implode(', ', $pre['deliverables'] ?? [])) ?>.
          <a href="#" onclick="var s=this.closest('.ff').querySelector('select');
             <?php foreach ($allTypes as $t): if (in_array($t['code'], $types === $allTypes ? [] : array_column($types,'code'), true)) continue; ?>
             s.add(new Option(<?= json_encode($t['code'] . ' — ' . $t['name'] . ' (not allocated)') ?>, '<?= (int)$t['id'] ?>'));
             <?php endforeach; ?>
             this.style.display='none';return false;">Need a different one?</a></small>
      <?php endif; ?></div>
    <div class="ff"><label>Title / subject</label><input class="form-control" name="title" value="<?= e($v('title')) ?>" placeholder="defaults to the report type name"></div>
    <?php
      // Inspection start / end (owner, 9 Dec 2026 — RPT-08): a date AND a time for both ends,
      // for a one-day job too. The start date is the report's inspection date (numbering and
      // registers read it unchanged). Filled from the site check-in / check-out when known.
      $wv = function ($k, $def = '') use ($doc, $pre) { return (string)($doc ? ($doc[$k] ?? '') : ($pre[$k] ?? $def)); };
    ?>
    <div class="ff" style="grid-column:1/-1">
      <label>Inspection start and end</label>
      <?php if (!$doc && !empty($pre['one_report_existing'])): ?>
        <div class="alert alert-warning" style="margin:4px 0 8px">This <?= e(Tl('job')) ?> has <b>one report for the whole deputation</b>, and it already exists:
          <a href="/document?id=<?= (int)$pre['one_report_existing']['id'] ?>"><b><?= e($pre['one_report_existing']['irn']) ?></b> — open it and carry on there →</a></div>
      <?php elseif (!$doc && !empty($pre['one_report'])): ?>
        <small class="muted" style="display:block;margin-bottom:6px">This <?= e(Tl('job')) ?> has <b>one report for the whole deputation</b>: give the first day as the start and the last day as the end.</small>
      <?php endif; ?>
      <div class="win-grid">
        <div><small class="muted">Start date</small><input class="form-control" type="date" name="inspection_date" id="win_sd" value="<?= e($doc ? ($doc['inspection_date'] ?? '') : ($pre['inspection_date'] ?? date('Y-m-d'))) ?>"></div>
        <div><small class="muted">Start time</small><input class="form-control" type="time" name="inspection_start_time" value="<?= e($wv('inspection_start_time')) ?>"></div>
        <div><small class="muted">End date</small><input class="form-control" type="date" name="inspection_end_date" id="win_ed" value="<?= e($wv('inspection_end_date')) ?>"></div>
        <div><small class="muted">End time</small><input class="form-control" type="time" name="inspection_end_time" value="<?= e($wv('inspection_end_time')) ?>"></div>
      </div>
      <small class="muted"><?= !$doc && !empty($pre['window_from_checkin']) ? 'Filled from the site check-in and check-out — correct them if needed. ' : '' ?>For a one-day inspection the end date is the same day (leave it blank and it counts as the same day).</small>
    </div>
    <style>.win-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px}.win-grid>div{min-width:0}
      @media (max-width:640px){.win-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}</style>
    <script>(function(){var s=document.getElementById('win_sd'),e=document.getElementById('win_ed');if(!s||!e)return;
      function f(){e.min=s.value||'';}s.addEventListener('change',f);f();})();</script>
    <div class="ff"><label>Office / branch</label>
      <select class="form-control searchable" name="office_id"><option value="">— your office —</option>
        <?php foreach ($offices as $o): ?><option value="<?= (int)$o['id'] ?>" <?= ((int)$v('office_id')===(int)$o['id'])?'selected':'' ?>><?= e($o['name']) ?></option><?php endforeach; ?>
      </select></div>
    <div class="ff"><label><?= e(T("sbu")) ?></label>
      <select class="form-control searchable" name="sbu"><option value="">—</option>
        <?php foreach ($sbuOpts as $sk=>$sv): ?><option value="<?= e($sk) ?>" <?= ((string)$v('sbu')===(string)$sk)?'selected':'' ?>><?= e($sv) ?></option><?php endforeach; ?>
      </select></div>
  </div>

  <h3 class="tab-sub">Parties &amp; references <span class="muted">— structured entry (Part 18)</span></h3>
  <div class="form-grid">
    <div class="ff"><label>Client <a href="#" class="addlink" data-qa="client" data-target="select[name='client_id']">+ Add new</a></label>
      <select class="form-control searchable" name="client_id"><option value="">—</option>
        <?php foreach ($clients as $c): ?><option value="<?= (int)$c['id'] ?>" <?= ((int)$v('client_id')===(int)$c['id'])?'selected':'' ?>><?= e($c['nm']) ?></option><?php endforeach; ?>
      </select></div>
    <div class="ff"><label>Vendor / manufacturer <a href="#" class="addlink" data-qa="vendor" data-target="select[name='vendor_id']">+ Add new</a></label>
      <select class="form-control searchable" name="vendor_id"><option value="">—</option>
        <?php foreach ($vendors as $c): ?><option value="<?= (int)$c['id'] ?>" <?= ((int)$v('vendor_id')===(int)$c['id'])?'selected':'' ?>><?= e($c['nm']) ?></option><?php endforeach; ?>
      </select></div>
    <div class="ff"><label>Purchase order</label><input class="form-control" name="po_ref" value="<?= e($v('po_ref')) ?>"></div>
    <div class="ff"><label>Product category</label><input class="form-control" name="product_category" value="<?= e($v('product_category')) ?>"></div>
  </div>
  <?php // Fields taken off this creation form on purpose (kept as hidden values so
        //  editing an existing report never wipes them, and IRN/PDF references keep
        //  working):
        //   • Drawing no. / Drawing rev. / QAP rev. — already carried in the
        //     document reference, so they are not asked for again here;
        //   • Project code / Project name / Material grade / Applicable standards /
        //     Location — carried from the call or captured on the report type's own
        //     designed form, not re-typed on this header;
        //   • Inspection result / Release status — set when the report is filled and
        //     finalised (the outcome does not exist yet at creation), not here. ?>
  <input type="hidden" name="project_code"   value="<?= e($doc['project_code'] ?? '') ?>">
  <input type="hidden" name="project_name"   value="<?= e($v('project_name')) ?>">
  <input type="hidden" name="drawing_no"     value="<?= e($doc['drawing_no'] ?? '') ?>">
  <input type="hidden" name="drawing_rev"    value="<?= e($doc['drawing_rev'] ?? '') ?>">
  <input type="hidden" name="qap_rev"        value="<?= e($doc['qap_rev'] ?? '') ?>">
  <input type="hidden" name="material_grade" value="<?= e($doc['material_grade'] ?? '') ?>">
  <input type="hidden" name="standards"      value="<?= e($doc['standards'] ?? '') ?>">
  <input type="hidden" name="location"       value="<?= e($v('location')) ?>">

  <h3 class="tab-sub">People</h3>
  <div class="form-grid">
    <div class="ff"><label>Inspector</label>
      <select class="form-control searchable" id="idr_inspector" name="inspector_id"><option value="">—</option>
        <?php foreach ($inspectors as $i): ?><option value="<?= (int)$i['id'] ?>" data-office="<?= (int)($i['home_office_id'] ?? 0) ?>" <?= ((int)$v('inspector_id')===(int)$i['id'])?'selected':'' ?>><?= e($i['name']) ?></option><?php endforeach; ?>
      </select></div>
    <?php //  PH-15 b (owner, 5 Dec 2026 — picture "Ok"): ONE place to pick who approves. A form with a
          //  sign-off block picks "Reviewed by" / "Approved by" there, and those people are the
          //  approval steps — so this second "Approver" box is not shown for it (its saved value is kept).
      $sbPicks = ($doc && function_exists('idems_signoff_picks')) ? idems_signoff_picks($doc) : ['has_block' => false, 'review' => null, 'approve' => null];
      if (!empty($sbPicks['has_block'])): ?>
    <div class="ff"><label>Reviewer and approver</label>
      <input type="hidden" name="approver_user_id" value="<?= (int)($doc['approver_user_id'] ?? 0) ?: '' ?>">
      <div class="form-control" style="height:auto;background:var(--soft)">
        Reviewed by <b><?= e($sbPicks['review']['name'] ?? 'not picked yet') ?></b> · Approved by <b><?= e($sbPicks['approve']['name'] ?? 'not picked yet') ?></b>
        <div class="muted" style="font-size:12px">Picked in the sign-off block of the form — <a href="/document-fill?id=<?= (int)$doc['id'] ?>">✍ Fill report</a>. The reviewer approves first, then the approver.</div>
      </div></div>
    <?php else: ?>
    <div class="ff"><label>Approver <span class="muted" id="idr_appr_hint"></span></label>
      <select class="form-control" id="idr_approver" name="approver_user_id"><option value="">— automatic (approver mapping, then reporting manager) —</option>
        <?php foreach ($approvers as $u): $nm=trim(($u['first_name']??'').' '.($u['last_name']??'')) ?: $u['username']; ?><option value="<?= (int)$u['id'] ?>" data-office="<?= (int)($u['home_office_id'] ?? 0) ?>" <?= ($doc && (int)$doc['approver_user_id']===(int)$u['id'])?'selected':'' ?>><?= e($nm) ?> · <?= e(ORG_ROLES[$u['role']] ?? $u['role']) ?></option><?php endforeach; ?>
      </select>
      <small class="muted">Only people of the inspector's office who may approve reports are listed. Leave it on automatic unless this report needs someone else.</small></div>
    <?php endif; ?>
    <?php // §R5 — fill the Approver box from the inspector→approver mapping the moment
          // an inspector is picked, so a configured approver is visible on the form
          // (and the submit never dead-ends on "no approver"). Manual pick still wins. ?>
    <script>(function(){
      var MAP = <?= json_encode($approverMap ?? []) ?>;
      var ins = document.getElementById('idr_inspector'), ap = document.getElementById('idr_approver'), hint = document.getElementById('idr_appr_hint');
      if (!ins || !ap) return;
      function setApprover(id){
        ap.value = String(id);
        if (ap.dataset.enh === '1' && ap.parentNode && ap.parentNode.className === 'ss-wrap'){
          var box = ap.parentNode.querySelector('input.form-control'), o = ap.options[ap.selectedIndex];
          if (box && o) box.value = o.textContent;
        }
        ap.dispatchEvent(new Event('change', { bubbles: true }));
      }
      //  RPT-09 (owner, 9 Dec 2026): only the inspector's own office is offered; the automatic
      //  approver is NAMED in the hint, not stored, so a later mapping or leave cover still applies.
      function office(){ var o = ins.options[ins.selectedIndex]; return o ? (o.getAttribute('data-office') || '0') : '0'; }
      function filterOffice(){
        var off = office();
        Array.prototype.forEach.call(ap.options, function(o){
          if (!o.value) return;
          var show = off === '0' || o.getAttribute('data-office') === off;
          o.hidden = !show; o.disabled = !show;
          if (!show && o.selected) ap.value = '';
        });
      }
      function sync(force){
        filterOffice();
        var mapped = MAP[ins.value];
        if (!mapped) { if (hint) hint.textContent = ins.value ? '— nobody mapped and no reporting manager: pick one' : ''; return; }
        var o = ap.querySelector('option[value="' + mapped + '"]');
        if (hint) hint.textContent = '— automatic: ' + (o ? o.textContent.split(' · ')[0] : 'the mapped approver');
        if (force && ap.value === String(mapped)) setApprover('');
      }
      ins.addEventListener('change', function(){ sync(true); });
      sync(false);   // on load, fill only if the approver is still blank
    })();</script>
    <?php // Inspection result & release status are the OUTCOME — set when the report
          //  is filled and finalised (via the report and its smart-remarks step), not
          //  on the blank creation form. Carried as hidden values so an edit here
          //  never clears a result already recorded. ?>
    <input type="hidden" name="result"         value="<?= e($doc['result'] ?? '') ?>">
    <input type="hidden" name="release_status" value="<?= e($doc['release_status'] ?? '') ?>">
    <div class="ff ff-wide"><label>Remarks</label><textarea class="form-control" name="remarks" rows="3"><?= e($doc['remarks'] ?? '') ?></textarea></div>
  </div>

  <div style="margin-top:16px">
    <?php // Field #13 — lead with the action the inspector came to do: "Generate report".
          //   The IRN is minted automatically on save (said in the subtitle above and the
          //   button's tooltip), so it need not crowd the button label. ?>
    <button class="btn" type="submit"<?= $doc ? '' : ' title="Creates the report and mints its IRN automatically"' ?>><?= $doc ? 'Save report' : 'Generate report' ?></button>
    <a class="btn secondary" href="<?= $doc ? '/document?id='.(int)$doc['id'] : '/documents' ?>">Cancel</a>
  </div>
</form>
