<?php
// ============================================================================
//  CRM / Marketing & Sales module — Phase 0 foundations.
//  The pre-operations funnel: inquiry → quotation (+ revisions) → approval →
//  send → follow-up → acceptance → client/contract registration → hand-off to
//  Operations → line-item revenue tracking.
//
//  This file owns the CRM DATA MODEL, constants and small helpers. The screens
//  (list/form/detail, template engine, approvals, follow-ups) are built in the
//  later phases; the tables below are created now so those phases have a stable
//  foundation. Everything is idempotent and portable (SQLite dev / MySQL prod).
// ============================================================================

// ---- Configurable value lists (also mirrored into editable lookup masters) --

// Researched drop-down of why a quotation was lost. "OTHER" opens a free-text
// box on the quote form (handled in the UI phase). Kept short and B2B/TIC-flavoured.
const QUOTE_LOST_REASONS = [
    'PRICE_HIGH'        => 'Price too high / lost on price',
    'COMPETITOR'        => 'Awarded to a competitor',
    'BUDGET_HOLD'       => 'Client budget withdrawn / on hold',
    'PROJECT_CANCELLED' => 'Project cancelled or postponed',
    'NO_RESPONSE'       => 'No response / went cold',
    'SCOPE_MISMATCH'    => 'Scope / technical mismatch',
    'TIMELINE'          => 'Could not meet timeline / availability',
    'CREDIT_TERMS'      => 'Payment / credit terms not agreed',
    'ACCREDITATION'     => 'Accreditation / approval not held',
    'IN_HOUSE'          => 'Client handled it in-house',
    'DUPLICATE'         => 'Duplicate / erroneous inquiry',
    'OTHER'             => 'Other (specify)',
];

// CRM service / job type (§18, §25) — a CONFIGURABLE master, kept separate from
// the operational jobs.job_type so mandays logic is untouched. Multi-select in
// the quote; each can carry sub-types from the inspection-type / deputation lists.
// Retired: Sales and Operations share the one "Type of inspection" master
// (INSPECTION_TYPES in lib/ops.php). Kept only as the fallback label map for
// rows written before the two lists were merged.
const CRM_SERVICE_TYPES = INSPECTION_TYPES;
// Resident-posting sub-categories (multiple selection).
const CRM_DEPUTATION_SUBTYPES = [
    'SITE_QAQC'     => 'Site QA / QC',
    'COMMISSIONING' => 'Commissioning',
    'OANDM'         => 'O & M',
    'ERECTION'      => 'Erection',
    'SUPERVISION'   => 'Supervision',
];

// Where the work happens vs the client's registered/contract address (§19, §20).
const QUOTE_LOCATION_TYPES = [
    'REGISTERED' => 'Client registered / contract address',
    'AGREED'     => 'Agreed location',
    'PANINDIA'   => 'Pan-India (multiple / as directed)',
];

// Billing unit for a quote/order line (§17).
// One charge unit for the whole app. A quote line, a rate card and a PO line
// all mean the same thing by "man-day", so they now share one master list and
// one set of codes. QUOTE_UNITS is kept as the name the CRM code already uses.
const CHARGE_UNITS = [
    'MANDAY'    => 'Man-day',
    //  Owner, 29 Nov 2026 — a half man-day is sold on its own line, at its own price.
    'HALF_MANDAY' => 'Half man-day',
    'MANMONTH'  => 'Man-month',
    'VISIT'     => 'Per visit',
    'AUDIT_DAY' => 'Audit day',
    'LOT'       => 'Per lot / lump sum',
    'DOC'       => 'Per document',
    'PER_KM'    => 'Per km',
    'OTHER'     => 'Other',
];
const QUOTE_UNITS = CHARGE_UNITS;
// Old per-module codes -> the shared ones. Used by the idempotent migration.
const CHARGE_UNIT_ALIASES = [
    'DAY' => 'MANDAY', 'MONTH' => 'MANMONTH', 'MANDAYS' => 'MANDAY',
    'MONTHS' => 'MANMONTH', 'AUDIT_DAYS' => 'AUDIT_DAY', 'VISITS' => 'VISIT',
    'LUMP' => 'LOT',
];
// Rewrite the old per-module codes to the shared ones, wherever they are stored.
// Idempotent: once a column holds only shared codes, every UPDATE matches nothing.
function crm_migrate_charge_units() {
    $cols = [['quote_lines', 'unit'], ['po_line_items', 'item_type']];
    foreach ($cols as [$table, $col]) {
        foreach (CHARGE_UNIT_ALIASES as $old => $new) {
            try { db()->prepare("UPDATE $table SET $col=? WHERE $col=?")->execute([$new, $old]); }
            catch (Throwable $e) { /* table not created yet on a partial upgrade */ }
        }
    }
}
// Sales used to keep its own list of work types. It now shares the one
// "Type of inspection" master, so a quote, a call and a deputation all say the
// same thing. Only two codes differed in meaning; the rest were already equal.
const SERVICE_TYPE_ALIASES = ['PROJECT_DEP' => 'DEPUTATION', 'DOC_REVIEW' => 'DESKTOP'];
function crm_migrate_service_types() {
    foreach (SERVICE_TYPE_ALIASES as $old => $new) {
        try { db()->prepare("UPDATE quote_lines SET service_type=? WHERE service_type=?")->execute([$new, $old]); }
        catch (Throwable $e) { /* table not created yet on a partial upgrade */ }
    }
    // The old Sales-only list is retired; its values now live in inspection_type.
    if (function_exists('lk_type') && lk_type('crm_service_type')) {
        try {
            $t = lk_type('crm_service_type');
            db()->prepare("DELETE FROM lookup_values WHERE type_id=?")->execute([$t['id']]);
            db()->prepare("DELETE FROM lookup_types WHERE id=?")->execute([$t['id']]);
        } catch (Throwable $e) {}
    }
}
function service_types_pending() {
    $in = "'" . implode("','", array_keys(SERVICE_TYPE_ALIASES)) . "'";
    try {
        if ((int)db()->query("SELECT COUNT(*) FROM quote_lines WHERE service_type IN ($in)")->fetchColumn() > 0) return true;
        return (int)db()->query("SELECT COUNT(*) FROM lookup_types WHERE type_key='crm_service_type'")->fetchColumn() > 0;
    } catch (Throwable $e) { return false; }
}
function charge_units_pending() {
    $in = "'" . implode("','", array_keys(CHARGE_UNIT_ALIASES)) . "'";
    foreach ([['quote_lines', 'unit'], ['po_line_items', 'item_type']] as [$t, $c]) {
        try { if ((int)db()->query("SELECT COUNT(*) FROM $t WHERE $c IN ($in)")->fetchColumn() > 0) return true; }
        catch (Throwable $e) { return false; }
    }
    return false;
}
// Order type (§17): OPEN = ARC / call-off with no fixed PO; LINE = fixed line items.
const ORDER_TYPES = ['OPEN' => 'Open order (ARC / call-off)', 'LINE' => 'Line-item order'];

// Inquiry funnel.
const INQUIRY_SOURCES = ['EMAIL'=>'Email','PHONE'=>'Phone','REFERRAL'=>'Referral','WEBSITE'=>'Website','EXISTING'=>'Existing client','TENDER'=>'Tender / portal','OTHER'=>'Other'];
//  Owner, 13 Nov 2026 ("Automatic Won/Lost"): an enquiry follows its quotation —
//  Quoted while one is out, Won when one is accepted, Lost when they were all lost or
//  expired. Only Dropped is chosen by hand, with a reason, and only with no quotation.
const INQUIRY_STATUS  = ['OPEN'=>'Open','QUOTED'=>'Quoted','WON'=>'Won','LOST'=>'Lost','DROPPED'=>'Dropped'];
const INQUIRY_DROP_REASONS = ['DECLINED'=>'We declined to quote','WITHDRAWN'=>'The client withdrew','DUPLICATE'=>'Duplicate enquiry'];

// Quotation lifecycle (§14 open/pending/closed, plus lost/expired for analytics).
const QUOTE_STATUS = [
    'DRAFT'            => 'Draft',
    'PENDING_APPROVAL' => 'Pending approval',
    'APPROVED'         => 'Approved (ready to send)',
    'SENT'             => 'Sent — awaiting reply',
    'REJECTED'         => 'Rejected by approver',
    'ACCEPTED'         => 'Accepted / closed-won',
    'LOST'             => 'Lost / regretted',
    'EXPIRED'          => 'Expired',
];
// Which statuses count as OPEN / PENDING / CLOSED for the §14 views.
const QUOTE_OPEN_STATES    = ['DRAFT','PENDING_APPROVAL','APPROVED','SENT','REJECTED'];
const QUOTE_PENDING_STATES = ['PENDING_APPROVAL','SENT'];
const QUOTE_CLOSED_STATES  = ['ACCEPTED'];

// Follow-up cadence (§11): 3 / 6 / 9 days, fortnight, month after the quote is sent.
const FOLLOWUP_KINDS = ['D3'=>'Day 3','D6'=>'Day 6','D9'=>'Day 9','FORTNIGHT'=>'Fortnight','MONTH'=>'Month'];
const FOLLOWUP_OFFSETS = ['D3'=>3,'D6'=>6,'D9'=>9,'FORTNIGHT'=>15,'MONTH'=>30];

// Template kinds (§5 quote doc, §11 follow-ups, §20 credential request).
const CRM_TEMPLATE_KINDS = [
    'QUOTE_DOC'       => 'Quotation document (.docx template)',
    'EMAIL_QUOTE'     => 'Email — quotation covering note',
    'EMAIL_FOLLOWUP'  => 'Email — follow-up reminder',
    'EMAIL_CREDENTIAL'=> 'Email — candidate credential request',
];

// Approval-rule scope: a rule may target an amount band and/or a business unit (§ owner:
// "by quote amount threshold aligned with respect to Business Unit … either or both").
const APPROVAL_MATCH = ['ANY'=>'Any Business Unit', 'Business Unit'=>'Specific Business Unit'];

// ---------------------------------------------------------------------------
//  Schema
// ---------------------------------------------------------------------------
function crm_ensure_schema() {
    $pdo = db(); $pk = pk_clause();
    $t = [
        // Customer inquiry captured from an email/phone (§1).
        "CREATE TABLE IF NOT EXISTS crm_inquiries (
            id $pk, inquiry_no VARCHAR(40), client_id INT NULL, client_name VARCHAR(200) DEFAULT '',
            contact_name VARCHAR(150) DEFAULT '', contact_email VARCHAR(200) DEFAULT '', contact_mobile VARCHAR(40) DEFAULT '',
            subject VARCHAR(255) DEFAULT '', service_requirement TEXT, sbu VARCHAR(20) DEFAULT '',
            source VARCHAR(20) DEFAULT 'EMAIL', received_date VARCHAR(20) DEFAULT '', assigned_to INT NULL,
            status VARCHAR(20) DEFAULT 'OPEN', notes TEXT, created_by VARCHAR(150) DEFAULT '', created_at VARCHAR(30) DEFAULT '')",

        // Quotation header. Revisions are modelled with parent_id + rev (the newest
        // rev is is_current=1); the contract supersede pattern, reused for §23.
        "CREATE TABLE IF NOT EXISTS quotations (
            id $pk, quote_no VARCHAR(40), rev INT DEFAULT 0, parent_id INT NULL, is_current INT DEFAULT 1,
            inquiry_id INT NULL, client_id INT NULL, client_name VARCHAR(200) DEFAULT '',
            contact_name VARCHAR(150) DEFAULT '', contact_email VARCHAR(200) DEFAULT '', contact_mobile VARCHAR(40) DEFAULT '',
            sbu VARCHAR(20) DEFAULT '', office_id INT NULL, subject VARCHAR(255) DEFAULT '',
            site_location VARCHAR(255) DEFAULT '', location_type VARCHAR(20) DEFAULT 'REGISTERED',
            currency VARCHAR(8) DEFAULT 'INR', validity_days INT DEFAULT 30,
            payment_terms VARCHAR(255) DEFAULT '', advance_pct DECIMAL(6,2) DEFAULT 0,
            advance_required INT DEFAULT 0, report_vs_payment INT DEFAULT 0,
            subtotal DECIMAL(14,2) DEFAULT 0, gst_pct DECIMAL(6,2) DEFAULT 18, gst_amount DECIMAL(14,2) DEFAULT 0,
            total_amount DECIMAL(14,2) DEFAULT 0,
            status VARCHAR(20) DEFAULT 'DRAFT', lost_reason VARCHAR(30) DEFAULT '', lost_reason_other VARCHAR(255) DEFAULT '',
            template_id INT NULL, sent_at VARCHAR(30) DEFAULT '', accepted_date VARCHAR(20) DEFAULT '',
            contract_id INT NULL, contract_number VARCHAR(60) DEFAULT '',
            owner_id INT NULL, created_by VARCHAR(150) DEFAULT '', created_at VARCHAR(30) DEFAULT '', updated_at VARCHAR(30) DEFAULT '')",

        // Quote / order line items (§4 Business Unit per line, §16 revenue, §17 order lines).
        "CREATE TABLE IF NOT EXISTS quote_lines (
            id $pk, quote_id INT, line_no INT DEFAULT 0, sbu VARCHAR(20) DEFAULT '',
            service_type VARCHAR(30) DEFAULT '', subtypes VARCHAR(400) DEFAULT '', description VARCHAR(400) DEFAULT '',
            location VARCHAR(255) DEFAULT '', location_type VARCHAR(20) DEFAULT 'REGISTERED',
            order_type VARCHAR(10) DEFAULT 'LINE', qty DECIMAL(12,2) DEFAULT 0, unit VARCHAR(20) DEFAULT 'MANDAY',
            rate DECIMAL(14,2) DEFAULT 0, amount DECIMAL(14,2) DEFAULT 0,
            deliverables VARCHAR(500) DEFAULT '', notes VARCHAR(400) DEFAULT '')",

        // Full field-level history of each revision (§23).
        "CREATE TABLE IF NOT EXISTS quote_revisions (
            id $pk, quote_id INT, rev INT DEFAULT 0, changed_by VARCHAR(150) DEFAULT '',
            changed_at VARCHAR(30) DEFAULT '', summary TEXT, snapshot MEDIUMTEXT)",

        // Approval chain steps generated from the rules (§9).
        "CREATE TABLE IF NOT EXISTS quote_approvals (
            id $pk, quote_id INT, level INT DEFAULT 1, approver_role VARCHAR(40) DEFAULT '', approver_user_id INT NULL,
            status VARCHAR(20) DEFAULT 'PENDING', acted_by VARCHAR(150) DEFAULT '', acted_at VARCHAR(30) DEFAULT '',
            remarks VARCHAR(400) DEFAULT '')",

        // Configurable approval matrix (§ owner: amount threshold and/or Business Unit).
        "CREATE TABLE IF NOT EXISTS quote_approval_rules (
            id $pk, name VARCHAR(120) DEFAULT '', match_type VARCHAR(10) DEFAULT 'ANY', sbu VARCHAR(20) DEFAULT '',
            min_amount DECIMAL(14,2) DEFAULT 0, max_amount DECIMAL(14,2) DEFAULT 0,
            level INT DEFAULT 1, approver_role VARCHAR(40) DEFAULT '', approver_user_id INT NULL,
            active INT DEFAULT 1, created_at VARCHAR(30) DEFAULT '')",

        // Scheduled + sent follow-ups (§11).
        "CREATE TABLE IF NOT EXISTS quote_followups (
            id $pk, quote_id INT, kind VARCHAR(20) DEFAULT '', due_date VARCHAR(20) DEFAULT '',
            template_id INT NULL, status VARCHAR(20) DEFAULT 'PENDING', sent_at VARCHAR(30) DEFAULT '',
            created_at VARCHAR(30) DEFAULT '')",

        // Quote-doc + email templates (§5, §11, §20). file_data holds a base64 .docx
        // for QUOTE_DOC; fields holds a JSON field map for the §6 field designer.
        "CREATE TABLE IF NOT EXISTS crm_templates (
            id $pk, kind VARCHAR(30) DEFAULT 'EMAIL_FOLLOWUP', name VARCHAR(150) DEFAULT '',
            subject VARCHAR(255) DEFAULT '', body MEDIUMTEXT, file_name VARCHAR(200) DEFAULT '', file_data LONGTEXT,
            fields MEDIUMTEXT, document_number VARCHAR(80) DEFAULT '', format_number VARCHAR(80) DEFAULT '',
            doc_revision VARCHAR(40) DEFAULT '', issue_date VARCHAR(20) DEFAULT '',
            active INT DEFAULT 1, is_default INT DEFAULT 0, created_by VARCHAR(150) DEFAULT '', created_at VARCHAR(30) DEFAULT '')",

        // A quote can cover several sites. Each is a full address, not a text box,
        // and each line item points at one of them.
        "CREATE TABLE IF NOT EXISTS quote_locations (
            id $pk, quote_id INT, label VARCHAR(150) DEFAULT '', location_type VARCHAR(20) DEFAULT 'SITE',
            line1 VARCHAR(255) DEFAULT '', line2 VARCHAR(255) DEFAULT '', city VARCHAR(120) DEFAULT '',
            state VARCHAR(120) DEFAULT '', pincode VARCHAR(15) DEFAULT '', country VARCHAR(80) DEFAULT 'India',
            contact_name VARCHAR(150) DEFAULT '', contact_mobile VARCHAR(40) DEFAULT '',
            office_id INT NULL, sort_order INT DEFAULT 0)",

        // Everything filed against a quote: our own format, general attachments,
        // the client's PO and any inspection documents that must reach the engineer.
        "CREATE TABLE IF NOT EXISTS quote_files (
            id $pk, quote_id INT, kind VARCHAR(20) DEFAULT 'ATTACHMENT', file_name VARCHAR(200) DEFAULT '',
            mime VARCHAR(100) DEFAULT '', file_data LONGTEXT, note VARCHAR(255) DEFAULT '',
            share_with_inspector INT DEFAULT 1, uploaded_by VARCHAR(150) DEFAULT '', uploaded_at VARCHAR(30) DEFAULT '')",

        // A closed quote is locked. Re-opening it is a request the Super Admin grants.
        "CREATE TABLE IF NOT EXISTS quote_edit_requests (
            id $pk, quote_id INT, requested_by VARCHAR(150) DEFAULT '', requested_by_id INT NULL,
            reason VARCHAR(500) DEFAULT '', status VARCHAR(20) DEFAULT 'PENDING',
            decided_by VARCHAR(150) DEFAULT '', decided_at VARCHAR(30) DEFAULT '', decision_note VARCHAR(400) DEFAULT '',
            expires_at VARCHAR(30) DEFAULT '', created_at VARCHAR(30) DEFAULT '')",
    ];
    foreach ($t as $sql) $pdo->exec($sql);
}

function crm_migrate() {
    crm_ensure_schema();
    // Quote-template control fields added after P0 (safe on already-created tables).
    if (function_exists('ensure_column')) {
        ensure_column('crm_templates', 'document_number', "VARCHAR(80) DEFAULT ''");
        ensure_column('crm_templates', 'format_number', "VARCHAR(80) DEFAULT ''");
        ensure_column('crm_templates', 'doc_revision', "VARCHAR(40) DEFAULT ''");
        ensure_column('crm_templates', 'issue_date', "VARCHAR(20) DEFAULT ''");
    }
    // Editable master for lost reasons (§ owner: research a dropdown + "Other").
    if (function_exists('lk_ensure_type_map')) lk_ensure_type_map('quote_lost_reason', 'Quote lost reason', QUOTE_LOST_REASONS);
    // Sales and Operations now pick the type of work from ONE list, so what is
    // quoted is the same thing that later appears on the call and the
    // deputation. The two Sales-only codes are rewritten to their equivalents.
    crm_migrate_service_types();
    // A quote line, a rate card and a PO line all charge in the same units, so
    // they now share one list — rewrite the old per-module codes.
    crm_migrate_charge_units();

    if (function_exists('ensure_column')) {
        // The lead an inquiry was converted from, so its origin is a real link
        // (and shows on the register) rather than only a line of notes.
        ensure_column('crm_inquiries', 'lead_id', 'INT NULL');
        // The branch an enquiry belongs to — the recorder's (owner, 20 Oct 2026).
        // Blank on older rows and website imports: those stay visible to every
        // branch, as an unassigned lead does, so nothing becomes invisible.
        ensure_column('crm_inquiries', 'office_id', 'INT NULL');
        // Why an enquiry was closed without a quotation, and by whom (owner, 13 Nov 2026).
        ensure_column('crm_inquiries', 'drop_reason', "VARCHAR(20) DEFAULT ''");
        ensure_column('crm_inquiries', 'drop_note', "VARCHAR(300) DEFAULT ''");
        ensure_column('crm_inquiries', 'dropped_by', "VARCHAR(150) DEFAULT ''");
        ensure_column('crm_inquiries', 'dropped_at', "VARCHAR(30) DEFAULT ''");
        // Where the quote came from: our own, or a client / tender portal that we
        // still want in the register (§xv).
        ensure_column('quotations', 'origin', "VARCHAR(20) DEFAULT 'OWN'");
        ensure_column('quotations', 'origin_portal', "VARCHAR(150) DEFAULT ''");
        ensure_column('quotations', 'origin_ref', "VARCHAR(120) DEFAULT ''");
        // Types of inspection requested — the same master the call uses.
        ensure_column('quotations', 'inspection_types', "VARCHAR(600) DEFAULT ''");
        ensure_column('quotations', 'product_category', "VARCHAR(150) DEFAULT ''");
        // Terms & conditions: seeded from the company default, editable per quote.
        ensure_column('quotations', 'terms_conditions', 'TEXT');
        // Work can be executed by more than one office (CSV of office ids); the
        // header office stays as the primary/owning one.
        ensure_column('quotations', 'exec_office_ids', "VARCHAR(200) DEFAULT ''");
        ensure_column('quotations', 'vendor_id', 'INT NULL');   // manufacturer / inspection site, carried to the work-order
        // A quote may cover several sites at DIFFERENT vendors, so each location
        // can name its own vendor (from the master) — or be left "to be confirmed".
        ensure_column('quote_locations', 'vendor_id', 'INT NULL');
        // Rejection is a first-class outcome, with who and why.
        ensure_column('quotations', 'rejected_by', "VARCHAR(150) DEFAULT ''");
        ensure_column('quotations', 'rejected_at', "VARCHAR(30) DEFAULT ''");
        ensure_column('quotations', 'reject_remarks', "VARCHAR(500) DEFAULT ''");
        // Closed quotes are locked; a granted edit request unlocks one.
        ensure_column('quotations', 'locked', 'INT DEFAULT 0');
        ensure_column('quotations', 'unlocked_until', "VARCHAR(30) DEFAULT ''");
        // The signatory whose stored signature is stamped on the PDF.
        ensure_column('quotations', 'signatory_user_id', 'INT NULL');
        // Client PO captured at acceptance.
        ensure_column('quotations', 'po_number', "VARCHAR(80) DEFAULT ''");
        ensure_column('quotations', 'po_date', "VARCHAR(20) DEFAULT ''");
        ensure_column('quotations', 'submitted_at', "VARCHAR(30) DEFAULT ''");
        // The lead this quotation was raised from, so a salesperson can quote
        // straight off a lead and see every quotation back on it — without
        // first converting the lead or hunting through the register.
        ensure_column('quotations', 'lead_id', 'INT NULL');
        // Pre-order review checklist ticks for this quotation (JSON: item=>1). Only
        // used when the configurable pre-order checklist is switched on.
        ensure_column('quotations', 'preorder_checklist', 'MEDIUMTEXT');
        // D-10 — a checklist that cannot be completed is waived, with a reason, by
        // someone who may approve; the waiver shows on the quotation.
        ensure_column('quotations', 'preorder_waiver', "VARCHAR(400) DEFAULT ''");
        ensure_column('quotations', 'preorder_waived_by', "VARCHAR(150) DEFAULT ''");
        ensure_column('quotations', 'preorder_waived_at', "VARCHAR(40) DEFAULT ''");
        // D-11a — escalation: when a step has waited longer than the company
        // allows, the next level up may sign it too (recorded on the step).
        ensure_column('quote_approvals', 'sbu', "VARCHAR(20) DEFAULT ''");   // a unit-only level's unit (owner, 12 Nov 2026)
        ensure_column('quote_approvals', 'rule_id', 'INT DEFAULT 0');         // the level a step came from (owner, 12 Nov 2026)
        ensure_column('quote_approvals', 'escalated_at', "VARCHAR(30) DEFAULT ''");
        ensure_column('quote_approvals', 'escalate_role', "VARCHAR(40) DEFAULT ''");
        ensure_column('quote_approvals', 'escalate_user_id', 'INT NULL');
        // Who signed, by id as well as by name — "one person, one level" (owner, 27 Nov 2026).
        ensure_column('quote_approvals', 'acted_by_id', 'INT NULL');
        // Per-line: which office executes, which site, and the activity under the Business Unit.
        ensure_column('quote_lines', 'office_id', 'INT NULL');
        ensure_column('quote_lines', 'location_id', 'INT NULL');
        ensure_column('quote_lines', 'activity_id', 'INT NULL');
        // Follow-ups become editable and can carry a note of what happened.
        ensure_column('quote_followups', 'done_date', "VARCHAR(20) DEFAULT ''");
        ensure_column('quote_followups', 'note', "VARCHAR(500) DEFAULT ''");
        ensure_column('quote_followups', 'owner_id', 'INT NULL');
    }
    // Payment terms are a master, not free text (§vi).
    if (function_exists('lk_ensure_type_map')) {
        lk_ensure_type_map('payment_term', 'Payment term', PAYMENT_TERMS, 'Sales');
        lk_ensure_values_from_map('payment_term', PAYMENT_TERMS);
        lk_ensure_type_map('quote_origin', 'Quote origin', QUOTE_ORIGINS, 'Sales');
        lk_ensure_type_map('site_location_type', 'Site location type', SITE_LOCATION_TYPES, 'Sales');
    }
    crm_backfill_locations();
    crm_canon_product_categories();
    crm_unique_number_indexes();
}

// §3 — the same rule as the screens, enforced by the database, so two people
// saving in the same second cannot both get through. Best-effort: if the table
// already holds duplicates the index will not build, and the screen-level checks
// (which give a readable message anyway) remain the guard.
function crm_unique_number_indexes() {
    $idx = [
        ['uq_quotations_no_rev', 'quotations',        '(quote_no, rev)'],
        ['uq_contract_number',   'partner_contracts', '(contract_number)'],
    ];
    foreach ($idx as [$name, $table, $cols]) {
        try { db()->exec("CREATE UNIQUE INDEX $name ON $table $cols"); }
        catch (Throwable $e) { /* already there, or existing duplicates — the app-level check stands */ }
    }
}

// Quotations used to store the product category as the words on the master list
// ("Transformers") while inspection calls stored its code ("TRANSFORMER"), so the
// two never matched and nothing carried across. Fold the stored words onto the
// code, once, per quotation.
function crm_canon_product_categories() {
    try {
        $rows = ops_all("SELECT id, product_category FROM quotations WHERE product_category <> ''");
    } catch (Throwable $e) { return; }
    if (!$rows) return;
    $master = lk_options_or('product', PRODUCT_CATS);
    $byLabel = [];
    foreach ($master as $code => $label) $byLabel[strtolower(preg_replace('/[^a-z0-9]+/i', '', $label))] = $code;
    $upd = db()->prepare("UPDATE quotations SET product_category=? WHERE id=?");
    foreach ($rows as $r) {
        $v = (string)$r['product_category'];
        if (isset($master[$v])) continue;                       // already a code
        $code = $byLabel[strtolower(preg_replace('/[^a-z0-9]+/i', '', $v))] ?? null;
        if ($code) { try { $upd->execute([$code, (int)$r['id']]); } catch (Throwable $e) {} }
    }
}

// Payment terms, elaborated and fully editable under Masters.
const PAYMENT_TERMS = [
    'ADV100'    => '100% advance',
    'ADV50'     => '50% advance, balance against report',
    'ADV25'     => '25% advance, balance against report',
    'AGAINST_REPORT' => 'Against submission of report',
    'AGAINST_INV'    => 'Against invoice',
    'NET7'      => '7 days from invoice',
    'NET10'     => '10 days from invoice',
    'NET15'     => '15 days from invoice',
    'NET21'     => '21 days from invoice',
    'NET30'     => '30 days from invoice',
    'NET45'     => '45 days from invoice',
    'NET60'     => '60 days from invoice',
    'NET90'     => '90 days from invoice',
    'MILESTONE' => 'Milestone-linked',
    'PROFORMA'  => 'Against proforma invoice',
    'LC'        => 'Letter of credit',
    'OTHER'     => 'Other (see terms)',
];
// Where a quote came from. Not every quote is ours — some are submitted straight
// into a client or tender portal and still belong in the register (§xv).
const QUOTE_ORIGINS = [
    'OWN'           => 'Our quotation',
    'CLIENT_PORTAL' => "Client's portal",
    'TENDER_PORTAL' => 'Tender / e-procurement portal',
    'EMAIL_ONLY'    => 'Submitted by e-mail only',
    'OTHER'         => 'Other',
];
const SITE_LOCATION_TYPES = [
    'TBD'        => 'Site to be confirmed',
    'SITE'       => 'Project site',
    'WORKS'      => 'Manufacturer works',
    'REGISTERED' => 'Registered office',
    'CORPORATE'  => 'Corporate office',
    'PLANT'      => 'Plant',
    'WAREHOUSE'  => 'Warehouse',
    'PORT'       => 'Port / yard',
    'LAB'        => 'Laboratory',
    'OTHER'      => 'Other',
];
// Quotes written before the address book existed kept a single text location.
// Carry it across so nothing is lost, once, per quote.
function crm_backfill_locations() {
    try {
        $rows = ops_all("SELECT id, site_location, location_type FROM quotations
                         WHERE site_location <> '' AND id NOT IN (SELECT quote_id FROM quote_locations)");
    } catch (Throwable $e) { return; }
    foreach ($rows as $r) {
        try {
            db()->prepare("INSERT INTO quote_locations (quote_id,label,location_type,line1,sort_order) VALUES (?,?,?,?,0)")
                ->execute([$r['id'], 'Site', $r['location_type'] ?: 'SITE', $r['site_location']]);
        } catch (Throwable $e) {}
    }
}

// ---- Small helpers ---------------------------------------------------------
function crm_next_inquiry_no() { return ops_next_code('crm_inquiries', 'inquiry_no', 'INQ'); }
// Quote number is per base document; revisions keep the same number and bump `rev`.
function crm_next_quote_no() {
    // Two people creating a quotation in the same second would otherwise be
    // handed the same number. Take the next free one, and if it is already gone
    // by the time we look again, step past it.
    $no = ops_next_code('quotations', 'quote_no', 'Q');
    for ($i = 0; $i < 50 && quote_no_taken($no, 0); $i++) {
        // Step to the next sequence number in whatever numbering scheme is
        // configured for quotations, rather than assuming the Q-00001 default.
        if (preg_match('/(\d+)$/', $no, $m) && function_exists('numbering_format_seq'))
            $no = numbering_format_seq('Q', (int)$m[1] + 1);
        else { $n = (int)substr($no, strrpos($no, '-') + 1); $no = sprintf('Q-%05d', $n + 1); }
    }
    return $no;
}
// ---------------------------------------------------------------------------
//  §3 — a number identifies one thing, or it identifies nothing
//
//  Two quotations sharing a number, or two contracts sharing a contract number,
//  make every downstream figure ambiguous: which order did this call draw on,
//  which contract expired, whose quantity was used up. Both are refused at the
//  point of entry, and the database carries the same rule so a race between two
//  users cannot slip one through.
// ---------------------------------------------------------------------------
// Is this quotation number (at this revision) already used by another record?
function quote_no_taken($quoteNo, $rev = 0, $exceptId = null) {
    $quoteNo = trim((string)$quoteNo);
    if ($quoteNo === '') return false;
    $sql = "SELECT id FROM quotations WHERE quote_no=? AND rev=?";
    $args = [$quoteNo, (int)$rev];
    if ($exceptId) { $sql .= " AND id<>?"; $args[] = (int)$exceptId; }
    return (bool)ops_val($sql . " LIMIT 1", $args);
}
// A contract number belongs to exactly one client. Returns the contract row it
// is already on when that row belongs to somebody else, else null. The same
// number on the SAME client is not a duplicate — that is a rate contract being
// drawn down again, which is the normal case.
function contract_no_clash($contractNo, $clientId, $exceptId = null) {
    $contractNo = trim((string)$contractNo);
    if ($contractNo === '') return null;
    $sql = "SELECT c.*, COALESCE(NULLIF(bp.display_name,''), bp.legal_name) owner_name
            FROM partner_contracts c LEFT JOIN business_partners bp ON bp.id=c.partner_id
            WHERE c.contract_number=? AND (c.partner_id IS NULL OR c.partner_id<>?)";
    $args = [$contractNo, (int)$clientId];
    if ($exceptId) { $sql .= " AND c.id<>?"; $args[] = (int)$exceptId; }
    return ops_one($sql . " LIMIT 1", $args);
}
// "Q-00042 Rev 01" style label.
function quote_label($q) { $n = $q['quote_no'] ?? ''; $r = (int)($q['rev'] ?? 0); return $r > 0 ? "$n Rev " . str_pad((string)$r, 2, '0', STR_PAD_LEFT) : $n; }

// ---------------------------------------------------------------------------
//  Quotation playbook — the sales forward path, the third sibling of the call
//  and job playbooks so Quote -> Order -> Job all read the same. Pure, testable
//  computation; one 'do this now' step; a rejection is a real blocker.
//    build & submit -> approved -> sent -> client's answer -> register contract
//    -> raise the order (hand to operations)
// ---------------------------------------------------------------------------
function crm_quote_playbook($q) {
    $qid = (int)($q['id'] ?? 0);
    $st  = (string)($q['status'] ?? 'DRAFT');
    $cnum = trim((string)($q['contract_number'] ?? ''));
    $hasContract = $cnum !== '';
    // Calls can only be raised once the contract is OPEN (endorsed + approved).
    $contractOpen = false;
    if ($hasContract) {
        try { $contractOpen = strtoupper((string)(ops_val("SELECT open_status FROM partner_contracts WHERE contract_number=? ORDER BY id DESC LIMIT 1", [$cnum]) ?? 'OPEN')) === 'OPEN'; }
        catch (Throwable $e) { $contractOpen = true; }
    }
    $raised = $qid ? ((int) ops_val("SELECT COUNT(*) FROM calls WHERE quotation_id=?", [$qid]) > 0) : false;
    // How far along the happy path the status sits (rejected sits at the approval step).
    $rankMap = ['DRAFT'=>0,'PENDING_APPROVAL'=>1,'REJECTED'=>1,'APPROVED'=>2,'SENT'=>3,'ACCEPTED'=>4,'LOST'=>4,'EXPIRED'=>4];
    $rank = $rankMap[$st] ?? 0;
    $lost     = in_array($st, ['LOST','EXPIRED'], true);
    $rejected = $st === 'REJECTED';
    $pending  = $st === 'PENDING_APPROVAL';
    $accepted = $st === 'ACCEPTED';
    $cl = function_exists('Tl') ? Tl('client') : 'client';

    $steps = [];
    $steps[] = ['key'=>'draft', 'label'=>'Build & submit the quotation', 'actionable'=>true,
        'done'=>$rank >= 1,
        'line'=>$rank >= 1 ? 'Drafted and submitted.' : 'Add the line items and terms, then submit it for approval.',
        //  DEF-18 — the "Edit the quote" button only for someone the edit screen lets in.
        'href'=>($qid && $q && (can('crm.quote.create') || can('mod.quotes.edit') || is_master_of('quotes')) && !quote_is_locked($q) && crm_quote_can_work($q)) ? '/quote-edit?id=' . $qid : '',
        'cta'=>'Edit the quote'];
    $steps[] = ['key'=>'approve', 'label'=>'Get it approved', 'actionable'=>true,
        'done'=>$rank >= 2, 'blocker'=>$rejected,
        'line'=>$rank >= 2 ? 'Approved and ready to go out.'
              : ($rejected ? 'Sent back by the approver — correct it and submit again, or raise a revision.'
                 : ($pending ? 'With the approver now — they approve it, or send it back with a comment.'
                    : 'Submit it so the approver can sign off.')),
        'href'=>'', 'cta'=>''];
    $steps[] = ['key'=>'send', 'label'=>'Send it to the ' . $cl, 'actionable'=>true,
        'done'=>$rank >= 3,
        'line'=>$rank >= 3 ? 'Sent — awaiting their reply.' : 'Once approved, send it out (buttons at the top).',
        'href'=>'', 'cta'=>''];
    $steps[] = ['key'=>'answer', 'label'=>'The ' . $cl . '’s answer', 'actionable'=>true,
        'done'=>$accepted,
        'line'=>$accepted ? 'Accepted — they said yes.'
              : ($rank >= 3 ? 'Waiting for their reply — mark it accepted, or lost.' : 'Comes after it is sent.'),
        'href'=>'', 'cta'=>''];
    $steps[] = ['key'=>'contract', 'label'=>'Register the contract number', 'actionable'=>true,
        'done'=>$accepted && $hasContract,
        'line'=>($accepted && $hasContract) ? ('Contract ' . $q['contract_number'] . ' registered.')
              : ($accepted ? 'Register the ' . $cl . ' and enter the contract number.' : 'Comes after it is accepted.'),
        //  No button here (owner, 13 Nov 2026): a draft offered "Register contract" long
        //  before it could be, and a won one asked Accounts three times over. The one
        //  prompt is the amber box at the top of the page; the Contract link still goes
        //  to the panel once there is something to see.
        'href'=>'', 'cta'=>''];
    // The quotation's journey ENDS at the contract number. Inspection / deputation
    // calls are a separate, repeatable step raised FROM the contract — often on a
    // later day, because acceptance is given to the quote, not to a call. So this
    // step points at the contract, never straight at a fresh call off the quote.
    // The "raise" button only shows to someone who actually raises calls
    // (operations/coordinators) — never to Finance or Sales, who just see the
    // status. ($callWord is already "inspection call", so we do not prefix it.)
    $callWord  = function_exists('Tl') ? Tl('call') : 'call';
    $callWordP = function_exists('Tlp') ? Tlp('call') : 'calls';
    $canRaiseCall = (function_exists('can') && can('ops.call.create')) || (function_exists('is_master') && is_master());
    $steps[] = ['key'=>'order', 'label'=>'Raise ' . $callWordP . ' from the contract', 'actionable'=>true,
        'done'=>$raised,
        'line'=>$raised ? ('The ' . $callWordP . ' are being raised against the contract — operations has it.')
              : ($contractOpen ? ('Operations raise the ' . $callWordP . ' from the contract — as many as the work needs, whenever they come in.')
                 : ($hasContract ? ('The contract must be approved (opened) before ' . $callWordP . ' can be raised.')
                    : ($accepted ? ('Register the contract number first; the ' . $callWordP . ' are then raised once it is opened.')
                       : 'Comes after it is accepted.'))),
        'href'=>($contractOpen && $canRaiseCall) ? '/call-new?contract=' . urlencode($cnum) : '',
        'cta'=>($contractOpen && $canRaiseCall) ? ('Raise ' . $callWord) : ''];

    $firstOpen = -1;
    foreach ($steps as $i => $s) if (!empty($s['actionable']) && empty($s['done'])) { $firstOpen = $i; break; }
    foreach ($steps as $i => &$s) {
        if (empty($s['actionable'])) { $s['state'] = 'info'; continue; }
        if (!empty($s['done']))      { $s['state'] = 'done'; continue; }
        if ($i === $firstOpen)       { $s['state'] = !empty($s['blocker']) ? 'blocked' : 'now'; }
        else                         { $s['state'] = 'todo'; }
    }
    unset($s);
    $open = 0; foreach ($steps as $s) if (!empty($s['actionable']) && empty($s['done'])) $open++;

    return ['steps'=>$steps, 'open'=>$open, 'all_done'=>($open === 0), 'lost'=>$lost,
            'lost_label'=>($st === 'EXPIRED' ? 'expired' : 'not accepted'), 'rejected'=>$rejected,
            'accepted'=>$accepted, 'raised'=>$raised];
}

// Renders the quotation playbook card at the top of the quote Overview tab.
function crm_render_quote_playbook($q) {
    if (!$q) return;
    $esc = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
    $pb  = crm_quote_playbook($q);
    $cl  = function_exists('Tl') ? Tl('client') : 'client';
    ob_start();
    if (function_exists('tosrm_playbook_css')) echo tosrm_playbook_css(); ?>
    <div class="card tosrm-pb" style="margin-top:16px">
      <h3>Quotation playbook — this <?= $esc(function_exists('Tl') ? Tl('quote') : 'quotation') ?></h3>
      <div class="pb-subrow"><p class="pb-sub">Tap a circle to see what is pending and how to do it.<?= ($pb['all_done'] || $pb['lost']) ? '' : ' The step to do now is open below.' ?></p>
      <details class="pb-how"><summary>ⓘ How this works</summary><p>From draft to a live order: build &amp; submit, get it approved, send it, capture the <?= $esc($cl) ?>’s answer, register the contract, then raise the order. The panels below carry the specifics.</p></details></div>
      <?php // Owner, 2 Dec 2026 — the steps as one row of numbered circles (lib/stepbar.php).
            // A won quotation shows every circle green with the Won note under it.
        $pbShort = ['draft' => 'Build & submit', 'approve' => 'Approval', 'send' => 'Send', 'answer' => 'Answer',
                    'contract' => 'Contract no.', 'order' => 'Raise call'];
        $pbBar = [];
        foreach ($pb['steps'] as $s) {
            $st = $s['state'];
            ob_start(); ?>
            <div class="pb-body">
              <div class="pb-label"><?= $esc($s['label']) ?>
                <?php if ($st === 'now'): ?><span class="pb-tag t-now">Do this now</span>
                <?php elseif ($st === 'blocked'): ?><span class="pb-tag t-blocked">Needs a fix</span>
                <?php elseif ($st === 'done'): ?><span class="pb-tag t-done">Done</span><?php endif; ?>
              </div>
              <div class="pb-line"><?= $esc($s['line']) ?></div>
            </div>
            <?php if (!empty($s['href']) && !empty($s['cta']) && in_array($st, ['now','blocked','todo'], true)): ?>
              <a class="btn small <?= ($st === 'now' || $st === 'blocked') ? '' : 'secondary' ?> pb-cta" href="<?= $esc($s['href']) ?>"><?= $esc($s['cta']) ?></a>
            <?php endif; ?>
<?php
            $pbBar[] = ['short' => $pbShort[$s['key'] ?? ''] ?? '', 'label' => $s['label'], 'state' => $st, 'body' => ob_get_clean()];
        }
        echo stepbar($pbBar, ['id' => 'qpb' . (int)$q['id'], 'aria' => 'Quotation playbook', 'select' => ($pb['all_done'] || $pb['lost']) ? -1 : stepbar_pick($pbBar)]);
      ?>
      <?php if ($pb['lost']): ?>
        <div class="pb-done-banner" style="border-color:var(--bad);background:color-mix(in srgb,var(--bad) 7%,var(--card))"><b style="color:var(--bad)">Closed — <?= $esc($pb['lost_label']) ?>.</b> Raise a revision to re-issue it if the <?= $esc($cl) ?> comes back.</div>
      <?php elseif ($pb['all_done']): ?>
        <div class="pb-done-banner"><b style="color:var(--ok)">✓ Won and handed over.</b> Accepted, contract registered and the order raised — operations has it now.</div>
      <?php endif; ?>
    </div>
    <?php
    echo ob_get_clean();
}
function crm_inquiry_get($id) { return ops_one("SELECT * FROM crm_inquiries WHERE id=?", [(int)$id]); }
// May the current user start a new quotation (/quote-new)? The route's own rule,
// also read by the Sales home "New quote" tile so it is not offered to someone the
// form then refuses (owner test SH-03, 21 Nov 2026 — e.g. a Business Director, who
// approves quotations but does not write them).
function crm_quote_can_create() { return can('crm.quote.create') || can('mod.quotes.edit') || is_master_of('quotes'); }
// An enquiry belongs to the branch of the person who recorded it, and branch
// scope applies to it as to a quotation; one with no branch is everyone's.
function crm_inquiry_in_scope($inq) {
    if (!$inq) return false;
    if (function_exists('scope_office_allows') && !scope_office_allows($inq['office_id'] ?? null)) return false;
    if (function_exists('scope_sbu_allows') && trim((string)($inq['sbu'] ?? '')) !== '' && !scope_sbu_allows($inq['sbu'])) return false;
    //  Q10 — "own" / "team": an enquiry is the person's it is assigned to.
    if (function_exists('sales_owner_allows') && !sales_owner_allows((int)($inq['assigned_to'] ?? 0))) return false;
    return true;
}
function crm_inquiry_office_for_recorder() {
    $u = function_exists('current_user') ? current_user() : null;
    return (int)($u['home_office_id'] ?? 0) ?: null;
}
function crm_quote_get($id) { return ops_one("SELECT * FROM quotations WHERE id=?", [(int)$id]); }
function crm_quote_lines($qid) { return ops_all("SELECT * FROM quote_lines WHERE quote_id=? ORDER BY line_no, id", [(int)$qid]); }
function crm_client_name($cid) { return $cid ? (ops_val("SELECT COALESCE(NULLIF(display_name,''), legal_name) FROM business_partners WHERE id=?", [(int)$cid]) ?: '') : ''; }

// Sum lines → subtotal, GST, grand total (kept on the header for fast lists).
function crm_quote_recalc($qid) {
    $q = crm_quote_get($qid); if (!$q) return;
    $sub = (float)ops_val("SELECT COALESCE(SUM(amount),0) FROM quote_lines WHERE quote_id=?", [(int)$qid]);
    $gst = round($sub * (float)$q['gst_pct'] / 100, 2);
    db()->prepare("UPDATE quotations SET subtotal=?, gst_amount=?, total_amount=?, updated_at=? WHERE id=?")
        // A fresh version on every save, so two people editing at once are told
        // rather than the second silently overwriting the first (SA-26).
        ->execute([$sub, $gst, $sub + $gst, function_exists('row_version_token') ? row_version_token() : date('c'), (int)$qid]);
}
// What would make a quotation's figures wrong, as a sentence, or ''. A line may
// carry a NEGATIVE RATE -- that is how a discount line is written on this form, and
// there is no other discount field -- but never a negative quantity, and the
// quotation as a whole may not total less than nothing. GST must be 0-100%.
// (GAP-047.) Checked before anything is written, so a refused save changes nothing.
function crm_quote_figures_problem(array $b) {
    $f = [[$b['gst_pct'] ?? '', 'GST %', 0, 100], [$b['advance_pct'] ?? '', 'Advance %', 0, 100],
          // A negative validity never expires; ten years is more than any offer.
          [$b['validity_days'] ?? '', 'Validity (days)', 0, 3650]];
    $desc = (array)($b['l_desc'] ?? []); $svc = (array)($b['l_service'] ?? []);
    $qty = (array)($b['l_qty'] ?? []); $rate = (array)($b['l_rate'] ?? []);
    $sum = 0.0; $n = 0;
    //  Owner test Q-13 (23 Nov 2026): a line with a quantity or a rate but neither a service
    //  nor a description was dropped on save without a word. It is now refused, naming the
    //  line, and everything typed stays on the form.
    $rowNo = 0;
    foreach ($desc as $i => $d) {
        $rowNo++;
        if (trim((string)$d) === '' && trim((string)($svc[$i] ?? '')) === ''
            && (trim((string)($qty[$i] ?? '')) !== '' || trim((string)($rate[$i] ?? '')) !== ''))
            return 'Line ' . $rowNo . ' has a quantity or rate but no service and no description, so it would not be saved. '
                 . 'Pick its Service (from the types above) or describe it — or clear that line.';
    }
    foreach ($desc as $i => $d) {
        if (trim((string)$d) === '' && trim((string)($svc[$i] ?? '')) === '') continue;
        $n++;
        $f[] = [$qty[$i] ?? '', 'The quantity on line ' . $n, 0, null];
        $f[] = [$rate[$i] ?? '', 'The rate on line ' . $n, -1e15, null];
        if (is_numeric(trim((string)($qty[$i] ?? ''))) && is_numeric(trim((string)($rate[$i] ?? ''))))
            $sum += (float)$qty[$i] * (float)$rate[$i];
    }
    if (($p = figures_problem($f)) !== '') return $p;
    if ($sum < -0.005) return 'The lines total less than nothing. A discount line can reduce the quotation, not take it below zero.';
    return '';
}

//  RETIRED SERVICE TYPES (owner, 27 Nov 2026, decision 4b). A type removed from the Service list
//  after a quotation was made cannot be drawn on its form, so a Save posts it blank — on a line and
//  in the header's ticked types — and the approval was cancelled though nothing was changed. The
//  stored type is kept where the form could not show it: a line whose posted Service is blank and
//  whose description is unchanged keeps its stored type; the header keeps ticked types that are no
//  longer on the list. Any real change (a new type, a changed description, price, quantity) still
//  counts as a change.
function crm_quote_keep_retired_services($qid, array $b) {
    $list = lk_options_or('inspection_type', INSPECTION_TYPES);
    $retired = fn($code) => $code !== '' && !isset($list[$code]);
    $q = ops_one("SELECT inspection_types FROM quotations WHERE id=?", [(int)$qid]);
    if ($q) {
        $keep = array_filter(array_map('trim', explode(',', (string)$q['inspection_types'])), $retired);
        if ($keep) {
            $posted = array_values(array_filter((array)($b['inspection_types'] ?? [])));
            foreach ($keep as $c) if (!in_array($c, $posted, true)) $posted[] = $c;
            $b['inspection_types'] = $posted;
        }
    }
    $old = ops_all("SELECT service_type, description FROM quote_lines WHERE quote_id=? ORDER BY line_no, id", [(int)$qid]) ?: [];
    if (!$old || !isset($b['l_desc'])) return $b;
    $svc = (array)($b['l_service'] ?? []); $desc = (array)$b['l_desc'];
    $i = 0;
    foreach ($desc as $k => $d) {
        if (!isset($old[$i])) break;
        $o = $old[$i++];
        if (trim((string)($svc[$k] ?? '')) === '' && $retired((string)$o['service_type'])
            && trim((string)$d) === trim((string)$o['description'])) $svc[$k] = (string)$o['service_type'];
    }
    $b['l_service'] = $svc;
    return $b;
}
// Replace all line items from the posted arrays (parallel field arrays per row).
function crm_save_lines($qid, $b) {
    db()->prepare("DELETE FROM quote_lines WHERE quote_id=?")->execute([(int)$qid]);
    $desc = (array)($b['l_desc'] ?? []); $svc = (array)($b['l_service'] ?? []); $sbu = (array)($b['l_sbu'] ?? []);
    $ot = (array)($b['l_order'] ?? []);
    $qty = (array)($b['l_qty'] ?? []); $unit = (array)($b['l_unit'] ?? []); $rate = (array)($b['l_rate'] ?? []);
    // The sub-type free-text box is gone from the form: the Service dropdown is
    // now restricted to the header's agreed types, which is what it was really
    // for. The column stays so older rows keep printing.
    $sub = (array)($b['l_subtypes'] ?? []); $del = (array)($b['l_deliv'] ?? []);
    $act = (array)($b['l_activity'] ?? []); $off = (array)($b['l_office'] ?? []); $lid = (array)($b['l_location'] ?? []);
    // Site is chosen from the quote's address book; the text copy is kept so the
    // Word/PDF output and older reports still have something to print.
    $locs = crm_quote_locations((int)$qid);
    $byId = []; foreach ($locs as $L) $byId[(int)$L['id']] = $L;
    $newMap = crm_quote_loc_map((int)$qid);
    $ins = db()->prepare("INSERT INTO quote_lines (quote_id,line_no,sbu,service_type,subtypes,description,location,location_type,order_type,qty,unit,rate,amount,deliverables,office_id,location_id,activity_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
    $n = 0;
    foreach ($desc as $i => $d) {
        $d = trim((string)$d); $sv = trim((string)($svc[$i] ?? ''));
        if ($d === '' && $sv === '') continue;                         // skip blank rows
        $qv = (float)($qty[$i] ?? 0); $rv = (float)($rate[$i] ?? 0);
        // A site not saved until this save is named by its form row; any other
        // value must be one of this quotation's own sites, or the line has none.
        $lraw = (string)($lid[$i] ?? '');
        $locId = isset($newMap[$lraw]) ? (int)$newMap[$lraw] : ((int)$lraw ?: null);
        if ($locId && !isset($byId[$locId])) $locId = null;
        $L = $locId ? $byId[$locId] : null;
        $ins->execute([(int)$qid, $n++, $sbu[$i] ?? '', $sv, trim((string)($sub[$i] ?? '')), $d,
            $L ? quote_location_line($L) : '', $L ? $L['location_type'] : 'SITE',
            $ot[$i] ?? 'LINE', $qv, $unit[$i] ?? 'MANDAY', $rv, round($qv * $rv, 2), trim((string)($del[$i] ?? '')),
            (int)($off[$i] ?? 0) ?: null, $locId, (int)($act[$i] ?? 0) ?: null]);
    }
}

// ---------------------------------------------------------------------------
//  Product category — typed freely, but unified automatically (§xxv).
//
//  People type "transformer", "Transformers", "trasnformer". All three must land
//  on the same category, or the office-wise analysis is meaningless. Matching is
//  in three passes: exact (case/space-insensitive), singular/plural, then edit
//  distance. Only a close match wins; anything else becomes a new category, so a
//  genuinely new product is never silently merged into the wrong one.
// ---------------------------------------------------------------------------
//  A match against the master list resolves to that list's CODE — the same code
//  an inspection call stores — so a quotation and the call raised against it name
//  the product the same way. Anything genuinely new keeps the words typed.
function product_category_canon($raw) {
    $raw = trim(preg_replace('/\s+/', ' ', (string)$raw));
    if ($raw === '') return '';
    $known = product_categories_all();          // code => label
    $norm = fn($s) => strtolower(preg_replace('/[^a-z0-9]+/i', '', $s));
    $n = $norm($raw);
    // A code typed (or posted) verbatim is already canonical.
    foreach ($known as $code => $label) if ($norm($code) === $n || $norm($label) === $n) return $code;
    $sing = fn($s) => preg_replace('/(ies|es|s)$/i', '', $s);
    $ns = $norm($sing($raw));
    foreach ($known as $code => $label) if ($norm($sing($label)) === $ns) return $code;
    $best = null; $bestD = PHP_INT_MAX;
    foreach ($known as $code => $label) {
        $d = levenshtein($n, $norm($label));
        if ($d < $bestD) { $bestD = $d; $best = $code; }
    }
    // Allow roughly one typo per five characters, and never on very short words.
    $tol = (int)floor(max(strlen($n), 1) / 5);
    if ($best !== null && strlen($n) >= 4 && $bestD <= max(1, $tol)) return $best;
    return ucfirst($raw);   // genuinely new — keep what they typed
}
// Every category already in use, as code => label: the Operations master list
// first, then anything people have typed on a quotation that is not in it (those
// stand for themselves). Office-scoped for the people who work in one office;
// cumulative for anyone whose access spans offices (Business Unit heads, directors) — §xxv.
function product_categories_all() {
    static $cache = null;
    if ($cache !== null) return $cache;
    $out = lk_options_or('product', PRODUCT_CATS);
    $norm = fn($s) => strtolower(preg_replace('/[^a-z0-9]+/i', '', (string)$s));
    $seen = [];
    foreach ($out as $code => $label) { $seen[$norm($code)] = 1; $seen[$norm($label)] = 1; }
    try {
        $where = ''; $args = [];
        if (function_exists('scope_clause')) {
            [$w, $a] = scope_clause('office_id', 'sbu');
            if ($w && $w !== '1=1') { $where = " AND ($w)"; $args = $a; }
        }
        foreach (ops_all("SELECT DISTINCT product_category FROM quotations WHERE product_category <> ''$where", $args) as $r) {
            $v = trim((string)$r['product_category']); $k = $norm($v);
            if ($v === '' || isset($seen[$k])) continue;
            $seen[$k] = 1; $out[$v] = $v;
        }
    } catch (Throwable $e) {}
    return $cache = $out;
}
// The words to show for a stored category — the master label for a code, and the
// text itself for a category somebody typed that is not on the list.
function product_cat_label($v) {
    $v = (string)$v;
    if ($v === '') return '';
    return product_categories_all()[$v] ?? $v;
}

// ---- Terms & conditions (§xviii) -------------------------------------------
// The terms as they read: line breaks made uniform, spaces at line ends and blank lines at
// either end removed. Used to tell a real change of terms from a re-save of the same text.
function crm_terms_norm($t) {
    $t = str_replace(["\r\n", "\r"], "\n", (string)$t);
    $t = implode("\n", array_map('rtrim', explode("\n", $t)));
    return trim($t);
}
// A quotation made somewhere other than the quote form (from a project costing, from a deal)
// starts with the company's standard terms, exactly as one made on the form does.
function crm_quote_seed_terms($qid) {
    try {
        db()->prepare("UPDATE quotations SET terms_conditions=? WHERE id=? AND COALESCE(terms_conditions,'')=''")
            ->execute([crm_default_terms(), (int)$qid]);
    } catch (Throwable $e) { /* the column is created by the quotations migration; nothing to seed without it */ }
}
// One company default, carried onto every new quote and editable there.
function crm_default_terms() {
    $t = setting_get('quote_terms', '');
    if ($t !== '' && $t !== null) return $t;
    return "1. This quotation is valid for the period stated above.\n"
         . "2. Rates are exclusive of taxes; GST is charged as applicable.\n"
         . "3. " . TH('manday') . " means one " . Tl('engineer') . " for one working day of up to " . (function_exists('hours_cap_disp') ? hours_cap_disp() : '8.5') . " hours.\n"
         . "4. Travel, boarding and lodging at actuals unless stated otherwise.\n"
         . "5. Waiting or idle time at the works is chargeable at the quoted man-day rate.\n"
         . "6. Cancellation within 24 hours of the scheduled visit is chargeable in full.\n"
         . "7. Reports are issued after receipt of payment where so agreed.\n"
         . "8. Inspection is carried out to the agreed scope, specification and standard only.\n"
         . "9. Any statutory approval or third-party endorsement is not included unless stated.\n"
         . "10. Jurisdiction for any dispute is the location of our registered office.\n"
         // The owner's rule, 2026-10-19 (Q-J): bank charges are the client's to bear.
         . "11. All bank and remittance charges are to the payer's account; payments from outside India are to be remitted with charges OUR. The amount credited to our account must equal the invoice.";
}
// People whose stored signature may be stamped on a quote PDF (§xx).
function crm_signatories() {
    try {
        return ops_all("SELECT id, username, first_name, last_name, role FROM users
                        WHERE is_active=1 AND signature <> '' ORDER BY first_name, username");
    } catch (Throwable $e) { return []; }
}
// The types of inspection this client actually buys — used to narrow the picker
// the same way the call screen does (§v).
function crm_client_inspection_types() {
    $out = [];
    try {
        foreach (ops_all("SELECT id, inspection_types FROM business_partners WHERE is_client=1 AND " . partner_office_sql() . " AND inspection_types <> ''") as $r)
            $out[(int)$r['id']] = array_values(array_filter(explode(',', $r['inspection_types'])));
    } catch (Throwable $e) {}
    return $out;
}
// Contact details to prefill when a client is chosen (§ii).
function crm_client_contacts($cid) {
    if (!$cid) return [];
    try {
        return ops_all("SELECT name, designation, email, mobile, phone, is_primary FROM partner_contacts
                        WHERE partner_id=? ORDER BY is_primary DESC, name", [(int)$cid]);
    } catch (Throwable $e) { return []; }
}
// Addresses on file for a client, offered as a starting point for the site list.
function crm_client_addresses($cid) {
    if (!$cid) return [];
    try {
        if (function_exists('addr_migrate')) addr_migrate();
        $rows = ops_all("SELECT * FROM partner_addresses WHERE partner_id=? ORDER BY is_primary DESC, id", [(int)$cid]) ?: [];
        //  A quotation's site line has Street 1, Street 2, City, State and PIN. The client's
        //  village and town (owner, 29 Nov 2026) travel in Street 2, so nothing typed on the
        //  client card has to be typed again on the quotation.
        $out = [];
        foreach ($rows as $a) {
            $extra = [];
            foreach (['line2', 'village', 'town_village'] as $k) { $v = trim((string)($a[$k] ?? '')); if ($v !== '' && strcasecmp($v, (string)($a['city'] ?? '')) !== 0 && !in_array($v, $extra, true)) $extra[] = $v; }
            $out[] = ['address_type' => $a['address_type'], 'label' => $a['label'], 'line1' => $a['line1'], 'line2' => implode(', ', $extra),
                      'city' => $a['city'], 'state' => $a['state'], 'pincode' => $a['pincode'], 'country' => $a['country'] ?? ''];
        }
        return $out;
    } catch (Throwable $e) { return []; }
}

// A partner's primary contact + address as JSON, so that picking a customer on
// ANY form (a lead, an opportunity, …) fills the contact/address in by itself,
// exactly the way the quote form does. Deliberately light — it returns only what
// is already on the client card, and is reachable by any signed-in user (route
// is not behind a module gate) so a sales person working only leads can use it.
function ops_partner_contact() {
    header('Content-Type: application/json');
    $pid = (int)($_GET['id'] ?? 0);
    $contacts = function_exists('crm_client_contacts') ? crm_client_contacts($pid) : [];
    $c = $contacts[0] ?? null;
    $addrs = function_exists('crm_client_addresses') ? crm_client_addresses($pid) : [];
    $a = $addrs[0] ?? null;
    echo json_encode([
        'contact' => $c ? [
            'name'   => (string)($c['name'] ?? ''),
            'email'  => (string)($c['email'] ?? ''),
            'mobile' => (string)(($c['mobile'] ?? '') ?: ($c['phone'] ?? '')),
        ] : null,
        'address' => $a ? [
            'label'   => (string)($a['label'] ?? ''),
            'line1'   => (string)($a['line1'] ?? ''),
            'line2'   => (string)($a['line2'] ?? ''),
            'city'    => (string)($a['city'] ?? ''),
            'state'   => (string)($a['state'] ?? ''),
            'pincode' => (string)($a['pincode'] ?? ''),
        ] : null,
        'contacts' => $contacts,
    ]);
}

// ---- The customer's group, for "what have we quoted them before" -----------
// A customer can belong to a group (business_partners.parent_id). When you are
// about to quote one company, the useful history is the whole group's — the
// parent's, the sibling divisions', the subsidiaries' — so you price with the
// full picture and do not undercut or contradict an offer already out there.
// Walks up to the top of the tree, then collects everything under it, with a
// hop cap so a bad parent-of-itself loop cannot spin.
function partner_group_ids($pid) {
    $pid = (int)$pid; if (!$pid) return [];
    try {
        $root = $pid; $seen = [$pid => 1];
        for ($i = 0; $i < 6; $i++) {
            $par = (int)ops_val("SELECT parent_id FROM business_partners WHERE id=?", [$root]);
            if (!$par || isset($seen[$par])) break;
            $seen[$par] = 1; $root = $par;
        }
        $ids = [$root => 1]; $frontier = [$root];
        for ($d = 0; $d < 6 && $frontier; $d++) {
            $in = implode(',', array_fill(0, count($frontier), '?'));
            $kids = ops_all("SELECT id FROM business_partners WHERE parent_id IN ($in)", $frontier);
            $frontier = [];
            foreach ($kids as $k) { $k = (int)$k['id']; if (!isset($ids[$k])) { $ids[$k] = 1; $frontier[] = $k; } }
        }
        $ids[$pid] = 1;
        return array_map('intval', array_keys($ids));
    } catch (Throwable $e) { return [$pid]; }
}

/**
 * The group, filtered to the companies THIS office is allowed to see.
 *
 * partner_group_ids() walks the whole family — parent, children, grandchildren —
 * because that is what a group IS. But a group is not a permission: a client can
 * hold a branch record owned by another office, and one office must not read
 * another's commercials through the family tree.
 *
 * The worked example this exists for: Jindal is an Ahmedabad client, and Jindal
 * Mumbai is a branch of it owned by the Mumbai office, because Mumbai pays for
 * that work. Ahmedabad may see its own Jindal. It may NOT see Mumbai's — not the
 * record, not its quotations, not its contracts — even though the two are one
 * group. Before this, the group walk showed Mumbai's quotations to Ahmedabad.
 *
 * A record with no office set stays visible to everyone: unassigned is not
 * secret, and silently hiding legacy clients would be its own bug.
 */
function partner_group_ids_visible($pid) {
    $ids = partner_group_ids($pid);
    if (!$ids) return [];
    if (!function_exists('scope_offices')) return $ids;
    $off = scope_offices();
    if ($off === 'ALL' || !is_array($off) || !$off) return $ids;   // sees everything anyway
    try {
        $in = implode(',', array_fill(0, count($ids), '?'));
        $w  = function_exists('partner_office_sql') ? partner_office_sql('home_branch_id') : '1=1';
        $rows = ops_all("SELECT id FROM business_partners WHERE id IN ($in) AND $w", $ids);
        $vis = array_map(fn($r) => (int) $r['id'], $rows ?: []);
    } catch (Throwable $e) { return $ids; }
    //  The record actually being looked at stays in the list even if its office
    //  says otherwise — whoever opened it already passed the check on that page,
    //  and dropping it here would blank the screen rather than protect anything.
    $pid = (int) $pid;
    if ($pid && !in_array($pid, $vis, true)) $vis[] = $pid;
    return $vis;
}

// ============================================================================
//  DC-08 (owner, 12 Dec 2026) — WHO MAY QUOTE WHICH CLIENT
//
//    "Someone cannot quote a client of another office. A client with no office set
//     can be quoted by anyone, but the list and history shall be available to
//     everyone seeing that client. All-office access: OK."  (+ answers 5 A, 6 A)
//
//  Uses the office rule clients already follow (partner_view_level(): FULL for the
//  owning office, people with all-office access and an unassigned client). Nothing
//  here is a role name — the office scope of the person decides.
// ============================================================================
function crm_client_office_id($clientId) {
    if (!(int)$clientId) return 0;
    try { return (int)(ops_val("SELECT COALESCE(home_branch_id,0) FROM business_partners WHERE id=?", [(int)$clientId]) ?: 0); }
    catch (Throwable $e) { return 0; }
}
//  '' when this person may quote this client, else the sentence that says why not.
function crm_client_quote_problem($clientId) {
    $off = crm_client_office_id($clientId);
    if (!$off || !function_exists('partner_view_level') || partner_view_level($off) === 'FULL') return '';
    $name = function_exists('crm_client_name') ? (string) crm_client_name((int)$clientId) : '';
    $oname = (string)(ops_val("SELECT name FROM offices WHERE id=?", [$off]) ?: 'another');
    return ($name !== '' ? $name : 'This ' . Tl('client')) . ' belongs to the ' . $oname . ' office — only ' . $oname
        . ' can ' . Tl('quote') . ' it. Ask them, or pick a ' . Tl('client') . ' of your own office. Nothing was saved.';
}
//  The offices this person may make a quotation's owning office: their own (all of them
//  for all-office access). $keep keeps an older quotation's office on the list when edited.
function crm_quote_own_offices($keep = null) {
    $all = function_exists('offices_list') ? offices_list() : [];
    $off = function_exists('scope_offices') ? scope_offices() : 'ALL';
    if ((function_exists('is_master') && is_master()) || $off === 'ALL' || !is_array($off) || !$off) return $all;
    $ids = array_map('intval', $off);
    return array_values(array_filter($all, fn($o) => in_array((int)$o['id'], $ids, true) || ($keep !== null && (int)$o['id'] === (int)$keep)));
}
//  The owning office a new quotation starts on: the person's home office when it is one of theirs.
function crm_quote_default_office() {
    $u = function_exists('current_user') ? current_user() : null;
    $home = (int)($u['home_office_id'] ?? 0);
    $own = array_map(fn($o) => (int)$o['id'], crm_quote_own_offices());
    if ($home && in_array($home, $own, true)) return $home;
    $off = function_exists('scope_offices') ? scope_offices() : 'ALL';
    return (is_array($off) && count($off) === 1) ? (int)$off[0] : 0;
}
//  '' or why this owning office cannot be used. An unchanged office on an older quotation stays.
function crm_quote_office_problem($officeId, $q = null) {
    $officeId = (int)$officeId;
    if (!$officeId) return '';
    if ($q && (int)($q['office_id'] ?? 0) === $officeId) return '';
    $own = array_map(fn($o) => (int)$o['id'], crm_quote_own_offices());
    if (in_array($officeId, $own, true)) return '';
    return 'You can make a ' . Tl('quote') . ' only for your own ' . Tl('office') . ' — pick it under "Primary / owning '
        . Tl('office') . '". Other ' . Tlp('office') . ' can still be ticked under "Also executed by". Nothing was saved.';
}
//  May this person open this quotation normally (the quotation door's own test)?
function crm_quote_open_ok(array $q) {
    if (function_exists('sales_owner_allows') && !sales_owner_allows((int)(crm_quote_owner_user_id($q) ?? 0), false)) return false;
    return !function_exists('scope_allows') || scope_allows($q['office_id'] ?? null, $q['sbu'] ?? null);
}
//  Answer 6 A: a quotation of a client with NO office opens to everyone who sees that
//  client — to read only; only the people who may open it normally change it.
function crm_quote_read_only_ok(array $q) {
    return !empty($q['client_id']) && crm_client_office_id((int)$q['client_id']) === 0;
}

// Every current quotation across that group. is_current only, so it is one row
// per quotation and not one per revision. Newest first.
function quotes_for_group($pid, $excludeQuoteId = 0) {
    //  Two filters, and both are needed. The GROUP filter stops another office's
    //  company appearing in the family at all; the QUOTATION filter stops a quote
    //  raised by another office appearing under a company we can both see.
    $ids = function_exists('partner_group_ids_visible') ? partner_group_ids_visible($pid) : partner_group_ids($pid);
    if (!$ids) return [];
    try {
        $in = implode(',', array_fill(0, count($ids), '?'));
        $args = $ids;
        $qw = function_exists('scope_office_clause') ? scope_office_clause('q.office_id')[0] : '1=1';
        //  DC-08 (owner, 12 Dec 2026): a client with no office belongs to nobody — every quotation
        //  for it is listed to everyone who sees that client, so two offices never quote it blind.
        $sql = "SELECT q.id, q.quote_no, q.rev, q.status, q.total_amount, q.created_at, q.subject, q.client_id,
                       q.office_id, q.sbu, q.owner_id, q.created_by, COALESCE(bp.home_branch_id,0) AS client_office,
                       bp.display_name, bp.legal_name, o.name AS office_name
                FROM quotations q LEFT JOIN business_partners bp ON bp.id = q.client_id LEFT JOIN offices o ON o.id = q.office_id
                WHERE q.client_id IN ($in) AND q.is_current=1 AND ($qw OR COALESCE(bp.home_branch_id,0)=0)";
        if ($excludeQuoteId) { $sql .= " AND q.id<>?"; $args[] = (int)$excludeQuoteId; }
        $sql .= " ORDER BY q.id DESC LIMIT 50";
        //  Only what the person can open — the same test as the quotation's own door — so no row
        //  in the box leads to "outside your scope" (G2, 12 Dec 2026). A no-office client's
        //  quotations open read-only (answer 6 A).
        $out = [];
        foreach (ops_all($sql, $args) ?: [] as $r) {
            if ((int)$r['client_office'] === 0) { $r['read_only'] = !crm_quote_open_ok($r); $out[] = $r; }
            elseif (crm_quote_open_ok($r)) { $r['read_only'] = false; $out[] = $r; }
        }
        return $out;
    } catch (Throwable $e) { return []; }
}

// ---- One rate quotation → contracts for several group companies -------------
//  A rate quotation is agreed once with a group; each group company (a subsidiary
//  with its own GST / billing) may then need ITS OWN contract number at the SAME
//  rates. So beyond the quote's primary contract, additional contracts can be
//  registered under the same quotation for RELATED companies (the group tree). Each
//  is a normal PENDING → endorse → approve → OPEN contract; the quote's primary
//  contract_id is untouched, and every contract points back via quotation_id.

// Every contract registered under a quotation (the primary and any group ones).
function contracts_for_quote($quoteId) {
    return ops_all("SELECT pc.*, b.legal_name partner_legal, b.display_name partner_disp
                    FROM partner_contracts pc LEFT JOIN business_partners b ON b.id=pc.partner_id
                    WHERE pc.quotation_id=? ORDER BY pc.id", [(int)$quoteId]) ?: [];
}
// The group companies eligible for an additional contract under this quote: the
// quote's client and its group tree that are clients and don't already hold a
// contract under this quotation.
function quote_group_contract_candidates($quoteId) {
    $q = ops_one("SELECT client_id FROM quotations WHERE id=?", [(int)$quoteId]);
    if (!$q || empty($q['client_id'])) return [];
    $group = partner_group_ids((int)$q['client_id']);
    if (!$group) return [];
    $have = array_map(fn($c) => (int)$c['partner_id'], contracts_for_quote($quoteId));
    $ids  = array_values(array_diff(array_map('intval', $group), $have));
    if (!$ids) return [];
    $in = implode(',', array_fill(0, count($ids), '?'));
    return ops_all("SELECT id, legal_name, display_name FROM business_partners
                    WHERE id IN ($in) AND is_client=1 AND " . partner_office_sql() . " ORDER BY display_name, legal_name", $ids) ?: [];
}
// Register an ADDITIONAL contract under a quote for a related group company. The
// primary contract must already be registered; the company must be in the client's
// group (deliberate — not any client). Mirrors the quote→contract lifecycle.
function crm_add_group_contract($quoteId, $partnerId, array $b = []) {
    $q = ops_one("SELECT * FROM quotations WHERE id=?", [(int)$quoteId]);
    if (!$q) return ['err' => 'That quotation no longer exists.'];
    if (strtoupper((string)($q['status'] ?? '')) !== 'ACCEPTED') return ['err' => 'Additional contracts are registered on a won quotation.'];
    if (empty($q['contract_id'])) return ['err' => 'Register the main contract first, then add group-company contracts under it.'];
    $partnerId = (int)$partnerId;
    if (!$partnerId) return ['err' => 'Pick the group company the contract is for.'];
    //  Visible group only: a contract cannot be registered against a group company
    //  belonging to another office, which would put that office's commercials on
    //  a record they cannot even open.
    $group = array_map('intval', function_exists('partner_group_ids_visible')
        ? partner_group_ids_visible((int)($q['client_id'] ?? 0))
        : partner_group_ids((int)($q['client_id'] ?? 0)));
    if (!in_array($partnerId, $group, true)) return ['err' => 'That company is not in this client’s group, or it belongs to another office. Link it as a subsidiary / related company on the client record first.'];
    $branchId = (int)($b['branch_id'] ?? 0) ?: (($q['office_id'] ?? null) ?: null);
    $no = trim((string)($b['contract_number'] ?? ''));
    if (function_exists('contract_numbers_external') && contract_numbers_external()) {
        if ($no === '') return ['err' => contract_number_external_msg()];
    } elseif (!empty($b['auto_contract']) || $no === '') $no = function_exists('gen_contract_number') ? gen_contract_number($branchId) : $no;
    if ($no === '') return ['err' => 'Enter the contract number, or tick auto-generate.'];
    // Point 1 — the same duplicate check the main registration uses, so a group
    // contract cannot slip a duplicate number in through the side door.
    $dup = function_exists('contract_duplicate_check')
        ? contract_duplicate_check($partnerId, $no, null, $b)
        : ['block' => '', 'warn' => []];
    if ($dup['block'] !== '') return ['err' => $dup['block']];
    $ex = ops_one("SELECT id FROM partner_contracts WHERE partner_id=? AND contract_number=?", [$partnerId, $no]);
    if ($ex) { $cid = (int)$ex['id']; }
    else {
        $me = user_name(current_user()); $meId = (int)(current_user()['id'] ?? 0);
        db()->prepare("INSERT INTO partner_contracts (partner_id,contract_number,title,value,start_date,end_date,notes,branch_id,quotation_id,open_status,requested_by,requested_by_id,requested_at,is_active) VALUES (?,?,?,?,?,?,?,?,?, 'PENDING', ?,?,?, 0)")
            ->execute([$partnerId, $no, (string)($q['subject'] ?? ''), (float)($b['value'] ?? 0), (string)($b['start_date'] ?? ''), (string)($b['end_date'] ?? ''),
                       'Group contract under quotation ' . $q['quote_no'] . ' — same rates', $branchId, (int)$quoteId, $me, $meId, date('c')]);
        $cid = (int)db()->lastInsertId();
        if (function_exists('contract_after_register')) contract_after_register($cid, (int)$quoteId);
    }
    if (function_exists('crm_log_change')) crm_log_change((int)$quoteId, 'Group contract ' . $no . ' registered for a related company under this quotation.');
    return ['ok' => true, 'contract_id' => $cid, 'contract_no' => $no, 'warn' => $dup['warn']];
}

// The group history shaped for JSON — what the quote form draws. The company
// name is blank when the row is the same customer, and named when it is a group
// company, so a reader sees at a glance which are the subsidiaries'.
function quote_history_json($cid, $excludeQuoteId = 0) {
    $cid = (int)$cid;
    $out = [];
    $rows = quotes_for_group($cid, $excludeQuoteId);
    //  G2 (owner, 12 Dec 2026): each earlier quotation carries its lines — service, unit, qty,
    //  rate, amount — read in ONE query for the whole list. The first QUOTE_HISTORY_LINES show
    //  in the box; the rest are counted ("+n more — open the quotation").
    $lines = [];
    if ($rows) {
        try {
            $ids = array_map(fn($h) => (int)$h['id'], $rows);
            $in = implode(',', array_fill(0, count($ids), '?'));
            $svc = function_exists('lk_options_or') ? lk_options_or('inspection_type', INSPECTION_TYPES) : [];
            $unitL = function_exists('lk_options_or') ? lk_options_or('charge_unit', CHARGE_UNITS) : [];
            foreach (ops_all("SELECT quote_id, line_no, service_type, description, qty, unit, rate, amount FROM quote_lines
                              WHERE quote_id IN ($in) ORDER BY quote_id, line_no, id", $ids) ?: [] as $l) {
                $lines[(int)$l['quote_id']][] = [
                    'svc'    => (string)($svc[$l['service_type']] ?? $l['service_type'] ?? ''),
                    'desc'   => (string)($l['description'] ?? ''),
                    'qty'    => rtrim(rtrim(number_format((float)$l['qty'], 2, '.', ''), '0'), '.'),
                    'unit'   => (string)($unitL[$l['unit']] ?? $l['unit'] ?? ''),
                    'rate'   => function_exists('fmoney') ? fmoney($l['rate']) : (string)$l['rate'],
                    'amount' => function_exists('fmoney') ? fmoney($l['amount']) : (string)$l['amount'],
                ];
            }
        } catch (Throwable $e) { $lines = []; }
    }
    foreach ($rows as $h) {
        $ls = $lines[(int)$h['id']] ?? [];
        $out[] = [
            'id'      => (int)$h['id'],
            'no'      => $h['quote_no'] . ((int)$h['rev'] ? ' r' . (int)$h['rev'] : ''),
            'subject' => (string)$h['subject'],
            'value'   => function_exists('fmoney') ? fmoney($h['total_amount']) : (string)$h['total_amount'],
            'status'  => (string)$h['status'],
            'when'    => function_exists('fdate') ? fdate(substr((string)$h['created_at'], 0, 10)) : substr((string)$h['created_at'], 0, 10),
            'company' => ((int)$h['client_id'] === $cid) ? '' : (string)($h['display_name'] ?: $h['legal_name']),
            'office'  => !empty($h['read_only']) ? (string)($h['office_name'] ?? '') : '',
            'lines'   => array_slice($ls, 0, QUOTE_HISTORY_LINES),
            'more'    => max(0, count($ls) - QUOTE_HISTORY_LINES),
        ];
    }
    return $out;
}
const QUOTE_HISTORY_LINES = 5;   // how many lines of an earlier quotation the box shows (display only)

// ---- Change log (§xxi) ------------------------------------------------------
// Every save appends to the same history the revisions use, so "what changed"
// and "the final copy" are answered from one place.
// ============================================================================
//  A NEW REVISION OF A QUOTATION — one piece of code for the "Revise" button and for
//  "Create quotation" on a costing when the person chooses to revise an existing
//  quotation (owner, 15 Nov 2026). The new revision is a DRAFT carrying every column,
//  site, line and billing milestone of the one it comes from; every other revision is
//  demoted; the source is snapshotted; and the history says who made it, when, and why.
//  Returns ['id' => new id, 'rev' => its number, 'lines' => source lines, 'locs' => source sites].
// ============================================================================
function crm_quote_make_revision(array $q, $summary) {
    $pdo = db();
    $base = (int)($q['parent_id'] ?: $q['id']);
    $newRev = (int)$q['rev'] + 1;
    // Snapshot the source first (fully-drained reads), then INSERT the new revision
    // BEFORE flipping the old ones — doing the same-table UPDATE first was observed
    // to corrupt the following wide INSERT under SQLite + the php built-in server.
    $srcRows = ops_all("SELECT * FROM quotations WHERE id=?", [$q['id']]);
    $src = $srcRows[0];
    $srcLines = crm_quote_lines($q['id']);
    $srcLocs  = crm_quote_locations($q['id']);
    $snap = ['header' => $q, 'lines' => $srcLines, 'locations' => $srcLocs];

    // A revision is the SAME quotation, priced again. So it carries every
    // column except the handful that identify this attempt and its progress.
    //
    // This list used to be written out by hand, and it silently lost whatever
    // was added to the table afterwards: the sites, the types of inspection,
    // the product category, the executing offices and the terms all vanished
    // the moment somebody revised. Working the other way round — everything
    // except what must be new — means a column added next year is carried
    // without anybody remembering to come back here.
    $skip = ['id',                                          // a new row
             'quote_no','rev','parent_id','is_current',     // identity of the revision
             'status','submitted_at','sent_at','accepted_date',
             'lost_reason','lost_reason_other',
             'rejected_by','rejected_at','reject_remarks',  // this attempt's history
             'locked','unlocked_until',
             // D-10 — a revision is reviewed afresh: it starts unticked and unwaived.
             'preorder_checklist','preorder_waiver','preorder_waived_by','preorder_waived_at',
             'created_by','created_at','updated_at'];
    $carryCols = array_values(array_diff(array_keys($src), $skip));
    $cols = array_merge(['quote_no','rev','parent_id','is_current','status','created_by','created_at','updated_at'], $carryCols);
    $vals = array_merge([$src['quote_no'], $newRev, $base, 1, 'DRAFT', user_name(current_user()), date('c'), date('c')],
        array_map(function ($c) use ($src) { return $src[$c]; }, $carryCols));
    $pdo->prepare("INSERT INTO quotations (" . implode(',', $cols) . ") VALUES ("
        . implode(',', array_fill(0, count($cols), '?')) . ")")->execute($vals);
    $nid = (int)$pdo->lastInsertId();

    // The sites. These were not copied at all, so every location typed into a
    // quotation disappeared on the first revision — the single most annoying
    // thing about revising, and the hardest to notice until the PDF is out.
    $locMap = [];   // old location id => new, so the lines keep pointing at the right site
    if ($srcLocs) {
        $lcCols = array_values(array_diff(array_keys($srcLocs[0]), ['id', 'quote_id']));
        $li = $pdo->prepare("INSERT INTO quote_locations (quote_id," . implode(',', $lcCols) . ") VALUES (?,"
            . implode(',', array_fill(0, count($lcCols), '?')) . ")");
        foreach ($srcLocs as $L) {
            $li->execute(array_merge([$nid], array_map(function ($c) use ($L) { return $L[$c]; }, $lcCols)));
            $locMap[(int)$L['id']] = (int)$pdo->lastInsertId();
        }
    }

    // The lines, with every column they have — the office, the site and the
    // activity code were being dropped as well.
    if ($srcLines) {
        $liCols = array_values(array_diff(array_keys($srcLines[0]), ['id', 'quote_id']));
        $lins = $pdo->prepare("INSERT INTO quote_lines (quote_id," . implode(',', $liCols) . ") VALUES (?,"
            . implode(',', array_fill(0, count($liCols), '?')) . ")");
        foreach ($srcLines as $l) {
            $row = [];
            foreach ($liCols as $c) {
                $v = $l[$c];
                // a line pointing at a site must point at the NEW copy of it
                if ($c === 'location_id' && $v !== null && isset($locMap[(int)$v])) $v = $locMap[(int)$v];
                $row[] = $v;
            }
            $lins->execute(array_merge([$nid], $row));
        }
    }

    // The billing schedule travels with the revision too.
    if (function_exists('ms_copy_quote')) ms_copy_quote((int)$q['id'], $nid);

    // Now demote every other revision of this quote.
    $pdo->prepare("UPDATE quotations SET is_current=0 WHERE quote_no=? AND id<>?")->execute([$q['quote_no'], $nid]);
    $pdo->prepare("INSERT INTO quote_revisions (quote_id,rev,changed_by,changed_at,summary,snapshot) VALUES (?,?,?,?,?,?)")
        ->execute([$base, $newRev, user_name(current_user()), date('c'), 'Revision ' . (int)$q['rev'] . ' as it stood before revision ' . $newRev . ' was made (kept to show what changed)', json_encode($snap)]);
    crm_log_change($nid, 'Revision ' . $newRev . ' created by ' . user_name(current_user()) . ' on ' . date('d M Y, H:i') . ' from rev ' . (int)$q['rev'] . ' — ' . $summary);
    return ['id' => $nid, 'rev' => $newRev, 'lines' => $srcLines, 'locs' => $srcLocs, 'locmap' => $locMap];
}
// ============================================================================
//  COPY AS A NEW QUOTATION (owner, 6 Dec 2026, decision I — "All as recommended"). Not a
//  revision: a quotation of its own — a new number, Rev 00, a Draft that goes through its own
//  approval — with every line, site and billing milestone of the one it is copied from, for the
//  same client or another one picked. Nothing of the original's progress travels (its enquiry,
//  lead, contract, order, approvals, sending, answer). (m) Its project costing is copied too, as a
//  new draft costing with its own number (pc_copy_costing). The original is not touched.
//  Returns ['id', 'quote_no', 'lines', 'locs', 'costing' => ['id','code']|null, 'costing_from' => code].
// ============================================================================
function crm_quote_make_copy(array $q, $clientId = null) {
    $pdo = db();
    $src = ops_all("SELECT * FROM quotations WHERE id=?", [(int)$q['id']])[0];
    $srcLines = crm_quote_lines($q['id']);
    $srcLocs  = crm_quote_locations($q['id']);
    $clientId = (int)$clientId ?: null;
    $other = $clientId && $clientId !== (int)($src['client_id'] ?? 0);
    //  Everything except what identifies the original, its progress, and what belongs to its own
    //  enquiry, lead, contract and order — the same "all columns but these" rule as a revision.
    $skip = ['id', 'quote_no', 'rev', 'parent_id', 'is_current',
             'status', 'submitted_at', 'sent_at', 'accepted_date', 'lost_reason', 'lost_reason_other',
             'rejected_by', 'rejected_at', 'reject_remarks', 'locked', 'unlocked_until',
             'preorder_checklist', 'preorder_waiver', 'preorder_waived_by', 'preorder_waived_at',
             'inquiry_id', 'lead_id', 'contract_id', 'contract_number', 'po_number', 'po_date', 'engagement_id', 'books_ref',
             'owner_id', 'created_by', 'created_at', 'updated_at'];
    //  Another client: their name, and none of the first client's contact or billing address.
    if ($other) $skip = array_merge($skip, ['client_id', 'client_name', 'contact_name', 'contact_email', 'contact_mobile', 'billing_address_id']);
    $carry = array_values(array_diff(array_keys($src), $skip));
    $no = crm_next_quote_no();
    $me = current_user();
    $cols = array_merge(['quote_no', 'rev', 'parent_id', 'is_current', 'status', 'owner_id', 'created_by', 'created_at', 'updated_at'], $carry);
    $vals = array_merge([$no, 0, null, 1, 'DRAFT', (int)($me['id'] ?? 0) ?: null, user_name($me), date('c'), date('c')],
        array_map(fn($c) => $src[$c], $carry));
    if ($other) { $cols[] = 'client_id'; $vals[] = $clientId; $cols[] = 'client_name'; $vals[] = crm_client_name($clientId); }
    $pdo->prepare("INSERT INTO quotations (" . implode(',', $cols) . ") VALUES (" . implode(',', array_fill(0, count($cols), '?')) . ")")->execute($vals);
    $nid = (int)$pdo->lastInsertId();
    $locMap = [];
    if ($srcLocs) {
        $lcCols = array_values(array_diff(array_keys($srcLocs[0]), ['id', 'quote_id']));
        $li = $pdo->prepare("INSERT INTO quote_locations (quote_id," . implode(',', $lcCols) . ") VALUES (?," . implode(',', array_fill(0, count($lcCols), '?')) . ")");
        foreach ($srcLocs as $L) { $li->execute(array_merge([$nid], array_map(fn($c) => $L[$c], $lcCols))); $locMap[(int)$L['id']] = (int)$pdo->lastInsertId(); }
    }
    if ($srcLines) {
        $liCols = array_values(array_diff(array_keys($srcLines[0]), ['id', 'quote_id']));
        $lins = $pdo->prepare("INSERT INTO quote_lines (quote_id," . implode(',', $liCols) . ") VALUES (?," . implode(',', array_fill(0, count($liCols), '?')) . ")");
        foreach ($srcLines as $l)
            $lins->execute(array_merge([$nid], array_map(fn($c) => ($c === 'location_id' && $l[$c] !== null && isset($locMap[(int)$l[$c]])) ? $locMap[(int)$l[$c]] : $l[$c], $liCols)));
    }
    if (function_exists('ms_copy_quote')) ms_copy_quote((int)$q['id'], $nid);
    crm_quote_recalc($nid);
    $from = quote_label($src);
    crm_log_created($nid, 'copied from ' . Tl('quote') . ' ' . $from . ($other ? ' (made for ' . crm_client_name($clientId) . ' instead of ' . ($src['client_name'] ?: 'its ' . Tl('client')) . ')' : '')
        . ' — ' . count($srcLines) . ' line(s) and ' . count($srcLocs) . ' site(s) copied');
    crm_log_change((int)$q['id'], 'Copied as a new ' . Tl('quote') . ' ' . $no . ' by ' . user_name($me) . ' on ' . date('d M Y, H:i') . ' — this one is unchanged.');
    //  (m) its costing too, as a new draft costing — only for someone who may already prepare
    //  costings (pc_can_edit): nobody gains a right through the copy.
    $pcSrc = crm_quote_costing($src);
    $pcNew = ($pcSrc && function_exists('pc_copy_costing') && function_exists('pc_can_edit') && pc_can_edit())
           ? pc_copy_costing($pcSrc, $nid, true, $other ? ['client_id' => $clientId] : []) : null;
    if ($pcNew) crm_log_change($nid, 'Costing ' . $pcNew['code'] . ' made for this ' . Tl('quote') . ' from ' . $pcSrc['code'] . ' — a new draft, to be changed and approved.');
    return ['id' => $nid, 'quote_no' => $no, 'lines' => $srcLines, 'locs' => $srcLocs, 'costing' => $pcNew,
            'costing_from' => $pcSrc['code'] ?? '', 'other_client' => $other];
}
function crm_log_change($qid, $summary, $detail = null) {
    $q = crm_quote_get((int)$qid); if (!$q) return;
    $base = (int)($q['parent_id'] ?: $q['id']);
    $snap = $detail ?? ['header' => $q, 'lines' => crm_quote_lines($q['id']), 'locations' => crm_quote_locations($q['id'])];
    try {
        db()->prepare("INSERT INTO quote_revisions (quote_id,rev,changed_by,changed_at,summary,snapshot) VALUES (?,?,?,?,?,?)")
            ->execute([$base, (int)$q['rev'], user_name(current_user()), date('c'), $summary, json_encode($snap)]);
    } catch (Throwable $e) {}
    //  Every change a quotation records is also the moment its enquiry may have moved on.
    if (!empty($q['inquiry_id'])) crm_inquiry_sync((int)$q['inquiry_id']);
}
//  WHO CREATED IT (owner, 15 Nov 2026: "history tab must have detail on who created the quote").
//  The first line of every quotation's history: who, when, and what it was made from.
function crm_log_created($qid, $from) {
    crm_log_change((int)$qid, 'Created by ' . user_name(current_user()) . ' on ' . date('d M Y, H:i') . ' — ' . $from . '.');
}

// ---------------------------------------------------------------------------
//  THE ENQUIRY FOLLOWS ITS QUOTATION (owner, 13 Nov 2026: "Why inquiries does not
//  have any pipeline or anything either like won or lost?" — answered "Automatic
//  Won/Lost" and "Only 'Dropped', with a reason"). Nobody sets Quoted, Won or Lost
//  by hand: they are read from the enquiry's current quotations.
// ---------------------------------------------------------------------------
function crm_inquiry_outcome($inqId) {
    $sts = array_column(ops_all("SELECT status FROM quotations WHERE inquiry_id=? AND COALESCE(is_current,1)=1", [(int)$inqId]) ?: [], 'status');
    if (!$sts) return null;                                         // no quotation: Open, or Dropped by hand
    if (in_array('ACCEPTED', $sts, true)) return 'WON';
    foreach ($sts as $st) if (!in_array($st, ['LOST', 'EXPIRED', 'SUPERSEDED', 'CANCELLED'], true)) return 'QUOTED';
    return 'LOST';                                                  // every quotation lost or expired
}
function crm_inquiry_sync($inqId) {
    try {
        $row = ops_one("SELECT id, inquiry_no, status FROM crm_inquiries WHERE id=?", [(int)$inqId]);
        if (!$row) return '';
        $want = crm_inquiry_outcome((int)$inqId);
        $was = (string)$row['status'];
        if ($want === null) $want = in_array($was, ['QUOTED', 'WON', 'LOST'], true) ? 'OPEN' : ($was ?: 'OPEN');   // its quotation went away
        if ($want === $was) return $was;
        db()->prepare("UPDATE crm_inquiries SET status=? WHERE id=?")->execute([$want, (int)$inqId]);
        if (function_exists('act_log')) act_log('INQUIRY', (int)$inqId, 'SYSTEM',
            ($row['inquiry_no'] ?? 'Enquiry') . ' is now ' . strtolower(crm_inquiry_status_label($want)) . ' — it follows its ' . Tl('quote'), ['auto' => 1]);
        return $want;
    } catch (Throwable $e) { return ''; }
}
//  Bring every enquiry with a quotation up to date — for anything recorded before this
//  existed, or by a path that does not write a quotation's history. Idempotent.
function crm_inquiries_sync_all() {
    try {
        $ids = array_column(ops_all("SELECT DISTINCT i.id FROM crm_inquiries i
            WHERE i.status IN ('QUOTED','WON','LOST') OR EXISTS (SELECT 1 FROM quotations q WHERE q.inquiry_id=i.id)") ?: [], 'id');
        foreach ($ids as $id) crm_inquiry_sync((int)$id);
    } catch (Throwable $e) {}
}
//  A company may have renamed the statuses (Admin → lists); new ones still have a name.
function crm_inquiry_status_opts() {
    return (function_exists('lk_options_or') ? (lk_options_or('inquiry_status', INQUIRY_STATUS) ?: []) : []) + INQUIRY_STATUS;
}
function crm_inquiry_status_label($k) { return crm_inquiry_status_opts()[$k] ?? (string)$k; }
// Field-by-field difference between two snapshots, in plain English.
function crm_diff_snapshots($oldSnap, $newSnap) {
    $o = is_array($oldSnap) ? ($oldSnap['header'] ?? []) : [];
    $n = is_array($newSnap) ? ($newSnap['header'] ?? []) : [];
    $skip = ['updated_at' => 1, 'created_at' => 1, 'id' => 1, 'subtotal' => 1, 'gst_amount' => 1];
    $out = [];
    foreach ($n as $k => $v) {
        if (isset($skip[$k])) continue;
        $ov = $o[$k] ?? null;
        if ((string)$ov === (string)$v) continue;
        $out[] = ['field' => $k, 'from' => (string)$ov, 'to' => (string)$v];
    }
    return $out;
}

// ---- Locking a closed quote (§xix) -----------------------------------------
// Accepted or lost quotes are read-only. The Super Admin can grant a time-boxed
// unlock, and only in answer to a request raised in the system.
//  Does any of this quotation's printed text use letters the PDF's built-in font
//  cannot draw (Gujarati, Hindi, emoji …)? Then they would print as "?" (test book
//  SALB-012); the quotation screen says so and points to the Word document, which keeps them.
function crm_quote_pdf_unprintable(array $q, array $lines = []) {
    $txt = [(string)($q['client_name'] ?? ''), (string)($q['subject'] ?? ''), (string)($q['contact_name'] ?? ''), (string)($q['terms_conditions'] ?? ''), (string)($q['site_location'] ?? '')];
    if (!empty($q['client_id'])) { $p = ops_one("SELECT display_name, legal_name FROM business_partners WHERE id=?", [(int)$q['client_id']]); if ($p) { $txt[] = (string)$p['display_name']; $txt[] = (string)$p['legal_name']; } }
    foreach ($lines as $l) $txt[] = (string)($l['description'] ?? '');
    foreach ($txt as $s) {
        if ($s === '' || !preg_match('/[^\x00-\x7F]/', $s)) continue;
        if (function_exists('iconv') && @iconv('UTF-8', 'Windows-1252', str_replace('₹', '', $s)) === false) return true;
    }
    return false;
}
//  A quotation's value BEFORE GST — what a contract registered from it is worth (owner, 20 Nov
//  2026, Sales pack A2). The subtotal; for an older record that kept only a total, total − GST.
function crm_quote_value_before_gst(array $q) {
    $sub = (float)($q['subtotal'] ?? 0);
    if ($sub > 0) return round($sub, 2);
    return round(max(0, (float)($q['total_amount'] ?? 0) - (float)($q['gst_amount'] ?? 0)), 2);
}
//  '' or a real calendar date in YYYY-MM-DD (29 Feb 2026 and 31/02/2026 are not).
function crm_real_date($d) {
    $d = trim((string)$d);
    return $d === '' || (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]));
}
function quote_is_locked($q) {
    if (!$q) return false;
    $status = (string)($q['status'] ?? '');
    // Out of the building. Whatever the customer is holding in their inbox is
    // what this quotation says, and no amount of seniority makes editing it
    // afterwards honest. Not even the Master Admin — the way back is a revision,
    // which is a new attempt with its own number and its own approval.
    if ($status === 'SENT' || trim((string)($q['sent_at'] ?? '')) !== '') return true;
    if (is_master()) return false;
    $closed = in_array($status, ['ACCEPTED', 'LOST'], true);
    if (!$closed) return false;
    $until = $q['unlocked_until'] ?? '';
    if ($until !== '' && strtotime($until) > time()) return false;   // an unlock is live
    return true;
}
// Why it is locked, in the words the person needs.
function quote_lock_reason($q) {
    if (!quote_is_locked($q)) return '';
    if (($q['status'] ?? '') === 'SENT' || trim((string)($q['sent_at'] ?? '')) !== '')
        return 'This ' . Tl('quote') . ' has gone to the ' . Tl('client')
             . (trim((string)($q['sent_at'] ?? '')) !== '' ? ' on ' . fdate(substr((string)$q['sent_at'], 0, 10)) : '')
             . ', so nothing on it can be changed. To change the price or the scope, raise a revision: '
             . 'it takes a new revision number, goes through approval again, and is sent again.';
    return 'This ' . Tl('quote') . ' is closed (' . ($q['status'] ?? '') . ') and is locked. '
         . 'Raise a re-edit request — only the Super Admin can grant it.';
}

// ---- Validity / expiry (§14) ----------------------------------------------
// A sent quotation carries a validity (default 30 days). Past it, the price it
// named is no longer a live offer — yet nothing in the app ever noticed: the
// EXPIRED status the lifecycle defines was never reached, and a quote sat in
// SENT for ever. This is read-only and NEVER blocks: an expired quote can still
// be accepted (recorded as accepted-after-expiry) or revised. It only tells the
// truth about whether the clock has run out.
function quote_validity($q) {
    $out = ['expires_on' => null, 'days_left' => null, 'expired' => false];
    if (!$q) return $out;
    $status = (string)($q['status'] ?? '');
    // Only a quotation that actually went to the client (SENT, or already stamped
    // EXPIRED) has a validity clock. A draft/pending one promised nothing; a
    // closed one (accepted / lost / rejected) is already resolved.
    if (!in_array($status, ['SENT', 'EXPIRED'], true)) return $out;
    $days = (int)($q['validity_days'] ?? 0);
    if ($days <= 0) return $out;                              // open-ended by intent
    $base = trim((string)($q['sent_at'] ?? ''));
    if ($base === '') return $out;                           // no clock to run
    $expiresOn = date('Y-m-d', strtotime(substr($base, 0, 10) . ' +' . $days . ' days'));
    $today = date('Y-m-d');
    $out['expires_on'] = $expiresOn;
    $out['days_left']  = (int)floor((strtotime($expiresOn) - strtotime($today)) / 86400);
    $out['expired']    = ($status === 'EXPIRED') || ($today > $expiresOn);
    return $out;
}

// Module 34 — a canonical count of current quotations that lapsed without a
// decision (the EXPIRED status the sweep below stamps), so a dashboard can surface
// them. Scoped to is_current so superseded revisions are not double-counted.
function quotes_expired_count() {
    try {
        // Branch-scoped, like every other quotation query: this feeds an attention
        // tile on the Command Centre, and a branch manager acting on a number that
        // counts other branches' lapsed quotations is chasing somebody else's work.
        // quotations.office_id is the same column the quotation register scopes on.
        [$w, $a] = function_exists('scope_office_clause') ? scope_office_clause('office_id') : ['1=1', []];
        return (int)ops_val("SELECT COUNT(*) FROM quotations WHERE status='EXPIRED' AND COALESCE(is_current,1)=1 AND $w", $a);
    } catch (Throwable $e) { return 0; }
}

// The daily sweep that turns "past validity" into the EXPIRED status the
// lifecycle already knows (§14). Same shape as equipment_run_cal_reminders():
// safe to run repeatedly (a no-op once stamped), touches only OPEN, sent, current
// quotes truly past validity, and never one that became a contract.
function crm_expire_quotes($today = null) {
    $today = $today ?: date('Y-m-d');
    $pdo = db(); $n = 0;
    $rows = ops_all("SELECT * FROM quotations WHERE status='SENT' AND is_current=1
                     AND validity_days > 0 AND COALESCE(sent_at,'') <> ''") ?: [];
    foreach ($rows as $q) {
        if (!empty($q['contract_id'])) continue;             // a quote that became a contract is not "expired"
        $v = quote_validity($q);
        if (!$v['expired']) continue;
        $pdo->prepare("UPDATE quotations SET status='EXPIRED', updated_at=? WHERE id=? AND status='SENT'")
            ->execute([date('c'), $q['id']]);
        if (function_exists('crm_log_change'))
            crm_log_change($q['id'], 'Expired — validity lapsed on ' . fdate($v['expires_on'])
                . ' (no reply within ' . (int)$q['validity_days'] . ' days). Raise a revision to re-issue.');
        $n++;
    }
    return $n;
}

// ---- Approval segregation (§ multi-level chain must not be skippable) -------
// Does this quotation's amount / business unit match a live approval rule? If so
// a multi-level chain is REQUIRED, and the one-click "set approved" short-cut
// must route through it rather than skip it. Mirrors crm_build_approvals().
function crm_quote_needs_chain($q) {
    return crm_quote_needs_approval($q) && (bool) crm_quote_rule_steps($q);
}

// ---- The owner's rules for quotations (20 Oct 2026, Sales audit D-02…D-08) --
//
// Approval is whatever the company's own approval rules say — set up once, and
// changed when the company grows. The code below never invents an approval the
// rules did not ask for, and never lets one be skipped that they did.

// D-04 — a rule's value band is measured BEFORE tax: the quotation's subtotal,
// after any discount line. Tax is not margin, and a change of GST rate must
// never move a quotation into a different approver's hands.
function crm_quote_band_value($q) {
    return (float)($q['subtotal'] ?? 0);
}

// D-03 — what the company said to do with a value no approval rule covers.
// The owner's answer (20 Oct 2026): "as you recommend" — the approvers of the
// highest level, so the quotations no level was written for get the most senior
// eyes rather than anyone's. A company with no levels at all has no highest
// level, and then anyone who may approve quotations approves it.
const QUOTE_UNMATCHED_POLICIES = [
    'top'  => 'It goes to the approvers of your highest level (recommended)',
    'any'  => 'Anyone who may approve quotations approves it',
    'none' => 'No approval is needed — it can be sent straight away',
];
function crm_quote_unmatched_policy() {
    $p = (string) setting_get('quote_unmatched_approval', 'top');
    return isset(QUOTE_UNMATCHED_POLICIES[$p]) ? $p : 'top';
}

// Does this approval level apply to ONE business unit only? The form has always
// posted 'SBU' while the save and this check compared against 'Business Unit'
// (a wording change applied to code), so every "a specific business unit"
// level was stored as "any" and applied to every quotation. 'SBU' is the stored
// value; the other spellings are read so a row written either way still counts.
function crm_rule_is_unit($r) {
    $mt = strtoupper(trim((string) ($r['match_type'] ?? '')));
    return in_array($mt, ['SBU', 'BUSINESS UNIT', 'BUSINESS U'], true) && trim((string) ($r['sbu'] ?? '')) !== '';
}

// The business units a quotation is for: its primary unit and the unit of each
// of its lines. Owner, 12 Nov 2026 — "I have added Level 4 … with only
// industrial business unit that goes to the Business Unit Head, but when I
// prepared quotation above 1.0 lacs under the Industrial Business Head, instead
// of going to business head it went to branch manager." The quotation's primary
// unit was left blank and Industrial was chosen on its lines; the levels looked
// at the primary unit only, so the Industrial level never applied.
//  The lead a quotation was made from, as a trail step back to it — or null
//  when it was not made from a lead, the lead is gone, or this person cannot
//  open leads. Used by the quotation page so Back returns to the lead.
//  The deal a quotation was made from — for the trail and Back. Only when the viewer
//  can open deals; a quotation made from a lead keeps its lead (above).
//  May this visitor open a lead or a deal page at all? Both belong to the Leads &
//  pipeline module — the same right the page's own door checks (ops_module_gate).
//  It decides nothing new: it only stops a link being drawn that would be refused.
function crm_sales_record_openable() {
    return function_exists('can') && can('mod.leads.view');
}
function crm_quote_deal_link(array $q) {
    if (!empty($q['lead_id'])) return null;
    if (function_exists('ops_module_gate') && !ops_module_gate('opportunities', true)) return null;
    //  Only for somebody who can open the deal. Accounts open a won quotation to
    //  register its contract but may not open deals — offered the link, they landed
    //  on a refusal (found walking as Finance, 13 Nov 2026). Their quotation keeps its
    //  usual place under the quotation register.
    if (!crm_sales_record_openable()) return null;
    try {
        $base = (int)(($q['parent_id'] ?? 0) ?: $q['id']);
        $o = ops_one("SELECT o.id, o.ref, o.name, o.office_id FROM opportunity_quotes oq JOIN opportunities o ON o.id=oq.opportunity_id
                      WHERE oq.quotation_id IN (?,?) ORDER BY oq.id DESC LIMIT 1", [(int)$q['id'], $base]);
    } catch (Throwable $e) { return null; }
    if (!$o) return null;
    if (function_exists('scope_office_allows') && !scope_office_allows($o['office_id'])) return null;
    return ['label' => trim((string)$o['ref'] . ((string)$o['name'] !== '' ? ' · ' . $o['name'] : '')), 'url' => '/opportunity?id=' . (int)$o['id']];
}

//  WHO DOES THE NEXT STEP, BY NAME (bounce list 1.1 and 1.3, 13 Nov 2026). An approved
//  quotation told a Marketing Executive "Next: send it to the client" with no Send button
//  — they may not send — and never said who does. A won one told the salesperson "Next:
//  register the contract number", which is Accounts' job. This names the people who hold
//  the right, the quotation's own branch first; nobody gains anything by being named.
function crm_people_who_can($perm, $q = null, $limit = 3) {
    $out = [];
    try {
        $office = !empty($q['office_id']) ? (int)$q['office_id'] : null; $sbu = (string)($q['sbu'] ?? '');
        $near = []; $far = [];
        foreach (ops_all("SELECT * FROM users WHERE is_active=1 AND COALESCE(is_superuser,0)=0 AND role<>'MASTER_ADMIN' ORDER BY first_name, username") ?: [] as $u) {
            $perms = function_exists('user_effective_perms') ? user_effective_perms($u) : [];
            if (!in_array($perm, $perms, true)) continue;
            $u['_admin'] = in_array('settings.manage', $perms, true) ? 1 : 0;
            $covers = !function_exists('user_scope_covers') || user_scope_covers($u, $office, $sbu);
            if ($covers) $near[] = $u; else $far[] = $u;
        }
        $out = $near ?: $far;                                   // people who cover this branch; else anyone who holds the right
        //  The people whose job it is come first. An administrator can do nearly
        //  everything, so naming them first sends a salesperson to the wrong desk.
        usort($out, fn($a, $b) => $a['_admin'] <=> $b['_admin']);
    } catch (Throwable $e) { return ''; }
    if (!$out) return '';
    $names = array_map('user_name', array_slice($out, 0, $limit));
    $last = array_pop($names);
    return ($names ? implode(', ', $names) . ' or ' : '') . $last . (count($out) > $limit ? ' (or ' . (count($out) - $limit) . ' more)' : '');
}

function crm_quote_lead_link(array $q) {
    $lid = (int) ($q['lead_id'] ?? 0);
    if (!$lid || !function_exists('lead_row')) return null;
    if (function_exists('ops_module_gate') && !ops_module_gate('leads', true)) return null;
    if (!crm_sales_record_openable()) return null;      // no link to a page that would refuse them
    $l = ops_one("SELECT id, ref, company_name FROM leads WHERE id=?", [$lid]);
    if (!$l) return null;
    $label = trim((string) $l['ref'] . ((string) $l['company_name'] !== '' ? ' · ' . $l['company_name'] : ''));
    return ['label' => $label, 'url' => '/lead?id=' . (int) $l['id']];
}

function crm_quote_units($q) {
    $u = [];
    if (trim((string)($q['sbu'] ?? '')) !== '') $u[] = (string)$q['sbu'];
    if (!empty($q['id']) && array_key_exists('quote_no', $q))
        foreach (ops_all("SELECT DISTINCT sbu FROM quote_lines WHERE quote_id=? AND COALESCE(sbu,'')<>''", [(int)$q['id']]) ?: [] as $l) $u[] = (string)$l['sbu'];
    return array_values(array_unique($u));
}
// The active levels that speak for this quotation: the company-wide ones, and
// those of every business unit it is for.
function crm_quote_applicable_rules($q) {
    $units = crm_quote_units($q);
    $out = [];
    foreach (ops_all("SELECT * FROM quote_approval_rules WHERE active=1 ORDER BY level, min_amount, id") ?: [] as $r) {
        if (crm_rule_is_unit($r) && !in_array((string)$r['sbu'], $units, true)) continue;
        $out[] = $r;
    }
    return $out;
}
// A quotation saved with no primary business unit takes the unit of its
// biggest line, so the right unit's head is asked and its reports count it.
function crm_quote_fill_unit_from_lines($qid) {
    $q = ops_one("SELECT id, sbu FROM quotations WHERE id=?", [(int)$qid]);
    if (!$q || trim((string)$q['sbu']) !== '') return '';
    $l = ops_one("SELECT sbu FROM quote_lines WHERE quote_id=? AND COALESCE(sbu,'')<>'' ORDER BY amount DESC, line_no LIMIT 1", [(int)$qid]);
    if (!$l) return '';
    db()->prepare("UPDATE quotations SET sbu=? WHERE id=?")->execute([(string)$l['sbu'], (int)$qid]);
    $lbl = lk_options_or('sbu', OPS_SBUS)[$l['sbu']] ?? $l['sbu'];
    if (function_exists('crm_log_change')) crm_log_change((int)$qid, ucfirst(Tl('sbu')) . ' set to ' . $lbl . ' from its line items (none was chosen)');
    return (string)$l['sbu'];
}
// Does this level's range hold the value? A range includes its "up to"; where
// the next level starts exactly there, the shared value belongs to the lower
// level only — so a ₹5,00,000 quote is not in both "0 to 5,00,000" and
// "5,00,000 to 25,00,000".
function crm_rule_covers(array $r, $amt, array $applicable) {
    $min = (float)$r['min_amount']; $max = (float)$r['max_amount'];
    if ($amt < $min || ($max > 0 && $amt > $max)) return false;
    if ($amt == $min && $min > 0)
        foreach ($applicable as $o)
            if ((int)$o['id'] !== (int)$r['id'] && (float)$o['max_amount'] == $min) return false;
    return true;
}
// The levels whose range this quotation's before-tax value falls in.
function crm_quote_matching_rules($q) {
    $amt = crm_quote_band_value($q);
    $app = crm_quote_applicable_rules($q);
    return array_values(array_filter($app, fn($r) => crm_rule_covers($r, $amt, $app)));
}

// THE ESCALATING CHAIN — the owner's decision, 24 Oct 2026 (test book SAL-003):
// a quotation goes UP the levels. It is approved by the level its value falls
// in AND by every level below it, in order: with Branch Manager to ₹5,00,000,
// Marketing Manager to ₹25,00,000 and Business Director above, a ₹30,00,000
// quotation is signed Branch Manager → Marketing Manager → Business Director,
// and a ₹2,00,000 one by the Branch Manager alone. (Levels may not overlap —
// crm_approval_band_problem() refuses that at the save.)
//
// When no level holds the value and the company chose "the highest level"
// (crm_quote_unmatched_policy()), the highest level's approvers sign, with
// every level below it that the value has passed. Empty means no rule speaks
// for it — then crm_quote_unmatched_policy() decides.
function crm_quote_rule_steps($q) {
    $amt  = crm_quote_band_value($q);
    $app  = crm_quote_applicable_rules($q);
    $tops = array_values(array_filter($app, fn($r) => crm_rule_covers($r, $amt, $app)));
    if (!$tops) {
        if (crm_quote_unmatched_policy() !== 'top') return [];
        $top = (int) ops_val("SELECT MAX(level) FROM quote_approval_rules WHERE active=1");
        $tops = $top ? (ops_all("SELECT * FROM quote_approval_rules WHERE active=1 AND level=? ORDER BY id", [$top]) ?: []) : [];
        if (!$tops) return [];
    }
    $ceiling = max(array_map(fn($r) => (int)$r['level'], $tops));
    $steps = [];
    foreach ($tops as $r) $steps[(int)$r['id']] = $r;
    foreach ($app as $r)                                    // the rungs below, that the value has passed
        if ((int)$r['level'] < $ceiling && (float)$r['min_amount'] <= $amt) $steps[(int)$r['id']] = $r;
    uasort($steps, fn($a, $b) => [(int)$a['level'], (float)$a['min_amount'], (int)$a['id']] <=> [(int)$b['level'], (float)$b['min_amount'], (int)$b['id']]);
    return array_values($steps);
}

// '' when this level can be saved, else the sentence that says why not. Two
// levels of the SAME scope (both company-wide, or both for the same business
// unit) may not overlap, and a higher range needs a higher level number —
// otherwise "up the chain" has no meaning (owner, test book SAL-003: "0 to
// 50,000 then 30,000 to 1,00,000 — it accepts. No refusal"). A level for ONE
// business unit may sit over company-wide levels: it adds a signatory for
// that unit (test book SAL-005, "Industrial only: Business Unit Head").
function crm_approval_band_problem(array $cand, $excludeId = 0) {
    if (empty($cand['active'])) return '';                  // a level not in use cannot clash
    $money = fn($n) => function_exists('fmoney') ? fmoney($n) : nf((float)$n);
    $range = fn($r) => (float)$r['max_amount'] > 0 ? $money($r['min_amount']) . ' to ' . $money($r['max_amount']) : $money($r['min_amount']) . ' upward';
    $inf = fn($r) => (float)$r['max_amount'] > 0 ? (float)$r['max_amount'] : INF;
    $cUnit = crm_rule_is_unit($cand);
    foreach (ops_all("SELECT * FROM quote_approval_rules WHERE active=1 AND id<>? ORDER BY level, min_amount", [(int)$excludeId]) ?: [] as $o) {
        $oUnit = crm_rule_is_unit($o);
        if ($cUnit !== $oUnit) continue;                                                  // a unit's own level adds a signatory
        if ($cUnit && (string)$o['sbu'] !== (string)$cand['sbu']) continue;               // two different units never meet
        $where = $cUnit ? ' for the same business unit' : '';
        if ((float)$cand['min_amount'] < $inf($o) && (float)$o['min_amount'] < $inf($cand))
            return 'Level ' . (int)$o['level'] . ' already covers ' . $range($o) . $where . '. Levels may not overlap — a quotation moves up through them in order. '
                 . ((float)$o['max_amount'] > 0 && (float)$cand['min_amount'] >= (float)$o['min_amount'] ? 'Start this level at ' . $money($o['max_amount']) . ', or change level ' . (int)$o['level'] . ' first.' : 'Change the values so the ranges follow one another.');
        $higher = (float)$cand['min_amount'] > (float)$o['min_amount'];
        if ($higher ? (int)$cand['level'] <= (int)$o['level'] : (int)$cand['level'] >= (int)$o['level'])
            return 'A higher value needs a higher level number: level ' . (int)$o['level'] . ' covers ' . $range($o) . $where
                 . ', so this range must be level ' . ($higher ? ((int)$o['level'] + 1) . ' or above' : ((int)$o['level'] - 1) . ' or below') . '.';
    }
    return '';
}

// D-02 — does this quotation need approving before it goes to the customer?
// Only when a rule speaks for it, or the company asked for approval anyway.
//
// The owner, 21 Oct 2026:
//  - "If there is no approval chain then top management is not required to
//    review or approve quotation." A company with no approval levels at all
//    needs no approval — it used to wait for "anyone who may approve".
//  - "Yes skip the second approval." A quotation made from an approved
//    project costing, at the costing's prices, was approved with the costing
//    by the same levels; it is not approved a second time. A changed price
//    (allowed to its creator, with a note — D-11 A) is approved again.
function crm_quote_has_levels() {
    return (int) ops_val("SELECT COUNT(*) FROM quote_approval_rules WHERE active=1") > 0;
}
function crm_quote_from_approved_costing($q) {
    if (empty($q['id']) || !function_exists('pc_rollup')) return false;
    $pc = crm_quote_costing($q);
    if (!$pc || (string)$pc['status'] !== 'APPROVED') return false;
    $roll = pc_rollup((int)$pc['id']);
    return $roll && $roll['lines'] && crm_saved_price_rows((int)$q['id']) === crm_costing_price_rows($roll);
}
function crm_quote_needs_approval($q) {
    if (!crm_quote_has_levels()) return false;
    if (crm_quote_from_approved_costing($q)) return false;
    return crm_quote_rule_steps($q) || crm_quote_unmatched_policy() !== 'none';
}
// ---- Draft copies and the editable Word copy (Q-05, owner 24 Nov 2026: "Yes as per
// recommendation") ---------------------------------------------------------------
// A quotation that has not cleared its approval can still be downloaded — managers
// read drafts — but its PDF carries a large "DRAFT — NOT FOR CLIENT" across every
// page, and the editable Word copy (which could be retyped into anything) is held
// back until it has cleared, and then only for the people who send quotations
// (crm.quote.send — the existing send right; nothing new). Every download is
// written to the quotation's History. The approval rules themselves are untouched.
const QUOTE_DRAFT_MARK = 'DRAFT — NOT FOR CLIENT';
// Has it cleared — may this copy go to the client? Approved, sent or accepted; lost
// or expired after it had cleared; or a draft that the company's approval rules let
// go out with no approval (the same test the Send button uses).
function crm_quote_doc_cleared($q) {
    if (!$q) return false;
    $st = (string)($q['status'] ?? '');
    if (in_array($st, ['APPROVED', 'SENT', 'ACCEPTED'], true)) return true;
    if (trim((string)($q['sent_at'] ?? '')) !== '') return true;
    if (in_array($st, ['DRAFT', 'REJECTED'], true)) return !crm_quote_needs_approval($q);
    if (in_array($st, ['LOST', 'EXPIRED'], true)) return crm_quote_chain_satisfied((int)($q['id'] ?? 0));
    return false;                                             // PENDING_APPROVAL
}
// An earlier revision that a later one has replaced (owner, 26 Nov 2026). Its copies say so
// on every page — "SUPERSEDED — see Rev 01" — so an old approved PDF is never mistaken for
// the offer that stands; its Word copy and sending are refused.
function crm_quote_superseded($q) {
    //  An older row with no flag at all counts as current, as everywhere else (COALESCE(is_current,1)).
    return $q && isset($q['is_current']) && $q['is_current'] !== '' && (int)$q['is_current'] === 0;
}
// The revision that replaced it (its number), or null when none is found.
function crm_quote_current_rev($q) {
    if (!$q || empty($q['quote_no'])) return null;
    $r = ops_val("SELECT rev FROM quotations WHERE quote_no=? AND is_current=1 ORDER BY id DESC LIMIT 1", [(string)$q['quote_no']]);
    return ($r === false || $r === null) ? null : (int)$r;
}
function crm_quote_superseded_mark($q) {
    $cur = crm_quote_current_rev($q);
    return 'SUPERSEDED' . ($cur !== null ? ' — see Rev ' . sprintf('%02d', $cur) : '');
}
// Why an earlier revision cannot go out, in words.
function crm_quote_superseded_words($q) {
    $cur = crm_quote_current_rev($q);
    return 'This is an earlier revision (Rev ' . sprintf('%02d', (int)($q['rev'] ?? 0)) . ')'
        . ($cur !== null ? ' — Rev ' . sprintf('%02d', $cur) . ' has replaced it' : ' — a later revision has replaced it')
        . '. Open the current revision to download its Word copy or send it.';
}
// The editable Word copy: only once cleared, and only for those who send quotations.
function crm_quote_word_allowed($q) {
    return !crm_quote_superseded($q) && crm_quote_doc_cleared($q) && (can('crm.quote.send') || is_master());
}
// Why the Word copy is not offered to this person, in words ('' when it is).
function crm_quote_word_problem($q) {
    if (crm_quote_superseded($q)) return crm_quote_superseded_words($q);
    if (!crm_quote_doc_cleared($q)) return 'The editable Word copy is ready once this ' . Tl('quote') . ' is approved. Until then, download the PDF — it is marked "' . QUOTE_DRAFT_MARK . '".';
    if (!(can('crm.quote.send') || is_master())) return 'The editable Word copy is for the people who send ' . Tlp('quote') . '. Download the PDF instead.';
    return '';
}
// One line in the quotation's History for every download: who, when, which format,
// draft or approved copy.
function crm_quote_log_download($q, $format) {
    $cleared = crm_quote_doc_cleared($q);
    $who = user_name(current_user());
    $line = $format . ' downloaded by ' . $who . ' — ' . (crm_quote_superseded($q) ? 'earlier revision, marked "' . crm_quote_superseded_mark($q) . '"'
        : ($cleared ? 'approved copy' : 'draft copy, marked "' . QUOTE_DRAFT_MARK . '"')) . '.';
    crm_log_change((int)$q['id'], $line);
    if (function_exists('act_log')) act_log('QUOTE', (int)$q['id'], 'SYSTEM', quote_label($q) . ' — ' . $line);
}
// Why a quotation needs no approval — said on the quotation and in its history.
function crm_quote_no_approval_reason($q) {
    if (!crm_quote_has_levels()) return 'your company has no approval levels';
    if (crm_quote_from_approved_costing($q)) return 'it is at the prices of its approved project costing, which the approval levels already signed';
    return 'no approval rule covers its value, and your approval setup says none is needed';
}

// Owner, 21 Oct 2026: "setting in sales setup wherein simultaneous approval
// are required." 'order' (default, D-05): level 1 first, then level 2 …;
// 'together': every level is asked at once and the quotation (or costing) is
// approved when all have signed.
function crm_approval_mode() {
    return (string) setting_get('quote_approval_mode', 'order') === 'together' ? 'together' : 'order';
}

//  TOP MANAGEMENT SIGNS LAST (owner, 14 Nov 2026: "the business director in any case shall approve
//  the quote at last only after approval of all the other reporting directly or indirectly to him …
//  top management or top approver shall approve the quote at last only whatever the level setup is").
//
//  One rule for every approval chain built from the quotation levels — quotations and project
//  costings — given the chain's steps and who holds each:
//   1. The LAST group is the level(s) held by top management (a Business Director — APPR_TOP_ROLES),
//      wherever the setup put them; with no top management in the chain, the highest level.
//   2. Every other level signs first: in order (level 1, then 2 …) or all at the same time, as Set up
//      Sales says. The last group opens only when all of them have signed.
//   3. At the same time, nobody signs before the people who report to them, directly or indirectly,
//      and who are also in this chain (reporting line on People). Should that ever leave nobody able
//      to sign (a crossed setup), everyone in the group may sign — a chain must never stall.
//  Returns the waiting levels that may sign now. $peopleOf(step) → the users who hold that step.
const APPR_TOP_ROLES = ['BUSINESS_DIRECTOR'];
function appr_step_is_top($step, callable $peopleOf) {
    if (in_array(strtoupper((string)($step['approver_role'] ?? '')), APPR_TOP_ROLES, true)) return true;
    if (!empty($step['approver_user_id'])) {
        $r = (string) ops_val("SELECT role FROM users WHERE id=?", [(int)$step['approver_user_id']]);
        return in_array(strtoupper($r), APPR_TOP_ROLES, true);
    }
    return false;
}
//  The levels of the chain that sign last (see above).
function appr_last_levels(array $steps, callable $peopleOf) {
    $top = [];
    foreach ($steps as $s) if (appr_step_is_top($s, $peopleOf)) $top[(int)$s['level']] = true;
    if ($top) return array_keys($top);
    $max = 0; foreach ($steps as $s) $max = max($max, (int)$s['level']);
    return $max ? [$max] : [];
}
function appr_open_levels(array $steps, callable $peopleOf, $mode = null) {
    $mode = $mode ?? crm_approval_mode();
    $pending = [];
    foreach ($steps as $s) if (strtoupper((string)($s['status'] ?? '')) === 'PENDING') $pending[(int)$s['level']][] = $s;
    if (!$pending) return [];
    ksort($pending);
    $last = appr_last_levels($steps, $peopleOf);
    $first = array_diff(array_keys($pending), $last);
    $group = $first ? array_values($first) : array_values(array_intersect(array_keys($pending), $last));
    sort($group);
    if ($mode !== 'together') return [$group[0]];
    if (count($group) < 2) return $group;
    //  3. the reporting line: a level waits while someone in another waiting level reports to it.
    $ids = [];
    foreach ($group as $lvl) { $ids[$lvl] = []; foreach ($pending[$lvl] as $s) foreach ($peopleOf($s) as $u) $ids[$lvl][(int)$u['id']] = true; }
    $above = [];   // user id → the ids above them in the reporting line
    $chainOf = function ($uid) use (&$above) {
        if (!isset($above[$uid])) { $above[$uid] = [];
            if (function_exists('reporting_chain')) foreach (reporting_chain($uid) as $m) if (!empty($m['user_id'])) $above[$uid][(int)$m['user_id']] = true; }
        return $above[$uid];
    };
    $open = [];
    foreach ($group as $a) {
        $waits = false;
        foreach ($group as $b) {
            if ($a === $b || $waits) continue;
            if (array_intersect_key($ids[$a], $ids[$b])) continue;            // the same person holds both: no order between them
            foreach (array_keys($ids[$b]) as $ub) if (array_intersect_key($chainOf($ub), $ids[$a])) { $waits = true; break; }
        }
        if (!$waits) $open[] = $a;
    }
    return $open ?: $group;
}
//  The levels of a quotation that may sign now.
function crm_quote_open_levels($qid) {
    $steps = ops_all("SELECT * FROM quote_approvals WHERE quote_id=? ORDER BY level, id", [(int)$qid]) ?: [];
    return appr_open_levels($steps, 'crm_step_approvers_direct');
}
//  In words, for a waiting chain: who signs last, and why.
function appr_last_words(array $steps, callable $peopleOf, callable $whoOf) {
    $pend = array_filter($steps, fn($s) => strtoupper((string)$s['status']) === 'PENDING');
    if (count(array_unique(array_map(fn($s) => (int)$s['level'], $pend))) < 2) return '';
    $last = appr_last_levels($steps, $peopleOf);
    $names = [];
    foreach ($pend as $s) if (in_array((int)$s['level'], $last, true)) $names[] = 'level ' . (int)$s['level'] . ' — ' . $whoOf($s);
    return $names ? 'Signs last, once everyone else has: ' . implode('; ', array_unique($names)) . '.' : '';
}

// D-08 — the person assigned to the quotation (its owner, else whoever raised
// it) is the one who records the customer's answer.
function crm_quote_is_mine($q) {
    $u = current_user(); $me = (int)($u['id'] ?? 0);
    return $me > 0 && (int)(crm_quote_owner_user_id($q) ?? 0) === $me;
}
// D-06 — may the person who prepared a quotation approve it themselves when it is
// within their own authority? The owner's answer is yes, and it is the default; a
// company that wants a second pair of eyes says no in Sales setup.
function crm_quote_self_approval_allowed() {
    return (string) setting_get('quote_self_approval', 'yes') !== 'no';
}
function crm_quote_can_record_decision($q) {
    return is_master_of('quotes') || crm_quote_is_mine($q);
}
// Who may work a quotation forward (submit it): the same people who may edit it.
//  ASSIGNED WORK (owner, 14 Nov 2026, choosing option C: "The assigned person and the people they report
//  to can work on it; others can view"). An enquiry or quotation assigned to someone is worked by that
//  person and anyone above them in their reporting line (People → reports to); everybody else who may
//  see it can only view it. Nothing assigned, or assigned to someone no longer active: the team, as
//  before. The master always may. Grants nothing — it only narrows who of those holding the right acts.
function crm_assignee_allows($assigneeId) {
    $assigneeId = (int)$assigneeId; $me = (int)(current_user()['id'] ?? 0);
    if (!$assigneeId || (function_exists('is_master') && is_master()) || $me === $assigneeId) return true;
    if (!ops_val("SELECT 1 FROM users WHERE id=? AND COALESCE(is_active,1)=1", [$assigneeId])) return true;
    if (function_exists('reporting_chain')) foreach (reporting_chain($assigneeId) as $m) if ((int)($m['user_id'] ?? 0) === $me) return true;
    return false;
}
function crm_assignee_words($assigneeId, $what) {
    $u = $assigneeId ? ops_one("SELECT first_name, last_name, username FROM users WHERE id=?", [(int)$assigneeId]) : null;
    $nm = $u ? (trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? '')) ?: (string)$u['username']) : 'someone else';
    return 'This ' . $what . ' is assigned to ' . $nm . ' — ' . $nm . ' and the people ' . $nm . ' reports to work on it; you can view it.';
}
function crm_inquiry_can_work($inq) { return crm_assignee_allows((int)($inq['assigned_to'] ?? 0)); }
function crm_quote_can_work($q) {
    if (is_master_of('quotes')) return true;
    if (!(can('crm.quote.create') || can('mod.quotes.edit') || crm_quote_is_mine($q))) return false;
    return crm_assignee_allows((int)(crm_quote_owner_user_id($q) ?? 0));
}

// D-07 — any change to the commercial terms or the terms & conditions cancels
// an approval. These are the parts of a quotation that are commercial: who it
// is for, what is offered where, at what price, on what terms. The contact
// person, the subject line, the letter and internal notes are not.
const QUOTE_COMMERCIAL_FIELDS = ['client_id', 'client_name', 'sbu', 'currency', 'validity_days', 'payment_terms',
    'advance_pct', 'advance_required', 'report_vs_payment', 'gst_pct', 'terms_conditions', 'inspection_types',
    'product_category', 'site_location', 'location_type', 'vendor_id', 'subtotal', 'total_amount'];
function crm_quote_commercial_print($qid) {
    $q = ops_one("SELECT * FROM quotations WHERE id=?", [(int)$qid]); if (!$q) return '';
    $h = [];
    foreach (QUOTE_COMMERCIAL_FIELDS as $f) $h[$f] = trim((string)($q[$f] ?? ''));
    //  For a client on file the name is the client master's — renaming the client there (e.g. adding
    //  "Pvt Ltd") is not a change to the offer (owner, 27 Nov 2026, decision 4b). The client itself is.
    if ((int)($q['client_id'] ?? 0) > 0) $h['client_name'] = '';
    //  The order of the ticked types is not part of the offer.
    $it = array_values(array_filter(array_map('trim', explode(',', $h['inspection_types'])))); sort($it); $h['inspection_types'] = implode(',', $it);
    // Terms compare as text, not as bytes: Windows and Unix line breaks, and spaces at the end of a
    // line, are the same terms (owner, 26 Nov 2026 — an unchanged Save must not cancel an approval).
    $h['terms_conditions'] = crm_terms_norm($q['terms_conditions'] ?? '');
    foreach (['validity_days', 'advance_pct', 'gst_pct', 'subtotal', 'total_amount'] as $f) $h[$f] = round((float)$h[$f], 2);
    $lines = array_map(fn($l) => [(string)$l['sbu'], (string)$l['service_type'], (string)$l['subtypes'], trim((string)$l['description']),
        (string)$l['order_type'], round((float)$l['qty'], 2), (string)$l['unit'], round((float)$l['rate'], 2), round((float)$l['amount'], 2),
        trim((string)$l['deliverables']), (int)$l['location_id']],
        ops_all("SELECT * FROM quote_lines WHERE quote_id=? ORDER BY line_no, id", [(int)$qid]) ?: []);
    $sites = array_map(fn($s) => [(string)$s['label'], (string)$s['location_type'], (string)$s['line1'], (string)$s['line2'],
        (string)$s['city'], (string)$s['state'], (string)$s['pincode'], (string)$s['country'], (int)$s['vendor_id']],
        ops_all("SELECT * FROM quote_locations WHERE quote_id=? ORDER BY sort_order, id", [(int)$qid]) ?: []);
    // The billing schedule (milestones) is part of the offer: changing it
    // cancels an approval like changing a price (owner, 12 Nov 2026).
    $ms = function_exists('ms_print_quote') ? ms_print_quote((int)$qid) : '';
    return json_encode($ms !== '' ? [$h, $lines, $sites, $ms] : [$h, $lines, $sites]);
}

// What a quotation must carry before it can be submitted, approved or sent — an
// approver cannot judge, and a customer cannot accept, an offer of nothing (Sales
// audit SA-26). A draft needs only a customer and a subject; this is the next
// level. Returns '' when ready, else one sentence naming everything missing.
function crm_quote_ready_problem($q) {
    $miss = [];
    if (empty($q['client_id']) && trim((string)($q['client_name'] ?? '')) === '') $miss[] = 'the ' . Tl('client') . ' it is for';
    $lines = ops_all("SELECT qty, unit, rate FROM quote_lines WHERE quote_id=?", [(int)$q['id']]) ?: [];
    $priced = array_filter($lines, fn($l) => (float)$l['qty'] > 0 && abs((float)$l['rate']) > 0);
    if (!$priced) $miss[] = 'at least one line with a quantity and a rate';
    if (array_filter($lines, fn($l) => trim((string)$l['unit']) === '')) $miss[] = 'a unit on every line';
    if ($priced && (float)($q['subtotal'] ?? 0) <= 0) $miss[] = 'a total above zero';
    return $miss ? 'Before it can go further this ' . Tl('quote') . ' needs ' . implode(', ', $miss) . '. Edit it to add them.' : '';
}

// D-11 A (the owner, 20 Oct 2026: "Yes") — a man-month quotation goes forward
// only from an approved project costing, unless the company says otherwise in
// Set up Sales. Returns '' when it may, else the sentence saying what to do.
function crm_quote_manmonth_needs_costing() {
    return (string) setting_get('quote_manmonth_costing', 'yes') !== 'no';
}
// The costing a quotation was priced from. A revision is a new record, so the
// costing linked to any revision of the same quotation counts.
function crm_quote_costing($q) {
    if (!$q || !function_exists('pc_migrate')) return null;
    pc_migrate();
    $base = (int)($q['parent_id'] ?? 0) ?: (int)$q['id'];
    $all = ops_all("SELECT * FROM project_costings WHERE quote_id IN (SELECT id FROM quotations WHERE id=? OR parent_id=?) ORDER BY id DESC", [$base, $base]) ?: [];
    //  The one that prices THIS revision — a later revision may have its own copy (14 Nov 2026).
    if (function_exists('pc_prices_quote')) foreach ($all as $c) if (pc_prices_quote($c, (int)$q['id'])) return $c;
    return $all[0] ?? null;
}
function crm_quote_costing_problem($q) {
    if (!crm_quote_manmonth_needs_costing() || !function_exists('pc_for_quote')) return '';
    if (!(int) ops_val("SELECT COUNT(*) FROM quote_lines WHERE quote_id=? AND unit='MANMONTH'", [(int)$q['id']])) return '';
    $pc = crm_quote_costing($q);
    if ($pc && (string)$pc['status'] === 'APPROVED') return '';
    //  Say what to do next, in order (owner, test book MOD-SAL: the costing WAS
    //  linked, and the old sentence read as "attach a costing").
    if ($pc) {
        $st = (string)$pc['status'];
        $next = $st === 'SUBMITTED' ? 'it is waiting for its approval levels — once it is approved, submit this ' . Tl('quote') . ' again.'
              : ($st === 'REJECTED' ? 'it was sent back — open it, correct it and submit it for approval again.'
              : 'it is still a draft — open it, fill in the cost heads and press "Submit for approval"; once it is approved, submit this ' . Tl('quote') . ' again.');
        return 'A man-month ' . Tl('quote') . ' goes forward only once its project costing is approved. Costing ' . $pc['code'] . ' is linked, but ' . $next;
    }
    return 'A man-month ' . Tl('quote') . ' goes forward only from an approved project costing — make one for it (Project costing), have it approved, and link it to this ' . Tl('quote') . '.';
}
// The priced lines of a quotation, as a comparable list: what is offered at
// what price. Used to tell when a costing-based quotation's prices change.
function crm_price_rows(array $rows) {
    $out = [];
    foreach ($rows as $r) $out[] = sprintf('%.2f|%s|%.2f', (float)$r[0], strtoupper(trim((string)$r[1])), (float)$r[2]);
    sort($out);
    return $out;
}
function crm_posted_price_rows(array $b) {
    $rows = [];
    $desc = (array)($b['l_desc'] ?? []); $svc = (array)($b['l_service'] ?? []);
    foreach ($desc as $i => $d) {
        if (trim((string)$d) === '' && trim((string)($svc[$i] ?? '')) === '') continue;   // blank rows are not saved
        $rows[] = [$b['l_qty'][$i] ?? 0, $b['l_unit'][$i] ?? '', $b['l_rate'][$i] ?? 0];
    }
    return crm_price_rows($rows);
}
function crm_saved_price_rows($qid) {
    return crm_price_rows(array_map(fn($l) => [$l['qty'], $l['unit'], $l['rate']],
        ops_all("SELECT qty, unit, rate FROM quote_lines WHERE quote_id=?", [(int)$qid]) ?: []));
}
function crm_costing_price_rows(array $roll) {
    $h = $roll['header']; $unit = pc_unit((string)$h['basis']); $rows = [];
    foreach ($roll['lines'] as $ln) {
        $c = pc_line_calc($ln, $h);
        $rows[] = [$h['basis'] === 'FIXED' ? 1 : (float)$ln['boq_qty'], $unit, $c['proposed']];
    }
    return crm_price_rows($rows);
}
// D-11 A — "can also be edited by the creator with a note or remark, mandatory".
// When a save would change a costing-based quotation's prices to something its
// costing does not say, only the person who made the quotation may do it, and
// only with a note saying why. Returns [problem, costing] — problem '' = may save.
function crm_quote_costing_edit_problem($q, array $b) {
    if (!$q || !($pc = crm_quote_costing($q))) return ['', null];
    $posted = crm_posted_price_rows($b);
    if ($posted === crm_saved_price_rows($q['id'])) return ['', null];            // prices not touched by this save
    $roll = pc_rollup((int)$pc['id']);
    if ($roll && $posted === crm_costing_price_rows($roll)) return ['', null];    // back in line with the costing
    if (!crm_quote_is_mine($q) && !is_master_of('quotes'))
        return ['This ' . Tl('quote') . ' was priced from costing ' . $pc['code'] . '. Only the person who made it can change its prices away from the costing. Nothing was saved.', $pc];
    if (trim((string)($b['costing_note'] ?? '')) === '')
        return ['This ' . Tl('quote') . ' was priced from costing ' . $pc['code'] . '. Say why its prices now differ, in "Why the prices differ from the costing" — the note is kept in its history. Nothing was saved.', $pc];
    return ['', $pc];
}

// The one table of how a quotation may move — `docs/03-object-lifecycles.md`
// in code. Returns '' when the move is allowed, otherwise the sentence that
// tells the person why not and what to do instead. The buttons on the screen
// follow the same table; this is what holds when a button is not used.
function crm_quote_transition_problem($q, $to) {
    $from = (string)($q['status'] ?? '');
    $L = Tl('quote');
    if (empty($q['is_current']))
        return 'This is an earlier revision (R' . sprintf('%02d', (int)$q['rev']) . ') — a later revision has replaced it, so nothing on it can move. Work on the current revision.';
    if (in_array($to, ['PENDING_APPROVAL', 'APPROVED', 'SENT'], true) && ($rp = crm_quote_ready_problem($q)) !== '') return $rp;
    if (in_array($to, ['PENDING_APPROVAL', 'APPROVED', 'SENT'], true) && ($cp = crm_quote_costing_problem($q)) !== '') return $cp;
    // D-12 — nothing moves towards new business for a blocked customer. Marking
    // it lost is still allowed: that closes business, it does not open any.
    if ($to !== 'LOST' && !empty($q['client_id']) && function_exists('partner_trade_block')
        && ($tb = partner_trade_block((int)$q['client_id'])) !== '') return $tb;
    switch ($to) {
        case 'PENDING_APPROVAL':
            if (!in_array($from, ['DRAFT', 'REJECTED'], true)) return 'Only a draft or a rejected ' . $L . ' can be submitted for approval.';
            if (!crm_quote_can_work($q)) return 'You cannot submit this ' . $L . ' for approval.';
            return '';
        case 'APPROVED':
            if (!in_array($from, ['DRAFT', 'REJECTED', 'PENDING_APPROVAL'], true)) return 'This ' . $L . ' is ' . strtolower($from) . ' — it cannot be approved now.';
            if (($cl = crm_quote_checklist_problem($q)) !== '') return $cl;
            if (!crm_quote_self_approval_allowed() && crm_quote_is_mine($q) && !is_master_of('quotes'))
                return 'Your company asks that someone other than the person who prepared a ' . $L . ' approves it.';
            return '';
        case 'SENT':
            if (($cl = crm_quote_checklist_problem($q)) !== '') return $cl;
            if ($from === 'APPROVED') return '';
            if (in_array($from, ['DRAFT', 'REJECTED'], true) && !crm_quote_needs_approval($q)) return '';
            if (in_array($from, ['DRAFT', 'REJECTED', 'PENDING_APPROVAL'], true))
                return 'This ' . $L . ' needs approval before it goes to the ' . Tl('client') . ' — your approval rules cover its value. Submit it for approval first.';
            return 'This ' . $L . ' is ' . strtolower($from) . ' — it cannot be sent again. Raise a revision to send a new offer.';
        case 'ACCEPTED':
        case 'LOST':
            if ($from === $to) return 'This ' . $L . ' is already marked ' . strtolower($to) . '.';
            if ($from === 'ACCEPTED') return 'The ' . Tl('client') . ' has accepted this ' . $L . ', and that is final. A change after acceptance is a new revision.';
            if ($from === 'LOST') return 'This ' . $L . ' is marked lost. If the ' . Tl('client') . ' comes back, raise a revision.';
            if ($to === 'ACCEPTED' && !in_array($from, ['SENT', 'EXPIRED'], true))
                return 'A ' . $L . ' can be accepted only once it has gone to the ' . Tl('client') . '.';
            //  docs/03 draws only DRAFT → LOST and SENT → LOST (test book SALB-052): a quotation
            //  with its approvers, approved, rejected or expired is not "lost" by hand.
            if ($to === 'LOST' && !in_array($from, ['DRAFT', 'SENT'], true))
                return $from === 'PENDING_APPROVAL' ? 'This ' . $L . ' is with its approvers. Withdraw it to draft first, then mark it lost.'
                     : ($from === 'APPROVED' ? 'This ' . $L . ' is approved but not sent. Send it, or take the approval back to draft, before marking it lost.'
                     : ($from === 'EXPIRED' ? 'This ' . $L . ' has expired — it already counts as not won. Raise a revision if the ' . Tl('client') . ' comes back.'
                     : 'A rejected ' . $L . ' goes back to draft for changes; mark the draft lost if the deal has died.'));
            if (!crm_quote_can_record_decision($q)) {
                $oid = crm_quote_owner_user_id($q);
                $wu  = $oid ? ops_one("SELECT first_name, last_name, username FROM users WHERE id=?", [$oid]) : null;
                $who = $wu ? (trim(($wu['first_name'] ?? '') . ' ' . ($wu['last_name'] ?? '')) ?: (string)$wu['username']) : '';
                return 'Only the person assigned to this ' . $L . ($who !== '' ? ' (' . $who . ')' : '') . ' can record the ' . Tl('client') . "'s answer.";
            }
            if ($to === 'ACCEPTED' && ($cl = crm_quote_checklist_problem($q)) !== '') return $cl;
            return '';
    }
    return 'That is not a step in a ' . $L . "'s life. A " . $L . ' is rejected by its approver, expires on its own when its validity ends, and goes back to draft when its commercial terms change.';
}
// The chain is satisfied only when steps exist and none is still pending — every
// required approver has acted. An empty chain is NOT satisfied (nobody acted).
function crm_quote_chain_satisfied($qid) {
    $qid = (int)$qid;
    $total = (int)ops_val("SELECT COUNT(*) FROM quote_approvals WHERE quote_id=?", [$qid]);
    if ($total === 0) return false;
    $pending  = (int)ops_val("SELECT COUNT(*) FROM quote_approvals WHERE quote_id=? AND status='PENDING'", [$qid]);
    $approved = (int)ops_val("SELECT COUNT(*) FROM quote_approvals WHERE quote_id=? AND status='APPROVED'", [$qid]);
    return $pending === 0 && $approved > 0;
}

// ---- Taking an approval back (§ approver pressed the wrong button) ---------
// Everybody approves the wrong thing once. While the quotation is still inside
// the building that is a mistake, not an event: the approver takes it back and
// it goes to whoever it was waiting for. The moment it has gone to the customer
// it stops being a mistake and becomes history, and history is not edited.
function quote_can_retract($q) {
    if (!$q) return false;
    if (quote_is_locked($q)) return false;                       // gone out, or closed
    return in_array((string)($q['status'] ?? ''), ['APPROVED', 'PENDING_APPROVAL'], true);
}
// This approver's own approved step, if they have one to take back.
function quote_my_approved_step($qid) {
    $u = current_user();
    $me = user_name($u);
    foreach (ops_all("SELECT * FROM quote_approvals WHERE quote_id=? AND status='APPROVED' ORDER BY level DESC", [(int)$qid]) as $st) {
        if (is_master()) return $st;
        if (!empty($st['approver_user_id']) && (int)$st['approver_user_id'] === (int)($u['id'] ?? 0)) return $st;
        if (trim((string)($st['acted_by'] ?? '')) !== '' && $st['acted_by'] === $me) return $st;
    }
    return null;
}
function quote_edit_request_open($qid) {
    return ops_one("SELECT * FROM quote_edit_requests WHERE quote_id=? AND status='PENDING' ORDER BY id DESC", [(int)$qid]);
}

// ---- Sites (§iv, §viii, §xi) ----------------------------------------------
function crm_quote_locations($qid) {
    return $qid ? ops_all("SELECT * FROM quote_locations WHERE quote_id=? ORDER BY sort_order, id", [(int)$qid]) : [];
}
// One-line rendering of an address, for tables, the PDF and the ops packet.
function quote_location_line($L) {
    $parts = array_filter([$L['line1'] ?? '', $L['line2'] ?? '', $L['city'] ?? '',
        trim(($L['state'] ?? '') . ' ' . ($L['pincode'] ?? '')), $L['country'] ?? ''], fn($x) => trim((string)$x) !== '');
    return implode(', ', array_map('trim', $parts));
}
function quote_location_label($L) {
    $t = lk_options_or('site_location_type', SITE_LOCATION_TYPES)[$L['location_type'] ?? ''] ?? ($L['location_type'] ?? '');
    return trim(($L['label'] ?: $t) . ($L['city'] ? ' — ' . $L['city'] : ''));
}
// The posted-row → saved-site map from the last crm_save_locations() of a quote.
function crm_quote_loc_map($qid, $set = null) {
    static $maps = [];
    if ($set !== null) $maps[(int)$qid] = $set;
    return $maps[(int)$qid] ?? [];
}
// What a refused save posted, shaped as the form draws it: the header values,
// the line rows and the site rows — so the person sees their own typing again.
function crm_quote_posted_form(array $b) {
    $posted = [];
    foreach ($b as $k => $v) {
        if (strncmp((string)$k, 'l_', 2) === 0 || strncmp((string)$k, 'loc_', 4) === 0 || $k === '_csrf') continue;
        $posted[$k] = is_array($v) ? implode(',', array_map('strval', $v)) : (string)$v;
    }
    $col = fn($k, $i) => (string)(((array)($b[$k] ?? []))[$i] ?? '');
    $lines = [];
    foreach ((array)($b['l_desc'] ?? []) as $i => $d) {
        if (trim((string)$d) === '' && trim($col('l_service', $i)) === '') continue;
        $q = (float)$col('l_qty', $i); $r = (float)$col('l_rate', $i);
        $lines[] = ['description' => (string)$d, 'service_type' => $col('l_service', $i), 'sbu' => $col('l_sbu', $i),
            'order_type' => $col('l_order', $i), 'qty' => $col('l_qty', $i), 'unit' => $col('l_unit', $i), 'rate' => $col('l_rate', $i),
            'amount' => round($q * $r, 2), 'subtypes' => $col('l_subtypes', $i), 'deliverables' => $col('l_deliv', $i),
            'activity_id' => $col('l_activity', $i), 'office_id' => $col('l_office', $i), 'location_id' => $col('l_location', $i)];
    }
    $locs = [];
    foreach ((array)($b['loc_line1'] ?? []) as $i => $l1) {
        $row = ['id' => (int)$col('loc_id', $i), 'label' => $col('loc_label', $i), 'location_type' => $col('loc_type', $i) ?: 'SITE',
            'line1' => (string)$l1, 'line2' => $col('loc_line2', $i), 'city' => $col('loc_city', $i), 'state' => $col('loc_state', $i),
            'pincode' => $col('loc_pin', $i), 'country' => $col('loc_country', $i), 'contact_name' => $col('loc_contact', $i),
            'contact_mobile' => $col('loc_mobile', $i), 'office_id' => $col('loc_office', $i), 'vendor_id' => $col('loc_vendor', $i)];
        $locs[] = $row;   // every row, blank ones too: a line names a new site by its row number
    }
    return [$posted, $lines, $locs];
}
function crm_save_locations($qid, $b) {
    $qid = (int)$qid;
    $ids = (array)($b['loc_id'] ?? []); $lab = (array)($b['loc_label'] ?? []);
    $lt = (array)($b['loc_type'] ?? []); $l1 = (array)($b['loc_line1'] ?? []); $l2 = (array)($b['loc_line2'] ?? []);
    $city = (array)($b['loc_city'] ?? []); $st = (array)($b['loc_state'] ?? []); $pin = (array)($b['loc_pin'] ?? []);
    $ctry = (array)($b['loc_country'] ?? []); $cn = (array)($b['loc_contact'] ?? []); $cm = (array)($b['loc_mobile'] ?? []);
    $off = (array)($b['loc_office'] ?? []);
    $ven = (array)($b['loc_vendor'] ?? []);   // the vendor whose site this is (optional)
    $keep = [];
    // A site row may only update a site of THIS quotation. Another quotation's
    // site number, or one that does not exist, is treated as a new site — it
    // used to be "kept" without being written, which deleted this quotation's
    // own site and dropped the edit (Sales audit SA-24).
    $own = array_map('intval', array_column(ops_all("SELECT id FROM quote_locations WHERE quote_id=?", [$qid]) ?: [], 'id'));
    $map = [];   // posted row → saved site id, so a line can name a site not saved yet ("new:<row>")
    $upd = db()->prepare("UPDATE quote_locations SET label=?,location_type=?,line1=?,line2=?,city=?,state=?,pincode=?,country=?,contact_name=?,contact_mobile=?,office_id=?,vendor_id=?,sort_order=? WHERE id=? AND quote_id=?");
    $ins = db()->prepare("INSERT INTO quote_locations (quote_id,label,location_type,line1,line2,city,state,pincode,country,contact_name,contact_mobile,office_id,vendor_id,sort_order) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
    $n = 0;
    foreach ($l1 as $i => $line1) {
        $line1 = trim((string)$line1); $c = trim((string)($city[$i] ?? ''));
        $vid = (int)($ven[$i] ?? 0) ?: null;
        // Keep a row that has an address, a label, OR a chosen vendor — the last
        // lets a "site to be confirmed" row (a known vendor, address still open)
        // be saved so the quote can list every vendor even before sites are fixed.
        if ($line1 === '' && $c === '' && trim((string)($lab[$i] ?? '')) === '' && !$vid) continue;
        $args = [trim((string)($lab[$i] ?? '')), $lt[$i] ?? 'SITE', $line1, trim((string)($l2[$i] ?? '')), $c,
            trim((string)($st[$i] ?? '')), trim((string)($pin[$i] ?? '')), trim((string)($ctry[$i] ?? '')) ?: 'India',
            trim((string)($cn[$i] ?? '')), trim((string)($cm[$i] ?? '')), (int)($off[$i] ?? 0) ?: null, $vid, $n++];
        $existing = (int)($ids[$i] ?? 0);
        if ($existing && in_array($existing, $own, true)) { $upd->execute(array_merge($args, [$existing, $qid])); $keep[] = $existing; }
        else { $ins->execute(array_merge([$qid], $args)); $keep[] = (int)db()->lastInsertId(); }
        $map['new:' . $i] = end($keep);
    }
    crm_quote_loc_map($qid, $map);
    // Anything the user removed from the form goes, and lines pointing at it are freed.
    $all = ops_all("SELECT id FROM quote_locations WHERE quote_id=?", [$qid]);
    foreach ($all as $r) {
        if (in_array((int)$r['id'], $keep, true)) continue;
        db()->prepare("UPDATE quote_lines SET location_id=NULL WHERE location_id=?")->execute([(int)$r['id']]);
        db()->prepare("DELETE FROM quote_locations WHERE id=?")->execute([(int)$r['id']]);
    }
    return $keep;
}
// Schedule the §11 follow-up cadence (3/6/9 days, fortnight, month) from the sent date.
// Save the `l_*[]` line-item rows a form posted. Blank rows are dropped, so a
// form can offer more rows than anyone fills. Returns how many were written.
function crm_save_lines_from_post($quoteId, $b) {
    $desc = (array)($b['l_desc'] ?? []);
    if (!$desc) return 0;
    $svc  = (array)($b['l_service'] ?? []);
    $qty  = (array)($b['l_qty'] ?? []);
    $unit = (array)($b['l_unit'] ?? []);
    $rate = (array)($b['l_rate'] ?? []);
    $amt  = (array)($b['l_amount'] ?? []);
    $ins = db()->prepare("INSERT INTO quote_lines (quote_id,line_no,sbu,service_type,description,qty,unit,rate,amount)
                          VALUES (?,?,?,?,?,?,?,?,?)");
    $n = 0;
    foreach ($desc as $i => $d) {
        $d = trim((string)$d);
        $q = (float)($qty[$i] ?? 0);
        $r = (float)($rate[$i] ?? 0);
        if ($d === '' && $q == 0 && $r == 0) continue;      // an untouched row
        $a = (float)($amt[$i] ?? 0) ?: ($q * $r);
        $n++;
        $ins->execute([(int)$quoteId, $n, trim((string)($b['sbu'] ?? '')), trim((string)($svc[$i] ?? '')),
                       $d, $q, trim((string)($unit[$i] ?? '')), $r, $a]);
    }
    return $n;
}

function crm_schedule_followups($qid) {
    $q = crm_quote_get($qid); if (!$q) return;
    $base = $q['sent_at'] ? substr($q['sent_at'], 0, 10) : date('Y-m-d');
    db()->prepare("DELETE FROM quote_followups WHERE quote_id=? AND status='PENDING'")->execute([(int)$qid]);
    $ins = db()->prepare("INSERT INTO quote_followups (quote_id,kind,due_date,status,created_at) VALUES (?,?,?, 'PENDING', ?)");
    foreach (FOLLOWUP_OFFSETS as $k => $days) $ins->execute([(int)$qid, $k, date('Y-m-d', strtotime("$base +$days days")), date('c')]);
}

// Module 19 — the response service level for an inquiry (days from received to a
// quotation going out), editable via a setting. Default 7.
function inquiry_sla_days() {
    $d = function_exists('setting_get') ? (int)setting_get('inquiry_sla_days', '') : 0;
    return $d > 0 ? $d : 7;
}

// Module 19 — inquiries left OPEN (un-quoted) past the response service level. The
// one un-instrumented rung of the funnel: leads got leads_due() (Module 17) and
// quotes got quote_validity() (Module 03); an inquiry sat forever. Read-only — it
// never changes a status. Age from received_date, falling back to created_at;
// SBU-scoped exactly as the register is.
function inquiries_due($today = null) {
    $today = $today ?: date('Y-m-d');
    $sla = inquiry_sla_days();
    $w = ["i.status='OPEN'"]; $a = [];
    $sb = function_exists('scope_sbus') ? scope_sbus() : 'ALL';
    if ($sb !== 'ALL' && is_array($sb) && $sb) {
        $ph = implode(',', array_fill(0, count($sb), '?')); $w[] = "(i.sbu IN ($ph) OR i.sbu='')";
        foreach ($sb as $s) $a[] = $s;
    }
    if (function_exists('scope_office_clause')) { [$ow, $oa] = scope_office_clause('i.office_id'); $w[] = $ow; $a = array_merge($a, $oa); }
    if (function_exists('sales_owner_sql')) $w[] = sales_owner_sql('i.assigned_to');   // Q10
    if (function_exists('sales_branch_sql')) $w[] = sales_branch_sql('i.office_id');   // R-05 — branch picked on a Sales screen
    $rows = ops_all("SELECT i.*, bp.display_name client_disp, u.first_name owner_first, u.last_name owner_last, u.username owner_username
                     FROM crm_inquiries i
                     LEFT JOIN business_partners bp ON bp.id=i.client_id
                     LEFT JOIN users u ON u.id=i.assigned_to
                     WHERE " . implode(' AND ', $w) . " ORDER BY i.id", $a) ?: [];
    $out = [];
    foreach ($rows as $r) {
        $base = trim((string)($r['received_date'] ?? '')) ?: substr((string)($r['created_at'] ?? ''), 0, 10);
        if ($base === '') continue;
        $age = (int)floor((strtotime($today) - strtotime($base)) / 86400);
        if ($age <= $sla) continue;
        $r['age_days'] = $age; $r['sla_days'] = $sla;
        $r['owner_name'] = trim((string)($r['owner_first'] ?? '') . ' ' . (string)($r['owner_last'] ?? '')) ?: (string)($r['owner_username'] ?? '');
        $out[] = $r;
    }
    usort($out, fn($x, $y) => (int)$y['age_days'] <=> (int)$x['age_days']);   // oldest first
    return $out;
}
function inquiries_due_count($today = null) { return count(inquiries_due($today)); }

// ---------------------------------------------------------------------------
//  Handlers — Inquiries (§1)
// ---------------------------------------------------------------------------
//  Sales redesign Stage 3 (owner, 21 Nov 2026, approved backend item 3 and question 6):
//  the Inquiries register moves onto the shared register (lib/datatable.php) that
//  Leads and Deals use — paging, sorting, a column chooser and a CSV. Sort keys are
//  declared here and nowhere else (the component whitelists them).
function inq_dt_columns() {
    $sbuL = function_exists('lk_options_or') ? lk_options_or('sbu', OPS_SBUS) : OPS_SBUS;
    $srcL = function_exists('lk_options_or') ? lk_options_or('inquiry_source', INQUIRY_SOURCES) : INQUIRY_SOURCES;
    return [
        'no' => ['label' => T('inquiry'), 'sort' => 'i.id', 'render' => fn($r) =>
            '<a href="/inquiry?id=' . (int)$r['id'] . '"><b>' . e($r['inquiry_no']) . '</b></a>'
            . (!empty($r['origin_ref']) ? '<div class="muted" style="font-size:12px">from lead <a href="/lead?id=' . (int)$r['lead_id'] . '">' . e($r['origin_ref']) . '</a></div>' : '')],
        'received' => ['label' => 'Received', 'sort' => "COALESCE(NULLIF(i.received_date,''), SUBSTR(i.created_at,1,10))", 'render' => fn($r) =>
            trim((string)($r['received_date'] ?? '')) !== '' ? e(fdate($r['received_date'])) : '<span class="muted">—</span>'],
        'client' => ['label' => ucfirst(Tl('client')) . ' · subject', 'sort' => "COALESCE(NULLIF(bp.display_name,''), i.client_name)", 'render' => fn($r) =>
            '<b>' . e($r['client_disp'] ?: $r['client_name'] ?: '—') . '</b><div class="muted" style="font-size:12px">' . e($r['subject'] ?: '—') . '</div>'],
        'status' => ['label' => 'Status', 'sort' => 'i.status', 'render' => fn($r) => ''],
        'assigned' => ['label' => 'Assigned to', 'sort' => 'u.first_name', 'render' => function ($r) {
            $who = trim((string)($r['owner_first'] ?? '') . ' ' . (string)($r['owner_last'] ?? '')) ?: (string)($r['owner_username'] ?? '');
            if ($who === '') $who = trim((string)($r['lead_owner_name'] ?? ''));
            return $who !== '' ? e($who) : '<span class="muted">Nobody yet</span>'; }],
        'branch' => ['label' => 'Branch · ' . Tl('sbu'), 'sort' => 'o.name', 'render' => fn($r) =>
            (!empty($r['office_name']) ? e($r['office_name']) : '<span class="muted" title="No branch set — every branch sees it">All branches</span>')
            . '<div class="muted" style="font-size:12px">' . e($sbuL[$r['sbu']] ?? $r['sbu'] ?: '—') . '</div>'],
        'source' => ['label' => 'Source', 'sort' => 'i.source', 'render' => fn($r) => e($srcL[$r['source']] ?? $r['source'])],
        'actions' => ['label' => 'Actions', 'render' => fn($r) => ''],
    ];
}

//  Owner, 27 Nov 2026 (decision 4a) — who may CHANGE enquiries: create, edit, assign,
//  drop / reopen, delete. Everyone who held Enquiries edit before, except the read-only
//  roles (ACCESS_INQUIRY_READ_ONLY: Branch Manager, SBU Head), unless "Add" on Enquiries
//  has been ticked for them on purpose. Viewing and downloading are unchanged.
function crm_inquiry_read_only_role() {
    if (is_master()) return false;
    $r = function_exists('user_role') ? user_role() : '';
    if (function_exists('role_effective_key')) $r = role_effective_key($r);
    return in_array(strtoupper((string)$r), ACCESS_INQUIRY_READ_ONLY, true);
}
function crm_inquiry_can_write() {
    if (is_master_of(['inquiries', 'leads'])) return true;
    if (!can('mod.inquiries.edit')) return false;
    return !crm_inquiry_read_only_role() || can_direct('mod.inquiries.add');
}
function crm_inquiry_read_only_words() {
    return 'Your role reads ' . Tlp('inquiry') . ' but does not change them — ask the salesperson who handles it, or an administrator.';
}

function ops_crm_inquiries($route, $method) {
    $pdo = db();
    if ($route === 'inquiries') {
        crm_inquiries_sync_all();
        $q = trim($_GET['q'] ?? ''); $st = $_GET['st'] ?? '';
        $w = ['1=1']; $args = [];
        $stW = null;
        if ($st !== '' && isset(crm_inquiry_status_opts()[$st])) $stW = $st;
        if ($q !== '') { $w[] = '(i.inquiry_no LIKE ? OR i.subject LIKE ? OR i.client_name LIKE ?)'; array_push($args, "%$q%", "%$q%", "%$q%"); }
        $sb = scope_sbus();
        if ($sb !== 'ALL' && is_array($sb) && $sb) { $ph = implode(',', array_fill(0, count($sb), '?')); $w[] = "(i.sbu IN ($ph) OR i.sbu='')"; foreach ($sb as $s) $args[] = $s; }
        [$ow, $oa] = scope_office_clause('i.office_id'); $w[] = $ow; $args = array_merge($args, $oa);
        if (function_exists('sales_owner_sql')) $w[] = sales_owner_sql('i.assigned_to');   // Q10
        if (function_exists('sales_branch_sql')) $w[] = sales_branch_sql('i.office_id');   // R-05 — the Branch filter
        // Financial-year window (defaults to the current FY; "All years" removes it).
        $fy = fy_filter();
        if (!$fy['all']) { $w[] = 'i.created_at >= ?'; $args[] = $fy['from']; $w[] = 'i.created_at < ?'; $args[] = $fy['to_excl']; }
        //  The outcome of the enquiries in view (this year, this search, this branch) — before the status filter.
        $funnel = ['ALL' => 0] + array_fill_keys(array_keys(INQUIRY_STATUS), 0);
        foreach (ops_all("SELECT i.status, COUNT(*) n FROM crm_inquiries i WHERE " . implode(' AND ', $w) . " GROUP BY i.status", $args) ?: [] as $fr) {
            $funnel[(string)$fr['status']] = ($funnel[(string)$fr['status']] ?? 0) + (int)$fr['n']; $funnel['ALL'] += (int)$fr['n'];
        }
        if ($stW !== null) { $w[] = 'i.status=?'; $args[] = $stW; }
        // DEF-SAL-024 — the cards count groups of statuses, so their links filter by the same groups:
        // "Quoted" = ever quoted (awaiting an answer, won or lost); "Lost · Dropped" = both.
        $stGroups = ['QUOTED_ANY' => ['QUOTED', 'WON', 'LOST'], 'LOST_DROPPED' => ['LOST', 'DROPPED']];
        if ($stW === null && isset($stGroups[$st])) { $w[] = 'i.status IN (' . implode(',', array_fill(0, count($stGroups[$st]), '?')) . ')'; $args = array_merge($args, $stGroups[$st]); }
        // origin_ref = the lead this inquiry was converted from (if any), so the
        // register shows where it came from.
        //  l.owner_name: an enquiry raised before 12 Nov from a lead whose owner
        //  was only a typed name still shows that name instead of a blank.
        $from = " FROM crm_inquiries i
                         LEFT JOIN offices o ON o.id=i.office_id
                         LEFT JOIN business_partners bp ON bp.id=i.client_id
                         LEFT JOIN leads l ON l.id=i.lead_id
                         LEFT JOIN users u ON u.id=i.assigned_to
                         WHERE " . implode(' AND ', $w);
        $select = "SELECT i.*, bp.display_name client_disp, l.ref origin_ref, l.owner_name lead_owner_name, o.name office_name,
                                u.first_name owner_first, u.last_name owner_last, u.username owner_username" . $from;
        //  Stage 3 (backend item 3): the register is paged, sorted and exported by the shared
        //  component. The filters, the scope and the funnel above are exactly as before; the
        //  CSV carries every row of the same filter (no paging), which is what the person
        //  sees across the pages — never a row outside their branches and business units.
        $cols = inq_dt_columns();
        $dt   = dt_state('inquiries', $cols, ['default_sort' => 'no', 'default_dir' => 'desc', 'per' => 50]);
        if (wants_csv()) {
            $sbuL = lk_options_or('sbu', OPS_SBUS); $srcL = lk_options_or('inquiry_source', INQUIRY_SOURCES); $stL = crm_inquiry_status_opts();
            $csv = [[T('inquiry'), 'Received', ucfirst(Tl('client')), 'Subject', 'Status', 'Assigned to', 'Branch', ucfirst(Tl('sbu')), 'Source', 'From lead', 'Drop reason']];
            foreach (ops_all($select . " ORDER BY i.id DESC", $args) ?: [] as $r) {
                $who = trim((string)($r['owner_first'] ?? '') . ' ' . (string)($r['owner_last'] ?? '')) ?: (string)($r['owner_username'] ?? '');
                if ($who === '') $who = trim((string)($r['lead_owner_name'] ?? ''));
                $csv[] = [$r['inquiry_no'], $r['received_date'], $r['client_disp'] ?: $r['client_name'], $r['subject'], $stL[$r['status']] ?? $r['status'],
                          $who, $r['office_name'] ?: 'All branches', $sbuL[$r['sbu']] ?? $r['sbu'], $srcL[$r['source']] ?? $r['source'], $r['origin_ref'] ?? '',
                          $r['status'] === 'DROPPED' ? (INQUIRY_DROP_REASONS[$r['drop_reason'] ?? ''] ?? '') : ''];
            }
            csv_download('inquiries-' . date('Y-m-d') . '.csv', $csv);
        }
        $total = (int)ops_val("SELECT COUNT(*)" . $from, $args);
        $rows = ops_all($select . dt_sql_tail($dt, $cols, 'i.id DESC'), $args) ?: [];
        view('ops/crm/inquiry_list', ['rows' => $rows, 'total' => $total, 'dt' => $dt, 'q' => $q, 'st' => $st, 'fy' => $fy['fy'], 'funnel' => $funnel,
            'dueCount' => inquiries_due_count(), 'sla' => inquiry_sla_days()]); return;
    }
    //  DEF-14 (owner, 21 Nov 2026) — the inquiry's own page, read-only. It opens with the
    //  Inquiries VIEW right (the route's module gate) and the same branch and business-unit
    //  scope as the register; editing, quoting and dropping keep their own rights.
    if ($route === 'inquiry') {
        $inq = crm_inquiry_get((int)($_GET['id'] ?? 0));
        if (!$inq) { http_response_code(404); view('notfound'); return; }
        ops_require(crm_inquiry_in_scope($inq), 'This ' . Tl('inquiry') . ' belongs to another branch.');
        if (crm_inquiry_sync((int)$inq['id']) !== (string)$inq['status']) $inq = crm_inquiry_get((int)$inq['id']);
        $orow = ops_one("SELECT i.id, bp.display_name client_disp, bp.code client_code, l.ref origin_ref, l.company_name origin_company, o.name office_name,
                                u.first_name owner_first, u.last_name owner_last, u.username owner_username, l.owner_name lead_owner_name
                         FROM crm_inquiries i LEFT JOIN business_partners bp ON bp.id=i.client_id LEFT JOIN leads l ON l.id=i.lead_id
                         LEFT JOIN offices o ON o.id=i.office_id LEFT JOIN users u ON u.id=i.assigned_to WHERE i.id=?", [(int)$inq['id']]) ?: [];
        view('ops/crm/inquiry_detail', ['inq' => $inq + $orow, 'statusOpts' => crm_inquiry_status_opts(),
            'quotes' => ops_all("SELECT id, quote_no, rev, status, total_amount, subtotal, created_at FROM quotations WHERE inquiry_id=? AND COALESCE(is_current,1)=1 ORDER BY id DESC", [(int)$inq['id']]) ?: [],
            'deal' => function_exists('opp_try') ? opp_try(fn() => ops_one("SELECT id, ref, name FROM opportunities WHERE inquiry_id=? ORDER BY id DESC LIMIT 1", [(int)$inq['id']]), null) : null]);
        return;
    }
    if ($route === 'inquiry-new' || $route === 'inquiry-edit') {
        ops_require(can('mod.inquiries.edit'), 'You cannot add or edit inquiries.');
        ops_require(crm_inquiry_can_write(), crm_inquiry_read_only_words());
        $inq = null;
        if ($route === 'inquiry-edit') { $inq = crm_inquiry_get((int)($_GET['id'] ?? 0)); if (!$inq) { http_response_code(404); view('notfound'); return; }
            //  Opened on its own (not from the register): bring its outcome up to date first.
            if (crm_inquiry_sync((int)$inq['id']) !== (string)$inq['status']) $inq = crm_inquiry_get((int)$inq['id']); }
        if ($inq) ops_require(crm_inquiry_in_scope($inq), 'This ' . Tl('inquiry') . ' belongs to another branch.');
        if ($method === 'POST' && $inq && !crm_inquiry_can_work($inq)) { flash(crm_assignee_words((int)$inq['assigned_to'], Tl('inquiry')), 'error'); redirect('/inquiry?id=' . (int)$inq['id']); }
        if ($method === 'POST') {
            $b = $_POST;
            // The same form sent twice (a double click, or Back and send again) saves once
            // (DEF-0001, 15 Nov 2026 — the rule the quotation form already follows, SA-26):
            // the new-inquiry form carries a one-time key, and a key already used opens the
            // inquiry it created instead of making a second one.
            $once = trim((string)($b['form_once'] ?? ''));
            if (!$inq && $once !== '' && !empty($_SESSION['inquiry_form_once'][$once])) {
                flash('That ' . Tl('inquiry') . ' was already saved — here it is.', 'warning');
                redirect('/inquiry?id=' . (int)$_SESSION['inquiry_form_once'][$once]);
            }
            //  Owner, 28 Nov 2026: a new enquiry whose typed customer name is one of ours is
            //  attached to that customer (one exact match); two or more are asked about here, once.
            $lk = !$inq && function_exists('sales_link_typed') ? sales_link_typed($b, 'client_id', 'client_name') : [];
            if (!empty($lk['many'])) {
                view('ops/crm/inquiry_form', ['inq' => $b, 'picks' => $lk['many'],
                    'error' => 'More than one ' . Tl('client') . ' on file is called “' . trim((string) ($b['client_name'] ?? '')) . '” — pick which one below, or say it is a new company.',
                    'clients' => clients_list(), 'sbuOpts' => lk_options_or('sbu', OPS_SBUS),
                    'sourceOpts' => INQUIRY_SOURCES, 'statusOpts' => crm_inquiry_status_opts(),
                    'users' => ops_all("SELECT id, first_name, last_name, username FROM users WHERE is_active=1 ORDER BY first_name, username")]);
                return;
            }
            $cid = ($b['client_id'] ?? '') !== '' ? (int)$b['client_id'] : null;
            // D-12 — no new enquiry for a customer who is blocked.
            if ($cid && !$inq && ($tb = partner_trade_block($cid)) !== '') { flash($tb, 'error'); redirect('/inquiry-new'); }
            //  …nor an existing one moved onto a blocked customer (test book SALA-050).
            if ($cid && $inq && $cid !== (int)($inq['client_id'] ?? 0) && ($tb = partner_trade_block($cid)) !== '') { flash($tb . ' The ' . Tl('inquiry') . ' was not changed.', 'error'); redirect('/inquiry-edit?id=' . (int)$inq['id']); }
            // A typed name that looks like a customer already on file is said at
            // once, so the enquiry can be pointed at them (SA-18). Never blocking:
            // a name is evidence, not proof.
            if (!$cid && trim((string)($b['client_name'] ?? '')) !== '' && function_exists('partner_find_or_problem')) {
                $hit = partner_find_or_problem(trim((string)$b['client_name']), '', '', '', 0);
                if (($hit['confidence'] ?? 'NONE') !== 'NONE')
                    flash('A ' . Tl('client') . ' with a similar name is already on file: ' . ($hit['row']['legal_name'] ?? '') . ' (' . ($hit['row']['code'] ?? '')
                        . '). If it is the same company, pick it on this ' . Tl('inquiry') . ' so its history stays in one place.', 'warning');
            }
            $cname = $cid ? crm_client_name($cid) : trim($b['client_name'] ?? '');
            $vals = [$cid, $cname, trim($b['contact_name'] ?? ''), trim($b['contact_email'] ?? ''), trim($b['contact_mobile'] ?? ''),
                trim($b['subject'] ?? ''), trim($b['service_requirement'] ?? ''), $b['sbu'] ?? '', $b['source'] ?? 'EMAIL',
                $b['received_date'] ?? '', ($b['assigned_to'] ?? '') !== '' ? (int)$b['assigned_to'] : null,
                //  The status is not typed (owner, 13 Nov 2026): a new enquiry is Open; an existing one
                //  keeps its own — Quoted/Won/Lost follow its quotation, Dropped has its own button.
                $inq ? (string)($inq['status'] ?: 'OPEN') : 'OPEN', trim($b['notes'] ?? '')];
            // An inquiry with no client, no contact and no subject is not a
            // record of anything — it is a blank row somebody has to chase later.
            // So the few things that make it a real enquiry are required. Email
            // OR mobile satisfies "how do we reach them", so a genuine phone
            // enquiry with no e-mail yet is not blocked.
            $need = [];
            if (!$cid && trim($b['client_name'] ?? '') === '') $need[] = 'a ' . Tl('client') . ' (pick one, or type a name)';
            if (trim($b['contact_name'] ?? '') === '')          $need[] = 'the contact person';
            if (trim($b['contact_email'] ?? '') === '' && trim($b['contact_mobile'] ?? '') === '')
                                                                $need[] = 'a contact e-mail or mobile';
            if (($b['sbu'] ?? '') === '')                        $need[] = (Tl('sbu') === 'business unit' ? 'the business unit' : 'the ' . Tl('sbu') . ' (business unit)');
            if (trim($b['subject'] ?? '') === '')               $need[] = 'a subject';
            //  Not received yet cannot be recorded (owner, 13 Nov 2026): a date in the future is refused,
            //  and so is one that is not a date at all.
            $recv = trim((string)($b['received_date'] ?? ''));
            $dateErr = '';
            if ($recv !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $recv) || !checkdate((int)substr($recv, 5, 2), (int)substr($recv, 8, 2), (int)substr($recv, 0, 4))))
                $dateErr = 'The received date is not a real date — pick it from the calendar.';
            elseif ($recv !== '' && $recv > date('Y-m-d'))
                $dateErr = '⚠ The received date ' . fdate($recv) . ' is in the future. An ' . Tl('inquiry') . ' can only be recorded as received today or earlier — it was not saved.';
            //  Owner, 26 Nov 2026 (LP-20): "Assigned to" must be someone who could open this
            //  enquiry in its branch and unit — asked when the person or the unit changes.
            $asg = (int)($vals[10] ?? 0);
            if ($asg && function_exists('sales_handover_problem')
                && (!$inq || $asg !== (int)($inq['assigned_to'] ?? 0) || (string)$vals[7] !== (string)($inq['sbu'] ?? ''))) {
                $inqOff = $inq ? (int)($inq['office_id'] ?? 0) : (int)(crm_inquiry_office_for_recorder() ?? 0);
                if (($hp = sales_handover_problem($asg, $inqOff, (string)$vals[7], Tl('inquiry'))) !== '') $dateErr = trim($dateErr . ' ' . $hp);
            }
            if ($need || $dateErr !== '') {
                view('ops/crm/inquiry_form', ['inq' => ($inq ? array_merge($inq, $b) : $b), 'error' => trim(($need ? 'Please add ' . implode('; ', $need) . '. ' : '') . $dateErr),
                    'clients' => clients_list(), 'sbuOpts' => lk_options_or('sbu', OPS_SBUS),
                    'sourceOpts' => INQUIRY_SOURCES, 'statusOpts' => crm_inquiry_status_opts(),
                    'users' => ops_all("SELECT id, first_name, last_name, username FROM users WHERE is_active=1 ORDER BY first_name, username")]);
                return;
            }
            // The same inquiry sent again a little later (browser Back and "Create inquiry" again:
            // the page is fetched afresh, so it carries a NEW one-time key while the browser refills
            // what was typed) — DEF-0001, 15 Nov 2026. If this person saved an inquiry for the same
            // client with the same subject in the last 15 minutes, nothing is saved: the form comes
            // back saying so, with a link to it, and a tick to save it as a separate inquiry anyway.
            // Nothing legitimate is blocked — the tick always saves.
            if (!$inq && ($b['dup_ok'] ?? '') !== '1') {
                $dup = ops_one("SELECT id, inquiry_no, created_at FROM crm_inquiries WHERE created_by=? AND subject=? AND "
                    . ($cid ? "client_id=?" : "client_id IS NULL AND COALESCE(client_name,'')=?") . " AND created_at>=? ORDER BY id DESC LIMIT 1",
                    [user_name(current_user()), $vals[5], $cid ? (int)$cid : (string)$cname, date('c', time() - 900)]);
                if ($dup) {
                    view('ops/crm/inquiry_form', ['inq' => $b, 'dupOf' => $dup,
                        'error' => 'You saved this same ' . Tl('inquiry') . ' (' . $dup['inquiry_no'] . ', same ' . Tl('client') . ' and subject) a few minutes ago, so it was not saved again. Open ' . $dup['inquiry_no'] . ' below — or, if this really is a separate ' . Tl('inquiry') . ', tick "Save it as a separate ' . Tl('inquiry') . '" and press Create again.',
                        'clients' => clients_list(), 'sbuOpts' => lk_options_or('sbu', OPS_SBUS),
                        'sourceOpts' => INQUIRY_SOURCES, 'statusOpts' => crm_inquiry_status_opts(),
                        'users' => ops_all("SELECT id, first_name, last_name, username FROM users WHERE is_active=1 ORDER BY first_name, username")]);
                    return;
                }
            }
            if ($inq) {
                $pdo->prepare("UPDATE crm_inquiries SET client_id=?,client_name=?,contact_name=?,contact_email=?,contact_mobile=?,subject=?,service_requirement=?,sbu=?,source=?,received_date=?,assigned_to=?,status=?,notes=? WHERE id=?")
                    ->execute(array_merge($vals, [$inq['id']]));
                if (function_exists('ads_queue_inquiry')) ads_queue_inquiry((int)$inq['id'], 'Enquiry edited');
                $addedC = $vals[0] ? crm_inquiry_add_contact((int)$vals[0], (string)$vals[2], (string)$vals[3], (string)$vals[4], (string)$inq['inquiry_no'], (int)$inq['id']) : false;
                //  Stage 3 (backend item 5): back to the inquiry itself, not the register.
                flash('Inquiry updated.' . ($addedC ? ' ' . $vals[2] . ' is now also on the ' . Tl('client') . "'s contacts." : '')); redirect('/inquiry?id=' . (int)$inq['id']);
            } else {
                $no = crm_next_inquiry_no();
                $pdo->prepare("INSERT INTO crm_inquiries (inquiry_no,client_id,client_name,contact_name,contact_email,contact_mobile,subject,service_requirement,sbu,source,received_date,assigned_to,status,notes,created_by,created_at,office_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
                    ->execute(array_merge([$no], $vals, [user_name(current_user()), date('c'), crm_inquiry_office_for_recorder()]));
                // Ads Pro is told an enquiry exists so it can stop advertising to
                // somebody who has already asked us for a price. Queued, not sent.
                $newId = (int)$pdo->lastInsertId();
                if ($once !== '') $_SESSION['inquiry_form_once'][$once] = $newId;
                if (function_exists('ads_queue_inquiry')) ads_queue_inquiry($newId, 'Enquiry raised');
                $addedC = $vals[0] ? crm_inquiry_add_contact((int)$vals[0], (string)$vals[2], (string)$vals[3], (string)$vals[4], (string)$no, $newId) : false;
                if (function_exists('sales_link_note')) sales_link_note('INQUIRY', $newId, $lk);
                flash("$no created." . (!empty($lk['note']) ? ' ' . $lk['note'] : '') . " You can now raise a quotation against it." . ($addedC ? ' ' . $vals[2] . ' is now also on the ' . Tl('client') . "'s contacts." : ''));
                redirect('/inquiry?id=' . $newId);
            }
        }
        $originRef = ($inq && !empty($inq['lead_id'])) ? (string)ops_val("SELECT ref FROM leads WHERE id=?", [(int)$inq['lead_id']]) : '';
        view('ops/crm/inquiry_form', ['inq' => $inq, 'originRef' => $originRef, 'clients' => clients_list(), 'sbuOpts' => lk_options_or('sbu', OPS_SBUS),
            'sourceOpts' => INQUIRY_SOURCES, 'statusOpts' => crm_inquiry_status_opts(),
            //  Owner, 26 Nov 2026 (LP-20): "Assigned to" lists people of this enquiry's branch
            //  (the unit is checked when saving, as it can still change on the form).
            'users' => (function () use ($inq) {
                $all = ops_all("SELECT id, first_name, last_name, username FROM users WHERE is_active=1 ORDER BY first_name, username");
                $off = $inq ? (int)($inq['office_id'] ?? 0) : (int)(crm_inquiry_office_for_recorder() ?? 0);
                return function_exists('sales_people_covering') ? sales_people_covering($all, $off, '', (int)($inq['assigned_to'] ?? 0)) : $all;
            })()]);
        return;
    }
    //  DROP — closed without a quotation, with a reason (owner, 13 Nov 2026). Who may: whoever
    //  may already edit enquiries (the dropdown gave them this before). Refused once a quotation
    //  exists: from then on the enquiry follows that quotation. REOPEN undoes a drop.
    if (in_array($route, ['inquiry-drop', 'inquiry-reopen'], true) && $method === 'POST') {
        ops_require(can('mod.inquiries.edit'), 'You cannot change inquiries.');
        ops_require(crm_inquiry_can_write(), crm_inquiry_read_only_words());
        $inq = crm_inquiry_get((int)($_POST['id'] ?? 0));
        if (!$inq) { flash('That ' . Tl('inquiry') . ' no longer exists.', 'error'); redirect('/inquiries'); }
        ops_require(crm_inquiry_in_scope($inq), 'This ' . Tl('inquiry') . ' belongs to another branch.');
        $back = '/inquiry?id=' . (int)$inq['id'];   // Stage 3: "Where it stands" lives on the inquiry page now
        if (!crm_inquiry_can_work($inq)) { flash(crm_assignee_words((int)$inq['assigned_to'], Tl('inquiry')), 'error'); redirect($back); }
        $me = user_name(current_user());
        if ($route === 'inquiry-drop') {
            if ((int)ops_val("SELECT COUNT(*) FROM quotations WHERE inquiry_id=?", [(int)$inq['id']]))
                { flash('A ' . Tl('quote') . ' has been raised for ' . $inq['inquiry_no'] . ', so it follows that ' . Tl('quote') . ' — mark the ' . Tl('quote') . ' lost instead.', 'error'); redirect($back); }
            if ($inq['status'] === 'DROPPED') { flash($inq['inquiry_no'] . ' is already dropped.', 'warning'); redirect($back); }
            $why = (string)($_POST['drop_reason'] ?? ''); $note = trim((string)($_POST['drop_note'] ?? ''));
            if (!isset(INQUIRY_DROP_REASONS[$why])) { flash('Say why it is dropped — pick a reason.', 'error'); redirect($back); }
            $pdo->prepare("UPDATE crm_inquiries SET status='DROPPED', drop_reason=?, drop_note=?, dropped_by=?, dropped_at=? WHERE id=?")
                ->execute([$why, substr($note, 0, 300), $me, date('c'), (int)$inq['id']]);
            if (function_exists('act_log')) act_log('INQUIRY', (int)$inq['id'], 'SYSTEM', $inq['inquiry_no'] . ' dropped by ' . $me . ' — ' . INQUIRY_DROP_REASONS[$why], ['body' => $note, 'auto' => 1]);
            flash($inq['inquiry_no'] . ' dropped — ' . strtolower(INQUIRY_DROP_REASONS[$why]) . '.');
        } else {
            if ($inq['status'] !== 'DROPPED') { flash($inq['inquiry_no'] . ' is not dropped.', 'warning'); redirect($back); }
            $pdo->prepare("UPDATE crm_inquiries SET status='OPEN', drop_reason='', drop_note='', dropped_by='', dropped_at='' WHERE id=?")->execute([(int)$inq['id']]);
            if (function_exists('act_log')) act_log('INQUIRY', (int)$inq['id'], 'SYSTEM', $inq['inquiry_no'] . ' reopened by ' . $me, ['auto' => 1]);
            flash($inq['inquiry_no'] . ' is open again.');
        }
        redirect($back);
    }
    // Deleting an inquiry — administrators only, and never once a quotation has
    // been raised against it (that would orphan the quote and lose the trail).
    if ($route === 'inquiry-delete' && $method === 'POST') {
        ops_require(is_master() || can('mod.inquiries.delete'), 'Deleting an enquiry needs the Enquiries delete tick (Who can do what).');
        ops_require(crm_inquiry_can_write(), crm_inquiry_read_only_words());
        $id  = (int)($_POST['id'] ?? 0);
        $inq = $id ? crm_inquiry_get($id) : null;
        if (!$inq) { flash('That inquiry no longer exists.', 'error'); redirect('/inquiries'); }
        ops_require(crm_inquiry_in_scope($inq), 'This ' . Tl('inquiry') . ' belongs to another branch.');
        $quotes = (int)ops_val("SELECT COUNT(*) FROM quotations WHERE inquiry_id=?", [$id]);
        if ($quotes) {
            flash('A ' . Tl('quote') . ' has been raised against ' . $inq['inquiry_no'] . ', so it is part of the record and cannot be deleted. It follows that quotation; mark the quotation lost if the work is not coming.', 'error');
            redirect('/inquiries');
        }
        if (function_exists('act_log')) act_log('INQUIRY', $id, 'DELETED', 'Inquiry ' . $inq['inquiry_no'] . ' deleted — ' . (string)($inq['client_name'] ?? '') . ' (by ' . user_name(current_user()) . ')', ['office_id' => (int)($inq['office_id'] ?? 0) ?: '', 'sbu' => (string)($inq['sbu'] ?? ''), 'match_name' => (string)($inq['client_name'] ?? '')]);
        db()->prepare("DELETE FROM crm_inquiries WHERE id=?")->execute([$id]);
        flash('Inquiry ' . $inq['inquiry_no'] . ' deleted.');
        redirect('/inquiries');
    }
}

// ---------------------------------------------------------------------------
//  Handlers — Quotations (§2, §3, §4, §14, §23)
// ---------------------------------------------------------------------------
// M14 — ONE door for the whole quotation module; see lead_scope_gate() for the
// reasoning. Quotations are scoped by branch AND Business Unit in their list
// (scope_clause), so the object-level twin here is scope_allows(), not
// scope_office_allows().
//
// Three routes carry a child id rather than a quotation id, and are resolved to
// the quotation they belong to — an attached file and an approval step are
// exactly as confidential as the quote they hang off.
function crm_quote_scope_gate($route) {
    $id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
    // An approval names its STEP, not its quotation, so it is resolved before the
    // "no object named" exit below — otherwise an approval posted without an id
    // walked straight past the branch question (Sales audit SA-06).
    if ($route === 'quote-approve') {
        $id = (int)ops_val("SELECT quote_id FROM quote_approvals WHERE id=?", [(int)($_POST['step'] ?? $id)]);
    }
    if ($id <= 0) return;                       // a list, a new form: no object named
    if ($route === 'quote-file' || $route === 'quote-file-delete') {
        $id = (int)ops_val("SELECT quote_id FROM quote_files WHERE id=?", [$id]);
    }
    //  A follow-up names ITS OWN number, not the quotation's (test book SALB-046).
    if ($route === 'followup-compose') {
        $id = (int)ops_val("SELECT quote_id FROM quote_followups WHERE id=?", [$id]);
    }
    if ($id <= 0) return;
    $q = ops_one("SELECT office_id, sbu, owner_id, created_by FROM quotations WHERE id=?", [$id]);
    if (!$q) return;                            // no such quote — the route's own 404 answers
    //  Q10 — "own" / "team" (owner, 21 Nov 2026): a quotation is its owner's, else its maker's.
    //  DC-08, answer 6 A (owner, 12 Dec 2026): a quotation of a client with NO office opens to
    //  everyone — to READ only (the page and its PDF / files, nothing posted). Every change still
    //  needs the tests below.
    $q2 = ops_one("SELECT office_id, sbu, owner_id, created_by, client_id FROM quotations WHERE id=?", [$id]) ?: $q;
    if (!crm_quote_open_ok($q2) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET'
        && in_array($route, ['quote', 'quote-pdf', 'quote-doc', 'quote-file', 'quote-files'], true) && crm_quote_read_only_ok($q2)) {
        $GLOBALS['__quote_read_only'] = (string)(ops_val("SELECT name FROM offices WHERE id=?", [(int)($q2['office_id'] ?? 0)]) ?: 'another');
        return;
    }
    ops_require(!function_exists('sales_owner_allows') || sales_owner_allows((int) (crm_quote_owner_user_id($q) ?? 0), false),
                'This ' . Tl('quote') . ' belongs to someone outside the records you see (your "whose records" setting).');
    ops_require(scope_allows($q['office_id'] ?? null, $q['sbu'] ?? null),
                'This quotation is outside your office / branch scope.');
}

//  Foundation A (owner, 21 Nov 2026, Q6): downloading the quotation register is
//  its own switch — on day one on for everyone who could open it (docs/02 19r).
function crm_quote_can_export() { return is_master() || can('crm.quote.export'); }

//  DEF-06 (owner, 21 Nov 2026, option A): the figure before GST is the main figure
//  everywhere — it is what approvals, contracts and the board use. A quotation keeps
//  it as its subtotal; one registered from a portal with only a total, or an older
//  row with no subtotal, falls back to the total (nothing is invented).
function crm_quote_before_gst(array $r) {
    $sub = (float)($r['subtotal'] ?? 0); $tot = (float)($r['total_amount'] ?? 0);
    return $sub > 0 ? $sub : $tot;
}
//  The quotation register's columns (Stage 4, backend item 8). Each sort expression
//  is declared here — nothing from the request reaches SQL.
function crm_quote_dt_columns() {
    $sbuL = function_exists('lk_options_or') ? lk_options_or('sbu', OPS_SBUS) : OPS_SBUS;
    return [
        'no'       => ['label' => ucfirst(Tl('quote')), 'sort' => 'q.id', 'render' => fn($r) => ''],
        'client'   => ['label' => ucfirst(Tl('client')) . ' · subject', 'sort' => "COALESCE(NULLIF(bp.display_name,''), q.client_name)", 'render' => fn($r) =>
            '<b>' . e($r['client_disp'] ?: $r['client_name'] ?: '—') . '</b><div class="muted" style="font-size:12px">' . e($r['subject'] ?: '—') . '</div>'],
        'unit'     => ['label' => T('sbu'), 'sort' => 'q.sbu', 'render' => fn($r) => e($sbuL[$r['sbu']] ?? $r['sbu'] ?: '—')],
        'value'    => ['label' => 'Before GST', 'sort' => 'CASE WHEN q.subtotal>0 THEN q.subtotal ELSE q.total_amount END', 'num' => true, 'render' => fn($r) => ''],
        'contract' => ['label' => 'Contract', 'sort' => 'q.contract_number', 'render' => fn($r) => ''],
        'status'   => ['label' => 'Status', 'sort' => 'q.status', 'render' => fn($r) => ''],
        'owner'    => ['label' => 'Assigned to', 'sort' => 'ou.first_name', 'optional' => true, 'render' => function ($r) {
            $who = trim((string)($r['owner_first'] ?? '') . ' ' . (string)($r['owner_last'] ?? '')) ?: (string)($r['owner_username'] ?? '');
            return $who !== '' ? e($who) : '<span class="muted">' . e((string)($r['created_by'] ?? '') ?: '—') . '</span>'; }],
        'branch'   => ['label' => 'Branch', 'sort' => 'o.name', 'optional' => true, 'render' => fn($r) => !empty($r['office_name']) ? e($r['office_name']) : '<span class="muted">—</span>'],
        'created'  => ['label' => 'Created', 'sort' => 'q.created_at', 'optional' => true, 'render' => fn($r) => e(fdate(substr((string)$r['created_at'], 0, 10)))],
        'actions'  => ['label' => '', 'render' => fn($r) => ''],
    ];
}

//  Where a quotation's own handlers send the person afterwards: the quotation, or
//  the Approvals inbox when the decision was made there (Stage 4, item 12).
function crm_quote_back($q) { return (string)($GLOBALS['__quote_back'] ?? '') === '/approvals' ? '/approvals' : '/quote?id=' . (int)$q['id']; }
//  May this person withdraw this quotation from its approvers? (Stage 4, item 9 —
//  the preparer only: the person it is assigned to / who prepared it.)
function crm_quote_withdraw_problem($q) {
    $L = Tl('quote');
    if (empty($q['is_current'])) return 'This is an earlier revision — work on the current one.';
    if (($q['status'] ?? '') !== 'PENDING_APPROVAL') return 'Only a ' . $L . ' waiting for approval can be taken back to draft.';
    if (quote_is_locked($q)) return quote_lock_reason($q) ?: 'This ' . $L . ' has gone to the ' . Tl('client') . '.';
    if (!crm_quote_is_mine($q)) return 'Only the person who prepared this ' . $L . ' can take it back from its approvers.';
    return '';
}

function ops_crm_quotes($route, $method) {
    crm_quote_scope_gate($route);   // M14 — object-level branch scope, before anything reads an id
    $pdo = db();
    //  DEF-23 (owner, 21 Nov 2026, option A) — two addresses that never did anything now
    //  open the quotation register, instead of an empty page.
    //  Owner test Q-11 (23 Nov 2026): '/quotes-final' (plural) is typed as often as '/quote-final'.
    if ($route === 'quotes-export' || $route === 'quote-final' || $route === 'quotes-final') redirect('/quotes');
    if ($route === 'quotes') {
        //  Stage 4 (backend item 8, owner 21 Nov 2026): the register is paged, sorted and
        //  exported by the shared register, with filters by owner, branch and business unit
        //  and a search that also finds the contact and the contract number. The rows each
        //  person may see, the two "mine" lists and the headline counts are exactly as before.
        $mine = (string)($_GET['mine'] ?? '');
        $join = " FROM quotations q
            LEFT JOIN business_partners bp ON bp.id=q.client_id LEFT JOIN offices o ON o.id=q.office_id
            LEFT JOIN users ou ON ou.id=q.owner_id";
        $select = "SELECT q.*, bp.display_name client_disp, o.name office_name,
                          ou.first_name owner_first, ou.last_name owner_last, ou.username owner_username";
        $stateSets = ['open' => QUOTE_OPEN_STATES, 'pending' => QUOTE_PENDING_STATES, 'closed' => QUOTE_CLOSED_STATES, 'lost' => ['LOST'], 'expired' => ['EXPIRED']];
        $fy = fy_filter(); $fyW = ''; $fyA = [];
        $view = $_GET['v'] ?? 'all';   // all | open | pending | closed | lost | expired
        if ($mine === 'approve') {
            // "Awaiting my approval" — the exact set the dashboard's "quotes to
            // approve" counts: routed to me (by name, role, a generic step I may
            // sign, a delegation or an escalation) and inside my branch, because the
            // approval itself is refused outside it (SA-06). One function feeds both,
            // so the list can never disagree with the dashboard count.
            $ids = crm_quote_ids_awaiting_me();
            $w = [$ids ? 'q.id IN (' . implode(',', array_map('intval', $ids)) . ')' : '1=0']; $args = [];
            $view = 'pending';
        } elseif ($mine === 'contract') {
            // "Awaiting a contract number" — accepted quotes Accounts still has to
            // register. Same scope as quotes_awaiting_contract_count(), so the list
            // matches the dashboard task.
            [$cw, $args] = scope_clause('q.office_id', 'q.sbu');   // Accounts' queue: branch only, not Q10
            $w = ['q.is_current=1', "q.status='ACCEPTED'", "(q.contract_number IS NULL OR q.contract_number='')", $cw];
            $view = 'closed';
        } else {
            $mine = '';
            // EXPIRED is its OWN closed state, not a regretted loss — kept out of "lost"
            // so the win/loss numbers stay honest (Module 03).
            [$scopeW, $args] = scope_quote_clause('q.office_id', 'q.sbu');
            $w = [$scopeW, 'q.is_current=1'];
            if (isset($stateSets[$view])) { $set = $stateSets[$view]; $ph = implode(',', array_fill(0, count($set), '?')); $w[] = "q.status IN ($ph)"; foreach ($set as $s) $args[] = $s; }
            // Financial-year window (defaults to the current FY; "All years" removes it).
            [$fyW, $fyA] = fy_sql('q.created_at', $fy);
        }
        $qq = trim($_GET['q'] ?? '');
        if ($qq !== '' && $mine === '') {
            $w[] = '(q.quote_no LIKE ? OR q.subject LIKE ? OR q.client_name LIKE ? OR bp.display_name LIKE ? OR q.contact_name LIKE ? OR q.contract_number LIKE ?)';
            array_push($args, "%$qq%", "%$qq%", "%$qq%", "%$qq%", "%$qq%", "%$qq%");
        }
        //  The three new filters narrow the person's own rows; they never widen them.
        $fOwner = (int)($_GET['own'] ?? 0); $fBranch = (int)($_GET['br'] ?? 0); $fUnit = trim((string)($_GET['unit'] ?? ''));
        if ($mine === '') {
            if ($fOwner > 0) { $w[] = 'q.owner_id=?'; $args[] = $fOwner; }
            if ($fBranch > 0) { $w[] = 'q.office_id=?'; $args[] = $fBranch; }
            if ($fUnit !== '') { $w[] = 'q.sbu=?'; $args[] = $fUnit; }
        }
        $where = ' WHERE ' . implode(' AND ', $w) . $fyW;
        $allArgs = array_merge($args, $fyA);
        // headline counts (scope-respecting, and within the same FY window) — unchanged
        $counts = [];
        if ($mine === 'approve') $counts = ['open' => 0, 'pending' => 0, 'closed' => 0, 'lost' => 0];
        elseif ($mine === 'contract') $counts = ['open' => 0, 'pending' => 0, 'closed' => 0, 'lost' => 0];
        else {
            [$fyW2, $fyA2] = fy_sql('q.created_at', $fy);
            foreach (['open', 'pending', 'closed', 'lost', 'expired'] as $k) {
                [$sw, $sa] = scope_quote_clause('q.office_id', 'q.sbu'); $set = $stateSets[$k]; $ph = implode(',', array_fill(0, count($set), '?'));
                foreach ($set as $s) $sa[] = $s;
                $counts[$k] = (int)ops_val("SELECT COUNT(*) FROM quotations q WHERE $sw AND q.is_current=1 AND q.status IN ($ph)" . $fyW2, array_merge($sa, $fyA2));
            }
        }
        // §xxii — the same rows the screen shows (every page of them), as a spreadsheet.
        if (($_GET['export'] ?? '') === '1') {
            ops_require(crm_quote_can_export(), 'Downloading the ' . Tl('quote') . ' register needs the "Download quotations to Excel / CSV" permission.');
            csv_download('quotes-' . date('Y-m-d') . '.csv', crm_quotes_export(ops_all($select . $join . $where . " ORDER BY q.id DESC", $allArgs) ?: [])); return;
        }
        $cols = crm_quote_dt_columns();
        $dt = dt_state('quotes', $cols, ['default_sort' => 'no', 'default_dir' => 'desc', 'per' => 50]);
        $total = (int)ops_val("SELECT COUNT(*)" . $join . $where, $allArgs);
        $rows = ops_all($select . $join . $where . dt_sql_tail($dt, $cols, 'q.id DESC'), $allArgs) ?: [];
        //  What the filters offer: only owners, branches and units inside the person's own rows.
        [$sw0, $sa0] = scope_quote_clause('q.office_id', 'q.sbu');
        $owners = ops_all("SELECT DISTINCT u.id, u.first_name, u.last_name, u.username FROM quotations q JOIN users u ON u.id=q.owner_id
                           WHERE q.is_current=1 AND $sw0 ORDER BY u.first_name, u.username", $sa0) ?: [];
        $branches = ops_all("SELECT DISTINCT o.id, o.name FROM quotations q JOIN offices o ON o.id=q.office_id WHERE q.is_current=1 AND $sw0 ORDER BY o.name", $sa0) ?: [];
        $units = array_values(array_filter(array_map(fn($r) => (string)$r['sbu'],
                 ops_all("SELECT DISTINCT q.sbu FROM quotations q WHERE q.is_current=1 AND q.sbu<>'' AND $sw0", $sa0) ?: [])));
        view('ops/crm/quote_list', ['rows' => $rows, 'total' => $total, 'dt' => $dt, 'view' => $view, 'q' => $qq, 'counts' => $counts,
            'fy' => $mine === '' ? $fy['fy'] : current_fy(), 'mineApprove' => $mine === 'approve', 'mineContract' => $mine === 'contract',
            'awaitingMe' => count(crm_quote_ids_awaiting_me()),
            'toRegister' => (can('crm.contract.register') || is_master()) && function_exists('quotes_awaiting_contract_count') ? (int)quotes_awaiting_contract_count() : 0,
            'owners' => $owners, 'branches' => $branches, 'units' => $units, 'fOwner' => $fOwner, 'fBranch' => $fBranch, 'fUnit' => $fUnit]);
        return;
    }
    // §xv — a quote we did not write (client / tender portal) still belongs in the
    // register. Same record, marked with where it came from, so the win/loss and
    // follow-up numbers stay honest.
    if ($route === 'quote-external') {
        ops_require(can('crm.quote.create') || is_master(), 'You cannot add ' . Tlp('quote') . '.');
        if ($method === 'POST') {
            $b = $_POST;
            $cid = ($b['client_id'] ?? '') !== '' ? (int)$b['client_id'] : null;
            // The same figure rules as a quotation written here, plus the total typed in.
            $qp = crm_quote_figures_problem($b) ?: figures_problem([[$b['total_amount'] ?? '', 'The quotation total', 0, null]]);
            if ($qp !== '') { flash($qp . ' Nothing was saved.', 'error'); redirect('/quote-external'); }
            // What a portal registration may say about itself. It was lodged, so
            // it is SENT; or the bid is already known to be lost. A win is recorded
            // on the quotation afterwards by the person assigned, through the same
            // acceptance every quotation goes through — never typed in here.
            $extStatus = (string)($b['status'] ?? 'SENT');
            if (!in_array($extStatus, ['SENT', 'LOST'], true)) {
                flash('Register it as sent (or lost). Once it is on the register, the person assigned records the '
                    . Tl('client') . "'s acceptance on it, so the order is set up the same way as every other. Nothing was saved.", 'error');
                redirect('/quote-external');
            }
            if ($cid === null && trim((string)($b['client_name'] ?? '')) === '') { flash('Name the ' . Tl('client') . ' it was lodged with. Nothing was saved.', 'error'); redirect('/quote-external'); }
            if ($cid && $extStatus === 'SENT' && ($tb = partner_trade_block($cid)) !== '') { flash($tb . ' Nothing was saved.', 'error'); redirect('/quote-external'); }
            //  DC-08 (owner, 12 Dec 2026): the same office rule as a quotation made here.
            if ($cid && ($cp = crm_client_quote_problem($cid)) !== '') { flash($cp, 'error'); redirect('/quote-external'); }
            if (($op = crm_quote_office_problem($b['office_id'] ?? '')) !== '') { flash($op, 'error'); redirect('/quote-external'); }
            if (trim((string)($b['origin'] ?? '')) === '') { flash('Say where it was lodged — the portal or channel. Nothing was saved.', 'error'); redirect('/quote-external'); }
            // The total must be the lines' total when lines are given, or the
            // register and the order drawn down against it tell two stories.
            $lineSum = 0.0; $hasLine = false;
            foreach ((array)($b['l_desc'] ?? []) as $i => $d) {
                $lq = (float)(($b['l_qty'] ?? [])[$i] ?? 0); $lr = (float)(($b['l_rate'] ?? [])[$i] ?? 0);
                if (trim((string)$d) === '' && $lq == 0 && $lr == 0) continue;
                $hasLine = true;
                $lineSum += (float)((($b['l_amount'] ?? [])[$i] ?? 0) ?: ($lq * $lr));
            }
            $typed = (float)($b['total_amount'] ?? 0);
            if ($hasLine && abs($lineSum - $typed) > 1) {
                flash('The total (' . fmoney($typed) . ') does not match its lines (' . fmoney($lineSum) . '). Correct one of them. Nothing was saved.', 'error');
                redirect('/quote-external');
            }
            if (!$hasLine && $typed <= 0) { flash('Enter the total that was quoted, or its lines. Nothing was saved.', 'error'); redirect('/quote-external'); }
            $no = trim($b['quote_no'] ?? '') ?: crm_next_quote_no();
            // §3 — an external quotation carries the number the client or the
            // portal gave it, so it is the one place a duplicate can be typed in.
            if (quote_no_taken($no, 0)) {
                flash(ucfirst(Tl('quote')) . ' number ' . $no . ' is already on the register. '
                    . 'Every ' . Tl('quote') . ' number must be unique — check the register, or leave the box empty '
                    . 'and one will be allotted.', 'error');
                redirect('/quote-external');
            }
            $cols = ['quote_no','rev','is_current','status','origin','origin_portal','origin_ref','client_id','client_name',
                'contact_name','contact_email','contact_mobile','sbu','office_id','subject','product_category',
                'inspection_types','total_amount','subtotal','gst_pct','payment_terms','sent_at','owner_id','created_by','created_at'];
            $sub = (float)($b['total_amount'] ?? 0);
            $vals = [$no, 0, 1, $extStatus, $b['origin'] ?? 'CLIENT_PORTAL', trim($b['origin_portal'] ?? ''), trim($b['origin_ref'] ?? ''),
                $cid, $cid ? crm_client_name($cid) : trim($b['client_name'] ?? ''),
                trim($b['contact_name'] ?? ''), trim($b['contact_email'] ?? ''), trim($b['contact_mobile'] ?? ''),
                $b['sbu'] ?? '', ($b['office_id'] ?? '') !== '' ? (int)$b['office_id'] : null, trim($b['subject'] ?? ''),
                product_category_canon($b['product_category'] ?? ''),
                implode(',', array_filter((array)($b['inspection_types'] ?? []))),
                $sub, $sub, 0, trim($b['payment_terms'] ?? ''),
                trim($b['submitted_on'] ?? '') ?: date('c'), current_user()['id'] ?? null, user_name(current_user()), date('c')];
            $pdo->prepare("INSERT INTO quotations (" . implode(',', $cols) . ") VALUES (" . implode(',', array_fill(0, count($cols), '?')) . ")")->execute($vals);
            $id = (int)$pdo->lastInsertId();
            // Line items on an external quote too. Without them the quantities an
            // open order is drawn down against do not exist, so nothing can tell
            // that an ARC won through a portal has been served out.
            $nLines = crm_save_lines_from_post($id, $b); crm_quote_fill_unit_from_lines($id);
            crm_log_created($id, 'registered from ' . (lk_options_or('quote_origin', QUOTE_ORIGINS)[$b['origin'] ?? ''] ?? 'an external portal')
                . ($nLines ? ' with ' . $nLines . ' line item(s)' : ''));
            if ($extStatus === 'SENT') crm_schedule_followups($id);
            if ($extStatus === 'LOST') $pdo->prepare("UPDATE quotations SET lost_reason_other=? WHERE id=?")->execute(['Registered as lost from ' . trim((string)($b['origin_portal'] ?? '') ?: 'the portal'), $id]);
            flash("$no registered.");
            redirect('/quote?id=' . $id);
        }
        view('ops/crm/quote_external', [
            'clients' => clients_list(), 'offices' => crm_quote_own_offices(),   // DC-08: own offices only
            'sbuOpts' => lk_options_or('sbu', OPS_SBUS), 'origins' => lk_options_or('quote_origin', QUOTE_ORIGINS),
            'svcOpts' => lk_options_or('inspection_type', INSPECTION_TYPES),
            'payTerms' => lk_options_or('payment_term', PAYMENT_TERMS),
            'statuses' => lk_options_or('quote_status', QUOTE_STATUS), 'prodCats' => product_categories_all(),
            'unitOpts' => lk_options_or('charge_unit', CHARGE_UNITS),
        ]);
        return;
    }
    // §ii — contact + addresses for the client just picked on the quote form.
    if ($route === 'quote-client') {
        header('Content-Type: application/json');
        $cid = (int)($_GET['id'] ?? 0);
        //  DC-08 (owner, 12 Dec 2026): another office's client cannot be quoted, so its contacts and
        //  commercial terms are not handed to the form — the form says why instead.
        $blocked = crm_client_quote_problem($cid);
        if ($blocked !== '') {
            echo json_encode(['blocked' => preg_replace('/ Nothing was saved\.$/', '', $blocked), 'contact' => null, 'contacts' => [],
                'home_office' => '', 'commercials' => null, 'addresses' => [], 'history' => quote_history_json($cid, (int)($_GET['exclude'] ?? 0))]);
            return;
        }
        $contacts = crm_client_contacts($cid);
        $primary = $contacts[0] ?? null;
        // The commercial terms agreed with this customer on the master, so the
        // quote starts from what was already settled instead of being re-typed.
        $cli = ops_one("SELECT payment_terms, credit_days, gstin, state, home_branch_id FROM business_partners WHERE id=?", [$cid]);
        echo json_encode([
            'contact' => $primary ? [
                'name'   => $primary['name'] ?? '',
                'email'  => $primary['email'] ?? '',
                'mobile' => ($primary['mobile'] ?? '') ?: ($primary['phone'] ?? ''),
            ] : null,
            'contacts'  => $contacts,
            // The client's base/home office — line items default to it.
            'home_office' => $cli && $cli['home_branch_id'] !== null ? (string)$cli['home_branch_id'] : '',
            'commercials' => $cli ? [
                'payment_terms' => (string)($cli['payment_terms'] ?? ''),
                'credit_days'   => (string)($cli['credit_days'] ?? ''),
                'gstin'         => (string)($cli['gstin'] ?? ''),
                'state'         => (string)($cli['state'] ?? ''),
            ] : null,
            'addresses' => crm_client_addresses($cid),
            // What we have already quoted this customer's whole group. The one
            // being edited, if any, is left out so it does not list itself.
            'history'   => quote_history_json($cid, (int)($_GET['exclude'] ?? 0)),
        ]);
        return;
    }
    if ($route === 'partner-address') {
        // The registered address and a contact for a single partner (a vendor
        // picked on a quote site row, a manufacturer, etc.), so its site details
        // fill in by themselves instead of being copied by hand.
        header('Content-Type: application/json');
        $pid = (int)($_GET['id'] ?? 0);
        //  Contact detail keeps the office boundary (docs/02 19ab9 (5)): another office's vendor
        //  is picked by name; its address is typed on the site row (owner, 1 Dec 2026).
        if (function_exists('partner_readable') && !partner_readable($pid)) {
            echo json_encode(['address' => null, 'contact' => null, 'addresses' => [], 'restricted' => true]); return;
        }
        $addrs = crm_client_addresses($pid);
        $primary = $addrs[0] ?? null;
        $contacts = function_exists('crm_client_contacts') ? crm_client_contacts($pid) : [];
        $c = $contacts[0] ?? null;
        echo json_encode([
            'address' => $primary ? [
                'label'   => (string)($primary['label'] ?? ''),
                'line1'   => (string)($primary['line1'] ?? ''),
                'line2'   => (string)($primary['line2'] ?? ''),
                'city'    => (string)($primary['city'] ?? ''),
                'state'   => (string)($primary['state'] ?? ''),
                'pincode' => (string)($primary['pincode'] ?? ''),
                'country' => (string)($primary['country'] ?? 'India'),
            ] : null,
            'contact' => $c ? [
                'name'   => (string)($c['name'] ?? ''),
                'mobile' => (string)(($c['mobile'] ?? '') ?: ($c['phone'] ?? '')),
            ] : null,
            //  Every address, so a vendor with several works can add each as a site (owner, 1 Dec 2026).
            'addresses' => array_map(fn($a) => ['label' => (string)($a['label'] ?? ''), 'address_type' => (string)($a['address_type'] ?? ''),
                'line1' => (string)($a['line1'] ?? ''), 'line2' => (string)($a['line2'] ?? ''), 'city' => (string)($a['city'] ?? ''),
                'state' => (string)($a['state'] ?? ''), 'pincode' => (string)($a['pincode'] ?? ''), 'country' => (string)($a['country'] ?? 'India')], $addrs),
        ]);
        return;
    }
    if ($route === 'quote-new' || $route === 'quote-edit') {
        ops_require(crm_quote_can_create(), 'You cannot create or edit quotations.');
        $q = null;
        if ($route === 'quote-edit') {
            $q = crm_quote_get((int)($_GET['id'] ?? 0)); if (!$q) { http_response_code(404); view('notfound'); return; }
            //  Assigned to someone (owner, 14 Nov 2026, option C): they and the people above them edit it.
            if (!crm_quote_can_work($q)) { flash(crm_assignee_words((int)crm_quote_owner_user_id($q), Tl('quote')), 'error'); redirect('/quote?id=' . $q['id']); }
            // §xix — an accepted or lost quote is read-only until an unlock is granted.
            if (quote_is_locked($q)) {
                flash('This ' . Tl('quote') . ' is ' . strtolower(lk_options_or('quote_status', QUOTE_STATUS)[$q['status']] ?? $q['status'])
                    . ' and is locked. Raise a re-edit request from the ' . Tl('quote') . ' page — only the Super Admin can grant it.', 'error');
                redirect('/quote?id=' . $q['id']);
            }
        }
        $refused = null;   // a refused save draws the form again from what was posted
        if ($method === 'POST') {
            $b = $_POST;
            //  A service type taken off the list after this quotation was made is not "unticked" by the
            //  person saving it — the form simply cannot show it (owner, 27 Nov 2026, decision 4b).
            if ($q) $b = crm_quote_keep_retired_services((int)$q['id'], $b);
            // A double click, or the same form sent twice, saves once (SA-26): the
            // form carries a one-time key, and a key already used opens the
            // quotation it created instead of making a second one.
            $once = trim((string)($b['form_once'] ?? ''));
            if (!$q && $once !== '' && !empty($_SESSION['quote_form_once'][$once])) {
                flash('That ' . Tl('quote') . ' was already saved — here it is.', 'warning');
                redirect('/quote?id=' . (int)$_SESSION['quote_form_once'][$once]);
            }
            $cid = ($b['client_id'] ?? '') !== '' ? (int)$b['client_id'] : null;
            if ($q && ($stale = stale_edit_block('quotations', $q['id'], $b['row_version'] ?? '')) !== '') $refused = $stale;
            elseif (($qp = crm_quote_figures_problem($b)) !== '') $refused = $qp . ' Nothing was saved.';
            // A draft needs only what makes it a draft of something: who it is for
            // and what it is about. Everything else can wait for submission.
            elseif ($cid === null && trim((string)($b['client_name'] ?? '')) === '')
                $refused = 'Say who the ' . Tl('quote') . ' is for — pick the ' . Tl('client') . ', or type their name. Nothing was saved.';
            elseif (trim((string)($b['subject'] ?? '')) === '')
                $refused = 'Give the ' . Tl('quote') . ' a subject — what is being offered. Nothing was saved.';
            //  The live database keeps 255 letters; a longer subject was cut without a word (SALB-011).
            elseif (mb_strlen(trim((string)($b['subject'] ?? ''))) > 255)
                $refused = 'The subject is ' . mb_strlen(trim((string)$b['subject'])) . ' letters long — keep it to 255 and put the rest in the scope / terms. Nothing was saved.';
            // D-12 — a blacklisted, inactive, on-hold or blocked customer gets no
            // quotation (new, or moved onto them by an edit).
            elseif ($cid && ($tb = partner_trade_block($cid)) !== '') $refused = $tb;
            //  DC-08 (owner, 12 Dec 2026): nobody quotes another office's client. Checked when the client
            //  is picked or changed — an older quotation already on that client is left as it was.
            elseif ($cid && (!$q || (int)($q['client_id'] ?? 0) !== (int)$cid) && ($cp = crm_client_quote_problem($cid)) !== '') $refused = $cp;
            elseif (($op = crm_quote_office_problem($b['office_id'] ?? '', $q)) !== '') $refused = $op;
            // DEF-SAL-037 — browser Back brings the form again with a FRESH one-time key (pages are not
            // cached), so the key alone cannot see the repeat. The same person, for the same customer and
            // subject, within 15 minutes, is treated as the same quotation: say so and link to it. A real
            // second quotation is one tick away ("Save it as a separate quotation").
            //  A repeat is the SAME quotation: same lines too, and the earlier one still an untouched draft.
            //  A deliberate second quotation ("Quote again", a revised scope) differs, or follows one that
            //  has moved on (sent, lost), and is never held.
            if ($refused === null && !$q && ($b['dup_ok'] ?? '') !== '1') {
                $dupName = $cid ? '' : trim((string)($b['client_name'] ?? ''));
                $dupOf = ops_one("SELECT id, quote_no, created_at FROM quotations WHERE created_by=? AND subject=? AND status='DRAFT' AND "
                    . ($cid ? "client_id=?" : "client_id IS NULL AND COALESCE(client_name,'')=?") . " AND created_at>=? ORDER BY id DESC LIMIT 1",
                    [user_name(current_user()), trim((string)($b['subject'] ?? '')), $cid ? (int)$cid : $dupName, date('c', time() - 900)]) ?: null;
                if ($dupOf) {
                    $fp = function (array $rows) { $o = []; foreach ($rows as $r) $o[] = mb_strtolower(trim((string)$r[0])) . '|' . round((float)$r[1], 3) . '|' . round((float)$r[2], 2) . '|' . trim((string)$r[3]);
                        sort($o); return implode("\n", $o); };
                    $posted = []; foreach ((array)($b['l_desc'] ?? []) as $i => $d) {
                        $qq = ((array)($b['l_qty'] ?? []))[$i] ?? ''; $rr = ((array)($b['l_rate'] ?? []))[$i] ?? '';
                        if (trim((string)$d) === '' && (float)$qq == 0.0 && (float)$rr == 0.0) continue;
                        $posted[] = [$d, $qq, $rr, ((array)($b['l_unit'] ?? []))[$i] ?? ''];
                    }
                    $saved = array_map(fn($r) => [$r['description'], $r['qty'], $r['rate'], $r['unit']],
                        ops_all("SELECT description, qty, rate, unit FROM quote_lines WHERE quote_id=?", [(int)$dupOf['id']]) ?: []);
                    if ($fp($posted) !== $fp($saved)) $dupOf = null;
                }
                if ($dupOf) $refused = 'You saved this same ' . Tl('quote') . ' (' . $dupOf['quote_no'] . ') a few minutes ago, so it was not saved again. Open '
                    . $dupOf['quote_no'] . ' below — or, if this really is a separate ' . Tl('quote') . ', tick "Save it as a separate ' . Tl('quote') . '" and press Create again.';
            }
            // D-11 A — prices changed away from the costing need the creator and a note.
            if ($refused === null && $q) { [$cep, $costingOf] = crm_quote_costing_edit_problem($q, $b); if ($cep !== '') $refused = $cep; }
        }
        if ($method === 'POST' && $refused === null) {
            // §i — when a client is picked, the free-text name is ignored entirely.
            $hdr = [
                'client_id' => $cid, 'client_name' => $cid ? crm_client_name($cid) : trim($b['client_name'] ?? ''),
                'contact_name' => trim($b['contact_name'] ?? ''), 'contact_email' => trim($b['contact_email'] ?? ''), 'contact_mobile' => trim($b['contact_mobile'] ?? ''),
                'sbu' => $b['sbu'] ?? '', 'office_id' => ($b['office_id'] ?? '') !== '' ? (int)$b['office_id'] : ($q ? ($q['office_id'] ?? null) : (crm_quote_default_office() ?: null)), 'subject' => trim($b['subject'] ?? ''),
                // Executing offices: the header office is primary, plus any others (§iii).
                'exec_office_ids' => implode(',', array_map('intval', array_filter((array)($b['exec_office_ids'] ?? [])))),
                'inspection_types' => implode(',', array_filter((array)($b['inspection_types'] ?? []))),
                'product_category' => product_category_canon($b['product_category'] ?? ''),
                'origin' => $b['origin'] ?? 'OWN', 'origin_portal' => trim($b['origin_portal'] ?? ''),
                'origin_ref' => trim($b['origin_ref'] ?? ''),
                'terms_conditions' => (string)($b['terms_conditions'] ?? ''),
                'signatory_user_id' => ($b['signatory_user_id'] ?? '') !== '' ? (int)$b['signatory_user_id'] : null,
                'site_location' => trim($b['site_location'] ?? ''), 'location_type' => $b['location_type'] ?? 'REGISTERED',
                // The manufacturer / vendor site the inspection is at. Captured on
                // the quote so raising the work-order carries it straight through,
                // instead of the site being re-chosen (or lost) at the call.
                'vendor_id' => ($b['vendor_id'] ?? '') !== '' ? (int)$b['vendor_id'] : null,
                'currency' => $b['currency'] ?? 'INR', 'validity_days' => (int)($b['validity_days'] ?? 30),
                'payment_terms' => trim($b['payment_terms'] ?? ''), 'advance_pct' => (float)($b['advance_pct'] ?? 0),
                'advance_required' => !empty($b['advance_required']) ? 1 : 0, 'report_vs_payment' => !empty($b['report_vs_payment']) ? 1 : 0,
                'gst_pct' => (float)($b['gst_pct'] ?? 18),
            ];
            if ($q) {
                $before = crm_quote_commercial_print($q['id']);
                $set = implode(',', array_map(fn($k) => "$k=?", array_keys($hdr)));
                $pdo->prepare("UPDATE quotations SET $set, updated_at=? WHERE id=?")->execute(array_merge(array_values($hdr), [date('c'), $q['id']]));
                // Sites first — line items point at them by id.
                crm_save_locations($q['id'], $b);
                crm_save_lines($q['id'], $b); crm_quote_recalc($q['id']); crm_quote_fill_unit_from_lines($q['id']);
                if (function_exists('sp_quote_save')) sp_quote_save((int)$q['id'], $b);   // owner, 4 Dec 2026 — special-day rates
                // D-07 — any change to the commercial terms or the terms &
                // conditions cancels an approval, given or in progress. What
                // was approved is no longer what would be sent.
                $voided = false;
                if (in_array($q['status'], ['PENDING_APPROVAL', 'APPROVED'], true) && crm_quote_commercial_print($q['id']) !== $before) {
                    $pdo->prepare("DELETE FROM quote_approvals WHERE quote_id=?")->execute([$q['id']]);
                    $pdo->prepare("UPDATE quotations SET status='DRAFT', submitted_at='' WHERE id=?")->execute([$q['id']]);
                    $now = crm_quote_get($q['id']);
                    crm_log_change($q['id'], 'Edited — the commercial terms changed, so the ' . ($q['status'] === 'APPROVED' ? 'approval' : 'approval in progress')
                        . ' was cancelled (total ' . fmoney($q['total_amount']) . ' → ' . fmoney($now['total_amount'] ?? 0) . ').');
                    $voided = true;
                } else {
                    crm_log_change($q['id'], 'Edited');
                }
                if (!empty($costingOf))
                    crm_log_change($q['id'], 'Prices changed away from costing ' . $costingOf['code'] . ' — note: ' . trim((string)$b['costing_note']));
                if (function_exists('custid_quote_set_location')) custid_quote_set_location((int) $q['id'], $b);
                flash($voided
                    ? ucfirst(Tl('quote')) . ' saved. Because its commercial terms changed, the approval was cancelled — submit it for approval again.'
                    : ucfirst(Tl('quote')) . ' saved.', $voided ? 'warning' : 'success');
                redirect('/quote?id=' . $q['id']);
            } else {
                $no = crm_next_quote_no();
                $inqId = ($b['inquiry_id'] ?? '') !== '' ? (int)$b['inquiry_id'] : null;
                if ($inqId && !crm_inquiry_in_scope(crm_inquiry_get($inqId))) $inqId = null;
                //  An assigned enquiry is quoted by its assignee or the people above them (option C), and its
                //  quotation is assigned to the same person — so the same people work on it.
                $inqRow = $inqId ? crm_inquiry_get($inqId) : null;
                if ($inqRow && !crm_inquiry_can_work($inqRow)) { flash(crm_assignee_words((int)$inqRow['assigned_to'], Tl('inquiry')), 'error'); redirect('/inquiry?id=' . (int)$inqId); }
                $ownerId = ($inqRow && !empty($inqRow['assigned_to']) && ops_val("SELECT 1 FROM users WHERE id=? AND COALESCE(is_active,1)=1", [(int)$inqRow['assigned_to']]))
                         ? (int)$inqRow['assigned_to'] : (current_user()['id'] ?? null);
                // The lead this was raised from, so it shows back on that lead.
                $leadId = ($b['lead_id'] ?? '') !== '' ? (int)$b['lead_id'] : null;
                $cols = array_merge(['quote_no', 'rev', 'is_current', 'inquiry_id', 'lead_id', 'status', 'owner_id', 'created_by', 'created_at'], array_keys($hdr));
                $vals = array_merge([$no, 0, 1, $inqId, $leadId, 'DRAFT', $ownerId, user_name(current_user()), date('c')], array_values($hdr));
                $ph = implode(',', array_fill(0, count($cols), '?'));
                $pdo->prepare("INSERT INTO quotations (" . implode(',', $cols) . ") VALUES ($ph)")->execute($vals);
                $id = $pdo->lastInsertId();
                if ($once !== '') $_SESSION['quote_form_once'][$once] = (int)$id;
                if (function_exists('custid_quote_set_location')) custid_quote_set_location((int) $id, $b);
                crm_save_locations($id, $b);
                crm_save_lines($id, $b); crm_quote_recalc($id); crm_quote_fill_unit_from_lines($id);
                if (function_exists('sp_quote_save')) sp_quote_save((int)$id, $b);   // owner, 4 Dec 2026 — special-day rates
                try { $leadRef = $leadId ? (string) ops_val("SELECT ref FROM leads WHERE id=?", [$leadId]) : ''; } catch (Throwable $e) { $leadRef = ''; }
                crm_log_created((int)$id, $inqRow ? 'from ' . Tl('inquiry') . ' ' . $inqRow['inquiry_no'] : ($leadId ? 'from lead ' . ($leadRef !== '' ? $leadRef : '#' . $leadId) : 'as a new ' . Tl('quote')));
                if ($inqId) crm_inquiry_sync((int)$inqId);
                // Carry the lead's attachments onto the quote, so the customer's
                // RFQ, specs and correspondence stay for future reference.
                if ($leadId && function_exists('lead_files_carry_to_quote')) {
                    $moved = lead_files_carry_to_quote($leadId, (int)$id);
                    if ($moved) crm_log_change((int)$id, $moved . ' file(s) carried over from the lead');
                }
                flash($leadId ? "$no created. It is saved on the lead too — Back takes you to the lead." : "$no created.");
                redirect('/quote?id=' . $id);
            }
        }
        // A refused save: say why, and draw the form again from what was posted.
        $posted = null; $pLines = null; $pLocs = null;
        if ($refused !== null) { flash($refused, 'error'); [$posted, $pLines, $pLocs] = crm_quote_posted_form($_POST); }
        $preInq = (!$q && ($_GET['inquiry'] ?? '') !== '') ? crm_inquiry_get((int)$_GET['inquiry']) : null;
        if ($preInq && !crm_inquiry_in_scope($preInq)) $preInq = null;   // another branch's enquiry is not quoted from here
        if ($preInq && !crm_inquiry_can_work($preInq)) { flash(crm_assignee_words((int)$preInq['assigned_to'], Tl('inquiry')), 'error'); redirect('/inquiry?id=' . (int)$preInq['id']); }
        // Quoting straight off a lead. The lead carries the company, the contact
        // and the requirement, so none of it is re-typed; if the lead is linked
        // to a customer on the master, that customer is pre-selected.
        $preLead = null;
        if (!$q && ($_GET['lead'] ?? '') !== '' && function_exists('lead_row')) {
            $ld = lead_row((int)$_GET['lead']);
            if ($ld) {
                $subj = trim(preg_replace('/\s+/', ' ', (string)$ld['requirement']));
                if (mb_strlen($subj) > 180) $subj = mb_substr($subj, 0, 177) . '...';
                $preLead = [
                    'id' => (int)$ld['id'], 'ref' => (string)$ld['ref'],
                    'client_id' => (int)($ld['partner_id'] ?? 0) ?: '',
                    'client_name' => (int)($ld['partner_id'] ?? 0) ? '' : (string)$ld['company_name'],
                    'contact_name' => (string)$ld['contact_name'], 'contact_email' => (string)$ld['contact_email'],
                    'contact_mobile' => (string)$ld['contact_phone'], 'sbu' => (string)($ld['sbu'] ?? ''),
                    'subject' => $subj !== '' ? $subj : ('From lead ' . $ld['ref']),
                ];
            }
        }
        // Field #2 — quoting straight for a client (e.g. from their PO tab, when they
        // have no quotation yet): pre-select the client so the order can name it.
        $preClient = null;
        if (!$q && !$preLead && !$preInq && ($_GET['client'] ?? '') !== '') {
            $pc = (int)$_GET['client'];
            if ($pc && ops_val("SELECT id FROM business_partners WHERE id=? AND is_client=1", [$pc]))
                $preClient = ['client_id' => $pc];
        }
        view('ops/crm/quote_form', ['q' => $q, 'lines' => $pLines ?? ($q ? crm_quote_lines($q['id']) : []), 'preInq' => $preInq, 'preLead' => $preLead, 'preClient' => $preClient,
            'locations' => $pLocs ?? ($q ? crm_quote_locations($q['id']) : []), 'posted' => $posted, 'dupOf' => $dupOf ?? null,
            //  Owner, 1 Dec 2026 (Q-01): several vendors on a quotation — other offices' vendors are
            //  listed by name too (the same list as the inspection call, docs/02 19ab9 (5)).
            'clients' => clients_list(), 'vendors' => function_exists('vendors_for_call') ? vendors_for_call() : vendors_list(), 'offices' => offices_list(), 'ownOffices' => crm_quote_own_offices($q['office_id'] ?? null), 'sbuOpts' => lk_options_or('sbu', OPS_SBUS),
            'svcOpts' => lk_options_or('inspection_type', INSPECTION_TYPES), 'unitOpts' => lk_options_or('charge_unit', CHARGE_UNITS),
            'orderOpts' => lk_options_or('order_type', ORDER_TYPES), 'locTypes' => lk_options_or('site_location_type', SITE_LOCATION_TYPES),
            'payTerms' => lk_options_or('payment_term', PAYMENT_TERMS), 'origins' => lk_options_or('quote_origin', QUOTE_ORIGINS),
            'actBySbu' => activity_options_by_sbu(), 'prodCats' => product_categories_all(),
            'signatories' => crm_signatories(), 'defaultTerms' => crm_default_terms(),
            'clientTypes' => crm_client_inspection_types(),
            'delivOpts' => deliverable_options()]);
        return;
    }
    if ($route === 'quote') {
        $q = crm_quote_get((int)($_GET['id'] ?? 0)); if (!$q) { http_response_code(404); view('notfound'); return; }
        $base = (int)($q['parent_id'] ?: $q['id']);
        // The order's jobs and calls, with the invoiced figure through the §28 revenue
        // reader switch (P9). Jobs carry `_invoiced`; each call's `invoiced` is recomputed
        // through the same reader so the order-360 agrees with every other revenue view.
        $orderJobs = ops_all("SELECT j.id, j.job_code, j.stage, j.closed_flag, j.invoice_raised, j.invoice_amount, j.payment_received, j.payment_amount, i.name inspector_name FROM jobs j LEFT JOIN inspectors i ON i.id=j.inspector_id WHERE j.quotation_id=? ORDER BY j.id", [$q['id']]) ?: [];
        $ojLedger = function_exists('revrecon_ledger_net_map') ? revrecon_ledger_net_map(array_map(fn($j) => (int)$j['id'], $orderJobs)) : [];
        foreach ($orderJobs as &$oj) $oj['_invoiced'] = function_exists('job_invoiced_amount') ? job_invoiced_amount($oj, $ojLedger[(int)$oj['id']] ?? 0) : (float)($oj['invoice_amount'] ?? 0);
        unset($oj);
        $orderCalls = ops_all(
            "SELECT c.id, c.call_code, c.created_at, c.status, c.contract_number,
                    (SELECT COUNT(*) FROM jobs j WHERE j.call_id=c.id) job_count,
                    (SELECT COALESCE(SUM(j.invoice_amount),0) FROM jobs j WHERE j.call_id=c.id AND j.invoice_raised=1) invoiced,
                    (SELECT COALESCE(SUM(CASE WHEN j.payment_received=1 THEN j.payment_amount ELSE 0 END),0) FROM jobs j WHERE j.call_id=c.id) received
             FROM calls c
             WHERE c.quotation_id=? OR (COALESCE(c.contract_number,'')<>'' AND c.contract_number=?)
             ORDER BY c.id DESC",
            [$q['id'], (string)($q['contract_number'] ?? '')]) ?: [];
        if (function_exists('call_invoiced_map') && $orderCalls) {
            $ocInv = call_invoiced_map(array_map(fn($c) => (int)$c['id'], $orderCalls));
            foreach ($orderCalls as &$oc) $oc['invoiced'] = $ocInv[(int)$oc['id']] ?? (float)($oc['invoiced'] ?? 0);
            unset($oc);
        }
        //  Owner, 12 Nov 2026 — a quotation made from a lead "goes to Sales →
        //  Quotes and does not return to the lead". It now sits UNDER its lead:
        //  Home › Sales › Leads › L-0012 · Acme › Q-…, and Back goes to the lead.
        if (function_exists('nav_under') && ($ql = crm_quote_lead_link($q))) nav_under('quote', 'leads', $ql);
        //  …and one made from a DEAL sits under its deal (bounce list 2.4, 13 Nov 2026):
        //  Back used to leave the deal behind and land in the quotation register.
        elseif (function_exists('nav_under') && ($qd = crm_quote_deal_link($q))) nav_under('quote', 'opportunities', $qd);
        view('ops/crm/quote_detail', [
            'q' => $q, 'lines' => crm_quote_lines($q['id']),
            'preorderOn' => preorder_checklist_enabled(), 'preorderItems' => preorder_checklist_items_for($q),
            'preorderState' => preorder_checklist_state($q), 'preorderRequireAll' => preorder_checklist_require_all(),
            'preorderCanWaive' => crm_quote_checklist_can_waive($q),
            'revs' => ops_all("SELECT id, rev, status, total_amount, is_current, created_at, created_by FROM quotations WHERE quote_no=? ORDER BY rev", [$q['quote_no']]),
            'hist' => ops_all("SELECT * FROM quote_revisions WHERE quote_id=? ORDER BY rev DESC, id DESC", [$base]),
            'followups' => ops_all("SELECT * FROM quote_followups WHERE quote_id=? ORDER BY due_date", [$q['id']]),
            'approvals' => crm_approvals($q['id']),
            'lostReasons' => lk_options_or('quote_lost_reason', QUOTE_LOST_REASONS),
            'canApprove' => can('crm.quote.approve') || is_master(), 'canSend' => (can('crm.quote.send') || is_master()) && crm_quote_can_work($q),
            //  Owner, 14 Nov 2026: "Suppose I cannot submit quote for approval then why I am being shown
            //  submit quote for approval." The button is drawn only for someone the server lets submit,
            //  and only when nothing would refuse it — otherwise the page says why, or who does it.
            'canSubmit' => crm_quote_can_work($q), 'canWork' => crm_quote_can_work($q),
            //  …said only when the assignment is what stops this person (they hold the right otherwise).
            'assigneeWords' => (!crm_quote_can_work($q) && (can('crm.quote.create') || can('mod.quotes.edit') || crm_quote_is_mine($q)))
                               ? crm_assignee_words((int)crm_quote_owner_user_id($q), Tl('quote')) : '',
            'submitProblem' => in_array($q['status'], ['DRAFT', 'REJECTED'], true) ? crm_quote_transition_problem($q, 'PENDING_APPROVAL') : '',
            'sendProblem' => in_array($q['status'], ['DRAFT', 'REJECTED', 'APPROVED'], true) ? crm_quote_transition_problem($q, 'SENT') : '',
            // The owner's rules (20 Oct): approval only where the rules call for it,
            // and the customer's answer recorded by the person assigned.
            'needsApproval' => crm_quote_needs_approval($q), 'canDecide' => crm_quote_can_record_decision($q),
            'possibleCustomer' => in_array($q['status'], ['SENT', 'EXPIRED'], true) ? crm_quote_possible_customer($q) : null,
            'assignedName' => (function () use ($q) { $u = ($oid = crm_quote_owner_user_id($q)) ? ops_one("SELECT first_name, last_name, username FROM users WHERE id=?", [$oid]) : null;
                                return $u ? (trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? '')) ?: (string)$u['username']) : ''; })(),
            'canEdit' => (can('crm.quote.create') || can('mod.quotes.edit') || is_master_of('quotes')) && !quote_is_locked($q) && crm_quote_can_work($q),
            // Revising is the way FORWARD from a sent quotation, so it must not
            // be gated on the lock that sending puts in place — that would leave
            // the only correct action greyed out.
            'canRevise' => (can('crm.quote.create') || can('mod.quotes.edit') || is_master_of('quotes')) && crm_quote_can_work($q),
            //  Owner, 6 Dec 2026 (decision I) — whoever may create a quotation may copy one.
            'canCopy' => crm_quote_can_create(), 'copyClients' => crm_quote_can_create() ? clients_list() : [],
            'canRetract' => quote_can_retract($q) && quote_my_approved_step($q['id']) !== null,
            'lockReason' => quote_lock_reason($q),
            'locked' => quote_is_locked($q), 'editReq' => quote_edit_request_open($q['id']),
            'canContract' => can('crm.contract.register') || is_master(),
            // §xii — who the approval is actually sitting with, right now.
            'pendingWith' => crm_pending_with($q['id']), 'pendingStep' => crm_pending_step($q['id']),
            'openLevels' => crm_quote_open_levels($q['id']),
            'stepPeople' => array_map(fn($s) => crm_step_approvers($s), crm_approvals($q['id'])),
            'locs' => crm_quote_locations($q['id']),
            'files' => crm_quote_files($q['id']),
            //  DEF-05 (owner, 21 Nov 2026, option A): a revision shows the files of the earlier
            //  revisions, marked with the revision they came from — linked, never copied. They
            //  stay where they were attached (and are removed only there, under its own rules).
            'prevFiles' => (int)$q['rev'] > 0 ? (ops_all("SELECT f.id, f.quote_id, f.kind, f.file_name, f.note, f.share_with_inspector, f.uploaded_by, f.uploaded_at,
                                   LENGTH(f.file_data) AS b64len, pq.rev from_rev FROM quote_files f JOIN quotations pq ON pq.id=f.quote_id
                                   WHERE pq.quote_no=? AND pq.id<>? AND pq.rev<? ORDER BY pq.rev DESC, f.id DESC", [$q['quote_no'], $q['id'], (int)$q['rev']]) ?: []) : [],
            'fileKinds' => QUOTE_FILE_KINDS,
            // Project costing linked to this quotation (attach / create from here).
            'costing' => function_exists('pc_for_quote') ? pc_for_quote($q['id']) : null,
            'costingUnlinked' => function_exists('pc_unlinked') ? pc_unlinked(100, 'quote', (int)($q['client_id'] ?? 0)) : [],
            'costingCan' => function_exists('pc_can') && pc_can(),
            'payTerms' => lk_options_or('payment_term', PAYMENT_TERMS),
            'offAll' => offices_list(),
            'clientReg' => !empty($q['client_id']) ? ops_one("SELECT code, legal_name FROM business_partners WHERE id=?", [$q['client_id']]) : null,
            // §6 — the contract row and who may act on its opening approval.
            'contractRow'  => !empty($q['contract_id']) ? ops_one("SELECT * FROM partner_contracts WHERE id=?", [(int)$q['contract_id']]) : null,
            // Point 1/2 — everything the contract needs, already read off the
            // client's purchase order and this quotation, so registering it is a
            // confirmation and not a re-typing exercise. Nothing is written here;
            // this only decides what the form opens with.
            // Only for the people who may actually register it: it is several
            // queries against the purchase orders, and everyone else's quote page
            // should not pay for a panel it will never show.
            'contractPrefill' => (function_exists('contract_prefill') && (can('crm.contract.register') || is_master()))
                ? contract_prefill((int)$q['id']) : [],
            // Contracts this client already has, so a duplicate about to be created
            // is visible BEFORE the button is pressed rather than discovered later.
            'clientContracts' => !empty($q['client_id'])
                ? (ops_all("SELECT id, contract_number, open_status, start_date, end_date, value
                            FROM partner_contracts WHERE partner_id=? ORDER BY id DESC LIMIT 6", [(int)$q['client_id']]) ?: [])
                : [],
            // One rate quotation → contracts for group companies: all contracts under
            // this quote, and the related companies still eligible for one.
            'quoteContracts' => function_exists('contracts_for_quote') ? contracts_for_quote((int)$q['id']) : [],
            'groupCandidates' => function_exists('quote_group_contract_candidates') ? quote_group_contract_candidates((int)$q['id']) : [],
            'canEndorseContract' => function_exists('can_endorse_contract_open') && can_endorse_contract_open(),
            'canApproveContract' => function_exists('can_approve_contract_open') && can_approve_contract_open(),
            'orderJobs' => $orderJobs,
            // Every inspection call raised under this quotation or its contract, with
            // the jobs and the money on each — so the whole order is checkable here.
            'orderCalls' => $orderCalls]);
        return;
    }
    if ($route === 'quote-status' && $method === 'POST') {
        $q = crm_quote_get((int)($_GET['id'] ?? 0)); if (!$q) { http_response_code(404); view('notfound'); return; }
        $to = $_POST['to'] ?? '';
        //  SEND AGAIN (owner, 27 Nov 2026, QP-10): a quotation already with the client is e-mailed
        //  again from the company mailbox. The same send action and the same right as "Send to client";
        //  it stays Sent (no new status), and History says who sent it again and to whom.
        if (!empty($_POST['resend'])) {
            if ((string)($q['status'] ?? '') !== 'SENT' || empty($q['is_current']) || crm_quote_superseded($q)) {
                flash('Only the current revision of a sent ' . Tl('quote') . ' can be sent again.', 'error'); redirect('/quote?id=' . $q['id']);
            }
            ops_require(can('crm.quote.send') || is_master(), 'You cannot send quotations.');
            if (!crm_quote_can_work($q)) { flash(crm_assignee_words((int)crm_quote_owner_user_id($q), Tl('quote')), 'error'); redirect('/quote?id=' . $q['id']); }
            if (trim((string)($q['contact_email'] ?? '')) === '') { flash('There is no ' . Tl('client') . ' e-mail on this ' . Tl('quote') . ' to send it to.', 'error'); redirect('/quote?id=' . $q['id']); }
            [$sent, $msg] = crm_send_quote_email($q);
            if (!$sent) { flash('Not sent again: ' . $msg, 'error'); redirect('/quote?id=' . $q['id']); }
            crm_log_change($q['id'], 'Sent again by ' . user_name(current_user()) . ' to ' . $q['contact_email'] . '.');
            flash('Sent again to ' . $q['contact_email'] . '. It stays “Sent”; History records it.');
            redirect('/quote?id=' . $q['id']);
        }
        if (!isset(lk_options_or('quote_status', QUOTE_STATUS)[$to])) { flash('Unknown status.', 'error'); redirect('/quote?id=' . $q['id']); }
        // The lifecycle, enforced here and not only by which buttons are drawn:
        // a move the table does not allow is refused, with the reason.
        if (($why = crm_quote_transition_problem($q, $to)) !== '') { flash($why, 'error'); redirect('/quote?id=' . $q['id']); }
        // Once it is with the customer the only honest moves are the customer's
        // own answer — accepted, or lost. Everything else needs a revision.
        if (quote_is_locked($q) && !in_array($to, ['ACCEPTED', 'LOST'], true)) {
            flash(quote_lock_reason($q), 'error');
            redirect('/quote?id=' . $q['id']);
        }
        $me = user_name(current_user());
        $self = crm_quote_is_mine($q) ? ' (self-approval: the person assigned to the ' . Tl('quote') . ')' : '';
        if ($to === 'APPROVED') {
            ops_require(can('crm.quote.approve') || is_master(), 'You cannot approve quotations.');
            // Segregation of duties: when the amount / business unit matches an
            // approval rule, a multi-level chain is REQUIRED — the one-click
            // "approve" must not skip it. Route it into the chain instead. A master
            // may still override, but the bypass is logged, never silent.
            if (crm_quote_needs_chain($q) && !crm_quote_chain_satisfied($q['id'])) {
                if (is_master()) {
                    crm_log_change($q['id'], 'Approved directly by ' . user_name(current_user())
                        . ', bypassing the required approval chain (master override).');
                } else {
                    $n = crm_build_approvals($q);
                    $pdo->prepare("UPDATE quotations SET status='PENDING_APPROVAL', submitted_at=?, rejected_by='', rejected_at='', reject_remarks='' WHERE id=?")
                        ->execute([date('c'), $q['id']]);
                    crm_log_change($q['id'], 'Submitted for approval — its amount / business unit requires the approval chain.');
                    flash('This ' . Tl('quote') . ' needs multi-level approval for its amount / business unit — it has been submitted for approval ('
                        . $n . ' step(s)) rather than approved directly.', 'warning');
                    redirect('/quote?id=' . $q['id']);
                }
            }
        }
        if ($to === 'SENT') ops_require(can('crm.quote.send') || is_master(), 'You cannot send quotations.');
        if (in_array($to, ['SENT', 'LOST'], true) && !crm_quote_can_work($q)) { flash(crm_assignee_words((int)crm_quote_owner_user_id($q), Tl('quote')), 'error'); redirect('/quote?id=' . $q['id']); }
        if ($to === 'PENDING_APPROVAL' && !crm_quote_needs_approval($q)) {
            // No rule covers this value and the company said none is needed (D-03):
            // there is nobody to wait for, so it is ready to send.
            $pdo->prepare("DELETE FROM quote_approvals WHERE quote_id=?")->execute([$q['id']]);
            $pdo->prepare("UPDATE quotations SET status='APPROVED', submitted_at=?, rejected_by='', rejected_at='', reject_remarks='' WHERE id=?")
                ->execute([date('c'), $q['id']]);
            $why = crm_quote_no_approval_reason($q);
            crm_log_change($q['id'], 'Ready to send — no approval needed: ' . $why . ' (' . $me . ').');
            flash('No approval is needed for this ' . Tl('quote') . ' — ' . $why . '. It is ready to send.');
            redirect('/quote?id=' . $q['id']);
        }
        if ($to === 'PENDING_APPROVAL') {
            $n = crm_build_approvals($q);   // build the approval chain from the rules
            $pdo->prepare("UPDATE quotations SET status='PENDING_APPROVAL', submitted_at=?, rejected_by='', rejected_at='', reject_remarks='' WHERE id=?")
                ->execute([date('c'), $q['id']]);
            crm_log_change($q['id'], 'Submitted for approval');
            // §xii — say who it is now sitting with, and tell them.
            $with = crm_pending_with($q['id']);
            //  Only the levels that may sign now are asked — top management last (owner, 14 Nov 2026).
            $openL = crm_quote_open_levels($q['id']);
            $askNow = array_values(array_filter(ops_all("SELECT * FROM quote_approvals WHERE quote_id=? AND status='PENDING' ORDER BY level, id", [$q['id']]) ?: [],
                                                fn($a) => in_array((int)$a['level'], $openL, true)));
            $told = [];
            foreach (array_merge(...array_map('crm_step_approvers', $askNow ?: [[]])) as $ap) {
                if (isset($told[(int)$ap['id']])) continue; $told[(int)$ap['id']] = true;
                if (trim((string)($ap['email'] ?? '')) === '') continue;
                ops_mail($ap['email'], 'Approval needed: ' . quote_label($q),
                    "Hello,\n\n" . quote_label($q) . " ({$q['client_name']}, " . fmoney($q['total_amount']) . ") is waiting for your approval.\n\n"
                    . "Open it in " . app_name() . " to approve or reject it with a comment.\n", '', 'QUOTE_APPROVAL');
            }
            flash('Submitted for approval — ' . $n . ' step(s). Now with ' . ($with ?: 'an approver') . '.');
            redirect('/quote?id=' . $q['id']);
        } elseif ($to === 'LOST') {
            $lr = trim((string)($_POST['lost_reason'] ?? '')); $lro = trim((string)($_POST['lost_reason_other'] ?? ''));
            if ($lr === '' && $lro === '') { flash('Say why it was lost — pick a reason, or write one.', 'error'); redirect('/quote?id=' . $q['id']); }
            $pdo->prepare("UPDATE quotations SET status='LOST', lost_reason=?, lost_reason_other=? WHERE id=?")
                ->execute([$lr, $lro, $q['id']]);
            crm_log_change($q['id'], 'Marked lost by ' . $me . ' — ' . (lk_options_or('quote_lost_reason', QUOTE_LOST_REASONS)[$lr] ?? $lr)
                . ($lro !== '' ? ' (' . $lro . ')' : '') . '.');
            $pdo->prepare("UPDATE quote_followups SET status='SKIPPED' WHERE quote_id=? AND status='PENDING'")->execute([$q['id']]);
            // SYNC — a lost quotation closes its deal too, carrying the reason, so
            // the pipeline does not keep counting a deal that is already gone.
            try {
                if (function_exists('opp_move') && function_exists('opp_row') && function_exists('pipeline_stages')) {
                    $oid = quote_linked_deal_id($q);
                    if ($oid) {
                        $o = opp_row($oid);
                        if ($o && ($o['status'] ?? '') === 'OPEN') {
                            $lostStage = 0;
                            foreach (pipeline_stages((int)$o['pipeline_id']) as $st)
                                if (($st['kind'] ?? '') === 'LOST') { $lostStage = (int)$st['id']; break; }
                            if ($lostStage) opp_move($oid, $lostStage, [
                                'lost_reason' => ($_POST['lost_reason'] ?? '') ?: 'Quotation not accepted',
                                'lost_note'   => trim($_POST['lost_reason_other'] ?? ''),
                            ], true);
                        }
                    }
                }
            } catch (Throwable $e) { /* never block marking the quote lost */ }
        } elseif ($to === 'SENT') {
            //  Sent by hand from the person's own mailbox (Gmail / Outlook): marked sent, and the
            //  client is NOT e-mailed a second time (owner, 14 Nov 2026).
            $byHand = !empty($_POST['by_hand']);
            [$sent, $msg] = $byHand ? [false, ''] : crm_send_quote_email($q);
            $pdo->prepare("UPDATE quotations SET status='SENT', sent_at=? WHERE id=?")->execute([date('c'), $q['id']]);
            crm_log_change($q['id'], 'Sent to the ' . Tl('client') . ' by ' . $me
                . ($q['status'] !== 'APPROVED' ? ' — no approval was needed under your approval rules' : '')
                . ($sent ? ' (e-mailed to ' . $q['contact_email'] . ').' : ($byHand ? ' — from their own mailbox.' : '.')));
            crm_schedule_followups($q['id']);
            // SYNC — sending the quotation nudges the deal to its "quotation sent"
            // step, but only FORWARD: a deal already further along is never dragged
            // back, and a deal with no such step is left where it is.
            try {
                if (function_exists('opp_move') && function_exists('opp_row') && function_exists('pipeline_stages')) {
                    $oid = quote_linked_deal_id($q);
                    if ($oid) {
                        $o = opp_row($oid);
                        if ($o && ($o['status'] ?? '') === 'OPEN') {
                            $stages = pipeline_stages((int)$o['pipeline_id']);
                            $curIdx = -1; $sentId = 0; $sentIdx = -1;
                            $stages = array_values($stages);
                            foreach ($stages as $i => $st) if ((int)$st['id'] === (int)$o['stage_id']) $curIdx = $i;
                            //  D3 (owner, 21 Nov 2026): the same "quotation stage" the move rule uses
                            //  (opp_quote_stage — the template's quotation step), so sending moves the
                            //  deal exactly to the stage that needs a quotation.
                            if (function_exists('opp_quote_stage') && ($qs = opp_quote_stage($stages, (int)$o['pipeline_id']))) { $sentIdx = $qs['idx']; $sentId = (int)$qs['stage']['id']; }
                            if ($sentId && $sentIdx > $curIdx) opp_move($oid, $sentId, [], true);
                        }
                    }
                }
            } catch (Throwable $e) { /* never block sending */ }
            if ($byHand) flash('Marked sent — you sent it from your own mailbox, so nothing was e-mailed from here. Follow-ups scheduled.', 'success');
            else flash($sent ? ('Quotation e-mailed to ' . $q['contact_email'] . ' and marked sent — follow-ups scheduled.') : ('Marked sent and follow-ups scheduled; ' . $msg), $sent ? 'success' : 'warning');
            redirect('/quote?id=' . $q['id']);
        } elseif ($to === 'ACCEPTED') {
            // Same company, or a different one? When the quotation names its
            // customer only by a typed name that looks like one already on file,
            // the person recording the acceptance says which — once — before a
            // customer record is created or reused (SA-18).
            if ($near = crm_quote_possible_customer($q)) {
                $same = (int)($_POST['same_as'] ?? 0);
                if ($same === (int)$near['id']) {
                    $base = (int)(($q['parent_id'] ?? 0) ?: $q['id']);
                    $pdo->prepare("UPDATE quotations SET client_id=? WHERE (id=? OR id=? OR parent_id=?) AND (client_id IS NULL OR client_id=0)")
                        ->execute([$same, (int)$q['id'], $base, $base]);
                    crm_log_change($q['id'], 'Confirmed by ' . $me . ' as the same company as ' . trim((string)($near['code'] ?? '') . ' ' . ($near['legal_name'] ?? '')) . ' already on file.');
                    $q = crm_quote_get($q['id']);
                    // Now that it names a customer, that customer's own block applies (D-12).
                    if (($tb = partner_trade_block($same)) !== '') { flash($tb, 'error'); redirect('/quote?id=' . $q['id']); }
                } elseif (($_POST['new_company'] ?? '') === '1') {
                    crm_log_change($q['id'], 'Confirmed by ' . $me . ' as a different company from ' . trim((string)($near['code'] ?? '') . ' ' . ($near['legal_name'] ?? '')) . ', which has a similar name.');
                } else {
                    flash('Before recording the acceptance: is "' . $q['client_name'] . '" the same company as ' . ($near['legal_name'] ?? '') . ' (' . ($near['code'] ?? '') . '), already on file? Answer on the ' . Tl('quote') . '.', 'warning');
                    redirect('/quote?id=' . $q['id'] . '#actions');
                }
            }
            //  Owner, 21 Nov 2026 (D1–D4): "when we win the customer it shall be
            //  mandatory to have GSTIN and PAN". A quotation won for a name that is not
            //  on the client master asks for them here, matched against the central
            //  customer list — the same PAN with a new GSTIN is a billing location of
            //  the customer on file, not a second one.
            if (empty($q['client_id']) && trim((string) ($q['client_name'] ?? '')) !== ''
                && !ops_val("SELECT id FROM business_partners WHERE is_client=1 AND (legal_name=? OR display_name=?) LIMIT 1", [trim((string) $q['client_name']), trim((string) $q['client_name'])])) {
                $cres = custid_resolve_new_customer((string) $q['client_name'], $_POST);
                if (!empty($cres['err'])) {
                    flash($cres['err'], 'error');
                    redirect('/quote?id=' . $q['id'] . (!empty($cres['offer']['id']) ? '&loc=' . (int) $cres['offer']['id'] : '') . '#actions');
                }
                if (!empty($cres['attach'])) {
                    $base = (int)(($q['parent_id'] ?? 0) ?: $q['id']);
                    $pdo->prepare("UPDATE quotations SET client_id=?, billing_address_id=? WHERE (id=? OR id=? OR parent_id=?) AND (client_id IS NULL OR client_id=0)")
                        ->execute([(int) $cres['attach'], (int) ($cres['location_id'] ?? 0), (int)$q['id'], $base, $base]);
                    crm_log_change($q['id'], 'Won by the ' . Tl('client') . ' already on file with PAN ' . $cres['cid']['pan'] . '; GSTIN ' . $cres['cid']['gstin'] . ' added as its billing location (' . $me . ').');
                    $q = crm_quote_get($q['id']);
                } else {
                    $q['_cid'] = $cres['cid'];
                }
            }
            // Honest audit: if the client accepted after the validity had lapsed,
            // record that — accepting is never blocked, but the trail says so.
            $expBefore = quote_validity($q);
            $pdo->prepare("UPDATE quotations SET status='ACCEPTED', accepted_date=? WHERE id=?")->execute([date('Y-m-d'), $q['id']]);
            crm_log_change($q['id'], "The " . Tl('client') . "'s acceptance was recorded by " . $me . '.');
            if ($expBefore['expired'])
                crm_log_change($q['id'], 'Accepted after validity had lapsed on ' . fdate($expBefore['expires_on']) . '.');
            $pdo->prepare("UPDATE quote_followups SET status='SKIPPED' WHERE quote_id=? AND status='PENDING'")->execute([$q['id']]);
            if ($q['inquiry_id']) crm_inquiry_sync((int)$q['inquiry_id']);   // Won — it follows its quotation
            // A won order that exists only as a typed name is the point at which
            // the sales side and the operations side stop being the same system:
            // the client master never hears about it, so the order tab has no
            // quotation to offer, the line items are typed again by hand, and the
            // two versions drift. Winning it is the moment to put the company on
            // file — incomplete is fine and expected, because the tax numbers and
            // the addresses arrive later. What must not wait is the link.
            $res = quote_land_on_client($q);

            // SYNC — the quote's answer travels back to the deal. Accepting a
            // quotation IS the moment the deal is won, so the sales pipeline
            // should say so on its own, without anyone opening the deal to move
            // it by hand. That one-way link (the deal knew its quote, but the
            // quote's answer never came back) was the "to and fro" reported.
            // Best-effort: a hiccup here must never stop the quotation being
            // accepted — the acceptance is the fact, the propagation is a
            // convenience on top of it.
            $dealWon = false;
            try {
                if (function_exists('opp_move') && function_exists('opp_row') && function_exists('pipeline_stages')) {
                    $qid = (int)$q['id'];
                    $oid = quote_linked_deal_id($q);
                    if ($oid) {
                        // Link the quote to the deal both ways. A quote raised
                        // off a lead was never attached to the deal, so raising
                        // the order would carry the old estimate and not THIS
                        // accepted quotation — its rate, its number. One row fixes
                        // it, and every existing screen then finds the right quote.
                        try {
                            if (!(int) ops_val("SELECT COUNT(*) FROM opportunity_quotes WHERE opportunity_id=? AND quotation_id=?", [$oid, $qid]))
                                db()->prepare("INSERT INTO opportunity_quotes (opportunity_id, quotation_id) VALUES (?,?)")->execute([$oid, $qid]);
                        } catch (Throwable $e) {}
                        $o = opp_row($oid);
                        if ($o) {
                            // The acceptance just put the company on the customer
                            // master. Carry that onto the deal too, or a deal born
                            // from a lead (which starts with no customer) would be
                            // won but unable to raise its order — the customer sits
                            // on the quote and never reaches operations.
                            if (empty($o['partner_id']) && !empty($res['client_id'])) {
                                $pn = (string) ops_val("SELECT COALESCE(display_name, legal_name) FROM business_partners WHERE id=?", [(int)$res['client_id']]);
                                db()->prepare("UPDATE opportunities SET partner_id=?, partner_name=? WHERE id=?")
                                   ->execute([(int)$res['client_id'], $pn, $oid]);
                            }
                            if (($o['status'] ?? '') === 'OPEN') {
                                $wonStage = 0;
                                foreach (pipeline_stages((int)$o['pipeline_id']) as $st)
                                    if (($st['kind'] ?? '') === 'WON') { $wonStage = (int)$st['id']; break; }
                                if ($wonStage) { $rw = opp_move($oid, $wonStage, [], true); $dealWon = !empty($rw['ok']); }
                            }
                        }
                    }
                }
            } catch (Throwable $e) { /* never block the acceptance */ }

            // The answer travels back to the LEAD too. A quotation raised straight
            // off a lead (its lead_id set), now accepted, IS that lead becoming a
            // customer — but nothing converted it, so it stayed "Qualified/Open"
            // while its own quote was won, and the deal never showed it converted.
            // Convert it now: idempotent, and best-effort so a hiccup here never
            // blocks the acceptance. Resolve the lead from the quote, or — for a
            // quote linked to a deal that itself came from a lead — from the deal.
            try {
                if (function_exists('lead_convert_on_quote_win') && !empty($res['client_id'])) {
                    $leadId = (int)($q['lead_id'] ?? 0);
                    if (!$leadId && !empty($oid))
                        $leadId = (int)(ops_val("SELECT lead_id FROM opportunities WHERE id=?", [(int)$oid]) ?: 0);
                    if ($leadId)
                        lead_convert_on_quote_win($leadId, (int)$res['client_id'], (int)($q['inquiry_id'] ?? 0) ?: null);
                }
            } catch (Throwable $e) { /* never block the acceptance */ }

            // If MGH Books is connected, the accepted quotation (and its client)
            // flow across so Books can convert it — best-effort, never blocking the
            // acceptance, a clean no-op when Books is not connected.
            if (function_exists('books_bridge_on_quote_accepted')) {
                try { books_bridge_on_quote_accepted((int)$q['id']); } catch (Throwable $e) {}
            }

            flash(quote_landed_text($q, $res)
                . ($dealWon ? ' The deal is now won in the sales pipeline.' : ''), 'success');
            redirect('/quote?id=' . $q['id']);
        } elseif ($to === 'APPROVED') {
            $pdo->prepare("UPDATE quotations SET status='APPROVED' WHERE id=?")->execute([$q['id']]);
            crm_log_change($q['id'], 'Approved directly by ' . $me . $self . '.');
        } else {
            // Unreachable while crm_quote_transition_problem() answers for every
            // target; kept so a status added to the list later cannot slip past.
            flash('That change is not allowed.', 'error'); redirect('/quote?id=' . $q['id']);
        }
        flash('Quotation moved to ' . (lk_options_or('quote_status', QUOTE_STATUS)[$to] ?? $to) . '.');
        redirect('/quote?id=' . $q['id']);
    }
    if ($route === 'quote-revise' && $method === 'POST') {
        $q = crm_quote_get((int)($_GET['id'] ?? 0)); if (!$q) { http_response_code(404); view('notfound'); return; }
        ops_require(can('crm.quote.create') || can('mod.quotes.edit') || is_master_of('quotes'), 'You cannot revise quotations.');
        if (!crm_quote_can_work($q)) { flash(crm_assignee_words((int)crm_quote_owner_user_id($q), Tl('quote')), 'error'); redirect('/quote?id=' . $q['id']); }
        //  Only the latest revision, and never an accepted one: the won order is final and
        //  is with Accounts (docs/03; test book SALB-053 / SALB-055).
        if ((int)($q['is_current'] ?? 1) !== 1) {
            $cur = ops_val("SELECT id FROM quotations WHERE quote_no=? AND COALESCE(is_current,1)=1 ORDER BY rev DESC LIMIT 1", [$q['quote_no']]);
            flash('This is an older revision — a newer one already exists. Revise the latest one.', 'error'); redirect('/quote?id=' . (int)($cur ?: $q['id']));
        }
        if ((string)$q['status'] === 'ACCEPTED') { flash('This ' . Tl('quote') . ' was accepted — the order is won and with Accounts, so it is not revised. A new piece of work is a new ' . Tl('quote') . '.', 'error'); redirect('/quote?id=' . $q['id']); }
        $summary = trim($_POST['summary'] ?? '') ?: 'Revised';
        $made = crm_quote_make_revision($q, $summary);
        $nid = $made['id']; $newRev = $made['rev']; $srcLines = $made['lines']; $srcLocs = $made['locs'];
        //  Its costing (owner, 14 Nov 2026: "Yes" — the copy is made AUTOMATICALLY, as the costing's
        //  next revision, Rev 01, 02 …). When the costing that priced the earlier revision is held by
        //  it (gone for approval or beyond), the new quotation revision gets its own draft copy at once;
        //  the earlier costing stays untouched as the record of the earlier price. A costing that is
        //  not held (still a draft) is simply carried — it is changed in place.
        $pcSrc = crm_quote_costing(crm_quote_get($nid));
        $pcLocked = $pcSrc && function_exists('pc_quote_lock_reason') && pc_quote_lock_reason($pcSrc) !== '';
        //  Made only for someone who may already work on costings (pc_can_edit) — nobody gains a right
        //  through it; otherwise the button stays for a colleague who has that right.
        $pcNew = $pcLocked && function_exists('pc_copy_for_revision') && function_exists('pc_can_edit') && pc_can_edit()
               ? pc_copy_for_revision((int)$q['id'], $nid) : null;
        if ($pcNew) crm_log_change($nid, 'Costing ' . $pcNew['code'] . ' made for this revision from ' . $pcSrc['code'] . ' — a draft, to be changed and approved.');
        flash('Created revision ' . str_pad((string)$newRev, 2, '0', STR_PAD_LEFT) . ' with '
            . count($srcLines) . ' line(s) and ' . count($srcLocs) . ' site(s) carried over. Edit it below.'
            . ($pcNew ? ' Its costing ' . $pcNew['code'] . ' was made from ' . $pcSrc['code'] . ' as a draft — change it in the Costing tab here, then submit it for approval.'
                      : ($pcLocked ? ' It stands on costing ' . $pcSrc['code'] . ' as approved; to change the figures, use the Costing tab here.' : ($pcSrc ? ' Its costing ' . $pcSrc['code'] . ' is in the Costing tab here.' : ''))));
        redirect('/quote-edit?id=' . $nid);
    }
    //  Copy as a new quotation (owner, 6 Dec 2026, decision I): the right to create a quotation is
    //  the right to copy one — no new permission. Any revision, any status; the copy is a Draft.
    if ($route === 'quote-copy' && $method === 'POST') {
        $q = crm_quote_get((int)($_GET['id'] ?? 0)); if (!$q) { http_response_code(404); view('notfound'); return; }
        ops_require(crm_quote_can_create(), 'You cannot create quotations, so you cannot copy one.');
        $cid = (int)($_POST['client_id'] ?? 0) ?: (int)($q['client_id'] ?? 0);
        if (!$cid && trim((string)($q['client_name'] ?? '')) === '') { flash('Pick the ' . Tl('client') . ' the new ' . Tl('quote') . ' is for. Nothing was copied.', 'error'); redirect('/quote?id=' . $q['id']); }
        //  Only a client this person may see (the same list the picker offers — clients_list()).
        if ($cid && $cid !== (int)($q['client_id'] ?? 0) && !ops_val("SELECT 1 FROM business_partners WHERE id=? AND is_client=1 AND " . partner_office_sql(), [$cid])) { flash('That ' . Tl('client') . ' was not found. Nothing was copied.', 'error'); redirect('/quote?id=' . $q['id']); }
        //  D-12 — a blacklisted, inactive, on-hold or blocked customer gets no quotation, copied or not.
        if ($cid && ($tb = partner_trade_block($cid)) !== '') { flash($tb . ' Nothing was copied.', 'error'); redirect('/quote?id=' . $q['id']); }
        $made = crm_quote_make_copy($q, $cid ?: null);
        flash($made['quote_no'] . ' made as a copy of ' . quote_label($q) . ' — a draft with ' . count($made['lines']) . ' line(s) and ' . count($made['locs']) . ' site(s). '
            . ($made['other_client'] ? 'It is for ' . crm_client_name($cid) . ' — check the contact, the sites and the rates. ' : 'Check it, then submit it for approval. ')
            . ($made['costing'] ? 'Its costing ' . $made['costing']['code'] . ' was copied from ' . $made['costing_from'] . ' as a new draft — change it in the Costing tab, then submit it for approval.'
                                : ($made['costing_from'] !== '' ? 'Its costing ' . $made['costing_from'] . ' was not copied — that needs someone who prepares costings.' : '')), 'success');
        redirect('/quote-edit?id=' . $made['id']);
    }
    if ($route === 'quote-doc') {
        $q = crm_quote_get((int)($_GET['id'] ?? 0)); if (!$q) { http_response_code(404); view('notfound'); return; }
        //  Q-05 — the editable copy only once approved, and only for those who send quotations.
        if (($wp = crm_quote_word_problem($q)) !== '') { flash($wp, 'error'); redirect('/quote?id=' . $q['id']); }
        //  The company's own uploaded format when that is its choice; otherwise — or when it has
        //  none — the system's own Word format (owner, 27 Nov 2026). ?tpl=system / ?tpl=<id> picks one.
        $pick = (string)($_GET['tpl'] ?? '');
        if ((int)$pick > 0 && !quote_word_template($pick)) { flash('That Word format has no file on it — choose another, or the system format.', 'error'); redirect('/quote?id=' . $q['id']); }
        $tpl = quote_word_template($pick);
        if ($tpl) {
            [$bin, $err] = docx_fill(base64_decode($tpl['file_data']), quote_doc_map($q, $tpl), crm_quote_lines($q['id']));
        } else {
            $idTpl = ops_one("SELECT * FROM crm_templates WHERE kind='QUOTE_DOC' ORDER BY is_default DESC, id DESC");   // doc / format numbers, as the PDF
            [$bin, $err] = quote_docx_system_build($q, crm_quote_lines($q['id']), $idTpl ?: [], quote_signature($q), quote_letterhead($q['office_id'] ?? null));
        }
        if ($err) { flash('Could not generate the Word file: ' . $err, 'error'); redirect('/quote?id=' . $q['id']); }
        $fname = 'Quote-' . preg_replace('/[^A-Za-z0-9_.-]/', '', $q['quote_no'] . ($q['rev'] > 0 ? '-R' . $q['rev'] : '')) . '.docx';
        crm_quote_log_download($q, $tpl ? 'Word' : 'Word (system format)');   // the company's own format stays "Word", as before
        header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
        header('Content-Disposition: attachment; filename="' . $fname . '"');
        header('Content-Length: ' . strlen($bin));
        echo $bin; exit;
    }
    if ($route === 'quote-pdf') {
        $q = crm_quote_get((int)($_GET['id'] ?? 0)); if (!$q) { http_response_code(404); view('notfound'); return; }
        $tpl = ops_one("SELECT * FROM crm_templates WHERE kind='QUOTE_DOC' ORDER BY is_default DESC, id DESC");   // for doc/format numbers
        $pdf = quote_pdf_build($q, crm_quote_lines($q["id"]), $tpl ?: [], quote_signature($q), quote_letterhead($q['office_id'] ?? null));
        $fname = 'Quote-' . preg_replace('/[^A-Za-z0-9_.-]/', '', $q['quote_no'] . ($q['rev'] > 0 ? '-R' . $q['rev'] : ''))
               . (crm_quote_superseded($q) ? '-SUPERSEDED' : (!crm_quote_doc_cleared($q) ? '-DRAFT' : '')) . '.pdf';
        crm_quote_log_download($q, 'PDF');
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $fname . '"');
        header('Content-Length: ' . strlen($pdf));
        echo $pdf; exit;
    }
    // Save the pre-order review checklist ticks for a quotation.
    if ($route === 'quote-preorder-save' && $method === 'POST') {
        $q = crm_quote_get((int)($_POST['id'] ?? 0)); if (!$q) { http_response_code(404); view('notfound'); return; }
        // The routed approver must be able to tick the pre-order checklist too —
        // it is a condition of THEIR approval, and a branch manager assigned the
        // quote often holds none of the blanket create/edit/approve permissions
        // (their authority is the assignment). Without this the save is refused
        // and bounces to the dashboard, so the checklist can never be completed.
        ops_require(crm_can_act_on_quote((int)$q['id']) || can('crm.quote.create') || can('mod.quotes.edit') || can('crm.quote.approve') || is_master(),
            'You cannot update this ' . Tl('quote') . '.');
        if (empty($q['is_current']) || in_array((string)$q['status'], ['ACCEPTED', 'LOST', 'EXPIRED'], true)) {
            flash('This ' . Tl('quote') . ' is ' . (empty($q['is_current']) ? 'an earlier revision' : strtolower((string)$q['status'])) . ' — its checklist can no longer change.', 'error');
            redirect('/quote?id=' . $q['id']);
        }
        // D-10 — waive: only someone who may approve it, and only with a reason.
        if (($_POST['do'] ?? '') === 'waive') {
            $why = trim((string)($_POST['waiver_reason'] ?? ''));
            if (!crm_quote_checklist_can_waive($q)) { flash('Only someone who may approve this ' . Tl('quote') . ' can waive its checklist.', 'error'); redirect('/quote?id=' . $q['id']); }
            if ($why === '') { flash('Say why the checklist is being waived — the reason is shown on the ' . Tl('quote') . '.', 'error'); redirect('/quote?id=' . $q['id']); }
            $me = user_name(current_user());
            $pdo->prepare("UPDATE quotations SET preorder_waiver=?, preorder_waived_by=?, preorder_waived_at=? WHERE id=?")
                ->execute([mb_substr($why, 0, 400), $me, date('c'), $q['id']]);
            crm_log_change($q['id'], 'Review checklist waived by ' . $me . ' — ' . $why);
            flash('Checklist waived. The reason and your name are shown on the ' . Tl('quote') . '.', 'warning');
            redirect('/quote?id=' . $q['id']);
        }
        // Each tick keeps who ticked it and when; a point already ticked keeps its
        // first tick, and unticking removes it.
        $ticked = (array)($_POST['pc'] ?? []); $vc = []; $was = preorder_checklist_state($q);
        $me = user_name(current_user());
        $items = preorder_checklist_items_for($q);      // DEF-04: the list this quotation is reviewed against
        foreach ($items as $it) {
            $k = preorder_item_key($it);
            if (empty($ticked[$k])) continue;
            $vc[$k] = is_array($was[$k] ?? null) ? $was[$k] : ['by' => $me, 'at' => date('c')];
        }
        $vc['_items'] = array_values($items);
        $pdo->prepare("UPDATE quotations SET preorder_checklist=? WHERE id=?")->execute([json_encode($vc), $q['id']]);
        $pg = preorder_checklist_progress(['preorder_checklist' => json_encode($vc)]);
        crm_log_change($q['id'], 'Review checklist: ' . $pg['done'] . ' of ' . $pg['total'] . ' points ticked');
        flash('Pre-order checklist saved.');
        redirect('/quote?id=' . $q['id']);
    }
    if ($route === 'quote-approve' && $method === 'POST') {
        //  Stage 4 (backend item 12, owner 21 Nov 2026): a quotation can be decided from the
        //  Approvals inbox. The same handler, the same rules (only whom the level waits on,
        //  a comment to reject, the pre-order checklist, levels in order); only where the
        //  person lands afterwards differs — back to the inbox when they came from it.
        $fromInbox = ($_POST['back'] ?? '') === 'approvals';
        $step = ops_one("SELECT * FROM quote_approvals WHERE id=?", [(int)($_POST['step'] ?? 0)]);
        if (!$step) { flash('Approval step not found.', 'error'); redirect($fromInbox ? '/approvals' : '/quotes'); }
        $q = crm_quote_get($step['quote_id']); if (!$q) { http_response_code(404); view('notfound'); return; }
        if ($fromInbox) $GLOBALS['__quote_back'] = '/approvals';
        //  Pressed twice (or from an old tab): it is already signed — say that, not "not an approver" (SALB-028).
        if (strtoupper((string)($step['status'] ?? '')) !== 'PENDING') {
            flash('This step was already ' . strtolower((string)$step['status']) . ($step['acted_by'] ?? '' ? ' by ' . $step['acted_by'] : '') . ' — nothing more to do here.', 'warning');
            redirect(crm_quote_back($q));
        }
        ops_require(crm_can_act_approval($step), 'You are not an approver for this step.');
        // A step can be signed only while its quotation is waiting for approval.
        // Once a level has rejected it, or it has gone back to draft, or been
        // sent, an old step left open must not move it again.
        if (empty($q['is_current']) || ($q['status'] ?? '') !== 'PENDING_APPROVAL') {
            flash('This ' . Tl('quote') . ' is no longer waiting for approval (' . strtolower((string)$q['status']) . ') — there is nothing to sign.', 'error');
            redirect(crm_quote_back($q));
        }
        // D-05 — levels sign in order. Approvers at the same level may sign in
        // any order; a higher level waits until every lower level has signed —
        // unless the company chose that all levels sign at the same time.
        //  Top management signs last, and nobody before the people who report to them (owner, 14 Nov 2026).
        $openBefore = crm_quote_open_levels($q['id']);
        if (($_POST['decision'] ?? '') !== 'reject' && !in_array((int)$step['level'], $openBefore, true)) {
            $allSteps = ops_all("SELECT * FROM quote_approvals WHERE quote_id=? ORDER BY level, id", [$q['id']]) ?: [];
            $isLast = in_array((int)$step['level'], appr_last_levels($allSteps, 'crm_step_approvers_direct'), true);
            flash($isLast ? 'Level ' . (int)$step['level'] . ' signs last — once every other level has approved. Now with ' . (crm_pending_with($q['id']) ?: 'the levels before it') . '.'
                          : 'Not yet — this ' . Tl('quote') . ' is now with ' . (crm_pending_with($q['id']) ?: 'the level before') . '. It reaches level ' . (int)$step['level'] . ' when they have signed.', 'error');
            redirect(crm_quote_back($q));
        }
        // D-11 A — its costing may have been reopened while it waited.
        if (($_POST['decision'] ?? '') !== 'reject' && ($cp = crm_quote_costing_problem($q)) !== '') { flash($cp, 'error'); redirect(crm_quote_back($q)); }
        // Pre-order control: when the checklist is on and every point is required,
        // an approval cannot be given until the review checklist is complete. Only
        // gates approval — a rejection is always allowed.
        if (($_POST['decision'] ?? '') !== 'reject' && ($cl = crm_quote_checklist_problem($q)) !== '') {
            flash($cl, 'error');
            redirect(crm_quote_back($q));
        }
        $remarks = trim($_POST['remarks'] ?? '');
        $me = user_name(current_user());
        if (($_POST['decision'] ?? '') === 'reject') {
            // §xiii — a rejection must carry a reason.
            if ($remarks === '') { flash('Enter a comment saying why you are rejecting it.', 'error'); redirect(crm_quote_back($q)); }
            $pdo->prepare("UPDATE quote_approvals SET status='REJECTED', acted_by=?, acted_by_id=?, acted_at=?, remarks=? WHERE id=?")
                ->execute([$me, (int)(current_user()['id'] ?? 0) ?: null, date('c'), $remarks, $step['id']]);
            // §xvi — the quote itself shows as rejected, by whom and why, rather than
            // quietly reverting to draft with no trace.
            $pdo->prepare("UPDATE quotations SET status='REJECTED', rejected_by=?, rejected_at=?, reject_remarks=? WHERE id=?")
                ->execute([$me, date('c'), $remarks, $q['id']]);
            crm_log_change($q['id'], 'Rejected by ' . $me . ' — ' . $remarks);
            crm_notify_owner($q, 'rejected by ' . $me, $remarks);
            flash('Rejected. The ' . Tl('quote') . ' now shows as rejected by you, with your comment.');
        } else {
            $pdo->prepare("UPDATE quote_approvals SET status='APPROVED', acted_by=?, acted_by_id=?, acted_at=?, remarks=? WHERE id=?")
                ->execute([$me, (int)(current_user()['id'] ?? 0) ?: null, date('c'), $remarks, $step['id']]);
            $pending = (int)ops_val("SELECT COUNT(*) FROM quote_approvals WHERE quote_id=? AND status='PENDING'", [$q['id']]);
            if ($pending === 0) {
                $pdo->prepare("UPDATE quotations SET status='APPROVED' WHERE id=?")->execute([$q['id']]);
                crm_log_change($q['id'], 'Approved by ' . $me . (crm_quote_is_mine($q) ? ' (self-approval: the person assigned to the ' . Tl('quote') . ')' : '')
                    . ($remarks !== '' ? ' — ' . $remarks : ''));
                crm_notify_owner($q, 'approved', $remarks);
                flash('All approvals complete — ' . Tl('quote') . ' approved and ready to send.');
            } else {
                crm_log_change($q['id'], 'Approved at level ' . (int)$step['level'] . ' by ' . $me);
                //  One person, one level: a level now open whose only approvers have already signed goes up.
                crm_quote_reroute_signed_levels($q['id']);
                //  Tell whoever this signature has just let in (the next level, or top management last).
                $nowOpen = array_diff(crm_quote_open_levels($q['id']), $openBefore);
                if ($nowOpen) { $told = [];
                    foreach (ops_all("SELECT * FROM quote_approvals WHERE quote_id=? AND status='PENDING' ORDER BY level, id", [$q['id']]) ?: [] as $ns) {
                        if (!in_array((int)$ns['level'], $nowOpen, true)) continue;
                        foreach (crm_step_approvers($ns) as $ap) {
                            if (isset($told[(int)$ap['id']]) || trim((string)($ap['email'] ?? '')) === '') continue; $told[(int)$ap['id']] = true;
                            ops_mail($ap['email'], 'Approval needed: ' . quote_label($q),
                                "Hello,\n\n" . quote_label($q) . " ({$q['client_name']}, " . fmoney($q['total_amount']) . ") has passed the levels before yours and is waiting for your approval (level {$ns['level']}).\n\n"
                                . "Open it in " . app_name() . " to approve or reject it with a comment.\n", '', 'QUOTE_APPROVAL');
                        }
                    } }
                $next = crm_pending_with($q['id']);
                flash('Your approval is recorded. Now with ' . ($next ?: 'the next approver') . '.');
            }
        }
        redirect(crm_quote_back($q));
    }
    //  Stage 4 (backend item 9, owner 21 Nov 2026 — a new lifecycle move, docs/03):
    //  the person who prepared a quotation may take it back from its approvers to
    //  draft, with a note, while it is waiting for approval and still inside the
    //  company. The steps still open are closed as withdrawn (never deleted — the
    //  history says who withdrew it and why, and which levels had already signed);
    //  the approvers it was waiting on are told. Submitting again builds a new chain.
    if ($route === 'quote-withdraw' && $method === 'POST') {
        $q = crm_quote_get((int)($_GET['id'] ?? 0)); if (!$q) { http_response_code(404); view('notfound'); return; }
        if (($why = crm_quote_withdraw_problem($q)) !== '') { flash($why, 'error'); redirect('/quote?id=' . $q['id']); }
        $note = trim((string)($_POST['note'] ?? ''));
        if ($note === '') { flash('Say why you are taking it back — the approvers see your note.', 'error'); redirect('/quote?id=' . $q['id']); }
        $me = user_name(current_user());
        //  Who it was waiting on just now — they are told it is no longer theirs.
        $openL = crm_quote_open_levels($q['id']); $told = [];
        foreach (ops_all("SELECT * FROM quote_approvals WHERE quote_id=? AND status='PENDING' ORDER BY level, id", [$q['id']]) ?: [] as $ps) {
            if (!in_array((int)$ps['level'], $openL, true)) continue;
            foreach (crm_step_approvers($ps) as $ap) {
                if (isset($told[(int)$ap['id']]) || trim((string)($ap['email'] ?? '')) === '') continue; $told[(int)$ap['id']] = true;
                ops_mail($ap['email'], 'Withdrawn: ' . quote_label($q),
                    "Hello,\n\n" . quote_label($q) . " ({$q['client_name']}) has been taken back to draft by $me, who prepared it. It no longer needs your approval.\n\nTheir note: $note\n", '', 'QUOTE_APPROVAL');
            }
        }
        $signed = ops_all("SELECT level, acted_by FROM quote_approvals WHERE quote_id=? AND status='APPROVED' ORDER BY level", [$q['id']]) ?: [];
        $pdo->prepare("UPDATE quote_approvals SET status='WITHDRAWN', acted_by=?, acted_at=?, remarks=? WHERE quote_id=? AND status='PENDING'")
            ->execute([$me, date('c'), 'Withdrawn to draft by ' . $me . ' — ' . $note, $q['id']]);
        $pdo->prepare("UPDATE quotations SET status='DRAFT', submitted_at='' WHERE id=?")->execute([$q['id']]);
        crm_log_change($q['id'], 'Withdrawn from approval to draft by ' . $me . ' — ' . $note
            . ($signed ? ' (already signed: ' . implode(', ', array_map(fn($a) => 'level ' . (int)$a['level'] . ' by ' . ($a['acted_by'] ?: 'an approver'), $signed)) . ')' : ''));
        flash('Taken back to draft. ' . ($told ? count($told) . ' approver(s) were told. ' : '') . 'Change it, then submit it again — it goes through approval afresh.');
        redirect('/quote?id=' . $q['id']);
    }
    // Take an approval back, before it leaves the building.
    if ($route === 'quote-unapprove' && $method === 'POST') {
        $q = crm_quote_get((int)($_GET['id'] ?? 0)); if (!$q) { http_response_code(404); view('notfound'); return; }
        if (!quote_can_retract($q)) {
            flash(quote_lock_reason($q) ?: 'There is nothing to take back on this ' . Tl('quote') . '.', 'error');
            redirect('/quote?id=' . $q['id']);
        }
        $step = quote_my_approved_step($q['id']);
        if (!$step) {
            flash('You have no approval on this ' . Tl('quote') . ' to take back.', 'error');
            redirect('/quote?id=' . $q['id']);
        }
        $why = trim((string)($_POST['reason'] ?? ''));
        $me = user_name(current_user());
        $pdo->prepare("UPDATE quote_approvals SET status='PENDING', acted_by='', acted_by_id=NULL, acted_at='', remarks=? WHERE id=?")
            ->execute([$why, $step['id']]);
        // Any level approved AFTER this one is void too — an approval given on
        // the strength of a withdrawn one cannot stand on its own.
        // Signed at the same time (Set up Sales), a later level did not rely on this one.
        $after = crm_approval_mode() === 'together' ? [] : ops_all("SELECT * FROM quote_approvals WHERE quote_id=? AND status='APPROVED' AND level > ?",
                         [$q['id'], (int)$step['level']]);
        //  Top management signed last, relying on every other level: theirs is void with it (14 Nov 2026).
        $lastL = appr_last_levels(ops_all("SELECT * FROM quote_approvals WHERE quote_id=?", [$q['id']]) ?: [], 'crm_step_approvers_direct');
        if (!in_array((int)$step['level'], $lastL, true)) {
            $seenA = array_flip(array_map(fn($a) => (int)$a['id'], $after));
            foreach (ops_all("SELECT * FROM quote_approvals WHERE quote_id=? AND status='APPROVED'", [$q['id']]) ?: [] as $a)
                if (in_array((int)$a['level'], $lastL, true) && !isset($seenA[(int)$a['id']]) && (int)$a['id'] !== (int)$step['id']) $after[] = $a;
        }
        foreach ($after as $a)
            $pdo->prepare("UPDATE quote_approvals SET status='PENDING', acted_by='', acted_by_id=NULL, acted_at='', remarks=? WHERE id=?")
                ->execute(['Reset — level ' . (int)$step['level'] . ' was taken back by ' . $me, $a['id']]);
        $pdo->prepare("UPDATE quotations SET status='PENDING_APPROVAL' WHERE id=?")->execute([$q['id']]);
        crm_log_change($q['id'], 'Approval at level ' . (int)$step['level'] . ' taken back by ' . $me
            . ($why !== '' ? ' — ' . $why : '')
            . ($after ? ' (' . count($after) . ' later level(s) reset)' : ''));
        crm_notify_owner($q, 'approval taken back by ' . $me, $why);
        flash('Your approval has been taken back. The ' . Tl('quote') . ' is waiting for approval again'
            . ($after ? ', and ' . count($after) . ' later level(s) were reset with it' : '') . '.');
        redirect('/quote?id=' . $q['id']);
    }

    // §12/§13 — Accounts registers the client + contract number, which floats the
    // Operations packet (client, quote/contract no, contacts, service req, TC proposal).
    if ($route === 'quote-contract' && $method === 'POST') {
        $q = crm_quote_get((int)($_GET['id'] ?? 0)); if (!$q) { http_response_code(404); view('notfound'); return; }
        ops_require(can('crm.contract.register') || is_master(), 'Only Accounts / back-office can register the contract.');
        // A contract is the customer's acceptance made formal — so it exists only
        // for the current revision of an accepted quotation (Sales audit SA-09/10).
        if (empty($q['is_current']) || ($q['status'] ?? '') !== 'ACCEPTED') {
            flash(empty($q['is_current'])
                ? 'This is an earlier revision — a later one replaced it. Register the contract on the current revision.'
                : 'A contract can be registered only once the ' . Tl('client') . ' has accepted the ' . Tl('quote') . ' (it is ' . strtolower((string)$q['status']) . ').', 'error');
            redirect('/quote?id=' . $q['id']);
        }
        if (!empty($q['client_id']) && ($tb = partner_trade_block((int)$q['client_id'])) !== '') { flash($tb, 'error'); redirect('/quote?id=' . $q['id']); }
        //  ADR-006 (owner, 9 Dec 2026): this company's numbers come from its accounts system — refuse a
        //  blank number BEFORE anything is written, so a refused press changes nothing.
        if (function_exists('contract_numbers_external') && contract_numbers_external() && trim((string)($_POST['contract_number'] ?? '')) === '') {
            flash(contract_number_external_msg(), 'error'); redirect('/quote?id=' . $q['id'] . '#contract');
        }
        $cid = crm_register_client_for_quote($q);
        // Point 1/2 — nothing here is re-typed. The purchase order and the
        // quotation already carry the value, the dates, the subject and the
        // branch, so they are read once and used for anything left blank on the
        // form. That is what makes the one-click registration possible: the
        // button posts nothing but its own name and this fills in the rest.
        $pf = function_exists('contract_prefill')
            ? contract_prefill((int)$q['id'], (int)($_POST['po_id'] ?? 0)) : [];
        // The office is chosen once here and carries to every call, job and invoice.
        // Accounts may change it at registration; it defaults to what the quote /
        // order / client record already says.
        $branchId = (int)($_POST['branch_id'] ?? 0) ?: ((int)($pf['branch_id'] ?? 0) ?: ((int)($q['office_id'] ?? 0) ?: null));
        // §6b — a structured number can be generated instead of typed: BRANCH/C/FY/NNNNN.
        $contractNo = trim($_POST['contract_number'] ?? '');
        if (function_exists('contract_numbers_external') && contract_numbers_external()) {
            if ($contractNo === '') { flash(contract_number_external_msg(), 'error'); redirect('/quote?id=' . $q['id'] . '#contract'); }
        } elseif (!empty($_POST['auto_contract']) || $contractNo === '') {
            $contractNo = gen_contract_number($branchId);
        }
        // The inherited value is used when the field was NOT SENT — which is what
        // the one-click form does, since it has no date or value inputs at all. It
        // is NOT used when the field was sent empty: the manual form shows these
        // pre-filled, so clearing one is a deliberate "there is no end date", and
        // quietly putting the inherited date back would make the field impossible
        // to clear. isset() tells the two apart exactly.
        $start = isset($_POST['start_date']) ? trim((string)$_POST['start_date']) : (string)($pf['start_date'] ?? '');
        $end   = isset($_POST['end_date'])   ? trim((string)$_POST['end_date'])   : (string)($pf['end_date'] ?? '');
        //  Real dates, and the end on or after the start (test book SALB-065).
        if (!crm_real_date($start) || !crm_real_date($end)) { flash('The contract dates must be real dates.', 'error'); redirect('/quote?id=' . $q['id']); }
        if ($start !== '' && $end !== '' && $end < $start) { flash('The contract cannot end (' . fdate($end) . ') before it starts (' . fdate($start) . ').', 'error'); redirect('/quote?id=' . $q['id']); }
        // The contract's value is the money actually committed — the client's PO
        // when there is one, the quotation when there is not.
        $cValue = (isset($_POST['value']) && trim((string)$_POST['value']) !== '') ? (float)$_POST['value']
                : (($pf['value'] ?? null) !== null ? (float)$pf['value'] : crm_quote_value_before_gst($q));   // before GST (owner, 20 Nov 2026 — A2)
        $contractId = $q['contract_id'] ?: null;
        // A won deal gets ONE contract. If this quotation already carries a LIVE
        // contract (open or awaiting approval) and a DIFFERENT number is being
        // registered, that would orphan the first and re-forward the same deal to
        // Finance under a second number. Refuse, and point to the right door.
        // A prior contract that was REJECTED or CLOSED may be registered afresh —
        // that is a genuine restart, not a duplicate.
        if ($contractId) {
            $prev = ops_one("SELECT id, contract_number, open_status FROM partner_contracts WHERE id=?", [(int)$contractId]);
            if ($prev && in_array((string)($prev['open_status'] ?? 'OPEN'), ['OPEN','PENDING'], true)
                && $contractNo !== '' && $contractNo !== (string)$prev['contract_number']) {
                flash('This ' . Tl('quote') . ' is already registered under contract ' . $prev['contract_number']
                    . ' (' . strtolower(CONTRACT_OPEN_STATES[$prev['open_status']] ?? (string)$prev['open_status']) . '). '
                    . 'A won deal gets one contract — it cannot be forwarded to Finance again under a new number. '
                    . 'For a related group company, add a group-company contract below; to revive a closed one, reopen it.', 'error');
                redirect('/quote?id=' . $q['id']);
            }
        }
        // §3 / Point 1 — one place decides whether this number is a duplicate.
        // The same number on a DIFFERENT party is refused outright: every expiry,
        // quantity and invoice figure downstream would read the wrong contract.
        // A near-miss (the same number written with different punctuation, or a
        // live contract already covering the same period) is shown as a warning
        // and the registration still goes through — it is occasionally deliberate,
        // and refusing it would leave the person with nowhere to go.
        if ($contractNo !== '' && $cid) {
            $dup = contract_duplicate_check($cid, $contractNo, null, ['start_date' => $start, 'end_date' => $end]);
            if ($dup['block'] !== '') {
                flash($dup['block'] . ' Use a different number, or correct the ' . Tl('client')
                    . ' on this ' . Tl('quote') . '.', 'error');
                redirect('/quote?id=' . $q['id']);
            }
            foreach ($dup['warn'] as $w) flash($w, 'warning');
        }
        // §6d — opening a NEW contract number needs two signatures (a manager
        // endorses, the branch manager approves). It is registered as PENDING and
        // the order is held back until it is OPEN. Re-using an existing OPEN
        // contract for the same client (rate-contract draw-down) floats at once.
        $isNew = false; $openStatus = 'OPEN';
        if ($contractNo !== '' && $cid) {
            $ex = ops_one("SELECT id, open_status FROM partner_contracts WHERE partner_id=? AND contract_number=?", [$cid, $contractNo]);
            if ($ex) { $contractId = (int)$ex['id']; $openStatus = $ex['open_status'] ?: 'OPEN'; }
            else {
                $me = user_name(current_user()); $meId = (int)(current_user()['id'] ?? 0);
                $pdo->prepare("INSERT INTO partner_contracts (partner_id,contract_number,title,value,start_date,end_date,notes,branch_id,open_status,requested_by,requested_by_id,requested_at,is_active) VALUES (?,?,?,?,?,?,?,?, 'PENDING', ?,?,?, 0)")
                    ->execute([$cid, $contractNo, ((string)($pf['title'] ?? '') ?: (string)$q['subject']), $cValue, $start, $end,
                               'From quotation ' . $q['quote_no'] . (!empty($pf['po_number']) ? ', PO ' . $pf['po_number'] : ''),
                               $branchId, $me, $meId, date('c')]);
                $contractId = (int)$pdo->lastInsertId();
                //  The company's own rule decides whether it waits for signatures
                //  (Admin → Approvals → Sales → Contract). With none, it is open now.
                $openStatus = function_exists('contract_after_register') ? contract_after_register($contractId, (int)$q['id']) : 'PENDING';
                $isNew = $openStatus === 'PENDING';
                $openedNow = $openStatus === 'OPEN';   // a new contract the company's rule ("None") opened at once
            }
        }
        // Point 3 — the order the contract was read from is attached to it, so the
        // link works in both directions from the moment it exists: the contract
        // knows its PO, and a work order raised later can prefill from it instead
        // of asking for the same PO number a third time.
        if ($contractId && !empty($pf['po_id'])) {
            try {
                $pdo->prepare("UPDATE partner_purchase_orders SET contract_id=? WHERE id=? AND COALESCE(contract_id,0)=0")
                    ->execute([$contractId, (int)$pf['po_id']]);
            } catch (Throwable $e) {}
        }
        $pdo->prepare("UPDATE quotations SET client_id=?, contract_number=?, contract_id=? WHERE id=?")->execute([$cid, $contractNo, $contractId, $q['id']]);
        if ($contractId && function_exists('contract_link_quotation')) contract_link_quotation($contractId, (int)$q['id']);
        if ($isNew) {
            // Held for approval — record it in the quotation thread, do not float yet.
            crm_log_change($q['id'], 'Contract ' . $contractNo . ' requested by ' . user_name(current_user())
                . ' — ' . contract_rule_sentence() . ', before the order floats to operations.');
            flash('Contract ' . $contractNo . ' ' . contract_registered_words($contractId) . ' The order goes to operations once it is open.', 'warning');
            redirect('/quote?id=' . $q['id']);
        }
        // Existing OPEN contract (rate-contract draw-down) — float straight away.
        $ok = $openStatus === 'OPEN' ? crm_float_ops_packet(crm_quote_get($q['id'])) : false;
        if ($openStatus === 'OPEN' && !empty($openedNow)) {
            // DEF-SAL-010 — a NEW contract opened at once because the company asks for no approval:
            // say that, not the rate-contract draw-down sentence.
            flash('Contract ' . $contractNo . ' registered and open — your company asks for no approval to open a contract. '
                . ($ok ? 'The operations packet has been e-mailed to the team.' : 'The operations packet was logged (set up e-mail in Settings to send it).'), $ok ? 'success' : 'warning');
        } elseif ($openStatus === 'OPEN') {
            flash($ok ? 'Client & contract registered — the operations packet has been e-mailed to the team.' : 'Client & contract registered. The ops packet was logged (configure SMTP in Settings to e-mail it).', $ok ? 'success' : 'warning');
        } else {
            flash('Registered against contract ' . $contractNo . ', which is still ' . strtolower(CONTRACT_OPEN_STATES[$openStatus] ?? $openStatus) . '.', 'warning');
        }
        redirect('/quote?id=' . $q['id']);
    }
    // One rate quotation → an additional contract for a related GROUP company.
    if ($route === 'quote-add-contract' && $method === 'POST') {
        ops_require(can('crm.contract.register') || is_master(), 'Only Accounts / back-office can register a contract.');
        $qid = (int)($_GET['id'] ?? 0);
        $r = crm_add_group_contract($qid, (int)($_POST['partner_id'] ?? 0), $_POST);
        if (!empty($r['err'])) { flash($r['err'], 'error'); redirect('/quote?id=' . $qid . '#contract'); }
        foreach (($r['warn'] ?? []) as $w) flash($w, 'warning');
        flash('Group contract ' . $r['contract_no'] . ' ' . contract_registered_words((int)$r['contract_id']) . ' Its ' . Tlp('call') . ' are raised from it once it is open.', 'warning');
        redirect('/quote?id=' . $qid . '#contract');
    }
    if ($route === 'quote-float' && $method === 'POST') {
        $q = crm_quote_get((int)($_GET['id'] ?? 0)); if (!$q) { http_response_code(404); view('notfound'); return; }
        ops_require(can('crm.contract.register') || can('crm.quote.send') || is_master(), 'You cannot float this to operations.');
        $ok = crm_float_ops_packet($q);
        flash($ok ? 'Handover to operations re-sent.'
                  : 'Handover to operations saved and logged. It will be e-mailed once SMTP is configured in Settings.', $ok ? 'success' : 'warning');
        redirect('/quote?id=' . $q['id']);
    }

    // ---- Send it yourself, from your own mailbox ---------------------------
    // Builds the finished message and hands it to the user's mail client. The
    // .eml form carries the quotation PDF and opens in Outlook as a draft with
    // a Send button, so the client receives it from the person, not the robot.
    //  The quotation's Costing tab, drawn again after its costing popup closes (owner, SAL-186, 14 Nov
    //  2026: change the costing "from the same screen no back and forth"), and the costing's prices for
    //  "Take the costing's prices into the line items". Read-only; the same people who may edit it.
    if ($route === 'quote-costing-card' || $route === 'quote-costing-lines') {
        ops_require(can('crm.quote.create') || can('mod.quotes.edit') || is_master_of('quotes'), 'You cannot edit quotations.');
        $q = crm_quote_get((int)($_GET['id'] ?? 0)); if (!$q) { http_response_code(404); echo $route === 'quote-costing-lines' ? '{"ok":false}' : ''; return; }
        if (function_exists('scope_allows') && !is_master() && !scope_allows($q['office_id'] ?? null, $q['sbu'] ?? null)) { http_response_code(403); return; }
        if ($route === 'quote-costing-card') { header('Content-Type: text/html; charset=utf-8'); require __DIR__ . '/../views/ops/crm/_quote_costing_tab.php'; return; }
        $pc = crm_quote_costing($q);
        header('Content-Type: application/json');
        echo json_encode($pc ? ['ok' => true, 'code' => $pc['code'], 'lines' => pc_quote_line_rows($pc)] : ['ok' => false], JSON_UNESCAPED_UNICODE);
        return;
    }
    if ($route === 'quote-compose') {
        $q = crm_quote_get((int)($_GET['id'] ?? 0)); if (!$q) { http_response_code(404); view('notfound'); return; }
        //  Sending is crm.quote.send (docs/02: a Marketing Executive "Cannot: send or approve quotes").
        //  This used to admit anyone who may create a quotation, so an executive was offered "Send from
        //  my mailbox" beside "sending is not yours to do" (owner, 14 Nov 2026).
        ops_require(can('crm.quote.send') || is_master(), 'You cannot send ' . Tlp('quote') . '.');
        ops_require(crm_quote_can_work($q), crm_assignee_words((int)crm_quote_owner_user_id($q), Tl('quote')));
        //  Q-05 — "send from my mailbox" is sending too: not before the quotation has
        //  cleared its approval (the page only drew these buttons once APPROVED or SENT;
        //  a typed address could still make the e-mail of a draft).
        //  An earlier revision never goes out, however it was approved (owner, 26 Nov 2026).
        if (crm_quote_superseded($q)) { flash(crm_quote_superseded_words($q), 'error'); redirect('/quote?id=' . $q['id']); }
        if (!crm_quote_doc_cleared($q)) { flash(crm_quote_transition_problem($q, 'SENT') ?: 'This ' . Tl('quote') . ' needs approval before it goes to the ' . Tl('client') . '.', 'error'); redirect('/quote?id=' . $q['id']); }
        [$subject, $body] = crm_quote_message($q);
        [$fromEmail, $fromName] = compose_from();
        $to = (string)($q['contact_email'] ?? '');
        $mode = $_GET['mode'] ?? 'eml';
        if ($mode === 'mailto') { redirect(compose_mailto($to, $subject, $body)); }
        if ($mode === 'gmail')  { crm_log_change($q['id'], 'Opened in Gmail by ' . ($fromName ?: 'the sender') . ' to send by hand'); redirect(compose_gmail($to, $subject, $body)); }
        if ($mode === 'owa')    { redirect(compose_owa($to, $subject, $body)); }
        // Default: a real draft, with the quotation PDF and anything marked to
        // go out with it already attached.
        $att = [];
        $tpl = ops_one("SELECT * FROM crm_templates WHERE kind='QUOTE_DOC' ORDER BY is_default DESC, id DESC");
        $pdf = quote_pdf_build($q, crm_quote_lines($q['id']), $tpl ?: [], quote_signature($q), quote_letterhead($q['office_id'] ?? null));
        if ($pdf) $att[] = ['name' => 'Quote-' . preg_replace('/[^A-Za-z0-9_.-]/', '', $q['quote_no'] . ($q['rev'] > 0 ? '-R' . $q['rev'] : '')) . '.pdf',
                            'data' => $pdf, 'type' => 'application/pdf'];
        foreach (crm_quote_files($q['id']) as $f) {
            if ((int)$f['share_with_inspector'] !== 1 && $f['kind'] !== 'ATTACHMENT') continue;
            if (!in_array($f['kind'], ['ATTACHMENT', 'QUOTE_DOC'], true)) continue;   // only what goes to the client
            $row = ops_one("SELECT file_data, mime, file_name FROM quote_files WHERE id=?", [(int)$f['id']]);
            if ($row) $att[] = ['name' => $row['file_name'], 'data' => base64_decode((string)$row['file_data']), 'type' => $row['mime'] ?: 'application/octet-stream'];
        }
        crm_log_change($q['id'], 'Opened in ' . ($fromName ?: 'the sender') . "'s mailbox to send by hand");
        compose_eml_download('Quote-' . $q['quote_no'], compose_eml($to, $subject, $body, '', $att, $fromEmail, $fromName));
        return;
    }
    // The same, for chasing a follow-up that is due.
    if ($route === 'followup-compose') {
        $f = ops_one("SELECT * FROM quote_followups WHERE id=?", [(int)($_GET['id'] ?? 0)]);
        if (!$f) { http_response_code(404); view('notfound'); return; }
        $q = crm_quote_get((int)$f['quote_id']); if (!$q) { http_response_code(404); view('notfound'); return; }
        [$fromEmail, $fromName] = compose_from();
        $et = ops_one("SELECT * FROM crm_templates WHERE kind='EMAIL_FOLLOWUP' AND active=1 ORDER BY is_default DESC, id DESC");
        $subject = ($et && $et['subject']) ? crm_fill_email($et['subject'], $q) : ('Following up: ' . quote_label($q));
        $body    = ($et && $et['body'])    ? crm_fill_email($et['body'], $q)    : crm_default_followup_email($q);
        if (($_GET['mode'] ?? '') === 'mailto') redirect(compose_mailto((string)$q['contact_email'], $subject, $body));
        compose_eml_download('Followup-' . $q['quote_no'],
            compose_eml((string)$q['contact_email'], $subject, $body, '', [], $fromEmail, $fromName));
        return;
    }

    // ---- §xiv / §xxiv — files against a quote -----------------------------
    if ($route === 'quote-files' && $method === 'POST') {
        $q = crm_quote_get((int)($_GET['id'] ?? 0)); if (!$q) { http_response_code(404); view('notfound'); return; }
        ops_require(can('crm.quote.create') || can('mod.quotes.edit') || is_master_of('quotes'), 'You cannot attach files to ' . Tlp('quote') . '.');
        //  Once it has gone to the customer the screen offers no upload (except to a master);
        //  a typed address is refused the same way (test book SALB-060).
        ops_require(!quote_is_locked($q) || is_master(), 'This ' . Tl('quote') . ' has gone to the customer, so its documents are fixed. A change is a revision.');
        $kind  = in_array($_POST['kind'] ?? '', array_keys(QUOTE_FILE_KINDS), true) ? $_POST['kind'] : 'ATTACHMENT';
        $note  = trim($_POST['note'] ?? '');
        $share = !empty($_POST['share_with_inspector']) ? 1 : 0;
        $n = 0; $skipped = [];
        $files = $_FILES['files'] ?? null;
        if ($files && is_array($files['tmp_name'])) {
            foreach ($files['tmp_name'] as $i => $tmp) {
                if (!$tmp || !is_uploaded_file($tmp)) continue;
                $size = (int)($files['size'][$i] ?? 0);
                if ($size <= 0) { $skipped[] = $files['name'][$i] . ' (the file is empty)'; continue; }
                if ($size > QUOTE_FILE_MAX) { $skipped[] = $files['name'][$i] . ' (over ' . round(QUOTE_FILE_MAX / 1048576) . ' MB)'; continue; }
                $pdo->prepare("INSERT INTO quote_files (quote_id,kind,file_name,mime,file_data,note,share_with_inspector,uploaded_by,uploaded_at) VALUES (?,?,?,?,?,?,?,?,?)")
                    ->execute([$q['id'], $kind, mb_substr((string)$files['name'][$i], 0, 200),
                        (string)($files['type'][$i] ?? ''), base64_encode((string)file_get_contents($tmp)),
                        $note, $share, user_name(current_user()), date('c')]);
                $n++;
            }
        }
        // The client's PO number and date live on the quote itself.
        if ($kind === 'PO') {
            $po = trim($_POST['po_number'] ?? ''); $pd = trim($_POST['po_date'] ?? '');
            if ($po !== '' || $pd !== '') $pdo->prepare("UPDATE quotations SET po_number=?, po_date=? WHERE id=?")->execute([$po, $pd, $q['id']]);
        }
        if ($n) crm_log_change($q['id'], $n . ' ' . strtolower(QUOTE_FILE_KINDS[$kind]) . ' file(s) attached');
        flash($n ? ($n . ' file(s) attached.' . ($skipped ? ' Skipped: ' . implode(', ', $skipped) : '')) : ('Nothing uploaded.' . ($skipped ? ' Skipped: ' . implode(', ', $skipped) : '')), $n ? 'success' : 'error');
        redirect('/quote?id=' . $q['id']);
    }
    if ($route === 'quote-file') {
        $f = ops_one("SELECT * FROM quote_files WHERE id=?", [(int)($_GET['id'] ?? 0)]);
        if (!$f) { http_response_code(404); echo 'Not found'; return; }
        $bin = base64_decode((string)$f['file_data']);
        header('Content-Type: ' . ($f['mime'] ?: 'application/octet-stream'));
        header('Content-Disposition: ' . download_disposition((string)$f['file_name']));   // any language (SALB-059)
        header('Content-Length: ' . strlen($bin));
        echo $bin; return;
    }
    if ($route === 'quote-file-delete' && $method === 'POST') {
        $f = ops_one("SELECT * FROM quote_files WHERE id=?", [(int)($_GET['id'] ?? 0)]);
        if (!$f) { flash('File not found.', 'error'); redirect('/quotes'); }
        ops_require(can('crm.quote.create') || is_master(), 'You cannot remove attachments.');
        //  A sent quotation's documents are the record of what the customer received (SALB-060).
        ops_require(!quote_is_locked(crm_quote_get((int)$f['quote_id'])), 'This ' . Tl('quote') . ' has gone to the customer, so its documents cannot be removed.');
        $pdo->prepare("DELETE FROM quote_files WHERE id=?")->execute([(int)$f['id']]);
        crm_log_change((int)$f['quote_id'], 'Removed attachment ' . $f['file_name']);
        flash('Attachment removed.');
        redirect('/quote?id=' . (int)$f['quote_id']);
    }

    // ---- §xix — ask the Super Admin to re-open a closed quote ---------------
    if ($route === 'quote-unlock' && $method === 'POST') {
        $q = crm_quote_get((int)($_GET['id'] ?? 0)); if (!$q) { http_response_code(404); view('notfound'); return; }
        $do = $_POST['do'] ?? 'request';
        if ($do === 'request') {
            $reason = trim($_POST['reason'] ?? '');
            if ($reason === '') { flash('Say why it needs to be re-opened.', 'error'); redirect('/quote?id=' . $q['id']); }
            if (quote_edit_request_open($q['id'])) { flash('A request is already pending for this ' . Tl('quote') . '.', 'error'); redirect('/quote?id=' . $q['id']); }
            $pdo->prepare("INSERT INTO quote_edit_requests (quote_id,requested_by,requested_by_id,reason,status,created_at) VALUES (?,?,?,?, 'PENDING', ?)")
                ->execute([$q['id'], user_name(current_user()), current_user()['id'] ?? null, $reason, date('c')]);
            crm_log_change($q['id'], 'Re-edit requested — ' . $reason);
            foreach (leadership_emails() as $to)
                ops_mail($to, 'Re-edit requested: ' . quote_label($q),
                    user_name(current_user()) . " has asked to re-open " . quote_label($q) . " ({$q['client_name']}).\n\nReason: $reason\n\n" . app_name(), '', 'QUOTE_UNLOCK');
            flash('Request raised. Only the Super Admin can grant it.');
        } else {
            ops_require(is_master(), 'Only the Super Admin can decide a re-edit request.');
            $req = ops_one("SELECT * FROM quote_edit_requests WHERE id=?", [(int)($_POST['req'] ?? 0)]);
            if (!$req) { flash('Request not found.', 'error'); redirect('/quote?id=' . $q['id']); }
            $note = trim($_POST['note'] ?? '');
            if ($do === 'grant') {
                $hours = max(1, min(168, (int)($_POST['hours'] ?? 24)));
                $until = date('c', time() + $hours * 3600);
                $pdo->prepare("UPDATE quote_edit_requests SET status='GRANTED', decided_by=?, decided_at=?, decision_note=?, expires_at=? WHERE id=?")
                    ->execute([user_name(current_user()), date('c'), $note, $until, $req['id']]);
                $pdo->prepare("UPDATE quotations SET unlocked_until=? WHERE id=?")->execute([$until, $q['id']]);
                crm_log_change($q['id'], 'Re-edit granted for ' . $hours . 'h by ' . user_name(current_user()));
                flash('Unlocked for ' . $hours . ' hour(s). It re-locks itself afterwards.');
            } else {
                $pdo->prepare("UPDATE quote_edit_requests SET status='REFUSED', decided_by=?, decided_at=?, decision_note=? WHERE id=?")
                    ->execute([user_name(current_user()), date('c'), $note, $req['id']]);
                crm_log_change($q['id'], 'Re-edit refused by ' . user_name(current_user()));
                flash('Request refused.');
            }
        }
        redirect('/quote?id=' . $q['id']);
    }

    // ---- §xxvi — follow-ups are editable, one row at a time -----------------
    if ($route === 'quote-followup' && $method === 'POST') {
        $q = crm_quote_get((int)($_GET['id'] ?? 0)); if (!$q) { http_response_code(404); view('notfound'); return; }
        ops_require(can('crm.quote.send') || can('crm.quote.create') || is_master(), 'You cannot change follow-ups.');
        $do = $_POST['do'] ?? 'save';
        if ($do === 'add' && trim((string)($_POST['note'] ?? '')) === '') {
            // DEF-SAL-033 — an empty "+ Add" saved a blank follow-up row.
            flash('Say what the follow-up is (for example "Call Ravi about the PO") — nothing was added.', 'error');
        } elseif ($do === 'add' && !crm_real_date(trim((string)($_POST['due_date'] ?? '')))) {
            flash('That follow-up date is not a real date — nothing was added.', 'error');
        } elseif ($do === 'add') {
            $due = trim($_POST['due_date'] ?? '') ?: date('Y-m-d');
            $pdo->prepare("INSERT INTO quote_followups (quote_id,kind,due_date,status,note,created_at) VALUES (?,?,?, 'PENDING', ?, ?)")
                ->execute([$q['id'], trim($_POST['kind'] ?? 'MANUAL') ?: 'MANUAL', $due, trim($_POST['note'] ?? ''), date('c')]);
            flash('Follow-up added.');
        } elseif ($do === 'delete') {
            $st = $pdo->prepare("DELETE FROM quote_followups WHERE id=? AND quote_id=?"); $st->execute([(int)($_POST['fid'] ?? 0), $q['id']]);
            //  Say so only when one was removed (SALB-047: another quotation's follow-up is not this one's).
            $st->rowCount() ? flash('Follow-up removed.') : flash('That follow-up is not on this ' . Tl('quote') . ' — nothing was removed.', 'error');
        } else {
            //  Real dates and the listed statuses only (SALB-045): a follow-up dated 31 Feb never comes due.
            foreach ((array)($_POST['f_id'] ?? []) as $i => $fid) {
                if (!crm_real_date(trim((string)($_POST['f_due'][$i] ?? ''))) || !crm_real_date(trim((string)($_POST['f_done'][$i] ?? '')))
                    || !in_array((string)($_POST['f_status'][$i] ?? 'PENDING'), ['PENDING', 'DONE', 'SENT', 'SKIPPED'], true)) {
                    flash('A follow-up has a date that is not real, or an unknown status — nothing was saved. Check the dates.', 'error');
                    redirect('/quote?id=' . $q['id']);
                }
            }
            foreach ((array)($_POST['f_id'] ?? []) as $i => $fid) {
                $pdo->prepare("UPDATE quote_followups SET due_date=?, status=?, done_date=?, note=? WHERE id=? AND quote_id=?")
                    ->execute([trim((string)($_POST['f_due'][$i] ?? '')), (string)($_POST['f_status'][$i] ?? 'PENDING'),
                        trim((string)($_POST['f_done'][$i] ?? '')), trim((string)($_POST['f_note'][$i] ?? '')), (int)$fid, $q['id']]);
            }
            flash('Follow-ups saved.');
        }
        redirect('/quote?id=' . $q['id']);
    }
}

// ---------------------------------------------------------------------------
//  §xxii — the register as a spreadsheet. Everything the sales desk asks for:
//  when it went out, when it was accepted, who the contact is, and every
//  follow-up date, so chasing can be audited outside the app.
// ---------------------------------------------------------------------------
// ---------------------------------------------------------------------------
//  Contract number pending
//
//  Winning a quotation and registering the contract are two jobs done by two
//  people. Accounts creates the contract number; the coordinator raises calls
//  against it. Neither used to know the other was waiting, so a won order could
//  sit for a week with nobody realising anything was outstanding — and calls
//  raised in the meantime carried no contract reference at all.
//
//  Scheduling is deliberately NOT blocked. Work does not wait for paperwork;
//  it just has to be visible that the paperwork is outstanding.
// ---------------------------------------------------------------------------
function quotes_awaiting_contract($limit = 100) {
    //  Accounts' work queue, not a salesperson's list: branch scope only (not Q10).
    [$w, $a] = scope_clause('q.office_id', 'q.sbu');
    return ops_all("SELECT q.id, q.quote_no, q.rev, q.client_name, q.subject, q.total_amount, q.accepted_date,
                           q.client_id, q.office_id
                    FROM quotations q
                    WHERE q.is_current=1 AND q.status='ACCEPTED'
                      AND (q.contract_number IS NULL OR q.contract_number='')
                      AND $w
                    ORDER BY q.accepted_date, q.id", $a);
}
function quotes_awaiting_contract_count() { return count(quotes_awaiting_contract()); }
// Owner, 9 Dec 2026 (ADR-006, BOSS-8): "Yes — depending on client relationships and urgency;
// the coordinator starts it." Urgent work may start before its contract number exists. This is
// Accounts' reminder: every OPEN work order whose contract is not in the register — no number
// and no quotation behind it, or a number typed that was never registered. A work order raised
// from a won quotation is not repeated here: that quotation is already in the list above it.
// It disappears by itself once the contract is registered and the work order carries its number.
function calls_awaiting_contract($limit = 200) {
    [$w, $a] = scope_clause('c.ibo_office_id', 'c.sbu');
    $open = function_exists('opk_call_open_sql') ? opk_call_open_sql('c') : "COALESCE(c.status,'') NOT IN ('CLOSED','CANCELLED')";
    $rows = ops_all("SELECT c.id, c.call_code, c.client_id, c.contract_number, c.created_at,
                           COALESCE(NULLIF(p.display_name,''), p.legal_name) AS client_name,
                           u.first_name AS coord_first, u.last_name AS coord_last
                      FROM calls c
                      LEFT JOIN business_partners p ON p.id=c.client_id
                      LEFT JOIN users u ON u.id=c.coordinator_id
                     WHERE $open AND $w
                       AND (   (COALESCE(c.contract_number,'')='' AND COALESCE(c.quotation_id,0)=0)
                            OR (COALESCE(c.contract_number,'')<>''
                                AND NOT EXISTS (SELECT 1 FROM partner_contracts pc WHERE pc.contract_number=c.contract_number)))
                     ORDER BY c.created_at, c.id LIMIT " . (int)$limit, $a) ?: [];
    foreach ($rows as &$r) { $r['coordinator_name'] = trim(($r['coord_first'] ?? '') . ' ' . ($r['coord_last'] ?? '')); }
    unset($r);
    return $rows;
}
// Days since a won quotation has been waiting for its contract number.
function contract_wait_days($q) {
    $d = trim((string)($q['accepted_date'] ?? ''));
    if ($d === '') return null;
    return days_between($d, date('Y-m-d'));
}
// Is this call's commercial paperwork incomplete? Used by the call screens to
// keep saying so until somebody fixes it.
function call_contract_gap($call) {
    $cn = trim((string)($call['contract_number'] ?? ''));
    //  OA-07 (owner, 29 Nov 2026, decision 1): a number typed by hand that is not
    //  in the contract register is allowed, and keeps saying so until it is.
    if ($cn !== '') {
        try { $reg = (int) ops_val("SELECT COUNT(*) FROM partner_contracts WHERE contract_number=?", [$cn]); }
        catch (Throwable $e) { $reg = 1; }
        if ($reg > 0) return null;
        return ['kind' => 'UNREGISTERED',
                'text' => 'Contract ' . $cn . ' is not in the contract register. The work can go ahead, but the contract\'s dates, '
                        . 'quantity and balance cannot be checked against it until it is registered.'];
    }
    $qid = (int)($call['quotation_id'] ?? 0);
    if (!$qid) {
        return ['kind' => 'DIRECT',
                'text' => 'No contract number on this ' . Tl('call') . ', and no ' . Tl('quote') . ' behind it. '
                        . 'If it draws on an existing contract, type the number on the ' . Tl('call') . ' so the '
                        . 'draw-down stays visible against it.'];
    }
    $q = ops_one("SELECT quote_no, rev, status, client_name FROM quotations WHERE id=?", [$qid]);
    if (!$q) return null;
    return ['kind' => 'PENDING', 'quote_id' => $qid, 'quote_no' => $q['quote_no'],
            'text' => 'Contract number not yet created for ' . quote_label($q) . '. '
                    . 'Accounts have been notified; this ' . Tl('call') . ' can go ahead without it, '
                    . 'but it will keep showing as outstanding until the number is registered.'];
}

function crm_quotes_export($rows) {
    $out = [[
        ucfirst(Tl('quote')) . ' no', 'Rev', 'Status', 'Origin', ucfirst(Tl('client')), 'Contact', 'Contact e-mail',
        'Contact mobile', T('sbu'), 'Primary ' . T('office'), 'Executing ' . TP('office'), 'Product category',
        'Subject', 'Sites', 'Created', 'Submitted for approval', 'Approved', 'Sent', 'Accepted',
        'Lost / rejected on', 'Lost reason', 'Rejected by', 'Reject comment',
        'Contract number', 'PO number', 'PO date', 'Payment terms',
        'Subtotal', 'GST %', 'Total', 'Follow-ups done', 'Follow-up dates', 'Owner',
    ]];
    $offAll = []; foreach (offices_list() as $o) $offAll[(int)$o['id']] = $o['name'];
    foreach ($rows as $q) {
        $fu = ops_all("SELECT kind, due_date, status, done_date FROM quote_followups WHERE quote_id=? ORDER BY due_date", [(int)$q['id']]);
        $done = array_filter($fu, fn($f) => ($f['status'] ?? '') === 'DONE' || ($f['done_date'] ?? '') !== '');
        $fuTxt = implode(' | ', array_map(fn($f) =>
            ($f['kind'] ?: '?') . ' due ' . fdate($f['due_date'], '—')
            . (($f['done_date'] ?? '') !== '' ? ' done ' . fdate($f['done_date']) : ' (' . strtolower($f['status'] ?: 'pending') . ')'), $fu));
        $sites = implode(' | ', array_map(fn($L) => quote_location_label($L) . ': ' . quote_location_line($L), crm_quote_locations((int)$q['id'])));
        $exec = array_filter(array_map('intval', explode(',', (string)($q['exec_office_ids'] ?? ''))));
        $approved = ops_val("SELECT MAX(acted_at) FROM quote_approvals WHERE quote_id=? AND status='APPROVED'", [(int)$q['id']]);
        $out[] = [
            $q['quote_no'], (int)$q['rev'], lk_options_or('quote_status', QUOTE_STATUS)[$q['status']] ?? $q['status'],
            lk_options_or('quote_origin', QUOTE_ORIGINS)[$q['origin'] ?? 'OWN'] ?? ($q['origin'] ?? ''),
            $q['client_name'], $q['contact_name'], $q['contact_email'], $q['contact_mobile'],
            lk_options_or('sbu', OPS_SBUS)[$q['sbu']] ?? $q['sbu'],
            $offAll[(int)($q['office_id'] ?? 0)] ?? '',
            implode(' + ', array_map(fn($i) => $offAll[$i] ?? $i, $exec)),
            product_cat_label($q['product_category'] ?? ''), $q['subject'], $sites,
            fdate(substr((string)$q['created_at'], 0, 10), ''),
            fdate(substr((string)($q['submitted_at'] ?? ''), 0, 10), ''),
            fdate(substr((string)$approved, 0, 10), ''),
            fdate(substr((string)$q['sent_at'], 0, 10), ''),
            fdate($q['accepted_date'], ''),
            fdate(substr((string)($q['rejected_at'] ?? ''), 0, 10), ''),
            lk_options_or('quote_lost_reason', QUOTE_LOST_REASONS)[$q['lost_reason'] ?? ''] ?? ($q['lost_reason_other'] ?? ''),
            $q['rejected_by'] ?? '', $q['reject_remarks'] ?? '',
            $q['contract_number'] ?? '', $q['po_number'] ?? '', fdate($q['po_date'] ?? '', ''),
            $q['payment_terms'] ?? '',
            (float)$q['subtotal'], (float)$q['gst_pct'], (float)$q['total_amount'],
            count($done) . ' of ' . count($fu), $fuTxt, $q['created_by'] ?? '',
        ];
    }
    return $out;
}

// What can be filed against a quote (§xiv, §xxiv).
const QUOTE_FILE_KINDS = [
    'QUOTE_DOC'  => 'Our quotation (the copy sent)',
    'ATTACHMENT' => 'General attachment',
    'CLIENT_DOC' => "Client's document / enquiry",
    'PO'         => 'Purchase order',
    'INSP_DOC'   => 'Inspection document (spec, drawing, QAP)',
];
const QUOTE_FILE_MAX = 8388608;   // 8 MB per file
// §xxiv — the documents filed against the quote that the field engineer needs:
// the PO, the specification, the drawing, the QAP. Reached from the job (which
// carries quotation_id) and from the call behind it, so whoever the call is
// allocated to sees exactly what the client sent.
function quote_docs_for_job($jobId) {
    $qid = (int)ops_val("SELECT quotation_id FROM jobs WHERE id=?", [(int)$jobId]);
    return $qid ? quote_docs_shared($qid) : [];
}
function quote_docs_for_call($callId) {
    $qid = (int)ops_val("SELECT COALESCE(MAX(quotation_id),0) FROM jobs WHERE call_id=? AND quotation_id IS NOT NULL", [(int)$callId]);
    return $qid ? quote_docs_shared($qid) : [];
}
function quote_docs_shared($qid) {
    return ops_all("SELECT id, kind, file_name, mime, note, uploaded_at, LENGTH(file_data) AS b64len
                    FROM quote_files WHERE quote_id=? AND share_with_inspector=1
                      AND kind IN ('PO','INSP_DOC','CLIENT_DOC') ORDER BY kind, id", [(int)$qid]);
}
function crm_quote_files($qid, $kind = null) {
    $sql = "SELECT id, quote_id, kind, file_name, mime, note, share_with_inspector, uploaded_by, uploaded_at,
                   LENGTH(file_data) AS b64len FROM quote_files WHERE quote_id=?";
    $args = [(int)$qid];
    if ($kind) { $sql .= " AND kind=?"; $args[] = $kind; }
    return ops_all($sql . " ORDER BY id DESC", $args);
}

// ---------------------------------------------------------------------------
//  Operations link (§16 revenue, §21/§22 HOLD, §24 deliverables)
// ---------------------------------------------------------------------------
// Accepted / in-flight quotes a job can be booked against (client-scoped).
// $keep: the quotation the job is already on — always offered, so saving the job
// never clears a link just because that quotation was revised since.
function job_linkable_quotes($clientId, $keep = 0) {
    $clientId = (int)$clientId; $keep = (int)$keep;
    $rows = $clientId
        ? ops_all("SELECT id, quote_no, rev, contract_number, total_amount FROM quotations WHERE is_current=1 AND status IN ('ACCEPTED','APPROVED','SENT') AND client_id=? ORDER BY (status='ACCEPTED') DESC, id DESC", [$clientId])
        : ops_all("SELECT id, quote_no, rev, contract_number, total_amount FROM quotations WHERE is_current=1 AND status='ACCEPTED' ORDER BY id DESC LIMIT 50");
    $rows = $rows ?: [];
    if ($keep && !in_array($keep, array_map(fn($r) => (int)$r['id'], $rows), true)) {
        $k = ops_one("SELECT id, quote_no, rev, contract_number, total_amount FROM quotations WHERE id=?", [$keep]);
        if ($k) array_unshift($rows, $k);
    }
    return $rows;
}
// Inherit the advance / report-vs-payment conditions (and blank deliverables) from
// the linked quotation onto the job, so the inspector sees the right HOLD (§21,§22,§24).
function crm_apply_quote_to_job($jobId) {
    $j = ops_one("SELECT quotation_id, deliverables FROM jobs WHERE id=?", [(int)$jobId]);
    if (!$j || empty($j['quotation_id'])) return;
    $q = ops_one("SELECT advance_required, advance_pct, report_vs_payment FROM quotations WHERE id=?", [(int)$j['quotation_id']]);
    if (!$q) return;
    db()->prepare("UPDATE jobs SET adv_required=?, adv_pct=?, report_hold=? WHERE id=?")
        ->execute([(int)$q['advance_required'], (float)$q['advance_pct'], (int)$q['report_vs_payment'], (int)$jobId]);
    // §24: if the job has no deliverables yet, pull any listed on the quote's lines.
    if (trim((string)($j['deliverables'] ?? '')) === '') {
        $dl = [];
        foreach (ops_all("SELECT deliverables FROM quote_lines WHERE quote_id=? AND deliverables<>''", [(int)$j['quotation_id']]) as $l)
            foreach (explode(',', $l['deliverables']) as $d) { $d = trim($d); if ($d !== '') $dl[$d] = 1; }
        if ($dl) db()->prepare("UPDATE jobs SET deliverables=? WHERE id=?")->execute([implode(',', array_keys($dl)), (int)$jobId]);
    }
}
// HOLD reasons an inspector must not ignore before issuing the deliverable.
function job_hold_reasons($j) {
    $r = [];
    if (!empty($j['adv_required']) && empty($j['adv_received'])) $r[] = 'advance payment not yet received';
    if (!empty($j['report_hold']) && empty($j['payment_received'])) $r[] = 'payment pending — report only against payment';
    return $r;
}

// ---------------------------------------------------------------------------
//  Acceptance → client/contract registration → Operations hand-off (§12,§13)
// ---------------------------------------------------------------------------
// ---------------------------------------------------------------------------
//  What the sales conversation already knew
//
//  A client usually starts life as a name typed into an inquiry or a quotation,
//  with a person's name, an e-mail, a mobile, a business unit and a list of the
//  inspections they are asking for. When somebody finally opens the master and
//  completes it, all of that is sitting three screens away and gets typed again
//  — or, more often, not typed at all.
//
//  So the moment a client record exists, it takes what the sales side already
//  recorded: the types of inspection wanted, the first contact, and the Business Unit.
//  Nothing is overwritten — an inspection type already ticked stays ticked, and
//  a contact of the same name is not added twice.
// ---------------------------------------------------------------------------
function partner_carry_from_crm($partnerId, $name = '') {
    $partnerId = (int)$partnerId;
    $p = $partnerId ? ops_one("SELECT * FROM business_partners WHERE id=?", [$partnerId]) : null;
    if (!$p) return ['linked' => 0, 'types' => 0, 'contacts' => 0];
    $name = trim((string)$name) ?: trim((string)($p['legal_name'] ?? ''));
    $norm = normalize_name($name);
    $linked = 0; $types = 0; $contacts = 0;

    // Everything the sales side holds for this company, whether it was linked
    // to the record or only ever carried the name.
    $rows = [];
    foreach ([['crm_inquiries', 'sbu', ''], ['quotations', 'sbu', 'inspection_types']] as [$t, $sbuCol, $typeCol]) {
        try {
            foreach (ops_all("SELECT * FROM $t WHERE client_id = ? OR client_id IS NULL OR client_id = 0", [$partnerId]) as $r) {
                $rn = normalize_name((string)($r['client_name'] ?? ''));
                if ((int)($r['client_id'] ?? 0) !== $partnerId && ($rn === '' || $rn !== $norm)) continue;
                $r['_table'] = $t; $r['_types'] = $typeCol;
                $rows[] = $r;
                // Same company, so say so — the register stops showing it as a
                // loose name and every report can count it.
                if ((int)($r['client_id'] ?? 0) !== $partnerId) {
                    db()->prepare("UPDATE $t SET client_id=? WHERE id=?")->execute([$partnerId, $r['id']]);
                    $linked++;
                }
            }
        } catch (Throwable $e) { continue; }
    }
    if (!$rows) return ['linked' => 0, 'types' => 0, 'contacts' => 0];

    // The inspections they have been asking for, merged with anything already ticked.
    $have = array_values(array_filter(array_map('trim', explode(',', (string)($p['inspection_types'] ?? '')))));
    $before = count($have);
    foreach ($rows as $r) {
        if (($r['_types'] ?? '') === '') continue;
        foreach (array_filter(array_map('trim', explode(',', (string)($r[$r['_types']] ?? '')))) as $t)
            if ($t !== '' && !in_array($t, $have, true)) $have[] = $t;
    }
    if (count($have) > $before) {
        db()->prepare("UPDATE business_partners SET inspection_types=? WHERE id=?")
            ->execute([implode(',', $have), $partnerId]);
        $types = count($have) - $before;
    }

    // The person they have been talking to. A contact of the same name is left
    // alone — the master's version is the one somebody checked.
    foreach ($rows as $r) {
        $cn = trim((string)($r['contact_name'] ?? ''));
        if ($cn === '') continue;
        $exists = ops_val("SELECT id FROM partner_contacts WHERE partner_id=? AND LOWER(name)=?",
                          [$partnerId, strtolower($cn)]);
        if ($exists) continue;
        $isFirst = !ops_val("SELECT id FROM partner_contacts WHERE partner_id=?", [$partnerId]);
        db()->prepare("INSERT INTO partner_contacts (partner_id,name,email,mobile,is_primary,department)
                       VALUES (?,?,?,?,?,?)")
            ->execute([$partnerId, $cn, trim((string)($r['contact_email'] ?? '')),
                       trim((string)($r['contact_mobile'] ?? '')), $isFirst ? 1 : 0,
                       $r['_table'] === 'quotations' ? 'From ' . T('quote') : 'From ' . T('inquiry')]);
        $contacts++;
    }
    return ['linked' => $linked, 'types' => $types, 'contacts' => $contacts];
}
// D5 (owner, 21 Nov 2026 — findings J3-01, "as recommended"): a person typed on an
// inquiry for a customer already on file is added to that customer's Contacts when
// they are not there yet — matched on mobile (its last ten digits) or e-mail, else on
// the name when neither is given. Never replaces anyone and is never made the main
// contact over an existing one; written in the customer's history. Returns true when added.
function crm_inquiry_add_contact($partnerId, $name, $email, $mobile, $inqNo = '', $inqId = 0) {
    $partnerId = (int) $partnerId; $name = trim((string) $name); $email = trim((string) $email); $mobile = trim((string) $mobile);
    if (!$partnerId || $name === '' || !ops_val("SELECT 1 FROM business_partners WHERE id=?", [$partnerId])) return false;
    $digits = fn($s) => substr(preg_replace('/\D+/', '', (string) $s), -10);
    foreach (ops_all("SELECT name, email, mobile FROM partner_contacts WHERE partner_id=?", [$partnerId]) ?: [] as $c) {
        if ($mobile !== '' && strlen($digits($mobile)) >= 6 && $digits($c['mobile'] ?? '') === $digits($mobile)) return false;
        if ($email !== '' && strcasecmp(trim((string) ($c['email'] ?? '')), $email) === 0) return false;
        if ($mobile === '' && $email === '' && strcasecmp(trim((string) $c['name']), $name) === 0) return false;
    }
    $isFirst = !ops_val("SELECT 1 FROM partner_contacts WHERE partner_id=?", [$partnerId]);
    db()->prepare("INSERT INTO partner_contacts (partner_id,name,email,mobile,is_primary,department) VALUES (?,?,?,?,?,?)")
        ->execute([$partnerId, $name, $email, $mobile, $isFirst ? 1 : 0, 'From ' . T('inquiry') . ($inqNo !== '' ? ' ' . $inqNo : '')]);
    if (function_exists('act_log'))
        act_log('INQUIRY', (int) $inqId, 'SYSTEM', 'Contact ' . $name . ' added to the ' . Tl('client') . "'s contacts from " . Tl('inquiry') . ($inqNo !== '' ? ' ' . $inqNo : '')
                . ' (by ' . user_name(current_user()) . ')', ['auto' => 1, 'partner_id' => $partnerId]);
    return true;
}

// One sentence for the flash message, or '' when nothing came across.
function partner_carry_text($res) {
    $bits = [];
    if ($res['types'])    $bits[] = $res['types'] . ' type(s) of inspection';
    if ($res['contacts']) $bits[] = $res['contacts'] . ' contact(s)';
    if ($res['linked'])   $bits[] = $res['linked'] . ' ' . Tl('inquiry') . '/' . Tl('quote') . ' linked to this record';
    if (!$bits) return '';
    $last = array_pop($bits);
    return 'Carried across from the sales side: ' . ($bits ? implode(', ', $bits) . ' and ' . $last : $last) . '.';
}

// Ensure the quote's customer is a registered client; create one if only a name
// was typed. Returns the business_partner id (or null if there is nothing to use).
// A customer already on file that a quotation's TYPED name looks like — the case
// where a person must say "same company" or "a different one" before acceptance
// puts a customer on file (Sales audit SA-18). A name is evidence, not proof, so
// it is never linked silently; an exact name, or a matching GSTIN / PAN, is linked
// as before without asking. Returns the partner row, or null when there is
// nothing to ask.
function crm_quote_possible_customer($q) {
    if (!empty($q['client_id'])) return null;
    $name = trim((string)($q['client_name'] ?? '')); if ($name === '') return null;
    if (ops_val("SELECT id FROM business_partners WHERE is_client=1 AND (legal_name=? OR display_name=?) LIMIT 1", [$name, $name])) return null;
    if (!function_exists('partner_find_or_problem')) return null;
    $hit = partner_find_or_problem($name, (string)($q['gstin'] ?? ''), (string)($q['pan'] ?? ''), '', 0);
    return (($hit['confidence'] ?? 'NONE') === 'POSSIBLE') ? $hit['row'] : null;
}
function crm_register_client_for_quote($q) {
    if (!empty($q['client_id'])) return (int)$q['client_id'];
    $name = trim($q['client_name'] ?? ''); if ($name === '') return null;
    $ex = ops_val("SELECT id FROM business_partners WHERE is_client=1 AND (legal_name=? OR display_name=?) LIMIT 1", [$name, $name]);
    if ($ex) return (int)$ex;
    //  Phase 6 · Batch 3 (F5) — the same guard the staff "add a company" screen
    //  uses, rather than a second rule that drifts away from it.
    //
    //  An EXACT match means an AUTHORITATIVE identifier — a GSTIN, PAN or TAN —
    //  already belongs to a company on file. There is no judgement to make and
    //  nobody standing here to make one: attach the quotation to the record that
    //  exists. That is not a merge and nothing is rewritten; it is simply the
    //  refusal to type the same company in twice.
    //
    //  A NAME match is not proof. Two real companies do share a name, so the
    //  second record is allowed — and the fact that it looked like an existing
    //  one is written down, so it can be reviewed rather than discovered later.
    $near = null;
    if (function_exists('partner_find_or_problem')) {
        $hit = partner_find_or_problem($name, (string)($q['gstin'] ?? ''), (string)($q['pan'] ?? ''), '', 0);
        if (($hit['confidence'] ?? 'NONE') === 'EXACT') {
            $pid = (int)$hit['row']['id'];
            if (function_exists('partner_audit_created'))
                partner_audit_created($pid, 'A quotation for "' . $name . '" was attached to this organisation '
                                          . '(matched by ' . $hit['by'] . ') instead of creating a second record');
            partner_carry_from_crm($pid, $name);
            return $pid;
        }
        if (($hit['confidence'] ?? 'NONE') === 'POSSIBLE') $near = $hit['row'];
    }
    $code = gen_partner_code(($q['office_id'] ?? '') !== '' ? (int) $q['office_id'] : null, $name); // the one numbering rule
    db()->prepare("INSERT INTO business_partners (code,legal_name,display_name,is_client,is_vendor,status,created_at) VALUES (?,?,?,1,0,'ACTIVE',?)")
        ->execute([$code, $name, $name, date('c')]);
    $pid = (int)db()->lastInsertId();
    //  The GSTIN and PAN the person gave as the quotation was won (owner, 21 Nov 2026).
    if (!empty($q['_cid']) && function_exists('custid_save')) custid_save($pid, $q['_cid']);
    if (function_exists('partner_audit_created'))
        partner_audit_created($pid, 'Created from an accepted quotation'
            . ($near ? '. It looks similar to ' . trim((string)($near['code'] ?? '')) . ' — '
                       . (string)($near['legal_name'] ?? '') . ', which was already on file'
                     : ''));
    // Bring the sales conversation with it rather than leaving a bare name.
    partner_carry_from_crm($pid, $name);
    return $pid;
}

// ---------------------------------------------------------------------------
//  Winning it puts the company on file
//
//  Up to acceptance a quotation may name a company that exists nowhere but in
//  that one box — which is right, because most of them never come to anything
//  and a master full of hopefuls is worse than useless. The moment it is won
//  that stops being true: somebody is going to raise an order against it, book
//  inspections against it and invoice it, and every one of those screens reads
//  the client master, not the quotation.
//
//  So acceptance registers the company whether or not anybody has the GSTIN
//  yet. Deliberately incomplete: the record exists, the quotation points at it,
//  the types of inspection and the contact come across, and the missing tax and
//  address details are filled in when they arrive. A record waiting to be
//  completed is a job somebody can finish; a name that was never written down
//  is a job nobody knows about.
// ---------------------------------------------------------------------------
// The deal a quotation belongs to — attached to it explicitly, or the deal that
// grew from the same lead. One place, so a quote's answer (sent, accepted, lost)
// can move its deal without every branch re-deriving the link.
function quote_linked_deal_id($q) {
    try {
        $qid = (int)$q['id']; $base = (int)(($q['parent_id'] ?? 0) ?: $qid);
        $oid = (int)(ops_val("SELECT opportunity_id FROM opportunity_quotes WHERE quotation_id IN (?,?) ORDER BY id DESC LIMIT 1", [$qid, $base]) ?: 0);
        if (!$oid && !empty($q['lead_id']))
            $oid = (int)(ops_val("SELECT id FROM opportunities WHERE lead_id=? ORDER BY id DESC LIMIT 1", [(int)$q['lead_id']]) ?: 0);
        return $oid;
    } catch (Throwable $e) { return 0; }
}

function quote_land_on_client($q) {
    $out = ['client_id' => 0, 'created' => false, 'chain' => 0, 'carry' => null, 'name' => ''];
    $had = (int)($q['client_id'] ?? 0);
    $name = trim((string)($q['client_name'] ?? ''));
    $out['name'] = $name;
    $cid = crm_register_client_for_quote($q);
    if (!$cid) return $out;                       // no name at all — nothing to register
    $out['client_id'] = (int)$cid;
    $out['created'] = !$had && !ops_val(
        "SELECT id FROM quotations WHERE client_id=? AND id<>?", [$cid, (int)$q['id']]);

    // Every revision of this quotation is the same conversation with the same
    // company, so the whole chain points at the record — otherwise R00 shows as
    // a loose name for ever and the registers double-count.
    $base = (int)(($q['parent_id'] ?? 0) ?: $q['id']);
    $st = db()->prepare("UPDATE quotations SET client_id=? WHERE (id=? OR id=? OR parent_id=?)
                          AND (client_id IS NULL OR client_id=0)");
    $st->execute([$cid, (int)$q['id'], $base, $base]);
    $out['chain'] = $st->rowCount();

    // The inquiry it grew out of, and any other loose row carrying the same name.
    if (!empty($q['inquiry_id']))
        db()->prepare("UPDATE crm_inquiries SET client_id=? WHERE id=? AND (client_id IS NULL OR client_id=0)")
            ->execute([$cid, (int)$q['inquiry_id']]);

    // Types of inspection and the person we have been talking to.
    $out['carry'] = partner_carry_from_crm($cid, $name);
    idems_log('partner', $cid, 'UPDATE', ['field' => 'from ' . Tl('quote'),
        'new' => (string)$q['quote_no'] . ' accepted']);
    return $out;
}

// What to tell the person who just marked it won — including the part they have
// to finish, because a master that is missing its tax details will refuse an
// inspection call later and that is much better said now than then.
function quote_landed_text($q, $res) {
    $head = Tl('quote') . ' marked accepted.';
    if (!$res['client_id'])
        return $head . ' No ' . Tl('client') . ' name was on it, so nothing could be put on file — '
             . 'add the name and mark it accepted again.';
    $link = '/partner?id=' . (int)$res['client_id'];
    $bits = [];
    $bits[] = $res['created']
        ? $res['name'] . ' has been created in the ' . Tl('client') . ' master'
        : $res['name'] . ' is now linked to the ' . Tl('client') . ' master';
    if (($res['chain'] ?? 0) > 1) $bits[] = 'all ' . (int)$res['chain'] . ' revisions with it';
    $c = $res['carry'] ?? null;
    if ($c && ($c['types'] ?? 0)) $bits[] = (int)$c['types'] . ' type(s) of inspection carried across';
    if ($c && ($c['contacts'] ?? 0)) $bits[] = (int)$c['contacts'] . ' contact(s) carried across';
    $msg = $head . ' ' . implode(', ', $bits) . '.';
    // The order tab can now offer this quotation, which is the whole point.
    $msg .= ' Its line items can now be pulled straight onto a purchase order from the '
          . Tl('client') . ' master.';
    $miss = function_exists('partner_missing_text') ? partner_missing_text($res['client_id'], 'client') : '';
    if ($miss !== '') $msg .= ' The record is deliberately incomplete — it still needs ' . $miss
                     . '. Complete it before the first ' . Tl('call') . ' is raised against it.';
    return $msg;
}

// Build + send the Operations packet: client, quote/contract no, contacts, service
// requirement, order lines (open vs line-item), advance/payment flags, TC proposal.
function crm_float_ops_packet($q) {
    $lines = crm_quote_lines($q['id']);
    $svc = $q['subject'] ?: '';
    if (!empty($q['inquiry_id'])) { $ir = ops_one("SELECT service_requirement FROM crm_inquiries WHERE id=?", [$q['inquiry_id']]); if ($ir && trim($ir['service_requirement'] ?? '') !== '') $svc = $ir['service_requirement']; }
    $b = "New confirmed order — please action.\n\n"
        . "Client: " . $q['client_name'] . "\n"
        . "Quotation: " . quote_label($q) . "\n"
        . "Contract: " . ($q['contract_number'] ?: '(pending)') . "\n"
        . "Contact: " . trim($q['contact_name'] . ' · ' . $q['contact_email'] . ' · ' . $q['contact_mobile'], ' ·') . "\n"
        . "Business Unit: " . (lk_options_or('sbu', OPS_SBUS)[$q['sbu']] ?? $q['sbu']) . "\n"
        . "Location: " . ($q['site_location'] ?: '—') . " (" . (lk_options_or('quote_location_type', QUOTE_LOCATION_TYPES)[$q['location_type']] ?? $q['location_type']) . ")\n"
        . "Value: " . cur_sym() . nf((float)$q['total_amount'], 2) . "\n"
        . ($q['advance_required'] ? "** ADVANCE REQUIRED before scheduling (" . rtrim(rtrim(nf((float)$q['advance_pct'], 2), '0'), '.') . "%) **\n" : "")
        . ($q['report_vs_payment'] ? "** Deliverable/report only against payment **\n" : "")
        . "\nService requirement:\n" . $svc . "\n\nOrder lines:\n";
    foreach ($lines as $i => $l) {
        $b .= ($i + 1) . ". [" . (lk_options_or('order_type', ORDER_TYPES)[$l['order_type']] ?? $l['order_type']) . "] " . $l['description']
            . " — " . rtrim(rtrim(nf((float)$l['qty'], 2), '0'), '.') . " " . (lk_options_or('charge_unit', CHARGE_UNITS)[$l['unit']] ?? $l['unit'])
            . " x " . cur_sym() . nf((float)$l['rate'], 2) . " = " . cur_sym() . nf((float)$l['amount'], 2) . "\n";
    }
    $att = [];
    $tpl = ops_one("SELECT * FROM crm_templates WHERE kind='QUOTE_DOC' AND active=1 ORDER BY is_default DESC, id DESC");
    if ($tpl && ($tpl['file_data'] ?? '') !== '') {
        [$bin, $err] = docx_fill(base64_decode($tpl['file_data']), quote_doc_map($q, $tpl), $lines);
        if (!$err && $bin) $att[] = ['name' => 'Quote-' . preg_replace('/[^A-Za-z0-9_.-]/', '', $q['quote_no']) . '.docx', 'data' => $bin, 'type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];
    }
    $to = implode(',', array_filter([coordinator_emails(), manager_emails()]));
    $subject = "Order confirmed: " . $q['client_name'] . " — " . quote_label($q) . ($q['contract_number'] ? " (" . $q['contract_number'] . ")" : "");
    return ops_mail($to, $subject, $b, '', 'ops_packet', $att);
}

// ---------------------------------------------------------------------------
//  Approvals (§9) — configurable matrix by amount band and/or Business Unit
// ---------------------------------------------------------------------------
function crm_approvals($qid) { return ops_all("SELECT * FROM quote_approvals WHERE quote_id=? ORDER BY level, id", [(int)$qid]); }

// ---- Configurable pre-order review checklist (Enquiry / Tender / Contract) ----
// A list of points reviewed before a quotation is approved — enquiry/tender/
// contract review, blocked-client and commercial checks. Entirely admin-configured
// and switchable on/off; off by default, so nothing changes until it is enabled.
function preorder_checklist_enabled() {
    return function_exists('setting_get') && (string)setting_get('preorder_checklist_on', '') === '1';
}
function preorder_checklist_require_all() {
    return function_exists('setting_get') && (string)setting_get('preorder_checklist_require', '') === '1';
}
function preorder_checklist_items() {
    $raw = function_exists('setting_get') ? (string)setting_get('preorder_checklist_items', '') : '';
    $out = [];
    foreach (preg_split('/\r?\n/', $raw) as $ln) { $ln = trim($ln); if ($ln !== '') $out[] = $ln; }
    return $out;
}
// A starter list, offered on the settings screen for the admin to edit/replace.
function preorder_checklist_default() {
    return implode("\n", [
        'Enquiry / tender reviewed — scope, standards and deliverables are clear',
        'Client is not on hold or blocked',
        'Commercials (rates, taxes, currency) checked and within delegation',
        'Payment terms, advance and validity agreed',
        'Executing office(s) and capability confirmed',
        'Any EMD / bank guarantee / security deposit noted',
        'Impartiality / conflict of interest considered',
    ]);
}
function preorder_item_key($item) { return 'c' . substr(md5(trim((string)$item)), 0, 10); }
//  DEF-04 (21 Nov 2026). A tick is keyed by its point's wording, so rewording a
//  point on the settings screen used to orphan every tick of it, on every
//  quotation, old ones included. Now a quotation whose checklist has been started
//  keeps the list of points it was ticked against ("_items", inside the same
//  quotations.preorder_checklist JSON — no new table or column). A changed list
//  applies going forward: to quotations whose checklist has not been started.
function preorder_checklist_state($q) {
    $j = json_decode((string)($q['preorder_checklist'] ?? ''), true);
    if (!is_array($j)) return [];
    unset($j['_items']);
    return $j;
}
function preorder_checklist_items_for($q) {
    $j = json_decode((string)($q['preorder_checklist'] ?? ''), true);
    if (is_array($j) && isset($j['_items']) && is_array($j['_items'])) {
        $out = [];
        foreach ($j['_items'] as $it) { $it = trim((string)$it); if ($it !== '') $out[] = $it; }
        if ($out) return $out;
    }
    return preorder_checklist_items();
}
//  Called by the settings screen just before the list changes: each quotation
//  that has ticks but no saved list was ticked against the list in force until
//  now, so that list is written beside its ticks. The ticks themselves, and who
//  ticked them when, are not touched.
function preorder_checklist_freeze_started(array $oldItems) {
    if (!$oldItems) return 0;
    $n = 0;
    foreach (ops_all("SELECT id, preorder_checklist FROM quotations WHERE preorder_checklist IS NOT NULL AND preorder_checklist <> '' AND preorder_checklist <> '[]'") ?: [] as $r) {
        $j = json_decode((string)$r['preorder_checklist'], true);
        if (!is_array($j) || isset($j['_items'])) continue;
        $j['_items'] = array_values($oldItems);
        db()->prepare("UPDATE quotations SET preorder_checklist=? WHERE id=?")->execute([json_encode($j), (int)$r['id']]);
        $n++;
    }
    return $n;
}
// D-10 (the owner, 20 Oct 2026: "Yes to both") — when every point is required,
// the checklist holds approval, sending and the customer's acceptance, unless
// someone who may approve has waived it with a reason. Returns '' when clear.
function crm_quote_checklist_problem($q) {
    if (!preorder_checklist_enabled() || !preorder_checklist_require_all()) return '';
    if (trim((string)($q['preorder_waiver'] ?? '')) !== '') return '';
    $pg = preorder_checklist_progress($q);
    if ($pg['complete']) return '';
    return 'The review checklist on this ' . Tl('quote') . ' is not complete (' . $pg['done'] . '/' . $pg['total']
         . ' ticked). Tick every point first — or someone who may approve can waive it, with a reason.';
}
// Who may waive it: someone who may approve this quotation — never its own
// preparer when the company asks for a second pair of eyes (D-06).
function crm_quote_checklist_can_waive($q) {
    if (is_master_of('quotes')) return true;
    if (!can('crm.quote.approve') && !crm_can_act_on_quote((int)$q['id'])) return false;
    return !(crm_quote_is_mine($q) && !crm_quote_self_approval_allowed());
}
// How many of the configured points are ticked on this quotation.
function preorder_checklist_progress($q) {
    $items = preorder_checklist_items_for($q); $state = preorder_checklist_state($q);
    $done = 0; foreach ($items as $it) if (!empty($state[preorder_item_key($it)])) $done++;
    return ['done' => $done, 'total' => count($items), 'complete' => $done >= count($items)];
}
// Build the approval steps for a quote from the active rules. A rule matches when
// its Business Unit matches (or it is "any Business Unit") and the quote's value
// BEFORE tax falls in its amount band (max 0 = no upper limit). If nothing
// matches, the company's own answer to "what about a value no rule covers?"
// decides: the highest level's approvers, or one generic step (any approver).
function crm_build_approvals($q) {
    $pdo = db();
    // A rejected chain is kept in the history, not erased: the next line records
    // who rejected it and why before its steps are replaced.
    $old = ops_all("SELECT level, status, acted_by, remarks FROM quote_approvals WHERE quote_id=? AND status='REJECTED'", [$q['id']]) ?: [];
    foreach ($old as $o)
        crm_log_change($q['id'], 'Earlier approval round: level ' . (int)$o['level'] . ' rejected by ' . ($o['acted_by'] ?: 'an approver')
            . ($o['remarks'] !== '' ? ' — ' . $o['remarks'] : ''));
    $pdo->prepare("DELETE FROM quote_approvals WHERE quote_id=?")->execute([$q['id']]);
    // The rules its before-tax value falls in (D-04), or the top level when the
    // company chose that for an uncovered value (D-03).
    $steps = crm_quote_rule_steps($q);
    if (!$steps) {
        $pdo->prepare("INSERT INTO quote_approvals (quote_id,level,approver_role,approver_user_id,status) VALUES (?,1,'',NULL,'PENDING')")->execute([$q['id']]);
        return 1;
    }
    $ownerId = crm_quote_owner_user_id($q);
    $ins = $pdo->prepare("INSERT INTO quote_approvals (quote_id,level,approver_role,approver_user_id,status,sbu,rule_id) VALUES (?,?,?,?,'PENDING',?,?)");
    foreach ($steps as $s) {
        $role = $s['approver_role'] ?? '';
        $uid  = ($s['approver_user_id'] ?? null) ?: null;
        // A "REPORTS_TO" rule routes to the sales owner's reporting manager N levels up
        // (rule level = how far up the chain). Resolves to a concrete user at build time.
        if ($role === 'REPORTS_TO') {
            $resolved = $ownerId && function_exists('reporting_manager_at') ? reporting_manager_at($ownerId, (int)$s['level']) : null;
            $role = ''; $uid = $resolved ?: null;   // unresolved → generic step (any approver)
        }
        $ins->execute([$q['id'], (int)$s['level'], $role, $uid, crm_rule_is_unit($s) ? (string)$s['sbu'] : '', (int)($s['id'] ?? 0)]);
    }
    return count($steps);
}
// ============================================================================
//  WHEN THE APPROVER OF A LEVEL CHANGES — owner, 12 Nov 2026: "Suppose first we
//  have approval of any level to X designation and due to organizational changes
//  that now goes to Y. X has three to four pending quotation when organizational
//  changes happened. So the pending quote must now show to Y not to the X
//  automatically. This shall be the case to every approval."
//
//  A step copies "who approves" when the quotation (or costing) is submitted.
//  When a level's approver is changed (another role, or another named person),
//  every step of that level still waiting — on quotations awaiting approval and
//  costings submitted — moves to the new approver, with a line in its history.
//  Steps already approved or rejected are history and are never touched. Steps
//  made before steps remembered their level are matched by level, approver and
//  business unit. Returns how many steps moved.
// ============================================================================
function crm_level_reroute_pending(array $old, array $new, $who = '') {
    $oRole = (string)($old['approver_role'] ?? ''); $oUid = (int)($old['approver_user_id'] ?? 0);
    $nRole = (string)($new['approver_role'] ?? ''); $nUid = (int)($new['approver_user_id'] ?? 0);
    if ($oRole === $nRole && $oUid === $nUid) return 0;
    $rid = (int)$old['id']; $lvl = (int)$old['level'];
    $oSbu = crm_rule_is_unit($old) ? (string)$old['sbu'] : '';
    $label = function ($role, $uid) {
        if ($uid > 0) { $u = ops_one("SELECT first_name, last_name, username FROM users WHERE id=?", [$uid]); return $u ? (trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? '')) ?: (string)$u['username']) : 'user #' . $uid; }
        if ($role === 'REPORTS_TO') return "the preparer's reporting manager";
        return $role !== '' ? (function_exists('role_name') ? role_name($role) : (ORG_ROLES[$role] ?? $role)) : 'anyone who may approve';
    };
    $from = $label($oRole, $oUid); $to = $label($nRole, $nUid);
    //  Old steps (no level remembered) are recognised by what was copied onto them;
    //  a "reporting manager" level was resolved to a person, so it cannot be.
    $legacy = $oRole !== 'REPORTS_TO';
    $resolve = function ($ownerId) use ($nRole, $nUid, $lvl) {
        if ($nRole === 'REPORTS_TO') {
            $r = ($ownerId && function_exists('reporting_manager_at')) ? reporting_manager_at((int)$ownerId, $lvl) : null;
            return ['', $r ?: null];
        }
        return [$nRole, $nUid ?: null];
    };
    $n = 0;
    //  Written so MySQL and SQLite agree (an empty approver is NULL or 0; a
    //  COALESCE compared with a bound value is not reliable on SQLite).
    $uidSql = $oUid > 0 ? "a.approver_user_id=?" : "(a.approver_user_id IS NULL OR a.approver_user_id=0)";
    $legSql = "(a.rule_id IS NULL OR a.rule_id=0) AND a.level=? AND COALESCE(a.approver_role,'')=? AND $uidSql";
    $legArgs = array_merge([$lvl, $oRole], $oUid > 0 ? [$oUid] : []);
    $rows = ops_all("SELECT a.id, a.quote_id FROM quote_approvals a JOIN quotations q ON q.id=a.quote_id
                      WHERE a.status='PENDING' AND q.is_current=1 AND q.status='PENDING_APPROVAL'
                        AND (a.rule_id=? OR (" . ($legacy ? $legSql . " AND COALESCE(a.sbu,'')=?" : "1=0") . "))",
                    $legacy ? array_merge([$rid], $legArgs, [$oSbu]) : [$rid]) ?: [];
    foreach ($rows as $a) {
        $q = crm_quote_get((int)$a['quote_id']);
        [$role, $uid] = $resolve($q ? crm_quote_owner_user_id($q) : null);
        db()->prepare("UPDATE quote_approvals SET approver_role=?, approver_user_id=?, rule_id=? WHERE id=?")->execute([$role, $uid, $rid, (int)$a['id']]);
        crm_log_change((int)$a['quote_id'], 'Level ' . $lvl . ' approval moved from ' . $from . ' to ' . $to . ' — the approval levels were changed' . ($who !== '' ? ' by ' . $who : ''));
        $n++;
    }
    try {
        $rows = ops_all("SELECT a.id, a.costing_id, c.created_by_user_id, c.code FROM project_costing_approvals a JOIN project_costings c ON c.id=a.costing_id
                          WHERE a.status='PENDING' AND c.status='SUBMITTED'
                            AND (a.rule_id=? OR (" . ($legacy ? $legSql : "1=0") . "))",
                        $legacy ? array_merge([$rid], $legArgs) : [$rid]) ?: [];
        foreach ($rows as $a) {
            [$role, $uid] = $resolve($a['created_by_user_id'] ?? null);
            db()->prepare("UPDATE project_costing_approvals SET approver_role=?, approver_user_id=?, rule_id=? WHERE id=?")->execute([$role, $uid, $rid, (int)$a['id']]);
            if (function_exists('act_log')) try { act_log('PROJECT_COSTING', (int)$a['costing_id'], 'SYSTEM', 'Level ' . $lvl . ' approval moved from ' . $from . ' to ' . $to . ' — the approval levels were changed' . ($who !== '' ? ' by ' . $who : '')); } catch (Throwable $e) {}
            $n++;
        }
    } catch (Throwable $e) {}
    return $n;
}

// The system-user id who owns a quote (for reporting-chain approvals): owner_id if
// set, else the user whose username or full name matches created_by. Matched in PHP
// so it works identically on MySQL and SQLite (no DB-specific string concat).
function crm_quote_owner_user_id($q) {
    if (!empty($q['owner_id'])) return (int)$q['owner_id'];
    $cb = trim((string)($q['created_by'] ?? ''));
    if ($cb === '') return null;
    $u = ops_one("SELECT id FROM users WHERE username=? LIMIT 1", [$cb]);
    if ($u) return (int)$u['id'];
    foreach (ops_all("SELECT id, first_name, last_name FROM users WHERE is_active=1") as $r) {
        if (strcasecmp(trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? '')), $cb) === 0) return (int)$r['id'];
    }
    return null;
}
// May the current user act on this approval step?
// ---- Who is it sitting with? (§xii) ----------------------------------------
// Turn an approval step into the actual people who can act on it, so the quote
// screen can say "waiting on <name>" instead of "pending".
// The people a step waits for, plus anyone currently covering for them (a live
// quotation delegation) — so the person who can act is the person who is told.
//  A cover person carries '_cover' => true, so the words can say "(cover: …)" (owner, 27 Nov 2026).
//  ONE PERSON, ONE LEVEL (owner, 27 Nov 2026, decision 1 "Yes"): on a waiting step, anyone who has
//  already signed another level of the same quotation is left out — as an approver and as a cover.
function crm_step_approvers($step) {
    $direct = crm_step_approvers_direct($step);
    if (function_exists('appr_delegates_of') && $direct) {
        $seen = []; foreach ($direct as $u) $seen[(int)$u['id']] = true;
        $q = !empty($step['quote_id']) ? crm_quote_get((int)$step['quote_id']) : null;
        $office = $q && !empty($q['office_id']) ? (int)$q['office_id'] : null;
        foreach ($direct as $u) {
            foreach (appr_delegates_of((int)$u['id'], 'QUOTE', $office) as $did) {
                if (isset($seen[(int)$did])) continue;
                $d = ops_one("SELECT id, username, first_name, last_name, email, role FROM users WHERE id=? AND is_active=1", [(int)$did]);
                if ($d) { $d['_cover'] = true; $direct[] = $d; $seen[(int)$did] = true; }
            }
        }
    }
    if (!empty($step['quote_id']) && strtoupper((string)($step['status'] ?? 'PENDING')) === 'PENDING') {
        $signed = crm_quote_signer_rows((int)$step['quote_id']);
        if ($signed) $direct = array_values(array_filter($direct, fn($u) => !crm_user_signed_other_level((int)$step['quote_id'], $u, (int)($step['level'] ?? 0), $signed)));
    }
    return $direct;
}
//  The signatures on a quotation so far (this round): level, name and — since 27 Nov 2026 — user id.
function crm_quote_signer_rows($qid) {
    try { return ops_all("SELECT level, acted_by, acted_by_id FROM quote_approvals WHERE quote_id=? AND status='APPROVED'", [(int)$qid]) ?: []; }
    catch (Throwable $e) { return []; }
}
//  The other level this person already signed on the quotation (0 = none). Matched by id; a signature
//  given before the id was kept is matched by the name it was signed under.
function crm_user_signed_other_level($qid, $u, $level, $signed = null) {
    if (!is_array($u) || empty($u['id']) || (int)$qid <= 0) return 0;
    $signed = $signed ?? crm_quote_signer_rows($qid);
    $uid = (int)$u['id']; $nm = user_name($u);
    foreach ($signed as $s) {
        if ((int)$s['level'] === (int)$level) continue;
        $hit = !empty($s['acted_by_id']) ? (int)$s['acted_by_id'] === $uid
                                         : (trim((string)($s['acted_by'] ?? '')) !== '' && (string)$s['acted_by'] === $nm);
        if ($hit) return (int)$s['level'];
    }
    return 0;
}
//  The level above a level of this quotation — the next level in its own chain, else the next level
//  in the rules. The one answer for escalation (D-11a) and for "one person, one level". null = none.
function crm_quote_level_above($qid, $lvl) {
    $up = ops_one("SELECT approver_role, approver_user_id FROM quote_approvals WHERE quote_id=? AND level>? ORDER BY level, id LIMIT 1", [(int)$qid, (int)$lvl])
       ?: ops_one("SELECT approver_role, approver_user_id FROM quote_approval_rules WHERE active=1 AND level>? AND approver_role<>'REPORTS_TO' ORDER BY level, id LIMIT 1", [(int)$lvl]);
    if (!$up || (empty($up['approver_user_id']) && trim((string)$up['approver_role']) === '')) return null;
    return $up;
}
//  ONE PERSON, ONE LEVEL — the fallback. A level that may sign now whose every approver (and cover)
//  has already signed another level of this quotation would wait forever. It is opened at once to one
//  more person through the escalation a level gets when it has waited too long (D-11a — the same
//  escalated_at / escalate_user_id on the step, the same "may act" path): the first of the people at
//  the level above (crm_quote_level_above, the escalation's own choice) and then the reporting line
//  of the level's own approvers, who has not signed this quotation and does not sign another level
//  still waiting on it — so nobody is pulled into signing two levels. With nobody like that, the
//  Master Admin (who may always sign) is the one left. Every opening is recorded in History.
function crm_quote_reroute_signed_levels($qid) {
    $qid = (int)$qid; $q = crm_quote_get($qid); if (!$q) return 0;
    $open = crm_quote_open_levels($qid); $n = 0; $done = [];
    $all = ops_all("SELECT * FROM quote_approvals WHERE quote_id=? ORDER BY level, id", [$qid]) ?: [];
    $signed = crm_quote_signer_rows($qid);
    foreach ($all as $st) {
        $lvl = (int)$st['level'];
        if ($st['status'] !== 'PENDING' || !in_array($lvl, $open, true) || isset($done[$lvl])) continue;
        if (trim((string)($st['escalated_at'] ?? '')) !== '') continue;            // already opened to someone
        $direct = crm_step_approvers_direct($st);
        if (crm_step_approvers($st) || !$direct) continue;                         // someone can sign, or nobody ever could
        $done[$lvl] = true; $n++;
        //  Who else is still to sign another level of it (they keep their own level).
        $busy = [];
        foreach ($all as $o) if ($o['status'] === 'PENDING' && (int)$o['level'] !== $lvl) foreach (crm_step_approvers_direct($o) as $u) $busy[(int)$u['id']] = true;
        //  Free = active, not signed, not signing another waiting level, and able to open quotations.
        $free = function ($u) use ($busy, $qid, $signed) {
            if (!is_array($u) || empty($u['id']) || isset($busy[(int)$u['id']]) || crm_user_signed_other_level($qid, $u, -1, $signed)) return false;
            $r = ops_one("SELECT role, COALESCE(is_active,1) act FROM users WHERE id=?", [(int)$u['id']]);
            if (!$r || (int)$r['act'] !== 1) return false;
            $perms = role_perms((string)$r['role']) ?: [];
            return in_array('mod.quotes.view', $perms, true) || in_array('crm.quote.approve', $perms, true);
        };
        $cands = [];
        $up = crm_quote_level_above($qid, $lvl);
        if ($up) foreach (crm_step_approvers_direct(['approver_role' => (string)$up['approver_role'], 'approver_user_id' => $up['approver_user_id'] ?? null, 'quote_id' => $qid, 'level' => $lvl]) as $u) $cands[] = $u;
        if (function_exists('reporting_chain')) foreach ($direct as $d) foreach (reporting_chain((int)$d['id']) as $m)
            if (!empty($m['user_id']) && ($mu = ops_one("SELECT id, username, first_name, last_name, email, role FROM users WHERE id=?", [(int)$m['user_id']]))) $cands[] = $mu;
        $pick = null; foreach ($cands as $c) if ($free($c)) { $pick = $c; break; }
        $why = 'Level ' . $lvl . ': everyone who signs it has already signed another level, and nobody signs two levels of one ' . Tl('quote');
        if ($pick) {
            db()->prepare("UPDATE quote_approvals SET escalated_at=?, escalate_role='', escalate_user_id=? WHERE quote_id=? AND level=? AND status='PENDING'")
                ->execute([date('c'), (int)$pick['id'], $qid, $lvl]);
            crm_log_change($qid, $why . ' — opened to ' . crm_person_label($pick) . '.');
            if (trim((string)($pick['email'] ?? '')) !== '')
                ops_mail($pick['email'], 'Approval needed: ' . quote_label($q),
                    "Hello,\n\n" . quote_label($q) . " ({$q['client_name']}) needs a signature at level $lvl. The people at that level have already signed another level, "
                    . "and nobody signs two levels of one quotation, so it is now open to you.\n\nOpen it in " . app_name() . " to approve or reject it with a comment.\n", '', 'QUOTE_APPROVAL');
        } else {
            crm_log_change($qid, $why . ' — nobody else is free to sign it, so the Master Admin signs it.');
        }
    }
    return $n;
}
//  "Test Director (Business Director) (cover: Test SBU Head)" — the people of a step, in words.
function crm_people_words(array $people, $max = 3) {
    $direct = array_values(array_filter($people, fn($u) => empty($u['_cover'])));
    $cover  = array_values(array_filter($people, fn($u) => !empty($u['_cover'])));
    if (!$direct) return implode(', ', array_map(fn($u) => user_name($u) . ' (covering)', array_slice($cover, 0, $max)));
    $names = array_map('crm_person_label', array_slice($direct, 0, $max));
    $more = count($direct) - count($names);
    return implode(', ', $names) . ($more > 0 ? " and $more other(s)" : '')
        . ($cover ? ' (cover: ' . implode(', ', array_map('user_name', array_slice($cover, 0, $max))) . ')' : '');
}
function crm_step_approvers_direct($step) {
    if (!empty($step['approver_user_id'])) {
        $u = ops_one("SELECT id, username, first_name, last_name, email, role FROM users WHERE id=?", [(int)$step['approver_user_id']]);
        return $u ? [$u] : [];
    }
    $q = !empty($step['quote_id']) ? crm_quote_get((int)$step['quote_id']) : null;
    //  A level for one business unit goes to the head of THAT unit, even on a
    //  quotation whose primary unit is another.
    if ($q && trim((string)($step['sbu'] ?? '')) !== '') $q['sbu'] = (string)$step['sbu'];
    if (($step['approver_role'] ?? '') !== '') {
        return crm_role_approvers_for([(string)$step['approver_role']], $q);
    }
    // A generic step is open to anyone who may approve quotes.
    $roles = [];
    foreach (ORG_ROLES as $rk => $rl) if (role_perms($rk) && in_array('crm.quote.approve', role_perms($rk), true)) $roles[] = $rk;
    return $roles ? crm_role_approvers_for($roles, $q) : [];
}

//  AN APPROVAL BY ROLE GOES TO THE PEOPLE OVER THAT QUOTATION.
//
//  A level addressed to "Branch Manager" or "SBU Head" used to mean every one
//  in the company: all of them were e-mailed, listed as "waiting on", and any of
//  them could sign. In a company of several branches and business units (the
//  owner's organisation chart, 20 Oct 2026: KAM → Branch Manager → SBU Head of
//  the unit → Business Director → MD) the step belongs to the branch manager
//  whose branches include the quotation's, and the head of ITS business unit.
//  Data scope (Add a person → Data scope) is what says who covers what.
//
//  If nobody in the role covers it — a branch with no manager set up yet — the
//  step falls back to everyone in the role rather than to nobody, so a
//  quotation is never stuck. Set up Sales warns about such gaps.
function crm_role_approvers_for(array $roles, $q) {
    if (!$roles) return [];
    if (function_exists('approver_role_keys')) { $ex = []; foreach ($roles as $r) foreach (approver_role_keys($r) as $k) $ex[$k] = true; $roles = array_keys($ex); }
    $ph = implode(',', array_fill(0, count($roles), '?'));
    $all = ops_all("SELECT id, username, first_name, last_name, email, role, is_superuser, home_office_id, scope_offices, scope_sbus, permissions
                    FROM users WHERE role IN ($ph) AND is_active=1 ORDER BY first_name, username", $roles) ?: [];
    if (!$q || !function_exists('user_scope_covers')) return $all;
    $office = !empty($q['office_id']) ? (int)$q['office_id'] : null; $sbu = (string)($q['sbu'] ?? '');
    $over = array_values(array_filter($all, fn($u) => user_scope_covers($u, $office, $sbu)));
    return $over ?: $all;
}
// May this person sign a step addressed to their role (or a generic step)?
// Only if they are among the people that step goes to (see above).
function crm_role_step_covers_me($step, $q) {
    if (!$q) return true;
    if (trim((string)($step['sbu'] ?? '')) !== '') $q['sbu'] = (string)$step['sbu'];   // a unit-only level: that unit's people
    $roles = ($step['approver_role'] ?? '') !== '' ? [(string)$step['approver_role']] : [];
    if (!$roles) foreach (ORG_ROLES as $rk => $rl) if (role_perms($rk) && in_array('crm.quote.approve', role_perms($rk), true)) $roles[] = $rk;
    $me = (int)(current_user()['id'] ?? 0);
    foreach (crm_role_approvers_for($roles, $q) as $u) if ((int)$u['id'] === $me) return true;
    // Someone who holds the approve right by a personal tick, outside the roles
    // above, may still sign a generic step — when the quotation is within their scope.
    return ($step['approver_role'] ?? '') === '' && function_exists('scope_allows') && scope_allows($q['office_id'] ?? null, $q['sbu'] ?? null);
}
// D-11a — escalation. A quotation whose current level has waited longer than the
// company allows (Sales setup: quote_approval_escalate_days, 0 = never) is opened
// to the level above: the next level in its own chain or, at the top of its
// chain, the next level in the rules. The original approver can still sign; the
// level above now can too, and is told. Nobody above → nothing changes.
// Returns how many quotations were escalated. Run nightly from cron.php.
function crm_escalate_quote_approvals($now = null) {
    $days = (int) setting_get('quote_approval_escalate_days', '0');
    if ($days <= 0) return 0;
    if (crm_approval_mode() === 'together') return 0;   // every level is already asked
    $now = $now ?? time(); $n = 0;
    $rows = ops_all("SELECT a.* FROM quote_approvals a JOIN quotations q ON q.id=a.quote_id
                     WHERE a.status='PENDING' AND COALESCE(a.escalated_at,'')='' AND q.is_current=1 AND q.status='PENDING_APPROVAL'
                     ORDER BY a.quote_id, a.id") ?: [];
    $done = [];
    foreach ($rows as $st) {
        $qid = (int)$st['quote_id']; $lvl = (int)$st['level'];
        if (!in_array($lvl, crm_quote_open_levels($qid), true)) continue;   // only the level it is waiting on now
        if (isset($done[$qid . ':' . $lvl])) continue;
        $q = crm_quote_get($qid); if (!$q) continue;
        // When this level started waiting: the last signature below it, else submission.
        $since = (string) ops_val("SELECT MAX(acted_at) FROM quote_approvals WHERE quote_id=? AND level<? AND status='APPROVED'", [$qid, $lvl]);
        if ($since === '') $since = (string)($q['submitted_at'] ?? '');
        if ($since === '' || strtotime($since) > $now - $days * 86400) continue;
        $up = crm_quote_level_above($qid, $lvl);
        if (!$up) continue;
        db()->prepare("UPDATE quote_approvals SET escalated_at=?, escalate_role=?, escalate_user_id=? WHERE quote_id=? AND level=? AND status='PENDING'")
            ->execute([date('c', $now), (string)$up['approver_role'], ($up['approver_user_id'] ?? null) ?: null, $qid, $lvl]);
        $who = crm_step_approvers(['approver_role' => (string)$up['approver_role'], 'approver_user_id' => $up['approver_user_id'] ?? null, 'quote_id' => $qid]);
        crm_log_change($qid, 'Waited more than ' . $days . ' day(s) at level ' . $lvl . ' — opened to the level above ('
            . ($who ? implode(', ', array_map('crm_person_label', array_slice($who, 0, 3))) : (ORG_ROLES[$up['approver_role']] ?? $up['approver_role'])) . ').');
        foreach ($who as $ap) {
            if (trim((string)($ap['email'] ?? '')) === '') continue;
            ops_mail($ap['email'], 'Waiting too long — approval needed: ' . quote_label($q),
                "Hello,\n\n" . quote_label($q) . " ({$q['client_name']}) has waited more than $days day(s) for approval at level $lvl.\n"
                . "It is now open to you as well. Open it in " . app_name() . " to approve or reject it with a comment.\n", '', 'QUOTE_APPROVAL');
        }
        $done[$qid . ':' . $lvl] = true; $n++;
    }
    return $n;
}
// Who may set up quotation delegations: the same people who manage the
// quotation approval rules (no new permission).
function crm_quote_delegation_can() {
    // Quotations are a Sales screen: a company without Sales has none to cover.
    if (function_exists('licence_module_live') && !licence_module_live('quotes')) return false;
    return is_master_of('quotes') || can('settings.manage') || can('crm.quote.approve');
}
function ops_quote_delegations($method) {
    ops_require(crm_quote_delegation_can(), 'Only someone who manages the quotation approval rules can set up who covers for an approver.');
    if (function_exists('appr_migrate')) appr_migrate();
    if ($method === 'POST') {
        $do = (string)($_POST['do'] ?? '');
        //  docs/02 19a: an approver (crm.quote.approve) sets cover for THEIR OWN
        //  approvals only; a master or settings.manage may set it for anyone.
        $mine = (int)(current_user()['id'] ?? 0);
        $forAnyone = is_master_of('quotes') || can('settings.manage');
        if ($do === 'save' && !$forAnyone && (int)($_POST['delegator_user_id'] ?? 0) !== $mine) {
            flash('You can name someone to cover only your own approvals. Ask an administrator to set cover for another approver.', 'error');
            redirect('/quote-delegations');
        }
        if ($do === 'revoke' && !$forAnyone) {
            $d = function_exists('appr_delegation') ? appr_delegation((int)($_POST['id'] ?? 0)) : null;
            if ($d && (int)($d['delegator_user_id'] ?? 0) !== $mine) {
                flash('Only the approver it covers, or an administrator, can end this cover.', 'error');
                redirect('/quote-delegations');
            }
        }
        if ($do === 'save') {
            [$ok, $msg] = appr_delegation_save(0, ['entity' => 'QUOTE'] + $_POST);
            flash($msg, $ok ? 'success' : 'error');
        } elseif ($do === 'revoke') {
            [$ok, $msg] = appr_delegation_revoke((int)($_POST['id'] ?? 0));
            flash($msg, $ok ? 'success' : 'error');
        }
        redirect('/quote-delegations');
    }
    view('ops/approval_delegations', ['salesLook' => true,
        'rows'       => array_values(array_filter(appr_delegations(false), fn($d) => strtoupper((string)$d['entity']) === 'QUOTE')),
        'people'     => ops_all("SELECT id, first_name, last_name, username FROM users WHERE COALESCE(is_active,1)=1 ORDER BY first_name, last_name, username"),
        'offices'    => function_exists('offices_list') ? offices_list() : [],
        'entities'   => ['QUOTE' => 'Quotations'],
        'onlyEntity' => 'QUOTE',
        'title'      => 'Who covers for a quotation approver',
        'onlyMe'     => (is_master_of('quotes') || can('settings.manage')) ? 0 : (int)(current_user()['id'] ?? 0),
    ]);
    return true;
}
function crm_person_label($u) {
    $nm = trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? '')) ?: ($u['username'] ?? '');
    $role = function_exists('role_name') && ($u['role'] ?? '') !== '' ? role_name($u['role']) : (ORG_ROLES[$u['role'] ?? ''] ?? ($u['role'] ?? ''));
    return $role !== '' ? "$nm ($role)" : $nm;
}
// Who one step is with, in words. Owner, 12 Nov 2026 — a level addressed to
// "Business Unit Head" read "any approver" when nobody held that role, which hid
// the real problem: nobody could sign it but an administrator.
function crm_step_who($step, $max = 3) {
    $people = crm_step_approvers($step);
    if ($people) return crm_people_words($people, $max);
    //  Everyone at this level already signed another level (one person, one level — 27 Nov 2026).
    if (!empty($step['quote_id']) && strtoupper((string)($step['status'] ?? 'PENDING')) === 'PENDING' && crm_step_approvers_direct($step)) {
        if (trim((string)($step['escalated_at'] ?? '')) !== '') {
            $up = crm_step_approvers(['approver_role' => (string)($step['escalate_role'] ?? ''), 'approver_user_id' => $step['escalate_user_id'] ?? null,
                                      'quote_id' => $step['quote_id'], 'level' => $step['level'] ?? 0, 'status' => 'PENDING']);
            if ($up) return crm_people_words($up, $max) . ' (the level above — its own approver already signed another level)';
        }
        return 'the Master Admin (its approver already signed another level — nobody signs two)';
    }
    $role = (string)($step['approver_role'] ?? '');
    if ($role !== '') return (function_exists('role_name') ? role_name($role) : (ORG_ROLES[$role] ?? $role)) . ' — nobody active holds this role yet (give it to someone under People)';
    if (!empty($step['approver_user_id'])) return 'a person who is no longer active — change this level in Set up Sales';
    return 'anyone who may approve quotations';
}
// The lowest still-pending level, and who it is with — as a readable phrase.
function crm_pending_with($qid) {
    //  Only the levels that may sign now; top management is named as signing last (14 Nov 2026).
    $open = crm_quote_open_levels($qid);
    $now = array_values(array_filter(ops_all("SELECT * FROM quote_approvals WHERE quote_id=? AND status='PENDING' ORDER BY level, id", [(int)$qid]) ?: [],
                                     fn($s) => in_array((int)$s['level'], $open, true)));
    if (!$now) return '';
    if (count($now) > 1) {
        $parts = [];
        foreach ($now as $s) $parts[] = 'level ' . (int)$s['level'] . ': ' . crm_step_who($s, 2);
        $txt = implode('; ', $parts) . ' (at the same time)';
    } else $txt = crm_step_who($now[0]);
    $all = ops_all("SELECT * FROM quote_approvals WHERE quote_id=? ORDER BY level, id", [(int)$qid]) ?: [];
    $lastL = appr_last_levels($all, 'crm_step_approvers_direct');
    $later = array_filter($all, fn($s) => $s['status'] === 'PENDING' && in_array((int)$s['level'], $lastL, true) && !in_array((int)$s['level'], $open, true));
    if ($later) $txt .= '; then, last, ' . implode('; ', array_unique(array_map(fn($s) => 'level ' . (int)$s['level'] . ': ' . crm_step_who($s, 2), $later)));
    return $txt;
}
function crm_pending_step($qid) {
    $open = crm_quote_open_levels($qid);
    foreach (ops_all("SELECT * FROM quote_approvals WHERE quote_id=? AND status='PENDING' ORDER BY level, id", [(int)$qid]) ?: [] as $s)
        if (in_array((int)$s['level'], $open, true)) return $s;
    return null;
}
// How many quotations are sitting on ME right now for approval — used by the
// dashboard "Your pending tasks" list. A quote counts when its CURRENT step (the
// lowest still-pending level) is one I may sign: named to me, addressed to my
// role, or a generic step and I hold the approve permission. Scope-respecting;
// returns 0 quietly if the tables are not present.
function crm_quotes_awaiting_me() {
    $u = function_exists('current_user') ? current_user() : null;
    if (!$u) return 0;
    $me   = (int)($u['id'] ?? 0);
    $role = function_exists('user_role') ? (string)user_role() : (string)($u['role'] ?? '');
    try { return count(crm_quote_ids_awaiting_me()); } catch (Throwable $e) { return 0; }
}
// The quotations whose CURRENT step (the lowest still-pending level) the signed-in
// person may sign now — by name, by role, as a delegate, or by escalation —
// within their branch scope. One answer for the home count and the list, so the
// two can never disagree (Sales audit SA-25), asked through the same
// crm_can_act_approval() that the approve button itself asks.
function crm_quote_ids_awaiting_me() {
    $ids = [];
    $rows = ops_all("SELECT a.*, q.office_id q_office, q.sbu q_sbu FROM quote_approvals a JOIN quotations q ON q.id=a.quote_id
                     WHERE a.status='PENDING' AND q.is_current=1 AND q.status='PENDING_APPROVAL'") ?: [];
    $openOf = [];   // the levels of each quotation that may sign now (top management last)
    foreach ($rows as $st) {
        if (isset($ids[(int)$st['quote_id']])) continue;
        $qk = (int)$st['quote_id'];
        if (!isset($openOf[$qk])) $openOf[$qk] = crm_quote_open_levels($qk);
        if (!in_array((int)$st['level'], $openOf[$qk], true)) continue;
        //  A unit-only level is checked against its own unit (owner, 12 Nov 2026).
        if (function_exists('scope_allows') && !is_master() && !scope_allows($st['q_office'] ?? null, trim((string)($st['sbu'] ?? '')) !== '' ? $st['sbu'] : ($st['q_sbu'] ?? null))) continue;
        if (crm_can_act_approval($st)) $ids[(int)$st['quote_id']] = true;
    }
    return array_keys($ids);
}
//  The approval step of this quotation that the signed-in person may sign NOW — the
//  same test crm_quote_ids_awaiting_me() applies (open level, scope, may act). Used by
//  the Approvals inbox to decide a quotation without opening it (Stage 4, item 12).
function crm_quote_my_open_step($qid) {
    $qid = (int)$qid; $open = crm_quote_open_levels($qid);
    foreach (ops_all("SELECT a.*, q.office_id q_office, q.sbu q_sbu FROM quote_approvals a JOIN quotations q ON q.id=a.quote_id
                      WHERE a.quote_id=? AND a.status='PENDING' AND q.is_current=1 AND q.status='PENDING_APPROVAL' ORDER BY a.level, a.id", [$qid]) ?: [] as $st) {
        if (!in_array((int)$st['level'], $open, true)) continue;
        if (function_exists('scope_allows') && !is_master() && !scope_allows($st['q_office'] ?? null, trim((string)($st['sbu'] ?? '')) !== '' ? $st['sbu'] : ($st['q_sbu'] ?? null))) continue;
        if (crm_can_act_approval($st)) return $st;
    }
    return null;
}
// Tell the sales owner what the approver decided.
function crm_notify_owner($q, $what, $remarks = '') {
    $uid = $q['owner_id'] ?? null;
    if (!$uid) return;
    $u = ops_one("SELECT email, first_name, username FROM users WHERE id=?", [(int)$uid]);
    if (!$u || trim((string)$u['email']) === '') return;
    $label = quote_label($q);
    $body = "Hello " . (trim($u['first_name'] ?? '') ?: $u['username']) . ",\n\n"
          . "$label ({$q['client_name']}) has been $what.\n"
          . ($remarks !== '' ? "\nComment: $remarks\n" : '')
          . "\n" . app_name();
    ops_mail($u["email"], "$label — $what", $body, "", "QUOTE_DECISION");
}

function crm_can_act_approval($step) {
    if (($step['status'] ?? '') !== 'PENDING') return false;
    if (is_master()) return true;
    // The company's own answer (Sales setup): when it says someone else must
    // always approve, the person who prepared the quotation cannot sign a step
    // on it, even one addressed to their role (owner's rule D-06).
    if (!crm_quote_self_approval_allowed() && ($sq = crm_quote_get((int)($step['quote_id'] ?? 0))) && crm_quote_is_mine($sq)) return false;
    $u = current_user();
    //  One person, one level (owner, 27 Nov 2026): who already signed another level of this quotation
    //  cannot sign this one — by name, by role, as a cover or by escalation. The Master Admin, who is
    //  the last resort, is not held by it (checked above).
    if (crm_user_signed_other_level((int)($step['quote_id'] ?? 0), $u, (int)($step['level'] ?? 0))) return false;
    // Being named on the step IS the authority to act on it: the approval matrix
    // routed this quote here on purpose, so a person addressed by name — or by
    // their role — may approve it even if their role does not carry the blanket
    // crm.quote.approve permission. (That is exactly the branch-manager case: the
    // step is routed to BRANCH_MANAGER, so the branch manager can sign it.)
    $me = (int)($u['id'] ?? 0);
    $sq = $sq ?? crm_quote_get((int)($step['quote_id'] ?? 0));
    if (crm_step_is_mine($step, $me, user_role(), can('crm.quote.approve'))
        && (!empty($step['approver_user_id']) || crm_role_step_covers_me($step, $sq))) return true;
    // D-11a — someone covering for an approver who is away (a live delegation
    // for quotations, or for everything), within the branch the delegation names.
    $sq = $sq ?? crm_quote_get((int)($step['quote_id'] ?? 0));
    $office = $sq && !empty($sq['office_id']) ? (int)$sq['office_id'] : null;
    if (function_exists('appr_delegators_for')) {
        foreach (appr_delegators_for($me, 'QUOTE', $office) as $dl) {
            $du = ops_one("SELECT id, role FROM users WHERE id=? AND is_active=1", [(int)$dl]);
            if (!$du) continue;
            $dRole = (string)$du['role'];
            $dCan = in_array('crm.quote.approve', role_perms($dRole) ?: [], true);
            if (crm_step_is_mine($step, (int)$du['id'], $dRole, $dCan)) return true;
        }
    }
    // D-11a — a step that waited too long is open to the level above as well.
    if (trim((string)($step['escalated_at'] ?? '')) !== '') {
        if (!empty($step['escalate_user_id'])) return (int)$step['escalate_user_id'] === $me;
        if (($step['escalate_role'] ?? '') !== '') return user_role() === $step['escalate_role']
            && crm_role_step_covers_me(['approver_role' => $step['escalate_role']], $sq);
    }
    return false;
}
// Is this step addressed to that person — by name, by their role, or as a
// generic step they may sign because they hold the approve right?
function crm_step_is_mine($step, $uid, $role, $holdsApprove) {
    if (!empty($step['approver_user_id'])) return (int)$step['approver_user_id'] === (int)$uid;
    if (($step['approver_role'] ?? '') !== '') return function_exists('user_holds_approver_role') ? user_holds_approver_role($role, $step['approver_role']) : (string)$role === (string)$step['approver_role'];
    return (bool)$holdsApprove;
}
// Can the current user act on any still-pending approval step of this quote? True
// for the routed approver — used so they can also tick the pre-order checklist
// that gates their own approval, even without a blanket quote permission.
function crm_can_act_on_quote($qid) {
    foreach (crm_approvals((int)$qid) as $st) if (crm_can_act_approval($st)) return true;
    return false;
}

// ---------------------------------------------------------------------------
//  E-mail: send the quote to the customer (§10) + follow-ups (§11)
// ---------------------------------------------------------------------------
// Fill {{token}}s in an e-mail subject/body from the quotation.
function crm_fill_email($text, $q) {
    $m = [
        'quote_no' => $q['quote_no'], 'quote_label' => quote_label($q), 'subject' => $q['subject'],
        'client_name' => $q['client_name'], 'contact_name' => $q['contact_name'],
        'total_amount' => cur_sym() . nf((float)$q['total_amount'], 2), 'validity_days' => $q['validity_days'],
        'sbu' => lk_options_or('sbu', OPS_SBUS)[$q['sbu']] ?? $q['sbu'], 'app_name' => app_name(),
    ];
    foreach ($m as $k => $v) $text = str_replace('{{' . $k . '}}', (string)$v, $text);
    return $text;
}
function crm_default_quote_email($q) {
    return "Dear " . ($q['contact_name'] ?: 'Sir/Madam') . ",\n\n"
        . "Please find attached our quotation " . quote_label($q) . " for " . ($q['subject'] ?: 'your requirement') . ".\n"
        . "Total value: " . cur_sym() . nf((float)$q['total_amount'], 2) . " (valid " . (int)$q['validity_days'] . " days).\n\n"
        . "We look forward to your confirmation.\n\nBest regards,\n" . app_name();
}
function crm_default_followup_email($q, $kind = '') {
    return "Dear " . ($q['contact_name'] ?: 'Sir/Madam') . ",\n\n"
        . "Gentle follow-up on our quotation " . quote_label($q) . " for " . ($q['subject'] ?: 'your requirement')
        . " (" . cur_sym() . nf((float)$q['total_amount'], 2) . ").\n"
        . "We would be glad to address any questions or revise as needed.\n\nBest regards,\n" . app_name();
}
// Subject + body for a quotation e-mail, from the template if one is set up.
// Shared by the automatic send and by the "open in my mailbox" draft, so the
// customer gets the same wording either way. When the person sends it
// themselves the sign-off is theirs, not the app's.
function crm_quote_message($q, $personal = true) {
    $et = ops_one("SELECT * FROM crm_templates WHERE kind='EMAIL_QUOTE' AND active=1 ORDER BY is_default DESC, id DESC");
    $subject = ($et && $et['subject']) ? crm_fill_email($et['subject'], $q)
                                       : (ucfirst(Tl('quote')) . ' ' . quote_label($q) . ' — ' . app_name());
    $body = ($et && $et['body']) ? crm_fill_email($et['body'], $q) : crm_default_quote_email($q);
    if ($personal) {
        $u = current_user();
        $nm = $u ? user_name($u) : '';
        if ($nm !== '') {
            // Sign off as the person actually sending it.
            $body = preg_replace('/Best regards,\s*\n' . preg_quote(app_name(), '/') . '\s*$/u',
                "Best regards,\n" . $nm . "\n" . app_name(), $body);
        }
    }
    return [$subject, $body];
}

// §xx — the signature stamped on a quote PDF. If the quote names a signatory,
// their signature stored in the system is used, so the PDF is signed by the
// person who actually authorised it. Otherwise the company signature applies.
function quote_signature($q = null) {
    if ($q && !empty($q['signatory_user_id'])) {
        $u = ops_one("SELECT first_name, last_name, username, role, signature FROM users WHERE id=?", [(int)$q['signatory_user_id']]);
        if ($u && trim((string)$u['signature']) !== '') {
            $raw = (string)$u['signature'];
            // stored as a data URL; take the payload
            if (strpos($raw, 'base64,') !== false) $raw = substr($raw, strpos($raw, 'base64,') + 7);
            $img = base64_decode($raw, true);
            if ($img !== false && $img !== '') {
                return [
                    'img'   => $img,
                    'name'  => trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? '')) ?: $u['username'],
                    'desig' => ORG_ROLES[$u['role'] ?? ''] ?? ($u['role'] ?? ''),
                ];
            }
        }
    }
    $img = setting_get('quote_sig_img', '');
    return ['img' => $img ? base64_decode($img) : '', 'name' => setting_get('quote_sig_name', ''), 'desig' => setting_get('quote_sig_desig', '')];
}
// Customisable letterhead for the client PDF (company logo / name / address / contact).
function quote_letterhead($officeId = null) {
    $logo = setting_get('quote_lh_logo', '');
    // GSTIN comes from the single "Your company" profile so it prints on every
    // document without being typed here as well — or, for a quotation of a branch
    // with its own GST registration, that branch's GSTIN (owner, 20 Nov 2026).
    $gstin = ($officeId && function_exists('books_our_gstin')) ? books_our_gstin($officeId) : setting_get('company_gstin', '');
    // The company brand colour for the header band / accents (hex, e.g. #1E40AF).
    $band = brand_color_rgb(setting_get('report_brand_color', ''));
    // Anything left blank here is taken from Admin → Company profile, so a
    // company that filled in only its profile still gets a full letterhead on
    // its PDFs (quotations, inspection reports, certificates).
    $id = function_exists('doc_identity') ? doc_identity() : ['name' => app_name(), 'address' => '', 'contact' => ''];
    return [
        'logo' => $logo ? base64_decode($logo) : '',
        'name' => setting_get('quote_lh_name', '') ?: ($id['name'] ?: app_name()),
        'address' => setting_get('quote_lh_address', '') ?: $id['address'],
        'contact' => setting_get('quote_lh_contact', '') ?: $id['contact'],
        'gstin' => $gstin ? ('GSTIN: ' . $gstin) : '',
        'footer' => setting_get('quote_lh_footer', ''),
        'band' => $band,   // [r,g,b] or null → renderer uses its default
    ];
}
// Parse a #RRGGBB (or RRGGBB) brand colour to [r,g,b], or null if blank/invalid.
function brand_color_rgb($hex) {
    $hex = trim((string)$hex);
    if (preg_match('/^#?([0-9a-fA-F]{6})$/', $hex, $m)) {
        return [hexdec(substr($m[1], 0, 2)), hexdec(substr($m[1], 2, 2)), hexdec(substr($m[1], 4, 2))];
    }
    return null;
}
// Generate the signed PDF and e-mail it to the customer. Returns [sentBool, message].
function crm_send_quote_email($q) {
    if (($q['contact_email'] ?? '') === '') return [false, 'no customer e-mail on the quotation (it was not e-mailed).'];
    $att = [];
    $tpl = ops_one("SELECT * FROM crm_templates WHERE kind='QUOTE_DOC' ORDER BY is_default DESC, id DESC");
    $pdf = quote_pdf_build($q, crm_quote_lines($q["id"]), $tpl ?: [], quote_signature($q), quote_letterhead($q['office_id'] ?? null));
    if ($pdf) $att[] = ['name' => 'Quote-' . preg_replace('/[^A-Za-z0-9_.-]/', '', $q['quote_no'] . ((int)($q['rev'] ?? 0) > 0 ? '-R' . (int)$q['rev'] : '')) . '.pdf', 'data' => $pdf, 'type' => 'application/pdf'];   // same name as the download (SALB-043)
    $et = ops_one("SELECT * FROM crm_templates WHERE kind='EMAIL_QUOTE' AND active=1 ORDER BY is_default DESC, id DESC");
    $subject = ($et && $et['subject']) ? crm_fill_email($et['subject'], $q) : ('Quotation ' . $q['quote_no'] . ' — ' . app_name());
    $body = ($et && $et['body']) ? crm_fill_email($et['body'], $q) : crm_default_quote_email($q);
    $ok = ops_mail($q['contact_email'], $subject, $body, '', 'quote_send', $att);
    return [(bool)$ok, $ok ? '' : 'e-mail could not be sent now (check Settings → SMTP) — it has been logged.'];
}
// Cron: send any due follow-ups whose quote is still awaiting a reply (§11).
function crm_run_followups($today = null) {
    $today = $today ?: date('Y-m-d'); $sent = 0; $pdo = db();
    $due = ops_all("SELECT f.id fid, f.kind, q.id qid, q.status qstatus, q.contact_email
        FROM quote_followups f JOIN quotations q ON q.id=f.quote_id
        WHERE f.status='PENDING' AND f.due_date<=?", [$today]);
    $et = ops_one("SELECT * FROM crm_templates WHERE kind='EMAIL_FOLLOWUP' AND active=1 ORDER BY is_default DESC, id DESC");
    foreach ($due as $f) {
        if ($f['qstatus'] !== 'SENT' || ($f['contact_email'] ?? '') === '') { $pdo->prepare("UPDATE quote_followups SET status='SKIPPED' WHERE id=?")->execute([$f['fid']]); continue; }
        $q = crm_quote_get($f['qid']);
        $subject = ($et && $et['subject']) ? crm_fill_email($et['subject'], $q) : ('Following up — quotation ' . $q['quote_no']);
        $body = ($et && $et['body']) ? crm_fill_email($et['body'], $q) : crm_default_followup_email($q, $f['kind']);
        ops_mail($q['contact_email'], $subject, $body, '', 'quote_followup');
        $pdo->prepare("UPDATE quote_followups SET status='SENT', sent_at=? WHERE id=?")->execute([date('c'), $f['fid']]);
        $sent++;
    }
    return $sent;
}

// ---------------------------------------------------------------------------
//  Handlers — approval-rule matrix admin
// ---------------------------------------------------------------------------
function ops_crm_approval_rules($route, $method) {
    ops_require(can('crm.quote.approve') || is_master(), 'You cannot manage approval rules.');
    $pdo = db();
    if ($route === 'quote-approval-rules') {
        $rows = ops_all("SELECT r.*, u.username, u.first_name, u.last_name FROM quote_approval_rules r LEFT JOIN users u ON u.id=r.approver_user_id ORDER BY r.level, r.id");
        view('ops/crm/approval_rule_list', ['rows' => $rows]); return;
    }
    // Set up Sales edits the levels in place, so a change made there returns
    // there. Only that one address is honoured — never a free-form redirect.
    $backKey = (string)($_GET['back'] ?? $_POST['back'] ?? '');
    $back = $backKey === 'sales-setup' ? '/sales-setup#levels' : ($backKey === 'sales-approvals' ? '/sales-approvals?tab=quote#levels' : '/quote-approval-rules');
    if ($route === 'quote-approval-rule-delete' && $method === 'POST') {
        $pdo->prepare("DELETE FROM quote_approval_rules WHERE id=?")->execute([(int)($_GET['id'] ?? 0)]);
        flash('Approval level removed.'); redirect($back);
    }
    if ($route === 'quote-approval-rule-new' || $route === 'quote-approval-rule-edit') {
        $r = null;
        if ($route === 'quote-approval-rule-edit') { $r = ops_one("SELECT * FROM quote_approval_rules WHERE id=?", [(int)($_GET['id'] ?? 0)]); if (!$r) { http_response_code(404); view('notfound'); return; } }
        if ($method === 'POST') {
            $b = $_POST;
            $mt = in_array($b['match_type'] ?? 'ANY', ['SBU', 'Business Unit'], true) && trim((string)($b['sbu'] ?? '')) !== '' ? 'SBU' : 'ANY';
            $min = (float)($b['min_amount'] ?? 0); $max = (float)($b['max_amount'] ?? 0); $lvl = max(1, (int)($b['level'] ?? 1));
            $role = (string)($b['approver_role'] ?? '');
            if ($role !== '' && $role !== 'REPORTS_TO' && !isset((function_exists('roles_all') ? roles_all() : ORG_ROLES)[$role])) $role = '';
            $uid = ($b['approver_user_id'] ?? '') !== '' ? (int)$b['approver_user_id'] : null;
            //  Refused, not stored: a band that ends where it starts covers nothing.
            $problem = $min < 0 || $max < 0 ? 'Values cannot be negative.'
                     : ($max > 0 && $max <= $min ? 'The "up to" value must be above the "from" value (or 0 for no upper limit).' : '');
            if ($problem === '') $problem = crm_approval_band_problem(['level' => $lvl, 'min_amount' => $min, 'max_amount' => $max,
                'match_type' => $mt, 'sbu' => $mt === 'SBU' ? (string)$b['sbu'] : '', 'active' => !empty($b['active']) ? 1 : 0], $r ? (int)$r['id'] : 0);
            if ($problem !== '') { flash($problem, 'error'); redirect($back === '/quote-approval-rules' ? '/' . $route . ($r ? '?id=' . (int)$r['id'] : '') : $back); }
            //  A name is what appears on a quotation waiting for this level; when
            //  none is typed (Set up Sales asks only for the facts) it is written
            //  from them, e.g. "Level 2 — Marketing Manager".
            $name = trim((string)($b['name'] ?? ''));
            if ($name === '') {
                $pu = $uid ? ops_one("SELECT first_name, last_name, username FROM users WHERE id=?", [$uid]) : null;
                $who = $pu ? (trim(($pu['first_name'] ?? '') . ' ' . ($pu['last_name'] ?? '')) ?: (string)$pu['username'])
                     : ($role === 'REPORTS_TO' ? 'Reporting manager' : ($role !== '' ? (function_exists('role_name') ? role_name($role) : ORG_ROLES[$role]) : 'Any approver'));
                $name = 'Level ' . $lvl . ' — ' . $who;
            }
            $vals = [$name, $mt, $mt === 'SBU' ? (string)$b['sbu'] : '', $min, $max,
                $lvl, $role, $uid, !empty($b['active']) ? 1 : 0];
            if ($r) {
                $pdo->prepare("UPDATE quote_approval_rules SET name=?,match_type=?,sbu=?,min_amount=?,max_amount=?,level=?,approver_role=?,approver_user_id=?,active=? WHERE id=?")
                    ->execute(array_merge($vals, [$r['id']]));
                //  Owner, 12 Nov 2026 — what is already waiting follows the new approver.
                $moved = crm_level_reroute_pending($r, ['approver_role' => $role, 'approver_user_id' => $uid], user_name(current_user()));
                flash('Approval rule saved.' . ($moved ? ' ' . $moved . ' approval' . ($moved === 1 ? '' : 's') . ' already waiting at this level now go' . ($moved === 1 ? 'es' : '') . ' to the new approver.' : ''));
            } else {
                $pdo->prepare("INSERT INTO quote_approval_rules (name,match_type,sbu,min_amount,max_amount,level,approver_role,approver_user_id,active,created_at) VALUES (?,?,?,?,?,?,?,?,?,?)")
                    ->execute(array_merge($vals, [date('c')]));
                flash('Approval rule added.');
            }
            redirect($back);
        }
        view('ops/crm/approval_rule_form', ['r' => $r, 'sbuOpts' => lk_options_or('sbu', OPS_SBUS), 'roles' => function_exists('roles_all') ? roles_all() : ORG_ROLES,
            'users' => ops_all("SELECT id, first_name, last_name, username FROM users WHERE is_active=1 ORDER BY first_name, username")]); return;
    }
}

// ---------------------------------------------------------------------------
//  .docx template engine (no external library — ZipArchive + token replace)
// ---------------------------------------------------------------------------
// Escape a value for inclusion inside a <w:t> text node; newlines → spaces so
// the resulting XML stays valid.
function docx_escape($s) {
    $s = str_replace(["\r\n", "\r", "\n"], ' ', (string)$s);
    return htmlspecialchars($s, ENT_QUOTES | ENT_XML1, 'UTF-8');
}
// Word often splits a typed token across several <w:r>/<w:t> runs. Rejoin the two
// braces of {{ and }} when tags sit between them, then strip any tags INSIDE a
// token so its name is contiguous and can be matched.
function docx_repair_tokens($xml) {
    $xml = preg_replace('/\{(?:<[^>]+>)+\{/u', '{{', $xml);
    $xml = preg_replace('/\}(?:<[^>]+>)+\}/u', '}}', $xml);
    $xml = preg_replace_callback('/\{\{(.*?)\}\}/us', function ($m) { return '{{' . preg_replace('/<[^>]+>/u', '', $m[1]) . '}}'; }, $xml);
    return $xml;
}
// Per-line token map for a repeated table row.
function docx_line_map($l, $i) {
    return [
        'l_no' => $i, 'l_sbu' => lk_options_or('sbu', OPS_SBUS)[$l['sbu']] ?? $l['sbu'],
        'l_service' => lk_options_or('inspection_type', INSPECTION_TYPES)[$l['service_type']] ?? $l['service_type'],
        'l_subtypes' => $l['subtypes'], 'l_desc' => $l['description'], 'l_location' => $l['location'],
        'l_order' => lk_options_or('order_type', ORDER_TYPES)[$l['order_type']] ?? $l['order_type'],
        'l_qty' => rtrim(rtrim(nf((float)$l['qty'], 2), '0'), '.'),
        'l_unit' => lk_options_or('charge_unit', CHARGE_UNITS)[$l['unit']] ?? $l['unit'],
        'l_rate' => nf((float)$l['rate'], 2), 'l_amount' => nf((float)$l['amount'], 2),
    ];
}
// If a table row contains {{l_desc}}, clone that row once per line item.
function docx_expand_line_rows($xml, $lines) {
    if (!preg_match('/(<w:tr\b(?:(?!<w:tr\b).)*?\{\{l_desc\}\}.*?<\/w:tr>)/us', $xml, $mm)) return $xml;
    $rowTpl = $mm[1]; $out = '';
    $i = 0;
    foreach ($lines as $l) {
        $i++; $row = $rowTpl;
        foreach (docx_line_map($l, $i) as $k => $v) $row = str_replace('{{' . $k . '}}', docx_escape($v), $row);
        $out .= $row;
    }
    if ($out === '') $out = preg_replace('/\{\{l_[a-z_]+\}\}/u', '', $rowTpl);   // no lines → blank the row
    return str_replace($rowTpl, $out, $xml);
}
function docx_replace($xml, $map) {
    foreach ($map as $k => $v) $xml = str_replace('{{' . $k . '}}', docx_escape($v), $xml);
    return $xml;
}
// Fill a .docx (binary) with $map + repeated line rows. Returns [binary, error].
function docx_fill($binary, $map, $lines) {
    if (!class_exists('ZipArchive')) return [null, 'The "zip" PHP extension is not enabled on this server.'];
    $tmp = tempnam(sys_get_temp_dir(), 'qz');
    if ($tmp === false || file_put_contents($tmp, $binary) === false) return [null, 'Could not write a temporary file.'];
    $zip = new ZipArchive();
    if ($zip->open($tmp) !== true) { @unlink($tmp); return [null, 'The template is not a valid .docx file.']; }
    $parts = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $n = $zip->getNameIndex($i);
        if (preg_match('#^word/(document|header\d+|footer\d+)\.xml$#', $n)) $parts[$n] = $zip->getFromName($n);
    }
    foreach ($parts as $n => $xml) {
        $xml = docx_repair_tokens($xml);
        if (strpos($n, 'document.xml') !== false) $xml = docx_expand_line_rows($xml, $lines);
        $xml = docx_replace($xml, $map);
        $zip->deleteName($n); $zip->addFromString($n, $xml);
    }
    $zip->close();
    $out = file_get_contents($tmp); @unlink($tmp);
    return [$out, null];
}
// Header token map from a quotation + the template's control numbers.
// ---------------------------------------------------------------------------
//  THE SYSTEM'S OWN WORD FORMAT (owner, 27 Nov 2026: "There must be a system own template for
//  quotation … However if client required their own format they can use it.")
//  A built-in editable .docx of the quotation — the same content, in the same order, as the
//  client PDF (quote_pdf_build, lib/pdf.php): letterhead, title, number / date / validity, the
//  client and its billing address, the lines, totals, milestones, terms and the signature block,
//  under the same draft / SUPERSEDED rules. Used when the company has no Word format of its own;
//  an uploaded format still wins when it is the company's choice. Built with ZipArchive, as the
//  inspection-report Word copy is (report_docx_build, lib/idems.php) — no outside library.
// ---------------------------------------------------------------------------
function quote_docx_system_build($q, $lines, $tpl = [], $sig = [], $lh = []) {
    if (!class_exists('ZipArchive')) return [null, 'The "zip" PHP extension is not enabled on this server.'];
    $esc = fn($s) => docx_escape($s);
    $cleared = !function_exists('crm_quote_doc_cleared') || crm_quote_doc_cleared($q);
    $mark = (function_exists('crm_quote_superseded') && crm_quote_superseded($q)) ? crm_quote_superseded_mark($q) : (!$cleared ? QUOTE_DRAFT_MARK : '');
    $band = !empty($lh['band']) && is_array($lh['band']) ? $lh['band'] : [30, 64, 175];
    $BRAND = sprintf('%02X%02X%02X', (int)$band[0], (int)$band[1], (int)$band[2]);
    $coName = (($lh['name'] ?? '') ?: app_name());
    $cur = $q['currency'] ?: 'INR';
    $num = fn($v) => nf((float)$v, 2);
    $pct = fn($v) => rtrim(rtrim(nf((float)$v, 2), '0'), '.');

    // ---- building blocks --------------------------------------------------
    $run = function ($t, $o = []) use ($esc) {
        $rp = (!empty($o['b']) ? '<w:b/>' : '') . (!empty($o['i']) ? '<w:i/>' : '')
            . (!empty($o['color']) ? '<w:color w:val="' . $o['color'] . '"/>' : '')
            . '<w:sz w:val="' . (int)($o['sz'] ?? 19) . '"/>';
        return '<w:r><w:rPr>' . $rp . '</w:rPr><w:t xml:space="preserve">' . $esc($t) . '</w:t></w:r>';
    };
    $para = function ($runs, $o = []) {
        $pp = '<w:spacing w:before="' . (int)($o['before'] ?? 0) . '" w:after="' . (int)($o['after'] ?? 60) . '"/>'
            . (!empty($o['jc']) ? '<w:jc w:val="' . $o['jc'] . '"/>' : '')
            . (!empty($o['rule']) ? '<w:pBdr><w:bottom w:val="single" w:sz="6" w:space="1" w:color="CCCCCC"/></w:pBdr>' : '');
        return '<w:p><w:pPr>' . $pp . '</w:pPr>' . (is_array($runs) ? implode('', $runs) : $runs) . '</w:p>';
    };
    $media = []; $imgSeq = 0;
    $image = function ($bin, $maxWpt, $maxHpt) use (&$media, &$imgSeq) {
        if (!is_string($bin) || $bin === '') return '';
        $info = @getimagesizefromstring($bin);
        if (!$info || empty($info[0]) || empty($info[1])) return '';
        $ext = ($info[2] ?? 0) === IMAGETYPE_PNG ? 'png' : (($info[2] ?? 0) === IMAGETYPE_JPEG ? 'jpeg' : '');
        if ($ext === '') return '';
        $w = $maxWpt; $h = $w * $info[1] / max(1, $info[0]);
        if ($h > $maxHpt) { $h = $maxHpt; $w = $h * $info[0] / max(1, $info[1]); }
        $imgSeq++; $rid = 'rIdImg' . $imgSeq; $media[] = ['rid' => $rid, 'file' => 'image' . $imgSeq . '.' . $ext, 'bin' => $bin, 'ext' => $ext];
        $cx = (int)round($w * 12700); $cy = (int)round($h * 12700);
        return '<w:r><w:drawing><wp:inline distT="0" distB="0" distL="0" distR="0"><wp:extent cx="' . $cx . '" cy="' . $cy . '"/>'
            . '<wp:docPr id="' . $imgSeq . '" name="Picture ' . $imgSeq . '"/>'
            . '<a:graphic xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture">'
            . '<pic:pic xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:nvPicPr><pic:cNvPr id="' . $imgSeq . '" name="image' . $imgSeq . '"/><pic:cNvPicPr/></pic:nvPicPr>'
            . '<pic:blipFill><a:blip r:embed="' . $rid . '"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill>'
            . '<pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="' . $cx . '" cy="' . $cy . '"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr></pic:pic>'
            . '</a:graphicData></a:graphic></wp:inline></w:drawing></w:r>';
    };
    $cell = function ($content, $wTw, $o = []) use ($run, $para) {
        $tc = '<w:tcW w:w="' . (int)$wTw . '" w:type="dxa"/>' . (!empty($o['fill']) ? '<w:shd w:val="clear" w:color="auto" w:fill="' . $o['fill'] . '"/>' : '');
        return '<w:tc><w:tcPr>' . $tc . '</w:tcPr>' . $para($run((string)$content, $o), ['after' => 0, 'jc' => $o['jc'] ?? '']) . '</w:tc>';
    };

    $body = '';
    // ---- the draft / earlier-revision mark (the PDF prints it across every page) ----
    if ($mark !== '') $body .= $para($run($mark, ['b' => true, 'sz' => 28, 'color' => 'AA2828']), ['jc' => 'center', 'after' => 120]);
    // ---- letterhead ----
    $logo = !empty($lh['logo']) ? $image($lh['logo'], 70, 40) : '';
    if ($logo !== '') $body .= $para($logo, ['after' => 40]);
    $body .= $para($run($coName, ['b' => true, 'sz' => 32, 'color' => $BRAND]), ['after' => 20]);
    foreach (preg_split('/\r?\n/', (string)($lh['address'] ?? '')) as $al) { $al = trim($al); if ($al !== '') $body .= $para($run($al, ['sz' => 17, 'color' => '5A5A5A']), ['after' => 0]); }
    if (!empty($lh['contact'])) $body .= $para($run((string)$lh['contact'], ['sz' => 17, 'color' => '5A5A5A']), ['after' => 0]);
    if (!empty($lh['gstin'])) $body .= $para($run((string)$lh['gstin'], ['sz' => 17, 'color' => '5A5A5A']), ['after' => 0]);
    $docIds = array_filter([($tpl['document_number'] ?? '') !== '' ? 'Doc: ' . $tpl['document_number'] : '',
                            ($tpl['format_number'] ?? '') !== '' ? 'Format: ' . $tpl['format_number'] : '', (string)($tpl['doc_revision'] ?? '')]);
    if ($docIds) $body .= $para($run(implode('   ·   ', $docIds), ['sz' => 16, 'color' => '6E6E6E']), ['jc' => 'right', 'after' => 0]);
    $body .= $para('', ['rule' => true, 'after' => 160]);
    // ---- title + meta ----
    $body .= $para($run(function_exists('quote_print_title') ? mb_strtoupper(quote_print_title()) : 'QUOTATION', ['b' => true, 'sz' => 28]), ['after' => 60]);
    $body .= $para($run(quote_label($q) . '     Date: ' . date('d M Y', strtotime($q['created_at'] ?: 'now')) . '     Validity: ' . (int)$q['validity_days'] . ' days', ['sz' => 18, 'color' => '5A5A5A']), ['after' => 160]);
    // ---- customer block ----
    $body .= $para($run('To,', ['b' => true, 'sz' => 20]), ['after' => 20]);
    $body .= $para($run($q['client_name'] ?: '—', ['b' => true, 'sz' => 22]), ['after' => 20]);
    if (!empty($q['client_id']) && function_exists('custid_location')) {
        $loc = custid_location((int)$q['client_id'], (int)($q['billing_address_id'] ?? 0));
        if ($loc && (trim((string)$loc['address']) !== '' || (string)$loc['gstin'] !== ''))
            $body .= $para($run('Billing address: ' . trim(($loc['label'] !== 'Main' ? $loc['label'] . ' — ' : '') . (string)$loc['address'])
                . ((string)$loc['gstin'] !== '' ? '   ·   GSTIN ' . $loc['gstin'] : ''), ['sz' => 18, 'color' => '505050']), ['after' => 20]);
    }
    if ($q['contact_name'] || $q['contact_email'] || $q['contact_mobile'])
        $body .= $para($run('Kind attn: ' . trim(($q['contact_name'] ?: '') . '   ' . ($q['contact_email'] ?: '') . '   ' . ($q['contact_mobile'] ?: '')), ['sz' => 18, 'color' => '505050']), ['after' => 20]);
    if ($q['site_location']) $body .= $para($run('Location: ' . $q['site_location'] . ' (' . (lk_options_or('quote_location_type', QUOTE_LOCATION_TYPES)[$q['location_type']] ?? $q['location_type']) . ')', ['sz' => 18, 'color' => '505050']), ['after' => 20]);
    if ($q['subject']) $body .= $para($run('Subject: ' . $q['subject'], ['b' => true, 'sz' => 20]), ['before' => 100, 'after' => 120]);
    // ---- line-item table (Sr | Description | Qty | Unit | Rate | Amount — the PDF's columns) ----
    $W = [500, 4300, 900, 1100, 1300, 1538];
    $hdr = ['fill' => $BRAND, 'color' => 'FFFFFF', 'b' => true, 'sz' => 18];
    $tbl = '<w:tbl><w:tblPr><w:tblW w:w="9638" w:type="dxa"/><w:tblBorders>'
         . '<w:top w:val="single" w:sz="4" w:color="DDDDDD"/><w:bottom w:val="single" w:sz="4" w:color="DDDDDD"/>'
         . '<w:insideH w:val="single" w:sz="4" w:color="E1E1E1"/></w:tblBorders><w:tblCellMar><w:left w:w="70" w:type="dxa"/><w:right w:w="70" w:type="dxa"/></w:tblCellMar></w:tblPr>'
         . '<w:tblGrid>' . implode('', array_map(fn($w) => '<w:gridCol w:w="' . $w . '"/>', $W)) . '</w:tblGrid>'
         . '<w:tr><w:trPr><w:tblHeader/></w:trPr>' . $cell('Sr', $W[0], $hdr) . $cell('Description', $W[1], $hdr) . $cell('Qty', $W[2], $hdr + ['jc' => 'right'])
         . $cell('Unit', $W[3], $hdr) . $cell('Rate', $W[4], $hdr + ['jc' => 'right']) . $cell('Amount', $W[5], $hdr + ['jc' => 'right']) . '</w:tr>';
    $sr = 0;
    foreach ($lines as $l) {
        $sr++;
        $desc = trim(($l['description'] ?: (lk_options_or('inspection_type', INSPECTION_TYPES)[$l['service_type']] ?? $l['service_type'])) . (($l['order_type'] ?? '') === 'OPEN' ? '  [ARC / open order]' : ''));
        $tbl .= '<w:tr>' . $cell((string)$sr, $W[0]) . $cell($desc, $W[1]) . $cell($pct($l['qty']), $W[2], ['jc' => 'right'])
              . $cell(lk_options_or('charge_unit', CHARGE_UNITS)[$l['unit']] ?? $l['unit'], $W[3]) . $cell($num($l['rate']), $W[4], ['jc' => 'right'])
              . $cell($num($l['amount']), $W[5], ['jc' => 'right']) . '</w:tr>';
    }
    $tbl .= '</w:tbl>';
    $body .= $tbl;
    // ---- totals ----
    $tot = function ($lbl, $val, $b = false) use ($run, $para) { return $para([$run($lbl . '   ', ['b' => $b, 'sz' => $b ? 20 : 18]), $run($val, ['b' => $b, 'sz' => $b ? 20 : 18])], ['jc' => 'right', 'after' => 20]); };
    $body .= $para('', ['after' => 60]);
    $body .= $tot('Subtotal', $num($q['subtotal']));
    $body .= $tot('GST (' . $pct($q['gst_pct']) . '%)', $num($q['gst_amount']));
    $body .= $tot('Total (' . $cur . ')', $num($q['total_amount']), true);
    $body .= $para($run('Amount in words: ' . amount_in_words_inr((float)$q['total_amount']), ['sz' => 18, 'color' => '464646']), ['before' => 60, 'after' => 120]);
    // ---- billing by milestones ----
    $msLines = function_exists('ms_pdf_lines') ? ms_pdf_lines($q) : [];
    if ($msLines) {
        $body .= $para($run('Payment milestones', ['b' => true, 'sz' => 20]), ['rule' => false, 'before' => 80, 'after' => 40]);
        foreach ($msLines as $t) $body .= $para($run((string)$t, ['sz' => 18, 'color' => '464646']), ['after' => 20]);
    }
    // ---- terms ----
    $body .= $para($run('Terms & Conditions', ['b' => true, 'sz' => 20]), ['before' => 120, 'after' => 40]);
    $terms = [];
    if ($q['payment_terms']) $terms[] = 'Payment: ' . $q['payment_terms'] . '.';
    if ((float)$q['advance_pct'] > 0 || $q['advance_required']) $terms[] = 'Advance: ' . $pct($q['advance_pct']) . '%' . ($q['advance_required'] ? ' (to be received before scheduling).' : '.');
    if ($q['report_vs_payment']) $terms[] = 'Deliverables / reports are released against payment.';
    $terms[] = 'Validity: ' . (int)$q['validity_days'] . ' days from the date of this quotation.';
    $terms[] = 'Taxes as applicable. Prices in ' . $cur . '.';
    foreach ($terms as $i => $t) $body .= $para($run(($i + 1) . '. ' . $t, ['sz' => 18, 'color' => '464646']), ['after' => 20]);
    $free = trim((string)($q['terms_conditions'] ?? ''));
    if ($free !== '') {
        $body .= $para('', ['after' => 40]);
        foreach (preg_split('/\r\n|\r|\n/', $free) as $tl) $body .= $para(rtrim($tl) === '' ? '' : $run(rtrim($tl), ['sz' => 18, 'color' => '464646']), ['after' => 20]);
    }
    // ---- signature (a draft is never signed — the same rule as the PDF) ----
    $body .= $para($run('For ' . $coName, ['b' => true, 'sz' => 20]), ['before' => 360, 'after' => 60]);
    if (!$cleared) $body .= $para($run('Unsigned draft', ['b' => true, 'sz' => 22, 'color' => 'AA2828']), ['after' => 60]);
    elseif (!empty($sig['img']) && ($si = $image($sig['img'], 120, 55)) !== '') $body .= $para($si, ['after' => 40]);
    else $body .= $para('', ['after' => 400]);
    $body .= $para($run('______________________________', ['sz' => 18, 'color' => '787878']), ['after' => 20]);
    if (!empty($sig['name'])) $body .= $para($run((string)$sig['name'], ['b' => true, 'sz' => 18]), ['after' => 0]);
    if (!empty($sig['desig'])) $body .= $para($run((string)$sig['desig'], ['sz' => 16, 'color' => '5A5A5A']), ['after' => 0]);
    $body .= $para($run('Authorised Signatory', ['sz' => 16, 'color' => '5A5A5A']), ['after' => 0]);

    // ---- header / footer ----
    $ns = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"';
    $headerXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:hdr ' . $ns . '>'
        . $para([$run($coName, ['b' => true, 'sz' => 16, 'color' => $BRAND]), $run('   ' . quote_label($q) . ($mark !== '' ? '   ·   ' . $mark : ''), ['sz' => 15, 'color' => $mark !== '' ? 'AA2828' : '7D7D7D'])], ['after' => 0])
        . '</w:hdr>';
    $footerXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:ftr ' . $ns . '>'
        . $para($run((string)($lh['footer'] ?? ''), ['sz' => 15, 'color' => '787878']), ['after' => 0, 'jc' => 'center']) . '</w:ftr>';
    $documentXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<w:document ' . $ns . ' xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture">'
        . '<w:body>' . $body
        . '<w:sectPr><w:headerReference w:type="default" r:id="rIdHdr1"/><w:footerReference w:type="default" r:id="rIdFtr1"/>'
        . '<w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="1134" w:right="1134" w:bottom="1134" w:left="1134" w:header="708" w:footer="708" w:gutter="0"/></w:sectPr>'
        . '</w:body></w:document>';
    $types = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
        . '<Default Extension="jpeg" ContentType="image/jpeg"/><Default Extension="png" ContentType="image/png"/>'
        . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
        . '<Override PartName="/word/header1.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.header+xml"/>'
        . '<Override PartName="/word/footer1.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.footer+xml"/></Types>';
    $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>';
    $docRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rIdHdr1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/header" Target="header1.xml"/>'
        . '<Relationship Id="rIdFtr1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/footer" Target="footer1.xml"/>';
    foreach ($media as $m) $docRels .= '<Relationship Id="' . $m['rid'] . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/' . $m['file'] . '"/>';
    $docRels .= '</Relationships>';
    $tmp = tempnam(sys_get_temp_dir(), 'qdocx');
    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) return [null, 'Could not create the Word document.'];
    $zip->addFromString('[Content_Types].xml', $types);
    $zip->addFromString('_rels/.rels', $rels);
    $zip->addFromString('word/document.xml', $documentXml);
    $zip->addFromString('word/header1.xml', $headerXml);
    $zip->addFromString('word/footer1.xml', $footerXml);
    $zip->addFromString('word/_rels/document.xml.rels', $docRels);
    foreach ($media as $m) $zip->addFromString('word/media/' . $m['file'], $m['bin']);
    $zip->close();
    $bin = file_get_contents($tmp); @unlink($tmp);
    return [$bin, null];
}
//  Which Word format a quotation's editable copy uses (owner, 27 Nov 2026). The company chooses
//  under Quote templates: 'company' (its default uploaded format when one is active, else the
//  system format) or 'system' (always the built-in one). Returns the template row, or null for
//  the system format. $pick: '' = the company's choice, 'system', or a template id.
function quote_word_template($pick = '') {
    if ((string)$pick === 'system') return null;
    if ((int)$pick > 0) {
        $t = ops_one("SELECT * FROM crm_templates WHERE id=? AND kind='QUOTE_DOC'", [(int)$pick]);
        return ($t && ($t['file_data'] ?? '') !== '') ? $t : null;
    }
    if (setting_get('quote_word_format', 'company') === 'system') return null;
    $t = ops_one("SELECT * FROM crm_templates WHERE kind='QUOTE_DOC' AND active=1 AND COALESCE(file_data,'')<>'' ORDER BY is_default DESC, id DESC");
    return $t ?: null;
}
//  The company's uploaded Word formats that can be chosen for a quotation (active, with a file).
function quote_word_formats() {
    try { return ops_all("SELECT id, name, is_default FROM crm_templates WHERE kind='QUOTE_DOC' AND active=1 AND COALESCE(file_data,'')<>'' ORDER BY is_default DESC, name") ?: []; }
    catch (Throwable $e) { return []; }
}
function quote_doc_map($q, $tpl) {
    $off = $q['office_id'] ? ops_val("SELECT name FROM offices WHERE id=?", [$q['office_id']]) : '';
    return [
        'quote_no' => $q['quote_no'], 'quote_label' => quote_label($q),
        'quote_rev' => (int)$q['rev'] > 0 ? 'Rev ' . str_pad((string)$q['rev'], 2, '0', STR_PAD_LEFT) : '',
        'quote_date' => date('d M Y', strtotime($q['created_at'] ?: 'now')),
        'client_name' => $q['client_name'], 'contact_name' => $q['contact_name'],
        'contact_email' => $q['contact_email'], 'contact_mobile' => $q['contact_mobile'],
        'sbu' => lk_options_or('sbu', OPS_SBUS)[$q['sbu']] ?? $q['sbu'], 'subject' => $q['subject'],
        'site_location' => $q['site_location'], 'location_type' => lk_options_or('quote_location_type', QUOTE_LOCATION_TYPES)[$q['location_type']] ?? $q['location_type'],
        'validity_days' => $q['validity_days'], 'payment_terms' => $q['payment_terms'],
        'advance_pct' => rtrim(rtrim(nf((float)$q['advance_pct'], 2), '0'), '.'),
        'currency' => $q['currency'], 'office_name' => $off ?: '',
        'subtotal' => nf((float)$q['subtotal'], 2), 'gst_pct' => rtrim(rtrim(nf((float)$q['gst_pct'], 2), '0'), '.'),
        'gst_amount' => nf((float)$q['gst_amount'], 2), 'total_amount' => nf((float)$q['total_amount'], 2),
        'total_in_words' => amount_in_words_inr((float)$q['total_amount']),
        // Controlled-document identity carried from the uploaded FORMAT
        'doc_number' => $tpl['document_number'] ?? '', 'format_number' => $tpl['format_number'] ?? '',
        'doc_rev' => $tpl['doc_revision'] ?? '', 'doc_date' => $tpl['issue_date'] ?? '',
    ];
}
// Indian-format amount in words (rupees). Compact; good enough for a quote footer.
function amount_in_words_inr($n) {
    $n = (int)round($n); if ($n === 0) return 'Zero Rupees Only';
    $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
    $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
    $two = function ($x) use ($ones, $tens) { if ($x < 20) return $ones[$x]; return trim($tens[intdiv($x, 10)] . ' ' . $ones[$x % 10]); };
    $three = function ($x) use ($ones, $two) { $h = intdiv($x, 100); $r = $x % 100; return trim(($h ? $ones[$h] . ' Hundred' . ($r ? ' ' : '') : '') . ($r ? $two($r) : '')); };
    $parts = [];
    $crore = intdiv($n, 10000000); $n %= 10000000;
    $lakh = intdiv($n, 100000); $n %= 100000;
    $thou = intdiv($n, 1000); $n %= 1000;
    if ($crore) $parts[] = $three($crore) . ' Crore';
    if ($lakh) $parts[] = $three($lakh) . ' Lakh';
    if ($thou) $parts[] = $three($thou) . ' Thousand';
    if ($n) $parts[] = $three($n);
    return trim(implode(' ', $parts)) . ' Rupees Only';
}

// ---------------------------------------------------------------------------
//  Handlers — quote / e-mail templates (§5, §6)
// ---------------------------------------------------------------------------
function ops_crm_templates($route, $method) {
    ops_require(can('crm.template.manage') || is_master(), 'You cannot manage CRM templates.');
    $pdo = db();
    if ($route === 'crm-signature' && $method === 'POST') {
        $name  = trim((string) ($_POST['sig_name'] ?? ''));
        $desig = trim((string) ($_POST['sig_desig'] ?? ''));
        // Removing the company signature is its own deliberate choice.
        if (!empty($_POST['clear_sig'])) {
            setting_set('quote_sig_img', ''); setting_set('quote_sig_name', ''); setting_set('quote_sig_desig', '');
            flash('The company signature is removed. Quote PDFs now carry only the signature of the person who signs each quote.');
            redirect('/crm-templates#signature');
        }
        $newJpg = null;
        if (!empty($_FILES['sig']['tmp_name']) && (int)$_FILES['sig']['error'] === 0) {
            [$jpg, $err] = signature_to_jpeg(file_get_contents($_FILES['sig']['tmp_name']));
            if ($err) { $_SESSION['crm_sig_draft'] = ['name' => $name, 'desig' => $desig]; flash('Signature: ' . $err, 'error'); redirect('/crm-templates#signature'); }
            $newJpg = $jpg;
        }
        // The block printed under every quote needs all three (owner, test book
        // MOD-SAL: "even when signature, signatory name and designation is blank
        // it allows to save it"). Nothing is saved until it is complete.
        $miss = [];
        if ($newJpg === null && (string) setting_get('quote_sig_img', '') === '') $miss[] = 'the signature image';
        if ($name === '')  $miss[] = "the signatory's name";
        if ($desig === '') $miss[] = 'the designation';
        if ($miss) {
            $_SESSION['crm_sig_draft'] = ['name' => $name, 'desig' => $desig];
            $list = count($miss) > 1 ? implode(', ', array_slice($miss, 0, -1)) . ' and ' . end($miss) : $miss[0];
            flash('Please add ' . $list . ' — it is printed under every ' . Tl('quote') . '. Nothing was saved.', 'error');
            redirect('/crm-templates#signature');
        }
        if ($newJpg !== null) setting_set('quote_sig_img', base64_encode($newJpg));
        setting_set('quote_sig_name', $name);
        setting_set('quote_sig_desig', $desig);
        setting_set('quote_sig_saved', date('c') . '|' . (function_exists('user_name') ? user_name(current_user()) : ''));
        flash('Signature saved — see "Saved — this is what prints" below; it appears on every quote PDF.');
        redirect('/crm-templates#signature');
    }
    if ($route === 'crm-letterhead' && $method === 'POST') {
        $lh = ['name' => trim((string) ($_POST['lh_name'] ?? '')), 'address' => trim((string) ($_POST['lh_address'] ?? '')),
               'contact' => trim((string) ($_POST['lh_contact'] ?? '')), 'footer' => trim((string) ($_POST['lh_footer'] ?? ''))];
        // The company name and address head every quote PDF — an empty save used
        // to wipe them (owner, 9 Nov 2026: "even when kept empty it is saving").
        // Nothing is saved until both are there; what was typed stays.
        $miss = [];
        if ($lh['name'] === '') $miss[] = 'the company name';
        if ($lh['address'] === '') $miss[] = 'the address';
        if ($miss) {
            $_SESSION['crm_lh_draft'] = $lh;
            flash('Please add ' . implode(' and ', $miss) . ' — they head every ' . Tl('quote') . ' PDF. Nothing was saved.', 'error');
            redirect('/crm-templates#letterhead');
        }
        if (!empty($_FILES['logo']['tmp_name']) && (int)$_FILES['logo']['error'] === 0) {
            [$jpg, $err] = signature_to_jpeg(file_get_contents($_FILES['logo']['tmp_name']));
            if ($err) { $_SESSION['crm_lh_draft'] = $lh; flash('Logo: ' . $err . ' Nothing was saved.', 'error'); redirect('/crm-templates#letterhead'); }
            setting_set('quote_lh_logo', base64_encode($jpg));
        }
        if (!empty($_POST['clear_logo'])) setting_set('quote_lh_logo', '');
        setting_set('quote_lh_name', $lh['name']);
        setting_set('quote_lh_address', $lh['address']);
        setting_set('quote_lh_contact', $lh['contact']);
        setting_set('quote_lh_footer', $lh['footer']);
        setting_set('quote_lh_saved', date('c') . '|' . (function_exists('user_name') ? user_name(current_user()) : ''));
        flash('Letterhead saved — see "Saved — this is what prints" below; it heads every quote PDF.');
        redirect('/crm-templates#letterhead');
    }
    //  Which Word format the editable quotation copy uses (owner, 27 Nov 2026).
    if ($route === 'crm-templates' && $method === 'POST' && isset($_POST['word_format'])) {
        $wf = (string)$_POST['word_format'] === 'system' ? 'system' : 'company';
        setting_set('quote_word_format', $wf);
        flash($wf === 'system' ? 'Saved — the editable Word copy uses the system format.'
                               : 'Saved — the editable Word copy uses your default uploaded format; with none, the system format.');
        redirect('/crm-templates#word-format');
    }
    if ($route === 'crm-templates') {
        $rows = ops_all("SELECT id, kind, name, document_number, format_number, doc_revision, issue_date, file_name, active, is_default FROM crm_templates ORDER BY kind, name");
        view('ops/crm/template_list', ['rows' => $rows,
            'sigSet' => setting_get('quote_sig_img', '') !== '', 'sigName' => setting_get('quote_sig_name', ''), 'sigDesig' => setting_get('quote_sig_desig', ''),
            'lhLogo' => setting_get('quote_lh_logo', '') !== '', 'lhName' => setting_get('quote_lh_name', ''), 'lhAddress' => setting_get('quote_lh_address', ''),
            'lhContact' => setting_get('quote_lh_contact', ''), 'lhFooter' => setting_get('quote_lh_footer', ''),
            // What is saved, to show as it prints (owner, 9 Nov 2026: "there is no list to verify").
            'lhLogoData' => (string) setting_get('quote_lh_logo', ''), 'sigImgData' => (string) setting_get('quote_sig_img', ''),
            'lhSaved' => (string) setting_get('quote_lh_saved', ''), 'sigSaved' => (string) setting_get('quote_sig_saved', ''),
            'wordFormat' => (string) setting_get('quote_word_format', 'company'), 'wordFormats' => quote_word_formats()]);
        return;
    }
    if ($route === 'crm-template-download') {
        $t = ops_one("SELECT * FROM crm_templates WHERE id=?", [(int)($_GET['id'] ?? 0)]);
        if (!$t || ($t['file_data'] ?? '') === '') { flash('No file on this template.', 'error'); redirect('/crm-templates'); }
        $bin = base64_decode($t['file_data']);
        header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9_.-]/', '_', $t['file_name'] ?: 'template.docx') . '"');
        header('Content-Length: ' . strlen($bin)); echo $bin; exit;
    }
    if ($route === 'crm-template-delete' && $method === 'POST') {
        $pdo->prepare("DELETE FROM crm_templates WHERE id=?")->execute([(int)($_GET['id'] ?? 0)]);
        flash('Template deleted.'); redirect('/crm-templates');
    }
    if ($route === 'crm-template-new' || $route === 'crm-template-edit') {
        $t = null;
        if ($route === 'crm-template-edit') { $t = ops_one("SELECT * FROM crm_templates WHERE id=?", [(int)($_GET['id'] ?? 0)]); if (!$t) { http_response_code(404); view('notfound'); return; } }
        if ($method === 'POST') {
            $b = $_POST;
            $kind = isset(lk_options_or('template_kind', CRM_TEMPLATE_KINDS)[$b['kind'] ?? '']) ? $b['kind'] : 'QUOTE_DOC';
            $isDef = !empty($b['is_default']) ? 1 : 0;
            $active = !empty($b['active']) ? 1 : 0;
            // optional new file upload (.docx)
            $fileName = $t['file_name'] ?? ''; $fileData = $t['file_data'] ?? '';
            if (!empty($_FILES['file']['tmp_name']) && (int)$_FILES['file']['error'] === 0) {
                $raw = file_get_contents($_FILES['file']['tmp_name']);
                if (strncmp($raw, "PK", 2) !== 0) { flash('The template must be a .docx (Word) file.', 'error'); redirect($t ? '/crm-template-edit?id=' . $t['id'] : '/crm-template-new'); }
                $fileName = $_FILES['file']['name']; $fileData = base64_encode($raw);
            }
            $fields = [$kind, trim($b['name'] ?? ''), trim($b['subject'] ?? ''), $b['body'] ?? '', $fileName, $fileData,
                trim($b['document_number'] ?? ''), trim($b['format_number'] ?? ''), trim($b['doc_revision'] ?? ''), trim($b['issue_date'] ?? ''), $active, $isDef];
            if ($t) {
                $pdo->prepare("UPDATE crm_templates SET kind=?,name=?,subject=?,body=?,file_name=?,file_data=?,document_number=?,format_number=?,doc_revision=?,issue_date=?,active=?,is_default=? WHERE id=?")
                    ->execute(array_merge($fields, [$t['id']]));
                $newId = $t['id']; flash('Template saved.');
            } else {
                $pdo->prepare("INSERT INTO crm_templates (kind,name,subject,body,file_name,file_data,document_number,format_number,doc_revision,issue_date,active,is_default,created_by,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
                    ->execute(array_merge($fields, [user_name(current_user()), date('c')]));
                $newId = (int)$pdo->lastInsertId(); flash('Template added.');
            }
            // only one default per kind
            if ($isDef) $pdo->prepare("UPDATE crm_templates SET is_default=0 WHERE kind=? AND id<>?")->execute([$kind, $newId]);
            redirect('/crm-templates');
        }
        view('ops/crm/template_form', ['t' => $t, 'kinds' => CRM_TEMPLATE_KINDS]); return;
    }
}
// ---------------------------------------------------------------------------
//  Sales / CRM dashboard + monthly report + win/loss analytics (§14,§15)
// ---------------------------------------------------------------------------
//  One definition of "quotations of a financial year" (owner, 9 Dec 2026 — V61 plan item 1): the
//  quotation report and the Home "Sales won (FY)" figure both read these, so they can never disagree.
//  A quote belongs to the year it was created in; values are BEFORE GST (DEF-06); the person's own
//  quote / branch rules apply (scope_quote_clause).
function crm_quote_fy_rows($fy) {
    [$from, $to] = fy_range($fy);
    [$sw, $sa] = scope_quote_clause('q.office_id', 'q.sbu');
    $rows = ops_all("SELECT q.*, bp.display_name client_disp FROM quotations q LEFT JOIN business_partners bp ON bp.id=q.client_id WHERE q.is_current=1 AND $sw", $sa) ?: [];
    return array_values(array_filter($rows, function ($r) use ($from, $to) { $d = substr((string)$r['created_at'], 0, 10); return $d >= $from && $d <= $to; }));
}
//  Won value / count and the quotation win rate (won ÷ (won + lost + expired)) for one financial year.
function crm_quote_fy_totals($fy) {
    $wonVal = 0.0; $nWon = 0; $nLost = 0;
    foreach (crm_quote_fy_rows($fy) as $r) {
        if ($r['status'] === 'ACCEPTED') { $nWon++; $wonVal += crm_quote_before_gst($r); }
        elseif (in_array($r['status'], ['LOST', 'EXPIRED'], true)) $nLost++;
    }
    return ['wonVal' => $wonVal, 'nWon' => $nWon, 'nLost' => $nLost,
            'winRate' => ($nWon + $nLost) > 0 ? (int) round($nWon / ($nWon + $nLost) * 100) : 0];
}
function ops_crm_reports() {
    ops_require(can('mod.crm_reports.view') || is_master_of('crm_reports'), 'You do not have access to sales reports.');
    $fy = $_GET['fy'] ?? current_fy();
    $rows = crm_quote_fy_rows($fy);

    $sbuLbl = lk_options_or('sbu', OPS_SBUS); $lostLbl = lk_options_or('quote_lost_reason', QUOTE_LOST_REASONS);
    $byStatus = []; $bySbu = []; $byClient = []; $wonByClient = []; $lost = []; $months = [];
    $totVal = 0; $wonVal = 0; $openVal = 0; $nWon = 0; $nLost = 0;
    foreach ($rows as $r) {
        //  DEF-06 (owner, 21 Nov 2026, option A): every value here is the figure BEFORE GST —
        //  the one approvals, contracts and the board use; the CSV carries both, labelled.
        $st = $r['status']; $v = crm_quote_before_gst($r);
        $byStatus[lk_options_or('quote_status', QUOTE_STATUS)[$st] ?? $st] = ($byStatus[lk_options_or('quote_status', QUOTE_STATUS)[$st] ?? $st] ?? 0) + 1;
        $sk = $sbuLbl[$r['sbu']] ?? ($r['sbu'] ?: '—'); $bySbu[$sk] = ($bySbu[$sk] ?? 0) + $v;
        $ck = $r['client_disp'] ?: ($r['client_name'] ?: '—'); $byClient[$ck] = ($byClient[$ck] ?? 0) + $v;
        $totVal += $v;
        $mo = substr((string)$r['created_at'], 0, 7);
        if (!isset($months[$mo])) $months[$mo] = ['raised' => 0, 'won' => 0, 'lost' => 0, 'wonVal' => 0];
        $months[$mo]['raised']++;
        if ($st === 'ACCEPTED') { $nWon++; $wonVal += $v; $wonByClient[$ck] = ($wonByClient[$ck] ?? 0) + $v; $months[$mo]['won']++; $months[$mo]['wonVal'] += $v; }
        elseif (in_array($st, ['LOST', 'EXPIRED'], true)) { $nLost++; $lr = $r['lost_reason'] ?: '—'; $lbl = ($lr === 'OTHER' && $r['lost_reason_other']) ? $r['lost_reason_other'] : ($lostLbl[$lr] ?? $lr); $lost[$lbl] = ($lost[$lbl] ?? 0) + 1; $months[$mo]['lost']++; }
        elseif (in_array($st, QUOTE_OPEN_STATES, true)) $openVal += $v;
    }
    if (wants_csv()) {
        $csv = [['Quote', 'Client', 'Business Unit', 'Status', 'Before GST', 'Total with GST', 'Created', 'Accepted', 'Lost reason', 'Contract']];
        foreach ($rows as $r) $csv[] = [quote_label($r), $r['client_disp'] ?: $r['client_name'], $sbuLbl[$r['sbu']] ?? $r['sbu'],
            lk_options_or('quote_status', QUOTE_STATUS)[$r['status']] ?? $r['status'], crm_quote_before_gst($r), (float)$r['total_amount'], substr((string)$r['created_at'], 0, 10),
            $r['accepted_date'], ($r['lost_reason'] === 'OTHER' && $r['lost_reason_other']) ? $r['lost_reason_other'] : ($lostLbl[$r['lost_reason']] ?? $r['lost_reason']), $r['contract_number']];
        csv_download('sales-quotes-' . $fy . '.csv', $csv);
    }
    arsort($byClient); arsort($wonByClient); arsort($lost); krsort($months);
    view('ops/crm/reports', [
        'fy' => $fy, 'fyOpts' => fy_options(6), 'total' => count($rows), 'totVal' => $totVal, 'wonVal' => $wonVal, 'openVal' => $openVal,
        'nWon' => $nWon, 'nLost' => $nLost, 'winRate' => ($nWon + $nLost) > 0 ? round($nWon / ($nWon + $nLost) * 100) : 0,
        'byStatus' => $byStatus, 'bySbu' => $bySbu, 'topClients' => array_slice($byClient, 0, 10, true),
        'wonClients' => array_slice($wonByClient, 0, 10, true), 'lost' => $lost, 'months' => $months]);
}

// ===========================================================================
//  CV analysis — dependency-free keyword extraction (§20 + owner's ask)
//  Internal engine now (works offline on shared hosting). AI-ready: when the
//  AI-keys feature lands, cv_extract_keywords() can defer to a provider.
// ===========================================================================
// Curated inspection / QA-QC / TIC domain vocabulary. Multi-word phrases first.
function cv_domain_terms() {
    static $t = null;
    if ($t !== null) return $t;
    $t = [
        // certifications / codes
        'CSWIP 3.1','CSWIP 3.2','CSWIP','BGAS','PCN','ASNT Level II','ASNT Level III','ASNT','NACE','AMPP','AWS CWI','API 510','API 570','API 571','API 653','API 580','API',
        'ASME','ASME IX','ASME VIII','ASME B31.3','AWS D1.1','AWS','ISO 9001','ISO 45001','ISO 14001','ISO 17020','ISO 17025','IRCA','PMP','Six Sigma',
        // NDT methods
        'RT','UT','MT','PT','VT','ET','PAUT','TOFD','LRUT','phased array','radiography','ultrasonic','magnetic particle','dye penetrant','eddy current','hardness testing',
        // welding
        'welding inspection','welding','WPS','PQR','WPQ','welder qualification','weld visual','GTAW','SMAW','GMAW','FCAW','SAW','brazing',
        // coating / painting
        'painting inspection','coating inspection','coating','painting','blasting','sandblasting','DFT','holiday test','galvanizing','NACE coating',
        // disciplines
        'piping','structural','mechanical','electrical','instrumentation','civil','rotating equipment','static equipment','pressure vessel','heat exchanger','storage tank','pipeline','boiler',
        // activities
        'third party inspection','TPI','vendor inspection','vendor assessment','vendor audit','expediting','stage inspection','final inspection','pre-shipment inspection','source inspection','witness inspection','FAT','SAT','surveillance','dimensional inspection','PMI','positive material identification','material verification',
        // project / deputation
        'QA/QC','QAQC','QA','QC','commissioning','erection','O&M','site supervision','resident engineer','construction','fabrication','shutdown','turnaround','HSE','HSE officer','safety',
        // sectors
        'oil and gas','oil & gas','refinery','petrochemical','power plant','solar','wind','renewable','steel plant','cement','marine','shipbuilding','mining','automotive','pharma','food',
        // education
        'B.E.','B.Tech','BE Mechanical','Diploma','ITI','M.Tech','MBA','degree','diploma',
    ];
    return $t;
}
// Whether an AI provider could enhance extraction (the AI-keys feature is not built
// yet; kept as a seam so the engine can be upgraded without touching callers).
function cv_ai_available() { return function_exists('ai_enabled') && ai_enabled(); }
// Extract keywords from CV text: (1) domain-vocabulary hits, (2) trade/skill master
// hits, (3) top frequent significant terms. Returns a de-duplicated CSV.
function cv_extract_keywords($text) {
    $text = (string)$text;
    if (trim($text) === '') return '';
    $lc = ' ' . mb_strtolower($text) . ' ';
    $found = [];   // display term => 1 (preserve nice casing)
    foreach (cv_domain_terms() as $term) {
        $needle = mb_strtolower($term);
        // word-ish boundary match (terms may contain . / & spaces)
        if (strpos($lc, ' ' . $needle . ' ') !== false || strpos($lc, $needle) !== false && preg_match('/(?<![a-z0-9])' . preg_quote($needle, '/') . '(?![a-z0-9])/u', $lc)) {
            $found[$term] = 1;
        }
    }
    // trade + skill masters (so the org's own vocabulary is recognised)
    foreach (['trade', 'skill'] as $tk) {
        $lt = function_exists('lk_type') ? lk_type($tk) : null;
        if ($lt) foreach (lk_all_values($lt['id']) as $v) {
            $lab = trim($v['label'] ?? ''); if (mb_strlen($lab) < 3) continue;
            if (preg_match('/(?<![a-z0-9])' . preg_quote(mb_strtolower($lab), '/') . '(?![a-z0-9])/u', $lc)) $found[$lab] = 1;
        }
    }
    // years of experience, if stated
    if (preg_match('/(\d{1,2})\s*\+?\s*(?:years|yrs)\b/i', $text, $m)) $found[$m[1] . ' yrs exp'] = 1;
    // top frequent significant terms (fallback / augment)
    $stop = array_flip(['the','and','for','with','from','that','this','have','has','are','was','will','your','you','our','their','not','all','any','can','per','via','etc','was','were','been','into','over','under','also','such','used','using','work','worked','working','experience','project','projects','company','ltd','pvt','india','name','date','email','mobile','phone','address','responsible','responsibilities','role','job','team','years','year','yrs']);
    $words = preg_split('/[^a-z0-9]+/', mb_strtolower($text));
    $freq = [];
    foreach ($words as $w) { if (mb_strlen($w) < 4 || isset($stop[$w]) || ctype_digit($w)) continue; $freq[$w] = ($freq[$w] ?? 0) + 1; }
    arsort($freq);
    $i = 0;
    foreach ($freq as $w => $n) { if ($n < 2) break; if (isset($found[$w])) continue; $found[ucfirst($w)] = 1; if (++$i >= 12) break; }
    return implode(', ', array_keys($found));
}
// Pull plain text from an uploaded CV. .txt direct; .docx via ZipArchive; .pdf is
// best-effort (advise pasting text). Returns [text, note].
function cv_text_from_upload($tmp, $name) {
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $raw = @file_get_contents($tmp);
    if ($raw === false) return ['', 'could not read the file'];
    if ($ext === 'txt') return [$raw, ''];
    if ($ext === 'docx') {
        if (!class_exists('ZipArchive')) return ['', 'zip extension not available'];
        $tf = tempnam(sys_get_temp_dir(), 'cv'); file_put_contents($tf, $raw);
        $zip = new ZipArchive(); $txt = '';
        if ($zip->open($tf) === true) {
            for ($i = 0; $i < $zip->numFiles; $i++) { $n = $zip->getNameIndex($i); if (preg_match('#^word/(document|header\d+|footer\d+)\.xml$#', $n)) { $x = $zip->getFromName($n); $x = preg_replace('/<\/w:p>/', "\n", $x); $txt .= ' ' . strip_tags($x); } }
            $zip->close();
        }
        @unlink($tf);
        $txt = html_entity_decode(preg_replace('/[ \t]+/', ' ', $txt), ENT_QUOTES | ENT_XML1, 'UTF-8');
        return [trim($txt), $txt === '' ? 'no text found in the .docx' : ''];
    }
    if ($ext === 'pdf') {
        // crude: pull readable ASCII runs; scanned PDFs won't yield text.
        $t = preg_replace('/[^\x20-\x7E\n]/', ' ', $raw);
        $t = preg_match_all('/\(([^)]{2,})\)/', $t, $mm) ? implode(' ', $mm[1]) : '';
        return [trim($t), 'PDF text extraction is limited — paste the CV text for best results.'];
    }
    return ['', 'unsupported file type — upload .docx or .txt, or paste the text'];
}
// Credential-request e-mail to a selected candidate (§20). Uses EMAIL_CREDENTIAL
// template if present, else a default; logs like every other mail.
function cv_send_credential_request($cand) {
    $to = trim($cand['email'] ?? ''); if ($to === '') return [false, 'no candidate e-mail on file.'];
    $name = candidate_name($cand);
    $et = ops_one("SELECT * FROM crm_templates WHERE kind='EMAIL_CREDENTIAL' AND active=1 ORDER BY is_default DESC, id DESC");
    if ($et && trim($et['body'] ?? '') !== '') {
        $subject = str_replace(['{{candidate_name}}', '{{app_name}}'], [$name, app_name()], $et['subject'] ?: 'Documents required');
        $body = str_replace(['{{candidate_name}}', '{{app_name}}'], [$name, app_name()], $et['body']);
    } else {
        $subject = 'Congratulations — documents required to proceed';
        $body = "Dear " . $name . ",\n\nWe are pleased to inform you that you have been selected. To proceed with onboarding, please share the following at the earliest:\n\n"
            . "1. Updated CV\n2. Latest salary slips (last 3 months)\n3. Government photo ID (Aadhaar / PAN / Passport)\n4. Education & experience certificates\n5. Relevant technical certifications (CSWIP / NACE / ASNT etc.)\n6. Two references\n\nReply to this e-mail with the documents attached.\n\nBest regards,\n" . app_name();
    }
    $ok = ops_mail($to, $subject, $body, '', 'cv_credential');
    return [(bool)$ok, $ok ? '' : 'e-mail could not be sent now (check SMTP) — it has been logged.'];
}

// The tokens a quote-doc template may use (shown on the template form).
function quote_doc_tokens() {
    return [
        'Document control (from this format)' => ['doc_number', 'format_number', 'doc_rev', 'doc_date'],
        'Quotation' => ['quote_no', 'quote_label', 'quote_rev', 'quote_date', 'subject', 'sbu', 'office_name', 'validity_days'],
        'Customer' => ['client_name', 'contact_name', 'contact_email', 'contact_mobile', 'site_location', 'location_type'],
        'Commercials' => ['currency', 'payment_terms', 'advance_pct', 'subtotal', 'gst_pct', 'gst_amount', 'total_amount', 'total_in_words'],
        'Line-item row (put inside ONE table row)' => ['l_no', 'l_sbu', 'l_service', 'l_subtypes', 'l_desc', 'l_location', 'l_order', 'l_qty', 'l_unit', 'l_rate', 'l_amount'],
    ];
}
