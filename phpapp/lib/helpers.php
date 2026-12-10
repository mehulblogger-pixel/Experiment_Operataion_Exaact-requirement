<?php
// Shared helpers: escaping, auth, GST logic, choice lists, flash messages.

// Numbers as people in India write them: 5,00,000 · 25,00,000 · 1,23,45,678.90 (lakh / crore grouping).
// A drop-in for number_format($n, $dec) with the default separators. Companies whose currency is not
// the rupee (Settings → currency symbol other than ₹ / Rs / INR) keep the international 500,000 grouping.
// Display only: it never rounds differently from number_format(), so stored amounts are untouched.
function nf($n, $dec = 0) {
    $dec = max(0, (int)$dec);
    $s = number_format(abs((float)$n), $dec, '.', '');
    $neg = (float)$n < 0 && (float)$s != 0.0;
    [$int, $frac] = array_pad(explode('.', $s, 2), 2, '');
    $sym = function_exists('cur_sym') ? cur_sym() : '₹';
    if (in_array(strtoupper(trim($sym)), ['₹', 'RS', 'RS.', 'INR'], true) || $sym === '₹') {
        if (strlen($int) > 3) {
            $head = substr($int, 0, -3);
            $int = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $head) . ',' . substr($int, -3);
        }
    } else {
        $int = preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $int);
    }
    return ($neg ? '-' : '') . $int . ($dec > 0 ? '.' . $frac : '');
}
// A money figure: whole rupees, or two decimals when it has paise (₹7,999.99 stays ₹7,999.99, ₹8,000 stays ₹8,000).
function nfm($n) {
    $v = round((float)$n, 2);
    return nf($v, abs($v - round($v)) >= 0.005 ? 2 : 0);
}

function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
//  Owner, 10 Dec 2026 (V68) — the version tag on the app's own style and script files. The offline
//  helper (sw.js) serves a saved copy of a file first, so after an update a phone showed the OLD
//  screen layout until the next visit. A new version is a new address, so the new files load at once.
function asset_v() { return defined('APP_VERSION') ? '?v=' . rawurlencode(APP_VERSION) : ''; }

// Field-finding #9/#10 — the in-page popup ("embed") framework. A screen opened inside the modal iframe
// carries embed=1 (in the URL) or _embed=1 (stamped into every form on the way out), so it renders bare and,
// crucially, a post-save redirect signals the PARENT page to close the popup and refresh — instead of
// navigating the little iframe. Any existing add/edit screen works in the popup with no change of its own.
function is_embed() { return (($_GET['embed'] ?? $_POST['_embed'] ?? '') === '1'); }
//  A popup that STAYS open while its screen is worked in (owner, 14 Nov 2026 — the quotation's costing,
//  changed role by role without leaving the quotation). Each save reloads the popup on its own screen
//  instead of closing it; the person closes it when done.
function is_embed_stay() { return is_embed() && (($_GET['embed_stay'] ?? $_POST['_embed_stay'] ?? '') === '1'); }

/**
 * The tab the person was on when they pressed the button, if any.
 *
 * Every form inside a tabbed screen carries `_tab` (the panel's slug) and
 * `_tabkey` (that screen's hash key), stamped by the shared tab engine. Without
 * this, a POST redirected to a bare path and the browser landed on panel one —
 * so pressing ANY button on the Offer panel threw the person back to Overview,
 * on every tabbed screen in the product.
 *
 * SANITISED HARD, because the result goes into a Location header: anything but
 * [a-z0-9-] is dropped, so a newline can never be smuggled in to split the
 * header. A value that does not survive that is simply ignored.
 */
function redirect_tab_fragment() {
    $clean = function ($v) {
        $v = strtolower(trim((string) $v));
        $v = preg_replace('~[^a-z0-9-]~', '', $v);
        return substr((string) $v, 0, 40);
    };
    $tab = $clean($_POST['_tab'] ?? '');
    if ($tab === '') return '';
    $key = $clean($_POST['_tabkey'] ?? '') ?: 'tab';
    return '#' . $key . '=' . $tab;
}

