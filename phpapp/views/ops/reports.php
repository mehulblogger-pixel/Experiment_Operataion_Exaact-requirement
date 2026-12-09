<h1>Dashboards</h1>
<p class="sub">Live figures within your access. <?= role_label() ?> · scope applied automatically.</p>

<?= function_exists('ops_render_pending_tasks') ? ops_render_pending_tasks() : '' ?>

<style>
  .filter-bar{background:var(--card);border:1px solid var(--line);border-radius:var(--radius);
    box-shadow:var(--shadow-sm);padding:12px 14px;position:sticky;top:56px;z-index:20}
  /* Owner, 9 Dec 2026: on a phone the 8 filters filled the screen and stayed pinned over the figures.
     Laptop: unchanged (one pinned row). Phone: one line "Filters · FY 2026-27 · N on" that opens the list,
     and it scrolls away with the page instead of covering it. */
  #rf .rf-head{display:none}
  #rf .rf-fields{display:contents}
  @media (max-width:720px){
    #rf.filter-bar{position:static;padding:8px 10px;margin:8px 0 14px}
    #rf .rf-head{display:flex;align-items:center;gap:10px;width:100%}
    #rf .rf-tog{flex:1 1 auto;min-width:0;display:flex;align-items:center;gap:8px;min-height:44px;padding:0 4px;
      background:none;border:0;color:var(--text);font:inherit;font-weight:700;text-align:left;cursor:pointer}
    #rf .rf-tog .rf-sum{font-weight:500;color:var(--muted);overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
    #rf .rf-tog .rf-car{margin-left:auto;transition:transform .15s}
    #rf.rf-open .rf-tog .rf-car{transform:rotate(180deg)}
    #rf .rf-fields{display:grid;grid-template-columns:1fr 1fr;gap:8px;width:100%;padding-top:8px}
    #rf .rf-fields .form-control{max-width:none;width:100%;min-width:0;min-height:44px}
    #rf .rf-fields .btn{grid-column:1/-1;min-height:44px;justify-content:center}
    #rf.rf-js:not(.rf-open) .rf-fields{display:none}
  }
  h3.tab-sub.fam{font-size:18px;font-weight:800;letter-spacing:-.01em;margin:30px 0 12px;padding-bottom:8px;
    border-bottom:2px solid color-mix(in srgb,var(--brand) 22%,var(--line))}
  #reports .panel h4.tab-sub{font-size:13px;color:var(--muted);text-transform:uppercase;letter-spacing:.04em}
</style>
<div id="reports">
<?php
  // How many filters are on, besides the year — shown on the phone's one-line filter summary.
  $rfOn = 0;
  foreach (['month', 'office', 'sbu', 'client', 'insp', 'act', 'itype'] as $rfK) { if ((string)($F[$rfK] ?? '') !== '') $rfOn++; }
