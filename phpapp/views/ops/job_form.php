<?php
  $act = activity_options_by_sbu();
  // Prefill from the call for a new job; use the job's own values when editing.
  $curSbu   = $job ? ($job['sbu'] ?? '')             : ($call['sbu'] ?? '');
  $curActId = $job ? ($job['activity_id'] ?? '')     : ($call['activity_id'] ?? '');
  $curInsp  = $job ? ($job['inspection_type'] ?? '') : ($call['inspection_type'] ?? '');
  // §svc — the TPIA service line agreed on the call. It carries here and, unless
  // the coordinator ticks different reports, decides the report format the job
  // is given.
  $curSvc   = $job ? ($job['service_code'] ?? '') : ($call['service_code'] ?? '');
  // §i — the reporting rhythm and the report formats are agreed on the call, so
  // they arrive here already answered. The coordinator can still change them for
  // this one deputation, but nobody has to remember what was promised.
  $curFreq  = $job ? ($job['reporting_frequency'] ?? 'NOREPORT') : (($call['reporting_frequency'] ?? '') ?: 'NOREPORT');
  $curDays  = $job ? ($job['report_custom_days'] ?? '') : ($call['report_custom_days'] ?? '');
  $curDeliv = $job
      ? (trim((string)($job['deliverables'] ?? '')) !== '' ? explode(',', $job['deliverables']) : [])
      : array_values(array_filter(array_map('trim', explode(',', (string)($call['deliverables'] ?? '')))));
  $curChg = $job && trim((string)($job['chargeable_heads'] ?? '')) !== ''
      ? chargeable_heads($job) : chargeable_heads($call ?: []);
  $curActRow = $curActId ? lk_value($curActId) : null;
  // §b.i / §b.iii — everything already settled on the call flows through, so the
  // coordinator allocates rather than re-types.
  $curFolder   = $job ? ($job['folder_link'] ?? '')   : ($call['folder_link'] ?? '');
  $curContract = $job ? ($job['contract_number'] ?? ''): ($call['contract_number'] ?? '');
  $curQuoteId  = $job ? ($job['quotation_id'] ?? '')  : ($call['quotation_id'] ?? '');
  // §b.vi — the call's visit dates become the deputation's, and more can be added.
  $curDates = call_dates_parse($job ? ($job['inspection_dates'] ?? '') : ($call['inspection_dates'] ?? ''));
  if (!$curDates && $job && !empty($job['scheduled_date'])) $curDates = [$job['scheduled_date']];
  // Older jobs kept three loose "random" dates — fold them in so nothing is lost.
  if ($job) $curDates = call_dates_parse(implode(',', array_merge($curDates,
      array_filter([$job['random_date1'] ?? '', $job['random_date2'] ?? '', $job['random_date3'] ?? '']))));
  $dateSlots = max(5, min(20, count($curDates) + 3));
  // §b.iv — cross-office means the contracting office GIVES credit to the executor.
  //  Owner, 29 Nov 2026 (bug fix) — the same "two offices" test the server uses
  //  on Save (contracting office, else the managing office, against this
  //  deputation's executing office). The screen used to decide differently, so
  //  the credit boxes could be locked while Save demanded a credit, or the other
  //  way round.
  $mng  = ($call['contracting_office_id'] ?? null) ?: ($call['ibo_office_id'] ?? null);
  $exe  = ($job['executing_office_id'] ?? null) ?: ($call['executing_office_id'] ?? null);
  if (isset($_POST['executing_office_id']) && $_POST['executing_office_id'] !== '') $exe = (int)$_POST['executing_office_id'];
  $cross = $exe && $mng && (int)$mng !== (int)$exe;
  //  Owner, 2 Dec 2026 (answers 2 and 3): on a call another office holds, the office carrying it
  //  out sees only its inter-office credit — the same rule as the deputation page
  //  (job_commercial_view()). No client price, no quotation value, and the quotation is fixed.
  $jcv = function_exists('job_commercial_view') ? job_commercial_view(['id' => (int)($job['id'] ?? 0), 'call_id' => (int)($call['id'] ?? 0),
            'executing_office_id' => $exe, 'contracting_office_id' => $mng, 'invoice_value' => $job['invoice_value'] ?? 0]) : 'FULL';
  $creditOnly = ($jcv === 'CREDIT_ONLY');
  $mngName = $mng ? (string)ops_val("SELECT name FROM offices WHERE id=?", [(int)$mng]) : '';
  $curDir = $job ? ($job['credit_direction'] ?? '') : ($cross ? 'GIVEN' : '');
  $ex = credit_explainer($mng, $exe);
  // §b.vii — our own employee, or somebody else's.
  $curKind = '';
  if ($job && !empty($job['subcon_id'])) $curKind = 'SUBCON';
  elseif ($job && !empty($job['inspector_id'])) {
      $ik = ops_val("SELECT staff_kind FROM inspectors WHERE id=?", [(int)$job['inspector_id']]);
      $curKind = ($ik === 'FREELANCER') ? 'FREELANCER' : (($ik === 'SUBCON') ? 'SUBCON' : 'ASSET');
  }
  //  Owner, 3 Dec 2026 (answer 6): "Allocate" on a person's availability card opens this
  //  screen as /job-new?call=…&inspector=… — that person comes already chosen, only on a
  //  NEW allocation, only before anything was posted, and only if this call's picker
  //  offers them at all (the office and "never sent to site" rules above still decide).
  //  It fills the box and nothing else: saving runs every check exactly as before.
  $preInsp = (!$job && !isset($_POST['inspector_id'])) ? (int)($_GET['inspector'] ?? 0) : 0;
  $preRow = null;
  if ($preInsp) foreach (($inspectors ?? []) as $pi) if ((int)$pi['id'] === $preInsp && empty($pi['nosite'])) { $preRow = $pi; break; }
  if ($preRow) { $pk = strtoupper((string)($preRow['staff_kind'] ?? '')); $curKind = in_array($pk, ['FREELANCER', 'SUBCON'], true) ? $pk : 'ASSET'; }
  function contact_block($info, $role) {
    if (!$info) { echo '<div class="muted">No ' . e($role) . ' selected on the call.</div>'; return; }
    $p = $info['p'];
    //  Owner, 1 Dec 2026 (phone screens): name, first contact and mobile on one line you tap
    //  for the full card (GSTIN, address, every contact). Open on a laptop, folded on a phone.
    $c0 = $info['contacts'][0] ?? null;
    echo '<details class="info-party ph-fold" open><summary><strong>' . e($p['display_name'] ?: $p['legal_name']) . '</strong>'
       . ($c0 ? ' <span class="muted">· ' . e($c0['name']) . ((($c0['mobile'] ?? '') ?: ($c0['phone'] ?? '')) ? ' · ' . e(($c0['mobile'] ?? '') ?: ($c0['phone'] ?? '')) : '') . '</span>' : '') . '</summary>';
    echo '<div class="muted">' . e($p['code']) . '</div>';
    if ($p['gstin']) echo '<div class="muted">GSTIN ' . e($p['gstin']) . '</div>';
    $addr = $info['addresses'][0] ?? null;
    if ($addr) echo '<div class="muted">' . e(function_exists('addr_text') ? addr_text(array_diff_key($addr, ['pincode' => 1])) : trim(($addr['line1'] ?? '') . ' ' . ($addr['city'] ?? '') . ' ' . ($addr['state'] ?? ''))) . '</div>';
    if ($info['contacts']) {
      echo '<table class="mini"><tr><th>Contact</th><th>Designation</th><th>Mobile</th><th>Email</th></tr>';
      foreach ($info['contacts'] as $c) echo '<tr><td>' . e($c['name']) . '</td><td>' . e($c['designation'] ?: '—') . '</td><td>' . e($c['mobile'] ?: $c['phone'] ?: '—') . '</td><td>' . e($c['email'] ?: '—') . '</td></tr>';
      echo '</table>';
    } else echo '<div class="muted">No contact persons recorded.</div>';
    echo '</details>';
  }
?>
<div class="master-head">
  <div><h1><?= $job ? 'Edit ' . e(Tl('job')) . ' ' . e($job['job_code']) : 'Allocate ' . e(Tl('call')) . ' ' . e($call['call_code']) ?></h1>
    <p class="sub" style="margin:2px 0 0">Everything agreed on the <?= e(Tl('call')) ?> is already filled in below. Pick who does it and when — the <?= e(Tl('engineer')) ?> is e-mailed once a date is set.</p></div>
</div>
<?php if (!empty($error)): ?><div class="msg msg-error"><?= e($error) ?></div><?php endif; ?>
<?php // Only appears once the gate has actually stopped somebody, and only for
      // a manager. A reason is required — an override with no reason is worse
      // than no override, because it looks like a decision was made. ?>
<?php if (!empty($certBlock) && competence_can_override()): ?>
<div class="panel" style="border:1px solid var(--warn);background:color-mix(in srgb,var(--warn) 8%,transparent)">
  <b>Allow it anyway?</b>
  <p class="muted" style="margin:4px 0 8px">This will be recorded against the <?= e(Tl('job')) ?> with your name, and an
    assessor will read it. Say what makes this acceptable — for example that the renewal is issued and the hard copy is awaited.</p>
  <input class="form-control" form="jobform" name="cert_override_note" required
         value="<?= e($_POST['cert_override_note'] ?? '') ?>"
         placeholder="e.g. renewal issued 12 Jul, certificate in hand, hard copy awaited">
</div>
<?php endif; ?>

<?php // The same shape for the documents the client's site demands. Kept
      // separate from the certificate box because they are different failures
      // with different fixes — one is our competence record, the other is
      // somebody's passport — and an assessor reads them as different things. ?>
<?php if (!empty($siteDocBlock) && competence_can_override()): ?>
<div class="panel" style="border:1px solid var(--warn);background:color-mix(in srgb,var(--warn) 8%,transparent)">
  <b>Send them anyway?</b>
  <p class="muted" style="margin:4px 0 8px">The site may still turn them away at the gate. This is recorded against
    the <?= e(Tl('job')) ?> with your name. Say what makes it acceptable — for example that the client has confirmed
    entry in writing, or the pass is being issued on arrival.</p>
  <input class="form-control" form="jobform" name="sitedoc_override_note" required
         value="<?= e($_POST['sitedoc_override_note'] ?? '') ?>"
         placeholder="e.g. client security confirmed by e-mail that the gate pass will be issued on the day">
</div>
<?php endif; ?>

<?php // #2 — the double-booking override. Appears only when the chosen person
      // is already booked on one of these dates, and only for a manager. Same
      // deal as the two above: a reason is required and it is kept on record. ?>
<?php if (!empty($dblBookBlock) && competence_can_override()): ?>
<div class="panel" style="border:1px solid var(--warn);background:color-mix(in srgb,var(--warn) 8%,transparent)">
  <b>Double-book them anyway?</b>
  <p class="muted" style="margin:4px 0 8px"><?= e($dblBookBlock) ?> This is recorded against the <?= e(Tl('job')) ?>
    with your name. Say what makes it acceptable — for example that the other booking is a short desk review, or the
    two sites are on the same campus.</p>
  <input class="form-control" form="jobform" name="dblbook_override_note" required
         value="<?= e($_POST['dblbook_override_note'] ?? '') ?>"
         placeholder="e.g. other job that day is a half-day desk review at the same office">
</div>
<?php endif; ?>

<?php // The contract position, stated before the form is filled in. A blocked
      // allocation is refused on submit as well, but being told up front is the
      // difference between a warning and a wasted five minutes. ?>
