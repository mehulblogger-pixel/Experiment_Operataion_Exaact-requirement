<?php
$ym    = sprintf('%04d-%02d', $yr, $mon);
$mName = date('F Y', mktime(0, 0, 0, $mon, 1, $yr));
$money = function ($v) { return ($v < 0 ? '−₹' : '₹') . nf(abs((float)$v), 0); };
$pill  = function ($v) { return $v > 0 ? 'p-ok' : ($v < 0 ? 'p-bad' : 'p-mut'); };
?>
<div class="master-head">
  <div><h1><?= e(T('sbu')) ?> profit &amp; loss <span class="muted" style="font-weight:500">· <?= e($spanLabel) ?></span></h1>
    <p class="sub">What each <?= e(Tl('sbu')) ?> did, what it billed, what it cost to run, and what is left.</p></div>
  <div style="display:flex;gap:6px;flex-wrap:wrap">
    <a class="btn ghost" href="/mis?fy=<?= e(fy_of($ym . '-01')) ?>&amp;m=<?= e($ym) ?>&amp;office=<?= (int)$sel ?>">Management dashboard</a>
    <a class="btn ghost" href="/cost-run?office=<?= (int)$sel ?>&amp;m=<?= e($ym) ?>">Month-end run</a>
    <a class="btn ghost" href="/office-finance?tab=actual&amp;office=<?= (int)$sel ?>&amp;m=<?= e($ym) ?>">Enter <?= e(Tl('office')) ?> costs</a>
  </div>
</div>

<div class="panel">
  <form method="get" action="/sbu-pl" class="inline-add" style="align-items:flex-end;flex-wrap:wrap">
    <div class="ff"><label><?= e(T('office')) ?></label>
      <select class="form-control searchable" name="office" onchange="this.form.submit()">
        <?php foreach ($offices as $o): ?>
          <option value="<?= (int)$o['id'] ?>"<?= (int)$o['id'] === (int)$sel ? ' selected' : '' ?>><?= e($o['name']) ?> (<?= e($o['code']) ?>)</option>
        <?php endforeach; ?>
      </select></div>
    <?php // A month at a time is no use for the question people actually ask —
          // how is the year going. All four read the same stored figures. Only the boxes the
          // chosen period needs are shown (owner, 10 Dec 2026: fewer boxes, no confusion). ?>
    <div class="ff"><label>Show</label>
      <select class="form-control" name="span" onchange="this.form.submit()">
        <option value="month"<?= $span === 'month' ? ' selected' : '' ?>>One month</option>
        <option value="ytd"<?= $span === 'ytd' ? ' selected' : '' ?>>Financial year to date</option>
        <option value="fy"<?= $span === 'fy' ? ' selected' : '' ?>>Whole financial year</option>
        <option value="all"<?= $span === 'all' ? ' selected' : '' ?>>All periods</option>
      </select></div>
    <?php if ($span === 'month' || $span === 'ytd'): ?>
    <div class="ff"><label><?= $span === 'ytd' ? 'Up to the month' : 'Month' ?></label>
      <input class="form-control" type="month" name="m" value="<?= e($ym) ?>" onchange="this.form.submit()"></div>
    <?php endif; ?>
    <?php if ($span === 'fy' || $span === 'ytd'): ?>
    <div class="ff"><label>Financial year</label>
      <select class="form-control" name="fy" onchange="this.form.submit()">
        <?php foreach ($fyOpts as $o): ?><option value="<?= e($o) ?>"<?= $fy === $o ? ' selected' : '' ?>>FY <?= e($o) ?></option><?php endforeach; ?>
      </select></div>
    <?php endif; ?>
    <noscript><button class="btn ghost" type="submit">Show</button></noscript>
  </form>
  <?php if (!empty($autoSpan)): ?>
    <p class="muted" style="margin-top:6px">Opened on the financial year to date because <?= e($mName) ?> has not been
      calculated on the month-end run yet. Pick <strong>One month</strong> to see <?= e($mName) ?> alone.</p>
  <?php elseif ($span !== 'month'): ?>
    <p class="muted" style="margin-top:6px"><?= (int)$monthCount ?> month(s) added together;
      <?= (int)$storedMonths ?> of them have been calculated on the month-end run.
      <?php if ($storedMonths < $monthCount): ?><strong>The months that have not been run contribute work done but no cost</strong>, so the margin reads high until they are.<?php endif; ?></p>
  <?php endif; ?>
</div>

<?php if (!$stored): ?>
  <div class="msg-warning"><strong><?= e($spanLabel) ?> has not been calculated yet.</strong>
    Costs are only shared out across <?= e(Tlp('sbu')) ?> when the month-end run has been stored.
    <a href="/cost-run?office=<?= (int)$sel ?>&amp;m=<?= e($ym) ?>">Open the month-end run</a> — you can look at it
    before storing anything. Work done below is shown now; the cost columns stay empty until then.</div>
<?php endif; ?>

