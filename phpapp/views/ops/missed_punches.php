<?php
//  Missed punches to approve (owner, 5 Dec 2026 — picture RE946kS9): every missed arrival /
//  departure an engineer asked to add that the signed-in person may decide — never their own.
$rows = $rows ?? [];
$wait = function ($at) { $d = (int)floor((time() - strtotime((string)$at)) / 86400); return $d <= 0 ? 'today' : $d . ' day' . ($d === 1 ? '' : 's'); };
?>
<div class="master-head">
  <div><h1>Missed punches to approve</h1>
    <p class="sub" style="margin:2px 0 0"><?= e(TP('engineer')) ?> who forgot to punch in or out on an inspection day asked to add it. Accept adds it to the <?= e(Tl('job')) ?> marked “entered later”; Reject needs a reason, which the <?= e(Tl('engineer')) ?> sees. Both are kept in History.</p></div>
</div>
<?php if (!$rows): ?>
  <div class="panel" style="text-align:center;padding:30px"><div style="font-size:30px">✓</div><p class="muted" style="margin:6px 0 0">Nothing waiting for you.</p></div>
<?php else: ?>
<div class="panel" style="padding:0;overflow:hidden">
  <div class="tbl-scroll" style="overflow-x:auto">
  <table class="dt mp-list">
    <thead><tr><th><?= e(T('engineer')) ?></th><th><?= e(T('job')) ?> · <?= e(Tl('call')) ?></th><th><?= e(T('client')) ?> · site</th><th>Day</th><th>Missed</th><th>Time asked</th><th>Reason</th><th>Asked</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><?= e($r['engineer'] ?: '—') ?></td>
        <td><a href="/job?id=<?= (int)$r['job_id'] ?>#checkin"><b><?= e($r['job_code']) ?></b></a><?php if (!empty($r['call_code'])): ?><div class="muted" style="font-size:12px"><?= e($r['call_code']) ?></div><?php endif; ?></td>
        <td><?= e(($r['client_disp'] ?? '') ?: ($r['client_name'] ?? '') ?: '—') ?><?php if (!empty($r['vendor_name'])): ?><div class="muted" style="font-size:12px"><?= e($r['vendor_name']) ?></div><?php endif; ?></td>
        <td style="white-space:nowrap"><?= e(date('D', strtotime($r['visit_date'])) . ' ' . fdate($r['visit_date'])) ?></td>
        <td><span class="pill p-warn"><?= e(ucfirst(mp_kind_word($r['kind']))) ?></span></td>
        <td style="white-space:nowrap"><b><?= e($r['at_time']) ?></b>
          <?php $h = $r['have'] ?? []; if (isset($h['ENTRY']) && $r['kind'] === 'EXIT'): ?><div class="muted" style="font-size:12px">arrived <?= e($h['ENTRY']) ?></div><?php endif; ?>
          <?php if (isset($h['EXIT']) && $r['kind'] === 'ENTRY'): ?><div class="muted" style="font-size:12px">left <?= e($h['EXIT']) ?></div><?php endif; ?></td>
        <td class="muted" style="min-width:180px"><?= e($r['reason']) ?></td>
        <td style="white-space:nowrap" class="muted"><?= e(fdate(substr((string)$r['asked_at'], 0, 10))) ?><div style="font-size:12px"><?= e($wait($r['asked_at'])) ?></div></td>
        <td>
          <form method="post" action="/missed-punch" class="mp-dec">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
            <button class="btn small" type="submit" name="do" value="accept">Accept</button>
            <input class="form-control" name="why" placeholder="Reason, if rejecting" aria-label="Reason for rejecting">
            <button class="btn small secondary" type="submit" name="do" value="reject">Reject</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</div>
<?php endif; ?>
