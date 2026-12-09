<?php
// ============================================================================
//  2026.11.65 — owner, 9 Dec 2026: "check the dashboard kpi on laptop showing
//  full screen width … the content on the colourful bar at top of the kpi card
//  is not centre aligned". A browser check of all 200 screens (laptop, tablet,
//  phone) found and fixed: Analytics tiles stretched across the whole screen;
//  strip words left-aligned on every tile; the Operations home Disruptions box
//  squeezed 4 tiles in a row; long headings cut on tablets; three screens wider
//  than the window (a long pill, two wide tables, recruitment columns).
// ============================================================================
t_section('2026.11.65 — tiles laid out the same on every screen; strip words centred; nothing wider than the window');
$root = dirname(__DIR__); $src = fn($r) => (string) file_get_contents($root . '/' . $r);
$css = $src('assets/css/app.css'); $js = $src('assets/js/app.js');

// Analytics uses the one tile grid (4 a row on a laptop, 2 on a phone).
t_ok(strpos($src('lib/tapi_dash.php'), "\$h .= '<div class=\"kpi-row tapi-kpi-row\">';") !== false, 'Analytics tiles sit in the app\'s tile grid (no full-width tiles)');
t_ok(strpos($src('views/ops/tapi_quality.php'), '<div class="kpi-row tapi-kpi-row">') !== false, 'Analytics → Quality tiles use the same grid');
t_ok(strpos($src('lib/tapi.php'), '<div class="kpi-row tapi-kpi-row">') !== false, 'the other Analytics tile row already did');
t_ok(strpos($css, '.kpi-row,.sxw-kp,.cd-tiles,.jb-top,.mw-top,.ih-top{grid-template-columns:repeat(4,minmax(0,1fr)) !important}') !== false, 'the grid: 4 tiles a row from 700px');

// Strip words centred, with equal room either side (and clear of a corner icon).
$c1 = strpos($css, '.kpi .k, .kpi .k-lab, .kpi .l{text-align:center;padding-left:13px;padding-right:13px}'); $base = strpos($css, '.kpi .k, .kpi .k-lab, .kpi .l{flex:none;');
t_ok($c1 !== false && $base !== false && $c1 > $base, 'every tile strip is centred (rule after the strip\'s base style, so it wins)');
t_ok(strpos($css, '.kpi:has(> .kic) .k, .kpi:has(> .kic) .k-lab, .kpi:has(> .kic) .l{padding-left:30px;padding-right:30px}') !== false, 'a tile with a corner icon keeps the same room on both sides');
$q1 = strpos($css, '.qcard .ql{order:1;'); $q2 = strpos($css, '.qcard .ql{text-align:center;padding-left:13px;padding-right:13px}');
t_ok($q1 !== false && $q2 !== false && $q2 > $q1, 'every queue-card name is centred (rule after the queue-card base style, so it wins)');
t_ok(strpos($css, '.qcard:has(> .qic) .ql{padding-left:30px;padding-right:30px}') !== false, 'a queue card\'s icon gets the same room on both sides');

// Operations home: Disruptions box 2 a row.
t_ok(strpos($src('views/ops/operations_home.php'), '<div class="sxw-kp sm kp-2" style="--n:2">') !== false && strpos($css, '.sxw-kp.kp-2{grid-template-columns:repeat(2,minmax(0,1fr)) !important}') !== false,
     'Operations home → Disruptions: 4 tiles, 2 a row (were squeezed 4 a row, words cut)');

// Below a full laptop, tiles and queue cards grow instead of cutting words; queue-card rule after its base rule.
t_ok(strpos($css, "@media (max-width:1199px){\n  .kpi{height:auto;min-height:var(--kpi-h)}") !== false, 'tablet and phone: a tile grows to fit its words');
$qg = strpos($css, "@media (max-width:1199px){\n  .qcard{height:auto;min-height:var(--kpi-h)}");
t_ok($qg !== false && $qg > (int) strpos($css, '.qcard .qic{order:0;'), 'tablet and phone: a queue card grows too (rule placed after the queue-card base rules)');
t_ok(strpos($css, 'height:var(--kpi-h);min-width:0;margin:0;padding:0;overflow:hidden;display:flex;flex-direction:column;') !== false, 'laptop: tiles keep one even height');

// Nothing wider than the window.
t_ok(strpos($css, ".container .pill{white-space:normal;overflow-wrap:break-word;max-width:100%}\n.tbl-scroll{overflow-x:auto;max-width:100%;") !== false, 'a long pill wraps at every width; a wide table scrolls in its own box');
t_ok(strpos($js, "var d = document.createElement('div'); d.className = 'tbl-scroll';") !== false && strpos($js, "if (ox === 'auto' || ox === 'scroll') return;") !== false, 'each data table is wrapped once, unless already in a scrolling box');
foreach (['views/ops/recruitment_home.php', 'views/ops/_recruit_triage.php'] as $f)
    t_ok(strpos($src($f), '.rc-cols{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));') !== false && strpos($src($f), '.rc-cols{grid-template-columns:minmax(0,1fr)}') !== false, "$f: columns may shrink to a phone's width");
t_ok(strpos($src('views/ops/data_control.php'), '<div style="overflow-x:auto;max-width:100%"><table class="dt">') !== false, 'Data control: the access table scrolls in its box');
t_ok(strpos($src('views/ops/idems/numbering.php'), 'min-width:min(280px,60vw)') !== false, 'IRN rules: the pattern box fits a phone');
