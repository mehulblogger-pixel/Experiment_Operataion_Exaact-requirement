<?php
  $seeSal = can_see_salary();
  $outCost   = $outgoing ? ((float)$outgoing['salary_ctc']/12 + (float)$outgoing['agency_cost']) : 0;
  $hiredCost = $hired    ? ((float)$hired['salary_ctc']/12 + (float)$hired['agency_cost']) : 0;
  $stCls = ['OPEN'=>'p-warn','PROPOSED'=>'p-info','OFFERED'=>'p-info','HIRED'=>'p-ok','CLOSED'=>'p-ok','CANCELLED'=>'p-mut'][$req['status']] ?? 'p-mut';
?>
<div class="master-head">
  <div><h1><?= e(T_DETAIL('requisition', $req['req_code'])) ?> <span class="pill <?= $stCls ?>" style="vertical-align:middle;font-size:12px"><?= e(lk_options_or('requisition_status', REQ_STATUS)[$req['status']] ?? $req['status']) ?></span></h1>
    <p class="sub" style="margin:2px 0 0"><?= e(DESIGNATIONS[$req['designation']] ?? ($req['designation'] ?: 'Position')) ?><?php if ((int)($req['quantity'] ?? 1) > 1): ?> <span class="pill p-info" style="font-size:11px">× <?= (int)$req['quantity'] ?></span><?php endif; ?> · <?= e(lk_options_or('requisition_type', REQ_TYPES)[$req['req_type']] ?? '') ?> · <?= e($req['office_name'] ?: '—') ?><?php if (!empty($req['client_name']) || !empty($req['client_legal'])): ?> · <?= e($req['client_name'] ?: $req['client_legal']) ?><?php endif; ?></p></div>
  <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
  <?php // Owner, 11 Nov 2026 — "Post this to the Marketplace", only where the company
        // has the Marketplace and this person may post on it.
    if (function_exists('connect_market_can') && connect_market_can() && function_exists('cx_requisition_postable')):
      $mktLive = cx_requirement_for_requisition((int)$req['id']);
      if ($mktLive): ?>
    <a class="btn secondary" href="/connect-requirement?id=<?= (int)$mktLive['id'] ?>" title="This <?= e(Tl('requisition')) ?> on the Marketplace">🧑‍🏭 On the Marketplace: <?= e($mktLive['ref_code']) ?> · <?= e(ucfirst(strtolower((string)$mktLive['status']))) ?></a>
    <?php elseif (cx_requisition_postable($req)): ?>
    <form method="post" action="/connect-requirements" style="margin:0" onsubmit="return confirm('Make a Marketplace posting from this <?= e(addslashes(Tl('requisition'))) ?>? You will check it before it goes live. The client\'s name and your billing rate are not shown.');">
      <input type="hidden" name="action" value="from_requisition"><input type="hidden" name="requisition_id" value="<?= (int)$req['id'] ?>">
      <button class="btn secondary" type="submit">🧑‍🏭 Post this to the Marketplace</button>
    </form>
    <?php endif; endif; ?>
  <?php if (is_coordinator_level()): ?><a class="btn secondary" href="/requisition-edit?id=<?= (int)$req['id'] ?>">Edit</a><?php endif; ?>
  </div>
</div>

<?php //  B3 — what happens next on THIS requirement. Every number comes from
      //  reqf_counts(), the fulfilment engine that already owns them; nothing
      //  is recounted here and no status is changed. ?>
<?php if (function_exists('na_html')) echo na_html('requisition', $req); ?>
<?php //  GATE 2 — the same change-control panel the hiring request shows, from the
      //  same helper, so a pending change cannot look effective on one screen and
      //  pending on the other.
      if (function_exists('rver_panel')) rver_panel('REQUISITION', (int) $req['id']); ?>

<?php // M4 correction §3 — WHERE THIS CAME FROM. Two routes reach this screen
      //  and they are not a duplicate of each other:
      //    GOVERNED  a hiring request was raised, approved, and converted here
      //    DIRECT    approved demand was recorded straight away (the original
      //              route, still supported — see docs/phase2/M4-REQUISITION-PATHS.md)
      //  Saying which one this was is the difference between an architecture and
      //  an accident. Requisitions raised before M4 have no request behind them
      //  and are shown as exactly that — nothing is invented for them.
if (!empty($req['hiring_request_id']) && function_exists('hreq_get')):
  $hr = hreq_get((int) $req['hiring_request_id']); ?>
  <div class="panel" style="border-left:3px solid var(--ok);padding:10px 14px">
    Raised from hiring request
    <a href="/hiring-request?id=<?= (int) $req['hiring_request_id'] ?>"><strong><?= e($hr['req_no'] ?? ('#' . (int) $req['hiring_request_id'])) ?></strong></a><?php
      if ($hr && !empty($hr['decided_by'])): ?>, approved by <?= e($hr['decided_by']) ?><?php
        if (!empty($hr['decided_at'])): ?> on <?= e(substr((string) $hr['decided_at'], 0, 10)) ?><?php endif;
      endif; ?>.
    <span class="muted">Recruitment could not start before that approval.</span>
  </div>
