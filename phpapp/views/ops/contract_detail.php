<?php
  $os = (string)($c['open_status'] ?? 'OPEN');
  $osLbl = defined('CONTRACT_OPEN_STATES') ? (CONTRACT_OPEN_STATES[$os] ?? $os) : $os;
  $osTone = ['PENDING'=>'p-warn','OPEN'=>'p-ok','REJECTED'=>'p-bad','CLOSED'=>'p-mut'][$os] ?? 'p-mut';
  $clientName = $c['display_name'] ?: $c['legal_name'] ?: '—';
?>
<div class="master-head">
  <div><h1>Contract <?= e($c['contract_number'] ?: '#'.(int)$c['id']) ?> <span class="pill <?= $osTone ?>" style="font-size:12px;vertical-align:middle"><?= e($osLbl) ?></span></h1>
    <p class="sub" style="margin:2px 0 0"><a href="/partner?id=<?= (int)$c['partner_id'] ?>"><?= e($clientName) ?></a><?= $c['title'] ? ' · '.e($c['title']) : '' ?><?= $c['branch_name'] ? ' · '.e($c['branch_name']) : '' ?></p></div>
  <a class="btn secondary" href="/partner?id=<?= (int)$c['partner_id'] ?>&tab=contracts">← Contracts</a>
</div>

<?php //  Owner, 1 Dec 2026 (Q-06): the opening signatures, step by step — who signed, who it is with now.
      if (in_array($os, ['PENDING', 'OPEN'], true) && function_exists('contract_sig_chain') && ($chainSteps = contract_sig_chain($c))
          && ($os === 'PENDING' || !array_filter($chainSteps, fn($x) => $x['state'] !== 'done'))): ?>
  <div class="panel" style="margin-top:14px"><h3 class="tab-sub" style="margin:0 0 8px">Opening signatures</h3>
    <?php if ($os === 'PENDING'): $sg = contract_open_stage($c); $sgId = (int)$c['id']; $sgKind = 'open'; $sgCompact = false; include __DIR__ . '/_contract_sign.php';
          else: echo contract_sig_chain_html($chainSteps); endif; ?>
  </div>
<?php endif; ?>
<?php // ---- Going-idle heads-up: show the same idle rule the cron enforces, BEFORE
      // it acts, so an auto-close is never the first anyone hears of it. ----------
  if (function_exists('contract_idle_status')) { $idle = contract_idle_status($c);
  if (!empty($idle['due']) && (int)$idle['days_left'] >= 0): ?>
  <div class="msg msg-warning" style="margin-top:14px">
    <b>Going idle.</b> No activity since <?= e(fdate($idle['last'])) ?>. Unless a <?= e(Tlp('call')) ?> or <?= e(Tlp('job')) ?>
    is raised against it, this contract auto-closes on <b><?= e(fdate($idle['close_on'])) ?></b>
    (<?= (int)$idle['days_left'] ?> day<?= (int)$idle['days_left'] === 1 ? '' : 's' ?> away).
    <?php if (!empty($idle['pending'])): ?><br>Still pending: <?= e($idle['pending']) ?>.<?php endif; ?>
    Raise work to keep it open, or let it close.
  </div>
  <?php endif; } ?>

<?php // ---- Live expiry / quantity verdict: the SAME state the scheduling gate reads,
      //      shown where the contract is actually looked at. Read-only. ------------
  $st = $state ?? null;
  if ($st && function_exists('contract_state_label') && ($st['state'] ?? 'NONE') !== 'NONE'):
    [$tone, $lbl, $desc] = contract_state_label($st['state']);
    $cls = ['bad'=>'msg-error','warn'=>'msg-warning','ok'=>'msg-ok','mut'=>'msg'][$tone] ?? 'msg'; ?>
  <div class="msg <?= $cls ?>" style="margin-top:14px">
    <b><?= e($lbl) ?>.</b> <?= e($desc) ?>
    <?php $bits = [];
      if ($st['days_left'] !== null) $bits[] = $st['days_left'] < 0
          ? 'ended ' . abs((int)$st['days_left']) . ' day' . (abs((int)$st['days_left']) === 1 ? '' : 's') . ' ago'
          : (int)$st['days_left'] . ' day' . ((int)$st['days_left'] === 1 ? '' : 's') . ' left';
      if ($st['qty_total'] !== null) $bits[] = 'quantity ' . rtrim(rtrim(number_format((float)$st['qty_used'], 2, '.', ''), '0'), '.')
          . ' of ' . rtrim(rtrim(number_format((float)$st['qty_total'], 2, '.', ''), '0'), '.') . ' used';
      if ($bits): ?><br><span class="muted"><?= e(implode(' · ', $bits)) ?></span><?php endif; ?>
    <?php if (contract_state_blocks($st['state'])): ?>
      <br><a href="/contract-overrides">Request an override →</a>
    <?php endif; ?>
  </div>
  <?php endif; ?>