//  A download's file name, kept in any language: plain-letter browsers get a
//  readable stand-in, every modern browser the real name (RFC 6266 filename*).
//  "स्पेक EC.txt" downloads as "स्पेक EC.txt", not "________EC.txt".
function download_disposition($name, $type = 'attachment') {
    $name = str_replace(["\r", "\n", '"', '\\', '/'], ' ', trim((string)$name)) ?: 'file';
    $ascii = preg_replace('/_+/', '_', (string)preg_replace('/[^A-Za-z0-9._ -]/u', '_', $name));
    if (trim(str_replace(['_', '.'], '', $ascii)) === '') $ascii = 'file' . (strrpos($name, '.') !== false ? substr($name, strrpos($name, '.')) : '');
    return $type . '; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($name);
}
function redirect($path) {
    //  Put them back on the panel they were working on. Only ever ADDS a
    //  fragment — a caller that already chose one keeps it — and only for a
    //  same-page redirect, so this cannot follow somebody to another screen.
    $path = (string) $path;
    if (strpos($path, '#') === false && ($frag = redirect_tab_fragment()) !== '') $path .= $frag;

    if (function_exists('is_embed_stay') && is_embed_stay() && preg_match('#^/[A-Za-z0-9_-]#', $path)) {
        [$p0, $frag] = array_pad(explode('#', $path, 2), 2, null);
        $p0 .= (strpos($p0, '?') === false ? '?' : '&') . 'embed=1&embed_stay=1';
        header('Location: ' . $p0 . ($frag !== null ? '#' . $frag : '')); exit;
    }
    if (function_exists('is_embed') && is_embed()) {
        // Inside the popup: tell the host to close + refresh (it knows where we ended up), and fall back to
        // navigating the iframe itself if the message can't be posted (opened outside a modal).
        header('Content-Type: text/html; charset=utf-8');
        $j = json_encode((string)$path);
        echo '<!doctype html><meta charset="utf-8"><script>try{parent.postMessage({embedDone:1,url:' . $j . '},"*");}catch(e){location.href=' . $j . ';}</script>';
        exit;
    }
    header("Location: $path"); exit;
}

// Stamp a hidden _embed flag into every form, so a POST from inside the popup is recognised as embedded even
// though it posts to its own action URL (which carries no query string). Mirrors csrf_stamp_forms().
function embed_stamp_forms($html) {
    $stay = function_exists('is_embed_stay') && is_embed_stay();
    $html = preg_replace('/(<form\b[^>]*>)/i', '$1<input type="hidden" name="_embed" value="1">' . ($stay ? '<input type="hidden" name="_embed_stay" value="1">' : ''), (string)$html);
    if ($stay) {
        //  Inside a staying popup: the costing's own links stay in the popup; every other link of ours
        //  opens in the whole window, so the popup never grows a second copy of the app.
        $html = preg_replace_callback('/<a\b([^>]*?)href="(\/[^"]*)"([^>]*)>/i', function ($m) {
            [$all, $pre, $href, $post] = $m;
            if (stripos($pre . $post, 'target=') !== false) return $all;
            // DEF-SAL-015 — the pattern used '#' as its delimiter AND inside it, so it never compiled and
            // every costing link (✎ Edit on a role) opened in the whole window, losing the quotation screen.
            if (preg_match('~^/project-costing(\?|$|#)~', $href)) {
                [$h0, $frag] = array_pad(explode('#', $href, 2), 2, null);
                $h0 .= (strpos($h0, '?') === false ? '?' : '&amp;') . 'embed=1&amp;embed_stay=1';
                return '<a' . $pre . 'href="' . $h0 . ($frag !== null ? '#' . $frag : '') . '"' . $post . '>';
            }
            return '<a' . $pre . 'href="' . $href . '" target="_top"' . $post . '>';
        }, $html);
    }
    return $html;
}

// Back to the screen they were on, when a submission is turned away.
//
// The browser sends the referrer as a full address — http://host/page?id=7 —
// not as a path, so a test for a leading "/" never matches it and the id is
// dropped, landing the person on an empty register instead of the record they
// were working on. Only our own host is honoured, so the header cannot be used
// to bounce somebody off the site.
function redirect_back($fallbackRoute = '') {
    $ref = (string)($_SERVER['HTTP_REFERER'] ?? '');
    $to  = '/' . ltrim($fallbackRoute, '/');
    if ($ref !== '') {
        $p = parse_url($ref);
        // parse_url hands back the host without the port, while HTTP_HOST keeps
        // it — "127.0.0.1" against "127.0.0.1:8801" — so the port is stripped
        // from both before they are compared. Getting this wrong silently sends
        // everybody to the fallback and loses the record they were on.
        $here = preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? ''));
        $sameHost = empty($p['host']) || strcasecmp($p['host'], $here) === 0;
        if ($sameHost && !empty($p['path']))
            $to = $p['path'] . (isset($p['query']) && $p['query'] !== '' ? '?' . $p['query'] : '');
    }
    redirect($to);
}

