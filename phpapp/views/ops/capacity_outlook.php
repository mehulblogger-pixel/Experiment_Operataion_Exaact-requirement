<?php
  // ==========================================================================
  //  Capacity outlook — owner, 3 Dec 2026: the owner's phone picture in the
  //  Operations-home look. Same address, same gate (ops_tosrm_admin), the same
  //  From / To / Show and the same week table (tosrm_capacity_horizon: free
  //  inspector-days, unallocated demand, gap, Tight / OK). Answer 2 adds, per week,
  //  the DEMAND DAYS of the calls waiting (each call's own dates; a half man-day
  //  counts ½) and the GAP IN DAYS (demand days − free days). Answer 4: an Office
  //  filter inside your own scope. Figures: lib/rescap.php rc_capacity().
  // ==========================================================================
  require_once __DIR__ . '/_sxw_ui.php';
  $weeks = !empty($weeks) ? $weeks : ($buckets ?? []);
  $sum = fn($k) => array_sum(array_map(fn($w) => (float)($w[$k] ?? 0), $weeks));
  $short = array_filter($weeks, fn($w) => (float)($w['gap_days'] ?? 0) > 0);
  $shortDays = array_sum(array_map(fn($w) => (float)$w['gap_days'], $short));
  $max = 1; foreach ($weeks as $w) $max = max($max, (float)($w['supply'] ?? 0), (float)($w['job'] ?? 0), (float)($w['demand_days'] ?? 0));
  $deskOff = function_exists('tosrm_office_scope') ? tosrm_office_scope() : 'ALL';
  if (!empty($fOffice) && function_exists('rc_office_scope')) $deskOff = rc_office_scope($deskOff, $fOffice);
  $waiting = function_exists('opk_count_calls') ? opk_count_calls('no_engineer', $deskOff) : 0;
  $signed = fn($v) => ((float)$v > 0 ? '+' : '') . rc_fmt_days($v);
  $wkDates = fn($w) => date('d', strtotime($w['from'])) . ' – ' . date('d M', strtotime($w['to']));
?>
<div class="rec sxw ox rc has-bn">
<?php sxw_nav('/capacity-outlook', 'operations'); ?>
<?php sxw_head('Capacity outlook', 'Free ' . Tl('engineer') . '-days against what is booked and what is waiting, week by week — plain counts you can trace.', 'chart'); ?>
<?php if (function_exists('sched_tabs')) sched_tabs('capacity-outlook'); ?>

<form method="get" action="/capacity-outlook" class="rc-f">
  <label>From<input type="date" name="from" value="<?= e($from) ?>"></label>
  <label>To<input type="date" name="to" value="<?= e($to) ?>"></label>
  <?php if (count($officeList ?? []) > 1): ?>
  <label><?= e(T('office')) ?><select name="office">
    <option value="">All my <?= e(Tlp('office')) ?></option>
    <?php foreach ($officeList as $o): ?><option value="<?= (int)$o['id'] ?>" <?= (int)($fOffice ?? 0) === (int)$o['id'] ? 'selected' : '' ?>><?= e($o['name']) ?></option><?php endforeach; ?>
  </select></label>
  <?php endif; ?>
  <button class="sxw-bt p" type="submit">Show</button>
</form>

<div class="sxw-kp" style="--n:4">
<?php
  sxw_kpi('ok', 'users', 'free', 'Free ' . Tl('engineer') . '-days', rc_fmt_days($sum('supply')), 'working days, nobody booked', '');
  sxw_kpi('info', 'brief', 'job', 'Days on ' . Tlp('job'), rc_fmt_days($sum('job')), 'already booked', '');
  sxw_kpi('warn', 'cal', 'demand', 'Demand days', rc_fmt_days($sum('demand_days')), 'from ' . (int)$waiting . ' ' . Tlp('call') . ' waiting for an ' . Tl('engineer'), '/calls?f=no_engineer');
  sxw_kpi($short ? 'bad' : 'ok', 'alert', 'gap', 'Days short', rc_fmt_days($shortDays), $short ? 'in ' . count($short) . ' week' . (count($short) === 1 ? '' : 's') . ' — demand above free days' : 'every week is covered', '');
?>
</div>