<?php // ---- Commercial ---------------------------------------------------- ?>
<?php if ($canSeeMoney): ?>
<div class="kpi-row" style="margin:16px 0">
  <?php // V76 — a rate contract has no fixed value; "₹0" read as a contract worth nothing. ?>
  <div class="kpi"><div class="k">Contract value</div><?php if ((float)$money['value'] > 0): ?><div class="v"><?= e(cur_sym()) ?><?= nf($money['value'],0) ?></div><?php else: ?><div class="v" style="font-size:16px">At agreed rates</div><div class="d">no fixed value — billed for work done</div><?php endif; ?></div>
  <div class="kpi"><div class="k">Invoiced</div><div class="v"><?= e(cur_sym()) ?><?= nf($money['invoiced'],0) ?></div></div>
  <div class="kpi"><div class="k">Received</div><div class="v"><?= e(cur_sym()) ?><?= nf($money['received'],0) ?></div></div>
  <div class="kpi"><div class="k">Outstanding</div><div class="v"><?= e(cur_sym()) ?><?= nf($money['outstanding'],0) ?></div></div>
  <?php // Module 18 — value minus invoiced: is the contract under- or over-billed?
    if ((float)$money['value'] > 0): $rem = (float)($money['remaining'] ?? 0); ?>
  <div class="kpi"><div class="k"><?= $rem < 0 ? 'Over-billed' : 'Left to invoice' ?></div>
    <div class="v <?= $rem < 0 ? 'down' : '' ?>"><?= e(cur_sym()) ?><?= nf(abs($rem),0) ?></div>
    <div class="d"><?= $rem < 0 ? 'billed beyond value' : 'of contract value' ?></div></div>
  <?php endif; ?>
</div>
<?php endif; ?>

<div class="panel"><div class="kv-grid">
  <div><span class="k">Contract number</span><b><?= e($c['contract_number'] ?: '—') ?></b></div>
  <div><span class="k">Status</span><span class="pill <?= $osTone ?>"><?= e($osLbl) ?></span></div>
  <?php if ($c['start_date'] || $c['end_date']): ?><div><span class="k">Period</span><?= e(($c['start_date'] ?: '?').' → '.($c['end_date'] ?: '?')) ?></div><?php endif; ?>
  <?php if ($canSeeMoney && (float)($c['value'] ?? 0) > 0): ?><div><span class="k">Value</span><?= e(cur_sym()) ?><?= nf((float)$c['value'],0) ?></div><?php endif; ?>
  <div><span class="k">Billing branch</span><?= e($c['branch_name'] ?: '—') ?></div>
  <?php if (!empty($c['requested_by'])): ?><div><span class="k">Requested</span><?= e($c['requested_by']) ?><?= $c['requested_at']?' · '.e(substr($c['requested_at'],0,10)):'' ?></div><?php endif; ?>
  <?php if (!empty($c['mgr_endorsed_at'])): ?><div><span class="k">First signature</span><?= e($c['mgr_endorsed_by']) ?> · <?= e(substr($c['mgr_endorsed_at'],0,10)) ?></div><?php endif; ?>
  <?php if (!empty($c['bm_approved_at'])): ?><div><span class="k">Final approval</span><?= e($c['bm_approved_by']) ?> · <?= e(substr($c['bm_approved_at'],0,10)) ?></div><?php endif; ?>
  <?php if (!empty($c['notes'])): ?><div class="kv-wide"><span class="k">Notes</span><?= e($c['notes']) ?></div><?php endif; ?>
</div></div>

