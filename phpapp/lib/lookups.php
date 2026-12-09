<?php
// ============================================================================
//  Configurable master lists ("lookups") + hierarchical (dependent) lists
//  + custom fields. This is what makes the app adaptable to any field-ops
//  company without code: admins add their own lists and fields, and they
//  appear in the forms automatically.
//
//  lookup_types  : each master list. parent_type_id makes it depend on another
//                  list (e.g. Activity depends on Business Unit; Wax Type depends on
//                  Product; Tier depends on Wax Type — any depth).
//  lookup_values : the values. parent_value_id links a value to its parent
//                  value, so child lists filter by the chosen parent value.
//  custom_fields : extra fields an admin adds to Calls/Jobs (text/number/date
//                  or a dropdown backed by any lookup, cascading if hierarchical).
//  custom_values : the values entered for those custom fields, per record.
// ============================================================================

function lk_ensure_schema() {
    $pdo = db(); $pk = pk_clause();
    $t = [
        "CREATE TABLE IF NOT EXISTS lookup_types (
            id $pk, type_key VARCHAR(60), label VARCHAR(150), parent_type_id INT NULL,
            is_system INT DEFAULT 0, sort_order INT DEFAULT 0, module VARCHAR(30) DEFAULT '',
            created_at VARCHAR(30) DEFAULT '')",
        "CREATE TABLE IF NOT EXISTS lookup_values (
            id $pk, type_id INT, parent_value_id INT NULL, code VARCHAR(60) DEFAULT '',
            label VARCHAR(200), sort_order INT DEFAULT 0, active INT DEFAULT 1, created_at VARCHAR(30) DEFAULT '')",
        "CREATE TABLE IF NOT EXISTS custom_fields (
            id $pk, entity VARCHAR(20), field_key VARCHAR(60), label VARCHAR(150),
            field_type VARCHAR(20) DEFAULT 'text', lookup_type_id INT NULL, required INT DEFAULT 0,
            sort_order INT DEFAULT 0, active INT DEFAULT 1, created_at VARCHAR(30) DEFAULT '')",
        "CREATE TABLE IF NOT EXISTS custom_values (
            id $pk, entity VARCHAR(20), record_id INT, field_key VARCHAR(60),
            value_text VARCHAR(500) DEFAULT '', value_id INT NULL, created_at VARCHAR(30) DEFAULT '')",
    ];
    foreach ($t as $sql) $pdo->exec($sql);
}
function lk_migrate() {
    lk_ensure_schema();
    //  R-18 — a list may belong to MORE THAN ONE module group, stored as a
    //  comma-separated set in this one column. 30 characters held exactly one
    //  group name and not two, which is the shape that made the picker
    //  single-select. Widened, never narrowed: an existing single value is a
    //  valid set of one and needs no migration.
    ensure_column('lookup_types', 'module', "VARCHAR(160) DEFAULT ''"); // groups the Masters screen
    //  An install set up before R-18 already HAS the column, so ensure_column()
    //  leaves it at 30 — wide enough for one group name and not two, which would
    //  truncate a set silently. Widened in place, the same way recruit.php and
    //  access.php widen theirs. SQLite has no length limit and throws here,
    //  which is why it is driver-guarded rather than merely wrapped.
    if (function_exists('db_driver') && db_driver() !== 'sqlite') {
        try { db()->exec("ALTER TABLE lookup_types MODIFY module VARCHAR(160)"); } catch (Throwable $e) {}
    }
    // Idempotent: seed lists that were added after the first release.
    // The record is now called a Deputation, so the old "Deputation type" list —
    // which describes how the visit is structured — is renamed to avoid a clash.
    // Rename first, so the ensure below doesn't create a second, empty list.
    lk_rename_type('deputation_type', 'engagement_pattern', 'Engagement pattern');
    // Deliverables now come from the report-types register — drop the duplicate list.
    lk_drop_type('deliverable');
    lk_ensure_type('engagement_pattern', 'Engagement pattern', [
        'Daily (single day)', 'Multiple days', 'Continuous days', 'Monthly (resident posting)',
    ]);
    lk_ensure_type_map('inspection_type', 'Type of inspection', INSPECTION_TYPES);
    lk_ensure_type_map('expense_heading', 'Expense heading', EXPENSE_HEADINGS);
    lk_ensure_type_map('industry', 'Industry', INDUSTRIES);
    lk_ensure_type_map('department', 'Department', DEPARTMENTS);
    if (defined('CONTACT_BUYING_ROLES')) lk_ensure_type_map('contact_buying_role', 'Buying role (contacts)', CONTACT_BUYING_ROLES);
    lk_ensure_type_map('client_type', 'Client type', CLIENT_TYPES);
    lk_ensure_type_map('designation', 'Designation', DESIGNATIONS);
    // voucher attendance codes: leave types + office/WFH/holiday day codes
    lk_ensure_type_map('leave_type', 'Leave type', LEAVE_TYPES);
    lk_ensure_type_map('day_code', 'Day / office code', DAY_CODES);
    lk_ensure_type_map('avail_status', TH('engineer') . ' availability status', AVAIL_STATUS);

    // What to do next about a lead or a deal. Was a free-text box, so twenty
    // people wrote twenty versions of "send profile" and no follow-up report
    // could ever count them. A list makes it countable; the field stays
    // typeable, so the one action nobody predicted is not blocked.
    lk_ensure_type_map('next_action', 'Next thing to do', [
        'CAPABILITY'  => 'Send the capability statement',
        'QUALIFY'     => 'Call to qualify',
        'MEETING'     => 'Arrange a meeting',
        'SITE_VISIT'  => 'Site visit',
        'SPEC'        => 'Ask for the specification',
        'QUOTE'       => 'Send a quotation',
        'QUOTE_CHASE' => 'Follow up on the quotation',
        'CREDENTIALS' => 'Send credentials and approvals',
        'RATES'       => 'Agree rates',
        'PO_CHASE'    => 'Chase the purchase order',
    ]);
    // Requirement vocabulary — duty hours and allowances were free-text boxes,
    // so one roster was written a dozen ways and no report could group them.
    if (defined('REQ_DUTY_HOURS')) lk_ensure_type_map('req_duty_hours', 'Duty hours / roster', REQ_DUTY_HOURS, 'People');
    if (defined('REQ_ALLOWANCES')) lk_ensure_type_map('req_allowance', 'Allowance', REQ_ALLOWANCES, 'People');
    if (defined('IDDOC_KINDS')) lk_ensure_type_map('identity_doc', 'Identity document', IDDOC_KINDS);
    if (defined('AUDIT_CLAUSES')) lk_ensure_type_map('audit_clause', 'Standard clause (internal audit)', AUDIT_CLAUSES);
    // back-fill any newly-added coded values into existing lists (idempotent)
    lk_ensure_values_from_map('inspection_type', INSPECTION_TYPES);
    // add CUSTOM to reporting frequency on existing installs
    lk_ensure_value('reporting_frequency', 'CUSTOM', 'Custom (every N days)');
    // TPIA Phase 1 (owner, 25 Nov 2026 — D5): one report per inspection day.
    lk_ensure_value('reporting_frequency', 'PER_DAY', 'One report per inspection day');
    // Owner, 9 Dec 2026 (RPT-08): one report for the whole deputation.
    lk_ensure_value('reporting_frequency', 'DEPUTATION', 'One report for the whole deputation');
    // trade + skills (skills depend on trade) — seed on upgrade if missing
    if ((int)ops_val("SELECT COUNT(*) FROM lookup_types") > 0 && !lk_type('trade')) lk_seed_trade_skill();
    if (lk_type('trade')) lk_add_trade_ec_once();
    // The acronyms are gone from the app. Existing installs still carry the old
    // list headings in the database, so rename those in place — once. Anyone who
    // has already renamed a list themselves is left alone, because only the exact
    // old wording is matched.
    lk_rename_type_label('sbu', 'SBU', 'Business Unit');
    lk_rename_type_label('boss_status', 'BOSS status', 'Contract status');
    lk_rename_value_label('designation', 'SBU Head', 'Business Unit Head');
    // NB: lk_register_module_lists() runs from boot() *after* lk_seed(), because
    // on a fresh install there are no lookup types yet at this point.
}

