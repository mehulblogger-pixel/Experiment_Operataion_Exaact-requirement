<?php
  $today = date('Y-m-d');
  $f = $f ?? '';
  // optional focused filter from a dashboard card
  $filters = [
    // Stage 1 B1: "Jobs overdue" and "Reports to write" read the flags the dashboard
    // tiles counted (lib/opskpi.php), so a tile and this list always agree.
    'open'    => ['Open jobs to do',   fn($j)=>!$j['closed_flag'] && empty($j['opk_cancelled'])],
    'overdue' => ['Jobs overdue',       fn($j)=>isset($j['opk_jobs_overdue']) ? (int)$j['opk_jobs_overdue'] === 1 : (!$j['closed_flag'] && ($j['inspection_end_date']?:$j['scheduled_date']) && ($j['inspection_end_date']?:$j['scheduled_date'])<$today)],
    'reports' => ['Reports to write',   fn($j)=>isset($j['opk_to_write']) ? (int)$j['opk_to_write'] === 1 : (!$j['closed_flag'] && ($j['reporting_frequency']??'')!=='NOREPORT' && ($j['reporting_frequency']??'')!=='' && ($j['report_upload_date']??'')==='')],
    'toclose' => ['Jobs ready to close', fn($j)=>!$j['closed_flag'] && (($j['reporting_frequency']??'')==='NOREPORT' || (function_exists('job_has_issued_report') && job_has_issued_report((int)$j['id'])))],
    'closed'  => ['Completed jobs',     fn($j)=>(bool)$j['closed_flag']],
  ];
  if ($f && isset($filters[$f])) $rows = array_values(array_filter($rows, $filters[$f][1]));
  //  Owner, 29 Nov 2026 (bug fix) — a cancelled deputation is not "to do": it
  //  shows as Cancelled (as on the register) in its own short list, with no Close.
  $isCanc = fn($j) => strtoupper((string)($j['stage'] ?? '')) === 'CANCELLED';
  $cancelled = array_values(array_filter($rows, fn($j)=>!$j['closed_flag'] && $isCanc($j)));
  $open = array_values(array_filter($rows, fn($j)=>!$j['closed_flag'] && !$isCanc($j)));
  $closed = array_values(array_filter($rows, fn($j)=>$j['closed_flag']));
  // sort open by urgency (earliest scheduled / overdue first)
  usort($open, function($a,$b){ $ea=$a['scheduled_date']?:'9999'; $eb=$b['scheduled_date']?:'9999'; return strcmp($ea,$eb); });
  $jobCard = function($j) use ($today) {
    $end = $j['inspection_end_date'] ?: $j['scheduled_date'];
    $overdue = isset($j['opk_jobs_overdue']) ? (int)$j['opk_jobs_overdue'] === 1 : (!$j['closed_flag'] && $end && $end < $today);
    $sched = $j['scheduled_date'] ?: '';
    ob_start(); ?>
    <div class="jobcard <?= $j['closed_flag']?'is-closed':($overdue?'is-late':'') ?>">
      <div class="jc-top">
        <div class="jc-client"><?= e($j['client_disp'] ?: $j['client_name'] ?: 'Client') ?></div>
        <?php if ($j['closed_flag']): ?><span class="pill p-ok">Closed</span>
        <?php elseif (strtoupper((string)($j['stage'] ?? '')) === 'CANCELLED'): ?><span class="pill p-mut">Cancelled</span>
        <?php elseif ($overdue): ?><span class="pill p-bad">Overdue</span>
        <?php else: ?><span class="pill p-warn">Open</span><?php endif; ?>
      </div>
      <div class="jc-meta">
        <span class="jc-code"><?= e($j['job_code']) ?></span>
        <?= function_exists('visit_pill') ? visit_pill($j) : '' ?>
        <?php if ($sched): ?><span>📅 <?= e($sched) ?></span><?php endif; ?>
        <?php if (($j['reporting_frequency'] ?? '') && ($j['reporting_frequency']!=='NOREPORT')): ?><span>📄 <?= e(REPORT_FREQ[$j['reporting_frequency']] ?? '') ?></span><?php endif; ?>
      </div>
      <?php $holds = function_exists('job_hold_reasons') ? job_hold_reasons($j) : []; if ($holds): ?>
      <div style="margin:6px 0;padding:8px 10px;border:1px solid var(--bad);border-radius:8px;background:color-mix(in srgb,var(--bad) 10%,transparent);font-size:12.5px">
        🚫 <b>HOLD — do not issue the report/deliverable:</b> <?= e(implode('; ', $holds)) ?>.
      </div>
      <?php endif; ?>
      <div class="jc-actions">
        <a class="btn secondary" href="/job?id=<?= (int)$j['id'] ?>">Open</a>
        <?php if (!$j['closed_flag'] && strtoupper((string)($j['stage'] ?? '')) !== 'CANCELLED'): $ready = ($j['reporting_frequency']??'')==='NOREPORT' || (function_exists('job_has_issued_report') && job_has_issued_report((int)$j['id'])); ?>
          <button type="button" class="btn jobclose-open" data-job="<?= (int)$j['id'] ?>" data-code="<?= e($j['job_code']) ?>"
                  data-needsreport="<?= (($j['reporting_frequency']??'')!=='NOREPORT') ? '1' : '0' ?>">
            <?= $ready ? 'Close the day' : 'Upload &amp; Close' ?>
          </button>
        <?php endif; ?>
      </div>
    </div>
    <?php return ob_get_clean();
  };
