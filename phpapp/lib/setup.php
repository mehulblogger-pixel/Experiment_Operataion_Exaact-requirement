<?php
// ============================================================================
//  Web setup wizard
//
//  Two problems this solves, both for somebody who cannot use a terminal and
//  edits files only through cPanel:
//
//   Phase A — the database will not connect. Instead of a dead error telling
//     them to hand-edit config.php, show a form that takes the database name,
//     user and password, TESTS them, and writes them into config.local.php
//     (the untracked file an upload never overwrites). This is the same file a
//     wrong upload once wiped; now it can be (re)written from the browser.
//
//   Phase B — the database works but the app has never been set up. Walk them
//     once through the few things only they can decide: their admin password,
//     the company name, the industry, and the basics (financial year,
//     currency, a privacy contact). Then never show it again.
//
//  Nothing here needs the database to be up until Phase B, and Phase A writes
//  no secret anywhere the web can read.
// ============================================================================

// --- Phase A: database connection ------------------------------------------

// True when config.php is still carrying the shipped placeholders — i.e. no
// real settings have been provided yet, in config.local.php or otherwise.
function setup_config_placeholder() {
    try {
        $cfg = require __DIR__ . '/../config.php';
        $d = $cfg['db'] ?? [];
        return ($d['driver'] ?? '') !== 'sqlite'
            && (($d['user'] ?? '') === 'your_db_user'
                || ($d['name'] ?? '') === 'your_db_name'
                || ($d['pass'] ?? '') === 'your_db_password');
    } catch (Throwable $e) { return true; }
}

// Try a set of database credentials without disturbing the live connection.
// Returns '' on success, or a plain-English reason.
function setup_test_db(array $db, &$code = null) {
    $code = '';
    $host = trim((string)($db['host'] ?? 'localhost')) ?: 'localhost';
    $name = trim((string)($db['name'] ?? ''));
    $user = trim((string)($db['user'] ?? ''));
    $pass = (string)($db['pass'] ?? '');
    if ($name === '' || $user === '') return 'The database name and user are both needed.';
    try {
        $dsn = "mysql:host={$host};dbname={$name};charset=utf8mb4";
        $pdo = new PDO($dsn, $user, $pass, [PDO::ATTR_TIMEOUT => 5]);
        $pdo->query('SELECT 1');
        return '';
    } catch (PDOException $e) {
        $m = $e->getMessage();
        $code = 'other';
        if (stripos($m, 'access denied') !== false || strpos($m, '1045') !== false) $code = 'denied';
        elseif (stripos($m, 'unknown database') !== false || strpos($m, '1049') !== false) $code = 'unknown_db';
        if (stripos($m, 'access denied') !== false || strpos($m, '1045') !== false)
            return 'The database name is right but the user or password is not. Check them under cPanel → Databases.';
        if (stripos($m, 'unknown database') !== false || strpos($m, '1049') !== false)
            return 'The user and password are accepted, but there is no database by that name. On shared hosting the name usually carries an account prefix.';
        if (stripos($m, 'connect') !== false || strpos($m, '2002') !== false)
            return 'The database server could not be reached. On most shared hosting the host is “localhost”.';
        return 'Could not connect: ' . $m;
    }
}

// May the database settings be written from the browser RIGHT NOW? Only in the two
// cases the form is ever shown for (owner, 8 Dec 2026 — found while adding the demo
// button: before this, anybody, signed in or not, could post to /setup-db on a working
// site and rewrite its settings file):
//   'new'   — a brand-new install: config.php still carries the shipped placeholders;
//   'fix'   — the site's own MySQL refuses its saved user/password or database name,
//             so the owner can correct them without touching a file.
// Anything else ('') — a working site, a built-in-database site, a server that is
// merely busy or unreachable — is refused.
function setup_db_form_state() {
    if (setup_config_placeholder()) return 'new';
    try {
        $cfg = require __DIR__ . '/../config.php';
        $d = (array) ($cfg['db'] ?? []);
        if (($d['driver'] ?? '') === 'sqlite') return '';
        $code = '';
        setup_test_db($d, $code);
        return in_array($code, ['denied', 'unknown_db'], true) ? 'fix' : '';
    } catch (Throwable $e) { return ''; }
}

