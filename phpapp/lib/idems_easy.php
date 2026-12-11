<?php
// ===========================================================================
//  EASY, ERROR-PROOF REPORTING — version 2026.11.67 (owner, 10 Dec 2026)
//
//  "I want error proof, less work, fast and prompt, ease to prepare and issue
//   all these documents."  The owner compared our report with an SGS-format IR
//  and a Bureau Veritas IR + Release Note (NABCB Class A) and approved:
//
//   · pending / hold / deviation NEVER stops the report — it stops the Release
//     Note (owner, 8 Dec: "report can be issued but release note cannot");
//   · only three things stop a report going for review (owner, 10 Dec: "Ok",
//     "Hard stop"): the quantities do not add up, an instrument was out of
//     calibration on the inspection day, or the item / activity table is empty.
//     Everything else is a warning the inspector can read and still submit;
//   · Balance Qty is worked out, both ways (owner: "1. a. Ok, b. ok");
//   · one "Prepare report" fills the write-up boxes and suggests the result.
//
//  Everything here READS the report's own tables by their column names, so a
//  customised layout (a client's own format) works the same as the shipped one.
//  Nothing here adds a status or a permission.
// ===========================================================================

// Number out of a quantity cell: "13 Nos" → 13, "Nil" / "" → 0, "1,250" → 1250.
function idems_easy_num($v) {
    $s = strtolower(trim((string)$v));
    if ($s === '' || in_array($s, ['nil', 'na', 'n/a', '-', '--', 'none'], true)) return 0.0;
    $s = str_replace(',', '', $s);
    return preg_match('/-?\d+(?:\.\d+)?/', $s, $m) ? (float)$m[0] : 0.0;
}
// Print a quantity without a trailing ".0" (13.0 → "13", 2.5 → "2.5").
function idems_easy_qty($n) {
    $n = round((float)$n, 3);
    return (abs($n - round($n)) < 0.0005) ? (string)(int)round($n) : rtrim(rtrim(number_format($n, 3, '.', ''), '0'), '.');
}
// A row with nothing typed in it is not counted anywhere.
function idems_easy_row_blank($r) {
    foreach ((array)$r as $v) { if (is_array($v)) continue; if (trim((string)$v) !== '') return false; }
    return true;
}

// Find the report's ITEMS table and ACTIVITIES table and the column key for each
// meaning, by the column labels. Returns
//   ['items' => ['fkey'=>…, 'cols'=>['po_sr'=>key, 'desc'=>…, 'po_qty'=>…, 'prev'=>…,
//                'offered'=>…, 'passed'=>…, 'rejected'=>…, 'hold'=>…, 'balance'=>…,
//                'balance_offer'=>…, 'unit'=>…]] | null,
//    'scope' => ['fkey'=>…, 'cols'=>['clause','sub','desc','quantum','type','obs',
//                'remarks','dispo','status']] | null,
//    'instruments' => ['fkey'=>…, 'cols'=>['due'=>…]] | null]
function idems_easy_tables($fields) {
    $out = ['items' => null, 'scope' => null, 'instruments' => null];
    foreach ((array)$fields as $f) {
        if (($f['ftype'] ?? '') !== 'table') continue;
        $defs = function_exists('idems_table_col_defs') ? idems_table_col_defs($f) : [];
        $lab = []; foreach ($defs as $ck => $d) $lab[$ck] = strtolower(trim((string)($d['label'] ?? '')));
        $find = function (callable $pred) use ($lab) { foreach ($lab as $ck => $l) if ($pred($l)) return $ck; return null; };
        $flabel = strtolower(($f['label'] ?? '') . ' ' . ($f['fkey'] ?? ''));
        // ITEMS — a table with an "offered" and a "passed / accepted" quantity column.
        $offered = $find(fn($l) => strpos($l, 'offer') !== false && strpos($l, 'balance') === false);
        $passed  = $find(fn($l) => (strpos($l, 'passed') !== false || strpos($l, 'accepted') !== false || strpos($l, 'released') !== false) && strpos($l, 'previous') === false && strpos($l, 'prev') === false);
        if (!$out['items'] && $offered && $passed) {
            $out['items'] = ['fkey' => $f['fkey'], 'label' => $f['label'] ?? '', 'cols' => [
                'po_sr'    => $find(fn($l) => (strpos($l, 'sr') !== false || strpos($l, 'item #') !== false || strpos($l, 'item no') !== false || strpos($l, 'line') !== false) && strpos($l, 'product') === false),
                'desc'     => $find(fn($l) => strpos($l, 'description') !== false),
                'unit'     => $find(fn($l) => $l === 'unit' || strpos($l, 'unit of') !== false || $l === 'uom'),
                'po_qty'   => $find(fn($l) => (strpos($l, 'po qty') !== false || strpos($l, 'ordered') !== false || strpos($l, 'order qty') !== false || strpos($l, 'as per') !== false || strpos($l, 'contract') !== false || ($l === 'qty')) && strpos($l, 'offer') === false && strpos($l, 'balance') === false && strpos($l, 'description') === false),
                'prev'     => $find(fn($l) => strpos($l, 'previous') !== false || strpos($l, 'prev.') !== false || strpos($l, 'earlier') !== false),
                'offered'  => $offered,
                'passed'   => $passed,
                'rejected' => $find(fn($l) => strpos($l, 'reject') !== false),
                'hold'     => $find(fn($l) => strpos($l, 'hold') !== false),
                'balance'  => $find(fn($l) => strpos($l, 'balance') !== false && strpos($l, 'offer') === false),
                'balance_offer' => $find(fn($l) => strpos($l, 'balance') !== false && strpos($l, 'offer') !== false),
            ]];
            continue;
        }
        // ACTIVITIES — a table with an activity / clause column (the ITP scope).
        $act = $find(fn($l) => strpos($l, 'activit') !== false);
        $cl  = $find(fn($l) => strpos($l, 'clause') !== false && strpos($l, 'sub') === false);
        if (!$out['scope'] && ($act || $cl) && (strpos($flabel, 'scope') !== false || strpos($flabel, 'activit') !== false || $find(fn($l) => strpos($l, 'observ') !== false))) {
            $out['scope'] = ['fkey' => $f['fkey'], 'label' => $f['label'] ?? '', 'cols' => [
                'clause'  => $cl,
                'sub'     => $find(fn($l) => strpos($l, 'sub') !== false && strpos($l, 'clause') !== false),
                'desc'    => $act ?: $find(fn($l) => strpos($l, 'description') !== false),
                'quantum' => $find(fn($l) => strpos($l, 'quantum') !== false || strpos($l, 'extent') !== false || strpos($l, 'sample') !== false),
                'type'    => $find(fn($l) => strpos($l, 'type') !== false),
                'obs'     => $find(fn($l) => strpos($l, 'observ') !== false || strpos($l, 'finding') !== false),
                'remarks' => $find(fn($l) => strpos($l, 'remark') !== false),
                'dispo'   => $find(fn($l) => strpos($l, 'disposition') !== false || strpos($l, 'conclusion') !== false || $l === 'result'),
                'status'  => $find(fn($l) => strpos($l, 'status') !== false || strpos($l, 'progress') !== false),
            ]];
            continue;
        }
        if (!$out['instruments'] && strpos($flabel, 'instrument') !== false) {
            $out['instruments'] = ['fkey' => $f['fkey'], 'label' => $f['label'] ?? '', 'cols' => [
                'name' => $find(fn($l) => strpos($l, 'instrument') !== false || strpos($l, 'equipment') !== false),
                'due'  => $find(fn($l) => strpos($l, 'due') !== false || strpos($l, 'expir') !== false),
            ]];
        }
    }
    return $out;
}

// What one activity row says: 'done' | 'pending' | 'hold' | 'rejected'.
//   pending  — Status reads Pending / Not done / In progress / Partial;
//   hold     — Disposition reads Hold / Balance / Client clearance required;
//   rejected — Disposition reads Rejected (or the status says so);
//   done     — anything else that has content.
function idems_easy_row_state($r, $cols) {
    $r = (array)$r;
    $st = strtolower(trim((string)($cols['status'] ? ($r[$cols['status']] ?? '') : '')));
    $dp = strtolower(trim((string)($cols['dispo'] ? ($r[$cols['dispo']] ?? '') : '')));
    if (strpos($dp, 'reject') !== false || strpos($st, 'reject') !== false) return 'rejected';
    if (in_array($st, ['pending', 'not done', 'in progress', 'partial'], true)) return 'pending';
    if (in_array($dp, ['hold', 'balance', 'client clearance required', 'pending'], true)) return 'hold';
    return 'done';
}

// The activity rows of a report with their state, blank rows dropped.
function idems_easy_activities($fields, $data) {
    $t = idems_easy_tables($fields)['scope'];
    if (!$t) return ['table' => null, 'rows' => []];
    $rows = [];
    foreach ((array)($data[$t['fkey']] ?? []) as $i => $r) {
        if (!is_array($r) || idems_easy_row_blank($r)) continue;
        $rows[] = ['i' => $i, 'row' => $r, 'state' => idems_easy_row_state($r, $t['cols'])];
    }
    return ['table' => $t, 'rows' => $rows];
}

