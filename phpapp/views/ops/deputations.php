<?php
  // ==========================================================================
  //  Operations → Projects: every long-term deputation (owner, 7 Dec 2026).
  //  "Only long term deputations shall be shown as a separate project deputation tab under
  //   operations wherein all long deputations with client, deputed person name, discipline,
  //   from, to and other details in list with filters like ending soon and so on."
  //  A deputation is a Resident / site posting (pdso_type_sql(), lib/pdso.php) — man-day
  //  inspections never appear here. "Person leaving" (lib/deprelief.php) is listed below the
  //  register; the site-operations parts (waiting cards, manpower plan) are kept as they were.
  //  Every figure and right comes from ops_pdso(); this file only lays it out.
  // ==========================================================================
  require_once __DIR__ . '/_sxw_ui.php';
  $lbl = fn($code) => $statuses[$code] ?? ($code ?: '—');
  $tone = function ($code) {
      return in_array($code, ['SUSPENDED', 'REPLACEMENT_REQ', 'CANCELLED'], true) ? 'p-bad'
           : (in_array($code, ['ACTIVE', 'MOBILIZED'], true) ? 'p-ok' : 'p-mut');
  };
  $fmtDate = fn($s) => $s ? date('d M Y', strtotime($s)) : '—';
  $qs = fn(array $over) => '/deputations?' . http_build_query(array_filter(array_merge([
          'show' => $f['show'], 'within' => $win, 'client' => $f['client_id'] ?: '', 'person' => $f['inspector_id'] ?: '',
          'discipline' => $f['trade_id'] ?: '', 'office' => $f['office_id'] ?: '', 'status' => $f['status'], 'q' => $f['q'],
          'from' => $f['from'], 'to' => $f['to']], $over), fn($v) => $v !== '' && $v !== 0 && $v !== null));
  $exp = $qs(['export' => 'csv']);
  $right = '<div class="sxw-ctl"><a class="sxw-bt" href="' . e($exp) . '">Download (Excel)</a></div>';
  $days = function ($r) {
      if (!$r['is_open']) return ['closed', 'p-mut'];
      if ($r['days_left'] === null) return ['no end date', 'p-mut'];
      if ($r['days_left'] < 0) return ['ended ' . abs($r['days_left']) . ' day' . (abs($r['days_left']) === 1 ? '' : 's') . ' ago', 'p-bad'];
      if ($r['days_left'] === 0) return ['ends today', 'p-bad'];
      return [$r['days_left'] . ' day' . ($r['days_left'] === 1 ? '' : 's') . ' left', $r['days_left'] <= 7 ? 'p-bad' : ($r['days_left'] <= 30 ? 'p-warn' : 'p-ok')];
  };
  $chip = fn($key, $label, $n) => '<a class="dp-chip' . ($f['show'] === $key ? ' on' : '') . '" href="' . e($qs(['show' => $key])) . '">' . e($label) . ($n !== null ? ' <b>' . (int)$n . '</b>' : '') . '</a>';