// Discipline / trade → skills. Researched, exhaustive starting set; fully editable.
function trade_skill_data() {
    return [
        'Mechanical' => ['Tubes & Pipes','Piping & Pipelines','Fire Fighting','Valves','Pressure Vessels','Heat Exchangers','Storage Tanks','Rotating Equipment','Static Equipment','Structural Fabrication','Site QA/QC','Commissioning','Installation & Maintenance','Shutdown / Turnaround','HVAC','Bolting & Torquing'],
        'Electrical' => ['Cables','Panels & Switchboards','Transformers','Switchgear (HV/LV)','Motors','Earthing & Lightning','Lighting','Batteries & UPS','Relays & Protection'],
        'Civil' => ['Structure','Concrete & Cement','Reinforcement','Foundations','Roads & Pavements','Finishing','Waterproofing','Soil / Geotech'],
        'Instrumentation' => ['Field Instruments','Control Systems (DCS/PLC)','Calibration','Analysers','Cabling & Loop Check'],
        'Environmental' => ['Air / Emission Monitoring','Water & Effluent','Waste Management','Noise','EIA / Compliance'],
        'Safety (HSE)' => ['HSE Audit','Fire & Safety','Scaffolding','Work at Height','Confined Space','Lifting & Rigging'],
        'Painting & Coating' => ['Surface Preparation','Blasting','Coating Inspection (NACE)','Galvanising','FBE / 3LPE'],
        'Welding' => ['Welding Inspection (CSWIP/AWS)','WPS/PQR Review','Welder Qualification'],
        'NDT' => ['RT','UT','MT','PT','Visual','PAUT / TOFD'],
        //  Owner, 29 Nov 2026 (OA-01.5): "mechanical, electrical, civil, Electronics and
        //  communication, safety … improvise the list". Starting skills, all editable.
        'Electronics & Communication' => ['Telecom equipment','SCADA / RTU','Fibre optics','Radio & RF','Electronic assemblies (PCB)','Networking hardware'],
    ];
}
// Release 3 — an installation that already has the discipline list gets
// "Electronics & Communication" once (never again, so an admin who removes it
// keeps it removed). Nothing already on the list is changed.
function lk_add_trade_ec_once() {
    if (setting_get('trade_ec_added', '') === '1') return;
    $t = lk_type('trade'); if (!$t) return;
    $have = false;
    foreach (lk_root_values($t['id']) as $r) if (strtolower(trim((string)$r['label'])) === 'electronics & communication') $have = true;
    if (!$have) {
        $tv = lk_add_value($t['id'], null, '', 'Electronics & Communication', 99);
        $st = lk_type('skill');
        if ($st && $tv) { $i = 0; foreach (trade_skill_data()['Electronics & Communication'] as $sk) lk_add_value($st['id'], $tv, '', $sk, $i++); }
    }
    setting_set('trade_ec_added', '1');
}
// OA-01.4 (owner, 29 Nov 2026 — release 3): each product category's usual
// discipline(s), kept as one company setting {product key: [discipline ids]} and
// edited on Masters → Product categories. A category with none set lists everyone.
function product_trade_map() {
    $m = json_decode((string) setting_get('product_trade_map', ''), true);
    $out = [];
    if (is_array($m)) foreach ($m as $k => $ids) { $ids = array_values(array_unique(array_filter(array_map('intval', (array) $ids)))); if ($ids) $out[(string) $k] = $ids; }
    return $out;
}
function product_trades_for($productKey) { return product_trade_map()[(string) $productKey] ?? []; }
function product_trade_map_save(array $post) {
    $valid = function_exists('trade_options') ? trade_options() : [];
    $out = [];
    foreach ((array) ($post['ptm'] ?? []) as $k => $ids) {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) $ids), fn($i) => isset($valid[$i]))));
        if ($ids) $out[(string) $k] = $ids;
    }
    setting_set('product_trade_map', json_encode($out));
    return count($out);
}
function lk_seed_trade_skill() {
    if (lk_type('trade')) return;
    $tradeType = lk_add_type('trade', 'Trade / discipline', null, 0, 60);
    $skillType = lk_add_type('skill', 'Skill', $tradeType, 0, 61);
    $ti = 0;
    foreach (trade_skill_data() as $trade => $skills) {
        $tvid = lk_add_value($tradeType, null, '', $trade, $ti++);
        $si = 0;
        foreach ($skills as $sk) lk_add_value($skillType, $tvid, '', $sk, $si++);
    }
}
// skills grouped by their parent trade value id — for the trade→skill picker.
function skills_by_trade() {
    $st = lk_type('skill');
    if (!$st) return [];
    $out = [];
    foreach (lk_all_values($st['id']) as $v) {
        if ($v['parent_value_id'] === null) continue;
        $out[(int)$v['parent_value_id']][] = ['id' => (int)$v['id'], 'label' => $v['label']];
    }
    return $out;
}
// Trades (the "Trade / discipline" list) as [value-id => label]. The
// inspectors.trade_id column stores the lookup_value id, so this is keyed the
// same way — used by the allocate picker, the availability board and anywhere a
// person's discipline is shown or filtered. Cached per request; empty when the
// installation has no Trade list yet (the feature simply stays quiet).
function trade_options() {
    // Keyed on db_epoch(): one workspace per database, and the database is
    // swapped inside a request when another company is entered. A cache that
    // survived that swap would show the previous workspace's list.
    static $cache = null, $at = -1;
    if ($cache !== null && $at === db_epoch()) return $cache;
    $at = db_epoch();
    $t = lk_type('trade');
    $out = [];
    if ($t) foreach (lk_root_values($t['id']) as $r) $out[(int)$r['id']] = $r['label'];
    return $cache = $out;
}
// Like lk_ensure_type but seeds coded values from a [code=>label] map.
// $module groups the list on the Masters screen so an admin can find it.
function lk_ensure_type_map($key, $label, $map, $module = '') {
    if (lk_type($key)) { if ($module !== '') lk_set_module($key, $module); return; }
    if ((int)ops_val("SELECT COUNT(*) FROM lookup_types") === 0) return;
    // On a hosted workspace, don't create a dropdown list for a module the plan
    // excludes — otherwise every module's setup (idems, ncr, vendor, expediting,
    // …) would seed its lists into, say, a recruitment copy. The control /
    // single-business install (no tenant) still gets everything.
    if ($module !== '' && function_exists('current_tenant') && current_tenant() !== ''
        && function_exists('lk_group_enabled') && !lk_group_enabled($module)) return;
    $tid = lk_add_type($key, $label, null, 0, 50);
    $so = 0;
    foreach ($map as $code => $lab) lk_add_value($tid, null, $code, $lab, $so++);
    if ($module !== '') lk_set_module($key, $module);
}
//  ---------------------------------------------------------------------------
//  WHICH GROUPS A LIST BELONGS TO — one reader, for a value that is now a set.
//
//  UAT 1.3.4, raised twice: "Still modules is single selection instead of
//  multiple." A list such as Designation is genuinely used by Recruitment AND by
//  Administration; filing it under one meant it went missing from the other.
//  The column now holds a comma-separated set, and everything that asks reads it
//  through here, so no caller has to know that.
//
//  A single legacy value is a set of one, so nothing needed migrating.
//  ---------------------------------------------------------------------------
function lk_modules_of($t) {
    $raw = is_array($t) ? (string) ($t['module'] ?? '') : (string) $t;
    $out = [];
    foreach (explode(',', $raw) as $m) {
        $m = trim($m);
        if ($m !== '' && !in_array($m, $out, true)) $out[] = $m;
    }
    return $out;
}

//  Normalise a set for storage: trimmed, de-duplicated, order preserved.
function lk_modules_csv(array $mods) {
    $out = [];
    foreach ($mods as $m) {
        $m = trim((string) $m);
        if ($m !== '' && !in_array($m, $out, true)) $out[] = $m;
    }
    return implode(',', $out);
}

function lk_set_module($key, $module) {
    try { db()->prepare("UPDATE lookup_types SET module=? WHERE type_key=? AND (module IS NULL OR module='')")->execute([$module, $key]); }
    catch (Throwable $e) {}
}

