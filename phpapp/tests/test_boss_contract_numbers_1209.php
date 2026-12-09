<?php
// ============================================================================
//  ADR-006 — the owner's answers, 9 Dec 2026 (BOSS-8 / BOSS-12):
//    · "No — BOSS generates its own number": a company can say its contract numbers
//      come from its accounts system. Then this software must never make one: every
//      registration path refuses a blank number and the "generate" tick is not shown.
//      With the setting at its default nothing changes.
//    · "Yes, depending on client relationships and urgency — the coordinator starts it":
//      Accounts get a reminder list of open work orders whose contract is not in the
//      register yet, on "Contracts to register".
// ============================================================================
t_section('Contract numbers from the accounts system + work started without a contract (ADR-006)');

$root   = dirname(__DIR__);
$engine = $GLOBALS['__test_engine'] ?? 'sqlite';
$env    = $engine === 'sqlite'
    ? 'DB_DRIVER=sqlite SQLITE_PATH=' . escapeshellarg((string) getenv('SQLITE_PATH'))
    : 'DB_DRIVER=mysql DB_HOST=' . escapeshellarg((string) getenv('DB_HOST')) . ' DB_NAME=' . escapeshellarg((string) getenv('DB_NAME'))
      . ' DB_USER=' . escapeshellarg((string) getenv('DB_USER')) . ' DB_PASS=' . escapeshellarg((string) getenv('DB_PASS'));
$drive = function ($uid, $route, $method = 'POST', array $get = [], array $post = [], array $needles = []) use ($root, $env) {
    $cmd = $env . ' php ' . escapeshellarg($root . '/tests/_sales_route_worker.php') . ' ' . (int) $uid . ' ' . escapeshellarg($route)
         . ' ' . escapeshellarg($method) . ' ' . escapeshellarg(json_encode((object) $get)) . ' ' . escapeshellarg(json_encode((object) $post)) . ' ' . escapeshellarg(json_encode($needles));
    $raw = (string) shell_exec($cmd . ' 2>&1');
    foreach (array_reverse(explode("\n", trim($raw))) as $l) { $d = json_decode(trim($l), true); if (is_array($d)) return $d; }
    return ['flash' => [], 'done' => 'no-json', 'error' => substr($raw, 0, 300), 'has' => []];
};
$said = fn($r) => implode(' | ', array_map(fn($f) => (string)($f['text'] ?? ''), $r['flash'] ?? [])) . (isset($r['error']) ? ' [' . $r['error'] . ']' : '');
$src  = fn($rel) => (string) file_get_contents($root . '/' . $rel);

$pdo = db(); opp_migrate(); contracts_migrate();
$tag = 'bcn' . getmypid();
$before = setting_get('contract_numbers_from', 'here');
$pdo->prepare("INSERT INTO offices (name, is_active) VALUES (?,1)")->execute(['BCN Office ' . $tag]);
$off = (int) $pdo->lastInsertId();
$mkU = function ($first, $role) use ($pdo, $off, $tag) {
    $pdo->prepare("INSERT INTO users (username, first_name, last_name, email, role, is_active, is_superuser, home_office_id) VALUES (?,?,?,?,?,1,0,?)")
        ->execute([$tag . '_' . strtolower($first), $first, 'Bcn', '', $role, $off]);
    return (int) $pdo->lastInsertId();
};
$FIN = $mkU('Fiona', 'FINANCE'); $CO = $mkU('Chirag', 'COORDINATOR'); $INS = $mkU('Ira', 'INSPECTOR');
$pdo->prepare("INSERT INTO business_partners (legal_name, display_name, is_client, status) VALUES (?,?,1,'ACTIVE')")->execute(['BCN Client ' . $tag, 'BCN Client ' . $tag]);
$cli = (int) $pdo->lastInsertId();
$mkOpp = function ($name) use ($pdo, $cli, $off, $tag) {
    $pdo->prepare("INSERT INTO opportunities (ref, name, partner_id, partner_name, value, status, office_id, sent_to_accounts_at, created_at) VALUES (?,?,?,?,?, 'WON', ?, ?, ?)")
        ->execute([strtoupper($tag) . '-' . mt_rand(100, 99999), $name, $cli, 'BCN Client', 120000, $off, date('c'), date('c')]);
    return (int) $pdo->lastInsertId();
};
$calls = [];
$mkCall = function ($code, array $x = []) use ($pdo, &$calls, $off, $cli, $CO) {
    $f = array_merge(['call_code' => $code, 'client_id' => $cli, 'ibo_office_id' => $off, 'contracting_office_id' => $off, 'executing_office_id' => $off,
          'status' => 'OPEN', 'engagement_type' => 'SINGLE', 'coordinator_id' => $CO, 'call_received_date' => date('Y-m-d', strtotime('-6 day')),
          'created_at' => date('Y-m-d H:i:s', strtotime('-6 day'))], $x);
    $pdo->prepare("INSERT INTO calls (" . implode(',', array_keys($f)) . ") VALUES (" . implode(',', array_fill(0, count($f), '?')) . ")")->execute(array_values($f));
    return $calls[] = (int) $pdo->lastInsertId();
};
$oppIds = [];
$row = fn($id) => ops_one("SELECT * FROM opportunities WHERE id=?", [$id]);
$U = strtoupper($tag);

