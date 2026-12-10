<?php
// The session cookie is the only thing standing between a stolen browser tab and
// somebody else's account, so it is locked down before the session is opened:
// unreadable to JavaScript, not sent to other sites, and — once the site is on
// HTTPS, which it should be — never sent in the clear.
$httpsNow = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
         || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
         || (($_SERVER['SERVER_PORT'] ?? '') == 443);
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'httponly' => true,
    'secure'   => $httpsNow,
    'samesite' => 'Lax',
]);
ini_set('session.use_strict_mode', '1');   // refuse a session id the server never issued
session_start();

// Tell the browser not to guess at content types, not to frame us, and not to
// leak our URLs to other sites.
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: same-origin');
if ($httpsNow) header('Strict-Transport-Security: max-age=15552000');
// A content policy is the net under the escaping in the views: if a script ever
// did get onto a page, this is what stops it fetching from or reporting to
// anywhere else. 'unsafe-inline' is stated honestly — the screens carry inline
// handlers and style, so script injected into a page could still run; what it
// could NOT do is load code from another site or send what it found there.
// Razorpay's checkout runs from its own domain in an iframe, so the payment
// page (and only that page) has to be allowed to load and talk to it. Every
// other page keeps the tight policy.
// EVERY page that opens the Razorpay window is listed here — a page missing
// from this list gets "Could not open the payment window" because the browser
// blocks Razorpay's script (the company plan checkout, subscription-order, was
// missing until 24 Oct 2026). tests/test_pay_pages_csp.php checks the list.
$payRoutes = ['billing-order', 'subscription-order', 'ai-topup-order', 'buy', 'portal/pay', 'pro/pay'];
$reqPath = trim((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH), '/');
$onPay = in_array($reqPath, $payRoutes, true);
$rzpScript = $onPay ? ' https://checkout.razorpay.com' : '';
$rzpFrame  = $onPay ? ' https://api.razorpay.com https://checkout.razorpay.com' : '';
$rzpConn   = $onPay ? ' https://api.razorpay.com https://lumberjack.razorpay.com' : '';
$csp = "default-src 'self'; "
     . "script-src 'self' 'unsafe-inline'" . $rzpScript . "; "
     . "style-src 'self' 'unsafe-inline'; "
     . "img-src 'self' data: blob:; "
     . "font-src 'self' data:; "
     . "connect-src 'self'" . $rzpConn . "; "
     . "media-src 'self' blob:; "
     . "object-src 'none'; "
     . "base-uri 'self'; "
     . "form-action 'self'" . ($onPay ? ' https://api.razorpay.com' : '') . "; "
     . "frame-src 'self'" . $rzpFrame . "; "
     . "frame-ancestors 'self'";
header('Content-Security-Policy: ' . $csp);
// Nothing on any screen needs a camera beyond the evidence capture, nor a
// microphone or the accelerometer. Razorpay's window may use the browser's
// payment sheet (UPI apps, saved cards) — allowed on the payment pages only.
header('Permissions-Policy: geolocation=(self), camera=(self), microphone=(), '
     . ($onPay ? 'payment=(self "https://checkout.razorpay.com" "https://api.razorpay.com")' : 'payment=()') . ', usb=(), interest-cohort=()');

// --- Readable error page instead of a blank 500 (so problems are diagnosable) ---
//
// The technical detail — file paths, table names, the SQL that failed — is a map
// of the app, and it was being handed to anybody who could make a page break,
// signed in or not. It is still shown, because "screenshot this and send it
// over" is how problems get reported here; but only to somebody signed in, or
// during first-time setup when nobody can be signed in yet. A stranger gets the
// plain-English half and a reference to quote.
function ops_fatal($title, $hint, $detail = '', $showDetailToAnyone = false) {
    // ISO/IEC 17020:2026 §7.11 asks for failures of the information system to be
    // recorded. A log somebody has to remember to write records only the
    // failures they were in the mood to admit to, so this one writes itself —
    // wrapped, because the app is already broken by the time we get here and
    // the logging must never be what makes it worse.
    $ref = strtoupper(substr(md5($detail . date('YmdH')), 0, 8));
    if (function_exists('failure_record_auto')) {
        try { failure_record_auto($title, $detail, $ref); } catch (Throwable $ignored) {}
    }
    if (!headers_sent()) http_response_code(500);
    // MILESTONE 13 — the technical detail here is an exception message, a
    // FILESYSTEM PATH and a line number, and the message routinely carries SQL
    // and table names. It used to be shown to anyone merely SIGNED IN, which is
    // every member of staff. An unauthenticated visitor correctly saw only a
    // reference, so the rule was already right — it was drawn in the wrong place.
    //
    // Administrators keep it, because they are who diagnoses a fault. Everybody
    // else gets the reference to quote, which is what they would relay anyway.
    // Guarded with function_exists because this runs during boot, before the
    // permission layer necessarily exists — and when it does not, nobody sees it.
    $signedIn = !empty($_SESSION['uid'])
        && ((function_exists('is_master') && is_master())
            || (function_exists('is_admin_level') && is_admin_level()));
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    echo '<div style="font-family:Segoe UI,Arial,sans-serif;max-width:660px;margin:50px auto;padding:26px;border:1px solid #e2ddd6;border-radius:12px">';
    echo '<h2 style="color:#b8480f;margin:0 0 10px">' . htmlspecialchars($title) . '</h2>';
    echo '<p style="color:#4d4d4d;font-size:15px">' . $hint . '</p>';
    if ($detail !== '' && ($signedIn || $showDetailToAnyone))
        echo '<pre style="background:#f7f6f4;border:1px solid #e2ddd6;padding:12px;border-radius:8px;overflow:auto;font-size:13px;white-space:pre-wrap">' . htmlspecialchars($detail) . '</pre>';
    elseif ($detail !== '')
        echo '<p style="color:#7a7a7a;font-size:13px">Reference <b>' . $ref . '</b> — quote this when reporting it. '
           . 'An administrator can read the technical detail under Quality &amp; Accreditation → Data &amp; information control → “When it broke”.</p>';
    echo '</div>';
    exit;
}
// Catch fatals that try/catch can't (missing require, parse errors) via shutdown.
register_shutdown_function(function () {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_COMPILE_ERROR, E_CORE_ERROR], true)) {
        $msg = $e['message'];
        if (stripos($msg, 'ops.php') !== false || stripos($msg, 'failed to open') !== false || stripos($msg, 'No such file') !== false) {
            ops_fatal('A program file is missing', 'It looks like not all files uploaded. Re-upload the whole app, making sure the <b>lib/</b> folder (with <code>ops.php</code>) and the <b>views/ops/</b> folder are present.', $msg . "\n" . $e['file'] . ':' . $e['line']);
        }
        ops_fatal('The app hit an error', 'Please screenshot this and send it over.', $msg . "\n" . $e['file'] . ':' . $e['line']);
    }
});
set_exception_handler(function ($ex) {
    ops_fatal('The app hit an error', 'Please screenshot this and send it over.', $ex->getMessage() . "\n" . $ex->getFile() . ':' . $ex->getLine());
});

try {
    require __DIR__ . '/lib/db.php';
    require __DIR__ . '/lib/indexes.php';
    require __DIR__ . '/lib/helpers.php';
    require __DIR__ . '/lib/stepbar.php';        // the shared step bar (numbered circles; owner 2 Dec 2026)
    require __DIR__ . '/lib/install_mode.php';   // Cloud vs Licence deployment posture (onboarding adapts)
    require __DIR__ . '/lib/onboarding.php';      // Guided getting-started welcome (mode-aware)
    require __DIR__ . '/lib/coorddash.php';       // The coordinator's Home (owner, 2 Dec 2026)
    require __DIR__ . '/lib/rescap.php';          // Availability · Capacity · Register (owner, 3 Dec 2026)
    require __DIR__ . '/lib/mkt_plans.php';        // Marketplace subscription plans & limits (Super-Admin owned)
    require __DIR__ . '/lib/mkt_subs.php';         // Marketplace subscriptions, access & usage limits
    require __DIR__ . '/lib/mkt_credits.php';       // Marketplace credit packs (top-ups when limits exhaust)
    require __DIR__ . '/lib/mkt_pay.php';           // Marketplace payment capture (Razorpay for subscriptions & packs)
    require __DIR__ . '/lib/mkt_escrow.php';        // Marketplace escrow lifecycle (hold → release/refund; gateway-off)
    require __DIR__ . '/lib/mkt_rules.php';         // Compliance rule master (versioned, effective-dated tax/SAC/RCM/TDS/TCS)
    require __DIR__ . '/lib/mkt_fees.php';          // Marketplace fee-rule engine (configurable transaction fees)
    require __DIR__ . '/lib/mkt_ledger.php';        // Financial ledger + state machine (GMV vs revenue vs provider cost)
    require __DIR__ . '/lib/mkt_gates.php';         // Feature gates (OFF/TEST/LIVE per monetisation feature)
    require __DIR__ . '/lib/mkt_billing.php';       // Subscription lifecycle (cancel, grace, proration, coupons)
    require __DIR__ . '/lib/ops.php';
    require __DIR__ . '/lib/lookups.php';
    require __DIR__ . '/lib/vocab.php';            // Controlled vocabulary — canonical identity + approved terms
    require __DIR__ . '/lib/licence.php';
    require __DIR__ . '/lib/access_state.php';   // M12 — turns an entitlement answer into words
    require __DIR__ . '/lib/entitlement_migrate.php';   // Phase 1 M4 — existing-customer entitlement migration (assessment + safe apply)
    require __DIR__ . '/lib/access.php';
    require __DIR__ . '/lib/numbering.php';
    require __DIR__ . '/lib/terms.php';
    require __DIR__ . '/lib/compose.php';
    require __DIR__ . '/lib/crm.php';
    require __DIR__ . '/lib/setupqa.php';
    require __DIR__ . '/lib/pdf.php';
    require __DIR__ . '/lib/qr.php';
    require __DIR__ . '/lib/ai.php';
    require __DIR__ . '/lib/workforce.php';
    require __DIR__ . '/lib/orgadmin.php';
    require __DIR__ . '/lib/contracts.php';
    require __DIR__ . '/lib/security.php';
    require __DIR__ . '/lib/compliance.php';
    require __DIR__ . '/lib/costing.php';
    require __DIR__ . '/lib/reset.php';
    require __DIR__ . '/lib/partnerimport.php';
    require __DIR__ . '/lib/mis.php';
    require __DIR__ . '/lib/dedupe.php';
    require __DIR__ . '/lib/joblock.php';
    require __DIR__ . '/lib/schedule.php';
    require __DIR__ . '/lib/callprofit.php';
    require __DIR__ . '/lib/bills.php';
    require __DIR__ . '/lib/competence.php';
    require __DIR__ . '/lib/preflight.php';
    require __DIR__ . '/lib/equipment.php';
    require __DIR__ . '/lib/samples.php';
    require __DIR__ . '/lib/methods.php';
    require __DIR__ . '/lib/decisionrules.php';
    require __DIR__ . '/lib/controldocs.php';
    require __DIR__ . '/lib/risks.php';
    require __DIR__ . '/lib/retention.php';
    require __DIR__ . '/lib/disclosure.php';
    require __DIR__ . '/lib/satisfaction.php';
    require __DIR__ . '/lib/impartiality.php';
    require __DIR__ . '/lib/identity.php';
    require __DIR__ . '/lib/assets.php';
    require __DIR__ . '/lib/complaints.php';
    require __DIR__ . '/lib/capa.php';
    require __DIR__ . '/lib/ncr.php';
    require __DIR__ . '/lib/confidentiality.php';
    require __DIR__ . '/lib/activity.php';
    require __DIR__ . '/lib/packs.php';
    require __DIR__ . '/lib/leads.php';
    require __DIR__ . '/lib/opportunities.php';
    require __DIR__ . '/lib/pipelines.php';
    require __DIR__ . '/lib/industry.php';
    require __DIR__ . '/lib/crmdash.php';
    require __DIR__ . '/lib/datatable.php';
    require __DIR__ . '/lib/search.php';
    require __DIR__ . '/lib/books.php';
    require __DIR__ . '/lib/booksui.php';
    require __DIR__ . '/lib/booksbridge.php';
    require __DIR__ . '/lib/chain.php';
    require __DIR__ . '/lib/customer360.php';
    require __DIR__ . '/lib/custid.php';          // A customer's GSTIN, PAN and billing locations (owner, 21 Nov 2026: D1–D4)
require __DIR__ . '/lib/address.php';         // One address, one set of boxes: Street 1/2, Town, Village, City (+ Add your city), City (metro) (owner, 29 Nov 2026)
    require __DIR__ . '/lib/advisor.php';
    require __DIR__ . '/lib/stagegate.php';
    require __DIR__ . '/lib/mghsso.php';
    require __DIR__ . '/lib/adspro.php';
    require __DIR__ . '/lib/adssync.php';
    require __DIR__ . '/lib/licencekey.php';
    require __DIR__ . '/lib/licencesync.php';
    require __DIR__ . '/lib/licenceissue.php';
    require __DIR__ . '/lib/billing.php';
    require __DIR__ . '/lib/adsroi.php';
    require __DIR__ . '/lib/whocan.php';   // "Who can do what" — roles, people, branches (batch B)
    require __DIR__ . '/lib/audits.php';
    require __DIR__ . '/lib/datacontrol.php';
    require __DIR__ . '/lib/trust.php';
    require __DIR__ . '/lib/portal.php';
    require __DIR__ . '/lib/reportreview.php';
    require __DIR__ . '/lib/tally.php';
    require __DIR__ . '/lib/receivables.php';
    require __DIR__ . '/lib/idems.php';
    require __DIR__ . '/lib/idems_easy.php';   // V67 — easy, error-proof reporting (owner, 10 Dec 2026)
    require __DIR__ . '/lib/urfe.php';
    require __DIR__ . '/lib/uire.php';
    require __DIR__ . '/lib/urade.php';
    require __DIR__ . '/lib/uvae.php';
    require __DIR__ . '/lib/uvaae.php';
    require __DIR__ . '/lib/services.php';
    require __DIR__ . '/lib/pdso.php';
    require __DIR__ . '/lib/ncdca.php';
    require __DIR__ . '/lib/schedboard.php';
    require __DIR__ . '/lib/tosrm.php';
    require __DIR__ . '/lib/opskpi.php';   // Stage 1 B1 — one definition per Operations figure
    require __DIR__ . '/lib/attend.php';
    require __DIR__ . '/lib/cvp.php';
    require __DIR__ . '/lib/tapi.php';
    require __DIR__ . '/lib/tapi_dash.php';
    require __DIR__ . '/lib/tapi_score.php';
    require __DIR__ . '/lib/tapi_gov.php';
    require __DIR__ . '/lib/costing_heads.php';   // owner, 9 Nov 2026 — flexible cost heads
    require __DIR__ . '/lib/projcosting.php';
    require __DIR__ . '/lib/areas.php';
    require __DIR__ . '/lib/features.php';
    require __DIR__ . '/lib/sales_simple.php';
require __DIR__ . '/lib/sales_more.php';
    require __DIR__ . '/lib/sitevisit.php';     // marketing site visits + register (owner, 7 Dec 2026)   // plan 42 step C — Sales home, Today, Pipeline board, Dashboard (owner's Excel pattern)       // plan 42 step A — a switch for every screen (owner, 18 Nov 2026)
    require __DIR__ . '/lib/deprelief.php';
    require __DIR__ . '/lib/productitem.php';   // product to inspect: items under each product group (owner, 8 Dec 2026)
    require __DIR__ . '/lib/portalvendor.php';  // client portal: new vendor and documents on a request (owner, 8 Dec 2026)     // person leaving a long-term deputation: reliever or approved replacement (owner, 7 Dec 2026)
    require __DIR__ . '/lib/navindex.php';
    require __DIR__ . '/lib/voucher_approval.php'; // branch batch R5 — expense voucher approval chain
    require __DIR__ . '/lib/expenses.php';        // Expenses Phase 1 (owner, 17 Nov 2026) — periods, day close, bands, deadlines
    require __DIR__ . '/lib/approvals_hub.php';   // R-27 — one answer to "what needs me?"
    require __DIR__ . '/lib/approvals_setup.php'; // UAT 1.7.3 — and one answer to "where are the rules?"
    require __DIR__ . '/lib/nav.php';            // R-24 — where each screen sits (breadcrumbs, Back)
    require __DIR__ . '/lib/idems_autoform.php';
    require __DIR__ . '/lib/hwpoints.php';
    require __DIR__ . '/lib/seed_demo.php';
    require __DIR__ . '/lib/seed_demo_c.php';
    require __DIR__ . '/lib/seed_connect.php';
    require __DIR__ . '/lib/seed_recruit_cc.php';
    require __DIR__ . '/lib/seed_costing.php';
    require __DIR__ . '/lib/trace_seed.php';
    require __DIR__ . '/lib/trace_audit.php';
    require __DIR__ . '/lib/setup.php';
    require __DIR__ . '/lib/tenants.php';
    require __DIR__ . '/lib/cpanel.php';
    require __DIR__ . '/lib/tenant_signup.php';   // Public workspace signup → PENDING → Super-Admin approves
    require __DIR__ . '/lib/agreement.php';
    require __DIR__ . '/lib/company.php';
    require __DIR__ . '/lib/customforms.php';
    require __DIR__ . '/lib/formdesign.php';
    require __DIR__ . '/lib/ai_formgen.php';      // AI Form & Dropdown Builder — reuses ai.php + formdesign.php
    require __DIR__ . '/lib/setup_cockpit.php';   // Company Setup Cockpit — configuration orchestrator (Phase 1)
    require __DIR__ . '/lib/geofence.php';
    require __DIR__ . '/lib/timesheet.php';
    require __DIR__ . '/lib/rating.php';
    require __DIR__ . '/lib/inspectorprofile.php';
    require __DIR__ . '/lib/recruit.php';
    require __DIR__ . '/lib/reqfulfil.php';      // M3 — requisition fulfilment: many vacancies, many hires
    require __DIR__ . '/lib/hiringreq.php';       // M4 — the hiring request layer, before execution
    require __DIR__ . '/lib/recruit_cc.php';
    require __DIR__ . '/lib/recruit_assign.php';  // M5 — the one door for recruiter accountability
    require __DIR__ . '/lib/recruit_pool.php';    // Branch batch B6 — the shared candidate pool, in-process badge, other-office block
    require __DIR__ . '/lib/recruit_exec.php';    // M6 — the integrated execution gate
    require __DIR__ . '/lib/recruit_fulfil.php';  // Phase 4 — multi-source fulfilment of ONE approved demand
    require __DIR__ . '/lib/recruit_kpi.php';     // Phase 5 — the ONE authoritative recruitment KPI, SLA & ageing engine
    require __DIR__ . '/lib/reqversion.php';      // Gate 2 — ONE requirement version & change-control engine (hiring request + requisition)
    require __DIR__ . '/lib/recruitpipe.php';      // Phase 2 — configurable pipeline / stage engine
    require __DIR__ . '/lib/candreview.php';       // Gate 3 — Review Required: a stricter approved requirement reaches every active candidate
    require __DIR__ . '/lib/nextaction.php';       // B3 — "what should I do now?" read out of the lifecycle engines above
    require __DIR__ . '/lib/position.php';         // Phase 3 — position master, org-chart, manpower validation
    require __DIR__ . '/lib/organogram.php';       // Organogram importer (Excel/CSV/PPT/Visio/paste + AI image/PDF)
    require __DIR__ . '/lib/deptorg.php';           // Department⇄designation masters, Department hub, org-driven approvals
    require __DIR__ . '/lib/recruit_iv.php';       // Phase 4 — interviews (multi-round + scorecards) & document DMS
    require __DIR__ . '/lib/comp_config.php';      // Phase 5.1A — configurable compensation setup (headings + statutory)
    require __DIR__ . '/lib/recruit_offer.php';    // Phase 5 — salary structure, HR discussion, offer & onboarding
    require __DIR__ . '/lib/doc_templates.php';    // Phase 5.1B — configurable document studio (offer/appointment/other)
    require __DIR__ . '/lib/recruit_approval.php'; // Phase 6 — configurable approval matrix + SLA + reminders + escalations
    require __DIR__ . '/lib/recruit_export.php';   // Phase 7 — recruitment CSV exports (candidates/requisitions/offers/funnel)
    require __DIR__ . '/lib/careers.php';          // Phase 7 — public careers page + application intake
    require __DIR__ . '/lib/workspace.php';        // Configurable role workspaces — per-role landing + launchpad
    require __DIR__ . '/lib/recruit_jd.php';       // Auto job-description & public posting generator (template + AI)
    require __DIR__ . '/lib/candpool.php';         // Revamp P11 — candidate pool convergence (read-only)
    require __DIR__ . '/lib/superadmin.php';
    require __DIR__ . '/lib/owner_home.php';   // calm owner landing (modules + marketplace switches)
    require __DIR__ . '/lib/saas_tenants.php';    // SaaS control plane — cross-company directory for single-URL login + console (additive)
    require __DIR__ . '/lib/commercial.php';      // The platform's commercial numbers: prices, yearly discount, storage, trial, GST — all saved settings, none built in
    require __DIR__ . '/lib/platform_mail.php';   // Platform setup: the platform's own e-mail (accounts + general senders), payment check, go-live checklist
    require __DIR__ . '/lib/selfserve.php';       // Self-serve companies: sign up, 30-day trial, choose a plan & pay, view-only after, inactivity clean-up
    require __DIR__ . '/lib/tenant_migrate.php';  // Move a file-backed (SQLite) workspace's data into MySQL — upload-proof storage
    require __DIR__ . '/lib/backup.php';          // Per-workspace Backup & Restore — snapshots stored above the web root (upload-proof)
    require __DIR__ . '/lib/pwreset.php';         // Self-service forgot / reset password (e-mail one-time link)
    require __DIR__ . '/lib/pricing_admin.php';   // Super-Admin pricing & usage + customer AI top-up (reuses billing + saas_tenants + ai)
    require __DIR__ . '/lib/saas_payments.php';   // Company payments: applied once, never lost (Razorpay check + webhook), refunds with GST credit notes
    require __DIR__ . '/lib/party.php';           // Phase 2 §23/24 — canonical person mapping layer
    require __DIR__ . '/lib/qualitycase.php';     // Phase 2 §39 — quality-case umbrella (read-only)
    require __DIR__ . '/lib/visibility.php';       // Phase 2 §72 — canonical visibility vocabulary + single-record gate
    require __DIR__ . '/lib/engagement.php';       // Phase 2 §25 — engagement grouping (read-only view over contract_number)
    require __DIR__ . '/lib/bulk.php';             // Phase 2 §48 — server-side preview/dry-run for bulk actions
    require __DIR__ . '/lib/revrecon.php';         // Phase 2 §29 — recognised-revenue reconciliation (read-only)
    require __DIR__ . '/lib/costrecon.php';        // Revamp P8 — sub-contractor cost reconciliation (read-only)
    require __DIR__ . '/lib/settingmeta.php';      // Phase 2 §47 — settings governance registry (read-only)
    require __DIR__ . '/lib/settlement.php';       // Phase 2 §32 — inter-office settlement matrix (read-only)
    require __DIR__ . '/lib/invready.php';         // Phase 2 §33 — invoice readiness (advisory; strict-gated)
    require __DIR__ . '/lib/tasks.php';            // Phase 3 §26 — canonical persisted task
    require __DIR__ . '/lib/finevent.php';         // Phase 3 §27 — financial-event stream (read-only projection)
    require __DIR__ . '/lib/webhookq.php';         // Phase 3 §50 — generic integration queue
    require __DIR__ . '/lib/vendor360.php';        // Phase 3 §16 — vendor-360 depth (contacts + party + history)
    require __DIR__ . '/lib/tmplpreview.php';      // Phase 3 §8 — report-template persona preview
    require __DIR__ . '/lib/entity360.php';        // Phase 3 §49 — uniform Entity-360 shell
    require __DIR__ . '/lib/billable.php';          // Revamp P4 — the Billable Event ledger (operational→commercial bridge)
    require __DIR__ . '/lib/billunits.php';         // Universal man-day / man-month billing units (owner spec, 31 Oct 2026)
    require __DIR__ . '/lib/depchange.php';         // Deputation changes (owner, 4 Dec 2026)
    require __DIR__ . '/lib/ioc.php';               // Inter-office credit booked at invoicing (owner, 5 Dec 2026: XC-05)
    require __DIR__ . '/lib/visit.php';
    require __DIR__ . '/lib/callcancel.php';        // Cancel · Hold · Resume a call, and telling the people on it (owner, 6 Dec 2026)             // Combined visit — several calls at one vendor (owner, 5–6 Dec 2026)
    require __DIR__ . '/lib/specialdays.php';       // Shifts and special-day rates (owner, 4 Dec 2026)
    require __DIR__ . '/lib/missedpunch.php';       // Missed arrival / departure, asked and approved (owner, 5 Dec 2026)
    require __DIR__ . '/lib/milestones.php';        // Billing by milestones on a quotation / contract (owner, 12 Nov 2026)
    require __DIR__ . '/lib/attendreview.php';     // Phase 3 §35 — attendance review (anomaly + send-back)
    require __DIR__ . '/lib/connect_taxonomy.php'; // Connect K0 — manpower-marketplace industry taxonomy (additive masters)
    require __DIR__ . '/lib/connect_qualtax.php';  // Connect K13 / #2 — qualification & role taxonomy (ITI→MBA ladder, additive masters)
    require __DIR__ . '/lib/connect_tax_graph.php'; // Connect K0+ — universal taxonomy GRAPH unifying the flat masters (nodes/edges/aliases + profile links)
    require __DIR__ . '/lib/connect_geo.php'; // Connect K-GEO — universal location & mobility engine (structured geo + distance-priority matching)
    require __DIR__ . '/lib/connect_cv.php'; // Connect K0+ — CV-assisted passport prefill (extract → map to taxonomy → confirm)
    require __DIR__ . '/lib/connect_credentials.php'; // Connect K0+ — structured certifications & project experience
    require __DIR__ . '/lib/connect_privacy.php'; // Connect K0+ — professional privacy states & contact-reveal resolver
    require __DIR__ . '/lib/connect_client_search.php'; // Connect K0+ — client-facing talent search & privacy-safe result cards
    require __DIR__ . '/lib/connect_hiring.php'; // Connect K0+ — hiring home for marketplace clients (saved searches + home aggregate)
    require __DIR__ . '/lib/connect_identity.php'; // Connect K0+ — unified professional identity (link inspector ↔ marketplace pro, no merge)
    require __DIR__ . '/lib/connect_person.php';   // Gap-8 — unified person resolver across the linked identity pools (read-view, no merge)
    require __DIR__ . '/lib/connect_client_bench.php'; // Connect K0+ — client private bench / roster (demand-side, relationship over cx_professionals)
    require __DIR__ . '/lib/connect_deploy.php'; // Connect K0+ — award → deployment bridge (marketplace award becomes a PDSO deputation job)
    require __DIR__ . '/lib/connect_source.php'; // Connect K0+ — inspection request → unified manpower sourcing (rank + controlled assign across pools)
    require __DIR__ . '/lib/connect_reqtools.php'; // Connect K0+ — requirement reuse: duplicate + named templates
    require __DIR__ . '/lib/seed_scenario_s01.php'; // DEMO-S01 — scenario seed engine (CLI + admin button)
    require __DIR__ . '/lib/seed_scenario_s02.php'; // DEMO-S02 — agency bench scenario seed engine (CLI + admin button)
    require __DIR__ . '/lib/demosite.php';          // DEMO SITE — Prepare / Reset demo for showing clients (demo site + Master Admin only)
    require __DIR__ . '/lib/seed_testpack.php';     // TEST PACK — ready-made test-book data, test copy + Master Admin only (groups: lib/seed_testpack_*.php)
    require __DIR__ . '/lib/connect_client_dash.php'; // Connect K0+ — role-based client-portal dashboard tiles (live-computed)
    require __DIR__ . '/lib/seed_scenario_s03.php'; // DEMO-S03 — client + client-portal foundation seed engine
    require __DIR__ . '/lib/seed_scenario_s04.php'; // DEMO-S04 — marketplace lifecycle (new engines) seed engine
    require __DIR__ . '/lib/seed_scenario_s05.php'; // DEMO-S05 — convergence & reconciliation (read-only detectors) seed engine
    require __DIR__ . '/lib/seed_scenario_s06.php'; // DEMO-S06 — gap-closure showcase (the eight Stage-0 residual gaps)
    require __DIR__ . '/lib/connect_verify.php';   // Connect K14 / #3 — verification & moderation (tier ladder + deterministic checks + queue)
    require __DIR__ . '/lib/connect_msg.php';      // Connect K15 / #4 — in-app messaging (per-engagement two-way threads)
    require __DIR__ . '/lib/connect_channels.php'; // Connect K16 / #5 — WhatsApp/SMS/email channel (behind the notification seam)
    require __DIR__ . '/lib/connect_bench.php';    // Connect K18 / #7 — agency bench workspace (private roster + allocation)
    require __DIR__ . '/lib/connect_engage.php';   // Connect K20 — engagements/bookings (man-days / months / deputation / continuous / frequency)
    require __DIR__ . '/lib/connect_engvoucher.php';// Connect K21 — engagement vouchers (inclusive/exclusive, per-day/per-deployment; freelancer + on-roll)
    require __DIR__ . '/lib/connect_kpi.php';      // Connect — reusable KPI board (one engine + renderer for ops "concern" + client dashboards)
    require __DIR__ . '/lib/connect_analytics.php';// Connect K19 / #8 — labour-market analytics (read-only aggregations over cx_*)
    require __DIR__ . '/lib/connect_passport.php'; // Connect K1 — public professional passport (over the P1 credential vault)
    require __DIR__ . '/lib/connect_market.php';   // Connect K2a — manpower marketplace (post a requirement / apply)
    require __DIR__ . '/lib/connect_match.php';    // Connect K3 — matching & recommendation cards (read-only over eligibility + rating)
    require __DIR__ . '/lib/connect_trust.php';    // Connect K5 — Trust Score 0-1000 (read-only composition of existing signals)
    require __DIR__ . '/lib/connect_concierge.php';// Connect K4 — guided requirement builder (conversation-before-forms)
    require __DIR__ . '/lib/connect_ratings.php';  // Connect K9 — two-way ratings on a marketplace engagement
    require __DIR__ . '/lib/connect_disputes.php'; // Connect K9b — disputes & mediation on a marketplace engagement
    require __DIR__ . '/lib/connect_rating_disputes.php'; // Review & Reputation — rating-integrity disputes (report an unfair rating → investigate)
    require __DIR__ . '/lib/connect_govern.php';   // Connect K10 — commercial terms + site-readiness (Part-F F1/F3)
    require __DIR__ . '/lib/connect_advisor.php';  // Connect K12 — Operations Advisor (readiness + delay-risk verdict, read-only)
    require __DIR__ . '/lib/connect_pro.php';      // Connect A1/A2 — freelancer self-service pool (shared, self-registered)
    require __DIR__ . '/lib/connect_bridge.php';   // Connect — award → engagement → invoice bridge (reuses the P4 billable ledger)
    require __DIR__ . '/lib/connect_crew.php';     // Connect M10 — crew/bulk booking (position manifest)
    require __DIR__ . '/lib/connect_org.php';      // Connect B0 — organisation accounts + org-type entitlements
    require __DIR__ . '/lib/connect_capability.php'; // Connect — multi-select company business capabilities (Combination Engine)
    require __DIR__ . '/lib/connect_conflict.php';   // Connect — resource conflict & availability (Stage 7)
} catch (Throwable $e) {
    // Setup-time: nobody can be signed in yet, so the detail has to be visible.
    ops_fatal('A program file is missing or has an error', 'Re-upload the app — make sure <b>lib/ops.php</b> and the <b>views/ops/</b> folder are present.', $e->getMessage() . "\n" . $e->getFile() . ':' . $e->getLine(), true);
}

