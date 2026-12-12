<?php
//  Cumulative inter-office credit dashboard and its full list (owner, 4 Dec 2026 — pictures
//  WVPui52t, answers 1 A · 2 A · 3 A). Needs: $period, $me, $drows, $card, $other, $dlist.
if (!isset($period, $drows)) return;
$cdBase = ['p' => $period['key']] + ($period['key'] === 'custom' ? ['from' => $_GET['from'] ?? '', 'to' => $_GET['to'] ?? ''] : [])
        + ((int)($_GET['office'] ?? 0) ? ['office' => (int)$_GET['office']] : []);
$cdUrl = function (array $extra = []) use ($cdBase) {
    $q = array_filter(array_merge($cdBase, $extra), fn($v) => $v !== '' && $v !== null && $v !== 0);
    return '/inter-office-credit?' . http_build_query($q);
};
$cdOffices = []; $offs = function_exists('scope_offices') ? scope_offices() : 'ALL';
foreach (ops_all("SELECT id, name FROM offices ORDER BY name") as $o) if ($offs === 'ALL' || in_array((int)$o['id'], array_map('intval', (array)$offs), true)) $cdOffices[(int)$o['id']] = $o['name'];
$cdMeName = $me === null ? 'the whole company' : implode(', ', array_map(fn($i) => $cdOffices[$i] ?? ('Office #' . $i), $me));
$cdPeriods = ['month' => 'This month', 'last' => 'Last month', 'fy' => 'This financial year', 'custom' => 'Custom'];
?>
<div class="panel cd-dash" id="dashboard">
  <form method="get" action="/inter-office-credit" class="cd-filters">
    <?php if ($dlist !== null): ?><input type="hidden" name="view" value="list"><input type="hidden" name="card" value="<?= e($card) ?>"><?php if ($other): ?><input type="hidden" name="other" value="<?= (int)$other ?>"><?php endif; ?><?php endif; ?>
    <div class="sp-seg" role="radiogroup" aria-label="Period">
      <?php foreach ($cdPeriods as $k => $v): ?><label><input type="radio" name="p" value="<?= e($k) ?>" <?= $period['key'] === $k ? 'checked' : '' ?> onchange="if(this.value!=='custom')this.form.submit()"><span><?= e($v) ?></span></label><?php endforeach; ?>
    </div>
    <span class="cd-custom"<?= $period['key'] === 'custom' ? '' : ' hidden' ?>><input class="form-control" type="date" name="from" value="<?= e($_GET['from'] ?? '') ?>" aria-label="From"> – <input class="form-control" type="date" name="to" value="<?= e($_GET['to'] ?? '') ?>" aria-label="To"> <button class="btn small" type="submit">Show</button></span>
    <?php if (count($cdOffices) > 1): ?>
      <select class="form-control" name="office" onchange="this.form.submit()" aria-label="Office"><option value=""><?= $offs === 'ALL' ? 'Whole company' : 'All my offices' ?></option>
        <?php foreach ($cdOffices as $id => $nm): ?><option value="<?= (int)$id ?>" <?= (int)($_GET['office'] ?? 0) === (int)$id ? 'selected' : '' ?>><?= e($nm) ?></option><?php endforeach; ?></select>
    <?php endif; ?>
    <span class="muted cd-note"><?= e($period['label']) ?> · <?= e($cdMeName) ?> · by the inspection dates</span>
  </form>

