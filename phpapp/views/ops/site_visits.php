<?php
// Site visits register (owner, 7 Dec 2026): every marketing visit — who went, whom they met, when,
// for how long, why, what was said, what happens next. Everybody sees their own; the "Sales reports"
// view tick shows everyone's in the person's branches (sv_rows(), lib/sitevisit.php).
require_once __DIR__ . '/_sxw_ui.php';
$q = fn($k) => e((string) ($f[$k] ?? ''));
$exp = '/site-visits?' . http_build_query(array_filter($f, fn($x) => $x !== '' && $x !== 0) + ['export' => 'csv']);
$right = '<div class="sxw-ctl">' . ($canLog ? '<a class="sxw-bt pri" href="/sales-visit">+ New site visit</a>' : '') . '<a class="sxw-bt" href="' . e($exp) . '">Download (Excel)</a></div>';
$mins = 0; $vp = []; $cos = [];
foreach ($rows as $r) { $mins += sv_minutes($r['time_in'], $r['time_out']); $vp[(int) $r['user_id']] = 1; $cos[mb_strtolower(trim((string) $r['company_name']))] = 1; }
?>
<div class="rec sxw has-bn sv-reg">
  <?php sxw_nav('/site-visits'); ?>
  <?php sxw_head('Site visits', $seesAll ? 'Every visit in your offices — whom they met, when, why and what happens next.' : 'Your own visits. People who read Sales reports see everyone\'s.', 'pin', $right); ?>

  <form method="get" action="/site-visits" class="rec-card sv-filters">
    <div class="form-grid">
      <div class="ff"><label for="svf-from">From</label><input class="form-control" type="date" name="from" id="svf-from" value="<?= $q('from') ?>"></div>
      <div class="ff"><label for="svf-to">To</label><input class="form-control" type="date" name="to" id="svf-to" value="<?= $q('to') ?>"></div>
      <?php if ($seesAll): ?>
      <div class="ff"><label for="svf-user">Visited by</label><select class="form-control" name="user" id="svf-user"><option value="0">Everyone</option>
        <?php foreach ($people as $pid => $pn): ?><option value="<?= (int) $pid ?>"<?= (int) $f['user'] === (int) $pid ? ' selected' : '' ?>><?= e($pn) ?></option><?php endforeach; ?></select></div>
      <?php if (count($offices) > 1): ?>
      <div class="ff"><label for="svf-off">Office</label><select class="form-control" name="office" id="svf-off"><option value="0">All my offices</option>
        <?php foreach ($offices as $o): ?><option value="<?= (int) $o['id'] ?>"<?= (int) $f['office'] === (int) $o['id'] ? ' selected' : '' ?>><?= e($o['name']) ?></option><?php endforeach; ?></select></div>
      <?php endif; endif; ?>
      <div class="ff"><label for="svf-pur">Purpose</label><select class="form-control" name="purpose" id="svf-pur"><option value="">Any</option>
        <?php foreach ($purposes as $k => $lab): ?><option value="<?= e($k) ?>"<?= $f['purpose'] === $k ? ' selected' : '' ?>><?= e($lab) ?></option><?php endforeach; ?></select></div>
      <div class="ff"><label for="svf-q">Search</label><input class="form-control" name="q" id="svf-q" value="<?= $q('q') ?>" placeholder="Company, person, place, words"></div>
    </div>
    <div class="form-actions"><button class="btn small" type="submit">Show</button> <a class="btn small secondary" href="/site-visits">Clear</a></div>
  </form>

  <div class="sv-kpis">
    <div class="sv-kpi"><b><?= count($rows) ?></b><span>visits</span></div>
    <div class="sv-kpi"><b><?= count($cos) ?></b><span>companies</span></div>
    <?php if ($seesAll): ?><div class="sv-kpi"><b><?= count($vp) ?></b><span>people visiting</span></div><?php endif; ?>
    <div class="sv-kpi"><b><?= $mins ? floor($mins / 60) . ' h ' . ($mins % 60) . ' m' : '—' ?></b><span>time at customers</span></div>
  </div>

  <?php if (!$rows): ?>
    <section class="rec-card"><p class="muted" style="margin:0">No site visits in these dates.<?= $canLog ? ' Record one with <b>+ New site visit</b> — on the phone at the customer, or afterwards.' : '' ?></p></section>
  <?php else: ?>
  <section class="rec-card">
    <div class="rec-scroll"><table class="rec-tbl sv-tbl">
      <thead><tr><th>Date · time</th><?php if ($seesAll): ?><th>Visited by</th><?php endif; ?><th>Company · place</th><th>Met</th><th>Purpose · discussed</th><th>Next step</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): $m = sv_minutes($r['time_in'], $r['time_out']);
            $href = $r['deal_id'] ? '/opportunity?id=' . (int) $r['deal_id'] : ($r['lead_id'] ? '/lead?id=' . (int) $r['lead_id'] : ($r['partner_id'] ? '/client?id=' . (int) $r['partner_id'] : '')); ?>
        <tr<?= (int) $saved === (int) $r['id'] ? ' class="sv-new"' : '' ?>>
          <td data-label="Date"><b><?= e(fdate($r['visit_date'])) ?></b><br><span class="muted"><?= e($r['time_in']) ?><?= $r['time_out'] !== '' ? '–' . e($r['time_out']) : '' ?><?= $m ? ' · ' . ($m >= 60 ? floor($m / 60) . ' h ' : '') . ($m % 60) . ' m' : '' ?></span></td>
          <?php if ($seesAll): ?><td data-label="Visited by"><?= e($r['created_by']) ?><br><span class="muted"><?= e((string) $r['office_name']) ?></span></td><?php endif; ?>
          <td data-label="Company"><?= $href !== '' ? '<a href="' . e($href) . '">' . e($r['company_name']) . '</a>' : e($r['company_name']) ?>
            <?php if ($r['place'] !== ''): ?><br><span class="muted"><?= e($r['place']) ?></span><?php endif; ?>
            <?php if ($r['lat'] !== null && $r['lat'] !== ''): ?><br><a class="muted" href="https://www.google.com/maps?q=<?= e($r['lat'] . ',' . $r['lon']) ?>" target="_blank" rel="noopener">📍 location (±<?= (int) $r['accuracy'] ?> m)</a>
            <?php else: ?><br><span class="muted">no location</span><?php endif; ?></td>
          <td data-label="Met"><b><?= e($r['met_name']) ?></b><?= $r['met_designation'] !== '' ? '<br>' . e($r['met_designation']) : '' ?>
            <?= $r['met_phone'] !== '' ? '<br><span class="muted">' . e($r['met_phone']) . '</span>' : '' ?><?= $r['met_email'] !== '' ? '<br><span class="muted">' . e($r['met_email']) . '</span>' : '' ?>
            <?php foreach ((json_decode((string) ($r['met_more'] ?? ''), true) ?: []) as $m): ?>
              <div style="margin-top:6px"><b><?= e($m['name'] ?? '') ?></b><?= ($m['designation'] ?? '') !== '' ? '<br>' . e($m['designation']) : '' ?>
                <?= ($m['phone'] ?? '') !== '' ? '<br><span class="muted">' . e($m['phone']) . '</span>' : '' ?><?= ($m['email'] ?? '') !== '' ? '<br><span class="muted">' . e($m['email']) . '</span>' : '' ?></div>
            <?php endforeach; ?></td>
          <td data-label="Discussed"><span class="pill p-info"><?= e(sv_purpose_label($r['purpose'])) ?></span><br><?= nl2br(e((string) $r['summary'])) ?></td>
          <td data-label="Next"><?= e((string) $r['next_step']) ?><?= $r['next_on'] !== '' ? '<br><span class="muted">by ' . e(fdate($r['next_on'])) . '</span>' : '' ?></td>
          <td><?php if (!empty($r['has_card'])): ?><a class="btn small secondary" href="/site-visit-card?id=<?= (int) $r['id'] ?>" target="_blank" rel="noopener">Card</a><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  </section>
  <?php endif; ?>
</div>