<?php if (!empty($gate) && !$gate['allowed']): ?>
<div class="panel" style="border:1px solid var(--bad);background:color-mix(in srgb,var(--bad) 7%,transparent)">
  <b style="color:var(--bad)">⛔ This order cannot be allocated against</b>
  <div class="muted" style="margin-top:4px"><?= e($gate['reason']) ?>
    <?php if (!empty($gate['pending'])): ?>
      An exception is <?= e(strtolower(override_status_text($gate['pending']))) ?>.
    <?php else: ?>
      Ask for an exception from the <?= e(Tl('call')) ?>.
      <?= e(override_flow_text($gate['state'] === 'EXPIRED' ? 'EXPIRED' : 'EXHAUSTED')) ?>
    <?php endif; ?>
  </div>
  <div style="margin-top:8px;display:flex;gap:6px;flex-wrap:wrap">
    <a class="btn small secondary" href="/call?id=<?= (int)$call['id'] ?>">Back to the <?= e(Tl('call')) ?></a>
    <a class="btn small secondary" href="/contract-overrides">Contract exceptions</a>
  </div>
</div>
<?php elseif (!empty($gate) && !empty($gate['override'])): ?>
<div class="panel" style="border:1px solid var(--ok)">
  <b style="color:var(--ok)">Exception in force</b>
  <span class="muted">Granted by <?= e($gate['override']['decided_by']) ?> —
    <?= (int)$gate['override']['uses_taken'] ?> of <?= (int)$gate['override']['uses_allowed'] ?> allocation(s) used.
    Allocating here uses one of them.</span>
</div>
<?php endif; ?>

<div class="panel info-panel">
  <h3 class="tab-sub">Client &amp; vendor details (from the call)</h3>
  <div class="panel-split">
    <div><div class="info-role">Client</div><?php contact_block($clientInfo ?? null, 'client'); ?></div>
    <div><div class="info-role">Vendor / Site</div><?php contact_block($vendorInfo ?? null, 'vendor'); ?></div>
  </div>
</div>

<?php if ($curFolder || $curContract || $curQuoteId): ?>
<div class="panel" style="background:var(--soft)">
  <b>From the <?= e(Tl('call')) ?></b>
  <div style="margin-top:6px;display:flex;gap:18px;flex-wrap:wrap">
    <?php if ($curContract): ?><span>Contract <b><?= e($curContract) ?></b></span><?php endif; ?>
    <?php if ($curFolder): ?><span>📁 <a href="<?= e($curFolder) ?>" target="_blank" rel="noopener">Shared folder</a></span><?php endif; ?>
    <?php if (!empty($call['inspection_dates'])): ?><span><?= count(call_dates_parse($call['inspection_dates'])) ?> date(s) requested by the <?= e(Tl('client')) ?></span><?php endif; ?>
  </div>
</div>
<?php endif; ?>

