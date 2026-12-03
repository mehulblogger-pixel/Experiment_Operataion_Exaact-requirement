<?php // Operations registers — backlog, schedule & assignment — folded into the
      //  Operations home (formerly the separate Operations desk). Expects
      //  $backlog, $schedule, $assignments, $dataquality, $from, $to.
      //
      //  B9-1 — these four registers are the Operations home's length. The data
      //  layer already caps them (60 / 60 / 40 rows), but on a phone the B7
      //  responsive-table engine renders each row as a card (79–262px), so four
      //  full registers came to 46,666px — 82% of a 57,082px page.
      //
      //  So each register now shows its most recent rows inline and keeps the
      //  remainder one tap away in the SAME <details class="fold"> that B6 uses
      //  in 46 other views. Nothing is removed, nothing is re-queried, no row is
      //  unreachable, and the summary states exactly how many are behind it.
      //  The section ids (#backlog, #schedule, #assignments) are unchanged, so
      //  /ops-desk → /operations#backlog still lands where it always did.
?>
<div class="row-actions" style="margin-bottom:12px;display:flex;gap:8px;flex-wrap:wrap">
  <?php if (function_exists('sched_board_can') && sched_board_can()): ?><a class="btn secondary" href="/schedule">Scheduling board</a><?php endif; ?>
  <?php //  Owner, 29 Nov 2026 (bug fix) — offered only to those the screens admit
        //  (ops_tosrm_admin: Calls edit, coordinator level or Master Admin). ?>
  <?php if (can('mod.calls.edit') || (function_exists('is_coordinator_level') && is_coordinator_level()) || is_master()): ?>
  <a class="btn secondary" href="/recurring">Recurring</a>
  <a class="btn secondary" href="/sla-targets">SLA targets</a>
  <?php endif; ?>
</div>

<?php
// How many rows of each register are shown before the fold. Chosen so the first
// screenful of a register is useful on a phone; the rest is one tap away.
$regCap = 8;

// Render one register: the header row, the first $regCap rows, then — only when
// there are more — a fold holding every remaining row in an identical table.
// $rows is an array of complete <tr>…</tr> strings.
$regTable = function (array $rows, $headHtml, $emptyHtml) use ($regCap) {
    $open  = '<div style="overflow-x:auto"><table class="grid">' . $headHtml;
    $close = '</table></div>';
    if (!$rows) { echo $open . $emptyHtml . $close; return; }
    $head = array_slice($rows, 0, $regCap);
    $rest = array_slice($rows, $regCap);
    echo $open . implode('', $head) . $close;
    if ($rest) {
        echo '<details class="fold"><summary>Show the remaining ' . count($rest)
           . ' <span class="sub">of ' . count($rows) . ' shown here</span></summary>'
           . $open . implode('', $rest) . $close . '</details>';
    }
};
?>

<?= function_exists('opk_freq_health_html') ? opk_freq_health_html() : '' ?>
<?php if (!empty($dataquality)): ?>
<section class="card" style="margin-bottom:14px">
  <h2 style="margin:0 0 8px">Data-quality flags <span class="muted" style="font-size:13px">(advisory — complete or override on the call)</span></h2>
  <?php
  $rows = [];
  foreach ($dataquality as $dq) {
      $rows[] = '<tr><td><a href="/call?id=' . (int)$dq['call_id'] . '#ops">'
              . e($dq['call_code'] ?: ('#' . $dq['call_id'])) . '</a></td><td>'
              . e(implode(', ', $dq['flags'])) . '</td></tr>';
  }
  $regTable($rows, '<tr><th>Call</th><th>Missing before scheduling</th></tr>', '');
  ?>
</section>
<?php endif; ?>

<section class="card" style="margin-bottom:14px" id="backlog">
  <h2 style="margin:0 0 8px">Backlog</h2>
  <?php
  $rows = [];
  foreach (($backlog ?? []) as $b) {
      $rows[] = '<tr' . (!empty($b['overdue']) ? ' style="background:color-mix(in srgb,var(--bad) 6%,transparent)"' : '') . '>'
          . '<td><a href="/call?id=' . (int)$b['id'] . '#ops">' . e($b['call_code'] ?: ('#' . $b['id'])) . '</a></td>'
          . '<td>' . e($b['client_name'] ?: '—') . '</td>'
          . '<td>' . e(INSPECTION_TYPES[$b['inspection_type']] ?? $b['inspection_type']) . '</td>'
          . '<td>' . e($b['inspection_required_date'] ?: '—') . '</td>'
          . '<td style="text-align:right">' . ($b['age_days'] === null ? '—' : (int)$b['age_days']) . '</td>'
          . '<td>' . e($b['pending_reason']) . '</td>'
          . '<td>' . ($b['priority'] ? '<span class="badge">' . e($b['priority']) . '</span>' : '—') . '</td>'
          . '</tr>';
  }
  $regTable($rows,
      '<tr><th>Call</th><th>Client</th><th>Service</th><th>Required</th><th>Age (d)</th><th>Pending on</th><th>Priority</th></tr>',
      '<tr><td colspan="7">Nothing in the backlog — all caught up.</td></tr>');
  ?>