// Cloud mode: an unknown or suspended workspace subdomain must be refused BEFORE
// anything opens a database — otherwise it would fall through to the control
// install's data. Read config once (this resolves the workspace but does not
// connect), then act on its verdict.
if (function_exists('db_driver')) { try { db_driver(); } catch (Throwable $e) {} }
$__t = $GLOBALS['__tenant'] ?? [];
if (!empty($__t['error']) && function_exists('tenant_error_page')) {
    tenant_error_page((string)$__t['error'], (string)($__t['key'] ?? ''));   // exits
}

// Industry packs register their hooks before any route runs.
if (function_exists('packs_boot')) packs_boot();

// Installation licence agreement — a self-hosted customer must read and accept
// it before the software will install (before even the database is configured).
// The provider's own issuing server and dev copies are exempt. Runs first so no
// step of installation happens without an accepted, recorded contract.
if (function_exists('agreement_gate')) agreement_gate();   // exits if not yet accepted

// Web setup wizard, Phase A — the database is not configured yet. Handle the
// wizard's own POST (it writes config.local.php without needing the database),
// and show the connect form instead of a dead error when config.php still holds
// the shipped placeholders. A real, configured server never reaches either
// branch; a genuine connection FAULT is still caught and explained further down.
if (function_exists('setup_handle_db_post')
    && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'
    && parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) === '/setup-db') {
    setup_handle_db_post();   // exits
}
if (function_exists('setup_config_placeholder') && setup_config_placeholder()) {
    setup_render_db_form();   // exits
}

