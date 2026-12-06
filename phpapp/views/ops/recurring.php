<div class="master-head">
  <div><h1>Recurring services</h1>
    <p class="sub" style="margin:2px 0 0">A resident inspection, a weekly surveillance, a monthly audit. Open a complete
      <?= e(Tl('call')) ?> and press <b>Repeat this <?= e(Tl('call')) ?></b>: on each date a copy of that <?= e(Tl('call')) ?> is made with its
      own number and the new dates — after the same checks as a new <?= e(Tl('call')) ?> (contract open and in date, quantity
      left, a unit rate above <?= e(cur_sym()) ?>0). If a check fails, no <?= e(Tl('call')) ?> is made and the reason shows here and in
      "Your pending tasks". Generated <?= e(Tlp('call')) ?> are tagged as generated (source = Recurring).</p></div>
  <div class="row-actions">
    <form method="post" action="/recurring" style="margin:0"><input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="do" value="run"><button class="btn secondary" type="submit">Generate due now</button></form>
  </div>
</div>

<section class="card">
  <h2 style="margin:0 0 10px">Schedules</h2>
  <div class="tbl-scroll" style="overflow-x:auto">
  <table class="grid">
    <tr><th>Title</th><th>Client</th><th>Repeats</th><th>Frequency</th><th>Next date</th><th>Made</th><th>State</th><th></th></tr>
    <?php foreach ($rows as $r): ?>
    <tr>
      <td><?= e($r['title']) ?></td>
      <td><?= e($r['client_name'] ?: '—') ?></td>
      <td><?= !empty($r['source_code']) ? '<a href="/call?id=' . (int)$r['source_call_id'] . '">' . e($r['source_code']) . '</a>' : '<span class="muted">no ' . e(Tl('call')) . '</span>' ?></td>
      <td><?= e($freq[$r['frequency']] ?? $r['frequency']) ?><?= (int)$r['interval_n'] > 1 ? ' ×'.(int)$r['interval_n'] : '' ?></td>
      <td><?= e($r['next_run'] ? fdate($r['next_run']) : '—') ?><?= ($r['end_date'] ?? '') !== '' ? '<br><small class="muted">until ' . e(fdate($r['end_date'])) . '</small>' : '' ?></td>
      <td><?= (int)$r['generated_count'] ?><?= $r['last_generated'] ? ' (last '.e(fdate($r['last_generated'])).')' : '' ?></td>
      <td><span class="badge <?= $r['active'] ? (trim((string)($r['last_problem'] ?? '')) !== '' ? 'RED' : 'GREEN') : 'AMBER' ?>"><?= $r['active'] ? (trim((string)($r['last_problem'] ?? '')) !== '' ? 'Not made' : 'Active') : 'Paused' ?></span>
        <?php if (trim((string)($r['paused_note'] ?? '')) !== '' && !$r['active']): ?><div class="muted" style="font-size:12px;margin-top:3px"><?= e($r['paused_note']) ?></div><?php endif; ?>
        <?php if ($r['active'] && trim((string)($r['last_problem'] ?? '')) !== ''): ?><div style="font-size:12px;margin-top:3px;color:var(--bad)">Why: <?= e($r['last_problem']) ?></div><?php endif; ?></td>
      <td><?php if ($r['active'] || (int)($r['source_call_id'] ?? 0)): ?><form method="post" action="/recurring" style="margin:0"><input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="do" value="toggle"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn small secondary" type="submit"><?= $r['active'] ? 'Pause' : 'Resume' ?></button></form><?php endif; ?></td>
    </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="8">No repeating schedules yet. Open a complete <?= e(Tl('call')) ?> and press “Repeat this <?= e(Tl('call')) ?>”.</td></tr><?php endif; ?>
  </table>
  </div>
</section>