// ---------------------------------------------------------------------------
//  Every dropdown in the app, registered as an editable master list.
//
//  Each entry is [key, label, source constant, module]. The constant stays in
//  the code as the fallback (lk_options_or), so a list an admin has never
//  touched still shows the shipped values, and deleting a list cannot break a
//  screen. Adding to this table is all it takes to make a dropdown editable.
// ---------------------------------------------------------------------------
function lk_module_lists() {
    return [
        // --- Sales -----------------------------------------------------------
        ['inquiry_source',      'Inquiry source',            INQUIRY_SOURCES,        'Sales'],
        ['inquiry_status',      'Inquiry status',            INQUIRY_STATUS,         'Sales'],
        ['quote_status',        'Quote status',              QUOTE_STATUS,           'Sales'],
        ['quote_location_type', 'Work location type',        QUOTE_LOCATION_TYPES,   'Sales'],
        ['payment_term',        'Payment term',              PAYMENT_TERMS,          'Sales'],
        ['quote_origin',        'Quote origin',              QUOTE_ORIGINS,          'Sales'],
        ['site_location_type',  'Site location type',        SITE_LOCATION_TYPES,    'Sales'],
        ['order_type',          'Order type',                ORDER_TYPES,            'Sales'],
        ['followup_kind',       'Follow-up point',           FOLLOWUP_KINDS,         'Sales'],
        ['template_kind',       'Template kind',             CRM_TEMPLATE_KINDS,     'Sales'],
        ['approval_match',      'Approval rule match',       APPROVAL_MATCH,         'Sales'],
        // --- Operations ------------------------------------------------------
        ['job_type',            TH('job') . ' type',         JOB_TYPES,              'Operations'],
        ['job_stage',           TH('job') . ' stage',        JOB_STAGES,             'Operations'],
        ['attendance_status',   'Attendance status',         ATT_STATUS,             'Operations'],
        ['charge_unit',         'Charge unit',               CHARGE_UNITS,           'Operations'],
        ['rate_type',           'Rate basis',                RATE_TYPES,             'Operations'],
        ['experience_level',    'Experience level',          EXP_LEVELS,             'Operations'],
        ['expense_head_type',   'Expense head type',         EXP_HEAD_TYPES,         'Operations'],
        ['travel_basis',        'Travel basis',              TRAVEL_BASIS,           'Operations'],
        // --- People / hiring -------------------------------------------------
        ['candidate_stage',     'Candidate stage',           CAND_STAGES,            'People'],
        ['candidate_source',    'Candidate source',          RECRUIT_CAND_SOURCES,   'People'],  // where a CANDIDATE came from (Job Portal, Referral…) — a hiring list, not the workforce-engagement list
        ['agency_type',         'Agency type',               AGENCY_TYPES,           'People'],
        ['asset_type',          'Asset type',                ASSET_TYPES,            'People'],
        ['roll_type',           'Whose roll',                ROLL_TYPES,             'People'],
        ['fee_status',          'Placement fee status',      FEE_STATUS,             'People'],
        //  Gate 2's core person specification. The ORDER of this list is the
        //  ranking the floor comparison uses (weakest first), which is why it is
        //  registered here like any other editable list rather than hard-wired:
        //  a workspace that works to NSQF bands, or that simply does not use
        //  "ITI", can re-order and re-word it, and rver_qual_rank() reads the
        //  same list it offers on the form.
        ['qualification_level', 'Qualification level',       defined('RVER_QUAL_ORDER') ? RVER_QUAL_ORDER : [], 'People'],
        ['requisition_type',    'Requisition type',          REQ_TYPES,              'People'],
        ['requisition_status',  'Requisition status',        REQ_STATUS,             'People'],
        ['req_sourcing_model',  'Sourcing model (cost)',     defined('REQ_SOURCING_MODELS') ? REQ_SOURCING_MODELS : [], 'People'],
        // Recruitment funnel lists. The forms already read these through
        // lk_options_or(), and the pipeline screen tells people they are
        // "configurable in Masters" — but they were never registered, so the
        // list did not exist to configure. Register them so that is true.
        ['drop_point',          'Drop point',                defined('RCC_DROP_POINTS')  ? RCC_DROP_POINTS  : [], 'People'],
        ['drop_reason',         'Drop reason',               defined('RCC_DROP_REASONS') ? RCC_DROP_REASONS : [], 'People'],
        // The recruitment forms' Department picker reads this (kept separate from
        // the org-wide "Department" list on purpose); it too was unregistered.
        ['hr_department',       'Hiring department',         defined('RCC_DEPARTMENTS')  ? RCC_DEPARTMENTS  : [], 'People'],
        // 1e — requisition form dropdowns that were hard-coded constants (not editable
        // in Masters). Registered so an admin can add/rename them, and the form now
        // reads them through lk_options_or().
        ['req_work_model',      'Work model (deployment)',   defined('REQ_WORK_MODELS') ? REQ_WORK_MODELS : [], 'People'],
        ['req_shift',           'Shift',                     defined('REQ_SHIFTS')      ? REQ_SHIFTS      : [], 'People'],
        ['req_rate_basis',      'Requisition rate basis',    defined('REQ_RATE_BASIS')  ? REQ_RATE_BASIS  : [], 'People'],
        ['projcosting_head',        'Costing head',              function_exists('pc_head_defaults') ? pc_head_defaults() : [], 'Money'],
        // --- Scheduling ------------------------------------------------------
        // The wording is yours; the behaviour is keyed on the code behind it, so
        // renaming "Continuous days" does not stop the working-day arithmetic.
        // defined() because these live in schedule.php: a list here naming a
        // constant from a file that did not load takes the whole app down on a
        // fatal, and a missing dropdown is a far smaller problem than that.
        ['engagement_type',     'Shape of engagement',       function_exists('engagement_types') ? engagement_types() : [], 'Operations'],
        ['pattern_kind',        'How a pattern repeats',     defined('PATTERN_KINDS') ? PATTERN_KINDS : [],       'Operations'],
        // --- Money -----------------------------------------------------------
        ['boss_status',         'Contract number status',        BOSS_STATUS,            'Money'],
        // --- Directory -------------------------------------------------------
        ['partner_status',      'Partner status',            STATUSES,               'Directory'],
        ['ownership',           'Ownership type',            OWNERSHIP,              'Directory'],
        ['address_type',        'Address type',              ADDRESS_TYPES,          'Directory'],
        ['registration_type',   'Registration type',         REG_TYPES,              'Directory'],
        ['relationship_type',   'Relationship type',         REL_TYPES,              'Directory'],
        ['po_type',             'Purchase order type',       PO_TYPES,               'Directory'],
        ['gst_state',           'GST state',                 GST_STATES,             'Directory'],
        //  Address dropdowns (owner, 29 Nov 2026). A city typed with "+ Add your city" is
        //  offered from then on without touching this list; the list is the starting set.
        ['address_city',        'City',                      defined('ADDR_CITIES') ? ADDR_CITIES : [],        'Directory'],
        ['metro_city',          'Metro city',                defined('ADDR_METRO_CITIES') ? ADDR_METRO_CITIES : [], 'Directory'],
        // --- Reporting -------------------------------------------------------
        ['report_category',     'Report category',           IDEMS_CATEGORIES,       'Reporting'],
        ['report_status',       'Report status',             IDEMS_STATUS,           'Reporting'],
        ['inspection_result',   'Inspection result',         IDEMS_RESULTS,          'Reporting'],
        ['release_status',      'Release status',            IDEMS_RELEASE,          'Reporting'],
        ['endorse_doc_type',    'Manufacturer record type',  ENDORSE_DOC_TYPES,      'Reporting'],
        ['endorse_status',      'Endorsement status',        ENDORSE_STATUS,         'Reporting'],
        ['endorse_decision',    'Endorsement decision',      ENDORSE_DECISION,       'Reporting'],
        ['phrase_category',     'Phrase category',           PHRASE_CATEGORIES,      'Reporting'],
        ['source_doc_type',     'Source document type',      SOURCE_DOC_TYPES,       'Reporting'],
        // T12 — where each document stands. An editable list, so a company adds
        // its own states (e.g. "under client review") without code.
        ['document_status',     'Document status',           DOCUMENT_STATUSES,      'Reporting'],
    ];
}
// Defaults for the document-status list — received from either side, awaited,
// not available, issued, and the review states. All editable under Masters.
const DOCUMENT_STATUSES = [
    'AWAITED_CLIENT'  => 'Awaited from client',
    'RECEIVED_CLIENT' => 'Received from client',
    'AWAITED_VENDOR'  => 'Awaited from vendor',
    'RECEIVED_VENDOR' => 'Received from vendor',
    'NOT_AVAILABLE'   => 'Not available',
    'UNDER_REVIEW'    => 'Under review',
    'APPROVED'        => 'Approved',
    'ISSUED'          => 'Issued',
    'SUPERSEDED'      => 'Superseded',
];
//  The two lists Operations AND Sales share (Business Unit, Product category) are
//  kept outside lk_module_lists() because either module brings them. They used to
//  be created only when boot() ran — and a company workspace that is merely
//  UPDATED never runs boot() unless lk_lists_pending() says a list is missing,
//  which looked at lk_module_lists() alone. So an updated workspace never got the
//  Product category list (owner, 2 Dec 2026, S-04 "not found" after the update).
//  One answer now, read by both: what is due here, and when.
function lk_ops_sales_lists() {
    $tenant = function_exists('current_tenant') && current_tenant() !== '';
    $opsOn  = !function_exists('licence_enabled') || licence_enabled('operations');
    $salesOn = function_exists('licence_enabled') && licence_enabled('sales');
    if ($tenant && !$opsOn && !$salesOn) return [];
    return [
        ['sbu', 'Business Unit', OPS_SBUS, $opsOn ? 'Operations' : 'Sales'],
        //  Tagged with the module that brought it, so a Sales-only company's list is
        //  not pruned as "Operations off" and then found missing on every request.
        ['product', 'Product category', defined('PRODUCT_CATS') ? PRODUCT_CATS : [], $opsOn ? 'Operations' : 'Sales'],
    ];
}
function lk_register_module_lists() {
    // On a hosted workspace, do not even materialise the dropdown lists for a
    // module the plan does not include — so a recruitment copy never carries the
    // inspection, sales or finance lists, in the database or on the Masters screen.
    // The control / single-business install (no tenant) keeps every list.
    $tenant = function_exists('current_tenant') && current_tenant() !== '';
    $groupModule = ['Operations' => 'operations', 'Money' => 'money', 'Reporting' => 'reporting', 'Sales' => 'sales'];
    foreach (lk_module_lists() as [$key, $label, $map, $module]) {
        if ($tenant && isset($groupModule[$module]) && function_exists('licence_enabled') && !licence_enabled($groupModule[$module]))
            continue;
        lk_ensure_type_map($key, $label, $map, $module);
        // back-fill values added to the shipped list after this install was set up
        lk_ensure_values_from_map($key, $map);
    }
    // BUSINESS UNIT. A company workspace never got this list — only the control
    // install's first seed made it — so Masters had no "Business Unit" to edit
    // even in a company that bought Operations (owner, test book MOD-ADM step 3),
    // while every form quietly fell back to the built-in values. Sales uses it
    // too (approval levels per business unit), so either module brings it.
    $opsOn = !function_exists('licence_enabled') || licence_enabled('operations');
    foreach (lk_ops_sales_lists() as [$k, $lbl, $map, $mod]) lk_ensure_type_map($k, $lbl, $map, $mod);
    // PRODUCT CATEGORY. The same gap: a company workspace had no "Product category" list
    // in Masters, so the call form used the built-in values and the "Usual discipline(s)
    // for each product category" box (on that list's page) never appeared — owner,
    // 1 Dec 2026, S-04 "Nothing found". Same codes as the built-in values, so every call
    // and quotation already saved keeps its category.
    // Lists that already existed get their module tag too, so nothing is unfiled.
    foreach ([
        'sbu'=>($opsOn ? 'Operations' : 'Sales'), 'region'=>'Operations', 'product'=>'Operations', 'product_category'=>'Operations',
        'inspection_type'=>'Operations', 'engagement_pattern'=>'Operations',
        'activity'=>'Operations', 'credit_type'=>'Money', 'credit_direction'=>'Money',
        'expense_heading'=>'Money', 'reporting_frequency'=>'Operations', 'avail_status'=>'Operations',
        'leave_type'=>'People', 'day_code'=>'People', 'department'=>'People', 'designation'=>'People',
        'trade'=>'People', 'skill'=>'People', 'client_type'=>'Directory', 'industry'=>'Directory',
        'quote_lost_reason'=>'Sales', 'next_action'=>'Sales',
    ] as $k => $m) lk_set_module($k, $m);
}
// Back-fill all coded values from a [code=>label] map into an existing type.
function lk_ensure_values_from_map($typeKey, $map) {
    if (!lk_type($typeKey)) return;
    foreach ($map as $code => $label) lk_ensure_value($typeKey, $code, $label);
}
// Ensure a single coded value exists in an existing type (safe on upgrades).
function lk_ensure_value($typeKey, $code, $label) {
    $t = lk_type($typeKey);
    if (!$t) return;
    $exists = ops_val("SELECT COUNT(*) FROM lookup_values WHERE type_id=? AND code=?", [$t['id'], $code]);
    if (!$exists) lk_add_value($t['id'], null, $code, $label, 90);
}

// Create a lookup type + flat values only if it doesn't exist yet (safe on upgrades).
// Rename a shipped list (and its key) in place, keeping every value and every
// record that points at it. No-op once done, and never clobbers an existing key.
function lk_rename_type($oldKey, $newKey, $newLabel) {
    if (!lk_type($oldKey) || lk_type($newKey)) return;
    db()->prepare("UPDATE lookup_types SET type_key=?, label=? WHERE type_key=?")->execute([$newKey, $newLabel, $oldKey]);
}
// Remove a list that has been superseded by another source of the same values.
function lk_drop_type($key) {
    $t = lk_type($key);
    if (!$t) return;
    db()->prepare("DELETE FROM lookup_values WHERE type_id=?")->execute([$t['id']]);
    db()->prepare("DELETE FROM lookup_types WHERE id=?")->execute([$t['id']]);
}
function lk_ensure_type($key, $label, $values) {
    if (lk_type($key)) return;
    if ((int)ops_val("SELECT COUNT(*) FROM lookup_types") === 0) return; // fresh install: lk_seed handles it
    $tid = lk_add_type($key, $label, null, 0, 50);
    $so = 0;
    foreach ($values as $v) lk_add_value($tid, null, '', $v, $so++);
}

// Activity values grouped by their parent Business Unit code — for the Business Unit→Activity picker.
function activity_options_by_sbu() {
    $act = lk_type('activity');
    if (!$act) return [];
    $out = [];
    foreach (lk_all_values($act['id']) as $v) {
        $parent = $v['parent_value_id'] ? lk_value($v['parent_value_id']) : null;
        if (!$parent) continue;
        $code = $parent['code'] !== '' ? $parent['code'] : (string)$parent['id'];
        $out[$code][] = ['id' => (int)$v['id'], 'label' => $v['label']];
    }
    return $out;
}

// Rename a stored list heading, but only when it still reads exactly as it was
// shipped — so a company that has already chosen its own word keeps it.
function lk_rename_type_label($key, $from, $to) {
    try {
        db()->prepare("UPDATE lookup_types SET label=? WHERE type_key=? AND label=?")
            ->execute([$to, $key, $from]);
    } catch (Throwable $e) { /* pre-migration schema — nothing to rename yet */ }
}

// Same, for one value inside a list. The stored code is left untouched — it is
// what the rest of the app matches on.
function lk_rename_value_label($typeKey, $from, $to) {
    try {
        db()->prepare("UPDATE lookup_values SET label=? WHERE label=? AND type_id IN (SELECT id FROM lookup_types WHERE type_key=?)")
            ->execute([$to, $from, $typeKey]);
    } catch (Throwable $e) { /* pre-migration schema — nothing to rename yet */ }
}

