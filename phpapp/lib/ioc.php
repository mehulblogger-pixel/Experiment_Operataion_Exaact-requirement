<?php
// ============================================================================
//  Inter-office credit, booked by itself when the invoice is issued.
//
//  Owner, 5 Dec 2026 (test-book remark XC-05, answers C1–C5):
//    "when Invoice is raised it will show that against this client or inspection
//     call this much credit is to be given to the executing office. It must be shown
//     as revenue to the executing office … while that amount will be reduced in
//     revenue of the contracting office. This process shall be very automatic, very
//     minimal chances to adjust or alter it."
//    C1 Yes — "debit the revenue of Invoice Issuing office and increase revenue of
//             the Executing office".
//    C2 Yes — the manual "credit received" tick goes away.
//    C3 Yes — a cancelled invoice reverses it; a posting billed month by month books
//             its credit invoice by invoice.
//    C4 Yes — after booking only a Master Admin changes it, with a reason.
//    C5     — "On date of Invoicing".
//
//  REUSE GATE. What existed: the agreed credit on the deputation (jobs.expected_credit,
//  agreed in turn and locked — lib/settlement.php) and one yes/no flag,
//  jobs.credit_received, ticked by hand. Why that could not be extended: a flag cannot
//  say WHEN the credit was booked, against WHICH invoice, how much of a month-by-month
//  posting is booked so far, that a cancelled invoice took it back, or who adjusted it
//  and why. The exact gap: a dated entry per invoice and deputation. What is added: ONE
//  table (ioc_entries), written only by issuing / cancelling an invoice and by a Master
//  Admin's adjustment. No new status, no new right, no new screen. jobs.credit_received
//  stays as the mirror every existing list already reads (1 = booked in full).
//
//  Nothing here changes what a client is billed. The credit is internal: it is never
//  printed on an invoice.
// ============================================================================

function ioc_migrate() {
    static $doneAt = -1; if ($doneAt === db_epoch()) return; $doneAt = db_epoch();
    $pk = function_exists('pk_clause') ? pk_clause() : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    db()->exec("CREATE TABLE IF NOT EXISTS ioc_entries (
        id $pk, job_id INT DEFAULT 0, call_id INT DEFAULT 0,
        invoice_id INT DEFAULT 0, invoice_no VARCHAR(40) DEFAULT '',
        from_office_id INT DEFAULT 0, to_office_id INT DEFAULT 0,
        kind VARCHAR(10) DEFAULT 'BOOK', amount DECIMAL(16,2) DEFAULT 0,
        entry_date VARCHAR(20) DEFAULT '', reason VARCHAR(400) DEFAULT '',
        reverses_id INT DEFAULT 0, created_by VARCHAR(150) DEFAULT '', created_at VARCHAR(30) DEFAULT '')");
    try { db()->exec("CREATE INDEX ix_ioc_job ON ioc_entries (job_id)"); } catch (Throwable $e) {}
    try { db()->exec("CREATE INDEX ix_ioc_inv ON ioc_entries (invoice_id)"); } catch (Throwable $e) {}
    try { db()->exec("CREATE INDEX ix_ioc_date ON ioc_entries (entry_date)"); } catch (Throwable $e) {}
}
const IOC_KINDS = ['BOOK' => 'Booked', 'REVERSE' => 'Reversed', 'ADJUST' => 'Adjusted'];

function ioc_who() { return function_exists('user_name') && function_exists('current_user') && current_user() ? (string)user_name(current_user()) : 'system'; }
function ioc_tol() { return function_exists('revrecon_tolerance') ? (float)revrecon_tolerance() : 1.0; }
function ioc_office($id) { return $id ? (string)(ops_val("SELECT name FROM offices WHERE id=?", [(int)$id]) ?: 'Office #' . (int)$id) : ''; }

