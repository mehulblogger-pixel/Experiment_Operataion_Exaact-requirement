<?php
// ============================================================================
//  V61 — one figure, one answer (owner, 9 Dec 2026; docs/plans/PLAN-V61-V62-…).
//  On a freshly prepared demo every summary figure must agree with the screen
//  it comes from: Home won = quotation report, Home outstanding = Receivables,
//  Home revenue = MIS, utilisation = field engineers over working days so far,
//  a branch manager's strip = their branch, held test-copy mail ≠ failed mail,
//  the Response stage ends at allocation, late reports are late in the rating.
// ============================================================================
t_section('V61 — demo numbers agree everywhere');
$root = dirname(__DIR__); $src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$pdo = db(); $prevSess = $_SESSION ?? [];
$as = function ($uid) { unset($_SESSION['cuid']); $_SESSION['uid'] = (int) $uid; current_user(true); ua(true); };
$who = function ($login) use ($as) { $id = (int) ops_val("SELECT id FROM users WHERE LOWER(username)=?", [$login]); $as($id); return $id; };
$tmp = sys_get_temp_dir() . '/exaact_v61_' . bin2hex(random_bytes(4));
$savedDir = (string) setting_get('backup_dir', '');
$pre = null; $admin = 0;
portal_migrate(); if (function_exists('pitem_migrate')) pitem_migrate(); if (function_exists('preq_migrate')) preq_migrate(); if (function_exists('exp_migrate')) exp_migrate();

// ---- Pure helpers first (no demo needed) ----
$today = date('Y-m-d');
$future = date('Y-m-d', strtotime('+40 days'));
t_ok(mis_working_days_elapsed($today, $future) <= 1, 'working days "so far" stop at today — future days are never counted as available');
t_ok(mis_working_days_elapsed($future, date('Y-m-d', strtotime('+60 days'))) === 0, 'a period that has not started has 0 working days so far');
$mon = date('Y-m-d', strtotime('monday last week')); $sun = date('Y-m-d', strtotime($mon . ' +6 days'));
t_ok(mis_working_days_elapsed($mon, $sun) <= 6, 'Sundays are not working days');
t_ok(strpos(email_held_sql(), "not sent: this is a test copy") !== false, 'held test-copy mail is recognised by its own note');

