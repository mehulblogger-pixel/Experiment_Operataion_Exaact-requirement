<?php
// ============================================================================
//  Release 3 (owner, 29 Nov 2026 — picture "release 3", "Yes ofcourse"):
//    A  call page easier to see (CP-06 / CP-07)
//    B  call number BRANCH-CLIENT-DDMMYY-BRANCHNO-COMPANYNO
//    C  credit: man-day worked out, man-month typed
//    D  disciplines: Electronics & Communication, product → discipline, allocation filter
//    +  top menus close; type of inspection on the allocation form; CP-05 test data
// ============================================================================
t_section('Release 3 — call number, credit, disciplines (29 Nov 2026)');

$root = dirname(__DIR__);
$pdo = db();
t_as_admin();
$keepNum = setting_get('numbering_CALL', '');
$keepMap = setting_get('product_trade_map', '');

// ---- B · call number ------------------------------------------------------------
$office = function ($name, $code) use ($pdo) {
    $ex = ops_one("SELECT id FROM offices WHERE name=?", [$name]); if ($ex) return (int) $ex['id'];
    $pdo->prepare("INSERT INTO offices (name, code, is_active) VALUES (?,?,1)")->execute([$name, $code]); return (int) $pdo->lastInsertId();
};
$oA = $office('ZZR3 Alpha', 'ZRA'); $oB = $office('ZZR3 Beta', 'ZRB');
$pdo->prepare("INSERT INTO business_partners (code,legal_name,display_name,is_client,status,created_at) VALUES ('ZRA-26-ZZPHA-00001','ZZR3 Pharma','ZZR3 Pharma',1,'ACTIVE',?)")->execute([date('c')]);
$cli = (int) $pdo->lastInsertId();
$mk = function ($code) use ($pdo, $cli) { $pdo->prepare("INSERT INTO calls (call_code, client_id, status, created_at) VALUES (?,?,'OPEN',?)")->execute([$code, $cli, date('c')]); };
try {
    setting_set('numbering_CALL', json_encode(['layout' => 'BRANCH', 'reset_month' => 4]));
    $a1 = call_code_next($oA, $cli); $mk($a1);
    t_ok(preg_match('/^ZRA-ZZPHA-' . date('dmy') . '-(\d{4})-(\d{5})$/', $a1, $m1) === 1, 'B · the number reads branch-client-date-branchno-companyno: ' . $a1);
    t_eq(call_client_letters($cli), 'ZZPHA', 'B · the client letters are the five already in the client code');
    $a2 = call_code_next($oA, $cli); $mk($a2);
    $b1 = call_code_next($oB, $cli); $mk($b1);
    preg_match(CALL_NUMBER_RE, $a2, $m2); preg_match(CALL_NUMBER_RE, $b1, $mb);
    t_eq((int) $m2[4], (int) $m1[1] + 1, 'B · the branch number counts on for the same branch');
    t_eq((int) $mb[5], (int) $m2[5] + 1, 'B · the company number counts on across branches');
    t_ok((int) $mb[4] >= 1 && strpos($b1, 'ZRB-') === 0, 'B · another branch has its own branch number');
    t_eq(call_number_period_start(mktime(0, 0, 0, 3, 31, 2027)), '2026-04-01', 'B · 31 Mar 2027 is still in the period that began 1 Apr 2026');
    t_eq(call_number_period_start(mktime(0, 0, 0, 4, 1, 2027)), '2027-04-01', 'B · on 1 April both numbers start again');
    setting_set('numbering_CALL', json_encode(['layout' => 'BRANCH', 'reset_month' => 1]));
    t_eq(call_number_period_start(mktime(0, 0, 0, 3, 31, 2027)), '2027-01-01', 'B · the restart month is a setting (January here)');
    setting_set('numbering_CALL', json_encode(['layout' => 'CLASSIC']));
    t_ok(preg_match(CALL_NUMBER_RE, call_code_next($oA, $cli)) !== 1, 'B · "Classic" keeps the old CALL-00001 layout');
    $ops = (string) file_get_contents($root . '/lib/ops.php');
    t_ok(strpos($ops, "call_code_next((int)(\$mngOffice ?? 0), (int)(\$b['client_id'] ?? 0))") !== false, 'B · a new call takes its number from the contracting office and the client');
    //  Owner, 6 Dec 2026: a portal request and a won deal's order now open the New inspection call form
    //  (/call-new — numbered above); a repeating schedule numbers its copy the same way.
    t_ok(strpos((string) file_get_contents($root . '/lib/portal.php'), '/call-new?from_request=') !== false && strpos((string) file_get_contents($root . '/lib/opportunities.php'), "'/call-new?'") !== false
         && strpos((string) file_get_contents($root . '/lib/tosrm.php'), 'call_code_next(') !== false,
         'B · so do a portal request and a won deal\'s order (through the call form) and a repeating schedule');
    $set = (string) file_get_contents($root . '/views/ops/settings.php');
    t_ok(strpos($set, 'name="num_CALL_layout"') !== false && strpos($set, 'name="num_CALL_reset_month"') !== false, 'B · Settings shows the layout and the restart month');
} finally {
    setting_set('numbering_CALL', $keepNum);
    $pdo->prepare("DELETE FROM calls WHERE client_id=?")->execute([$cli]);
    $pdo->prepare("DELETE FROM business_partners WHERE id=?")->execute([$cli]);
    $pdo->exec("DELETE FROM offices WHERE name LIKE 'ZZR3 %'");
    try { $pdo->exec("DELETE FROM call_number_seq WHERE seq_key LIKE 'B:ZRA:%' OR seq_key LIKE 'B:ZRB:%'"); } catch (Throwable $e) {}
}