<form method="post" id="jobform" data-call="<?= (int)($call['id'] ?? 0) ?>" action="<?= $job ? '/job-edit?id=' . (int)$job['id'] : '/job-new?call=' . (int)$call['id'] ?>" class="panel">
<?php // R9 — optimistic-lock baseline: refuse a save if the job changed since it was opened. ?>
<input type="hidden" name="row_version" value="<?= e($job['updated_at'] ?? '') ?>">
<div data-tabs data-tabs-key="jobform" data-tabs-style="stepper"<?= $job ? ' data-tabs-save="always" data-tabs-save-hint="Save keeps every step as it is — you do not need to go through the rest."' : '' ?> class="form-tabs">
<section class="fs-pane" data-tab="Who goes">
<?php // Owner, 1 Dec 2026 (phone screens, question 4): choosing the engineer is the job of this
      // screen, so "Who does it" comes first on step 1 and "Assignment" follows. ?>
  <h3 class="tab-sub" style="margin-top:0">Who does it</h3>
  <div class="form-grid">
    <div class="ff"><label>Actual scheduled date <span class="muted">— when we are going</span></label>
      <input class="form-control" type="date" id="req_date" name="scheduled_date"
             value="<?= e($_POST['scheduled_date'] ?? (($job['scheduled_date'] ?? '') ?: ($call['inspection_required_date'] ?? ''))) ?>">
      <small class="muted">Move this and the end date moves with it.</small></div>
    <?php // Owner, 29 Nov 2026 — one, two or three inspection calls a day for one engineer,
          // each with its hours; all of them together never above the day's limit. Blank
          // hours = the whole day, exactly as before. ?>
    <?php $dayMax = function_exists('day_book_hours_max') ? day_book_hours_max() : 8;
          $halfH = function_exists('company_half_day_hours') ? company_half_day_hours() : 4;
          $curDh = $_POST['day_hours'] ?? ((float)($job['day_hours'] ?? 0) > 0 ? rtrim(rtrim((string)$job['day_hours'], '0'), '.') : '');
          $curDu = strtoupper((string)($_POST['day_unit'] ?? ($job['day_unit'] ?? ''))); ?>
    <div class="ff"><label>Hours on site each day <span class="muted">— blank = the whole day (<?= e(hrs_txt($dayMax)) ?>)</span></label>
      <input class="form-control" type="number" step="0.5" min="0.5" max="<?= e((string)$dayMax) ?>" id="day_hours" name="day_hours"
             value="<?= e((string)$curDh) ?>" placeholder="e.g. 3" data-half="<?= e((string)$halfH) ?>" data-max="<?= e((string)$dayMax) ?>">
      <small class="muted">Up to <?= (int)(function_exists('day_book_calls_max') ? day_book_calls_max() : 3) ?> <?= e(Tlp('call')) ?> a day for one <?= e(Tl('engineer')) ?>, together at most <?= e(hrs_txt($dayMax)) ?>.</small></div>
    <?php // Owner, 4 Dec 2026 — the shift, three buttons on the same row as the hours, Full day by
          // default. Night: never the same engineer on the day shift of that date or the morning after. ?>
    <?php if (function_exists('sp_shift')): $curSh = sp_shift(['shift' => $_POST['shift'] ?? ($job['shift'] ?? '')]); ?>
    <div class="ff"><span class="lab-like" id="shift_lab">Shift</span>
      <div class="sp-seg" role="radiogroup" aria-labelledby="shift_lab">
        <?php foreach (SP_SHIFTS as $k => $v): ?><label><input type="radio" name="shift" value="<?= e($k) ?>" <?= $curSh === $k ? 'checked' : '' ?>><span><?= $k === 'NIGHT' ? '🌙 ' : '' ?><?= e($v) ?></span></label><?php endforeach; ?>
      </div>
      <small class="muted">Night is charged at the <?= e(Tl('call')) ?>'s night rate; one <?= e(Tl('engineer')) ?> is never on day and night together.</small></div>
    <?php endif; ?>
    <?php // Owner, 2 Dec 2026 (answer "B"): a date before today is allowed with the reason it is
          // entered late; the reason goes into History. Shown the moment such a date is typed. ?>
    <?php $lateVal = (string)($_POST['late_reason'] ?? ''); $lateShow = !empty($lateDates) || $lateVal !== ''; ?>
    <div class="ff ff-wide" id="late_ff"<?= $lateShow ? '' : ' hidden' ?>>
      <p class="msg" style="margin:0 0 6px;background:color-mix(in srgb,var(--warn) 12%,transparent);border:1px solid color-mix(in srgb,var(--warn) 45%,transparent);border-radius:10px;padding:8px 10px" id="late_note">
        ⚠ This date is before today. It can be saved — say why it is entered late; the reason is kept in History with your name.</p>
      <label>Why is this entered late? <span class="req" aria-hidden="true">*</span></label>
      <input class="form-control" name="late_reason" id="late_reason" value="<?= e($lateVal) ?>" placeholder="e.g. visit done on 30 Nov on the client's phone instruction; entered on return">
    </div>
    <script>(function(){ var d=document.getElementById('req_date'), ff=document.getElementById('late_ff'), r=document.getElementById('late_reason'), today=<?= json_encode(date('Y-m-d')) ?>;
      if(!d||!ff||!r) return; var saved=<?= json_encode((string)($job['scheduled_date'] ?? '')) ?>;
      function chk(){ var past = d.value && d.value < today && d.value !== saved; ff.hidden = !past && !r.value; r.required = past; }
      d.addEventListener('change', chk); d.addEventListener('input', chk); chk(); })();</script>

    <?php // Discipline this deputation needs. Optional — when set, the engineers
          //   who hold that trade are listed first and marked ✓, and you can
          //   type the discipline into the picker's search box to filter to
          //   them. It never hides anyone: an unusual assignment is still one
          //   click away. Shown only when a Trade list has been set up.
          $reqTrade = (int)($reqTrade ?? ($job['req_trade_id'] ?? 0)); $tradeOpts = $tradeOpts ?? []; ?>
    <?php if ($tradeOpts): ?>
    <div class="ff"><label>Required trade / discipline <span class="muted">— optional; lists matching <?= e(Tlp('engineer')) ?> first</span></label>
      <select class="form-control searchable" id="req_trade_sel" name="req_trade_id" onchange="if(window.rankByTrade)rankByTrade()">
        <option value="">— any discipline —</option>
        <?php foreach ($tradeOpts as $tid=>$tlabel): ?>
          <option value="<?= (int)$tid ?>" <?= $reqTrade===(int)$tid?'selected':'' ?>><?= e($tlabel) ?></option>
        <?php endforeach; ?>
      </select>
      <?php if (!empty($reqTradeFrom)): ?><small class="muted" id="req_trade_from">From the product category <b><?= e($reqTradeFrom) ?></b><?= !empty($prodTradeLabels) && count($prodTradeLabels) > 1 ? ' — its usual disciplines: ' . e(implode(', ', $prodTradeLabels)) : '' ?>.</small><?php endif; ?>
      <small class="muted">Set each person's discipline on their <a href="/m/inspectors" target="_blank">record</a>.</small></div>
    <?php endif; ?>
    <div class="ff"><label>Who does it</label>
      <select class="form-control" id="kind_sel" name="staff_kind_pick">
        <option value="ASSET"      <?= $curKind==='ASSET'?'selected':'' ?>>Our own employee</option>
        <option value="NONASSET"   <?= in_array($curKind,['FREELANCER','SUBCON'],true)?'selected':'' ?>>Not our employee</option>
      </select></div>
    <div class="ff" id="nonasset_ff" style="<?= in_array($curKind,['FREELANCER','SUBCON'],true)?'':'display:none' ?>"><label>…which kind</label>
      <select class="form-control" id="nonkind_sel" name="non_asset_kind">
        <option value="FREELANCER" <?= $curKind==='FREELANCER'?'selected':'' ?>>Freelancer</option>
        <option value="SUBCON"     <?= $curKind==='SUBCON'?'selected':'' ?>>Sub-contractor</option>
      </select></div>
    <?php // ISO/IEC 17020 §6.1 — anybody with a lapsed REQUIRED certificate is
          // marked in the list before they are picked, so a coordinator is not
          // told only after filling the whole form in. The server refuses it
          // regardless; this is courtesy, not the control. ?>
    <?php $certDate = competence_job_date($job ?: [], $call); ?>
    <?php // #2 — the smart pick. The system ranks who is the best fit for THIS
          //   call by the agreed ladder: whoever did the last inspection for the
          //   same client & vendor (continuity) first, then anyone who has worked
          //   for this client, then everyone else — and flags a date clash for
          //   anyone already booked on one of the required dates. It is a
          //   recommendation, not a lock: click a chip to pick that person, or
          //   choose freely from the full list below.
          $sugg = $suggestions ?? []; $topSugg = array_slice($sugg, 0, 6);
          $clashCount = count(array_filter($sugg, fn($s) => !$s['available']));
          // Module 24 — eligibility verdict context for the suggested candidates, so the
          // "Eligible / Expiring / Check / Blocked" call is visible while choosing, not only
          // as a save error. Kept to the small suggested set for performance.
          $jf = (isset($job) && is_array($job)) ? $job : [];
          $eligCtx = [
              'on_date'         => $certDate ?? date('Y-m-d'),
              //  Owner, 29 Nov 2026 (bug fix) — on a NEW allocation the business unit
              //  and type come from the inspection call; they used to be read from a
              //  saved deputation only, so "Eligible" was shown too easily.
              'req_trade_id'    => (int)($_POST['req_trade_id'] ?? ($jf['req_trade_id'] ?? 0)),
              'sbu'             => (string)($curSbu ?? ($jf['sbu'] ?? '')),
              'inspection_type' => (string)($curInsp ?? ($jf['inspection_type'] ?? '')),
              'client_id'       => (isset($call) && is_array($call)) ? (int)($call['client_id'] ?? 0) : 0,
              'vendor_id'       => (isset($call) && is_array($call)) ? (int)($call['vendor_id'] ?? 0) : 0,
          ]; ?>
    <?php if ($topSugg): ?>
    <div class="ff ff-wide" id="best_insp_panel">
      <label>Suggested <?= e(Tlp('engineer')) ?> <span class="muted">— best fit for this <?= e(Tl('call')) ?> first. Click to pick.</span></label>
      <?php if (!empty($jobDates)): ?><small class="muted">Checked against these dates: <?= e(implode(', ', $jobDates)) ?>.</small><?php endif; ?>
      <div class="sugg-row" style="display:flex;flex-wrap:wrap;gap:8px;margin-top:6px;">
        <?php foreach ($topSugg as $s):
              $cls = $s['score'] >= 4 ? 'p-ok' : ($s['score'] >= 2 ? 'p-info' : '');
              $lapsedS = competence_lapsed((int)$s['id'], $certDate); ?>
          <button type="button" class="sugg-chip" data-insp="<?= (int)$s['id'] ?>" data-trade="<?= (int)($s['trade_id'] ?? 0) ?>" data-team="<?= e($s['team_role'] ?? 'FIELD') ?>"
                  title="<?= e($s['reason']) ?><?= $s['available'] ? '' : ' — busy on ' . e(implode(', ', $s['clash'])) ?>"
                  style="text-align:left;border:1px solid var(--line);border-radius:10px;padding:8px 12px;background:var(--card);cursor:pointer;<?= $s['available'] ? '' : 'opacity:.7;' ?>">
            <span style="font-weight:700;"><?= e($s['name']) ?></span>
            <?php if ($s['emp_code']): ?><span class="muted"> (<?= e($s['emp_code']) ?>)</span><?php endif; ?>
            <?php if (!empty($s['trade_match'])): ?><span class="pill p-ok trade-mark" style="margin-left:6px;">✓ discipline</span><?php endif; ?>
            <?php if ($s['score'] >= 2): ?><span class="pill <?= $cls ?>" style="margin-left:6px;"><?= $s['score'] >= 4 ? '★ last on this client & vendor' : 'worked for client' ?></span><?php endif; ?>
            <?php if (!$s['available']): ?><span class="pill p-warn avail-pill" style="margin-left:6px;">busy <?= e(implode(', ', $s['clash'])) ?></span>
            <?php elseif (!empty($s['part'])): // owner, 29 Nov 2026 — part-booked: say how much is left ?>
              <?php foreach ($s['part'] as $pd => $ph): ?><span class="pill p-info avail-pill" style="margin-left:6px;" title="Already <?= e(hrs_txt($ph)) ?> booked on <?= e($pd) ?>"><?= e(hrs_txt(max(0, day_book_hours_max() - $ph))) ?> free on <?= e($pd) ?></span><?php endforeach; ?>
            <?php else: ?><span class="pill p-ok avail-pill" style="margin-left:6px;">free</span><?php endif; ?>
            <?php if ($lapsedS): ?><span class="pill p-warn" style="margin-left:6px;">cert lapsed</span><?php endif; ?>
            <?php // Module 24 — the headline eligibility verdict, mirroring the save-time gate.
              if (function_exists('inspector_eligibility')): $elig = inspector_eligibility((int)$s['id'], $eligCtx);
                [$eLbl, $eCls] = inspector_eligibility_pill($elig['status']);
                $eTip = implode(' · ', array_map(fn($r) => $r['text'], $elig['reasons'])); ?>
              <span class="pill <?= e($eCls) ?> elig-mark" style="margin-left:6px;" title="<?= e($eTip) ?>"><?= e($eLbl) ?></span>
            <?php endif; ?>
            <?php // Module 25 — the impartiality verdict, mirroring the declared-threat gate
              // and flagging familiarity (repeated assignment) for review. Shown only when it
              // is not simply Clear, to avoid doubling the reassuring ✓ pills.
              if (function_exists('inspector_impartiality')): $imp = inspector_impartiality((int)$s['id'], $eligCtx);
                if ($imp['status'] !== 'CLEAR'): [$iLbl, $iCls] = inspector_impartiality_pill($imp['status']);
                  $iTip = implode(' · ', array_map(fn($r) => $r['text'], $imp['reasons'])); ?>
                <span class="pill <?= e($iCls) ?> imp-mark" style="margin-left:6px;" title="<?= e($iTip) ?>"><?= e($iLbl) ?></span>
              <?php endif; endif; ?>
          </button>
        <?php endforeach; ?>
      </div>
      <?php if ($clashCount): ?><small class="muted"><?= (int)$clashCount ?> of the suggested <?= e(Tlp('engineer')) ?> are already booked on one of these dates — pick a free one where you can.</small><?php endif; ?>
    </div>
    <?php endif; ?>
    <?php //  Combined visit (owner, 5–6 Dec 2026): the other calls at this vendor, to tick — any client.
          //  Where it shows, the older same-client note below is not repeated.
          $visitPanel = function_exists('visit_form_panel') ? visit_form_panel($call, $job) : ''; echo $visitPanel; ?>
    <?php if (!empty($pendingSiblings) && $visitPanel === ''): ?>
    <div class="ff ff-wide">
      <div class="msg" style="background:var(--soft);border:1px solid var(--line);border-radius:10px;padding:10px 12px;">
        <strong>Plan these together.</strong>
        <?= count($pendingSiblings) ?> other <?= count($pendingSiblings) === 1 ? e(Tl('call')) : e(Tlp('call')) ?>
        for this <?= e(Tl('client')) ?> &amp; <?= e(Tl('vendor')) ?> <?= count($pendingSiblings) === 1 ? 'is' : 'are' ?> still waiting to be allocated:
        <?php foreach ($pendingSiblings as $ps): ?>
          <a href="/call?id=<?= (int)$ps['id'] ?>" style="margin-right:8px;"><?= e($ps['call_code']) ?><?= !empty($ps['inspection_required_date']) ? ' (' . e(substr($ps['inspection_required_date'], 0, 10)) . ')' : '' ?></a>
        <?php endforeach; ?>
        <br><small class="muted">Assigning the same <?= e(Tl('engineer')) ?> across them keeps one person on the client's site instead of shuttling several.</small>
      </div>
    </div>
    <?php endif; ?>
      <?php //  Owner, 8 Dec 2026: the four groups of "Which team" are buttons — switch on as many as
            //  you need, and the list shows only those groups. Field engineers are on at the start;
            //  "Never sent to site" people are shown greyed and cannot be picked (the save refuses them). ?>
    <div class="ff ff-wide team-pick-row">
      <?php //  Owner, 8 Dec 2026 ("tabs are not inline on laptop"): its own full-width row above the
            //  list, so the four buttons sit on one line on a laptop and wrap only on a phone. ?>
      <div class="team-pick" id="insp_teams" role="group" aria-label="Which team to list">
        <span class="muted">Show:</span>
        <?php foreach (team_role_groups() as $tk => $tv): ?>
        <button type="button" class="team-chip<?= $tk === 'NOSITE' ? ' team-chip-off' : '' ?>" data-team="<?= e($tk) ?>" aria-pressed="<?= $tk === 'FIELD' ? 'true' : 'false' ?>"><?= e($tv) ?> <span class="n">0</span></button>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="ff"><label><?= e(T('engineer')) ?> <span class="muted">— type a discipline to filter</span></label>
      <select class="form-control searchable" id="insp_pick" name="inspector_id"><option value="">—</option>
        <?php foreach ($inspectors as $i): $lapsed = competence_lapsed((int)$i['id'], $certDate);
              $itrade = ((int)($i['trade_id'] ?? 0) && function_exists('trade_label')) ? trade_label($i['trade_id']) : '';
              if ($itrade === '—') $itrade = ''; ?>
          <?php // Keep the picked person selected when the form comes back from a
                //   soft-block (double-booking / cert), so the reason box can be
                //   filled without re-choosing everybody. ?>
          <?php $selInsp = isset($_POST['inspector_id']) ? ($_POST['inspector_id']==$i['id']) : (($job && $job['inspector_id']==$i['id']) || ($preRow && (int)$i['id'] === $preInsp)); ?>
          <option value="<?= (int)$i['id'] ?>" data-kind="<?= e($i['staff_kind'] ?? 'ASSET') ?>" data-trade="<?= (int)($i['trade_id'] ?? 0) ?>" data-team="<?= e(strtoupper((string)($i['team_role'] ?: 'FIELD'))) ?>"<?= !empty($i['other_office']) ? ' data-xoff="1"' : '' ?><?= !empty($i['nosite']) ? ' disabled data-nosite="1"' : '' ?> <?= ($selInsp && empty($i['nosite']))?'selected':'' ?>><?= e($i['name']) ?><?= $i['emp_code']?' ('.e($i['emp_code']).')':'' ?><?= !empty($i['other_office']) ? ' — ' . e($i['other_office']) . ' office' : '' ?><?= $itrade!=='' ? ' · '.e($itrade) : '' ?><?= $lapsed ? ' — certificate lapsed' : '' ?><?= !empty($i['nosite']) ? ' — never sent to site (change their team to allow site work)' : '' ?></option>
        <?php endforeach; ?>
      </select>
      <small class="muted" id="insp_hint"></small>
      <?php if ($preRow): ?><small class="muted" id="insp_pre" style="display:block">Chosen from the availability board — <?= e($preRow['name']) ?>. You can still pick someone else.</small>
      <?php elseif ($preInsp): ?><small class="muted" id="insp_pre" style="display:block">The <?= e(Tl('engineer')) ?> picked on the availability board is not offered for this <?= e(Tl('call')) ?> (another <?= e(Tl('office')) ?>, or not sent to site) — pick someone here.</small><?php endif; ?>
      <?php // OA-01.4 (owner, 29 Nov 2026 — release 3): with a discipline set, only the
            //  engineers who hold it are listed; "Show everyone" brings back the rest. ?>
      <?php // AL-10 (b), owner answer "A": field engineers are listed; coordinators and back-office
            //  people who can be deputed come with "Show everyone"; "never sent to site" never. ?>
      <label class="chk" id="insp_all_wrap" style="margin-top:6px"><input type="checkbox" id="insp_show_all"> <span id="insp_all_txt">Show other disciplines too</span></label>
      <?php //  Owner, 2 Dec 2026: an office deputes its own engineers. With the admin-given right
            //  "See and depute other offices' engineers", this tick adds the other offices' people,
            //  each marked with their office (the inter-office credit then applies). ?>
      <?php $xoffN = count(array_filter($inspectors, fn($i) => !empty($i['other_office']))); ?>
      <?php if (!empty($seeOtherOffices) && $xoffN): ?>
      <label class="chk" id="insp_xoff_wrap" style="margin-top:4px"><input type="checkbox" id="insp_show_xoff"> <span>Show <?= e(Tlp('engineer')) ?> of other offices (<?= (int)$xoffN ?>) — the inter-office credit applies</span></label>
      <?php endif; ?></div>
    <div class="ff" id="subcon_ff" style="<?= $curKind==='SUBCON'?'':'display:none' ?>"><label>Sub-contracting agency</label>
      <select class="form-control searchable" name="subcon_id"><option value="">—</option>
        <?php foreach ($subcons as $s): ?><option value="<?= (int)$s['id'] ?>" <?= ($job && $job['subcon_id']==$s['id'])?'selected':'' ?>><?= e($s['agency']) ?><?= $s['inspector_name']?' — '.e($s['inspector_name']):'' ?></option><?php endforeach; ?>
      </select></div>
    <?php // Field-finding #11 — the who-carries-it-out message lives ON this (Engineer) tab, and the
          // script below jumps here when it's missing, instead of bouncing to the first tab. ?>
    <p id="who-msg" class="msg msg-error" hidden style="margin:0 0 8px">Choose <?= e(Tla('engineer')) ?>, or a sub-contracting agency, before allocating.</p>
    <div class="ff"><label>Sub-con cost (<?= e(cur_sym()) ?>)</label><input class="form-control" type="number" step="0.01" name="subcon_cost" value="<?= e($job['subcon_cost'] ?? '') ?>"></div>
    <?php // Anything else this one cost that is not salary, a claimed expense or
          // a sub-contractor — a hired instrument, a permit, a courier. Without
          // a box for it, it either goes unrecorded or is pushed into a heading
          // where it does not belong. ?>
    <div class="ff"><label>Any other cost (<?= e(cur_sym()) ?>)</label>
      <input class="form-control" type="number" step="0.01" name="other_cost" value="<?= e(($job['other_cost'] ?? '') ?: '') ?>"></div>
    <div class="ff"><label>What was it for?</label>
      <input class="form-control" name="other_cost_note" value="<?= e($job['other_cost_note'] ?? '') ?>"
             placeholder="e.g. hired UT thickness gauge"></div>
  </div>
