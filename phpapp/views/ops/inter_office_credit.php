<?php
  //  CR-03 (owner, 3 Dec 2026) — Inter-office credit: what this office will receive and must
  //  give, each amount opening the calls behind it; and the calls waiting for this office's
  //  answer (agree or counter). Read-only except through the call page's Agree / Counter.
  require_once __DIR__ . '/_sxw_ui.php';
  $offs = function_exists('scope_offices') ? scope_offices() : 'ALL';
  $mine = $offs === 'ALL' ? null : array_map('intval', (array)$offs);
  $sum = function ($side, $col) use ($pairs, $mine) {
      $t = 0.0; foreach ($pairs as $p) if ($mine === null || in_array((int)$p[$side], $mine, true)) $t += (float)$p[$col]; return $t; };
  $kLabel = ['running' => 'Running', 'completed' => 'Completed', 'received' => 'Booked', 'pending' => 'Not booked yet'];
?>
<div class="master-head">
  <div><h1>Inter-office credit</h1>
  <p class="sub" style="margin:2px 0 0">What your <?= e(Tl('office')) ?> will receive for work it does, and must give for work another <?= e(Tl('office')) ?> does on your contracts.</p></div>
</div>

<?php if ($list === null): ?>
<?php // Owner, 4 Dec 2026 — the cumulative dashboard (period, cards, months, offices) and, when a
      // number is tapped, the full inspection-by-inspection list with Excel. ?>
<?php require __DIR__ . '/_credit_dash.php'; ?>
<?php if ($dlist === null && $waiting): ?>
<p class="msg msg-warning" style="margin:10px 0"><a href="#waiting"><b><?= count($waiting) ?></b> <?= count($waiting) === 1 ? 'credit is' : 'credits are' ?> waiting for your answer — agree or counter →</a></p>
<?php endif; ?>

<?php if ($waiting && $dlist === null): ?>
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

<?php //  XC-05 / C5 (owner, 5 Dec 2026): what each office keeps, counted in the month of the INVOICE.
      if ($dlist === null && !empty($officeRev) && $officeRev['offices']): $orM = $officeRev['months']; ?>
<div class="panel" id="office-revenue">
  <h3 class="tab-sub" style="margin-top:0">Revenue by <?= e(Tl('office')) ?> — by invoice date <span class="muted">(<?= e($period['label']) ?>)</span></h3>
  <p class="muted" style="margin:0 0 8px;font-size:12.5px">Counted in the month of the invoice. <b>Invoiced</b> = what the <?= e(Tl('office')) ?> billed, before GST · <b>Credit given</b> = booked to the <?= e(Tl('office')) ?> that did the work · <b>Credit received</b> = booked for work done for another <?= e(Tl('office')) ?> · <b>Revenue</b> = invoiced − given + received. The credit books by itself when the invoice is issued and goes back if the invoice is cancelled.</p>
  <div class="dt-scroll"><table class="dt">
    <thead><tr><th><?= e(T('office')) ?></th><th>Month</th><th class="num">Invoiced</th><th class="num">Credit given</th><th class="num">Credit received</th><th class="num">Revenue</th></tr></thead>
    <tbody>
    <?php foreach ($officeRev['offices'] as $oid => $o): $first = true; foreach ($orM as $ym): if (empty($o['m'][$ym])) continue; $c = $o['m'][$ym]; ?>
      <tr><td><?= $first ? '<strong>' . e($o['name']) . '</strong>' : '' ?></td><td><?= e(date('M Y', strtotime($ym . '-01'))) ?></td>
        <td class="num"><?= e(fmoney($c['inv'])) ?></td><td class="num"><?= $c['given'] ? '− ' . e(fmoney($c['given'])) : '<span class="muted">—</span>' ?></td>
        <td class="num"><?= $c['recv'] ? '+ ' . e(fmoney($c['recv'])) : '<span class="muted">—</span>' ?></td><td class="num"><strong><?= e(fmoney($c['rev'])) ?></strong></td></tr>
    <?php $first = false; endforeach; ?>
      <tr class="tot"><th colspan="2" style="text-align:right"><?= e($o['name']) ?> — total</th><th class="num"><?= e(fmoney($o['t']['inv'])) ?></th><th class="num"><?= $o['t']['given'] ? '− ' . e(fmoney($o['t']['given'])) : '—' ?></th>
        <th class="num"><?= $o['t']['recv'] ? '+ ' . e(fmoney($o['t']['recv'])) : '—' ?></th><th class="num"><?= e(fmoney($o['t']['rev'])) ?></th></tr>
    <?php endforeach; ?>
    </tbody></table></div>
