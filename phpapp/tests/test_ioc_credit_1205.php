<?php
// ============================================================================
//  Owner, 5 Dec 2026 — test-book remark XC-05, answers C1–C5:
//    the inter-office credit is booked by itself when the invoice is issued (on the
//    invoice date), executing office + / issuing office −; no "credit received" tick;
//    a cancelled invoice takes it back; a posting billed month by month books invoice by
//    invoice; only a Master Admin changes a booking, with a reason; office revenue is
//    counted in the month of the invoice. And XC-07: one clickable trail
//    Closed → Invoiced → Credit → Paid.
// ============================================================================
t_section('Inter-office credit booked by itself at invoicing (XC-05, C1–C5) · the Closed → Invoiced → Credit → Paid trail');
$root = dirname(__DIR__);
$src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$pdo = db(); $tag = 'ic' . getmypid(); $prevSess = $_SESSION ?? [];
$ids = ['off' => [], 'usr' => [], 'job' => [], 'call' => [], 'inv' => []];
if (function_exists('books_migrate')) books_migrate();
if (function_exists('billunit_migrate')) billunit_migrate();
ioc_migrate(); credit_agree_migrate();
try {
    $mkO = function ($c) use ($pdo, &$ids, $tag) { $pdo->prepare("INSERT INTO offices (code, name, city) VALUES (?,?,?)")->execute([$c . substr($tag, -3), "$c $tag", $c]); return $ids['off'][] = (int) $pdo->lastInsertId(); };
    $OA = $mkO('AH'); $OB = $mkO('MU');
    $mkU = function ($n, $role, $off) use ($pdo, &$ids) { $pdo->prepare("INSERT INTO users (username, first_name, role, is_active, home_office_id) VALUES (?,?,?,1,?)")->execute([$n, $n, $role, $off]); return $ids['usr'][] = (int) $pdo->lastInsertId(); };
    $uM = $mkU("icM_$tag", 'MASTER_ADMIN', $OA); $uF = $mkU("icF_$tag", 'FINANCE', $OA);
    $as = function ($uid) { $_SESSION['uid'] = $uid; current_user(true); if (function_exists('ua')) ua(true); };
    $as($uM);
    $mkC = function ($status) use ($pdo, &$ids, $tag, $OA, $OB) {
        $pdo->prepare("INSERT INTO calls (call_code, ibo_office_id, contracting_office_id, executing_office_id, credit_status, created_at) VALUES (?,?,?,?,?,?)")
            ->execute(['ICC' . count($ids['call']) . $tag, $OA, $OA, $OB, $status, date('c')]);
        return $ids['call'][] = (int) $pdo->lastInsertId(); };
    $mkJ = function ($call, $exe, $hold, $credit, $closed, $value = 0) use ($pdo, &$ids, $tag) {
        $pdo->prepare("INSERT INTO jobs (job_code, call_id, executing_office_id, contracting_office_id, expected_credit, invoice_value, closed_flag, stage, created_at) VALUES (?,?,?,?,?,?,?,'ALLOCATED',?)")
            ->execute(['ICJ' . count($ids['job']) . $tag, $call, $exe, $hold, $credit, $value, $closed ? 1 : 0, date('c')]);
        return $ids['job'][] = (int) $pdo->lastInsertId(); };
    $mkI = function ($office, $date, $job, $amount, $status = 'ISSUED') use ($pdo, &$ids, $tag) {
        $no = 'ICI' . count($ids['inv']) . $tag;
        $pdo->prepare("INSERT INTO invoices (invoice_no, office_id, invoice_date, subtotal, total, status, created_at) VALUES (?,?,?,?,?,?,?)")->execute([$no, $office, $date, $amount, $amount * 1.18, $status, date('c')]);
        $id = $ids['inv'][] = (int) $pdo->lastInsertId();
        $pdo->prepare("INSERT INTO invoice_lines (invoice_id, job_id, amount, line_total) VALUES (?,?,?,?)")->execute([$id, $job, $amount, $amount * 1.18]);
        return $id; };
    $job = fn($id) => ops_one("SELECT * FROM jobs WHERE id=?", [$id]);
    $ent = fn($j) => ops_all("SELECT kind, amount, entry_date, from_office_id f, to_office_id t FROM ioc_entries WHERE job_id=? ORDER BY id", [$j]);

    // ---- C1 / C5: one invoice, one closed deputation --------------------------------------
    $C1 = $mkC('AGREED'); $J1 = $mkJ($C1, $OB, $OA, 30000, true, 50000);
    $I1 = $mkI($OA, '2026-11-10', $J1, 50000);
    t_eq(ioc_status($job($J1))['state'], 'wait', 'before the invoice: "Books at invoicing"');
    t_eq(ioc_book_invoice($I1), 1, 'C1 · issuing the invoice books the credit by itself');
    $e = $ent($J1);
    t_ok(count($e) === 1 && $e[0]['kind'] === 'BOOK' && (float) $e[0]['amount'] === 30000.0 && $e[0]['entry_date'] === '2026-11-10' && (int) $e[0]['f'] === $OA && (int) $e[0]['t'] === $OB,
         'C1 / C5 · ₹30,000 from the issuing office to the executing office, dated the INVOICE date');
    t_eq((int) $job($J1)['credit_received'], 1, 'C2 · the old flag is set by the booking — nobody ticks it');
    t_eq(ioc_status($job($J1))['state'], 'full', 'the deputation reads "Booked"');
    t_eq(ioc_book_invoice($I1), 0, 'booking the same invoice twice books nothing more');
    $rv = ioc_office_revenue('2026-11-01', '2026-11-30');
    t_ok((float) $rv['offices'][$OA]['m']['2026-11']['inv'] === 50000.0 && (float) $rv['offices'][$OA]['m']['2026-11']['given'] === 30000.0 && (float) $rv['offices'][$OA]['m']['2026-11']['rev'] === 20000.0,
         'C1 · issuing office: invoiced 50,000 − credit given 30,000 = revenue 20,000, in the invoice month');
    t_ok((float) $rv['offices'][$OB]['m']['2026-11']['recv'] === 30000.0 && (float) $rv['offices'][$OB]['m']['2026-11']['rev'] === 30000.0, 'C1 · executing office: revenue + 30,000 in the same month');

    // ---- C4: only a Master Admin changes it, with a reason ----------------------------------
    $as($uF);
    t_ok(strpos(ioc_adjust($J1, $I1, '', 25000, 'wrong'), 'Master Admin') !== false, 'C4 · Finance cannot change a booked credit');
    $as($uM);
    t_ok(ioc_adjust($J1, $I1, '', 25000, '') !== '', 'C4 · a Master Admin without a reason is refused');
    t_eq(ioc_adjust($J1, $I1, '', 25000, 'Agreed rate was typed wrongly'), '', 'C4 · a Master Admin with a reason changes it');
    $e = $ent($J1);
    t_ok(count($e) === 2 && $e[1]['kind'] === 'ADJUST' && (float) $e[1]['amount'] === -5000.0 && ioc_booked($J1) === 25000.0, 'C4 · as its own entry (−5,000) — the first booking is never overwritten');
    t_eq(ioc_adjust($J1, $I1, '', 30000, 'Back to the agreed figure'), '', 'C4 · and back');

    // ---- C3: a cancelled invoice takes it back --------------------------------------------
    $pdo->prepare("UPDATE invoices SET status='CANCELLED' WHERE id=?")->execute([$I1]);
    t_eq(ioc_reverse_invoice($I1, 'raised on the wrong customer'), 1, 'C3 · cancelling the invoice reverses its credit');
    t_ok(abs(ioc_booked($J1)) < 0.005 && (int) $job($J1)['credit_received'] === 0, 'C3 · nothing is left booked and the deputation is "not booked yet" again');
    $last = $ent($J1); $last = end($last);
    t_ok($last['kind'] === 'REVERSE' && $last['entry_date'] === '2026-11-10', 'C3 · the reversal sits in the same month as the booking');
    $rv = ioc_office_revenue('2026-11-01', '2026-11-30');
    t_ok(empty($rv['offices'][$OB]) || abs((float) $rv['offices'][$OB]['t']['rev']) < 0.005, 'C3 · the executing office no longer shows that revenue');
    t_eq(ioc_reverse_invoice($I1), 0, 'reversing twice reverses nothing more');

    // ---- C3: a posting billed month by month ------------------------------------------------
    $C2 = $mkC('AGREED'); $J2 = $mkJ($C2, $OB, $OA, 180000, false, 300000);
    $I2 = $mkI($OA, '2026-10-31', $J2, 150000);
    ioc_book_invoice($I2);
    t_eq(ioc_booked($J2), 90000.0, 'C3 · month 1 bills half the value → half the credit (90,000 of 1,80,000)');
    t_ok(ioc_status($job($J2))['state'] === 'part' && (int) $job($J2)['credit_received'] === 0, 'C3 · the deputation reads "Booked in part"');
    $pdo->prepare("UPDATE jobs SET closed_flag=1 WHERE id=?")->execute([$J2]);
    $I3 = $mkI($OA, '2026-11-30', $J2, 140000);
    ioc_book_invoice($I3);
    t_eq(ioc_booked($J2), 180000.0, 'C3 · the last bill of the closed posting books everything still unbooked');
    t_eq((int) $job($J2)['credit_received'], 1, 'C3 · and only then it reads "Booked"');
    $rv = ioc_office_revenue('2026-10-01', '2026-11-30');
    t_ok((float) $rv['offices'][$OB]['m']['2026-10']['recv'] === 90000.0 && (float) $rv['offices'][$OB]['m']['2026-11']['recv'] === 90000.0, 'C5 · each part counts in the month of ITS invoice');

    // ---- a credit still being agreed is not booked until agreed -------------------------------
    $C3 = $mkC('PROPOSED'); $J3 = $mkJ($C3, $OB, $OA, 12000, true, 20000);
    $I4 = $mkI($OA, '2026-11-12', $J3, 20000);
    t_ok(ioc_book_invoice($I4) === 0 && ioc_status($job($J3))['state'] === 'open', 'a credit the two offices are still agreeing is not booked');
    $pdo->prepare("UPDATE calls SET credit_status='AGREED' WHERE id=?")->execute([$C3]);
    ioc_book_for_call($C3);
    $e = $ent($J3);
    t_ok(count($e) === 1 && (float) $e[0]['amount'] === 12000.0 && $e[0]['entry_date'] === '2026-11-12', '… it books the moment they agree, on the date of the invoice already issued');
    t_ok(strpos($src('lib/settlement.php'), "ioc_book_for_call((int)\$call['id'])") !== false, '… wired into "Agree" on the call');

    // ---- nothing moves when one office does it all, or bills its own work ----------------------
    $J4 = $mkJ($C1, $OA, $OA, 9000, true, 20000); $I5 = $mkI($OA, '2026-11-13', $J4, 20000);
    t_ok(ioc_book_invoice($I5) === 0 && ioc_status($job($J4))['state'] === 'none', 'one office holds the contract and does the work: no credit, nothing booked');
    $J5 = $mkJ($C1, $OB, $OA, 9000, true, 20000); $I6 = $mkI($OB, '2026-11-14', $J5, 20000);
    t_eq(ioc_book_invoice($I6), 0, 'the executing office raised the invoice itself: nothing moves between offices');
    $I7 = $mkI($OA, '2026-11-15', $J5, 20000, 'DRAFT');
    t_ok(ioc_book_invoice($I7) === 0, 'a draft books nothing');
    $pv = array_values(array_filter(ioc_invoice_lines($I7), fn($x) => (int) $x['job']['id'] === $J5));
    t_ok($pv && (float) $pv[0]['preview'] === 9000.0, '… but its page already says what issuing it will book');

    // ---- an invoice raised outside EXAACT and recorded by hand ---------------------------------
    $J6 = $mkJ($C1, $OB, $OA, 7000, true, 15000);
    $pdo->prepare("UPDATE jobs SET invoice_raised=1, invoice_number='EXT-77', invoice_date='2026-11-20' WHERE id=?")->execute([$J6]);
    ioc_sync_hand($J6);
    $e = $ent($J6);
    t_ok(count($e) === 1 && (float) $e[0]['amount'] === 7000.0 && $e[0]['entry_date'] === '2026-11-20' && (int) $job($J6)['credit_received'] === 1, 'hand-recorded invoice: the credit books on its typed date, with no tick');
    $pdo->prepare("UPDATE jobs SET invoice_raised=0 WHERE id=?")->execute([$J6]);
    ioc_sync_hand($J6);
    t_ok(abs(ioc_booked($J6)) < 0.005 && (int) $job($J6)['credit_received'] === 0, '… and is taken back when "Invoice raised" is un-ticked');

    // ---- history is never overwritten --------------------------------------------------------
    $J7 = $mkJ($C1, $OB, $OA, 5000, true, 9000);
    $pdo->prepare("UPDATE jobs SET credit_received=1 WHERE id=?")->execute([$J7]);
    ioc_mirror($J7);
    t_eq((int) $job($J7)['credit_received'], 1, 'a deputation Finance ticked "credit received" before this rule keeps its tick');

    // ---- the trail ---------------------------------------------------------------------------
    $pdo->prepare("UPDATE invoices SET status='ISSUED' WHERE id=?")->execute([$I1]);
    $t = ioc_trail($job($J2));
    t_ok(strpos($t, 'Closed') !== false && strpos($t, 'Invoiced') !== false && strpos($t, 'Credit') !== false && strpos($t, 'Paid') !== false, 'XC-07 · the trail has Closed → Invoiced → Credit → Paid');
    t_ok(strpos($t, '/invoice?id=' . $I3) !== false && strpos($t, 'ICI') !== false, 'XC-07 · the invoice number is a link');
    $t4 = ioc_trail($job($J4));
    t_ok(strpos($t4, 'Inter-office credit booked') === false && strpos($t4, 'Paid') !== false, 'a one-office deputation has no Credit circle');

    // ---- the screens and the wiring ------------------------------------------------------------
    $books = $src('lib/books.php');
    t_ok(strpos($books, 'ioc_book_invoice((int)$invoiceId)') !== false && strpos($books, 'ioc_reverse_invoice((int)$invoiceId, $reason)') !== false, 'Issue books it and Cancel takes it back — inside the invoice actions themselves');
    $jd = $src('views/ops/job_detail.php');
    t_ok(strpos($jd, 'name="credit_received"') === false, 'C2 · the "Inter-office credit received" tick is gone from the deputation');
    t_ok(strpos($src('lib/ops.php'), "payment_received=?, payment_date=?, payment_amount=? WHERE id=?") !== false && strpos($src('lib/ops.php'), 'ioc_sync_hand((int)$job[\'id\'])') !== false,
         'C2 · saving the hand-recorded invoice no longer writes the tick; the credit follows the invoice');
    t_ok(strpos($jd, 'ioc_trail($job)') !== false && strpos($src('views/ops/call_detail.php'), "ioc_trail(\$tj, 'mtrailc')") !== false && strpos($src('views/ops/invoice_detail.php'), 'ioc_trail(') !== false,
         'XC-07 · the trail is on the deputation, the call and the invoice');
    $idv = $src('views/ops/invoice_detail.php');
    t_ok(strpos($idv, 'internal — never printed for the client') !== false && strpos($idv, 'action="/credit-adjust"') !== false && strpos($idv, 'is_master()') !== false,
         'the invoice page shows the credit, marked internal; the change form is for a Master Admin only');
    t_ok(stripos($src('views/ops/invoice_print.php'), 'ioc_') === false && stripos($src('views/ops/invoice_print.php'), 'inter-office') === false, 'the printed invoice never carries the credit');
    t_ok(strpos($src('lib/ops.php'), "case \$route === 'credit-adjust':") !== false && strpos($src('lib/ioc.php'), "ops_require(function_exists('is_master') && is_master()") !== false, 'the change route refuses everyone but a Master Admin');
    $ioc = $src('views/ops/inter_office_credit.php');
    t_ok(strpos($ioc, 'Revenue by <?= e(Tl(\'office\')) ?> — by invoice date') !== false && strpos($src('lib/settlement.php'), 'can_see_revenue()) ? ioc_office_revenue') !== false,
         'C5 · "Revenue by office — by invoice date" on the Inter-office credit page, only for someone who already sees revenue');
    t_ok(strpos($src('lib/settlement.php'), "'received' => 'Booked'") !== false && strpos($src('views/ops/_credit_dash.php'), 'Booked · invoice') !== false, 'the credit lists say Booked / Not booked yet, with the invoice it was booked on');
    t_ok(strpos($src('lib/db.php'), 'ioc_backfill_once()') !== false, 'invoices issued before this rule are booked once, on their own invoice dates');
    $doc = $src('../docs/02-permission-matrix.md') . $src('../docs/03-object-lifecycles.md');
    t_ok(strpos($doc, 'ioc_entries') !== false && strpos($doc, 'credit-adjust') !== false, 'Docs and code agree');
} finally {
    foreach ($ids['job'] as $i) { $pdo->prepare("DELETE FROM ioc_entries WHERE job_id=?")->execute([$i]); $pdo->prepare("DELETE FROM jobs WHERE id=?")->execute([$i]); }
    foreach ($ids['inv'] as $i) { $pdo->prepare("DELETE FROM invoice_lines WHERE invoice_id=?")->execute([$i]); $pdo->prepare("DELETE FROM invoices WHERE id=?")->execute([$i]); }
    foreach ($ids['call'] as $i) $pdo->prepare("DELETE FROM calls WHERE id=?")->execute([$i]);
    foreach ($ids['usr'] as $i) $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$i]);
    foreach ($ids['off'] as $i) $pdo->prepare("DELETE FROM offices WHERE id=?")->execute([$i]);
    $_SESSION = $prevSess; if (function_exists('current_user')) current_user(true); if (function_exists('ua')) ua(true);
}