// --- Flash messages ---
function flash($text, $tag = 'success') {
    $_SESSION['flash'][] = ['text' => $text, 'tag' => $tag];
}
//  Owner, 29 Nov 2026 (Q-4 "Ok"): on a test copy no e-mail leaves, so a message that
//  says one was sent or somebody was notified says so — only when the request that
//  made the message really held a mail back (ops_mail() marks the session), never on
//  the live site. Applied when the messages are shown, because a page often says
//  "e-mail sent" just before it sends it.
function flash_mail_note($text) {
    if (!is_string($text) || stripos($text, 'test copy') !== false || stripos($text, 'could not') !== false) return $text;
    if (!preg_match('/\b(e-?mail(ed)?\b[^.|]*\bsent|sent\b[^.|]*\be-?mail|notified|e-?mailed)\b/i', $text)) return $text;
    return rtrim($text) . ' (test copy — not sent)';
}
function take_flash() {
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    if (!empty($_SESSION['APP_MAIL_HELD']) || !empty($GLOBALS['APP_MAIL_HELD'])) {
        foreach ($f as $i => $m) $f[$i]['text'] = flash_mail_note($m['text'] ?? '');
        unset($_SESSION['APP_MAIL_HELD']);
    }
    return $f;
}

// --- Auth ---
// ============================================================================
//  MILESTONE 13 — A SIGNED-IN IDENTITY BELONGS TO ONE WORKSPACE
//
//  This application gives every company its own database and resolves which one
//  is live per request. current_user() then reads $_SESSION['uid'] against
//  WHATEVER database is live — and nothing tied that uid to the workspace it was
//  issued in. Proven, not assumed: with user id 1 being Alice in one workspace
//  and Bob in another, the same session resolved to Alice on one connection and
//  to Bob on the other.
//
//  That turned any path able to switch the live workspace into a cross-tenant
//  authentication bypass. Two were reachable:
//
//    · signing in with an e-mail belonging to another workspace and a WRONG
//      password — the workspace was switched before the password was checked and
//      was not switched back on failure;
//    · /reset?w=<workspace> — the public password-reset page took the workspace
//      key straight from the query string.
//
//  Both are fixed at their own site as well, but this is the root cause and this
//  is where it is closed: the session records WHICH workspace signed the person
//  in, and current_user() refuses to resolve them anywhere else. Any future code
//  that switches workspace with a stale session now fails closed by default
//  rather than by remembering to.
//
//  Only server-side code that has already authorised the switch stamps the
//  binding — signing in, completing two-factor, and the super-admin's deliberate
//  "open this company" — so an attacker-driven switch can never carry an
//  identity with it.
// ============================================================================
function auth_workspace_key() {
    $t = $GLOBALS['__tenant'] ?? [];
    return strtolower((string) (is_array($t) ? ($t['key'] ?? '') : ''));
}
// Stamp the workspace this session's identity belongs to. Called only where the
// identity itself is being established.
function auth_bind_workspace() {
    $_SESSION['uid_ws'] = auth_workspace_key();
}
// The same rule for any identity a session carries -- staff (uid), client portal
// (cuid), vendor portal (vuid), professional portal (cxpid). Every company's
// sessions live in one store on the server, so a session issued by one company
// must never be honoured by another: a portal user of company A presenting their
// own session at company B's address used to be taken as B's portal user with
// the same row number (audit 2026-10, GAP-049). For a PORTAL identity, no stamp
// counts as the plain single-company install's (key ''), so it is refused on every
// company workspace and nothing changes for a single install. (Staff sessions keep
// the M13 rule in current_user(); see there.)
function auth_bind_identity($slot) {
    $_SESSION[$slot . '_ws'] = auth_workspace_key();
}
function auth_identity_here($slot) {
    return (string)($_SESSION[$slot . '_ws'] ?? '') === auth_workspace_key();
}