<?php elseif (function_exists('hreq_can_view') && hreq_can_view()): ?>
  <?php //  B4 — a requirement with no hiring request behind it used to say
        //  NOTHING about its origin, so a reader could not tell whether the
        //  approval step had been skipped or had never applied. This states
        //  what happened.
        //
        //  ADR-001 is now DECIDED, so the line no longer says "both ways are
        //  supported" — that was true only while the question was open. What it
        //  says depends on the workspace's own policy, because the same record
        //  means two different things under the two settings: where recruitment
        //  must start from an approval, this one pre-dates that rule; where it
        //  need not, this is simply the other legitimate route.
        $rdEnforced = function_exists('hreq_direct_path_allowed') && !hreq_direct_path_allowed(); ?>
  <div class="panel" style="border-left:3px solid var(--line);padding:10px 14px">
    <span class="muted">Recorded directly — there is no
      <?= e(function_exists('Tl') ? Tl('hiring_request') : 'hiring request') ?> behind this one.
      <?php if ($rdEnforced): ?>
        This workspace now starts recruitment from an approved
        <?= e(mb_strtolower(function_exists('hreq_label') ? hreq_label('request') : 'hiring request')) ?>,
        so this <?= e(Tl('requisition')) ?> pre-dates that rule. It stays fully workable — nothing is
        back-dated onto it and no approval is invented for it.
      <?php else: ?>
        Both ways of starting are supported in this workspace.
      <?php endif; ?></span>
  </div>
<?php endif; ?>

<?php // M3 — where this requirement stands, in one line. Ten vacancies are ten
      // vacancies: how many are filled, how many people are still in play, how
      // many were given up on, and how many are genuinely still open.
if (function_exists('reqf_counts')):
  $fc = reqf_counts($req);
  if ($fc['requested'] > 1 || $fc['cancelled'] > 0 || $fc['filled'] > 0): ?>
  <div class="panel" style="display:flex;flex-wrap:wrap;gap:22px;align-items:center">
    <?php foreach ([
        ['Requested',   $fc['requested'],   ''],
        ['Filled',      $fc['filled'],      $fc['filled'] ? 'p-ok' : ''],
        ['In progress', $fc['in_progress'], $fc['in_progress'] ? 'p-info' : ''],
        ['Cancelled',   $fc['cancelled'],   $fc['cancelled'] ? 'p-mut' : ''],
        ['Remaining',   $fc['remaining'],   $fc['remaining'] ? 'p-info' : 'p-ok'],
    ] as $box): if ($box[0] === 'In progress' && !$box[1]) continue; if ($box[0] === 'Cancelled' && !$box[1]) continue; ?>
      <div style="min-width:86px">
        <div style="font-size:23px;font-weight:700;line-height:1.1"><?= (int) $box[1] ?></div>
        <div class="muted" style="font-size:11.5px"><?= e($box[0]) ?></div>
      </div>
    <?php endforeach; ?>
    <div style="flex:1;min-width:220px" class="muted"><?= e(reqf_summary_text($req)) ?></div>
    <?php if ($fc['remaining'] > 0 && is_coordinator_level()): ?>
      <form method="post" action="/requisition-cancel-vacancies?id=<?= (int) $req['id'] ?>" style="display:flex;gap:6px;align-items:center">
        <?= function_exists('csrf_field') ? csrf_field() : '' ?>
        <input class="form-control" type="number" name="qty" min="1" max="<?= (int) $fc['remaining'] ?>" value="<?= (int) $fc['remaining'] ?>" style="width:74px">
        <input class="form-control" name="reason" placeholder="Why?" style="width:150px">
        <button class="btn small secondary" type="submit">No longer needed</button>
      </form>
    <?php endif; ?>
  </div>
<?php endif; endif; ?>

<?php // PHASE 4 — one approved demand, fulfilled from several sources. Sits right
      // under the vacancy counts, because it answers the next question a
      // coordinator asks: "so where are the remaining people coming from?"
include __DIR__ . '/_allocation_panel.php'; ?>

<?php // Phase 3 — manpower-plan validation against the position master (§14).
if (function_exists('position_requisition_panel')) position_requisition_panel($req); ?>

