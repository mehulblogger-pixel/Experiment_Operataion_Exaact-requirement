<?php
// ============================================================================
//  Owner, 29 Nov 2026 (third message):
//    G  contract signatures: a person whose role is confined to their branch
//       signs only that branch's contracts; central / all-India rights sign any
//    P  half man-day billing only when the client's order, the quotation or the
//       contract's quotation has a "Half man-day" line with its own price; full
//       man-day can still be chosen; otherwise the hours only book the day
// ============================================================================
t_section('Contract signatures by branch; half man-day from the quotation (29 Nov 2026)');
$root = dirname(__DIR__);
$src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$pdo = db(); t_as_admin();
$tag = 'zhs' . getmypid();

// ---- G · who may sign ---------------------------------------------------------------
$keys = ['contract_open_signatures', 'contract_same_person', 'contract_sig1_roles', 'contract_sig1_user', 'contract_sig2_roles', 'contract_sig2_user'];
$was = []; foreach ($keys as $k) $was[$k] = (string) setting_get($k, '');
$offs = []; $users = []; $ctrs = [];
try {
    foreach (['Ahmedabad', 'Mumbai'] as $nm) { $pdo->prepare("INSERT INTO offices (name, is_active) VALUES (?,1)")->execute(["$nm $tag"]); $offs[$nm] = (int) $pdo->lastInsertId(); }
    $mk = function ($first, $role, $off, $scope = '') use ($pdo, $tag, &$users) {
        $pdo->prepare("INSERT INTO users (username, first_name, last_name, email, role, is_active, is_superuser, home_office_id, scope_offices) VALUES (?,?,?,?,?,1,0,?,?)")
            ->execute([$tag . '_' . strtolower($first), $first, 'Zhs', '', $role, $off, $scope]);
        return $users[] = (int) $pdo->lastInsertId();
    };
    $bmA = $mk('Anil', 'BRANCH_MANAGER', $offs['Ahmedabad']);
    $bmM = $mk('Meera', 'BRANCH_MANAGER', $offs['Mumbai']);
    $bd  = $mk('Dev', 'BUSINESS_DIRECTOR', $offs['Mumbai']);
    $bmAll = $mk('Ira', 'BRANCH_MANAGER', $offs['Mumbai'], 'ALL');
    $U = fn($id) => ops_one("SELECT * FROM users WHERE id=?", [$id]);
    setting_set('contract_open_signatures', '2'); setting_set('contract_same_person', '');
    setting_set('contract_sig1_roles', 'BRANCH_MANAGER'); setting_set('contract_sig1_user', '');
    setting_set('contract_sig2_roles', 'BRANCH_MANAGER,BUSINESS_DIRECTOR'); setting_set('contract_sig2_user', '');
    $rule = contract_open_rule();
    $cA = ['id' => 0, 'branch_id' => $offs['Ahmedabad']];
    t_ok(contract_sig_user_holds(2, $U($bmA), $rule, $cA), 'G · the Ahmedabad Branch Manager gives the final approval of an Ahmedabad contract');
    t_ok(!contract_sig_user_holds(2, $U($bmM), $rule, $cA), 'G · the Mumbai Branch Manager does not (branch role → own branch only)');
    t_ok(!contract_sig_user_holds(1, $U($bmM), $rule, $cA), 'G · … nor the first signature');
    t_ok(contract_sig_user_holds(2, $U($bd), $rule, $cA), 'G · the Business Director (central, all offices) can');
    t_ok(contract_sig_user_holds(2, $U($bmAll), $rule, $cA), 'G · a Branch Manager given all-India rights (offices: all) can');
    t_ok(contract_sig_user_holds(2, $U($bmM), $rule, ['branch_id' => 0]), 'G · a contract with no branch recorded is not limited (as before)');
    t_ok(contract_sig_user_holds(2, $U($bmM), $rule), 'G · without a contract the question is only "is this person a signer" (menus) — unchanged');
    $ppl = array_map(fn($u) => (int) $u['id'], contract_sig_people(2, $cA, 0, $rule));
    t_ok(in_array($bmA, $ppl, true) && in_array($bd, $ppl, true) && !in_array($bmM, $ppl, true),
         'G · "waiting for …" names only people who can actually sign this contract');
    $_SESSION['uid'] = $bmM; unset($_SESSION['uid_ws']); current_user(true); ua(true);
    t_ok(strpos(contract_sig_refusal($cA, 'the final approval for opening a contract'), 'Your role covers your own branch only') !== false,
         'G · the Mumbai manager pressing Approve is told why, in words');
    $c = $src('lib/contracts.php');
    t_ok(strpos($c, "ops_require(can_approve_contract_open(\$c), contract_sig_refusal(\$c, 'the final approval for opening a contract'));") !== false
      && strpos($c, "ops_require(can_endorse_contract_open(\$c), contract_sig_refusal(\$c, 'the first signature on an amendment'));") !== false,
         'G · the sign doors (opening and amendment) check the contract\'s branch on the server');
} finally {
    t_as_admin();
    foreach ($was as $k => $v) setting_set($k, $v);
    foreach ($users as $id) $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$id]);
    foreach ($offs as $id) $pdo->prepare("DELETE FROM offices WHERE id=?")->execute([$id]);
}

