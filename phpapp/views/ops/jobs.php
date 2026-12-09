<?php
  $today = date('Y-m-d');
  $seeCredit = can('data.credit');
  // quick counts over the shown set
  $nOpen = 0; $nOverdue = 0; $nClosed = 0; $nLocked = 0; $nDueSoon = 0;
  $locks = [];
  foreach ($rows as $j) {
    // Stage 1 B1/B2: a cancelled job is neither open nor overdue; "overdue" is the
    // same definition the Operations-home "Jobs overdue" card counts (lib/opskpi.php).
    if (!empty($j['opk_cancelled'])) { /* cancelled — counted nowhere */ }
    elseif ($j['closed_flag']) { $nClosed++; }
    else { $nOpen++; if (isset($j['opk_jobs_overdue']) ? (int)$j['opk_jobs_overdue'] === 1 : (($e0 = $j['inspection_end_date'] ?: $j['scheduled_date']) && $e0 < $today)) $nOverdue++; }
    // The deadline is only useful while there is still time to act on it, so
    // it belongs in the register and not only on the job itself.
    $st = job_lock_state($j);
    $locks[(int)$j['id']] = $st;
    if ($st['locked']) $nLocked++;
    elseif (!$j['closed_flag'] && $st['left'] !== null && $st['left'] <= 1) $nDueSoon++;
  }
?>
<div class="master-head">
  <div><h1><?= e(T_REG('job')) ?></h1>
  <?php $fKpi = $fKpi ?? ''; if ($fKpi !== '' && function_exists('opk_label')): ?>
  <p class="sub" style="margin:2px 0 0">Showing: <b><?= e(opk_label($fKpi)) ?></b> — <?= e(opk_hint($fKpi)) ?>. <a href="/jobs" style="margin-left:6px">Clear filter →</a></p>
  <?php else: ?>
  <p class="sub" style="margin:2px 0 0">Allocated inspection jobs — open one to schedule, record the report, or close it.</p>
  <?php endif; ?></div>
  <a class="btn secondary" href="/jobs?<?= e(http_build_query(array_merge($_GET, ['export'=>'csv']))) ?>">⬇ Download CSV</a>
</div>

<div class="chip-row">
  <span class="ct">Showing <b><?= count($rows) ?></b></span>
  <span class="ct"><span class="dot dot-warn"></span><?= $nOpen ?> open</span>
  <?php if ($nOverdue): ?><span class="ct"><span class="dot dot-bad"></span><?= $nOverdue ?> overdue</span><?php endif; ?>
  <?php if ($nLocked): ?><span class="ct"><span class="dot dot-bad"></span><?= $nLocked ?> locked</span><?php endif; ?>
  <?php if ($nDueSoon): ?><span class="ct"><span class="dot dot-warn"></span><?= $nDueSoon ?> due to be closed</span><?php endif; ?>
  <span class="ct"><span class="dot dot-ok"></span><?= $nClosed ?> closed</span>
</div>

<form method="get" action="/jobs" class="filter-bar">
  <input class="form-control" type="text" name="q" value="<?= e($q) ?>" placeholder="🔍 Search <?= e(Tl('job')) ?> code or <?= e(Tl('client')) ?>…">
  <select class="form-control" name="status" onchange="this.form.submit()">
    <option value="">All statuses</option>
    <option value="open" <?= $filter==='open'?'selected':'' ?>>Open only</option>
    <option value="closed" <?= $filter==='closed'?'selected':'' ?>>Closed only</option>
  </select>
  <select class="form-control searchable" name="inspector" onchange="this.form.submit()">
    <option value="">Any <?= e(Tl('engineer')) ?></option>
    <?php foreach (($inspectors ?? []) as $i): ?>
      <option value="<?= (int)$i['id'] ?>" <?= ((int)($fInsp ?? 0)===(int)$i['id'])?'selected':'' ?>><?= e($i['name']) ?></option>
    <?php endforeach; ?>
  </select>
  <select class="form-control searchable" name="office" onchange="this.form.submit()">
    <option value="">Any <?= e(T('office')) ?></option>
    <?php foreach (($offices ?? []) as $o): ?>
      <option value="<?= (int)$o['id'] ?>" <?= ((int)($fOffice ?? 0)===(int)$o['id'])?'selected':'' ?>><?= e($o['name']) ?></option>
    <?php endforeach; ?>
  </select>
  <?php //  Owner, 7 Dec 2026 — Business unit (only for people who see more than one). ?>
  <?php if (count($sbuOpts ?? []) > 1): ?>
  <select class="form-control" name="sbu" onchange="this.form.submit()" aria-label="<?= e(T('sbu')) ?>" style="max-width:220px">
    <option value="">Any <?= e(T('sbu')) ?></option>
    <?php foreach ($sbuOpts as $k => $v): ?><option value="<?= e($k) ?>" <?= ($fSbu ?? '') === (string)$k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
  </select>
  <?php endif; ?>
  <input class="form-control" type="month" name="month" value="<?= e($fMonth ?? '') ?>" title="Scheduled in this month" style="max-width:170px">
  <input class="form-control" type="date" name="from" value="<?= e($fFrom ?? '') ?>" title="Scheduled from" style="max-width:160px">
  <input class="form-control" type="date" name="to" value="<?= e($fTo ?? '') ?>" title="Scheduled to" style="max-width:160px">
  <label class="chk" style="align-self:center;white-space:nowrap"><input type="checkbox" name="unallocated" value="1" <?= !empty($fUnalloc)?'checked':'' ?> onchange="this.form.submit()"> Nobody allocated</label>
  <button class="btn secondary" type="submit">Search</button>
  <?php if ($q || $filter || !empty($fInsp) || !empty($fMonth) || !empty($fFrom) || !empty($fTo) || !empty($fOffice) || !empty($fUnalloc) || !empty($fSbu)): ?>
    <a class="btn secondary" href="/jobs">Clear</a>
  <?php endif; ?>
