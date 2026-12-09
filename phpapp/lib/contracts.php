<?php
// ===========================================================================
//  Contract validity — dates and quantity
//
//  A won quotation is not a licence to inspect forever. It runs to an end
//  date, and an open order carries a quantity that gets used up. Both of them
//  used to be invisible at the moment they mattered — when a coordinator
//  schedules the next visit — so work could be booked against a contract that
//  had run out in either sense, and the first anyone knew was when the client
//  refused the invoice.
//
//  Three states, three different answers:
//
//    EXPIRING   the contract ends within the warning window. Everyone
//               involved is e-mailed once, and the screens say so. Nothing
//               is blocked — this is the month you use to get it renewed.
//
//    EXPIRED    the end date has passed. Scheduling is blocked. Only the
//               Super Admin can let a job through, against a written reason.
//
//    EXHAUSTED  the quantity sold has been used up. Scheduling is blocked.
//               The Branch Manager endorses the request first, then the
//               Super Admin grants it — two people, because over-serving an
//               order is a commercial decision, not an operational one.
//
//  Nothing here silently deletes or alters a contract. It gates the one
//  action that costs money — putting an engineer on site — and records who
//  decided otherwise.
// ===========================================================================

function contracts_migrate() {
    $pdo = db(); $pk = pk_clause();
    // Quantity sold on the contract, and how it is counted.
    ensure_column('partner_contracts', 'qty_total', 'DECIMAL(14,2) NULL');
    ensure_column('partner_contracts', 'qty_unit', "VARCHAR(30) DEFAULT ''");
    ensure_column('partner_contracts', 'expiry_notified', "VARCHAR(20) DEFAULT ''");
    ensure_column('partner_contracts', 'quotation_id', 'INT NULL');
    // The coordinator's "newly opened" list (owner, 14 Nov 2026, options C + D): a contract can be put
    // aside until a date ("no work yet — remind me on …"), with a note and who did it.
    ensure_column('partner_contracts', 'fresh_snooze_until', "VARCHAR(10) DEFAULT ''");
    ensure_column('partner_contracts', 'fresh_snooze_note',  "VARCHAR(300) DEFAULT ''");
    ensure_column('partner_contracts', 'fresh_snoozed_by',   "VARCHAR(150) DEFAULT ''");
    // Opening a new contract number is a two-signature act (a manager endorses,
    // the branch manager approves), and an idle contract is closed automatically.
    // These columns carry that lifecycle. Legacy rows default to OPEN so nothing
    // that already exists is suddenly treated as un-approved.
    ensure_column('partner_contracts', 'open_status',       "VARCHAR(20) DEFAULT 'OPEN'");   // PENDING · OPEN · REJECTED · CLOSED
    ensure_column('partner_contracts', 'branch_id',         'INT NULL');
    ensure_column('partner_contracts', 'requested_by',      "VARCHAR(150) DEFAULT ''");
    ensure_column('partner_contracts', 'requested_by_id',   'INT NULL');
    ensure_column('partner_contracts', 'requested_at',      "VARCHAR(30) DEFAULT ''");
    ensure_column('partner_contracts', 'mgr_endorsed_by',   "VARCHAR(150) DEFAULT ''");
    ensure_column('partner_contracts', 'mgr_endorsed_by_id','INT NULL');
    ensure_column('partner_contracts', 'mgr_endorsed_at',   "VARCHAR(30) DEFAULT ''");
    ensure_column('partner_contracts', 'bm_approved_by',    "VARCHAR(150) DEFAULT ''");
    ensure_column('partner_contracts', 'bm_approved_by_id', 'INT NULL');
    ensure_column('partner_contracts', 'bm_approved_at',    "VARCHAR(30) DEFAULT ''");
    ensure_column('partner_contracts', 'opened_at',         "VARCHAR(30) DEFAULT ''");
    ensure_column('partner_contracts', 'closed_at',         "VARCHAR(30) DEFAULT ''");
    ensure_column('partner_contracts', 'close_reason',      "VARCHAR(300) DEFAULT ''");
    ensure_column('partner_contracts', 'auto_closed',       'INT DEFAULT 0');
    ensure_column('partner_contracts', 'last_activity_at',  "VARCHAR(30) DEFAULT ''");
    ensure_column('partner_contracts', 'idle_notified',     "VARCHAR(20) DEFAULT ''");
    ensure_column('partner_contracts', 'coordinator_id',    'INT NULL');   // coordinator nominated at endorsement to own the calls raised from this contract
    // Field #1 — the registration DOCUMENT itself (the scanned GST/PAN/ISO/licence
    // certificate), attached to its registration row under Client Registration →
    // Registration. Stored in-row as base64, exactly like a lead/quote file.
    ensure_column('partner_registrations', 'file_name',   "VARCHAR(200) DEFAULT ''");
    ensure_column('partner_registrations', 'mime',        "VARCHAR(100) DEFAULT ''");
    ensure_column('partner_registrations', 'file_data',   'MEDIUMTEXT');
    ensure_column('partner_registrations', 'uploaded_by', "VARCHAR(150) DEFAULT ''");
    ensure_column('partner_registrations', 'uploaded_at', "VARCHAR(30) DEFAULT ''");
    // D-25 (the owner, 20 Oct 2026: "Yes") — a change to the value, dates or
    // quantities of an OPEN contract is an amendment: it takes the same two
    // signatures as the opening, and the values it replaces are kept here.
    $pdo->exec("CREATE TABLE IF NOT EXISTS contract_amendments (
        id $pk, contract_id INT, status VARCHAR(16) DEFAULT 'PENDING',
        old_values MEDIUMTEXT, new_values MEDIUMTEXT, reason VARCHAR(400) DEFAULT '',
        requested_by VARCHAR(150) DEFAULT '', requested_by_id INT NULL, requested_at VARCHAR(30) DEFAULT '',
        endorsed_by VARCHAR(150) DEFAULT '', endorsed_by_id INT NULL, endorsed_at VARCHAR(30) DEFAULT '',
        decided_by VARCHAR(150) DEFAULT '', decided_by_id INT NULL, decided_at VARCHAR(30) DEFAULT '',
        decision_note VARCHAR(400) DEFAULT '')");
    if (function_exists('act_index')) act_index('contract_amendments', 'idx_camd_contract', '(contract_id)');
    // Q-08 (owner, 24 Nov 2026: "Yes" — up to 5 ordered signatures). The first
    // signature and the final approval keep their own columns (mgr_endorsed_* /
    // bm_approved_* on a contract, endorsed_* / decided_* on an amendment), so every
    // 0-, 1- and 2-signature company reads exactly as before. The signatures BETWEEN
    // them (signature 2..4 of 5) are kept here, one row each. A row is never
    // deleted: a re-opening voids it (voided_at) and the history stays.
    $pdo->exec("CREATE TABLE IF NOT EXISTS contract_signatures (
        id $pk, contract_id INT, amendment_id INT DEFAULT 0, slot INT DEFAULT 0,
        signed_by VARCHAR(150) DEFAULT '', signed_by_id INT NULL, signed_at VARCHAR(30) DEFAULT '',
        voided_at VARCHAR(30) DEFAULT '')");
    if (function_exists('act_index')) act_index('contract_signatures', 'idx_csig_contract', '(contract_id)');
    // Field #3 — "Quantity sold" as a LIST of line items (man-days / man-months /
    // other), like a PO's lines, instead of one number. The contract's qty_total is
    // kept as the SUM of these, so every existing quantity gate keeps working unchanged.
    $pdo->exec("CREATE TABLE IF NOT EXISTS contract_line_items (
        id $pk, contract_id INT, description VARCHAR(200) DEFAULT '',
        unit VARCHAR(30) DEFAULT 'MANDAY', quantity DECIMAL(14,2) DEFAULT 0,
        consumed DECIMAL(14,2) DEFAULT 0, sort_order INT DEFAULT 0)");
    if (function_exists('act_index')) act_index('contract_line_items', 'idx_cli_contract', '(contract_id)');
    // An override is a written request to schedule anyway. It carries its own
    // two-step approval, so the same row records who asked, who endorsed and
    // who finally granted it.
    $pdo->exec("CREATE TABLE IF NOT EXISTS contract_overrides (
        id $pk, quotation_id INT NULL, contract_id INT NULL, call_id INT NULL,
        kind VARCHAR(20) DEFAULT 'EXPIRED',
        reason VARCHAR(500) DEFAULT '',
        status VARCHAR(20) DEFAULT 'PENDING',
        requested_by VARCHAR(150) DEFAULT '', requested_by_id INT NULL, requested_at VARCHAR(30) DEFAULT '',
        endorsed_by VARCHAR(150) DEFAULT '', endorsed_at VARCHAR(30) DEFAULT '', endorse_note VARCHAR(400) DEFAULT '',
        decided_by VARCHAR(150) DEFAULT '', decided_at VARCHAR(30) DEFAULT '', decide_note VARCHAR(400) DEFAULT '',
        valid_until VARCHAR(20) DEFAULT '', uses_allowed INT DEFAULT 1, uses_taken INT DEFAULT 0,
        created_at VARCHAR(30) DEFAULT '')");
}

const CONTRACT_STATES = [
    'NONE'      => 'No contract on file',
    'OK'        => 'In force',
    'EXPIRING'  => 'Expiring soon',
    'EXPIRED'   => 'Expired',
    'QTY_LOW'   => 'Quantity nearly used up',
    'EXHAUSTED' => 'Quantity exhausted',
];
const OVERRIDE_KINDS = ['EXPIRED' => 'Expired contract', 'EXHAUSTED' => 'Quantity exhausted'];
// Two different routes, because they are two different decisions.
//
//   EXPIRED    working past the end date is a matter of company risk, and one
//              person carries it: PENDING -> APPROVED. The Super Admin alone.
//
//   EXHAUSTED  serving more than the order was sold for costs money that
//              somebody has to own locally first: PENDING -> ENDORSED by the
//              Branch Manager -> APPROVED by the Super Admin.
//
// Either can be REFUSED at any step it has reached.
const OVERRIDE_STATUS = [
    'PENDING'  => 'Awaiting decision',
    'ENDORSED' => 'Awaiting Super Admin',
    'APPROVED' => 'Approved',
    'REFUSED'  => 'Refused',
];
// Does this kind need a Branch Manager to endorse it before the Super Admin?
function override_needs_endorsement($kind) { return $kind === 'EXHAUSTED'; }
// Who the request is sitting with right now, in words.
function override_status_text($row) {
    $st = $row['status'] ?? 'PENDING';
    if ($st === 'PENDING')
        return override_needs_endorsement($row['kind'] ?? '') ? 'Awaiting Branch Manager' : 'Awaiting Super Admin';
    return OVERRIDE_STATUS[$st] ?? $st;
}
// The rule, stated in one sentence, for whichever kind is in play.
function override_flow_text($kind) {
    return override_needs_endorsement($kind)
        ? 'The Branch Manager endorses that the extra work is genuinely needed, then the Super Admin decides whether the company will carry it.'
        : 'Only the Super Admin can allow work against an expired contract.';
}

// How many days ahead counts as "expiring soon". Configurable, defaults to a month.
function contract_warn_days() {
    $n = (int)setting_get('contract_warn_days', 30);
    return $n > 0 ? $n : 30;
}

// ---------------------------------------------------------------------------
//  Quantity: what was sold, and what has been used
// ---------------------------------------------------------------------------
// Total quantity on a quotation, from its line items. Only lines charged by a
// countable unit are summed — a lump sum has no quantity to exhaust.
function quote_qty_total($quoteId) {
    $quoteId = (int)$quoteId;
    if (!$quoteId) return null;
    $rows = ops_all("SELECT qty, unit FROM quote_lines WHERE quote_id=?", [$quoteId]);
    $sum = 0.0; $any = false;
    foreach ($rows as $r) {
        $u = strtoupper(trim((string)($r['unit'] ?? '')));
        if ($u === '' || $u === 'LUMP' || $u === 'LUMPSUM' || $u === 'LS') continue;
        $q = (float)($r['qty'] ?? 0);
        if ($q <= 0) continue;
        $sum += $q; $any = true;
    }
    return $any ? $sum : null;
}

// ---- Field #3 — contract quantity as a list of line items --------------------
// The lines on a contract (man-days / man-months / other), in order.
function contract_lines($contractId) {
    return ops_all("SELECT * FROM contract_line_items WHERE contract_id=? ORDER BY sort_order, id", [(int)$contractId]) ?: [];
}
// Keep partner_contracts.qty_total (and a dominant qty_unit label) in step with the
// sum of the line items, so every quantity gate that reads qty_total keeps working.
// With no line items the manually-typed qty_total is left as-is (backward compatible).
function contract_sync_qty($contractId) {
    $contractId = (int)$contractId;
    $n = (int)ops_val("SELECT COUNT(*) FROM contract_line_items WHERE contract_id=?", [$contractId]);
    if ($n === 0) return;
    $sum  = (float) ops_val("SELECT COALESCE(SUM(quantity),0) FROM contract_line_items WHERE contract_id=?", [$contractId]);
    $unit = (string) ops_val("SELECT unit FROM contract_line_items WHERE contract_id=? GROUP BY unit ORDER BY SUM(quantity) DESC LIMIT 1", [$contractId]);
    db()->prepare("UPDATE partner_contracts SET qty_total=?, qty_unit=? WHERE id=?")->execute([$sum, substr($unit, 0, 30), $contractId]);
}
// Replace a contract's line set with $lines (each ['description','unit','quantity']);
// blank rows are dropped. Consumed stays 0 — contract consumption is measured from the
// jobs, unchanged. Re-syncs qty_total afterwards. Returns the number of lines kept.
function contract_replace_lines($contractId, array $lines) {
    $contractId = (int)$contractId;
    db()->prepare("DELETE FROM contract_line_items WHERE contract_id=?")->execute([$contractId]);
    $ins = db()->prepare("INSERT INTO contract_line_items (contract_id,description,unit,quantity,consumed,sort_order) VALUES (?,?,?,?,0,?)");
    $kept = 0; $ord = 0;
    foreach ($lines as $ln) {
        $desc = trim((string)($ln['description'] ?? ''));
        $qty  = (float)($ln['quantity'] ?? 0);
        $unit = trim((string)($ln['unit'] ?? '')) ?: 'MANDAY';
        if ($desc === '' && $qty <= 0) continue;          // skip an empty row
        $ord += 10;
        $ins->execute([$contractId, substr($desc, 0, 200), substr($unit, 0, 30), $qty, $ord]);
        $kept++;
    }
    contract_sync_qty($contractId);
    return $kept;
}
// Build a line-item array from posted parallel arrays (desc[], qty[], unit[]).
function contract_lines_from_post(array $b) {
    $desc = (array)($b['cl_desc']  ?? []);
    $qty  = (array)($b['cl_qty']   ?? []);
    $unit = (array)($b['cl_unit']  ?? []);
    $out = [];
    foreach ($desc as $i => $d)
        $out[] = ['description' => (string)$d, 'quantity' => (float)($qty[$i] ?? 0), 'unit' => (string)($unit[$i] ?? 'MANDAY')];
    return $out;
}
// The commercial part of a contract — what an amendment changes: its value,
// its dates and its quantity lines. Title, business unit and notes are not.
function contract_commercial($c, array $lines) {
    $ls = [];
    foreach ($lines as $ln) {
        $d = trim((string)($ln['description'] ?? '')); $q = round((float)($ln['quantity'] ?? 0), 2);
        if ($d === '' && $q <= 0) continue;
        $ls[] = ['description' => $d, 'quantity' => $q, 'unit' => trim((string)($ln['unit'] ?? '')) ?: 'MANDAY'];
    }
    return ['value' => ($c['value'] ?? null) === null || $c['value'] === '' ? null : round((float)$c['value'], 2),
            'start_date' => (string)($c['start_date'] ?? ''), 'end_date' => (string)($c['end_date'] ?? ''), 'lines' => $ls];
}
function contract_pending_amendment($contractId) {
    return ops_one("SELECT * FROM contract_amendments WHERE contract_id=? AND status='PENDING' ORDER BY id DESC LIMIT 1", [(int)$contractId]) ?: null;
}
function contract_amendments($contractId) {
    return ops_all("SELECT * FROM contract_amendments WHERE contract_id=? ORDER BY id DESC", [(int)$contractId]) ?: [];
}
// Apply an approved amendment: the new figures (or, for a billing-terms
// amendment, the new billing terms) replace the old in one transaction; the
// old stay on the amendment. Returns '' or the reason it failed.
function contract_amendment_apply(array $c, array $am, $me, $meId, $note) {
    $pdo = db();
    $n = json_decode((string)$am['new_values'], true) ?: [];
    $isBilling = isset($n['billing']);
    $isMs = isset($n['milestones']);
    $own = !$pdo->inTransaction(); if ($own) $pdo->beginTransaction();
    try {
        if ($isMs && function_exists('ms_contract_replace_planned')) {
            // A billing-schedule amendment: the planned milestones are replaced;
            // those already reached never change.
            $m = $n['milestones'];
            ms_contract_replace_planned((int)$c['id'], array_values(array_filter((array)($m['rows'] ?? []), fn($r) => ($r['status'] ?? 'PLANNED') === 'PLANNED')),
                (float)($m['retention'] ?? 0), (float)($m['base'] ?? 0));
        } elseif ($isBilling) {
            $pdo->prepare("UPDATE partner_contracts SET billing_triggers=?, billing_period=? WHERE id=?")
                ->execute([(string)($n['billing']['triggers'] ?? ''), (string)($n['billing']['period'] ?? ''), (int)$c['id']]);
        } else {
            $pdo->prepare("UPDATE partner_contracts SET value=?, start_date=?, end_date=? WHERE id=?")
                ->execute([$n['value'] ?? null, (string)($n['start_date'] ?? ''), (string)($n['end_date'] ?? ''), (int)$c['id']]);
            contract_replace_lines((int)$c['id'], $n['lines'] ?? []);
        }
        $pdo->prepare("UPDATE contract_amendments SET status='APPROVED', decided_by=?, decided_by_id=?, decided_at=?, decision_note=? WHERE id=?")
            ->execute([(string)$me, $meId, date('c'), mb_substr((string)$note, 0, 400), (int)$am['id']]);
        if ($own) $pdo->commit();
    } catch (Throwable $e) { if ($own) $pdo->rollBack(); return $e->getMessage(); }
    // New billing terms: re-work out what is due on the contract's jobs.
    if ($isBilling && function_exists('billunit_contract_terms_apply')) {
        $fresh = ops_one("SELECT * FROM partner_contracts WHERE id=?", [(int)$c['id']]) ?: $c;
        $old = json_decode((string)$am['old_values'], true) ?: [];
        billunit_contract_terms_apply(['billing_triggers' => (string)($old['billing']['triggers'] ?? '')] + $fresh,
            (string)$fresh['billing_triggers'], (string)$fresh['billing_period']);
    }
    return '';
}

// One line saying what an amendment changes, old → new.
function contract_amendment_summary($am) {
    $o = json_decode((string)$am['old_values'], true) ?: []; $n = json_decode((string)$am['new_values'], true) ?: [];
    $out = [];
    // An amendment of the billing schedule (milestones, owner 12 Nov 2026).
    if (isset($n['milestones']) && function_exists('ms_snapshot_words'))
        return 'billing milestones ' . ms_snapshot_words($o['milestones'] ?? []) . ' → ' . ms_snapshot_words($n['milestones']);
    // An amendment of the billing terms (owner, 8 Nov 2026 — Option 1).
    if (isset($n['billing']) && function_exists('billunit_terms_words'))
        return 'billing terms ' . billunit_terms_words($o['billing']['triggers'] ?? '', $o['billing']['period'] ?? '')
             . ' → ' . billunit_terms_words($n['billing']['triggers'] ?? '', $n['billing']['period'] ?? '');
    if (($o['value'] ?? null) != ($n['value'] ?? null)) $out[] = 'value ' . fmoney($o['value'] ?? 0) . ' → ' . fmoney($n['value'] ?? 0);
    if (($o['start_date'] ?? '') !== ($n['start_date'] ?? '')) $out[] = 'start ' . (fdate($o['start_date'] ?? '') ) . ' → ' . fdate($n['start_date'] ?? '');
    if (($o['end_date'] ?? '') !== ($n['end_date'] ?? '')) $out[] = 'end ' . fdate($o['end_date'] ?? '') . ' → ' . fdate($n['end_date'] ?? '');
    if (($o['lines'] ?? []) != ($n['lines'] ?? [])) {
        $sum = fn($ls) => array_sum(array_map(fn($l) => (float)$l['quantity'], $ls ?: []));
        $out[] = 'quantities ' . rtrim(rtrim(number_format($sum($o['lines'] ?? []), 2, '.', ''), '0'), '.') . ' → ' . rtrim(rtrim(number_format($sum($n['lines'] ?? []), 2, '.', ''), '0'), '.');
    }
    return $out ? implode('; ', $out) : 'no commercial change';
}

