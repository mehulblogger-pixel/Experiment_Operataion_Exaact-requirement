<?php
// ============================================================================
//  The client portal
//
//  The single biggest thing competitors sell on, and the thing that stops the
//  daily "where is my report?" e-mail. It pairs with /verify from Phase 4: that
//  page proves ONE report is genuine to anybody holding it; this one lets a
//  named person at the client see everything that is theirs.
//
//  ---------------------------------------------------------------------------
//  THE DESIGN RULE, AND WHY IT IS NOT NEGOTIABLE
//
//  A client user is NOT a staff user with fewer permissions. That is how client
//  portals leak, every time: somebody adds a screen, forgets one gate, and a
//  competitor reads another competitor's inspection reports. So:
//
//   · Client identity lives in its own table and its own session key. A client
//     can never be returned by current_user(), so no staff screen can ever be
//     reached by one, even if a route is added carelessly tomorrow.
//   · Every read goes through a function that takes the partner id from the
//     SESSION and puts it in the WHERE clause. There is no portal query that
//     does not filter, because there is no portal query written by hand.
//   · The queries do not SELECT the columns a client must not see. Cost, credit,
//     margin, salary and internal notes are not fetched at all — the same
//     approach as the identity module. What is never loaded cannot leak through
//     a template somebody writes in a hurry.
//
//  ---------------------------------------------------------------------------
//  WHAT A CLIENT SEES
//    their inspection calls and where each one has got to; the deputations and
//    who is going; the reports we have ISSUED, downloadable; their invoices and
//    what is outstanding; and a form to ask for the next inspection.
//
//  WHAT A CLIENT NEVER SEES
//    what the work cost us, what we make on it, what we pay anybody, another
//    client's anything, an unissued draft report, or an internal note.
// ============================================================================

const PORTAL_REQ_STATUS = [
    'NEW'       => 'Received — not yet acted on',
    'ACCEPTED'  => 'Accepted — being arranged',
    'DECLINED'  => 'Declined',
    'CONVERTED' => 'Arranged',
];

function portal_migrate() {
    static $doneAt = -1; if ($doneAt === db_epoch()) return; $doneAt = db_epoch();

    $pdo = db(); $pk = pk_clause();
    // A person at the client company. Deliberately its own table: a row here
    // can never be mistaken for staff by any query anywhere in the app.
    $pdo->exec("CREATE TABLE IF NOT EXISTS client_users (
        id $pk, partner_id INT, contact_id INT NULL,
        email VARCHAR(200) DEFAULT '', name VARCHAR(150) DEFAULT '',
        password_hash VARCHAR(255) DEFAULT '',
        is_active INT DEFAULT 1, must_change INT DEFAULT 1,
        invite_token VARCHAR(64) DEFAULT '', invite_expires VARCHAR(30) DEFAULT '',
        last_login_at VARCHAR(30) DEFAULT '', last_login_ip VARCHAR(60) DEFAULT '',
        created_by VARCHAR(150) DEFAULT '', created_at VARCHAR(30) DEFAULT '')");
    // What this particular person may see and do, and at which sites. Blank
    // perms means everything, so existing client users keep their access.
    ensure_column('client_users', 'perms', "VARCHAR(400) DEFAULT ''");
    ensure_column('client_users', 'site_ids', "VARCHAR(400) DEFAULT ''");
    ensure_column('client_users', 'role_preset', "VARCHAR(30) DEFAULT ''");
    ensure_column('client_users', 'reset_hash', "VARCHAR(64) DEFAULT ''");      // forgotten password: hash of the link's token
    ensure_column('client_users', 'reset_expires', "VARCHAR(30) DEFAULT ''");
    // What they asked for. Kept apart from the inspection-call register until a
    // coordinator accepts it — a client cannot create work in our system, only
    // ask for it.
    $pdo->exec("CREATE TABLE IF NOT EXISTS portal_requests (
        id $pk, partner_id INT, client_user_id INT NULL,
        subject VARCHAR(255) DEFAULT '', detail TEXT,
        site VARCHAR(255) DEFAULT '', wanted_on VARCHAR(20) DEFAULT '',
        contact_name VARCHAR(150) DEFAULT '', contact_phone VARCHAR(60) DEFAULT '',
        status VARCHAR(20) DEFAULT 'NEW', handled_by VARCHAR(150) DEFAULT '',
        handled_at VARCHAR(30) DEFAULT '', reply VARCHAR(1000) DEFAULT '',
        call_id INT NULL, created_at VARCHAR(30) DEFAULT '')");
    //  Owner, 6 Dec 2026 — the request is made from drop-downs of the client's own
    //  data (contract, its line, vendor, that vendor's address), and is routed to the
    //  office holding the contract (else the client's home branch).
    ensure_column('portal_requests', 'contract_id', 'INT NULL');
    ensure_column('portal_requests', 'quote_line_id', 'INT NULL');
    ensure_column('portal_requests', 'inspection_type', "VARCHAR(60) DEFAULT ''");
    ensure_column('portal_requests', 'vendor_id', 'INT NULL');
    ensure_column('portal_requests', 'vendor_other', "VARCHAR(200) DEFAULT ''");
    ensure_column('portal_requests', 'site_address_id', 'INT NULL');
    ensure_column('portal_requests', 'office_id', 'INT NULL');
    // Every page a client opened. Cheap, and it answers "who downloaded that
    // report" without anybody having to remember.
    $pdo->exec("CREATE TABLE IF NOT EXISTS portal_audit (
        id $pk, client_user_id INT NULL, partner_id INT NULL,
        action VARCHAR(40) DEFAULT '', detail VARCHAR(300) DEFAULT '',
        ip VARCHAR(60) DEFAULT '', at VARCHAR(30) DEFAULT '')");
    portal_backfill_contact_links();
    //  Batch 3 · Q23 — the account boundary. Safe to call more than once; the
    //  vendor table may not exist yet at this point, and cvp_migrate() calls it
    //  again once it does.
    portal_acct_migrate();
}

// Link portal accounts back to the contacts on the client record wherever the
// e-mail already matches one, so the two lists of the same people stop drifting
// apart. Only touches accounts not yet linked, so it is a cheap no-op once
// everything is linked; runs in both SQLite and MySQL.
function portal_backfill_contact_links() {
    try {
        db()->exec("UPDATE client_users SET contact_id = (
                SELECT pc.id FROM partner_contacts pc
                WHERE pc.partner_id = client_users.partner_id
                  AND LOWER(pc.email) = LOWER(client_users.email) AND pc.email <> ''
                ORDER BY pc.is_primary DESC, pc.id LIMIT 1)
            WHERE (contact_id IS NULL OR contact_id = 0)
              AND EXISTS (SELECT 1 FROM partner_contacts pc
                WHERE pc.partner_id = client_users.partner_id
                  AND LOWER(pc.email) = LOWER(client_users.email) AND pc.email <> '')");
    } catch (Throwable $e) { /* contacts table may not exist yet on a bare install */ }
}

