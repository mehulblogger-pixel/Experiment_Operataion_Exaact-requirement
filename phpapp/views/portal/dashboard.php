<?php
// V73 (owner, 11 Dec 2026) — the client overview in the owner's mockup layout, in the same visual
// language as the staff Sales and Operations screens. LAYOUT ONLY: every figure below is the one the
// page already showed (portal_dashboard(), the shared KPI board, the action centre, the activity
// spine) and every block keeps its own pcan() rule. Nothing new is counted and nothing is invented —
// there is no period picker because no figure here is filtered by period.
$__h = (int)date('G');
$__greet = $__h < 12 ? 'Good morning' : ($__h < 17 ? 'Good afternoon' : 'Good evening');
$__pu = function_exists('portal_user') ? portal_user() : null;
$__first = $__pu ? trim(strtok((string)($__pu['name'] ?: portal_client_name()), ' ')) : portal_client_name();
$__role = ($__pu && function_exists('connect_client_dash_role')) ? connect_client_dash_role($__pu) : 'admin';
$__roleLabel = ['technical' => 'Technical Manager', 'project' => 'Project Manager', 'commercial' => 'Commercial',
                'site' => 'Site', 'admin' => 'Administrator'][$__role] ?? 'Administrator';

// The KPI board, minus any tile whose register this person may not open: a money tile in front of
// someone not allowed to see invoices is the leak, not the invoice screen. The chips under the board
// repeated the tiles word for word, so they are left out here (the board engine is unchanged).
$__tileNeeds = ['inspections' => 'calls', 'revenue' => 'invoices', 'concerns' => 'complaint', 'reports' => 'reports'];
if (!empty($kpi['tiles'])) {
    $kpi['tiles'] = array_values(array_filter($kpi['tiles'], fn($t) => !isset($__tileNeeds[$t['key'] ?? '']) || pcan($__tileNeeds[$t['key']])));
    $kpi['actions'] = [];
}

// Recent activity — the client's own issued reports and invoices (connect_client_dash_acts already
// limits it to this client); a report line only for someone who may open reports, an invoice line
// only for someone who may open invoices.
$__acts = [];
try {
    if (function_exists('connect_client_dash_acts'))
        foreach (connect_client_dash_acts(portal_partner_id(), 12) as $a) {
            $k = strtoupper((string)($a['entity_kind'] ?? ''));
            if (($k === 'REPORT' && pcan('reports')) || ($k === 'INVOICE' && pcan('invoices'))) $__acts[] = $a;
            if (count($__acts) >= 5) break;
        }
} catch (Throwable $e) { $__acts = []; }