<?php // §18 — Requirement Health: is this vacancy on track to fill in time?
$h = $health ?? null; if ($h): [$hband, $htone] = $h['band']; ?>
<div class="panel" style="display:flex;gap:18px;align-items:center;flex-wrap:wrap">
  <div style="text-align:center;min-width:96px">
    <div style="font-size:34px;font-weight:800;line-height:1;color:var(--<?= $h['score']>=75?'ok':($h['score']>=45?'warn':'bad') ?>,var(--ink))"><?= (int)$h['score'] ?></div>
    <div class="pill <?= e($htone) ?>" style="margin-top:5px"><?= e($hband) ?></div>
    <div class="muted" style="font-size:11px;margin-top:4px"><?= e(TH('requisition')) ?> health</div>
  </div>
  <div style="flex:1;min-width:220px">
    <div style="display:flex;gap:16px;flex-wrap:wrap;font-size:13px;margin-bottom:6px">
      <span><b><?= (int)$h['filled'] ?></b> / <?= (int)$h['quantity'] ?> filled</span>
      <span><b><?= (int)$h['pipeline'] ?></b> in pipeline</span>
      <?php if ($h['days_to_start'] !== null): ?><span>mobilises in <b><?= (int)$h['days_to_start'] ?></b> day(s)</span><?php endif; ?>
    </div>
    <?php if (!empty($h['reasons'])): ?><div class="muted" style="font-size:12.5px"><?= e(implode(' · ', $h['reasons'])) ?></div><?php endif; ?>
    <?php if (!empty($h['actions'])): ?><div style="margin-top:6px;font-size:12.5px"><b>Do next:</b> <?= e(implode(' · ', $h['actions'])) ?></div><?php endif; ?>
  </div>
</div>
<?php endif; ?>

<div class="panel"><div class="kv-grid">
  <div><span class="k">Type</span><?= e(lk_options_or('requisition_type', REQ_TYPES)[$req['req_type']] ?? '') ?></div>
  <div><span class="k">Project / site</span><?= e($req['project_site'] ?: '—') ?></div>
  <?php $reqLocs = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string)($req['locations'] ?? ''))))); ?>
  <?php if ($reqLocs): ?><div><span class="k">Locations required</span><span><?php foreach ($reqLocs as $L): ?><span class="pill p-mut" style="margin:0 4px 3px 0;display:inline-block"><?= e($L) ?></span><?php endforeach; ?></span></div><?php endif; ?>
  <div><span class="k"><?= e(T("sbu")) ?></span><?= e(OPS_SBUS[$req['sbu']] ?? ($req['sbu'] ?: '—')) ?></div>
  <div><span class="k">Approval</span><?= e($req['approval_ref'] ?: '—') ?><?= $req['approval_date'] ? ' · '.e($req['approval_date']) : '' ?><?= $req['approved_by'] ? ' · by '.e($req['approved_by']) : '' ?></div>
  <?php
    //  R-23 — THE APPROVED MINIMUM, WHICH THIS SCREEN NEVER SHOWED.
    //
    //  These three lines are binding, not descriptive: this recruitment may ask
    //  for more than them, and cannot ask for less without going back for
    //  approval. A recruiter who cannot see them is being asked to screen people
    //  against a bar nobody has told them about.
    //
    //  Only stated lines are shown here. A requisition raised directly, with no
    //  hiring request behind it, has no floor at all, and an empty "Minimum
    //  qualification —" would read as a requirement rather than its absence.
    $__spec = function_exists('rver_spec_summary') ? rver_spec_summary($req) : [];
    foreach ($__spec as $__l): if (!$__l['stated']) continue; ?>
    <div<?= $__l['field'] === 'essential_skills' ? ' class="kv-wide"' : '' ?>><span class="k"><?= e($__l['label']) ?></span><?= e($__l['value']) ?></div>
  <?php endforeach; ?>
  <?php if ($seeSal): ?><div><span class="k">Budgeted monthly cost</span><?= fmoney($req['budgeted_cost']) ?></div><?php endif; ?>
  <?php if ($req['notes']): ?><div class="kv-wide"><span class="k">Notes</span><?= e($req['notes']) ?></div><?php endif; ?>
  <?php if (function_exists('custom_display')) foreach (custom_display('requisition', $req['id']) as $cf): ?>
    <div><span class="k"><?= e($cf['label']) ?></span><?= e($cf['value'] ?: '—') ?></div>
  <?php endforeach; ?>
</div></div>

