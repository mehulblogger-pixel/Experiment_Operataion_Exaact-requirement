<?php
// V69 (owner, 10 Dec 2026) — "My impartiality declaration": the person declares for themselves,
// once a year and again whenever something changes. Phone-first: one question per card, two big
// buttons, and the company box only appears after a "Yes".
$d = $state['current'];
$post = $post ?? [];
$val = fn($k) => (string)($post[$k] ?? '');
$pName = fn($p) => ($p['display_name'] ?: $p['legal_name']);
?>
<style>
  .imd{max-width:720px}
  .imd-state{display:flex;gap:12px;align-items:center;flex-wrap:wrap;padding:14px 16px;border-radius:12px;border:1px solid var(--line);background:var(--card);margin-bottom:14px}
  .imd-state.ok{border-color:var(--ok-line);background:var(--ok-soft)}
  .imd-state.due{border-color:var(--warn-line);background:var(--warn-soft)}
  .imd-state .big{font-size:18px;font-weight:700}
  .imd-q{border:1px solid var(--line);border-radius:12px;background:var(--card);padding:14px 16px;margin:0 0 12px}
  .imd-q legend{float:left;width:100%;font-weight:700;padding:0;margin-bottom:10px;line-height:1.4}
  .imd-q legend + *{clear:both}
  .imd-q .n{display:inline-block;min-width:24px;color:var(--muted)}
  .imd-yn{display:flex;gap:8px}
  .imd-yn label{flex:1;display:flex;align-items:center;justify-content:center;gap:6px;min-height:48px;border:1px solid var(--line);border-radius:10px;font-weight:700;cursor:pointer;background:var(--card)}
  .imd-yn input{position:absolute;opacity:0;pointer-events:none}
  .imd-yn input:focus-visible + span{outline:2px solid var(--brand);outline-offset:3px}
  .imd-yn label:has(input:checked){background:var(--brand);border-color:var(--brand);color:var(--on-brand)}
  .imd-more{margin-top:12px;display:grid;gap:10px}
  .imd-more[hidden]{display:none}
  .imd-promise{display:flex;gap:10px;align-items:flex-start;font-weight:600;line-height:1.45}
  .imd-promise input{width:22px;height:22px;flex:none;margin-top:2px}
  .imd-save{display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-top:14px}
  @media (max-width:600px){ .imd-save .btn{width:100%;min-height:48px} }
  .imd-hist td{vertical-align:top}
</style>

<div class="master-head"><div><h1>My impartiality declaration</h1>
  <p class="sub" style="margin:2px 0 0">Once a year, and again the day anything changes. It protects you and the company:
    if you have a link with a company, we simply give that company's work to someone else.</p></div></div>

<div class="imd">
<?php if (!$insId): ?>
  <div class="msg-info">Your sign-in is not linked to an <?= e(Tl('engineer')) ?> record, so there is nothing to declare here.
    If you do inspections, ask your administrator to link your sign-in to your <?= e(Tl('engineer')) ?> record.</div>
