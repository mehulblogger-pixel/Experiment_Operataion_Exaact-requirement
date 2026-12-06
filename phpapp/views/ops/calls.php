<?php
  $today = date('Y-m-d');
  //  Owner, 4 Dec 2026 — the chip counts come from the server (every call under the search,
  //  not only this page): $stageCounts, $overdueCount, $allCount (lib/ops.php ops_calls()).
  $fKpi = $fKpi ?? '';
?>
<?php $fContract = $fContract ?? ''; $fQuote = $fQuote ?? 0; $filtered = ($fContract !== '' || $fQuote || $fKpi !== ''); ?>
<?php // Commercial columns are permission-gated: credit follows data.credit, the
      //  cost figure follows the profitability/salary permission. Operational staff
      //  without them (e.g. an assistant manager) see the register without these.
      $seeCredit = can('data.credit') || is_master();
      $seeCost   = can('data.profitability') || (function_exists('can_see_salary') && can_see_salary()) || is_master(); ?>
<div class="master-head">
  <div><h1><?= e(function_exists('call_register_label') ? call_register_label() : T_REG('call')) ?></h1>
  <?php if ($fKpi !== ''): ?>
    <p class="sub" style="margin:2px 0 0">Showing: <b><?= e(opk_label($fKpi)) ?></b> — <?= e(opk_hint($fKpi)) ?>.
      <a href="/calls" style="margin-left:6px">Clear filter →</a></p>
  <?php elseif ($filtered): ?>
    <p class="sub" style="margin:2px 0 0">Showing every <?= e(Tl('call')) ?> under
      <?= $fContract !== '' ? 'contract <b>' . e($fContract) . '</b>' : (e(Tl('quote')) . ' #' . (int)$fQuote) ?>.
      <a href="/calls" style="margin-left:6px">Clear filter →</a></p>
  <?php else: ?>
  <p class="sub" style="margin:2px 0 0">Every <?= e(Tl('call')) ?>, coloured by where it stands. Tap a colour to see only those; rows tinted red are running late. More columns are under <b>Columns</b>.</p>
  <?php endif; ?></div>
  <div style="display:flex;gap:8px">
    <?php //  Owner, 4 Dec 2026 — Excel of every row under the chosen colour and search (not one page). ?>
    <a class="btn secondary" href="/calls?<?= e(http_build_query(array_merge(array_diff_key($_GET, ['page' => 1]), ['export'=>'xlsx']))) ?>">⬇ Excel</a>
    <?php if (is_coordinator_level()): ?><a class="btn fab-new" href="/call-new">➕ <?= e(ucfirst(T_NEW('call'))) ?></a><?php endif; ?>
  </div>
</div>

<?php //  Owner, 4 Dec 2026 (picture 2m223KMK v2): one colour per stage, each counted over ALL the calls
      //  under the current search (never only the page on screen). Overdue stays a separate chip.
      $stageCounts = $stageCounts ?? []; $fStage = $fStage ?? '';
      $keep = array_intersect_key($_GET, ['q' => 1, 'mincost' => 1, 'contract' => 1, 'quote' => 1, 'per' => 1, 'f' => 1,
                                          'oid' => 1, 'oas' => 1, 'sbu' => 1, 'dbasis' => 1, 'month' => 1, 'from' => 1, 'to' => 1]);
      //  Owner, 6 Dec 2026 — "You are seeing: …": whose calls this list can hold and which filters are on.
      $regF = $regF ?? (function_exists('call_reg_filters') ? call_reg_filters() : null);
      $seeing = ($regF && function_exists('call_reg_seeing')) ? call_reg_seeing($regF) : null; ?>
<?php if ($seeing): ?>
<p class="reg-seeing"><b>You are seeing:</b> <?= e($seeing['reach']) ?> · <?= $seeing['filters'] ? 'filter: ' . e(implode(' · ', $seeing['filters'])) : 'no filter' ?>
  <?php if ($seeing['filters']): ?> <a class="btn small secondary" href="/calls">Clear filters</a><?php endif; ?></p>