// ---- Seed system lists (from the old fixed choice lists) + demo hierarchies -
// A hosted CLIENT workspace does not want the inspection company's 40 starter
// lists — but it should not open to a BLANK "0 lists" Masters screen either, with
// its designation and source dropdowns silently falling back to inspection-shaped
// defaults (Inspector, Engineer, Sub-contractor…). Instead it gets a small,
// correctly-worded starter set matched to its plan: a recruitment/people plan gets
// hiring-shaped lists (recruiter designations, real candidate sources); any other
// plan gets the generic business lists. Everything stays fully editable, and the
// "cleared on purpose" opt-out is honoured exactly as on the control install.
const RECRUIT_DESIGNATIONS = [
    'RECRUITER'=>'Recruiter', 'SR_RECRUITER'=>'Sr. Recruiter',
    'TA_SPECIALIST'=>'Talent Acquisition Specialist', 'SOURCING_SPECIALIST'=>'Sourcing Specialist',
    'TEAM_LEAD'=>'Team Lead — Recruitment', 'RECRUITMENT_MANAGER'=>'Recruitment Manager',
    'ACCOUNT_MANAGER'=>'Account Manager', 'BD_EXECUTIVE'=>'Business Development Executive',
    'HR_EXECUTIVE'=>'HR Executive', 'HR_MANAGER'=>'HR Manager',
    'OPERATIONS_EXECUTIVE'=>'Operations Executive', 'DIRECTOR'=>'Director', 'OTHER'=>'Other',
];
const RECRUIT_DEPARTMENTS = [
    'TALENT_ACQUISITION'=>'Recruitment / Talent Acquisition', 'SOURCING'=>'Sourcing',
    'ACCOUNT_MANAGEMENT'=>'Account Management', 'BUSINESS_DEVELOPMENT'=>'Business Development',
    'HR_COMPLIANCE'=>'HR & Compliance', 'OPERATIONS'=>'Operations',
    'FINANCE'=>'Finance & Accounts', 'MANAGEMENT'=>'Management',
];
const RECRUIT_CAND_SOURCES = [
    'JOB_PORTAL'=>'Job Portal (Naukri / Indeed)', 'LINKEDIN'=>'LinkedIn',
    'REFERRAL'=>'Employee Referral', 'CAREER_PAGE'=>'Career Page / Website',
    'WALK_IN'=>'Walk-in', 'CONSULTANT'=>'Consultant / Vendor', 'SOCIAL_MEDIA'=>'Social Media',
    'DATABASE'=>'Internal Database', 'CAMPUS'=>'Campus / Institute', 'OTHER'=>'Other',
];

// The compact starter lists a hosted client workspace opens with, chosen by plan:
// a recruitment / people plan (People & hiring on, field operations off) gets the
// hiring-shaped lists; any other plan gets the generic business lists. Pure — no
// database writes — so it can be reasoned about and tested on its own.
function lk_client_starter_lists() {
    $recruit = function_exists('licence_enabled')
        && licence_enabled('hr') && !licence_enabled('operations') && !licence_enabled('reporting');
    // NB: candidate_source is a module list (registered by lk_register_module_lists
    // from RECRUIT_CAND_SOURCES), so it is intentionally NOT duplicated here.
    return $recruit ? [
        ['designation',      'Designation',       RECRUIT_DESIGNATIONS],
        ['department',       'Department',        RECRUIT_DEPARTMENTS],
        ['leave_type',       'Leave type',        LEAVE_TYPES],
        ['day_code',         'Day / office code', DAY_CODES],
    ] : [
        ['designation', 'Designation',       DESIGNATIONS],
        ['department',  'Department',        DEPARTMENTS],
        ['leave_type',  'Leave type',        LEAVE_TYPES],
        ['day_code',    'Day / office code', DAY_CODES],
    ];
}

// Replace a list's values with $new ONLY when it still holds exactly the shipped
// default $oldDefault (compared by code) — i.e. it has not been touched. So a
// workspace seeded on an older build with the inspection defaults gets the right
// content, while a workspace that customised its list is never clobbered.
function lk_replace_if_default($typeKey, array $oldDefault, array $new) {
    $t = lk_type($typeKey);
    if (!$t) return false;
    try { $rows = ops_all("SELECT code FROM lookup_values WHERE type_id=?", [$t['id']]); }
    catch (Throwable $e) { return false; }
    $have = array_values(array_filter(array_map(fn($r) => (string) $r['code'], $rows), fn($c) => $c !== ''));
    sort($have);
    $want = array_keys($oldDefault); sort($want);
    if ($have !== $want) return false;                 // customised / already fixed → leave it
    try {
        db()->prepare("DELETE FROM lookup_values WHERE type_id=?")->execute([$t['id']]);
        $so = 0; foreach ($new as $code => $label) lk_add_value($t['id'], null, $code, $label, $so++);
    } catch (Throwable $e) { return false; }
    return true;
}

// A recruitment workspace created on an OLDER build was seeded with the inspection
// company's people lists (Inspector, Engineer, Lead Inspector… as designations;
// Quality / Inspection / NDT… as departments). This corrects that content in
// place for a recruitment-plan hosted workspace, but only where the list is still
// the untouched shipped inspection default (so a customer's own edits are kept).
// Runs at boot, which re-runs after any code upload (the schema fingerprint), so
// existing workspaces are corrected without any manual step.
function lk_fix_recruitment_content() {
    if (!function_exists('current_tenant') || current_tenant() === '') return;
    if (!(function_exists('licence_enabled') && licence_enabled('hr')
        && !licence_enabled('operations') && !licence_enabled('reporting'))) return;   // recruitment plan only
    lk_replace_if_default('designation',      DESIGNATIONS,  RECRUIT_DESIGNATIONS);
    lk_replace_if_default('department',       DEPARTMENTS,   RECRUIT_DEPARTMENTS);
    if (defined('CAND_SOURCES')) lk_replace_if_default('candidate_source', CAND_SOURCES, RECRUIT_CAND_SOURCES);
}

// The recruitment-agency default value set for a list, if it has one. Powers the
// manual "Use recruitment defaults" button — so an admin can put a list right even
// when it was edited (which the automatic, only-if-untouched fix deliberately skips).
function lk_recruit_default_for($key) {
    $map = [
        'department'       => RECRUIT_DEPARTMENTS,
        'designation'      => RECRUIT_DESIGNATIONS,
        'candidate_source' => defined('RECRUIT_CAND_SOURCES') ? RECRUIT_CAND_SOURCES : [],
    ];
    $d = $map[(string) $key] ?? null;
    return (is_array($d) && $d) ? $d : null;
}
// Force a list to a value set (admin-initiated). Returns the number of values set.
function lk_reset_values($typeKey, array $values) {
    $t = lk_type($typeKey); if (!$t) return 0;
    try {
        db()->prepare("DELETE FROM lookup_values WHERE type_id=?")->execute([(int) $t['id']]);
        $so = 0; foreach ($values as $code => $label) lk_add_value($t['id'], null, (string) $code, (string) $label, $so++);
    } catch (Throwable $e) { return 0; }
    return count($values);
}

// Seed the compact starter set for a hosted client workspace (see the note above).
function lk_seed_client_starter() {
    $cleared = ''; try { $cleared = (string) setting_get('masters_seeded', ''); } catch (Throwable $e) {}
    if ($cleared === '1') return;                                            // cleared on purpose → stay cleared
    if ((int) ops_val("SELECT COUNT(*) FROM lookup_types") > 0) return;      // already has lists → nothing to do
    $lists = lk_client_starter_lists();
    $so = 0;
    foreach ($lists as [$key, $label, $map]) {
        if (lk_type($key)) continue;
        $tid = lk_add_type($key, $label, null, 1, $so++);
        $vso = 0;
        foreach ($map as $code => $vlabel) lk_add_value($tid, null, $code, $vlabel, $vso++);
        if (function_exists('lk_set_module')) lk_set_module($key, 'People');
    }
}

function lk_seed() {
    // A fresh CLIENT workspace gets a small, plan-appropriate starter set (not the
    // inspection company's full catalogue, and not a blank screen) — see the note
    // above lk_seed_client_starter(). Only the control / single-business install
    // gets the full inspection starter lists below.
    if (function_exists('current_tenant') && current_tenant() !== '') { lk_seed_client_starter(); return; }
    // Once the master lists have been cleared ON PURPOSE (Settings → Clear
    // records), they stay cleared. Without this the very next page load re-seeds
    // every starter + demo list, so the delete looked as though it had done
    // nothing. Forms fall back to their built-in defaults via lk_options_or(),
    // so the app is still usable with the lists empty.
    $cleared = ''; try { $cleared = (string)setting_get('masters_seeded', ''); } catch (Throwable $e) {}
    if ($cleared === '1') return;
    if ((int)ops_val("SELECT COUNT(*) FROM lookup_types") > 0) return;
    // system (flat) lists — become editable, keep the same codes so logic still works
    $system = [
        ['sbu','Business Unit', OPS_SBUS], ['region','Region', OPS_REGIONS], ['product','Product category', PRODUCT_CATS],
        ['credit_type','Credit type', CREDIT_TYPES], ['credit_direction','Credit direction', CREDIT_DIRECTIONS],
        ['reporting_frequency','Reporting frequency', REPORT_FREQ], ['attendance_status','Attendance status', ATT_STATUS],
        ['experience_level','Experience level', EXP_LEVELS], ['rate_type','Rate type', RATE_TYPES],
        ['boss_status','Contract status', BOSS_STATUS], ['client_type','Client type', CLIENT_TYPES],
        ['industry','Industry', INDUSTRIES], ['ownership','Ownership type', OWNERSHIP], ['partner_status','Partner status', STATUSES], ['department','Department', DEPARTMENTS], ['designation','Designation', DESIGNATIONS],
        ['leave_type','Leave type', LEAVE_TYPES], ['day_code','Day / office code', DAY_CODES],
    ];
    $so = 0;
    foreach ($system as [$key, $label, $map]) {
        $tid = lk_add_type($key, $label, null, 1, $so++);
        $vso = 0;
        foreach ($map as $code => $vlabel) lk_add_value($tid, null, $code, $vlabel, $vso++);
    }
    // demo hierarchy 1: Activity under Business Unit (the scenario you raised)
    $sbu = lk_type('sbu');
    $activity = lk_add_type('activity', 'Activity code', $sbu['id'], 0, $so++);
    $sbuVals = [];
    foreach (lk_root_values($sbu['id']) as $v) $sbuVals[$v['code']] = $v['id'];
    if (isset($sbuVals['IND'])) { lk_add_value($activity, $sbuVals['IND'], '', 'Vendor Inspection', 0); lk_add_value($activity, $sbuVals['IND'], '', 'Stage Inspection', 1); lk_add_value($activity, $sbuVals['IND'], '', 'Final Inspection', 2); }
    if (isset($sbuVals['OGC'])) { lk_add_value($activity, $sbuVals['OGC'], '', 'Welding Inspection', 0); lk_add_value($activity, $sbuVals['OGC'], '', 'NDT Witness', 1); }

    // deputation type (flat list)
    $dep = lk_add_type('engagement_pattern', 'Engagement pattern', null, 0, $so++);
    foreach (['Daily (single day)', 'Multiple days', 'Continuous days', 'Monthly (planned maintenance)'] as $i => $d) lk_add_value($dep, null, '', $d, $i);
    // inspection types + deliverables (coded flat lists)
    $it = lk_add_type('inspection_type', 'Type of inspection', null, 0, $so++);
    $i = 0; foreach (INSPECTION_TYPES as $code => $lab) lk_add_value($it, null, $code, $lab, $i++);
    $eh = lk_add_type('expense_heading', 'Expense heading', null, 0, $so++);
    $i = 0; foreach (EXPENSE_HEADINGS as $code => $lab) lk_add_value($eh, null, $code, $lab, $i++);
    lk_seed_trade_skill();
}

