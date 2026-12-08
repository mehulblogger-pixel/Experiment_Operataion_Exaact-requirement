<?= function_exists('chain_strip') ? chain_strip('CALL', (int)$call['id'], 'CALL', (int)$call['id']) : '' ?>
<?php
  // ==========================================================================
  //  Release 2 — the call page as drawn (owner, 29 Nov 2026: "OK, go ahead and
  //  build release 2 as drawn"). Four parts instead of up to ten full-width
  //  boxes; nothing is deleted, every function moved:
  //    1  one header card — number, status, client, offices, dates, buttons
  //       (Open in Outlook and Delete under "More")
  //    2  one next-step line (.nowband) — the old status band + Order playbook,
  //       read from the playbook's own steps (tosrm_call_playbook())
  //    3  one "Sold under" card — contract · quotation · PO, each with its Link;
  //       replaces "No quotation is linked", "Link this call…", "Contract number
  //       not available" and the contract-cover warning (its exception request
  //       is kept, inside the contract box)
  //    4  numbered tabs; Communication has its own tab; "Status & questions"
  //       (the operations service request) shows for a client with client-portal
  //       access (call_status_tab_shown())
  // ==========================================================================
  //  OK-07 (owner, 29 Nov 2026): only the office that raised the call edits it.
  $canEditCall = is_coordinator_level() && (!function_exists('call_edit_scope_allows') || call_edit_scope_allows($call));
  // Who may see commercial figures on this call. Credit follows data.credit,
  // revenue (billable value) follows data.revenue/admin, cost/profit follows the
  // profitability/salary permission. Operational staff without these see neither.
  $seeRev    = function_exists('can_see_revenue') ? can_see_revenue() : (can('data.revenue') || is_admin_level());
  $seeCredit = can('data.credit') || is_master();
  $seeCost   = can('data.profitability') || (function_exists('can_see_salary') && can_see_salary()) || is_master();
  // "Open in Outlook" — mailto to the executing branch's coordinator (+ manager if ticked).
  $mailTo = $call['coordinator_email'] ?? '';
  $mailCc = (!empty($call['notify_manager']) && !empty($call['manager_email'])) ? $call['manager_email'] : '';
  $clientNm = $call['client_disp'] ?: $call['client_name'];
  $subj = rawurlencode(TH('call') . " {$call['call_code']} — {$clientNm}");
  $bodyLines = "Call: {$call['call_code']}\nClient: {$clientNm}\nVendor/Site: " . ($call['vendor_name'] ?: '-') .
    "\n" . T("sbu") . ": " . (OPS_SBUS[$call['sbu']] ?? $call['sbu']) . "\nActivity: " . ($call['activity_id'] ? lk_value_path($call['activity_id']) : '-') .
    "\nClient required date: " . ($call['inspection_required_date'] ?: '-') .
    ($seeCredit ? "\nCredit to executing branch: " . fmoney($call['expected_credit']) : '') .
    "\n\n(Attach the original client inspection-request email before sending.)";
  $mailBody = rawurlencode($bodyLines);
  $mailtoHref = 'mailto:' . rawurlencode($mailTo) . '?' . ($mailCc ? 'cc=' . rawurlencode($mailCc) . '&' : '') . 'subject=' . $subj . '&body=' . $mailBody;

  $jobsN = count($jobs);
  $canAlloc = function_exists('call_can_allocate') ? call_can_allocate($call) : is_coordinator_level();
  $callClosed = strtoupper((string)($call['status'] ?? '')) === 'CLOSED';
  // A contracting-office coordinator sees the call but cannot allocate it — the
  // executing office does that. Said in the next-step line, not by hiding things.
  $contractOnly = (function_exists('job_allocate_role_can') ? job_allocate_role_can() : is_coordinator_level()) && !$canAlloc;
  $execName = $contractOnly ? ops_val("SELECT name FROM offices WHERE id=?", [call_exec_office($call)]) : '';
  $coordWho = function_exists('call_coordinator_name') ? call_coordinator_name($call) : '';
  $cLc = function_exists('call_status_label') ? call_status_label($call) : ['label' => $call['status'], 'tone' => 'p-mut'];
  $sbuLabel = lk_options_or('sbu', OPS_SBUS)[$call['sbu']] ?? '';
  $statusTab = function_exists('call_status_tab_shown') ? call_status_tab_shown($call) : true;
  $playbook = function_exists('tosrm_call_playbook') ? tosrm_call_playbook($call) : null;

  // ---- Sold under: the contract, its quotation and the PO -------------------
  $cno   = trim((string)($call['contract_number'] ?? ''));
  $ctRow = $cno !== '' ? (ops_one("SELECT * FROM partner_contracts WHERE contract_number=? AND (partner_id=? OR partner_id IS NULL OR partner_id=0) ORDER BY id DESC LIMIT 1", [$cno, (int)($call['client_id'] ?? 0)])
                        ?: ops_one("SELECT * FROM partner_contracts WHERE contract_number=? ORDER BY id DESC LIMIT 1", [$cno])) : null;
  $cqid  = (int)($call['quotation_id'] ?? 0);
  $qRow  = $cqid ? ops_one("SELECT id, quote_no, rev, status FROM quotations WHERE id=?", [$cqid]) : null;
  $poRow = (int)($call['po_id'] ?? 0) ? ops_one("SELECT id, po_number FROM partner_purchase_orders WHERE id=?", [(int)$call['po_id']]) : null;
  $poLine = ($poRow && (int)($call['po_line_item_id'] ?? 0)) ? ops_one("SELECT description FROM po_line_items WHERE id=?", [(int)$call['po_line_item_id']]) : null;
  // Contract cover (dates and quantity) — before the coordinator tries to allocate.
  $cgate = ($cqid && function_exists('contract_gate')) ? contract_gate($cqid, $call) : null;   // K — its own contract (a group company's)
  $cinfo = $cgate['info'] ?? (($ctRow && function_exists('contract_state_row')) ? contract_state_row($ctRow) : null);
  $fmtq  = fn($n) => rtrim(rtrim(nf((float)$n, 2), '0'), '.');
  $cgap  = function_exists('call_contract_gap') ? call_contract_gap($call) : null;
  $lc    = $linkCands ?? [];
  $canLink = !empty($canLinkCommercial) && empty($lc['billed']);
?>

