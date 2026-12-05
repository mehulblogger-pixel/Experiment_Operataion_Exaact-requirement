<?php
// ============================================================================
//  Owner, 5 Dec 2026 — test-book remarks DC-01, DC-05, DC-07 and the answers Q1–Q5,
//  C2, C4:
//    Q1  one "Change dates" button → drop-down Extend · Suspend · Resume · End early
//    Q2  a day not possible: "do it later" is pre-selected (the number of days stays)
//    Q3  on hold: the engineer is free; the days wait "to re-date"; Resume gives them back
//    Q4  the site-posting sections only on a resident / site posting
//    Q5  a change the other office made shows on Home until it is opened
//    C2  "never include GST in revenue"
//    C4  "Executing office can only raise invoice in case it is also contracting office"
//    DC-01 the register says how long the call is and how long it has waited, in words
// ============================================================================
t_section('Change dates (suspend a day / on hold / resume) · site-posting panel · done by the other office · GST out of revenue · who raises the invoice');
$root = dirname(__DIR__);
$src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$pdo = db(); $tag = 'cd' . getmypid(); $prevSess = $_SESSION ?? [];
$ids = ['usr' => [], 'off' => [], 'call' => [], 'job' => [], 'ins' => [], 'inv' => []];
if (function_exists('sched_migrate')) sched_migrate();
dc_migrate(); if (function_exists('books_migrate')) books_migrate(); ioc_migrate();
try {
    $mkO = function ($c) use ($pdo, &$ids, $tag) { $pdo->prepare("INSERT INTO offices (code, name, city) VALUES (?,?,?)")->execute([$c . substr($tag, -3), "$c $tag", $c]); return $ids['off'][] = (int) $pdo->lastInsertId(); };
    $AHM = $mkO('CA'); $MUM = $mkO('CM');
    $mkU = function ($n, $role, $off) use ($pdo, &$ids) { $pdo->prepare("INSERT INTO users (username, first_name, role, is_active, home_office_id) VALUES (?,?,?,1,?)")->execute([$n, $n, $role, $off]); return $ids['usr'][] = (int) $pdo->lastInsertId(); };
    $uA = $mkU("cdA_$tag", 'COORDINATOR', $AHM); $uM = $mkU("cdM_$tag", 'COORDINATOR', $MUM);
    $as = function ($uid) { $_SESSION['uid'] = $uid; current_user(true); ua(true); if (function_exists('scope_offices')) { try { scope_offices(true); } catch (Throwable $e) {} } };
    $mkI = function ($n) use ($pdo, &$ids, $MUM) { $pdo->prepare("INSERT INTO inspectors (name, emp_code, status, home_office_id, staff_kind, team_role) VALUES (?,?,?,?,?,?)")->execute([$n, 'C' . count($ids['ins']), 'ACTIVE', $MUM, 'ASSET', 'FIELD']); return $ids['ins'][] = (int) $pdo->lastInsertId(); };
    $Ravi = $mkI("Ravi $tag");
    $f = ['call_code' => "CD-$tag", 'ibo_office_id' => $AHM, 'contracting_office_id' => $AHM, 'executing_office_id' => $MUM, 'status' => 'ALLOCATED',
          'engagement_type' => 'CONTINUOUS', 'days_count' => 3, 'inspection_required_date' => '2027-03-08', 'billable_basis' => 'MANDAY', 'billable_rate' => 10000,
          'billable_qty' => 3, 'billable_value' => 30000, 'credit_type' => 'MANDAY', 'credit_rate' => 6000, 'expected_credit' => 18000, 'credit_status' => 'AGREED', 'created_at' => date('c')];
    $pdo->prepare("INSERT INTO calls (" . implode(',', array_keys($f)) . ") VALUES (" . implode(',', array_fill(0, count($f), '?')) . ")")->execute(array_values($f));
    $C = $ids['call'][] = (int) $pdo->lastInsertId();
    $mkJ = function ($code, $who = null) use ($pdo, &$ids, $C, $MUM, $AHM, $Ravi) {
        $Ravi = $who ?: $Ravi;
        $plan = sched_resolve(['engagement_type' => 'CONTINUOUS', 'days_count' => 3, 'scheduled_date' => '2027-03-08'], $MUM)['dates'];
        $pdo->prepare("INSERT INTO jobs (job_code, call_id, executing_office_id, contracting_office_id, inspector_id, engagement_type, days_count, scheduled_date, inspection_start_date, inspection_end_date, inspection_dates, closed_flag, credit_type, credit_rate, expected_credit, invoice_value, stage, created_at)
                       VALUES (?,?,?,?,?,'CONTINUOUS',3,'2027-03-08',?,?,?,0,'MANDAY',6000,18000,30000,'ALLOCATED',?)")
            ->execute([$code, $C, $MUM, $AHM, $Ravi, $plan[0], end($plan), implode(',', $plan), date('c')]);
        $id = $ids['job'][] = (int) $pdo->lastInsertId(); job_visits_sync($id, $Ravi); return $id; };
    $jb = fn($id) => ops_one("SELECT * FROM jobs WHERE id=?", [$id]);
    $days = fn($id) => array_values(array_filter(explode(',', (string) $jb($id)['inspection_dates'])));
    $as($uA);

    // ---- Q2: a day is not possible — done later (the default) -----------------------------------
    $J1 = $mkJ("CDJ1-$tag");
    t_eq($days($J1), ['2027-03-08', '2027-03-09', '2027-03-10'], 'the call: 3 days, 8 · 9 · 10 Mar 2027');
    $p = dc_suspend_post(['from' => '2027-03-09', 'to' => '2027-03-09']);
    t_eq([$p['resume'], $p['later'], $p['hold']], ['2027-03-10', '1', '0'], 'Q2 · the form: one day, "do it later" pre-selected');
    $pl = dc_suspend_plan($jb($J1), '2027-03-09', '2027-03-10', true);
    t_eq([$pl['error'], $pl['after']], ['', ['2027-03-08', '2027-03-10', '2027-03-11']], 'Q2 · the "now → after" line before saving: 8 · 10 · 11 Mar');
    t_eq(dc_suspend($jb($J1), '2027-03-09', '2027-03-10', 'Vendor not ready on 9 Mar', 0, true), '', '9 Mar suspended, to be done later');
    t_eq($days($J1), ['2027-03-08', '2027-03-10', '2027-03-11'], 'DC-01 · still 3 days — 9 Mar moved to 11 Mar (it used to drop to 2, or to none)');
    t_eq([(float) $jb($J1)['expected_credit'], dc_suspension_open($J1)], [18000.0, ''], 'the credit is unchanged (3 days) and the deputation is running, not on hold');

    // ---- … or dropped ------------------------------------------------------------------------------
    $J2 = $mkJ("CDJ2-$tag");
    t_eq(dc_suspend($jb($J2), '2027-03-09', '2027-03-10', 'Client dropped the stage inspection', 0, false), '', '9 Mar suspended and dropped');
    t_eq([$days($J2), (float) $jb($J2)['expected_credit']], [['2027-03-08', '2027-03-10'], 12000.0], '2 days left; the credit follows the days (as before)');

    // ---- Q3: on hold — the client will give the new date --------------------------------------------
    $J3 = $mkJ("CDJ3-$tag");
    t_eq(dc_suspend($jb($J3), '2027-03-09', '', 'Client will inform the new date', 0, false), '', 'on hold from 9 Mar, no new date yet');
    t_eq([$days($J3), dc_redate_count($jb($J3))], [['2027-03-08'], 2], 'DC-05 · 8 Mar stays; 2 days wait "to re-date" — never "no dates"');
    t_ok(strpos(dc_state_words($jb($J3))[0], 'On hold since') === 0 && strpos(dc_state_words($jb($J3))[0], '2 days to re-date') !== false, 'the card says "On hold since … · 2 days to re-date"');
    t_ok(isset(dc_on_hold_map()[$C]) && in_array($J3, array_column(dc_on_hold_map()[$C], 'job_id'), true), 'the Call register and the call page know it is on hold');
    t_ok(strpos(dc_suspend($jb($J3), '2027-03-10', '', 'again', 0, false), 'already on hold') !== false, 'it cannot be suspended again while on hold');
    $rp = dc_resume_plan($jb($J3), '2027-03-15');
    t_eq([$rp['error'], $rp['add']], ['', ['2027-03-15', '2027-03-16']], 'Resume · new date 15 Mar → the 2 days come back as 15 and 16 Mar');
    t_eq(dc_resume($jb($J3), '2027-03-15', 'Client confirmed 15 Mar'), '', 'the new dates are set');
    t_eq([$days($J3), dc_suspension_open($J3), (float) $jb($J3)['expected_credit']], [['2027-03-08', '2027-03-15', '2027-03-16'], '', 18000.0], 'Q3 · 3 days again, running, the credit back to 3 days');
    //  resumed inside the old plan: the planned day returns by itself, the lost one is added after the end
    $J4 = $mkJ("CDJ4-$tag", $mkI("Sunil $tag"));
    dc_suspend($jb($J4), '2027-03-09', '', 'On hold', 0, false);
    t_eq(dc_resume($jb($J4), '2027-03-10', 'Back next day'), '', 'resumed on 10 Mar');
    t_eq($days($J4), ['2027-03-08', '2027-03-10', '2027-03-11'], 'Resume on a day still inside the plan: 10 Mar returns, the lost 9 Mar becomes 11 Mar');

    //  on hold from the very first day: no day left, nothing credited, and it still says what waits
    $J7 = $mkJ("CDJ7-$tag", $mkI("Amit $tag"));
    dc_suspend($jb($J7), '2027-03-08', '', 'Client postponed before the start', 0, false);
    t_eq([$days($J7), dc_redate_count($jb($J7)), (float) $jb($J7)['expected_credit']], [[], 3, 0.0], 'on hold from day 1: 3 days to re-date, no credit until the new dates are set (it showed one day\'s credit)');
    dc_resume($jb($J7), '2027-03-22', 'New date');
    t_eq([count($days($J7)), (float) $jb($J7)['expected_credit']], [3, 18000.0], '… and the 3 days and their credit are back after Resume');

    // ---- guards ------------------------------------------------------------------------------------
    $J5 = $mkJ("CDJ5-$tag");
    t_ok(strpos(dc_suspend($jb($J5), '2027-04-01', '2027-04-02', 'x', 0, true), 'nothing to suspend') !== false, 'a day outside the deputation: nothing to suspend (it used to write a suspension anyway)');
    t_ok(dc_suspend($jb($J5), '2027-03-09', '2027-03-10', '', 0, true) !== '', 'a reason is required');
    $pdo->prepare("UPDATE job_visits SET status='DONE' WHERE job_id=? AND substr(visit_date,1,10)='2027-03-08'")->execute([$J5]);
    t_ok(strpos(dc_suspend($jb($J5), '2027-03-08', '2027-03-09', 'x', 0, true), 'already worked') !== false, 'a day already worked and closed cannot be suspended');

    // ---- Q4: the site-posting panel ------------------------------------------------------------------
    t_ok(!pdso_is_deputation($jb($J3)) && !pdso_is_deputation($jb($J2), ops_one("SELECT * FROM calls WHERE id=?", [$C])), 'Q4 · suspending an ordinary inspection no longer switches the site-posting sections on');
    t_ok(pdso_is_deputation(['job_type' => 'DEPUTATION']) && pdso_is_deputation(['job_type' => ''], ['inspection_type' => 'DEPUTATION']), 'Q4 · a resident / site posting keeps them');

    // ---- Q5: done by the other office ----------------------------------------------------------------
    $as($uM);
    $mine = array_values(array_filter(dc_done_for_me(), fn($r) => in_array((int) $r['job_id'], $ids['job'], true)));
    t_ok(count($mine) >= 5 && $mine[0]['by_office'] !== '', 'Q5 · Mumbai sees the changes Ahmedabad made on the deputations they share');
    t_ok(strpos(dc_done_card(), 'done by the other') !== false && strpos(dc_done_card(), 'CDJ') !== false, 'Q5 · as a Home card with the deputation numbers');
    $as($uA);
    t_eq(count(array_filter(dc_done_for_me(), fn($r) => in_array((int) $r['job_id'], $ids['job'], true))), 0, 'Q5 · Ahmedabad is not told about its own changes');
    $as($uM);
    dc_mark_seen($jb($J1), ops_one("SELECT * FROM calls WHERE id=?", [$C]));
    t_eq(count(array_filter(dc_done_for_me(), fn($r) => (int) $r['job_id'] === $J1)), 0, 'Q5 · opening the deputation takes its lines off the list');
    $as($uA);

    // ---- the screen ----------------------------------------------------------------------------------
    $v = $src('views/ops/_dep_changes.php');
    t_ok(strpos($v, '<details class="dc-menu">') !== false && strpos($v, "'Change dates'") !== false, 'Q1 · one "Change dates" button that opens a drop-down');
    foreach (['extend', 'suspend', 'resume', 'end'] as $k) t_ok(strpos($v, 'role="menuitem" data-dc-open="' . $k . '"') !== false, "Q1 · the drop-down has \"$k\"");
    t_ok(strpos($v, 'name="later" value="1" checked') !== false && strpos($v, 'name="hold" value="1"') !== false, 'Q2 / Q3 · Suspend asks: a day (later, pre-selected / drop) or on hold');
    t_ok(strpos($v, "'Set the new dates'") !== false && strpos($v, 'class="dc-hold"') !== false, 'DC-05 · on hold shows a banner with "Set the new dates"');
    t_ok(strpos($v, 'data-dc-prev="suspend"') !== false && strpos($v, 'data-dc-prev="resume"') !== false && strpos($src('lib/depchange.php'), "\$act === 'suspend' || \$act === 'resume'") !== false, 'Suspend and Resume show "now → after" before saving');
    $reg = $src('views/ops/calls.php');
    t_ok(strpos($reg, "not allocated' . (isset(\$L['unallocated_days'])") !== false && strpos($reg, "' · waiting '") !== false && strpos($reg, "' · ' . (int)\$L['unallocated_days'] . 'd'") === false,
         'DC-01 · the register says "Engineer not allocated · waiting N days", not "· Nd"');
    t_ok(strpos($reg, "\$srN ?> day<?= \$srN === 1 ? '' : 's' ?> · ") !== false && strpos($reg, 'to re-date — set the new dates') !== false, 'DC-01 / DC-05 · … and how long the call is; an on-hold deputation is labelled with its link');
    t_ok(strpos($src('views/ops/coord_home.php'), 'dc_done_card()') !== false && strpos($src('lib/ops.php'), 'deputation changes done by the other office') !== false, 'Q5 · on Home and in Your pending tasks');

    // ---- C2: never include GST in revenue --------------------------------------------------------------
    $J6 = $mkJ("CDJ6-$tag");
    $pdo->prepare("INSERT INTO invoices (invoice_no, office_id, invoice_date, subtotal, total, status, created_at) VALUES (?,?,?,?,?,'ISSUED',?)")->execute(["CDI-$tag", $AHM, '2027-03-12', 32000, 37760, date('c')]);
    $I = $ids['inv'][] = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO invoice_lines (invoice_id, job_id, amount, line_total) VALUES (?,?,?,?)")->execute([$I, $J6, 32000, 37760]);
    books_job_remirror($J6);
    t_eq((float) $jb($J6)['invoice_amount'], 37760.0, 'the deputation\'s payment snapshot still holds the invoice total with tax (payments are with tax)');
    $old = setting_get('revenue_reader_mode', ''); setting_set('revenue_reader_mode', 'reconciled');
    $m = job_money($jb($J6));
    t_eq([$m['billed'], $m['rev_holder'], $m['rev_executor']], [32000.0, 14000.0, 18000.0], 'C2 · revenue is before GST: 32,000 invoiced, 18,000 to Mumbai, 14,000 to Ahmedabad (it showed 37,760 and 19,760)');
    $pdo->prepare("UPDATE jobs SET invoice_amount=41000 WHERE id=?")->execute([$J6]);
    t_eq(job_money($jb($J6))['billed'], 41000.0, 'a snapshot that matches neither the books total nor its tax-inclusive total is left as it is (a real difference to look at)');
    setting_set('revenue_reader_mode', $old);

    // ---- C4: only the office that holds the contract raises the invoice ----------------------------------
    $pdo->prepare("UPDATE invoices SET status='DRAFT', office_id=?, place_of_supply='24' WHERE id=?")->execute([$MUM, $I]);
    $why = implode(' ', books_issue_missing(books_invoice($I)));
    t_ok(strpos($why, "CDJ6-$tag was contracted by") !== false && strpos($why, 'so only') !== false, 'C4 · an invoice from the executing office for another office\'s contract is refused, naming the deputation and the office');
    $pdo->prepare("UPDATE invoices SET office_id=? WHERE id=?")->execute([$AHM, $I]);
    t_ok(strpos(implode(' ', books_issue_missing(books_invoice($I))), 'was contracted by') === false, 'C4 · from the contracting office it is not');
    t_ok(strpos($src('lib/booksui.php'), "' was contracted by ') !== false;") !== false && strpos($src('views/ops/invoice_detail.php'), "empty(\$inv['office_id']) || !empty(\$c4Wrong)") !== false, 'C4 · the "Not ready to issue" box offers the branch picker, pre-set to the office that holds the contract');

    $doc = $src('../docs/03-object-lifecycles.md') . $src('../docs/02-permission-matrix.md');
    t_ok(strpos($doc, 'to re-date') !== false && strpos($doc, 'never include GST in revenue') !== false && strpos($doc, 'only the office that holds the contract raises') !== false, 'Docs and code agree');
} finally {
    foreach ($ids['inv'] as $i) { $pdo->prepare("DELETE FROM invoice_lines WHERE invoice_id=?")->execute([$i]); $pdo->prepare("DELETE FROM invoices WHERE id=?")->execute([$i]); }
    foreach ($ids['job'] as $i) { foreach (['dep_changes', 'dep_status_events', 'job_visits', 'ioc_entries'] as $t) { try { $pdo->prepare("DELETE FROM $t WHERE job_id=?")->execute([$i]); } catch (Throwable $e) {} } $pdo->prepare("DELETE FROM jobs WHERE id=?")->execute([$i]); }
    foreach ($ids['call'] as $i) $pdo->prepare("DELETE FROM calls WHERE id=?")->execute([$i]);
    foreach ($ids['ins'] as $i) $pdo->prepare("DELETE FROM inspectors WHERE id=?")->execute([$i]);
    foreach ($ids['usr'] as $i) $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$i]);
    foreach ($ids['off'] as $i) $pdo->prepare("DELETE FROM offices WHERE id=?")->execute([$i]);
    $_SESSION = $prevSess; if (function_exists('current_user')) current_user(true); if (function_exists('ua')) ua(true);
}