// Write config.local.php next to config.php. Returns '' on success, or a reason
// (the usual one being that the folder is not writable by the web server).
// EVERY OTHER LINE ALREADY IN THE FILE IS KEPT — the test-copy switch, the demo
// switch, the data folder, the testers' e-mail list … — so correcting a database
// password on the test copy can never quietly turn it into a live site. $extra adds
// or replaces lines (a null value removes one).
function setup_write_local_config(array $db, ?array $admin = null, $file = null, array $extra = []) {
    $file = $file ?: __DIR__ . '/../config.local.php';
    $q = function ($s) { return "'" . str_replace(['\\', "'"], ['\\\\', "\\'"], (string)$s) . "'"; };
    $cur = [];
    if (is_file($file)) {
        try { $c = require $file; if (is_array($c)) $cur = $c; } catch (Throwable $e) { /* unreadable: start clean */ }
    }
    if (!$admin && !empty($cur['admin']['user'])) $admin = (array) $cur['admin'];
    $keep = array_diff_key($cur, ['db' => 1, 'admin' => 1]);
    foreach ($extra as $k => $v) { if ($v === null) unset($keep[$k]); else $keep[$k] = $v; }
    $sqlite = ($db['driver'] ?? '') === 'sqlite';
    $lines = [];
    $lines[] = '<' . '?php';   // split so no literal PHP tag sits inside a string
    $lines[] = '// Written by the web setup wizard. Your real settings — kept out of every';
    $lines[] = '// upload, so they are never overwritten. You can also edit it by hand.';
    $lines[] = 'return [';
    $lines[] = '    \'db\' => [';
    if ($sqlite) {
        // The built-in, no-server database. One file, created on first load —
        // nothing to set up in cPanel.
        $lines[] = '        \'driver\' => \'sqlite\',';
    } else {
        $lines[] = '        \'host\' => ' . $q($db['host'] ?? 'localhost') . ',';
        $lines[] = '        \'name\' => ' . $q($db['name'] ?? '') . ',';
        $lines[] = '        \'user\' => ' . $q($db['user'] ?? '') . ',';
        $lines[] = '        \'pass\' => ' . $q($db['pass'] ?? '') . ',';
    }
    $lines[] = '    ],';
    if ($admin && ($admin['user'] ?? '') !== '') {
        $lines[] = '    \'admin\' => [';
        $lines[] = '        \'user\' => ' . $q($admin['user']) . ',';
        $lines[] = '        \'pass\' => ' . $q($admin['pass'] ?? '') . ',';
        $lines[] = '    ],';
    }
    foreach ($keep as $k => $v) {
        if (!is_string($k) || !preg_match('/^[a-z][a-z0-9_]*$/', $k)) continue;   // only plain setting names
        $lines[] = '    ' . $q($k) . ' => ' . var_export($v, true) . ',';
    }
    $lines[] = '];';
    $body = implode("\n", $lines) . "\n";
    $ok = @file_put_contents($file, $body);
    if ($ok === false) {
        return 'Could not write config.local.php — the app folder is not writable by the web server. '
             . 'Create the file by hand in cPanel → File Manager instead (see config.local.sample.php).';
    }
    @chmod($file, 0600);
    if (function_exists('opcache_invalidate')) @opcache_invalidate($file, true);
    return '';
}

// The admin password typed on the setup page, checked against the company's
// password rule (at least 10 characters, a letter and a number, not a common one).
// Before the database exists the rule's own settings cannot be read, so the
// shipped minimum (10) applies. '' when it is acceptable.
function setup_admin_pass_problem($pw) {
    try {
        if (function_exists('password_problem_text')) return password_problem_text($pw, 'admin', '');
    } catch (Throwable $e) { /* no database yet — fall through to the shipped rule */ }
    $pw = (string) $pw;
    $p = [];
    if (strlen($pw) < 10) $p[] = 'be at least 10 characters long';
    if (!preg_match('/[A-Za-z]/', $pw)) $p[] = 'contain at least one letter';
    if (!preg_match('/[0-9]/', $pw)) $p[] = 'contain at least one number';
    if (defined('PWD_COMMON') && in_array(strtolower($pw), PWD_COMMON, true)) $p[] = 'not be one of the passwords that get guessed first';
    if (!$p) return '';
    return 'The password must ' . (count($p) === 1 ? $p[0] : implode(', ', array_slice($p, 0, -1)) . ' and ' . end($p)) . '.';
}

