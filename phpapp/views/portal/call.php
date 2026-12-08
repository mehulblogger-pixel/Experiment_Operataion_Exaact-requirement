<h2 class="ptitle"><?= e($c['call_code']) ?></h2>
<p class="plead"><?= e(portal_call_state($c)) ?>.</p>

<div class="pcard">
  <div class="pscroll"><table class="ptable" style="margin:0">
    <tr><th style="width:38%">Type of inspection</th>
        <td><?= e(($c['inspection_type'] ?? '') === 'OTHER'
                  ? ($c['inspection_type_other'] ?: 'Other')
                  : (lk_options_or('inspection_type', INSPECTION_TYPES)[$c['inspection_type']] ?? '—')) ?></td></tr>
    <tr><th>Product</th><td><?= e((function_exists('pitem_call_label') ? pitem_call_label($c) : (lk_options_or('product', PRODUCT_CATS)[$c['product_category']] ?? '')) ?: '—') ?></td></tr>
    <tr><th>Contract</th><td><?= e($c['contract_number'] ?: 'Not yet recorded') ?></td></tr>
    <tr><th>We received it</th><td><?= e(fdate($c['call_received_date'])) ?></td></tr>
    <tr><th>You need it by</th><td><?= e(fdate($c['inspection_required_date'])) ?></td></tr>
    <?php if (!empty($c['inspection_dates'])): ?>
      <tr><th><?= e(T('job')) ?> dates</th><td><?= e(implode(', ', array_map('fdate',
            array_filter(array_map('trim', explode(',', (string)$c['inspection_dates']))))) ) ?></td></tr>
    <?php endif; ?>
  </table></div>
</div>

<h3 class="ptitle" style="font-size:16px"><?= e(TP('job')) ?></h3>
<?php if (!$jobs): ?>
  <p class="pempty">No engineer assigned yet. Our coordinators are arranging it.</p>
<?php else: ?>
<div class="pscroll"><table class="ptable">
  <thead><tr><th>Reference</th><th>Engineer</th><th>Scheduled</th><th>On site</th><th>Where it has got to</th></tr></thead>
  <tbody>
  <?php foreach ($jobs as $j): ?>
    <tr>
      <td><b><?= e($j['job_code']) ?></b></td>
      <td><?= e($j['inspector_name'] ?: 'Being assigned') ?></td>
      <td><?= e(fdate($j['scheduled_date'])) ?></td>
      <td><?= $j['inspection_start_date']
            ? e(fdate($j['inspection_start_date'])
                . ($j['inspection_end_date'] && $j['inspection_end_date'] !== $j['inspection_start_date']
                   ? ' to ' . fdate($j['inspection_end_date']) : ''))
            : '—' ?></td>
      <td><?= e(portal_job_state($j)) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>

<?php //  Owner, 8 Dec 2026 — "On site": arrival and leaving per engineer per day, and whether the arrival
      //  was within the site boundary. Times and a tick only — never the position (portal_site_presence()).
//  Owner, 8 Dec 2026 (N-57): the box is there as soon as an engineer is on the call — before the
//  first check-in it says so, rather than not being there at all.
$hasEngineer = !empty(array_filter($jobs ?? [], fn($j) => trim((string)($j['inspector_name'] ?? '')) !== ''));
if (empty($presence) && $hasEngineer): ?>
<h3 class="ptitle" style="font-size:16px">On site</h3>
<p class="pempty">No arrival recorded yet — the times appear here when the engineer checks in at your site on their phone.</p>
<?php endif;
if (!empty($presence)):
  $pw = ['IN' => ['✅ within the site boundary', 'ok'], 'OUT' => ['✗ outside the site boundary', 'bad'],
         'NOSITE' => ['site location not recorded', ''], 'NOLOC' => ['location not recorded', '']]; ?>
<h3 class="ptitle" style="font-size:16px">On site</h3>
<div class="pscroll"><table class="ptable">
  <thead><tr><th>Day</th><th>Engineer</th><th>Arrived</th><th>Left</th><th>At the site?</th></tr></thead>
  <tbody>
  <?php foreach ($presence as $o): [$wt, $wc] = $pw[$o['where']] ?? ['—', '']; ?>
    <tr>
      <td><?= e(fdate($o['day'])) ?><?= count(array_unique(array_column($presence, 'job_code'))) > 1 ? '<br><span style="font-size:12px;color:var(--muted)">' . e($o['job_code']) . '</span>' : '' ?></td>
      <td><?= e($o['name']) ?></td>
      <td><?= e($o['in'] ?: '—') ?></td>
      <td><?= $o['out'] !== '' ? e($o['out']) : '<span style="color:var(--muted)">' . e($o['out_note'] ?: '—') . '</span>' ?></td>
      <td><?= $wc !== '' ? '<b style="color:var(--' . $wc . ')">' . e($wt) . '</b>' : '<span style="color:var(--muted)">' . e($wt) . '</span>' ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<p class="pnote">Times are taken from our server when the engineer checks in and out on their phone at your site.
  “Within the site boundary” means the phone was inside the area set for this site.</p>
<?php endif; ?>
<p class="pnote">Reports for this work appear under <a href="/portal/reports">Reports</a> as soon as they are
  issued. A report that is still being written is not shown, because a draft is not a report.</p>
