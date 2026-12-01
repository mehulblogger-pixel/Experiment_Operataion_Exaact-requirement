<?php
  $today = date('Y-m-d');
  $nSched = 0; $nOverdue = 0; $nClosed = 0;
  foreach ($rows as $c) {
    // Stage 1 B1: the chips read the SAME flags the Operations-home cards count
    // (lib/opskpi.php) — "No engineer yet" and "Work orders overdue" — so a chip,
    // a card and the filtered register can never disagree. A cancelled or rejected
    // work order is neither closed nor waiting (B2).
    $pl = function_exists('opk_progress_label') ? opk_progress_label($c) : '';
    if ($pl === 'Closed') $nClosed++;
    if (isset($c['opk_no_engineer']) ? (int)$c['opk_no_engineer'] === 1 : $pl === 'No engineer yet') $nSched++;
    if ((int)($c['opk_wo_overdue'] ?? 0) === 1) $nOverdue++;
  }
  $fKpi = $fKpi ?? '';
?>
<?php $fContract = $fContract ?? ''; $fQuote = $fQuote ?? 0; $filtered = ($fContract !== '' || $fQuote || $fKpi !== ''); ?>
<?php // Commercial columns are permission-gated: credit follows data.credit, the
      //  cost figure follows the profitability/salary permission. Operational staff
      //  without them (e.g. an assistant manager) see the register without these.
      $seeCredit = can('data.credit') || is_master();
      $seeCost   = can('data.profitability') || (function_exists('can_see_salary') && can_see_salary()) || is_master(); ?>
<div class="master-head">
  <div><h1><?= e(T_REG('call')) ?></h1>
  <?php if ($fKpi !== ''): ?>
    <p class="sub" style="margin:2px 0 0">Showing: <b><?= e(opk_label($fKpi)) ?></b> — <?= e(opk_hint($fKpi)) ?>.
      <a href="/calls" style="margin-left:6px">Clear filter →</a></p>
  <?php elseif ($filtered): ?>
    <p class="sub" style="margin:2px 0 0">Showing every <?= e(Tl('call')) ?> under
      <?= $fContract !== '' ? 'contract <b>' . e($fContract) . '</b>' : (e(Tl('quote')) . ' #' . (int)$fQuote) ?>.
      <a href="/calls" style="margin-left:6px">Clear filter →</a></p>
  <?php else: ?>
  <p class="sub" style="margin:2px 0 0">Every <?= e(Tl('call')) ?> received from <?= e(Tlp('client')) ?>. Tap a chip to filter; rows tinted red are running late. More columns are under <b>Columns</b>.</p>
  <?php endif; ?></div>
  <div style="display:flex;gap:8px">
    <a class="btn secondary" href="/calls?<?= e(http_build_query(array_merge($_GET, ['export'=>'csv']))) ?>">⬇ CSV</a>
    <?php if (is_coordinator_level()): ?><a class="btn fab-new" href="/call-new">➕ <?= e(ucfirst(T_NEW('call'))) ?></a><?php endif; ?>
  </div>
</div>

<div class="chip-row calls-chips">
  <span class="ct">Showing <b><?= count($rows) ?></b></span>
  <?php // Owner, 29 Nov 2026 — the chips filter the register (the same filters the
        //  Operations-home cards open), so a number is one tap from its rows. ?>
  <a class="ct" href="/calls?f=no_engineer" style="text-decoration:none"><span class="dot dot-warn"></span><?= $nSched ?> no engineer yet</a>
  <?php if ($nOverdue): ?><a class="ct" href="/calls?f=wo_overdue" style="text-decoration:none"><span class="dot dot-bad"></span><?= $nOverdue ?> overdue</a><?php endif; ?>
  <a class="ct" href="/calls?f=closed" style="text-decoration:none"><span class="dot dot-ok"></span><?= $nClosed ?> closed</a>
</div>

