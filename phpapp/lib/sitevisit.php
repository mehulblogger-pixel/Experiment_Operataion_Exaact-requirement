<?php
// ============================================================================
//  MARKETING SITE VISITS — owner, 7 Dec 2026: "If anybody goes to site for marketing can we have
//  their visit record with all the details that are required for management to see — whom they
//  meet, date, time, contact details and so on."
//
//  Reuse first (CLAUDE.md, Reuse Gate):
//   · the visit is written on the ONE customer timeline (activities, kind VISIT) through act_log(),
//     exactly as the Sales "Log a conversation" form already writes a "Site visit";
//   · the person met joins the customer's contacts (partner_contacts) — the same list the
//     customer page shows — when they are not on it yet;
//   · a new company can become a lead through the quick-lead save (sx_lead_save);
//   · the location stamp is the phone's own position, as the site check-in already takes it.
//  What did not exist and is added here: one row per visit holding what a timeline line cannot
//  (designation, phone, e-mail, arrival / leaving time, place, purpose, location, visiting card)
//  and the register management reads. No new permission: logging is for whoever may log Sales
//  conversations; the whole register follows the "Sales reports" view tick, branch-scoped;
//  everybody always sees their own visits. Purposes are a dropdown list (Masters), not code.
// ============================================================================

const SV_PURPOSES_DEFAULT = [   // example starting list — edited under Masters → Dropdown lists ("visit_purpose")
    'NEW_BUSINESS' => 'New business',
    'FOLLOW_UP'    => 'Follow-up of a quotation / enquiry',
    'RELATIONSHIP' => 'Relationship / courtesy visit',
    'PAYMENT'      => 'Payment collection',
    'COMPLAINT'    => 'Complaint or feedback',
    'PRESENTATION' => 'Presentation / demonstration',
];
const SV_CARD_MAX_BYTES = 3145728;   // a visiting-card photo is kept small (3 MB)

function sv_migrate() {
    static $done = null;
    $ep = function_exists('db_epoch') ? db_epoch() : 0;
    if ($done === $ep) return;
    $pk = function_exists('pk_clause') ? pk_clause() : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    db()->exec("CREATE TABLE IF NOT EXISTS sales_visits (
        id $pk, activity_id INT NULL, user_id INT NULL, partner_id INT NULL, lead_id INT NULL, deal_id INT NULL,
        company_name VARCHAR(200) DEFAULT '', office_id INT NULL,
        visit_date VARCHAR(10) DEFAULT '', time_in VARCHAR(5) DEFAULT '', time_out VARCHAR(5) DEFAULT '',
        place VARCHAR(300) DEFAULT '', purpose VARCHAR(40) DEFAULT '',
        met_name VARCHAR(150) DEFAULT '', met_designation VARCHAR(120) DEFAULT '',
        met_phone VARCHAR(40) DEFAULT '', met_email VARCHAR(200) DEFAULT '',
        summary TEXT, next_step VARCHAR(255) DEFAULT '', next_on VARCHAR(10) DEFAULT '',
        lat DECIMAL(10,7) NULL, lon DECIMAL(10,7) NULL, accuracy DECIMAL(10,2) NULL, located_at VARCHAR(30) DEFAULT '',
        card_data LONGTEXT, card_mime VARCHAR(80) DEFAULT '',
        created_by VARCHAR(150) DEFAULT '', created_at VARCHAR(30) DEFAULT '')");
    //  Owner, 8 Dec 2026 (N-40): everyone else met on the same visit — [{name, designation, phone, email}].
    if (function_exists('ensure_column')) { try { ensure_column('sales_visits', 'met_more', 'TEXT'); } catch (Throwable $e) {} }
    $done = $ep;
}

//  Who may record a visit: whoever may log a Sales conversation (follow-ups, leads or deals).
function sv_can_log() {
    if (function_exists('is_master') && is_master()) return true;
    return (function_exists('can') && can('crm.followup.manage'))
        || (function_exists('leads_can_edit') && leads_can_edit())
        || (function_exists('opp_can_edit') && opp_can_edit());
}
//  Who reads everybody's visits (in their branch scope): the "Sales reports" view tick.
function sv_can_see_all() {
    return (function_exists('is_master') && is_master()) || (function_exists('can') && can('mod.crm_reports.view'));
}
//  The register opens for anyone who logs visits (their own) or reads Sales reports (everyone's).
function sv_can_open() { return sv_can_log() || sv_can_see_all(); }

