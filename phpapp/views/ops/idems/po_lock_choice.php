<?php
// V67 (owner, 8 Dec 2026: "Relax the rule for PO LOCK") — a report for this P.O. on this work
// order is already approved / issued. Instead of refusing, ask: continue it as the next stage
// (recommended — the next report starts from everything already done), or start a new report
// anyway (recorded in the History), or open the existing one.
$lk = $lock; $act = $act ?? ['as' => ''];
$hidden = function ($name, $v) use (&$hidden) {
    if (is_array($v)) { foreach ($v as $k => $x) $hidden($name . '[' . $k . ']', $x); return; }
    echo '<input type="hidden" name="' . e($name) . '" value="' . e((string)$v) . '">';
};
?>
<div class="master-head"><div><h1>This P.O. already has an approved <?= e(Tl('report')) ?></h1>
  <p class="sub" style="margin:2px 0 0"><b><?= e($lk['irn']) ?></b> (<?= e(strtolower(IDEMS_STATUS[$lk['status']] ?? $lk['status'])) ?><?= !empty($lk['inspector_name']) ? ', by ' . e($lk['inspector_name']) : '' ?>) is the <?= e(Tl('report')) ?> of this type for P.O. <b><?= e($po) ?></b> on this <?= e(Tl('call')) ?>. What would you like to do?</p></div></div>

<div class="po-choice">
  <?php if (($act['as'] ?? '') !== ''): ?>
  <form method="post" action="/document-next-stage" class="panel po-opt po-rec">
    <input type="hidden" name="id" value="<?= (int)$lk['id'] ?>">
    <h3>⏭ Continue it as the next stage <span class="pill p-ok">recommended</span></h3>
    <p class="muted">The new <?= e(Tl('report')) ?> starts from everything in <?= e($lk['irn']) ?> — items, QAP activities, observations and hold points. Quantities passed so far move to “Previously passed”, so you type only this visit's Offered / Passed / Rejected / Hold.</p>
    <?php if ($act['as'] === 'INSPECTOR'): ?>
      <input type="hidden" name="job_id" value="<?= (int)($jobId ?: ($act['jobs'][0]['id'] ?? 0)) ?>">
    <?php else: ?>
      <label style="display:block;margin:4px 0">Inspector for this stage
        <select class="form-control" name="inspector_id" required style="max-width:320px">
          <?php foreach ($inspectors as $iv): ?><option value="<?= (int)$iv['id'] ?>" <?= (int)$iv['id'] === (int)$inspectorId ? 'selected' : '' ?>><?= e($iv['name']) ?></option><?php endforeach; ?>
        </select></label>
    <?php endif; ?>
    <button class="btn" type="submit">⏭ Continue from <?= e($lk['irn']) ?></button>
  </form>
  <?php endif; ?>
  <form method="post" action="/document-new" class="panel po-opt">
    <?php foreach ($posted as $k => $v) { if (in_array($k, ['_csrf', '_po_new'], true)) continue; $hidden($k, $v); } ?>
    <input type="hidden" name="_po_new" value="1">
    <h3>＋ Start a new <?= e(Tl('report')) ?> anyway</h3>
    <p class="muted">A fresh, empty <?= e(Tl('report')) ?> for the same P.O. — for example a different lot or item. It is recorded in the History that <?= e($lk['irn']) ?> already existed.</p>
    <button class="btn secondary" type="submit">Start a new <?= e(Tl('report')) ?></button>
  </form>
  <div class="panel po-opt">
    <h3>📄 Open <?= e($lk['irn']) ?></h3>
    <p class="muted">Read the existing <?= e(Tl('report')) ?>, or reissue it as a revision if something in it must change.</p>
    <a class="btn secondary" href="/document?id=<?= (int)$lk['id'] ?>">Open <?= e($lk['irn']) ?></a>
  </div>
</div>
<style>
.po-choice{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:12px;align-items:start}
.po-opt h3{margin:0 0 6px;font-size:16px}
.po-opt p{margin:0 0 10px;font-size:13px}
.po-rec{border:1px solid var(--ok)}
</style>