</section>
<section class="fs-pane" data-tab="Who goes">
  <h3 class="tab-sub" style="margin-top:0">Assignment</h3>
  <div class="form-grid">
    <div class="ff"><label>Executing office</label>
      <select class="form-control searchable" id="jexec_sel" name="executing_office_id" data-contracting="<?= (int)($mng ?: 0) ?>">
        <?php foreach ($offices as $o): $sel = $job ? $job['executing_office_id']==$o['id'] : (($call['executing_office_id']??null)? $call['executing_office_id']==$o['id'] : $o['code']==='AHM'); ?>
          <option value="<?= (int)$o['id'] ?>" <?= $sel?'selected':'' ?>><?= e($o['name']) ?></option><?php endforeach; ?>
      </select></div>
    <div class="ff"><label>Stage</label>
      <select class="form-control" name="stage"><?php foreach (lk_options_or('job_stage', JOB_STAGES) as $k=>$v): ?><option value="<?= e($k) ?>" <?= (($job['stage'] ?? 'ALLOCATED')===$k)?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
    <div class="ff"><label>How it is worked</label>
      <select class="form-control" name="job_type"><?php foreach (lk_options_or('job_type', JOB_TYPES) as $k=>$v): ?><option value="<?= e($k) ?>" <?= (($job['job_type'] ?? 'INSPECTION')===$k)?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?></select>
      <small class="muted">A resident posting runs over a period; set the start and completion dates.</small></div>
    <div class="ff ff-wide ff-check">
      <label><input type="checkbox" name="is_outstation" value="1"
        <?= !empty($job['is_outstation'] ?? ($call['is_outstation'] ?? 0)) ? 'checked' : '' ?>>
        Outstation — the <?= e(Tl('engineer')) ?> travels to reach this site</label>
      <small class="muted">Carried from the <?= e(Tl('call')) ?>. Travel days either side are costed to this <?= e(Tl('sbu')) ?> and activity code.</small></div>
    <?php // §svc — service line carried from the work order; it sets the report format.
          $svcFmtJ = [];
          foreach (svc_catalog() as $__s) {
              if (function_exists('svc_globally_active') && !svc_globally_active($__s['code'])) continue;
              $__pc = function_exists('svc_report_primary') ? svc_report_primary($__s['code'], (int)($call['client_id'] ?? 0)) : '';
              if ($__pc !== '') { $__nm = ops_val("SELECT name FROM report_types WHERE code=?", [$__pc]); $svcFmtJ[$__s['code']] = ['code' => $__pc, 'name' => $__nm ?: $__pc]; }
          } ?>
    <div class="ff"><label>Service line <span class="muted">(from the <?= e(Tl('call')) ?> — sets the report format)</span></label>
      <select class="form-control" id="service_sel" name="service_code"><option value="">—</option>
        <?php foreach (svc_catalog() as $__s): if (function_exists('svc_globally_active') && !svc_globally_active($__s['code'])) continue; ?>
          <option value="<?= e($__s['code']) ?>" <?= $curSvc===$__s['code']?'selected':'' ?>><?= e($__s['name']) ?></option>
        <?php endforeach; ?>
      </select>
      <p class="muted" id="svc_fmt_hint" style="margin:6px 0 0;font-size:12px"></p>
      <script>
        window.SVC_FMT = <?= json_encode($svcFmtJ) ?>;
        (function(){ var sel=document.getElementById('service_sel'), h=document.getElementById('svc_fmt_hint');
          function upd(){ var f=window.SVC_FMT[sel.value];
            h.innerHTML = f ? ('→ Report format: <strong>'+f.name+'</strong> ('+f.code+') — allocated automatically. Tick different reports below to override.') : ''; }
          if(sel){ sel.addEventListener('change',upd); upd(); }
        })();
      </script></div>
    <?php //  Owner, 29 Nov 2026 (bug fix) — the label promised a narrowed list but
          //  every type was shown. Narrowed, as on the inspection call form, to the
          //  types the quotation sold (plus the one already chosen); "Show every
          //  type" brings back the full list. No quotation → the full list. ?>
    <?php $qTypes = [];
          $qidT = (int)($curQuoteId ?: 0);
          if ($qidT) { try { $qTypes = array_values(array_filter(array_map('strval', array_column(ops_all("SELECT DISTINCT service_type FROM quote_lines WHERE quote_id=? AND COALESCE(service_type,'')<>''", [$qidT]) ?: [], 'service_type')))); } catch (Throwable $e) { $qTypes = []; } } ?>
    <div class="ff"><label>Type of inspection <span class="muted">(from the <?= e(Tl('call')) ?><?= $qTypes ? ', limited to what the ' . e(Tl('quote')) . ' sold' : '' ?>)</span></label>
      <select class="form-control searchable" id="insp_sel" name="inspection_type"><option value="">—</option>
        <?php // OK-08 on the allocation form too (29 Nov 2026): a type stored as words keeps its option.
              [$jfTypes, $curInsp] = function_exists('call_inspection_type_options') ? call_inspection_type_options($curInsp) : [lk_options_or('inspection_type', INSPECTION_TYPES), $curInsp];
              foreach ($jfTypes as $k=>$v):
              $inQ = !$qTypes || in_array((string)$k, $qTypes, true) || $curInsp === (string)$k; ?>
          <?php if ($inQ): ?><option value="<?= e($k) ?>" <?= $curInsp===(string)$k?'selected':'' ?>><?= e($v) ?></option><?php endif; ?>
        <?php endforeach; ?>
      </select>
      <?php if ($qTypes): ?>
        <small class="muted"><a href="#" id="insp_all_link">Show every type</a></small>
        <script>
        (function(){
          var ALL = <?= json_encode(array_map(fn($k, $v) => [(string)$k, (string)$v], array_keys(lk_options_or('inspection_type', INSPECTION_TYPES)), array_values(lk_options_or('inspection_type', INSPECTION_TYPES)))) ?>;
          var a = document.getElementById('insp_all_link'), sel = document.getElementById('insp_sel');
          if (a && sel) a.addEventListener('click', function (e) {
            e.preventDefault(); var cur = sel.value; sel.innerHTML = '<option value="">—</option>';
            ALL.forEach(function (o) { var op = document.createElement('option'); op.value = o[0]; op.textContent = o[1]; if (o[0] === cur) op.selected = true; sel.appendChild(op); });
            sel.dispatchEvent(new Event('change', { bubbles: true })); a.parentNode.remove();
          });
        })();
        </script>
      <?php endif; ?></div>
    <div class="ff"><label><?= e(T("sbu")) ?> <span class="muted">(from call)</span></label>
      <select class="form-control" id="sbu_sel" name="sbu"><option value="">—</option><?php foreach (lk_options_or('sbu', OPS_SBUS) as $k=>$v): ?><option value="<?= e($k) ?>" <?= $curSbu===$k?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
    <div class="ff"><label>Activity code <span class="muted">(from call)</span></label>
      <select class="form-control" id="activity_sel" name="activity_id"><option value="">— pick <?= e(Tl("sbu")) ?> first —</option>
        <?php if ($curActRow) echo '<option value="'.(int)$curActRow['id'].'" selected>'.e($curActRow['label']).'</option>'; ?>
      </select></div>

  </div>
