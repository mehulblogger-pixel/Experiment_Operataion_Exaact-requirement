<?php
// ============================================================================
//  Owner, 3 Dec 2026 — one design for the whole app (zip U1) and answer C.
//    A  one KPI card: strip on top, white below, number and note centred and
//       larger; every card the same height; 2-line strip / 2-line note with
//       "…" and the full text on hover; 2 a row on a phone, 4 equal cards a
//       row on a tablet or laptop (answer B); card colours fixed, not themed
//    U1 one colour set: no colour typed into a company screen; everything
//       else follows Settings -> Branding & theme
//    U1 three button kinds (main / second / danger, normal or small), content
//       centred; one status label
//    C  "Release Note — not yet" folded behind Show
// ============================================================================
t_section('Owner 3 Dec 2026 — one KPI card, one colour set, buttons, labels, Release Note fold');
$root = dirname(__DIR__);
$src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$css = $src('assets/css/app.css');

// ---- A: the one KPI card ------------------------------------------------------------
t_ok(strpos($css, '--kpi-h:158px') !== false && strpos($css, 'height:var(--kpi-h)') !== false, 'A · every KPI card is the same height');
t_ok(strpos($css, '.kpi-row,.sxw-kp,.cd-tiles,.jb-top,.mw-top,.ih-top{display:grid;gap:12px;grid-template-columns:repeat(2,minmax(0,1fr)) !important') !== false
  && strpos($css, '@media (min-width:700px){.kpi-row,.sxw-kp,.cd-tiles,.jb-top,.mw-top,.ih-top{grid-template-columns:repeat(4,minmax(0,1fr)) !important}}') !== false,
     'A · 2 cards a row on a phone, 4 equal cards a row on a tablet or laptop (answer B)');
t_ok((bool) preg_match('#\.kpi \.v, \.kpi \.k-val\{[^}]*text-align:center[^}]*text-overflow:ellipsis#', $css)
  && (bool) preg_match('#\.kpi \.d, \.kpi \.k-sub, \.kpi \.dd\{[^}]*-webkit-line-clamp:2[^}]*text-align:center#', $css)
  && (bool) preg_match('#\.kpi \.k, \.kpi \.k-lab, \.kpi \.l\{[^}]*-webkit-line-clamp:2#', $css),
     'A · number and note centred; strip and note cut at two lines, the number at one');
t_ok(strpos($css, '.kpi{--kh:var(--kpi-brand)') !== false && strpos($css, '.kpi.tone-ok{--kh:var(--kpi-ok)}') !== false
  && strpos($css, '--kpi-brand:#0f5f57') !== false, 'A · card colours are the fixed --kpi-* set, not the theme');
t_ok(strpos($src('assets/js/app.js'), "if(cut)c.setAttribute('title',parts.join(' — '))") !== false, 'A · a cut card shows its full text when the mouse rests on it');
require_once $root . '/views/ops/_rec_ui.php'; require_once $root . '/views/ops/_sxw_ui.php';
$h = sxw_kpi_html('ok', 'checkc', 'k1', 'A long name', '7', 'a note', '/x');
t_ok(strpos($h, '<a class="kpi sxw-kpi tone-ok"') === 0 && strpos($h, '<span class="k">A long name</span>') !== false && strpos($h, '<span class="v" data-v>7</span>') !== false,
     'A · one helper draws the card everywhere (sxw_kpi_html)');
foreach (['views/ops/coord_home.php' => 'Coordinator Home', 'views/ops/_insp_home.php' => 'engineer Home', 'views/ops/my_work.php' => 'My Work',
          'views/ops/job_detail.php' => 'job page', 'views/ops/idems/doc_detail.php' => 'report page'] as $f => $what)
    t_ok(strpos($src($f), 'sxw_kpi_html(') !== false && strpos($src($f), 'ih-tile') === false && strpos($src($f), 'cd-tile ') === false, "A · $what uses the one card (no filled tiles)");
foreach (['views/ops/reports.php' => 'stat-card', 'views/ops/gst_invoices.php' => 'gi-kpi', 'views/ops/recruitment_home.php' => 'rc-kpi',
          'views/ops/connect_analytics.php' => 'an-kpi', 'views/ops/connect_bench.php' => 'bn-kpi', 'views/ops/connect_channels.php' => 'ch-kpi',
          'views/ops/connect_verify.php' => 'vk-row', 'lib/tosrm.php' => 'dz-row'] as $f => $old)
    t_ok(strpos($src($f), $old) === false, "A · $f: the older box ($old) is now the one card");
