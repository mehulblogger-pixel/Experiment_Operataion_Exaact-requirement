<?php
  $c = $counts; $f = $f ?? 'open';
  $cards = [
    'open'    => ['n'=>$c['open'],    'l'=>'Open',                 'ic'=>'▦', 'tone'=>'tone-info'],
    'major'   => ['n'=>$c['major'],   'l'=>'Major, still open',    'ic'=>'!', 'tone'=>'tone-bad'],
    'overdue' => ['n'=>$c['overdue'], 'l'=>'Past its date',        'ic'=>'◷', 'tone'=>'tone-warn'],
    'nodisp'  => ['n'=>$c['nodisp'],  'l'=>'No disposition yet',   'ic'=>'?', 'tone'=>'tone-warn'],
  ];
?>
<?php if (function_exists('nc_tabs')) nc_tabs('ncr'); ?>
<div class="master-head">
  <div><h1>Nonconformities</h1>
  <p class="sub" style="margin:2px 0 0">What was wrong, what was done about the work that was already affected, and whether it needed a corrective action. A major one cannot be closed without one.</p></div>
  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <?php // The register carries its own export, so it can promise what it is
          // exporting: every row the filter and search match, not this page. ?>
    <?php if ($canRaise): ?><a class="btn" href="/ncr-new">+ Raise a nonconformity</a><?php endif; ?>
  </div>
</div>

<?php // V73 (owner, 11 Dec 2026, DS-22b): an open nonconformity nobody may close just sits — say so.
  if ((int)($c['open'] ?? 0) > 0 && function_exists('ncr_deciders') && !ncr_deciders()): ?>
<div class="msg msg-error" style="margin-top:16px" id="ncr-nobody">
  <b>Nobody in your company can close nonconformities yet.</b> Containing, deciding and closing one is done only by the person
  who holds the tick “Close nonconformities” and Edit on Nonconformities — normally the Quality Head or Technical Head.
  <?php if (function_exists('route_door_ok') && route_door_ok('who-can')): ?>Give them those ticks in <a href="/who-can">Who can do what</a>.<?php else: ?>Ask your administrator to give those ticks to your Quality Head.<?php endif; ?>
</div>
<?php endif; ?>
<div class="qcards" style="margin-top:16px">
  <?php foreach ($cards as $key=>$q): ?>
    <a class="qcard <?= $q['tone'] ?><?= $f===$key?' on':'' ?>" href="/ncr?f=<?= e($key) ?>">
      <div class="qic"><?= e($q['ic']) ?></div>
      <div class="qn"><?= (int)$q['n'] ?></div>
      <div class="ql"><?= e($q['l']) ?></div>
    </a>
  <?php endforeach; ?>
</div>

<div class="panel" style="display:flex;gap:12px;flex-wrap:wrap;align-items:center">
  <b style="font-size:13.5px"><?= e($cards[$f]['l'] ?? ($f === 'closed' ? 'Closed' : 'All')) ?></b>
  <span style="margin-left:auto">
    <?php foreach (['open'=>'Open','closed'=>'Closed','all'=>'All'] as $k=>$lbl): ?>
      <a href="/ncr?f=<?= e($k) ?>" style="margin-left:10px<?= $f===$k?';font-weight:700':'' ?>"><?= e($lbl) ?></a>
    <?php endforeach; ?>
  </span>
</div>

<?= dt_render($dt, $rows, $total, [
      'caption'     => 'Nonconformity register',
      'search'      => true,
      'search_hint' => 'Reference, title or owner…',
      'export'      => true,
      'empty'       => 'Nothing here.',
    ]) ?>
<style>.qcard.on{outline:2px solid var(--brand);outline-offset:1px}</style>
