<?php require_once __DIR__ . '/_rec_ui.php'; require_once __DIR__ . '/_sxw_ui.php'; $lock = job_lock_state($job); ?>
<?= function_exists('chain_strip') ? chain_strip('JOB', (int)$job['id'], 'JOB', (int)$job['id']) : '' ?>
<?= function_exists('cc_job_bar') ? cc_job_bar($job) : '' /* owner, 6 Dec 2026: the call is on hold / cancelled — and Resume */ ?>
<?php //  B10-CL-5 — the same .crumbs component the recruitment records use.
      //  Hierarchy is the application's own: the rail groups these under
      //  Operations, and /jobs is the register this record belongs to. Each
      //  ancestor is a LINK only where the viewer may actually open it — the
      //  Operations home and the register enforce the same rights this checks,
      //  so a breadcrumb can never advertise a door that refuses. ?>
<div class="master-head">
  <div><h1><?= e(T_DETAIL('job', $job['job_code'])) ?></h1>
    <?php //  Owner, 7 Dec 2026 — the call this job belongs to, beside the job number. ?>
    <?php $jCallCode = !empty($job['call_id']) ? (string)($job['call_code'] ?? ops_val("SELECT call_code FROM calls WHERE id=?", [(int)$job['call_id']])) : ''; ?>
    <p class="sub"><?php if ($jCallCode !== ''): ?><a href="/call?id=<?= (int)$job['call_id'] ?>"><?= e(T('call')) ?> <?= e($jCallCode) ?></a> · <?php endif; ?><?= e($job['client_disp'] ?: $job['client_name'] ?: '—') ?> · <?= e($job['inspector_name'] ?: 'Unassigned') ?></p></div>
  <div class="row-actions">
    <?php if (!$job['closed_flag'] && !$lock['locked']): ?><a class="btn" href="/job-close?id=<?= (int)$job['id'] ?>">Close <?= e(Tl('job')) ?></a><?php endif; ?>
    <?php if (!empty($job['closed_flag']) && function_exists('job_reopen_role_can') && job_reopen_role_can($job)): ?><a class="btn secondary" href="#reopen" onclick="var d=document.getElementById('reopen');if(d)d.open=true;">Reopen</a><?php endif; ?>
    <?php if (can('mod.idems.edit') || is_master_of('idems')): ?><a class="btn secondary" href="/document-new?job=<?= (int)$job['id'] ?><?= $job['call_id'] ? '&call='.(int)$job['call_id'] : '' ?>" title="Create an inspection report — all known details are filled in">📑 New report</a><?php endif; ?>
    <?php //  Owner, 29 Nov 2026 — the stage's main buttons stay in view (Close, New
          //  report); every other action is one click away under "More", with the
          //  same rights as before. Nothing is removed. ob_start() lets the menu be
          //  left out entirely when this viewer has none of those actions. ?>
    <?php ob_start(); ?>
    <?php if ((function_exists('job_allocate_role_can') ? job_allocate_role_can() : is_coordinator_level()) && !$job['closed_flag'] && !$lock['locked']): ?><a class="btn secondary" href="/job-edit?id=<?= (int)$job['id'] ?>">Edit</a><?php endif; ?>
    <?php if (function_exists('connect_source_can') && connect_source_can() && !$job['closed_flag'] && !$lock['locked']): ?><a class="btn secondary" href="/connect-source?job=<?= (int)$job['id'] ?>" title="Rank and assign people across internal inspectors, the marketplace and this client’s bench">🔎 Source manpower</a><?php endif; ?>
    <?php if ($job['call_id']): ?><a class="btn secondary" href="/call?id=<?= (int)$job['call_id'] ?>">View <?= e(Tl('call')) ?></a><?php endif; ?>
    <?php // Module 30 — the assigned inspector logs their own expense for this job straight
          // onto this month's voucher (job pre-filled), separate from the client-billable
          // job costs the coordinator records at close. ?>
    <?php if (function_exists('my_inspector_id') && (int)my_inspector_id() > 0 && (int)my_inspector_id() === (int)($job['inspector_id'] ?? 0)): ?>
      <?php // Expenses Phase 1 — a day's expenses are confirmed on a closed day of his own job (V1). ?>
      <a class="btn secondary" href="/voucher-day?job=<?= (int)$job['id'] ?>&amp;date=<?= e(function_exists('exp_close_default_date') ? exp_close_default_date((int)my_inspector_id(), $job) : date('Y-m-d')) ?>" title="The expenses of a day you closed on this job — travel, allowances and bills">🧾 My expenses for this day</a>
    <?php endif; ?>
    <?php $moreHtml = trim(ob_get_clean()); if ($moreHtml !== ''): ?>
      <details class="more-menu"><summary class="btn secondary">More ▾</summary><div class="more-list"><?= $moreHtml ?></div></details>
    <?php endif; ?>
  </div>
</div>

<?php //  V69 (owner, 10 Dec 2026) — the engineer declared a conflict at punch-in: say it first, plainly.
      if (function_exists('imp_eng_conflict_live') && imp_eng_conflict_live($job)): ?>
  <div class="msg-error" style="margin-bottom:12px"><strong>⛔ <?= e($job['impartiality_eng_by'] ?: 'The ' . Tl('engineer')) ?> declared a conflict of interest and has not started.</strong>
    <?= e($job['impartiality_eng_conflict']) ?><?= !empty($job['impartiality_eng_at']) ? ' — ' . e(fdate(substr((string)$job['impartiality_eng_at'], 0, 10)) . ', ' . substr((string)$job['impartiality_eng_at'], 11, 5)) : '' ?>.
    Allocate another <?= e(Tl('engineer')) ?>; Quality has it on the <a href="/impartiality">impartiality register</a>.</div>
<?php endif; ?>
<?php // Owner, 2 Dec 2026 (answer 5 "Yes"): the deputation page in the new look — four aligned
      //  boxes at the top, the same style as the engineer's Home. Read-only facts from the
      //  existing engines (dates, site check-in, reports, the close-by lock). ?>
<?php
  $jbDays  = function_exists('site_checkin_days') ? site_checkin_days($job, (int)($job['inspector_id'] ?? 0)) : [];
  $jbWin   = function_exists('site_visit_window') ? site_visit_window((int)$job['id']) : ['in' => null, 'out' => null];
  $jbRep   = (int)ops_val("SELECT COUNT(*) FROM report_docs WHERE job_id=? AND COALESCE(deleted,0)=0", [(int)$job['id']]);
  $jbIss   = (int)ops_val("SELECT COUNT(*) FROM report_docs WHERE job_id=? AND COALESCE(deleted,0)=0 AND COALESCE(finalized,0)=1", [(int)$job['id']]);
  $jbFirst = $jbDays ? fdate($jbDays[0]) . (count($jbDays) > 1 ? ' + ' . (count($jbDays) - 1) . ' more' : '') : '—';
  $jbIn    = !empty($jbWin['in']['at']) ? 'In ' . substr((string)$jbWin['in']['at'], 11, 5) . (!empty($jbWin['out']['at']) ? ' · Out ' . substr((string)$jbWin['out']['at'], 11, 5) : '') : 'Not yet';
  $jbClose = $job['closed_flag'] ? 'Closed' : ($lock['locked'] ? 'Locked' : (($lock['due'] ?? '') !== '' ? fdate($lock['due']) : '—'));
  $jbTiles = [
    ['cal', 'Inspection', $jbFirst, ($job['day_hours'] ?? 0) > 0 ? hrs_txt($job['day_hours']) . ' a day' : 'Full day', 'info'],
    ['pin', 'Site check-in', $jbIn, $jbWin['in'] ? 'recorded' : 'on the inspection day', $jbWin['in'] ? 'ok' : 'warn'],
    ['file', 'Reports', (string)$jbRep, $jbIss . ' issued', $jbRep ? ($jbIss ? 'ok' : 'warn') : 'warn'],
    ['hour', 'Close by', $jbClose, $job['closed_flag'] ? 'done' : ($lock['locked'] ? 'ask to reopen' : (($lock['left'] ?? null) !== null ? (int)$lock['left'] . ' day(s) left' : '')), $lock['locked'] ? 'bad' : 'info'],
  ];
?>
<div class="ih-top jb-top">
  <?php //  Owner, 3 Dec 2026: the app's one KPI card (strip on top, white below).
        foreach ($jbTiles as [$ic, $lab, $val, $sub, $tn]) echo sxw_kpi_html($tn, $ic, 'jb-' . $ic, $lab, (string)$val, (string)$sub); ?>
</div>

<?php // ---- Owner, 29 Nov 2026 — ONE "Next step" card ---------------------------
      //  The stage bar, where it stands / who has it / blockers, the next step and
      //  what closing will need, in one place. Every message that used to sit in
      //  three separate boxes is still shown inside it. The stage bar reads the same
      //  derived stage the deputation register shows (job_stage_key), plus the
      //  invoice flag — no new status. The closing checklist is built from the very
      //  checks the Close screen applies (job_visits_open_days, job_final_docs_missing,
      //  job_bills_missing, the close deadline); the rules themselves are unchanged.
  $sbKey = function_exists('job_stage_key') ? job_stage_key($job) : '';
  $sbIdx = ['ALLOCATED' => 0, 'IN_PROGRESS' => 1, 'REPORT_PENDING' => 2, 'SUBMITTED' => 2, 'CLOSED' => 3][$sbKey] ?? 0;
  $sbInvoiced = !empty($job['invoice_raised']);
  if ($sbKey === 'CLOSED' && $sbInvoiced) $sbIdx = 5;
  //  PH-15 (owner, 5 Dec 2026): a closed deputation not yet invoiced shows the last circle
  //  red, "Invoice pending" (a draft invoice still counts as pending, named under it);
  //  green "Invoiced" once an invoice is issued. A read of invoice_raised — no new status.
  $sbInvPending = $sbKey === 'CLOSED' && !$sbInvoiced;
  $sbDraftInv = '';
  if ($sbInvPending) { try { $sbDraftInv = (string) ops_val("SELECT i.invoice_no FROM invoice_lines l JOIN invoices i ON i.id=l.invoice_id WHERE l.job_id=? AND i.status='DRAFT' ORDER BY i.id DESC LIMIT 1", [(int)$job['id']]); } catch (Throwable $e) {} }
  $sbSteps = ['Allocated', 'On site', T('report'), 'Closed', $sbInvPending ? 'Invoice pending' : 'Invoiced'];
?>
<div class="panel nextcard">
  <div class="tabbar stepper stage-bar" role="img" aria-label="Stage: <?= e($sbKey === 'CLOSED' ? ($sbInvoiced ? 'Invoiced' : 'Closed, invoice pending') : $sbSteps[$sbIdx]) ?>"
       style="--st-pct:<?= (int)min(100, ($sbIdx + 1) * 20) ?>%" data-step="Stage: <?= e(function_exists('job_stage_label') ? job_stage_label($job) : $sbSteps[$sbIdx]) ?>">
    <?php foreach ($sbSteps as $si => $sl):
          $done = $sbKey === 'CLOSED' ? ($si <= 3 || $sbInvoiced) : $si < $sbIdx;
          $on   = !$done && ($sbKey === 'CLOSED' ? $si === 4 : $si === $sbIdx);
          $red  = $on && $sbInvPending && $si === 4; ?>
      <span class="tabbtn<?= $done ? ' done' : '' ?><?= $on && !$red ? ' on' : '' ?><?= $red ? ' blocked' : '' ?>"><span class="st-num"><?= $si + 1 ?></span><span class="st-lab"><?= e($sl) ?><?php if ($red && $sbDraftInv !== ''): ?><small class="st-sub">Draft <?= e($sbDraftInv) ?></small><?php endif; ?></span></span>
    <?php endforeach; ?>
  </div>
  <?php if (in_array($sbKey, ['CANCELLED', 'ON_HOLD'], true)): ?>
    <p style="margin:0 0 8px"><span class="pill p-bad"><?= e(function_exists('job_stage_label') ? job_stage_label($job) : $sbKey) ?></span></p>
  <?php endif; ?>
<?php // ---- Module 05: Stage · Owner · Blockers — one consolidated status header
      // above the narrative nowband, answering where the job is / who owns it / what
      // is blocking it. Money blockers are hidden from a field inspector. ---------- ?>
<?php if (function_exists('job_now')):
    $jn = job_now($job);
    $jnFieldInsp = function_exists('is_field_inspector') && is_field_inspector();
    $jnBlockers = array_values(array_filter($jn['blockers'], fn($b) => !($jnFieldInsp && !empty($b['money'])))); ?>
  <div class="stage-meta">
    <div><div style="font-size:11px;text-transform:uppercase;letter-spacing:.04em;color:var(--muted)">Stage</div>
      <div style="font-weight:700"><?= e($jn['stage']) ?></div></div>
    <div><div style="font-size:11px;text-transform:uppercase;letter-spacing:.04em;color:var(--muted)">With</div>
      <div style="font-weight:700"><?= e($jn['owner']) ?></div></div>
    <div style="flex:1 1 240px;min-width:200px"><div style="font-size:11px;text-transform:uppercase;letter-spacing:.04em;color:var(--muted)">Blockers</div>
      <?php if (!$jnBlockers): ?>
        <div style="font-weight:600;color:var(--ok)"><?= $jn['closed'] ? '—' : '✓ None' ?></div>
      <?php else: ?>
        <div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:2px">
          <?php foreach ($jnBlockers as $b): ?>
            <?php if (!empty($b['href'])): ?><a href="<?= e($b['href']) ?>" style="text-decoration:none">
              <span style="border:1px solid var(--bad);color:var(--bad);border-radius:7px;padding:3px 8px;font-size:12px">⛔ <?= e($b['label']) ?></span></a>
            <?php else: ?><span style="border:1px solid var(--bad);color:var(--bad);border-radius:7px;padding:3px 8px;font-size:12px">⛔ <?= e($b['label']) ?></span><?php endif; ?>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>

<?php // ---- Where this job stands, and the one next thing ------------------- ?>
<?php
  $jClosed   = !empty($job['closed_flag']);
  // Field-finding #12 — on a cross-office job the executing office sees only its inter-office credit +
  // an invoiced/not capsule; all other commercial is the contracting office's. 'FULL' vs 'CREDIT_ONLY'.
  $commView  = function_exists('job_commercial_view') ? job_commercial_view($job) : 'FULL';
  $jMoney    = function_exists('job_money') ? job_money($job) : ['cross'=>false,'credit'=>0,'invoice'=>0];
  $jSched    = trim((string)($job['scheduled_date'] ?? '')) !== '';
  $jReports  = (int) ops_val("SELECT COUNT(*) FROM report_docs WHERE job_id=? AND deleted=0", [(int)$job['id']]);
  // Field #19 — a report that has been approved / issued (locked, no longer editable) is the
  // signal that the job is ready to close. Offer "Close the job" plainly at that point.
  $jLockedReport = (int) ops_val("SELECT COUNT(*) FROM report_docs WHERE job_id=? AND deleted=0 AND (finalized=1 OR status IN ('APPROVED','ISSUED'))", [(int)$job['id']]);
  $jOnSite   = false;
  if (function_exists('site_visit_window')) { $jw = site_visit_window((int)$job['id']); $jOnSite = ($jw['minutes'] ?? null) !== null; }
  //  Owner's test, 29 Nov 2026: after "Arrived on site" the page still said "Site
  //  check-in not recorded yet" and "the engineer goes to site". A visit is complete
  //  with its arrival AND its departure (unchanged); in between it now says so.
  $jArrivedAt = (!$jOnSite && !empty($jw['in']['at']) && empty($jw['out'])) ? substr((string)$jw['in']['at'], 11, 5) : '';
  $jCanClose = !$jClosed && empty($lock['locked']);
