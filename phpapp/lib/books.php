<?php
// ============================================================================
//  The books — where the work finally lands
//
//  THE PROBLEM THIS FIXES, stated plainly because it is the biggest structural
//  gap in the application. Until now there was no invoice. There were six
//  columns on a deputation — invoice_number, invoice_date, invoice_due_date,
//  invoice_amount, payment_received, payment_amount — typed in by hand, with no
//  numbering series, no lines, no tax breakdown, and a payment recorded as a
//  yes/no flag plus one figure.
//
//  Everything a set of books has to do was therefore impossible:
//
//    * A customer paying half. The flag is on or off, so ₹40,000 against a
//      ₹1,00,000 invoice either reads as fully paid or as nothing.
//    * TDS. An Indian customer settling a ₹1,00,000 invoice remits ₹90,000 and
//      deducts ₹10,000. Recorded as a plain receipt, the invoice looks ₹10,000
//      short for ever, and the ageing report chases a customer who paid in full.
//      This is the single most common reason a receivables report is not
//      believed, and it is why `tds_amount` is on the receipt.
//    * One invoice covering several deputations — normal for a monthly account.
//    * A credit note. A wrong invoice could only be edited, which in a GST
//      regime is not a correction, it is a second untraceable version.
//    * A customer ledger, and therefore a true outstanding figure.
//
//  THE SHAPE.
//
//    invoices ─┬─ invoice_lines ──── job_id (nullable: not every line is work)
//              ├─ receipt_allocations ──── receipts
//              └─ credit_notes
//
//  A receipt is money arriving. An ALLOCATION is the decision about which
//  invoice it settles. They are separate because a customer sends one payment
//  against four invoices, and because money can arrive before anybody knows
//  what it is for — an unallocated receipt is a real and normal state, not an
//  error, and the ledger shows it as a credit.
//
//  NUMBERING, and why it works the way it does. A GST invoice series may not
//  have gaps. So the number is allocated when the invoice is ISSUED, never when
//  a draft is created — a draft that is abandoned must not burn a number. And an
//  issued invoice is never deleted: cancelling sets a status and leaves the row,
//  so the series stays whole. Reversing VALUE is a credit note; cancellation is
//  only for an invoice that never should have existed.
//
//  WHAT STAYS BEHIND. `jobs.invoice_number` and its neighbours are not dropped.
//  Profitability, the MIS, the money desk and the reconciliation screens all
//  read them. Issuing an invoice writes back to every job it covers, so those
//  screens keep working unchanged. They are a MIRROR from today on: the invoice
//  is the truth, the job columns follow it. Anything new reads the invoice.
// ============================================================================

const INV_STATUS = [
    'DRAFT'     => 'Draft',
    'ISSUED'    => 'Issued',
    'PART_PAID' => 'Part paid',
    'PAID'      => 'Paid',
    'CANCELLED' => 'Cancelled',
];

const RECEIPT_MODES = [
    'NEFT'   => 'Bank transfer (NEFT/RTGS/IMPS)',
    'CHEQUE' => 'Cheque',
    'UPI'    => 'UPI',
    'CASH'   => 'Cash',
    'ADJUST' => 'Adjustment / set-off',
];

const CN_REASONS = [
    'RATE'      => 'Rate or amount was wrong',
    'QTY'       => 'Quantity or days were wrong',
    'TAX'       => 'Tax was wrong',
    'SERVICE'   => 'Work not carried out or not accepted',
    'GOODWILL'  => 'Agreed reduction',
    'CANCEL'    => 'Invoice withdrawn in full',
];

// MILESTONE 10. None of finance.reconcile, data.credit or is_master() is a module
// question, so these three asked nothing commercial. The invoice ROUTES are gated
// on Money, but books_can() is also what the global search asks before offering an
// Invoices section — and /search is not gated by anything. A master, or anyone
// holding finance.reconcile, could read invoice records in a workspace that had
// not bought Money.
//
// Entitlement first, then the person's own permission. Identical to the ar_can()
// correction in M6, for the identical reason.
function books_money_live() {
    return !function_exists('licence_module_live') || licence_module_live('invoicing');
}
function books_can()        { return books_money_live() && (can('finance.reconcile') || can('data.credit') || is_master()); }
function books_can_issue()  { return books_money_live() && (can('finance.reconcile') || is_master()); }
function books_can_cancel() { return books_money_live() && (can('finance.reconcile') || is_master()); }

function books_missing(Throwable $e) {
    $m = $e->getMessage();
    return stripos($m, 'no such table') !== false || stripos($m, "doesn't exist") !== false
        || stripos($m, 'no such column') !== false || stripos($m, 'Unknown column') !== false;
}
function books_try($fn, $fallback = []) {
    try { return $fn(); } catch (Throwable $e) { if (!books_missing($e)) throw $e; return $fallback; }
}

function books_migrate() {
    static $doneAt = -1; if ($doneAt === db_epoch()) return; $doneAt = db_epoch();
    $pdo = db(); $pk = pk_clause();

    // What was agreed with this customer, held once on the customer instead of
    // retyped onto every invoice. Without these two the invoice form had to ask
    // for the terms and the credit period as empty boxes on every single bill,
    // which is how one customer ends up with 30 days on one invoice and 45 on
    // the next and an argument at the end of the quarter.
    ensure_column('business_partners', 'payment_terms', "VARCHAR(120) DEFAULT ''");
    ensure_column('business_partners', 'credit_days', 'INT DEFAULT 0');

    $pdo->exec("CREATE TABLE IF NOT EXISTS invoices (
        id $pk,
        invoice_no VARCHAR(40) DEFAULT '', series VARCHAR(20) DEFAULT '', fy VARCHAR(12) DEFAULT '',
        kind VARCHAR(20) DEFAULT 'TAX',
        partner_id INT NULL, partner_name VARCHAR(200) DEFAULT '',
        office_id INT NULL, sbu VARCHAR(20) DEFAULT '',
        invoice_date VARCHAR(20) DEFAULT '', due_date VARCHAR(20) DEFAULT '',
        payment_terms VARCHAR(120) DEFAULT '', credit_days INT DEFAULT 0,
        place_of_supply VARCHAR(4) DEFAULT '', supplier_state VARCHAR(4) DEFAULT '',
        gstin VARCHAR(20) DEFAULT '', is_igst INT DEFAULT 0, is_rcm INT DEFAULT 0,
        po_number VARCHAR(80) DEFAULT '', contract_number VARCHAR(80) DEFAULT '',
        quotation_id INT NULL,
        subtotal DECIMAL(16,2) DEFAULT 0, cgst DECIMAL(16,2) DEFAULT 0, sgst DECIMAL(16,2) DEFAULT 0,
        igst DECIMAL(16,2) DEFAULT 0, round_off DECIMAL(16,2) DEFAULT 0, total DECIMAL(16,2) DEFAULT 0,
        status VARCHAR(20) DEFAULT 'DRAFT',
        issued_at VARCHAR(30) DEFAULT '', issued_by VARCHAR(150) DEFAULT '',
        cancelled_at VARCHAR(30) DEFAULT '', cancelled_by VARCHAR(150) DEFAULT '',
        cancel_reason VARCHAR(400) DEFAULT '',
        notes TEXT, tally_ref VARCHAR(40) DEFAULT '',
        created_by VARCHAR(150) DEFAULT '', created_at VARCHAR(30) DEFAULT '',
        updated_at VARCHAR(30) DEFAULT '')");

    $pdo->exec("CREATE TABLE IF NOT EXISTS invoice_lines (
        id $pk, invoice_id INT, seq INT DEFAULT 0,
        job_id INT NULL, call_id INT NULL,
        description VARCHAR(500) DEFAULT '', hsn_sac VARCHAR(20) DEFAULT '',
        qty DECIMAL(16,3) DEFAULT 1, unit VARCHAR(20) DEFAULT '', rate DECIMAL(16,2) DEFAULT 0,
        amount DECIMAL(16,2) DEFAULT 0,
        gst_pct DECIMAL(6,2) DEFAULT 0,
        cgst DECIMAL(16,2) DEFAULT 0, sgst DECIMAL(16,2) DEFAULT 0, igst DECIMAL(16,2) DEFAULT 0,
        contract_number VARCHAR(40) DEFAULT '',
        line_total DECIMAL(16,2) DEFAULT 0)");
    // A combined monthly invoice carries several projects; the contract on each
    // line lets the bill group the work by contract. Back-fill for older DBs.
    if (function_exists('ensure_column')) ensure_column('invoice_lines', 'contract_number', "VARCHAR(40) DEFAULT ''");

    $pdo->exec("CREATE TABLE IF NOT EXISTS receipts (
        id $pk, receipt_no VARCHAR(40) DEFAULT '',
        partner_id INT NULL, partner_name VARCHAR(200) DEFAULT '',
        office_id INT NULL,
        receipt_date VARCHAR(20) DEFAULT '', mode VARCHAR(20) DEFAULT 'NEFT',
        reference VARCHAR(120) DEFAULT '', bank VARCHAR(120) DEFAULT '',
        amount DECIMAL(16,2) DEFAULT 0,
        tds_amount DECIMAL(16,2) DEFAULT 0, bank_charges DECIMAL(16,2) DEFAULT 0,
        notes VARCHAR(500) DEFAULT '', tally_ref VARCHAR(40) DEFAULT '',
        created_by VARCHAR(150) DEFAULT '', created_at VARCHAR(30) DEFAULT '')");

    // The decision about what a payment settles, kept apart from the payment
    // itself. `kind` says whether this line is cash or the TDS the customer
    // withheld — both settle the invoice, only one is money we received.
    $pdo->exec("CREATE TABLE IF NOT EXISTS receipt_allocations (
        id $pk, receipt_id INT, invoice_id INT,
        kind VARCHAR(10) DEFAULT 'CASH',
        amount DECIMAL(16,2) DEFAULT 0,
        allocated_by VARCHAR(150) DEFAULT '', allocated_at VARCHAR(30) DEFAULT '')");

    $pdo->exec("CREATE TABLE IF NOT EXISTS credit_notes (
        id $pk, cn_no VARCHAR(40) DEFAULT '', fy VARCHAR(12) DEFAULT '',
        invoice_id INT NULL, partner_id INT NULL, partner_name VARCHAR(200) DEFAULT '',
        office_id INT NULL, cn_date VARCHAR(20) DEFAULT '',
        reason VARCHAR(20) DEFAULT '', reason_note VARCHAR(500) DEFAULT '',
        subtotal DECIMAL(16,2) DEFAULT 0, cgst DECIMAL(16,2) DEFAULT 0, sgst DECIMAL(16,2) DEFAULT 0,
        igst DECIMAL(16,2) DEFAULT 0, total DECIMAL(16,2) DEFAULT 0,
        status VARCHAR(20) DEFAULT 'ISSUED', tally_ref VARCHAR(40) DEFAULT '',
        created_by VARCHAR(150) DEFAULT '', created_at VARCHAR(30) DEFAULT '')");

    // Module 09 — the overdue-invoice reminder marks each invoice it has chased,
    // so a daily sweep does not re-nag the same one every morning.
    if (function_exists('ensure_column')) ensure_column('invoices', 'reminded_at', "VARCHAR(30) DEFAULT ''");
    //  The GSTIN this invoice is billed under (the branch's own, else the company's), stamped
    //  while it is a draft and frozen once issued — so a later change of a branch's GSTIN never
    //  rewrites an invoice already sent (owner, 20 Nov 2026: branch GSTIN).
    if (function_exists('ensure_column')) ensure_column('invoices', 'supplier_gstin', "VARCHAR(20) DEFAULT ''");
    //  Where the customer is billed and the copy of who the bill is made out to
    //  (owner, 21 Nov 2026: D1) — lib/custid.php.
    if (function_exists('custid_migrate_invoices')) { custid_migrate(); custid_migrate_invoices(); }

    // TDS the customer will withhold — captured on the invoice so the bill can show
    // the net payable, not only at receipt time. Additive & defaulted to 0, so every
    // existing invoice is unchanged (no TDS shown, totals identical). tds_amount is
    // computed by books_recalc on the pre-GST subtotal (CBDT Circular 23/2017).
    // voucher_id ties an invoice back to the marketplace voucher that raised it, so a
    // voucher is never invoiced twice.
    if (function_exists('ensure_column')) {
        ensure_column('invoices', 'tds_pct',    "DECIMAL(6,2) DEFAULT 0");
        ensure_column('invoices', 'tds_amount', "DECIMAL(16,2) DEFAULT 0");
        ensure_column('invoices', 'voucher_id', "INT DEFAULT 0");
    }

    if (function_exists('act_index')) {
        act_index('invoices', 'idx_inv_partner', '(partner_id, status)');
        act_index('invoices', 'idx_inv_date',    '(invoice_date)');
        act_index('invoices', 'idx_inv_no',      '(invoice_no)');
        act_index('invoice_lines', 'idx_invl_inv', '(invoice_id)');
        act_index('invoice_lines', 'idx_invl_job', '(job_id)');
        act_index('receipts', 'idx_rcp_partner', '(partner_id)');
        act_index('receipt_allocations', 'idx_ra_rcp', '(receipt_id)');
        act_index('receipt_allocations', 'idx_ra_inv', '(invoice_id)');
        act_index('credit_notes', 'idx_cn_inv', '(invoice_id)');
    }

    // Module 09 — the invoice number is the one value a duplicate of which is
    // legally unrecoverable in a filed GST return. Enforce it in the DATABASE, not
    // only in the read-max-then-write retry loop that two simultaneous "Issue"
    // clicks can slip through. Unissued drafts carry NULL (a UNIQUE index allows
    // many NULLs on both MySQL and SQLite); an issued/cancelled invoice carries a
    // real, unique number. Built defensively: if legacy data already holds a
    // duplicate, the index is SKIPPED (and the duplicate surfaced on the register)
    // rather than crashing the boot.
    books_backfill_null_numbers();
    books_unique_number_index('invoices', 'invoice_no', 'uq_invoices_no');
    books_unique_number_index('receipts', 'receipt_no', 'uq_receipts_no');
    books_unique_number_index('credit_notes', 'cn_no', 'uq_credit_notes_no');
}