?>
<form method="get" action="/reports" class="filter-bar" id="rf" style="flex-wrap:wrap;gap:8px;">
  <div class="rf-head">
    <button type="button" class="rf-tog" aria-expanded="false" aria-controls="rf-fields">
      <span>Filters</span>
      <span class="rf-sum">FY <?= e($F['fy']) ?> · <?= $rfOn ? $rfOn . ' more filter' . ($rfOn > 1 ? 's' : '') : 'nothing else filtered' ?></span>
      <span class="rf-car" aria-hidden="true">▾</span>
    </button>
  </div>
  <div class="rf-fields" id="rf-fields">
  <select class="form-control" name="fy" onchange="this.form.submit()"><?php foreach ($fyOpts as $fy): ?><option value="<?= e($fy) ?>" <?= $F['fy']===$fy?'selected':'' ?>>FY <?= e($fy) ?></option><?php endforeach; ?></select>
  <select class="form-control" name="month" onchange="this.form.submit()"><option value="">All months</option>
    <?php $mn=['1'=>'Jan','2'=>'Feb','3'=>'Mar','4'=>'Apr','5'=>'May','6'=>'Jun','7'=>'Jul','8'=>'Aug','9'=>'Sep','10'=>'Oct','11'=>'Nov','12'=>'Dec'];
    foreach ($mn as $k=>$v): ?><option value="<?= $k ?>" <?= (string)$F['month']===$k?'selected':'' ?>><?= $v ?></option><?php endforeach; ?></select>
  <select class="form-control" name="office" onchange="this.form.submit()"><option value="">All offices</option>
    <?php foreach ($offOpts as $o): ?><option value="<?= (int)$o['id'] ?>" <?= (string)$F['office']===(string)$o['id']?'selected':'' ?>><?= e($o['name']) ?></option><?php endforeach; ?></select>
  <select class="form-control" name="sbu" onchange="this.form.submit()"><option value="">All <?= e(TP('sbu')) ?></option>
    <?php foreach ($sbuOpts as $k=>$v): ?><option value="<?= e($k) ?>" <?= $F['sbu']===$k?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?></select>
  <select class="form-control searchable" name="client" onchange="this.form.submit()"><option value="">All clients</option>
    <?php foreach (($clientOpts ?? []) as $cl): ?><option value="<?= (int)$cl['id'] ?>" <?= (string)$F['client']===(string)$cl['id']?'selected':'' ?>><?= e($cl['name']) ?></option><?php endforeach; ?></select>
  <select class="form-control" name="insp" onchange="this.form.submit()"><option value="">All <?= e(Tlp('engineer')) ?></option>
    <?php foreach ($inspOpts as $i): ?><option value="<?= (int)$i['id'] ?>" <?= (string)$F['insp']===(string)$i['id']?'selected':'' ?>><?= e($i['name']) ?></option><?php endforeach; ?></select>
  <?php if ($actType): ?><select class="form-control" name="act" onchange="this.form.submit()"><option value="">All activities</option>
    <?php foreach (lk_all_values($actType['id']) as $a): ?><option value="<?= (int)$a['id'] ?>" <?= (string)$F['act']===(string)$a['id']?'selected':'' ?>><?= e($a['label']) ?></option><?php endforeach; ?></select><?php endif; ?>
  <select class="form-control" name="itype" onchange="this.form.submit()"><option value="">All types</option>
    <?php foreach ($itypeOpts as $k=>$v): ?><option value="<?= e($k) ?>" <?= $F['itype']===$k?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?></select>
  <a class="btn small secondary" href="/reports">Reset</a>
  </div>
</form>
<script>(function () {
  // Phone only (CSS decides): the filter list starts folded; the one-line summary opens and closes it.
  var f = document.getElementById('rf'); if (!f) return;
  var b = f.querySelector('.rf-tog');
  f.classList.add('rf-js');
  b.addEventListener('click', function () {
    var open = f.classList.toggle('rf-open');
    b.setAttribute('aria-expanded', open ? 'true' : 'false');
  });
})();</script>

<div class="panel" style="margin-bottom:4px">
  <h4 class="tab-sub" style="margin-top:0">Download reports (Excel / CSV)</h4>
  <p class="sub" style="margin:0 0 10px">Open in Excel or Google Sheets for your own analysis. Each export respects your access scope.</p>
  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <?php $of = $F['office'] ? '&office='.(int)$F['office'] : ''; $sb = $F['sbu'] ? '&sbu='.e($F['sbu']) : ''; ?>
    <a class="btn small secondary" href="/jobs?export=csv">Job register</a>
    <a class="btn small secondary" href="/calls?export=csv">Call register</a>
    <?php if (can('data.credit') || can('finance.reconcile')): ?><a class="btn small secondary" href="/invoicing?f=all&export=csv">Invoicing &amp; payments</a><?php endif; ?>
    <?php if (can('data.profitability')): ?><a class="btn small secondary" href="/profitability?export=csv">Profitability by <?= e(T("boss")) ?></a><?php endif; ?>
  </div>
</div>

<?php if ($canOps): ?>
<h3 class="tab-sub fam">🛠️ Operations</h3>
<div class="kpi-row">
  <div class="kpi"><span class="k">Calls</span><span class="v"><?= (int)$op['calls'] ?></span></div>
  <div class="kpi <?= $op['pending']?'tone-warn':'tone-ok' ?>"><span class="k">No engineer yet</span><span class="v"><?= (int)$op['pending'] ?></span></div>
  <div class="kpi"><span class="k">Open jobs</span><span class="v"><?= (int)$op['open'] ?></span></div>
  <div class="kpi"><span class="k">Closed jobs</span><span class="v"><?= (int)$op['closed'] ?></span></div>
  <div class="kpi <?= $op['overdue']?'tone-bad':'tone-ok' ?>"><span class="k">Jobs overdue</span><span class="v"><?= (int)$op['overdue'] ?></span></div>
  <div class="kpi"><span class="k">Report turnaround on time (≤<?= (int)$tatThresh ?>d)</span><span class="v"><?= $op['tatTotal']?round($op['tatOn']/$op['tatTotal']*100):0 ?>%</span></div>
  <div class="kpi"><span class="k">Report turnaround, average (days)</span><span class="v"><?= $op['tatTotal']?round($op['tatSum']/$op['tatTotal'],1):0 ?></span><span class="d">inspection end → report upload</span></div>
