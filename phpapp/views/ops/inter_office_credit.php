<?php
  //  CR-03 (owner, 3 Dec 2026) — Inter-office credit: what this office will receive and must
  //  give, each amount opening the calls behind it; and the calls waiting for this office's
  //  answer (agree or counter). Read-only except through the call page's Agree / Counter.
  require_once __DIR__ . '/_sxw_ui.php';
  $offs = function_exists('scope_offices') ? scope_offices() : 'ALL';
  $mine = $offs === 'ALL' ? null : array_map('intval', (array)$offs);
  $sum = function ($side, $col) use ($pairs, $mine) {
      $t = 0.0; foreach ($pairs as $p) if ($mine === null || in_array((int)$p[$side], $mine, true)) $t += (float)$p[$col]; return $t; };
  $kLabel = ['running' => 'Running', 'completed' => 'Completed', 'received' => 'Received', 'pending' => 'Pending'];
?>
<div class="master-head">
  <div><h1>Inter-office credit</h1>
  <p class="sub" style="margin:2px 0 0">What your <?= e(Tl('office')) ?> will receive for work it does, and must give for work another <?= e(Tl('office')) ?> does on your contracts.</p></div>
</div>

<?php if ($list === null): ?>
<div class="kpi-row" style="margin:12px 0">
  <?php if ($mine !== null): ?>
    <?php sxw_kpi('ok', 'rupee', 'rec', 'To receive — pending', fmoney($sum('to', 'pending')), 'completed, not yet received', '#iocredit'); ?>
    <?php sxw_kpi('bad', 'rupee', 'giv', 'To give — pending', fmoney($sum('from', 'pending')), 'completed, not yet given', '#iocredit'); ?>
    <?php sxw_kpi('info', 'clock', 'run', 'Running', fmoney($sum('to', 'running') + $sum('from', 'running')), 'deputations in progress (both ways)', '#iocredit'); ?>
  <?php else: ?>
    <?php sxw_kpi('bad', 'rupee', 'pen', 'Pending', fmoney($sum('to', 'pending')), 'completed, not yet settled', '#iocredit'); ?>
    <?php sxw_kpi('ok', 'checkc', 'rcv', 'Received', fmoney($sum('to', 'received')), 'settled', '#iocredit'); ?>
    <?php sxw_kpi('info', 'clock', 'run', 'Running', fmoney($sum('to', 'running')), 'deputations in progress', '#iocredit'); ?>
  <?php endif; ?>
  <?php sxw_kpi(count($waiting) ? 'warn' : 'ok', 'task', 'wait', 'Waiting for your answer', (string) count($waiting), 'credit to agree or counter', '#waiting'); ?>
</div>

<?php if ($waiting): ?>
<div class="panel" id="waiting">
  <h3 class="tab-sub" style="margin-top:0">Waiting for your answer <span class="muted">(<?= count($waiting) ?>)</span></h3>
  <div class="dt-scroll"><table class="dt">
    <thead><tr><th><?= e(T('call')) ?></th><th><?= e(T('client')) ?></th><th class="num">On the table</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($waiting as $w): ?>
      <tr><td><a href="/call?id=<?= (int)$w['id'] ?>#credit"><?= e($w['call_code']) ?></a></td>
        <td><?= e($w['display_name'] ?: $w['legal_name'] ?: '—') ?></td>
        <td class="num"><?= e(fmoney(credit_offer_amount($w))) ?> <span class="muted"><?= e(credit_unit_word($w)) ?></span></td>
        <td><span class="pill p-warn"><?= e(ucfirst(strtolower((string)($w['credit_status'] ?: 'PROPOSED')))) ?></span></td>
        <td><a class="btn small" href="/call?id=<?= (int)$w['id'] ?>#credit">Agree or counter →</a></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
</div>
<?php endif; ?>

<?php settlement_render('Credit by office'); ?>

<?php else: ?>
<p style="margin:10px 0"><a href="/inter-office-credit">← Inter-office credit</a></p>
<div class="panel">
  <h3 class="tab-sub" style="margin-top:0"><?= e($fromName) ?> gives <?= e($toName) ?> — <?= e($kLabel[$k] ?? '') ?> <span class="muted">(<?= count($list) ?>)</span></h3>
  <?php if (!$list): ?><p class="muted">Nothing here.</p><?php else: $tot = 0; $rcv = 0; ?>
  <div class="dt-scroll"><table class="dt">
    <thead><tr><th><?= e(T('call')) ?></th><th><?= e(T('job')) ?></th><th><?= e(T('client')) ?></th><th><?= e(T('vendor')) ?> / site</th><th>Dates</th><th class="num">Days</th><th class="num">Agreed credit</th><th class="num">Received</th></tr></thead>
    <tbody>
    <?php foreach ($list as $r): $amt = (float)$r['expected_credit']; $tot += $amt; $got = $r['bucket'] === 'received' ? $amt : 0; $rcv += $got;
          $agreed = strtoupper((string)$r['credit_status']) === 'AGREED'; ?>
      <tr><td><a href="/call?id=<?= (int)$r['call_id'] ?>#credit"><?= e($r['call_code']) ?></a></td>
        <td><a href="/job?id=<?= (int)$r['id'] ?>"><?= e($r['job_code']) ?></a></td>
        <td><?= e($r['client_disp'] ?: $r['client_name'] ?: '—') ?></td>
        <td><?= e($r['vendor_name'] ?: '—') ?></td>
        <td><?= e(fdate($r['_from'])) ?><?= $r['_to'] && $r['_to'] !== $r['_from'] ? ' – ' . e(fdate($r['_to'])) : '' ?></td>
        <td class="num"><?= e(rtrim(rtrim(nf($r['_days'], 2), '0'), '.')) ?></td>
        <td class="num"><?= e(fmoney($amt)) ?><?php if ((float)$r['credit_rate'] > 0): ?><br><span class="muted" style="font-size:12px"><?= e(fmoney($r['credit_rate'])) ?> <?= e(credit_unit_word($r)) ?></span><?php endif; ?>
          <br><span class="pill <?= $agreed ? 'p-ok' : 'p-warn' ?>"><?= $agreed ? 'Agreed' : 'Not agreed yet' ?></span></td>
        <td class="num"><?= $got > 0 ? e(fmoney($got)) : '<span class="muted">—</span>' ?></td></tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot><tr><th colspan="6">Total</th><th class="num"><?= e(fmoney($tot)) ?></th><th class="num"><?= e(fmoney($rcv)) ?></th></tr></tfoot>
  </table></div>
  <?php endif; ?>
</div>
<?php endif; ?>
