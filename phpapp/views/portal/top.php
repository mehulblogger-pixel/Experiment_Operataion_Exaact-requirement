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
</style>
</head><body>
<div class="pwrap">
  <div class="phead">
    <h1><?= e(app_name()) ?> · <?= e($portalKind) ?></h1>
    <?php if ($nav && $u): ?>
      <div class="who"><?= e($u['name'] ?: $u['email']) ?> · <?= e(portal_client_name()) ?>
        · <a href="/portal/logout">Sign out</a></div>
    <?php endif; ?>
  </div>
  <?php if ($nav && $u): ?>
    <nav class="pnav">
      <?php foreach ($links as $path => $label): ?>
        <a class="<?= $here === $path ? 'on' : '' ?>" href="/<?= e($path) ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
    </nav>
  <?php endif; ?>
  <?php if (!empty($_SESSION['portal_flash'])):
          [$pfMsg, $pfTag] = portal_flash_take(); ?>
    <?php /* role=alert so a screen reader announces it without being asked, and
             the tag so a refusal does not arrive wearing the success colour. */ ?>
    <div class="pmsg <?= $pfTag === 'err' ? 'err' : 'ok' ?>" role="alert"><?= e($pfMsg) ?></div>
  <?php endif; ?>
