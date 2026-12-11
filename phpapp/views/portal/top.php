<?php
// The client's own shell. Deliberately NOT views/layout_top.php: that one draws
// the staff sidebar, the module menu and the name of whoever is signed in. A
// client should never be one careless include away from any of it, so the
// portal has its own, and it can only link to portal addresses.
$nav = isset($nav) ? (bool)$nav : true;
$here = trim((string)parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH), '/');
// Only what this person actually holds. The routes refuse independently —
// hiding a link is presentation, not access control.
$mktFirst = function_exists('portal_marketplace_first') && portal_marketplace_first();
// A manpower/recruitment agency is a SUPPLY-side portal user, not a client — it
// gets its own bench workspace and must not be mislabelled "Client portal".
$isAgency = function_exists('portal_agency_org') && portal_agency_org();
$portalKind = $isAgency ? 'Agency workspace' : ($mktFirst ? 'Hiring' : 'Client portal');
$canHire  = pcan('market.post') && (!function_exists('connect_enabled') || connect_enabled());
$links = ['portal' => $mktFirst ? 'Hiring home' : 'Overview'];
// A marketplace-first client leads with hiring and is spared the inspection menu
// (which carries nothing for them); an established inspection client keeps both.
if ($canHire) { $links['portal/find'] = 'Find manpower'; $links['portal/hire'] = 'Hire manpower'; $links['portal/roster'] = 'My bench'; $links['portal/reputation'] = 'Our reputation'; }
if (!$mktFirst) {
    if (pcan('calls'))     $links['portal/calls']      = TP('call');
    if (pcan('reports'))   $links['portal/reports']    = 'Reports';
    if (pcan('deputation')) $links['portal/deputations'] = 'Deputations';
    if (pcan('issues') && function_exists('cvp_issues_for')) $links['portal/issues'] = 'Nonconformities';
    if (pcan('invoices'))  $links['portal/invoices']   = 'Invoices';
    if (pcan('request'))   $links['portal/request']    = 'Request an inspection';
}
if (function_exists('portal_agency_org') && portal_agency_org()) $links['portal/bench'] = 'My bench';
// The marketplace plan (subscription, credits, payments) — it existed but no
// menu led to it, so nobody could find it without typing its address.
if ($canHire || $isAgency) $links['portal/plans'] = 'Plan & credits';
if (pcan('complaint') && !$mktFirst) $links['portal/complaints'] = 'Complaints & appeals';
if (function_exists('cvp_notify_count')) {
    $__cn = cvp_notify_count('CLIENT', portal_partner_id());
    $links['portal/alerts'] = 'Alerts' . ($__cn ? ' (' . $__cn . ')' : '');
}
// Offered only where it can actually answer: the assistant reads reports and
// nonconformities, so a user permitted neither is not shown a dead box.
if (function_exists('cvp_ai_available') && cvp_ai_available()
    && (!function_exists('cvp_ai_scope_keys') || cvp_ai_scope_keys('CLIENT')))
    $links['portal/assistant'] = 'Assistant';
if (function_exists('cvp_client_is_admin') && cvp_client_is_admin()) $links['portal/team'] = 'Your team';
// V73 (owner, 11 Dec 2026) — the portal wears the SAME frame as the staff Sales and Operations
// screens: the left menu (.side / .s-item, from app.css), a slim top bar and, on a phone, a bottom
// tab bar. Only the LOOK changed: every link above is still decided by pcan() exactly as before, and
// each route still refuses on its own. The menu is shown in three short groups so a client reads
// "hiring / inspections / account" instead of fifteen words in a row.
$__ic = ['portal' => '🏠', 'portal/find' => '🔍', 'portal/hire' => '➕', 'portal/roster' => '🗂', 'portal/reputation' => '⭐',
         'portal/calls' => '📅', 'portal/reports' => '📄', 'portal/deputations' => '🧑‍🔧', 'portal/issues' => '⚠️',
         'portal/invoices' => '🧾', 'portal/request' => '📝', 'portal/bench' => '🗂', 'portal/plans' => '💳',
         'portal/complaints' => '💬', 'portal/alerts' => '🔔', 'portal/assistant' => '✨', 'portal/team' => '👥'];
