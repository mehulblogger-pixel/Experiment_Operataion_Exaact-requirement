<?php
// ============================================================================
//  Owner, 2 Dec 2026 — phone pictures of opstest; answers "1 Yes (as symbols at the
//  bottom) · 2 Ok · 3 Ok · 4 Ok · 5 Ok · 6 Ok":
//    1  one side menu for every role: Signature · Password · Two-step · Logout as a
//       row of symbols at the bottom; the initials button for every role on a phone
//    2  "More" (and "Columns") open as a card from the bottom — never off the screen
//    3  step circles on one line even when a name takes two lines
//    4  every page with a bottom bar keeps room for it
//    5  the engineer's bottom bar in the Sales look (line icons)
//    6  month calendar: seven equal columns; on a phone a square day with a count,
//       tap a day to list its jobs
// ============================================================================
t_section('Owner 2 Dec 2026 — phone fixes: one menu, More as a card, circles in line, bottom bar, month view');
$root = dirname(__DIR__);
$src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
require_once $root . '/views/ops/_rec_ui.php';
$top = $src('views/layout_top.php'); $bot = $src('views/layout_bottom.php'); $css = $src('assets/css/app.css'); $mj = $src('views/ops/my_jobs.php');

// 1
foreach (["href=\"/my-signature\" title=\"Signature\"><?= rec_icon('pen') ?>", "href=\"/change-password\" title=\"Change password\"><?= rec_icon('key') ?>",
          "href=\"/logout\" title=\"Logout\"><?= rec_icon('logout') ?>"] as $needle)
    t_ok(strpos($top, $needle) !== false, '1 · account symbol: ' . preg_replace('/.*title="([^"]+)".*/', '$1', $needle));
t_ok(strpos($top, "rec_icon('shield') ?><span>Two-step</span>") !== false, '1 · account symbol: Two-step sign-in');
t_ok(strpos($css, '.side-acct{display:grid;grid-template-columns:repeat(4,minmax(0,1fr))') !== false, '1 · the four symbols sit in one row at the bottom of the menu');
t_ok(strpos($css, 'body.inspector .side-acct{order:1') === false && strpos($css, 'body.inspector .side > *{order:2}') === false, '1 · the same place for every role (no engineer-only order)');
t_ok(strpos($css, '  .topbar-slim .tb-me{display:inline-flex') !== false, '1 · the initials button for every role on a phone');
foreach (['pen', 'key', 'shield', 'logout'] as $ic) t_ok(strpos(rec_icon_path($ic), '<') === 0, "1 · line icon '$ic' exists");
t_ok(strpos($top, 'position:sticky;top:0;z-index:89">TEST COPY') !== false, '1 · the opened menu covers the TEST COPY strip, not the other way round');
// 2
t_ok(strpos($css, '.more-menu[open] > .more-list{position:fixed;left:12px;right:12px;top:auto;') !== false, '2 · More opens as a card from the bottom on a phone');
t_ok(strpos($css, '.more-menu[open] > summary::before{content:"";position:fixed;inset:0;') !== false, '2 · tapping the dimmed part closes it');
// 3
t_ok(strpos($css, '.tabbar.stepper:not(.numbered){align-items:flex-start}') !== false, '3 · step circles on one line');
// 4
t_ok(strpos($css, 'body.inspector:has(.botnav) main.container{padding-bottom:calc(88px') !== false && strpos($css, 'body:not(.inspector):has(.sxw-bn) main.container{padding-bottom:calc(88px') !== false,
     '4 · room for the bottom bar on every page that has one');
// 5
$items = area_bn_field_items();
t_ok($items && !array_filter($items, fn($i) => preg_match('/[^\x00-\x7F]/', $i[1])), '5 · the engineer bar uses line-icon names, no emoji');
t_ok(strpos($bot, '<?= rec_icon($bnI) ?><em>') !== false && strpos($bot, 'class="botnav"') !== false, '5 · drawn with the same icon set as the Sales bar');
t_ok(strpos($css, 'body.inspector .botnav{display:grid;grid-template-columns:repeat(var(--n,4),minmax(0,1fr))') !== false, '5 · same sizes and highlight as the Sales bar');
// 6
t_ok(strpos($mj, '.cal-grid{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:6px}') !== false, '6 · seven equal columns — a long name never widens a column');
t_ok(strpos($mj, 'data-mcal="<?= $d ?>"') !== false && strpos($mj, 'data-mcalpane="<?= $d ?>"') !== false && strpos($mj, "wire('data-mcal','data-mcalpane')") !== false,
     '6 · tap a day to list its jobs under the calendar');
t_ok(strpos($mj, '.cal-cell{min-height:0;aspect-ratio:1/1;') !== false && strpos($mj, '.cal-chips{display:none}') !== false, '6 · on a phone: square days with a count');
// Owner's picture of the New inspection call steps (2 Dec 2026): a step name never breaks mid-word.
t_ok(strpos($css, '.tabbar.stepper:not(.numbered) .st-lab{overflow-wrap:normal;word-break:normal;hyphens:manual}') !== false, '3 · step names wrap only between words ("quotation", not "quotatio-n")');