// Handle the POST from the Phase-A form. Tests the credentials; on success
// writes config.local.php and sends them back to the front page (which now
// connects); on failure re-renders the form with the reason. Always exits.
function setup_handle_db_post() {
    // A working site never takes new database settings from the browser — see
    // setup_db_form_state(). Refused before anything is read from the form.
    $state = setup_db_form_state();
    if ($state === '') {
        http_response_code(403);
        echo '<!doctype html><meta charset="utf-8"><title>Already set up</title>'
           . '<p style="font-family:Segoe UI,Arial,sans-serif;max-width:520px;margin:60px auto;color:#333">'
           . 'This system is already set up, so its settings cannot be changed from this page. <a href="/">Go to the sign-in page</a>.</p>';
        exit;
    }
    if (($_POST['_csrf'] ?? '') !== ($_SESSION['csrf'] ?? "\0"))
        setup_render_db_form($_POST, 'This form expired. It has been reloaded — please submit it again.', true);
    $mode = (string) ($_POST['mode'] ?? '');
    // Starting a NEW, empty database (one-click or demo) is only for a brand-new
    // install. On a site whose MySQL login is wrong it would hide every record, so
    // there only the "correct the MySQL details" form is taken.
    if (in_array($mode, ['sqlite', 'demo'], true) && $state !== 'new')
        setup_render_db_form($_POST, 'Please correct the database details below — this site already has its data in MySQL.', true);
    // One-click: the built-in database. No MySQL, nothing to create in cPanel —
    // write a sqlite config and the app builds its own database on the next load.
    if ($mode === 'sqlite') {
        $err = setup_write_local_config(['driver' => 'sqlite']);
        if ($err !== '') setup_render_db_form($_POST, $err, true);
        header('Location: /');
        exit;
    }
    // One-click DEMO SITE for showing clients (owner, 8 Dec 2026: "I am not a code
    // person"). The same as writing 'demo_copy' => true into config.local.php by hand:
    // the built-in database, kept in the demo's own protected folder
    // (exaact_data_demo, beside the app folder — never the live site's or the test
    // copy's), and the administrator's own password. Nothing to create in mPanel.
    if ($mode === 'demo') {
        $p1 = (string) ($_POST['admin_pass'] ?? '');
        $p2 = (string) ($_POST['admin_pass2'] ?? '');
        if ($p1 === '' || $p1 !== $p2) setup_render_db_form(['open_demo' => 1], 'The two admin passwords are not the same — please type them again.', true);
        $why = setup_admin_pass_problem($p1);
        if ($why !== '') setup_render_db_form(['open_demo' => 1], $why, true);
        // The licence was accepted a moment ago on this same install; the record sits in the
        // folder used before the demo switch. Carry a COPY into the demo's own folder, so the
        // owner is not asked to accept it a second time (the original stays where it is).
        $accepted = function_exists('agreement_file') ? (string) agreement_file() : '';
        $GLOBALS['APP_DEMO_COPY'] = true; $GLOBALS['APP_TEST_COPY'] = true;   // so the demo's own folder is chosen
        $path = null;
        if (function_exists('tenant_safe_data_dir')) {
            try {
                [$dir] = tenant_safe_data_dir();
                if ($dir !== '' && is_dir($dir) && is_writable($dir)) {
                    $path = rtrim($dir, '/') . '/demo.sqlite';
                    $to = rtrim($dir, '/') . '/licence-agreement.json';
                    if ($accepted !== '' && is_file($accepted) && !is_file($to)) { @copy($accepted, $to); @chmod($to, 0640); }
                }
            } catch (Throwable $e) { $path = null; }
        }
        $err = setup_write_local_config(['driver' => 'sqlite'], ['user' => 'admin', 'pass' => $p1], null,
                                        ['demo_copy' => true, 'sqlite_path' => $path]);
        if ($err !== '') setup_render_db_form(['open_demo' => 1], $err, true);
        header('Location: /login');
        exit;
    }
    $db = [
        'host' => trim((string)($_POST['db_host'] ?? 'localhost')) ?: 'localhost',
        'name' => trim((string)($_POST['db_name'] ?? '')),
        'user' => trim((string)($_POST['db_user'] ?? '')),
        'pass' => (string)($_POST['db_pass'] ?? ''),
    ];
    $err = setup_test_db($db);
    if ($err !== '') setup_render_db_form($_POST, $err, true);
    $err = setup_write_local_config($db);
    if ($err !== '') setup_render_db_form($_POST, $err, true);
    header('Location: /');
    exit;
}