</section>
<section class="fs-pane" data-tab="When">
  <h3 class="tab-sub" style="margin-top:0">Order &amp; dates</h3>
  <div class="form-grid">
    <?php // The contract number is agreed once, on the quotation, and carried
          // from there — quotation → inspection call → deputation. It is shown
          // here rather than chosen, because choosing it again from a register
          // is how a month's profit ends up booked against somebody else's
          // contract. The register entry is created on saving if it is not
          // already there, so the profitability screens have it without anybody
          // maintaining a second list by hand. ?>
    <div class="ff"><label><?= e(T('boss')) ?> <span class="muted">— carried from the <?= e(Tl('quote')) ?> / <?= e(Tl('call')) ?></span></label>
      <?php if ($curContract !== ''): ?>
        <input class="form-control" value="<?= e($curContract) ?>" readonly style="background:var(--soft);font-weight:700">
        <small class="muted">Profit on this <?= e(Tl('job')) ?> is booked against this number. It is filed under
          <a href="/m/boss"><?= e(Tlp('boss')) ?></a> automatically when you save.</small>
      <?php else: ?>
        <input class="form-control" value="" readonly placeholder="— none yet —" style="background:var(--soft)">
        <small class="muted"><span class="pill p-warn">not agreed yet</span>
          No <?= e(Tl('boss')) ?> has come through on the <?= e(Tl('quote')) ?> or the <?= e(Tl('call')) ?>.
          The <?= e(Tl('job')) ?> can still be allocated — record the number on the <?= e(Tl('quote')) ?> when the
          client confirms it, and everything raised against it lines up from then on.</small>
      <?php endif; ?>
      <?php // Kept so an existing deputation does not lose the register row it
            // was already pointing at when the number is still blank. ?>
      <input type="hidden" name="boss_id" value="<?= e((string)($job['boss_id'] ?? '')) ?>"></div>

    <?php // §viii — one heading, and it is the quotation. The contract number is
          // a property of the order, not a second thing to choose here: it is
          // shown beneath, read-only, exactly as it stands on the call. ?>
    <?php if ($creditOnly): $qShow = null; foreach (($quotes ?? []) as $qq) if ((string)$qq['id'] === (string)$curQuoteId) $qShow = $qq; ?>
    <div class="ff" data-ro="1"><label><?= e(T('quote')) ?> <span class="muted">— fixed by the <?= e($mngName ?: 'contracting') ?> office</span></label>
      <input type="hidden" name="quotation_id" value="<?= e((string)$curQuoteId) ?>">
      <div class="form-control" style="background:var(--soft)"><?= $qShow ? e($qShow['quote_no']) . ((int)$qShow['rev'] > 0 ? ' R' . (int)$qShow['rev'] : '') : '—' ?></div>
    <?php else: ?>
    <div class="ff"><label><?= e(T('quote')) ?></label>
      <select class="form-control searchable" name="quotation_id"><option value="">— none —</option>
        <?php foreach (($quotes ?? []) as $qq): ?><option value="<?= (int)$qq['id'] ?>" <?= ((string)$curQuoteId===(string)$qq['id'])?'selected':'' ?>><?= e($qq['quote_no']) ?><?= (int)$qq['rev']>0?' R'.$qq['rev']:'' ?> · <?= e(cur_sym()) ?><?= nf((float)$qq['total_amount'],0) ?></option><?php endforeach; ?>
      </select>
    <?php endif; ?>
      <small class="muted">Carried from the <?= e(Tl('call')) ?>. Links this <?= e(Tl('job')) ?> to the order — advance / payment-hold rules and deliverables carry over, and revenue is tracked against it.
        <?php if ($curContract !== ''): ?><br>Contract <b><?= e($curContract) ?></b>.
        <?php else: ?><br><span class="pill p-warn">contract number pending</span><?php endif; ?></small></div>

    <?php // §when — the three dates mean three different things and were being
          // typed as though they were interchangeable:
          //   received  — the day the contracting branch got the call
          //   required  — the day the client asked for
          //   scheduled — the day we are actually going
          // The first two are settled on the call and are shown here, not
          // re-typed. Only the actual date is chosen here, and everything else
          // — the end date, the visit count, the working-day arithmetic —
          // follows from it. ?>
    <div class="ff"><label><?= e(TH('call')) ?> received <span class="muted">— from the <?= e(Tl('call')) ?></span></label>
      <input class="form-control" type="date" value="<?= e($call['call_received_date'] ?? '') ?>" readonly style="background:var(--soft)"></div>
    <div class="ff"><label><?= e(TH('client')) ?>'s required date <span class="muted">— from the <?= e(Tl('call')) ?></span></label>
      <input class="form-control" type="date" value="<?= e($call['inspection_required_date'] ?? '') ?>" readonly style="background:var(--soft)"></div>
    <?php // AL-10 (a), owner 2 Dec 2026: the scheduled date and the hours now sit at the top of
          // "Who does it", beside the engineers, so who is free is seen while choosing. ?>

    <?php // Owner, 29 Nov 2026 (third message): half man-day billing only when the
          // client's order / quotation / contract sells a "Half man-day" at its own
          // price. Full man-day can always be chosen. Otherwise the hours only book
          // the engineer's day. A deputation already saved as half keeps its box. ?>
    <?php $hp = $halfPrice ?? null;
          //  HM-05 (owner, 2 Dec 2026): the call was raised on a quotation line sold per man-day
          //  or per half man-day — that carries to the end; the hours never change it.
          [$lineDu, $lineRow] = (function_exists('call_line_day_unit') && !empty($call)) ? call_line_day_unit($call) : ['', null]; ?>
    <?php if ($lineDu !== ''): ?>
    <div class="ff"><label>Billed as</label>
      <input type="hidden" id="day_unit" name="day_unit" value="<?= e($lineDu) ?>" data-half-rate="<?= e((string)($lineDu === 'HALF' ? ($hp['rate'] ?? 0) : 0)) ?>">
      <input class="form-control" type="text" readonly style="background:var(--soft)"
             value="<?= $lineDu === 'HALF' ? 'Half man-day' . ($hp ? ' — ' . e(fmoney($hp['rate'])) : '') : 'Full man-day' ?>">
      <small class="muted">From the <?= e(Tl('call')) ?>'s quotation line <?= (int)($lineRow['line_no'] ?? 0) + 1 ?> (<?= $lineDu === 'HALF' ? 'Half man-day' : 'Man-day' ?>). To bill it the other way, change the line on the <?= e(Tl('call')) ?>. The hours only plan the <?= e(Tl('engineer')) ?>'s day.</small></div>
    <?php elseif ($hp || $curDu === 'HALF'): ?>
    <div class="ff"><label>Billed as</label>
      <select class="form-control" id="day_unit" name="day_unit" data-half-rate="<?= e((string)($hp['rate'] ?? 0)) ?>">
        <option value="FULL" <?= $curDu !== 'HALF' ? 'selected' : '' ?>>Full man-day</option>
        <option value="HALF" <?= $curDu === 'HALF' ? 'selected' : '' ?>>Half man-day<?= $hp ? ' — ' . e(fmoney($hp['rate'])) : '' ?></option>
      </select>
      <small class="muted" id="day_unit_note"><?php if ($hp): ?>Half man-day price <?= e(fmoney($hp['rate'])) ?> from the <?= e($hp['from']) ?>. Choose Full or Half man-day — what you choose is what is billed. The hours only plan the <?= e(Tl('engineer')) ?>'s day.<?php else: ?>Saved as a half man-day earlier. This <?= e(Tl('call')) ?>'s quotation, contract and <?= e(Tl('client')) ?> order have no half man-day price now — choose Full man-day to save it again.<?php endif; ?></small></div>
    <?php else: ?>
    <div class="ff"><label>Billed as</label>
      <input class="form-control" type="text" value="Full man-day" readonly style="background:var(--soft)">
      <small class="muted">The hours only book the <?= e(Tl('engineer')) ?>'s day. Half man-day billing needs a "Half man-day" line with its price on the quotation, the contract's quotation or the <?= e(Tl('client')) ?>'s order.</small></div>
    <?php endif; ?>

    <?php // The shape is settled on the call; it is shown here and can be
          // corrected, and the boxes that shape needs appear with it. ?>
    <div class="ff"><label>Shape of the engagement</label>
      <select class="form-control" id="eng_sel" name="engagement_type">
        <?php $curEng = ($job['engagement_type'] ?? '') ?: (($call['engagement_type'] ?? '') ?: 'SINGLE');
              foreach (lk_options_or('engagement_type', engagement_types()) as $k => $v): ?>
          <option value="<?= e($k) ?>" <?= $curEng === $k ? 'selected' : '' ?>><?= e($v) ?></option>
        <?php endforeach; ?>
      </select>
      <small class="muted" id="eng_hint"></small></div>

    <div class="ff eng-box" data-for="CONTINUOUS"><label>How many days, continuously?</label>
      <input class="form-control" type="number" min="1" max="365" id="days_count" name="days_count"
             value="<?= e((($job['days_count'] ?? '') ?: ($call['days_count'] ?? '')) ?: '') ?>">
      <small class="muted">Working days — Sundays and this <?= e(Tl('office')) ?>'s public holidays are stepped over.</small></div>

    <div class="ff eng-box" data-for="MONTHLY"><label>How many months on site?</label>
      <input class="form-control" type="number" min="1" max="36" id="months_count" name="months_count"
             value="<?= e((($job['months_count'] ?? '') ?: ($call['months_count'] ?? '')) ?: '') ?>">
      <small class="muted">1st to the last day of the month, whatever day it starts.</small></div>
    <div class="ff eng-box" data-for="MONTHLY"><label>Man-month basis <span class="muted">— blank follows the <?= e(Tl('client')) ?></span></label>
      <select class="form-control" name="manmonth_basis">
        <option value="">— as agreed with the <?= e(Tl('client')) ?> —</option>
        <?php $curMm = (string)(($job['manmonth_basis'] ?? '') ?: ($call['manmonth_basis'] ?? ''));
              foreach (MANMONTH_BASES as $k => $v): ?>
          <option value="<?= e($k) ?>" <?= $curMm === $k ? 'selected' : '' ?>><?= e($v) ?></option>
        <?php endforeach; ?>
      </select></div>
    <div class="ff eng-box" data-for="MONTHLY"><label>Minimum working days</label>
      <input class="form-control" type="number" min="1" max="31" name="manmonth_min_days"
             value="<?= e(((($job['manmonth_min_days'] ?? 0) ?: ($call['manmonth_min_days'] ?? 0))) ?: '') ?>" placeholder="e.g. 26"></div>

    <div class="ff eng-box" data-for="PATTERN"><label>How does it repeat?</label>
      <select class="form-control" id="pattern_kind" name="pattern_kind">
        <?php $curPk = (($job['pattern_kind'] ?? '') ?: ($call['pattern_kind'] ?? '')) ?: 'WEEKDAYS';
              foreach (lk_options_or('pattern_kind', PATTERN_KINDS) as $k => $v): ?>
          <option value="<?= e($k) ?>" <?= $curPk === $k ? 'selected' : '' ?>><?= e($v) ?></option>
        <?php endforeach; ?>
      </select></div>
    <div class="ff eng-box" data-for="PATTERN" id="pat_n_box"><label id="pat_n_label">How many</label>
      <input class="form-control" type="number" min="1" max="30" id="pattern_n" name="pattern_n"
             value="<?= e((($job['pattern_n'] ?? '') ?: ($call['pattern_n'] ?? '')) ?: '') ?>"></div>
    <div class="ff ff-wide eng-box" data-for="PATTERN" id="pat_wd_box"><label>On these days</label>
      <div class="chip-row pickbox" style="max-height:none">
        <?php $jwd = array_filter(array_map('intval', explode(',', (string)(($job['schedule_weekdays'] ?? '') ?: ($call['schedule_weekdays'] ?? '')))));
              foreach (WEEKDAY_NAMES as $n => $nm): ?>
          <label class="ff-check"><input type="checkbox" name="schedule_weekdays[]" value="<?= $n ?>" <?= in_array($n, $jwd, true) ? 'checked' : '' ?>> <?= e($nm) ?></label>
        <?php endforeach; ?>
      </div></div>
    <div class="ff eng-box" data-for="PATTERN"><label>Repeat until</label>
      <input class="form-control" type="date" id="schedule_end_date" name="schedule_end_date"
             value="<?= e(($job['schedule_end_date'] ?? '') ?: ($call['schedule_end_date'] ?? '')) ?>"></div>

    <?php // §price — the man-days ARE the quantity. Entering 6 here and watching
          // the money stay at one day's rate is the commonest way a deputation
          // gets invoiced short: the value was carried from the call once and
          // then never followed the days. It follows them now. ?>
    <div class="ff"><label>Man-days <span class="muted">— 0 counts them from the dates</span></label>
      <input class="form-control" type="number" step="0.5" id="j_mandays" name="mandays" value="<?= e($job['mandays'] ?? '0') ?>">
      <small class="muted" id="md_note"></small></div>

    <?php // The client named these days; they are not ours to invent. Two lines
          // to begin with and one more on request, rather than twenty empty boxes. ?>
    <div class="ff ff-wide eng-box" data-for="MULTIPLE">
      <label>The dates the <?= e(Tl('client')) ?> asked for</label>
      <div id="datebox" style="margin-top:4px;display:flex;gap:8px;flex-wrap:wrap">
        <?php $slots = max(2, count($curDates));
              for ($i = 0; $i < $slots; $i++): ?>
          <div class="ff dateline" style="margin:0;max-width:200px">
            <input class="form-control" type="date" name="inspection_dates[]" value="<?= e($curDates[$i] ?? '') ?>"></div>
        <?php endfor; ?>
      </div>
      <div style="margin-top:6px"><button type="button" class="btn small secondary" id="adddate">+ Add another date</button></div>
    </div>

    <?php // Whether the engineer can actually be there. Every date, checked
          // against what they are already booked on and against days marked off
          // — and where there is a clash, who else in the branch is free. ?>
    <div class="ff ff-wide">
      <div class="msg" id="sched_out" style="display:none;margin:0" data-forced="<?= e(implode(',', call_dates_parse((string)(($job['force_dates'] ?? '') ?: ($job ? '' : ($call['force_dates'] ?? '')))))) ?>"></div>
    </div>
    <?php // A run of named dates may need more than one engineer. Drawn only
          // when the shape has several visits, so a single-day allocation is not
          // handed a table with one row in it. ?>
    <div class="ff ff-wide" id="visit_rows" style="display:none;margin-top:4px"></div>
    <input type="hidden" name="_job_id" value="<?= (int)($job['id'] ?? 0) ?>">
    <input type="hidden" name="inspection_start_date" id="insp_start"
           value="<?= e($job['inspection_start_date'] ?? '') ?>">
    <input type="hidden" name="inspection_end_date" id="insp_end"
           value="<?= e($job['inspection_end_date'] ?? '') ?>">

  </div>
