<?php
  //  Owner, 6 Dec 2026 — "All data related to them shall be autofilled or drop down." Every list
  //  here is this client's own: its open contracts, each contract's own lines, the vendors on its
  //  own quotations / contracts / past calls, and those vendors' addresses. The client never picks an office.
  $p = $posted ?? [];
  $sel = fn($k, $v) => ((string)($p[$k] ?? '') === (string)$v) ? ' selected' : '';
  $lab = 'display:block;font-size:13px;color:var(--muted);margin:14px 0 5px';
?>
<h2 class="ptitle">Ask us for an inspection</h2>
<p class="plead">Pick what you need and when. A coordinator of the office that looks after your order picks it up,
  works out the engineer, and comes back to you — this form does not book anybody, and nothing is charged by sending it.</p>

<?php if (!empty($err)): ?><div class="pmsg err"><?= e($err) ?></div><?php endif; ?>

<form method="post" action="/portal/request" class="pcard" style="max-width:640px" id="preq">
  <label style="<?= $lab ?>;margin-top:0" for="rct">Your contract / order</label>
  <select class="form-control" id="rct" name="contract_id">
    <option value="">— A new piece of work (no contract) —</option>
    <?php foreach ($contracts as $c): ?>
      <option value="<?= (int)$c['id'] ?>"<?= $sel('contract_id', $c['id']) ?>><?= e(trim($c['contract_number'] . (trim((string)$c['title']) !== '' ? ' — ' . $c['title'] : ''))) ?><?= trim((string)$c['end_date']) !== '' ? ' (valid to ' . e(fdate($c['end_date'])) . ')' : '' ?></option>
    <?php endforeach; ?>
  </select>

  <label style="<?= $lab ?>" for="rline">What is to be inspected *</label>
  <select class="form-control" id="rline" name="quote_line_id">
    <option value="">— pick —</option>
    <?php foreach ($contracts as $c): if (empty($lines[(int)$c['id']])) continue; ?>
      <optgroup label="<?= e($c['contract_number']) ?>" data-ct="<?= (int)$c['id'] ?>">
        <?php foreach ($lines[(int)$c['id']] as $l): ?><option value="<?= (int)$l['id'] ?>"<?= $sel('quote_line_id', $l['id']) ?>><?= e($l['label']) ?></option><?php endforeach; ?>
      </optgroup>
    <?php endforeach; ?>
  </select>
  <select class="form-control" id="rtype" name="inspection_type" style="margin-top:6px">
    <option value="">— pick —</option>
    <?php foreach ($types as $k => $v): ?><option value="<?= e($k) ?>"<?= $sel('inspection_type', $k) ?>><?= e($v) ?></option><?php endforeach; ?>
  </select>

  <div style="display:grid;gap:0 14px;grid-template-columns:repeat(auto-fit,minmax(220px,1fr))">
    <div>
      <label style="<?= $lab ?>" for="rven"><?= e(T('vendor')) ?> (where it is made) *</label>
      <select class="form-control" id="rven" name="vendor_id">
        <option value="">— pick —</option>
        <?php foreach ($vendors as $v): ?><option value="<?= (int)$v['id'] ?>"<?= $sel('vendor_id', $v['id']) ?>><?= e($v['name']) ?></option><?php endforeach; ?>
        <option value="OTHER"<?= $sel('vendor_id', 'OTHER') ?>>Other <?= e(Tl('vendor')) ?> — type the name</option>
      </select>
      <input class="form-control" id="rvo" name="vendor_other" maxlength="200" style="margin-top:6px"
             value="<?= e((string)($p['vendor_other'] ?? '')) ?>" placeholder="Name of the other <?= e(Tl('vendor')) ?> — our coordinator sets it up">
    </div>
    <div>
      <label style="<?= $lab ?>" for="rsite">Site (the <?= e(Tl('vendor')) ?>’s address)</label>
      <select class="form-control" id="rsite" name="site_address_id">
        <option value="">— pick —</option>
        <?php foreach ($vendors as $v): if (empty($sites[(int)$v['id']])) continue; ?>
          <optgroup label="<?= e($v['name']) ?>" data-ven="<?= (int)$v['id'] ?>">
            <?php foreach ($sites[(int)$v['id']] as $s): ?><option value="<?= (int)$s['id'] ?>"<?= $sel('site_address_id', $s['id']) ?>><?= e($s['label']) ?></option><?php endforeach; ?>
          </optgroup>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label style="<?= $lab ?>" for="rwhen">Wanted by *</label>
      <input class="form-control" id="rwhen" name="wanted_on" type="date" min="<?= e(date('Y-m-d')) ?>" value="<?= e((string)($p['wanted_on'] ?? '')) ?>" required>
    </div>
    <div>
      <span style="<?= $lab ?>">Who to speak to</span>
      <div class="pnote" style="padding:8px 0"><?= e(($who['name'] ?? '') ?: '—') ?><?= ($who['phone'] ?? '') !== '' ? ' · ' . e($who['phone']) : '' ?></div>
    </div>
  </div>

  <label style="<?= $lab ?>" for="rdet">Anything else we should know <span style="font-weight:400">(optional)</span></label>
  <textarea class="form-control" id="rdet" name="detail" rows="3" placeholder="e.g. quantity offered, access to the site"><?= e((string)($p['detail'] ?? '')) ?></textarea>

  <button class="btn" type="submit" style="margin-top:18px">Send it</button>
</form>
<script>
(function () {
  var ct = document.getElementById('rct'), line = document.getElementById('rline'), type = document.getElementById('rtype'),
      ven = document.getElementById('rven'), vo = document.getElementById('rvo'), site = document.getElementById('rsite');
  if (!ct || !line || !ven || !site) return;
  function showGroups(sel, attr, val) {
    var any = false;
    Array.prototype.forEach.call(sel.querySelectorAll('optgroup'), function (g) {
      var on = g.getAttribute(attr) === String(val); g.hidden = !on; g.disabled = !on; if (on) any = true;
    });
    var cur = sel.options[sel.selectedIndex]; if (cur && cur.parentNode.tagName === 'OPTGROUP' && cur.parentNode.disabled) sel.value = '';
    return any;
  }
  function onCt() { var has = showGroups(line, 'data-ct', ct.value); line.hidden = !has; line.disabled = !has; type.hidden = has; type.disabled = has; }
  function onVen() { vo.hidden = ven.value !== 'OTHER'; vo.required = ven.value === 'OTHER'; var has = showGroups(site, 'data-ven', ven.value); site.disabled = !has; }
  ct.addEventListener('change', onCt); ven.addEventListener('change', onVen); onCt(); onVen();
})();
</script>

<h3 class="ptitle" style="font-size:16px;margin-top:30px">What you have asked us</h3>
<?php if (!$rows): ?>
  <p class="pempty">Nothing yet.</p>
<?php else: ?>
<div class="pscroll"><table class="ptable">
  <thead><tr><th>Asked</th><th>What for</th><th>Where</th><th>Wanted by</th><th>Where it stands</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td><?= e(fdate(substr((string)$r['created_at'], 0, 10))) ?></td>
      <td><?= e($r['subject']) ?></td>
      <td><?= e($r['site'] ?: '—') ?></td>
      <td><?= e(fdate($r['wanted_on'])) ?></td>
      <td><?= e(PORTAL_REQ_STATUS[$r['status']] ?? $r['status']) ?>
        <?php if (!empty($r['reply'])): ?>
          <div class="pnote" style="margin-top:4px"><?= e($r['reply']) ?></div>
        <?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>