// ---- Type helpers ----------------------------------------------------------
function lk_add_type($key, $label, $parentTypeId = null, $isSystem = 0, $sort = 0) {
    db()->prepare("INSERT INTO lookup_types (type_key,label,parent_type_id,is_system,sort_order,created_at) VALUES (?,?,?,?,?,?)")
        ->execute([$key, $label, $parentTypeId, $isSystem, $sort, date('c')]);
    return db()->lastInsertId();
}
function lk_add_value($typeId, $parentValueId, $code, $label, $sort = 0) {
    db()->prepare("INSERT INTO lookup_values (type_id,parent_value_id,code,label,sort_order,active,created_at) VALUES (?,?,?,?,?,1,?)")
        ->execute([$typeId, $parentValueId, $code, $label, $sort, date('c')]);
    return db()->lastInsertId();
}
function lk_types() { return ops_all("SELECT * FROM lookup_types ORDER BY sort_order, label"); }

// ---------------------------------------------------------------------------
//  Masters screen — group dropdown lists by module, and hide the lists that
//  belong to a module this install did not buy. A Recruitment-only copy then
//  shows only the recruitment/people + core lists, not the inspection, sales,
//  operations and money lists that made the screen so long. Nothing is deleted:
//  lists for switched-off modules are simply collapsed out of the way.
// ---------------------------------------------------------------------------

// The display "module" tag on a list -> the licence PRODUCT_MODULES key that
// owns it. Only a small, explicit set of tags is CORE (always shown): the
// people/recruitment lists, the shared directory lists, and the untagged /
// general ones. Every other tag — including the many raw internal tags the
// inspection, vendor, NCR, CAPA, audit, expediting and reporting modules use
// (idems, ncr, vendor, …) — is module-specific and must be tucked away on a
// plan that doesn't include it, NOT shown as if it were core.
function lk_module_product_key($tag) {
    $t = strtolower(trim((string) $tag));
    static $core = ['' => 1, 'admin' => 1, 'general' => 1, 'core' => 1, 'directory' => 1, 'setup' => 1];
    static $mod  = [
        'people' => 'hr', 'recruitment' => 'hr', 'hr' => 'hr', 'hiring' => 'hr',
        'sales' => 'sales', 'crm' => 'sales', 'leads' => 'sales',
        'money' => 'money', 'finance' => 'money', 'billing' => 'money',
        'operations' => 'operations', 'reporting' => 'reporting',
    ];
    if (isset($core[$t])) return 'admin';
    if (isset($mod[$t]))  return $mod[$t];
    // Any other tag is a module-specific list from a feature this workspace may
    // not have (idems, ncr, vendor, expediting, audit, …). Treat it as non-core
    // so a narrow plan collapses it into "modules not in this plan" instead of
    // showing another trade's lists. On a full install every module is on, so
    // these still show there.
    return 'operations';
}

// Is the module that owns this group switched on for this install?
function lk_group_enabled($tag) {
    if (!function_exists('licence_enabled')) return true;
    return licence_enabled(lk_module_product_key($tag));
}

// Remove the dropdown lists a hosted workspace accumulated for modules its plan
// does not include — so a recruitment copy is not carrying the inspection,
// vendor, NCR, CAPA, audit and reporting lists in its database or on Masters.
// Only runs inside a hosted workspace (never the control / single-business
// install), only removes lists tagged to a switched-OFF module, and is
// self-healing: if that module is later enabled, its own setup re-creates the
// list on the next boot. Untagged / core / people / directory lists are kept.
function lk_prune_offplan_lists() {
    if (!function_exists('current_tenant') || current_tenant() === '') return;
    if (!function_exists('licence_enabled')) return;
    try { $rows = ops_all("SELECT id, module FROM lookup_types WHERE module IS NOT NULL AND module <> ''"); }
    catch (Throwable $e) { return; }
    foreach ($rows as $t) {
        //  R-18 — A LIST IS PRUNED ONLY WHEN EVERY GROUP IT BELONGS TO IS OFF.
        //
        //  This read one value and deleted on it. With a set, asking "is the
        //  first group off?" would delete a list that is still in daily use
        //  under its second group — and this function DELETES, so the safe
        //  direction is the only acceptable one: keep it if ANY group is on.
        $mods = lk_modules_of($t);
        if (!$mods) continue;                                  // untagged → keep
        $anyOn = false;
        foreach ($mods as $m) if (lk_group_enabled($m)) { $anyOn = true; break; }
        if ($anyOn) continue;                                  // still in use somewhere → keep
        try {
            db()->prepare("DELETE FROM lookup_values WHERE type_id=?")->execute([(int) $t['id']]);
            db()->prepare("DELETE FROM lookup_types  WHERE id=?")->execute([(int) $t['id']]);
        } catch (Throwable $e) { /* referenced or locked — leave it, the screen still collapses it */ }
    }
}

// ---------------------------------------------------------------------------
//  IS A REGISTERED MASTER LIST MISSING FROM THIS INSTALL?
//
//  Adding a row to lk_module_lists() creates the list on a FRESH install and on
//  any install whose boot() runs — but a live workspace that is merely upgraded
//  never re-seeds: index.php probes for a missing table or column, finds none,
//  and runs migrate_all(), which is DDL only. So a list added in a later build
//  silently never arrived: it was absent from Masters, could not be edited, and
//  a screen that offered a link to it answered 404. R-23 found this through the
//  qualification-level list, but it was never specific to that list.
//
//  index.php's own pattern for exactly this case is a self-cancelling check that
//  throws, which runs the idempotent boot() once and clears itself — the same
//  shape as file_columns_pending() and deliverables_pending(). This is that
//  check, and it is deliberately asked of the registry rather than of one list,
//  so every future addition is covered without touching index.php again.
//
//  THE LOOP THIS MUST NOT CAUSE. lk_ensure_type_map() legitimately declines to
//  create a list — before the base lists exist at all, and for a module a hosted
//  plan excludes (lk_prune_offplan_lists() would delete it again on the very
//  next boot). Reporting such a list as "pending" would make every request throw
//  and re-boot for ever. So the same two conditions are applied here, and the
//  answer is false unless boot() would really create the list.
// ---------------------------------------------------------------------------
function lk_lists_pending() {
    try {
        //  Before the base lists exist, this is a fresh install: lk_seed() owns
        //  it, and nothing is "pending an upgrade".
        if ((int) ops_val("SELECT COUNT(*) FROM lookup_types") === 0) return false;
        $have = [];
        foreach (ops_all("SELECT type_key FROM lookup_types") as $r) $have[(string) $r['type_key']] = true;
        $tenant = function_exists('current_tenant') && current_tenant() !== '';
        foreach (lk_module_lists() as [$key, , $map, $module]) {
            if (isset($have[$key])) continue;
            //  An empty shipped list has nothing to create.
            if (!is_array($map) || !$map) continue;
            //  A module this plan excludes: boot() would not create it, and the
            //  pruner would remove it if it did.
            if ($tenant && $module !== '' && function_exists('lk_group_enabled')
                && !lk_group_enabled($module)) continue;
            return true;
        }
        //  Business Unit and Product category: due wherever lk_ops_sales_lists() says.
        foreach (lk_ops_sales_lists() as [$key, , $map]) if (!isset($have[$key]) && is_array($map) && $map) return true;
    } catch (Throwable $e) { return false; }   // no lookup engine yet — not our call
    return false;
}

// A friendlier heading for each module group on the Masters screen.
function lk_module_group_label($tag) {
    static $m = [
        'People' => 'Recruitment & people', 'Directory' => 'Directory (clients, vendors, industry)',
        'Sales' => 'Sales & CRM', 'Operations' => 'Operations', 'Reporting' => 'Inspection reporting',
        'Money' => 'Money & billing',
    ];
    return $m[$tag] ?? ($tag !== '' ? $tag : 'General');
}

// All dropdown lists grouped by their module tag, in a sensible display order.
// Returns ['People' => [rows...], 'Directory' => [...], ...].
function lk_types_grouped() {
    $order = ['People', 'Directory', 'Sales', 'Operations', 'Reporting', 'Money', ''];
    $groups = [];
    //  R-18 — a list belongs to every group it names, so it is listed under each
    //  of them. A list with no group keeps its place under the blank heading.
    foreach (lk_types() as $t) {
        $mods = lk_modules_of($t);
        if (!$mods) { $groups[''][] = $t; continue; }
        foreach ($mods as $m) $groups[$m][] = $t;
    }
    uksort($groups, function ($a, $b) use ($order) {
        $ia = array_search($a, $order, true); $ib = array_search($b, $order, true);
        if ($ia === false) $ia = 900;
        if ($ib === false) $ib = 900;
        return $ia === $ib ? strcmp($a, $b) : $ia <=> $ib;
    });
    return $groups;
}

// --- Section 1 ("Records you keep") + Section 3 ("Extra fields") module gates.
// So a Recruitment-only copy also hides the inspection/money RECORD cards and
// the inspection custom-field form targets, not just the dropdown lists.

// Which licence module a Masters record card belongs to. Unlisted = core (shown).
function master_card_module($key) {
    static $m = [
        'inspectors' => 'operations', 'subcons' => 'operations', 'subcon-rates' => 'operations',
        'travel-modes' => 'operations', 'attendance' => 'operations', 'asset-register' => 'operations',
        'boss' => 'operations',   // BOSS numbers — an inspection-workflow master
        'office-expense-heads' => 'money', 'expense-heads' => 'money', 'credit-recon' => 'money',
    ];
    return $m[$key] ?? 'admin';
}
function master_card_shown($key) {
    return !function_exists('licence_enabled') || licence_enabled(master_card_module($key));
}

// Which licence module a custom-field form target belongs to (Section 3), so a
// recruitment copy offers Requisition / Candidate / Client-Vendor and hides the
// inspection Call / Job / Sample / Method targets.
function cf_target_module($entity) {
    static $m = [
        'call' => 'operations', 'job' => 'operations', 'partner' => 'admin',
        'sample' => 'reporting', 'method' => 'reporting', 'risk' => 'reporting',
        'decision_rule' => 'reporting', 'controlled_doc' => 'reporting', 'satisfaction' => 'operations',
        'requisition' => 'hr', 'candidate' => 'hr',
        //  The twelve forms that could not be tailored at all until now. The
        //  module decides whether the form's custom-field target is offered on
        //  a copy that has not bought that module — a Recruitment-only install
        //  should not be asked about invoices.
        'inspector' => 'operations', 'equipment' => 'reporting',
        'lead' => 'sales', 'opportunity' => 'sales',
        'complaint' => 'reporting', 'incident' => 'reporting',
        'ncr' => 'reporting', 'capa' => 'reporting', 'audit' => 'reporting',
        'invoice' => 'money', 'receipt' => 'money',
        'user' => 'admin',
    ];
    if (isset($m[$entity])) return $m[$entity];
    return function_exists('master_card_module') ? master_card_module($entity) : 'admin';
}
function cf_target_shown($entity) {
    return !function_exists('licence_enabled') || licence_enabled(cf_target_module($entity));
}
function lk_type($key) { return ops_one("SELECT * FROM lookup_types WHERE type_key=?", [$key]); }
function lk_type_by_id($id) { return $id ? ops_one("SELECT * FROM lookup_types WHERE id=?", [$id]) : null; }
function lk_root_types() { return ops_all("SELECT * FROM lookup_types WHERE parent_type_id IS NULL ORDER BY sort_order, label"); }