<?php endif; ?>
<?php 
      $chipUrl = fn($st) => '/calls' . (($qs = http_build_query(array_filter(array_merge($keep, ['st' => $st]), fn($v) => $v !== '' && $v !== null))) !== '' ? '?' . $qs : ''); ?>
<nav class="stg-chips" aria-label="Filter by stage">
  <a class="stg-chip<?= $fStage === '' ? ' on' : '' ?>" href="<?= e($chipUrl('')) ?>"<?= $fStage === '' ? ' aria-current="true"' : '' ?>><span class="stg-l">All</span><b><?= (int)($allCount ?? 0) ?></b></a>
  <?php //  Owner, 7 Dec 2026 — Open: every colour but Closed and Cancelled (the Home "Open" box opens this). ?>
  <a class="stg-chip stg-open<?= $fStage === 'OPEN' ? ' on' : '' ?>" href="<?= e($chipUrl('OPEN')) ?>"<?= $fStage === 'OPEN' ? ' aria-current="true"' : '' ?> title="Not closed or cancelled — on hold and report sign-off count as open"><span class="stg-l">Open</span><b><?= (int)($openCount ?? 0) ?></b></a>
  <?php foreach ((defined('OPK_STAGES') ? OPK_STAGES : []) as $sk => $sd): ?>
    <a class="stg-chip <?= e($sd[2]) ?><?= $fStage === $sk ? ' on' : '' ?>" href="<?= e($chipUrl($sk)) ?>"<?= $fStage === $sk ? ' aria-current="true"' : '' ?>><i class="stg-dot" aria-hidden="true"></i><span class="stg-l"><span class="stg-full"><?= e($sd[0]) ?></span><span class="stg-short"><?= e($sd[1]) ?></span></span><b><?= (int)($stageCounts[$sk] ?? 0) ?></b></a>
  <?php endforeach; ?>
  <a class="stg-chip stg-od<?= ($fKpi ?? '') === 'wo_overdue' ? ' on' : '' ?>" href="/calls?f=wo_overdue"><span class="stg-l">⚠ Overdue</span><b><?= (int)($overdueCount ?? 0) ?></b></a>
</nav>

<form method="get" action="/calls" class="filter-bar calls-filter">
  <?php if ($fStage !== ''): ?><input type="hidden" name="st" value="<?= e($fStage) ?>"><?php endif; ?>
  <input class="form-control" type="text" name="q" value="<?= e($q) ?>" placeholder="🔍 Search call no., client, vendor or PO…">
  <input class="form-control" type="number" name="mincost" value="<?= e($minCost ?? '') ?>" placeholder="Min cost <?= e(cur_sym()) ?>" style="max-width:140px">
  <?php //  Owner, 6 Dec 2026 — office (for those who see more than one), month, or From–To; by received or inspection date. ?>
  <?php if ($regF && count($regF['offices']) > 1): ?>
    <select class="form-control" name="oid" aria-label="Office" style="max-width:190px">
      <option value="">All offices</option>
      <?php foreach ($regF['offices'] as $o): ?><option value="<?= (int)$o['id'] ?>"<?= $regF['oid'] === (int)$o['id'] ? ' selected' : '' ?>><?= e($o['name']) ?></option><?php endforeach; ?>
    </select>
    <select class="form-control" name="oas" aria-label="Office as" style="max-width:220px">
      <option value="any"<?= $regF['oas'] === 'any' ? ' selected' : '' ?>>contracting or executing</option>
      <option value="contracting"<?= $regF['oas'] === 'contracting' ? ' selected' : '' ?>>contracting office only</option>
      <option value="executing"<?= $regF['oas'] === 'executing' ? ' selected' : '' ?>>executing office only</option>
    </select>
  <?php endif; ?>
  <?php //  Owner, 7 Dec 2026 — Business unit, for people who see more than one. ?>
  <?php if ($regF && count($regF['sbus'] ?? []) > 1): ?>
    <select class="form-control" name="sbu" aria-label="<?= e(T('sbu')) ?>" style="max-width:220px">
      <option value="">Any <?= e(T('sbu')) ?></option>
      <?php foreach ($regF['sbus'] as $k => $v): ?><option value="<?= e($k) ?>"<?= $regF['sbu'] === (string)$k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
    </select>
  <?php endif; ?>
  <?php if ($regF): ?>
    <select class="form-control" name="dbasis" aria-label="Which date" style="max-width:170px">
      <option value="received"<?= $regF['basis'] === 'received' ? ' selected' : '' ?>>Date received</option>
      <option value="inspection"<?= $regF['basis'] === 'inspection' ? ' selected' : '' ?>>Inspection date</option>
    </select>
    <label class="calls-per">Month <input class="form-control" type="month" name="month" value="<?= e($regF['month']) ?>" style="max-width:160px"></label>
    <label class="calls-per">or from <input class="form-control" type="date" name="from" value="<?= e($regF['month'] === '' ? $regF['from'] : '') ?>" style="max-width:160px"></label>
    <label class="calls-per">to <input class="form-control" type="date" name="to" value="<?= e($regF['month'] === '' ? $regF['to'] : '') ?>" style="max-width:160px"></label>
  <?php endif; ?>
  <button class="btn secondary" type="submit">Search</button>
  <?php if ($q || ($minCost ?? '') !== '' || ($regF['active'] ?? false)): ?><a class="btn secondary" href="/calls">Clear</a><?php endif; ?>
  <?php //  Owner, 4 Dec 2026 — "a drop down to select 10, 20 … 100 calls in one screen"; remembered per person. ?>
  <label class="calls-per">Show <select class="form-control" name="per" onchange="this.form.submit()" aria-label="Calls per page">
    <?php foreach (($perSizes ?? range(10, 100, 10)) as $ps): ?><option value="<?= (int)$ps ?>"<?= (int)($per ?? 20) === (int)$ps ? ' selected' : '' ?>><?= (int)$ps ?></option><?php endforeach; ?>
  </select> calls</label>
