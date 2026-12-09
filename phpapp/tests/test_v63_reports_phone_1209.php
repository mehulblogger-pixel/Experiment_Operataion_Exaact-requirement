<?php
// ============================================================================
//  2026.11.63 — Dashboards (/reports) on a phone (owner, 9 Dec 2026: "Wtf this
//  screen is in mobile"). The 8 filters were one box pinned to the top of the
//  screen; on a phone they filled it and covered the figures. Now: laptop is
//  unchanged (one pinned row); a phone shows one line "Filters · FY … · N more
//  filters" that opens the list and scrolls away with the page.
//  Also: a tile number that was a fraction of a pixel too wide still showed
//  "…" ("₹64,95,2…") — the fit now measures the exact drawn width.
// ============================================================================
t_section('2026.11.63 — Dashboards filters on a phone; no tile ever cut');
$root = dirname(__DIR__);
$v  = (string) file_get_contents($root . '/views/ops/reports.php');
$js = (string) file_get_contents($root . '/assets/js/app.js');

// Laptop: the same pinned row as before; every one of the 8 filters is still there (nothing removed).
t_ok(strpos($v, 'padding:12px 14px;position:sticky;top:56px;z-index:20}') !== false, 'laptop: the filter row is still pinned under the top bar');
foreach (['name="fy"', 'name="month"', 'name="office"', 'name="sbu"', 'name="client"', 'name="insp"', 'name="act"', 'name="itype"', 'href="/reports">Reset'] as $f)
    t_ok(strpos($v, $f) !== false, "the filter $f is still on the screen");
t_ok(strpos($v, '#rf .rf-fields{display:contents}') !== false && strpos($v, '#rf .rf-head{display:none}') !== false,
     'laptop: the one-line phone summary is hidden and the filters sit in their row as before');

// Phone: not pinned, folded to one line, opens on a tap, big enough to tap.
$m = strpos($v, '@media (max-width:720px){');
t_ok($m !== false, 'there is a phone layout for the filters');
$ph = substr($v, (int) $m, 1400);
t_ok(strpos($ph, '#rf.filter-bar{position:static;') !== false, 'phone: the filters scroll away with the page — never pinned over the figures');
t_ok(strpos($ph, '#rf.rf-js:not(.rf-open) .rf-fields{display:none}') !== false, 'phone: the 8 filters start folded');
t_ok(strpos($ph, 'grid-template-columns:1fr 1fr') !== false && strpos($ph, 'min-height:44px') !== false, 'phone: opened, they sit two to a row with 44px tap targets');
t_ok(strpos($v, "f.classList.add('rf-js');") !== false, 'without JavaScript the filters stay open (folding is added by the script)');
t_ok(strpos($v, 'aria-expanded="false" aria-controls="rf-fields"') !== false && strpos($v, "b.setAttribute('aria-expanded', open ? 'true' : 'false');") !== false,
     'the Filters line tells screen readers whether it is open');

// The summary counts the filters that are on, besides the year.
$F = ['fy' => '2026-27', 'month' => '4', 'office' => '', 'sbu' => '', 'client' => '7', 'insp' => '', 'act' => '', 'itype' => ''];
$rfOn = 0; foreach (['month', 'office', 'sbu', 'client', 'insp', 'act', 'itype'] as $rfK) { if ((string)($F[$rfK] ?? '') !== '') $rfOn++; }
t_eq($rfOn, 2, 'a month and a client chosen → the summary says "2 more filters"');
t_ok(strpos($v, "\$rfOn ? \$rfOn . ' more filter' . (\$rfOn > 1 ? 's' : '') : 'nothing else filtered'") !== false, 'the summary wording: "N more filter(s)" or "nothing else filtered"');

// The drawn page (as the Master Admin): the summary line and the folded list are there.
$admin = (int) (ops_val("SELECT id FROM users WHERE is_superuser=1 OR role='MASTER_ADMIN' ORDER BY id LIMIT 1") ?: 0);
$env = ($GLOBALS['__test_engine'] ?? 'sqlite') === 'sqlite'
    ? 'DB_DRIVER=sqlite SQLITE_PATH=' . escapeshellarg((string) getenv('SQLITE_PATH'))
    : 'DB_DRIVER=mysql DB_HOST=' . escapeshellarg((string) getenv('DB_HOST')) . ' DB_NAME=' . escapeshellarg((string) getenv('DB_NAME'))
      . ' DB_USER=' . escapeshellarg((string) getenv('DB_USER')) . ' DB_PASS=' . escapeshellarg((string) getenv('DB_PASS'));
$raw = (string) shell_exec($env . ' php ' . escapeshellarg($root . '/tests/_sales_route_worker.php') . " $admin reports GET " . escapeshellarg(json_encode(['month' => '4']))
    . " '{}' " . escapeshellarg(json_encode(['<span class="rf-sum">FY ', '1 more filter</span>', 'id="rf-fields"', 'name="itype"'])) . ' 2>&1');
$res = null; foreach (array_reverse(explode("\n", trim($raw))) as $l) { $d = json_decode(trim($l), true); if (is_array($d)) { $res = $d; break; } }
t_ok(is_array($res) && !empty($res['has']['<span class="rf-sum">FY ']) && !empty($res['has']['1 more filter</span>']), 'Dashboards with a month chosen shows "Filters · FY … · 1 more filter"');
t_ok(is_array($res) && !empty($res['has']['id="rf-fields"']) && !empty($res['has']['name="itype"']), 'the filter list is drawn inside the fold');

// Tiles: exact widths, no slack.
t_ok(strpos($js, 'r.selectNodeContents(el); return r.getBoundingClientRect().width;') !== false, 'tile numbers are measured to a fraction of a pixel');
t_ok(strpos($js, 'textW(el) > room && size > MIN') !== false && strpos($js, 'el.scrollWidth > el.clientWidth + 1') === false,
     'no 1px slack left — a number even slightly too wide is shrunk, never cut with "…"');