// ---------------------------------------------------------------------------
//  Previously passed — the quantity passed on EARLIER reports of the same PO,
//  per PO line. "Earlier" = a report of this client + vendor + PO that was
//  submitted or further (not a draft, not sent back, not replaced by a newer
//  revision), raised before this one.
//  The line is matched by its PO Sr. No.; without one, by its description.
// ---------------------------------------------------------------------------
function idems_easy_line_key($r, $cols) {
    $r = (array)$r;
    $sr = $cols['po_sr'] ? trim((string)($r[$cols['po_sr']] ?? '')) : '';
    if ($sr !== '') return 'sr:' . strtolower(preg_replace('/\s+/', '', $sr));
    $d = $cols['desc'] ? trim((string)($r[$cols['desc']] ?? '')) : '';
    return $d !== '' ? 'd:' . strtolower(preg_replace('/\s+/', ' ', $d)) : '';
}
function idems_easy_prev_passed($doc) {
    $docId = (int)($doc['id'] ?? 0);
    $po = trim((string)($doc['po_ref'] ?? ''));
    if ($po === '') {
        $d = json_decode((string)($doc['data'] ?? ''), true);
        if (is_array($d)) $po = trim((string)($d['po_number'] ?? ''));
    }
    if ($po === '' || strtoupper($po) === 'NA') return [];
    // A column compared with a bound value (not COALESCE(col,0)=?): SQLite binds the
    // value as text and an expression has no type to convert it to.
    $args = [$po];
    $sql = "SELECT id, report_type_id, data FROM report_docs WHERE deleted=0 AND TRIM(COALESCE(po_ref,''))=?";
    foreach (['client_id', 'vendor_id'] as $col) {
        $v = (int)($doc[$col] ?? 0);
        if ($v > 0) { $sql .= " AND $col=?"; $args[] = $v; } else $sql .= " AND COALESCE($col,0)=0";
    }
    $sql .= " AND UPPER(COALESCE(type_code,'')) NOT IN ('RN','IRN','NCR') AND COALESCE(status,'') NOT IN ('DRAFT','REJECTED')"
         . " AND COALESCE(revised_by_id,0)=0";
    if ($docId) { $sql .= " AND id<?"; $args[] = $docId; }
    try { $rows = ops_all($sql . " ORDER BY id", $args); } catch (Throwable $e) { return []; }
    // A running total per PO line, oldest report first. A report that filled its
    // own "Previously passed" already says what came before it (prev + own);
    // one without that column adds its own passed qty to the total so far.
    $sum = [];
    foreach ($rows as $r) {
        $d = json_decode((string)$r['data'], true); if (!is_array($d)) continue;
        $t = idems_easy_tables(idems_fields((int)$r['report_type_id']))['items']; if (!$t) continue;
        foreach ((array)($d[$t['fkey']] ?? []) as $line) {
            if (!is_array($line) || idems_easy_row_blank($line)) continue;
            $k = idems_easy_line_key($line, $t['cols']); if ($k === '') continue;
            $own = idems_easy_num($line[$t['cols']['passed']] ?? '');
            $hasPrev = $t['cols']['prev'] && trim((string)($line[$t['cols']['prev']] ?? '')) !== '';
            $sum[$k] = $hasPrev ? idems_easy_num($line[$t['cols']['prev']]) + $own : ($sum[$k] ?? 0) + $own;
        }
    }
    return $sum;
}

// Fill the worked-out columns of the ITEMS table: Previously passed (from
// earlier reports, only where the cell is still empty — the inspector may
// correct it), Balance Qty (PO qty − previously passed − passed now) and
// Balance in this offer (offered − passed − rejected − hold). Returns the data.
function idems_easy_fill_quantities($doc, $fields, $data) {
    $t = idems_easy_tables($fields)['items'];
    if (!$t || !is_array($data[$t['fkey']] ?? null)) return $data;
    $c = $t['cols'];
    $prevMap = $c['prev'] ? idems_easy_prev_passed($doc) : [];
    foreach ($data[$t['fkey']] as $i => $r) {
        if (!is_array($r) || idems_easy_row_blank($r)) continue;
        if ($c['prev'] && trim((string)($r[$c['prev']] ?? '')) === '') {
            $k = idems_easy_line_key($r, $c);
            if ($k !== '' && isset($prevMap[$k])) $r[$c['prev']] = idems_easy_qty($prevMap[$k]);
        }
        $off = idems_easy_num($c['offered'] ? ($r[$c['offered']] ?? '') : '');
        $pas = idems_easy_num($r[$c['passed']] ?? '');
        $rej = $c['rejected'] ? idems_easy_num($r[$c['rejected']] ?? '') : 0;
        $hld = $c['hold'] ? idems_easy_num($r[$c['hold']] ?? '') : 0;
        $prev = $c['prev'] ? idems_easy_num($r[$c['prev']] ?? '') : 0;
        $hasOffer = $c['offered'] && trim((string)($r[$c['offered']] ?? '')) !== '';
        if ($c['balance_offer'] && $hasOffer) $r[$c['balance_offer']] = idems_easy_qty(max(0, $off - $pas - $rej - $hld));
        if ($c['balance']) {
            $hasPo = $c['po_qty'] && trim((string)($r[$c['po_qty']] ?? '')) !== '';
            if ($hasPo) $r[$c['balance']] = idems_easy_qty(max(0, idems_easy_num($r[$c['po_qty']]) - $prev - $pas));
            elseif ($hasOffer && !$c['balance_offer']) $r[$c['balance']] = idems_easy_qty(max(0, $off - $pas - $rej - $hld));
        }
        $data[$t['fkey']][$i] = $r;
    }
    return $data;
}

// Is every PO line fully passed (balance against the PO = 0)? null when the
// report carries no PO quantities to tell. Drives "Final / Interim" and the
// Release Note's "Completely / Partially released".
function idems_easy_po_complete($fields, $data) {
    $t = idems_easy_tables($fields)['items'];
    if (!$t || !$t['cols']['po_qty']) return null;
    $c = $t['cols']; $seen = 0;
    foreach ((array)($data[$t['fkey']] ?? []) as $r) {
        if (!is_array($r) || idems_easy_row_blank($r)) continue;
        if (trim((string)($r[$c['po_qty']] ?? '')) === '') continue;
        $seen++;
        $po = idems_easy_num($r[$c['po_qty']]);
        $done = ($c['prev'] ? idems_easy_num($r[$c['prev']] ?? '') : 0) + idems_easy_num($r[$c['passed']] ?? '');
        if ($done + 0.0005 < $po) return false;
    }
    return $seen ? true : null;
}

// ---------------------------------------------------------------------------
//  The checks before a report goes for review (owner, 10 Dec 2026).
//  Called at the end of idems_completeness_check(): it turns the "pending /
//  hold / deviation / photo" checks into WARNINGS (status WARN — shown amber,
//  never stopping the report) and adds the three hard stops and two warnings.
// ---------------------------------------------------------------------------
const IDEMS_EASY_WARN_ONLY = ['activities', 'holdwitness', 'ncr', 'photos'];
function idems_easy_adjust_checks(array $checks, $doc, $fields, $data) {
    $docId = (int)($doc['id'] ?? 0);
    $fixFor = function ($fkey) use ($docId) { return ['/document-fill?id=' . $docId . '&missing=' . rawurlencode($fkey) . '#fw-' . $fkey, 'Fix in the report']; };
    foreach ($checks as &$c) {
        if (in_array($c['key'], IDEMS_EASY_WARN_ONLY, true) && $c['status'] === 'FAIL') {
            $c['status'] = 'WARN';
            $c['detail'] = trim($c['detail'] . ($c['key'] === 'photos' ? ' — you can still submit' : ' — the report can still go; the Release Note waits'));
        }
    }
    unset($c);
    $tabs = idems_easy_tables($fields);
    // HARD STOP 1 — the ITEMS table has no lines.
    if ($t = $tabs['items']) {
        $lines = array_values(array_filter((array)($data[$t['fkey']] ?? []), fn($r) => is_array($r) && !idems_easy_row_blank($r)));
        $checks[] = $lines
            ? ['key' => 'items', 'label' => 'Items inspected', 'status' => 'PASS', 'detail' => count($lines) . ' line(s)']
            : ['key' => 'items', 'label' => 'Items inspected', 'status' => 'FAIL', 'detail' => 'No item lines — add at least one PO item', 'fkeys' => [$t['fkey']], 'fix' => $fixFor($t['fkey'])];
        // HARD STOP 2 — Passed + Rejected + Hold more than Offered on a line.
        $c = $t['cols']; $bad = []; $over = [];
        $prevMap = null;
        foreach ($lines as $n => $r) {
            $tag = ($c['po_sr'] && trim((string)($r[$c['po_sr']] ?? '')) !== '') ? 'PO Sr. ' . trim((string)$r[$c['po_sr']]) : 'Line ' . ($n + 1);
            $off = idems_easy_num($r[$c['offered']] ?? '');
            $sum = idems_easy_num($r[$c['passed']] ?? '') + ($c['rejected'] ? idems_easy_num($r[$c['rejected']] ?? '') : 0) + ($c['hold'] ? idems_easy_num($r[$c['hold']] ?? '') : 0);
            if (trim((string)($r[$c['offered']] ?? '')) !== '' && $sum > $off + 0.0005)
                $bad[] = $tag . ' adds up to ' . idems_easy_qty($sum) . ' but only ' . idems_easy_qty($off) . ' offered';
            // WARNING — offered more than is left on the PO.
            if ($c['po_qty'] && trim((string)($r[$c['po_qty']] ?? '')) !== '') {
                $prev = 0;
                if ($c['prev'] && trim((string)($r[$c['prev']] ?? '')) !== '') $prev = idems_easy_num($r[$c['prev']]);
                else { if ($prevMap === null) $prevMap = idems_easy_prev_passed($doc); $k = idems_easy_line_key($r, $c); $prev = $prevMap[$k] ?? 0; }
                $left = idems_easy_num($r[$c['po_qty']]) - $prev;
                if ($off > $left + 0.0005) $over[] = $tag . ': offered ' . idems_easy_qty($off) . ', only ' . idems_easy_qty(max(0, $left)) . ' left on the PO';
            }
        }
        if ($lines) $checks[] = $bad
            ? ['key' => 'qty_sum', 'label' => 'Quantities add up', 'status' => 'FAIL', 'detail' => implode('; ', array_slice($bad, 0, 4)), 'fkeys' => [$t['fkey']], 'fix' => $fixFor($t['fkey'])]
            : ['key' => 'qty_sum', 'label' => 'Quantities add up', 'status' => 'PASS', 'detail' => 'Passed + Rejected + Hold within Offered on every line'];
        if ($over) $checks[] = ['key' => 'po_balance', 'label' => 'Offered within the PO balance', 'status' => 'WARN', 'detail' => implode('; ', array_slice($over, 0, 4)) . ' — please check', 'fkeys' => [$t['fkey']], 'fix' => $fixFor($t['fkey'])];
    }
    // WARNING — activities marked done but with no observation written.
    if ($t = $tabs['scope']) {
        $c = $t['cols'];
        if ($c['obs']) {
            $noObs = 0;
            foreach ((array)($data[$t['fkey']] ?? []) as $r) {
                if (!is_array($r) || idems_easy_row_blank($r)) continue;
                if (idems_easy_row_state($r, $c) === 'done' && trim((string)($r[$c['obs']] ?? '')) === '') $noObs++;
            }
            if ($noObs) $checks[] = ['key' => 'observations', 'label' => 'Observation on each activity', 'status' => 'WARN', 'detail' => $noObs . ' activit' . ($noObs === 1 ? 'y has' : 'ies have') . ' no observation — you can still submit', 'fkeys' => [$t['fkey']], 'fix' => $fixFor($t['fkey'])];
        }
    }
    return $checks;
}