<?php // ---- 1 · the header card ------------------------------------------------ ?>
<div class="cd-head">
  <div class="cd-id">
    <h1><?= e(T_DETAIL('call', $call['call_code'])) ?> <span class="pill <?= e($cLc['tone']) ?>"><?= e($cLc['label']) ?></span>
      <?php $prio = strtoupper(trim((string)($call['priority'] ?? ''))); if ($prio !== '' && $prio !== 'NORMAL'): ?><span class="pill p-warn"><?= e(ucfirst(strtolower($prio))) ?></span><?php endif; ?></h1>
    <div class="cd-meta">
      <span><b><?= e($clientNm ?: 'No client') ?></b></span>
      <?php if ($sbuLabel !== ''): ?><span><?= e($sbuLabel) ?></span><?php endif; ?>
      <span title="Contracting <?= e(Tl('office')) ?> → executing <?= e(Tl('office')) ?>"><?= e($call['ibo_name'] ?: '—') ?> → <?= e($call['exec_name'] ?: ($call['ibo_name'] ?: '—')) ?></span>
      <span>Received <b><?= e($call['call_received_date'] ? fdate($call['call_received_date']) : '—') ?></b></span>
      <span><?= e(TH('client')) ?> needs <b><?= e($call['inspection_required_date'] ? fdate($call['inspection_required_date']) : '—') ?></b></span>
      <?php if ($coordWho !== ''): ?><span>👤 On <b><?= e($coordWho) ?></b>’s desk</span><?php endif; ?>
    </div>
  </div>
  <div class="cd-acts">
    <?php if (is_coordinator_level()): ?>
      <?php if ($canAlloc && !$callClosed): ?>
        <a class="btn fab-new" href="/job-new?call=<?= (int)$call['id'] ?>">+ Allocate <?= $jobsN ? 'another ' : '' ?><?= e(Tl('job')) ?></a>
      <?php endif; ?>
      <?php if ($canEditCall): ?><a class="btn secondary" href="/call-edit?id=<?= (int)$call['id'] ?>">Edit call</a><?php endif; ?>
      <?php //  Owner, 6 Dec 2026 (decision I) — a new call filled from this one; the right to raise a call. ?>
      <?php //  Owner, 8 Dec 2026 (N-15): only the contracting office copies its calls; the executing office uses "Ask to …".
      if ((can('ops.call.create') || is_master()) && (is_master() || !function_exists('call_edit_scope_allows') || call_edit_scope_allows($call))): ?><a class="btn secondary" href="/call-new?copy=<?= (int)$call['id'] ?>" title="Opens a new <?= e(Tl('call')) ?> filled from this one — type the new dates">Copy this <?= e(Tl('call')) ?></a><?php endif; ?>
      <?php if (can('mod.idems.edit') || is_master_of('idems')): ?><a class="btn secondary" href="/document-new?call=<?= (int)$call['id'] ?>" title="Create an inspection report — all known details are filled in">📑 New report</a><?php endif; ?>
    <?php endif; ?>
    <?php $canDel = false; /* owner, 6 Dec 2026: no Delete — Cancel · Hold below */ if ($mailTo): ?>
      <details class="cd-more"><summary class="btn secondary">⋯ More</summary>
        <div class="cd-menu">
          <?php if ($mailTo): ?><a href="<?= e($mailtoHref) ?>">✉️ Open in Outlook</a><?php endif; ?>
        </div></details>
    <?php endif; ?>
  </div>
</div>

<?php // ---- 2 · the next step (the playbook's own four steps, one line) ---------- ?>
<div class="nowband cd-next">
  <?php
    $steps = $playbook['steps'] ?? [];
    $short = ['details' => 'Details', 'allocate' => 'Allocate', 'schedule' => 'Visit dates', 'close' => 'Close'];
    $now = null; foreach ($steps as $s) if (in_array($s['state'] ?? '', ['now', 'blocked'], true)) { $now = $s; break; }
    $allDone = !empty($playbook['closed']);
  ?>
  <?php if ($steps): ?>
  <div class="cd-dots" aria-label="Where this <?= e(Tl('call')) ?> stands">
    <?php foreach ($steps as $i => $s): $st = !empty($s['done']) ? 'done' : (($now && $now['key'] === $s['key']) ? 'now' : ''); ?>
      <?php if ($i): ?><span class="cd-ln<?= !empty($s['done']) || $st === 'now' ? ' on' : '' ?>"></span><?php endif; ?>
      <span class="cd-d <?= $st ?>"><span class="cd-c"><?= !empty($s['done']) ? '✓' : ($i + 1) ?></span><?= e($short[$s['key']] ?? $s['label']) ?></span>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
  <div class="cd-txt">
    <?php if ($allDone): ?>
      <span class="step">Done — the work is finished.</span> <span class="next">Every <?= e(Tl('job')) ?> on this order is carried out and closed.</span>
    <?php elseif ($now && $now['key'] === 'details'): ?>
      <span class="step">Next: complete the order details.</span> <span class="next"><?= e($now['line']) ?></span>
    <?php elseif ($now && $now['key'] === 'allocate'): ?>
      <span class="step">Next: allocate a <?= e(Tl('job')) ?>.</span>
      <span class="next"><?= $contractOnly ? 'Carried out by ' . e($execName ?: 'another ' . Tl('office')) . ' — allocating the ' . e(Tl('engineer')) . ' is their responsibility; you can track it here.' : 'No ' . e(Tl('engineer')) . ' has this work yet.' ?></span>
    <?php elseif ($now && $now['key'] === 'schedule'): ?>
      <span class="step">Next: set the visit dates.</span> <span class="next"><?= e($now['line']) ?></span>
    <?php else: ?>
      <span class="step">Work is under way.</span> <span class="next">Each visit is tracked on the <?= e(Tlp('job')) ?> tab; this closes once every <?= e(Tl('job')) ?> is done.</span>
    <?php endif; ?>
  </div>
  <div class="cta">
    <?php if (!$allDone && $now && $now['key'] === 'allocate' && $canAlloc): ?>
      <a class="btn small" href="/job-new?call=<?= (int)$call['id'] ?>">Allocate a <?= e(Tl('job')) ?> →</a>
    <?php elseif (!$allDone && $now && $now['key'] === 'details' && $canEditCall): ?>
      <a class="btn small" href="/call-edit?id=<?= (int)$call['id'] ?>">Complete the details →</a>
    <?php elseif (!$allDone && $jobsN): ?>
      <a class="btn small secondary" href="#call=<?= e(strtolower(preg_replace('/[^a-z0-9]+/i', '-', Tlp('job')))) ?>" data-cd-tab="<?= e(ucfirst(Tlp('job'))) ?>">Open the <?= e(Tlp('job')) ?></a>
    <?php endif; ?>
  </div>
</div>