</form>

<div class="panel" style="padding:0;overflow:hidden">
  <?php if (!$rows): ?>
    <div style="text-align:center;padding:34px"><div style="font-size:32px">🗂</div>
      <p class="muted" style="margin:8px 0 0">No jobs yet. Allocate one from a <a href="/calls">call</a>.</p></div>
  <?php else: ?>
  <table class="dt">
    <thead><tr>
      <th>Job</th><th>Client</th><th>Inspector</th><th>Scheduled</th>
      <?php if ($seeCredit): ?><th class="num">Expected credit</th><?php endif; ?>
      <th class="num" title="Report turnaround: inspection end → report upload">TAT</th><th>Status</th><th></th>
    </tr></thead>
    <tbody>
    <?php foreach ($rows as $j):
      $end = $j['inspection_end_date'] ?: $j['scheduled_date'];
      $jCancelled = !empty($j['opk_cancelled']);
      $overdue = isset($j['opk_jobs_overdue']) ? (int)$j['opk_jobs_overdue'] === 1 : (!$j['closed_flag'] && $end && $end < $today);
      // money sub-status (only meaningful once closed)
      $money = '';
      if ($j['closed_flag']) {
        if (empty($j['invoice_raised'])) $money = ['Unbilled','p-warn'];
        elseif (empty($j['payment_received'])) $money = ['Awaiting pay','p-info'];
        else $money = ['Paid','p-ok'];
      }
    ?>
      <tr>
        <?php //  Owner, 7 Dec 2026 — the call it belongs to, beside the job number. ?>
        <td><a href="/job?id=<?= (int)$j['id'] ?>"><b><?= e($j['job_code']) ?></b></a><?php if (!empty($j['call_code'])): ?><br><a class="muted" style="font-size:12px" href="/call?id=<?= (int)$j['call_id'] ?>"><?= e(Tl('call')) ?> <?= e($j['call_code']) ?></a><?php endif; ?></td>
        <td><?= e($j['client_disp'] ?: $j['client_name'] ?: '—') ?></td>
        <td><?php $rl = function_exists('tosrm_resource_label') ? tosrm_resource_label($j) : ($j['inspector_name'] ?: 'Unassigned'); ?><?= $rl !== 'Unassigned' ? e($rl) : '<span class="muted">—</span>' ?></td>
        <td><?= $j['scheduled_date'] ? ($overdue ? '<span class="down" style="font-weight:600">'.e($j['scheduled_date']).'</span>' : e($j['scheduled_date'])) : '<span class="muted">—</span>' ?></td>
        <?php if ($seeCredit): ?><td class="num"><?= $j['expected_credit'] ? fmoney($j['expected_credit']) : '<span class="muted">—</span>' ?></td><?php endif; ?>
        <td class="num"><?= $j['tat_days']===null ? '<span class="muted">—</span>' : (int)$j['tat_days'].'d' ?></td>
        <td>
          <?php if ($jCancelled): ?><span class="pill p-mut">Cancelled</span>
          <?php elseif ($j['closed_flag']): ?><span class="pill p-ok">Closed</span>
          <?php elseif ($overdue): ?><span class="pill p-bad">Overdue</span>
          <?php else: ?><span class="pill p-warn">Open</span><?php endif; ?>
          <?php if ($seeCredit && $money): ?><span class="pill <?= $money[1] ?>" style="margin-left:4px"><?= $money[0] ?></span><?php endif; ?>
          <?php $lk = $locks[(int)$j['id']] ?? null; ?>
          <?php if ($lk && $lk['locked']): ?>
            <span class="pill p-bad" style="margin-left:4px" title="<?= e(job_lock_text($lk)) ?>">🔒 Locked</span>
          <?php elseif ($lk && $lk['unlocked']): ?>
            <span class="pill p-info" style="margin-left:4px">Reopened</span>
          <?php elseif ($lk && !$j['closed_flag'] && $lk['left'] !== null && $lk['left'] <= 1): ?>
            <span class="pill p-warn" style="margin-left:4px" title="<?= e(job_lock_text($lk)) ?>">Closes <?= $lk['left'] === 0 ? 'today' : 'tomorrow' ?></span>
          <?php endif; ?>
        </td>
        <td style="white-space:nowrap">
          <a class="btn small secondary" href="/job?id=<?= (int)$j['id'] ?>">Open</a>
          <?php //  Owner, 29 Nov 2026 (bug fix) — Close is offered only to those the close
                //  screen admits (Master Admin, ops.job.close or the deputation's own
                //  engineer — lib/ops.php job-close) and never on a cancelled deputation. ?>
          <?php if (!$j['closed_flag'] && !($lk && $lk['locked']) && strtoupper((string)($j['stage'] ?? '')) !== 'CANCELLED'
                    && (is_master() || can('ops.job.close') || (function_exists('job_owned_by_me') && job_owned_by_me((int)$j['id'])))): ?><a class="btn small" href="/job-close?id=<?= (int)$j['id'] ?>">Close</a><?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>