<?php // 1c — deployment groups: who reports to whom, and where. ?>
<?php if (!empty($groups)): ?>
<?php $grpFilled = []; foreach (($cands ?? []) as $cd) { $gg = (int)($cd['group_id'] ?? 0); if ($gg) $grpFilled[$gg] = ($grpFilled[$gg] ?? 0) + 1; } ?>
<div class="panel"><h3 class="tab-sub" style="margin-top:0">Deployment groups <span class="muted">— <?= array_sum(array_map(fn($g)=>(int)$g['headcount'], $groups)) ?> people across <?= count($groups) ?> group(s)</span></h3>
  <table class="dt">
    <thead><tr><th class="num">How many</th><th class="num">Filled</th><th>Reports to</th><th>Site / location</th><th>Notes</th></tr></thead>
    <tbody>
    <?php foreach ($groups as $g): $fil = (int)($grpFilled[(int)$g['id']] ?? 0); ?>
      <tr>
        <td class="num"><b><?= (int)$g['headcount'] ?></b></td>
        <td class="num"><span class="pill <?= $fil >= (int)$g['headcount'] && (int)$g['headcount'] > 0 ? 'p-ok' : 'p-warn' ?>"><?= $fil ?> / <?= (int)$g['headcount'] ?></span></td>
        <td><?= e($g['report_display'] ?: '—') ?><?php if (!empty($g['report_phone_display'])): ?> <span class="muted">· <?= e($g['report_phone_display']) ?></span><?php endif; ?></td>
        <td><?= e($g['site'] ?: '—') ?></td>
        <td class="muted"><?= e($g['notes'] ?: '—') ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>

<?php
// ---- Phase 2 enrichment panels: only render what has been filled in --------
$has = fn($k) => isset($req[$k]) && trim((string)$req[$k]) !== '' && (string)$req[$k] !== '0';
$yes = fn($k) => !empty($req[$k]);
$WM = defined('PHP_INT_MAX') && function_exists('recruit_home_can') ? (REQ_WORK_MODELS[$req['work_model'] ?? ''] ?? ($req['work_model'] ?? '')) : ($req['work_model'] ?? '');
$SH = REQ_SHIFTS[$req['shift'] ?? ''] ?? ($req['shift'] ?? '');
$position = $has('discipline') || $has('category') || $has('qualification') || $has('skills') || $has('experience_min') || $has('relevant_experience') || (int)($req['quantity'] ?? 1) > 1;
$deploy = $has('work_model') || $has('deploy_location') || $has('start_date') || $has('end_date') || $has('duration_months') || $has('duty_hours') || $has('shift') || $yes('prov_travel') || $yes('prov_accommodation') || $yes('prov_food') || $has('prov_food_by') || $has('prov_accom_by') || $has('prov_travel_by') || $has('prov_local_by') || $has('other_allowances');
$selc = $yes('sel_client_interview') || $yes('sel_tech_interview') || $yes('sel_hr_interview') || $yes('client_approval_req') || $yes('training_req') || $yes('cmp_medical') || $yes('cmp_pcc') || $yes('cmp_gate_pass') || $yes('cmp_safety') || $yes('cmp_certification') || $has('documents_note');
$commer = $has('billing_rate') || (float)($req['expected_revenue'] ?? 0) != 0 || $has('target_margin') || $has('negotiation_floor');
?>