// Empty money-document numbers become NULL, so a UNIQUE index can allow many
// unissued drafts (many NULLs) while still forbidding a duplicate real number.
function books_backfill_null_numbers() {
    foreach ([['invoices', 'invoice_no'], ['receipts', 'receipt_no'], ['credit_notes', 'cn_no']] as [$t, $c]) {
        books_try(fn() => db()->exec("UPDATE $t SET $c=NULL WHERE COALESCE($c,'')=''"));
    }
}

// Create a UNIQUE index on a money-document number — but only when the existing
// data has no duplicate in that column (a UNIQUE index cannot build over one, and
// aborting the boot for it would be worse than the gap). Returns true if the
// index is now in place (or already was), false if it was skipped for duplicates.
function books_unique_number_index($table, $col, $name) {
    $dups = books_duplicate_numbers($table, $col);
    if ($dups) return false;                       // legacy duplicates — surfaced, not enforced
    $driver = (string)books_try(fn() => db()->getAttribute(PDO::ATTR_DRIVER_NAME), '');
    try {
        if ($driver === 'sqlite') {
            // A partial unique index: only real, issued numbers are constrained, so any
            // number of unissued drafts (NULL or '') coexist. This is the exact semantics.
            db()->exec("CREATE UNIQUE INDEX $name ON $table ($col) WHERE $col IS NOT NULL AND $col <> ''");
        } else {
            // MySQL has no partial index; it relies on unissued drafts being NULL (a UNIQUE
            // index allows many NULLs). After the NULL back-fill, production carries no ''.
            db()->exec("CREATE UNIQUE INDEX $name ON $table ($col)");
        }
    } catch (Throwable $e) { /* already exists, a benign race, or a stray '' on MySQL — never fatal */ }
    return true;
}

// The real, non-empty numbers that appear on more than one row — the ones a
// UNIQUE index would reject. Used both to decide whether to build the index and
// to surface the offenders on the register.
function books_duplicate_numbers($table, $col) {
    return books_try(fn() => ops_all(
        "SELECT $col AS num, COUNT(*) n FROM $table WHERE COALESCE($col,'')<>''
         GROUP BY $col HAVING COUNT(*) > 1 ORDER BY $col", []), []) ?: [];
}

// ---- Numbering --------------------------------------------------------------
// Per series, per financial year. Allocated at ISSUE, so an abandoned draft
// leaves no gap. Read-then-write is not safe under two accountants pressing
// Issue at the same instant, so the uniqueness is checked and retried rather
// than assumed — on shared hosting there is no sequence object to lean on.
function books_series($officeId = null) {
    $code = '';
    if ($officeId) $code = (string)books_try(fn() => ops_val("SELECT code FROM offices WHERE id=?", [(int)$officeId]), '');
    if (trim($code) === '') $code = (string)setting_get('invoice_series', 'INV');
    return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code)) ?: 'INV';
}

function books_next_number($table, $col, $series, $fy) {
    // Configurable format: invoices, receipts and credit notes route through the
    // shared numbering engine (separator, digits, financial-year style), keeping
    // the office-specific invoice series as the prefix and resetting each FY.
    // Defaults reproduce the old SERIES/2627/0001 exactly.
    if (function_exists('numbering_next')) {
        $key = ['invoices' => 'INV', 'receipts' => 'RCP', 'credit_notes' => 'CN'][$table] ?? '';
        if ($key !== '' && numbering_has($key)) {
            $startYear = (int)substr((string)$fy, 0, 4) ?: null;
            $prefixOverride = $table === 'invoices' ? $series : null;   // keep the office series
            return numbering_next($key, $table, $col, $startYear, $prefixOverride);
        }
    }
    $fyShort = str_replace('-', '', substr((string)$fy, 2)); // 2026-27 -> 2627
    $prefix  = $series . '/' . $fyShort . '/';
    for ($try = 0; $try < 30; $try++) {
        $last = books_try(fn() => ops_val(
            "SELECT $col FROM $table WHERE $col LIKE ? ORDER BY $col DESC LIMIT 1", [$prefix . '%']), '');
        $seq = $last ? ((int)substr((string)$last, strrpos((string)$last, '/') + 1)) + 1 : 1;
        $no  = $prefix . sprintf('%04d', $seq + $try);
        if (!books_try(fn() => ops_val("SELECT id FROM $table WHERE $col=?", [$no]), null)) return $no;
    }
    // Never silently reuse a number. Refusing is recoverable; a duplicate
    // invoice number in a GST return is not.
    throw new RuntimeException('Could not allocate a free number in series ' . $series . '. Try again.');
}

// ---- Tax --------------------------------------------------------------------
// Whether this is one state or two decides CGST+SGST against IGST, and getting
// it wrong is a filing correction, not a typo. The decision is made once, when
// the invoice is created, and stored — so a customer who later moves state does
// not silently rewrite last year's tax.
// Our own state comes from the SAME setting the Tally export reads. Two places
// deciding IGST from two different settings is how an invoice and the ledger
// entry made from it end up disagreeing, and that disagreement is only found
// when the return is filed.
//  The GST registration an office bills under (owner, 20 Nov 2026 — "Yes add Branch GSTIN. Company
//  can have only one office or can have multiple office across India"): the office's own GSTIN,
//  else the nearest parent office's (a site office under the Mumbai branch bills as Mumbai), else
//  null = the company's registration (Admin → Company profile GSTIN, Settings → Tally → Our state).
//  A one-office company never fills a branch GSTIN, so nothing changes for it.
function office_gst_registration($officeId) {
    $id = (int)$officeId; $seen = [];
    while ($id && !isset($seen[$id]) && count($seen) < 20) {
        $seen[$id] = 1;
        $o = books_try(fn() => ops_one("SELECT id, name, gstin, parent_office_id, address FROM offices WHERE id=?", [$id]), null);
        if (!$o) break;
        $g = strtoupper(trim((string)($o['gstin'] ?? '')));
        if ($g !== '' && function_exists('tally_gstin_state') && ($st = tally_gstin_state($g)) !== '')
            return ['gstin' => $g, 'state_code' => $st, 'office_id' => (int)$o['id'], 'office_name' => (string)$o['name'], 'address' => (string)($o['address'] ?? '')];
        $id = (int)($o['parent_office_id'] ?? 0);
    }
    return null;
}
//  Owner, 27 Nov 2026 (BL-09 / GD-04, "our state is not set — we have already set our state under
//  company profile"): our state is looked for in this order — the billing branch's own GSTIN (or its
//  parent's), the Company-profile GSTIN (its first two digits), the Company-profile state, and last
//  the Tally "Our state". Before this the Company profile was never read, so a company that filled
//  only its profile was always charged CGST+SGST, even on a bill to another state.
function books_our_state($officeId = null) {
    if ($officeId && ($reg = office_gst_registration($officeId))) return (string)$reg['state_code'];
    $sg = function_exists('setting_get') ? 'setting_get' : null;
    if ($sg && function_exists('tally_gstin_state')) {
        $g = strtoupper(trim((string)$sg('company_gstin', '')));
        if ($g !== '' && ($st = tally_gstin_state($g)) !== '') return $st;
    }
    if ($sg && function_exists('tally_state_code')) {
        $st = tally_state_code((string)$sg('company_state', ''));
        if ($st !== '') return $st;
    }
    if (!function_exists('tally_settings')) return '';
    $cfg = tally_settings();
    return (string)($cfg['state_code'] ?? '');
}
//  Re-reads our state for a DRAFT and, when it differs from what the draft holds, re-decides
//  CGST+SGST against IGST and recomputes the lines. Never touches an issued invoice.
function books_refresh_our_state(array $inv) {
    if (($inv['status'] ?? '') !== 'DRAFT') return;
    $off = !empty($inv['office_id']) ? (int)$inv['office_id'] : null;
    $ours = books_our_state($off);
    if ($ours === (string)($inv['supplier_state'] ?? '')) return;
    $locId = function_exists('custid_location_id_for') ? custid_location_id_for((int)$inv['partner_id'], (int)($inv['billing_address_id'] ?? 0)) : 0;
    $igst = books_is_igst((int)$inv['partner_id'], $off, $locId);
    db()->prepare("UPDATE invoices SET supplier_state=?, is_igst=?, updated_at=? WHERE id=? AND status='DRAFT'")
       ->execute([$ours, $igst, date('c'), (int)$inv['id']]);
    books_recalc((int)$inv['id']);
}
//  Where to set our state, in the words of the screens (used when an invoice cannot be issued).
function books_our_state_where($officeId = null) {
    $name = $officeId ? (string)(books_try(fn() => ops_val("SELECT name FROM offices WHERE id=?", [(int)$officeId]), '') ?: '') : '';
    return "Set your company's state in Admin → Company profile" . ($name !== '' ? ', or give the ' . $name . ' branch its GSTIN' : '') . '.';
}
//  The GSTIN printed as ours on a document of this office.
function books_our_gstin($officeId = null) {
    if ($officeId && ($reg = office_gst_registration($officeId))) return (string)$reg['gstin'];
    return strtoupper(trim((string)(function_exists('setting_get') ? setting_get('company_gstin', '') : '')));
}

function books_their_state($partnerId, $locId = 0) {
    //  Owner, 21 Nov 2026 (D1): a customer billed at one of its other states
    //  (a billing location with its own GSTIN) is taxed by THAT state.
    if ((int) $locId > 0 && function_exists('custid_their_state')) return custid_their_state((int) $partnerId, (int) $locId);
    $p = books_try(fn() => ops_one("SELECT gstin, state FROM business_partners WHERE id=?", [(int)$partnerId]), null);
    if (!$p || !function_exists('tally_state_code')) return '';
    $s = function_exists('tally_gstin_state') ? (string)tally_gstin_state((string)$p['gstin']) : '';
    return $s !== '' ? $s : (string)tally_state_code((string)$p['state']);
}

function books_is_igst($partnerId, $officeId = null, $locId = 0) {
    $sup  = books_our_state($officeId);   // the billing branch's own state when it has its own GSTIN
    $cust = books_their_state($partnerId, $locId);
    // Neither known: do not guess. 0 means CGST+SGST, the local case, and
    // books_issue_missing() refuses to issue until somebody sets the state — so
    // the guess never reaches a customer.
    if ($sup === '' || $cust === '') return 0;
    return $sup === $cust ? 0 : 1;
}

// One default rate, read from the Tally settings for the same reason.
function books_default_gst() {
    if (function_exists('tally_settings')) { $c = tally_settings(); return (float)($c['tally_gst_pct'] ?? 18); }
    return 18.0;
}
function books_default_sac() {
    if (function_exists('tally_settings')) { $c = tally_settings(); return (string)($c['tally_sac'] ?? ''); }
    return '';
}