</section>
<section class="fs-pane" data-tab="Money">
  <h3 class="tab-sub" style="margin-top:0">Money</h3>
  <div class="form-grid">
    <?php // Two different numbers, and confusing them is how a branch's profit
          // stops meaning anything. The invoice value is what the client is
          // charged. The credit is what one branch passes another for doing the
          // work, and it exists only when those are two different branches.
          // Revenue is the invoice less any credit given away — so added across
          // the branches it comes back to the invoice value exactly. ?>
    <?php $unitRate = (float)($call['billable_rate'] ?? 0);
          $unitBasis = (string)($call['billable_basis'] ?? '');
          $unitLabel = $unitBasis ? (lk_options_or('charge_unit', CHARGE_UNITS)[$unitBasis] ?? $unitBasis) : 'unit'; ?>
    <?php if ($creditOnly): ?>
    <div class="ff ff-wide"><div class="msg" style="margin:0">The <?= e(Tl('client')) ?>'s price on this <?= e(Tl('call')) ?> is held by the <b><?= e($mngName ?: 'contracting') ?></b> office, which holds the contract. Your office sees its inter-office credit below.</div>
      <input type="hidden" id="j_rate" name="billable_rate_display" value="<?= e($unitRate ?: '') ?>" data-basis="<?= e($unitLabel) ?>" data-basis-code="<?= e($unitBasis) ?>">
      <input type="hidden" id="j_invoice" name="invoice_value" value="<?= e($job['invoice_value'] ?? $call['billable_value'] ?? '') ?>">
      <input type="hidden" id="j_invoice_auto" name="invoice_value_auto" value="<?= ($job && (float)($job['invoice_value'] ?? 0) > 0) ? '0' : '1' ?>"></div>
    <?php else: ?>
    <div class="ff"><label>Unit rate <span class="muted">— as quoted, from the <?= e(Tl('call')) ?></span></label>
      <input class="form-control" type="number" step="0.01" id="j_rate" name="billable_rate_display"
             value="<?= e($unitRate ?: '') ?>" readonly style="background:var(--soft)"
             data-basis="<?= e($unitLabel) ?>" data-basis-code="<?= e($unitBasis) ?>">
      <small class="muted"><?= $unitRate > 0
        ? 'Per ' . e(strtolower($unitLabel)) . ', taken from the order line on the ' . e(Tl('call')) . '.'
        : 'No rate came through on the ' . e(Tl('call')) . ' — type the invoice value below by hand.' ?></small></div>
    <div class="ff"><label>Invoice value to the <?= e(Tl('client')) ?> (<?= e(cur_sym()) ?>, ex-GST)</label>
      <input class="form-control" type="number" step="0.01" id="j_invoice" name="invoice_value"
             value="<?= e($job['invoice_value'] ?? $call['billable_value'] ?? '') ?>">
      <input type="hidden" id="j_invoice_auto" name="invoice_value_auto" value="<?= ($job && (float)($job['invoice_value'] ?? 0) > 0) ? '0' : '1' ?>">
      <small class="muted" id="inv_note">Rate × man-days. Type over it if this one is billed differently.</small></div>
    <?php endif; ?>
    <?php // §revenue — the one figure a branch is actually judged on, behind its
          // own permission. A coordinator needs the credit to do the job and has
          // no business seeing what the branch earns on it. ?>
    <?php if (can_see_revenue() && !$creditOnly): ?>
      <div class="ff ff-wide"><div class="msg" id="j_rev" style="display:none;margin:0"></div>
        <input type="hidden" id="j_is_cross" value="<?= $cross ? '1' : '0' ?>"></div>
    <?php else: ?>
      <div class="ff ff-wide"><p class="muted" style="margin:0">The revenue on this <?= e(Tl('job')) ?> is not shown to your role.</p></div>
    <?php endif; ?>
    <?php // Marking the credit required on a same-office deputation meant the
          // browser refused to submit a form over a box that should not have
          // been there at all, and the button simply did nothing. ?>
    <?php // §credit — priced per man-day, exactly as the client charge is, and
          // off the same man-days. Only the total used to be entered, so a
          // six-day deputation could carry one day's credit and the branch on
          // the other end was short without anybody seeing why. ?>
    <?php // CR-02 (owner, 3 Dec 2026): per man-day or per man-month, as the credit type says;
          // the total is worked out in the same unit and may be typed over with the reason why. ?>
    <?php $jCrReason = (string)($job['credit_override_reason'] ?? '');
          //  CR-03: once the two offices agreed the credit on the call, the deputation takes it — locked.
          $jCrLocked = $cross && function_exists('credit_is_agreed') && credit_is_agreed($call) && credit_per_unit($call); ?>
    <?php if ($jCrLocked): ?>
    <div class="ff ff-wide eng-cross"><div class="msg msg-success" style="margin:0">🔒 Credit agreed on the <?= e(Tl('call')) ?>: <strong><?= e(fmoney($call['credit_rate'])) ?> <?= e(credit_unit_word($call)) ?></strong> — this <?= e(Tl('job')) ?>'s credit is that rate × its own days.</div></div>
    <?php endif; ?>
    <div class="ff eng-cross"><label id="j_credit_rate_lab">Credit per man-day to the executing <?= e(Tl('office')) ?> (<?= e(cur_sym()) ?>)</label>
      <input class="form-control" type="number" step="0.01" id="j_credit_rate" name="credit_rate"
             value="<?= e($cross ? (!empty($jCrLocked) ? $call['credit_rate'] : ((($job['credit_rate'] ?? 0) ?: ($call['credit_rate'] ?? 0)) ?: '')) : '') ?>"<?= !empty($jCrLocked) ? ' readonly data-locked="1" style="background:var(--soft)"' : '' ?>
             <?= $cross ? '' : 'readonly placeholder="— not applicable —" style="background:var(--soft)"' ?>>
      <small class="muted"><?= $cross
        ? 'What the executing ' . e(Tl('office')) . ' is paid for each day.'
        : 'One ' . e(Tl('office')) . ' both holds the order and does the work, so nothing passes between offices.' ?></small></div>
    <div class="ff eng-cross"><label>Total credit (<?= e(cur_sym()) ?>)<?= $cross ? ' *' : '' ?> <span class="muted">— worked out; type over it if agreed differently</span></label>
      <input class="form-control" type="number" step="0.01" id="j_credit" name="expected_credit"
             value="<?= e($cross ? ($job['expected_credit'] ?? $call['expected_credit'] ?? '') : '') ?>"
             <?= $cross ? ('required' . (!empty($jCrLocked) ? ' readonly data-locked="1" style="background:var(--soft)"' : '')) : 'readonly placeholder="— not applicable —" style="background:var(--soft)"' ?>>
      <input type="hidden" id="j_credit_auto" name="expected_credit_auto"
             value="<?= (($job && (float)($job['expected_credit'] ?? 0) > 0 && (float)($job['credit_rate'] ?? 0) <= 0) || $jCrReason !== '') ? '0' : '1' ?>">
      <small class="muted" id="j_credit_note"><?= $cross
        ? 'The holding ' . e(Tl('office')) . ' books the invoice less this figure; the executing one books this figure.'
        : '' ?></small></div>
    <div class="ff ff-wide eng-cross" id="j_credit_reason_ff"<?= $jCrReason === '' ? ' hidden' : '' ?>><label for="j_credit_reason">Why is the credit different from the worked-out figure?<span class="req" aria-hidden="true">*</span></label>
      <input class="form-control" id="j_credit_reason" name="credit_override_reason" maxlength="500" value="<?= e($jCrReason) ?>">
      <small class="muted"><a href="#" id="j_credit_reset">Use the worked-out figure</a> · the reason is kept on the <?= e(Tl('job')) ?> and in History.</small></div>
    <div class="ff"><label>Credit type</label>
      <select class="form-control searchable" id="j_credit_type" name="credit_type"<?= !empty($jCrLocked) ? ' disabled' : '' ?>><?php foreach (lk_options_or('credit_type', CREDIT_TYPES) as $k=>$v): ?><option value="<?= e($k) ?>" <?= (($job['credit_type'] ?? $call['credit_type'] ?? '')===$k)?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
    <?php // §iv — when the contracting office and the executing office are not the
          // same, the contracting office GIVES the credit. That is not a choice
          // to be made afresh on every allocation, so it is selected already and
          // follows the executing office if that is changed here. ?>
    <div class="ff"><label>Credit direction</label>
      <select class="form-control searchable" id="dir_sel" name="credit_direction" data-new="<?= $job ? '0' : '1' ?>">
        <?php // A same-office job has no inter-office credit at all, and needs to
              // be able to say so rather than being forced to pick a direction. ?>
        <option value="" <?= $curDir===''?'selected':'' ?>>— none (one office does both) —</option>
        <?php foreach (lk_options_or('credit_direction', CREDIT_DIRECTIONS) as $k=>$v): ?><option value="<?= e($k) ?>" <?= ($curDir===$k)?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?>
      </select>
      <small class="muted" id="dir_note"><?= e($ex['text']) ?></small></div>

  </div>
</section>
<section class="fs-pane" data-tab="Reporting &amp; site">
  <h3 class="tab-sub" style="margin-top:0">Reporting &amp; closure</h3>
  <div class="form-grid">
    <div class="ff"><label>Reporting frequency</label>
      <select class="form-control" id="freq_sel" name="reporting_frequency"><?php foreach (lk_options_or('reporting_frequency', REPORT_FREQ) as $k=>$v): ?><option value="<?= e($k) ?>" <?= $curFreq===$k?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
    <div class="ff" id="custom_days_wrap" style="<?= $curFreq==='CUSTOM'?'':'display:none' ?>"><label>…every how many days?</label>
      <input class="form-control" type="number" min="1" name="report_custom_days" value="<?= e($curDays) ?>" placeholder="e.g. 3"></div>

    <div class="ff ff-wide"><label>Shared folder / drive link <span class="muted">— carried from the <?= e(Tl('call')) ?></span></label>
      <input class="form-control" type="url" name="folder_link" value="<?= e($curFolder) ?>" placeholder="https://…">
      <input type="hidden" name="contract_number" value="<?= e($curContract) ?>"></div>

    <div class="ff ff-wide"><label>Deliverables / reports required after completion</label>
      <div class="checkgrid">
        <?php foreach (deliverable_options() as $k=>$v): ?>
          <label class="chk"><input type="checkbox" name="deliverables[]" value="<?= e($k) ?>" <?= in_array($k, $curDeliv, true)?'checked':'' ?>> <?= e($v) ?></label>
        <?php endforeach; ?>
      </div>
      <small class="muted">Each format ticked here is handed to the <?= e(Tl('engineer')) ?> as a report to produce — they appear on the <?= e(Tl('report')) ?> screen ready to fill, using the <?= e(Tl('client')) ?>'s own format where one is on file. The list is the <a href="/report-types"><?= e(Tl('report')) ?> types</a> register.</small></div>

    <?php // §4.1 — the per-deputation declaration. Kept on the job because that
          // is the record an assessor pulls when they pick one inspection at
          // random and ask "what checked that this person was impartial here?" ?>
    <div class="ff ff-wide"><label>Impartiality — this <?= e(Tl('job')) ?></label>
      <label class="chk"><input type="checkbox" name="impartiality_ok" value="1" <?= !empty($job['impartiality_ok'])?'checked':'' ?>>
        Confirmed: the <?= e(Tl('engineer')) ?> has no interest in the outcome and no relationship with this
        <?= e(Tl('client')) ?> or <?= e(Tl('vendor')) ?> that could be seen to affect their judgement</label>
      <input class="form-control" name="impartiality_note" style="margin-top:5px"
             value="<?= e($job['impartiality_note'] ?? '') ?>"
             placeholder="anything worth noting — if there IS something, raise it on the Impartiality register instead">
      <?php if (!empty($job['impartiality_by'])): ?>
        <small class="muted">Confirmed by <?= e($job['impartiality_by']) ?><?= !empty($job['impartiality_at']) ? ' on ' . e(fdate(substr($job['impartiality_at'],0,10))) : '' ?>.</small>
      <?php endif; ?></div>

    <?php // Site access. Told, not enforced: a plant gate pass is the client's
          // requirement, not ISO's, and refusing to depute somebody over a visa
          // scan would create a compliance problem rather than solve one.
          $idWhy = (!empty($job['inspector_id']) && function_exists('iddoc_note_for_person'))
                 ? iddoc_note_for_person((int)$job['inspector_id']) : '';
          if ($idWhy !== '' && can('mod.identity.view')): ?>
    <div class="ff ff-wide"><label>Site access</label>
      <p class="pill p-warn" style="display:inline-block;margin:0"><?= e($idWhy) ?>
        If this site issues gate passes against a document, arrange it before the <?= e(Tl('job')) ?>
        — <a href="/identity?i=<?= (int)$job['inspector_id'] ?>">Identity documents</a>.</p></div>
    <?php endif; ?>

    <div class="ff ff-wide"><label>Expenses the <?= e(Tl('client')) ?> pays for <span class="muted">(from the <?= e(Tl('call')) ?> — correct it here if needed)</span></label>
      <div class="checkgrid">
        <?php foreach (chargeable_head_options() as $k=>$v): ?>
          <label class="chk"><input type="checkbox" name="chargeable_heads[]" value="<?= e($k) ?>" <?= in_array($k, $curChg, true)?'checked':'' ?>> <?= e($v) ?></label>
        <?php endforeach; ?>
      </div>
      <small class="muted">Each one ticked is a bill the <?= e(Tl('engineer')) ?> has to upload against this <?= e(Tl('job')) ?>. Until every one of them has a bill on file, the <?= e(Tl('job')) ?> will not close.</small></div>

    <?php render_custom_fields('job', $cfvals ?? []); ?>
  </div>