<?php if ($position || $deploy): ?>
<div class="panel"><h3 class="tab-sub" style="margin-top:0">Position &amp; deployment</h3><div class="kv-grid">
  <?php if ((int)($req['quantity'] ?? 1) > 0): ?><div><span class="k">Headcount</span><?= (int)($req['quantity'] ?? 1) ?></div><?php endif; ?>
  <?php if ($has('discipline')): ?><div><span class="k">Discipline</span><?= e($req['discipline']) ?></div><?php endif; ?>
  <?php if ($has('category')): ?><div><span class="k">Category</span><?= e($req['category']) ?></div><?php endif; ?>
  <?php //  R-28 — the requirement is printed ONCE, at the top of this screen,
        //  from the controlled columns (see rver_spec_summary above). These three
        //  lines printed the old free-text twins beside it, so the same screen
        //  could show "Qualification: B.E. Mechanical" and "Minimum
        //  qualification: Diploma" and leave a recruiter to guess which bound.
        //  The old values are not deleted — they are shown only where they
        //  survive un-migrated and still say something the controlled column
        //  does not, clearly marked as the older record. ?>
  <?php foreach ([['qualification','min_qualification','Qualification (older record)'],
                  ['skills','essential_skills','Skills / certifications (older record)'],
                  ['experience_min','min_experience_years','Min experience (older record)']] as [$oldC,$newC,$lbl]):
          if (!$has($oldC)) continue;
          if (trim((string)($req[$newC] ?? '')) !== '' && (string)$req[$newC] !== '0') continue; ?>
    <div><span class="k"><?= e($lbl) ?></span><?= e($req[$oldC]) ?></div>
  <?php endforeach; ?>
  <?php if ($has('relevant_experience')): ?><div><span class="k">Relevant experience</span><?= e($req['relevant_experience']) ?></div><?php endif; ?>
  <?php if ($has('work_model')): ?><div><span class="k">Work model</span><?= e($WM) ?></div><?php endif; ?>
  <?php if ($has('deploy_location')): ?><div><span class="k">Location</span><?= e($req['deploy_location']) ?></div><?php endif; ?>
  <?php if ($has('start_date') || $has('end_date')): ?><div><span class="k">Period</span><?= e($req['start_date'] ?: '—') ?> → <?= e($req['end_date'] ?: '—') ?><?= (float)($req['duration_months'] ?? 0) > 0 ? ' · '.rtrim(rtrim(nf((float)$req['duration_months'],2),'0'),'.').' mo' : '' ?></div><?php endif; ?>
  <?php if ($has('duty_hours')): ?><div><span class="k">Duty hours</span><?= e($req['duty_hours']) ?></div><?php endif; ?>
  <?php if ($has('shift')): ?><div><span class="k">Shift</span><?= e($SH) ?></div><?php endif; ?>
  <?php // 1f — facilities and who provides each (new selectors, legacy booleans as fallback).
        $provMap = ['Food'=>$req['prov_food_by'] ?? '', 'Accommodation'=>$req['prov_accom_by'] ?? '', 'Travel'=>$req['prov_travel_by'] ?? '', 'Local conveyance'=>$req['prov_local_by'] ?? ''];
        if (!array_filter($provMap)) { if ($yes('prov_food')) $provMap['Food']='US'; if ($yes('prov_accommodation')) $provMap['Accommodation']='US'; if ($yes('prov_travel')) $provMap['Travel']='US'; }
        $provBits = [];
        foreach ($provMap as $lbl=>$by) { if ((string)$by === '') continue; $provBits[] = e($lbl) . ' <span class="muted">(' . ($by === 'CLIENT' ? 'client' : 'us') . ')</span>'; }
        if ($provBits || $has('other_allowances')): ?><div><span class="k">Facilities</span><?= $provBits ? implode(' · ', $provBits) : '—' ?><?= $has('other_allowances') ? ' · ' . e($req['other_allowances']) : '' ?></div><?php endif; ?>
  <?php if (!empty($req['contact_name'])): ?><div><span class="k">Client contact</span><?= e($req['contact_name']) ?><?= !empty($req['contact_phone']) ? ' · '.e($req['contact_phone']) : '' ?></div><?php endif; ?>
  <?php if (!empty($req['contract_ref'])): ?><div><span class="k">Contract number</span><?= e($req['contract_ref']) ?></div><?php endif; ?>
  <?php if (!empty($req['po_ref'])): ?><div><span class="k">PO reference</span><?= e($req['po_ref']) ?></div><?php endif; ?>
  <?php if (!empty($req['quotation_ref'])): ?><div><span class="k">Quotation ref</span><?= e($req['quotation_ref']) ?></div><?php endif; ?>
</div></div>
<?php endif; ?>

<?php if ($selc): ?>
<div class="panel"><h3 class="tab-sub" style="margin-top:0">Selection &amp; compliance</h3>
  <?php
  $chips = array_filter([
    $yes('sel_client_interview') ? 'Client interview' : '', $yes('sel_tech_interview') ? 'Technical interview' : '',
    $yes('sel_hr_interview') ? 'HR interview' : '', $yes('client_approval_req') ? 'Client approval' : '', $yes('training_req') ? 'Training' : '',
    $yes('cmp_medical') ? 'Medical' : '', $yes('cmp_pcc') ? 'Police verification' : '', $yes('cmp_gate_pass') ? 'Gate pass' : '',
    $yes('cmp_safety') ? 'Safety induction' : '', $yes('cmp_certification') ? 'Certification' : '',
  ]);
  foreach ($chips as $c) echo '<span class="pill p-info" style="margin:2px 4px 2px 0">' . e($c) . '</span>';
  if ($has('documents_note')) echo '<p class="sub" style="margin:8px 0 0">' . e($req['documents_note']) . '</p>';
  ?>
</div>
<?php endif; ?>

<?php if ($commer && $seeSal):
  $rev = (float)($req['expected_revenue'] ?? 0); $prof = (float)($req['expected_profit'] ?? 0);
  $cost = $rev - $prof; $marg = $rev > 0 ? $prof / $rev * 100 : 0; ?>
<div class="panel"><h3 class="tab-sub" style="margin-top:0">Commercial (expected)</h3>
  <div class="kpi-row" style="grid-template-columns:repeat(4,1fr)">
    <div class="kpi"><span class="kic">💰</span><div class="k">Revenue</div><div class="v"><?= fmoney_short($rev) ?></div><div class="d"><?= e($req['quantity'] ?? 1) ?> × <?= fmoney_short($req['billing_rate'] ?? 0) ?> <?= e(REQ_RATE_BASIS[$req['rate_basis'] ?? 'MONTHLY'] ?? '') ?></div></div>
    <div class="kpi"><span class="kic">🧾</span><div class="k">Cost</div><div class="v"><?= fmoney_short($cost) ?></div><div class="d">est.</div></div>
    <div class="kpi"><span class="kic">📈</span><div class="k">Profit</div><div class="v <?= $prof>=0?'up':'down' ?>"><?= fmoney_short($prof) ?></div><div class="d"><?= $marg>=0?'':'−' ?><?= nf(abs($marg),1) ?>% margin</div></div>
    <div class="kpi"><span class="kic">🎯</span><div class="k">Target / floor</div><div class="v"><?= $has('target_margin') ? nf((float)$req['target_margin'],1).'%' : '—' ?></div><div class="d"><?= $has('negotiation_floor') ? 'floor '.fmoney_short($req['negotiation_floor']) : 'no floor set' ?></div></div>
  </div>