</div>
<div class="panel-split">
  <div class="panel"><h4 class="tab-sub" style="margin-top:0">Job status</h4>
    <?= svg_donut(['Open'=>$op['open'],'Closed'=>$op['closed'],'Overdue'=>$op['overdue']]) ?></div>
  <div class="panel" style="text-align:center"><h4 class="tab-sub" style="margin-top:0">On-time delivery</h4>
    <?= svg_gauge($op['tatTotal']?$op['tatOn']/$op['tatTotal']*100:0, '≤'.(int)$tatThresh.'d TAT') ?></div>
</div>
<?php endif; ?>

<?php if ($seeFin): ?>
<h3 class="tab-sub fam">💰 Financial</h3>
<div class="kpi-row">
  <div class="kpi"><span class="k">Total credit</span><span class="v"><?= fmoney($fin['credit']) ?></span></div>
  <div class="kpi"><span class="k">Received (from another office)</span><span class="v"><?= fmoney($fin['recv']) ?></span></div>
  <div class="kpi"><span class="k">Given (to another office)</span><span class="v"><?= fmoney($fin['given']) ?></span></div>
  <div class="kpi"><span class="k">Expenses</span><span class="v"><?= fmoney($fin['exp']) ?></span></div>
  <div class="kpi"><span class="k">Sub-con cost</span><span class="v"><?= fmoney($fin['subcon']) ?></span></div>
  <?php if ($seeSalary): ?>
  <div class="kpi"><span class="k">Loaded labour</span><span class="v"><?= fmoney($fin['labour']) ?></span></div>
  <div class="kpi <?= $fin['profit']>=0?'tone-ok':'tone-bad' ?>"><span class="k">Net profit</span><span class="v"><?= fmoney($fin['profit']) ?></span></div>
  <?php endif; ?>
</div>
<?php
  $expByHead = [];
  foreach (expense_heading_labels() as $col=>$lbl) if (($fin['expHead'][$col]??0)>0) $expByHead[$lbl] = $fin['expHead'][$col];
  $exLbls = expense_extra_headings();
  foreach (($fin['expHeadExtra']??[]) as $code=>$amt) if ($amt>0) $expByHead[$exLbls[$code]??$code] = $amt;
?>
<div class="panel-split">
  <div class="panel"><h4 class="tab-sub" style="margin-top:0">Top 10 <?= e(Tlp('client')) ?> by revenue</h4><?= svg_hbars($fin['byClientTop'] ?? [], true) ?></div>
  <div class="panel"><h4 class="tab-sub" style="margin-top:0">Revenue by <?= e(Tl("boss")) ?></h4><?= svg_hbars($fin['byProjectTop'] ?? [], true) ?></div>
</div>
<div class="panel-split">
  <div class="panel"><h4 class="tab-sub" style="margin-top:0">Credit by <?= e(Tl("sbu")) ?></h4><?= svg_donut(chart_relabel_sbu($fin['bySbu']), true) ?></div>
  <div class="panel"><h4 class="tab-sub" style="margin-top:0">Credit by office</h4><?= svg_hbars($fin['byOffice'], true) ?></div>
</div>
<div class="panel-split">
  <div class="panel"><h4 class="tab-sub" style="margin-top:0">Expenses by heading</h4><?= svg_hbars($expByHead, true) ?></div>
  <?php if ($seeSalary): ?><div class="panel"><h4 class="tab-sub" style="margin-top:0">Loaded cost by <?= e(Tl("sbu")) ?></h4><?= svg_donut(chart_relabel_sbu($fin['costBySbu']??[]), true) ?></div><?php endif; ?>