try {
    // ---------------------------------------------------------------- the question
    $qs = function_exists('setupqa_questions') ? setupqa_questions() : [];
    $flat = json_encode($qs);
    t_ok(strpos($src('lib/setupqa.php'), "'key' => 'contract_numbers_from'") !== false && strpos($src('lib/setupqa.php'), "'default' => 'here'") !== false,
        'Settings asks "Who gives a new contract its number?" — default: this software (nothing changes until a company chooses)');
    t_eq($before === '' ? 'here' : $before, 'here', 'ARMING · the test copy starts at the default');

    // ---------------------------------------------------------------- default = unchanged
    setting_set('contract_numbers_from', 'here');
    t_ok(!contract_numbers_external(), 'default: numbers are made here');
    $o1 = $oppIds[] = $mkOpp('Default deal');
    $r = $drive($FIN, 'opportunity-contract', 'POST', [], ['id' => $o1, 'from' => 'list', 'auto_contract' => '1']);
    $c1 = (int) $row($o1)['contract_id'];
    t_ok($c1 > 0 && trim((string) ops_val("SELECT contract_number FROM partner_contracts WHERE id=?", [$c1])) !== '',
        'default: Finance\'s one press still registers with the next automatic number (unchanged): ' . $said($r));
    $o2 = $oppIds[] = $mkOpp('Default deal two');
    $r = $drive($FIN, 'contracts-to-register', 'GET', [], [], ['name="auto_contract"', 'Generate automatically', 'Auto-generate']);
    t_ok(!empty($r['has']['name="auto_contract"']), 'default: the list\'s one-press button still sends "make the number" — unchanged');

    // ---------------------------------------------------------------- numbers come from the accounts system
    setting_set('contract_numbers_from', 'accounts');
    t_ok(contract_numbers_external(), 'chosen: "Our accounts system gives it"');
    $r = $drive($FIN, 'opportunity-contract', 'POST', [], ['id' => $o2, 'from' => 'list', 'auto_contract' => '1']);
    t_eq((int) $row($o2)['contract_id'], 0, 'a press with no number registers NOTHING, even if "make it" is sent: ' . $said($r));
    t_ok(strpos($said($r), 'accounts system') !== false, '…and says why, in plain words: ' . $said($r));
    $r = $drive($FIN, 'contracts-to-register', 'GET', [], [], ['name="auto_contract"', 'with this number', 'name="contract_number"']);
    t_ok(empty($r['has']['name="auto_contract"']) && !empty($r['has']['with this number']) && !empty($r['has']['name="contract_number"']),
        'the list asks for the number and offers no "make it" button');
    $r = $drive($FIN, 'opportunity-contract', 'POST', [], ['id' => $o2, 'from' => 'list', 'contract_number' => $U . '/BOSS/0042']);
    $c2 = (int) $row($o2)['contract_id'];
    t_eq((string) ops_val("SELECT contract_number FROM partner_contracts WHERE id=?", [$c2]), $U . '/BOSS/0042',
        'Finance types the accounts system\'s number and it is registered exactly as typed: ' . $said($r));
    t_ok(strpos($said($r), 'accounts system') === false, '…with no refusal');

    //  The other three ways in say the same.
    t_ok(preg_match("#function crm_add_group_contract.*?contract_numbers_external\(\).*?if \(\\\$no === ''\) return \['err' => contract_number_external_msg\(\)\];#s", $src('lib/crm.php')) === 1,
        'group-company contract: a blank number is refused');
    t_ok(preg_match("#'quote-contract'.*?contract_numbers_external\(\) && trim\(\(string\)\(\\\$_POST\['contract_number'\].*?crm_register_client_for_quote#s", $src('lib/crm.php')) === 1,
        'quotation contract: a blank number is refused BEFORE anything is written');
    t_ok(preg_match("#kind === 'contract'.*?contract_numbers_external\(\)\) \{\s*flash\(contract_number_external_msg\(\)#s", $src('index.php')) === 1,
        'client\'s Contract numbers tab: a blank number is refused');
    foreach (['views/ops/crm/quote_detail.php', 'views/ops/opportunity_detail.php'] as $v)
        t_ok(substr_count($src($v), 'contract_numbers_external()') >= 1, "$v hides the \"generate\" tick when the setting is on");
    t_ok(strpos($src('views/partner_contract_new.php'), 'so none is made here') !== false, 'the new-contract form says no number is made here');

    // ---------------------------------------------------------------- the reminder list
    setting_set('contract_numbers_from', 'here');
    $pdo->prepare("INSERT INTO partner_contracts (partner_id, contract_number, open_status) VALUES (?,?,'OPEN')")->execute([$cli, $U . '/REG/1']);
    $kBlank = $mkCall($U . '-BLANK');
    $kUnreg = $mkCall($U . '-UNREG', ['contract_number' => $U . '/TYPED/9']);
    $kReg   = $mkCall($U . '-REG',   ['contract_number' => $U . '/REG/1']);
    $kQuote = $mkCall($U . '-QUOTE', ['quotation_id' => 999999]);
    $kShut  = $mkCall($U . '-SHUT',  ['status' => 'CLOSED']);
    $kGone  = $mkCall($U . '-GONE',  ['status' => 'CANCELLED']);
    $codes = array_map(fn($r) => $r['call_code'], calls_awaiting_contract());
    t_ok(in_array($U . '-BLANK', $codes, true), 'listed: open work order with no contract number');
    t_ok(in_array($U . '-UNREG', $codes, true), 'listed: open work order with a number typed that is not registered');
    t_ok(!in_array($U . '-REG', $codes, true), 'not listed: its number is in the register');
    t_ok(!in_array($U . '-QUOTE', $codes, true), 'not listed: raised from a quotation (that quotation already waits in the list above)');
    t_ok(!in_array($U . '-SHUT', $codes, true) && !in_array($U . '-GONE', $codes, true), 'not listed: closed or cancelled');
    $one = array_values(array_filter(calls_awaiting_contract(), fn($r) => $r['call_code'] === $U . '-BLANK'))[0] ?? [];
    t_eq([(string)($one['client_name'] ?? ''), (string)($one['coordinator_name'] ?? '')], ['BCN Client ' . $tag, 'Chirag Bcn'], 'each row names the client and the coordinator who started it');

    $r = $drive($FIN, 'contracts-to-register', 'GET', [], [], ['Work already started without a contract number', $U . '-BLANK', $U . '/TYPED/9 — not registered', 'partner-contract-new?id=' . $cli, $U . '-REG<']);
    t_ok(($r['done'] ?? '') === 'return' && !empty($r['has']['Work already started without a contract number']) && !empty($r['has'][$U . '-BLANK']),
        'Finance sees the section on "Contracts to register": ' . $said($r));
    t_ok(!empty($r['has'][$U . '/TYPED/9 — not registered']), 'the number the coordinator typed is shown, marked "not registered"');
    t_ok(!empty($r['has']['partner-contract-new?id=' . $cli]), '"Register the contract" opens the new-contract form for that client');
    t_ok(empty($r['has'][$U . '-REG<']), 'a work order whose contract is registered is not shown');

    //  It leaves by itself once the contract is registered and the number is on the work order.
    $pdo->prepare("INSERT INTO partner_contracts (partner_id, contract_number, open_status) VALUES (?,?,'OPEN')")->execute([$cli, $U . '/TYPED/9']);
    $codes = array_map(fn($r) => $r['call_code'], calls_awaiting_contract());
    t_ok(!in_array($U . '-UNREG', $codes, true), 'once Accounts register that number, the row leaves the list by itself');

    //  Door: only those who register contracts open the list.
    $r = $drive($INS, 'contracts-to-register', 'GET');
    t_ok(($r['done'] ?? '') !== 'return' || !empty($r['flash']), 'control: an inspector is still turned away from the list');
    t_ok(strpos($src('views/ops/contracts_to_register.php'), "links_only_open('<a href=\"/call?id=") !== false,
        'the work-order link is drawn only for someone who may open it (links_only_open)');
} finally {
    setting_set('contract_numbers_from', $before === '' ? 'here' : $before);
    foreach ($calls as $id) $pdo->prepare("DELETE FROM calls WHERE id=?")->execute([$id]);
    foreach ($oppIds as $id) $pdo->prepare("DELETE FROM opportunities WHERE id=?")->execute([$id]);
    $pdo->prepare("DELETE FROM partner_contracts WHERE partner_id=?")->execute([$cli]);
    $pdo->prepare("DELETE FROM business_partners WHERE id=?")->execute([$cli]);
    $pdo->prepare("DELETE FROM users WHERE username LIKE ?")->execute([$tag . '\_%']);
    $pdo->prepare("DELETE FROM offices WHERE id=?")->execute([$off]);
}