?>
<div class="home-hero"><div>
  <h1><?= ($f && isset($filters[$f])) ? e($filters[$f][0]) : 'My Jobs' ?></h1>
  <p class="sub" style="margin:0"><?php if ($f && isset($filters[$f])): ?><a href="/my-jobs">← All my jobs</a><?php else: ?>Your assigned inspections. Open a job to see details, or upload the report and close it.<?php endif; ?></p></div>
  <span class="scope-tag"><?= count($rows) ?> shown</span>
</div>

<?php // §WO-5 — week & month calendar of this engineer's scheduled visits
  $hasSched = ($sched ?? null) !== null;
  if ($hasSched):
    $ym = ($ym ?? '') ?: date('Y-m');
    $ymTs = strtotime($ym . '-01');
    $monthLabel = date('F Y', $ymTs);
    $prevYm = date('Y-m', strtotime($ym . '-01 -1 month'));
    $nextYm = date('Y-m', strtotime($ym . '-01 +1 month'));
    $daysIn = (int)date('t', $ymTs);
    $lead   = ((int)date('N', $ymTs)) - 1;              // Mon=0 … Sun=6
    $todayStr = date('Y-m-d');
    $chip = function($e){
      $tone = $e['closed'] ? 'p-ok' : ($e['done'] ? 'p-ok' : 'p-warn');
      $lab = $e['code'] . ' · ' . ($e['client'] ?: '—');
      return '<a class="cal-chip ' . $tone . '" href="/job?id=' . (int)$e['job_id'] . '" title="' . htmlspecialchars($lab, ENT_QUOTES) . ($e['site'] ? ' @ ' . htmlspecialchars($e['site'], ENT_QUOTES) : '') . '">' . htmlspecialchars(mb_strimwidth($lab, 0, 22, '…'), ENT_QUOTES) . '</a>';
    };
?>
<?php endif; ?>
<?php //  Owner's phone picture, 2 Dec 2026: three tabs — My Schedule · To Do · Completed — so a
      //  long calendar no longer pushes the jobs off the screen. The month view is kept, one tap
      //  away. A filtered list from a home box (?f=…) is shown on its own, as before.
  $byId = []; foreach ($rows as $r0) $byId[(int)$r0['id']] = $r0;
  $tabOn = $f ? '' : (in_array($_GET['tab'] ?? '', ['todo', 'done'], true) ? $_GET['tab'] : ($hasSched ? 'sched' : 'todo'));
?>
<?php if (!$f && $rows): ?>
<div class="ih-tabs mj-tabs" role="tablist">
  <?php if ($hasSched): ?><button type="button" data-mjtab="sched" class="<?= $tabOn === 'sched' ? 'on' : '' ?>">My Schedule</button><?php endif; ?>
  <button type="button" data-mjtab="todo" class="<?= $tabOn === 'todo' ? 'on' : '' ?>">To Do (<?= count($open) ?>)</button>
  <button type="button" data-mjtab="done" class="<?= $tabOn === 'done' ? 'on' : '' ?>">Completed (<?= count($closed) ?>)</button>
</div>
<?php endif; ?>

