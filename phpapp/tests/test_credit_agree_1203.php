<?php
// ============================================================================
//  CR-03 (owner, 3 Dec 2026) — the inter-office credit is agreed between the two
//  offices in turn, then locked (rate locked, total follows the real days —
//  answer 1 A); reopened only by a Master Admin with a reason; the office whose
//  turn it is is reminded; one credit table per office — Running apart from
//  Completed (Received / Pending), each amount opening its calls; at invoicing
//  the invoice value, the credit and (for revenue viewers) the revenue left.
// ============================================================================
t_section('CR-03 — credit agreed in turn, locked, reopened by Master Admin; the credit table');
$root = dirname(__DIR__);
$src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$pdo = db();
$tag = 'ca' . getmypid();
$prevSess = $_SESSION ?? [];
$ids = ['usr' => [], 'off' => [], 'call' => [], 'job' => []];
if (function_exists('sched_migrate')) sched_migrate();
credit_agree_migrate();

try {
    $mkO = function ($c) use ($pdo, &$ids, $tag) { $pdo->prepare("INSERT INTO offices (code, name, city) VALUES (?,?,?)")->execute([$c . substr($tag, -3), "$c $tag", $c]); return $ids['off'][] = (int) $pdo->lastInsertId(); };
    $AHM = $mkO('KA'); $MUM = $mkO('KM'); $DEL = $mkO('KD');
    $mkU = function ($n, $role, $off) use ($pdo, &$ids) { $pdo->prepare("INSERT INTO users (username, first_name, role, is_active, home_office_id) VALUES (?,?,?,1,?)")->execute([$n, $n, $role, $off]); return $ids['usr'][] = (int) $pdo->lastInsertId(); };
    $uA = $mkU("caA_$tag", 'COORDINATOR', $AHM); $uM = $mkU("caM_$tag", 'COORDINATOR', $MUM); $uD = $mkU("caD_$tag", 'COORDINATOR', $DEL);
    $uX = $mkU("caX_$tag", 'MASTER_ADMIN', $AHM);
    $as = function ($uid) { $_SESSION['uid'] = $uid; current_user(true); ua(true); };
    $f = ['call_code' => "CA-$tag", 'ibo_office_id' => $AHM, 'contracting_office_id' => $AHM, 'executing_office_id' => $MUM, 'status' => 'FORWARDED',
          'engagement_type' => 'SINGLE', 'inspection_required_date' => '2027-03-02', 'billable_basis' => 'MANDAY', 'billable_rate' => 10500, 'billable_qty' => 1, 'billable_value' => 10500,
          'credit_type' => 'MANDAY', 'credit_rate' => 6000, 'expected_credit' => 6000, 'created_at' => date('c')];
    $pdo->prepare("INSERT INTO calls (" . implode(',', array_keys($f)) . ") VALUES (" . implode(',', array_fill(0, count($f), '?')) . ")")->execute(array_values($f));
    $C = $ids['call'][] = (int) $pdo->lastInsertId();
    $call = fn() => ops_one("SELECT * FROM calls WHERE id=?", [$C]);

    // ---- proposed → waiting for the executing office ----------------------------------------
    credit_after_call_save($C);
    t_eq([$call()['credit_status'], credit_turn_office($call())], ['PROPOSED', $MUM], 'Ahmedabad saves the call → Proposed, waiting for Mumbai');
    $as($uA); t_ok(!credit_can_act($call()) && strpos(credit_act($C, 'AGREE'), 'turn') !== false, 'Ahmedabad cannot answer its own proposal ("it is Mumbai\'s turn")');
    $as($uD); t_ok(!credit_can_act($call()), 'a third office (Delhi) never answers');

    // ---- counter, counter back, agree ------------------------------------------------------------
    $as($uM); t_ok(credit_can_act($call()), 'Mumbai sees Agree / Counter');
    t_eq(credit_act($C, 'COUNTER', 6000), 'That is the same figure — press "Agree" instead.', 'countering with the same figure is refused');
    t_eq(credit_act($C, 'COUNTER', 7000), '', 'Mumbai counters 7,000');
    t_eq([$call()['credit_status'], credit_turn_office($call()), (float) $call()['credit_offer'], (float) $call()['credit_required']], ['COUNTERED', $AHM, 7000.0, 7000.0], '→ Countered, waiting for Ahmedabad; 7,000 on the table');
    t_ok(!credit_can_act($call()), 'after countering, Mumbai waits');
    $as($uA); t_eq(count(array_filter(credit_waiting_for_me(), fn($r) => (int) $r['id'] === $C)), 1, 'Ahmedabad is reminded (pending tasks / Today\'s priorities)');
    t_eq(credit_act($C, 'COUNTER', 6500), '', 'Ahmedabad counters back 6,500');
    $as($uM); t_eq(credit_act($C, 'AGREE'), '', 'Mumbai agrees');
    $c = $call();
    t_eq([$c['credit_status'], (float) $c['credit_rate'], (float) $c['expected_credit'], credit_turn_office($c)], ['AGREED', 6500.0, 6500.0, 0], 'Agreed: 6,500 per man-day, total 6,500 × 1 day, nobody\'s turn');

    // ---- locked; deputations follow the rate × their own days -----------------------------------------
    $pdo->prepare("INSERT INTO jobs (job_code, call_id, executing_office_id, contracting_office_id, engagement_type, days_count, scheduled_date, inspection_dates, closed_flag, credit_received, expected_credit, credit_rate, created_at) VALUES (?,?,?,?,'CONTINUOUS',3,'2027-03-02','2027-03-02,2027-03-03,2027-03-04',0,0,1,1,?)")
        ->execute(["CAJ-$tag", $C, $MUM, $AHM, date('c')]);
    $J = $ids['job'][] = (int) $pdo->lastInsertId();
    credit_apply_agreed($C);
    $j = ops_one("SELECT * FROM jobs WHERE id=?", [$J]);
    t_eq([(float) $j['credit_rate'], (float) $j['expected_credit']], [6500.0, 19500.0], 'a 3-day deputation takes the agreed rate: 6,500 × 3 = 19,500 (answer 1 A)');
    $pdo->prepare("UPDATE jobs SET mandays=4 WHERE id=?")->execute([$J]); credit_apply_agreed($C);
    t_eq((float) ops_val("SELECT expected_credit FROM jobs WHERE id=?", [$J]), 26000.0, 'days increased to 4 → 26,000 (the total follows the real days)');
    $as($uA); t_eq(credit_act($C, 'COUNTER', 9000), 'The credit is already agreed and locked.', 'an agreed credit cannot be countered');
    $ops = $src('lib/ops.php');
    t_ok(strpos($ops, "if (\$call && function_exists('credit_is_agreed') && credit_is_agreed(\$call)") !== false
      && strpos($ops, "if (\$jCross && function_exists('credit_is_agreed') && credit_is_agreed(\$call) && credit_per_unit(\$call))") !== false,
         'the call save and the deputation save keep the agreed basis and rate whatever is posted');

    // ---- reopen: Master Admin only, with a reason -----------------------------------------------
    t_eq(credit_reopen($C, 'mistake'), 'Only a Master Admin can reopen an agreed credit.', 'a coordinator cannot reopen');
    $as($uX); t_eq(credit_reopen($C, '  '), 'Say why the agreed credit is reopened.', 'a Master Admin must give a reason');
    t_eq(credit_reopen($C, 'Agreed by mistake'), '', 'a Master Admin reopens with a reason');
    t_eq([$call()['credit_status'], credit_turn_office($call())], ['PROPOSED', $MUM], '→ Proposed again, Mumbai answers first');
    $h = array_column(credit_history($C), 'action');
    t_eq($h, ['CREDIT_PROPOSED', 'CREDIT_COUNTERED', 'CREDIT_COUNTERED', 'CREDIT_AGREED', 'CREDIT_REOPENED'], 'every step is in History, in order');

    // ---- the credit table -------------------------------------------------------------------------
    $pair = function () use ($AHM, $MUM) { foreach (settlement_ledger() as $p) if ((int) $p['from'] === $AHM && (int) $p['to'] === $MUM) return $p; return null; };
    $as($uA); $p = $pair();
    t_eq([$p['running'], $p['completed'], $p['received'], $p['pending']], [26000.0, 0.0, 0.0, 0.0], 'running deputation → Running only');
    $pdo->prepare("UPDATE jobs SET closed_flag=1 WHERE id=?")->execute([$J]); $p = $pair();
    t_eq([$p['running'], $p['completed'], $p['pending']], [0.0, 26000.0, 26000.0], 'closed → Completed and Pending (never in Running as well)');
    $pdo->prepare("UPDATE jobs SET credit_received=1 WHERE id=?")->execute([$J]); $p = $pair();
    t_eq([$p['completed'], $p['received'], $p['pending']], [26000.0, 26000.0, 0.0], 'Finance ticks "Credit received" → Received');
    $as($uM); t_ok($pair() !== null, 'Mumbai (receives) sees the same pair');
    $as($uD); t_ok($pair() === null, 'Delhi sees nothing of Ahmedabad ↔ Mumbai');
    $as($uA); t_eq(array_column(settlement_ledger_jobs($AHM, $MUM), 'job_code'), ["CAJ-$tag"], 'tapping an amount lists the deputation behind it');
    $v = $src('views/ops/inter_office_credit.php');
    foreach (['Inspection call' => "e(T('call'))", 'vendor / site' => "/ site</th>", 'dates' => '<th>Dates</th>', 'days' => '>Days</th>', 'agreed credit' => '>Agreed credit</th>', 'booked · invoice (owner 5 Dec 2026: it was "Received", ticked by hand)' => '<th>Booked · invoice</th>'] as $what => $needle)
        t_ok(strpos($v, $needle) !== false, "the list shows $what");

    // ---- invoicing; who sees -------------------------------------------------------------------------
    $inv = $src('views/ops/invoicing.php');
    t_ok(strpos($inv, '<th class="num">Credit to executing</th><?php if ($seeRevInv): ?><th class="num">Revenue</th>') !== false && strpos($inv, "can_see_revenue()") !== false,
         'invoicing: invoice value, credit to executing, and revenue only for revenue viewers');
    t_ok(strpos($src('views/ops/job_detail.php'), "Revenue to this <?= e(Tl('office')) ?>") !== false, 'the deputation\'s invoice panel shows invoice − credit = revenue');
    t_ok(strpos($src('lib/settlement.php'), "    return can('data.credit') || can('finance.reconcile') || is_master();") !== false && strpos($src('lib/settlement.php'), "licence_owner('calls')") !== false,
         'the credit page needs a right people already have — no new right — and the Operations licence');
    t_ok(strpos($src('../docs/03-object-lifecycles.md'), '## Inter-office credit agreement') !== false && strpos($src('../docs/02-permission-matrix.md'), 'credit_page_can()') !== false,
         'Docs and code agree (lifecycle, permission matrix)');
} finally {
    $_SESSION = $prevSess; if (function_exists('current_user')) current_user(true); if (function_exists('ua')) ua(true);
    foreach ($ids['job'] as $i) $pdo->prepare("DELETE FROM jobs WHERE id=?")->execute([$i]);
    foreach ($ids['call'] as $i) $pdo->prepare("DELETE FROM calls WHERE id=?")->execute([$i]);   // History rows stay (the audit chain is never cut)
    foreach ($ids['usr'] as $i) $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$i]);
    foreach ($ids['off'] as $i) $pdo->prepare("DELETE FROM offices WHERE id=?")->execute([$i]);
}