//  The two offices and the agreed credit of a deputation — the SAME rule as job_money():
//  null when one office does it all or no credit is on it.
function ioc_job_sides($job) {
    if (!$job) return null;
    $m = job_money($job);
    if (empty($m['cross']) || (float)$m['credit'] <= 0) return null;
    return ['hold' => (int)$m['contracting_office_id'], 'exe' => (int)$m['executing_office_id'], 'credit' => round((float)$m['credit'], 2)];
}
//  Still being agreed between the two offices? (Proposed / countered — CR-03.) A call from
//  before that rule carries no status and its typed credit stands.
function ioc_credit_open($job) {
    $st = strtoupper(trim((string)ops_val("SELECT credit_status FROM calls WHERE id=?", [(int)($job['call_id'] ?? 0)])));
    return $st !== '' && $st !== 'AGREED';
}
function ioc_entries_for_job($jobId) { ioc_migrate(); return ops_all("SELECT * FROM ioc_entries WHERE job_id=? ORDER BY id", [(int)$jobId]) ?: []; }
function ioc_entries_for_invoice($invoiceId) { ioc_migrate(); return ops_all("SELECT * FROM ioc_entries WHERE invoice_id=? ORDER BY id", [(int)$invoiceId]) ?: []; }
function ioc_booked($jobId) { ioc_migrate(); return round((float)ops_val("SELECT COALESCE(SUM(amount),0) FROM ioc_entries WHERE job_id=?", [(int)$jobId]), 2); }
function ioc_booked_on($jobId, $invoiceId, $invoiceNo = '') {
    ioc_migrate();
    if ($invoiceId) return round((float)ops_val("SELECT COALESCE(SUM(amount),0) FROM ioc_entries WHERE job_id=? AND invoice_id=?", [(int)$jobId, (int)$invoiceId]), 2);
    return round((float)ops_val("SELECT COALESCE(SUM(amount),0) FROM ioc_entries WHERE job_id=? AND invoice_id=0 AND invoice_no=?", [(int)$jobId, (string)$invoiceNo]), 2);
}

//  The mirror every existing list reads: 1 once the whole agreed credit is booked.
//  Touched only for a deputation that HAS entries — an older hand tick is left as it is.
function ioc_mirror($jobId) {
    $job = ops_one("SELECT * FROM jobs WHERE id=?", [(int)$jobId]); if (!$job) return;
    if (!(int)ops_val("SELECT COUNT(*) FROM ioc_entries WHERE job_id=?", [(int)$jobId])) return;
    $s = ioc_job_sides($job); $booked = ioc_booked($jobId);
    $full = $s && $booked > 0 && $booked >= $s['credit'] - ioc_tol();
    db()->prepare("UPDATE jobs SET credit_received=? WHERE id=?")->execute([$full ? 1 : 0, (int)$jobId]);
}
function ioc_insert(array $r) {
    ioc_migrate();
    db()->prepare("INSERT INTO ioc_entries (job_id,call_id,invoice_id,invoice_no,from_office_id,to_office_id,kind,amount,entry_date,reason,reverses_id,created_by,created_at)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)")
        ->execute([(int)$r['job_id'], (int)($r['call_id'] ?? 0), (int)($r['invoice_id'] ?? 0), (string)($r['invoice_no'] ?? ''), (int)$r['from'], (int)$r['to'],
                   (string)$r['kind'], round((float)$r['amount'], 2), substr((string)$r['date'], 0, 10), mb_substr((string)($r['reason'] ?? ''), 0, 400),
                   (int)($r['reverses_id'] ?? 0), ioc_who(), date('c')]);
    $id = (int)db()->lastInsertId();
    if (function_exists('idems_log')) { try { idems_log('job', (int)$r['job_id'], 'CREDIT_' . $r['kind'], ['field' => 'inter-office credit',
        'new' => (function_exists('fmoney') ? fmoney($r['amount']) : $r['amount']) . ' · ' . ioc_office($r['from']) . ' → ' . ioc_office($r['to']) . ((string)($r['invoice_no'] ?? '') !== '' ? ' · invoice ' . $r['invoice_no'] : ''),
        'reason' => (string)($r['reason'] ?? '')]); } catch (Throwable $e) {} }
    ioc_mirror((int)$r['job_id']);
    return $id;
}

//  Is this deputation now billed in full? Closed, and no billing unit of it still waits
//  to be invoiced. (A posting billed month by month is "in full" only with its last bill.)
function ioc_job_billed_in_full($job) {
    if (empty($job['closed_flag'])) return false;
    try {
        $open = (int)ops_val("SELECT COUNT(*) FROM billable_events WHERE (COALESCE(job_id,0)=? OR (source_module='job' AND source_id=?)) AND status IN ('PENDING','APPROVED')", [(int)$job['id'], (int)$job['id']]);
    } catch (Throwable $e) { $open = 0; }
    return $open === 0;
}
//  How much of a deputation's credit one invoice books.
//    · the deputation is billed in full by now  → everything not booked yet;
//    · a bill in between (month by month)       → the same share of the credit as this
//      bill is of the deputation's agreed client value;
//    · no agreed client value on record         → everything not booked yet.
//  Never more than what is still unbooked.
function ioc_amount_for($job, $billedHere) {
    $s = ioc_job_sides($job); if (!$s) return 0.0;
    $left = round($s['credit'] - ioc_booked((int)$job['id']), 2);
    if ($left <= 0) return 0.0;
    if (ioc_job_billed_in_full($job)) return $left;
    $agreed = (float)($job['invoice_value'] ?? 0);
    if ($agreed <= 0 || $billedHere <= 0) return $left;
    return min($left, round($s['credit'] * min(1.0, $billedHere / $agreed), 2));
}