// Pending / on-hold activities stop the RELEASE NOTE (never the report).
function idems_easy_rn_pending($doc) {
    $fields = idems_fields((int)($doc['report_type_id'] ?? 0));
    $data = json_decode((string)($doc['data'] ?? ''), true); if (!is_array($data)) return 0;
    $n = 0;
    foreach (idems_easy_activities($fields, $data)['rows'] as $r) if (in_array($r['state'], ['pending', 'hold'], true)) $n++;
    return $n;
}

// ---------------------------------------------------------------------------
//  HOLD POINTS FOLLOW THE WORK ORDER (owner, 8 Dec 2026 — the X / Y inspectors):
//  the hold / witness points of every job on the same call, so inspector Y sees
//  (and the report states) what inspector X left on hold.
// ---------------------------------------------------------------------------
function idems_easy_points($doc) {
    $jobId = (int)($doc['job_id'] ?? 0);
    $callId = (int)($doc['call_id'] ?? 0);
    if (!$callId && $jobId) $callId = (int)ops_val("SELECT COALESCE(call_id,0) FROM jobs WHERE id=?", [$jobId]);
    if (!$jobId && !$callId) return [];
    try {
        if ($callId) return ops_all("SELECT * FROM hw_points WHERE job_id=? OR call_id=? OR job_id IN (SELECT id FROM jobs WHERE call_id=?) ORDER BY id", [$jobId, $callId, $callId]);
        return ops_all("SELECT * FROM hw_points WHERE job_id=? ORDER BY id", [$jobId]);
    } catch (Throwable $e) { return []; }
}
function idems_easy_open_ncrs($doc) {
    $docId = (int)($doc['id'] ?? 0); $jobId = (int)($doc['job_id'] ?? 0);
    try {
        return ops_all("SELECT id, ref, title, clause, severity, status FROM nonconformities WHERE status<>'CLOSED' AND (report_doc_id=?" . ($jobId ? " OR job_id=?" : "") . ") ORDER BY id",
            $jobId ? [$docId, $jobId] : [$docId]);
    } catch (Throwable $e) { return []; }
}

// The four write-up boxes of the report body, found by their labels.
function idems_easy_text_boxes($fields) {
    $out = ['writeup' => '', 'holds' => '', 'prev' => '', 'conclusion' => ''];
    foreach ((array)$fields as $f) {
        if (($f['ftype'] ?? '') !== 'textarea') continue;
        $l = strtolower((string)($f['label'] ?? '')); $k = (string)$f['fkey'];
        if ($out['writeup'] === '' && preg_match('/inspection carried out|observation|work carried out|work done/', $l)) { $out['writeup'] = $k; continue; }
        if ($out['prev'] === '' && preg_match('/previous hold|status of previous|previous.*deviation/', $l)) { $out['prev'] = $k; continue; }
        if ($out['holds'] === '' && preg_match('/hold point|deviation/', $l) && strpos($l, 'previous') === false) { $out['holds'] = $k; continue; }
        if ($out['conclusion'] === '' && preg_match('/conclusion/', $l)) { $out['conclusion'] = $k; continue; }
    }
    return $out;
}

// State of a row posted from the screen (keys are the lower-case column labels).
function idems_easy_label_row_state(array $r) {
    $st = ''; $dp = '';
    foreach ($r as $lbl => $v) {
        $lbl = strtolower((string)$lbl); $v = strtolower(trim((string)$v));
        if ($st === '' && preg_match('/status|progress/', $lbl)) $st = $v;
        if ($dp === '' && preg_match('/disposition|conclusion|decision/', $lbl)) $dp = $v;
    }
    if (strpos($dp, 'reject') !== false || strpos($st, 'reject') !== false) return 'rejected';
    if (in_array($st, ['pending', 'not done', 'in progress', 'partial'], true)) return 'pending';
    if (in_array($dp, ['hold', 'balance', 'client clearance required', 'pending'], true)) return 'hold';
    return 'done';
}
function idems_easy_pick(array $r, array $pats) {
    foreach ($pats as $p) foreach ($r as $lbl => $v) {
        if (is_array($v) || trim((string)$v) === '') continue;
        if (preg_match($p, strtolower((string)$lbl))) return trim((string)$v);
    }
    return '';
}