// ---- Value helpers ---------------------------------------------------------
function lk_root_values($typeId, $active = true) {
    return ops_all("SELECT * FROM lookup_values WHERE type_id=? AND parent_value_id IS NULL" . ($active ? " AND active=1" : "") . " ORDER BY sort_order, label", [$typeId]);
}
function lk_child_values($typeId, $parentValueId, $active = true) {
    return ops_all("SELECT * FROM lookup_values WHERE type_id=? AND parent_value_id=?" . ($active ? " AND active=1" : "") . " ORDER BY sort_order, label", [$typeId, $parentValueId]);
}
function lk_all_values($typeId) { return ops_all("SELECT * FROM lookup_values WHERE type_id=? ORDER BY sort_order, label", [$typeId]); }
function lk_value($id) { return $id ? ops_one("SELECT * FROM lookup_values WHERE id=?", [$id]) : null; }

// Editable map for the old fixed dropdowns: use lookup values if present, else the constant.
// Cached per request: this is called inside table loops (one label lookup per
// row), so without the cache a 200-row list would run 400 queries.
function lk_options_or($key, $const) {
    // Per-request cache, but ONLY for as long as the database it was read from
    // is still the current one — see trade_options() above. Without the epoch
    // key, entering a second company in one request serves the first company's
    // master values.
    static $cache = [], $at = -1;
    if ($at !== db_epoch()) { $cache = []; $at = db_epoch(); }
    if (array_key_exists($key, $cache)) return $cache[$key] ?: $const;
    $t = lk_type($key);
    if (!$t) { $cache[$key] = null; return $const; }
    $out = [];
    foreach (lk_root_values($t['id']) as $r) $out[$r['code'] !== '' ? $r['code'] : $r['id']] = $r['label'];
    $cache[$key] = $out ?: null;
    return $out ?: $const;
}

// Module 01 — where a dropdown's values are actually stored. A curated, verified
// map of lookup key → [table, column, const-fallback], for the lists that back a
// single clean code column on a real register. Used to answer "is this value safe
// to remove?" (a usage count) and to detect a stored code no dropdown recognises.
// Read-only; conservative (only 1:1 mappings we are sure of).
function lk_usage_map() {
    return [
        'quote_status'            => ['table' => 'quotations',      'col' => 'status',           'const' => defined('QUOTE_STATUS') ? QUOTE_STATUS : []],
        'inquiry_status'          => ['table' => 'crm_inquiries',   'col' => 'status',           'const' => defined('INQUIRY_STATUS') ? INQUIRY_STATUS : []],
        'inquiry_source'          => ['table' => 'crm_inquiries',   'col' => 'source',           'const' => defined('INQUIRY_SOURCES') ? INQUIRY_SOURCES : []],
        'lead_source'            => ['table' => 'leads',            'col' => 'source',           'const' => defined('LEAD_SOURCES') ? LEAD_SOURCES : []],
        'vendor_approval_status'  => ['table' => 'vendor_profiles',  'col' => 'approval_status',  'const' => []],
        'vendor_type'             => ['table' => 'vendor_profiles',  'col' => 'vendor_type',      'const' => []],
        'vendor_risk_class'       => ['table' => 'vendor_profiles',  'col' => 'risk_class',       'const' => []],
        'vendor_product_category' => ['table' => 'vendor_profiles',  'col' => 'product_category', 'const' => []],
    ];
}

// How many records currently store this value's code. null = this list is not in
// the usage map (so "unknown", never shown as 0-and-safe). Best-effort.
function lk_value_usage($key, $code) {
    $m = lk_usage_map()[$key] ?? null;
    if (!$m || (string)$code === '') return null;
    try { return (int)ops_val("SELECT COUNT(*) FROM {$m['table']} WHERE {$m['col']}=?", [$code]); }
    catch (Throwable $e) { return null; }
}

// Records whose stored code exists in no option of its list (nor the const
// fallback) — they render as a raw code to everyone. Summed across the usage map.
function lk_dangling_total() {
    $total = 0;
    foreach (lk_usage_map() as $key => $m) {
        $valid = array_map('strval', array_keys(lk_options_or($key, $m['const'])));
        if (!$valid) continue;
        try {
            $ph = implode(',', array_fill(0, count($valid), '?'));
            $total += (int)ops_val("SELECT COUNT(*) FROM {$m['table']} WHERE COALESCE({$m['col']},'')<>'' AND {$m['col']} NOT IN ($ph)", $valid);
        } catch (Throwable $e) { /* table not present on this install — skip */ }
    }
    return $total;
}

// The chain of types from root to this leaf type (for cascading render).
function lk_chain($typeId) {
    $chain = []; $t = lk_type_by_id($typeId); $guard = 0;
    while ($t && $guard++ < 10) { array_unshift($chain, $t); $t = $t['parent_type_id'] ? lk_type_by_id($t['parent_type_id']) : null; }
    return $chain;
}
// "Candles › Soy wax › Premium" for a stored leaf value id.
function lk_value_path($valueId) {
    $labels = []; $v = lk_value($valueId); $guard = 0;
    while ($v && $guard++ < 10) { array_unshift($labels, $v['label']); $v = $v['parent_value_id'] ? lk_value($v['parent_value_id']) : null; }
    return implode(' › ', $labels);
}

// ---- Custom fields ---------------------------------------------------------
function custom_fields_for($entity, $activeOnly = true) {
    return ops_all("SELECT * FROM custom_fields WHERE entity=?" . ($activeOnly ? " AND active=1" : "") . " ORDER BY sort_order, id", [$entity]);
}
function custom_values_map($entity, $recordId) {
    $out = [];
    foreach (ops_all("SELECT * FROM custom_values WHERE entity=? AND record_id=?", [$entity, $recordId]) as $r) {
        $out[$r['field_key']] = $r;
    }
    return $out;
}
function custom_save($entity, $recordId, $post) {
    $pdo = db();
    foreach (custom_fields_for($entity) as $f) {
        $key = 'cf_' . $f['field_key'];
        $val = trim((string)($post[$key] ?? ''));
        $pdo->prepare("DELETE FROM custom_values WHERE entity=? AND record_id=? AND field_key=?")->execute([$entity, $recordId, $f['field_key']]);
        if ($val === '') continue;
        if (in_array($f['field_type'], ['select', 'dependent'], true)) {
            $pdo->prepare("INSERT INTO custom_values (entity,record_id,field_key,value_id,created_at) VALUES (?,?,?,?,?)")
                ->execute([$entity, $recordId, $f['field_key'], (int)$val, date('c')]);
        } else {
            $pdo->prepare("INSERT INTO custom_values (entity,record_id,field_key,value_text,created_at) VALUES (?,?,?,?,?)")
                ->execute([$entity, $recordId, $f['field_key'], $val, date('c')]);
        }
    }
}
function custom_display($entity, $recordId) {
    $vals = custom_values_map($entity, $recordId); $out = [];
    foreach (custom_fields_for($entity) as $f) {
        $v = $vals[$f['field_key']] ?? null;
        if (!$v) continue;
        if (in_array($f['field_type'], ['select', 'dependent'], true)) $disp = lk_value_path($v['value_id']);
        else $disp = $v['value_text'];
        if ($disp !== '' && $disp !== null) $out[] = ['label' => $f['label'], 'value' => $disp];
    }
    return $out;
}

