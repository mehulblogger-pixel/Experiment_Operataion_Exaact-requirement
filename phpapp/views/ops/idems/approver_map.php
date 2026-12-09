<?php
// Approver mapping — who approves each person's reports.
// RPT-08 / RPT-09 (owner, 9 Dec 2026): grouped by office; every list offers only people POSTED to
// that office who may approve reports; "Goes to now" says who a report reaches today and why; one
// step sets an approver for everyone of an office who has none; another office's approver is red.
$uname = function ($u) { if (!$u) return ''; return trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? '')) ?: (string)($u['username'] ?? ''); };
$today = date('Y-m-d');
$totalPeople = 0; $totalNone = 0;
foreach ($byOffice as $o => $list) foreach ($list as $r) { $totalPeople++; if (!idems_inspector_approver((int)$r['inspector_id'])) $totalNone++; }
?>
<div class="master-head"><div><h1>Approver mapping</h1>
  <p class="sub" style="margin:2px 0 0">Who approves each person's <?= e(Tlp('report')) ?>. Only people of the same office who may approve <?= e(Tlp('report')) ?> can be picked. With nobody set here, the <?= e(Tl('report')) ?> goes to the person's reporting manager.</p></div>
<?php if (function_exists('apsetup_strip')) echo apsetup_strip('approvermap'); ?>
  <a class="btn secondary" href="/idems-approval-rules">Approval rules →</a>
</div>

<div class="panel am-bar">
  <input class="form-control" type="search" id="am-q" placeholder="Search a name or employee code…" aria-label="Search people">
  <div class="am-chips" role="group" aria-label="Office">
    <button type="button" class="am-chip<?= $pick ? '' : ' on' ?>" data-off="">All offices · <?= (int)$totalPeople ?></button>
    <?php foreach ($byOffice as $o => $list): ?>
      <button type="button" class="am-chip<?= $pick === (int)$o ? ' on' : '' ?>" data-off="<?= (int)$o ?>"><?= e($o ? ($offices[$o] ?? ('Office ' . $o)) : 'No office set') ?> · <?= count($list) ?></button>
    <?php endforeach; ?>
  </div>
  <label class="am-none"><input type="checkbox" id="am-none"> Only people with no approver <span class="pill <?= $totalNone ? 'p-bad' : 'p-ok' ?>"><?= (int)$totalNone ?></span></label>
</div>

<?php foreach ($byOffice as $o => $list):
  $offName = $o ? ($offices[$o] ?? ('Office ' . $o)) : 'No office set';
  $ok = $approvers[$o] ?? [];
  $none = 0; foreach ($list as $r) if (!idems_inspector_approver((int)$r['inspector_id'])) $none++;
  $opts = function ($sel) use ($ok, $users, $uname, $offices) {
      $h = '<option value="">— nobody —</option>';
      if ($sel && !isset($ok[(int)$sel]) && isset($users[(int)$sel])) {
          $u = $users[(int)$sel]; $uo = (int)($u['home_office_id'] ?? 0);
          $h .= '<option value="' . (int)$sel . '" selected>' . e($uname($u)) . ' — ' . e($uo ? ($offices[$uo] ?? 'another office') : 'no office') . ' (change this)</option>';
      }
      foreach ($ok as $id => $u) $h .= '<option value="' . (int)$id . '"' . ((int)$sel === (int)$id ? ' selected' : '') . '>' . e($uname($u)) . ' · ' . e(ORG_ROLES[$u['role']] ?? $u['role']) . '</option>';
      return $h;
  }; ?>
