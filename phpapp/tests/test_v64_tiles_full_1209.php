<?php
// ============================================================================
//  2026.11.64 — owner asked for screenshots of T-26…T-28 (9 Dec 2026). They
//  showed three tiles that hid words: Management dashboard Revenue cut its
//  third figure ("₹21,14,560 invoiced with GST ·…" — "received" was hidden),
//  Dashboards cut a heading ("REPORT TURNAROUND, AVERAGE (INSPECTION END →…"),
//  and on a phone (two tiles to a row) headings and grey lines were cut at two
//  lines. Now: every figure, heading and grey line shows in full.
// ============================================================================
t_section('2026.11.64 — tile headings, figures and grey lines are never cut');
$root = dirname(__DIR__);
$css = (string) file_get_contents($root . '/assets/css/app.css');
$mis = (string) file_get_contents($root . '/views/ops/mis.php');
$rep = (string) file_get_contents($root . '/views/ops/reports.php');

// MIS Revenue: the three money figures and the year-ago comparison, one per line, never clamped.
//  V69 (owner, 10 Dec 2026): the tile is now "Work done" (the day split); its lines are kept.
t_ok(preg_match('~<div class="kpi kpi-tall"[^>]*><span class="k-lab">Work done</span>~', $mis) === 1, 'MIS Work done tile may grow to show every line');
foreach (["invoiced on these jobs before GST</span>", "invoiced with GST</span>", "received (with GST)</span>", "<span><?= \$vs(\$tot['revenue'], \$LY['revenue'], true) ?></span>"] as $line)
    t_ok(strpos($mis, $line) !== false, "MIS Revenue keeps its line: " . strip_tags($line));
t_ok(strpos($css, '.kpi .k-sub.k-lines{display:block;-webkit-line-clamp:unset;max-height:none;overflow:visible}') !== false, 'a list of figures in a tile is never clamped');
t_ok(strpos($css, '.kpi.kpi-tall{height:auto;min-height:var(--kpi-h)}') !== false, 'a tall tile grows (never shorter than the others)');

// Dashboards: the long heading is short; its explanation moved under the number (nothing removed).
t_ok(strpos($rep, '<span class="k">Report turnaround, average (days)</span>') !== false, 'Dashboards: heading "Report turnaround, average (days)" fits');
t_ok(strpos($rep, '<span class="d">inspection end → report upload</span>') !== false, 'Dashboards: "inspection end → report upload" now shows under the number');
t_ok(strpos($rep, 'inspection end → report upload, days)</span>') === false, 'the old cut heading is gone');

// Phone and tablet (widened in 2026.11.65 from phones only): headings and grey lines take the lines they need; the tile grows.
$m = strpos($css, '@media (max-width:1199px){' . "\n" . '  .kpi{height:auto;min-height:var(--kpi-h)}');
t_ok($m !== false, 'phone and tablet: a tile grows to fit its words');
$ph = substr($css, (int) $m, 400);
t_ok(strpos($ph, '.kpi .k, .kpi .k-lab, .kpi .l{-webkit-line-clamp:unset;height:auto;') !== false, 'phone and tablet: a heading is never cut');
t_ok(strpos($ph, '.kpi .d, .kpi .k-sub, .kpi .dd{-webkit-line-clamp:unset;max-height:none}') !== false, 'phone and tablet: a grey line is never cut');
t_ok(strpos($css, 'height:var(--kpi-h);min-width:0;margin:0;padding:0;overflow:hidden;display:flex;flex-direction:column;') !== false, 'laptop: tiles keep one even height');