<?php // ---- 3 · sold under: contract · quotation · PO --------------------------- ?>
<div class="cd-sold">
  <div class="cd-sold-h">Sold under</div>
  <div class="cd-sold-g">
    <?php // -- Contract -- ?>
    <div class="cd-cell">
      <span class="cd-lab">Contract</span>
      <?php if ($cno !== ''): ?>
        <span class="cd-val"><?= $ctRow ? '<a href="/contract?id=' . (int)$ctRow['id'] . '">' . e($cno) . '</a>' : e($cno) ?></span>
        <span class="cd-sub">
          <?php if ($cinfo && ($cinfo['end_date'] ?? '') !== ''): ?>valid to <?= e(fdate($cinfo['end_date'])) ?><?php endif; ?>
          <?php if ($cinfo && ($cinfo['qty_total'] ?? null) !== null): ?> · <span class="chip-ok"><?= e($fmtq(max(0, (float)($cinfo['qty_left'] ?? 0)))) ?> of <?= e($fmtq($cinfo['qty_total'])) ?> left</span><?php endif; ?>
          <?php if ($cinfo && in_array($cinfo['state'] ?? '', ['EXPIRING', 'QTY_LOW', 'EXPIRED', 'EXHAUSTED'], true)): $bad = contract_state_blocks($cinfo['state']); ?>
            <span class="<?= $bad ? 'chip-bad' : 'chip-warn' ?>"><?= $bad ? '⛔ ' : '' ?><?= e(CONTRACT_STATES[$cinfo['state']] ?? $cinfo['state']) ?><?php
              if (($cinfo['days_left'] ?? null) !== null && in_array($cinfo['state'], ['EXPIRING', 'EXPIRED'], true)) echo $cinfo['days_left'] < 0 ? ' — ' . abs((int)$cinfo['days_left']) . ' day(s) ago' : ' — ' . (int)$cinfo['days_left'] . ' day(s) left'; ?></span>
          <?php endif; ?>
        </span>
        <?php if ($cgap && ($cgap['kind'] ?? '') === 'UNREGISTERED'): ?><span class="cd-warn" title="<?= e($cgap['text']) ?>">⚠ Contract not in the register</span><?php endif; ?>
      <?php else: ?>
        <span class="cd-warn">⚠ Not linked</span>
        <span class="cd-sub"><?= !empty($lc['contracts']) ? count($lc['contracts']) . ' open contract' . (count($lc['contracts']) === 1 ? '' : 's') . ' for this ' . e(Tl('client')) : (($cgap['kind'] ?? '') === 'PENDING' ? e('Contract number not yet created for ' . ($cgap['quote_no'] ?? 'the quotation') . ' — Accounts have been notified.') : 'No open contract on file for this ' . e(Tl('client'))) ?></span>
      <?php endif; ?>
      <div class="cd-row">
        <?php if ($cno === '' && $canLink && !empty($lc['contracts'])): ?>
          <form method="post" action="/call-link-commercial" class="cd-link">
            <input type="hidden" name="id" value="<?= (int)$call['id'] ?>">
            <select class="form-control" name="contract_id" aria-label="Its contract" required><option value="">— pick the contract —</option>
              <?php foreach ($lc['contracts'] as $lcc): ?><option value="<?= (int)$lcc['id'] ?>"><?= e($lcc['contract_number'] . (($lcc['end_date'] ?? '') !== '' ? ' · to ' . fdate($lcc['end_date']) : '')) ?></option><?php endforeach; ?>
            </select>
            <button class="btn small secondary" type="submit">Link contract</button>
          </form>
        <?php elseif ($cno === '' && $canEditCall): ?>
          <a class="btn small secondary" href="/call-edit?id=<?= (int)$call['id'] ?>">Add it on this <?= e(Tl('call')) ?></a>
        <?php endif; ?>
        <?php if (!empty($cgap['quote_id'])): ?><a class="btn small secondary" href="/quote?id=<?= (int)$cgap['quote_id'] ?>">Open <?= e($cgap['quote_no']) ?></a><?php endif; ?>
      </div>
    </div>
    <?php // -- Quotation -- ?>
    <div class="cd-cell">
      <span class="cd-lab"><?= e(T('quote')) ?></span>
      <?php if ($qRow): ?>
        <span class="cd-val"><a href="/quote?id=<?= (int)$qRow['id'] ?>"><?= e(function_exists('quote_label') ? quote_label($qRow) : $qRow['quote_no']) ?></a></span>
        <span class="cd-sub"><?= e(ucfirst(strtolower((string)$qRow['status']))) ?></span>
      <?php else: ?>
        <span class="cd-warn">⚠ Not linked</span>
        <span class="cd-sub"><?= $cno === '' ? 'Comes with the contract when you link it.' : 'Nobody can check the agreed rate until it is set.' ?></span>
      <?php endif; ?>
      <div class="cd-row"><?php if (!$qRow && $canEditCall): ?><a class="btn small secondary" href="/call-edit?id=<?= (int)$call['id'] ?>">Set the <?= e(Tl('quote')) ?></a><?php endif; ?></div>
    </div>
    <?php // -- Purchase order -- ?>
    <div class="cd-cell">
      <span class="cd-lab">Purchase order</span>
      <?php if ($poRow): ?>
        <span class="cd-val"><?= e($poRow['po_number'] ?: 'Open order') ?></span>
        <span class="cd-sub"><?= $poLine ? e($poLine['description']) : '&nbsp;' ?></span>
      <?php else: ?>
        <span class="cd-none">None</span><span class="cd-sub">Optional</span>
      <?php endif; ?>
      <div class="cd-row">
        <?php if (!$poRow && $canLink && !empty($lc['pos'])): ?>
          <form method="post" action="/call-link-commercial" class="cd-link">
            <input type="hidden" name="id" value="<?= (int)$call['id'] ?>">
            <select class="form-control" name="po_id" aria-label="Its purchase order" required><option value="">— pick the order —</option>
              <?php foreach ($lc['pos'] as $lcp): ?><option value="<?= (int)$lcp['id'] ?>"><?= e(($lcp['po_number'] ?: 'unnumbered') . ((int)($lcp['line_count'] ?? 0) ? ' · ' . (int)$lcp['line_count'] . ' line(s)' : '')) ?></option><?php endforeach; ?>
            </select>
            <button class="btn small secondary" type="submit">Link PO</button>
          </form>
        <?php endif; ?>
      </div>
    </div>
  </div>
  <?php // The contract has run out of time or quantity: no further job until an exception is granted. Kept as it was. ?>
  <?php if ($cqid && $cinfo && contract_state_blocks($cinfo['state'] ?? '')): ?>
    <div class="cd-exc">
      <b><?= e(CONTRACT_STATES[$cinfo['state']] ?? $cinfo['state']) ?> — no further <?= e(Tlp('job')) ?> can be allocated against this order until an exception is granted.</b>
      <?php if (!empty($cgate['override'])): ?>
        <div style="margin-top:6px"><span class="pill p-ok">Exception granted</span>
          <span class="muted">by <?= e($cgate['override']['decided_by']) ?> — <?= (int)$cgate['override']['uses_taken'] ?> of <?= (int)$cgate['override']['uses_allowed'] ?> allocation(s) used.</span></div>
      <?php elseif (!empty($cgate['pending'])): ?>
        <div style="margin-top:6px"><span class="pill p-warn"><?= e(override_status_text($cgate['pending'])) ?></span>
          <span class="muted">requested by <?= e($cgate['pending']['requested_by']) ?>.</span>
          <a class="btn small secondary" href="/contract-overrides" style="margin-left:6px">See the request</a></div>
      <?php elseif (is_coordinator_level() || is_master()): ?>
        <form method="post" action="/contract-override" style="margin-top:8px;display:flex;gap:6px;flex-wrap:wrap;align-items:end">
          <input type="hidden" name="do" value="request">
          <input type="hidden" name="quotation_id" value="<?= (int)$cqid ?>">
          <input type="hidden" name="call_id" value="<?= (int)$call['id'] ?>">
          <input type="hidden" name="kind" value="<?= $cinfo['state'] === 'EXPIRED' ? 'EXPIRED' : 'EXHAUSTED' ?>">
          <input type="hidden" name="back" value="/call?id=<?= (int)$call['id'] ?>">
          <div class="ff" style="margin:0;flex:1;min-width:240px"><label>Why must this go ahead anyway?</label>
            <input class="form-control" name="reason" required placeholder="e.g. renewal signed, paperwork follows next week"></div>
          <div class="ff" style="margin:0"><label>Allocations needed</label>
            <input class="form-control" type="number" name="uses_allowed" value="1" min="1" max="99" style="width:120px"></div>
          <button class="btn small" type="submit">Request an exception</button>
        </form>
        <p class="muted" style="margin:6px 0 0"><?= e(override_flow_text($cinfo['state'] === 'EXPIRED' ? 'EXPIRED' : 'EXHAUSTED')) ?></p>
      <?php endif; ?>
    </div>
  <?php endif; ?>
  <?php if (!empty($lc['billed'])): ?><p class="muted cd-foot">Already invoiced — the contract and order on this <?= e(Tl('call')) ?> are fixed; a wrong one is corrected with a credit note.</p>
  <?php elseif ($cno === '' && $canLink): ?><p class="muted cd-foot">Link the contract and its <?= e(Tl('quote')) ?> comes with it; the rate, dates and billing branch are then read off it.</p><?php endif; ?>
