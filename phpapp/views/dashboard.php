<?php
  $u = current_user();
  $role = user_role();
  $first = trim(explode(' ', trim($u['first_name'] ?? '') !== '' ? $u['first_name'] : user_name($u))[0]) ?: user_name($u);
  $h = (int)date('G'); $greet = $h < 12 ? 'Good morning' : ($h < 17 ? 'Good afternoon' : 'Good evening');
  $office = ($u['home_office_id'] ?? null) ? ops_val("SELECT name FROM offices WHERE id=?", [$u['home_office_id']]) : '';
  $today = date('Y-m-d');
  $scopeAll = scope_offices() === 'ALL';
  //  Owner's pictures, 2 Dec 2026 — the field engineer's home has its own grid (views/ops/_insp_home.php).
  $isFieldHome = function_exists('is_field_inspector') ? is_field_inspector() : is_inspector();
?>
<div class="home-hero">
  <div>
    <h1><?= e($greet) ?>, <?= e($first) ?> 👋</h1>
    <p class="sub" style="margin:0"><?= e(role_label($u)) ?><?= $office ? ' · ' . e($office) : '' ?><?= $isFieldHome ? '' : ' · ' . e(date('l, d M Y')) ?></p>
  </div>
  <?php if ($isFieldHome): ?><span class="ih-date">📅 <?= e(date('l, d M Y')) ?></span>
  <?php else: ?><span class="scope-tag"><?= $scopeAll ? 'All offices' : ($office ? e($office) : 'Your scope') ?></span><?php endif; ?>
</div>

<?php
  //  V69 (owner, 10 Dec 2026) — the person's own impartiality declaration, when it is due or runs
  //  out within the reminder days (a setting). Only for a sign-in linked to an engineer record.
  if (!empty($u['inspector_id']) && function_exists('imp_self_state')):
    try { $impSt = imp_self_state((int)$u['inspector_id']); } catch (Throwable $e) { $impSt = ['remind' => false]; }
    if (!empty($impSt['remind'])): ?>
<div class="msg-warning" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;justify-content:space-between">
  <span>🛡️ <strong><?= $impSt['current'] ? 'Your impartiality declaration runs out on ' . e(fdate($impSt['valid_to'])) . '.' : 'Your impartiality declaration is due.' ?></strong>
    It takes about a minute.</span>
  <a class="btn small" href="/my-declaration"><?= $impSt['current'] ? 'Renew my declaration' : 'Make my declaration' ?></a>
</div>
<?php endif; endif; ?>

<?php
  //  V71 (owner, 11 Dec 2026 — "it must be shown on the dashboard also in application"): a client
  //  rejected an issued report. (1) The engineer, once the coordinator has sent it back as the next
  //  revision: correct it and submit again. (2) The person who approved or issued it, until it is
  //  sent back. Their own reports only; each line goes when the work moves on.
  $rjMine = (!empty($u['inspector_id']) && function_exists('rcr_my_client_revisions')) ? rcr_my_client_revisions((int)$u['inspector_id'], 3) : [];
  $rjSeen = function_exists('rcr_rejected_for_me') ? rcr_rejected_for_me($u, 3) : [];
  foreach ($rjMine as $rj): $nt = trim((string)($rj['note'] ?? '')); ?>
<div class="msg-error" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;justify-content:space-between">
  <span>📝 <strong><?= e($rj['irn']) ?>: the <?= e(Tl('client')) ?> rejected it</strong><?= $nt !== '' ? ' (“' . e(mb_strlen($nt) > 90 ? mb_substr($nt, 0, 90) . '…' : $nt) . '”)' : '' ?>. Correct it and submit again.</span>
  <a class="btn small" href="/document?id=<?= (int)$rj['id'] ?>">Open and correct</a>
</div>
<?php endforeach;
  foreach ($rjSeen as $rj): $nt = trim((string)($rj['note'] ?? '')); ?>
<div class="msg-warning" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;justify-content:space-between">
  <span>📬 <strong><?= e($rj['irn']) ?> (you <?= e($rj['my_part']) ?> it) was rejected by <?= e(($rj['decided_by_name'] ?? '') !== '' ? $rj['decided_by_name'] . ' (' . ($rj['client_name'] ?? Tl('client')) . ')' : ($rj['client_name'] ?? 'the ' . Tl('client'))) ?></strong><?= $nt !== '' ? ': “' . e(mb_strlen($nt) > 90 ? mb_substr($nt, 0, 90) . '…' : $nt) . '”' : '' ?>. The coordinator sends it back to the inspector.<?php
    //  V73 (DS-22b): the nonconformity the rejection raised, with its step and who does it.
    $ncrL = function_exists('ncr_step_line') ? ncr_step_line((int)($rj['ncr_id'] ?? 0)) : '';
    if ($ncrL !== ''): ?> <span class="muted">Nonconformity <?= e($ncrL) ?>.</span><?php endif; ?></span>
  <a class="btn small secondary" href="/document?id=<?= (int)$rj['doc_id'] ?>#client-comment">Open</a>
</div>
<?php endforeach; ?>

<?php
  //  FIRST-RUN JOURNEY (R-17). What a new workspace still has to decide, in the
  //  order that works, with each step saying what breaks if it is skipped.
  //  Administrators only — every link goes to a screen that already requires
  //  that level, so this advertises nothing a viewer could not already open,
  //  and it grants nothing. Once every step is done it stops taking up room and
  //  becomes a single line that can be opened again.
  //  SL-01 / SL-04 (owner, 5 Dec 2026): only the person who can finish the set-up sees
  //  this panel — the same rule the sign-in uses (cockpit_can: settings.manage), not every
  //  manager. A Branch Manager or Director without that right no longer sees it.
  $sjShow = function_exists('setup_journey')
            && (function_exists('cockpit_can') ? cockpit_can() : false);
  if ($sjShow):
      $sjSteps = setup_journey();
      $sjLeft  = array_values(array_filter($sjSteps, fn($x) => !$x['done']));
      $sjDone  = count($sjSteps) - count($sjLeft);
?>
<style>
  /*  Phone first. The desktop shape — title, status and button on one line —
      squeezes the title to a column of single words at 390px, which is how the
      first cut of this panel looked. Below 620px the step stacks instead.  */
  .sj-row{display:flex;gap:10px;align-items:flex-start;padding:10px 12px;border-radius:10px;
          border:1px solid var(--line);background:var(--card)}
  .sj-row.is-next{border-color:var(--brand);background:color-mix(in srgb,var(--brand) 7%,transparent)}
  .sj-row.is-done{opacity:.55}
  .sj-num{font-weight:800;min-width:22px;flex:none;color:var(--brand)}
  .sj-row.is-done .sj-num{color:var(--ok)}
  .sj-body{flex:1 1 auto;min-width:0}
  .sj-why{font-size:13px;margin-top:2px}
  .sj-state{font-size:12.5px;flex:none}
  .sj-cta{flex:none}
  @media (max-width:620px){
    .sj-row{flex-wrap:wrap}
    .sj-body{flex:1 1 100%}
    .sj-state{order:3;margin-left:32px}
    .sj-cta{order:4;margin-left:auto}
  }