//  ---- C1 / C3: the invoice is issued ------------------------------------------------
//  One BOOK entry per cross-office deputation on the invoice, dated the invoice date.
//  The giving office is the one that issued the invoice (C1); when the executing office
//  issued it itself nothing moves between offices, so nothing is booked. A credit the
//  two offices are still agreeing is not booked — it books when they agree.
function ioc_book_invoice($invoiceId) {
    ioc_migrate();
    $inv = function_exists('books_invoice') ? books_invoice($invoiceId) : null;
    if (!$inv || in_array($inv['status'], ['DRAFT', 'CANCELLED'], true)) return 0;
    $n = 0;
    $rows = ops_all("SELECT job_id, COALESCE(SUM(amount),0) amt FROM invoice_lines WHERE invoice_id=? AND COALESCE(job_id,0)>0 GROUP BY job_id", [(int)$invoiceId]) ?: [];
    foreach ($rows as $r) {
        //  OA-05: a man-month credit is brought in line with the attendance before it is booked.
        if (function_exists('credit_attendance_refresh')) { try { credit_attendance_refresh((int)$r['job_id']); } catch (Throwable $e) {} }
        $job = ops_one("SELECT * FROM jobs WHERE id=?", [(int)$r['job_id']]); $s = ioc_job_sides($job);
        if (!$s) continue;
        if (abs(ioc_booked_on((int)$job['id'], (int)$invoiceId)) > 0.004) continue;          // booked already for this invoice
        if (ioc_credit_open($job)) continue;                                                // still being agreed
        $from = (int)($inv['office_id'] ?: $s['hold']);
        if ($from === $s['exe']) continue;                                                  // the executing office billed it itself
        $amt = ioc_amount_for($job, (float)$r['amt']);
        if ($amt <= 0) continue;
        ioc_insert(['job_id' => $job['id'], 'call_id' => $job['call_id'], 'invoice_id' => $invoiceId, 'invoice_no' => $inv['invoice_no'],
                    'from' => $from, 'to' => $s['exe'], 'kind' => 'BOOK', 'amount' => $amt, 'date' => $inv['invoice_date'] ?: date('Y-m-d'),
                    'reason' => 'Booked when invoice ' . $inv['invoice_no'] . ' was issued']);
        $n++;
    }
    return $n;
}
//  The invoice is cancelled: whatever it booked is taken back, in the same month.
function ioc_reverse_invoice($invoiceId, $why = '') {
    ioc_migrate();
    $by = [];
    foreach (ioc_entries_for_invoice($invoiceId) as $e) {
        $k = $e['job_id'] . '>' . $e['from_office_id'] . '>' . $e['to_office_id'];
        $by[$k] = $by[$k] ?? ['e' => $e, 'sum' => 0.0];
        $by[$k]['sum'] += (float)$e['amount'];
    }
    $n = 0;
    foreach ($by as $x) {
        if (abs($x['sum']) < 0.005) continue;
        $e = $x['e'];
        ioc_insert(['job_id' => $e['job_id'], 'call_id' => $e['call_id'], 'invoice_id' => $invoiceId, 'invoice_no' => $e['invoice_no'],
                    'from' => $e['from_office_id'], 'to' => $e['to_office_id'], 'kind' => 'REVERSE', 'amount' => -round($x['sum'], 2), 'date' => $e['entry_date'],
                    'reason' => 'Invoice cancelled' . (trim((string)$why) !== '' ? ': ' . trim((string)$why) : ''), 'reverses_id' => $e['id']]);
        $n++;
    }
    return $n;
}
//  The two offices agreed a credit after the invoice went out: book it now, against the
//  invoices already issued (each on its own invoice date).
function ioc_book_for_call($callId) {
    ioc_migrate();
    foreach (ops_all("SELECT id FROM jobs WHERE call_id=?", [(int)$callId]) ?: [] as $j) ioc_book_for_job((int)$j['id']);
}
function ioc_book_for_job($jobId) {
    $ids = [];
    try { $ids = ops_all("SELECT DISTINCT i.id FROM invoices i JOIN invoice_lines l ON l.invoice_id=i.id WHERE l.job_id=? AND i.status NOT IN ('DRAFT','CANCELLED') ORDER BY i.id", [(int)$jobId]) ?: []; } catch (Throwable $e) {}
    foreach ($ids as $r) ioc_book_invoice((int)$r['id']);
    if (!$ids) ioc_sync_hand((int)$jobId);
}
//  An invoice raised outside EXAACT and recorded by hand on the deputation (no Money
//  module): the credit follows that record the same way — booked on the typed invoice
//  date when "Invoice raised" is ticked, taken back when the tick is removed.
function ioc_sync_hand($jobId) {
    ioc_migrate();
    $job = ops_one("SELECT * FROM jobs WHERE id=?", [(int)$jobId]); if (!$job) return;
    $hasReal = 0;
    try { $hasReal = (int)ops_val("SELECT COUNT(*) FROM invoice_lines l JOIN invoices i ON i.id=l.invoice_id WHERE l.job_id=? AND i.status<>'CANCELLED'", [(int)$jobId]); } catch (Throwable $e) {}
    if ($hasReal) return;                                                                   // the real invoice decides
    $handBooked = round((float)ops_val("SELECT COALESCE(SUM(amount),0) FROM ioc_entries WHERE job_id=? AND invoice_id=0 AND kind<>'ADJUST'", [(int)$jobId]), 2);
    $s = ioc_job_sides($job);
    if (!empty($job['invoice_raised']) && $s && !ioc_credit_open($job)) {
        if ($handBooked > 0.004) return;
        $left = round($s['credit'] - ioc_booked((int)$jobId), 2); if ($left <= 0) return;
        $no = trim((string)($job['invoice_number'] ?? ''));
        ioc_insert(['job_id' => $jobId, 'call_id' => $job['call_id'], 'invoice_id' => 0, 'invoice_no' => $no, 'from' => $s['hold'], 'to' => $s['exe'], 'kind' => 'BOOK',
                    'amount' => $left, 'date' => substr((string)($job['invoice_date'] ?? ''), 0, 10) ?: date('Y-m-d'),
                    'reason' => 'Booked when the invoice' . ($no !== '' ? ' ' . $no : '') . ' was recorded by hand']);
    } elseif (empty($job['invoice_raised']) && $handBooked > 0.004) {
        $e = ops_one("SELECT * FROM ioc_entries WHERE job_id=? AND invoice_id=0 AND kind='BOOK' ORDER BY id DESC LIMIT 1", [(int)$jobId]);
        if ($e) ioc_insert(['job_id' => $jobId, 'call_id' => $job['call_id'], 'invoice_id' => 0, 'invoice_no' => $e['invoice_no'], 'from' => $e['from_office_id'], 'to' => $e['to_office_id'],
                            'kind' => 'REVERSE', 'amount' => -$handBooked, 'date' => $e['entry_date'], 'reason' => 'The hand-recorded invoice was removed', 'reverses_id' => $e['id']]);
    }
}