// Bootstrap / upgrade: this quick probe fails on a fresh install (no table) or
// when a new table/column is missing, which triggers the idempotent boot/migrate.
//
// ---- but only when the code has actually changed -------------------------
// The probe below reads ~155 tables and columns to catch a pending upgrade. It
// is correct, but running it on EVERY request means every page holds the one
// database connection open through ~155 round-trips before it does any real
// work — and a connection held that long, request after request, is exactly how
// a server runs out of connection slots. (A pooled app like the Node ones keeps
// long-lived connections and stays lean per request; this PHP app opens a fresh
// connection each time, so the long hold hurts it most.) So the whole probe now
// runs only when the code fingerprint has changed. That fingerprint is built
// from the modification time and size of index.php and every lib file, so ANY
// deploy that could alter the schema changes it automatically — there is
// nothing to remember to bump. When it matches what was last verified, the
// probe is skipped entirely and the request touches the database only for the
// page it came to draw.
$schemaSig = '';
try {
    $parts = [filemtime(__FILE__) . ':' . filesize(__FILE__)];
    foreach (glob(__DIR__ . '/lib/*.php') ?: [] as $f) $parts[] = basename($f) . ':' . @filemtime($f) . ':' . @filesize($f);
    // config.php too — editing the admin credentials there must re-run boot() so
    // ensure_admin() re-applies them. Without this, a password changed in config
    // on a running server was silently ignored (the code fingerprint had not
    // moved), and the old password kept working while the new one was refused.
    $parts[] = 'config:' . @filemtime(__DIR__ . '/config.php') . ':' . @filesize(__DIR__ . '/config.php');
    $schemaSig = md5(implode('|', $parts));
} catch (Throwable $e) { $schemaSig = ''; }
$schemaCurrent = false;
if ($schemaSig !== '') {
    // One tiny read instead of 155. A missing settings table (fresh install)
    // throws and is treated as "not current", so the full probe still runs.
    try { $schemaCurrent = ((string) db()->query("SELECT svalue FROM settings WHERE skey='schema_sig'")->fetchColumn() === $schemaSig); }
    catch (Throwable $e) { $schemaCurrent = false; }
}
if (!$schemaCurrent) {
try {
    // Probe the NEWEST additions too — a miss here triggers boot(), whose
    // idempotent migrate() then adds every pending table/column in one pass.
    db()->query("SELECT address_id FROM partner_contacts LIMIT 1");
    db()->query("SELECT id FROM offices LIMIT 1");
    db()->query("SELECT id FROM lookup_types LIMIT 1");
    db()->query("SELECT deliverables FROM jobs LIMIT 1");
    db()->query("SELECT inspection_types FROM business_partners LIMIT 1");
    db()->query("SELECT trade_id FROM inspectors LIMIT 1");
    db()->query("SELECT id FROM inspector_certs LIMIT 1");
    db()->query("SELECT scope_offices FROM users LIMIT 1");
    db()->query("SELECT skey FROM settings LIMIT 1");
    db()->query("SELECT home_branch_id FROM business_partners LIMIT 1");
    db()->query("SELECT stage FROM candidates LIMIT 1");
    db()->query("SELECT extra FROM expenses LIMIT 1");
    db()->query("SELECT id FROM expense_heads LIMIT 1");
    db()->query("SELECT id FROM travel_modes LIMIT 1");
    db()->query("SELECT id FROM inspector_allowances LIMIT 1");
    db()->query("SELECT id FROM voucher_entries LIMIT 1");
    db()->query("SELECT id FROM vendor_km_memory LIMIT 1");
    db()->query("SELECT agency_cost FROM inspectors LIMIT 1");
    // Newest columns — a miss here triggers the idempotent upgrade so live
    // databases set up on an older version gain every pending column at once.
    db()->query("SELECT overhead_pct FROM offices LIMIT 1");
    db()->query("SELECT invoice_raised FROM jobs LIMIT 1");
    db()->query("SELECT supersedes FROM boss_numbers LIMIT 1");
    db()->query("SELECT billable_value FROM calls LIMIT 1");
    db()->query("SELECT verify_status FROM inspector_certs LIMIT 1");   // Slice P1 — Credential Vault
    db()->query("SELECT bill_ref FROM billable_events LIMIT 1");         // Revamp P4 — Billable Event ledger (+P4c bill_ref)
    db()->query("SELECT engagement_id FROM calls LIMIT 1");              // Revamp — Engagement entity (additive engagement_id)
    db()->query("SELECT id FROM cx_sectors LIMIT 1");                    // Connect K0 — industry taxonomy masters (cx_*)
    db()->query("SELECT passport_token FROM inspectors LIMIT 1");        // Connect K1 — public passport share key
    db()->query("SELECT id FROM cx_requirements LIMIT 1");               // Connect K2a — marketplace requirements/applications
    db()->query("SELECT id FROM cx_ratings LIMIT 1");                    // Connect K9 — two-way marketplace ratings
    db()->query("SELECT id FROM cx_disputes LIMIT 1");                   // Connect K9b — marketplace disputes
    db()->query("SELECT id FROM cx_readiness LIMIT 1");                  // Connect K10 — site-readiness checklist
    db()->query("SELECT id FROM cx_professionals LIMIT 1");              // Connect A1 — self-registered freelancer pool
    db()->query("SELECT id FROM cx_positions LIMIT 1");                  // Connect M10 — crew position manifest
    db()->query("SELECT id FROM cx_organisations LIMIT 1");             // Connect B0 — organisation accounts
    db()->query("SELECT id FROM agencies LIMIT 1");
    db()->query("SELECT agency_id FROM inspectors LIMIT 1");
    db()->query("SELECT id FROM requisitions LIMIT 1");
    db()->query("SELECT fee_status FROM inspectors LIMIT 1");
    // CRM module tables (Phase 0) — a miss creates the whole CRM data model.
    db()->query("SELECT quote_no FROM quotations LIMIT 1");
    db()->query("SELECT id FROM crm_inquiries LIMIT 1");
    db()->query("SELECT id FROM quote_approval_rules LIMIT 1");
    db()->query("SELECT document_number FROM crm_templates LIMIT 1");
    db()->query("SELECT quotation_id FROM jobs LIMIT 1");
    db()->query("SELECT cv_keywords FROM candidates LIMIT 1");
    // Workforce pack — availability board, weekly working days, reporting manager.
    db()->query("SELECT weekly_working_days FROM inspectors LIMIT 1");
    db()->query("SELECT team_role FROM inspectors LIMIT 1");
    db()->query("SELECT id FROM inspector_day_status LIMIT 1");
    db()->query("SELECT reports_to_name FROM users LIMIT 1");
    db()->query("SELECT report_approval FROM jobs LIMIT 1");
    db()->query("SELECT id FROM work_norms LIMIT 1");
    // IDEMS report engine tables
    db()->query("SELECT irn FROM report_docs LIMIT 1");
    db()->query("SELECT id FROM report_types LIMIT 1");
    db()->query("SELECT id FROM idems_audit LIMIT 1");
    db()->query("SELECT id FROM report_sections LIMIT 1");
    db()->query("SELECT id FROM report_fields LIMIT 1");
    db()->query("SELECT id FROM report_files LIMIT 1");
    db()->query("SELECT id FROM report_approvals LIMIT 1");
    db()->query("SELECT id FROM idems_approval_rules LIMIT 1");
    db()->query("SELECT signature FROM users LIMIT 1");
    db()->query("SELECT id FROM report_templates LIMIT 1");
    db()->query("SELECT id FROM endorsements LIMIT 1");
    db()->query("SELECT id FROM tech_phrases LIMIT 1");
    db()->query("SELECT id FROM learned_suggestions LIMIT 1");
    // Organisation structure: offices nested under offices, with a head.
    db()->query("SELECT parent_office_id FROM offices LIMIT 1");
    // Contract validity: end-date and quantity gates on scheduling.
    db()->query("SELECT id FROM contract_overrides LIMIT 1");
    db()->query("SELECT id FROM report_doc_review LIMIT 1");
    db()->query("SELECT deliverables FROM calls LIMIT 1");
    db()->query("SELECT billable_rate FROM calls LIMIT 1");
    db()->query("SELECT token FROM form_tokens LIMIT 1");
    db()->query("SELECT qty_total FROM partner_contracts LIMIT 1");
    db()->query("SELECT totp_enabled FROM users LIMIT 1");
    db()->query("SELECT half_day_hours FROM users LIMIT 1");
    db()->query("SELECT monthly_ctc FROM users LIMIT 1");
    db()->query("SELECT sbus FROM offices LIMIT 1");
    db()->query("SELECT is_outstation FROM calls LIMIT 1");
    db()->query("SELECT id FROM office_expense_heads LIMIT 1");
    db()->query("SELECT id FROM cost_allocations LIMIT 1");
    db()->query("SELECT locked_at FROM jobs LIMIT 1");
    db()->query("SELECT invoice_value, contracting_office_id FROM jobs LIMIT 1");
    db()->query("SELECT engagement_type, days_count, months_count, pattern_kind FROM calls LIMIT 1");
    db()->query("SELECT engagement_type, schedule_weekdays, schedule_end_date, force_dates FROM jobs LIMIT 1");
    db()->query("SELECT office_id FROM holidays LIMIT 1");
    db()->query("SELECT visit_date FROM job_visits LIMIT 1");
    db()->query("SELECT force_dates, manmonth_basis, credit_rate FROM calls LIMIT 1");
    db()->query("SELECT credit_rate, other_cost, other_cost_note FROM jobs LIMIT 1");
    db()->query("SELECT manmonth_basis FROM business_partners LIMIT 1");
    db()->query("SELECT quotation_id FROM partner_purchase_orders LIMIT 1");
    db()->query("SELECT contract_number FROM cost_allocations LIMIT 1");
    db()->query("SELECT id FROM security_incidents LIMIT 1");
    db()->query("SELECT id FROM data_requests LIMIT 1");
    db()->query("SELECT id FROM data_consents LIMIT 1");
    db()->query("SELECT chargeable_heads FROM calls LIMIT 1");
    db()->query("SELECT chargeable_heads FROM jobs LIMIT 1");
    db()->query("SELECT head_code FROM job_bills LIMIT 1");
    db()->query("SELECT is_mandatory FROM inspector_certs LIMIT 1");
    db()->query("SELECT cert_override_note FROM jobs LIMIT 1");
    db()->query("SELECT id FROM equipment LIMIT 1");
    db()->query("SELECT id FROM equipment_calibrations LIMIT 1");
    db()->query("SELECT id FROM report_equipment LIMIT 1");
    db()->query("SELECT id FROM authorisations LIMIT 1");
    db()->query("SELECT id FROM witness_assessments LIMIT 1");
    db()->query("SELECT id FROM qualifications LIMIT 1");
    db()->query("SELECT id FROM impartiality_threats LIMIT 1");
    db()->query("SELECT id FROM impartiality_declarations LIMIT 1");
    db()->query("SELECT impartiality_ok FROM jobs LIMIT 1");
    db()->query("SELECT id FROM person_documents LIMIT 1");
    db()->query("SELECT id FROM person_document_access LIMIT 1");
    db()->query("SELECT id FROM complaints LIMIT 1");
    db()->query("SELECT id FROM complaint_events LIMIT 1");
    db()->query("SELECT id FROM capa LIMIT 1");
    db()->query("SELECT id FROM capa_events LIMIT 1");
    // Newest: a corrective action broken into its own tasks, the nonconformity
    // register that feeds it, and the client's answer to an issued report. A
    // miss on any of these upgrades a live database in one pass.
    db()->query("SELECT id FROM capa_actions LIMIT 1");
    db()->query("SELECT id FROM nonconformities LIMIT 1");
    db()->query("SELECT id FROM ncr_events LIMIT 1");
    db()->query("SELECT ncr_id FROM capa LIMIT 1");
    db()->query("SELECT id FROM report_client_reviews LIMIT 1");
    db()->query("SELECT client_decision FROM report_docs LIMIT 1");
    db()->query("SELECT id FROM tally_exports LIMIT 1");
    db()->query("SELECT perms FROM client_users LIMIT 1");
    db()->query("SELECT id FROM site_doc_requirements LIMIT 1");
    db()->query("SELECT id FROM confidentiality_undertakings LIMIT 1");
    db()->query("SELECT id FROM confidentiality_breaches LIMIT 1");
    db()->query("SELECT id FROM client_ndas LIMIT 1");
    db()->query("SELECT basis FROM authorisations LIMIT 1");
    db()->query("SELECT id FROM activities LIMIT 1");
    db()->query("SELECT id FROM leads LIMIT 1");
    db()->query("SELECT id FROM pipeline_stages LIMIT 1");
    db()->query("SELECT id FROM user_prefs LIMIT 1");
    db()->query("SELECT id FROM opportunities LIMIT 1");
    db()->query("SELECT id FROM opportunity_quotes LIMIT 1");
    db()->query("SELECT id FROM opportunity_stage_history LIMIT 1");
    db()->query("SELECT call_id FROM opportunities LIMIT 1");
    // The books. A miss here and a live database never gains an invoice table,
    // so the money screens 500 on a server that upgraded cleanly in every other
    // respect. Every table and the one column that was added after the fact.
    db()->query("SELECT id FROM invoices LIMIT 1");
    db()->query("SELECT id FROM invoice_lines LIMIT 1");
    db()->query("SELECT id FROM receipts LIMIT 1");
    db()->query("SELECT id FROM receipt_allocations LIMIT 1");
    db()->query("SELECT kind FROM receipt_allocations LIMIT 1");
    db()->query("SELECT id FROM credit_notes LIMIT 1");
    db()->query("SELECT sitedoc_override_note FROM jobs LIMIT 1");
    db()->query("SELECT id FROM internal_audits LIMIT 1");
    db()->query("SELECT id FROM audit_findings LIMIT 1");
    db()->query("SELECT id FROM mgmt_reviews LIMIT 1");
    db()->query("SELECT id FROM mr_inputs LIMIT 1");
    db()->query("SELECT id FROM mr_actions LIMIT 1");
    db()->query("SELECT id FROM sw_validations LIMIT 1");
    db()->query("SELECT id FROM data_check_runs LIMIT 1");
    db()->query("SELECT id FROM system_failures LIMIT 1");
    db()->query("SELECT id FROM site_visits LIMIT 1");
    db()->query("SELECT kind FROM site_visits LIMIT 1");
    db()->query("SELECT photo_sha1 FROM site_visits LIMIT 1");
    db()->query("SELECT id FROM evidence_chain LIMIT 1");
    db()->query("SELECT geo_source FROM report_files LIMIT 1");
    db()->query("SELECT verify_code FROM report_docs LIMIT 1");
    db()->query("SELECT id FROM client_users LIMIT 1");
    db()->query("SELECT id FROM portal_requests LIMIT 1");
    db()->query("SELECT id FROM portal_audit LIMIT 1");
    db()->query("SELECT id FROM stage_gates LIMIT 1");
    db()->query("SELECT id FROM stage_gate_requests LIMIT 1");
    db()->query("SELECT id FROM ads_leads LIMIT 1");
    db()->query("SELECT id FROM ads_spend LIMIT 1");
    db()->query("SELECT id FROM ads_sync_log LIMIT 1");
    db()->query("SELECT id FROM ads_outbox LIMIT 1");
    db()->query("SELECT local_kind FROM ads_leads LIMIT 1");
    db()->query("SELECT id FROM sso_attempts LIMIT 1");
    // Data-level upgrades can't be spotted by a missing table or column, so they
    // are asserted here instead: if the old shape is still present, throw, which
    // runs the same idempotent boot() and clears it. Each check is self-cancelling.
    if ((int)db()->query("SELECT COUNT(*) FROM lookup_types WHERE type_key='deputation_type'")->fetchColumn() > 0)
        throw new RuntimeException('pending upgrade: engagement-pattern list rename');
    if ((int)db()->query("SELECT COUNT(*) FROM inspectors WHERE roll_type NOT IN ('OWN','AGENCY')")->fetchColumn() > 0)
        throw new RuntimeException('pending upgrade: roll-type normalisation');
    // The acronyms are gone from the app; a live database set up on an older
    // version still carries them as list headings. Self-cancelling: boot() renames.
    if ((int)db()->query("SELECT COUNT(*) FROM lookup_types WHERE (type_key='sbu' AND label='SBU') OR (type_key='boss_status' AND label='BOSS status')")->fetchColumn() > 0)
        throw new RuntimeException('pending upgrade: list headings renamed off the old acronyms');
    if ((int)db()->query("SELECT COUNT(*) FROM lookup_values WHERE label='SBU Head' AND type_id IN (SELECT id FROM lookup_types WHERE type_key='designation')")->fetchColumn() > 0)
        throw new RuntimeException('pending upgrade: designation renamed off the old acronym');
    // A column that is merely too narrow is not a *missing* column, so nothing
    // else would ever notice. MEDIUMTEXT silently truncates a large upload.
    if (function_exists('file_columns_pending') && file_columns_pending())
        throw new RuntimeException('pending upgrade: upload columns widened to LONGTEXT');
    if (function_exists('charge_units_pending') && charge_units_pending())
        throw new RuntimeException('pending upgrade: shared charge units');
    if (function_exists('service_types_pending') && service_types_pending())
        throw new RuntimeException('pending upgrade: shared work-type list');
    if (function_exists('deliverables_pending') && deliverables_pending())
        throw new RuntimeException('pending upgrade: deliverables from the report register');
    //  A MASTER LIST ADDED IN A LATER BUILD is not a missing table or column, so
    //  nothing above would ever notice it and migrate_all() (DDL only) does not
    //  create it. A live workspace therefore never received it: absent from
    //  Masters, not editable, and a 404 from any screen that linked to it.
    //  Self-cancelling — boot() registers every pending list, and the check then
    //  answers false. Asked of the whole registry, so a list added next year is
    //  covered without editing this file again.
    if (function_exists('lk_lists_pending') && lk_lists_pending())
        throw new RuntimeException('pending upgrade: a master list this build registers is missing');
    // Every probe above passed, but the code fingerprint moved — a deploy has
    // happened. Run the schema migrations directly (idempotent DDL, and NEVER
    // re-seeds) so ANY table or column added in this build is created, even one
    // no probe above happens to name. This is what closes the gap that left
    // inspectors.team_role unmigrated: schema coverage no longer depends on
    // every column being individually listed in the probe (only ~148 of ~290
    // columns ever were). Cheap: runs once per deploy, then the fingerprint
    // matches and the whole block is skipped.
    if (function_exists('migrate_all')) migrate_all();
    // Nothing above threw: the schema matches this build. Remember the
    // fingerprint so the next request skips the whole probe.
    if ($schemaSig !== '') { try { setting_set('schema_sig', $schemaSig); } catch (Throwable $e) {} }
} catch (Throwable $ex) {
    try {
        boot();
        // The upgrade ran cleanly, so the schema now matches this build — record
        // the fingerprint so later requests do not probe again until it changes.
        if ($schemaSig !== '') { try { setting_set('schema_sig', $schemaSig); } catch (Throwable $e) {} }
    } catch (Throwable $e2) {
        $m = $e2->getMessage();

        // Say which of these it is. The old page answered every connection
        // failure with "open config.php and enter the database name, user and
        // password" — which is actively wrong for a server that has simply run
        // out of connection slots, and sends somebody to re-check credentials
        // that were never the problem. [1040] was reported from the live server
        // and that is exactly what it did.
        $title = 'Database not connected';
        $hint  = '';
        if (stripos($m, 'too many connections') !== false || strpos($m, '1040') !== false) {
            $title = 'The database server is full, just for a moment';
            $hint  = '<b>Nothing is wrong with this application and nothing is lost.</b> MySQL had no free connection '
                   . 'slots when this request arrived, so it refused one — and it stayed full through the automatic '
                   . 'retries too. Reload in a few seconds; it usually clears at once.<br><br>If it keeps happening, '
                   . 'the ceiling is simply too low for the number of apps sharing this MySQL server. Raise '
                   . '<code>max_connections</code> in the server\'s <code>my.cnf</code> (for example from 151 to 400) '
                   . 'and restart MySQL. If other apps hold large idle connection pools, trimming those frees slots too.';
        } elseif (stripos($m, 'access denied') !== false || strpos($m, '1045') !== false
                  || stripos($m, 'unknown database') !== false || strpos($m, '1049') !== false) {
            // Wrong user / password / database name is a setup problem, not a
            // fault to stare at: hand them the wizard, prefilled with the name
            // and host already tried, so they can correct it and save without
            // touching a file. (Skipped for the transient 1040 above, which is
            // not a setup problem at all.)
            if (function_exists('setup_render_db_form')) {
                $cfgNow = @require __DIR__ . '/config.php';
                setup_render_db_form([
                    'db_host' => $cfgNow['db']['host'] ?? 'localhost',
                    'db_name' => $cfgNow['db']['name'] ?? '',
                    'db_user' => $cfgNow['db']['user'] ?? '',
                ], stripos($m, 'unknown database') !== false || strpos($m, '1049') !== false
                    ? 'The user and password are accepted, but there is no database by that name on this server. On shared hosting the name usually carries an account prefix.'
                    : 'The database name is right but the user or password is not. Check them under cPanel → Databases.', true);
            }
        } elseif (stripos($m, 'connect') !== false || stripos($m, 'no such file') !== false || strpos($m, '2002') !== false) {
            $hint = 'The database server could not be reached at all. Check the <b>host</b> in <code>config.php</code> — '
                  . 'on most shared hosting it is <code>localhost</code>.';
        } else {
            $title = 'Database setup error';
            $hint  = 'The database is reachable but a table could not be set up. Send this message over and it will be '
                   . 'fixed quickly.';
        }
        ops_fatal($title, $hint, $m . "\n" . $e2->getFile() . ':' . $e2->getLine(), true);
    }
}
}   // end: the schema probe runs only when the code fingerprint has changed

// First-boot stamp for a company workspace opened directly (via its remembered
// session company, or its own subdomain): apply the owner details stashed when
// the company was created — its admin login, plan modules, seat cap and the
// first-login onboarding flag. The schema was just built above if this is the
// workspace's very first request. One-shot and guarded by the saas_provisioned
// setting, so it is a no-op once the workspace is live and never runs on the
// control install (current_tenant() is '' there).
if (function_exists('current_tenant') && current_tenant() !== '' && function_exists('saas_tenant_apply_bootstrap')) {
    try { saas_tenant_apply_bootstrap(current_tenant()); } catch (Throwable $e) {}
}

// Self-heal the cloud routing file on the control install. The routing file
// (tenants.php) is deliberately kept out of every upload, so a "delete then
// extract" re-upload can wipe it — which used to make cloud mode look switched
// off and every company un-openable. The control database is the durable source
// of truth (it survives uploads), so we rebuild the file from it whenever the
// file is missing the base domain or a company the database already knows. Runs
// only on the control install, and only actually writes when something is out of
// step, so ordinary requests pay just one settings read.
if (function_exists('current_tenant') && current_tenant() === '' && function_exists('tenant_registry_heal')) {
    try { tenant_registry_heal(); } catch (Throwable $e) {}
}

// One automatic, upload-proof backup a day per signed-in workspace. Cheap
// (guarded to once per session) and silent — never breaks a page if the backup
// store is unavailable. Snapshots live above the web root, so they survive the
// "delete every file, then re-upload" update method.
if (function_exists('backup_auto_daily')) { try { backup_auto_daily(); } catch (Throwable $e) {} }

// Notice, once per workspace, that its data file really exists — so that if the
// file ever goes missing the application KNOWS it is missing and refuses to
// create an empty one in its place. Control install only, one write per
// workspace in the life of the install, and never on the hot path afterwards.
if (function_exists('current_tenant') && current_tenant() === '' && function_exists('saas_tenant_seen_alive_sweep')) {
    try { saas_tenant_seen_alive_sweep(); } catch (Throwable $e) {}
}

// Locked out of the admin login? Drop a plain text file named
// "reset-admin.txt" in this folder (cPanel File Manager → New File) with the
// new password on the first line, then load any page once. The password is set,
// and the file deletes itself so it cannot be used twice or left lying around.
// It is safe because it needs file access to the server — the same trust as
// config.php — and nothing about it appears in the browser.
if (function_exists('admin_recovery_from_file')) admin_recovery_from_file();

// Apply the admin password from config.php whenever it changes — reliably, and
// independent of the code-fingerprint gate above, so "set the password in
// config.php, upload it, sign in" always works. Does nothing (one settings
// read) when the config password has not changed since it was last applied.
if (function_exists('admin_sync_from_config')) admin_sync_from_config();

// --- Router (single-segment routes; ids/tabs via query string) ---
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$route = trim($path, '/');
if ($route === 'index.php' || $route === '') $route = '';
if (isset($_GET['r'])) $route = trim($_GET['r'], '/');
$method = $_SERVER['REQUEST_METHOD'];

$pdo = db();