// The standalone Phase-A page. Standalone because the database — and therefore
// every setting, including branding — is exactly what is missing here. Always
// exits after rendering.
function setup_render_db_form(array $vals = [], $msg = '', $isError = false) {
    if (!headers_sent()) http_response_code($isError ? 200 : 200);
    $token = function_exists('csrf_token') ? csrf_token() : '';
    $e = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES); };
    $host = $vals['db_host'] ?? 'localhost';
    $name = $vals['db_name'] ?? '';
    $user = $vals['db_user'] ?? '';
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Set up the system</title>';
    echo '<div style="font-family:Segoe UI,Arial,sans-serif;max-width:560px;margin:44px auto;padding:26px;border:1px solid #e2ddd6;border-radius:12px;color:#333">';
    echo '<h2 style="margin:0 0 6px;color:#1e40af">Set up the system</h2>';
    echo '<p style="color:#555;font-size:14px;margin:0 0 18px">This runs once. Pick how the system should store its data — '
       . 'you can be up and running in a single click.</p>';
    if ($msg !== '') {
        $bg = $isError ? '#fdecea' : '#eafaf1'; $bd = $isError ? '#e6b0aa' : '#a9dfbf'; $fg = $isError ? '#922b21' : '#1e6b3a';
        echo '<div style="background:' . $bg . ';border:1px solid ' . $bd . ';color:' . $fg . ';padding:10px 12px;border-radius:8px;font-size:14px;margin-bottom:14px">' . $e($msg) . '</div>';
    }
    $inp = 'width:100%;padding:9px 10px;border:1px solid #cbd5e1;border-radius:8px;font-size:14px;box-sizing:border-box';
    $lab = 'display:block;font-size:12px;color:#555;font-weight:600;margin:12px 0 4px';
    $fresh = setup_config_placeholder();   // the new-database choices are for a brand-new install only
    if ($fresh) {
    // ---- One click: the built-in database -----------------------------------
    echo '<div style="border:2px solid #1e40af;border-radius:12px;padding:16px;margin-bottom:8px;background:#f5f8ff">';
    echo '<div style="font-weight:700;color:#1e40af;font-size:15px;margin-bottom:4px">⚡ One-click start — recommended</div>';
    echo '<p style="color:#555;font-size:13.5px;margin:0 0 12px">Use the <b>built-in database</b>. Nothing to create in cPanel, '
       . 'no database name or password to find. The system builds its own storage in this folder and takes you straight in. '
       . 'Perfect for a laptop or a single office; you can move to MySQL later for many simultaneous users.</p>';
    echo '<form method="post" action="/setup-db">';
    echo '<input type="hidden" name="_csrf" value="' . $e($token) . '"><input type="hidden" name="mode" value="sqlite">';
    echo '<button type="submit" style="width:100%;padding:12px;background:#1e40af;color:#fff;border:0;border-radius:8px;font-size:15px;font-weight:700;cursor:pointer">Start now — one click</button>';
    echo '</form></div>';
    // ---- One click: a DEMO SITE for showing clients (owner, 8 Dec 2026) ----------
    $open = !empty($vals['open_demo']) ? ' open' : '';
    echo '<details' . $open . ' id="demo-site" style="border:2px solid #0f766e;border-radius:12px;padding:0 16px;margin:12px 0 8px;background:#f0fdfa">';
    echo '<summary style="cursor:pointer;padding:14px 0;font-weight:700;color:#0f766e;font-size:15px">🎬 Setting up a DEMO site for showing clients? Click here</summary>';
    echo '<p style="color:#555;font-size:13.5px;margin:0 0 6px">This makes this website the <b>demo site</b>: made-up example records only, '
       . '<b>no e-mail ever sent</b>, and a green <b>DEMO — sample data</b> bar on every page. It uses the built-in database, '
       . 'so there is <b>nothing to create in mPanel</b> and no file to edit.</p>';
    echo '<p style="color:#555;font-size:13.5px;margin:0 0 4px">Choose the password <b>you</b> will use to sign in as <b>admin</b> '
       . '(at least 10 characters, with a letter and a number, and not containing the word “admin”). Write it down.</p>';
    echo '<form method="post" action="/setup-db" style="padding-bottom:16px">';
    echo '<input type="hidden" name="_csrf" value="' . $e($token) . '"><input type="hidden" name="mode" value="demo">';
    echo '<label style="' . $lab . '">Admin password</label><input style="' . $inp . '" type="password" name="admin_pass" autocomplete="new-password" required minlength="10">';
    echo '<label style="' . $lab . '">Type it again</label><input style="' . $inp . '" type="password" name="admin_pass2" autocomplete="new-password" required minlength="10">';
    echo '<button type="submit" style="margin-top:16px;width:100%;padding:12px;background:#0f766e;color:#fff;border:0;border-radius:8px;font-size:15px;font-weight:700;cursor:pointer">Make this the demo site</button>';
    echo '<p style="color:#666;font-size:12.5px;margin:10px 0 0">Next: sign in as <b>admin</b> with this password → fill in the short welcome form → '
       . 'on <b>Demo for clients</b> press <b>Prepare demo</b>. Never use this on the live site or the test copy.</p>';
    echo '</form></details>';
    // ---- Divider ------------------------------------------------------------
    echo '<div style="text-align:center;color:#aaa;font-size:12px;margin:16px 0 10px">— or connect a MySQL database (for a busy multi-user server) —</div>';
    }
    // ---- MySQL --------------------------------------------------------------
    echo '<details' . ($fresh ? '' : ' open') . ' style="border:1px solid #e2ddd6;border-radius:10px;padding:0 14px">';
    echo '<summary style="cursor:pointer;padding:12px 0;font-weight:600;color:#333;font-size:14px">Connect MySQL instead</summary>';
    echo '<p style="color:#555;font-size:13px;margin:0 0 10px">Enter the details from <b>cPanel → Databases → MySQL Databases</b>. '
       . 'They are tested and saved into <code>config.local.php</code>, which no future upload overwrites.</p>';
    echo '<form method="post" action="/setup-db" style="padding-bottom:14px">';
    echo '<input type="hidden" name="_csrf" value="' . $e($token) . '">';
    echo '<label style="' . $lab . '">Database name</label><input style="' . $inp . '" name="db_name" value="' . $e($name) . '" placeholder="e.g. mghai_operations">';
    echo '<label style="' . $lab . '">Database user</label><input style="' . $inp . '" name="db_user" value="' . $e($user) . '" placeholder="e.g. mghai_admin">';
    echo '<label style="' . $lab . '">Password</label><input style="' . $inp . '" type="password" name="db_pass" placeholder="the database user’s password">';
    echo '<label style="' . $lab . '">Host</label><input style="' . $inp . '" name="db_host" value="' . $e($host) . '" placeholder="localhost">';
    echo '<button type="submit" style="margin-top:16px;width:100%;padding:11px;background:#334155;color:#fff;border:0;border-radius:8px;font-size:15px;font-weight:600;cursor:pointer">Test &amp; save</button>';
    echo '</form></details>';
    echo '<p style="color:#888;font-size:12px;margin-top:14px">If this folder is not writable by the web server, create '
       . '<code>config.local.php</code> by hand — copy <code>config.local.sample.php</code>.</p>';
    echo '</div>';
    exit;
}