</section>
</div><!-- /.form-tabs -->
  <div class="fs-actions" style="margin-top:16px;">
    <button class="btn" type="submit"><?= $job ? 'Save job' : 'Allocate & send email' ?></button>
    <a class="btn secondary" href="/call?id=<?= (int)$call['id'] ?>">Cancel</a>
  </div>
</form>
<?php // Field-finding #11 — a missing required choice must send the person to the field's own tab, not
      // the first one. The who-carries-it-out rule is an either/or (an inspector OR a sub-contractor), so a
      // plain `required` can't express it; this small guard blocks the submit, opens the Engineer tab and
      // focuses the picker. It also handles a server round-trip (error_field) the same way. ?>
<script>
(function(){
  var form = document.getElementById('jobform');
  if (!form) return;
  function jumpTo(el){
    if (!el) return;
    var pane = el.closest ? el.closest('[data-tab]') : null;
    if (pane){
      var wrap = pane.closest('[data-tabs]');
      var bar  = wrap ? wrap.previousElementSibling : null;
      if (bar && bar.classList && bar.classList.contains('tabbar')){
        var want = (pane.getAttribute('data-tab')||'').replace(/\s+/g,' ').trim();
        Array.prototype.forEach.call(bar.querySelectorAll('.tabbtn'), function(b){
          var t = (b.textContent||'').replace(/\s+/g,' ').trim();
          if (t === want || t.indexOf(want) === 0){ if (!b.classList.contains('on')) b.click(); }
        });
      }
    }
    try { el.scrollIntoView({ behavior:'smooth', block:'center' }); el.focus(); } catch(e){}
    if (el.classList) el.classList.add('field-error');
  }
  // Either/or: an inspector OR a sub-contractor must be chosen before allocating.
  form.addEventListener('submit', function(e){
    var insp = form.querySelector('[name="inspector_id"]');
    var sub  = form.querySelector('[name="subcon_id"]');
    var hasWho = (insp && insp.value) || (sub && sub.value);
    if (!hasWho){
      e.preventDefault();
      var msg = document.getElementById('who-msg'); if (msg) msg.hidden = false;
      jumpTo(insp || sub);
    }
  });
  // Server round-trip fallback: land on the field the server flagged (opens its tab too).
  var ef = <?= json_encode($error_field ?? '') ?>;
  if (ef){
    var run = function(){ jumpTo(form.querySelector('[name="' + ef + '"]')); };
    if (document.readyState !== 'loading') setTimeout(run, 150);
    else document.addEventListener('DOMContentLoaded', function(){ setTimeout(run, 150); });
  }
})();
</script>
<script>
window.ACTIVITY = <?= json_encode($act) ?>;
window.TERM_SBU = <?= json_encode(Tl('sbu')) ?>;
(function(){
  // §b.vi — up to 20 visit dates.
  var box=document.getElementById('jdates'), add=document.getElementById('adddate');
  if (box && add) add.addEventListener('click', function(){
    if (box.querySelectorAll('input[type=date]').length >= 20) { add.disabled = true; return; }
    var d=document.createElement('div'); d.className='ff'; d.style.margin='0';
    d.innerHTML='<input class="form-control" type="date" name="inspection_dates[]">';
    box.appendChild(d);
  });
  // §b.vii — our own employee, or a freelancer / sub-contractor.
  var kind=document.getElementById('kind_sel'), non=document.getElementById('nonkind_sel'),
      nonFF=document.getElementById('nonasset_ff'), subFF=document.getElementById('subcon_ff'),
      pick=document.getElementById('insp_pick'), hint=document.getElementById('insp_hint');
  function wanted(){ return kind.value === 'ASSET' ? 'ASSET' : non.value; }
  function syncKind(){
    nonFF.style.display = kind.value === 'ASSET' ? 'none' : '';
    subFF.style.display = (kind.value !== 'ASSET' && non.value === 'SUBCON') ? '' : 'none';
    var want = wanted(), shown = 0;
    Array.prototype.forEach.call(pick.options, function(o){
      if (!o.value) return;
      var ok = (o.dataset.kind || 'ASSET') === want;
      //  A "never sent to site" person stays greyed whatever the kind (owner, 8 Dec 2026).
      o.hidden = !ok; o.disabled = !ok || o.getAttribute('data-nosite') === '1';
      if (ok && o.getAttribute('data-nosite') !== '1') shown++;
    });
    if (pick.selectedIndex > 0 && pick.options[pick.selectedIndex].disabled) pick.value = '';
    hint.textContent = shown + ' ' + (want === 'ASSET' ? 'own employee' : (want === 'SUBCON' ? 'sub-contract' : 'freelance')) + ' engineer(s) on file.';
  }
  if (kind && non && pick) { kind.addEventListener('change', syncKind); non.addEventListener('change', syncKind); syncKind(); }

  // #2 — clicking a suggested engineer chip picks that person in the dropdown.
  // If the chip's engineer is a freelancer / sub-contractor, flip the staff-kind
  // selector to match so the option is not hidden by the kind filter.
  Array.prototype.forEach.call(document.querySelectorAll('.sugg-chip'), function(chip){
    chip.addEventListener('click', function(){
      if (!pick) return;
      var id = chip.dataset.insp, opt = null;
      Array.prototype.forEach.call(pick.options, function(o){ if (o.value === id) opt = o; });
      // The discipline filter may have taken this person off the list — bring everyone back first.
      if (!opt) { if (window.inspShowPerson) window.inspShowPerson(id);
        Array.prototype.forEach.call(pick.options, function(o){ if (o.value === id) opt = o; }); }
      if (!opt) return;
      var k = opt.dataset.kind || 'ASSET';
      if (kind && non && k !== wanted()) {
        if (k === 'ASSET') { kind.value = 'ASSET'; }
        else { kind.value = 'NONASSET'; non.value = k; }
        syncKind();
      }
      pick.value = id;
      pick.dispatchEvent(new Event('change', {bubbles:true}));
      Array.prototype.forEach.call(document.querySelectorAll('.sugg-chip'), function(c){ c.style.outline=''; });
      chip.style.outline = '2px solid var(--accent)';
      pick.scrollIntoView({behavior:'smooth', block:'center'});
    });
  });

  // #1 — required discipline. Changing it re-marks and re-orders the suggested
  //   chips instantly (matching trade first, tagged ✓ discipline). The full
  //   picker below already carries each person's discipline in its label, so it
  //   is ranked server-side and can be narrowed by typing the discipline into
  //   its search box — no fragile reordering of the enhanced widget needed.
  window.rankByTrade = function(){
    var sel = document.getElementById('req_trade_sel'); if(!sel) return;
    var want = sel.value || '';
    var row = document.querySelector('#best_insp_panel .sugg-row'); if(!row) return;
    var chips = Array.prototype.slice.call(row.querySelectorAll('.sugg-chip'));
    chips.forEach(function(c,i){
      var m = want !== '' && c.getAttribute('data-trade') === want;
      c._m = m ? 1 : 0; c._i = i;
      var mk = c.querySelector('.trade-mark');
      if (m && !mk){ mk=document.createElement('span'); mk.className='pill p-ok trade-mark';
        mk.style.marginLeft='6px'; mk.textContent='✓ discipline';
        c.insertBefore(mk, c.querySelector('.pill') || null); }
      else if (!m && mk){ mk.remove(); }
    });
    chips.sort(function(a,b){ return (b._m - a._m) || (a._i - b._i); });
    chips.forEach(function(c){ row.appendChild(c); });
  };
  if (document.getElementById('req_trade_sel') && document.getElementById('req_trade_sel').value) window.rankByTrade();
  // OA-01.4 — the picker lists only the engineers holding the required discipline,
  // until "Show everyone" is ticked. The person already picked is always kept.
  (function(){
    var sel = document.getElementById('req_trade_sel') || { value: '', addEventListener: function(){}, options: [], selectedIndex: -1 },
        pick = document.getElementById('insp_pick'),
        box = document.getElementById('insp_show_all'), wrap = document.getElementById('insp_all_wrap'), txt = document.getElementById('insp_all_txt');
    if (!pick || !box || !wrap) return;
    var ALL = Array.prototype.map.call(pick.options, function(o){ return o.cloneNode(true); });
    // Owner, 29 Nov 2026: when NOBODY has the discipline on their record yet, the filter
    // must not hide everyone — the whole list shows, and the note says where it is set.
    var noneNote = document.createElement('small'); noneNote.className = 'muted'; noneNote.hidden = true;
    wrap.parentNode.insertBefore(noneNote, wrap.nextSibling);
    //  Owner, 8 Dec 2026: which "Which team" groups are switched on (several at once).
    var chips = Array.prototype.slice.call(document.querySelectorAll('#insp_teams .team-chip'));
    var teamOf = function(o){ return (o.getAttribute('data-team') || 'FIELD').toUpperCase(); };
    var teamsOn = function(){ var on = {}; chips.forEach(function(c){ if (c.getAttribute('aria-pressed') === 'true') on[c.dataset.team] = 1; }); if (!chips.length) on.FIELD = 1; return on; };
    function apply(){
      var want = sel.value || '', cur = pick.value, on = teamsOn();
      //  Another office's people count only once "Show … of other offices" is ticked (owner, 2 Dec 2026).
      var xoOn = !!(document.getElementById('insp_show_xoff') && document.getElementById('insp_show_xoff').checked);
      var inPlay = function(o){ return o.getAttribute('data-xoff') !== '1' || xoOn; };
      var holders = ALL.filter(function(o){ return o.value && inPlay(o) && want && o.getAttribute('data-trade') === want; }).length;
      var showAll = box.checked || (want && holders === 0);
      var tradeOk = function(o){ return !want || showAll || o.getAttribute('data-trade') === want; };
      noneNote.hidden = !(want && holders === 0);
      if (!noneNote.hidden) noneNote.innerHTML = 'Nobody has <b>' + (sel.options[sel.selectedIndex] ? sel.options[sel.selectedIndex].textContent.trim() : 'this discipline')
        + '</b> on their record yet, so everyone is listed. Set each person\'s discipline on Admin → Masters → Inspectors → Edit → "Trade / discipline".';
      pick.innerHTML = '';
      ALL.forEach(function(o){
        if (o.value && o.value !== cur && !inPlay(o)) return;
        var keep = !o.value || o.value === cur || (on[teamOf(o)] && tradeOk(o));
        if (!keep) return;
        var c = o.cloneNode(true); c.selected = (c.value === cur); pick.appendChild(c);
      });
      //  Each button shows how many people it would add, with the same discipline and office filters.
      chips.forEach(function(ch){
        var n = ALL.filter(function(o){ return o.value && inPlay(o) && teamOf(o) === ch.dataset.team && tradeOk(o); }).length;
        var sp = ch.querySelector('.n'); if (sp) sp.textContent = '(' + n + ')';
      });
      //  "Show other disciplines too" — only while a discipline narrows the list.
      var others = ALL.filter(function(o){ return o.value && o.value !== cur && inPlay(o) && on[teamOf(o)] && want && holders > 0 && o.getAttribute('data-trade') !== want; }).length;
      wrap.style.display = (want && holders > 0 && (others > 0 || box.checked)) ? '' : 'none';
      if (txt) txt.textContent = 'Show other disciplines too (' + others + ' more)';
      var w = pick.closest('.ss-wrap'); if (w) { var inp = w.querySelector('input'); if (inp) inp.value = pick.options[pick.selectedIndex] ? pick.options[pick.selectedIndex].textContent.trim() : ''; }
      Array.prototype.forEach.call(document.querySelectorAll('#best_insp_panel .sugg-chip'), function(c){
        c.style.display = (!want || showAll || c.getAttribute('data-trade') === want) && (on[(c.getAttribute('data-team') || 'FIELD').toUpperCase()] || c.dataset.insp === cur) ? '' : 'none'; });
    }
    chips.forEach(function(ch){ ch.addEventListener('click', function(){
      ch.setAttribute('aria-pressed', ch.getAttribute('aria-pressed') === 'true' ? 'false' : 'true'); apply(); }); });
    //  A suggested person outside the groups switched on: switch their group (and disciplines) on.
    window.inspShowPerson = function(id){
      var o = ALL.filter(function(x){ return x.value === String(id); })[0]; if (!o || o.disabled) return;
      chips.forEach(function(ch){ if (ch.dataset.team === teamOf(o)) ch.setAttribute('aria-pressed', 'true'); });
      if (sel.value && o.getAttribute('data-trade') !== sel.value) box.checked = true;
      apply();
    };
    sel.addEventListener('change', apply); box.addEventListener('change', apply);
    var xoBox = document.getElementById('insp_show_xoff'); if (xoBox) xoBox.addEventListener('change', apply);
    apply();
  })();
  // AL-10 (a), owner 2 Dec 2026: the chips say who is free on the dates typed ABOVE them —
  // redrawn every time the date or the hours change (same rule as the save).
  document.addEventListener('sched:preview', function(ev){
    var d = ev.detail || {}, who = d.who || {};
    var note = document.querySelector('#best_insp_panel > small.muted');
    if (note && d.days && d.days.length) note.textContent = 'Checked against these dates: ' + d.days.map(function(x){ return x.pretty; }).join(', ') + '.';
    Array.prototype.forEach.call(document.querySelectorAll('.sugg-chip[data-insp]'), function(c){
      var w = who[c.getAttribute('data-insp')]; if (!w) return;
      Array.prototype.forEach.call(c.querySelectorAll('.avail-pill'), function(p){ p.remove(); });
      var p = document.createElement('span'); p.className = 'pill avail-pill ' + (w.free ? 'p-ok' : 'p-warn'); p.style.marginLeft = '6px';
      p.textContent = w.free ? 'free' : 'busy ' + w.busy.join(', '); if (!w.free) p.title = w.why;
      var name = c.querySelector('span'); c.insertBefore(p, name && name.nextSibling ? name.nextSibling.nextSibling : null);
      c.style.opacity = w.free ? '' : '.7';
    });
  });

  // §iv — change the executing office and the credit direction follows it. A
  // cross-office job means the contracting office gives; a same-office job has
  // no inter-office credit at all.
  var jexec = document.getElementById('jexec_sel'), dir = document.getElementById('dir_sel'),
      dirNote = document.getElementById('dir_note');
  if (jexec && dir) {
    var contracting = jexec.dataset.contracting || '';
    if (contracting === '0') contracting = '';
    function has(v){ return Array.prototype.some.call(dir.options, function(o){ return o.value === v; }); }
    function syncDir(){
      var crossNow = jexec.value !== '' && contracting !== '' && jexec.value !== contracting;
      if (crossNow) { if (has('GIVEN')) dir.value = 'GIVEN'; }
      else if (dir.value === 'GIVEN' && has('')) dir.value = '';
      //  Owner, 29 Nov 2026 (bug fix) — the credit boxes open and close with the
      //  offices. They used to stay locked as "not applicable" when the office
      //  was changed here, while Save then demanded the total credit.
      ['j_credit_rate', 'j_credit'].forEach(function (id) {
        var bx = document.getElementById(id); if (!bx) return;
        if (crossNow && bx.dataset.locked === '1') return;   // CR-03 — an agreed credit stays locked
        if (crossNow) { bx.readOnly = false; bx.placeholder = ''; bx.style.background = ''; if (id === 'j_credit') bx.required = true; }
        else { bx.readOnly = true; bx.value = ''; bx.placeholder = '— not applicable —'; bx.style.background = 'var(--soft)'; bx.required = false; }
      });
      if (dirNote) dirNote.textContent = crossNow
        ? 'The contracting office holds this order and another office does the work, so the contracting office gives the credit. Selected for you.'
        : 'One office both holds the order and does the work — there is no inter-office credit.';
    }
    jexec.addEventListener('change', syncDir);
    // On a fresh allocation set it from the offices. On a saved job leave what
    // was recorded alone — but still follow along if the office is changed here.
    if (dir.dataset.new === '1' || dir.value === '') syncDir();
  }
})();
</script>