function view($name, $vars = []) {
    // The view identifier is captured BEFORE extract(), because extract() writes the
    // caller's variables into this scope and would otherwise overwrite $name itself.
    // A caller passing ['name' => 'Zoya Kapoor'] used to make this function look for
    // views/Zoya Kapoor.php — a 500 for most people, and (because views/admin.php
    // exists) the wrong page for anyone called "admin". $name is still extracted and
    // still reaches the template, so callers and templates are unaffected; only the
    // file this function opens is now immune. See docs/phase7/MY-WORK-DEFECT-FIX.md.
    $__view = (string)$name;
    extract($vars);
    // Buffered so every POST form on the page can be given its token on the way
    // out — one place, rather than 141 forms each relying on somebody remembering.
    ob_start();
    // Field-finding #9/#10 — a screen requested inside the in-page popup renders bare (no chrome) and every
    // form on it carries the _embed flag, so its post-save redirect closes the popup instead of navigating it.
    $__embed = function_exists('is_embed') && is_embed();
    // DEF-DIR-005 / DEF-QUA-010 — THE FRAME IS DRAWN IN ITS OWN SCOPE.
    //
    // The layout used to be required right here, in the screen's own scope, so
    // every variable it set for itself landed on top of the screen's: $u (the
    // signed-in user) replaced the portal user the "Change permissions" screen
    // was given — it showed the staff member and saved onto whichever portal
    // user had the same id; the flash loop's $m replaced the method on the
    // method screens; $office replaced the audit log's office filter. Now the
    // frame gets only what it reads from the screen (the title and the
    // breadcrumb hints), keeps everything it sets to itself, and hands the
    // bottom half only the two things it needs from the top. Nothing the
    // handler passed to view() can be overwritten by the frame, on any page.
    $__frame = static function ($__part, array $__in) {
        extract($__in);
        require __DIR__ . $__part;
        return ['cur' => $cur ?? null, 'isInsp' => $isInsp ?? false];
    };
    // The current address. Screens have always read it as $cur for their back
    // link (nav_back($cur)); it is given to them here, and only when the
    // handler did not pass a $cur of its own.
    $__route = trim((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
    if (!array_key_exists('cur', $vars)) $cur = $__route;
    $__top = $__frame($__embed ? '/views/layout_embed_top.php' : '/views/layout_top.php',
        ['title' => $title ?? null, 'nav_crumbs' => $nav_crumbs ?? null, 'nav_leaf' => $nav_leaf ?? null]);
    // A missing view file must never white-screen the whole app with a fatal
    // "Failed opening required" — that almost always means a stale or partial
    // deployment (the code asked for a page whose file is not on the server).
    // Show a contained message with a way back instead of taking the app down.
    $__viewFile = __DIR__ . "/views/$__view.php";
    if (is_file($__viewFile)) {
        require $__viewFile;
    } else {
        http_response_code(500);
        echo '<div class="panel" style="border-left:4px solid var(--bad)">'
           . '<h2 style="margin-top:0">This screen could not be loaded</h2>'
           . '<p class="muted">The page <code>' . htmlspecialchars($__view, ENT_QUOTES) . '</code> is not available on the server. '
           . 'This usually means the app files are out of date — a full redeploy of the application usually fixes it.</p>'
           . '<p style="margin-bottom:0"><a class="btn" href="/">← Back to dashboard</a></p></div>';
    }
    $__frame($__embed ? '/views/layout_embed_bottom.php' : '/views/layout_bottom.php',
        ['cur' => $__top['cur'] ?? $__route, 'isInsp' => $__top['isInsp'] ?? false]);
    $out = csrf_stamp_forms((string)ob_get_clean());
    //  Owner, 7 Dec 2026 — no link to a screen this person would be refused (lib/areas.php).
    if (function_exists('links_only_open')) $out = links_only_open($out);
    if ($__embed && function_exists('embed_stamp_forms')) $out = embed_stamp_forms($out);
    echo $out;
}

function find_partner($id) {
    $q = db()->prepare("SELECT * FROM business_partners WHERE id = ?");
    $q->execute([$id]);
    return $q->fetch();
}
function children($table, $pid, $order = 'id') {
    $q = db()->prepare("SELECT * FROM $table WHERE partner_id = ? ORDER BY $order");
    $q->execute([$pid]);
    return $q->fetchAll();
}

// --- PWA assets: served before the auth gate so field devices can install the
//     app and register the service worker. Also covers hosts whose rewrite rules
//     send every request here instead of serving the real file. ---
if ($route === 'sw.js' || $route === 'manifest.php' || strpos($route, 'assets/') === 0) {
    if ($route === 'manifest.php') { require __DIR__ . '/manifest.php'; exit; }
    //  Security (owner's OK, 9 Dec 2026): serve ONLY a real file inside assets/ (or sw.js itself),
    //  of a known picture/script/style/font type. Before this, "?r=assets/../config.local.php"
    //  passed the old check (it only asked "somewhere inside the app folder?") and handed any file
    //  in the app folder — settings, code — to anyone, signed in or not.
    [$file, $type] = asset_file_for_route($route, __DIR__);
    if ($file !== '') {
        header('Content-Type: ' . $type);
        header('X-Content-Type-Options: nosniff');
        if ($route === 'sw.js') { header('Service-Worker-Allowed: /'); header('Cache-Control: no-cache, max-age=0'); }
        else header('Cache-Control: public, max-age=86400');
        readfile($file); exit;
    }
    http_response_code(404); exit;
}

// Super Admin's own address (lib/superadmin.php): only the platform owner's
// sign-in exists there, and once locked the Super Admin screens open nowhere else.
// Razorpay's payment notice (webhook). Public — Razorpay has no account here —
// and checked by its signature; it only says which order to look at, and what
// is applied is read back from Razorpay itself (lib/saas_payments.php).
// Ahead of the Super Admin address gate, which turns away every page but the
// sign-in there — a notice must be accepted on whichever address it is sent to.
if ($route === 'razorpay-webhook' && $method === 'POST' && function_exists('rzp_webhook_route')) {
    rzp_webhook_route();   // always exits
}

if (function_exists('superadmin_address_gate')) superadmin_address_gate($route);

// --- Public routes ---
// $stage is 'password' for the ordinary form and 'code' once the password has
// been accepted and a second factor is still owed.
// After signing in: back to the screen a timed-out session was on (DEF-SAL-036), else home.
// Only an address on this site, and only for an hour.
function login_landing() {
    $a = $_SESSION['after_login'] ?? null; unset($_SESSION['after_login']);
    $to = is_array($a) ? (string)($a['to'] ?? '') : '';
    if ($to !== '' && (time() - (int)($a['at'] ?? 0)) < 3600 && $to[0] === '/' && substr($to, 0, 2) !== '//' && strpos($to, '\\') === false)
        return $to;
    return '/';
}
function render_login($error, $stage = 'password', $note = '') {
    require __DIR__ . '/views/login_page.php';
    exit;
}
if ($route === 'login') {
    if ($method === 'POST') {
        // The sign-in form carries a token too, so another site cannot quietly
        // sign somebody into an account of its choosing and then watch what
        // they file under it. The token is minted when the page is drawn, so a
        // missing one means the page is stale rather than that anything is wrong.
        if (!csrf_ok($_POST['_csrf'] ?? ''))
            return render_login('This sign-in page has been open a while. Please reload it and try again.');
        // ---- second stage: the six-digit code, or a recovery code ----------
        if (($_POST['stage'] ?? '') === 'code') {
            $pid = (int)($_SESSION['pending_uid'] ?? 0);
            $age = time() - (int)($_SESSION['pending_at'] ?? 0);
            $u   = $pid ? ops_one("SELECT * FROM users WHERE id=?", [$pid]) : null;
            // Five minutes to reach for a phone is generous; after that the
            // half-finished sign-in is thrown away rather than left lying open.
            if (!$u || $age > 300) {
                unset($_SESSION['pending_uid'], $_SESSION['pending_at']);
                return render_login('That took too long. Please sign in again.');
            }
            $code = trim((string)($_POST['code'] ?? ''));
            if (totp_verify($u['totp_secret'], $code) || recovery_code_spend($u, $code)) {
                $left = recovery_codes_left($u);
                complete_login($u);
                flash('Welcome, ' . user_name($u) . '.');
                if (strpos($code, '-') !== false)
                    flash('You signed in with a recovery code. ' . $left . ' left — generate a new set from Two-step sign-in.', 'warning');
                redirect(login_landing());
            }
            idems_log('user', $u['id'], 'LOGIN_FAILED', ['field'=>$u['username'] . ' (wrong code)']);
            $wait = login_fail($u['username']); login_fail(login_ip_key());
            if ($wait > 0) { unset($_SESSION['pending_uid']); return render_login('Too many failed attempts. Try again in ' . $wait . ' minute(s).'); }
            return render_login('That code is not right. Check the app and try the current one.', 'code');
        }

        // ---- first stage: username and password ----------------------------
        // The address is counted as well as the username: one machine working
        // through a list of logins never trips a per-username limit.
        $ipWait = login_ip_locked_for();
        if ($ipWait > 0) {
            idems_log('user', null, 'LOGIN_FAILED', ['field'=>'blocked source ' . client_ip()]);
            return render_login('Too many failed attempts from this connection. Try again in ' . $ipWait . ' minute(s).');
        }
        // ---- Single-URL SaaS: route the person to THEIR company by email ------
        // On the one product domain a person signs in with their email. Each
        // attempt starts from the control database so the cross-company directory
        // lookup is reliable; a match switches the live database to that company,
        // so the password is checked against — and the person lands in — their own
        // workspace. Additive: a plain username, or an install with no directory,
        // skips all of this and behaves exactly as before.
        $loginId = trim((string)($_POST['username'] ?? ''));
        if (function_exists('saas_leave_tenant')) saas_leave_tenant();
        // Re-take the connection: $pdo was opened at the top of the request, and
        // if the browser was last inside a company workspace it still points at
        // THAT company's database — the password was then checked against the
        // wrong users table and refused ("Invalid username or password").
        $pdo = db();
        // On the Super Admin address nobody is routed into a company.
        $onAdminHost = function_exists('on_superadmin_host') && on_superadmin_host();
        if (!$onAdminHost && $loginId !== '' && strpos($loginId, '@') !== false && function_exists('saas_login_lookup')) {
            $tk = saas_login_lookup($loginId);
            // Not in the directory yet? Ask the companies themselves, once, and
            // remember the answer. Only the company OWNER is ever written to the
            // directory at creation time, so without this every colleague added
            // afterwards is told their password is wrong. See saas_login_discover().
            if ($tk === '' && function_exists('saas_login_discover')) $tk = saas_login_discover($loginId);
            if ($tk !== '' && function_exists('saas_enter_tenant')) {
                saas_enter_tenant($tk);
                // Build + stamp the workspace the first time its owner signs in
                // (exec-free provisioning). This also refuses if we did not land
                // in the company's OWN database, so the password is never checked
                // against — and the person never lands in — the control store.
                if (function_exists('saas_tenant_ensure_ready') && !saas_tenant_ensure_ready($tk)) {
                    if (function_exists('saas_leave_tenant')) saas_leave_tenant();
                    // Back on the control database, so the real reason can be
                    // read. A missing data file is not "still being set up" —
                    // saying so would send the owner away to wait for something
                    // that is never going to happen.
                    $why = function_exists('saas_tenant_data_missing') ? saas_tenant_data_missing($tk) : '';
                    return render_login($why !== '' ? $why
                        : 'Your workspace is still being set up. Please try signing in again in a moment.');
                }
                $pdo = db();
            }
        }
        if (strpos($loginId, '@') !== false) {
            $q = $pdo->prepare("SELECT * FROM users WHERE username = ? OR email = ?");
            $q->execute([$loginId, $loginId]);
        } else {
            $q = $pdo->prepare("SELECT * FROM users WHERE username = ?");
            $q->execute([$loginId]);
        }
        $u = $q->fetch();
        if ($u && $u['is_active'] && login_allowed($u['username'])
            && password_verify($_POST['password'] ?? '', $u['password_hash'])) {
            if ($onAdminHost && user_role($u) !== 'MASTER_ADMIN') {
                if (function_exists('idems_log')) idems_log('user', $u['id'], 'LOGIN_FAILED', ['field'=>'not the platform owner — Super Admin address']);
                return render_login(superadmin_wrong_door_msg());
            }
            if (twofa_on($u)) {
                // Nothing is signed in yet. The session only remembers who is
                // half-way through, and for how long.
                session_regenerate_id(true);
                $_SESSION['pending_uid'] = $u['id'];
                $_SESSION['pending_at']  = time();
                return render_login(null, 'code');
            }
            complete_login($u);
            flash('Welcome, ' . user_name($u) . '.');
            redirect(login_landing());
        }
        // record failed attempts too — they matter for a compliance review
        if (function_exists('idems_log')) idems_log('user', $u['id'] ?? null, 'LOGIN_FAILED', ['field'=>substr((string)($_POST['username'] ?? ''), 0, 60)]);
        $wait = login_fail((string)($_POST['username'] ?? ''));
        login_fail(login_ip_key());
        // MILESTONE 13. Signing in with an e-mail belonging to another workspace
        // switches the live database BEFORE the password is checked — it has to,
        // because the password must be verified against that workspace's own
        // users table. What it must not do is STAY there when the password is
        // wrong: that left the session standing in a workspace the person had
        // just failed to enter, and before the identity was workspace-bound it
        // carried their existing login across with it. Step back out on every
        // failure, so a failed attempt leaves nothing behind.
        if (function_exists('saas_leave_tenant')) saas_leave_tenant();
        if ($wait > 0) return render_login('Too many failed attempts. Try again in ' . $wait . ' minute(s).');
        return render_login('Invalid username or password.');
    }
    if (current_user()) redirect('/');
    // DEF-SAL-036 — why they were signed out (idle / too long signed in).
    if (!empty($_SESSION['login_note'])) {
        $why = (string)$_SESSION['login_note']; unset($_SESSION['login_note']);
        return render_login(null, 'password', $why);
    }
    // A refused single sign-on handoff has a reason, and the person needs it.
    // "Invalid username or password" on a screen they never typed into is the
    // most confusing message this application could give them.
    if (!empty($_SESSION['sso_msg'])) {
        $ssoMsg = (string)$_SESSION['sso_msg'];
        unset($_SESSION['sso_msg']);
        return render_login($ssoMsg);
    }
    // Half-way through a handoff and a second factor is still owed.
    if (!empty($_SESSION['pending_uid'])) return render_login(null, 'code');
    return render_login(null);
}
if ($route === 'logout') {
    if (function_exists('idems_log') && current_user()) idems_log('user', current_user()['id'], 'LOGOUT', []);
    session_destroy(); redirect('/login');
}

// Self-service password recovery — public, in front of the login gate, because a
// person who has forgotten their password has no way through it. /forgot takes an
// e-mail and sends a one-time link; /reset sets the new password from that link.
if ($route === 'forgot' && function_exists('pwreset_forgot_route')) { pwreset_forgot_route($method); exit; }
if ($route === 'reset'  && function_exists('pwreset_reset_route'))  { pwreset_reset_route($method);  exit; }

// How we handle complaints has to be readable by anybody who wants to complain
// — ISO/IEC 17020 §7.5.1 asks for the description to be available to any
// interested party, and a page behind a password is not available to them. So
// this one page sits in front of the gate. It is read-only and takes nothing in.
if ($route === 'complaints-policy') {
    require __DIR__ . '/views/ops/complaints_policy.php';
    exit;
}

// "Verify it yourself" is the whole point, so it cannot sit behind a password.
// A client holding a report checks it here without an account and without
// asking us. It shows whether the report is genuine and unaltered — and
// nothing confidential.
if ($route === 'verify') {
    require __DIR__ . '/views/ops/verify.php';
    exit;
}

// Connect K1 — a professional's PUBLIC passport, reached via an unguessable
// share token (/p/<token>) and from the QR printed on it. Public like /verify:
// no account, dispatched in front of require_login(). It shows only verified
// credentials, live status and reputation — nothing confidential.
if (strncmp($route, 'p/', 2) === 0 && function_exists('connect_passport_route')) {
    connect_passport_route(substr($route, 2));   // renders a standalone page and exits
    exit;
}

// Field #17 — the report itself, downloadable from the public verification page.
// Public like /verify: gated only by the printed verify code, issued reports only,
// every access logged. Dispatched here, in front of require_login().
if ($route === 'verify-pdf') {
    if (function_exists('ops_verify_pdf')) ops_verify_pdf();
    else { http_response_code(404); echo 'Not available.'; }
    exit;
}

// Self-hosted self-service: a customer on their own server pays for users on
// THIS licence server. Public, because the caller has no account here — they are
// identified by their install id, and the only thing they can walk away with is
// a signed key for that id, issued only after a Razorpay payment we verify.
if (($route === 'buy' || $route === 'buy-verify') && function_exists('ops_buy')) {
    ops_buy($route, $method);   // renders a standalone page and exits
    exit;
}

// The client portal has its own sign-in, its own session key and its own table.
// It is dispatched HERE, in front of require_login(), because require_login()
// means a STAFF account — a client has none and must never be pushed towards
// one. Everything past this point is the staff application; nothing a client
// does ever reaches it. portal_route() always exits.
if ($route === 'portal' || strncmp($route, 'portal/', 7) === 0) {
    portal_route($route, $method);
    exit;
}

// The vendor portal — a THIRD audience, kept as separate from the client portal
// as the client portal is from staff: its own table (vendor_users), its own
// session key (vuid) and its own /vendor addresses. Dispatched here, in front of
// require_login(), for the same reason: a vendor has no staff account and must
// never be pushed towards one. cvp_vendor_route() always exits.
if (function_exists('cvp_vendor_route') && ($route === 'vendor' || strncmp($route, 'vendor/', 7) === 0)) {
    cvp_vendor_route($route, $method);
    exit;
}

// The freelancer portal — a FOURTH audience: an individual technical
// professional who listed THEMSELVES on the shared pool. Its own table
// (cx_professionals), its own session key (cxpid) and its own /pro addresses.
// Dispatched here, in front of require_login(), because a freelancer has no
// staff account. connect_pro_route() always exits.
if (function_exists('connect_pro_route') && ($route === 'pro' || strncmp($route, 'pro/', 4) === 0)) {
    connect_pro_route($route, $method);
    exit;
}

// Connect B1 — public organisation onboarding. An organisation applies for
// itself and lands as PENDING for a platform admin to approve. Public, in front
// of require_login(). connect_org_join_route() always exits.
if ($route === 'join' && function_exists('connect_org_join_route')) {
    connect_org_join_route($method);
    exit;
}

// Public "Start your workspace" — a new inspection company applies for its own
// OPERATIONS workspace (not a marketplace account). Lands as PENDING for the
// Super-Admin to approve, then the workspace is provisioned. Public, in front of
// require_login(); off by default until the operator turns signup on. Always exits.
// Self-serve: a company signs itself up, proves its e-mail with a code and is
// straight into its own workspace on a free trial (lib/selfserve.php). When the
// platform owner has not switched it on, /start falls back to /get-started.
if ($route === 'start' && function_exists('selfserve_route')) {
    selfserve_route($method);
    exit;
}
if ($route === 'get-started' && function_exists('tenant_signup_route')) {
    tenant_signup_route($method);
    exit;
}

// Connect — the ONE public front door for the marketplace. A single page where a
// professional, a company, or an agency creates an account or signs in. Public,
// in front of require_login(). connect_front_route() always exits.
if ($route === 'connect' && function_exists('connect_front_route')) {
    connect_front_route($method);
    exit;
}

// Guided "post-first" — a visitor types what they need on the landing page; we stash it
// and send them to create a company account, after which it pre-fills the hire form.
// Public, in front of require_login(). Permission is still enforced downstream (posting
// requires a client account); this only carries the intent through sign-up.
if ($route === 'connect/start') {
    $need = trim((string)($_GET['need'] ?? $_POST['need'] ?? ''));
    if ($need !== '') $_SESSION['connect_need'] = mb_substr($need, 0, 200);
    $isClient = function_exists('portal_user') && portal_user();
    redirect($isClient ? '/portal/hire' : '/join?type=COMPANY');
}

// A signed handoff from a sibling MGH application (Books, BlogPro, Ads Pro).
// It sits HERE, in front of require_login(), because its whole job is to satisfy
// that gate — and behind the portal dispatch, because a client is not a staff
// member and must never be handed a staff session. Accepted or refused, the
// token is stripped from the URL by redirecting: a token left in the address bar
// ends up in a bookmark, a browser history and the next Referer header.
if (function_exists('sso_accept') && isset($_GET['sso']) && $_GET['sso'] !== '') {
    $ssoOk = sso_accept((string)$_GET['sso']);
    $clean = strtok($_SERVER['REQUEST_URI'] ?? '/', '?');
    if ($ssoOk) { flash('Welcome, ' . user_name(current_user()) . '.'); redirect($clean ?: '/'); }
    redirect('/login');
}

// Mode-aware front door for an unauthenticated visitor on the bare root:
//   • CLOUD with the marketplace on → the Connect front door (the public face).
//   • LICENCE (a private operations copy, even one that bought Connect), or the
//     marketplace switched off → straight to the staff sign-in.
// install_front_route() encodes that choice. On the hosted cloud instance this is
// '/connect' exactly as before; a licence install opens on /login.
if ($route === '' && function_exists('current_user') && !current_user()) {
    $front = function_exists('install_front_route') ? install_front_route() : '/login';
    if ($front !== '' && $front !== '/') redirect($front);
}

// Phase 7 — public Careers page + application intake. A candidate browses the
// openings a company chose to advertise and applies with their details + résumé,
// creating a real candidate on the recruiter's desk. Public, in front of
// require_login(); enabled per-tenant (off ⇒ visitors go to staff login).
// careers_route() always exits.
if (($route === 'careers' || strpos($route, 'careers/') === 0) && function_exists('careers_route')) {
    careers_route($route, $method);
    exit;
}

// --- Everything below requires login ---
require_login();

// Once a day, on the first page somebody opens: lock the jobs that ran out of
// time and tell the four people who need to know. The rule bites on screen
// whether or not this runs; this is what sends the message when the host's cron
// has not been set up yet.
if (function_exists('joblock_sweep_daily')) joblock_sweep_daily();

// A laptop left open on a client's site is the realistic risk, not a clever
// attack. An idle session, and a session that has simply run long enough, both
// end here — and the person is told which it was rather than being dumped at a
// blank sign-in page for no stated reason.
$expired = session_expiry_reason();
if ($expired !== '') {
    idems_log('user', current_user()['id'] ?? null, 'LOGOUT', ['field'=>'session expired']);
    $_SESSION = []; session_destroy();
    session_start();
    // DEF-SAL-036 — the reason is shown ON the sign-in page (it never drew flash messages, so the
    // reason was lost), and what was being sent is kept: after signing in again the person goes back
    // to the screen they were on, with what they typed put back in its boxes.
    $_SESSION['login_note'] = $expired . ' Sign in again to carry on where you were.';
    if ($route !== '' && !in_array($route, ['login', 'logout'], true) && strpos($route, 'assets/') !== 0) {
        if ($method === 'POST') form_stash($route, $_POST);
        $uri = (string)($_SERVER['REQUEST_URI'] ?? '');
        $back = '/' . $route . ((string)parse_url($uri, PHP_URL_QUERY) !== '' ? '?' . parse_url($uri, PHP_URL_QUERY) : '');
        $_SESSION['after_login'] = ['to' => $back, 'at' => time()];
        if ($method === 'POST') $_SESSION['login_note'] .= ' What you typed has been kept.';
    }
    redirect('/login');
}
session_touch();
// "Last used", for the platform owner's inactivity rule (lib/selfserve.php).
if (function_exists('saas_touch_activity')) saas_touch_activity();

// Somebody still on the password they were handed, or on one that has aged out
// of the company's own rule, is sent to change it and can go nowhere else. The
// sign-out and the change screen itself stay reachable, or they would be stuck.
if (must_change_password(current_user())
    && !in_array($route, ['change-password', 'logout'], true)
    && strpos($route, 'assets/') !== 0) {
    flash(!empty(current_user()['must_change_pwd'])
        ? 'Please choose your own password before going any further.'
        : 'Your password has reached the age limit set for this company. Please choose a new one.', 'warning');
    redirect('/change-password');
}

// An expired subscription makes the system READ-ONLY, never locked. Every
// screen, export and PDF keeps working; only new records are refused. Locking a
// business out of its own invoices earns a chargeback and a bad review, and it
// has never once made anybody renew faster.
//
// This sits on the POST path only, so nothing that merely reads is touched, and
// the licence screen itself is exempt — a rule that blocks the screen you need
// in order to unlock the system is a support call, not a control.
if ($method === 'POST' && function_exists('lk_blocks_write') && lk_blocks_write($route)) {
    $st = lk_state();
    flash(($st['err'] ?: 'This subscription has ended.')
        . ' The system is read-only: everything can be opened, printed and exported, but nothing new can be saved. '
        . 'Paste a current licence key on the Licence screen to carry on.', 'error');
    redirect('/licence');
}

// The same rule for a company that signed itself up (lib/selfserve.php): when
// its free trial or paid period has ended it is VIEW-ONLY — every screen,
// export and PDF still opens; only saving is refused, with the way to fix it.
if ($method === 'POST' && function_exists('saas_blocks_write') && saas_blocks_write($route)) {
    $st = saas_access_state();
    $admin = function_exists('billing_can_manage') && billing_can_manage();
    flash((($st['was'] ?? '') === 'paid' ? 'Your plan has ended' : 'Your free trial has ended')
        . ', so your workspace is view-only: everything can be opened, printed and exported, but nothing new can be saved. '
        . ($admin ? 'Choose a plan to carry on.' : 'Ask your workspace owner to choose a plan.'), 'error');
    redirect($admin ? '/subscription' : '/');
}
// A hosted company at its storage allowance (trial or paid): new files are
// refused; everything else, and everything already stored, works as normal.
if ($method === 'POST' && function_exists('saas_storage_full') && saas_request_has_files() && saas_storage_full()) {
    if (function_exists('form_stash')) form_stash($route, $_POST);
    $__trial = saas_access_state()['mode'] === 'trial';
    $__self  = saas_is_selfserve();
    flash(($__trial ? 'Your free-trial storage is full' : 'Your storage is full') . ', so this file was not added. '
        . ($__self ? ($__trial ? 'Choose a plan' : 'Add storage on Your subscription') : 'Ask your workspace owner to add storage')
        . ' to add more files — nothing else you typed has been lost.', 'error');
    redirect('/' . $route);
}

// Refuse any state-changing request that did not come from one of our own
// pages. Without this, a page somebody visits in another tab can make their
// browser approve, delete or create things here using their own session, and
// nothing afterwards would look wrong. The one-shot ticket below is a different
// thing entirely — it is minted in the browser and only stops double-posting.
// DEF-SAL-003 — a file bigger than the server accepts arrives as an EMPTY post (PHP drops the whole
// body), so it has no security token either. Ask about the size FIRST: the person is told the file is
// too large and what the limit is, and goes back to the page the form was on — not "session timed
// out", and not a blank page for routes that have no screen of their own (letterhead, signature).
if ($method === 'POST' && function_exists('upload_post_too_large') && upload_post_too_large()) {
    $limitMb = max(1, (int)floor(upload_post_max_bytes() / 1048576));
    flash('That file is too large — the limit is ' . $limitMb . ' MB. Nothing was saved. Choose a smaller file (or compress it) and try again.', 'error');
    redirect_back('');
}

if ($method === 'POST' && !csrf_ok($_POST['_csrf'] ?? '')) {
    idems_log('user', current_user()['id'] ?? null, 'CSRF_REJECTED', ['field' => substr($route, 0, 60)]);
    // Keep what they typed. The old message said "nothing was changed", which was
    // true about the database and a lie about the twenty fields somebody had just
    // filled in — they came back to an empty form.
    form_stash($route, $_POST);
    flash('Your session had timed out, so that was not saved. '
        . 'Everything you typed is still here — press the button again.', 'warning');
    redirect('/' . $route);
}

// First-run setup wizard (Phase B). The database is up but the Master Admin has
// never been through setup: gather the few things only they can decide, then
// never show it again. Sits after the CSRF gate so its own POST is protected,
// and lets change-password / logout through so nobody can be trapped.
if ($route === 'setup' || $route === 'setup-save') { ops_setup($route, $method); return; }
if (function_exists('setup_needed') && setup_needed() && is_master()
    && !in_array($route, ['logout', 'change-password'], true) && strpos($route, 'assets/') !== 0) {
    redirect('/setup');
}

// Every file attached anywhere in this app passes through here before a handler
// sees it. Uploads are held in the database and never written to disk, so one
// can't be executed; this is the second guard — a file whose contents disagree
// with what it claims to be, or which is script under any name, is refused at
// the door rather than stored and served back to a colleague later.
if ($method === 'POST' && !empty($_FILES)) {
    $badUpload = uploads_reject_reason();
    if ($badUpload !== '') {
        idems_log('user', current_user()['id'] ?? null, 'UPLOAD_REFUSED', ['field'=>substr($badUpload, 0, 200)]);
        flash($badUpload . ' Nothing else on the form was saved either — please attach a different file and submit again.', 'error');
        redirect_back($route);
    }
}

// One submission, one record. Every form carries a one-shot ticket; the first
// POST spends it and any replay of that same POST is turned away here, before a
// handler can write a second row. This is the guard that stops an inspector's
// expenses appearing twice when the offline queue re-sends an entry the server
// had already saved, and it costs nothing on a normal submission.
if ($method === 'POST' && isset($_POST['_ft'])) {
    if (!form_token_spend($_POST['_ft'])) {
        flash('That was already saved — the form was sent twice, so the second copy was ignored.', 'warning');
        // Back to the record they were on. The referrer arrives as a full
        // address, so it has to be parsed rather than tested for a leading "/";
        // done the naive way, the id is dropped and they land on an empty list.
        redirect_back($route);
    }
}

// Plan 42 step A (owner, 18 Nov 2026) — a screen whose feature switch is OFF
// is refused here, by its address too, before any handler runs. Core screens
// (Admin, users, settings, Modules & features …) are never switched off.
if (function_exists('feat_migrate')) feat_migrate();
if (function_exists('feat_route_blocked') && ($featKey = feat_route_blocked($route)) !== '') { feat_deny($featKey); return; }

if ($route === '') {
    // A brand-new company is guided to the welcome / getting-started once, instead of
    // landing on a deep module with no orientation. Only while setup is incomplete, only
    // for signed-in staff, and only once per session (so it never loops and an established
    // company never sees it — its steps are already done).
    // M11 — the decision now lives in ONE place, ops_landing_decide(), which is a
    // pure function and can be read and tested. This block still performs the
    // redirect and still owns the once-per-session flags, because those are side
    // effects and the resolver has none.
    //
    // M11 also fixes a real defect here. The comment below said "once per session
    // EITHER WAY", but $_SESSION['onb_seen'] was set only on the cockpit branch —
    // so an ordinary member of staff in a company whose setup was unfinished was
    // sent to /welcome EVERY time they clicked Home, and could never reach their
    // dashboard. The flag is now set on both paths, which is what the comment
    // always said and what "Home" has to mean.
    $__land = function_exists('ops_landing_decide')
        ? ops_landing_decide(current_user(), !empty($_SESSION['onb_seen']), !empty($_SESSION['ws_landed']))
        : ['route' => '', 'mode' => 'dashboard', 'why' => ''];

    if ($__land['mode'] === 'cockpit' || $__land['mode'] === 'welcome') {
        $_SESSION['onb_seen'] = 1;
        redirect($__land['route']);
    }
    // Configurable role workspaces — send the user to their landing page once per
    // session (their personal start page, else their role's configured landing).
    // Only fires when configured and only to a screen they may open; otherwise the
    // dashboard shows as before. Once per session so "Home" still reaches the dashboard.
    if (function_exists('current_user') && current_user() && empty($_SESSION['ws_landed'])) {
        $_SESSION['ws_landed'] = 1;
        if ($__land['mode'] === 'role' && $__land['route'] !== '') redirect($__land['route']);
    }
    // A recruitment-only company (Operations not licensed, People & hiring on) gets
    // the Recruitment command centre as its HOME — not the operations / service
    // dashboard, which is meaningless without inspections, jobs and invoicing. The
    // control install and any plan that includes Operations keep the full board.
    if (function_exists('licence_enabled') && !licence_enabled('operations') && licence_enabled('hr')
        && function_exists('ops_recruitment_home') && function_exists('recruit_home_can') && recruit_home_can()) {
        return ops_recruitment_home($method);
    }
    // Owner, 2 Dec 2026 (answer 4): Coordinators and Assistant Managers have their own
    // Home — the coordinator dashboard (lib/coorddash.php). Everyone else: as before.
    if (function_exists('coord_home_for') && coord_home_for()) return ops_coord_home();
    // Counted with the SAME branch rule as the register these tiles link to, so
    // the number on the dashboard and the rows in the directory always agree.
    [$bw, $ba] = function_exists('scope_office_clause') ? scope_office_clause('home_branch_id') : ['1=1', []];
    $clients = (int)ops_val("SELECT COUNT(*) FROM business_partners WHERE is_client=1 AND $bw", $ba);
    $vendors = (int)ops_val("SELECT COUNT(*) FROM business_partners WHERE is_vendor=1 AND $bw", $ba);
    return view('dashboard', ['clients' => $clients, 'vendors' => $vendors]);
}

if ($route === 'clients' || $route === 'vendors') {
    ops_require(can('mod.' . $route . '.view'), 'You don’t have access to the ' . ucfirst($route) . ' module. Ask your administrator.');
    $roleField = $route === 'clients' ? 'is_client' : 'is_vendor';
    $q = trim($_GET['q'] ?? '');
    $status = trim($_GET['status'] ?? '');
    $page = max(1, (int)($_GET['page'] ?? 1));
    $per = 40;
    $where = "$roleField = 1";
    $args = [];
    // ------------------------------------------------------------------
    //  Owner decision: a branch sees ITS OWN parties, not the whole company's.
    //
    //  business_partners.home_branch_id has existed (and been editable on the
    //  360 screen) since the beginning, but nothing ever scoped on it, so every
    //  branch read the entire directory.
    //
    //  A party with NO branch set stays visible to everyone. That is deliberate,
    //  and it is the same rule leads, opportunities and complaints already use:
    //  every existing party is unassigned today, so a strict filter would empty
    //  this register for every branch user the moment it shipped. As each party
    //  is given a branch it leaves the shared pool and belongs to that branch —
    //  the directory tightens as the data is filled in, instead of going dark.
    // ------------------------------------------------------------------
    [$pw, $pa] = function_exists('scope_office_clause') ? scope_office_clause('home_branch_id') : ['1=1', []];
    if ($pw !== '1=1') { $where .= " AND $pw"; foreach ($pa as $pa0) $args[] = $pa0; }
    if ($status) { $where .= " AND status = ?"; $args[] = $status; }
    if ($q) {
        $where .= " AND (legal_name LIKE ? OR display_name LIKE ? OR code LIKE ? OR gstin LIKE ? OR pan LIKE ?)";
        for ($i = 0; $i < 5; $i++) $args[] = "%$q%";
    }
    $total = (int)(function() use ($pdo, $where, $args) {
        $s = $pdo->prepare("SELECT COUNT(*) FROM business_partners WHERE $where"); $s->execute($args); return $s->fetchColumn();
    })();
    $s = $pdo->prepare("SELECT * FROM business_partners WHERE $where ORDER BY legal_name LIMIT $per OFFSET " . (($page - 1) * $per));
    $s->execute($args);
    $rows = $s->fetchAll();
    //  The SAME client register, opened from Sales (owner, 18 Nov 2026: "the firm
    //  shall be universal — opened from Sales as well as from Directory"). The
    //  Sales view only adds columns read from the existing deals, ledger and
    //  activities; it is not a second customer list.
    $salesView = $route === 'clients' && ($_GET['view'] ?? '') === 'sales' && function_exists('sx_can') && sx_can();
    if ($salesView && function_exists('nav_under')) nav_under('clients', 'sales');
    return view('list', [
        'rows' => $rows, 'total' => $total, 'roleField' => $roleField,
        'salesView' => $salesView, 'salesOk' => $route === 'clients' && function_exists('sx_can') && sx_can(),
        'salesCols' => $salesView ? sx_client_sales_cols(array_map(fn($r) => (int) $r['id'], $rows)) : [],
        'title' => $route === 'clients' ? T_REG('client') : T_REG('vendor'),
        'subtitle' => $route === 'clients'
            ? Tlp('client') . ', contacts, contracts and billing references'
            : Tlp('manufacturer') . ', ' . Tlp('supplier') . ', plants and their contacts',
        'q' => $q, 'status' => $status, 'page' => $page, 'pages' => (int)ceil($total / $per),
    ]);
}

if ($route === 'partner-new') {
    if (function_exists('nav_under')) nav_under('partner-new', (($_GET['role'] ?? $_POST['is_vendor'] ?? '') === 'is_vendor' || (!empty($_POST['is_vendor']) && empty($_POST['is_client']))) ? 'vendors' : 'clients');
    // R1 — client/vendor create runs before the module gate, so guard it here.
    // Editing commercial master data needs the clients/vendors edit right; a
    // coordinator may also onboard a party while raising a call (intake).
    ops_require(partner_can_add(),
        'You do not have permission to add ' . Tl('client') . ' / ' . Tl('vendor') . ' records.');
    // Picker mode: the form was opened in a small window from a "+ Add new" link
    // beside a dropdown (quote, call, candidate…). On save we hand the new record
    // back to that window instead of redirecting, so it is selected there.
    $picker = !empty($_POST['picker']) || !empty($_GET['picker']);
    if ($method === 'POST') {
        $b = $_POST;
        // A refused save re-shows the form WITH what was typed ('old'), never empty.
        $formVars = ['partner' => null, 'defaultRole' => !empty($b['is_vendor']) && empty($b['is_client']) ? 'is_vendor' : 'is_client',
                     'offices' => offices_list(), 'picker' => $picker, 'old' => $_POST];
        // sub-contractor is a manpower vendor → force the vendor role on
        if (!empty($b['is_subcontractor'])) $b['is_vendor'] = 1;
        if (empty($b['is_client']) && empty($b['is_vendor']) && empty($b['is_subcontractor'])) {
            return view('form', $formVars + ['error' => 'Select at least one role (Client / Vendor / Both).']);
        }
        // §WO-1 — commercial terms are required for a client (or a client+vendor),
        // because their invoices carry agreed terms. A vendor-only record needs
        // none, so adding a vendor while raising a call stays quick.
        if (!empty($b['is_client']) && trim((string)($b['payment_terms'] ?? '')) === '') {
            return view('form', $formVars + ['error' => 'Payment terms are required for a ' . Tl('client') . ' (used on their invoices). A vendor-only record does not need them.']);
        }
        if (($why = partner_status_reason_problem($b['status'] ?? 'ACTIVE', $b['status_reason'] ?? '')) !== '')
            return view('form', $formVars + ['error' => $why]);
        //  Owner, 21 Nov 2026 (D1–D4): a CLIENT needs its GSTIN and PAN — or a
        //  recorded reason for not having them — and is matched against the central
        //  customer list. The GSTIN's check digit is verified; the PAN is the one
        //  inside the GSTIN. A vendor-only record keeps them optional.
        $cid = custid_from_input($b, !empty($b['is_client']));
        if ($cid['err'] !== '') return view('form', $formVars + ['error' => $cid['err']]);
        $gstin = $cid['gstin']; $pan = $cid['pan']; $state = $cid['state'];
        $m = custid_match($b['legal_name'] ?? '', $gstin, $pan, 0);
        if ($m['kind'] === 'GSTIN')
            return view('form', $formVars + ['error' => custid_match_message($m, $gstin)]);
        if ($m['kind'] === 'PAN') {
            $other = $m['row'];
            //  The same PAN with a new GSTIN: the same company in another state. Not a
            //  second record — a billing location of the one on file, once the person
            //  says so (and may edit that record).
            if (!empty($b['is_client']) && $gstin !== '' && (int) ($b['add_location_to'] ?? 0) === (int) $other['id']) {
                $tp = find_partner((int) $other['id']);
                ops_require($tp && custid_can_edit($tp), 'You cannot change ' . ($other['legal_name'] ?? 'that record') . '.');
                $r = custid_add_location((int) $other['id'], ['gstin' => $gstin, 'label' => trim((string) ($b['display_name'] ?? '')) ?: state_from_gstin($gstin)]);
                if (!empty($r['err'])) return view('form', $formVars + ['error' => $r['err']]);
                if ($picker) {
                    $payload = json_encode(['type' => 'exaact:partner-added', 'id' => (int) $other['id'], 'name' => (string) $other['legal_name'], 'code' => (string) $other['code'],
                                            'roles' => ['client' => true, 'vendor' => false]], JSON_UNESCAPED_UNICODE);
                    header('Content-Type: text/html; charset=utf-8');
                    echo '<!doctype html><meta charset="utf-8"><title>Saved</title><body style="font:15px/1.5 system-ui,Segoe UI,Arial;padding:2rem;color:#1e293b">'
                       . '<p><strong>' . htmlspecialchars($other['code'] . ' — ' . $other['legal_name'], ENT_QUOTES) . '</strong>: billing location added and selected on the form.</p>'
                       . '<script>try{(window.opener||window.parent).postMessage(' . $payload . ',location.origin);}catch(e){}setTimeout(function(){try{window.close();}catch(e){}},200);</script>';
                    exit;
                }
                flash(state_from_gstin($gstin) . ' (GSTIN ' . $gstin . ') added as a billing location of ' . $other['code'] . ' — ' . $other['legal_name'] . '. No second ' . Tl('client') . ' was created.');
                redirect('/partner?id=' . (int) $other['id'] . '#billing-locations');
            }
            $offer = (!empty($b['is_client']) && $gstin !== '') ? ['id' => (int) $other['id'], 'name' => trim($other['code'] . ' — ' . $other['legal_name'])] : null;
            return view('form', $formVars + ['error' => $offer ? custid_match_message($m, $gstin)
                : "This company already exists as {$other['code']} — {$other['legal_name']} (matched by PAN). Open it from the Clients/Vendors list and tick the extra role instead of creating a duplicate.",
                'cidOffer' => $offer]);
        }
        //  A TAN is an identifier too.
        if (trim((string) ($b['tan'] ?? '')) !== '' && ($dup = find_duplicate_partner('', '', '', $b['tan'], 0)))
            return view('form', $formVars + ['error' => "This company already exists as {$dup['row']['code']} — {$dup['row']['legal_name']} (matched by TAN). Open it from the Clients/Vendors list and tick the extra role instead of creating a duplicate."]);
        //  A similar NAME is a warning only (owner Q-02): the person confirms it is a different company.
        if ($m['kind'] === 'NAME' && empty($b['dup_ok']))
            return view('form', $formVars + ['error' => custid_match_message($m) . ' Open it and tick the extra role if it is the same company.', 'dupOffer' => true]);
        $b['client_type'] = resolve_new_lookup('client_type', $b['client_type'] ?? '', $b['client_type_new'] ?? '');
        $b['industry'] = resolve_new_lookup('industry', $b['industry'] ?? '', $b['industry_new'] ?? '');
        $branchId = ($b['home_branch_id'] ?? '') !== '' ? (int)$b['home_branch_id'] : null;
        $code = gen_partner_code($branchId, ($b['display_name'] ?? '') ?: ($b['legal_name'] ?? ''));
        $ins = $pdo->prepare("INSERT INTO business_partners (code,legal_name,display_name,is_client,is_vendor,is_subcontractor,client_type,industry,ownership_type,status,gstin,pan,cin,tan,msme_udyam,state,website,description,payment_terms,credit_days,home_branch_id,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
        $ins->execute([$code, $b['legal_name'], $b['display_name'] ?? '', !empty($b['is_client'])?1:0, !empty($b['is_vendor'])?1:0, !empty($b['is_subcontractor'])?1:0, $b['client_type'] ?? '', $b['industry'] ?? '', $b['ownership_type'] ?? '', $b['status'] ?? 'ACTIVE', $gstin, $pan, $b['cin'] ?? '', $b['tan'] ?? '', $b['msme_udyam'] ?? '', $state, $b['website'] ?? '', $b['description'] ?? '', $b['payment_terms'] ?? '', (int)($b['credit_days'] ?? 0), $branchId, date('c')]);
        $id = $pdo->lastInsertId();
        if (!empty($b['is_client']) || $gstin !== '' || $pan !== '') custid_save((int) $id, $cid);
        $pdo->prepare("UPDATE business_partners SET status_reason=? WHERE id=?")
            ->execute([partner_status_needs_reason($b['status'] ?? 'ACTIVE') ? substr(trim((string)($b['status_reason'] ?? '')), 0, 400) : '', $id]);
        $pdo->prepare("UPDATE business_partners SET inspection_types=? WHERE id=?")
            ->execute([implode(',', array_filter((array)($b['inspection_types'] ?? []))), $id]);
        // What a man-month means for this client, when their contract differs
        // from the company default. Blank falls back, which is the common case.
        $mmB = (string)($b['manmonth_basis'] ?? '');
        if (!isset(MANMONTH_BASES[$mmB])) $mmB = '';
        $pdo->prepare("UPDATE business_partners SET manmonth_basis=?, manmonth_min_days=? WHERE id=?")
            ->execute([$mmB, (int)($b['manmonth_min_days'] ?? 0), $id]);
        partner_save_geofence($pdo, $id, $b);
        custom_save('partner', $id, $b);
        // Primary contact carried in from the lead / inquiry / quote this client
        // was added against — so the person we already know lands on the client
        // master, not re-keyed later. Only when a name was actually provided.
        $pcName = trim((string)($b['contact_name'] ?? ''));
        $clash = [];
        if ($pcName !== '') {
            $pcMobile = trim((string)($b['contact_mobile'] ?? '')) ?: trim((string)($b['contact_phone'] ?? ''));
            $pdo->prepare("INSERT INTO partner_contacts (partner_id,name,email,mobile,is_primary) VALUES (?,?,?,?,1)")
                ->execute([$id, substr($pcName, 0, 150), substr(trim((string)($b['contact_email'] ?? '')), 0, 200), substr($pcMobile, 0, 40)]);
            $clash = function_exists('partner_contact_clash') ? partner_contact_clash($pcMobile, $b['contact_email'] ?? '', (int) $id) : [];
        }
        // Whatever sales already knew about this company: the inspections they
        // asked for, the person they were talking to, and the inquiries and
        // quotations that only ever carried the name.
        $carry = function_exists('partner_carry_from_crm') ? partner_carry_from_crm($id, $b['legal_name']) : null;
        $note = $carry ? partner_carry_text($carry) : '';
        if ($picker) {
            // Hand the new partner back to the window that opened this form, so the
            // dropdown it was launched from selects it — no minimal duplicate record.
            $nm = ($b['display_name'] ?? '') !== '' ? $b['display_name'] : ($b['legal_name'] ?? $code);
            $payload = json_encode([
                'type'  => 'exaact:partner-added',
                'id'    => (int)$id,
                'name'  => $nm,
                'code'  => $code,
                'roles' => [
                    'client' => !empty($b['is_client']),
                    'vendor' => !empty($b['is_vendor']) || !empty($b['is_subcontractor']),
                ],
            ], JSON_UNESCAPED_UNICODE);
            header('Content-Type: text/html; charset=utf-8');
            echo '<!doctype html><meta charset="utf-8"><title>Saved</title>'
               . '<body style="font:15px/1.5 system-ui,Segoe UI,Arial;padding:2rem;color:#1e293b">'
               . '<p><strong>' . htmlspecialchars($code . ' — ' . $nm, ENT_QUOTES) . '</strong> created and selected on the form.</p>'
               . '<p style="color:#64748b">You can close this tab if it does not close by itself.</p>'
               . '<script>try{(window.opener||window.parent).postMessage(' . $payload . ',location.origin);}catch(e){}'
               . 'setTimeout(function(){try{window.close();}catch(e){}},200);</script>';
            exit;
        }
        //  Owner, 8 Dec 2026 — a new vendor a client proposed on a portal request: its address is
        //  added and the request now points at this vendor; back to the requests to raise the call.
        if ((int)($b['from_request'] ?? 0) > 0 && function_exists('preq_vendor_created')) {
            $nvName = preq_vendor_created((int)$id, (int)$b['from_request']);
            if ($nvName !== '') {
                flash("$code created from the client's portal request, with the address they gave. Now raise the " . Tl('call') . ' from the request.');
                if (!empty($clash)) flash(partner_contact_clash_msg($clash), 'warning');
                redirect('/portal-users#requests');
            }
        }
        flash("$code created." . ($note !== '' ? ' ' . $note : ''));
        if (!empty($clash)) flash(partner_contact_clash_msg($clash), 'warning');
        redirect("/partner?id=$id" . ($note !== '' ? '&tab=contacts' : ''));
    }
    //  Owner, 8 Dec 2026 — "Add to vendor master" from a client's portal request opens this one
    //  form filled in from what the client typed; every check below runs on save as usual.
    $fromReq = (int)($_GET['from_request'] ?? 0);
    if ($fromReq > 0 && function_exists('portal_staff_request') && function_exists('preq_partner_form_old')
        && ($pr = portal_staff_request($fromReq)) && ($pr['nv_status'] ?? '') === 'PENDING') {
        return view('form', ['partner' => null, 'defaultRole' => 'is_vendor', 'error' => null, 'offices' => offices_list(), 'pcfvals' => [],
                             'picker' => false, 'old' => preq_partner_form_old($pr)]);
    }
    return view('form', ['partner' => null, 'defaultRole' => $_GET['role'] ?? 'is_client', 'error' => null, 'offices' => offices_list(), 'pcfvals' => [], 'picker' => $picker]);
}

// A customer's billing locations (owner, 21 Nov 2026: D1/D4) — added, renamed
// or stopped by whoever may edit the client record, within its office.
if ($route === 'partner-billing-location' && $method === 'POST') {
    $p = find_partner((int)($_GET['id'] ?? 0));
    if (!$p) { http_response_code(404); return view('notfound'); }
    ops_require(custid_can_edit($p), 'You do not have permission to edit ' . Tl('client') . ' records.');
    $do = (string) ($_POST['do'] ?? '');
    if ($do === 'add') {
        $r = custid_add_location((int) $p['id'], $_POST);
        flash(!empty($r['err']) ? $r['err'] : (!empty($r['same_gstin']) ? 'Billing address added under the same GSTIN.' : 'Billing address added.'), !empty($r['err']) ? 'error' : 'success');
    } elseif ($do === 'update') {
        $e = custid_update_location((int) $p['id'], (int) ($_POST['loc'] ?? 0), $_POST);
        flash($e !== '' ? $e : 'Billing address saved.', $e !== '' ? 'error' : 'success');
    } elseif ($do === 'stop') {
        $e = custid_stop_location((int) $p['id'], (int) ($_POST['loc'] ?? 0));
        flash($e !== '' ? $e : 'That location is no longer offered for new bills. Bills already raised keep it.', $e !== '' ? 'error' : 'success');
    }
    // Back to the page the box was on: the master record or the Sales customer
    // page (owner, 25 Nov 2026: Q3). Only these two — never a free address.
    redirect(custid_back_url($_POST, (int) $p['id']));
}

// Owner, 29 Nov 2026 — "there is no option to edit the address". Every address of a
// record can be changed with the same boxes it was added with. The /partner-add gate
// and its office boundary; no new right. A billing address keeps its GSTIN.
if ($route === 'partner-address-edit' && $method === 'POST') {
    $p = find_partner((int)($_GET['id'] ?? 0));
    if (!$p) { http_response_code(404); return view('notfound'); }
    ops_require(is_master() || can('mod.clients.edit') || can('mod.vendors.edit')
        || (function_exists('is_coordinator_level') && is_coordinator_level()),
        'You do not have permission to change ' . Tl('client') . ' / ' . Tl('vendor') . ' records.');
    ops_require(!function_exists('partner_can_write') || partner_can_write($p),
        function_exists('partner_write_denied_msg') ? partner_write_denied_msg($p) : 'That record belongs to another office.');
    $err = addr_update((int) $p['id'], (int) ($_POST['addr'] ?? 0), $_POST);
    flash($err !== '' ? $err : 'Address saved.', $err !== '' ? 'error' : 'success');
    redirect(function_exists('custid_back_url') ? custid_back_url($_POST + ['back' => 'addresses'], (int) $p['id']) : '/partner?id=' . (int) $p['id'] . '&tab=addresses');
}

// Owner test BL-03 (27 Nov 2026) — mark one of the record's own addresses as its head
// office. The /partner-add gate and its office boundary; no new right.
if ($route === 'partner-address-head-office' && $method === 'POST') {
    $p = find_partner((int)($_GET['id'] ?? 0));
    if (!$p) { http_response_code(404); return view('notfound'); }
    ops_require(is_master() || can('mod.clients.edit') || can('mod.vendors.edit')
        || (function_exists('is_coordinator_level') && is_coordinator_level()),
        'You do not have permission to change ' . Tl('client') . ' / ' . Tl('vendor') . ' records.');
    ops_require(!function_exists('partner_can_write') || partner_can_write($p),
        function_exists('partner_write_denied_msg') ? partner_write_denied_msg($p) : 'That record belongs to another office.');
    $e = custid_mark_head_office((int) $p['id'], (int) ($_POST['addr'] ?? 0));
    flash($e !== '' ? $e : 'Head-office address set. The Main billing line now uses it.', $e !== '' ? 'error' : 'success');
    redirect('/partner?id=' . (int) $p['id'] . '&tab=addresses');
}

// Owner test BL-07 (27 Nov 2026) — "who already has this GSTIN?", asked as it is typed
// or pasted, before Save. Read-only; POST with the page's token; only for people who
// would get the same answer as a refusal on Save; returns the code and name, no more.
if ($route === 'gstin-who') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    if ($method !== 'POST' || !function_exists('custid_lookup_can') || !custid_lookup_can()) {
        http_response_code(403); echo json_encode(['kind' => 'DENIED', 'text' => '']); exit;
    }
    echo json_encode(custid_gstin_who((string) ($_POST['gstin'] ?? ''), (int) ($_POST['exclude'] ?? 0)), JSON_UNESCAPED_UNICODE);
    exit;
}

// Owner, 28 Nov 2026 — "is this name a customer of ours?", asked as a lead, deal or
// enquiry name is typed. Read-only; POST with the page's token; only for people who may
// add a lead, deal or enquiry (they already see this client list in those forms); the
// person's own office scope; returns code, name and town — no more.
if ($route === 'customer-match') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    if ($method !== 'POST' || !function_exists('partner_match_can') || !partner_match_can()) {
        http_response_code(403); echo json_encode(['matches' => [], 'denied' => true]); exit;
    }
    if ((int) ($_POST['id'] ?? 0) > 0) { echo json_encode(['customer' => partner_match_by_id((int) $_POST['id'])], JSON_UNESCAPED_UNICODE); exit; }
    $mm = partner_name_matches((string) ($_POST['name'] ?? ''), 5);
    $rows = array_merge(array_map(fn($m) => $m + ['exact' => true], $mm['exact']), array_map(fn($m) => $m + ['exact' => false], $mm['close']));
    echo json_encode(['matches' => array_slice($rows, 0, 5)], JSON_UNESCAPED_UNICODE);
    exit;
}

// D1 — move an existing branch company (same PAN) under its main customer as a
// billing location. Preview on GET; only a person pressing the button, with a
// reason, does it. The same people who may merge duplicate records.
if ($route === 'partner-move-under') {
    $p = find_partner((int)($_GET['id'] ?? 0));
    if (!$p) { http_response_code(404); return view('notfound'); }
    ops_require((is_master() || can('settings.manage') || can('mod.clients.edit')) && custid_can_edit($p),
        'You cannot join ' . Tlp('client') . '.');
    $pv = custid_move_preview((int) $p['id']);
    if (empty($pv['err']) && !custid_can_edit($pv['main'])) $pv = ['err' => 'The main ' . Tl('client') . ' belongs to an office you cannot change.', 'branch' => $p];
    if ($method === 'POST') {
        if (!empty($pv['err'])) { flash($pv['err'], 'error'); redirect('/partner?id=' . (int) $p['id']); }
        if (empty($_POST['confirm'])) { flash('Tick that you have checked the list first.', 'error'); redirect('/partner-move-under?id=' . (int) $p['id']); }
        $r = custid_move_apply((int) $p['id'], (string) ($_POST['reason'] ?? ''));
        if (!empty($r['err'])) { flash($r['err'], 'error'); redirect('/partner-move-under?id=' . (int) $p['id']); }
        flash($p['code'] . ' — ' . $p['legal_name'] . ' is now part of ' . $pv['main']['legal_name'] . (!empty($r['location_id']) ? ', as a billing location' : '') . '. Its invoices print exactly as before.');
        redirect('/partner?id=' . (int) $r['main_id'] . '#billing-locations');
    }
    return view('ops/partner_move', ['pv' => $pv]);
}

if ($route === 'partner-edit') {
    // R1 — client/vendor edit runs before the module gate; guard it here.
    ops_require(is_master() || can('mod.clients.edit') || can('mod.vendors.edit')
        || (function_exists('is_coordinator_level') && is_coordinator_level()),
        'You do not have permission to edit ' . Tl('client') . ' / ' . Tl('vendor') . ' records.');
    $p = find_partner((int)($_GET['id'] ?? 0));
    if (!$p) { http_response_code(404); return view('notfound'); }
    if (function_exists('nav_under')) nav_under('partner-edit', !empty($p['is_client']) || empty($p['is_vendor']) ? 'clients' : 'vendors',
        ['label' => partner_name($p), 'url' => '/partner?id=' . (int) $p['id']]);
    // The office boundary. Having the right to edit clients is not the same as
    // having the right to edit THIS client: a Mumbai coordinator reaching an
    // Ahmedabad record through search could rename it and rewrite its credit
    // terms. Refused at the form AND at the save — a form that opens and then
    // refuses wastes the typing, and a save guarded only by a hidden form is
    // not guarded at all.
    ops_require(!function_exists('partner_can_write') || partner_can_write($p),
        function_exists('partner_write_denied_msg') ? partner_write_denied_msg($p) : 'That record belongs to another office.');
    if ($method === 'POST') {
        $b = $_POST;
        if (!empty($b['is_subcontractor'])) $b['is_vendor'] = 1; // sub-contractor ⇒ vendor
        $b['client_type'] = resolve_new_lookup('client_type', $b['client_type'] ?? '', $b['client_type_new'] ?? '');
        $b['industry'] = resolve_new_lookup('industry', $b['industry'] ?? '', $b['industry_new'] ?? '');
        if (($why = partner_status_reason_problem($b['status'] ?? 'ACTIVE', $b['status_reason'] ?? '')) !== '')
            return view('form', ['partner' => $p, 'defaultRole' => 'is_client', 'offices' => offices_list(), 'old' => $_POST, 'error' => $why]);
        //  Owner, 21 Nov 2026 (D3): a client without its GSTIN and PAN — or a reason
        //  for not having them — is asked for them at its next edit. The GSTIN's
        //  check digit is verified (it was not checked on an edit at all before).
        $editFail = fn($msg, $extra = []) => view('form', ['partner' => $p, 'defaultRole' => 'is_client', 'offices' => offices_list(), 'old' => $_POST, 'error' => $msg] + $extra);
        $cid = custid_from_input($b, !empty($b['is_client']));
        if ($cid['err'] !== '') return $editFail($cid['err']);
        $gstin = $cid['gstin'];
        //  A vendor-only record that leaves the GSTIN blank keeps its PAN and state, as before.
        $pan = $cid['pan'] !== '' || !empty($b['is_client']) ? $cid['pan'] : (string) $p['pan'];
        $state = $cid['state'] !== '' || !empty($b['is_client']) ? $cid['state'] : (string) $p['state'];
        $m = custid_match(($b['legal_name'] ?? '') !== $p['legal_name'] ? ($b['legal_name'] ?? '') : '', $gstin, $pan, (int) $p['id']);
        if ($m['kind'] === 'GSTIN') return $editFail('Another company already uses this GSTIN: ' . trim($m['row']['code'] . ' — ' . $m['row']['legal_name']) . '.');
        if ($m['kind'] === 'PAN') {
            //  The same PAN inside one group (a branch company and its main record) is
            //  the case D1 joins with "Move under the main customer" — editing either
            //  of them stays allowed. Two unrelated records sharing a PAN is refused.
            $grp = function_exists('partner_group_ids') ? array_map('intval', (array) partner_group_ids((int) $p['id'])) : [];
            if (!in_array((int) $m['row']['id'], $grp, true))
                return $editFail('Another company already has this PAN: ' . trim($m['row']['code'] . ' — ' . $m['row']['legal_name']) . '. One PAN is one ' . Tl('client') . ' — add this GSTIN as a billing location of that record instead.');
        }
        if (trim((string) ($b['tan'] ?? '')) !== '' && ($dup = find_duplicate_partner('', '', '', $b['tan'], $p['id'])))
            return $editFail("Another company already uses these details: {$dup['row']['code']} — {$dup['row']['legal_name']} (matched by TAN).");
        if ($m['kind'] === 'NAME' && empty($b['dup_ok']))
            return $editFail(custid_match_message($m), ['dupOffer' => true]);
        $pdo->prepare("UPDATE business_partners SET legal_name=?,display_name=?,is_client=?,is_vendor=?,is_subcontractor=?,client_type=?,industry=?,ownership_type=?,status=?,gstin=?,pan=?,cin=?,tan=?,msme_udyam=?,state=?,website=?,description=?,payment_terms=?,credit_days=? WHERE id=?")
            ->execute([$b['legal_name'], $b['display_name'] ?? '', !empty($b['is_client'])?1:0, !empty($b['is_vendor'])?1:0, !empty($b['is_subcontractor'])?1:0, $b['client_type'] ?? '', $b['industry'] ?? '', $b['ownership_type'] ?? '', $b['status'] ?? 'ACTIVE', $gstin, $pan, $b['cin'] ?? '', $b['tan'] ?? '', $b['msme_udyam'] ?? '', $state, $b['website'] ?? '', $b['description'] ?? '', $b['payment_terms'] ?? '', (int)($b['credit_days'] ?? 0), $p['id']]);
        $pdo->prepare("UPDATE business_partners SET inspection_types=? WHERE id=?")
            ->execute([implode(',', array_filter((array)($b['inspection_types'] ?? []))), $p['id']]);
        if (!empty($b['is_client'])) custid_save((int) $p['id'], $cid);
        $newSt = strtoupper((string)($b['status'] ?? 'ACTIVE'));
        $newWhy = partner_status_needs_reason($newSt) ? substr(trim((string)($b['status_reason'] ?? '')), 0, 400) : '';
        $pdo->prepare("UPDATE business_partners SET status_reason=? WHERE id=?")->execute([$newWhy, $p['id']]);
        if (($newSt !== strtoupper((string)($p['status'] ?? '')) || $newWhy !== (string)($p['status_reason'] ?? '')) && function_exists('act_log'))
            act_log('PARTNER', $p['id'], 'STATUS', 'Status ' . (STATUSES[$newSt] ?? $newSt) . ($newWhy !== '' ? ' — ' . $newWhy : ''), ['partner_id' => $p['id']]);
        // What a man-month means for this client, when their contract differs
        // from the company default. Blank falls back, which is the common case.
        $mmB = (string)($b['manmonth_basis'] ?? '');
        if (!isset(MANMONTH_BASES[$mmB])) $mmB = '';
        $pdo->prepare("UPDATE business_partners SET manmonth_basis=?, manmonth_min_days=? WHERE id=?")
            ->execute([$mmB, (int)($b['manmonth_min_days'] ?? 0), $p['id']]);
        partner_save_geofence($pdo, $p['id'], $b);
        custom_save('partner', $p['id'], $b);
        // The owning office can move (owner, SAL-001: "what if that customer
        // affiliates with other offices?") — by an administrator only, since it
        // moves the record out of one office's view and into another's. The code
        // stays: it is already printed on quotations and invoices.
        $moved = '';
        if (array_key_exists('home_branch_id', $b) && (is_master() || (function_exists('is_admin_level') && is_admin_level()))) {
            $newOff = $b['home_branch_id'] !== '' ? (int) $b['home_branch_id'] : null;
            if ((string) ($newOff ?? '') !== (string) ($p['home_branch_id'] ?? '')) {
                $pdo->prepare("UPDATE business_partners SET home_branch_id=? WHERE id=?")->execute([$newOff, $p['id']]);
                $offName = fn($id) => $id ? (string) (ops_val("SELECT name FROM offices WHERE id=?", [(int) $id]) ?: '#' . (int) $id) : 'no office';
                $moved = ' Moved from ' . $offName($p['home_branch_id'] ?? null) . ' to ' . $offName($newOff) . '; the code ' . $p['code'] . ' is kept.';
                if (function_exists('idems_log')) idems_log('partner', $p['id'], 'PARTNER_OFFICE_MOVED', ['field' => trim($moved)]);
            }
        }
        flash('Updated.' . $moved);
        redirect("/partner?id={$p['id']}");
    }
    return view('form', ['partner' => $p, 'defaultRole' => 'is_client', 'error' => null, 'offices' => offices_list(), 'pcfvals' => custom_values_map('partner', $p['id']),
        'nav_leaf' => 'Edit']);
}

// Owner, 9 Nov 2026 — "create a contract from the Client add form … prefilled
// details from customer … a new pop-up screen, and when closed it takes back to
// the contract list with the newly added contract showing". The form opens in the
// app's pop-up (data-embed) and posts to the /partner-add door below, so the same
// module, permission, office and duplicate rules apply to it.
if ($route === 'partner-contract-new') {
    $p = find_partner((int)($_GET['id'] ?? 0));
    if (!$p) { http_response_code(404); return view('notfound'); }
    ops_require(is_master() || can('mod.clients.edit') || can('mod.vendors.edit')
        || (function_exists('is_coordinator_level') && is_coordinator_level()),
        'You do not have permission to change ' . Tl('client') . ' records.');
    ops_require(!function_exists('partner_can_write') || partner_can_write($p),
        function_exists('partner_write_denied_msg') ? partner_write_denied_msg($p) : 'That record belongs to another office.');
    ops_require(!function_exists('licence_module_live') || licence_module_live('quotes'),
        'Registering a contract is part of the Sales & CRM module, which is not switched on for this installation.');
    ops_require(can('crm.contract.register') || is_master(), 'Only Accounts / back-office can register a contract.');
    $branchId = (int)($p['home_branch_id'] ?? 0) ?: null;
    $back = in_array((string)($_GET['back'] ?? ''), ['purchase_orders', 'contracts'], true) ? (string)$_GET['back'] : '';
    if (function_exists('nav_under')) nav_under('partner-contract-new', 'clients', ['label' => partner_name($p), 'url' => '/partner?id=' . (int)$p['id'] . '&tab=contracts']);
    return view('partner_contract_new', ['nav_leaf' => 'New contract', 'p' => $p,
        'contracts' => children('partner_contracts', $p['id']),
        'awaiting' => function_exists('quotations_awaiting_contract') ? quotations_awaiting_contract($p['id']) : [],
        'branches' => function_exists('offices_list') ? offices_list() : [], 'branchId' => $branchId,
        'nextNo' => (function_exists('contract_numbers_external') && contract_numbers_external()) ? '' : (function_exists('gen_contract_number') ? gen_contract_number($branchId) : ''),
        'preTitle' => partner_name($p) . ' — contract', 'back' => $back]);
}

if ($route === 'partner-add' && $method === 'POST') {
    $p = find_partner((int)($_GET['id'] ?? 0));
    if (!$p) { http_response_code(404); return view('notfound'); }
    $kind = $_GET['kind'] ?? '';
    $b = $_POST;
    // R1 — every partner-add sub-form (contact / address / registration / relationship /
    // note / PO) writes commercial master data and ran with no permission check. Guard
    // the whole route with the clients/vendors edit right (a coordinator may also add
    // during intake). The contract sub-form has its OWN stricter gate below (R4).
    ops_require(is_master() || can('mod.clients.edit') || can('mod.vendors.edit')
        || (function_exists('is_coordinator_level') && is_coordinator_level()),
        'You do not have permission to change ' . Tl('client') . ' / ' . Tl('vendor') . ' records.');
    // …and the same office boundary as the edit form. Every sub-form here —
    // contact, address, registration, contract, relationship, note — writes to
    // another office's client record just as surely as renaming it does.
    ops_require(!function_exists('partner_can_write') || partner_can_write($p),
        function_exists('partner_write_denied_msg') ? partner_write_denied_msg($p) : 'That record belongs to another office.');
    // Registering a contract is Accounts/back-office work — the same gate the CRM
    // "register contract" path uses (crm.php:1830). This partner-screen door used
    // to create a partner_contracts row with no permission check at all, so a
    // salesperson, coordinator or even an inspector could register a contract
    // off-book, bypassing the won-quote → Finance handoff. A contract is created
    // from the won quotation by Accounts, not here by anyone who reaches this form.
    if ($kind === 'contract') {
        // M6 — registering a contract is Sales & CRM work. The CRM door
        // (crm.php:1830) sits behind the route gate and is refused when the
        // module is not licensed; this partner-screen door is handled here in
        // index.php, before ops_dispatch(), so it never met that gate. Ask the
        // module question first, then the permission — the same order, so the
        // two doors now agree.
        ops_require(!function_exists('licence_module_live') || licence_module_live('quotes'),
            'Registering a contract is part of the Sales & CRM module, which is not switched on for this installation.');
        ops_require(can('crm.contract.register') || is_master(),
            'Only Accounts / back-office can register a contract. It is created from the won quotation, not here.');
    }
    $map = [
        'contact' => ['partner_contacts', ['name','designation','department','buying_role','project','email','mobile','phone','address_id'], 'contacts'],
        'address' => ['partner_addresses', ['address_type','label','line1','line2','town_village','village','district','city','metro_city','state','pincode','country'], 'addresses'],
        'registration' => ['partner_registrations', ['doc_type','number','valid_to','notes'], 'registration'],
        'contract' => ['partner_contracts', ['contract_number','title','sbu','value','start_date','end_date','notes','qty_total'], 'contracts'],
        'relationship' => ['partner_relationships', ['relation_type','related_id','notes'], 'relationships'],
    ];
    if ($kind === 'note') {
        $pdo->prepare("INSERT INTO partner_notes (partner_id,note,author_name,created_at) VALUES (?,?,?,?)")
            ->execute([$p['id'], $b['note'] ?? '', user_name(current_user()), date('c')]);
        flash('Note added.');
        redirect("/partner?id={$p['id']}&tab=notes");
    }
    if ($kind === 'po') {
        // The purchase order the client sends is the answer to a quotation we
        // sent them. Naming that quotation is what makes the rest of this form
        // unnecessary: the contract, the business unit, the value and every line item are
        // already written down, and retyping them is how the two drift apart.
        $qid = (int)($b['quotation_id'] ?? 0);
        $quote = $qid ? ops_one("SELECT * FROM quotations WHERE id=?", [$qid]) : null;
        $qLines = $quote ? ops_all("SELECT * FROM quote_lines WHERE quote_id=? ORDER BY line_no, id", [$qid]) : [];

        $poSbu = isset($b['po_sbu']) ? implode(',', array_filter((array)$b['po_sbu'])) : ($b['sbu'] ?? '');
        if ($poSbu === '' && $quote) $poSbu = (string)($quote['sbu'] ?? '');
        $contractId = ($b['contract_id'] ?? '') !== '' ? (int)$b['contract_id'] : null;
        if (!$contractId && $quote && !empty($quote['contract_id'])) $contractId = (int)$quote['contract_id'];
        $title = trim((string)($b['title'] ?? '')) ?: (string)($quote['subject'] ?? '');
        $value = ($b['value'] ?? '') !== '' ? $b['value'] : ($quote ? crm_quote_value_before_gst($quote) : null);   // before GST (owner, 20 Nov 2026)

        $pdo->prepare("INSERT INTO partner_purchase_orders (partner_id,contract_id,quotation_id,sbu,po_number,po_type,title,value,start_date,end_date,notes) VALUES (?,?,?,?,?,?,?,?,?,?,?)")
            ->execute([$p['id'], $contractId, $qid ?: null, $poSbu, $b['po_number'] ?? '', $b['po_type'] ?? 'REGULAR',
                       $title, $value, $b['start_date'] ?? '', $b['end_date'] ?? '', $b['notes'] ?? '']);
        $poId = (int)$pdo->lastInsertId();
        if ($qid) $pdo->prepare("UPDATE partner_purchase_orders SET lines_synced_at=? WHERE id=?")->execute([date('c'), $poId]);

        // Every line of the quotation becomes a line of the order, with the
        // quantity, rate and GST it was quoted at. Consumption is tracked against
        // these, so getting them from the quotation rather than from memory is
        // what makes "how much of this order is left" a real number. One copier
        // for this and for "take the lines across" (po_pull_quote_lines()).
        $n = 0;
        if ($qLines && function_exists('po_pull_quote_lines')) {
            $res = po_pull_quote_lines($poId, $qid);
            $n = !empty($res['ok']) ? (int)$res['count'] : 0;
            if ($n && ($b['value'] ?? '') === '') {
                //  The order's value before GST: the lines' base amounts (a line with no base kept its total).
                $sum = (float)ops_val("SELECT COALESCE(SUM(CASE WHEN COALESCE(base_amount,0)>0 THEN base_amount ELSE COALESCE(total_amount,0)-COALESCE(tax_amount,0) END),0) FROM po_line_items WHERE purchase_order_id=?", [$poId]);
                if ($sum > 0) $pdo->prepare("UPDATE partner_purchase_orders SET value=? WHERE id=?")->execute([$sum, $poId]);
            }
        }
        if (function_exists('act_log')) try { act_log('PURCHASE_ORDER', $poId, 'CREATE', 'Purchase order ' . ($b['po_number'] ?? '') . ' recorded for ' . partner_name($p) . ($quote ? ' from ' . $quote['quote_no'] : '') . ($n ? ' with ' . $n . ' line(s)' : ''), []); } catch (Throwable $e) {}
        // Owner, 9 Nov 2026 — stay in the client's record. An order that came
        // with its lines needs nothing more, so the list it was added to is where
        // the person goes back to; one with no lines opens, so they can be added
        // (and that screen leads back here).
        $poNo = trim((string)($b['po_number'] ?? '')) ?: 'The order';
        if ($n) {
            flash($poNo . ' added, with ' . $n . ' line item(s), GST and totals taken from ' . $quote['quote_no']
                . ((int)$quote['rev'] ? ' R' . (int)$quote['rev'] : '') . '. Open it from the list below to see the lines.');
            redirect("/partner?id={$p['id']}&tab=purchase_orders");
        }
        flash($poNo . ' added. It has no line items yet — add them here, then use "← Purchase orders" to go back to ' . partner_name($p) . '.');
        redirect('/po?id=' . $poId);
    }
    //  Owner, 27 Nov 2026 (A3): a client's billing address has ONE form — with its GSTIN —
    //  and one save path (custid_add_location). A "Billing Address" posted to the plain
    //  address form of a client is not saved as a second, GSTIN-less kind of billing address.
    //  A client's "Billing address" is never saved as a plain address: since 29 Nov 2026 the one
    //  address form sends it, with its GSTIN, to custid_add_location() (below), which checks the
    //  GSTIN and the PAN — before that it was refused here and had a form of its own.
    if (isset($map[$kind])) {
        [$table, $fields, $tab] = $map[$kind];
        //  One address form everywhere (owner, 29 Nov 2026): the boxes come from
        //  addr_fields_html() and are read here through addr_from_post(), so the
        //  city dropdown and "+ Add your city" post the same way on every screen.
        if ($kind === 'address' && function_exists('addr_from_post')) {
            addr_migrate();
            $b = array_merge($b, addr_from_post($b));
            if (($b['country'] ?? '') === '') $b['country'] = 'India';
            // A client's billing address is the same form with its GSTIN — saved through the
            // one billing path (custid_add_location), which checks the GSTIN and the PAN.
            if (strtoupper((string) ($b['address_type'] ?? '')) === 'BILLING' && !empty($p['is_client']) && function_exists('custid_add_location')) {
                ops_require(custid_can_edit($p), 'You do not have permission to edit ' . Tl('client') . ' records.');
                $r = custid_add_location((int) $p['id'], $b);
                flash(!empty($r['err']) ? $r['err'] : (!empty($r['same_gstin']) ? 'Billing address added under the same GSTIN.' : 'Billing address added.'), !empty($r['err']) ? 'error' : 'success');
                redirect(custid_back_url($b + ['back' => 'addresses'], (int) $p['id']));
            }
            if (!partner_address_usable($b)) {
                flash('Type at least a street, a town, a village or a city — otherwise nobody can find the place. Nothing was saved.', 'error');
                redirect("/partner?id={$p['id']}&tab=addresses");
            }
        }
        if ($kind === 'address' && !empty($b['city'])) $b['city'] = normalise_city($b['city']); // light spell-normalise
        // A contract (and a purchase order) ends on or after it starts, on real dates (test book SALB-065).
        if (in_array($kind, ['contract'], true)) {
            $sd = trim((string)($b['start_date'] ?? '')); $ed = trim((string)($b['end_date'] ?? ''));
            if (!crm_real_date($sd) || !crm_real_date($ed) || ($sd !== '' && $ed !== '' && $ed < $sd)) {
                flash('The contract dates must be real dates, and the end on or after the start.', 'error');
                redirect("/partner?id={$p['id']}&tab=contracts");
            }
        }
        // A contact's buying role must be one of the editable list (Masters → Buying role).
        if ($kind === 'contact' && ($b['buying_role'] ?? '') !== '' && function_exists('lk_options_or')
            && !isset(lk_options_or('contact_buying_role', defined('CONTACT_BUYING_ROLES') ? CONTACT_BUYING_ROLES : [])[(string)$b['buying_role']])) $b['buying_role'] = '';
        // §3 — a contract number identifies one contract. The same number under
        // this same client is a rate contract being extended; under a different
        // client it is a duplicate, and every expiry and quantity check
        // downstream would then be reading somebody else's contract.
        // Owner, 9 Nov 2026 — a contract added here gets the company's next
        // contract number when none is typed, from the branch chosen (or the
        // client's own branch): BRANCH / C / FY / 00001, the same as the CRM path.
        $ctBranch = null;
        if ($kind === 'contract') {
            $ctBranch = (int)($b['branch_id'] ?? 0) ?: ((int)($p['home_branch_id'] ?? 0) ?: null);
            if (trim((string)($b['contract_number'] ?? '')) === '' && function_exists('contract_numbers_external') && contract_numbers_external()) {
                flash(contract_number_external_msg(), 'error');
                redirect("/partner?id={$p['id']}&tab=contracts");
            }
            if (trim((string)($b['contract_number'] ?? '')) === '' && function_exists('gen_contract_number'))
                $b['contract_number'] = gen_contract_number($ctBranch);
        }
        $ctTab = in_array((string)($b['back_tab'] ?? ''), ['purchase_orders'], true) ? (string)$b['back_tab'] : 'contracts';
        if ($kind === 'contract' && function_exists('contract_no_clash')) {
            $cn = trim((string)($b['contract_number'] ?? ''));
            $clash = contract_no_clash($cn, $p['id']);
            if ($clash) {
                flash('Contract number ' . $cn . ' is already registered against '
                    . ($clash['owner_name'] ?: 'another party') . '. Contract numbers must be unique.', 'error');
                redirect("/partner?id={$p['id']}&tab=contracts");
            }
            if ($cn !== '' && ops_val("SELECT id FROM partner_contracts WHERE partner_id=? AND contract_number=? LIMIT 1", [$p['id'], $cn])) {
                flash('This ' . Tl('client') . ' already has contract ' . $cn . '. Open it to change its dates or value.', 'error');
                redirect("/partner?id={$p['id']}&tab=contracts");
            }
            // Adding a client's contract here is fine for a separate agreement, but
            // this door must not re-forward a deal that Finance already contracted.
            // If it names a quotation that already carries a live contract, stop and
            // point to the group-company path (a REJECTED/CLOSED prior may proceed).
            $linkQid = (int)($b['quotation_id'] ?? 0);
            if ($linkQid) {
                $lq = ops_one("SELECT contract_id FROM quotations WHERE id=?", [$linkQid]);
                $prevC = !empty($lq['contract_id']) ? ops_one("SELECT contract_number, open_status FROM partner_contracts WHERE id=?", [(int)$lq['contract_id']]) : null;
                if ($prevC && in_array((string)($prevC['open_status'] ?? 'OPEN'), ['OPEN','PENDING'], true)) {
                    flash('That ' . Tl('quote') . ' is already registered under contract ' . $prevC['contract_number']
                        . '. A won deal gets one contract — for a related group company, add its contract from the '
                        . Tl('quote') . ' screen instead.', 'error');
                    redirect("/partner?id={$p['id']}&tab=contracts");
                }
            }
        }
        $cols = array_merge(['partner_id'], $fields);
        $ph = implode(',', array_fill(0, count($cols), '?'));
        $vals = [$p['id']];
        foreach ($fields as $f) {
            $v = $b[$f] ?? '';
            if (($f === 'address_id' || $f === 'related_id' || $f === 'value' || $f === 'qty_total') && $v === '') $v = null;
            $vals[] = $v;
        }
        $pdo->prepare("INSERT INTO $table (" . implode(',', $cols) . ") VALUES ($ph)")->execute($vals);
        $newId = (int)$pdo->lastInsertId();
        // R4 (Revamp P5b) — a contract registered through this partner-screen door
        // must enter the SAME two-signature lifecycle as the CRM registration path,
        // not go straight to the default OPEN. Register it as PENDING (awaiting a
        // manager's endorsement, then the branch manager's approval) so no single
        // person can put a live contract on the books unchecked.
        if ($kind === 'contract') {
            try { $pdo->prepare("UPDATE partner_contracts SET open_status='PENDING', is_active=0 WHERE id=?")->execute([$newId]); } catch (Throwable $e) {}
            // Who asked for it and which branch it belongs to — the endorser and the
            // branch manager who approve it are found from these, as on the CRM path.
            try { $pdo->prepare("UPDATE partner_contracts SET branch_id=?, requested_by=?, requested_by_id=?, requested_at=? WHERE id=?")
                      ->execute([$ctBranch, user_name(current_user()), (int)(current_user()['id'] ?? 0) ?: null, date('c'), $newId]); } catch (Throwable $e) {}
            //  The company's own rule (Admin → Approvals → Sales → Contract): with no
            //  signature asked for, it is open now; otherwise it waits for them.
            $ctNow = function_exists('contract_after_register') ? contract_after_register($newId, (int)($b['quotation_id'] ?? 0)) : 'PENDING';
            if (function_exists('act_log')) try { act_log('CONTRACT', $newId, 'CREATE', 'Contract ' . $b['contract_number'] . ' recorded for ' . partner_name($p) . ' from the client record — ' . ($ctNow === 'OPEN' ? 'open (no approval asked for)' : 'waiting for approval'), []); } catch (Throwable $e) {}
        }
        // Field #1 — a registration may arrive with its scanned document. Store it
        // on the new row (base64 in-row, like a lead/quote file); over 8 MB is skipped
        // with a notice rather than failing the whole save.
        if ($kind === 'registration' && !empty($_FILES['reg_file']['tmp_name']) && is_uploaded_file($_FILES['reg_file']['tmp_name'])) {
            $sz = (int)($_FILES['reg_file']['size'] ?? 0);
            if ($sz > 0 && $sz <= 8388608) {
                $pdo->prepare("UPDATE partner_registrations SET file_name=?, mime=?, file_data=?, uploaded_by=?, uploaded_at=? WHERE id=?")
                    ->execute([substr((string)$_FILES['reg_file']['name'], 0, 200),
                               (string)($_FILES['reg_file']['type'] ?? ''),
                               base64_encode((string)file_get_contents($_FILES['reg_file']['tmp_name'])),
                               user_name(current_user()), date('c'), $newId]);
            } else {
                flash('The registration was saved, but the document was over 8 MB and could not be attached.', 'warning');
            }
        }
        // Field #3 — a contract's "quantity sold" is a LIST of line items (man-days /
        // man-months / other). Seed them from the named quotation when there is one,
        // else from the lines typed inline on the form; qty_total is set to their sum.
        // No lines at all → the single qty_total the form posted is left untouched.
        if ($kind === 'contract' && function_exists('contract_replace_lines')) {
            $lines = contract_lines_from_post($b);
            $hasTyped = false;
            foreach ($lines as $ln) if (trim((string)$ln['description']) !== '' || (float)$ln['quantity'] > 0) { $hasTyped = true; break; }
            if (!$hasTyped && (int)($b['quotation_id'] ?? 0) && function_exists('contract_lines_from_quote'))
                $lines = contract_lines_from_quote((int)$b['quotation_id']);
            if ($lines) contract_replace_lines($newId, $lines);
        }
        // A contract recorded here against one of our own quotations is the same
        // agreement seen from the other end: write the number back onto that
        // quotation so it stops reading "contract number pending", and point the
        // contract at the order it came from. Same rule the accounts screen uses.
        if ($kind === 'contract' && function_exists('contract_link_quotation')) {
            $qid = (int)($b['quotation_id'] ?? 0);
            if ($qid && contract_link_quotation($newId, $qid)) {
                $qn = ops_val("SELECT quote_no FROM quotations WHERE id=?", [$qid]);
                flash('Contract ' . $b['contract_number'] . ' ' . contract_registered_words($newId) . ' ' . ucfirst((string)($qn ?: Tl('quote'))) . ' now carries this contract number.');
                redirect("/partner?id={$p['id']}&tab=$ctTab");
            }
        }
        flash($kind === 'contract' ? 'Contract ' . $b['contract_number'] . ' ' . contract_registered_words($newId) : 'Added.');
        if ($kind === 'contract') $tab = $ctTab;
        if ($kind === 'contact' && function_exists('partner_contact_clash')) {
            $clash = partner_contact_clash(trim((string) ($b['mobile'] ?? '')) !== '' ? $b['mobile'] : ($b['phone'] ?? ''), $b['email'] ?? '', (int) $p['id']);
            if ($clash) flash(partner_contact_clash_msg($clash), 'warning');
        }
        redirect("/partner?id={$p['id']}&tab=$tab");
    }
    redirect("/partner?id={$p['id']}");
}

// Field #1 — serve, or attach/replace, the scanned document on a registration.
// GET streams the file (needs view rights on the client/vendor directory); POST
// attaches or replaces it on an existing registration (needs edit rights).
if ($route === 'partner-reg-file') {
    $reg = ops_one("SELECT * FROM partner_registrations WHERE id=?", [(int)($_GET['id'] ?? $_POST['id'] ?? 0)]);
    if (!$reg) { http_response_code(404); return view('notfound'); }
    $p = find_partner((int)$reg['partner_id']);
    if (!$p) { http_response_code(404); return view('notfound'); }
    if ($method === 'POST') {
        ops_require(is_master() || can('mod.clients.edit') || can('mod.vendors.edit')
            || (function_exists('is_coordinator_level') && is_coordinator_level()),
            'You do not have permission to change ' . Tl('client') . ' / ' . Tl('vendor') . ' records.');
        if (!empty($_FILES['reg_file']['tmp_name']) && is_uploaded_file($_FILES['reg_file']['tmp_name'])) {
            $sz = (int)($_FILES['reg_file']['size'] ?? 0);
            if ($sz > 0 && $sz <= 8388608) {
                $pdo->prepare("UPDATE partner_registrations SET file_name=?, mime=?, file_data=?, uploaded_by=?, uploaded_at=? WHERE id=?")
                    ->execute([substr((string)$_FILES['reg_file']['name'], 0, 200),
                               (string)($_FILES['reg_file']['type'] ?? ''),
                               base64_encode((string)file_get_contents($_FILES['reg_file']['tmp_name'])),
                               user_name(current_user()), date('c'), (int)$reg['id']]);
                flash('Document attached.');
            } else { flash('The document was over 8 MB and could not be attached.', 'error'); }
        } else { flash('No file was selected.', 'error'); }
        redirect("/partner?id={$p['id']}&tab=registration");
    }
    ops_require(is_master() || can('mod.clients.view') || can('mod.vendors.view')
        || can('mod.clients.edit') || can('mod.vendors.edit')
        || (function_exists('is_coordinator_level') && is_coordinator_level()),
        'You do not have permission to view this document.');
    if (empty($reg['file_data'])) { http_response_code(404); header('Content-Type: text/plain'); echo 'No document on this registration.'; exit; }
    $bytes = base64_decode((string)$reg['file_data']);
    header('Content-Type: ' . ((string)$reg['mime'] ?: 'application/octet-stream'));
    header('Content-Disposition: inline; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', (string)($reg['file_name'] ?: 'registration')) . '"');
    echo $bytes; exit;
}

