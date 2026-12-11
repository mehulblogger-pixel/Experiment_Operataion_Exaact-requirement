<?php
  //  V72 (owner, DS-06, 11 Dec 2026): say WHICH record this is, mark it in its stage, and — when
  //  opened from "Where the flow is broken" — show the missing stage in red.
  $stages = chain_stages();
  $missing = $missing ?? ''; $kind = $kind ?? ''; $id = (int)($id ?? 0);
  $me = null; foreach (($chain[$kind] ?? []) as $r) if ((int)$r['id'] === $id) { $me = $r; break; }
  [$meRef, $meSub] = $me ? chain_label($kind, $me) : ['#' . $id, ''];
  $meUrl = isset($stages[$kind]) ? $stages[$kind][2] . $id : '';
  $meWhat = $stages[$kind][0] ?? '';
?>
<div class="master-head">
  <div><h1>The whole thread — <?= e($meRef) ?></h1>
  <p class="sub" style="margin:2px 0 0"><?= e(trim($meWhat . ($meSub !== '' ? ' · ' . $meSub : ''))) ?>. Everything linked to it, from the first enquiry to the money in the bank<?= $missing !== '' ? '; the step in red is what is missing' : '' ?>.</p></div>
  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <?php if ($meUrl !== ''): ?><a class="btn" href="<?= e($meUrl) ?>">Open <?= e($meRef) ?></a><?php endif; ?>
    <a class="btn secondary" href="/flow-gaps<?= ($gap ?? '') !== '' ? '#g-' . e($gap) : '' ?>">← Where the flow is broken</a>
  </div>
</div>

<div style="margin-top:18px">
<?php foreach ($stages as $key => [$label, $icon, $url]): $rows = $chain[$key] ?? []; $isGap = ($key === $missing); ?>
  <div class="panel" style="margin-bottom:12px;padding:0;overflow:hidden<?= $isGap ? ';border:2px solid var(--bad-ink)' : ($rows ? '' : ';opacity:.72;border-style:dashed') ?>">
    <div style="padding:11px 16px;background:var(--soft);border-bottom:1px solid var(--line);display:flex;gap:10px;align-items:center">
      <span style="font-size:17px"><?= $icon ?></span>
      <b style="font-size:13.5px"><?= e($label) ?></b>
      <span class="muted" style="font-size:12.5px"><?= $rows ? count($rows) : 'nothing at this stage' ?></span>
      <?php if ($isGap): ?><span class="pill p-bad" style="margin-left:auto">⚠ Missing — this is the broken handover</span><?php endif; ?>
    </div>
    <?php if ($rows): ?>
      <ul style="list-style:none;margin:0;padding:0">
      <?php foreach ($rows as $r): [$ref, $sub, $state] = chain_label($key, $r); $isMe = ($key === $kind && (int)$r['id'] === $id); ?>
        <li style="border-bottom:1px solid var(--line)<?= $isMe ? ';background:var(--soft);box-shadow:inset 4px 0 0 var(--brand, currentColor)' : '' ?>"<?= $isMe ? ' aria-current="true"' : '' ?>>
          <a href="<?= e($url . (int)$r['id']) ?>" style="display:flex;gap:12px;align-items:baseline;padding:10px 16px;text-decoration:none">
            <b style="font-size:13.5px;min-width:150px"><?= e($ref) ?></b>
            <span class="muted" style="font-size:12.5px;flex:1"><?= e($sub) ?></span>
            <?php if ($isMe): ?><span class="pill p-warn" style="font-size:11px">you traced this</span><?php endif; ?>
            <span class="pill p-mut" style="font-size:11px"><?= e($state) ?></span>
          </a>
        </li>
      <?php endforeach; ?>
      </ul>
    <?php else: ?>
      <p class="muted" style="padding:12px 16px;margin:0;font-size:13px">
        <?php
          $hint = [
            'LEAD'    => 'This work was never a lead — it came in as an enquiry or straight as an order.',
            'OPPORTUNITY' => 'No opportunity. The deal itself was never tracked — only the paperwork it produced.',
            'INQUIRY' => 'No enquiry was recorded, so the quotation has nothing behind it.',
            'QUOTE'   => 'No quotation. The rate that was agreed is not on file anywhere.',
            'CALL'    => 'No order. Work with no order cannot be traced to a customer or a rate.',
            'JOB'     => 'Nobody has been sent yet.',
            'REPORT'  => 'No report is linked, so what the customer was sent is not in the system.',
            'INVOICE' => 'Nothing has been billed. If the work is closed, this is money earned and not asked for.',
            'RECEIPT' => 'Nothing has been received against it yet.',
          ][$key] ?? '';
          if ($isGap) echo '<b style="color:var(--bad-ink)">⚠ ' . e($hint) . '</b>'; else echo e($hint);
        ?>
      </p>
    <?php endif; ?>
  </div>
<?php endforeach; ?>
</div>