<form method="get" action="/calls" class="filter-bar calls-filter">
  <input class="form-control" type="text" name="q" value="<?= e($q) ?>" placeholder="🔍 Search code, client or vendor…">
  <input class="form-control" type="number" name="mincost" value="<?= e($minCost ?? '') ?>" placeholder="Min cost <?= e(cur_sym()) ?>" style="max-width:140px">
  <button class="btn secondary" type="submit">Search</button>
  <?php if ($q || ($minCost ?? '') !== ''): ?><a class="btn secondary" href="/calls">Clear</a><?php endif; ?>
</form>

<?php // Owner, 29 Nov 2026 — eight main columns; every other column is one tick
      //  away under Columns, remembered per person (the shared register's
      //  preference store and /dt-columns). The CSV keeps every column. ?>
<?php $colDefs = ['call' => ucfirst(Tl('call')), 'client' => T('client'), 'vendor' => T('vendor') . ' / site', 'work' => 'Work (' . T('sbu') . ' · activity)',
                  'reporting' => 'Reporting', 'exec' => 'Executing ' . T('office'), 'credit' => 'Credit to give', 'coord' => 'Coordinator',
                  'engineer' => T('engineer'), 'received' => 'Received', 'forwarded' => 'Forwarded', 'allocated' => 'Allocated',
                  'required' => 'Required by', 'engagement' => 'Engagement', 'ends' => 'Ends', 'scheduled' => 'Scheduled',
                  'lead' => 'Lead (days)', 'delay' => 'Delay', 'deps' => TP('job'), 'cost' => 'Cost', 'status' => 'Status'];
      if (!$seeCredit) unset($colDefs['credit']);
      if (!$seeCost) unset($colDefs['cost']);
      $colMain = ['call', 'client', 'vendor', 'work', 'engineer', 'required', 'status'];
      $colPick = function_exists('dt_pref_get') ? trim((string)dt_pref_get('dt.calls.cols', '')) : '';
      $colVis = $colPick !== '' ? array_values(array_intersect(array_map('trim', explode(',', $colPick)), array_keys($colDefs))) : $colMain;
      if (!in_array('call', $colVis, true)) array_unshift($colVis, 'call');
      $colHide = array_diff(array_keys($colDefs), $colVis); ?>