// ---- C · credit ------------------------------------------------------------------
$ops = (string) file_get_contents($root . '/lib/ops.php');
//  Owner, 3 Dec 2026 (CR-02, answer 1 B) replaced "never typed over": the total is worked out
//  (per man-day × man-days, per man-month × man-months) and may be typed over only with a reason.
t_ok(strpos($ops, "\$crErr = credit_work_out(\$b, credit_units(") !== false && strpos($ops, "Say why in \"Why is the credit different?\"") !== false,
     'C · the total is worked out on the server; typed over only with a reason (owner, 3 Dec 2026)');
t_ok(strpos($ops, "if (\$ct === '' && in_array((string)(\$b['billable_basis'] ?? ''), ['MANDAY', 'MANMONTH'], true))") !== false, 'C · the credit basis follows the quotation\'s unit when none is chosen');
$form = (string) file_get_contents($root . '/views/ops/call_form.php');
t_ok(strpos($form, 'id="credit_type"') !== false && strpos($form, 'function creditPerUnit()') !== false && strpos($form, "'Credit per ' + (month ? 'man-month' : 'man-day')") !== false,
     'C · on the form: credit per man-day or per man-month, the total worked out (owner, 3 Dec 2026)');

// ---- D · disciplines ----------------------------------------------------------------
t_ok(isset(trade_skill_data()['Electronics & Communication']), 'D · Electronics & Communication is in the starting discipline list');
if (function_exists('lk_add_trade_ec_once') && lk_type('trade')) {
    lk_add_trade_ec_once();
    t_ok(in_array('Electronics & Communication', trade_options(), true) || setting_get('trade_ec_added', '') === '1', 'D · an existing list gets it once');
}
try {
    $tops = trade_options(); $first = (int) array_key_first($tops);
    if ($first) {
        $n = product_trade_map_save(['ptm' => ['ZZR3PROD' => [$first, 999999999]]]);
        t_eq([$n, product_trades_for('ZZR3PROD')], [1, [$first]], 'D · a product category keeps its usual discipline(s); an unknown id is dropped');
        product_trade_map_save(['ptm' => []]);
        t_eq(product_trades_for('ZZR3PROD'), [], 'D · and can be cleared');
    }
} finally { setting_set('product_trade_map', $keepMap); }
$lkv = (string) file_get_contents($root . '/views/ops/lookup_values.php');
t_ok(strpos($lkv, 'id="ptm"') !== false && strpos($lkv, "=== 'product'") !== false, 'D · Masters → Product categories has the "usual discipline(s)" panel');
$jf = (string) file_get_contents($root . '/views/ops/job_form.php');
t_ok(strpos($jf, 'id="insp_show_all"') !== false && strpos($jf, "o.getAttribute('data-trade') === want") !== false, 'D · allocation lists only the engineers holding the discipline, with "Show other disciplines too"');
t_ok(strpos($ops, "\$reqTrade = (int) \$pt[0];") !== false && strpos($ops, "'reqTradeFrom' => \$reqTradeFrom") !== false, 'D · a new deputation takes its discipline from the call\'s product');
t_ok(strpos($jf, 'call_inspection_type_options($curInsp)') !== false, 'fix · the allocation form keeps an older call\'s type of inspection (as OK-08)');

// ---- A · look, and the menus ------------------------------------------------------------
$css = (string) file_get_contents($root . '/assets/css/app.css');
t_ok(strpos($css, '.nowband.cd-next{background:linear-gradient') !== false && strpos($css, '.cd-d.now{background:var(--warn-bg)') !== false /* one colour set, 3 Dec 2026 */, 'A · the next step sits on a coloured band; the current step is orange');
t_ok(strpos($css, '.tabbar.stepper.numbered .tabbtn.on{background:var(--brand)') !== false, 'A · the tabs are cards on a tinted band; the open one is filled');
t_ok(strpos($css, '.cd-kv .k{color:var(--brand-ink);font-weight:700}') !== false, 'A · Overview labels bold, in the theme colour');
$js = (string) file_get_contents($root . '/assets/js/app.js');
t_ok(strpos($js, "d.matches('details.sxw-grp') && d.open) closeAll(d)") !== false, 'menus · opening one closes the others; click elsewhere / Esc closes all');

// ---- CP-05 test data ---------------------------------------------------------------------
$pack = (string) file_get_contents($root . '/lib/seed_testpack_ops_a.php');
t_ok(strpos($pack, "'contract_number' => 'TB-CT-OPEN'") !== false && strpos($pack, "'quote_no' => 'TB-Q-OPEN'") !== false, 'CP-05 · the test pack has an open contract made from a quotation (TB Pharma)');

$doc = (string) file_get_contents(dirname($root) . '/docs/02-permission-matrix.md');
t_ok(strpos($doc, '19ab7.') !== false && strpos($doc, 'call_code_next()') !== false, 'docs/02 records release 3');
if (function_exists('t_as_nobody')) t_as_nobody();