function current_user($fresh = false) {
    static $u = null;
    static $forUid = null;
    if (empty($_SESSION['uid'])) { if ($fresh) { $u = null; $forUid = null; } return null; }
    // M13 — the identity was issued in one workspace; it is not valid in another.
    // A staff session with NO stamp is still accepted (the documented M13
    // exception): every sign-in path stamps it, so no request can create one, and
    // the scheduled jobs legitimately act as a staff member inside a company with
    // an unstamped session (appr_as_user from cron). The portals are strict.
    if (isset($_SESSION['uid_ws']) && $_SESSION['uid_ws'] !== auth_workspace_key()) {
        $u = null; $forUid = null;
        return null;
    }
    // Re-resolve when asked to, or when the signed-in uid has changed (tests that
    // switch user, or a re-login within one request). The default path is cached.
    if ($fresh || $u === null || $forUid !== $_SESSION['uid']) {
        $q = db()->prepare("SELECT * FROM users WHERE id = ? AND is_active = 1");
        $q->execute([$_SESSION['uid']]);
        $u = $q->fetch() ?: null;
        $forUid = $_SESSION['uid'];
    }
    return $u;
}
//  THE LEADING SLASH IS THE WHOLE FIX.
//
//  This said redirect('login') — a RELATIVE path. A browser resolves that
//  against the current directory, so it only ever worked for screens at the top
//  level: /calls → /login, by luck rather than design. For a screen with a path
//  in it the answer was wrong, and for one particular family it was fatal:
//
//      /calls                     →  /login                    (worked)
//      /workspace/setup           →  /workspace/login          (does not exist)
//      /workspace/setup/modules   →  /workspace/setup/login    (loops for ever)
//
//  The last one is caught by the cockpit's own route prefix, which requires a
//  login, which redirects to itself — so a signed-out visitor got an infinite
//  redirect instead of a sign-in page. That is why the Features screen, where a
//  workspace turns its modules on and off, could not be reached by anybody whose
//  session had lapsed: UAT 1.6.3, "there is no option to disable or enable any
//  of the modules".
function require_login() { if (!current_user()) redirect('/login'); }
function user_name($u) {
    // Nobody is signed in when this runs from cron or a month-end job, so a
    // null must give a usable word rather than a warning in the middle of a
    // calculation nobody is watching.
    if (!is_array($u)) return 'System';
    $n = trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? ''));
    return $n !== '' ? $n : ($u['username'] ?? 'System');
}