//  ---- C4: only a Master Admin changes a booked credit, with a reason ------------------
//  $newAmount is what the booking for this invoice should be; the difference is one ADJUST
//  entry on the same date as the booking. Returns '' or why not.
function ioc_adjust($jobId, $invoiceId, $invoiceNo, $newAmount, $reason) {
    ioc_migrate();
    if (!(function_exists('is_master') && is_master())) return 'Only a Master Admin can change a booked inter-office credit.';
    $reason = trim((string)$reason); if ($reason === '') return 'Say why the booked credit is changed — it is kept in History.';
    $newAmount = round((float)$newAmount, 2); if ($newAmount < 0) return 'The credit cannot be less than 0.';
    $base = $invoiceId ? ops_one("SELECT * FROM ioc_entries WHERE job_id=? AND invoice_id=? ORDER BY id LIMIT 1", [(int)$jobId, (int)$invoiceId])
                       : ops_one("SELECT * FROM ioc_entries WHERE job_id=? AND invoice_id=0 AND invoice_no=? ORDER BY id LIMIT 1", [(int)$jobId, (string)$invoiceNo]);
    if (!$base) return 'Nothing is booked for that invoice yet.';
    if ($invoiceId) { $st = (string)ops_val("SELECT status FROM invoices WHERE id=?", [(int)$invoiceId]); if ($st === 'CANCELLED') return 'That invoice is cancelled — its credit is already taken back.'; }
    $now = ioc_booked_on((int)$jobId, (int)$invoiceId, (string)$invoiceNo);
    $diff = round($newAmount - $now, 2);
    if (abs($diff) < 0.005) return 'That is the amount already booked.';
    ioc_insert(['job_id' => $jobId, 'call_id' => $base['call_id'], 'invoice_id' => (int)$invoiceId, 'invoice_no' => $base['invoice_no'], 'from' => $base['from_office_id'], 'to' => $base['to_office_id'],
                'kind' => 'ADJUST', 'amount' => $diff, 'date' => $base['entry_date'], 'reason' => $reason, 'reverses_id' => 0]);
    return '';
}