<?php // ---- Field #3 — Quantity sold, as line items ----------------------- ?>
<?php $lines = $lines ?? []; ?>
<div class="panel"><h3 class="tab-sub" style="margin-top:0">Quantity sold</h3>
  <?php if ($lines): ?>
    <table class="kv"><tr><th>Item</th><th class="num">Qty</th><th>Unit</th></tr>
      <?php $tot = 0.0; foreach ($lines as $ln): $tot += (float)$ln['quantity']; ?>
        <tr><td><?= e($ln['description'] ?: '—') ?></td>
          <td class="num"><?= e(rtrim(rtrim(number_format((float)$ln['quantity'], 2, '.', ''), '0'), '.')) ?></td>
          <td><?= e(lk_options_or('charge_unit', CHARGE_UNITS)[$ln['unit']] ?? $ln['unit']) ?></td></tr>
      <?php endforeach; ?>
      <tr><th>Total</th><th class="num"><?= e(rtrim(rtrim(number_format($tot, 2, '.', ''), '0'), '.')) ?></th><th></th></tr>
    </table>
  <?php elseif (($c['qty_total'] ?? null) !== null && $c['qty_total'] !== ''): ?>
    <p class="muted" style="margin:0"><?= e(rtrim(rtrim(number_format((float)$c['qty_total'], 2, '.', ''), '0'), '.')) ?>
      <?= e(lk_options_or('charge_unit', CHARGE_UNITS)[$c['qty_unit'] ?? ''] ?? ($c['qty_unit'] ?: 'units')) ?> — recorded as a single total.</p>
  <?php else: ?>
    <p class="muted" style="margin:0">Not tracked by quantity.</p>
  <?php endif; ?>
</div>

<?php // ---- D-25 — amendments: two signatures, the old figures kept ------------
  $amendments = $amendments ?? [];
  if ($amendments): ?>
<div class="panel" id="amendments" style="margin-top:0">
  <h3 class="tab-sub" style="margin-top:0">Amendments</h3>
  <?php foreach ($amendments as $am): $pend = $am['status'] === 'PENDING'; ?>
    <div style="padding:8px 0;border-top:1px solid var(--line)">
      <span class="pill <?= $pend ? 'p-warn' : ($am['status'] === 'APPROVED' ? 'p-ok' : 'p-bad') ?>"><?= e(['PENDING' => 'Waiting for signatures', 'APPROVED' => 'Approved', 'REJECTED' => 'Rejected'][$am['status']] ?? $am['status']) ?></span>
      <b style="margin-left:6px"><?= e(contract_amendment_summary($am)) ?></b>
      <div class="muted" style="font-size:12.5px;margin-top:3px">
        Asked by <?= e($am['requested_by']) ?> on <?= e(fdate($am['requested_at'])) ?> — <?= e($am['reason']) ?>
        <?= trim((string)$am['endorsed_at']) !== '' ? ' · first signature by ' . e($am['endorsed_by']) . ' on ' . e(fdate($am['endorsed_at'])) : '' ?>
        <?= trim((string)$am['decided_at']) !== '' ? ' · ' . strtolower(e($am['status'])) . ' by ' . e($am['decided_by']) . ' on ' . e(fdate($am['decided_at'])) . ($am['decision_note'] !== '' ? ' — ' . e($am['decision_note']) : '') : '' ?>
      </div>
      <?php if ($pend): ?>
        <div style="margin-top:8px"><?php $sg = contract_amend_stage($c, $am); $sgId = (int)$c['id']; $sgKind = 'amend'; include __DIR__ . '/_contract_sign.php'; ?></div>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php // ---- Field #3 — Edit / Delete this contract ------------------------ ?>