// --- Phase B: first-run configuration --------------------------------------

// True once the Master Admin has been through the wizard. Kept in settings, so
// it survives everything except a deliberate reset.
// ---------------------------------------------------------------------------
//  FIRST-RUN JOURNEY — what a new workspace still has to decide
//
//  The install wizard asks only what nobody else can decide: the database and
//  the administrator. Everything after that — who you are, what your offices
//  are called, who may sign in — was left to the owner to discover, and in
//  business UAT they did not: masters that existed were reported missing and
//  the order to do things in was never stated. `org_start_here()` already
//  solves exactly this for the organisation tab; this is the same idea widened
//  to the whole workspace (backlog R-17).
//
//  TWO RULES THIS FOLLOWS.
//   1. Every step has an HONEST done-signal, read from real data. A checklist
//      that cannot tell whether it is finished is worse than no checklist — it
//      teaches people to ignore it. A step nobody can compute is left out.
//   2. It never offers a screen the viewer cannot open: the caller gates the
//      whole panel on administrator level, the same test the screens behind
//      these links already apply. This grants nothing.
//
//  Returns the ordered steps. 'done' is boolean, 'state' is the short truth
//  underneath it ("3 on the list"), 'why' says what breaks if it is skipped.
function setup_journey() {
    $v      = fn($k) => trim((string) setting_get($k, ''));
    $count  = function ($sql) { try { return (int) ops_val($sql); } catch (Throwable $e) { return 0; } };

    $offices = $count("SELECT COUNT(*) FROM offices WHERE is_active=1");
    $desig   = count(lk_options_or('designation', DESIGNATIONS));
    $depts   = count(lk_options_or('department', DEPARTMENTS));
    $people  = $count("SELECT COUNT(*) FROM users WHERE is_active=1");
    $homed   = $count("SELECT COUNT(*) FROM users WHERE is_active=1 AND COALESCE(home_office_id,0)>0");

    $steps = [
        ['title' => 'Say who you are',
         'why'   => 'Your company name goes on every document, e-mail and report. Nothing else can be printed convincingly until it is right.',
         'done'  => $v('company_name') !== '', 'state' => $v('company_name') ?: 'not set yet',
         'href'  => '/company-profile', 'cta' => 'Open company profile'],

        ['title' => 'Set your currency and financial year',
         'why'   => 'These decide how every figure is printed and which year it falls in. Changing them later moves figures between years.',
         'done'  => $v('currency_symbol') !== '',
         'state' => ($v('currency_symbol') ?: 'currency not set')
                    . ' · year starts ' . date('F', mktime(0, 0, 0, (int) (function_exists('fy_start_month') ? fy_start_month() : 4), 1)),
         'href'  => '/settings', 'cta' => 'Open Settings'],

        ['title' => 'Set up your ' . Tlp('office'),
         'why'   => 'Everything is scoped by ' . Tl('office') . '. A person cannot be given one that does not exist yet.',
         'done'  => $offices > 0, 'state' => $offices . ' active',
         'href'  => '/hierarchy?tab=offices', 'cta' => 'Open ' . Tlp('office')],

        ['title' => 'Check the designation list',
         'why'   => 'Job titles come from this list, so every card and every report reads the same way.',
         'done'  => $desig > 0, 'state' => $desig . ' on the list',
         'href'  => '/lookup?key=designation', 'cta' => 'Open the list'],

        ['title' => 'Check the department list',
         'why'   => 'Hiring requests and requisitions choose a department. An empty list stops both.',
         'done'  => $depts > 0, 'state' => $depts . ' on the list',
         'href'  => '/lookup?key=department', 'cta' => 'Open the list'],

        ['title' => 'Add the people who sign in',
         'why'   => 'One login per person. What they can see follows from their role and their home ' . Tl('office') . '.',
         'done'  => $people > 1, 'state' => $people . ' active',
         'href'  => '/user-new', 'cta' => 'Add a person'],

        ['title' => 'Give everyone a home ' . Tl('office'),
         'why'   => 'This is what decides which records each person sees. Without it they see nothing, or too much.',
         'done'  => $people > 0 && $homed >= $people, 'state' => $homed . ' of ' . $people . ' done',
         'href'  => '/hierarchy?tab=people', 'cta' => 'Open People'],

        ['title' => 'Check who can do what',
         'why'   => 'Read the roles once, now, while it is cheap. A permission nobody checked is the one that surprises you later.',
         'done'  => $people > 1, 'state' => $people > 1 ? 'worth a look' : 'add people first',
         'href'  => '/who-can', 'cta' => 'Open Who can do what'],

        ['title' => 'Turn on e-mail',
         'why'   => 'Offers, approvals and reminders are sent by e-mail. Until this is set they are written but never leave.',
         //  Owner, 9 Dec 2026: on the DEMO site no e-mail ever leaves (by design), so there is nothing to
         //  turn on — the step says so rather than asking a client-facing demo to "do it now".
         'done'  => $v('smtp_host') !== '' || (function_exists('app_is_demo_copy') && app_is_demo_copy()),
         'state' => $v('smtp_host') ?: ((function_exists('app_is_demo_copy') && app_is_demo_copy()) ? 'not needed — the demo never sends e-mail' : 'not configured'),
         'href'  => '/settings', 'cta' => 'Open Settings'],
    ];

    //  Approval rules only matter where the module that uses them is on, so the
    //  list does not grow a step a recruitment-free workspace can never finish.
    if (!function_exists('licence_enabled') || licence_enabled('hr')) {
        $rules = $count("SELECT COUNT(*) FROM recruit_approval_rules");
        $steps[] = ['title' => 'Decide who approves a hire',
            'why'   => 'Until a rule matches, a hiring request waits for an administrator rather than the right manager.',
            'done'  => $rules > 0, 'state' => $rules . ' rule(s)',
            'href'  => '/recruit-approvals', 'cta' => 'Open approval rules'];
    }

    foreach ($steps as $i => $_) $steps[$i]['n'] = $i + 1;
    return $steps;
}