$__grpOf = ['portal/find' => 'Hiring', 'portal/hire' => 'Hiring', 'portal/roster' => 'Hiring', 'portal/reputation' => 'Hiring',
            'portal/calls' => 'Inspections', 'portal/reports' => 'Inspections', 'portal/deputations' => 'Inspections',
            'portal/issues' => 'Inspections', 'portal/invoices' => 'Inspections'];
$__groups = [];
foreach ($links as $__p => $__l) {
    if ($__p === 'portal') continue;
    $__g = $__grpOf[$__p] ?? 'Requests & account';
    // The alert count is drawn as a badge on the bell and in the menu, not as "(3)" in the word.
    $__groups[$__g][$__p] = ['label' => $__p === 'portal/alerts' ? 'Alerts' : $__l, 'icon' => $__ic[$__p] ?? '•'];
}
$__alerts = isset($__cn) ? (int)$__cn : 0;
$__shell = $nav && $u;
// Phone tab bar: Overview + the first three of Calls / Reports / Invoices (or the hiring screens for a
// hiring-only client) that this person holds; "More" opens the full menu.
$__tabs = [];
foreach (['portal', 'portal/calls', 'portal/reports', 'portal/invoices', 'portal/find', 'portal/hire', 'portal/roster'] as $__p)
    if (isset($links[$__p]) && count($__tabs) < 4)
        $__tabs[$__p] = ['portal' => 'Overview', 'portal/calls' => 'Calls', 'portal/reports' => 'Reports', 'portal/invoices' => 'Invoices',
                         'portal/find' => 'Find', 'portal/hire' => 'Hire', 'portal/roster' => 'Bench'][$__p];