// "✨ Prepare report" — everything the rows already say, written into the boxes.
//   $rows  — the activity rows on the screen (label => value);
//   $items — the item rows on the screen (label => value).
// Returns ['ok', 'boxes' => [fkey => text], 'result' => code, 'result_label', 'counts', 'notes'].
function idems_easy_prepare($doc, array $rows, array $items, $typed = '') {
    $fields = idems_fields((int)$doc['report_type_id']);
    $boxes = idems_easy_text_boxes($fields);
    $out = [];
    // 1) Details of inspection carried out — the numbered write-up (V66 rules / AI).
    $wu = null;
    if ($boxes['writeup'] !== '') {
        $wu = function_exists('idems_writeup') ? idems_writeup($doc, $rows, $typed) : ['ok' => false];
        if (!empty($wu['ok'])) $out[$boxes['writeup']] = $wu['text'];
    }
    // Count the activities by state.
    $cnt = ['done' => 0, 'pending' => 0, 'hold' => 0, 'rejected' => 0];
    $open = [];   // the rows still open, for the hold-points box
    foreach ($rows as $r) {
        if (!is_array($r)) continue;
        $desc = idems_easy_pick($r, ['/descr/', '/activit/']); $cl = idems_easy_pick($r, ['/^(itp|qap)?\s*\/?\s*(itp|qap)?\s*clause/', '/clause/']);
        if ($desc === '' && $cl === '') continue;
        $s = idems_easy_label_row_state($r); $cnt[$s]++;
        if ($s !== 'done') {
            $obs = idems_easy_pick($r, ['/observ/', '/finding/', '/remark/']);
            $word = ['pending' => 'Pending', 'hold' => 'On hold', 'rejected' => 'Rejected'][$s];
            $open[] = ($desc !== '' ? ucfirst($desc) : 'Clause ' . $cl) . ($cl !== '' && $desc !== '' ? ' (clause ' . $cl . ')' : '') . ' — ' . $word . ($obs !== '' ? ': ' . rtrim($obs, '.') : '') . '.';
        }
    }
    $total = array_sum($cnt);
    // Quantities.
    $q = ['offered' => 0, 'passed' => 0, 'rejected' => 0, 'hold' => 0, 'lines' => 0, 'unit' => ''];
    foreach ($items as $r) {
        if (!is_array($r) || idems_easy_row_blank($r)) continue;
        $q['lines']++;
        foreach ($r as $lbl => $v) {
            $l = strtolower((string)$lbl);
            if (strpos($l, 'balance') !== false || strpos($l, 'previous') !== false) continue;
            if (strpos($l, 'offer') !== false) $q['offered'] += idems_easy_num($v);
            elseif (strpos($l, 'passed') !== false || strpos($l, 'accepted') !== false) $q['passed'] += idems_easy_num($v);
            elseif (strpos($l, 'reject') !== false) $q['rejected'] += idems_easy_num($v);
            elseif (strpos($l, 'hold') !== false) $q['hold'] += idems_easy_num($v);
            elseif ($l === 'unit' && $q['unit'] === '' && trim((string)$v) !== '') $q['unit'] = trim((string)$v);
        }
    }
    $u = $q['unit'] !== '' ? ' ' . $q['unit'] : '';
    // 2) Current hold points / deviations — open rows + open points of the work order + open NCRs.
    $points = idems_easy_points($doc);
    $docId = (int)($doc['id'] ?? 0);
    foreach ($points as $p) if (($p['status'] ?? '') === 'OPEN') {
        $open[] = ucfirst(strtolower((string)($p['point_type'] ?: 'Hold'))) . ' point: ' . trim((string)($p['activity'] ?: $p['description'])) . (trim((string)$p['qap_clause']) !== '' ? ' (clause ' . trim((string)$p['qap_clause']) . ')' : '') . ' — open' . (trim((string)$p['irn']) !== '' && (int)$p['report_doc_id'] !== $docId ? ' since ' . trim((string)$p['irn']) : '') . '.';
    }
    $ncrs = idems_easy_open_ncrs($doc);
    foreach ($ncrs as $n) $open[] = 'Deviation ' . trim((string)($n['ref'] ?: '#' . $n['id'])) . ': ' . trim((string)$n['title']) . (trim((string)$n['clause']) !== '' ? ' (clause ' . trim((string)$n['clause']) . ')' : '') . ' — open.';
    if ($boxes['holds'] !== '') {
        $out[$boxes['holds']] = $open ? implode("\n", array_map(fn($l, $i) => ($i + 1) . '. ' . $l, $open, array_keys($open))) : 'Nil';
    }
    // 3) Status of previous hold points — points raised on the EARLIER reports of this work order.
    if ($boxes['prev'] !== '') {
        $earlier = array_values(array_filter($points, fn($p) => (int)($p['report_doc_id'] ?? 0) !== $docId));
        $lines = [];
        foreach ($earlier as $p) {
            $what = trim((string)($p['activity'] ?: $p['description'])) . (trim((string)$p['qap_clause']) !== '' ? ' (clause ' . trim((string)$p['qap_clause']) . ')' : '');
            $from = trim((string)$p['irn']) !== '' ? ' [' . trim((string)$p['irn']) . ']' : '';
            if (($p['status'] ?? '') === 'OPEN') $lines[] = $what . $from . ' — still open.';
            else $lines[] = $what . $from . ' — ' . strtolower((string)($p['status'] ?: 'cleared')) . (trim((string)$p['cleared_at']) !== '' && function_exists('fdate') ? ' on ' . fdate(substr((string)$p['cleared_at'], 0, 10)) : '') . (trim((string)$p['clearance_ref']) !== '' ? ' (' . trim((string)$p['clearance_ref']) . ')' : '') . '.';
        }
        $hadEarlier = !empty($doc['prev_stage_doc_id']);
        if (!$hadEarlier && !empty($doc['call_id'])) {
            try { $hadEarlier = (int)ops_val("SELECT COUNT(*) FROM report_docs WHERE deleted=0 AND call_id=? AND id<? AND UPPER(COALESCE(type_code,'')) NOT IN ('RN','IRN')", [(int)$doc['call_id'], $docId]) > 0; } catch (Throwable $e) {}
        }
        $out[$boxes['prev']] = $lines ? implode("\n", array_map(fn($l, $i) => ($i + 1) . '. ' . $l, $lines, array_keys($lines))) : ($hadEarlier ? 'Nil' : 'N/A — first inspection on this order.');
    }
    // 4) Conclusion + the suggested result.
    $nOpen = $cnt['pending'] + $cnt['hold'];
    $rej = $cnt['rejected'] > 0 || $q['rejected'] > 0 || $ncrs;
    $c = [];
    if ($total) $c[] = 'Inspection was carried out as per the approved QAP / ITP' . (trim((string)($doc['qap_rev'] ?? '')) !== '' ? ' (rev. ' . trim((string)$doc['qap_rev']) . ')' : '') . '; ' . $total . ' activit' . ($total === 1 ? 'y was' : 'ies were') . ' covered.';
    if ($q['lines'] && $q['offered'] > 0) {
        $c[] = 'Quantity offered ' . idems_easy_qty($q['offered']) . $u . ': passed ' . idems_easy_qty($q['passed']) . $u
             . ($q['rejected'] > 0 ? ', rejected ' . idems_easy_qty($q['rejected']) . $u : '') . ($q['hold'] > 0 ? ', on hold ' . idems_easy_qty($q['hold']) . $u : '') . '.';
    }
    if ($rej) {
        $c[] = ($cnt['rejected'] ? $cnt['rejected'] . ' activit' . ($cnt['rejected'] === 1 ? 'y was' : 'ies were') . ' found not meeting the requirements' : 'Deviation(s) were found') . ' — see the current hold points / deviations above. The rejected items are not acceptable.';
        $result = 'REJECTED';
    } elseif ($nOpen) {
        $c[] = 'The inspected items were found meeting the requirements, except ' . $nOpen . ' activit' . ($nOpen === 1 ? 'y' : 'ies') . ' still pending / on hold (listed under current hold points). A Release Note can be issued only after ' . ($nOpen === 1 ? 'it is' : 'they are') . ' completed.';
        $result = 'ACCEPTED_COND';
    } else {
        $c[] = $total || $q['lines'] ? 'The items offered were found meeting the requirements of the approved QAP / ITP, drawings and specifications.' : '';
        $result = 'ACCEPTED';
    }
    $c = array_values(array_filter($c));
    if ($boxes['conclusion'] !== '' && $c) $out[$boxes['conclusion']] = implode(' ', $c);
    if (!$out) return ['ok' => false, 'error' => 'Nothing to prepare yet. Fill the QAP / activity rows (or upload the QAP) and the item quantities first.'];
    $labels = function_exists('lk_options_or') ? lk_options_or('inspection_result', IDEMS_RESULTS) : IDEMS_RESULTS;
    return ['ok' => true, 'boxes' => $out, 'result' => $result, 'result_label' => $labels[$result] ?? $result,
            'counts' => $cnt + ['open_points' => count(array_filter($points, fn($p) => ($p['status'] ?? '') === 'OPEN')), 'open_ncrs' => count($ncrs)],
            'mode' => $wu['mode'] ?? 'rules', 'ai_note' => $wu['ai_note'] ?? ''];
}

