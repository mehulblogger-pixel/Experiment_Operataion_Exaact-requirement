<?php
// ============================================================================
//  CLIENT PORTAL REQUEST — a new vendor, and the documents (owner, 8 Dec 2026)
//
//    "If they want to add new vendor then form with vendor names, address, contact
//     details, location, product to inspect, with availability to upload the
//     required multiple documents shall be possible."
//  Answers (8 Dec 2026): the coordinator checks a new vendor before it enters the
//  vendor master — and the client's entry is validated with the SAME checks staff
//  use, "as it will share the same database"; documents on every request; the
//  upload limit as for QAP documents, photos compressed.
//
//  REUSE GATE (CLAUDE.md):
//    · the address boxes          = addr_fields_html() / addr_from_post() (lib/address.php)
//                                   — the city list from Masters, the state list, PIN
//    · GSTIN check                = commercial_gstin_problem() (format + check digit)
//    · duplicate check            = normalize_name() and find_duplicate_partner() — the
//                                   staff matcher; the client is told only about THEIR
//                                   OWN vendors (another client's vendor is never named)
//    · adding to the vendor master = the ONE full form, Directory → New (/partner-new),
//                                   opened pre-filled; its own GSTIN / PAN / name checks
//                                   run on save. Nothing is written to business_partners
//                                   here.
//    · location                   = geo_extract() — a map link or "lat, lon"
//    · upload rules               = the app-wide gate (lib/security.php: banned types, real
//                                   kind, the upload size setting) + idems_compress_image()
//    · documents follow the call  = call_new_link_origin() (lib/ops.php)
//  NEW: portal_requests.nv_* (the proposed vendor, its match, what the coordinator did)
//  and portal_request_files (the documents). No other record holds either.
// ============================================================================

const PREQ_NV_STATUS = ['PENDING' => 'New vendor — waiting for our coordinator', 'ADDED' => 'Added to the vendor master', 'LINKED' => 'Linked to a vendor we already have'];
//  What a client may attach: documents, drawings, sheets and photos. The app-wide upload
//  gate still checks every file's real contents.
const PREQ_FILE_EXT = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'heic', 'gif', 'tif', 'tiff', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt', 'dwg', 'dxf'];
const PREQ_MAX_FILES = 20;

function preq_migrate() {
    static $doneAt = -1; $ep = function_exists('db_epoch') ? db_epoch() : 0; if ($doneAt === $ep) return; $doneAt = $ep;
    $pk = function_exists('pk_clause') ? pk_clause() : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    try {
        if (function_exists('ensure_column')) {
            ensure_column('portal_requests', 'nv_json', 'TEXT');
            ensure_column('portal_requests', 'nv_status', "VARCHAR(12) DEFAULT ''");
            ensure_column('portal_requests', 'nv_match_id', 'INT NULL');
            ensure_column('portal_requests', 'nv_match_by', "VARCHAR(20) DEFAULT ''");
            ensure_column('portal_requests', 'nv_partner_id', 'INT NULL');
            ensure_column('portal_requests', 'sched_sig', 'TEXT');   // what the client was last told, per job
        }
        db()->exec("CREATE TABLE IF NOT EXISTS portal_request_files (
            id $pk, request_id INT NOT NULL, call_id INT NULL, file_name VARCHAR(255) DEFAULT '', mime VARCHAR(100) DEFAULT '',
            size_bytes INT DEFAULT 0, original_bytes INT DEFAULT 0, sha1 VARCHAR(40) DEFAULT '', data LONGTEXT,
            uploaded_by VARCHAR(150) DEFAULT '', uploaded_at VARCHAR(30) DEFAULT '')");
    } catch (Throwable $e) { /* never break a page load */ }
}