function sv_purposes() {
    return function_exists('lk_options_or') ? lk_options_or('visit_purpose', SV_PURPOSES_DEFAULT) : SV_PURPOSES_DEFAULT;
}
function sv_purpose_label($k) { $p = sv_purposes(); return (string) ($p[$k] ?? $k); }

function sv_time_ok($t) { return $t === '' || (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t); }
function sv_minutes($in, $out) {
    if ($in === '' || $out === '') return 0;
    $a = (int) substr($in, 0, 2) * 60 + (int) substr($in, 3, 2); $b = (int) substr($out, 0, 2) * 60 + (int) substr($out, 3, 2);
    return $b > $a ? $b - $a : 0;
}

//  The customers this person may pick (their offices' customers — the same list every client picker uses).
function sv_customers() {
    return function_exists('clients_list') ? (clients_list() ?: []) : [];
}
function sv_customer_ok($pid) {
    if ($pid <= 0) return false;
    foreach (sv_customers() as $c) if ((int) $c['id'] === $pid) return true;
    return false;
}

//  Save a visit. $b = posted fields; $card = $_FILES['card'] or null. Returns ['ok'=>id] or ['err'=>…].
function sv_save(array $b, $card = null) {
    sv_migrate();
    $u = current_user(); if (!$u) return ['err' => 'Please sign in again.'];
    $s = fn($k, $n) => mb_substr(trim((string) ($b[$k] ?? '')), 0, $n);
    $pid = (int) ($b['partner_id'] ?? 0);
    $leadId = (int) ($b['lead'] ?? 0); $dealId = (int) ($b['deal'] ?? 0);
    $company = $s('company_name', 200);
    if ($pid && !sv_customer_ok($pid)) return ['err' => 'That customer is not one of your offices\' customers.'];
    if ($pid) { $p = ops_one("SELECT legal_name, display_name FROM business_partners WHERE id=?", [$pid]); $company = trim((string) (($p['display_name'] ?? '') ?: ($p['legal_name'] ?? ''))) ?: $company; }
    if ($leadId && function_exists('lead_row')) { $l = lead_row($leadId); if (!$l) return ['err' => 'That lead was not found.']; $company = $company ?: (string) $l['company_name']; $pid = $pid ?: (int) ($l['partner_id'] ?? 0); }
    if ($dealId && function_exists('opp_row')) { $o = opp_row($dealId); if (!$o) return ['err' => 'That deal was not found.']; $company = $company ?: (string) ($o['client_name'] ?: $o['partner_name'] ?: $o['name']); $pid = $pid ?: (int) ($o['partner_id'] ?? 0); }
    if ($company === '') return ['err' => 'Pick the customer, or type the company you visited.'];
    $date = $s('visit_date', 10) ?: date('Y-m-d');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || strtotime($date) === false) return ['err' => 'The visit date is not a real date.'];
    if ($date > date('Y-m-d')) return ['err' => 'A visit is recorded after it happens — the date cannot be in the future.'];
    $in = $s('time_in', 5); $out = $s('time_out', 5);
    if (!sv_time_ok($in) || !sv_time_ok($out)) return ['err' => 'Arrival and leaving times are hours:minutes, e.g. 11:10.'];
    if ($in === '') return ['err' => 'Write the time you arrived.'];
    if ($out !== '' && sv_minutes($in, $out) <= 0) return ['err' => 'The leaving time must be after the arrival time.'];
    $met = $s('met_name', 150);
    if ($met === '') return ['err' => 'Write whom you met.'];
    $phone = $s('met_phone', 40); $email = $s('met_email', 200);
    if ($phone === '' && $email === '') return ['err' => 'Write the phone number or the e-mail of the person you met, so the next person can reach them.'];
    if ($phone !== '' && !preg_match('/^[0-9+()\-\s]{6,20}$/', $phone)) return ['err' => 'The phone number has letters or is too short.'];
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) return ['err' => 'The e-mail address does not look right.'];
    //  Owner, 8 Dec 2026 (N-40) — "+ Add another person met": each extra person, with the same checks.
    $more = [];
    $mn = (array) ($b['more_name'] ?? []);
    foreach ($mn as $i => $nm) {
        $nm = mb_substr(trim((string) $nm), 0, 150);
        $md = mb_substr(trim((string) (($b['more_designation'] ?? [])[$i] ?? '')), 0, 120);
        $mp = mb_substr(trim((string) (($b['more_phone'] ?? [])[$i] ?? '')), 0, 40);
        $me = mb_substr(trim((string) (($b['more_email'] ?? [])[$i] ?? '')), 0, 200);
        if ($nm === '' && $md === '' && $mp === '' && $me === '') continue;       // an empty extra row is ignored
        $n = count($more) + 2;
        if ($nm === '') return ['err' => 'Write the name of person ' . $n . ' you met (or clear that row).'];
        if ($mp === '' && $me === '') return ['err' => 'Write the phone number or the e-mail of ' . $nm . '.'];
        if ($mp !== '' && !preg_match('/^[0-9+()\-\s]{6,20}$/', $mp)) return ['err' => 'The phone number of ' . $nm . ' has letters or is too short.'];
        if ($me !== '' && !filter_var($me, FILTER_VALIDATE_EMAIL)) return ['err' => 'The e-mail of ' . $nm . ' does not look right.'];
        $more[] = ['name' => $nm, 'designation' => $md, 'phone' => $mp, 'email' => $me];
        if (count($more) >= 10) break;
    }
    $purpose = (string) ($b['purpose'] ?? '');
    if (!isset(sv_purposes()[$purpose])) return ['err' => 'Choose the purpose of the visit.'];
    $summary = mb_substr(trim((string) ($b['summary'] ?? '')), 0, 4000);
    if ($summary === '') return ['err' => 'Write what was discussed — one line is enough.'];
    $next = $s('next_step', 255); $nextOn = $s('next_on', 10);
    if ($nextOn !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $nextOn) || $nextOn < $date)) return ['err' => 'The "by when" date must be a real date on or after the visit.'];
    $lat = is_numeric($b['lat'] ?? null) ? max(-90, min(90, (float) $b['lat'])) : null;
    $lon = is_numeric($b['lon'] ?? null) ? max(-180, min(180, (float) $b['lon'])) : null;
    $acc = is_numeric($b['accuracy'] ?? null) ? max(0, (float) $b['accuracy']) : null;
    if ($lat === null || $lon === null) { $lat = $lon = $acc = null; }
    [$cardData, $cardMime] = ['', ''];
    if ($card && (int) ($card['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        if ((int) $card['error'] !== UPLOAD_ERR_OK || !is_uploaded_file((string) $card['tmp_name'])) return ['err' => 'The visiting-card photo did not upload — try again.'];
        if ((int) $card['size'] > SV_CARD_MAX_BYTES) return ['err' => 'The visiting-card photo is larger than 3 MB — take it again at a lower size.'];
        $mime = function_exists('mime_content_type') ? (string) mime_content_type((string) $card['tmp_name']) : '';
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) return ['err' => 'The visiting card must be a photo (JPEG, PNG or WebP).'];
        $cardData = base64_encode((string) file_get_contents((string) $card['tmp_name'])); $cardMime = $mime;
    }
    //  A new company may become a lead at once (the quick-lead save, its duplicate check included).
    if (!$pid && !$leadId && !$dealId && !empty($b['make_lead'])) {
        if (!function_exists('sx_lead_save')) return ['err' => 'Leads are not available here.'];
        if (!(function_exists('leads_can_edit') && leads_can_edit())) return ['err' => 'Adding a lead needs the right to add leads — untick "Also add as a new lead".'];
        $r = sx_lead_save(['company_name' => $company, 'contact_name' => $met, 'contact_phone' => $phone, 'contact_email' => $email,
                           'next_action' => $next, 'next_action_on' => $nextOn > date('Y-m-d') ? $nextOn : ''], !empty($b['confirm_lead']));
        if (!empty($r['dupes'])) return ['err' => 'A lead like this may already exist: ' . implode('; ', array_map(fn($d) => (string) $d['text'], array_slice($r['dupes'], 0, 3)))
                                              . '. Open it and record the visit from there, or tick "It is new — add it anyway".', 'dupes' => true];
        if (!empty($r['err'])) return ['err' => $r['err']];
        if (!empty($r['many'])) return ['err' => 'More than one customer has this name — pick the customer from the list instead.'];
        $leadId = (int) ($r['id'] ?? 0);
    }
    $officeId = (int) ($u['home_office_id'] ?? 0) ?: null;
    $mins = sv_minutes($in, $out);
    $with = $met . ($s('met_designation', 120) !== '' ? ' (' . $s('met_designation', 120) . ')' : '');
    foreach ($more as $m) $with .= ', ' . $m['name'] . ($m['designation'] !== '' ? ' (' . $m['designation'] . ')' : '');
    $with = mb_substr($with, 0, 250);
    $ent = $dealId ? ['OPPORTUNITY', $dealId] : ($leadId ? ['LEAD', $leadId] : ($pid ? ['PARTNER', $pid] : ['', 0]));
    $actId = 0;
    if (function_exists('act_log')) {
        $actId = (int) act_log($ent[0], $ent[1], 'VISIT', 'Site visit — ' . $company . ' — met ' . $with,
            ['body' => sv_purpose_label($purpose) . '. ' . $summary . ($next !== '' ? "\nNext: " . $next . ($nextOn ? ' by ' . fdate($nextOn) : '') : ''),
             'partner_id' => $pid ?: null, 'match_name' => $pid ? '' : $company, 'direction' => 'OUT',
             'occurred_at' => $date . 'T' . $in . ':00', 'duration_mins' => $mins, 'outcome' => sv_purpose_label($purpose),
             'with_whom' => $with, 'office_id' => $officeId ?? '']);
    }
    db()->prepare("INSERT INTO sales_visits (activity_id,user_id,partner_id,lead_id,deal_id,company_name,office_id,visit_date,time_in,time_out,place,purpose,
                   met_name,met_designation,met_phone,met_email,summary,next_step,next_on,lat,lon,accuracy,located_at,card_data,card_mime,created_by,created_at)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
        ->execute([$actId ?: null, (int) $u['id'], $pid ?: null, $leadId ?: null, $dealId ?: null, $company, $officeId, $date, $in, $out,
                   $s('place', 300), $purpose, $met, $s('met_designation', 120), $phone, $email, $summary, $next, $nextOn,
                   $lat, $lon, $acc, $lat !== null ? date('c') : '', $cardData, $cardMime, user_name($u), date('c')]);
    $id = (int) db()->lastInsertId();
    if ($more) { try { db()->prepare("UPDATE sales_visits SET met_more=? WHERE id=?")->execute([json_encode($more, JSON_UNESCAPED_UNICODE), $id]); } catch (Throwable $e) {} }
    //  Everyone met joins the customer's contacts when they are not on it yet (same name, phone or e-mail).
    $added = 0;
    if ($pid) {
        foreach (array_merge([['name' => $met, 'designation' => $s('met_designation', 120), 'phone' => $phone, 'email' => $email]], $more) as $m) {
            $dup = ops_one("SELECT id FROM partner_contacts WHERE partner_id=? AND (LOWER(TRIM(name))=LOWER(?) OR (?<>'' AND (mobile=? OR phone=?)) OR (?<>'' AND LOWER(email)=LOWER(?))) LIMIT 1",
                           [$pid, $m['name'], $m['phone'], $m['phone'], $m['phone'], $m['email'], $m['email']]);
            if (!$dup) {
                db()->prepare("INSERT INTO partner_contacts (partner_id,name,designation,email,mobile,is_primary) VALUES (?,?,?,?,?,0)")
                    ->execute([$pid, $m['name'], $m['designation'], $m['email'], $m['phone']]);
                $added++;
            }
        }
    }
    return ['ok' => $id, 'contact_added' => $added, 'lead' => $leadId, 'date' => $date];
}

