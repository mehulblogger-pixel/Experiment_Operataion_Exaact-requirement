<div class="master-head">
  <div><h1>SLA targets</h1>
    <p class="sub" style="margin:2px 0 0">Turnaround targets, in days, for each stage of a service. Set a
      <strong>default</strong> (client “— all —”) and, where a contract demands it, a per-client override. Nothing is
      hard-coded — a stage with no target simply shows “N/A” on the call.</p></div>
</div>

<section class="card" style="margin-bottom:16px" id="sla-form">
  <h2 style="margin:0 0 4px" data-sla-title>Add a target</h2>
  <p class="muted" style="margin:0 0 10px;font-size:12.5px">Press <b>✎ Edit</b> on a row below to change it. Saving the
    same client and stage again replaces the number — every change is kept in the History.</p>
  <form method="post" action="/sla-targets" style="display:flex;gap:8px;flex-wrap:wrap;align-items:end">
    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
    <div class="ff"><label>Client</label>
      <select class="form-control" name="client_id">
        <option value="0">— all clients (default) —</option>
        <?php foreach ($clients as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['display_name'] ?? $c['legal_name'] ?? ('#'.$c['id'])) ?></option><?php endforeach; ?>
      </select></div>
    <div class="ff"><label>Stage</label>
      <select class="form-control" name="stage"><?php foreach ($stages as $k=>$v): ?><option value="<?= e($k) ?>"><?= e($v) ?></option><?php endforeach; ?></select></div>
    <div class="ff"><label>Target (days)</label><input class="form-control" type="number" name="target_days" min="0" value="7" style="width:110px" required></div>
    <div class="ff"><label>Note</label><input class="form-control" name="note" placeholder="Optional"></div>
    <div class="ff" style="display:flex;gap:6px"><button class="btn" type="submit" data-sla-save>Save target</button>
      <button class="btn ghost" type="button" data-sla-cancel hidden>Cancel</button></div>
  </form>
</section>

<section class="card">
  <h2 style="margin:0 0 10px">Current targets</h2>
  <table class="grid">
    <tr><th>Client</th><th>Stage</th><th>Target (days)</th><th>Note</th><th>Last changed</th><th></th></tr>
    <?php foreach ($rows as $r): ?>
    <tr>
      <td><?= e($r['client_id'] ? ($r['client_name'] ?: ('#'.$r['client_id'])) : '— all (default) —') ?></td>
      <td><?= e($stages[$r['stage']] ?? $r['stage']) ?></td>
      <td><b><?= (int)$r['target_days'] ?></b></td>
      <td><?= e($r['note']) ?></td>
      <td class="muted"><?= e(trim((string)($r['updated_by'] ?? '')) !== '' ? $r['updated_by'] : '—') ?><?= !empty($r['updated_at']) ? ' · ' . e(fdate(substr((string)$r['updated_at'], 0, 10))) : '' ?></td>
      <td style="white-space:nowrap"><button class="btn small" type="button" data-sla-edit
            data-client="<?= (int)$r['client_id'] ?>" data-stage="<?= e($r['stage']) ?>" data-days="<?= (int)$r['target_days'] ?>" data-note="<?= e($r['note']) ?>">✎ Edit</button>
        <form method="post" action="/sla-targets" onsubmit="return confirm('Remove this target?');" style="margin:0;display:inline">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="do" value="del"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
        <button class="btn small secondary" type="submit">Remove</button></form></td>
    </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6">No targets yet — add a default set above.</td></tr><?php endif; ?>
  </table>
</section>
<script>
(function () {
  //  Owner, 10 Dec 2026 (V68-G) — "SLA targets once saved cannot be edited": ✎ Edit fills the form
  //  above with the row; Save replaces it (the same client + stage), Cancel puts the form back.
  var box = document.getElementById('sla-form'); if (!box) return;
  var f = box.querySelector('form'), title = box.querySelector('[data-sla-title]'),
      save = box.querySelector('[data-sla-save]'), cancel = box.querySelector('[data-sla-cancel]');
  function lock(on) { f.client_id.style.pointerEvents = f.stage.style.pointerEvents = on ? 'none' : '';
    f.client_id.tabIndex = f.stage.tabIndex = on ? -1 : 0; f.client_id.style.opacity = f.stage.style.opacity = on ? '.7' : ''; }
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-sla-edit]');
    if (b) {
      f.client_id.value = b.dataset.client; f.stage.value = b.dataset.stage;
      f.target_days.value = b.dataset.days; f.note.value = b.dataset.note || '';
      title.textContent = 'Change a target'; save.textContent = 'Save change'; cancel.hidden = false; lock(true);
      box.scrollIntoView({ behavior: 'smooth', block: 'start' }); f.target_days.focus(); f.target_days.select();
    }
    if (e.target.closest('[data-sla-cancel]')) {
      f.reset(); title.textContent = 'Add a target'; save.textContent = 'Save target'; cancel.hidden = true; lock(false);
    }
  });
})();
</script>