// Saved contacts for a client, for the invite picker — only those with an
// e-mail, since a portal account needs one.
function portal_contacts_for($partnerId) {
    return portal_try(fn() => ops_all(
        "SELECT id, name, email, designation FROM partner_contacts
         WHERE partner_id=? AND email <> '' ORDER BY is_primary DESC, name", [(int)$partnerId]), []);
}
// All client contacts with an e-mail, grouped by partner id, for the JS picker.
function portal_contacts_by_partner() {
    $out = [];
    foreach (portal_try(fn() => ops_all(
        "SELECT pc.id, pc.partner_id, pc.name, pc.email, pc.designation
         FROM partner_contacts pc JOIN business_partners p ON p.id = pc.partner_id
         WHERE p.is_client=1 AND " . partner_office_sql('p.home_branch_id') . " AND pc.email <> '' ORDER BY pc.is_primary DESC, pc.name"), []) as $c) {
        $out[(int)$c['partner_id']][] = [
            'id' => (int)$c['id'], 'name' => (string)$c['name'],
            'email' => (string)$c['email'], 'desig' => (string)($c['designation'] ?? ''),
        ];
    }
    return $out;
}

function portal_missing(Throwable $e) {
    $m = $e->getMessage();
    return stripos($m, 'no such table') !== false || stripos($m, "doesn't exist") !== false
        || stripos($m, 'no such column') !== false || stripos($m, 'unknown column') !== false;
}
function portal_try($fn, $fallback = []) {
    try { return $fn(); } catch (Throwable $e) { if (portal_missing($e)) return $fallback; throw $e; }
}

function portal_enabled() { return setting_get('portal_enabled', '0') === '1'; }

// The sign-in door. Open when staff have switched the client portal on — or
// when the marketplace is on, because a company or agency that joined the
// marketplace itself signs in here. Without this, /join created the account,
// e-mailed "sign in now", and the sign-in page said "Not found".
function portal_door_open() {
    return portal_enabled() || (function_exists('install_marketplace_enabled') && install_marketplace_enabled());
}
// Who may come through it: everybody while the portal is on; while it is off,
// only the accounts that joined through the marketplace themselves (a client the
// staff invited stays out, as the staff intended by switching the portal off).
function portal_account_allowed(array $u) {
    return portal_enabled() || (string) ($u['created_by'] ?? '') === 'self-service';
}

// ============================================================================
//  Identity — its own session key, never current_user()
// ============================================================================
function portal_user() {
    if (empty($_SESSION['cuid'])) return null;
    if (function_exists('auth_identity_here') && !auth_identity_here('cuid')) return null;   // issued by another company
    static $u = null, $for = 0;
    if ($u === null || $for !== (int)$_SESSION['cuid']) {
        $for = (int)$_SESSION['cuid'];
        // Auto-revoke without a cron: an expired account is simply not returned,
        // so every downstream gate treats it as signed-out the instant it lapses.
        [$xw, $xa] = function_exists('cvp_access_live_sql') ? cvp_access_live_sql('cu.access_expires') : ['1=1', []];
        $u = portal_try(fn() => ops_one(
            "SELECT cu.*, p.legal_name, p.display_name
             FROM client_users cu JOIN business_partners p ON p.id = cu.partner_id
             WHERE cu.id = ? AND cu.is_active = 1 AND $xw", array_merge([$for], $xa)), null);
    }
    return $u ?: null;
}

// The company name to put at the top of the client's own screens.
function portal_client_name() {
    $u = portal_user();
    if (!$u) return '';
    return (string)(($u['display_name'] ?? '') ?: ($u['legal_name'] ?? ''));
}

// The ONLY source of scope. Every read below takes it from here — never from a
// query string, a hidden field or anything else a browser can put its hands on.
function portal_partner_id() {
    $u = portal_user();
    return $u ? (int)$u['partner_id'] : 0;
}

/** K18 — the ACTIVE manpower/recruitment agency organisation this portal user
 *  belongs to (its party is the login's party), or null. Gates the agency bench
 *  workspace: only a signed-in agency sees / uses it. */
function portal_agency_org() {
    static $cache = false;
    if ($cache !== false) return $cache;
    $pid = portal_partner_id();
    if ($pid <= 0) return $cache = null;
    try {
        return $cache = ops_one("SELECT * FROM cx_organisations
            WHERE party_id=? AND org_type IN ('MANPOWER_AGENCY','RECRUITMENT_AGENCY') AND COALESCE(status,'ACTIVE')='ACTIVE'
            ORDER BY id LIMIT 1", [$pid]) ?: null;
    } catch (Throwable $e) { return $cache = null; }
}

/** True when this client can hire on the marketplace (the discovery/hire right). */
function portal_can_hire() {
    return (!function_exists('connect_enabled') || connect_enabled()) && function_exists('pcan') && pcan('market.post');
}

/**
 * True when this client is marketplace-FIRST — they signed up to hire technical
 * manpower (a self-service 'connect'-package organisation) and carry no live
 * inspection footprint. Such a client lands on the hiring home instead of the
 * inspection dashboard. An established inspection client (calls/reports on file)
 * keeps their dashboard and merely gains a hiring shortcut. Cached per request.
 */
function portal_marketplace_first() {
    static $cache = null;
    if ($cache !== null) return $cache;
    if (!portal_can_hire()) return $cache = false;
    // Supply-side agencies get the bench workspace, not the buyer home.
    if (function_exists('portal_agency_org') && portal_agency_org()) return $cache = false;
    $pid = portal_partner_id();
    if ($pid <= 0) return $cache = false;
    try {
        // Registered through the marketplace door (has a cx_organisations record)…
        $isMarketOrg = (int)ops_val("SELECT COUNT(*) FROM cx_organisations WHERE party_id=?", [$pid]) > 0;
        if (!$isMarketOrg) return $cache = false;
        // …and carries no inspection footprint → the marketplace is their home.
        $hasCalls = (int)ops_val("SELECT COUNT(*) FROM calls WHERE client_id=?", [$pid]) > 0;
        return $cache = !$hasCalls;
    } catch (Throwable $e) { return $cache = false; }
}

function portal_off() {
    http_response_code(404);
    require __DIR__ . '/../views/portal/off.php';
    exit;
}

function portal_require() {
    if (!portal_door_open()) portal_off();
    if (!portal_user()) redirect('/portal/login');
    // A client who has not set their own password does nothing else first.
    $u = portal_user();
    if (!portal_account_allowed((array) $u)) { unset($_SESSION['cuid']); portal_off(); }
    if (!empty($u['must_change']) && strpos((string)($_SERVER['REQUEST_URI'] ?? ''), '/portal/password') === false)
        redirect('/portal/password');
}

// ===========================================================================
//  SECURITY EVIDENCE FROM AN UNAUTHENTICATED REQUEST
//  Phase 6 · Batch 3 corrective (A4 · Q27)
//
//  A public sign-up that was refused used to be written to the matched
//  organisation's ACTIVITY trail — the feed their own dashboard shows. That feed
//  reads the latest 8 entries, so ten anonymous POSTs pushed every genuine entry
//  off a customer's screen. A stranger with no account could rewrite what a
//  customer saw about their own business.
//
//  The evidence is worth keeping; the place was wrong. It goes to portal_audit,
//  which is the access trail staff already have for the portal, and which no
//  customer-facing screen reads. Same infrastructure, correct side of the line:
//    · customer-facing BUSINESS activity  -> activities  (act_log)
//    · security / system EVIDENCE         -> portal_audit (here)
//
//  Kept: when, what happened, the outcome, where it came from, and the tenant
//  context when it is legitimately known. Not kept: anything that would tell the
//  stranger something — and nothing here is ever shown back to them.
// ===========================================================================
function portal_security_event($action, $detail = '', $partnerId = 0) {
    try {
        db()->prepare("INSERT INTO portal_audit (client_user_id,partner_id,action,detail,ip,at) VALUES (?,?,?,?,?,?)")
            ->execute([null, $partnerId > 0 ? (int)$partnerId : null,
                       substr((string)$action, 0, 40), substr((string)$detail, 0, 300),
                       function_exists('client_ip') ? client_ip() : '', date('c')]);
    } catch (Throwable $e) { /* evidence must never break the screen, or reveal that it failed */ }
}

function portal_log($action, $detail = '') {
    $u = portal_user();
    try {
        db()->prepare("INSERT INTO portal_audit (client_user_id,partner_id,action,detail,ip,at) VALUES (?,?,?,?,?,?)")
            ->execute([$u ? (int)$u['id'] : null, $u ? (int)$u['partner_id'] : null,
                       $action, substr((string)$detail, 0, 300),
                       function_exists('client_ip') ? client_ip() : '', date('c')]);
    } catch (Throwable $e) { /* the trail must never break the screen */ }
}

function portal_login($email, $password) {
    $email = email_key($email);
    if ($email === '') return 'Enter your e-mail address.';
    $wait = function_exists('login_locked_for') ? login_locked_for('portal:' . $email) : 0;
    if ($wait > 0) return 'Too many attempts. Try again in ' . $wait . ' minute(s).';
    $u = portal_try(fn() => ops_one("SELECT * FROM client_users WHERE LOWER(TRIM(email))=? AND is_active=1", [$email]), null);
    if (!$u || (string)$u['password_hash'] === ''
            || !password_verify((string)$password, (string)$u['password_hash'])) {
        if (function_exists('login_fail')) login_fail('portal:' . $email);
        // The same sentence either way: telling a stranger that an address is
        // registered tells them who our clients are.
        return 'That e-mail address and password do not match.';
    }
    // Auto-revoke: an expired account cannot sign in, with no cron.
    if (trim((string)($u['access_expires'] ?? '')) !== '' && (string)$u['access_expires'] < date('Y-m-d'))
        return 'Your access has expired. Ask your contact at ' . app_name() . ' to renew it.';
    if (!portal_account_allowed($u))
        return 'The client portal is switched off at the moment. Ask your contact at ' . app_name() . ' about access.';
    portal_start_session((int)$u['id']);
    if (function_exists('login_clear')) login_clear('portal:' . $email);
    try { db()->prepare("UPDATE client_users SET last_login_at=?, last_login_ip=? WHERE id=?")
              ->execute([date('c'), function_exists('client_ip') ? client_ip() : '', (int)$u['id']]); }
    catch (Throwable $e) {}
    portal_log('LOGIN', $email);
    return '';
}

// A fresh session id, no staff identity left in it, and a fresh CSRF token.
// Signing in as a client and being signed in as staff must never be the same
// session — hence the unset, not a merge.
function portal_start_session($clientUserId) {
    // Guarded: the rule tests drive these functions with no session open, and a
    // warning from a security primitive is the kind of noise that gets ignored
    // right up until it is the real thing.
    if (session_status() === PHP_SESSION_ACTIVE) session_regenerate_id(true);
    unset($_SESSION['csrf'], $_SESSION['uid'], $_SESSION['pending_uid']);
    $_SESSION['cuid'] = (int)$clientUserId;
    if (function_exists('auth_bind_identity')) auth_bind_identity('cuid');   // GAP-049: this company's portal user only
}

// ============================================================================
//  Reading — every one of these filters by the session's partner
//
//  Note what is NOT selected. No credit, no revenue, no cost, no margin, no
//  salary, no internal note. A column that is never fetched cannot be shown by
//  a template written in a hurry six months from now.
// ============================================================================
function portal_calls($limit = 200) {
    $pid = portal_partner_id();
    if (!$pid) return [];
    return portal_try(fn() => ops_all(
        "SELECT c.id, c.call_code, c.call_received_date, c.inspection_required_date, c.status, c.op_status,
                c.inspection_type, c.inspection_type_other, c.product_category, c.product_item_id, c.product_other, c.contract_number,
                c.allocated_at
         FROM calls c WHERE c.client_id = ? AND " . portal_site_sql('c') . "
         ORDER BY c.id DESC LIMIT " . max(1, (int)$limit), [$pid]));
}

function portal_call($id) {
    $pid = portal_partner_id();
    if (!$pid) return null;
    // The partner id is in the WHERE clause, not checked afterwards — an id
    // belonging to somebody else simply does not exist as far as this is
    // concerned, which is the only version of this that cannot be got wrong.
    // The partner id is in the WHERE clause, not checked afterwards. The SAME
    // site restriction the list applies is applied here too, so a site-limited
    // user cannot open a same-company record at a site they were not scoped to
    // (Module 10 — the list hid it; the single fetch must not reveal it).
    return portal_try(fn() => ops_one(
        "SELECT c.id, c.call_code, c.call_received_date, c.inspection_required_date, c.status, c.op_status,
                c.inspection_type, c.inspection_type_other, c.product_category, c.product_item_id, c.product_other, c.contract_number,
                c.inspection_dates, c.allocated_at, c.client_id
         FROM calls c WHERE c.id = ? AND c.client_id = ? AND " . portal_site_sql('c'), [(int)$id, $pid]), null) ?: null;
}

function portal_jobs($callId) {
    $c = portal_call($callId);
    if (!$c) return [];
    // The engineer's name, because the client is entitled to know who is coming
    // to their site. Nothing else off the inspector record — not the pay, not
    // the employment type, not whether they are ours or a sub-contractor's.
    return portal_try(fn() => ops_all(
        "SELECT j.id, j.job_code, j.scheduled_date, j.inspection_start_date, j.inspection_end_date,
                j.closed_flag, j.stage, i.name inspector_name
         FROM jobs j LEFT JOIN inspectors i ON i.id = j.inspector_id
         WHERE j.call_id = ? ORDER BY j.id", [(int)$callId]));
}

//  "On site" (owner, 8 Dec 2026): when each engineer arrived and left, per day, and whether the
//  arrival was within the site boundary. Read from the engineer's own check-ins (site_visits,
//  lib/trust.php) and the site boundary already set on the client / site / job
//  (geofence_target(), lib/geofence.php). The client sees times and a tick or a cross — never
//  the position, the photograph, the mid-visit check-ins or the device details. Only for a call
//  the client may open (portal_jobs() asks portal_call(), which carries the client id and site
//  limit), under the existing right "See work orders and visits".
function portal_site_presence($callId) {
    $jobs = portal_jobs($callId);
    if (!$jobs) return [];
    $out = [];
    foreach ($jobs as $j) {
        $job = portal_try(fn() => ops_one("SELECT * FROM jobs WHERE id=?", [(int)$j['id']]), null);
        if (!$job) continue;
        $t = function_exists('geofence_target') ? portal_try(fn() => geofence_target($job), null) : null;
        $rows = portal_try(fn() => ops_all("SELECT v.inspector_id, v.kind, v.lat, v.lon, v.at, i.name
                                             FROM site_visits v LEFT JOIN inspectors i ON i.id = v.inspector_id
                                             WHERE v.job_id = ? AND v.kind IN ('ENTRY','EXIT') ORDER BY v.at, v.id", [(int)$job['id']]), []) ?: [];
        foreach ($rows as $r) {
            $day = substr((string)$r['at'], 0, 10); if ($day === '') continue;
            $k = $job['id'] . '|' . (int)$r['inspector_id'] . '|' . $day;
            if (!isset($out[$k])) $out[$k] = ['job_code' => (string)$job['job_code'], 'day' => $day, 'name' => (string)($r['name'] ?: 'Engineer'),
                                             'in' => '', 'out' => '', 'where' => ''];
            $time = substr((string)$r['at'], 11, 5);
            if ($r['kind'] === 'ENTRY' && $out[$k]['in'] === '') {
                $out[$k]['in'] = $time;
                $out[$k]['where'] = portal_presence_where($r, $t);
            } elseif ($r['kind'] === 'EXIT') {
                $out[$k]['out'] = $time;
                if ($out[$k]['where'] === '') $out[$k]['where'] = portal_presence_where($r, $t);
            }
        }
    }
    $today = date('Y-m-d');
    foreach ($out as &$o) {
        if ($o['in'] !== '' && $o['out'] === '') $o['out_note'] = $o['day'] === $today ? 'still on site' : 'check-out not recorded';
        else $o['out_note'] = '';
    }
    unset($o);
    usort($out, fn($a, $b) => [$a['day'], $a['job_code'], $a['name']] <=> [$b['day'], $b['job_code'], $b['name']]);
    return array_values($out);
}
//  IN (within the boundary) · OUT (outside it) · NOSITE (no site location on record) · NOLOC (no
//  position sent). The distance itself is never returned to the screen.
function portal_presence_where(array $r, $t) {
    if ($r['lat'] === null || $r['lat'] === '' || $r['lon'] === null || $r['lon'] === '') return 'NOLOC';
    if (!$t || !isset($t['lat']) || !function_exists('geo_distance_m')) return 'NOSITE';
    $d = geo_distance_m($t['lat'], $t['lon'], $r['lat'], $r['lon']);
    if ($d === null) return 'NOLOC';
    return $d <= (float)($t['radius'] ?? 250) ? 'IN' : 'OUT';
}

// Only reports that have actually been ISSUED. A draft is not a report, and
// showing one to a client is how a finding gets quoted back before it is final.
// "Issued" here means exactly what /verify means by it — finalized — so the two
// client-facing surfaces can never disagree about whether a report exists.
function portal_reports($limit = 200) {
    $pid = portal_partner_id();
    if (!$pid) return [];
    return portal_try(fn() => ops_all(
        "SELECT d.id, d.irn, d.title, d.type_code, d.result, d.release_status,
                d.inspection_date, d.finalized_at, d.issue_date, d.verify_code, d.rev,
                (SELECT r.decision FROM report_client_reviews r
                  WHERE r.report_doc_id = d.id AND r.rev = d.rev
                  ORDER BY r.id DESC LIMIT 1) client_decision
         FROM report_docs d
         LEFT JOIN calls c ON c.id = d.call_id
         WHERE d.client_id = ? AND d.finalized = 1 AND COALESCE(d.deleted,0) = 0
           AND (d.call_id IS NULL OR " . portal_site_sql('c') . ")
         ORDER BY d.finalized_at DESC, d.id DESC LIMIT " . max(1, (int)$limit), [$pid]));
}

function portal_report($id) {
    $pid = portal_partner_id();
    if (!$pid) return null;
    // Site scope, exactly as portal_reports() applies it: a report tied to a call
    // at a site outside this user's scope is not opened (Module 10).
    return portal_try(fn() => ops_one(
        "SELECT d.*, bp.display_name client_disp, bp.legal_name client_name,
                v.display_name vendor_disp, v.legal_name vendor_name, rt.name type_name
         FROM report_docs d
         LEFT JOIN business_partners bp ON bp.id = d.client_id
         LEFT JOIN business_partners v  ON v.id  = d.vendor_id
         LEFT JOIN report_types rt      ON rt.id = d.report_type_id
         LEFT JOIN calls c              ON c.id  = d.call_id
         WHERE d.id = ? AND d.client_id = ? AND d.finalized = 1 AND COALESCE(d.deleted,0) = 0
           AND (d.call_id IS NULL OR " . portal_site_sql('c') . ")",
        [(int)$id, $pid]), null) ?: null;
}

// The same PDF the office sends, built the same way — so what a client
// downloads here is what they would have been e-mailed, not a second rendering
// that could drift away from it.
function portal_report_pdf($doc) {
    $lh = function_exists('quote_letterhead') ? quote_letterhead() : ['name' => app_name()];
    $pdf = report_pdf_build($doc, idems_sections($doc['report_type_id']), idems_fields($doc['report_type_id']),
        json_decode($doc['data'] ?: '[]', true) ?: [], idems_doc_files($doc['id']), $lh,
        idems_report_signatures($doc));
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="'
         . preg_replace('/[^A-Za-z0-9._-]/', '_', (string)$doc['irn']) . '.pdf"');
    echo $pdf;
}

// The real invoices register, scoped to this client (Module 09/10). Reads only
// client-safe columns — number, dates, gross, and the true outstanding from the
// books (so a part-payment reads as half, and a TDS-settled invoice reads as
// paid) — never a cost, margin, credit term or internal note. A DRAFT is never
// shown; the client only ever sees issued money.
function portal_invoices_register() {
    $pid = portal_partner_id();
    if (!$pid || !function_exists('books_migrate')) return [];
    books_migrate();
    $rows = portal_try(fn() => ops_all(
        "SELECT i.id, i.invoice_no, i.invoice_date, i.due_date, i.total, i.status, i.contract_number
         FROM invoices i
         WHERE i.partner_id = ? AND i.status IN ('ISSUED','PART_PAID','PAID')
         ORDER BY i.invoice_date DESC, i.id DESC", [$pid]), []) ?: [];
    $out = [];
    foreach ($rows as $r) {
        $s = function_exists('books_settled') ? books_settled((int)$r['id']) : ['outstanding' => (float)$r['total']];
        $outst = max(0.0, (float)($s['outstanding'] ?? 0));
        $out[] = [
            'source'           => 'register',
            'id'               => (int)$r['id'],
            'invoice_number'   => (string)$r['invoice_no'],
            'invoice_date'     => (string)$r['invoice_date'],
            'invoice_due_date' => (string)$r['due_date'],
            'invoice_amount'   => (float)$r['total'],
            'outstanding'      => $outst,
            'payment_received' => $outst <= 1.0 ? 1 : 0,
            'payment_date'     => '',
            'job_code'         => (string)$r['contract_number'],
            'call_code'        => '',
            'status'           => (string)$r['status'],
        ];
    }
    return $out;
}

// What the client sees under "Invoices". PREFERS the real register (consolidated
// and manual invoices, honest part-payments), then adds any legacy jobs-mirror
// invoice the register does not already cover, de-duplicated by number — so a
// company mid-migration loses nothing it saw before, and nothing is shown twice.
// The client id / partner id stays in the WHERE clause; only safe columns are read.
function portal_invoices() {
    $pid = portal_partner_id();
    if (!$pid) return [];
    $reg = portal_invoices_register();
    $seen = [];
    foreach ($reg as $r) { $n = strtoupper(trim((string)$r['invoice_number'])); if ($n !== '') $seen[$n] = true; }
    // The legacy mirror tail: a job with an invoice number the register has not
    // (yet) absorbed — a pre-Books invoice. Amount and dates only.
    $mirror = portal_try(fn() => ops_all(
        "SELECT j.id, j.job_code, j.invoice_number, j.invoice_date, j.invoice_due_date,
                j.invoice_amount, j.payment_received, j.payment_date, c.call_code
         FROM jobs j JOIN calls c ON c.id = j.call_id
         WHERE c.client_id = ? AND COALESCE(j.invoice_raised,0) = 1
           AND COALESCE(j.invoice_number,'') <> '' AND " . portal_site_sql('c') . "
         ORDER BY j.invoice_date DESC, j.id DESC", [$pid]), []) ?: [];
    $out = $reg;
    foreach ($mirror as $m) {
        $num = strtoupper(trim((string)$m['invoice_number']));
        if ($num !== '' && isset($seen[$num])) continue;      // already shown from the register
        $paid = !empty($m['payment_received']);
        $out[] = [
            'source'           => 'mirror',
            'id'               => (int)$m['id'],
            'invoice_number'   => (string)$m['invoice_number'],
            'invoice_date'     => (string)$m['invoice_date'],
            'invoice_due_date' => (string)$m['invoice_due_date'],
            'invoice_amount'   => (float)$m['invoice_amount'],
            'outstanding'      => $paid ? 0.0 : (float)$m['invoice_amount'],
            'payment_received' => $paid ? 1 : 0,
            'payment_date'     => (string)$m['payment_date'],
            'job_code'         => (string)$m['job_code'],
            'call_code'        => (string)$m['call_code'],
            'status'           => $paid ? 'PAID' : 'ISSUED',
        ];
    }
    usort($out, fn($a, $b) => strcmp((string)$b['invoice_date'], (string)$a['invoice_date']));
    return $out;
}

// Our internal stage names are ours. ALLOCATED, REPORT_PENDING and the rest
// mean something precise to a coordinator and nothing at all to the client, who
// wants to know one thing: has somebody been sent, and is it finished. So the
// portal says that in words, and never shows the code.
function portal_call_state($c) {
    //  Stage 1 B2 — the one status reading: either status field can say it is over.
    $op = strtoupper((string)($c['op_status'] ?? '')); $lg = strtoupper((string)($c['status'] ?? ''));
    if ($op === 'CLOSED' || $lg === 'CLOSED') return 'Completed';
    if (in_array($op, ['CANCELLED', 'REJECTED'], true) || $lg === 'CANCELLED') return 'Cancelled';
    if (empty($c['allocated_at'])) return 'With our coordinators';
    return 'Engineer assigned';
}
function portal_job_state($j) {
    if (!empty($j['closed_flag']))          return 'Completed';
    if (strtoupper((string)($j['stage'] ?? '')) === 'CANCELLED') return 'Cancelled';   // Stage 1 B2 (Cancel assignment)
    //  Stage 1 B3 — the words follow the dates, compared with today: an end date still
    //  ahead is not "finished", a start date still ahead is not "under way".
    $today = date('Y-m-d');
    $end = trim((string)($j['inspection_end_date'] ?? '')); $start = trim((string)($j['inspection_start_date'] ?? ''));
    if ($end !== '' && $end < $today)       return 'Inspection finished — report being prepared';
    if ($start !== '' && $start <= $today)  return 'Inspection under way';
    if ($start !== '' || !empty($j['scheduled_date'])) return 'Scheduled';
    return 'Being arranged';
}

function portal_requests_mine() {
    $pid = portal_partner_id();
    if (!$pid) return [];
    return portal_try(fn() => ops_all(
        "SELECT * FROM portal_requests WHERE partner_id = ? ORDER BY id DESC", [$pid]));
}

// An invoice is overdue when its own due date has passed. Falling back to
// thirty days from the invoice date only when no due date was entered, because
// inventing a term the client never agreed to is worse than saying nothing.
function portal_invoice_overdue($i, $today = null) {
    if (!empty($i['payment_received'])) return false;
    $today = $today ?: date('Y-m-d');
    $due = (string)($i['invoice_due_date'] ?? '');
    if ($due === '') {
        $d = (string)($i['invoice_date'] ?? '');
        if ($d === '') return false;
        $due = date('Y-m-d', strtotime($d) + 30 * 86400);
    }
    return $due < $today;
}

function portal_dashboard() {
    $calls = portal_calls(500);
    $open = 0;
    foreach ($calls as $c) if (!in_array(portal_call_state($c), ['Completed', 'Cancelled'], true)) $open++;   // Stage 1 B2
    $reports = portal_reports(500);
    $inv = portal_invoices();
    $outstanding = 0.0; $overdue = 0;
    foreach ($inv as $i) {
        if (!empty($i['payment_received'])) continue;
        // The true remaining balance from the books (Module 10), so a part-payment
        // reduces the outstanding shown rather than counting the whole invoice.
        $outstanding += (float)($i['outstanding'] ?? $i['invoice_amount']);
        if (portal_invoice_overdue($i)) $overdue++;
    }
    $reqOpen = 0;
    foreach (portal_requests_mine() as $r) if ($r['status'] === 'NEW') $reqOpen++;
    return [
        'calls' => count($calls), 'open_calls' => $open,
        'reports' => count($reports),
        'recent' => array_slice($reports, 0, 5),
        'upcoming' => array_slice(array_values(array_filter($calls,
                        fn($c) => strtoupper((string)$c['status']) !== 'CLOSED')), 0, 5),
        'outstanding' => round($outstanding, 2), 'overdue' => $overdue, 'invoices' => count($inv),
        'requests_open' => $reqOpen,
        // Phase 10 (CVP) Slice 4 — the live "awaiting you" queue.
        'actions' => function_exists('cvp_action_centre') ? cvp_action_centre('CLIENT', portal_partner_id(), 'pcan') : [],
    ];
}

// ============================================================================
//  Asking for the next inspection
//
//  A client may ASK. They cannot create work in our register — a coordinator
//  accepts it and raises the call, because scheduling, pricing and who goes are
//  ours to decide.
// ============================================================================
//  Owner, 6 Dec 2026 — "Client portal shall have access to only their own data … All
//  data related to them shall be autofilled or drop down. Even they cannot see the
//  different vendors in the list … cannot select the executing offices … their call
//  shall come to first contracting office coordinator only." Every list below is read
//  with the partner id from the SESSION (portal_partner_id()), never from the form.

// The client's own OPEN contracts that are still in date — the "contract / order" list.
function portal_req_contracts() {
    $pid = portal_partner_id();
    if (!$pid) return [];
    return portal_try(fn() => ops_all(
        "SELECT id, contract_number, title, end_date, quotation_id, branch_id FROM partner_contracts
         WHERE partner_id = ? AND COALESCE(open_status,'OPEN') = 'OPEN' AND COALESCE(is_active,1) = 1
           AND (COALESCE(end_date,'') = '' OR end_date >= ?)
         ORDER BY id DESC", [$pid, date('Y-m-d')]), []) ?: [];
}
// "What to inspect": each contract's own lines (the lines of the quotation it was made
// from). Description only — never a rate. [contract id => [[id, label], …]].
function portal_req_lines(array $contracts) {
    $out = [];
    foreach ($contracts as $c) {
        $cid = (int)$c['id']; $out[$cid] = [];
        if (!(int)($c['quotation_id'] ?? 0)) continue;
        foreach (portal_try(fn() => ops_all("SELECT id, description, service_type FROM quote_lines WHERE quote_id = ? ORDER BY line_no, id",
                                            [(int)$c['quotation_id']]), []) ?: [] as $l) {
            $lab = trim((string)$l['description']) ?: trim((string)$l['service_type']);
            $out[$cid][] = ['id' => (int)$l['id'], 'label' => $lab !== '' ? $lab : 'Line ' . (count($out[$cid]) + 1)];
        }
    }
    return $out;
}
// "What to inspect" when there is no contract: the company's list of inspection types.
function portal_req_types() {
    $o = function_exists('lk_options_or') ? lk_options_or('inspection_type', INSPECTION_TYPES) : INSPECTION_TYPES;
    unset($o['OTHER']);
    return $o;
}
// The vendors (manufacturers / sites) THIS client has used: on its quotations and their
// sites, on its contracts' quotations, and on its past calls. Nobody else's.
function portal_req_vendor_ids() {
    $pid = portal_partner_id();
    if (!$pid) return [];
    $ids = [];
    $add = function ($sql) use (&$ids, $pid) {
        foreach (portal_try(fn() => ops_all($sql, [$pid]), []) ?: [] as $r) if ((int)$r['v'] > 0) $ids[(int)$r['v']] = true;
    };
    $add("SELECT DISTINCT vendor_id v FROM quotations WHERE client_id = ? AND vendor_id IS NOT NULL");
    $add("SELECT DISTINCT l.vendor_id v FROM quote_locations l JOIN quotations q ON q.id = l.quote_id WHERE q.client_id = ? AND l.vendor_id IS NOT NULL");
    $add("SELECT DISTINCT q.vendor_id v FROM partner_contracts c JOIN quotations q ON q.id = c.quotation_id WHERE c.partner_id = ? AND q.vendor_id IS NOT NULL");
    $add("SELECT DISTINCT vendor_id v FROM calls WHERE client_id = ? AND vendor_id IS NOT NULL");
    return array_keys($ids);
}
function portal_req_vendors() {
    $ids = portal_req_vendor_ids();
    if (!$ids) return [];
    return portal_try(fn() => ops_all(
        "SELECT id, COALESCE(NULLIF(display_name,''), legal_name) name FROM business_partners
         WHERE id IN (" . implode(',', array_map('intval', $ids)) . ") ORDER BY name"), []) ?: [];
}
// That vendor's addresses — [vendor id => [[id, label], …]], only for this client's vendors.
function portal_req_sites($vendorIds = null) {
    $ids = array_values(array_intersect(array_map('intval', (array)($vendorIds ?? portal_req_vendor_ids())), portal_req_vendor_ids()));
    $out = [];
    if (!$ids) return $out;
    foreach (portal_try(fn() => ops_all(
        "SELECT id, partner_id, label, line1, city FROM partner_addresses
         WHERE partner_id IN (" . implode(',', $ids) . ") ORDER BY is_primary DESC, id"), []) ?: [] as $a)
        $out[(int)$a['partner_id']][] = ['id' => (int)$a['id'],
            'label' => trim(implode(', ', array_filter([trim((string)$a['label']), trim((string)$a['line1']), trim((string)$a['city'])]))) ?: 'Address ' . (int)$a['id']];
    return $out;
}
// Who is asking, from the login: the name, and the telephone on the contact record it is linked to.
function portal_req_contact() {
    $u = portal_user();
    if (!$u) return ['name' => '', 'phone' => ''];
    $pc = (int)($u['contact_id'] ?? 0)
        ? portal_try(fn() => ops_one("SELECT name, mobile, phone FROM partner_contacts WHERE id = ? AND partner_id = ?",
                                     [(int)$u['contact_id'], (int)$u['partner_id']]), null) : null;
    return ['name' => (string)(($u['name'] ?? '') ?: ($pc['name'] ?? '')),
            'phone' => (string)(($pc['mobile'] ?? '') ?: ($pc['phone'] ?? ''))];
}
// The office a request goes to: the one holding the contract, else the client's home branch.
function portal_req_office($contract, $partnerId) {
    $o = (int)($contract['branch_id'] ?? 0);
    return $o ?: (int) ops_val("SELECT home_branch_id FROM business_partners WHERE id = ?", [(int)$partnerId]);
}
// The people told about a new request: the coordinators posted to that office; if the
// office has no one with the Coordinator role, its coordinator-level people
// (office_coordinators()). Never the whole company.
function portal_request_recipients($officeId) {
    $officeId = (int)$officeId;
    if (!$officeId) return [];
    $rows = ops_all("SELECT id, first_name, last_name, username, email, role, home_office_id FROM users
                     WHERE is_active = 1 AND home_office_id = ? AND role = 'COORDINATOR' ORDER BY first_name, last_name, username", [$officeId]) ?: [];
    return $rows ?: (function_exists('office_coordinators') ? office_coordinators($officeId) : []);
}

// The requests waiting on the signed-in staff member: not declined, no call yet, routed to
// an office whose request recipients (portal_request_recipients()) include them.
function portal_request_waiting_for_me() {
    $me = function_exists('current_user') ? current_user() : null;
    if (!$me || !portal_can_manage()) return [];
    $rows = portal_try(fn() => ops_all(
        "SELECT r.id, r.subject, COALESCE(r.office_id, p.home_branch_id) office FROM portal_requests r
         LEFT JOIN business_partners p ON p.id = r.partner_id
         WHERE r.status IN ('NEW','ACCEPTED') AND COALESCE(r.call_id,0) = 0
           AND (r.office_id = ? OR (r.office_id IS NULL AND p.home_branch_id = ?))
         ORDER BY r.id", [(int)($me['home_office_id'] ?? 0), (int)($me['home_office_id'] ?? 0)]), []) ?: [];
    if (!$rows) return [];
    $mine = in_array((int)$me['id'], array_map('intval', array_column(portal_request_recipients((int)$me['home_office_id']), 'id')), true);
    return $mine ? $rows : [];
}

function portal_request_create($post) {
    $pid = portal_partner_id();
    $u = portal_user();
    if (!$pid || !$u) return 'Sign in again.';
    // The right is checked HERE as well as on the route, for the same reason
    // portal_call() puts the partner id in the WHERE clause instead of checking
    // it afterwards: a write that defends itself cannot be reached by a door
    // somebody forgets to lock. (The route's portal_need() stays -- it is what
    // gives the user the sentence that tells them who to ask.)
    if (!pcan('request')) return 'Your access here does not include asking for new work. '
        . 'Ask your main contact at ' . portal_client_name() . ' to have it added.';
    // Contract / order — one of this client's own open contracts, or none (new work).
    $ct = null; $cid = (int)($post['contract_id'] ?? 0);
    if ($cid) {
        foreach (portal_req_contracts() as $c) if ((int)$c['id'] === $cid) $ct = $c;
        if (!$ct) return 'Pick one of your own open contracts from the list.';
    }
    // What to inspect — the contract's own line, else an inspection type from the list.
    $subject = ''; $lineId = 0; $itype = '';
    $lines = $ct ? (portal_req_lines([$ct])[$cid] ?? []) : [];
    if ($lines) {
        $want = (int)($post['quote_line_id'] ?? 0);
        foreach ($lines as $l) if ($l['id'] === $want) { $lineId = $want; $subject = $l['label']; }
        if (!$lineId) return 'Pick what is to be inspected from your contract’s list.';
    } else {
        $itype = (string)($post['inspection_type'] ?? '');
        $types = portal_req_types();
        if ($itype === '' || !isset($types[$itype])) return 'Pick what is to be inspected from the list.';
        $subject = (string)$types[$itype];
    }
    //  Owner, 8 Dec 2026 — the product to inspect (Tubes, Pressure vessels …), from the list;
    //  "Other" with the client's own words.
    $piSel = (string)($post['product_item_id'] ?? ''); $piId = 0; $piOther = '';
    if ($piSel === '' && trim((string)($post['product_item_other'] ?? '')) !== '') $piSel = 'OTHER';   // typed, nothing picked
    if ($piSel === 'OTHER') {
        $piOther = mb_substr(trim((string)($post['product_item_other'] ?? '')), 0, 150);
        if ($piOther === '') return 'Type the product to be inspected.';
    } elseif ((int)$piSel > 0 && function_exists('pitem_get') && pitem_get((int)$piSel)) {
        $piId = (int)$piSel;
    } elseif (function_exists('pitem_groups') && pitem_groups()) return 'Pick the product to be inspected from the list (or “Other”).';
    // Vendor — only this client's own vendors, or "+ Add a new vendor" (owner, 8 Dec 2026):
    // the full details, checked as staff check them, waiting for our coordinator.
    $vsel = (string)($post['vendor_id'] ?? ''); $vid = 0; $vother = ''; $nv = null; $nvMatch = [0, ''];
    if ($vsel === 'NEW' && function_exists('preq_new_vendor_from_post')) {
        [$nvErr, $nv] = preq_new_vendor_from_post($post);
        if ($nvErr !== '') return $nvErr;
        $own = preq_own_vendor_dup($nv);
        if ($own !== '') return 'You already have “' . $own . '” — pick it from the ' . Tl('vendor') . ' list instead of adding it again.';
        $nvMatch = preq_master_match($nv);
        $vother = $nv['name'];
    } elseif ($vsel === 'OTHER') {
        $vother = trim((string)($post['vendor_other'] ?? ''));
        if ($vother === '') return 'Type the name of the other ' . Tl('vendor') . '.';
    } elseif ((int)$vsel > 0 && in_array((int)$vsel, portal_req_vendor_ids(), true)) {
        $vid = (int)$vsel;
    } else return 'Pick the ' . Tl('vendor') . ' from the list, or choose “+ Add a new ' . Tl('vendor') . '”.';
    // The documents — checked (and photos compressed) BEFORE anything is saved.
    $docs = [];
    if (function_exists('preq_files_from_upload')) {
        [$docErr, $docs] = preq_files_from_upload($_FILES['docs'] ?? null);
        if ($docErr !== '') return $docErr;
    }
    // Site — one of that vendor's own addresses (optional: a vendor may have none on record).
    $sid = (int)($post['site_address_id'] ?? 0); $siteTxt = '';
    if ($sid) {
        $ok = false;
        foreach ((portal_req_sites($vid ? [$vid] : [])[$vid] ?? []) as $s) if ($s['id'] === $sid) { $ok = true; $siteTxt = $s['label']; }
        if (!$ok) return 'Pick the site from the ' . Tl('vendor') . '’s own addresses.';
    }
    $vname = $vid ? (string) ops_val("SELECT COALESCE(NULLIF(display_name,''), legal_name) FROM business_partners WHERE id = ?", [$vid]) : $vother;
    // The date.
    $wanted = substr(trim((string)($post['wanted_on'] ?? '')), 0, 10);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $wanted) || strtotime($wanted) === false) return 'Pick the date you want it inspected by.';
    if ($wanted < date('Y-m-d')) return 'The date cannot be in the past.';
    $detail = trim((string)($post['detail'] ?? ''));
    $who = portal_req_contact();
    $office = portal_req_office($ct, $pid);
    if ($nv) $siteTxt = trim(implode(', ', array_filter([(string)($nv['line1'] ?? ''), (string)($nv['city'] ?? '')])));
    $site = trim($vname . ($siteTxt !== '' ? ' — ' . $siteTxt : ''));
    if ($piId || $piOther !== '') $subject = trim(($piId ? pitem_label($piId) : $piOther) . ' — ' . $subject, ' —');
    db()->prepare("INSERT INTO portal_requests (partner_id,client_user_id,subject,detail,site,wanted_on,
                   contact_name,contact_phone,status,created_at,contract_id,quote_line_id,inspection_type,
                   vendor_id,vendor_other,site_address_id,office_id) VALUES (?,?,?,?,?,?,?,?,'NEW',?,?,?,?,?,?,?,?)")
        ->execute([$pid, (int)$u['id'], substr($subject, 0, 255), $detail, substr($site, 0, 255), $wanted,
                   substr($who['name'], 0, 150), substr($who['phone'], 0, 60), date('c'),
                   $ct ? $cid : null, $lineId ?: null, $itype, $vid ?: null, substr($vother, 0, 200), $sid ?: null, $office ?: null]);
    $reqId = (int)db()->lastInsertId();
    //  Owner, 8 Dec 2026 — the product, the proposed vendor and its possible match (for our
    //  coordinator only), and the documents.
    if (function_exists('pitem_migrate')) pitem_migrate();
    if (function_exists('preq_migrate')) preq_migrate();
    try {
        db()->prepare("UPDATE portal_requests SET product_item_id=?, product_item_other=? WHERE id=?")->execute([$piId ?: null, $piOther, $reqId]);
        if ($nv) db()->prepare("UPDATE portal_requests SET nv_json=?, nv_status='PENDING', nv_match_id=?, nv_match_by=? WHERE id=?")
            ->execute([json_encode($nv, JSON_UNESCAPED_UNICODE), $nvMatch[0] ?: null, $nvMatch[1], $reqId]);
        if ($docs) preq_files_save($reqId, $docs, (string)($u['email'] ?? ''));
    } catch (Throwable $e) {}
    portal_log('REQUEST', $subject);
    // Tell the desk — ONLY the coordinators of the office holding the contract (else the
    // client's home branch). It also waits in their "Your pending tasks" until arranged.
    // An office with nobody to tell falls back to every coordinator, so it is never lost.
    $to = implode(',', array_filter(array_column(portal_request_recipients($office), 'email')));
    if ($to === '' && function_exists('coordinator_emails')) $to = coordinator_emails();
    if ($to !== '' && function_exists('ops_mail'))
        ops_mail($to, 'Inspection request from ' . portal_client_name(),
            "A client has asked for an inspection through the portal.\n\n"
            . "From: " . $who['name'] . " (" . $u['email'] . ($who['phone'] !== '' ? ', ' . $who['phone'] : '') . ")\n"
            . ($ct ? "Contract: " . $ct['contract_number'] . "\n" : "Contract: none — new work\n")
            . "What: " . $subject . "\n"
            . "Vendor / site: " . ($site !== '' ? $site : '-') . ($vother !== '' ? ' (not yet set up — please add this vendor)' : '') . "\n"
            . ($docs ? count($docs) . " document(s) attached.\n" : '')
            . "Wanted by: " . $wanted . "\n\n"
            . ($detail !== '' ? $detail . "\n\n" : '')
            . "Open the portal register to accept it — the inspection call form opens filled in.\n\n" . app_name(),
            '', 'portal');
    return '';
}

// Turn an accepted request into an actual inspection call, and link the two so
// the client's ask and the resulting work are the same thread. Idempotent: a
// request already linked to a call is never converted twice.
//  Owner, 6 Dec 2026 ("no ₹0 call"): nothing is inserted here any more. Returns
//  [existing call id, error, address of the New inspection call form filled in from the
//  request] — the form's own checks apply (unit rate above 0 and the rest), and the
//  request is linked to the call when the form is saved (call_new_link_origin()).
function portal_request_to_call($r) {
    if (!$r) return [0, 'That request no longer exists.', ''];
    if (!empty($r['call_id'])) return [(int)$r['call_id'], '', '/call?id=' . (int)$r['call_id']]; // already raised — reuse it
    if (function_exists('partner_trade_block') && ($tb = partner_trade_block((int)($r['partner_id'] ?? 0))) !== '')
        return [0, $tb, ''];
    return [0, '', '/call-new?from_request=' . (int)$r['id']];
}
// ============================================================================
//  Staff side — inviting a client, and answering requests
// ============================================================================
function portal_users_for($partnerId) {
    return portal_try(fn() => ops_all(
        "SELECT * FROM client_users WHERE partner_id=? ORDER BY name, id", [(int)$partnerId]));
}
// CP-021 — whose portal people a staff member may see and manage: the clients
// of the same offices the invite list offers (clients_list() limits by the
// client's home branch through partner_office_sql()). Company-wide roles see
// every client; a client with no home branch belongs to nobody and stays
// visible to all, exactly as on the invite list and the client register.
function portal_staff_partner_sql($alias = 'p') {
    if (function_exists('is_master') && is_master()) return '1=1';
    return function_exists('partner_office_sql') ? partner_office_sql($alias . '.home_branch_id') : '1=1';
}
// One portal user, but only if they belong to a client this staff member may
// manage; null otherwise (so a typed id of another office's client is "not found").
function portal_staff_user($id) {
    return portal_try(fn() => ops_one(
        "SELECT cu.*, p.display_name partner_name, p.legal_name
         FROM client_users cu JOIN business_partners p ON p.id = cu.partner_id
         WHERE cu.id = ? AND " . portal_staff_partner_sql('p'), [(int)$id]), null) ?: null;
}
function portal_users_all() {
    return portal_try(fn() => ops_all(
        "SELECT cu.*, COALESCE(p.display_name, p.legal_name) partner_name,
                pc.name contact_name, pc.designation contact_desig
         FROM client_users cu
         LEFT JOIN business_partners p ON p.id = cu.partner_id
         LEFT JOIN partner_contacts pc ON pc.id = cu.contact_id
         WHERE " . portal_staff_partner_sql('p') . "
         ORDER BY partner_name, cu.name"));
}

// Creates the account and returns the one-time link. The password is never
// chosen by us and never e-mailed — the invitee sets their own, so nobody here
// has ever known it.
function portal_invite($partnerId, $email, $name, $contactId = 0) {
    $partnerId = (int)$partnerId; $contactId = (int)$contactId;
    // If a saved contact was chosen, it is the source of truth for who this is —
    // its company, name and address win, so the portal account and the contact
    // on the client record are the same person, not two versions of them.
    if ($contactId > 0) {
        $c = portal_try(fn() => ops_one("SELECT * FROM partner_contacts WHERE id=?", [$contactId]), null);
        if (!$c) return ['err' => 'That contact no longer exists.'];
        $partnerId = (int)$c['partner_id'];
        if (trim((string)($c['email'] ?? '')) === '') return ['err' => 'That contact has no e-mail on the client record — add one first, or type the address.'];
        $email = email_key($c['email']);
        if (trim((string)$name) === '') $name = (string)$c['name'];
    } else {
        $email = email_key($email);
    }
    if (!$partnerId) return ['err' => 'Choose the client company.'];
    //  Batch 3 — the invite asks its OWN authority and its OWN target, rather
    //  than trusting whichever screen called it (invariant I27), and a posted
    //  organisation id is a request, not a permission (invariant I25).
    //
    //  TWO legitimate authorities, because this one function serves two doors:
    //    · STAFF, through the portal register — the established gate for that
    //      screen, reused rather than invented (no new permission).
    //    · A CLIENT'S OWN ADMIN, inviting a colleague — allowed only into THEIR
    //      OWN organisation. Asked here as well as in the calling screen, so a
    //      future caller cannot skip it.
    $mayStaff = function_exists('portal_can_manage') && portal_can_manage();
    $mayOwn   = !$mayStaff && function_exists('cvp_client_is_admin') && cvp_client_is_admin()
                && (int)((function_exists('portal_user') ? (portal_user()['partner_id'] ?? 0) : 0)) === $partnerId;
    if (!$mayStaff && !$mayOwn) return ['err' => 'You cannot give portal access.'];
    if ((int)ops_val("SELECT COUNT(*) FROM business_partners WHERE id=?", [$partnerId]) === 0)
        return ['err' => 'Choose the client company.'];      // same words: no enumeration
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) return ['err' => 'A valid e-mail address is needed.'];
    $exists = portal_try(fn() => ops_val("SELECT COUNT(*) FROM client_users WHERE LOWER(TRIM(email))=?", [$email]), 0);
    if ((int)$exists > 0) return ['err' => 'That address already has portal access.'];
    // Even a typed address is linked back to the client record when it matches a
    // saved contact, so the two lists never drift apart.
    if ($contactId === 0) {
        $match = portal_try(fn() => ops_one("SELECT id FROM partner_contacts WHERE partner_id=? AND LOWER(TRIM(email))=? ORDER BY is_primary DESC, id LIMIT 1", [$partnerId, $email]), null);
        if ($match) $contactId = (int)$match['id'];
    }
    $token = bin2hex(random_bytes(24));
    //  Batch 3 · Q23 — the PHP check above is the courtesy that gives the good
    //  message; the database is what actually decides, so two people inviting the
    //  same address in the same instant produce one account and the loser is told
    //  the truth rather than shown a crash.
    try {
        db()->prepare("INSERT INTO client_users (partner_id,contact_id,email,name,password_hash,is_active,must_change,
                       invite_token,invite_expires,created_by,created_at) VALUES (?,?,?,?,'',1,1,?,?,?,?)")
            ->execute([$partnerId, $contactId ?: null, $email, substr(trim((string)$name), 0, 150), $token,
                       date('c', time() + 7 * 86400), user_name(current_user()), date('c')]);
    } catch (Throwable $e) {
        if (portal_acct_is_duplicate($e)) return ['err' => 'That address already has portal access.'];
        throw $e;
    }
    $newId = (int)db()->lastInsertId();
    portal_link_note(hash('sha256', $token), 'ISSUED', $email);
    return ['id' => $newId, 'token' => $token,
            'link' => portal_base_url() . '/portal/accept?t=' . $token];
}

//  Owner, 7 Dec 2026 (N-18: "the link has expired within 2 to 3 minutes"): every sign-in link's fate is
//  kept in the portal trail (portal_audit) under a short fingerprint of its token — never the token —
//  so a link that no longer works can say exactly why and when: replaced by a newer one, already used,
//  or expired. $hash = sha256 of the token (reset links already store only that).
function portal_link_fp($hash) { return 'h=' . substr((string)$hash, 0, 16); }
function portal_link_note($hash, $event, $email = '') {
    if ((string)$hash === '') return;
    portal_log('LINK_' . $event, portal_link_fp($hash) . ($email !== '' ? ' ' . $email : ''));
}
function portal_link_fate($token) {
    $token = trim((string)$token); if ($token === '') return null;
    return portal_try(fn() => ops_one("SELECT action, at FROM portal_audit WHERE action IN ('LINK_REPLACED','LINK_USED') AND detail LIKE ? ORDER BY id DESC LIMIT 1",
        [portal_link_fp(hash('sha256', $token)) . '%']), null);
}
//  A time a person reads: "07 Dec 2026, 03:10".
function portal_when($iso) { $t = strtotime((string)$iso); return $t ? date('d M Y, H:i', $t) : ''; }
//  Why a link that matches no account does not work — or the old words when nothing is known.
function portal_link_dead_words($token, $fallback, $signin = true) {
    $f = portal_link_fate($token);
    if ($f && $f['action'] === 'LINK_REPLACED') return 'This link was replaced by a newer one on ' . portal_when($f['at']) . ' — open the newest e-mail and use its link.';
    if ($f && $f['action'] === 'LINK_USED') return 'This link was already used on ' . portal_when($f['at']) . ' to set the password — ' . ($signin ? 'sign in with that password, or use “Forgot your password?”.' : 'sign in with that password.');
    return $fallback;
}
//  Expired? Compared as real times, never as text (owner, 7 Dec 2026).
function portal_link_expired($expires) {
    $expires = trim((string)$expires); if ($expires === '') return false;
    $t = strtotime($expires); return $t !== false && $t < time();
}
//  Owner, 7 Dec 2026 (N-18) — what happened to the last sign-in e-mail for this address (invitation,
//  new link or reset), from the Notification log: ['ok' => bool, 'at' => …, 'error' => …] or null.
function portal_mail_status($email) {
    $email = trim((string)$email); if ($email === '') return null;
    return portal_try(fn() => ops_one("SELECT sent_ok, error, created_at, subject FROM email_log WHERE kind='portal_reset' AND (LOWER(to_addr)=? OR subject LIKE ?) ORDER BY id DESC LIMIT 1",
        [strtolower($email), '%→ ' . $email . ']%']), null);
}

// CP-021 — e-mail a fresh sign-in link to the portal person's OWN address,
// through the app's mail function. Sent as a 'portal_reset' message, so the
// e-mail log keeps no copy of the link (lib/ops.php ops_mail(): sign-in links
// are never kept) and it goes out through the accounts sender. Returns whether
// it was sent; the caller tells staff "sent" or "not sent", never the link.
function portal_send_new_link(array $u, $link) {
    if (!function_exists('ops_mail')) return false;
    $who = function_exists('user_name') && function_exists('current_user') && current_user() ? user_name(current_user()) : app_name();
    return (bool)ops_mail((string)$u['email'], app_name() . ' — your new sign-in link for the client portal',
        "Hello " . ((string)($u['name'] ?? '') ?: 'there') . ",\n\n"
        . $who . " at " . app_name() . " has made you a new sign-in link for the client portal.\n"
        . "Your old password no longer works. Open this link within seven days (it works until " . portal_link_until($link) . ") and choose your own password:\n\n"
        . $link . "\n\n"
        . "Nobody at " . app_name() . " knows or chooses your password. If you did not expect this e-mail, reply to let us know.\n",
        '', 'portal_reset');
}

//  Owner, 6 Dec 2026: "Client invited but email does not received" — the invitation link is e-mailed to
//  the person invited (as "send a new sign-in link" already is), through the app's mail, as a
//  'portal_reset' message so the e-mail log keeps no copy of the link. On a test copy it goes where
//  every test e-mail goes. Returns whether it was sent.
function portal_send_invite($clientUserId, $link) {
    if (!function_exists('ops_mail')) return false;
    $u = portal_try(fn() => ops_one("SELECT cu.email, cu.name, COALESCE(bp.display_name, bp.legal_name) org FROM client_users cu LEFT JOIN business_partners bp ON bp.id=cu.partner_id WHERE cu.id=?", [(int)$clientUserId]), null);
    if (!$u || trim((string)$u['email']) === '') return false;
    $who = function_exists('user_name') && function_exists('current_user') && current_user() ? user_name(current_user()) : app_name();
    return (bool)ops_mail((string)$u['email'], app_name() . ' — your invitation to the client portal',
        "Hello " . ((string)($u['name'] ?? '') ?: 'there') . ",\n\n"
        . $who . " at " . app_name() . " has invited you to the client portal" . ((string)($u['org'] ?? '') !== '' ? " for " . $u['org'] : '') . ".\n"
        . "There you can ask for an inspection, follow your inspection calls and read your reports and invoices.\n\n"
        . "Open this link within seven days (it works until " . portal_link_until($link) . ") and choose your own password:\n\n"
        . $link . "\n\n"
        . "Nobody at " . app_name() . " knows or chooses your password. If you did not expect this e-mail, reply to let us know.\n",
        '', 'portal_reset');
}

//  The "works until" time printed in a sign-in e-mail, read from the account the link belongs to.
function portal_link_until($link) {
    $q = []; parse_str((string)parse_url((string)$link, PHP_URL_QUERY), $q); $t = (string)($q['t'] ?? '');
    $x = $t !== '' ? portal_try(fn() => ops_val("SELECT invite_expires FROM client_users WHERE invite_token=?", [$t]), '') : '';
    return portal_when($x ?: date('c', time() + 7 * 86400));
}
function portal_base_url() {
    $base = rtrim((string)setting_get('public_base_url', ''), '/');
    if ($base !== '') return $base;
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    return $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
}

// Why a token cannot be used — '' when it can. Split out from portal_accept()
// so the page can say so on the way IN. An invitation that has already been
// used, or has expired, used to show a perfectly good form that only refused
// once somebody had chosen a password and typed it twice.
// ---- Forgotten password ------------------------------------------------------
// Only a hash of the link's token is stored, so a copy of the database cannot be
// used to take over an account.
function portal_reset_request($email) {
    $email = email_key($email);
    if ($email === '') return;
    $u = portal_try(fn() => ops_one("SELECT * FROM client_users WHERE LOWER(TRIM(email))=? AND is_active=1", [$email]), null);
    if (!$u || !portal_account_allowed($u)) return;
    $token = bin2hex(random_bytes(24)); $until = date('c', time() + 3600);
    try {
        db()->prepare("UPDATE client_users SET reset_hash=?, reset_expires=? WHERE id=?")
            ->execute([hash('sha256', $token), $until, (int) $u['id']]);
    } catch (Throwable $e) { return; }
    if ((string)($u['reset_hash'] ?? '') !== '') portal_link_note((string)$u['reset_hash'], 'REPLACED', (string)$u['email']);
    portal_link_note(hash('sha256', $token), 'ISSUED', (string)$u['email']);
    $link = (function_exists('portal_base_url') ? portal_base_url() : '') . '/portal/reset?t=' . $token;
    if (function_exists('ops_mail'))
        ops_mail((string) $u['email'], app_name() . ' — choose a new password',
            "Hello " . ((string) $u['name'] ?: 'there') . ",\n\nSomeone asked to reset the password for this e-mail address.\n"
            . "To choose a new password, open this link within one hour (it works until " . portal_when($until) . "):\n\n" . $link . "\n\n"
            . "If you ask again, only the newest e-mail's link works.\n\n"
            . "If it was not you, ignore this e-mail — your password has not changed.\n", '', 'portal_reset');
    portal_log('RESET_REQUESTED', (string) $u['email']);
}
function portal_reset_user($token) {
    $token = trim((string) $token);
    if ($token === '') return null;
    return portal_try(fn() => ops_one("SELECT * FROM client_users WHERE reset_hash=? AND reset_hash<>'' AND is_active=1",
        [hash('sha256', $token)]), null);
}
function portal_reset_problem($token) {
    $u = portal_reset_user($token);
    if (!$u) return portal_link_dead_words($token, 'This link is not valid — it may already have been used. Ask for a new one below.') . (portal_link_fate($token) ? ' Or ask for a new one below.' : '');
    if (portal_link_expired($u['reset_expires'])) return 'This link expired on ' . portal_when($u['reset_expires']) . ' — a password link works for one hour. Ask for a new one below.';
    return '';
}
function portal_reset_finish($token, $password, $confirm) {
    $why = portal_reset_problem($token);
    if ($why !== '') return $why;
    $u = portal_reset_user($token);
    if ((string) $password !== (string) $confirm) return 'The two passwords do not match.';
    $why = function_exists('password_problem_text') ? password_problem_text((string) $password, (string) $u['email'], (string) $u['name']) : '';
    if ($why !== '') return $why;
    db()->prepare("UPDATE client_users SET password_hash=?, must_change=0, reset_hash='', reset_expires='' WHERE id=?")
        ->execute([password_hash((string) $password, PASSWORD_DEFAULT), (int) $u['id']]);
    portal_link_note(hash('sha256', trim((string)$token)), 'USED', (string)$u['email']);
    portal_start_session((int) $u['id']);
    portal_log('PASSWORD_RESET', (string) $u['email']);
    return '';
}

function portal_invite_problem($token) {
    $token = trim((string)$token);
    $u = $token === '' ? null : portal_try(fn() => ops_one(
        "SELECT * FROM client_users WHERE invite_token=? AND invite_token<>'' AND is_active=1", [$token]), null);
    if (!$u) return portal_link_dead_words($token, 'That invitation is not valid — it may already have been used. '
                  . 'Ask your contact at ' . app_name() . ' to send a new one.');
    if (portal_link_expired($u['invite_expires']))
        return 'That link expired on ' . portal_when($u['invite_expires']) . ' — it works for seven days. Ask your contact at ' . app_name() . ' for a new one.';
    return '';
}

function portal_accept($token, $password, $confirm) {
    $why = portal_invite_problem($token);
    if ($why !== '') return $why;
    $u = ops_one("SELECT * FROM client_users WHERE invite_token=? AND is_active=1", [trim((string)$token)]);
    if ((string)$password !== (string)$confirm) return 'The two passwords do not match.';
    $why = function_exists('password_problem_text') ? password_problem_text((string)$password, (string)$u['email'], (string)$u['name']) : '';
    if ($why !== '') return $why;
    db()->prepare("UPDATE client_users SET password_hash=?, must_change=0, invite_token='', invite_expires='' WHERE id=?")
        ->execute([password_hash((string)$password, PASSWORD_DEFAULT), (int)$u['id']]);
    portal_link_note(hash('sha256', trim((string)$token)), 'USED', (string)$u['email']);
    portal_start_session((int)$u['id']);
    portal_log('ACCEPTED_INVITE', $u['email']);
    // The one point where the data principal themselves acts — they set their
    // own password and take up the invitation. Record it in the consent
    // register so the DPDP lawful-basis question can be answered from the system
    // rather than from memory.
    if (function_exists('consent_record')) {
        consent_record([
            'subject_kind' => 'PORTAL',
            'subject_id'   => (int)$u['id'],
            'subject_name' => (string)($u['name'] ?: $u['email']),
            'purpose'      => 'Client portal access to their own ' . (function_exists('Tlp') ? Tlp('report') : 'reports'),
            'basis'        => 'CONSENT',
            'given_at'     => date('c'),
            'note'         => 'Recorded automatically when the invitee accepted the invitation and set their own password.',
            'recorded_by'  => 'The person themselves (portal invitation accepted)',
        ]);
    }
    return '';
}

// Point 11 (owner, 17 Nov 2026) — "What clients have asked for" lists only the
// requests of clients this staff member's office looks after: the same rule as
// the portal people register (portal_staff_partner_sql(), CP-021). Company-wide
// roles see every request; a client with no home branch stays visible to all.
// The Directory tile's "new requests" count asks this same function.
//  Owner, 6 Dec 2026 — a request is answered by the office it was routed to (the office
//  holding its contract, else the client's home branch: portal_requests.office_id); an older
//  request with no office recorded follows the client's home branch as before.
function portal_staff_request_sql() {
    if (function_exists('is_master') && is_master()) return '1=1';
    return function_exists('partner_office_sql') ? partner_office_sql('COALESCE(r.office_id, p.home_branch_id)') : '1=1';
}
function portal_requests_all($status = '') {
    $w = "WHERE " . portal_staff_request_sql();
    $a = [];
    if ($status !== '') { $w .= " AND r.status = ?"; $a[] = $status; }
    return portal_try(fn() => ops_all(
        "SELECT r.*, COALESCE(p.display_name, p.legal_name) partner_name
         FROM portal_requests r LEFT JOIN business_partners p ON p.id = r.partner_id
         $w ORDER BY r.id DESC", $a));
}
// One request, but only if it comes from a client this staff member's office
// looks after; null otherwise, so answering or converting another office's
// request by a typed id changes nothing.
function portal_staff_request($id) {
    return portal_try(fn() => ops_one(
        "SELECT r.* FROM portal_requests r LEFT JOIN business_partners p ON p.id = r.partner_id
         WHERE r.id = ? AND " . portal_staff_request_sql(), [(int)$id]), null) ?: null;
}

function portal_can_manage() { return is_master() || can('mod.portal.edit'); }

// ============================================================================
//  Screens — the client's side
//
//  These do NOT go through view(). view() draws the staff layout: the sidebar,
//  the name of whoever is signed in, the module menu. A client must not be
//  within reach of any of that, so the portal renders its own shell — and
//  stamps its own CSRF tokens, which is what view() was doing for the rest of
//  the app.
// ============================================================================
// $nav is false for the pages somebody who is not signed in reaches — there is
// nothing to navigate to yet, and a menu on a sign-in page only advertises what
// is behind it.
function portal_view($name, $vars = [], $nav = true) {
    extract($vars);
    $u = portal_user();
    ob_start();
    require __DIR__ . '/../views/portal/top.php';
    require __DIR__ . "/../views/portal/$name.php";
    require __DIR__ . '/../views/portal/bottom.php';
    echo csrf_stamp_forms((string)ob_get_clean());
}

// The portal is dispatched BEFORE require_login(), which means it is also
// before the application's own CSRF gate. So it carries its own — same token,
// same check, just applied here because nothing downstream will do it.
function portal_csrf_or_die($method) {
    if ($method !== 'POST') return;
    if (csrf_ok($_POST['_csrf'] ?? '')) return;
    http_response_code(400);
    // An oversized upload loses the whole body, token and all, so this gate is
    // where it surfaces. Blaming the form for it sends somebody back to retry
    // the same file.
    $err = (function_exists('upload_post_too_large') && upload_post_too_large())
        ? 'The file you attached is too large to upload — nothing was sent. '
                 . 'The limit is ' . (function_exists('upload_effective_max_mb') ? upload_effective_max_mb() : 12) . ' MB.'
        : 'That form was not sent from this page, or you had been away long enough for it to expire. '
         . 'Open the page again and retype it — nothing was changed.';
    portal_view('message', ['title' => 'Please try that again', 'body' => $err], (bool)portal_user());
    exit;
}

function portal_route($route, $method) {
    portal_csrf_or_die($method);

    // Everything before the gate: the pages somebody who is NOT signed in needs.
    if ($route === 'portal/login') {
        if (!portal_door_open()) portal_off();
        if (portal_user()) redirect('/portal');
        $err = '';
        if ($method === 'POST') {
            $err = portal_login($_POST['email'] ?? '', $_POST['password'] ?? '');
            if ($err === '') redirect('/portal');
        }
        portal_view('login', ['err' => $err], false);
        exit;
    }
    // Forgotten password: a one-hour link to choose a new one. The reply is the
    // same whether or not the address is registered.
    if ($route === 'portal/forgot') {
        if (!portal_door_open()) portal_off();
        $sent = false; $err = '';
        if ($method === 'POST') {
            $ipKey = 'portal-forgot:' . (function_exists('client_ip') ? client_ip() : '');
            $wait = function_exists('login_locked_for') ? login_locked_for($ipKey) : 0;
            if ($wait > 0) $err = 'Too many requests. Try again in ' . $wait . ' minute(s).';
            else {
                if (function_exists('login_fail')) login_fail($ipKey);   // counts requests, not just failures
                portal_reset_request((string) ($_POST['email'] ?? ''));
                $sent = true;
            }
        }
        portal_view('forgot', ['sent' => $sent, 'err' => $err], false);
        exit;
    }
    if ($route === 'portal/reset') {
        if (!portal_door_open()) portal_off();
        $token = (string)($_GET['t'] ?? $_POST['t'] ?? '');
        $err = portal_reset_problem($token);
        $dead = $err !== '';
        if (!$dead && $method === 'POST') {
            $err = portal_reset_finish($token, $_POST['password'] ?? '', $_POST['confirm'] ?? '');
            if ($err === '') redirect('/portal');
        }
        portal_view('reset', ['err' => $err, 'token' => $token, 'dead' => $dead], false);
        exit;
    }
    if ($route === 'portal/accept') {
        if (!portal_door_open()) portal_off();
        $token = (string)($_GET['t'] ?? $_POST['t'] ?? '');
        // Checked on the way in as well as on the way out, so a used or expired
        // link says so straight away rather than after somebody has chosen a
        // password and typed it twice.
        $err = portal_invite_problem($token);
        $dead = $err !== '';
        if (!$dead && $method === 'POST') {
            $err = portal_accept($token, $_POST['password'] ?? '', $_POST['confirm'] ?? '');
            if ($err === '') redirect('/portal');
        }
        portal_view('accept', ['err' => $err, 'token' => $token, 'dead' => $dead], false);
        exit;
    }
    if ($route === 'portal/logout') {
        portal_log('LOGOUT');
        unset($_SESSION['cuid']);
        session_destroy();
        redirect('/portal/login');
    }

    portal_require();
    $u = portal_user();

    switch ($route) {
        case 'portal/plans':   // Slice 3/4/6 — the client's subscription, credit top-ups & payment
            if ($method === 'POST') {
                $party = portal_partner_id(); $who = portal_client_name();
                $pAct = (string)($_POST['action'] ?? '');
                // Phase 3 — cancel my subscription (at period end, or immediately).
                if ($pAct === 'cancel_sub' && function_exists('mkt_sub_cancel')) {
                    [$cok, $cmsg] = mkt_sub_cancel('CLIENT', $party, (string)($_POST['mode'] ?? 'END'));
                    $_SESSION['portal_flash'] = $cmsg; redirect('/portal/plans');
                }
                if ($pAct === 'keep_plan' && function_exists('mkt_plan_change_cancel')) {
                    [, $kmsg] = mkt_plan_change_cancel('CLIENT', $party);
                    $_SESSION['portal_flash'] = $kmsg; redirect('/portal/plans');
                }
                $pack  = $pAct === 'buy_pack';
                $purpose = $pack ? 'PACK' : 'SUB';
                $refId   = $pack ? (int)($_POST['pack_id'] ?? 0) : (int)($_POST['plan_id'] ?? 0);
                $period  = (string)($_POST['period'] ?? 'MONTH');
                $coupon  = (string)($_POST['coupon'] ?? '');
                // Slice 6 — take the money first when Razorpay is configured and there is a
                // price to charge; otherwise (no keys, or a free/promo price) activate now.
                $start = function_exists('mkt_pay_start') ? mkt_pay_start('CLIENT', $party, $purpose, $refId, $period, $who, $coupon) : ['mode' => 'free'];
                if (($start['mode'] ?? '') === 'pay')   redirect('/portal/pay?o=' . (int)$start['row_id']);
                if (($start['mode'] ?? '') === 'error') { $_SESSION['portal_flash'] = $start['msg']; redirect('/portal/plans'); }
                if ($pack && function_exists('mkt_credit_buy'))      { [$bok, $bmsg] = mkt_credit_buy('CLIENT', $party, $refId, $who); $_SESSION['portal_flash'] = $bmsg; }
                elseif (!$pack && function_exists('mkt_plan_change_apply')) { [$ok, $msg] = mkt_plan_change_apply('CLIENT', $party, $refId, $period, $who, $coupon); $_SESSION['portal_flash'] = $ok ? $msg : ['m' => $msg, 't' => 'err']; }
                redirect('/portal/plans');
            }
            portal_view('plans', [
                'plans'        => function_exists('mkt_plans_all') ? mkt_plans_all('CLIENT') : [],
                'current'      => function_exists('mkt_current_plan') ? mkt_current_plan('CLIENT', portal_partner_id()) : null,
                'packs'        => function_exists('mkt_credit_packs_all') ? mkt_credit_packs_all('CLIENT', true) : [],
                'enforce'      => function_exists('mkt_enforce_on') && mkt_enforce_on(),
                'currency'     => function_exists('mkt_currency') ? mkt_currency() : '₹',
                'annualMonths' => function_exists('mkt_annual_months') ? mkt_annual_months() : 10,
                'party'        => portal_partner_id(),
                'payOn'        => function_exists('mkt_pay_configured') && mkt_pay_configured(),
            ]);
            exit;

        case 'portal/reputation':   // Review & Reputation — our payer reputation + report an unfair rating
            $party = portal_partner_id();
            if ($method === 'POST' && (string)($_POST['action'] ?? '') === 'report_rating' && function_exists('cx_rating_dispute_raise')) {
                $rid = (int)($_POST['rating_id'] ?? 0);
                $rt  = function_exists('cx_rating_get') ? cx_rating_get($rid) : null;
                if ($rt && (int)$rt['ratee_party_id'] === (int)$party && strtoupper((string)$rt['direction']) === 'PRO_TO_CLIENT') {
                    $nid = cx_rating_dispute_raise($rid, ['category' => (string)($_POST['category'] ?? 'UNFAIR'), 'detail' => (string)($_POST['detail'] ?? ''),
                        'raised_by_kind' => 'CLIENT', 'raised_by_id' => (int)$party, 'raised_by_name' => portal_client_name(), 'subject' => 'Client reports a professional rating']);
                    portal_flash_set($nid ? 'Reported — the moderation desk will review this rating.' : 'That rating already has an open report.', $nid ? 'ok' : 'err');
                } else portal_flash_set('That rating could not be reported.', 'err');
                redirect('/portal/reputation');
            }
            $about = ops_all("SELECT * FROM cx_ratings WHERE ratee_party_id=? AND direction='PRO_TO_CLIENT' ORDER BY id DESC", [(int)$party]) ?: [];
            foreach ($about as &$rr) { $rr['_disputed'] = (bool) ops_val("SELECT id FROM cx_rating_disputes WHERE rating_id=? AND status IN ('OPEN','UNDER_REVIEW') LIMIT 1", [(int)$rr['id']]); }
            unset($rr);
            portal_view('reputation', [
                'summary'    => function_exists('cx_rating_summary_for_client') ? cx_rating_summary_for_client($party) : [],
                'ratings'    => $about,
                'payLabels'  => function_exists('cx_rating_payment_statuses') ? cx_rating_payment_statuses() : [],
                'categories' => function_exists('cx_rating_dispute_categories') ? cx_rating_dispute_categories() : [],
            ]);
            exit;

        case 'portal/pay':   // Slice 6 — Razorpay checkout for a subscription / credit pack
            $party = portal_partner_id();
            if ($method === 'POST') {
                [$ok, $msg] = function_exists('mkt_pay_verify')
                    ? mkt_pay_verify((string)($_POST['razorpay_order_id'] ?? ''), (string)($_POST['razorpay_payment_id'] ?? ''), (string)($_POST['razorpay_signature'] ?? ''))
                    : [false, 'Payment is not available.'];
                $_SESSION['portal_flash'] = $msg;
                redirect('/portal/plans');
            }
            $row = function_exists('mkt_pay_order') ? mkt_pay_order((int)($_GET['o'] ?? 0), 'CLIENT', $party) : null;
            if (!$row || (string)$row['status'] !== 'PENDING') { portal_flash_set('That payment is no longer available.', 'err'); redirect('/portal/plans'); }
            mkt_pay_render_checkout($row, '/portal/pay', '/portal/plans', mkt_pay_label((string)$row['purpose'], (int)$row['ref_id'], (string)$row['period']));
            exit;

        case 'portal':
            portal_log('DASHBOARD');
            // A marketplace-first client's home IS the hiring home.
            if (function_exists('portal_marketplace_first') && portal_marketplace_first()) redirect('/portal/hiring');
            if (function_exists('cvp_notify_sync')) cvp_notify_sync('CLIENT', portal_partner_id());
            portal_view('dashboard', ['d' => portal_dashboard(),
                'canHire' => function_exists('portal_can_hire') && portal_can_hire(),
                'kpi' => function_exists('connect_kpi_board') ? connect_kpi_board(['audience' => 'client', 'party_id' => portal_partner_id()]) : null]);
            exit;

        // Connect K0+ — the buyer home: search & post at the top, then the live
        // state of this client's hiring (open requirements + who's waiting, contact
        // requests, saved searches). Read-only over the marketplace engines.
        case 'portal/hiring':
            portal_need('market.post', 'the hiring home');
            if (!function_exists('connect_hiring_home') || (function_exists('connect_enabled') && !connect_enabled())) { http_response_code(404); portal_view('notfound'); exit; }
            $party = portal_partner_id();
            if ($method === 'POST') {
                $act = (string)($_POST['action'] ?? '');
                if ($act === 'save_search' && function_exists('connect_hiring_saved_search_save')) {
                    [, $msg] = connect_hiring_saved_search_save($party, (string)($_POST['label'] ?? ''), (string)($_POST['qs'] ?? ''));
                    $_SESSION['portal_flash'] = $msg;
                } elseif ($act === 'del_search' && function_exists('connect_hiring_saved_search_delete')) {
                    connect_hiring_saved_search_delete((int)($_POST['id'] ?? 0), $party);
                    $_SESSION['portal_flash'] = 'Saved search removed.';
                }
                redirect('/portal/hiring');
            }
            portal_view('hiring', ['home' => connect_hiring_home($party), 'client' => portal_client_name()]);
            exit;

        // Phase 10 (CVP) Slice 4 — the client's notification feed.
        case 'portal/alerts':
            if (!function_exists('cvp_notifications')) { http_response_code(404); portal_view('notfound'); exit; }
            cvp_notify_sync('CLIENT', portal_partner_id());
            if ($method === 'POST') {
                if (!empty($_POST['read_all'])) cvp_notify_read_all('CLIENT', portal_partner_id());
                elseif (!empty($_POST['id']))   cvp_notify_read('CLIENT', portal_partner_id(), (int)$_POST['id']);
                redirect('/portal/alerts');
            }
            portal_view('alerts', ['rows' => cvp_notifications('CLIENT', portal_partner_id()), 'events' => CVP_EVENTS]);
            exit;

        case 'portal/calls':
            portal_need('calls', Tlp('call'));
            portal_view('calls', ['rows' => portal_calls()]);
            exit;

        case 'portal/call':
            portal_need('calls', Tlp('call'));
            $c = portal_call((int)($_GET['id'] ?? 0));
            if (!$c) { http_response_code(404); portal_view('notfound'); exit; }
            portal_view('call', ['c' => $c, 'jobs' => portal_jobs((int)$c['id']), 'presence' => portal_site_presence((int)$c['id'])]);
            exit;

        case 'portal/reports':
            portal_need('reports', 'reports');
            portal_view('reports', ['rows' => portal_reports(), 'err' => '']);
            exit;

        // Phase 7 (PDSO): the client sees their deputed personnel, attendance
        // periods and — where permitted — approves the man-day quantity that
        // supports our billing. Read helpers filter to this client's partner id.
        case 'portal/deputations':
            portal_need('deputation', 'deputations');
            if (!function_exists('pdso_portal_deputations')) { portal_view('message', ['title' => 'Deputations', 'body' => 'Deputation is not enabled.']); exit; }
            portal_view('deputations', [
                // DEF-CP-003 — the person's site limit, as on work orders and reports.
                'rows'      => pdso_portal_deputations(portal_partner_id(), portal_site_ids()),
                'approvals' => pdso_portal_approvals(portal_partner_id(), false, portal_site_ids()),
                'canApprove'=> pcan('deputation.approve'),
                'statuses'  => function_exists('pdso_statuses') ? pdso_statuses() : [],
            ]);
            exit;

        case 'portal/dep-gate':
            portal_need('deputation', 'gate passes');
            $jid = (int)($_POST['job_id'] ?? 0); $party = portal_partner_id();
            // Ownership AND the person's site limit (DEF-CP-003): a gate pass is an
            // action on a deployment, so it follows the same rule as the list.
            $owns = $jid > 0 && (int)ops_val("SELECT COUNT(*) FROM jobs j JOIN calls c ON c.id=j.call_id WHERE j.id=? AND c.client_id=? AND " . portal_site_sql('c'), [$jid, $party]) > 0;
            if ($method === 'POST' && $owns && function_exists('mobilization_gate_issue')) {
                if ((string)($_POST['action'] ?? '') === 'revoke') [, $gmsg] = mobilization_gate_revoke($jid, (string)(portal_user()['name'] ?? 'Client'));
                else [, $gmsg] = mobilization_gate_issue($jid, (string)(portal_user()['name'] ?? 'Client'), (string)($_POST['note'] ?? ''));
                $_SESSION['portal_flash'] = $gmsg; portal_log('DEP_GATE', $jid);
            } elseif (!$owns) { portal_flash_set('That deployment is not yours.', 'err'); }
            redirect('/portal/deputations');

        case 'portal/dep-approve':
            portal_need('deputation.approve', 'approving attendance');
            // DEF-CP-003 — an attendance period at a site outside the person's limit
            // does not exist for them: approving it would set the billable quantity
            // of a site they were never given.
            $ap = pdso_portal_approval((int)($_POST['id'] ?? $_GET['id'] ?? 0), portal_partner_id(), portal_site_ids());
            if (!$ap) { http_response_code(404); portal_view('notfound'); exit; }
            if ($method === 'POST' && in_array($ap['status'], ['SUBMITTED','CLIENT_REVIEW'], true)) {
                $decision = ($_POST['decision'] ?? '') === 'APPROVED' ? 'APPROVED' : 'RETURNED';
                $rep = trim((string)($_POST['client_rep'] ?? '')) !== '' ? (string)$_POST['client_rep'] : (string)(portal_user()['name'] ?? 'Client');
                pdso_att_approval_set_status((int)$ap['id'], $decision, $rep, (string)($_POST['comments'] ?? ''));
                portal_log('DEP_APPROVAL', $ap['job_id'] . ':' . $decision);
                $_SESSION['portal_flash'] = $decision === 'APPROVED'
                    ? 'Thank you — the attendance period is approved.'
                    : 'Recorded — the period has been returned to our team with your note.';
            }
            redirect('/portal/deputations');

        // The client's answer to a report we issued. portal_report() is what
        // proves the report belongs to them — rcr_decide() trusts that and does
        // not re-check, so nothing else may call it with an unchecked row.
        case 'portal/report-decision':
            portal_need('reports.decide', 'accepting or rejecting a report');
            $d = portal_report((int)($_POST['id'] ?? $_GET['id'] ?? 0));
            if (!$d) { http_response_code(404); portal_view('notfound'); exit; }
            $err = '';
            if ($method === 'POST') {
                $err = rcr_decide($d, $_POST, portal_user());
                if ($err === '') {
                    $_SESSION['portal_flash'] = ($_POST['decision'] ?? '') === 'ACCEPTED'
                        ? 'Thank you — your acceptance of ' . $d['irn'] . ' is recorded.'
                        : 'Recorded. ' . $d['irn'] . ' is with our team, and they have been told what needs to change.';
                    redirect('/portal/reports');
                }
            }
            portal_view('report_decide', ['d' => $d, 'err' => $err,
                                          'current' => rcr_current($d), 'history' => rcr_history((int)$d['id'])]);
            exit;

        case 'portal/report':
            portal_need('reports', 'reports');
            $d = portal_report((int)($_GET['id'] ?? 0));
            if (!$d) { http_response_code(404); portal_view('notfound'); exit; }
            portal_log('REPORT_OPENED', $d['irn']);
            portal_report_pdf($d);
            exit;

        // ISO/IEC 17020 7.5 and 7.6. The register and the published policy
        // both existed; the client had no way to actually lodge one.
        case 'portal/complaints':
            portal_need('complaint', 'complaints and appeals');
            portal_view('complaints', ['rows' => pcmp_mine()]);
            exit;

        case 'portal/complaint-new':
            portal_need('complaint', 'raising a complaint');
            $err = '';
            if ($method === 'POST') {
                $err = pcmp_create($_POST, portal_user());
                if ($err === '') {
                    $_SESSION['portal_flash'] = 'Thank you — it is recorded and our office has been told. '
                        . 'You will be written to when it has been looked into.';
                    redirect('/portal/complaints');
                }
            }
            portal_view('complaint_new', [
                'err' => $err,
                'appealable' => pcmp_appealable(),
                'jobs' => portal_try(fn() => ops_all(
                    "SELECT j.id, j.job_code, j.scheduled_date FROM jobs j
                     LEFT JOIN calls c ON c.id = j.call_id
                     WHERE c.client_id = ? AND " . portal_site_sql('c') . "
                     ORDER BY j.id DESC LIMIT 100", [portal_partner_id()])),
                'prefill' => $_GET,
            ]);
            exit;

        case 'portal/invoices':
            portal_need('invoices', 'invoices');
            portal_view('invoices', ['rows' => portal_invoices()]);
            exit;

        case 'portal/request':
            // "Ask for a new job" is a right the administrator can withhold
            // (PORTAL_PERMS['request']), and the nav hides the link when it is
            // -- but the ADDRESS was reachable regardless, so an Accounts-only
            // or read-only contact could raise a request by typing it. That is
            // precisely the bug portal_need() exists to prevent; see its note.
            portal_need('request', 'asking us for a new ' . Tl('call'));
            $err = '';
            if ($method === 'POST') {
                $err = portal_request_create($_POST);
                if ($err === '') {
                    $_SESSION['portal_flash'] = 'Thank you — your request is with our coordinators.';
                    redirect('/portal/request');
                }
            }
            //  Owner, 6 Dec 2026 — drop-downs of this client's own data only.
            $rqContracts = portal_req_contracts();
            $rqVendors = portal_req_vendors();
            portal_view('request', ['rows' => portal_requests_mine(), 'err' => $err, 'posted' => $method === 'POST' ? $_POST : [],
                'contracts' => $rqContracts, 'lines' => portal_req_lines($rqContracts), 'types' => portal_req_types(),
                'vendors' => $rqVendors, 'sites' => portal_req_sites(array_column($rqVendors, 'id')), 'who' => portal_req_contact()]);
            exit;

        // Connect K2b — the client posts a technical-manpower requirement to the
        // marketplace and manages who applies. External self-service over the same
        // cx_requirements engine the staff desk uses; scoped to this client's own
        // party (poster_party_id) so a client only ever sees its own postings.
        case 'portal/hire':
            portal_need('market.post', 'posting manpower requirements');
            if (!function_exists('cx_requirement_create') || (function_exists('connect_enabled') && !connect_enabled())) { http_response_code(404); portal_view('notfound'); exit; }
            if ($method === 'GET' && function_exists('cx_req_expiry_sweep_maybe')) cx_req_expiry_sweep_maybe();
            if ($method === 'POST') {
                $party = portal_partner_id();
                $act = (string)($_POST['action'] ?? '');
                // Requirement reuse (§49) — duplicate a previous one, or save/use a template.
                if ($act === 'duplicate' && function_exists('connect_requirement_duplicate')) {
                    $src = function_exists('cx_requirement_get') ? cx_requirement_get((int)($_POST['id'] ?? 0)) : null;
                    if ($src && (int)$src['poster_party_id'] === (int)$party) {
                        $nid = connect_requirement_duplicate((int)$src['id'], $party); // new DRAFT
                        portal_flash_set($nid ? 'Duplicated as a draft with the same details — post it when it is right.' : 'Could not duplicate.', $nid ? 'ok' : 'err');
                    } else portal_flash_set('That requirement is not yours.', 'err');
                    redirect('/portal/hire');
                } elseif ($act === 'save_template' && function_exists('connect_reqtemplate_save_from_requirement')) {
                    $src = function_exists('cx_requirement_get') ? cx_requirement_get((int)($_POST['id'] ?? 0)) : null;
                    if ($src && (int)$src['poster_party_id'] === (int)$party) { [, $tm] = connect_reqtemplate_save_from_requirement($party, (int)$src['id'], (string)($_POST['label'] ?? ''), portal_client_name()); $_SESSION['portal_flash'] = $tm; }
                    redirect('/portal/hire');
                } elseif ($act === 'template_delete' && function_exists('connect_reqtemplate_delete')) {
                    connect_reqtemplate_delete((int)($_POST['id'] ?? 0), $party); $_SESSION['portal_flash'] = 'Template removed.';
                    redirect('/portal/hire');
                } elseif ($act === 'from_template' && function_exists('connect_reqtemplate_create_requirement')) {
                    $nid = connect_reqtemplate_create_requirement((int)($_POST['template_id'] ?? 0), $party, [], true); // post to OPEN
                    $_SESSION['portal_flash'] = $nid ? 'Requirement created from your template and posted.' : 'Could not use that template.';
                    redirect('/portal/hire');
                } elseif (trim((string)($_POST['title'] ?? '')) !== '') {
                    // Marketplace gate — a no-op while enforcement is OFF (open marketplace).
                    if (function_exists('mkt_can_use') && !mkt_can_use('CLIENT', $party, 'posts')) {
                        portal_flash_set((function_exists('mkt_has_access') && !mkt_has_access('CLIENT', $party))
                            ? 'A marketplace plan is needed to post a requirement — see Plans.'
                            : 'You have used all the job posts in your plan this month — upgrade your plan or add a credit pack.', 'err');
                        redirect('/portal/hire');
                    }
                    $in = $_POST; $in['poster_party_id'] = $party; $in['poster_name'] = portal_client_name();
                    cx_requirement_create($in, true); // posted straight to OPEN
                    if (function_exists('mkt_consume')) mkt_consume('CLIENT', $party, 'posts');
                    portal_flash_set('Your requirement is posted and open for applications.');
                    redirect('/portal/hire');
                } else {
                    // An empty title matched none of the branches above, so the page
                    // simply re-rendered and said NOTHING: the client pressed "Post
                    // requirement" and was left believing it had worked. Its four
                    // sibling forms all answer plainly ("Tell us what you need and
                    // where — a line each is enough."), and this is the marketplace's
                    // front door, so silence here is the worst place for it.
                    portal_flash_set('Give the requirement a one-line title — for example '
                        . '"Welding inspector, Ahmedabad, 20 man-days". Nothing was posted.', 'err');
                    redirect('/portal/hire');
                }
            }
            // Guided "post-first" landing — a need typed on the public landing page is
            // stashed in the session and pre-fills the title here (read once, then cleared).
            $prefillTitle = (string)($_SESSION['connect_need'] ?? '');
            unset($_SESSION['connect_need']);
            portal_view('hire', [
                'rows'        => cx_requirements_for_party(portal_partner_id()),
                'templates'   => function_exists('connect_reqtemplates_for') ? connect_reqtemplates_for(portal_partner_id()) : [],
                'sectors'     => function_exists('connect_tx_rows') ? connect_tx_rows('cx_sectors') : [],
                'disciplines' => function_exists('connect_tx_rows') ? connect_tx_rows('cx_disciplines') : [],
                'prefillTitle'=> $prefillTitle,
            ]);
            exit;

        // Connect K0+ — the client SEARCHES the shared professional pool directly
        // (one keyword + filters), sees privacy-safe ranked cards, requests contact
        // (the pro approves) and invites a professional onto one of its OWN open
        // requirements. Gated by the same market.post right that lets a client hire.
        case 'portal/find':
            portal_need('market.post', 'searching the technical-manpower pool');
            if (!function_exists('connect_client_search') || (function_exists('connect_enabled') && !connect_enabled())) { http_response_code(404); portal_view('notfound'); exit; }
            $party = portal_partner_id();
            if ($method === 'POST') {
                $act = (string)($_POST['action'] ?? '');
                if ($act === 'reveal_request' && function_exists('connect_privacy_reveal_request')) {
                    [$rok, $rmsg] = connect_privacy_reveal_request((int)($_POST['pro_id'] ?? 0), $party, portal_client_name());
                    $_SESSION['portal_flash'] = $rmsg;
                    portal_log('CONNECT_REVEAL_REQ', (string)($_POST['pro_id'] ?? ''));
                } elseif ($act === 'save_search' && function_exists('connect_hiring_saved_search_save')) {
                    [, $smsg] = connect_hiring_saved_search_save($party, (string)($_POST['label'] ?? ''), (string)($_POST['qs'] ?? ''));
                    $_SESSION['portal_flash'] = $smsg;
                } elseif ($act === 'bench_add' && function_exists('connect_client_bench_add')) {
                    [, $bmsg] = connect_client_bench_add($party, ['professional_id' => (int)($_POST['pro_id'] ?? 0), 'source' => 'marketplace'], portal_client_name());
                    $_SESSION['portal_flash'] = $bmsg;
                } elseif ($act === 'invite' && function_exists('cx_application_add')) {
                    $rid = (int)($_POST['requirement_id'] ?? 0); $pid = (int)($_POST['pro_id'] ?? 0);
                    $req = function_exists('cx_requirement_get') ? cx_requirement_get($rid) : null;
                    if ($req && (int)$req['poster_party_id'] === (int)$party && $pid && cx_requirement_takes_applicants($req)) {   // only onto the client's OWN job, while it is taking people
                        $nm = (string)ops_val("SELECT name FROM cx_professionals WHERE id=?", [$pid]);
                        $newId = cx_application_add($rid, ['applicant_professional_id' => $pid, 'applicant_name' => $nm]);
                        $_SESSION['portal_flash'] = $newId ? ($nm . ' invited to ' . $req['ref_code'] . '.') : ($nm . ' is already on that requirement.');
                    } else { $_SESSION['portal_flash'] = 'Pick one of your own open requirements to invite to.'; }
                }
                redirect('/portal/find' . (($_POST['qs'] ?? '') !== '' ? '?' . $_POST['qs'] : ''));
            }
            $f = [
                'q'              => (string)($_GET['q'] ?? ''),
                'discipline'     => (string)($_GET['discipline'] ?? ''),
                'work_type'      => (string)($_GET['work_type'] ?? ''),
                'location'       => (string)($_GET['location'] ?? ''),
                'supplier'       => (string)($_GET['supplier'] ?? ''),
                'available_only' => !empty($_GET['available_only']),
            ];
            portal_view('find', [
                'f'           => $f,
                'cards'       => connect_client_search($party, $f),
                'supplier_options' => function_exists('connect_supplier_filter_options') ? connect_supplier_filter_options() : [],
                'disciplines' => function_exists('connect_tx_rows') ? connect_tx_rows('cx_disciplines') : [],
                'work_types'  => function_exists('cx_pro_work_types') ? cx_pro_work_types() : [],
                'open_reqs'   => function_exists('cx_requirements_for_party')
                                    ? array_values(array_filter(cx_requirements_for_party($party), fn($r) => cx_requirement_takes_applicants($r)))
                                    : [],
            ]);
            exit;

        // Connect — a professional's FULL profile, identity-masked. The client sees
        // the whole competence picture (skills, taxonomy, verified certs, projects,
        // verification tier, availability) while name / phone / e-mail stay hidden
        // until the professional approves a contact request or the client engages
        // them. Reuses connect_privacy_resolve; scoped read-only to the pool.
        case 'portal/talent':
            portal_need('market.post', 'viewing a professional profile');
            if (!function_exists('connect_privacy_resolve') || (function_exists('connect_enabled') && !connect_enabled())) { http_response_code(404); portal_view('notfound'); exit; }
            $party = portal_partner_id();
            $proId = (int)($_GET['id'] ?? ($_POST['pro_id'] ?? 0));
            if ($method === 'POST') {
                if ((string)($_POST['action'] ?? '') === 'reveal_request' && function_exists('connect_privacy_reveal_request')) {
                    [, $rmsg] = connect_privacy_reveal_request($proId, $party, portal_client_name());
                    $_SESSION['portal_flash'] = $rmsg; portal_log('CONNECT_REVEAL_REQ', (string)$proId);
                } elseif ((string)($_POST['action'] ?? '') === 'bench_add' && function_exists('connect_client_bench_add')) {
                    [, $bmsg] = connect_client_bench_add($party, ['professional_id' => $proId, 'source' => 'marketplace'], portal_client_name());
                    $_SESSION['portal_flash'] = $bmsg;
                }
                redirect('/portal/talent?id=' . $proId);
            }
            $pro = $proId ? ops_one("SELECT * FROM cx_professionals WHERE id=? AND is_active=1", [$proId]) : null;
            if (!$pro) { http_response_code(404); portal_view('notfound'); exit; }
            $engaged = function_exists('connect_privacy_engaged') && connect_privacy_engaged($proId, $party);
            $view = connect_privacy_resolve($pro, ['party_id' => $party, 'engaged' => $engaged]);
            $pending = (bool)ops_val("SELECT COUNT(*) FROM cx_pro_contact_reveals WHERE pro_id=? AND client_party_id=? AND status='REQUESTED' AND revoked_at=''", [$proId, $party]);
            // Requirement context — when the client arrived from reviewing a
            // requirement's applicants, offer a back link and a direct shortlist
            // (only onto their own requirement, only for this pro's application).
            $ctxReq = null; $ctxApp = null;
            if ((string)($_GET['from'] ?? '') === 'req' && (int)($_GET['rid'] ?? 0) > 0 && function_exists('cx_requirement_get')) {
                $rq = cx_requirement_get((int)$_GET['rid']);
                if ($rq && (int)$rq['poster_party_id'] === (int)$party) {
                    $ctxReq = $rq;
                    $ctxApp = ops_one("SELECT id, status FROM cx_applications WHERE requirement_id=? AND applicant_professional_id=? ORDER BY id DESC LIMIT 1", [(int)$rq['id'], $proId]) ?: null;
                }
            }
            portal_view('talent', [
                'ctx_req' => $ctxReq, 'ctx_app' => $ctxApp,
                'pro'      => $pro,
                'view'     => $view,
                'pending'  => $pending,
                'certs'    => function_exists('connect_cred_certs') ? connect_cred_certs($proId) : [],
                'projects' => function_exists('connect_cred_projects') ? connect_cred_projects($proId) : [],
                'tier'     => function_exists('connect_verify_tier_label') ? connect_verify_tier_label(function_exists('connect_verify_tier_for_professional') ? connect_verify_tier_for_professional($proId) : 'registered') : 'Registered',
                'avail'    => function_exists('connect_availability_status') ? connect_availability_status($proId) : null,
                'open_reqs'=> function_exists('cx_requirements_for_party')
                                  ? array_values(array_filter(cx_requirements_for_party($party), fn($r) => cx_requirement_takes_applicants($r)))
                                  : [],
            ]);
            exit;

        // Connect K0+ — the client's PRIVATE bench / roster (demand-side). Add from
        // the marketplace / previous work / by hand, keep private notes & ratings,
        // rehire onto an open requirement. Scoped to this client's own party.
        case 'portal/roster':
            portal_need('market.post', 'your private bench');
            if (!function_exists('connect_client_bench_list') || (function_exists('connect_enabled') && !connect_enabled())) { http_response_code(404); portal_view('notfound'); exit; }
            $party = portal_partner_id();
            if ($method === 'POST') {
                $act = (string)($_POST['action'] ?? '');
                if ($act === 'add')          [, $m] = connect_client_bench_add($party, $_POST, portal_client_name());
                elseif ($act === 'update')   [, $m] = connect_client_bench_update((int)($_POST['id'] ?? 0), $party, $_POST);
                elseif ($act === 'remove')   { connect_client_bench_remove((int)($_POST['id'] ?? 0), $party); $m = 'Removed from your bench.'; }
                elseif ($act === 'link')     [, $m] = connect_client_bench_link((int)($_POST['id'] ?? 0), $party, (int)($_POST['professional_id'] ?? 0));
                elseif ($act === 'invite' && function_exists('cx_application_add')) {
                    $rid = (int)($_POST['requirement_id'] ?? 0); $pid = (int)($_POST['pro_id'] ?? 0);
                    $req = function_exists('cx_requirement_get') ? cx_requirement_get($rid) : null;
                    if ($req && (int)$req['poster_party_id'] === (int)$party && $pid && cx_requirement_takes_applicants($req)) {
                        $nm = (string)ops_val("SELECT name FROM cx_professionals WHERE id=?", [$pid]);
                        $newId = cx_application_add($rid, ['applicant_professional_id' => $pid, 'applicant_name' => $nm]);
                        $m = $newId ? ($nm . ' invited to ' . $req['ref_code'] . '.') : ($nm . ' is already on that requirement.');
                    } else { $m = 'Pick one of your own open requirements.'; }
                } else { $m = ''; }
                if ($m !== '') $_SESSION['portal_flash'] = $m;
                redirect('/portal/roster');
            }
            portal_view('roster', [
                'bench'     => connect_client_bench_list($party),
                'previous'  => function_exists('connect_client_bench_previous') ? connect_client_bench_previous($party) : [],
                'open_reqs' => function_exists('cx_requirements_for_party')
                                  ? array_values(array_filter(cx_requirements_for_party($party), fn($r) => cx_requirement_takes_applicants($r)))
                                  : [],
            ]);
            exit;

        case 'portal/hire-req':
            portal_need('market.post', 'posting manpower requirements');
            if (!function_exists('cx_requirement_get')) { http_response_code(404); portal_view('notfound'); exit; }
            $req = cx_requirement_get((int)($_GET['id'] ?? $_POST['id'] ?? 0));
            if (!$req || (int)$req['poster_party_id'] !== (int)portal_partner_id()) { http_response_code(404); portal_view('notfound'); exit; }
            if ($method === 'POST') {
                $act = (string)($_POST['action'] ?? '');
                if ($act === 'req_transition') cx_requirement_transition((int)$req['id'], $_POST['to'] ?? '');
                elseif ($act === 'app_transition') {
                    $ap = cx_application_get((int)($_POST['application_id'] ?? 0));
                    if ($ap && (int)$ap['requirement_id'] === (int)$req['id']) cx_application_transition((int)$ap['id'], $_POST['to'] ?? '');
                } elseif ($act === 'award') {
                    $ap = cx_application_get((int)($_POST['application_id'] ?? 0));
                    if ($ap && (int)$ap['requirement_id'] === (int)$req['id']) cx_requirement_award((int)$req['id'], (int)$ap['id']);
                } elseif ($act === 'req_extend' && function_exists('cx_requirement_extend')) {
                    //  Owner, 11 Nov 2026 — keep it open longer.
                    [, $xmsg] = ($_POST['closes_on'] ?? '') !== '' ? cx_requirement_set_closes_on((int)$req['id'], (string)$_POST['closes_on'], portal_client_name())
                                                                  : cx_requirement_extend((int)$req['id'], (int)($_POST['days'] ?? 7), portal_client_name());
                    $_SESSION['portal_flash'] = $xmsg;
                    redirect('/portal/hire-req?id=' . (int)$req['id']);
                } elseif ($act === 'replace_award' && function_exists('cx_requirement_replace')) {
                    //  Owner, 11 Nov 2026 — the awarded person cannot do the job.
                    [, $rmsg] = cx_requirement_replace((int)$req['id'], (int)($_POST['application_id'] ?? 0), $_POST, portal_client_name());
                    $_SESSION['portal_flash'] = $rmsg;
                    redirect('/portal/hire-req?id=' . (int)$req['id']);
                } elseif ($act === 'engage_save' && function_exists('connect_engage_client_save')) {
                    //  Owner, 11 Nov 2026 — the client records what it bought.
                    [, $bmsg] = connect_engage_client_save((int)$req['id'], (int)portal_partner_id(), $_POST, portal_client_name());
                    $_SESSION['portal_flash'] = $bmsg;
                    redirect('/portal/hire-req?id=' . (int)$req['id']);
                } elseif ($act === 'engage_cancel' && function_exists('connect_engage_cancel')) {
                    // Stage 7 — end the booking early (cancel / no-show) with a reason;
                    // the resource frees up and the work surfaces as needing cover.
                    $eng = function_exists('connect_engage_for_requirement') ? connect_engage_for_requirement((int)$req['id']) : null;
                    if ($eng && (int)$eng['id'] === (int)($_POST['engagement_id'] ?? 0)) {
                        [, $emsg] = connect_engage_cancel((int)$eng['id'], (string)($_POST['kind'] ?? 'CANCELLED'), (string)($_POST['reason'] ?? ''), portal_client_name(), (float)($_POST['worked'] ?? 0));
                        $_SESSION['portal_flash'] = $emsg;
                    }
                    redirect('/portal/hire-req?id=' . (int)$req['id']);
                }
                $_SESSION['portal_flash'] = 'Updated.';
                redirect('/portal/hire-req?id=' . (int)$req['id']);
            }
            // K21 — vouchers raised against this posted job's engagement, so the
            // client can review receipts, return for clarification, or approve.
            $engRow = function_exists('connect_engage_for_requirement') ? connect_engage_for_requirement((int)$req['id']) : null;
            portal_view('hire_req', ['req' => $req, 'apps' => cx_applications_for((int)$req['id']),
                'req_next' => CX_REQ_TRANSITIONS[strtoupper((string)$req['status'])] ?? [],
                'eng'      => $engRow,
                'eng_kinds'=> function_exists('connect_engage_cancel_kinds') ? connect_engage_cancel_kinds() : [],
                'eng_bases'=> function_exists('connect_engage_bases') ? connect_engage_bases() : [],
                'replace_candidates' => function_exists('cx_replacement_candidates') && strtoupper((string)$req['status']) === 'AWARDED' ? cx_replacement_candidates((int)$req['id']) : [],
                'eng_lock' => function_exists('connect_engage_client_lock_reason') ? connect_engage_client_lock_reason((int)$req['id']) : '',
                'eng_rate' => ($engRow && (float)$engRow['rate'] > 0) ? (float)$engRow['rate']
                              : (function_exists('connect_bridge_rate') ? connect_bridge_rate($req, cx_application_get((int)($req['awarded_application_id'] ?? 0)) ?: []) : 0),
                'vouchers' => ($engRow && function_exists('connect_engv_for_engagement')) ? connect_engv_for_engagement((int)$engRow['id']) : []]);
            exit;

        case 'portal/bench':   // K18 — the agency manages its OWN bench and supplies people
            $org = function_exists('portal_agency_org') ? portal_agency_org() : null;
            if (!$org || !function_exists('connect_bench_list')) { http_response_code(404); portal_view('notfound'); exit; }
            $orgId = (int)$org['id'];
            if ($method === 'POST') {
                $act = (string)($_POST['action'] ?? '');
                if ($act === 'add')           [$ok, $msg] = connect_bench_add($orgId, $_POST);
                elseif ($act === 'update')    [$ok, $msg] = connect_bench_update((int)($_POST['id'] ?? 0), $orgId, $_POST);
                elseif ($act === 'toggle')    [$ok, $msg] = connect_bench_toggle((int)($_POST['id'] ?? 0), $orgId);
                elseif ($act === 'allocate')  [$ok, $msg] = connect_bench_allocate((int)($_POST['bench_id'] ?? 0), $orgId, (int)($_POST['requirement_id'] ?? 0), 0, (string)($_POST['note'] ?? ''));
                elseif ($act === 'alloc_set') [$ok, $msg] = connect_bench_alloc_set((int)($_POST['alloc_id'] ?? 0), $orgId, (string)($_POST['status'] ?? ''));
                else { $ok = false; $msg = 'Unknown action.'; }
                $_SESSION['portal_flash'] = $msg;
                redirect('/portal/bench');
            }
            $openReqs = [];
            try { $openReqs = ops_all("SELECT id, ref_code, title, status, location FROM cx_requirements
                                       WHERE status IN ('OPEN','SHORTLISTING') ORDER BY id DESC LIMIT 60") ?: []; }
            catch (Throwable $e) {}
            portal_view('bench', [
                'org'     => $org,
                'bench'   => connect_bench_list($orgId, false),
                'summary' => function_exists('connect_bench_summary') ? connect_bench_summary($orgId) : [],
                'allocs'  => function_exists('connect_bench_allocs_for_org') ? connect_bench_allocs_for_org($orgId, false) : [],
                'reqs'    => $openReqs,
                'disciplines' => function_exists('connect_tx_rows') ? connect_tx_rows('cx_disciplines') : [],
            ]);
            exit;

        case 'portal/voucher':   // K21 — the client reviews one voucher on its own posted job
            portal_need('market.vouchers', 'reviewing vouchers');
            if (!function_exists('connect_engv_get')) { http_response_code(404); portal_view('notfound'); exit; }
            $vid = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
            $v = connect_engv_get($vid);
            if (!$v || !connect_engv_owned_by_party($v, portal_partner_id())) { http_response_code(404); portal_view('notfound'); exit; }
            if ($method === 'POST') {
                $act = (string)($_POST['action'] ?? '');
                $who = 'Client · ' . portal_client_name();
                if ($act === 'approve') {
                    [$ok, $msg] = connect_engv_set_status($vid, 'APPROVED', $who);
                    $_SESSION['portal_flash'] = $ok ? 'Voucher approved.' : $msg;
                } elseif ($act === 'return') {
                    [$ok, $msg] = connect_engv_set_status($vid, 'REJECTED', $who, (string)($_POST['note'] ?? ''));
                    $_SESSION['portal_flash'] = $ok ? 'Returned to the inspector for clarification.' : $msg;
                } elseif ($act === 'confirm_paid' && function_exists('connect_engv_confirm')) {
                    [$ok, $msg] = connect_engv_confirm($vid, 'client', $who);
                    $_SESSION['portal_flash'] = $ok ? 'Payment confirmed. The report unlocks once the professional also confirms receipt.' : $msg;
                }
                redirect('/portal/voucher?id=' . $vid);
            }
            $engId = (int)($v['engagement_id'] ?? 0);
            $engTermsRow = $engId ? (ops_one("SELECT reimb_terms, quantity FROM cx_engagements WHERE id=?", [$engId]) ?: []) : [];
            portal_view('voucher', [
                'v'       => $v,
                'lines'   => function_exists('connect_engv_lines') ? connect_engv_lines($vid) : [],
                'heads'   => function_exists('connect_engv_expense_heads') ? connect_engv_expense_heads() : [],
                'files'   => function_exists('connect_engv_files') ? connect_engv_files($vid) : [],
                'reports' => function_exists('connect_engv_reports') ? connect_engv_reports($engId) : [],
                'cleared' => function_exists('connect_engv_engagement_cleared') ? connect_engv_engagement_cleared($engId) : false,
                // The ceilings the client agreed at posting, so the approver checks
                // each claimed head against its limit side by side (guidance, not a block).
                'terms'      => ($engTermsRow && function_exists('connect_reqterms_parse')) ? connect_reqterms_parse($engTermsRow) : [],
                'termLabels' => function_exists('connect_reqterms_heads') ? connect_reqterms_heads() : [],
                'engQty'     => (float)($engTermsRow['quantity'] ?? 0),
            ]);
            exit;

        case 'portal/report-file':   // K21 — serve the inspection report, ONLY once payment is cleared
            portal_need('market.vouchers', 'reviewing vouchers');
            $row = function_exists('connect_engv_report_row') ? connect_engv_report_row((int)($_GET['id'] ?? 0)) : null;
            if (!$row || (int)$row['poster_party_id'] !== (int)portal_partner_id()) { http_response_code(404); echo 'Not found.'; exit; }
            if (!function_exists('connect_engv_engagement_cleared') || !connect_engv_engagement_cleared((int)$row['engagement_id'])) {
                http_response_code(402); echo 'This report is released once the payment is confirmed by both sides.'; exit;
            }
            $bytes = base64_decode((string)$row['file_data']);
            if (function_exists('send_uploaded_file')) { send_uploaded_file($bytes, (string)$row['file_name'], (string)$row['mime']); exit; }
            header('Content-Type: ' . ((string)$row['mime'] ?: 'application/octet-stream'));
            header('Content-Disposition: inline; filename="' . rawurlencode((string)$row['file_name']) . '"');
            echo $bytes; exit;

        case 'portal/voucher-file':   // K21 — serve a receipt on the client's own posted-job voucher
            portal_need('market.vouchers', 'reviewing vouchers');
            $row = function_exists('connect_engv_file_row') ? connect_engv_file_row((int)($_GET['id'] ?? 0)) : null;
            if ($row) { $vv = connect_engv_get((int)$row['voucher_id']);
                if (!$vv || !connect_engv_owned_by_party($vv, portal_partner_id())) $row = null; }
            if (!$row) { http_response_code(404); echo 'Not found.'; exit; }
            $bytes = base64_decode((string)$row['file_data']);
            if (function_exists('send_uploaded_file')) { send_uploaded_file($bytes, (string)$row['file_name'], (string)$row['mime']); exit; }
            header('Content-Type: ' . ((string)$row['mime'] ?: 'application/octet-stream'));
            header('Content-Disposition: inline; filename="' . rawurlencode((string)$row['file_name']) . '"');
            echo $bytes; exit;

        // Phase 10 (CVP) Slice 3: the client sees nonconformities raised to them
        // (marked client-visible) and responds — the same engine loop the vendor
        // portal uses. cvp_issue*/cvp_issues_for are the shared, gated engine.
        case 'portal/issues':
            if (!function_exists('cvp_issues_for')) { http_response_code(404); portal_view('notfound'); exit; }
            portal_need('issues', 'nonconformities');
            portal_view('issues', ['rows' => cvp_issues_for('CLIENT', portal_partner_id())]);
            exit;

        case 'portal/issue':
            if (!function_exists('cvp_issue')) { http_response_code(404); portal_view('notfound'); exit; }
            portal_need('issues', 'nonconformities');
            $n = cvp_issue('CLIENT', portal_partner_id(), (int)($_GET['id'] ?? $_POST['id'] ?? 0));
            if (!$n) { http_response_code(404); portal_view('notfound'); exit; }
            $err = '';
            if ($method === 'POST') {
                $err = cvp_issue_respond('CLIENT', portal_partner_id(), (int)$n['id'], $_POST, (string)(portal_user()['name'] ?? ''));
                if ($err === '') {
                    portal_log('ISSUE_RESPONSE', (string)$n['ref']);
                    $_SESSION['portal_flash'] = 'Thank you — your response to ' . $n['ref'] . ' is recorded and with our team.';
                    redirect('/portal/issues');
                }
            }
            portal_view('issue', ['n' => $n, 'err' => $err,
                'responses' => cvp_issue_responses('CLIENT', (int)$n['id']), 'kinds' => NCDCA_RESPONSE_KINDS]);
            exit;

        // Phase 10 (CVP) Slice 5a — a client org admin manages their own team.
        case 'portal/team':
            if (!function_exists('cvp_client_is_admin') || !cvp_client_is_admin()) { http_response_code(404); portal_view('notfound'); exit; }
            $pid = portal_partner_id(); $err = ''; $invite = null;
            if ($method === 'POST') {
                $act = (string)($_POST['act'] ?? '');
                if ($act === 'invite') {
                    $r = cvp_client_team_invite($pid, $_POST['email'] ?? '', $_POST['name'] ?? '', $_POST['access_expires'] ?? '');
                    if (!empty($r['err'])) $err = $r['err'];
                    else {
                        //  Owner, 7 Dec 2026 — a colleague invited from the portal gets the invitation e-mail too.
                        $invite = $r; $sentT = portal_send_invite((int)$r['id'], (string)$r['link']);
                        $_SESSION['portal_flash'] = 'Invitation created. ' . ($sentT ? 'The invitation e-mail has been sent.' : 'The e-mail could not be sent — give them the link below.') . ' They open it and choose their own password.';
                    }
                } elseif ($act === 'toggle') {
                    $e = cvp_client_team_toggle($pid, (int)($_POST['id'] ?? 0), (int)($u['id'] ?? 0));
                    if ($e !== '') $err = $e; else $_SESSION['portal_flash'] = 'Access updated.';
                } elseif ($act === 'expiry') {
                    $e = cvp_client_team_expiry($pid, (int)($_POST['id'] ?? 0), (string)($_POST['access_expires'] ?? ''));
                    if ($e !== '') $err = $e; else $_SESSION['portal_flash'] = 'Access period updated.';
                }
                if ($err === '') { $_SESSION['portal_team_invite'] = $invite; redirect('/portal/team'); }
            }
            $invite = $_SESSION['portal_team_invite'] ?? $invite; unset($_SESSION['portal_team_invite']);
            portal_view('team', ['rows' => cvp_client_team($pid), 'err' => $err, 'invite' => $invite, 'me' => (int)($u['id'] ?? 0)]);
            exit;

        // Phase 10 (CVP) Slice 5b — the scoped assistant (client's own data only).
        case 'portal/assistant':
            if (!function_exists('cvp_ai_answer')) { http_response_code(404); portal_view('notfound'); exit; }
            $q = ''; $ans = ''; $aerr = '';
            if ($method === 'POST') {
                $q = trim((string)($_POST['q'] ?? ''));
                [$ans, $aerr] = cvp_ai_answer('CLIENT', portal_partner_id(), $q, 'pcan');
                portal_log('ASSISTANT', substr($q, 0, 120));
            }
            portal_view('assistant', ['q' => $q, 'ans' => $ans, 'aerr' => $aerr,
                'available' => cvp_ai_available(),
                'scope' => function_exists('cvp_ai_scope_keys') ? cvp_ai_scope_keys('CLIENT', 'pcan') : ['reports','issues']]);
            exit;

        case 'portal/password':
            $err = ''; $done = false;
            if ($method === 'POST') {
                $new = (string)($_POST['password'] ?? '');
                if ($new !== (string)($_POST['confirm'] ?? '')) $err = 'The two passwords do not match.';
                else {
                    $why = function_exists('password_problem_text')
                         ? password_problem_text($new, (string)$u['email'], (string)$u['name']) : '';
                    if ($why !== '') $err = $why;
                    else {
                        db()->prepare("UPDATE client_users SET password_hash=?, must_change=0 WHERE id=?")
                            ->execute([password_hash($new, PASSWORD_DEFAULT), (int)$u['id']]);
                        portal_log('PASSWORD_CHANGED');
                        $done = true;
                        $u = portal_user_reload();   // must_change is 0 now; the cache still says 1
                    }
                }
            }
            portal_view('password', ['err' => $err, 'done' => $done]);
            exit;
    }

    http_response_code(404);
    portal_view('notfound');
    exit;
}

// portal_user() caches for the request, which is right everywhere except
// immediately after we have changed the row ourselves.
function portal_user_reload() {
    $id = (int)($_SESSION['cuid'] ?? 0);
    if (!$id) return null;
    [$xw, $xa] = function_exists('cvp_access_live_sql') ? cvp_access_live_sql('cu.access_expires') : ['1=1', []];
    return portal_try(fn() => ops_one(
        "SELECT cu.*, p.legal_name, p.display_name
         FROM client_users cu JOIN business_partners p ON p.id = cu.partner_id
         WHERE cu.id = ? AND cu.is_active = 1 AND $xw", array_merge([$id], $xa)), null) ?: null;
}

// ============================================================================
//  Screens — the staff side
// ============================================================================
function ops_portal_admin($route, $method) {
    ops_require(portal_can_manage(), 'Only somebody who manages clients can open the portal register.');

    if ($route === 'portal-users') {
        $invite = null;
        if ($method === 'POST') {
            $r = portal_invite((int)($_POST['partner_id'] ?? 0), $_POST['email'] ?? '', $_POST['name'] ?? '', (int)($_POST['contact_id'] ?? 0));
            if (!empty($r['err'])) flash($r['err'], 'error');
            else {
                $invite = $r;
                $sent = portal_send_invite((int)$r['id'], (string)$r['link']);
                $to = (string)(portal_try(fn() => ops_val("SELECT email FROM client_users WHERE id=?", [(int)$r['id']]), '') ?: '');
                $said = function_exists('mail_outcome_text') ? mail_outcome_text('Invitation e-mail', $to) : '';
                flash('Invitation created. ' . ($said !== '' ? $said . ' ' : '') . 'They open the link and choose their own password — we never choose or e-mail a password. The link is also below, in case the e-mail does not arrive.',
                      $sent ? 'success' : 'warning');
            }
        }
        view('ops/portal_users', [
            'rows' => portal_users_all(), 'clients' => clients_list(),
            'invite' => $invite, 'enabled' => portal_enabled(),
            'requests' => portal_requests_all(), 'base' => portal_base_url(),
            'contactsByPartner' => portal_contacts_by_partner(),
        ]);
        return true;
    }

    if ($route === 'portal-user-perms') {
        $id = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
        // DEF-DIR-005 / CP-021 — only a portal user of a client this staff member
        // may manage; anyone else's id is "not found".
        $u = portal_staff_user($id);
        if (!$u) { http_response_code(404); view('notfound'); return true; }
        if ($method === 'POST') {
            // The form names the client it was drawn for. A save whose person is
            // not of that client is refused whole: that mismatch is exactly what
            // DEF-DIR-005 produced (the staff member's id, another client's user).
            if ((int)($_POST['partner_id'] ?? 0) !== (int)$u['partner_id']) {
                flash('Nothing was saved — that form was not for ' . ($u['name'] ?: $u['email'])
                    . '. Open “Change” on their row again.', 'error');
                redirect('/portal-users');
            }
            portal_perms_save($id, $_POST, (int)$u['partner_id']);
            flash('Access saved for ' . ($u['name'] ?: $u['email']) . '.');
            redirect('/portal-users');
        }
        view('ops/portal_user_perms', ['u' => $u, 'sites' => portal_sites_for((int)$u['partner_id'])]);
        return true;
    }

    if ($route === 'portal-user-toggle' && $method === 'POST') {
        $id = (int)($_POST['id'] ?? 0);
        $u = portal_staff_user($id);   // CP-021 — own office's clients only
        if (!$u) flash('That person is not one of your clients’ portal users.', 'error');
        if ($u) {
            db()->prepare("UPDATE client_users SET is_active=? WHERE id=?")
                ->execute([empty($u['is_active']) ? 1 : 0, $id]);
            flash(empty($u['is_active'])
                ? 'Access restored for ' . $u['email'] . '.'
                : 'Access withdrawn from ' . $u['email'] . '. They cannot sign in again.');
        }
        redirect('/portal-users');
    }

    if ($route === 'portal-user-reinvite' && $method === 'POST') {
        $id = (int)($_POST['id'] ?? 0);
        $u = portal_staff_user($id);   // CP-021 — own office's clients only
        if (!$u) flash('That person is not one of your clients’ portal users.', 'error');
        if ($u) {
            // CP-021 — the link that sets this person's password goes to THEIR
            // OWN e-mail, never onto a staff screen: whoever opens it chooses the
            // password, so showing it to staff let staff become the client.
            $token = bin2hex(random_bytes(24));
            $old = (string)(portal_try(fn() => ops_val("SELECT invite_token FROM client_users WHERE id=?", [$id]), '') ?: '');
            db()->prepare("UPDATE client_users SET invite_token=?, invite_expires=?, password_hash='', must_change=1 WHERE id=?")
                ->execute([$token, date('c', time() + 7 * 86400), $id]);
            if ($old !== '') portal_link_note(hash('sha256', $old), 'REPLACED', (string)$u['email']);
            portal_link_note(hash('sha256', $token), 'ISSUED', (string)$u['email']);
            $sent = portal_send_new_link($u, portal_base_url() . '/portal/accept?t=' . $token);
            if ($sent) flash('A new sign-in link has been sent to ' . $u['email']
                . '. Their old password no longer works.');
            else flash('A new sign-in link was made for ' . $u['email'] . ', but the e-mail could not be sent'
                . ' (check Settings → E-mail). Their old password no longer works. Once e-mail works, press'
                . ' “New link” again, or they can use “Forgot your password?” on the portal sign-in page.', 'error');
        }
        redirect('/portal-users');
    }

    if ($route === 'portal-settings' && $method === 'POST') {
        ops_require(is_master() || is_admin_level(), 'Only an administrator can switch the portal on.');
        setting_set('portal_enabled', !empty($_POST['portal_enabled']) ? '1' : '0');
        flash(portal_enabled()
            ? 'The client portal is on. Nobody can reach it until you invite them.'
            : 'The client portal is off. Every portal address now answers "not found".');
        redirect('/portal-users');
    }

    if ($route === 'portal-request' && $method === 'POST') {
        // Point 11 — only a request from one of this office's clients.
        $r = portal_staff_request((int)($_POST['id'] ?? 0));
        if (!$r) {
            flash('That request is not from one of your office’s clients. Nothing was changed.', 'error');
            redirect('/portal-users');
        }
        $to = (string)($_POST['status'] ?? '');
        if ($r && isset(PORTAL_REQ_STATUS[$to]) && $to !== 'NEW') {
            $reply = trim((string)($_POST['reply'] ?? ''));
            // Declining without a word is the thing that makes a client stop
            // using the portal and go back to telephoning.
            if ($to === 'DECLINED' && $reply === '') {
                flash('Say why. A request declined in silence is why clients stop using a portal.', 'error');
                redirect('/portal-users');
            }
            // "Arranged" now raises the actual call instead of merely recording a
            // status — the coordinator lands on the call ready to complete scope,
            // price and who goes. Raising work needs the calls permission; without
            // it, fall back to Accepted so nothing is lost.
            if ($to === 'CONVERTED') {
                $mayRaise = is_master() || (function_exists('can') && can('mod.calls.view'));
                if (!$mayRaise) {
                    flash('Recorded as accepted — ask a coordinator to raise the ' . Tl('call') . '.', 'error');
                    db()->prepare("UPDATE portal_requests SET status='ACCEPTED', reply=?, handled_by=?, handled_at=? WHERE id=?")
                        ->execute([substr($reply, 0, 1000), user_name(current_user()), date('c'), (int)$r['id']]);
                    redirect('/portal-users');
                }
                [$callId, $err, $formUrl] = portal_request_to_call($r);
                // Refused (a client on hold, DEF-FLOW-007) or failed: nothing is
                // recorded, so the request stays open to be answered again.
                if ($err) { flash($err . ' The request is still open.', 'error'); redirect('/portal-users'); }
                if ($callId) {   // raised already — just record the answer
                    db()->prepare("UPDATE portal_requests SET status='CONVERTED', reply=?, handled_by=?, handled_at=? WHERE id=?")
                        ->execute([substr($reply !== '' ? $reply : (string)($r['reply'] ?? ''), 0, 1000), user_name(current_user()), date('c'), (int)$r['id']]);
                    redirect('/call?id=' . $callId);
                }
                //  Owner, 6 Dec 2026 — no call is made here. The request is "Accepted — being
                //  arranged" and the New inspection call form opens filled in from it; saving
                //  that form makes the call and marks the request Arranged.
                db()->prepare("UPDATE portal_requests SET status='ACCEPTED', reply=?, handled_by=?, handled_at=? WHERE id=?")
                    ->execute([substr($reply !== '' ? $reply : (string)($r['reply'] ?? ''), 0, 1000), user_name(current_user()), date('c'), (int)$r['id']]);
                flash('Request accepted. Complete the ' . Tl('call') . ' below and save it — the request is linked to it when you save.');
                redirect($formUrl);
            }
            db()->prepare("UPDATE portal_requests SET status=?, reply=?, handled_by=?, handled_at=? WHERE id=?")
                ->execute([$to, substr($reply, 0, 1000), user_name(current_user()), date('c'), (int)$r['id']]);
            flash('Recorded: ' . PORTAL_REQ_STATUS[$to] . '.');
        }
        redirect('/portal-users');
    }

    redirect('/portal-users');
    return true;
}

// ============================================================================
//  What a particular person at the client may see and do
//
//  Until now client_users had is_active and nothing else: every named contact
//  at a company saw the same screens. That is wrong in both directions. The
//  purchasing clerk who chases invoices has no business accepting an
//  inspection report on the company's behalf, and the plant QA engineer who
//  should be accepting reports often must not see what anything cost.
//
//  Two axes, because clients ask for two different things:
//
//   1. WHAT they can do — a small set of permissions, not a fixed role. Roles
//      differ too much between a two-person fabricator and a refinery to be
//      hard-coded, so the presets below just tick boxes and every one of them
//      can be adjusted afterwards.
//   2. WHICH SITES it applies to — a plant manager at one works should not see
//      another plant's inspections. Blank means every site, which is what a
//      head-office contact needs.
//
//  Backwards compatibility matters here: an existing client user has no
//  permissions stored, and must NOT silently lose access on upgrade. A blank
//  permission list therefore means "everything", exactly as before, and the
//  admin screen says so rather than showing a row of empty boxes.
// ============================================================================

const PORTAL_PERMS = [
    'calls'              => 'See work orders and visits',
    'reports'            => 'See issued reports and download them',
    'reports.decide'     => 'Accept or reject a report on the company’s behalf',
    'invoices'           => 'See invoices and what is outstanding',
    'request'            => 'Ask for a new job',
    'complaint'          => 'Raise a complaint or an appeal',
    'deputation'         => 'See deputed personnel, attendance and site reports',
    'deputation.approve' => 'Approve or return attendance / timesheet periods',
    'issues'             => 'See nonconformities raised to them and respond',
    'market.post'        => 'Post technical-manpower requirements to the marketplace and manage applications',
    'market.vouchers'    => 'Review vouchers on your own posted jobs — see receipts, return for clarification, approve',
];

// A constant cannot call T(), so the labels that name a business noun are
// re-worded here on the way to the screen. What is in the constant is only the
// fallback, and is kept neutral for that reason.
function portal_perm_labels() {
    $m = PORTAL_PERMS;
    $m['calls']          = 'See ' . Tlp('call') . ' and visits';
    $m['reports']        = 'See issued ' . Tlp('report') . ' and download them';
    $m['reports.decide'] = 'Accept or reject a ' . Tl('report') . ' on the company’s behalf';
    $m['request']        = 'Ask for a new ' . Tl('call');
    return $m;
}

// Starting points, not a cage — every one is editable after it is applied.
const PORTAL_PRESETS = [
    'FULL'       => ['label' => 'Full access — a main contact',
                     'perms' => ['calls','reports','reports.decide','invoices','request','complaint','deputation','deputation.approve']],
    'QUALITY'    => ['label' => 'Quality / technical — accepts reports, sees no money',
                     'perms' => ['calls','reports','reports.decide','request','complaint','deputation']],
    'COMMERCIAL' => ['label' => 'Commercial / purchasing — sees reports and invoices, does not accept reports',
                     'perms' => ['calls','reports','invoices','request','complaint','deputation','deputation.approve']],
    'ACCOUNTS'   => ['label' => 'Accounts — invoices only',
                     'perms' => ['invoices','complaint']],
    'READONLY'   => ['label' => 'Read only — sees everything, changes nothing',
                     'perms' => ['calls','reports','invoices','deputation']],
];

// The permissions this signed-in client user holds. A blank stored value means
// everything, so nobody invited before this existed loses access on upgrade.
function portal_perms() {
    $u = portal_user();
    if (!$u) return [];
    $raw = trim((string)($u['perms'] ?? ''));
    if ($raw === '') return array_keys(PORTAL_PERMS);
    return array_values(array_intersect(array_map('trim', explode(',', $raw)), array_keys(PORTAL_PERMS)));
}

// MILESTONE 6 — which product module each portal permission actually reads.
//
// The client portal is a SECOND front door. It has its own sign-in, its own
// table and its own permissions, and it never passes the staff route gate — so
// none of the enforcement added in M5 reached it. A company that stops paying
// for Reporting kept serving issued reports here, and one that stops paying for
// Money kept showing invoices and ageing. 'reports.decide' is worse than a read:
// it accepts or rejects a report on the company's behalf.
//
// Mapped to ACCESS modules (not product modules) so the owner is resolved by the
// same registry every other gate uses. A key with no module — the marketplace
// ones, governed by connect_enabled() — is deliberately left alone.
const PORTAL_PERM_MODULES = [
    'calls'              => 'calls',        // Operations
    'reports'            => 'idems',        // Inspection reporting
    'reports.decide'     => 'idems',        // Inspection reporting — a WRITE
    'invoices'           => 'invoicing',    // Money
    'request'            => 'calls',        // Operations — asks for a new job
    'complaint'          => 'complaints',   // Operations
    'deputation'         => 'jobs',         // Operations
    'deputation.approve' => 'jobs',         // Operations — a WRITE
    'issues'             => 'ncr',          // Operations
    'market.post'        => 'connect',      // Marketplace — a product module since M9
    'market.vouchers'    => 'connect',      // Marketplace — a product module since M9
];

// Entitlement first, then the person's own permission — the same order the staff
// side uses. A portal user can never hold more than the company has bought.
function pcan($key) {
    if (function_exists('licence_module_live')
        && !licence_module_live(PORTAL_PERM_MODULES[$key] ?? null)) return false;
    return in_array($key, portal_perms(), true);
}

// Refuse rather than hide: hiding a link but leaving the address reachable is
// the bug this whole file exists to avoid. (portal_require() above is the
// sign-in gate; this is the permission gate that runs after it.)
// One flash channel, but WITH a severity -- the staff side has had flash($msg,
// $tag) all along; the portal had a single channel painted green whatever it
// said, so a refusal ("your access does not include...") and a failed payment
// arrived looking like a confirmation. A bare string stays valid and still
// reads as a confirmation, so no existing call site had to change to keep
// working; the ones that report a refusal or a failure now say so.
function portal_flash_set($msg, $tag = 'ok') {
    $_SESSION['portal_flash'] = ['m' => (string)$msg, 't' => $tag === 'err' ? 'err' : 'ok'];
}
/** [message, tag] for the renderer, from either shape, and clears it. */
function portal_flash_take() {
    $f = $_SESSION['portal_flash'] ?? null;
    unset($_SESSION['portal_flash']);
    if (is_array($f)) return [(string)($f['m'] ?? ''), ($f['t'] ?? 'ok') === 'err' ? 'err' : 'ok'];
    return [(string)$f, 'ok'];
}

function portal_need($key, $what = 'that') {
    if (pcan($key)) return;
    portal_flash_set('Your access here does not include ' . $what . '. '
        . 'Ask your main contact at ' . portal_client_name() . ' to have it added.', 'err');
    redirect('/portal');
}

// Which sites this person is limited to. Empty = all of them.
function portal_site_ids() {
    $u = portal_user();
    if (!$u) return [];
    $raw = trim((string)($u['site_ids'] ?? ''));
    if ($raw === '') return [];
    return array_values(array_filter(array_map('intval', explode(',', $raw))));
}

// SQL fragment limiting a query on `calls c` to this person's sites. Returns
// '1=1' when they are not limited, so callers do not need two code paths.
function portal_site_sql($alias = 'c') {
    $ids = portal_site_ids();
    if (!$ids) return '1=1';
    // A call with no site recorded stays visible: an unlocated call must not
    // vanish for everybody who has any site restriction at all.
    return "($alias.site_address_id IS NULL OR $alias.site_address_id IN (" . implode(',', $ids) . '))';
}

// The sites we could offer, for the admin screen.
function portal_sites_for($partnerId) {
    return portal_try(fn() => ops_all(
        "SELECT id, label, line1, city FROM partner_addresses
         WHERE partner_id = ? ORDER BY is_primary DESC, id", [(int)$partnerId]));
}

function portal_perms_save($clientUserId, array $b, $partnerId = 0) {
    $keys = [];
    foreach (array_keys(PORTAL_PERMS) as $k) if (!empty($b['p_' . str_replace('.', '_', $k)])) $keys[] = $k;
    $sites = array_values(array_filter(array_map('intval', (array)($b['site_ids'] ?? []))));
    // DEF-DIR-005 — a site limit can only name this client's own sites.
    if ((int)$partnerId > 0)
        $sites = array_values(array_intersect($sites, array_map('intval', array_column(portal_sites_for((int)$partnerId), 'id'))));
    // Phase 10 (CVP) Slice 5 — org-admin flag + access-expiry (columns added by
    // cvp_migrate; guarded so the save still works before that migrate runs).
    $orgAdmin = !empty($b['is_org_admin']) ? 1 : 0;
    $expires  = substr(trim((string)($b['access_expires'] ?? '')), 0, 10);
    try {
        db()->prepare("UPDATE client_users SET perms=?, site_ids=?, role_preset=?, is_org_admin=?, access_expires=? WHERE id=?")
            ->execute([implode(',', $keys), implode(',', $sites),
                       substr(trim((string)($b['role_preset'] ?? '')), 0, 30), $orgAdmin, $expires, (int)$clientUserId]);
    } catch (Throwable $e) {
        db()->prepare("UPDATE client_users SET perms=?, site_ids=?, role_preset=? WHERE id=?")
            ->execute([implode(',', $keys), implode(',', $sites),
                       substr(trim((string)($b['role_preset'] ?? '')), 0, 30), (int)$clientUserId]);
    }
}

// ============================================================================
//  PHASE 6 · BATCH 3 — THE PORTAL ACCOUNT BOUNDARY (owner decision Q23).
//
//  The boundary was established FROM THE CODE, not assumed. Both login routes
//  resolve an account like this:
//
//      SELECT * FROM client_users WHERE LOWER(email)=? AND is_active=1
//      SELECT * FROM vendor_users WHERE LOWER(email)=? AND is_active=1
//
//  Each takes the FIRST row. So two ACTIVE accounts sharing an address mean the
//  sign-in silently picks one, and the person may land in the wrong company's
//  portal. That is the rule the code already believes; it simply was not
//  enforced. The index makes the database believe it too.
//
//  WHAT THIS IS NOT:
//   · not global — client_users and vendor_users are separate tables behind
//     separate doors, so one person may legitimately hold BOTH a buyer account
//     and a supplier account. Nothing here connects them.
//   · not a person rule — an address is not a human, and no Person record,
//     hub or identity engine is created or implied.
//   · not retrospective — a DEACTIVATED account keeps its address as history.
//     Somebody leaves, their access is switched off, and later the address is
//     re-invited: all three states stay legal.
//
//  The live key is the Batch 1 pattern: the address while the account is ACTIVE,
//  NULL otherwise. Both engines allow unlimited NULLs in a UNIQUE index, so one
//  statement gives identical semantics on SQLite and MariaDB with no driver
//  branch, and deactivating an account releases the address.
// ============================================================================

const PORTAL_ACCT_TABLES = ['client_users' => 'ux_client_users_active_email',
                            'vendor_users' => 'ux_vendor_users_active_email'];

/**
 * THE KEY IS COMPUTED BY THE DATABASE, NOT BY A WRITER.
 *
 * Batch 1 and Batch 2 maintain their live keys in PHP, and Batch 2's adversarial
 * pass recorded the residual that follows from it: a future writer can forget
 * the key, and the row it inserts is then invisible to the constraint. A seed
 * had already done exactly that once.
 *
 * This is a NEW index on a NEW column, so it does not touch either locked batch
 * and can take the stronger form from the start: a GENERATED column. The
 * database derives it from `email` and `is_active` on every write, by anyone, by
 * any path — including a raw INSERT that knows nothing about this rule. There is
 * nothing to remember and nothing to maintain on an is_active flip.
 *
 * Measured on both engines before use: SQLite 3.45.1 and MariaDB 10.11.14 both
 * accept ALTER TABLE ADD COLUMN ... GENERATED ALWAYS AS (...) VIRTUAL, both
 * index it, both reject the duplicate, and both release the address when the
 * account is deactivated.
 */
function portal_acct_migrate() {
    static $doneAt = -1;
    if ($doneAt === db_epoch()) return;
    //  Batch 3 (Gate 3) rule: never run DDL inside a transaction this function
    //  did not open — MariaDB commits implicitly on any DDL. The marker is
    //  deliberately NOT set, so the next call outside a transaction still runs.
    try { if (db()->inTransaction()) return; } catch (Throwable $e) {}
    if (!function_exists('ensure_unique_generated_index')) return;

    //  Q25 · A2 — TRIM as well as LOWER. Without it " user@x.com" and
    //  "user@x.com" computed two different keys, so the database happily held
    //  both: a second account on one address that its owner could never sign in
    //  to, because the sign-in door trims what it is typed and the stored row
    //  did not match. The key the database computes and the key PHP computes
    //  (email_key()) are now the same rule.
    //
    //  An install whose key was built by the older rule is rebuilt automatically
    //  — ensure_unique_generated_index() notices the rule has changed.
    $expr = "CASE WHEN COALESCE(is_active,0)=1 AND TRIM(COALESCE(email,''))<>'' THEN LOWER(TRIM(email)) ELSE NULL END";
    foreach (PORTAL_ACCT_TABLES as $t => $ix) {
        //  No reconciler. Two live accounts on one address cannot be repaired
        //  without deactivating somebody's login, and that is a decision for a
        //  human, not a migration. The guard records DIRTY and says which
        //  address — which is the part that used to be invisible.
        ensure_unique_generated_index($t, 'uq_active_email', $expr, $ix);
    }
    $doneAt = db_epoch();
}

/**
 * Column names on a table, on either engine — generated columns included.
 *
 * A6: this used to ask SQLite's `PRAGMA table_info`, which does not list
 * generated columns. It therefore reported the uniqueness key as missing on
 * every single boot, the ALTER that followed failed as a duplicate, and the
 * UNIQUE INDEX behind it was skipped for the life of the install. The
 * protection was never there and nothing said so.
 */
function t_cols_of($table) {
    return function_exists('table_columns_incl_generated') ? table_columns_incl_generated($table) : [];
}

/** Addresses held by more than one ACTIVE account in one table. */
function portal_acct_duplicates($table = null) {
    $out = [];
    foreach (($table ? [$table] : array_keys(PORTAL_ACCT_TABLES)) as $t) {
        try {
            foreach (ops_all("SELECT uq_active_email AS v, COUNT(*) n FROM $t
                              WHERE uq_active_email IS NOT NULL GROUP BY uq_active_email HAVING COUNT(*) > 1") ?: [] as $r)
                $out[] = ['table' => $t, 'email' => (string)$r['v'], 'rows' => (int)$r['n']];
        } catch (Throwable $e) {}
    }
    return $out;
}

/** Was this exception the database refusing a duplicate account? */
function portal_acct_is_duplicate(Throwable $e) {
    $c = (string)$e->getCode();
    if ($c === '23000' || $c === '23505') return true;
    $m = strtolower($e->getMessage());
    return strpos($m, 'unique') !== false || strpos($m, 'duplicate') !== false;
}
