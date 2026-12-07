<?php
// ============================================================================
//  Asset issuance register
//
//  What is given to an engineer — hard stamps, soft stamps, diaries, safety
//  gear, an ID card, a laptop — recorded against the person, acknowledged by
//  them, and tracked until it comes back. On joining a store-keeper issues the
//  kit; the register is what answers "who is holding our second hard stamp"
//  and "what is still out with somebody who has left".
//
//  Deliberately simple and generic (any TPIA, any kit): the list of asset kinds
//  is an editable lookup, acknowledgement is a name + date (+ an optional scan
//  of the signed slip), and return is its own step so nothing is quietly
//  written off.
// ============================================================================

// Default kinds. Editable under the 'asset_type' list; this is only the seed.
const ASSET_TYPES = [
    'HARD_STAMP'  => 'Hard stamp',
    'SOFT_STAMP'  => 'Soft stamp',
    'DIARY'       => 'Diary / logbook',
    'ID_CARD'     => 'ID card',
    'SAFETY_HELMET' => 'Safety helmet',
    'SAFETY_SHOES'  => 'Safety shoes',
    'HARNESS'     => 'Safety harness',
    'HI_VIS'      => 'Hi-vis jacket',
    'PPE_KIT'     => 'PPE kit (other)',
    'UNIFORM'     => 'Uniform',
    'LAPTOP'      => 'Laptop',
    'PHONE_SIM'   => 'Phone / SIM',
    'INSTRUMENT'  => 'Measuring instrument',
    'OTHER'       => 'Other',
];
const ASSET_STATUS = [
    'ISSUED'   => 'Issued',
    'RETURNED' => 'Returned',
    'LOST'     => 'Lost',
    'DAMAGED'  => 'Damaged / written off',
    //  Owner, 7 Dec 2026: a wrong entry is cancelled with a reason — never deleted. The line stays.
    'CANCELLED' => 'Cancelled (entered by mistake)',
];
const ASSET_CONDITIONS = ['NEW' => 'New', 'GOOD' => 'Good', 'USED' => 'Used', 'DAMAGED' => 'Damaged'];

function asset_types()      { return lk_options_or('asset_type', ASSET_TYPES); }
// Gear issued to field engineers is part of Operations: a company that has not
// bought Operations has no engineers to issue it to (owner, test book ONB-041).
function asset_ops_on()     { return !function_exists('licence_enabled') || licence_enabled('operations'); }
//  Owner, 7 Dec 2026 — ticks, not the job title: "See the asset issuance register" and "Issue, acknowledge,
//  return and cancel assets" (given on day one to every coordinator-level role, who had it before).
function asset_can_view()   { return asset_ops_on() && (is_master() || can('assets.view') || can('assets.manage')); }
function asset_can_manage() { return asset_ops_on() && (is_master() || can('assets.manage')); }