//  ---- What a screen shows ------------------------------------------------------------
//  One deputation: ['cross','total','booked','left','state','entries','open','invoices'=>[…]].
//  state: none (one office) · open (still being agreed) · wait (not invoiced yet) ·
//         part (booked in part) · full (booked) · over (more booked than agreed now).
function ioc_status($job) {
    ioc_migrate();
    $s = ioc_job_sides($job);
    $entries = ioc_entries_for_job((int)($job['id'] ?? 0));
    $booked = 0.0; foreach ($entries as $e) $booked += (float)$e['amount']; $booked = round($booked, 2);
    if (!$s && !$entries) return ['cross' => false, 'state' => 'none', 'total' => 0.0, 'booked' => 0.0, 'left' => 0.0, 'entries' => [], 'by_invoice' => [], 'hold' => 0, 'exe' => 0];
    $total = $s ? $s['credit'] : 0.0; $tol = ioc_tol();
    $state = ioc_credit_open($job) && $booked <= 0 ? 'open' : ($booked <= 0.004 ? 'wait' : ($booked > $total + $tol ? 'over' : ($booked >= $total - $tol ? 'full' : 'part')));
    $by = [];
    foreach ($entries as $e) {
        $k = (int)$e['invoice_id'] ? 'i' . (int)$e['invoice_id'] : 'n' . $e['invoice_no'];
        $by[$k] = $by[$k] ?? ['invoice_id' => (int)$e['invoice_id'], 'invoice_no' => (string)$e['invoice_no'], 'date' => (string)$e['entry_date'], 'amount' => 0.0,
                              'from' => (int)$e['from_office_id'], 'to' => (int)$e['to_office_id']];
        $by[$k]['amount'] = round($by[$k]['amount'] + (float)$e['amount'], 2);
    }
    $first = $entries ? $entries[0] : null;
    return ['cross' => true, 'state' => $state, 'total' => $total, 'booked' => $booked, 'left' => round($total - $booked, 2), 'entries' => $entries, 'by_invoice' => array_values($by),
            'hold' => $s ? $s['hold'] : (int)($first['from_office_id'] ?? 0), 'exe' => $s ? $s['exe'] : (int)($first['to_office_id'] ?? 0)];
}
function ioc_state_words($st) {
    return ['open' => 'Being agreed', 'wait' => 'Books at invoicing', 'part' => 'Booked in part', 'full' => 'Booked', 'over' => 'Over-booked'][$st] ?? '—';
}
//  The credit lines of one invoice, for its page (internal — never on the print).
function ioc_invoice_lines($invoiceId) {
    ioc_migrate();
    $out = [];
    $jobs = [];
    try { $jobs = ops_all("SELECT l.job_id, COALESCE(SUM(l.amount),0) amt FROM invoice_lines l WHERE l.invoice_id=? AND COALESCE(l.job_id,0)>0 GROUP BY l.job_id", [(int)$invoiceId]) ?: []; } catch (Throwable $e) {}
    $inv = function_exists('books_invoice') ? books_invoice($invoiceId) : null;
    foreach ($jobs as $r) {
        $job = ops_one("SELECT * FROM jobs WHERE id=?", [(int)$r['job_id']]); if (!$job) continue;
        $st = ioc_status($job); if (!$st['cross']) continue;
        $here = ioc_booked_on((int)$job['id'], (int)$invoiceId);
        $has = (int)ops_val("SELECT COUNT(*) FROM ioc_entries WHERE job_id=? AND invoice_id=?", [(int)$job['id'], (int)$invoiceId]) > 0;
        $selfBilled = $inv && (int)$inv['office_id'] === (int)$st['exe'];
        //  A draft: what issuing it will book (the same sum the issue itself uses).
        $preview = ($inv && $inv['status'] === 'DRAFT' && !$selfBilled && !ioc_credit_open($job)) ? ioc_amount_for($job, (float)$r['amt']) : 0.0;
        $out[] = ['job' => $job, 'status' => $st, 'here' => $here, 'has' => $has, 'self' => $selfBilled, 'preview' => $preview, 'open' => ioc_credit_open($job),
                  'from' => $inv ? (int)($inv['office_id'] ?: $st['hold']) : $st['hold'], 'to' => $st['exe']];
    }
    return $out;
}