<div class="kpi-row">
  <div class="kpi" title="The fee for the work done in this period. A job running across months is split by its calendar days. Profit is worked out on this."><span class="k-lab">Work done</span><span class="k-val"><?= $money($tot['revenue']) ?></span>
    <span class="k-sub">what profit is worked out on</span></div>
  <div class="kpi" title="Invoices issued with an invoice date in this period, before GST, less credit notes."><span class="k-lab">Billed (invoices)</span><span class="k-val"><?= $money($billed ?? 0) ?></span>
    <span class="k-sub">invoices dated in this period, before GST</span></div>
  <div class="kpi" title="Work done up to the end of this period that has not been invoiced yet, job by job."><span class="k-lab">Work done, not yet billed</span><span class="k-val"><?= $money($notBilled['amount'] ?? 0) ?></span>
    <span class="k-sub"><?= !empty($notBilled['jobs']) ? (int)$notBilled['jobs'] . ' ' . ((int)$notBilled['jobs'] === 1 ? 'job' : 'jobs') . ' to invoice' : 'nothing waiting to be invoiced' ?></span></div>
  <div class="kpi"><span class="k-lab">Cost allocated</span><span class="k-val"><?= $money($tot['cost']) ?></span></div>
  <div class="kpi"><span class="k-lab"><?= e(TH('office')) ?> profit</span>
    <span class="k-val"><?= $money($tot['revenue'] - $tot['cost']) ?></span></div>
  <div class="kpi"><span class="k-lab">Margin</span>
    <span class="k-val"><?= $tot['revenue'] > 0 ? round(($tot['revenue'] - $tot['cost']) / $tot['revenue'] * 100, 1) . '%' : '—' ?></span></div>
</div>

<div class="panel">
  <h3 class="tab-sub">By <?= e(Tl('sbu')) ?></h3>
  <div class="tbl-scroll" style="overflow-x:auto">
  <table class="grid">
    <tr><th><?= e(T('sbu')) ?></th><th style="text-align:right">Work done</th>
        <th style="text-align:right">Engineers</th><th style="text-align:right">Other salary</th>
        <th style="text-align:right">Sub-contractor</th>
        <th style="text-align:right"><?= e(TH('office')) ?> costs</th>
        <th style="text-align:right">Total cost</th><th style="text-align:right">Profit</th><th style="width:90px">Margin</th></tr>
    <?php foreach ($rows as $sbu => $r): $p = $r['revenue'] - $r['cost']; ?>
    <tr>
      <td><strong><?= e($sbuLabels[$sbu] ?? $sbu) ?></strong></td>
      <td style="text-align:right"><?= $money($r['revenue']) ?></td>
      <td style="text-align:right"><?= $money($r['engineers']) ?></td>
      <td style="text-align:right"><?= $money($r['staff']) ?></td>
      <td style="text-align:right"><?= $money($r['subcon'] ?? 0) ?></td>
      <td style="text-align:right"><?= $money($r['office']) ?></td>
      <td style="text-align:right"><?= $money($r['cost']) ?></td>
      <td style="text-align:right"><strong><?= $money($p) ?></strong></td>
      <td><span class="pill <?= $pill($p) ?>"><?= $r['revenue'] > 0 ? round($p / $r['revenue'] * 100, 1) . '%' : '—' ?></span></td>
    </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="9">Nothing billed and nothing costed in <?= e($spanLabel) ?>.</td></tr><?php endif; ?>
  </table>
  </div>
  <p class="muted" style="margin-top:8px">A <?= e(Tl('sbu')) ?> can show a loss while the branch as a whole is profitable — that is the point of the split. Work done counts a <?= e(Tl('job')) ?> in the month its inspection finished; a <?= e(Tl('job')) ?> running across months is split by its calendar days in each month (from <?= e(date('j M Y', strtotime(work_spread_from()))) ?>). Billed counts only invoices issued, by invoice date.</p>
</div>

<?php // Phase 2 §28 Option 3 — reconcile the two profit bases this screen sits between. No number
      // above or below changes; this only shows both, side by side, and the gap between them.
      if (!empty($jobBasis) || !empty($rows)):
        $keys = array_unique(array_merge(array_keys($rows ?: []), array_keys($jobBasis ?: [])));
        $rP = 0; $jP = 0;
      ?>