<?php if (!empty($canEditContract)): ?>
<details class="panel" style="margin-top:0">
  <summary class="btn small secondary" style="display:inline-block">✎ Edit contract</summary>
  <form method="post" action="/contract-edit" class="inline-add" style="margin-top:12px">
    <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
    <div class="ff"><label>Contract number <span class="muted">— corrected below, not here</span></label>
      <input class="form-control" value="<?= e($c['contract_number'] ?: '—') ?>" disabled>
      <small class="muted">The number is the reference every <?= e(Tl('call')) ?>, job and invoice is filed under, so it is changed on its own — see &ldquo;Correct the contract number&rdquo; below.</small></div>
    <div class="ff"><label>Title</label><input class="form-control" name="title" value="<?= e($c['title'] ?? '') ?>"></div>
    <div class="ff"><label><?= e(T('sbu')) ?></label><select class="form-control searchable" name="sbu"><option value="">—</option><?php foreach (lk_options_or('sbu', OPS_SBUS) as $k=>$v): ?><option value="<?= e($k) ?>" <?= (string)($c['sbu'] ?? '')===$k?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
    <div class="ff"><label>Value</label><input class="form-control" type="number" step="0.01" name="value" value="<?= e((string)($c['value'] ?? '')) ?>"></div>
    <div class="ff"><label>Start date</label><input class="form-control" type="date" name="start_date" value="<?= e($c['start_date'] ?? '') ?>"></div>
    <div class="ff"><label>End date</label><input class="form-control" type="date" name="end_date" value="<?= e($c['end_date'] ?? '') ?>"></div>
    <div class="ff ff-wide"><label>Notes</label><input class="form-control" name="notes" value="<?= e($c['notes'] ?? '') ?>"></div>
    <div class="ff ff-wide"><label>Quantity sold <span class="muted">— one line per item; edit, add or remove</span></label>
      <table class="grid cl-table"><thead><tr><th>Description</th><th style="width:110px">Qty</th><th style="width:160px">Unit</th><th style="width:34px"></th></tr></thead>
        <tbody data-cl-rows="edit">
          <?php $editRows = $lines ?: [['description'=>'','quantity'=>'','unit'=>(function_exists('default_charge_unit') ? default_charge_unit() : 'MANDAY')]]; foreach ($editRows as $ln): ?>
            <tr class="cl-row">
              <td><input class="form-control" name="cl_desc[]" value="<?= e($ln['description'] ?? '') ?>" placeholder="e.g. Third-party inspection"></td>
              <td><input class="form-control" type="number" step="0.01" min="0" name="cl_qty[]" value="<?= e((string)($ln['quantity'] ?? '')) ?: '' ?>"></td>
              <td><select class="form-control" name="cl_unit[]"><?php foreach (lk_options_or('charge_unit', CHARGE_UNITS) as $k=>$v): ?><option value="<?= e($k) ?>" <?= (string)($ln['unit'] ?? (function_exists('default_charge_unit') ? default_charge_unit() : 'MANDAY'))===$k?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?></select></td>
              <td><button type="button" class="btn small secondary cl-del" title="Remove line">✕</button></td>
            </tr>
          <?php endforeach; ?>
        </tbody></table>
      <button type="button" class="btn small secondary cl-add" data-cl-rows="edit">+ Add line</button>
    </div>
    <?php if ($os === 'OPEN'): ?>
    <div class="ff ff-wide"><label for="amend_reason">Reason for the amendment <span class="muted">— needed only if you change the value, dates or quantities</span></label>
      <input class="form-control" id="amend_reason" name="amend_reason" maxlength="400" placeholder="For example: customer extended the work by three months, PO amendment 2">
      <small class="muted">This contract is open, so new figures are an amendment: <?= e(contract_rule_sentence(true)) ?>. Until then it keeps its current figures.</small></div>
    <?php endif; ?>
    <button class="btn small" type="submit">Save changes</button>
  </form>
  <?php // ---- Point 1 — correct a contract number that was typed wrongly ------
        //  This used to be impossible, and the reason given was that the number is
        //  the reference everything else is filed under. That is true, and it is
        //  exactly why it has to be correctable: a wrong number, left wrong, is
        //  carried by every invoice for the life of the contract. So the correction
        //  moves the contract AND everything filed under it, together, in one go.
        //  What it will not do is merge two contracts — that is a different
        //  decision and it is refused rather than guessed at. ?>
  <div class="panel" style="margin-top:12px;background:var(--soft)">
    <b>Correct the contract number</b>
    <p class="muted" style="margin:4px 0 8px">
      <?php $impact = $renumberImpact ?? []; ?>
      <?php if ($impact): ?>
        Everything filed under <b><?= e($c['contract_number']) ?></b> moves with it:
        <?= e(implode(', ', array_map(fn($k, $n) => $n . ' ' . $k, array_keys($impact), $impact))) ?>.
        Nothing is left behind and nothing is lost.
      <?php else: ?>
        Nothing is filed under this number yet, so correcting it affects only the contract itself.
      <?php endif; ?>
    </p>
    <form method="post" action="/contract-renumber" class="inline-add"
          <?php // The number goes into the JS string through json_encode, not by
                //  interpolation: a client-typed number containing an apostrophe
                //  would otherwise close the string and the confirm would never fire,
                //  so the form would submit unconfirmed. ?>
          onsubmit="return confirm(<?= e(json_encode('Change ' . ($c['contract_number'] ?: 'this contract') . ' to the number you typed, and move everything filed under it? The old number will no longer exist.')) ?>)">
      <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
      <div class="ff"><label>Corrected number</label>
        <input class="form-control" name="contract_number" required
               maxlength="<?= defined('CONTRACT_NO_MAX') ? (int)CONTRACT_NO_MAX : 40 ?>"
               placeholder="<?= e($c['contract_number'] ?: 'the right number') ?>"></div>
      <div class="ff"><label>Why <span class="muted">— kept on the record</span></label>
        <input class="form-control" name="reason" placeholder="e.g. typed 0142, the client's PO says 0124"></div>
      <button class="btn small secondary" type="submit">Correct the number</button>
    </form>
  </div>

  <form method="post" action="/contract-delete" style="margin-top:12px"
        onsubmit="return confirm(<?= e(json_encode('Delete contract ' . ($c['contract_number'] ?: '') . '? This cannot be undone. (Only possible while no ' . Tlp('call') . '/jobs or POs are under it.)')) ?>)">
    <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
    <button class="btn small danger" type="submit">Delete contract</button>
    <span class="muted" style="font-size:12px;margin-left:6px">Blocked once work or a PO is recorded under it — close it instead.</span>
  </form>
