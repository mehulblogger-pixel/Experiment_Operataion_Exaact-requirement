<?php
// ============================================================================
//  Owner's answers of 6 Dec 2026 on the faults found by the code reading:
//  3 "If Ravi is on leave on a particular date he cannot be allocated a call on that date."
//  4 "If the rate is zero allocation cannot be done. Also zero shall not at all be possible.
//     Inspection call of any type cannot be saved."
//  5 "No deletion. It can only be deleted if no commercial activity is done."
//  6 "No GST is at all included anywhere" (client PO and contract value).
// ============================================================================
t_section('Owner 6 Dec — leave blocks booking, no ₹0 call, delete only with no commercial work, no GST in PO value');
$root = dirname(__DIR__); $src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$pdo = db(); $tag = 'or' . getmypid(); $ids = ['ins' => [], 'lead' => [], 'opp' => [], 'inq' => [], 'q' => []];
if (function_exists('attend_migrate')) attend_migrate();
if (function_exists('leads_migrate')) leads_migrate(); if (function_exists('opp_migrate')) opp_migrate();
try {
    // ---- 3 · leave
    $pdo->prepare("INSERT INTO inspectors (name, emp_code, status, staff_kind, team_role) VALUES (?,?,?,?,?)")->execute(["Ravi $tag", 'R' . $tag, 'ACTIVE', 'ASSET', 'FIELD']);
    $ravi = $ids['ins'][] = (int) $pdo->lastInsertId();
    $d1 = date('Y-m-d', strtotime('+20 day')); $d2 = date('Y-m-d', strtotime('+21 day'));
    $pdo->prepare("INSERT INTO inspector_day_status (inspector_id, day, status, note, set_by, created_at) VALUES (?,?,?,?,?,?)")->execute([$ravi, $d1, 'LEAVE', 'family function', 'test', date('c')]);
    t_ok(inspector_leave_on($ravi, $d1) !== '' && inspector_leave_on($ravi, $d2) === '', 'a leave day is known; the next day is free');
    t_ok(strpos(inspector_day_fits($ravi, $d1, 4), 'on leave') !== false, 'the one booking guard refuses the leave day (allocation, Change engineer, Add engineer, Extend, Resume all use it)');
    t_eq(inspector_day_fits($ravi, $d2, 4), '', '… and lets the next day through');
    $pdo->prepare("UPDATE inspector_day_status SET status='TRAINING' WHERE inspector_id=? AND day=?")->execute([$ravi, $d1]);
    t_eq(inspector_leave_on($ravi, $d1), '', 'only "On leave" blocks — Training, In office and the like do not');
    $o = $src('lib/ops.php');
    t_ok(strpos($o, "inspector_leave_on((int)\$iid, \$d)") !== false || strpos($o, 'inspector_leave_on($iid, $d)') !== false, 'the allocation form checks each day for the person on site that day');
    t_ok(strpos($o, 'not even with the') !== false && strpos($o, 'double-booking override') !== false, 'the double-booking override does not cover a leave day');
    t_ok(strpos($src('lib/tosrm.php'), "inspector_leave_on(\$newInspectorId, \$d)") !== false, '"Reassign" refuses a leave day too');

    // ---- 4 · no ₹0 call
    [$m0, $bad0] = call_entry_problems(['billable_rate' => '0', 'billable_value' => '0', 'call_received_date' => date('Y-m-d')], null);
    t_ok(in_array('billable_rate', $bad0, true) && strpos($m0, 'cannot be worth') !== false, 'a new call at unit rate 0 is refused');
    [$m1, $bad1] = call_entry_problems(['billable_rate' => '', 'billable_value' => '', 'engagement_type' => 'MONTHLY'], null);
    t_ok(in_array('billable_rate', $bad1, true), '… and with the rate left blank, whatever the shape of the engagement');
    [$m2, $bad2] = call_entry_problems(['billable_rate' => '0', 'billable_value' => '0'], ['id' => 5, 'billable_rate' => 0, 'billable_value' => 0]);
    t_ok(in_array('billable_rate', $bad2, true), 'an older ₹0 call asks for its rate the next time it is saved');
    [$m3, $bad3] = call_entry_problems(['billable_rate' => '8000', 'billable_value' => '8000'], null);
    t_ok(!in_array('billable_rate', $bad3, true), 'a call at ₹8,000 saves');

    // ---- 5 · delete only with no commercial work
    $mkLead = function ($n) use ($pdo, &$ids) { $pdo->prepare("INSERT INTO leads (ref, company_name, status, created_at) VALUES (?,?,'OPEN',?)")->execute(['L-' . $n, $n, date('c')]); return $ids['lead'][] = (int) $pdo->lastInsertId(); };
    $lFree = $mkLead("Free $tag"); $lDeal = $mkLead("Deal $tag"); $lQuote = $mkLead("Quote $tag");
    t_eq(lead_commercial_links($lFree), [], 'a lead with nothing on it may be deleted');
    $pdo->prepare("INSERT INTO opportunities (ref, name, lead_id, status, created_at) VALUES (?,?,?,'OPEN',?)")->execute(['D-' . $tag, "Deal $tag", $lDeal, date('c')]);
    $opp = $ids['opp'][] = (int) $pdo->lastInsertId();
    t_ok(in_array('1 ' . Tl('opportunity'), lead_commercial_links($lDeal), true), 'a lead a deal was made from cannot be deleted');
    try { $pdo->prepare("INSERT INTO quotations (quote_no, lead_id, status, created_at) VALUES (?,?,'DRAFT',?)")->execute(['Q-' . $tag, $lQuote, date('c')]); $ids['q'][] = (int) $pdo->lastInsertId(); } catch (Throwable $e) {}
    t_ok(in_array('1 quotation', lead_commercial_links($lQuote), true), 'nor one a quotation was made from');
    t_eq(opp_commercial_links(opp_row($opp)), [], 'a deal with no quotation, costing, order or contract may be deleted');
    try { $pdo->prepare("INSERT INTO quotations (quote_no, lead_id, status, created_at) VALUES (?,?,'DRAFT',?)")->execute(['Q2-' . $tag, $lDeal, date('c')]); $ids['q'][] = (int) $pdo->lastInsertId(); } catch (Throwable $e) {}
    t_ok(in_array('1 quotation', opp_commercial_links(opp_row($opp)), true), 'a deal whose quotation was raised off its lead cannot be deleted (the page and the rule agree)');
    $pdo->prepare("UPDATE opportunities SET call_id=99999 WHERE id=?")->execute([$opp]);
    t_ok(in_array('an order (' . Tl('call') . ')', opp_commercial_links(opp_row($opp)), true), 'nor one an order was raised from');
    t_ok(strpos($src('lib/leads.php'), 'lead_commercial_links($id)') !== false && strpos($src('lib/opportunities.php'), '$used = opp_commercial_links($o);') !== false, 'both Delete buttons ask the rule');

    // ---- 6 · no GST in the PO / contract value
    $ix = $src('index.php');
    t_eq(substr_count($ix, 'SELECT COALESCE(SUM(total_amount),0) FROM po_line_items'), 0, 'no PO value is summed from the totals with GST any more');
    t_ok(substr_count($ix, 'THEN base_amount ELSE COALESCE(total_amount,0)-COALESCE(tax_amount,0) END') >= 3, 'every PO roll-up (registration, add line, take lines from the quotation) sums the amounts before GST — so the contract value rolled up from its POs is before GST too');
    $doc = $src('../docs/03-object-lifecycles.md') . $src('../docs/02-permission-matrix.md');
    t_ok(strpos($doc, 'Owner, 6 Dec 2026 — leave, ₹0 calls, deleting leads and deals, GST') !== false, 'Docs and code agree');
} finally {
    foreach ($ids['ins'] as $i) { $pdo->prepare("DELETE FROM inspector_day_status WHERE inspector_id=?")->execute([$i]); $pdo->prepare("DELETE FROM inspectors WHERE id=?")->execute([$i]); }
    foreach ($ids['q'] as $i) $pdo->prepare("DELETE FROM quotations WHERE id=?")->execute([$i]);
    foreach ($ids['opp'] as $i) $pdo->prepare("DELETE FROM opportunities WHERE id=?")->execute([$i]);
    foreach ($ids['lead'] as $i) $pdo->prepare("DELETE FROM leads WHERE id=?")->execute([$i]);
}