// ---- The new vendor, as the client typed it ---------------------------------------
//  Returns [error, data]. data: name, gstin, the address keys, contact_name, mobile, email,
//  lat, lon. Every rule is the one staff meet on the Directory form.
function preq_new_vendor_from_post(array $post) {
    $t = fn($k, $n = 200) => mb_substr(trim(preg_replace('/\s+/', ' ', (string)($post[$k] ?? ''))), 0, $n);
    $d = ['name' => $t('nv_name', 200)];
    if ($d['name'] === '') return ['Type the new ' . Tl('vendor') . '’s name.', null];
    $g = function_exists('clean_gstin') ? clean_gstin((string)($post['nv_gstin'] ?? '')) : strtoupper(trim((string)($post['nv_gstin'] ?? '')));
    if ($g !== '' && function_exists('commercial_gstin_problem') && ($why = commercial_gstin_problem($g)) !== '') return [$why, null];
    $d['gstin'] = $g;
    $a = function_exists('addr_from_post') ? addr_from_post($post) : ['line1' => $t('line1', 255), 'city' => $t('city', 120), 'state' => $t('state', 60), 'pincode' => $t('pincode', 15)];
    if (trim((string)($a['line1'] ?? '')) === '') return ['Type the ' . Tl('vendor') . '’s street address (Street 1).', null];
    if (trim((string)($a['city'] ?? '')) === '') return ['Pick the city of the ' . Tl('vendor') . ' (or “+ Add your city”).', null];
    $pin = preg_replace('/\s+/', '', (string)($a['pincode'] ?? ''));
    if ($pin !== '' && !preg_match('/^[1-9][0-9]{5}$/', $pin)) return ['A PIN code is 6 digits, like 390010.', null];
    $a['pincode'] = $pin;
    $d += $a;
    $d['contact_name'] = $t('nv_contact', 150);
    if ($d['contact_name'] === '') return ['Type the name of the person to speak to at the ' . Tl('vendor') . '.', null];
    $mob = preg_replace('/\D+/', '', (string)($post['nv_mobile'] ?? ''));
    if (strlen($mob) > 10 && (substr($mob, 0, 2) === '91' || $mob[0] === '0')) $mob = substr($mob, -10);
    if ($mob !== '' && !preg_match('/^[6-9][0-9]{9}$/', $mob)) return ['A mobile number is 10 digits, starting 6, 7, 8 or 9.', null];
    $mail = strtolower($t('nv_email', 200));
    if ($mail !== '' && !filter_var($mail, FILTER_VALIDATE_EMAIL)) return ['That e-mail address does not look right.', null];
    if ($mob === '' && $mail === '') return ['Give the contact’s mobile or e-mail — one is enough.', null];
    $d['mobile'] = $mob; $d['email'] = $mail;
    $d['lat'] = null; $d['lon'] = null;
    $loc = trim((string)($post['nv_location'] ?? ''));
    $la = trim((string)($post['nv_lat'] ?? '')); $lo = trim((string)($post['nv_lon'] ?? ''));
    if ($la !== '' && $lo !== '' && is_numeric($la) && is_numeric($lo)) { $loc = $la . ',' . $lo; }
    if ($loc !== '') {
        //  The staff reader: "lat, lon", a full Google / OpenStreetMap link, or a Google short
        //  link (followed only to Google's own map hosts — geo_resolve_url's allowlist).
        $g2 = function_exists('geo_extract_deep') ? geo_extract_deep($loc) : (function_exists('geo_extract') ? geo_extract($loc) : null);
        if (!is_array($g2) || count($g2) < 2) return ['The location could not be read. Paste a Google Maps link, or “latitude, longitude”, or leave it empty.', null];
        $d['lat'] = round((float)$g2[0], 7); $d['lon'] = round((float)$g2[1], 7);
    }
    return ['', $d];
}

