<?php
  $u = current_user();
  $cur = trim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
  // active-state helper: mark an item active when the current route matches any of its route prefixes
  $navOn = function(array $routes) use ($cur) {
    //  A route lights its own item and its sub-pages ("call" → "call-new"), but only at a word
    //  break: "capa" (corrective actions) must not light up on "capacity-outlook" (3 Dec 2026).
    foreach ($routes as $r) { if ($cur === $r || ($r !== '' && strpos($cur, $r) === 0 && strpbrk($cur[strlen($r)] ?? '-', '-/_?') !== false)) return ' on'; }
    return ($cur === '' && in_array('', $routes, true)) ? ' on' : '';
  };
  $office = ($u && ($u['home_office_id'] ?? null)) ? ops_val("SELECT name FROM offices WHERE id=?", [$u['home_office_id']]) : '';
  $isInsp = $u ? (function_exists('is_field_inspector') ? is_field_inspector() : is_inspector()) : false;

  // ---------------------------------------------------------------------------
  //  Groups that fold
  //
  //  A master admin is offered about forty destinations, and they were all
  //  expanded, all the time, weighted the same. On a phone that is a wall you
  //  scroll rather than a menu you read — the owner's words were "cluttered and
  //  very difficult to find things", and they were right.
  //
  //  $grp opens a foldable section, $endgrp closes it. The heading is a real
  //  <button> so it works by keyboard and reads correctly to a screen reader.
  //  Which sections are open is remembered per browser, and the section holding
  //  the page you are on is forced open whatever the memory says — otherwise you
  //  can be looking at a screen whose menu entry is hidden.
  // ---------------------------------------------------------------------------
  $grpN = 0;
  $curGrp = '';
  $grp = function ($label) use (&$grpN, &$curGrp) {
      $grpN++;
      $id = 'sec' . $grpN;
      $curGrp = $label;
      echo '<button type="button" class="s-grp" data-sec="' . e($label) . '" aria-controls="' . $id . '" aria-expanded="true">'
         . '<span class="s-grp-t">' . e($label) . '</span><span class="s-grp-c" aria-hidden="true">›</span></button>'
         . '<div class="s-sec" id="' . $id . '">';
  };
  // Before closing each group, drop in any no-code custom forms filed under it,
  // so a new form appears in the menu under its module with no code change.
  $endgrp = function () use (&$curGrp) {
      if (function_exists('custom_forms_nav')) custom_forms_nav($curGrp);
      echo '</div>';
  };
?><!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title ?? app_name()) ?></title>
<?php // The forms on the page are given this automatically on the way out. The
      // few places that post without a form — quick-add, for one — read it here. ?>
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<link rel="stylesheet" href="/assets/css/app.css<?= function_exists('asset_v') ? asset_v() : '' ?>">
<link rel="manifest" href="/manifest.php">
<meta name="theme-color" content="<?= e(setting_get('c_primary', '') ?: '#1e40af') ?>">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<?= theme_style_tag() ?>
<script src="/assets/js/offline.js<?= function_exists('asset_v') ? asset_v() : '' ?>" defer></script>
<script>
  // Applied before first paint: a rail that flashes open then snaps shut
  // on every page load is worse than one that never collapsed.
  try { if (localStorage.getItem("navCollapsed") === "1") document.documentElement.classList.add("nav-collapsed"); } catch (e) {}
</script>
</head><body class="<?= $u ? 'app' : '' ?><?= $isInsp ? ' inspector' : '' ?>" data-upload-max="<?= function_exists('upload_post_max_bytes') ? (int)upload_post_max_bytes() : 0 ?>"<?php
  // Plan 42 step A — screens switched off for this company: app.js hides the links to them.
  if ($u && function_exists('feat_client_rules') && ($__fr = feat_client_rules())) echo ' data-feat-off="' . htmlspecialchars(json_encode($__fr), ENT_QUOTES) . '"'; ?>>
