<?php
  $c = $counts; $f = $f ?? 'all'; $today = $today ?? date('Y-m-d');
  $cards = [
    'pending'  => ['n'=>$c['pending'],  'l'=>'Invoice pending',   'ic'=>'▦', 'tone'=>'tone-info'],
    'awaiting' => ['n'=>$c['awaiting'], 'l'=>'Awaiting payment',  'ic'=>'◷', 'tone'=>'tone-warn', 'inv'=>$c['awaiting_inv'] ?? null],
    'overdue'  => ['n'=>$c['overdue'],  'l'=>'Overdue',            'ic'=>'!', 'tone'=>'tone-bad',  'inv'=>$c['overdue_inv'] ?? null],
    'credit'   => ['n'=>$c['credit'],   'l'=>'Credit not booked yet','ic'=>'⇄', 'tone'=>'tone-ok'],
  ];
?>
<div class="master-head">
  <div><h1><?= e(T_REG('invoice')) ?></h1>
  <p class="sub" style="margin:2px 0 0">Confirm invoicing, payment received and inter-office credit. Tick each job — it feeds profitability.</p></div>
  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <?php if (can('finance.reconcile') || can('data.credit') || is_master()): ?>
      <a class="btn secondary" href="/receivables">⏳ Ageing</a>
      <a class="btn secondary" href="/tally">📤 Tally export</a>
    <?php endif; ?>
    <a class="btn secondary" href="/invoicing?<?= e(http_build_query(array_merge($_GET, ['export'=>'csv']))) ?>">⬇ Download CSV</a>
  </div>
</div>

<div class="qcards" style="margin-top:16px">
  <?php foreach ($cards as $key=>$q): ?>
    <a class="qcard <?= $q['tone'] ?><?= $f===$key?' on':'' ?>" href="/invoicing?f=<?= e($key) ?>">
      <div class="qic"><?= e($q['ic']) ?></div>
      <div class="qn"><?= (int)$q['n'] ?></div>
      <div class="ql"><?= e($q['l']) ?></div>
      <?php //  Owner, 9 Dec 2026: these count inspection jobs — say so, and how many invoices they sit in. ?>
      <?php if ($key !== 'credit'): ?><div class="qd"><?= (int)$q['n'] === 1 ? 'inspection job' : 'inspection jobs' ?><?php if (isset($q['inv']) && (int)$q['n'] > 0): ?> · in <?= (int)$q['inv'] ?> invoice<?= (int)$q['inv'] === 1 ? '' : 's' ?><?php endif; ?></div><?php endif; ?>
    </a>
  <?php endforeach; ?>
</div>