</div>
<div class="panel-split">
  <div class="panel"><h3 class="tab-sub">By <?= e(Tl('sbu')) ?><?= $seeSalary?' — credit vs distributed cost':'' ?></h3>
    <?php $sbuKeys = array_unique(array_merge(array_keys($fin['bySbu']), array_keys($fin['costBySbu'] ?? []))); ?>
    <table class="grid"><tr><th><?= e(T('sbu')) ?></th><th>Credit</th><?php if ($seeSalary): ?><th>Loaded cost</th><th>Net</th><?php endif; ?></tr>
    <?php foreach ($sbuKeys as $k): $cr=$fin['bySbu'][$k]??0; $co=$fin['costBySbu'][$k]??0; ?>
      <tr><td><?= e(lk_options_or('sbu',OPS_SBUS)[$k]??$k) ?></td><td><?= fmoney($cr) ?></td>
      <?php if ($seeSalary): ?><td><?= fmoney($co) ?></td><td><strong style="color:<?= ($cr-$co)>=0?'var(--ok)':'var(--bad)' ?>"><?= fmoney($cr-$co) ?></strong></td><?php endif; ?></tr>
    <?php endforeach; ?>
    <?php if(!$sbuKeys):?><tr><td colspan="<?= $seeSalary?4:2 ?>">No data.</td></tr><?php endif;?></table>
    <?php if ($seeSalary): ?><p class="muted" style="margin-top:6px;">Loaded cost is each active engineer's monthly cost (CTC/12 + <?= OVERHEAD_PCT ?>% overhead) split equally across the <?= e(Tlp('sbu')) ?> they're tagged to.</p><?php endif; ?></div>
  <div class="panel"><h3 class="tab-sub">Expenses by heading</h3><table class="grid"><tr><th>Heading</th><th>Amount</th></tr>
    <?php foreach (expense_heading_labels() as $k=>$v): ?><tr><td><?= e($v) ?></td><td><?= fmoney($fin['expHead'][$k]) ?></td></tr><?php endforeach; ?>
    <?php $extraLbls = expense_extra_headings(); foreach ($fin['expHeadExtra'] as $code=>$amt): ?><tr><td><?= e($extraLbls[$code] ?? $code) ?></td><td><?= fmoney($amt) ?></td></tr><?php endforeach; ?></table>
    <p class="muted" style="margin-top:6px;">Add or rename headings under <a href="/lookup?key=expense_heading">Expense headings</a> — new ones flow to the close form and this report automatically.</p></div>
</div>
<div class="kpi-row">
  <div class="kpi"><span class="k">Invoiced</span><span class="v"><?= fmoney($fin['invoiced']) ?></span></div>
  <div class="kpi tone-ok"><span class="k">Payment received</span><span class="v"><?= fmoney($fin['paid']) ?></span></div>
  <div class="kpi <?= ($fin['invoiced']-$fin['paid'])>0?'tone-warn':'tone-ok' ?>"><span class="k">Outstanding</span><span class="v"><?= fmoney($fin['invoiced']-$fin['paid']) ?></span></div>
  <div class="kpi <?= $fin['overdue']?'tone-bad':'tone-ok' ?>"><span class="k">Invoices overdue</span><span class="v"><?= (int)$fin['overdue'] ?></span></div>
  <div class="kpi"><span class="k">Inter-office credit booked</span><span class="v"><?= (int)$fin['creditRecvCnt'] ?>/<?= (int)($fin['creditRecvCnt']+$fin['creditPendCnt']) ?></span></div>
</div>
<div class="panel"><h3 class="tab-sub">Credit received vs actual (reconciliation)</h3>
  <table class="grid"><tr><th>Direction</th><th>Expected</th><th>Actual</th><th>Difference</th></tr>
    <tr><td>Received</td><td><?= fmoney($fin['recv']) ?></td><td><?= fmoney($fin['reconRecv']) ?></td><td><?= fmoney($fin['reconRecv']-$fin['recv']) ?></td></tr>
    <tr><td>Given</td><td><?= fmoney($fin['given']) ?></td><td><?= fmoney($fin['reconGiven']) ?></td><td><?= fmoney($fin['reconGiven']-$fin['given']) ?></td></tr></table></div>