<?php if ($weeks): ?>
<?php rec_card_open('Week by week', 'chart', '<span class="rc-leg"><i class="f"></i>Free days<i class="j"></i>Days on ' . e(Tlp('job')) . '<i class="d"></i>Demand days</span>'); ?>
<div class="rc-bars" style="--n:<?= count($weeks) ?>" role="img" aria-label="Free days, days on <?= e(Tlp('job')) ?> and demand days per week">
<?php foreach ($weeks as $i => $w): ?>
  <div class="rc-bm"><div class="rc-bb">
    <span class="f" style="height:<?= round(100 * (float)($w['supply'] ?? 0) / $max) ?>%"><em><?= e(rc_fmt_days($w['supply'] ?? 0)) ?></em></span>
    <span class="j" style="height:<?= round(100 * (float)($w['job'] ?? 0) / $max) ?>%"><em><?= e(rc_fmt_days($w['job'] ?? 0)) ?></em></span>
    <span class="d" style="height:<?= round(100 * (float)($w['demand_days'] ?? 0) / $max) ?>%"><em><?= e(rc_fmt_days($w['demand_days'] ?? 0)) ?></em></span>
  </div><small>W<?= (int)($w['n'] ?? $i + 1) ?><br><?= e($wkDates($w)) ?></small></div>
<?php endforeach; ?>
</div>
<?php rec_card_close(); ?>
<?php endif; ?>

<?php rec_card_open('Week-wise outlook', 'cal'); ?>
<div class="rc-tw"><table class="rc-tbl">
  <thead><tr><th>Week</th><th>Free <?= e(Tl('engineer')) ?>-days</th><th>Unallocated demand</th><th>Gap</th><th>Demand days</th><th>Gap days</th><th>Signal</th></tr></thead>
  <tbody>
  <?php foreach ($weeks as $i => $b): ?>
  <tr<?= !empty($b['tight']) ? ' class="tight"' : '' ?>>
    <td class="nw" title="<?= e($b['label']) ?> · <?= e(fdate($b['from'])) ?> – <?= e(fdate($b['to'])) ?>"><b>W<?= (int)($b['n'] ?? $i + 1) ?></b><small><?= e($wkDates($b)) ?></small></td>
    <td><?= (int)$b['supply'] ?></td>
    <td><?= (int)$b['demand'] ?></td>
    <td><?= (int)$b['gap'] > 0 ? '+'.(int)$b['gap'] : (int)$b['gap'] ?></td>
    <td><?= e(rc_fmt_days($b['demand_days'] ?? 0)) ?></td>
    <td><?= (float)($b['gap_days'] ?? 0) > 0 ? '<b style="color:var(--bad)">' . e($signed($b['gap_days'])) . '</b>' : e($signed($b['gap_days'] ?? 0)) ?></td>
    <td><span class="sxw-due <?= !empty($b['tight']) ? 'p-bad' : 'p-ok' ?>"><?= !empty($b['tight']) ? 'Tight' : 'OK' ?></span></td>
  </tr>
  <?php endforeach; ?>
  <?php if (!$weeks): ?><tr><td colspan="7">No data in this window.</td></tr><?php endif; ?>
  </tbody>
</table></div>
<p class="rc-note">“Free <?= e(Tl('engineer')) ?>-days” counts available working days across resources in your scope (Sundays and holidays left out). “Unallocated demand” counts open <?= e(Tlp('call')) ?> whose required date falls in the week and which carry no assigned resource yet; “Gap” is that count minus the free days, and “Tight” means more such <?= e(Tlp('call')) ?> than free days. “Demand days” counts the same waiting <?= e(Tlp('call')) ?> in days, from each one's own dates — one day, a run of days, chosen dates or a pattern; a <?= e(Tl('call')) ?> sold per half man-day counts ½. “Gap days” is demand days minus free days: above zero, more days are wanted than there are free.</p>
<?php rec_card_close(); ?>

<div class="rc-acts">
  <?php if (can('ops.call.create') || is_master()): ?><a class="sxw-bt" href="/call-new"><?= rec_icon('plus', 's') ?><?= e(ucfirst(T_NEW('call'))) ?></a><?php endif; ?>
  <?php if (function_exists('job_allocate_role_can') && job_allocate_role_can()): ?><a class="sxw-bt p" href="/calls?f=no_engineer"><?= rec_icon('users', 's') ?>Allocate</a><?php endif; ?>
</div>
</div>
<?php sxw_script(); sxw_bottom('/capacity-outlook', null, 'operations'); ?>