//  The client's OWN vendor this is — by GSTIN, or by the name compared the way staff
//  compare names (without Pvt Ltd / Ltd / punctuation). Returns that vendor's name, or ''.
function preq_own_vendor_dup(array $d) {
    $ids = function_exists('portal_req_vendor_ids') ? portal_req_vendor_ids() : [];
    if (!$ids) return '';
    $norm = function_exists('normalize_name') ? normalize_name($d['name']) : strtolower($d['name']);
    $rows = ops_all("SELECT id, legal_name, display_name, gstin FROM business_partners WHERE id IN (" . implode(',', array_map('intval', $ids)) . ")") ?: [];
    foreach ($rows as $r) {
        $nm = trim((string)($r['display_name'] ?: $r['legal_name']));
        if ($d['gstin'] !== '' && strtoupper((string)$r['gstin']) === $d['gstin']) return $nm;
        foreach ([$r['legal_name'], $r['display_name']] as $n)
            if ($norm !== '' && trim((string)$n) !== '' && (function_exists('normalize_name') ? normalize_name($n) : strtolower($n)) === $norm) return $nm;
    }
    return '';
}

//  Anyone in the whole register this may be — for the coordinator only. [id, by] or [0, ''].
function preq_master_match(array $d) {
    if (!function_exists('find_duplicate_partner')) return [0, ''];
    $hit = find_duplicate_partner($d['name'], $d['gstin'], '', '', 0);
    if (!$hit || empty($hit['row']['id'])) return [0, ''];
    return [(int)$hit['row']['id'], (string)($hit['by'] ?? ($hit['field'] ?? 'name'))];
}

function preq_nv(array $r) {
    $j = trim((string)($r['nv_json'] ?? ''));
    $d = $j !== '' ? json_decode($j, true) : null;
    return is_array($d) ? $d : null;
}

// ---- Documents ---------------------------------------------------------------------
//  The files posted as docs[] — checked, photos compressed. Returns [error, list]; nothing
//  is stored here, so a refused request leaves no orphan file.
function preq_files_from_upload($f) {
    if (!is_array($f) || !isset($f['name'])) return ['', []];
    $names = (array)$f['name']; $tmps = (array)($f['tmp_name'] ?? []); $types = (array)($f['type'] ?? []); $errs = (array)($f['error'] ?? []);
    $max = (function_exists('upload_effective_max_mb') ? upload_effective_max_mb() : 12) * 1024 * 1024;
    $out = [];
    foreach ($names as $i => $nm) {
        $nm = trim((string)$nm);
        if ($nm === '' && (int)($errs[$i] ?? 4) === 4) continue;           // an empty slot
        if (function_exists('upload_error_reason')) {
            $why = upload_error_reason(['name' => $nm, 'error' => (int)($errs[$i] ?? 0), 'tmp_name' => $tmps[$i] ?? '']);
            if ($why !== '') return [$why, []];
        }
        $ext = strtolower(pathinfo($nm, PATHINFO_EXTENSION));
        if (!in_array($ext, PREQ_FILE_EXT, true)) return ['“' . $nm . '” is not a document type we accept. Send PDF, photos, Word, Excel, text or drawings (DWG / DXF).', []];
        $bytes = @file_get_contents((string)($tmps[$i] ?? ''));
        if ($bytes === false || $bytes === '') return ['“' . $nm . '” could not be read — please choose it again.', []];
        if (strlen($bytes) > $max) return ['“' . $nm . '” is larger than the ' . (int)($max / 1048576) . ' MB limit.', []];
        if (function_exists('upload_reject_reason') && ($why = upload_reject_reason($bytes, $nm, (string)($types[$i] ?? ''))) !== '') return [$why, []];
        $mime = (string)($types[$i] ?? '') ?: 'application/octet-stream';
        $orig = strlen($bytes);
        if (strpos($mime, 'image/') === 0 && function_exists('idems_compress_image')) {
            [$small, $m2] = idems_compress_image($bytes, $mime, 2400, 82);
            if ($small !== '' && strlen($small) < $orig) { $bytes = $small; $mime = $m2 ?: $mime; }
        }
        $out[] = ['name' => mb_substr($nm, 0, 255), 'mime' => $mime, 'bytes' => $bytes, 'orig' => $orig];
        if (count($out) > PREQ_MAX_FILES) return ['At most ' . PREQ_MAX_FILES . ' documents on one request.', []];
    }
    return ['', $out];
}
function preq_files_save($reqId, array $list, $by) {
    preq_migrate();
    $ins = db()->prepare("INSERT INTO portal_request_files (request_id,file_name,mime,size_bytes,original_bytes,sha1,data,uploaded_by,uploaded_at) VALUES (?,?,?,?,?,?,?,?,?)");
    foreach ($list as $x) $ins->execute([(int)$reqId, $x['name'], $x['mime'], strlen($x['bytes']), (int)$x['orig'], sha1($x['bytes']),
                                          base64_encode($x['bytes']), mb_substr((string)$by, 0, 150), date('c')]);
    return count($list);
}
function preq_files($reqId) {
    preq_migrate();
    try { return ops_all("SELECT id, request_id, call_id, file_name, mime, size_bytes, original_bytes, uploaded_by, uploaded_at FROM portal_request_files WHERE request_id=? ORDER BY id", [(int)$reqId]) ?: []; }
    catch (Throwable $e) { return []; }
}
function preq_files_for_call($callId) {
    preq_migrate();
    try { return ops_all("SELECT id, request_id, call_id, file_name, mime, size_bytes, original_bytes, uploaded_by, uploaded_at FROM portal_request_files WHERE call_id=? ORDER BY id", [(int)$callId]) ?: []; }
    catch (Throwable $e) { return []; }
}
function preq_size_text($n) { $n = (int)$n; return $n >= 1048576 ? round($n / 1048576, 1) . ' MB' : max(1, (int)round($n / 1024)) . ' KB'; }

