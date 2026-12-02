<?php
  // Guided welcome / getting-started home — the friendly orientation a new company lands on,
  // instead of being dropped into a deep module. Each step is a button; nothing needs a URL.
  $steps = $steps ?? []; $remaining = (int)($remaining ?? 0); $appName = $appName ?? ''; $licence = !empty($licence);
  $u = function_exists('current_user') ? current_user() : null;
  $who = trim((string)($u['name'] ?? $u['first_name'] ?? '')) ?: 'there';
  $done = count($steps) - $remaining;
?>
<div class="master-head" style="align-items:flex-start">
  <div>
    <h1 style="margin-bottom:2px"><?= $remaining === 0 ? '✅ You\'re all set up' : '👋 Welcome' ?><?= $who !== 'there' ? ', ' . e($who) : '' ?>!</h1>
    <p class="sub" style="margin:2px 0 0;max-width:60ch">
      <?php if ($remaining === 0): ?>
        Everything below is done — you're ready to run day to day. This card will step aside now.
      <?php else: ?>
        <?= $appName ? 'Welcome to <strong>' . e($appName) . '</strong>. ' : '' ?>Here's what to do next to get going. Each is one click — no links to remember.
        <?= $licence ? 'This is your private copy — it manages your own people and work.' : 'Post work and reach qualified people through the marketplace.' ?>
      <?php endif; ?>
    </p>
  </div>
  <a class="btn secondary" href="/">Go to home →</a>
</div>

<?php if ($steps): ?>
<div class="panel" style="margin-top:14px">
  <div style="display:flex;align-items:center;gap:10px;margin-bottom:4px">
    <h3 class="tab-sub" style="margin:0">Getting started</h3>
    <span class="pill <?= $remaining === 0 ? 'p-ok' : 'p-info' ?>" style="font-size:11px"><?= (int)$done ?> / <?= count($steps) ?> done</span>
  </div>
  <?php
    //  Owner, 2 Dec 2026: no tall stacked list of steps — the one step bar (lib/stepbar.php).
    $short = ['team' => 'Team', 'people' => 'People', 'call' => 'First call', 'req' => 'Requirement', 'bench' => 'Bench'];
    $bar = []; $nowSet = false;
    foreach ($steps as $s) {
        $isDone = !empty($s['done']);
        $st = $isDone ? 'done' : ($nowSet ? 'todo' : 'now'); if (!$isDone) $nowSet = true;
        $bar[] = ['short' => $short[$s['key'] ?? ''] ?? $s['label'], 'label' => $s['label'], 'state' => $st,
            'body' => '<p style="margin:0 0 8px"><b>' . e($s['label']) . '</b> — ' . e($s['why']) . '</p>'
                    . ($isDone ? '<p class="muted" style="margin:0">Done. <a href="' . e($s['url']) . '">Open it</a> to see or change it.</p>'
                               : '<a class="btn" href="' . e($s['url']) . '">' . e($s['label']) . ' →</a>')];
    }
    echo stepbar($bar, ['id' => 'onb', 'aria' => 'Getting started']);
  ?>
  <p class="muted" style="font-size:12px;margin:12px 2px 0">Everything else is reachable from the menu at the top — you never need to type a web address.</p>
</div>
<?php endif; ?>