$__overdue = pcan('invoices') && (int)$d['overdue'] > 0;
$__resTone = ['ACCEPTED' => 'ok', 'ACCEPTED_COND' => 'warn', 'REJECTED' => 'bad', 'HOLD' => 'warn', 'NA' => 'mut'];
$__stTone = ['Completed' => 'ok', 'Cancelled' => 'mut', 'With our coordinators' => 'warn', 'Engineer assigned' => 'info'];
?>
<style>
  .pov-head{display:flex;flex-wrap:wrap;align-items:flex-end;justify-content:space-between;gap:10px 18px;margin:2px 0 16px}
  .pov-head h2{margin:0;font-size:clamp(21px,2.6vw,27px);letter-spacing:-.02em;text-wrap:balance}
  .pov-head p{margin:3px 0 0;color:var(--muted);font-size:14px}
  .pov-live{display:inline-flex;align-items:center;gap:7px;background:var(--card);border:1px solid var(--line);border-radius:20px;
    padding:6px 12px;font-size:12.5px;color:var(--muted);font-weight:600;white-space:nowrap}
  .pov-live i{width:8px;height:8px;border-radius:50%;background:var(--ok);display:inline-block}
  .pov .kpi-row{margin:0 0 18px}
  .pov-row{display:grid;gap:16px;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));margin:0 0 18px;align-items:stretch}
  .pov-card{background:var(--card);border:1px solid var(--line);border-radius:14px;padding:16px 18px;min-width:0;
    box-shadow:0 1px 2px rgba(16,24,40,.04)}
  .pov-card h3{display:flex;align-items:center;gap:9px;margin:0 0 12px;font-size:16px;letter-spacing:-.01em}
  .pov-card h3 .ic{font-size:17px;line-height:1}
  .pov-card h3 .more{margin-left:auto;font-size:13px;font-weight:600}
  .pov-wait{border-left:5px solid var(--bad)}
  .pov-act{display:flex;align-items:center;gap:12px;padding:11px 12px;border:1px solid var(--line);border-radius:11px;margin:0 0 8px;
    text-decoration:none;color:var(--ink);background:var(--card);min-height:44px}
  .pov-act:hover{border-color:var(--brand);text-decoration:none}
  .pov-act .ic{font-size:19px;line-height:1}
  .pov-act b{display:block;color:var(--bad);font-size:14.5px}
  .pov-act small{display:block;color:var(--muted);font-size:12.5px;margin-top:1px}
  .pov-act .go{margin-left:auto;color:var(--muted);font-size:18px}
  .pov-act.overdue{background:color-mix(in srgb,var(--bad) 6%,var(--card));border-color:color-mix(in srgb,var(--bad) 30%,var(--line))}
  .pov-act.overdue .go{font-size:12.5px;font-weight:700;color:var(--brand-ink);border:1px solid var(--line);border-radius:8px;padding:5px 9px;background:var(--card)}
  .pov-clear{color:var(--muted);font-size:14px;margin:4px 0}
  .pov-pool{background:linear-gradient(135deg,#0f6e6b,#0a4f4d);color:#fff;border:0}
  .pov-pool h3{color:#fff}
  .pov-pool p{color:#d6ecea;font-size:13.5px;margin:0 0 14px;line-height:1.5}
  .pov-pool .btns{display:flex;gap:10px;flex-wrap:wrap}
  .pov-pool a{display:inline-flex;align-items:center;gap:6px;min-height:42px;font-weight:700;border-radius:10px;padding:0 15px;text-decoration:none;font-size:14px}
  .pov-pool a.w{background:#fff;color:#0a4f4d}
  .pov-pool a.o{background:rgba(255,255,255,.14);color:#fff;border:1px solid rgba(255,255,255,.5)}
  .pov-tl{list-style:none;margin:0;padding:0}
  .pov-tl li{position:relative;padding:0 0 11px 18px;font-size:13.5px;line-height:1.4}
  .pov-tl li::before{content:"";position:absolute;left:2px;top:6px;width:8px;height:8px;border-radius:50%;background:var(--brand)}
  .pov-tl li::after{content:"";position:absolute;left:5.5px;top:16px;bottom:0;width:1px;background:var(--line)}
  .pov-tl li:last-child::after{display:none}
  .pov-tl small{display:block;color:var(--muted);font-size:12px;margin-top:2px}
  .pov-sum{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:0}
  .pov-sum a{display:flex;align-items:center;gap:12px;padding:6px 16px;text-decoration:none;color:var(--ink);border-left:1px solid var(--line);min-height:52px}
  .pov-sum a:first-child{border-left:0;padding-left:2px}
  .pov-sum a:hover{text-decoration:none}
  .pov-sum a:hover b{color:var(--brand-ink)}
  .pov-sum .ic{font-size:22px;line-height:1}
  .pov-sum b{display:block;font-size:22px;letter-spacing:-.02em;font-variant-numeric:tabular-nums}
  .pov-sum span.l{display:block;color:var(--muted);font-size:12.5px}
  .pov-two{display:grid;gap:16px;grid-template-columns:repeat(auto-fit,minmax(420px,1fr));margin:0 0 8px}
  .pov-two .ptable{margin:0}
  .pov-two .ptable td{vertical-align:middle}
  .pov .pill{display:inline-block;padding:3px 10px;border-radius:20px;font-size:12px;font-weight:700;white-space:nowrap}
  .pov .pill.p-ok{background:color-mix(in srgb,var(--ok) 14%,transparent);color:var(--ok)}
  .pov .pill.p-warn{background:color-mix(in srgb,var(--warn) 14%,transparent);color:var(--warn)}
  .pov .pill.p-bad{background:color-mix(in srgb,var(--bad) 14%,transparent);color:var(--bad)}
  .pov .pill.p-info{background:color-mix(in srgb,var(--info) 14%,transparent);color:var(--info)}
  .pov .pill.p-mut{background:var(--soft);color:var(--muted)}
  .pov .ccd{margin:0 0 18px}
  /* one or two hiring tiles keep a tile's width — never one bar across the page (laptop tile rule) */
  .pov .ccd-tiles{grid-template-columns:repeat(auto-fill,minmax(200px,1fr))}
  .pov-two .ptable td:first-child{white-space:nowrap}
  @media(max-width:820px){
    .pov-sum{grid-template-columns:repeat(2,1fr);gap:8px 0}
    .pov-sum a{border-left:0;padding:6px 4px}
    .pov-two{grid-template-columns:1fr}
  }
  @media(max-width:520px){
    .pov-two .ptable .opt{display:none}
    .pov .kpi .v{font-size:27px}   /* "₹28.32 L" fits a half-width phone tile without "…" */
  }
</style>

<div class="pov">
<div class="pov-head">
  <div>
    <h2><?= e($__greet) ?>, <?= e($__first) ?></h2>
    <p><?= e($__roleLabel) ?> overview · everything <?= e(app_name()) ?> is doing for <?= e(portal_client_name()) ?>.
      Reports appear here the moment they are issued.</p>
  </div>
  <span class="pov-live" title="Every figure is counted from the records each time this page opens"><i aria-hidden="true"></i>Live · <?= e(fdate(date('Y-m-d'))) ?> <?= e(date('H:i')) ?></span>
</div>

<?php // Shared KPI board — the SAME engine and the SAME colour-headed cards as the staff screens,
      // scoped to this client. Reuses financial_rollup / complaints / report_docs / jobs, so there is
      // no duplicate metric code. ?>
<?php if (!empty($kpi['tiles']) && function_exists('connect_kpi_render')) connect_kpi_render($kpi); ?>

<div class="pov-row">
  <section class="pov-card pov-wait" aria-labelledby="pov-wait-h">
    <h3 id="pov-wait-h"><span class="ic" aria-hidden="true">🎯</span>Awaiting your action</h3>
    <?php foreach ($d['actions'] as $a): ?>
      <?php /* .pov-act clears 44px: this is the one block a client is meant to act on. */ ?>
      <a class="pov-act" href="<?= e($a['url']) ?>"><span class="ic" aria-hidden="true">📄</span>
        <span><b><?= e($a['label']) ?></b><small>Open it, read it and record your decision.</small></span><span class="go" aria-hidden="true">›</span></a>
    <?php endforeach; ?>
    <?php if ($__overdue): ?>
      <a class="pov-act overdue" href="/portal/invoices"><span class="ic" aria-hidden="true">⚠️</span>
        <span><b><?= (int)$d['overdue'] ?> invoice<?= (int)$d['overdue'] > 1 ? 's' : '' ?> past the due date</b>
        <small>If one is in query with us, tell us<?php if (pcan('request')): ?> on the request form<?php endif; ?> and we will look at it.</small></span>
        <span class="go">View invoices</span></a>
    <?php endif; ?>
    <?php if (!$d['actions'] && !$__overdue): ?>
      <p class="pov-clear">✓ Nothing is waiting for you. We will show it here the moment something is.</p>
    <?php endif; ?>
  </section>

  <?php if (!empty($canHire)): ?>
  <section class="pov-card pov-pool" aria-labelledby="pov-pool-h">
    <h3 id="pov-pool-h"><span class="ic" aria-hidden="true">🧑‍🏭</span>Technical manpower pool</h3>
    <p>Search the professional pool or post a requirement — inspectors, welders, NDT, engineers.</p>
    <div class="btns">
      <a class="w" href="/portal/find">🔍 Search the pool</a>
      <a class="o" href="/portal/hire">➕ Post a requirement</a>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($__acts): ?>
  <section class="pov-card" aria-labelledby="pov-tl-h">
    <h3 id="pov-tl-h"><span class="ic" aria-hidden="true">🕘</span>Recent activity</h3>
    <ul class="pov-tl">
      <?php foreach ($__acts as $a): ?>
        <li><?= e($a['subject']) ?><small><?= e(fdate(substr((string)$a['occurred_at'], 0, 10))) ?></small></li>
      <?php endforeach; ?>
    </ul>
  </section>
  <?php endif; ?>
</div>

<?php // The four register figures, each shown only to somebody who may open that register — and
      // each one opens it. ?>
<?php if (pcan('calls') || pcan('reports') || pcan('invoices') || pcan('request')): ?>
<section class="pov-card" style="margin:0 0 18px" aria-labelledby="pov-sum-h">
  <h3 id="pov-sum-h"><span class="ic" aria-hidden="true">📊</span>Operational summary</h3>
  <div class="pov-sum">
    <?php if (pcan('calls')): ?>
    <a href="/portal/calls"><span class="ic" aria-hidden="true">📅</span><span><b><?= (int)$d['open_calls'] ?></b><span class="l"><?= e(Tlp('call')) ?> still open</span></span></a>
    <?php endif; ?>
    <?php if (pcan('reports')): ?>
    <a href="/portal/reports"><span class="ic" aria-hidden="true">📄</span><span><b><?= (int)$d['reports'] ?></b><span class="l">reports issued to you</span></span></a>
    <?php endif; ?>
    <?php if (pcan('invoices')): ?>
    <a href="/portal/invoices"><span class="ic" aria-hidden="true">🧾</span><span><b><?= e(fmoney_short($d['outstanding'])) ?></b><span class="l">invoiced and not yet settled</span></span></a>
    <?php endif; ?>
    <?php if (pcan('request')): ?>
    <a href="/portal/request"><span class="ic" aria-hidden="true">📝</span><span><b><?= (int)$d['requests_open'] ?></b><span class="l">requests awaiting our reply</span></span></a>
    <?php endif; ?>
  </div>
</section>
<?php endif; ?>

<?php // Role-based client dashboard tiles (live-computed, scoped to this client) — the hiring side.
      // Its activity feed is the card above, and "Reports Issued" is already in the summary.
      if (function_exists('connect_client_dash_render') && pcan('market.post') && $__pu)
          connect_client_dash_render(portal_partner_id(), $__pu, false, pcan('reports') ? ['Reports Issued'] : []); ?>

<div class="pov-two">
<?php if (pcan('reports')): ?>
<section class="pov-card" aria-labelledby="pov-rep-h">
  <h3 id="pov-rep-h"><span class="ic" aria-hidden="true">📄</span>Latest reports<?php if ($d['recent']): ?><a class="more" href="/portal/reports">View all →</a><?php endif; ?></h3>
  <?php if (!$d['recent']): ?>
    <p class="pempty">Nothing issued yet. When a report is finished and signed off, it appears here.</p>
  <?php else: ?>
  <div class="pscroll"><table class="ptable">
    <thead><tr><th>Report</th><th class="opt">Title</th><th>Result</th><th>Issued</th></tr></thead>
    <tbody>
    <?php foreach ($d['recent'] as $r): $res = (string)$r['result']; ?>
      <tr>
        <td><a href="/portal/report?id=<?= (int)$r['id'] ?>"><b><?= e($r['irn']) ?></b></a></td>
        <td class="opt"><?= e($r['title'] ?: '—') ?></td>
        <td><?php if ($res !== ''): ?><span class="pill p-<?= e($__resTone[$res] ?? 'mut') ?>"><?= e(lk_options_or('inspection_result', IDEMS_RESULTS)[$res] ?? $res) ?></span><?php else: ?>—<?php endif; ?></td>
        <td style="white-space:nowrap"><?= e(fdate(substr((string)($r['finalized_at'] ?: $r['issue_date']), 0, 10))) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php if (pcan('calls')): ?>
<section class="pov-card" aria-labelledby="pov-calls-h">
  <h3 id="pov-calls-h"><span class="ic" aria-hidden="true">📅</span>Open <?= e(Tlp('call')) ?><?php if ($d['upcoming']): ?><a class="more" href="/portal/calls">View all →</a><?php endif; ?></h3>
  <?php if (!$d['upcoming']): ?>
    <p class="pempty">Nothing open.<?php if (pcan('request')): ?>
      <a href="/portal/request">Ask us for an inspection</a> when you need one.<?php endif; ?></p>
  <?php else: ?>
  <div class="pscroll"><table class="ptable">
    <thead><tr><th>Reference</th><th>Required by</th><th>Where it has got to</th></tr></thead>
    <tbody>
    <?php foreach ($d['upcoming'] as $c): $st = portal_call_state($c); ?>
      <tr>
        <td><a href="/portal/call?id=<?= (int)$c['id'] ?>"><b><?= e($c['call_code']) ?></b></a></td>
        <td style="white-space:nowrap"><?= e(fdate($c['inspection_required_date'])) ?></td>
        <td><span class="pill p-<?= e($__stTone[$st] ?? 'mut') ?>"><?= e($st) ?></span></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
<?php endif; ?>
</div>
</div>