//  When the call raised from a request is saved: its documents go with it.
function preq_files_to_call($reqId, $callId) {
    preq_migrate();
    try { db()->prepare("UPDATE portal_request_files SET call_id=? WHERE request_id=? AND call_id IS NULL")->execute([(int)$callId, (int)$reqId]); } catch (Throwable $e) {}
}

// ---- The coordinator's side ---------------------------------------------------------
//  "Add to vendor master": the values the Directory → New form opens with (its 'old').
function preq_partner_form_old(array $r) {
    $d = preq_nv($r); if (!$d) return [];
    $old = ['legal_name' => $d['name'], 'is_vendor' => 1, 'gstin' => $d['gstin'] ?? '', 'state' => $d['state'] ?? '',
            'contact_name' => $d['contact_name'] ?? '', 'contact_mobile' => $d['mobile'] ?? '', 'contact_email' => $d['email'] ?? '',
            'from_request' => (int)$r['id']];
    if (($d['lat'] ?? null) !== null) { $old['site_lat'] = $d['lat']; $old['site_lon'] = $d['lon']; }
    return $old;
}
//  After that form saved the vendor: the address the client gave is added (the same columns
//  the Addresses tab writes), the request points at the new vendor, and History says so.
function preq_vendor_created($partnerId, $reqId) {
    $r = function_exists('portal_staff_request') ? portal_staff_request((int)$reqId) : null;
    if (!$r || ($r['nv_status'] ?? '') !== 'PENDING') return '';
    $d = preq_nv($r); if (!$d) return '';
    try {
        if (function_exists('addr_migrate')) addr_migrate();
        $cols = ['partner_id', 'address_type', 'label', 'country', 'is_primary']; $vals = [(int)$partnerId, 'SITE', 'Works', 'India', 1];
        foreach ((function_exists('addr_field_keys') ? addr_field_keys() : ['line1', 'city', 'state', 'pincode']) as $k)
            if (array_key_exists($k, $d)) { $cols[] = $k; $vals[] = (string)$d[$k]; }
        $have = function_exists('existing_columns_only') ? existing_columns_only('partner_addresses', $cols) : $cols;
        $keep = array_flip($have); $c2 = []; $v2 = [];
        foreach ($cols as $i => $c) if (isset($keep[$c])) { $c2[] = $c; $v2[] = $vals[$i]; }
        db()->prepare("INSERT INTO partner_addresses (" . implode(',', $c2) . ") VALUES (" . implode(',', array_fill(0, count($c2), '?')) . ")")->execute($v2);
        $aid = (int)db()->lastInsertId();
        if (($d['lat'] ?? null) !== null && $aid) {
            try { db()->prepare("UPDATE partner_addresses SET site_lat=?, site_lon=? WHERE id=?")->execute([$d['lat'], $d['lon'], $aid]); } catch (Throwable $e) {}
        }
        db()->prepare("UPDATE portal_requests SET nv_status='ADDED', nv_partner_id=?, vendor_id=?, site_address_id=? WHERE id=?")->execute([(int)$partnerId, (int)$partnerId, $aid ?: null, (int)$reqId]);
    } catch (Throwable $e) { return ''; }
    if (function_exists('idems_log')) { try { idems_log('partner', (int)$partnerId, 'FROM_PORTAL', ['reason' => 'new vendor proposed by the client on portal request #' . (int)$reqId]); } catch (Throwable $e) {} }
    return (string)$d['name'];
}
//  "Use the vendor we already have": the request points at it; nothing new is created.
function preq_vendor_link($reqId, $partnerId) {
    $r = function_exists('portal_staff_request') ? portal_staff_request((int)$reqId) : null;
    if (!$r) return 'That request is not one of your offices’ clients’.';
    if (($r['nv_status'] ?? '') !== 'PENDING') return 'This request has no new ' . Tl('vendor') . ' waiting.';
    $p = ops_one("SELECT id, is_vendor, COALESCE(NULLIF(display_name,''), legal_name) nm FROM business_partners WHERE id=?", [(int)$partnerId]);
    if (!$p) return 'That ' . Tl('vendor') . ' no longer exists.';
    if (empty($p['is_vendor'])) return $p['nm'] . ' is not marked as a ' . Tl('vendor') . '. Open it and tick the ' . Tl('vendor') . ' role first.';
    db()->prepare("UPDATE portal_requests SET nv_status='LINKED', nv_partner_id=?, vendor_id=? WHERE id=?")->execute([(int)$partnerId, (int)$partnerId, (int)$reqId]);
    return '';
}
//  May this staff member add a vendor? The same door the Directory form has.
function preq_staff_can_add_vendor() { return function_exists('partner_can_add') && partner_can_add(); }


