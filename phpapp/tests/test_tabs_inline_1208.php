<?php
//  Owner, 8 Dec 2026 — "Tabs are not inline on laptop".
//  Look and feel only: no permission, status or rule changes.
//   1. plain tab rows (Admin, Settings, …) stay on one line on a laptop and only fall
//      into tidy rows when the names really do not fit (never cut off, never sideways scroll);
//   2. the numbered steps on the call page put the number above the name on a small laptop;
//   3. the allocation form's group buttons sit on their own full-width line;
//   4. the Settings tiles no longer push a phone screen sideways.
t_section('Tabs on one line on a laptop');
$root = dirname(__DIR__);
$src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$css = $src('assets/css/app.css'); $js = $src('assets/js/app.js');

// ---- 1. plain tab rows ------------------------------------------------------------------
$one = '.tabbar:not(.stepper):not(.rec-tabs):not(.tab-wrap):not(:has(> .tabbtn:nth-child(11))){flex-wrap:nowrap;gap:6px}';
t_ok(strpos($css, "@media (min-width:701px){\n  " . $one) !== false, 'on a laptop (701px and wider) a plain tab row stays on one line');
t_ok(strpos($css, '.tabbar.tab-wrap:not(.stepper):not(.rec-tabs){flex-wrap:wrap}') !== false, '… and falls into tidy rows when marked "does not fit"');
t_ok(strpos($js, 'function initTabRowFit()') !== false && strpos($js, "t.classList.add('tab-wrap')") !== false, 'the page marks a row "does not fit" only when its names overflow');
t_ok(preg_match('/initSectionTabs\(\);\s*\n\s*initTabRowFit\(\);/', $js) === 1, '… checked after the tabs are built');
t_ok(strpos($js, "setTimeout(fit, 120)") !== false, '… and again when the window is resized');

// ---- 2. numbered steps (call page) ------------------------------------------------------
$p = strpos($css, '@media (min-width:701px) and (max-width:1199px){');
t_ok($p !== false, 'small laptops (701–1199px) get their own numbered-step layout');
$blk = $p === false ? '' : substr($css, $p, 900);
t_ok(strpos($blk, 'flex-direction:column') !== false && strpos($blk, 'white-space:normal') !== false, '… the number sits above the name and the name may wrap, so nothing is cut off');

// ---- 3. allocation group buttons ----------------------------------------------------------
$jf = $src('views/ops/job_form.php');
$row = strpos($jf, 'team-pick-row'); $pick = strpos($jf, 'insp_pick');
t_ok($row !== false && $pick !== false && $row < $pick, 'the group buttons have their own full-width line above the Team Member box');
t_ok(strpos($css, '.info-panel .panel-split{grid-template-columns:minmax(0,1fr) minmax(0,1fr)}') !== false, 'the call summary beside the form can shrink, so the form never scrolls sideways at 1024px');

$q = strpos($css, '.team-pick{flex-wrap:nowrap}');
t_ok($q !== false && strrpos(substr($css, 0, $q), '@media (min-width:701px){') > $q - 600, 'on a laptop the four group buttons never drop to a second line');
t_ok(strpos($css, '.team-pick>.team-chip{flex:0 1 auto;min-width:0;white-space:normal;') !== false, '… when the form is narrow (laptop set to 125–150%) each button narrows and its name may take two lines inside it');
t_ok(strpos($css, '.team-chip .n{white-space:nowrap}') !== false, '… and the count stays with the last word');

// ---- 4. Settings tiles on a phone ---------------------------------------------------------
$st = $src('views/ops/settings.php');
t_ok(strpos($st, '.set-tiles{grid-template-columns:minmax(0,1fr)}') !== false && strpos($st, '.set-tile{min-width:0}') !== false,
     'Settings tiles fit a phone screen (long descriptions are shortened with … instead of widening the page)');