</div>

<?php // The record below is organised into numbered tabs (app.js,
      // data-tabs-style="numbered"); panels sharing a data-tab label become one tab. ?>
<?php $depLab = ucfirst(Tlp('job'));
      // Communication count for its tab; the activity spine is shared, so read it here once.
      $commN = function_exists('act_for_entity') ? count(act_for_entity('CALL', (int)$call['id'])) : 0; ?>
<div data-tabs data-tabs-key="call" data-tabs-style="numbered" data-tabs-order="Overview,Money,Timing &amp; SLA,<?= e($depLab) ?>,Communication,Status &amp; questions,Inspection history">
<div class="panel cd-ov-wrap" data-tab="Overview">
  <?php //  Owner, 6 Dec 2026: Cancel · Hold · Resume on every call (no Delete), and who was told.
        echo function_exists('cc_panel') ? cc_panel($call) : ''; ?>
  <?php $hb = '/call?id=' . (int)$call['id'] . '&hist='; ?>
  <div class="cd-ov">
    <?php // -- The order -- ?>
    <div class="cd-grp"><h4>The order</h4><div class="cd-kv">
      <span class="k"><?= e(T('client')) ?></span><span class="v"><?= e($call['client_disp'] ?: $call['client_name'] ?: '—') ?></span>
      <span class="k">Vendor / Site</span><span class="v"><?= e($call['vendor_name'] ?: '—') ?></span>
      <?php if (($call['site_address_id']??null)): $sa = ops_one("SELECT * FROM partner_addresses WHERE id=?", [$call['site_address_id']]); ?>
        <span class="k"><?= e(TH('job')) ?> site</span><span class="v"><?= e($sa ? trim(($sa['label']?:'Site') . ' — ' . (function_exists('addr_text') ? addr_text(['village' => $sa['village'] ?? '', 'town_village' => $sa['town_village'] ?? '', 'city' => $sa['city'] ?? '', 'state' => $sa['state'] ?? '']) : trim($sa['town_village'].' '.$sa['city'].' '.$sa['state'])), ' —') : '—') ?></span>
      <?php endif; ?>
      <span class="k"><?= e(T("sbu")) ?></span><span class="v"><?= e($sbuLabel ?: '—') ?></span>
      <span class="k">Activity</span><span class="v"><?= e($call['activity_id'] ? lk_value_path($call['activity_id']) : '—') ?></span>
      <?php // A type stored as words (older calls, OK-08) is shown as it was saved.
            $ovIt = (string)($call['inspection_type'] ?? ''); $ovTypes = lk_options_or('inspection_type', INSPECTION_TYPES); ?>
      <span class="k">Type of inspection</span><span class="v"><?= e($ovIt === 'OTHER' ? ($call['inspection_type_other'] ?: 'Other') : (($ovTypes[$ovIt] ?? INSPECTION_TYPES[$ovIt] ?? $ovIt) ?: '—')) ?></span>
      <span class="k">Product</span><span class="v"><?= e((function_exists('pitem_call_label') ? pitem_call_label($call) : ((lk_options_or('product', PRODUCT_CATS)[$call['product_category']] ?? '') ?: ($call['product_other'] ?? ''))) ?: '—') ?></span>
      <?php //  Owner, 8 Dec 2026 (N-63) — where the call came from: the client's own portal request.
        $cdReq = null; try { $cdReq = ops_one("SELECT r.id, r.created_at, u.name, u.email FROM portal_requests r LEFT JOIN client_users u ON u.id=r.client_user_id WHERE r.call_id=? ORDER BY r.id LIMIT 1", [(int)$call['id']]); } catch (Throwable $e) {}
        if ($cdReq): ?>
        <span class="k">Came from</span><span class="v">🌐 <?= e(T('client')) ?> portal — request #<?= (int)$cdReq['id'] ?><?= ($cdReq['name'] ?? '') !== '' ? ' by ' . e($cdReq['name']) : '' ?>, <?= e(fdate(substr((string)$cdReq['created_at'], 0, 10))) ?></span>
      <?php endif; ?>
      <?php //  Owner, 8 Dec 2026 — the documents the client sent with their portal request.
        $cdDocs = function_exists('preq_files_for_call') ? preq_files_for_call((int)$call['id']) : [];
        if ($cdDocs): ?>
        <span class="k">From the <?= e(Tl('client')) ?></span><span class="v"><?php foreach ($cdDocs as $i => $f): ?><?= $i ? '<br>' : '' ?>📎 <a href="/portal-request-file?id=<?= (int)$f['id'] ?>" target="_blank" rel="noopener"><?= e($f['file_name']) ?></a> <span class="muted">(<?= e(preq_size_text($f['size_bytes'])) ?>)</span><?php endforeach; ?></span>
      <?php endif; ?>
      <span class="k">Engagement</span><span class="v"><?= e($call['deputation_type'] ?: (function_exists('engagement_types') ? (engagement_types()[$call['engagement_type'] ?? ''] ?? '—') : '—')) ?></span>
      <?php if (!empty($sameOffice)): ?>
        <?php if ($seeRev): ?><span class="k">Billable (ex-GST)</span><span class="v"><?= fmoney($call['billable_value']) ?><?= ($call['billable_basis']??'') ? ' <small class="muted">('.e(CREDIT_TYPES[$call['billable_basis']] ?? '').')</small>' : '' ?></span><?php endif; ?>
      <?php elseif ($seeCredit): ?>
        <span class="k">Credit to executing</span><span class="v"><?= fmoney($call['expected_credit']) ?><?= $call['credit_type'] ? ' <small class="muted">('.e(CREDIT_TYPES[$call['credit_type']] ?? '').')</small>' : '' ?></span>
      <?php endif; ?>
    </div></div>
    <?php // -- Offices & people -- ?>
    <div class="cd-grp"><h4><?= e(TP('office')) ?> &amp; people</h4><div class="cd-kv">
      <span class="k">Contracting <?= e(Tl('office')) ?></span><span class="v"><?= $call['ibo_name'] ? e($call['ibo_name']) : '<span class="muted">not set</span>' ?></span>
      <span class="k">Executing <?= e(Tl('office')) ?></span><span class="v"><?= $call['exec_name'] ? e($call['exec_name']) : '<span class="muted">same ' . e(Tl('office')) . '</span>' ?></span>
      <span class="k">Coordinator</span><span class="v"><?= e($coordWho ?: ($call['coordinator_name'] ?: '—')) ?></span>
      <?php // Bill to (owner, 29 Nov 2026) — where the invoice from this call is made out; shown when the client has more than one billing address.
            if (function_exists('custid_call_location') && !empty($call['client_id'])):
              $cdLocs = custid_locations((int) $call['client_id']);
              if (count($cdLocs) > 1):
                $cdLoc = custid_call_location($call); $cdWords = '';
                foreach ($cdLocs as $cl) if ((int) $cl['id'] === (int) $cdLoc) $cdWords = custid_location_words($cl, $cdLocs); ?>
        <span class="k">Bill to</span><span class="v"><?= e($cdWords ?: 'Main') ?></span>
      <?php endif; endif; ?>
      <span class="k">Charged to the <?= e(Tl('client')) ?></span><span class="v"><?php $cl = chargeable_head_labels($call);
        echo $cl ? e(implode(', ', $cl)) . ' <span class="muted">— bills required</span>' : '<span class="muted">nothing beyond the fee</span>'; ?></span>
      <?php if ((function_exists('is_admin_level') && is_admin_level()) || (function_exists('is_master') && is_master())): ?>
        <span class="k">System status</span><span class="v"><small class="muted">system: <?= e($call['status'] ?: '—') ?><?= trim((string)($call['op_status'] ?? '')) !== '' ? ' / ' . e($call['op_status']) : '' ?></small></span>
      <?php endif; ?>
    </div></div>
    <?php // -- The client's references (TPIA Phase 1 — each opens the inspection history matched on it) -- ?>
    <div class="cd-grp"><h4><?= e(T('client')) ?>'s references</h4><div class="cd-kv">
      <span class="k"><?= e(T('client')) ?>'s call no.</span><span class="v"><?= trim((string)($call['client_call_ref'] ?? '')) !== ''
          ? '<a href="' . e($hb . 'ref#tpia-history') . '" title="Inspection history for this number">' . e($call['client_call_ref']) . '</a>' : '<span class="muted">—</span>' ?></span>
      <span class="k"><?= e(T('client')) ?> PO (on the <?= e(Tl('manufacturer')) ?>)</span><span class="v"><?= trim((string)($call['supply_po_ref'] ?? '')) !== ''
          ? '<a href="' . e($hb . 'po#tpia-history') . '" title="Inspection history for this PO">' . e($call['supply_po_ref']) . '</a>' : '<span class="muted">—</span>' ?></span>
      <?php //  Order chain — other POs (owner, 25 Nov 2026). Each PO opens the same history. ?>
      <?php foreach ((function_exists('pochain_lines') ? pochain_lines((int)$call['id']) : []) as $pcI => $pcR): $pcT = pochain_line_text($pcR); if ($pcT === '') continue; ?>
        <span class="k"><?= $pcI === 0 ? 'Order chain — other POs' : '&nbsp;' ?></span><span class="v"><?= e(trim(($pcR['placed_by'] !== '' || $pcR['placed_on'] !== '') ? trim($pcR['placed_by'] . ($pcR['placed_by'] !== '' && $pcR['placed_on'] !== '' ? ' → ' : '') . $pcR['placed_on']) : '')) ?>
          <?php if (trim((string)$pcR['po_no']) !== ''): ?><?= ($pcR['placed_by'] !== '' || $pcR['placed_on'] !== '') ? ' · ' : '' ?><a href="<?= e($hb . 'po&po=' . rawurlencode(trim((string)$pcR['po_no'])) . '#tpia-history') ?>" title="Inspection history for this PO">PO <?= e($pcR['po_no']) ?></a><?php endif; ?>
          <?php $pcRole = pochain_roles()[$pcR['role_code']] ?? ''; if ($pcRole !== ''): ?> <span class="muted">· <?= e($pcRole) ?></span><?php endif; ?></span>
      <?php endforeach; ?>
      <span class="k">Lot / stage / qty offered</span><span class="v"><?= trim((string)($call['offered_scope'] ?? '')) !== '' ? e($call['offered_scope']) : '<span class="muted">—</span>' ?></span>
      <?php if ((int)($call['vendor_id'] ?? 0) > 0): ?>
        <span class="k">History at this <?= e(Tl('manufacturer')) ?></span><span class="v"><a href="<?= e($hb . 'mfr#tpia-history') ?>">All <?= e(Tlp('call')) ?> at <?= e($call['vendor_name'] ?: Tl('manufacturer')) ?> →</a></span>
      <?php endif; ?>
      <?php if (function_exists('ops_report_progress_line')): foreach ($jobs as $pj): $pl = ops_report_progress_line($pj); if ($pl === '') continue; ?>
        <span class="k"><?= e(TH('report')) ?>s — <?= e($pj['job_code']) ?></span><span class="v"><?= e($pl) ?></span>
      <?php endforeach; endif; ?>
    </div></div>
    <?php // -- Notes and the company's own extra fields -- ?>
    <div class="cd-grp cd-wide"><h4>Notes</h4>
      <div class="cd-notes"><?= e($call['notes'] ?: '—') ?></div>
      <?php $cfs = custom_display('call', $call['id']); if ($cfs): ?>
        <div class="cd-kv" style="margin-top:10px"><?php foreach ($cfs as $cf): ?><span class="k"><?= e($cf['label']) ?></span><span class="v"><?= e($cf['value']) ?></span><?php endforeach; ?></div>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php //  Owner, 6 Dec 2026 — "Repeat this call": a repeating schedule made from THIS complete call.
      //  Each date makes a full copy with its own number, after the same checks as the call form.
      //  Offered to whoever may raise calls for the office that raised this one (OK-07). ?>