// --- GST helpers ---
const GST_STATES = [
    '01'=>'Jammu & Kashmir','02'=>'Himachal Pradesh','03'=>'Punjab','04'=>'Chandigarh',
    '05'=>'Uttarakhand','06'=>'Haryana','07'=>'Delhi','08'=>'Rajasthan','09'=>'Uttar Pradesh',
    '10'=>'Bihar','11'=>'Sikkim','12'=>'Arunachal Pradesh','13'=>'Nagaland','14'=>'Manipur',
    '15'=>'Mizoram','16'=>'Tripura','17'=>'Meghalaya','18'=>'Assam','19'=>'West Bengal',
    '20'=>'Jharkhand','21'=>'Odisha','22'=>'Chhattisgarh','23'=>'Madhya Pradesh','24'=>'Gujarat',
    '25'=>'Daman & Diu','26'=>'Dadra & Nagar Haveli','27'=>'Maharashtra','28'=>'Andhra Pradesh (Old)',
    '29'=>'Karnataka','30'=>'Goa','31'=>'Lakshadweep','32'=>'Kerala','33'=>'Tamil Nadu',
    '34'=>'Puducherry','35'=>'Andaman & Nicobar','36'=>'Telangana','37'=>'Andhra Pradesh','38'=>'Ladakh',
];
//  Owner test Q-15 (23 Nov 2026): a GSTIN pasted from a certificate, an e-mail or a phone
//  can carry a no-break space, a zero-width space or a dash that the old "remove spaces"
//  missed, so a correct number failed. Everything that is not a letter or a digit is now
//  dropped — a GSTIN never contains anything else.
function clean_gstin($g) { return strtoupper(preg_replace('/[^0-9A-Za-z]+/', '', (string)$g)); }
//  The one example GSTIN shown on screens and in messages. It is made up but passes the
//  real check (the old examples all failed it, so copying one was refused).
const GSTIN_EXAMPLE = '24AAACE1234F1ZC';
function pan_from_gstin($g) {
    $g = clean_gstin($g);
    if (strlen($g) >= 12) {
        $pan = substr($g, 2, 10);
        if (preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/', $pan)) return $pan;
    }
    return '';
}
function state_from_gstin($g) { $g = clean_gstin($g); return lk_options_or('gst_state', GST_STATES)[substr($g, 0, 2)] ?? ''; }
function is_valid_gstin($g) { return (bool)preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', clean_gstin($g)); }
function normalize_name($name) {
    $n = strtolower((string)$name);
    $n = preg_replace('/^m\/?s\.?\s+/', '', $n);
    $n = preg_replace('/[^a-z0-9 ]/', ' ', $n);
    //  Owner, 21 Nov 2026 (Q-02): "Sunrise Valves" and "Sunrise Valves Pvt Ltd" are one
    //  name — the company form words (Pvt Ltd, Private Limited, Ltd, Limited, LLP, Co,
    //  Company, & Co, Inc, Incorporated, Corporation) and punctuation are left out.
    $n = preg_replace('/\b(private|pvt|limited|ltd|llp|company|co|inc|incorporated|corp|corporation)\b/', ' ', $n);
    return trim(preg_replace('/\s+/', ' ', $n));
}
function short_token($name) {
    $first = explode(' ', normalize_name($name))[0] ?? 'PARTNER';
    $t = preg_replace('/[^A-Z0-9]/', '', strtoupper($first));
    return substr($t, 0, 8) ?: 'PARTNER';
}

// --- Choice lists (labels) ---
const CLIENT_TYPES = ['OWNER'=>'Owner / End Client','EPC'=>'EPC Contractor','PMC'=>'PMC / Project Management','CONSULTANT'=>'Consultant','MANUFACTURER'=>'Manufacturer / Supplier','TRADER'=>'Trader / Distributor','SUBVENDOR'=>'Sub-vendor','OTHER'=>'Other'];
const INDUSTRIES = ['POWER'=>'Power / Transmission','RENEWABLE'=>'Renewable (Solar / Wind)','OIL_GAS'=>'Oil & Gas','WATER'=>'Water & Infrastructure','MINING'=>'Mining & Metals','STEEL'=>'Steel','CEMENT'=>'Cement','MANUFACTURING'=>'Manufacturing','INFRA'=>'Infrastructure / Construction','RAIL'=>'Railways','CHEMICAL'=>'Chemical / Fertiliser','OTHER'=>'Other'];
const OWNERSHIP = ['PVT_LTD'=>'Private Limited','PUB_LTD'=>'Public Limited','LLP'=>'LLP','PARTNERSHIP'=>'Partnership','PROPRIETOR'=>'Proprietorship','PSU'=>'Government / PSU','TRUST'=>'Trust / Society','MNC'=>'MNC / Foreign','OTHER'=>'Other'];
// ===========================================================================
//  THE CANONICAL FORM OF AN E-MAIL ADDRESS  (Phase 6 · Batch 3 · Q25 · A2)
//
//  "user@example.com", " USER@example.com" and "user@example.com " are one
//  person. Treated as three, they become three identities: the audit showed a
//  leading space creating a second account that the real owner could never sign
//  in to, because the sign-in door trims what it is given and the stored row
//  does not match.
//
//  Identity comparisons use this. Display keeps whatever the person typed.
//
//  It is deliberately the SAME rule the database applies in its uniqueness keys
//  — LOWER(TRIM(...)) — so PHP and the constraint can never disagree about who
//  is who. PHP's trim() also removes tabs and newlines, which SQL TRIM() does
//  not; that is harmless because every writer normalises through here first and
//  then validates, so a stored address carries no surrounding whitespace at all
//  and the two rules agree on every row we write.
// ===========================================================================
function email_key($e) { return strtolower(trim((string)$e)); }

const STATUSES = ['ACTIVE'=>'Active','INACTIVE'=>'Inactive','ON_HOLD'=>'On hold','BLACKLISTED'=>'Blacklisted','PROSPECT'=>'Prospect'];
const ADDRESS_TYPES = ['REGISTERED'=>'Registered Office','CORPORATE'=>'Corporate Office','BRANCH'=>'Branch Office','PURCHASE'=>'Purchase Office','BILLING'=>'Billing Address','PLANT'=>'Plant','FACTORY'=>'Factory','WAREHOUSE'=>'Warehouse','PROJECT_SITE'=>'Project Site','SITE_OFFICE'=>'Site Office'];
const REG_TYPES = ['GSTIN'=>'GSTIN','PAN'=>'PAN','TAN'=>'TAN','CIN'=>'CIN','MSME'=>'MSME / Udyam','ISO'=>'ISO Certificate','PQ'=>'Pre-Qualification','OTHER'=>'Other'];
const PO_TYPES = ['REGULAR'=>'Regular (fixed value)','OPEN'=>'Open order (no PO / ARC)','ARC'=>'ARC / Rate contract'];
// A PO line is charged in the same units as everything else — see CHARGE_UNITS.
const PO_ITEM_TYPES = ['MANDAY'=>'Man-day','HALF_MANDAY'=>'Half man-day','MANMONTH'=>'Man-month','AUDIT_DAY'=>'Audit day','VISIT'=>'Per visit','LOT'=>'Per lot / lump sum','DOC'=>'Per document','OTHER'=>'Other'];
const REL_TYPES = ['SUBSIDIARY'=>'Subsidiary of','JV'=>'Joint Venture with','CONSORTIUM'=>'Consortium with','EPC_FOR'=>'EPC Contractor for','CONSULTANT_FOR'=>'Consultant for','SUPPLIER_TO'=>'Supplier to','OTHER'=>'Other'];

function partner_name($p) { return $p['display_name'] !== '' ? $p['display_name'] : $p['legal_name']; }
function roles_label($p) {
    $r = [];
    if ($p['is_client']) $r[] = 'Client';
    if ($p['is_vendor']) $r[] = 'Vendor';
    if ($p['is_subcontractor']) $r[] = 'Sub-contractor';
    return $r ? implode(' / ', $r) : '—';
}

// ---------------------------------------------------------------------------
//  One submission, one record
//
//  A form submitted once was being recorded twice. The POST is replayed for
//  reasons that have nothing to do with the person: a double-click, a browser
//  retry when a response is slow, the back button and a refresh, and — the one
//  that caused this — the offline queue re-sending an entry whose reply never
//  arrived even though the server had already saved it. An inspector's expenses
//  appeared as two identical lines.
//
//  So each form carries a one-shot ticket. The first POST spends it; any replay
//  presents a ticket that is already spent and is turned away before the handler
//  runs. A form with no ticket at all — an older page, or a browser with no
//  JavaScript — is let through exactly as before, so nothing that worked stops
//  working.
// ---------------------------------------------------------------------------
function form_tokens_migrate() {
    static $doneAt = -1;
    if ($doneAt === db_epoch()) return; $doneAt = db_epoch();
    try {
        db()->exec("CREATE TABLE IF NOT EXISTS form_tokens (
            token VARCHAR(64) PRIMARY KEY, used_at VARCHAR(30) DEFAULT '')");
    } catch (Throwable $e) {}
}
// True the first time a ticket is presented, false for every replay of it.
function form_token_spend($token) {
    $token = trim((string)$token);
    if ($token === '' || strlen($token) > 64) return true;   // no ticket: behave as before
    try {
        db()->prepare("INSERT INTO form_tokens (token, used_at) VALUES (?, ?)")
            ->execute([$token, date('c')]);
    } catch (Throwable $e) {
        return false;   // primary-key clash: this exact submission has been through already
    }
    // Keep the table from growing without bound; a ticket older than a day
    // cannot be replayed by anything we care about.
    try {
        if (random_int(1, 200) === 1)
            db()->prepare("DELETE FROM form_tokens WHERE used_at < ?")
                ->execute([date('c', time() - 86400)]);
    } catch (Throwable $e) {}
    return true;
}

// ---------------------------------------------------------------------------
//  Cross-site request forgery
//
//  Every screen in this app changes something real: approving a quotation,
//  allotting a contract number, creating a user. Without a token, any page a
//  signed-in person happens to visit can make their own browser do those things
//  — the browser sends the session cookie whatever site asked. Nothing on the
//  screen would look wrong afterwards, because as far as the app is concerned
//  the right person did it.
//
//  The one-shot ticket already on every form is NOT this. That is minted in the
//  browser to stop a submission being recorded twice; anyone can mint one. This
//  token is issued by the server, kept in the session and never leaves it.
//
//  It is stamped into every POST form as the page is written out, rather than
//  by hand in 141 places, so a form added tomorrow is covered without anybody
//  remembering to do anything.
// ---------------------------------------------------------------------------
function csrf_token() {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
// ---------------------------------------------------------------------------
//  Keeping what somebody typed when a submit is refused
//
//  Reported from a real test: a lead form was filled in, the submit was refused
//  because the session had expired, and the screen came back EMPTY. Everything
//  typed was gone. The message even said "nothing was changed", which was true
//  about the database and a lie about the person's afternoon.
//
//  Losing somebody's typing is the rudest thing software does. So a refused POST
//  is stashed for exactly one page load and the form fills itself back in.
//  One load only, so a later visit to the same form is genuinely blank.
// ---------------------------------------------------------------------------
function form_stash($route, array $post) {
    if (session_status() === PHP_SESSION_NONE) return;
    unset($post['_csrf'], $post['_ticket'], $post['password'], $post['password2'], $post['new_password']);
    $_SESSION['form_retry'] = ['route' => trim((string)$route, '/'), 'at' => time(), 'data' => $post];
}

// Loaded once per page and cleared from the session immediately, so a refresh
// does not resurrect old typing. Both readers below go through this.
function form_retry_data() {
    static $mine = null;
    if ($mine !== null) return $mine;
    $mine = [];
    $r = $_SESSION['form_retry'] ?? null;
    if (is_array($r) && (time() - (int)($r['at'] ?? 0)) < 900) {
        $here = trim((string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/');
        if ($here === (string)($r['route'] ?? '')) $mine = (array)($r['data'] ?? []);
    }
    unset($_SESSION['form_retry']);
    return $mine;
}

// What was typed, if this page is the one we were just bounced from.
function form_old($name, $default = '') {
    $d = form_retry_data();
    if (!array_key_exists($name, $d)) return $default;
    return is_array($d[$name]) ? $d[$name] : (string)$d[$name];
}

// True when this page is a retry, so the screen can say so rather than leaving
// somebody wondering why the boxes are already full.
function form_is_retry() { return form_retry_data() !== []; }

function csrf_ok($token) {
    $have = $_SESSION['csrf'] ?? '';
    return $have !== '' && is_string($token) && hash_equals($have, $token);
}
// Add the hidden field to every POST form in a rendered page.
function csrf_stamp_forms($html) {
    $field = '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
    $out = preg_replace_callback(
        '/<form\b[^>]*>/i',
        function ($m) use ($field) {
            // GET forms (search, filters) change nothing and need no token.
            if (!preg_match('/method\s*=\s*["\']?post["\']?/i', $m[0])) return $m[0];
            return $m[0] . $field;
        },
        $html
    );
    // On a very large page the matcher can give up and return null. A page that
    // saves nothing is bad; a blank page is worse, so the original is sent.
    return $out === null ? $html : $out;
}

// ---------------------------------------------------------------------------
//  Slowing down password guessing
//
//  Failed sign-ins were recorded but never limited, so a password could be
//  guessed as fast as the server would answer. Five wrong tries and that
//  username rests for fifteen minutes. Counted per username rather than per
//  browser, because the browser is the attacker's to change.
// ---------------------------------------------------------------------------
const LOGIN_MAX_TRIES = 5;
const LOGIN_LOCK_MIN  = 15;
function login_attempts_migrate() {
    static $doneAt = -1; if ($doneAt === db_epoch()) return; $doneAt = db_epoch();
    try { db()->exec("CREATE TABLE IF NOT EXISTS login_attempts (
        username VARCHAR(150) PRIMARY KEY, tries INT DEFAULT 0, last_at VARCHAR(30) DEFAULT '')"); }
    catch (Throwable $e) {}
}
function login_row($username) {
    login_attempts_migrate();
    try { return ops_one("SELECT * FROM login_attempts WHERE username=?", [$username]); }
    catch (Throwable $e) { return null; }
}
// Minutes still to wait, or 0 when the account may try again.
function login_locked_for($username) {
    $r = login_row($username);
    if (!$r || (int)$r['tries'] < LOGIN_MAX_TRIES) return 0;
    $since = (time() - strtotime((string)$r['last_at'])) / 60;
    $left  = (int)ceil(LOGIN_LOCK_MIN - $since);
    return $left > 0 ? $left : 0;
}
function login_allowed($username) { return login_locked_for($username) === 0; }
// Record a failure; returns the minutes the account is now resting for, if any.
function login_fail($username) {
    $username = substr(trim($username), 0, 150);
    if ($username === '') return 0;
    login_attempts_migrate();
    $r = login_row($username);
    // Already resting: a try during the lock is refused but does not restart
    // it. Otherwise every attempt pushed the end back another 15 minutes and
    // a person who kept trying (even with the right password) never got in.
    $left = login_locked_for($username);
    if ($left > 0) return $left;
    try {
        if (!$r) db()->prepare("INSERT INTO login_attempts (username,tries,last_at) VALUES (?,1,?)")
                     ->execute([$username, date('c')]);
        else {
            // A lock that has already run its course starts the count again.
            $tries = login_locked_for($username) === 0 && (int)$r['tries'] >= LOGIN_MAX_TRIES ? 1 : (int)$r['tries'] + 1;
            db()->prepare("UPDATE login_attempts SET tries=?, last_at=? WHERE username=?")
                ->execute([$tries, date('c'), $username]);
        }
    } catch (Throwable $e) {}
    return login_locked_for($username);
}
function login_clear($username) {
    login_attempts_migrate();
    try { db()->prepare("DELETE FROM login_attempts WHERE username=?")->execute([$username]); }
    catch (Throwable $e) {}
}

// ---------------------------------------------------------------------------
//  Serving a file somebody uploaded
//
//  Uploads never touch the disk — they are held in the database — so an uploaded
//  .php can never be executed. But they were being served back with whatever
//  content type the uploader's browser claimed, and shown inline. Upload an HTML
//  page or an SVG and it would render inside this site, able to act as whoever
//  opened it. So: a short list of types that are safe to display, everything
//  else downloaded rather than rendered, and never the uploader's word for it.
// ---------------------------------------------------------------------------
const SAFE_INLINE_MIME = [
    'image/jpeg' => 1, 'image/png' => 1, 'image/gif' => 1, 'image/webp' => 1,
    'image/bmp'  => 1, 'application/pdf' => 1, 'text/plain' => 1,
];
function send_uploaded_file($bytes, $name, $mime) {
    $mime = strtolower(trim((string)$mime));
    $safe = isset(SAFE_INLINE_MIME[$mime]);
    $name = preg_replace('/[^A-Za-z0-9._\- ]/', '_', (string)$name) ?: 'file';
    // nosniff matters most here: without it a browser may decide a "text/plain"
    // file full of markup is really HTML and run it.
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: ' . ($safe ? $mime : 'application/octet-stream'));
    header('Content-Disposition: ' . ($safe ? 'inline' : 'attachment') . '; filename="' . $name . '"');
    header('Content-Security-Policy: default-src \'none\'; sandbox');
    echo $bytes;
}

// ============================================================================
//  A PICKER THAT IS EMPTY MUST SAY SO                                   (R-23)
// ============================================================================
//  The owner's UAT A2/A7: "Business-unit and department pickers do not fetch
//  their lists." They fetch them correctly — the lists were simply empty on a
//  fresh install, and the form said nothing. A dropdown containing only "—",
//  with no explanation and no way out, reads as broken software rather than as
//  "nobody has set this up yet", and there is no way to tell the difference
//  from the screen.
//
//  user_form.php already did the right thing ("Missing one? Add it to the X
//  master and it appears here"). This is that, in one place, so the next form
//  does not have to remember — which is the same disease as the 277 hand-typed
//  breadcrumbs, in miniature.
//
//  $count  how many options the picker has
//  $what   what they are, in the user's words ("departments")
//  $url    where they are managed
//  $link   what to call that screen
function picker_hint($count, $what, $url, $link) {
    $e = fn($x) => htmlspecialchars((string)$x, ENT_QUOTES, 'UTF-8');
    if ((int)$count > 0) {
        return '<small class="muted">Missing one? Add it to the <a href="' . $e($url) . '">'
             . $e($link) . '</a> and it appears here.</small>';
    }
    //  Empty is the case that mattered: louder, and it names the action rather
    //  than the screen, because somebody meeting this has not set the list up
    //  and does not yet know what that screen is called.
    return '<small class="msg msg-warning" style="display:block;margin-top:4px;padding:6px 8px">'
         . 'No ' . $e($what) . ' have been set up yet — '
         . '<a href="' . $e($url) . '"><strong>add the first one</strong></a>, '
         . 'then come back and it will be here.</small>';
}

//  Security (owner's OK, 9 Dec 2026): which real file a public "assets/…" or "sw.js" address may
//  serve. Only a real file INSIDE the app's assets/ folder (or sw.js itself), of a known
//  picture / script / style / font type. Anything with ".." or a backslash is refused, so
//  "?r=assets/../config.local.php" can never hand out settings or code again (before this, the
//  check only asked "somewhere inside the app folder?"). Returns [path, content type] or ['', ''].
function asset_file_for_route($route, $appDir) {
    static $types = ['js' => 'application/javascript', 'css' => 'text/css', 'png' => 'image/png', 'jpg' => 'image/jpeg',
                     'jpeg' => 'image/jpeg', 'svg' => 'image/svg+xml', 'woff' => 'font/woff', 'woff2' => 'font/woff2'];
    $route = (string) $route;
    $file = false;
    if ($route === 'sw.js') {
        $file = realpath($appDir . '/sw.js');
    } elseif (strpos($route, 'assets/') === 0 && strpbrk($route, "\\\0%") === false && strpos($route, '..') === false) {
        $base = realpath($appDir . '/assets');
        $real = realpath($appDir . '/' . $route);
        if ($base && $real && strpos($real, $base . DIRECTORY_SEPARATOR) === 0) $file = $real;
    }
    if (!$file || !is_file($file)) return ['', ''];
    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    return isset($types[$ext]) ? [$file, $types[$ext]] : ['', ''];
}
