<?php
//  Owner, 8 Dec 2026 — "I am not a code person; setting up the demo is very difficult".
//   1. The first-time setup page gets a one-click "Make this the demo site" box: the built-in
//      database in the demo's own folder, the admin's own password, 'demo_copy' => true —
//      no database to create in mPanel and no file to edit.
//   2. Found while building it: anybody (not signed in) could post to /setup-db on a WORKING
//      site and rewrite its settings file. Now only a brand-new install, or a site whose own
//      MySQL refuses its saved login, takes new database settings from the browser — and every
//      other line of the file (test copy, demo, data folder …) is always kept.
t_section('Demo site in one click; the setup page can never rewrite a working site');
$root = dirname(__DIR__);
$src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$setup = $src('lib/setup.php');

// ---- the guard --------------------------------------------------------------------------
t_eq(setup_db_form_state(), '', 'on a working site the setup page takes no new database settings');
$h = strpos($setup, 'function setup_handle_db_post()');
$body = substr($setup, $h, 1400);
t_ok(strpos($body, '$state = setup_db_form_state();') !== false && strpos($body, '$state = setup_db_form_state();') < strpos($body, "\$_POST['_csrf']"),
     '… and the refusal comes first, before anything on the form is read');
t_ok(strpos($body, 'http_response_code(403)') !== false, '… with a plain "already set up" page');
t_ok(strpos($setup, "if (in_array(\$mode, ['sqlite', 'demo'], true) && \$state !== 'new')") !== false,
     'a NEW empty database (one-click or demo) is only for a brand-new install — never over a site whose MySQL login is wrong');
t_ok(strpos($setup, "return in_array(\$code, ['denied', 'unknown_db'], true) ? 'fix' : '';") !== false,
     'correcting a wrong MySQL user/password or database name still works from the browser');

// ---- the writer keeps every other line ---------------------------------------------------
$f = sys_get_temp_dir() . '/cfg_' . getmypid() . '.php';
file_put_contents($f, "<?php return ['db'=>['driver'=>'sqlite'], 'test_copy'=>true, 'data_dir'=>'/x/exaact_data_test', 'test_mail_to'=>['a@example.com','*@example.com'], 'admin'=>['user'=>'admin','pass'=>'Kept-1234x']];");
try {
    t_eq(setup_write_local_config(['host' => 'localhost', 'name' => 'n1', 'user' => 'u1', 'pass' => "p'1"], null, $f), '', 'the settings file is written');
    $c = require $f;
    t_ok(is_array($c) && ($c['db']['name'] ?? '') === 'n1' && ($c['db']['pass'] ?? '') === "p'1", '… with the new database details (a quote in a password is safe)');
    t_ok(!empty($c['test_copy']) && ($c['data_dir'] ?? '') === '/x/exaact_data_test' && ($c['test_mail_to'] ?? []) === ['a@example.com', '*@example.com'],
         '… and the TEST COPY switch, the data folder and the testers\' e-mail list are kept (the test copy can never quietly become live)');
    t_ok(($c['admin']['pass'] ?? '') === 'Kept-1234x', '… and the admin login is kept');
    t_eq(setup_write_local_config(['driver' => 'sqlite'], ['user' => 'admin', 'pass' => 'Demo-Boss-2026x'], $f, ['demo_copy' => true, 'sqlite_path' => '/x/exaact_data_demo/demo.sqlite', 'data_dir' => null]), '', 'the demo choice writes the file');
    $c = require $f;
    t_ok(!empty($c['demo_copy']) && ($c['sqlite_path'] ?? '') === '/x/exaact_data_demo/demo.sqlite' && ($c['db']['driver'] ?? '') === 'sqlite',
         '… switching the demo on, with the built-in database in the demo\'s own folder');
    t_ok(!array_key_exists('data_dir', $c) && !empty($c['test_copy']), '… a line can be removed on purpose; the others stay');
} finally { @unlink($f); }

// ---- the demo box -----------------------------------------------------------------------
t_ok(strpos($setup, 'Setting up a DEMO site for showing clients? Click here') !== false && strpos($setup, 'Make this the demo site') !== false, 'the setup page has the demo box');
t_ok(strpos($setup, '$fresh = setup_config_placeholder();') !== false && strpos($setup, "if (\$fresh) {") !== false, '… shown only on a brand-new install (never on a site whose MySQL login is wrong)');
t_ok(strpos($setup, "['demo_copy' => true, 'sqlite_path' => \$path]") !== false, '… it is exactly the demo switch the guide described, written for you');
t_ok(strpos($setup, "\$to = rtrim(\$dir, '/') . '/licence-agreement.json';") !== false, '… the licence just accepted is carried into the demo\'s folder, so it is not asked twice');
t_ok(setup_admin_pass_problem('short1') !== '' && setup_admin_pass_problem('Admin-Demo-2026') !== '' && setup_admin_pass_problem('Demo-Boss-2026x') === '',
     'the admin password follows the company rule (10+ characters, a letter and a number, not containing "admin")');
t_ok(strpos($setup, "redirect('/settings#demo');") !== false, 'after the short welcome form a demo site opens on "Demo for clients" (Prepare demo)');
t_ok(strpos($src('views/ops/settings.php'), '#demo{scroll-margin-top:110px}') !== false, '… and the "Demo for clients" heading is not hidden under the top bar');
