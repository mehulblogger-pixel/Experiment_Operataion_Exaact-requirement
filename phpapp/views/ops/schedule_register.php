<?php
  // ==========================================================================
  //  Schedule register — owner, 3 Dec 2026 (picture 1, answers 2, 3, 4 and 8).
  //  Its own page (/schedule-register) under the Capacity outlook's gate. A
  //  "booking" is a deputation with a person on it; Held = Tentative, Booked =
  //  Confirmed (jobs.assign_state). Week by week: Demand days (calls waiting, from
  //  their own dates) · Booked days · Free days, and OK · Partial · Shortage.
  //  "Project" is the client (answer 3). The "List" tab is the Schedule register
  //  that used to sit inside the Operations home, so that list lives in one place.
  //  Figures: lib/rescap.php (rc_capacity, rc_bookings, rc_register_weeks).
  // ==========================================================================
  require_once __DIR__ . '/_sxw_ui.php';
  $weeks = $weeks ?? []; $book = $book ?? []; $schedule = $schedule ?? []; $pending = $pending ?? [];
  $days = array_sum(array_column($book, 'days_in'));
  $stPill = fn($held) => $held ? '<span class="sxw-due p-warn">Held</span>' : '<span class="sxw-due p-ok">Booked</span>';
  $wkDates = fn($w) => date('d', strtotime($w['from'])) . ' – ' . date('d M', strtotime($w['to']));
  $who = fn($j) => function_exists('tosrm_resource_label') ? tosrm_resource_label($j) : ($j['inspector_name'] ?: ($j['subcon_agency'] ?: '—'));
  $canAlloc = function_exists('job_allocate_role_can') && job_allocate_role_can();
  $shortWeeks = array_values(array_filter($weeks, fn($w) => ($w['signal'] ?? 'OK') !== 'OK'));
?>
<div class="rec sxw ox rc has-bn">
<?php sxw_nav('/schedule-register', 'operations'); ?>
<?php sxw_head('Schedule register', TP('job') . ' booked week by week — demand, booked and free days, by ' . Tl('client') . ' and by ' . Tl('engineer') . '.', 'list'); ?>
<?php if (function_exists('sched_tabs')) sched_tabs('schedule-register'); ?>

<div class="sxw-kp" style="--n:4">
<?php
  sxw_kpi('info', 'file', 'calls', 'Open ' . Tlp('call'), (string)(int)($openCalls ?? 0), 'in your ' . Tlp('office'), '/calls');
  sxw_kpi('ok', 'brief', 'book', TP('job') . ' booked', (string)count($book), fdate($from) . ' – ' . fdate($to), '');
  sxw_kpi('info', 'users', 'days', Tl('engineer') . '-days booked', rc_fmt_days($days), 'in the period', '');
  sxw_kpi('warn', 'cal', 'wait', 'Waiting for an ' . Tl('engineer'), (string)(int)($waiting ?? 0), Tlp('call') . ' with nobody on them', '/calls?f=no_engineer');
?>
</div>

<form method="get" action="/schedule-register" class="rc-f">
  <label>From<input type="date" name="from" value="<?= e($from) ?>"></label>
  <label>To<input type="date" name="to" value="<?= e($to) ?>"></label>
  <?php if (count($officeList ?? []) > 1): ?>
  <label><?= e(T('office')) ?><select name="office">
    <option value="">All my <?= e(Tlp('office')) ?></option>
    <?php foreach ($officeList as $o): ?><option value="<?= (int)$o['id'] ?>" <?= (int)($fOffice ?? 0) === (int)$o['id'] ? 'selected' : '' ?>><?= e($o['name']) ?></option><?php endforeach; ?>
  </select></label>
  <?php endif; ?>
  <label>Status<select name="st">
    <option value="">All</option>
    <option value="BOOKED" <?= ($held ?? '') === 'BOOKED' ? 'selected' : '' ?>>Booked</option>
    <option value="HELD" <?= ($held ?? '') === 'HELD' ? 'selected' : '' ?>>Held</option>
  </select></label>
  <button class="sxw-bt p" type="submit">Show</button>
</form>

<nav class="sxw-tabs" data-sxw-tabs aria-label="How to group">
  <button type="button" data-for="rgWeek" class="on">By week</button>
  <button type="button" data-for="rgClient">By <?= e(Tl('client')) ?></button>
  <button type="button" data-for="rgEng">By <?= e(Tl('engineer')) ?></button>
  <button type="button" data-for="rgList">List <em><?= count($schedule) ?></em></button>
