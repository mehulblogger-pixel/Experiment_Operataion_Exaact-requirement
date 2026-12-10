<?php if (function_exists('home_screens_strip')) echo home_screens_strip(); /* owner, 7 Dec 2026 — tick = on Home */ ?>
</main>
<?php if (current_user()): ?>
  </div><!-- .main -->
</div><!-- .shell -->
<?php
  // Inspector phone-first bottom tab bar (shown on small screens only via CSS)
  if (!empty($isInsp)):
    $bcur = $cur ?? trim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
    $bon = function($routes) use ($bcur){ foreach($routes as $r){ if($bcur===$r || ($r!==''&&strpos($bcur,$r)===0)) return ' on'; } return ($bcur===''&&in_array('',$routes,true))?' on':''; };
?>
  <?php //  Its items are a company setting (Settings → Display & terms → Phone bottom bar,
        //  "Field staff"; owner, 22 Nov 2026: "make it configurable, admin can set that"),
        //  starting from Home · My Jobs · Voucher · My Work. Punch in / out is added for
        //  anyone who may punch today (existing rules, lib/trust.php — answer 3).
        $bnItems = function_exists('area_bn_field_items') ? area_bn_field_items()
                 : [['/', 'home', 'Home'], ['/my-jobs', 'brief', 'My Jobs'], ['/vouchers', 'rupee', 'Voucher']];
        $bnPunch = function_exists('area_bn_punch') ? area_bn_punch() : null;
        $bnMatch = ['/' => [''], '/my-jobs' => ['my-jobs'], '/vouchers' => ['vouchers', 'voucher'], '/my-work' => ['my-work'],
                    '/documents' => ['documents', 'document'], '/endorsements' => ['endorsements', 'endorsement']]; ?>
  <?php //  Owner, 2 Dec 2026: the field engineer's bar in the same look as the Sales bar —
        //  one line-icon set (views/ops/_rec_ui.php), the same sizes and the same highlight. ?>
  <?php require_once __DIR__ . '/ops/_rec_ui.php'; ?>
  <nav class="botnav" aria-label="Quick switch" style="--n:<?= count($bnItems) + ($bnPunch ? 1 : 0) ?>">
    <?php foreach ($bnItems as [$bnR, $bnI, $bnL]): $bnOn = $bon($bnMatch[$bnR] ?? [ltrim($bnR, '/')]); ?>
    <a class="bn<?= $bnOn ?>" href="<?= e($bnR) ?>"<?= $bnOn ? ' aria-current="page"' : '' ?>><?= rec_icon($bnI) ?><em><?= e($bnL) ?></em></a>
    <?php endforeach; ?>
    <?php if ($bnPunch): ?>
    <a class="bn" href="<?= e($bnPunch['href']) ?>" data-punch="<?= e($bnPunch['next']) ?>"><?= rec_icon('pin') ?><em><?= e($bnPunch['label']) ?></em></a>
    <?php endif; ?>
  </nav>
<?php else:
  //  CD-05/06 (owner, 5 Dec 2026): every other signed-in office person has the phone bottom
  //  bar on EVERY screen, with the set for their role. A view that already drew it is left alone.
  require_once __DIR__ . '/ops/_rec_ui.php'; require_once __DIR__ . '/ops/_sxw_ui.php';
  if (function_exists('sxw_bottom')) sxw_bottom('/' . ($cur ?? trim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/')));
endif; ?>
<?php endif; ?>
<?php
  // DEF-SAL-036 — what was typed before a session time-out (or a stale-page refusal) is put back
  // into the boxes of the form it came from. Only for the same screen, within 15 minutes; never
  // passwords or security tokens (form_stash() drops them).
  $__retry = function_exists('form_retry_data') ? form_retry_data() : [];
  if ($__retry): ?>
<script>window.__formRetry = <?= json_encode($__retry, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;</script>
<?php endif; ?>
<script src="/assets/js/app.js<?= function_exists('asset_v') ? asset_v() : '' ?>"></script>
</body></html>