<?php if ($hasSched && !$f && $rows): ?>
<div class="panel mj-pane" data-mjpane="sched" style="margin-top:12px"<?= $tabOn === 'sched' ? '' : ' hidden' ?>>
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:10px">
    <a class="btn small secondary" href="/my-jobs?ym=<?= e($prevYm) ?>" aria-label="Previous month">←</a>
    <b>📅 <?= e($monthLabel) ?></b>
    <a class="btn small secondary" href="/my-jobs?ym=<?= e($nextYm) ?>" aria-label="Next month">→</a>
  </div>
  <?php $wk0 = ($ym === date('Y-m')) ? strtotime('today') : strtotime($ym . '-01'); ?>
  <div class="ih-week">
    <?php for ($i = 0; $i < 7; $i++): $d = date('Y-m-d', strtotime("+$i day", $wk0)); $n = count($sched[$d] ?? []); ?>
      <button type="button" class="<?= $i === 0 ? 'on' : '' ?>" data-mjday="<?= $d ?>"><b><?= date('D', strtotime($d)) ?></b><span><?= date('j M', strtotime($d)) ?></span><?php if ($n): ?><i><?= $n ?></i><?php endif; ?></button>
    <?php endfor; ?>
  </div>
  <?php for ($i = 0; $i < 7; $i++): $d = date('Y-m-d', strtotime("+$i day", $wk0)); $es = $sched[$d] ?? []; ?>
    <div data-mjdaypane="<?= $d ?>"<?= $i ? ' hidden' : '' ?>>
      <h3 class="tab-sub" style="margin:4px 0 8px">Jobs for <?= e(date('D, d M Y', strtotime($d))) ?> (<?= count($es) ?>)</h3>
      <?php if ($es): ?><div class="jobcards"><?php $seenJ = []; foreach ($es as $ev) { $jid = (int)$ev['job_id']; if (isset($seenJ[$jid]) || !isset($byId[$jid])) continue; $seenJ[$jid] = 1; echo $jobCard($byId[$jid]); } ?></div>
      <?php else: ?><p class="muted" style="margin:0">No site visit on this day.</p><?php endif; ?>
    </div>
  <?php endfor; ?>
  <details class="mj-month" style="margin-top:14px"><summary>Month view — <?= e($monthLabel) ?></summary>
  <?php // Month grid ?>
  <?php //  Owner, 2 Dec 2026: "Monthly scheduling calendar … squeezing, vertically elongated".
        //  Seven equal columns at every width. On a laptop each day shows its jobs (one
        //  line each); on a phone a day shows its number and a count, and a tap lists that
        //  day's jobs under the calendar — the same job cards as everywhere else. ?>
  <div class="cal-grid" style="margin-top:14px">
    <?php foreach (['Mon','Tue','Wed','Thu','Fri','Sat','Sun'] as $dn): ?><div class="cal-head"><?= $dn ?></div><?php endforeach; ?>
    <?php for ($b = 0; $b < $lead; $b++): ?><div class="cal-cell is-blank"></div><?php endfor; ?>
    <?php $mSel = ($ym === date('Y-m') && !empty($sched[$todayStr])) ? $todayStr : ''; for ($day = 1; $day <= $daysIn; $day++):
      $d = sprintf('%s-%02d', $ym, $day); $es = $sched[$d] ?? []; $nOpen = count(array_filter($es, fn($e) => !$e['closed'] && !$e['done'])); ?>
      <div class="cal-cell<?= $d===$todayStr?' is-today':'' ?><?= $es ? ' has-jobs' : '' ?><?= $d === $mSel ? ' on' : '' ?>" data-mcal="<?= $d ?>" role="button" tabindex="0"
           aria-label="<?= e(date('D j M', strtotime($d))) ?>: <?= count($es) ?> job<?= count($es) === 1 ? '' : 's' ?>">
        <div class="cal-daynum"><?= $day ?></div>
        <?php if ($es): ?><span class="cal-count<?= $nOpen ? '' : ' is-done' ?>"><?= count($es) ?></span><?php endif; ?>
        <div class="cal-chips"><?php foreach (array_slice($es, 0, 3) as $e) echo $chip($e); ?>
        <?php if (count($es) > 3): ?><span class="muted" style="font-size:11px">+<?= count($es)-3 ?> more</span><?php endif; ?></div>
      </div>
    <?php endfor; ?>
  </div>
  <?php for ($day = 1; $day <= $daysIn; $day++): $d = sprintf('%s-%02d', $ym, $day); $es = $sched[$d] ?? []; ?>
    <div class="cal-daylist" data-mcalpane="<?= $d ?>"<?= $d === $mSel ? '' : ' hidden' ?>>
      <h3 class="tab-sub" style="margin:12px 0 8px">Jobs for <?= e(date('D, d M Y', strtotime($d))) ?> (<?= count($es) ?>)</h3>
      <?php if ($es): ?><div class="jobcards"><?php $seenJ = []; foreach ($es as $ev) { $jid = (int)$ev['job_id']; if (isset($seenJ[$jid]) || !isset($byId[$jid])) continue; $seenJ[$jid] = 1; echo $jobCard($byId[$jid]); } ?></div>
      <?php else: ?><p class="muted" style="margin:0">No site visit on this day.</p><?php endif; ?>
    </div>
  <?php endfor; ?>
  <small class="muted">Green = completed/closed · amber = still to do. Tap a day to list its jobs.</small>
  </details>