//  Everything booked, by deputation — one read for a list: [job_id => ['booked'=>…, 'invs'=>[[id,no,date,amount]…]]].
function ioc_booked_map() {
    ioc_migrate();
    $m = [];
    foreach (ops_all("SELECT job_id, invoice_id, invoice_no, MIN(entry_date) d, SUM(amount) a FROM ioc_entries GROUP BY job_id, invoice_id, invoice_no ORDER BY MIN(id)") ?: [] as $r) {
        $j = (int)$r['job_id']; $m[$j] = $m[$j] ?? ['booked' => 0.0, 'invs' => []];
        $m[$j]['booked'] = round($m[$j]['booked'] + (float)$r['a'], 2);
        if (abs((float)$r['a']) > 0.004) $m[$j]['invs'][] = ['id' => (int)$r['invoice_id'], 'no' => (string)$r['invoice_no'], 'date' => (string)$r['d'], 'amount' => round((float)$r['a'], 2)];
    }
    return $m;
}
//  "₹30,000 · INV-0012 · 05 Dec 2026" for a list cell; the invoice is a link for someone who opens invoices.
function ioc_booked_cell($b) {
    $e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES);
    if (!$b || !$b['invs']) return '<span class="muted">—</span>';
    $can = function_exists('books_can') && books_can(); $h = '';
    foreach ($b['invs'] as $i) {
        $no = $e($i['no'] !== '' ? $i['no'] : 'invoice');
        $h .= '<div style="white-space:nowrap"><b>' . $e(fmoney($i['amount'])) . '</b> · ' . ($can && $i['id'] ? '<a href="/invoice?id=' . (int)$i['id'] . '">' . $no . '</a>' : $no)
            . ' <span class="muted">' . $e(fdate($i['date'])) . '</span></div>';
    }
    return $h;
}

//  ---- C5: revenue by office, in the month of the invoice ------------------------------
//  For each office: what it invoiced (before GST), the credit it gave to and received from
//  other offices on those invoices, and what it keeps. Scoped to the viewer's offices.
//  Returns ['months'=>[ym…], 'offices'=>[id=>['name','m'=>[ym=>['inv','given','recv','rev']],'t'=>[…]]]].
function ioc_office_revenue($from, $to) {
    ioc_migrate();
    $offs = function_exists('scope_offices') ? scope_offices() : 'ALL';
    $see = fn($o) => $offs === 'ALL' || in_array((int)$o, array_map('intval', (array)$offs), true);
    $names = []; foreach (ops_all("SELECT id, name FROM offices") ?: [] as $o) $names[(int)$o['id']] = (string)$o['name'];
    $out = []; $months = [];
    $cell = function ($o, $ym) use (&$out, &$months, $names) {
        $months[$ym] = true;
        $out[$o] = $out[$o] ?? ['name' => $names[$o] ?? ('Office #' . $o), 'm' => [], 't' => ['inv' => 0.0, 'given' => 0.0, 'recv' => 0.0, 'rev' => 0.0]];
        $out[$o]['m'][$ym] = $out[$o]['m'][$ym] ?? ['inv' => 0.0, 'given' => 0.0, 'recv' => 0.0, 'rev' => 0.0];
    };
    $put = function ($o, $ym, $k, $v) use (&$out, $cell) { $cell($o, $ym); $out[$o]['m'][$ym][$k] += $v; $out[$o]['t'][$k] += $v; };
    $invs = [];
    try { $invs = ops_all("SELECT office_id, invoice_date, subtotal FROM invoices WHERE status NOT IN ('DRAFT','CANCELLED') AND invoice_date >= ? AND invoice_date <= ?", [$from, $to]) ?: []; } catch (Throwable $e) {}
    foreach ($invs as $i) { $o = (int)$i['office_id']; if (!$o || !$see($o)) continue; $put($o, substr((string)$i['invoice_date'], 0, 7), 'inv', (float)$i['subtotal']); }
    foreach (ops_all("SELECT from_office_id, to_office_id, entry_date, amount FROM ioc_entries WHERE entry_date >= ? AND entry_date <= ?", [$from, $to]) ?: [] as $e) {
        $ym = substr((string)$e['entry_date'], 0, 7); $a = (float)$e['amount'];
        if ($see((int)$e['from_office_id'])) $put((int)$e['from_office_id'], $ym, 'given', $a);
        if ($see((int)$e['to_office_id']))   $put((int)$e['to_office_id'], $ym, 'recv', $a);
    }
    foreach ($out as &$o) {
        foreach ($o['m'] as &$c) $c['rev'] = round($c['inv'] - $c['given'] + $c['recv'], 2);
        unset($c);
        $o['t']['rev'] = round($o['t']['inv'] - $o['t']['given'] + $o['t']['recv'], 2);
    }
    unset($o);
    ksort($months); uasort($out, fn($a, $b) => $b['t']['rev'] <=> $a['t']['rev']);
    return ['months' => array_keys($months), 'offices' => $out];
}