</section>

<section class="card" style="margin-bottom:14px" id="schedule">
  <h2 style="margin:0 0 8px">Schedule register <span class="muted" style="font-size:13px"><?= e($from ?? '') ?> → <?= e($to ?? '') ?></span></h2>
  <?php //  Owner, 3 Dec 2026 (answer 8): the Schedule register is its own page now
        //  (/schedule-register, the Register tab of the scheduling screens), so the same
        //  list is not kept in two places. Whoever that page would not admit (it takes the
        //  Capacity outlook's gate) still reads the list here, as before.
  if (function_exists('rc_capacity_can') && rc_capacity_can()): ?>
  <p style="margin:0"><?= count($schedule ?? []) ?> <?= e(count($schedule ?? []) === 1 ? Tl('job') : Tlp('job')) ?> scheduled in this window.
    <a class="btn secondary" href="/schedule-register?from=<?= e($from ?? '') ?>&amp;to=<?= e($to ?? '') ?>#rgList">Open the Schedule register</a></p>
  <p class="sub" style="margin:6px 0 0">Week by week, by <?= e(Tl('client')) ?> and by <?= e(Tl('engineer')) ?>, with demand, booked and free days — and the full list.</p>
  <?php else:
  $rows = [];
  foreach (($schedule ?? []) as $s) {
      $rows[] = '<tr>'
          . '<td>' . e($s['scheduled_date'] ?: '—') . '</td>'
          . '<td><a href="/job?id=' . (int)$s['job_id'] . '#assign">' . e($s['job_code']) . '</a></td>'
          . '<td>' . e($s['client_name'] ?: '—') . '</td>'
          . '<td>' . e(INSPECTION_TYPES[$s['inspection_type']] ?? $s['inspection_type']) . '</td>'
          . '<td>' . e(function_exists('tosrm_resource_label') ? tosrm_resource_label($s) : ($s['inspector_name'] ?: 'Unassigned')) . '</td>'
          . '<td>' . e(function_exists('tosrm_assign_label') ? tosrm_assign_label($s['assign_state'] ?? '') : ($s['assign_state'] ?: '—')) . '</td>'
          . '<td>' . e(function_exists('tosrm_accept_label') ? tosrm_accept_label($s['accept_state'] ?? '') : ($s['accept_state'] ?: '—')) . '</td>'
          . '<td><span class="badge">' . e(function_exists('job_stage_label') ? job_stage_label($s) : '') . '</span></td>'
          . '</tr>';
  }
  $regTable($rows,
      '<tr><th>Date</th><th>' . e(TH('job')) . '</th><th>Client</th><th>Service</th><th>Resource</th><th>Hold</th><th>Acceptance</th><th>Stage</th></tr>',
      '<tr><td colspan="8">No scheduled work in this window.</td></tr>');
  endif; ?>
</section>

<section class="card" id="assignments">
  <h2 style="margin:0 0 8px">Assignment register</h2>
  <?php
  $rows = [];
  foreach (($assignments ?? []) as $a) {
      $rows[] = '<tr>'
          . '<td><a href="/job?id=' . (int)$a['job_id'] . '#assign">' . e($a['job_code']) . '</a></td>'
          . '<td>' . e($a['inspector_name'] ?: '—') . '</td>'
          . '<td>' . e($a['client_name'] ?: '—') . '</td>'
          . '<td>' . e(INSPECTION_TYPES[$a['inspection_type']] ?? $a['inspection_type']) . '</td>'
          . '<td>' . e($a['scheduled_date'] ?: '—') . '</td>'
          //  Owner, 29 Nov 2026 (bug fix) — labels, as the schedule register shows them, not raw codes.
          . '<td>' . e(function_exists('tosrm_assign_label') ? tosrm_assign_label($a['assign_state'] ?? '') : ($a['assign_state'] ?: '—')) . '</td>'
          . '<td>' . e(function_exists('tosrm_accept_label') ? tosrm_accept_label($a['accept_state'] ?? '') : ($a['accept_state'] ?: '—')) . (trim((string)$a['accept_reason']) !== '' ? ' · ' . e($a['accept_reason']) : '') . '</td>'
          . '</tr>';
  }
  $regTable($rows,
      '<tr><th>' . e(TH('job')) . '</th><th>Resource</th><th>Client</th><th>Service</th><th>Date</th><th>Hold</th><th>Acceptance</th></tr>',
      '<tr><td colspan="7">No assignments yet.</td></tr>');
  ?>
</section>