// ---- Show a list on a form (the one-step "which form?" answer) -------------
//  Making a list and putting it on a form used to be two separate journeys:
//  create it under Masters, then walk over to Custom fields and add a dropdown
//  that points back at it. These helpers fold that into one tick-box, so an
//  admin says "show this list on the Call form" while they are making the list.
//
//  The everyday three (Call, Job, Client/Vendor) are shown up front; every other
//  form that can carry custom fields is grouped behind "More forms…", so the
//  quick path stays quick but nothing is out of reach. This is the same universe
//  of forms the Custom fields screen offers, kept in step from one place.
function lk_form_target_groups() {
    $th = fn($k, $fallback) => function_exists('TH') ? TH($k) : $fallback;
    // Only offer form targets whose owning module is switched ON for this
    // company. A Recruitment company therefore never sees the Inspection Call /
    // Deputation / Sample / Test-method / etc. forms it will never use — only
    // Requisition, Candidate, Client/Vendor and its own custom forms.
    $show = fn($en) => !function_exists('cf_target_shown') || cf_target_shown($en);
    $groups = [
        'Everyday forms' => array_filter([
            'call'    => $show('call')    ? $th('call', 'Call') : null,
            'job'     => $show('job')     ? $th('job',  'Job') : null,
            'partner' => $show('partner') ? 'Client / Vendor' : null,
        ]),
        'Operations & compliance' => array_filter([
            'sample'         => $show('sample')         ? 'Sample' : null,
            'method'         => $show('method')         ? 'Test method' : null,
            'risk'           => $show('risk')           ? 'Risk' : null,
            'decision_rule'  => $show('decision_rule')  ? 'Decision rule' : null,
            'controlled_doc' => $show('controlled_doc') ? 'Controlled document' : null,
            'satisfaction'   => $show('satisfaction')   ? 'Satisfaction survey' : null,
        ]),
        'People & hiring' => array_filter([
            'requisition' => $show('requisition') ? $th('requisition', 'Requisition') : null,
            'candidate'   => $show('candidate')   ? $th('candidate',   'Candidate') : null,
        ]),
    ];
    // Master-record forms (Inspectors, Agencies, …). Skip any that are edited
    // elsewhere (a 'goto' card) — their own form isn't the live editor, so a
    // field added there would never show — and any whose owning module is off.
    if (function_exists('ops_masters')) {
        $m = [];
        foreach (ops_masters() as $mk => $mc) {
            if (!empty($mc['goto'])) continue;
            if (function_exists('master_access_ok') && !master_access_ok($mc['access'] ?? '')) continue;
            if (function_exists('master_card_shown') && !master_card_shown($mk)) continue;   // off-module record — hide it
            $m[$mk] = $mc['label'] ?? ucfirst($mk);
        }
        if ($m) $groups['Master records'] = $m;
    }
    // Forms the company designed itself.
    if (function_exists('cforms_all')) {
        $c = [];
        foreach (cforms_all(false) as $cf) $c[$cf['slug']] = $cf['name'] ?? $cf['slug'];
        if ($c) $groups['Your custom forms'] = $c;
    }
    return array_filter($groups);   // drop any group the module filter emptied
}
// Group an arbitrary set of form entities under the SAME category names the
// "show on forms" ticks use, so the Custom fields form-picker and the Masters
// tick-list read as one design. Anything unrecognised falls under "Other".
function lk_entity_groups($entities, $labels = []) {
    $cat = [
        'call' => 'Everyday forms', 'job' => 'Everyday forms', 'partner' => 'Everyday forms',
        'sample' => 'Operations & compliance', 'method' => 'Operations & compliance',
        'risk' => 'Operations & compliance', 'decision_rule' => 'Operations & compliance',
        'controlled_doc' => 'Operations & compliance', 'satisfaction' => 'Operations & compliance',
        'requisition' => 'People & hiring', 'candidate' => 'People & hiring',
    ];
    $masters = function_exists('ops_masters') ? array_keys(ops_masters()) : [];
    $cforms  = function_exists('cform_slugs') ? cform_slugs() : [];
    $order = ['Everyday forms', 'Operations & compliance', 'People & hiring', 'Master records', 'Your custom forms', 'Other'];
    $groups = array_fill_keys($order, []);
    foreach ($entities as $en) {
        $g = $cat[$en]
           ?? (in_array($en, $masters, true) ? 'Master records'
              : (in_array($en, $cforms, true) ? 'Your custom forms' : 'Other'));
        $groups[$g][$en] = $labels[$en] ?? ucfirst($en);
    }
    return array_filter($groups); // drop empty groups
}
// Flat [entity => label] across every group — used for validation and labels.
function lk_form_targets() {
    $flat = [];
    foreach (lk_form_target_groups() as $forms) foreach ($forms as $k => $v) $flat[$k] = $v;
    return $flat;
}
// Render the "show on forms" tick-boxes: the everyday three up front, the rest
// folded behind "More forms…". $checked keys (any truthy value) pre-tick a box.
function lk_render_form_ticks($checked = []) {
    $groups = lk_form_target_groups();
    $everyday = $groups['Everyday forms'] ?? []; unset($groups['Everyday forms']);
    $box = function ($en, $lbl) use ($checked) {
        $c = !empty($checked[$en]) ? ' checked' : '';
        echo '<label class="chk" style="font-weight:400;margin:0 16px 4px 0"><input type="checkbox" name="forms[]" value="'
           . e($en) . '"' . $c . '> ' . e($lbl) . '</label>';
    };
    echo '<div style="display:flex;flex-wrap:wrap;align-items:center">';
    foreach ($everyday as $en => $lbl) $box($en, $lbl . ' form');
    echo '</div>';
    $more = array_filter($groups); // drop empty groups
    if (!$more) return;
    $openMore = false;
    foreach ($more as $forms) foreach ($forms as $en => $l) if (!empty($checked[$en])) $openMore = true;
    echo '<details' . ($openMore ? ' open' : '') . ' style="margin-top:6px">';
    echo '<summary style="cursor:pointer;font-size:13px" class="muted">More forms…</summary><div style="margin-top:8px">';
    foreach ($more as $gname => $forms) {
        echo '<div style="margin:8px 0 3px;font-weight:600;font-size:13px">' . e($gname) . '</div>';
        echo '<div style="display:flex;flex-wrap:wrap">';
        foreach ($forms as $en => $lbl) $box($en, $lbl);
        echo '</div>';
    }
    echo '</div></details>';
}
// The forms a list already shows on: any form carrying a dropdown/dependent
// custom field that points at this list. Returns [entity => label].
function lk_forms_for_type($typeId) {
    if (!$typeId) return [];
    $targets = lk_form_targets();
    $out = [];
    foreach (ops_all("SELECT DISTINCT entity FROM custom_fields WHERE lookup_type_id=? AND active=1", [$typeId]) as $r) {
        $en = $r['entity'];
        $out[$en] = $targets[$en] ?? ucfirst($en);
    }
    //  Lists the app's own forms read directly (not through a custom field).
    $builtIn = ['contact_buying_role' => ['partner_contact' => 'Client / vendor → Contacts']];
    $t = lk_type_by_id($typeId);
    foreach ($builtIn[$t['type_key'] ?? ''] ?? [] as $en => $lab) $out[$en] = $lab;
    return $out;
}
// Put a list on a form: add a dropdown custom field pointing at it, unless one
// already exists. A dependent (child) list becomes a cascading field on its own.
function lk_attach_to_form($entity, $type) {
    if (!$type) return;
    $exists = (int)ops_val("SELECT COUNT(*) FROM custom_fields WHERE entity=? AND lookup_type_id=?", [$entity, $type['id']]);
    if ($exists) { // re-activate a field that was switched off, keep saved data
        db()->prepare("UPDATE custom_fields SET active=1 WHERE entity=? AND lookup_type_id=?")->execute([$entity, $type['id']]);
        return;
    }
    $fieldType = $type['parent_type_id'] ? 'dependent' : 'select';
    $fkey = strtolower(trim(preg_replace('/[^a-zA-Z0-9_]+/', '_', $type['label']), '_'));
    // keep the key unique on this form so two lists with similar names don't clash
    if ((int)ops_val("SELECT COUNT(*) FROM custom_fields WHERE entity=? AND field_key=?", [$entity, $fkey]) > 0) {
        $fkey .= '_' . (int)$type['id'];
    }
    db()->prepare("INSERT INTO custom_fields (entity,field_key,label,field_type,lookup_type_id,required,sort_order,active,created_at)
                   VALUES (?,?,?,?,?,0,50,1,?)")
        ->execute([$entity, $fkey, $type['label'], $fieldType, $type['id'], date('c')]);
}
// Take a list off a form: switch the field off (data entered stays, just hides).
function lk_detach_from_form($entity, $typeId) {
    db()->prepare("UPDATE custom_fields SET active=0 WHERE entity=? AND lookup_type_id=?")->execute([$entity, $typeId]);
}
// Make the forms a list shows on match exactly the ticked set (add/remove).
function lk_sync_forms($type, $wanted) {
    if (!$type) return;
    // Only add/remove within the forms we actually offer as tick-boxes. A field
    // set up on some other form (via Custom fields) is left untouched.
    $known   = array_keys(lk_form_targets());
    $wanted  = array_values(array_intersect($wanted, $known));
    $current = array_values(array_intersect(array_keys(lk_forms_for_type($type['id'])), $known));
    foreach (array_diff($wanted, $current) as $en) lk_attach_to_form($en, $type);
    foreach (array_diff($current, $wanted) as $en) lk_detach_from_form($en, $type['id']);
}

// ---- Admin handlers (master-list & custom-field management) -----------------
function lk_admin($route, $method) {
    ops_require(is_master() || can('settings.manage'), 'Master lists need the "Manage system settings" tick.');
    $pdo = db();

    if ($route === 'lookups') {
        if ($method === 'POST') {
            $label = trim($_POST['label'] ?? '');
            $rawKey = trim($_POST['type_key'] ?? '');
            if ($rawKey === '') $rawKey = $label; // auto-derive the key from the name
            $key = trim(strtolower(preg_replace('/[^a-zA-Z0-9_]+/', '_', $rawKey)), '_');
            $parent = ($_POST['parent_type_id'] ?? '') !== '' ? (int)$_POST['parent_type_id'] : null;
            if ($key === '' || $label === '') { flash('Give the list a name.', 'error'); redirect('/lookups'); }
            if (lk_type($key)) { flash('A list with that key already exists.', 'error'); redirect('/lookups'); }
            lk_add_type($key, $label, $parent, 0, 99);
            // File it under the module the admin picked, so it lands in the right
            // group on the Masters screen (blank = General / Other).
            $module = trim($_POST['module'] ?? '');
            if ($module !== '' && function_exists('lk_set_module')) lk_set_module($key, $module);
            // "Show this list on…" — put it straight onto the ticked forms, so the
            // admin does not have to make a custom field by hand afterwards.
            $forms = array_values(array_intersect((array)($_POST['forms'] ?? []), array_keys(lk_form_targets())));
            if ($forms) { $newType = lk_type($key); foreach ($forms as $en) lk_attach_to_form($en, $newType); }
            $shown = $forms ? ' It now shows on: ' . implode(', ', array_map(fn($e) => lk_form_targets()[$e], $forms)) . '.' : '';
            flash("Master list \"$label\" created. Now add its values." . $shown);
            redirect('/lookup?key=' . $key);
        }
        if (($_GET['del'] ?? '') !== '') {
            $t = lk_type_by_id((int)$_GET['del']);
            // Super Admin may delete any list; others only custom lists.
            if ($t && (is_master() || !$t['is_system'])) {
                $pdo->prepare("DELETE FROM lookup_values WHERE type_id=?")->execute([$t['id']]);
                $pdo->prepare("DELETE FROM lookup_types WHERE id=?")->execute([$t['id']]);
                flash('Master list deleted.' . ($t['is_system'] ? ' (built-in — dropdowns fall back to defaults.)' : ''));
            } else flash('Only the Super Admin can delete built-in lists.', 'error');
            redirect('/lookups');
        }
        // One pass over custom fields → which forms each list shows on, so the
        // table can say it without a query per row.
        $targets = lk_form_targets(); $formsByType = [];
        foreach (ops_all("SELECT DISTINCT entity, lookup_type_id FROM custom_fields WHERE lookup_type_id IS NOT NULL AND active=1") as $r) {
            $en = $r['entity']; if (!isset($targets[$en])) continue;
            $formsByType[(int)$r['lookup_type_id']][] = $targets[$en];
        }
        view('ops/lookups', ['types' => lk_types(), 'formsByType' => $formsByType]); return;
    }

    if ($route === 'lookup') {
        $t = lk_type($_GET['key'] ?? '');
        if (!$t) { http_response_code(404); view('notfound'); return; }
        $parentType = lk_type_by_id($t['parent_type_id']);
        if ($method === 'POST' && isset($_POST['set_forms'])) {
            // "Appears on these forms" panel — sync the list's forms to the ticks.
            lk_sync_forms($t, (array)($_POST['forms'] ?? []));
            flash('Updated where this list appears.');
            redirect('/lookup?key=' . $t['type_key']);
        }
        if ($method === 'POST' && isset($_POST['set_product_trades']) && $t['type_key'] === 'product') {
            //  Release 3 — the usual discipline(s) of each product category.
            $n = product_trade_map_save($_POST);
            flash('Saved — ' . $n . ' product categor' . ($n === 1 ? 'y has' : 'ies have') . ' usual disciplines.');
            redirect('/lookup?key=product#ptm');
        }
        if ($method === 'POST' && isset($_POST['reset_recruit'])) {
            // Put a list back to the recruitment-agency defaults on demand — for a
            // workspace that carries the inspection defaults (e.g. because other
            // modules are on) and wants recruitment content on this list.
            $def = function_exists('lk_recruit_default_for') ? lk_recruit_default_for($t['type_key']) : null;
            if ($def && function_exists('licence_enabled') && licence_enabled('hr')) {
                $n = lk_reset_values($t['type_key'], $def);
                flash($n > 0 ? 'Reset to the recruitment-agency defaults (' . $n . ' values).' : 'Could not reset this list.', $n > 0 ? 'success' : 'error');
            } else flash('This list has no recruitment defaults to reset to.', 'warning');
            redirect('/lookup?key=' . $t['type_key']);
        }
        if ($method === 'POST' && isset($_POST['set_module'])) {
            // "Module" panel — move this list into another module group. A direct
            // update (not lk_set_module, which only fills a blank) so an admin can
            // re-file a list that already has a module.
            //  R-18 — the picker is now multi-select, so the post is an array.
            //  A single string is still accepted, because an older form, a
            //  bookmarked POST or a script should not silently clear the field.
            $picked = $_POST['module'] ?? '';
            $module = lk_modules_csv(is_array($picked) ? $picked : [$picked]);
            $pdo->prepare("UPDATE lookup_types SET module=? WHERE id=?")->execute([$module, $t['id']]);
            $names = array_map(fn($m) => function_exists('lk_module_group_label') ? lk_module_group_label($m) : $m,
                               lk_modules_of($module));
            flash($names ? 'Now listed under ' . implode(' and ', $names) . '.' : 'Moved to General.');
            redirect('/lookup?key=' . $t['type_key']);
        }
        if ($method === 'POST') {
            $label = trim($_POST['label'] ?? '');
            $code = trim($_POST['code'] ?? '');
            $parentVal = ($_POST['parent_value_id'] ?? '') !== '' ? (int)$_POST['parent_value_id'] : null;
            $editId = (int)($_POST['edit_id'] ?? 0);
            if ($label === '') { flash('Enter a value label.', 'error'); redirect('/lookup?key=' . $t['type_key']); }
            if ($parentType && !$parentVal) { flash('Pick which ' . $parentType['label'] . ' this belongs under.', 'error'); redirect('/lookup?key=' . $t['type_key']); }
            if ($editId) {
                $pdo->prepare("UPDATE lookup_values SET label=?, code=?, parent_value_id=? WHERE id=? AND type_id=?")
                    ->execute([$label, $code, $parentVal, $editId, $t['id']]);
                flash('Value updated.');
            } else {
                // No duplicate values within a list — two identical dropdown
                // options only confuse. Scoped to the parent for a dependent list,
                // so the same label under a DIFFERENT parent is still allowed.
                $dupWhere = "type_id=? AND LOWER(label)=LOWER(?) AND "
                          . ($parentVal ? "parent_value_id=?" : "(parent_value_id IS NULL OR parent_value_id=0)");
                $dupArgs = $parentVal ? [$t['id'], $label, $parentVal] : [$t['id'], $label];
                if ((int)ops_val("SELECT COUNT(*) FROM lookup_values WHERE $dupWhere", $dupArgs) > 0) {
                    flash('“' . $label . '” is already on this list.', 'warning');
                    redirect('/lookup?key=' . $t['type_key']);
                }
                lk_add_value($t['id'], $parentVal, $code, $label, 99);
                flash('Value added.');
            }
            redirect('/lookup?key=' . $t['type_key']);
        }
        if (($_GET['del'] ?? '') !== '') {
            $pdo->prepare("DELETE FROM lookup_values WHERE id=? AND type_id=?")->execute([(int)$_GET['del'], $t['id']]);
            flash('Value removed.');
            redirect('/lookup?key=' . $t['type_key']);
        }
        $parentValues = $parentType ? lk_all_values($parentType['id']) : [];
        $editRow = ($_GET['edit'] ?? '') !== '' ? lk_value((int)$_GET['edit']) : null;
        view('ops/lookup_values', ['t' => $t, 'parentType' => $parentType, 'values' => lk_all_values($t['id']), 'parentValues' => $parentValues, 'editRow' => $editRow, 'shownOn' => lk_forms_for_type($t['id'])]);
        return;
    }

    if ($route === 'custom-fields') {
        $allowedEntities = array_merge(['call', 'job', 'partner', 'requisition', 'candidate', 'sample', 'method', 'decision_rule', 'controlled_doc', 'risk', 'satisfaction'],
            function_exists('cform_slugs') ? cform_slugs() : [], array_keys(ops_masters()));
        $entity = in_array($_GET['entity'] ?? 'call', $allowedEntities, true) ? $_GET['entity'] : 'call';
        if ($method === 'POST') {
            $editId = (int)($_POST['edit_id'] ?? 0);
            $label = trim($_POST['label'] ?? '');
            $type = in_array($_POST['field_type'] ?? '', ['text', 'number', 'date', 'select', 'dependent'], true) ? $_POST['field_type'] : 'text';
            $lt = ($_POST['lookup_type_id'] ?? '') !== '' ? (int)$_POST['lookup_type_id'] : null;
            $req = !empty($_POST['required']) ? 1 : 0;
            $sort = ($_POST['sort_order'] ?? '') !== '' ? (int)$_POST['sort_order'] : 99;
            if ($label === '') { flash('Enter a field label.', 'error'); redirect('/custom-fields?entity=' . $entity); }
            if ($editId) {
                // Edit an existing field. The field_key and field_type are kept
                // as-is so data already saved under this field is not orphaned;
                // the label, order, required flag and (for dropdowns) the master
                // list can all be changed. Changing the list is only meaningful
                // for select/dependent fields.
                $cur = ops_one("SELECT * FROM custom_fields WHERE id=? AND entity=?", [$editId, $entity]);
                if (!$cur) { flash('That field no longer exists.', 'error'); redirect('/custom-fields?entity=' . $entity); }
                $isDrop = in_array($cur['field_type'], ['select', 'dependent'], true);
                if ($isDrop && !$lt) { flash('Pick which master list this dropdown uses.', 'error'); redirect('/custom-fields?entity=' . $entity); }
                $pdo->prepare("UPDATE custom_fields SET label=?, lookup_type_id=?, required=?, sort_order=? WHERE id=? AND entity=?")
                    ->execute([$label, $isDrop ? $lt : $cur['lookup_type_id'], $req, $sort, $editId, $entity]);
                flash("Field \"$label\" updated.");
                redirect('/custom-fields?entity=' . $entity);
            }
            if (in_array($type, ['select', 'dependent'], true) && !$lt) { flash('Pick which master list this dropdown uses.', 'error'); redirect('/custom-fields?entity=' . $entity); }
            $fkey = strtolower(trim(preg_replace('/[^a-zA-Z0-9_]+/', '_', $label)));
            $pdo->prepare("INSERT INTO custom_fields (entity,field_key,label,field_type,lookup_type_id,required,sort_order,active,created_at)
                VALUES (?,?,?,?,?,?,?,1,?)")->execute([$entity, $fkey, $label, $type, $lt, $req, $sort === 99 ? 99 : $sort, date('c')]);
            flash("Field \"$label\" added to the " . ucfirst($entity) . " form.");
            redirect('/custom-fields?entity=' . $entity);
        }
        if (($_GET['del'] ?? '') !== '') {
            $pdo->prepare("DELETE FROM custom_fields WHERE id=? AND entity=?")->execute([(int)$_GET['del'], $entity]);
            flash('Field removed.');
            redirect('/custom-fields?entity=' . $entity);
        }
        $editField = ($_GET['edit'] ?? '') !== '' ? ops_one("SELECT * FROM custom_fields WHERE id=? AND entity=?", [(int)$_GET['edit'], $entity]) : null;
        view('ops/custom_fields', ['entity' => $entity, 'fields' => custom_fields_for($entity, false), 'types' => lk_types(), 'entities' => $allowedEntities, 'editField' => $editField]);
        return;
    }
}

// ---- Render helpers (used inside views) ------------------------------------
// Render all custom fields for an entity as .ff blocks; $vals = custom_values_map().
function render_custom_fields($entity, $vals = []) {
    foreach (custom_fields_for($entity) as $f) {
        $key = 'cf_' . $f['field_key'];
        $cur = $vals[$f['field_key']] ?? null;
        //  The section this field was placed in, carried into the markup so the
        //  Form Designer overlay can move it there. Every added field is still
        //  RENDERED here, in one block — moving it is a display step that runs
        //  afterwards, so a field whose section has since been renamed away
        //  stays on the form (at the end) instead of disappearing with the data
        //  it holds.
        $cfSec = trim((string) ($f['section'] ?? ''));
        echo '<div class="ff"' . ($cfSec !== '' ? ' data-cf-section="' . e($cfSec) . '"' : '') . '>';
        echo '<label>' . e($f['label']) . ($f['required'] ? ' *' : '') . '</label>';
        if ($f['field_type'] === 'text' || $f['field_type'] === 'number' || $f['field_type'] === 'date') {
            $type = $f['field_type'] === 'text' ? 'text' : $f['field_type'];
            echo '<input class="form-control" type="' . $type . '" name="' . e($key) . '" value="' . e($cur['value_text'] ?? '') . '"' . ($f['required'] ? ' required' : '') . '>';
        } elseif ($f['field_type'] === 'textarea') {
            echo '<textarea class="form-control" name="' . e($key) . '" rows="3"' . ($f['required'] ? ' required' : '') . '>' . e($cur['value_text'] ?? '') . '</textarea>';
        } elseif ($f['field_type'] === 'select') {
            $t = lk_type_by_id($f['lookup_type_id']);
            echo '<select class="form-control searchable" name="' . e($key) . '"><option value="">—</option>';
            if ($t) foreach (lk_root_values($t['id']) as $v) {
                $sel = $cur && (int)$cur['value_id'] === (int)$v['id'] ? ' selected' : '';
                echo '<option value="' . (int)$v['id'] . '"' . $sel . '>' . e($v['label']) . '</option>';
            }
            echo '</select>';
        } elseif ($f['field_type'] === 'dependent') {
            render_cascade_field($f, $cur ? (int)$cur['value_id'] : 0);
        }
        echo '</div>';
    }
}
// Cascading selects for a hierarchical lookup (root → … → leaf). Stores leaf id.
function render_cascade_field($f, $selectedLeafId = 0) {
    $chain = lk_chain($f['lookup_type_id']);
    if (!$chain) return;
    // Determine the selected value at each level from the stored leaf id.
    $selPath = [];
    if ($selectedLeafId) {
        $v = lk_value($selectedLeafId); $g = 0;
        while ($v && $g++ < 10) { array_unshift($selPath, (int)$v['id']); $v = $v['parent_value_id'] ? lk_value($v['parent_value_id']) : null; }
    }
    $fieldName = 'cf_' . $f['field_key'];
    $data = ['levels' => count($chain), 'byType' => []];
    foreach ($chain as $lvl => $t) {
        $rows = $lvl === 0 ? lk_root_values($t['id']) : lk_all_values($t['id']);
        $data['byType'][$lvl] = array_map(fn($r) => ['id' => (int)$r['id'], 'label' => $r['label'], 'parent' => $r['parent_value_id'] !== null ? (int)$r['parent_value_id'] : null], $rows);
    }
    echo '<div class="cascade" data-field="' . e($f['field_key']) . '">';
    foreach ($chain as $lvl => $t) {
        $isLeaf = $lvl === count($chain) - 1;
        $name = $isLeaf ? $fieldName : '';
        $sel = $selPath[$lvl] ?? 0;
        echo '<select class="form-control cascade-sel"' . ($name ? ' name="' . e($name) . '"' : '') . ' data-level="' . $lvl . '" data-field="' . e($f['field_key']) . '">';
        echo '<option value="">' . e($t['label']) . '…</option>';
        $rows = $lvl === 0 ? lk_root_values($t['id']) : lk_all_values($t['id']);
        foreach ($rows as $r) {
            // On first render only show the correct options per selected parent; JS keeps it in sync after.
            if ($lvl > 0) {
                $parentSel = $selPath[$lvl - 1] ?? 0;
                if (!$parentSel || (int)$r['parent_value_id'] !== (int)$parentSel) continue;
            }
            $s = ($sel && (int)$r['id'] === (int)$sel) ? ' selected' : '';
            echo '<option value="' . (int)$r['id'] . '"' . $s . '>' . e($r['label']) . '</option>';
        }
        echo '</select>';
    }
    echo '<script>window.LKDATA=window.LKDATA||{};window.LKDATA[' . json_encode($f['field_key']) . ']=' . json_encode($data) . ';</script>';
    echo '</div>';
}