if ($route === 'partner') {
    // R1 — the partner 360 (contacts, contracts, POs, commercial data) ran with no
    // permission check; require at least read on clients or vendors (finance needs it
    // for billing; a coordinator during intake).
    ops_require(is_master() || can('mod.clients.view') || can('mod.vendors.view')
        || can('finance.reconcile') || (function_exists('is_coordinator_level') && is_coordinator_level()),
        'You do not have permission to view this ' . Tl('client') . ' / ' . Tl('vendor') . ' record.');
    $p = find_partner((int)($_GET['id'] ?? 0));
    if (!$p) { http_response_code(404); return view('notfound'); }
    // ---- The office boundary on the RECORD ---------------------------------
    //  Another office may see WHO this company is — that is how a coordinator
    //  arranging a visit knows who they are dealing with. It may not see their
    //  contact details or anything commercial, and it may change nothing.
    //
    //  The restricted collections are emptied HERE rather than hidden in the
    //  template. A template that forgets one line leaks; a handler that never
    //  loads the rows cannot.
    $viewLevel = function_exists('partner_view_level') ? partner_view_level($p) : 'FULL';
    $pFull = $viewLevel === 'FULL';
    if (!$pFull) {
        // Commercial terms live on the record itself, so they are cleared off the
        // row before it ever reaches the screen.
        foreach (['payment_terms', 'credit_days', 'manmonth_basis', 'manmonth_min_days'] as $cf)
            if (array_key_exists($cf, $p)) $p[$cf] = '';
    }
    $subs = $pdo->prepare("SELECT * FROM business_partners WHERE parent_id = ?"); $subs->execute([$p['id']]);
    $parent = $p['parent_id'] ? find_partner($p['parent_id']) : null;
    // The register this record sits under, for the trail and Back (owner, SAL-001).
    if (function_exists('nav_under')) nav_under('partner', !empty($p['is_client']) || empty($p['is_vendor']) ? 'clients' : 'vendors');
    return view('detail', ['nav_leaf' => partner_name($p),
        'viewLevel' => $viewLevel,
        'viewNote'  => $pFull ? '' : (function_exists('partner_write_denied_msg') ? partner_write_denied_msg($p) : ''),
        'p' => $p, 'tab' => $_GET['tab'] ?? 'overview', 'parent' => $parent,
        'subsidiaries' => $subs->fetchAll(),
        'addresses' => $pFull ? children('partner_addresses', $p['id']) : [],
        'contacts' => $pFull ? children('partner_contacts', $p['id']) : [],
        // Field #1 — metadata only (never the base64 blob) in the list; the file is
        // streamed on demand by /partner-reg-file so a page of registrations stays light.
        'registrations' => $pFull ? ops_all("SELECT id, partner_id, doc_type, number, valid_to, notes, file_name, mime, uploaded_by, uploaded_at
                                    FROM partner_registrations WHERE partner_id=? ORDER BY id", [$p['id']]) : [],
        'notes' => $pFull ? children('partner_notes', $p['id'], 'id DESC') : [],
        'contracts' => $pFull ? children('partner_contracts', $p['id']) : [],
        'pos' => $pFull ? children('partner_purchase_orders', $p['id']) : [],
        'rels' => (function() use ($pdo, $p) { $s = $pdo->prepare("SELECT r.*, b.legal_name rn, b.display_name rd, b.id rid FROM partner_relationships r LEFT JOIN business_partners b ON b.id=r.related_id WHERE r.partner_id=?"); $s->execute([$p['id']]); return $s->fetchAll(); })(),
        'all_partners' => (function() use ($pdo, $p) { $s = $pdo->prepare("SELECT id, legal_name, display_name FROM business_partners WHERE id <> ? ORDER BY legal_name"); $s->execute([$p['id']]); return $s->fetchAll(); })(),
        'cityList' => array_values(array_filter(array_column($pdo->query("SELECT DISTINCT city FROM partner_addresses WHERE city <> '' ORDER BY city")->fetchAll(), 'city'))),
        // The work orders on this record follow the SAME two-office rule the
        // register does: the office that sold the work and the office that carries
        // it out both see it, nobody else. Listing every work order here was the
        // way a branch could read another branch's whole workload off a client it
        // merely happened to reach.
        'linkedCalls' => (function() use ($pdo, $p) {
            try {
                $w = function_exists('call_office_clause')
                   ? call_office_clause('executing_office_id', 'ibo_office_id')[0] : '1=1';
                $s = $pdo->prepare("SELECT id, call_code, inspection_type, status, call_received_date, inspection_required_date
                                    FROM calls WHERE (client_id=? OR vendor_id=?) AND $w ORDER BY id DESC");
                $s->execute([$p['id'], $p['id']]);
                return $s->fetchAll();
            }
            catch (Throwable $e) { return []; }
        })(),
    ]);
}

if ($route === 'po') {
    // R1 — the purchase-order screen (a client's PO, its line items and value roll-up)
    // ran with no permission check. Reading needs clients/vendors view; any change
    // (pull-quote, add line) needs the edit right (or coordinator/finance at intake).
    ops_require(is_master() || can('mod.clients.view') || can('mod.vendors.view')
        || can('finance.reconcile') || (function_exists('is_coordinator_level') && is_coordinator_level()),
        'You do not have permission to view purchase orders.');
    if ($method === 'POST') {
        ops_require(is_master() || can('mod.clients.edit') || can('mod.vendors.edit')
            || can('finance.reconcile') || (function_exists('is_coordinator_level') && is_coordinator_level()),
            'You do not have permission to change a purchase order.');
    }
    $s = $pdo->prepare("SELECT po.*, b.legal_name pn, b.display_name pdn FROM partner_purchase_orders po LEFT JOIN business_partners b ON b.id=po.partner_id WHERE po.id=?");
    $s->execute([(int)($_GET['id'] ?? 0)]);
    $po = $s->fetch();
    if (!$po) { http_response_code(404); return view('notfound'); }
    if ($method === 'POST' && ($_POST['do'] ?? '') === 'pull-quote') {
        // The quotation has been revised since this order was raised. Pull the
        // lines through again rather than making somebody re-key twelve of them.
        // M6 — pulling lines reads a QUOTATION, which is Sales & CRM. The purchase
        // order itself is core commercial master data and stays open; only this
        // one sub-action reaches into a paid module, and only it is refused.
        ops_require(!function_exists('licence_module_live') || licence_module_live('quotes'),
            'Taking lines from a quotation is part of the Sales & CRM module, which is not switched on for this installation.');
        $qid = (int)($_POST['quotation_id'] ?? 0) ?: (int)($po['quotation_id'] ?? 0);
        $res = function_exists('po_pull_quote_lines') ? po_pull_quote_lines($po['id'], $qid) : ['ok' => false, 'error' => 'Not available.'];
        if (!$res['ok']) { flash($res['error'], 'error'); redirect('/po?id=' . $po['id']); }
        //  Owner, 6 Dec 2026: "No GST is at all included anywhere" — the order's value is before GST.
        $sum = (float)$pdo->query("SELECT COALESCE(SUM(CASE WHEN COALESCE(base_amount,0)>0 THEN base_amount ELSE COALESCE(total_amount,0)-COALESCE(tax_amount,0) END),0) FROM po_line_items WHERE purchase_order_id=" . (int)$po['id'])->fetchColumn();
        $pdo->prepare("UPDATE partner_purchase_orders SET value=? WHERE id=?")->execute([$sum ?: null, $po['id']]);
        flash($res['count'] . ' line item(s) taken from the quotation. Anything typed here before has been replaced.');
        redirect('/po?id=' . $po['id']);
    }
    if ($method === 'POST') {
        $b = $_POST;
        $qty = (float)($b['quantity'] ?? 0); $rate = (float)($b['rate'] ?? 0); $gst = (float)($b['gst_pct'] ?? 0);
        $base = $qty * $rate; $tax = round($base * $gst / 100, 2); $total = $base + $tax;
        $pdo->prepare("INSERT INTO po_line_items (purchase_order_id,description,item_type,trade_id,skill_id,activity_id,site,manpower,quantity,rate,consumed,gst_pct,base_amount,tax_amount,total_amount)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
            ->execute([$po['id'], $b['description'], $b['item_type'] ?? 'MANDAYS',
                ($b['trade_id'] ?? '') !== '' ? (int)$b['trade_id'] : null,
                ($b['skill_id'] ?? '') !== '' ? (int)$b['skill_id'] : null,
                ($b['activity_id'] ?? '') !== '' ? (int)$b['activity_id'] : null,
                $b['site'] ?? '', (int)(($b['manpower'] ?? 0) ?: 0), $qty, $rate ?: null, (float)(($b['consumed'] ?? 0) ?: 0), $gst, $base, $tax, $total]);
        // roll the PO value up to the sum of its lines BEFORE GST (owner, 6 Dec 2026: "No GST is at all
        // included anywhere" — the PO value and, below, the contract value are always before GST)
        $sum = (float)$pdo->query("SELECT COALESCE(SUM(CASE WHEN COALESCE(base_amount,0)>0 THEN base_amount ELSE COALESCE(total_amount,0)-COALESCE(tax_amount,0) END),0) FROM po_line_items WHERE purchase_order_id=" . (int)$po['id'])->fetchColumn();
        $pdo->prepare("UPDATE partner_purchase_orders SET value=? WHERE id=?")->execute([$sum, $po['id']]);
        // if the PO is against a contract, roll the contract value up too
        if ($po['contract_id']) {
            $cSum = (float)$pdo->query("SELECT COALESCE(SUM(value),0) FROM partner_purchase_orders WHERE contract_id=" . (int)$po['contract_id'])->fetchColumn();
            $pdo->prepare("UPDATE partner_contracts SET value=? WHERE id=?")->execute([$cSum, $po['contract_id']]);
        }
        flash('Line item added. PO value (before GST) updated to ₹' . number_format($sum, 0) . '.');
        redirect('/po?id=' . $po['id']);
    }
    $li = $pdo->prepare("SELECT l.*, t.label trade_label, s.label skill_label, a.label activity_label
        FROM po_line_items l LEFT JOIN lookup_values t ON t.id=l.trade_id LEFT JOIN lookup_values s ON s.id=l.skill_id
        LEFT JOIN lookup_values a ON a.id=l.activity_id WHERE l.purchase_order_id = ?");
    $li->execute([$po['id']]);
    // activities available for this PO's business unit(s)
    $poSbus = array_filter(explode(',', $po['sbu'] ?? ''));
    $actBySbu = activity_options_by_sbu();
    $poActivities = [];
    foreach ($poSbus as $sc) foreach (($actBySbu[$sc] ?? []) as $a) $poActivities[] = $a;
    if (!$poActivities) foreach ($actBySbu as $list) foreach ($list as $a) $poActivities[] = $a; // fallback: all
    // The trail reads Clients › <client> › <PO>, and Back goes to that client
    // (owner, 9 Nov 2026: "we cannot go back to the customer screen").
    if (function_exists('nav_under')) nav_under('po', 'clients', ['label' => (string)($po['pdn'] ?: $po['pn']), 'url' => '/partner?id=' . (int)$po['partner_id'] . '&tab=purchase_orders']);
    return view('po_detail', ['nav_leaf' => (string)($po['po_number'] ?: 'Open order'), 'po' => $po, 'items' => $li->fetchAll(), 'skillsByTrade' => skills_by_trade(),
        'quoteState' => function_exists('po_quote_status') ? po_quote_status($po) : null,
        // Every quotation this client has open, so lines can be taken from one
        // even when the order was typed in without naming it.
        'poQuotes' => function_exists('quotations_for_po') ? quotations_for_po($po['partner_id']) : [],
        'trades' => lk_type('trade') ? lk_root_values(lk_type('trade')['id']) : [], 'poActivities' => $poActivities]);
}

// --- Operations & Finance modules (Calls, Jobs, masters, reports, users) ---
if (ops_dispatch($route, $method)) return;

http_response_code(404);
return view('notfound');
