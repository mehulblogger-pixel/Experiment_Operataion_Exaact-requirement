  <div class="pfoot">
    Everything on these pages belongs to <?= e(portal_client_name() ?: 'your organisation') ?> alone.
    <a href="/verify">Verify a report</a> ·
    <a href="/complaints-policy">Complaints and appeals</a>
  </div>
</div>
<?php if (!empty($GLOBALS['__portal_shell'])): ?>
  </div><?php /* .main */ ?>
</div><?php /* .shell */ ?>
<?php // V73 — the phone tab bar: the same few screens the menu offers this person, plus "More",
      // which opens the full menu. Nothing here that the menu itself does not already link to. ?>
<?php $__t = $GLOBALS['__portal_tabs'] ?? []; $__h = $GLOBALS['__portal_here'] ?? ''; $__i = $GLOBALS['__portal_icons'] ?? []; ?>
<nav class="pbot" aria-label="Quick menu">
  <?php foreach ($__t as $__p => $__l): ?>
    <a class="<?= $__h === $__p ? 'on' : '' ?>" href="/<?= e($__p) ?>"<?= $__h === $__p ? ' aria-current="page"' : '' ?>><span class="i" aria-hidden="true"><?= $__i[$__p] ?? '•' ?></span><?= e($__l) ?></a>
  <?php endforeach; ?>
  <button type="button" onclick="document.getElementById('side').classList.add('open');document.getElementById('scrim').classList.add('on');"><span class="i" aria-hidden="true">☰</span>More</button>
</nav>
<?php endif; ?>
</body></html>