<?php if ($canEditCall && (can('ops.call.create') || is_master()) && function_exists('tosrm_recurring_source_problem')):
        tosrm_migrate_d();
        $rpWhy = tosrm_recurring_source_problem($call);
        $rpOn = ops_all("SELECT id, frequency, interval_n, next_run, end_date, active FROM recurring_services WHERE source_call_id=? ORDER BY id", [(int)$call['id']]) ?: []; ?>
<details class="fold" id="repeat" data-tab="Overview"<?= $rpOn ? ' open' : '' ?>>
  <summary>🔁 Repeat this <?= e(Tl('call')) ?> <span class="sub">a weekly, monthly … copy of it, made by itself</span></summary>
  <div class="fold-body">
  <?php foreach ($rpOn as $rp): ?>
    <p class="muted" style="margin:0 0 6px">Repeats <?= e(strtolower(TOSRM_RECUR_FREQ[$rp['frequency']] ?? $rp['frequency'])) ?><?= (int)$rp['interval_n'] > 1 ? ' ×' . (int)$rp['interval_n'] : '' ?> —
      <?= $rp['active'] ? 'next on ' . e(fdate($rp['next_run'])) : 'paused' ?><?= ($rp['end_date'] ?? '') !== '' ? ', until ' . e(fdate($rp['end_date'])) : '' ?>. <a href="/recurring">See the schedules →</a></p>
  <?php endforeach; ?>
  <?php if ($rpWhy !== ''): ?>
    <p class="msg msg-warning" style="margin:0"><?= e($rpWhy) ?></p>
  <?php else: ?>
    <p class="muted" style="margin:0 0 10px">On each date a copy of this <?= e(Tl('call')) ?> is made — same <?= e(Tl('client')) ?>, <?= e(Tl('vendor')) ?>, <?= e(Tlp('office')) ?>, contract, rate and shape — with its own number and the new dates. If the contract has expired, its quantity is used up or the rate is <?= e(cur_sym()) ?>0, nothing is made and you are told why in "Your pending tasks".</p>
    <form method="post" action="/recurring" class="form-grid" style="gap:10px 14px">
      <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="do" value="new"><input type="hidden" name="source_call_id" value="<?= (int)$call['id'] ?>">
      <div class="ff"><label>How often</label><select class="form-control" name="frequency"><?php foreach (TOSRM_RECUR_FREQ as $fk => $fv): ?><option value="<?= e($fk) ?>"<?= $fk === 'MONTHLY' ? ' selected' : '' ?>><?= e($fv) ?></option><?php endforeach; ?></select></div>
      <div class="ff"><label>Every (days, for daily / custom)</label><input class="form-control" type="number" name="interval_n" min="1" value="1"></div>
      <div class="ff"><label>First repeat on</label><input class="form-control" type="date" name="start_date" required value="<?= e(date('Y-m-d', strtotime('+1 month'))) ?>"></div>
      <div class="ff"><label>Last date <span class="muted">(optional)</span></label><input class="form-control" type="date" name="end_date"></div>
      <div class="ff ff-wide"><button class="btn" type="submit">Repeat this <?= e(Tl('call')) ?></button></div>
    </form>
  <?php endif; ?>
  </div>