</form>

<?php // Owner, 29 Nov 2026 — eight main columns; every other column is one tick
      //  away under Columns, remembered per person (the shared register's
      //  preference store and /dt-columns). The CSV keeps every column. ?>
<?php $colDefs = ['call' => ucfirst(Tl('call')), 'client' => T('client'), 'vendor' => T('vendor') . ' / site', 'work' => 'Work (' . T('sbu') . ' · activity)',
                  'reporting' => 'Reporting', 'exec' => 'Executing ' . T('office'), 'credit' => 'Credit to give', 'coord' => 'Coordinator',
                  'engineer' => T('engineer'), 'received' => 'Received', 'forwarded' => 'Forwarded', 'allocated' => 'Allocated',
                  'required' => 'Required by', 'engagement' => 'Engagement', 'ends' => 'Ends', 'scheduled' => 'Scheduled',
                  'lead' => 'Lead (days)', 'delay' => 'Delay', 'deps' => TP('job'), 'cost' => 'Cost', 'status' => 'Lifecycle status',
                  //  Owner, 4 Dec 2026 — the register's colour, whose desk it is on, and the day it was completed.
                  'waiting' => 'Waiting with', 'completed' => 'Completed on', 'stage' => 'Stage'];
      if (!$seeCredit) unset($colDefs['credit']);
      if (!$seeCost) unset($colDefs['cost']);
      $colMain = ['call', 'client', 'engineer', 'waiting', 'scheduled', 'completed', 'stage'];
      $colPick = function_exists('dt_pref_get') ? trim((string)dt_pref_get('dt.calls.cols', '')) : '';
      $colVis = $colPick !== '' ? array_values(array_intersect(array_map('trim', explode(',', $colPick)), array_keys($colDefs))) : $colMain;
      if (!in_array('call', $colVis, true)) array_unshift($colVis, 'call');
      if (!in_array('stage', $colVis, true)) $colVis[] = 'stage';   // the colour is always shown
      $colHide = array_diff(array_keys($colDefs), $colVis); ?>