</div>
<?php endif; ?>

<?php if ($dlist === null) settlement_render('Credit by office (every pair, all time)'); ?>

<?php else: ?>
<p style="margin:10px 0"><a href="/inter-office-credit">← Inter-office credit</a></p>
<div class="panel">
  <h3 class="tab-sub" style="margin-top:0"><?= e($fromName) ?> gives <?= e($toName) ?> — <?= e($kLabel[$k] ?? '') ?> <span class="muted">(<?= count($list) ?>)</span></h3>
  <?php if (!$list): ?><p class="muted">Nothing here.</p><?php else: $tot = 0; $rcv = 0; ?>
  <div class="dt-scroll"><table class="dt">
    <thead><tr><th><?= e(T('call')) ?></th><th><?= e(T('job')) ?></th><th><?= e(T('client')) ?></th><th><?= e(T('vendor')) ?> / site</th><th>Dates</th><th class="num">Days</th><th class="num">Agreed credit</th><th>Booked · invoice</th></tr></thead>
    <tbody>
    <?php foreach ($list as $r): $amt = (float)$r['expected_credit']; $tot += $amt; $got = !empty($r['booked']) ? (float)$r['booked']['booked'] : ($r['bucket'] === 'received' ? $amt : 0); $rcv += $got;
          $agreed = strtoupper((string)$r['credit_status']) === 'AGREED'; ?>
      <tr><td><a href="/call?id=<?= (int)$r['call_id'] ?>#credit"><?= e($r['call_code']) ?></a></td>
        <td><a href="/job?id=<?= (int)$r['id'] ?>"><?= e($r['job_code']) ?></a></td>
        <td><?= e($r['client_disp'] ?: $r['client_name'] ?: '—') ?></td>
        <td><?= e($r['vendor_name'] ?: '—') ?></td>
        <td><?= e(fdate($r['_from'])) ?><?= $r['_to'] && $r['_to'] !== $r['_from'] ? ' – ' . e(fdate($r['_to'])) : '' ?></td>
        <td class="num"><?= e(rtrim(rtrim(nf($r['_days'], 2), '0'), '.')) ?></td>
        <td class="num"><?= e(fmoney($amt)) ?><?php if ((float)$r['credit_rate'] > 0): ?><br><span class="muted" style="font-size:12px"><?= e(fmoney($r['credit_rate'])) ?> <?= e(credit_unit_word($r)) ?></span><?php endif; ?>
          <br><span class="pill <?= $agreed ? 'p-ok' : 'p-warn' ?>"><?= $agreed ? 'Agreed' : 'Not agreed yet' ?></span></td>
        <td><?= !empty($r['booked']) && function_exists('ioc_booked_cell') ? ioc_booked_cell($r['booked']) : ($got > 0 ? e(fmoney($got)) . ' <span class="muted">(ticked by hand earlier)</span>' : '<span class="muted">—</span>') ?></td></tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot><tr><th colspan="6">Total</th><th class="num"><?= e(fmoney($tot)) ?></th><th class="num"><?= e(fmoney($rcv)) ?></th></tr></tfoot>
  </table></div>
  <?php endif; ?>
</div>
<?php endif; ?>