<?php if ($seeSalary): ?>
<div class="panel"><h3 class="tab-sub">Inspector profitability</h3>
  <table class="grid"><tr><th>Inspector</th><th>Jobs</th><th>Man-days</th><th>Credit</th><th>Labour</th><th>Expenses</th><th>Net</th></tr>
    <?php foreach ($byInspector as $r): ?><tr><td><?= e($r['name']) ?></td><td><?= (int)$r['jobs'] ?></td><td><?= e($r['mandays']) ?></td><td><?= fmoney($r['credit']) ?></td><td><?= fmoney($r['cost']) ?></td><td><?= fmoney($r['exp']) ?></td><td><strong style="color:<?= $r['profit']>=0?'var(--ok)':'var(--bad)' ?>"><?= fmoney($r['profit']) ?></strong></td></tr><?php endforeach; ?>
    <?php if(!$byInspector):?><tr><td colspan="7">No job data.</td></tr><?php endif;?></table></div>
<?php endif; ?>
<?php elseif ($canOps): ?>
<p class="muted">Financial figures are hidden for your role.</p>
<?php endif; ?>

<?php if ($canUtil): ?>
<h3 class="tab-sub fam">📈 Utilization <span class="muted">(field <?= e(Tlp('engineer')) ?> · <?= e($utilPeriod ?? '') ?> · <?= (int)($util[0]['working'] ?? 0) ?> working days)</span></h3>
<div class="panel-split">
  <div class="panel"><table class="grid"><tr><th>Inspector</th><th>Man-days</th><th>Utilization</th></tr>
    <?php foreach ($util as $r): ?><tr><td><?= e($r['name']) ?></td><td><?= e($r['mandays']) ?></td><td><div class="bar"><div class="bar-fill" style="width:<?= min(100,(int)$r['pct']) ?>%"></div></div><?= (int)$r['pct'] ?>%</td></tr><?php endforeach; ?>
    <?php if(!$util):?><tr><td colspan="3">No inspectors.</td></tr><?php endif;?></table></div>
  <div class="panel">
    <h3 class="tab-sub" style="margin-top:0;">Man-days by <?= e(Tl('sbu')) ?></h3>
    <?= svg_hbars(chart_relabel_sbu($mdBySbu)) ?>
    <p class="muted" style="margin-top:8px;"><?= e(TH('job')) ?>: <?= e($depMd) ?> md · Day-based: <?= e($inspMd) ?> md · Sub-con: <?= e($subMd) ?> md</p>
  </div>
</div>
<div class="panel-split">
  <div class="panel"><h4 class="tab-sub" style="margin-top:0">Man-days: work type</h4>
    <?= svg_donut(['Day-based'=>$inspMd, TH('job')=>$depMd, 'Sub-con'=>$subMd]) ?></div>
  <div class="panel" style="text-align:center"><h4 class="tab-sub" style="margin-top:0">Avg utilization</h4>
    <?php $avgU = $util ? array_sum(array_map(fn($r)=>(float)$r['pct'],$util))/max(1,count($util)) : 0; ?>
    <?= svg_gauge($avgU, (string)($utilPeriod ?? '')) ?></div>
</div>
<?php endif; ?>

<?php if ($canPeople): ?>
<h3 class="tab-sub fam">🧑‍🔧 People &amp; Compliance</h3>
<div class="panel-split">
  <?php if (empty($hideCerts)): ?>
  <div class="panel"><h3 class="tab-sub" style="margin-top:0;">Certificates expiring (≤90 days)</h3>
    <table class="grid"><tr><th>Inspector</th><th>Certificate</th><th>Valid to</th><th>Left</th></tr>
      <?php foreach ($certSoon as $c): ?><tr><td><?= e($c['inspector_name']) ?></td><td><?= e($c['name']) ?></td><td><?= e($c['valid_to']) ?></td><td><?php $d=$c['days']; ?><span class="badge <?= $d<0?'RED':($d<=30?'AMBER':'GREEN') ?>"><?= $d<0?abs($d).'d over':$d.'d' ?></span></td></tr><?php endforeach; ?>
      <?php if(!$certSoon):?><tr><td colspan="4">No certificates due.</td></tr><?php endif;?></table></div>
  <?php endif; ?>
  <div class="panel"><h3 class="tab-sub" style="margin-top:0;">Inspectors by trade</h3>
    <?= svg_hbars($byTrade) ?></div>
</div>
<?php endif; ?>

</div><!-- #reports -->