// ---------------------------------------------------------------------------
//  QAP AS A SHEET — read an Excel (.xlsx) or CSV QAP by its COLUMN HEADINGS,
//  with no AI (owner, 8 Dec 2026: "upload the QAP and it shall fill all the
//  columns like ITP clause, sub-clause, description of activity, quantum of
//  check"). The heading row is found in the first 20 rows; every row under it
//  with an activity becomes one scope row. Returns generic rows
//  [clause, sub_clause, activity, quantum, inspection_type, acceptance, remarks]
//  or [] when the file is not a sheet / no heading row is recognised.
// ---------------------------------------------------------------------------
function idems_easy_is_sheet($mime, $name) {
    $m = strtolower((string)$mime); $ext = strtolower(pathinfo((string)$name, PATHINFO_EXTENSION));
    if ($ext === 'csv' || strpos($m, 'csv') !== false) return 'csv';
    if ($ext === 'xlsx' || strpos($m, 'spreadsheetml') !== false) return 'xlsx';
    return '';
}
// The cells of a sheet as a list of rows (strings). Only the first worksheet.
function idems_easy_sheet_cells($kind, $raw) {
    $rows = [];
    if ($kind === 'csv') {
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', (string)$raw);
        $fh = fopen('php://temp', 'r+'); fwrite($fh, $raw); rewind($fh);
        $first = fgets($fh); rewind($fh);
        $sep = (substr_count((string)$first, ';') > substr_count((string)$first, ',')) ? ';' : ((substr_count((string)$first, "\t") > substr_count((string)$first, ',')) ? "\t" : ',');
        while (($r = fgetcsv($fh, 0, $sep, '"', '\\')) !== false && count($rows) < 2000) $rows[] = array_map(fn($v) => trim((string)$v), $r);
        fclose($fh);
        return $rows;
    }
    if ($kind !== 'xlsx' || !class_exists('ZipArchive')) return [];
    $tmp = tempnam(sys_get_temp_dir(), 'qx'); file_put_contents($tmp, $raw);
    $z = new ZipArchive();
    if ($z->open($tmp) !== true) { @unlink($tmp); return []; }
    $shared = [];
    $ss = $z->getFromName('xl/sharedStrings.xml');
    if ($ss !== false && ($x = @simplexml_load_string($ss))) {
        foreach ($x->si as $si) {
            $t = isset($si->t) ? (string)$si->t : '';
            if ($t === '' && isset($si->r)) foreach ($si->r as $run) $t .= (string)$run->t;
            $shared[] = $t;
        }
    }
    $sheet = $z->getFromName('xl/worksheets/sheet1.xml');
    if ($sheet === false) { for ($i = 0; $i < $z->numFiles; $i++) { $n = $z->getNameIndex($i); if (preg_match('#^xl/worksheets/sheet\d+\.xml$#', $n)) { $sheet = $z->getFromName($n); break; } } }
    $z->close(); @unlink($tmp);
    if ($sheet === false || !($x = @simplexml_load_string($sheet))) return [];
    $colNum = function ($ref) { $L = preg_replace('/\d+/', '', (string)$ref); $n = 0; for ($i = 0; $i < strlen($L); $i++) $n = $n * 26 + (ord($L[$i]) - 64); return max(0, $n - 1); };
    foreach ($x->sheetData->row as $row) {
        $line = [];
        foreach ($row->c as $c) {
            $t = (string)$c['t']; $v = isset($c->v) ? (string)$c->v : '';
            if ($t === 's') $v = $shared[(int)$v] ?? '';
            elseif ($t === 'inlineStr') $v = isset($c->is->t) ? (string)$c->is->t : '';
            $line[$colNum((string)$c['r'])] = trim($v);
        }
        if ($line) { $max = max(array_keys($line)); $full = []; for ($i = 0; $i <= $max; $i++) $full[] = $line[$i] ?? ''; $rows[] = $full; }
        else $rows[] = [];
        if (count($rows) >= 2000) break;
    }
    return $rows;
}
function idems_easy_qap_from_sheet($mime, $raw, $name = '') {
    $kind = idems_easy_is_sheet($mime, $name);
    if ($kind === '') return [];
    $cells = idems_easy_sheet_cells($kind, $raw);
    if (!$cells) return [];
    // Find the heading row: one with an activity / description column.
    $map = null; $start = 0;
    foreach (array_slice($cells, 0, 20, true) as $ri => $r) {
        $m = ['clause' => null, 'sub_clause' => null, 'activity' => null, 'quantum' => null, 'inspection_type' => null, 'acceptance' => null, 'remarks' => null];
        foreach ($r as $ci => $h) {
            $h = strtolower(preg_replace('/\s+/', ' ', (string)$h)); if ($h === '') continue;
            if ($m['sub_clause'] === null && preg_match('/sub[\s\-]?clause|sub[\s\-]?cl\b/', $h)) { $m['sub_clause'] = $ci; continue; }
            if ($m['clause'] === null && preg_match('/clause|^cl\.?\s*no|^sr\.?\s*no|^s\.?\s*no|^sl\.?\s*no|^item no|stage no|^no\.?$/', $h)) { $m['clause'] = $ci; continue; }
            if ($m['activity'] === null && preg_match('/activit|description|characteristic|operation|component|stage of insp/', $h)) { $m['activity'] = $ci; continue; }
            if ($m['quantum'] === null && preg_match('/quantum|extent|sampl|frequency|quantity of check|% check|check qty/', $h)) { $m['quantum'] = $ci; continue; }
            if ($m['inspection_type'] === null && preg_match('/tpi|third party|inspection agency|inspecting agency|tpia|type of insp|inspection type/', $h)) { $m['inspection_type'] = $ci; continue; }
            if (!isset($m['_alt']) && preg_match('/client|witness|intervention|w\/h|h\/w/', $h)) { $m['_alt'] = $ci; continue; }
            if ($m['acceptance'] === null && preg_match('/acceptance|criteria|reference doc|standard|specification/', $h)) { $m['acceptance'] = $ci; continue; }
            if ($m['remarks'] === null && preg_match('/remark|note/', $h)) { $m['remarks'] = $ci; continue; }
        }
        if ($m['inspection_type'] === null && isset($m['_alt'])) $m['inspection_type'] = $m['_alt'];   // the TPI column first, else the client's
        unset($m['_alt']);
        if ($m['activity'] !== null) { $map = $m; $start = $ri + 1; break; }
    }
    if (!$map) return [];
    $code = function ($v) {   // W / H / R / V codes in a QAP's TPI column → the scope's inspection types
        $t = strtoupper(trim((string)$v)); if ($t === '') return '';
        $names = ['W' => 'Witness', 'H' => 'Hold', 'R' => 'Review', 'V' => 'Verify', 'RW' => 'Record review', 'P' => 'Perform', 'M' => 'Monitor', 'S' => 'Surveillance'];
        $first = preg_split('/[\s,\/;&]+/', $t)[0] ?? '';
        return $names[$first] ?? trim((string)$v);
    };
    $out = []; $lastClause = '';
    foreach (array_slice($cells, $start) as $r) {
        $g = fn($k) => $map[$k] !== null ? trim((string)($r[$map[$k]] ?? '')) : '';
        $act = $g('activity');
        $cl = $g('clause');
        if ($act === '') { if ($cl !== '') $lastClause = $cl; continue; }    // a heading-only line sets the clause for the next rows
        if ($cl === '') $cl = $lastClause; else $lastClause = $cl;
        $out[] = ['clause' => $cl, 'sub_clause' => $g('sub_clause'), 'activity' => preg_replace('/\s+/', ' ', $act), 'quantum' => $g('quantum'),
                  'inspection_type' => $code($g('inspection_type')), 'acceptance' => $g('acceptance'), 'remarks' => $g('remarks')];
        if (count($out) >= 200) break;
    }
    return $out;
}

// ---------------------------------------------------------------------------
//  NEXT STAGE CARRIES THE QUANTITIES FORWARD (owner, 8 Dec 2026: "full report
//  shall be available and editable by next inspector"). Everything is copied;
//  on the items table what was passed so far moves into "Previously passed" and
//  this visit's Offered / Passed / Rejected / Hold start empty — so nothing is
//  counted twice and the balance stays right.
// ---------------------------------------------------------------------------
function idems_easy_carry_quantities($typeId, array $data) {
    $t = idems_easy_tables(idems_fields((int)$typeId))['items'];
    if (!$t || !is_array($data[$t['fkey']] ?? null)) return $data;
    $c = $t['cols'];
    foreach ($data[$t['fkey']] as $i => $r) {
        if (!is_array($r) || idems_easy_row_blank($r)) continue;
        $done = ($c['prev'] ? idems_easy_num($r[$c['prev']] ?? '') : 0) + idems_easy_num($r[$c['passed']] ?? '');
        if ($c['prev']) $r[$c['prev']] = idems_easy_qty($done);
        foreach (['offered', 'passed', 'rejected', 'hold', 'balance_offer'] as $k) if ($c[$k]) $r[$c[$k]] = '';
        if ($c['balance'] && $c['po_qty'] && trim((string)($r[$c['po_qty']] ?? '')) !== '')
            $r[$c['balance']] = idems_easy_qty(max(0, idems_easy_num($r[$c['po_qty']]) - $done));
        $data[$t['fkey']][$i] = $r;
    }
    return $data;
}