//  The register: filters f[from,to,user,office,purpose,q]. Own visits always; everyone's (branch scope) with Sales reports.
function sv_rows(array $f, $limit = 500) {
    sv_migrate();
    $u = current_user(); $w = ['1=1']; $a = [];
    if (!sv_can_see_all()) { $w[] = 'v.user_id=?'; $a[] = (int) ($u['id'] ?? 0); }
    elseif (function_exists('scope_office_clause') && !(function_exists('is_master') && is_master())) {
        [$sw, $sa] = scope_office_clause('v.office_id');
        $w[] = '(' . $sw . ' OR v.user_id=?)'; $a = array_merge($a, $sa, [(int) ($u['id'] ?? 0)]);
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($f['from'] ?? ''))) { $w[] = 'v.visit_date>=?'; $a[] = $f['from']; }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($f['to'] ?? '')))   { $w[] = 'v.visit_date<=?'; $a[] = $f['to']; }
    if ((int) ($f['user'] ?? 0)) { $w[] = 'v.user_id=?'; $a[] = (int) $f['user']; }
    if ((int) ($f['office'] ?? 0)) { $w[] = 'v.office_id=?'; $a[] = (int) $f['office']; }
    if (($f['purpose'] ?? '') !== '') { $w[] = 'v.purpose=?'; $a[] = (string) $f['purpose']; }
    if (trim((string) ($f['q'] ?? '')) !== '') {
        $q = '%' . trim((string) $f['q']) . '%';
        $w[] = '(v.company_name LIKE ? OR v.met_name LIKE ? OR v.place LIKE ? OR v.summary LIKE ?)'; array_push($a, $q, $q, $q, $q);
    }
    return ops_all("SELECT v.id, v.user_id, v.partner_id, v.lead_id, v.deal_id, v.company_name, v.office_id, v.visit_date, v.time_in, v.time_out, v.place, v.purpose,
                           v.met_name, v.met_designation, v.met_phone, v.met_email, v.met_more, v.summary, v.next_step, v.next_on, v.lat, v.lon, v.accuracy,
                           CASE WHEN COALESCE(v.card_mime,'')<>'' THEN 1 ELSE 0 END has_card, v.created_by,
                           o.name office_name
                    FROM sales_visits v LEFT JOIN offices o ON o.id=v.office_id
                    WHERE " . implode(' AND ', $w) . " ORDER BY v.visit_date DESC, v.time_in DESC, v.id DESC LIMIT " . (int) $limit, $a) ?: [];
}
//  One visit, if this person may see it.
function sv_row_for_me($id) {
    foreach (sv_rows([], 100000) as $r) if ((int) $r['id'] === (int) $id) return $r;
    return null;
}
//  The people whose visits this person may filter by.
function sv_people(array $rows) {
    $p = []; foreach ($rows as $r) $p[(int) $r['user_id']] = (string) $r['created_by'];
    asort($p); return $p;
}
//  The person's own visits on a voucher's days (shown on the voucher so travel is claimed against them).
function sv_visits_between($userId, $from, $to) {
    sv_migrate();
    return ops_all("SELECT id, visit_date, time_in, time_out, company_name, place, purpose FROM sales_visits WHERE user_id=? AND visit_date BETWEEN ? AND ? ORDER BY visit_date, time_in",
                   [(int) $userId, (string) $from, (string) $to]) ?: [];
}