</div>
<?php endif; ?>

<?php // Cost build-up — how the per-person cost is made up, per the sourcing
      // model, and the project-level rollup (recurring + one-off).
if ($seeSal && function_exists('req_cost_buildup')
    && (!empty($req['sourcing_model']) || (float)($req['cost_wage'] ?? 0) > 0)):
  $bu = req_cost_buildup($req); $cm = req_commercials($req);
  $smLabel = (defined('REQ_SOURCING_MODELS') ? (REQ_SOURCING_MODELS[$req['sourcing_model'] ?? ''] ?? '') : '');
  $qty = max(1,(int)($req['quantity'] ?? 1)); ?>
<div class="panel"><h3 class="tab-sub" style="margin-top:0">Cost build-up
  <?php if ($smLabel): ?><span class="pill p-info" style="font-size:11px;margin-left:4px"><?= e($smLabel) ?></span><?php endif; ?>
  <span class="muted" style="font-weight:400">— how the per-person cost is made up</span></h3>
  <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;align-items:start">
    <div>
      <table class="grid" style="width:100%">
        <tbody>
        <?php foreach ($bu['lines'] as $ln): ?>
          <tr><td style="color:var(--muted)"><?= e($ln['k']) ?></td><td style="text-align:right"><?= fmoney($ln['v']) ?></td></tr>
        <?php endforeach; ?>
          <tr style="border-top:2px solid var(--line)"><td><b>Cost / person / month</b></td><td style="text-align:right"><b><?= fmoney($bu['monthly']) ?></b></td></tr>
          <?php if ($bu['oneoff'] > 0): ?><tr><td style="color:var(--muted)">One-time / person <span class="muted">(medical/PCC/training/mobilisation)</span></td><td style="text-align:right"><?= fmoney($bu['oneoff']) ?></td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
    <div class="kpi-row" style="grid-template-columns:1fr 1fr">
      <div class="kpi"><span class="kic">👥</span><div class="k">Project cost</div><div class="v"><?= fmoney_short($cm['cost']) ?></div><div class="d"><?= $qty ?> person(s) · <?= nf((float)$cm['months'],1) ?> mo</div></div>
      <div class="kpi"><span class="kic">🔁</span><div class="k">Recurring</div><div class="v"><?= fmoney_short($cm['recurring_cost'] ?? 0) ?></div><div class="d"><?= fmoney_short($bu['monthly']) ?>/person·mo</div></div>
      <?php if (($cm['oneoff_total'] ?? 0) > 0): ?><div class="kpi"><span class="kic">📦</span><div class="k">One-off total</div><div class="v"><?= fmoney_short($cm['oneoff_total']) ?></div><div class="d"><?= $qty ?> × <?= fmoney_short($bu['oneoff']) ?></div></div><?php endif; ?>
      <div class="kpi"><span class="kic">📈</span><div class="k">Project profit</div><div class="v <?= ($cm['profit']??0)>=0?'up':'down' ?>"><?= fmoney_short($cm['profit'] ?? 0) ?></div><div class="d"><?= ($cm['revenue']??0)>0 ? nf(($cm['profit']/$cm['revenue'])*100,1).'% margin' : 'set billing rate' ?></div></div>
    </div>
  </div>
</div>
<?php endif; ?>