<section class="panel am-office" data-off="<?= (int)$o ?>">
  <div class="am-ohead">
    <h3><?= e($offName) ?> <span class="muted">· <?= count($list) ?> <?= count($list) === 1 ? 'person' : 'people' ?><?= $none ? ' · <b class="am-red">' . (int)$none . ' with no approver</b>' : '' ?></span></h3>
    <?php if ($none && $ok): ?>
    <form method="post" action="/approver-map" class="am-bulk">
      <input type="hidden" name="bulk_office" value="<?= (int)$o ?>"><input type="hidden" name="_office" value="<?= (int)$o ?>">
      <span>Everyone here with no approver goes to</span>
      <select class="form-control" name="bulk_approver" required><option value="">— pick —</option><?php foreach ($ok as $id => $u): ?><option value="<?= (int)$id ?>"><?= e($uname($u)) ?></option><?php endforeach; ?></select>
      <button class="btn small" type="submit">Apply to <?= (int)$none ?></button>
    </form>
    <?php endif; ?>
  </div>
  <?php if (!$ok): ?>
    <p class="am-warn">Nobody posted to <?= e($offName) ?> may approve <?= e(Tlp('report')) ?> yet. Give the report review right to the right people in <a href="/who-can">Who can do what</a>, and set their office in Admin → Users.</p>
  <?php endif; ?>
  <?php foreach ($list as $r):
    $iid = (int)$r['inspector_id']; $fid = 'apf-' . $iid;
    $now = (int)(idems_inspector_approver($iid) ?: 0);
    $inCover = !empty($r['temp_user_id']) && $r['temp_from'] && $r['temp_to'] && $today >= $r['temp_from'] && $today <= $r['temp_to'];
    $why = !$now ? '' : ($inCover ? 'leave cover until ' . fdate($r['temp_to']) : (!empty($r['approver_user_id']) ? 'set here' : 'reporting manager'));
    $nowU = $users[$now] ?? null; $nowOff = (int)($nowU['home_office_id'] ?? 0);
    $other = $now && $o && $nowOff !== (int)$o; ?>
  <div class="am-row" data-name="<?= e(strtolower($r['inspector_name'] . ' ' . $r['emp_code'])) ?>" data-none="<?= $now ? '0' : '1' ?>">
    <form id="<?= $fid ?>" method="post" action="/approver-map"><input type="hidden" name="inspector_id" value="<?= $iid ?>"><input type="hidden" name="_office" value="<?= (int)$o ?>"></form>
    <div class="am-who">
      <b><?= e($r['inspector_name']) ?></b><?= $r['emp_code'] ? ' <span class="muted">' . e($r['emp_code']) . '</span>' : '' ?>
      <div class="am-now">
        <?php if (!$now): ?><span class="pill p-bad">Goes to nobody — pick an approver</span>
        <?php else: ?>Goes to now: <b><?= e($uname($nowU)) ?></b> <span class="muted">(<?= e($why) ?>)</span><?php endif; ?>
      </div>
      <?php if ($other): ?><div class="am-red" style="font-size:12px"><?= e($uname($nowU)) ?> is posted to <?= e($offices[$nowOff] ?? 'another office') ?> — pick someone from <?= e($offName) ?>.</div><?php endif; ?>
    </div>
    <label class="am-f"><span>Approver</span><select class="form-control" form="<?= $fid ?>" name="approver_user_id"><?= $opts($r['approver_user_id']) ?></select></label>
    <label class="am-f"><span>Leave cover</span><select class="form-control" form="<?= $fid ?>" name="temp_user_id"><?= $opts($r['temp_user_id']) ?></select></label>
    <label class="am-f am-d"><span>From</span><input class="form-control" form="<?= $fid ?>" type="date" name="temp_from" value="<?= e($r['temp_from'] ?? '') ?>"></label>
    <label class="am-f am-d"><span>To</span><input class="form-control" form="<?= $fid ?>" type="date" name="temp_to" value="<?= e($r['temp_to'] ?? '') ?>"></label>
    <div class="am-save"><button class="btn small" form="<?= $fid ?>" type="submit">Save</button></div>
  </div>
  <?php endforeach; ?>
</section>
<?php endforeach; ?>
<?php if (!$byOffice): ?><div class="panel muted">No active people.</div><?php endif; ?>
<p class="muted am-empty" hidden>Nobody matches.</p>

<style>
.am-bar{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-bottom:14px}
.am-bar #am-q{flex:1 1 240px;min-width:0}
.am-chips{display:flex;flex-wrap:wrap;gap:6px}
.am-chip{border:1px solid var(--line,#d6dbe3);background:var(--card,#fff);color:inherit;border-radius:999px;padding:5px 12px;font-size:13px;cursor:pointer}
.am-chip.on{background:var(--brand,#1e3a8a);border-color:var(--brand,#1e3a8a);color:#fff}
.am-none{display:flex;gap:6px;align-items:center;font-size:13px;margin:0}
.am-office{margin-bottom:14px}
.am-ohead{display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between;margin-bottom:6px}
.am-ohead h3{margin:0}
.am-bulk{display:flex;flex-wrap:wrap;gap:8px;align-items:center;font-size:13px;margin:0}
.am-bulk select{width:auto;min-width:180px}
.am-red{color:var(--bad,#b91c1c)}
.am-warn{background:#fff4e5;border:1px solid #f5c26b;border-radius:8px;padding:8px 10px;font-size:13px}
.am-row{display:grid;grid-template-columns:minmax(180px,1.4fr) minmax(150px,1fr) minmax(150px,1fr) 140px 140px auto;gap:10px;align-items:end;padding:10px 0;border-top:1px solid var(--line,#e5e7eb)}
.am-row form{display:none}
.am-who{align-self:center;min-width:0}
.am-now{font-size:12.5px;margin-top:2px}
.am-f{display:flex;flex-direction:column;gap:3px;margin:0;min-width:0}
.am-f span{font-size:11.5px;color:var(--muted,#64748b)}
.am-save{align-self:end}
@media (max-width:900px){
  .am-row{grid-template-columns:1fr 1fr}
  .am-who{grid-column:1/-1}
  .am-save{grid-column:1/-1}
  .am-save .btn{width:100%}
}
</style>
<script>(function(){
  var q = document.getElementById('am-q'), none = document.getElementById('am-none'), empty = document.querySelector('.am-empty');
  var chips = document.querySelectorAll('.am-chip'), off = '<?= $pick ? (int)$pick : '' ?>';
  function apply(){
    var t = (q.value || '').trim().toLowerCase(), any = false;
    document.querySelectorAll('.am-office').forEach(function(sec){
      var show = 0, okOff = !off || sec.getAttribute('data-off') === off;
      sec.querySelectorAll('.am-row').forEach(function(r){
        var v = okOff && (!t || r.getAttribute('data-name').indexOf(t) >= 0) && (!none.checked || r.getAttribute('data-none') === '1');
        r.hidden = !v; if (v) show++;
      });
      sec.hidden = !show; if (show) any = true;
    });
    if (empty) empty.hidden = any;
  }
  chips.forEach(function(c){ c.addEventListener('click', function(){
    chips.forEach(function(x){ x.classList.remove('on'); }); c.classList.add('on'); off = c.getAttribute('data-off'); apply();
  }); });
  q.addEventListener('input', apply); none.addEventListener('change', apply); apply();
})();</script>
