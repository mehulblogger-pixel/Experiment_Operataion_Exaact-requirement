<?php
// ============================================================================
//  Receivables ageing — how old the money is, not just whether it is late
//
//  Roadmap 5.3. Before this screen "overdue" was a yes/no on the money desk:
//  an invoice eleven days past its date and one eleven months past it wore the
//  same red pill. That is the wrong shape for the only two questions anybody
//  actually asks — *who* owes us, and *how long* have they owed it — because
//  the answer decides who gets a phone call and who gets a letter.
//
//  Three things worth knowing about how this counts:
//
//   1. **Age is measured from the due date, not the invoice date** — by
//      default. An invoice on 60-day terms is not 45 days old in any sense
//      that matters; it is not due yet. Where no due date was recorded the
//      invoice date is used instead, and the screen says so per row rather
//      than quietly mixing two different meanings in one column.
//   2. **Not-yet-due is its own column.** Rolling it into 0–30 makes the top
//      bucket meaningless, and dropping it makes the client totals disagree
//      with the outstanding figure on the money desk.
//   3. **It is the same number as everywhere else.** Since 9 Dec 2026 (V61)
//      `ops_invoicing_counts()` — Home and the money desk — takes its
//      "Outstanding" from `ar_totals()` here, so a part-paid invoice counts
//      only what is still owed on every screen. Two screens quoting different
//      figures for the same word is the bug this codebase has had to fix more
//      than once.
//
//  Deliberately NOT done: part-payments, credit notes and a promise-to-pay
//  diary. The data model records payment as a flag and one amount; ageing a
//  partly-paid invoice honestly needs a payments table, and inventing one to
//  serve a report would put a second version of the truth next to the first.
// ============================================================================

const AR_BUCKETS = [
    ['key' => 'notdue', 'label' => 'Not yet due', 'lo' => null, 'hi' => 0],
    ['key' => 'b30',    'label' => '0–30 days',   'lo' => 1,    'hi' => 30],
    ['key' => 'b60',    'label' => '31–60 days',  'lo' => 31,   'hi' => 60],
    ['key' => 'b90',    'label' => '61–90 days',  'lo' => 61,   'hi' => 90],
    ['key' => 'b90p',   'label' => '90+ days',    'lo' => 91,   'hi' => null],
];

// MILESTONE 6. finance.reconcile / data.credit are RBAC permissions, not module
// permissions, so none of them ever asked whether this company has Money. On the
// /receivables route the gate refuses first, but the dashboard's overdue panel
// renders BEFORE the router reaches that gate — so this was real ledger data on
// the screen of a company that had not bought the module. Entitlement first,
// then the person's own permission.
//  Foundation A (owner, 21 Nov 2026, Q5): "See what customers were billed and
//  paid" is its own, plainly named switch. It used to ride on "inter-office credit
//  figures" or "Credit reconciliation", so unticking either quietly took payments
//  off the Sales screens. On day one it is on for exactly those people (docs/02
//  19r); finance.reconcile and data.credit keep their own meanings everywhere else.
function ar_can() {
    if (function_exists('licence_module_live') && !licence_module_live('invoicing')) return false;
    return can('data.customer_money') || is_master();
}

function ar_bucket_of($days) {
    if ($days <= 0) return 'notdue';
    if ($days <= 30) return 'b30';
    if ($days <= 60) return 'b60';
    if ($days <= 90) return 'b90';
    return 'b90p';
}