</style>
  <?php if ($sjLeft): ?>
  <div class="panel" style="border:1px solid var(--brand);background:color-mix(in srgb,var(--brand) 6%,transparent)">
    <div class="ctitle" style="margin-top:0"><h3>Finish setting up <?= e(function_exists('app_name') ? app_name() : 'your workspace') ?></h3>
      <span class="pill p-info"><?= (int)$sjDone ?> of <?= count($sjSteps) ?> done</span></div>
    <p class="muted" style="margin:0 0 10px;font-size:13.5px">The order matters — each one is needed by the next.
      You can stop at any point and come back; this panel remembers where you are.</p>
    <p style="margin:0 0 10px"><a class="btn" href="/workspace/setup">Continue set-up →</a></p>
    <?= ops_setup_bar($sjSteps, 'sj') ?>
  </div>
  <?php else: ?>
  <details class="panel" style="margin-bottom:14px">
    <summary style="cursor:pointer;color:var(--muted);font-size:13.5px">
      Setup complete &mdash; all <?= count($sjSteps) ?> steps done. Open to review them.</summary>
    <?= ops_setup_bar($sjSteps, 'sjd') ?>
  </details>
  <?php endif; ?>
<?php endif; ?>

<?php // Configurable role workspace — a curated quick-access launchpad for this
      // user's role (permission-safe; shows nothing unless an admin configured it).
      if (function_exists('workspace_launchpad_html')) echo workspace_launchpad_html($u); ?>

<?php // Self-service daily attendance — shows for any user with an inspector
      // record (inspectors + field coordinators). Location is mandatory for
      // In-office / On-site; the mark flows to availability + links to the report.
      if (!$isFieldHome && function_exists('attend_render_widget')) attend_render_widget($u); ?>

<?php // Reports waiting on ME to review / approve — surfaced on EVERY staff dashboard
      // so a reviewer or approver sees their queue the moment they sign in, instead of
      // hunting for it. Shows only when something is actually waiting on this person.
      $awApprove = function_exists('idems_awaiting_my_approval_count') ? idems_awaiting_my_approval_count() : 0;
      if ($awApprove > 0): ?>
  <div class="qcards" style="margin-top:16px;grid-template-columns:1fr">
    <a class="qcard tone-warn" href="/documents?mine=approve" style="border-color:var(--brand)">
      <div class="qic">✅</div><div class="qn"><?= (int)$awApprove ?></div>
      <div class="ql">Report<?= $awApprove === 1 ? '' : 's' ?> waiting for your review / approval →</div>
    </a>
  </div>
<?php endif; ?>

<?php if ($isFieldHome): ?>
  <?php include __DIR__ . '/ops/_insp_home.php'; ?>