</div>
<?php endif; ?>

<?php if (!$rows): ?>
  <div class="panel" style="text-align:center;padding:34px">
    <div style="font-size:34px">🗂</div>
    <p class="muted" style="margin:8px 0 0">No jobs assigned to you yet.</p>
  </div>
<?php else: ?>

<div class="mj-pane" data-mjpane="todo"<?= ($f || $tabOn === 'todo') ? '' : ' hidden' ?>>
<?php if ($open): ?>
  <?php //  Owner, 8 Dec 2026 (N-43): long-term site postings apart from man-day inspections.
    $mjSplit = function_exists('job_split_postings') ? job_split_postings($open) : ['To do' => $open];
    $mjBoth = count(array_filter($mjSplit)) > 1; ?>
  <?php foreach ($mjSplit as $mjLabel => $mjList): if (!$mjList) continue; ?>
  <h3 class="tab-sub" style="margin-top:18px"><?= e($mjBoth || $mjLabel !== 'Inspections (man-day)' ? 'To do — ' . $mjLabel : 'To do') ?> <span class="muted">(<?= count($mjList) ?>)</span></h3>
  <div class="jobcards">
    <?php foreach ($mjList as $j) echo $jobCard($j); ?>
  </div>
  <?php endforeach; ?>
<?php elseif (!$f): ?><p class="muted" style="margin-top:14px">Nothing to do — no open jobs.</p>
<?php endif; ?>

<?php if ($cancelled): ?>
  <h3 class="tab-sub" style="margin-top:22px">Cancelled <span class="muted">(<?= count($cancelled) ?>)</span></h3>
  <div class="jobcards"><?php foreach ($cancelled as $j) echo $jobCard($j); ?></div>
<?php endif; ?>
</div>
<div class="mj-pane" data-mjpane="done"<?= ($f || $tabOn === 'done') ? '' : ' hidden' ?>>
<?php if ($closed): ?>
  <h3 class="tab-sub" style="margin-top:22px">Completed <span class="muted">(<?= count($closed) > 20 ? 'showing 20 of ' . count($closed) : count($closed) ?>)</span>
    <?php if (count($closed) > 20 && !($f === 'closed')): ?><a href="/my-jobs?f=closed" style="font-size:13px;font-weight:600;margin-left:8px">Show all</a><?php endif; ?></h3>
  <div class="jobcards">
    <?php foreach (($f === 'closed' ? $closed : array_slice($closed,0,20)) as $j) echo $jobCard($j); ?>
  </div>
<?php elseif (!$f): ?><p class="muted" style="margin-top:14px">No completed jobs yet.</p>
<?php endif; ?>
</div>

<?php endif; ?>
<script>(function(){
  function wire(attr, paneAttr){ document.querySelectorAll('['+attr+']').forEach(function(b){ b.addEventListener('click',function(){
    document.querySelectorAll('['+attr+']').forEach(function(x){x.classList.toggle('on',x===b);});
    document.querySelectorAll('['+paneAttr+']').forEach(function(p){p.hidden=p.getAttribute(paneAttr)!==b.getAttribute(attr);});
  });}); }
  wire('data-mjtab','data-mjpane'); wire('data-mjday','data-mjdaypane'); wire('data-mcal','data-mcalpane');
  document.querySelectorAll('[data-mcal]').forEach(function(c){ c.addEventListener('keydown',function(e){ if(e.key==='Enter'||e.key===' '){ e.preventDefault(); c.click(); } }); });
})();</script>

