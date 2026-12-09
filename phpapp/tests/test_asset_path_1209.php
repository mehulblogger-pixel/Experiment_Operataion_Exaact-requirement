<?php
// ============================================================================
//  Security (owner's OK, 9 Dec 2026): the public "assets/…" address may hand out ONLY a real
//  file inside assets/ (or sw.js). Before the fix, "/index.php?r=assets/../config.local.php"
//  downloaded the settings file (database password) and any code file — no sign-in needed.
// ============================================================================
t_section('Public asset address serves only the assets folder');
$app = dirname(__DIR__);
$f = fn($r) => asset_file_for_route($r, $app)[0];

//  Still served — exactly as before.
t_eq(asset_file_for_route('assets/js/app.js', $app), [realpath($app . '/assets/js/app.js'), 'application/javascript'], 'the app script is served');
t_eq(asset_file_for_route('assets/css/app.css', $app)[1], 'text/css', 'the stylesheet is served as a stylesheet');
t_eq(asset_file_for_route('sw.js', $app), [realpath($app . '/sw.js'), 'application/javascript'], 'the phone-app service worker is served');

//  Refused — every way of climbing out of assets/.
foreach (['assets/../config.local.php', 'assets/../config.php', 'assets/../index.php', 'assets/../lib/crm.php', 'assets/../.htaccess',
          'assets/js/../../config.php', 'assets/..\\config.php', 'assets/..%2Fconfig.php', 'assets/%2e%2e/config.php',
          "assets/js/app.js\0.php", 'assets/', 'assets/js', 'assets/js/nope.js', 'config.php', 'lib/crm.php', '../etc/passwd'] as $r)
    t_eq($f($r), '', 'refused: ' . str_replace("\0", '\\0', $r));

//  A file of an unknown type inside assets/ is not handed out either.
$tmp = $app . '/assets/zz_test_' . getmypid() . '.php';
@file_put_contents($tmp, '<?php // test');
try { t_eq($f('assets/' . basename($tmp)), '', 'refused: a .php file placed inside assets/'); }
finally { @unlink($tmp); }

//  The front door uses this one check, and the old "anywhere in the app folder" test is gone.
$idx = (string) file_get_contents($app . '/index.php');
t_ok(strpos($idx, 'asset_file_for_route($route, __DIR__)') !== false, 'index.php serves assets only through asset_file_for_route()');
t_ok(strpos($idx, 'strpos(realpath($file), realpath(__DIR__)) === 0') === false, 'the old app-folder-wide check is gone');