<?php if ($dlist === null): ?>
  <?php
    $cards = $me === null ? ['all' => ['info', 'Total credit', 'between all offices'], 'running' => ['info', 'Running', 'deputations still on'], 'pending' => ['bad', 'Not booked yet', 'completed, invoice not issued yet'],
                             'received' => ['ok', 'Booked', 'by itself, when the invoice was issued'], 'notagreed' => ['warn', 'Not agreed yet', 'proposed / countered']]
                          : ['receive' => ['ok', 'To receive', 'from other offices'], 'give' => ['bad', 'To give', 'to other offices'], 'running' => ['info', 'Running', 'deputations still on'],
                             'pending' => ['warn', 'Not booked yet', 'completed, invoice not issued yet'], 'notagreed' => ['warn', 'Not agreed yet', 'proposed / countered']];
  ?>
  <?php //  V70 (owner, 11 Dec 2026, DW-25 "₹9,000 expected on DEMO-C-201 … unable to find"): the expected
        //  credit was one small sentence and the tiles did not add up to the total. It is now its own
        //  tile, naming the work order(s), so Running + Not booked yet + Booked + Not agreed yet + Expected
        //  add up to the Total. Shown only when there is some.
    $ex = credit_dash_sum($drows, 'expected', $me);
    if ($ex['n']) {
        $exCodes = [];
        foreach ($drows as $r) if (credit_dash_match($r, 'expected', $me) && ($r['call_code'] ?? '') !== '') $exCodes[$r['call_code']] = true;
        $exCodes = array_keys($exCodes);
        $cards['expected'] = ['warn', 'Expected', $ex['n'] . ' ' . ($ex['n'] === 1 ? Tl('call') : Tlp('call')) . ' not allocated yet'
            . ($exCodes && count($exCodes) <= 2 ? ' (' . implode(', ', $exCodes) . ')' : '')];
    } ?>
  <div class="kpi-row cd-kpis">
    <?php foreach ($cards as $k => [$tone, $lab, $hint]): $sm = credit_dash_sum($drows, $k, $me); ?>
      <?php sxw_kpi($tone, 'rupee', 'cd-' . $k, $lab, fmoney($sm['amt']), $k === 'expected' ? $hint : $hint . ' · ' . $sm['n'] . ' ' . ($sm['n'] === 1 ? 'inspection' : 'inspections'), $cdUrl(['view' => 'list', 'card' => $k])); ?>
    <?php endforeach; ?>
  </div>

  <div class="cd-two">
    <div><h3 class="tab-sub">Month by month</h3>
      <?php $mon = credit_dash_months($drows, $me, $period['from'], $period['to']); $max = 0; foreach ($mon as $v) $max = max($max, array_sum($v)); ?>
      <?php if ($max <= 0): ?><p class="muted">No credit in this period.</p><?php else: ?>
      <div class="cd-bars" role="img" aria-label="Credit by month">
        <?php foreach ($mon as $ym => $v): $tot = array_sum($v); ?>
          <a class="cd-bar" href="<?= e($cdUrl(['view' => 'list', 'card' => 'all', 'month' => $ym])) ?>" title="<?= e(date('M Y', strtotime($ym . '-01')) . ': ' . fmoney($tot)) ?>">
            <span class="cd-stack" style="height:<?= $tot > 0 ? max(2, round($tot / $max * 100)) : 0 ?>%">
              <?php foreach (['expected', 'running', 'pending', 'received'] as $b) if ($v[$b] > 0): ?><i class="b-<?= e($b) ?>" style="flex:<?= round($v[$b], 2) ?>"></i><?php endif; ?>
            </span><em><?= e(date('M', strtotime($ym . '-01'))) ?></em></a>
        <?php endforeach; ?>
      </div>
      <div class="cd-lgd"><span><i class="b-received"></i>booked</span><span><i class="b-pending"></i>not booked yet</span><span><i class="b-running"></i>running</span><span><i class="b-expected"></i>expected</span></div>
      <p class="muted cd-note">Tap a month to open its list.</p>
      <?php endif; ?></div>
    <div><h3 class="tab-sub">By office</h3>
      <?php if ($me !== null): $byO = credit_dash_offices($drows, $me); ?>
        <?php if (!$byO): ?><p class="muted">No credit with another office in this period.</p><?php else: $tr = 0; $tg = 0; ?>
        <div class="dt-scroll"><table class="dt"><thead><tr><th><?= e(T('office')) ?></th><th class="num">We receive</th><th class="num">We give</th><th class="num">Net</th></tr></thead><tbody>
        <?php foreach ($byO as $o): $tr += $o['receive']; $tg += $o['give']; ?>
          <tr><td><?= e($o['name']) ?></td>
            <td class="num"><?= $o['receive'] > 0 ? '<a href="' . e($cdUrl(['view' => 'list', 'card' => 'receive', 'other' => $o['id']])) . '">' . e(fmoney($o['receive'])) . '</a>' : '<span class="muted">—</span>' ?></td>
            <td class="num"><?= $o['give'] > 0 ? '<a href="' . e($cdUrl(['view' => 'list', 'card' => 'give', 'other' => $o['id']])) . '">' . e(fmoney($o['give'])) . '</a>' : '<span class="muted">—</span>' ?></td>
            <td class="num"><b><?= ($o['net'] >= 0 ? '+' : '−') . e(fmoney(abs($o['net']))) ?></b></td></tr>
        <?php endforeach; ?></tbody>
        <tfoot><tr><th>Total</th><th class="num"><?= e(fmoney($tr)) ?></th><th class="num"><?= e(fmoney($tg)) ?></th><th class="num"><?= ($tr - $tg >= 0 ? '+' : '−') . e(fmoney(abs($tr - $tg))) ?></th></tr></tfoot></table></div>
        <?php endif; ?>
      <?php else: ?>
        <p class="muted">Pick an <?= e(Tl('office')) ?> above to see what it receives, gives and its net with each other <?= e(Tl('office')) ?>. The table of every pair is below.</p>
      <?php endif; ?></div>
  </div>