// How far through the first-run journey this workspace is: [done, total].
function setup_journey_progress() {
    $s = setup_journey();
    return [count(array_filter($s, fn($x) => $x['done'])), count($s)];
}

function setup_done() {
    return function_exists('setting_get') && setting_get('setup_done', '') === '1';
}
function setup_mark_done() {
    if (function_exists('setting_set')) {
        setting_set('setup_done', '1');
        setting_set('saas_onboarding_pending', '');   // onboarding finished
    }
}

// Whether to force the wizard. True only on a genuinely fresh system — an
// install that already has data was set up before this wizard existed and must
// never be dragged through it. Any real sign of use answers "no".
function setup_needed() {
    if (setup_done()) return false;
    // A company the provider just provisioned is explicitly flagged to complete
    // its own onboarding — show the wizard even though its name was pre-filled.
    if (function_exists('setting_get') && (string) setting_get('saas_onboarding_pending', '') === '1') return true;
    try {
        // Offices and business partners are auto-seeded on first boot, so they
        // prove nothing. Real signs of a system in use do: a company name set, a
        // member of staff added, the demo loaded, or ANY operational record.
        if (trim((string)setting_get('app_name', '')) !== '') return false;
        if (function_exists('demo_seeded') && demo_seeded()) return false;
        if ((int)ops_val("SELECT COUNT(*) FROM users WHERE is_superuser=0") > 0) return false;
        foreach (['calls', 'jobs', 'report_docs', 'leads', 'quotes'] as $t) {
            try { if ((int)ops_val("SELECT COUNT(*) FROM $t") > 0) return false; } catch (Throwable $e) {}
        }
        return true;
    } catch (Throwable $e) { return false; }   // any doubt → do not force it
}