<?php if ($colHide): ?><style><?php foreach ($colHide as $hk): ?>#calltbl [data-col="<?= e($hk) ?>"]{display:none!important}<?php endforeach; ?></style><?php endif; ?>
<div style="display:flex;justify-content:flex-end;margin:0 0 8px">
  <details class="dt-cols more-menu">
    <summary class="btn secondary">▦ Columns (<?= count($colVis) ?> of <?= count($colDefs) ?>)</summary>
    <form method="post" action="/dt-columns" class="more-list" style="min-width:260px;max-height:420px;overflow:auto">
      <input type="hidden" name="key" value="calls">
      <input type="hidden" name="back" value="<?= e($_SERVER['REQUEST_URI'] ?? '/calls') ?>">
      <?php foreach ($colDefs as $ck => $cl): ?>
        <label class="chk" style="padding:3px 4px"><input type="checkbox" name="cols[]" value="<?= e($ck) ?>" <?= in_array($ck, $colVis, true) ? 'checked' : '' ?> <?= $ck === 'call' ? 'disabled' : '' ?>> <?= e($cl) ?></label>
      <?php endforeach; ?>
      <input type="hidden" name="cols[]" value="call">
      <div style="display:flex;gap:6px;margin-top:6px"><button class="btn small" type="submit">Apply</button>
        <button class="btn small secondary" type="submit" form="calls_cols_reset">Main <?= count($colMain) + 1 ?> only</button></div>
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
      <p class="muted" style="margin:8px 0 0">No calls yet. <?php if (is_coordinator_level()): ?><a href="/call-new">Create the first call</a>.<?php endif; ?></p></div>
  <?php else: ?>
  <div class="tbl-scroll" style="overflow-x:auto">
  <table class="dt" id="calltbl">
    <thead><tr>
      <th data-col="call"><?= e(ucfirst(Tl('call'))) ?></th><th data-col="client"><?= e(T('client')) ?></th><th data-col="vendor"><?= e(T('vendor')) ?> / site</th>
      <th data-col="work">Work <span class="muted" style="font-weight:400">(<?= e(T('sbu')) ?> · activity)</span></th><th data-col="reporting">Reporting</th>
      <th data-col="exec">Executing <?= e(T('office')) ?></th><?php if ($seeCredit): ?><th data-col="credit" class="num">Credit to give</th><?php endif; ?>
      <th data-col="coord">Coordinator</th><th data-col="engineer"><?= e(T('engineer')) ?></th>
      <th data-col="received">Received</th><th data-col="forwarded">Forwarded</th><th data-col="allocated">Allocated</th>
      <th data-col="required">Required by</th><th data-col="engagement">Engagement</th><th data-col="ends">Ends</th><th data-col="scheduled">Scheduled</th>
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
    ?>
      <tr<?= !empty($L['late']) ? ' style="background:color-mix(in srgb,var(--bad) 5%,transparent)"' : '' ?>>
        <td data-col="call"><a href="/call?id=<?= (int)$c['id'] ?>"><b><?= e($c['call_code']) ?></b></a>
            <?php if (!empty($c['folder_link'])): ?><a href="<?= e($c['folder_link']) ?>" target="_blank" rel="noopener" title="Shared folder">🔗</a><?php endif; ?>
            <?php if (trim((string)($c['client_call_ref'] ?? '')) !== '' || trim((string)($c['supply_po_ref'] ?? '')) !== ''): ?>
              <br><small class="muted"><?= trim((string)($c['client_call_ref'] ?? '')) !== '' ? 'Client no. ' . e($c['client_call_ref']) : '' ?><?= trim((string)($c['client_call_ref'] ?? '')) !== '' && trim((string)($c['supply_po_ref'] ?? '')) !== '' ? ' · ' : '' ?><?= trim((string)($c['supply_po_ref'] ?? '')) !== '' ? 'PO ' . e($c['supply_po_ref']) : '' ?></small>
            <?php endif; ?></td>
        <td data-col="client"><?= e($c['client_disp'] ?: $c['client_name'] ?: '—') ?>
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
                 : '<span class="pill p-warn">not allocated' . (isset($L['unallocated_days']) && $L['unallocated_days'] !== null ? ' · ' . (int)$L['unallocated_days'] . 'd' : '') . '</span>'; ?></td>
        <td data-col="received"><?= $c['call_received_date'] ? e(fdate($c['call_received_date'])) : $dash ?></td>
        <td data-col="forwarded"><?= !empty($c['forwarded_at']) ? e(fdate(substr((string)$c['forwarded_at'],0,10))) : $dash ?></td>
        <td data-col="allocated"><?= !empty($c['allocated_at']) ? e(fdate(substr((string)$c['allocated_at'],0,10))) : $dash ?></td>
        <td data-col="required"><?= $req ? ($reqOverdue ? '<span class="down" style="font-weight:700">'.e(fdate($req)).'</span>' : e(fdate($req))) : $dash ?></td>
        <?php // §when — what was actually asked for, and the day it finishes.
              // A single-day call says so in one word; a continuous run says how
              // many days; the end date is worked out over Sundays and this
              // branch's public holidays rather than guessed. ?>
        <?php $sr = sched_resolve($c, $c['executing_office_id'] ?? null); ?>
        <td data-col="engagement"><span class="pill p-info"><?= e($sr['label']) ?></span>
            <?php if ($sr['count'] > 1): ?><div class="muted" style="font-size:11px"><?= (int)$sr['count'] ?> day(s)</div><?php endif; ?></td>
        <td data-col="ends"><?= $sr['end'] && $sr['count'] > 1 ? e(fdate($sr['end'])) : $dash ?></td>
        <td data-col="scheduled"><?= !empty($c['sched_date']) ? e(fdate($c['sched_date'])) : $dash ?></td>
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
          <?php elseif ($needs): ?><small style="color:var(--warn,#b45309);font-weight:600">No engineer yet</small>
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