<?php // Form Designer — apply this company's label / order / hide / required overrides,
      // and move any field they added into the section they chose.
      if (function_exists("fd_overlay_html")) echo fd_overlay_html("job"); ?>

<?php // ---- Owner, 29 Nov 2026 -------------------------------------------------
      // (1) BUG FIX — after a refused Save every box shows what was typed. Only
      //     the engineer, the actual date and the override reasons used to keep
      //     their value; the rest went back to the inspection call's and had to
      //     be typed again.
      // (2) Values agreed on the inspection call are shown as text with "Change
      //     for this deputation", which opens the very same box (it is still
      //     submitted exactly as before, so nothing is lost and no rule moves).
      $restore = [];
      if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && !empty($error)) {
          foreach ($_POST as $k => $v) {
              if (!is_string($k) || $k === '' || $k[0] === '_' || in_array($k, ['row_version', 'csrf', 'csrf_token'], true)) continue;
              if (is_array($v)) $restore[$k] = array_values(array_map('strval', array_filter($v, 'is_scalar')));
              elseif (is_scalar($v)) $restore[$k] = (string)$v;
          }
      } ?>
<script>
(function(){
  var f = document.getElementById('jobform'); if (!f) return;
  var R = <?= json_encode($restore ?: new stdClass) ?>;
  Object.keys(R).forEach(function (k) {
    var v = R[k], name = Array.isArray(v) ? k + '[]' : k;
    var els = f.querySelectorAll('[name="' + name + '"]'); if (!els.length) return;
    Array.prototype.forEach.call(els, function (el, i) {
      if (el.type === 'checkbox' || el.type === 'radio') el.checked = Array.isArray(v) ? v.indexOf(el.value) >= 0 : el.value === v;
      else if (Array.isArray(v)) { if (i < v.length) el.value = v[i]; }
      else el.value = v;
      if (el.tagName === 'SELECT') el.dispatchEvent(new Event('change', { bubbles: true }));
    });
  });

  var names = ['service_code','inspection_type','sbu','activity_id','boss_id','quotation_id','engagement_type','days_count','months_count',
    'manmonth_basis','manmonth_min_days','pattern_kind','pattern_n','schedule_end_date','credit_type',
    'reporting_frequency','report_custom_days','folder_link','deliverables[]','chargeable_heads[]'];
  function changed(ff) {
    return Array.prototype.some.call(ff.querySelectorAll('input,select,textarea'), function (el) {
      if (el.type === 'checkbox' || el.type === 'radio') return el.checked !== el.defaultChecked;
      if (el.tagName === 'SELECT') return Array.prototype.some.call(el.options, function (o) { return o.selected !== o.defaultSelected; });
      return el.value !== el.defaultValue;
    });
  }
  names.forEach(function (n) {
    var el = f.querySelector('[name="' + n + '"]'); if (!el) return;
    var ff = el.closest('.ff'); if (!ff || ff.dataset.ro) return;
    if (ff.style.display === 'none' || ff.closest('[style*="display:none"]')) return;
    if (ff.querySelector('.field-bad') || changed(ff)) return;      // typed or refused: leave the box open
    ff.dataset.ro = '1';
    var lab = ff.querySelector('label');
    var k = lab ? ((lab.childNodes[0] && lab.childNodes[0].textContent) || lab.textContent).trim() : n;
    var v = '';
    if (el.type === 'checkbox') v = Array.prototype.map.call(ff.querySelectorAll('input[type=checkbox]:checked'), function (c) { return c.parentNode.textContent.trim(); }).join(' · ');
    else if (el.tagName === 'SELECT') v = (el.selectedIndex >= 0 && el.value !== '') ? el.options[el.selectedIndex].text : '';
    else v = el.value;
    var d = document.createElement('div'); d.className = 'ff ro-line';
    d.innerHTML = '<span class="ro-k"></span><span class="ro-v"></span><button type="button" class="ro-change">Change for this <?= e(Tl('job')) ?></button>';
    d.querySelector('.ro-k').textContent = k;
    d.querySelector('.ro-v').textContent = v || '—';
    d.querySelector('.ro-change').addEventListener('click', function () { d.remove(); ff.style.display = ''; var c = ff.querySelector('input.form-control,select'); if (c) try { c.focus(); } catch (e) {} if (window.alignFormRows) window.alignFormRows(); });
    ff.parentNode.insertBefore(d, ff); ff.style.display = 'none';
  });
  //  Owner, 1 Dec 2026 (phone screens): carried values that say only "—" fold under one line
  //  "More engagement settings (n)"; each keeps its own Change button. Nothing is removed.
  var groups = new Map();
  f.querySelectorAll('.ro-line').forEach(function (d) {
    if (d.querySelector('.ro-v').textContent !== '—') return;
    var host = d.parentNode; if (!groups.has(host)) groups.set(host, []); groups.get(host).push(d);
  });
  groups.forEach(function (list, host) {
    if (list.length < 2) return;
    var det = document.createElement('details'); det.className = 'ff ff-wide ro-more';
    det.innerHTML = '<summary>More engagement settings (' + list.length + ')</summary><div class="ro-more-in"></div>';
    host.insertBefore(det, list[0]);
    var inner = det.querySelector('.ro-more-in');
    list.forEach(function (d) { var ff = d.nextElementSibling; inner.appendChild(d); if (ff && ff.style.display === 'none') inner.appendChild(ff); });
  });
  //  "Billed as" Full / Half man-day as two big buttons (the list stays underneath, in step).
  var du = document.getElementById('day_unit');
  if (du && du.tagName === 'SELECT') {
    var seg = document.createElement('div'); seg.className = 'seg-pick'; seg.setAttribute('role', 'group');
    Array.prototype.forEach.call(du.options, function (o) {
      var b = document.createElement('button'); b.type = 'button'; b.textContent = o.text; b.dataset.v = o.value;
      b.addEventListener('click', function () { du.value = o.value; du.dispatchEvent(new Event('change', { bubbles: true })); sync(); });
      seg.appendChild(b);
    });
    function sync() { seg.querySelectorAll('button').forEach(function (b) { b.setAttribute('aria-pressed', b.dataset.v === du.value ? 'true' : 'false'); }); }
    du.parentNode.insertBefore(seg, du); du.classList.add('seg-src'); du.addEventListener('change', sync); sync();
  }
})();
</script>