// Every unpaid raised invoice in scope, aged. $basis 'DUE' ages from the due
// date (falling back to the invoice date where none was recorded); 'INVOICE'
// ages everything from the invoice date, which is what a lender asks for.
// Ageing from the invoice register — real invoices, with part-payments, TDS and
// credit notes taken off. This is what the ageing SHOULD always have been; the
// old job-column version below is kept for a database that has no invoices yet,
// because a company mid-migration must not open this screen and see nothing.
//
// The difference matters: the old one aged the WHOLE invoice until the payment
// flag flipped, so a customer who had paid 80% still appeared for the full
// amount, and one who settled in full through TDS never cleared at all.
function ar_rows_from_books($basis = 'DUE', $today = null) {
    if (!function_exists('books_migrate')) return [];
    books_migrate();
    $today = $today ?: date('Y-m-d');
    [$w, $a] = scope_clause('i.office_id', 'i.sbu');
    $rows = books_try(fn() => ops_all(
        "SELECT i.id, i.invoice_no, i.invoice_date, i.due_date, i.total, i.sbu,
                i.partner_id client_id, i.partner_name, o.name office_name,
                bp.display_name, bp.legal_name
         FROM invoices i
         LEFT JOIN offices o ON o.id = i.office_id
         LEFT JOIN business_partners bp ON bp.id = i.partner_id
         WHERE $w AND i.status IN ('ISSUED','PART_PAID')
         ORDER BY i.due_date ASC, i.invoice_date ASC, i.id ASC", $a));
    $out = [];
    //  Retention on milestone bills (owner, 12 Nov 2026): the retained part of an
    //  invoice is owed only once its release milestone is reached, so until then
    //  it is neither due nor overdue — it is not aged at all.
    $msRet = function_exists('ms_invoice_retention') ? ms_invoice_retention(array_map(fn($r) => (int)$r['id'], $rows)) : [];
    foreach ($rows as $r) {
        $s = books_settled((int)$r['id']);
        if ($msRet) $s['outstanding'] = round($s['outstanding'] - ms_invoice_retention_not_due((int)$r['id'], $s['outstanding'], $msRet, $today), 2);
        if ($s['outstanding'] <= 1) continue;         // settled; nothing to chase
        $due = trim((string)$r['due_date']);
        $inv = trim((string)$r['invoice_date']);
        $from = ($basis === 'INVOICE') ? $inv : ($due !== '' ? $due : $inv);
        if ($from === '') continue;
        $days = (int)floor((strtotime($today) - strtotime($from)) / 86400);
        $out[] = $r + [
            'job_code'       => $r['invoice_no'],
            'invoice_number' => $r['invoice_no'],
            'invoice_amount' => (float)$r['total'],
            'amount'         => $s['outstanding'],
            'age_days'       => $days,
            'age_from'       => $from,
            'estimated'      => ($basis !== 'INVOICE' && $due === ''),
            'bucket'         => ar_bucket_of($days),
            'from_books'     => true,
        ];
    }
    return $out;
}

function ar_rows($basis = 'DUE', $today = null) {
    // Prefer the invoice register the moment there is one.
    if (function_exists('books_migrate')) {
        books_migrate();
        $any = (int)books_try(fn() => ops_val("SELECT COUNT(*) FROM invoices WHERE status IN ('ISSUED','PART_PAID')"), 0);
        if ($any > 0) return ar_rows_from_books($basis, $today);
    }
    $today = $today ?: date('Y-m-d');
    [$jw, $ja] = scope_clause('j.executing_office_id', 'j.sbu');
    $rows = ops_all(
        "SELECT j.id, j.job_code, j.invoice_number, j.invoice_date, j.invoice_due_date,
                j.invoice_amount, j.sbu, bp.id client_id, bp.display_name, bp.legal_name,
                o.name office_name
         FROM jobs j
         LEFT JOIN calls c ON c.id = j.call_id
         LEFT JOIN business_partners bp ON bp.id = c.client_id
         LEFT JOIN offices o ON o.id = j.executing_office_id
         WHERE $jw AND j.invoice_raised=1 AND j.payment_received=0
         ORDER BY j.invoice_due_date ASC, j.invoice_date ASC, j.id ASC", $ja);
    $out = [];
    foreach ($rows as $r) {
        $amount = (float)($r['invoice_amount'] ?? 0);
        if ($amount <= 0) continue;   // nothing to age; it shows on the money desk as "confirm the amount"
        $due  = trim((string)$r['invoice_due_date']);
        $inv  = trim((string)$r['invoice_date']);
        $from = ($basis === 'INVOICE') ? $inv : ($due !== '' ? $due : $inv);
        if ($from === '') continue;   // undateable — cannot honestly be put in a bucket
        $days = (int)floor((strtotime($today) - strtotime($from)) / 86400);
        $r['amount']   = $amount;
        $r['age_days'] = $days;
        $r['age_from'] = $from;
        // Said per row, because a register that mixes "45 days past due" with
        // "45 days since invoiced" in one column is not a register.
        $r['estimated'] = ($basis !== 'INVOICE' && $due === '');
        $r['bucket']   = ar_bucket_of($days);
        $out[] = $r;
    }
    return $out;
}

// Module 09 — chase overdue invoices. Ageing was view-only; nothing followed up.
// This is the cron that does, in the same shape as the calibration reminder:
// find ISSUED / PART_PAID invoices past their due date with money still owed,
// e-mail a concise list to finance, and stamp each so a daily run does not re-nag
// the same one (a genuinely newly-overdue invoice still triggers next window).
// Read-only over the register — it chases, it never changes an invoice's money.
function ar_overdue_reminders($today = null, $renagDays = 7) {
    if (!function_exists('books_migrate')) return 0;
    books_migrate();
    $today = $today ?: date('Y-m-d');
    $rows = books_try(fn() => ops_all(
        "SELECT * FROM invoices WHERE status IN ('ISSUED','PART_PAID')
         AND COALESCE(due_date,'') <> '' AND due_date < ? ORDER BY due_date, id", [$today]), []) ?: [];
    $due = [];
    $msRet = function_exists('ms_invoice_retention') ? ms_invoice_retention(array_map(fn($r) => (int)$r['id'], $rows)) : [];
    foreach ($rows as $r) {
        $s = books_settled((int)$r['id']);
        // Retention not yet payable is not chased (owner, 12 Nov 2026).
        if ($msRet) $s['outstanding'] = round(($s['outstanding'] ?? 0) - ms_invoice_retention_not_due((int)$r['id'], $s['outstanding'] ?? 0, $msRet, $today), 2);
        if (($s['outstanding'] ?? 0) <= 1) continue;                    // settled — nothing to chase
        $last = trim((string)($r['reminded_at'] ?? ''));
        if ($last !== '' && strtotime($last) > strtotime($today . ' -' . (int)$renagDays . ' days')) continue; // chased recently
        $r['_out'] = $s['outstanding'];
        $due[] = $r;
    }
    if (!$due) return 0;

    $total = 0; $lines = [];
    foreach ($due as $r) {
        $d = (int)floor((strtotime($today) - strtotime((string)$r['due_date'])) / 86400);
        $total += $r['_out'];
        $lines[] = ($r['invoice_no'] ?: ('#' . $r['id'])) . '  ' . ($r['partner_name'] ?: '—')
                 . '  due ' . fdate($r['due_date']) . '  (' . $d . ' day(s) overdue)  outstanding ' . fmoney($r['_out']);
    }
    $to = getenv('QAC_EMAIL') ?: (function_exists('coordinator_emails') ? coordinator_emails() : '');
    if (trim((string)$to) !== '') {
        $body = "Overdue invoices to follow up.\n\n" . implode("\n", $lines)
              . "\n\nTotal overdue outstanding: " . fmoney($total) . "\n\n"
              . "Open Receivables in " . app_name() . " to chase these.\n";
        books_try(fn() => ops_mail($to, count($due) . ' overdue invoice(s) — ' . fmoney($total) . ' outstanding', $body, '', 'receivables'));
    }
    // Stamp what we processed, so the next daily run does not re-list the same set.
    $ids = array_map(fn($r) => (int)$r['id'], $due);
    $ph  = implode(',', array_fill(0, count($ids), '?'));
    books_try(fn() => db()->prepare("UPDATE invoices SET reminded_at=? WHERE id IN ($ph)")->execute(array_merge([date('c')], $ids)));
    return count($due);
}

// Rolled up the way it is read: one line per client, one column per bucket.
function ar_by_client(array $rows) {
    $by = [];
    foreach ($rows as $r) {
        $key = (int)($r['client_id'] ?? 0);
        $name = trim((string)($r['display_name'] ?: $r['legal_name'])) ?: 'Unnamed client';
        if (!isset($by[$key])) {
            $by[$key] = ['client_id' => $key, 'name' => $name, 'n' => 0, 'total' => 0.0,
                         'oldest' => 0, 'oldest_inv' => ''];
            foreach (AR_BUCKETS as $b) $by[$key][$b['key']] = 0.0;
        }
        $by[$key]['n']++;
        $by[$key]['total'] += $r['amount'];
        $by[$key][$r['bucket']] += $r['amount'];
        if ($r['age_days'] > $by[$key]['oldest']) {
            $by[$key]['oldest'] = $r['age_days'];
            $by[$key]['oldest_inv'] = (string)($r['invoice_number'] ?: $r['job_code']);
        }
    }
    // Worst first: the biggest exposure at the top is what the call list is.
    uasort($by, fn($a, $b) => $b['total'] <=> $a['total']);
    return array_values($by);
}

function ar_totals(array $clients) {
    $t = ['n' => 0, 'total' => 0.0, 'overdue' => 0.0];
    foreach (AR_BUCKETS as $b) $t[$b['key']] = 0.0;
    foreach ($clients as $c) {
        $t['n'] += $c['n'];
        $t['total'] += $c['total'];
        foreach (AR_BUCKETS as $b) $t[$b['key']] += $c[$b['key']];
    }
    $t['overdue'] = $t['total'] - $t['notdue'];
    return $t;
}

function ops_receivables() {
    ops_require(ar_can(), 'You cannot open receivables ageing.');
    $basis  = ($_GET['basis'] ?? 'DUE') === 'INVOICE' ? 'INVOICE' : 'DUE';
    $client = (int)($_GET['client'] ?? 0);
    $today  = date('Y-m-d');
    $rows    = ar_rows($basis, $today);
    $clients = ar_by_client($rows);
    $totals  = ar_totals($clients);
    $detail  = $client ? array_values(array_filter($rows, fn($r) => (int)($r['client_id'] ?? 0) === $client)) : [];

    if (wants_csv()) {
        $csv = [['Client', 'Invoices', 'Not yet due', '0-30', '31-60', '61-90', '90+', 'Total', 'Oldest (days)']];
        foreach ($clients as $c)
            $csv[] = [$c['name'], $c['n'], $c['notdue'], $c['b30'], $c['b60'], $c['b90'], $c['b90p'], $c['total'], $c['oldest']];
        $csv[] = ['TOTAL', $totals['n'], $totals['notdue'], $totals['b30'], $totals['b60'],
                  $totals['b90'], $totals['b90p'], $totals['total'], ''];
        csv_download('receivables-ageing-' . $today . '.csv', $csv);
    }

    view('ops/receivables', [
        'basis' => $basis, 'clients' => $clients, 'totals' => $totals,
        'detail' => $detail, 'client' => $client, 'today' => $today,
        'clientName' => $client ? (current(array_filter($clients, fn($c) => $c['client_id'] === $client))['name'] ?? '') : '',
    ]);
}