?>
<div class="nowband">
  <?php if ($jClosed): ?>
    <div class="step">Done — this <?= e(Tl('job')) ?> is closed.</div>
    <p class="next">The report and photographs can still be uploaded if something was missed. Everything else is fixed.</p>
    <?php if (trim((string)($job['closed_no_report_reason'] ?? '')) !== ''): // owner, 27 Nov 2026 — closed with no report on file ?>
      <p class="next" style="color:var(--warn)">⚠ Closed without a report by <?= e((string)($job['closed_no_report_by'] ?? '')) ?> — “<?= e((string)$job['closed_no_report_reason']) ?>”.
        A report added now is recorded in its History and the Operations Manager is told.</p>
    <?php endif; ?>
    <?php if (trim((string)($job['closed_no_rn_reason'] ?? '')) !== ''): // owner, 28 Nov 2026 — closed without a Release Note
          $rsnJ = function_exists('job_norn_reasons') ? job_norn_reasons() : []; ?>
      <p class="next" style="color:var(--warn)">Closed without Release Note — <?= e($rsnJ[$job['closed_no_rn_reason']] ?? $job['closed_no_rn_reason']) ?><?= trim((string)($job['closed_no_rn_note'] ?? '')) !== '' ? ': ' . e((string)$job['closed_no_rn_note']) : '' ?>.</p>
    <?php endif; ?>
    <?php if (!empty($job['closed_no_fir'])): ?>
      <p class="next" style="color:var(--warn)">Closed without a Final Inspection Report — abortive visit.</p>
    <?php endif; ?>
  <?php elseif ($jLockedReport > 0): ?>
    <?php // Field #19 — the report is approved/issued and locked → close the job now. ?>
    <div class="step">🔒 The report is approved and issued.</div>
    <p class="next"><b>Next:</b> close the <?= e(Tl('job')) ?> — the inspection is complete and the report is locked.</p>
    <?php if ($jCanClose): ?><div class="cta"><a class="btn" href="/job-close?id=<?= (int)$job['id'] ?>">Close the <?= e(Tl('job')) ?> →</a></div>
    <?php else: ?><p class="next muted" style="font-size:12.5px">🔒 Locked — the close deadline has passed. A manager can reopen it (see below); reports and photographs can still be uploaded.</p><?php endif; ?>
  <?php elseif ($jReports > 0): ?>
    <div class="step">The report is written.</div>
    <p class="next"><b>Next:</b> issue it to the <?= e(Tl('client')) ?>, then close the <?= e(Tl('job')) ?>.</p>
    <?php if ($jCanClose): ?><div class="cta"><a class="btn small" href="/job-close?id=<?= (int)$job['id'] ?>">Close the <?= e(Tl('job')) ?> →</a></div><?php endif; ?>
  <?php elseif ($jOnSite): ?>
    <div class="step">Inspection done on site.</div>
    <p class="next"><b>Next:</b> write the report below, then close the <?= e(Tl('job')) ?>.</p>
    <div class="cta"><a class="btn small secondary" href="#reports">Go to the report</a></div>
  <?php elseif ($jArrivedAt !== ''): ?>
    <div class="step">On site since <?= e($jArrivedAt) ?>.</div>
    <p class="next"><b>Next:</b> write the report below. When you leave the site, tap <b>Record this</b> with <b>Left site</b>.</p>
    <div class="cta"><a class="btn small secondary" href="#reports">Go to the report</a> <a class="btn small secondary" href="#checkin">Site check-in</a></div>
  <?php elseif ($jSched && $job['scheduled_date'] < date('Y-m-d')): ?>
    <?php //  Owner, 29 Nov 2026 (bug fix) — the visit date has passed with no check-in
          //  or report on file. The page used to say "Scheduled … Next: the engineer
          //  goes to site" while the stage read "Report pending". ?>
    <div class="step">The visit date (<?= e($job['scheduled_date']) ?>) has passed.</div>
    <p class="next"><b>Next:</b> no site check-in or <?= e(Tl('report')) ?> is on file yet — record the check-in, or write the <?= e(Tl('report')) ?> if the visit took place.</p>
    <div class="cta"><a class="btn small secondary" href="#checkin">Site check-in</a> <a class="btn small secondary" href="#reports">Go to the <?= e(Tl('report')) ?></a></div>
  <?php elseif ($jSched): ?>
    <div class="step">Scheduled for <?= e($job['scheduled_date']) ?><?php if (function_exists('job_day_hours') && ((float)($job['day_hours'] ?? 0) > 0 || job_day_factor($job) < 1)): ?> · <?= e(hrs_txt(job_day_hours($job))) ?> a day · <?= e(job_day_unit_label($job)) ?><?php endif; ?>.</div>
    <p class="next"><b>Next:</b> the engineer goes to site and taps <b>Record this</b> on arrival (below).</p>
    <div class="cta"><a class="btn small secondary" href="#checkin">Site check-in</a></div>
  <?php else: ?>
    <div class="step">Not scheduled yet.</div>
    <p class="next"><b>Next:</b> set the visit date so the engineer knows when to go.<?php if (is_coordinator_level() && $jCanClose): ?> Use <b>Edit</b> above.<?php endif; ?></p>
  <?php endif; ?>
</div>

<?php
  $ccItems = [];
  if (empty($job['closed_flag'])) {
      $ccItems[] = [$jOnSite, $jOnSite ? 'Site check-in recorded'
          : ($jArrivedAt !== '' ? 'Arrived on site at ' . $jArrivedAt . ' — record "Left site" when leaving' : 'Site check-in not recorded yet')];
      try { $ccOpen = function_exists('job_visits_open_days') ? (array) job_visits_open_days($job) : [];
            if (function_exists('job_visits') && count(job_visits((int)$job['id'])) > 1)
                $ccItems[] = [!$ccOpen, $ccOpen ? count($ccOpen) . ' visit day(s) still open' : 'Every visit day closed']; } catch (Throwable $e) {}
      $ccNoRep = strtoupper((string)($job['reporting_frequency'] ?? '')) === 'NOREPORT';
      $ccItems[] = [$ccNoRep || $jReports > 0, $ccNoRep ? 'No ' . Tl('report') . ' agreed for this ' . Tl('job')
                    : ($jReports > 0 ? ucfirst(Tl('report')) . ' on file' : ucfirst(Tl('report')) . ' on file — or a reason when closing')];
      try { foreach ((array)(function_exists('job_final_docs_missing') ? job_final_docs_missing($job) : []) as $fdm)
                $ccItems[] = [false, is_array($fdm) ? implode(' ', array_map('strval', $fdm)) : (string)$fdm]; } catch (Throwable $e) {}
      $ccFieldInsp = function_exists('is_field_inspector') ? is_field_inspector() : (function_exists('is_inspector') && is_inspector());
      if (!$ccFieldInsp) {
          try { $ccBills = function_exists('job_bills_missing') ? (array) job_bills_missing($job) : [];
                if (function_exists('chargeable_heads') && chargeable_heads($job))
                    $ccItems[] = [!$ccBills, $ccBills ? 'Bills still to upload for: ' . implode(', ', array_map(fn($x) => is_array($x) ? (string)($x['label'] ?? $x['head'] ?? implode(' ', $x)) : (string)$x, $ccBills)) : 'Bills for client-paid expenses on file']; } catch (Throwable $e) {}
      }
      if (!$lock['locked']) { $ccLt = job_lock_text($lock);
          if ($ccLt !== '') $ccItems[] = [$lock['left'] === null || $lock['left'] > 1 || $lock['unlocked'], $ccLt . ($lock['left'] !== null && $lock['left'] <= 3 ? ' After that nothing on it can be changed, and your manager is told.' : '')]; }
  }
?>
  <?php if ($ccItems): ?>
  <div class="close-check">
    <div class="close-check-h">Before this <?= e(Tl('job')) ?> can be closed</div>
    <?php foreach ($ccItems as [$ccOk, $ccTxt]): ?><div class="ci <?= $ccOk ? 'ok' : 'todo' ?>"><?= $ccOk ? '✓' : '○' ?> <?= e($ccTxt) ?></div><?php endforeach; ?>
    <div class="muted" style="font-size:12px;margin-top:4px">The same checks the Close screen makes — shown here so nothing is a surprise.</div>
  </div>
  <?php endif; ?>
</div><!-- /.nextcard -->

<?php // ---- Everything on this job, at a glance — one index, jump anywhere ---- ?>
<?php if (!empty($glance)): ?>
<div class="panel job-glance" style="margin-top:12px;padding:10px 12px">
  <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
    <span class="muted" style="font-size:11.5px;font-weight:600;text-transform:uppercase;letter-spacing:.04em">On this <?= e(Tl('job')) ?></span>
    <?php foreach ($glance as $g): $has = (int)$g['n'] > 0; $link = ($g['href'] ?? '') !== ''; ?>
      <?php if ($link): ?>
        <a href="<?= e($g['href']) ?>" class="pill <?= $has ? 'p-info' : 'p-mut' ?>" style="text-decoration:none;font-size:12px<?= $has ? '' : ';opacity:.6' ?>">
          <b><?= (int)$g['n'] ?></b> <?= e($g['label']) ?>
        </a>
      <?php else: ?>
        <span class="pill <?= $has ? 'p-info' : 'p-mut' ?>" style="font-size:12px<?= $has ? '' : ';opacity:.6' ?>">
          <b><?= (int)$g['n'] ?></b> <?= e($g['label']) ?>
        </span>
      <?php endif; ?>
    <?php endforeach; ?>
    <?php if (can('mod.idems.edit') || is_master_of('idems')): ?>
      <a href="/document-new?job=<?= (int)$job['id'] ?><?= $job['call_id'] ? '&call='.(int)$job['call_id'] : '' ?>" class="pill p-ok" style="text-decoration:none;font-size:12px">+ New <?= e(Tl('report')) ?></a>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>

<?php // The whole record below is organised into tabs (app.js → initSectionTabs):
      // panels sharing a data-tab label become one tab, so this long screen reads
      // as Overview · Schedule & site · Reports & QA · Money instead of one endless
      // scroll. Tabs wrap so every one is visible without scrolling. ?>
<?php // A field engineer (role INSPECTOR) gets a phone-first, stripped view: their
      // work is the site check-in, the report and the QAP — not the desk/commercial
      // panels (the communication log, the contract-number gap notice, the client
      // bills, the expenses/profitability fold, invoicing). Those are HIDDEN for the
      // inspector, not merely collapsed — hiding them is what actually clears the
      // screen for someone standing at a plant gate on a phone. When there is
      // nothing left on a tab (e.g. Money), that whole tab stops appearing. Every
      // coordinator/manager, and anyone holding the money permissions, still sees
      // the full record. (The inspector's own travel/expenses guidance still lives
      // on the Site check-in panel, so no guidance is lost by dropping the Money tab.)
      $fieldInspector = function_exists('is_field_inspector') ? is_field_inspector() : (function_exists('is_inspector') && is_inspector()); ?>
<div data-tabs data-tabs-key="job">

<?php // The coordinator/manager console — guided playbook, assignment lifecycle
      // (hold/reassign/reschedule/cancel/no-show) and readiness/confirmation.
      // This is operations management, not the field engineer's view: an
      // inspector who cannot manage operations does not see it at all. Their
      // Overview is the contact/site card and the record below; their work is on
      // the Schedule & site and Reports & QA tabs.
      if (function_exists('tosrm_can_edit') && tosrm_can_edit()): ?>
  <?php if (function_exists('tosrm_render_playbook')): ?>
    <div data-tab="Overview"><a id="playbook"></a><?php tosrm_render_playbook($job); ?></div>
  <?php endif; ?>
<?php endif; ?>
<?php // Owner, 4 Dec 2026 — "Plan & changes": who works which day, and Change engineer ·
      // Add an engineer · Extend · Suspend / Resume · End early, with requests between the
      // two offices. Shown to the two offices' coordinators (the card checks who may act).
      if (function_exists('dc_migrate') && !$fieldInspector): ?>
  <div data-tab="Overview"><?php $dcBack = 'job'; require __DIR__ . '/_dep_changes.php'; ?></div>
<?php endif; ?>
<?php //  Combined visit (owner, 5–6 Dec 2026): the calls of one journey side by side, which one
      //  carries the travel, add / take out — or "Link as one visit" for calls allocated apart.
      if (function_exists('visit_box') && !$fieldInspector && ($vBox = visit_box($job, 'job')) !== ''): ?>
  <div data-tab="Overview"><?= $vBox ?></div>
<?php endif; ?>
<?php // The lifecycle tools, readiness & confirmation and the communication log — unchanged,
      // together under one "More" so the Overview stays short (owner, 4 Dec 2026).
      $dcMoreTosrm = function_exists('tosrm_can_edit') && tosrm_can_edit();
      $dcMoreComms = function_exists('tosrm_render_comms') && !$fieldInspector;
      if ($dcMoreTosrm || $dcMoreComms): ?>
<details class="fold" data-tab="Overview" id="more-ops">
  <summary>More <span class="sub">assignment lifecycle · readiness &amp; confirmation · communication log</span></summary>
  <div class="fold-body">
<?php if ($dcMoreTosrm): ?>
  <?php // Assignment lifecycle: hold, acceptance, reassignment / reschedule /
        // cancel / no-show, all with kept history. Collapsed to keep Overview short.
        if (function_exists('tosrm_render_job_panel')): ?>
    <details class="fold"><a id="assign"></a>
      <summary>Assignment lifecycle <span class="sub">hold, reschedule, reassign, no-show — with history</span></summary>
      <div class="fold-body"><?php tosrm_render_job_panel($job); ?></div>
    </details>
  <?php endif; ?>
  <?php // Readiness, client/vendor confirmation, and competence-at-allocation.
        if (function_exists('tosrm_render_readiness_panel')): ?>
    <details class="fold"><a id="ready"></a>
      <summary>Readiness &amp; confirmation <span class="sub">client / vendor confirmation &amp; the pre-execution checklist</span></summary>
      <div class="fold-body"><?php tosrm_render_readiness_panel($job); ?></div>
    </details>
  <?php endif; ?>
<?php endif; ?>
<?php // Phase 9 (TOSRM Slice E) — communication log on the job. A management panel
      // (client/coordinator correspondence), not field work — hidden from the inspector.
      if ($dcMoreComms): ?>
  <details class="fold"><a id="comms"></a>
    <summary>Communication log <span class="sub">calls, e-mails &amp; meetings on this <?= e(Tl('job')) ?></span></summary>
    <div class="fold-body"><?php tosrm_render_comms('JOB', (int)$job['id']); ?></div>
  </details>
<?php endif; ?>
  </div>
</details>
<?php endif; ?>

<?php // ---- Day-by-day plan & reshuffle -----------------------------------
      // A multi-day deputation can carry a different engineer on different days.
      // This shows the plan and lets a coordinator swap who goes on any one day
      // — the morning somebody calls in sick — without touching the rest of the
      // job. Only shown when there is genuinely more than one visit day.
      $vp = $visitPlan ?? [];
      $canReshuffle = !$job['closed_flag'] && (function_exists('job_allocate_role_can') ? job_allocate_role_can() : is_coordinator_level());
      if (count($vp) > 1): ?>
<div class="panel" id="visits" data-tab="Schedule &amp; site">
  <div class="ctitle" style="margin-top:0"><h3>Who goes on each day
    <span class="muted">(<?= count($vp) ?> <?= count($vp) === 1 ? 'day' : 'days' ?>)</span></h3></div>
  <?php $vpClash = count(array_filter($vp, fn($x) => $x['busy'] !== '')); ?>
  <?php if ($vpClash): ?>
    <div class="msg msg-warning" style="margin-top:0"><?= (int)$vpClash ?>
      day(s) have the assigned <?= e(Tlp('engineer')) ?> booked elsewhere — reassign below.</div>
  <?php endif; ?>
  <form method="post" action="/job-reassign?id=<?= (int)$job['id'] ?>">
    <table class="grid">
      <tr><th>Date</th><th><?= e(ucfirst(Tl('engineer'))) ?></th><th>Status</th></tr>
      <?php foreach ($vp as $x): ?>
        <tr>
          <td><?= e($x['weekday']) ?> <?= e($x['pretty']) ?></td>
          <td>
            <?php if ($canReshuffle): ?>
              <select class="form-control" name="visit_inspector[<?= e($x['date']) ?>]">
                <?php foreach (($inspectors ?? []) as $i): ?>
                  <option value="<?= (int)$i['id'] ?>" <?= (int)$i['id'] === (int)$x['inspector_id'] ? 'selected' : '' ?>>
                    <?= e($i['name']) ?><?= !empty($i['emp_code']) ? ' (' . e($i['emp_code']) . ')' : '' ?></option>
                <?php endforeach; ?>
              </select>
            <?php else: ?><?= e($x['inspector_name'] ?: '—') ?><?php endif; ?>
          </td>
          <td>
            <?php if (!$x['working']): ?><span class="pill p-mut">non-working day</span>
            <?php elseif ($x['busy'] !== ''): ?><span class="pill p-bad"><?= e($x['busy']) ?></span>
            <?php else: ?><span class="pill p-ok">free</span><?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
    </table>
    <?php if ($canReshuffle): ?>
      <div style="margin-top:12px"><button class="btn" type="submit">Update day-by-day plan</button>
        <span class="muted" style="margin-left:8px">Changing a day here does not change the job's main <?= e(Tl('engineer')) ?>.</span></div>
    <?php endif; ?>
  </form>
</div>
<?php endif; ?>

<?php // ---- Phase 7 (PDSO): deputation & site-operations panel — only for a
      // deputation posting; reuses this job, adds the site-ops layer.
      if (!empty($dep)) require __DIR__ . '/_deputation_panel.php';
      //  Owner, 7 Dec 2026 — a person leaving this deputation: reliever or approved replacement.
      if (!empty($dep)) require __DIR__ . '/_dep_relief.php'; ?>

<?php // ---- §WO-8: day-by-day completion — close each visit with its report
      if (count($vp) > 1 && empty($job['closed_flag'])): ?>