// Recompute an invoice's lines and totals from its lines. Called after every
// change to a line, so the header can never drift from what it is made of.
function books_recalc($invoiceId) {
    books_migrate();
    $inv = books_invoice($invoiceId);
    if (!$inv) return;
    $igst = (int)$inv['is_igst'] === 1;
    $sub = $c = $s = $i = 0.0;
    foreach (books_lines($invoiceId) as $ln) {
        $amt = round((float)$ln['qty'] * (float)$ln['rate'], 2);
        $pct = (float)$ln['gst_pct'];
        $tax = round($amt * $pct / 100, 2);
        $lc = $ls = $li = 0.0;
        if ($igst) $li = $tax; else { $lc = round($tax / 2, 2); $ls = $tax - $lc; }
        db()->prepare("UPDATE invoice_lines SET amount=?, cgst=?, sgst=?, igst=?, line_total=? WHERE id=?")
           ->execute([$amt, $lc, $ls, $li, $amt + $lc + $ls + $li, (int)$ln['id']]);
        $sub += $amt; $c += $lc; $s += $ls; $i += $li;
    }
    $gross = $sub + $c + $s + $i;
    // Rounding to the rupee is what appears on the printed invoice, and the
    // difference has to be a real figure in the books rather than a silent shave.
    $rounded = round($gross);
    $round   = round($rounded - $gross, 2);
    // TDS the customer withholds — on the pre-GST value (the subtotal), per CBDT
    // Circular 23/2017. It does not change the invoice total (what is billed); it is
    // the deduction that produces the net payable. Zero tds_pct → zero, so nothing
    // changes for an ordinary invoice.
    $tdsPct = (float)($inv['tds_pct'] ?? 0);
    $tds = $tdsPct > 0 ? round($sub * $tdsPct / 100, 2) : 0.0;
    db()->prepare("UPDATE invoices SET subtotal=?, cgst=?, sgst=?, igst=?, round_off=?, total=?, tds_amount=?, updated_at=? WHERE id=?")
       ->execute([$sub, $c, $s, $i, $round, $rounded, $tds, date('c'), (int)$invoiceId]);
}

// ---- Figures off a form ------------------------------------------------------
// A money or percentage figure as it arrived from a form. Refuses what no
// accountant would accept -- a negative amount, a GST rate off the scale, a value
// that is not a number at all -- instead of casting it to 0 or letting it
// through to the ledger. A blank is the caller's default, returned as $blank.
// Returns [value, error]; error is '' when the figure is usable.
function books_figure(array $b, $key, $label, $min, $max = null, $blank = null) {
    $raw = trim((string)($b[$key] ?? ''));
    if ($raw === '') return [$blank, ''];
    if (!is_numeric($raw) || !is_finite((float)$raw)) return [null, $label . ' must be a number.'];
    $v = (float)$raw;
    if ($v < $min) return [null, $label . ($min == 0 ? ' cannot be negative.' : ' must be at least ' . $min . '.')];
    if ($max !== null && $v > $max) return [null, $label . ' cannot be more than ' . $max . '.'];
    return [$v, ''];
}
// GST in India runs 0-28% (plus cess); 100 is a generous ceiling that still stops
// a mistyped 180 from becoming a tax figure on a legal document.
const BOOKS_GST_PCT_MAX = 100;

/** Net the customer actually pays after withholding TDS (total − TDS). */
function books_net_payable($inv) {
    return round((float)($inv['total'] ?? 0) - (float)($inv['tds_amount'] ?? 0), 2);
}