// ---- A product the client typed (owner, 8 Dec 2026, N-59: "Coordinator adds it, 1 click") ----
//  Who: the same people who may add a product from the call form ("+ Add new" beside Product) —
//  those who raise calls (the "Raise an inspection call" tick). Only for a request of their offices.
function preq_can_add_product() { return (function_exists('is_master') && is_master()) || (function_exists('can') && can('ops.call.create')); }
function preq_product_add($reqId, $groupCode, $label) {
    $r = function_exists('portal_staff_request') ? portal_staff_request((int)$reqId) : null;
    if (!$r) return [false, 'That request is not one of your offices’ clients’.'];
    if (!preq_can_add_product()) return [false, 'Adding to the product list needs the right to raise inspection calls.'];
    $label = trim(preg_replace('/\s+/', ' ', (string)$label));
    if ($label === '') return [false, 'Type the product name.'];
    $pt = function_exists('lk_type') ? lk_type('product') : null; $it = function_exists('lk_type') ? lk_type('product_item') : null;
    if (!$pt || !$it) return [false, 'The product list is not set up yet — open Masters → Product to inspect once.'];
    $g = ops_one("SELECT id, code, label FROM lookup_values WHERE type_id=? AND parent_value_id IS NULL AND (code=? OR id=?)", [(int)$pt['id'], (string)$groupCode, (int)$groupCode]);
    if (!$g) return [false, 'Pick the group it belongs to.'];
    $have = ops_val("SELECT id FROM lookup_values WHERE type_id=? AND parent_value_id=? AND LOWER(label)=?", [(int)$it['id'], (int)$g['id'], mb_strtolower($label)]);
    $id = $have ? (int)$have : (int)lk_add_value((int)$it['id'], (int)$g['id'], '', mb_substr($label, 0, 200), 99);
    db()->prepare("UPDATE portal_requests SET product_item_id=? WHERE id=?")->execute([$id, (int)$reqId]);
    if (function_exists('act_log')) { try { act_log('LOOKUP', $id, 'SYSTEM', 'Product to inspect "' . $label . '" added under ' . $g['label'] . ' from client portal request #' . (int)$reqId); } catch (Throwable $e) {} }
    return [true, $have ? '“' . $label . '” was already in the list under ' . $g['label'] . ' — the request now uses it.' : '“' . $label . '” added to the list under ' . $g['label'] . '; the request uses it and the client can pick it next time.'];
}