//  ---- One-time: invoices issued before this rule -------------------------------------
//  Every live invoice that carries a cross-office deputation and has no booking gets one,
//  dated its own invoice date — so the office revenue table is complete from the start.
//  A deputation Finance had already ticked "credit received" keeps the tick.
function ioc_backfill_once() {
    if (!function_exists('setting_get') || setting_get('ioc_backfill_1205', '') !== '') return;
    try {
        ioc_migrate();
        if (function_exists('books_migrate')) books_migrate();
        foreach (ops_all("SELECT DISTINCT i.id FROM invoices i JOIN invoice_lines l ON l.invoice_id=i.id WHERE i.status NOT IN ('DRAFT','CANCELLED') AND COALESCE(l.job_id,0)>0 ORDER BY i.id") ?: [] as $r)
            ioc_book_invoice((int)$r['id']);
    } catch (Throwable $e) {}
    if (function_exists('setting_set')) setting_set('ioc_backfill_1205', date('c'));
}

//  ---- "Closed → Invoiced → Credit → Paid": one clickable trail ------------------------
//  The same four circles on the deputation, on the call (per deputation) and on the
//  invoice. Each circle opens what it stands for. It only reads; it decides nothing.
function ioc_trail($job, $idPrefix = 'mtrail') {
    if (!$job || !function_exists('stepbar')) return '';
    $e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES);
    $jid = (int)$job['id']; $closed = !empty($job['closed_flag']);
    $canInv = function_exists('books_can') && books_can();
    $invs = function_exists('books_invoices_for_job') ? (books_invoices_for_job($jid) ?: []) : [];
    $live = array_values(array_filter($invs, fn($i) => $i['status'] !== 'DRAFT')); $drafts = array_values(array_filter($invs, fn($i) => $i['status'] === 'DRAFT'));
    $handNo = (!$invs && !empty($job['invoice_raised'])) ? (trim((string)($job['invoice_number'] ?? '')) ?: 'recorded by hand') : '';
    $invLink = function ($i) use ($canInv, $e) { $t = $e($i['invoice_no'] ?: 'Draft') . ' · ' . $e(function_exists('fdate') ? fdate($i['invoice_date']) : $i['invoice_date']);
        return $canInv ? '<a href="/invoice?id=' . (int)$i['id'] . '"><b>' . $t . '</b></a>' : '<b>' . $t . '</b>'; };
    $steps = [];
    //  1 Closed
    $steps[] = ['short' => 'Closed', 'label' => ucfirst(Tl('job')) . ' closed', 'state' => $closed ? 'done' : 'now', 'word' => $closed ? 'Done' : 'Open',
        'body' => '<a href="/job?id=' . $jid . '"><b>' . $e($job['job_code']) . '</b></a> — ' . ($closed ? 'closed' . (trim((string)($job['closed_at'] ?? '')) !== '' ? ' on ' . $e(fdate(substr((string)$job['closed_at'], 0, 10))) : '') . '.' : 'still open. It is invoiced after it is closed.')];
    //  2 Invoiced
    $invDone = (bool)$live || $handNo !== '';
    $b = '';
    foreach ($live as $i) $b .= '<div>' . $invLink($i) . ' — ' . $e(INV_STATUS[$i['status']] ?? $i['status']) . '</div>';
    foreach ($drafts as $i) $b .= '<div>' . $invLink($i) . ' — draft, not issued yet</div>';
    if ($handNo !== '') $b .= '<div>Invoice <b>' . $e($handNo) . '</b> — raised outside EXAACT and recorded by hand.</div>';
    if ($b === '') $b = $closed ? 'Not invoiced yet. ' . ioc_office(function_exists('dc_hold_office') ? dc_hold_office($job) : 0) . ' raises the invoice.' : 'Comes after closing.';
    //  PH-15 (c) (owner, 12 Dec 2026): the same rule as the circles at the top of the deputation —
    //  closed and not invoiced is a red "Invoice pending" (a draft still counts as pending and is
    //  named under it); green "Invoiced" once an invoice is issued. Not closed yet: "Invoiced", next.
    $invPending = !$invDone && $closed;
    $steps[] = ['short' => $invPending ? 'Invoice pending' : 'Invoiced', 'label' => $invPending ? 'Invoice pending' : 'Invoice issued',
        'state' => $invDone ? 'done' : ($closed ? 'blocked' : 'todo'),
        'word' => $invDone ? 'Done' : ($drafts ? rtrim('Draft ' . ($drafts[0]['invoice_no'] ?: '')) : ($closed ? 'Pending' : 'Next')), 'body' => $b];
    //  3 Credit (only between two offices)
    $st = ioc_status($job);
    if ($st['cross']) {
        $who = $e(ioc_office($st['hold'])) . ' → ' . $e(ioc_office($st['exe']));
        $b = '<div>Inter-office credit ' . $who . ': <b>' . $e(fmoney($st['total'])) . '</b> agreed · <b>' . $e(fmoney($st['booked'])) . '</b> booked.</div>';
        foreach ($st['by_invoice'] as $x) if (abs($x['amount']) > 0.004)
            $b .= '<div class="muted" style="font-size:12.5px">' . $e(fmoney($x['amount'])) . ' on invoice ' . $e($x['invoice_no'] ?: '—') . ' · ' . $e(fdate($x['date'])) . '</div>';
        if ($st['state'] === 'open') $b .= '<div class="muted" style="font-size:12.5px">The two ' . $e(Tlp('office')) . ' are still agreeing the credit — it books by itself when they agree.</div>';
        elseif ($st['state'] === 'wait') $b .= '<div class="muted" style="font-size:12.5px">It books by itself the moment the invoice is issued. Nobody ticks anything.</div>';
        if (function_exists('credit_page_can') && credit_page_can()) $b .= '<div style="margin-top:4px"><a href="/inter-office-credit?view=list&amp;card=all&amp;q=' . rawurlencode((string)$job['job_code']) . '">Open in Inter-office credit →</a></div>';
        $cs = in_array($st['state'], ['full', 'over'], true) ? 'done' : ($st['state'] === 'part' ? 'now' : ($invDone ? 'blocked' : 'todo'));
        $steps[] = ['short' => 'Credit', 'label' => 'Inter-office credit booked', 'state' => $cs, 'word' => ioc_state_words($st['state']), 'body' => $b];
    }
    //  4 Paid
    $paid = !empty($job['payment_received']);
    $b = $paid ? 'The client has paid' . (trim((string)($job['payment_date'] ?? '')) !== '' ? ' on ' . $e(fdate($job['payment_date'])) : '') . '.'
               : ($invDone ? 'Waiting for the client\'s payment.' : 'Comes after the invoice.');
    foreach ($live as $i) $b .= ' ' . $invLink($i);
    $steps[] = ['short' => 'Paid', 'label' => 'Client payment received', 'state' => $paid ? 'done' : ($invDone ? 'now' : 'todo'), 'word' => $paid ? 'Done' : ($invDone ? 'Awaited' : 'Next'), 'body' => $b];
    return stepbar($steps, ['id' => $idPrefix . $jid, 'aria' => 'Closed, invoiced, credit, paid', 'select' => -1, 'class' => 'sbar-trail']);
}

//  ---- POST /credit-adjust (Master Admin only) ----------------------------------------
function ops_credit_adjust($method) {
    ops_require(function_exists('is_master') && is_master(), 'Only a Master Admin can change a booked inter-office credit.');
    $back = '/invoice?id=' . (int)($_POST['invoice_id'] ?? 0);
    if (!(int)($_POST['invoice_id'] ?? 0)) $back = '/job?id=' . (int)($_POST['job_id'] ?? 0) . '#invoice';
    if ($method !== 'POST') redirect('/inter-office-credit');
    $err = ioc_adjust((int)($_POST['job_id'] ?? 0), (int)($_POST['invoice_id'] ?? 0), (string)($_POST['invoice_no'] ?? ''), (float)str_replace(',', '', (string)($_POST['amount'] ?? '0')), (string)($_POST['reason'] ?? ''));
    if ($err !== '') flash($err, 'error'); else flash('Booked credit changed. The reason is kept in History.');
    redirect($back);
    return true;
}