</nav>

<?php rec_card_open('', '', '', 'id="rgWeek"'); ?>
<div class="rc-tw"><table class="rc-tbl">
  <thead><tr><th>Week · <?= e(Tl('client')) ?></th><th>Demand</th><th>Booked</th><th>Free</th><th>Status</th></tr></thead>
  <tbody>
  <?php foreach ($weeks as $w): ?>
    <tr class="wk"><td>W<?= (int)$w['n'] ?>: <?= e($wkDates($w)) ?><small><?= count($w['jobs']) ?> <?= e(count($w['jobs']) === 1 ? Tl('job') : Tlp('job')) ?></small></td>
      <td><?= e(rc_fmt_days($w['demand_days'])) ?></td><td><?= e(rc_fmt_days($w['booked_days'])) ?></td><td><?= (int)$w['free'] ?></td>
      <td><?= rc_signal_pill($w['signal']) ?></td></tr>
    <?php $byC = []; foreach ($w['jobs'] as $j) $byC[$j['client_name'] ?: '—'][] = $j;
      ksort($byC, SORT_NATURAL | SORT_FLAG_CASE);
      foreach ($byC as $cn => $js): $cd = array_sum(array_column($js, 'wk_days')); $h = in_array('TENTATIVE', array_column($js, 'held'), true); ?>
    <tr><td><?= e($cn) ?><small><?= e(implode(', ', array_map(fn($j) => $j['job_code'], $js))) ?></small></td><td></td><td><?= e(rc_fmt_days($cd)) ?></td><td></td><td><?= $stPill($h) ?></td></tr>
    <?php endforeach; ?>
  <?php endforeach; ?>
  <?php if (!$weeks): ?><tr><td colspan="5">No weeks in this window.</td></tr><?php endif; ?>
  </tbody>
</table></div>
<p class="rc-note">Days, week by week. <b>Demand</b>: the <?= e(Tlp('call')) ?> waiting for an <?= e(Tl('engineer')) ?>, from each one's own dates (a half man-day counts ½). <b>Booked</b>: <?= e(Tlp('job')) ?> with a person on them. <b>Free</b>: <?= e(Tl('engineer')) ?>-days nobody is booked on (working days only). <b>OK</b> — the free days cover the demand; <b>Partial</b> — they cover some of it; <b>Shortage</b> — none of it.</p>
<?php rec_card_close(); ?>

<?php rec_card_open('', '', '', 'id="rgClient" hidden'); $byC = []; foreach ($book as $j) $byC[$j['client_name'] ?: '—'][] = $j; ksort($byC, SORT_NATURAL | SORT_FLAG_CASE); ?>
  <?php if (!$byC): ?><p class="muted" style="margin:0">Nothing booked in this period.</p><?php endif; ?>
  <?php foreach ($byC as $cn => $js): ?>
    <div class="rc-pc" style="grid-template-columns:minmax(0,1fr) auto"><div style="min-width:0"><b><?= e($cn) ?></b><small><?= count($js) ?> <?= e(count($js) === 1 ? Tl('job') : Tlp('job')) ?> · <?= e(rc_fmt_days(array_sum(array_column($js, 'days_in')))) ?> days · <?= e(implode(', ', array_map(fn($j) => $j['job_code'], $js))) ?></small></div>
      <div class="rc-r"><?= $stPill(in_array('TENTATIVE', array_column($js, 'held'), true)) ?></div></div>
  <?php endforeach; ?>
<?php rec_card_close(); ?>

<?php rec_card_open('', '', '', 'id="rgEng" hidden'); $byE = []; foreach ($book as $j) $byE[$who($j)][] = $j; ksort($byE, SORT_NATURAL | SORT_FLAG_CASE); ?>
  <?php if (!$byE): ?><p class="muted" style="margin:0">Nothing booked in this period.</p><?php endif; ?>
  <?php foreach ($byE as $en => $js): ?>
    <div class="rc-pc" style="grid-template-columns:minmax(0,1fr) auto"><div style="min-width:0"><b><?= e($en) ?></b><small><?= e(implode(', ', array_map(fn($j) => $j['job_code'] . ' (' . fdate($j['in_dates'][0]) . ($j['held'] === 'TENTATIVE' ? ', held' : '') . ')', $js))) ?></small></div>
      <div class="rc-r"><b><?= e(rc_fmt_days(array_sum(array_column($js, 'days_in')))) ?></b><small>days</small></div></div>
  <?php endforeach; ?>