<details class="panel fold">
  <summary><strong>Why this profit differs from "Profit by work order"</strong> <span class="sub">— for your accountant; no figure changes</span></summary>
  <p class="muted" style="margin:8px 0;font-size:12.5px">
    This page counts <strong>everything the <?= e(Tl('office')) ?> spent</strong> in the period — salaries for days with no
    <?= e(Tl('job')) ?>, rent and other overheads included. <a href="/call-profit">Profit by work order</a> and the
    <a href="/mis">Management dashboard</a> count only the cost each <?= e(Tl('job')) ?> carried. Both are right; the
    difference below is the <?= e(Tl('office')) ?> cost that no <?= e(Tl('job')) ?> carried — mostly idle or unbilled days.
  </p>
  <div class="tbl-scroll" style="overflow-x:auto">
  <table class="grid">
    <tr><th><?= e(T('sbu')) ?></th>
        <th style="text-align:right">Profit on this page</th>
        <th style="text-align:right">Profit by work order</th>
        <th style="text-align:right">Difference</th></tr>
    <?php foreach ($keys as $s):
        $rp = isset($rows[$s]) ? (float)$rows[$s]['revenue'] - (float)$rows[$s]['cost'] : 0.0;
        $jp = isset($jobBasis[$s]) ? (float)$jobBasis[$s]['profit'] : 0.0;
        $rP += $rp; $jP += $jp; $g = $rp - $jp; ?>
    <tr>
      <td><strong><?= e($sbuLabels[$s] ?? ($s === '' ? 'No ' . Tl('sbu') : $s)) ?></strong></td>
      <td style="text-align:right"><?= $money($rp) ?></td>
      <td style="text-align:right"><?= $money($jp) ?></td>
      <td style="text-align:right" class="muted"><?= $money($g) ?></td>
    </tr>
    <?php endforeach; ?>
    <tr style="border-top:2px solid var(--line)">
      <td><strong>Total</strong></td>
      <td style="text-align:right"><strong><?= $money($rP) ?></strong></td>
      <td style="text-align:right"><strong><?= $money($jP) ?></strong></td>
      <td style="text-align:right"><strong><?= $money($rP - $jP) ?></strong></td>
    </tr>
  </table>
  </div>
  <p class="muted" style="margin-top:8px;font-size:12px">A large difference means many paid days carried no
    <?= e(Tl('job')) ?> — a sign to look at how busy the team is, not a mistake in the figures.</p>
</details>
<?php endif; ?>

<div class="panel">
  <h3 class="tab-sub">By activity code</h3>
  <div class="tbl-scroll" style="overflow-x:auto">
  <table class="grid">
    <tr><th>Activity</th><th><?= e(T('sbu')) ?></th><th style="text-align:right">Work done</th>
        <th style="text-align:right">Cost booked directly</th><th style="text-align:right">Profit</th></tr>
    <?php foreach ($byActivity as $key => $a): $p = $a['revenue'] - $a['cost']; ?>
    <tr>
      <td><strong><?= e($a['label']) ?></strong></td>
      <td class="muted"><?= e($sbuLabels[$a['sbu']] ?? $a['sbu']) ?></td>
      <td style="text-align:right"><?= $money($a['revenue']) ?></td>
      <td style="text-align:right"><?= $money($a['cost']) ?></td>
      <td style="text-align:right"><strong><?= $money($p) ?></strong></td>
    </tr>
    <?php endforeach; ?>
    <?php if (!$byActivity): ?><tr><td colspan="5">No activity code carried any work in <?= e($spanLabel) ?>.</td></tr><?php endif; ?>
  </table>
  </div>
  <p class="muted" style="margin-top:8px">Only the cost that names an activity code appears here — an engineer's days on that work. Shared costs stop at the <?= e(Tl('sbu')) ?> line and are not pushed down onto activity codes or <?= e(T_no('boss', true)) ?>.</p>
</div>

<div class="panel">
  <h3 class="tab-sub">By <?= e(T_no('boss')) ?> <span class="muted">— what each order directly caused</span></h3>
  <div class="tbl-scroll" style="overflow-x:auto">
  <table class="grid">
    <tr><th><?= e(T('boss')) ?></th><th><?= e(T('client')) ?></th><th><?= e(T('sbu')) ?></th>
        <th style="text-align:right">Work done</th><th style="text-align:right">Engineer time</th>
        <th style="text-align:right">Expenses</th><th style="text-align:right">Sub-con</th>
        <th style="text-align:right">Profit</th><th style="width:90px">Margin</th></tr>
    <?php foreach ($byBoss as $b): $p = $b['revenue'] - $b['labour'] - $b['expenses'] - $b['subcon']; ?>
    <tr>
      <td><strong><?= e($b['boss_number']) ?></strong></td>
      <td class="muted"><?= e($b['client']) ?></td>
      <td class="muted"><?= e($sbuLabels[$b['sbu']] ?? $b['sbu']) ?></td>
      <td style="text-align:right"><?= $money($b['revenue']) ?></td>
      <td style="text-align:right"><?= $money($b['labour']) ?></td>
      <td style="text-align:right"><?= $money($b['expenses']) ?></td>
      <td style="text-align:right"><?= $money($b['subcon']) ?></td>
      <td style="text-align:right"><strong><?= $money($p) ?></strong></td>
      <td><span class="pill <?= $pill($p) ?>"><?= $b['revenue'] > 0 ? round($p / $b['revenue'] * 100, 1) . '%' : '—' ?></span></td>
    </tr>
    <?php endforeach; ?>
    <?php if (!$byBoss): ?><tr><td colspan="9">No <?= e(T_no('boss')) ?> was worked in <?= e($spanLabel) ?>.</td></tr><?php endif; ?>
  </table>
  </div>
  <p class="muted" style="margin-top:8px"><?= e($basisText) ?>
    An order is judged on what it directly caused — no share of the branch manager or the rent is pushed onto it.
    Those sit at the <?= e(Tl('sbu')) ?> line above, which is where you see whether the branch as a whole is ahead.</p>
</div>