<?php // Phase 5 — commercial rollup across the placements made on this requirement.
$rollup = $rollup ?? null;
if ($seeSal && !empty($rollup) && (int)($rollup['n'] ?? 0) > 0): $R = $rollup; ?>
<div class="panel"><h3 class="tab-sub" style="margin-top:0">Placements — planned vs approved vs actual
  <span class="muted">— <?= (int)$R['n'] ?> hired · <?= (int)$R['approved'] ?> approved<?= (int)$R['n_act']>0 ? ' · '.(int)$R['n_act'].' with actuals' : '' ?></span></h3>
  <div class="kpi-row" style="grid-template-columns:repeat(3,1fr)">
    <?php
    $rtier = function($label, $rev, $prof, $marg, $sub) {
      $mc = $prof >= 0 ? 'up' : 'down';
      return '<div class="kpi"><div class="k">'.$label.'</div><div class="v">'.fmoney_short($rev).'</div>'
        .'<div class="d"><b class="'.$mc.'">'.fmoney_short($prof).'</b> · '.($marg>=0?'':'−').nf(abs($marg),1).'% · '.$sub.'</div></div>';
    };
    echo $rtier('Planned <span class="muted" style="font-weight:400">(' . e(Tl('requisition')) . ')</span>', $R['plan_rev'], $R['plan_profit'], $R['plan_margin'], 'as budgeted');
    echo $rtier('Approved <span class="muted" style="font-weight:400">(locked hires)</span>', $R['appr_rev'], $R['appr_profit'], $R['appr_margin'], 'this many hires');
    if ((int)$R['n_act'] > 0) echo $rtier('Actual <span class="muted" style="font-weight:400">(billed &amp; paid)</span>', $R['act_rev'], $R['act_profit'], $R['act_margin'], (int)$R['n_act'].' recorded');
    else echo '<div class="kpi"><div class="k">Actual <span class="muted" style="font-weight:400">(billed &amp; paid)</span></div><div class="v" style="color:var(--muted)">—</div><div class="d">no actuals recorded yet</div></div>';
    ?>
  </div>
  <?php $dv = $R['appr_profit'] - $R['plan_profit']; if (abs($dv) >= 1): ?>
  <p class="muted" style="font-size:12px;margin:8px 2px 0">Approved profit is running <span class="pill <?= $dv>=0?'p-ok':'p-bad' ?>" style="font-size:11px"><?= $dv>=0?'+':'−' ?><?= fmoney_short(abs($dv)) ?></span> against the <?= e(Tl('requisition')) ?> plan.</p>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($seeSal && ($outgoing || $hired)): ?>
<div class="panel"><h3 class="tab-sub" style="margin-top:0">Cost comparison (monthly)</h3>
  <div class="kpi-row" style="grid-template-columns:repeat(3,1fr)">
    <?php if ($outgoing): ?><div class="kpi"><span class="kic">↩️</span><div class="k">Outgoing — <?= e($outgoing['name']) ?></div><div class="v"><?= fmoney_short($outCost) ?></div><div class="d">previous holder</div></div><?php endif; ?>
    <div class="kpi"><span class="kic">🎯</span><div class="k">Budgeted</div><div class="v"><?= fmoney_short($req['budgeted_cost']) ?></div><div class="d">approved</div></div>
    <?php if ($hired): ?><div class="kpi" style="border-color:color-mix(in srgb,var(--<?= $hiredCost<=(float)$req['budgeted_cost']?'ok':'bad' ?>) 45%,var(--line))"><span class="kic">✅</span><div class="k">Hired — <?= e($hired['name']) ?></div><div class="v <?= ($req['budgeted_cost']>0 && $hiredCost<=(float)$req['budgeted_cost'])?'up':'down' ?>"><?= fmoney_short($hiredCost) ?></div><div class="d"><?= $req['budgeted_cost']>0 ? ($hiredCost<=(float)$req['budgeted_cost']?'within budget':'over budget') : 'actual' ?></div></div><?php endif; ?>
  </div>
</div>
<?php endif; ?>

<div class="panel"><h3 class="tab-sub" style="margin-top:0">Candidates against this <?= e(Tl('requisition')) ?> <span class="muted">(<?= count($cands) ?>)</span></h3>
  <?php if ($cands): ?>
  <table class="dt"><thead><tr><th>Candidate</th><th>Source</th><th>Stage</th><th>Fit</th><th></th></tr></thead><tbody>
    <?php foreach ($cands as $cd): ?><tr>
      <td><b><?= e(candidate_name($cd)) ?></b></td>
      <td><?= e(lk_options_or('candidate_source', CAND_SOURCES)[$cd['source']] ?? $cd['source']) ?></td>
      <td><span class="pill <?= in_array($cd['stage'],['ACCEPTED'],true)?'p-ok':(in_array($cd['stage'],['REJECTED','WITHDRAWN','OFFER_DECLINED'],true)?'p-bad':'p-info') ?>"><?= e(lk_options_or('candidate_stage', CAND_STAGES)[$cd['stage']] ?? $cd['stage']) ?></span></td>
      <td><?php $ft = $cd['fit'] ?? null; if ($ft) { [$fl, $ftone] = recruit_fit_band($ft['score']);
            $tip = implode(' · ', array_map(fn($x) => $x['label'] . ': ' . $x['note'], array_filter($ft['factors'], fn($x) => $x['state'] !== 'part'))); ?>
        <span class="pill <?= e($ftone) ?>" title="<?= e($tip) ?>"><?= (int)$ft['score'] ?>% <?= e($fl) ?></span><?php } else { echo '—'; } ?></td>
      <td><a class="btn small secondary" href="/candidate?id=<?= (int)$cd['id'] ?>">Open</a></td>
    </tr><?php endforeach; ?>
  </tbody></table>
  <?php else: ?><p class="muted">No candidates yet. Add a CV against this <?= e(Tl('requisition')) ?> from <a href="/candidate-new?req=<?= (int)$req['id'] ?>">Hiring</a>.</p><?php endif; ?>
