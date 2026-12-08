<?php
// ============================================================================
//  DEMO SITE (owner, 8 Dec 2026) — a separate site for showing clients, a clean
//  story, a calm DEMO bar, Prepare demo / Reset demo (lib/demosite.php).
// ============================================================================
t_section('Demo site — prepare, reset, refused elsewhere, start point kept');
$root = dirname(__DIR__); $src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$pdo = db(); $prevSess = $_SESSION ?? [];
$as = function ($uid) { unset($_SESSION['cuid']); $_SESSION['uid'] = (int) $uid; current_user(true); ua(true); };
$tmp = sys_get_temp_dir() . '/exaact_demo_' . bin2hex(random_bytes(4));
$savedDir = (string) setting_get('backup_dir', '');
$pre = null; $tmpUsers = [];
portal_migrate(); if (function_exists('pitem_migrate')) pitem_migrate(); if (function_exists('preq_migrate')) preq_migrate(); if (function_exists('exp_migrate')) exp_migrate();
try {
    // ---- Not the demo site: refused ----
    putenv('OPS_DEMO_COPY=');
    $admin = (int) (ops_val("SELECT id FROM users WHERE is_superuser=1 OR role='MASTER_ADMIN' ORDER BY id LIMIT 1") ?: 0);
    $as($admin);
    t_ok(!app_is_demo_copy() && demo_site_refusal() !== '', 'outside the demo site, Prepare / Reset demo is refused (live site and test copy)');
    t_ok(!empty(demo_site_prepare('Demo-Show#2026x', 'Demo-Show#2026x')['err']) && !empty(demo_site_reset()['err']), '… by the engine itself, not only the screen');

    // ---- The demo site ----
    setting_set('backup_dir', $tmp);
    $pre = backup_payload('before_demo_test');                // put back at the end
    putenv('OPS_DEMO_COPY=1');
    t_ok(app_is_demo_copy() && app_is_test_copy(), 'the demo site is a test copy too — no e-mail can reach a real person');
    $coord = (int) $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
    $pdo->prepare("INSERT INTO users (username,first_name,last_name,email,role,is_active) VALUES (?,?,?,?,?,1)")->execute(['dm_co_' . getmypid(), 'C', 'T', 'dmco' . getmypid() . '@example.test', 'COORDINATOR']);
    $co = (int) $pdo->lastInsertId(); $tmpUsers[] = $co;
    $as($co);
    t_ok(demo_site_refusal() !== '', 'on the demo site only the Master Admin may prepare or reset it');
    $as($admin);
    t_ok(!empty(demo_site_prepare('Demo-Show#2026x', 'Different#2026x')['err']), 'two different passwords: nothing is made');
    t_ok(!empty(demo_site_reset()['err']), 'Reset before Prepare is refused');

    $r = demo_site_prepare('Demo-Show#2026x', 'Demo-Show#2026x');
    t_ok(!empty($r['ok']), 'Prepare demo works' . (!empty($r['err']) ? ': ' . $r['err'] : ''));
    $u = fn($n) => ops_one("SELECT * FROM users WHERE LOWER(username)=?", [$n]);
    $neha = $u('neha'); $ravi = $u('ravi'); $vik = $u('vikram');
    t_ok($neha && $neha['role'] === 'COORDINATOR' && $ravi && (int) $ravi['inspector_id'] > 0 && password_verify('Demo-Show#2026x', (string) $ravi['password_hash']),
         'the 8 example people are made with the chosen password (Neha the coordinator, Ravi the engineer …)');
    $tr = fn($n) => (string) ops_val("SELECT i.team_role FROM inspectors i JOIN users u ON u.inspector_id=i.id WHERE LOWER(u.username)=?", [$n]);
    t_ok($tr('ravi') === 'FIELD' && $tr('neha') === 'COORD' && $tr('kavita') === 'NOSITE' && $tr('anand') === 'NOSITE',
         '"Can go to site?" is set: the engineers go to site, Finance and the Director never do');
    t_ok($ravi && $vik && (int) $ravi['reports_to_id'] === (int) $vik['id'], '… with their reporting lines (Ravi → Vikram), so vouchers and reports go to the right person');
    $cu = ops_one("SELECT * FROM client_users WHERE LOWER(email)='priya@sunrise-epc.example'");
    t_ok($cu && password_verify('Demo-Show#2026x', (string) $cu['password_hash']) && (int) $cu['must_change'] === 0 && setting_get('portal_enabled', '') === '1',
         'the client\'s portal login (Priya Menon, Sunrise EPC Projects) works with the same password');
    $call = fn($c) => ops_one("SELECT * FROM calls WHERE call_code=?", [$c]);
    $c100 = $call('DEMO-C-100'); $c101 = $call('DEMO-C-101'); $c102 = $call('DEMO-C-102'); $c103 = $call('DEMO-C-103');
    t_ok($c100 && $c101 && $c102 && $c103 && $c101['status'] === 'OPEN' && $c102['status'] === 'ALLOCATED', 'the story: a call to allocate, one engineer on site today, one done, one long-term posting');
    $j102 = ops_one("SELECT * FROM jobs WHERE job_code='DEMO-J-102'");
    t_ok($j102 && substr((string) $j102['scheduled_date'], 0, 10) === date('Y-m-d') && (int) $j102['inspector_id'] === (int) $ravi['inspector_id'], '… Ravi\'s job is dated TODAY');
    $j103 = ops_one("SELECT * FROM jobs WHERE job_code='DEMO-J-103'");
    t_ok($j103 && $j103['job_type'] === 'DEPUTATION' && function_exists('pdso_is_deputation') && pdso_is_deputation($j103, $c103), '… the site posting counts as a long-term deputation (Projects page, Site postings)');
    $rep = ops_one("SELECT * FROM report_docs WHERE irn='DEMO-IR-0001'");
    t_ok($rep && (int) $rep['finalized'] === 1 && strlen((string) $rep['verify_code']) === 19 && (int) $rep['client_id'] === (int) $c100['client_id'],
         'the issued report carries a verification code and belongs to the client (portal download, /verify)');
    $j100 = ops_one("SELECT * FROM jobs WHERE job_code='DEMO-J-100'");
    t_ok($j100 && (int) $j100['closed_flag'] === 1, '… its job is closed');
    t_ok((int) ops_val("SELECT COUNT(*) FROM portal_requests WHERE status='NEW' AND partner_id=?", [(int) $c100['client_id']]) === 1, 'the client\'s portal request waits on the coordinator\'s Home');
    $v = ops_one("SELECT * FROM vouchers WHERE inspector_id=? ORDER BY id DESC LIMIT 1", [(int) $ravi['inspector_id']]);
    t_ok($v && $v['status'] === 'SUBMITTED', 'Ravi\'s voucher is submitted, waiting for Vikram');
    $txt = implode(' ', array_map(fn($r) => implode(' ', $r), ops_all("SELECT COALESCE(notes,''), COALESCE(created_by,'') FROM calls WHERE call_code LIKE 'DEMO-C-%'") ?: []))
         . ' ' . ($rep['title'] ?? '') . ' ' . ($rep['remarks'] ?? '') . ' ' . ($rep['finalized_by'] ?? '');
    t_ok(stripos($txt, 'test pack') === false && stripos($txt, 'TP)') === false, 'no "test pack" words anywhere the client could see');
    t_ok((string) setting_get(TP_LEDGER_KEY, '') === '', 'the test pack\'s own list is not touched');
    $file = demo_start_file();
    t_ok($file !== '' && is_file($file) && strpos($file, '/demo-start/') !== false, 'the start point is saved in its own folder');
    t_ok(!empty(demo_site_prepare('Demo-Show#2026x', 'Demo-Show#2026x')['err']), 'Prepare a second time is refused — Reset is the way back');

    // ---- A "live demo" changes things … ----
    $pdo->prepare("INSERT INTO calls (call_code,client_id,status,created_at) VALUES ('LIVE-DEMO-1',?,'OPEN',?)")->execute([(int) $c100['client_id'], date('c')]);
    $pdo->prepare("UPDATE calls SET status='ALLOCATED' WHERE call_code='DEMO-C-101'")->execute();
    $pdo->prepare("UPDATE users SET first_name='Changed' WHERE id=?")->execute([(int) $neha['id']]);
    setting_set('demo_test_company_name', 'Owner Co (kept)');
    $adminHash = (string) ops_val("SELECT password_hash FROM users WHERE id=?", [$admin]);
    $pdo->prepare("UPDATE users SET password_hash=? WHERE id=?")->execute([password_hash('Owner-Changed#2026', PASSWORD_DEFAULT), $admin]);
    $as($admin);
    // … and the backups rotate many times; the start point must survive.
    for ($i = 0; $i < BACKUP_MAX_KEEP + 3; $i++) { usleep(1100); backup_create('manual', true); }
    t_ok(is_file($file), 'the start point survives the keep-the-last-15 clean-up of backups');

    // ---- Reset ----
    $r = demo_site_reset();
    t_ok(!empty($r['ok']), 'Reset demo works' . (!empty($r['err']) ? ': ' . $r['err'] : ''));
    t_ok(!ops_val("SELECT id FROM calls WHERE call_code='LIVE-DEMO-1'"), 'a call made during the demo is gone');
    t_ok((string) ops_val("SELECT status FROM calls WHERE call_code='DEMO-C-101'") === 'OPEN', 'the call allocated during the demo is back to "to allocate"');
    t_ok((string) ops_val("SELECT first_name FROM users WHERE id=?", [(int) $neha['id']]) === 'Neha', 'a person changed during the demo is back as at the start');
    t_ok((int) ops_val("SELECT COUNT(*) FROM calls WHERE call_code='DEMO-C-100'") === 1 && (int) ops_val("SELECT COUNT(*) FROM report_docs WHERE irn='DEMO-IR-0001'") === 1,
         'the story is made again once — no double records');
    t_ok(setting_get('demo_test_company_name', '') === 'Owner Co (kept)', 'the Settings changed after Prepare are kept (company name, logo, switches)');
    t_ok(password_verify('Owner-Changed#2026', (string) ops_val("SELECT password_hash FROM users WHERE id=?", [$admin])), 'the person who pressed Reset keeps their own login (a changed password is not undone)');
    t_ok(substr((string) ops_val("SELECT scheduled_date FROM jobs WHERE job_code='DEMO-J-102'"), 0, 10) === date('Y-m-d'), 'today\'s job is dated today again');
    $pdo->prepare("UPDATE users SET password_hash=? WHERE id=?")->execute([$adminHash, $admin]);

    // ---- The screens ----
    $set = $src('views/ops/settings.php');
    t_ok(strpos($set, 'action="/demo-prepare"') !== false && strpos($set, 'action="/demo-reset"') !== false
         && strpos($set, "app_is_demo_copy() && is_master() && function_exists('demo_site_status')") !== false,
         'Settings → Demo for clients: shown only on the demo site, only to the Master Admin');
    t_ok(substr_count($set, "!(function_exists('app_is_demo_copy') && app_is_demo_copy())") === 2,
         'on the demo site the old sample data (with its deliberate faults) and the test pack are not offered');
    $lt = $src('views/layout_top.php');
    t_ok(strpos($lt, 'class="demo-bar">DEMO — sample data.') !== false && strpos($lt, "elseif (function_exists('app_is_test_copy') && app_is_test_copy())") !== false,
         'the demo site shows the calm DEMO bar instead of the red TEST COPY bar');
    t_ok(strpos($src('config.php'), "if (!empty(\$local['demo_copy'])) { \$GLOBALS['APP_DEMO_COPY'] = true; \$GLOBALS['APP_TEST_COPY'] = true; }") !== false,
         'config.local.php \'demo_copy\' => true turns it on (and test-copy mode with it)');
    t_ok(strpos($src('lib/backup.php'), "/exaact_backups_demo'") !== false && strpos($src('lib/tenant_migrate.php'), "/exaact_data_demo'") !== false,
         'the demo site keeps its own data and backups folders — never the test copy\'s or the live site\'s');
} catch (Throwable $e) {
    t_ok(false, 'demo site test stopped: ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine());
} finally {
    if ($pre && !isset($pre['error'])) { $as($admin ?? 0); try { backup_restore_payload($pre, 'before-demo-test'); } catch (Throwable $e) {} }
    foreach ($tmpUsers as $id) try { $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$id]); } catch (Throwable $e) {}
    putenv('OPS_DEMO_COPY=');
    setting_set('backup_dir', $savedDir);
    foreach (array_merge(glob($tmp . '/*/*/*') ?: [], glob($tmp . '/*/*') ?: []) as $f) if (is_file($f)) @unlink($f);
    foreach (array_merge(glob($tmp . '/*/*', GLOB_ONLYDIR) ?: [], glob($tmp . '/*', GLOB_ONLYDIR) ?: []) as $d) { @unlink($d . '/.htaccess'); @rmdir($d); }
    @unlink($tmp . '/.htaccess'); @rmdir($tmp);
    $_SESSION = $prevSess; current_user(true);
}