</details>
<script>
(function () {
  document.addEventListener('click', function (e) {
    var add = e.target.closest && e.target.closest('.cl-add');
    if (add) {
      var body = document.querySelector('tbody[data-cl-rows="' + add.getAttribute('data-cl-rows') + '"]');
      if (!body) return; var last = body.querySelector('.cl-row:last-child'); if (!last) return;
      var row = last.cloneNode(true);
      Array.prototype.forEach.call(row.querySelectorAll('input'), function (i) { i.value = ''; });
      body.appendChild(row); return;
    }
    var del = e.target.closest && e.target.closest('.cl-del');
    if (del) { var tb = del.closest('tbody');
      if (tb && tb.querySelectorAll('.cl-row').length > 1) del.closest('.cl-row').remove();
      else { var r = del.closest('.cl-row'); if (r) Array.prototype.forEach.call(r.querySelectorAll('input'), function (i) { i.value = ''; }); } }
  });
})();
</script>
<?php endif; ?>

<?php // Universal man-day / man-month billing — this contract's billing terms (its jobs inherit them).
      if (function_exists('billunit_terms_form_html')): ?>
<div class="panel" id="billing"><h3 class="tab-sub" style="margin-top:0">Billing terms</h3>
  <?= billunit_terms_form_html('/contract-billing', ['contract_id' => (int)$c['id']], (string)($c['billing_triggers'] ?? ''), (string)(($c['billing_period'] ?? '') ?: 'MONTHLY'),
        billunit_can_set_contract_terms() && !(function_exists('contract_pending_amendment') && contract_pending_amendment((int)$c['id'])),
        'Every ' . Tl('job') . ' under this contract follows these terms unless its work order or the ' . Tl('job') . ' sets its own. Nothing ticked: a deployment bills month by month, man-day work at closure.',
        strtoupper((string)($c['open_status'] ?? '') ?: 'OPEN') === 'OPEN'
          ? 'This contract is open (signed off). A change to its billing terms is an amendment — ' . contract_rule_sentence(true) . ' — and the current terms stay in force until then.' : '') ?>
  <?php if (function_exists('contract_pending_amendment') && contract_pending_amendment((int)$c['id'])): ?>
    <p class="muted" style="font-size:12.5px;margin:8px 0 0">An amendment is waiting for its signatures (<a href="#amendments">see it</a>) — the billing terms can be changed again once it is decided.</p>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php // Billing by milestones (owner, 12 Nov 2026): the won quotation's schedule,
      // marked reached by the coordinator or a manager, then billed by Finance.
      if (function_exists('ms_rows_contract')):
        ms_contract_ensure($c);
        $cMs = ops_one("SELECT * FROM partner_contracts WHERE id=?", [(int)$c['id']]) ?: $c;
        $msMode = 'contract'; $msBase = ms_contract_base($cMs);
        $msRows = ms_with_amounts(ms_rows_contract((int)$c['id']), $msBase);
        $msRet = (float)($cMs['ms_retention_pct'] ?? 0);
        $msCanEdit = ms_can_edit_contract(); $msCanMark = ms_can_mark($cMs); $msOpen = ms_contract_open($cMs);
        $msAmend = $msOpen; $msPendingAmend = function_exists('contract_pending_amendment') && (bool)contract_pending_amendment((int)$c['id']);
        $msAction = '/contract-milestones'; $msHidden = ['contract_id' => (int)$c['id']];
        $msShowMoney = !empty($canSeeMoney); $msRetSummary = $msRet > 0 ? ms_contract_retention($cMs) : null;
        //  Drawn in its OWN scope: the piece has working names of its own ($st, $r, $i …)
        //  and, included bare, its "$st" replaced this page's status — which hid the
        //  whole "Won — contract registration" panel on any quotation with a schedule.
        if ($msRows || $msCanEdit) (static function (array $__page) { extract($__page); include __DIR__ . '/_milestones.php'; })(get_defined_vars());
      endif; ?>