<?php if ($colHide): ?><style><?php foreach ($colHide as $hk): ?>#calltbl [data-col="<?= e($hk) ?>"]{display:none!important}<?php endforeach; ?></style><?php endif; ?>
<div style="display:flex;justify-content:flex-end;margin:0 0 8px">
  <details class="dt-cols more-menu">
    <summary class="btn secondary">▦ Columns (<?= count($colVis) ?> of <?= count($colDefs) ?>)</summary>
    <form method="post" action="/dt-columns" class="more-list" style="min-width:260px;max-height:420px;overflow:auto">
      <input type="hidden" name="key" value="calls">
      <input type="hidden" name="back" value="<?= e($_SERVER['REQUEST_URI'] ?? '/calls') ?>">
      <?php foreach ($colDefs as $ck => $cl): ?>
        <label class="chk" style="padding:3px 4px"><input type="checkbox" name="cols[]" value="<?= e($ck) ?>" <?= in_array($ck, $colVis, true) ? 'checked' : '' ?> <?= in_array($ck, ['call', 'stage'], true) ? 'disabled' : '' ?>> <?= e($cl) ?></label>
      <?php endforeach; ?>
      <input type="hidden" name="cols[]" value="call"><input type="hidden" name="cols[]" value="stage">
      <div style="display:flex;gap:6px;margin-top:6px"><button class="btn small" type="submit">Apply</button>
        <button class="btn small secondary" type="submit" form="calls_cols_reset">Main <?= count($colMain) ?> only</button></div>
    </form>
    <form method="post" action="/dt-columns" id="calls_cols_reset" hidden>
      <input type="hidden" name="key" value="calls">
      <input type="hidden" name="back" value="<?= e($_SERVER['REQUEST_URI'] ?? '/calls') ?>">
    </form>
  </details>