function assets_migrate() {
    static $doneAt = -1; if ($doneAt === db_epoch()) return; $doneAt = db_epoch();
    $pk = pk_clause();
    db()->exec("CREATE TABLE IF NOT EXISTS asset_issues (
        id $pk,
        asset_type VARCHAR(30) DEFAULT 'OTHER', asset_name VARCHAR(200) DEFAULT '',
        identifier VARCHAR(120) DEFAULT '', quantity INT DEFAULT 1,
        person_kind VARCHAR(20) DEFAULT 'INSPECTOR', person_id INT,
        issued_on VARCHAR(20) DEFAULT '', issued_by VARCHAR(150) DEFAULT '',
        condition_issued VARCHAR(20) DEFAULT 'GOOD',
        ack_on VARCHAR(20) DEFAULT '', ack_by VARCHAR(150) DEFAULT '', ack_note VARCHAR(400) DEFAULT '',
        ack_file_name VARCHAR(255) DEFAULT '', ack_mime VARCHAR(100) DEFAULT '', ack_file_data LONGTEXT,
        returned_on VARCHAR(20) DEFAULT '', returned_by VARCHAR(150) DEFAULT '',
        condition_returned VARCHAR(20) DEFAULT '', return_note VARCHAR(400) DEFAULT '',
        status VARCHAR(20) DEFAULT 'ISSUED', notes VARCHAR(400) DEFAULT '',
        created_by VARCHAR(150) DEFAULT '', created_at VARCHAR(30) DEFAULT '')");
    if (function_exists('ensure_column')) {
        ensure_column('asset_issues', 'cancelled_on', "VARCHAR(30) DEFAULT ''");
        ensure_column('asset_issues', 'cancelled_by', "VARCHAR(150) DEFAULT ''");
        ensure_column('asset_issues', 'cancel_reason', "VARCHAR(400) DEFAULT ''");
    }
}
//  Cancel a wrong entry (owner, 7 Dec 2026): only an ISSUED line, only with a reason; the line stays,
//  marked Cancelled, with who / when / why, and is written to the History. Returns '' or the refusal.
function asset_cancel($id, $reason) {
    $a = asset_row((int) $id); if (!$a) return 'That asset record was not found.';
    if (($a['status'] ?? '') !== 'ISSUED') return 'Only an asset still shown as issued can be cancelled — this one is already ' . strtolower((string) (ASSET_STATUS[$a['status']] ?? $a['status'])) . '.';
    $reason = mb_substr(trim((string) $reason), 0, 400);
    if (mb_strlen($reason) < 5) return 'Write why it is cancelled (e.g. "entered against the wrong person").';
    $u = function_exists('current_user') ? current_user() : null; $by = $u ? user_name($u) : 'system';
    db()->prepare("UPDATE asset_issues SET status='CANCELLED', cancelled_on=?, cancelled_by=?, cancel_reason=? WHERE id=? AND status='ISSUED'")
        ->execute([date('c'), $by, $reason, (int) $a['id']]);
    if (function_exists('idems_log')) { try { idems_log('asset', (int) $a['id'], 'ASSET_CANCELLED', ['reason' => $reason, 'old' => 'ISSUED', 'new' => 'CANCELLED']); } catch (Throwable $e) {} }
    if (function_exists('act_log')) { try { act_log('', 0, 'NOTE', 'Asset record cancelled — ' . ($a['asset_name'] ?: $a['asset_type']) . ': ' . $reason, ['auto' => 1]); } catch (Throwable $e) {} }
    return '';
}

function asset_missing_table(Throwable $e) {
    $m = $e->getMessage();
    return stripos($m, 'no such table') !== false || stripos($m, "doesn't exist") !== false;
}

// ---- Reads -----------------------------------------------------------------
function asset_row($id) {
    assets_migrate();
    try { return ops_one("SELECT * FROM asset_issues WHERE id=?", [(int)$id]); }
    catch (Throwable $e) { if (asset_missing_table($e)) return null; throw $e; }
}

// Every asset held by (or historically issued to) one person.
function person_assets($personId, $openOnly = false) {
    assets_migrate();
    $w = "person_kind='INSPECTOR' AND person_id=?";
    if ($openOnly) $w .= " AND status='ISSUED'";
    try {
        return ops_all("SELECT * FROM asset_issues WHERE $w ORDER BY (status='ISSUED') DESC, id DESC", [(int)$personId]);
    } catch (Throwable $e) { if (asset_missing_table($e)) return []; throw $e; }
}

// A one-line summary for the person's record card.
function person_assets_summary($personId) {
    $rows = person_assets($personId);
    $out  = 0; $noack = 0;
    foreach ($rows as $r) {
        if ($r['status'] === 'ISSUED') { $out++; if (trim((string)$r['ack_on']) === '') $noack++; }
    }
    return ['total' => count($rows), 'out' => $out, 'noack' => $noack];
}