t_ok(strpos($src('views/ops/super_admin.php'), '.sa .kpi{') === false && strpos($src('views/ops/recruitment_cc.php'), '.rcc .kpi{') === false,
     'A · no screen keeps a private copy of the card style');
t_ok(strpos($css, 'body.inspector .kpi-row') === false && strpos($css, '.qcard{--kh:var(--kpi-brand);') !== false, 'A · engineer screens and queue cards follow the same card');

// ---- U1: one colour set ---------------------------------------------------------------
t_ok(strpos($css, 'ONE COLOUR SET (owner, 3 Dec 2026)') !== false && strpos($css, '--teal:var(--brand)') !== false && strpos($css, '--chart-10:') !== false,
     'U1 · one colour set, older names point at it, ten chart colours');
$hex = '/(?<![&\w\/?=])#(?:[0-9a-fA-F]{6}|[0-9a-fA-F]{3})(?![-\w])/';
$keep = '#^views/(portal|vendor|pro|public)/|invoice_print|voucher_print|credit_note|subscription_invoice|project_costing_print|login_page|forgot_password|reset_password|connect_front|connect_join|connect_passport_public|layout_top|views/ops/settings\.php|views/ops/company\.php#';
$bad = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/views', FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    $rel = substr($f->getPathname(), strlen($root) + 1);
    if (substr($rel, -4) !== '.php' || preg_match($keep, $rel)) continue;
    $s = (string) file_get_contents($f->getPathname());
    $s = preg_replace(['#/\*.*?\*/#s', '#<script\b.*?</script>#is', '#--[a-z0-9-]+\s*:[^;}]*#'], '', $s);
    if (preg_match_all($hex, $s, $m)) $bad[$rel] = count($m[0]);
}
t_eq($bad, [], 'U1 · no colour typed into a company screen (portals, print documents, public pages and the theme pickers excepted)');
t_ok(strpos($src('lib/ops.php'), "const CHART_COLORS = ['var(--chart-1)'") !== false, 'U1 · charts take their colours from the one set');

// ---- U1: buttons and labels -----------------------------------------------------------
t_ok(strpos($css, '.btn.secondary,.btn.ghost,.btn.sec,.btn.btn-ghost{background:var(--card);background-image:none') !== false
  && strpos($css, '.btn.danger,.btn.btn-danger{box-shadow:') !== false && strpos($css, '.btn.small,.btn.sm,.btn.xs,.btn.btn-sm{padding:5px 11px') !== false,
     'U1 · three button kinds; the older names take the matching kind');
t_ok((bool) preg_match('#\.btn\{border-radius:var\(--radius-sm\);font-weight:600;padding:9px 16px;\s*display:inline-flex;align-items:center;justify-content:center#', $css)
  && strpos($css, 'button,.sxw-bt,[class$="-btn"],[class*="-btn "],[class$="-cta"],[class*="-cta "]{text-align:center;justify-content:center}') !== false,
     'U1 · every button\'s content is centred');
t_ok(strpos($css, '.badge{display:inline-block;padding:3px 9px;border-radius:20px;font-size:11.5px;font-weight:700;white-space:nowrap}') !== false,
     'U1 · the older status badge is the same rounded label');

// ---- C: Release Note behind Show ------------------------------------------------------
$id = $src('lib/idems.php');
t_ok(strpos($id, "\$rnFold = (\$s['state'] ?? '') === 'blocked';") !== false && strpos($id, "<<?= \$rnFold ? 'details' : 'div' ?> class=\"pb-release\"") !== false
  && strpos($id, '<span class="btn small secondary" aria-hidden="true">Show</span>') !== false,
     'C · "Release Note — not yet" is folded behind Show; "Create" and "Open" stay open');

// ---- docs agree --------------------------------------------------------------------------
t_ok(strpos($src('../docs/05-ui-ux-blueprint.md'), 'One KPI card (owner, 3 Dec 2026)') !== false, 'Docs and code agree (UI/UX blueprint)');