<div class="panel" id="visit-close" data-tab="Schedule &amp; site">
  <div class="ctitle" style="margin-top:0"><h3>Day-by-day completion
    <span class="muted">— close each visit with its report; the <?= e(Tl('job')) ?> closes once every working day is done</span></h3></div>
  <?php // Module 21 — don't let a day be closed off while a hold/witness point is open. ?>
  <?php $vcHwOpen = function_exists('hwp_open_count') ? hwp_open_count((int)$job['id']) : 0; ?>
  <?php if ($vcHwOpen): ?>
    <div class="msg msg-error" style="margin:0 0 10px">✋ <?= (int)$vcHwOpen ?> open hold / witness point<?= $vcHwOpen===1?'':'s' ?> — the manufacturer should not proceed / despatch until these are cleared or waived (<a href="#holdpoints">open the panel</a>).</div>
  <?php endif; ?>
  <?php // TPIA Phase 1 — each day closes with ITS report (a "No report" job needs
        // none), or as "No inspection" with a reason (owner D8, 25 Nov 2026).
        $vcNoReport = strtoupper((string)($job['reporting_frequency'] ?? '')) === 'NOREPORT';
        $vcPerDay = in_array(strtoupper((string)($job['reporting_frequency'] ?? '')), ['PER_DAY', 'DAILY'], true);
        $vcReasons = function_exists('visit_no_insp_reasons') ? visit_no_insp_reasons() : [];
        $vcLine = function_exists('ops_report_progress_line') ? ops_report_progress_line($job) : ''; ?>
  <?php if ($vcLine !== ''): ?><p style="margin:0 0 8px"><b><?= e($vcLine) ?></b></p><?php endif; ?>
  <div class="table-wrap"><table class="grid">
    <tr><th>Date</th><th><?= e(ucfirst(Tl('engineer'))) ?></th><th>Status</th><th>Report &amp; close</th></tr>
    <?php foreach ($vp as $x): ?>
      <tr>
        <td><?= e($x['weekday']) ?> <?= e($x['pretty']) ?></td>
        <td><?= e($x['inspector_name'] ?: '—') ?></td>
        <td><?php if (!$x['working']): ?><span class="pill p-mut">non-working</span>
            <?php elseif (!empty($x['done'])): ?><span class="pill p-ok">closed</span>
            <?php elseif (!empty($x['no_insp'])): ?><span class="pill p-mut" title="<?= e($x['status_label'] ?? '') ?>">no inspection</span>
            <?php else: ?><span class="pill" style="background:var(--warn);color:var(--on-brand)">open</span><?php endif; ?>
            <?php if (!empty($x['status_label']) && strpos((string)$x['status_label'], 'moved from') !== false): ?><br><small class="muted"><?= e($x['status_label']) ?></small><?php endif; ?></td>
        <td><?php if (!empty($x['done'])): ?><span style="min-width:0">
              <?php if (!empty($x['report_link'])): ?><a href="<?= e($x['report_link']) ?>" target="_blank" rel="noopener">report</a>
              <?php else: ?><span class="muted"><?= $vcNoReport ? 'no report needed' : 'report on file' ?></span><?php endif; ?>
              <?php if (!empty($x['closed_by'] ?? '')): ?> <span class="muted" style="font-size:11px">by <?= e($x['closed_by']) ?></span><?php endif; ?></span>
            <?php elseif (!empty($x['no_insp'])): ?><span style="min-width:0">
              <span class="muted"><?= e(preg_replace('/^No inspection — /', '', (string)($x['status_label'] ?? ''))) ?></span>
              <?php if (!empty($x['closed_by'] ?? '')): ?> <span class="muted" style="font-size:11px">by <?= e($x['closed_by']) ?></span><?php endif; ?></span>
            <?php elseif ($x['working'] && (job_dayactions_can() || (function_exists('exp_visit_is_mine') && exp_visit_is_mine((int)my_inspector_id(), $job, $x['date'])))): /* Expenses Phase 1 — his own day too */ ?>
              <?php // one block, so the phone card (td = flex row) stacks it under its label ?>
              <div style="flex:1 1 auto;min-width:0;text-align:left">
              <form method="post" action="/job-visit-close?id=<?= (int)$job['id'] ?>" style="display:flex;gap:6px;align-items:center;flex-wrap:wrap">
                <input type="hidden" name="date" value="<?= e($x['date']) ?>">
                <?php if (!$vcNoReport): ?>
                <input class="form-control" name="report_link" aria-label="Report link for <?= e($x['pretty']) ?>"
                       placeholder="<?= $vcPerDay ? 'report link — or leave blank to use this day\'s report' : 'report link — or leave blank to use the report on file' ?>" style="flex:1 1 220px;min-width:0;max-width:320px">
                <?php endif; ?>
                <button class="btn small" type="submit"><?= $vcNoReport ? 'Close day (no report needed)' : 'Close day' ?></button>
              </form>
              <?php if ($vcReasons): ?>
              <details style="margin-top:6px"><summary class="muted" style="cursor:pointer;font-size:12.5px">No inspection this day…</summary>
                <form method="post" action="/job-visit-no-inspection?id=<?= (int)$job['id'] ?>" style="display:flex;gap:6px;align-items:flex-end;flex-wrap:wrap;margin-top:6px">
                  <input type="hidden" name="date" value="<?= e($x['date']) ?>">
                  <label style="font-size:12px">Why<br><select class="form-control" name="reason" required>
                    <option value="">— pick —</option>
                    <?php foreach ($vcReasons as $rk => $rl): ?><option value="<?= e($rk) ?>"><?= e($rl) ?></option><?php endforeach; ?>
                  </select></label>
                  <label style="font-size:12px">Note <span class="muted">(needed for Other)</span><br><input class="form-control" name="reason_note" maxlength="400" style="width:220px;max-width:100%"></label>
                  <label style="font-size:12px">New date <span class="muted">(if moved)</span><br><input class="form-control" type="date" name="new_date" min="<?= e(date('Y-m-d', strtotime($x['date'] . ' +1 day'))) ?>"></label>
                  <button class="btn small secondary" type="submit">Close as no inspection</button>
                </form>
                <small class="muted">The planned date stays on record with the reason. No report is owed for the day and it is not billed.</small>
              </details>
              <?php endif; ?>
              </div>
            <?php else: ?><span class="muted">—</span><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
  </table></div>
</div>
<?php endif; ?>

<?php // ---- Site check-in -------------------------------------------------
      // The engineer photographs the work at the plant, drives home, and writes
      // the report that evening. So neither the report nor the upload says
      // anything about where the inspection happened. This does: one tap, ON
      // SITE, at the time. It is what the photographs are later compared with,
      // and it is the fallback for a phone that strips location from its
      // pictures — which many corporate phones do.
      $visits = function_exists('site_visits') ? site_visits((int)$job['id']) : [];
      //  F-OP-01 (owner, 22 Nov 2026): only the engineer assigned to this job records
      //  its check-in — the same rule /site-checkin enforces. Coordinators see the record.
      $canCheckIn = !$job['closed_flag'] && function_exists('site_checkin_is_assigned')
          && site_checkin_is_assigned((int)$job['id'], (int)(current_user()['inspector_id'] ?? 0));
      //  FD-04 (owner, 2 Dec 2026): only on an inspection day, never on a leave day — the
      //  reason is shown instead of the "Record this" box.
      $ciBlock = ($canCheckIn && function_exists('site_checkin_day_block'))
          ? site_checkin_day_block($job, (int)(current_user()['inspector_id'] ?? 0)) : '';
      if ($ciBlock !== '') $canCheckIn = false; ?>