function asset_counts() {
    assets_migrate();
    try {
        return [
            'out'    => (int)ops_val("SELECT COUNT(*) FROM asset_issues WHERE status='ISSUED'"),
            'noack'  => (int)ops_val("SELECT COUNT(*) FROM asset_issues WHERE status='ISSUED' AND (ack_on='' OR ack_on IS NULL)"),
            'people' => (int)ops_val("SELECT COUNT(DISTINCT person_id) FROM asset_issues WHERE status='ISSUED'"),
            // Still out with somebody who has LEFT — the kit most likely to be
            // lost track of. Gate 5: "has left" is INACTIVE specifically, not
            // merely "not active". A new joiner issued a laptop and an ID card
            // before their first day is not a leaver and must not be chased as one.
            'left'   => (int)ops_val("SELECT COUNT(*) FROM asset_issues a JOIN inspectors i ON i.id=a.person_id
                                      WHERE a.status='ISSUED' AND " . wf_left_sql('i')),
        ];
    } catch (Throwable $e) { if (asset_missing_table($e)) return ['out'=>0,'noack'=>0,'people'=>0,'left'=>0]; throw $e; }
}

// ---- Writes ----------------------------------------------------------------
// Issue one OR SEVERAL assets to a person in one go. The asset-specific fields
// (type / description / serial / qty / condition) may arrive as ARRAYS — one entry
// per asset line — and each line becomes its own tracked asset_issues row, so returns
// and acknowledgement stay per-asset. A blank line (no type) is skipped. The shared
// fields (person, issued-on, acknowledged-by/on, signed slip, notes) apply to all
// lines. A single non-array post still works (backward compatible).
function asset_issue_add($post, $file = null) {
    assets_migrate();
    $personId = (int)($post['person_id'] ?? 0);
    if (!$personId) return 'Choose who the asset is issued to.';

    $types = $post['asset_type'] ?? '';
    $keys  = is_array($types) ? array_keys($types) : [0];   // one pass for the single-field case
    $names = (array)($post['asset_name'] ?? []);
    $idents= (array)($post['identifier'] ?? []);
    $qtys  = (array)($post['quantity'] ?? []);
    $conds = (array)($post['condition_issued'] ?? []);

    // Shared across every line.
    [$fn, $mime, $data] = asset_file_capture($file);
    $issuedOn = (string)($post['issued_on'] ?? date('Y-m-d'));
    $issuedBy = user_name(current_user());
    $ackOn = trim((string)($post['ack_on'] ?? ''));
    $ackBy = trim((string)($post['ack_by'] ?? ''));
    $ackNote = substr(trim((string)($post['ack_note'] ?? '')), 0, 400);
    $notes = substr(trim((string)($post['notes'] ?? '')), 0, 400);

    $ins = db()->prepare("INSERT INTO asset_issues
        (asset_type,asset_name,identifier,quantity,person_kind,person_id,issued_on,issued_by,condition_issued,
         ack_on,ack_by,ack_note,ack_file_name,ack_mime,ack_file_data,status,notes,created_by,created_at)
        VALUES (?,?,?,?, 'INSPECTOR', ?,?,?,?,?,?,?,?,?,?, 'ISSUED', ?,?,?)");

    $n = 0;
    foreach ($keys as $i) {
        $type = is_array($types) ? (string)($types[$i] ?? '') : (string)$types;
        if ($type === '' || !isset(asset_types()[$type])) continue;   // skip a blank / invalid line
        $name = trim((string)(is_array($names) ? ($names[$i] ?? '') : $names));
        if ($name === '') $name = asset_types()[$type];               // fall back to the kind's label
        $ident = trim((string)(is_array($idents) ? ($idents[$i] ?? '') : $idents));
        $qty = max(1, (int)(is_array($qtys) ? ($qtys[$i] ?? 1) : $qtys));
        $cond = is_array($conds) ? (string)($conds[$i] ?? 'GOOD') : (string)$conds;
        if (!isset(ASSET_CONDITIONS[$cond])) $cond = 'GOOD';
        $ins->execute([$type, substr($name, 0, 200), substr($ident, 0, 120), $qty,
                       $personId, $issuedOn, $issuedBy, $cond,
                       $ackOn, $ackBy, $ackNote, $fn, $mime, $data, $notes, $issuedBy, date('c')]);
        $n++;
    }
    if ($n === 0) return 'Add at least one asset — pick its type.';
    return '';
}

function asset_ack($id, $post, $file = null) {
    $a = asset_row($id); if (!$a) return 'That entry no longer exists.';
    $by = trim((string)($post['ack_by'] ?? ''));
    if ($by === '') $by = (string)ops_val("SELECT name FROM inspectors WHERE id=?", [(int)$a['person_id']]);
    [$fn, $mime, $data] = asset_file_capture($file);
    $set = "ack_on=?, ack_by=?, ack_note=?";
    $args = [trim((string)($post['ack_on'] ?? date('Y-m-d'))), $by, substr(trim((string)($post['ack_note'] ?? '')), 0, 400)];
    if ($data !== null) { $set .= ", ack_file_name=?, ack_mime=?, ack_file_data=?"; array_push($args, $fn, $mime, $data); }
    $args[] = (int)$id;
    db()->prepare("UPDATE asset_issues SET $set WHERE id=?")->execute($args);
    return '';
}

function asset_return($id, $post) {
    $a = asset_row($id); if (!$a) return 'That entry no longer exists.';
    $status = in_array($post['status'] ?? '', ['RETURNED', 'LOST', 'DAMAGED'], true) ? $post['status'] : 'RETURNED';
    db()->prepare("UPDATE asset_issues SET status=?, returned_on=?, returned_by=?, condition_returned=?, return_note=? WHERE id=?")
        ->execute([$status, trim((string)($post['returned_on'] ?? date('Y-m-d'))), user_name(current_user()),
                   isset(ASSET_CONDITIONS[$post['condition_returned'] ?? '']) ? $post['condition_returned'] : '',
                   substr(trim((string)($post['return_note'] ?? '')), 0, 400), (int)$id]);
    return '';
}

// Shared file capture (signed slip). Returns [name, mime, base64|null].
function asset_file_capture($file) {
    if (!$file || ($file['tmp_name'] ?? '') === '' || !is_uploaded_file($file['tmp_name'])) return ['', '', null];
    $bytes = (string)file_get_contents($file['tmp_name']);
    if ($bytes === '') return ['', '', null];
    if (function_exists('upload_reject_reason') && upload_reject_reason($bytes, $file['name'] ?? '', $file['type'] ?? '') !== '')
        return ['', '', null];
    return [substr((string)($file['name'] ?? 'slip'), 0, 255), (string)($file['type'] ?? ''), base64_encode($bytes)];
}

// ---- Screens ---------------------------------------------------------------
function ops_assets($route, $method) {
    ops_require(asset_can_view(), 'The asset register is for coordinators and managers.');
    assets_migrate();

    if ($route === 'asset-file') {
        $a = asset_row((int)($_GET['id'] ?? 0));
        if (!$a || empty($a['ack_file_data'])) { http_response_code(404); view('notfound'); return true; }
        send_uploaded_file(base64_decode((string)$a['ack_file_data']), $a['ack_file_name'] ?: 'slip', $a['ack_mime'] ?: 'application/octet-stream');
        return true;
    }

    if ($route === 'asset-issue-new' && $method === 'POST') {
        ops_require(asset_can_manage(), 'You cannot issue assets.');
        $err = asset_issue_add($_POST, $_FILES['ack_file'] ?? null);
        flash($err !== '' ? $err : 'Assets issued and recorded.', $err !== '' ? 'error' : 'success');
        redirect('/asset-register' . (!empty($_POST['person_id']) ? '?person=' . (int)$_POST['person_id'] : ''));
    }
    if ($route === 'asset-ack' && $method === 'POST') {
        ops_require(asset_can_manage(), 'You cannot record acknowledgements.');
        $err = asset_ack((int)($_POST['id'] ?? 0), $_POST, $_FILES['ack_file'] ?? null);
        flash($err !== '' ? $err : 'Acknowledgement recorded.', $err !== '' ? 'error' : 'success');
        redirect('/asset-register' . (!empty($_POST['person']) ? '?person=' . (int)$_POST['person'] : ''));
    }
    if ($route === 'asset-return' && $method === 'POST') {
        ops_require(asset_can_manage(), 'You cannot record returns.');
        $err = asset_return((int)($_POST['id'] ?? 0), $_POST);
        flash($err !== '' ? $err : 'Return recorded.', $err !== '' ? 'error' : 'success');
        redirect('/asset-register' . (!empty($_POST['person']) ? '?person=' . (int)$_POST['person'] : ''));
    }
    //  Owner, 7 Dec 2026 — nothing is deleted: the old hidden delete is gone; a wrong entry is cancelled
    //  with a reason and stays in the register.
    if ($route === 'asset-issue-cancel' && $method === 'POST') {
        ops_require(asset_can_manage(), 'Cancelling an asset record needs the "Issue, acknowledge, return and cancel assets" tick.');
        $err = asset_cancel((int)($_POST['id'] ?? 0), (string)($_POST['reason'] ?? ''));
        flash($err !== '' ? $err : 'Asset record cancelled — it stays in the register, marked Cancelled, with your reason.', $err !== '' ? 'error' : 'success');
        redirect('/asset-register' . (!empty($_POST['person']) ? '?person=' . (int)$_POST['person'] : ''));
    }

    // The register.
    $fPerson = (int)($_GET['person'] ?? 0);
    $fType   = (string)($_GET['type'] ?? '');
    $fStatus = (string)($_GET['status'] ?? '');
    $fLeft   = ($_GET['left'] ?? '') === '1';   // still out with someone who has left
    $q       = trim((string)($_GET['q'] ?? ''));
    $w = ['1=1']; $args = [];
    if ($fPerson) { $w[] = 'a.person_id=?'; $args[] = $fPerson; }
    if ($fType !== '' && isset(asset_types()[$fType])) { $w[] = 'a.asset_type=?'; $args[] = $fType; }
    if ($fStatus !== '' && isset(ASSET_STATUS[$fStatus])) { $w[] = 'a.status=?'; $args[] = $fStatus; }
    //  Gate 5 — a leaver is INACTIVE, not simply "not active" (see wf_left_sql).
    if ($fLeft) { $w[] = "a.status='ISSUED' AND " . wf_left_sql('i'); }
    if ($q !== '') { $w[] = '(a.asset_name LIKE ? OR a.identifier LIKE ? OR i.name LIKE ?)'; array_push($args, "%$q%", "%$q%", "%$q%"); }
    $rows = [];
    try {
        $rows = ops_all("SELECT a.*, i.name person_name, i.emp_code, COALESCE(i.status,'ACTIVE') person_status
                         FROM asset_issues a LEFT JOIN inspectors i ON i.id=a.person_id
                         WHERE " . implode(' AND ', $w) . " ORDER BY (a.status='ISSUED') DESC, a.id DESC", $args);
    } catch (Throwable $e) { if (!asset_missing_table($e)) throw $e; }

    view('ops/asset_register', [
        'rows' => $rows, 'counts' => asset_counts(),
        'people' => ops_all("SELECT id, name, emp_code FROM inspectors WHERE status='ACTIVE' ORDER BY name"),
        'types' => asset_types(), 'statuses' => ASSET_STATUS, 'conditions' => ASSET_CONDITIONS,
        'fPerson' => $fPerson, 'fType' => $fType, 'fStatus' => $fStatus, 'fLeft' => $fLeft, 'q' => $q,
        'canManage' => asset_can_manage(),
    ]);
    return true;
}