<style>
  .mj-pane[hidden],[data-mjdaypane][hidden],[data-mcalpane][hidden]{display:none !important}
  .mj-tabs{margin-top:10px}
  .mj-month summary{cursor:pointer;font-weight:700;color:var(--brand)}
  .jobcards{display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:12px;margin-top:10px}
  .jobcard{background:var(--card);border:1px solid var(--line);border-left:5px solid var(--warn);
    border-radius:var(--radius);padding:14px 16px;box-shadow:var(--shadow-sm);display:flex;flex-direction:column;gap:10px}
  .jobcard.is-late{border-left-color:var(--bad)}
  .jobcard.is-closed{border-left-color:var(--ok);opacity:.9}
  .jc-top{display:flex;justify-content:space-between;align-items:center;gap:10px}
  .jc-client{font-weight:700;font-size:16px;line-height:1.2}
  .jc-meta{display:flex;flex-wrap:wrap;gap:6px 14px;font-size:13px;color:var(--muted)}
  .jc-code{font-weight:700;color:var(--brand)}
  .jc-actions{display:flex;gap:8px;margin-top:2px}
  .jc-actions .btn{flex:1;text-align:center;padding:11px}
  @media(max-width:820px){.jobcards{grid-template-columns:1fr}.jc-client{font-size:17px}}
  /* §WO-5 calendar */
  .cal-week{display:grid;grid-template-columns:repeat(7,1fr);gap:6px}
  .cal-wday{border:1px solid var(--line);border-radius:8px;padding:6px;min-height:64px;background:var(--card);display:flex;flex-direction:column;gap:4px}
  .cal-wday.is-today{border-color:var(--brand);box-shadow:0 0 0 1px var(--brand) inset}
  .cal-wd-h{font-size:12px;font-weight:700}
  /* Month view (owner, 2 Dec 2026): seven equal columns at every width — a long name never widens a column. */
  .cal-grid{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:6px}
  .cal-head{font-size:11px;text-transform:uppercase;letter-spacing:.04em;color:var(--muted);text-align:center;padding:2px 0}
  .cal-cell{position:relative;border:1px solid var(--line);border-radius:10px;padding:6px;min-height:84px;min-width:0;background:var(--card);display:flex;flex-direction:column;gap:3px;cursor:pointer}
  .cal-cell.is-blank{border:0;background:transparent;cursor:default}
  .cal-cell.is-today{border-color:var(--brand);box-shadow:0 0 0 1px var(--brand) inset}
  .cal-cell.on{background:color-mix(in srgb,var(--brand) 8%,var(--card));border-color:var(--brand)}
  .cal-cell:focus-visible{outline:2px solid var(--focus);outline-offset:2px}
  .cal-daynum{font-size:12px;font-weight:700;color:var(--muted)}
  .cal-cell.is-today .cal-daynum{color:var(--brand-ink)}
  .cal-chips{display:flex;flex-direction:column;gap:3px;min-width:0}
  .cal-count{display:none}
  .cal-chip{display:block;font-size:11px;padding:2px 6px;border-radius:6px;text-decoration:none;line-height:1.35;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;min-width:0;
    background:color-mix(in srgb,var(--warn) 16%,transparent);color:var(--ink);border:1px solid color-mix(in srgb,var(--warn) 40%,transparent)}
  .cal-chip.p-ok{background:color-mix(in srgb,var(--ok) 15%,transparent);border-color:color-mix(in srgb,var(--ok) 40%,transparent)}
  @media(max-width:820px){
    .cal-grid{gap:4px}
    .cal-head{font-size:10.5px;letter-spacing:0}
    .cal-cell{min-height:0;aspect-ratio:1/1;padding:4px;align-items:center;justify-content:flex-start;gap:2px;border-radius:9px}
    .cal-daynum{font-size:13px;color:var(--ink)}
    .cal-chips{display:none}
    .cal-count{display:grid;place-items:center;min-width:20px;height:20px;padding:0 5px;border-radius:999px;font-size:11px;font-weight:800;color:var(--on-brand);background:var(--warn)}
    .cal-count.is-done{background:var(--ok)}
  }
  /* Close-with-expenses popup */
  .jcx-overlay{position:fixed;inset:0;background:color-mix(in srgb,var(--ink) 45%,transparent);display:none;align-items:flex-start;justify-content:center;z-index:1000;padding:24px;overflow:auto}
  .jcx-overlay.open{display:flex}
  .jcx-modal{background:var(--card);border:1px solid var(--line);border-radius:12px;max-width:560px;width:100%;box-shadow:0 12px 40px rgba(0,0,0,.25);padding:18px 20px}
  .jcx-modal h3{margin:0 0 2px}
  .jcx-grid{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:12px}
  .jcx-grid .full{grid-column:1 / -1}
  .jcx-grid label{display:block;font-size:12px;font-weight:600;margin-bottom:3px}
  .jcx-actions{display:flex;gap:8px;margin-top:16px}
  @media(max-width:560px){.jcx-grid{grid-template-columns:1fr}}