// ---- P · half man-day price -------------------------------------------------------------
t_eq(CHARGE_UNITS['HALF_MANDAY'] ?? '', 'Half man-day', 'P · "Half man-day" is a unit on quotation, contract and order lines');
t_eq(PO_ITEM_TYPES['HALF_MANDAY'] ?? '', 'Half man-day', 'P · … and on a client\'s purchase order line');
$q1 = $q2 = $po = $pc = 0;
try {
    $pdo->prepare("INSERT INTO quotations (quote_no, rev, is_current) VALUES (?,0,1)")->execute(["Q-$tag-1"]); $q1 = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO quote_lines (quote_id,line_no,service_type,qty,unit,rate,amount) VALUES (?,0,'STAGE',10,'MANDAY',8000,80000)")->execute([$q1]);
    $pdo->prepare("INSERT INTO quote_lines (quote_id,line_no,service_type,qty,unit,rate,amount) VALUES (?,1,'STAGE',4,'HALF_MANDAY',4500,18000)")->execute([$q1]);
    $pdo->prepare("INSERT INTO quotations (quote_no, rev, is_current) VALUES (?,0,1)")->execute(["Q-$tag-2"]); $q2 = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO quote_lines (quote_id,line_no,service_type,qty,unit,rate,amount) VALUES (?,0,'STAGE',10,'MANDAY',8000,80000)")->execute([$q2]);
    $p = call_half_day_price(['quotation_id' => $q1]);
    t_eq([(float) ($p['rate'] ?? 0), strpos((string) ($p['from'] ?? ''), "Q-$tag-1 (line 2)") !== false], [4500.0, true], 'P · quotation with a Half man-day line → its own price ₹4,500, and where it came from');
    t_eq(call_half_day_price(['quotation_id' => $q2]), null, 'P · quotation with only a man-day line → no half man-day');
    t_eq(call_half_day_price(['billable_rate' => 8000]), null, 'P · a call with no quotation, contract or order → no half man-day');
    $pdo->prepare("INSERT INTO partner_purchase_orders (partner_id, po_number) VALUES (0, ?)")->execute(["PO-$tag"]); $po = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO po_line_items (purchase_order_id, description, item_type, quantity, rate) VALUES (?,'Half day visits','HALF_MANDAY',5,4200)")->execute([$po]);
    $p = call_half_day_price(['quotation_id' => $q1, 'po_id' => $po]);
    t_eq([(float) ($p['rate'] ?? 0), strpos((string) ($p['from'] ?? ''), "client order PO-$tag") !== false], [4200.0, true], 'P · the client\'s order line comes first (its own price)');
    $pdo->prepare("INSERT INTO partner_contracts (partner_id, contract_number, quotation_id) VALUES (0, ?, ?)")->execute(["CT-$tag", $q1]); $pc = (int) $pdo->lastInsertId();
    $p = call_half_day_price(['contract_number' => "CT-$tag"]);
    t_eq([(float) ($p['rate'] ?? 0), strpos((string) ($p['from'] ?? ''), "contract CT-$tag") !== false], [4500.0, true], 'P · a call under a contract takes the half price of the quotation the contract was made from');
} finally {
    foreach ([$q1, $q2] as $q) if ($q) { $pdo->prepare("DELETE FROM quote_lines WHERE quote_id=?")->execute([$q]); $pdo->prepare("DELETE FROM quotations WHERE id=?")->execute([$q]); }
    if ($po) { $pdo->prepare("DELETE FROM po_line_items WHERE purchase_order_id=?")->execute([$po]); $pdo->prepare("DELETE FROM partner_purchase_orders WHERE id=?")->execute([$po]); }
    if ($pc) $pdo->prepare("DELETE FROM partner_contracts WHERE id=?")->execute([$pc]);
}
t_eq([job_half_day_rate(['day_unit' => 'HALF', 'half_day_rate' => 4500]), job_half_day_rate(['day_unit' => 'FULL', 'half_day_rate' => 4500])], [4500.0, 0.0],
     'P · the price kept on a half man-day deputation; a full day uses the day rate');
$ops = $src('lib/ops.php');
t_ok(strpos($ops, "\$halfP = function_exists('call_half_day_price') ? call_half_day_price(\$call) : null;") !== false
  && strpos($ops, "Half man-day can be billed only when the ") !== false, 'P · saving a half man-day without a half price is refused, with the way forward');
//  Owner, 4 Dec 2026: the half days are counted at their night / Sunday / holiday multipliers ($mdW = the
//  plain half days when none is special).
t_ok(strpos($ops, "\$b['invoice_value'] = round((float)\$halfP['rate'] * (\$mdW / 0.5), 2);") !== false
  && strpos($ops, "\$mdW  = (!\$mdTyped && \$spCl && \$jdates) ? sp_weighted_days(\$jdates, \$b['shift'] ?? '', \$spOff, \$spCl, \$spF) : \$mdQty;") !== false, 'P · the deputation value is half days × the half price');
t_ok(strpos($ops, "ensure_column('jobs', 'half_day_rate'") !== false, 'P · the half price is kept on the deputation (a later quotation change never rewrites it)');
$jf = $src('views/ops/job_form.php');
t_ok(strpos($jf, "if (\$hp || \$curDu === 'HALF'):") !== false && strpos($jf, 'The hours only book the') !== false,
     'P · the allocation form offers Half man-day only when priced; otherwise "Full man-day" with a note');
$bu = $src('lib/billunits.php');
t_ok(strpos($bu, "['qty' => 1, 'unit' => 'half man-day', 'rate' => \$hr, 'amount' => \$hr, 'calc_rule' => '1 half man-day × half man-day price']") !== false,
     'P · each half day is billed as "1 half man-day × its price"');
t_ok(strpos($bu, "(float)\$u['qty'] * ((\$u['unit'] ?? '') === 'half man-day' ? 0.5 : 1)") !== false, 'P · … and counts as 0.5 man-day in the totals');
$doc = (string) file_get_contents(dirname($root) . '/docs/02-permission-matrix.md');
t_ok(strpos($doc, '19ab10.') !== false, 'docs/02 records both rules');
if (function_exists('t_as_nobody')) t_as_nobody();