// ---- Reading ----------------------------------------------------------------
function books_invoice($id) {
    books_migrate();
    return books_invoice_with_bill_to(books_invoice_raw($id));
}
//  An invoice raised with a copy of who it was made out to (bill_snap = 1) reads
//  that copy; every invoice raised before then reads the customer record exactly
//  as it always did, so its print does not change (owner, 21 Nov 2026: D1/D3).
function books_invoice_with_bill_to($inv) {
    if (!$inv || (int) ($inv['bill_snap'] ?? 0) !== 1) return $inv;
    $inv['client_name'] = (string) $inv['bill_name'];
    $inv['client_gstin'] = (string) $inv['bill_gstin'];
    return $inv;
}
function books_invoice_raw($id) {
    return books_try(fn() => ops_one(
        "SELECT i.*, o.name office_name, COALESCE(bp.display_name, bp.legal_name) client_name, bp.gstin client_gstin
         FROM invoices i
         LEFT JOIN offices o ON o.id = i.office_id
         LEFT JOIN business_partners bp ON bp.id = i.partner_id
         WHERE i.id=?", [(int)$id]), null) ?: null;
}

function books_lines($invoiceId) {
    books_migrate();
    return books_try(fn() => ops_all(
        "SELECT l.*, j.job_code FROM invoice_lines l
         LEFT JOIN jobs j ON j.id = l.job_id
         WHERE l.invoice_id=? ORDER BY COALESCE(l.contract_number,''), l.seq, l.id", [(int)$invoiceId]));
}

// What has actually settled this invoice: cash allocated, TDS withheld, and
// credit notes against it. Kept in one place so ageing, the ledger and the
// invoice screen can never disagree about what is outstanding.
function books_settled($invoiceId) {
    books_migrate();
    $cash = (float)books_try(fn() => ops_val(
        "SELECT COALESCE(SUM(amount),0) FROM receipt_allocations WHERE invoice_id=? AND kind='CASH'", [(int)$invoiceId]), 0);
    $tds  = (float)books_try(fn() => ops_val(
        "SELECT COALESCE(SUM(amount),0) FROM receipt_allocations WHERE invoice_id=? AND kind='TDS'", [(int)$invoiceId]), 0);
    $cn   = (float)books_try(fn() => ops_val(
        "SELECT COALESCE(SUM(total),0) FROM credit_notes WHERE invoice_id=? AND status='ISSUED'", [(int)$invoiceId]), 0);
    $inv  = books_invoice($invoiceId);
    $total = $inv ? (float)$inv['total'] : 0.0;
    $out = round($total - $cash - $tds - $cn, 2);
    return ['total' => $total, 'cash' => $cash, 'tds' => $tds, 'credit' => $cn,
            'settled' => round($cash + $tds + $cn, 2), 'outstanding' => $out];
}

// Status follows the money rather than being typed. A rupee of tolerance,
// because a customer rounding a transfer must not leave an invoice for ever
// "part paid" by 40 paise.
function books_restatus($invoiceId) {
    $inv = books_invoice($invoiceId);
    if (!$inv || in_array($inv['status'], ['DRAFT', 'CANCELLED'], true)) return;
    $s = books_settled($invoiceId);
    $status = $s['outstanding'] <= 1.0 ? 'PAID' : ($s['settled'] > 0 ? 'PART_PAID' : 'ISSUED');
    if ($status !== $inv['status'])
        db()->prepare("UPDATE invoices SET status=?, updated_at=? WHERE id=?")
           ->execute([$status, date('c'), (int)$invoiceId]);
    books_mirror_to_jobs($invoiceId);
}

// ---- Writing ----------------------------------------------------------------
// ---------------------------------------------------------------------------
//  What the invoice already knows before anybody types
//
//  The complaint that produced this: the invoice form asked for the PO number,
//  the contract number, the payment terms and the credit days as four empty
//  boxes — on an invoice raised against work that already carries all four.
//  Somebody looks them up, types them again, and gets one of them wrong; the
//  customer's accounts department then disputes the invoice over a PO number
//  that was correct in the system all along.
//
//  So: derive them, show where each came from, and let a person overrule any of
//  it. Deliberately conservative — a value is only offered when the work AGREES
//  on it. Three jobs quoting three different contract numbers is a real fact
//  about the month, and silently picking the first would be a lie.
// ---------------------------------------------------------------------------
//  The branch a new invoice starts on (owner, 27 Nov 2026, GD-04): the client's own billing
//  branch, else the branch of the person raising it. Only a starting choice — it can be changed.
function books_default_office_for($partnerId) {
    $pid = (int)$partnerId;
    $active = fn($id) => $id > 0 && (int)books_try(fn() => ops_val("SELECT id FROM offices WHERE id=? AND is_active=1", [(int)$id]), 0) > 0;
    if ($pid) {
        $cb = (int)books_try(fn() => ops_val("SELECT home_branch_id FROM business_partners WHERE id=?", [$pid]), 0);
        if ($active($cb)) return $cb;
    }
    $mine = (int)(current_user()['home_office_id'] ?? 0);
    return $active($mine) ? $mine : 0;
}
//  The branch money received from a customer starts on (owner, 28 Nov 2026: "let the default
//  branch be selected that is used while invoicing"): the branch that raised this customer's
//  unpaid invoices, when they all agree on one; else the new-invoice rule above (the customer's
//  billing branch, else the person's own). Returns [office_id, why] — why: 'invoices' | 'default' | ''.
function books_receipt_default_office($partnerId) {
    $pid = (int)$partnerId;
    if ($pid) {
        $offs = array_values(array_unique(array_filter(array_map('intval', array_column(books_try(fn() => ops_all(
            "SELECT office_id FROM invoices WHERE partner_id=? AND status IN ('ISSUED','PART_PAID') AND COALESCE(office_id,0)<>0",
            [$pid]), []) ?: [], 'office_id')))));
        if (count($offs) === 1 && (int)books_try(fn() => ops_val("SELECT id FROM offices WHERE id=? AND is_active=1", [$offs[0]]), 0) > 0)
            return [$offs[0], 'invoices'];
    }
    $d = books_default_office_for($pid);
    return [$d, $d ? 'default' : ''];
}
//  This client's contracts, newest first, for the invoice's contract drop-down (GD-05).
function books_partner_contracts($partnerId) {
    return books_try(fn() => ops_all(
        "SELECT id, contract_number, title, value, start_date, end_date, is_active FROM partner_contracts
         WHERE partner_id=? AND COALESCE(contract_number,'')<>'' ORDER BY is_active DESC, id DESC", [(int)$partnerId]), []) ?: [];
}

function books_carry_for($partnerId, array $jobIds = []) {
    books_migrate();
    $out = ['contract_number'=>'', 'po_number'=>'', 'payment_terms'=>'', 'credit_days'=>'',
            'from'=>[], 'conflict'=>[]];
    $pid = (int)$partnerId;
    if (!$pid) return $out;

    // Client-level agreement comes first: it is what was negotiated, and it
    // applies whether or not any work has been done yet.
    $p = ops_one("SELECT * FROM business_partners WHERE id=?", [$pid]);
    if ($p) {
        if (trim((string)($p['payment_terms'] ?? '')) !== '') {
            $out['payment_terms'] = (string)$p['payment_terms'];
            $out['from']['payment_terms'] = 'this customer\'s agreed terms';
        }
        if ((int)($p['credit_days'] ?? 0) > 0) {
            $out['credit_days'] = (int)$p['credit_days'];
            $out['from']['credit_days'] = 'this customer\'s agreed credit period';
        }
    }

    // Then the work itself. Restricted to the jobs actually going on the
    // invoice when the caller knows them, so ticking a different set changes
    // the answer rather than quietly keeping the old one.
    $jobs = books_billable_jobs($pid, 300);
    if ($jobIds) {
        $want = array_map('intval', $jobIds);
        $jobs = array_values(array_filter($jobs, fn($j) => in_array((int)$j['id'], $want, true)));
    }
    if (!$jobs) return $out;

    $ids = implode(',', array_map(fn($j) => (int)$j['id'], $jobs));
    $rows = books_try(fn() => ops_all(
        "SELECT j.contract_number AS j_contract, c.contract_number AS c_contract, c.po_id
         FROM jobs j LEFT JOIN calls c ON c.id = j.call_id WHERE j.id IN ($ids)"), []);

    $contracts = $pos = [];
    foreach ($rows as $r) {
        $cn = trim((string)($r['j_contract'] ?: $r['c_contract']));
        if ($cn !== '') $contracts[$cn] = true;
        $po = (int)($r['po_id'] ?? 0);
        if ($po) $pos[$po] = true;
    }

    if (count($contracts) === 1) {
        $out['contract_number'] = array_key_first($contracts);
        $out['from']['contract_number'] = 'the work on this invoice';
    } elseif (count($contracts) > 1) {
        // Say so rather than choose. This usually means the tick list spans two
        // contracts, which is a decision for a person and often two invoices.
        $out['conflict']['contract_number'] = array_keys($contracts);
    }

    if (count($pos) === 1) {
        $poId = (int)array_key_first($pos);
        $num = books_try(fn() => ops_val("SELECT po_number FROM partner_purchase_orders WHERE id=?", [$poId]), '');
        if (trim((string)$num) !== '') {
            $out['po_number'] = (string)$num;
            $out['from']['po_number'] = 'the purchase order the work was raised against';
        }
    } elseif (count($pos) > 1) {
        $out['conflict']['po_number'] = ['more than one purchase order'];
    }
    return $out;
}

function books_invoice_create(array $b) {
    books_migrate();
    $pid = (int)($b['partner_id'] ?? 0);
    if (!$pid) return ['err' => 'Choose the customer this invoice is for.'];
    $off = (int)($b['office_id'] ?? 0) ?: null;
    // A draft with no branch has no numbering series and cannot be issued — the
    // "No branch is set" dead end. When the caller has not resolved one (a manual
    // invoice, or a job that carried no office anywhere), fall back to the branch
    // the user is acting in, so a draft is never born stranded. It stays editable
    // on the invoice screen, so this is a sensible default, not a lock-in.
    if (!$off) {
        $home = (int)(current_user()['home_office_id'] ?? 0);
        if ($home && books_try(fn() => ops_val("SELECT id FROM offices WHERE id=? AND is_active=1", [$home]), 0)) $off = $home;
    }
    if (!$off) {
        // The client's own billing branch — set on the customer profile — so every
        // invoice for that client is raised from the right branch automatically.
        // Queried directly (the partner row is fetched a few lines below).
        $cb = (int)books_try(fn() => ops_val("SELECT home_branch_id FROM business_partners WHERE id=?", [$pid]), 0);
        if ($cb && books_try(fn() => ops_val("SELECT id FROM offices WHERE id=? AND is_active=1", [$cb]), 0)) $off = $cb;
    }
    if (!$off) {
        // Single-branch install (or a caller with no branch context — a marketplace
        // voucher, a portal approval, a user whose home office isn't set): default to
        // the one active office, so a draft is never stranded on "No branch is set".
        // Only when there is EXACTLY one active office; a multi-branch company still
        // chooses its billing branch on the invoice screen.
        $active = books_try(fn() => ops_all("SELECT id FROM offices WHERE is_active=1 ORDER BY id"), []);
        if (is_array($active) && count($active) === 1) $off = (int)$active[0]['id'];
    }
    $p = ops_one("SELECT * FROM business_partners WHERE id=?", [$pid]);
    if (!$p) return ['err' => 'That customer no longer exists.'];

    $date = trim((string)($b['invoice_date'] ?? '')) ?: date('Y-m-d');
    $days = (int)($b['credit_days'] ?? 0);
    $due  = trim((string)($b['due_date'] ?? ''));
    if ($due === '') $due = $days > 0 ? date('Y-m-d', strtotime($date . " +$days days")) : $date;

    //  Where the customer is billed (owner, 21 Nov 2026: D1). Given on the form,
    //  else the location its quotation / contract names, else the main one.
    $locId = 0;
    if (function_exists('custid_location_id_for')) {
        $locId = custid_location_id_for($pid, (int) ($b['billing_address_id'] ?? 0))
              ?: custid_default_location($pid, (int) ($b['quotation_id'] ?? 0), (string) ($b['contract_number'] ?? ''));
    }
    $loc = ($locId && function_exists('custid_location')) ? custid_location($pid, $locId) : null;
    $igst = books_is_igst($pid, $off, $locId);
    $u = current_user();
    db()->prepare("INSERT INTO invoices
        (invoice_no,series,fy,kind,partner_id,partner_name,office_id,sbu,invoice_date,due_date,
         payment_terms,credit_days,place_of_supply,supplier_state,gstin,is_igst,
         po_number,contract_number,quotation_id,status,notes,created_by,created_at,updated_at)
        VALUES (NULL,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'DRAFT',?,?,?,?)")
      ->execute([
        books_series($off), current_fy(), (string)($b['kind'] ?? 'TAX'), $pid,
        (string)($p['display_name'] ?: $p['legal_name']), $off, (string)($b['sbu'] ?? ''),
        $date, $due, (string)($b['payment_terms'] ?? ''), $days,
        books_their_state($pid, $locId), books_our_state($off), $loc ? (string) $loc['gstin'] : (string)$p['gstin'], $igst,
        (string)($b['po_number'] ?? ''), (string)($b['contract_number'] ?? ''),
        (int)($b['quotation_id'] ?? 0) ?: null,
        (string)($b['notes'] ?? ''), $u ? user_name($u) : '', date('c'), date('c')]);
    $id = (int)db()->lastInsertId();
    books_try(fn() => db()->prepare("UPDATE invoices SET supplier_gstin=? WHERE id=?")->execute([books_our_gstin($off), $id]), null);
    //  The copy of who it is made out to — name, GSTIN, state, address — so a later
    //  edit of the customer never rewrites this bill (refreshed while a draft).
    if (function_exists('custid_invoice_snapshot')) {
        books_try(fn() => db()->prepare("UPDATE invoices SET billing_address_id=? WHERE id=?")->execute([$locId, $id]), null);
        books_try(fn() => custid_invoice_snapshot($id), null);
    }
    // Optional TDS rate (the customer's withholding) and marketplace-voucher
    // provenance — additive columns, set here so callers need not touch the header
    // INSERT. Both default to 0/unset for an ordinary manual invoice.
    $tdsPct = max(0, (float)($b['tds_pct'] ?? 0));
    $vId    = (int)($b['voucher_id'] ?? 0);
    if ($tdsPct > 0 || $vId > 0) {
        db()->prepare("UPDATE invoices SET tds_pct=?, voucher_id=? WHERE id=?")->execute([$tdsPct, $vId, $id]);
        if ($tdsPct > 0) books_recalc($id);   // stamp tds_amount even before any line
    }
    if (function_exists('act_log')) act_log('INVOICE', $id, 'CREATED', 'Draft invoice started for ' . ($p['display_name'] ?: $p['legal_name']));
    return ['id' => $id];
}

/** The invoice already raised from a marketplace voucher, if any (idempotency). */
function books_invoice_for_voucher($voucherId) {
    books_migrate();
    return (int)books_try(fn() => ops_val("SELECT id FROM invoices WHERE voucher_id=? ORDER BY id LIMIT 1", [(int)$voucherId]), 0);
}

// Set (or change) the billing branch on a DRAFT invoice. This is what clears
// "No branch is set": the branch decides the numbering series, and — with the
// company's own state — whether tax is CGST+SGST or IGST, so both are recomputed
// here. Refused once the invoice is issued, because the number is already drawn
// from the old series.
function books_set_office($invoiceId, $officeId) {
    books_migrate();
    $inv = books_invoice($invoiceId);
    if (!$inv) return 'That invoice no longer exists.';
    if ($inv['status'] !== 'DRAFT') return 'The branch is fixed once the invoice is issued — its number comes from that branch\'s series.';
    $off = (int)$officeId;
    if (!$off || !books_try(fn() => ops_val("SELECT id FROM offices WHERE id=? AND is_active=1", [$off]), 0))
        return 'Choose an active branch to bill from.';
    //  The place of supply and the buyer GSTIN follow where the customer is billed,
    //  so the three never drift apart (owner, 21 Nov 2026: D1).
    $locId = function_exists('custid_location_id_for') ? custid_location_id_for((int) $inv['partner_id'], (int) ($inv['billing_address_id'] ?? 0)) : 0;
    $igst = books_is_igst((int)$inv['partner_id'], $off, $locId);
    db()->prepare("UPDATE invoices SET office_id=?, series=?, is_igst=?, supplier_state=?, updated_at=? WHERE id=?")
       ->execute([$off, books_series($off), $igst, books_our_state($off), date('c'), (int)$inv['id']]);
    if ($locId && function_exists('custid_location') && ($loc = custid_location((int) $inv['partner_id'], $locId)))
        db()->prepare("UPDATE invoices SET place_of_supply=?, gstin=? WHERE id=?")->execute([(string) $loc['state_code'], (string) $loc['gstin'], (int) $inv['id']]);
    if (function_exists('custid_invoice_snapshot')) books_try(fn() => custid_invoice_snapshot((int) $inv['id']), null);
    books_try(fn() => db()->prepare("UPDATE invoices SET supplier_gstin=? WHERE id=?")->execute([books_our_gstin($off), (int)$inv['id']]), null);
    if (function_exists('act_log')) act_log('INVOICE', (int)$inv['id'], 'BRANCH_SET', 'Billing branch set');
    return '';
}

function books_line_add($invoiceId, array $b) {
    books_migrate();
    $inv = books_invoice($invoiceId);
    if (!$inv) return 'That invoice no longer exists.';
    if ($inv['status'] !== 'DRAFT') return 'An issued invoice cannot gain a line. Raise a credit note, or cancel it if nothing has happened against it.';
    $desc = trim((string)($b['description'] ?? ''));
    $job  = (int)($b['job_id'] ?? 0) ?: null;
    if ($desc === '' && !$job) return 'Say what the line is for, or pick the ' . Tl('job') . ' it bills.';

    // Billing a deputation: take its figures rather than asking somebody to
    // re-key them, which is where the two versions of a number come from.
    $callId = null;
    if ($job) {
        $j = ops_one("SELECT j.*, c.id call_id, c.client_id call_client_id, c.contract_number, c.billable_value, c.billable_rate, c.billable_qty, c.billable_basis
                      FROM jobs j LEFT JOIN calls c ON c.id = j.call_id WHERE j.id=?", [$job]);
        if (!$j) return 'That ' . Tl('job') . ' no longer exists.';
        // A job is billed to the customer it was done for (Sales audit SA-36).
        if (!empty($inv['partner_id']) && !empty($j['call_client_id']) && (int)$j['call_client_id'] !== (int)$inv['partner_id']) {
            $for = (string) ops_val("SELECT COALESCE(NULLIF(display_name,''), legal_name) FROM business_partners WHERE id=?", [(int)$j['call_client_id']]);
            return TH('job') . ' ' . $j['job_code'] . ' was done for ' . ($for ?: 'another ' . Tl('client')) . ' — it cannot go on this ' . Tl('client') . "'s invoice.";
        }
        //  Owner, 5 Dec 2026 (E1): with the strict invoice gate on, a deputation goes on an invoice
        //  only when every report on it is issued — on this route too (Money → + New invoice → add
        //  line), not only from the deputation's own button. Period billing and the finance / admin
        //  override still bill an open deputation; the report rule applies to them as well.
        $byU = function_exists('billunit_job') && ($bj = billunit_job($job)) && billunit_basis($bj) !== '' && !billunit_job_billed_whole($job, (int)$invoiceId);
        $openOk = $byU || (function_exists('is_master') && is_master()) || (function_exists('can') && can('finance.reconcile'));
        if (function_exists('invoice_readiness_block') && ($why = invoice_readiness_block($j, $openOk)) !== '') return TH('job') . ' ' . $j['job_code'] . ': ' . $why;
        // A job billed by its man-days / man-month periods goes on the invoice as its
        // DUE units, one line each (lib/billunits.php) — so no day or month can ever
        // be billed twice, and an open job can be billed for what is already due.
        if ($byU) {
            $r = billunit_add_job_units((int)$invoiceId, $job);
            return $r['err'];
        }
        // §INV-2 — a job can be billed only once it is closed on its last day (a
        // multi-day job cannot close before then). A master or finance user may
        // override to raise the invoice mid-inspection.
        $canBillOpen = (function_exists('is_master') && is_master()) || (function_exists('can') && can('finance.reconcile'));
        if (empty($j['closed_flag']) && !$canBillOpen) {
            return TH('job') . ' ' . $j['job_code'] . ' is not closed yet — bill it once the inspection is completed on its last day. '
                 . '(A finance user or admin can override to bill in between.)';
        }
        if (books_job_invoiced($job, (int)$invoiceId)) return TH('job') . ' ' . $j['job_code'] . ' is already on another invoice.';
        $callId = $j['call_id'] ? (int)$j['call_id'] : null;
        if ($desc === '') $desc = 'Inspection services — ' . $j['job_code'];
        // Fall through zero-but-set figures to the next source. A truthiness test
        // (`?:`) breaks on MySQL, where an empty DECIMAL comes back as the string
        // '0.00' — which is truthy, so the rate would lock to 0 and the invoice
        // would total nothing. Compare as numbers so 0 really means "not set".
        if (($b['rate'] ?? '') === '') {
            $rate = (float)($j['billable_rate'] ?? 0);
            if ($rate <= 0) $rate = (float)($j['invoice_value'] ?? 0);
            if ($rate <= 0) $rate = (float)($j['billable_value'] ?? 0);
            $b['rate'] = $rate;
        }
        // This job's own share of its work order (SA-15): by the man-day, its own
        // man-days, never the whole order's.
        $share = function_exists('job_billable_share') ? job_billable_share($j) : ['qty' => (float)($j['billable_qty'] ?? 0)];
        if (($b['qty'] ?? '') === '')  $b['qty']  = ((float)$share['qty'] > 0) ? (float)$share['qty'] : 1.0;
    }
    // The figures, whether typed or taken off the job. A negative line is not a
    // discount here: lower the rate on a draft, or raise a credit note against an
    // issued invoice -- both leave a record that a negative line would not.
    [$qty,  $e] = books_figure($b, 'qty',  'Quantity', 0, null, 1.0);   if ($e !== '') return $e;
    if ($qty <= 0) return 'Quantity must be more than zero.';
    [$rate, $e] = books_figure($b, 'rate', 'Rate', 0, null, 0.0);       if ($e !== '') return $e;
    [$gst,  $e] = books_figure($b, 'gst_pct', 'GST %', 0, BOOKS_GST_PCT_MAX, books_default_gst()); if ($e !== '') return $e;
    $seq = (int)books_try(fn() => ops_val("SELECT COALESCE(MAX(seq),0) FROM invoice_lines WHERE invoice_id=?", [(int)$invoiceId]), 0) + 1;
    $lineContract = trim((string)(($b['contract_number'] ?? '') ?: (isset($j) ? ($j['contract_number'] ?? '') : '')));
    db()->prepare("INSERT INTO invoice_lines (invoice_id,seq,job_id,call_id,description,hsn_sac,qty,unit,rate,gst_pct,contract_number)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?)")
       ->execute([(int)$invoiceId, $seq, $job, $callId, $desc,
                  trim((string)($b['hsn_sac'] ?? '')) ?: books_default_sac(), $qty,
                  mb_substr(trim((string)($b['unit'] ?? '')), 0, 20), $rate, $gst, $lineContract]);
    books_recalc($invoiceId);
    return '';
}

function books_line_delete($lineId) {
    books_migrate();
    $ln = books_try(fn() => ops_one("SELECT * FROM invoice_lines WHERE id=?", [(int)$lineId]), null);
    if (!$ln) return 'That line has already gone.';
    $inv = books_invoice((int)$ln['invoice_id']);
    if (!$inv || $inv['status'] !== 'DRAFT') return 'An issued invoice cannot lose a line. Raise a credit note instead.';
    db()->prepare("DELETE FROM invoice_lines WHERE id=?")->execute([(int)$lineId]);
    books_recalc((int)$ln['invoice_id']);
    return '';
}

// Is this deputation already billed? Checked before a line is added, because
// billing the same work twice is the mistake a customer notices.
function books_job_invoiced($jobId, $exceptInvoice = 0) {
    books_migrate();
    return (int)books_try(fn() => ops_val(
        "SELECT COUNT(*) FROM invoice_lines l JOIN invoices i ON i.id = l.invoice_id
         WHERE l.job_id=? AND i.status <> 'CANCELLED' AND i.id <> ?",
        [(int)$jobId, (int)$exceptInvoice]), 0) > 0;
}
// §INV-1 — the real (books) invoices raised against a job, drafts included, so a
// raised invoice shows on the job at once instead of looking like nothing happened.
function books_invoices_for_job($jobId) {
    books_migrate();
    return books_try(fn() => ops_all(
        "SELECT DISTINCT i.id, i.invoice_no, i.status, i.total, i.invoice_date
         FROM invoices i JOIN invoice_lines l ON l.invoice_id=i.id
         WHERE l.job_id=? AND COALESCE(i.status,'')<>'CANCELLED' ORDER BY i.id DESC",
        [(int)$jobId]), []);
}

// What stops an invoice being issued. A list, because telling somebody one
// problem at a time is how a five-minute job takes half an hour.
function books_issue_missing(array $inv) {
    $why = [];
    if ($inv['status'] !== 'DRAFT') $why[] = 'It is already ' . strtolower(INV_STATUS[$inv['status']] ?? $inv['status']) . '.';
    $lines = books_lines((int)$inv['id']);
    if (!$lines) $why[] = 'It has no lines, so there is nothing to charge for.';
    if ((float)$inv['total'] <= 0 && $lines) $why[] = 'It totals nothing. Check the rates.';
    if (trim((string)$inv['invoice_date']) === '') $why[] = 'It has no date.';
    if (trim((string)$inv['place_of_supply']) === '' && trim((string)($inv['client_gstin'] ?? '')) === '')
        $why[] = 'The place of supply is unknown, so CGST/SGST against IGST is a guess. Set the customer\'s GSTIN or state.';
    //  D3 (owner, 21 Nov 2026): a customer with no GSTIN and PAN — and no reason
    //  recorded for not having them — is asked for them at its next invoice.
    if (!empty($inv['partner_id']) && function_exists('custid_complete')) {
        custid_migrate();
        $cp = ops_one("SELECT * FROM business_partners WHERE id=?", [(int) $inv['partner_id']]);
        if ($cp && !custid_complete($cp)) $why[] = custid_missing_words($cp);
    }
    if (!$inv['office_id']) $why[] = 'No branch is set, so it has no numbering series.';
    //  Owner, 5 Dec 2026 (answer C4): "Executing office can only raise invoice in case it is
    //  also contracting office. In no other case executing office can raise invoice." A
    //  deputation one office carried out for another is invoiced from the branch that holds
    //  the contract — the invoice's branch must be that office.
    if ($inv['office_id'] && function_exists('job_money')) {
        $seen = [];
        foreach ($lines as $ln) {
            $jid = (int)($ln['job_id'] ?? 0); if (!$jid || isset($seen[$jid])) continue; $seen[$jid] = 1;
            $jb = ops_one("SELECT * FROM jobs WHERE id=?", [$jid]); if (!$jb) continue;
            $m = job_money($jb); $hold = (int)($m['contracting_office_id'] ?? 0);
            if (!empty($m['cross']) && $hold && (int)$inv['office_id'] !== $hold) {
                $hn = (string)(ops_val("SELECT name FROM offices WHERE id=?", [$hold]) ?: 'the contracting office');
                $why[] = $jb['job_code'] . ' was contracted by ' . $hn . ', so only ' . $hn . ' raises its invoice. Change this invoice\'s branch to ' . $hn . ', or take that line off.';
            }
        }
    }
    //  Owner, 27 Nov 2026: with our own state unknown, CGST+SGST against IGST would be a guess — the
    //  comment on books_is_igst() always promised this refusal; now it is made.
    if (books_our_state(!empty($inv['office_id']) ? (int)$inv['office_id'] : null) === '')
        $why[] = 'Our own state is not known, so CGST+SGST against IGST would be a guess. ' . books_our_state_where(!empty($inv['office_id']) ? (int)$inv['office_id'] : null);
    return $why;
}

function books_issue($invoiceId) {
    books_migrate();
    $inv = books_invoice($invoiceId);
    if (!$inv) return 'That invoice no longer exists.';
    //  A draft started while our state was still unknown (or before it changed) takes the state as it
    //  is now, at the moment it is issued — the issued copy then never changes (owner, 27 Nov 2026).
    if ($inv['status'] === 'DRAFT') { books_refresh_our_state($inv); $inv = books_invoice($invoiceId); }
    $why = books_issue_missing($inv);
    if ($why) return implode(' ', $why);
    //  The copy of who it is made out to is taken once more as it is issued; from
    //  then on the print reads only the copy (owner, 21 Nov 2026: D1).
    if (function_exists('custid_invoice_snapshot')) books_try(fn() => custid_invoice_snapshot((int) $inv['id']), null);

    $series = (string)$inv['series'] ?: books_series((int)$inv['office_id']);
    $fy = (string)$inv['fy'] ?: current_fy();
    $u = current_user();
    // Allocate + write under a retry: with the UNIQUE index on invoice_no now in
    // place, a concurrent Issue that grabbed the same number makes THIS write fail
    // — so we re-allocate (books_next_number will see the winner's row and take the
    // next) rather than commit a duplicate. Read-max alone could not guarantee this.
    $no = '';
    for ($attempt = 0; ; $attempt++) {
        $no = books_next_number('invoices', 'invoice_no', $series, $fy);
        try {
            db()->prepare("UPDATE invoices SET invoice_no=?, status='ISSUED', issued_at=?, issued_by=?, updated_at=? WHERE id=?")
               ->execute([$no, date('c'), $u ? user_name($u) : '', date('c'), (int)$invoiceId]);
            break;                                  // committed with a unique number
        } catch (Throwable $e) {
            if ($attempt >= 8) return 'Could not allocate a unique invoice number — the series is busy. Please try again.';
            // else: another Issue won this number; loop to re-allocate the next one.
        }
    }
    books_mirror_to_jobs($invoiceId);
    // The invoice decides BILLED for every billing unit on it, at once (not on
    // the next manual sync).
    if (function_exists('billunit_after_invoice_change')) try { billunit_after_invoice_change((int)$invoiceId); } catch (Throwable $e) {}
    //  XC-05 (owner, 5 Dec 2026): the inter-office credit of every cross-office deputation on
    //  this invoice is booked now, by itself, on the invoice date (lib/ioc.php).
    if (function_exists('ioc_book_invoice')) try { ioc_book_invoice((int)$invoiceId); } catch (Throwable $e) {}
    // If the customer has connected MGH Books, the issued invoice is the billable
    // event that flows across. A no-op when not connected — the ERP keeps its own.
    if (function_exists('books_bridge_on_invoice_issued')) try { books_bridge_on_invoice_issued((int)$invoiceId); } catch (Throwable $e) {}
    if (function_exists('act_log')) act_log('INVOICE', (int)$invoiceId, 'ISSUED', 'Invoice ' . $no . ' issued for ' . fmoney($inv['total']));
    return '';
}

// Cancelling keeps the row and the number, so the series has no hole. It is
// refused once money or a credit note has touched it — at that point the
// correction is a credit note, which is a record rather than an erasure.
function books_cancel($invoiceId, $reason) {
    books_migrate();
    $inv = books_invoice($invoiceId);
    if (!$inv) return 'That invoice no longer exists.';
    if ($inv['status'] === 'CANCELLED') return 'It is already cancelled.';
    if (trim((string)$reason) === '') return 'Say why it is being cancelled — this is the only record of it.';
    $s = books_settled($invoiceId);
    if ($s['settled'] > 0)
        return 'Money or a credit note has already been recorded against this invoice. Raise a credit note instead — cancelling would erase a settled entry.';
    $u = current_user();
    db()->prepare("UPDATE invoices SET status='CANCELLED', cancelled_at=?, cancelled_by=?, cancel_reason=?, updated_at=? WHERE id=?")
       ->execute([date('c'), $u ? user_name($u) : '', substr(trim((string)$reason), 0, 400), date('c'), (int)$invoiceId]);
    books_unmirror_jobs($invoiceId);
    // Controlled reversal: what this invoice billed goes back to be billed, so a
    // cancelled invoice never makes earned work disappear.
    if (function_exists('billunit_after_invoice_change')) try { billunit_after_invoice_change((int)$invoiceId); } catch (Throwable $e) {}
    //  XC-05: whatever inter-office credit this invoice booked is taken back with it.
    if (function_exists('ioc_reverse_invoice')) try { ioc_reverse_invoice((int)$invoiceId, $reason); } catch (Throwable $e) {}
    if (function_exists('act_log')) act_log('INVOICE', (int)$invoiceId, 'CANCELLED', 'Cancelled: ' . $reason);
    return '';
}

// ---- Keeping the old job columns true --------------------------------------
// Profitability, the MIS and the money desk all read jobs.invoice_*. They keep
// working because issuing writes back. This is a mirror, not a second truth:
// nothing else ever writes these from today on.
function books_mirror_to_jobs($invoiceId) {
    $inv = books_invoice($invoiceId);
    if (!$inv || $inv['status'] === 'DRAFT') return;
    foreach (books_lines($invoiceId) as $ln) if (!empty($ln['job_id'])) books_job_remirror((int)$ln['job_id']);
}

function books_unmirror_jobs($invoiceId) {
    foreach (books_lines($invoiceId) as $ln) if (!empty($ln['job_id'])) books_job_remirror((int)$ln['job_id']);
}

// One job's invoice columns, recomputed from EVERY issued (not cancelled) invoice
// line it has. A job billed month by month has several invoices: the columns hold
// their sum and the latest number, never just whichever invoice was touched last
// (which made October's bill vanish from profit the moment November's was issued).
// A job with one invoice gets exactly the figures it always did.
function books_job_remirror($jobId) {
    $rows = books_try(fn() => ops_all(
        "SELECT l.line_total, i.id inv_id, i.invoice_no, i.invoice_date, i.due_date
         FROM invoice_lines l JOIN invoices i ON i.id=l.invoice_id
         WHERE l.job_id=? AND i.status NOT IN ('DRAFT','CANCELLED') ORDER BY i.id", [(int)$jobId]), []) ?: [];
    if (!$rows) {
        books_try(fn() => db()->prepare(
            "UPDATE jobs SET invoice_raised=0, invoice_number='', invoice_date='', invoice_due_date='',
             invoice_amount=0, payment_received=0, payment_amount=0, payment_date='' WHERE id=?")
           ->execute([(int)$jobId]), null);
        return;
    }
    $total = 0.0; $paidAmt = 0.0; $allPaid = true; $lastPaid = ''; $settled = [];
    foreach ($rows as $r) {
        $total += (float)$r['line_total'];
        $iid = (int)$r['inv_id'];
        if (!isset($settled[$iid])) { $st = books_settled($iid); $settled[$iid] = $st['outstanding'] <= 1.0; }
        if ($settled[$iid]) { $paidAmt += (float)$r['line_total']; $d = (string)books_last_receipt_date($iid); if ($d > $lastPaid) $lastPaid = $d; }
        else $allPaid = false;
    }
    $last = end($rows);
    books_try(fn() => db()->prepare(
        "UPDATE jobs SET invoice_raised=1, invoice_number=?, invoice_date=?, invoice_due_date=?,
         invoice_amount=?, payment_received=?, payment_amount=?, payment_date=? WHERE id=?")
       ->execute([(string)$last['invoice_no'], (string)$last['invoice_date'], (string)$last['due_date'],
                  round($total, 2), $allPaid ? 1 : 0, round($paidAmt, 2), $allPaid ? $lastPaid : '',
                  (int)$jobId]), null);
}

function books_last_receipt_date($invoiceId) {
    return (string)books_try(fn() => ops_val(
        "SELECT MAX(r.receipt_date) FROM receipt_allocations a JOIN receipts r ON r.id = a.receipt_id
         WHERE a.invoice_id=?", [(int)$invoiceId]), '');
}

// ---- Receipts ---------------------------------------------------------------
function books_receipt_create(array $b) {
    books_migrate();
    $pid = (int)($b['partner_id'] ?? 0);
    if (!$pid) return ['err' => 'Say who the money came from.'];
    // Each figure on its own: a negative amount with a positive TDS used to pass
    // the "nothing" test and land a negative receipt in the ledger.
    [$amt, $e] = books_figure($b, 'amount',       'The amount',   0, null, 0.0); if ($e !== '') return ['err' => $e];
    [$tds, $e] = books_figure($b, 'tds_amount',   'TDS',          0, null, 0.0); if ($e !== '') return ['err' => $e];
    [$chg, $e] = books_figure($b, 'bank_charges', 'Bank charges', 0, null, 0.0); if ($e !== '') return ['err' => $e];
    if ($amt <= 0 && $tds <= 0) return ['err' => 'A receipt of nothing is not a receipt.'];
    $p = ops_one("SELECT * FROM business_partners WHERE id=?", [$pid]);
    if (!$p) return ['err' => 'That customer no longer exists.'];
    $u = current_user();
    $no = books_next_number('receipts', 'receipt_no', 'RCP', current_fy());
    db()->prepare("INSERT INTO receipts (receipt_no,partner_id,partner_name,office_id,receipt_date,mode,reference,bank,
                   amount,tds_amount,bank_charges,notes,created_by,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
       ->execute([$no, $pid, (string)($p['display_name'] ?: $p['legal_name']),
                  (int)($b['office_id'] ?? 0) ?: (books_receipt_default_office((int)($b['partner_id'] ?? 0))[0] ?: null),
                  trim((string)($b['receipt_date'] ?? '')) ?: date('Y-m-d'),
                  (string)($b['mode'] ?? 'NEFT'), (string)($b['reference'] ?? ''), (string)($b['bank'] ?? ''),
                  $amt, $tds, $chg, (string)($b['notes'] ?? ''),
                  $u ? user_name($u) : '', date('c')]);
    $id = (int)db()->lastInsertId();
    if (function_exists('act_log')) act_log('RECEIPT', $id, 'CREATED', 'Receipt ' . $no . ' — ' . fmoney($amt + $tds));
    // Flow the receipt to MGH Books when connected, so it matches the payment
    // against the invoice there. No-op when Books is off.
    if (function_exists('books_bridge_on_receipt')) { try { books_bridge_on_receipt($id); } catch (Throwable $e) {} }
    return ['id' => $id, 'no' => $no];
}

// Spread a receipt across invoices. Refuses to allocate more than arrived and
// more than the invoice owes — both are how a ledger stops balancing.
// Returns '' when everything asked for was matched, else the words for what was not
// (kept as a string for every existing caller; the screen uses books_allocate_report()).
function books_allocate($receiptId, array $rows) {
    $rep = books_allocate_report($receiptId, $rows);
    return $rep['tone'] === 'ok' ? '' : $rep['text'];
}

//  Owner, 27 Nov 2026 (GD-05): "it showed error at the top but also two in the list" — one press
//  can match some lines and refuse others, so the answer names, per invoice, what WAS matched (cash
//  and TDS) and what was NOT and why. tone: ok = all matched, part = some, none = nothing.
function books_allocate_report($receiptId, array $rows) {
    books_migrate();
    $r = books_try(fn() => ops_one("SELECT * FROM receipts WHERE id=?", [(int)$receiptId]), null);
    if (!$r) return ['tone' => 'none', 'text' => 'That receipt no longer exists.', 'matched' => [], 'refused' => []];
    $u = current_user(); $now = date('c');

    $freeCash = round((float)$r['amount'] - books_allocated($receiptId, 'CASH'), 2);
    $freeTds  = round((float)$r['tds_amount'] - books_allocated($receiptId, 'TDS'), 2);
    $matched = []; $refused = [];

    foreach ($rows as $invId => $vals) {
        $invId = (int)$invId;
        foreach (['CASH', 'TDS'] as $kind) {
            $amt = round((float)($vals[strtolower($kind)] ?? 0), 2);
            if ($amt <= 0) continue;
            $inv = books_invoice($invId);
            $what = ($kind === 'TDS' ? 'TDS ' : '') . fmoney($amt);
            if (!$inv) { $refused[] = 'Not matched: ' . $what . ' — that invoice no longer exists.'; continue; }
            $no = (string)($inv['invoice_no'] !== '' ? $inv['invoice_no'] : 'draft #' . $invId);
            $not = 'Not matched: ' . $what . ' to ' . $no . ' — ';
            if ($inv['status'] === 'CANCELLED') { $refused[] = $not . 'it is cancelled.'; continue; }
            if ($inv['status'] === 'DRAFT')     { $refused[] = $not . 'a draft invoice cannot take a payment; issue it first.'; continue; }
            if ((int)$inv['partner_id'] !== (int)$r['partner_id']) { $refused[] = $not . 'it belongs to another customer.'; continue; }

            $free = $kind === 'CASH' ? $freeCash : $freeTds;
            if ($amt > $free + 0.01) {
                $refused[] = $not . ($kind === 'CASH'
                    ? 'this receipt has ' . fmoney(max(0, $free)) . ' cash left; record the rest as its own receipt (Money in → + Record money received).'
                    : 'this receipt has ' . fmoney(max(0, $free)) . ' TDS left; if the customer withheld more, record a receipt with that TDS.');
                continue;
            }
            $owed = books_settled($invId)['outstanding'];
            if ($amt > $owed + 0.01) { $refused[] = $not . 'it only owes ' . fmoney($owed) . '.'; continue; }

            if (books_alloc_insert((int)$receiptId, $invId, $kind, $amt, $u ? user_name($u) : '', $now) < 1) {
                // The checks above passed a moment ago; the database says no now --
                // another allocation landed in between. Say so rather than overdraw.
                $refused[] = $not . 'someone else matched against it or this receipt a moment ago. Refresh and check what is still free.';
                continue;
            }
            if ($kind === 'CASH') $freeCash = round($freeCash - $amt, 2); else $freeTds = round($freeTds - $amt, 2);
            books_restatus($invId);
            if (!isset($matched[$invId])) $matched[$invId] = ['no' => $no, 'cash' => 0.0, 'tds' => 0.0];
            $matched[$invId][$kind === 'CASH' ? 'cash' : 'tds'] += $amt;
        }
    }
    $lines = [];
    foreach ($matched as $m)
        $lines[] = 'Matched ' . ($m['cash'] > 0 ? fmoney($m['cash']) : '') . ($m['cash'] > 0 && $m['tds'] > 0 ? ' + ' : '')
                 . ($m['tds'] > 0 ? 'TDS ' . fmoney($m['tds']) : '') . ' to ' . $m['no'] . '.';
    $refused = array_values(array_unique($refused));
    if (!$matched && !$refused) return ['tone' => 'none', 'text' => 'Nothing was allocated — every figure was blank or zero.', 'matched' => [], 'refused' => []];
    $tone = !$refused ? 'ok' : ($matched ? 'part' : 'none');
    return ['tone' => $tone, 'text' => implode(' ', array_merge($lines, $refused)), 'matched' => $lines, 'refused' => $refused];
}

//  Owner, 27 Nov 2026 (GD-05, "list of invoices with record payment details to directly feed the
//  payment"): record a payment against ONE invoice and match it in the same step. The receipt is
//  written by books_receipt_create() and matched by books_allocate_report() — the same code as Money
//  in, nothing copied. More than the invoice still owes is refused here (before any receipt is made);
//  such a payment goes through Money in, where the extra stays on the receipt to match later.
function books_invoice_pay($invoiceId, array $b) {
    books_migrate();
    $inv = books_invoice($invoiceId);
    if (!$inv) return ['err' => 'That invoice no longer exists.'];
    $no = (string)($inv['invoice_no'] !== '' ? $inv['invoice_no'] : 'draft #' . (int)$inv['id']);
    if (!in_array($inv['status'], ['ISSUED', 'PART_PAID'], true))
        return ['err' => $inv['status'] === 'DRAFT' ? 'A draft invoice cannot take a payment; issue it first.' : $no . ' is ' . strtolower(INV_STATUS[$inv['status']] ?? $inv['status']) . ' — there is nothing to pay on it.'];
    [$amt, $e] = books_figure($b, 'amount', 'The amount', 0, null, 0.0); if ($e !== '') return ['err' => $e];
    [$tds, $e] = books_figure($b, 'tds_amount', 'TDS', 0, null, 0.0);   if ($e !== '') return ['err' => $e];
    if ($amt <= 0 && $tds <= 0) return ['err' => 'Type the amount received.'];
    $owed = books_settled((int)$inv['id'])['outstanding'];
    if ($amt + $tds > $owed + 0.01)
        return ['err' => fmoney($amt) . ($tds > 0 ? ' + TDS ' . fmoney($tds) : '') . ' is more than ' . $no . ' still owes (' . fmoney($owed) . '). '
                       . 'To record more than this invoice owes, use Money in → + Record money received; the extra stays on the receipt to match later.'];
    $r = books_receipt_create([
        'partner_id' => (int)$inv['partner_id'], 'office_id' => (int)($inv['office_id'] ?? 0),
        'amount' => $amt, 'tds_amount' => $tds, 'receipt_date' => (string)($b['receipt_date'] ?? ''),
        'mode' => isset(RECEIPT_MODES[(string)($b['mode'] ?? '')]) ? (string)$b['mode'] : 'NEFT',
        'reference' => substr(trim((string)($b['reference'] ?? '')), 0, 120),
        'notes' => 'Recorded against ' . $no . '.',
    ]);
    if (!empty($r['err'])) return ['err' => $r['err']];
    $rep = books_allocate_report((int)$r['id'], [(int)$inv['id'] => ['cash' => $amt, 'tds' => $tds]]);
    $now = books_invoice((int)$inv['id']);
    $state = strtolower(INV_STATUS[$now['status'] ?? ''] ?? (string)($now['status'] ?? ''));
    if ($rep['tone'] !== 'ok')
        return ['id' => (int)$r['id'], 'no' => $r['no'], 'tone' => 'part',
                'text' => 'Receipt ' . $r['no'] . ' recorded, but not all of it could be matched: ' . $rep['text'] . ' Open the receipt to match the rest.'];
    return ['id' => (int)$r['id'], 'no' => $r['no'], 'tone' => 'ok',
            'text' => 'Receipt ' . $r['no'] . ' recorded. ' . implode(' ', $rep['matched']) . ' ' . $no . ' is now ' . $state . '.'];
}

//  Suggested figures for the match form, oldest invoice first: the receipt's free cash, then its
//  free TDS, each up to what the invoice still owes (owner, 27 Nov 2026 — TDS was easy to miss).
function books_allocate_suggest(array $open, $leftCash, $leftTds) {
    $out = []; $c = round((float)$leftCash, 2); $t = round((float)$leftTds, 2);
    foreach ($open as $o) {
        $owe = round((float)$o['outstanding'], 2);
        $cash = max(0, min($c, $owe)); $c = round($c - $cash, 2);
        $tds = max(0, min($t, round($owe - $cash, 2))); $t = round($t - $tds, 2);
        $out[(int)$o['id']] = ['cash' => (float)$cash, 'tds' => (float)$tds];
    }
    return $out;
}

// The allocation row is written by an INSERT that re-checks both ceilings --
// what is still free on the receipt and what the invoice still owes -- in the
// same statement. Two accounts users allocating the same receipt at the same
// moment each pass the PHP pre-checks on a stale read; here only one can win,
// because the database evaluates the condition against what is actually there.
// Returns the number of rows written: 1, or 0 when a ceiling would be crossed.
function books_alloc_insert($receiptId, $invoiceId, $kind, $amount, $by, $at) {
    $st = db()->prepare(
        "INSERT INTO receipt_allocations (receipt_id,invoice_id,kind,amount,allocated_by,allocated_at)
         SELECT r.id, ?, ?, ?, ?, ? FROM receipts r
         WHERE r.id=?
           AND (CASE WHEN ?='CASH' THEN r.amount ELSE r.tds_amount END)
               - COALESCE((SELECT SUM(a.amount) FROM receipt_allocations a WHERE a.receipt_id=r.id AND a.kind=?),0)
               + 0.01 >= (? + 0.0)
           AND (SELECT i.total FROM invoices i WHERE i.id=?)
               - COALESCE((SELECT SUM(a2.amount) FROM receipt_allocations a2 WHERE a2.invoice_id=?),0)
               - COALESCE((SELECT SUM(c.total) FROM credit_notes c WHERE c.invoice_id=? AND c.status='ISSUED'),0)
               + 0.01 >= (? + 0.0)");
    $st->execute([(int)$invoiceId, (string)$kind, round((float)$amount, 2), (string)$by, (string)$at,
                  (int)$receiptId, (string)$kind, (string)$kind, round((float)$amount, 2),
                  (int)$invoiceId, (int)$invoiceId, (int)$invoiceId, round((float)$amount, 2)]);
    return (int)$st->rowCount();
}

function books_allocated($receiptId, $kind = null) {
    $sql = "SELECT COALESCE(SUM(amount),0) FROM receipt_allocations WHERE receipt_id=?";
    $a = [(int)$receiptId];
    if ($kind) { $sql .= " AND kind=?"; $a[] = $kind; }
    return (float)books_try(fn() => ops_val($sql, $a), 0);
}

function books_unallocate($allocId) {
    books_migrate();
    $a = books_try(fn() => ops_one("SELECT * FROM receipt_allocations WHERE id=?", [(int)$allocId]), null);
    if (!$a) return 'That allocation has already gone.';
    db()->prepare("DELETE FROM receipt_allocations WHERE id=?")->execute([(int)$allocId]);
    books_restatus((int)$a['invoice_id']);
    return '';
}

// ---- Credit notes -----------------------------------------------------------
function books_credit_note(array $b) {
    books_migrate();
    $invId = (int)($b['invoice_id'] ?? 0);
    $inv = $invId ? books_invoice($invId) : null;
    if (!$inv) return ['err' => 'A credit note has to say which invoice it reduces.'];
    if ($inv['status'] === 'DRAFT') return ['err' => 'That invoice was never issued. Change the draft, or delete it.'];
    if ($inv['status'] === 'CANCELLED') return ['err' => 'That invoice is cancelled — there is nothing to credit.'];
    if (trim((string)($b['reason'] ?? '')) === '') return ['err' => 'Choose why the invoice is being reduced.'];

    $sub = (float)($b['subtotal'] ?? 0);
    if ($sub <= 0) return ['err' => 'Say how much is being credited, before tax.'];
    $owed = books_settled($invId)['outstanding'];

    [$pct, $e] = books_figure($b, 'gst_pct', 'GST %', 0, BOOKS_GST_PCT_MAX, books_default_gst());
    if ($e !== '') return ['err' => $e];
    $tax = round($sub * $pct / 100, 2);
    $c = $s = $i = 0.0;
    if ((int)$inv['is_igst'] === 1) $i = $tax; else { $c = round($tax / 2, 2); $s = $tax - $c; }
    $total = round($sub + $c + $s + $i, 2);
    // A credit note may not exceed the invoice — a customer cannot end up owed
    // money by a document that only ever charged them.
    if ($total > (float)$inv['total'] + 0.01)
        return ['err' => 'That is more than the invoice was for (' . fmoney($inv['total']) . ').'];
    // ...and the notes against one invoice may not, between them, exceed what it
    // still owes. $owed already nets off cash, TDS and every earlier credit note:
    // adding the earlier notes back (as this check once did) let an invoice be
    // credited again and again, each note under the total, until the customer
    // was owed several times the bill.
    if ($total > $owed + 0.01) {
        $prior = books_settled($invId)['credit'];
        return ['err' => 'Only ' . fmoney($owed) . ' is still outstanding on that invoice'
            . ($prior > 0 ? ' (credit notes already raised against it come to ' . fmoney($prior) . ')' : '') . '.'];
    }

    $u = current_user();
    $no = books_next_number('credit_notes', 'cn_no', 'CN', current_fy());
    // Written by an INSERT that re-checks the ceiling in the database (see
    // books_alloc_insert for why): two notes raised at the same moment cannot
    // both squeeze under it on a stale read.
    $wrote = books_cn_insert($invId, [
        'cn_no' => $no, 'fy' => current_fy(), 'partner_id' => (int)$inv['partner_id'], 'partner_name' => (string)$inv['partner_name'],
        'office_id' => $inv['office_id'] ? (int)$inv['office_id'] : null,
        'cn_date' => trim((string)($b['cn_date'] ?? '')) ?: date('Y-m-d'),
        'reason' => (string)$b['reason'], 'reason_note' => (string)($b['reason_note'] ?? ''),
        'subtotal' => $sub, 'cgst' => $c, 'sgst' => $s, 'igst' => $i, 'total' => $total,
        'created_by' => $u ? user_name($u) : '', 'created_at' => date('c')]);
    if ($wrote < 1)
        return ['err' => 'Another credit note was raised against this invoice a moment ago. Refresh and check what is still outstanding.'];
    $id = (int)db()->lastInsertId();
    books_restatus($invId);
    if (function_exists('act_log')) act_log('INVOICE', $invId, 'CREDIT', 'Credit note ' . $no . ' for ' . fmoney($total));
    // Flow the credit note to MGH Books when connected, so it reverses the invoice
    // there too. No-op when Books is off.
    if (function_exists('books_bridge_on_creditnote')) { try { books_bridge_on_creditnote($id); } catch (Throwable $e) {} }
    return ['id' => $id, 'no' => $no];
}

/** The credit-note row, written only if the invoice still owes at least its total. */
function books_cn_insert($invoiceId, array $r) {
    $st = db()->prepare(
        "INSERT INTO credit_notes (cn_no,fy,invoice_id,partner_id,partner_name,office_id,cn_date,reason,reason_note,
                                   subtotal,cgst,sgst,igst,total,status,created_by,created_at)
         SELECT ?,?,i.id,?,?,?,?,?,?,?,?,?,?,?,'ISSUED',?,? FROM invoices i
         WHERE i.id=? AND i.status IN ('ISSUED','PART_PAID','PAID')
           AND i.total
               - COALESCE((SELECT SUM(a.amount) FROM receipt_allocations a WHERE a.invoice_id=i.id),0)
               - COALESCE((SELECT SUM(c.total) FROM credit_notes c WHERE c.invoice_id=i.id AND c.status='ISSUED'),0)
               + 0.01 >= (? + 0.0)");
    $st->execute([$r['cn_no'], $r['fy'], $r['partner_id'], $r['partner_name'], $r['office_id'], $r['cn_date'],
                  $r['reason'], $r['reason_note'], $r['subtotal'], $r['cgst'], $r['sgst'], $r['igst'], $r['total'],
                  $r['created_by'], $r['created_at'], (int)$invoiceId, round((float)$r['total'], 2)]);
    return (int)$st->rowCount();
}

// ---- The customer ledger ----------------------------------------------------
// Every entry against one customer, in date order, with a running balance. This
// is the answer to "what do they actually owe us", and until now the
// application could not produce it at all.
//  $scoped (owner, 21 Nov 2026: "customer ledger should follow branches but central
//  finance team can access each and every customer ledger and details irrespective
//  of the branches"): only the invoices, receipts and credit notes of the signed-in
//  person's branches, each by its own register's rule. Someone whose data scope is
//  every branch — central finance, management, a master — sees the whole ledger,
//  exactly as before. The nightly / CLI callers pass nothing and stay unscoped.
function books_ledger($partnerId, $from = '', $to = '', $scoped = false) {
    books_migrate();
    $pid = (int)$partnerId;
    $rows = [];
    [$iw, $ia] = $scoped && function_exists('scope_clause') ? scope_clause('office_id', 'sbu') : ['1=1', []];
    [$rw, $ra] = $scoped && function_exists('scope_office_clause') ? scope_office_clause('r.office_id') : ['1=1', []];
    [$cw, $ca] = $scoped && function_exists('scope_office_clause') ? scope_office_clause('office_id') : ['1=1', []];
    $range = function ($col) use ($from, $to) {
        $w = ''; $a = [];
        if ($from !== '') { $w .= " AND $col >= ?"; $a[] = $from; }
        if ($to !== '')   { $w .= " AND $col <= ?"; $a[] = $to; }
        return [$w, $a];
    };

    [$w, $a] = $range('invoice_date');
    foreach (books_try(fn() => ops_all(
        "SELECT id, invoice_no, invoice_date, total, status FROM invoices
         WHERE partner_id=? AND status <> 'DRAFT' AND status <> 'CANCELLED' $w AND $iw", array_merge([$pid], $a, $ia))) as $r)
        $rows[] = ['date' => $r['invoice_date'], 'kind' => 'INVOICE', 'ref' => $r['invoice_no'],
                   'url' => '/invoice?id=' . (int)$r['id'], 'debit' => (float)$r['total'], 'credit' => 0.0,
                   'note' => 'Invoice'];

    [$w, $a] = $range('r.receipt_date');
    foreach (books_try(fn() => ops_all(
        "SELECT r.id, r.receipt_no, r.receipt_date, r.amount, r.tds_amount, r.mode FROM receipts r
         WHERE r.partner_id=? $w AND $rw", array_merge([$pid], $a, $ra))) as $r) {
        if ((float)$r['amount'] > 0)
            $rows[] = ['date' => $r['receipt_date'], 'kind' => 'RECEIPT', 'ref' => $r['receipt_no'],
                       'url' => '/receipt?id=' . (int)$r['id'], 'debit' => 0.0, 'credit' => (float)$r['amount'],
                       'note' => RECEIPT_MODES[$r['mode']] ?? 'Receipt'];
        if ((float)$r['tds_amount'] > 0)
            $rows[] = ['date' => $r['receipt_date'], 'kind' => 'TDS', 'ref' => $r['receipt_no'],
                       'url' => '/receipt?id=' . (int)$r['id'], 'debit' => 0.0, 'credit' => (float)$r['tds_amount'],
                       'note' => 'Tax deducted at source'];
    }

    [$w, $a] = $range('cn_date');
    foreach (books_try(fn() => ops_all(
        "SELECT id, cn_no, cn_date, total FROM credit_notes WHERE partner_id=? AND status='ISSUED' $w AND $cw",
        array_merge([$pid], $a, $ca))) as $r)
        $rows[] = ['date' => $r['cn_date'], 'kind' => 'CREDIT', 'ref' => $r['cn_no'],
                   'url' => '/credit-note?id=' . (int)$r['id'], 'debit' => 0.0, 'credit' => (float)$r['total'],
                   'note' => 'Credit note'];

    usort($rows, fn($x, $y) => [$x['date'], $x['kind']] <=> [$y['date'], $y['kind']]);
    $bal = 0.0;
    foreach ($rows as $k => $r) { $bal += $r['debit'] - $r['credit']; $rows[$k]['balance'] = round($bal, 2); }
    return ['rows' => $rows, 'closing' => round($bal, 2)];
}

// One figure, used by Customer 360 and the customer screen.
// $scoped (DEF-08, 21 Nov 2026): count only invoices the signed-in person's
// branches may see, by the invoice register's own rule (scope_clause on office
// + business unit). Used by the Sales view of the client register; every other
// caller keeps the whole-customer figure it always had.
function books_outstanding($partnerId, $scoped = false) {
    books_migrate();
    $sw = '1=1'; $sa = [];
    if ($scoped && function_exists('scope_clause')) [$sw, $sa] = scope_clause('i.office_id', 'i.sbu');
    $inv = (float)books_try(fn() => ops_val(
        "SELECT COALESCE(SUM(i.total),0) FROM invoices i WHERE i.partner_id=? AND i.status IN ('ISSUED','PART_PAID') AND $sw", array_merge([(int)$partnerId], $sa)), 0);
    $set = (float)books_try(fn() => ops_val(
        "SELECT COALESCE(SUM(a.amount),0) FROM receipt_allocations a JOIN invoices i ON i.id = a.invoice_id
         WHERE i.partner_id=? AND i.status IN ('ISSUED','PART_PAID') AND $sw", array_merge([(int)$partnerId], $sa)), 0);
    $cn = (float)books_try(fn() => ops_val(
        "SELECT COALESCE(SUM(c.total),0) FROM credit_notes c JOIN invoices i ON i.id = c.invoice_id
         WHERE i.partner_id=? AND c.status='ISSUED' AND i.status IN ('ISSUED','PART_PAID') AND $sw", array_merge([(int)$partnerId], $sa)), 0);
    $unalloc = (float)books_try(fn() => ops_val(
        "SELECT COALESCE(SUM(r.amount + r.tds_amount),0) - COALESCE((
             SELECT SUM(a.amount) FROM receipt_allocations a JOIN receipts r2 ON r2.id = a.receipt_id
             WHERE r2.partner_id=?),0)
         FROM receipts r WHERE r.partner_id=?", [(int)$partnerId, (int)$partnerId]), 0);
    return ['billed' => $inv, 'settled' => round($set + $cn, 2),
            'outstanding' => round($inv - $set - $cn, 2), 'on_account' => round(max(0, $unalloc), 2)];
}

// ---- Registers --------------------------------------------------------------
// What has settled an invoice beyond its own value: matched cash and TDS plus
// issued credit notes, over the invoice total. Used by the register filter, the
// red panel and the home screen, so all three can never disagree. (GAP-035:
// before 19 Oct 2026 a credit note's ceiling did not count earlier notes, so this
// is how an accounts person finds out whether it ever happened -- on a screen,
// read only, instead of a database query.)
const BOOKS_OVERCREDIT_SQL = "(COALESCE((SELECT SUM(oa.amount) FROM receipt_allocations oa WHERE oa.invoice_id = i.id),0)
          + COALESCE((SELECT SUM(oc.total) FROM credit_notes oc WHERE oc.invoice_id = i.id AND oc.status='ISSUED'),0)
          - i.total)";
function books_overcredited() {
    books_migrate();
    [$w, $a] = scope_clause('i.office_id', 'i.sbu');
    return books_try(fn() => ops_all("SELECT i.id, i.invoice_no, i.partner_name, i.total, " . BOOKS_OVERCREDIT_SQL . " AS excess
        FROM invoices i WHERE $w AND i.status NOT IN ('DRAFT','CANCELLED') AND " . BOOKS_OVERCREDIT_SQL . " > 1
        ORDER BY " . BOOKS_OVERCREDIT_SQL . " DESC", $a), []);
}

function books_invoice_where(array $f) {
    [$w, $a] = scope_clause('i.office_id', 'i.sbu');
    $wh = [$w];
    if (!empty($f['overcredited'])) $wh[] = "i.status NOT IN ('DRAFT','CANCELLED') AND " . BOOKS_OVERCREDIT_SQL . " > 1";
    if (!empty($f['status'])) { $wh[] = 'i.status = ?'; $a[] = $f['status']; }
    if (!empty($f['open']))   { $wh[] = "i.status IN ('ISSUED','PART_PAID')"; }
    if (!empty($f['partner'])) { $wh[] = 'i.partner_id = ?'; $a[] = (int)$f['partner']; }
    if (!empty($f['from'])) { $wh[] = 'i.invoice_date >= ?'; $a[] = (string)$f['from']; }
    if (!empty($f['to']))   { $wh[] = 'i.invoice_date <= ?'; $a[] = (string)$f['to']; }
    if (!empty($f['q'])) {
        $wh[] = '(i.invoice_no LIKE ? OR i.partner_name LIKE ? OR i.po_number LIKE ? OR i.contract_number LIKE ?)';
        $like = '%' . $f['q'] . '%'; array_push($a, $like, $like, $like, $like);
    }
    return [implode(' AND ', $wh), $a];
}

const BOOKS_INV_FROM = "FROM invoices i
         LEFT JOIN offices o ON o.id = i.office_id
         LEFT JOIN business_partners bp ON bp.id = i.partner_id";

function books_invoices(array $f = [], $tail = '') {
    books_migrate();
    [$w, $a] = books_invoice_where($f);
    return books_try(fn() => ops_all(
        "SELECT i.*, o.name office_name,
                (SELECT COALESCE(SUM(x.amount),0) FROM receipt_allocations x WHERE x.invoice_id = i.id) settled_cash,
                (SELECT COALESCE(SUM(c.total),0) FROM credit_notes c WHERE c.invoice_id = i.id AND c.status='ISSUED') credited
         " . BOOKS_INV_FROM . " WHERE $w "
        . ($tail ?: "ORDER BY (i.status IN ('ISSUED','PART_PAID')) DESC, i.invoice_date DESC, i.id DESC"), $a));
}

function books_invoices_count(array $f = []) {
    books_migrate();
    [$w, $a] = books_invoice_where($f);
    return (int)books_try(fn() => ops_val("SELECT COUNT(*) " . BOOKS_INV_FROM . " WHERE $w", $a), 0);
}

function books_counts() {
    books_migrate();
    [$w, $a] = scope_clause('i.office_id', 'i.sbu');
    $n = fn($extra, $args = []) => (int)books_try(fn() => ops_val(
        "SELECT COUNT(*) FROM invoices i WHERE $w AND ($extra)", array_merge($a, $args)), 0);
    $sum = fn($extra) => (float)books_try(fn() => ops_val(
        "SELECT COALESCE(SUM(i.total),0) FROM invoices i WHERE $w AND ($extra)", $a), 0);
    $today = date('Y-m-d');
    return [
        'draft'   => $n("i.status='DRAFT'"),
        'open'    => $n("i.status IN ('ISSUED','PART_PAID')"),
        'overdue' => $n("i.status IN ('ISSUED','PART_PAID') AND i.due_date <> '' AND i.due_date < ?", [$today]),
        'open_value' => $sum("i.status IN ('ISSUED','PART_PAID')"),
    ];
}

function books_receipts(array $f = [], $limit = 200) {
    books_migrate();
    [$w, $a] = scope_office_clause('r.office_id');
    $wh = [$w];
    if (!empty($f['partner'])) { $wh[] = 'r.partner_id = ?'; $a[] = (int)$f['partner']; }
    if (!empty($f['q'])) {
        $wh[] = '(r.receipt_no LIKE ? OR r.partner_name LIKE ? OR r.reference LIKE ?)';
        $like = '%' . $f['q'] . '%'; array_push($a, $like, $like, $like);
    }
    if (!empty($f['unallocated'])) $wh[] = "(r.amount + r.tds_amount) > COALESCE((SELECT SUM(x.amount) FROM receipt_allocations x WHERE x.receipt_id = r.id),0) + 0.01";
    return books_try(fn() => ops_all(
        "SELECT r.*, COALESCE((SELECT SUM(x.amount) FROM receipt_allocations x WHERE x.receipt_id = r.id),0) allocated
         FROM receipts r WHERE " . implode(' AND ', $wh) . "
         ORDER BY r.receipt_date DESC, r.id DESC LIMIT " . max(1, (int)$limit), $a));
}

function books_receipt($id) {
    books_migrate();
    return books_try(fn() => ops_one("SELECT * FROM receipts WHERE id=?", [(int)$id]), null) ?: null;
}

function books_receipt_allocations($receiptId) {
    books_migrate();
    return books_try(fn() => ops_all(
        "SELECT a.*, i.invoice_no, i.invoice_date, i.total FROM receipt_allocations a
         LEFT JOIN invoices i ON i.id = a.invoice_id WHERE a.receipt_id=? ORDER BY a.id", [(int)$receiptId]));
}

function books_invoice_receipts($invoiceId) {
    books_migrate();
    return books_try(fn() => ops_all(
        "SELECT a.*, r.receipt_no, r.receipt_date, r.mode, r.reference FROM receipt_allocations a
         LEFT JOIN receipts r ON r.id = a.receipt_id WHERE a.invoice_id=? ORDER BY r.receipt_date, a.id", [(int)$invoiceId]));
}

function books_invoice_credit_notes($invoiceId) {
    books_migrate();
    return books_try(fn() => ops_all(
        "SELECT * FROM credit_notes WHERE invoice_id=? ORDER BY cn_date, id", [(int)$invoiceId]));
}

// Invoices this customer still owes on — what the allocation screen offers.
function books_open_invoices($partnerId) {
    books_migrate();
    $out = [];
    foreach (books_try(fn() => ops_all(
        "SELECT id, invoice_no, invoice_date, due_date, total FROM invoices
         WHERE partner_id=? AND status IN ('ISSUED','PART_PAID') ORDER BY invoice_date, id", [(int)$partnerId])) as $r) {
        $s = books_settled((int)$r['id']);
        if ($s['outstanding'] <= 0.01) continue;
        $r['outstanding'] = $s['outstanding'];
        $out[] = $r;
    }
    return $out;
}

// Deputations finished and not yet on any invoice — the operations-to-books
// handover, and the list nobody could produce before.
function books_billable_jobs($partnerId = 0, $limit = 300) {
    books_migrate();
    //  XC-07 (owner, 5 Dec 2026): the contracting office raises the invoice, so it must see the
    //  deputation another office carried out for it (billing_scope_clause, lib/ops.php).
    [$w, $a] = function_exists('billing_scope_clause') ? billing_scope_clause('j') : scope_clause('j.executing_office_id', 'j.sbu');
    $extra = '';
    if ($partnerId) { $extra = ' AND c.client_id = ?'; $a[] = (int)$partnerId; }
    return books_try(fn() => ops_all(
        "SELECT j.id, j.job_code, j.closed_at, j.invoice_value, j.executing_office_id,
                c.id call_id, c.call_code, c.contract_number, c.billable_value, c.billable_rate, c.billable_qty, c.client_id,
                COALESCE(bp.display_name, bp.legal_name) client_name
         FROM jobs j
         LEFT JOIN calls c ON c.id = j.call_id
         LEFT JOIN business_partners bp ON bp.id = c.client_id
         WHERE $w AND j.closed_flag = 1 $extra
           AND NOT EXISTS (SELECT 1 FROM invoice_lines l JOIN invoices i2 ON i2.id = l.invoice_id
                           WHERE l.job_id = j.id AND i2.status <> 'CANCELLED')
         ORDER BY c.client_id, j.closed_at DESC, j.id DESC LIMIT " . max(1, (int)$limit), $a));
}