<?php else: ?>

  <?php if ($d && !$state['remind']): ?>
    <div class="imd-state ok"><span class="big">✓ Declared on <?= e(fdate($d['declared_on'])) ?></span>
      <span>Valid to <?= e(fdate($state['valid_to'])) ?><?= !empty($d['has_conflicts']) ? ' · you declared a link — Quality has it' : ' · nothing to declare' ?></span></div>
  <?php elseif ($d): ?>
    <div class="imd-state due"><span class="big">⏳ Renew your declaration</span>
      <span>It runs out on <?= e(fdate($state['valid_to'])) ?> (<?= (int)$state['days_left'] ?> <?= (int)$state['days_left'] === 1 ? 'day' : 'days' ?> left).</span></div>
  <?php else: ?>
    <div class="imd-state due"><span class="big">✍️ Your declaration is due</span>
      <span>You have no declaration in force. It takes about a minute.</span></div>
  <?php endif; ?>

  <form method="post" action="/my-declaration" id="imd-form" novalidate>
    <?php $i = 0; foreach (IMP_SELF_QUESTIONS as $k => $qq): $i++; $a = $val('ans_' . $k); ?>
    <fieldset class="imd-q" data-q="<?= e($k) ?>">
      <legend><span class="n"><?= $i ?>.</span> <?= e($qq['q']) ?></legend>
      <div class="imd-yn">
        <label><input type="radio" name="ans_<?= e($k) ?>" value="no" required<?= $a === 'no' ? ' checked' : '' ?>><span>No</span></label>
        <label><input type="radio" name="ans_<?= e($k) ?>" value="yes"<?= $a === 'yes' ? ' checked' : '' ?>><span>Yes</span></label>
      </div>
      <div class="imd-more"<?= $a === 'yes' ? '' : ' hidden' ?>>
        <div class="ff" style="margin:0"><label for="who_<?= e($k) ?>">Which company?</label>
          <select class="form-control searchable" id="who_<?= e($k) ?>" name="who_<?= e($k) ?>">
            <option value="">— choose —</option>
            <?php foreach ($partners as $p): ?>
              <option value="<?= (int)$p['id'] ?>"<?= $val('who_' . $k) === (string)$p['id'] ? ' selected' : '' ?>><?= e($pName($p)) ?><?= $p['is_client'] && $p['is_vendor'] ? '' : ($p['is_client'] ? ' (client)' : ' (vendor)') ?></option>
            <?php endforeach; ?>
          </select></div>
        <div class="ff" style="margin:0"><label for="other_<?= e($k) ?>">Not in the list? Type its name</label>
          <input class="form-control" id="other_<?= e($k) ?>" name="other_<?= e($k) ?>" maxlength="150" value="<?= e($val('other_' . $k)) ?>"></div>
        <div class="ff" style="margin:0"><label for="why_<?= e($k) ?>">What is the link? <span class="muted">(a few words)</span></label>
          <textarea class="form-control" id="why_<?= e($k) ?>" name="why_<?= e($k) ?>" rows="2" maxlength="600" placeholder="e.g. my brother is a production engineer there"><?= e($val('why_' . $k)) ?></textarea></div>
      </div>
    </fieldset>
    <?php endforeach; ?>

    <fieldset class="imd-q">
      <legend><span class="n"><?= $i + 1 ?>.</span> My promise</legend>
      <label class="imd-promise"><input type="checkbox" name="promise" value="1" required<?= $val('promise') ? ' checked' : '' ?>>
        <span><?= e(IMP_SELF_PROMISE) ?></span></label>
    </fieldset>

    <div class="imd-save">
      <button class="btn" type="submit">✍️ Sign my declaration</button>
      <span class="muted">Signed as <strong><?= e(user_name(current_user())) ?></strong>, today <?= e(fdate(date('Y-m-d'))) ?>. Valid for a year.</span>
    </div>
  </form>

  <?php if ($history): ?>
  <div class="panel" style="margin-top:18px">
    <h3 class="tab-sub" style="margin-top:0">My earlier declarations <span class="muted">(kept for the record)</span></h3>
    <div class="tbl-scroll" style="overflow-x:auto">
    <table class="dt imd-hist">
      <thead><tr><th>Declared</th><th>Valid to</th><th>By</th><th>What was declared</th></tr></thead>
      <tbody>
      <?php foreach ($history as $h): ?>
        <tr><td><?= e(fdate($h['declared_on'])) ?></td><td><?= e($h['valid_to'] ? fdate($h['valid_to']) : '—') ?></td>
          <td><?= ($h['source'] ?? '') === 'SELF' ? 'Myself' : 'Recorded by ' . e($h['signed_name'] ?: 'a manager') ?></td>
          <td style="white-space:pre-line"><?= !empty($h['has_conflicts']) ? e($h['statement']) : '<span class="muted">Nothing to declare</span>' ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  </div>
  <?php endif; ?>
<?php endif; ?>
</div>

<script>
(function () {
  var f = document.getElementById('imd-form'); if (!f) return;
  f.querySelectorAll('fieldset[data-q]').forEach(function (fs) {
    var more = fs.querySelector('.imd-more');
    fs.querySelectorAll('input[type=radio]').forEach(function (r) {
      r.addEventListener('change', function () { more.hidden = !(r.value === 'yes' && r.checked); });
    });
  });
  f.addEventListener('submit', function (e) {
    var bad = null;
    f.querySelectorAll('fieldset[data-q]').forEach(function (fs) {
      var pick = fs.querySelector('input[type=radio]:checked');
      var ok = !!pick;
      if (ok && pick.value === 'yes') {
        var who = fs.querySelector('select').value, other = fs.querySelector('input[name^=other_]').value.trim(),
            why = fs.querySelector('textarea').value.trim();
        ok = (who !== '' || other !== '') && why !== '';
      }
      fs.style.borderColor = ok ? '' : 'var(--red)';
      if (!ok && !bad) bad = fs;
    });
    var pr = f.querySelector('input[name=promise]');
    if (!pr.checked && !bad) bad = pr.closest('fieldset');
    if (pr.closest('fieldset')) pr.closest('fieldset').style.borderColor = pr.checked ? '' : 'var(--red)';
    if (bad) { e.preventDefault(); bad.scrollIntoView({behavior: 'smooth', block: 'center'}); }
  });
})();
</script>