// The one-time wizard: the few things only the owner can decide. Everything it
// sets is also editable later under Settings — this just gathers them on day one
// instead of leaving a new install looking half-built.
function ops_setup($route, $method) {
    ops_require(is_master(), 'Only the administrator can run first-time setup.');
    if ($route === 'setup-save' && $method === 'POST') {
        // 1. Admin password — optional here, but this is the moment to move off
        //    the one from config.php. Refused if it fails the company rule.
        $np = (string)($_POST['admin_pass'] ?? '');
        if ($np !== '') {
            $u = current_user();
            $why = function_exists('password_problem_text')
                 ? password_problem_text($np, (string)($u['username'] ?? ''), (string)($u['name'] ?? '')) : '';
            if ($why !== '') { flash($why, 'error'); redirect('/setup'); }
            db()->prepare("UPDATE users SET password_hash=?, must_change_pwd=0, pwd_changed_at=? WHERE id=?")
                ->execute([password_hash($np, PASSWORD_DEFAULT), date('c'), (int)$u['id']]);
            // Mark the CONFIG credentials as already applied, so
            // admin_sync_from_config() sees no change and does not revert this
            // wizard password back to the one in config on the next request.
            // (The signature must be of the config password, not the new one.)
            if (function_exists('setting_set')) {
                try {
                    $cfg = require __DIR__ . '/../config.php';
                    setting_set('admin_cfg_sig', md5(((string)($cfg['admin']['user'] ?? 'admin')) . "\x00" . ((string)($cfg['admin']['pass'] ?? ''))));
                } catch (Throwable $e) {}
            }
        }
        // 2. Company name (branding).
        $app = trim((string)($_POST['app_name'] ?? ''));
        if ($app !== '') setting_set('app_name', substr($app, 0, 120));
        // V76 — a new company's report numbers start with ITS OWN short code (the initials of
        // the name just typed, e.g. "Demo Inspection Services" → DIS), not the built-in "MGH".
        // Only when no code was ever saved, so a site already numbering its reports is untouched.
        // Changeable any time under Report numbering.
        if ($app !== '' && function_exists('setting_get') && trim((string)setting_get('idems_company_code', '')) === '') {
            $ini = '';
            foreach (preg_split('/[^A-Za-z0-9]+/', $app) as $w) if ($w !== '' && !in_array(strtolower($w), ['and', 'of', 'the', 'pvt', 'ltd', 'private', 'limited', 'llp', 'inc', 'co'], true)) $ini .= strtoupper($w[0]);
            setting_set('idems_company_code', substr($ini !== '' ? $ini : 'CO', 0, 6));
        }
        // The same name is the company's name on documents, until the company
        // profile says otherwise — so the dashboard's "Say who you are" is not
        // left unticked after the owner has just said it.
        if ($app !== '' && trim((string) setting_get('company_name', '')) === '') setting_set('company_name', substr($app, 0, 120));
        // 3. Industry — sets the wording everywhere, and switches the inspection
        //    accreditation pack ON only when the industry really is inspection.
        $ind = (string)($_POST['industry'] ?? '');
        if ($ind !== '' && (!function_exists('industry_offered') || industry_offered($ind))) industry_apply($ind);
        // 4. Money & calendar basics.
        if (isset($_POST['fy_start_month'])) setting_set('fy_start_month', (string)max(1, min(12, (int)$_POST['fy_start_month'])));
        if (($cs = trim((string)($_POST['currency_symbol'] ?? ''))) !== '') setting_set('currency_symbol', substr($cs, 0, 4));
        if (($df = trim((string)($_POST['date_format'] ?? ''))) !== '') setting_set('date_format', $df);
        // 5. DPDP grievance contact — the person a data complaint goes to.
        setting_set('grievance_name', substr(trim((string)($_POST['grievance_name'] ?? '')), 0, 150));
        setting_set('grievance_email', substr(trim((string)($_POST['grievance_email'] ?? '')), 0, 150));
        setup_mark_done();
        // The demo site's one remaining step is on Settings → Demo for clients — go straight there.
        if (function_exists('app_is_demo_copy') && app_is_demo_copy()) {
            flash('Setup complete. Last step: type one password for the demo people twice and press Prepare demo.');
            redirect('/settings#demo');
        }
        flash('Setup complete — welcome. You can change any of this later under Settings.');
        redirect('/');
    }
    view('ops/setup', []);
}