</div>
<div class="panel" style="padding:0;overflow:hidden">
  <?php if (!$rows): ?>
    <div style="text-align:center;padding:34px"><div style="font-size:32px">☎️</div>
      <?php if ($fStage !== '' || $q || ($minCost ?? '') !== '' || ($fKpi ?? '') !== ''): ?>
      <p class="muted" style="margin:8px 0 0">No <?= e(Tlp('call')) ?> here<?= $fStage !== '' ? ' in “' . e($fStage === 'OPEN' ? 'Open' : opk_stage_label($fStage)) . '”' : '' ?>. <a href="/calls">Show all →</a></p>
      <?php else: ?>
      <p class="muted" style="margin:8px 0 0">No calls yet. <?php if (is_coordinator_level()): ?><a href="/call-new">Create the first call</a>.<?php endif; ?></p>
      <?php endif; ?></div>
  <?php else: ?>
  <div class="tbl-scroll" style="overflow-x:auto">
  <table class="dt" id="calltbl">
    <thead><tr>
      <th data-col="call"><?= e(ucfirst(Tl('call'))) ?></th><th data-col="client"><?= e(T('client')) ?></th><th data-col="vendor"><?= e(T('vendor')) ?> / site</th>
      <th data-col="work">Work <span class="muted" style="font-weight:400">(<?= e(T('sbu')) ?> · activity)</span></th><th data-col="reporting">Reporting</th>
      <th data-col="exec">Executing <?= e(T('office')) ?></th><?php if ($seeCredit): ?><th data-col="credit" class="num">Credit to give</th><?php endif; ?>
      <th data-col="coord">Coordinator</th><th data-col="engineer"><?= e(T('engineer')) ?></th>
      <th data-col="waiting">Waiting with</th><th data-col="scheduled">Scheduled</th><th data-col="completed">Completed on</th><th data-col="stage">Stage</th>
      <th data-col="received">Received</th><th data-col="forwarded">Forwarded</th><th data-col="allocated">Allocated</th>
      <th data-col="required">Required by</th><th data-col="engagement">Engagement</th><th data-col="ends">Ends</th>
      <th data-col="lead" class="num" title="Received → forwarded · forwarded → allocated · received → scheduled">Lead (days)</th>
      <th data-col="delay" class="num">Delay</th><th data-col="deps" class="num"><?= e(TP('job')) ?></th><?php if ($seeCost): ?><th data-col="cost" class="num">Cost</th><?php endif; ?><th data-col="status">Status</th><th data-col="actions"></th>
    </tr></thead>
    <tbody>
    <?php foreach ($rows as $c):
      $prog = function_exists('opk_progress_label') ? opk_progress_label($c) : '';
      $closed = $prog === 'Closed';
      $needs = $prog === 'No engineer yet';
      $req = $c['inspection_required_date'] ?? '';
      $reqOverdue = $needs && $req && $req < $today;
      $L = $c['lead'] ?? [];
      $dash = '<span class="muted">—</span>';
      $G = $c['reg'] ?? []; $sk = (string)($c['opk_stage'] ?? '');
    ?>
      <tr class="<?= e(function_exists('opk_stage_css') ? opk_stage_css($sk) : '') ?>"<?= !empty($L['late']) ? ' style="background:color-mix(in srgb,var(--bad) 5%,transparent)"' : '' ?>>
        <td data-col="call"><a href="/call?id=<?= (int)$c['id'] ?>"><b><?= e($c['call_code']) ?></b></a>
            <?php if (!empty($c['folder_link'])): ?><a href="<?= e($c['folder_link']) ?>" target="_blank" rel="noopener" title="Shared folder">🔗</a><?php endif; ?>
            <?php if (trim((string)($c['client_call_ref'] ?? '')) !== '' || trim((string)($c['supply_po_ref'] ?? '')) !== ''): ?>
              <br><small class="muted"><?= trim((string)($c['client_call_ref'] ?? '')) !== '' ? 'Client no. ' . e($c['client_call_ref']) : '' ?><?= trim((string)($c['client_call_ref'] ?? '')) !== '' && trim((string)($c['supply_po_ref'] ?? '')) !== '' ? ' · ' : '' ?><?= trim((string)($c['supply_po_ref'] ?? '')) !== '' ? 'PO ' . e($c['supply_po_ref']) : '' ?></small>
            <?php endif; ?>
            <?php if ($req): ?><br><small class="muted">Required by <?= e(fdate($req)) ?></small><?php endif; ?>
            <?php //  DC-01 (owner, 5 Dec 2026): how LONG the call is, in words — "not allocated · 1d" beside the
                  //  engineer read like the length, and the length was nowhere on the line.
                  $sr = sched_resolve($c, $c['executing_office_id'] ?? null);
                  $srN = (int)($sr['count'] ?? 0); $srD = (array)($sr['dates'] ?? []);
                  if ($srN > 0 && $srD): ?><br><span class="pill p-info" style="font-size:11px"><?= $srN ?> day<?= $srN === 1 ? '' : 's' ?> · <?= e(fdate($srD[0])) ?><?= $srN > 1 ? ' – ' . e(fdate(end($srD))) : '' ?></span><?php endif; ?>
            <?php //  DC-05 (owner, 5 Dec 2026): a deputation on hold never reads "no dates" — it says how many
                  //  days wait for the client's new date, and the label opens the place to set them.
                  //  Combined visit (owner, 5–6 Dec 2026): calls done on one journey carry the visit's label.
                  static $regVisit = null; if ($regVisit === null) $regVisit = function_exists('visit_call_map') ? visit_call_map() : [];
                  if (isset($regVisit[(int)$c['id']])): ?><br><a class="pill p-ok" style="font-size:11px;text-decoration:none" href="/call?id=<?= (int)$c['id'] ?>#visit">🔗 <?= e($regVisit[(int)$c['id']]['code']) ?> · <?= (int)$regVisit[(int)$c['id']]['n'] ?> <?= e(Tlp('call')) ?></a><?php endif;
                  static $regHold = null; if ($regHold === null) $regHold = function_exists('dc_on_hold_map') ? dc_on_hold_map() : [];
                  foreach (($regHold[(int)$c['id']] ?? []) as $hh): ?><br><a class="pill p-bad" style="font-size:11px;text-decoration:none" href="<?= e(dc_request_link($hh)) ?>">On hold · <?= (int)$hh['n'] ?> day<?= (int)$hh['n'] === 1 ? '' : 's' ?> to re-date — set the new dates →</a><?php endforeach; ?></td>
        <td data-col="client"><?= e($c['client_disp'] ?: $c['client_name'] ?: '—') ?>
            <?php if (!empty($c['vendor_name'])): ?><div class="muted reg-vendor" style="font-size:12px">→ <?= e($c['vendor_name']) ?></div><?php endif; ?>
            <?php //  Read the RESOLVED number, falling back to the row's own copy
                  //  for any caller that has not been updated to select it. A work
                  //  order whose contract number was registered after it was raised
                  //  used to read 'pending' for ever.
                  $cNum = trim((string) ($c['resolved_contract_number'] ?? $c['contract_number'] ?? '')); ?>
            <?php if ($cNum !== ''): ?>
              <div class="muted" style="font-size:11px"><?= e($cNum) ?></div>
            <?php else: ?>
              <?php // Visible in the register too, so a coordinator scanning the
                    // list can see which orders still have paperwork outstanding. ?>
              <div style="font-size:11px"><span class="pill p-warn">contract no. pending</span></div>
            <?php endif; ?></td>
        <td data-col="vendor"><?= $c['vendor_name'] ? e($c['vendor_name']) : $dash ?></td>
        <td data-col="work"><?= e(lk_options_or('sbu', OPS_SBUS)[$c['sbu']] ?? '—') ?><?php if (!empty($c['activity_id'])): ?><div class="muted" style="font-size:11.5px"><?= e(lk_value_path($c['activity_id'])) ?></div><?php endif; ?></td>
        <?php // §i — the reporting rhythm and the reports owed, on the register
              // itself. Both are carried onto the job at allocation, so what is
              // shown here is what the engineer will be asked to produce. ?>
        <td data-col="reporting"><?php
          $fq = $c['reporting_frequency'] ?? '';
          if ($fq === '' || $fq === 'NOREPORT') {
            echo '<span class="pill p-mut">no report</span>';
          } else {
            $lbl = lk_options_or('reporting_frequency', REPORT_FREQ)[$fq] ?? $fq;
            if ($fq === 'CUSTOM' && !empty($c['report_custom_days'])) $lbl .= ' / ' . (int)$c['report_custom_days'] . 'd';
            echo '<span class="pill p-info">' . e($lbl) . '</span>';
          }
          $dl = array_values(array_filter(array_map('trim', explode(',', (string)($c['deliverables'] ?? '')))));
          if ($dl) echo '<div class="muted" style="font-size:11px;margin-top:2px">' . e(implode(' · ', array_slice($dl, 0, 4)))
                      . (count($dl) > 4 ? ' +' . (count($dl) - 4) : '') . '</div>';
          // The rhythm above is what is OWED; if reports have actually been issued,
          // say so — otherwise a reported call still read "no report".
          if ((int)($c['issued_reports'] ?? 0) > 0)
            echo '<div style="margin-top:2px"><span class="pill p-ok" style="font-size:10.5px">✓ ' . (int)$c['issued_reports'] . ' issued</span></div>';
        ?></td>
        <td data-col="exec"><?= !empty($c['exec_office_name']) ? e($c['exec_office_name']) : '<span class="muted">same ' . e(T('office')) . '</span>' ?></td>
        <?php if ($seeCredit): ?><td data-col="credit" class="num"><?= ((float)($c['expected_credit'] ?? 0)) > 0 ? fmoney($c['expected_credit']) : $dash ?></td><?php endif; ?>
        <td data-col="coord"><?= !empty($c['coordinator_display']) ? e($c['coordinator_display']) : $dash ?></td>
        <?php // The engineer on the job, or — if the job carries no named inspector
              //  but the work was reported — whoever wrote the report, so a completed
              //  call never reads "not allocated". ?>
        <td data-col="engineer"><?php $who = $c['inspector_name'] ?: ($c['report_inspector'] ?? '');
             echo $who !== '' ? e($who)
                 : '<span class="pill p-warn">' . e(ucfirst(Tl('engineer'))) . ' not allocated' . (isset($L['unallocated_days']) && $L['unallocated_days'] !== null
                       ? ' · waiting ' . ((int)$L['unallocated_days'] === 0 ? 'since today' : (int)$L['unallocated_days'] . ' day' . ((int)$L['unallocated_days'] === 1 ? '' : 's')) : '') . '</span>'; ?></td>
        <?php //  Owner, 4 Dec 2026 — whose desk it is on, for how long, and the next step (worked out, never typed). ?>
        <td data-col="waiting"<?= ($G['with'] ?? '') === '' ? ' class="reg-empty"' : '' ?>><?php if (($G['with'] ?? '') !== ''): ?>
            <b class="stg-ink"><?= e($G['with']) ?><?= $G['since'] !== null ? ' · ' . (int)$G['since'] . ' day' . ((int)$G['since'] === 1 ? '' : 's') : '' ?></b>
            <?php if (($G['note'] ?? '') !== ''): ?><div class="muted" style="font-size:12px"><?= e($G['note']) ?></div><?php endif; ?>
            <?php if (($G['next'] ?? '') !== ''): ?><div class="reg-next">Next: <?= e($G['next']) ?></div><?php endif; ?>
          <?php else: ?><?= $dash ?><?php endif; ?></td>
        <td data-col="scheduled"<?= ($G['start'] ?? '') === '' ? ' class="reg-empty"' : '' ?>><?php if (($G['start'] ?? '') !== ''): ?>
            <span style="white-space:nowrap"><?= e(fdate($G['start'])) ?><?= ($G['end'] ?? '') !== '' && $G['end'] !== $G['start'] ? ' → ' . e(fdate($G['end'])) : '' ?></span>
            <?php if ($G['day_now'] !== null && (int)$G['days'] > 1): ?><div class="muted" style="font-size:12px">day <?= (int)$G['day_now'] ?> of <?= (int)$G['days'] ?></div>
            <?php elseif ((int)($G['days'] ?? 0) > 1): ?><div class="muted" style="font-size:12px"><?= (int)$G['days'] ?> days</div><?php endif; ?>
          <?php elseif (!empty($c['sched_date'])): ?><?= e(fdate($c['sched_date'])) ?><?php else: ?><?= $dash ?><?php endif; ?></td>
        <td data-col="completed"<?= ($G['completed'] ?? '') === '' ? ' class="reg-empty"' : '' ?>><?= ($G['completed'] ?? '') !== '' ? '<span style="white-space:nowrap">' . e(fdate($G['completed'])) . '</span>' : $dash ?></td>
        <td data-col="stage"><span class="stg-pill"><i class="stg-dot" aria-hidden="true"></i><span class="stg-full"><?= e(function_exists('opk_stage_label') ? opk_stage_label($sk) : $sk) ?></span><span class="stg-short"><?= e(function_exists('opk_stage_label') ? opk_stage_label($sk, true) : $sk) ?></span></span>
            <?php if (($G['late'] ?? null) !== null && (int)$G['late'] > 0): ?><div class="reg-late"><?= (int)$G['late'] ?> day<?= (int)$G['late'] === 1 ? '' : 's' ?> late</div><?php endif; ?></td>
        <td data-col="received"><?= $c['call_received_date'] ? e(fdate($c['call_received_date'])) : $dash ?></td>
        <td data-col="forwarded"><?= !empty($c['forwarded_at']) ? e(fdate(substr((string)$c['forwarded_at'],0,10))) : $dash ?></td>
        <td data-col="allocated"><?= !empty($c['allocated_at']) ? e(fdate(substr((string)$c['allocated_at'],0,10))) : $dash ?></td>
        <td data-col="required"><?= $req ? ($reqOverdue ? '<span class="down" style="font-weight:700">'.e(fdate($req)).'</span>' : e(fdate($req))) : $dash ?></td>
        <?php // §when — what was actually asked for, and the day it finishes.
              // A single-day call says so in one word; a continuous run says how
              // many days; the end date is worked out over Sundays and this
              // branch's public holidays rather than guessed. ?>
        <td data-col="engagement"><span class="pill p-info"><?= e($sr['label']) ?></span>
            <?php if ($sr['count'] > 1): ?><div class="muted" style="font-size:11px"><?= (int)$sr['count'] ?> day(s)</div><?php endif; ?></td>
        <td data-col="ends"><?= $sr['end'] && $sr['count'] > 1 ? e(fdate($sr['end'])) : $dash ?></td>
        <td data-col="lead" class="num" style="white-space:nowrap"><span class="muted" style="font-size:11.5px">
          <?= $L['to_forward']  !== null ? (int)$L['to_forward']  : '–' ?> ·
          <?= $L['to_allocate'] !== null ? (int)$L['to_allocate'] : '–' ?> ·
          <?= $L['to_schedule'] !== null ? (int)$L['to_schedule'] : '–' ?>
        </span></td>
        <td data-col="delay" class="num">
          <?php if (($L['delay'] ?? null) === null): ?><?= $dash ?>
          <?php elseif ((int)$L['delay'] > 0): ?><span class="pill p-bad"><?= (int)$L['delay'] ?>d late</span>
          <?php else: ?><span class="pill p-ok">on time</span><?php endif; ?>
        </td>
        <td data-col="deps" class="num"><?= (int)$c['job_count'] ?: '<span class="muted">0</span>' ?></td>
        <?php if ($seeCost): ?><td data-col="cost" class="num"><?= ((float)($c['cost_incurred'] ?? 0))>0 ? fmoney($c['cost_incurred']) : $dash ?></td><?php endif; ?>
        <td data-col="status">
          <?php // Module 04 — the unified lifecycle status (over both status systems). ?>
          <?php unset($cLc); if (function_exists('call_status_label')): $cLc = call_status_label($c); ?>
            <span class="pill <?= e($cLc['tone']) ?>"><?= e($cLc['label']) ?></span><br>
          <?php endif; ?>
          <?php $lcKey = isset($cLc) ? $cLc['key'] : ''; ?>
          <?php if (!isset($cLc)): ?><span class="pill p-info"><?= e($prog) ?></span>
          <?php elseif (in_array($lcKey, ['CLOSED', 'CANCELLED', 'REJECTED'], true) || $prog === 'Cancelled' || $prog === 'Rejected'): ?>
          <?php elseif ($closed): ?><small style="color:var(--ok)">Closed · every job closed</small>
          <?php elseif ($needs): ?><small style="color:var(--warn);font-weight:600">No engineer yet</small>
          <?php else: ?><small class="muted">In progress</small><?php endif; ?>
        </td>
        <td data-col="actions" style="white-space:nowrap">
          <a class="btn small secondary" href="/call?id=<?= (int)$c['id'] ?>">Open</a>
          <?php if (is_coordinator_level() && (!function_exists('call_edit_scope_allows') || call_edit_scope_allows($c))): /* OK-07 — raising office only */ ?><a class="btn small" href="/call-edit?id=<?= (int)$c['id'] ?>">Edit</a><?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php endif; ?>
</div>
<?php if (($total ?? 0) > 0): $pg = (int)($page ?? 1); $pgs = (int)($pages ?? 1); $pp = (int)($per ?? 20);
      $pUrl = fn($n) => '/calls?' . http_build_query(array_merge($_GET, ['page' => $n])); ?>
<nav class="reg-pager" aria-label="Pages">
  <span>Showing <?= (int)(($pg - 1) * $pp + 1) ?>–<?= (int)min($total, $pg * $pp) ?> of <?= (int)$total ?> <?= e(Tlp('call')) ?></span>
  <?php if ($pgs > 1): ?><span class="reg-pg">
    <?php if ($pg > 1): ?><a class="btn small secondary" href="<?= e($pUrl($pg - 1)) ?>">‹ Previous</a><?php endif; ?>
    <span class="muted">Page <?= $pg ?> of <?= $pgs ?></span>
    <?php if ($pg < $pgs): ?><a class="btn small secondary" href="<?= e($pUrl($pg + 1)) ?>">Next ›</a><?php endif; ?>
  </span><?php endif; ?>
</nav>
<?php endif; ?>