<?php // ---- Source quotation ---------------------------------------------- ?>
<?php if ($quote): ?>
<div class="panel"><h3 class="tab-sub" style="margin-top:0">Quotation</h3>
  <table class="kv"><tr><th>Quote</th><th>Status</th><?php if ($canSeeMoney): ?><th class="num">Value</th><?php endif; ?><th></th></tr>
    <tr><td><b><?= e($quote['quote_no']) ?><?= (int)$quote['rev']?' r'.(int)$quote['rev']:'' ?></b><?= $quote['subject']?' — '.e($quote['subject']):'' ?></td>
      <td><span class="pill p-mut"><?= e($quote['status']) ?></span></td>
      <?php if ($canSeeMoney): ?><td class="num"><?= e(cur_sym()) ?><?= nf((float)$quote['total_amount'],0) ?></td><?php endif; ?>
      <td class="num"><a class="btn small secondary" href="/quote?id=<?= (int)$quote['id'] ?>">Open →</a></td></tr>
  </table>
</div>
<?php endif; ?>

<?php // ---- Purchase orders ----------------------------------------------- ?>
<?php if ($pos): ?>
<div class="panel"><h3 class="tab-sub" style="margin-top:0">Purchase orders <span class="muted">(<?= count($pos) ?>)</span></h3>
  <table class="dt"><thead><tr><th>PO number</th><th>Title</th><?php if ($canSeeMoney): ?><th class="num">Value</th><?php endif; ?><th>Period</th><th></th></tr></thead><tbody>
  <?php foreach ($pos as $p): ?>
    <tr><td><b><?= e($p['po_number'] ?: '—') ?></b></td><td><?= e($p['title'] ?: '—') ?></td>
      <?php if ($canSeeMoney): ?><td class="num"><?= (float)$p['value'] ? e(cur_sym()).nf((float)$p['value'],0) : '—' ?></td><?php endif; ?>
      <td class="muted"><?= e(trim(($p['start_date'] ?: '').' → '.($p['end_date'] ?: ''), ' →')) ?: '—' ?></td>
      <td class="num"><a class="btn small secondary" href="/po?id=<?= (int)$p['id'] ?>">Open →</a></td></tr>
  <?php endforeach; ?>
  </tbody></table>
</div>
<?php endif; ?>