<?php if (function_exists('app_is_demo_copy') && app_is_demo_copy()): ?>
<div role="status" class="demo-bar">DEMO — sample data. Every name and number here is an example; no e-mail leaves this site.</div>
<?php elseif (function_exists('app_is_test_copy') && app_is_test_copy()): ?>
<div role="status" style="background:#7c2d12;color:#fff;text-align:center;padding:6px 12px;font-size:13px;font-weight:600;position:sticky;top:0;z-index:89">TEST COPY — not the live system. <?= e(app_test_mail_banner()) ?> Payments: Razorpay test keys only.</div>
<?php endif; ?>
<?php if ($u): ?>
<div class="shell">
  <aside class="side" id="side">
    <div class="side-brand">
      <?php // The company's logo AND its name (owner, 8 Nov 2026: with a logo uploaded the
            // name disappeared). Collapsed, only the logo / first letter shows. ?>
      <a class="sb-logo" href="/" title="<?= e(app_name()) ?>"><?php $lg = logo_html(); echo ($lg ?: '<span class="sb-mono">'.e(mb_substr(app_name(),0,1)).'</span>') . '<b>'.e(app_name()).'</b>'; ?></a>
      <button class="side-close" aria-label="Close menu" onclick="document.getElementById('side').classList.remove('open');document.getElementById('scrim').classList.remove('on');">✕</button>
      <?php // Desktop only: shrink the rail to icons so a wide register gets the
            // screen. The choice is remembered per browser. ?>
      <button class="side-collapse" id="navCollapse" type="button" aria-label="Collapse the menu" title="Collapse the menu">«</button>
    </div>
    <nav class="side-nav">
      <?php // With forty destinations, typing three letters beats any amount of
            // grouping. It filters what is already on the page — no request, no
            // index to keep in step with the menu, and it works offline. ?>
      <div class="s-find">
        <input type="search" id="navFind" class="s-find-in" placeholder="Find a screen…"
               autocomplete="off" spellcheck="false" aria-label="Find a screen">
        <button type="button" class="s-find-x" id="navFindX" aria-label="Clear" hidden>✕</button>
      </div>
      <p class="s-find-none" id="navFindNone" hidden>Nothing matches that.</p>
      <a class="s-item<?= $navOn(['']) ?>" href="/"><span class="s-ic">🏠</span><span><?= !empty($isInsp) ? 'Home' : 'Dashboard' ?></span></a>
      <?php if (function_exists('superadmin_can') && superadmin_can()): // platform owner only — never inside a company workspace ?>
      <a class="s-item<?= $navOn(['owner']) ?>" href="/owner"><span class="s-ic">🧭</span><span>Owner home</span></a>
      <a class="s-item<?= $navOn(['platform-setup']) ?>" href="/platform-setup"><span class="s-ic">🚦</span><span>Platform setup</span></a>
      <?php elseif (function_exists('superadmin_locked') && superadmin_locked() && is_master() && current_tenant() === ''): // locked to its own address ?>
      <a class="s-item" href="https://<?= htmlspecialchars(superadmin_host(), ENT_QUOTES) ?>/owner"><span class="s-ic">🏛️</span><span>Super Admin ↗</span></a>
      <?php endif; ?>
      <?php // Also in the top bar, but a destination in the menu is how people
            // discover that searching records is a thing at all. ?>
      <a class="s-item<?= $navOn(['search']) ?>" href="/search"><span class="s-ic">🔍</span><span>Search records</span></a>
      <?php // Where a handover between selling, doing and billing was skipped. ?>
      <?php if (function_exists('chain_can') && chain_can() && (!function_exists('feat_on') || feat_on('/flow-gaps'))): ?>
        <a class="s-item<?= $navOn(['flow-gaps']) ?>" href="/flow-gaps"><span class="s-ic">🔗</span><span>Where the flow is broken</span></a>
      <?php endif; ?>
      <?php // The one screen that answers "what should I do today" with money attached.
            // It sits above the module groups on purpose: it is cross-module, and a
            // person who only opens one screen a day should open this one. ?>
      <?php if (function_exists('adv_can') && adv_can() && (!function_exists('feat_on') || feat_on('/advisor'))): ?>
        <a class="s-item<?= $navOn(['advisor']) ?>" href="/advisor"><span class="s-ic">🩺</span><span>What to fix</span></a>
      <?php endif; ?>

      <?php // Every label below is the first words of the page heading it opens,
            // and every business noun comes from Settings -> Terminology. ?>
      <?php if ($isInsp): ?>
        <?php // The engineer performs the inspection AND writes the report, so the
              // report register belongs on their menu. They already hold
              // mod.idems.view/edit — this branch simply never offered it, and the
              // person who writes every report had a two-item menu. ?>
        <?php // Owner's pictures, 2 Dec 2026: the engineer's menu is flat — Home, My Jobs,
              //  My Work, Voucher, Reports — nothing folded away. ?>
        <?php //  Owner, 7 Dec 2026: My jobs and the reports show while there is site work (a deputation
              //  today or coming up, or a report to finish) — the same rule for every designation. ?>
        <?php $siteNow = function_exists('site_work_now') && site_work_now(); ?>
        <?php if ($siteNow): ?><a class="s-item<?= $navOn(['my-jobs']) ?>" href="/my-jobs"><span class="s-ic">🗂</span><span>My <?= e(Tlp('job')) ?></span></a><?php endif; ?>
        <a class="s-item<?= $navOn(['my-work']) ?>" href="/my-work"><span class="s-ic">📝</span><span>My Work</span></a>
        <?php if ($siteNow && can('mod.idems.view')): ?>
          <a class="s-item<?= $navOn(['documents','document','document-edit','document-fill']) ?>" href="/documents"><span class="s-ic">📄</span><span>My <?= e(Tlp('report')) ?></span></a>
          <?php if (can('mod.idems.edit')): ?><a class="s-item<?= $navOn(['document-new']) ?>" href="/document-new"><span class="s-ic">➕</span><span><?= e(ucfirst(T_NEW('report'))) ?></span></a><?php endif; ?>
          <a class="s-item<?= $navOn(['endorsements','endorsement','endorsement-new','endorsement-edit']) ?>" href="/endorsements"><span class="s-ic">✅</span><span><?= e(THP('endorsement')) ?></span></a>
        <?php endif; ?>
        <a class="s-item<?= $navOn(['vouchers','voucher']) ?>" href="/vouchers"><span class="s-ic">🧾</span><span>My <?= e(Tlp('voucher')) ?> / Expenses</span></a>
        <?php if (function_exists('custom_forms_nav')) custom_forms_nav('My work'); ?>
        <?php //  Owner, 7 Dec 2026 — "tick = in the menu": any other area this engineer has been given
              //  (Quality, Reporting, …) is listed under the flat menu, by the same rule the desk menu uses. ?>
        <?php $inspMore = function_exists('home_area_list') ? home_area_list() : []; if ($inspMore): ?>
          <div class="s-group" style="font-size:11px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:var(--muted);padding:10px 12px 4px">More</div>
          <?php foreach ($inspMore as $im): ?>
          <a class="s-item<?= $navOn(ops_area_routes($im['area'])) ?>" href="<?= e($im['href']) ?>"><span class="s-ic"><?= $im['icon'] ?></span><span><?= e($im['label']) ?></span></a>
          <?php endforeach; ?>
        <?php endif; ?>
      <?php else: ?>
        <?php //  Owner, 7 Dec 2026 — a desk person who can also be sent to site sees their own site work. ?>
        <?php //  Owner, 7 Dec 2026: shown only while this person has site work (deputed today / coming up,
              //  or a report to finish); "My vouchers" is for every designation, always. ?>
        <?php if (function_exists('site_work_person') && site_work_person() && function_exists('site_work_now') && site_work_now()): ?>
          <div class="s-group" style="font-size:11px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:var(--muted);padding:10px 12px 4px">Today's work</div>
          <a class="s-item<?= $navOn(['my-jobs']) ?>" href="/my-jobs"><span class="s-ic">🦺</span><span>My <?= e(Tlp('job')) ?></span></a>
          <?php if (can('mod.idems.view')): ?><a class="s-item<?= $navOn(['documents','document','document-edit','document-fill']) ?>" href="/documents"><span class="s-ic">📃</span><span>My <?= e(Tlp('report')) ?></span></a><?php endif; ?>
          <div style="height:1px;background:var(--border);margin:6px 12px"></div>
        <?php endif; ?>
        <a class="s-item<?= $navOn(['vouchers','voucher']) ?>" href="/vouchers"><span class="s-ic">💳</span><span>My <?= e(Tlp('voucher')) ?> / Expenses</span></a>
        <?php // Every area below is a flat link to its Home (a page that lays out
              //  the area's screens as tiles), not a folding accordion. Visibility
              //  and the highlight route-set both come from lib/areas.php, so the
              //  rail and the landing page can never disagree. ?>
        <?php if (ops_area_has('sales')):
              //  Owner, 21 Nov 2026 (Sales redesign, decision 1): Sales home is the Sales landing
              //  page. Only the address of this one link changes, and only for a person who may
              //  open Sales home with its feature on; everyone else still lands on /sales, which
              //  keeps working for all (nothing redirects). ?>
        <?php $navSalesHref = (function_exists('sx_can') && sx_can() && (!function_exists('feat_on') || feat_on('/sales-home'))) ? '/sales-home' : '/sales'; ?>
        <a class="s-item<?= $navOn(ops_area_routes('sales')) ?>" href="<?= e($navSalesHref) ?>"><span class="s-ic">🎯</span><span>Sales</span></a>
        <?php endif; ?>

        <?php // Connect — the technical-manpower marketplace, its own rail item,
              //  shown only when the module is enabled and the viewer may use it. ?>
        <?php if (ops_area_has('marketplace')): ?>
        <a class="s-item<?= $navOn(ops_area_routes('marketplace')) ?>" href="/marketplace"><span class="s-ic">🧑‍🏭</span><span>Marketplace</span></a>
        <?php endif; ?>

        <?php // Operations is no longer a folding group. Tapping it navigates to
              // the Operations Home, where every one of the screens that used to
              // hang under this heading is laid out on the page with its live
              // state. The link is "on" for any Operations-area route so you are
              // never on an Operations screen with nothing highlighted. ?>
        <?php // Stage 6: field Operations is hidden for a company whose capability
              // mix has no operational work (e.g. a pure recruiter who only places
              // people). Permissive until an operating company is designated. ?>
        <?php // NOTE: mod.hiring.view was removed from this condition. Recruitment is
              // its own rail item below; leaving it here made the Operations menu
              // appear on a Recruitment-only install (the modules-off leak). Operations
              // now shows only for real Operations work AND when the module is licensed. ?>
        <?php if (function_exists('menu_shows_operations') && menu_shows_operations()): ?>
        <a class="s-item<?= $navOn(['operations','ops-desk','calls','call','jobs','job','deputations','availability','schedule','capacity-outlook','schedule-register','recurring','timesheet','ratings','vouchers','voucher','attendance-recon','contract-overrides']) ?>" href="/operations"><span class="s-ic">🛠️</span><span>Operations</span></a>
        <?php endif; ?>

        <?php // Recruitment Command Centre — promoted to its own rail item so the
              // pipeline dashboard is one tap from anywhere, not buried in a tab
              // of the Operations Home. Same gate as the Operations recruitment
              // tile, which still exists. ?>
        <?php // Stage 6: Recruitment shows for companies whose mix includes people
              // supply/recruitment (the 'hr' module); a pure inspection body without
              // staffing/recruitment capabilities does not see it. Permissive default. ?>
        <?php if (can('mod.hiring.view') && (!function_exists('connect_cap_owner_shows')||connect_cap_owner_shows('hr'))): ?>
        <a class="s-item<?= $navOn(['recruitment-cc','recruitment','requisitions','requisition','requisition-new','requisition-edit','candidates','candidate','recruit-config','req-ai-extract']) ?>" href="/recruitment"><span class="s-ic">🧑‍💼</span><span>Recruitment</span></a>
        <?php endif; ?>

        <?php if (ops_area_has('quality')): ?>
        <a class="s-item<?= $navOn(ops_area_routes('quality')) ?>" href="/quality"><span class="s-ic">🛡️</span><span>Quality &amp; Accreditation</span></a>
        <?php endif; ?>

        <?php if (ops_area_has('reporting')): ?>
        <a class="s-item<?= $navOn(ops_area_routes('reporting')) ?>" href="/reporting"><span class="s-ic">📑</span><span>Reporting</span></a>
        <?php endif; ?>

        <?php if (ops_area_has('money')): ?>
        <a class="s-item<?= $navOn(ops_area_routes('money')) ?>" href="/money"><span class="s-ic">💰</span><span>Money</span></a>
        <?php endif; ?>

        <?php if (ops_area_has('insights')): ?>
        <a class="s-item<?= $navOn(ops_area_routes('insights')) ?>" href="/insights"><span class="s-ic">📊</span><span>Insights</span></a>
        <?php endif; ?>

        <?php if (ops_area_has('directory')): ?>
        <a class="s-item<?= $navOn(ops_area_routes('directory')) ?>" href="/directory"><span class="s-ic">🏢</span><span>Directory</span></a>
        <?php endif; ?>

        <?php if (ops_area_has('admin')): ?>
        <a class="s-item<?= $navOn(ops_area_routes('admin')) ?>" href="/admin"><span class="s-ic">⚙️</span><span>Admin</span></a>
        <?php endif; ?>
      <?php endif; ?>
    </nav>
    <?php // Owner, 1 Dec 2026 (phone screens OK, question 1): on a phone the account links
          // live here, in the ☰ menu, so the top bar is one row. On a laptop they stay in the bar.
          // Owner, 2 Dec 2026: the same place for every role — the bottom of the menu — and as a
          // row of symbols (with a one-word caption) so they take one line and are easy to reach.
          require_once __DIR__ . '/ops/_rec_ui.php'; ?>
    <div class="side-acct" aria-label="My account">
      <a class="sa-ic" href="/my-signature" title="Signature"><?= rec_icon('pen') ?><span>Signature</span></a>
      <a class="sa-ic" href="/change-password" title="Change password"><?= rec_icon('key') ?><span>Password</span></a>
      <a class="sa-ic<?= twofa_on($u) ? ' is-on' : '' ?>" href="/two-factor" title="Two-step sign-in<?= twofa_on($u) ? ' — on' : '' ?>"><?= rec_icon('shield') ?><span>Two-step</span></a>
      <a class="sa-ic sa-out" href="/logout" title="Logout"><?= rec_icon('logout') ?><span>Logout</span></a>
    </div>
    <div class="side-foot">
      <span class="sf-av"><?= e(mb_strtoupper(mb_substr(user_name($u),0,2))) ?></span>
      <div class="sf-id">
        <b><?= e(user_name($u)) ?></b>
        <small><?= e(role_label($u)) ?></small>
      </div>
    </div>
  </aside>
  <div class="scrim" id="scrim" onclick="document.getElementById('side').classList.remove('open');this.classList.remove('on');"></div>
  <script>
  (function () {
    // Copy each item's own label onto the element, so the collapsed rail can
    // show it as a tooltip without duplicating every string in the markup.
    document.querySelectorAll(".side-nav .s-item").forEach(function (a) {
      var lab = a.querySelector("span:not(.s-ic)");
      if (lab) a.setAttribute("data-label", lab.textContent.trim());
    });

    // ---- Folding groups -------------------------------------------------
    // Closed to start with, and one open at a time — an accordion, not a set of
    // independent switches. The first version defaulted every group to OPEN,
    // which meant a master admin still met all 48 destinations at once on a
    // first visit: the wall this was supposed to remove.
    //
    // Two rules survive from that version because they are about not stranding
    // anybody: the section holding the page you are on is forced open whatever
    // the memory says, and the 60px icon rail is untouched (at that width there
    // is no heading to click to get a section back).
    //
    // What is remembered is now which ONE section is open, not which are shut.
    var openSec = "";
    try { openSec = localStorage.getItem("navOpen") || ""; } catch (e3) { openSec = ""; }
    function save() { try { localStorage.setItem("navOpen", openSec); } catch (e4) {} }

    var groups = [];
    document.querySelectorAll(".side-nav .s-grp").forEach(function (h) {
      var sec = h.nextElementSibling;
      if (!sec || !sec.classList.contains("s-sec")) return;
      var name = h.getAttribute("data-sec") || "";
      var here = !!sec.querySelector(".s-item.on");
      function apply(o) {
        sec.hidden = !o;
        h.setAttribute("aria-expanded", o ? "true" : "false");
        h.classList.toggle("shut", !o);
      }
      var g = { h: h, sec: sec, name: name, here: here, apply: apply };
      groups.push(g);
      // Where you are wins over what you last opened.
      if (here) openSec = name;
      h.addEventListener("click", function () {
        var opening = sec.hidden;
        openSec = opening ? name : "";
        groups.forEach(function (x) { x.apply(opening && x.name === name); });
        save();
      });
    });
    groups.forEach(function (g) { g.apply(g.name === openSec); });
    save();

    // ---- Type to find ---------------------------------------------------
    var find = document.getElementById("navFind");
    var findX = document.getElementById("navFindX");
    var findNone = document.getElementById("navFindNone");
    if (find) {
      var nav = document.querySelector(".side-nav");
      function runFilter() {
        var q = find.value.trim().toLowerCase();
        findX.hidden = q === "";
        nav.classList.toggle("filtering", q !== "");
        var hits = 0;
        document.querySelectorAll(".side-nav .s-item").forEach(function (a) {
          var hit = q === "" || (a.getAttribute("data-label") || "").toLowerCase().indexOf(q) >= 0;
          a.hidden = !hit;
          if (hit) hits++;
        });
        // While filtering, every section is opened and any that has no match is
        // taken off screen with its heading — a heading over nothing reads as a
        // broken page.
        document.querySelectorAll(".side-nav .s-grp").forEach(function (h) {
          var sec = h.nextElementSibling;
          if (!sec || !sec.classList.contains("s-sec")) return;
          if (q === "") { h.hidden = false; sec.hidden = h.classList.contains("shut"); return; }
          var any = !!sec.querySelector(".s-item:not([hidden])");
          h.hidden = !any;
          sec.hidden = !any;
        });
        findNone.hidden = !(q !== "" && hits === 0);
      }
      find.addEventListener("input", runFilter);
      find.addEventListener("keydown", function (e5) {
        if (e5.key === "Escape") { find.value = ""; runFilter(); find.blur(); }
        // Enter opens the only thing left, so three letters and a tap is the
        // whole journey.
        if (e5.key === "Enter") {
          var first = document.querySelector(".side-nav .s-item:not([hidden])");
          if (first) first.click();
        }
      });
      findX.addEventListener("click", function () { find.value = ""; runFilter(); find.focus(); });
    }
    var btn = document.getElementById("navCollapse");
    if (!btn) return;
    function sync() {
      var on = document.documentElement.classList.contains("nav-collapsed");
      btn.textContent = on ? "»" : "«";
      btn.title = on ? "Expand the menu" : "Collapse the menu";
      btn.setAttribute("aria-label", btn.title);
    }
    btn.addEventListener("click", function (e) {
      e.stopPropagation();
      var on = document.documentElement.classList.toggle("nav-collapsed");
      document.documentElement.classList.remove("nav-peek");
      try { localStorage.setItem("navCollapsed", on ? "1" : "0"); } catch (e2) {}
      sync();
    });
    sync();

    // §m — while the rail is collapsed, clicking it opens the full menu over the
    // page, and clicking anywhere else closes it again. That keeps a wide
    // register at full width without making the menu two clicks away.
    var side = document.getElementById("side");
    if (side) {
      side.addEventListener("click", function (e) {
        if (e.target.closest("#navCollapse")) return;
        if (!document.documentElement.classList.contains("nav-collapsed")) return;
        // A menu item click is a navigation, not a request to peek.
        if (e.target.closest(".s-item")) return;
        document.documentElement.classList.add("nav-peek");
      });
    }
    document.addEventListener("click", function (e) {
      if (side && side.contains(e.target)) return;
      document.documentElement.classList.remove("nav-peek");
    });
    document.addEventListener("keydown", function (e) {
      if (e.key === "Escape") document.documentElement.classList.remove("nav-peek");
    });
  })();
  </script>

  <?php // ---- "Go to anything" command palette --------------------------------
        //  A global jump list over every screen the user may open (ops_nav_index),
        //  with ★ pinned favourites and recent screens remembered per browser.
        //  Purely additive: the rail, the tiles and the record search are all
        //  untouched — this is a fourth, faster way in. ?>
  <div class="cmdk" id="cmdk" hidden aria-hidden="true">
    <div class="cmdk-back" id="cmdkBack"></div>
    <div class="cmdk-box" role="dialog" aria-modal="true" aria-label="Go to a screen">
      <div class="cmdk-in-wrap">
        <span class="cmdk-in-ic" aria-hidden="true">🧭</span>
        <input type="search" id="cmdkIn" class="cmdk-in" placeholder="Go to a screen…  (type to filter)"
               autocomplete="off" spellcheck="false" aria-label="Go to a screen">
        <kbd class="cmdk-esc">Esc</kbd>
      </div>
      <div class="cmdk-list" id="cmdkList" role="listbox" aria-label="Screens"></div>
      <div class="cmdk-foot">
        <span><kbd>↑</kbd><kbd>↓</kbd> move · <kbd>↵</kbd> open · <kbd>Esc</kbd> close</span>
        <span class="cmdk-foot-r">★ to pin</span>
      </div>
    </div>
  </div>
  <script id="cmdkData" type="application/json"><?= json_encode(function_exists('ops_nav_index') ? ops_nav_index() : [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
  <script>
  (function () {
    var root = document.getElementById("cmdk");
    if (!root) return;
    var dataEl = document.getElementById("cmdkData");
    var ITEMS = [];
    try { ITEMS = JSON.parse(dataEl.textContent || "[]"); } catch (e) { ITEMS = []; }
    var input = document.getElementById("cmdkIn");
    var list  = document.getElementById("cmdkList");
    var back  = document.getElementById("cmdkBack");
    var PIN_KEY = "cmdkPins", REC_KEY = "cmdkRecent";
    var active = -1, rows = [];

    function load(k) { try { return JSON.parse(localStorage.getItem(k) || "[]"); } catch (e) { return []; } }
    function save(k, v) { try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) {} }
    function pins() { return load(PIN_KEY); }
    function isPinned(url) { return pins().indexOf(url) >= 0; }
    function togglePin(url) {
      var p = pins(), i = p.indexOf(url);
      if (i >= 0) p.splice(i, 1); else p.unshift(url);
      save(PIN_KEY, p.slice(0, 40));
    }
    function pushRecent(url) {
      var r = load(REC_KEY); var i = r.indexOf(url);
      if (i >= 0) r.splice(i, 1);
      r.unshift(url); save(REC_KEY, r.slice(0, 8));
    }
    var byUrl = {};
    ITEMS.forEach(function (it) { if (!byUrl[it.url]) byUrl[it.url] = it; });

    function esc(s) { return (s == null ? "" : String(s)).replace(/[&<>"]/g, function (c) { return {"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;"}[c]; }); }

    // Simple subsequence/substring score: substring in label beats scattered.
    function score(it, q) {
      var l = it.label.toLowerCase(), a = (it.area || "").toLowerCase(), d = (it.desc || "").toLowerCase();
      if (q === "") return 0;
      var i = l.indexOf(q);
      if (i === 0) return 100; if (i > 0) return 80;
      if (a.indexOf(q) >= 0) return 55;
      if (d.indexOf(q) >= 0) return 40;
      // subsequence over label
      var qi = 0; for (var k = 0; k < l.length && qi < q.length; k++) if (l[k] === q[qi]) qi++;
      return qi === q.length ? 20 : -1;
    }

    function rowHtml(it, pinned) {
      return '<div class="cmdk-row" role="option" data-url="' + esc(it.url) + '" tabindex="-1">'
        + '<span class="cmdk-ic">' + esc(it.icon || "•") + '</span>'
        + '<span class="cmdk-tx"><span class="cmdk-lb">' + esc(it.label)
        + (it.kind === "action" ? ' <span class="cmdk-tag">action</span>' : '') + '</span>'
        + '<span class="cmdk-ar">' + esc(it.area || "") + (it.desc ? ' · ' + esc(it.desc) : '') + '</span></span>'
        + '<button type="button" class="cmdk-pin' + (pinned ? ' on' : '') + '" data-pin="' + esc(it.url) + '" aria-label="Pin" title="Pin / unpin">★</button>'
        + '</div>';
    }
    function group(title, items) {
      if (!items.length) return "";
      var h = '<div class="cmdk-grp">' + esc(title) + '</div>';
      var seen = {};
      items.forEach(function (it) { if (it && !seen[it.url]) { seen[it.url] = 1; h += rowHtml(it, isPinned(it.url)); } });
      return h;
    }

    function render() {
      var q = input.value.trim().toLowerCase();
      var html = "";
      if (q === "") {
        var pinnedItems = pins().map(function (u) { return byUrl[u]; }).filter(Boolean);
        var recentItems = load(REC_KEY).map(function (u) { return byUrl[u]; }).filter(Boolean);
        html += group("★ Pinned", pinnedItems);
        html += group("Recent", recentItems);
        // Everything else, grouped by area, in registry order.
        var areas = [], byArea = {};
        ITEMS.forEach(function (it) { if (!byArea[it.area]) { byArea[it.area] = []; areas.push(it.area); } byArea[it.area].push(it); });
        areas.forEach(function (a) { html += group(a, byArea[a]); });
      } else {
        var scored = [];
        ITEMS.forEach(function (it) { var s = score(it, q); if (s >= 0) scored.push([s, it]); });
        scored.sort(function (a, b) { return b[0] - a[0] || a[1].label.length - b[1].label.length; });
        var items = scored.map(function (x) { return x[1]; });
        html = items.length ? group("Results", items) : '<div class="cmdk-none">Nothing matches “' + esc(q) + '”.</div>';
      }
      list.innerHTML = html;
      rows = [].slice.call(list.querySelectorAll(".cmdk-row"));
      active = rows.length ? 0 : -1;
      paint();
    }
    function paint() {
      rows.forEach(function (r, i) { r.classList.toggle("on", i === active); });
      if (active >= 0 && rows[active]) rows[active].scrollIntoView({ block: "nearest" });
    }
    function go(url) { if (url) { pushRecent(url); window.location.href = url; } }

    function open() {
      root.hidden = false; root.setAttribute("aria-hidden", "false");
      document.documentElement.classList.add("cmdk-open");
      input.value = ""; render();
      setTimeout(function () { input.focus(); }, 20);
    }
    function close() {
      root.hidden = true; root.setAttribute("aria-hidden", "true");
      document.documentElement.classList.remove("cmdk-open");
    }
    function toggle() { root.hidden ? open() : close(); }

    // The button lives further down the page than this script, so it is not in
    // the DOM yet when this runs — a direct addEventListener here bound to null
    // and the button did nothing (only the Ctrl/⌘-K keydown worked). Delegating
    // off document catches the click whenever the button is finally present.
    document.addEventListener("click", function (e) {
      if (e.target.closest("#cmdkBtn")) { e.preventDefault(); open(); }
    });
    if (back) back.addEventListener("click", close);
    input.addEventListener("input", render);
    list.addEventListener("click", function (e) {
      var pin = e.target.closest(".cmdk-pin");
      if (pin) { e.stopPropagation(); togglePin(pin.getAttribute("data-pin")); render(); return; }
      var row = e.target.closest(".cmdk-row");
      if (row) go(row.getAttribute("data-url"));
    });
    input.addEventListener("keydown", function (e) {
      if (e.key === "ArrowDown") { e.preventDefault(); if (rows.length) { active = (active + 1) % rows.length; paint(); } }
      else if (e.key === "ArrowUp") { e.preventDefault(); if (rows.length) { active = (active - 1 + rows.length) % rows.length; paint(); } }
      else if (e.key === "Enter") { e.preventDefault(); if (active >= 0 && rows[active]) go(rows[active].getAttribute("data-url")); }
      else if (e.key === "Escape") { e.preventDefault(); close(); }
    });
    // Global shortcut: Ctrl/⌘-K anywhere opens it; Esc closes.
    document.addEventListener("keydown", function (e) {
      if ((e.metaKey || e.ctrlKey) && (e.key === "k" || e.key === "K")) { e.preventDefault(); toggle(); }
      else if (e.key === "Escape" && !root.hidden) { close(); }
    });
  })();
  </script>

  <div class="main">
    <header class="topbar-slim">
      <button class="nav-toggle" aria-label="Menu" onclick="document.getElementById('side').classList.add('open');document.getElementById('scrim').classList.add('on');">☰</button>
      <?php // Universal "back one step" — retraces the exact drill-down path (module →
            //  module → record), one click at a time, back to where you started. Hidden
            //  when there is nothing to go back to (a fresh tab / deep link, or the home
            //  screen), so it never dead-ends. Absolute position stays on the breadcrumbs. ?>
      <?php // G2 (owner, 5 Dec 2026): the page's own ← Back (below) is the one back control; this
            //  top-bar arrow (history.back()) is kept only for a screen without that row. ?>
      <button class="nav-toggle tb-back" id="tbBack" type="button" aria-label="Back one step" title="Back one step" onclick="history.back()" hidden style="font-weight:700">←</button>
      <a class="tb-brand" href="/"><?= e(app_name()) ?></a>
      <?php // Records, not screens. The box in the rail below filters the MENU;
            // this one searches what is IN the registers. They were confusable
            // while there was only one of them, which is half of why nobody
            // could find a record without knowing which register held it. ?>
      <form class="tb-search" method="get" action="/search" role="search">
        <label class="sr-only" for="gsearch">Search every register</label>
        <input id="gsearch" type="search" name="q" autocomplete="off" spellcheck="false"
               value="<?= e($cur === 'search' ? (string)($_GET['q'] ?? '') : '') ?>"
               placeholder="Search records…  (/)">
        <button type="submit" aria-label="Search">🔍</button>
      </form>
      <?php // "Go to anything" — a jump list of every screen you may open, from a
            // button that is always in the top bar (so it is reachable on a phone
            // without opening the hamburger). Ctrl/⌘-K opens it too. ?>
      <button type="button" class="tb-cmdk" id="cmdkBtn" aria-label="Go to any screen" title="Go to any screen  (Ctrl/⌘ K)">
        <span aria-hidden="true">🧭</span><span class="tb-cmdk-t">Go to…</span><kbd class="tb-cmdk-k">⌘K</kbd>
      </button>
      <div class="tb-spacer"></div>
      <?php if ($office): ?><span class="tb-chip">📍 <?= e($office) ?></span><?php endif; ?>
      <span class="tb-chip"<?= (function_exists('fy_is_pinned') && fy_is_pinned()) ? ' title="Pinned in Settings — registers open on this year, not today\'s"' : '' ?>>FY <?= e(function_exists('active_fy') ? active_fy() : current_fy()) ?><?= (function_exists('fy_is_pinned') && fy_is_pinned()) ? ' 📌' : '' ?></span>
      <span class="tb-user">
        <a href="/my-signature" class="tb-sig" title="Upload or draw the signature that goes on your approved documents and quotations">✍️ <span>Signature</span></a>
        <a href="/change-password" title="Change password">🔑</a>
        <a href="/two-factor" title="Two-step sign-in — a code from your phone as well as your password"><?= twofa_on($u) ? '🛡️' : '🛡' ?></a>
        <a class="tb-logout" href="/logout">Logout</a>
      </span>
      <?php // FD-05 (owner, 2 Dec 2026): on a phone this round button with the person's
            //  initials opens the menu with Signature · Change password · Two-step sign-in ·
            //  Logout. Owner, 2 Dec 2026 (later): the same for everyone — the account links
            //  sit at the bottom of the menu for every role. Shown only on a phone, by CSS. ?>
      <button type="button" class="tb-me" aria-label="My account — Signature, Change password, Logout" title="My account"
              onclick="document.getElementById('side').classList.add('open');document.getElementById('scrim').classList.add('on');var sa=document.querySelector('#side .side-acct');if(sa&&sa.scrollIntoView)sa.scrollIntoView({block:'nearest'});"><?= e(mb_strtoupper(mb_substr(user_name($u), 0, 2))) ?></button>
    </header>
    <script>(function(){var b=document.getElementById('tbBack');if(!b)return;
      // Show it once we're at least one step into the app (not a fresh tab), and not on home.
      document.addEventListener('DOMContentLoaded',function(){ try{ if(history.length>1 && location.pathname!=='/' && location.pathname!=='' && !document.getElementById('pgBack')) b.hidden=false; }catch(e){} });
    })();</script>
    <?php // Web-first punch bar: a field engineer punches in/out for today from
          // the very top of the app on any device — no Android app, no job screen.
          // Renders to nothing for anyone who is not a field engineer. ?>
    <?php if (function_exists('punch_bar')) echo punch_bar(); ?>
    <main class="container">
    <?php if (function_exists('site_work_card')) echo site_work_card(); ?>
<?php // A role that has been told to use two-step sign-in but has not set it up
      // is nudged on every screen. Not locked out — an inspector who cannot reach
      // Monday's jobs because of a security setting will simply stop using the app. ?>
<?php if (twofa_owed($u)): ?>
      <div class="msg msg-warning">Your role requires two-step sign-in and it is not set up yet.
        <a href="/two-factor"><strong>Set it up now</strong></a> — it takes about a minute and needs only your phone.</div>
<?php endif; ?>
<?php // A company that signed itself up: its trial days, or that it is now
      // view-only, said on every screen with the one way to fix it. ?>
<?php foreach (array_filter([function_exists('saas_access_banner') ? saas_access_banner() : null,
                              function_exists('saas_storage_banner') ? saas_storage_banner() : null]) as $__sb): ?>
      <div class="msg msg-<?= e($__sb['tone']) ?>"><?= e($__sb['text']) ?>
        <?php if ($__sb['link'] !== '' && $cur !== 'subscription'): ?> <a href="<?= e($__sb['link']) ?>"><strong><?= e($__sb['cta']) ?> →</strong></a><?php endif; ?>
        <?php if ($__sb['note'] !== ''): ?> <?= e($__sb['note']) ?><?php endif; ?></div>
<?php endforeach; ?>
<?php
  //  ---- NOBODY IS LEFT STARING AT AN EMPTY SCREEN -------------------------
  //
  //  A role the permission matrix confines to its own branch used to receive
  //  EVERY branch when nobody had given it one (UAT 1.5.4 / H10). That now
  //  closes instead of opening — which is right, but it means a person whose
  //  account was never finished sees empty lists everywhere. An empty list with
  //  no explanation is its own defect: they conclude the system has lost their
  //  work. So the reason is said plainly, once, on whatever screen they are on.
  if (function_exists('scope_needs_home') && scope_needs_home()): ?>
      <div class="msg msg-warning">
        <b>Your account has not been given a branch yet.</b>
        That is why these lists look empty — the system does not yet know whose work to show you.
        Ask your workspace administrator to set your home office on your user record; nothing of yours has been lost.
      </div>
<?php endif; ?>
<?php
  //  And the administrator is told who is affected BEFORE those people call,
  //  rather than finding out from them.
  if (function_exists('scope_unplaced_users') && function_exists('can')
      && (can('users.manage.global') || can('users.manage.branch'))
      && ($__unplaced = scope_unplaced_users())): ?>
      <div class="msg msg-warning">
        <b><?= count($__unplaced) ?> <?= count($__unplaced) === 1 ? 'person has' : 'people have' ?> no branch set</b>,
        so <?= count($__unplaced) === 1 ? 'they see' : 'they see' ?> none of their work.
        <a href="/users"><strong>Set their home office</strong></a> — their records are untouched.
      </div>
<?php endif; ?>
<?php foreach (take_flash() as $m): ?>
      <div class="msg msg-<?= e($m['tag']) ?>"><?= e($m['text']) ?></div>
<?php endforeach; ?>
<?php // ---- R-24: the breadcrumb, drawn once for every screen ----------------
      //  It used to be typed by hand into each view: 277 of them, 80 different
      //  parents, nothing checking any of it, and 128 screens with none at all.
      //  Now it is derived from where the screen actually sits (lib/nav.php), so
      //  a screen cannot disagree with the menu about its own place, and a new
      //  screen gets a trail without anybody remembering to type one.
      //
      //  $nav_leaf is the record's own name when the handler knows it
      //  ("INQ-2026-014"), passed through view(); $nav_crumbs = false turns the
      //  trail off for a screen that genuinely has no parent (sign-in, setup).
      //  ---- UAT 1.3.5 / 1.5.5 / 1.6.1 / 1.6.4 / 1.7.1 — ONE STEP BACK --------
      //
      //  Reported eight separate times in one session, in the owner's words:
      //  "when clicked on back does not go one step upward but goes directly to
      //  the admin", and "no option to move just one step back like back arrow
      //  or button".
      //
      //  Both halves were true. The breadcrumb said where you were but offered
      //  no single obvious way back, and the BROWSER's Back button is no answer
      //  for a screen reached by typing its address — there is no history to go
      //  back to, so it leaves the application entirely.
      //
      //  nav_back_info() already worked out the right destination (the referrer
      //  when it is ours, otherwise the trail's parent) and 27 views hand-rolled
      //  their own button from it. The other 129 screens had nothing. Drawing it
      //  here gives every screen the same control, in the same place, and a new
      //  screen gets one without anybody remembering to add it.
      //  ---- G2 (owner, 5 Dec 2026, Q4): "a Back button which will take one step back — to
      //  the screen from which we came — instead of the Breadcrumb … with a Home button on all
      //  pages." ONE row on every screen: ← Back and ⌂ Home. The breadcrumb trail is no longer
      //  drawn (nav_trail() still decides each screen's parent, used below).
      //  Back = the exact screen you came from, remembered per browser tab by app.js
      //  (a form you just saved is skipped). Opened directly, with nothing to go back to, it
      //  goes to the screen's parent — nav_back_info(), the old one-step-up rule.
      $__back = (function_exists('nav_back_info') && ($nav_crumbs ?? true) && $cur !== '')
                ? nav_back_info($cur) : null;
      if ($__back !== null):
          $__bUrl = (!empty($__back['url']) && trim($__back['url'], '/') !== $cur) ? $__back['url'] : '/';
          $__bw = function_exists('nav_back_words') ? nav_back_words($__back) : ($__back['label'] ?? 'Home');
          $__home = function_exists('nav_home_url') ? nav_home_url() : '/';
?>      <div class="crumbrow navrow"><a class="crumb-back" id="pgBack" href="<?= e($__bUrl) ?>" data-parent="<?= e($__bUrl) ?>"
         title="Back to the screen you came from" aria-label="Back to the screen you came from">&larr; Back</a>
        <a class="crumb-back crumb-home" href="<?= e($__home) ?>" title="Home" aria-label="Home">&#8962; Home</a>
<?php
      //  Owner, 22 Nov 2026 (design request 7a): on every Sales screen a "Sales home"
      //  button sits beside Back, in the same place, for anyone who may open Sales home.
      //  OS22-02 (owner, 26 Nov 2026): also the customer register's Sales view and a client
      //  page / 360 opened from Sales — one rule, lib/nav.php nav_sales_home_button().
      if (($nav_crumbs ?? true) && $__home !== '/sales-home' && function_exists('nav_sales_home_button') && nav_sales_home_button($cur, $__back)): ?>
        <a class="crumb-back crumb-sales-home" href="/sales-home" title="Sales home">&#8962; Sales home</a>
<?php endif; ?>
      </div>
<?php endif; ?>
<?php else: ?>
<main class="container">
<?php endif; ?>
