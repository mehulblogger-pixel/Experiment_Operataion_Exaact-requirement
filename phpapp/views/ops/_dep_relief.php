<?php
//  Person leaving a long-term deputation (owner, 7 Dec 2026) — on the deputation's job page.
//  Record who is leaving and how the place is filled: a reliever from our own team
//  (stays in Operations) or a new person (a replacement hiring request that reaches
//  Recruitment only after the deputation's manager approves). lib/deprelief.php does the work.
//  Needs: $job (jobs row of a Resident / site posting).
if (!function_exists('dep_relief_rows_for_job') || empty($job['id'])) return;
$drJob  = dep_relief_job((int)$job['id']);
if (!$drJob) return;
$drRows = dep_relief_rows_for_job((int)$job['id']);
$drAct  = dep_relief_can_act($drJob) && (int)($drJob['closed_flag'] ?? 0) === 0;
$drFd   = fn($s) => $s ? date('d M Y', strtotime($s)) : '—';
$drPeople = ops_all("SELECT id, name FROM inspectors WHERE COALESCE(status,'ACTIVE')='ACTIVE' ORDER BY name") ?: [];
$drCoord = (int)($drJob['call_coordinator_id'] ?? 0);
?>
<div class="panel dr-panel" id="relief">
  <div class="ctitle" style="margin-top:0"><h3>🔄 Person leaving</h3></div>
  <p class="muted" style="margin-top:0">If someone on this deputation is leaving, record it here. Choose a <b>reliever from our own team</b>
    (Operations puts them on), or <b>recruit a new person</b> — Recruitment starts only after
    <?= $drCoord ? 'the coordinator of this deputation (' . e(call_coordinator_name(['coordinator_id' => $drCoord])) . ')' : 'the coordinator named on the ' . e(Tl('call')) ?>
    or the reporting manager of the person who records it approves.</p>
  <?php if (!$drCoord): ?>
    <div class="msg msg-warning">No coordinator is named on this <?= e(Tl('call')) ?>. A replacement can still be approved by the reporting manager of the person who records it.</div>
  <?php endif; ?>

  <?php foreach ($drRows as $x): [$sg, $sgc] = $x['stage']; $mayDecide = $x['status'] === 'OPEN' && $x['mode'] === 'RECRUIT' && in_array(strtoupper((string)($x['hreq']['status'] ?? '')), ['SUBMITTED', 'UNDER_REVIEW'], true) && dep_relief_may_decide($x); ?>
    <div class="dr-row">
      <b><?= e($x['leaving_name']) ?></b> — last day <?= e($drFd($x['last_day'])) ?> · <?= e(dep_relief_reasons()[$x['reason']] ?? $x['reason']) ?>
      · <?= e(DEP_RELIEF_MODES[$x['mode']] ?? $x['mode']) ?> <span class="pill <?= $sgc ?>"><?= e($sg) ?></span>
      <?php if ($x['note'] !== ''): ?><br><span class="muted"><?= e($x['note']) ?></span><?php endif; ?>
      <br><span class="muted">Recorded by <?= e($x['created_by']) ?> on <?= e($drFd(substr((string)$x['created_at'], 0, 10))) ?><?php
        if ($x['hreq']): ?> · <?= e($x['hreq']['req_no']) ?><?php endif;
        if ($x['status'] === 'OPEN' && $x['mode'] === 'RECRUIT' && in_array(strtoupper((string)($x['hreq']['status'] ?? '')), ['SUBMITTED', 'UNDER_REVIEW'], true)):
          $dn = dep_relief_decider_names($x); ?> · waiting for <?= e($dn ? implode(' or ', $dn) : 'nobody — name a coordinator on the call') ?><?php endif;
        if (($x['hreq']['status'] ?? '') === 'REJECTED' && trim((string)$x['hreq']['decision_note']) !== ''): ?> · refused by <?= e($x['hreq']['decided_by']) ?>: “<?= e($x['hreq']['decision_note']) ?>”<?php endif;
        if ($x['status'] !== 'OPEN' && $x['close_note'] !== ''): ?> · <?= e($x['close_note']) ?><?php endif; ?></span>
      <?php if ($x['status'] === 'OPEN' && ($mayDecide || $drAct)): ?>
      <div class="dr-acts">
        <?php if ($mayDecide): ?>
          <form method="post" action="/dep-relief-decide">
            <input type="hidden" name="id" value="<?= (int)$x['id'] ?>"><input type="hidden" name="back" value="job">
            <label class="sr-only" for="drd-<?= (int)$x['id'] ?>">Note</label>
            <input class="form-control" id="drd-<?= (int)$x['id'] ?>" name="note" maxlength="400" placeholder="Note (required to refuse)">
            <button class="btn small" name="decision" value="approve" type="submit">Approve hiring</button>
            <button class="btn small secondary" name="decision" value="reject" type="submit">Refuse</button>
          </form>
        <?php endif; ?>
        <?php if ($drAct): ?>
          <details><summary class="btn small secondary">Mark covered</summary>
            <form method="post" action="/dep-relief-cover" class="dr-form" style="margin-top:8px">
              <input type="hidden" name="id" value="<?= (int)$x['id'] ?>"><input type="hidden" name="back" value="job">
              <div class="ff"><label for="drr-<?= (int)$x['id'] ?>">Who takes over</label>
                <select class="form-control searchable" name="reliever_inspector_id" id="drr-<?= (int)$x['id'] ?>" required><option value="">— choose —</option>
                  <?php foreach ($drPeople as $p) if ((int)$p['id'] !== (int)$x['leaving_inspector_id']): ?><option value="<?= (int)$p['id'] ?>"><?= e($p['name']) ?></option><?php endif; ?></select></div>
              <div class="ff"><label for="drf-<?= (int)$x['id'] ?>">From</label><input class="form-control" type="date" name="covered_from" id="drf-<?= (int)$x['id'] ?>" required value="<?= e($x['last_day']) ?>"></div>
              <div class="ff"><label for="drn-<?= (int)$x['id'] ?>">Note</label><input class="form-control" name="note" id="drn-<?= (int)$x['id'] ?>" maxlength="300"></div>
              <div class="ff"><button class="btn small" type="submit">Save</button></div>
            </form>
            <small class="muted">Change the <?= e(Tl('engineer')) ?> on this <?= e(Tl('job')) ?> itself with Change engineer / Re-assign — this only records that the place is filled.</small>
          </details>
          <details><summary class="btn small secondary">Not leaving after all</summary>
            <form method="post" action="/dep-relief-cancel" style="margin-top:8px">
              <input type="hidden" name="id" value="<?= (int)$x['id'] ?>"><input type="hidden" name="back" value="job">
              <label class="sr-only" for="drc-<?= (int)$x['id'] ?>">Why</label>
              <input class="form-control" id="drc-<?= (int)$x['id'] ?>" name="why" maxlength="300" required placeholder="Why — e.g. resignation withdrawn">
              <button class="btn small danger" type="submit">Cancel this</button>
            </form>
          </details>
        <?php endif; ?>
      </div>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>

  <?php if ($drAct): ?>
    <details><summary class="btn small">+ Record a person leaving</summary>
      <form method="post" action="/dep-relief-raise" class="dr-form" style="margin-top:10px">
        <input type="hidden" name="job_id" value="<?= (int)$drJob['id'] ?>"><input type="hidden" name="back" value="job">
        <div class="ff"><label for="drl">Who is leaving *</label>
          <select class="form-control searchable" name="leaving_inspector_id" id="drl" required><option value="">— choose —</option>
            <?php foreach ($drPeople as $p): ?><option value="<?= (int)$p['id'] ?>"<?= (int)$p['id'] === (int)($drJob['inspector_id'] ?? 0) ? ' selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach; ?></select></div>
        <div class="ff"><label for="drd">Last working day here *</label><input class="form-control" type="date" name="last_day" id="drd" required></div>
        <div class="ff"><label for="drw">Why *</label><select class="form-control" name="reason" id="drw" required><option value="">— choose —</option>
          <?php foreach (dep_relief_reasons() as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?></select></div>
        <div class="ff"><label for="drm">How will the place be filled? *</label><select class="form-control" name="mode" id="drm" required><option value="">— choose —</option>
          <?php foreach (DEP_RELIEF_MODES as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?></select></div>
        <div class="ff ff-wide"><label for="drt">Note</label><input class="form-control" name="note" id="drt" maxlength="500" placeholder="e.g. resigned on 10 Mar, serving notice; client wants the same discipline"></div>
        <div class="ff"><button class="btn" type="submit">Save</button></div>
      </form>
    </details>
  <?php elseif (!$drRows): ?>
    <p class="muted" style="margin:0">Nobody is recorded as leaving.</p>
  <?php endif; ?>
</div>