// The earlier report on the same work order (call) that a new report should
// continue from: the newest approved / issued inspection report, not replaced
// by a revision, not a Release Note. null when there is none.
function idems_easy_stage_source($callId, $typeId = 0) {
    $callId = (int)$callId; if (!$callId) return null;
    $sql = "SELECT d.*, i.name inspector_name FROM report_docs d LEFT JOIN inspectors i ON i.id=d.inspector_id
            WHERE d.deleted=0 AND COALESCE(d.revised_by_id,0)=0 AND UPPER(COALESCE(d.type_code,'')) NOT IN ('RN','IRN','NCR')
              AND (d.call_id=? OR d.job_id IN (SELECT id FROM jobs WHERE call_id=?))
              AND (d.status IN ('APPROVED','ISSUED') OR COALESCE(d.finalized,0)=1)";
    $args = [$callId, $callId];
    if ($typeId) { $sql .= " AND d.report_type_id=?"; $args[] = (int)$typeId; }
    try { return ops_one($sql . " ORDER BY d.id DESC LIMIT 1", $args) ?: null; } catch (Throwable $e) { return null; }
}
// A report on the same work order still being written / approved (by anyone).
function idems_easy_stage_in_progress($callId, $excludeJob = 0) {
    $callId = (int)$callId; if (!$callId) return null;
    try {
        return ops_one("SELECT d.id, d.irn, d.status, i.name inspector_name FROM report_docs d LEFT JOIN inspectors i ON i.id=d.inspector_id
            WHERE d.deleted=0 AND UPPER(COALESCE(d.type_code,'')) NOT IN ('RN','IRN','NCR') AND d.status IN ('DRAFT','SUBMITTED','VETTING','UNDER_REVIEW','REJECTED')
              AND (d.call_id=? OR d.job_id IN (SELECT id FROM jobs WHERE call_id=?)) AND (d.job_id IS NULL OR d.job_id<>?) ORDER BY d.id DESC LIMIT 1", [$callId, $callId, (int)$excludeJob]) ?: null;
    } catch (Throwable $e) { return null; }
}

// ============================================================================
//  V67 item 7 — "📤 Issue & send to client" (owner, 10 Dec 2026)
//  One button on an approved report: issue it AND e-mail it to the client, with
//  the supporting documents the issuer ticks. Uses the existing issue tick
//  (idems.finalize) — no new permission. Who it went to is kept on the report
//  (report_docs.distribution) and printed as "Distribution".
// ============================================================================
// V73 (owner, 11 Dec 2026, DS-21 / Q3 "a") — a document added in the Issue & send box goes
// with that e-mail only. The size limit is the app's own upload setting (upload_max_mb,
// default 12 MB — lib/security.php); program files are already refused for every form
// by uploads_reject_reason() before this runs. Only the document kinds people send.
const IDEMS_SEND_EXTRA_TYPES = ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt'];
const IDEMS_SEND_EXTRA_MAX   = 5;
function idems_easy_send_extra_from_upload($field = 'send_add') {
    $out = ['files' => [], 'refused' => []];
    if (empty($_FILES[$field]['name'])) return $out;
    $names = (array)$_FILES[$field]['name']; $tmp = (array)$_FILES[$field]['tmp_name'];
    $types = (array)($_FILES[$field]['type'] ?? []); $errs = (array)($_FILES[$field]['error'] ?? []);
    for ($i = 0; $i < count($names); $i++) {
        $nm = trim(basename((string)$names[$i]));
        if ($nm === '' || (int)($errs[$i] ?? 4) === 4) continue;                       // empty box
        $ext = strtolower(pathinfo($nm, PATHINFO_EXTENSION));
        if (!in_array($ext, IDEMS_SEND_EXTRA_TYPES, true)) { $out['refused'][] = $nm . ' (only ' . strtoupper(implode(', ', IDEMS_SEND_EXTRA_TYPES)) . ')'; continue; }
        if ((int)($errs[$i] ?? 1) !== 0 || !is_uploaded_file((string)$tmp[$i])) { $out['refused'][] = $nm . ' (it did not upload)'; continue; }
        $data = (string)@file_get_contents((string)$tmp[$i]);
        if ($data === '') { $out['refused'][] = $nm . ' (empty)'; continue; }
        $maxMb = function_exists('upload_effective_max_mb') ? upload_effective_max_mb() : 12;
        if (strlen($data) > $maxMb * 1024 * 1024) { $out['refused'][] = $nm . ' (larger than ' . $maxMb . ' MB)'; continue; }
        if (count($out['files']) >= IDEMS_SEND_EXTRA_MAX) { $out['refused'][] = $nm . ' (at most ' . IDEMS_SEND_EXTRA_MAX . ' added documents)'; continue; }
        $out['files'][] = ['name' => mb_substr($nm, 0, 150), 'data' => $data, 'type' => (string)($types[$i] ?? '') ?: 'application/octet-stream',
                           'bytes' => strlen($data), 'sha1' => sha1($data)];
    }
    return $out;
}
// "the report PDF and 2 documents: Mill test certificate…, Packing list.pdf" — what the
// client receives, by name (DS-21: "2 attachments" did not say which).
function idems_easy_sent_words(array $names) {
    $names = array_values(array_filter(array_map('strval', $names), fn($n) => $n !== ''));
    if (!$names) return 'the ' . (function_exists('Tl') ? Tl('report') : 'report') . ' PDF only';
    return 'the ' . (function_exists('Tl') ? Tl('report') : 'report') . ' PDF and ' . count($names) . ' document' . (count($names) === 1 ? '' : 's') . ': ' . implode(', ', $names);
}
// Supporting documents that can go with the report: the files attached to it
// (photos are already inside the report, signatures never leave).
function idems_easy_send_files($docId) {
    try {
        return ops_all("SELECT id, file_name, mime, kind, caption, field_key, LENGTH(data) bytes FROM report_files
                        WHERE report_doc_id=? AND kind IN ('file','original') ORDER BY id", [(int)$docId]);
    } catch (Throwable $e) { return []; }
}
// Every address typed in a box ("a@x.com, b@y.com; c@z.com"), valid ones only.
function idems_easy_emails($s) {
    $out = [];
    foreach (preg_split('/[\s,;]+/', (string)$s) as $e) {
        $e = strtolower(trim($e));
        if ($e !== '' && filter_var($e, FILTER_VALIDATE_EMAIL)) $out[] = $e;
    }
    return array_values(array_unique($out));
}
function idems_easy_size($b) {
    $b = (int)$b;
    return $b >= 1048576 ? number_format($b / 1048576, 1) . ' MB' : max(1, (int)round($b / 1024)) . ' KB';
}
// The report as the client receives it — the issued PDF, built the same way
// /document-pdf builds it.
function idems_easy_issued_pdf($docId) {
    $doc = ops_one("SELECT d.*, bp.display_name client_disp, bp.legal_name client_name, v.display_name vendor_disp, v.legal_name vendor_name, rt.name type_name
        FROM report_docs d LEFT JOIN business_partners bp ON bp.id=d.client_id LEFT JOIN business_partners v ON v.id=d.vendor_id LEFT JOIN report_types rt ON rt.id=d.report_type_id
        WHERE d.id=? AND d.deleted=0", [(int)$docId]);
    if (!$doc || !function_exists('report_pdf_build')) return '';
    $lh = function_exists('quote_letterhead') ? quote_letterhead() : ['name' => app_name()];
    [$secs, $flds] = idems_render_schema($doc);
    return (string)report_pdf_build($doc, $secs, $flds, json_decode($doc['data'] ?: '[]', true) ?: [],
        idems_doc_files($doc['id']), $lh, idems_report_signatures($doc), '');
}
// Record who the report went to (before the PDF is made, so it prints on it).
function idems_easy_record_distribution($docId, array $to, array $fileNames, $how, array $extra = []) {
    $old = idems_easy_distribution(ops_one("SELECT distribution FROM report_docs WHERE id=?", [(int)$docId]) ?: []) ?: [];
    $rec = array_merge($old, ['to' => array_values($to), 'files' => array_values($fileNames), 'how' => (string)$how,
            'at' => date('c'), 'by' => function_exists('user_name') ? user_name(current_user()) : '']);
    //  V73 (owner, 11 Dec 2026, DS-21 / Q3 "a"): documents added for this e-mail only — their name,
    //  size and fingerprint (SHA-1), so what went to the client can be proved later. The file
    //  itself travels in the e-mail; it is not added to the approved report.
    if ($extra) $rec['extra'] = array_values(array_map(fn($x) => ['name' => (string)$x['name'], 'bytes' => (int)$x['bytes'], 'sha1' => (string)$x['sha1']], $extra));
    else unset($rec['extra']);
    try { db()->prepare("UPDATE report_docs SET distribution=? WHERE id=?")->execute([json_encode($rec), (int)$docId]); } catch (Throwable $e) {}
    return $rec;
}
function idems_easy_distribution($doc) {
    $d = json_decode((string)($doc['distribution'] ?? ''), true);
    return is_array($d) ? $d : null;
}
// Send the issued report to the chosen people with the ticked documents.
// Returns the number of e-mails handed to the mail system. Never blocks issue.
function idems_easy_send_to_client($doc, array $to, array $fileIds, $note = '', array $extra = []) {
    $doc = ops_one("SELECT * FROM report_docs WHERE id=?", [(int)$doc['id']]) ?: $doc;
    $irn = (string)($doc['irn'] ?? '');
    $rword = function_exists('Tl') ? Tl('report') : 'report';
    $want = array_map('intval', $fileIds);
    $files = array_values(array_filter(idems_easy_send_files((int)$doc['id']), fn($f) => in_array((int)$f['id'], $want, true)));
    $names = array_map(fn($f) => (string)$f['file_name'], $files);
    idems_easy_record_distribution((int)$doc['id'], $to, $names, 'email', $extra);
    $att = [];
    try {
        $pdf = idems_easy_issued_pdf((int)$doc['id']);
        if ($pdf !== '') $att[] = ['name' => preg_replace('/[^A-Za-z0-9._-]/', '_', $irn) . '.pdf', 'data' => $pdf, 'type' => 'application/pdf'];
    } catch (Throwable $e) {}
    foreach ($files as $f) {
        $row = ops_one("SELECT data FROM report_files WHERE id=?", [(int)$f['id']]);
        $data = (string)($row['data'] ?? '');
        if (strpos($data, 'base64,') !== false) $data = base64_decode(substr($data, strpos($data, 'base64,') + 7));
        if ($data === '') continue;
        $att[] = ['name' => preg_replace('/[^A-Za-z0-9._ -]/', '_', (string)$f['file_name']) ?: 'document', 'data' => $data, 'type' => (string)($f['mime'] ?: 'application/octet-stream')];
    }
    foreach ($extra as $x) {
        $att[] = ['name' => preg_replace('/[^A-Za-z0-9._ -]/', '_', (string)$x['name']) ?: 'document', 'data' => (string)$x['data'], 'type' => (string)($x['type'] ?: 'application/octet-stream')];
        $names[] = (string)$x['name'];
    }
    $lines = ['Please find attached ' . $rword . ' ' . $irn . ', issued ' . (($doc['issue_date'] ?? '') ? date('d M Y', strtotime($doc['issue_date'])) : date('d M Y')) . '.', ''];
    if (trim((string)$note) !== '') { $lines[] = trim((string)$note); $lines[] = ''; }
    $lines[] = 'Attached:';
    $lines[] = ' 1. ' . $rword . ' ' . $irn . ' (PDF)';
    foreach ($names as $i => $n) $lines[] = ' ' . ($i + 2) . '. ' . $n;
    $lines[] = '';
    if (function_exists('portal_enabled') && portal_enabled() && function_exists('portal_base_url')) {
        $lines[] = 'You can also view and download it from your portal: ' . rtrim(portal_base_url(), '/') . '/portal';
        $lines[] = '';
    }
    if (function_exists('verify_code_for') && ($code = verify_code_for($doc))) {
        $lines[] = 'To confirm it is genuine and unaltered' . (function_exists('verify_url') ? ', verify it at ' . verify_url($doc) : '') . ' with the code: ' . $code;
        $lines[] = '';
    }
    $lines[] = function_exists('app_name') ? app_name() : '';
    $sent = 0;
    foreach ($to as $addr) {
        try { if (ops_mail($addr, ucfirst($rword) . ' ' . $irn . ' — issued', implode("\n", $lines), '', 'report_issued', $att)) $sent++; }
        catch (Throwable $e) { /* logged inside ops_mail; never blocks issue */ }
    }
    if (!$sent) {   // kept as the intended distribution, marked as not delivered
        $rec = idems_easy_distribution(ops_one("SELECT distribution FROM report_docs WHERE id=?", [(int)$doc['id']]) ?: []) ?: [];
        $rec['how'] = 'email not delivered';
        try { db()->prepare("UPDATE report_docs SET distribution=? WHERE id=?")->execute([json_encode($rec), (int)$doc['id']]); } catch (Throwable $e) {}
    }
    try { idems_log('report_doc', (int)$doc['id'], $sent ? 'CLIENT_SENT' : 'CLIENT_SEND_FAILED', ['irn' => $irn, 'to' => implode(',', $to),
        'new' => count($att) . ' file(s): ' . implode(', ', array_column($att, 'name'))]); } catch (Throwable $e) {}
    return $sent;
}
// Approved reports waiting to be issued & sent — ONE count for "Your pending
// tasks" and the coordinator's Home box "Approved — ready to send to the client",
// so both always agree. Only for a person with the issue tick, in their office scope.
function idems_easy_ready_to_send_count() {
    if (!(function_exists('is_master') && is_master()) && !can('idems.finalize')) return 0;
    [$w, $a] = function_exists('scope_clause') ? scope_clause('d.office_id', 'd.sbu') : ['1', []];
    try { return (int)ops_val("SELECT COUNT(*) FROM report_docs d WHERE d.deleted=0 AND $w AND d.status='APPROVED' AND COALESCE(d.finalized,0)=0", $a); }
    catch (Throwable $e) { return 0; }
}

// ============================================================================
//  V67 item 8 — who sends a report back (owner, 10 Dec 2026)
//  "While the report is with the reviewer / approver, only they send it back.
//   Once a client comment is received, the coordinator can send back."
// ============================================================================
// Who the report is waiting with right now — ['who' => name, 'word' => step] —
// or null when it is not waiting with a reviewer / approver (nobody to act, or
// already approved).
function idems_easy_with_reviewer($doc) {
    $st = strtoupper((string)($doc['status'] ?? ''));
    if (!empty($doc['finalized'])) return null;
    if ($st === 'VETTING') return ['who' => 'the technical vetting reviewer', 'word' => 'Vetting'];
    if (!in_array($st, ['SUBMITTED', 'UNDER_REVIEW'], true)) return null;
    $step = function_exists('idems_current_step') ? idems_current_step((int)$doc['id']) : null;
    if (!$step) return null;   // nobody holds it — the coordinator may still send it back
    $flow = function_exists('idems_approval_flow') ? idems_approval_flow($doc) : [];
    return ['who' => (string)(($flow['who'] ?? '') ?: 'the approver'), 'word' => (string)(($flow['word'] ?? '') ?: 'Review')];
}
// The client's comment on the issued revision, when there is one to act on:
// a rejection, or any note they wrote. null otherwise.
function idems_easy_client_comment($doc) {
    if (empty($doc['finalized']) || !function_exists('rcr_current')) return null;
    $c = rcr_current($doc);
    if (!$c) return null;
    if (strtoupper((string)($c['decision'] ?? '')) === 'REJECTED' || trim((string)($c['note'] ?? '')) !== '') return $c;
    return null;
}

// ============================================================================
//  V67 item 10 — printed automatically on the report (owner, 10 Dec 2026):
//  the open hold / witness points and NCRs, the attachments list, the photo
//  count and the distribution. Worked out live on a draft; on an issued report
//  the list frozen at issue is printed, so every later copy is the same.
// ============================================================================
function idems_easy_facts_live($doc, $files = null) {
    $files = $files ?? (function_exists('idems_doc_files') ? idems_doc_files((int)$doc['id']) : []);
    $pts = [];
    foreach (idems_easy_points($doc) as $h) {
        if (strtoupper((string)($h['status'] ?? '')) !== 'OPEN') continue;
        $what = trim((string)(($h['activity'] ?? '') ?: ($h['description'] ?? '')));
        $pts[] = trim(ucfirst(strtolower((string)($h['point_type'] ?? 'Hold'))) . ' point'
            . (trim((string)($h['qap_clause'] ?? '')) !== '' ? ' (clause ' . trim((string)$h['qap_clause']) . ')' : '') . ($what !== '' ? ' — ' . $what : '')
            . (trim((string)($h['irn'] ?? '')) !== '' ? ' · raised in ' . trim((string)$h['irn']) : ''));
    }
    $ncr = [];
    foreach (idems_easy_open_ncrs($doc) as $n)
        $ncr[] = trim((string)($n['ref'] ?? '') . ' — ' . (string)($n['title'] ?? '') . (($n['severity'] ?? '') ? ' (' . ucfirst(strtolower((string)$n['severity'])) . ')' : ''), ' —');
    $att = []; $photos = 0;
    foreach ((array)$files as $f) {
        $k = (string)($f['kind'] ?? '');
        if ($k === 'photo') $photos++;
        elseif ($k === 'file' || $k === 'original') $att[] = (string)($f['file_name'] ?: 'document');
    }
    return ['points' => $pts, 'ncrs' => $ncr, 'files' => $att, 'photos' => $photos];
}
function idems_easy_freeze_facts($docId) {
    $doc = ops_one("SELECT * FROM report_docs WHERE id=?", [(int)$docId]); if (!$doc) return;
    $rec = idems_easy_distribution($doc) ?: [];
    $rec['facts'] = idems_easy_facts_live($doc);
    try { db()->prepare("UPDATE report_docs SET distribution=? WHERE id=?")->execute([json_encode($rec), (int)$docId]); } catch (Throwable $e) {}
}
// What the PDF prints: [heading => [lines]]. Only for a report with an inspection
// table (items / scope), so other report kinds are unchanged; the distribution
// prints on every report that was sent.
function idems_easy_pdf_facts($doc, $fields, $files) {
    $out = [];
    $rec = idems_easy_distribution($doc) ?: [];
    $tabs = idems_easy_tables($fields);
    if ($tabs['items'] || $tabs['scope']) {
        $f = (!empty($doc['finalized']) && isset($rec['facts'])) ? $rec['facts'] : idems_easy_facts_live($doc, $files);
        $open = array_merge((array)($f['points'] ?? []), (array)($f['ncrs'] ?? []));
        $out['Open hold / witness points and NCRs'] = $open ? array_map(fn($i, $t) => ($i + 1) . '. ' . $t, array_keys($open), $open) : ['Nil'];
        $att = (array)($f['files'] ?? []);
        $out['Attachments'] = array_merge($att ? array_map(fn($i, $t) => ($i + 1) . '. ' . $t, array_keys($att), $att) : ['Nil'],
            ['Photographs: ' . (int)($f['photos'] ?? 0)]);
    }
    if (!empty($rec['to'])) $out['Distribution'] = [implode(', ', (array)$rec['to'])];
    return $out;
}

// ============================================================================
//  V67 item 9 — header facts filled in by themselves (owner, 10 Dec 2026):
//  the client's call reference, the date of the last inspection on this order,
//  Interim / Final (from the quantities) and the number of inspection days.
//  Each appears only when it is known. Printed with "Our file No." on the report.
// ============================================================================
function idems_easy_header_facts($doc) {
    $out = [];
    $callId = (int)($doc['call_id'] ?? 0);
    if (!$callId && (int)($doc['job_id'] ?? 0)) $callId = (int)ops_val("SELECT COALESCE(call_id,0) FROM jobs WHERE id=?", [(int)$doc['job_id']]);
    if ($callId) {
        $ref = trim((string)ops_val("SELECT client_call_ref FROM calls WHERE id=?", [$callId]));
        if ($ref !== '') $out['Client call ref.'] = $ref;
    }
    $type = strtoupper((string)($doc['type_code'] ?? ''));
    if (in_array($type, ['RN', 'IRN', 'NCR'], true) || empty($doc['id'])) return $out;
    // The last inspection on the same order (an earlier report, not a draft / sent back).
    $po = trim((string)($doc['po_ref'] ?? ''));
    $args = []; $w = '';
    if ($callId) { $w = "(call_id=? OR job_id IN (SELECT id FROM jobs WHERE call_id=?))"; $args = [$callId, $callId]; }
    elseif ($po !== '' && (int)($doc['client_id'] ?? 0) > 0) { $w = "TRIM(COALESCE(po_ref,''))=? AND client_id=?"; $args = [$po, (int)$doc['client_id']]; }
    if ($w !== '') {
        $args[] = (int)$doc['id'];
        $last = ops_val("SELECT inspection_date FROM report_docs WHERE deleted=0 AND $w AND id<? AND COALESCE(inspection_date,'')<>''
            AND UPPER(COALESCE(type_code,'')) NOT IN ('RN','IRN','NCR') AND COALESCE(status,'') NOT IN ('DRAFT','REJECTED') ORDER BY inspection_date DESC, id DESC LIMIT 1", $args);
        if ($last) $out['Last inspection'] = function_exists('fdate') ? fdate($last) : (string)$last;
    }
    $fields = idems_fields((int)($doc['report_type_id'] ?? 0));
    $comp = idems_easy_po_complete($fields, json_decode((string)($doc['data'] ?? ''), true) ?: []);
    if ($comp !== null) $out['Inspection'] = $comp ? 'Final' : 'Interim';
    $sd = trim((string)($doc['inspection_date'] ?? '')); $ed = trim((string)($doc['inspection_end_date'] ?? ''));
    if ($sd !== '' && $ed !== '' && $ed >= $sd) $out['Inspection days'] = (string)((int)round((strtotime($ed) - strtotime($sd)) / 86400) + 1);
    return $out;
}

// ============================================================================
//  V67 item 11 — the Release Note (owner, 10 Dec 2026)
//  · Completely / Partially released — from the quantities (PO − passed so far).
//  · The inspection report number with its revision and date, filled in.
//  · "Release note shall have one tick to carry forward all the activities from
//     all past reports as per QAP into it. When fetched shall show in IRN.. some
//     companies required completeness to show as per approved QAP."
// ============================================================================
const IDEMS_RN_EXTENT = ['Completely released', 'Partially released'];
// The two Release Note boxes V67 adds — added once, beside the boxes they belong
// to, to the Release Note form (new or already in use). Nothing is moved or removed.
function idems_easy_rn_fields($typeId) {
    $typeId = (int)$typeId; if (!$typeId) return;
    $add = function ($after, $fkey, $label, $ftype, $opts, $before = false) use ($typeId) {
        if (ops_val("SELECT id FROM report_fields WHERE report_type_id=? AND fkey=?", [$typeId, $fkey])) return;
        $ref = ops_one("SELECT section_id, sort_order FROM report_fields WHERE report_type_id=? AND fkey=?", [$typeId, $after]);
        if (!$ref) return;
        $so = (int)$ref['sort_order'] + ($before ? -1 : 1);
        try { db()->prepare("INSERT INTO report_fields (report_type_id,section_id,fkey,label,ftype,options,table_cols,sort_order,col_span) VALUES (?,?,?,?,?,?,'',?,2)")
            ->execute([$typeId, (int)$ref['section_id'], $fkey, $label, $ftype, $opts, $so]); } catch (Throwable $e) {}
    };
    $add('release_statement', 'release_extent', 'Release', 'select', implode("\n", IDEMS_RN_EXTENT), true);
    $add('scope_activities', 'qap_completeness', 'QAP completeness', 'text', '');
}
// "IR-AHM-0042 Rev 1 dated 05 Dec 2026"
function idems_easy_ir_ref($doc) {
    $d = (string)($doc['issue_date'] ?? '') ?: (string)($doc['inspection_date'] ?? '');
    return trim((string)($doc['irn'] ?? '') . ' Rev ' . (int)($doc['rev'] ?? 0) . ($d !== '' ? ' dated ' . (function_exists('fdate') ? fdate($d) : $d) : ''));
}
// Every inspection report on the same order (work order / call, else PO + client),
// current revisions only, oldest first — the source and each stage report.
function idems_easy_order_reports($doc) {
    $callId = (int)($doc['call_id'] ?? 0);
    if (!$callId && (int)($doc['job_id'] ?? 0)) $callId = (int)ops_val("SELECT COALESCE(call_id,0) FROM jobs WHERE id=?", [(int)$doc['job_id']]);
    $po = trim((string)($doc['po_ref'] ?? ''));
    if ($callId) { $w = "(call_id=? OR job_id IN (SELECT id FROM jobs WHERE call_id=?))"; $a = [$callId, $callId]; }
    elseif ($po !== '' && (int)($doc['client_id'] ?? 0) > 0) { $w = "TRIM(COALESCE(po_ref,''))=? AND client_id=?"; $a = [$po, (int)$doc['client_id']]; }
    else return [];
    try {
        return ops_all("SELECT * FROM report_docs WHERE deleted=0 AND $w AND UPPER(COALESCE(type_code,'')) NOT IN ('RN','IRN','NCR')
            AND COALESCE(status,'') NOT IN ('DRAFT','REJECTED','ARCHIVED') AND COALESCE(revised_by_id,0)=0 ORDER BY id", $a);
    } catch (Throwable $e) { return []; }
}
// The approved QAP's activity list for the order, when it is a spreadsheet (read
// without AI). [] when there is none — completeness then counts the reported activities.
function idems_easy_order_qap_rows($doc) {
    $jobs = [];
    $callId = (int)($doc['call_id'] ?? 0);
    if ((int)($doc['job_id'] ?? 0)) $jobs[] = (int)$doc['job_id'];
    if (!$callId && $jobs) $callId = (int)ops_val("SELECT COALESCE(call_id,0) FROM jobs WHERE id=?", [$jobs[0]]);
    if ($callId) foreach (ops_all("SELECT id FROM jobs WHERE call_id=?", [$callId]) as $j) $jobs[] = (int)$j['id'];
    $jobs = array_values(array_unique(array_filter($jobs)));
    if (!$jobs) return [];
    try {
        $q = ops_all("SELECT id, mime, file_name, data FROM job_qaps WHERE job_id IN (" . implode(',', array_fill(0, count($jobs), '?')) . ") ORDER BY id DESC", $jobs);
    } catch (Throwable $e) { return []; }
    foreach ($q as $r) {
        $raw = (string)$r['data'];
        if (($p = strpos($raw, 'base64,')) !== false) $raw = base64_decode(substr($raw, $p + 7)) ?: '';
        $rows = idems_easy_qap_from_sheet((string)($r['mime'] ?? ''), $raw, (string)($r['file_name'] ?? ''));
        if ($rows) return $rows;
    }
    return [];
}
function idems_easy_act_key($clause, $sub, $desc) {
    $n = fn($s) => strtolower(preg_replace('/[^a-z0-9]+/i', '', (string)$s));
    return $n($desc) !== '' ? $n($clause) . '|' . $n($sub) . '|' . $n($desc) : '';
}
// All activities from all past reports of the order, in the Release Note's own
// columns, with the report each was done in; the QAP's not-yet-done activities
// listed too. Returns ['rows' => [...], 'done' => n, 'total' => m, 'basis' => 'qap'|'reports', 'text' => '…'].
function idems_easy_rn_all_activities($rnDoc) {
    $rnFields = idems_fields((int)$rnDoc['report_type_id']);
    $rnT = idems_easy_tables($rnFields)['scope'];
    if (!$rnT) return ['rows' => [], 'done' => 0, 'total' => 0, 'basis' => '', 'text' => ''];
    $evid = null;
    foreach ($rnFields as $f) if (($f['fkey'] ?? '') === $rnT['fkey'])
        foreach ((function_exists('idems_table_col_defs') ? idems_table_col_defs($f) : []) as $ck => $d) if (stripos((string)($d['label'] ?? ''), 'evidence') !== false) { $evid = $ck; break; }
    $acts = [];   // key => ['clause','sub','desc','quantum','type','obs','remarks','dispo','status','state','refs'=>[]]
    foreach (idems_easy_order_reports($rnDoc) as $r) {
        $a = idems_easy_activities(idems_fields((int)$r['report_type_id']), json_decode((string)$r['data'], true) ?: []);
        if (!$a['table']) continue;
        $c = $a['table']['cols'];
        $g = fn($row, $role) => $c[$role] ? trim((string)($row[$c[$role]] ?? '')) : '';
        $ref = (string)$r['irn'] . (($r['inspection_date'] ?? '') ? ' (' . (function_exists('fdate') ? fdate($r['inspection_date']) : $r['inspection_date']) . ')' : '');
        foreach ($a['rows'] as $x) {
            $row = $x['row'];
            $k = idems_easy_act_key($g($row, 'clause'), $g($row, 'sub'), $g($row, 'desc'));
            if ($k === '') continue;
            $prev = $acts[$k]['refs'] ?? [];
            $acts[$k] = ['clause' => $g($row, 'clause'), 'sub' => $g($row, 'sub'), 'desc' => $g($row, 'desc'), 'quantum' => $g($row, 'quantum'),
                         'type' => $g($row, 'type'), 'obs' => $g($row, 'obs'), 'remarks' => $g($row, 'remarks'), 'dispo' => $g($row, 'dispo'),
                         'status' => $g($row, 'status'), 'state' => $x['state'], 'refs' => array_values(array_unique(array_merge($prev, [$ref])))];   // the later report's word stands
        }
    }
    $qap = idems_easy_order_qap_rows($rnDoc);
    $list = [];
    if ($qap) {   // the approved QAP's order; anything not reported yet is "Not done"
        foreach ($qap as $q) {
            $k = idems_easy_act_key($q['clause'], $q['sub_clause'], $q['activity']);
            if ($k !== '' && isset($acts[$k])) { $list[] = $acts[$k]; unset($acts[$k]); continue; }
            $list[] = ['clause' => $q['clause'], 'sub' => $q['sub_clause'], 'desc' => $q['activity'], 'quantum' => $q['quantum'], 'type' => $q['inspection_type'],
                       'obs' => '', 'remarks' => '', 'dispo' => '', 'status' => 'Not done', 'state' => 'pending', 'refs' => []];
        }
    }
    foreach ($acts as $x) $list[] = $x;   // reported activities the QAP sheet does not list
    $rc = $rnT['cols']; $rows = []; $done = 0;
    foreach ($list as $x) {
        $row = [];
        foreach (['clause', 'sub', 'desc', 'quantum', 'type', 'obs', 'remarks', 'dispo', 'status'] as $role)
            if ($rc[$role] && $x[$role] !== '') $row[$rc[$role]] = $x[$role];
        if ($rc['status'] && $x['status'] === '' && $x['state'] === 'done') $row[$rc['status']] = 'Completed';
        $refTxt = implode(', ', $x['refs']);
        if ($refTxt !== '') {
            if ($evid) $row[$evid] = $refTxt;
            elseif ($rc['remarks']) $row[$rc['remarks']] = trim(($row[$rc['remarks']] ?? '') . ' [' . $refTxt . ']');
        }
        if ($x['state'] === 'done') $done++;
        $rows[] = $row;
    }
    $total = count($rows);
    $basis = $qap ? 'qap' : 'reports';
    $text = $total ? ($done . ' of ' . $total . ' ' . ($basis === 'qap' ? 'QAP activities' : 'activities') . ' completed'
        . ($basis === 'qap' ? ' (as per the approved QAP)' : ' (as reported; no QAP spreadsheet on the ' . (function_exists('Tl') ? Tl('job') : 'job') . ')')) : '';
    return ['rows' => $rows, 'done' => $done, 'total' => $total, 'basis' => $basis, 'text' => $text];
}
// Fill the Release Note's activities table with all of them (the tick).
function idems_easy_rn_carry_all($rnDoc, array $data) {
    $res = idems_easy_rn_all_activities($rnDoc);
    $t = idems_easy_tables(idems_fields((int)$rnDoc['report_type_id']))['scope'];
    if (!$t || !$res['rows']) return [$data, $res];
    $data[$t['fkey']] = $res['rows'];
    $data['qap_completeness'] = $res['text'];
    $data['rn_carry_all'] = '1';
    return [$data, $res];
}
