<?php
// ============================================================================
//  Owner, 7 Dec 2026 — "left navigation menu and dashboard … if under who does what we allow something
//  is not at all updated". Answer A: a link is shown only to people its screen lets in — one rule
//  (route_door_ok, lib/areas.php) asking what the screen itself asks at its door.
// ============================================================================
t_section('Owner 7 Dec — no link to a screen the person would be refused');
$root = dirname(__DIR__); $src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$pdo = db(); $tag = 'lk' . getmypid(); $prev = $_SESSION ?? []; $ids = [];
try {
    $mkU = function ($n, $role, $perms = '') use ($pdo, &$ids) { $pdo->prepare("INSERT INTO users (username, first_name, role, is_active, permissions) VALUES (?,?,?,1,?)")->execute([$n, $n, $role, $perms]); return $ids[] = (int) $pdo->lastInsertId(); };
    $as = function ($uid) { $_SESSION['uid'] = $uid; current_user(true); ua(true); };
    $bdm = $mkU("lkBDM_$tag", 'BUSINESS_DEV_MANAGER'); $coord = $mkU("lkCO_$tag", 'COORDINATOR'); $ins = $mkU("lkIN_$tag", 'INSPECTOR');
    $bdm2 = $mkU("lkBDM2_$tag", 'BUSINESS_DEV_MANAGER', '@diff,+mod.jobs.view');
    $as($bdm);
    t_ok(!route_door_ok('/jobs') && !route_door_ok('/invoicing'), 'a Business Development Manager is not let into Inspection assignments or Invoicing …');
    $html = '<p>See <a href="/jobs">the assignments</a>.</p><a class="btn" href="/invoicing">Invoicing</a><a href="/job?id=5">JOB-5</a><a href="/leads">Leads</a>';
    $out = links_only_open($html);
    t_ok(strpos($out, 'href="/jobs"') === false && strpos($out, 'the assignments') !== false, '… so a link to it inside a sentence keeps its words but is no longer a link');
    t_ok(strpos($out, 'href="/invoicing"') === false && strpos($out, '>Invoicing<') === false, '… and a button to it is not drawn at all');
    t_ok(strpos($out, 'href="/job?id=5"') !== false, 'a link to one record is left to that record\'s own rules (untouched)');
    t_ok(strpos($out, 'href="/leads"') !== false, 'a screen the person may open keeps its link');
    $as($bdm2); t_ok(route_door_ok('/jobs') && strpos(links_only_open('<a href="/jobs">x</a>'), 'href="/jobs"') !== false, 'tick "Inspection assignments" for that person in Who can do what → the link is shown');
    $as($coord);
    t_ok(route_door_ok('/recurring') && route_door_ok('/call-new'), 'a Coordinator is let into Recurring services and New inspection call');
    $as($ins);
    t_ok(!route_door_ok('/ratings') && !route_door_ok('/call-new'), 'an Inspector is not let into Ratings or New inspection call — those links are not drawn');
    t_ok(isset(route_doors()['call-new']) && isset(route_doors()['inter-office-credit']) && isset(route_doors()['receivables']), 'screens with their own door check are asked that very check');
    $ix = $src('index.php');
    t_ok(strpos($ix, '$out = links_only_open($out);') !== false, 'every page passes through the one rule on its way out');
    t_ok(strpos($src('../docs/02-permission-matrix.md'), 'route_door_ok') !== false, 'Docs record it');
} finally {
    $_SESSION = $prev; if (function_exists('current_user')) current_user(true); if (function_exists('ua')) ua(true);
    foreach ($ids as $i) $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$i]);
}
