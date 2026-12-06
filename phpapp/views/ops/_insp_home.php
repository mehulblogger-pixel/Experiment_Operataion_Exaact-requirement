<?php
require_once __DIR__ . '/_rec_ui.php';
require_once __DIR__ . '/_sxw_ui.php';
//  The field engineer's home — owner's pictures, 2 Dec 2026 (desktop + phone, OK'd:
//  "Your pending tasks" title, Ratings in Quick links, hours not clock times, Home =
//  attendance first). Every figure and list comes from the engines that already exist:
//    attendance card ............ attend_render_widget()
//    the four boxes ............. connect_kpi_board() for the inspector (lib/connect_kpi.php)
//    pending tasks .............. ops_render_pending_tasks()
//    jobs ....................... insp_my_jobs_rows()  (the same rows My Jobs shows)
//    week schedule .............. inspector_date_schedule()
//  Nothing here decides anything; it only lays the same things out on one grid, so
//  every box lines up across and down (owner: "aligned horizontally as well as vertically").
$myId  = (int)($u['inspector_id'] ?? 0);
$board = function_exists('connect_kpi_board') ? connect_kpi_board(['audience' => 'inspector', 'party_id' => $myId]) : ['raw' => []];
$raw   = $board['raw'] ?? [];
$tiles = [
    ['brief', (int)($raw['active'] ?? 0),          'Active Jobs',       'Assigned to you',  '/my-jobs?f=open',    'info'],
    ['file', (int)($raw['reports_pending'] ?? 0), 'Reports to Upload', ((int)($raw['reports_pending'] ?? 0)) ? 'To write & submit' : 'Up to date', '/my-jobs?f=reports', 'warn'],
    ['clock', (int)($raw['overdue'] ?? 0),         'Jobs Overdue',      ((int)($raw['overdue'] ?? 0)) ? 'Past due date' : 'On track', '/my-jobs?f=overdue', 'bad'],
    ['checkc', (int)($raw['completed'] ?? 0),       'Completed',         'Jobs closed',      '/my-jobs?f=closed',  'ok'],
];
$rows   = $myId && function_exists('insp_my_jobs_rows') ? insp_my_jobs_rows($myId) : [];
$isCanc = fn($j) => strtoupper((string)($j['stage'] ?? '')) === 'CANCELLED';
$todo   = array_values(array_filter($rows, fn($j) => !$j['closed_flag'] && !$isCanc($j)));
usort($todo, fn($a, $b) => strcmp($a['scheduled_date'] ?: '9999', $b['scheduled_date'] ?: '9999'));
$doneJ  = array_values(array_filter($rows, fn($j) => (bool)$j['closed_flag']));
$wkFrom = date('Y-m-d'); $wkTo = date('Y-m-d', strtotime('+6 day'));
$sched  = ($myId && function_exists('inspector_date_schedule')) ? inspector_date_schedule($myId, $wkFrom, $wkTo) : [];
$hrsOf  = [];
foreach ($rows as $j) $hrsOf[(int)$j['id']] = (float)($j['day_hours'] ?? 0) > 0 ? hrs_txt($j['day_hours']) : 'Full day';
//  Combined visit (owner, 6 Dec 2026): the label on My Schedule too — it is what an engineer sees first on a phone.
$visitOf = [];
if (function_exists('visit_pill')) foreach ($rows as $j) { $vp_ = visit_pill($j); if ($vp_ !== '') $visitOf[(int)$j['id']] = $vp_; }
$rating = ($raw['rating_avg'] ?? null) !== null ? ('⭐ ' . nf((float)$raw['rating_avg'], 1) . ' · ' . (int)($raw['rating_n'] ?? 0) . ' rated') : 'No ratings yet';
$jobRow = function ($j) use ($today) {
    $over = isset($j['opk_jobs_overdue']) ? (int)$j['opk_jobs_overdue'] === 1 : false;
    $st = $j['closed_flag'] ? ['Closed', 'p-ok'] : ($over ? ['Overdue', 'p-bad'] : ['Open', 'p-warn']);
    $ref = trim((string)($j['po_number'] ?? '')) ?: (string)($j['call_code'] ?? '');
    $date = $j['scheduled_date'] ? fdate($j['scheduled_date']) : '—';
    $needs = (($j['reporting_frequency'] ?? '') !== 'NOREPORT') ? '1' : '0';
    ob_start(); ?>
    <tr class="<?= $j['closed_flag'] ? 'is-closed' : ($over ? 'is-late' : 'is-open') ?>">
      <td><a class="ih-code" href="/job?id=<?= (int)$j['id'] ?>"><?= e($j['job_code']) ?></a><?php $vp = function_exists('visit_pill') ? visit_pill($j) : ''; if ($vp !== '') echo '<br>' . $vp; ?></td>
      <td><?= e($j['client_disp'] ?: $j['client_name'] ?: '—') ?></td>
      <td><?= e($ref ?: '—') ?></td>
      <td>📅 <?= e($date) ?></td>
      <td><span class="pill <?= $st[1] ?>"><?= $st[0] ?></span></td>
      <td class="ih-acts"><a class="btn small secondary" href="/job?id=<?= (int)$j['id'] ?>">Open</a>
        <?php if (!$j['closed_flag']): ?><a class="btn small" href="/my-jobs?close=<?= (int)$j['id'] ?>&amp;r=<?= $needs ?>">Upload &amp; Close</a><?php endif; ?></td>
    </tr>
    <?php return ob_get_clean();
};
?>
<div class="ih">
  <div class="ih-main">
    <div class="ih-top">
      <div class="ih-att"><?php if (function_exists('attend_render_widget')) attend_render_widget($u); ?></div>
      <?php //  Owner, 3 Dec 2026: the app's one KPI card (strip on top, white below).
            foreach ($tiles as [$ic, $n, $lab, $sub, $url, $tone]) echo sxw_kpi_html($tone, $ic, 'ih-' . $ic, $lab, (string)$n, $sub, $url); ?>
    </div>

    <?= function_exists('cc_card') ? cc_card() : '' /* owner, 6 Dec 2026: "Cancelled — do not go to site", press Seen */ ?>
    <section class="ih-card ih-pend"><?= function_exists('ops_render_pending_tasks') ? ops_render_pending_tasks() : '' ?></section>

    <section class="ih-card ih-jobs">
      <div class="ih-head">
        <h2>My Jobs <span class="muted">(<?= count($todo) + count($doneJ) ?>)</span></h2>
        <div class="ih-tabs" role="tablist">
          <button type="button" class="on" data-ihtab="todo" role="tab">To Do (<?= count($todo) ?>)</button>
          <button type="button" data-ihtab="done" role="tab">Completed (<?= count($doneJ) ?>)</button>
        </div>
        <input class="form-control ih-search" type="search" placeholder="Search by job, client or PO…" aria-label="Search my jobs">
      </div>
      <div class="ih-tblwrap">
        <table class="ih-tbl">
          <thead><tr><th>Job No.</th><th><?= e(T('client')) ?> / Manufacturer</th><th>PO / Call No.</th><th>Inspection date</th><th>Status</th><th>Action</th></tr></thead>
          <tbody data-ihpane="todo"><?php foreach ($todo as $j) echo $jobRow($j); ?>
            <?php if (!$todo): ?><tr><td colspan="6" class="muted">Nothing to do — no open jobs.</td></tr><?php endif; ?></tbody>
          <tbody data-ihpane="done" hidden><?php foreach ($doneJ as $j) echo $jobRow($j); ?>
            <?php if (!$doneJ): ?><tr><td colspan="6" class="muted">No completed jobs yet.</td></tr><?php endif; ?></tbody>
        </table>
      </div>
    </section>
  </div>

  <aside class="ih-side">
    <section class="ih-card ih-sched">
      <div class="ih-head"><h2>📅 My Schedule</h2><span class="muted"><?= e(date('F Y')) ?></span></div>
      <div class="ih-week" role="tablist">
        <?php for ($i = 0; $i < 7; $i++): $d = date('Y-m-d', strtotime("+$i day")); $n = count($sched[$d] ?? []); ?>
          <button type="button" class="<?= $i === 0 ? 'on' : '' ?>" data-ihday="<?= $d ?>"><b><?= date('D', strtotime($d)) ?></b><span><?= date('j M', strtotime($d)) ?></span><?php if ($n): ?><i><?= $n ?></i><?php endif; ?></button>
        <?php endfor; ?>
      </div>
      <?php for ($i = 0; $i < 7; $i++): $d = date('Y-m-d', strtotime("+$i day")); $es = $sched[$d] ?? []; ?>
        <ul class="ih-day" data-ihdaypane="<?= $d ?>"<?= $i ? ' hidden' : '' ?>>
          <?php foreach ($es as $ev): ?>
            <li><a href="/job?id=<?= (int)$ev['job_id'] ?>"><b><?= e($ev['code']) ?></b> <?= e($ev['client'] ?: '') ?></a>
              <small>⏱ <?= e($hrsOf[(int)$ev['job_id']] ?? 'Full day') ?><?= !empty($ev['site']) ? ' · 📍 ' . e($ev['site']) : '' ?><?= !empty($ev['closed']) ? ' · closed' : '' ?></small><?= isset($visitOf[(int)$ev['job_id']]) ? ' ' . $visitOf[(int)$ev['job_id']] : '' ?></li>
          <?php endforeach; ?>
          <?php if (!$es): ?><li class="muted">No site visit on <?= e(fdate($d)) ?>.</li><?php endif; ?>
        </ul>
      <?php endfor; ?>
    </section>

    <section class="ih-card ih-links">
      <div class="ih-head"><h2>🔗 Quick Links</h2></div>
      <a href="/my-jobs"><span>🗂</span>All My Jobs<b>›</b></a>
      <a href="/my-work"><span>📝</span>My Work (Pending Tasks)<b>›</b></a>
      <a href="/vouchers"><span>🧾</span>My Voucher<b>›</b></a>
      <a href="/vouchers"><span>🚗</span>Enter KM &amp; Expenses<b>›</b></a>
      <a href="/documents"><span>📊</span>My Reports<b>›</b></a>
      <a href="/ratings"><span>⭐</span>My Ratings <em class="muted"><?= e($rating) ?></em><b>›</b></a>
    </section>
  </aside>
</div>
<script>(function(){
  var root=document.querySelector('.ih'); if(!root) return;
  root.querySelectorAll('[data-ihtab]').forEach(function(b){ b.addEventListener('click',function(){
    root.querySelectorAll('[data-ihtab]').forEach(function(x){x.classList.toggle('on',x===b);});
    root.querySelectorAll('[data-ihpane]').forEach(function(p){p.hidden=p.getAttribute('data-ihpane')!==b.getAttribute('data-ihtab');});
  });});
  var q=root.querySelector('.ih-search'); if(q) q.addEventListener('input',function(){ var t=q.value.toLowerCase();
    root.querySelectorAll('.ih-tbl tbody tr').forEach(function(r){ r.style.display = !t || r.innerText.toLowerCase().indexOf(t)>=0 ? '' : 'none'; }); });
  root.querySelectorAll('[data-ihday]').forEach(function(b){ b.addEventListener('click',function(){
    root.querySelectorAll('[data-ihday]').forEach(function(x){x.classList.toggle('on',x===b);});
    root.querySelectorAll('[data-ihdaypane]').forEach(function(p){p.hidden=p.getAttribute('data-ihdaypane')!==b.getAttribute('data-ihday');});
  });});
})();</script>