<div class="panel" style="padding:0;overflow:hidden">
  <div class="ctitle" style="padding:14px 18px 0">
    <h3><?= $f==='all'?'All open money items':e($cards[$f]['l'] ?? 'Worklist') ?> <span class="muted">(<?= count($rows) ?>)</span></h3>
    <?php if ($f!=='all'): ?><a href="/invoicing?f=all">Show all →</a><?php endif; ?>
  </div>
  <?php if (!$rows): ?>
    <p class="muted" style="padding:18px">Nothing here — all clear. 🎉</p>
  <?php else: ?>
  <table class="dt" style="margin-top:8px">
    <?php //  CR-03 (owner, 3 Dec 2026): at invoicing, the invoice value, the credit given to the executing
          //  office and the revenue that leaves — revenue only for someone who already sees revenue. ?>
    <?php $seeRevInv = function_exists('can_see_revenue') && can_see_revenue(); ?>
    <thead><tr><th>Job / <?= e(T("boss")) ?></th><th>Client</th><th class="num">Invoice value</th><th class="num">Credit to executing</th><?php if ($seeRevInv): ?><th class="num">Revenue</th><?php endif; ?><th>Invoice</th><th>Payment</th><th>Credit</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r):
      $amount = (float)($r['invoice_amount'] ?: (($r['invoice_value'] ?? 0) ?: $r['expected_credit']));
      $raised = !empty($r['invoice_raised']);
      $paid   = !empty($r['payment_received']);
      $overdue = $raised && !$paid && ($r['invoice_due_date'] ?? '') && $r['invoice_due_date'] < $today;
      $odDays = $overdue ? (int)round((strtotime($today)-strtotime($r['invoice_due_date']))/86400) : 0;
      $isGiven = ($r['credit_direction'] ?? '') === 'GIVEN';
    ?>
      <tr>
        <?php //  XC-07 (owner, 5 Dec 2026): every number is traceable — the deputation and its call are
              //  links; a deputation one office carried out for another says who executed it and who
              //  invoices it; one not yet invoiced says how long it has been closed.
          $xOff = !empty($r['hold_office_id']) && !empty($r['executing_office_id']) && (int)$r['hold_office_id'] !== (int)$r['executing_office_id'];
          $closedDays = (!$raised && !empty($r['closed_flag']) && !empty($r['closed_at'])) ? max(0, (int)floor((strtotime($today) - strtotime(substr((string)$r['closed_at'], 0, 10))) / 86400)) : null; ?>
        <td><a href="/job?id=<?= (int)$r['id'] ?>"><b><?= e($r['job_code']) ?></b></a><?php if (!empty($r['call_code'])): ?><br><a class="muted" style="font-size:12px" href="/call?id=<?= (int)$r['call_id'] ?>"><?= e($r['call_code']) ?></a><?php endif; ?><?php if ($r['boss_number']): ?><br><span class="muted"><?= e(T('boss')) ?> <?= e($r['boss_number']) ?></span><?php endif; ?></td>
        <td><?= e($r['display_name'] ?: $r['legal_name'] ?: '—') ?>
          <?php if ($xOff): ?><br><span class="pill p-info" style="font-size:11px">executed by <?= e($r['office_name'] ?: '—') ?> · invoiced by <?= e($r['hold_office_name'] ?: '—') ?></span>
          <?php elseif ($r['office_name']): ?><br><span class="muted" style="font-size:12px"><?= e($r['office_name']) ?></span><?php endif; ?>
          <?php if ($closedDays !== null): ?><br><span class="muted" style="font-size:12px">closed <?= $closedDays === 0 ? 'today' : $closedDays . ' day' . ($closedDays === 1 ? '' : 's') . ' ago' ?></span><?php endif; ?></td>
        <?php $jm = function_exists('job_money') ? job_money($r) : null; ?>
        <td class="num"><?= $jm && $jm['invoice'] > 0 ? fmoney($jm['invoice']) : ($amount ? fmoney($amount) : '—') ?></td>
        <td class="num"><?= $jm && $jm['cross'] && $jm['credit'] > 0 ? '− ' . fmoney($jm['credit']) : '<span class="muted">—</span>' ?></td>
        <?php if ($seeRevInv): ?><td class="num"><strong><?= $jm ? fmoney($jm['rev_holder']) : '—' ?></strong></td><?php endif; ?>
        <td><?php if ($raised): ?><span class="pill p-ok"><?= e($r['invoice_number'] ?: 'Raised') ?></span><?php else: ?><span class="pill p-warn">Not raised</span><?php endif; ?></td>
        <td><?php
          if (!$raised) echo '<span class="pill p-mut">—</span>';
          elseif ($paid) echo '<span class="pill p-ok">Received</span>';
          elseif ($overdue) echo '<span class="pill p-bad">Overdue '.$odDays.'d</span>';
          else echo '<span class="pill p-warn">Awaiting</span>';
        ?></td>
        <td><?php
          if (!$xOff) echo '<span class="muted">—</span>';   // a same-office deputation has no inter-office credit
          elseif ($isGiven) echo '<span class="pill p-mut">Given</span>';
          //  XC-05 (owner, 5 Dec 2026): booked by itself with the invoice — nobody ticks it.
          elseif (!empty($r['credit_received'])) echo '<span class="pill p-ok">Booked</span>';
          else echo '<span class="pill p-warn">' . ($raised ? 'Booked in part / being agreed' : 'Books at invoicing') . '</span>';
        ?></td>
        <td><a class="btn small" href="/job?id=<?= (int)$r['id'] ?>#invoice">Confirm →</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>

<?php // Phase 2 §32 — roll-up of inter-office credit owed and still unsettled, per office pair. ?>
<?php if (function_exists('settlement_render')) settlement_render(); ?>

<style>.qcard.on{outline:2px solid var(--brand);outline-offset:1px}</style>