<?php // ---- Inspection calls ---------------------------------------------- ?>
<div class="panel"><h3 class="tab-sub" style="margin-top:0"><?= e(ucfirst(Tlp('call'))) ?> raised under this contract <span class="muted">(<?= count($calls) ?>)</span></h3>
  <?php if ($calls): ?>
  <table class="dt"><thead><tr><th><?= e(ucfirst(Tl('call'))) ?></th><th>Status</th><th>Type</th><th class="num"><?= e(ucfirst(Tlp('job'))) ?></th><?php if ($canSeeMoney): ?><th class="num">Invoiced</th><?php endif; ?><th></th></tr></thead><tbody>
  <?php foreach ($calls as $cl): ?>
    <tr><td><b><?= e($cl['call_code']) ?></b> <span class="muted"><?= e($cl['created_at'] ? substr($cl['created_at'],0,10) : '') ?></span></td>
      <td><span class="pill p-mut"><?= e($cl['status']) ?></span></td>
      <td><?= e($cl['inspection_type'] ? (INSPECTION_TYPES[$cl['inspection_type']] ?? $cl['inspection_type']) : '—') ?></td>
      <td class="num"><?= (int)$cl['job_count'] ?></td>
      <?php if ($canSeeMoney): ?><td class="num"><?= (float)$cl['invoiced'] ? e(cur_sym()).nf((float)$cl['invoiced'],0) : '—' ?></td><?php endif; ?>
      <td class="num"><a class="btn small secondary" href="/call?id=<?= (int)$cl['id'] ?>">Open →</a></td></tr>
  <?php endforeach; ?>
  </tbody></table>
  <?php else: ?><p class="muted" style="margin:0"><?= $os==='OPEN' ? 'No '.e(Tlp('call')).' raised yet — raise one from the contract.' : 'This contract is not open yet, so no '.e(Tlp('call')).' can be raised.' ?></p><?php endif; ?>
</div>

<?php // ---- Jobs ----------------------------------------------------------- ?>
<?php if ($jobs): ?>
<div class="panel"><h3 class="tab-sub" style="margin-top:0"><?= e(ucfirst(Tlp('job'))) ?> <span class="muted">(<?= count($jobs) ?>)</span></h3>
  <table class="dt"><thead><tr><th><?= e(ucfirst(Tl('job'))) ?></th><th><?= e(ucfirst(Tl('call'))) ?></th><th><?= e(ucfirst(Tl('engineer'))) ?></th><th>Stage</th><th class="num"><?= e(ucfirst(Tlp('report'))) ?></th><th></th></tr></thead><tbody>
  <?php foreach ($jobs as $j): ?>
    <tr><td><b><?= e($j['job_code']) ?></b><?= !empty($j['closed_flag']) ? ' <span class="pill p-ok">closed</span>' : '' ?></td>
      <td class="muted"><?= e($j['call_code'] ?: '—') ?></td>
      <td><?= e($j['inspector_name'] ?: 'Unassigned') ?></td>
      <td><?= e(function_exists('job_stage_label') ? job_stage_label($j) : '—') ?></td>
      <td class="num"><?= (int)$j['report_count'] ?></td>
      <td class="num"><a class="btn small secondary" href="/job?id=<?= (int)$j['id'] ?>">Open →</a></td></tr>
  <?php endforeach; ?>
  </tbody></table>
</div>
<?php endif; ?>

<?php // ---- Reports -------------------------------------------------------- ?>
<?php if ($reports): ?>
<div class="panel"><h3 class="tab-sub" style="margin-top:0"><?= e(ucfirst(Tlp('report'))) ?> <span class="muted">(<?= count($reports) ?>)</span></h3>
  <table class="dt"><thead><tr><th>IRN</th><th>Format</th><th><?= e(ucfirst(Tl('job'))) ?></th><th>Status</th><th></th></tr></thead><tbody>
  <?php foreach ($reports as $r): ?>
    <tr><td><b><?= e($r['irn'] ?: '—') ?></b></td>
      <td><?= e(deliverable_options()[$r['type_code']] ?? $r['type_code']) ?></td>
      <td class="muted"><?= e($r['job_code'] ?: '—') ?></td>
      <td><span class="pill <?= !empty($r['finalized']) ? 'p-ok' : 'p-mut' ?>"><?= e(!empty($r['finalized']) ? 'issued' : strtolower((string)($r['status'] ?: 'draft'))) ?></span></td>
      <td class="num"><a class="btn small secondary" href="/document?id=<?= (int)$r['id'] ?>">Open →</a></td></tr>
  <?php endforeach; ?>
  </tbody></table>
</div>
<?php endif; ?>

<?php // Phase 2 §25 — the whole engagement (quotes → calls → jobs → reports → invoices) under this contract_number. ?>
<?php if (function_exists('engagement_render')) engagement_render($c['contract_number'] ?? '', (int)($c['partner_id'] ?? 0)); ?>