<?php rec_card_close(); ?>

<?php //  The Schedule register list (moved here from the Operations home, owner answer 8):
      //  every deputation dated in the period — same rows, same columns, same labels. ?>
<?php rec_card_open('', '', '', 'id="rgList" hidden'); ?>
<div class="rc-tw" id="schedule"><table class="rc-tbl">
  <thead><tr><th>Date</th><th class="l"><?= e(TH('job')) ?></th><th class="l"><?= e(T('client')) ?></th><th class="l">Service</th><th class="l">Resource</th><th class="l">Hold</th><th class="l">Acceptance</th><th class="l">Stage</th></tr></thead>
  <tbody>
  <?php foreach ($schedule as $s): ?>
    <tr><td><?= e($s['scheduled_date'] ? fdate($s['scheduled_date']) : '—') ?></td>
      <td class="l"><a href="/job?id=<?= (int)$s['job_id'] ?>#assign"><?= e($s['job_code']) ?></a></td>
      <td class="l"><?= e($s['client_name'] ?: '—') ?></td>
      <td class="l"><?= e(INSPECTION_TYPES[$s['inspection_type']] ?? $s['inspection_type']) ?></td>
      <td class="l"><?= e(function_exists('tosrm_resource_label') ? tosrm_resource_label($s) : ($s['inspector_name'] ?: 'Unassigned')) ?></td>
      <td class="l"><?= e(function_exists('tosrm_assign_label') ? tosrm_assign_label($s['assign_state'] ?? '') : ($s['assign_state'] ?: '—')) ?></td>
      <td class="l"><?= e(function_exists('tosrm_accept_label') ? tosrm_accept_label($s['accept_state'] ?? '') : ($s['accept_state'] ?: '—')) ?></td>
      <td class="l"><span class="sxw-due p-mut"><?= e(function_exists('job_stage_label') ? job_stage_label($s) : '') ?></span></td></tr>
  <?php endforeach; ?>
  <?php if (!$schedule): ?><tr><td colspan="8">No scheduled work in this window.</td></tr><?php endif; ?>
  </tbody>
</table></div>
<p class="rc-note"><?= e(TP('job')) ?> whose scheduled date falls between <?= e(fdate($from)) ?> and <?= e(fdate($to)) ?>.</p>
<?php rec_card_close(); ?>

<?php rec_card_open('Needs attention', 'alert', '<a class="sxw-bt" href="/calls?f=no_engineer">View all</a>'); ?>
  <?php foreach (array_slice($pending, 0, 3) as $r): ?>
    <div class="ox-row"><div class="c"><b><?= e($r['call_code']) ?></b><small><?= e($r['client_name'] ?? '') ?></small></div>
      <div class="s"><small>Needed by <?= e(fdate($r['inspection_required_date'] ?? '')) ?></small></div><span></span>
      <?php if ($canAlloc): ?><a class="sxw-bt p" href="/job-new?call=<?= (int)$r['id'] ?>">Allocate</a><?php else: ?><a class="sxw-bt" href="/call?id=<?= (int)$r['id'] ?>">Open</a><?php endif; ?></div>
  <?php endforeach; ?>
  <?php foreach ($shortWeeks as $w): ?>
    <div class="ox-row"><div class="c"><b>W<?= (int)$w['n'] ?> (<?= e($wkDates($w)) ?>) — <?= $w['signal'] === 'SHORTAGE' ? 'shortage' : 'partly covered' ?></b><small><?= e(rc_fmt_days($w['demand_days'])) ?> demand days, <?= (int)$w['free'] ?> free days</small></div><span></span><span></span>
      <a class="sxw-bt" href="/schedule?from=<?= e($w['from']) ?>&amp;to=<?= e($w['to']) ?>">Plan</a></div>
  <?php endforeach; ?>
  <?php if (!$pending && !$shortWeeks): ?><p class="muted" style="margin:0">Nothing needs attention.</p><?php endif; ?>
<?php rec_card_close(); ?>
</div>
<?php sxw_script(); sxw_bottom('/schedule-register', null, 'operations'); ?>