// A contract's quantity lines seeded from a quotation's countable line items.
function contract_lines_from_quote($quoteId) {
    $rows = ops_all("SELECT description, service_type, location, unit, qty FROM quote_lines WHERE quote_id=? ORDER BY line_no, id", [(int)$quoteId]) ?: [];
    $out = [];
    foreach ($rows as $r) {
        $u = strtoupper(trim((string)($r['unit'] ?? '')));
        if ($u === '' || in_array($u, ['LUMP', 'LUMPSUM', 'LS'], true)) continue;   // a lump sum has no quantity
        $q = (float)($r['qty'] ?? 0);
        if ($q <= 0) continue;
        $d = trim((string)($r['description'] ?? '')) ?: trim((string)($r['service_type'] ?? '')) ?: 'Item';
        if (trim((string)($r['location'] ?? '')) !== '') $d .= ' — ' . $r['location'];
        $out[] = ['description' => $d, 'quantity' => $q, 'unit' => $u];
    }
    return $out;
}

// Quantity already consumed: man-days booked on jobs raised against this
// quotation, plus man-days on jobs hanging off its calls.
function quote_qty_used($quoteId) {
    $quoteId = (int)$quoteId;
    if (!$quoteId) return 0.0;
    $direct = (float)ops_val("SELECT COALESCE(SUM(mandays),0) FROM jobs WHERE quotation_id=?", [$quoteId]);
    $viaCall = (float)ops_val(
        "SELECT COALESCE(SUM(j.mandays),0) FROM jobs j
         JOIN calls c ON c.id=j.call_id
         WHERE c.quotation_id=? AND (j.quotation_id IS NULL OR j.quotation_id<>?)", [$quoteId, $quoteId]);
    return $direct + $viaCall;
}

// ---------------------------------------------------------------------------
//  The status of the commercial cover behind a quotation
// ---------------------------------------------------------------------------
//  $own (fault 7, owner 6 Dec 2026, decision K — "as recommended"): the call (or contract row) the
//  question is asked for. A call raised on a GROUP COMPANY's own contract — registered under the
//  same rate quotation (crm_add_group_contract), with its own partner_contracts row, dates and
//  quantity — is judged by THAT contract, not only by the quotation's main one. Without $own, or
//  when the call names no other contract, nothing changes.
function contract_state($quoteId, $today = null, $own = null) {
    $today = $today ?: date('Y-m-d');
    $quoteId = (int)$quoteId;
    $out = ['state' => 'NONE', 'end_date' => '', 'days_left' => null,
            'qty_total' => null, 'qty_used' => 0.0, 'qty_left' => null,
            'contract_id' => null, 'contract_number' => '', 'quotation_id' => $quoteId];
    if (!$quoteId) return $out;
    $q = ops_one("SELECT id, quote_no, rev, contract_number, contract_id, client_id, status FROM quotations WHERE id=?", [$quoteId]);
    if (!$q) return $out;
    $out['contract_number'] = (string)($q['contract_number'] ?? '');

    $c = null;
    if (!empty($q['contract_id'])) $c = ops_one("SELECT * FROM partner_contracts WHERE id=?", [(int)$q['contract_id']]);
    if (!$c && $out['contract_number'] !== '' && !empty($q['client_id']))
        $c = ops_one("SELECT * FROM partner_contracts WHERE partner_id=? AND contract_number=?",
                     [(int)$q['client_id'], $out['contract_number']]);
    //  K — the call's own contract, when it is another one than the quotation's main contract.
    $mine = is_array($own) ? contract_named_by($own) : null;
    $isOwn = $mine && (!$c || (int)$mine['id'] !== (int)$c['id']);
    if ($isOwn) { $c = $mine; $out['contract_number'] = (string)($mine['contract_number'] ?? ''); $out['own_contract'] = true; }
    if ($c) {
        $out['contract_id'] = (int)$c['id'];
        $out['end_date'] = (string)($c['end_date'] ?? '');
    }

    // Quantity: the contract's own figure wins, else the quotation's lines.
    // ?? because a database caught mid-upgrade has the row but not the column,
    // and a warning on every scheduling screen is not an acceptable way to
    // find that out.
    $cQty = $c ? ($c['qty_total'] ?? null) : null;
    $qtyTotal = ($cQty !== null && $cQty !== '') ? (float)$cQty : quote_qty_total($quoteId);
    $out['qty_total'] = $qtyTotal;
    //  A group company's contract with a quantity of its own counts the work done under it;
    //  without one, the rate quotation's quantity is shared, as before.
    $out['qty_used']  = ($isOwn && $cQty !== null && $cQty !== '') ? contract_qty_used_own($c) : quote_qty_used($quoteId);
    if ($qtyTotal !== null) $out['qty_left'] = round($qtyTotal - $out['qty_used'], 2);

    if ($out['end_date'] !== '') $out['days_left'] = days_between($today, $out['end_date']);
    return contract_classify($out);
}
//  The contract a call (or a contract row) names: by its id when it carries one, else by its
//  contract number for the call's own client (a number belongs to one client — contract_no_clash).
function contract_named_by(array $x) {
    if (!empty($x['contract_id'])) return ops_one("SELECT * FROM partner_contracts WHERE id=?", [(int)$x['contract_id']]) ?: null;
    $no = trim((string)($x['contract_number'] ?? ''));
    $pid = (int)($x['client_id'] ?? $x['partner_id'] ?? 0);
    if ($no === '' || !$pid) return null;
    return ops_one("SELECT * FROM partner_contracts WHERE contract_number=? AND partner_id=? ORDER BY id DESC LIMIT 1", [$no, $pid]) ?: null;
}
//  Man-days booked under one contract: the deputations of the calls raised on it for its client.
function contract_qty_used_own(array $c) {
    $no = trim((string)($c['contract_number'] ?? '')); if ($no === '') return 0.0;
    return (float) ops_val("SELECT COALESCE(SUM(j.mandays),0) FROM jobs j JOIN calls cl ON cl.id=j.call_id
                            WHERE cl.contract_number=? AND cl.client_id=?", [$no, (int)($c['partner_id'] ?? 0)]);
}
// The pure verdict — extracted so every surface (the scheduling gate via
// contract_state(), and the Contract 360 via contract_state_row()) reads the
// SAME classification from the same thresholds. No second formula. $out must
// already carry end_date, days_left, qty_total and qty_left.
function contract_classify($out) {
    // Dates decide first — an expired contract is expired regardless of quantity.
    if ($out['end_date'] !== '' && $out['days_left'] !== null) {
        if ($out['days_left'] < 0)  { $out['state'] = 'EXPIRED';  return $out; }
        if ($out['days_left'] <= contract_warn_days()) $out['state'] = 'EXPIRING';
    }
    if ($out['qty_total'] !== null) {
        if ($out['qty_left'] !== null && $out['qty_left'] <= 0) { $out['state'] = 'EXHAUSTED'; return $out; }
        if ($out['state'] === 'NONE' || $out['state'] === 'OK') {
            $pct = $out['qty_total'] > 0 ? ($out['qty_left'] / $out['qty_total']) : 1;
            if ($pct <= 0.1) $out['state'] = 'QTY_LOW';
        }
    }
    if ($out['state'] === 'NONE' && ($out['end_date'] !== '' || $out['qty_total'] !== null)) $out['state'] = 'OK';
    return $out;
}
// Module 18 — the contract's live state for the 360, keyed off the contract ROW.
// When a quotation drives the gate we return the canonical engine's verdict (the
// exact one scheduling uses); a contract recorded directly on the client has no
// quote, so we feed the row's own end_date/qty through the SAME classifier.
function contract_state_row($c) {
    //  K (owner, 6 Dec 2026) — a group company's contract under the quotation is judged by itself.
    if (!empty($c['quotation_id'])) return contract_state((int)$c['quotation_id'], null, !empty($c['id']) ? ['contract_id' => (int)$c['id']] : null);
    $out = ['state' => 'NONE', 'end_date' => (string)($c['end_date'] ?? ''), 'days_left' => null,
            'qty_total' => null, 'qty_used' => 0.0, 'qty_left' => null,
            'contract_id' => (int)($c['id'] ?? 0), 'contract_number' => (string)($c['contract_number'] ?? ''), 'quotation_id' => 0];
    $qt = $c['qty_total'] ?? null;
    if ($qt !== null && $qt !== '') { $out['qty_total'] = (float)$qt; $out['qty_left'] = (float)$qt; }
    if ($out['end_date'] !== '') $out['days_left'] = days_between(date('Y-m-d'), $out['end_date']);
    return contract_classify($out);
}
function contract_state_blocks($state) { return in_array($state, ['EXPIRED', 'EXHAUSTED'], true); }
// Module 34 — a canonical count of OPEN contracts inside the expiry warning window,
// so a dashboard can surface "expiring soon" without re-deriving the rule. Reuses
// contract_warn_days(). Advisory count (company-wide, like the rest of this file).
function contracts_expiring_count($withinDays = null) {
    $warn  = $withinDays !== null ? (int)$withinDays : (function_exists('contract_warn_days') ? contract_warn_days() : 30);
    $today = date('Y-m-d');
    $limit = date('Y-m-d', strtotime('+' . max(0, $warn) . ' days'));
    try {
        return (int)ops_val("SELECT COUNT(*) FROM partner_contracts
            WHERE COALESCE(open_status,'OPEN')='OPEN' AND COALESCE(end_date,'')<>''
              AND end_date >= ? AND end_date <= ?", [$today, $limit]);
    } catch (Throwable $e) { return 0; }
}
// A short human label + severity for a contract state, for the 360 banner.
function contract_state_label($state) {
    return [
        'EXPIRED'   => ['bad',  'Expired',        'This contract has passed its end date — scheduling is blocked until it is renewed or an override is granted.'],
        'EXHAUSTED' => ['bad',  'Quantity used up','The agreed quantity is fully consumed — scheduling is blocked until it is extended or an override is granted.'],
        'EXPIRING'  => ['warn', 'Expiring soon',  'This contract is within its expiry window — plan the renewal before it lapses.'],
        'QTY_LOW'   => ['warn', 'Quantity low',   'Less than 10% of the agreed quantity remains.'],
        'OK'        => ['ok',   'In force',       'Within its term and quantity.'],
        'NONE'      => ['mut',  'No term set',    'No end date or quantity is recorded, so no expiry/quantity gate applies.'],
    ][$state] ?? ['mut', $state, ''];
}

// ---------------------------------------------------------------------------
//  A contract and the quotation it came from are two views of one agreement
//
//  The contract number is settled in one of two places, and which one depends on
//  who happens to get there first. Accounts register it against the won
//  quotation; or somebody records the contract on the client's Contracts tab
//  because the paperwork arrived that way. Either way both sides have to end up
//  saying the same thing — otherwise the quotation shows "contract number
//  pending" forever while the contract sits on the client, and the expiry and
//  quantity gates read a contract that nothing is pointing at.
//
//  So there is one rule, in one place, and both screens call it.
// ---------------------------------------------------------------------------
/**
 * The business unit a quotation was sold under (owner, 29 Nov 2026): its own
 * Business unit box, else the unit of its line items when they all share one.
 * ['unit' => code or '', 'units' => every unit on it (header first, then lines)].
 */
function quote_business_unit($quoteId) {
    $q = ops_one("SELECT sbu FROM quotations WHERE id=?", [(int)$quoteId]);
    if (!$q) return ['unit' => '', 'units' => []];
    $units = [];
    $h = trim((string)($q['sbu'] ?? ''));
    if ($h !== '') $units[] = $h;
    foreach (ops_all("SELECT DISTINCT sbu FROM quote_lines WHERE quote_id=? AND COALESCE(sbu,'')<>'' ORDER BY sbu", [(int)$quoteId]) ?: [] as $r)
        if (!in_array((string)$r['sbu'], $units, true)) $units[] = (string)$r['sbu'];
    $unit = $h !== '' ? $h : (count($units) === 1 ? $units[0] : '');
    return ['unit' => $unit, 'units' => $units];
}

/**
 * A contract made from a quotation carries what the quotation already says, so
 * nobody types it twice (owner, 29 Nov 2026): its business unit when the contract
 * has none, and its line items as "Quantity sold" when the contract has no lines.
 * What someone typed on the contract is never overwritten.
 */
function contract_fill_from_quote($contractId, $quoteId) {
    $c = ops_one("SELECT id, sbu FROM partner_contracts WHERE id=?", [(int)$contractId]);
    if (!$c || !(int)$quoteId) return;
    if (trim((string)($c['sbu'] ?? '')) === '') {
        $u = quote_business_unit((int)$quoteId)['unit'];
        if ($u !== '') db()->prepare("UPDATE partner_contracts SET sbu=? WHERE id=?")->execute([$u, (int)$contractId]);
    }
    if (function_exists('contract_replace_lines') && function_exists('contract_lines_from_quote')) {
        $has = 0;
        try { $has = (int)ops_val("SELECT COUNT(*) FROM contract_line_items WHERE contract_id=?", [(int)$contractId]); } catch (Throwable $e) { $has = 1; }
        if (!$has) { $lines = contract_lines_from_quote((int)$quoteId); if ($lines) contract_replace_lines((int)$contractId, $lines); }
    }
}

function contract_link_quotation($contractId, $quotationId) {
    $contractId = (int)$contractId; $quotationId = (int)$quotationId;
    if (!$contractId || !$quotationId) return false;
    $c = ops_one("SELECT * FROM partner_contracts WHERE id=?", [$contractId]);
    $q = ops_one("SELECT * FROM quotations WHERE id=?", [$quotationId]);
    if (!$c || !$q) return false;
    $pdo = db();
    // The contract points at the quotation it came from…
    $pdo->prepare("UPDATE partner_contracts SET quotation_id=? WHERE id=?")->execute([$quotationId, $contractId]);
    contract_fill_from_quote($contractId, $quotationId);
    // …and the quotation carries the number and the contract it produced, which
    // is what every downstream screen actually reads.
    $pdo->prepare("UPDATE quotations SET contract_number=?, contract_id=?, client_id=COALESCE(client_id, ?) WHERE id=?")
        ->execute([(string)$c['contract_number'], $contractId, (int)$c['partner_id'], $quotationId]);
    // A revision chain shares one order, so the whole chain shares the number.
    $base = (int)($q['parent_id'] ?: $q['id']);
    try {
        $pdo->prepare("UPDATE quotations SET contract_number=?, contract_id=? WHERE (id=? OR parent_id=?) AND (contract_number='' OR contract_number IS NULL)")
            ->execute([(string)$c['contract_number'], $contractId, $base, $base]);
    } catch (Throwable $e) {}
    return true;
}
// The quotations this client could still have a contract raised against: current,
// not lost, and with no contract number yet. This is the list the Contracts tab
// offers, so a contract recorded there can say which order it belongs to.
// An order remembers the quotation it answers, so a revised quotation can be
// pulled through again rather than re-keyed. Added here because contracts.php
// is where the quote/contract/order relationship already lives.
function po_migrate() {
    static $doneAt = -1; if ($doneAt === db_epoch()) return; $doneAt = db_epoch();
    ensure_column('partner_purchase_orders', 'quotation_id', 'INT NULL');
    ensure_column('partner_purchase_orders', 'lines_synced_at', "VARCHAR(30) DEFAULT ''");
    po_lines_backfill();
}

// Owner, 9 Nov 2026 — lines copied from a quotation used to arrive with no GST,
// base, tax or total, so the order showed ₹0 against every line and adding one
// more line reset the order's value to that line alone. Give every such line the
// figures it should have had: quantity × rate, at its quotation's GST rate.
// Runs once per installation; touches only lines whose amounts were never set.
function po_lines_backfill() {
    try {
        if (function_exists('setting_get') && setting_get('po_lines_backfill_v1', '') === 'done') return;
        $rows = ops_all("SELECT l.id, l.quantity, l.rate, po.quotation_id FROM po_line_items l
                         JOIN partner_purchase_orders po ON po.id=l.purchase_order_id
                         WHERE COALESCE(l.total_amount,0)=0 AND COALESCE(l.base_amount,0)=0
                           AND COALESCE(l.quantity,0)*COALESCE(l.rate,0) > 0 AND po.quotation_id IS NOT NULL") ?: [];
        $upd = db()->prepare("UPDATE po_line_items SET gst_pct=?, base_amount=?, tax_amount=?, total_amount=? WHERE id=?");
        $gstOf = [];
        foreach ($rows as $r) {
            $q = (int)$r['quotation_id'];
            if (!isset($gstOf[$q])) $gstOf[$q] = (float)(ops_val("SELECT gst_pct FROM quotations WHERE id=?", [$q]) ?: 0);
            [$base, $tax, $total] = po_line_amounts((float)$r['quantity'], (float)$r['rate'], $gstOf[$q]);
            $upd->execute([$gstOf[$q], $base, $tax, $total, (int)$r['id']]);
        }
        if (function_exists('setting_set')) setting_set('po_lines_backfill_v1', 'done');
    } catch (Throwable $e) {}
}

// One line's money: base = quantity × rate, tax = base × GST%, total = both.
function po_line_amounts($qty, $rate, $gstPct) {
    $base = round((float)$qty * (float)$rate, 2);
    $tax = round($base * (float)$gstPct / 100, 2);
    return [$base, $tax, round($base + $tax, 2)];
}

// Copy every line of a quotation onto an order. Replaces what is there, because
// a revision is the same order re-priced — but refuses when any line has
// already been consumed, since that consumption was measured against the old
// quantities and silently moving them would make the balance a lie.
function po_pull_quote_lines($poId, $quoteId) {
    $poId = (int)$poId; $quoteId = (int)$quoteId;
    if (!$poId || !$quoteId) return ['ok' => false, 'error' => 'Nothing to copy from.'];
    $used = (float)ops_val("SELECT COALESCE(SUM(consumed),0) FROM po_line_items WHERE purchase_order_id=?", [$poId]);
    if ($used > 0) return ['ok' => false, 'error' =>
        'Some of this order has already been used (' . rtrim(rtrim(number_format($used, 2, '.', ''), '0'), '.')
        . ' unit(s) consumed). Replacing the lines now would leave the balances describing quantities that no '
        . 'longer exist. Add or correct the lines by hand instead.'];
    $lines = ops_all("SELECT * FROM quote_lines WHERE quote_id=? ORDER BY line_no, id", [$quoteId]);
    if (!$lines) return ['ok' => false, 'error' => 'That quotation has no line items to copy.'];
    db()->prepare("DELETE FROM po_line_items WHERE purchase_order_id=?")->execute([$poId]);
    // Each line keeps the quotation's GST rate, and its base, tax and total, so
    // the order's figures match the quotation the client accepted.
    $gst = (float)(ops_val("SELECT gst_pct FROM quotations WHERE id=?", [$quoteId]) ?: 0);
    $ins = db()->prepare("INSERT INTO po_line_items (purchase_order_id,description,item_type,site,quantity,rate,consumed,gst_pct,base_amount,tax_amount,total_amount) VALUES (?,?,?,?,?,?,0,?,?,?,?)");
    foreach ($lines as $l) {
        $desc = trim((string)($l['description'] ?? '')) ?: (trim((string)($l['service_type'] ?? '')) ?: 'Line ' . (int)$l['line_no']);
        $rate = ($l['rate'] === null || $l['rate'] === '') ? null : (float)$l['rate'];
        [$base, $tax, $total] = po_line_amounts((float)($l['qty'] ?? 0), (float)$rate, $gst);
        $ins->execute([$poId, mb_substr($desc, 0, 200), (string)($l['unit'] ?? 'MANDAY'), mb_substr(trim((string)($l['location'] ?? '')), 0, 200),
                       (float)($l['qty'] ?? 0), $rate, $gst, $base, $tax, $total]);
    }
    db()->prepare("UPDATE partner_purchase_orders SET quotation_id=?, lines_synced_at=? WHERE id=?")
        ->execute([$quoteId, date('c'), $poId]);
    return ['ok' => true, 'count' => count($lines)];
}

// The quotation an order came from, and whether it has moved on since.
function po_quote_status($po) {
    $qid = (int)($po['quotation_id'] ?? 0);
    if (!$qid) return null;
    $q = ops_one("SELECT id, quote_no, rev, is_current, status FROM quotations WHERE id=?", [$qid]);
    if (!$q) return null;
    // The revision that is current now, which may not be the one this came from.
    $cur = ops_one("SELECT id, quote_no, rev FROM quotations WHERE quote_no=? AND is_current=1", [$q['quote_no']]);
    return ['from' => $q, 'current' => $cur,
            'stale' => $cur && (int)$cur['id'] !== $qid,
            'synced' => (string)($po['lines_synced_at'] ?? '')];
}

// Every current quotation for this client, for the purchase-order form. Unlike
// the contract list this one does NOT hide the quotations that already carry a
// contract number — a PO usually arrives against exactly those, and hiding them
// is what forced people to retype the lines by hand.
function quotations_for_po($clientId) {
    $clientId = (int)$clientId;
    if (!$clientId) return [];
    $rows = ops_all("SELECT q.id, q.quote_no, q.rev, q.status, q.subject, q.total_amount, q.subtotal, q.gst_amount, q.sbu,
                            q.contract_id, q.contract_number
                     FROM quotations q
                     WHERE q.client_id=? AND q.is_current=1 AND q.status NOT IN ('LOST','REJECTED')
                     ORDER BY (q.status='ACCEPTED') DESC, q.id DESC", [$clientId]);
    foreach ($rows as &$r)
        $r['line_count'] = (int)ops_val("SELECT COUNT(*) FROM quote_lines WHERE quote_id=?", [$r['id']]);
    unset($r);
    return $rows;
}

function quotations_awaiting_contract($clientId) {
    $clientId = (int)$clientId;
    if (!$clientId) return [];
    return ops_all("SELECT id, quote_no, rev, status, subject, total_amount, subtotal, gst_amount, created_at
                    FROM quotations
                    WHERE client_id=? AND is_current=1
                      AND (contract_number='' OR contract_number IS NULL)
                      AND status NOT IN ('LOST','REJECTED')
                    ORDER BY (status='ACCEPTED') DESC, id DESC", [$clientId]);
}

// ---------------------------------------------------------------------------
//  Overrides
// ---------------------------------------------------------------------------
// A granted, unused, still-valid override for this quotation and reason.
function override_live($quoteId, $kind) {
    $rows = ops_all("SELECT * FROM contract_overrides
                     WHERE quotation_id=? AND kind=? AND status='APPROVED'
                     ORDER BY id DESC", [(int)$quoteId, $kind]);
    $today = date('Y-m-d');
    foreach ($rows as $r) {
        if (($r['valid_until'] ?? '') !== '' && $r['valid_until'] < $today) continue;
        if ((int)$r['uses_allowed'] > 0 && (int)$r['uses_taken'] >= (int)$r['uses_allowed']) continue;
        return $r;
    }
    return null;
}
function override_open($quoteId, $kind) {
    return ops_one("SELECT * FROM contract_overrides
                    WHERE quotation_id=? AND kind=? AND status IN ('PENDING','ENDORSED')
                    ORDER BY id DESC", [(int)$quoteId, $kind]);
}
// The single question a scheduling screen needs answered.
//   ['allowed'=>bool, 'state'=>..., 'reason'=>text, 'override'=>row|null, 'pending'=>row|null]
//  $call — the call being scheduled: its own contract (a group company's) is the one checked (K).
function contract_gate($quoteId, $call = null) {
    $st = contract_state($quoteId, null, is_array($call) ? $call : null);
    $res = ['allowed' => true, 'state' => $st['state'], 'info' => $st, 'override' => null, 'pending' => null, 'reason' => ''];
    if (!contract_state_blocks($st['state'])) return $res;
    $kind = $st['state'] === 'EXPIRED' ? 'EXPIRED' : 'EXHAUSTED';
    $live = override_live($quoteId, $kind);
    if ($live) { $res['override'] = $live; $res['reason'] = 'Allowed by a granted exception.'; return $res; }
    $res['allowed'] = false;
    $res['pending'] = override_open($quoteId, $kind);
    $res['reason'] = $st['state'] === 'EXPIRED'
        ? (!empty($st['own_contract']) ? 'Contract ' . $st['contract_number'] . ', the one this ' . Tl('call') . ' is raised on,' : 'The contract behind this order')
          . ' expired on ' . fdate($st['end_date'], 'an earlier date') . '.'
        : 'The quantity sold on this order has been used up (' . rtrim(rtrim(nf((float)$st['qty_used'], 2), '0'), '.')
          . ' of ' . rtrim(rtrim(nf((float)$st['qty_total'], 2), '0'), '.') . ').';
    return $res;
}
// Count an override against its allowance once work is actually booked.
function override_consume($row) {
    if (!$row) return;
    db()->prepare("UPDATE contract_overrides SET uses_taken=uses_taken+1 WHERE id=?")->execute([(int)$row['id']]);
}

// Who should be told about this quotation's contract? Owner, their reporting
// manager, and the head of the owning office.
function contract_notify_emails($quoteId) {
    $q = ops_one("SELECT owner_id, office_id FROM quotations WHERE id=?", [(int)$quoteId]);
    if (!$q) return [];
    $ids = [];
    if (!empty($q['owner_id'])) {
        $ids[] = (int)$q['owner_id'];
        $mgr = ops_val("SELECT reports_to_id FROM users WHERE id=?", [(int)$q['owner_id']]);
        if ($mgr) $ids[] = (int)$mgr;
    }
    if (!empty($q['office_id'])) {
        $head = ops_val("SELECT head_user_id FROM offices WHERE id=?", [(int)$q['office_id']]);
        if ($head) $ids[] = (int)$head;
    }
    $out = [];
    foreach (array_unique(array_filter($ids)) as $id) {
        $em = trim((string)ops_val("SELECT email FROM users WHERE id=? AND is_active=1", [$id]));
        if ($em !== '') $out[] = $em;
    }
    return array_values(array_unique($out));
}

// ---------------------------------------------------------------------------
//  Daily reminder — contracts running out of time
//
//  Sent once per contract per warning window, so a month of daily mail does
//  not train everyone to ignore it. Re-arms if the end date is extended.
// ---------------------------------------------------------------------------
function contracts_expiry_reminders($today = null) {
    $today = $today ?: date('Y-m-d');
    $horizon = date('Y-m-d', strtotime($today . ' +' . contract_warn_days() . ' days'));
    $rows = ops_all("SELECT c.*, q.id qid, q.quote_no, q.rev, q.client_name
                     FROM partner_contracts c
                     LEFT JOIN quotations q ON q.contract_id = c.id AND q.is_current=1
                     WHERE c.is_active=1 AND c.end_date<>'' AND c.end_date<=? AND c.end_date>=?",
                     [$horizon, $today]);
    $sent = 0;
    foreach ($rows as $c) {
        if (($c['expiry_notified'] ?? '') === $c['end_date']) continue;   // already warned for this end date
        $left = days_between($today, $c['end_date']);
        // contract_notify_emails() returns a list; manager_emails() returns a
        // ready-made comma-separated string. Normalise to one string here rather
        // than assuming either shape.
        $list = $c['qid'] ? contract_notify_emails((int)$c['qid']) : [];
        $to = $list ? implode(',', $list) : (string)manager_emails();
        if ($to !== '') {
            $subj = 'Contract expiring in ' . (int)$left . ' day(s): ' . $c['contract_number'];
            $body = "Contract " . $c['contract_number'] . ($c['title'] ? ' — ' . $c['title'] : '')
                . "\nClient: " . ($c['client_name'] ?: '—')
                . "\nEnds: " . fdate($c['end_date'])
                . "\n\nOnce it expires, no further inspection can be scheduled against it unless the Super Admin\n"
                . "grants an exception. Renew it, or extend the end date, before then.\n\n" . app_name();
            ops_mail($to, $subj, $body, '', 'contract_expiry');
            $sent++;
        }
        db()->prepare("UPDATE partner_contracts SET expiry_notified=? WHERE id=?")->execute([$c['end_date'], (int)$c['id']]);
    }
    return $sent;
}

// ---------------------------------------------------------------------------
//  Handler: request an exception, endorse it, grant it
//
//  Two people on purpose. Over-serving an order or working past its end date
//  is a commercial decision, so the Branch Manager endorses that it is genuinely
//  needed and the Super Admin decides whether the company will carry it.
// ---------------------------------------------------------------------------
function can_endorse_override() {
    return is_master() || in_array(current_user()['role'] ?? '', ['BRANCH_MANAGER','SBU_HEAD','BUSINESS_DIRECTOR'], true)
        || can('users.manage.branch');
}
function can_grant_override() { return is_master(); }

// ===========================================================================
//  Contract number — automatic generation, opening approval, idle auto-close
// ===========================================================================

// A structured, unique contract number: BRANCH / C / FY / 00001, e.g.
// AHM/C/25-26/00042. The branch and financial year make it readable and keep
// it unique across the company; the running number is the next free one.
//  Owner, 9 Dec 2026 (ADR-006, BOSS-7): a company whose accounts system (BOSS, Tally…) gives
//  every contract number. Then this software never makes one — the number is typed as given.
//  One setting (Admin → Approvals → Sales → Contract), off by default.
function contract_numbers_external() {
    return function_exists('setting_get') && (string) setting_get('contract_numbers_from', 'here') === 'accounts';
}
function contract_number_external_msg() {
    return 'Type the contract number your accounts system gave. This company\'s contract numbers come from its accounts system, '
         . 'so none is made here (Admin → Approvals → Sales → Contract).';
}
function gen_contract_number($branchId = null) {
    $code = 'GEN';
    if ($branchId) {
        $o = ops_one("SELECT code, name FROM offices WHERE id=?", [(int)$branchId]);
        if ($o && trim((string)$o['code']) !== '') $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $o['code']));
    }
    $fy = function_exists('fy_label') && function_exists('current_fy') ? fy_label(current_fy()) : date('y');
    $prefix = $code . '/C/' . $fy . '/';
    for ($n = 1; $n < 100000; $n++) {
        $no = $prefix . str_pad((string)$n, 5, '0', STR_PAD_LEFT);
        if (!ops_one("SELECT id FROM partner_contracts WHERE contract_number=?", [$no])) return $no;
    }
    return $prefix . date('YmdHis');
}

const CONTRACT_OPEN_STATES = [
    'PENDING'  => 'Pending approval',
    'OPEN'     => 'Open / in force',
    'REJECTED' => 'Opening rejected',
    'CLOSED'   => 'Closed',
];

// ---------------------------------------------------------------------------
//  WHO OPENS A CONTRACT — each company's own rule (owner, 13 Nov 2026)
//
//  "Hope these approvals are not hard coded in our application. All approvals
//   shall be set by the individual organisation as per their own requirements."
//
//  They WERE hard-coded: a manager (Operation Manager / BU Head / Admin /
//  Business Director, or anyone who manages a branch's users) endorsed, then a
//  Branch Manager approved, and never the same person. That is still the rule a
//  company gets until it says otherwise — nothing changes for a company that
//  never opens the setting. What a company may now decide, under Admin →
//  Approvals → Sales → Contract:
//      · how many signatures: any number (owner 26 Nov 2026; five from 24 Nov), two, one, or
//        none (the contract opens when it is registered);
//      · who gives each: any of its roles (its own custom roles included), and/or
//        one named person;
//      · whether one person may give both.
//  Stored in settings: contract_open_signatures ('0', '1', '2', … any number),
//  contract_sig1_roles / contract_sig2_roles (comma list), contract_sig1_user /
//  contract_sig2_user (a user id), contract_same_person ('yes'|'no').
//  "Signature 2" is always the FINAL approval; "signature 1" exists only when
//  two or more are asked for. The Master Admin can always sign, as before.
//
//  Q-08 (owner, 24 Nov 2026: "Yes"): up to FIVE ordered signatures. The settings
//  keep their meaning — slot 1 is the first signature, slot 2 the final approval —
//  and slots 3, 4 and 5 (contract_sig3_roles … contract_sig5_user) are the
//  signatures in between, in that order. So with five: slot 1 → 3 → 4 → 5 → 2.
//  Each one waits for the one before it. A middle slot has no standard holder: the
//  company names who gives it (until then only the Master Admin can).
// ---------------------------------------------------------------------------
const CONTRACT_SIG_STANDARD = [
    1 => ['OPERATION_MANAGER', 'SBU_HEAD', 'ADMIN', 'BUSINESS_DIRECTOR'],
    2 => ['BRANCH_MANAGER', 'BRANCH_APP_MANAGER'],
    3 => [], 4 => [], 5 => [],
];
//  How many signature boxes the settings screen always offers (the slots 1…5 of 24 Nov).
const CONTRACT_SIG_MAX = 5;
//  "As many as needed" (owner, 26 Nov 2026, Q-08 follow-up): a company may ask for any number
//  of signatures. This is only a technical safety limit so a typing slip (e.g. 500) cannot make
//  every contract screen ask for hundreds of signatures — it is not a business rule.
const CONTRACT_SIG_HARD_LIMIT = 50;
//  The number of signatures the company asked for, from the stored setting (2 when unset).
function contract_sig_count_setting() {
    $raw = function_exists('setting_get') ? trim((string)setting_get('contract_open_signatures', '')) : '';
    if ($raw === '' || !ctype_digit($raw)) return 2;
    return min(CONTRACT_SIG_HARD_LIMIT, (int)$raw);
}
//  The slots that exist for $n signatures: 1 and 2, and 3…$n in between (at least 1…5).
function contract_sig_slot_ids($n) { return range(1, max(CONTRACT_SIG_MAX, (int)$n)); }

//  The slots, in signing order, for $n signatures: 1 → [2]; 2 → [1, 2];
//  3 → [1, 3, 2]; 5 → [1, 3, 4, 5, 2]; 7 → [1, 3, 4, 5, 6, 7, 2]. The last is always the final approval.
function contract_sig_order($n) {
    $n = min(CONTRACT_SIG_HARD_LIMIT, (int)$n);
    if ($n <= 0) return [];
    if ($n === 1) return [2];
    return array_merge([1], $n >= 3 ? range(3, $n) : [], [2]);
}
//  A slot's name for people: "first signature", "signature 3 of 5", "final approval".
function contract_sig_slot_name($slot, $n) {
    if ((int)$slot === 2) return 'final approval';
    if ((int)$slot === 1) return 'first signature';
    $pos = array_search((int)$slot, contract_sig_order($n), true);
    return 'signature ' . ($pos === false ? (int)$slot - 1 : $pos + 1) . ' of ' . (int)$n;
}

function contract_open_rule() {
    $n = contract_sig_count_setting();
    $all = function_exists('roles_all') ? roles_all() : ORG_ROLES;
    $sig = [];
    foreach (contract_sig_slot_ids($n) as $i) {
        $roles = [];
        foreach (explode(',', (string)setting_get('contract_sig' . $i . '_roles', '')) as $r) {
            $r = strtoupper(trim($r));
            if ($r !== '' && isset($all[$r]) && !in_array($r, $roles, true)) $roles[] = $r;
        }
        $uid = (int)setting_get('contract_sig' . $i . '_user', 0);
        if ($uid && !ops_one("SELECT id FROM users WHERE id=? AND is_active=1", [$uid])) $uid = 0;   // a person who has left signs nothing
        $own = (bool)($roles || $uid);
        $sig[$i] = ['roles' => $own ? $roles : (CONTRACT_SIG_STANDARD[$i] ?? []), 'user' => $uid, 'standard' => !$own];
    }
    return ['signatures' => $n, 'same_person' => (string)setting_get('contract_same_person', 'no') === 'yes', 'sig' => $sig];
}

//  A later change to an OPEN contract (value, dates, quantities, billing terms)
//  follows the same signatures as opening it. With "no signature" for opening,
//  a change still takes the one final approval: an amendment rewrites a contract
//  that is already in force, and nothing else stands between the request and
//  the new figures.
function contract_amend_signatures() { return max(1, (int)contract_open_rule()['signatures']); }

//  Does this person hold signature 1 (first) or 2 (final)? $u is a users row.
//  $c (optional) is the contract: a person whose role is confined to their branch
//  signs only that branch's contracts; central / all-India scope signs any
//  (owner, 29 Nov 2026 — "Those with branch role they are limited to branch and
//  with central or all India rights they can do approval").
function contract_sig_user_holds($i, $u, $rule = null, $c = null) {
    if (!contract_sig_role_holds($i, $u, $rule)) return false;
    return $c === null || contract_sig_covers($u, $c);
}
//  Is the contract's branch inside this person's office scope? A contract with no
//  branch recorded is not limited (as before).
function contract_sig_covers($u, $c) {
    $b = (int)(is_array($c) ? ($c['branch_id'] ?? 0) : 0);
    if (!$b || !$u || !function_exists('user_scope_covers')) return true;
    return user_scope_covers($u, $b, '');
}
function contract_sig_role_holds($i, $u, $rule = null) {
    if (!$u) return false;
    $rule = $rule ?: contract_open_rule(); $s = $rule['sig'][$i] ?? null; if (!$s) return false;
    if ($s['user'] && (int)($u['id'] ?? 0) === (int)$s['user']) return true;
    $role = strtoupper((string)($u['role'] ?? ''));
    foreach ($s['roles'] as $r) if (function_exists('user_holds_approver_role') ? user_holds_approver_role($role, $r) : $role === $r) return true;
    //  The standard first signature has always included "anyone who manages a branch's users".
    if ($i === 1 && $s['standard']) {
        $me = function_exists('current_user') ? current_user() : null;
        if ($me && (int)($me['id'] ?? 0) === (int)($u['id'] ?? -1)) return can('users.manage.branch');
        return function_exists('user_effective_perms') && in_array('users.manage.branch', user_effective_perms($u), true);
    }
    return false;
}

//  The first signature — only when the company asks for two.
function can_endorse_contract_open($c = null) {
    if (is_master()) return true;
    $rule = contract_open_rule();
    return max(1, $rule['signatures']) >= 2 && contract_sig_user_holds(1, current_user(), $rule, $c);
}
//  A signature between the first and the final one (only with three or more).
function can_sign_contract_middle($u = null) {
    if (is_master()) return true;
    $rule = contract_open_rule(); $n = max(1, (int)$rule['signatures']);
    if ($n < 3) return false;
    $u = $u ?: current_user();
    foreach (contract_sig_order($n) as $slot) if ($slot >= 3 && contract_sig_user_holds($slot, $u, $rule)) return true;
    return false;
}
//  Anyone who gives any signature on opening (or amending) a contract.
function contract_is_signer() {
    return can_endorse_contract_open() || can_approve_contract_open() || can_sign_contract_middle();
}
//  The signatures given between the first and the final one, still standing
//  (not voided by a re-opening): slot => row.
function contract_mid_sigs($contractId, $amendmentId = 0) {
    $out = [];
    if (!(int)$contractId) return $out;
    foreach (ops_all("SELECT * FROM contract_signatures WHERE contract_id=? AND amendment_id=? AND COALESCE(voided_at,'')='' ORDER BY id", [(int)$contractId, (int)$amendmentId]) ?: [] as $r)
        if (!isset($out[(int)$r['slot']])) $out[(int)$r['slot']] = $r;
    return $out;
}
//  A re-opening (or a change that restarts the signatures) voids them — kept, never deleted.
function contract_mid_void($contractId, $amendmentId = 0) {
    try { db()->prepare("UPDATE contract_signatures SET voided_at=? WHERE contract_id=? AND amendment_id=? AND COALESCE(voided_at,'')=''")
        ->execute([date('c'), (int)$contractId, (int)$amendmentId]); } catch (Throwable $e) {}
}
//  The final approval.
function can_approve_contract_open($c = null) {
    return is_master() || contract_sig_user_holds(2, current_user(), null, $c);
}
//  The refusal in words: not a signer at all, or a signer of another branch.
function contract_sig_refusal($c, $what) {
    $u = current_user();
    if ($c && !contract_sig_covers($u, $c)) {
        $b = (string)(ops_val("SELECT name FROM offices WHERE id=?", [(int)($c['branch_id'] ?? 0)]) ?: 'another branch');
        return 'This contract belongs to ' . $b . '. Your role covers your own branch only, so ' . $what . ' must come from ' . $b . '\'s own people or from someone with central / all-India rights.';
    }
    return 'You are not one of the people who give ' . $what . '.';
}

//  The people who can give a signature, for the messages ("it now waits for
//  Asha Rao, Vikram Shah"). The contract's own branch first. Never the Master
//  Admin — a company should not read that its contracts wait for the owner.
function contract_sig_people($i, $c = null, $exceptId = 0, $rule = null) {
    $rule = $rule ?: contract_open_rule(); $out = [];
    foreach (ops_all("SELECT * FROM users WHERE is_active=1 AND COALESCE(is_superuser,0)=0 AND role<>'MASTER_ADMIN' ORDER BY first_name, username") ?: [] as $u)
        if ((int)$u['id'] !== (int)$exceptId && contract_sig_user_holds($i, $u, $rule, $c ?: null)) $out[] = $u;
    //  People who SIT in the contract's branch first, then others whose scope covers
    //  it, then the rest — so the three names shown are the ones to walk over to.
    $branch = (int)($c['branch_id'] ?? 0);
    if ($branch) {
        $rank = fn($u) => (int)($u['home_office_id'] ?? 0) === $branch ? 2 : ((function_exists('user_scope_covers') && user_scope_covers($u, $branch, '')) ? 1 : 0);
        usort($out, fn($a, $b) => $rank($b) <=> $rank($a));
    }
    return $out;
}
//  Who a signature is addressed to, in words: "Branch Manager or Branch Application Manager".
function contract_sig_label($i, $rule = null) {
    $rule = $rule ?: contract_open_rule(); $s = $rule['sig'][$i] ?? ['roles' => [], 'user' => 0, 'standard' => true]; $bits = [];
    foreach ($s['roles'] as $r) $bits[] = function_exists('role_name') ? role_name($r) : $r;
    if ($s['user']) { $u = ops_one("SELECT * FROM users WHERE id=?", [(int)$s['user']]); if ($u) $bits[] = user_name($u); }
    if ($i === 1 && $s['standard']) $bits[] = 'anyone who manages a branch\'s users';
    if (!$bits) return 'nobody yet';
    $last = array_pop($bits);
    return $bits ? implode(', ', $bits) . ' or ' . $last : $last;
}
//  "Asha Rao, Vikram Shah and 2 more" — or, honestly, that nobody can sign yet.
function contract_sig_names($i, $c = null, $exceptId = 0, $rule = null) {
    $rule = $rule ?: contract_open_rule();
    $p = contract_sig_people($i, $c, $exceptId, $rule);
    if (!$p) return 'nobody yet — no active person holds it (' . contract_sig_label($i, $rule) . '). Set it under Admin → Approvals → Sales → Contract (the Master Admin can sign meanwhile)';
    $names = array_map('user_name', array_slice($p, 0, 3));
    return implode(', ', $names) . (count($p) > 3 ? ' and ' . (count($p) - 3) . ' more' : '');
}

//  The company's rule in one sentence, for the screens that used to say "a
//  manager endorses, then the branch manager approves".
function contract_rule_sentence($amend = false) {
    $rule = contract_open_rule(); $n = $amend ? contract_amend_signatures() : (int)$rule['signatures'];
    if ($n === 0) return 'no approval is needed — a contract opens as soon as it is registered';
    if ($n === 1) return 'one approval, from ' . contract_sig_label(2, $rule);
    if ($n >= 3) {
        $bits = [];
        foreach (contract_sig_order($n) as $slot) $bits[] = ($slot === 2 ? 'the final approval from ' : ($slot === 1 ? 'first ' : '')) . contract_sig_label($slot, $rule);
        $last = array_pop($bits);
        return $n . ' signatures, one after another — ' . implode(', then ', $bits) . ', then ' . $last
             . ($rule['same_person'] ? '' : ' (each from a different person)');
    }
    return 'two signatures — first ' . contract_sig_label(1, $rule) . ', then the final approval from ' . contract_sig_label(2, $rule)
         . ($rule['same_person'] ? '' : ' (two different people)');
}

//  Where one opening (or one amendment) stands, and what THIS viewer can do.
//  $first = ['at' => when the first signature was given, 'by_id' => who gave it].
//  Returns:
//    need     'first' | 'final'
//    waiting  who it waits for, in words — for everyone to read
//    primary  '' | 'endorse' | 'approve'   the one button to show
//    alt      '' | 'endorse'               a quieter second choice (see below)
//    hint     a line for this viewer, or ''
//    reject   may this viewer reject it
function contract_sign_stage(array $first, $c = null, $amend = false, $mid = null) {
    $rule = contract_open_rule(); $n = $amend ? contract_amend_signatures() : max(1, (int)$rule['signatures']);
    $me = current_user(); $meId = (int)($me['id'] ?? 0); $master = is_master();
    if ($n >= 3) return contract_sign_stage_many($n, $rule, $first, (array)$mid, $c, $me, $meId, $master);
    $h1 = $n === 2 && ($master || contract_sig_user_holds(1, $me, $rule, $c ?: null));
    $h2 = $master || contract_sig_user_holds(2, $me, $rule, $c ?: null);
    $signed = trim((string)($first['at'] ?? '')) !== '';
    $out = ['need' => 'final', 'waiting' => '', 'primary' => '', 'alt' => '', 'hint' => '', 'reject' => $h1 || $h2, 'signatures' => $n];
    if ($n === 2 && !$signed) {
        $out['need'] = 'first';
        $others = contract_sig_people(1, $c, $meId, $rule);
        $out['waiting'] = 'Waiting for the first signature — ' . contract_sig_names(1, $c, 0, $rule) . '. Then the final approval — ' . contract_sig_names(2, $c, 0, $rule) . '.';
        if ($master) { $out['primary'] = 'approve'; $out['alt'] = 'endorse'; $out['hint'] = 'As Master Admin you can open it yourself, or give only the first signature.'; }
        elseif ($h1 && $h2 && !$rule['same_person']) {
            //  Someone who can give EITHER signature but not both. The owner pressed
            //  "Endorse" as Branch Manager and was then told it was "with the branch
            //  manager": so such a person is treated as the final approver, and is
            //  offered the first signature only when nobody else could give it.
            if ($others) { $out['alt'] = 'endorse'; $out['hint'] = 'You give the final approval, after the first signature. (You can give the first signature instead — but then someone else must give the final approval.)'; }
            else { $out['primary'] = 'endorse'; $out['hint'] = 'Nobody else can give the first signature. If you give it, the final approval must come from someone else.'; }
        }
        elseif ($h1) $out['primary'] = 'endorse';
        elseif ($h2) $out['hint'] = 'You give the final approval, after the first signature.';
        return $out;
    }
    $byMe = $n === 2 && $signed && (int)($first['by_id'] ?? 0) === $meId && $meId !== 0;
    $blocked = $byMe && !$rule['same_person'] && !$master;
    $out['waiting'] = ($n === 2 ? 'First signature given. Waiting for the final approval — ' : 'Waiting for approval — ')
                    . contract_sig_names(2, $c, ($n === 2 && !$rule['same_person']) ? (int)($first['by_id'] ?? 0) : 0, $rule) . '.';
    if ($h2 && !$blocked) $out['primary'] = 'approve';
    elseif ($h2 && $blocked) $out['hint'] = 'You gave the first signature, so the final approval must come from someone else.';
    return $out;
}
//  Q-08 — three to five signatures, one after another (slot order from
//  contract_sig_order()). Same answer shape as contract_sign_stage(), plus
//  'slot' (the slot waiting now) and 'step' (its place, 1-based). need is
//  'first' | 'middle' | 'final'; primary/alt add 'sign' for a middle signature.
function contract_sign_stage_many($n, $rule, array $first, array $mid, $c, $me, $meId, $master) {
    $order = contract_sig_order($n);
    $signedBy = [];
    if (trim((string)($first['at'] ?? '')) !== '') $signedBy[1] = (int)($first['by_id'] ?? 0);
    foreach ($mid as $slot => $r) $signedBy[(int)$slot] = (int)($r['signed_by_id'] ?? 0);
    $next = 2; $step = $n;
    foreach ($order as $i => $slot) { if ($slot === 2) break; if (!isset($signedBy[$slot])) { $next = $slot; $step = $i + 1; break; } }
    $given = $step - 1;
    $iSigned = $meId !== 0 && in_array($meId, $signedBy, true);
    $blocked = $iSigned && !$rule['same_person'] && !$master;
    $exclude = !$rule['same_person'] ? array_values($signedBy) : [];
    $part = function ($slot) use ($n, $c, $rule, $exclude) {
        $people = array_filter(contract_sig_people($slot, $c, 0, $rule), fn($u) => !in_array((int)$u['id'], $exclude, true));
        $names = $people ? implode(', ', array_map('user_name', array_slice(array_values($people), 0, 3))) . (count($people) > 3 ? ' and ' . (count($people) - 3) . ' more' : '')
                         : contract_sig_names($slot, $c, 0, $rule);
        return ($slot === 1 || $slot === 2 ? 'the ' : '') . contract_sig_slot_name($slot, $n) . ' — ' . $names;
    };
    $rest = [];
    foreach (array_slice($order, $step) as $slot) $rest[] = $part($slot);
    $waiting = ($given ? $given . ' of ' . $n . ' signatures given. ' : '') . 'Waiting for ' . $part($next) . '.'
             . ($rest ? ' Then ' . implode('; then ', $rest) . '.' : '');
    $holds = $master || contract_sig_user_holds($next, $me, $rule, $c ?: null);
    $action = $next === 1 ? 'endorse' : ($next === 2 ? 'approve' : 'sign');
    $reject = $master;
    foreach ($order as $slot) if (!$reject && contract_sig_user_holds($slot, $me, $rule, $c ?: null)) $reject = true;
    $out = ['need' => $next === 1 ? 'first' : ($next === 2 ? 'final' : 'middle'), 'slot' => $next, 'step' => $step,
            'waiting' => $waiting, 'primary' => '', 'alt' => '', 'hint' => '', 'reject' => $reject, 'signatures' => $n];
    if ($master) {
        $out['primary'] = 'approve';
        if ($action !== 'approve') { $out['alt'] = $action; $out['hint'] = 'As Master Admin you can open it yourself, or give only the ' . contract_sig_slot_name($next, $n) . '.'; }
    } elseif ($holds && !$blocked) $out['primary'] = $action;
    elseif ($holds && $blocked) $out['hint'] = 'You have already signed this, so the ' . contract_sig_slot_name($next, $n) . ' must come from someone else.';
    return $out;
}
function contract_open_stage(array $c) {
    $mid = max(1, (int)contract_open_rule()['signatures']) >= 3 ? contract_mid_sigs((int)($c['id'] ?? 0), 0) : [];
    return contract_sign_stage(['at' => $c['mgr_endorsed_at'] ?? '', 'by_id' => $c['mgr_endorsed_by_id'] ?? 0], $c, false, $mid);
}
function contract_amend_stage(array $c, array $am) {
    $mid = contract_amend_signatures() >= 3 ? contract_mid_sigs((int)($c['id'] ?? 0), (int)($am['id'] ?? 0)) : [];
    return contract_sign_stage(['at' => $am['endorsed_at'] ?? '', 'by_id' => $am['endorsed_by_id'] ?? 0], $c, true, $mid);
}
//  Everyone who has signed this opening / amendment so far (ids).
function contract_signer_ids(array $first, array $mid) {
    $ids = [];
    if (trim((string)($first['at'] ?? '')) !== '' && (int)($first['by_id'] ?? 0)) $ids[] = (int)$first['by_id'];
    foreach ($mid as $r) if ((int)($r['signed_by_id'] ?? 0)) $ids[] = (int)$r['signed_by_id'];
    return $ids;
}
//  Who a contract waits for — said to whoever just registered or signed it.
function contract_waiting_words(array $c) { return contract_open_stage($c)['waiting']; }

//  THE WHOLE SIGNATURE CHAIN, step by step (owner, 1 Dec 2026 — Q-06: "a full chain
//  with whom what is pending is not shown"). One row per signature in signing order:
//    ['slot', 'name' ("First signature"), 'state' done|now|later, 'by', 'at', 'who']
//  'who' names the people who can give a step that is not yet given (only people who
//  can sign THIS contract — its branch, see contract_sig_covers()). $am: the pending
//  amendment when the chain is the amendment's.
function contract_sig_chain(array $c, $am = null) {
    $rule = contract_open_rule();
    $n = $am ? contract_amend_signatures() : max(0, (int)$rule['signatures']);
    $order = contract_sig_order($n);
    if (!$order) return [];
    $mid = contract_mid_sigs((int)($c['id'] ?? 0), $am ? (int)($am['id'] ?? 0) : 0);
    $given = [];
    $f = $am ? ['by' => $am['endorsed_by'] ?? '', 'id' => $am['endorsed_by_id'] ?? 0, 'at' => $am['endorsed_at'] ?? '']
             : ['by' => $c['mgr_endorsed_by'] ?? '', 'id' => $c['mgr_endorsed_by_id'] ?? 0, 'at' => $c['mgr_endorsed_at'] ?? ''];
    if ($n >= 2 && trim((string)$f['at']) !== '') $given[1] = $f;
    foreach ($mid as $slot => $r) $given[(int)$slot] = ['by' => $r['signed_by'] ?? '', 'id' => $r['signed_by_id'] ?? 0, 'at' => $r['signed_at'] ?? ''];
    $fin = $am ? (strtoupper((string)($am['status'] ?? '')) === 'APPROVED' ? ['by' => $am['decided_by'] ?? '', 'id' => $am['decided_by_id'] ?? 0, 'at' => $am['decided_at'] ?? ''] : null)
               : (trim((string)($c['bm_approved_at'] ?? '')) !== '' ? ['by' => $c['bm_approved_by'] ?? '', 'id' => $c['bm_approved_by_id'] ?? 0, 'at' => $c['bm_approved_at'] ?? ''] : null);
    if ($fin) $given[2] = $fin;
    $signers = array_values(array_filter(array_map(fn($g) => (int)$g['id'], $given)));
    $out = []; $nowSet = false;
    foreach ($order as $slot) {
        $row = ['slot' => $slot, 'name' => ucfirst(contract_sig_slot_name($slot, $n)), 'state' => 'later', 'by' => '', 'at' => '', 'who' => ''];
        if (isset($given[$slot])) { $row['state'] = 'done'; $row['by'] = (string)$given[$slot]['by']; $row['at'] = (string)$given[$slot]['at']; }
        else {
            if (!$nowSet) { $row['state'] = 'now'; $nowSet = true; }
            $people = array_filter(contract_sig_people($slot, $c, 0, $rule), fn($u) => $rule['same_person'] || !in_array((int)$u['id'], $signers, true));
            $names = array_map('user_name', array_slice(array_values($people), 0, 3));
            $row['who'] = $names ? implode(', ', $names) . (count($people) > 3 ? ' and ' . (count($people) - 3) . ' more' : '')
                                 : 'nobody yet — ' . contract_sig_label($slot, $rule);
        }
        $out[] = $row;
    }
    return $out;
}
//  The chain drawn as numbered steps: ✓ given (by whom, when) · ⏳ waiting now (with whom) · ○ later.
function contract_sig_chain_html(array $steps, $compact = false) {
    if (!$steps) return '';
    //  Owner, 2 Dec 2026: the one step bar — a circle per signature; tap it for who and when.
    //  Compact (the Approvals list) shows the row only; the contract page opens the one waiting.
    $bar = [];
    foreach ($steps as $i => $s) {
        $txt = $s['state'] === 'done'
            ? 'Given by <b>' . e($s['by'] ?: '—') . '</b>' . ($s['at'] !== '' ? ' · ' . e(fdate(substr($s['at'], 0, 10))) . ' ' . e(substr($s['at'], 11, 5)) : '')
            : ($s['state'] === 'now' ? 'Waiting with <b>' . e($s['who']) . '</b>' : 'Then ' . e($s['who']) . ', after the signature before');
        $bar[] = ['short' => $s['name'], 'label' => 'Signature ' . ($i + 1) . ' · ' . $s['name'], 'state' => $s['state'] === 'later' ? 'todo' : $s['state'],
            'word' => $s['state'] === 'done' ? 'Signed' : ($s['state'] === 'now' ? 'Waiting' : 'Next'),
            'body' => '<div class="sb-text"><b>' . e($s['name']) . '</b> — ' . $txt . '</div>'];
    }
    return stepbar($bar, ['aria' => 'Signatures', 'class' => 'sigchain-bar' . ($compact ? ' compact' : ''), 'select' => $compact ? -1 : stepbar_pick($bar)]);
}

//  A contract has just been registered as PENDING. A company that asks for no
//  signature has it open there and then. Returns the status it now has.
function contract_after_register($contractId, $quoteId = 0) {
    if ((int)contract_open_rule()['signatures'] !== 0) return 'PENDING';
    db()->prepare("UPDATE partner_contracts SET open_status='OPEN', is_active=1, opened_at=? WHERE id=? AND COALESCE(open_status,'')='PENDING'")->execute([date('c'), (int)$contractId]);
    $no = (string)ops_val("SELECT contract_number FROM partner_contracts WHERE id=?", [(int)$contractId]);
    if ($quoteId && function_exists('crm_log_change')) crm_log_change((int)$quoteId, 'Contract ' . $no . ' OPENED at registration — this company asks for no approval to open a contract.');
    return 'OPEN';
}

//  OPENED, AND NO WORK ORDER YET (owner, 13 Nov 2026 — bounce list 1.6). "Opened and
//  floated to operations" was an e-mail and nothing else: the coordinator's dashboard
//  went on saying "You're all caught up". These are the contracts that were opened
//  through approval and have not had a single work order raised under their number —
//  within the viewer's own branch scope. A contract leaves the list with its first work
//  order, or when it is closed. No time limit is invented here.
//  WHEN A NEW CONTRACT IS ON THE LIST (owner, 14 Nov 2026 — options C + D): from its start date (an
//  annual or rate contract signed today for work from April is not "new work" yet) until its end date
//  (a contract that ran out without work is no longer anybody's cue), and not while a coordinator has
//  put it aside until a date. $which: 'now' (the list), 'later' (starting later), 'snoozed'.
function contracts_awaiting_first_call($which = 'now') {
    try {
        static $mig = false; if (!$mig && function_exists('contracts_migrate')) { contracts_migrate(); $mig = true; }
        [$w, $a] = function_exists('scope_clause') ? scope_clause('pc.branch_id', 'pc.sbu') : ['1=1', []];
        $t = date('Y-m-d');
        $started = "(COALESCE(pc.start_date,'') = '' OR SUBSTR(pc.start_date,1,10) <= ?)";
        $notOver = "(COALESCE(pc.end_date,'') = '' OR SUBSTR(pc.end_date,1,10) >= ?)";
        $awake   = "(COALESCE(pc.fresh_snooze_until,'') = '' OR pc.fresh_snooze_until <= ?)";
        if ($which === 'later')        { $cond = "NOT $started AND $notOver"; $ca = [$t, $t]; }
        elseif ($which === 'snoozed')  { $cond = "$started AND $notOver AND NOT $awake"; $ca = [$t, $t, $t]; }
        else                           { $cond = "$started AND $notOver AND $awake"; $ca = [$t, $t, $t]; }
        return ops_all(
            "SELECT pc.*, COALESCE(bp.display_name, bp.legal_name) client_name, q.subject quote_subject
               FROM partner_contracts pc
               LEFT JOIN business_partners bp ON bp.id = pc.partner_id
               LEFT JOIN quotations q ON q.id = pc.quotation_id
              WHERE COALESCE(pc.open_status,'') = 'OPEN' AND COALESCE(pc.is_active,1) = 1
                AND COALESCE(pc.opened_at,'') <> '' AND COALESCE(pc.contract_number,'') <> ''
                AND NOT EXISTS (SELECT 1 FROM calls c WHERE c.contract_number = pc.contract_number)
                AND $cond
                AND $w
              ORDER BY pc.opened_at DESC, pc.id DESC", array_merge($ca, $a)) ?: [];
    } catch (Throwable $e) { return []; }
}
//  "No work yet — remind me on <date>" (owner, 14 Nov 2026 — option D). Returns '' or why not.
function contract_fresh_snooze($contractId, $until, $note, $byName) {
    $c = ops_one("SELECT * FROM partner_contracts WHERE id=?", [(int)$contractId]);
    if (!$c) return 'That contract was not found.';
    $mine = false;
    foreach (array_merge(contracts_awaiting_first_call('now'), contracts_awaiting_first_call('snoozed')) as $r) if ((int)$r['id'] === (int)$c['id']) $mine = true;
    if (!$mine) return 'That contract is not on your list of newly opened contracts.';
    $until = trim((string)$until);
    if ($until === '') {                                                       // back on the list now
        db()->prepare("UPDATE partner_contracts SET fresh_snooze_until='', fresh_snooze_note='', fresh_snoozed_by='' WHERE id=?")->execute([(int)$c['id']]);
        return '';
    }
    $d = DateTime::createFromFormat('Y-m-d', $until);
    if (!$d || $d->format('Y-m-d') !== $until) return 'Pick a real date to be reminded on.';
    if ($until <= date('Y-m-d')) return 'Pick a date after today.';
    if (trim((string)($c['end_date'] ?? '')) !== '' && $until > substr((string)$c['end_date'], 0, 10))
        return 'The contract ends on ' . fdate(substr((string)$c['end_date'], 0, 10)) . ' — pick a date before then.';
    db()->prepare("UPDATE partner_contracts SET fresh_snooze_until=?, fresh_snooze_note=?, fresh_snoozed_by=? WHERE id=?")
        ->execute([$until, substr(trim((string)$note), 0, 300), substr((string)$byName, 0, 150), (int)$c['id']]);
    if (function_exists('act_log')) act_log('PARTNER', (int)$c['partner_id'], 'SYSTEM', 'Contract ' . $c['contract_number'] . ' — no work yet; back on the coordinator\'s list on ' . fdate($until) . ' (' . $byName . ')', ['body' => (string)$note, 'auto' => 1]);
    return '';
}

//  What to tell whoever just registered a contract: it is open, or who it waits for.
function contract_registered_words($contractId) {
    $c = ops_one("SELECT * FROM partner_contracts WHERE id=?", [(int)$contractId]);
    if (!$c) return '';
    $os = strtoupper((string)($c['open_status'] ?? '') ?: 'OPEN');
    if ($os === 'PENDING') return 'registered — it is waiting for approval. ' . contract_open_stage($c)['waiting'];
    if ($os === 'OPEN' && (int)contract_open_rule()['signatures'] === 0) return 'registered and open — your company asks for no approval to open a contract.';
    return 'registered.';
}

//  Save the rule (Admin → Approvals → Sales → Contract). Only someone who may
//  change company settings. Returns what changed, in words.
function contract_rule_editable() { return is_master() || can('settings.manage'); }
function contract_rule_save(array $post) {
    if (!contract_rule_editable()) return [];
    $before = contract_open_rule(); $changed = []; $all = function_exists('roles_all') ? roles_all() : ORG_ROLES;
    //  Every box that was on the screen, however many signatures the company uses.
    $top = CONTRACT_SIG_MAX;
    foreach (array_keys($post) as $k) if (preg_match('/^contract_sig(\d+)_sent$/', (string)$k, $m)) $top = max($top, min(CONTRACT_SIG_HARD_LIMIT, (int)$m[1]));
    foreach (range(1, $top) as $i) {
        if (!array_key_exists('contract_sig' . $i . '_sent', $post)) continue;
        $roles = [];
        foreach ((array)($post['contract_sig' . $i . '_roles'] ?? []) as $r) { $r = strtoupper(trim((string)$r)); if (isset($all[$r]) && $r !== 'MASTER_ADMIN' && !in_array($r, $roles, true)) $roles[] = $r; }
        $uid = (int)($post['contract_sig' . $i . '_user'] ?? 0);
        if ($uid && !ops_one("SELECT id FROM users WHERE id=? AND is_active=1", [$uid])) $uid = 0;
        $was = $before['sig'][$i] ?? ['roles' => [], 'user' => 0, 'standard' => true];
        $sameRoles = !array_diff($roles, $was['roles']) && !array_diff($was['roles'], $roles);
        if ($sameRoles && $uid === (int)$was['user']) continue;                 // untouched — the standard rule stays the standard rule
        setting_set('contract_sig' . $i . '_roles', implode(',', $roles));
        setting_set('contract_sig' . $i . '_user', $uid ? (string)$uid : '');
        $changed[] = ($i === 1 ? 'First signature' : ($i === 2 ? 'Final approval' : 'Signature ' . ($i - 1) . ' (between the first and the final)')) . ' → ' . contract_sig_label($i);
    }
    return $changed;
}

// Latest date anything happened against a contract: the quotation itself, any
// call or job raised under its number, or an invoice against it. Used to decide
// when a contract has gone quiet.
function contract_last_activity_date($c) {
    $dates = [];
    $push = function ($d) use (&$dates) { $d = trim((string)$d); if ($d !== '') $dates[] = substr($d, 0, 10); };
    $push($c['opened_at'] ?: ($c['start_date'] ?: $c['created_at'] ?? ''));
    $no = (string)$c['contract_number']; $cid = (int)$c['id'];
    try { $push(ops_val("SELECT MAX(updated_at) FROM quotations WHERE contract_id=? OR (contract_number<>'' AND contract_number=?)", [$cid, $no])); } catch (Throwable $e) {}
    try { $push(ops_val("SELECT MAX(created_at) FROM calls WHERE contract_number<>'' AND contract_number=?", [$no])); } catch (Throwable $e) {}
    try { $push(ops_val("SELECT MAX(created_at) FROM jobs  WHERE contract_number<>'' AND contract_number=?", [$no])); } catch (Throwable $e) {}
    try { $push(ops_val("SELECT MAX(inspection_required_date) FROM calls WHERE contract_number<>'' AND contract_number=?", [$no])); } catch (Throwable $e) {}
    if (!$dates) return '';
    sort($dates);
    return end($dates);
}

// Pending money / work still hanging off a contract, so an auto-close cannot
// quietly bury an unbilled or unpaid job. Returns a short human summary, or ''.
function contract_pending_summary($c) {
    $no = (string)$c['contract_number']; if ($no === '') return ''; $bits = [];
    try {
        $openCalls = (int)ops_val("SELECT COUNT(*) FROM calls c WHERE c.contract_number=? AND COALESCE(c.status,'') NOT IN ('CLOSED','CANCELLED','COMPLETED')"
            . (function_exists('opk_call_live_sql') ? " AND " . opk_call_live_sql('c') : ''), [$no]);   // Stage 1 B2: lifecycle status too
        if ($openCalls) $bits[] = $openCalls . ' open ' . Tlp('call');
    } catch (Throwable $e) {}
    try {
        $openJobs = (int)ops_val("SELECT COUNT(*) FROM jobs WHERE contract_number=? AND COALESCE(closed_flag,0)=0", [$no]);
        if ($openJobs) $bits[] = $openJobs . ' open job(s)';
    } catch (Throwable $e) {}
    try {
        $inv = (int)ops_val("SELECT COUNT(*) FROM invoices WHERE contract_number=? AND COALESCE(status,'') <> 'CANCELLED'", [$no]);
        if ($inv) $bits[] = $inv . ' invoice(s) raised';
    } catch (Throwable $e) {}
    return $bits ? implode(', ', $bits) : '';
}

// ---------------------------------------------------------------------------
//  Daily sweep — a contract with no activity for two months is closed
//
//  A file that has gone quiet for two months is finished in practice; leaving
//  it "open" hides real exposure. It is closed automatically and, if it still
//  carries pending invoices or work, that is flagged to the people responsible
//  — the owner, the branch manager and back-office — rather than closed silently.
// ---------------------------------------------------------------------------
function contract_idle_days() { $d = (int)setting_get('contract_idle_close_days', 60); return $d > 0 ? $d : 60; }
// How many days before the idle-close a heads-up goes out (and the on-screen
// warning appears), so a close is never the first anyone hears of it.
function contract_idle_warn_days() { $d = (int)setting_get('contract_idle_warn_days', 14); return $d > 0 ? $d : 14; }

// How close an OPEN contract is to being auto-closed for inactivity — the SAME
// rule the cron enforces, exposed so it can be SHOWN before it acts. Returns
// ['due'=>bool, 'days_left'=>int, 'close_on'=>date, 'last'=>date, 'pending'=>str].
// 'due' is true once inside the warning window (days_left may be <=0 = overdue).
function contract_idle_status($c) {
    $os = strtoupper((string)($c['open_status'] ?? 'OPEN'));
    if ($os !== 'OPEN' || (int)($c['is_active'] ?? 1) !== 1) return ['due' => false];
    $last = contract_last_activity_date($c);
    if ($last === '') return ['due' => false];          // unknown → the cron leaves it too
    $closeOn  = date('Y-m-d', strtotime($last . ' +' . contract_idle_days() . ' days'));
    $daysLeft = (int)floor((strtotime($closeOn) - strtotime(date('Y-m-d'))) / 86400);
    return [
        'due'       => $daysLeft <= contract_idle_warn_days(),
        'days_left' => $daysLeft,
        'close_on'  => $closeOn,
        'last'      => $last,
        'pending'   => contract_pending_summary($c),
    ];
}

// A heads-up BEFORE the idle auto-close, so a contract is never closed out from
// under operations unannounced. One email per contract per warning window; it
// re-arms automatically if activity resumes and pushes the close date out (the
// flag is keyed on the activity date it was based on).
function contracts_idle_warn($today = null) {
    $today = $today ?: date('Y-m-d');
    $rows = ops_all("SELECT c.*, q.id qid, q.quote_no, q.client_name
                     FROM partner_contracts c
                     LEFT JOIN quotations q ON q.contract_id = c.id AND q.is_current=1
                     WHERE COALESCE(c.open_status,'OPEN')='OPEN' AND COALESCE(c.is_active,1)=1");
    $warned = 0;
    foreach ($rows as $c) {
        $st = contract_idle_status($c);
        if (empty($st['due']) || $st['days_left'] < 0) continue;    // not in window, or already due to close
        if ((string)($c['idle_notified'] ?? '') === (string)$st['last']) continue;   // already warned for this window
        $to = contract_responsible_emails($c);
        if ($to !== '') {
            $subj = 'Contract going idle — auto-closes ' . fdate($st['close_on']) . ': ' . $c['contract_number'];
            $body = "Contract " . $c['contract_number'] . ($c['title'] ? ' — ' . $c['title'] : '')
                . "\nClient: " . ($c['client_name'] ?: '—')
                . "\n\nNo activity since " . fdate($st['last']) . ". With no further " . Tlp('call') . " or "
                . Tlp('job') . " raised against it, it will auto-close on " . fdate($st['close_on'])
                . " (" . $st['days_left'] . " day(s) away)."
                . ($st['pending'] !== '' ? "\nStill pending: " . $st['pending'] . "." : "")
                . "\n\nTo keep it open, raise work against it. To let it close, no action is needed.\n\n" . app_name();
            ops_mail($to, $subj, $body, '', 'contract_idle_warn');
        }
        db()->prepare("UPDATE partner_contracts SET idle_notified=? WHERE id=?")->execute([(string)$st['last'], (int)$c['id']]);
        $warned++;
    }
    return $warned;
}

function contracts_idle_autoclose($today = null) {
    $today = $today ?: date('Y-m-d');
    $cut = date('Y-m-d', strtotime($today . ' -' . contract_idle_days() . ' days'));
    $rows = ops_all("SELECT c.*, q.id qid, q.quote_no, q.client_name
                     FROM partner_contracts c
                     LEFT JOIN quotations q ON q.contract_id = c.id AND q.is_current=1
                     WHERE COALESCE(c.open_status,'OPEN')='OPEN' AND COALESCE(c.is_active,1)=1");
    $closed = 0;
    foreach ($rows as $c) {
        $last = contract_last_activity_date($c);
        if ($last === '' || $last > $cut) continue;          // still active, or unknown → leave it
        $pending = contract_pending_summary($c);
        $reason = 'No activity since ' . fdate($last) . ' (' . contract_idle_days() . '+ days idle).'
                . ($pending !== '' ? ' Pending at close: ' . $pending . '.' : '');
        db()->prepare("UPDATE partner_contracts
                       SET open_status='CLOSED', is_active=0, auto_closed=1, closed_at=?, close_reason=?, last_activity_at=?
                       WHERE id=?")
           ->execute([date('c'), $reason, $last, (int)$c['id']]);
        if (function_exists('crm_log_change') && $c['qid']) {
            crm_log_change((int)$c['qid'], 'Contract ' . $c['contract_number'] . ' auto-closed — ' . $reason);
        }
        // Highlight to the responsible people only when something is still pending.
        if ($pending !== '') {
            $to = contract_responsible_emails($c);
            if ($to !== '') {
                $subj = 'Contract auto-closed with items still pending: ' . $c['contract_number'];
                $body = "Contract " . $c['contract_number'] . ($c['title'] ? ' — ' . $c['title'] : '')
                    . "\nClient: " . ($c['client_name'] ?: '—')
                    . "\n\n" . $reason
                    . "\n\nIt has been closed automatically after being idle. The pending items above still need to be\n"
                    . "settled or formally written off. Re-open the contract from the quotation if work continues.\n\n" . app_name();
                ops_mail($to, $subj, $body, '', 'contract_idle_close');
            }
        }
        db()->prepare("UPDATE partner_contracts SET idle_notified=? WHERE id=?")->execute([$today, (int)$c['id']]);
        $closed++;
    }
    return $closed;
}

// Owner + branch manager + accounts/back-office, deduplicated.
function contract_responsible_emails($c) {
    $emails = [];
    if (!empty($c['qid'])) foreach (contract_notify_emails((int)$c['qid']) as $e) $emails[] = $e;
    $mgr = (string)manager_emails();
    foreach (preg_split('/[,;]+/', $mgr) as $e) { $e = trim($e); if ($e !== '') $emails[] = $e; }
    try {
        $acc = ops_all("SELECT email FROM users WHERE role IN ('ACCOUNTANT','ACCOUNTS','ADMIN','MASTER_ADMIN','BRANCH_MANAGER') AND COALESCE(email,'')<>'' AND is_active=1");
        foreach ($acc as $r) $emails[] = $r['email'];
    } catch (Throwable $e) {}
    return implode(',', array_values(array_unique(array_filter($emails))));
}

// Find the current quotation a contract hangs off, for the thread + redirect.
function contract_quote_id($c) {
    $qid = 0;
    if (!empty($c['quotation_id'])) $qid = (int)$c['quotation_id'];
    if (!$qid) $qid = (int)ops_val("SELECT id FROM quotations WHERE contract_id=? AND is_current=1 ORDER BY id DESC LIMIT 1", [(int)$c['id']]);
    return $qid;
}

// ---------------------------------------------------------------------------
//  Handler: open a contract number under a two-signature approval
//
//  Registered by an accountant / coordinator as PENDING, endorsed by a manager,
//  approved by the branch manager — then it is OPEN and the order floats to
//  operations. Every step is written into the quotation thread with who and
//  when, so the full trail lives with the file.
// ---------------------------------------------------------------------------
// The endorse/approve hand-off, on its own screen — so the people who do it
// (Operation Manager / SBU head endorse, Branch Manager approves) reach the
// buttons without needing to open the quotation (which they may not have rights
// to view). Lists every contract still waiting to be opened, with the action
// each viewer can take inline. The write still goes through /contract-open.
function ops_contract_openings() {
    ops_require(contract_is_signer() || is_master(),
        'You are not part of the contract-opening approval.');
    $rows = ops_all(
        "SELECT pc.*, q.id quote_id, q.quote_no, q.rev, q.subject quote_subject,
                COALESCE(bp.display_name, bp.legal_name) client_name
         FROM partner_contracts pc
         LEFT JOIN quotations q ON q.id = pc.quotation_id
         LEFT JOIN business_partners bp ON bp.id = pc.partner_id
         WHERE COALESCE(pc.open_status,'') = 'PENDING'
         ORDER BY pc.requested_at, pc.id") ?: [];
    // A quote link is only useful to someone who can actually view quotes.
    $canSeeQuote = can('mod.quotes.view') || is_master();
    // The coordinators the endorsing manager can forward to — his own office's.
    $myOffice = (int)(current_user()['home_office_id'] ?? 0);
    $myCoordinators = $myOffice ? office_coordinators($myOffice) : [];
    view('ops/contract_openings', [
        'rows' => $rows,
        'canEndorse' => can_endorse_contract_open(),
        'canApprove' => can_approve_contract_open(),
        'ruleWords' => contract_rule_sentence(),
        'canSeeQuote' => $canSeeQuote,
        'myCoordinators' => $myCoordinators,
        'myOfficeName' => $myOffice ? (string)ops_val("SELECT name FROM offices WHERE id=?", [$myOffice]) : '',
    ]);
    return true;
}

function ops_contract_open($route, $method) {
    if ($route !== 'contract-open' || $method !== 'POST') return false;
    $pdo = db();
    $c = ops_one("SELECT * FROM partner_contracts WHERE id=?", [(int)($_POST['id'] ?? 0)]);
    if (!$c) { flash('That contract no longer exists.', 'error'); redirect('/quotes'); }
    $qid = contract_quote_id($c);
    $back = $qid ? ('/quote?id=' . $qid) : ('/partner?id=' . (int)$c['partner_id'] . '&tab=contracts');
    //  Signed from the "Contract openings" queue → back to the queue (only that one
    //  address is honoured). A signer who works from the queue may not be able to
    //  open the quotation at all.
    if (($_POST['from'] ?? '') === 'queue') $back = '/contract-openings';
    //  …or from the Approvals inbox (Stage 4, item 13) → back to the inbox.
    if (($_POST['from'] ?? '') === 'inbox') $back = '/approvals';
    $do = $_POST['do'] ?? '';
    $note = trim($_POST['note'] ?? '');
    $me = user_name(current_user());
    $meId = (int)(current_user()['id'] ?? 0);
    $status = $c['open_status'] ?: 'OPEN';

    if ($do === 'endorse') {
        ops_require(can_endorse_contract_open($c), contract_sig_refusal($c, 'the first signature for opening a contract'));
        if ($status !== 'PENDING') { flash('This contract is not awaiting a signature.', 'warning'); redirect($back); }
        if (trim((string)$c['mgr_endorsed_at']) !== '') { flash('The first signature has already been given.', 'warning'); redirect($back); }
        if (max(1, (int)contract_open_rule()['signatures']) < 2) { flash('Your company opens a contract with one approval — there is no first signature to give. Approve it instead.', 'warning'); redirect($back); }
        // The endorsing manager may nominate the coordinator who will own the
        // calls raised from this contract — an office has several, and naming one
        // here means the work does not later land in a shared inbox. Optional;
        // the coordinator can still be chosen (or changed) when a call is raised.
        $coordId = (int)($_POST['coordinator_id'] ?? 0) ?: null;
        $pdo->prepare("UPDATE partner_contracts SET mgr_endorsed_by=?, mgr_endorsed_by_id=?, mgr_endorsed_at=?, coordinator_id=? WHERE id=?")
            ->execute([$me, $meId, date('c'), $coordId, (int)$c['id']]);
        $coordNote = '';
        if ($coordId) { $cn = call_coordinator_name(['coordinator_id' => $coordId]); if ($cn !== '') $coordNote = ' Forwarded to ' . $cn . ' to coordinate.'; }
        //  Who it waits for now — by name (owner, 13 Nov 2026: signed in as Branch Manager,
        //  pressed Endorse, and was told it was "now with the branch manager").
        $now = contract_waiting_words(['mgr_endorsed_at' => date('c'), 'mgr_endorsed_by_id' => $meId] + $c);
        if ($qid) crm_log_change($qid, 'Contract ' . $c['contract_number'] . ' opening — first signature given by ' . $me . ($note !== '' ? ' — ' . $note : '') . '.' . $coordNote . ' ' . $now);
        flash('First signature given. ' . preg_replace('/^First signature given\\. /', '', $now) . $coordNote);
        redirect($back);
    }
    //  Q-08 — a signature between the first and the final one (three to five).
    if ($do === 'sign') {
        if ($status !== 'PENDING') { flash('This contract is not awaiting a signature.', 'warning'); redirect($back); }
        $rule = contract_open_rule(); $n = max(1, (int)$rule['signatures']);
        if ($n < 3) { flash('Your company asks for ' . ($n === 2 ? 'two signatures' : 'one approval') . ' — there is no middle signature to give.', 'warning'); redirect($back); }
        $stg = contract_open_stage($c); $slot = (int)($_POST['slot'] ?? 0);
        if ($stg['need'] !== 'middle' || (int)$stg['slot'] !== $slot) { flash('That signature is not the one waiting now. ' . $stg['waiting'], 'warning'); redirect($back); }
        ops_require(is_master() || contract_sig_user_holds($slot, current_user(), $rule, $c), contract_sig_refusal($c, 'the ' . contract_sig_slot_name($slot, $n)));
        $mid = contract_mid_sigs((int)$c['id'], 0);
        if (!$rule['same_person'] && !is_master() && $meId !== 0 && in_array($meId, contract_signer_ids(['at' => $c['mgr_endorsed_at'], 'by_id' => $c['mgr_endorsed_by_id']], $mid), true)) {
            flash('You have already signed this contract, so the ' . contract_sig_slot_name($slot, $n) . ' must come from someone else. ' . $stg['waiting'], 'error'); redirect($back);
        }
        $pdo->prepare("INSERT INTO contract_signatures (contract_id, amendment_id, slot, signed_by, signed_by_id, signed_at, voided_at) VALUES (?,?,?,?,?,?, '')")
            ->execute([(int)$c['id'], 0, $slot, $me, $meId, date('c')]);
        $now = contract_open_stage($c)['waiting'];
        if ($qid) crm_log_change($qid, 'Contract ' . $c['contract_number'] . ' opening — ' . contract_sig_slot_name($slot, $n) . ' given by ' . $me . ($note !== '' ? ' — ' . $note : '') . '. ' . $now);
        flash(ucfirst(contract_sig_slot_name($slot, $n)) . ' given. ' . $now);
        redirect($back);
    }
    if ($do === 'approve') {
        ops_require(can_approve_contract_open($c), contract_sig_refusal($c, 'the final approval for opening a contract'));
        if ($status !== 'PENDING') { flash('This contract is not awaiting approval.', 'warning'); redirect($back); }
        $rule = contract_open_rule(); $two = max(1, (int)$rule['signatures']) === 2;
        if (max(1, (int)$rule['signatures']) >= 3 && !is_master()) {
            //  Q-08 — every signature before the final one, in order, and (unless the
            //  company allows it) the final one from someone who has not signed yet.
            $stg = contract_open_stage($c);
            if ($stg['need'] !== 'final') { flash('It needs its earlier signatures before the final approval. ' . $stg['waiting'], 'error'); redirect($back); }
            if (!$rule['same_person'] && in_array($meId, contract_signer_ids(['at' => $c['mgr_endorsed_at'], 'by_id' => $c['mgr_endorsed_by_id']], contract_mid_sigs((int)$c['id'], 0)), true) && $meId !== 0) {
                flash('You have already signed this contract, so the final approval must come from someone else. ' . $stg['waiting'], 'error'); redirect($back);
            }
        }
        if ($two && trim((string)$c['mgr_endorsed_at']) === '' && !is_master()) {
            flash('It needs its first signature before the final approval. ' . contract_waiting_words($c), 'error'); redirect($back);
        }
        // Two people, unless the company allows one person to give both (the Master
        // Admin standing in for a one-person branch has always been the exception).
        if ($two && !$rule['same_person'] && !is_master() && (int)$c['mgr_endorsed_by_id'] === $meId && $meId !== 0) {
            flash('You gave the first signature, so the final approval must come from someone else. ' . contract_waiting_words($c), 'error'); redirect($back);
        }
        $pdo->prepare("UPDATE partner_contracts SET bm_approved_by=?, bm_approved_by_id=?, bm_approved_at=?, open_status='OPEN', is_active=1, opened_at=? WHERE id=?")
            ->execute([$me, $meId, date('c'), date('c'), (int)$c['id']]);
        if ($qid) crm_log_change($qid, 'Contract ' . $c['contract_number'] . ' OPENED — approved by ' . $me . ($note !== '' ? ' — ' . $note : '') . '. Order floated to operations.');
        // Now that it is open, hand the order to operations.
        if ($qid) { $q = crm_quote_get($qid); if ($q) crm_float_ops_packet($q); }
        flash('Contract ' . $c['contract_number'] . ' opened and floated to operations.');
        redirect($back);
    }
    if ($do === 'reject') {
        ops_require(contract_is_signer(), 'You cannot decide this request.');
        if ($status !== 'PENDING') { flash('This contract is not awaiting a decision.', 'warning'); redirect($back); }
        $pdo->prepare("UPDATE partner_contracts SET open_status='REJECTED', close_reason=?, closed_at=? WHERE id=?")
            ->execute(['Opening rejected by ' . $me . ($note !== '' ? ' — ' . $note : ''), date('c'), (int)$c['id']]);
        if ($qid) crm_log_change($qid, 'Contract ' . $c['contract_number'] . ' opening REJECTED by ' . $me . ($note !== '' ? ' — ' . $note : '') . '.');
        flash('Opening rejected.', 'warning');
        redirect($back);
    }
    // Re-open a closed / auto-closed contract → back to the PENDING approval path.
    if ($do === 'reopen') {
        ops_require(can('crm.contract.register') || is_master(), 'You cannot re-open a contract.');
        $reRule = ucfirst(contract_rule_sentence());
        // Only a closed or rejected contract re-opens: "re-opening" an open one
        // wiped both of its signatures (SA-19). A change to an open one is an amendment.
        if (!in_array($status, ['CLOSED', 'REJECTED'], true)) {
            flash('Only a closed or rejected contract can be re-opened. To change an open contract, edit it — a change to its figures becomes an amendment.', 'error');
            redirect($back);
        }
        $pdo->prepare("UPDATE partner_contracts SET open_status='PENDING', is_active=1, auto_closed=0, closed_at='', close_reason='', mgr_endorsed_by='', mgr_endorsed_by_id=NULL, mgr_endorsed_at='', bm_approved_by='', bm_approved_by_id=NULL, bm_approved_at='', requested_by=?, requested_by_id=?, requested_at=? WHERE id=?")
            ->execute([$me, $meId, date('c'), (int)$c['id']]);
        contract_mid_void((int)$c['id'], 0);   // Q-08 — earlier middle signatures are kept, voided
        $reNow = contract_after_register((int)$c['id'], $qid);
        if ($reNow === 'OPEN' && $qid) { $rq = crm_quote_get($qid); if ($rq) crm_float_ops_packet($rq); }
        if ($qid) crm_log_change($qid, 'Contract ' . $c['contract_number'] . ' re-opening requested by ' . $me . ($note !== '' ? ' — ' . $note : '') . '. ' . $reRule . '.');
        flash($reNow === 'OPEN' ? 'Contract ' . $c['contract_number'] . ' is open again — your company asks for no approval to open a contract.'
                                : 'Re-opening requested. ' . contract_waiting_words(['mgr_endorsed_at' => '', 'mgr_endorsed_by_id' => 0] + $c));
        redirect($back);
    }
    // D-25 — an amendment takes the same two signatures as the opening: a manager
    // endorses, then someone else — the branch manager — approves; only then do
    // the new figures replace the old, which stay on the amendment.
    if (in_array($do, ['amend-endorse', 'amend-sign', 'amend-approve', 'amend-reject'], true)) {
        $am = contract_pending_amendment((int)$c['id']);
        if (!$am) { flash('There is no amendment waiting on this contract.', 'warning'); redirect('/contract?id=' . (int)$c['id']); }
        $to = '/contract?id=' . (int)$c['id'];
        if ($do === 'amend-endorse') {
            ops_require(can_endorse_contract_open($c), contract_sig_refusal($c, 'the first signature on an amendment'));
            if (trim((string)$am['endorsed_at']) !== '') { flash('The first signature has already been given.', 'warning'); redirect($to); }
            if (contract_amend_signatures() < 2) { flash('Your company approves an amendment with one approval — there is no first signature to give. Approve it instead.', 'warning'); redirect($to); }
            db()->prepare("UPDATE contract_amendments SET endorsed_by=?, endorsed_by_id=?, endorsed_at=? WHERE id=?")->execute([$me, $meId, date('c'), (int)$am['id']]);
            $now = contract_amend_stage($c, ['endorsed_at' => date('c'), 'endorsed_by_id' => $meId] + $am)['waiting'];
            if ($qid) crm_log_change($qid, 'Contract ' . $c['contract_number'] . ' amendment — first signature given by ' . $me . ($note !== '' ? ' — ' . $note : '') . '. ' . $now);
            flash('First signature given on the amendment. ' . preg_replace('/^First signature given\\. /', '', $now)); redirect($to);
        }
        if ($do === 'amend-sign') {
            $aRule = contract_open_rule(); $n = contract_amend_signatures();
            if ($n < 3) { flash('There is no middle signature to give on this amendment.', 'warning'); redirect($to); }
            $stg = contract_amend_stage($c, $am); $slot = (int)($_POST['slot'] ?? 0);
            if ($stg['need'] !== 'middle' || (int)$stg['slot'] !== $slot) { flash('That signature is not the one waiting now. ' . $stg['waiting'], 'warning'); redirect($to); }
            ops_require(is_master() || contract_sig_user_holds($slot, current_user(), $aRule, $c), contract_sig_refusal($c, 'the ' . contract_sig_slot_name($slot, $n)));
            $mid = contract_mid_sigs((int)$c['id'], (int)$am['id']);
            if (!$aRule['same_person'] && !is_master() && $meId !== 0 && in_array($meId, contract_signer_ids(['at' => $am['endorsed_at'], 'by_id' => $am['endorsed_by_id']], $mid), true)) {
                flash('You have already signed this amendment, so the ' . contract_sig_slot_name($slot, $n) . ' must come from someone else. ' . $stg['waiting'], 'error'); redirect($to);
            }
            db()->prepare("INSERT INTO contract_signatures (contract_id, amendment_id, slot, signed_by, signed_by_id, signed_at, voided_at) VALUES (?,?,?,?,?,?, '')")
                ->execute([(int)$c['id'], (int)$am['id'], $slot, $me, $meId, date('c')]);
            $now = contract_amend_stage($c, $am)['waiting'];
            if ($qid) crm_log_change($qid, 'Contract ' . $c['contract_number'] . ' amendment — ' . contract_sig_slot_name($slot, $n) . ' given by ' . $me . ($note !== '' ? ' — ' . $note : '') . '. ' . $now);
            flash(ucfirst(contract_sig_slot_name($slot, $n)) . ' given on the amendment. ' . $now); redirect($to);
        }
        if ($do === 'amend-approve') {
            ops_require(can_approve_contract_open($c), contract_sig_refusal($c, 'the final approval on an amendment'));
            $aRule = contract_open_rule(); $aTwo = contract_amend_signatures() === 2;
            if (contract_amend_signatures() >= 3 && !is_master()) {
                $stg = contract_amend_stage($c, $am);
                if ($stg['need'] !== 'final') { flash('It needs its earlier signatures before the final approval. ' . $stg['waiting'], 'error'); redirect($to); }
                if (!$aRule['same_person'] && $meId !== 0 && in_array($meId, contract_signer_ids(['at' => $am['endorsed_at'], 'by_id' => $am['endorsed_by_id']], contract_mid_sigs((int)$c['id'], (int)$am['id'])), true)) {
                    flash('You have already signed this amendment, so the final approval must come from someone else. ' . $stg['waiting'], 'error'); redirect($to);
                }
            }
            if ($aTwo && trim((string)$am['endorsed_at']) === '' && !is_master()) { flash('It needs its first signature before the final approval. ' . contract_amend_stage($c, $am)['waiting'], 'error'); redirect($to); }
            if ($aTwo && !$aRule['same_person'] && !is_master() && (int)$am['endorsed_by_id'] === $meId && $meId !== 0) { flash('You gave the first signature, so the final approval must come from someone else. ' . contract_amend_stage($c, $am)['waiting'], 'error'); redirect($to); }
            $err = contract_amendment_apply($c, $am, $me, $meId, $note);
            if ($err !== '') { flash('The amendment could not be applied: ' . $err, 'error'); redirect($to); }
            if ($qid) crm_log_change($qid, 'Contract ' . $c['contract_number'] . ' amendment APPROVED by ' . $me . ' — ' . contract_amendment_summary($am) . '.');
            flash('Amendment approved — the contract now carries the new figures; the old ones are kept on the amendment.'); redirect($to);
        }
        ops_require(contract_is_signer(), 'You cannot decide this amendment.');
        if ($note === '') { flash('Say why the amendment is rejected.', 'error'); redirect($to); }
        db()->prepare("UPDATE contract_amendments SET status='REJECTED', decided_by=?, decided_by_id=?, decided_at=?, decision_note=? WHERE id=?")
            ->execute([$me, $meId, date('c'), mb_substr($note, 0, 400), (int)$am['id']]);
        if ($qid) crm_log_change($qid, 'Contract ' . $c['contract_number'] . ' amendment REJECTED by ' . $me . ' — ' . $note . '.');
        flash('Amendment rejected — the contract keeps its current figures.', 'warning'); redirect($to);
    }
    redirect($back);
}

function ops_contract_overrides($route, $method) {
    $pdo = db();

    if ($route === 'contract-override' && $method === 'POST') {
        $do = $_POST['do'] ?? '';
        $qid = (int)($_POST['quotation_id'] ?? 0);
        $back = $_POST['back'] ?? ('/quote?id=' . $qid);

        if ($do === 'request') {
            $kind = isset(OVERRIDE_KINDS[$_POST['kind'] ?? '']) ? $_POST['kind'] : 'EXPIRED';
            $reason = trim($_POST['reason'] ?? '');
            if ($qid === 0 || $reason === '') { flash('Say why the exception is needed.', 'error'); redirect($back); }
            if (override_open($qid, $kind)) { flash('An exception is already being considered for this order.', 'warning'); redirect($back); }
            $st = contract_state($qid);
            $pdo->prepare("INSERT INTO contract_overrides
                (quotation_id, contract_id, call_id, kind, reason, status, requested_by, requested_by_id, requested_at, uses_allowed, created_at)
                VALUES (?,?,?,?,?, 'PENDING', ?,?,?,?,?)")
                ->execute([$qid, $st['contract_id'], (int)($_POST['call_id'] ?? 0) ?: null, $kind, $reason,
                           user_name(current_user()), current_user()['id'] ?? null, date('c'),
                           max(1, (int)($_POST['uses_allowed'] ?? 1)), date('c')]);
            // Tell the people who have to act on it — and only them. An expired
            // contract is the Super Admin's call, so the branch is not copied in
            // on a decision it cannot take.
            $sql = override_needs_endorsement($kind)
                ? "SELECT email FROM users WHERE is_active=1 AND (is_superuser=1 OR role IN ('BRANCH_MANAGER','SBU_HEAD','BUSINESS_DIRECTOR'))"
                : "SELECT email FROM users WHERE is_active=1 AND is_superuser=1";
            $to = [];
            foreach (ops_all($sql) as $u)
                if (trim((string)$u['email']) !== '') $to[] = $u['email'];
            if ($to) {
                $q = ops_one("SELECT quote_no, rev, client_name FROM quotations WHERE id=?", [$qid]);
                ops_mail(implode(',', array_unique($to)),
                    'Exception requested: ' . (OVERRIDE_KINDS[$kind] ?? $kind) . ' — ' . ($q ? quote_label($q) : ''),
                    user_name(current_user()) . " has asked to schedule work against " . ($q ? quote_label($q) : 'an order')
                    . " for " . ($q['client_name'] ?? '—') . ".\n\nReason given:\n" . $reason
                    . "\n\n" . override_flow_text($kind) . "\n\n" . app_name(),
                    '', 'contract_override');
            }
            flash('Exception requested. ' . override_flow_text($kind));
            redirect($back);
        }

        $row = ops_one("SELECT * FROM contract_overrides WHERE id=?", [(int)($_POST['id'] ?? 0)]);
        if (!$row) { flash('That request no longer exists.', 'error'); redirect('/contract-overrides'); }
        $note = trim($_POST['note'] ?? '');

        if ($do === 'endorse') {
            ops_require(can_endorse_override(), 'Only a Branch Manager or above can endorse an exception.');
            if (!override_needs_endorsement($row['kind'])) {
                flash('An expired contract goes straight to the Super Admin — there is nothing to endorse.', 'warning');
                redirect('/contract-overrides');
            }
            if ($row['status'] !== 'PENDING') { flash('That request has already moved on.', 'warning'); redirect('/contract-overrides'); }
            $pdo->prepare("UPDATE contract_overrides SET status='ENDORSED', endorsed_by=?, endorsed_at=?, endorse_note=? WHERE id=?")
                ->execute([user_name(current_user()), date('c'), $note, $row['id']]);
            flash('Endorsed — it is now with the Super Admin.');
        } elseif ($do === 'grant') {
            ops_require(can_grant_override(), 'Only the Super Admin can grant an exception.');
            // An exhausted order must be endorsed locally first; an expired one
            // comes straight here, because that risk is the Super Admin's alone.
            $ready = override_needs_endorsement($row['kind']) ? ($row['status'] === 'ENDORSED') : in_array($row['status'], ['PENDING','ENDORSED'], true);
            if (!$ready) { flash('It needs a Branch Manager to endorse it first.', 'error'); redirect('/contract-overrides'); }
            $uses = max(1, (int)($_POST['uses_allowed'] ?? $row['uses_allowed']));
            $until = trim($_POST['valid_until'] ?? '');
            $pdo->prepare("UPDATE contract_overrides SET status='APPROVED', decided_by=?, decided_at=?, decide_note=?, uses_allowed=?, valid_until=? WHERE id=?")
                ->execute([user_name(current_user()), date('c'), $note, $uses, $until, $row['id']]);
            flash('Granted for ' . $uses . ' allocation(s)' . ($until !== '' ? ' until ' . fdate($until) : '') . '.');
        } elseif ($do === 'refuse') {
            ops_require(can_endorse_override() || can_grant_override(), 'You cannot decide this request.');
            $pdo->prepare("UPDATE contract_overrides SET status='REFUSED', decided_by=?, decided_at=?, decide_note=? WHERE id=?")
                ->execute([user_name(current_user()), date('c'), $note, $row['id']]);
            flash('Refused.');
        }
        redirect('/contract-overrides');
    }

    // The queue.
    ops_require(can_endorse_override() || can_grant_override() || can('mod.calls.view'),
        'You cannot see contract exceptions.');
    $rows = ops_all("SELECT o.*, q.quote_no, q.rev, q.client_name, q.contract_number
                     FROM contract_overrides o LEFT JOIN quotations q ON q.id=o.quotation_id
                     ORDER BY CASE o.status WHEN 'PENDING' THEN 0 WHEN 'ENDORSED' THEN 1 ELSE 2 END, o.id DESC");
    view('ops/contract_overrides', ['rows' => $rows,
        'canEndorse' => can_endorse_override(), 'canGrant' => can_grant_override()]);
    return true;
}

// ---------------------------------------------------------------------------
//  Owner, 6 Dec 2026 (G-h): "No GST is at all included anywhere." From that day a PO's value and
//  the contract value rolled up from it are summed BEFORE GST (index.php). Values saved earlier
//  may still carry GST. Finance gets this list to check them and correct each through the normal
//  amendment (Edit contract on the contract page → two signatures). Nothing is changed here.
//  A contract is listed when its PO lines carry GST (their totals differ from the amounts before
//  GST) and either the contract value equals the POs' totals WITH GST, or a PO's own value does.
//  Read-only; scoped like the contract register (the contract's branch, else its client's).
// ---------------------------------------------------------------------------
function contracts_value_may_include_gst() {
    $base = "CASE WHEN COALESCE(li.base_amount,0)>0 THEN li.base_amount ELSE COALESCE(li.total_amount,0)-COALESCE(li.tax_amount,0) END";
    try {
        $pos = ops_all("SELECT o.id, o.po_number, o.contract_id, COALESCE(o.value,0) value,
                               COALESCE(SUM($base),0) base_sum, COALESCE(SUM(COALESCE(li.total_amount,0)),0) gross_sum
                          FROM partner_purchase_orders o JOIN po_line_items li ON li.purchase_order_id=o.id
                         WHERE COALESCE(o.contract_id,0)>0 GROUP BY o.id, o.po_number, o.contract_id, o.value") ?: [];
    } catch (Throwable $e) { return []; }
    $by = [];
    foreach ($pos as $p) $by[(int)$p['contract_id']][] = $p;
    if (!$by) return [];
    $near = fn($a, $b) => abs((float)$a - (float)$b) < 1.0;
    $out = [];
    foreach ($by as $cid => $list) {
        $b = 0.0; $g = 0.0; $why = [];
        foreach ($list as $p) {
            $b += (float)$p['base_sum']; $g += (float)$p['gross_sum'];
            if ((float)$p['gross_sum'] - (float)$p['base_sum'] >= 1.0 && $near($p['value'], $p['gross_sum']))
                $why[] = 'order ' . ($p['po_number'] ?: '#' . $p['id']) . ' is worth ' . fmoney($p['value']) . ' — its lines with GST; before GST they come to ' . fmoney($p['base_sum']);
        }
        $c = ops_one("SELECT pc.id, pc.contract_number, pc.title, COALESCE(pc.value,0) value, pc.branch_id, pc.open_status,
                             COALESCE(bp.display_name, bp.legal_name) client_name, bp.home_branch_id client_branch
                        FROM partner_contracts pc LEFT JOIN business_partners bp ON bp.id=pc.partner_id WHERE pc.id=?", [$cid]);
        if (!$c) continue;
        if ($g - $b >= 1.0 && $near($c['value'], $g))
            array_unshift($why, 'the contract value ' . fmoney($c['value']) . ' equals its orders\' totals with GST; before GST they come to ' . fmoney($b));
        if (!$why) continue;
        $off = ($c['branch_id'] ?? null) ?: (($c['client_branch'] ?? null) ?: null);
        if (!is_master() && function_exists('scope_office_allows') && !scope_office_allows($off)) continue;
        $out[] = $c + ['before_gst' => round($b, 2), 'with_gst' => round($g, 2), 'why' => $why, 'pos' => $list];
    }
    usort($out, fn($x, $y) => strcmp((string)$x['contract_number'], (string)$y['contract_number']));
    return $out;
}

// ---------------------------------------------------------------------------
//  Contract 360 — one screen that shows EVERYTHING about a contract: its
//  commercial terms and opening trail, the quotation it came from, its purchase
//  orders, every inspection call raised under it, the jobs on those calls, the
//  reports produced, and the money (invoiced / received / outstanding). Reachable
//  from search and the client's Contracts tab; drill in and use Back to step out.
// ---------------------------------------------------------------------------
// Who may open a contract page — one rule, used by the page itself and by every link to it.
function contract_can_view() {
    return is_master()
        || (function_exists('can') && (can('mod.clients.view') || can('mod.vendors.view') || can('crm.contract.register') || can('data.credit') || can('finance.reconcile')))
        || (function_exists('is_coordinator_level') && is_coordinator_level());
}
// A contract number as a link to its contract page, for those who may open it; plain text
// for everyone else, or when no contract row carries that number (owner, 26 Nov 2026, O-06:
// "there is no option to access the contract number that has already been generated").
function contract_link_html($number, $contractId = 0) {
    $number = trim((string)$number);
    if ($number === '') return '';
    $id = (int)$contractId;
    if ($id <= 0) {
        try { $id = (int)(ops_val("SELECT id FROM partner_contracts WHERE contract_number=? ORDER BY id DESC LIMIT 1", [$number]) ?: 0); }
        catch (Throwable $e) { $id = 0; }
    }
    if ($id <= 0 || !contract_can_view()) return e($number);
    return '<a href="/contract?id=' . $id . '" title="Open the contract">' . e($number) . '</a>';
}
function ops_contract_360() {
    ops_require(contract_can_view(), 'You do not have permission to view contracts.');
    $id = (int)($_GET['id'] ?? 0);
    $c = ops_one("SELECT pc.*, b.legal_name, b.display_name, o.name branch_name
                  FROM partner_contracts pc
                  LEFT JOIN business_partners b ON b.id=pc.partner_id
                  LEFT JOIN offices o ON o.id=pc.branch_id
                  WHERE pc.id=?", [$id]);
    if (!$c) { http_response_code(404); view('notfound'); return true; }
    $cno = (string)($c['contract_number'] ?? '');
    $hasNo = $cno !== '';

    $quote = !empty($c['quotation_id'])
        ? ops_one("SELECT id, quote_no, rev, status, subject, total_amount FROM quotations WHERE id=?", [(int)$c['quotation_id']])
        : null;

    $pos = ops_all("SELECT id, po_number, po_type, title, value, start_date, end_date FROM partner_purchase_orders WHERE contract_id=? ORDER BY id", [$id]) ?: [];

    // Calls raised under this contract number (the reliable join once registered).
    $calls = $hasNo ? (ops_all(
        "SELECT c.id, c.call_code, c.status, c.created_at, c.inspection_type, c.inspection_required_date,
                (SELECT COUNT(*) FROM jobs j WHERE j.call_id=c.id) job_count,
                (SELECT COALESCE(SUM(j.invoice_amount),0) FROM jobs j WHERE j.call_id=c.id AND j.invoice_raised=1) invoiced
         FROM calls c WHERE COALESCE(c.contract_number,'')=? ORDER BY c.id DESC", [$cno]) ?: []) : [];

    $jobs = $hasNo ? (ops_all(
        "SELECT j.id, j.job_code, j.stage, j.closed_flag, j.invoice_raised, j.invoice_amount, j.payment_received, j.payment_amount,
                i.name inspector_name, cl.call_code,
                (SELECT COUNT(*) FROM report_docs rd WHERE rd.job_id=j.id AND rd.deleted=0) report_count
         FROM jobs j JOIN calls cl ON cl.id=j.call_id LEFT JOIN inspectors i ON i.id=j.inspector_id
         WHERE COALESCE(cl.contract_number,'')=? ORDER BY j.id DESC", [$cno]) ?: []) : [];

    $reports = $hasNo ? (ops_all(
        "SELECT rd.id, rd.irn, rd.type_code, rd.status, rd.finalized, rd.job_id, j.job_code
         FROM report_docs rd JOIN jobs j ON j.id=rd.job_id JOIN calls cl ON cl.id=j.call_id
         WHERE COALESCE(cl.contract_number,'')=? AND rd.deleted=0 ORDER BY rd.id DESC", [$cno]) ?: []) : [];

    // Commercial rollup across the jobs. The invoiced figure honours the §28 revenue
    // reader switch (P9); the ledger nets are read once for all the jobs.
    $invoiced = 0.0; $received = 0.0;
    $cLedger = function_exists('revrecon_ledger_net_map') ? revrecon_ledger_net_map(array_map(fn($j) => (int)$j['id'], $jobs)) : [];
    foreach ($jobs as $j) {
        if (!empty($j['invoice_raised']))
            $invoiced += function_exists('job_invoiced_amount') ? job_invoiced_amount($j, $cLedger[(int)$j['id']] ?? 0) : (float)$j['invoice_amount'];
        if (!empty($j['payment_received'])) $received += (float)$j['payment_amount'];
    }
    // Keep the per-call invoiced line (a SUM(invoice_amount) sub-select) consistent with
    // the rollup above by recomputing it through the same reader.
    if (function_exists('call_invoiced_map') && $calls) {
        $callInv = call_invoiced_map(array_map(fn($cl) => (int)$cl['id'], $calls));
        foreach ($calls as &$cl) $cl['invoiced'] = $callInv[(int)$cl['id']] ?? (float)($cl['invoiced'] ?? 0);
        unset($cl);
    }
    $value = (float)($c['value'] ?? 0);
    $money = ['value' => $value, 'invoiced' => $invoiced, 'received' => $received,
              'outstanding' => max(0, $invoiced - $received),
              // Module 18 — the one figure that says a contract is under- or over-billed.
              'remaining' => round($value - $invoiced, 2)];

    view('ops/contract_detail', ['c' => $c, 'quote' => $quote, 'pos' => $pos, 'calls' => $calls,
        'jobs' => $jobs, 'reports' => $reports, 'money' => $money,
        // Field #3 — the contract's quantity line items, and whether this user may edit/delete it.
        'lines' => contract_lines($id),
        // D-25 — an amendment waiting for its signatures, and those already decided.
        'amendments' => contract_amendments($id),
        'canEndorse' => can_endorse_contract_open(), 'canApprove' => can_approve_contract_open(),
        'canEditContract' => can('crm.contract.register') || is_master(),
        // Point 1 — what a correction to the number would carry with it, counted
        // BEFORE the button exists, so nobody discovers afterwards that they just
        // moved forty invoices.
        'renumberImpact' => contract_renumber_impact($c),
        // Module 18 — the live expiry/quantity verdict the scheduling gate already uses,
        // now shown where the contract is actually read.
        'state' => contract_state_row($c),
        'canSeeMoney' => is_master() || (function_exists('can') && (can('data.credit') || can('data.revenue') || can('finance.reconcile')))]);
    return true;
}

// ---- Field #3 — edit / delete a contract -----------------------------------
// Edit a contract's header and its quantity line items. The contract NUMBER is
// never changed here — it identifies the contract and every call/job join reads
// it, so renaming would orphan the history. Accounts / back-office only.
function ops_contract_edit($method) {
    ops_require(can('crm.contract.register') || is_master(), 'Only Accounts / back-office can edit a contract.');
    if ($method !== 'POST') redirect('/');
    $id = (int)($_POST['id'] ?? 0);
    $c  = $id ? ops_one("SELECT * FROM partner_contracts WHERE id=?", [$id]) : null;
    if (!$c) { flash('That contract no longer exists.', 'error'); redirect('/'); }
    $b = $_POST;
    $value = ($b['value'] ?? '') !== '' ? (float)$b['value'] : null;
    $curLines = contract_lines($id);
    // A save that carries no quantity lines at all leaves the lines as they are.
    $postedLines = array_key_exists('cl_desc', $b) ? contract_lines_from_post($b)
        : array_map(fn($l) => ['description' => $l['description'], 'quantity' => (float)$l['quantity'], 'unit' => $l['unit']], $curLines);
    // D-25 — compare what is commercial before deciding how the save is applied.
    $before = contract_commercial($c, $curLines);
    $after  = contract_commercial(['value' => $value, 'start_date' => (string)($b['start_date'] ?? ''), 'end_date' => (string)($b['end_date'] ?? '')], $postedLines);
    $commercialChanged = $before != $after;
    $os = strtoupper((string)($c['open_status'] ?? 'OPEN'));
    // The parts that are not commercial are saved at once, whatever its state.
    db()->prepare("UPDATE partner_contracts SET title=?, sbu=?, notes=? WHERE id=?")
        ->execute([substr(trim((string)($b['title'] ?? '')), 0, 200), (string)($b['sbu'] ?? ''),
                   substr(trim((string)($b['notes'] ?? '')), 0, 255), $id]);
    $qid = function_exists('contract_quote_id') ? contract_quote_id($c) : 0;
    if ($commercialChanged && $os === 'OPEN') {
        // An open contract carries two signatures for the figures it was opened
        // on; new figures need the same two, and the old stay in force until then.
        if (contract_pending_amendment($id)) {
            flash('An amendment to this contract is already waiting for its signatures — decide it first. The title and notes were saved.', 'error');
            redirect('/contract?id=' . $id);
        }
        $reason = trim((string)($b['amend_reason'] ?? ''));
        if ($reason === '') {
            flash('Changing the value, dates or quantities of an open contract is an amendment — say why, in "Reason for the amendment". The title and notes were saved; the figures were not.', 'error');
            redirect('/contract?id=' . $id);
        }
        $u = current_user();
        db()->prepare("INSERT INTO contract_amendments (contract_id,status,old_values,new_values,reason,requested_by,requested_by_id,requested_at)
                       VALUES (?, 'PENDING', ?,?,?,?,?,?)")
            ->execute([$id, json_encode($before), json_encode($after), mb_substr($reason, 0, 400), user_name($u), (int)($u['id'] ?? 0) ?: null, date('c')]);
        $am = contract_pending_amendment($id);
        if ($qid) crm_log_change($qid, 'Contract ' . $c['contract_number'] . ' amendment requested by ' . user_name($u) . ' — ' . contract_amendment_summary($am) . ' — ' . $reason . '. ' . ucfirst(contract_rule_sentence(true)) . '.');
        if (function_exists('act_log')) act_log('PARTNER', (int)$c['partner_id'], 'SYSTEM', 'Contract ' . ($c['contract_number'] ?? '') . ' amendment requested');
        flash('Amendment requested — ' . contract_amendment_summary($am) . '. It needs ' . contract_rule_sentence(true) . '; until then the contract keeps its current figures.', 'warning');
        redirect('/contract?id=' . $id);
    }
    db()->prepare("UPDATE partner_contracts SET value=?, start_date=?, end_date=? WHERE id=?")
        ->execute([$value, (string)($b['start_date'] ?? ''), (string)($b['end_date'] ?? ''), $id]);
    // Quantity line items — replace with what was submitted; if none but a single
    // quantity was typed, keep that as the untracked total (backward compatible).
    $kept = contract_replace_lines($id, $postedLines);
    if ($kept === 0 && ($b['qty_total'] ?? '') !== '')
        db()->prepare("UPDATE partner_contracts SET qty_total=? WHERE id=?")->execute([(float)$b['qty_total'], $id]);
    // A contract still awaiting its signatures: an endorsement given for other
    // figures no longer stands.
    $unendorsed = false;
    if ($commercialChanged && $os === 'PENDING' && trim((string)$c['mgr_endorsed_at']) !== '') {
        db()->prepare("UPDATE partner_contracts SET mgr_endorsed_by='', mgr_endorsed_by_id=NULL, mgr_endorsed_at='' WHERE id=?")->execute([$id]);
        contract_mid_void($id, 0);   // Q-08 — the signatures after it fall with it (kept, voided)
        if ($qid) crm_log_change($qid, 'Contract ' . $c['contract_number'] . ' figures changed before approval — the first signature by ' . $c['mgr_endorsed_by'] . ' was withdrawn.');
        $unendorsed = true;
    }
    if (function_exists('act_log')) act_log('PARTNER', (int)$c['partner_id'], 'SYSTEM',
        'Contract ' . ($c['contract_number'] ?? '') . ' edited');
    flash($unendorsed ? 'Contract updated. Its figures changed, so it needs its first signature again.' : 'Contract updated.', $unendorsed ? 'warning' : 'success');
    redirect('/contract?id=' . $id);
}

// Delete a contract — only while it is safe to remove: no calls/jobs raised under
// its number and no purchase orders linked (those make it part of the record; mark
// it closed instead). Detaches any quotation that named it, then removes it and its
// line items. Accounts / back-office only.
function ops_contract_delete($method) {
    ops_require(can('crm.contract.register') || is_master(), 'Only Accounts / back-office can delete a contract.');
    if ($method !== 'POST') redirect('/');
    $id = (int)($_POST['id'] ?? 0);
    $c  = $id ? ops_one("SELECT * FROM partner_contracts WHERE id=?", [$id]) : null;
    if (!$c) { flash('That contract no longer exists.', 'error'); redirect('/'); }
    $pid = (int)$c['partner_id'];
    $cno = (string)($c['contract_number'] ?? '');
    if ($cno !== '') {
        $callN = (int) ops_val("SELECT COUNT(*) FROM calls WHERE COALESCE(contract_number,'')=?", [$cno]);
        if ($callN) {
            flash('This contract has ' . $callN . ' call(s)/job(s) under it, so it is part of the record and cannot be deleted. Close it instead.', 'error');
            redirect('/contract?id=' . $id);
        }
    }
    $poN = (int) ops_val("SELECT COUNT(*) FROM partner_purchase_orders WHERE contract_id=?", [$id]);
    if ($poN) {
        flash('This contract has ' . $poN . ' purchase order(s) linked, so it cannot be deleted. Unlink them first.', 'error');
        redirect('/contract?id=' . $id);
    }
    db()->prepare("UPDATE quotations SET contract_id=NULL, contract_number='' WHERE contract_id=?")->execute([$id]);
    db()->prepare("DELETE FROM contract_line_items WHERE contract_id=?")->execute([$id]);
    db()->prepare("DELETE FROM partner_contracts WHERE id=?")->execute([$id]);
    if (function_exists('act_log')) act_log('PARTNER', $pid, 'SYSTEM', 'Contract ' . $cno . ' deleted');
    flash('Contract ' . $cno . ' deleted.');
    redirect('/partner?id=' . $pid . '&tab=contracts');
}

// ===========================================================================
//  Point 1 / Point 2 — the contract number is entered ONCE, never typed twice,
//  and can be corrected after the fact
//
//  Three separate problems were solved together here because they are the same
//  problem seen from three sides:
//
//    * the same contract was being registered twice, because nothing warned the
//      person that a number they were about to create already existed in all
//      but its punctuation;
//    * every field on the registration form was being re-typed although the
//      purchase order and the quotation already carried it;
//    * a number typed wrongly could never be corrected, because the number IS
//      the join key for the whole sales -> operations -> finance spine.
// ===========================================================================

// The narrowest column that stores a contract number anywhere in the system
// (invoice_lines is VARCHAR(40)). A longer number would be stored whole on one
// table and truncated on another, and since every join across the spine is on
// that string, the two halves of one contract would stop recognising each other.
// So this is the hard ceiling for anything generated or accepted.
const CONTRACT_NO_MAX = 40;

// Every place a contract number is stored AS TEXT, and the column that holds
// it. Correcting a number means correcting all of these together or not at all,
// so the list lives in one place: a table added to the system and missed here
// is the one way a rename can still orphan history, and the test battery reads
// this list back against the real schema.
function contract_no_tables() {
    return [
        'quotations'       => 'contract_number',
        'calls'            => 'contract_number',
        'jobs'             => 'contract_number',
        'invoices'         => 'contract_number',
        'invoice_lines'    => 'contract_number',
        'billable_events'  => 'contract_number',
        'cost_allocations' => 'contract_number',
        // Phase 2 §25 — the engagement is keyed on the number itself, and the
        // built-in reconciliation flags any row whose engagement key and contract
        // number disagree. Miss this one and every job under the contract is
        // reported broken the next day.
        'engagements'      => 'engagement_key',
    ];
}

// A contract number with its punctuation and case taken out, so that
// AHM/C/25-26/42 and ahm-c-2526-42 are recognised as one human intention.
// Used only to WARN — nothing stored is ever changed by this.
function contract_no_key($no) {
    return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)$no));
}

// Is this number about to create a duplicate? Returns
//   ['block' => reason or '', 'warn' => [reasons], 'reuse' => the same client's
//    existing row under this exact number (a rate-contract draw-down, which is
//    normal and not an error)]
// 'block' means refuse the save. 'warn' means show it and let the person decide —
// a near-miss is usually a typo but is occasionally deliberate, and refusing a
// deliberate one would leave them with no way forward.
function contract_duplicate_check($clientId, $no, $exceptId = null, array $b = []) {
    $out = ['block' => '', 'warn' => [], 'reuse' => null];
    $no  = trim((string)$no);
    $clientId = (int)$clientId;
    if ($no === '') return $out;

    if (mb_strlen($no) > CONTRACT_NO_MAX) {
        $out['block'] = 'A contract number can be at most ' . CONTRACT_NO_MAX . ' characters — this one is '
            . mb_strlen($no) . '. Anything longer is stored in full on some screens and cut short on others, '
            . 'and the two halves stop matching.';
        return $out;
    }

    // (1) The same number against a DIFFERENT party is always wrong: every
    // expiry, quantity and invoice figure downstream would read the other
    // contract. This one is refused, never merely warned about.
    $clash = contract_no_clash($no, $clientId, $exceptId);
    if ($clash) {
        $out['block'] = 'Contract number ' . $no . ' is already registered against '
            . ($clash['owner_name'] ?: 'another party')
            . '. A contract number must identify one contract.';
        return $out;
    }

    if (!$clientId) return $out;

    // (2) The same number against the SAME party is a rate contract being drawn
    // down again — normal, and the existing row is reused rather than a second
    // one created. Said out loud so nobody thinks they created something new.
    $exact = ops_one("SELECT * FROM partner_contracts WHERE partner_id=? AND contract_number=?"
        . ($exceptId ? " AND id<>" . (int)$exceptId : "") . " ORDER BY id DESC LIMIT 1", [$clientId, $no]);
    if ($exact) {
        $out['reuse'] = $exact;
        $out['warn'][] = 'This number already exists for this ' . Tl('client') . ' ('
            . strtolower(CONTRACT_OPEN_STATES[$exact['open_status'] ?: 'OPEN'] ?? 'open')
            . '). Nothing new will be created — the work is recorded against that same contract.';
    }

    // (3) A number that differs from an existing one ONLY in punctuation or case
    // is almost always the same contract typed a second time. This is the case
    // the system used to accept silently, leaving one client with two contracts
    // and half the work under each.
    if (!$exact) {
        $key = contract_no_key($no);
        if ($key !== '') {
            $rows = ops_all("SELECT id, contract_number, open_status, start_date, end_date, value
                             FROM partner_contracts WHERE partner_id=?"
                . ($exceptId ? " AND id<>" . (int)$exceptId : "") . " ORDER BY id DESC LIMIT 200", [$clientId]) ?: [];
            foreach ($rows as $r) {
                if (contract_no_key($r['contract_number']) !== $key) continue;
                $out['warn'][] = 'This ' . Tl('client') . ' already has contract ' . $r['contract_number']
                    . ' — the same number written differently. If it is the same contract, use that one; '
                    . 'registering it again would split the work and the billing across two files.';
                break;
            }
        }
    }

    // (4) A live contract for the same party covering the same period is worth a
    // second look even when the number is genuinely different — it is how the
    // same order gets registered twice under two numbers.
    $start = trim((string)($b['start_date'] ?? ''));
    $end   = trim((string)($b['end_date'] ?? ''));
    if (!$exact && $start !== '' && $end !== '') {
        $ov = ops_one("SELECT contract_number, start_date, end_date FROM partner_contracts
                       WHERE partner_id=? AND COALESCE(open_status,'OPEN') IN ('OPEN','PENDING')
                         AND COALESCE(start_date,'')<>'' AND COALESCE(end_date,'')<>''
                         AND start_date <= ? AND end_date >= ?"
            . ($exceptId ? " AND id<>" . (int)$exceptId : "") . " ORDER BY id DESC LIMIT 1",
            [$clientId, $end, $start]);
        if ($ov) $out['warn'][] = 'Contract ' . $ov['contract_number'] . ' already covers '
            . fdate($ov['start_date']) . ' to ' . fdate($ov['end_date']) . ' for this ' . Tl('client')
            . '. Two contracts running over the same period is possible, but check this is not the same one twice.';
    }

    return $out;
}

// ---------------------------------------------------------------------------
//  Everything a contract needs, read off what has already been entered
//
//  The purchase order is the document that actually commits the money and the
//  dates, so it is read first; the quotation is the fallback; the client record
//  supplies the branch. Each value comes back with WHERE it came from, so the
//  screen can say "start date — from PO 4500123" instead of presenting a
//  mystery date the person then feels obliged to check by hand.
//
//  Returns ['value','start_date','end_date','title','branch_id','po_id',
//           'from' => [field => source], 'choices' => [POs to pick from]].
// ---------------------------------------------------------------------------
function contract_prefill($quoteId = 0, $poId = 0) {
    po_migrate();
    $quoteId = (int)$quoteId; $poId = (int)$poId;
    $out = ['value' => null, 'start_date' => '', 'end_date' => '', 'title' => '',
            'branch_id' => 0, 'po_id' => 0, 'po_number' => '', 'from' => [], 'choices' => []];

    $q = $quoteId ? ops_one("SELECT * FROM quotations WHERE id=?", [$quoteId]) : null;
    $clientId = (int)($q['client_id'] ?? 0);

    // Which purchase order to read. One that names this quotation is certain.
    // Otherwise, an order for the same client that is not yet attached to any
    // contract is a candidate — but only if there is exactly one, because
    // guessing between two would put the wrong money on the contract.
    $po = $poId ? ops_one("SELECT * FROM partner_purchase_orders WHERE id=?", [$poId]) : null;
    if (!$po && $quoteId) $po = ops_one("SELECT * FROM partner_purchase_orders WHERE quotation_id=? ORDER BY id DESC LIMIT 1", [$quoteId]);
    // The quotation often records the client's PO number even when nobody has
    // linked the two records — that written number is a certain match, so use it
    // rather than making somebody find the same order again by hand.
    if (!$po && $clientId && trim((string)($q['po_number'] ?? '')) !== '')
        $po = ops_one("SELECT * FROM partner_purchase_orders WHERE partner_id=? AND po_number=? ORDER BY id DESC LIMIT 1",
                      [$clientId, trim((string)$q['po_number'])]);
    if (!$po && $clientId) {
        $cands = ops_all("SELECT * FROM partner_purchase_orders
                          WHERE partner_id=? AND COALESCE(is_active,1)=1 AND COALESCE(contract_id,0)=0
                          ORDER BY id DESC LIMIT 10", [$clientId]) ?: [];
        if (count($cands) === 1) $po = $cands[0];
        elseif (count($cands) > 1) $out['choices'] = $cands;
    }

    if ($po) {
        $label = 'PO ' . (trim((string)$po['po_number']) !== '' ? $po['po_number'] : '(unnumbered)');
        $out['po_id'] = (int)$po['id'];
        $out['po_number'] = (string)$po['po_number'];
        if ($po['value'] !== null && (float)$po['value'] > 0) { $out['value'] = (float)$po['value']; $out['from']['value'] = $label; }
        if (trim((string)$po['start_date']) !== '') { $out['start_date'] = (string)$po['start_date']; $out['from']['start_date'] = $label; }
        if (trim((string)$po['end_date'])   !== '') { $out['end_date']   = (string)$po['end_date'];   $out['from']['end_date'] = $label; }
        if (trim((string)$po['title'])      !== '') { $out['title']      = (string)$po['title'];      $out['from']['title'] = $label; }
    }

    if ($q) {
        $label = Tl('quote') . ' ' . quote_label($q);
        //  Owner, 20 Nov 2026 (Sales pack A2): a contract's value is BEFORE GST — the quotation's subtotal.
        $qv = function_exists('crm_quote_value_before_gst') ? crm_quote_value_before_gst($q) : (float)($q['subtotal'] ?? 0);
        if ($out['value'] === null && $qv > 0) { $out['value'] = $qv; $out['from']['value'] = $label . ' (before GST)'; }
        if ($out['title'] === '' && trim((string)($q['subject'] ?? '')) !== '') { $out['title'] = (string)$q['subject']; $out['from']['title'] = $label; }
        // A contract runs from the day the client accepted, so that date is the
        // honest start. No end date is invented: a quotation's own validity period
        // is how long the PRICE stood, not how long the work runs, and guessing it
        // would put a wrong expiry on a live contract.
        if ($out['start_date'] === '' && trim((string)($q['accepted_date'] ?? '')) !== '') {
            $out['start_date'] = substr((string)$q['accepted_date'], 0, 10);
            $out['from']['start_date'] = $label;
        }
        if (!$out['branch_id'] && (int)($q['office_id'] ?? 0)) { $out['branch_id'] = (int)$q['office_id']; $out['from']['branch_id'] = $label; }
    }

    // The branch that owns the client is the fallback, and on a client created
    // for one office it is also the right answer.
    if (!$out['branch_id'] && $clientId) {
        $hb = (int)ops_val("SELECT home_branch_id FROM business_partners WHERE id=?", [$clientId]);
        if ($hb) { $out['branch_id'] = $hb; $out['from']['branch_id'] = Tl('client') . ' record'; }
    }
    if (!$out['branch_id']) $out['branch_id'] = (int)(current_user()['home_office_id'] ?? 0);

    // Start date: with nothing else to go on, a contract starts the day it is
    // registered rather than with an empty box somebody has to fill in.
    if ($out['start_date'] === '') { $out['start_date'] = date('Y-m-d'); $out['from']['start_date'] = 'today'; }

    return $out;
}

// A one-line, plain-English account of what was filled in for you and from
// where — so the person confirming a one-click registration can see it is not
// a black box. Returns '' when nothing was inherited.
function contract_prefill_note(array $pf) {
    if (empty($pf['from'])) return '';
    $names = ['value' => 'value', 'start_date' => 'start date', 'end_date' => 'end date',
              'title' => 'subject', 'branch_id' => 'billing branch'];
    $by = [];
    foreach ($pf['from'] as $field => $src) $by[$src][] = $names[$field] ?? $field;
    $bits = [];
    foreach ($by as $src => $fields) {
        $last = array_pop($fields);
        $bits[] = ($fields ? implode(', ', $fields) . ' and ' . $last : $last) . ' from ' . $src;
    }
    return 'Taken across for you: ' . implode('; ', $bits) . '.';
}

// ---------------------------------------------------------------------------
//  Correct a contract number that was typed wrongly
//
//  The number is the join key for the whole spine, which is exactly why this
//  used to be impossible: changing it on the contract alone would have left
//  every call, job, invoice and engagement pointing at a number that no longer
//  existed. So the correction moves ALL of them together, inside one
//  transaction, or none of them. What it will NOT do is merge two contracts:
//  if the new number is already in use the correction is refused, because
//  "correct a typo" and "merge two files" are different decisions and only the
//  first one is safe to do silently.
//
//  Returns ['ok'=>true,'moved'=>[table=>rows],'old'=>no,'new'=>no] or ['err'=>…].
// ---------------------------------------------------------------------------
function contract_renumber($id, $newNo, $reason = '') {
    $id = (int)$id;
    $c  = $id ? ops_one("SELECT * FROM partner_contracts WHERE id=?", [$id]) : null;
    if (!$c) return ['err' => 'That contract no longer exists.'];
    $old = (string)($c['contract_number'] ?? '');
    $new = trim((string)$newNo);
    if ($new === '') return ['err' => 'Enter the corrected contract number.'];
    if ($new === $old) return ['err' => 'That is the number it already has.'];
    if (mb_strlen($new) > CONTRACT_NO_MAX)
        return ['err' => 'A contract number can be at most ' . CONTRACT_NO_MAX . ' characters.'];

    $dup = contract_duplicate_check((int)$c['partner_id'], $new, $id);
    if ($dup['block'] !== '') return ['err' => $dup['block']];
    if (!empty($dup['reuse']))
        return ['err' => 'This ' . Tl('client') . ' already has a contract numbered ' . $new
            . '. Correcting a number cannot merge two contracts — close or delete the other one first, '
            . 'or choose a different number.'];

    // An engagement is keyed on the number and that key is unique. One already
    // standing under the new number would make the move fail half-way, so it is
    // caught before anything is written.
    if (!empty(table_columns('engagements')['engagement_key'])) {
        $ex = ops_val("SELECT id FROM engagements WHERE engagement_key=?", [$new]);
        if ($ex) return ['err' => 'Number ' . $new . ' already has an engagement record against it. '
            . 'Pick another number, or ask support to merge the two.'];
    }

    $pdo = db();
    $moved = [];
    $inTx = false;
    try {
        if (!$pdo->inTransaction()) { $pdo->beginTransaction(); $inTx = true; }
        $pdo->prepare("UPDATE partner_contracts SET contract_number=? WHERE id=?")->execute([$new, $id]);
        if ($old !== '') {
            foreach (contract_no_tables() as $table => $col) {
                $cols = table_columns($table);
                if (empty($cols[$col])) continue;                     // not on this install
                $st = $pdo->prepare("UPDATE $table SET $col=? WHERE $col=?");
                $st->execute([$new, $old]);
                $n = (int)$st->rowCount();
                if ($n) $moved[$table] = $n;
            }
        }
        if ($inTx) $pdo->commit();
    } catch (Throwable $e) {
        if ($inTx && $pdo->inTransaction()) { $pdo->rollBack(); }
        else {
            // We did not open this transaction, so we cannot undo only our part of
            // it — rolling back here would silently discard the caller's work too.
            // The caller owns the transaction and must own the decision, so the
            // failure is handed back up rather than swallowed into a return value
            // that would let them commit a half-renamed contract.
            throw $e;
        }
        return ['err' => 'The correction could not be applied, so nothing was changed. (' . $e->getMessage() . ')'];
    }

    $note = 'Contract number corrected from ' . ($old !== '' ? $old : '(blank)') . ' to ' . $new
        . ($reason !== '' ? ' — ' . $reason : '')
        . ($moved ? '. Moved with it: ' . implode(', ', array_map(fn($t, $n) => $n . ' ' . $t, array_keys($moved), $moved)) . '.' : '.');
    if (function_exists('act_log')) act_log('PARTNER', (int)$c['partner_id'], 'SYSTEM', $note);
    $qid = contract_quote_id($c);
    if ($qid && function_exists('crm_log_change')) crm_log_change($qid, $note);

    return ['ok' => true, 'old' => $old, 'new' => $new, 'moved' => $moved, 'note' => $note];
}

// What a correction would carry with it — shown BEFORE the button is pressed,
// so nobody discovers afterwards that they moved forty invoices.
function contract_renumber_impact($c) {
    $no = trim((string)($c['contract_number'] ?? ''));
    $out = [];
    if ($no === '') return $out;
    // One for the singular and one for the plural. "1 quotes" on a screen the
    // owner reads is a small thing that makes the whole sentence look machine-made.
    $labels = [
        'quotations'       => [Tl('quote'), Tlp('quote')],
        'calls'            => [Tl('call'), Tlp('call')],
        'jobs'             => ['job', 'jobs'],
        'invoices'         => ['invoice', 'invoices'],
        'invoice_lines'    => ['invoice line', 'invoice lines'],
        'billable_events'  => ['billable event', 'billable events'],
        'cost_allocations' => ['cost allocation', 'cost allocations'],
        'engagements'      => ['engagement record', 'engagement records'],
    ];
    foreach (contract_no_tables() as $table => $col) {
        $cols = table_columns($table);
        if (empty($cols[$col])) continue;
        try { $n = (int)ops_val("SELECT COUNT(*) FROM $table WHERE $col=?", [$no]); } catch (Throwable $e) { continue; }
        if (!$n) continue;
        $pair = $labels[$table] ?? [$table, $table];
        $out[$n === 1 ? $pair[0] : $pair[1]] = $n;
    }
    return $out;
}

// Handler — correct the number. Accounts / back-office only, same right that
// registered it.
function ops_contract_renumber($method) {
    ops_require(can('crm.contract.register') || is_master(), 'Only Accounts / back-office can correct a contract number.');
    if ($method !== 'POST') redirect('/');
    $id = (int)($_POST['id'] ?? 0);
    $r  = contract_renumber($id, $_POST['contract_number'] ?? '', trim((string)($_POST['reason'] ?? '')));
    if (!empty($r['err'])) { flash($r['err'], 'error'); redirect('/contract?id=' . $id); }
    flash('Contract number corrected to ' . $r['new']
        . ($r['moved'] ? ' — ' . array_sum($r['moved']) . ' linked record(s) moved with it.' : '.'));
    redirect('/contract?id=' . $id);
}

// JSON — "is this number a duplicate?", answered while it is being typed rather
// than after the form has been submitted. Read-only.
function ops_contract_no_check() {
    header('Content-Type: application/json');
    if (!(can('crm.contract.register') || is_master())) { echo json_encode(['ok' => false]); return true; }
    $r = contract_duplicate_check((int)($_GET['client_id'] ?? 0), (string)($_GET['no'] ?? ''),
                                 (int)($_GET['except'] ?? 0) ?: null,
                                 ['start_date' => (string)($_GET['start'] ?? ''), 'end_date' => (string)($_GET['end'] ?? '')]);
    echo json_encode(['ok' => true, 'block' => $r['block'], 'warn' => $r['warn'],
                      'reuse' => !empty($r['reuse'])]);
    return true;
}

// ===========================================================================
//  Point 3 — the work order already knows what the contract and the order say
//
//  The client, the purchase order and the contract were all entered before the
//  work came in. Asking for them a third time when an inspection is raised is
//  how the three records end up disagreeing: somebody picks the wrong order, or
//  types a rate that is not the rate the client agreed to. So the commercial
//  detail is read forward from the contract, and — the other direction — a work
//  order that somehow has no contract or order against it can be linked to the
//  right one in a click instead of being edited field by field.
// ===========================================================================

// What a work order raised under this contract should open with. Only ever
// fills what is UNAMBIGUOUS: one purchase order on the contract, one line with
// balance left on that order. Two of either and nothing is assumed, because a
// guess here becomes a wrong rate on a real invoice.
//
// Returns ['po_id','po_line_item_id','billable_rate','billable_basis',
//          'from' => [field => source]].
function call_commercial_prefill($contractId = 0, $poId = 0) {
    po_migrate();
    $out = ['po_id' => 0, 'po_line_item_id' => 0, 'billable_rate' => null, 'billable_basis' => '', 'from' => []];
    $contractId = (int)$contractId; $poId = (int)$poId;

    $po = $poId ? ops_one("SELECT * FROM partner_purchase_orders WHERE id=?", [$poId]) : null;
    if (!$po && $contractId) {
        $pos = ops_all("SELECT * FROM partner_purchase_orders
                        WHERE contract_id=? AND COALESCE(is_active,1)=1 ORDER BY id DESC", [$contractId]) ?: [];
        if (count($pos) === 1) $po = $pos[0];
    }
    if (!$po) return $out;

    $out['po_id'] = (int)$po['id'];
    $poLabel = 'PO ' . (trim((string)$po['po_number']) !== '' ? $po['po_number'] : '(unnumbered)');
    $out['from']['po_id'] = $poLabel;

    // The line to draw down. Only one line still has quantity left → it is the
    // one; more than one and the coordinator picks, because the balances are the
    // whole point of tracking them.
    $lines = ops_all("SELECT * FROM po_line_items WHERE purchase_order_id=?", [(int)$po['id']]) ?: [];
    $open = array_values(array_filter($lines, fn($l) => ((float)$l['quantity'] - (float)$l['consumed']) > 0));
    if (count($open) === 1) {
        $l = $open[0];
        $out['po_line_item_id'] = (int)$l['id'];
        $out['from']['po_line_item_id'] = $poLabel;
        if ($l['rate'] !== null && $l['rate'] !== '') {
            $out['billable_rate'] = (float)$l['rate'];
            $out['from']['billable_rate'] = $poLabel . ' line';
        }
        if (trim((string)$l['item_type']) !== '') {
            // PO_ITEM_TYPES is a subset of CHARGE_UNITS, so the unit carries across
            // as-is rather than being re-chosen from a similar-looking list.
            $out['billable_basis'] = (string)$l['item_type'];
            $out['from']['billable_basis'] = $poLabel . ' line';
        }
    }
    return $out;
}

// ---------------------------------------------------------------------------
//  The other direction — a work order with no contract or order on it
//
//  Offers the contracts and orders this client actually has, so the link is a
//  click rather than a hunt. Deliberately narrow: only OPEN contracts for this
//  client, and only active orders, because the point is to attach the record to
//  the right commercial document, not to give somebody a list to browse.
// ---------------------------------------------------------------------------
function call_link_candidates($call) {
    po_migrate();
    $clientId = (int)($call['client_id'] ?? 0);
    $out = ['contracts' => [], 'pos' => [], 'need_contract' => false, 'need_po' => false];
    if (!$clientId) return $out;

    $cno = trim((string)($call['contract_number'] ?? ''));
    $out['need_contract'] = $cno === '';
    $out['need_po'] = (int)($call['po_id'] ?? 0) === 0;

    // Once anything on this work order has been invoiced, the commercial record is
    // closed: the invoice carries its OWN copy of the contract number, and putting
    // a different one on the work order now would make the two disagree — which is
    // the very class of mistake this whole change exists to prevent. So a link is
    // offered only while there is still nothing billed against it. A wrongly
    // numbered invoice is a credit note, not a dropdown.
    try {
        $billed = (int) ops_val("SELECT COUNT(*) FROM jobs WHERE call_id=? AND COALESCE(invoice_raised,0)=1",
                                [(int)($call['id'] ?? 0)]);
    } catch (Throwable $e) { $billed = 0; }
    if ($billed) { $out['need_contract'] = false; $out['need_po'] = false; $out['billed'] = $billed; return $out; }

    if ($out['need_contract']) {
        // The whole row, not a handful of columns: contract_state_row() reads the
        // quantity and the originating quotation to reach its verdict, and a
        // partial SELECT would leave it silently unable to see an exhausted
        // contract — it would only ever catch an expired one.
        $rows = ops_all("SELECT * FROM partner_contracts
                         WHERE partner_id=? AND COALESCE(open_status,'OPEN')='OPEN' AND COALESCE(is_active,1)=1
                         ORDER BY id DESC LIMIT 12", [$clientId]) ?: [];
        // A contract that has run out of time or quantity cannot take new work —
        // the scheduling gate would refuse it anyway, so it is not offered here.
        foreach ($rows as $r) {
            $st = contract_state_row($r);
            if (!empty($st['state']) && contract_state_blocks($st['state'])) continue;
            $out['contracts'][] = $r;
        }
    }
    if ($out['need_po']) {
        // The orders under the contract this work order is already on come first:
        // that is almost always the right answer.
        $sql = "SELECT po.*, (SELECT COUNT(*) FROM po_line_items l WHERE l.purchase_order_id=po.id) line_count
                FROM partner_purchase_orders po
                WHERE po.partner_id=? AND COALESCE(po.is_active,1)=1 ORDER BY po.id DESC LIMIT 12";
        $rows = ops_all($sql, [$clientId]) ?: [];
        if ($cno !== '') {
            $cid = (int)ops_val("SELECT id FROM partner_contracts WHERE contract_number=? ORDER BY id DESC LIMIT 1", [$cno]);
            if ($cid) usort($rows, fn($a, $b) => ((int)($b['contract_id'] ?? 0) === $cid ? 1 : 0) - ((int)($a['contract_id'] ?? 0) === $cid ? 1 : 0));
        }
        $out['pos'] = $rows;
    }
    return $out;
}

// Attach a work order to its contract and / or its purchase order. Refuses a
// contract belonging to another party, and a contract that is not open — the
// same two rules the raise-a-work-order path enforces, so the link cannot be
// used as a way around them.
function call_link_commercial($callId, $contractId = 0, $poId = 0) {
    $callId = (int)$callId;
    $call = $callId ? ops_one("SELECT * FROM calls WHERE id=?", [$callId]) : null;
    if (!$call) return ['err' => 'That ' . Tl('call') . ' no longer exists.'];
    $clientId = (int)($call['client_id'] ?? 0);
    $set = []; $args = []; $said = [];

    // The same rule the candidate list applies, enforced HERE — a list is a
    // convenience, the write is the control. Once an invoice has gone out under
    // this work order, its number is on that invoice; changing it now would leave
    // the two disagreeing, and the correct remedy is a credit note.
    try { $billed = (int) ops_val("SELECT COUNT(*) FROM jobs WHERE call_id=? AND COALESCE(invoice_raised,0)=1", [$callId]); }
    catch (Throwable $e) { $billed = 0; }
    if ($billed && !is_master())
        return ['err' => 'This ' . Tl('call') . ' has already been invoiced, so its commercial reference cannot be changed — '
            . 'the invoice carries its own copy of the number and the two would stop agreeing. '
            . 'Correct it on the contract instead, or raise a credit note.'];

    if ($contractId) {
        $ct = ops_one("SELECT * FROM partner_contracts WHERE id=?", [(int)$contractId]);
        if (!$ct) return ['err' => 'That contract no longer exists.'];
        if ($clientId && (int)$ct['partner_id'] !== $clientId)
            return ['err' => 'That contract belongs to a different ' . Tl('client') . '.'];
        if (strtoupper((string)($ct['open_status'] ?? 'OPEN')) !== 'OPEN' && !is_master())
            return ['err' => 'Contract ' . $ct['contract_number'] . ' is not open yet — it needs a manager to endorse it and the branch manager to approve it first.'];
        $set[] = 'contract_number=?'; $args[] = (string)$ct['contract_number'];
        $said[] = 'contract ' . $ct['contract_number'];
        //  OA-06 (owner, 29 Nov 2026): linking the contract did not bring its
        //  quotation, so "No quotation is linked" stayed. The contract's own
        //  quotation now comes with it — only when the call has none (a quotation
        //  already on the call is never replaced).
        $ctQ = (int)($ct['quotation_id'] ?? 0);
        if ($ctQ && (int)($call['quotation_id'] ?? 0) === 0) {
            $qn = ops_one("SELECT quote_no, rev FROM quotations WHERE id=?", [$ctQ]);
            if ($qn) { $set[] = 'quotation_id=?'; $args[] = $ctQ; $said[] = 'its ' . Tl('quote') . ' ' . (function_exists('quote_label') ? quote_label($qn) : $qn['quote_no']); }
        }
    }
    if ($poId) {
        $po = ops_one("SELECT * FROM partner_purchase_orders WHERE id=?", [(int)$poId]);
        if (!$po) return ['err' => 'That purchase order no longer exists.'];
        if ($clientId && (int)$po['partner_id'] !== $clientId)
            return ['err' => 'That purchase order belongs to a different ' . Tl('client') . '.'];
        $set[] = 'po_id=?'; $args[] = (int)$po['id'];
        $said[] = 'PO ' . ($po['po_number'] ?: '(unnumbered)');
        // And the order back to the contract, so the pair is joined from both ends
        // and the next work order prefills without being asked again.
        if ($contractId && (int)($po['contract_id'] ?? 0) === 0) {
            try { db()->prepare("UPDATE partner_purchase_orders SET contract_id=? WHERE id=?")->execute([(int)$contractId, (int)$po['id']]); } catch (Throwable $e) {}
        }
    }
    if (!$set) return ['err' => 'Nothing was chosen to link.'];

    $args[] = $callId;
    db()->prepare("UPDATE calls SET " . implode(', ', $set) . " WHERE id=?")->execute($args);
    $note = Tl('call') . ' ' . ($call['call_code'] ?? $callId) . ' linked to ' . implode(' and ', $said) . '.';
    if (function_exists('act_log')) act_log('CALL', $callId, 'SYSTEM', $note);
    return ['ok' => true, 'said' => implode(' and ', $said)];
}

function ops_call_link_commercial($method) {
    ops_require(can('ops.call.create') || is_master(), 'Only operations / coordinators can link a ' . Tl('call') . '.');
    if ($method !== 'POST') redirect('/');
    $id = (int)($_POST['id'] ?? 0);
    //  OK-07 (owner, 29 Nov 2026): linking changes what the call was sold under —
    //  the same right as editing it, so the raising office only.
    $lc = ops_one("SELECT * FROM calls WHERE id=?", [$id]);
    if ($lc && function_exists('call_edit_scope_allows') && !call_edit_scope_allows($lc)) {
        flash('Only the ' . Tl('office') . ' that raised this ' . Tl('call') . ' can link it to its contract or order.', 'error');
        redirect('/call?id=' . $id);
    }
    $r = call_link_commercial($id, (int)($_POST['contract_id'] ?? 0), (int)($_POST['po_id'] ?? 0));
    if (!empty($r['err'])) { flash($r['err'], 'error'); redirect('/call?id=' . $id); }
    flash('Linked to ' . $r['said'] . '. The commercials now read off it instead of being typed again.');
    redirect('/call?id=' . $id);
}