$GLOBALS['__portal_shell'] = $__shell;
$GLOBALS['__portal_tabs'] = $__shell ? $__tabs : [];
$GLOBALS['__portal_here'] = $here;
$GLOBALS['__portal_icons'] = $__ic;
$__who = $u ? (string)($u['name'] ?: $u['email']) : '';
$__ini = $__who !== '' ? mb_strtoupper(mb_substr(preg_replace('/[^\p{L}\p{N} ]/u', '', $__who) ?: $__who, 0, 2)) : '';
?><!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(app_name()) ?><?= isset($pageTitle) ? ' — ' . e($pageTitle) : ' — ' . e($portalKind) ?></title>
<link rel="stylesheet" href="/assets/css/app.css<?= function_exists('asset_v') ? asset_v() : '' ?>">
<?= theme_style_tag() ?>
<style>
  body{margin:0;background:var(--bg);color:var(--ink)}
  .pwrap{max-width:1000px;margin:0 auto;padding:0 20px 70px}
  .phead{display:flex;flex-wrap:wrap;gap:12px;align-items:baseline;justify-content:space-between;
    padding:22px 0 14px;border-bottom:1px solid var(--line)}
  .phead .who{font-size:13px;color:var(--muted)}
  .phead h1{margin:0;font-size:clamp(19px,2.4vw,25px);letter-spacing:-.02em}
  .pnav{display:flex;flex-wrap:wrap;gap:4px;margin:14px 0 26px}
  .pnav a{padding:7px 13px;border-radius:8px;text-decoration:none;color:var(--muted);font-size:14px;
    display:inline-flex;align-items:center;min-height:26px}
  /* 24px minimum hit area (WCAG 2.5.8) on standalone controls. A link inside a
     sentence is exempt by that rule and keeps its natural inline height. */
  .phead a,.ptile a,.ptable td > a:only-child,.pcard > p > a:only-child,
  .pnote > a,.pwrap p > a:only-child,a.fc-name,.pact a{
    display:inline-flex;align-items:center;min-height:26px}
  .pnav a.on{background:var(--panel,rgba(0,0,0,.05));color:var(--ink);font-weight:600}
  .ptitle{margin:0 0 6px;font-size:20px;letter-spacing:-.01em}
  .plead{margin:0 0 22px;color:var(--muted);font-size:14px;line-height:1.6;max-width:62ch}
  .ptable{width:100%;border-collapse:collapse;margin:0 0 24px;font-size:14px}
  .ptable th{text-align:left;padding:9px 10px 9px 0;border-bottom:1px solid var(--line);
    font-size:12.5px;text-transform:uppercase;letter-spacing:.04em;color:var(--muted)}
  .ptable td{padding:11px 10px 11px 0;border-bottom:1px solid var(--line);vertical-align:top}
  .ptable tr:last-child td{border-bottom:0}
  .pscroll{overflow-x:auto}
  .ptiles{display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(165px,1fr));margin:0 0 28px}
  .ptile{border:1px solid var(--line);border-radius:12px;padding:15px 16px}
  .ptile .n{font-size:26px;font-weight:600;letter-spacing:-.02em}
  .ptile .l{font-size:12.5px;color:var(--muted);margin-top:3px}
  .pnote{font-size:13px;color:var(--muted);line-height:1.6}
  .pcard{border:1px solid var(--line);border-radius:12px;padding:20px 22px;margin:0 0 22px}
  .pform{max-width:430px;margin:34px auto 0}
  .pform label{display:block;font-size:13px;color:var(--muted);margin:14px 0 5px}
  .pfoot{margin-top:40px;padding-top:15px;border-top:1px solid var(--line);font-size:12.5px;color:var(--muted)}
  .pfoot a{color:inherit}
  .pmsg{border:1px solid var(--line);border-left-width:5px;border-radius:10px;padding:13px 16px;margin:0 0 20px;font-size:14px}
  .pmsg.err{border-left-color:var(--bad)}
  .pmsg.ok{border-left-color:var(--ok)}
  .pempty{padding:26px 0;color:var(--muted);font-size:14.5px}

  /* ---- V73: the staff frame for the portal (.shell/.side/.main come from app.css) ---- */
  body.pshell{background:var(--bg)}
  .pshell .pwrap{max-width:1280px;margin:0;padding:22px 26px 70px}
  .s-head{font-size:10.5px;letter-spacing:.7px;text-transform:uppercase;color:var(--muted);font-weight:700;padding:14px 12px 5px}
  .s-badge{margin-left:auto;background:var(--bad);color:#fff;border-radius:20px;font-size:11px;font-weight:700;padding:1px 7px;line-height:1.5}
  .sb-sub{display:block;font-size:11px;font-weight:600;color:var(--muted);letter-spacing:.02em}
  .ptb-title{font-weight:700;font-size:16px;min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
  .ptb-title span{color:var(--muted);font-weight:500}
  .ptb-bell{position:relative;display:inline-flex;align-items:center;justify-content:center;min-width:40px;min-height:40px;
    border-radius:10px;text-decoration:none;font-size:18px;color:var(--ink)}
  .ptb-bell:hover{background:var(--soft);text-decoration:none}
  .ptb-bell b{position:absolute;top:3px;right:2px;background:var(--bad);color:#fff;border-radius:20px;font-size:10.5px;
    padding:0 5px;line-height:16px;min-width:16px;text-align:center}
  .ptb-me{display:flex;align-items:center;gap:9px;font-size:13px}
  .ptb-me .sf-av{width:32px;height:32px;flex-basis:32px;font-size:12px}
  .ptb-me .nm{font-weight:600;max-width:180px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
  .ptb-me a{color:var(--muted);font-weight:600;display:inline-flex;align-items:center;min-height:32px;white-space:nowrap}
  .pbot{display:none}
  @media(max-width:820px){
    .pshell .pwrap{padding:16px 16px 96px}
    .ptb-me .nm,.ptb-title span{display:none}
    .pbot{display:flex;position:fixed;left:0;right:0;bottom:0;z-index:50;background:var(--card);border-top:1px solid var(--line);
      padding:6px max(6px,env(safe-area-inset-right,0px)) calc(6px + env(safe-area-inset-bottom,0px)) max(6px,env(safe-area-inset-left,0px));
      box-shadow:0 -6px 18px -12px rgba(16,24,40,.25)}
    .pbot a,.pbot button{flex:1;display:flex;flex-direction:column;align-items:center;gap:2px;min-height:48px;justify-content:center;
      font-size:11.5px;font-weight:600;color:var(--muted);text-decoration:none;background:none;border:0;border-radius:12px;font-family:inherit;cursor:pointer}
    .pbot .i{font-size:18px;line-height:1}
    .pbot .on{background:color-mix(in srgb,var(--brand) 12%,transparent);color:var(--brand-ink)}
  }
</style>
</head><body class="<?= $__shell ? 'pshell' : '' ?>">
<?php if (function_exists('app_is_demo_copy') && app_is_demo_copy()): ?>
<div role="status" class="demo-bar">DEMO — sample data. Every name and number here is an example; no e-mail leaves this site.</div>
<?php endif; ?>
<?php if ($__shell): ?>
<div class="shell">
  <aside class="side" id="side" aria-label="Portal menu">
    <div class="side-brand">
      <a class="sb-logo" href="/portal" title="<?= e(app_name()) ?>"><?php $lg = function_exists('logo_html') ? logo_html() : ''; echo ($lg ?: '<span class="sb-mono">' . e(mb_substr(app_name(), 0, 1)) . '</span>'); ?><b><?= e(app_name()) ?><span class="sb-sub"><?= e($portalKind) ?></span></b></a>
      <button class="side-close" aria-label="Close menu" onclick="document.getElementById('side').classList.remove('open');document.getElementById('scrim').classList.remove('on');">✕</button>
    </div>
    <nav class="side-nav">
      <a class="s-item<?= $here === 'portal' ? ' on' : '' ?>" href="/portal"><span class="s-ic"><?= $__ic['portal'] ?></span><span><?= e($links['portal']) ?></span></a>
      <?php foreach ($__groups as $__g => $__items): ?>
        <div class="s-head"><?= e($__g) ?></div>
        <?php foreach ($__items as $path => $it): ?>
          <a class="s-item<?= $here === $path ? ' on' : '' ?>" href="/<?= e($path) ?>"><span class="s-ic"><?= $it['icon'] ?></span><span><?= e($it['label']) ?></span><?php if ($path === 'portal/alerts' && $__alerts): ?><span class="s-badge" aria-label="<?= $__alerts ?> new"><?= $__alerts ?></span><?php endif; ?></a>
        <?php endforeach; ?>
      <?php endforeach; ?>
    </nav>
    <div class="side-foot">
      <span class="sf-av"><?= e($__ini) ?></span>
      <div class="sf-id"><b><?= e($__who) ?></b><small><?= e(portal_client_name()) ?></small></div>
    </div>
  </aside>
  <div class="scrim" id="scrim" onclick="document.getElementById('side').classList.remove('open');this.classList.remove('on');"></div>
  <div class="main">
    <header class="topbar-slim">
      <button class="nav-toggle" aria-label="Menu" onclick="document.getElementById('side').classList.add('open');document.getElementById('scrim').classList.add('on');">☰</button>
      <div class="ptb-title"><?= e(portal_client_name()) ?> <span>· <?= e($portalKind) ?></span></div>
      <div class="tb-spacer"></div>
      <?php if (isset($links['portal/alerts'])): ?>
        <a class="ptb-bell" href="/portal/alerts" aria-label="Alerts<?= $__alerts ? ' — ' . $__alerts . ' new' : '' ?>" title="Alerts">🔔<?php if ($__alerts): ?><b><?= $__alerts ?></b><?php endif; ?></a>
      <?php endif; ?>
      <div class="ptb-me"><span class="sf-av" aria-hidden="true"><?= e($__ini) ?></span><span class="nm"><?= e($__who) ?></span>
        <a href="/portal/logout">Sign out</a></div>
    </header>
    <div class="pwrap">
<?php else: ?>
<div class="pwrap">
  <div class="phead">
    <h1><?= e(app_name()) ?> · <?= e($portalKind) ?></h1>
    <?php if ($nav && $u): ?>
      <div class="who"><?= e($u['name'] ?: $u['email']) ?> · <?= e(portal_client_name()) ?>
        · <a href="/portal/logout">Sign out</a></div>
    <?php endif; ?>
  </div>
<?php endif; ?>
  <?php if (!empty($_SESSION['portal_flash'])):
          [$pfMsg, $pfTag] = portal_flash_take(); ?>
    <?php /* role=alert so a screen reader announces it without being asked, and
             the tag so a refusal does not arrive wearing the success colour. */ ?>
    <div class="pmsg <?= $pfTag === 'err' ? 'err' : 'ok' ?>" role="alert"><?= e($pfMsg) ?></div>
  <?php endif; ?>