// ---- Routes ---------------------------------------------------------------------------
function ops_sales_visits($route, $method) {
    ops_require(!function_exists('licence_enabled') || licence_enabled('sales'), 'Site visits are part of Sales, which is not enabled on this workspace.');
    sv_migrate();
    if (function_exists('nav_under')) nav_under($route, 'sales');
    if ($route === 'sales-visit') {
        ops_require(sv_can_log(), 'Recording a site visit needs the right to log Sales conversations (follow-ups, leads or deals).');
        $old = []; $err = '';
        if ($method === 'POST') {
            $r = sv_save($_POST, $_FILES['card'] ?? null);
            if (!empty($r['ok'])) {
                flash('Site visit saved' . (!empty($r['contact_added']) ? ' — the person you met was added to the customer\'s contacts' : '')
                    . (!empty($r['lead']) && empty($_POST['lead']) ? ' — and a new lead was opened' : '') . '.', 'success');
                redirect('/site-visits?saved=' . (int) $r['ok']);
            }
            $old = $_POST; $err = (string) ($r['err'] ?? 'Could not save.');
            if (!empty($_FILES['card']['name'])) $err .= ' Choose the visiting-card photo again — a browser never keeps a chosen file when the page comes back.';
        }
        $pre = ['lead' => (int) ($_GET['lead'] ?? $old['lead'] ?? 0), 'deal' => (int) ($_GET['deal'] ?? $old['deal'] ?? 0), 'partner_id' => (int) ($_GET['client'] ?? $old['partner_id'] ?? 0)];
        $label = '';
        if ($pre['lead'] && function_exists('lead_row') && ($l = lead_row($pre['lead']))) $label = 'Lead ' . $l['ref'] . ' · ' . $l['company_name'];
        if ($pre['deal'] && function_exists('opp_row') && ($o = opp_row($pre['deal']))) $label = Tl('opportunity') . ' ' . $o['ref'] . ' · ' . ($o['client_name'] ?: $o['partner_name'] ?: $o['name']);
        view('ops/sales_visit_form', ['old' => $old, 'err' => $err, 'pre' => $pre, 'preLabel' => $label,
            'customers' => sv_customers(), 'purposes' => sv_purposes(), 'canLead' => function_exists('leads_can_edit') && leads_can_edit()]);
        return true;
    }
    if ($route === 'site-visit-card') {
        $r = sv_row_for_me((int) ($_GET['id'] ?? 0));
        if (!$r || empty($r['has_card'])) { http_response_code(404); view('notfound'); return true; }
        $c = ops_one("SELECT card_data, card_mime FROM sales_visits WHERE id=?", [(int) $r['id']]);
        header('Content-Type: ' . (in_array($c['card_mime'], ['image/jpeg', 'image/png', 'image/webp'], true) ? $c['card_mime'] : 'application/octet-stream'));
        header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, max-age=300');
        echo base64_decode((string) $c['card_data']); return true;
    }
    // site-visits — the register
    ops_require(sv_can_open(), 'The site-visit register needs the right to log Sales conversations or the Sales reports view.');
    $f = ['from' => (string) ($_GET['from'] ?? date('Y-m-01')), 'to' => (string) ($_GET['to'] ?? date('Y-m-d')), 'user' => (int) ($_GET['user'] ?? 0),
          'office' => (int) ($_GET['office'] ?? 0), 'purpose' => (string) ($_GET['purpose'] ?? ''), 'q' => (string) ($_GET['q'] ?? '')];
    $rows = sv_rows($f);
    if (($_GET['export'] ?? '') === 'csv') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="site-visits-' . date('Ymd') . '.csv"');
        $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
        fputcsv($o, ['Date', 'Arrived', 'Left', 'Minutes', 'Visited by', 'Office', 'Company', 'Place', 'Purpose', 'Met', 'Designation', 'Phone', 'E-mail', 'Discussed', 'Next step', 'By when', 'Location', 'Also met']);
        foreach ($rows as $r) {
            $safe = fn($x) => preg_match('/^[=+\-@\t\r]/', (string) $x) ? "'" . $x : (string) $x;   // no spreadsheet formulas
            fputcsv($o, array_map($safe, [$r['visit_date'], $r['time_in'], $r['time_out'], sv_minutes($r['time_in'], $r['time_out']) ?: '', $r['created_by'], $r['office_name'],
                $r['company_name'], $r['place'], sv_purpose_label($r['purpose']), $r['met_name'], $r['met_designation'], $r['met_phone'], $r['met_email'],
                $r['summary'], $r['next_step'], $r['next_on'], $r['lat'] !== null ? $r['lat'] . ',' . $r['lon'] : '',
                implode('; ', array_map(fn($m) => trim(($m['name'] ?? '') . ' ' . (($m['designation'] ?? '') !== '' ? '(' . $m['designation'] . ') ' : '') . ($m['phone'] ?? '') . ' ' . ($m['email'] ?? '')), json_decode((string) ($r['met_more'] ?? ''), true) ?: []))]));
        }
        fclose($o); return true;
    }
    view('ops/site_visits', ['rows' => $rows, 'f' => $f, 'seesAll' => sv_can_see_all(), 'canLog' => sv_can_log(),
        'people' => sv_people(sv_rows(['from' => '', 'to' => ''], 5000)), 'purposes' => sv_purposes(),
        'offices' => function_exists('offices_list') ? array_values(array_filter(offices_list(), fn($o) => !function_exists('scope_allows') || scope_allows((int) $o['id']))) : [],
        'saved' => (int) ($_GET['saved'] ?? 0)]);
    return true;
}