</details>
<?php endif; ?>

<?php //  Owner, 29 Nov 2026 ("under Money it's all zero"): the Money tab held only this
      //  folded box, so the tab looked empty until the fold was clicked. Inside its own
      //  tab it now opens by itself (same for Timing & SLA below). ?>
<details class="fold" id="credit" data-tab="Money" open>
  <summary>Money — credit, billing &amp; cost so far <span class="sub">who bills whom, and what it has cost</span></summary>
  <div class="fold-body">
  <div class="kv-grid">
    <div><span class="k">Managing / contracting office</span><?= e($call['ibo_name'] ?: '—') ?></div>
    <div><span class="k">Executing office</span><?= e($call['exec_name'] ?: ($call['ibo_name'] ?: 'Same office')) ?></div>
    <?php if ($seeCost): ?><div><span class="k">Cost incurred so far</span><strong><?= fmoney($costIncurred ?? 0) ?></strong> <small class="muted">(vouchers + expenses)</small></div><?php endif; ?>
  </div>
  <?php if (!empty($sameOffice)): ?>
    <?php if ($seeRev): ?><p class="sub" style="margin-top:10px"><span class="pill p-mut">Same office</span> No inter-office credit — the client-billable value (ex-GST) is <strong><?= fmoney($call['billable_value']) ?></strong><?= ($call['billable_basis']??'') ? ' ('.e(CREDIT_TYPES[$call['billable_basis']] ?? '').')' : '' ?>.</p><?php endif; ?>
  <?php elseif ($seeCredit): ?>
    <?php //  CR-03 (owner, 3 Dec 2026): the credit is agreed between the two offices in turn —
          //  the office whose turn it is agrees the figure on the table or counters it. Once
          //  agreed it is locked: the rate stays, the total follows the real days. Only a
          //  Master Admin may reopen it, with a reason. Every step is listed below and in History.
          if (function_exists('credit_agree_migrate')) credit_agree_migrate();
          $crAgreed = function_exists('credit_is_agreed') && credit_is_agreed($call);
          $crTurn = function_exists('credit_turn_office') ? credit_turn_office($call) : 0;
          $crOffer = function_exists('credit_offer_amount') ? credit_offer_amount($call) : (float)$call['expected_credit'];
          $crUnit = function_exists('credit_unit_word') ? credit_unit_word($call) : '';
          $crHist = function_exists('credit_history') ? credit_history((int)$call['id']) : []; ?>
    <div class="kv-grid" style="margin-top:10px">
      <div><span class="k">Credit status</span><?php if ($crAgreed): ?><span class="pill p-ok">Agreed — locked</span>
        <?php elseif ($crTurn): ?><span class="pill p-warn"><?= e(ucfirst(strtolower((string)($call['credit_status'] ?: 'PROPOSED')))) ?></span> <small class="muted">waiting for <?= e(credit_office_name($crTurn)) ?></small>
        <?php else: ?><span class="muted">not proposed yet</span><?php endif; ?></div>
      <div><span class="k"><?= $crAgreed ? 'Agreed credit' : 'On the table' ?></span><strong><?= fmoney($crOffer) ?></strong> <small class="muted"><?= e($crUnit) ?></small>
        <?php if ($crAgreed && trim((string)($call['credit_agreed_by'] ?? '')) !== ''): ?><br><small class="muted">by <?= e($call['credit_agreed_by']) ?>, <?= e(fdate(substr((string)$call['credit_agreed_at'], 0, 10))) ?></small><?php endif; ?></div>
      <div><span class="k">Total credit (to executing)</span><strong><?= fmoney($call['expected_credit']) ?></strong><?= $call['credit_type'] ? ' <small class="muted">('.e(CREDIT_TYPES[$call['credit_type']] ?? '').')</small>' : '' ?><?php if (!$crAgreed && trim((string)($call['credit_override_reason'] ?? '')) !== ''): ?><br><small class="muted">Typed over: <?= e($call['credit_override_reason']) ?></small><?php endif; ?>
        <?php if ($crAgreed && function_exists('credit_per_unit') && credit_per_unit($call)): ?><br><small class="muted">the agreed rate × the real days — follows the dates</small><?php endif; ?></div>
    </div>
    <?php if (function_exists('credit_can_act') && credit_can_act($call)): ?>
    <form method="post" action="/call-credit?id=<?= (int)$call['id'] ?>" class="inline-add" style="align-items:flex-end;margin-top:10px;flex-wrap:wrap;gap:10px">
      <button class="btn" type="submit" name="credit_action" value="AGREE">Agree to <?= e(fmoney($crOffer)) ?> <?= e($crUnit) ?></button>
      <span class="muted">or</span>
      <div class="ff"><label for="cr_counter">Counter — the credit you propose (<?= e(cur_sym()) ?> <?= e($crUnit) ?>)</label>
        <input class="form-control" id="cr_counter" type="number" step="0.01" min="0.01" name="credit_counter" style="max-width:180px"></div>
      <button class="btn secondary" type="submit" name="credit_action" value="COUNTER">Send counter</button>
    </form>
    <?php elseif ($crAgreed && is_master()): ?>
    <details style="margin-top:10px"><summary class="muted">Reopen the agreed credit (Master Admin)</summary>
      <form method="post" action="/call-credit?id=<?= (int)$call['id'] ?>" class="inline-add" style="align-items:flex-end;margin-top:8px">
        <div class="ff"><label for="cr_reopen">Why is it reopened?</label><input class="form-control" id="cr_reopen" name="reopen_reason" required maxlength="400"></div>
        <button class="btn danger small" type="submit" name="credit_action" value="REOPEN">Reopen</button>
      </form></details>
    <?php endif; ?>
    <?php if ($crHist): ?>
    <div class="dt-scroll" style="margin-top:10px"><table class="dt"><thead><tr><th>When</th><th>Step</th><th class="num">Figure</th><th>Who</th><th>Note</th></tr></thead><tbody>
      <?php foreach ($crHist as $h): ?>
        <tr><td><?= e(fdate(substr((string)$h['created_at'], 0, 10))) ?></td>
          <td><?= e(['CREDIT_PROPOSED' => 'Proposed', 'CREDIT_COUNTERED' => 'Countered', 'CREDIT_AGREED' => 'Agreed', 'CREDIT_REOPENED' => 'Reopened'][$h['action']] ?? $h['action']) ?></td>
          <td class="num"><?= e($h['new_value']) ?></td><td><?= e($h['username']) ?></td><td class="muted"><?= e($h['reason']) ?></td></tr>
      <?php endforeach; ?>
    </tbody></table></div>
    <?php endif; ?>
  <?php endif; ?>
  </div>