</style>

<?php // A job may carry several reports, so closing is its own step — offered from
      //  the dashboard / My Jobs, not forced after issuing one report. This popup
      //  captures the day's expenses and closes in one move. Jobs that still owe a
      //  chargeable bill or a site check-in are bounced by the server to the full
      //  close screen (linked below) to settle those first.
      $curSym = function_exists('cur_sym') ? cur_sym() : '';
      $eLbl = function_exists('expense_heading_labels') ? expense_heading_labels()
              : ['travel'=>'Travel','local'=>'Local','food'=>'Food','lodging'=>'Lodging','misc'=>'Misc']; ?>
<div class="jcx-overlay" id="jcxOverlay">
  <div class="jcx-modal" role="dialog" aria-modal="true" aria-labelledby="jcxTitle">
    <h3 id="jcxTitle">Close the day on <span id="jcxCode"></span></h3>
    <p class="muted" style="margin:0;font-size:12.5px">Next you see the day's expenses — travel and allowances filled in from your band or profile — and confirm them. They go into your <?= e(Tl('voucher')) ?> by themselves.</p>
    <?php // Expenses Phase 1 — the day's expenses are confirmed on the close screen
          // itself (screen 1, filled in for him), so this popup only leads there. ?>
    <form method="get" id="jcxForm" action="">
      <input type="hidden" name="id" id="jcxJobId" value="">
      <div class="jcx-actions">
        <button class="btn" type="submit">Next: the day's expenses</button>
        <button class="btn secondary" type="button" id="jcxCancel">Cancel</button>
        <a class="btn secondary" id="jcxFull" href="#" style="margin-left:auto">Full close screen →</a>
      </div>

    </form>
  </div>
</div>
<script>(function(){
  var ov=document.getElementById('jcxOverlay'); if(!ov) return;
  var form=document.getElementById('jcxForm'), code=document.getElementById('jcxCode'),
      full=document.getElementById('jcxFull'), rw=document.getElementById('jcxReportWrap'),
      rd=document.getElementById('jcxReportDate');
  function open(job,codeTxt,needsReport){
    form.action='/job-close?id='+encodeURIComponent(job);
    full.href='/job-close?id='+encodeURIComponent(job);
    var jid=document.getElementById('jcxJobId'); if(jid) jid.value=job;
    code.textContent=codeTxt||('#'+job);
    if(rw){ rw.style.display=needsReport?'':'none'; if(rd) rd.required=!!needsReport; }
    ov.classList.add('open');
  }
  function close(){ ov.classList.remove('open'); }
  document.querySelectorAll('.jobclose-open').forEach(function(b){
    b.addEventListener('click',function(){ open(b.getAttribute('data-job'), b.getAttribute('data-code'), b.getAttribute('data-needsreport')==='1'); });
  });
  document.getElementById('jcxCancel').addEventListener('click',close);
  // From the home page's "Upload & Close" (owner's pictures, 2 Dec 2026): open the same popup.
  try { var qs=new URLSearchParams(location.search), cj=qs.get('close');
    if (cj && /^\d+$/.test(cj)) { var cb=document.querySelector('.jobclose-open[data-job="'+cj+'"]');
      open(cj, cb ? cb.getAttribute('data-code') : '', cb ? cb.getAttribute('data-needsreport')==='1' : qs.get('r')==='1'); } } catch(e){}
  ov.addEventListener('click',function(e){ if(e.target===ov) close(); });
  document.addEventListener('keydown',function(e){ if(e.key==='Escape') close(); });
})();</script>