// ---- The client is told when their request is scheduled (owner, 8 Dec 2026, N-63) ----
//  "When scheduled it must automatically send email to client email" — answer: who, when, call no.
//  Sent for a call raised from a portal request, to the portal user who asked and the client's
//  primary contact, at allocation and again only when the date(s) or the engineer change.
function preq_tell_client_scheduled($jobId) {
    $j = function_exists('job_email_context') ? job_email_context((int)$jobId) : null;
    if (!$j || !(int)($j['inspector_id'] ?? 0) || !(int)($j['call_id'] ?? 0)) return '';
    preq_migrate();
    try { $r = ops_one("SELECT * FROM portal_requests WHERE call_id=? ORDER BY id LIMIT 1", [(int)$j['call_id']]); } catch (Throwable $e) { $r = null; }
    if (!$r) return '';
    $from = (string)($j['inspection_start_date'] ?: $j['scheduled_date']); $to = (string)($j['inspection_end_date'] ?: $from);
    $sig = sha1($j['inspector_id'] . '|' . $from . '|' . $to);
    $sent = json_decode((string)($r['sched_sig'] ?? ''), true) ?: [];
    if (($sent[(string)$jobId] ?? '') === $sig) return '';                       // nothing changed since the last e-mail
    $addr = [];
    $cu = (int)($r['client_user_id'] ?? 0) ? ops_one("SELECT email, name FROM client_users WHERE id=? AND is_active=1", [(int)$r['client_user_id']]) : null;
    if ($cu && filter_var($cu['email'], FILTER_VALIDATE_EMAIL)) $addr[] = strtolower($cu['email']);
    $call = ops_one("SELECT client_id, vendor_id FROM calls WHERE id=?", [(int)$j['call_id']]);
    $pc = ($call && function_exists('partner_primary_contact')) ? partner_primary_contact((int)$call['client_id']) : null;
    if ($pc && filter_var((string)($pc['email'] ?? ''), FILTER_VALIDATE_EMAIL)) $addr[] = strtolower($pc['email']);
    $addr = array_values(array_unique($addr));
    if (!$addr || !function_exists('ops_mail')) return '';
    $va = ($call && function_exists('partner_primary_address')) ? partner_primary_address((int)$call['vendor_id']) : null;
    $site = trim((string)($j['vendor_name'] ?? '') . ($va && function_exists('addr_text') ? ' — ' . addr_text($va) : ''));
    $when = function_exists('fdate') ? fdate($from) . ($to !== $from ? ' to ' . fdate($to) : '') : $from . ($to !== $from ? ' to ' . $to : '');
    $first = !$sent;
    $body = 'Hello ' . ((string)($cu['name'] ?? '') ?: 'there') . ",\n\n"
          . ($first ? 'Your inspection request has been scheduled.' : 'The schedule of your inspection has changed.') . "\n\n"
          . ucfirst(Tl('call')) . ': ' . $j['call_code'] . "\n"
          . 'Date(s): ' . $when . "\n"
          . ucfirst(Tl('engineer')) . ': ' . $j['inspector_name'] . "\n"
          . ($site !== '' ? 'Where: ' . $site . "\n" : '')
          . "\nYou can follow it, see when the engineer arrives and download the report in the portal: "
          . (function_exists('portal_base_url') ? portal_base_url() : '') . "/portal/calls\n\n" . (function_exists('app_name') ? app_name() : '');
    try { ops_mail(implode(',', $addr), ($first ? 'Scheduled: ' : 'Schedule changed: ') . $j['call_code'] . ' — ' . $when, $body, '', 'portal_schedule'); } catch (Throwable $e) { return ''; }
    $sent[(string)$jobId] = $sig;
    try { db()->prepare("UPDATE portal_requests SET sched_sig=? WHERE id=?")->execute([json_encode($sent), (int)$r['id']]); } catch (Throwable $e) {}
    if (function_exists('idems_log')) { try { idems_log('call', (int)$j['call_id'], 'CLIENT_TOLD_SCHEDULE', ['reason' => implode(', ', $addr) . ' · ' . $when . ' · ' . $j['inspector_name']]); } catch (Throwable $e) {} }
    return implode(', ', $addr);
}
//  Routes: portal-request-vendor (POST, link to existing) · portal-request-file (GET, staff).
function ops_portal_request_extra($route, $method) {
    if ($route === 'portal-request-vendor') {
        if ($method !== 'POST') redirect('/portal-users');
        if (!preq_staff_can_add_vendor()) { flash('You do not have permission to add or link ' . Tlp('vendor') . '.', 'error'); redirect('/portal-users#requests'); }
        $why = preq_vendor_link((int)($_POST['id'] ?? 0), (int)($_POST['partner_id'] ?? 0));
        flash($why !== '' ? $why : 'Linked — the request now uses the ' . Tl('vendor') . ' already on our register. Nothing new was created.', $why !== '' ? 'error' : 'success');
        redirect('/portal-users#requests');
    }
    if ($route === 'portal-request-product') {
        if ($method !== 'POST') redirect('/portal-users');
        [$ok, $msg] = preq_product_add((int)($_POST['id'] ?? 0), (string)($_POST['group'] ?? ''), (string)($_POST['label'] ?? ''));
        flash($msg, $ok ? 'success' : 'error');
        redirect('/portal-users#requests');
    }
    if ($route === 'portal-request-file') {
        preq_migrate();
        $f = ops_one("SELECT * FROM portal_request_files WHERE id=?", [(int)($_GET['id'] ?? 0)]);
        $ok = false;
        if ($f) {
            //  The office rule of the request (portal_staff_request), or — once it is a call —
            //  whoever may open that call.
            if (function_exists('portal_staff_request') && portal_staff_request((int)$f['request_id'])) $ok = true;
            elseif ((int)$f['call_id'] && function_exists('can') && can('mod.calls.view')) {
                $c = ops_one("SELECT * FROM calls WHERE id=?", [(int)$f['call_id']]);
                $ok = $c && (!function_exists('call_view_scope_allows') || call_view_scope_allows($c));
            }
        }
        if (!$ok) { http_response_code(404); echo 'Not found.'; exit; }
        $bytes = base64_decode((string)$f['data']);
        if (function_exists('send_uploaded_file')) { send_uploaded_file($bytes, (string)$f['file_name'], (string)$f['mime']); exit; }
        header('Content-Type: application/octet-stream'); header('Content-Disposition: attachment; filename="' . rawurlencode((string)$f['file_name']) . '"'); echo $bytes; exit;
    }
    return false;
}