</details>

<details class="fold" data-tab="Timing &amp; SLA" open>
  <summary>Timing &amp; lead time <span class="sub">when it came in, and how fast it moved</span></summary>
  <div class="fold-body">
  <div class="kv-grid">
    <div><span class="k">Call received</span><?= e($call['call_received_date'] ?: '—') ?></div>
    <div><span class="k">Client expected date</span><?= e($call['inspection_required_date'] ?: '—') ?></div>
    <div><span class="k">Forwarded to branch</span><?= e($call['forwarded_at'] ? substr($call['forwarded_at'],0,16) : '—') ?></div>
    <div><span class="k">Inspector allocated</span><?= e($lead['alloc_date'] ?: '—') ?></div>
    <div><span class="k">Lead time (<?= e(Tl('client')) ?> → us)</span><?= $lead['client_to_sgs']===null?'—':(int)$lead['client_to_sgs'].' day(s)' ?></div>
    <div><span class="k">Lead time (to executing)</span><?= $lead['to_executing']===null?'—':(int)$lead['to_executing'].' day(s)' ?></div>
    <div><span class="k">Scheduling delay</span><?php if ($lead['sched_delay']===null): ?>—<?php else: ?><span class="badge <?= $lead['sched_delay']<=1?'GREEN':($lead['sched_delay']<=3?'AMBER':'RED') ?>"><?= (int)$lead['sched_delay'] ?> day(s)</span><?php endif; ?></div>
  </div>
  </div>
</details>

<?php
  // Assignment confirmation banner (executing branch has allocated an inspector)
  $engKind = ['ASSET'=>'own employee','FREELANCER'=>'freelancer','SUBCON'=>'sub-contractor'];
  foreach ($jobs as $aj) { if ($aj['inspector_name'] && $aj['scheduled_date']): ?>
    <div class="msg msg-success" data-tab="<?= e($depLab) ?>">✅ Call assigned to <strong><?= e($aj['inspector_name']) ?></strong> for <strong><?= e($aj['scheduled_date']) ?></strong> — engineer is <?= e($engKind[$aj['staff_kind'] ?? 'ASSET'] ?? 'own employee') ?><?= $aj['subcon_agency'] ? ' (' . e($aj['subcon_agency']) . ')' : '' ?>. Job <?= e($aj['job_code']) ?>, stage: <?= e(function_exists('job_stage_label') ? job_stage_label($aj) : '') ?>.</div>
  <?php endif; } ?>
<?php // Phase 9 (TOSRM) — the operations service request (status lifecycle,
      // priority/criticality/source, validation gate + override, clarifications).
      // Release 2 (owner, 29 Nov 2026): its own tab, "Status & questions", shown
      // for a client with client-portal access (call_status_tab_shown()) — those
      // clients read this status in their portal. Never to an inspector. The
      // order playbook's steps now drive the one next-step line at the top.
      if (function_exists('tosrm_can_edit') && tosrm_can_edit() && $statusTab && function_exists('tosrm_render_call_panel')): ?>
  <div data-tab="Status &amp; questions"><a id="ops"></a><?php tosrm_render_call_panel($call); ?></div>