</div>

<?php // §16/§19 — before recruiting outside, who in the existing pool fits?
if (!empty($pool)): ?>
<div class="panel"><h3 class="tab-sub" style="margin-top:0">💡 Best matches from the pool <span class="muted">— existing people who fit, not yet on this <?= e(Tl('requisition')) ?></span></h3>
  <table class="dt"><thead><tr><th>Candidate</th><th>Designation</th><th>Fit</th><th>Why</th><th></th></tr></thead><tbody>
    <?php foreach ($pool as $pc): [$fl, $ftone] = recruit_fit_band($pc['fit']['score']);
      $why = implode(' · ', array_map(fn($x) => $x['label'], array_filter($pc['fit']['factors'], fn($x) => $x['state'] === 'ok'))); ?>
    <?php // Batch 2 — locked with an office this person does not cover: the name and the badge, nothing else.
      if (!empty($pc['locked_out'])): ?>
    <tr>
      <td><b><?= e(candidate_name($pc)) ?></b>
        <br><span class="pill p-warn" style="font-size:11px;white-space:normal" title="Only that office can open or work on this <?= e(Tl('candidate')) ?> until their process ends.">🔒 <?= e($pc['in_process']) ?></span></td>
      <td colspan="4" class="muted" style="font-size:12px">Only that office can open this <?= e(Tl('candidate')) ?> until their process ends.</td>
    </tr>
    <?php continue; endif; ?>
    <tr>
      <td><b><?= e(candidate_name($pc)) ?></b> <span class="muted"><?= e($pc['cand_code']) ?></span>
        <?php // B6 — already in process with an office: every office sees it, and with whom. ?>
        <?php if (!empty($pc['in_process'])): ?><br><span class="pill p-warn" style="font-size:11px;white-space:normal" title="Only that office can open or work on this <?= e(Tl('candidate')) ?> until their process ends.">🔒 <?= e($pc['in_process']) ?></span><?php endif; ?></td>
      <td><?= e(lk_options_or('designation', DESIGNATIONS)[$pc['designation']] ?? ($pc['designation'] ?: '—')) ?></td>
      <td><span class="pill <?= e($ftone) ?>"><?= (int)$pc['fit']['score'] ?>% <?= e($fl) ?></span></td>
      <td class="muted" style="font-size:12px"><?= e($why ?: '—') ?></td>
      <td><a class="btn small secondary" href="/candidate?id=<?= (int)$pc['id'] ?>">Open</a></td>
    </tr>
    <?php endforeach; ?>
  </tbody></table>
  <p class="muted" style="font-size:12px;margin:6px 2px 0">Scored on discipline, skills, experience, designation, business unit, location and cost — reuse a fit person before sourcing externally.</p>
</div>
<?php endif; ?>

<?php // P1b — the same ranked shortlist, but from the MARKETPLACE professional bench.
$proPool = $proPool ?? [];
if (!empty($proPool)): ?>
<div class="panel"><h3 class="tab-sub" style="margin-top:0">🧑‍🔧 Best matches from the marketplace <span class="muted">— benched / verified professionals who fit this <?= e(Tl('requisition')) ?></span></h3>
  <table class="dt"><thead><tr><th>Professional</th><th>Verification</th><th>Availability</th><th>Fit</th><th>Why</th></tr></thead><tbody>
    <?php foreach ($proPool as $pp): [$fl, $ftone] = recruit_fit_band($pp['fit']['score']);
      $why = implode(' · ', array_map(fn($x) => $x['label'], array_filter($pp['fit']['factors'], fn($x) => $x['state'] === 'ok'))); ?>
    <tr>
      <td><b><?= e($pp['name'] ?: ('#' . $pp['id'])) ?></b><?php if (!empty($pp['base_city'])): ?> <span class="muted"><?= e($pp['base_city']) ?></span><?php endif; ?></td>
      <td><span class="pill <?= in_array(strtolower((string)$pp['verification_tier']), ['verified','id_verified','engaged'], true) ? 'p-ok' : 'p-mut' ?>" style="font-size:11px"><?= e($pp['verification_tier'] ?: '—') ?></span></td>
      <td class="muted" style="font-size:12px"><?= e($pp['availability'] ?: '—') ?></td>
      <td><span class="pill <?= e($ftone) ?>"><?= (int)$pp['fit']['score'] ?>% <?= e($fl) ?></span></td>
      <td class="muted" style="font-size:12px"><?= e($why ?: '—') ?></td>
    </tr>
    <?php endforeach; ?>
  </tbody></table>
  <p class="muted" style="font-size:12px;margin:6px 2px 0">The marketplace bench, scored against this <?= e(Tl('requisition')) ?> — the same people your clients can hire, surfaced here so recruiting can reach them first. Read-only.</p>
</div>
<?php endif; ?>