<?php else: ?>
  <?php // Reusable KPI board — the SAME engine that scopes the client portal, here
        // at staff/global scope: inspections, revenue, open concerns, ratings and
        // reports pending, with one-tap actions. No duplicate metric code. ?>
  <?php if (function_exists('connect_enabled') && connect_enabled() && function_exists('connect_kpi_render')): ?>
    <h2 style="font-size:15px;text-transform:uppercase;letter-spacing:.04em;color:var(--muted);margin:18px 0 2px">Service &amp; marketplace KPIs</h2>
    <?php connect_kpi_render(connect_kpi_board(['audience' => 'staff'])); ?>
  <?php endif; ?>
  <?php // Module 36 — ambient licence/subscription health, so an admin sees a lapse or
        // seat-limit BEFORE it forces the app read-only or refuses the next user. Shown
        // only to someone who can act on it; hidden when nothing needs attention.
    if (function_exists('licence_health') && function_exists('lk_can_manage') && lk_can_manage()) {
      $lh = licence_health();
      if (!empty($lh['needs_attention'])): ?>
      <div class="msg <?= $lh['severity']==='bad' ? 'msg-error' : 'msg-warning' ?>" style="margin-top:14px">
        <b><?= e($lh['headline']) ?>.</b> <?= e($lh['detail']) ?>
        <a href="<?= e($lh['url']) ?>">Manage licence &amp; billing →</a>
      </div>
  <?php endif; } ?>
  <?php
    [$jw, $ja] = scope_clause('j.executing_office_id', 'j.sbu');
    // A work order belongs to the office that CONTRACTED it as well as the one
    // executing it, and the calls register has always shown both. This count used
    // the executing office alone, so it reported fewer work orders than the list
    // it links to. Same rule, one definition — see call_office_clause().
    //
    // The Business-Unit half of the scope is NOT part of that rule and still
    // applies: office and Business Unit are separate questions, and dropping the
    // second while fixing the first would leak another unit's work into the count.
    [$cOffW, $ca] = call_office_clause('c.executing_office_id', 'c.ibo_office_id');
    $cw = $cOffW;
    $cSbu = function_exists('scope_sbus') ? scope_sbus() : 'ALL';
    if ($cSbu !== 'ALL' && is_array($cSbu) && $cSbu) {
        $cw .= ' AND c.sbu IN (' . implode(',', array_fill(0, count($cSbu), '?')) . ')';
        foreach ($cSbu as $s0) $ca[] = $s0;
    }
    //  Stage 1 B2 — the one status reading (lib/opskpi.php): a cancelled / rejected work
    //  order is not open; a cancelled job is neither open nor overdue.
    $openCalls  = (int)ops_val("SELECT COUNT(*) FROM calls c WHERE " . (function_exists('opk_call_open_sql') ? opk_call_open_sql('c') : "c.status<>'CLOSED'") . " AND $cw", $ca);   // owner, 7 Dec 2026: the register's Open chip
    $openJobs   = (int)ops_val("SELECT COUNT(*) FROM jobs j WHERE j.closed_flag=0 AND COALESCE(j.stage,'')<>'CANCELLED' AND $jw", $ja);
    $closedJobs = (int)ops_val("SELECT COUNT(*) FROM jobs j WHERE j.closed_flag=1 AND $jw", $ja);
    $overdue    = function_exists('opk_job_pred')
        ? (int)ops_val("SELECT COUNT(*) FROM jobs j WHERE " . opk_job_pred('jobs_overdue') . " AND $jw", $ja)
        : (int)ops_val("SELECT COUNT(*) FROM jobs j WHERE j.closed_flag=0 AND ((j.inspection_end_date<>'' AND j.inspection_end_date<?) OR (j.inspection_end_date='' AND j.scheduled_date<>'' AND j.scheduled_date<?)) AND $jw", array_merge([$today,$today], $ja));
    $status = ['Open'=>max(0,$openJobs-$overdue), 'Overdue'=>$overdue, 'Closed'=>$closedJobs];

    // M6 — neither permission is a module permission, and this dashboard renders
    // before the route gate, so ops_invoicing_counts() was reading the Money
    // module for a company that may not have it. Entitlement first.
    $showMoney  = (!function_exists('licence_module_live') || licence_module_live('invoicing'))
                  && (can('data.credit') || can('finance.reconcile'));
    $showProfit = can('data.profitability');
    $showCharts = can('dash.operations') || can('dash.financial') || can('dash.utilization') || can('dash.people');
    // Who actually OPERATES — has a real operations permission. This is what gates
    // the operational widgets (open calls/jobs, scheduling, availability, the Jobs
    // shortcut), so a Finance or Sales role that only has read access never sees
    // "raise a call / pending scheduling / team availability".
    $opsUser    = can('ops.call.create') || can('ops.job.allocate') || can('ops.job.close') || can('workforce.availability') || is_master();
    $salesUser  = can('crm.quote.create') || (defined('SALES_ROLES') && in_array($role, SALES_ROLES, true));
    $canSched   = can('ops.job.allocate') || can('workforce.availability') || can('ops.call.create') || is_master();
    $moneyFirst = in_array($role, ['FINANCE'], true);
    $schedFirst = in_array($role, ['COORDINATOR','ASST_MANAGER'], true);

    $mc = $showMoney ? ops_invoicing_counts() : null;

    // ---------- section: KPI row ----------
    ob_start(); ?>
    <?php // A tile is an offer. Offering a count that links to a screen this
          // installation has not licensed is worse than showing nothing: the
          // number is real, the link refuses, and the customer reasonably calls
          // it broken. So each tile asks the same question the menu asks.
          $hasOps = !function_exists('licence_enabled') || licence_enabled('operations');
          // Show the operations KPIs only to someone who can actually open Calls
          // or Jobs. A sales role (BDM/KAM) can't, so they get the pipeline KPIs
          // instead of un-clickable "Open jobs" tiles. ?>
          <?php $showOpsKpi = $hasOps && $opsUser; ?>
    <div class="kpi-row" style="margin-top:18px">
      <?php if ($showOpsKpi): ?>
      <div class="kpi"><span class="kic">☎️</span><div class="k">Open <?= e(Tlp('call')) ?></div><div class="v"><a href="/calls?st=OPEN"><?= $openCalls ?></a></div><div class="d">To schedule / in progress</div></div>
      <div class="kpi"><span class="kic">🗂</span><div class="k">Open <?= e(Tlp('job')) ?></div><div class="v"><a href="/jobs?status=open"><?= $openJobs ?></a></div><div class="d"><?= $overdue ? '<span class="down">'.$overdue.' overdue</span>' : 'All on time' ?></div></div>
      <?php elseif ($salesUser || !$hasOps): ?>
      <?php // Sales: the pipeline is what they work. A money-only role (Finance)
            // skips these and gets the money tiles below instead. ?>
      <?php
        // These two counts were written as bare COUNT(*) and so reported the
        // WHOLE company, while the registers they link to have always scoped by
        // branch — a branch user saw a number they could not reconcile with the
        // list. Same helper the registers use, so the count and the list answer
        // the same question.
        [$lw, $la] = function_exists('scope_office_clause') ? scope_office_clause('office_id') : ['1=1', []];
        [$ow, $oa] = function_exists('scope_office_clause') ? scope_office_clause('office_id') : ['1=1', []];
      ?>
      <div class="kpi"><span class="kic">🎯</span><div class="k">Open leads</div><div class="v"><a href="/leads"><?= (int)(function_exists('ops_val') ? (ops_val("SELECT COUNT(*) FROM leads WHERE status='OPEN' AND $lw", $la) ?: 0) : 0) ?></a></div><div class="d">Being chased</div></div>
      <div class="kpi"><span class="kic">💡</span><div class="k">Open deals</div><div class="v"><a href="/opportunities"><?= (int)(function_exists('ops_val') ? (ops_val("SELECT COUNT(*) FROM opportunities WHERE status='OPEN' AND $ow", $oa) ?: 0) : 0) ?></a></div><div class="d">In the pipeline</div></div>
      <?php endif; ?>
      <?php if ($showMoney): ?>
        <div class="kpi"><span class="kic">💳</span><div class="k">Unbilled</div><div class="v"><a href="/invoicing?f=pending"><?= fmoney_short($mc['unbilled']) ?></a></div><div class="d"><?= (int)$mc['pending'] ?> job(s) to invoice</div></div>
        <div class="kpi"><span class="kic"><?= e(cur_sym()) ?></span><div class="k">Outstanding</div><div class="v"><a href="/invoicing?f=awaiting"><?= fmoney_short($mc['outstanding']) ?></a></div><div class="d"><?php //  Owner, 9 Dec 2026: counted in invoices, like the amount beside it (Receivables). ?><?= $mc['overdue'] ? '<span class="down">'.(int)($mc['overdue_inv'] ?? 0).' invoice'.((int)($mc['overdue_inv'] ?? 0) === 1 ? '' : 's').' overdue</span>' : (int)($mc['awaiting_inv'] ?? $mc['awaiting']).' invoice'.((int)($mc['awaiting_inv'] ?? $mc['awaiting']) === 1 ? '' : 's').' awaiting' ?></div></div>
      <?php else: ?>
        <?php if ($showOpsKpi): ?>
          <div class="kpi"><span class="kic">✅</span><div class="k">Closed <?= e(Tlp('job')) ?></div><div class="v"><a href="/jobs?status=closed"><?= $closedJobs ?></a></div><div class="d">Completed</div></div>
        <?php endif; ?>
        <div class="kpi"><span class="kic">🏢</span><div class="k">Clients</div><div class="v"><a href="/clients"><?= (int)($clients ?? 0) ?></a></div><div class="d"><?= (int)($vendors ?? 0) ?> vendors</div></div>
      <?php endif; ?>
    </div>
    <?php $secKpi = ob_get_clean();

    // ---------- section: what the compliance registers are asking for ----------
    //
    // Every one of these registers read operations data and NOTHING flowed
    // back: they had to be visited to be discovered. A nonconformity nobody
    // opens the screen for is a nonconformity nobody knows about, so anything
    // waiting for a person is put in front of that person here. Each tile is
    // gated on the module, so nobody is shown a count they cannot act on, and
    // the whole band disappears when there is nothing outstanding.
    ob_start();
    $compWait = [];
    if (function_exists('ncr_counts') && (can('mod.ncr.view') || can('mod.capa.view') || is_master_of(['ncr','capa']))) {
        $n = ncr_counts();
        if ($n['open'])    $compWait[] = ['/ncr?f=open',    '⚠', $n['open'],    'Nonconformities open', $n['major'] ? 'bad' : 'warn'];
        if ($n['overdue']) $compWait[] = ['/ncr?f=overdue', '⏰', $n['overdue'], 'Past their date',       'bad'];
    }
    if (function_exists('rcr_counts') && function_exists('rcr_can_view') && rcr_can_view()) {
        $r = rcr_counts();
        if ($r['rejected']) $compWait[] = ['/report-reviews?f=rejected', '📬', $r['rejected'], 'Client rejections not yet acknowledged', 'bad'];
        if ($r['awaiting'] > 0) $compWait[] = ['/report-reviews', '◷', $r['awaiting'], 'Reports awaiting a client answer', 'warn'];
    }
    if (function_exists('capa_all') && can('mod.capa.view')) {
        $co = count(capa_all(['open' => 1]));
        if ($co) $compWait[] = ['/capa', '🛠', $co, 'Corrective actions open', 'warn'];
    }
    if (function_exists('cmp_readiness') && can('mod.complaints.view')) {
        $cr = cmp_readiness();
        $cn = (int)($cr['open'] ?? 0);
        if ($cn) $compWait[] = ['/complaints', '📣', $cn, 'Complaints open', 'warn'];
    }
    if (function_exists('conf_readiness') && (can('mod.confidentiality.view') || is_master_of('confidentiality'))) {
        $cf = conf_readiness();
        if ($cf['lapsed'] + $cf['none'])
            $compWait[] = ['/confidentiality', '🔒', $cf['lapsed'] + $cf['none'], 'Without a confidentiality undertaking', 'bad'];
    }
    if (function_exists('competence_due_counts') && can('mod.competence.view')) {
        $cd = competence_due_counts();
        if ($cd['expired']) $compWait[] = ['/competence', '🎓', $cd['expired'], 'Authorisations expired', 'bad'];
        if ($cd['review'])  $compWait[] = ['/competence', '🔁', $cd['review'],  'Authorisations due for review', 'warn'];
        if ($cd['witness']) $compWait[] = ['/competence', '👁', $cd['witness'], 'Witnessing due', 'warn'];
    }
    if ($compWait): ?>
      <h3 class="sec-title" style="margin-top:22px">Waiting on somebody</h3>
      <div class="qcards">
        <?php foreach (array_slice($compWait, 0, 8) as [$href, $ic, $n, $label, $tone]): ?>
          <a class="qcard tone-<?= e($tone) ?>" href="<?= e($href) ?>">
            <div class="qic"><?= e($ic) ?></div><div class="qn"><?= (int)$n ?></div><div class="ql"><?= e($label) ?></div></a>
        <?php endforeach; ?>
      </div>
    <?php endif;
    $secCompliance = ob_get_clean();

    // ---------- section: needs attention (business SLA / expiry / cash) ----------
    // The counts each module already computes for its own register, fanned into
    // one band so the home page shows what is DUE, not just open totals. Each tile
    // is gated by attention_summary() and links to its list. Empty band = hidden.
    ob_start();
    $attn = function_exists('attention_summary') ? attention_summary() : [];
    if ($attn):
      $atone = ['cash'=>'bad', 'risk'=>'bad', 'speed'=>'warn']; ?>
      <h3 class="sec-title" style="margin-top:22px">Needs attention</h3>
      <div class="qcards">
        <?php foreach ($attn as $a): $tn = $atone[$a['sev']] ?? 'warn'; ?>
          <a class="qcard tone-<?= e($tn) ?>" href="<?= e($a['url']) ?>">
            <div class="qic"><?= $a['sev']==='cash' ? e(cur_sym()) : ($a['sev']==='risk' ? '⏳' : '◷') ?></div>
            <div class="qn"><?= $a['value'] !== null ? e($a['value']) : (int)$a['n'] ?></div>
            <div class="ql"><?= e($a['label']) ?></div></a>
        <?php endforeach; ?>
      </div>
    <?php endif;
    $secAttention = ob_get_clean();

    // ---------- section: money desk ----------
    ob_start();
    if ($showMoney): ?>
    <div class="ctitle"><h3>Money desk</h3><a href="/invoicing">Open invoicing →</a></div>
    <div class="qcards">
      <a class="qcard tone-info" href="/invoicing?f=pending"><div class="qic">▦</div><div class="qn"><?= (int)$mc['pending'] ?></div><div class="ql">Invoice pending</div></a>
      <a class="qcard tone-warn" href="/invoicing?f=awaiting"><div class="qic">◷</div><div class="qn"><?= (int)$mc['awaiting'] ?></div><div class="ql">Awaiting payment</div><div class="qd"><?= (int)$mc['awaiting'] === 1 ? 'inspection job' : 'inspection jobs' ?><?php if ((int)$mc['awaiting'] > 0 && isset($mc['awaiting_inv'])): ?> · in <?= (int)$mc['awaiting_inv'] ?> invoice<?= (int)$mc['awaiting_inv'] === 1 ? '' : 's' ?><?php endif; ?></div></a>
      <a class="qcard tone-bad" href="/invoicing?f=overdue"><div class="qic">!</div><div class="qn"><?= (int)$mc['overdue'] ?></div><div class="ql">Overdue</div><div class="qd"><?= (int)$mc['overdue'] === 1 ? 'inspection job' : 'inspection jobs' ?><?php if ((int)$mc['overdue'] > 0 && isset($mc['overdue_inv'])): ?> · in <?= (int)$mc['overdue_inv'] ?> invoice<?= (int)$mc['overdue_inv'] === 1 ? '' : 's' ?><?php endif; ?></div></a>
      <a class="qcard tone-ok" href="/invoicing?f=credit"><div class="qic">⇄</div><div class="qn"><?= (int)$mc['credit'] ?></div><div class="ql">Credit not received</div></a>
    </div>
    <?php endif; $secMoney = ob_get_clean();

    // ---------- section: charts (job status + by-office) ----------
    ob_start();
    if ($showCharts):
      $byOffice = ops_all("SELECT COALESCE(o.name,'Ahmedabad') office, COALESCE(SUM(j.expected_credit),0) v
        FROM jobs j LEFT JOIN offices o ON o.id=j.executing_office_id WHERE $jw GROUP BY office ORDER BY v DESC", $ja);
      $byOffice = array_values(array_filter($byOffice, fn($r)=>(float)$r['v']>0));
      $maxv = $byOffice ? max(array_map(fn($r)=>(float)$r['v'], $byOffice)) : 0;
    ?>
    <div class="dash-2col">
      <?php // The expected-credit chart is a commercial figure: only for those who
            //  can see credit. An operations-only viewer (e.g. an assistant manager
            //  with dashboards but no money permission) gets the Job-status chart
            //  without the credit bars. ?>
      <?php if ($showMoney): ?>
      <div class="panel">
        <div class="ctitle"><h3><?= $scopeAll ? 'Expected credit by office' : 'Expected credit (your scope)' ?></h3><?php if ($showProfit): ?><a href="/profitability">Profitability →</a><?php endif; ?></div>
        <?php if ($byOffice && $maxv>0): ?>
          <div class="hbars">
            <?php foreach (array_slice($byOffice,0,6) as $b): $w = $maxv ? round((float)$b['v']/$maxv*100) : 0; ?>
              <div class="hbar"><span><?= e($b['office']) ?></span><span class="track"><span class="fill" style="width:<?= $w ?>%"></span></span><span class="val"><?= fmoney_short($b['v']) ?></span></div>
            <?php endforeach; ?>
          </div>
        <?php else: ?><p class="muted">No credit booked yet in your scope.</p><?php endif; ?>
      </div>
      <?php endif; ?>
      <div class="panel" style="text-align:center">
        <div class="ctitle" style="justify-content:center"><h3>Job status</h3></div>
        <?= svg_donut($status) ?>
      </div>
    </div>
    <?php endif; $secCharts = ob_get_clean();

    // ---------- section: quick actions ----------
    ob_start(); ?>
    <div class="qcards">
      <?php if (can('ops.call.create')): ?><a class="qcard tone-info" href="/raise-call"><div class="qic">➕</div><div class="qn" style="font-size:18px">Raise <?= e(Tl('call')) ?></div><div class="ql">Pick client → contract → done</div></a><?php endif; ?>
      <?php if ($opsUser): ?><a class="qcard" href="/jobs"><div class="qic">🗂</div><div class="qn" style="font-size:18px">Jobs</div><div class="ql">Allocate · schedule · close</div></a><?php endif; ?>
      <?php if (can('mod.vouchers.view')): ?><a class="qcard" href="/vouchers"><div class="qic">🧾</div><div class="qn" style="font-size:18px">Vouchers</div><div class="ql">Travelling expenses</div></a><?php endif; ?>
      <?php if ($showProfit): ?><a class="qcard" href="/profitability"><div class="qic">💹</div><div class="qn" style="font-size:18px">Profitability</div><div class="ql">Margin by <?= e(Tl("boss")) ?></div></a><?php endif; ?>
    </div>
    <?php $secQuick = ob_get_clean();

    // ---------- section: pending scheduling ----------
    ob_start();
    if ($canSched):
      $pending = ops_all("SELECT c.id, c.call_code, c.inspection_required_date, c.inspection_type, c.sbu,
          bp.legal_name client_name, bp.display_name client_disp
          FROM calls c LEFT JOIN business_partners bp ON bp.id=c.client_id
          WHERE c.status <> 'CLOSED' AND NOT EXISTS (SELECT 1 FROM jobs j WHERE j.call_id=c.id AND j.scheduled_date <> '') AND $cw
          ORDER BY c.inspection_required_date", $ca);
    ?>
    <h3 class="tab-sub" style="margin-top:26px;">Pending scheduling <span class="muted">(<?= count($pending) ?>)</span></h3>
    <?php if ($pending): ?>
    <div class="card-grid">
      <?php foreach (array_slice($pending, 0, 9) as $c):
        $req = $c['inspection_required_date']; $days = $req ? (int)round((strtotime($req)-time())/86400) : null; ?>
        <a class="master-card" href="/job-new?call=<?= (int)$c['id'] ?>">
          <strong><?= e($c['client_disp'] ?: $c['client_name'] ?: $c['call_code']) ?></strong>
          <span class="muted"><?= e($c['call_code']) ?> · <?= e(INSPECTION_TYPES[$c['inspection_type']] ?? '—') ?> · <?= e(lk_options_or('sbu', OPS_SBUS)[$c['sbu']] ?? '') ?></span>
          <span class="muted">Needed by <?= e($req ?: '—') ?><?php if ($days!==null): ?> · <span class="badge <?= $days<0?'RED':($days<=2?'AMBER':'GREEN') ?>"><?= $days<0?abs($days).'d overdue':$days.'d' ?></span><?php endif; ?></span>
        </a>
      <?php endforeach; ?>
    </div>
    <?php else: ?><p class="muted">Nothing pending — all calls are scheduled. 🎉</p><?php endif; ?>
    <?php endif; $secSched = ob_get_clean();

    // ---------- section: inspector availability (coordinator / manager / branch) ----------
    $secAvail = '';
    if (function_exists('can_manage_availability') && can_manage_availability()) {
      $avRows = inspector_availability(scope_offices(), $today);
      if ($avRows) {
        $av = ['AVAILABLE'=>0,'ON_JOB'=>0,'LEAVE'=>0,'OTHER'=>0];
        foreach ($avRows as $r) { $s=$r['eff_status']; if($s==='AVAILABLE')$av['AVAILABLE']++; elseif($s==='ON_JOB')$av['ON_JOB']++; elseif($s==='LEAVE')$av['LEAVE']++; else $av['OTHER']++; }
        ob_start(); ?>
        <div class="ctitle" style="margin-top:22px"><h3><?= e(TH('engineer')) ?> availability — today</h3><a href="/availability">Open board →</a></div>
        <div class="qcards">
          <a class="qcard tone-ok" href="/availability"><div class="qic">🟢</div><div class="qn"><?= (int)$av['AVAILABLE'] ?></div><div class="ql">Available / free</div></a>
          <a class="qcard tone-info" href="/availability"><div class="qic">🧭</div><div class="qn"><?= (int)$av['ON_JOB'] ?></div><div class="ql">On job today</div></a>
          <a class="qcard tone-bad" href="/availability"><div class="qic">🌴</div><div class="qn"><?= (int)$av['LEAVE'] ?></div><div class="ql">On leave</div></a>
          <a class="qcard tone-warn" href="/availability"><div class="qic">📚</div><div class="qn"><?= (int)$av['OTHER'] ?></div><div class="ql">Training / office / other</div></a>
        </div>
        <?php $secAvail = ob_get_clean();
      }
    }

    // ---------- section: reports awaiting my approval (reporting managers) ----------
    $secRepAppr = '';
    if (function_exists('jobs_awaiting_report_approval') && (can('ops.job.close') || can('idems.finalize') || can('mod.idems.edit') || is_master_of(['idems','jobs']))) {
      $ra = jobs_awaiting_report_approval(12);
      if ($ra) { ob_start(); ?>
        <h3 class="tab-sub" style="margin-top:26px;">Reports awaiting your approval <span class="muted">(<?= count($ra) ?>)</span></h3>
        <div class="card-grid">
          <?php foreach ($ra as $j): ?>
            <a class="master-card" href="/job?id=<?= (int)$j['id'] ?>">
              <strong><?= e($j['job_code']) ?></strong>
              <span class="muted"><?= e($j['inspector_name'] ?: '—') ?><?= $j['sbu'] ? ' · '.e(lk_options_or('sbu', OPS_SBUS)[$j['sbu']] ?? $j['sbu']) : '' ?></span>
              <span class="muted">Report <?= e($j['report_upload_date'] ?: '—') ?> · <span class="badge AMBER">Approve</span></span>
            </a>
          <?php endforeach; ?>
        </div>
      <?php $secRepAppr = ob_get_clean(); }
    }

    // ---------- section: Sales / CRM pipeline ----------
    $crmView = can('mod.quotes.view'); $secCrm = ''; $isExec = in_array($role, ['BUSINESS_DIRECTOR','SBU_HEAD','BRANCH_MANAGER'], true) || is_master();
    if ($crmView) {
      [$qw, $qa] = scope_clause('q.office_id', 'q.sbu');
      $qs = ops_one("SELECT
          SUM(CASE WHEN status IN ('DRAFT','PENDING_APPROVAL','APPROVED','SENT') THEN 1 ELSE 0 END) open_n,
          SUM(CASE WHEN status IN ('DRAFT','PENDING_APPROVAL','APPROVED','SENT') THEN total_amount ELSE 0 END) open_val,
          SUM(CASE WHEN status='SENT' THEN 1 ELSE 0 END) sent_n,
          SUM(CASE WHEN status='ACCEPTED' THEN total_amount ELSE 0 END) won_val,
          SUM(CASE WHEN status='ACCEPTED' THEN 1 ELSE 0 END) won_n,
          SUM(CASE WHEN status IN ('LOST','EXPIRED') THEN 1 ELSE 0 END) lost_n
          FROM quotations q WHERE is_current=1 AND $qw", $qa) ?: [];
      $fuDue = (int)ops_val("SELECT COUNT(*) FROM quote_followups f JOIN quotations q ON q.id=f.quote_id WHERE f.status='PENDING' AND f.due_date<=? AND q.status='SENT' AND $qw", array_merge([$today], $qa));
      $pendApprove = (can('crm.quote.approve') || is_master()) ? (int)ops_val("SELECT COUNT(*) FROM quote_approvals a JOIN quotations q ON q.id=a.quote_id WHERE a.status='PENDING' AND q.status='PENDING_APPROVAL' AND $qw", $qa) : 0;
      //  Won value, won count and win rate are THIS financial year's quotations, before GST — the same
      //  function as the Quotation report (owner, 9 Dec 2026, V61 item 1). The pipeline counts above stay
      //  "open now", whatever year the quote was made in.
      $qfy = crm_quote_fy_totals(current_fy());
      $qs['won_val'] = $qfy['wonVal']; $qs['won_n'] = $qfy['nWon']; $qs['lost_n'] = $qfy['nLost'];
      $winRate = $qfy['winRate'];
      // Won, but the contract number has not been raised yet. Accounts see it as
      // work to do; everyone else sees it as something outstanding on an order
      // they may already be scheduling against.
      $noContract = function_exists('quotes_awaiting_contract') ? quotes_awaiting_contract() : [];
      $canRegisterContract = can('crm.contract.register') || is_master();
      ob_start(); ?>
      <?php if ($noContract): ?>
      <div class="panel" style="border:1px solid var(--warn);margin-top:22px">
        <b><?= count($noContract) ?> won <?= e(count($noContract) === 1 ? Tl('quote') : Tlp('quote')) ?>
          <?= count($noContract) === 1 ? 'has' : 'have' ?> no contract number yet</b>
        <p class="sub" style="margin:6px 0 8px">
          <?= $canRegisterContract
              ? 'Register the ' . e(Tl('client')) . ' and the contract number so operations can quote it back to the client.'
              : 'Accounts have been notified. ' . e(THP('call')) . ' can still be raised — they will keep showing the contract number as outstanding.' ?>
        </p>
        <table class="dt">
          <thead><tr><th><?= e(TH('quote')) ?></th><th><?= e(TH('client')) ?></th><th>Won on</th><th class="num">Waiting</th><th></th></tr></thead>
          <tbody>
          <?php foreach (array_slice($noContract, 0, 8) as $nc): $wd = contract_wait_days($nc); ?>
            <tr>
              <td><a href="/quote?id=<?= (int)$nc['id'] ?>"><?= e(quote_label($nc)) ?></a></td>
              <td><?= e($nc['client_name'] ?: '—') ?></td>
              <td><?= e(fdate($nc['accepted_date'], '—')) ?></td>
              <td class="num"><?= $wd === null ? '—' : '<span class="pill ' . ($wd > 7 ? 'p-bad' : 'p-warn') . '">' . (int)$wd . 'd</span>' ?></td>
              <td class="num"><?php if ($canRegisterContract): ?><a class="btn small" href="/quote?id=<?= (int)$nc['id'] ?>#contract">Register</a><?php endif; ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
        <?php if (count($noContract) > 8): ?><p class="muted" style="margin:6px 0 0">+<?= count($noContract) - 8 ?> more.</p><?php endif; ?>
      </div>
      <?php endif; ?>
      <?php // Deals WON without a quotation, handed to Accounts, still needing a
            //  contract — the direct-win side of the same "register the contract" queue. ?>
      <?php $noContractDeals = function_exists('opps_awaiting_contract') ? opps_awaiting_contract() : []; ?>
      <?php if ($noContractDeals): ?>
      <div class="panel" style="border:1px solid var(--warn);margin-top:22px">
        <b><?= count($noContractDeals) ?> won deal<?= count($noContractDeals) === 1 ? '' : 's' ?> without a <?= e(Tl('quote')) ?>
          <?= count($noContractDeals) === 1 ? 'is' : 'are' ?> waiting for a contract</b>
        <p class="sub" style="margin:6px 0 8px">
          <?= $canRegisterContract
              ? 'Won directly / an order received without a ' . e(Tl('quote')) . '. Press Register — it is done on your own screen, no need to open the deal. Your company\'s rule for opening the contract: ' . e(function_exists('contract_rule_sentence') ? contract_rule_sentence() : 'it is then approved') . '.'
              : 'Handed to Accounts to register the contract.' ?>
        </p>
        <table class="dt">
          <thead><tr><th>Deal</th><th><?= e(TH('client')) ?></th><th class="num">Estimate</th><th></th></tr></thead>
          <tbody>
          <?php foreach (array_slice($noContractDeals, 0, 8) as $nd): ?>
            <tr>
              <td><b><?= e($nd['ref']) ?></b> <?= e($nd['name']) ?></td>
              <td><?= e($nd['partner_disp'] ?: $nd['partner_legal'] ?: $nd['partner_name'] ?: '—') ?></td>
              <td class="num"><?= (float)$nd['value'] ? e(fmoney($nd['value'])) : '—' ?></td>
              <td class="num"><?php if ($canRegisterContract): ?><a class="btn small" href="/contracts-to-register#deal-<?= (int)$nd['id'] ?>">Register</a><?php endif; ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
        <?php if (count($noContractDeals) > 8): ?><p class="muted" style="margin:6px 0 0">+<?= count($noContractDeals) - 8 ?> more.</p><?php endif; ?>
      </div>
      <?php endif; ?>
      <div class="ctitle" style="margin-top:22px"><h3>Sales pipeline</h3><a href="/quotes"><?= e(THP('quote')) ?> →</a><?php if (can('mod.crm_reports.view')): ?> <a href="/crm-reports" style="margin-left:8px">Quotation report →</a><?php endif; ?></div>
      <div class="qcards">
        <a class="qcard tone-info" href="/quotes?v=open"><div class="qic">📝</div><div class="qn"><?= (int)$qs['open_n'] ?></div><div class="ql">Open quotes</div></a>
        <a class="qcard tone-warn" href="/quotes?v=pending"><div class="qic">◷</div><div class="qn"><?= (int)$qs['sent_n'] ?></div><div class="ql">Awaiting reply</div></a>
        <?php if ($pendApprove): ?><a class="qcard tone-bad" href="/quotes?v=pending"><div class="qic">✔</div><div class="qn"><?= $pendApprove ?></div><div class="ql">Pending your approval</div></a>
        <?php elseif ($fuDue): ?><a class="qcard tone-bad" href="/quotes?v=pending"><div class="qic">✉</div><div class="qn"><?= $fuDue ?></div><div class="ql">Follow-ups due</div></a>
        <?php else: ?><a class="qcard tone-ok" href="/quotes?v=closed"><div class="qic">🏆</div><div class="qn"><?= (int)$qs['won_n'] ?></div><div class="ql">Won this FY</div></a><?php endif; ?>
        <a class="qcard tone-ok" href="/quotes?v=open"><div class="qic">💰</div><div class="qn" style="font-size:16px"><?= fmoney_short($qs['open_val']) ?></div><div class="ql">Pipeline value<?= $isExec ? ' · '.$winRate.'% quotations won (FY)' : '' ?></div></a>
      </div>
      <?php $secCrm = ob_get_clean();
    }

    // ---------- section: executive strategic board (directors / business-unit heads / branch mgr) ----------
    $secExec = '';
    if ($isExec && can('data.credit')) {
      [$ew, $ea] = scope_clause('j.executing_office_id', 'j.sbu');
      $fyCur = current_fy(); [$cf, $ct] = fy_range($fyCur);
      $nf = date('Y-m-d', strtotime($cf . ' +1 year'));           // start of next FY (half-open upper bound)
      $fyPrev = fy_of(date('Y-m-d', strtotime($cf . ' -1 day'))); [$pf, ] = fy_range($fyPrev);
      // revenue date = inspection end, else scheduled, else creation
      $rd = "COALESCE(NULLIF(j.inspection_end_date,''), NULLIF(j.scheduled_date,''), j.created_at)";
      //  Revenue = the MIS revenue (owner, 9 Dec 2026 — V61 item 3): work done in the year, billed or
      //  agreed, before GST. This used to sum the inter-office credit, which is not revenue.
      $misCur  = mis_revenue_period($cf, date('Y-m-d', strtotime($nf . ' -1 day')));
      $misPrev = mis_revenue_period($pf, date('Y-m-d', strtotime($cf . ' -1 day')));
      $revCur  = (float)$misCur['revenue'];
      $revPrev = (float)$misPrev['revenue'];
      $yoy = $revPrev > 0 ? round(($revCur - $revPrev) / $revPrev * 100) : null;
      $target = (float)(setting_get('fy_revenue_target', '') ?: 0);
      $closedFy = (int)ops_val("SELECT COUNT(*) FROM jobs j WHERE j.closed_flag=1 AND $rd>=? AND $rd<? AND $ew", array_merge([$cf, $nf], $ea));
      $topClients = [];
      foreach ($misCur['byClient'] as $cn => $cv) if ((float)$cv > 0) $topClients[] = ['client' => $cn, 'v' => (float)$cv];
      $tcMax = $topClients ? max(array_map(fn($r)=>(float)$r['v'], $topClients)) : 0;
      // The one number a director asks about an inspection business and which
      // was not on this screen: what share of the engineer-days available were
      // actually billable. Same definition as the management dashboard, from
      // the same function, so the two can never quote different figures.
      $util = function_exists('mis_utilisation')
          ? mis_utilisation($cf, date('Y-m-d', strtotime($nf . ' -1 day'))) : null;
      ob_start(); ?>
      <div class="ctitle" style="margin-top:20px"><h3>Business overview — FY <?= e($fyCur) ?></h3><a href="/reports">Insights →</a></div>
      <div class="kpi-row">
        <div class="kpi"><span class="kic">📈</span><div class="k">Work done (FY)</div><div class="v"><?= fmoney_short($revCur) ?></div><div class="d"><?php if ($yoy!==null): ?><span class="<?= $yoy>=0?'up':'down' ?>"><?= $yoy>=0?'▲':'▼' ?> <?= abs($yoy) ?>% YoY</span><?php else: ?>vs <?= fmoney_short($revPrev) ?> last FY<?php endif; ?></div></div>
        <?php if ($target>0): $prog = min(100, round($revCur/$target*100)); ?>
        <div class="kpi"><span class="kic">🎯</span><div class="k">Against target</div><div class="v"><?= $prog ?>%</div><div class="d"><?= fmoney_short($target) ?> target</div></div>
        <?php else: ?>
        <div class="kpi"><span class="kic">✅</span><div class="k">Jobs delivered (FY)</div><div class="v"><?= $closedFy ?></div><div class="d">closed this FY</div></div>
        <?php endif; ?>
        <?php if ($crmView): ?>
        <div class="kpi"><span class="kic">🏆</span><div class="k">Sales won (FY)</div><div class="v"><?= fmoney_short($qs['won_val'] ?? 0) ?></div><div class="d"><?= (int)($qs['won_n'] ?? 0) ?> quote(s) · <?= $winRate ?? 0 ?>% win rate — quotations</div></div>
        <?php endif; ?>
        <div class="kpi"><span class="kic">🗂</span><div class="k">Open jobs now</div><div class="v"><a href="/jobs?status=open"><?= $openJobs ?></a></div><div class="d"><?= $overdue ? '<span class="down">'.$overdue.' overdue</span>' : 'on track' ?></div></div>
        <?php if ($util && $util['available'] > 0): ?>
        <div class="kpi"><span class="kic">⏱</span><div class="k">Engineer utilisation (FY)</div>
          <div class="v"><a href="/mis"><?= $util['pct'] === null ? '—' : $util['pct'] . '%' ?></a></div>
          <div class="d"><?= e($util['worked']) ?> of <?= e($util['available']) ?> <?= e(Tlp('manday')) ?> billable</div></div>
        <?php endif; ?>
      </div>
      <?php if ($topClients): ?>
      <div class="panel" style="margin-top:12px">
        <div class="ctitle"><h3>Top <?= e(Tlp('client')) ?> by revenue — FY <?= e($fyCur) ?></h3><a href="/reports">All →</a></div>
        <div class="hbars">
          <?php foreach (array_slice($topClients,0,6) as $b): $w = $tcMax ? round((float)$b['v']/$tcMax*100) : 0; ?>
            <div class="hbar"><span><?= e($b['client']) ?></span><span class="track"><span class="fill" style="width:<?= $w ?>%"></span></span><span class="val"><?= fmoney_short($b['v']) ?></span></div>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endif;
      $secExec = ob_get_clean();
    }

    // ---------- role-based ordering ----------
    // B9-3 — recruitment takes part in this sequence, but its block is built
    // further down so that its queries (one of which WRITES) keep the exact
    // execution order they have always had. So the ordered page is buffered with
    // a one-off slot token where recruitment belongs FOR THIS ROLE, and the real
    // section is dropped into that slot once it exists. The token is random per
    // request, so no section's own content can ever collide with it.
    $recruitSlot = '<!--b9-recruit-' . bin2hex(random_bytes(8)) . '-->';
    ob_start();
    echo $secKpi;
    // B9-2 — the RANKED next actions, then the unranked counts. The dashboard
    // used to show only the counts, while the ranked strip sat on the area homes
    // and the full ranked queue on /my-work. Same engine, better placement: this
    // renders dashboard_glance() (action_centre) and re-ranks nothing.
    $glanceWantMgmt = false;
    include __DIR__ . '/ops/_glance_strip.php';
    // What is waiting on ME right now — shown just below the KPI cards, whatever
    // the role (quotes/contracts/vouchers to approve, reports to vet/approve, …).
    if (function_exists('cc_card')) echo cc_card();   // owner, 6 Dec 2026: a call I am on was cancelled / held / resumed
    if (function_exists('ops_render_pending_tasks')) echo ops_render_pending_tasks();
    echo $secCompliance;
    echo $secAttention;
    if ($isExec)          { echo $secExec; echo $secCrm; echo $secMoney; echo $secCharts; echo $secAvail; echo $recruitSlot; echo $secRepAppr; echo $secQuick; echo $secSched; }
    elseif (in_array($role, ['BUSINESS_DEV_MANAGER','KEY_ACCOUNTS_MANAGER','MARKETING_MANAGER','MARKETING_EXECUTIVE'], true))
                          { echo $secCrm; echo $secQuick; echo $secMoney; echo $secCharts; echo $recruitSlot; }
    elseif ($moneyFirst)  { echo $secMoney; echo $secCharts; echo $secSched; echo $secAvail; echo $recruitSlot; echo $secRepAppr; echo $secQuick; echo $secCrm; }
    elseif ($schedFirst)  { echo $secQuick; echo $secSched; echo $secAvail; echo $recruitSlot; echo $secRepAppr; echo $secMoney; echo $secCharts; echo $secCrm; }
    else                  { echo $secAvail; echo $recruitSlot; echo $secRepAppr; echo $secMoney; echo $secCharts; echo $secCrm; echo $secQuick; echo $secSched; }
  ?>
  <?php
    // B9-3 — recruitment & workforce (placement fees, open manpower
    // requisitions, agency renewals) used to be echoed AFTER the role-based
    // ordering, so it came last for every role — including the people who
    // run hiring. It is now captured like every other section and takes part
    // in the SAME ordering sequence: no second sort, no numeric priorities,
    // no universal "recruitment first" rule, and its queries still run in
    // exactly the order they did before (this only defers the OUTPUT).
    ob_start();
  ?>
  <?php
    // Recruitment belongs to people who actually run hiring — gate on the hiring
    // module, not on a coarse "is management" flag, so a sales role (BDM/KAM)
    // never sees manpower requisitions, placement fees or agency renewals.
    // M6 — confirm_lapsed_placement_fees() WRITES, and this runs before the route
    // gate, so a master in a company without People & hiring was both changing and
    // reading HR data. is_master_of() keeps master authority where the module was
    // actually bought (the M5 rule), and withdraws it where it was not.
    $deskAdmin = can('mod.hiring.view') || is_master_of('hiring');
    if ($deskAdmin) confirm_lapsed_placement_fees(); // flip provisional→confirmed once guarantees lapse
    $pf = $deskAdmin ? placement_fee_summary(30) : null;
    if ($pf && ($pf['prov_n'] || $pf['conf_n'])): ?>
    <h3 class="tab-sub" style="margin-top:26px;">Recruitment placement fees</h3>
    <div class="kpi-row" style="grid-template-columns:repeat(2,1fr)">
      <div class="kpi"><span class="kic">⏳</span><div class="k">Provisional (within guarantee)</div><div class="v"><?= fmoney_short($pf['prov_amt']) ?></div><div class="d"><?= (int)$pf['prov_n'] ?> hire(s)<?= $pf['lapsing'] ? ' · '.(int)$pf['lapsing'].' lapsing ≤30d' : '' ?></div></div>
      <div class="kpi"><span class="kic">✅</span><div class="k">Confirmed (payable)</div><div class="v"><?= fmoney_short($pf['conf_amt']) ?></div><div class="d"><?= (int)$pf['conf_n'] ?> past guarantee</div></div>
    </div>
  <?php endif; ?>
  <?php
    // Scope the open-requisitions tile to the viewer's offices/business units,
    // consistent with the main /requisitions list (no cross-branch leak).
    [$reqScopeW, $reqScopeA] = function_exists('scope_clause') ? scope_clause('office_id', 'sbu') : ['1=1', []];
    $openReqs = $deskAdmin ? ops_all("SELECT id, req_code, designation, req_type, project_site, status FROM requisitions WHERE $reqScopeW AND status IN ('OPEN','PROPOSED','OFFERED') ORDER BY id DESC", $reqScopeA) : [];
    if ($openReqs): ?>
    <h3 class="tab-sub" style="margin-top:26px;">Open manpower requisitions <span class="muted">(<?= count($openReqs) ?>)</span></h3>
    <div class="card-grid">
      <?php foreach (array_slice($openReqs, 0, 9) as $rq): ?>
        <a class="master-card" href="/requisition?id=<?= (int)$rq['id'] ?>">
          <strong><?= e($rq['req_code']) ?> · <?= e(DESIGNATIONS[$rq['designation']] ?? $rq['designation']) ?></strong>
          <span class="muted"><?= $rq['req_type']==='REPLACEMENT'?'Replacement':'New' ?><?= $rq['project_site'] ? ' · '.e($rq['project_site']) : '' ?></span>
          <span class="muted"><span class="badge AMBER"><?= e(lk_options_or('requisition_status', REQ_STATUS)[$rq['status']] ?? $rq['status']) ?></span></span>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
  <?php $agRenew = $deskAdmin ? agencies_renewing(30) : [];
    if ($agRenew): ?>
    <h3 class="tab-sub" style="margin-top:26px;">Agency contracts renewing soon <span class="muted">(<?= count($agRenew) ?>)</span></h3>
    <div class="card-grid">
      <?php foreach ($agRenew as $a): $dl = (int)$a['days_left']; ?>
        <a class="master-card" href="/m/agencies/edit?id=<?= (int)$a['id'] ?>">
          <strong><?= e($a['name']) ?></strong>
          <span class="muted"><?= e(lk_options_or('agency_type', AGENCY_TYPES)[$a['agency_type']] ?? '') ?><?= $a['contract_number'] ? ' · '.e($a['contract_number']) : '' ?></span>
          <span class="muted">Renewal <?= e($a['contract_end']) ?> · <span class="badge <?= $dl<0?'RED':($dl<=15?'AMBER':'GREEN') ?>"><?= $dl<0 ? abs($dl).'d overdue' : $dl.'d left' ?></span></span>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
  <?php $secRecruit = ob_get_clean();
    // The ordered page was buffered above with a placeholder where recruitment
    // belongs for this role; drop the section in and emit the page.
    echo str_replace($recruitSlot, $secRecruit, ob_get_clean());
  ?>
<?php endif; ?>

<style>
  .home-hero{margin:6px 0 4px;display:flex;justify-content:space-between;align-items:flex-start;gap:16px}
  .home-hero h1{font-size:26px;margin:0 0 3px}
  .scope-tag{font-size:12px;font-weight:700;color:var(--brand);background:color-mix(in srgb,var(--brand) 10%,transparent);padding:6px 12px;border-radius:20px;white-space:nowrap}
</style>