?>
<div class="rec sxw has-bn dp-reg">
  <?php sxw_nav('/deputations', 'operations'); ?>
  <?php sxw_head('Project deputations', 'Long-term deputations (Resident / site posting) — who is where, until when, and anyone leaving. Man-day inspections are not listed here.', 'brief', $right); ?>

  <div class="sxw-kp">
    <?php sxw_kpi('info', 'brief', 'open', 'Running', (string)$cnt['open'], 'open deputations', $qs(['show' => 'open']));
          sxw_kpi($cnt['ending'] ? 'warn' : 'ok', 'cal', 'ending', 'Ending soon', (string)$cnt['ending'], 'within ' . pdso_ending_windows()[$win], $qs(['show' => 'ending']));
          sxw_kpi($cnt['ended'] ? 'bad' : 'ok', 'alert', 'ended', 'End date passed', (string)$cnt['ended'], 'still open — extend or close', $qs(['show' => 'ended']));
          sxw_kpi($relief ? 'warn' : 'ok', 'users', 'leaving', 'Person leaving', (string)count($relief), 'reliever or replacement', '#relief'); ?>
  </div>

  <form method="get" action="/deputations" class="rec-card dp-filters">
    <div class="dp-chips" role="group" aria-label="Show">
      <?= $chip('open', 'Running', $cnt['open']) ?><?= $chip('ending', 'Ending soon', $cnt['ending']) ?><?= $chip('ended', 'End date passed', $cnt['ended']) ?><?= $chip('all', 'All, with closed', null) ?>
    </div>
    <input type="hidden" name="show" value="<?= e($f['show']) ?>">
    <div class="form-grid">
      <div class="ff"><label for="dp-win">Ending within</label><select class="form-control" name="within" id="dp-win">
        <?php foreach (pdso_ending_windows() as $k => $l): ?><option value="<?= (int)$k ?>"<?= $win === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
      <div class="ff"><label for="dp-cl">Client</label><select class="form-control searchable" name="client" id="dp-cl"><option value="">Every client</option>
        <?php foreach ($clientsForPlan as $c): ?><option value="<?= (int)$c['id'] ?>"<?= (int)$f['client_id'] === (int)$c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
      <div class="ff"><label for="dp-pe">Person</label><select class="form-control searchable" name="person" id="dp-pe"><option value="">Everyone</option>
        <?php foreach ($people as $pid => $pn): ?><option value="<?= (int)$pid ?>"<?= (int)$f['inspector_id'] === (int)$pid ? ' selected' : '' ?>><?= e($pn) ?></option><?php endforeach; ?></select></div>
      <div class="ff"><label for="dp-di">Discipline</label><select class="form-control" name="discipline" id="dp-di"><option value="">Every discipline</option>
        <?php foreach ($trades as $tid => $tn): ?><option value="<?= (int)$tid ?>"<?= (int)$f['trade_id'] === (int)$tid ? ' selected' : '' ?>><?= e($tn) ?></option><?php endforeach; ?></select></div>
      <?php if (count($offices) > 1): ?>
      <div class="ff"><label for="dp-of"><?= e(T('office')) ?></label><select class="form-control" name="office" id="dp-of"><option value="">All my <?= e(strtolower(Tlp('office'))) ?></option>
        <?php foreach ($offices as $o): ?><option value="<?= (int)$o['id'] ?>"<?= (int)$f['office_id'] === (int)$o['id'] ? ' selected' : '' ?>><?= e($o['name']) ?></option><?php endforeach; ?></select></div>
      <?php endif; ?>
      <div class="ff"><label for="dp-st">Status</label><select class="form-control" name="status" id="dp-st"><option value="">Any status</option>
        <?php foreach ($statuses as $code => $label): ?><option value="<?= e($code) ?>"<?= $f['status'] === $code ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
      <div class="ff"><label for="dp-fr">Running between</label><input class="form-control" type="date" name="from" id="dp-fr" value="<?= e($f['from']) ?>"></div>
      <div class="ff"><label for="dp-to">and</label><input class="form-control" type="date" name="to" id="dp-to" value="<?= e($f['to']) ?>"></div>
      <div class="ff ff-wide"><label for="dp-q">Search</label><input class="form-control" name="q" id="dp-q" value="<?= e($f['q']) ?>" placeholder="Deputation, call, client, person or site"></div>
    </div>
    <div class="form-actions"><button class="btn small" type="submit">Show</button> <a class="btn small secondary" href="/deputations?show=open">Clear</a></div>
  </form>

  <section class="rec-card">
    <h2 class="dp-h"><?= count($rows) ?> deputation<?= count($rows) === 1 ? '' : 's' ?></h2>
    <?php if (!$rows): ?>
      <p class="muted" style="margin:0">None match. A long-term deputation is an inspection <?= e(Tl('call')) ?> of type
        <b>Resident / site posting</b> — raise one from <?= e(Tlp('call')) ?>; a man-day inspection is never listed here.</p>
    <?php else: ?>
    <div class="rec-scroll"><table class="rec-tbl dp-tbl">
      <thead><tr><th>Deputation</th><th>Client · site</th><th>Person · discipline</th><th>From</th><th>To</th><th>Days left</th><th><?= e(T('office')) ?></th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): $st = (string)($r['dep_status'] ?? ''); [$dt, $dtc] = $days($r); ?>
        <tr>
          <td data-label="Deputation"><a href="/job?id=<?= (int)$r['id'] ?>"><b><?= e($r['job_code'] ?: ('#' . (int)$r['id'])) ?></b></a><?php if ($r['call_code']): ?><br><span class="muted"><?= e($r['call_code']) ?></span><?php endif; ?></td>
          <td data-label="Client · site"><?= e($r['client_name'] ?: '—') ?><?php if ($r['dep_site']): ?><br><span class="muted"><?= e($r['dep_site']) ?></span><?php endif; ?></td>
          <td data-label="Person · discipline"><b><?= e($r['person_name'] ?: 'Nobody yet') ?></b><?php if ($r['discipline'] !== ''): ?><br><span class="muted"><?= e($r['discipline']) ?></span><?php endif; ?></td>
          <td data-label="From"><?= e($fmtDate($r['inspection_start_date'] ?? '')) ?></td>
          <td data-label="To"><?= e($fmtDate($r['end_date'] ?? '')) ?></td>
          <td data-label="Days left"><span class="pill <?= $dtc ?>"><?= e($dt) ?></span></td>
          <td data-label="<?= e(T('office')) ?>"><?= e($r['office_name'] ?: '—') ?></td>
          <td data-label="Status"><?php if ($st !== ''): ?><span class="pill <?= $tone($st) ?>"><?= e($lbl($st)) ?></span><?php else: ?><span class="muted">—</span><?php endif; ?>
            <?= function_exists('mobilization_readiness_badge') ? mobilization_readiness_badge((int)$r['id']) : '' ?></td>
          <td class="dp-act"><a class="btn small secondary" href="/job?id=<?= (int)$r['id'] ?>">Open · change dates</a>
            <?php if ($canAct && $r['is_open']): ?><a class="btn small secondary" href="/job?id=<?= (int)$r['id'] ?>#relief">Person leaving</a><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </section>

  <section class="rec-card" id="relief">
    <h2 class="dp-h">Person leaving — reliever or replacement</h2>
    <?php if (!$relief): ?>
      <p class="muted" style="margin:0">Nobody is recorded as leaving. On a deputation, press <b>Person leaving</b> to record who
        is leaving and whether a reliever from our team takes over or a new person is recruited (Recruitment starts only after the
        deputation's manager approves).</p>
    <?php else: ?>
    <div class="rec-scroll"><table class="rec-tbl dp-tbl">
      <thead><tr><th>Deputation</th><th>Leaving</th><th>How it is filled</th><th>Where it stands</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($relief as $x): [$sg, $sgc] = $x['stage']; ?>
        <tr>
          <td data-label="Deputation"><a href="/job?id=<?= (int)$x['job_id'] ?>#relief"><b><?= e($x['job_code']) ?></b></a><br><span class="muted"><?= e($x['client_name']) ?></span></td>
          <td data-label="Leaving"><b><?= e($x['leaving_name']) ?></b><br><span class="muted">last day <?= e($fmtDate($x['last_day'])) ?> · <?= e(dep_relief_reasons()[$x['reason']] ?? $x['reason']) ?></span></td>
          <td data-label="How it is filled"><?= e(DEP_RELIEF_MODES[$x['mode']] ?? $x['mode']) ?><?php if ($x['hreq']): ?><br><span class="muted"><?= e($x['hreq']['req_no']) ?></span><?php endif; ?></td>
          <td data-label="Where it stands"><span class="pill <?= $sgc ?>"><?= e($sg) ?></span>
            <?php if (($x['hreq']['status'] ?? '') === 'REJECTED' && trim((string)($x['hreq']['decision_note'] ?? '')) !== ''): ?><br><span class="muted">“<?= e($x['hreq']['decision_note']) ?>” — <?= e($x['hreq']['decided_by']) ?></span><?php endif; ?></td>
          <td class="dp-act"><a class="btn small secondary" href="/job?id=<?= (int)$x['job_id'] ?>#relief">Open</a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </section>

<?php
  //  Kept from the site-operations dashboard (Phase 7): what is waiting, and the manpower plan.
  $wait = [];
  if ((int)$d['pending_approvals'])  $wait[] = ['✅', (int)$d['pending_approvals'], 'Attendance sign-offs waiting', 'warn'];
  if ((int)$d['overdue_actions'])    $wait[] = ['⏰', (int)$d['overdue_actions'], 'Site actions past their date', 'bad'];
  if ((int)$d['conflict_people'])    $wait[] = ['⚠', (int)$d['conflict_people'], 'People double-booked', 'bad'];
  if ((int)$d['demob_planned'])      $wait[] = ['📦', (int)$d['demob_planned'], 'Demobilizations coming up', 'warn'];
  if ((int)$d['suspended'])          $wait[] = ['⏸', (int)$d['suspended'], 'Postings suspended', 'warn'];
?>
<?php if ($wait): ?>
  <section class="rec-card"><h2 class="dp-h">Site operations waiting</h2>
  <div class="qcards">
    <?php foreach ($wait as [$ic, $n, $label, $t]): $cls = $t === 'bad' ? 'tone-bad' : ($t === 'warn' ? 'tone-warn' : 'tone-info'); ?>
      <div class="qcard <?= $cls ?>"><div class="qic"><?= $ic ?></div><div class="qn"><?= (int)$n ?></div><div class="ql"><?= e($label) ?></div></div>
    <?php endforeach; ?>
  </div></section>
<?php endif; ?>

<!-- Manpower plan & gap -->
<?php $canPlan = (function_exists('is_coordinator_level') && is_coordinator_level()) || (function_exists('is_master') && is_master()); ?>
<section class="rec-card" id="manpower">
  <h2 class="dp-h">Manpower plan &amp; gap</h2>
  <?php if ($manpower): ?>
    <div class="rec-scroll">
      <table class="rec-tbl">
        <thead><tr><th>Project</th><th>Position</th><th style="text-align:right">Required</th>
          <th style="text-align:right">Planned</th><th style="text-align:right">Mobilized</th>
          <th style="text-align:right">Gap</th><?php if ($canPlan): ?><th></th><?php endif; ?></tr></thead>
        <tbody>
        <?php foreach ($manpower as $m): $g = (int)$m['gap']; ?>
          <tr>
            <td><?= e($m['project']) ?: '—' ?></td>
            <td><?= e($m['position']) ?></td>
            <?php if ($canPlan): ?>
              <td colspan="3" style="text-align:right">
                <form method="post" action="/dep-manpower-update" style="display:inline-flex;gap:6px;align-items:center;justify-content:flex-end">
                  <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                  <input type="number" name="required" value="<?= (int)$m['required'] ?>" style="width:64px" title="Required">
                  <input type="number" name="planned" value="<?= (int)$m['planned'] ?>" style="width:64px" title="Planned">
                  <input type="number" name="mobilized" value="<?= (int)$m['mobilized'] ?>" style="width:64px" title="Mobilized">
                  <button class="btn small secondary" type="submit">Save</button>
                </form>
              </td>
            <?php else: ?>
              <td style="text-align:right;font-variant-numeric:tabular-nums"><?= (int)$m['required'] ?></td>
              <td style="text-align:right;font-variant-numeric:tabular-nums"><?= (int)$m['planned'] ?></td>
              <td style="text-align:right;font-variant-numeric:tabular-nums"><?= (int)$m['mobilized'] ?></td>
            <?php endif; ?>
            <td style="text-align:right;font-variant-numeric:tabular-nums"><?= $g > 0 ? '<span class="down">' . $g . '</span>' : '0' ?></td>
            <?php if ($canPlan): ?>
              <td><form method="post" action="/dep-manpower-del" style="display:inline" onsubmit="return confirm('Remove this position?')">
                <input type="hidden" name="id" value="<?= (int)$m['id'] ?>"><button class="btn small danger" type="submit" aria-label="Remove this position">✕</button></form></td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php else: ?>
    <p class="muted" style="margin:0 0 10px">No manpower plan yet<?= $canPlan ? ' — add positions below.' : '.' ?></p>
  <?php endif; ?>
  <?php if ($canPlan): ?>
    <details style="margin-top:12px"><summary>➕ Add a position to the plan</summary>
      <form method="post" action="/dep-manpower-add" class="form-grid" style="margin-top:8px;max-width:760px">
        <div class="ff"><label>Client
          <select class="form-control" name="client_id"><option value="0">— none —</option>
            <?php foreach ($clientsForPlan ?? [] as $cl): ?><option value="<?= (int)$cl['id'] ?>"><?= e($cl['name']) ?></option><?php endforeach; ?>
          </select></label></div>
        <div class="ff"><label>Project <input class="form-control" type="text" name="project" placeholder="e.g. Alpha"></label></div>
        <div class="ff"><label>Position <input class="form-control" type="text" name="position" required placeholder="e.g. QC Inspector"></label></div>
        <div class="ff"><label>Required <input class="form-control" type="number" name="required" value="1" min="0"></label></div>
        <div class="ff"><label>Planned <input class="form-control" type="number" name="planned" value="0" min="0"></label></div>
        <div class="ff"><label>Mobilized <input class="form-control" type="number" name="mobilized" value="0" min="0"></label></div>
        <div class="ff ff-wide"><button class="btn" type="submit">Add position</button></div>
      </form>
    </details>
  <?php endif; ?>
</section>

  <p class="muted dp-foot"><a href="/documents?cat=DEPUTATION">Deputation reports</a></p>
</div>