<div class="panel" id="checkin" data-tab="Schedule &amp; site">
  <div class="ctitle" style="margin-top:0"><h3>Site check-in <span class="muted">(<?= count($visits) ?>)</span></h3></div>
  <?php //  V69 — the two impartiality confirmations on this job: the coordinator's at allocation, the engineer's at punch-in. ?>
  <p class="muted" style="font-size:12px;margin:0 0 8px">🛡️ No-conflict check —
    <?= !empty($job['impartiality_ok']) ? 'coordinator: ✓ ' . e($job['impartiality_by'] ?: '') . (!empty($job['impartiality_at']) ? ' on ' . e(fdate(substr((string)$job['impartiality_at'], 0, 10))) : '') : 'coordinator: not ticked' ?> ·
    <?= !empty($job['impartiality_eng_ok']) ? e(Tl('engineer')) . ': ✓ ' . e($job['impartiality_eng_by']) . (!empty($job['impartiality_eng_at']) ? ' at punch-in, ' . e(fdate(substr((string)$job['impartiality_eng_at'], 0, 10)) . ' ' . substr((string)$job['impartiality_eng_at'], 11, 5)) : '') : e(Tl('engineer')) . ': confirms before the first punch-in' ?></p>
  <?php // The timesheet is not typed — it is built from these punches. Say so here,
        //  so an engineer knows that checking IN and OUT on site is how their hours
        //  are recorded. Coordinators/managers get a link to the assembled sheet. ?>
  <p class="muted" style="font-size:12px;margin:0 0 10px">
    Check <b>in</b> when you reach site and <b>out</b> when you leave — this is how your
    time is recorded. Your <?= e(Tl('report')) ?> and closure days come from here, and the
    <?php if (function_exists('timesheet_can') && timesheet_can()): ?><a href="/timesheet?ins=<?= (int)($job['inspector_id'] ?? 0) ?>">monthly timesheet</a><?php else: ?>monthly timesheet<?php endif; ?>
    is built automatically from these punches. (Travel &amp; expenses go on your <a href="/vouchers">voucher</a>.)
  </p>
  <?php if (function_exists('geofence_on') && geofence_on()): $gt = geofence_target($job); ?>
    <?php if ($gt): ?>
      <div class="msg msg-info" style="margin-top:0;margin-bottom:10px">📍 Punch-in is fenced to <b><?= e($gt['label']) ?></b> —
        only works within <b><?= (int)$gt['radius'] ?> m</b> of the site, and a photo is required.
        <?php if ($gt['source'] === 'party'): ?><span class="muted">(using the party's location)</span><?php endif; ?></div>
    <?php else: ?>
      <div class="msg msg-warning" style="margin-top:0;margin-bottom:10px">Geofencing is on but this job has no site location set, so punch-in is not fenced. Set one below.</div>
    <?php endif; ?>
    <?php // On-site capture — the engineer standing at the site pins its EXACT location
          //  from their own device GPS (the reliable fix when the coordinates were never
          //  known). Saved to the site address so every future inspection here inherits
          //  it. Shown while the site is not yet pinned to its own point.
          $siteUnpinned = !$gt || ($gt['source'] ?? '') === 'party';
          $canPinSite = is_coordinator_level() || is_master()
              || ($fieldInspector && (int)(current_user()['inspector_id'] ?? 0) === (int)($job['inspector_id'] ?? 0));
          if ($siteUnpinned && $canPinSite && empty($job['closed_flag'])): ?>
      <form method="post" action="/site-geo-capture" id="sgcForm" style="margin:0 0 10px">
        <input type="hidden" name="_csrf" value="<?= e(function_exists('csrf_token') ? csrf_token() : '') ?>">
        <input type="hidden" name="id" value="<?= (int)$job['id'] ?>">
        <input type="hidden" name="coords" id="sgcCoords">
        <button class="btn small" type="button" id="sgcBtn">📍 I’m at the site — save its exact location</button>
        <span class="muted" id="sgcMsg" style="font-size:12px"></span>
      </form>
      <script>(function(){var b=document.getElementById('sgcBtn'),m=document.getElementById('sgcMsg');if(!b)return;
        b.addEventListener('click',function(){if(!navigator.geolocation){m.textContent='This browser cannot give a location.';return;}
          b.disabled=true;m.textContent='Getting your location…';
          navigator.geolocation.getCurrentPosition(function(p){document.getElementById('sgcCoords').value=p.coords.latitude.toFixed(7)+', '+p.coords.longitude.toFixed(7);document.getElementById('sgcForm').submit();},
            function(err){b.disabled=false;m.textContent='No location: '+(err&&err.message?err.message:'permission refused')+'.';},{enableHighAccuracy:true,timeout:15000,maximumAge:0});});})();</script>
    <?php endif; ?>
    <?php if (is_coordinator_level() || is_master()): ?>
      <details style="margin-bottom:12px"><summary style="cursor:pointer;font-size:13px" class="muted">Set / adjust this job's exact site location</summary>
        <div style="margin-top:8px;max-width:520px"><?= geofence_editor('job-geo', (int)$job['id'],
            ['lat'=>$job['site_lat'] ?? null, 'lon'=>$job['site_lon'] ?? null, 'rad'=>(int)($job['site_geofence_m'] ?? 0), 'label'=>$job['site_label'] ?? ''], true) ?></div>
      </details>
    <?php endif; ?>
  <?php endif; ?>
  <?php if ($visits): ?>
    <table class="dt">
      <thead><tr><th>What / when</th><th>Where</th><th>Accuracy</th><th>Photo</th><th>Who</th><th>Note</th></tr></thead>
      <tbody>
      <?php foreach ($visits as $v): ?>
        <?php $mpLbl = function_exists('mp_visit_label') ? mp_visit_label($v) : ''; ?>
        <tr<?= $mpLbl !== '' ? ' class="mp-late"' : '' ?>><td class="muted"><strong><?= e(VISIT_KINDS[$v['kind'] ?? 'ENTRY'] ?? $v['kind']) ?><?= $mpLbl !== '' ? ' — entered later' : '' ?></strong><br><?= e(fdate(substr((string)$v['at'], 0, 10)) . ', ' . substr((string)$v['at'], 11, 5)) ?></td>
          <td><?php if ($v['lat'] !== null): ?>
                <a href="<?= e(geo_map_url($v['lat'], $v['lon'])) ?>" target="_blank" rel="noopener"><?= e(geo_pretty($v['lat'], $v['lon'])) ?></a>
              <?php else: ?>—<?php endif; ?></td>
          <td class="muted"><?= $v['accuracy'] !== null ? e(round((float)$v['accuracy'])) . ' m' : '—' ?></td>
          <td><?= !empty($v['photo_name'])
                ? '<a href="/checkin-photo?id=' . (int)$v['id'] . '" target="_blank" rel="noopener">photo</a>'
                : '<span class="muted">—</span>' ?></td>
          <td><?= e($v['by_user']) ?></td>
          <td class="muted"><?php if ($mpLbl !== ''): ?><span class="pill p-warn"><?= e($mpLbl) ?></span><br><?php endif; ?><?php //  a punch copied from another call of the combined visit is not a warning
                if (strpos(',' . (string)$v['flags'] . ',', ',VISIT,') !== false): ?><span class="pill p-ok">🔗 one punch</span> <?php endif; ?><?= e($v['note']) ?>
            <?php foreach (array_filter(explode(',', (string)$v['flags']), fn($x) => $x !== '' && $x !== 'VISIT' && !($mpLbl !== '' && $x === 'LATE_ENTRY')) as $fl): ?>
              <span class="pill p-warn"><?= e(EV_FLAGS[$fl] ?? $fl) ?></span><?php endforeach; ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php else: ?>
    <p class="sub" style="margin-top:0">Nothing recorded on site yet.</p>
  <?php endif; ?>
  <?php //  Owner, 5 Dec 2026 — missed arrival / departure: the engineer asks here, a manager decides
        //  (here or from "Missed punches to approve"). Every step is in History.
        if (function_exists('mp_requests_for')):
          $mpMe = (int)(current_user()['inspector_id'] ?? 0);
          $mpAsk = ($mpMe && function_exists('mp_askable') && function_exists('site_checkin_is_assigned') && site_checkin_is_assigned((int)$job['id'], $mpMe)) ? mp_askable($job, $mpMe) : [];
          $mpAll = mp_requests_for((int)$job['id']);
          $mpShow = array_values(array_filter($mpAll, fn($r) => $r['status'] !== 'ACCEPTED'));
          if ($mpAsk || $mpShow): ?>
  <div class="mp-box">
    <?php foreach ($mpAsk as $a): $lastR = $a['last']; if ($lastR && $lastR['status'] === 'PENDING') continue;
          $mx = $a['asks'] >= MP_MAX_ASKS; ?>
      <div class="mp-miss"><b><?= e(ucfirst(mp_kind_word($a['kind']))) ?> missing — <?= e(date('D', strtotime($a['date'])) . ' ' . fdate($a['date'])) ?></b>
        <div class="muted" style="font-size:12.5px"><?= isset($a['have']['ENTRY']) ? 'Arrived ' . e($a['have']['ENTRY']) . ' (on site). ' : '' ?><?= isset($a['have']['EXIT']) ? 'Left ' . e($a['have']['EXIT']) . ' (on site). ' : '' ?>No <?= e(mp_kind_word($a['kind'])) ?> was recorded.
          <?php if ($lastR && $lastR['status'] === 'REJECTED'): ?><br><span style="color:var(--bad)">Rejected by <?= e($lastR['decided_by']) ?>: “<?= e($lastR['decide_reason']) ?>”</span><?= $mx ? '' : ' — you may ask once more.' ?><?php endif; ?></div>
        <?php if (!$mx): ?>
        <details class="mp-ask"><summary class="btn small">Add missed <?= e(mp_kind_word($a['kind'])) ?></summary>
          <form method="post" action="/missed-punch" class="mp-form">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="do" value="ask">
            <input type="hidden" name="job_id" value="<?= (int)$job['id'] ?>"><input type="hidden" name="date" value="<?= e($a['date']) ?>"><input type="hidden" name="kind" value="<?= e($a['kind']) ?>">
            <label>Actual time you <?= $a['kind'] === 'EXIT' ? 'left' : 'arrived' ?> <input class="form-control" type="time" name="time" required></label>
            <label>Why it was missed (required) <textarea class="form-control" name="reason" rows="2" minlength="<?= (int)MP_REASON_MIN ?>" required placeholder="e.g. Phone battery died before leaving the plant gate."></textarea></label>
            <button class="btn" type="submit">Send for approval</button>
          </form>
        </details>
        <?php else: ?><div class="muted" style="font-size:12.5px">Rejected twice — ask your manager to close the <?= e(Tl('job')) ?> with a reason.</div><?php endif; ?>
      </div>
    <?php endforeach; ?>
    <?php foreach ($mpShow as $r): $canDec = $r['status'] === 'PENDING' && function_exists('mp_can_decide') && mp_can_decide($r, $job); ?>
      <div class="mp-req"><span class="pill <?= $r['status'] === 'PENDING' ? 'p-warn' : 'p-bad' ?>"><?= e(MP_STATUS[$r['status']] ?? $r['status']) ?></span>
        Missed <?= e(mp_kind_word($r['kind'])) ?> of <?= e(fdate($r['visit_date'])) ?> — <b><?= e($r['at_time']) ?></b>, asked by <?= e($r['asked_by']) ?> on <?= e(fdate(substr((string)$r['asked_at'], 0, 10))) ?>:
        <span class="muted">“<?= e($r['reason']) ?>”</span>
        <?php if ($r['status'] === 'REJECTED'): ?><span class="muted"> · rejected by <?= e($r['decided_by']) ?>: “<?= e($r['decide_reason']) ?>”</span><?php endif; ?>
        <?php if ($canDec): ?>
          <form method="post" action="/missed-punch" class="mp-dec">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
            <input type="hidden" name="back" value="job"><input type="hidden" name="job_id" value="<?= (int)$job['id'] ?>">
            <button class="btn small" type="submit" name="do" value="accept">Accept</button>
            <input class="form-control" name="why" placeholder="Reason, if rejecting" aria-label="Reason for rejecting">
            <button class="btn small secondary" type="submit" name="do" value="reject">Reject</button>
          </form>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
  <?php endif; endif; ?>
  <?php $win = function_exists('site_visit_window') ? site_visit_window((int)$job['id']) : ['minutes'=>null];
        if ($win['minutes'] !== null): ?>
    <p class="pill p-ok" style="display:inline-block;margin:0 0 8px">On site
      <?= e(substr((string)$win['in']['at'], 11, 5)) ?> to <?= e(substr((string)$win['out']['at'], 11, 5)) ?>
      — <?= (int)floor($win['minutes'] / 60) ?> h <?= (int)($win['minutes'] % 60) ?> min.</p>
  <?php endif; ?>
  <?php //  Owner, 5 Dec 2026 (B): once closed, the "needs a check-in" warning is gone; a close a manager
        //  approved without a check-in says so — who, when and why — here and in History.
        if (!empty($job['closed_flag']) && (int)($job['attendance_missing'] ?? 0) === 1): ?>
    <p class="msg msg-warning" style="margin:0 0 8px">Closed without a complete site check-in — approved by
      <b><?= e((string)($job['attendance_override_by'] ?? '')) ?></b><?= !empty($job['attendance_override_at']) ? ' on ' . e(fdate(substr((string)$job['attendance_override_at'], 0, 10))) : '' ?>:
      “<?= e((string)($job['attendance_override_reason'] ?? '')) ?>”</p>
  <?php endif; ?>
  <?php $ciMiss = empty($job['closed_flag']) && function_exists('site_visit_close_missing') ? site_visit_close_missing($job) : [];
        if ($ciMiss): ?>
    <p class="pill p-warn" style="display:inline-block;margin:0 0 8px">Before this
      <?= e(Tl('job')) ?> can be closed it needs <?= e(implode(' and ', $ciMiss)) ?>.</p>
  <?php endif; ?>
  <?php if (!empty($ciBlock)): ?>
    <p class="msg" style="margin:8px 0 0;background:var(--soft);border:1px solid var(--line);border-radius:10px;padding:10px 12px">📅 <?= e($ciBlock) ?></p>
  <?php endif; ?>
  <?php if ($canCheckIn): ?>
  <?php // Module 47 — draft-protect the note on a flaky field connection. offline.js
        // saves only the visible text (GPS/photo/hidden fields are never persisted), so
        // an inspector who loses signal mid-check-in keeps what they typed. ?>
  <?php //  Combined visit (owner, 5–6 Dec 2026, Q2): one arrival and one departure for every call of the visit.
        $vInfo = function_exists('visit_info') ? visit_info($job) : null; if ($vInfo && count($vInfo['live']) > 1): ?>
    <div class="msg msg-info" style="margin:0 0 10px;font-size:13px">🔗 <b>Combined visit <?= e($vInfo['code']) ?> — <?= count($vInfo['live']) ?> <?= e(Tlp('call')) ?> at this <?= e(Tl('vendor')) ?>.</b>
      Record your arrival and departure once, here or on any of them — it counts for all:
      <?php foreach ($vInfo['live'] as $vl): ?><a href="/job?id=<?= (int)$vl['id'] ?>" style="margin-right:8px"><?= e($vl['call_code']) ?></a><?php endforeach; ?>
      <br>Write one report for each <?= e(Tl('call')) ?>.<?php if ($vInfo['travel']): ?> The journey is claimed on <?= e($vInfo['travel']['call_code']) ?>.<?php endif; ?></div>
  <?php endif; ?>
  <form method="post" action="/site-checkin" id="ciForm" enctype="multipart/form-data"
        data-autosave="checkin-<?= (int)$job['id'] ?>"
        style="display:flex;gap:8px;align-items:end;flex-wrap:wrap;margin-top:8px">
    <input type="hidden" name="job_id" value="<?= (int)$job['id'] ?>">
    <input type="hidden" name="gps" id="ciGps">
    <input type="hidden" name="device_at" id="ciAt">
    <div class="ff" style="margin:0"><label>What</label>
      <select class="form-control" name="kind">
        <?php foreach (VISIT_KINDS as $k=>$v): ?><option value="<?= e($k) ?>"><?= e($v) ?></option><?php endforeach; ?>
      </select></div>
    <?php // capture="environment" opens the rear camera straight away on a
          // phone, and falls back to an ordinary file chooser on a laptop —
          // which is why this needs no Android app to work in the field. ?>
    <div class="ff" style="margin:0"><label>Photograph<?= checkin_photo_required() ? ' *' : ' (optional)' ?></label>
      <input class="form-control" type="file" name="photo" accept="image/*" capture="environment"></div>
    <div class="ff" style="margin:0;min-width:220px"><label>Note</label>
      <input class="form-control" name="note" placeholder="gate number, unit, who you met"></div>
    <button class="btn" type="button" id="ciBtn">📍 Record this</button>
    <span class="muted" id="ciMsg" style="font-size:13px"></span>
    <?php //  V69 — before the first arrival on this job: who is involved, and "no conflict" (or "I have one").
          if (function_exists('imp_eng_box')) { echo imp_eng_box($job, (int)(current_user()['inspector_id'] ?? 0)); echo imp_eng_js(); } ?>
  </form>
  <small class="muted">The time is <strong>ours, not the phone's</strong> — a device clock can be changed, and a
    browser cannot read the mobile network's clock, so the server stamps it. The location is the browser's fix at
    the moment you press the button, which for a check-in really is where you are standing. Writing the report at
    home later changes none of this.</small>
  <script>
  (function(){
    var b=document.getElementById('ciBtn'), m=document.getElementById('ciMsg');
    if(!b) return;
    b.addEventListener('click', function go(){
      var f=document.getElementById('ciForm');
      if (window.impGate && !window.impGate(f, '<?= (int)$job['id'] ?>', f.querySelector('[name=kind]').value, go)) return;
      if(!navigator.geolocation){ m.textContent='This browser cannot give a location.'; return; }
      b.disabled=true; m.textContent='Getting your location…';
      navigator.geolocation.getCurrentPosition(function(p){
        document.getElementById('ciGps').value=[p.coords.latitude,p.coords.longitude,p.coords.accuracy].join(',');
        document.getElementById('ciAt').value=new Date().toISOString();
        document.getElementById('ciForm').submit();
      }, function(err){
        b.disabled=false;
        m.textContent='No location: '+(err && err.message ? err.message : 'permission refused')+'.';
      }, {enableHighAccuracy:true, timeout:15000, maximumAge:0});
    });
  })();
  </script>
  <?php elseif (!$job['closed_flag']): ?>
  <p class="sub" style="margin-top:6px">Check-in is recorded by the <?= e(Tl('engineer')) ?> assigned to this <?= e(Tl('job')) ?>, on site, from their own login.</p>
  <?php endif; ?>
</div>

<?php // The deadline, said out loud while there is still time to act on it —
      // and after, said plainly, with what can still be done. ?>
<?php if ($lock['locked']): ?>
  <div class="msg-error">
    <strong>🔒 Locked.</strong> <?= e(job_lock_text($lock)) ?>
    Dates, man-days, expenses and credit are fixed as they stand.
    <strong>Reports and photographs can still be uploaded</strong> — that is not blocked.
    <?php if (can_unlock_job()): ?>
      <form method="post" action="/job-unlock?id=<?= (int)$job['id'] ?>" style="margin-top:10px;display:flex;gap:8px;flex-wrap:wrap;align-items:flex-end">
        <div class="ff" style="margin:0;min-width:240px"><label>Why is it being reopened?</label>
          <input class="form-control" type="text" name="reason" required placeholder="e.g. client confirmed the second visit date late"></div>
        <div class="ff" style="margin:0;width:120px"><label>For how many days</label>
          <input class="form-control" type="number" name="days" value="3" min="1" max="30"></div>
        <button class="btn" type="submit">Reopen it</button>
      </form>
      <p class="muted" style="margin-top:6px">The reason and your name are kept with the <?= e(Tl('job')) ?> and written to the audit trail.</p>
    <?php else: ?>
      <br>Ask a manager to reopen it if a figure genuinely has to be corrected.
    <?php endif; ?>
  </div>
<?php elseif ($lock['unlocked']): ?>
  <div class="msg-warning"><strong>Reopened until <?= e($job['unlock_until']) ?>.</strong>
    <?= e($job['unlock_reason']) ?> — reopened by <?= e($job['unlocked_by']) ?>.
    Close it before then or it locks again.</div>
<?php endif; /* the "close within N days" warning is now a line in the Next-step card */ ?>
<?php //  Owner, 6 Dec 2026 (J) — reopen a CLOSED deputation: a manager, with a reason, while not invoiced. ?>
<?php if (!empty($job['closed_flag']) && function_exists('job_reopen_role_can') && job_reopen_role_can($job)): $reopenWhy = job_reopen_problem($job); ?>
  <details class="panel" id="reopen" style="border-left:4px solid var(--line)">
    <summary><b>Reopen this <?= e(Tl('job')) ?></b> <span class="muted">— it was closed<?= !empty($job['closed_at']) ? ' on ' . e(fdate(substr((string)$job['closed_at'], 0, 10))) : '' ?>.</span></summary>
    <?php if ($reopenWhy !== ''): ?>
      <p class="muted" style="margin-top:8px"><?= e($reopenWhy) ?></p>
    <?php else: ?>
      <form method="post" action="/job-reopen?id=<?= (int)$job['id'] ?>" style="margin-top:10px;display:flex;gap:8px;flex-wrap:wrap;align-items:flex-end">
        <div class="ff" style="margin:0;min-width:260px;flex:1"><label>Why is it being reopened?</label>
          <input class="form-control" type="text" name="reason" required minlength="5" placeholder="e.g. the client asked for one more day's report"></div>
        <button class="btn" type="submit">Reopen it</button>
      </form>
      <p class="muted" style="margin-top:6px">It goes back into the open <?= e(Tlp('job')) ?> and is closed again the normal way. The close and your reason stay in its History.</p>
    <?php endif; ?>
  </details>
<?php endif; ?>

<?php
  // ---- Who to call, and where to go ---------------------------------------
  // The engineer is standing at a gate. Everything needed to get in and to
  // reach somebody is here, on the job itself, tap-to-dial and tap-to-mail —
  // it used to exist only in the assignment e-mail, or not at all.
  $cRow = function ($info, $kind) {
    if (!$info) return '';
    $out = '';
    $contacts = array_slice($info['contacts'] ?? [], 0, 3);
    foreach ($contacts as $c) {
      $nm = trim((string)($c['name'] ?? ''));
      if ($nm === '') continue;
      $mob = trim((string)(($c['mobile'] ?? '') ?: ($c['phone'] ?? '')));
      $em  = trim((string)($c['email'] ?? ''));
      $out .= '<div class="ct-row"><b>' . e($nm) . '</b>';
      if (!empty($c['designation'])) $out .= ' <span class="muted">' . e($c['designation']) . '</span>';
      if (!empty($c['is_primary'])) $out .= ' <span class="pill p-info">primary</span>';
      $out .= '<div class="ct-links">';
      $out .= $mob !== '' ? '<a href="tel:' . e(preg_replace('/[^0-9+]/', '', $mob)) . '">📞 ' . e($mob) . '</a>' : '<span class="muted">no number</span>';
      $out .= $em !== '' ? ' <a href="mailto:' . e($em) . '">✉️ ' . e($em) . '</a>' : '';
      $out .= '</div></div>';
    }
    return $out ?: '<p class="muted" style="margin:0">No contact on file for this ' . e($kind) . '.</p>';
  };
  $addrLine = function ($a) {
    if (!$a) return '';
    $bits = function_exists('addr_text') ? array_filter([addr_text($a)]) : array_filter([$a['line1'] ?? '', $a['line2'] ?? '', $a['city'] ?? '', $a['state'] ?? '', $a['pincode'] ?? '']);
    return implode(', ', $bits);
  };
  // The site: the address named on the call, else the vendor's primary address,
  // else the client's — whichever is the best answer we actually have.
  $site = $siteAddr;
  if (!$site && !empty($vendorInfo['addresses'])) $site = $vendorInfo['addresses'][0];
  if (!$site && !empty($clientInfo['addresses'])) $site = $clientInfo['addresses'][0];
  $siteTxt = $addrLine($site);
?>
<?php // ---- Module 27: §4.2 confidentiality at the point of work — does the assigned
      // person have a current undertaking, and what is the client's NDA obligation?
      // Read-only; blocks nothing. Shown to managers/coordinators, not field inspectors. ?>
<?php if (!$fieldInspector && function_exists('conf_job_status') && function_exists('conf_can_view') && conf_can_view()):
    $cf = conf_job_status($job); $ci = $cf['inspector']; $nda = $cf['nda'];
    if ($ci || $nda): ?>
<div class="panel" data-tab="Overview" style="border-left:3px solid var(--<?= ($ci && $ci['state']!=='ok') ? 'warn' : 'line' ?>)">
  <h3 class="tab-sub" style="margin-top:0">Confidentiality (§4.2)</h3>
  <?php if ($ci): ?>
    <div style="margin:2px 0">
      <?php if ($ci['state']==='ok'): ?>
        <span class="pill p-ok">Undertaking current</span>
        <span class="muted" style="font-size:12.5px">signed <?= e(fdate($ci['live']['signed_on'])) ?><?= trim((string)$ci['live']['valid_to'])!=='' ? ', valid to '.e(fdate($ci['live']['valid_to'])) : '' ?></span>
      <?php elseif ($ci['state']==='lapsed'): ?>
        <span class="pill p-warn">Undertaking lapsed</span>
        <span class="muted" style="font-size:12.5px">last signed <?= e(fdate($ci['lapsed']['signed_on'])) ?> — <a href="/confidentiality">renew it</a></span>
      <?php else: ?>
        <span class="pill p-bad">No confidentiality undertaking on file</span>
        <span class="muted" style="font-size:12.5px">for the assigned <?= e(Tl('inspector')) ?> — <a href="/confidentiality">record one</a></span>
      <?php endif; ?>
    </div>
  <?php endif; ?>
  <?php if ($nda && trim((string)$nda['ends'])!==''): ?>
    <div style="margin:4px 0;font-size:12.5px" class="muted">🔒 <?= e(TH('client')) ?> NDA<?= $nda['title']!=='' ? ' ('.e($nda['title']).')' : '' ?> — obligation runs to <strong><?= e(fdate($nda['ends'])) ?></strong>, including after this <?= e(Tl('job')) ?> closes.</div>
  <?php endif; ?>
  <p class="muted" style="font-size:11.5px;margin:6px 0 0">Advisory — the record of who committed to confidentiality for this work; nothing here blocks the <?= e(Tl('job')) ?>.</p>
</div>
<?php endif; endif; ?>

<div class="panel" data-tab="Overview">
  <h3 class="tab-sub" style="margin-top:0">Who to contact, and where to go</h3>
  <div class="panel-split">
    <div>
      <span class="lab-sm"><?= e(TH('client')) ?> — <?= e($job['client_disp'] ?: $job['client_name'] ?: '—') ?></span>
      <?= $cRow($clientInfo, Tl('client')) ?>
    </div>
    <div>
      <span class="lab-sm"><?= e(TH('vendor')) ?> / site — <?= e($job['vendor_name'] ?: '—') ?></span>
      <?= $cRow($vendorInfo, Tl('vendor')) ?>
    </div>
  </div>
  <?php //  TPIA Phase 1 — what the client asked for on this call, and how the
        //  reports this job owes stand (one line, from the same calculation as
        //  the "Reports to write" figure). ?>
  <?php $tpRef = trim((string)($jcall['client_call_ref'] ?? '')); $tpPo = trim((string)($jcall['supply_po_ref'] ?? '')); $tpLot = trim((string)($jcall['offered_scope'] ?? ''));
        $tpLine = function_exists('ops_report_progress_line') ? ops_report_progress_line($job) : '';
        $tpChain = (function_exists('pochain_lines') && (int)($job['call_id'] ?? 0) > 0) ? pochain_lines((int)$job['call_id']) : []; ?>
  <?php if ($tpRef !== '' || $tpPo !== '' || $tpLot !== '' || $tpLine !== '' || $tpChain): ?>
  <div class="ct-site" id="tpia-refs">
    <span class="lab-sm">What was offered</span>
    <div class="kv-grid">
      <?php if ($tpRef !== ''): ?><div><span class="k"><?= e(T('client')) ?>'s call no.</span><a href="/call?id=<?= (int)$job['call_id'] ?>&amp;hist=ref#tpia-history"><?= e($tpRef) ?></a></div><?php endif; ?>
      <?php if ($tpPo !== ''): ?><div><span class="k"><?= e(T('client')) ?> PO (on the <?= e(Tl('manufacturer')) ?>)</span><a href="/call?id=<?= (int)$job['call_id'] ?>&amp;hist=po#tpia-history"><?= e($tpPo) ?></a></div><?php endif; ?>
      <?php foreach ($tpChain as $pcI => $pcR): if (pochain_line_text($pcR) === '') continue; $pcWho = trim($pcR['placed_by'] . ($pcR['placed_by'] !== '' && $pcR['placed_on'] !== '' ? ' → ' : '') . $pcR['placed_on']); $pcRole = pochain_roles()[$pcR['role_code']] ?? ''; ?>
        <div><span class="k"><?= $pcI === 0 ? 'Order chain — other POs' : '&nbsp;' ?></span><?= e($pcWho) ?><?php if (trim((string)$pcR['po_no']) !== ''): ?><?= $pcWho !== '' ? ' · ' : '' ?><a href="/call?id=<?= (int)$job['call_id'] ?>&amp;hist=po&amp;po=<?= e(rawurlencode(trim((string)$pcR['po_no']))) ?>#tpia-history">PO <?= e($pcR['po_no']) ?></a><?php endif; ?><?= $pcRole !== '' ? ' <span class="muted">· ' . e($pcRole) . '</span>' : '' ?></div>
      <?php endforeach; ?>
      <?php if ($tpLot !== ''): ?><div><span class="k">Lot / stage / qty offered</span><?= e($tpLot) ?></div><?php endif; ?>
      <?php if ($tpLine !== ''): ?><div><span class="k"><?= e(TH('report')) ?>s</span><?= e($tpLine) ?></div><?php endif; ?>
    </div>
  </div>
  <?php endif; ?>
  <div class="ct-site">
    <span class="lab-sm">Site address</span>
    <?php if ($siteTxt !== ''): ?>
      <div><?= e($siteTxt) ?>
        <a class="btn small secondary" target="_blank" rel="noopener"
           href="https://www.google.com/maps/search/?api=1&amp;query=<?= rawurlencode($siteTxt) ?>">🗺 Map</a></div>
    <?php else: ?>
      <p class="muted" style="margin:0">No site address recorded on the <?= e(Tl('call')) ?> or against the <?= e(Tl('vendor')) ?>.</p>
    <?php endif; ?>
    <?php if (!empty($jcall['folder_link'])): ?>
      <div style="margin-top:6px"><a href="<?= e($jcall['folder_link']) ?>" target="_blank" rel="noopener">🔗 Drawings &amp; client papers</a></div>
    <?php endif; ?>
  </div>
</div>
<style>
  .lab-sm{display:block;font-size:11.5px;font-weight:700;color:var(--muted);text-transform:uppercase;
    letter-spacing:.4px;margin-bottom:6px}
  .ct-row{padding:7px 0;border-bottom:1px solid var(--line)}
  .ct-row:last-child{border-bottom:0}
  .ct-links{display:flex;gap:12px;flex-wrap:wrap;margin-top:2px;font-size:13.5px}
  .ct-site{margin-top:12px;padding-top:12px;border-top:1px solid var(--line)}
</style>

<?php // §10 — the same standing notice the call carries. Work is never blocked
      // for want of a contract number, but it stays visible on the deputation
      // too, because this is the screen the coordinator and the engineer live
      // on once the call has been allocated.
      $jgap = ($jcall && function_exists('call_contract_gap')) ? call_contract_gap($jcall) : null; ?>
<?php // A commercial/coordinator notice the field engineer can neither cause nor
      // clear — hidden from the inspector so it does not read as a blocker on work
      // that is never actually blocked for want of a contract number.
      if ($jgap && !$fieldInspector): ?>
<div class="panel" data-tab="Schedule &amp; site" style="border:1px solid var(--warn);background:color-mix(in srgb,var(--warn) 7%,transparent)">
  <b style="color:var(--warn)">⚠ <?= (($jgap['kind'] ?? '') === 'UNREGISTERED') ? 'Contract not in the register' : 'Contract number not available' ?></b>
  <div class="muted" style="margin-top:4px"><?= e($jgap['text']) ?></div>
  <?php if (!empty($jgap['quote_id']) && (can('crm.contract.register') || is_master())): ?>
    <div style="margin-top:8px"><a class="btn small" href="/quote?id=<?= (int)$jgap['quote_id'] ?>#contract">Register the contract number</a></div>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php // §v — the formats the order promised are the formats this engineer is
      // asked for, and each one is one click from being written. A deliverable
      // with nothing against it is work still owed; the reporting module's own
      // status is shown for the rest, so nobody has to go and look. ?>
<?php
  $dlCodes = trim((string)($job['deliverables'] ?? '')) !== '' ? array_filter(array_map('trim', explode(',', $job['deliverables']))) : [];
  $dlMap = deliverable_options();
  $jobDocs = [];
  // Loaded whether or not formats were agreed — a report written against a
  // deputation with no agreed format still has to be findable from it.
  foreach (ops_all(
      "SELECT id, irn, type_code, status, finalized FROM report_docs WHERE job_id=? AND deleted=0 ORDER BY id", [(int)$job['id']]) as $rd)
      $jobDocs[$rd['type_code']][] = $rd;
  // Anything already written under a format nobody ticked, so it is still listed.
  $extraCodes = array_values(array_diff(array_keys($jobDocs), $dlCodes));
  $canWrite = can('mod.idems.edit') || is_master_of('idems');
  // §Module06 — applicability: where each agreed format came from, and which
  // formats do NOT apply to this job (read-only annotation over deliverables).
  $appl = function_exists('idems_job_applicability') ? idems_job_applicability($job) : ['applicable'=>[], 'not_applicable'=>[], 'source_labels'=>[]];
  $srcMap = []; foreach ($appl['applicable'] as $a) $srcMap[$a['code']] = $a['source'];
  $srcLabels = $appl['source_labels'] ?? [];
?>
<?php // Field #27 (stage a) — the last inspection(s) at this SAME client + vendor +
      // contract, so the next inspector sees the history and can open the past report.
      // Read-only here; forwarding / continuing come next. Only issued reports show. ?>
<?php $priorInsp = function_exists('job_prior_inspections') ? job_prior_inspections($job) : []; ?>
<?php if ($priorInsp && (can('mod.idems.view') || can('mod.idems.edit') || is_master_of('idems'))):
        $canMakeReport = can('mod.idems.edit') || is_master_of('idems');
        $canForward    = is_master() || (function_exists('is_coordinator_level') && is_coordinator_level()) || can('ops.job.allocate');
        $fwdId         = (int)($job['prior_report_id'] ?? 0);
        $fwdIrn        = ''; foreach ($priorInsp as $pi) if ((int)$pi['id'] === $fwdId) $fwdIrn = (string)$pi['irn']; ?>
<div class="panel" id="prior-inspections" data-tab="Reports &amp; QA">
  <div class="ctitle" style="margin-top:0"><h3>Previous inspections at this vendor <span class="muted">(<?= count($priorInsp) ?>)</span></h3></div>
  <p class="muted" style="margin:0 0 10px">Earlier issued reports for the <b>same <?= e(Tl('client')) ?>, vendor and contract</b> — newest first. <b>Continue</b> starts this report from that inspection (its scope and QAP carried; hold points kept), or use <em>New report</em> for a fresh one.</p>
  <?php if ($fwdId): ?>
    <div class="msg msg-ok" style="margin:0 0 10px">★ The coordinator forwarded <b><?= e($fwdIrn ?: ('#'.$fwdId)) ?></b> as the basis for this inspection.</div>
  <?php endif; ?>
  <table class="grid"><tr><th>Report</th><th>Type</th><th>Inspector</th><th>Date</th><th></th></tr>
    <?php foreach ($priorInsp as $pi): $isFwd = ((int)$pi['id'] === $fwdId); ?>
      <tr>
        <td><?php if ($isFwd): ?>★ <?php endif; ?><b><?= e($pi['irn']) ?></b></td>
        <td><?= e($pi['type_code'] ?: '—') ?></td>
        <td><?= e($pi['inspector_name'] ?: '—') ?></td>
        <td><?= e(($pi['on_date'] ?? '') !== '' ? fdate(substr((string)$pi['on_date'], 0, 10)) : '—') ?></td>
        <td class="num" style="white-space:nowrap">
          <?php // Point 5 — an Inspector opens only their own reports; no dead-end buttons.
                $piFull = function_exists('idems_doc_access') ? ops_one("SELECT * FROM report_docs WHERE id=?", [(int)$pi['id']]) : null;
                if (!$piFull || idems_doc_access($piFull) !== ''): ?>
          <a class="btn small secondary" href="/document?id=<?= (int)$pi['id'] ?>">Open</a>
          <a class="btn small secondary" href="/document-pdf?id=<?= (int)$pi['id'] ?>" target="_blank" rel="noopener">PDF</a>
          <?php endif; ?>
          <?php if ($canMakeReport): ?>
            <a class="btn small" href="/document-new?job=<?= (int)$job['id'] ?><?= $job['call_id'] ? '&call='.(int)$job['call_id'] : '' ?>&continue_from=<?= (int)$pi['id'] ?>&type=<?= e($pi['type_code']) ?>" title="Start this inspection's report from this one — scope &amp; QAP carried">↩ Continue</a>
          <?php endif; ?>
          <?php if ($canForward && !$isFwd): ?>
            <form method="post" action="/job-forward-report" style="display:inline">
              <input type="hidden" name="job_id" value="<?= (int)$job['id'] ?>">
              <input type="hidden" name="prior_report_id" value="<?= (int)$pi['id'] ?>">
              <button class="btn small secondary" type="submit" title="Recommend this report to the inspector as the basis">Forward</button>
            </form>
          <?php elseif ($canForward && $isFwd): ?>
            <form method="post" action="/job-forward-report" style="display:inline">
              <input type="hidden" name="job_id" value="<?= (int)$job['id'] ?>">
              <input type="hidden" name="prior_report_id" value="0">
              <button class="btn small secondary" type="submit" title="Stop forwarding this report">Unforward</button>
            </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
  </table>
</div>
<?php endif; ?>

<?php // Stage inspection reports (owner, 17 Nov 2026, QA-REPORTS/V51/29 §B) —
      // the inspector of this job sees the approved / issued reports of the SAME
      // work order and starts the next stage from one of them: the next number,
      // filled in from it. They need not (and, being another inspector's, may
      // not) open that report itself.
  $nsRows = [];
  if (!empty($job['call_id']) && function_exists('idems_next_stage_actor') && function_exists('job_owned_by_me') && job_owned_by_me((int)$job['id'])) {
      foreach (ops_all("SELECT * FROM report_docs WHERE call_id=? AND deleted=0 AND (status IN ('APPROVED','ISSUED') OR COALESCE(finalized,0)=1)
                        AND COALESCE(revised_by_id,0)=0 ORDER BY id DESC LIMIT 20", [(int)$job['call_id']]) as $sr) {
          $sa = idems_next_stage_actor($sr);
          if (($sa['as'] ?? '') === 'INSPECTOR') $nsRows[] = $sr;
      }
  }
  if ($nsRows): ?>
<div class="panel" id="next-stage" data-tab="Reports &amp; QA">
  <div class="ctitle" style="margin-top:0"><h3>Continue the previous stage <span class="muted">(<?= count($nsRows) ?>)</span></h3></div>
  <p class="muted" style="margin:0 0 10px">Approved and issued <?= e(Tlp('report')) ?> on this <?= e(Tl('call')) ?>. <b>Start next stage report</b> makes your <?= e(Tl('report')) ?> with the next number, filled in from that one — you add this stage's result, inspection date, photos and signature.</p>
  <table class="grid"><tr><th><?= e(TH('report')) ?></th><th>Type</th><th>Status</th><th></th></tr>
    <?php foreach ($nsRows as $sr): ?>
      <tr>
        <td><b><?= e($sr['irn']) ?></b></td>
        <td><?= e($sr['type_code'] ?: '—') ?></td>
        <td><?= e(IDEMS_STATUS[$sr['status']] ?? $sr['status']) ?></td>
        <td class="num">
          <form method="post" action="/document-next-stage" style="display:inline">
            <input type="hidden" name="id" value="<?= (int)$sr['id'] ?>">
            <input type="hidden" name="job_id" value="<?= (int)$job['id'] ?>">
            <button class="btn small" type="submit">⏭ Start next stage report</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
  </table>
</div>
<?php endif; ?>

<?php // §R1-D — Quality Assurance Plans for this job. A PO may bring one QAP or
      // many (one per line item). They are attached as-is (usually PDF), never
      // parsed, and the inspector reads them while writing the report. ?>
<?php $qaps = $qaps ?? []; $canQap = function_exists('job_qap_can') ? job_qap_can() : (can('mod.idems.edit') || is_master_of('idems')); ?>
<div class="panel" id="qaps" data-tab="Reports &amp; QA">
  <div class="ctitle" style="margin-top:0"><h3>QAP / reference documents <span class="muted">(<?= count($qaps) ?>)</span></h3></div>
  <p class="muted" style="margin:0 0 10px">The Quality Assurance Plan(s) for this <?= e(Tl('job')) ?> — one or several, per PO line item.
    The inspector opens them while writing the <?= e(Tl('report')) ?>, and they are kept on record for traceability.</p>
  <?php if ($qaps): ?>
  <table class="dt">
    <thead><tr><th>File</th><th>PO line / item</th><th>Note</th><th>Added</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($qaps as $q): ?>
      <tr>
        <td>📄 <a href="/job-qap?id=<?= (int)$q['id'] ?>" target="_blank" rel="noopener"><?= e($q['file_name'] ?: 'QAP') ?></a></td>
        <td><?= $q['po_line'] ? e($q['po_line']) : '<span class="muted">—</span>' ?></td>
        <td><?= $q['note'] ? e($q['note']) : '<span class="muted">—</span>' ?></td>
        <td class="muted" style="white-space:nowrap"><?= e($q['uploaded_at'] ? substr($q['uploaded_at'],0,10) : '') ?><?= $q['uploaded_by'] ? '<br><span class="muted">'.e($q['uploaded_by']).'</span>' : '' ?></td>
        <td class="num"><?php if ($canQap): ?><form method="post" action="/job-qap-del" style="display:inline" onsubmit="return confirm('Remove this QAP?')"><input type="hidden" name="id" value="<?= (int)$q['id'] ?>"><button class="btn small secondary">✕</button></form><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php else: ?>
  <p class="muted" style="margin:0 0 10px">No QAP attached yet.</p>
  <?php endif; ?>
  <?php if ($canQap): ?>
  <form method="post" action="/job-qap-upload" enctype="multipart/form-data" style="display:flex;gap:8px;flex-wrap:wrap;align-items:flex-end;margin-top:6px">
    <input type="hidden" name="job_id" value="<?= (int)$job['id'] ?>">
    <div class="ff" style="margin:0"><label>QAP file(s) <span class="muted">(PDF or any file)</span></label><input class="form-control" type="file" name="qap[]" multiple required></div>
    <div class="ff" style="margin:0"><label>PO line / item <span class="muted">(optional)</span></label><input class="form-control" name="po_line" placeholder="e.g. Line 1 — Valves" style="width:200px"></div>
    <div class="ff" style="margin:0"><label>Note <span class="muted">(optional)</span></label><input class="form-control" name="note" placeholder="e.g. Rev 2" style="width:160px"></div>
    <button class="btn" type="submit">Attach QAP</button>
  </form>
  <?php endif; ?>
</div>
<?php // This panel is the ONLY bridge from a deputation into the report engine.
      // It used to render only when deliverables had been ticked on the call —
      // so if the coordinator missed that tick, the engineer had no route to the
      // reporting module at all and fell back to pasting a link to a file kept
      // somewhere else. It now always renders. ?>
<div class="panel" id="reports" data-tab="Reports &amp; QA">
  <div class="ctitle" style="margin-top:0"><h3><?= e(ucfirst(TP('report'))) ?> on this <?= e(Tl('job')) ?> <span class="muted">(<?= count($dlCodes) + count($extraCodes) ?>)</span></h3></div>
  <?php if ($dlCodes): ?>
  <p class="muted" style="margin:0 0 10px">These are the formats agreed on the <?= e(Tl('call')) ?>. Each one opens in the
    <?= e(Tl('report')) ?> module already filled in from this <?= e(Tl('job')) ?>, on the <?= e(Tl('client')) ?>'s own
    format where one is registered.</p>
  <?php else: ?>
  <p class="muted" style="margin:0 0 10px">No <?= e(Tl('report')) ?> format was agreed on the <?= e(Tl('call')) ?>.
    That does not stop one being written — start it below and it opens already filled in from this <?= e(Tl('job')) ?>.
    To have formats carried through automatically next time, tick them on the <?= e(Tl('call')) ?>.</p>
  <?php endif; ?>
  <table class="dt">
    <thead><tr><th>Format</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($dlCodes as $code): $docs = $jobDocs[$code] ?? []; ?>
      <tr>
        <td><b><?= e($dlMap[$code] ?? $code) ?></b> <span class="muted"><?= e($code) ?></span>
          <?php if (!empty($srcLabels[$srcMap[$code] ?? ''])): ?><div class="muted" style="font-size:11px"><?= e($srcLabels[$srcMap[$code]]) ?></div><?php endif; ?></td>
        <td><?php if (!$docs): ?><span class="pill p-warn">not started</span>
            <?php else: foreach ($docs as $d): ?>
              <a href="/document?id=<?= (int)$d['id'] ?>"><?= e($d['irn']) ?></a>
              <span class="pill <?= !empty($d['finalized']) ? 'p-ok' : (($d['status'] ?? '') === 'DRAFT' ? 'p-mut' : 'p-info') ?>">
                <?= e(!empty($d['finalized']) ? 'issued' : strtolower((string)($d['status'] ?: 'draft'))) ?></span>
            <?php endforeach; endif; ?></td>
        <td class="num"><?php if (can('mod.idems.edit') || is_master_of('idems')): ?>
          <a class="btn small<?= $docs ? ' secondary' : '' ?>" href="/document-new?job=<?= (int)$job['id'] ?><?= $job['call_id'] ? '&call=' . (int)$job['call_id'] : '' ?>&type=<?= e(urlencode($code)) ?>"><?= $docs ? 'Add another' : 'Write it' ?></a>
        <?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    <?php // Written under a format that was never agreed — still this job's work. ?>
    <?php foreach ($extraCodes as $code): ?>
      <tr>
        <td><b><?= e($dlMap[$code] ?? $code) ?></b> <span class="pill p-mut">not on the agreed list</span></td>
        <td><?php foreach ($jobDocs[$code] as $d): ?>
              <a href="/document?id=<?= (int)$d['id'] ?>"><?= e($d['irn']) ?></a>
              <span class="pill <?= !empty($d['finalized']) ? 'p-ok' : 'p-info' ?>"><?= e(!empty($d['finalized']) ? 'issued' : strtolower((string)($d['status'] ?: 'draft'))) ?></span>
            <?php endforeach; ?></td>
        <td></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$dlCodes && !$extraCodes): ?>
      <tr><td colspan="2" class="muted">Nothing written yet.</td>
          <td class="num"><?php if ($canWrite): ?>
            <a class="btn small" href="/document-new?job=<?= (int)$job['id'] ?><?= $job['call_id'] ? '&call=' . (int)$job['call_id'] : '' ?>">Write one</a>
          <?php endif; ?></td></tr>
    <?php endif; ?>
    </tbody>
  </table>
  <?php if ($canWrite && ($dlCodes || $extraCodes)): ?>
    <p class="muted" style="margin:10px 2px 0">Need a format that is not listed?
      <a href="/document-new?job=<?= (int)$job['id'] ?><?= $job['call_id'] ? '&call=' . (int)$job['call_id'] : '' ?>">Write another <?= e(Tl('report')) ?></a>.</p>
  <?php endif; ?>
  <?php // §Module06 — the formats that do NOT apply to this job, so the inspector
        // sees the whole picture. Collapsed and secondary; each is still one click to
        // raise anyway (the escape hatch), flagged "not allocated" on the form. ?>
  <?php if ($dlCodes && !empty($appl['not_applicable'])): ?>
    <details style="margin-top:10px">
      <summary class="muted" style="cursor:pointer;font-size:12.5px">Other <?= e(Tl('report')) ?> formats — not applicable to this <?= e(Tl('job')) ?> (<?= count($appl['not_applicable']) ?>)</summary>
      <div style="margin-top:8px;display:flex;flex-wrap:wrap;gap:6px">
        <?php foreach ($appl['not_applicable'] as $na): ?>
          <span style="border:1px solid var(--line);border-radius:7px;padding:4px 8px;font-size:12px;color:var(--muted)">
            <?php // Phase 2 §6 — "add anyway" is an applicability override: capture the reason,
                  // which is stored and recorded on the audit trail, and the report is flagged
                  // "not allocated". ?>
            <?= e($na['name']) ?><?php if ($canWrite): ?> · <a href="/document-new?job=<?= (int)$job['id'] ?><?= $job['call_id'] ? '&call=' . (int)$job['call_id'] : '' ?>&type=<?= e(urlencode($na['code'])) ?>"
                  onclick="var r=prompt('This report type is not on the agreed deliverables. Why is it being raised anyway? (recorded)');if(r===null){return false;}this.href+='&override_reason='+encodeURIComponent(r);">add anyway</a><?php endif; ?>
          </span>
        <?php endforeach; ?>
      </div>
      <p class="muted" style="font-size:11px;margin:8px 2px 0">These aren’t on this <?= e(Tl('job')) ?>’s agreed deliverables. Raise one only if the scope genuinely calls for it — it will be flagged “not allocated”.</p>
    </details>
  <?php endif; ?>
</div>

<?php
// --- Hold / witness points --------------------------------------------------
// First-class intervention points: raised automatically when an inspector
// issues a report with an activity dispositioned Hold / Witnessed / Reviewed /
// Client clearance required, or added by hand here. Open points gate despatch.
$hwPts = function_exists('hwp_for_order') ? hwp_for_order((int)$job['id']) : (function_exists('hwp_for_job') ? hwp_for_job((int)$job['id']) : []);   // V67 — the whole work order's points
$hwOpen = 0; foreach ($hwPts as $p) { if (($p['status'] ?? '') === 'OPEN') $hwOpen++; }
$hwCanEdit = function_exists('hwp_can_edit') && hwp_can_edit();
$hwTypePill = function($t) {
    $m = ['HOLD'=>'p-bad','WITNESS'=>'p-info','REVIEW'=>'p-mut','CLEARANCE'=>'p-warn'];
    return '<span class="pill '.($m[$t]??'p-mut').'">'.e(function_exists('hwp_type_label')?hwp_type_label($t):$t).'</span>';
};
if (function_exists('hwp_for_job')):
?>
<?php // C2 — a coordinator declutter: this panel is only actionable when a point is
      // OPEN, so it is a fold that auto-opens when there is something to clear/waive and
      // stays collapsed (with the count in its summary) otherwise, instead of always
      // filling the Reports & QA tab with explanatory text and an add form. ?>
<details class="fold" id="holdpoints" data-tab="Reports &amp; QA" <?= $hwOpen ? 'open' : '' ?>>
  <summary>Hold &amp; witness points <span class="sub">(<?= count($hwPts) ?><?= $hwOpen ? ', ' . $hwOpen . ' open' : '' ?>)</span></summary>
  <div class="fold-body">
  <?php if ($hwOpen): ?>
    <div class="msg-warning" style="margin:0 0 10px"><strong>🚫 <?= (int)$hwOpen ?> open point<?= $hwOpen===1?'':'s' ?></strong>
      — the manufacturer should not proceed / despatch until these are cleared or waived.</div>
  <?php endif; ?>
  <p class="muted" style="margin:0 0 10px">These are raised automatically when a report is issued with an activity marked
    <b>Hold</b>, <b>Witnessed</b>, <b>Reviewed</b> or <b>Client clearance required</b> — or add one by hand below.</p>
  <?php if ($hwPts): ?>
  <table class="dt">
    <thead><tr><th>Type</th><th>QAP clause</th><th>Activity / description</th><th>Status</th><th>From</th><?php if ($hwCanEdit): ?><th></th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($hwPts as $p): $isOpen = ($p['status'] ?? '')==='OPEN'; ?>
      <tr<?= $isOpen ? '' : ' style="opacity:.6"' ?>>
        <td><?= $hwTypePill($p['point_type']) ?></td>
        <td><?= e($p['qap_clause'] ?: '—') ?><?= $p['sub_clause'] ? ' <span class="muted">('.e($p['sub_clause']).')</span>' : '' ?></td>
        <td><?= e($p['activity'] ?: '') ?><?php if ($p['description']): ?><div class="muted" style="font-size:.9em"><?= e(mb_strimwidth((string)$p['description'],0,140,'…')) ?></div><?php endif; ?></td>
        <td><span class="pill <?= $isOpen?'p-warn':(($p['status']==='CLEARED')?'p-ok':'p-mut') ?>"><?= e(function_exists('hwp_status_label')?hwp_status_label($p['status']):$p['status']) ?></span>
            <?php if (!$isOpen && $p['cleared_by']): ?><div class="muted" style="font-size:.82em"><?= e($p['cleared_by']) ?><?= $p['clearance_ref']?' · '.e($p['clearance_ref']):'' ?></div><?php endif; ?></td>
        <td><?php if (!empty($p['report_doc_id'])): ?><a href="/document?id=<?= (int)$p['report_doc_id'] ?>" title="<?= e($p['irn']) ?>"><?= e($p['irn'] ?: 'report') ?></a><?php else: ?><span class="pill p-mut">manual</span><?php endif; ?><?php if ((int)($p['job_id'] ?? 0) && (int)$p['job_id'] !== (int)$job['id']): ?><div class="muted" style="font-size:.82em">another <?= e(Tl('job')) ?> on this <?= e(Tl('call')) ?></div><?php endif; ?></td>
        <?php if ($hwCanEdit): ?>
        <td class="num"><?php if ($isOpen): ?>
          <details><summary class="btn small">Clear / waive</summary>
            <form method="post" style="display:flex;flex-direction:column;gap:5px;margin-top:6px;min-width:220px">
              <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
              <input class="form-control" name="clearance_ref" placeholder="Clearance ref (NCR / mail / doc)">
              <input class="form-control" name="remark" placeholder="Remark">
              <div style="display:flex;gap:5px">
                <button class="btn small" formaction="/hw-point-clear">Clear</button>
                <button class="btn small secondary" formaction="/hw-point-waive">Waive</button>
              </div>
            </form>
          </details>
        <?php else: ?>
          <form method="post" action="/hw-point-reopen" style="display:inline"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="btn small secondary">Reopen</button></form>
        <?php endif; ?></td>
        <?php endif; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
  <?php if ($hwCanEdit): ?>
  <div style="display:flex;gap:16px;flex-wrap:wrap;align-items:flex-end;margin-top:10px">
    <form method="post" action="/hw-point-new" style="display:flex;gap:6px;flex-wrap:wrap;align-items:flex-end">
      <input type="hidden" name="job_id" value="<?= (int)$job['id'] ?>">
      <div class="ff" style="margin:0"><label>Type</label>
        <select class="form-control" name="point_type"><?php foreach (HW_POINT_TYPES as $k=>$v): ?><option value="<?= e($k) ?>"><?= e($v) ?></option><?php endforeach; ?></select></div>
      <div class="ff" style="margin:0"><label>QAP clause</label><input class="form-control" name="qap_clause" style="width:90px"></div>
      <div class="ff" style="margin:0"><label>Description</label><input class="form-control" name="description" placeholder="What must be held / witnessed" style="min-width:220px"></div>
      <button class="btn small" type="submit">Add point</button>
    </form>
    <form method="post" action="/hw-point-derive" title="Re-scan issued reports for hold / witness dispositions">
      <input type="hidden" name="job_id" value="<?= (int)$job['id'] ?>">
      <button class="btn small secondary" type="submit">↻ Re-scan issued reports</button>
    </form>
  </div>
  <?php endif; ?>
  </div><!-- /.fold-body -->
</details>
<?php endif; ?>

<?php // ---- Module 12: Quality — the nonconformities on this job, with their linked
      // CAPA, so the finding→NCR→CAPA thread is visible in context (not just a chip). ?>
<?php if (function_exists('ncr_reachable') && ncr_reachable()):
        $jobNcrs = function_exists('ncr_for_job') ? ncr_for_job((int)$job['id']) : [];
        $ncrSevPill = ['MAJOR'=>'p-bad', 'MINOR'=>'p-warn', 'OBSERVATION'=>'p-mut'];
        $ncrStPill  = ['OPEN'=>'p-warn', 'CONTAINED'=>'p-info', 'DISPOSITIONED'=>'p-info', 'CLOSED'=>'p-ok'];
        $ncrOpenN = count(array_filter($jobNcrs, fn($n) => ($n['status'] ?? '') !== 'CLOSED')); ?>
<details class="fold" id="ncrs" data-tab="Reports &amp; QA" <?= $ncrOpenN ? 'open' : '' ?>>
  <summary>Quality — nonconformities <span class="sub">(<?= count($jobNcrs) ?><?= $ncrOpenN ? ', ' . $ncrOpenN . ' open' : '' ?>)</span></summary>
  <div class="fold-body">
    <?php if ($jobNcrs): ?>
    <table class="dt"><thead><tr><th>Ref</th><th>Severity</th><th>Title</th><th>Status</th><th>Owner / due</th><th>CAPA</th><th></th></tr></thead><tbody>
      <?php foreach ($jobNcrs as $n): ?>
        <tr>
          <td><b><?= e($n['ref'] ?: '#' . (int)$n['id']) ?></b></td>
          <td><span class="pill <?= $ncrSevPill[$n['severity']] ?? 'p-mut' ?>"><?= e(NCR_SEVERITY[$n['severity']] ?? $n['severity']) ?></span></td>
          <td><?= e($n['title'] ?: '—') ?><?php if (!empty($n['clause'])): ?> <span class="muted">§<?= e($n['clause']) ?></span><?php endif; ?></td>
          <td><span class="pill <?= $ncrStPill[$n['status']] ?? 'p-mut' ?>"><?= e(NCR_STATUS[$n['status']] ?? $n['status']) ?></span></td>
          <td class="muted"><?= e($n['owner'] ?: '—') ?><?= !empty($n['due_on']) ? '<br><span style="font-size:11px">due ' . e($n['due_on']) . '</span>' : '' ?></td>
          <td><?php if (!empty($n['capa_ref'])): ?><span class="pill p-info"><?= e($n['capa_ref']) ?></span><?php else: ?><span class="muted">—</span><?php endif; ?></td>
          <td class="num"><a class="btn small secondary" href="/ncr-item?id=<?= (int)$n['id'] ?>">Open →</a></td>
        </tr>
      <?php endforeach; ?>
    </tbody></table>
    <?php else: ?>
    <p class="muted" style="margin:0 0 8px">No nonconformities on this <?= e(Tl('job')) ?>.</p>
    <?php endif; ?>
    <?php if (function_exists('ncr_can_record') && ncr_can_record()): ?>
      <p style="margin:8px 2px 0"><a class="btn small" href="/ncr-new?job=<?= (int)$job['id'] ?><?= !empty($job['call_id']) ? '&partner=' . (int)($jcall['client_id'] ?? 0) : '' ?>">+ Raise a nonconformity</a>
        <?php if ($jobNcrs): ?><a class="muted" style="font-size:12px;margin-left:8px" href="/ncr?job=<?= (int)$job['id'] ?>">See all in the register →</a><?php endif; ?></p>
    <?php endif; ?>
  </div>
</details>
<?php endif; ?>

<?php $holds = function_exists('job_hold_reasons') ? job_hold_reasons($job) : []; if ($holds): ?>
<div class="panel" data-tab="Reports &amp; QA" style="border:1px solid var(--bad);background:color-mix(in srgb,var(--bad) 8%,transparent)">
  <b style="color:var(--bad)">🚫 HOLD — do not issue the report / deliverable to the client:</b> <?= e(implode('; ', $holds)) ?>.
  <?php if (!empty($job['adv_required']) && empty($job['adv_received']) && (job_dayactions_can() || can('data.credit') || can('finance.reconcile'))): ?>
    <form method="post" action="/job-advance?id=<?= (int)$job['id'] ?>" style="margin-top:8px"><input type="hidden" name="adv_received" value="1"><button class="btn small" type="submit">Mark advance received</button></form>
  <?php endif; ?>
</div>
<?php elseif (!empty($job['quotation_id']) && (!empty($job['adv_required']) || !empty($job['report_hold']))): ?>
<div class="panel" data-tab="Reports &amp; QA" style="border:1px solid var(--ok)"><b style="color:var(--ok)">✓ Payment conditions cleared</b> — advance/payment received; the deliverable may be issued.</div>
<?php endif; ?>

<?php if (($job['report_approval'] ?? '') !== ''): ?>
  <?php $ra = $job['report_approval']; $canAppr = function_exists('can_approve_report') && can_approve_report($job); ?>
  <div class="panel" data-tab="Reports &amp; QA" style="border:1px solid <?= $ra==='APPROVED'?'var(--ok)':($ra==='REJECTED'?'var(--bad)':'var(--warn)') ?>">
    <?php if ($ra==='PENDING'): ?>
      <b>🕓 Report awaiting approval</b> from <?= e($job['inspector_name'] ?: 'the ' . Tl('engineer')) ?>'s reporting manager.
      <?php if ($canAppr): ?>
        <form method="post" action="/report-approve?id=<?= (int)$job['id'] ?>" style="margin-top:8px;display:flex;gap:6px;flex-wrap:wrap;align-items:center">
          <input class="form-control" name="note" placeholder="Optional remark" style="max-width:280px">
          <button class="btn small" type="submit" name="decision" value="approve">Approve report</button>
          <button class="btn small secondary" type="submit" name="decision" value="reject">Send back</button>
        </form>
      <?php endif; ?>
    <?php elseif ($ra==='APPROVED'): ?>
      <b style="color:var(--ok)">✓ Report approved</b> by <?= e($job['report_approved_by'] ?: '—') ?><?= $job['report_approved_at']?' on '.e(date('d M Y', strtotime($job['report_approved_at']))):'' ?>.<?= $job['report_approval_note']?' — '.e($job['report_approval_note']):'' ?>
    <?php else: ?>
      <b style="color:var(--bad)">↩ Report sent back</b> by <?= e($job['report_approved_by'] ?: '—') ?><?= $job['report_approval_note']?' — '.e($job['report_approval_note']):'' ?>.
      <?php if ($canAppr): ?>
        <form method="post" action="/report-approve?id=<?= (int)$job['id'] ?>" style="margin-top:8px"><input type="hidden" name="decision" value="approve"><button class="btn small" type="submit">Approve now</button></form>
      <?php endif; ?>
    <?php endif; ?>
  </div>
<?php endif; ?>

<details class="fold" data-tab="Overview">
  <summary>Full <?= e(Tl('job')) ?> details <span class="sub">call, stage, office, dates, reporting, credit &amp; deliverables</span></summary>
  <div class="fold-body">
  <div class="kv-grid">
    <?php if (!empty($job['quotation_id'])): $lq = ops_one("SELECT quote_no, rev, contract_number FROM quotations WHERE id=?", [$job['quotation_id']]); ?>
    <div><span class="k">Against <?= e(Tl('quote')) ?></span><?= $lq ? e($lq['quote_no'].((int)$lq['rev']>0?' R'.$lq['rev']:'')) : '—' ?><?= ($lq && $lq['contract_number'])?' · '.e($lq['contract_number']):'' ?></div>
    <?php endif; ?>
    <?php if (!empty($job['adv_required'])): ?><div><span class="k">Advance</span><?= rtrim(rtrim(nf((float)$job['adv_pct'],2),'0'),'.') ?>% · <?= !empty($job['adv_received'])?'<span style="color:var(--ok)">received</span>':'<span style="color:var(--bad)">pending</span>' ?></div><?php endif; ?>
    <div><span class="k">Call</span><?= e($job['call_code'] ?: '—') ?></div>
    <div><span class="k">Job type</span><?= e(lk_options_or('job_type', JOB_TYPES)[$job['job_type'] ?? 'INSPECTION'] ?? '—') ?></div>
    <div><span class="k">Stage</span><?= e(isset($jn['stage']) ? $jn['stage'] : (function_exists('job_stage_label') ? job_stage_label($job) : '—')) ?></div>
    <div><span class="k">Executing office</span><?= e($job['office_name'] ?: '—') ?></div>
    <div><span class="k">Inspector</span><?= e($job['inspector_name'] ?: '—') ?></div>
    <div><span class="k">Sub-con</span><?= e($job['subcon_agency'] ?: '—') ?></div>
    <div><span class="k"><?= e(T('boss')) ?></span><?= e($job['boss_number'] ?: '—') ?></div>
    <div><span class="k">Scheduled</span><?= e($job['scheduled_date'] ?: '—') ?></div>
    <div><span class="k">Inspection</span><?= e(($job['inspection_start_date'] ?: '?') . ' → ' . ($job['inspection_end_date'] ?: '?')) ?></div>
    <div><span class="k">Type of inspection</span><?= e(INSPECTION_TYPES[$job['inspection_type']] ?? ($job['inspection_type'] ?: '—')) ?></div>
    <div><span class="k">Activity</span><?= e(($job['activity_id']??null) ? lk_value_path($job['activity_id']) : '—') ?></div>
    <div><span class="k">Reporting</span><?= e(REPORT_FREQ[$job['reporting_frequency']] ?? '—') ?><?= ($job['reporting_frequency']==='CUSTOM' && !empty($job['report_custom_days'])) ? ' (every '.(int)$job['report_custom_days'].' days)' : '' ?></div>
    <?php // Inter-office credit is a commercial figure — shown only to those who hold
          //  the credit permission, never to a field inspector who now reaches their
          //  own job. ?>
    <?php if (can('data.credit') || is_master()): ?>
    <div><span class="k">Credit direction</span><?= e(CREDIT_DIRECTIONS[$job['credit_direction']] ?? '—') ?></div>
    <div><span class="k">Expected credit</span><?= fmoney($job['expected_credit']) ?></div>
    <?php endif; ?>
    <div><span class="k">Report uploaded</span><?= e($job['report_upload_date'] ?: '—') ?></div>
    <div><span class="k">TAT</span><?= $job['tat_days']===null?'—':(int)$job['tat_days'].' day(s)' ?></div>
    <div class="kv-wide"><span class="k">Report folder</span><?php if ($job['folder_link']): ?><a href="<?= e($job['folder_link']) ?>" target="_blank" rel="noopener"><?= e($job['folder_link']) ?></a><?php else: ?>—<?php endif; ?></div>
    <div class="kv-wide"><span class="k">Deliverables required</span><?php
      $dl = $job['deliverables'] !== '' ? explode(',', $job['deliverables']) : [];
      $map = deliverable_options();
      echo $dl ? e(implode(', ', array_map(fn($c) => $map[$c] ?? $c, $dl))) : '—';
    ?></div>
    <?php if (!empty($job['reporting_frequency']) && $job['reporting_frequency'] !== 'NOREPORT'): ?>
      <div><span class="k">Reporting frequency</span><?= e(lk_options_or('reporting_frequency', REPORT_FREQ)[$job['reporting_frequency']] ?? $job['reporting_frequency']) ?><?php
        if ($job['reporting_frequency'] === 'CUSTOM' && !empty($job['report_custom_days'])) echo ' — every ' . (int)$job['report_custom_days'] . ' day(s)';
      ?></div>
    <?php endif; ?>
    <?php foreach (custom_display('job', $job['id']) as $cf): ?>
      <div><span class="k"><?= e($cf['label']) ?></span><?= e($cf['value']) ?></div>
    <?php endforeach; ?>
  </div>
  </div>
</details>

<?php if (!empty($quoteDocs)): ?>
<details class="fold">
  <summary><?= e(T('client')) ?> documents <span class="sub">the PO, spec, drawing &amp; QAP the <?= e(Tl('client')) ?> sent (<?= count($quoteDocs) ?>)</span></summary>
  <div class="fold-body">
  <table class="dt">
    <thead><tr><th>Document</th><th>Kind</th><th>Note</th><th>Added</th></tr></thead>
    <tbody>
    <?php foreach ($quoteDocs as $d): ?>
      <tr>
        <td><a href="/quote-file?id=<?= (int)$d['id'] ?>">⬇ <?= e($d['file_name']) ?></a>
            <span class="muted" style="font-size:11px">(<?= e(nf(((int)$d['b64len']) * 3 / 4 / 1024, 0)) ?> KB)</span></td>
        <td><?= e(QUOTE_FILE_KINDS[$d['kind']] ?? $d['kind']) ?></td>
        <td class="muted"><?= e($d['note'] ?: '—') ?></td>
        <td class="muted"><?= e(fdate(substr((string)$d['uploaded_at'],0,10))) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <p class="muted" style="margin-top:6px">The purchase order, specification, drawing and QAP the <?= e(Tl('client')) ?> sent when the <?= e(Tl('quote')) ?> was accepted.</p>
  </div>
</details>
<?php endif; ?>

<?php // The expenses the client agreed to pay for. Every one ticked needs a
      // bill on file or the job will not close, so the outstanding ones are
      // named here rather than only being discovered at the Close screen.
      $chgHeads = chargeable_heads($job);
      $chgOpts  = chargeable_head_options();
      $byHead   = job_bills_by_head($job['id']);
      $missing  = job_bills_missing($job);
      $canBill  = job_bill_can_upload($job); ?>
<?php // Client-billable bills are coordinator/finance work — hidden from the field
      // inspector (their own out-of-pocket expenses go on the monthly voucher, not here).
      if (($chgHeads || $byHead) && !$fieldInspector && $commView === 'FULL'): ?>
<div class="panel" id="bills" data-tab="Money">
  <div class="ctitle" style="margin-top:0"><h3>Charged to the <?= e(Tl('client')) ?> — bills required
    <span class="muted">(<?= count($chgHeads) ?>)</span></h3></div>
  <?php if ($missing): ?>
    <div class="msg msg-error" style="margin:8px 0"><?= e(job_bills_block($job)) ?></div>
  <?php elseif ($chgHeads): ?>
    <div class="msg msg-ok" style="margin:8px 0">Every chargeable expense on this <?= e(Tl('job')) ?> has its bill on file.</div>
  <?php endif; ?>
  <table class="grid">
    <tr><th>Heading</th><th>Bill no.</th><th>Bill date</th><th class="num">Amount</th><th>File</th><th>Filed by</th><?php if ($canBill): ?><th></th><?php endif; ?></tr>
    <?php $btot = 0; foreach ($chgHeads as $code): $rows = $byHead[$code] ?? []; ?>
      <?php if (!$rows): ?>
        <tr><td><strong><?= e($chgOpts[$code] ?? $code) ?></strong></td>
            <td colspan="<?= $canBill ? 6 : 5 ?>"><span class="pill p-warn">no bill yet</span></td></tr>
      <?php else: foreach ($rows as $i => $b): $btot += (float)$b['amount']; ?>
        <tr><td><?= $i === 0 ? '<strong>' . e($chgOpts[$code] ?? $code) . '</strong>' : '' ?></td>
          <td><?= e($b['bill_no'] ?: '—') ?></td>
          <td><?= e($b['bill_date'] ? fdate($b['bill_date']) : '—') ?></td>
          <td class="num"><?= fmoney($b['amount']) ?></td>
          <td><a href="/bill-file?id=<?= (int)$b['id'] ?>" target="_blank" rel="noopener"><?= e($b['file_name']) ?></a></td>
          <td class="muted"><?= e($b['uploaded_by']) ?></td>
          <?php if ($canBill): ?>
          <td><form method="post" action="/bill-delete" onsubmit="return confirm('Remove this bill?')" style="margin:0">
            <input type="hidden" name="job_id" value="<?= (int)$job['id'] ?>">
            <input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
            <button class="btn small secondary" type="submit">Remove</button></form></td>
          <?php endif; ?></tr>
      <?php endforeach; endif; ?>
    <?php endforeach; ?>
    <?php // Bills filed under a heading that has since been un-ticked. Kept, and
          // shown, but no longer charged on — otherwise they simply vanish. ?>
    <?php foreach ($byHead as $code => $rows): if (in_array($code, $chgHeads, true)) continue; foreach ($rows as $b): ?>
      <tr class="muted"><td><?= e($chgOpts[$code] ?? $code) ?> <span class="pill p-mut">no longer charged</span></td>
        <td><?= e($b['bill_no'] ?: '—') ?></td><td><?= e($b['bill_date'] ? fdate($b['bill_date']) : '—') ?></td>
        <td class="num"><?= fmoney($b['amount']) ?></td>
        <td><a href="/bill-file?id=<?= (int)$b['id'] ?>" target="_blank" rel="noopener"><?= e($b['file_name']) ?></a></td>
        <td><?= e($b['uploaded_by']) ?></td><?php if ($canBill): ?><td></td><?php endif; ?></tr>
    <?php endforeach; endforeach; ?>
    <?php if ($btot > 0): ?><tr><td colspan="3"><strong>Recoverable from the <?= e(Tl('client')) ?></strong></td>
      <td class="num"><strong><?= fmoney($btot) ?></strong></td><td colspan="<?= $canBill ? 3 : 2 ?>"></td></tr><?php endif; ?>
  </table>

  <?php if ($canBill && $chgHeads): ?>
  <form method="post" action="/bill-add?job=<?= (int)$job['id'] ?>" enctype="multipart/form-data" style="margin-top:14px">
    <input type="hidden" name="job_id" value="<?= (int)$job['id'] ?>">
    <div class="form-grid">
      <div class="ff"><label>Which expense *</label>
        <select class="form-control" name="head_code" required>
          <?php foreach ($chgHeads as $code): ?>
            <option value="<?= e($code) ?>"><?= e($chgOpts[$code] ?? $code) ?><?= isset($missing[$code]) ? ' — still needed' : '' ?></option>
          <?php endforeach; ?>
        </select></div>
      <div class="ff"><label>Bill number</label><input class="form-control" name="bill_no" placeholder="as printed on the bill"></div>
      <div class="ff"><label>Bill date</label><input class="form-control" type="date" name="bill_date"></div>
      <div class="ff"><label>Amount (<?= e(cur_sym()) ?>)</label><input class="form-control" type="number" step="0.01" min="0" name="amount" value="0"></div>
      <div class="ff"><label>The bill itself *</label><input class="form-control" type="file" name="bill_file" required
             accept=".pdf,.jpg,.jpeg,.png,.webp,.heic,.doc,.docx,.xls,.xlsx"></div>
      <div class="ff ff-wide"><label>Note</label><input class="form-control" name="note" placeholder="e.g. return fare Ahmedabad–Vadodara"></div>
    </div>
    <button class="btn" type="submit">Upload bill</button>
    <span class="muted" style="margin-left:8px">A photo of the bill is fine. Up to <?= (int)upload_max_mb() ?> MB.</span>
  </form>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php // Profitability — revenue, invoice value, margin, net profit — is commercial
      // and restricted to managers/finance who hold the figure permissions. A
      // coordinator or inspector sees the expenses list (their operational cost),
      // never what the job earned. ("Profitability shall only be shown to Managers
      // and above who have the access. Nothing to coordinators, inspectors, etc.")
      $canSeeProfit = (function_exists('can') && (can('data.profitability') || can('data.revenue'))) || is_master(); ?>
<?php // The expenses list here is the CLIENT-BILLABLE cost the coordinator files at
      // closure, and profitability is managers-only — neither is the field engineer's
      // concern, so the whole fold is hidden from the inspector. Their own travel and
      // out-of-pocket expenses go on the monthly voucher (pointed to from the Site
      // check-in panel above), so no inspector-facing guidance is lost.
      // Field-finding #12 — the cost/profit fold is contracting-office commercial; hidden from an
      // executing-office viewer on a cross-office job (they see only their credit + the invoiced capsule).
      if (!$fieldInspector && $commView === 'FULL'): ?>
<details class="fold" id="expenses" data-tab="Money">
  <summary><?= $canSeeProfit ? 'Expenses &amp; profitability' : 'Expenses' ?> <span class="sub"><?= $canSeeProfit ? 'what it cost, and what the ' . e(Tl('job')) . ' made' : 'what it cost' ?></span></summary>
  <div class="fold-body">
  <?php // R9 — warn if reimbursables are keyed on both the closure expenses and the voucher.
    if (function_exists('cost_dualwrite_render')) cost_dualwrite_render((int)$job['id']); ?>
  <div class="panel-split">
  <div class="panel">
    <h3 class="tab-sub" style="margin-top:0">Expenses</h3>
    <?php // A line recorded twice can now be removed. New duplicates are refused
          // at submission, but the ones already on file need a way out.
          $canDropExp = job_dayactions_can() || can('finance.reconcile');
          $seenExp = []; ?>
    <table class="grid">
      <tr><th>Date</th><th><?= e(T("sbu")) ?></th><th>Travel</th><th>Local</th><th>Food</th><th>Lodging</th><th>Misc</th><th>Total</th><?php if ($canDropExp): ?><th></th><?php endif; ?></tr>
      <?php $etot=0; $extraLbls=expense_extra_headings(); foreach ($expenses as $x): $ex=expense_extra_decode($x['extra']??''); $rt=$x['travel']+$x['local']+$x['food']+$x['lodging']+$x['misc']+array_sum($ex); $etot+=$rt;
        $sig = $x['exp_date'] . '|' . $x['sbu'] . '|' . $rt; $dupe = isset($seenExp[$sig]); $seenExp[$sig] = 1; ?>
      <tr<?= $dupe ? ' style="background:color-mix(in srgb,var(--warn) 8%,transparent)"' : '' ?>>
        <td><?= e($x['exp_date']) ?><?php if ($dupe): ?><div><span class="pill p-warn">same as the line above</span></div><?php endif; ?></td>
        <td><?= e(OPS_SBUS[$x['sbu']] ?? $x['sbu']) ?></td>
        <td><?= fmoney($x['travel']) ?></td><td><?= fmoney($x['local']) ?></td><td><?= fmoney($x['food']) ?></td>
        <td><?= fmoney($x['lodging']) ?></td><td><?= fmoney($x['misc']) ?></td><td><strong><?= fmoney($rt) ?></strong></td>
        <?php if ($canDropExp): ?>
        <td><form method="post" action="/expense-delete?id=<?= (int)$x['id'] ?>" onsubmit="return confirm('Remove this expense line?')" style="margin:0">
          <input type="hidden" name="job_id" value="<?= (int)$job['id'] ?>">
          <button class="btn small secondary" type="submit" title="Remove this line">Remove</button></form></td>
        <?php endif; ?></tr>
      <?php if ($ex): ?><tr><td colspan="<?= $canDropExp ? 9 : 8 ?>" class="muted" style="font-size:12px">+ <?= e(implode(', ', array_map(fn($c,$a)=>($extraLbls[$c]??$c).': '.fmoney($a), array_keys($ex), array_values($ex)))) ?></td></tr><?php endif; ?>
      <?php endforeach; ?>
      <?php if (!$expenses): ?><tr><td colspan="<?= $canDropExp ? 9 : 8 ?>">No expenses recorded (entered at closure).</td></tr><?php endif; ?>
    </table>
    <?php // This list is the CLIENT-BILLABLE expenses, entered by the coordinator
          //  when the job is closed. An engineer's own travel & out-of-pocket
          //  expenses are not typed here — they go on the monthly voucher (which is
          //  also the timesheet) and flow back into this job automatically. Point
          //  the engineer at it, because the empty list above reads like a dead end. ?>
    <?php if (function_exists('is_inspector') && is_inspector()): ?>
      <p class="muted" style="font-size:12px;margin:8px 0 0">
        Recording your <strong>own</strong> travel &amp; expenses? They go on your monthly
        <a href="/vouchers">voucher</a>, not here — one voucher a month, one line a day, and
        every line you tag to a <?= e(Tl('job')) ?> is added to it automatically. The list above
        is the client-billable expenses the coordinator files when the <?= e(Tl('job')) ?> closes.
      </p>
    <?php elseif (is_coordinator_level() || is_master()): ?>
      <p class="muted" style="font-size:12px;margin:8px 0 0">
        These are the client-billable expenses, entered at closure. The engineer's own
        travel is claimed on their monthly <a href="/vouchers">voucher</a> and already
        rolled into profitability below.
      </p>
    <?php endif; ?>
  </div>
  <?php if ($canSeeProfit): ?>
  <div class="panel">
    <h3 class="tab-sub">Profitability<?= can_see_salary() ? '' : ' (summary)' ?></h3>
    <div class="kv-grid">
      <div><span class="k">Man-days</span><?= e($profit['mandays']) ?></div>
      <?php if (can_see_salary()): ?>
        <div><span class="k">Daily cost</span><?= fmoney($profit['daily_cost']) ?></div>
        <div><span class="k">Labour cost</span><?= fmoney($profit['labour']) ?></div>
      <?php endif; ?>
      <div><span class="k">Expenses</span><?= fmoney($profit['expenses']) ?></div>
      <?php if (!empty($profit['recovered'])): ?>
        <div><span class="k">Less: recovered from the <?= e(Tl('client')) ?></span>−<?= fmoney($profit['recovered']) ?></div>
      <?php endif; ?>
      <div><span class="k">Sub-con cost</span><?= fmoney($profit['subcon']) ?></div>
      <?php // The two are not the same number and were treated as though they
            // were. What the client pays is the invoice value; what this branch
            // keeps out of it is the revenue, which is less by whatever credit
            // was passed to the branch that did the work. ?>
      <div><span class="k">Invoice value<?= $profit['billed'] > 0 ? '' : ' (agreed, not yet billed)' ?></span><?= fmoney($profit['invoice']) ?></div>
      <?php if (!empty($profit['cross'])): ?>
        <div><span class="k">Credit to the executing <?= e(Tl('office')) ?></span><?= fmoney($profit['own_credit']) ?></div>
      <?php endif; ?>
      <div><span class="k">Revenue<?= empty($profit['cross']) ? '' : ' (after the credit)' ?></span><strong><?= fmoney($profit['revenue']) ?></strong></div>
      <?php if (can_see_salary()): ?>
        <div class="kv-wide"><span class="k">Net profit</span><strong style="color:<?= $profit['profit']>=0?'var(--good)':'var(--bad)' ?>"><?= fmoney($profit['profit']) ?></strong></div>
      <?php else: ?>
        <div class="kv-wide"><span class="k">Net profit</span><em class="muted">Visible to Master Admin only</em></div>
      <?php endif; ?>
    </div>
  </div>
  <?php endif; /* $canSeeProfit */ ?>
  </div>
  </div>
</details>
<?php endif; /* !$fieldInspector — expenses/profitability fold */ ?>

<?php if (can('data.credit') || can('finance.reconcile')): ?>
<?php // Field-finding #12 — the full billing controls are contracting-office commercial. An executing-office
      // viewer on a cross-office job sees the credit capsule instead (below). ?>
<?php if ($commView === 'FULL'): ?>
<?php // Universal man-day / man-month billing: what this job has earned, billed and has due — and when it may bill. ?>
<?php include __DIR__ . '/_job_billing.php'; ?>
<?php // Phase 2 §33 — before the billing controls, the readiness verdict (reports issued, release accepted, PO, contract value). ?>
<?php if (!empty($job['closed_flag']) && function_exists('invoice_readiness_render')) { echo '<div data-tab="Money">'; invoice_readiness_render($job); echo '</div>'; } ?>

<div class="panel" id="invoice" data-tab="Money">
  <h3 class="tab-sub">Invoice &amp; payment / credit</h3>
  <?php //  XC-05 / XC-07 (owner, 5 Dec 2026): one clickable trail — Closed → Invoiced → Credit → Paid —
        //  and the inter-office credit booked by itself with the invoice (lib/ioc.php). ?>
  <?= function_exists('ioc_trail') ? ioc_trail($job) : '' ?>
  <?php $iocSt = function_exists('ioc_status') ? ioc_status($job) : ['cross' => false]; ?>
  <?php //  CR-03 (owner, 3 Dec 2026): at invoicing, the invoice value, the credit to the executing office and
        //  the revenue left — the revenue only for someone who already sees revenue. ?>
  <?php if (!empty($jMoney['cross']) && (float)($jMoney['credit'] ?? 0) > 0 && (can('data.credit') || (function_exists('can_see_revenue') && can_see_revenue()) || is_master())): ?>
    <div class="kv-grid" style="margin:0 0 12px">
      <div><span class="k">Invoice value (ex-GST)</span><strong><?= fmoney($jMoney['invoice']) ?></strong></div>
      <div><span class="k">Credit to the executing <?= e(Tl('office')) ?></span><strong>− <?= fmoney($jMoney['credit']) ?></strong></div>
      <?php if (function_exists('can_see_revenue') && can_see_revenue()): ?>
      <div><span class="k">Revenue to this <?= e(Tl('office')) ?></span><strong><?= fmoney($jMoney['rev_holder']) ?></strong></div>
      <?php endif; ?>
    </div>
  <?php endif; ?>
  <?php // One click raises a real GST invoice in the Money module from this closed
        // job, with the amount already filled from the quote/call — no re-keying,
        // no separate screen to start it (#4 / #5). Shown once the job is closed
        // and only when the Money module is licensed. ?>
  <?php // A man-day / man-month job raises its invoice from the Billing panel above (its due units).
        $byUnitsJ = function_exists('billunit_job') && ($bjx = billunit_job((int)$job['id'])) && billunit_basis($bjx) !== '' && !billunit_job_billed_whole((int)$job['id']); ?>
  <?php if (!$byUnitsJ && !empty($job['closed_flag']) && function_exists('books_invoice_create') && (function_exists('licence_enabled') ? (licence_enabled('money') || licence_enabled('invoicing')) : true)): ?>
    <form method="post" action="/job-bill?id=<?= (int)$job['id'] ?>" style="margin-bottom:12px"
          onsubmit="return confirm('Raise a draft GST invoice for this <?= e(Tl('job')) ?>? The amount is filled from the <?= e(Tl('quote')) ?>.');">
      <button class="btn" type="submit">🧾 Raise GST invoice from this <?= e(Tl('job')) ?> →</button>
      <span class="muted" style="font-size:12.5px;margin-left:6px">Creates the invoice with the amount pre-filled; you review &amp; issue it.</span>
    </form>
  <?php endif; ?>
  <?php // §INV-1 — the real GST invoices raised against this job, drafts included,
        // so a raised invoice is visible here at once (not "nothing reflected").
        $bInv = $booksInvoices ?? [];
        if ($bInv): ?>
    <table class="kv" style="margin-bottom:12px">
      <tr><th>Invoice</th><th>Date</th><th class="num">Total</th><th>Status</th></tr>
      <?php foreach ($bInv as $bi):
        $st = (string)$bi['status'];
        $tone = $st==='PAID'?'p-ok':($st==='DRAFT'?'p-warn':'p-info');
        $stLbl = defined('INV_STATUS') ? (INV_STATUS[$st] ?? $st) : $st; ?>
      <tr>
        <td><a href="/invoice?id=<?= (int)$bi['id'] ?>"><b><?= e($bi['invoice_no'] ?: '(draft)') ?></b></a></td>
        <td><?= e($bi['invoice_date'] ?: '—') ?></td>
        <td class="num"><?= e(cur_sym()) ?><?= nf((float)$bi['total'], 0) ?></td>
        <td><span class="pill <?= $tone ?>"><?= e($stLbl) ?></span><?php if ($st==='DRAFT'): ?> <a href="/invoice?id=<?= (int)$bi['id'] ?>" class="muted" style="font-size:12px">review &amp; issue →</a><?php endif; ?></td>
      </tr>
      <?php endforeach; ?>
    </table>
  <?php endif; ?>
  <?php $isInter = ($job['credit_direction'] ?? '') === 'GIVEN'; ?>
  <?php // The old manual checkbox/number entry, kept for corrections and installs
        // not using the Money module — tucked away so the real invoice above is the
        // one thing people look at (§INV-1 "one invoice truth"). ?>
  <?php if (function_exists('job_invoice_record_can') && !job_invoice_record_can()): ?>
    <p class="muted" style="margin:4px 2px">Invoice raised: <b><?= !empty($job['invoice_raised']) ? 'yes' . (trim((string)($job['invoice_number'] ?? '')) !== '' ? ' — ' . e($job['invoice_number']) : '') : 'no' ?></b> ·
      Payment received: <b><?= !empty($job['payment_received']) ? 'yes' : 'no' ?></b> ·
      <?php if (!empty($iocSt['cross'])): ?>Inter-office credit: <b><?= e(ioc_state_words($iocSt['state'])) ?></b> (<?= e(fmoney($iocSt['booked'])) ?> of <?= e(fmoney($iocSt['total'])) ?>) — it books by itself with the invoice.<?php endif; ?>
      Finance records the invoice and the payment.</p>
  <?php else: ?>
  <?php // Owner, 27 Nov 2026 (BL-09: "a tick box of invoice generated followed by the form … what is
        // this for"): always folded, and named for the one case it is for. ?>
  <details style="margin-top:4px">
    <summary class="muted" style="cursor:pointer;font-size:13px">Only if the invoice was raised outside EXAACT — record it by hand<?= $bInv ? ' (the real invoice is shown above)' : '' ?></summary>
    <p class="muted" style="font-size:12.5px;margin:8px 0 0">For a bill made in another system or on paper. To bill this <?= e(Tl('job')) ?> in EXAACT, use <b>Raise GST invoice</b> instead — it fills all of this by itself.</p>
  <form method="post" action="/job-invoice?id=<?= (int)$job['id'] ?>" style="margin-top:10px">
    <div class="form-grid">
      <div class="ff ff-check"><input type="checkbox" name="invoice_raised" <?= !empty($job['invoice_raised'])?'checked':'' ?>><label>Invoice raised</label></div>
      <div class="ff"><label>Invoice number</label><input class="form-control" name="invoice_number" value="<?= e($job['invoice_number'] ?? '') ?>"></div>
      <div class="ff"><label>Invoice date</label><input class="form-control" type="date" name="invoice_date" value="<?= e($job['invoice_date'] ?? '') ?>"></div>
      <div class="ff"><label>Due date</label><input class="form-control" type="date" name="invoice_due_date" value="<?= e($job['invoice_due_date'] ?? '') ?>"></div>
      <div class="ff"><label>Invoice amount (<?= e(cur_sym()) ?>)</label><input class="form-control" type="number" step="0.01" name="invoice_amount" value="<?= e($job['invoice_amount'] ?? '') ?>"></div>
      <div class="ff ff-check"><input type="checkbox" name="payment_received" <?= !empty($job['payment_received'])?'checked':'' ?>><label>Payment received</label></div>
      <div class="ff"><label>Payment date</label><input class="form-control" type="date" name="payment_date" value="<?= e($job['payment_date'] ?? '') ?>"></div>
      <div class="ff"><label>Payment amount (<?= e(cur_sym()) ?>)</label><input class="form-control" type="number" step="0.01" name="payment_amount" value="<?= e($job['payment_amount'] ?? '') ?>"></div>
    </div>
    <?php //  C2 (owner, 5 Dec 2026): no "credit received" tick any more. ?>
    <?php if (!empty($iocSt['cross'])): ?><p class="muted" style="margin:4px 2px">The inter-office credit (<?= e(fmoney($iocSt['total'])) ?> to <?= e(ioc_office($iocSt['exe'])) ?>) is booked by itself, on the invoice date, when “Invoice raised” is saved — and taken back if the tick is removed. Nobody ticks the credit.</p><?php endif; ?>
    <div style="margin-top:8px"><button class="btn small" type="submit">Save invoice / payment</button></div>
  </form>
  </details>
  <?php endif; /* job_invoice_record_can */ ?>
</div>
<?php else: /* Field-finding #12 — executing office on a cross-office job: credit + invoiced capsule only */ ?>
<div class="panel" id="invoice" data-tab="Money">
  <h3 class="tab-sub">Your inter-office credit</h3>
  <p class="muted" style="margin:0 0 10px;font-size:12.5px">This <?= e(Tl('job')) ?> is contracted by another <?= e(Tl('office')) ?>. Your <?= e(Tl('office')) ?> earns the inter-office credit for the work done here — the client billing, invoice value and profit sit with the contracting <?= e(Tl('office')) ?>.</p>
  <div style="display:flex;gap:26px;align-items:baseline;flex-wrap:wrap">
    <div>
      <div class="muted" style="font-size:11px;text-transform:uppercase;letter-spacing:.06em">Inter-office credit</div>
      <div style="font-weight:700;font-size:20px;font-variant-numeric:tabular-nums"><?= e(function_exists('fmoney_short') ? fmoney_short($jMoney['credit'] ?? 0) : nf((float)($jMoney['credit'] ?? 0))) ?></div>
    </div>
    <div>
      <div class="muted" style="font-size:11px;text-transform:uppercase;letter-spacing:.06em">Client invoice</div>
      <span class="pill <?= !empty($job['invoice_raised']) ? 'p-ok' : 'p-warn' ?>" style="font-size:12px"><?= !empty($job['invoice_raised']) ? 'Invoiced' : 'Not invoiced' ?></span>
    </div>
    <?php //  XC-05 (owner, 5 Dec 2026): what is booked to this office so far — by itself, with the invoice.
          $iocX = function_exists('ioc_status') ? ioc_status($job) : ['cross' => false];
          if (!empty($iocX['cross'])): ?>
    <div>
      <div class="muted" style="font-size:11px;text-transform:uppercase;letter-spacing:.06em">Booked to your <?= e(Tl('office')) ?></div>
      <span class="pill <?= in_array($iocX['state'], ['full', 'over'], true) ? 'p-ok' : 'p-warn' ?>" style="font-size:12px"><?= e(ioc_state_words($iocX['state'])) ?><?= $iocX['booked'] > 0 ? ' · ' . e(fmoney($iocX['booked'])) : '' ?></span>
    </div>
    <?php endif; ?>
  </div>
  <div style="margin-top:12px"><?= function_exists('ioc_trail') ? ioc_trail($job, 'mtrailx') : '' ?></div>
</div>
<?php endif; ?>
<?php endif; ?>
</div><!-- /data-tabs (job record) -->

<?php // A deep link to a section that is now collapsed (e.g. #assign from the
      //   schedule register) should open that section, not land on a shut panel. ?>
<script>(function(){
  function openForHash(){
    var h = (location.hash || '').slice(1); if(!h) return;
    var el = document.getElementById(h); if(!el) return;
    var d = el.closest ? el.closest('details') : null;
    if(d){ d.open = true; setTimeout(function(){ el.scrollIntoView({block:'start'}); }, 30); }
  }
  window.addEventListener('hashchange', openForHash);
  openForHash();
})();</script>