try {
    $admin = (int) (ops_val("SELECT id FROM users WHERE is_superuser=1 OR role='MASTER_ADMIN' ORDER BY id LIMIT 1") ?: 0);
    $as($admin);
    setting_set('backup_dir', $tmp);
    $pre = backup_payload('before_v61_test');
    putenv('OPS_DEMO_COPY=1');
    $r = demo_site_prepare('Demo-Show#2026x', 'Demo-Show#2026x');
    t_ok(!empty($r['ok']), 'a fresh demo is prepared' . (!empty($r['err']) ? ': ' . $r['err'] : ''));

    $who('anand');
    $fy = current_fy(); [$cf, $ct] = fy_range($fy);

    // 1. Won this year (Home) = quotation report, same year, before GST
    $q = crm_quote_fy_totals($fy);
    $rows = crm_quote_fy_rows($fy); $won = 0.0; $nw = 0;
    foreach ($rows as $x) if (($x['status'] ?? '') === 'ACCEPTED') { $won += crm_quote_before_gst($x); $nw++; }
    t_ok($q['nWon'] === $nw && abs($q['wonVal'] - $won) < 1 && $q['nWon'] > 0, "Home \"won this year\" = the quotation report's won total (₹" . round($q['wonVal']) . ", {$q['nWon']} won)");
    t_ok($q['winRate'] === ($q['nWon'] + $q['nLost'] ? (int) round(100 * $q['nWon'] / ($q['nWon'] + $q['nLost'])) : 0) || abs($q['winRate'] - 100 * $q['nWon'] / max(1, $q['nWon'] + $q['nLost'])) < 1,
         'the quotation win rate is won ÷ (won + lost/expired)');

    // 2. Outstanding (Home) = Receivables
    $out = (float) ops_invoicing_counts()['outstanding'];
    $ar = (float) ar_totals(ar_by_client(ar_rows()))['total'];
    t_ok($out > 0 && abs($out - $ar) < 1, "Home outstanding = Receivables total (₹" . round($ar) . ')');

    // 3. Revenue (Home) = MIS revenue for the same period
    $F = ['from' => $cf, 'to' => $ct, 'sbu' => '', 'activity' => '', 'office' => 0, 'ibo' => 0, 'inspector' => 0, 'client' => 0];
    $S = mis_summary($F); $m = mis_revenue_period($cf, $ct);
    t_ok($m['revenue'] > 0 && abs($m['revenue'] - $S['tot']['revenue']) < 1, "Home revenue = MIS revenue (₹" . round($m['revenue']) . ')');
    $topHome = array_sum(array_map('floatval', array_column($m['byClient'] ?? [], 'revenue')));
    t_ok(empty($m['byClient']) || $topHome <= $m['revenue'] + 1, 'Home top clients are parts of the same revenue');

    // 4. Utilisation: field engineers only, working days so far, same on Home and MIS
    $u = mis_utilisation($cf, $ct);
    $field = mis_field_ids();
    $nonField = (int) ops_val("SELECT COUNT(*) FROM inspectors WHERE COALESCE(team_role,'')<>'FIELD'");
    t_ok(count($field) > 0 && $nonField > 0 && count($field) === (int) ops_val("SELECT COUNT(*) FROM inspectors WHERE team_role='FIELD' AND status='ACTIVE'"),
         'only field engineers count towards utilisation (coordinators and office staff do not)');
    t_ok(abs((float) $u['pct'] - (float) $S['utilisation']) < 0.11 && (int) $u['worked'] === (int) $S['fieldMandays'], "utilisation is the same on Home and MIS ({$u['pct']}%)");
    t_ok($u['pct'] > 0 && $u['pct'] <= 100, 'utilisation is a sensible percentage');
    $perDay = $S['available'] / max(1, count($field));
    t_ok($perDay <= mis_working_days_elapsed($cf, $ct) + 0.01, 'available days are working days so far (no future days, no holidays, no Sundays)');

    // 5. Money shown three ways in MIS
    t_ok($S['tot']['invoicedGross'] >= $S['tot']['invoiced'] && $S['tot']['invoiced'] > 0, 'MIS shows invoiced before GST and with GST (with GST is the larger)');

    // 6. SLA: a call kept in its own office ends the Response stage when it is allocated
    $breachedResp = 0; $allResp = 0;
    foreach (ops_all("SELECT * FROM calls") as $c) { $e = tosrm_sla_eval($c); if (isset($e['RESPONSE'])) { $allResp++; if ($e['RESPONSE']['status'] === 'BREACHED') $breachedResp++; } }
    t_ok($allResp > 0 && $breachedResp < $allResp / 4, "the Response stage is mostly on time on the demo ($breachedResp of $allResp late) — not every call late");
    $c1 = ops_one("SELECT * FROM calls WHERE COALESCE(forwarded_at,'')='' AND COALESCE(allocated_at,'')<>'' ORDER BY id LIMIT 1");
    if ($c1) {
        $d = tosrm_tat($c1)['dates'];
        t_ok(($d['allocated'] ?? '') === substr($c1['allocated_at'], 0, 10), 'a call that stays in its own office: the Response stage ends when it is allocated');
    }
    t_ok((int) ops_val("SELECT COUNT(*) FROM jobs WHERE closed_flag=1 AND tat_days IS NULL") === 0, 'every closed demo job has its report turnaround days');

    // 7. Held test-copy mail is not "failed"
    t_ok(email_failed_count(30) === 0 && (int) ops_val("SELECT COUNT(*) FROM email_log WHERE sent_ok=0 AND " . email_held_sql()) > 0,
         'on the demo, mail held by the test copy shows as held, never as failed');

    // 8. The sales pipeline has deals
    $st = []; foreach (ops_all("SELECT status, COUNT(*) n FROM opportunities GROUP BY status") as $x) $st[$x['status']] = (int) $x['n'];
    t_ok(($st['WON'] ?? 0) >= 1 && ($st['LOST'] ?? 0) >= 1 && ($st['OPEN'] ?? 0) >= 1, 'the demo has won, lost and open deals (the deals win rate is not empty)');

    // 9. Branch manager's strip = their branch
    $k = connect_kpi_board(['audience' => 'staff']);
    $all = (int) $k['raw']['inspections_done'];
    $who('rohit');
    $k = connect_kpi_board(['audience' => 'staff']);
    $mum = (int) ops_val("SELECT COUNT(*) FROM jobs WHERE closed_flag=1 AND executing_office_id=?", [demo_office_mum()]);
    t_ok((int) $k['raw']['inspections_done'] === $mum && $mum < $all, "the Mumbai branch manager's strip shows Mumbai's inspections ($mum), not the company's ($all)");
    t_ok(abs((float) $k['raw']['outstanding'] - (float) ar_totals(ar_by_client(ar_rows()))['total']) < 1, "… and Mumbai's outstanding equals Mumbai's Receivables");

    // 10. No money tick → no revenue tile
    $pdo->prepare("INSERT INTO users (username,first_name,last_name,email,role,is_active) VALUES (?,?,?,?,?,1)")->execute(['v61_in_' . getmypid(), 'I', 'T', 'v61in' . getmypid() . '@example.test', 'INSPECTOR']);
    $insp = (int) $pdo->lastInsertId(); $as($insp);
    if (!can('data.credit') && !can('finance.reconcile')) {
        $k = connect_kpi_board(['audience' => 'staff']);
        t_ok(!in_array('revenue', array_column($k['tiles'], 'key'), true) && (float) $k['raw']['billed'] === 0.0, 'someone without the money tick sees no revenue tile and no money figures on the strip');
    }
    $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$insp]);

    // 11. Rating: the allowance is the setting, not the job's own (actual) days
    t_ok(strpos($src('lib/rating.php'), '$tat = (int)$cfg[\'tat_days\'];') !== false, 'the report-on-time rating uses the setting "Reporting grace (TAT days)" — a late report counts as late');
} catch (Throwable $e) {
    t_ok(false, 'V61 test stopped: ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine());
} finally {
    if ($pre && !isset($pre['error'])) { $as($admin); try { backup_restore_payload($pre, 'before-v61-test'); } catch (Throwable $e) {} }
    putenv('OPS_DEMO_COPY=');
    setting_set('backup_dir', $savedDir);
    foreach (array_merge(glob($tmp . '/*/*/*') ?: [], glob($tmp . '/*/*') ?: []) as $f) if (is_file($f)) @unlink($f);
    foreach (array_merge(glob($tmp . '/*/*', GLOB_ONLYDIR) ?: [], glob($tmp . '/*', GLOB_ONLYDIR) ?: []) as $d) { @unlink($d . '/.htaccess'); @rmdir($d); }
    @unlink($tmp . '/.htaccess'); @rmdir($tmp);
    $_SESSION = $prevSess; current_user(true);
}