<?php else: ?>
  <?php $tot = 0; $days = 0; foreach ($dlist as $r) { $tot += $r['credit_in']; $days += $r['days_in']; }
        $title = (CREDIT_DASH_CARDS[$card] ?? 'All credit') . ($other ? ' · ' . credit_office_name($other) : '') . (preg_match('/^\d{4}-\d{2}$/', (string)($_GET['month'] ?? '')) ? '' : ''); ?>
  <p style="margin:6px 0"><a href="<?= e($cdUrl()) ?>">← Dashboard</a></p>
  <div class="cd-lhead"><h3 class="tab-sub" style="margin:0"><?= e($title) ?> · <?= e($period['label']) ?> · <?= count($dlist) ?> <?= count($dlist) === 1 ? 'inspection' : 'inspections' ?> · <?= e(fmoney($tot)) ?></h3>
    <span class="cd-dl"><a class="btn small secondary" href="<?= e($cdUrl(['view' => 'list', 'card' => $card, 'other' => $other, 'month' => $_GET['month'] ?? '', 'q' => $_GET['q'] ?? '', 'st' => $_GET['st'] ?? '', 'export' => 'xlsx'])) ?>">⬇ Download Excel</a></span></div>
  <form method="get" action="/inter-office-credit" class="cd-filters">
    <?php foreach (array_merge($cdBase, ['view' => 'list', 'card' => $card, 'month' => $_GET['month'] ?? '', 'other' => $other ?: '']) as $k => $v) if ($v !== '' && $v !== null): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e((string)$v) ?>"><?php endif; ?>
    <select class="form-control" name="st" onchange="this.form.submit()" aria-label="Status"><option value="">Status: all</option>
      <?php foreach (['running' => 'Running', 'pending' => 'Not booked yet', 'received' => 'Booked', 'expected' => 'Expected'] as $k => $v): ?><option value="<?= e($k) ?>" <?= ($_GET['st'] ?? '') === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select>
    <input class="form-control" type="search" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Search <?= e(Tl('call')) ?>, <?= e(Tl('client')) ?>, <?= e(Tl('vendor')) ?>, <?= e(Tl('engineer')) ?>" aria-label="Search">
    <div class="sp-seg" role="radiogroup" aria-label="Rows"><label><input type="radio" name="by" value="" <?= ($_GET['by'] ?? '') !== 'call' ? 'checked' : '' ?> onchange="this.form.submit()"><span>One row per <?= e(Tl('job')) ?></span></label><label><input type="radio" name="by" value="call" <?= ($_GET['by'] ?? '') === 'call' ? 'checked' : '' ?> onchange="this.form.submit()"><span>One row per <?= e(Tl('call')) ?></span></label></div>
    <button class="btn small" type="submit">Search</button>
  </form>
  <?php
    //  One row per call: the call's deputations added up.
    $shown = $dlist;
    if (($_GET['by'] ?? '') === 'call') {
        $g = [];
        foreach ($dlist as $r) { $k = $r['call_id'];
            if (!isset($g[$k])) { $g[$k] = $r; $g[$k]['job_code'] = $r['job_code'] ?: ''; $g[$k]['n_jobs'] = 0; }
            else { $g[$k]['credit_in'] += $r['credit_in']; $g[$k]['credit_total'] += $r['credit_total']; $g[$k]['days_in'] += $r['days_in'];
                   $g[$k]['first'] = min($g[$k]['first'], $r['first']); $g[$k]['last'] = max($g[$k]['last'], $r['last']);
                   if ($g[$k]['bucket'] !== $r['bucket']) $g[$k]['bucket'] = 'mixed'; }
            $g[$k]['n_jobs'] += $r['kind'] === 'job' ? 1 : 0; }
        $shown = array_values($g);
    }
  ?>
  <?php if (!$shown): ?><p class="muted">Nothing here for this period.</p><?php else: ?>
  <div class="dt-scroll"><table class="dt cd-list"><thead><tr><th><?= e(T('call')) ?></th><th><?= e(T('job')) ?></th><th><?= e(T('client')) ?> · <?= e(Tl('vendor')) ?> / site</th><th>Gives → receives</th><th>Dates</th><th class="num">Days</th><th class="num">Rate</th><th class="num">Credit</th><th>Agreement</th><th>Status</th><th>Booked · invoice</th></tr></thead><tbody>
  <?php foreach ($shown as $r): $canJob = $r['kind'] === 'job' && scope_allows($r['exe']); ?>
    <tr><td><a href="/call?id=<?= (int)$r['call_id'] ?>#credit"><?= e($r['call_code']) ?></a></td>
      <td><?= isset($r['n_jobs']) ? ((int)$r['n_jobs'] . ' ' . e(Tlp('job'))) : ($r['kind'] === 'job' ? ($canJob ? '<a href="/job?id=' . (int)$r['id'] . '">' . e($r['job_code']) . '</a>' : e($r['job_code'])) : '<span class="muted">not allocated yet</span>') ?>
        <?php if ($r['engineer'] !== '' && !isset($r['n_jobs'])): ?><br><span class="muted"><?= e($r['engineer']) ?></span><?php endif; ?></td>
      <td><?= e($r['client']) ?><br><span class="muted"><?= e($r['vendor']) ?></span></td>
      <td><?= e($r['hold_name']) ?> → <?= e($r['exe_name']) ?></td>
      <td><?= e(fdate($r['first'])) ?><?= $r['last'] !== $r['first'] ? ' – ' . e(fdate($r['last'])) : '' ?></td>
      <td class="num"><?= (int)$r['days_in'] ?><?= !isset($r['n_jobs']) && $r['days_in'] !== $r['days_all'] ? ' <span class="muted">of ' . (int)$r['days_all'] . '</span>' : '' ?></td>
      <td class="num"><?= $r['rate'] > 0 ? e(fmoney($r['rate'])) : '<span class="muted">—</span>' ?></td>
      <td class="num"><b><?= e(fmoney($r['credit_in'])) ?></b><?= abs($r['credit_in'] - $r['credit_total']) > 0.5 ? '<br><span class="muted">of ' . e(fmoney($r['credit_total'])) . '</span>' : '' ?>
        <?php if (!empty($r['att']) && !isset($r['n_jobs'])): // OA-05: man-month credit by attendance, month by month ?>
          <div class="cd-att" style="text-align:left;font-size:12px;margin-top:4px"><?php foreach ($r['att'] as $al): ?><div class="muted" style="white-space:nowrap">📅 <?= e($al) ?></div><?php endforeach; ?>
          <?php $bk = (float)($r['booked']['booked'] ?? 0); if ($bk > 0 && $r['att_value'] !== null && abs($bk - $r['att_value']) > 0.5): ?>
            <div class="pill p-warn" style="white-space:normal;margin-top:3px">Attendance now gives <?= e(fmoney($r['att_value'])) ?>; <?= e(fmoney($bk)) ?> is booked (difference <?= e(fmoney(abs($bk - $r['att_value']))) ?>). A Master Admin adjusts a booked credit with a reason.</div>
          <?php endif; ?></div>
        <?php endif; ?></td>
      <td><span class="pill <?= $r['agreed'] ? 'p-ok' : 'p-warn' ?>"><?= $r['agreed'] ? 'Agreed' : e(ucfirst(strtolower((string)($r['credit_status'] ?: 'Proposed')))) ?></span></td>
      <td><span class="pill <?= ['running' => 'p-info', 'pending' => 'p-warn', 'received' => 'p-ok', 'expected' => 'p-mut', 'mixed' => 'p-mut'][$r['bucket']] ?? 'p-mut' ?>"><?= e($r['bucket'] === 'mixed' ? 'Mixed' : credit_dash_status_word($r['bucket'])) ?></span></td>
      <td><?= isset($r['n_jobs']) ? '<span class="muted">open the ' . e(Tl('call')) . '</span>' : (function_exists('ioc_booked_cell') ? ioc_booked_cell($r['booked'] ?? null) : '') ?></td></tr>
  <?php endforeach; ?></tbody>
  <tfoot><tr><th colspan="5">Total · <?= count($shown) ?></th><th class="num"><?= (int)$days ?></th><th></th><th class="num"><?= e(fmoney($tot)) ?></th><th colspan="3"></th></tr></tfoot></table></div>
  <p class="muted cd-note">Credit in the period = the deputation's credit shared over its inspection dates; "of …" is its whole credit. “Booked · invoice” is what was booked by itself when that invoice was issued (on the invoice date). A man-month credit that follows attendance shows each month's days attended (Settings → What a man-month means). The Excel has the same rows plus the <?= e(Tl('engineer')) ?> and the invoice number.</p>
  <?php endif; ?>
<?php endif; ?>
</div>
<script>(function(){var f=document.querySelector('.cd-dash .cd-filters');if(!f)return;f.querySelectorAll('input[name=p]').forEach(function(r){r.addEventListener('change',function(){var c=f.querySelector('.cd-custom');if(c)c.hidden=r.value!=='custom';});});})();</script>