<?php endif; ?>
<?php // Phase 9 (TOSRM Slice D) — turnaround, SLA and delay on the call.
      if (function_exists('tosrm_render_call_sla')): ?>
  <div data-tab="Timing &amp; SLA"><a id="sla"></a><?php tosrm_render_call_sla($call); ?></div>
<?php endif; ?>
<?php // Phase 9 (TOSRM Slice E) — communication log (reuses the activity spine).
      if (function_exists('tosrm_render_comms')): ?>
  <div data-tab="Communication" data-count="<?= (int)$commN ?>"><a id="comms"></a><?php tosrm_render_comms('CALL', (int)$call['id']); ?></div>
<?php endif; ?>

<div data-tab="<?= e($depLab) ?>" data-count="<?= (int)$jobsN ?>"><h3 class="tab-sub" id="jobs">Jobs allocated from this call</h3>
<table class="grid">
  <tr><th><?= e(TH('job')) ?></th><th>Inspector</th><th>Engineer</th><th>Scheduled</th><th>Stage</th><th>Expected credit</th><th>Closed</th><th></th></tr>
  <?php foreach ($jobs as $j): ?>
  <tr>
    <td><a href="/job?id=<?= (int)$j['id'] ?>"><?= e($j['job_code']) ?></a></td>
    <td><?= e($j['inspector_name'] ?: ($j['subcon_agency'] ?: '—')) ?></td>
    <td><?= e($engKind[$j['staff_kind'] ?? 'ASSET'] ?? '—') ?></td>
    <td><?= e($j['scheduled_date'] ?: '—') ?><?php if (function_exists('job_day_hours') && ((float)($j['day_hours'] ?? 0) > 0 || job_day_factor($j) < 1)): ?><br><small class="muted"><?= e(hrs_txt(job_day_hours($j))) ?> · <?= e(job_day_unit_label($j)) ?></small><?php endif; ?></td>
    <?php $jsk = function_exists('job_stage_key') ? job_stage_key($j) : ''; ?><td><span class="badge <?= $jsk==='CLOSED'?'GREEN':($jsk==='CANCELLED'?'':'AMBER') ?>"><?= e(function_exists('job_stage_label') ? job_stage_label($j) : '') ?></span><?php
        //  DC-05 (owner, 5 Dec 2026): on hold — the days that wait, and where to set the new dates.
        if (function_exists('dc_suspension_open') && empty($j['closed_flag']) && dc_suspension_open((int)$j['id']) !== ''): $hn = dc_redate_count($j); ?>
        <br><a class="pill p-bad" style="font-size:11px;text-decoration:none" href="<?= e(dc_request_link(['job_id' => (int)$j['id']])) ?>">On hold · <?= (int)$hn ?> day<?= $hn === 1 ? '' : 's' ?> to re-date — set the new dates →</a><?php endif; ?></td>
    <td><?= fmoney($j['expected_credit']) ?></td>
    <td><?= $j['closed_flag'] ? '<span class="badge GREEN">Closed</span>' : '<span class="badge AMBER">Open</span>' ?></td>
    <td class="row-actions"><?php if (scope_allows($j['executing_office_id'] ?? null, $j['sbu'] ?? null)): ?><a class="btn small secondary" href="/job?id=<?= (int)$j['id'] ?>">Open</a><?php elseif (function_exists('dc_migrate')): ?><a class="btn small secondary" href="#plan-<?= (int)$j['id'] ?>">Plan &amp; changes</a><?php else: ?><a class="btn small secondary" href="/job?id=<?= (int)$j['id'] ?>">Open</a><?php endif; ?></td>
  </tr>
  <?php endforeach; ?>
  <?php if (!$jobs): ?><tr><td colspan="8">No <?= e(Tlp('job')) ?> yet. <?php if (is_coordinator_level()): ?><a href="/job-new?call=<?= (int)$call['id'] ?>">Allocate one</a>.<?php endif; ?></td></tr><?php endif; ?>
</table>
<?php //  Combined visit (owner, 5–6 Dec 2026): this call's deputation and the other calls of its visit.
      if (function_exists('visit_box')): foreach ($jobs as $vj): if (trim((string)($vj['visit_code'] ?? '')) === '') continue; echo visit_box($vj, 'call'); break; endforeach; endif; ?>
<?php //  XC-07 / XC-05 (owner, 5 Dec 2026): for every closed deputation of this call, one clickable
      //  trail — Closed → Invoiced → Credit → Paid — so the office that raised the call sees at a
      //  glance what is still to be billed, without opening the other office's deputation.
      if (function_exists('ioc_trail') && !(function_exists('is_field_inspector') && is_field_inspector())):
        foreach ($jobs as $tj): if (empty($tj['closed_flag']) || !empty($tj['extra_of_job_id'])) continue; ?>
  <div class="panel" style="margin-top:10px;padding:12px 16px" id="trail-<?= (int)$tj['id'] ?>">
    <div class="muted" style="font-size:12.5px;margin-bottom:6px"><b style="color:inherit"><?= e($tj['job_code']) ?></b> — closed, invoiced, credit, paid</div>
    <?= ioc_trail($tj, 'mtrailc') ?>
  </div>
<?php   endforeach;
      endif; ?>
<?php // Owner, 4 Dec 2026 — the contracting office extends, suspends or ends a deputation
      // early and instructs an extra engineer from here: the deputation page itself belongs
      // to the office doing the work. One "Plan & changes" card per deputation it cannot open.
      if (function_exists('dc_migrate')):
        foreach ($jobs as $dj):
          if (!empty($dj['extra_of_job_id']) || scope_allows($dj['executing_office_id'] ?? null, $dj['sbu'] ?? null)) continue;
          $job = $dj; $dcBack = 'call'; require __DIR__ . '/_dep_changes.php';
        endforeach;
        unset($job);
      endif; ?>
</div><!-- /Jobs -->
<?= function_exists('chain_history_panel') ? chain_history_panel($call, (string)($_GET['hist'] ?? ''), (string)($_GET['po'] ?? '')) : '' ?>
</div><!-- /data-tabs (work order) -->
<script>
// Release 2 — "⋯ More" closes when you click elsewhere; "Open the deputations" opens that tab.
(function () {
  document.addEventListener('click', function (e) {
    document.querySelectorAll('details.cd-more[open]').forEach(function (d) { if (!d.contains(e.target)) d.removeAttribute('open'); });
    var a = e.target.closest && e.target.closest('[data-cd-tab]'); if (!a) return;
    var want = a.getAttribute('data-cd-tab');
    var btn = Array.prototype.find.call(document.querySelectorAll('.tabbar .tabbtn'), function (b) {
      var l = b.querySelector('.st-lab'); return l && l.firstChild && l.firstChild.textContent.trim() === want; });
    if (btn) { e.preventDefault(); btn.click(); btn.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); }
  });
})();
</script>
