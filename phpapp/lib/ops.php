<?php
// ============================================================================
//  Operations & Finance engine for the Exaact Inspection & Operations Management System
//  Phases 1-5: Calls, Jobs, Closure/Expenses, SubCon/Attendance/Holidays,
//  Credit logic, Dashboards + Reconciliation. Plus roles, email and reminders.
//  Kept in one file so a non-coder can find everything about "operations" here.
// ============================================================================

// ---- Choice lists (labels shown in dropdowns) ------------------------------
const OPS_REGIONS = ['WEST'=>'West','NORTH'=>'North','SOUTH'=>'South','EAST'=>'East','CENTRAL'=>'Central','OVERSEAS'=>'Overseas'];
const OPS_SBUS = ['IND'=>'Industrial','OGC'=>'Oil, Gas & Chemicals','MIN'=>'Minerals','GIS'=>'Governments & Institutions','AGRI'=>'Agriculture & Food','CRS'=>'Consumer & Retail','ENV'=>'Environment','OTHER'=>'Other'];
const PRODUCT_CATS = ['ELEC'=>'Electrical equipment','MECH'=>'Mechanical equipment','STRUCT'=>'Structural / Fabrication','PIPE'=>'Pipes & Fittings','VALVE'=>'Valves','PUMP'=>'Pumps & Rotating','TRANSFORMER'=>'Transformers','CABLE'=>'Cables','INSTRUMENT'=>'Instrumentation','CIVIL'=>'Civil / Construction','OTHER'=>'Others'];
const CREDIT_TYPES = ['MANDAY'=>'Man-day','MANMONTH'=>'Man-month','LUMP'=>'Lump sum','LATER'=>'Decide later','OTHER'=>'Other'];
const CREDIT_DIRECTIONS = ['RECEIVED'=>'Received (from the other office)','GIVEN'=>'Given (to the other office)'];
//  PER_DAY (TPIA Phase 1, owner 25 Nov 2026 — D5): one report for EACH inspection
//  (visit) day, dated that day; suggested for man-day work, always changeable.
//  DEPUTATION (owner, 9 Dec 2026 — RPT-08): ONE report for the whole deputation,
//  however many days it runs; it carries the inspection start and end date-time.
const REPORT_FREQ = ['DAILY'=>'Daily','PER_DAY'=>'One report per inspection day','DEPUTATION'=>'One report for the whole deputation','ALTERNATE'=>'Alternate day','WEEKLY'=>'Weekly','FORTNIGHTLY'=>'Fortnightly','MONTHLY'=>'Monthly','CUSTOM'=>'Custom (every N days)','NOREPORT'=>'No report'];
// Types of inspection service (third-party inspection industry).
const INSPECTION_TYPES = ['INSPECTION'=>'Inspection (third-party / TPI)','EXPEDITING'=>'Expediting','DEPUTATION'=>'Resident / site posting','VENDOR_ASSESS'=>'Vendor assessment','VENDOR_AUDIT'=>'Vendor audit','PRE_PROD'=>'Pre-production inspection','DURING_PROD'=>'During-production inspection','STAGE'=>'Stage / In-process inspection','FINAL'=>'Final inspection','FRI'=>'Final random inspection (FRI)','PSI'=>'Pre-shipment inspection (PSI)','WITNESS'=>'Witness / Test witnessing','FAT'=>'Factory Acceptance Test (FAT)','SAT'=>'Site Acceptance Test (SAT)','SOURCE'=>'Source inspection','SURVEILLANCE'=>'Surveillance','LOADING'=>'Loading / container supervision','SAMPLING'=>'Sampling','DIMENSIONAL'=>'Dimensional inspection','WELDING'=>'Welding inspection','NDT'=>'NDT witnessing','PMI'=>'Material verification (PMI)','COATING'=>'Painting / coating inspection','MECH_TEST'=>'Mechanical testing witness','CALIB'=>'Calibration verification','SAFETY_AUDIT'=>'Safety audit','SYSTEM_AUDIT'=>'Management-system audit','SECOND_PARTY'=>'Second-party audit','DESKTOP'=>'Desktop / Document review','TECH_AUDIT'=>'Technical audit','SUPPLY_CHAIN'=>'Supply-chain posting','SITE_SUP'=>'Site supervision','COMMISSIONING'=>'Commissioning & installation','SITE_QAQC'=>'Site QA / QC','TYPE_TEST'=>'Type test','TENDER_REVIEW'=>'Tender review','OTHER'=>'Other'];
// Deliverables / report formats produced after a job.
const DELIVERABLES = ['IR'=>'Inspection Report (IR)','IRN'=>'Inspection Release Note (IRN)','NCR'=>'Non-Conformance Report (NCR)','COC'=>'Certificate of Conformity (CoC)','EXP_REP'=>'Expediting Report','VA_REP'=>'Vendor Assessment Report','AUDIT_REP'=>'Audit Report','TC_REVIEW'=>'Test Certificate Review','DPR'=>'Daily Progress Report','FINAL_REP'=>'Final Report','PUNCH'=>'Punch List','PHOTO'=>'Photographic Report','DIM_REP'=>'Dimensional Report','RN'=>'Release Note (RN)'];
const ATT_STATUS = ['PRESENT_NB'=>'Present (non-billable)','TRAINING'=>'Training','MEETING'=>'Meeting','LEAVE'=>'Leave','WFH'=>'Work from home','COMPOFF'=>'Comp-off taken','HOLIDAY'=>'Holiday'];
// Daily availability of an inspector (the coordinator's board). ON_JOB is auto-derived
// from today's jobs; the others are set with one click. Configurable via the lookup master.
const AVAIL_STATUS = ['AVAILABLE'=>'Available (free)','ON_JOB'=>'On job / allocated','OFFICE'=>'In office','LEAVE'=>'On leave','TRAINING'=>'Training','WFH'=>'Work from home','HALF_DAY'=>'Half day','TRAVEL'=>'On travel'];
// Maximum working hours an inspector may log on a single working day (8 h 30 m).
const DAILY_HOURS_CAP = 8.5;
// The record itself is a Deputation (see Settings -> Terminology); these are the
// two ways one is worked — day by day, or as a continuous posting at a site.
const JOB_TYPES = ['INSPECTION'=>'Day-based inspection','DEPUTATION'=>'Resident / site posting'];
const EXPENSE_HEADINGS = ['TRAVEL'=>'Travel','LOCAL'=>'Local conveyance','FOOD'=>'Food','LODGING'=>'Lodging','MISC'=>'Misc'];
//  A contact's part in a purchase (owner, 18 Nov 2026 — Sales). STARTING
//  values only: the list is the "Buying role" master (Masters → lookups), so
//  each company renames, adds or removes entries without a code change.
const CONTACT_BUYING_ROLES = ['DECISION_MAKER'=>'Decision maker','INFLUENCER'=>'Influencer / technical','USER'=>'User of our service','PURCHASE'=>'Purchase / procurement','FINANCE'=>'Finance / accounts','GATEKEEPER'=>'Gatekeeper / assistant'];
const DEPARTMENTS = ['QUALITY'=>'Quality','PROJECTS'=>'Projects','ENGINEERING'=>'Engineering','DESIGN'=>'Design','INSPECTION'=>'Inspection','PROCUREMENT'=>'Procurement / Purchase','PRODUCTION'=>'Production','MAINTENANCE'=>'Maintenance','SAFETY'=>'Safety / HSE','COMMERCIAL'=>'Commercial / Finance','STORES'=>'Stores','PLANNING'=>'Planning','OWNER'=>'Owner','PARTNER'=>'Partner','DIRECTOR'=>'Director','MANAGEMENT'=>'Management','OTHER'=>'Other'];
const DESIGNATIONS = ['INSPECTOR'=>'Inspector','SR_INSPECTOR'=>'Sr. Inspector','LEAD_INSPECTOR'=>'Lead Inspector','EXECUTIVE'=>'Executive','SR_EXECUTIVE'=>'Sr. Executive','ENGINEER'=>'Engineer','SR_ENGINEER'=>'Sr. Engineer','LEAD_ENGINEER'=>'Lead Engineer','COORDINATOR'=>'Coordinator','SR_COORDINATOR'=>'Sr. Coordinator','ASST_MANAGER'=>'Asst. Manager','DY_MANAGER'=>'Deputy Manager','MANAGER'=>'Manager','SR_MANAGER'=>'Sr. Manager','BRANCH_MANAGER'=>'Branch Manager','SBU_HEAD'=>'Business Unit Head','GM'=>'General Manager','DIRECTOR'=>'Director','OTHER'=>'Other'];
// NOTE (R10 — vestigial field): jobs.stage is NOT the real job lifecycle. The live
// state runs on closed_flag + report_approval + invoice_raised. The only values the
// app ever WRITES to jobs.stage are the default 'ALLOCATED' and 'CANCELLED' (job cancel,
// tosrm.php); the intermediate stages here (TRAVELLING / IN_PROGRESS / REPORT_PENDING /
// SUBMITTED / CLOSED / ON_HOLD) are never set by any code path — they exist only so old
// rows and the access editor render valid labels. Do NOT build reporting on this field
// assuming it advances; wire the transitions first, or drop the unused values.
const JOB_STAGES = ['ALLOCATED'=>'Allocated','TRAVELLING'=>'Travelling','IN_PROGRESS'=>'Inspection in progress','REPORT_PENDING'=>'Report pending','SUBMITTED'=>'Report submitted','CLOSED'=>'Closed','ON_HOLD'=>'On hold','CANCELLED'=>'Cancelled'];
const EXP_LEVELS = ['JUNIOR'=>'Junior','MID'=>'Mid','SENIOR'=>'Senior','EXPERT'=>'Expert / Lead'];
// Sub-contractor rate basis — the same charge units, narrowed to the two that apply.
const RATE_TYPES = ['MANDAY'=>'Man-day','MANMONTH'=>'Man-month'];
// Agency types: recruitment = CVs only, one-time placement fee, person on our own roll;
// manpower = supplies people on the AGENCY's roll, bills us monthly (pass-through to client).
const AGENCY_TYPES = ['RECRUITMENT'=>'Recruitment agency (CVs only · one-time fee)', 'MANPOWER'=>'Manpower / supply agency (monthly bill)'];
const ROLL_TYPES = ['OWN'=>'On our roll (we pay salary)', 'AGENCY'=>'On agency roll (agency bills us monthly)'];
// Recruitment fee is conditional on the agency's free-replacement guarantee:
// provisional while inside the window, confirmed if the person stays past it,
// waived (₹0, free replacement) if they leave within it.
const FEE_STATUS = ['PROVISIONAL'=>'Provisional (within guarantee)', 'CONFIRMED'=>'Confirmed (payable)', 'WAIVED'=>'Waived (left within guarantee)'];
// Manpower requisition (management approval for a position — mandatory before hiring).
const REQ_TYPES  = ['NEW'=>'New position (new project / expansion)', 'REPLACEMENT'=>'Replacement (engineer who left)'];
const REQ_STATUS = ['OPEN'=>'Open (approved, sourcing)', 'PROPOSED'=>'Candidate proposed', 'OFFERED'=>'Offer released', 'PARTIALLY_FILLED'=>'Partly filled (still hiring)', 'HIRED'=>'Hired (filled)', 'CLOSED'=>'Closed', 'CANCELLED'=>'Cancelled'];
const BOSS_STATUS = ['ACTIVE'=>'Active','CLOSED'=>'Closed','HOLD'=>'On hold'];
const OVERHEAD_PCT = 8; // salary overhead %
// Built-in theme presets: primary, accent, page background, surface (cards), text.
const THEME_PRESETS = [
    'blue'     => ['label'=>'Corporate Blue',  'primary'=>'#1e40af','accent'=>'#0ea5e9','bg'=>'#f4f6f9','surface'=>'#ffffff','text'=>'#1f2937'],
    'orange'   => ['label'=>'Corporate Orange',      'primary'=>'#c2410c','accent'=>'#f59e0b','bg'=>'#fbf7f4','surface'=>'#ffffff','text'=>'#292524'],
    'forest'   => ['label'=>'Forest Green',    'primary'=>'#15803d','accent'=>'#10b981','bg'=>'#f1f7f3','surface'=>'#ffffff','text'=>'#14261c'],
    'purple'   => ['label'=>'Royal Purple',    'primary'=>'#6d28d9','accent'=>'#a78bfa','bg'=>'#f7f5fb','surface'=>'#ffffff','text'=>'#1f1b2e'],
    'teal'     => ['label'=>'Teal',            'primary'=>'#0f766e','accent'=>'#14b8a6','bg'=>'#eff7f6','surface'=>'#ffffff','text'=>'#14312e'],
    'crimson'  => ['label'=>'Crimson',         'primary'=>'#be123c','accent'=>'#fb7185','bg'=>'#fdf5f6','surface'=>'#ffffff','text'=>'#2a1216'],
    'midnight' => ['label'=>'Midnight (dark)', 'primary'=>'#1e293b','accent'=>'#38bdf8','bg'=>'#0f172a','surface'=>'#1e293b','text'=>'#e2e8f0'],
];
// Chart palette (used by dashboard SVG charts; theme accent leads).
//  Owner, 3 Dec 2026 (one colour set): the series colours live in app.css as --chart-1..10.
const CHART_COLORS = ['var(--chart-1)','var(--chart-2)','var(--chart-3)','var(--chart-4)','var(--chart-5)','var(--chart-6)','var(--chart-7)','var(--chart-8)','var(--chart-9)','var(--chart-10)'];
// CV / hiring (deputation resourcing) pipeline: a candidate's CV moves through
// these stages when a client needs a deputed / resident engineer.
const CAND_STAGES = [
    'RECEIVED'   => 'CV received',
    'SUBMITTED'  => 'Submitted to client',
    'SHORTLISTED'=> 'Shortlisted',
    'INTERVIEW'  => 'Interview scheduled',
    'OFFERED'    => 'Offer released',
    'OFFER_DECLINED' => 'Offer declined (backed out)',
    'HOLD'       => 'On hold',
    'REJECTED'   => 'Rejected',
    'ACCEPTED'   => 'Accepted (Hired)',
    'WITHDRAWN'  => 'Withdrawn',
];
// Where a candidate is sourced from (mirrors inspector engineer-type).
const CAND_SOURCES = ['ASSET'=>'Own employee','FREELANCER'=>'Freelancer','SUBCON'=>'Sub-contractor','HR_AGENCY'=>'HR / Manpower agency'];
// Sources that draw their Agency from the sub-contractor / agency master.
const CAND_AGENCY_SOURCES = ['SUBCON','HR_AGENCY'];

// ---- Expense / voucher module (P1: masters & codes) ------------------------
// How an expense head behaves. PER_KM = km × rate (rate from the travel mode /
// inspector); BILL = actual amount from a receipt; ALLOWANCE = fixed/daily amount.
// Expenses Phase 1 (owner, 17 Nov 2026): five kinds. ALLOWANCE is the stored
// value of the existing "fixed allowance" heads and reads as "per day".
const EXP_HEAD_TYPES = ['PER_KM'=>'Per km (own vehicle — km × rate)','BILL'=>'Bill (amount + photo)','NOBILL'=>'No bill (amount + note, daily limit)',
                        'PER_DAY'=>'Per day allowance','ALLOWANCE'=>'Per day allowance (older type)','MONTHLY'=>'Fixed per month'];
const TRAVEL_BASIS = ['PER_KM'=>'Per km','ACTUAL'=>'Actual (ticket / bill)'];
// Seed rows for the monthly "Statement of Travelling Expenses" columns.
const EXPENSE_HEADS_SEED = [
    // code, label, head_type, needs_receipt, sort
    ['KMTRAVEL','Travel charges (KM × rate)','PER_KM',0,10],
    ['BUS','Bus ticket','BILL',1,20],
    ['TRAIN','Train ticket','BILL',1,30],
    ['AIR','Air ticket','BILL',1,40],
    ['HOTEL','Hotel / Boarding & Lodging (out-station)','BILL',1,50],
    ['FOOD','Food allowance (meals)','ALLOWANCE',0,60],
    ['FOODBILL','Food bills (actual)','BILL',1,65],
    ['CAB','Ola / Uber','BILL',1,70],
    ['AUTO','Auto / local conveyance','BILL',1,80],
    ['TEL','Telephone & communication','BILL',1,90],
    ['OUTSTN','Outstation allowance','ALLOWANCE',0,100],
    ['CASH','Cash purchase bills','BILL',1,110],
    ['OTHER','Others (specify)','BILL',0,120],
];
const TRAVEL_MODES_SEED = [
    // code, label, basis, default_rate
    ['BIKE','Bike / Two-wheeler','PER_KM',6],
    ['CAR','Car (four-wheeler)','PER_KM',12],
    ['OWNCAR','Own car','PER_KM',12],
    ['OLA','Ola / Uber','ACTUAL',0],
    ['AUTO','Auto / local','ACTUAL',0],
    ['BUS','Bus','ACTUAL',0],
    ['TRAIN','Train','ACTUAL',0],
    ['AIR','Air','ACTUAL',0],
];
// Leave-type and day (office/WFH/holiday) codes for the voucher's attendance column.
const LEAVE_TYPES = ['CL'=>'Casual Leave','SL'=>'Sick Leave','PL'=>'Privilege / Earned Leave','LWP'=>'Leave Without Pay','COMPOFF'=>'Comp-off','ML'=>'Maternity Leave','OTHER'=>'Other leave'];
const DAY_CODES   = ['OFFICE'=>'In office','WFH'=>'Work from home','TRAINING'=>'Training','HOLIDAY'=>'Holiday','WEEKOFF'=>'Week-off'];

// ---- Schema ----------------------------------------------------------------
function ops_ensure_schema() {
    $pdo = db(); $pk = pk_clause();
    $t = [
        "CREATE TABLE IF NOT EXISTS offices (
            id $pk, code VARCHAR(20), name VARCHAR(150), city VARCHAR(120) DEFAULT '',
            is_ahmedabad INT DEFAULT 0)",
        "CREATE TABLE IF NOT EXISTS back_office_staff (
            id $pk, name VARCHAR(150), emp_code VARCHAR(40) DEFAULT '', designation VARCHAR(40) DEFAULT '',
            department VARCHAR(40) DEFAULT '', office_id INT NULL, email VARCHAR(200) DEFAULT '',
            mobile VARCHAR(40) DEFAULT '', ctc DECIMAL(14,2) DEFAULT 0, allowances DECIMAL(14,2) DEFAULT 0,
            status VARCHAR(20) DEFAULT 'ACTIVE', created_at VARCHAR(30) DEFAULT '')",
        "CREATE TABLE IF NOT EXISTS inspectors (
            id $pk, name VARCHAR(150), emp_code VARCHAR(40) DEFAULT '', sbu VARCHAR(20) DEFAULT '',
            skills VARCHAR(255) DEFAULT '', email VARCHAR(200) DEFAULT '', mobile VARCHAR(40) DEFAULT '',
            salary_ctc DECIMAL(14,2) DEFAULT 0, status VARCHAR(20) DEFAULT 'ACTIVE',
            leave_balance DECIMAL(6,1) DEFAULT 0, compoff_balance DECIMAL(6,1) DEFAULT 0,
            created_at VARCHAR(30) DEFAULT '')",
        "CREATE TABLE IF NOT EXISTS subcons (
            id $pk, agency VARCHAR(150), inspector_name VARCHAR(150) DEFAULT '', skill VARCHAR(150) DEFAULT '',
            experience_level VARCHAR(20) DEFAULT '', regions VARCHAR(200) DEFAULT '', email VARCHAR(200) DEFAULT '',
            mobile VARCHAR(40) DEFAULT '', compliance VARCHAR(200) DEFAULT '', active INT DEFAULT 1,
            created_at VARCHAR(30) DEFAULT '')",
        "CREATE TABLE IF NOT EXISTS subcon_rates (
            id $pk, subcon_id INT NULL, agency VARCHAR(150) DEFAULT '', skill VARCHAR(150) DEFAULT '',
            experience_level VARCHAR(20) DEFAULT '', region VARCHAR(20) DEFAULT '',
            rate_type VARCHAR(20) DEFAULT 'MANDAY', rate DECIMAL(12,2) DEFAULT 0)",
        "CREATE TABLE IF NOT EXISTS boss_numbers (
            id $pk, client_id INT, boss_number VARCHAR(60), start_date VARCHAR(20) DEFAULT '',
            end_date VARCHAR(20) DEFAULT '', status VARCHAR(20) DEFAULT 'ACTIVE', comments VARCHAR(255) DEFAULT '')",
        "CREATE TABLE IF NOT EXISTS holidays (
            id $pk, hol_date VARCHAR(20), name VARCHAR(150), region VARCHAR(20) DEFAULT '')",
        "CREATE TABLE IF NOT EXISTS calls (
            id $pk, call_code VARCHAR(30), client_id INT NULL, vendor_id INT NULL, ibo_office_id INT NULL,
            region VARCHAR(20) DEFAULT '', sbu VARCHAR(20) DEFAULT '', product_category VARCHAR(30) DEFAULT '',
            product_other VARCHAR(150) DEFAULT '', call_received_date VARCHAR(20) DEFAULT '',
            inspection_required_date VARCHAR(20) DEFAULT '', notes TEXT, status VARCHAR(20) DEFAULT 'OPEN',
            created_by VARCHAR(150) DEFAULT '', created_at VARCHAR(30) DEFAULT '')",
        "CREATE TABLE IF NOT EXISTS jobs (
            id $pk, job_code VARCHAR(30), call_id INT NULL, executing_office_id INT NULL,
            inspector_id INT NULL, subcon_id INT NULL, scheduled_date VARCHAR(20) DEFAULT '',
            inspection_start_date VARCHAR(20) DEFAULT '', inspection_end_date VARCHAR(20) DEFAULT '',
            random_date1 VARCHAR(20) DEFAULT '', random_date2 VARCHAR(20) DEFAULT '', random_date3 VARCHAR(20) DEFAULT '',
            folder_link VARCHAR(500) DEFAULT '', boss_id INT NULL, expected_credit DECIMAL(14,2) DEFAULT 0,
            credit_type VARCHAR(20) DEFAULT 'MANDAY', credit_direction VARCHAR(20) DEFAULT 'RECEIVED',
            reporting_frequency VARCHAR(20) DEFAULT 'NOREPORT', report_upload_date VARCHAR(20) DEFAULT '',
            report_link VARCHAR(500) DEFAULT '', closed_flag INT DEFAULT 0, closed_at VARCHAR(30) DEFAULT '',
            tat_days INT NULL, sbu VARCHAR(20) DEFAULT '', mandays DECIMAL(8,1) DEFAULT 0,
            subcon_cost DECIMAL(14,2) DEFAULT 0, last_reminder VARCHAR(20) DEFAULT '',
            created_by VARCHAR(150) DEFAULT '', created_at VARCHAR(30) DEFAULT '')",
        "CREATE TABLE IF NOT EXISTS expenses (
            id $pk, job_id INT, inspector_id INT NULL, sbu VARCHAR(20) DEFAULT '',
            travel DECIMAL(12,2) DEFAULT 0, local DECIMAL(12,2) DEFAULT 0, food DECIMAL(12,2) DEFAULT 0,
            lodging DECIMAL(12,2) DEFAULT 0, misc DECIMAL(12,2) DEFAULT 0, exp_date VARCHAR(20) DEFAULT '',
            notes VARCHAR(255) DEFAULT '', created_at VARCHAR(30) DEFAULT '')",
        "CREATE TABLE IF NOT EXISTS attendance (
            id $pk, att_date VARCHAR(20), inspector_id INT, status VARCHAR(20) DEFAULT 'PRESENT_NB',
            remarks VARCHAR(255) DEFAULT '', compoff_earned INT DEFAULT 0, compoff_expiry VARCHAR(20) DEFAULT '',
            compoff_used INT DEFAULT 0, created_at VARCHAR(30) DEFAULT '')",
        "CREATE TABLE IF NOT EXISTS credit_recon (
            id $pk, month VARCHAR(10), ibo_office_id INT NULL, client_id INT NULL, boss_number VARCHAR(60) DEFAULT '',
            direction VARCHAR(20) DEFAULT 'RECEIVED', credit_actual DECIMAL(14,2) DEFAULT 0,
            notes VARCHAR(255) DEFAULT '', created_at VARCHAR(30) DEFAULT '')",
        "CREATE TABLE IF NOT EXISTS email_log (
            id $pk, to_addr VARCHAR(255), cc_addr VARCHAR(255) DEFAULT '', subject VARCHAR(255),
            body TEXT, kind VARCHAR(40) DEFAULT '', sent_ok INT DEFAULT 0, error VARCHAR(255) DEFAULT '',
            created_at VARCHAR(30) DEFAULT '')",
        // CV / hiring pipeline (deputation resourcing) — one row per candidate CV.
        "CREATE TABLE IF NOT EXISTS candidates (
            id $pk, cand_code VARCHAR(30) DEFAULT '', first_name VARCHAR(80) DEFAULT '',
            middle_name VARCHAR(80) DEFAULT '', last_name VARCHAR(80) DEFAULT '',
            client_id INT NULL, call_id INT NULL, trade_id INT NULL, skill_id INT NULL,
            designation VARCHAR(40) DEFAULT '', source VARCHAR(20) DEFAULT 'FREELANCER',
            agency VARCHAR(150) DEFAULT '', proposed_site VARCHAR(200) DEFAULT '',
            sbu VARCHAR(20) DEFAULT '', experience_years DECIMAL(5,1) DEFAULT 0,
            email VARCHAR(200) DEFAULT '', mobile VARCHAR(40) DEFAULT '',
            cv_link VARCHAR(500) DEFAULT '', expected_rate DECIMAL(12,2) DEFAULT 0,
            rate_type VARCHAR(20) DEFAULT 'MANDAY', cv_received_date VARCHAR(20) DEFAULT '',
            stage VARCHAR(20) DEFAULT 'RECEIVED', decided_at VARCHAR(30) DEFAULT '',
            inspector_id INT NULL, remarks TEXT, created_by VARCHAR(150) DEFAULT '',
            created_at VARCHAR(30) DEFAULT '')",
        // stage-change log for a candidate (who moved it, when, note).
        "CREATE TABLE IF NOT EXISTS candidate_events (
            id $pk, candidate_id INT, from_stage VARCHAR(20) DEFAULT '', to_stage VARCHAR(20) DEFAULT '',
            remark VARCHAR(500) DEFAULT '', actor VARCHAR(150) DEFAULT '', created_at VARCHAR(30) DEFAULT '')",
        // Expense/voucher module — configurable expense heads (one column each on the voucher).
        "CREATE TABLE IF NOT EXISTS expense_heads (
            id $pk, code VARCHAR(30), label VARCHAR(150), head_type VARCHAR(20) DEFAULT 'BILL',
            default_rate DECIMAL(12,2) DEFAULT 0, needs_receipt INT DEFAULT 0, sort_order INT DEFAULT 100,
            active INT DEFAULT 1)",
        // Travel modes (bike/car/…): per-km vs actual, with a default rate.
        "CREATE TABLE IF NOT EXISTS travel_modes (
            id $pk, code VARCHAR(30), label VARCHAR(150), basis VARCHAR(20) DEFAULT 'PER_KM',
            default_rate DECIMAL(12,2) DEFAULT 0, active INT DEFAULT 1)",
        // Per-inspector entitlements — which heads/modes each inspector may claim,
        // plus a rate override. Managed ONLY by the Super Admin.
        "CREATE TABLE IF NOT EXISTS inspector_allowances (
            id $pk, inspector_id INT, kind VARCHAR(10), code VARCHAR(30),
            allowed INT DEFAULT 0, rate_override DECIMAL(12,2) NULL)",
        // Monthly inspector voucher ("Statement of Travelling Expenses").
        "CREATE TABLE IF NOT EXISTS vouchers (
            id $pk, inspector_id INT, office_id INT NULL, month VARCHAR(7),
            status VARCHAR(20) DEFAULT 'DRAFT', nature VARCHAR(30) DEFAULT '',
            advance DECIMAL(12,2) DEFAULT 0, office_incurred DECIMAL(12,2) DEFAULT 0,
            supporting_file LONGTEXT, supporting_name VARCHAR(200) DEFAULT '',
            total DECIMAL(14,2) DEFAULT 0, submitted_at VARCHAR(30) DEFAULT '',
            checked_by VARCHAR(150) DEFAULT '', approved_by VARCHAR(150) DEFAULT '',
            authorized_by VARCHAR(150) DEFAULT '', approved_at VARCHAR(30) DEFAULT '',
            created_by VARCHAR(150) DEFAULT '', created_at VARCHAR(30) DEFAULT '')",
        // Remembered km per inspector+vendor (so it auto-fills next visit).
        "CREATE TABLE IF NOT EXISTS vendor_km_memory (
            id $pk, inspector_id INT, vendor_id INT, mode_code VARCHAR(30) DEFAULT '', km DECIMAL(8,1) DEFAULT 0)",
        // One row per day-segment (a site visit, office, or leave). Multiple per date.
        "CREATE TABLE IF NOT EXISTS voucher_entries (
            id $pk, voucher_id INT, entry_date VARCHAR(20), day_type VARCHAR(15) DEFAULT 'WORK',
            job_id INT NULL, boss_id INT NULL, client_id INT NULL, vendor_id INT NULL,
            file_no VARCHAR(60) DEFAULT '', line_no VARCHAR(30) DEFAULT '', sbu VARCHAR(20) DEFAULT '',
            site_label VARCHAR(255) DEFAULT '', hours DECIMAL(5,2) DEFAULT 0,
            mode_code VARCHAR(30) DEFAULT '', km DECIMAL(8,1) DEFAULT 0, travel_amount DECIMAL(12,2) DEFAULT 0,
            amounts TEXT, row_total DECIMAL(12,2) DEFAULT 0,
            leave_code VARCHAR(20) DEFAULT '', office_code VARCHAR(20) DEFAULT '', notes VARCHAR(255) DEFAULT '',
            is_auto INT DEFAULT 0, sort_order INT DEFAULT 0)",
        // Manpower requisition / position approval — the front of the hiring chain
        "CREATE TABLE IF NOT EXISTS requisitions (
            id $pk, req_code VARCHAR(30) DEFAULT '', office_id INT NULL, sbu VARCHAR(20) DEFAULT '',
            designation VARCHAR(40) DEFAULT '', project_site VARCHAR(200) DEFAULT '',
            req_type VARCHAR(20) DEFAULT 'NEW', outgoing_inspector_id INT NULL,
            budgeted_cost DECIMAL(14,2) DEFAULT 0, approved_by VARCHAR(150) DEFAULT '',
            approval_ref VARCHAR(80) DEFAULT '', approval_date VARCHAR(20) DEFAULT '',
            status VARCHAR(20) DEFAULT 'OPEN', hired_inspector_id INT NULL,
            notes VARCHAR(255) DEFAULT '', created_by VARCHAR(150) DEFAULT '', created_at VARCHAR(30) DEFAULT '')",
        // Recruitment / manpower agencies + their contracts (renewal reminders)
        "CREATE TABLE IF NOT EXISTS agencies (
            id $pk, name VARCHAR(150), agency_type VARCHAR(20) DEFAULT 'MANPOWER',
            contact_person VARCHAR(150) DEFAULT '', email VARCHAR(200) DEFAULT '', mobile VARCHAR(40) DEFAULT '',
            gstin VARCHAR(20) DEFAULT '', contract_number VARCHAR(60) DEFAULT '',
            contract_start VARCHAR(20) DEFAULT '', contract_end VARCHAR(20) DEFAULT '',
            one_time_fee DECIMAL(14,2) DEFAULT 0, monthly_rate DECIMAL(14,2) DEFAULT 0,
            guarantee_days INT DEFAULT 90,
            notes VARCHAR(255) DEFAULT '', active INT DEFAULT 1, created_at VARCHAR(30) DEFAULT '')",
    ];
    foreach ($t as $sql) $pdo->exec($sql);
}

// Idempotent migration: new tables + columns added over time.
function ops_migrate() {
    ops_ensure_schema();
    form_tokens_migrate();
    // users gets role plumbing for the 4-role model + inspector self-service link
    ensure_column('users', 'inspector_id', 'INT NULL');
    // offices carry their branch coordinator + manager (for forwarding & emails)
    ensure_column('offices', 'coordinator_name', "VARCHAR(150) DEFAULT ''");
    ensure_column('offices', 'coordinator_email', "VARCHAR(200) DEFAULT ''");
    ensure_column('offices', 'manager_name', "VARCHAR(150) DEFAULT ''");
    ensure_column('offices', 'manager_email', "VARCHAR(200) DEFAULT ''");
    // calls gain forwarding, credit, activity, deputation and timing fields
    ensure_column('calls', 'executing_office_id', 'INT NULL');
    ensure_column('calls', 'expected_credit', 'DECIMAL(14,2) DEFAULT 0');
    ensure_column('calls', 'credit_type', "VARCHAR(20) DEFAULT ''");
    ensure_column('calls', 'deputation_type', "VARCHAR(30) DEFAULT ''");
    ensure_column('calls', 'activity_id', 'INT NULL');
    ensure_column('calls', 'notify_manager', 'INT DEFAULT 0');
    ensure_column('calls', 'forwarded_at', "VARCHAR(30) DEFAULT ''");
    ensure_column('calls', 'inspection_type', "VARCHAR(40) DEFAULT ''");
    ensure_column('calls', 'inspection_type_other', "VARCHAR(150) DEFAULT ''");
    // §svc — the TPIA service line (Service Scope Engine code). Chosen on the
    // work order, carried to the job, and used to allocate the report format.
    ensure_column('calls', 'service_code', "VARCHAR(40) DEFAULT ''");
    ensure_column('calls', 'site_address_id', 'INT NULL');
    // R9 — optimistic-lock version token, stamped on every edit save.
    ensure_column('calls', 'updated_at', "VARCHAR(40) DEFAULT ''");
    ensure_column('jobs',  'updated_at', "VARCHAR(40) DEFAULT ''");
    // §i — the reporting rhythm and the reports the client wants are agreed on
    // the call, not invented at allocation. Both flow onto the job.
    ensure_column('calls', 'reporting_frequency', "VARCHAR(20) DEFAULT ''");
    ensure_column('calls', 'report_custom_days', 'INT NULL');
    ensure_column('calls', 'deliverables', "VARCHAR(255) DEFAULT ''");
    ensure_column('calls', 'po_id', 'INT NULL');
    ensure_column('calls', 'po_line_item_id', 'INT NULL');
    //  TPIA reporting Phase 1 (owner, 25 Nov 2026 — D1/D2/D3). Three plain-text
    //  references our coordinator types from the client's request, all optional
    //  and empty on every older work order:
    //    client_call_ref  the client's own inspection call number (searchable; a
    //                     repeat only warns — it never blocks or merges calls)
    //    supply_po_ref    "Client PO no. (placed on the manufacturer)" — the
    //                     client's purchase order on the manufacturer, NOT our
    //                     service PO (po_id). Reports copy it as their P.O.
    //    offered_scope    the lot / stage / quantity offered on this call
    ensure_column('calls', 'client_call_ref', "VARCHAR(80) DEFAULT ''");
    ensure_column('calls', 'supply_po_ref', "VARCHAR(80) DEFAULT ''");
    ensure_column('calls', 'offered_scope', "VARCHAR(255) DEFAULT ''");
    // Contracting-vs-executing credit model
    ensure_column('calls', 'contracting_office_id', 'INT NULL');       // office that owns the client/PO
    ensure_column('calls', 'coordinator_id', 'INT NULL');             // the named coordinator the call is forwarded to
    ensure_column('calls', 'billable_value', 'DECIMAL(14,2) DEFAULT 0'); // ex-GST value when same office
    // §13 — the value billable is not typed, it is worked out: the rate the order
    // was priced at, times the quantity actually being asked for. Both are kept,
    // because "6,000" tells you nothing later about whether that was one day at
    // 6,000 or three days at 2,000.
    ensure_column('calls', 'billable_rate', 'DECIMAL(14,2) DEFAULT 0');
    ensure_column('calls', 'billable_qty', 'DECIMAL(10,2) DEFAULT 0');
    ensure_column('calls', 'billable_basis', "VARCHAR(20) DEFAULT ''"); // MANDAY / MANMONTH / …
    ensure_column('calls', 'credit_required', 'DECIMAL(14,2) DEFAULT 0'); // executing office's counter value
    ensure_column('calls', 'credit_status', "VARCHAR(20) DEFAULT ''");  // PROPOSED / COUNTERED / AGREED
    // A call is raised against a quotation, so the commercial terms are inherited
    // rather than re-typed: contract number, types of inspection, product, value
    // and basis all come across (§a.i, §a.iv).
    ensure_column('calls', 'quotation_id', 'INT NULL');
    ensure_column('calls', 'quote_line_id', 'INT NULL');
    ensure_column('calls', 'contract_number', "VARCHAR(80) DEFAULT ''");
    // Where the client's papers and our working files live — a clickable link.
    ensure_column('calls', 'folder_link', "VARCHAR(500) DEFAULT ''");
    // Several visit dates on one call (§a.vi), and a repeating pattern for a call
    // that runs to an end date on set weekdays (§a.vii).
    ensure_column('calls', 'inspection_dates', "VARCHAR(400) DEFAULT ''");   // CSV of Y-m-d
    ensure_column('calls', 'schedule_end_date', "VARCHAR(20) DEFAULT ''");
    ensure_column('calls', 'schedule_weekdays', "VARCHAR(40) DEFAULT ''");   // CSV of 1..7 (Mon..Sun)
    // When the inspection engineer was actually put on it — the third leg of the
    // lead-time picture on the register (§a.ix).
    ensure_column('calls', 'allocated_at', "VARCHAR(30) DEFAULT ''");
    // Up to 20 visit dates once it reaches a deputation (§b.vi).
    ensure_column('jobs', 'inspection_dates', "VARCHAR(600) DEFAULT ''");
    ensure_column('jobs', 'folder_link', "VARCHAR(500) DEFAULT ''");
    ensure_column('jobs', 'contract_number', "VARCHAR(80) DEFAULT ''");
    // Phase 2 §30 — frozen cost basis, so a closed job's profit is reproducible and
    // does not drift with today's salary / office % / holidays / calendar month.
    ensure_column('jobs', 'cost_daily_base', "DECIMAL(18,6) DEFAULT 0");
    ensure_column('jobs', 'cost_oh_pct', "DECIMAL(8,4) DEFAULT 0");
    ensure_column('jobs', 'cost_contingency_pct', "DECIMAL(8,4) DEFAULT 0");
    ensure_column('jobs', 'cost_basis_at', "VARCHAR(30) DEFAULT ''");
    // §WO-9 — a job closed without both site check-ins carries the manager's
    // override on the record, and the lapse feeds the inspector's rating.
    ensure_column('jobs', 'attendance_missing', 'INT DEFAULT 0');
    ensure_column('jobs', 'attendance_override_by', "VARCHAR(150) DEFAULT ''");
    ensure_column('jobs', 'attendance_override_reason', "VARCHAR(400) DEFAULT ''");
    ensure_column('jobs', 'attendance_override_at', "VARCHAR(30) DEFAULT ''");
    // What the client is charged, and which branch holds the order. Both were
    // only ever on the call, so every figure downstream had to go back and look
    // — and a same-office job, which has no inter-office credit, read as worth
    // nothing at all. They belong on the job because a job outlives edits to
    // the call it came from.
    ensure_column('jobs', 'invoice_value', 'DECIMAL(14,2) DEFAULT 0');
    ensure_column('jobs', 'contracting_office_id', 'INT NULL');
    jobs_backfill_money();
    // jobs gain type of inspection (carried from call), custom report frequency,
    // activity and the required deliverables/report formats.
    ensure_column('jobs', 'inspection_type', "VARCHAR(40) DEFAULT ''");
    ensure_column('jobs', 'service_code', "VARCHAR(40) DEFAULT ''");
    // The trade / discipline this deputation calls for (mechanical, electrical,
    // civil …). Optional — when set, the allocate picker ranks matching
    // engineers first. Stores a Trade lookup-value id, same as inspectors.trade_id.
    ensure_column('jobs', 'req_trade_id', 'INT NULL');
    // #2 — a manager's recorded reason for allocating somebody already booked on
    // one of the job's dates (a deliberate double-booking). Empty = no override.
    ensure_column('jobs', 'dblbook_override_note', "VARCHAR(400) DEFAULT ''");
    //  Owner, 29 Nov 2026 — hours on site per visit day (blank = the whole day) and
    //  whether the day is billed as a FULL or a HALF man-day.
    ensure_column('jobs', 'day_hours', "DECIMAL(5,2) NULL");
    ensure_column('jobs', 'day_unit', "VARCHAR(8) DEFAULT ''");
    //  The half man-day price from the quotation / client order, kept on the deputation
    //  when it is allocated, so a later price change never rewrites it (owner, 29 Nov 2026).
    ensure_column('jobs', 'half_day_rate', "DECIMAL(12,2) DEFAULT 0");
    ensure_column('jobs', 'dblbook_override_by', "VARCHAR(150) DEFAULT ''");
    ensure_column('jobs', 'activity_id', 'INT NULL');
    ensure_column('jobs', 'report_custom_days', 'INT NULL');
    ensure_column('jobs', 'deliverables', "VARCHAR(500) DEFAULT ''");
    // a client can carry the inspection types it typically needs (carried into calls)
    ensure_column('business_partners', 'inspection_types', "VARCHAR(600) DEFAULT ''");
    // contracting branch that registered the company (drives the code)
    ensure_column('business_partners', 'home_branch_id', 'INT NULL');
    // Pre-order control: a client can be put on HOLD or BLOCKED (with a reason),
    // so raising a quote or a call for them warns / stops until it is cleared. A
    // dedicated field, kept apart from the generic `status`, so nothing else that
    // reads `status` is affected. Empty = ordinary (no hold).
    ensure_column('business_partners', 'hold_status', "VARCHAR(20) DEFAULT ''");
    ensure_column('business_partners', 'hold_reason', "VARCHAR(400) DEFAULT ''");
    // Why the record's own status is not Active (On hold, Blacklisted, Inactive…)
    // — asked whenever that status is chosen (owner, test book SAL-001).
    ensure_column('business_partners', 'status_reason', "VARCHAR(400) DEFAULT ''");
    //  R4 — where a retired record went. Set only by the merge, which is the one
    //  action that retires a record. Before this the merge wrote a sentence into
    //  the description ("Merged into ACME-01 — Acme Ltd") and nothing could read
    //  it back: a new registration matching the retired company's GSTIN was sent
    //  to the record that no longer trades. A pointer, not prose — no name, tax
    //  id or e-mail is ever used to guess where a company went.
    ensure_column('business_partners', 'merged_into_id', 'INT NULL');
    // richer address (town/village + district) and contact (department + project)
    ensure_column('partner_addresses', 'town_village', "VARCHAR(150) DEFAULT ''");
    ensure_column('partner_addresses', 'district', "VARCHAR(150) DEFAULT ''");
    ensure_column('partner_contacts', 'project', "VARCHAR(200) DEFAULT ''");
    //  Their part in a purchase — decision maker, influencer, purchase … (Sales).
    ensure_column('partner_contacts', 'buying_role', "VARCHAR(40) DEFAULT ''");
    // contracts / purchase orders carry Business Unit for revenue attribution
    ensure_column('partner_contracts', 'sbu', "VARCHAR(20) DEFAULT ''");
    ensure_column('partner_purchase_orders', 'sbu', "VARCHAR(20) DEFAULT ''");
    // PO line items: manpower / site / trade→subcategory + GST/Tax/Total
    ensure_column('po_line_items', 'trade_id', 'INT NULL');
    ensure_column('po_line_items', 'skill_id', 'INT NULL');
    ensure_column('po_line_items', 'site', "VARCHAR(200) DEFAULT ''");
    ensure_column('po_line_items', 'manpower', 'INT DEFAULT 0');
    ensure_column('po_line_items', 'activity_id', 'INT NULL');
    ensure_column('po_line_items', 'gst_pct', 'DECIMAL(6,2) DEFAULT 0');
    ensure_column('po_line_items', 'base_amount', 'DECIMAL(14,2) DEFAULT 0');
    ensure_column('po_line_items', 'tax_amount', 'DECIMAL(14,2) DEFAULT 0');
    ensure_column('po_line_items', 'total_amount', 'DECIMAL(14,2) DEFAULT 0');
    ensure_column('po_line_items', 'last_alert', "VARCHAR(20) DEFAULT ''");
    // inspector master overhaul: names, trade, multi-Business Unit, multi-skill
    ensure_column('inspectors', 'first_name', "VARCHAR(80) DEFAULT ''");
    ensure_column('inspectors', 'middle_name', "VARCHAR(80) DEFAULT ''");
    ensure_column('inspectors', 'last_name', "VARCHAR(80) DEFAULT ''");
    ensure_column('inspectors', 'trade_id', 'INT NULL');
    ensure_column('inspectors', 'sbus', "VARCHAR(200) DEFAULT ''");
    ensure_column('inspectors', 'skill_ids', "VARCHAR(600) DEFAULT ''");
    ensure_column('inspectors', 'designation', "VARCHAR(40) DEFAULT ''");
    // Owner, 9 Nov 2026 — "if he joined on date of joining then he shall be shown
    // at respective department": the department a recruited person joins.
    ensure_column('inspectors', 'department', "VARCHAR(120) DEFAULT ''");
    ensure_column('inspectors', 'staff_kind', "VARCHAR(20) DEFAULT 'ASSET'"); // asset / freelancer / subcon
    // Where this team member sits for deputation: a FIELD inspector goes to site
    // and is ranked to the TOP of the allocate list; a COORDinator or OFFICE
    // person can still be deputed but sits below the field inspectors. Every
    // login is tied to one of these records (a login must belong to the team).
    ensure_column('inspectors', 'team_role', "VARCHAR(10) DEFAULT 'FIELD'");
    // extra annual cost paid to an external agency when this engineer is hired via one
    ensure_column('inspectors', 'agency_name', "VARCHAR(150) DEFAULT ''");
    ensure_column('inspectors', 'agency_cost', 'DECIMAL(14,2) DEFAULT 0');
    // Agency linkage + roll: which agency supplied them, on whose roll, one-time fee
    ensure_column('inspectors', 'agency_id', 'INT NULL');
    ensure_column('inspectors', 'roll_type', "VARCHAR(20) DEFAULT 'OWN'"); // OWN or AGENCY
    // Older installs stored the agency's own name as the roll code — normalise it.
    try { db()->exec("UPDATE inspectors SET roll_type='OWN' WHERE roll_type NOT IN ('OWN','AGENCY')"); } catch (Throwable $e) {}
    ensure_column('inspectors', 'placement_fee', 'DECIMAL(14,2) DEFAULT 0'); // one-time recruitment fee
    ensure_column('inspectors', 'fee_status', "VARCHAR(20) DEFAULT ''");     // PROVISIONAL | CONFIRMED | WAIVED
    ensure_column('inspectors', 'guarantee_upto', "VARCHAR(20) DEFAULT ''"); // fee is provisional until this date
    ensure_column('agencies', 'guarantee_days', 'INT DEFAULT 90');           // free-replacement window
    //  Phase 6 · Batch 3 (owner decision Q19) — an OPTIONAL cross-reference from
    //  an agency contract to the organisation spine. Nullable, additive, never
    //  populated automatically and never unique: an agency row carries a
    //  CONTRACT (fee, rate, guarantee window, renewal date) while a business
    //  partner carries a LEGAL IDENTITY, and one company may legitimately hold
    //  several agency contracts over time. This is a MAP, not a merge, and it
    //  does not make agency = business_partner.
    ensure_column('agencies', 'party_id', 'INT NULL');
    ensure_column('candidates', 'requisition_id', 'INT NULL');               // hire is against an approved requisition
    // M3 — the canonical Department relationship. The free-text `department`
    // column stays exactly as it is, so every existing reader keeps working;
    // this carries the identity so a rename or a synonym cannot break the link.
    ensure_column('candidates', 'department_id', 'INT NULL');
    ensure_column('candidates', 'group_id', 'INT NULL');                     // 1c — which deployment group (reporting person/site) this hire fills
    // CV analysis (keyword extraction for search) + client-submission / interview tracking (§20)
    ensure_column('candidates', 'cv_text', 'MEDIUMTEXT');
    ensure_column('candidates', 'cv_keywords', 'TEXT');
    ensure_column('candidates', 'cv_file_name', "VARCHAR(200) DEFAULT ''");
    ensure_column('candidates', 'cv_analyzed_at', "VARCHAR(30) DEFAULT ''");
    ensure_column('candidates', 'submitted_client_date', "VARCHAR(20) DEFAULT ''");
    ensure_column('candidates', 'client_feedback', "VARCHAR(20) DEFAULT ''");        // SHORTLISTED / REJECTED / PENDING
    ensure_column('candidates', 'client_feedback_date', "VARCHAR(20) DEFAULT ''");
    ensure_column('candidates', 'client_feedback_note', "VARCHAR(400) DEFAULT ''");
    ensure_column('candidates', 'interview_required', 'INT DEFAULT 0');
    ensure_column('candidates', 'interview_date', "VARCHAR(20) DEFAULT ''");         // planned
    ensure_column('candidates', 'interview_done_date', "VARCHAR(20) DEFAULT ''");
    //  RB-2 — WHEN THIS PERSON ACTUALLY JOINED.
    //
    //  ACCEPTED (Hired) means the recruitment requirement was fulfilled by a
    //  hired person. It does NOT mean anybody turned up for work, and the system
    //  had no way of knowing the difference: a figure called "joined" counted
    //  accepted people who had a team record, which is paperwork, not arrival.
    //
    //  NULLABLE AND WITHOUT A DEFAULT, because "we do not know yet" is the
    //  honest state for every existing row and must stay distinguishable from
    //  "joined on this date". Set only by an explicit "Mark as joined" action —
    //  never derived, never inferred from the stage.
    ensure_column('candidates', 'joined_at', "VARCHAR(30) NULL");
    ensure_column('candidates', 'interview_outcome', "VARCHAR(20) DEFAULT ''");      // SELECTED / REJECTED / HOLD
    ensure_column('candidates', 'credential_requested', 'INT DEFAULT 0');
    // job type (inspection vs project deputation) + lifecycle stage
    ensure_column('jobs', 'job_type', "VARCHAR(20) DEFAULT 'INSPECTION'");
    ensure_column('jobs', 'stage', "VARCHAR(20) DEFAULT 'ALLOCATED'");
    // Invoicing & payment / inter-office credit per job
    ensure_column('jobs', 'invoice_raised', 'INT DEFAULT 0');
    ensure_column('jobs', 'invoice_number', "VARCHAR(60) DEFAULT ''");
    ensure_column('jobs', 'invoice_date', "VARCHAR(20) DEFAULT ''");
    ensure_column('jobs', 'invoice_due_date', "VARCHAR(20) DEFAULT ''");
    ensure_column('jobs', 'invoice_amount', 'DECIMAL(14,2) DEFAULT 0');
    ensure_column('jobs', 'payment_received', 'INT DEFAULT 0');
    ensure_column('jobs', 'payment_date', "VARCHAR(20) DEFAULT ''");
    ensure_column('jobs', 'payment_amount', 'DECIMAL(14,2) DEFAULT 0');
    ensure_column('jobs', 'credit_received', 'INT DEFAULT 0'); // inter-office: credit received flag
    // CRM link: a job may be booked against an accepted quotation. Advance/report
    // conditions inherit from the quote so the inspector sees a HOLD when unpaid.
    ensure_column('jobs', 'quotation_id', 'INT NULL');
    ensure_column('jobs', 'adv_required', 'INT DEFAULT 0');
    ensure_column('jobs', 'adv_pct', 'DECIMAL(6,2) DEFAULT 0');
    ensure_column('jobs', 'adv_received', 'INT DEFAULT 0');
    ensure_column('jobs', 'report_hold', 'INT DEFAULT 0');   // deliverable held until payment
    // Inspection report approval — routes to the inspector's reporting manager (N+1).
    ensure_column('jobs', 'report_approval', "VARCHAR(20) DEFAULT ''");   // ''=n/a, PENDING, APPROVED, REJECTED
    ensure_column('jobs', 'report_approved_by', "VARCHAR(150) DEFAULT ''");
    ensure_column('jobs', 'report_approved_at', "VARCHAR(30) DEFAULT ''");
    ensure_column('jobs', 'report_approval_note', "VARCHAR(400) DEFAULT ''");
    ensure_column('jobs', 'last_escalation', "VARCHAR(20) DEFAULT ''");   // report-overdue escalation to manager
    // extra (configurable) expense headings beyond the fixed 5, stored as JSON {code:amount}
    ensure_column('expenses', 'extra', 'TEXT');
    // voucher supporting-file mime (voucher table itself is created in ensure_schema)
    ensure_column('vouchers', 'supporting_mime', "VARCHAR(100) DEFAULT ''");
    // Branch batch R5 — the approval chain's log and round (lib/voucher_approval.php).
    if (function_exists('vappr_migrate')) vappr_migrate();
    // per-office finance params (overhead % + contingency %) for accurate profitability
    ensure_column('offices', 'overhead_pct', 'DECIMAL(6,2) NULL');
    ensure_column('offices', 'contingency_pct', 'DECIMAL(6,2) NULL');
    // Contract-number carry-forward chain (renewal / ARC → new number, old kept visible)
    ensure_column('boss_numbers', 'supersedes', 'INT NULL');       // this row continues an older contract
    ensure_column('boss_numbers', 'superseded_by', 'INT NULL');    // this row was renewed into a newer contract
    ensure_column('boss_numbers', 'carried_at', "VARCHAR(30) DEFAULT ''");
    // certifications per inspector, with validity + reminder tracking
    db()->exec("CREATE TABLE IF NOT EXISTS inspector_certs (
        id " . pk_clause() . ", inspector_id INT, name VARCHAR(200), number VARCHAR(80) DEFAULT '',
        issued_date VARCHAR(20) DEFAULT '', valid_to VARCHAR(20) DEFAULT '', status VARCHAR(20) DEFAULT 'VALID',
        last_reminder VARCHAR(20) DEFAULT '', updated_by VARCHAR(150) DEFAULT '', created_at VARCHAR(30) DEFAULT '')");
    // §WO-7 — a certificate carries its validity window and the scanned copy, so
    // the hard copy lives with the record and expiry can be watched from both dates.
    ensure_column('inspector_certs', 'is_mandatory', 'INT DEFAULT 0');
    ensure_column('inspector_certs', 'valid_from', "VARCHAR(20) DEFAULT ''");
    ensure_column('inspector_certs', 'file_name',  "VARCHAR(255) DEFAULT ''");
    ensure_column('inspector_certs', 'file_mime',  "VARCHAR(100) DEFAULT ''");
    ensure_column('inspector_certs', 'file_data',  'TEXT NULL');
    // ---- Workforce pack: office posting, weekly working days, reporting manager ----
    ensure_column('inspectors', 'home_office_id', 'INT NULL');                     // which branch this engineer is posted to
    ensure_column('inspectors', 'weekly_working_days', "DECIMAL(3,1) DEFAULT 6");  // 5 | 5.5 | 6 (Sat pattern)
    ensure_column('inspectors', 'reports_to_id', 'INT NULL');                      // reporting manager (a system user)
    // Reporting manager on users: reports_to_id already added in access.php; add the
    // manual name/position/email so a manager who has no login can still be recorded.
    ensure_column('users', 'reports_to_name', "VARCHAR(150) DEFAULT ''");
    ensure_column('users', 'reports_to_position', "VARCHAR(120) DEFAULT ''");
    ensure_column('users', 'reports_to_email', "VARCHAR(200) DEFAULT ''");
    ensure_column('users', 'position_title', "VARCHAR(120) DEFAULT ''");           // free-text designation for the hierarchy
    // MOD-REP (owner, 9 Nov 2026) — "Inspector – Mechanical / Electrical": the
    // discipline (Masters → Trade / discipline) beside role and designation. For
    // a person on the team it is the team member's own trade; this column holds it
    // only for a login with no team record (the Master-Admin owner account).
    ensure_column('users', 'trade_id', 'INT NULL');
    ensure_column('users', 'weekly_working_days', "DECIMAL(3,1) DEFAULT 6");
    // Per-day availability override for an inspector (leave / training / office …).
    // "On job" is auto-derived from jobs; a row here is a manual status for that date.
    db()->exec("CREATE TABLE IF NOT EXISTS inspector_day_status (
        id " . pk_clause() . ", inspector_id INT, day VARCHAR(20), status VARCHAR(20) DEFAULT 'AVAILABLE',
        note VARCHAR(255) DEFAULT '', set_by VARCHAR(150) DEFAULT '', created_at VARCHAR(30) DEFAULT '')");
    // Standard working norm (weekly days + hours) by designation and office. office_id
    // NULL = all offices; designation '' = office-wide default. Most-specific wins.
    db()->exec("CREATE TABLE IF NOT EXISTS work_norms (
        id " . pk_clause() . ", designation VARCHAR(40) DEFAULT '', office_id INT NULL,
        weekly_days DECIMAL(3,1) DEFAULT 6, weekly_hours DECIMAL(5,1) DEFAULT 48,
        updated_by VARCHAR(150) DEFAULT '', updated_at VARCHAR(30) DEFAULT '')");
    ops_seed_expense_masters();
}
// Seed the expense-head and travel-mode masters once (idempotent — count-guarded,
// so it runs on a fresh install and on an upgrade of an existing database).
function ops_seed_expense_masters() {
    // Client companies start with no expense heads / travel modes — they add
    // their own. Only the control / single-business install seeds these.
    if (function_exists('current_tenant') && current_tenant() !== '') return;
    $pdo = db();
    // Ensure each standard head exists BY CODE (not just when the table is empty),
    // so heads added in a later release — e.g. "Food bills (actual)" — appear on the
    // next boot of an already-populated database without disturbing custom heads.
    $have = [];
    foreach ($pdo->query("SELECT code FROM expense_heads")->fetchAll(PDO::FETCH_COLUMN) as $c) $have[strtoupper($c)] = 1;
    $ins = $pdo->prepare("INSERT INTO expense_heads (code,label,head_type,needs_receipt,sort_order,active) VALUES (?,?,?,?,?,1)");
    foreach (EXPENSE_HEADS_SEED as $h) { if (!isset($have[strtoupper($h[0])])) $ins->execute($h); }
    if ((int)$pdo->query("SELECT COUNT(*) FROM travel_modes")->fetchColumn() === 0) {
        $ins = $pdo->prepare("INSERT INTO travel_modes (code,label,basis,default_rate,active) VALUES (?,?,?,?,1)");
        foreach (TRAVEL_MODES_SEED as $m) $ins->execute($m);
    }
}

// Seed offices (head office + branches) once.
function ops_seed() {
    // A fresh CLIENT company starts empty — the 17 starter branches are EXAACT's
    // own demo data and must never flow into another company's workspace. It adds
    // its own offices during onboarding. Only the control install / a plain
    // single-business install seeds them.
    if (function_exists('current_tenant') && current_tenant() !== '') return;
    $pdo = db();
    // Once the offices have been cleared ON PURPOSE (Settings → Clear records →
    // People, offices & agencies), they stay cleared instead of the 17 starter
    // branches flooding straight back on the next page load.
    $cleared = ''; try { $cleared = (string)setting_get('offices_seeded', ''); } catch (Throwable $e) {}
    if ($cleared === '1') return;
    if ((int)$pdo->query("SELECT COUNT(*) FROM offices")->fetchColumn() > 0) return;
    $offices = [
        ['AHM','Ahmedabad','Ahmedabad',1],
        ['MUM','Mumbai','Mumbai',0], ['DEL','Delhi','New Delhi',0],
        ['CHE','Chennai','Chennai',0], ['KOL','Kolkata','Kolkata',0],
        ['BLR','Bengaluru','Bengaluru',0], ['HYD','Hyderabad','Hyderabad',0],
        ['PUN','Pune','Pune',0], ['BRD','Vadodara','Vadodara',0],
        ['VIZ','Visakhapatnam','Visakhapatnam',0], ['KOC','Kochi','Kochi',0],
        ['JAI','Jaipur','Jaipur',0], ['IND','Indore','Indore',0],
        ['NAG','Nagpur','Nagpur',0], ['BHU','Bhubaneswar','Bhubaneswar',0],
        ['LKO','Lucknow','Lucknow',0], ['CHD','Chandigarh','Chandigarh',0],
    ];
    $ins = $pdo->prepare("INSERT INTO offices (code,name,city,is_ahmedabad) VALUES (?,?,?,?)");
    foreach ($offices as $o) $ins->execute($o);
}

// ---- Roles & permissions ---------------------------------------------------
function user_role($u = null) {
    if ($u === null) return ua()['role'];
    if (!empty($u['is_superuser'])) return 'MASTER_ADMIN';
    $r = strtoupper($u['role'] ?? 'ADMIN');
    return (defined('ORG_ROLES') && isset(ORG_ROLES[$r])) ? $r : 'ADMIN';
}
function role_label($u = null) { $roles = defined('ORG_ROLES') ? ORG_ROLES : []; return $roles[user_role($u)] ?? 'User'; }
function is_master() { return ua()['master']; }
function is_admin_level() { return in_array(user_role(), MGMT_ROLES, true); }
// Management, or someone who WORKS on jobs (edit). Opens the operational
// Quality screens (customer satisfaction, disclosure consent, site entry
// papers) that used to open for anyone who could view the client register —
// so a Sales login (client register only) or Finance (reads jobs to bill
// them) no longer gets a Quality menu (owner, test book SAL-000; the matrix
// gives the Sales roles the CRM modules only, and Finance per D-07).
function works_operations() { return is_admin_level() || (function_exists('can') && can('mod.jobs.edit')); }
function is_coordinator_level() { return is_admin_level() || in_array(user_role(), ['ASST_MANAGER','COORDINATOR'], true); }
// May the current user add a client / vendor record (/partner-new)? The one rule
// the add form itself enforces — the "+ Add new" links beside a client picker use
// it too, so nobody is offered a link that ends in "You do not have permission"
// (owner test J4-05, 21 Nov 2026). No new right: the same rule, in one place.
function partner_can_add() {
    return is_master() || can('mod.clients.edit') || can('mod.vendors.edit') || is_coordinator_level();
}
// May the current user CONFIGURE the recruitment module? A full administrator
// always can; so can any role granted the module-scoped `hiring.admin` permission
// (a "Recruitment Manager" who configures hiring without system-wide powers).
function hiring_admin_can() { return is_admin_level() || (function_exists('can') && can('hiring.admin')); }
//  Owner, 7 Dec 2026 — "tick = what a person sees and does". Recruitment work (move a candidate,
//  requisitions, interviews, offers, documents, positions) is the Recruitment edit tick; reading the
//  pipeline is the Recruitment view tick. Before this it was every coordinator-level job title.
function hiring_can_edit() { return (function_exists('is_master') && is_master()) || (function_exists('can') && can('mod.hiring.edit')); }
function hiring_can_view() { return (function_exists('is_master') && is_master()) || (function_exists('can') && can('mod.hiring.view')); }
//  The day-by-day actions on a job (close a visit day, no inspection, the client's advance, delete an
//  expense line) — the tick "Close a visit day" (owner, 7 Dec 2026). An engineer closing their OWN day
//  does not need it (checked where the action is).
function job_dayactions_can() { return (function_exists('is_master') && is_master()) || (function_exists('can') && can('ops.job.dayactions')); }
// R9 — optimistic locking. A call/job can be edited by a coordinator and a manager at
// the same time; with last-write-wins the second save silently overwrites the first.
// The edit form carries the row's `updated_at` as a baseline; on save we compare it
// with the row's current value and refuse if it moved under us. A fresh version token
// is stamped on every save. (Second-plus-random granularity — unique per save.)
// The company's ceiling on a call's unit rate (Settings → Financial & norms). The owner's
// value, 22 Nov 2026: ₹2,50,000 ("Call rates shall be max 2.5 lacs"). 0 = no ceiling.
const CALL_RATE_MAX_OWNER_DEFAULT = 250000;
// Owner, 22 Nov 2026 (Q-OP-04, "Finance"): recording an invoice or payment on a job
// (/job-invoice) is Finance's — the credit-reconciliation right Finance holds — or the
// Master Admin's. Seeing the inter-office credit figures (data.credit, coordinators and
// managers) no longer lets a person record them. docs/02 19z.
function job_invoice_record_can() { return (function_exists('is_master') && is_master()) || can('finance.reconcile'); }
function call_rate_max() {
    $v = trim((string) (function_exists('setting_get') ? setting_get('call_rate_max', '') : ''));
    return $v === '' ? (float) CALL_RATE_MAX_OWNER_DEFAULT : max(0.0, (float) $v);
}
// What is wrong with the dates and rate of a call being saved: [message, [fields]] or ['', []].
// $call is the stored row on an edit (null when new): an edit is checked only on the
// values it changes.
function call_entry_problems(array $b, $call = null) {
    $isNew = empty($call['id']);
    $chg = fn($k) => $isNew || trim((string)($b[$k] ?? '')) !== trim((string)($call[$k] ?? ''));
    $today = date('Y-m-d');
    $recv = substr(trim((string)($b['call_received_date'] ?? '')), 0, 10);
    $req  = substr(trim((string)($b['inspection_required_date'] ?? '')), 0, 10);
    $msg = []; $bad = [];
    //  Q-OP-01 — a call cannot be received tomorrow.
    if ($recv !== '' && $chg('call_received_date') && $recv > $today) {
        $msg[] = 'The received date cannot be after today (' . (function_exists('fdate') ? fdate($today) : $today) . ').';
        $bad[] = 'call_received_date';
    }
    //  Q-OP-02 — the client cannot need it before we received it.
    if ($recv !== '' && $req !== '' && ($chg('call_received_date') || $chg('inspection_required_date')) && $req < $recv) {
        $msg[] = 'The client\'s required date cannot be earlier than the received date (' . (function_exists('fdate') ? fdate($recv) : $recv) . ').';
        $bad[] = 'inspection_required_date';
    }
    //  F-OP-03 / Q-OP-03 — a unit rate is never negative, and not above the company's ceiling.
    $rateRaw = trim((string)($b['billable_rate'] ?? ''));
    $rateChanged = $isNew || (float)$rateRaw !== (float)($call['billable_rate'] ?? 0);
    if ($rateRaw !== '' && $rateChanged) {
        $rate = (float)$rateRaw; $max = call_rate_max();
        if ($rate < 0) { $msg[] = 'The unit rate cannot be below 0.'; $bad[] = 'billable_rate'; }
        elseif ($max > 0 && $rate > $max) {
            $msg[] = 'The unit rate cannot be above ' . cur_sym() . nf($max, 0) . ' — the limit set under Settings → Financial & norms ("Highest unit rate on a ' . Tl('call') . '"). Ask an administrator to change it there if this rate is right.';
            $bad[] = 'billable_rate';
        }
    }
    //  Owner, 6 Dec 2026: "zero shall not at all be possible. Inspection call of any type cannot be
    //  saved" — every save, new or old, every shape of the engagement. (An older call saved at ₹0
    //  before this rule asks for its rate the next time it is saved.)
    if (!in_array('billable_rate', $bad, true) && function_exists('call_value_missing') && call_value_missing($b)) {
        $msg[] = 'Type the unit rate — an ' . Tl('call') . ' cannot be worth ' . cur_sym() . '0.';
        $bad[] = 'billable_rate';
    }
    return [implode(' ', $msg), $bad];
}
//  The red-* boxes of the inspection call form (owner, 28/29 Nov 2026). Field
//  name => the label the person sees. Kept in one place so the form's stars and
//  this check can never disagree (the form reads call_required_fields()).
function call_required_fields() {
    return [
        'client_id'                => T('client'),
        //  Owner, 29 Nov 2026: "vendor is mandatory to be selected, or tick 'Inspection
        //  is at the client's own premises'" — the tick fills this box with the client.
        'vendor_id'                => T('vendor') . ' / site',
        'sbu'                      => T('sbu'),
        'activity_id'              => 'Activity code',
        'inspection_type'          => 'Type of inspection',
        'call_received_date'       => TH('call') . ' received',
        'inspection_required_date' => TH('client') . "'s required date",
        'engagement_type'          => 'Shape of the engagement',
        'billable_rate'            => 'Unit rate',
        'billable_basis'           => 'Basis',
    ];
}
function call_required_problems(array $b, $call = null) {
    $isNew = empty($call['id']);
    $miss = []; $bad = [];
    foreach (call_required_fields() as $k => $label) {
        $now = trim((string)($b[$k] ?? ''));
        if ($now !== '') continue;
        // An old call that never had this value is not stopped; emptying one is.
        if (!$isNew && trim((string)($call[$k] ?? '')) === '') continue;
        $miss[] = $label; $bad[] = $k;
    }
    if (!$miss) return ['', []];
    return ['Please fill in: ' . implode(', ', $miss) . '. These boxes are marked with a red * on the form. Nothing was saved yet.', $bad];
}
//  OK-08 (owner, 29 Nov 2026 — Operations test book, sheet 1 Intake). Older calls
//  (and the test pack) hold the type of inspection as words — "Third-party
//  inspection" — not as a code of the list. The box then showed "—", posted
//  nothing, and Save said "Please fill in: Type of inspection" on a call nobody
//  had changed. The stored value now always has its option: matched to the list
//  entry when the words are the same, else kept exactly as saved. Nothing stored
//  is ever rewritten by opening the form.
//  Returns [options code => label, the value to select].
function call_inspection_type_options($current) {
    $opts = lk_options_or('inspection_type', INSPECTION_TYPES);
    unset($opts['OTHER']);                       // the form adds its own "Other (type below)…"
    $cur = trim((string) $current);
    if ($cur === '' || $cur === 'OTHER' || isset($opts[$cur])) return [$opts, $cur];
    $norm = fn($s) => strtolower(preg_replace('/[^a-z0-9]+/i', '', (string) $s));
    foreach ($opts as $k => $v)
        if ($norm($k) === $norm($cur) || $norm($v) === $norm($cur)) return [$opts, (string) $k];
    $opts[$cur] = $cur . ' (as saved)';
    return [$opts, $cur];
}
function row_version_token() { return date('c') . '.' . bin2hex(random_bytes(2)); }
function stale_edit_block($table, $id, $postedVersion) {
    if (!in_array($table, ['calls', 'jobs', 'quotations'], true)) return '';   // allow-list — never interpolate arbitrary names
    if (function_exists('ensure_column')) ensure_column($table, 'updated_at', "VARCHAR(40) DEFAULT ''");
    $cur    = (string) ops_val("SELECT updated_at FROM $table WHERE id=?", [(int)$id]);
    $posted = trim((string)$postedVersion);
    // No baseline (older form) or no stored version yet → nothing to compare, allow.
    if ($posted === '' || $cur === '' || $posted === $cur) return '';
    return 'Someone else saved changes to this record while you had it open. '
        . 'Reopen it to see the latest version, then re-apply your change — your edit was not saved, '
        . 'so nothing of theirs was overwritten.';
}
function touch_row_version($table, $id) {
    if (!in_array($table, ['calls', 'jobs'], true)) return;
    if (function_exists('ensure_column')) ensure_column($table, 'updated_at', "VARCHAR(40) DEFAULT ''");
    db()->prepare("UPDATE $table SET updated_at=? WHERE id=?")->execute([row_version_token(), (int)$id]);
}

function is_inspector() { return user_role() === 'INSPECTOR'; }
// R7 — the field engineer for UI purposes: a plain INSPECTOR or a SR_INSPECTOR (a
// senior inspector who also does field work). is_inspector() matches only the
// literal role, so a SR_INSPECTOR used to miss My Jobs / site check-in / My Voucher
// entirely. Use THIS for the phone-first field tools; keep is_inspector() for
// strict-role behaviour.
//
// THE ROLE DECIDES, NOT THE TEAM RECORD (owner's screenshot, 20 Oct 2026). This
// also answered yes for "any non-management login seated on an inspector record".
// Since every login must now belong to a team member (Add a person → Team
// member), that caught every desk role below coordinator level — a Business
// Development Manager, Key Accounts Manager, Marketing Executive, Finance, Quality
// Head — and replaced their whole menu with My jobs / My vouchers: no Sales, no
// Money, nothing they were hired to do. A custom role built on Inspector still
// counts (user_role() reads the role's base).
//  Owner, 7 Dec 2026 — a person in any desk role (Manager, Coordinator, …) whose login is linked to a
//  team record that can be sent to site (field, or back office who can be deputed — never "never sent
//  to site") also gets their own site work: a "My site work" group in the menu and, when they have
//  work, a "Your site work" card on Home. Their own menu and Home stay as they are. Grants nothing:
//  My jobs and My vouchers already show only that person's own records.
function site_work_person($u = null) {
    $u = $u ?: (function_exists('current_user') ? current_user() : null);
    if (!$u || is_field_inspector()) return false;
    $iid = (int)($u['inspector_id'] ?? 0); if ($iid <= 0) return false;
    static $memo = [];
    if (!array_key_exists($iid, $memo)) {
        $i = ops_one("SELECT status, team_role FROM inspectors WHERE id=?", [$iid]);
        $memo[$iid] = $i && strtoupper((string)($i['status'] ?? 'ACTIVE')) === 'ACTIVE' && team_role_deputable($i['team_role'] ?? 'FIELD');
    }
    return $memo[$iid];
}
//  The person's own open assignments from today on (for the Home card): [job rows], earliest first.
function site_work_upcoming($limit = 5) {
    $iid = (int)(current_user()['inspector_id'] ?? 0); if ($iid <= 0) return [];
    $today = date('Y-m-d');
    return ops_all("SELECT j.id, j.job_code, j.job_type, j.inspection_start_date, j.inspection_end_date, j.scheduled_date, c.call_code, c.inspection_type call_type,
            COALESCE(NULLIF(bp.display_name,''), bp.legal_name) client FROM jobs j LEFT JOIN calls c ON c.id=j.call_id
            LEFT JOIN business_partners bp ON bp.id=c.client_id
            WHERE j.inspector_id=? AND COALESCE(j.closed_flag,0)=0 AND " . (function_exists('opk_job_live_sql') ? opk_job_live_sql('j') : "COALESCE(j.stage,'')<>'CANCELLED'") . "
              AND COALESCE(NULLIF(j.inspection_end_date,''), j.scheduled_date, '9999') >= ?
            ORDER BY COALESCE(NULLIF(j.inspection_start_date,''), j.scheduled_date) LIMIT " . (int)$limit, [$iid, $today]) ?: [];
}
//  Owner, 7 Dec 2026 ("if anyone is deputed at site for inspection or long-term deputation all the
//  things shall be on the dashboard — your today's work — and if not, it will not show anything"):
//  does this person — ANY designation — have site work right now? A deputation today or coming up,
//  or a report of theirs still to finish (draft or sent back). The menu's My jobs / My reports and
//  Home's "Your today's work" box ask exactly this; nothing is decided by the job title.
function site_work_reports_open($iid = null) {
    $iid = (int)($iid ?? (current_user()['inspector_id'] ?? 0)); if ($iid <= 0) return 0;
    try { return (int) ops_val("SELECT COUNT(*) FROM report_docs WHERE inspector_id=? AND COALESCE(deleted,0)=0 AND COALESCE(NULLIF(status,''),'DRAFT') IN ('DRAFT','REJECTED')", [$iid]); }
    catch (Throwable $e) { return 0; }
}
function site_work_now() {
    $u = function_exists('current_user') ? current_user() : null;
    $iid = (int)($u['inspector_id'] ?? 0); if ($iid <= 0) return false;
    static $memo = [];
    if (!array_key_exists($iid, $memo)) $memo[$iid] = (bool) site_work_upcoming(1) || site_work_reports_open($iid) > 0;
    return $memo[$iid];
}
//  Owner, 7 Dec 2026 ("every designation must have the option to create vouchers"): a person whose
//  login has no team-member record gets one the first time they open their vouchers — kind "Back office
//  — never sent to site", so it never appears on an allocation. The same creator the user form uses
//  (team_member_create: duplicate check, employee code); recorded in History. 0 = could not (the
//  reason is in team_member_last_refusal()).
function voucher_ensure_own_team_record() {
    $u = function_exists('current_user') ? current_user() : null;
    if (!$u) return 0;
    $iid = (int)($u['inspector_id'] ?? 0); if ($iid > 0) return $iid;
    $name = function_exists('user_display_name') ? user_display_name($u) : (string)($u['username'] ?? '');
    $id = (int) team_member_create($name, 'NOSITE', (int)($u['home_office_id'] ?? 0) ?: null, (string)($u['email'] ?? ''));
    if ($id <= 0) return 0;
    db()->prepare("UPDATE users SET inspector_id=? WHERE id=? AND COALESCE(inspector_id,0)=0")->execute([$id, (int)$u['id']]);
    if (function_exists('act_log')) { try { act_log('INSPECTOR', $id, 'NOTE', 'Team record created for ' . $name . ' on first opening My vouchers (Back office — never sent to site)'); } catch (Throwable $e) {} }
    if (function_exists('current_user')) current_user(true);
    return $id;
}
//  The Home card (home screens only).
function site_work_card() {
    if (!site_work_person()) return '';
    $path = rtrim((string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/'), '/');
    if (!in_array($path, ['', '/dashboard', '/home', '/my-work'], true)) return '';
    $rows = site_work_upcoming(8); if (!$rows) return '';
    $h = '<div class="panel sw-card"><div class="sw-hd"><h3 style="margin:0">Your today\'s work</h3><a class="btn small secondary" href="/my-jobs">My ' . e(Tlp('job')) . '</a></div>';
    //  Owner, 8 Dec 2026 (N-43): long-term site postings apart from man-day inspections.
    foreach (job_split_postings($rows) as $label => $list) {
        if (!$list) continue;
        $h .= '<h4 class="sw-sub">' . e($label) . ' <span class="muted">(' . count($list) . ')</span></h4><ul class="sw-list">';
        foreach ($list as $r) {
            $a = (string)($r['inspection_start_date'] ?: $r['scheduled_date']); $b = (string)($r['inspection_end_date'] ?: $a);
            $h .= '<li><a href="/job?id=' . (int)$r['id'] . '"><b>' . e($r['job_code']) . '</b></a> · ' . e((string)$r['client'] ?: '—')
                . ' <span class="muted">· ' . e(fdate($a)) . ($b !== '' && $b !== $a ? ' – ' . e(fdate($b)) : '') . ($r['call_code'] ? ' · ' . e(Tl('call')) . ' ' . e($r['call_code']) : '') . '</span></li>';
        }
        $h .= '</ul>';
    }
    return $h . '</div>';
}
//  Owner, 8 Dec 2026 (N-43): "all the site or long deputation shall be shown separately than man-day
//  inspections". One rule with the Projects tab (pdso_is_deputation: a job or call of type Resident /
//  site posting). Rows need job_type and call_type. Returns [heading => rows], postings first.
function job_split_postings(array $rows) {
    $post = []; $insp = [];
    foreach ($rows as $r) {
        $isPost = function_exists('pdso_is_deputation') ? pdso_is_deputation($r, ['inspection_type' => (string)($r['call_type'] ?? '')])
                : (strtoupper((string)($r['job_type'] ?? '')) === 'DEPUTATION' || strtoupper((string)($r['call_type'] ?? '')) === 'DEPUTATION');
        if ($isPost) $post[] = $r; else $insp[] = $r;
    }
    return ['Site postings (long-term)' => $post, 'Inspections (man-day)' => $insp];
}
function is_field_inspector() {
    return in_array(user_role(), ['INSPECTOR', 'SR_INSPECTOR'], true);
}

// Which office actually executes a call (does the field work). Falls back to the
// inter-branch order office; 0 means it was never set.
function call_exec_office($call) {
    $e = (int)($call['executing_office_id'] ?? 0);
    return $e > 0 ? $e : (int)($call['ibo_office_id'] ?? 0);
}
// Allocating a call — assigning the engineer / raising the job — is the EXECUTING
// office's responsibility. When the contracting and executing offices differ, the
// contracting office can SEE the call (it owns the client and will invoice it) but
// must not allocate it: the office doing the work decides who goes. Head office /
// all-office scope may always allocate, and a call with no executing office set is
// not blocked (nothing to enforce against).
// The pure decision, split out so it can be tested without a live sign-in:
// a coordinator may allocate when they have all-office scope, when the executing
// office is unset, or when their office scope includes the executing office.
function call_alloc_allowed($execOffice, $scopeOffices, $isCoord) {
    if (!$isCoord) return false;
    if ($scopeOffices === 'ALL' || !is_array($scopeOffices)) return true;
    //  An empty office list is a person nobody placed in a branch — they see no
    //  work order, so they allocate none (DEF-ADM-002: it used to read as "all").
    if (!$scopeOffices) return false;
    $exec = (int)$execOffice;
    if ($exec <= 0) return true;
    return in_array($exec, array_map('intval', $scopeOffices), true);
}
//  Owner, 29 Nov 2026 (Q-1 "Yes") — a call with no unit rate and no value is worth ₹0
//  and is not allocated until somebody types its rate (Edit call → step 4).
function call_value_missing($call) {
    return (float)($call['billable_rate'] ?? 0) <= 0 && (float)($call['billable_value'] ?? 0) <= 0;
}
function call_value_missing_msg($call) {
    return 'This ' . Tl('call') . ' is worth ' . cur_sym() . '0 — it has no unit rate. Type the unit rate on the '
         . Tl('call') . ' first (Edit call → step 4 "Offices & money"), then allocate it.';
}
function call_can_allocate($call) {
    return call_alloc_allowed(call_exec_office($call), scope_offices(), job_allocate_role_can());
}
// R4 / DEF-OPS-020 — who may ALLOCATE (raise or edit) a job, by role. The
// permission matrix gives the Branch Application Manager "View" on Jobs: it is
// the branch's configuration custodian, not its dispatcher. It sits in
// MGMT_ROLES for its admin screens, which is how is_coordinator_level() let it
// allocate. Everyone else coordinator level and above keeps allocating exactly
// as before; a company that wants its Branch Application Manager to allocate
// ticks "Allocate / edit jobs" (ops.job.allocate) for the role or the person.
function job_allocate_role_can() {
    if (function_exists('is_master') && is_master()) return true;
    if (!is_coordinator_level()) return false;
    if (user_role() === 'BRANCH_APP_MANAGER') return function_exists('can') && can('ops.job.allocate');
    return true;
}
// THE TWO SCOPE QUESTIONS ON ONE WORK ORDER (DEF-OPS-011, DEF-OPS-046).
//
// RUN it — change its status, priority, criticality, clarifications, validation
// override: the office that carries it out (call_exec_office(): the executing
// office, else the contracting office), read through scope_allows() so an order
// with neither set belongs to the managing office, as every register reads it.
function call_exec_scope_allows($call) {
    if (!$call) return false;
    $exec = call_exec_office($call);
    return scope_allows($exec > 0 ? $exec : null, $call['sbu'] ?? null);
}
// OPEN it — the executing office (as above, and as the record has always been
// guarded) OR the contracting office, which sold it, invoices it and must be
// able to chase it (owner, 16 Nov 2026, change plan B3). The register already
// lists it to both offices (call_office_clause()); the record now agrees.
// Anyone else is still refused.
function call_view_scope_allows($call) {
    if (!$call) return false;
    if (scope_allows($call['executing_office_id'] ?? null, $call['sbu'] ?? null)) return true;
    if (call_exec_scope_allows($call)) return true;
    $ibo = (int)($call['ibo_office_id'] ?? 0);
    return $ibo > 0 && scope_allows($ibo, $call['sbu'] ?? null);
}
// EDIT it (call-edit) — only the office that RAISED it (owner, 29 Nov 2026,
// Operations test book OK-07 "OK"): the contracting office, which holds the
// order. The office it was forwarded to still opens it, allocates and runs it
// (call_exec_scope_allows() above), but does not change what was ordered. A
// call that never named a contracting office belongs to its executing office,
// as before. Company-wide scope and Master Admin are unchanged (scope_allows()).
function call_raising_office($call) {
    foreach (['ibo_office_id', 'contracting_office_id', 'executing_office_id'] as $k)
        if ((int)($call[$k] ?? 0) > 0) return (int)$call[$k];
    return 0;
}
//  Owner, 3 Dec 2026: who may answer "credit you require" on a cross-office call — the
//  executing office's people (their branch scope covers it). A company-wide role covers
//  every office and keeps it; the contracting office alone does not. Grants nothing new:
//  narrows call-credit within the rights it already had.
function call_credit_counter_allows($call) {
    //  CR-03: whoever's turn it is answers (lib/settlement.php credit_can_act()).
    return $call && function_exists('credit_can_act') && credit_can_act($call);
}
function call_edit_scope_allows($call) {
    if (!$call) return false;
    $o = call_raising_office($call);
    return scope_allows($o > 0 ? $o : null, $call['sbu'] ?? null);
}
// OA-01.1 (owner, 29 Nov 2026 — "Ahmedabad cannot issue calls for Mumbai
// clients"): the contracting office of a call can only be an office the person
// works for. The executing office (where the work is done) is NOT limited —
// forwarding to another branch stays as it is.
function call_contracting_offices($offices, $keepId = 0) {
    $out = [];
    foreach ((array) $offices as $o)
        if (scope_allows((int) $o['id']) || (int) $o['id'] === (int) $keepId) $out[] = $o;
    return $out;
}
// OA-03 (owner, 29 Nov 2026): what is known about each client, shown the moment
// the client is picked rather than when Save is pressed. Read-only: the block
// itself is still partner_trade_block() at save (rule D-12). Facts only — the
// status, its reason and the date of the last call; no "old" threshold is
// invented. Returns [client id => ['lvl' => stop|info, 'txt' => …, 'last' => …]].
function call_client_flags(array $clients) {
    $want = [];
    foreach ($clients as $c) $want[(int) $c['id']] = true;
    if (!$want) return [];
    $out = [];
    $stLabels = function_exists('lk_options_or') ? lk_options_or('partner_status', STATUSES) : STATUSES;
    try {
        $rows = ops_all("SELECT id, status, hold_status FROM business_partners WHERE is_client=1
                         AND ((COALESCE(status,'') <> '' AND UPPER(status) <> 'ACTIVE') OR UPPER(COALESCE(hold_status,'')) IN ('HOLD','BLOCKED'))");
    } catch (Throwable $e) { $rows = []; }
    foreach ($rows as $r) {
        $id = (int) $r['id']; if (!isset($want[$id])) continue;
        $tb = partner_trade_block($id);
        if ($tb !== '') { $out[$id] = ['lvl' => 'stop', 'txt' => $tb]; continue; }
        $st = strtoupper(trim((string) $r['status']));
        if ($st !== '') $out[$id] = ['lvl' => 'info', 'txt' => 'Status: ' . ($stLabels[$st] ?? $st) . '.'];
    }
    try {
        $last = ops_all("SELECT client_id, MAX(COALESCE(NULLIF(call_received_date,''), SUBSTR(created_at,1,10))) d FROM calls
                         WHERE client_id IS NOT NULL GROUP BY client_id");
    } catch (Throwable $e) { $last = []; }
    foreach ($last as $l) {
        $id = (int) $l['client_id']; if (!isset($want[$id]) || (string) $l['d'] === '') continue;
        $out[$id] = ($out[$id] ?? ['lvl' => '', 'txt' => '']) + ['last' => function_exists('fdate') ? fdate((string) $l['d']) : (string) $l['d']];
    }
    return $out;
}
function can_see_salary() { return can('data.salary'); } // salary/cost visibility
// What the branch keeps out of an invoice. Deliberately a separate permission
// from the credit itself: a coordinator has to see the credit to do the job,
// and has no business seeing what the branch earns on it.
function can_see_revenue() { return can('data.revenue') || is_admin_level(); }
// A convenient guard for handlers.
function ops_require($ok, $msg = 'You do not have access to that screen.') {
    if (!$ok) { flash($msg, 'error'); redirect('/'); }
}

// ---- Small data helpers ----------------------------------------------------
function ops_all($sql, $args = []) { $s = db()->prepare($sql); $s->execute($args); return $s->fetchAll(); }
// NOTE: a partial fetch (fetch()/fetchColumn without draining all rows) leaves the
// SQLite cursor OPEN on the shared connection. A later multi-parameter INSERT can
// then bind only partially (silent, engine-specific). closeCursor() finalises the
// statement so every write that follows binds all its parameters correctly.
function ops_one($sql, $args = []) { $s = db()->prepare($sql); $s->execute($args); $r = $s->fetch(); $s->closeCursor(); return $r; }
function ops_val($sql, $args = []) { $s = db()->prepare($sql); $s->execute($args); $v = $s->fetchColumn(); $s->closeCursor(); return $v; }
function ops_next_code($table, $col, $prefix) {
    // Configurable numbering: when the prefix is a known document type, the
    // admin-controlled scheme (prefix, separator, digits, financial year, start)
    // drives the format. Defaults reproduce the old PREFIX-00001 exactly, so an
    // installation that changes nothing is unaffected.
    if (function_exists('numbering_next') && numbering_has($prefix)) {
        return numbering_next($prefix, $table, $col);
    }
    // FIXED, and the failure was live rather than theoretical. This used to take
    // the string-highest code and cast whatever followed the last '-' to an int.
    // With CALL-E0149 in the table — a real code from an import — that is
    // (int)'E0149' = 0, so the "next" code came back as CALL-00001, which
    // already existed. Every route that raises a call, job or inquiry shared it.
    //
    // Two changes. Only codes of the exact shape PREFIX-<digits> are considered,
    // so a lettered series cannot poison the count; and the result is checked
    // for existence and stepped past rather than assumed free, because two
    // people pressing the button at once is not a rare event.
    $rows = ops_all("SELECT $col FROM $table WHERE $col LIKE ?", ["$prefix-%"]);
    $max = 0;
    foreach ($rows as $r) {
        if (preg_match('/^' . preg_quote($prefix, '/') . '-(\d+)$/', (string)$r[$col], $m))
            $max = max($max, (int)$m[1]);
    }
    for ($try = 1; $try <= 50; $try++) {
        $code = sprintf("%s-%05d", $prefix, $max + $try);
        if (!ops_val("SELECT 1 FROM $table WHERE $col=? LIMIT 1", [$code])) return $code;
    }
    // Refusing beats handing back a duplicate reference somebody will quote back.
    throw new RuntimeException("Could not allocate a free $prefix number. Try again.");
}
// ---------------------------------------------------------------------------
//  §b — is this party's master record fit to work against?
//
//  A client added in a hurry from a call has a name and nothing else: no address
//  to travel to, nobody to ring, no tax identity to invoice. The gap is not felt
//  on the day it is created — it is felt weeks later by the engineer standing at
//  a gate, or by the accountant who cannot raise the bill. So the details are
//  asked for while the coordinator still has the client on the phone.
//
//  Returns what is missing, in plain words. An empty array means the record is
//  complete. Sites and manufacturers need less than clients — nobody invoices a
//  site — so the list depends on the role the party is being used in.
// ---------------------------------------------------------------------------
// ---------------------------------------------------------------------------
//  Pre-order control — a client on HOLD or BLOCKED (Blocked-Client check).
//  Generic and reason-driven: a manager puts a client on hold (warn) or blocks
//  them (stop), and raising a quote or a call for them surfaces it. Nothing is
//  hardcoded — the reasons are free text and the states are the two below.
// ---------------------------------------------------------------------------
//  OA-04 (owner, 29 Nov 2026 — "there is no status 'blocked'"; release 2 OK): one
//  list. A hold is only "On hold" now. A client already marked BLOCKED keeps its
//  stored value and reason — nothing is rewritten — and simply reads "On hold";
//  it is still refused new work exactly as before (partner_trade_block()).
const PARTNER_HOLD_STATES = ['' => 'Active (no hold)', 'HOLD' => 'On hold', 'BLOCKED' => 'On hold'];
// What the Client holds screen offers for a NEW hold.
const PARTNER_HOLD_OFFER = ['' => 'Active (no hold)', 'HOLD' => 'On hold'];
// The hold state of a client, or null when none / not applicable. Returns
// ['status'=>'HOLD'|'BLOCKED', 'reason'=>..., 'label'=>...].
function partner_hold($id) {
    $id = (int)$id; if (!$id) return null;
    $p = ops_one("SELECT hold_status, hold_reason FROM business_partners WHERE id=?", [$id]);
    if (!$p) return null;
    $st = strtoupper(trim((string)($p['hold_status'] ?? '')));
    if ($st !== 'HOLD' && $st !== 'BLOCKED') return null;
    return ['status' => $st, 'reason' => (string)($p['hold_reason'] ?? ''), 'label' => PARTNER_HOLD_STATES[$st] ?? $st];
}
// Set / clear a client's hold. $status '' clears it. Returns true on success.
function partner_hold_set($id, $status, $reason = '') {
    $id = (int)$id; if (!$id) return false;
    $status = strtoupper(trim((string)$status));
    if ($status === 'BLOCKED') $status = 'HOLD';            // OA-04 — no new "Blocked"
    if (!array_key_exists($status, PARTNER_HOLD_STATES)) $status = '';
    db()->prepare("UPDATE business_partners SET hold_status=?, hold_reason=? WHERE id=?")
        ->execute([$status, $status === '' ? '' : substr(trim((string)$reason), 0, 400), $id]);
    if (function_exists('act_log')) act_log('PARTNER', $id, 'HOLD', $status === '' ? 'Hold cleared' : ('Set ' . (PARTNER_HOLD_STATES[$status] ?? $status)), ['partner_id' => $id]);
    return true;
}
// The owner's rule, 2026-10-20 (Sales audit D-12): "Nothing, only the payment
// reminder. They can be unblocked by a person." A customer who is blacklisted,
// inactive, on hold or blocked gets NOTHING new — no enquiry, quotation,
// approval, sending, acceptance, contract, work order or job — until an
// authorised person unblocks them. What they already owe is still invoiced and
// reminded, and their payments are still received: that is the payment
// reminder, and refusing it would only stop the company being paid.
// Returns '' when new business is open, else the sentence that says why not and
// how to clear it. Reads BOTH status systems: the customer's own status and the
// credit hold.
const PARTNER_TRADE_BLOCK_STATUSES = ['BLACKLISTED', 'INACTIVE', 'ON_HOLD'];
// Every status but Active and Prospect needs its reason — including a status
// the company added to its own list (e.g. "Rejected").
function partner_status_needs_reason($status) {
    return !in_array(strtoupper(trim((string) $status)), ['', 'ACTIVE', 'PROSPECT'], true);
}
// '' when fine, else the sentence that says what is missing.
function partner_status_reason_problem($status, $reason) {
    if (!partner_status_needs_reason($status) || trim((string) $reason) !== '') return '';
    $lab = (function_exists('lk_options_or') ? lk_options_or('partner_status', STATUSES) : STATUSES)[strtoupper((string) $status)] ?? $status;
    return 'Please give the reason for marking it "' . $lab . '" — it is shown to everyone who opens the record.';
}
function partner_trade_block($id) {
    $id = (int)$id; if (!$id) return '';
    try { $p = ops_one("SELECT COALESCE(NULLIF(display_name,''), legal_name) nm, status, status_reason, hold_status, hold_reason FROM business_partners WHERE id=?", [$id]); }
    catch (Throwable $e) { $p = ops_one("SELECT COALESCE(NULLIF(display_name,''), legal_name) nm, status, hold_status, hold_reason FROM business_partners WHERE id=?", [$id]); }
    if (!$p) return '';
    $st = strtoupper(trim((string)($p['status'] ?? '')));
    $hs = strtoupper(trim((string)($p['hold_status'] ?? '')));
    $who = (string)($p['nm'] ?: ('This ' . Tl('client')));
    if (in_array($st, PARTNER_TRADE_BLOCK_STATUSES, true))
        return $who . ' is ' . strtolower(STATUSES[$st] ?? $st) . (trim((string)($p['status_reason'] ?? '')) !== '' ? ' (' . trim((string)$p['status_reason']) . ')' : '') . '. Nothing new can be raised for them — only payment reminders — '
             . 'until someone allowed to edit the ' . Tl('client') . ' record makes them Active again.';
    if ($hs === 'HOLD' || $hs === 'BLOCKED')
        return $who . ' is ' . strtolower(PARTNER_HOLD_STATES[$hs] ?? $hs) . (trim((string)$p['hold_reason']) !== '' ? ' (' . trim((string)$p['hold_reason']) . ')' : '')
             . '. Nothing new can be raised for them — only payment reminders — until a manager clears it under Client holds.';
    return '';
}
// Whether a BLOCKED client should stop a non-manager from raising work. Managers
// (coordinator level and up) may proceed past a block with the warning shown.
// Superseded by partner_trade_block() on every door that raises new business
// (owner's rule D-12); kept for any caller that only wants the old answer.
function partner_hold_blocks($id) {
    $h = partner_hold($id);
    if (!$h || $h['status'] !== 'BLOCKED') return false;
    return !(function_exists('is_coordinator_level') && is_coordinator_level());
}
// Admin screen: put clients on hold / block them, or clear it.
function ops_client_holds($method) {
    ops_require(is_master() || can('settings.manage') || (function_exists('is_coordinator_level') && is_coordinator_level()), 'You cannot manage client holds.');
    if ($method === 'POST') {
        $cid = (int)($_POST['client_id'] ?? 0);
        $st  = strtoupper(trim((string)($_POST['hold_status'] ?? '')));
        $reason = trim((string)($_POST['hold_reason'] ?? ''));
        if (!$cid) { flash('Choose a client.', 'error'); redirect('/client-holds'); }
        if (($st === 'HOLD' || $st === 'BLOCKED') && $reason === '') { flash('A reason is required to put a client on hold or block them.', 'error'); redirect('/client-holds'); }
        partner_hold_set($cid, $st, $reason);
        flash($st === '' ? 'Hold cleared.' : ('Client set to ' . (PARTNER_HOLD_STATES[$st] ?? $st) . '.'));
        redirect('/client-holds');
    }
    $held = ops_all("SELECT id, COALESCE(NULLIF(display_name,''),legal_name) nm, hold_status, hold_reason
        FROM business_partners WHERE is_client=1 AND " . partner_office_sql() . " AND hold_status IN ('HOLD','BLOCKED') ORDER BY nm");
    $clients = ops_all("SELECT id, COALESCE(NULLIF(display_name,''),legal_name) nm FROM business_partners WHERE is_client=1 AND " . partner_office_sql() . " ORDER BY nm");
    view('ops/client_holds', ['held' => $held, 'clients' => $clients]);
    return true;
}
// Admin screen: configure the pre-order review checklist (Enquiry/Tender/Contract).
function ops_preorder_checklist($method) {
    ops_require(is_master() || can('settings.manage') || can('crm.quote.approve'), 'You cannot configure the pre-order checklist.');
    if ($method === 'POST') {
        $on  = !empty($_POST['enabled']) ? '1' : '';
        $req = !empty($_POST['require_all']) ? '1' : '';
        $items = [];
        foreach (preg_split('/\r?\n/', (string)($_POST['items'] ?? '')) as $ln) { $ln = trim($ln); if ($ln !== '') $items[] = mb_substr($ln, 0, 300); }   // letters, not bytes (SALB-038)
        setting_set('preorder_checklist_on', $on);
        setting_set('preorder_checklist_require', $req);
        //  DEF-04: quotations already ticked keep the points they were ticked against.
        if (function_exists('preorder_checklist_items') && preorder_checklist_items() !== $items) preorder_checklist_freeze_started(preorder_checklist_items());
        setting_set('preorder_checklist_items', implode("\n", $items));
        flash('Pre-order checklist saved.' . ($on ? '' : ' (It is switched off, so it will not appear on quotations.)'));
        redirect('/preorder-checklist');
    }
    $items = (string)setting_get('preorder_checklist_items', '');
    if (trim($items) === '') $items = preorder_checklist_default();
    view('ops/preorder_checklist', [
        'enabled' => preorder_checklist_enabled(),
        'require_all' => preorder_checklist_require_all(),
        'items' => $items,
    ]);
    return true;
}
/** An address someone can travel to: a street, a town, a village or a city is on it. */
function partner_address_usable(array $a) {
    foreach (['line1', 'line2', 'town_village', 'village', 'city'] as $k)
        if (trim((string)($a[$k] ?? '')) !== '') return true;
    return false;
}
function partner_missing($id, $role = 'client') {
    $id = (int)$id;
    if (!$id) return [];
    $p = ops_one("SELECT * FROM business_partners WHERE id=?", [$id]);
    if (!$p) return [];
    $miss = [];
    if ($role === 'client' && trim((string)($p['gstin'] ?? '')) === '' && trim((string)($p['pan'] ?? '')) === '')
        $miss[] = 'GSTIN or PAN';
    //  Owner, 29 Nov 2026: a client is complete when ANY of its addresses can be
    //  travelled to — a street, a town, a village or a city. Only looking at the
    //  first address wrongly flagged a client whose first entry was a billing
    //  location saved with just its GSTIN, or a site with only its town filled.
    $addrs = ops_all("SELECT * FROM partner_addresses WHERE partner_id=? ORDER BY is_primary DESC, id", [$id]) ?: [];
    if (!$addrs) $miss[] = 'an address';
    else {
        $usable = false; $bad = '';
        foreach ($addrs as $a) {
            if (partner_address_usable($a)) { $usable = true; break; }
            if ($bad === '') $bad = trim((string)($a['label'] ?? '')) ?: ((lk_options_or('address_type', ADDRESS_TYPES)[$a['address_type'] ?? ''] ?? '') ?: 'address');
        }
        if (!$usable) $miss[] = 'a usable address (the ' . $bad . ' address has no street, town, village or city)';
    }
    $contacts = ops_all("SELECT * FROM partner_contacts WHERE partner_id=?", [$id]);
    if (!$contacts) $miss[] = 'a contact person';
    else {
        $hasPhone = false; $hasMail = false;
        foreach ($contacts as $c) {
            if (trim((string)($c['mobile'] ?: $c['phone'])) !== '') $hasPhone = true;
            if (trim((string)$c['email']) !== '') $hasMail = true;
        }
        if (!$hasPhone) $miss[] = 'a contact mobile number';
        // A site's paperwork travels by hand; only a client is e-mailed.
        if (!$hasMail && $role === 'client') $miss[] = 'a contact e-mail address';
    }
    return $miss;
}
// The same question, phrased for a sentence: "no address, no contact person".
function partner_missing_text($id, $role = 'client') {
    $m = partner_missing($id, $role);
    if (!$m) return '';
    if (count($m) === 1) return $m[0];
    $last = array_pop($m);
    return implode(', ', $m) . ' and ' . $last;
}

// ---------------------------------------------------------------------------
//  A call is raised against a quotation (§a.i, §a.ii, §a.iv)
//
//  Everything commercial was already agreed when the quote was won, so the call
//  inherits it instead of the coordinator re-typing it: contract number, the
//  types of inspection sold, product category, value and the basis it is
//  charged on. Re-typing is how a call ends up billed differently from what was
//  quoted.
// ---------------------------------------------------------------------------
// $keep: the quotation the call is already linked to. It is always offered, even
// when it has since been revised, expired or moved on — otherwise the picker did
// not show it, fell back to "none", and saving the call cleared the link (MOD-REP,
// owner, 9 Nov 2026: "quotation is already linked with the call but when I
// submitted the call it said no quotation is attached").
function call_quotes_for_client($clientId, $keep = 0) {
    $clientId = (int)$clientId; $keep = (int)$keep;
    if (!$clientId) return [];
    $rows = ops_all("SELECT id, quote_no, rev, contract_number, total_amount, status, subject, payment_terms
                    FROM quotations
                    WHERE client_id=? AND is_current=1 AND status IN ('ACCEPTED','APPROVED','SENT')
                    ORDER BY (status='ACCEPTED') DESC, id DESC", [$clientId]) ?: [];
    if ($keep && !in_array($keep, array_map(fn($r) => (int)$r['id'], $rows), true)) {
        $k = ops_one("SELECT id, quote_no, rev, contract_number, total_amount, status, subject, payment_terms, is_current
                      FROM quotations WHERE id=? AND (client_id=? OR client_id IS NULL)", [$keep, $clientId]);
        if ($k) { $k['kept'] = 1; array_unshift($rows, $k); }
    }
    return $rows;
}
// The header + line items of a quote, shaped for the call form's pickers.
function call_quote_context($quoteId) {
    $quoteId = (int)$quoteId;
    if (!$quoteId) return null;
    $q = ops_one("SELECT * FROM quotations WHERE id=?", [$quoteId]);
    if (!$q) return null;
    $lines = ops_all("SELECT id, line_no, sbu, service_type, description, qty, unit, rate, amount, activity_id, office_id, location_id
                      FROM quote_lines WHERE quote_id=? ORDER BY line_no, id", [$quoteId]);
    return ['quote' => $q, 'lines' => $lines];
}

// ---------------------------------------------------------------------------
//  Visit dates (§a.vi, §a.vii, §b.vi)
//
//  Three ways a client asks for the work, all stored as one list of dates:
//    - a single day
//    - a handful of named days
//    - "every Monday and Thursday until the 30th" — expanded here, and still
//      fully editable afterwards, because site plans change.
// ---------------------------------------------------------------------------
function call_dates_parse($csv) {
    $out = [];
    foreach (explode(',', (string)$csv) as $d) {
        $d = trim($d);
        if ($d !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) $out[] = $d;
    }
    $out = array_values(array_unique($out));
    sort($out);
    return $out;
}
function call_dates_csv(array $dates) { return implode(',', call_dates_parse(implode(',', $dates))); }
// Expand "these weekdays, from this start, until this end" into actual dates.
// $weekdays are ISO numbers 1..7 (Monday..Sunday). Capped so a careless end date
// cannot generate thousands of rows.
function call_expand_pattern($startDate, $endDate, array $weekdays, $cap = 60) {
    $start = strtotime((string)$startDate); $end = strtotime((string)$endDate);
    if (!$start || !$end || $end < $start || !$weekdays) return [];
    $want = array_flip(array_map('intval', $weekdays));
    $out = []; $t = $start;
    while ($t <= $end && count($out) < $cap) {
        if (isset($want[(int)date('N', $t)])) $out[] = date('Y-m-d', $t);
        $t = strtotime('+1 day', $t);
    }
    return $out;
}
const WEEKDAY_NAMES = [1=>'Monday', 2=>'Tuesday', 3=>'Wednesday', 4=>'Thursday', 5=>'Friday', 6=>'Saturday', 7=>'Sunday'];
function weekdays_label($csv) {
    $out = [];
    foreach (explode(',', (string)$csv) as $d) { $d = (int)trim($d); if (isset(WEEKDAY_NAMES[$d])) $out[] = substr(WEEKDAY_NAMES[$d], 0, 3); }
    return implode(', ', $out);
}

// ---------------------------------------------------------------------------
//  Inter-office credit, stated in plain words (§a.viii)
//
//  Every office both contracts and executes, depending on whose client it is.
//  When the office that holds the contract is not the office doing the work,
//  the contracting office pays the executing office a credit in rupees. This
//  builds the sentence the screens show, so nobody has to work it out.
// ---------------------------------------------------------------------------
// ---------------------------------------------------------------------------
//  Where did the time go? (§a.ix)
//
//  Four moments matter on a call: the client asked, we forwarded it to the
//  office that will do it, we put an engineer on it, and the engineer is
//  scheduled. The gaps between them are where delay hides, so they are computed
//  once here and shown on the register and in its export.
// ---------------------------------------------------------------------------
function call_lead_times($c) {
    $d = function ($v) { $v = substr((string)$v, 0, 10); return ($v !== '' && strtotime($v)) ? strtotime($v) : null; };
    $recv  = $d($c['call_received_date'] ?? '');
    $fwd   = $d($c['forwarded_at'] ?? '');
    $alloc = $d($c['allocated_at'] ?? '');
    $sched = $d($c['sched_date'] ?? '');
    $need  = $d($c['inspection_required_date'] ?? '');
    $days = fn($a, $b) => ($a && $b) ? (int)round(($b - $a) / 86400) : null;
    $out = [
        'to_forward'  => $days($recv, $fwd),
        'to_allocate' => $days($fwd, $alloc),
        'to_schedule' => $days($recv, $sched),
        // Positive = the engineer is scheduled AFTER the date the client wanted.
        'delay'       => $days($need, $sched),
        'unallocated_days' => (!$alloc && $recv) ? (int)round((time() - $recv) / 86400) : null,
    ];
    $out['late'] = ($out['delay'] !== null && $out['delay'] > 0)
        || ($need && !$sched && $need < time());   // wanted by now, still nothing scheduled
    return $out;
}

function credit_explainer($contractingOfficeId, $executingOfficeId) {
    $c = $contractingOfficeId ? office((int)$contractingOfficeId) : null;
    $e = $executingOfficeId ? office((int)$executingOfficeId) : null;
    if (!$e || !$c || (int)$c['id'] === (int)$e['id']) {
        return ['cross' => false, 'text' => 'One office both holds the contract and does the work, so there is no inter-office credit — only the value billable to the client.'];
    }
    return ['cross' => true, 'from' => $c['name'], 'to' => $e['name'],
        'text' => $c['name'] . ' holds this contract and ' . $e['name'] . ' will do the work, so '
                . $c['name'] . ' gives ' . $e['name'] . ' a credit in ' . cur_sym()
                . '. Enter what ' . $e['name'] . ' is to receive; they can revert with the figure they need.'];
}

// May this person see a party's contact / commercial detail? One line, asked by
// every JSON endpoint that serves it, so the two doors cannot drift apart.
// A party that no longer exists answers "no" rather than throwing.
// Whose revenue may the person reading a report see on THIS job? A master, or
// anyone whose scope is company-wide, reads the company's figure. Everybody else
// reads their own office's share — and on a cross-office job that is the credit,
// not the client's invoice. Returns an office id, or null for the whole company.
function reports_revenue_office($job) {
    if (function_exists('is_master') && is_master()) return null;
    $off = function_exists('scope_offices') ? scope_offices() : 'ALL';
    if ($off === 'ALL' || !is_array($off) || !$off) return null;
    $ids = array_map('intval', $off);
    // The office in scope that actually has a part in this job. Contracting first:
    // where one office both sells and executes, either answer is the same figure.
    foreach (['contracting_office_id', 'executing_office_id'] as $col) {
        $v = (int) ($job[$col] ?? 0);
        if ($v && in_array($v, $ids, true)) return $v;
    }
    return $ids[0];
}
function partner_readable($partnerId) {
    if (!function_exists('partner_view_level')) return true;
    $row = ops_one("SELECT id, home_branch_id FROM business_partners WHERE id=?", [(int)$partnerId]);
    if (!$row) return false;
    return partner_view_level($row) === 'FULL';
}
function clients_list() { return ops_all("SELECT id, legal_name, display_name FROM business_partners WHERE is_client=1 AND " . partner_office_sql() . " ORDER BY legal_name"); }
function vendors_list() { return ops_all("SELECT id, legal_name, display_name, home_branch_id FROM business_partners WHERE is_vendor=1 AND " . partner_office_sql() . " ORDER BY legal_name"); }
//  Owner, 29 Nov 2026 (Q-5): the vendor on an inspection call may sit near ANOTHER office —
//  its "nearest executing office". Its name is basic identity, which every office may
//  see (partner_access_level(): contact and commercial details stay with the owning
//  office), so the call's vendor box lists your offices' vendors first and then every
//  other vendor with the office it sits near. Nothing else of theirs is shown.
function vendors_for_call() {
    $mine = vendors_list(); $seen = [];
    foreach ($mine as $v) $seen[(int)$v['id']] = true;
    $others = ops_all("SELECT p.id, p.legal_name, p.display_name, p.home_branch_id, o.name office_name FROM business_partners p
                       LEFT JOIN offices o ON o.id=p.home_branch_id
                       WHERE p.is_vendor=1 AND COALESCE(p.status,'ACTIVE')='ACTIVE' ORDER BY p.legal_name") ?: [];
    foreach ($others as $v) {
        if (isset($seen[(int)$v['id']])) continue;
        //  Owner, 1 Dec 2026 (IC-14): the plain name only — picking it sets the executing office.
        $v['display_name'] = pname($v);
        $mine[] = $v;
    }
    return $mine;
}
function offices_list() { return ops_all("SELECT * FROM offices ORDER BY is_ahmedabad DESC, name"); }
function office($id) { return $id ? ops_one("SELECT * FROM offices WHERE id=?", [$id]) : null; }

// ---- Client/Vendor coding: BRANCH-YY-SHORTNAME-SEQ (e.g. AHM-26-KAVER-00042) ----
function branch_abbr($branchId) {
    $o = $branchId ? office($branchId) : null;
    if (!$o) $o = ops_one("SELECT * FROM offices WHERE is_ahmedabad=1 LIMIT 1");
    //  An office with no short code: the first three letters of its name — "Ahmedabad"
    //  → AHM, "Mumbai" → MUM. (It used to take letters 5–7, so "Ahmedabad" became DAB —
    //  owner, 1 Dec 2026, CP-01.) Numbers already given out are never rewritten.
    $code = $o ? (trim((string)$o['code']) !== '' ? $o['code'] : substr(preg_replace('/[^A-Za-z]/', '', (string)$o['name']), 0, 3)) : 'AHM';
    return strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $code), 0, 4)) ?: 'AHM';
}
function partner_short_name($name) {
    $n = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', normalize_name($name)));
    return substr($n, 0, 5) ?: 'XXXXX';
}
//  ONE numbering rule for every firm, whichever door it comes in by (owner,
//  18 Nov 2026: "the firm shall be universal … nothing duplicate"). The full
//  form, lead → customer, deal → customer, a quote for a new name, a branch
//  company, the Excel import and a Connect registration all call this, so a
//  firm is AHM-26-TATAP-00007 wherever it was first typed. Codes already on
//  file are never rewritten — they are printed on invoices and quotations.
//
//  The running number is the highest one under this office + year, read from
//  every code (not the alphabetically last one: AHM-26-ZETA-00002 sorts after
//  AHM-26-TATAP-00005, and taking ITS number repeated 00003 for the next firm).
function gen_partner_code($branchId, $name) {
    $bc = branch_abbr($branchId);
    $yy = substr((string)date('Y'), 2, 2);
    $prefix = "$bc-$yy-";
    $max = 0;
    foreach (ops_all("SELECT code FROM business_partners WHERE code LIKE ?", ["$prefix%"]) ?: [] as $r)
        if (preg_match('/-(\d{5})$/', (string) $r['code'], $m)) $max = max($max, (int) $m[1]);
    $short = partner_short_name($name);
    do { $code = sprintf("%s-%s-%s-%05d", $bc, $yy, $short, ++$max); }
    while (ops_val("SELECT 1 FROM business_partners WHERE code=?", [$code]));
    return $code;
}
// "Other (add new)…" on a lookup dropdown → create the value and return its code.
function resolve_new_lookup($typeKey, $val, $newText) {
    if ($val !== '__new__') return $val;
    $newText = trim($newText);
    if ($newText === '') return '';
    $code = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $newText), 0, 20)) ?: strtoupper(substr(md5($newText), 0, 8));
    lk_ensure_value($typeKey, $code, $newText);
    return $code;
}
// Find an existing company by GSTIN / PAN / TAN / normalized name (avoids duplicates).
/**
 * Does this company already exist? Returns ['row','by','confidence'] or null.
 *
 * Phase 6 · Batch 3 (owner decision Q20) — the result now says HOW SURE it is,
 * because the callers need to treat the two cases differently and could not:
 *
 *   EXACT     an authoritative identifier matched — GSTIN, PAN or TAN. The tax
 *             authority has already decided these name one legal entity, so a
 *             caller may refuse on them.
 *   POSSIBLE  only the normalised NAME matched. Two genuinely different
 *             companies share a name often enough that this may warn, suggest
 *             or ask — but it must never be treated as proof, and it must never
 *             become an absolute blocker.
 *
 * ADDITIVE: 'row' and 'by' are unchanged, so every existing caller keeps
 * working exactly as before. No second detector is introduced.
 */
// ===========================================================================
//  RETIRED ORGANISATIONS AND WHERE THEY WENT
//  Phase 6 · Batch 3 corrective (R1 · R4 · R5 · Q28)
//
//  `MERGED` is the one company status the dropdown cannot produce. It is written
//  by the merge screen alone, and it means: a human already decided this record
//  was a duplicate and retired it in favour of another.
//
//  The duplicate detector had never heard of it, and both consequences were
//  user-visible. The dashboard kept reporting the pair as duplicates after the
//  merge, so the product's own remedy could not clear its own warning — for
//  ever. And because the merge leaves the retired record's tax identifiers in
//  place (deliberately: erasing them would destroy the evidence of why the two
//  were ever linked), a new registration carrying that GSTIN was matched
//  against the dead record rather than the live one.
//
//  The rule these functions serve, in one line:
//      STATUS MAY MAKE THE SYSTEM SAY LESS. IT MUST NEVER MAKE IT ALLOW MORE.
//  So a retired record is still MATCHED (R3 — a dormant, on-hold or blacklisted
//  company must not be able to re-register itself as a clean new record), and
//  only the WARNING is suppressed (R1). Anything unrecognised counts as live
//  (R5): a tenant renaming a status code must never switch protection off.
// ===========================================================================

//  The only status that means "already resolved". Everything else — ACTIVE,
//  INACTIVE, ON_HOLD, BLACKLISTED, PROSPECT, a code a tenant invented, a blank,
//  a NULL — is live as far as identity is concerned.
const PARTNER_STATUS_RETIRED = 'MERGED';

//  The same rule, written for SQL. One definition, two languages — so a finding
//  and a check can never disagree about which records still count.
const PARTNER_LIVE_SQL = "UPPER(TRIM(COALESCE(status,''))) <> '" . PARTNER_STATUS_RETIRED . "'";

/** Has this record been retired by a merge? Unknown or missing = NO (fail safe). */
function partner_is_retired($status) {
    return strtoupper(trim((string)$status)) === PARTNER_STATUS_RETIRED;
}

/**
 * Follow a retired organisation to the record that replaced it.
 *
 * Returns the surviving organisation's id, or the id it was given when that
 * record is live (or when the trail cannot be followed). Chains are followed —
 * A merged into B, B later merged into C answers C — and a cycle, which no
 * legitimate merge can create but a hand-edited database can, terminates
 * instead of hanging.
 *
 * Tenant safety (§15): every read is db(), which IS this tenant's database.
 * One database per tenant means a pointer cannot even name another tenant's
 * record, and an id is never treated as permission to see anything.
 */
function partner_survivor($id) {
    $id = (int)$id;
    if ($id <= 0) return 0;
    $seen = [];
    while ($id > 0 && !isset($seen[$id])) {
        $seen[$id] = true;
        try { $r = ops_one("SELECT id, merged_into_id FROM business_partners WHERE id=?", [$id]); }
        catch (Throwable $e) { return $id; }            // no column on an older install
        if (!$r) return 0;                               // the record is gone
        $next = (int)($r['merged_into_id'] ?? 0);
        if ($next <= 0 || $next === $id) return $id;
        $id = $next;
    }
    return $id;
}

function find_duplicate_partner($name, $gstin, $pan, $tan, $excludeId = 0) {
    $g = strtoupper(clean_gstin($gstin)); $p = strtoupper(trim($pan)); $t = strtoupper(trim($tan)); $norm = normalize_name($name);
    $nameHit = null;
    //  R3 · R5 — EVERY record is scanned, whatever its status. Narrowing this to
    //  ACTIVE would be the whole defect in one line: a company that is dormant,
    //  on hold, blacklisted or retired could then register itself again as a
    //  clean new record, and status is a tenant-editable dropdown that nothing
    //  else enforces. Status never widens what is allowed.
    $cols = 'id, code, legal_name, gstin, pan, tan, status';
    $rows = null;
    try { $rows = ops_all("SELECT $cols, merged_into_id FROM business_partners WHERE id <> ?", [$excludeId]); }
    catch (Throwable $e) { $rows = ops_all("SELECT $cols FROM business_partners WHERE id <> ?", [$excludeId]); }
    //  Owner, 21 Nov 2026 (D1): one customer is one PAN, billed at one or more
    //  places. A GSTIN held as a billing location of a customer is that customer
    //  just as surely as its main GSTIN.
    //  Only the billing-location case is decided here: a main GSTIN is matched in
    //  the loop below, which keeps the retired-record detail (dup_hit's 'retired'
    //  and 'matched') that staff are shown.
    if ($g && function_exists('custid_gstin_owner') && ($own = custid_gstin_owner($g, (int) $excludeId)) && !empty($own['addr_id'])) {
        $ownRow = ops_one("SELECT bp.id, bp.code, bp.legal_name, bp.gstin, bp.pan, bp.tan, bp.status
                             FROM partner_addresses pa JOIN business_partners bp ON bp.id = pa.partner_id WHERE pa.id=?", [(int) $own['addr_id']]);
        if ($ownRow) return dup_hit($ownRow, 'GSTIN', 'EXACT');
    }
    $panHit = null;
    foreach ($rows ?: [] as $r) {
        if ($g && $r['gstin'] && strtoupper($r['gstin']) === $g) return dup_hit($r, 'GSTIN', 'EXACT');
        //  The same PAN with a DIFFERENT GSTIN is the same company in another state:
        //  not a second customer, and not a refusal either — a new billing location
        //  of the one on file ('LOCATION'). Remembered, so an exact GSTIN further
        //  down the list still wins.
        if ($p && $r['pan'] && strtoupper($r['pan']) === $p) {
            if ($g && trim((string) $r['gstin']) !== '' && strtoupper($r['gstin']) !== $g) { if ($panHit === null) $panHit = dup_hit($r, 'PAN', 'LOCATION'); continue; }
            return dup_hit($r, 'PAN', 'EXACT');
        }
        if ($t && ($r['tan'] ?? '') && strtoupper($r['tan']) === $t) return dup_hit($r, 'TAN', 'EXACT');
        //  A name hit is remembered but NOT returned yet: an authoritative
        //  identifier further down the list outranks it, and returning the name
        //  first would report POSSIBLE for something the tax id proves EXACT.
        if ($nameHit === null && $norm !== '' && normalize_name($r['legal_name']) === $norm)
            $nameHit = dup_hit($r, 'name', 'POSSIBLE');
    }
    return $panHit ?? $nameHit;
}

// Another company's contact with the same mobile or e-mail (owner, test book
// SAL-001: "there is no option to cross check the contact person, mobile,
// email … duplicacy and flag it"). A FLAG, not a refusal: one consultant or
// agent can genuinely act for two clients, so the person saving decides.
// Mobiles compare on their last 10 digits, so +91 98250 12345 = 9825012345.
function partner_contact_clash($mobile, $email, $excludePartnerId) {
    $tail = fn($n) => substr(preg_replace('/\D+/', '', (string) $n), -10);
    $digits = $tail($mobile); $mail = strtolower(trim((string) $email));
    if (strlen($digits) < 10 && $mail === '') return [];
    $out = [];
    $rows = ops_all("SELECT c.name, c.email, c.mobile, c.phone, p.id AS pid, p.code, p.legal_name
                       FROM partner_contacts c JOIN business_partners p ON p.id = c.partner_id
                      WHERE c.partner_id <> ?", [(int) $excludePartnerId]) ?: [];
    foreach ($rows as $r) {
        $by = (strlen($digits) === 10 && ($tail($r['mobile'] ?? '') === $digits || $tail($r['phone'] ?? '') === $digits)) ? 'mobile'
            : (($mail !== '' && strtolower(trim((string) ($r['email'] ?? ''))) === $mail) ? 'e-mail' : '');
        if ($by !== '') $out[(int) $r['pid']] = $r['code'] . ' — ' . $r['legal_name'] . ' (' . $r['name'] . ', same ' . $by . ')';
    }
    return array_values($out);
}
function partner_contact_clash_msg(array $hits) {
    if (!$hits) return '';
    return 'Please check: this contact is also listed for ' . implode('; ', array_slice($hits, 0, 3))
         . (count($hits) > 3 ? ' and ' . (count($hits) - 3) . ' more' : '') . '.';
}

/**
 * Package a matched row, resolving a retired record to the one that replaced it.
 *
 * R4 — the match is made against the record that carries the identifier (which
 * may be a retired one, because a merge deliberately leaves its identifiers
 * intact as evidence), but what the caller is HANDED is the organisation that
 * actually trades. Without this, everyone who matched a merged company was sent
 * to a dead record: staff were told to "open it and add the role", and a public
 * applicant would be offered a claim on an organisation that no longer exists.
 *
 * `matched` keeps the record the identifier was actually found on, so the trail
 * still shows what was recognised and why. Nothing is inferred from names or tax
 * identifiers — only the explicit pointer the merge wrote.
 */
function dup_hit(array $r, $by, $confidence) {
    $hit = ['row' => $r, 'by' => $by, 'confidence' => $confidence,
            'retired' => partner_is_retired($r['status'] ?? ''), 'matched' => $r];
    if (!$hit['retired']) return $hit;
    $live = partner_survivor((int)$r['id']);
    if ($live > 0 && $live !== (int)$r['id']) {
        $row = ops_one("SELECT id, code, legal_name, gstin, pan, tan, status FROM business_partners WHERE id=?", [$live]);
        if ($row) $hit['row'] = $row;
    }
    return $hit;
}

/**
 * The shared guard for every staff-side organisation writer (Batch 3 · F5).
 *
 * One place asks the detector and turns its answer into a decision, so a writer
 * cannot forget — which is how `crm.php` came to create organisations with no
 * check at all, and `leads.php` to check the name only. It adds NO detection
 * logic of its own.
 *
 * Returns ['confidence'=>'EXACT'|'POSSIBLE'|'NONE', 'row'=>…|null, 'by'=>…,
 *          'message'=>a sentence a staff user can act on].
 */
function partner_find_or_problem($name, $gstin = '', $pan = '', $tan = '', $excludeId = 0) {
    $hit = find_duplicate_partner($name, $gstin, $pan, $tan, $excludeId);
    if (!$hit) return ['confidence' => 'NONE', 'row' => null, 'by' => '', 'message' => ''];
    $row = $hit['row']; $conf = (string)($hit['confidence'] ?? 'POSSIBLE');
    //  Staff see the record, because they are entitled to: this is the internal
    //  register. The PUBLIC path never uses this wording — see connect_org.php.
    $who = trim((string)($row['code'] ?? '')) . ' — ' . (string)($row['legal_name'] ?? '');
    if ($conf === 'LOCATION')
        return ['confidence' => $conf, 'row' => $row, 'by' => (string) $hit['by'],
                'message' => $who . ' already has this PAN, so it is the same company. Add '
                           . (function_exists('custid_state_name') ? custid_state_name(substr(clean_gstin($gstin), 0, 2)) . ' (' . clean_gstin($gstin) . ')' : clean_gstin($gstin))
                           . ' as a new billing location of it instead of a second ' . Tl('client') . '.'];
    return ['confidence' => $conf, 'row' => $row, 'by' => (string)$hit['by'],
            'message' => $conf === 'EXACT'
                ? 'This company already exists as ' . $who . ' (matched by ' . $hit['by'] . '). Open it and add the extra role instead of creating a second record.'
                : 'A company with this name already exists as ' . $who . '. Check it before adding another.'];
}

/**
 * Add a contact to an organisation, honouring the one-primary rule (Q22).
 *
 * At most ONE primary contact per organisation. Setting a new primary clears the
 * previous one — it is never deleted, because it is still a real contact.
 *
 * It deliberately imposes NO e-mail uniqueness: one person may legitimately be
 * the contact at several organisations, and inferring a human from an address is
 * exactly what this programme does not do.
 */
//  Phase 6 · Batch 3 (F8) — one place that records an organisation coming into
//  existence, or a near-duplicate being allowed through. Deliberately silent on
//  failure and deliberately OUTSIDE any transaction (invariant I41): an audit
//  that can fail a business write is worse than no audit at all.
function partner_audit_created($partnerId, $subject) {
    $partnerId = (int)$partnerId; if ($partnerId <= 0 || !function_exists('act_log')) return;
    try { act_log('PARTNER', $partnerId, 'SYSTEM', $subject); } catch (Throwable $e) { /* never fail the write */ }
}

// ===========================================================================
//  ONE PRIMARY CONTACT PER ORGANISATION — ENFORCED BY THE DATABASE
//  Phase 6 · Batch 3 corrective (A1 · Q24)
//
//  The previous implementation demoted the old primary in PHP and then inserted
//  the new one. Between those two statements another request can do the same
//  thing, and the adversarial audit showed exactly that: three concurrent
//  writers produced THREE primary contacts on MariaDB, 3 runs out of 3. There
//  was no transaction, no lock and no constraint — only a non-unique index.
//
//  A sequence of correct statements is not an invariant. The rule now lives in
//  the database: a generated column carries the organisation's id for exactly
//  those rows that claim to be primary, and a unique index over it means a
//  second primary cannot be written by anybody — not by a racing request, not
//  by a retry, not by a future writer that forgets, not by hand in SQL.
// ===========================================================================

//  NULL for every non-primary row, so ordinary contacts stay unlimited; the
//  organisation's id for a primary one, so a second primary collides with the
//  first. `<>0` rather than `=1` on purpose: any truthy flag means primary, so
//  an unexpected value fails SAFE (caught) rather than open (ignored).
const PARTNER_PRIMARY_KEY_EXPR = "CASE WHEN COALESCE(is_primary,0)<>0 THEN partner_id ELSE NULL END";

/**
 * Install the one-primary guard. Idempotent and safe to call on every path that
 * touches a contact.
 */
function partner_contact_migrate() {
    static $doneAt = -1;
    if ($doneAt === db_epoch()) return;
    //  Batch 3 (Gate 3) rule, unchanged: NEVER run DDL inside a transaction this
    //  function did not open — MariaDB commits implicitly on any DDL, which would
    //  silently commit somebody else's half-written business data. The marker is
    //  deliberately NOT set here, so the first call outside a transaction still
    //  installs the guard.
    try { if (db()->inTransaction()) return; } catch (Throwable $e) {}
    if (!function_exists('ensure_unique_generated_index')) return;
    ensure_unique_generated_index('partner_contacts', 'uq_primary', PARTNER_PRIMARY_KEY_EXPR,
                                  'uq_pcont_primary', 'partner_contact_reconcile_primaries');
    $doneAt = db_epoch();
}

/**
 * Existing data that already breaks the rule (A1 · Scenario C).
 *
 * A workspace upgraded from before the guard may already hold two primaries for
 * one organisation. The index cannot be built over that, and three things must
 * not happen: the boot must not fail over data we found there; no contact may be
 * deleted; and no survivor may be picked at random.
 *
 * So the repair is deterministic and non-destructive: the contact that was
 * primary FIRST — the lowest id, the earliest record — keeps the flag, and the
 * others are demoted. Nobody is removed, no field but the flag is touched, an
 * administrator can set a different primary afterwards in one click, and every
 * demotion is written to the organisation's trail so the change is not silent.
 */
function partner_contact_reconcile_primaries($table, $col, array $collisions) {
    foreach ($collisions as $c) {
        $pid = (int)($c['v'] ?? 0);
        if ($pid <= 0) continue;
        $keep = (int)ops_val("SELECT MIN(id) FROM partner_contacts
                               WHERE partner_id=? AND COALESCE(is_primary,0)<>0", [$pid]);
        if ($keep <= 0) continue;
        $demoted = ops_all("SELECT id, name FROM partner_contacts
                             WHERE partner_id=? AND id<>? AND COALESCE(is_primary,0)<>0 ORDER BY id", [$pid, $keep]) ?: [];
        if (!$demoted) continue;
        db()->prepare("UPDATE partner_contacts SET is_primary=0
                        WHERE partner_id=? AND id<>? AND COALESCE(is_primary,0)<>0")->execute([$pid, $keep]);
        if (function_exists('act_log')) {
            try {
                act_log('PARTNER', $pid, 'SYSTEM',
                    'More than one main contact was on file. The earliest (#' . $keep . ') was kept as the main contact and '
                    . count($demoted) . ' other(s) were changed to ordinary contacts — nobody was removed.',
                    ['kept' => $keep, 'demoted' => array_map(fn($d) => (int)$d['id'], $demoted)]);
            } catch (Throwable $e) {}
        }
    }
}

/** Was this exception the database refusing a second primary contact? */
function partner_contact_is_primary_clash(Throwable $e) {
    $m = $e->getMessage();
    return stripos($m, 'uq_pcont_primary') !== false || stripos($m, 'uq_primary') !== false;
}

function partner_contact_add($partnerId, array $in) {
    $partnerId = (int)$partnerId;
    if ($partnerId <= 0) return 0;
    $name = substr(trim((string)($in['name'] ?? '')), 0, 150);
    if ($name === '') return 0;
    $primary = !empty($in['is_primary']) ? 1 : 0;
    partner_contact_migrate();
    //  No false success: if the existing primary cannot be stood down, this
    //  contact is not written as primary at all.
    if ($primary && !partner_contact_clear_primary($partnerId)) return 0;
    $data = ['partner_id' => $partnerId, 'name' => $name,
             'email' => email_key($in['email'] ?? ''),
             'mobile' => substr(trim((string)($in['mobile'] ?? '')), 0, 40),
             'designation' => substr(trim((string)($in['designation'] ?? '')), 0, 120),
             'department' => substr(trim((string)($in['department'] ?? '')), 0, 120),
             'is_primary' => $primary];
    $cols = function_exists('existing_columns_only') ? existing_columns_only('partner_contacts', array_keys($data)) : array_keys($data);
    if (!$cols) return 0;
    $ph = implode(',', array_fill(0, count($cols), '?'));
    $write = fn() => db()->prepare("INSERT INTO partner_contacts (" . implode(',', $cols) . ") VALUES ($ph)")
                         ->execute(array_map(fn($c) => $data[$c], $cols));
    //  A1 · Scenario A/B — two requests may each demote the old primary and then
    //  insert. The database now refuses the second, so exactly one of them is
    //  holding the flag when the dust settles. The loser does not crash and does
    //  not silently write a non-primary contact: it stands the winner down and
    //  tries once more, which is the caller's stated intent. If it loses again
    //  the answer is no, not a second primary.
    try { $write(); }
    catch (Throwable $e) {
        if (!$primary || !partner_contact_is_primary_clash($e)) throw $e;
        if (!partner_contact_clear_primary($partnerId)) return 0;
        try { $write(); } catch (Throwable $e2) { return 0; }
    }
    return (int)db()->lastInsertId();
}

/** Stand every other contact on this organisation down from primary. Never deletes. */
//  Returns TRUE only when the organisation really has no other primary left.
//
//  This used to swallow its own failure. That is the quiet half of a broken
//  rule: the demote fails, nobody hears about it, the new primary is written
//  anyway, and the organisation ends up with TWO primary contacts — which is
//  exactly what the one-primary decision exists to prevent. A rule that cannot
//  be applied must say so, so the caller can refuse rather than report a
//  success that is not true.
function partner_contact_clear_primary($partnerId, $exceptId = 0) {
    $partnerId = (int)$partnerId;
    //  An older install without the column has no notion of a primary at all;
    //  there is nothing to demote and nothing is wrong.
    if (function_exists('column_exists') && !column_exists('partner_contacts', 'is_primary')) return true;
    try {
        db()->prepare("UPDATE partner_contacts SET is_primary=0 WHERE partner_id=? AND id<>? AND COALESCE(is_primary,0)=1")
            ->execute([$partnerId, (int)$exceptId]);
    } catch (Throwable $e) { return false; }
    //  Read it back. The UPDATE reporting success is not the same as the
    //  organisation having one primary, and it is the second that matters.
    try {
        return (int)ops_val("SELECT COUNT(*) FROM partner_contacts
                             WHERE partner_id=? AND id<>? AND COALESCE(is_primary,0)=1",
                            [$partnerId, (int)$exceptId]) === 0;
    } catch (Throwable $e) { return false; }
}
// Link inspector-role logins to a team-member row so they are deputable.
// The allocate list reads `inspectors`; a login without a linked team member
// (e.g. imported from the Excel register, which writes only `users`) can never
// be picked. This is the single source healer: for every active INSPECTOR-role
// user missing the link, create the team member and set users.inspector_id.
// Cheap to call repeatedly: when there is nothing unlinked the guard query
// returns no rows and it does no work.
// The active inspector-role logins that carry no team-member row — the
// historical backlog, reported so a person can see and act on it.
//
// Phase 6 · Batch 1 replaced a silent self-heal with this. Every CURRENT path
// that creates such a login already links it explicitly (the register import via
// org_import_link_team(), and the single-user form inline), so what remains is a
// finite backlog of older logins, not an ongoing need. Visibility is the point:
// a person who never appears for allocation should be a question on a screen,
// not a row quietly invented while somebody read a list.
function team_unlinked_logins() {
    try {
        return ops_all("SELECT id, username, first_name, last_name, email, home_office_id
                        FROM users
                        WHERE role='INSPECTOR' AND is_active=1
                          AND (inspector_id IS NULL OR inspector_id=0)
                        ORDER BY username") ?: [];
    } catch (\Throwable $e) { return []; }              // older schema without the column
}

// Give every unlinked active inspector-role login a team-member row and link it.
//
// R22 · I23 · I27 — this used to run INSIDE inspectors_list(), so merely READING
// any of seventeen screens created people. It is now an explicit action that
// checks its own authority rather than inheriting whatever gate the calling page
// happened to have, and it is transactional: the INSERT and the UPDATE either
// both land or neither does, so a failure can no longer leave a live team member
// that belongs to nobody and that the next pass would duplicate.
//
// Still idempotent: a login that already carries a link is not selected.
// Returns the number of logins linked.
function link_inspector_users() {
    if (!function_exists('team_member_create')) return 0;
    //  AUTHORITY — asked by the function, not by the caller. No new permission:
    //  this is the right the People screen already requires to link a login to a
    //  team member by hand.
    if (function_exists('can') && !(can('users.manage.branch') || can('users.manage.global'))) return 0;
    $rows = team_unlinked_logins();
    $done = 0;
    foreach ($rows as $u) {
        $name = trim(((string)($u['first_name'] ?? '')) . ' ' . ((string)($u['last_name'] ?? '')));
        if ($name === '') $name = trim((string)($u['username'] ?? ''));
        if ($name === '') continue;
        $tx = false;
        try { $tx = db()->beginTransaction(); } catch (\Throwable $e) { $tx = false; }
        try {
            $insId = team_member_create($name, 'FIELD', $u['home_office_id'] ?: null, (string)($u['email'] ?? ''));
            //  The UPDATE must actually land on the login this row is about. A
            //  match of nothing means the login has gone since it was read, and
            //  the team member created a moment ago must go with it.
            $st = db()->prepare("UPDATE users SET inspector_id=? WHERE id=? AND (inspector_id IS NULL OR inspector_id=0)");
            $st->execute([$insId, (int)$u['id']]);
            if (!$insId || $st->rowCount() < 1) throw new \RuntimeException('login vanished before the link could be written');
            if ($tx) db()->commit();
            $done++;
        } catch (\Throwable $e) {
            if ($tx) { try { db()->rollBack(); } catch (\Throwable $e2) {} }
        }
    }
    return $done;
}
//  Owner, 2 Dec 2026 (AL-10 b, answer "A"): what kind of team member a person is decides
//  whether they can be sent to site. Four kinds — the first three can be deputed; the last
//  never appears on an allocation and is refused if picked. One list, read everywhere.
const TEAM_ROLES = [
    'FIELD'  => 'Field — goes to site',
    'COORD'  => 'Coordinator / office-based — can be deputed',
    'OFFICE' => 'Back office — can be deputed',
    'NOSITE' => 'Back office — never sent to site',
];
//  RC-03 (owner, 5 Dec 2026 — B1 "Yes"): a person whose kind nobody chose takes it from their
//  login's role — Inspector / Senior Inspector go to site; a Coordinator or Assistant Manager
//  is office-based but can be deputed; everyone else (managers, finance, sales, admin) is
//  never sent to site. The admin can still set any person's kind by hand afterwards.
function team_role_for_login_role($role) {
    $role = strtoupper(trim((string)$role));
    if (function_exists('role_effective_key')) $role = (string) role_effective_key($role);
    if (in_array($role, ['INSPECTOR', 'SR_INSPECTOR'], true)) return 'FIELD';
    if (in_array($role, ['COORDINATOR', 'ASST_MANAGER'], true)) return 'COORD';
    return 'NOSITE';
}
//  The one-time correction of people already on file (B1): the column's default made every
//  login's team record read "Field — goes to site", so managers showed as engineers on
//  Availability. Runs ONCE per company (setting team_role_by_role_1205). Only touches a
//  person still on the default "Field" whose login role is not an inspector's AND who has
//  never been deputed (a manager who really goes to site keeps Field). Each change is in History.
function team_role_backfill_by_role() {
    if (!function_exists('setting_get') || (string) setting_get('team_role_by_role_1205', '') === '1') return 0;
    $n = 0;
    try {
        $rows = ops_all("SELECT i.id, i.name, u.role, u.is_superuser FROM inspectors i JOIN users u ON u.inspector_id=i.id
                         WHERE COALESCE(u.is_active,1)=1 AND COALESCE(NULLIF(i.team_role,''),'FIELD')='FIELD'
                           AND NOT EXISTS (SELECT 1 FROM jobs j WHERE j.inspector_id=i.id)") ?: [];
        foreach ($rows as $r) {
            $want = team_role_for_login_role(!empty($r['is_superuser']) ? 'MASTER_ADMIN' : $r['role']);
            if ($want === 'FIELD') continue;
            db()->prepare("UPDATE inspectors SET team_role=? WHERE id=?")->execute([$want, (int)$r['id']]);
            if (function_exists('idems_log')) { try { idems_log('inspector', (int)$r['id'], 'TEAM_KIND_BY_ROLE', ['field' => 'team_role', 'old' => 'FIELD', 'new' => $want,
                'reason' => 'Kind taken from the login role (' . $r['role'] . ') — owner, 5 Dec 2026']); } catch (Throwable $e) {} }
            $n++;
        }
        setting_set('team_role_by_role_1205', '1');
    } catch (Throwable $e) {}
    return $n;
}
function team_role_valid($v) { $v = strtoupper(trim((string)$v)); return isset(TEAM_ROLES[$v]) ? $v : ''; }
function team_role_deputable($v) { return strtoupper(trim((string)$v)) !== 'NOSITE'; }
//  Owner, 8 Dec 2026: ONE name and ONE wording for this setting on Add user, Edit user and the
//  team record ("Which team — sets where they sit for site work"), and the same four groups as
//  buttons on the allocation form. Words only; the stored codes and every rule are unchanged.
const TEAM_ROLE_LABEL = 'Which team';
const TEAM_ROLE_HINT  = 'sets where they sit for site work';
function team_role_choices() {
    return ['FIELD'  => 'Field ' . (function_exists('Tl') ? Tl('engineer') : 'engineer') . ' — goes to site',
            'COORD'  => 'Coordinator / office-based — can be sent to site',
            'OFFICE' => 'Back office — can be sent to site',
            'NOSITE' => 'Back office — never sent to site'];
}
function team_role_alloc_note() {
    return 'On the allocation form field ' . (function_exists('Tlp') ? Tlp('engineer') : 'engineers') . ' are listed first and the other groups are one tap away; '
         . '"never sent to site" people are shown greyed and cannot be picked.';
}
//  The short group names on the allocation form's buttons.
function team_role_groups() {
    return ['FIELD' => 'Field ' . (function_exists('Tlp') ? Tlp('engineer') : 'engineers'), 'COORD' => 'Coordinator / office',
            'OFFICE' => 'Back office', 'NOSITE' => 'Never sent to site'];
}
function team_role_short($v) { return ['FIELD' => 'Field', 'COORD' => 'Coordinator', 'OFFICE' => 'Back office', 'NOSITE' => 'Back office (never on site)'][strtoupper((string)$v)] ?? 'Field'; }
function inspectors_list($activeOnly = true) {
    // Field inspectors first (they go to site), then coordinators, then office
    // staff — everyone is deputable, but the person most likely to be sent sits
    // at the top of every allocate list. Ordered in-code as a fallback too.
    //
    // Self-heal the column before reading it. COALESCE(team_role,…) does NOT
    // protect a database that never gained the column — COALESCE substitutes a
    // NULL value, but the column must still exist or the SELECT throws
    // "Unknown column 'team_role'". A live install whose boot() probe never
    // triggered the migration hits exactly that, so add the column here (cheap
    // and idempotent) before it is selected.
    if (function_exists('ensure_column')) ensure_column('inspectors', 'team_role', "VARCHAR(10) DEFAULT 'FIELD'");
    if (function_exists('email_key_migrate')) email_key_migrate();
    // trade_id (the person's discipline) is read below for the allocate picker;
    // self-heal it too so an install that never gained the column does not throw.
    if (function_exists('ensure_column')) ensure_column('inspectors', 'trade_id', 'INT NULL');
    //  READ → READ ONLY (R22 · I23).
    //
    //  This function used to call link_inspector_users() here, which created
    //  `inspectors` rows and wrote `users.inspector_id` while somebody was merely
    //  reading a list — at seventeen call sites, inheriting each one's gate, and
    //  repeating any orphan it made on every subsequent page load.
    //
    //  It is gone, and nothing lazy replaces it. The gap it was covering — a
    //  login that never gained a team member — is closed at the two paths that
    //  CREATE such logins (org_import_link_team() on the register import, and the
    //  single-user form inline), reported by team_unlinked_logins() so the
    //  backlog is visible, and cleared by an explicit authorised reconciliation.
    $rows = ops_all("SELECT id, name, emp_code, sbu, salary_ctc, staff_kind, home_office_id, trade_id,
                            COALESCE(team_role,'FIELD') team_role
                     FROM inspectors" . ($activeOnly ? " WHERE COALESCE(NULLIF(status,''),'ACTIVE')='ACTIVE'" : "") . " ORDER BY name");
    // Field-finding #26 — a blank status counts as ACTIVE (a person with no explicit status is
    // deputable, not hidden). This surfaces a contractor created before the insert fix; deactivation
    // sets a real non-empty status, so the genuinely-inactive are still excluded.
    $rank = ['FIELD' => 0, 'COORD' => 1, 'OFFICE' => 2, 'NOSITE' => 3];
    usort($rows, fn($a, $b) => ($rank[$a['team_role']] ?? 0) <=> ($rank[$b['team_role']] ?? 0)
        ?: strcasecmp((string)$a['name'], (string)$b['name']));
    return $rows;
}

// Create a team-member (person) record and return its id. Every login must
// belong to one of these — the user form creates one inline when a new person
// is added rather than picked. FIELD / COORD / OFFICE drives where they sit in
// the allocate list; all three are deputable.
function team_member_create($name, $teamRole = 'FIELD', $officeId = null, $email = '', array $opt = []) {
    $name = trim((string)$name);
    if ($name === '') return 0;
    if (function_exists('team_member_last_refusal')) team_member_last_refusal('');
    //  R20 — IS THIS PERSON ALREADY ON THE TEAM?
    //
    //  Recruitment has asked this since RB-3 Step 2. This door — the user form,
    //  the org-chart import, linking a login to a team record — never did, so
    //  the same human could be added twice from here and reach utilisation and
    //  billing as two people. The SAME engine answers, so the two doors cannot
    //  disagree, and a shared name still stops nothing.
    //
    //  Acknowledging is not merging (owner decision): it records that somebody
    //  looked at the match and said to proceed anyway.
    if (function_exists('workforce_direct_matches') && empty($opt['dup_ack'])) {
        $hit = workforce_direct_matches($name, (string)$email, (string)($opt['mobile'] ?? ''));
        if ($hit) {
            $who = [];
            foreach (array_slice($hit, 0, 3) as $h)
                $who[] = trim((string)($h['name'] ?? '')) . (($h['emp_code'] ?? '') !== '' ? ' (' . $h['emp_code'] . ')' : '');
            if (function_exists('team_member_last_refusal'))
                team_member_last_refusal('This person may already be on your team: ' . implode('; ', $who)
                    . '. Open the team register and check before adding them again.');
            if (function_exists('act_log')) {
                try { act_log('INSPECTOR', 0, 'DUPLICATE_REFUSED',
                      'Direct add refused — ' . count($hit) . ' possible existing team member(s): ' . implode('; ', $who)); }
                catch (Throwable $e) {}
            }
            return 0;
        }
    }
    if (function_exists('ensure_column')) ensure_column('inspectors', 'team_role', "VARCHAR(10) DEFAULT 'FIELD'");
    $tr = team_role_valid($teamRole) ?: 'FIELD';
    //  An acknowledged second engagement is MARKED as one, so the e-mail key
    //  lets it through and an operator can see that somebody decided this.
    $data = ['name' => $name, 'staff_kind' => 'ASSET', 'status' => 'ACTIVE',
             'home_office_id' => $officeId ?: null, 'team_role' => $tr,
             'email' => $email, 'dup_ack' => empty($opt['dup_ack']) ? 0 : 1,
             'created_at' => date('c')];
    $data['emp_code'] = '';
    $cols = function_exists('existing_columns_only') ? existing_columns_only('inspectors', array_keys($data)) : array_keys($data);
    if (!$cols) return 0;
    $ph = implode(',', array_fill(0, count($cols), '?'));
    //  The number is CLAIMED, not guessed: if the database says somebody took it
    //  a microsecond ago, the next one is claimed and this INSERT runs again.
    $write = function ($code) use ($cols, $ph, $data) {
        $data['emp_code'] = $code;
        db()->prepare("INSERT INTO inspectors (" . implode(',', $cols) . ") VALUES ($ph)")
            ->execute(array_map(fn($c) => $data[$c], $cols));
        return (int)db()->lastInsertId();
    };
    //  THE E-MAIL KEY CAN REFUSE THIS, and a refusal is an answer, not a crash.
    //  The detector above catches the ordinary case; the key catches the race it
    //  cannot. Either way the person pressing "add" gets a sentence they can act
    //  on rather than a stack trace, and every caller still sees the 0 it has
    //  always understood.
    try {
        if (!function_exists('emp_code_claim')) return (int)$write(function_exists('next_emp_code') ? next_emp_code('ASSET') : '');
        return (int)emp_code_claim('ASSET', $write);
    } catch (Throwable $e) {
        if (function_exists('email_key_is_taken') && email_key_is_taken($e)) {
            if (function_exists('team_member_last_refusal'))
                team_member_last_refusal('Somebody with that e-mail address is already on your team. '
                    . 'Open the team register and check before adding them again.');
            return 0;
        }
        throw $e;
    }
}

// ---- Smart inspector suggestion for allocation (#2) ------------------------
// The dates an inspector is already committed to (their open jobs), as a
// {YYYY-MM-DD => true} set, so a clash on the required date is visible.
function inspector_busy_dates($inspectorId, $exceptJobId = 0) {
    $out = [];
    foreach (ops_all("SELECT scheduled_date, inspection_dates FROM jobs
                      WHERE inspector_id=? AND id<>? AND COALESCE(closed_flag,0)=0",
                     [(int)$inspectorId, (int)$exceptJobId]) as $r) {
        if (!empty($r['scheduled_date'])) $out[substr((string)$r['scheduled_date'], 0, 10)] = true;
        foreach (explode(',', (string)($r['inspection_dates'] ?? '')) as $d) {
            $d = trim($d); if ($d !== '') $out[substr($d, 0, 10)] = true;
        }
    }
    // A per-visit booking (job_visits) can commit this engineer to a specific
    // date even when they are not the job's main inspector — count those too, or
    // two jobs could be booked on the same person for the same day.
    try {
        foreach (ops_all("SELECT v.visit_date FROM job_visits v JOIN jobs j ON j.id=v.job_id
                          WHERE v.inspector_id=? AND v.job_id<>? AND COALESCE(j.closed_flag,0)=0",
                         [(int)$inspectorId, (int)$exceptJobId]) as $r) {
            $d = substr(trim((string)$r['visit_date']), 0, 10); if ($d !== '') $out[$d] = true;
        }
    } catch (Throwable $e) { /* job_visits not present on a partial upload */ }
    return $out;
}

// Rank inspectors for a call by the priority ladder:
//   4  the inspector who did the LAST inspection for the same client + vendor
//      (+ contract, + executing office) — continuity is the top preference;
//   2  anyone who has worked for this client before;
//   0  every other active inspector (the full fallback list).
// Availability (a clash with the required dates) is attached but never removes
// anyone from the list — the coordinator always sees everybody and decides.
function inspector_suggestions($call, array $dates = [], $exceptJobId = 0, $reqTradeId = 0) {
    $reqTradeId = (int)$reqTradeId;
    $clientId = (int)($call['client_id'] ?? 0);
    $vendorId = (int)($call['vendor_id'] ?? 0);
    $contract = trim((string)($call['contract_number'] ?? ''));
    $names = []; foreach (inspectors_list(true) as $i) if (team_role_deputable($i['team_role'] ?? 'FIELD')) $names[(int)$i['id']] = $i;

    $score = []; $reason = [];
    $bump = function ($id, $s, $why) use (&$score, &$reason, $names) {
        $id = (int)$id; if ($id <= 0 || !isset($names[$id])) return;
        if (($score[$id] ?? -1) < $s) { $score[$id] = $s; $reason[$id] = $why; }
    };
    foreach ($names as $id => $i) $bump($id, 0, 'Available');
    if ($clientId)
        foreach (ops_all("SELECT DISTINCT j.inspector_id FROM jobs j JOIN calls c ON c.id=j.call_id
                          WHERE c.client_id=? AND j.inspector_id IS NOT NULL", [$clientId]) as $r)
            $bump($r['inspector_id'], 2, 'Has worked for this ' . Tl('client'));
    if ($clientId && $vendorId) {
        $args = [$clientId, $vendorId]; $cn = '';
        if ($contract !== '') { $cn = " AND (c.contract_number=? OR c.contract_number='')"; $args[] = $contract; }
        $last = ops_one("SELECT j.inspector_id FROM jobs j JOIN calls c ON c.id=j.call_id
                         WHERE c.client_id=? AND c.vendor_id=? AND j.inspector_id IS NOT NULL$cn
                         ORDER BY COALESCE(j.scheduled_date,'') DESC, j.id DESC LIMIT 1", $args);
        if ($last && $last['inspector_id']) $bump($last['inspector_id'], 4, 'Did the last inspection for this ' . Tl('client') . ' & ' . Tl('vendor'));
    }
    $dates = array_values(array_filter(array_map(fn($d) => substr(trim((string)$d), 0, 10), $dates)));
    $out = [];
    foreach ($score as $id => $s) {
        //  Owner, 29 Nov 2026 — a day is "busy" only when it is full (its hours or its
        //  number of calls at the limit); a part-booked day shows its hours instead.
        $load = ($dates && function_exists('inspector_day_load')) ? inspector_day_load($id, $exceptJobId) : [];
        $clash = []; $part = [];
        foreach ($dates as $d) {
            if (!isset($load[$d])) continue;
            if ($load[$d]['hours'] >= day_book_hours_max() - 0.001 || count($load[$d]['jobs']) >= day_book_calls_max()) $clash[] = $d;
            else $part[$d] = $load[$d]['hours'];
        }
        $tradeId = (int)($names[$id]['trade_id'] ?? 0);
        $out[] = ['id' => $id, 'name' => (string)$names[$id]['name'], 'emp_code' => (string)($names[$id]['emp_code'] ?? ''),
                  'score' => $s, 'reason' => $reason[$id], 'clash' => $clash, 'available' => empty($clash), 'part' => $part,
                  'team_role' => (string)($names[$id]['team_role'] ?? 'FIELD'),
                  'trade_id' => $tradeId,
                  // null when no discipline was asked for; else true/false so the
                  // form can mark who matches and the ranking can lift them.
                  'trade_match' => $reqTradeId ? ($tradeId === $reqTradeId) : null];
    }
    // Rank: when a discipline is required, the people who hold it come first —
    // that is the whole point of asking. Then the existing ladder: history
    // score, who is free, a FIELD inspector over a coordinator / office person
    // (they go to site), then name.
    $trRank = ['FIELD' => 0, 'COORD' => 1, 'OFFICE' => 2, 'NOSITE' => 3];
    usort($out, fn($a, $b) => (($b['trade_match'] ? 1 : 0) <=> ($a['trade_match'] ? 1 : 0))
        ?: ($b['score'] <=> $a['score'])
        ?: (($b['available'] ? 1 : 0) <=> ($a['available'] ? 1 : 0))
        ?: (($trRank[$a['team_role']] ?? 0) <=> ($trRank[$b['team_role']] ?? 0))
        ?: strcasecmp($a['name'], $b['name']));
    return $out;
}

// Other calls for the same client + vendor (+ contract) still waiting to be
// allocated — surfaced so the coordinator can plan them together (#2).
function pending_allocation_siblings($call) {
    $clientId = (int)($call['client_id'] ?? 0);
    $vendorId = (int)($call['vendor_id'] ?? 0);
    $selfId   = (int)($call['id'] ?? 0);
    if (!$clientId) return [];
    return ops_all("SELECT c.id, c.call_code, c.inspection_required_date, c.contract_number
                    FROM calls c
                    WHERE c.client_id=? AND (? = 0 OR c.vendor_id=?) AND c.id<>?
                      AND UPPER(COALESCE(c.status,'')) <> 'CLOSED'
                      AND (SELECT COUNT(*) FROM jobs j WHERE j.call_id=c.id) = 0
                    ORDER BY c.inspection_required_date", [$clientId, $vendorId, $vendorId, $selfId]);
}
// Employee-code prefix per engagement kind. Sub-contractors and freelancers get a
// visibly DIFFERENT code series from our own staff so payroll/accounts can tell
// them apart at a glance: SC-#### for sub-cons, FL-#### for freelancers, EMP## for staff.
// The staff prefix is a setting (Settings → Working norms & limits); the two
// contractor series stay fixed so old codes never change meaning.
const EMP_CODE_PREFIX = ['ASSET' => 'EMP', 'SUBCON' => 'SC-', 'FREELANCER' => 'FL-'];
function emp_code_prefix($kind) {
    if ($kind === 'ASSET') { $p = setting_get('emp_code_prefix', ''); if ($p !== '' && $p !== null) return $p; }
    return EMP_CODE_PREFIX[$kind] ?? 'EMP';
}
// Next free auto code for a kind. Scans existing codes that share the prefix and
// bumps the highest trailing number. Regular staff pad to 2 digits (EMP07), the
// contractor series to 3 (SC-014) — either way the running number never collides.
function next_emp_code($kind, $skip = 0) {
    $prefix = emp_code_prefix($kind);
    $pad = ($prefix === 'EMP') ? 2 : 3;
    $max = 0;
    foreach (ops_all("SELECT emp_code FROM inspectors WHERE emp_code LIKE ?", [$prefix . '%']) as $r) {
        if (preg_match('/(\d+)\s*$/', (string)$r['emp_code'], $m)) $max = max($max, (int)$m[1]);
    }
    return $prefix . str_pad((string)($max + 1 + max(0, (int)$skip)), $pad, '0', STR_PAD_LEFT);
}

// ---------------------------------------------------------------------------
//  THE EMPLOYEE NUMBER — owner decision 1, 2026-09-20
//
//  "An employee number must be permanently unique and never re-issued to
//   another person, even after the employee leaves."
//
//  It is not decoration. The number travels into inspection reports, attendance,
//  timesheets, expenses, billing support and audit records, so two people
//  sharing one makes historical documents ambiguous for ever.
//
//  It was not protected at all. `inspectors` carried NO index — not on emp_code,
//  not on email, not on mobile — and next_emp_code() above reads the highest
//  code and adds one, with nothing reserving the answer. Four real processes
//  hiring four different people at one wall-clock microsecond each received
//  EMP01, on MariaDB, four times out of four
//  (P6-BATCH2-PREIMPLEMENTATION-AUDIT-R2.md, finding N1).
//
//  TWO HALVES, and both are needed. The unique index alone would turn a silent
//  collision into a failed hire, which is better but not good. The claim below
//  is what people experience; the index is what makes the claim true.
// ---------------------------------------------------------------------------

//  LIFETIME uniqueness, deliberately. There is no "is this row still employed"
//  predicate: a retired person keeps their number for ever, so retired rows are
//  constrained exactly like live ones. That is decision 1, and it is also the
//  simpler rule — there is no liveness test to get wrong.
//
//  UPPER(TRIM(...)) so ' emp01', 'EMP01 ' and 'EMP01' cannot coexist. NULL for a
//  blank code, so the many historical rows that never had one stay unconstrained.
// ============================================================================
//  R20 — THE E-MAIL KEY.  Detection alone is read-then-write.
//
//  Three processes adding the same person at the same microsecond all read
//  "nobody there" before any of them writes, and all three succeed. Measured:
//  3 records created in 2 of 3 runs on MariaDB. A check that loses a race is
//  not a protection, and §7 is explicit that SELECT-then-INSERT is not enough.
//
//  So the database decides — WITHOUT taking away the owner's acknowledgement.
//  The key covers only records nobody has acknowledged:
//
//      unacknowledged + has an e-mail   ->  the normalised e-mail  (unique)
//      acknowledged, or no e-mail       ->  NULL                   (unconstrained)
//
//  A second unacknowledged record carrying that address is therefore refused by
//  the database, which no race can get past; a deliberate second engagement
//  that somebody has explicitly acknowledged is exempt and still allowed. The
//  tick remains an acknowledgement, never a merge.
//
//  Where a workspace ALREADY has two live people sharing an address, the
//  installer reports DIRTY and does not build the key over data that breaks it
//  — history is reported, never rewritten.
// ============================================================================
//  LIVE PEOPLE ONLY — the key says exactly what the matcher says.
//  workforce_matches() ignores anybody who has left: "somebody who has left is
//  history, not a duplicate". A key that did not agree would refuse to re-hire
//  a returning employee, which is a normal and welcome thing to do. The first
//  version of this key did exactly that, and X15 caught it.
const EMAIL_KEY_EXPR = "CASE WHEN COALESCE(dup_ack,0)=0 AND COALESCE(NULLIF(status,''),'ACTIVE')='ACTIVE' AND TRIM(COALESCE(email,'')) <> '' THEN LOWER(TRIM(email)) ELSE NULL END";
const EMAIL_KEY_COL  = 'uq_email_key';
const EMAIL_KEY_IX   = 'ux_inspectors_email';

function email_key_migrate() {
    static $doneAt = -1;
    if ($doneAt === db_epoch()) return;
    //  Never DDL inside a transaction this function did not open — MariaDB
    //  commits implicitly on any DDL. The marker is deliberately NOT set here,
    //  so the first call outside a transaction still installs the key.
    try { if (db()->inTransaction()) return; } catch (Throwable $e) {}
    if (function_exists('ensure_column')) ensure_column('inspectors', 'dup_ack', 'INT DEFAULT 0');
    if (!function_exists('ensure_unique_generated_index')) return;
    ensure_unique_generated_index('inspectors', EMAIL_KEY_COL, EMAIL_KEY_EXPR, EMAIL_KEY_IX);
    $doneAt = db_epoch();
}

/** Was this exception our e-mail key refusing a duplicate? */
function email_key_is_taken(Throwable $e) {
    $m = strtolower($e->getMessage());
    return strpos($m, strtolower(EMAIL_KEY_IX)) !== false
        || strpos($m, 'inspectors.' . EMAIL_KEY_COL) !== false
        || strpos($m, EMAIL_KEY_COL) !== false;
}

/** Live people already sharing an address — reported, never merged. */
function email_collisions($limit = 20) {
    try {
        return ops_all("SELECT LOWER(TRIM(email)) AS k, COUNT(*) AS n
                          FROM inspectors
                         WHERE TRIM(COALESCE(email,'')) <> ''
                           AND COALESCE(NULLIF(status,''),'ACTIVE')='ACTIVE'
                      GROUP BY LOWER(TRIM(email)) HAVING COUNT(*)>1
                      ORDER BY n DESC, k LIMIT " . max(1, (int)$limit)) ?: [];
    } catch (Throwable $e) { return []; }
}

const EMP_CODE_KEY_EXPR = "CASE WHEN TRIM(COALESCE(emp_code,'')) <> '' THEN UPPER(TRIM(emp_code)) ELSE NULL END";
const EMP_CODE_KEY_COL  = 'uq_emp_code';
const EMP_CODE_KEY_IX   = 'ux_inspectors_emp_code';

/**
 * Install the employee-number rule. Idempotent; safe on every boot.
 *
 * NO RECONCILER, on purpose. Deciding which of two people keeps a number is a
 * decision about somebody's history, and decision 1 exists precisely to stop
 * that being made silently. An install that already carries a collision is
 * recorded DIRTY and reported by identity_state_findings(); the index is left
 * off until a person resolves it, and NOTHING is renumbered.
 */
function emp_code_migrate() {
    static $doneAt = -1;
    if ($doneAt === db_epoch()) return;
    //  Batch 3 (Gate 3) rule: never run DDL inside a transaction this function
    //  did not open — MariaDB commits implicitly on any DDL, which would
    //  silently commit somebody else's half-written business data. The marker is
    //  deliberately NOT set here, so the first call outside a transaction still
    //  installs the guard.
    try { if (db()->inTransaction()) return; } catch (Throwable $e) {}
    if (!function_exists('ensure_unique_generated_index')) return;
    ensure_unique_generated_index('inspectors', EMP_CODE_KEY_COL, EMP_CODE_KEY_EXPR, EMP_CODE_KEY_IX);
    $doneAt = db_epoch();
}

/**
 * Was this exception OUR employee-number key refusing the row?
 *
 * Deliberately narrow. A duplicate on any other unique key — the identity
 * ledger's, a portal account's — is somebody else's business and must be
 * re-thrown, never retried: blindly retrying an INSERT that failed for an
 * unknown reason is how a swallowed exception becomes a data defect.
 */
function emp_code_is_taken(Throwable $e) {
    $m = strtolower($e->getMessage());
    return strpos($m, strtolower(EMP_CODE_KEY_IX)) !== false            // MySQL names the index
        || strpos($m, 'inspectors.' . EMP_CODE_KEY_COL) !== false;      // SQLite names table.column
}

/**
 * Claim a free employee number and write the row under it.
 *
 * $write receives the code and performs the INSERT; it returns whatever the
 * caller wants back. If the database refuses the number because somebody else
 * took it a microsecond ago, the NEXT number is claimed and $write runs again.
 *
 * SAFE INSIDE AN OPEN TRANSACTION, and that was measured rather than assumed:
 * on both SQLite and MariaDB a UNIQUE violation rolls back the STATEMENT only,
 * the transaction stays open, and a retry within it commits normally. So a
 * caller that has already begun a transaction — rcv_convert() does — may use
 * this without the failed attempt costing it the transaction.
 *
 * A rolled-back caller CONSUMES NO NUMBER: nothing is reserved anywhere but in
 * the row itself, so when the row goes, the number is free again. That is owner
 * decision 5's "no employee number consumed".
 *
 * $write MUST be safe to run more than once. Every caller here performs exactly
 * one INSERT and nothing else.
 */
function emp_code_claim($kind, callable $write, $tries = 25) {
    $tries = max(1, (int)$tries);
    for ($i = 0; $i < $tries; $i++) {
        try { return $write(next_emp_code($kind, $i)); }
        catch (Throwable $e) { if (!emp_code_is_taken($e)) throw $e; }
    }
    //  Refusing beats handing back a number somebody else already has.
    throw new RuntimeException('Could not claim a free employee number.');
}

/**
 * Who already holds this employee number, if anybody? Returns a name, or ''.
 *
 * This is the SENTENCE a person reads, not the protection — the unique index is
 * the protection. Matching is UPPER(TRIM(...)), the same rule the database
 * computes, so the two can never disagree about what "already taken" means.
 */
function emp_code_taken_by($code, $exceptId = 0) {
    $code = strtoupper(trim((string)$code));
    if ($code === '') return '';
    try {
        $r = ops_one("SELECT name, status FROM inspectors
                       WHERE UPPER(TRIM(COALESCE(emp_code,''))) = ? AND id <> ? LIMIT 1",
                     [$code, (int)$exceptId]);
    } catch (Throwable $e) { return ''; }
    if (!$r) return '';
    $who = trim((string)($r['name'] ?? '')) ?: 'another team member';
    //  Decision 1 is about people who have LEFT as much as people who are here,
    //  so say so — otherwise "but they left years ago" looks like a bug.
    $live = strtoupper(trim((string)($r['status'] ?? 'ACTIVE')));
    return $who . (($live !== '' && $live !== 'ACTIVE') ? ' (no longer active)' : '');
}

/** Team members sharing one employee number — for the data-integrity board. */
function emp_code_collisions($limit = 20) {
    try {
        return ops_all("SELECT UPPER(TRIM(emp_code)) v, COUNT(*) n FROM inspectors
                         WHERE TRIM(COALESCE(emp_code,'')) <> ''
                         GROUP BY UPPER(TRIM(emp_code)) HAVING COUNT(*) > 1
                         ORDER BY n DESC, v LIMIT " . max(1, (int)$limit)) ?: [];
    } catch (Throwable $e) { return []; }
}
function subcons_list($activeOnly = true) { return ops_all("SELECT id, agency, inspector_name, skill FROM subcons" . ($activeOnly ? " WHERE active=1" : "") . " ORDER BY agency"); }
function agencies_list($activeOnly = true) { return ops_all("SELECT id, name, agency_type, one_time_fee, monthly_rate FROM agencies" . ($activeOnly ? " WHERE active=1" : "") . " ORDER BY name"); }
function agency_get($id) { return $id ? ops_one("SELECT * FROM agencies WHERE id=?", [(int)$id]) : null; }
// Agency contracts whose renewal is due within $days (default 30) — for reminders + a dashboard card.
// Days-left is computed in PHP so it works the same on MySQL and SQLite.
function agencies_renewing($days = 30) {
    $today = date('Y-m-d'); $limit = date('Y-m-d', strtotime("+$days days"));
    $rows = ops_all("SELECT id, name, agency_type, contract_number, contract_end
        FROM agencies WHERE active=1 AND contract_end<>'' AND contract_end<=? ORDER BY contract_end", [$limit]);
    foreach ($rows as &$r) $r['days_left'] = (int)round((strtotime($r['contract_end']) - strtotime($today)) / 86400);
    return $rows;
}
// Flip provisional placement fees to CONFIRMED once the guarantee window has
// passed for a still-active inspector. Safe to run any time (idempotent).
function confirm_lapsed_placement_fees() {
    $today = date('Y-m-d');
    db()->prepare("UPDATE inspectors SET fee_status='CONFIRMED'
        WHERE fee_status='PROVISIONAL' AND status='ACTIVE' AND guarantee_upto<>'' AND guarantee_upto < ?")
        ->execute([$today]);
}
// Placement-fee summary for the dashboard: provisional (₹ at risk / not yet due),
// confirmed (real cost), and how many guarantees lapse within `$soon` days.
function placement_fee_summary($soon = 30) {
    $today = date('Y-m-d'); $limit = date('Y-m-d', strtotime("+$soon days"));
    $prov = ops_one("SELECT COUNT(*) n, COALESCE(SUM(placement_fee),0) amt FROM inspectors WHERE fee_status='PROVISIONAL' AND placement_fee>0");
    $conf = ops_one("SELECT COUNT(*) n, COALESCE(SUM(placement_fee),0) amt FROM inspectors WHERE fee_status='CONFIRMED' AND placement_fee>0");
    $lapsing = (int)ops_val("SELECT COUNT(*) FROM inspectors WHERE fee_status='PROVISIONAL' AND placement_fee>0 AND guarantee_upto<>'' AND guarantee_upto<=?", [$limit]);
    return ['prov_n'=>(int)$prov['n'], 'prov_amt'=>(float)$prov['amt'], 'conf_n'=>(int)$conf['n'], 'conf_amt'=>(float)$conf['amt'], 'lapsing'=>$lapsing];
}
function boss_for_client($cid) { return $cid ? ops_all("SELECT id, boss_number, status FROM boss_numbers WHERE client_id=? ORDER BY boss_number", [$cid]) : []; }

// ---------------------------------------------------------------------------
//  The contract number is not a thing you choose
//
//  It is agreed once, on the quotation, and from there it is simply carried:
//  quotation → inspection call → deputation. Asking the coordinator to pick it
//  again from a register meant two things went wrong. Either the register was
//  empty, in which case the allocation screen offered an empty dropdown and the
//  number the client actually quoted never reached the figures at all; or the
//  coordinator picked the wrong one, and a month's profit was booked against
//  somebody else's contract.
//
//  So the register fills itself. The number comes down the chain, and the row
//  profitability hangs off is created the first time it is needed, against the
//  right client, with the contract's own dates on it.
// ---------------------------------------------------------------------------
function contract_ref_ensure($clientId, $number, $quotationId = 0) {
    $clientId = (int)$clientId;
    $number = trim((string)$number);
    if (!$clientId || $number === '') return null;
    $ex = ops_val("SELECT id FROM boss_numbers WHERE client_id=? AND boss_number=?", [$clientId, $number]);
    if ($ex) return (int)$ex;
    // The dates come from the contract itself where one is on file, so expiry
    // checks and the renewal chain work on the real cover, not on guesses.
    $start = ''; $end = '';
    $ct = ops_one("SELECT start_date, end_date FROM partner_contracts WHERE partner_id=? AND contract_number=?",
                  [$clientId, $number]);
    if ($ct) { $start = (string)($ct['start_date'] ?? ''); $end = (string)($ct['end_date'] ?? ''); }
    $note = 'Created automatically from ' . Tl('quote') . '/' . Tl('call') . ' ' . date('Y-m-d');
    if ($quotationId) {
        $q = ops_one("SELECT quote_no, rev FROM quotations WHERE id=?", [(int)$quotationId]);
        if ($q) $note = 'Created automatically from ' . $q['quote_no'] . ((int)$q['rev'] ? ' R' . (int)$q['rev'] : '');
    }
    db()->prepare("INSERT INTO boss_numbers (client_id,boss_number,start_date,end_date,status,comments)
                   VALUES (?,?,?,?,?,?)")
        ->execute([$clientId, $number, $start, $end, 'ACTIVE', $note]);
    return (int)db()->lastInsertId();
}

// The contract number for a deputation, taken from the first place that has one:
// what is already on the job, what the call carried, or the quotation it is
// linked to. Nothing here is typed by hand.
function contract_number_for($job, $call, $quotationId = 0) {
    foreach ([($job['contract_number'] ?? ''), ($call['contract_number'] ?? '')] as $n)
        if (trim((string)$n) !== '') return trim((string)$n);
    $qid = (int)($quotationId ?: ($job['quotation_id'] ?? 0) ?: ($call['quotation_id'] ?? 0));
    if ($qid) {
        $n = ops_val("SELECT contract_number FROM quotations WHERE id=?", [$qid]);
        if (trim((string)$n) !== '') return trim((string)$n);
    }
    return '';
}
// ---- §WO-3: a schedule cannot exceed what was ordered, nor run past the
//              contract's validity date. Both are hard stops on save. ----------
// Days the order sold for the line this call draws against. Only day-based units
// (man-day / day) cap the number of visit dates; anything else returns null (no
// day cap). Uses the linked quote line's quantity.
function call_ordered_days($b) {
    $lineId = (int)($b['quote_line_id'] ?? 0);
    if (!$lineId) return null;
    $ln = ops_one("SELECT qty, unit FROM quote_lines WHERE id=?", [$lineId]);
    if (!$ln) return null;
    $unit = strtoupper(trim((string)($ln['unit'] ?? '')));
    if (!in_array($unit, ['MANDAY', 'DAY', 'MANDAYS'], true)) return null;   // not day-bound
    $qty = (float)($ln['qty'] ?? 0);
    return $qty > 0 ? (int)ceil($qty) : null;
}
// The validity (end) date of the contract this call is booked under, '' if none.
function call_contract_end($b) {
    $no  = trim((string)($b['contract_number'] ?? ''));
    $cid = (int)($b['client_id'] ?? 0);
    if ($no === '') return '';
    $end = $cid
        ? ops_val("SELECT end_date FROM partner_contracts WHERE partner_id=? AND contract_number=?", [$cid, $no])
        : ops_val("SELECT end_date FROM partner_contracts WHERE contract_number=? ORDER BY id DESC LIMIT 1", [$no]);
    return trim((string)$end);
}
// Returns an error message if the scheduled dates break either limit, else ''.
function call_schedule_limit_error($b, array $dates) {
    if (!$dates) return '';
    $ordered = call_ordered_days($b);
    if ($ordered !== null && count($dates) > $ordered) {
        return 'This ' . Tl('quote') . ' / order is for ' . $ordered . ' day(s), but ' . count($dates)
             . ' inspection date(s) are scheduled. Reduce the schedule to ' . $ordered . ' day(s) or fewer.';
    }
    $end = call_contract_end($b);
    if ($end !== '') {
        $over = array_values(array_filter($dates, fn($d) => $d > $end));
        if ($over) {
            $show = array_map('fdate', array_slice($over, 0, 5));
            return 'The contract is valid only up to ' . fdate($end) . '. ' . count($over)
                 . ' scheduled date(s) fall after it: ' . implode(', ', $show)
                 . (count($over) > 5 ? ' …' : '') . '. Remove those dates or extend the contract first.';
        }
    }
    return '';
}
function pname($p) { return $p ? ($p['display_name'] ?: $p['legal_name']) : '—'; }
// Currency symbol and date format are settings, not hard-coded (Settings → Display).
// The currency symbol, defended against its own storage.
//
// Reported from the live server: every money figure in the app read "?10,000".
// The symbol is kept in the settings table, and none of the CREATE TABLE
// statements name a charset — so on MySQL each table takes the DATABASE
// default. Where that default is latin1 (still common on cPanel hosts), the
// three bytes of ₹ cannot be represented, MySQL substitutes "?" on the way IN,
// and it reads back as "?" for ever afterwards. The connection being utf8mb4
// does not save you; by then the damage is in the column.
//
// So a stored symbol containing "?" or invalid UTF-8 is not a currency symbol,
// and is ignored in favour of the default. "?10,000" on every screen in the
// system is far worse than quietly falling back to ₹.
function cur_sym() {
    static $s = null;
    if ($s !== null) return $s;
    $v = trim((string)setting_get('currency_symbol', ''));
    if ($v === '' || strpos($v, '?') !== false || !mb_check_encoding($v, 'UTF-8')) $v = '₹';
    return $s = $v;
}
const DATE_FORMATS = ['d M Y'=>'25 Jul 2026', 'd/m/Y'=>'25/07/2026', 'd-m-Y'=>'25-07-2026', 'Y-m-d'=>'2026-07-25', 'M d, Y'=>'Jul 25, 2026'];
function date_fmt() { static $f = null; if ($f === null) { $f = setting_get('date_format', '') ?: 'd M Y'; if (!isset(DATE_FORMATS[$f])) $f = 'd M Y'; } return $f; }
// Format a stored Y-m-d (or any parseable) date for display.
function fdate($d, $fallback = '—') {
    if (!$d) return $fallback;
    $ts = strtotime($d); return $ts === false ? $d : date(date_fmt(), $ts);
}
// Money on screen: lakh/crore grouping, paise shown only when there are paise (DEF-SAL-001 / DEF-SAL-018).
function fmoney($v) { return $v === null || $v === '' ? '—' : ((float)$v < 0 ? '-' : '') . cur_sym() . nfm(abs((float)$v)); }
// Compact Indian money for KPI tiles: ₹1.84 L / ₹4.82 Cr / ₹6,200.
function fmoney_short($v) {
    $n = (float)$v; $s = $n < 0 ? '-' : ''; $n = abs($n); $c = cur_sym();
    if ($n >= 1e7)  return $s . $c . rtrim(rtrim(number_format($n / 1e7, 2, '.', ''), '0'), '.') . ' Cr';
    if ($n >= 1e5)  return $s . $c . rtrim(rtrim(number_format($n / 1e5, 2, '.', ''), '0'), '.') . ' L';
    return $s . $c . nfm($n);
}
// ---- Working norms & limits (Settings, with the shipped defaults as fallback)
function hours_cap()           { $v = (float)setting_get('daily_hours_cap', 0); return $v > 0 ? $v : DAILY_HOURS_CAP; }
function hours_cap_disp()      { return rtrim(rtrim(number_format(hours_cap(), 2, '.', ''), '0'), '.'); }
function default_weekly_days() { $v = (float)setting_get('default_weekly_days', 0); return in_array($v, [5.0,5.5,6.0], true) ? $v : 6.0; }

// ---- CSV export (dependency-free; works on the plainest shared hosting) -----
// $rows = array of rows (each an array of cells); stream as a downloadable file.
function csv_download($filename, array $rows) {
    if (headers_sent()) return;
    $safe = preg_replace('/[^A-Za-z0-9._-]/', '_', $filename);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $safe . '"');
    header('Cache-Control: no-store');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows ₹ / accents correctly
    foreach ($rows as $r) fputcsv($out, $r);
    fclose($out);
    exit;
}
// True when the current request asked for a CSV download (?export=csv).
function wants_csv() { return ($_GET['export'] ?? '') === 'csv'; }

// ---- Accountant "money desk": counts + worklist of jobs needing action ------
// Uses the invoice / payment / inter-office-credit fields already on `jobs`.
// Scoped to the user's offices/Business Units so a branch accountant sees only their own.
//  XC-07 (owner, 5 Dec 2026 — C6 "Yes"): the office that CONTRACTED a call raises its invoice,
//  yet every billing list showed a deputation only to the office that EXECUTED it — Ahmedabad
//  never saw the Mumbai-executed deputation waiting for its invoice. One scope for the billing
//  counts and lists: the executing office (as before) OR the contracting office.
function billing_hold_office_sql($j = 'j') {
    return "COALESCE(NULLIF($j.contracting_office_id,0), (SELECT COALESCE(NULLIF(cbh.contracting_office_id,0), cbh.ibo_office_id) FROM calls cbh WHERE cbh.id=$j.call_id))";
}
function billing_scope_clause($j = 'j') {
    [$w, $a] = scope_clause("$j.executing_office_id", "$j.sbu");
    $off = function_exists('scope_offices') ? scope_offices() : 'ALL';
    if ($off === 'ALL' || !is_array($off) || !$off) return [$w, $a];
    $ids = implode(',', array_map('intval', $off));
    $w2 = preg_replace('/COALESCE\(' . preg_quote("$j.executing_office_id", '/') . ', \d+\) IN \([\d,]+\)/',
                       '($0 OR ' . billing_hold_office_sql($j) . " IN ($ids))", $w, 1);
    return [$w2 ?: $w, $a];
}
//  A deputation carried out by an office other than the one that contracted it (the only
//  kind that has an inter-office credit at all).
function billing_cross_office_sql($j = 'j') {
    $h = billing_hold_office_sql($j);
    return "($j.executing_office_id IS NOT NULL AND $h IS NOT NULL AND $h <> $j.executing_office_id)";
}
function ops_invoicing_counts() {
    [$jw, $ja] = billing_scope_clause('j');
    $today = date('Y-m-d');
    $q = function($extra, $args = []) use ($jw, $ja) {
        return (int)ops_val("SELECT COUNT(*) FROM jobs j WHERE $jw AND $extra", array_merge($ja, $args));
    };
    return [
        'pending'    => $q("j.closed_flag=1 AND j.invoice_raised=0 AND j.credit_direction<>'GIVEN'"),
        'awaiting'   => $q("j.invoice_raised=1 AND j.payment_received=0"),
        'overdue'    => $q("j.invoice_raised=1 AND j.payment_received=0 AND j.invoice_due_date<>'' AND j.invoice_due_date<?", [$today]),
        //  Owner, 9 Dec 2026: the counts above are inspection JOBS; one invoice often covers several
        //  jobs. These say how many INVOICES those jobs sit in, so "11 overdue" (jobs) and "2 invoices"
        //  (Sales home, Receivables) are shown as the same thing, counted two ways.
        'awaiting_inv' => (int)ops_val("SELECT COUNT(DISTINCT j.invoice_number) FROM jobs j WHERE $jw AND j.invoice_raised=1 AND j.payment_received=0 AND COALESCE(j.invoice_number,'')<>''", $ja),
        'overdue_inv'  => (int)ops_val("SELECT COUNT(DISTINCT j.invoice_number) FROM jobs j WHERE $jw AND j.invoice_raised=1 AND j.payment_received=0 AND COALESCE(j.invoice_number,'')<>'' AND j.invoice_due_date<>'' AND j.invoice_due_date<?", array_merge($ja, [$today])),
        //  Only a cross-office deputation has a credit: a same-office one was counted here too.
        'credit'     => $q("j.closed_flag=1 AND j.credit_direction<>'GIVEN' AND " . billing_cross_office_sql('j') . " AND j.credit_received=0"),
        // What is waiting to be billed is the invoice value, not the inter-office
        // credit — on a same-office job there is no credit and this read zero.
        'unbilled'   => (float)ops_val("SELECT COALESCE(SUM(COALESCE(NULLIF(j.invoice_value,0), j.expected_credit)),0) FROM jobs j WHERE $jw AND j.closed_flag=1 AND j.invoice_raised=0", $ja),
        //  Outstanding = the Receivables total (owner, 9 Dec 2026 — V61 item 2): what is still owed
        //  after part-payments, TDS and credit notes, from the invoice register (ar_rows falls back to
        //  the job columns when no invoice is issued yet). Summing invoice_amount on unpaid jobs counted
        //  a part-paid invoice at its full value, so Home and Receivables quoted different figures.
        'outstanding'=> function_exists('ar_rows') && function_exists('ar_totals')
            ? (float) ar_totals(ar_by_client(ar_rows()))['total']
            : (float)ops_val("SELECT COALESCE(SUM(j.invoice_amount),0) FROM jobs j WHERE $jw AND j.invoice_raised=1 AND j.payment_received=0", $ja),
    ];
}

// SQL fragment for a money-desk filter bucket.
function invoicing_filter_sql($f, $today) {
    switch ($f) {
        case 'awaiting': return ["j.invoice_raised=1 AND j.payment_received=0", []];
        case 'overdue':  return ["j.invoice_raised=1 AND j.payment_received=0 AND j.invoice_due_date<>'' AND j.invoice_due_date<?", [$today]];
        case 'credit':   return ["j.closed_flag=1 AND j.credit_direction<>'GIVEN' AND " . billing_cross_office_sql('j') . " AND j.credit_received=0", []];
        case 'pending':  return ["j.closed_flag=1 AND j.invoice_raised=0 AND j.credit_direction<>'GIVEN'", []];
        default:         return ["j.closed_flag=1 AND (j.invoice_raised=0 OR j.payment_received=0)", []]; // 'all' open money items
    }
}

function ops_invoicing() {
    ops_require(can('data.credit') || can('finance.reconcile'), 'You cannot open Invoicing.');
    $f = $_GET['f'] ?? 'all';
    $today = date('Y-m-d');
    [$jw, $ja] = billing_scope_clause('j');   // XC-07: the executing OR the contracting office
    [$fw, $fa] = invoicing_filter_sql($f, $today);
    $rows = ops_all(
        "SELECT j.id, j.job_code, j.invoice_raised, j.invoice_number, j.invoice_amount, j.invoice_date, j.invoice_due_date,
                j.payment_received, j.payment_amount, j.invoice_value, j.expected_credit, j.credit_direction, j.credit_received,
                j.call_id, j.executing_office_id, j.contracting_office_id, j.closed_at, j.closed_flag,
                c.call_code, " . billing_hold_office_sql('j') . " hold_office_id,
                (SELECT ho.name FROM offices ho WHERE ho.id=" . billing_hold_office_sql('j') . ") hold_office_name,
                bp.display_name, bp.legal_name, bn.boss_number, o.name office_name
         FROM jobs j
         LEFT JOIN calls c ON c.id = j.call_id
         LEFT JOIN business_partners bp ON bp.id = c.client_id
         LEFT JOIN boss_numbers bn ON bn.id = j.boss_id
         LEFT JOIN offices o ON o.id = j.executing_office_id
         WHERE $jw AND ($fw)
         ORDER BY (j.invoice_due_date <> '') DESC, j.invoice_due_date ASC, j.id DESC",
        array_merge($ja, $fa));
    if (wants_csv()) {
        $csv = [['Job', T('boss'), 'Client','Office','Amount','Invoice raised','Invoice no','Invoice date','Due date','Payment received','Payment amount','Credit direction','Credit received']];
        foreach ($rows as $r) {
            $csv[] = [$r['job_code'], $r['boss_number'], $r['display_name'] ?: $r['legal_name'], $r['office_name'],
                (float)($r['invoice_amount'] ?: ($r['invoice_value'] ?: $r['expected_credit'])), !empty($r['invoice_raised']) ? 'Yes' : 'No', $r['invoice_number'],
                $r['invoice_date'], $r['invoice_due_date'], !empty($r['payment_received']) ? 'Yes' : 'No', (float)$r['payment_amount'],
                $r['credit_direction'], !empty($r['credit_received']) ? 'Yes' : 'No'];
        }
        csv_download('invoicing-' . ($f ?: 'all') . '-' . date('Y-m-d') . '.csv', $csv);
    }
    view('ops/invoicing', ['counts' => ops_invoicing_counts(), 'rows' => $rows, 'f' => $f, 'today' => $today]);
}

// ---- Calculations ----------------------------------------------------------
// Working days in a month = calendar days − Sundays − public holidays.
// Working days across a date window, month by month — the denominator for any
// utilisation figure that covers more than one month. A report over a quarter
// divided by ONE month's days (as /reports once did) reads over 100%.
function working_days_between($from, $to) {
    $ts = strtotime(substr((string)$from, 0, 10)); $end = strtotime(substr((string)$to, 0, 10));
    if (!$ts || !$end || $end < $ts) return 0;
    $days = 0;
    while ($ts <= $end) {
        $days += working_days_in_month((int)date('Y', $ts), (int)date('n', $ts));
        $ts = strtotime(date('Y-m-01', $ts) . ' +1 month');
    }
    return $days;
}
function working_days_in_month($year, $month) {
    $days = (int)date('t', mktime(0, 0, 0, $month, 1, $year));
    $sundays = 0;
    for ($d = 1; $d <= $days; $d++) {
        if ((int)date('w', mktime(0, 0, 0, $month, $d, $year)) === 0) $sundays++;
    }
    $mm = sprintf('%04d-%02d', $year, $month);
    $hol = (int)ops_val("SELECT COUNT(*) FROM holidays WHERE hol_date LIKE ?", ["$mm-%"]);
    $wd = $days - $sundays - $hol;
    return $wd > 0 ? $wd : ($days - $sundays);
}
// Overhead / contingency %: per-office if set, else a global default, else the
// hard-coded fallback. Lets each independent office tune its own profitability.
function global_overhead_pct() { $v = setting_get('overhead_pct', ''); return $v !== '' ? (float)$v : OVERHEAD_PCT; }
function global_contingency_pct() { $v = setting_get('contingency_pct', ''); return $v !== '' ? (float)$v : 0; }
function office_overhead_pct($officeId) {
    if ($officeId) { $v = ops_val("SELECT overhead_pct FROM offices WHERE id=?", [$officeId]); if ($v !== null && $v !== '') return (float)$v; }
    return global_overhead_pct();
}
function office_contingency_pct($officeId) {
    if ($officeId) { $v = ops_val("SELECT contingency_pct FROM offices WHERE id=?", [$officeId]); if ($v !== null && $v !== '') return (float)$v; }
    return global_contingency_pct();
}
// Loaded daily cost for an inspector (salary + overhead) / working days this month.
function inspector_daily_cost($salary_ctc, $year = null, $month = null, $officeId = null) {
    $year = $year ?: (int)date('Y'); $month = $month ?: (int)date('n');
    $oh = $officeId !== null ? office_overhead_pct($officeId) : global_overhead_pct();
    $loadedMonthly = ((float)$salary_ctc / 12) * (1 + $oh / 100);
    $wd = working_days_in_month($year, $month);
    return $wd > 0 ? $loadedMonthly / $wd : 0;
}
function days_between($a, $b) {
    if (!$a || !$b) return null;
    $ta = strtotime($a); $tb = strtotime($b);
    if ($ta === false || $tb === false) return null;
    return (int)round(($tb - $ta) / 86400);
}
function job_mandays($job) {
    if ((float)($job['mandays'] ?? 0) > 0) return (float)$job['mandays'];
    $d = days_between($job['inspection_start_date'] ?? '', $job['inspection_end_date'] ?? '');
    $f = function_exists('job_day_factor') ? job_day_factor($job) : 1;   // half man-day deputation
    return ($d !== null ? max(1, $d + 1) : 1) * $f;
}
function job_expenses_total($jobId) {
    $base = (float)(ops_one("SELECT COALESCE(SUM(travel+local+food+lodging+misc),0) t FROM expenses WHERE job_id=?", [$jobId])['t'] ?? 0);
    $extra = 0;
    foreach (ops_all("SELECT extra FROM expenses WHERE job_id=? AND extra IS NOT NULL AND extra<>''", [$jobId]) as $r)
        foreach (expense_extra_decode($r['extra']) as $v) $extra += (float)$v;
    return $base + $extra;
}
// Codes handled by the fixed columns; everything else in the expense_heading list is an "extra".
const EXPENSE_BASE_CODES = ['TRAVEL','LOCAL','FOOD','LODGING','MISC'];
// Configurable headings beyond the fixed 5 (added by the user under expense_heading).
function expense_extra_headings() {
    $out = [];
    foreach (lk_options_or('expense_heading', EXPENSE_HEADINGS) as $code=>$label)
        if (!in_array($code, EXPENSE_BASE_CODES, true)) $out[$code] = $label;
    return $out;
}
function expense_extra_decode($json) {
    if (!$json) return [];
    $a = json_decode($json, true);
    return is_array($a) ? $a : [];
}
// Merge legacy base labels (renamable via expense_heading list) with extras.
function expense_heading_labels() {
    $lk = lk_options_or('expense_heading', EXPENSE_HEADINGS);
    $out = [];
    foreach (['TRAVEL'=>'travel','LOCAL'=>'local','FOOD'=>'food','LODGING'=>'lodging','MISC'=>'misc'] as $code=>$col)
        $out[$col] = $lk[$code] ?? EXPENSE_HEADINGS[$code];
    return $out; // col => label for the 5 base columns
}
// Full profitability breakdown for a job (Master Admin sees the salary part).
// ---------------------------------------------------------------------------
//  Invoice value and revenue are two different numbers
//
//  The owner's definition, and the only one used anywhere:
//
//    INVOICE VALUE  is what the client is charged, as agreed on the purchase
//                   order or the quotation. Once a bill is actually raised it
//                   is the bill; until then it is the agreed figure.
//
//    REVENUE        is what a branch keeps. Where the branch holding the order
//                   and the branch doing the work are the same, that is the
//                   whole invoice value. Where they differ, the holding branch
//                   passes a credit to the executing branch: the holder keeps
//                   invoice − credit, and the executor books the credit.
//
//  Two consequences worth stating, because both were wrong before:
//    · added across every branch, revenue equals the invoice value exactly —
//      no work is counted twice and none disappears;
//    · a same-office job is NOT worth nothing. It used to read zero because
//      only the inter-office credit was looked at, and a same-office job has
//      none.
// ---------------------------------------------------------------------------
// Jobs raised before the two columns existed take their figures from the call
// they came from, once. Anything already filled in is left alone, so this is
// safe to run on every boot.
function jobs_backfill_money() {
    try {
        db()->exec("UPDATE jobs SET invoice_value = COALESCE(
                        (SELECT c.billable_value FROM calls c WHERE c.id = jobs.call_id), 0)
                    WHERE COALESCE(invoice_value,0) = 0 AND call_id IS NOT NULL");
        db()->exec("UPDATE jobs SET contracting_office_id =
                        (SELECT COALESCE(c.contracting_office_id, c.ibo_office_id) FROM calls c WHERE c.id = jobs.call_id)
                    WHERE contracting_office_id IS NULL AND call_id IS NOT NULL");
    } catch (Throwable $e) { /* a fresh database has nothing to carry */ }
}

function job_money($job) {
    // Billed if it has been billed, agreed if it has not. An invoice for zero
    // is not an invoice, so it does not displace the agreed figure.
    // §28 (P9) — the billed figure honours the revenue reader switch, exactly as the
    // "invoiced" column on /mis does. Until 19 Oct 2026 this read the legacy snapshot
    // whatever the switch said, so in ledger mode one screen showed revenue from one
    // source and invoiced from another (GAP-040). A bulk reader primes
    // $job['_ledger_net'] from revrecon_ledger_net_map() to avoid a query per job.
    $billed  = function_exists('job_invoiced_amount')
             ? (float)job_invoiced_amount($job, array_key_exists('_ledger_net', $job) ? $job['_ledger_net'] : null)
             : (float)($job['invoice_amount'] ?? 0);
    $agreed  = (float)($job['invoice_value'] ?? 0);
    if ($agreed <= 0 && !empty($job['call_id']))
        $agreed = (float)ops_val("SELECT billable_value FROM calls WHERE id=?", [(int)$job['call_id']]);
    $invoice = $billed > 0 ? $billed : $agreed;

    $exe = (int)($job['executing_office_id'] ?? 0);
    $hold = (int)($job['contracting_office_id'] ?? 0);
    if (!$hold && !empty($job['call_id']))
        $hold = (int)ops_val("SELECT COALESCE(contracting_office_id, ibo_office_id) FROM calls WHERE id=?", [(int)$job['call_id']]);
    $cross = $exe && $hold && $exe !== $hold;
    // The credit only means anything across offices. On a same-office job any
    // figure sitting in that column is a leftover, not money moving.
    $credit = $cross ? (float)($job['expected_credit'] ?? 0) : 0.0;
    // An older cross-office job may carry the credit and nothing else, because
    // until now only the credit was ever recorded. Subtracting it from an
    // invoice value of nothing would show the holding branch a loss it never
    // made. Where there is no invoice value on record, the credit is the whole
    // of it: the holding branch keeps nothing, which is the honest reading of a
    // job whose client charge was never written down.
    if ($invoice <= 0 && $credit > 0) $invoice = $credit;

    return [
        'invoice' => $invoice, 'billed' => $billed, 'agreed' => $agreed,
        'credit' => $credit, 'cross' => $cross,
        'contracting_office_id' => $hold ?: null, 'executing_office_id' => $exe ?: null,
        // What each side keeps. On a same-office job the one office keeps it
        // all, and the two shares must never be added together.
        'rev_holder'   => $cross ? $invoice - $credit : $invoice,
        'rev_executor' => $cross ? $credit : $invoice,
    ];
}

// What one branch books on this job — or, with no branch named, what the
// company books, which is the invoice value itself.
// Field-finding #12 — commercial visibility on a CROSS-OFFICE job (executed by one office, contracted by
// another). The executing office may see ONLY its own inter-office credit for the call plus whether the job
// is invoiced (a capsule, no amount); every other commercial figure — invoice value, client billing,
// revenue, profit — belongs to the contracting/owning office. Returns:
//   'FULL'        — master, ALL-scope, a same-office job, or a viewer whose scope includes the CONTRACTING office
//   'CREDIT_ONLY' — a viewer whose scope covers the EXECUTING office but not the contracting one (cross-office)
// Same-office jobs are always FULL for anyone who can open them. Fail-closed: never FULL for an outsider.
function job_commercial_view($job) {
    if (function_exists('is_master') && is_master()) return 'FULL';
    $off = function_exists('scope_offices') ? scope_offices() : 'ALL';
    if ($off === 'ALL') return 'FULL';
    $m = job_money($job);
    if (empty($m['cross'])) return 'FULL';                                   // one office does it all
    $scope = is_array($off) ? array_map('intval', $off) : [];
    $contract = (int)($m['contracting_office_id'] ?? 0);
    if ($contract && in_array($contract, $scope, true)) return 'FULL';       // the owning office sees all
    return 'CREDIT_ONLY';                                                    // executing-office (or outsider) view
}

function job_revenue_for($job, $officeId = null) {
    $m = job_money($job);
    if (!$officeId) return $m['invoice'];
    $officeId = (int)$officeId;
    if (!$m['cross'])
        return ($officeId === (int)$m['executing_office_id'] || $officeId === (int)$m['contracting_office_id'])
             ? $m['invoice'] : 0.0;
    if ($officeId === (int)$m['contracting_office_id']) return $m['rev_holder'];
    if ($officeId === (int)$m['executing_office_id'])   return $m['rev_executor'];
    return 0.0;
}

// Money on one job. With no office named this is the company's view: the whole
// invoice against every cost the job caused. Named a branch, it is that
// branch's share of the revenue — and the costs, which sit with whoever did
// the work.
// "Everything on this job, at a glance" — a compact index of the related things
// (reports, release notes, QAPs, NCRs, invoices, expenses, photos) with counts
// and where each lives, so whoever opens a job sees the whole picture and jumps
// straight to any part without hunting through tabs or other screens. Every count
// is guarded, so a module that isn't installed (or a table not yet migrated) can
// never break the page. Generic — nothing hardcoded to a client or trade.
function job_glance($job) {
    $jid = (int)($job['id'] ?? 0);
    $cnt = function($sql, $args = []) { try { return (int) ops_val($sql, $args); } catch (Throwable $e) { return 0; } };
    $lblReport = function_exists('Tl') ? Tl('report') : 'report';
    // The NCR register is a full route (not an in-page anchor), and it is guarded
    // twice over: the viewer needs mod.ncr.view AND the inspection/lab
    // accreditation pack must be switched on. Linking to it unconditionally sends
    // anyone without both — an inspector, or any office with the pack off —
    // bouncing to the dashboard. So the chip only becomes a link when the
    // register is actually reachable; otherwise it shows the count, inert.
    $ncrReach = (function_exists('can') && can('mod.ncr.view') || (function_exists('is_master') && is_master()))
        && (!function_exists('accredited_pack_on') || accredited_pack_on());
    return [
        'reports'  => ['n'=>$cnt("SELECT COUNT(*) FROM report_docs WHERE job_id=? AND COALESCE(deleted,0)=0", [$jid]), 'href'=>'#reports', 'label'=>$lblReport.'s'],
        'releases' => ['n'=>$cnt("SELECT COUNT(*) FROM report_docs WHERE job_id=? AND COALESCE(deleted,0)=0 AND type_code IN ('RN','IRN')", [$jid]), 'href'=>'#reports', 'label'=>'release notes'],
        'qaps'     => ['n'=>(function_exists('job_qaps') ? count(job_qaps($jid)) : 0), 'href'=>'#qaps', 'label'=>'QAP / refs'],
        'ncrs'     => ['n'=>$cnt("SELECT COUNT(*) FROM nonconformities WHERE job_id=?", [$jid]), 'href'=>($ncrReach ? '/ncr?job='.$jid : ''), 'label'=>'NCRs'],
        //  Owner, 29 Nov 2026 (bug fix) — a chip only jumps to a panel this viewer
        //  actually has: the invoice panel is shown to credit / reconcile rights
        //  only, and the expenses chip goes to the Expenses fold (it used to jump
        //  to the client-bills panel, which is often not on the page).
        'invoices' => ['n'=>(function_exists('books_invoices_for_job') ? count(books_invoices_for_job($jid)) : 0),
                       'href'=>((function_exists('can') && (can('data.credit') || can('finance.reconcile'))) || (function_exists('is_master') && is_master()) ? '#invoice' : ''), 'label'=>'invoices'],
        'expenses' => ['n'=>$cnt("SELECT COUNT(*) FROM expenses WHERE job_id=?", [$jid]), 'href'=>'#expenses', 'label'=>'expenses'],
        'photos'   => ['n'=>$cnt("SELECT COUNT(*) FROM report_files rf JOIN report_docs d ON d.id=rf.report_doc_id WHERE d.job_id=? AND rf.kind='photo'", [$jid]), 'href'=>'#reports', 'label'=>'photos'],
    ];
}
// Module 05 — Job 360 status header: one read-only answer to "where is this job,
// who owns it now, and what is blocking it", consolidated from data and helpers that
// already exist (the nowband narrates the next step; this names the stage, the owner
// and every blocker in one place). Blockers tagged money=true are hidden from a field
// inspector by the caller. Every probe is guarded so a missing helper never breaks it.
//  Stage 1 B2 (owner, 24 Nov 2026; Stage 0 S1-06) — THE JOB'S STAGE, DERIVED.
//  jobs.stage is a field the application never advances (13 open demo jobs read
//  "Report pending" while the Operations home counted 0), so every screen that shows
//  a job's stage now derives it from the facts it already has: the closed flag, the
//  dates and the report documents. Only the two states a person sets on purpose are
//  read from the field — Cancelled (Cancel assignment) and On hold. The words are the
//  existing job-stage list (Settings → lists) — no new stage.
//  $facts (optional): ['any'=>n, 'review'=>n, 'issued'=>n] report-document counts the
//  caller already has; otherwise they are read here.
function job_stage_key($job, $facts = null) {
    $job = (array) $job;
    $jid = (int) ($job['id'] ?? ($job['job_id'] ?? 0));
    // A list row may not carry every column; fill the missing ones once.
    if ($jid && (!array_key_exists('closed_flag', $job) || !array_key_exists('reporting_frequency', $job) || !array_key_exists('inspection_end_date', $job))) {
        try { $job += (ops_one("SELECT * FROM jobs WHERE id=?", [$jid]) ?: []); } catch (Throwable $e) {}
    }
    if (!empty($job['closed_flag'])) return 'CLOSED';
    $raw = strtoupper((string) ($job['stage'] ?? ''));
    if ($raw === 'CANCELLED') return 'CANCELLED';
    if ($raw === 'ON_HOLD')   return 'ON_HOLD';
    if (!is_array($facts)) {
        $facts = ['any' => 0, 'review' => 0, 'issued' => 0];
        if ($jid) try {
            $r = ops_one("SELECT COUNT(*) a, SUM(CASE WHEN status IN ('VETTING','UNDER_REVIEW') THEN 1 ELSE 0 END) r,
                                 SUM(CASE WHEN COALESCE(finalized,0)=1 THEN 1 ELSE 0 END) i
                          FROM report_docs WHERE job_id=? AND COALESCE(deleted,0)=0", [$jid]) ?: [];
            $facts = ['any' => (int) ($r['a'] ?? 0), 'review' => (int) ($r['r'] ?? 0), 'issued' => (int) ($r['i'] ?? 0)];
        } catch (Throwable $e) {}
    }
    $today = date('Y-m-d');
    $start = trim((string) ($job['inspection_start_date'] ?? ''));
    $end   = trim((string) ($job['inspection_end_date'] ?? ''));
    $sd    = trim((string) ($job['scheduled_date'] ?? ''));
    $needsRp  = strtoupper(trim((string) ($job['reporting_frequency'] ?? ''))) !== 'NOREPORT';
    $uploaded = trim((string) ($job['report_upload_date'] ?? '')) !== '';
    if ($needsRp && ($facts['issued'] || $facts['review'] || $uploaded)) return 'SUBMITTED';
    if ($needsRp && ($facts['any'] || ($end !== '' && $end < $today)))  return 'REPORT_PENDING';
    if (($start !== '' && $start <= $today) || ($sd !== '' && $sd <= $today)) return 'IN_PROGRESS';
    return 'ALLOCATED';
}
function job_stage_label($job, $facts = null) {
    $job = (array) $job;
    $k = job_stage_key($job, $facts);
    $map = function_exists('lk_options_or') ? lk_options_or('job_stage', JOB_STAGES) : JOB_STAGES;
    if ($k === 'ALLOCATED' && empty($job['inspector_id']) && empty($job['subcon_id']) && function_exists('opk_label')
        && (array_key_exists('inspector_id', $job) || array_key_exists('subcon_id', $job)))
        return opk_label('no_engineer');
    return $map[$k] ?? (JOB_STAGES[$k] ?? $k);
}
function job_now($job) {
    $job = (array)$job;
    $jid = (int)($job['id'] ?? 0);
    $stageMap = (function_exists('lk_options_or') ? lk_options_or('job_stage', JOB_STAGES) : JOB_STAGES);
    $closed = !empty($job['closed_flag']);

    // Report state, to decide the owner and reflect Module 07.
    $cnt = function ($sql, $a = []) { try { return (int) ops_val($sql, $a); } catch (Throwable $e) { return 0; } };
    $anyReport = $cnt("SELECT COUNT(*) FROM report_docs WHERE job_id=? AND COALESCE(deleted,0)=0", [$jid]);
    $inReview  = $cnt("SELECT COUNT(*) FROM report_docs WHERE job_id=? AND COALESCE(deleted,0)=0 AND status IN ('VETTING','UNDER_REVIEW')", [$jid]);
    $issued    = $cnt("SELECT COUNT(*) FROM report_docs WHERE job_id=? AND COALESCE(deleted,0)=0 AND COALESCE(finalized,0)=1", [$jid]);
    $sched = trim((string)($job['scheduled_date'] ?? '')) !== '';
    $ins = trim((string)($job['inspector_name'] ?? '')) ?: 'the inspector';

    $stage = job_stage_label($job, ['any' => $anyReport, 'review' => $inReview, 'issued' => $issued]);

    if ($closed)          $owner = '—';
    elseif ($inReview)    $owner = 'Reviewer / approver';
    elseif ($issued)      $owner = $ins . ' — close the job';
    elseif ($anyReport)   $owner = $ins . ' — finish the report';
    elseif ($sched)       $owner = $ins;
    else                  $owner = 'Coordinator — schedule it';

    // Blockers — consolidated from the existing banners' sources.
    $blk = [];
    if (!$closed) {
        try { if (function_exists('job_lock_state')) { $ls = job_lock_state($job); if (!empty($ls['locked'])) $blk[] = ['label'=>'Locked — edits frozen', 'href'=>'', 'money'=>false]; } } catch (Throwable $e) {}
        try { if (function_exists('job_hold_reasons')) foreach ((array)job_hold_reasons($job) as $hr) { $t = trim((string)(is_array($hr) ? ($hr['text'] ?? ($hr['reason'] ?? '')) : $hr)); if ($t !== '') $blk[] = ['label'=>$t, 'href'=>'#reports', 'money'=>false]; } } catch (Throwable $e) {}
        try { if (function_exists('hwp_for_job')) { $open = 0; foreach ((array)hwp_for_job($jid) as $p) if (($p['status'] ?? '') === 'OPEN') $open++; if ($open) $blk[] = ['label'=>$open . ' hold / witness point' . ($open === 1 ? '' : 's') . ' still open', 'href'=>'#holdpoints', 'money'=>false]; } } catch (Throwable $e) {}
        try { if (function_exists('job_bills_missing') && job_bills_missing($job)) $blk[] = ['label'=>'Client bills still required before invoicing', 'href'=>'#bills', 'money'=>true]; } catch (Throwable $e) {}
    }
    return ['stage' => $stage, 'owner' => $owner, 'blockers' => $blk, 'closed' => $closed];
}
function job_profit($job, $officeId = null) {
    $mandays = job_mandays($job);
    $office = $job['executing_office_id'] ?? null;
    $m = job_money($job);
    $revenue = job_revenue_for($job, $officeId);
    // A branch only bears the cost of the work it actually did.
    $bearsCost = !$officeId || (int)$officeId === (int)$office;

    // --- the engineer's own time, unloaded ---------------------------------
    // The daily cost used elsewhere already has the overhead baked into it,
    // which is right for a rate but wrong for a statement: it hides the
    // overhead inside "salary" and there is then no line to point at. Here the
    // salary is the salary and the overhead is its own line, and the two add up
    // to exactly what the loaded rate would have given.
    // Phase 2 §30 — historical reproducibility. The only rate-volatile inputs are the
    // unloaded daily base (salary ÷ 12 ÷ working-days), the office overhead % and the
    // contingency %. A CLOSED job freezes these onto itself (cost_basis_at set), so its
    // profit is reproducible and does NOT drift when today's salary, office %, holidays,
    // or the calendar month change. An open / un-snapshotted job computes live exactly as
    // before — nothing changes for it, and a snapshot equals the live value at snapshot
    // time (so freezing an old job changes no displayed number, only stops future drift).
    if (trim((string)($job['cost_basis_at'] ?? '')) !== '') {
        $dailyBase = (float)($job['cost_daily_base'] ?? 0);
        $ohPct     = (float)($job['cost_oh_pct'] ?? 0);
        $contPct   = (float)($job['cost_contingency_pct'] ?? 0);
    } else {
        $salary_ctc = $job['inspector_id']
            ? (float)ops_val("SELECT salary_ctc + COALESCE(agency_cost,0) FROM inspectors WHERE id=?", [$job['inspector_id']])
            : 0;
        $wd = working_days_in_month((int)date('Y'), (int)date('n'));
        $dailyBase = ($salary_ctc && $wd > 0) ? ($salary_ctc / 12) / $wd : 0;
        $ohPct   = office_overhead_pct($office);
        $contPct = office_contingency_pct($office);
    }
    $labour   = $bearsCost ? round($dailyBase * $mandays, 2) : 0;
    $overhead = $bearsCost ? round($labour * $ohPct / 100, 2) : 0;
    $daily    = $dailyBase * (1 + $ohPct / 100);          // the loaded rate, for display

    // --- everything else the job cost -------------------------------------
    $expenses = $bearsCost ? job_expenses_total($job['id']) : 0;   // booked at closure
    // What the engineer actually claimed on their monthly voucher against this
    // job — travel, lodging, food. Real money out of the branch, and it was
    // missing from this sum entirely.
    $voucher  = $bearsCost ? job_voucher_total($job['id']) : 0;
    // §28 (P10) — the sub-contractor cost honours the cost reader switch. The ledger
    // map is request-cached, so this stays O(1) even when job_profit loops all jobs.
    $subcon   = $bearsCost ? (function_exists('job_subcon_cost') ? job_subcon_cost($job) : (float)($job['subcon_cost'] ?? 0)) : 0;
    $other    = $bearsCost ? (float)($job['other_cost'] ?? 0) : 0;

    // What the client agreed to pay back on top of the fee — the bills filed
    // against a ticked heading. It is money the branch laid out and then got
    // back, so leaving it in the cost would show a loss the branch never made.
    // Capped at what the job actually cost in expenses, so a mis-keyed bill can
    // never invent profit out of nothing.
    // Guarded the same way boot() guards its modules: if bills.php did not
    // upload, profitability still opens — it simply shows nothing recovered,
    // rather than taking the whole screen down.
    $recovered = ($bearsCost && function_exists('job_recovered_total'))
        ? min(job_recovered_total($job), $expenses + $voucher) : 0;

    // P8 Option B — when reimbursable de-duplication is switched on (off by default),
    // subtract the detected overlap between the two reimbursable doors for a both-sided
    // job. Uses the already-computed figures, so it adds no query. An estimate, by design.
    $dedupe = ($bearsCost && function_exists('reimbursable_dedupe_amount'))
        ? (float)reimbursable_dedupe_amount($expenses, $voucher) : 0.0;
    $direct = $labour + $overhead + $expenses + $voucher + $subcon + $other - $recovered - $dedupe;
    $contingency = round($direct * $contPct / 100, 2);
    $cost = round($direct + $contingency, 2);
    $profit = round($revenue - $cost, 2);

    return [
        'mandays' => $mandays, 'daily_cost' => $daily, 'daily_base' => $dailyBase,
        'labour' => $labour, 'overhead' => $overhead, 'overhead_pct' => $ohPct,
        'expenses' => $expenses, 'voucher' => $voucher, 'subcon' => $subcon, 'other' => $other,
        'recovered' => $recovered, 'dedupe' => $dedupe,
        'chargeable' => function_exists('chargeable_head_labels') ? chargeable_head_labels($job) : [],
        'contingency' => $contingency, 'contingency_pct' => $contPct,
        'cost' => $cost,
        'revenue' => $revenue,
        'invoice' => $m['invoice'], 'billed' => $m['billed'], 'own_credit' => $m['credit'],
        'cross' => $m['cross'],
        // Kept under its old name so nothing that reads it has to change; it is
        // the revenue for whoever this view is about.
        'credit' => $revenue,
        'profit' => $profit,
        'margin' => $revenue > 0 ? round($profit / $revenue * 100, 1) : null,
    ];
}

// ============================================================================
//  V69 (owner, 10 Dec 2026) — WORK DONE month by month.
//  "Billed" is what was invoiced, in the month of the invoice date (accounts, GST — unchanged).
//  "Work done" is what profit is worked out on: a job that runs across months has its fee and
//  its costs split by the calendar days in each month. A job inside one month, or one that
//  finished before the effective-from date (a setting), counts whole in the month it ended —
//  so figures already reported for earlier periods do not move.
//  Example: DEMO-J-103, 11 Dec 2026 – 10 Jun 2027 (182 days), ₹14,40,000 → Dec 21 days
//  ₹1,66,154 … Jun 10 days ₹79,121; FY 2026-27 carries 111 days (₹8,78,242).
// ============================================================================
function work_spread_from() {
    $d = trim((string)(function_exists('setting_get') ? setting_get('work_spread_from', '2026-04-01') : '2026-04-01'));
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? $d : '2026-04-01';
}
// [first day, last day] of a job's work (Y-m-d). The last day is the date the job always
// counted on (inspection end, else start, else scheduled).
function job_span_dates($job) {
    $d = fn($k) => substr(trim((string)($job[$k] ?? '')), 0, 10);
    $e = $d('inspection_end_date') ?: ($d('inspection_start_date') ?: $d('scheduled_date'));
    $s = $d('inspection_start_date') ?: ($d('scheduled_date') ?: $e);
    if ($s === '' || $s > $e) $s = $e;
    return [$s, $e];
}
// Is this job's work spread month by month?
function job_is_spread($job) {
    [$s, $e] = job_span_dates($job);
    return $e !== '' && substr($s, 0, 7) !== substr($e, 0, 7) && $e >= work_spread_from();
}
// The part of a job that falls in [from, to]: 1 = all of it, 0 = none.
function job_period_share($job, $from, $to) {
    [$s, $e] = job_span_dates($job);
    if ($e === '') return 0.0;
    if (!job_is_spread($job)) return ($e >= $from && $e <= $to) ? 1.0 : 0.0;
    $a = max($s, (string)$from); $b = min($e, (string)$to);
    if ($a > $b) return 0.0;
    $days = fn($x, $y) => (int)round((strtotime($y . ' 12:00') - strtotime($x . ' 12:00')) / 86400) + 1;
    return min(1.0, $days($a, $b) / max(1, $days($s, $e)));
}
// Days of the job inside [from, to] and in all — for "111 of 182 days" on screen.
function job_period_days($job, $from, $to) {
    [$s, $e] = job_span_dates($job);
    if ($e === '') return [0, 0];
    $days = fn($x, $y) => (int)round((strtotime($y . ' 12:00') - strtotime($x . ' 12:00')) / 86400) + 1;
    $a = max($s, (string)$from); $b = min($e, (string)$to);
    return [$a > $b ? 0 : $days($a, $b), $days($s, $e)];
}
// SQL that picks every job with any work in [from, to] (the share then decides how much).
// Returns [sql, args]. $al is the jobs table alias ('' for none).
function job_period_sql($from, $to, $al = 'j') {
    $c = $al !== '' ? $al . '.' : '';
    return ["(COALESCE(NULLIF({$c}inspection_end_date,''), NULLIF({$c}inspection_start_date,''), {$c}scheduled_date) >= ?"
          . " AND COALESCE(NULLIF({$c}inspection_start_date,''), NULLIF({$c}scheduled_date,''), {$c}inspection_end_date) <= ?)",
            [(string)$from, (string)$to]];
}
// Keep the jobs with work in [from, to]; each carries its share as _share.
function jobs_with_share(array $jobs, $from, $to) {
    $out = [];
    foreach ($jobs as $j) {
        $sh = job_period_share($j, $from, $to);
        if ($sh <= 0) continue;
        $j['_share'] = $sh;
        $out[] = $j;
    }
    return $out;
}
// A job's profit scaled to its share of the period (fee and every cost alike; the margin is
// the job's own). The whole-job facts (invoice, billed) stay whole.
function job_profit_scaled(array $p, $share) {
    $share = (float)$share;
    if ($share >= 0.999999) return $p + ['share' => 1.0];
    foreach (['mandays','labour','overhead','expenses','voucher','subcon','other','recovered','dedupe',
              'contingency','cost','revenue','credit','own_credit','profit'] as $k)
        if (isset($p[$k]) && is_numeric($p[$k])) $p[$k] = round((float)$p[$k] * $share, 2);
    $p['share'] = $share;
    return $p;
}
// job_profit() for the part of the job in the period the row was picked for (_share).
function job_profit_period($job, $officeId = null) {
    return job_profit_scaled(job_profit($job, $officeId), (float)($job['_share'] ?? 1.0));
}
// What was BILLED in [from, to]: issued invoices by invoice date, before GST, less credit notes
// by their date. $office / $client / $sbu narrow it the way the screens do.
function billed_in_period($from, $to, $office = 0, $client = 0, $sbu = '') {
    $w = "status IN ('ISSUED','PART_PAID','PAID') AND COALESCE(invoice_date,'') >= ? AND COALESCE(invoice_date,'') <= ?";
    $a = [(string)$from, (string)$to];
    if ($office) { $w .= " AND office_id = ?"; $a[] = (int)$office; }
    if ($client) { $w .= " AND partner_id = ?"; $a[] = (int)$client; }
    if ($sbu !== '') { $w .= " AND COALESCE(sbu,'') = ?"; $a[] = (string)$sbu; }
    $sc = function_exists('scope_offices') ? scope_offices() : 'ALL';
    if ($sc !== 'ALL' && is_array($sc) && $sc) $w .= " AND office_id IN (" . implode(',', array_map('intval', $sc)) . ")";
    $v = 0.0;
    try { $v = (float)ops_val("SELECT COALESCE(SUM(subtotal),0) FROM invoices WHERE $w", $a); } catch (Throwable $e) { $v = 0.0; }
    try {
        $cw = "COALESCE(c.cn_date,'') >= ? AND COALESCE(c.cn_date,'') <= ? AND COALESCE(c.status,'') <> 'CANCELLED'";
        $ca = [(string)$from, (string)$to];
        if ($office) { $cw .= " AND i.office_id = ?"; $ca[] = (int)$office; }
        if ($client) { $cw .= " AND i.partner_id = ?"; $ca[] = (int)$client; }
        if ($sbu !== '') { $cw .= " AND COALESCE(i.sbu,'') = ?"; $ca[] = (string)$sbu; }
        if ($sc !== 'ALL' && is_array($sc) && $sc) $cw .= " AND i.office_id IN (" . implode(',', array_map('intval', $sc)) . ")";
        $v -= (float)ops_val("SELECT COALESCE(SUM(c.subtotal),0) FROM credit_notes c LEFT JOIN invoices i ON i.id = c.invoice_id WHERE $cw", $ca);
    } catch (Throwable $e) {}
    return round($v, 2);
}

// Phase 2 §30 — freeze a job's rate basis so its profit is reproducible. Captures the
// CURRENT live daily-base / overhead% / contingency% (identical to job_profit's live
// path) onto the job. Idempotent: a job already frozen is left alone (so a re-close or a
// backfill never re-freezes at a later, different rate). Called at job close and by the
// nightly backfill. Freezing equals the live value at freeze time, so it changes no
// displayed number — it only stops future drift.
function job_cost_snapshot($jobId, $force = false) {
    $jobId = (int)$jobId;
    $job = ops_one("SELECT id, executing_office_id, inspector_id, cost_basis_at FROM jobs WHERE id=?", [$jobId]);
    if (!$job) return false;
    if (!$force && trim((string)($job['cost_basis_at'] ?? '')) !== '') return false;
    $office = $job['executing_office_id'] ?? null;
    $salary = $job['inspector_id']
        ? (float)ops_val("SELECT salary_ctc + COALESCE(agency_cost,0) FROM inspectors WHERE id=?", [$job['inspector_id']]) : 0;
    $wd = working_days_in_month((int)date('Y'), (int)date('n'));
    $dailyBase = ($salary && $wd > 0) ? ($salary / 12) / $wd : 0;
    try {
        db()->prepare("UPDATE jobs SET cost_daily_base=?, cost_oh_pct=?, cost_contingency_pct=?, cost_basis_at=? WHERE id=?")
            ->execute([round($dailyBase, 6), office_overhead_pct($office), office_contingency_pct($office), date('c'), $jobId]);
    } catch (Throwable $e) { return false; }
    return true;
}
// Freeze already-closed jobs that have no basis yet, using their CURRENT live value —
// today's displayed profit is unchanged, but from now on it cannot drift. Bounded; safe
// to run repeatedly (nightly). Returns the count frozen.
function jobs_backfill_cost_basis($limit = 500) {
    $n = 0;
    try {
        $rows = ops_all("SELECT id FROM jobs WHERE closed_flag=1 AND COALESCE(cost_basis_at,'')='' LIMIT " . max(1, (int)$limit)) ?: [];
        foreach ($rows as $r) if (job_cost_snapshot((int)$r['id'])) $n++;
    } catch (Throwable $e) {}
    return $n;
}

// Phase 2 §28 — the financial-truth switch. Unified is now the shipped DEFAULT (sign-off given
// 2026-08-26, after the before/after preview): MIS, the SBU-PL contract table and the boss/owner
// view all read the ONE canonical engine (`job_profit`, frozen per §30), so a job shows the same
// profit everywhere. The change was downward, to the true figure — overhead/voucher/other/
// contingency were being dropped by the old partial formula. An installation can revert to the
// legacy partial dashboards by setting `finance_truth_unified` to '0'.
function finance_truth_unified() { return (string)setting_get('finance_truth_unified', '1') !== '0'; }

// What the engineer claimed on their monthly voucher against this job. Kept
// apart from the closure expenses because they are entered by different people
// at different times, and a manager asking "why is this job thin" needs to see
// which of the two it was.
function job_voucher_total($jobId) {
    try { return (float)ops_val("SELECT COALESCE(SUM(row_total),0) FROM voucher_entries WHERE job_id=?", [(int)$jobId]); }
    catch (Throwable $e) { return 0.0; }
}


// ---- Email (real send when configured, always logged) ----------------------
// SMTP settings (e.g. Office 365) come from Settings, or env overrides. Null = not configured.
function smtp_config($kind = '') {
    $host = getenv('OPS_SMTP_HOST') ?: setting_get('smtp_host', '');
    // Nothing set for this server or this company: send through the platform
    // owner's e-mail (lib/platform_mail.php), choosing the account & password
    // sender or the general one by the kind of message.
    if (!$host) return function_exists('platform_mail_sender') ? platform_mail_sender($kind) : null;
    return [
        'host' => $host,
        'port' => (int)(getenv('OPS_SMTP_PORT') ?: (setting_get('smtp_port', '') ?: 587)),
        'user' => getenv('OPS_SMTP_USER') ?: setting_get('smtp_user', ''),
        'pass' => getenv('OPS_SMTP_PASS') ?: setting_get('smtp_pass', ''),
        'from' => getenv('OPS_SMTP_FROM') ?: (setting_get('smtp_from', '') ?: (setting_get('smtp_user', '') ?: 'no-reply@mghaiapps.com')),
    ];
}
// Minimal SMTP client (STARTTLS + AUTH LOGIN) — enough for Office 365 / Gmail relay.
// Throws on any protocol error; the caller logs it and the app keeps working.
function smtp_send($cfg, $to, $subject, $body, $cc = '', $attachments = []) {
    $port = (int)$cfg['port'];
    $fp = @fsockopen(($port === 465 ? 'ssl://' : '') . $cfg['host'], $port, $errno, $errstr, 15);
    if (!$fp) throw new Exception("connect failed: $errstr ($errno)");
    stream_set_timeout($fp, 15);
    $read = function() use ($fp) { $d = ''; while (($ln = fgets($fp, 515)) !== false) { $d .= $ln; if (isset($ln[3]) && $ln[3] === ' ') break; } return $d; };
    $say  = function($c) use ($fp, $read) { if ($c !== null) fwrite($fp, $c . "\r\n"); return $read(); };
    $need = function($resp, $code) { if (strncmp($resp, $code, 3) !== 0) throw new Exception('SMTP expected ' . $code . ', got ' . trim($resp)); };
    $ehlo = 'EHLO ' . ($_SERVER['SERVER_NAME'] ?? 'localhost');
    $need($read(), '220');
    $need($say($ehlo), '250');
    if ($port === 587) {
        $need($say('STARTTLS'), '220');
        if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new Exception('TLS negotiation failed');
        $need($say($ehlo), '250');
    }
    $need($say('AUTH LOGIN'), '334');
    $need($say(base64_encode($cfg['user'])), '334');
    $need($say(base64_encode($cfg['pass'])), '235');
    $need($say('MAIL FROM:<' . $cfg['from'] . '>'), '250');
    foreach (array_filter(array_map('trim', array_merge(explode(',', $to), explode(',', $cc)))) as $rcpt)
        $need($say('RCPT TO:<' . $rcpt . '>'), '250');
    $need($say('DATA'), '354');
    $fromName = trim(str_replace(["\r", "\n", '"'], '', (string) (($cfg['from_name'] ?? '') !== '' ? $cfg['from_name'] : app_name())));
    $hdrTop = 'From: "' . $fromName . '" <' . $cfg['from'] . ">\r\nTo: $to\r\n" . ($cc ? "Cc: $cc\r\n" : '')
            . (!empty($cfg['reply_to']) ? 'Reply-To: ' . $cfg['reply_to'] . "\r\n" : '')
            . 'Date: ' . date('r') . "\r\n" . 'Subject: ' . $subject . "\r\nMIME-Version: 1.0\r\n";
    if ($attachments) {
        $bnd = 'b_' . bin2hex(random_bytes(10));
        $headers = $hdrTop . "Content-Type: multipart/mixed; boundary=\"$bnd\"\r\n\r\n";
        $mime = "--$bnd\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n" . str_replace("\r\n", "\n", $body) . "\r\n";
        foreach ($attachments as $a) {
            $mime .= "--$bnd\r\nContent-Type: " . ($a['type'] ?? 'application/octet-stream') . "; name=\"" . $a['name'] . "\"\r\n"
                . "Content-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"" . $a['name'] . "\"\r\n\r\n"
                . chunk_split(base64_encode($a['data'])) . "\r\n";
        }
        $mime .= "--$bnd--";
        $data = $headers . preg_replace('/^\./m', '..', $mime) . "\r\n.";
    } else {
        $headers = $hdrTop . "Content-Type: text/plain; charset=UTF-8\r\n\r\n";
        $data = $headers . preg_replace('/^\./m', '..', str_replace("\r\n", "\n", $body)) . "\r\n.";
    }
    $need($say($data), '250');
    $say('QUIT');
    fclose($fp);
    return true;
}
// Is this a test copy of a live site (config.local.php 'test_copy' => true, or
// OPS_TEST_COPY=1)? A copy holds real customers' addresses, so it must never mail one.
function app_is_test_copy() { return !empty($GLOBALS['APP_TEST_COPY']) || (string)getenv('OPS_TEST_COPY') === '1' || app_is_demo_copy(); }
// Is this the DEMO site for showing clients (config.local.php 'demo_copy' => true, or
// OPS_DEMO_COPY=1)? A demo site is always a test copy as well (see config.php).
function app_is_demo_copy() { return !empty($GLOBALS['APP_DEMO_COPY']) || (string)getenv('OPS_DEMO_COPY') === '1'; }
// On a test copy: may this message go out? Only when EVERY recipient (to and
// cc) is on the testers' own list (config.local.php 'test_mail_to'), so a test
// can check a sign-up code or a reminder in a tester's inbox but never reach a
// customer. A pattern may use * (e.g. *@yourco.com).
function app_test_mail_allowed($to, $cc = '') {
    $list = array_filter(array_map(fn($x) => strtolower(trim((string) $x)), (array) ($GLOBALS['APP_TEST_MAIL_TO'] ?? [])));
    if (!$list) return false;
    $rcpt = array_filter(array_map(fn($x) => strtolower(trim($x)), preg_split('/[,;]+/', (string) $to . ',' . (string) $cc)));
    if (!$rcpt) return false;
    foreach ($rcpt as $r) {
        $hit = false;
        foreach ($list as $pat) if (fnmatch($pat, $r)) { $hit = true; break; }
        if (!$hit) return false;
    }
    return true;
}

// On a test copy: one inbox that receives EVERY e-mail the copy sends, set on
// Platform setup ("Send every e-mail from this test copy to"), so a tester who
// does not edit settings files still sees each sign-up code and reminder.
//
// It is kept in the PLATFORM file (beside the platform e-mail), not only in the
// main site's settings: an e-mail sent from inside a company — a password reset,
// a quotation, a reminder — runs in that company's own database, which never
// held the setting, so the test copy BLOCKED it instead of redirecting it
// (owner, 24 Oct 2026: "password reset for workspace does not send the reset
// link"). A value saved before this lived only in the main site's settings; the
// main site copies it across the first time it reads it.
function app_test_mail_redirect() {
    if (!app_is_test_copy()) return '';
    $ok = fn($a) => filter_var($a, FILTER_VALIDATE_EMAIL) ? $a : '';
    // On the main site its own setting decides (Platform setup saves it there);
    // it is mirrored to the platform file so that e-mail sent from INSIDE a
    // company workspace (own database, no such setting) reaches the same inbox.
    $onMain = !function_exists('current_tenant') || current_tenant() === '';
    if ($onMain) {
        $mine = function_exists('setting_get') ? $ok(strtolower(trim((string) setting_get('test_mail_redirect', '')))) : '';
        if (function_exists('platform_mail_set_test_redirect')) platform_mail_set_test_redirect($mine);
        return $mine;
    }
    return function_exists('platform_mail_get') ? $ok(strtolower(trim((string) (platform_mail_get()['test_redirect'] ?? '')))) : '';
}
// Where a message to $to really lands: the one test inbox when set, else $to.
// Screens that report "sent to …" use this, so they never name an address
// that did not receive it.
function app_test_mail_lands($to) {
    $r = app_test_mail_redirect();
    return $r !== '' ? $r . ' (meant for ' . $to . ')' : (string) $to;
}
// The e-mail part of the red TEST COPY bar, saying what actually happens.
function app_test_mail_banner() {
    if (($r = app_test_mail_redirect()) !== '') return 'Every e-mail goes only to ' . $r . '.';
    return !empty($GLOBALS['APP_TEST_MAIL_TO']) ? 'E-mail goes only to the testers\' own addresses.' : 'No e-mail is sent from here.';
}

function ops_mail($to, $subject, $body, $cc = '', $kind = '', $attachments = []) {
    $ok = 0; $err = '';
    $testCopy = $to && app_is_test_copy();
    if ($testCopy && ($redir = app_test_mail_redirect()) !== '') {
        // Delivered to the tester's inbox instead, saying who it was meant for.
        $subject = '[TEST COPY → ' . $to . '] ' . $subject;
        $to = $redir; $cc = '';
        $testCopy = false;
    }
    if ($testCopy && !app_test_mail_allowed($to, $cc)) {
        //  Counted for this page, so its "e-mail sent" message can say it was not (flash()).
        $GLOBALS['APP_MAIL_HELD'] = (int)($GLOBALS['APP_MAIL_HELD'] ?? 0) + 1;
        if (session_status() === PHP_SESSION_ACTIVE) $_SESSION['APP_MAIL_HELD'] = 1;
        $err = 'not sent: this is a test copy (config.local.php test_copy)'
             . (!empty($GLOBALS['APP_TEST_MAIL_TO']) ? ' and the address is not on its test_mail_to list' : '');
    } elseif ($to) {
        if ($testCopy) $subject = '[TEST COPY] ' . $subject;   // a tester's own inbox, marked as such
        $smtp = smtp_config($kind);
        if ($smtp) {
            try { smtp_send($smtp, $to, $subject, $body, $cc, $attachments); $ok = 1; }
            catch (Throwable $e) { $err = 'SMTP: ' . $e->getMessage(); }
        } elseif (getenv('OPS_MAIL_ENABLED')) {
            $from = getenv('OPS_MAIL_FROM') ?: 'no-reply@mghaiapps.com';
            $headers = 'From: ' . app_name() . " <$from>\r\n" . ($cc ? "Cc: $cc\r\n" : '') . "Content-Type: text/plain; charset=UTF-8\r\n";
            try { $ok = @mail($to, $subject, $body, $headers) ? 1 : 0; if (!$ok) $err = 'mail() returned false'; }
            catch (Throwable $e) { $err = $e->getMessage(); }
        } else {
            $err = 'mail disabled (configure Office 365 SMTP in Settings, or set OPS_MAIL_ENABLED=1)';
        }
    } else { $err = 'no recipient'; }
    // Tests read what would have been sent here (the same pattern as Razorpay's
    // __rzp_transport); nothing in the application sets it.
    if (!empty($GLOBALS['__mail_capture']) && is_callable($GLOBALS['__mail_capture'])) ($GLOBALS['__mail_capture'])($to, $subject, $body, $kind, $attachments);
    // Sign-up codes, temporary passwords and reset links are never kept in the
    // log: anybody with the database, or a backup of it, could use them.
    $logBody = (function_exists('platform_mail_sender') && defined('PLATFORM_ACCOUNT_KINDS') && in_array($kind, PLATFORM_ACCOUNT_KINDS, true))
        ? '[not kept — this e-mail carried sign-in details]' : $body;
    db()->prepare("INSERT INTO email_log (to_addr,cc_addr,subject,body,kind,sent_ok,error,created_at) VALUES (?,?,?,?,?,?,?,?)")
        ->execute([$to, $cc, $subject, $logBody, $kind, $ok, $err, date('c')]);
    //  Read by screens that report the outcome in words (mail_outcome_text()).
    $GLOBALS['APP_MAIL_LAST'] = ['ok' => $ok, 'error' => $err, 'to' => $to];
    return $ok;
}
//  Owner, 2 Dec 2026 (AL-07 "e-mail not received"): the allocation said "Assignment
//  email sent" before anything was sent, and whatever happened after. A screen now
//  says what really happened, in words, and where to look.
function mail_outcome_text($what, $meantFor) {
    $m = $GLOBALS['APP_MAIL_LAST'] ?? null;
    if (trim((string) $meantFor) === '') return $what . ' not sent — this person has no e-mail address on their record.';
    if (!$m) return '';
    if (!empty($m['ok'])) return $what . ' sent to ' . (function_exists('app_test_mail_lands') ? app_test_mail_lands($meantFor) : $meantFor) . '.';
    $err = (string) ($m['error'] ?? '');
    // V76 — on the client demo site the plain truth is that no e-mail ever leaves it.
    if (strpos($err, 'test copy') !== false && function_exists('app_is_demo_copy') && app_is_demo_copy())
        return $what . ' not sent — this is the demo site, so no e-mail leaves it. On your own site it goes to ' . $meantFor . '.';
    if (strpos($err, 'test copy') !== false)
        $why = 'this is the test copy and no test inbox is set (main site → Platform setup → "Send every e-mail from this test copy to")';
    elseif (strpos($err, 'mail disabled') === 0)
        $why = 'no mail server is set up yet (Office 365 mail settings)';
    elseif (strpos($err, 'SMTP: ') === 0)
        $why = 'the mail server refused it: ' . substr($err, 6);
    else $why = $err !== '' ? $err : 'unknown reason';
    return $what . ' NOT sent — ' . $why . '. Admin → Settings → Notification log lists every e-mail.';
}
function coordinator_emails() {
    $rows = ops_all("SELECT email FROM users WHERE role IN ('COORDINATOR','ADMIN') AND email <> '' AND is_active=1");
    return implode(',', array_filter(array_column($rows, 'email')));
}
// Coordinator-level users posted to a given office — the people a call can be
// forwarded to BY NAME. An office routinely has several coordinators, so a call
// handed to "the office" lands in a shared inbox and, as the user put it, "went
// to one coordinator which even I am unable to find." Naming the owner is what
// makes a raised call findable. Ordered so the plain "coordinator" designations
// come first, then assistant managers, then everyone else who can coordinate.
function office_coordinators($officeId) {
    $officeId = (int)$officeId;
    if (!$officeId) return [];
    $roles = array_values(array_unique(array_merge(MGMT_ROLES, ['ASST_MANAGER', 'COORDINATOR'])));
    $ph = implode(',', array_fill(0, count($roles), '?'));
    try {
        return ops_all(
            "SELECT id, first_name, last_name, username, email, role, home_office_id
             FROM users
             WHERE is_active=1 AND home_office_id=? AND role IN ($ph)
             ORDER BY CASE role WHEN 'COORDINATOR' THEN 0 WHEN 'ASST_MANAGER' THEN 1 ELSE 2 END,
                      first_name, last_name, username",
            array_merge([$officeId], $roles)
        ) ?: [];
    } catch (Throwable $e) { return []; }
}
// A short, human label for a users-table row (first/last, else username).
function user_row_name($u) {
    $n = trim(((string)($u['first_name'] ?? '')) . ' ' . ((string)($u['last_name'] ?? '')));
    return $n !== '' ? $n : (string)($u['username'] ?? ('#' . (int)($u['id'] ?? 0)));
}
// The coordinator a call has been forwarded to, as a display name (or '').
function call_coordinator_name($call) {
    $cid = (int)($call['coordinator_id'] ?? 0);
    if (!$cid) return '';
    try {
        $u = ops_one("SELECT id, first_name, last_name, username FROM users WHERE id=?", [$cid]);
        return $u ? user_row_name($u) : '';
    } catch (Throwable $e) { return ''; }
}
function job_email_context($jobId) {
    return ops_one("SELECT j.*, c.call_code, c.region, c.sbu csbu, bp.legal_name client_name, bp.display_name client_disp,
        v.legal_name vendor_name, i.name inspector_name, i.email inspector_email, bn.boss_number, o.name office_name
        FROM jobs j
        LEFT JOIN calls c ON c.id=j.call_id
        LEFT JOIN business_partners bp ON bp.id=c.client_id
        LEFT JOIN business_partners v ON v.id=c.vendor_id
        LEFT JOIN inspectors i ON i.id=j.inspector_id
        LEFT JOIN boss_numbers bn ON bn.id=j.boss_id
        LEFT JOIN offices o ON o.id=j.executing_office_id
        WHERE j.id=?", [$jobId]);
}
function send_assignment_email($jobId) {
    $j = job_email_context($jobId);
    if (!$j || !$j['inspector_id']) return;
    $client = $j['client_disp'] ?: $j['client_name'];
    // pull client & vendor primary contact + address for a complete brief
    $call = ops_one("SELECT * FROM calls WHERE id=?", [$j['call_id']]);
    $cc = $call ? partner_primary_contact($call['client_id']) : null;
    $vc = $call ? partner_primary_contact($call['vendor_id']) : null;
    $va = $call ? partner_primary_address($call['vendor_id']) : null;
    $notes = $call['notes'] ?? '';
    $product = $call ? (function_exists('pitem_call_label') ? pitem_call_label($call) : ((lk_options_or('product', PRODUCT_CATS)[$call['product_category']] ?? '') ?: ($call['product_other'] ?? ''))) : '';
    $b  = "Dear {$j['inspector_name']},\n\nYou have been assigned the following inspection. Full details below.\n\n";
    $b .= "JOB: {$j['job_code']}   (Call {$j['call_code']})\n";
    $b .= "Type: " . (INSPECTION_TYPES[$call['inspection_type'] ?? ''] ?? '') . "\n";
    $b .= "Scheduled: {$j['scheduled_date']}   Inspection: {$j['inspection_start_date']} to {$j['inspection_end_date']}\n";
    $b .= "Client required date: " . ($call['inspection_required_date'] ?? '') . "\n";
    $b .= "Reporting: " . (REPORT_FREQ[$j['reporting_frequency']] ?? '') . "   " . T('boss') . ": {$j['boss_number']}\n\n";
    $b .= "-- CLIENT --\n{$client}\n";
    if ($cc) $b .= "Contact: {$cc['name']} " . ($cc['designation'] ? "({$cc['designation']})" : '') . "  M: " . ($cc['mobile'] ?: $cc['phone']) . "  E: {$cc['email']}\n";
    $b .= "\n-- VENDOR / SITE --\n{$j['vendor_name']}\n";
    if ($va) $b .= "Address: " . (function_exists('addr_text') ? addr_text($va) : trim(($va['line1'] ?? '') . ' ' . ($va['town_village'] ?? '') . ' ' . ($va['district'] ?? '') . ' ' . ($va['city'] ?? '') . ' ' . ($va['state'] ?? '') . ' ' . ($va['pincode'] ?? ''))) . "\n";
    if ($vc) $b .= "Contact: {$vc['name']} " . ($vc['designation'] ? "({$vc['designation']})" : '') . "  M: " . ($vc['mobile'] ?: $vc['phone']) . "  E: {$vc['email']}\n";
    if ($product) $b .= "\nProduct: {$product}\n";
    if ($notes) $b .= "\nNotes: {$notes}\n";
    $b .= "\nReport folder: {$j['folder_link']}\n\nRegards,\n" . app_name() . " Coordination";
    unset($GLOBALS['APP_MAIL_LAST']);
    if (trim((string) ($j['inspector_email'] ?? '')) !== '')
        ops_mail($j['inspector_email'], "Job Assignment: {$j['job_code']} — {$client}", $b, coordinator_emails(), 'assignment');
    $said = mail_outcome_text('Assignment e-mail', (string) ($j['inspector_email'] ?? ''));
    //  Owner, 8 Dec 2026 (N-63): a call from a client's portal request — the client is told too.
    if (function_exists('preq_tell_client_scheduled')) { try { $told = preq_tell_client_scheduled((int)$jobId); if ($told !== '') $said .= ' The ' . Tl('client') . ' was told the schedule (' . $told . ').'; } catch (Throwable $e) {} }
    return $said;
}
// §WO-4 — when several engineers cover different days of one job, e-mail each of
// them only THEIR dates, so nobody is told to travel on a day that is not theirs.
// $onlyInspectorIds limits the mail to those just (re)assigned; null mails all.
function send_per_date_assignment_emails($jobId, $onlyInspectorIds = null) {
    $jobId = (int)$jobId;
    $j = job_email_context($jobId);
    if (!$j) return 0;
    $client = $j['client_disp'] ?: $j['client_name'];
    $rows = ops_all("SELECT v.inspector_id, v.visit_date, i.name, i.email
                     FROM job_visits v LEFT JOIN inspectors i ON i.id=v.inspector_id
                     WHERE v.job_id=? AND v.inspector_id IS NOT NULL AND COALESCE(v.status,'')<>'DONE'
                     ORDER BY v.inspector_id, v.visit_date", [$jobId]);
    $byInsp = [];
    foreach ($rows as $r) {
        $iid = (int)$r['inspector_id'];
        if ($onlyInspectorIds !== null && !in_array($iid, $onlyInspectorIds, true)) continue;
        if (!isset($byInsp[$iid])) $byInsp[$iid] = ['name' => $r['name'], 'email' => $r['email'], 'dates' => []];
        $byInsp[$iid]['dates'][] = substr((string)$r['visit_date'], 0, 10);
    }
    $sent = 0;
    foreach ($byInsp as $iid => $info) {
        if (trim((string)($info['email'] ?? '')) === '') continue;
        $dl = implode(', ', array_map(fn($d) => fdate($d), $info['dates']));
        $b  = "Dear {$info['name']},\n\nYou are assigned to this inspection on the following date(s):\n\n";
        $b .= "JOB: {$j['job_code']}" . ($j['call_code'] ? "   (Call {$j['call_code']})" : '') . "\n";
        $b .= "Client: {$client}\nSite / vendor: " . ($j['vendor_name'] ?: '—') . "\n";
        $b .= "Your date(s): {$dl}\n";
        if (!empty($j['folder_link'])) $b .= "Report folder: {$j['folder_link']}\n";
        $b .= "\nRegards,\n" . app_name() . " Coordination";
        ops_mail($info['email'], "Your inspection date(s): {$j['job_code']} — {$client}", $b, coordinator_emails(), 'assignment_dates');
        $sent++;
    }
    return $sent;
}
function partner_primary_contact($pid) {
    return $pid ? ops_one("SELECT * FROM partner_contacts WHERE partner_id=? ORDER BY is_primary DESC, id LIMIT 1", [$pid]) : null;
}
function partner_primary_address($pid) {
    return $pid ? ops_one("SELECT * FROM partner_addresses WHERE partner_id=? ORDER BY is_primary DESC, id LIMIT 1", [$pid]) : null;
}
function send_closure_email($jobId) {
    $j = job_email_context($jobId);
    if (!$j) return;
    $client = $j['client_disp'] ?: $j['client_name'];
    $exp = job_expenses_total($jobId);
    $body = "Inspection job closed.\n\nJob: {$j['job_code']}\nClient: {$client}\nInspector: {$j['inspector_name']}\n"
        . "Inspection end: {$j['inspection_end_date']}\nReport uploaded: {$j['report_upload_date']}\n"
        . "TAT: {$j['tat_days']} day(s)\nExpenses: " . fmoney($exp) . "\nReport folder: {$j['folder_link']}\n\n"
        . "Regards,\n" . app_name();
    $to = coordinator_emails() ?: ($j['inspector_email'] ?? '');
    ops_mail($to, "Job Closed: {$j['job_code']} — {$client} (TAT {$j['tat_days']}d)", $body, '', 'closure');
}

// ---- Reminders (called by cron.php) ----------------------------------------
function ops_run_reminders($today = null) {
    $today = $today ?: date('Y-m-d');
    $sent = 0;
    $open = ops_all("SELECT * FROM jobs WHERE closed_flag=0 AND inspector_id IS NOT NULL");
    //  TPIA Phase 1 item 10 (owner, 25 Nov 2026): a reminder follows a MISSING
    //  report — an inspection day without its own report, or a fixed period whose
    //  report is not in — never the calendar days since the last upload (which a
    //  report filed through the reports module never set, so it nagged forever).
    //  The same reading as the "Reports to write" figure. A "No report" job is
    //  never reminded about a report; only the existing "close this job" reminder
    //  after its end date applies to it.
    $ev = function_exists('report_evidence_batch') ? report_evidence_batch(array_column($open, 'id')) : [];
    foreach ($open as $j) {
        $due = false; $why = '';
        $end = $j['inspection_end_date'] ?: $j['scheduled_date'];
        $since = null;
        if (function_exists('ops_report_obligations')) {
            $ob = ops_report_obligations($j, $today, $ev[(int)$j['id']] ?? ['reports' => [], 'visits' => []]);
            if ($ob['missing'] > 0) {
                $due = true;
                $since = days_between($ob['oldest_missing'], $today);
                $why = ($ob['kind'] === 'DAY' ? 'day report for ' . fdate($ob['oldest_missing'])
                        : ($ob['kind'] === 'PERIOD' ? strtolower(REPORT_FREQ[$ob['freq']] ?? 'periodic') . ' report due ' . fdate($ob['oldest_missing']) : 'report'))
                     . ($ob['missing'] > 1 ? ' (+' . ($ob['missing'] - 1) . ' more missing)' : '');
            }
        }
        // Overdue closure: past inspection end and still open
        $pastEnd = $end && days_between($end, $today) !== null && days_between($end, $today) > 0;
        if ($pastEnd) { $due = true; $why = $why ?: 'overdue closure'; }
        // one reminder per job per day
        if ($due && $j['last_reminder'] !== $today) {
            $ctx = job_email_context($j['id']);
            $client = $ctx['client_disp'] ?: $ctx['client_name'];
            $body = "Reminder ({$why}) for job {$ctx['job_code']} — {$client}.\n"
                . "Inspection dates: {$ctx['inspection_start_date']} to {$ctx['inspection_end_date']}.\n"
                . "Please upload the report / close the job.\n\n" . app_name();
            ops_mail($ctx['inspector_email'] ?? '', "Reminder: {$ctx['job_code']} ({$why})", $body, coordinator_emails(), 'reminder');
            db()->prepare("UPDATE jobs SET last_reminder=? WHERE id=?")->execute([$today, $j['id']]);
            $sent++;
        }
        // Escalation: a report/closure overdue by >= threshold days and still open is
        // escalated to the inspector's reporting manager. Throttled to once a week.
        $overdueDays = $pastEnd ? days_between($end, $today) : ($due && $since !== null ? $since : 0);
        $threshold = (int)(setting_get('report_escalate_days', '') ?: 3);
        if ($due && $overdueDays >= $threshold && function_exists('inspector_manager_email')) {
            $lastEsc = $j['last_escalation'] ?? '';
            $escOk = $lastEsc === '' || (days_between($lastEsc, $today) !== null && days_between($lastEsc, $today) >= 7);
            if ($escOk) {
                $mgrEmail = inspector_manager_email($j['inspector_id']);
                if ($mgrEmail) {
                    $ctx = $ctx ?? job_email_context($j['id']);
                    $client = $ctx['client_disp'] ?: $ctx['client_name'];
                    $eb = "ESCALATION — report overdue by {$overdueDays} day(s).\n\nJob: {$ctx['job_code']}\nClient: {$client}\n"
                        . "Inspector: {$ctx['inspector_name']}\nInspection ended: {$ctx['inspection_end_date']}\n{$why}.\n\n"
                        . "The report is still not uploaded. Please follow up with the " . Tl('engineer') . ".\n\n" . app_name();
                    ops_mail($mgrEmail, "OVERDUE report: {$ctx['job_code']} — {$client} ({$overdueDays}d)", $eb, manager_emails(), 'escalation');
                    db()->prepare("UPDATE jobs SET last_escalation=? WHERE id=?")->execute([$today, $j['id']]);
                    $sent++;
                }
            }
        }
    }
    $sent += ops_run_cert_reminders($today);
    $sent += ops_run_po_alerts($today);
    // Housekeeping that has to happen on a clock rather than when somebody
    // opens a screen. Neither sends mail, so neither adds to $sent — they are
    // here because this is the only thing that runs every night.
    if (function_exists('auth_run_maintenance')) auth_run_maintenance($today);
    if (function_exists('iddoc_run_retention')) iddoc_run_retention($today);
    if (function_exists('cmp_run_reminders')) $sent += cmp_run_reminders($today);
    if (function_exists('capa_run_reminders')) $sent += capa_run_reminders($today);
    // Cross-office: e-mail the executing manager when a forwarded call sits
    // unallocated past its target. Idempotent — mailed once per call.
    if (function_exists('tosrm_xo_escalate_scan')) $sent += tosrm_xo_escalate_scan('ALL', $today);
    return $sent;
}

// Alert managers when a PO line item's quantity is ~85%+ consumed (before validity).
function ops_run_po_alerts($today = null) {
    $today = $today ?: date('Y-m-d');
    $sent = 0;
    foreach (ops_all("SELECT l.*, po.po_number, po.end_date, po.partner_id FROM po_line_items l JOIN partner_purchase_orders po ON po.id=l.purchase_order_id WHERE l.quantity > 0") as $l) {
        $ratio = (float)$l['consumed'] / (float)$l['quantity'];
        if ($ratio < 0.85) continue;
        if ($l['last_alert'] === $today) continue;
        $bp = ops_one("SELECT legal_name, display_name FROM business_partners WHERE id=?", [$l['partner_id']]);
        $client = $bp ? ($bp['display_name'] ?: $bp['legal_name']) : '';
        $bal = (float)$l['quantity'] - (float)$l['consumed'];
        $body = "PO quantity nearing completion.\n\nClient: {$client}\nPO: {$l['po_number']}\nLine: {$l['description']}\n"
            . "Consumed: {$l['consumed']} of {$l['quantity']} (balance {$bal}).\nPO valid till: {$l['end_date']}.\n\nPlease arrange a fresh PO / extension.\n\n" . app_name();
        ops_mail(manager_emails(), "PO nearing completion: {$l['po_number']} — {$client}", $body, '', 'po_alert');
        db()->prepare("UPDATE po_line_items SET last_alert=? WHERE id=?")->execute([$today, $l['id']]);
        $sent++;
    }
    return $sent;
}
// Emails of managers + branch managers (for PO alerts).
function manager_emails() {
    $rows = ops_all("SELECT email FROM users WHERE role IN ('BRANCH_MANAGER','OPERATION_MANAGER','ADMIN','MASTER_ADMIN','SBU_HEAD') AND email <> '' AND is_active=1");
    return implode(',', array_filter(array_column($rows, 'email'))) ?: coordinator_emails();
}

// E-mail the inspector + QA/QC nominee when a certificate is within 30 days of expiry.
function ops_run_cert_reminders($today = null) {
    $today = $today ?: date('Y-m-d');
    $qac = getenv('QAC_EMAIL') ?: coordinator_emails();
    $sent = 0;
    foreach (ops_all("SELECT c.*, i.name inspector_name, i.email inspector_email FROM inspector_certs c JOIN inspectors i ON i.id=c.inspector_id WHERE c.valid_to <> ''") as $c) {
        $days = days_between($today, $c['valid_to']);
        if ($days === null || $days > 30) continue;      // only within a month (or overdue)
        if ($c['last_reminder'] === $today) continue;      // once per day
        $when = $days < 0 ? "expired " . abs($days) . " day(s) ago" : "expires in $days day(s)";
        $body = "Certificate follow-up.\n\nInspector: {$c['inspector_name']}\nCertificate: {$c['name']} ({$c['number']})\n"
            . "Valid to: {$c['valid_to']} — {$when}.\n\nPlease renew and submit the hard copy so the QA/QC nominee can update the date in the system.\n\n" . app_name();
        ops_mail($c['inspector_email'] ?? '', "Certificate expiry: {$c['name']} — {$c['inspector_name']} ($when)", $body, $qac, 'cert');
        db()->prepare("UPDATE inspector_certs SET last_reminder=? WHERE id=?")->execute([$today, $c['id']]);
        $sent++;
    }
    return $sent;
}

// ---- Generic master engine (simple CRUD screens) ---------------------------
// Each master is a config array driving one list view + one form view.
function ops_masters() {
    return [
        'offices' => [
            'label' => 'Offices / branches', 'table' => 'offices', 'access' => 'admin', 'order' => 'is_ahmedabad DESC, name',
            // One table, one editor. The Organisation screen owns these: it is
            // the only one that also maintains the tree and the head of each
            // office, so a second form here would quietly write half a record.
            'goto' => '/hierarchy?tab=offices', 'goto_note' => 'in Organisation & people',
            // Same columns the Organisation screen writes — the two editors are
            // views on one table, so an office never has two versions of itself.
            'fields' => [
                ['code','Code','text',['req'=>1]],
                ['name','Office name','text',['req'=>1]],
                ['office_type','Type','select',['opts'=>OFFICE_TYPES]],
                ['parent_office_id','Sits under','ref',['ref'=>'offices','optfn'=>'offices_list','optlabel'=>'name']],
                ['region','Region / zone','text',[]],
                ['city','City','text',[]],
                ['address','Address','text',[]],
                ['phone','Phone','text',[]],
                ['coordinator_name','Coordinator name','text',[]],
                ['coordinator_email','Coordinator email','text',[]],
                ['manager_name','Manager name','text',[]],
                ['manager_email','Manager email','text',[]],
                ['is_ahmedabad','This is the Ahmedabad (managing) office','check',[]],
            ],
            'list' => ['code'=>'Code','name'=>'Office','office_type'=>'Type','parent_office_id'=>'Sits under','city'=>'City','manager_name'=>'Manager'],
            'list_labels' => ['office_type'=>OFFICE_TYPES],
            'ref_cols' => ['parent_office_id'=>['offices','name']],
        ],
        'back-office' => [
            'label' => 'Back-office staff', 'table' => 'back_office_staff', 'access' => 'admin', 'order' => 'name',
            // These are people, and people live in one register. Kept as a table
            // so nothing already typed here is lost, but the card sends you to
            // the People tab and anything still in here is offered for moving.
            'goto' => '/hierarchy?tab=people', 'goto_note' => 'people live in Organisation & people',
            'fields' => [
                ['name','Name','text',['req'=>1]],
                ['emp_code','Employee code','text',[]],
                // Live masters, not the frozen constants: a designation or
                // department added in Settings must appear here too. The const
                // stays as the fallback for a workspace with no lookups yet.
                ['designation','Designation','select',['opts'=>lk_options_or('designation', DESIGNATIONS)]],
                ['department','Department','select',['opts'=>lk_options_or('department', DEPARTMENTS)]],
                ['office_id','Office','ref',['ref'=>'offices','optfn'=>'offices_list','optlabel'=>'name']],
                ['email','Email','text',[]],
                ['mobile','Mobile','text',[]],
                ['ctc','Annual CTC (₹)','money',['salary'=>1]],
                ['allowances','Allowances (₹/yr)','money',['salary'=>1]],
                ['status','Status','select',['opts'=>['ACTIVE'=>'Active','INACTIVE'=>'Inactive']]],
            ],
            'list' => ['name'=>'Name','designation'=>'Designation','department'=>'Department','office_id'=>'Office','status'=>'Status'],
            'list_labels' => ['designation'=>lk_options_or('designation', DESIGNATIONS),'department'=>lk_options_or('department', DEPARTMENTS)],
            'ref_cols' => ['office_id'=>['offices','name']],
        ],
        // NOTE: not 'expense-heads' — that key is already taken by the voucher
        // expense columns (what an engineer claims on a job). These are the
        // office's own running costs. Two different lists, two different keys.
        'office-expense-heads' => [
            // The company's own list of what an office spends money on, and how
            // each one should be shared across its Business Units. Nothing here is fixed
            // in code: add a head, rename it, change how it spreads, retire it.
            // Salary is deliberately not one of these — it comes off the person's
            // record, and having it in both places would count the same rupee twice.
            'label' => 'Office expense heads', 'table' => 'office_expense_heads', 'access' => 'admin',
            'order' => 'is_active DESC, sort_order, label',
            'fields' => [
                ['code','Short code','text',['req'=>1]],
                ['label','Expense head','text',['req'=>1]],
                ['alloc_basis','How it spreads across ' . TP('sbu'),'select',['opts'=>ALLOC_BASES]],
                ['notes','Notes','text',[]],
                ['sort_order','Order on the entry screen','number',[]],
                ['is_active','In use','check',[]],
            ],
            'list' => ['code'=>'Code','label'=>'Expense head','alloc_basis'=>'Spreads by','sort_order'=>'Order','is_active'=>'In use'],
            'list_labels' => ['alloc_basis'=>ALLOC_BASES],
        ],
        'agencies' => [
            'label' => 'Recruitment / manpower agencies', 'table' => 'agencies', 'access' => 'admin', 'order' => 'name',
            'fields' => [
                ['name','Agency name','text',['req'=>1]],
                ['agency_type','Type','select',['opts'=>AGENCY_TYPES]],
                ['contact_person','Contact person','text',[]],
                ['email','Email','text',[]],
                ['mobile','Mobile','text',[]],
                ['gstin','GSTIN','text',[]],
                ['contract_number','Contract / agreement no.','text',[]],
                ['contract_start','Contract start','date',[]],
                ['contract_end','Contract end / renewal due','date',[]],
                ['one_time_fee','One-time placement fee (recruitment) ₹','money',[]],
                ['monthly_rate','Monthly charge (manpower) ₹','money',[]],
                ['guarantee_days','Free-replacement guarantee (days)','text',[]],
                //  Phase 6 · Batch 3 (Q19) — OPTIONAL. An agency row is a CONTRACT;
                //  a customer/vendor record is a LEGAL IDENTITY. Connecting the
                //  two lets reporting see that they are the same company. It is
                //  never inferred, never required, and two agency contracts may
                //  legitimately point at one company.
                ['party_id','Company record this contract is with (optional)','ref',
                    ['ref'=>'vendors','optfn'=>'vendors_list','optlabel'=>'partner']],
                ['notes','Notes','text',[]],
                ['active','Active','check',[]],
            ],
            'list' => ['name'=>'Agency','agency_type'=>'Type','contract_number'=>'Contract','contract_end'=>'Renewal due','active'=>'Active'],
            'list_labels' => ['agency_type'=>AGENCY_TYPES],
            'ref_cols' => ['party_id'=>['vendors','partner']],
        ],
        'inspectors' => [
            'label' => 'Inspectors', 'table' => 'inspectors', 'code' => null, 'access' => 'admin',
            'order' => 'name',
            'fields' => [
                ['name','Name','text',['req'=>1]],
                ['emp_code','Employee code','text',[]],
                ['sbu','Business Unit','select',['opts'=>OPS_SBUS]],
                ['skills','Skills','text',[]],
                ['email','Email','text',[]],
                ['mobile','Mobile','text',[]],
                ['salary_ctc','Annual CTC (₹)','money',['salary'=>1]],
                ['leave_balance','Leave balance (days)','number',[]],
                ['compoff_balance','Comp-off balance (days)','number',[]],
                //  GATE 5 — the option list is the workforce vocabulary itself, not
                //  a second copy of it. This is not cosmetic: a <select> whose
                //  options do not contain the row's CURRENT value renders with the
                //  first option pre-selected, so opening a joining-pending person
                //  to correct their phone number and pressing Save would have
                //  silently put them on the roster weeks early — an activation
                //  nobody chose and nobody would see.
                ['status','Status','select',['opts'=>wf_statuses()]],
            ],
            'list' => ['name'=>'Name','emp_code'=>'Emp code','sbu'=>'Business Unit','skills'=>'Skills','status'=>'Status'],
            'list_labels' => ['sbu'=>OPS_SBUS],
        ],
        'subcons' => [
            'label' => 'Sub-contractors', 'table' => 'subcons', 'access' => 'coordinator', 'order' => 'agency',
            'fields' => [
                ['agency','Agency','text',['req'=>1]],
                ['inspector_name',TH('engineer') . ' name','text',[]],
                ['skill','Skill','text',[]],
                ['experience_level','Experience','select',['opts'=>EXP_LEVELS]],
                ['regions','Regions covered','text',[]],
                ['email','Email','text',[]],
                ['mobile','Mobile','text',[]],
                ['compliance','Compliance / docs','text',[]],
                ['active','Active','check',[]],
            ],
            'list' => ['agency'=>'Agency','inspector_name'=>'Inspector','skill'=>'Skill','experience_level'=>'Experience','regions'=>'Regions'],
            'list_labels' => ['experience_level'=>EXP_LEVELS],
        ],
        'subcon-rates' => [
            'label' => 'Sub-con rate matrix', 'table' => 'subcon_rates', 'access' => 'coordinator', 'order' => 'agency',
            'fields' => [
                ['subcon_id','Sub-contractor','ref',['ref'=>'subcons','optfn'=>'subcons_list','optlabel'=>'agency_inspector']],
                ['agency','Agency (if not linked)','text',[]],
                ['skill','Skill','text',[]],
                ['experience_level','Experience','select',['opts'=>EXP_LEVELS]],
                ['region','Region','select',['opts'=>OPS_REGIONS]],
                ['rate_type','Rate type','select',['opts'=>RATE_TYPES]],
                ['rate','Rate (₹)','money',[]],
            ],
            'list' => ['agency'=>'Agency','skill'=>'Skill','experience_level'=>'Experience','region'=>'Region','rate_type'=>'Type','rate'=>'Rate'],
            'list_labels' => ['experience_level'=>EXP_LEVELS,'region'=>OPS_REGIONS,'rate_type'=>RATE_TYPES],
            'money_cols' => ['rate'],
        ],
        'boss' => [
            'label' => TP('boss'), 'table' => 'boss_numbers', 'access' => 'coordinator', 'order' => 'boss_number',
            'fields' => [
                ['client_id','Client','ref',['req'=>1,'ref'=>'clients','optfn'=>'clients_list','optlabel'=>'partner']],
                ['boss_number',T('boss'),'text',['req'=>1]],
                ['start_date','Start date','date',[]],
                ['end_date','End date','date',[]],
                ['status','Status','select',['opts'=>BOSS_STATUS]],
                ['comments','Comments','text',[]],
            ],
            'list' => ['boss_number'=>T('boss'),'client_id'=>'Client','start_date'=>'Start','end_date'=>'End','status'=>'Status'],
            'list_labels' => ['status'=>BOSS_STATUS],
            'ref_cols' => ['client_id'=>['clients','partner']],
        ],
        'expense-heads' => [
            'label' => 'Expense heads (voucher columns)', 'table' => 'expense_heads', 'access' => 'admin', 'order' => 'sort_order, id',
            'fields' => [
                ['code','Code','text',['req'=>1]],
                ['label','Heading (column title)','text',['req'=>1]],
                ['head_type','Kind','select',['opts'=>EXP_HEAD_TYPES]],
                // Expenses Phase 1 — "job days" or "not for a job" (switched on per band / person), and
                // for a per-day allowance: added by itself on every closed day, or when he ticks it.
                ['scope','For','select',['opts'=>EXP_SCOPES]],
                ['add_mode','Per day: how it is added','select',['opts'=>[''=>'— not a per-day type / when he ticks it —'] + EXP_ADDMODES]],
                ['default_rate','Default rate / amount (₹) — leave 0 and set amounts per band','money',[]],
                ['needs_receipt','Photo of the bill needed before submit','check',[]],
                ['sort_order','Column order','number',[]],
                ['active','Active','check',[]],
            ],
            'list' => ['code'=>'Code','label'=>'Heading','head_type'=>'Kind','scope'=>'For','add_mode'=>'Per day','needs_receipt'=>'Photo?','active'=>'On','sort_order'=>'Order'],
            'list_labels' => ['head_type'=>EXP_HEAD_TYPES,'scope'=>EXP_SCOPES,'add_mode'=>['AUTO'=>'by itself','TICK'=>'when ticked',''=>'']],
            'money_cols' => ['default_rate'],
        ],
        'travel-modes' => [
            'label' => 'Travel modes & per-km rates', 'table' => 'travel_modes', 'access' => 'admin', 'order' => 'id',
            'fields' => [
                ['code','Code','text',['req'=>1]],
                ['label','Mode','text',['req'=>1]],
                ['basis','Basis','select',['opts'=>TRAVEL_BASIS]],
                ['default_rate','Default rate (₹/km)','money',[]],
                ['active','Active','check',[]],
            ],
            'list' => ['code'=>'Code','label'=>'Mode','basis'=>'Basis','default_rate'=>'₹/km'],
            'list_labels' => ['basis'=>TRAVEL_BASIS],
            'money_cols' => ['default_rate'],
        ],
        'holidays' => [
            // A holiday belongs to a branch. Bombay does not shut for a Gujarat
            // holiday, and an end date worked out as though it did is wrong by a
            // day for half the company. Leave the office blank for a national one.
            'label' => 'Public holidays', 'table' => 'holidays', 'access' => 'admin', 'order' => 'hol_date',
            'fields' => [
                ['hol_date','Date','date',['req'=>1]],
                ['name','Holiday name','text',['req'=>1]],
                ['office_id',T('office') . ' — leave blank for every ' . Tl('office'),'ref',['ref'=>'offices','optfn'=>'offices_list','optlabel'=>'name']],
                ['region','Region','select',['opts'=>OPS_REGIONS]],
            ],
            'list' => ['hol_date'=>'Date','name'=>'Holiday','office_id'=>T('office'),'region'=>'Region'],
            'list_labels' => ['region'=>OPS_REGIONS],
            'ref_cols' => ['office_id'=>['offices','name']],
        ],
        'attendance' => [
            'label' => 'Attendance / non-billable', 'table' => 'attendance', 'access' => 'coordinator', 'order' => 'att_date DESC',
            'fields' => [
                ['att_date','Date','date',['req'=>1]],
                ['inspector_id','Inspector','ref',['req'=>1,'ref'=>'inspectors','optfn'=>'inspectors_list','optlabel'=>'name']],
                ['status','Status','select',['opts'=>ATT_STATUS]],
                ['remarks','Remarks','text',[]],
            ],
            'list' => ['att_date'=>'Date','inspector_id'=>'Inspector','status'=>'Status','remarks'=>'Remarks'],
            'list_labels' => ['status'=>ATT_STATUS],
            'ref_cols' => ['inspector_id'=>['inspectors','name']],
        ],
        'credit-recon' => [
            'label' => 'Credit reconciliation', 'table' => 'credit_recon', 'access' => 'admin', 'order' => 'month DESC',
            'fields' => [
                ['month','Month (YYYY-MM)','text',['req'=>1]],
                ['ibo_office_id','Contracting office','ref',['ref'=>'offices','optfn'=>'offices_list','optlabel'=>'name']],
                ['client_id','Client','ref',['ref'=>'clients','optfn'=>'clients_list','optlabel'=>'partner']],
                ['boss_number',T('boss'),'text',[]],
                ['direction','Direction','select',['opts'=>CREDIT_DIRECTIONS]],
                ['credit_actual','Actual credit (₹)','money',[]],
                ['notes','Notes','text',[]],
            ],
            'list' => ['month'=>'Month','client_id'=>'Client','boss_number'=>T('boss'),'direction'=>'Direction','credit_actual'=>'Actual'],
            'list_labels' => ['direction'=>CREDIT_DIRECTIONS],
            'ref_cols' => ['client_id'=>['clients','partner'],'ibo_office_id'=>['offices','name']],
            'money_cols' => ['credit_actual'],
        ],
    ];
}
function master_access_ok($access) {
    if ($access === 'admin') return is_admin_level();
    if ($access === 'coordinator') return is_coordinator_level();
    if ($access === 'master') return is_master();
    return true;
}
function ref_label($col, $val, $cfg) {
    if ($val === null || $val === '') return '—';
    $rc = $cfg['ref_cols'][$col] ?? null;
    if (!$rc) return $val;
    [$kind] = $rc;
    if ($kind === 'clients' || $kind === 'vendors') {
        $r = ops_one("SELECT legal_name, display_name FROM business_partners WHERE id=?", [$val]);
        return $r ? pname($r) : $val;
    }
    if ($kind === 'inspectors') return ops_val("SELECT name FROM inspectors WHERE id=?", [$val]) ?: $val;
    if ($kind === 'offices') return ops_val("SELECT name FROM offices WHERE id=?", [$val]) ?: $val;
    if ($kind === 'subcons') return ops_val("SELECT agency FROM subcons WHERE id=?", [$val]) ?: $val;
    return $val;
}
function option_rows($fieldMeta) {
    $fn = $fieldMeta['optfn'] ?? null;
    if (!$fn || !function_exists($fn)) return [];
    $rows = $fn();
    $label = $fieldMeta['optlabel'] ?? '';
    $out = [];
    foreach ($rows as $r) {
        if ($label === 'partner') $txt = pname($r);
        elseif ($label === 'agency_inspector') $txt = trim(($r['agency'] ?? '') . (($r['inspector_name'] ?? '') ? ' — ' . $r['inspector_name'] : ''));
        elseif ($label === 'name') $txt = $r['name'] . (($r['emp_code'] ?? '') ? " ({$r['emp_code']})" : '');
        else $txt = $r[$label] ?? reset($r);
        $out[] = ['id' => $r['id'], 'text' => $txt];
    }
    return $out;
}

// ============================================================================
//  Dispatcher — returns true if it handled the route
// ============================================================================
// Per-module view-access gate. Maps a route to its module and blocks it if the
// user lacks mod.<module>.view. Inspector-owned paths (my-jobs, vouchers) and
// utility routes are intentionally NOT mapped, so they stay reachable.
// Does the job identified here belong to the signed-in inspector? An assigned
// engineer owns their own job and must be able to open it, upload its documents
// and bills, and close it — even though they do not hold the jobs module. Main
// inspector or any per-day visit counts.
//  Owner, 29 Nov 2026 ("go ahead" on the recommended branch check, Findings 27):
//  the actions on a deputation check the same office / branch scope that opening
//  its page already checks (scope_allows on the executing office and business
//  unit). Before, closing, recording an invoice or payment, report sign-off,
//  deleting an expense line and QAP upload/delete checked only the role, so a
//  direct link could act on another branch's deputation. Who may do each action
//  is unchanged (docs/02); only the branch is now checked as well.
function job_scope_require($job, $what = '') {
    if (!$job || (function_exists('is_master') && is_master())) return;
    if (!function_exists('scope_allows')) return;
    $ok = scope_allows($job['executing_office_id'] ?? null, $job['sbu'] ?? null);
    //  On a cross-office deputation the office holding the order (which invoices
    //  it) is in scope as well as the office doing the work.
    if (!$ok && !empty($job['call_id'])) {
        $hold = ops_one("SELECT contracting_office_id, ibo_office_id FROM calls WHERE id=?", [(int)$job['call_id']]) ?: [];
        $hOff = ($hold['contracting_office_id'] ?? null) ?: ($hold['ibo_office_id'] ?? null);
        if ($hOff) $ok = scope_allows($hOff, $job['sbu'] ?? null);
    }
    ops_require($ok,
        'This ' . Tl('job') . ' is outside your office / branch scope' . ($what !== '' ? ' — you cannot ' . $what . ' it.' : '.'));
}
function job_owned_by_me($jobId) {
    $jobId = (int)$jobId;
    if (!$jobId || !function_exists('my_inspector_id')) return false;
    $mine = (int)my_inspector_id();
    if (!$mine) return false;
    try {
        if ((int)ops_val("SELECT inspector_id FROM jobs WHERE id=?", [$jobId]) === $mine) return true;
        return (int)ops_val("SELECT COUNT(*) FROM job_visits WHERE job_id=? AND inspector_id=?", [$jobId, $mine]) > 0;
    } catch (Throwable $e) { return false; }
}
// A PAID MODULE'S ROUTE FAMILY, for routes the map does not name individually.
//
// ops_module_gate() resolved an unmapped route to null and then checked nothing
// at all, so a paid-module route that nobody remembered to add to the map was
// reachable by anyone who knew the URL. A measurement of the live dispatcher
// found 30 such routes across Recruitment, Sales and Operations — candidate
// documents, offers and letters, CRM templates, quote approval rules.
//
// Every prefix below is verified against routes the map ALREADY carries, so
// this extends the existing mapping rather than inventing one:
//   'candidate-cv' => 'hiring' is mapped, so 'candidate-offer' is hiring too.
//
// Deliberately NOT a general heuristic. A guessed prefix that is wrong denies a
// working screen, so only families whose ownership is unambiguous are listed.
// Routes outside these families keep their existing behaviour — see
// docs/phase1/M5-KNOWN-LIMITATIONS.md.
//  R-20 — which VERB a route performs. Absent means 'view', which is what the
//  module gate has always asked, so a route not listed here behaves exactly as
//  before. Each entry is transcribed from the guard that authorises the action
//  today; the equivalence is asserted per role in
//  tests/test_permission_verb_enforcement.php, which fails if anybody who can
//  act today would be locked out.
//
//  Deliberately NOT listed, and why: opportunity-delete and bill-delete share a
//  module and a verb with a route whose authority differs (lead-delete needs the
//  edit tick, expense-delete admits Finance), and one right cannot mean two
//  things. Those stay with their handlers. ncr-reopen is left out too: its guard
//  reaches across modules (mod.capa.edit also grants it), which no per-module
//  verb can express.
function perm_route_verb($route) {
    static $v = [
        'inquiry-delete'     => 'delete',
        'lead-delete'        => 'delete',
        //  'call-delete' — owner, 6 Dec 2026: nobody deletes a call; the route refuses everyone.
        'document-delete'    => 'delete',
        'endorsement-delete' => 'delete',
        'audit-close'        => 'archive',
        'capa-close'         => 'archive',
        'job-close'          => 'archive',
    ];
    return $v[$route] ?? 'view';
}

function ops_module_family($route) {
    static $fam = [
        // Recruitment (hr)
        'candidate' => 'hiring', 'candidates' => 'hiring', 'requisition' => 'hiring',
        'requisitions' => 'hiring', 'recruit' => 'hiring', 'recruitment' => 'hiring',
        'positions' => 'hiring', 'careers' => 'hiring', 'jd' => 'hiring',
        'hiring' => 'hiring',
        // Sales & CRM
        'lead' => 'leads', 'leads' => 'leads', 'opportunity' => 'leads', 'pipeline' => 'leads',
        'pipelines' => 'leads', 'quote' => 'quotes', 'quotes' => 'quotes', 'crm' => 'crm_reports',
        // Money
        'invoice' => 'invoicing', 'invoices' => 'invoicing', 'receipt' => 'invoicing',
        'receipts' => 'invoicing', 'tally' => 'invoicing', 'credit' => 'invoicing',
        // Operations
        'voucher' => 'vouchers', 'vouchers' => 'vouchers',
    ];
    $base = (string) $route;
    $parts = explode('-', $base);
    // Longest first, so 'credit-note-new' prefers a two-word rule if one exists.
    for ($n = min(2, count($parts)); $n >= 1; $n--) {
        $p = implode('-', array_slice($parts, 0, $n));
        if (isset($fam[$p])) return $fam[$p];
    }
    return null;
}

// ============================================================================
//  WHICH MODULE A ROUTE BELONGS TO                                      (R-24)
// ============================================================================
//  Lifted out of ops_module_gate() so it has exactly one home. The gate asks it
//  to decide PERMISSION; lib/nav.php asks it to decide WHERE A SCREEN SITS.
//  Those were separate concerns answered by separate (and in navigation's case,
//  absent) knowledge — which is how the application ended up with 80 hand-typed
//  breadcrumb parents and no map. One source, two readers.
//
//  Unmapped routes fall through to ops_module_family()'s prefix match, which the
//  comment below the gate calls "where the route nobody added to the map hole
//  closes" — so adding a screen never silently loses its place.
function ops_route_module_map() {
    static $map = [
        'calls'=>'calls','call'=>'calls','call-new'=>'calls','call-edit'=>'calls','call-delete'=>'calls','call-cancel'=>'calls','call-hold'=>'calls','call-resume'=>'calls',
        'jobs'=>'jobs','job'=>'jobs','job-new'=>'jobs','job-edit'=>'jobs','job-close'=>'jobs','job-unlock'=>'jobs','job-reopen'=>'jobs','job-invoice'=>'invoicing','job-bill'=>'invoicing','job-advance'=>'jobs','job-reassign'=>'jobs','dep-change'=>'jobs','dep-change-preview'=>'jobs','credit-adjust'=>'invoicing','visit'=>'jobs','job-visit-close'=>'jobs','job-visit-no-inspection'=>'jobs','job-qap-upload'=>'jobs','job-qap'=>'jobs','job-qap-del'=>'jobs','job-forward-report'=>'jobs','report-approve'=>'jobs','expense-delete'=>'jobs',
        'bill-add'=>'jobs','bill-delete'=>'jobs','bill-file'=>'jobs',
        'invoicing'=>'invoicing',
        'tally'=>'invoicing','tally-export'=>'invoicing','tally-settings'=>'invoicing','tally-undo'=>'invoicing',
        'receivables'=>'invoicing',
        'invoices'=>'invoicing','invoice'=>'invoicing','invoice-new'=>'invoicing','invoice-line-add'=>'invoicing',
        'invoice-line-delete'=>'invoicing','invoice-issue'=>'invoicing','invoice-cancel'=>'invoicing',
        'invoice-set-branch'=>'invoicing','invoice-bill-to'=>'invoicing',
        'to-bill'=>'invoicing','receipts'=>'invoicing','receipt'=>'invoicing','receipt-new'=>'invoicing',
        'receipt-allocate'=>'invoicing','receipt-unallocate'=>'invoicing','credit-note-new'=>'invoicing',
        'invoice-pay'=>'invoicing',
        'ledger'=>'invoicing',
        'customer'=>'clients','customer-parent'=>'clients',
        // 'trace' and 'flow-gaps' are deliberately ungated: they show only records
        // the person's own scope already returns, and refusing them by module
        // would hide the very handovers this is meant to expose.
        // 'advisor' likewise: it spans selling, doing and billing, and each of its
        // checks already asks adv_on() whether that module is licensed and visible
        // to this person. One module gate here would either hide the whole screen
        // from someone who owns half of it, or show them findings they cannot act on.
        'profitability'=>'profitability','boss-renew'=>'profitability',
        'candidates'=>'hiring','candidate'=>'hiring','candidate-new'=>'hiring','candidate-edit'=>'hiring','candidate-stage'=>'hiring','candidate-joined'=>'hiring','candidate-cv'=>'hiring','candidate-client'=>'hiring','candidate-credential'=>'hiring','candidate-erase'=>'hiring','candidate-commercial'=>'hiring','candidate-link-person'=>'hiring','candidate-link-pro'=>'hiring','candidate-unlink-pro'=>'hiring',
        'hiring-requests'=>'hiring','hiring-request'=>'hiring',
        'approval-delegations'=>'hiring',   // M2 — approval delegation config rides with recruitment
        'requisitions'=>'hiring','requisition'=>'hiring','requisition-new'=>'hiring','requisition-edit'=>'hiring','requisition-allocations'=>'hiring','recruitment'=>'hiring','recruitment-cc'=>'hiring','candidate-pool'=>'hiring','req-ai-extract'=>'hiring','recruit-config'=>'hiring','client-contacts'=>'hiring','recruit-export'=>'hiring','careers-admin'=>'hiring','jd-generate'=>'hiring','cert-add'=>'hiring','positions-import'=>'hiring',
        'leads'=>'leads','lead'=>'leads','lead-new'=>'leads','lead-edit'=>'leads','lead-move'=>'leads','lead-convert'=>'leads','leads-bulk'=>'leads','lead-delete'=>'leads','lead-contact'=>'leads','lead-files'=>'leads','lead-file'=>'leads','lead-file-delete'=>'leads',
        'opportunities'=>'leads','opportunity'=>'leads','opportunity-new'=>'leads','opportunity-edit'=>'leads','opportunity-delete'=>'leads',
        'opportunity-move'=>'leads','opportunity-reopen'=>'leads','lead-reopen'=>'leads','opportunity-quote'=>'leads','opportunity-from-lead'=>'leads',
        'opportunity-raise-order'=>'leads','opportunity-send-to-accounts'=>'leads','opportunity-contract'=>'quotes','contracts-to-register'=>'quotes','opportunity-add-customer'=>'leads','opportunity-generate-quote'=>'leads',
        'pipelines'=>'leads','pipeline'=>'leads','pipeline-new'=>'leads','pipeline-save'=>'leads',
        'pipeline-stage-add'=>'leads','pipeline-stage-delete'=>'leads','pipeline-default'=>'leads',
        'industry'=>'settings','industry-apply'=>'settings',
        'crm-dashboard'=>'crm_reports',
        // The approval queue and its rules ride with the pipeline they guard.
        'approval-act'=>'leads',
        //  R-27 — 'approvals' is deliberately NOT mapped to a module any more.
        //  It was 'leads', which was right while the screen showed stage gates
        //  alone (they are deals). It is now the ONE inbox for everything
        //  waiting on a person, and its audience spans modules: a recruitment
        //  approver may hold no leads access at all, and a single module gate
        //  cannot express "either of two queues".
        //
        //  It is therefore guarded by its HANDLER instead — ops_approvals()
        //  requires approvals_hub_can_view(), and each section decides its own
        //  visibility, so nobody sees a queue they could not see before. The
        //  POST that decides a deal keeps its own guard (gate_act() asks
        //  gate_can_act()), and stays mapped above.
        // The Ads Pro link rides with leads: it exists to produce them.
        // 'licence' and 'sso' are deliberately ungated by module. The licence
        // screen in particular is what somebody reaches when the licence has
        // lapsed and the modules have gone — gating it behind one of them would
        // be a lock with the key inside.
        // 'sso' is deliberately ungated by module: it is an identity screen, and an
        // administrator on a Sales-only licence still has to see who signed in.
        'adspro'=>'leads','adspro-save'=>'leads','adspro-test'=>'leads',
        'adspro-import'=>'leads','adspro-spend'=>'leads','ads-roi'=>'leads',
        'adspro-sync'=>'leads','adspro-backfill'=>'leads',
        'stage-gates'=>'leads','stage-gate-save'=>'leads','stage-gate-delete'=>'leads',
        'inquiries'=>'inquiries','inquiry'=>'inquiries','inquiry-new'=>'inquiries','inquiry-edit'=>'inquiries','inquiry-delete'=>'inquiries','inquiry-drop'=>'inquiries','inquiry-reopen'=>'inquiries',
        'quotes'=>'quotes','quote'=>'quotes','quote-new'=>'quotes','quote-edit'=>'quotes','quote-revise'=>'quotes','quote-copy'=>'quotes','quote-status'=>'quotes','quote-doc'=>'quotes','quote-pdf'=>'quotes','quote-approve'=>'quotes','quote-unapprove'=>'quotes','quote-withdraw'=>'quotes','quote-approval-rules'=>'quotes','quote-contract'=>'quotes','quote-add-contract'=>'quotes','quote-float'=>'quotes','client-quotes'=>'calls','quote-context'=>'calls','quote-client'=>'quotes','quote-files'=>'quotes','quote-file'=>'quotes','quote-file-delete'=>'quotes','quote-unlock'=>'quotes','quote-followup'=>'quotes','quote-external'=>'quotes','quotes-export'=>'quotes','quote-final'=>'quotes','quotes-final'=>'quotes','quote-compose'=>'quotes','quote-costing-card'=>'quotes','quote-costing-lines'=>'quotes','followup-compose'=>'quotes','quote-preorder-save'=>'quotes','quote-milestones'=>'quotes','preorder-checklist'=>'quotes','sales-setup'=>'quotes','quote-delegations'=>'quotes',
        'attendance-recon'=>'reconcile',
        'availability'=>'jobs','schedule'=>'jobs',
        'documents'=>'idems','document'=>'idems','document-new'=>'idems','document-edit'=>'idems','document-submit'=>'idems','document-finalize'=>'idems','document-delete'=>'idems','document-fill'=>'idems','release-notes'=>'idems','document-ai-review'=>'idems','document-rn-flag'=>'idems','document-revise'=>'idems','document-reopen'=>'idems','document-next-stage'=>'idems','document-scope-from-qap'=>'idems','document-polish-text'=>'idems','document-writeup'=>'idems',
        'vendors'=>'idems','vendor-profile'=>'idems','vendor-profile-save'=>'idems',
        'expediting'=>'idems','expediting-projects'=>'idems',
        'report-types'=>'idems','report-type-edit'=>'idems','report-builder'=>'idems','report-preview'=>'idems','report-field-edit'=>'idems','report-file'=>'idems','irn-rules'=>'idems','audit-log'=>'idems',
        'notifications'=>'admin', // Module 38 — the notification/outbox log over email_log
        'integrations'=>'admin',  // Module 46 — the integration health surface
        'system-status'=>'admin', // Module 50 — the aggregated platform-health board

        'document-approve'=>'idems','document-vet'=>'idems','document-vet-review'=>'idems','vetting-checklist'=>'idems','approver-map'=>'idems','idems-approval-rules'=>'idems','idems-approval-rule-edit'=>'idems',
        'document-pdf'=>'idems','document-timestamp'=>'idems','document-docx'=>'idems','report-type-preview'=>'idems','report-template-preview'=>'idems',
        'report-templates'=>'idems','report-template-edit'=>'idems','report-template-download'=>'idems','report-form-from-template'=>'idems','report-autoform'=>'idems',
        'endorsements'=>'idems','endorsement'=>'idems','endorsement-new'=>'idems','endorsement-edit'=>'idems','endorsement-submit'=>'idems','endorsement-approve'=>'idems','endorsement-delete'=>'idems','endorsement-file'=>'idems','endorsement-cert'=>'idems',
        'phrase-library'=>'idems','phrase-edit'=>'idems','learning'=>'idems',
        'document-smart'=>'idems','document-release-note'=>'idems','document-review'=>'idems','document-evidence'=>'idems',
        'portal-users'=>'portal','portal-user-toggle'=>'portal','portal-user-reinvite'=>'portal','portal-user-perms'=>'portal',
        'vendor-users'=>'portal','vendor-user-toggle'=>'portal','vendor-user-reinvite'=>'portal','vendor-settings'=>'portal','vendor-share'=>'portal',
        'portal-settings'=>'portal','portal-request'=>'portal',
        //  Owner, 8 Dec 2026 — a client's new vendor (link to one we have). Their documents
        //  ('portal-request-file') carry no module of their own: the request's office rule, or the
        //  call's, decides (ops_portal_request_extra()), so whoever may open the call opens its files.
        'portal-request-vendor'=>'portal','portal-request-product'=>'portal',
        'masters'=>'masters','work-norms'=>'masters',
        'office-finance'=>'overheads','cost-run'=>'overheads',
        'sbu-pl'=>'profitability','call-profit'=>'profitability','mis'=>'reports',
        'reports'=>'reports',
        'analytics'=>'reports','analytics-kpis'=>'reports','analytics-kpi-edit'=>'reports','analytics-quality'=>'reports','analytics-drill'=>'reports',
        'analytics-scorecard'=>'reports','analytics-alerts'=>'reports',
        'analytics-export'=>'reports','analytics-review'=>'reports','analytics-snapshot'=>'reports',
        'users'=>'users','user-new'=>'users','user-edit'=>'users','hierarchy'=>'users','org-template'=>'users',
        'who-can'=>'users','who-can-person'=>'users',   // "Who can do what" — the same gate as the person form
        'user-unlock'=>'users','user-2fa-reset'=>'users','user-retire'=>'users',
        'contract-overrides'=>'calls','contract-override'=>'calls','contract-open'=>'calls',
        'settings'=>'settings','access'=>'settings','ai-settings'=>'settings','terminology'=>'settings',
        'form-designer'=>'settings','form-designer-save'=>'settings',
        'form-designer-field-add'=>'settings','form-designer-field-edit'=>'settings','form-designer-field-del'=>'settings',
        'form-designer-option-add'=>'settings','form-designer-option-del'=>'settings',
        'connect-capabilities'=>'settings',
        'service-scope'=>'settings','service-formats'=>'settings',
        'deputations'=>'jobs',
        //  Owner, 7 Dec 2026 — person leaving a deputation. Deciding ('dep-relief-decide') is not
        //  a module right: it asks WHO you are for that deputation (dep_relief_may_decide()).
        'dep-relief-raise'=>'jobs','dep-relief-cover'=>'jobs','dep-relief-cancel'=>'jobs',
        'billable-events'=>'invoicing','billable-sync'=>'invoicing','billable-approve'=>'invoicing',
        'billable-invoice'=>'invoicing','job-billing'=>'invoicing','contract-billing'=>'invoicing',
        'billable-cancel'=>'invoicing','billable-dispute'=>'invoicing','billable-bill'=>'invoicing','billable-bill-partial'=>'invoicing',
        'call-status'=>'calls','call-attrs'=>'calls','call-override'=>'calls',
        'call-clar-new'=>'calls','call-clar-respond'=>'calls','call-clar-status'=>'calls',
        'assign-hold'=>'jobs','assign-accept'=>'jobs','assign-reassign'=>'jobs',
        'assign-reschedule'=>'jobs','assign-cancel'=>'jobs','assign-noshow'=>'jobs',
        'job-ready-seed'=>'jobs','job-ready-set'=>'jobs','job-confirm'=>'jobs','job-confirm-req'=>'jobs',
        'delay-add'=>'jobs','sla-targets'=>'settings','recurring'=>'calls','capacity-outlook'=>'jobs','schedule-register'=>'jobs',
        // 'operations' (and the other area homes) are deliberately ungated here —
        // an area aggregates several modules, so its handler enforces an OR of the
        // area's view permissions instead of one module gate that would lock out
        // someone who owns half the area.
        'ops-desk'=>'jobs','comm-add'=>'jobs','assign-issue'=>'jobs','xo-nudge'=>'calls',
        // 'attend-mark' is deliberately UNGATED here — any logged-in staff member
        // with an inspector record self-marks their own day; the handler checks it.
        'dep-status'=>'jobs','dep-check-seed'=>'jobs','dep-check-set'=>'jobs','dep-site-log'=>'jobs',
        'dep-site-log-close'=>'jobs','dep-timesheet'=>'jobs','dep-approval'=>'jobs','dep-approval-status'=>'jobs',
        'dep-manpower-add'=>'jobs','dep-manpower-update'=>'jobs','dep-manpower-del'=>'jobs',
        'issues'=>'ncr','departures'=>'ncr','issue-classify'=>'ncr','departure-new'=>'ncr','departure-status'=>'ncr',
        'dispute-new'=>'ncr','dispute-decide'=>'ncr','issue-extend'=>'ncr','extension-approve'=>'ncr',
        'preflight'=>'settings',
        'trace-thread'=>'settings','trace-thread-remove'=>'settings',
        'trace-audit'=>'settings','trace-audit-remove'=>'settings',
        'evidence-review'=>'idems','evidence-reviewed'=>'idems','checkin-photo'=>'jobs','checkin-settings'=>'idems',
        'data-control'=>'datacontrol','data-check-run'=>'datacontrol','sw-validation-add'=>'datacontrol',
        'failure-add'=>'datacontrol','failure-update'=>'datacontrol','failure-resolve'=>'datacontrol',
        'failure-capa'=>'datacontrol',
        'report-reviews'=>'idems','report-ack'=>'idems',
        'activities'=>'clients','activity-add'=>'clients',
        'packs-save'=>'settings',
        'confidentiality'=>'confidentiality','conf-undertaking-add'=>'confidentiality','conf-nda-add'=>'confidentiality',
        'conf-breach'=>'confidentiality','conf-breach-add'=>'confidentiality','conf-breach-close'=>'confidentiality',
        'site-docs'=>'identity','site-docs-add'=>'identity','site-docs-delete'=>'identity',
        //  X1 / DEF-QUA-002 — these named a module "hold-points" that does not
        //  exist, so the register and every action were refused to everybody,
        //  the Master Admin included. A hold / witness point is an inspection
        //  finding raised off a report's activity table, worked by whoever writes
        //  or reviews reports — the Reporting module (idems), the first right
        //  hwp_can_view() / hwp_can_edit() ask. The handler's own checks still run.
        'hold-points'=>'idems','hw-point-new'=>'idems','hw-point-clear'=>'idems',
        'hw-point-waive'=>'idems','hw-point-cancel'=>'idems','hw-point-reopen'=>'idems','hw-point-derive'=>'idems',
        'ncr'=>'ncr','ncr-item'=>'ncr','ncr-new'=>'ncr','ncr-contain'=>'ncr','ncr-disposition'=>'ncr',
        'ncr-capa'=>'ncr','ncr-assign'=>'ncr','ncr-close'=>'ncr','ncr-reopen'=>'ncr',
        'capa'=>'capa','capa-item'=>'capa','capa-new'=>'capa','capa-cause'=>'capa','capa-plan'=>'capa',
        'capa-done'=>'capa','capa-verify'=>'capa','capa-close'=>'capa','capa-escalate'=>'capa',
        'capa-settings'=>'capa','capa-from-complaint'=>'capa',
        'capa-action-add'=>'capa','capa-action-done'=>'capa','capa-action-cancel'=>'capa','capa-action-reopen'=>'capa',
        'internal-audits'=>'audits','internal-audit'=>'audits','internal-audit-new'=>'audits',
        'audit-record'=>'audits','audit-finding-add'=>'audits','audit-finding-delete'=>'audits',
        'audit-finding-capa'=>'audits','audit-close'=>'audits','audit-settings'=>'audits',
        'management-reviews'=>'audits','management-review'=>'audits','management-review-new'=>'audits',
        'review-refresh'=>'audits','review-header'=>'audits','review-input'=>'audits',
        'review-action-add'=>'audits','review-action-done'=>'audits','review-complete'=>'audits',
        'review-action-capa'=>'audits',
        'complaints'=>'complaints','complaint'=>'complaints','complaint-new'=>'complaints',
        'complaint-ack'=>'complaints','complaint-validity'=>'complaints','complaint-investigate'=>'complaints',
        'complaint-decide'=>'complaints','complaint-notify'=>'complaints','complaint-capa'=>'complaints',
        'complaint-close'=>'complaints','complaint-reopen'=>'complaints','complaint-settings'=>'complaints',
        'identity'=>'identity','iddoc-add'=>'identity','iddoc-file'=>'identity','agency-staff'=>'identity',
        'iddoc-reveal'=>'identity','iddoc-share'=>'identity','iddoc-redact'=>'identity',
        'iddoc-retention'=>'identity','iddoc-access'=>'identity',
        'impartiality'=>'impartiality','imp-type'=>'impartiality','imp-declare'=>'impartiality',
        'imp-threat-add'=>'impartiality','imp-threat-decide'=>'impartiality','imp-remind'=>'impartiality',
        'competence'=>'competence','auth-add'=>'competence','auth-status'=>'competence',
        'auth-enforce'=>'competence','auth-window'=>'competence','witness-add'=>'competence',
        'cert-verify'=>'competence','credential-req-init'=>'competence',
        'equipment'=>'equipment','equip-new'=>'equipment','equip-edit'=>'equipment',
        'equip-cal-add'=>'equipment','equip-cal-del'=>'equipment','equip-cert'=>'equipment',
        'report-equip-add'=>'equipment','report-equip-del'=>'equipment',
        'reset-data'=>'settings',
        'partner-import'=>'clients','partner-template'=>'clients','duplicates'=>'clients',
        //  SECURITY (Journey H9, found 2026-10-10 by sweeping every route as a
        //  field inspector). These eight JSON endpoints feed the client pickers.
        //  They were in NEITHER this map nor ops_module_family(), so $mod came
        //  back null and ops_module_gate() never ran at all — they were the only
        //  routes in the application with no gate whatsoever.
        //
        //  An inspector, who has no clients access of any kind, could type
        //  /partner-contact?id=1 and read a client contact's NAME, EMAIL and
        //  MOBILE, and /partner-address?id=1 for their site address. Nothing in
        //  the UI offered it; hiding a menu item is not security, which is
        //  exactly what H9 exists to prove.
        //
        //  Gated on 'clients' because that is what they return. Every screen
        //  that uses these pickers — call, quote, lead and opportunity forms —
        //  belongs to a role that already holds mod.clients.view, so no
        //  legitimate flow loses anything. access_deny() answers a fetch() with
        //  JSON, so a refused picker fails quietly instead of pasting a login
        //  page into a dropdown.
        'partner-contact'=>'clients','partner-address'=>'clients','partner-sites'=>'clients',
        'partner-meta'=>'clients','partner-pos'=>'clients','partner-gaps'=>'clients',
        'po-lines'=>'clients','contract-no-check'=>'clients',
    ];
    return $map;
}

function ops_module_gate($route, $peek = false) {
    $base = (strncmp($route, 'm/', 2) === 0) ? 'masters' : $route;
    $map = ops_route_module_map();
    $mod = $map[$base] ?? null;
    // An unmapped route inside a paid module's family is still that module's.
    // This is where the "route nobody added to the map" hole closes.
    if ($mod === null) $mod = ops_module_family($base);
    // Read-only mode: return whether THIS route is allowed under the current
    // licence (used by menus / launchpads to hide a screen the plan excludes),
    // using the SAME authoritative map as the enforcement below — never halting.
    if ($peek) {
        if ($mod && function_exists('licence_owner') && function_exists('licence_enabled')) {
            $ow = licence_owner($mod);
            if ($ow && !licence_enabled($ow)) return false;
        }
        static $peekExtra = ['service-scope' => 'operations', 'service-formats' => 'reporting', 'industry' => 'sales', 'industry-apply' => 'sales'];
        $pm = $peekExtra[$base] ?? null;
        if ($pm !== null && function_exists('licence_enabled') && !licence_enabled($pm)) return false;
        // MILESTONE 11 — "would this link work?" must answer correctly for the
        // marketplace too. Its routes are absent from the map above (they have no
        // access modules — see M9), so a menu that peeks would have been told
        // "yes" for a company that has not bought Marketplace, and the click would
        // then be refused by connect_enabled(). No navigation surface exploits
        // that today, because every one of them is built from the licence-gated
        // area definitions — but a link that opens a refusal is the dead end §20
        // exists to prevent, so the peek is made honest here rather than left to
        // each menu to remember.
        if (function_exists('connect_enabled')
            && (strncmp($base, 'connect-', 8) === 0 || strncmp($base, 'marketplace-', 12) === 0
                || $base === 'connect' || strncmp($base, 'passport', 8) === 0)
            && !connect_enabled()) return false;
        return true;
    }
    // An assigned inspector owns their own job: let them open it, upload its
    // documents/bills and close it (recording the day's expenses) without the jobs
    // module. Scoped to a safe allowlist of owner actions on the job in ?id= (or
    // the posted job id); every other job route still needs the module, and each
    // handler still applies its own finer checks (e.g. reassign stays coordinator).
    if ($mod === 'jobs' && !can('mod.jobs.view')
        && in_array($base, ['job','job-close','job-qap-upload','job-qap','job-qap-del','bill-add','bill-file','bill-delete','expense-delete','job-visit-close','job-visit-no-inspection','checkin-photo'], true)) {
        $jid = (int)($_GET['id'] ?? $_GET['job'] ?? $_POST['id'] ?? $_POST['job_id'] ?? $_POST['job'] ?? 0);
        if ($jid && job_owned_by_me($jid)) return;   // owner may proceed
    }
    // Branch batch R5 — the same for a voucher: its claimant and the people in
    // its approval chain hold no Vouchers module, and the handler decides on the
    // record (can_view_voucher / can_edit_voucher). Not when the licence is off.
    if ($mod === 'vouchers' && !can('mod.vouchers.view') && current_user()
        && !(function_exists('licence_blocks') && licence_blocks('mod.vouchers.view'))
        && voucher_route_owner_safe($base)) return;
    // Test book SALA-022 — the approver a deal or lead request is waiting on (e.g. the Business Unit
    // Head, owner 17 Nov 2026) acts on it from the Approvals inbox without holding the Leads module;
    // gate_act() still checks that it is waiting on THIS person. Nothing else of Leads opens.
    if ($base === 'approval-act' && !can('mod.leads.view') && current_user() && function_exists('gate_can_act')) {
        $gr = ops_one("SELECT * FROM stage_gate_requests WHERE id=?", [(int)($_POST['id'] ?? 0)]);
        if ($gr && gate_can_act($gr)) return;
    }
    if ($mod && !can("mod.$mod.view")) {
        // MILESTONE 12. Two different "no"s still need two different sentences —
        // telling somebody to ask their administrator for a module the company
        // never bought sends them on an errand that cannot succeed — but now the
        // answer is delivered as a SCREEN rather than a red toast on the
        // dashboard. access_deny() reads the existing engine (module_state from
        // M3), picks the right words for the actual state, offers the right next
        // action for this person's role, answers a fetch() with JSON instead of a
        // redirect, and returns 403 either way. It decides nothing: the refusal
        // has already been decided, above, by can().
        if (function_exists('access_deny')) access_deny($mod);
        $owner = function_exists('licence_owner') ? licence_owner($mod) : null;
        ops_require(false, ($owner && !licence_enabled($owner))
            ? 'The ' . PRODUCT_MODULES[$owner][0] . ' module is not switched on for this installation.'
            : 'You don’t have access to the ' . access_module_label($mod) . ' module. Ask your administrator.');
    }
    // ---- R-20: the route's VERB, on top of module access ------------------
    //
    //  Until now this gate asked one question — "may you open this module?" —
    //  and every destructive act was left to its handler, where authority was a
    //  job title rather than a right. That is why the owner could not say "may
    //  edit a job but never delete one".
    //
    //  The verb is asked here, AFTER module access, for two reasons. The module
    //  refusal keeps its own carefully worded screen and is said first, which is
    //  the right order: "you don't have this module" before "you don't have
    //  Delete". And because the handler's own guard still runs afterwards, this
    //  can only ever TIGHTEN — it never admits anybody the old code refused.
    //
    //  Only routes whose present authority the verb can express exactly are
    //  listed. Where two routes in one module have different authority today
    //  (deleting a lead needs the edit tick, deleting an opportunity needs a
    //  management role) one right cannot represent both, so the narrower route
    //  is left to its handler rather than guessed at. Proved role by role in
    //  tests/test_permission_verb_enforcement.php.
    if ($mod) {
        $verb = perm_route_verb($base);
        if ($verb !== 'view' && !can(perm_verb_key($mod, $verb))) {
            $what = strtolower(perm_verb_label($verb));
            ops_require(false, 'You can open ' . access_module_label($mod)
                . ', but you do not have permission to ' . $what
                . ' here. Ask your administrator for the "' . perm_verb_label($verb)
                . '" tick on ' . access_module_label($mod) . '.');
        }
    }

    // Registers only an accredited body needs. With every accreditation pack
    // (inspection, laboratory) switched off they are hidden from the menu; refuse
    // them here too, so a bookmarked or typed URL cannot reach a screen the
    // installation has turned off. Universal registers (complaints, identity,
    // confidentiality, the client portal) are deliberately NOT in this list.
    if ($mod && function_exists('accredited_pack_on') && !accredited_pack_on()
        && in_array($mod, ['equipment','competence','impartiality','ncr','capa','audits','datacontrol'], true)) {
        ops_require(false, 'This register is part of an accreditation pack (Inspection or Laboratory), and none is '
            . 'switched on for this installation. An administrator can switch one on under Settings → Industry packs.');
    }

    // Set-once configuration that belongs to a specific product module. These
    // routes gate on 'settings' (core admin), which every install has, so the map
    // above lets them through. But the SCREENS are inspection concepts — service
    // scope and the report format each service allocates — so refuse a typed or
    // bookmarked URL when the owning module is switched off. Without this a
    // Recruitment-only company (Operations + Reporting off) could still reach the
    // inspection service configuration through the address bar.
    if (function_exists('licence_enabled')) {
        static $moduleRoute = ['service-scope' => 'operations', 'service-formats' => 'reporting'];
        $needMod = $moduleRoute[$base] ?? null;
        if ($needMod !== null && !licence_enabled($needMod)) {
            if (function_exists('access_deny')) access_deny($needMod);   // M12 — same screen, same words
            ops_require(false, 'The ' . PRODUCT_MODULES[$needMod][0]
                . ' module is not switched on for this installation.');
        }
    }
}

// Settings → Roles & access: edit each role's default permission set.
function ops_access($method) {
    ops_require(is_master(), 'Only the Master Admin can edit role access.');
    // Only the roles this workspace's plan uses (plus its own custom roles) — a
    // recruitment company is not shown Inspector, Marketing or Finance roles.
    $roles = function_exists('roles_for_licence') ? roles_for_licence() : ORG_ROLES;
    unset($roles['MASTER_ADMIN']); // Master Admin always has everything
    $sel = $_GET['role'] ?? 'COORDINATOR';
    if (!isset($roles[$sel])) $sel = array_key_first($roles);
    if ($method === 'POST') {
        $sel = $_POST['role'] ?? $sel;
        if (!isset($roles[$sel])) $sel = array_key_first($roles);
        //  "Who can do what" (batch B, owner 21 Nov 2026) saves a role by posting
        //  HERE, with the same fields — so the same ticks store the same value.
        //  Only where the person lands afterwards differs.
        $back = (($_POST['_back'] ?? '') === 'who') ? '/who-can?tab=roles&role=' : '/access?role=';
        $store = json_decode(setting_get('role_access', ''), true); if (!is_array($store)) $store = [];
        $before = role_perms($sel);   // Module 02 — the role's resolved default, to diff for the audit
        // Records a role-default change on the sealed audit chain (Module 02).
        $logRoleAccess = function ($after) use ($sel, $before) {
            //  The vocabulary stamp is bookkeeping, not a permission. Leaving it
            //  in would record "granted @verbs2" on the sealed audit chain the
            //  first time any role is saved — a line nobody could interpret.
            $strip   = fn($a) => array_values(array_diff($a, [PERM_VOCAB_TAG]));
            $after   = $strip($after);
            $before  = $strip($before);
            $granted = array_values(array_diff($after, $before));
            $revoked = array_values(array_diff($before, $after));
            if (($granted || $revoked) && function_exists('idems_log'))
                idems_log('role', null, 'ROLE_DEFAULTS_CHANGED',
                    ['field' => $sel, 'reason' => 'by ' . user_name(current_user()),
                     'new' => ['role' => $sel, 'granted' => $granted, 'revoked' => $revoked]]);
        };
        // One-click preset: apply the built-in recommended set for this role.
        if (($_POST['_do'] ?? '') === 'preset') {
            $store[$sel] = role_recommended_perms($sel);
            setting_set('role_access', json_encode($store));
            $logRoleAccess($store[$sel]);
            flash('Recommended permissions applied for ' . (function_exists("role_name") ? role_name($sel) : (ORG_ROLES[$sel] ?? $sel)) . '. Review and Save, or adjust as needed.');
            redirect($back . $sel);
        }
        // Restore to built-in default (drop the override).
        if (($_POST['_do'] ?? '') === 'reset') {
            unset($store[$sel]);
            setting_set('role_access', json_encode($store));
            //  Q10: back to the built-in "Branch" too.
            if (function_exists('sales_rec_store')) { $rs = sales_rec_store(); if (isset($rs['roles'][$sel])) { unset($rs['roles'][$sel]); sales_rec_store_put($rs); } }
            $logRoleAccess(role_perms($sel));
            flash('Access for ' . (function_exists("role_name") ? role_name($sel) : (ORG_ROLES[$sel] ?? $sel)) . ' reset to the built-in default.');
            redirect($back . $sel);
        }
        $valid = array_keys(all_permissions());
        $checked = array_values(array_intersect(array_keys($_POST['perms'] ?? []), $valid));
        //  R-20 — close the set under the verb implications, not just edit→view.
        //  Ticking Delete also stores Edit and View, so a saved set can never say
        //  "may delete but may not see", which no screen should have to render.
        $checked = perm_close_implications($checked);
        $store[$sel] = $checked;
        setting_set('role_access', json_encode($store));
        $logRoleAccess($checked);
        //  Q10 (owner, 21 Nov 2026): the role's "whose records they see" — sent only
        //  by "Who can do what"; the old screen does not send it and leaves it alone.
        if (isset($_POST['records_mode']) && function_exists('sales_rec_store')) {
            $rm = in_array($_POST['records_mode'], ['own', 'team'], true) ? $_POST['records_mode'] : 'branch';
            $rs = sales_rec_store(); $was = in_array($rs['roles'][$sel] ?? '', ['own', 'team'], true) ? $rs['roles'][$sel] : 'branch';
            if ($rm !== $was) {
                if ($rm === 'branch') unset($rs['roles'][$sel]); else $rs['roles'][$sel] = $rm;
                sales_rec_store_put($rs);
                if (function_exists('idems_log')) idems_log('role', null, 'ROLE_RECORDS_SCOPE_CHANGED',
                    ['field' => $sel, 'reason' => 'by ' . user_name(current_user()), 'new' => ['role' => $sel, 'from' => $was, 'to' => $rm]]);
            }
        }
        // Remember which modules existed at this moment, so a module added in a
        // later version is known to be new rather than deliberately untieked.
        stamp_modules_at_save();
        flash('Access for ' . (function_exists("role_name") ? role_name($sel) : (ORG_ROLES[$sel] ?? $sel)) . ' saved.');
        redirect($back . $sel);
    }
    view('ops/access', ['roles' => $roles, 'sel' => $sel, 'current' => role_perms($sel),
        'recommended' => role_recommended_perms($sel),
        'permGroups' => function_exists('permission_groups_licensed') ? permission_groups_licensed() : permission_groups(),
        'moduleGroups' => function_exists('module_groups_licensed') ? module_groups_licensed() : module_groups(),
        'scope' => role_defaults_base($sel)]);
}

function ops_dispatch($route, $method) {
    ops_module_gate($route);
    //  R-05 (owner, 26 Nov 2026): the Branch picked on a Sales screen, for this one GET only.
    if (function_exists('sx_branch_begin')) sx_branch_begin($route, $method);
    // ----- Generic masters: /m/<entity>, /m/<entity>/new, /m/<entity>/edit
    if (preg_match('#^m/([a-z-]+)(?:/(new|edit|delete|cert-file))?$#', $route, $mm)) {
        $key = $mm[1]; $action = $mm[2] ?? 'list';
        $masters = ops_masters();
        if (!isset($masters[$key])) return false;
        $cfg = $masters[$key];
        ops_require(master_access_ok($cfg['access']), "Only " . ($cfg['access']) . "-level users can open {$cfg['label']}.");
        if ($key === 'inspectors') { ops_inspectors($action, $method); return true; } // dedicated screen
        //  Expense setup (owner, 18 Nov 2026): the expense types and vehicles are added and
        //  changed on Expense setup → Expense types. The Master Admin's way into the old lists
        //  lands there; anyone else allowed into Masters keeps the list as before.
        if (in_array($key, ['expense-heads', 'travel-modes'], true) && $action === 'list' && $method === 'GET'
            && function_exists('exp_settings_can') && exp_settings_can() && empty($_GET['old'])) redirect('/voucher-rules?tab=types');
        ops_master_handle($key, $cfg, $action, $method);
        return true;
    }
    switch (true) {
        case $route === 'raise-call':
            ops_raise_call(); return true;
        //  CR-03 (owner, 3 Dec 2026): the inter-office credit table — its own gate (credit_page_can()).
        case $route === 'inter-office-credit':
            return ops_inter_office_credit($method);
        //  Deputation changes (owner, 4 Dec 2026): the Plan & changes card's actions — each
        //  office acts on its own part (dc_can_contract() / dc_can_exec()).
        case $route === 'dep-change':
            return ops_dep_change($method);
        case $route === 'dep-change-preview':
            return ops_dep_change_preview();
        //  XC-05 / C4 (owner, 5 Dec 2026): a booked inter-office credit is changed only by a Master Admin, with a reason.
        case $route === 'credit-adjust':
            return ops_credit_adjust($method);
        //  Combined visit (owner, 5–6 Dec 2026): pick the travel call, take a call out, link allocated calls.
        case $route === 'visit':
            return ops_visit($method);
        //  Owner, 6 Dec 2026: Cancel · Hold · Resume on every call (no Delete), and "Seen" on a change to my work.
        case $route === 'call-cancel' || $route === 'call-hold' || $route === 'call-resume' || $route === 'call-notice-seen':
            return ops_callcancel($route, $method);
        //  Missed punch (owner, 5 Dec 2026): the engineer asks, a manager decides (lib/missedpunch.php).
        case $route === 'missed-punch' || $route === 'missed-punches':
            return ops_missed_punch($route, $method);
        case $route === 'calls' || $route === 'call-new' || $route === 'call-edit' || $route === 'call' || $route === 'call-delete' || $route === 'call-credit':
            ops_calls($route, $method); return true;
        case $route === 'jobs' || $route === 'job-new' || $route === 'job-edit' || $route === 'job' || $route === 'job-close' || $route === 'job-invoice' || $route === 'job-bill' || $route === 'job-advance' || $route === 'job-reassign' || $route === 'job-visit-close' || $route === 'job-visit-no-inspection' || $route === 'expense-delete':
            ops_jobs($route, $method); return true;
        // §R1-D — QAP documents on a job (attach only, never parsed).
        case $route === 'job-forward-report' && $method === 'POST': return ops_job_forward_report($method);
        case $route === 'job-qap-upload':   return ops_job_qap_upload($method);
        case $route === 'job-qap':          return ops_job_qap_download();
        case $route === 'job-qap-del':      return ops_job_qap_del($method);
        // Bills backing the expenses the client is being charged for.
        case $route === 'bill-add' || $route === 'bill-delete' || $route === 'bill-file':
            return ops_job_bill($route, $method);
        case $route === 'candidates' || $route === 'candidate-new' || $route === 'candidate-edit' || $route === 'candidate' || $route === 'candidate-stage' || $route === 'candidate-joined' || $route === 'candidate-cv' || $route === 'candidate-client' || $route === 'candidate-credential' || $route === 'candidate-commercial' || $route === 'candidate-link-person' || $route === 'candidate-link-pro' || $route === 'candidate-unlink-pro':
            ops_candidates($route, $method); return true;
        case $route === 'inquiries' || $route === 'inquiry' || $route === 'inquiry-new' || $route === 'inquiry-edit' || $route === 'inquiry-delete' || $route === 'inquiry-drop' || $route === 'inquiry-reopen':
            ops_crm_inquiries($route, $method); return true;
        case $route === 'quotes' || $route === 'quote' || $route === 'quote-new' || $route === 'quote-edit' || $route === 'quote-revise' || $route === 'quote-copy' || $route === 'quote-status' || $route === 'quote-doc' || $route === 'quote-pdf' || $route === 'quote-approve' || $route === 'quote-unapprove' || $route === 'quote-withdraw' || $route === 'quote-contract' || $route === 'quote-add-contract' || $route === 'quote-float' || $route === 'quote-client' || $route === 'partner-address' || $route === 'quote-files' || $route === 'quote-file' || $route === 'quote-file-delete' || $route === 'quote-unlock' || $route === 'quote-followup' || $route === 'quote-external' || $route === 'quotes-export' || $route === 'quote-final' || $route === 'quotes-final' || $route === 'quote-compose' || $route === 'quote-costing-card' || $route === 'quote-costing-lines' || $route === 'followup-compose' || $route === 'quote-preorder-save':
            ops_crm_quotes($route, $method); return true;
        case $route === 'preorder-checklist':
            return ops_preorder_checklist($method);
        case $route === 'crm-templates' || $route === 'crm-template-new' || $route === 'crm-template-edit' || $route === 'crm-template-delete' || $route === 'crm-template-download' || $route === 'crm-signature' || $route === 'crm-letterhead':
            ops_crm_templates($route, $method); return true;
        case $route === 'quote-approval-rules' || $route === 'quote-approval-rule-new' || $route === 'quote-approval-rule-edit' || $route === 'quote-approval-rule-delete':
            ops_crm_approval_rules($route, $method); return true;
        case $route === 'sales-setup':
            return ops_setup_questions('sales', $method);
        case $route === 'sales-approvals':                           // Admin → Approvals → Sales, one tab per approval
            return ops_sales_approvals($method);
        case $route === 'quote-delegations':
            return ops_quote_delegations($method);
        case $route === 'crm-reports':
            ops_crm_reports(); return true;
        case $route === 'requisitions' || $route === 'requisition-new' || $route === 'requisition-edit' || $route === 'requisition':
            ops_requisitions($route, $method); return true;
        //  ONE RECRUITMENT HOME (2026-10-18). There were two, under one menu
        //  item, each with a button pointing at the other — the breadcrumb
        //  landed on this one and the left menu on /recruitment-cc. The owner
        //  reported it as "duplication of work ... hampering launching".
        //
        //  They were merged rather than one being deleted: see
        //  lib/recruit_cc.php. This address wins because it is the one the area
        //  map, the breadcrumb and every trail already call the Recruitment
        //  home, and because "recruitment-cc" is not a name anybody would type.
        case $route === 'recruitment':
            return ops_recruitment_cc($method);
        //  UAT A9 — an interviewer's own diary. Open to anyone signed in,
        //  because panel members are usually senior people in the discipline
        //  with no recruitment access; gating it would hide their own diary.
        //  UAT A1 — the facts about a person being replaced, for the form to
        //  show while the request is being raised. Read-only, one person, and
        //  gated the same as raising a request; the money lines inside are
        //  filtered by hreq_leaver_snapshot() against data.salary / data.revenue.
        case $route === 'hiring-request-leaver':
            ops_require(function_exists('hreq_can_create') && hreq_can_create(),
                        'You do not have the right to raise or change a hiring request.');
            header('Content-Type: text/html; charset=utf-8');
            echo function_exists('hreq_leaver_facts_html')
                 ? hreq_leaver_facts_html(hreq_leaver_snapshot((int) ($_GET['id'] ?? 0)), false) : '';
            return true;
        case $route === 'my-interviews':
            return ops_my_interviews($method);
        case $route === 'candidate-pool':   // Revamp P11 — candidate pool convergence (read-only)
            return ops_candpool($method);
        //  Kept so bookmarks, old links and anything printed before the merge
        //  still land somewhere real, instead of on Not found.
        case $route === 'recruitment-cc':
            redirect('/recruitment');
        case $route === 'recruit-pipelines':   // Phase 2 — configurable hiring workflows (admin)
            return ops_recruit_pipelines($route, $method);
        case $route === 'candidate-flow':      // Phase 2b — move a candidate along its configured pipeline
            return ops_recruit_candidate_flow($route, $method);
        //  GATE 0 · F7 — this case was written as 'candidate-stage', which the
        //  candidate family's case above already claims for ops_candidates(). PHP
        //  matches switch(true) in order, so this branch was unreachable and the
        //  Pipeline tab's three forms (stage notes, upload, delete document) posted
        //  into the legacy stage-move handler, which found no `to_stage` and
        //  answered "Unknown stage." — three broken functions behind a misleading
        //  message. The legacy route name is NOT moved: it is the single execution
        //  choke point (rexec_block_reason, the joining transaction, drop reason)
        //  and is depended on by candidate_detail.php, four test workers and the
        //  browser UAT. Per-stage capture takes a distinct name instead, chosen so
        //  it does not share the '/candidate-stage' prefix the UAT selector matches.
        case $route === 'candidate-pipestage': // Per-stage capture — notes + documents for one pipeline stage
            return ops_recruit_candidate_stage($route, $method);
        case $route === 'candidate-review':   // Gate 3 — decide a requirement review: continue, reject, or reconsider
            return ops_candidate_review($route, $method);
        case $route === 'positions' || $route === 'positions-org' || $route === 'positions-import':   // Phase 3 — position master, org chart & import
            return ops_positions($route, $method);
        case $route === 'departments':                               // Department hub — designations, positions, headcount & people by department
            return ops_departments($route, $method);
        case $route === 'hiring-requests' || $route === 'hiring-request': // M4 — the request layer, before execution
            return ops_hiring_requests($route, $method);
        case $route === 'requisition-cancel-vacancies':               // M3 — give up on the vacancies nobody filled
            return ops_requisition_cancel_vacancies($route, $method);
        case $route === 'requisition-allocations':                   // Phase 4 — where this requirement's people come from
            return ops_requisition_allocations($route, $method);
        case $route === 'requisition-position':                      // Phase 3 — link a requisition to a position
            return ops_requisition_position($route, $method);
        case $route === 'candidate-interview':                       // Phase 4 — multi-round interviews + scorecards
            return ops_candidate_interview($route, $method);
        case $route === 'candidate-doc':                             // Phase 4 — candidate document DMS
            return ops_candidate_doc($route, $method);
        case $route === 'candidate-offer' || $route === 'offer-letter': // Phase 5 — salary, HR discussion, offer, letter
            return ops_candidate_offer($route, $method);
        case $route === 'comp-setup':                                // Phase 5.1A — configurable compensation setup
            return ops_comp_setup($route, $method);
        case $route === 'doc-templates':                             // Phase 5.1B — configurable document studio
            return ops_doc_templates($route, $method);
        case $route === 'candidate-letter':                          // Phase 5.1B — generate a letter from a template
            return ops_candidate_letter($route, $method);
        //  UAT 1.7.3 — the approvals SETUP workbench. Distinct from
        //  /approvals, which is the inbox (R-27): one is where the rules
        //  are set, the other is what is waiting on you.
        case $route === 'approvals-setup':
            return ops_approvals_setup($route, $method);
        case $route === 'voucher-approvals':                         // branch batch R5 — Admin → Approvals → Expense vouchers
            return ops_voucher_approvals($method);
        case $route === 'voucher-delegations':                       // branch batch R5 — who covers for a voucher approver
            return ops_voucher_delegations($method);
        case $route === 'approval-delegations':                      // Phase 3 · M2 — who may act for whom, and when
            return ops_approval_delegations($route, $method);
        case $route === 'recruit-approvals':                         // Phase 6 — configurable recruitment approval matrix + SLA
            return ops_recruit_approvals($route, $method);
        case $route === 'my-approvals':                              // Phase 6 — recruitment approver inbox (approve/reject)
            return ops_my_approvals($route, $method);
        case $route === 'recruit-export':                            // Phase 7 — recruitment CSV exports
            return ops_recruit_export($route, $method);
        case $route === 'careers-admin':                             // Phase 7 — manage the public careers page
            return ops_careers_admin($route, $method);
        case $route === 'role-workspaces':                           // Configurable role workspaces (master admin)
            return ops_role_workspaces($route, $method);
        case $route === 'my-start':                                  // per-user start page (self-service)
            return ops_my_start($route, $method);
        case $route === 'jd-generate':                               // auto job-description / posting (AJAX)
            return ops_jd_generate($route, $method);
        case $route === 'cert-add':                                  // learn a new certificate (AJAX)
            return ops_cert_add($route, $method);
        case $route === 'project-costings' || strpos($route, 'project-costing') === 0:
            return ops_projcosting($route, $method);
        case $route === 'recruit-config':
            //  Owner, 7 Dec 2026: a settings page — only those who configure Recruitment.
            ops_require(is_master() || can('hiring.admin'), 'Changing the engagement mode needs the "Configure the recruitment module" tick.');
            if ($method === 'POST' && function_exists('setting_set')) {
                $m = strtoupper((string)($_POST['engagement_mode'] ?? 'BOTH'));
                if (!isset(RECRUIT_ENGAGEMENT_MODES[$m])) $m = 'BOTH';
                setting_set('recruit_engagement_mode', $m);
                flash('Engagement mode set to ' . RECRUIT_ENGAGEMENT_MODES[$m] . '.');
            }
            redirect('/recruitment'); return true;
        case $route === 'req-ai-extract':
            ops_require(hiring_can_edit(), 'This needs the Recruitment edit tick (Who can do what).');
            if ($method === 'POST' && function_exists('recruit_ai_extract')) { recruit_ai_extract(); return true; }
            header('Content-Type: application/json'); echo json_encode(['ok' => false, 'error' => 'POST only']); return true;
        case $route === 'vouchers' || $route === 'voucher' || $route === 'voucher-generate' || $route === 'voucher-entry' || $route === 'voucher-save' || $route === 'voucher-header' || $route === 'voucher-status' || $route === 'voucher-print' || $route === 'voucher-file' || $route === 'voucher-csv' || $route === 'voucher-quick-add' || $route === 'voucher-line-receipt' || $route === 'voucher-day' || $route === 'voucher-line' || $route === 'voucher-rules':
            ops_vouchers($route, $method); return true;
        case $route === 'my-jobs':
            ops_my_jobs(); return true;
        case $route === 'my-work':
            ops_my_work(); return true;
        case $route === 'reports':
            ops_reports(); return true;
        case strncmp($route, 'analytics', 9) === 0:
            return ops_tapi($route, $method);
        case $route === 'profitability':
            ops_profitability(); return true;
        case $route === 'invoicing':
            ops_invoicing(); return true;
        case $route === 'receivables':
            ops_receivables(); return true;
        case $route === 'tally' || $route === 'tally-export' || $route === 'tally-settings' || $route === 'tally-undo':
            return ops_tally($route, $method);
        case $route === 'seed-demo':
            ops_require(is_master(), 'Only the Master Admin can load demo data.');
            if ($method === 'POST') {
                // "Load anyway" is offered when the flag and the data disagree.
                $res = seed_demo(!empty($_POST['force']));
                if (!empty($res['skipped'])) flash('Demo data is already loaded. To refresh it with the latest sample records (e.g. agencies, requisitions), click "Remove demo data" first, then "Load demo data" again.', 'warning');
                elseif (!empty($res['error'])) flash('Could not load demo data: ' . $res['error'], 'error');
                else {
                    $x = $res['counts'];
                    flash("Demo data loaded — {$x['offices']} offices, {$x['users']} users, {$x['inspectors']} inspectors, {$x['partners']} clients/vendors, {$x['boss']} " . Tlp('boss') . ", {$x['calls']} calls, {$x['jobs']} jobs, {$x['vouchers']} vouchers, plus " . ($x['edge_cases'] ?? 0) . " generated edge-case records. Log in as any demo user (e.g. director, account, insp.ravi) with password demo12345.");
                    // The core loaded but a register did not. Say which, rather
                    // than leaving somebody to notice an empty screen later.
                    foreach ($res['failed'] ?? [] as $f)
                        flash('The operations demo loaded, but the extra registers did not: ' . $f, 'error');
                }
            }
            redirect('/settings'); return true;
        case $route === 'seed-demo-remove':
            ops_require(is_master(), 'Only the Master Admin can remove demo data.');
            if ($method === 'POST') {
                $res = seed_demo_remove();
                if (!empty($res['error'])) flash('Could not remove demo data: ' . $res['error'], 'error');
                else flash('Demo data removed — ' . (int)($res['deleted'] ?? 0) . ' records deleted. You can load it again anytime.');
            }
            redirect('/settings'); return true;
        case $route === 'seed-scenario-s01':
            ops_require(is_master(), 'Only the Master Admin can load the DEMO-S01 scenario.');
            if ($method === 'POST' && function_exists('seed_s01_load')) {
                try {
                    $r = seed_s01_load();
                    $pass = count(array_filter($r['dashboard'], fn($d) => $d[1])); $tot = count($r['dashboard']);
                    flash('DEMO-S01 scenario loaded — ' . $pass . '/' . $tot . ' checks pass' . ($r['allpass'] ? ' (ALL PASS).' : '.')
                        . ' Log in: professional arjun.s01@demo.test (/pro/login), client client.s01@demo.test (/portal/login), staff coord.s01@demo.test / admin.s01@demo.test / reviewer.s01@demo.test / approver.s01@demo.test (/login) — password demo12345.',
                        $r['allpass'] ? 'success' : 'warning');
                } catch (Throwable $e) { flash('Could not load DEMO-S01: ' . $e->getMessage(), 'error'); }
            }
            redirect('/settings'); return true;
        // TEST PACK — the ready-made test-book data. Test copy only, Master Admin only:
        // refused here, again in the engine (tp_refusal), and in the CLI.
        //  "Set up the test people first" (owner, 29 Nov 2026) — the logins, staff records and
        //  offices the test pack looks up, made only where missing. Test copy + Master Admin only.
        case $route === 'testpack-people':
            ops_require(is_master(), 'Only the Master Admin can set up the test people.');
            ops_require(function_exists('app_is_test_copy') && app_is_test_copy(), 'The test people are only for the test copy.');
            if ($method === 'POST' && function_exists('tp_people_setup')) {
                try {
                    $r = tp_people_setup((string)($_POST['tp_pw'] ?? ''), (string)($_POST['tp_pw2'] ?? ''));
                    if (!empty($r['err'])) flash($r['err'], 'error');
                    else {
                        $msg = $r['made'] ? count($r['made']) . ' test login(s) made: ' . implode(', ', $r['made']) . '.' : 'Every test login was already here — nothing new was made.';
                        if ($r['offices']) $msg .= ' Offices added: ' . implode(', ', $r['offices']) . '.';
                        if ($r['staff']) $msg .= ' ' . (int)$r['staff'] . ' staff record(s) added.';
                        if ($r['there'] && $r['made']) $msg .= ' Already here, left as they were: ' . count($r['there']) . '.';
                        if ($r['blocked']) $msg .= ' Not made: ' . implode(', ', $r['blocked']) . ($r['why_blocked'] !== '' ? ' — ' . strip_tags($r['why_blocked']) : '') . '.';
                        $msg .= $r['made'] ? ' They sign in with the password you typed. Now press "Load test pack".' : '';
                        flash($msg, $r['blocked'] ? 'warning' : 'success');
                    }
                } catch (Throwable $e) { flash('Test people: ' . $e->getMessage(), 'error'); }
            }
            redirect('/settings#test-pack'); return true;
        case $route === 'demo-prepare' || $route === 'demo-reset':
            //  Owner, 8 Dec 2026 — the demo site for showing clients. The engine asks the
            //  same two questions (demo site? Master Admin?) — the route only routes.
            ops_require(function_exists('demo_site_refusal') && demo_site_refusal() === '', function_exists('demo_site_refusal') ? (demo_site_refusal() ?: 'Not available.') : 'Not available.');
            if ($method === 'POST') {
                try {
                    if ($route === 'demo-prepare') {
                        $r = demo_site_prepare((string) ($_POST['pw'] ?? ''), (string) ($_POST['pw2'] ?? ''));
                        if (!empty($r['err'])) flash('Demo not prepared: ' . $r['err'], 'error');
                        else flash('Demo ready — ' . count($r['people']['made'] ?? []) . ' example people, the client Sunrise EPC Projects with its portal login, and today\'s story. Sign in as any of them with the password you chose.');
                    } else {
                        $r = demo_site_reset();
                        if (!empty($r['err'])) flash('Demo not reset: ' . $r['err'], 'error');
                        else flash('Demo reset — everything is back to the start, with today\'s dates. Your Settings and your own login are kept.');
                    }
                } catch (Throwable $e) { flash('Demo: ' . $e->getMessage(), 'error'); }
            }
            redirect('/settings'); return true;
        case $route === 'testpack-load' || $route === 'testpack-remove':
            ops_require(is_master(), 'Only the Master Admin can load or remove the test pack.');
            ops_require(function_exists('app_is_test_copy') && app_is_test_copy(), 'The test pack is only for the test copy.');
            if ($method === 'POST' && function_exists('tp_load')) {
                try {
                    if ($route === 'testpack-remove') {
                        $r = tp_remove();
                        if (empty($r['ok'])) flash('Test pack not removed: ' . ($r['error'] ?? 'unknown'), 'error');
                        else flash('Test pack removed — ' . (int)$r['deleted'] . ' records deleted. Nothing else was touched.');
                    } else {
                        $r = tp_load(!empty($_POST['fresh']));
                        if (!empty($r['error'])) flash('Test pack not loaded: ' . $r['error'], 'error');
                        else {
                            $miss = $r['missing_logins'] ?? [];
                            flash((!empty($r['already']) ? 'The test pack is already loaded — nothing was added.' : 'Test pack loaded — ' . array_sum($r['counts'] ?? []) . ' records for ' . (int)$r['tests'] . ' tests.')
                                . ($miss ? ' Missing logins (create them in Users, then load again): ' . implode(', ', $miss) . '.' : '')
                                . (!empty($r['errors']) ? ' Some groups failed: ' . implode('; ', array_map(fn($k, $v) => "$k — $v", array_keys($r['errors']), $r['errors'])) : ''),
                                (!empty($r['errors']) || $miss) ? 'warning' : 'success');
                        }
                    }
                } catch (Throwable $e) { flash('Test pack: ' . $e->getMessage(), 'error'); }
            }
            redirect('/settings'); return true;
        case $route === 'seed-scenario-s01-remove':
            ops_require(is_master(), 'Only the Master Admin can remove the DEMO-S01 scenario.');
            if ($method === 'POST' && function_exists('seed_s01_remove')) {
                $n = seed_s01_remove();
                flash('DEMO-S01 scenario removed — ' . (int)$n . ' records deleted.');
            }
            redirect('/settings'); return true;
        case $route === 'seed-scenario-s02':
            ops_require(is_master(), 'Only the Master Admin can load the DEMO-S02 scenario.');
            if ($method === 'POST' && function_exists('seed_s02_load')) {
                try {
                    $r = seed_s02_load();
                    $pass = count(array_filter($r['dashboard'], fn($d) => $d[1])); $tot = count($r['dashboard']);
                    flash('DEMO-S02 scenario loaded — ' . $pass . '/' . $tot . ' checks pass' . ($r['allpass'] ? ' (ALL PASS).' : '.')
                        . ' Logins (demo12345): Apex staff rajesh.s02@demo.test / priya.s02@demo.test / vikram.s02@demo.test / kavita.s02@demo.test (/login), agency portal agency.s02@demo.test + client client.s02@demo.test (/portal/login).',
                        $r['allpass'] ? 'success' : 'warning');
                } catch (Throwable $e) { flash('Could not load DEMO-S02: ' . $e->getMessage(), 'error'); }
            }
            redirect('/settings'); return true;
        case $route === 'seed-scenario-s02-remove':
            ops_require(is_master(), 'Only the Master Admin can remove the DEMO-S02 scenario.');
            if ($method === 'POST' && function_exists('seed_s02_remove')) flash('DEMO-S02 scenario removed — ' . (int)seed_s02_remove() . ' records deleted.');
            redirect('/settings'); return true;
        case $route === 'seed-scenario-s03':
            ops_require(is_master(), 'Only the Master Admin can load the DEMO-S03 scenario.');
            if ($method === 'POST' && function_exists('seed_s03_load')) {
                try {
                    $r = seed_s03_load();
                    $pass = count(array_filter($r['dashboard'], fn($d) => $d[1])); $tot = count($r['dashboard']);
                    flash('DEMO-S03 client foundation loaded — ' . $pass . '/' . $tot . ' checks pass' . ($r['allpass'] ? ' (ALL PASS).' : '.')
                        . ' 6 clients + portal users (password demo12345), e.g. epc.admin.s03@demo.test / epc.tech.s03@demo.test / power.tech.s03@demo.test (/portal/login).',
                        $r['allpass'] ? 'success' : 'warning');
                } catch (Throwable $e) { flash('Could not load DEMO-S03: ' . $e->getMessage(), 'error'); }
            }
            redirect('/settings'); return true;
        case $route === 'seed-scenario-s03-remove':
            ops_require(is_master(), 'Only the Master Admin can remove the DEMO-S03 scenario.');
            if ($method === 'POST' && function_exists('seed_s03_remove')) flash('DEMO-S03 client foundation removed — ' . (int)seed_s03_remove() . ' records deleted.');
            redirect('/settings'); return true;
        case $route === 'seed-scenario-s04':
            ops_require(is_master(), 'Only the Master Admin can load the DEMO-S04 scenario.');
            if ($method === 'POST' && function_exists('seed_s04_load')) {
                try {
                    $r = seed_s04_load();
                    $pass = count(array_filter($r['dashboard'], fn($d) => $d[1])); $tot = count($r['dashboard']);
                    flash('DEMO-S04 marketplace lifecycle loaded — ' . $pass . '/' . $tot . ' checks pass' . ($r['allpass'] ? ' (ALL PASS).' : '.')
                        . ' Client login s04.tech@demo.test (password demo12345, /portal/login).', $r['allpass'] ? 'success' : 'warning');
                } catch (Throwable $e) { flash('Could not load DEMO-S04: ' . $e->getMessage(), 'error'); }
            }
            redirect('/settings'); return true;
        case $route === 'seed-scenario-s04-remove':
            ops_require(is_master(), 'Only the Master Admin can remove the DEMO-S04 scenario.');
            if ($method === 'POST' && function_exists('seed_s04_remove')) flash('DEMO-S04 marketplace lifecycle removed — ' . (int)seed_s04_remove() . ' records deleted.');
            redirect('/settings'); return true;
        case $route === 'seed-scenario-s05':
            ops_require(is_master(), 'Only the Master Admin can load the DEMO-S05 scenario.');
            if ($method === 'POST' && function_exists('seed_s05_load')) {
                try {
                    $r = seed_s05_load();
                    $pass = count(array_filter($r['dashboard'], fn($d) => $d[1])); $tot = count($r['dashboard']);
                    flash('DEMO-S05 convergence & reconciliation loaded — ' . $pass . '/' . $tot . ' checks pass' . ($r['allpass'] ? ' (ALL PASS).' : '.')
                        . ' See it at /revenue-reconciliation, /cost-reconciliation and /candidate-pool.', $r['allpass'] ? 'success' : 'warning');
                } catch (Throwable $e) { flash('Could not load DEMO-S05: ' . $e->getMessage(), 'error'); }
            }
            redirect('/settings'); return true;
        case $route === 'seed-scenario-s05-remove':
            ops_require(is_master(), 'Only the Master Admin can remove the DEMO-S05 scenario.');
            if ($method === 'POST' && function_exists('seed_s05_remove')) flash('DEMO-S05 convergence & reconciliation removed — ' . (int)seed_s05_remove() . ' records deleted.');
            redirect('/settings'); return true;
        case $route === 'welcome':               // Guided getting-started welcome (mode-aware)
            return ops_welcome($method);
        case $route === 'install-mode-set':
            ops_require(is_master(), 'Only the Master Admin can change the install mode.');
            if ($method === 'POST' && function_exists('install_mode_set')) {
                if (install_mode_set($_POST['install_mode'] ?? '')) flash('Install mode set to “' . install_mode_label() . '”.');
                else flash('That is not a valid install mode.', 'error');
            }
            redirect('/settings'); return true;
        case $route === 'seed-scenario-s06':
            ops_require(is_master(), 'Only the Master Admin can load the DEMO-S06 scenario.');
            if ($method === 'POST' && function_exists('seed_s06_load')) {
                try {
                    $r = seed_s06_load();
                    $pass = count(array_filter($r['dashboard'], fn($d) => $d[1])); $tot = count($r['dashboard']);
                    flash('DEMO-S06 gap-closure showcase loaded — ' . $pass . '/' . $tot . ' checks pass' . ($r['allpass'] ? ' (ALL PASS).' : '.')
                        . ' See it at /candidate (the linked person), /connect-requirements, /billable-events.', $r['allpass'] ? 'success' : 'warning');
                } catch (Throwable $e) { flash('Could not load DEMO-S06: ' . $e->getMessage(), 'error'); }
            }
            redirect('/settings'); return true;
        case $route === 'seed-scenario-s06-remove':
            ops_require(is_master(), 'Only the Master Admin can remove the DEMO-S06 scenario.');
            if ($method === 'POST' && function_exists('seed_s06_remove')) flash('DEMO-S06 gap-closure showcase removed — ' . (int)seed_s06_remove() . ' records deleted.');
            redirect('/settings'); return true;
        case $route === 'trace-thread':
            ops_require(is_master(), 'Only the Master Admin can build the traceability thread.');
            if ($method === 'POST' && function_exists('trace_seed')) {
                $res = trace_seed(true);   // always rebuild fresh, so the run is repeatable
                if (empty($res['ok'])) flash('The traceability thread stopped: ' . ($res['error'] ?? 'unknown'), 'error');
                view('ops/trace_thread', ['res' => $res]); return true;
            }
            redirect('/settings'); return true;
        case $route === 'trace-thread-remove':
            ops_require(is_master(), 'Only the Master Admin can remove the traceability thread.');
            if ($method === 'POST' && function_exists('trace_seed_remove')) {
                $r = trace_seed_remove();
                flash('Traceability thread removed — ' . (int)($r['deleted'] ?? 0) . ' records deleted.');
            }
            redirect('/settings'); return true;
        case $route === 'trace-audit':
            ops_require(is_master(), 'Only the Master Admin can build the audit thread.');
            if ($method === 'POST' && function_exists('trace_audit_seed')) {
                $res = trace_audit_seed(true);
                if (empty($res['ok'])) flash('The audit thread stopped: ' . ($res['error'] ?? 'unknown'), 'error');
                view('ops/trace_thread', ['res' => $res,
                    'title' => 'Audit & compliance thread',
                    'intro' => 'One compliance chain, and the accreditation gates — checked link by link and gate by gate.',
                    'bandText' => 'A corrective action ran from an audit finding, a nonconformity and a complaint; and every accreditation gate below was fired on purpose and blocked as it should.',
                    'removeNote' => 'Takes out the audit, finding, nonconformity, complaint, corrective actions, review and the test engineer/instrument it created — nothing else.',
                    'removeAction' => '/trace-audit-remove',
                    'links' => [
                        'audit'      => ['/internal-audit?id=',    'Internal audit'],
                        'ncr'        => ['/nonconformity?id=',     'Nonconformity'],
                        'complaint'  => ['/complaint?id=',         'Complaint'],
                        'capa_audit' => ['/capa?id=',              'Corrective action'],
                        'review'     => ['/management-review?id=', 'Management review'],
                    ]]);
                return true;
            }
            redirect('/settings'); return true;
        case $route === 'trace-audit-remove':
            ops_require(is_master(), 'Only the Master Admin can remove the audit thread.');
            if ($method === 'POST' && function_exists('trace_audit_remove')) {
                $r = trace_audit_remove();
                flash('Audit thread removed — ' . (int)($r['deleted'] ?? 0) . ' records deleted.');
            }
            redirect('/settings'); return true;
        case $route === 'boss-renew':
            ops_boss_renew(); return true;
        case $route === 'attendance-recon':
            ops_attendance_recon(); return true;
        case $route === 'users' || $route === 'user-new' || $route === 'user-edit':
            ops_users($route, $method); return true;
        case $route === 'change-password':
            ops_change_password($method); return true;
        case $route === 'two-factor':
            ops_two_factor($method); return true;
        case $route === 'compliance':
            ops_compliance($method); return true;
        case $route === 'incidents' || $route === 'incident' || $route === 'incident-new' || $route === 'incident-edit'
             || $route === 'incident-report':
            ops_incidents($route, $method); return true;
        case $route === 'data-requests' || $route === 'person-data' || $route === 'person-erase'
             || $route === 'candidate-erase':
            ops_data_requests($route, $method); return true;
        case $route === 'consents' || $route === 'consent-add' || $route === 'consent-withdraw':
            ops_consents($route, $method); return true;
        case $route === 'owner':                                     // calm owner landing (modules + marketplace switches)
            return ops_owner_home($method);
        case $route === 'marketplace-toggle':                        // one-tap Marketplace on/off
            return ops_marketplace_toggle($method);
        case $route === 'super-admin' || $route === 'control-panel':
            return ops_super_admin($method);
        case $route === 'platform-setup':   // Super-Admin: platform e-mail, payment check, go-live checklist
            return ops_platform_setup($method);
        case $route === 'gst-invoices':     // Super-Admin: every GST tax invoice issued, CSV for the return, buyer corrections
            return ops_gst_invoices($method);
        case $route === 'companies':   // Super-Admin: cross-company console (add/plan/seats/modules/suspend/login-as)
            return ops_saas_admin($route, $method);
        case $route === 'subscription' || $route === 'subscription-order' || $route === 'subscription-verify' || $route === 'subscription-invoice':
            return ops_saas_subscription($route, $method);   // a company's own self-service plan / à-la-carte buy
        case $route === 'pricing-usage':                     // Super-Admin: module/seat prices, AI allowance & top-up, per-workspace usage
            return ops_pricing_usage($method);
        case $route === 'ai-topup-order' || $route === 'ai-topup-verify':   // customer buys extra AI actions (Razorpay)
            return ops_ai_topup($route, $method);
        case $route === 'marketplace-plans':   // Super-Admin: marketplace subscription plans & limits
            return ops_mkt_plans($method);
        case $route === 'marketplace-escrow':  // Marketplace desk: escrow holds (hold → release/refund)
            return ops_mkt_escrow($method);
        case $route === 'compliance-rules':    // Super-Admin: versioned tax rules + fee-rule engine
            return ops_mkt_rules($method);
        case $route === 'financial-control':   // Marketplace desk: GMV vs revenue vs provider-cost dashboard
            return ops_mkt_ledger($method);
        case $route === 'feature-gates':       // Super-Admin: OFF/TEST/LIVE rollout per feature
            return ops_mkt_gates($method);
        case $route === 'tenants' || $route === 'tenant-enable' || $route === 'tenant-add'
             || $route === 'tenant-status' || $route === 'tenant-remove'
             || $route === 'cpanel-save' || $route === 'cpanel-test' || $route === 'db-selfcreate-test'
             || $route === 'tenant-request-approve' || $route === 'tenant-request-reject'
             || $route === 'tenant-request-provisioned' || $route === 'workspace-signup-toggle':
            ops_tenants($route, $method); return true;
        case $route === 'billing' || $route === 'billing-config' || $route === 'billing-order'
             || $route === 'billing-verify':
            ops_billing($route, $method); return true;
        case $route === 'issue-licence' || $route === 'issue-licence-new' || $route === 'issue-licence-reissue':
            ops_licence_issue($route, $method); return true;
        case $route === 'privacy':
            view('ops/privacy', ['notice'=>privacy_notice_text(), 'g'=>grievance_officer()]); return true;
        case $route === 'user-unlock':
            ops_user_unlock($method); return true;
        case $route === 'user-retire':
            ops_user_retire($method); return true;
        case $route === 'user-2fa-reset':
            ops_user_twofa_reset($method); return true;
        case $route === 'complaints' || $route === 'complaint' || strncmp($route, 'complaint-', 10) === 0:
            return ops_complaints($route, $method);
        case $route === 'evidence-review' || $route === 'evidence-reviewed'
             || $route === 'site-checkin' || $route === 'checkin-photo' || $route === 'checkin-settings'
             || $route === 'punch':
            return ops_trust($route, $method);
        case in_array($route, ['portal-request-vendor', 'portal-request-file', 'portal-request-product'], true):
            return function_exists('ops_portal_request_extra') ? ops_portal_request_extra($route, $method) : false;
        case $route === 'portal-users' || $route === 'portal-user-toggle'
             || $route === 'portal-user-reinvite' || $route === 'portal-settings'
             || $route === 'portal-request' || $route === 'portal-user-perms':
            return ops_portal_admin($route, $method);
        case $route === 'vendor-users' || $route === 'vendor-user-toggle'
             || $route === 'vendor-user-reinvite' || $route === 'vendor-settings'
             || $route === 'vendor-share':
            return ops_cvp_vendor_admin($route, $method);
        case $route === 'data-control' || $route === 'data-check-run'
             || $route === 'sw-validation-add' || strncmp($route, 'failure-', 8) === 0:
            return ops_datacontrol($route, $method);
        case $route === 'report-reviews' || $route === 'report-ack':
            return ops_report_reviews($route, $method);
        case $route === 'packs-save':
            ops_require(is_master() || can('settings.manage'), 'Only an administrator can change industry packs.');
            if ($method === 'POST') {
                packs_save(implode(',', (array)($_POST['packs'] ?? [])));
                flash(packs_enabled(true)
                    ? 'Industry packs saved: ' . implode(', ', packs_enabled()) . '. Their rules are live from the next screen.'
                    : 'All industry packs are off. The registers stay; no specialist gate will fire.');
            }
            redirect('/settings');
        // Not gated by a module: choosing which columns you see is a preference
        // on whatever register you were already allowed to open.
        case $route === 'dt-columns':
            return ops_dt_columns($route, $method);
        // Not gated by a module either: it searches only the registers the
        // person can already open, and queries nothing else.
        case $route === 'search':
            return ops_search($route, $method);
        // Everything about one customer, on one screen.
        case $route === 'customer' || $route === 'customer-parent':
            return ops_customer360($route, $method);
        // The thread from enquiry to payment, and where it is cut.
        case $route === 'trace' || $route === 'flow-gaps':
            return ops_chain($route, $method);
        // What to fix: the problems, what they cost, and the steps that close them.
        case $route === 'advisor':
            return ops_advisor($route, $method);
        // The books: invoices, money in, credit notes, the customer ledger.
        case in_array($route, ['invoices','invoice','invoice-print','invoice-new','invoice-line-add','invoice-line-delete',
                               'invoice-issue','invoice-cancel','invoice-set-branch','invoice-bill-to','to-bill','receipts','receipt','receipt-new',
                               'receipt-allocate','receipt-unallocate','credit-note-new','ledger','invoice-pay'], true):
            return ops_books($route, $method);
        case $route === 'pipelines' || strncmp($route, 'pipeline', 8) === 0:
            return ops_pipelines($route, $method);
        case $route === 'industry' || $route === 'industry-apply':
            return ops_industry($route, $method);
        // Advertising: what it cost, and what actually came back.
        case $route === 'adspro' || strncmp($route, 'adspro-', 7) === 0:
            return ops_adspro($route, $method);
        case $route === 'ads-roi':
            return ops_adsroi($route, $method);
        // Who arrived here from a sibling application, and who was turned away.
        case $route === 'licence' || $route === 'licence-save' || $route === 'licence-check' || $route === 'licence-pubkey':
            return ops_licence($route, $method);
        case $route === 'product-package' || $route === 'product-package-apply':   // Revamp P6 — product-package chooser
            return ops_product_package($route, $method);
        case $route === 'revenue-reconciliation':   // Revamp §29 — revenue reconciliation worklist (read-only)
            return ops_revrecon($method);
        case $route === 'cost-reconciliation':   // Revamp P8 — sub-contractor cost reconciliation worklist (read-only)
            return ops_costrecon($method);
        case $route === 'reimbursable-dedup':   // Revamp P8 — reimbursable double-count worklist + de-dup toggle
            return ops_reimbursable_dedup($method);
        case $route === 'vendor' || $route === 'signing-setup':
            ops_vendor($route, $method); return true;
        case $route === 'agreement':
            ops_agreement($route, $method); return true;
        case $route === 'company-profile':
            ops_company_profile($route, $method); return true;
        case $route === 'client-holds':
            return ops_client_holds($method);
        case $route === 'books-bridge' || $route === 'books-bridge-save' || $route === 'books-bridge-drain':
            return ops_books_bridge($route, $method);
        case $route === 'cforms' || $route === 'cform-def-save' || $route === 'cform-def-del':
            return ops_customforms($route, $method);
        case $route === 'cform' || $route === 'cform-new' || $route === 'cform-edit' || $route === 'cform-view'
             || $route === 'cform-save' || $route === 'cform-del':
            return ops_cform_records($route, $method);
        case strncmp($route, 'form-designer', 13) === 0:   // design forms: rename/reorder/hide/require + add/edit/delete fields & dropdowns
            return ops_form_designer($route, $method);
        case $route === 'ai-forms':                        // AI Form & Dropdown Builder — paste your process, review suggestions, apply
            return ops_ai_forms($method);
        case $route === 'workspace/setup' || strncmp($route, 'workspace/setup/', 16) === 0:   // Company Setup Cockpit (Phase 1 orchestrator)
            return ops_cockpit($route, $method);
        case $route === 'partner-geo' && $method === 'POST':
            return geofence_save_party($route, $method);
        case $route === 'job-geo' && $method === 'POST':
            return geofence_save_job($route, $method);
        case $route === 'contract':
            return ops_contract_360();
        case $route === 'contract-milestones' || $route === 'milestone-file':   // billing by milestones (owner, 12 Nov 2026)
            return ops_milestones($route, $method);
        case $route === 'quote-milestones' && $method === 'POST':
            return ops_milestones($route, $method);
        case $route === 'contract-edit' && $method === 'POST':
            return ops_contract_edit($method);
        case $route === 'contract-delete' && $method === 'POST':
            return ops_contract_delete($method);
        // Point 1 — a contract number typed wrongly can be corrected, and the
        // correction carries every call, job, invoice and engagement with it.
        case $route === 'contract-renumber' && $method === 'POST':
            return ops_contract_renumber($method);
        // Point 1 — "is this a duplicate?", answered while the number is being
        // typed rather than after the form has been submitted.
        case $route === 'contract-no-check':
            return ops_contract_no_check();
        // Point 3, the other direction — attach a work order that has no contract
        // or purchase order on it to the right one, in a click.
        case $route === 'call-link-commercial' && $method === 'POST':
            return ops_call_link_commercial($method);
        case $route === 'address-geo' && $method === 'POST':
            return geofence_save_address($route, $method);
        case $route === 'site-geo-capture' && $method === 'POST':
            return geofence_capture_site($route, $method);
        case $route === 'client-contacts':
            // JSON contacts for a client — feeds the requisition group "reports to"
            // picker (1c), so a client's own contacts are offered, not re-typed.
            header('Content-Type: application/json');
            $cid = (int)($_GET['id'] ?? 0);
            $rows = $cid ? ops_all("SELECT id, name, designation, mobile, email FROM partner_contacts WHERE partner_id=? ORDER BY is_primary DESC, name", [$cid]) : [];
            echo json_encode(array_map(fn($c) => ['id'=>(int)$c['id'], 'name'=>(string)$c['name'], 'designation'=>(string)$c['designation'], 'mobile'=>(string)$c['mobile'], 'email'=>(string)$c['email']], $rows));
            return true;
        case $route === 'timesheet':
            return ops_timesheet($route, $method);
        case $route === 'ratings' || $route === 'ratings-config':
            return ops_ratings($route, $method);
        case $route === 'rating-disputes':     // Review & Reputation — rating-integrity moderation desk
            return ops_rating_disputes($method);
        case $route === 'inspector-profile':
            return ops_inspector_profile($route, $method);
        case $route === 'sso':
            return ops_sso($route, $method);
        // Deals held at a stage until somebody with the authority agrees.
        case $route === 'approvals' || $route === 'approval-act' || $route === 'approval-lead-decide':
            return ops_approvals($route, $method);
        case strncmp($route, 'stage-gate', 10) === 0:
            return ops_stage_gates($route, $method);
        case $route === 'crm-dashboard':
            return ops_crmdash($route, $method);
        case in_array($route, ['sales-visit', 'site-visits', 'site-visit-card'], true):   // marketing site visits (owner, 7 Dec 2026)
            return ops_sales_visits($route, $method);
        case in_array($route, ['sales-lead', 'sales-log', 'sales-orders', 'sales-renewals', 'sales-targets', 'sales-settings'], true):   // plan 42 step C parts 2–3
            return ops_sales_more($route, $method);
        case in_array($route, ['sales-home', 'sales-today', 'sales-board', 'sales-dashboard'], true):   // plan 42 step C
            return ops_sales_simple($route, $method);
        case $route === 'contracts-to-register':                      // Accounts' own screen for won deals (no deal page needed)
            return ops_contracts_to_register($method);
        case $route === 'opportunities' || strncmp($route, 'opportunity', 11) === 0:
            return ops_opportunities($route, $method);
        case $route === 'leads' || strncmp($route, 'lead', 4) === 0:
            return ops_leads($route, $method);
        case $route === 'activities' || $route === 'activity-add':
            return ops_activity($route, $method);
        case $route === 'confidentiality' || strncmp($route, 'conf-', 5) === 0:
            return ops_confidentiality($route, $method);
        case $route === 'site-docs' || $route === 'site-docs-add' || $route === 'site-docs-delete':
            return ops_sitedocs($route, $method);
        case $route === 'ncr' || strncmp($route, 'ncr-', 4) === 0:
            return ops_ncr($route, $method);
        case $route === 'hold-points' || strncmp($route, 'hw-point', 8) === 0:
            return ops_hwpoints($route, $method);
        case $route === 'capa' || strncmp($route, 'capa-', 5) === 0:
            return ops_capa($route, $method);
        case $route === 'management-reviews' || $route === 'management-review'
             || $route === 'management-review-new' || strncmp($route, 'review-', 7) === 0:
            return ops_reviews($route, $method);
        // 'audit-log' is IDEMS's compliance trail and predates this module. It
        // is handled further down, so it has to be let past here — a prefix
        // match that quietly swallows an existing screen is a nasty way to
        // break something that was working.
        case ($route === 'internal-audits' || $route === 'internal-audit'
              || $route === 'internal-audit-new'
              || (strncmp($route, 'audit-', 6) === 0 && $route !== 'audit-log')):
            return ops_audits($route, $method);
        case $route === 'identity' || $route === 'agency-staff' || strncmp($route, 'iddoc-', 6) === 0:
            return ops_identity($route, $method);
        case $route === 'asset-register' || strncmp($route, 'asset-', 6) === 0:
            return ops_assets($route, $method);
        case $route === 'impartiality' || strncmp($route, 'imp-', 4) === 0:
            return ops_impartiality($route, $method);
        case $route === 'competence' || strncmp($route, 'auth-', 5) === 0 || $route === 'witness-add'
             || $route === 'cert-verify' || $route === 'credential-req-init':
            return ops_competence($route, $method);
        case strncmp($route, 'equip', 5) === 0 || $route === 'report-equip-add' || $route === 'report-equip-del':
            return ops_equipment($route, $method);
        case strncmp($route, 'sample', 6) === 0:
            return ops_samples($route, $method);
        case strncmp($route, 'method', 6) === 0:
            return ops_methods($route, $method);
        case strncmp($route, 'drule', 5) === 0:
            return ops_drules($route, $method);
        case strncmp($route, 'cdoc', 4) === 0:
            return ops_cdocs($route, $method);
        case strncmp($route, 'risk', 4) === 0:
            return ops_risks($route, $method);
        case strncmp($route, 'retention', 9) === 0:
            return ops_retention($route, $method);
        case strncmp($route, 'disclosure', 10) === 0:
            return ops_disclosure($route, $method);
        case strncmp($route, 'satisfaction', 12) === 0:
            return ops_satisfaction($route, $method);
        case $route === 'preflight':
            ops_preflight(); return true;
        case $route === 'settings':
            ops_settings($method); return true;
        case $route === 'backup':
            ops_backup($method); return true;
        case $route === 'access':
            ops_access($method); return true;
        case $route === 'who-can' || $route === 'who-can-person':
            return ops_whocan($route, $method);
        case $route === 'ai-settings':
            ops_ai_settings($method); return true;
        case $route === 'terminology':
            ops_terminology($method); return true;
        case $route === 'service-scope':
            return ops_services($route, $method);
        case $route === 'service-formats':
            return svc_report_admin($method);
        case $route === 'deputations':
            return ops_pdso($route, $method);
        case in_array($route, ['dep-relief-raise','dep-relief-decide','dep-relief-cover','dep-relief-cancel'], true):
            if (!function_exists('ops_dep_relief')) return false;
            ops_dep_relief($route, $method); return true;
        // Shared client autofill: primary contact + address for a picked customer,
        // used by the lead and opportunity forms (and anywhere else). Any signed-in
        // user may call it; it exposes only what is already on the client card.
        case $route === 'partner-contact':
            if (function_exists('ops_partner_contact')) { ops_partner_contact(); return true; }
            return false;
        case in_array($route, ['call-status','call-attrs','call-override','call-clar-new','call-clar-respond','call-clar-status'], true):
            return ops_tosrm_action($route, $method);
        case in_array($route, ['assign-hold','assign-accept','assign-reassign','assign-reschedule','assign-cancel','assign-noshow'], true):
            return ops_tosrm_job_action($route, $method);
        case in_array($route, ['job-ready-seed','job-ready-set','job-confirm','job-confirm-req'], true):
            return ops_tosrm_ready_action($route, $method);
        case $route === 'delay-add':
            return ops_tosrm_delay_action($route, $method);
        //  'schedule-register' (owner, 3 Dec 2026): the Register page, through the Capacity
        //  outlook's own handler and gate (ops_tosrm_admin) — no right of its own.
        case in_array($route, ['sla-targets','recurring','capacity-outlook','schedule-register'], true):
            return ops_tosrm_admin($route, $method);
        case $route === 'attend-mark':
            return ops_attend_action($route, $method);
        case $route === 'operations':
            return ops_operations_home($method);
        case in_array($route, ['sales','marketplace','quality','reporting','money','insights','directory','admin'], true):
            return ops_area_home($route, $method);
        case $route === 'ops-desk':
            // Merged into the Operations home (Backlog & registers tab). Kept as a
            // redirect so old links and bookmarks still land somewhere sensible.
            redirect('/operations#backlog');
            return true;
        case in_array($route, ['comm-add','assign-issue','xo-nudge'], true):
            return ops_tosrm_comm_action($route, $method);
        case in_array($route, ['dep-status','dep-check-seed','dep-check-set','dep-site-log','dep-site-log-close','dep-timesheet','dep-approval','dep-approval-status'], true):
            return ops_pdso_action($route, $method);
        case in_array($route, ['dep-manpower-add','dep-manpower-update','dep-manpower-del'], true):
            return ops_pdso_manpower($route, $method);
        case in_array($route, ['issues','departures','issue-classify','departure-new','departure-status','dispute-new','dispute-decide','issue-extend','extension-approve'], true):
            return ops_ncdca($route, $method);
        // Merged screens — one heading, one tab per module underneath.
        case $route === 'approval-rules':
            return ops_approval_rules($method);
        case $route === 'templates':
            return ops_templates($method);
        case $route === 'availability':
            ops_inspector_availability($method); return true;
        case $route === 'schedule':
            return ops_schedule_board($method);
        case $route === 'hierarchy':
            return ops_hierarchy_screen($method);
        case $route === 'org-template':
            return ops_org_template();
        case $route === 'reset-data':
            ops_reset_data($method); return true;
        case $route === 'job-unlock':
            ops_job_unlock($method); return true;
        case $route === 'job-reopen':            //  owner, 6 Dec 2026 (J) — a CLOSED deputation
            ops_job_reopen($method); return true;
        case $route === 'mis':
            ops_mis($method); return true;
        case $route === 'cost-run':
            ops_cost_run($method); return true;
        case $route === 'call-profit':
            // What each inspection made, for the branch manager and the managers
            // under them. Same figures as every other screen — one function.
            ops_call_profit(); return true;
        case $route === 'sbu-pl':
            ops_sbu_pl(); return true;
        case $route === 'duplicates':
            ops_dedupe($method); return true;
        case $route === 'partner-import':
            ops_partner_import($method); return true;
        case $route === 'partner-template':
            return ops_partner_template();
        case $route === 'contract-overrides' || $route === 'contract-override':
            return ops_contract_overrides($route, $method);
        case $route === 'contract-openings':
            return ops_contract_openings();
        case $route === 'contract-open':
            return ops_contract_open($route, $method);
        case $route === 'work-norms':
            ops_work_norms($method); return true;
        case in_array($route, ['documents','document','document-new','document-edit','document-submit','document-finalize','document-delete','release-notes','document-ai-review','document-rn-flag','document-revise','document-reopen','document-next-stage'], true):
            return ops_idems_documents($route, $method);
        case in_array($route, ['vendors','vendor-profile','vendor-profile-save'], true):
            return ops_idems_vendors($route, $method);
        case $route === 'expediting':
            return ops_idems_expediting($route, $method);
        case $route === 'expediting-projects':
            return ops_idems_expediting_projects($route, $method);
        case $route === 'report-types' || $route === 'report-type-edit':
            return ops_idems_report_types($route, $method);
        case $route === 'report-builder' || $route === 'report-field-edit':
            return ops_idems_builder($route, $method);
        case $route === 'report-preview':        // Phase 3 §8 — persona preview of a report template
            return ops_template_preview($method);
        case $route === 'document-fill':
            return ops_idems_fill($route, $method);
        case $route === 'document-scope-from-qap':
            return ops_idems_scope_from_qap($method);
        case $route === 'document-approve':
            return ops_idems_approve($method);
        case $route === 'document-vet':
            return ops_idems_vet($method);
        case $route === 'document-vet-review':
            return ops_idems_vet_review($method);
        case $route === 'vetting-checklist':
            return ops_idems_vetting_checklist($method);
        case $route === 'approver-map':
            return ops_idems_approver_map($method);
        case $route === 'idems-approval-rules' || $route === 'idems-approval-rule-edit':
            return ops_idems_approval_rules($route, $method);
        case $route === 'report-file':
            return ops_idems_file($method);
        case $route === 'document-pdf':
            return ops_idems_pdf($method);
        case $route === 'document-timestamp':
            return ops_idems_timestamp($method);
        case $route === 'my-signature':
            return ops_idems_my_signature($method);
        case $route === 'my-declaration':          // V69 — the person's own impartiality declaration
            return ops_my_declaration($method);
        case $route === 'document-docx':
            return ops_idems_docx($method);
        case $route === 'report-type-preview':
            return ops_idems_type_preview();
        case $route === 'report-template-preview':
            return ops_idems_template_preview();
        case $route === 'report-templates' || $route === 'report-template-edit' || $route === 'report-template-download':
            return ops_idems_templates($route, $method);
        case $route === 'report-form-from-template':
            return ops_idems_form_from_template($method);
        case $route === 'report-autoform':
            return ops_idems_autoform($method);
        case in_array($route, ['endorsements','endorsement','endorsement-new','endorsement-edit','endorsement-submit','endorsement-approve','endorsement-delete','endorsement-file'], true):
            return ops_idems_endorsements($route, $method);
        case $route === 'endorsement-cert':
            return ops_idems_endorse_cert($method);
        case $route === 'writing-assistant':
            return ops_idems_writing($method);
        case $route === 'document-polish-text':
            return ops_idems_polish_text($method);
        case $route === 'document-writeup':
            return ops_idems_writeup($method);
        case $route === 'phrase-library' || $route === 'phrase-edit':
            return ops_idems_phrases($route, $method);
        case $route === 'learning':
            return ops_idems_learning($method);
        case $route === 'document-smart':
            return ops_idems_smart($method);
        case $route === 'document-release-note':
            return ops_idems_release_note($method);
        case $route === 'document-review':
            return ops_idems_review($route, $method);
        case $route === 'document-evidence':
            return ops_idems_evidence($method);
        case $route === 'irn-rules':
            return ops_idems_numbering($method);
        case $route === 'audit-log':
            return ops_idems_audit($method);
        case $route === 'notifications':
            return ops_notifications($method);
        case $route === 'integrations':
            return ops_integrations($method);
        case $route === 'system-status':
            return ops_system_status($method);
        case $route === 'tasks':               // Phase 3 §26 — my persisted tasks
            return ops_tasks($method);
        case $route === 'billable-invoice' || $route === 'job-billing' || $route === 'contract-billing':   // universal man-day / man-month billing
            return ops_billunits($route, $method);
        case $route === 'billable-events' || strncmp($route, 'billable-', 9) === 0:   // Revamp P4 — Billable Event ledger
            return ops_billable($route, $method);
        case $route === 'connect-taxonomy':    // Connect K0 — marketplace industry taxonomy (read-only)
            return ops_connect_taxonomy($method);
        case $route === 'connect-taxonomy-admin': // Connect K0+ — universal taxonomy graph admin (CRUD)
            return ops_connect_taxonomy_admin($method);
        case $route === 'connect-qualifications': // Connect K13 / #2 — qualification & role taxonomy (ITI→MBA, read-only)
            return ops_connect_qualifications($method);
        case $route === 'connect-verify':       // Connect K14 / #3 — verification & moderation desk
            return ops_connect_verify($method);
        case $route === 'connect-identity':     // Connect K0+ — unified professional identity (link inspector ↔ marketplace pro)
            return ops_connect_identity($method);
        case $route === 'connect-source':       // Connect K0+ — inspection request → unified manpower sourcing (rank + controlled assign)
            return ops_connect_source($method);
        case $route === 'connect-match-weights': // Connect K0+ — admin-tunable matching weights (§23)
            return ops_connect_match_weights($method);
        case $route === 'connect-messages':     // Connect K15 / #4 — in-app messaging (staff desk)
            return ops_connect_messages($method);
        case $route === 'connect-channels':     // Connect K16 / #5 — WhatsApp/SMS/email channel desk
            return ops_connect_channels($method);
        case $route === 'connect-bench':        // Connect K18 / #7 — agency bench workspace
            return ops_connect_bench($method);
        case $route === 'connect-analytics':    // Connect K19 / #8 — labour-market analytics (read-only)
            return ops_connect_analytics($method);
        case $route === 'passport-share':      // Connect K1 — get/copy a professional's public passport link + QR
            return ops_connect_passport_share($method);
        case $route === 'connect-requirements': // Connect K2a — manpower marketplace board (post + list)
            return ops_connect_requirements($route, $method);
        case $route === 'connect-requirement':  // Connect K2a — one requirement (applications + lifecycle)
            return ops_connect_requirement($method);
        case $route === 'connect-voucher-file': // Connect K21 — serve a voucher's supporting document (desk)
            return ops_connect_voucher_file();
        case $route === 'connect-concierge':    // Connect K4 — guided requirement builder
            return ops_connect_concierge($method);
        case $route === 'connect-talent':       // Connect A3 — talent search over the shared professional pool
            return ops_connect_talent($method);
        case $route === 'connect-orgs':         // Connect B0 — organisation accounts (master-only)
            return ops_connect_orgs($method);
        case $route === 'access-requests':     // Batch 3 · Q26 — people asking to join an organisation we already hold
            return ops_connect_access_requests($method);
        case $route === 'connect-capabilities': // Connect — company business capabilities (master-only)
            return ops_connect_capabilities($method);
        case $route === 'command-centre':      // Phase 3 §20 — management state-of-the-business board
            return ops_command_centre($method);
        case $route === 'entity-360':          // Phase 3 §49 — uniform 360 shell for any entity
            return ops_entity_360($method);
        case $route === 'attendance-review':   // Phase 3 §35 — coordinator/manager attendance review
            return ops_attendance_review($method);
        case $route === 'report-approve':
            ops_report_approve($method); return true;
        case $route === 'office-finance':
            ops_office_finance(); return true;
        case $route === 'masters':
            //  Owner, 7 Dec 2026: the Masters page is the Masters view tick (was: any coordinator-level title).
            ops_require(is_master() || can('mod.masters.view'), 'Opening Masters needs the Masters view tick (Who can do what).');
            view('ops/masters', ['masters' => ops_masters()]); return true;
        case $route === 'lookups' || $route === 'lookup' || $route === 'custom-fields':
            lk_admin($route, $method); return true;
        case $route === 'quick-add':
            ops_quick_add(); return true;
        // §b — what is still missing from a party's master record, so the call
        // form can say so while the client is still on the phone.
        case $route === 'partner-gaps':
            header('Content-Type: application/json');
            $pid = (int)($_GET['id'] ?? 0);
            $role = ($_GET['role'] ?? 'client') === 'site' ? 'site' : 'client';
            $p = $pid ? ops_one("SELECT COALESCE(NULLIF(display_name,''), legal_name) nm FROM business_partners WHERE id=?", [$pid]) : null;
            echo json_encode([
                'name'    => $p ? (string)$p['nm'] : '',
                'missing' => partner_missing($pid, $role),
                'url'     => $pid ? '/partner-edit?id=' . $pid : '',
            ]);
            return true;
        case $route === 'partner-meta':
            header('Content-Type: application/json');
            $r = ops_one("SELECT inspection_types FROM business_partners WHERE id=?", [(int)($_GET['id'] ?? 0)]);
            echo json_encode(['inspection_types' => ($r && $r['inspection_types'] !== '') ? explode(',', $r['inspection_types']) : []]);
            return true;
        // §a.i — the quotations this client has that a call may be raised against.
        case $route === 'client-quotes':
            header('Content-Type: application/json');
            $out = [];
            foreach (call_quotes_for_client((int)($_GET['id'] ?? 0), (int)($_GET['keep'] ?? 0)) as $q) {
                $out[] = [
                    'id' => (int)$q['id'],
                    'label' => (!empty($q['kept']) ? 'Linked now: ' : '') . $q['quote_no'] . ((int)$q['rev'] > 0 ? ' R' . (int)$q['rev'] : '')
                             . (!empty($q['kept']) && empty($q['is_current']) ? ' (an earlier revision)' : '')
                             . ' · ' . fmoney($q['total_amount'])
                             . ' · ' . (lk_options_or('quote_status', QUOTE_STATUS)[$q['status']] ?? $q['status'])
                             . ($q['subject'] ? ' — ' . mb_substr($q['subject'], 0, 40) : ''),
                    'contract_number' => (string)$q['contract_number'],
                ];
            }
            echo json_encode($out); return true;
        // §a.ii, §a.iv — the quote's own terms and its line items, so the call
        // inherits what was sold instead of the coordinator re-typing it.
        case $route === 'quote-context':
            header('Content-Type: application/json');
            $ctx = call_quote_context((int)($_GET['id'] ?? 0));
            if (!$ctx) { echo json_encode(null); return true; }
            $q = $ctx['quote'];
            $qbu = function_exists('quote_business_unit') ? quote_business_unit((int)$q['id']) : ['unit' => (string)$q['sbu'], 'units' => []];
            $lines = [];
            foreach ($ctx['lines'] as $l) {
                $lines[] = [
                    'id' => (int)$l['id'],
                    'label' => '#' . ((int)$l['line_no'] + 1) . ' · '
                        . (lk_options_or('inspection_type', INSPECTION_TYPES)[$l['service_type']] ?? $l['service_type'])
                        . ($l['description'] ? ' — ' . mb_substr($l['description'], 0, 40) : '')
                        . ' · ' . rtrim(rtrim(nf((float)$l['qty'], 2), '0'), '.') . ' '
                        . (lk_options_or('charge_unit', CHARGE_UNITS)[$l['unit']] ?? $l['unit'])
                        . ' @ ' . fmoney($l['rate']),
                    'sbu' => (string)$l['sbu'], 'service_type' => (string)$l['service_type'],
                    'activity_id' => (int)($l['activity_id'] ?? 0), 'office_id' => (int)($l['office_id'] ?? 0),
                    'amount' => (float)$l['amount'], 'unit' => (string)$l['unit'],
                    // §13 / §g — the call prices off the line's RATE and its own
                    // quantity, not off the line total, which covers the whole order.
                    'rate' => (float)$l['rate'], 'qty' => (float)$l['qty'],
                ];
            }
            echo json_encode([
                'contract_number'  => (string)$q['contract_number'],
                'sbu'              => (string)$q['sbu'],
                //  Owner, 29 Nov 2026 — the unit of its line items when the quotation's own box is empty.
                'unit'             => $qbu['unit'],
                'units_label'      => implode(' and ', array_map(fn($u) => lk_options_or('sbu', OPS_SBUS)[$u] ?? $u, $qbu['units'])),
                'billing_address_id' => function_exists('custid_default_location') ? custid_default_location((int)($q['client_id'] ?? 0), (int)$q['id'], (string)$q['contract_number']) : 0,
                'office_id'        => (int)($q['office_id'] ?? 0),
                'product_category' => (string)($q['product_category'] ?? ''),
                'inspection_types' => array_values(array_filter(explode(',', (string)($q['inspection_types'] ?? '')))),
                'total_amount'     => (float)$q['subtotal'],   // ex-GST: what is billable
                'payment_terms'    => (string)($q['payment_terms'] ?? ''),
                //  Owner, 29 Nov 2026 (Q-5 "If available in quote yes"): the vendor on the quotation
                //  — its own box, else the vendor of its one vendor site.
                'vendor_id'        => $qv = (int)($q['vendor_id'] ?? 0) ?: (int)(ops_val("SELECT vendor_id FROM quote_locations WHERE quote_id=? AND COALESCE(vendor_id,0)>0 ORDER BY sort_order, id LIMIT 1", [(int)$q['id']]) ?: 0),
                'vendor_label'     => $qv ? (string)(ops_val("SELECT COALESCE(NULLIF(display_name,''), legal_name) FROM business_partners WHERE id=?", [$qv]) ?: '') : '',
                'vendor_office_id' => $qv ? (int)(ops_val("SELECT home_branch_id FROM business_partners WHERE id=?", [$qv]) ?: 0) : 0,
                'lines'            => $lines,
            ]);
            return true;
        case $route === 'partner-sites':
            header('Content-Type: application/json');
            // A site address is contact detail, so the office boundary applies.
            // The client picker feeding this is already office-scoped, so the
            // normal path is untouched — this closes the hand-typed URL behind it.
            if (!partner_readable((int)($_GET['id'] ?? 0))) { echo json_encode([]); return true; }
            $out = [];
            if (function_exists('addr_migrate')) addr_migrate();
            foreach (ops_all("SELECT * FROM partner_addresses WHERE partner_id=? ORDER BY is_primary DESC, id", [(int)($_GET['id'] ?? 0)]) as $a) {
                //  The site is named with its own boxes (village, town, city …) — owner, 29 Nov 2026.
                $where = function_exists('addr_text') ? addr_text(['village' => $a['village'] ?? '', 'town_village' => $a['town_village'] ?? '', 'city' => $a['city'] ?? '', 'district' => $a['district'] ?? '', 'state' => $a['state'] ?? ''])
                       : implode(', ', array_filter([$a['town_village'], $a['district'], $a['city'], $a['state']]));
                $lbl = trim(($a['label'] ?: (lk_options_or('address_type', ADDRESS_TYPES)[$a['address_type']] ?? $a['address_type'])) . ' — ' . $where, ' —');
                $out[] = ['id' => (int)$a['id'], 'label' => $lbl];
            }
            echo json_encode($out); return true;
        case $route === 'partner-pos':
            header('Content-Type: application/json');
            // A purchase order is commercial detail — the same boundary.
            if (!partner_readable((int)($_GET['id'] ?? 0))) { echo json_encode([]); return true; }
            $out = [];
            foreach (ops_all("SELECT id, po_number, po_type, value FROM partner_purchase_orders WHERE partner_id=? ORDER BY id DESC", [(int)($_GET['id'] ?? 0)]) as $o) {
                $hasLines = (int)ops_val("SELECT COUNT(*) FROM po_line_items WHERE purchase_order_id=?", [$o['id']]);
                // How many lines an order carries decides whether the next
                // dropdown will have anything in it, so it is said here rather
                // than discovered by picking the order and finding it empty.
                $out[] = ['id' => (int)$o['id'],
                          'label' => ($o['po_number'] ?: 'Open order') . ' (' . (lk_options_or('po_type', PO_TYPES)[$o['po_type']] ?? $o['po_type']) . ')'
                                   . ' · ' . ($hasLines ? $hasLines . ' line(s)' : 'no line items'),
                          'lines' => $hasLines];
            }
            echo json_encode($out); return true;
        case $route === 'sched-preview':
            // The dates, the end date and who is free — worked out on the server
            // so the holiday rules exist in exactly one place.
            return ops_sched_preview();
        case $route === 'po-lines':
            header('Content-Type: application/json');
            $poId = (int)($_GET['id'] ?? 0);
            $out = [];
            foreach (ops_all("SELECT id, description, quantity, consumed, item_type, rate FROM po_line_items WHERE purchase_order_id=? ORDER BY id", [$poId]) as $l) {
                $bal = (float)$l['quantity'] - (float)$l['consumed'];
                // §l — the rate and the unit come back too, so the call can price
                // itself off the order rather than off somebody's memory, and the
                // balance is there to be checked against what is being asked for.
                $out[] = [
                    'id'    => (int)$l['id'],
                    'label' => $l['description'] . ' — bal ' . $bal . ' ' . (lk_options_or('charge_unit', PO_ITEM_TYPES)[$l['item_type']] ?? ''),
                    'rate'  => $l['rate'] === null ? null : (float)$l['rate'],
                    'unit'  => (string)$l['item_type'],
                    'balance' => $bal,
                ];
            }
            // An empty dropdown and a broken dropdown look identical, and the
            // person in front of it cannot tell which they are looking at. So
            // when there is nothing to offer, say why and say where the fix is —
            // usually the quotation this order answers, whose lines have simply
            // never been taken across.
            echo json_encode(['lines' => $out, 'hint' => $out ? null : po_empty_hint($poId)]);
            return true;
    }
    return false;
}

// ---------------------------------------------------------------------------
//  Why the line-item list is empty
//
//  Three different situations look identical from the call form — the order is
//  a lump-sum one that was never meant to have lines, the order came from a
//  quotation whose lines were never taken across, or nobody has typed them yet.
//  Only the second one is a mistake, and it is the common one. Naming which is
//  which, with the link to the screen that fixes it, turns a dead dropdown into
//  a task somebody can finish.
// ---------------------------------------------------------------------------
function po_empty_hint($poId) {
    $poId = (int)$poId;
    if (!$poId) return null;
    $po = ops_one("SELECT * FROM partner_purchase_orders WHERE id=?", [$poId]);
    if (!$po) return null;
    $url = '/po?id=' . $poId;

    // The quotation this order answers, if it named one and that quotation has
    // lines waiting. This is the case worth shouting about.
    $qid = (int)($po['quotation_id'] ?? 0);
    if ($qid) {
        $q = ops_one("SELECT quote_no, rev FROM quotations WHERE id=?", [$qid]);
        $n  = (int)ops_val("SELECT COUNT(*) FROM quote_lines WHERE quote_id=?", [$qid]);
        if ($q && $n) return [
            'text' => 'This order came from ' . $q['quote_no'] . ((int)$q['rev'] ? ' R' . (int)$q['rev'] : '')
                    . ', which has ' . $n . ' line item(s) that have never been taken across. '
                    . 'Open the order and pull them through — then they appear here.',
            'url' => $url, 'link' => 'Open the order'];
    }

    // No quotation named, but the client has one with lines on it — offer that,
    // because re-typing twelve lines that already exist is how the order and the
    // quotation end up disagreeing.
    $cand = ops_one("SELECT q.quote_no, q.rev, COUNT(l.id) n
                     FROM quotations q JOIN quote_lines l ON l.quote_id=q.id
                     WHERE q.client_id=? AND q.is_current=1 AND q.status NOT IN ('LOST','REJECTED')
                     GROUP BY q.id ORDER BY (q.status='ACCEPTED') DESC, q.id DESC",
                    [(int)$po['partner_id']]);
    if ($cand) return [
        'text' => 'This order has no line items yet. ' . $cand['quote_no']
                . ((int)$cand['rev'] ? ' R' . (int)$cand['rev'] : '') . ' for this ' . Tl('client')
                . ' has ' . (int)$cand['n'] . ' line(s) that can be copied straight onto it.',
        'url' => $url, 'link' => 'Open the order'];

    // A lump-sum order genuinely has nothing to track per line, and saying so
    // stops somebody hunting for a fault that is not there.
    if (($po['po_type'] ?? '') === 'REGULAR' && (float)($po['value'] ?? 0) > 0) return [
        'text' => 'This is a fixed-value order of ' . fmoney((float)$po['value'])
                . ' with no line items on it, so there is nothing to pick here. That is fine — '
                . 'the ' . Tl('call') . ' is priced on its own rate and quantity. Add line items to '
                . 'the order if you want the balance tracked.',
        'url' => $url, 'link' => 'Open the order'];

    return ['text' => 'This order has no line items on it yet. Add them on the order, or record the '
                    . 'order against its ' . Tl('quote') . ' and every quoted line is copied across.',
            'url' => $url, 'link' => 'Open the order'];
}

// Inline "+ Add new" from the New Call form. Returns JSON {ok,id,label}.
function ops_quick_add() {
    header('Content-Type: application/json');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !is_coordinator_level()) { echo json_encode(['ok' => false, 'error' => 'Not allowed']); return; }
    $pdo = db(); $kind = $_GET['kind'] ?? ''; $b = $_POST;
    $name = trim($b['name'] ?? '');
    if ($name === '') { echo json_encode(['ok' => false, 'error' => 'Enter a name.']); return; }
    try {
        //  Retired (owner, 18 Nov 2026 — one universal firm record, one form).
        //  No screen has used this cut-down box for a client or vendor since the
        //  "+ Add" links started opening the full Directory form; it is refused
        //  here so it cannot become a second way in with fewer checks.
        if (in_array($kind, ['client', 'vendor', 'both'], true)) {
            echo json_encode(['ok' => false, 'url' => '/partner-new?role=' . ($kind === 'vendor' ? 'is_vendor' : 'is_client'),
                'error' => 'Add a ' . Tl('client') . ' or ' . Tl('vendor') . ' on the full form (Directory → New), so it is checked once and never entered twice.']);
            return;
        }
        if ($kind === 'office') {
            // No duplicate branch offices — this "+ Add new" beside a dropdown only
            // needs an office id to select. If one with this name already exists,
            // return it instead of quietly creating a second (the same silent-insert
            // that produced the duplicates). Mirrors the 'agency' path below.
            $existId = (int) ops_val("SELECT id FROM offices WHERE LOWER(name)=LOWER(?) LIMIT 1", [$name]);
            if ($existId) { echo json_encode(['ok' => true, 'id' => $existId, 'label' => $name, 'existing' => true]); return; }
            $code = strtoupper(trim($b['code'] ?? '')) ?: strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $name), 0, 3));
            $pdo->prepare("INSERT INTO offices (code,name,city,coordinator_name,coordinator_email,manager_name,manager_email,is_ahmedabad) VALUES (?,?,?,?,?,?,?,0)")
                ->execute([$code, $name, $b['city'] ?? '', $b['coordinator_name'] ?? '', $b['coordinator_email'] ?? '', $b['manager_name'] ?? '', $b['manager_email'] ?? '']);
            echo json_encode(['ok' => true, 'id' => $pdo->lastInsertId(), 'label' => $name]);
            return;
        }
        if ($kind === 'agency') {
            // agency for candidates (sub-con / HR). Stored on subcons so it's reusable.
            $exists = ops_val("SELECT agency FROM subcons WHERE agency=? LIMIT 1", [$name]);
            if (!$exists) $pdo->prepare("INSERT INTO subcons (agency,active,created_at) VALUES (?,1,?)")->execute([$name, date('c')]);
            echo json_encode(['ok' => true, 'id' => $name, 'label' => $name]);
            return;
        }
        if ($kind === 'product') {
            $t = lk_type('product');
            if (!$t) { echo json_encode(['ok' => false, 'error' => 'No product list']); return; }
            $code = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $name), 0, 12));
            $id = lk_add_value($t['id'], null, $code, $name, 99);
            echo json_encode(['ok' => true, 'id' => $code ?: $id, 'label' => $name]);
            return;
        }
        if ($kind === 'activity') {
            // Self-heal the two lists this depends on, so "Add new activity" works
            // even on an install that shows Business Units from the shipped constant
            // but never registered them as editable lists. The activity list is a
            // CHILD of the business-unit list, so ensure the parent first.
            $sbu = lk_type('sbu');
            if (!$sbu && function_exists('lk_ensure_type_map') && defined('OPS_SBUS')) {
                lk_ensure_type_map('sbu', function_exists('TH') ? TH('sbu') : 'Business Unit', OPS_SBUS);
                $sbu = lk_type('sbu');
            }
            if (!$sbu) { echo json_encode(['ok' => false, 'error' => 'The ' . Tl('sbu') . ' list is not set up yet — open Masters → ' . Tlp('sbu') . ' once, then try again.']); return; }
            $t = lk_type('activity');
            if (!$t && function_exists('lk_add_type')) { lk_add_type('activity', 'Activity code', $sbu['id'], 0, 99); $t = lk_type('activity'); }
            if (!$t) { echo json_encode(['ok' => false, 'error' => 'Could not open the activity list.']); return; }
            $sbuCode = $b['sbu'] ?? '';
            if (trim((string)$sbuCode) === '') { echo json_encode(['ok' => false, 'error' => 'Pick a ' . Tl('sbu') . ' first.']); return; }
            $sbuVal = ops_one("SELECT * FROM lookup_values WHERE type_id=? AND (code=? OR id=?)", [$sbu['id'], $sbuCode, (int)$sbuCode]);
            // The picked business unit shows from the constant but has no lookup row
            // yet — seed the whole business-unit list from the constant, then retry.
            if (!$sbuVal && function_exists('lk_add_value') && defined('OPS_SBUS')) {
                $so = 0; foreach (OPS_SBUS as $sc => $sl) { if (!ops_one("SELECT id FROM lookup_values WHERE type_id=? AND code=?", [$sbu['id'], $sc])) lk_add_value($sbu['id'], null, (string)$sc, (string)$sl, $so); $so++; }
                $sbuVal = ops_one("SELECT * FROM lookup_values WHERE type_id=? AND (code=? OR id=?)", [$sbu['id'], $sbuCode, (int)$sbuCode]);
            }
            if (!$sbuVal) { echo json_encode(['ok' => false, 'error' => 'Pick a ' . Tl('sbu') . ' first.']); return; }
            $id = lk_add_value($t['id'], $sbuVal['id'], '', $name, 99);
            echo json_encode(['ok' => true, 'id' => $id, 'label' => $name, 'sbu' => $sbuCode]);
            return;
        }
        echo json_encode(['ok' => false, 'error' => 'Unknown type']);
    } catch (Throwable $e) {
        echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
}

// ---- Generic master handler ------------------------------------------------
//  Batch 3 (F4) — what would be WRONG about this row, in one sentence, or ''.
//  Asked by the master screen before it writes, and answerable on its own by
//  anything that wants to check. Only the agency cross-reference has a rule
//  today: it must point at a company that is really there, because a reference
//  to a record that is not there is how a report starts lying.
function master_row_problem($table, array $cols, array $vals) {
    if ($table !== 'agencies') return '';
    $pi = array_search('party_id', $cols, true);
    if ($pi === false) return '';
    $v = $vals[$pi] ?? null;
    if ($v === null || $v === '' || (int)$v === 0) return '';      // blank is valid: the mapping is optional
    if ((int)ops_val("SELECT COUNT(*) FROM business_partners WHERE id=?", [(int)$v]) === 0)
        return 'That company record no longer exists. Pick one from the list, or leave it blank.';
    return '';
}

//  Batch 3 (F8) — connecting an agency contract to a company record is an
//  identity statement, so it is recorded against that company. Nothing else in
//  the generic master screens is audited by this: it checks the table first.
function master_audit_agency_map($table, array $cols, array $vals, $rowId) {
    if ($table !== 'agencies') return;
    $pi = array_search('party_id', $cols, true); if ($pi === false) return;
    $pid = (int)($vals[$pi] ?? 0); if ($pid <= 0) return;
    $ni = array_search('name', $cols, true);
    partner_audit_created($pid, 'Agency contract "' . (string)($ni !== false ? $vals[$ni] : $rowId)
                              . '" was linked to this organisation');
}

function ops_master_handle($key, $cfg, $action, $method) {
    $pdo = db(); $table = $cfg['table'];
    if ($action === 'delete' && $method === 'POST') {
        $pdo->prepare("DELETE FROM $table WHERE id=?")->execute([(int)($_GET['id'] ?? 0)]);
        flash("{$cfg['label']}: record deleted.");
        redirect("/m/$key");
    }
    if (($action === 'new' || $action === 'edit') && $method === 'POST') {
        $b = $_POST; $cols = []; $vals = [];
        foreach ($cfg['fields'] as $f) {
            [$name, , $type] = $f;
            $v = $b[$name] ?? '';
            if ($type === 'check') $v = !empty($b[$name]) ? 1 : 0;
            elseif (($type === 'ref' || $type === 'money' || $type === 'number') && $v === '') $v = null;
            $cols[] = $name; $vals[] = $v;
        }
        //  Phase 6 · Batch 3 (F4) — a cross-reference must point at something.
        //  A dangling party_id is how a report starts lying; refused here rather
        //  than repaired later.
        $problem = master_row_problem($table, $cols, $vals);
        if ($problem !== '') { flash($problem, 'warning'); redirect("/m/$key"); }
        if ($action === 'edit') {
            $id = (int)($_GET['id'] ?? 0);
            $set = implode(',', array_map(fn($c) => "$c=?", $cols));
            $vals[] = $id;
            $pdo->prepare("UPDATE $table SET $set WHERE id=?")->execute($vals);
            custom_save($key, $id, $_POST);
            master_audit_agency_map($table, $cols, $vals, $id);
            flash("{$cfg['label']}: saved.");
        } else {
            $ph = implode(',', array_fill(0, count($cols), '?'));
            if (in_array('created_at', array_column($cfg['fields'], 0)) === false && column_exists($table, 'created_at')) {
                $cols[] = 'created_at'; $vals[] = date('c'); $ph .= ',?';
            }
            $pdo->prepare("INSERT INTO $table (" . implode(',', $cols) . ") VALUES ($ph)")->execute($vals);
            $newId = (int)$pdo->lastInsertId();
            custom_save($key, $newId, $_POST);
            master_audit_agency_map($table, $cols, $vals, $newId);
            flash("{$cfg['label']}: added.");
        }
        redirect("/m/$key");
    }
    if ($action === 'new') { view('ops/master_form', ['cfg' => $cfg, 'key' => $key, 'row' => null]); return; }
    if ($action === 'edit') {
        $row = ops_one("SELECT * FROM $table WHERE id=?", [(int)($_GET['id'] ?? 0)]);
        if (!$row) { http_response_code(404); view('notfound'); return; }
        view('ops/master_form', ['cfg' => $cfg, 'key' => $key, 'row' => $row]); return;
    }
    // list
    $q = trim($_GET['q'] ?? '');
    $rows = ops_all("SELECT * FROM $table ORDER BY {$cfg['order']}");
    if ($q !== '') {
        $rows = array_filter($rows, function($r) use ($q) {
            foreach ($r as $v) if (stripos((string)$v, $q) !== false) return true; return false;
        });
    }
    view('ops/master_list', ['cfg' => $cfg, 'key' => $key, 'rows' => $rows, 'q' => $q]);
}
function column_exists($table, $col) {
    try {
        if (db_driver() === 'sqlite') {
            foreach (db()->query("PRAGMA table_info($table)")->fetchAll() as $c) if ($c['name'] === $col) return true;
            return false;
        }
        $s = db()->prepare("SHOW COLUMNS FROM `$table` LIKE ?"); $s->execute([$col]); return (bool)$s->fetch();
    } catch (Throwable $e) { return false; }
}

// ---- Inspector master (dedicated: names, trade, multi-Business Unit, multi-skill, certs) ----
// A single uploaded certificate scan, stored as a base64 data URI (same as the
// rest of the app, so it works on hosting with no writable uploads folder).
function cert_file_from_upload($key) {
    if (empty($_FILES[$key]) || ($_FILES[$key]['error'] ?? 4) !== 0 || !is_uploaded_file($_FILES[$key]['tmp_name'])) return null;
    $bytes = @file_get_contents($_FILES[$key]['tmp_name']);
    if ($bytes === false || strlen($bytes) === 0 || strlen($bytes) > 12 * 1024 * 1024) return null;
    $mime = $_FILES[$key]['type'] ?: 'application/octet-stream';
    return ['name' => substr((string)$_FILES[$key]['name'], 0, 255), 'mime' => $mime,
            'data' => 'data:' . $mime . ';base64,' . base64_encode($bytes)];
}
function inspector_cert_add($inspectorId, $b, $fileKey = 'cert_file') {
    if ($inspectorId <= 0 || trim((string)($b['cert_name'] ?? '')) === '') return;
    $f = cert_file_from_upload($fileKey);
    db()->prepare("INSERT INTO inspector_certs (inspector_id,name,number,issued_date,valid_from,valid_to,status,is_mandatory,file_name,file_mime,file_data,updated_by,created_at)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)")
        ->execute([(int)$inspectorId, $b['cert_name'], $b['cert_number'] ?? '', $b['cert_issued'] ?? '',
                   $b['cert_valid_from'] ?? '', $b['cert_valid_to'] ?? '', 'VALID', empty($b['cert_mandatory']) ? 0 : 1,
                   $f['name'] ?? '', $f['mime'] ?? '', $f['data'] ?? null, user_name(current_user()), date('c')]);
}


//  The lookups the team-member form needs besides the row itself. Extracted so
//  the "this may be a duplicate" re-render shows the SAME form as the ordinary
//  one — a second, hand-copied variable list is how a re-rendered form quietly
//  loses its office dropdown six months later.
function inspector_form_extra_vars($ins = null) {
    return [
        'agencies'     => function_exists('agencies_list') ? agencies_list() : [],
        'personDocs'   => null,
        'personAssets' => null,
        'offices'      => ops_all("SELECT id, name FROM offices ORDER BY is_ahmedabad DESC, name"),
        'managers'     => ops_all("SELECT id, first_name, last_name, username, role FROM users WHERE is_active=1 ORDER BY first_name, last_name"),
        'expHeads'     => ops_all("SELECT * FROM expense_heads WHERE active=1 ORDER BY sort_order, id"),
        'travelModes'  => ops_all("SELECT * FROM travel_modes WHERE active=1 ORDER BY id"),
        'allowMap'     => ['HEAD' => [], 'MODE' => []],
    ];
}

function ops_inspectors($action, $method) {
    $pdo = db();
    // Serve a stored certificate scan.
    if ($action === 'cert-file') {
        $c = ops_one("SELECT file_name, file_mime, file_data FROM inspector_certs WHERE id=?", [(int)($_GET['id'] ?? 0)]);
        if (!$c || trim((string)$c['file_data']) === '') { http_response_code(404); echo 'No file.'; return; }
        $data = (string)$c['file_data'];
        $bytes = (strpos($data, 'base64,') !== false) ? base64_decode(substr($data, strpos($data, 'base64,') + 7)) : $data;
        send_uploaded_file($bytes, $c['file_name'] ?: 'certificate', $c['file_mime'] ?: 'application/octet-stream');
        return;
    }
    if ($action === 'delete' && $method === 'POST') {
        $id = (int)($_GET['id'] ?? 0);
        $pdo->prepare("DELETE FROM inspector_certs WHERE inspector_id=?")->execute([$id]);
        $pdo->prepare("DELETE FROM inspectors WHERE id=?")->execute([$id]);
        flash('Inspector deleted.');
        redirect('/m/inspectors');
    }
    if ($action === 'new' || $action === 'edit') {
        $ins = null;
        if ($action === 'edit') {
            $ins = ops_one("SELECT * FROM inspectors WHERE id=?", [(int)($_GET['id'] ?? 0)]);
            if (!$ins) { http_response_code(404); view('notfound'); return; }
        }
        if ($method === 'POST') {
            $b = $_POST;
            //  Owner, 8 Dec 2026 — the product to inspect files the call under its own group.
            if (function_exists('pitem_normalize')) $b = pitem_normalize($b);
            // certification sub-actions on the edit page
            if (($b['_do'] ?? '') === 'cert_add' && $ins) {
                inspector_cert_add((int)$ins['id'], $b, 'cert_file');
                flash('Certification added.');
                redirect('/m/inspectors/edit?id=' . $ins['id'] . '#certs');
            }
            if (($b['_do'] ?? '') === 'cert_update' && $ins) {
                $f = cert_file_from_upload('cert_file');
                if ($f) {
                    $pdo->prepare("UPDATE inspector_certs SET valid_from=?, valid_to=?, number=?, is_mandatory=?, file_name=?, file_mime=?, file_data=?, updated_by=? WHERE id=? AND inspector_id=?")
                        ->execute([$b['cert_valid_from'] ?? '', $b['cert_valid_to'] ?? '', $b['cert_number'] ?? '', empty($b['cert_mandatory']) ? 0 : 1,
                                   $f['name'], $f['mime'], $f['data'], user_name(current_user()), (int)$b['cert_id'], $ins['id']]);
                } else {
                    $pdo->prepare("UPDATE inspector_certs SET valid_from=?, valid_to=?, number=?, is_mandatory=?, updated_by=? WHERE id=? AND inspector_id=?")
                        ->execute([$b['cert_valid_from'] ?? '', $b['cert_valid_to'] ?? '', $b['cert_number'] ?? '', empty($b['cert_mandatory']) ? 0 : 1,
                                   user_name(current_user()), (int)$b['cert_id'], $ins['id']]);
                }
                flash('Certification updated.');
                redirect('/m/inspectors/edit?id=' . $ins['id'] . '#certs');
            }
            if (($b['_do'] ?? '') === 'cert_del' && $ins) {
                $pdo->prepare("DELETE FROM inspector_certs WHERE id=? AND inspector_id=?")->execute([(int)$b['cert_id'], $ins['id']]);
                flash('Certification removed.');
                redirect('/m/inspectors/edit?id=' . $ins['id']);
            }
            // Digital signature (drawn or uploaded) — added automatically to this inspector's reports.
            if (($b['_do'] ?? '') === 'signature' && $ins) {
                $sig = $b['signature'] ?? '';
                if (!empty($_FILES['sigfile']['tmp_name']) && is_uploaded_file($_FILES['sigfile']['tmp_name'])) {
                    $bytes = file_get_contents($_FILES['sigfile']['tmp_name']);
                    if ($bytes !== false && strlen($bytes) < 2*1024*1024) $sig = 'data:' . ($_FILES['sigfile']['type'] ?: 'image/png') . ';base64,' . base64_encode($bytes);
                }
                if ($sig && strpos($sig, 'data:image') === 0) { $pdo->prepare("UPDATE inspectors SET signature=? WHERE id=?")->execute([$sig, $ins['id']]); flash('Signature saved.'); }
                elseif (($b['_clear'] ?? '') === '1') { $pdo->prepare("UPDATE inspectors SET signature='' WHERE id=?")->execute([$ins['id']]); flash('Signature cleared.'); }
                else flash('No signature captured.', 'error');
                redirect('/m/inspectors/edit?id=' . $ins['id']);
            }
            // Allowances & rates grid (Super Admin only)
            if (($b['_do'] ?? '') === 'allow_save' && $ins) {
                ops_require(is_master(), 'Only the Super Admin can set allowances.');
                $bad = save_inspector_allowances($ins['id'], $b);
                if ($bad) flash('Saved, except: ' . implode(', ', $bad) . ' — a personal allowance that is on needs an amount above 0.', 'error');
                else flash('Expenses saved.');
                redirect('/m/inspectors/edit?id=' . $ins['id'] . '#tab=expenses');
            }
            // main save
            $full = trim(trim(($b['first_name'] ?? '') . ' ' . ($b['middle_name'] ?? '')) . ' ' . ($b['last_name'] ?? ''));
            $sbus = implode(',', array_filter((array)($b['sbus'] ?? [])));
            $skills = implode(',', array_filter((array)($b['skill_ids'] ?? [])));
            $trade = ($b['trade_id'] ?? '') !== '' ? (int)$b['trade_id'] : null;
            $salary = can_see_salary() ? (($b['salary_ctc'] ?? '') !== '' ? $b['salary_ctc'] : 0) : null;
            // The agency this person is engaged through. Picked from the agencies
            // master (a real link), with the name kept alongside so existing
            // displays and cost logic that read agency_name keep working. A typed
            // name is still honoured when no agency is chosen, so nothing a
            // coordinator entered before is lost.
            $agencyId = ($b['agency_id'] ?? '') !== '' ? (int)$b['agency_id'] : null;
            $agencyName = $b['agency_name'] ?? '';
            if ($agencyId) { $ag = agency_get($agencyId); if ($ag) $agencyName = (string)$ag['name']; }
            $agencyCost = can_see_salary() ? (($b['agency_cost'] ?? '') !== '' ? (float)$b['agency_cost'] : 0) : null;
            $desig = $b['designation'] ?? ''; $kind = in_array($b['staff_kind'] ?? '', ['ASSET','FREELANCER','SUBCON'], true) ? $b['staff_kind'] : 'ASSET';
            $empCode = trim($b['emp_code'] ?? '');
            if ($empCode === '' && !$ins) $empCode = next_emp_code($kind); // auto: SC-/FL- for contractors, EMP for staff
            //  OWNER DECISION 1 — an employee number is permanently unique and is
            //  never re-issued, not even after somebody leaves. A typed number
            //  that is already held is refused HERE, in a sentence, rather than
            //  by the database with a stack trace. The unique index remains the
            //  real protection; this is only the part a person reads.
            if ($empCode !== '' && function_exists('emp_code_taken_by')) {
                $empClash = emp_code_taken_by($empCode, (int)($ins['id'] ?? 0));
                if ($empClash !== '') {
                    flash('Employee number ' . $empCode . ' already belongs to ' . $empClash
                        . '. Employee numbers are never re-used, even after someone leaves. Please choose another.', 'error');
                    redirect($ins ? '/m/inspectors/edit?id=' . $ins['id'] : '/m/inspectors/new');
                }
            }
            // Workforce fields: posted office, weekly working days (5/5.5/6), reporting manager.
            $homeOff  = ($b['home_office_id'] ?? '') !== '' ? (int)$b['home_office_id'] : null;
            $wwd      = in_array((string)($b['weekly_working_days'] ?? ''), ['5','5.5','6'], true) ? (float)$b['weekly_working_days'] : 6;
            $reportTo = ($b['reports_to_id'] ?? '') !== '' ? (int)$b['reports_to_id'] : null;
            // Which team they are in for deputation: FIELD (goes to site, top of
            // the allocate list), COORD, or OFFICE. All three are deputable.
            $teamRole = team_role_valid($b['team_role'] ?? '') ?: 'FIELD';
            if ($ins) {
                $sql = "UPDATE inspectors SET first_name=?,middle_name=?,last_name=?,name=?,emp_code=?,designation=?,staff_kind=?,trade_id=?,sbus=?,sbu=?,skill_ids=?,email=?,mobile=?,agency_id=?,agency_name=?,home_office_id=?,weekly_working_days=?,reports_to_id=?,team_role=?,status=?";
                $args = [$b['first_name'] ?? '', $b['middle_name'] ?? '', $b['last_name'] ?? '', $full, $empCode, $desig, $kind, $trade, $sbus, explode(',', $sbus)[0] ?? '', $skills, $b['email'] ?? '', $b['mobile'] ?? '', $agencyId, $agencyName, $homeOff, $wwd, $reportTo, $teamRole, $b['status'] ?? 'ACTIVE'];
                if ($salary !== null) { $sql .= ",salary_ctc=?"; $args[] = $salary; }
                if ($agencyCost !== null) { $sql .= ",agency_cost=?"; $args[] = $agencyCost; }
                $sql .= " WHERE id=?"; $args[] = $ins['id'];
                $pdo->prepare($sql)->execute($args);
                // Flag kit that has not come back when somebody is deactivated —
                // this is exactly when a stamp or a laptop gets forgotten.
                if (($b['status'] ?? '') === 'INACTIVE' && ($ins['status'] ?? '') !== 'INACTIVE'
                    && function_exists('person_assets_summary')) {
                    $pa = person_assets_summary((int)$ins['id']);
                    if ((int)($pa['out'] ?? 0) > 0)
                        flash((int)$pa['out'] . ' asset(s) issued to ' . $full . ' are still not returned. '
                            . 'Record their return in the asset register before they are forgotten.', 'warning');
                }
                if (function_exists('custom_save')) custom_save('inspector', (int)$ins['id'], $b);
                flash('Inspector saved.');
                redirect('/m/inspectors/edit?id=' . $ins['id']);
            } else {
                //  R20 · F-A7-1 — IS THIS PERSON ALREADY ON THE TEAM?
                //
                //  Three doors create a workforce record: hiring a candidate
                //  (rcv_convert), the user form / org import (team_member_create)
                //  and this one. The first two have asked this question since
                //  RB-3; this one never did, because it writes its own INSERT
                //  rather than going through team_member_create(). The data was
                //  still safe — the e-mail key refused the second row — but the
                //  refusal arrived as an uncaught PDOException, so the person
                //  adding a colleague was shown a raw SQLSTATE.
                //
                //  The SAME engine answers here, so the three doors cannot
                //  disagree. A shared name alone still stops nothing.
                //
                //  Acknowledging is NOT merging (owner decision): it records
                //  that somebody looked and chose to proceed, and marks the row
                //  so the e-mail key admits it deliberately.
                $dupAck = !empty($b['dup_ack']) ? 1 : 0;
                if (!$dupAck && function_exists('workforce_direct_matches')) {
                    $hit = workforce_direct_matches($full, (string)($b['email'] ?? ''), (string)($b['mobile'] ?? ''));
                    if ($hit) {
                        $who = [];
                        foreach (array_slice($hit, 0, 3) as $h)
                            $who[] = trim((string)($h['name'] ?? '')) . (($h['emp_code'] ?? '') !== '' ? ' (' . $h['emp_code'] . ')' : '');
                        $why = implode('; ', $who) . '. Open the team register and check before adding them again.';
                        if (function_exists('act_log')) {
                            try { act_log('INSPECTOR', 0, 'DUPLICATE_REFUSED',
                                  'Masters add refused — ' . count($hit) . ' possible existing team member(s): ' . implode('; ', $who)); }
                            catch (Throwable $e) {}
                        }
                        //  Re-render with what they typed, so a second engagement
                        //  is one tick away rather than a re-type. $ins carries no
                        //  id, which is why the view now keys "edit" off the id.
                        view('ops/inspector_form', ['ins' => $b, 'certs' => [], 'dupWarn' => $why,
                            'skillsByTrade' => skills_by_trade(),
                            'sbuOpts' => lk_options_or('sbu', OPS_SBUS)] + inspector_form_extra_vars());
                        return true;
                    }
                }
                try {
                $pdo->prepare("INSERT INTO inspectors (first_name,middle_name,last_name,name,emp_code,designation,staff_kind,trade_id,sbus,sbu,skill_ids,email,mobile,agency_id,agency_name,home_office_id,weekly_working_days,reports_to_id,team_role,agency_cost,salary_ctc,status,dup_ack,created_at)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
                    ->execute([$b['first_name'] ?? '', $b['middle_name'] ?? '', $b['last_name'] ?? '', $full, $empCode, $desig, $kind, $trade, $sbus, explode(',', $sbus)[0] ?? '', $skills, $b['email'] ?? '', $b['mobile'] ?? '', $agencyId, $agencyName, $homeOff, $wwd, $reportTo, $teamRole, $agencyCost ?: 0, $salary ?: 0, ($b['status'] ?? '') ?: 'ACTIVE', $dupAck, date('c')]);
                } catch (Throwable $e) {
                    //  A REFUSAL IS AN ANSWER, NOT A CRASH. The e-mail key is the
                    //  last line of defence against the race the check above cannot
                    //  see; without this catch it reached the global handler and
                    //  printed SQLSTATE[23000] at the person adding a colleague.
                    if (function_exists('email_key_is_taken') && email_key_is_taken($e)) {
                        view('ops/inspector_form', ['ins' => $b, 'certs' => [],
                            'dupWarn' => 'Somebody on your team already uses the e-mail address '
                                       . trim((string)($b['email'] ?? '')) . '.',
                            'skillsByTrade' => skills_by_trade(),
                            'sbuOpts' => lk_options_or('sbu', OPS_SBUS)] + inspector_form_extra_vars());
                        return true;
                    }
                    throw $e;   // anything else is genuinely unexpected — do not swallow it
                }
                // Field-finding #26 — a new team member (incl. a contractor) is ACTIVE unless a real
                // status is chosen. Before, an empty status field created a blank status, and the person
                // then vanished from the allocate picker and the operational dashboard (which filter on
                // status='ACTIVE'). `?: 'ACTIVE'` coalesces the empty string, not just null.
                $id = $pdo->lastInsertId();
                // §WO-7 — a first certificate (with its scan and validity) can be
                // attached right here while adding the team member.
                inspector_cert_add((int)$id, $b, 'cert_file');
                if (function_exists('custom_save')) custom_save('inspector', (int)$id, $b);
                flash('Inspector added.' . (trim((string)($b['cert_name'] ?? '')) !== '' ? ' First certificate saved.' : ' You can now add certifications and upload the scans.'));
                redirect('/m/inspectors/edit?id=' . $id . '#certs');
            }
        }
        $certs = $ins ? ops_all("SELECT * FROM inspector_certs WHERE inspector_id=? ORDER BY valid_to", [$ins['id']]) : [];
        view('ops/inspector_form', ['ins' => $ins, 'certs' => $certs, 'skillsByTrade' => skills_by_trade(),
            'agencies' => agencies_list(),
            'personDocs' => ($ins && function_exists('person_docs_summary')) ? person_docs_summary((int)$ins['id']) : null,
            'personAssets' => ($ins && function_exists('person_assets_summary')) ? person_assets_summary((int)$ins['id']) : null,
            'offices' => ops_all("SELECT id, name FROM offices ORDER BY is_ahmedabad DESC, name"),
            'managers' => ops_all("SELECT id, first_name, last_name, username, role FROM users WHERE is_active=1 ORDER BY first_name, last_name"),
            'expHeads' => ops_all("SELECT * FROM expense_heads WHERE active=1 ORDER BY sort_order, id"),
            'travelModes' => ops_all("SELECT * FROM travel_modes WHERE active=1 ORDER BY id"),
            'allowMap' => $ins ? inspector_allow_map($ins['id']) : ['HEAD'=>[], 'MODE'=>[]]]);
        return;
    }
    // list
    $q = trim($_GET['q'] ?? '');
    //  D3 (Gate 6) — AN OPTIONAL STATUS FILTER.
    //
    //  This is the HR/team-management view, not an operational allocation
    //  surface, so the default is unchanged: everyone, including people who have
    //  not started and people who have left. §11 of Gate 5 depends on that.
    //
    //  What was missing is a way to ASK. "Who have we hired that has not started
    //  yet?" was unanswerable without reading every row of the whole team, which
    //  is why the availability board now links straight here with the filter set.
    //
    //  Matching is POSITIVE in every branch — the chosen value is named, never
    //  negated. A negative filter here is how a joiner would quietly become
    //  assignable again, which is the defect A-F1 was. Filtering this list grants
    //  nobody anything: it changes which rows are listed and no qualification
    //  anywhere else.
    //
    //  ACTIVE deliberately uses wf_active_sql() rather than an equality test, so
    //  a blank status is listed as active here exactly as it is treated as active
    //  everywhere else (field-finding #26).
    $fStatus = strtoupper(trim((string) ($_GET['status'] ?? '')));
    if ($fStatus !== '' && !isset(wf_statuses()[$fStatus])) $fStatus = '';   // ignore anything unrecognised
    $w = ['1=1']; $args = [];
    if ($q) { $w[] = "(name LIKE ? OR emp_code LIKE ? OR skills LIKE ?)"; array_push($args, "%$q%", "%$q%", "%$q%"); }
    if ($fStatus === WF_ST_ACTIVE) {
        $w[] = wf_active_sql();
    } elseif ($fStatus !== '') {
        $w[] = "UPPER(TRIM(COALESCE(status,'')))=?"; $args[] = $fStatus;
    }
    $rows = ops_all("SELECT * FROM inspectors WHERE " . implode(' AND ', $w) . " ORDER BY name", $args);
    view('ops/inspector_list', ['rows' => $rows, 'q' => $q, 'fStatus' => $fStatus]);
}
// ---- Inspector entitlements (P2) — Super-Admin only ------------------------
// Effective map of what an inspector may claim: ['HEAD'=>[code=>['allowed','rate']], 'MODE'=>[...]]
// Expenses Phase 1: the person's own rows that apply on $date (the latest
// effective-from on or before it, per code) — 'allowed' is 1 yes, 0 no,
// -1 follows the band; plus their own limit.
function inspector_allow_map($insId, $date = null) {
    $out = ['HEAD' => [], 'MODE' => []];
    if (!$insId) return $out;
    $date = $date ?: date('Y-m-d');
    foreach (ops_all("SELECT kind, code, allowed, rate_override, limit_amount FROM inspector_allowances
                      WHERE inspector_id=? AND (band_id IS NULL OR band_id=0) AND COALESCE(effective_from,'')<=?
                      ORDER BY COALESCE(effective_from,''), id", [$insId, $date]) as $r) {
        $out[$r['kind']][$r['code']] = ['allowed' => (int)$r['allowed'], 'rate' => $r['rate_override'], 'limit' => $r['limit_amount'] ?? null];
    }
    return $out;
}
// Effective per-km rate for a mode on a date: the person's row, else their
// band's, else the mode's default rate (data in travel_modes, never code).
function inspector_mode_rate($insId, $modeCode, $date = null) {
    if (function_exists('exp_entitlement')) return (float)exp_entitlement($insId, 'MODE', $modeCode, $date)['rate'];
    return (float)(ops_val("SELECT default_rate FROM travel_modes WHERE code=?", [$modeCode]) ?: 0);
}
function inspector_head_allowed($insId, $code) {
    return (int)ops_val("SELECT allowed FROM inspector_allowances WHERE inspector_id=? AND kind='HEAD' AND code=?", [$insId, $code]) === 1;
}
function inspector_mode_allowed($insId, $code) {
    return (int)ops_val("SELECT allowed FROM inspector_allowances WHERE inspector_id=? AND kind='MODE' AND code=?", [$insId, $code]) === 1;
}
// Save the entitlement grid (Super Admin only). Stores a row when allowed OR a
// rate override is given; clears the inspector's set first so unticks are honoured.
// Expenses Phase 1: the person's band and their own amounts, from an
// "applies from" date. Rows saved for an earlier date stay, so an older claim
// keeps the rate of its day (never overwrite history); the same date saved
// twice is a correction of that date.
//  Expense setup (18 Nov 2026): the band, the personal allowances that changed,
//  and — only for a person with no band — the old per-person rates.
//  Returns the names of personal allowances refused (on, but no amount).
function save_inspector_allowances($insId, $b) {
    if (!is_master() || !$insId) return [];
    if (array_key_exists('band_id', $b) && (int)$b['band_id'] !== exp_own_band($insId)) {
        $bv = (int)$b['band_id'];
        if ($bv && !ops_val("SELECT id FROM expense_bands WHERE id=?", [$bv])) $bv = 0;
        db()->prepare("UPDATE inspectors SET band_id=? WHERE id=?")->execute([$bv ?: null, $insId]);
        if (function_exists('act_log')) try { act_log('INSPECTOR', $insId, 'EXPENSE_BAND', $bv ? 'Band set to "' . ops_val("SELECT name FROM expense_bands WHERE id=?", [$bv]) . '".' : 'Band set to follow the role.'); } catch (Throwable $e) {}
    }
    $ef = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($b['allow_from'] ?? '')) ? $b['allow_from'] : date('Y-m-d');
    if (!empty($b['legacy']) && !exp_person_band($insId)) exp_save_rows('person', $insId, $ef, exp_rows_from_post($b, false));
    [$rows, $bad] = exp_personal_rows_from_post($insId, $b, $ef);
    exp_save_person_rows($insId, $ef, $rows);
    return $bad;
}

// Human labels for an inspector's stored Business Unit codes / skill ids / trade.
function sbu_labels($csv) {
    if (!$csv) return '—';
    $map = lk_options_or('sbu', OPS_SBUS);
    return implode(', ', array_map(fn($c) => $map[$c] ?? $c, array_filter(explode(',', $csv)))) ?: '—';
}
function skill_labels($csv) {
    if (!$csv) return '—';
    $out = [];
    foreach (array_filter(explode(',', $csv)) as $id) { $v = lk_value((int)$id); if ($v) $out[] = $v['label']; }
    return $out ? implode(', ', $out) : '—';
}
// The department a recruited person joins: the candidate's own, else the
// requirement's, else its position's (the same answer the interview panel uses).
function candidate_join_department(array $cand) {
    $d = function_exists('iv_candidate_department') ? iv_candidate_department($cand) : trim((string)($cand['department'] ?? ''));
    if ($d === '' && !empty($cand['requisition_id']) && function_exists('dept_row_label')) {
        $req = ops_one("SELECT * FROM requisitions WHERE id=?", [(int)$cand['requisition_id']]);
        if ($req) $d = trim((string)dept_row_label($req));
    }
    return function_exists('dept_canon') ? dept_canon($d) : $d;
}
function trade_label($id) { $v = $id ? lk_value($id) : null; return $v ? $v['label'] : '—'; }

// A login's discipline: its team member's trade, else its own. 0 when none.
function user_discipline_id(array $u) {
    $ins = (int)($u['inspector_id'] ?? 0);
    if ($ins) { $t = (int)ops_val("SELECT trade_id FROM inspectors WHERE id=?", [$ins]); if ($t) return $t; }
    return (int)($u['trade_id'] ?? 0);
}
// "Inspector — Mechanical": designation (or role) and discipline, in one label.
function user_role_discipline_label(array $u) {
    $what = trim((string)($u['position_title'] ?? ''));
    if ($what === '') $what = defined('ORG_ROLES') ? (ORG_ROLES[$u['role'] ?? ''] ?? (string)($u['role'] ?? '')) : (string)($u['role'] ?? '');
    $d = user_discipline_id($u);
    return $d ? $what . ' — ' . trade_label($d) : $what;
}
// Save the discipline chosen on the login form: onto the team member it belongs
// to (so job matching, the team register and the login all read one value), and
// onto the login itself. A team member with no designation yet takes the login's.
function user_discipline_save($userId, $insId, $raw, $posTitle) {
    $tid = (int)$raw ?: null;
    if ($tid && !lk_value($tid)) $tid = null;
    try { db()->prepare("UPDATE users SET trade_id=? WHERE id=?")->execute([$tid, (int)$userId]); } catch (Throwable $e) {}
    if ($insId) {
        try {
            db()->prepare("UPDATE inspectors SET trade_id=? WHERE id=?")->execute([$tid, (int)$insId]);
            if (trim((string)$posTitle) !== '')
                db()->prepare("UPDATE inspectors SET designation=? WHERE id=? AND COALESCE(designation,'')=''")->execute([trim((string)$posTitle), (int)$insId]);
        } catch (Throwable $e) {}
    }
}

// ---- Calls -----------------------------------------------------------------
// Guided "raise a call" for coordinators: pick the client, then the contract the
// work is under. Contracts are shown with enough on each — number, status, what
// it is for, the quote, validity and how many calls already went under it — that
// several contracts for one client are easy to tell apart. Each leads straight to
// a call form prefilled from that contract.
function ops_raise_call() {
    ops_require(can('ops.call.create') || is_master(), 'Only operations / coordinators can raise ' . Tlp('call') . '.');
    //  "No work yet — remind me on …" for a newly opened contract (owner, 14 Nov 2026 — option D).
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['do'] ?? '') === 'snooze' && function_exists('contract_fresh_snooze')) {
        $err = contract_fresh_snooze((int)($_POST['contract_id'] ?? 0), (string)($_POST['until'] ?? ''), (string)($_POST['note'] ?? ''), user_name(current_user()));
        if ($err !== '') flash($err, 'error');
        else flash(trim((string)($_POST['until'] ?? '')) === '' ? 'Back on the list.' : 'Put aside — it comes back on the list on ' . fdate((string)$_POST['until']) . '.');
        redirect('/raise-call');
    }
    $clientId = (int)($_GET['client_id'] ?? 0);
    $client = $clientId ? ops_one("SELECT id, legal_name, display_name FROM business_partners WHERE id=? AND is_client=1", [$clientId]) : null;
    $contracts = [];
    if ($client) {
        // Only OPEN contracts can take a call. A contract still PENDING its
        // endorsement / branch-manager approval is not ready for operations —
        // that two-person control is the whole point of opening a contract.
        $rows = ops_all("SELECT pc.*, q.quote_no, q.rev, q.subject quote_subject
                         FROM partner_contracts pc
                         LEFT JOIN quotations q ON q.id = pc.quotation_id
                         WHERE pc.partner_id=? AND COALESCE(pc.is_active,1)=1
                           AND COALESCE(pc.open_status,'OPEN') = 'OPEN'
                         ORDER BY pc.id DESC", [$clientId]) ?: [];
        foreach ($rows as $r) {
            $cn = trim((string)($r['contract_number'] ?? ''));
            $r['calls']     = $cn !== '' ? (int) ops_val("SELECT COUNT(*) FROM calls WHERE contract_number=?", [$cn]) : 0;
            $r['last_call'] = $cn !== '' ? (string)(ops_val("SELECT MAX(created_at) FROM calls WHERE contract_number=?", [$cn]) ?? '') : '';
            $contracts[] = $r;
        }
    }
    view('ops/raise_call', ['clients' => clients_list(), 'clientId' => $clientId, 'client' => $client, 'contracts' => $contracts,
        //  Contracts just opened with no work order yet — offered first, so the coordinator
        //  does not have to know the client's name to find the new work (bounce list 1.6).
        'fresh' => (!$clientId && function_exists('contracts_awaiting_first_call')) ? contracts_awaiting_first_call() : [],
        'freshLater' => (!$clientId && function_exists('contracts_awaiting_first_call')) ? contracts_awaiting_first_call('later') : [],
        'freshSnoozed' => (!$clientId && function_exists('contracts_awaiting_first_call')) ? contracts_awaiting_first_call('snoozed') : []]);
}

// ============================================================================
//  "COPY THIS CALL" (owner, 6 Dec 2026, decision I): the fields of an existing call that pre-fill
//  the New inspection call form — the same client, vendor, site, offices, contract, quotation and
//  its line, rate, unit and engagement shape, report types and the like. Never its identity, its
//  dates or its progress: no id, no call number (a new one is given on save, call_code_next), no
//  received / required / inspection dates, no status, and nothing that belongs to that one piece
//  of work (the client's own call reference, its folder, an override signed for it, who made it).
//  Every check of the form applies on save, as for any new call. [] when there is no such call.
// ============================================================================
//  (The copier itself is call_prefill_from_call() further down — one copier for "Copy this call" and "Repeat this call".)

//  Owner, 6 Dec 2026 — the call register's office / month / date filters and the "You are seeing" line.
//  Offices offered = the offices this person may see (scope_offices()); shown only when that is more than
//  one. Dates: the day the call was received, or the inspection date (first inspection date / required date).
function call_reg_offices() {
    $scope = function_exists('scope_offices') ? scope_offices() : 'ALL';
    $all = ops_all("SELECT id, name FROM offices WHERE COALESCE(is_active,1)=1 ORDER BY name") ?: [];
    if ($scope === 'ALL' || !is_array($scope)) return $all;
    return array_values(array_filter($all, fn($o) => in_array((int)$o['id'], array_map('intval', $scope), true)));
}
//  Owner, 7 Dec 2026 — the Business units a register's filter offers: the ones this person may see
//  (all of them for central access). The drop-down shows only when there is more than one.
function reg_sbu_options() {
    $all = function_exists('lk_options_or') ? lk_options_or('sbu', OPS_SBUS) : OPS_SBUS;
    $sc = function_exists('scope_sbus') ? scope_sbus() : 'ALL';
    if ($sc === 'ALL' || !is_array($sc)) return $all;
    $out = []; foreach ($sc as $k) $out[(string)$k] = $all[$k] ?? (string)$k; return $out;
}
function call_reg_filters() {
    $g = fn($k) => trim((string)($_GET[$k] ?? ''));
    $offices = call_reg_offices(); $ids = array_map(fn($o) => (int)$o['id'], $offices);
    $oid = (int)$g('oid'); if ($oid && !in_array($oid, $ids, true)) $oid = 0;
    $oas = in_array($g('oas'), ['any', 'contracting', 'executing'], true) ? $g('oas') : 'any';
    $sbus = reg_sbu_options(); $sbu = isset($sbus[$g('sbu')]) ? $g('sbu') : '';
    $basis = $g('dbasis') === 'inspection' ? 'inspection' : 'received';
    $month = preg_match('/^\d{4}-\d{2}$/', $g('month')) ? $g('month') : '';
    $okD = fn($d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? $d : '';
    $from = $okD($g('from')); $to = $okD($g('to'));
    if ($month !== '') { $from = $month . '-01'; $to = date('Y-m-t', strtotime($from)); }
    if ($from !== '' && $to !== '' && $to < $from) [$from, $to] = [$to, $from];
    $sql = [];
    if ($oid) {
        if ($oas === 'contracting')    $sql[] = ['c.ibo_office_id = ?', [$oid]];
        elseif ($oas === 'executing')  $sql[] = ['COALESCE(c.executing_office_id, c.ibo_office_id) = ?', [$oid]];
        else                           $sql[] = ['(c.ibo_office_id = ? OR c.executing_office_id = ?)', [$oid, $oid]];
    }
    if ($sbu !== '') $sql[] = ['c.sbu = ?', [$sbu]];
    $dcol = $basis === 'inspection'
        ? "substr(COALESCE(NULLIF(c.inspection_dates,''), NULLIF(c.inspection_required_date,''), ''),1,10)"
        : "substr(COALESCE(c.call_received_date,''),1,10)";
    if ($from !== '') $sql[] = ["$dcol >= ?", [$from]];
    if ($to !== '')   $sql[] = ["$dcol <> '' AND $dcol <= ?", [$to]];
    return ['offices' => $offices, 'oid' => $oid, 'oas' => $oas, 'basis' => $basis, 'month' => $month,
            'from' => $from, 'to' => $to, 'sql' => $sql, 'sbus' => $sbus, 'sbu' => $sbu,
            'active' => (bool)($oid || $from !== '' || $to !== '' || $sbu !== '')];
}
//  "You are seeing: …" — the reach of this person and the filters in force, in words.
function call_reg_seeing(array $regF) {
    $sc = function_exists('scope_offices') ? scope_offices() : 'ALL';
    if ($sc === 'ALL' || !is_array($sc)) $off = 'all offices';
    else { $nm = array_column(call_reg_offices(), 'name'); $off = $nm ? implode(', ', $nm) : 'no office (your account has no branch yet)'; }
    $sb = function_exists('scope_sbus') ? scope_sbus() : 'ALL';
    $units = ($sb === 'ALL' || !is_array($sb)) ? 'all business units' : ('business units ' . implode(', ', $sb));
    $f = [];
    if ($regF['oid']) { $n = ''; foreach ($regF['offices'] as $o) if ((int)$o['id'] === $regF['oid']) $n = $o['name'];
        $f[] = $n . ($regF['oas'] === 'contracting' ? ' (contracting)' : ($regF['oas'] === 'executing' ? ' (executing)' : '')); }
    if (($regF['sbu'] ?? '') !== '') $f[] = ($regF['sbus'][$regF['sbu']] ?? $regF['sbu']);
    if ($regF['month'] !== '') $f[] = date('F Y', strtotime($regF['month'] . '-01')) . ($regF['basis'] === 'inspection' ? ' (inspection date)' : ' (received)');
    elseif ($regF['from'] !== '' || $regF['to'] !== '') $f[] = ($regF['from'] !== '' ? fdate($regF['from']) : '…') . ' to ' . ($regF['to'] !== '' ? fdate($regF['to']) : '…') . ($regF['basis'] === 'inspection' ? ' (inspection date)' : ' (received)');
    foreach (['q' => 'search', 'mincost' => 'minimum cost', 'contract' => 'contract', 'quote' => 'quotation', 'f' => 'a Home card'] as $k => $lab)
        if (trim((string)($_GET[$k] ?? '')) !== '') $f[] = $lab . ' "' . trim((string)$_GET[$k]) . '"';
    if (strtoupper(trim((string)($_GET['st'] ?? ''))) === 'OPEN') $f[] = 'Open (not closed or cancelled)';
    elseif (trim((string)($_GET['st'] ?? '')) !== '' && defined('OPK_STAGES') && isset(OPK_STAGES[strtoupper((string)$_GET['st'])])) $f[] = 'stage "' . OPK_STAGES[strtoupper((string)$_GET['st'])][0] . '"';
    return ['reach' => $off . ' · ' . $units, 'filters' => $f];
}

function ops_calls($route, $method) {
    $pdo = db();
    //  Owner, 6 Dec 2026: "Cancel and hold shall be there, no delete option." An inspection call is never
    //  deleted — by anyone. A stale page or bookmark that still posts here is told what to use instead.
    if ($route === 'call-delete') {
        $cid = (int)($_GET['id'] ?? 0);
        flash('An ' . Tl('call') . ' is never deleted — use Cancel ' . Tl('call') . ' (with the reason) instead. It stays on record.', 'error');
        redirect($cid ? '/call?id=' . $cid . '#cancel-hold' : '/calls');
    }
    if ($route === 'calls') {
        //  Owner, 7 Dec 2026 — "Open" is a chip of its own; an older link (?f=open) lands on it.
        if (($_GET['f'] ?? '') === 'open') { unset($_GET['f']); if (trim((string)($_GET['st'] ?? '')) === '') $_GET['st'] = 'OPEN'; }
        $q = trim($_GET['q'] ?? '');
        $minCost = ($_GET['mincost'] ?? '') !== '' ? (float)$_GET['mincost'] : null;
        // Visible to BOTH the contracting and the executing office (peer offices).
        $sbu = scope_sbus();
        $conds = []; $args = [];
        // Visible to BOTH the managing/contracting office and the executing office.
        // The rule itself lives in call_office_clause() so this register and the
        // dashboard's open-work-orders count cannot drift apart again.
        [$cOff, $cOffArgs] = call_office_clause('c.executing_office_id', 'c.ibo_office_id');
        if ($cOff !== '1=1') { $conds[] = $cOff; foreach ($cOffArgs as $a0) $args[] = $a0; }
        if ($sbu !== 'ALL' && is_array($sbu) && $sbu) {
            $ph = implode(',', array_fill(0, count($sbu), '?'));
            $conds[] = "c.sbu IN ($ph)"; foreach ($sbu as $s) $args[] = $s;
        }
        $where = $conds ? implode(' AND ', $conds) : '1=1';
        //  TPIA Phase 1 — the client's call number and the client PO on the
        //  manufacturer are searchable here too (owner, 25 Nov 2026 — D1).
        if ($q) {
            // Order chain — a PO no. on any line of the chain finds its call too (owner, 25 Nov 2026).
            [$pcSql, $pcArg] = function_exists('pochain_search_sql') ? pochain_search_sql('c', "%$q%") : ['', []];
            $where .= " AND (c.call_code LIKE ? OR bp.legal_name LIKE ? OR v.legal_name LIKE ? OR c.client_call_ref LIKE ? OR c.supply_po_ref LIKE ?$pcSql)"; array_push($args, "%$q%","%$q%","%$q%","%$q%","%$q%", ...$pcArg);
        }
        // See every call under one contract, or under one quotation — the "all
        // calls under this contract / quote" view asked for from those screens.
        $fContract = trim((string)($_GET['contract'] ?? ''));
        $fQuote    = (int)($_GET['quote'] ?? 0);
        if ($fContract !== '') { $where .= " AND c.contract_number = ?"; $args[] = $fContract; }
        if ($fQuote)           { $where .= " AND c.quotation_id = ?";   $args[] = $fQuote; }
        //  Owner, 6 Dec 2026: "like person having central data access to filter by office, date or month".
        //  Office (contracting or executing, or either), and a date — received or inspection — by month or
        //  From–To. Applied BEFORE the chips are counted, so every chip counts the filtered list.
        $regF = call_reg_filters();
        foreach ($regF['sql'] as [$w0, $a0]) { $where .= " AND $w0"; foreach ($a0 as $x0) $args[] = $x0; }
        //  Stage 1 B1 (owner, 24 Nov 2026) — opened from an Operations-home card: the SAME
        //  definition (lib/opskpi.php) under the SAME branch scope the card counted with,
        //  so the card's number is the number of rows here.
        $fKpi = trim((string)($_GET['f'] ?? ''));
        if ($fKpi !== '' && function_exists('opk_call_pred') && opk_call_pred($fKpi) !== null) {
            $where .= ' AND ' . opk_call_pred($fKpi) . ' AND ' . opk_calls_scope();
        } else $fKpi = '';
        //  The row flags the register's chips count — the same definitions again.
        $opkCols = function_exists('opk_call_pred')
            ? "(CASE WHEN " . opk_call_pred('no_engineer') . " THEN 1 ELSE 0 END) opk_no_engineer, "
            . "(CASE WHEN " . opk_call_pred('wo_overdue') . " THEN 1 ELSE 0 END) opk_wo_overdue, "
            . "(CASE WHEN " . opk_call_done_sql('c') . " THEN 1 ELSE 0 END) opk_done, "
            . opk_status_sql('c') . " opk_status, "
            : '';
        $costExpr = "((SELECT COALESCE(SUM(ve.row_total),0) FROM voucher_entries ve JOIN jobs jv ON jv.id=ve.job_id WHERE jv.call_id=c.id)"
                  . " + (SELECT COALESCE(SUM(ex.travel+ex.local+ex.food+ex.lodging+ex.misc),0) FROM expenses ex JOIN jobs je ON je.id=ex.job_id WHERE je.call_id=c.id))";
        //  Owner, 4 Dec 2026 — the register pages (Show 10 … 100), so the cost filter is
        //  asked of the database instead of trimming rows already loaded.
        if ($minCost !== null) { $where .= " AND $costExpr >= ?"; $args[] = $minCost; }
        //  The colours (lib/opskpi.php OPK_STAGES): every colour counted over ALL the calls
        //  this person may see under the search, then the list shows one colour if chosen.
        $stageSql = function_exists('opk_stage_sql') ? opk_stage_sql('c') : "''";
        $fromSql = "FROM calls c LEFT JOIN business_partners bp ON bp.id=c.client_id
            LEFT JOIN business_partners v ON v.id=c.vendor_id
            LEFT JOIN offices eo ON eo.id=c.executing_office_id
            LEFT JOIN offices io2 ON io2.id=c.ibo_office_id
            LEFT JOIN users cu ON cu.id=c.coordinator_id";
        $stageCounts = []; $overdueCount = 0; $allCount = 0;
        try {
            $odSql = function_exists('opk_call_pred') && opk_call_pred('wo_overdue') !== null ? opk_call_pred('wo_overdue') : '1=0';
            foreach (ops_all("SELECT st, COUNT(*) n, SUM(od) od FROM (SELECT $stageSql st, (CASE WHEN $odSql THEN 1 ELSE 0 END) od $fromSql WHERE $where) x GROUP BY st", $args) as $sc) {
                $stageCounts[(string)$sc['st']] = (int)$sc['n']; $overdueCount += (int)$sc['od']; $allCount += (int)$sc['n'];
            }
        } catch (Throwable $e) { $stageCounts = []; }
        $fStage = strtoupper(trim((string)($_GET['st'] ?? '')));
        //  Open = every colour but Closed and Cancelled (lib/opskpi.php opk_call_open_sql — one rule).
        $openCount = $allCount - (int)($stageCounts['CLOSED'] ?? 0) - (int)($stageCounts['CANCELLED'] ?? 0);
        if ($fStage === 'OPEN' && function_exists('opk_call_open_sql')) { $where .= ' AND ' . opk_call_open_sql('c'); }
        elseif ($fStage !== '' && defined('OPK_STAGES') && isset(OPK_STAGES[$fStage])) { $where .= " AND $stageSql = ?"; $args[] = $fStage; }
        else $fStage = '';
        //  Show 10 / 20 / … / 100 a page, remembered for each person (laptop and phone alike).
        $perSizes = range(10, 100, 10);
        $per = (int)($_GET['per'] ?? 0);
        if (in_array($per, $perSizes, true)) { if (function_exists('dt_pref_set')) dt_pref_set('dt.calls.per', (string)$per); }
        else { $per = function_exists('dt_pref_get') ? (int)dt_pref_get('dt.calls.per', '20') : 20; if (!in_array($per, $perSizes, true)) $per = 20; }
        $exporting = wants_csv() || ($_GET['export'] ?? '') === 'xlsx';
        $total = (int)(ops_val("SELECT COUNT(*) $fromSql WHERE $where", $args) ?? 0);
        $pages = max(1, (int)ceil($total / $per));
        $page = min($pages, max(1, (int)($_GET['page'] ?? 1)));
        $limitSql = $exporting ? '' : ' LIMIT ' . (int)$per . ' OFFSET ' . (int)(($page - 1) * $per);
        // §a.ix — the register has to answer "where is this call stuck?" without
        // opening it: which office is executing, what activity, what credit is
        // owed, whose desk it is on, who is doing it, when, and how late.
        //  THE CONTRACT NUMBER, RESOLVED — not the copy taken at the time.
        //
        //  calls.contract_number is filled when the work order is raised. A
        //  contract number registered AFTERWARDS never reached that copy, so the
        //  register went on showing 'contract no. pending' for a work order that
        //  plainly had one — reported from the floor, on a job already allocated
        //  to its engineer.
        //
        //  contract_number_for() has always resolved this properly (the job, then
        //  the call, then the quotation behind it) and the register simply never
        //  asked. This is that same order of preference expressed in SQL, so it
        //  stays one query for the page rather than one per row.
        $resolvedContract =
            "COALESCE(NULLIF(c.contract_number,''),"
          . " NULLIF((SELECT j4.contract_number FROM jobs j4"
          . "          WHERE j4.call_id=c.id AND COALESCE(j4.contract_number,'')<>''"
          . "          ORDER BY j4.id LIMIT 1),''),"
          . " NULLIF((SELECT q4.contract_number FROM quotations q4 WHERE q4.id=c.quotation_id),''),"
          . " '') resolved_contract_number";

        $rows = ops_all("SELECT c.*, $resolvedContract, bp.legal_name client_name, bp.display_name client_disp, v.legal_name vendor_name,
            eo.name exec_office_name, eo.coordinator_name exec_coordinator,
            io2.name ibo_office_name,
            cu.first_name coord_fname, cu.last_name coord_lname, cu.username coord_uname,
            (SELECT COUNT(*) FROM jobs j WHERE j.call_id=c.id) job_count,
            (SELECT COUNT(*) FROM jobs j WHERE j.call_id=c.id AND COALESCE(j.closed_flag,0)=1) closed_count,
            $opkCols
            $stageSql opk_stage,
            $costExpr AS cost_incurred,
            (SELECT MIN(j2.scheduled_date) FROM jobs j2 WHERE j2.call_id=c.id AND j2.scheduled_date<>'') sched_date,
            (SELECT i.name FROM jobs j3 LEFT JOIN inspectors i ON i.id=j3.inspector_id
               WHERE j3.call_id=c.id AND j3.inspector_id IS NOT NULL ORDER BY j3.id LIMIT 1) inspector_name,
            (SELECT i.name FROM report_docs d LEFT JOIN inspectors i ON i.id=d.inspector_id
               WHERE d.job_id IN (SELECT id FROM jobs WHERE call_id=c.id)
               AND d.inspector_id IS NOT NULL AND COALESCE(d.deleted,0)=0 ORDER BY d.id LIMIT 1) report_inspector,
            (SELECT COUNT(*) FROM report_docs d WHERE d.job_id IN (SELECT id FROM jobs WHERE call_id=c.id)
               AND COALESCE(d.deleted,0)=0 AND COALESCE(d.finalized,0)=1) issued_reports
            $fromSql
            WHERE $where ORDER BY c.id DESC$limitSql", $args);
        //  The deputations of the calls on screen, in one query: dates, closing, sign-off.
        $jobsBy = [];
        if ($rows) {
            $ids = array_map(fn($r0) => (int)$r0['id'], $rows);
            foreach (ops_all("SELECT call_id, stage, scheduled_date, inspection_start_date, inspection_end_date, inspection_dates, closed_flag, closed_at, report_approval
                              FROM jobs WHERE call_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")", $ids) as $jr) $jobsBy[(int)$jr['call_id']][] = $jr;
        }
        foreach ($rows as &$r) {
            $r['reg'] = function_exists('call_reg_facts') ? call_reg_facts($r, $jobsBy[(int)$r['id']] ?? []) : [];
            $r['lead'] = call_lead_times($r);
            // Prefer the coordinator the call was actually forwarded to, by name;
            // fall back to the executing office's default coordinator.
            $named = trim(((string)($r['coord_fname'] ?? '')) . ' ' . ((string)($r['coord_lname'] ?? '')));
            if ($named === '') $named = (string)($r['coord_uname'] ?? '');
            $r['coordinator_display'] = $named !== '' ? $named : (string)($r['exec_coordinator'] ?? '');
        }
        unset($r);
        if ($exporting) {
            // The export honours the same commercial gates as the screen: credit and
            // the cost figure are only columns for those permitted to see them.
            $seeCredit = can('data.credit') || is_master();
            $seeCost   = can('data.profitability') || (function_exists('can_see_salary') && can_see_salary()) || is_master();
            $head = [TH('call'), T('client'), T('vendor') . ' / site', T('sbu'), 'Activity',
                'Contracting ' . T('office'), 'Executing ' . T('office')];
            if ($seeCredit) $head[] = 'Credit to give';
            array_push($head, 'Coordinator', T('engineer'), 'Received', 'Forwarded', 'Allocated', 'Required by', 'Scheduled',
                'Received to forwarded (days)', 'Forwarded to allocated (days)', 'Received to scheduled (days)',
                'Delay vs required (days)', THP('job') . ' count');
            if ($seeCost) $head[] = 'Cost incurred';
            $head[] = 'Status';
            //  Owner, 29 Nov 2026 — the CSV carries every column the screen can show
            //  (added at the end so existing spreadsheets keep their columns).
            array_push($head, T('client') . "'s call no.", T('client') . ' PO no.', 'Contract no.', 'Reporting', 'Report types', 'Engagement', 'Ends');
            //  Owner, 4 Dec 2026 — the register's colour, whose desk it is on and the day it was completed.
            array_push($head, 'Stage', 'Waiting with', 'Days waiting', 'Next step', 'Inspection from', 'Inspection to', 'Completed on', 'Days late');
            $csv = [$head];
            foreach ($rows as $c) {
                $st = function_exists('opk_progress_label') ? opk_progress_label($c) : (($c['status'] ?? '') === 'CLOSED' ? 'Closed' : ((int)$c['job_count'] === 0 ? 'To schedule' : 'In progress'));
                $L = $c['lead'];
                $row = [$c['call_code'], $c['client_disp'] ?: $c['client_name'], $c['vendor_name'],
                    lk_options_or('sbu', OPS_SBUS)[$c['sbu']] ?? $c['sbu'],
                    $c['activity_id'] ? lk_value_path($c['activity_id']) : '',
                    $c['ibo_office_name'] ?? '', $c['exec_office_name'] ?? ''];
                if ($seeCredit) $row[] = (float)($c['expected_credit'] ?? 0);
                array_push($row, $c['coordinator_display'] ?? ($c['exec_coordinator'] ?? ''), $c['inspector_name'] ?? '',
                    fdate($c['call_received_date'], ''), fdate(substr((string)($c['forwarded_at'] ?? ''), 0, 10), ''),
                    fdate(substr((string)($c['allocated_at'] ?? ''), 0, 10), ''),
                    fdate($c['inspection_required_date'], ''), fdate($c['sched_date'] ?? '', ''),
                    $L['to_forward'] ?? '', $L['to_allocate'] ?? '', $L['to_schedule'] ?? '', $L['delay'] ?? '',
                    (int)$c['job_count']);
                if ($seeCost) $row[] = (float)($c['cost_incurred'] ?? 0);
                $row[] = $st;
                $fqx = (string)($c['reporting_frequency'] ?? '');
                $fql = ($fqx === '' || $fqx === 'NOREPORT') ? 'No report' : (lk_options_or('reporting_frequency', REPORT_FREQ)[$fqx] ?? $fqx);
                $srx = function_exists('sched_resolve') ? sched_resolve($c, $c['executing_office_id'] ?? null) : ['label' => '', 'end' => '', 'count' => 0];
                array_push($row, (string)($c['client_call_ref'] ?? ''), (string)($c['supply_po_ref'] ?? ''),
                    trim((string)($c['resolved_contract_number'] ?? $c['contract_number'] ?? '')), $fql,
                    str_replace(',', ' · ', (string)($c['deliverables'] ?? '')), (string)($srx['label'] ?? ''),
                    (!empty($srx['end']) && ($srx['count'] ?? 0) > 1) ? fdate($srx['end'], '') : '');
                $g = $c['reg'] ?? [];
                array_push($row, function_exists('opk_stage_label') ? opk_stage_label((string)($c['opk_stage'] ?? '')) : '', (string)($g['with'] ?? ''),
                    $g['since'] ?? '', (string)($g['next'] ?? ''), fdate($g['start'] ?? '', ''), fdate($g['end'] ?? '', ''),
                    fdate($g['completed'] ?? '', ''), $g['late'] ?? '');
                $csv[] = $row;
            }
            $fn = 'calls-' . ($fStage !== '' ? strtolower($fStage) . '-' : '') . date('Y-m-d');
            if (($_GET['export'] ?? '') === 'xlsx' && function_exists('tapi_xlsx') && !headers_sent() && ($bytes = tapi_xlsx($csv, 'Calls')) !== null) {
                header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
                header('Content-Disposition: attachment; filename="' . $fn . '.xlsx"'); header('Cache-Control: no-store');
                echo $bytes; exit;
            }
            csv_download($fn . '.csv', $csv);
        }
        view('ops/calls', ['rows' => $rows, 'q' => $q, 'minCost' => $_GET['mincost'] ?? '',
            'fContract' => $fContract, 'fQuote' => $fQuote, 'fKpi' => $fKpi,
            'fStage' => $fStage, 'stageCounts' => $stageCounts, 'overdueCount' => $overdueCount, 'allCount' => $allCount, 'openCount' => $openCount,
            'regF' => $regF,
            'total' => $total, 'per' => $per, 'perSizes' => $perSizes, 'page' => $page, 'pages' => $pages]); return;
    }
    if ($route === 'call-new' || $route === 'call-edit') {
        ops_require(can('ops.call.create') || is_master(), 'Only operations / coordinators can create ' . Tlp('call') . '.');
        $call = null;
        if ($route === 'call-edit') {
            $call = ops_one("SELECT * FROM calls WHERE id=?", [(int)($_GET['id'] ?? 0)]);
            if (!$call) { http_response_code(404); view('notfound'); return; }
            //  B2 — branch scope before the form is shown or saved: the two
            //  offices of the work order (executing, contracting), nobody else.
            ops_require(call_view_scope_allows($call), 'This ' . Tl('call') . ' is outside your office / branch scope.');
            //  OK-07 (owner, 29 Nov 2026) — only the office that raised it edits it.
            //  The office it was forwarded to opens, allocates and runs it.
            ops_require(call_edit_scope_allows($call), 'Only the ' . Tl('office') . ' that raised this ' . Tl('call')
                . ' (its contracting ' . Tl('office') . ', ' . (string) (office(call_raising_office($call))['name'] ?? '—') . ') can edit it. '
                . 'You can still open it, allocate it and run it from the ' . Tl('call') . ' page.');
        }
        // Raised straight off a won quotation: the client, the contract number,
        // the commercials and the business unit come across so nobody has to
        // remember them. Sales used to hand over by telling somebody.
        if ($route === 'call-new' && !empty($_GET['quote'])) {
            $fromQ = ops_one("SELECT * FROM quotations WHERE id=?", [(int)$_GET['quote']]);
            if ($fromQ) {
                $call = [
                    'quotation_id'    => (int)$fromQ['id'],
                    'client_id'       => $fromQ['client_id'] ?? null,
                    // The manufacturer / vendor site chosen on the quote comes across
                    // so the work-order's site dropdown is already set to it.
                    'vendor_id'       => $fromQ['vendor_id'] ?? null,
                    'contract_number' => $fromQ['contract_number'] ?? '',
                    'sbu'             => $fromQ['sbu'] ?? '',
                    'ibo_office_id'   => $fromQ['office_id'] ?? (current_user()['home_office_id'] ?? null),
                ];
            }
        }
        //  Owner, 6 Dec 2026 — a client's portal request (?from_request=) or a won deal's
        //  "Raise order" (?from_opp=) opens THIS form, filled in; the form's own checks apply
        //  and the request / deal is linked when it is saved (call_new_link_origin()).
        if ($route === 'call-new' && $method !== 'POST' && (!empty($_GET['from_request']) || !empty($_GET['from_opp']))) {
            $oKind = !empty($_GET['from_request']) ? 'request' : 'opp';
            [$oCall, $oErr] = call_origin_prefill($oKind, (int)($_GET['from_request'] ?? $_GET['from_opp']));
            if ($oErr !== '') { flash($oErr, 'error'); redirect($oKind === 'request' ? '/portal-users' : '/opportunity?id=' . (int)$_GET['from_opp']); }
            if (is_array($oCall)) $call = $oCall;
        }
        //  "Copy this call" (owner, 6 Dec 2026, decision I): the form opens filled from that call;
        //  the dates are typed new and the number is given on save. Only a call you may open.
        if ($route === 'call-new' && !empty($_GET['copy'])) {
            $copyOf = ops_one("SELECT * FROM calls WHERE id=?", [(int)$_GET['copy']]);
            if ($copyOf) {
                //  Owner, 8 Dec 2026 (N-15): only the office holding the contract copies its calls — the
                //  executing office of another office's contract asks that office ("Ask to …").
                ops_require(call_edit_scope_allows($copyOf), 'Only the office holding the contract can copy this ' . Tl('call') . '. Ask that office to raise it.');
                $call = call_prefill_from_call((int)$copyOf['id']);
                $call['_copy_of'] = (string)$copyOf['call_code'];
            }
        }
        // Raised FROM a contract (the normal path). Acceptance is given to the
        // quotation; the contract number is registered off that acceptance; then
        // inspection / deputation calls are raised from the contract — often on a
        // later day, and as many as the work needs. So the client, the contract
        // number, the business unit and the managing office come across from the
        // contract row and its originating quotation, and the first call under a
        // brand-new contract is prefilled just like the ones that follow it.
        // Accepts the contract row id (?contract_id=) or a bare number (?contract=).
        if ($route === 'call-new' && empty($call['client_id'])) {
            $ct = null;
            if (!empty($_GET['contract_id'])) $ct = ops_one("SELECT * FROM partner_contracts WHERE id=?", [(int)$_GET['contract_id']]);
            elseif (!empty($_GET['contract'])) $ct = ops_one("SELECT * FROM partner_contracts WHERE contract_number=? ORDER BY id DESC LIMIT 1", [trim((string)$_GET['contract'])]);
            if ($ct) {
                $fromQ = !empty($ct['quotation_id']) ? ops_one("SELECT * FROM quotations WHERE id=?", [(int)$ct['quotation_id']]) : null;
                // Business unit and activity carry from the quotation so the call
                // (and the job it allocates) start already coded. Activity comes
                // from the quote's line — when every line shares one activity it is
                // unambiguous; otherwise leave it for the coordinator to pick.
                $qActId = 0; $qSbu = (string)($fromQ['sbu'] ?? '');
                if ($fromQ) {
                    $la = ops_all("SELECT DISTINCT activity_id FROM quote_lines WHERE quote_id=? AND activity_id IS NOT NULL AND activity_id<>0", [(int)$fromQ['id']]);
                    if (count($la) === 1) $qActId = (int)$la[0]['activity_id'];
                    if ($qSbu === '') { $ls = ops_one("SELECT sbu FROM quote_lines WHERE quote_id=? AND sbu<>'' LIMIT 1", [(int)$fromQ['id']]); $qSbu = (string)($ls['sbu'] ?? ''); }
                }
                $call = [
                    'quotation_id'    => ((int)($ct['quotation_id'] ?? 0)) ?: null,
                    'client_id'       => ($ct['partner_id'] ?? null) ?: ($fromQ['client_id'] ?? null),
                    'vendor_id'       => $fromQ['vendor_id'] ?? null,
                    'contract_number' => ((string)($ct['contract_number'] ?? '')) ?: (string)($fromQ['contract_number'] ?? ''),
                    'sbu'             => ((string)($ct['sbu'] ?? '')) ?: $qSbu,
                    'activity_id'     => $qActId ?: null,
                    // The office is set ONCE at contract registration and carries from
                    // here. The call's managing / contracting office is the contract's
                    // branch; the quote office and the raiser's home office are only
                    // fallbacks for a contract registered before the branch was captured.
                    'ibo_office_id'   => ((int)($ct['branch_id'] ?? 0)) ?: (($fromQ['office_id'] ?? null) ?: (current_user()['home_office_id'] ?? null)),
                    // The coordinator the manager nominated when endorsing the
                    // contract carries onto the call, so it opens already owned.
                    'coordinator_id'  => ((int)($ct['coordinator_id'] ?? 0)) ?: null,
                ];
            }
        }
        // Point 3 — the commercial detail comes forward too. The purchase order
        // sitting on this contract, the line still open on it, and the rate and
        // unit the client agreed to are all already recorded; asking for them
        // again here is how the work order and the order end up disagreeing.
        // Only fills what is unambiguous, and never overwrites anything already set.
        if ($route === 'call-new' && function_exists('call_commercial_prefill')) {
            $ctId = (int)($_GET['contract_id'] ?? 0);
            if (!$ctId && !empty($call['contract_number']))
                $ctId = (int)ops_val("SELECT id FROM partner_contracts WHERE contract_number=? ORDER BY id DESC LIMIT 1",
                                     [(string)$call['contract_number']]);
            $cp = call_commercial_prefill($ctId, (int)($_GET['po_id'] ?? 0));
            if (!empty($cp['po_id'])) {
                if (!is_array($call)) $call = [];
                foreach (['po_id', 'po_line_item_id', 'billable_rate', 'billable_basis'] as $k) {
                    $v = $cp[$k] ?? null;
                    if ($v === null || $v === '' || $v === 0) continue;
                    if (($call[$k] ?? '') === '' || ($call[$k] ?? null) === null) {
                        $call[$k] = $v;
                        //  OA-07 (owner, 29 Nov 2026): the 45,000 that "came by itself" was
                        //  this — the contract's only PO and its only open line. Said
                        //  under the rate box itself, not on another step.
                        if ($k === 'billable_rate') $call['_rate_from'] = ($cp['from']['po_id'] ?? 'the purchase order') . ' (its only open line)';
                    }
                }
                // Said out loud on the form, because a rate that appeared by itself
                // is a rate nobody checks.
                $call['_prefill_note'] = 'Read off ' . ($cp['from']['po_id'] ?? 'the purchase order')
                    . (!empty($cp['billable_rate']) ? ' — including the agreed rate' : '') . '.';
            }
            // A work order raised straight from an order: seed the client from it too.
            if (!empty($_GET['po_id']) && empty($call['client_id'])) {
                $poRow = ops_one("SELECT partner_id, contract_id FROM partner_purchase_orders WHERE id=?", [(int)$_GET['po_id']]);
                if ($poRow) {
                    if (!is_array($call)) $call = [];
                    $call['client_id'] = (int)$poRow['partner_id'];
                    if (empty($call['contract_number']) && (int)($poRow['contract_id'] ?? 0))
                        $call['contract_number'] = (string)ops_val("SELECT contract_number FROM partner_contracts WHERE id=?", [(int)$poRow['contract_id']]);
                }
            }
        }
        // A direct call with no contract (the "none of these" fallback from the
        // raise-call picker, or an ARC draw-down): just seed the client.
        if ($route === 'call-new' && empty($call['client_id']) && !empty($_GET['client_id'])) {
            $call = ['client_id' => (int)$_GET['client_id'], 'ibo_office_id' => (current_user()['home_office_id'] ?? null)];
        }
        // T9 — carry the allocation "format" forward across a contract. Once a call
        // has been set up on a contract (its deliverables, chargeable heads,
        // reporting frequency and inspection type), a new call under the SAME
        // contract number inherits that format so it is not re-entered each time.
        // Only fills blanks — anything already carried from the quote wins, and
        // the coordinator can still change every field before saving.
        if ($route === 'call-new') {
            $cn = trim((string)((is_array($call) ? ($call['contract_number'] ?? '') : '') ?: ($_GET['contract'] ?? '')));
            if ($cn !== '') {
                $prev = ops_one("SELECT inspection_type, activity_id, deliverables, chargeable_heads,
                                        reporting_frequency, report_custom_days, executing_office_id
                                 FROM calls WHERE contract_number=? ORDER BY id DESC LIMIT 1", [$cn]);
                if ($prev) {
                    if (!is_array($call)) $call = [];
                    foreach ($prev as $k => $v)
                        if ($v !== null && $v !== '' && ($call[$k] ?? '') === '') $call[$k] = $v;
                }
            }
        }
        if ($method === 'POST') {
            $b = $_POST;
            // The "read off PO X" note describes what the form OPENED with. Once
            // something has been submitted, the person may have chosen a different
            // order — so the claim is dropped rather than left standing over an
            // answer it no longer describes.
            if (is_array($call)) unset($call['_prefill_note'], $call['_rate_from']);
            // A call under a registered contract can only be raised once that
            // contract is OPEN — i.e. a manager has endorsed it and the branch
            // manager has approved it. A contract still PENDING is not ready for
            // operations. (A direct call whose number is not a registered contract
            // is unaffected — that is an ARC / typed number.) Master may override.
            //  Owner, 29 Nov 2026 (Operations test book OA-07, decision 1 "as per your
            //  recommendation"): the contract number is checked against the register.
            //    · registered to ANOTHER client → refused, for everyone;
            //    · not registered at all → allowed, but only once the person ticks
            //      "Save anyway"; the call then keeps showing "not in the contract
            //      register" (call_contract_gap()) until it is registered;
            //    · registered but not open → refused (call-new) as before; Master
            //      Admin may still go ahead, now by ticking "Save anyway" instead of
            //      the check being skipped without a word.
            //  Only a number this save adds or changes is checked, so an old call is
            //  never stopped by what it already carried.
            $cnum = trim((string)($b['contract_number'] ?? ''));
            $cnChanged = $cnum !== '' && (!$call || trim((string)($call['contract_number'] ?? '')) !== $cnum);
            if ($cnChanged) {
                $cliId = (int)($b['client_id'] ?? ($call['client_id'] ?? 0));
                $ctRows = ops_all("SELECT id, partner_id, open_status FROM partner_contracts WHERE contract_number=? ORDER BY id DESC", [$cnum]) ?: [];
                $mineCt = null; $otherCt = null;
                foreach ($ctRows as $r) {
                    if ((int)($r['partner_id'] ?? 0) === $cliId || (int)($r['partner_id'] ?? 0) === 0) { $mineCt = $mineCt ?: $r; }
                    else $otherCt = $otherCt ?: $r;
                }
                if (!$mineCt && $otherCt && $cliId) {
                    $owner = (string) ops_val("SELECT COALESCE(NULLIF(display_name,''), legal_name) FROM business_partners WHERE id=?", [(int)$otherCt['partner_id']]);
                    view('ops/call_form', array_merge(call_form_vars($call, $b), ['errorFields' => ['contract_number'], 'error' =>
                        'Contract ' . $cnum . ' belongs to ' . ($owner ?: 'another ' . Tl('client')) . ', not to the ' . Tl('client') . ' on this ' . Tl('call')
                        . '. Pick this ' . Tl('client') . '\'s own contract, or leave the box empty. Nothing was saved yet.']));
                    return;
                }
                if (!$ctRows && empty($b['contract_unreg_ok'])) {
                    view('ops/call_form', array_merge(call_form_vars($call, $b), ['errorFields' => ['contract_number'],
                        'contractAck' => ['field' => 'contract_unreg_ok', 'text' => 'Save anyway — the contract will be registered later'],
                        'error' => 'Contract ' . $cnum . ' is not in the contract register. If the ' . Tl('client') . ' has sent work before the paperwork, tick "Save anyway" beside the box and save again — the '
                            . Tl('call') . ' will keep saying the contract is not registered until it is. Otherwise correct the number. Nothing was saved yet.']));
                    return;
                }
                if ($route === 'call-new' && $mineCt && strtoupper((string)($mineCt['open_status'] ?? 'OPEN') ?: 'OPEN') !== 'OPEN'
                    && (!is_master() || empty($b['contract_open_ok']))) {
                    $why = 'Contract ' . $cnum . ' is not open yet — it needs a manager to endorse it and the branch manager to approve it (Contract openings) before ' . Tlp('call') . ' can be raised against it.';
                    view('ops/call_form', array_merge(call_form_vars($call, $b), ['errorFields' => ['contract_number'], 'error' =>
                        $why . (is_master() ? ' As Master Admin you may still go ahead: tick "Save anyway" beside the box and save again.' : ''),
                        'contractAck' => is_master() ? ['field' => 'contract_open_ok', 'text' => 'Save anyway — I am raising it before the contract is opened (Master Admin)'] : null]));
                    return;
                }
            }
            // The owner's rule D-12: a blacklisted, inactive, on-hold or blocked
            // customer gets no new work order. Editing one already raised is not
            // new business and is left alone.
            $holdCid = (int)($b['client_id'] ?? ($call['client_id'] ?? 0));
            if ($holdCid && !$call && ($tb = partner_trade_block($holdCid)) !== '') {
                view('ops/call_form', array_merge(call_form_vars($call, $b), ['errorFields' => ['client_id'], 'error' => $tb]));
                return;
            }
            $execOffice = ($b['executing_office_id'] ?? '') !== '' ? (int)$b['executing_office_id'] : null;
            // Default the managing / contracting office when it is left blank. The
            // CONTRACT is the source of truth: a call raised under a registered
            // contract must bill from THAT contract's branch — the one chosen at
            // quote/registration time — not from whoever happens to raise the call.
            // Silently substituting the raiser's own office here is exactly how a
            // deal's branch got lost on the way to the invoice. Only when there is
            // no contract do we fall back to the raiser's home office.
            if (($b['ibo_office_id'] ?? '') === '') {
                $ctBranch = 0;
                $cnum = trim((string)($b['contract_number'] ?? ''));
                if ($cnum !== '') {
                    try { $ctBranch = (int)ops_val("SELECT branch_id FROM partner_contracts WHERE contract_number=? AND branch_id IS NOT NULL ORDER BY id DESC LIMIT 1", [$cnum]); }
                    catch (Throwable $e) { $ctBranch = 0; }
                }
                $b['ibo_office_id'] = ($call['ibo_office_id'] ?? '') ?: ($ctBranch ?: (current_user()['home_office_id'] ?? ''));
            }
            $mngOffice = ($b['ibo_office_id'] ?? '') !== '' ? (int)$b['ibo_office_id'] : null;
            //  OA-01.1 (owner, 29 Nov 2026 — "Ahmedabad cannot issue calls for Mumbai
            //  clients"): the contracting office must be one the person works for.
            //  Checked when it is set or changed, so an old call is not stopped.
            $iboChanged = !$call || (int)($call['ibo_office_id'] ?? 0) !== (int)($mngOffice ?? 0);
            if ($mngOffice && $iboChanged && !scope_allows($mngOffice)) {
                $on = (string)(office($mngOffice)['name'] ?? 'that office');
                view('ops/call_form', array_merge(call_form_vars($call, $b), ['errorFields' => ['ibo_office_id'], 'error' =>
                    'You can raise ' . Tlp('call') . ' only for your own ' . Tl('office') . '. ' . $on . ' holds this order'
                    . ($cnum !== '' ? ' (contract ' . $cnum . ')' : '') . ', so a coordinator of ' . $on . ' raises it. '
                    . 'If the work is to be done by another branch, keep your own ' . Tl('office') . ' as the contracting ' . Tl('office')
                    . ' and choose the other branch as the executing ' . Tl('office') . '. Nothing was saved yet.']));
                return;
            }
            $crossOffice = $execOffice && (!$mngOffice || $mngOffice !== $execOffice);
            // §a.viii — when the contracting office is not the executing office, the
            // contracting office owes the executing office a credit in rupees. Say so
            // in those words rather than reporting a bare validation failure.
            if ($crossOffice && (($b['expected_credit'] ?? '') === '' || (float)$b['expected_credit'] <= 0)) {
                $ex = credit_explainer($mngOffice, $execOffice);
                // array_merge, not "+": the union operator keeps the left-hand
                // value, which would silently drop the message.
                view('ops/call_form', array_merge(call_form_vars($call, $b),
                    ['error' => $ex['text'] . ' Enter that amount before saving.',
                     'errorFields' => ['expected_credit']]));
                return;
            }
            // §when — the shape of the engagement decides the dates, and the
            // arithmetic lives in schedule.php so the form, the register and the
            // allocation all read the same answer. A continuous run of five days
            // is five WORKING days: Sundays and this branch's public holidays are
            // stepped over, not counted.
            $b['engagement_type'] = (string)($b['engagement_type'] ?? 'SINGLE');
            if (!isset(ENGAGEMENT_TYPES[$b['engagement_type']])) $b['engagement_type'] = 'SINGLE';
            $wd = array_values(array_filter(array_map('intval', (array)($b['schedule_weekdays'] ?? []))));
            $b['schedule_weekdays'] = implode(',', $wd);
            $b['inspection_dates']  = implode(',', call_dates_parse(implode(',', (array)($b['inspection_dates'] ?? []))));
            // Days the coordinator has decided will be worked despite falling on
            // a Sunday or a holiday. Recorded, because it is a decision.
            //  Owner, 4 Dec 2026: only the drawn date panel posts these (force_dates_seen);
            //  a Save before it loaded keeps what was saved rather than wiping the ticks.
            if (empty($b['force_dates_seen']) && $call) $b['force_dates'] = call_dates_parse((string)($call['force_dates'] ?? ''));
            $b['force_dates'] = implode(',', call_dates_parse(implode(',', (array)($b['force_dates'] ?? []))));
            if (!isset(MANMONTH_BASES[(string)($b['manmonth_basis'] ?? '')])) $b['manmonth_basis'] = '';
            $sr = sched_resolve($b, $execOffice ?: ($b['ibo_office_id'] ?? null),
                                ($b['inspection_required_date'] ?? '') ?: null,
                                (int)($b['client_id'] ?? 0) ?: null);
            $dates = $sr['dates'];
            // §WO-3 — hard stops before anything is saved: the schedule cannot
            // book more days than the order sold, and no visit may fall after the
            // contract's validity date.
            $limitErr = call_schedule_limit_error($b, $dates);
            if ($limitErr !== '') {
                view('ops/call_form', array_merge(call_form_vars($call, $b),
                    ['error' => $limitErr, 'errorFields' => ['inspection_dates']]));
                return;
            }
            // The worked-out dates are stored, so nothing downstream has to
            // recompute them and nothing can disagree about what was booked.
            $b['inspection_dates']  = implode(',', $dates);
            $b['schedule_end_date'] = ($b['engagement_type'] === 'PATTERN')
                ? (string)($b['schedule_end_date'] ?? '')     // the "repeat until" the user typed
                : (string)$sr['end'];
            // §13 — rate x quantity, computed here and not read from the form, so a
            // stale or hand-edited total can never reach the register. The quantity
            // defaults to the number of visit dates: one for a single day, the
            // count for several, and the expanded count for a repeating pattern.
            $rate = (float)($b['billable_rate'] ?? 0);
            $qty  = (float)($b['billable_qty'] ?? 0);
            // A repeating pattern is expanded into real dates HERE, so the browser
            // could not have known the count when it posted. Unless somebody typed
            // a quantity, it is the number of visit dates after expansion.
            $qtyAuto = ($b['billable_qty_auto'] ?? '1') !== '0';
            //  CR-02 (owner, 3 Dec 2026): the quantity is counted in the unit the PRICE is in —
            //  a three-month posting on a man-day rate is its working days (e.g. 78), on a
            //  man-month rate its claimable man-months (e.g. 3); a single day on a man-month
            //  rate is 1 ÷ the days of a man-month (answer 2 B). A quantity typed by hand wins.
            $clientIdQ = (int)($b['client_id'] ?? 0) ?: null;
            if ($qty <= 0 || $qtyAuto) $qty = sched_billing_units((string)($b['billable_basis'] ?? ''), $sr, $b, $clientIdQ);
            $b['billable_qty'] = $qty;
            if ($rate > 0) $b['billable_value'] = round($rate * $qty, 2);
            // §credit — the credit is agreed per man-day and totalled off the
            // same quantity, so a six-day call cannot carry one day's credit.
            // Done here as well as in the browser: a figure that only exists if
            // JavaScript ran is a figure that will one day be wrong.
            //  OA-05 (owner, 29 Nov 2026 — release 3): the credit basis follows the
            //  quotation's unit when none is chosen. Man-day: the total IS rate × man-days
            //  (a typed-over total is not accepted). Man-month / lump sum / other: the
            //  credit is what was typed.
            $ct = strtoupper(trim((string)($b['credit_type'] ?? '')));
            if ($ct === '' && in_array((string)($b['billable_basis'] ?? ''), ['MANDAY', 'MANMONTH'], true)) $b['credit_type'] = $ct = (string)$b['billable_basis'];
            $creditRate = (float)($b['credit_rate'] ?? 0);
            //  CR-02 (owner, 3 Dec 2026): the credit is counted in its OWN unit — per man-day ×
            //  the man-days, per man-month × the man-months (the same quantity as the client's
            //  when both are in the same unit). Answer 1 B: the worked-out total may be typed
            //  over, with the reason why, kept on the call and in History.
            //  CR-03 (owner, 3 Dec 2026): an AGREED credit is locked — its basis and rate stay as
            //  agreed, no typing over; the total still follows the real days (answer 1 A). If the
            //  work moves to another executing office the agreement no longer applies.
            if ($call && function_exists('credit_is_agreed') && credit_is_agreed($call)
                && (int)($b['executing_office_id'] ?? 0) === (int)$call['executing_office_id']) {
                $b['credit_type'] = (string)$call['credit_type']; $b['credit_rate'] = (string)$call['credit_rate'];
                $b['expected_credit_auto'] = '1'; $b['credit_override_reason'] = '';
                if (!credit_per_unit($call)) $b['expected_credit'] = (string)$call['expected_credit'];
            }
            $crErr = credit_work_out($b, credit_units($b['credit_type'] ?? '', (string)($b['billable_basis'] ?? ''), $sr, $qty, $b, $clientIdQ));
            if ($crErr !== '') {
                view('ops/call_form', array_merge(call_form_vars($call, $b), ['error' => $crErr, 'errorFields' => ['credit_override_reason']]));
                return;
            }
            // The client's expected date is the first visit, so the two never disagree.
            if ($dates && ($b['inspection_required_date'] ?? '') === '') $b['inspection_required_date'] = $dates[0];
            //  Owner, 22 Nov 2026 (Operations test book F-OP-03, Q-OP-01/02/03): the
            //  received date, the client's required date and the unit rate are checked
            //  before anything is saved. An existing call is only checked on what this
            //  save actually changes, so an unrelated edit is never blocked by old data.
            [$entryErr, $entryBad] = call_entry_problems($b, $call);
            //  Owner, 28/29 Nov 2026 (Inspection call screen, Q1 "as per
            //  recommendation"): the boxes marked with a red * must be filled on a
            //  new call. An existing call is only stopped when one of them is
            //  emptied by this save, so old calls missing a value stay editable.
            if ($entryErr === '') [$entryErr, $entryBad] = call_required_problems($b, $call);
            if ($entryErr !== '') {
                view('ops/call_form', array_merge(call_form_vars($call, $b), ['error' => $entryErr, 'errorFields' => $entryBad]));
                return;
            }
            //  TPIA Phase 1 / D1 (owner, 25 Nov 2026) — the client's call number is
            //  optional and may repeat. A repeat for the same client only WARNS and
            //  lists the other call(s); the person decides. Nothing is blocked or
            //  merged; the acknowledged repeat is written to History below.
            foreach (['client_call_ref', 'supply_po_ref', 'offered_scope'] as $tf) $b[$tf] = trim((string)($b[$tf] ?? ''));
            $dupAck = '';
            $refChanged = $b['client_call_ref'] !== '' && (!$call || trim((string)($call['client_call_ref'] ?? '')) !== $b['client_call_ref']);
            if ($refChanged) {
                $dupRef = call_client_ref_dups($b['client_call_ref'], (int)($b['client_id'] ?? 0), (int)($call['id'] ?? 0));
                if ($dupRef['rows'] || $dupRef['hidden']) {
                    if (empty($b['client_ref_dup_ok'])) {
                        view('ops/call_form', array_merge(call_form_vars($call, $b), ['dupRef' => $dupRef, 'errorFields' => ['client_call_ref'],
                            'error' => ucfirst(Tl('client')) . "'s call no. " . $b['client_call_ref'] . ' is already on another ' . Tl('call')
                                . '. Check the list beside the box, then tick "Save anyway" if this is a separate request. Nothing was saved yet.']));
                        return;
                    }
                    $dupAck = implode(', ', array_column($dupRef['rows'], 'call_code')) . ($dupRef['hidden'] ? ' (+' . (int)$dupRef['hidden'] . ' outside this branch)' : '');
                }
            }
            $fields = call_save_fields();
            // Drop any field whose column is missing (partial upload) so the whole
            // save cannot crash on one unknown column — it is added on next boot.
            if (function_exists('existing_columns_only')) $fields = existing_columns_only('calls', $fields);
            $wasForwarded = $call ? ($call['executing_office_id'] ?? null) : null;
            $forwardNow = $execOffice && !$wasForwarded; // first time it gets an executing branch
            // §b — forwarding is the moment the work leaves this desk: somebody
            // will travel to the site, and somebody will be invoiced for it. Neither
            // is possible against a master record that is only a name, so the gaps
            // are named and the call is handed back rather than sent on. Only the
            // first forward is gated — a call already out in the world stays
            // editable, or a typo would become impossible to correct.
            if ($forwardNow) {
                $gaps = [];
                $cm = partner_missing_text((int)($b['client_id'] ?? 0), 'client');
                if ($cm) $gaps[] = 'The ' . Tl('client') . ' record is missing ' . $cm . '.';
                $vm = partner_missing_text((int)($b['vendor_id'] ?? 0), 'site');
                if ($vm) $gaps[] = 'The site record is missing ' . $vm . '.';
                if ($gaps) {
                    // Name the boxes as well as the problem. A message at the top
                    // of a long form, with nothing on the form itself, is what
                    // made this read as "Save is not working".
                    $bad = [];
                    if ($cm) $bad[] = 'client_id';
                    if ($vm) $bad[] = 'vendor_id';
                    view('ops/call_form', array_merge(call_form_vars($call, $b), ['errorFields' => $bad, 'error' =>
                        implode(' ', $gaps) . ' Complete the master under '
                        . T('client') . 's & ' . T('vendor') . 's before forwarding this '
                        . Tl('call') . ' to an executing ' . Tl('office')
                        . ' — the ' . Tl('engineer') . ' needs somewhere to go and somebody to ask for,'
                        . ' and the invoice needs a tax identity. Leave the executing '
                        . Tl('office') . ' blank to save what you have so far.']));
                    return;
                }
            }
            $notifyMgr = !empty($b['notify_manager']) ? 1 : 0;
            // §i — the report types are a multi-select, so they arrive as an array
            // and are stored as a CSV of report-type codes: the same shape the job
            // uses, which is what lets them be handed over untouched at allocation.
            $b['deliverables'] = implode(',', array_filter((array)($b['deliverables'] ?? [])));
            // §svc — the service line decides the report format. When a service
            // line is chosen and no report types were ticked by hand, allocate
            // the format(s) that service owes (client-specific if one is mapped,
            // else the house default). A smart default — the coordinator can
            // still tick different ones and those win.
            if (function_exists('svc_report_codes') && trim((string)($b['service_code'] ?? '')) !== '' && trim((string)$b['deliverables']) === '') {
                $svcCodes = svc_report_codes($b['service_code'], (int)($b['client_id'] ?? 0));
                if ($svcCodes) $b['deliverables'] = implode(',', $svcCodes);
            }
            // Which expense headings the client has agreed to pay on top of the
            // fee. A tick here is what later stops the deputation closing until
            // the bill for it is on file.
            $b['chargeable_heads'] = chargeable_heads_from_post($b['chargeable_heads'] ?? []);
            // §11 — the inspection is at the client's own premises: the same
            // partner is both the customer and the site. Flag them as a site
            // partner so they appear in the site list from now on, instead of
            // making somebody go and edit the partner record first.
            $vid = (int)($b['vendor_id'] ?? 0);
            if ($vid && $vid === (int)($b['client_id'] ?? 0))
                $pdo->prepare("UPDATE business_partners SET is_vendor=1 WHERE id=? AND is_vendor=0")->execute([$vid]);
            if ($call) {
                // R9 — refuse the save if someone else changed this call since it was opened.
                if (($stale = stale_edit_block('calls', $call['id'], $b['row_version'] ?? '')) !== '') {
                    view('ops/call_form', array_merge(call_form_vars($call, $b), ['error' => $stale]));
                    return;
                }
                $set = implode(',', array_map(fn($f)=>"$f=?", $fields));
                $vals = array_map(fn($f)=> nzc_call($f, $b[$f] ?? ''), $fields); $vals[] = $call['id'];
                $pdo->prepare("UPDATE calls SET $set WHERE id=?")->execute($vals);
                $pdo->prepare("UPDATE calls SET notify_manager=? WHERE id=?")->execute([$notifyMgr, $call['id']]);
                touch_row_version('calls', $call['id']);
                if ($forwardNow) $pdo->prepare("UPDATE calls SET forwarded_at=?, status='FORWARDED' WHERE id=?")->execute([date('c'), $call['id']]);
                custom_save('call', $call['id'], $b);
                credit_override_log('call', (int)$call['id'], $b, $call);   // CR-02 — a typed-over credit, with its reason, in History
                if (function_exists('credit_after_call_save')) credit_after_call_save((int)$call['id'], $call);   // CR-03 — a new / changed credit is a proposal
                if (function_exists('sp_call_save')) sp_call_save((int)$call['id'], $b, $call);   // owner, 4 Dec 2026 — special-day rates
                if ($dupAck !== '') call_client_ref_dup_log((int)$call['id'], $b['client_call_ref'], $dupAck);
                // Order chain — other POs (owner, 25 Nov 2026). Saving the call replaces its lines.
                if (function_exists('pochain_save') && isset($b['pc_present'])) pochain_save((int)$call['id'], pochain_from_post($b));
                //  Where it is billed (owner, 29 Nov 2026) — chosen once here; the invoice reads it.
                if (function_exists('custid_call_set_location') && array_key_exists('billing_address_id', $b)) custid_call_set_location((int)$call['id'], (int)$b['billing_address_id']);
                // Notify on the office forward, and also when a coordinator is
                // newly named (a same-office hand-off, or a re-assignment) so the
                // person now owning the call actually hears about it.
                $coordNew = (int)($b['coordinator_id'] ?? 0);
                $coordChanged = $coordNew && $coordNew !== (int)($call['coordinator_id'] ?? 0);
                if ($forwardNow || $coordChanged) send_forward_email($call['id']);
                // Carry the edit forward onto any open deputation already raised
                // from this call — dates, days, reporting, formats, contract — so
                // a change made here does not silently leave the field out of date.
                $newCall = ops_one("SELECT * FROM calls WHERE id=?", [$call['id']]);
                [$cfJobs, $cfKept] = call_carry_forward_to_jobs($call, $newCall ?: []);
                $cfMsg = '';
                if ($cfJobs > 0) $cfMsg = " Carried forward to $cfJobs open " . ($cfJobs === 1 ? Tl('job') : Tlp('job')) . '.';
                if ($cfKept > 0) $cfMsg .= " $cfKept field(s) left as they were changed on the " . Tl('job') . '.';
                flash("Call {$call['call_code']} updated." . ($forwardNow ? ' Forwarded — email sent to the branch.' : '') . $cfMsg);
                redirect('/call?id=' . $call['id']);
            } else {
                //  Release 3 (owner, 29 Nov 2026): BRANCH-CLIENT-DDMMYY-BRANCHNO-COMPANYNO,
                //  from the contracting office and the client (call_code_next(), numbering.php).
                $code = function_exists('call_code_next') ? call_code_next((int)($mngOffice ?? 0), (int)($b['client_id'] ?? 0)) : ops_next_code('calls', 'call_code', 'CALL');
                $cols = array_merge(['call_code'], $fields, ['notify_manager','forwarded_at','status','created_by','created_at']);
                $vals = array_merge([$code], array_map(fn($f)=> nzc_call($f, $b[$f] ?? ''), $fields),
                    [$notifyMgr, $execOffice ? date('c') : '', $execOffice ? 'FORWARDED' : 'OPEN', user_name(current_user()), date('c')]);
                $ph = implode(',', array_fill(0, count($cols), '?'));
                $pdo->prepare("INSERT INTO calls (" . implode(',', $cols) . ") VALUES ($ph)")->execute($vals);
                $id = $pdo->lastInsertId();
                touch_row_version('calls', (int)$id);   // F-OP-04 — protected from its first edit
                custom_save('call', $id, $b);
                credit_override_log('call', (int)$id, $b);   // CR-02
                if (function_exists('credit_after_call_save')) credit_after_call_save((int)$id);   // CR-03 — waiting for the executing office
                if (function_exists('sp_call_save')) sp_call_save((int)$id, $b);   // owner, 4 Dec 2026 — special-day rates
                if ($dupAck !== '') call_client_ref_dup_log((int)$id, $b['client_call_ref'], $dupAck);
                if (function_exists('pochain_save') && isset($b['pc_present'])) pochain_save((int)$id, pochain_from_post($b));
                //  Where it is billed (owner, 29 Nov 2026) — chosen once here; the invoice reads it.
                if (function_exists('custid_call_set_location') && array_key_exists('billing_address_id', $b)) custid_call_set_location((int)$id, (int)$b['billing_address_id']);
                $coordNamed = (int)($b['coordinator_id'] ?? 0) > 0;
                if ($execOffice || $coordNamed) send_forward_email($id);
                $originMsg = call_new_link_origin((int)$id, $b);   // owner, 6 Dec 2026 — portal request / deal
                flash("$code created." . $originMsg . ($execOffice ? ' Forwarded to the branch — email sent.'
                    : ($coordNamed ? ' Forwarded to the coordinator — email sent.' : ' Now allocate a job.')));
                redirect('/call?id=' . $id);
            }
        }
        //  F-OP-04 (owner, 22 Nov 2026) — a call saved before versions existed has none,
        //  so two people opening it together had no baseline to compare and the second
        //  save overwrote the first. Stamp one as the form opens: both editors carry it,
        //  and the second save is refused like any other clash.
        if ($route === 'call-edit' && !empty($call['id']) && trim((string)($call['updated_at'] ?? '')) === '') {
            touch_row_version('calls', (int)$call['id']);
            $call['updated_at'] = (string) ops_val("SELECT updated_at FROM calls WHERE id=?", [(int)$call['id']]);
        }
        view('ops/call_form', call_form_vars($call));
        return;
    }
    // Executing office reverts with the credit it requires for a cross-office call.
    if ($route === 'call-credit') {
        $call = ops_one("SELECT * FROM calls WHERE id=?", [(int)($_GET['id'] ?? 0)]);
        if (!$call) { http_response_code(404); view('notfound'); return; }
        ops_require(can('mod.calls.edit') || is_coordinator_level(), 'You cannot set the required credit.');
        ops_require(call_view_scope_allows($call), 'This ' . Tl('call') . ' is outside your office / branch scope.');   // B2 — before saving
        //  CR-03 (owner, 3 Dec 2026): the two offices agree the credit in turn — the office whose
        //  turn it is agrees the figure on the table or counters it; once agreed it is locked
        //  (rate locked, total follows the real days). A Master Admin may reopen it with a reason.
        if ($method === 'POST') {
            $act = strtoupper((string)($_POST['credit_action'] ?? ''));
            if ($act === 'REOPEN') $err = credit_reopen((int)$call['id'], (string)($_POST['reopen_reason'] ?? ''));
            elseif (in_array($act, ['AGREE', 'COUNTER'], true)) $err = credit_act((int)$call['id'], $act, (float)($_POST['credit_counter'] ?? 0));
            else $err = 'Choose Agree or Counter.';
            if ($err !== '') flash($err, 'error');
            else {
                $now = ops_one("SELECT * FROM calls WHERE id=?", [(int)$call['id']]);
                flash($act === 'AGREE' ? 'Credit agreed: ' . fmoney(credit_offer_amount($now)) . ' ' . credit_unit_word($now) . ' — locked.'
                    : ($act === 'REOPEN' ? 'The agreed credit is reopened — waiting for ' . credit_office_name((int)$now['executing_office_id']) . '.'
                    : 'Your counter of ' . fmoney(credit_offer_amount($now)) . ' ' . credit_unit_word($now) . ' has been sent to ' . credit_office_name(credit_turn_office($now)) . '.'));
            }
        }
        redirect('/call?id=' . $call['id']);
    }
    if ($route === 'call') {
        $call = ops_one("SELECT c.*, bp.legal_name client_name, bp.display_name client_disp, v.legal_name vendor_name,
            o.name ibo_name, x.name exec_name, x.coordinator_name, x.coordinator_email, x.manager_name, x.manager_email
            FROM calls c LEFT JOIN business_partners bp ON bp.id=c.client_id
            LEFT JOIN business_partners v ON v.id=c.vendor_id LEFT JOIN offices o ON o.id=c.ibo_office_id
            LEFT JOIN offices x ON x.id=c.executing_office_id WHERE c.id=?", [(int)($_GET['id'] ?? 0)]);
        if (!$call) { http_response_code(404); view('notfound'); return; }
        // MILESTONE 13 — the same guard the job detail two thousand lines below
        // already carries. The call LIST is office/SBU-scoped through
        // scope_clause(), but this fetch-by-id was not: a branch-scoped
        // coordinator who typed another branch's call id was served the record
        // the list had correctly hidden from them. Proven with two branches
        // before it was fixed.
        //  B3 / DEF-OPS-011 — the contracting office may open it too.
        ops_require(call_view_scope_allows($call),
            'This ' . Tl('call') . ' is outside your office / branch scope.');
        $jobs = ops_all("SELECT j.*, i.name inspector_name, i.staff_kind, s.agency subcon_agency FROM jobs j LEFT JOIN inspectors i ON i.id=j.inspector_id LEFT JOIN subcons s ON s.id=j.subcon_id WHERE j.call_id=? ORDER BY j.id DESC", [$call['id']]);
        // lead-time metrics
        $firstJob = $jobs ? end($jobs) : null; // earliest allocated
        $allocDate = $firstJob ? ($firstJob['scheduled_date'] ?: substr($firstJob['created_at'], 0, 10)) : '';
        $fwdDate = $call['forwarded_at'] ? substr($call['forwarded_at'], 0, 10) : '';
        $lead = [
            'client_to_sgs' => days_between($call['call_received_date'], $call['inspection_required_date']),
            'to_executing'  => ($fwdDate && $call['inspection_required_date']) ? days_between($fwdDate, $call['inspection_required_date']) : null,
            'sched_delay'   => ($fwdDate && $allocDate) ? days_between($fwdDate, $allocDate) : null,
            'alloc_date'    => $allocDate,
        ];
        view('ops/call_detail', ['call' => $call, 'jobs' => $jobs, 'lead' => $lead,
            'sameOffice' => call_same_office($call), 'costIncurred' => call_cost_incurred($call['id']),
            // Point 3, the other direction — when this work order has no contract or
            // purchase order on it, the right ones to attach it to, ready to click.
            'linkCands' => function_exists('call_link_candidates') ? call_link_candidates($call) : ['need_contract' => false, 'need_po' => false],
            'canLinkCommercial' => (can('ops.call.create') || is_master()) && call_edit_scope_allows($call)]);   // OK-07 — raising office
        return;
    }
}
function nz($v) { return $v === '' ? null : $v; }
// Normalise a city name and reuse an existing near-match spelling (light auto-correct).
function normalise_city($input) {
    $c = ucwords(strtolower(trim(preg_replace('/\s+/', ' ', $input))));
    if ($c === '') return '';
    $best = null; $bestD = 999;
    foreach (ops_all("SELECT DISTINCT city FROM partner_addresses WHERE city <> ''") as $r) {
        $existing = $r['city'];
        if (strcasecmp($existing, $c) === 0) return $existing;              // exact (case-insensitive)
        $d = levenshtein(strtolower($existing), strtolower($c));
        if ($d < $bestD) { $bestD = $d; $best = $existing; }
    }
    // reuse existing spelling only for a very close match (1-2 edits on a name of decent length)
    if ($best !== null && $bestD <= 2 && strlen($c) >= 5) return $best;
    return $c;
}
// Everything the call form needs, in one place — the error path and the normal
// path used to build this list separately and drifted apart.
// $posted: when a save is refused, re-render with what was typed rather than
// with what is in the database. Losing twenty fields because one was wrong is
// the kind of thing that makes people stop using a system.
//  TPIA Phase 1 / D1 — other work orders of the same client carrying the same
//  client call number. Returns the ones the signed-in person may open, and only
//  a count of any outside their branch (their numbers are not shown).
function call_client_ref_dups($ref, $clientId, $excludeId = 0) {
    $ref = trim((string)$ref); $out = ['ref' => $ref, 'rows' => [], 'hidden' => 0];
    if ($ref === '') return $out;
    $w = "LOWER(TRIM(c.client_call_ref))=LOWER(?) AND c.id<>?"; $a = [$ref, (int)$excludeId];
    if ((int)$clientId > 0) { $w .= " AND c.client_id=?"; $a[] = (int)$clientId; }
    try { $rows = ops_all("SELECT c.id, c.call_code, c.executing_office_id, c.ibo_office_id, c.sbu FROM calls c WHERE $w ORDER BY c.id", $a) ?: []; }
    catch (Throwable $e) { return $out; }
    foreach ($rows as $r) { if (call_view_scope_allows($r)) $out['rows'][] = $r; else $out['hidden']++; }
    return $out;
}
function call_client_ref_dup_log($callId, $ref, $others) {
    if (!function_exists('act_log')) return;
    try { act_log('CALL', (int)$callId, 'SYSTEM', ucfirst(Tl('client')) . "'s call no. " . $ref . ' is also on ' . $others
        . ' — saved as a separate ' . Tl('call') . ' by ' . user_name(current_user()) . '; nothing was merged.'); } catch (Throwable $e) {}
}
// ---- Order chain — other POs on an inspection call (owner, 25 Nov 2026) -----
//  Q1 "Option B", Q2 "Yes". One client's order often passes down a chain:
//  IOCL (end user) orders on L&T (EPC contractor), L&T on KSB (manufacturer),
//  KSB on ABC Castings (sub-vendor, where we inspect). "Client PO no. (placed on
//  the manufacturer)" (calls.supply_po_ref) stays the MAIN PO — the report's P.O.
//  and the PO lock key (D4) are unchanged. The other links are listed here, one
//  line each, every box optional; party names are plain text, so no trader has
//  to be added to the masters first. The role is an editable list.
//  Each PO no. is searchable and opens the same Inspection history; the chain
//  prints as "PO references" on reports and Release Notes not yet issued, and
//  is frozen onto a report the moment it is issued.
const CALL_PO_CHAIN_ROLES = ['END_USER' => 'End user', 'EPC' => 'EPC contractor', 'MANUFACTURER' => 'Manufacturer',
    'TRADER' => 'Trader / stockist', 'SUB_VENDOR' => 'Sub-vendor', 'OTHER' => 'Other'];

function pochain_migrate() {
    $pk = pk_clause();
    try {
        db()->exec("CREATE TABLE IF NOT EXISTS call_po_chain (
            id $pk, call_id INT NOT NULL, seq INT DEFAULT 0,
            placed_by VARCHAR(150) DEFAULT '', placed_on VARCHAR(150) DEFAULT '',
            po_no VARCHAR(80) DEFAULT '', role_code VARCHAR(30) DEFAULT '',
            created_at VARCHAR(30) DEFAULT '')");
    } catch (Throwable $e) {}
    if (function_exists('idx_add')) { try { idx_add('call_po_chain', 'ix_cpc_call', '(call_id)'); idx_add('call_po_chain', 'ix_cpc_po', '(po_no)'); } catch (Throwable $e) {} }
    // The chain as it stood when a report was issued (JSON list of printed lines).
    // Empty on every report issued before this, so their prints never change.
    if (function_exists('ensure_column')) { try { ensure_column('report_docs', 'po_chain_snap', 'TEXT NULL'); } catch (Throwable $e) {} }
    if (function_exists('lk_ensure_type_map')) lk_ensure_type_map('call_po_role', 'Order chain — role of the party ordered on', CALL_PO_CHAIN_ROLES, 'tosrm');
}
/** Is the order-chain table there yet (a site mid-upgrade may not have it)? */
function pochain_ready() {
    static $ok = null;
    if ($ok === null) { try { db()->query("SELECT 1 FROM call_po_chain WHERE 1=0"); $ok = true; } catch (Throwable $e) { $ok = false; } }
    return $ok;
}
/** SQL to add to a calls search: " OR c.id IN (…chain PO LIKE ?)" and its one argument, or ['', []]. */
function pochain_search_sql($alias, $like) {
    if (!pochain_ready()) return ['', []];
    return [" OR $alias.id IN (SELECT call_id FROM call_po_chain WHERE po_no LIKE ?)", [$like]];
}
function pochain_roles() {
    return function_exists('lk_options_or') ? lk_options_or('call_po_role', CALL_PO_CHAIN_ROLES) : CALL_PO_CHAIN_ROLES;
}
/** The chain lines of one call, in order. */
function pochain_lines($callId) {
    if ((int)$callId <= 0) return [];
    try { return ops_all("SELECT * FROM call_po_chain WHERE call_id=? ORDER BY seq, id", [(int)$callId]) ?: []; }
    catch (Throwable $e) { return []; }
}
/** Read the posted rows (pc_by[], pc_on[], pc_po[], pc_role[]); empty rows are dropped. */
function pochain_from_post(array $b) {
    $by = (array)($b['pc_by'] ?? []); $on = (array)($b['pc_on'] ?? []); $po = (array)($b['pc_po'] ?? []); $ro = (array)($b['pc_role'] ?? []);
    $roles = pochain_roles();
    $n = max(count($by), count($on), count($po), count($ro));
    $out = [];
    for ($i = 0; $i < $n; $i++) {
        $r = ['placed_by' => substr(trim((string)($by[$i] ?? '')), 0, 150), 'placed_on' => substr(trim((string)($on[$i] ?? '')), 0, 150),
              'po_no' => substr(trim((string)($po[$i] ?? '')), 0, 80), 'role_code' => trim((string)($ro[$i] ?? ''))];
        if (!isset($roles[$r['role_code']])) $r['role_code'] = '';
        if ($r['placed_by'] === '' && $r['placed_on'] === '' && $r['po_no'] === '') continue;   // a role alone is not a line
        $out[] = $r;
    }
    return $out;
}
/** One line in words: "IOCL → L&T · PO-IOC-1001 · EPC contractor". */
function pochain_line_text(array $r) {
    $who = trim((string)($r['placed_by'] ?? '')) . ((trim((string)($r['placed_by'] ?? '')) !== '' && trim((string)($r['placed_on'] ?? '')) !== '') ? ' → ' : '') . trim((string)($r['placed_on'] ?? ''));
    $role = pochain_roles()[(string)($r['role_code'] ?? '')] ?? '';
    return implode(' · ', array_filter([trim($who), trim((string)($r['po_no'] ?? '')) !== '' ? 'PO ' . trim((string)$r['po_no']) : '', $role], 'strlen'));
}
/**
 * Replace a call's chain with $rows. Returns true when it changed, and then writes
 * the call's History (old → new). Never touches supply_po_ref.
 */
function pochain_save($callId, array $rows) {
    $callId = (int)$callId;
    if ($callId <= 0) return false;
    $old = pochain_lines($callId);
    $txt = fn($list) => implode('; ', array_map('pochain_line_text', $list));
    $key = fn($list) => json_encode(array_map(fn($r) => [(string)$r['placed_by'], (string)$r['placed_on'], (string)$r['po_no'], (string)$r['role_code']], array_values($list)));
    if ($key($old) === $key($rows)) return false;
    $pdo = db();
    $pdo->prepare("DELETE FROM call_po_chain WHERE call_id=?")->execute([$callId]);
    $ins = $pdo->prepare("INSERT INTO call_po_chain (call_id,seq,placed_by,placed_on,po_no,role_code,created_at) VALUES (?,?,?,?,?,?,?)");
    foreach (array_values($rows) as $i => $r) $ins->execute([$callId, $i + 1, $r['placed_by'], $r['placed_on'], $r['po_no'], $r['role_code'], date('c')]);
    if (function_exists('act_log')) {
        // A short subject (the History list) and the full old → new in the body.
        $full = 'Order chain: ' . ($old ? $txt($old) : '(none)') . ' → ' . ($rows ? $txt($rows) : '(none)');
        try { act_log('CALL', $callId, 'SYSTEM', 'Order chain changed by ' . user_name(current_user()) . ' — ' . count($rows) . ' line' . (count($rows) === 1 ? '' : 's') . ' now',
            ['body' => $full]); } catch (Throwable $e) {}
    }
    return true;
}
/** Is this PO no. one of the call's own (its main client PO or a chain line)? Returns the stored spelling. */
function pochain_call_has_po($call, $po) {
    $po = trim((string)$po);
    if ($po === '' || empty($call['id'])) return '';
    if (strcasecmp(trim((string)($call['supply_po_ref'] ?? '')), $po) === 0) return trim((string)$call['supply_po_ref']);
    foreach (pochain_lines((int)$call['id']) as $r) if (strcasecmp(trim((string)$r['po_no']), $po) === 0) return trim((string)$r['po_no']);
    return '';
}
/** Ids of calls carrying this PO no. in their chain. */
function pochain_call_ids_for_po($po) {
    $po = trim((string)$po);
    if ($po === '') return [];
    try { return array_map('intval', array_column(ops_all("SELECT DISTINCT call_id FROM call_po_chain WHERE LOWER(TRIM(po_no))=LOWER(?)", [$po]) ?: [], 'call_id')); }
    catch (Throwable $e) { return []; }
}
/** The printed "PO references" lines for a call: the main client PO first, then the chain. [] when there is no chain. */
function pochain_print_lines_for_call($callId) {
    $lines = pochain_lines((int)$callId);
    if (!$lines) return [];
    $call = ops_one("SELECT supply_po_ref FROM calls WHERE id=?", [(int)$callId]);
    $out = [];
    if ($call && trim((string)$call['supply_po_ref']) !== '') $out[] = ucfirst(Tl('client')) . ' PO on the ' . Tl('manufacturer') . ' · PO ' . trim((string)$call['supply_po_ref']);
    foreach ($lines as $r) { $t = pochain_line_text($r); if ($t !== '') $out[] = $t; }
    return $out;
}
/** The call behind a report (its own call, else its job's). */
function pochain_doc_call_id(array $doc) {
    $cid = (int)($doc['call_id'] ?? 0);
    if ($cid <= 0 && (int)($doc['job_id'] ?? 0) > 0) $cid = (int)ops_val("SELECT call_id FROM jobs WHERE id=?", [(int)$doc['job_id']]);
    return $cid;
}
/**
 * The "PO references" lines a report prints. An ISSUED report prints only what was
 * frozen onto it when it was issued (nothing, for one issued before this existed),
 * so a later change to the call never alters it. A report not yet issued reads
 * the call's chain as it is now.
 */
function pochain_print_lines(array $doc) {
    if (!empty($doc['finalized'])) {
        $snap = json_decode((string)($doc['po_chain_snap'] ?? ''), true);
        return is_array($snap) ? array_values(array_filter(array_map('strval', $snap), 'strlen')) : [];
    }
    $cid = pochain_doc_call_id($doc);
    return $cid > 0 ? pochain_print_lines_for_call($cid) : [];
}
/** Freeze the chain onto a report as it is issued. */
function pochain_snapshot_doc($doc) {
    $id = (int)(is_array($doc) ? ($doc['id'] ?? 0) : $doc);
    if ($id <= 0) return;
    $d = is_array($doc) ? $doc : (ops_one("SELECT * FROM report_docs WHERE id=?", [$id]) ?: []);
    $cid = pochain_doc_call_id($d);
    $lines = $cid > 0 ? pochain_print_lines_for_call($cid) : [];
    try { db()->prepare("UPDATE report_docs SET po_chain_snap=? WHERE id=?")->execute([$lines ? json_encode($lines, JSON_UNESCAPED_UNICODE) : '', $id]); } catch (Throwable $e) {}
}

function call_form_vars($call, $posted = null) {
    $u = current_user();
    if ($posted !== null) {
        $sticky = [];
        foreach ($posted as $k => $v) $sticky[$k] = is_array($v) ? implode(',', array_filter($v, 'strlen')) : $v;
        $call = array_merge($call ?: [], $sticky);
        // A call that does not exist yet must not acquire an id from the post.
        if (!isset($call['call_code'])) unset($call['id']);
    }
    return [
        'call' => $call,
        'errorFields' => [],
        'isEdit' => !empty($call['call_code']),
        'clients' => clients_list(), 'vendors' => vendors_for_call(), 'offices' => offices_list(),
        'cfvals' => !empty($call['id']) ? custom_values_map('call', $call['id']) : [],
        // §a.i — quotes for the client already on the call, so an edit opens ready.
        'quotes' => $call ? call_quotes_for_client((int)($call['client_id'] ?? 0)) : [],
        'qlines' => ($call && !empty($call['quotation_id']))
            ? (call_quote_context((int)$call['quotation_id'])['lines'] ?? []) : [],
        // §a.iii — Region is a reporting roll-up for the Business Unit heads and the
        // Business Director. It is noise for everyone else, so only they see it.
        'showRegion' => in_array(user_role(), ['SBU_HEAD','BUSINESS_DIRECTOR','MASTER_ADMIN','ADMIN'], true) || is_master(),
        // Who the call can be forwarded to, by name — the coordinators of each
        // office, so the picker can narrow to the chosen executing office (or the
        // raiser's own office when the work stays here). Keyed by office id.
        'officeCoordinators' => call_office_coordinators_map(offices_list()),
        // When no executing office is chosen the work stays with the raiser's own
        // office; default the coordinator list to that.
        'homeOfficeId' => (int)($u['home_office_id'] ?? 0),
        'error' => null,
    ];
}
// Build [officeId => [ {id,name,role}, … ]] for a set of office rows, so the
// call form can offer the right coordinators as the executing office changes,
// without a round-trip.
function call_office_coordinators_map($offices) {
    $map = [];
    foreach ((array)$offices as $o) {
        $oid = (int)($o['id'] ?? 0);
        if (!$oid) continue;
        $map[$oid] = array_map(function ($c) {
            return ['id' => (int)$c['id'], 'name' => user_row_name($c),
                    'role' => (string)($c['role'] ?? '')];
        }, office_coordinators($oid));
    }
    return $map;
}
// ---------------------------------------------------------------------------
//  What a save writes
//
//  These lists were written out inline where the INSERT is built. Adding a
//  column to a form and to the list, and forgetting to add it to the table, put
//  a name in the INSERT that the database had never heard of — and every
//  allocation died on it. Naming them here means one place to read, and
//  tools/check-columns.php checks both lists against the real schema, so the
//  same mistake cannot reach the site again.
// ---------------------------------------------------------------------------
//  CR-02 (owner, 3 Dec 2026 — answers 1 B and 2 B). The inter-office credit on a call or a
//  deputation, worked out the same way in both: per man-day × the man-days, per man-month ×
//  the man-months; lump sum / other is the figure typed. When both prices are in the same
//  unit the credit uses the client's quantity ($qty, which may have been typed). A typed-over
//  total (expected_credit_auto = 0) stands only with a reason (credit_override_reason); the
//  same figure as the worked-out one needs none. Sets $b['expected_credit'] and the reason;
//  returns '' or the message to show. $sr is the schedule (sched_resolve()).
function credit_units($ct, $basis, array $sr, $qty, array $row = [], $clientId = null) {
    $ct = strtoupper(trim((string)$ct)); $basis = strtoupper(trim((string)$basis));
    if ($ct === $basis && $qty > 0) return (float)$qty;
    return sched_billing_units($ct === '' ? 'MANDAY' : $ct, $sr, $row, $clientId);
}
function credit_work_out(array &$b, $units) {
    $ct = strtoupper(trim((string)($b['credit_type'] ?? '')));
    $rate = (float)($b['credit_rate'] ?? 0);
    $b['credit_override_reason'] = trim((string)($b['credit_override_reason'] ?? ''));
    if (!in_array($ct, ['', 'MANDAY', 'MANMONTH'], true)) { $b['credit_override_reason'] = ''; return ''; }   // lump sum / other: typed
    if ($rate <= 0) { $b['credit_override_reason'] = ''; return ''; }                                          // no rate: the typed total, as before
    $units = (float)$units;
    $worked = round($rate * $units, 2);
    $typed = ($b['expected_credit_auto'] ?? '1') === '0' && ($b['expected_credit'] ?? '') !== '';
    if (!$typed || abs((float)$b['expected_credit'] - $worked) < 0.005) { $b['expected_credit'] = $worked; $b['credit_override_reason'] = ''; return ''; }
    if ($b['credit_override_reason'] === '')
        return 'The total credit was typed over (' . nf((float)$b['expected_credit'], 2) . ' instead of the worked-out ' . nf($worked, 2)
             . '). Say why in "Why is the credit different?", or press "Use the worked-out figure". Nothing was saved yet.';
    $b['credit_override_reason'] = mb_substr($b['credit_override_reason'], 0, 500);
    $b['_credit_worked'] = $worked;
    return '';
}
//  History line for a typed-over credit (only when it is new or changed).
function credit_override_log($entity, $id, array $b, $old = null) {
    if (($b['credit_override_reason'] ?? '') === '' || !function_exists('idems_log')) return;
    if ($old && (float)($old['expected_credit'] ?? 0) === (float)$b['expected_credit'] && (string)($old['credit_override_reason'] ?? '') === $b['credit_override_reason']) return;
    try { idems_log($entity, (int)$id, 'CREDIT_TYPED_OVER', ['field' => 'expected_credit', 'old' => $b['_credit_worked'] ?? '', 'new' => $b['expected_credit'], 'reason' => $b['credit_override_reason']]); } catch (Throwable $e) {}
}
function call_save_fields() {
    return ['client_id','vendor_id','ibo_office_id','executing_office_id','coordinator_id','region','sbu','activity_id',
        'inspection_type','inspection_type_other','service_code','site_address_id','po_id','po_line_item_id',
        'product_category','product_item_id','product_other','deputation_type','expected_credit','credit_type',
        'billable_value','billable_basis','billable_rate','billable_qty','credit_rate','call_received_date',
        'inspection_required_date','notes',
        'quotation_id','quote_line_id','contract_number','folder_link',
        'inspection_dates','schedule_end_date','schedule_weekdays',
        'engagement_type','days_count','months_count','pattern_kind','pattern_n',
        'force_dates','manmonth_basis','manmonth_min_days',
        'reporting_frequency','report_custom_days','deliverables','is_outstation','chargeable_heads',
        'client_call_ref','supply_po_ref','offered_scope','credit_override_reason'];
}
// ===========================================================================
//  Owner, 6 Dec 2026 — "no ₹0 call": the doors that used to make a call by
//  themselves (the client's portal request, a deal's "Raise order", a repeating
//  schedule) now go through the normal New inspection call form, pre-filled, or —
//  for a schedule — copy a complete call and pass the same checks the form asks.
// ===========================================================================
// The fields a new call made FROM an existing call carries: everything the call
// form saves except its own dates, the client's call number for that one request,
// and what is worked out from the dates (quantity, value). No id, call number or
// status. Used by "Repeat this call" (recurring schedules) and "Copy this call".
function call_prefill_from_call($callId) {
    $c = ops_one("SELECT * FROM calls WHERE id=?", [(int)$callId]);
    if (!$c) return [];
    $skip = ['call_received_date', 'inspection_required_date', 'inspection_dates', 'schedule_end_date', 'force_dates',
             'billable_qty', 'billable_value', 'client_call_ref', 'credit_override_reason',
             //  what belonged to that one piece of work only (its folder, an override signed for it)
             'folder_link', 'val_override_reason', 'val_override_by', 'val_override_at'];
    $out = [];
    foreach (call_save_fields() as $f) {
        if (in_array($f, $skip, true) || !array_key_exists($f, $c)) continue;
        $out[$f] = $c[$f];
    }
    return $out;
}
// One line for the call's notes from what the client asked through the portal.
function call_portal_request_brief(array $r) {
    $bits = [];
    foreach (['subject', 'detail'] as $k) if (trim((string)($r[$k] ?? '')) !== '') $bits[] = trim(preg_replace('/\s+/', ' ', (string)$r[$k]));
    if ((int)($r['site_address_id'] ?? 0) > 0) {
        $sa = ops_one("SELECT label, line1, city FROM partner_addresses WHERE id=?", [(int)$r['site_address_id']]);
        if ($sa) $bits[] = 'Site: ' . trim(implode(', ', array_filter([(string)$sa['label'], (string)$sa['line1'], (string)$sa['city']])));
    } elseif (trim((string)($r['site'] ?? '')) !== '') $bits[] = 'Site: ' . trim((string)$r['site']);
    if (trim((string)($r['vendor_other'] ?? '')) !== '')
        $bits[] = 'Other ' . Tl('vendor') . ' named by the ' . Tl('client') . ': ' . trim((string)$r['vendor_other']) . ' (set it up under ' . T('vendor') . 's)';
    $contact = trim(($r['contact_name'] ?? '') . ' ' . ($r['contact_phone'] ?? ''));
    if ($contact !== '') $bits[] = ucfirst(Tl('client')) . ' contact: ' . $contact;
    return 'From the portal request #' . (int)($r['id'] ?? 0) . ' — ' . implode(' · ', $bits);
}
// What the New inspection call form opens with for a client's portal request.
function call_prefill_from_request(array $r) {
    $pid = (int)($r['partner_id'] ?? 0);
    $out = ['client_id' => $pid, 'from_request' => (int)$r['id'], 'notes' => call_portal_request_brief($r)];
    if (trim((string)($r['wanted_on'] ?? '')) !== '') $out['inspection_required_date'] = substr((string)$r['wanted_on'], 0, 10);
    if ((int)($r['vendor_id'] ?? 0) > 0) $out['vendor_id'] = (int)$r['vendor_id'];
    //  Owner, 8 Dec 2026 — the product the client asked to have inspected, and its group.
    if ((int)($r['product_item_id'] ?? 0) > 0 && function_exists('pitem_get') && ($pi = pitem_get((int)$r['product_item_id']))) {
        $out['product_item_id'] = (int)$pi['id']; if ($pi['group'] !== '') $out['product_category'] = $pi['group'];
    } elseif (trim((string)($r['product_item_other'] ?? '')) !== '') { $out['product_category'] = 'OTHER'; $out['product_other'] = (string)$r['product_item_other']; }
    if (trim((string)($r['inspection_type'] ?? '')) !== '') $out['inspection_type'] = (string)$r['inspection_type'];
    $ct = (int)($r['contract_id'] ?? 0) ? ops_one("SELECT * FROM partner_contracts WHERE id=? AND partner_id=?", [(int)$r['contract_id'], $pid]) : null;
    if ($ct) {
        $out['contract_number'] = (string)$ct['contract_number'];
        if ((int)($ct['quotation_id'] ?? 0)) $out['quotation_id'] = (int)$ct['quotation_id'];
        if (trim((string)($ct['sbu'] ?? '')) !== '') $out['sbu'] = (string)$ct['sbu'];
        if ((int)($ct['coordinator_id'] ?? 0)) $out['coordinator_id'] = (int)$ct['coordinator_id'];
        if ((int)($ct['branch_id'] ?? 0)) $out['ibo_office_id'] = (int)$ct['branch_id'];
        $ln = (int)($r['quote_line_id'] ?? 0) && (int)($ct['quotation_id'] ?? 0)
            ? ops_one("SELECT id, sbu, activity_id FROM quote_lines WHERE id=? AND quote_id=?", [(int)$r['quote_line_id'], (int)$ct['quotation_id']]) : null;
        if ($ln) {
            $out['quote_line_id'] = (int)$ln['id'];
            if ((int)($ln['activity_id'] ?? 0)) $out['activity_id'] = (int)$ln['activity_id'];
            if (empty($out['sbu']) && trim((string)($ln['sbu'] ?? '')) !== '') $out['sbu'] = (string)$ln['sbu'];
        }
    }
    //  The contracting office: the office holding the contract, else the client's home branch.
    if (empty($out['ibo_office_id'])) {
        $home = (int)($r['office_id'] ?? 0) ?: (int)ops_val("SELECT home_branch_id FROM business_partners WHERE id=?", [$pid]);
        if ($home) $out['ibo_office_id'] = $home;
    }
    return $out;
}
// ?from_request= / ?from_opp= on /call-new: [fields to pre-fill, error]. The request
// must be one this person's office may answer, and neither may already have its call.
function call_origin_prefill($kind, $id) {
    if ($kind === 'request') {
        $r = function_exists('portal_staff_request') ? portal_staff_request((int)$id) : null;
        if (!$r) return [null, 'That request is not from one of your office’s clients.'];
        if ((int)($r['call_id'] ?? 0)) return [null, 'An ' . Tl('call') . ' is already raised from that request.'];
        if (function_exists('partner_trade_block') && ($tb = partner_trade_block((int)$r['partner_id'])) !== '') return [null, $tb];
        return [call_prefill_from_request($r), ''];
    }
    if ($kind === 'opp' && function_exists('opp_order_prefill')) {
        $p = opp_order_prefill((int)$id, ['executing_office_id' => $_GET['opp_exec'] ?? '', 'contract_number' => $_GET['opp_cn'] ?? '',
                                          'inspection_required_date' => $_GET['opp_wanted'] ?? '']);
        if (!empty($p['err'])) return [null, $p['err']];
        return [$p['call'], ''];
    }
    return [null, ''];
}
// On saving a NEW call that was opened from a portal request or a deal: link the two,
// exactly as the old direct doors did (portal_requests.call_id; opportunities.call_id).
// Only a request / deal that has no call yet, and only for the same client.
function call_new_link_origin($callId, array $b) {
    $callId = (int)$callId; if (!$callId) return '';
    $cli = (int)($b['client_id'] ?? 0); $said = '';
    $rid = (int)($b['from_request'] ?? 0);
    if ($rid) {
        $r = ops_one("SELECT * FROM portal_requests WHERE id=?", [$rid]);
        if ($r && !(int)($r['call_id'] ?? 0) && (int)$r['partner_id'] === $cli) {
            db()->prepare("UPDATE portal_requests SET status='CONVERTED', call_id=?, handled_by=?, handled_at=? WHERE id=?")
                ->execute([$callId, current_user() ? user_name(current_user()) : '', date('c'), $rid]);
            if (function_exists('idems_log')) { try { idems_log('call', $callId, 'FROM_PORTAL', ['reason' => 'request #' . $rid]); } catch (Throwable $e) {} }
            $said = ' Linked to the ' . Tl('client') . '’s portal request.';
            //  Owner, 8 Dec 2026 — the documents the client sent go with the call.
            if (function_exists('preq_files_to_call')) { preq_files_to_call($rid, $callId); $nF = count(preq_files_for_call($callId)); if ($nF) $said .= ' ' . $nF . ' document' . ($nF === 1 ? '' : 's') . ' from the ' . Tl('client') . ' attached.'; }
        }
    }
    $oid = (int)($b['from_opp'] ?? 0);
    if ($oid && function_exists('opp_link_order')) $said .= opp_link_order($oid, $callId, $cli, (int)($b['quotation_id'] ?? 0));
    return $said;
}
function job_save_fields() {
    return ['executing_office_id','inspector_id','subcon_id','job_type','stage','scheduled_date',
        'inspection_start_date','inspection_end_date',
        'random_date1','random_date2','random_date3','folder_link','contract_number','inspection_dates','boss_id',
        'engagement_type','days_count','months_count','pattern_kind','pattern_n',
        'schedule_weekdays','schedule_end_date','force_dates','manmonth_basis','manmonth_min_days',
        'invoice_value','contracting_office_id','expected_credit','credit_rate','credit_type','credit_direction','credit_override_reason',
        'reporting_frequency','report_custom_days','inspection_type','service_code','activity_id','req_trade_id','sbu','mandays','day_hours','day_unit','half_day_rate','shift',
        'subcon_cost','other_cost','other_cost_note','quotation_id','is_outstation','chargeable_heads',
        'cert_override_note','cert_override_by',
        'sitedoc_override_note','sitedoc_override_by',
        'dblbook_override_note','dblbook_override_by',
        'impartiality_ok','impartiality_note','impartiality_by','impartiality_at'];
}

// ---- Carry an edited call forward onto its open jobs ----------------------
// Editing an inspection call AFTER it is allocated used to change nothing on
// the work already handed out — the dates, the reporting rhythm, the report
// formats, the contract number all moved on the call and the deputation kept
// the old ones. Now the change flows through: every OPEN (not closed) job of
// the call is brought back into line.
//
// The one rule that keeps this safe: a field is only overwritten on the job if
// the job still holds the call's OLD value — i.e. nobody has deliberately
// changed it on the deputation itself. A per-day reshuffle, a hand-picked date,
// a one-off reporting change stays put; everything the coordinator never
// touched follows the call. Returns [jobsChanged, fieldsKept] for the message.
function cf_eq($a, $b) {
    $a = trim((string)$a); $b = trim((string)$b);
    if ($a === $b) return true;
    if (is_numeric($a) && is_numeric($b)) return (float)$a === (float)$b;
    return false;
}
function call_carry_forward_to_jobs($oldCall, $newCall) {
    if (!is_array($oldCall) || !is_array($newCall)) return [0, 0];
    $callId = (int)($newCall['id'] ?? 0); if (!$callId) return [0, 0];
    // Plain fields that mean the same thing on a job as on the call.
    $plain = ['executing_office_id','sbu','activity_id','inspection_type',
              'contract_number','folder_link','engagement_type','days_count',
              'months_count','pattern_kind','pattern_n','schedule_weekdays',
              'schedule_end_date','force_dates','manmonth_basis','manmonth_min_days',
              'reporting_frequency','report_custom_days','deliverables',
              'is_outstation','chargeable_heads','quotation_id'];
    if (function_exists('existing_columns_only')) $plain = existing_columns_only('jobs', $plain);
    // Did anything that shapes the visit dates move on the call?
    $schedKeys = ['inspection_dates','engagement_type','days_count','months_count',
                  'pattern_kind','pattern_n','schedule_weekdays','schedule_end_date',
                  'force_dates','inspection_required_date','manmonth_basis','manmonth_min_days'];
    $schedMoved = false;
    foreach ($schedKeys as $k) if (!cf_eq($oldCall[$k] ?? '', $newCall[$k] ?? '')) { $schedMoved = true; break; }

    $jobs = ops_all("SELECT * FROM jobs WHERE call_id=? AND COALESCE(closed_flag,0)=0", [$callId]);
    $jobsChanged = 0; $fieldsKept = 0;
    foreach ($jobs as $job) {
        $set = [];
        foreach ($plain as $f) {
            if (!array_key_exists($f, $job)) continue;
            if (cf_eq($oldCall[$f] ?? '', $newCall[$f] ?? '')) continue;   // call value didn't move
            if (cf_eq($job[$f] ?? '', $oldCall[$f] ?? '')) $set[$f] = $newCall[$f] ?? '';  // job was in sync → follow
            else $fieldsKept++;                                            // job was overridden → leave it
        }
        // Dates: only re-plan the deputation when the call's schedule moved AND
        // the deputation is still on the call's old dates (not hand-scheduled).
        $replan = false;
        if ($schedMoved) {
            $oldDates = sched_resolve($oldCall, $oldCall['executing_office_id'] ?? null, ($oldCall['inspection_required_date'] ?? '') ?: null, (int)($oldCall['client_id'] ?? 0) ?: null)['dates'];
            $jobDates = job_call_required_dates($job, []);
            sort($oldDates); sort($jobDates);
            if ($jobDates === $oldDates || (!$jobDates && !$oldDates)) {
                // Build a row that carries the call's new shape, then resolve it.
                $shape = $job;
                foreach ($schedKeys as $k) if (array_key_exists($k, $newCall)) $shape[$k] = $newCall[$k];
                $start = ($newCall['inspection_required_date'] ?? '') ?: ($job['scheduled_date'] ?? '');
                $nd = sched_resolve($shape, $job['executing_office_id'] ?? ($newCall['executing_office_id'] ?? null), $start ?: null, (int)($newCall['client_id'] ?? 0) ?: null)['dates'];
                if ($nd) {
                    $set['inspection_dates'] = implode(',', $nd);
                    $set['scheduled_date'] = $nd[0];
                    $set['inspection_start_date'] = $nd[0];
                    $set['inspection_end_date'] = count($nd) > 1 ? end($nd) : $nd[0];
                    $replan = true;
                }
            } else {
                $fieldsKept++;   // deputation has its own dates — untouched
            }
        }
        if (!$set) continue;
        // Keep only columns that exist, so a partial upload cannot crash the save.
        if (function_exists('existing_columns_only'))
            $set = array_intersect_key($set, array_flip(existing_columns_only('jobs', array_keys($set))));
        if (!$set) continue;
        $cols = array_keys($set);
        $sql = 'UPDATE jobs SET ' . implode(',', array_map(fn($c) => "$c=?", $cols)) . ' WHERE id=?';
        $vals = array_map(fn($c) => nzc($c, $set[$c]), $cols); $vals[] = (int)$job['id'];
        db()->prepare($sql)->execute($vals);
        // If the dates were re-planned, redraw the per-visit rows to match.
        if ($replan && function_exists('job_visits_sync'))
            job_visits_sync((int)$job['id'], (int)($job['inspector_id'] ?? 0));
        $jobsChanged++;
    }
    return [$jobsChanged, $fieldsKept];
}

function nzc_call($f, $v) {
    // An unticked checkbox posts nothing at all, so '' has to mean 0 here or
    // "no longer outstation" could never be saved.
    if ($f === 'is_outstation') return empty($v) ? 0 : 1;
    if (in_array($f, ['client_id','vendor_id','ibo_office_id','executing_office_id','contracting_office_id','coordinator_id','activity_id','site_address_id','po_id','po_line_item_id','quotation_id','quote_line_id','product_item_id'], true)) return $v === '' ? null : (int)$v;
    if (in_array($f, ['expected_credit','billable_value','credit_required','credit_rate'], true)) return $v === '' ? 0 : $v;
    // The counts only exist for the shape that uses them; a box that was never
    // shown posts nothing, and nothing means none.
    if (in_array($f, ['days_count','months_count','pattern_n','manmonth_min_days'], true)) return $v === '' ? 0 : (int)$v;
    return $v;
}
// True when the managing / contracting office also executes the call (or
// there is no separate executing branch) — then there is no inter-office credit,
// only a billable value to the client (ex-GST). The managing office = ibo_office_id.
function call_same_office($call) {
    $exe = (int)($call['executing_office_id'] ?? 0);
    if (!$exe) return true;                    // no executing branch → same office
    $mng = (int)($call['ibo_office_id'] ?? 0);  // managing / contracting office
    return $mng !== 0 && $mng === $exe;         // managing office executes it itself
}
// Total cost incurred on a call = voucher lines (travel + bills) + job-closure
// expenses across every job under the call. Shown to both offices.
function call_cost_incurred($callId) {
    $jobIds = array_column(ops_all("SELECT id FROM jobs WHERE call_id=?", [$callId]), 'id');
    if (!$jobIds) return 0.0;
    $ph = implode(',', array_fill(0, count($jobIds), '?'));
    $vouch = (float)ops_val("SELECT COALESCE(SUM(row_total),0) FROM voucher_entries WHERE job_id IN ($ph)", $jobIds);
    $exp   = (float)ops_val("SELECT COALESCE(SUM(travel+local+food+lodging+misc),0) FROM expenses WHERE job_id IN ($ph)", $jobIds);
    return $vouch + $exp;
}
// Email the coordinator the call is forwarded to (+ manager if ticked). When a
// coordinator has been named on the call, they are the addressee and the
// office's shared inbox is only cc'd — so the call reaches a person, not a queue,
// and the raiser can point at who has it. Falls back to the office inbox when no
// one was named, and works for a same-office forward (no executing branch) too.
function send_forward_email($callId) {
    $c = ops_one("SELECT c.*, bp.legal_name client_name, bp.display_name client_disp, v.legal_name vendor_name,
        o.name office_name, o.coordinator_email, o.coordinator_name, o.manager_email, o.manager_name,
        mo.name managing_office_name
        FROM calls c LEFT JOIN business_partners bp ON bp.id=c.client_id LEFT JOIN business_partners v ON v.id=c.vendor_id
        LEFT JOIN offices o ON o.id=c.executing_office_id
        LEFT JOIN offices mo ON mo.id=c.ibo_office_id WHERE c.id=?", [$callId]);
    if (!$c) return;
    // The named coordinator, if one was chosen.
    $named = (int)($c['coordinator_id'] ?? 0)
        ? ops_one("SELECT first_name, last_name, username, email FROM users WHERE id=?", [(int)$c['coordinator_id']])
        : null;
    $namedEmail = $named ? trim((string)($named['email'] ?? '')) : '';
    $officeEmail = trim((string)($c['coordinator_email'] ?? ''));
    // To: the named coordinator; else the office inbox. Nowhere to send → stop.
    $to = $namedEmail ?: $officeEmail;
    if (!$to) return;
    $toName = $named ? user_row_name($named) : ($c['coordinator_name'] ?: 'Coordinator');
    $officeName = $c['office_name'] ?: ($c['managing_office_name'] ?: T('office'));
    $client = $c['client_disp'] ?: $c['client_name'];
    // cc the office inbox (when the addressee is a person and the inbox differs)
    // and the manager when asked — filtered so nothing is cc'd to the same box.
    $ccList = [];
    if ($namedEmail && $officeEmail && strcasecmp($officeEmail, $namedEmail) !== 0) $ccList[] = $officeEmail;
    if (!empty($c['notify_manager']) && !empty($c['manager_email'])) $ccList[] = $c['manager_email'];
    $cc = implode(',', array_values(array_unique(array_filter($ccList))));
    $body = "Dear {$toName},\n\nA " . Tl('call') . " is forwarded to {$officeName} for execution.\n\n"
        . "Call: {$c['call_code']}\nClient: {$client}\nVendor/Site: {$c['vendor_name']}\n"
        . "Region: " . (OPS_REGIONS[$c['region']] ?? $c['region']) . "\nSBU: " . (OPS_SBUS[$c['sbu']] ?? $c['sbu']) . "\n"
        . "Activity: " . ($c['activity_id'] ? lk_value_path($c['activity_id']) : '—') . "\n"
        . "Client required date: {$c['inspection_required_date']}\n"
        . "Credit to executing branch: " . fmoney($c['expected_credit']) . " (" . (CREDIT_TYPES[$c['credit_type']] ?? '') . ")\n"
        . "Please allocate a " . Tl('engineer') . ".\n\nRegards,\n" . app_name() . " (Managing office)";
    ops_mail($to, "Call forwarded: {$c['call_code']} — {$client}", $body, $cc, 'forward');
}

// ---- Manpower requisition / position approval (mandatory before hiring) ----
function requisitions_list($openOnly = false) {
    // Carries the fields the candidate form pre-fills from the chosen requisition
    // (1b — client, designation, SBU, rate) so they are not re-keyed. Scoped to the
    // viewer's offices/business units so the dropdown never leaks other branches'
    // requisitions (consistent with the main /requisitions list).
    [$scW, $scA] = function_exists('scope_clause') ? scope_clause('office_id', 'sbu') : ['1=1', []];
    $where = $scW;
    if ($openOnly) $where .= " AND status IN ('OPEN','PROPOSED','OFFERED')";
    return ops_all("SELECT id, req_code, designation, req_type, status, client_id, sbu, billing_rate, rate_basis, discipline, skills, project_site FROM requisitions WHERE $where ORDER BY id DESC", $scA);
}
// M14 — ONE door for the requisition module; see lead_scope_gate() in leads.php
// for the reasoning. The requisitions LIST scopes by branch AND Business Unit
// (scope_clause at the top of this function), so the object-level twin is
// scope_allows(). Every route here names its object as `id`.
function req_scope_gate() {
    $id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
    if ($id <= 0) return;                       // a list, a new form: no object named
    $r = ops_one("SELECT office_id, sbu FROM requisitions WHERE id=?", [$id]);
    if (!$r) return;                            // no such requisition — the route's own 404 answers
    ops_require(scope_allows($r['office_id'] ?? null, $r['sbu'] ?? null),
                'This requisition is outside your office / branch scope.');
}

function ops_requisitions($route, $method) {
    req_scope_gate();   // M14 — object-level branch scope, before anything reads an id
    $pdo = db();
    if (function_exists('req_migrate')) req_migrate();   // additive Phase-2 columns
    if (function_exists('asg_migrate')) asg_migrate();   // additive Phase-5 assignment-commercial columns
    if ($route === 'requisitions') {
        [$scopeW, $args] = scope_clause('r.office_id', 'r.sbu');
        $q = trim($_GET['q'] ?? ''); $where = $scopeW;
        if ($q) { $where .= " AND (r.req_code LIKE ? OR r.designation LIKE ? OR r.project_site LIKE ?)"; array_push($args, "%$q%","%$q%","%$q%"); }
        $rows = ops_all("SELECT r.*, o.name office_name, oi.name outgoing_name, hi.name hired_name
            FROM requisitions r LEFT JOIN offices o ON o.id=r.office_id
            LEFT JOIN inspectors oi ON oi.id=r.outgoing_inspector_id
            LEFT JOIN inspectors hi ON hi.id=r.hired_inspector_id
            WHERE $where ORDER BY r.id DESC", $args);
        view('ops/requisition_list', ['rows' => $rows, 'q' => $q]); return;
    }
    if ($route === 'requisition-new' || $route === 'requisition-edit') {
        ops_require(hiring_can_edit(), 'This needs the Recruitment edit tick (Who can do what) — to raise requisitions.');
        $req = null;
        if ($route === 'requisition-edit') { $req = ops_one("SELECT * FROM requisitions WHERE id=?", [(int)($_GET['id'] ?? 0)]); if (!$req) { http_response_code(404); view('notfound'); return; } }
        //  ADR-001 (decided) — say so BEFORE the form, not after five steps of it.
        //  The write is still guarded on its own (below); this only spares the
        //  person filling in a wizard that was never going to save. EDIT is never
        //  refused: a requirement raised before the policy stays fully workable.
        if ($route === 'requisition-new' && function_exists('hreq_direct_path_block_reason')
            && ($m4New = hreq_direct_path_block_reason()) !== '' && function_exists('ops_access_notice')) {
            return ops_access_notice(
                'New ' . mb_strtolower(function_exists('hreq_label') ? hreq_label('requisition') : 'requisition'),
                $m4New,
                //  Plain text: the notice escapes this line, so markup would be
                //  shown rather than rendered. Its own links go home and to My Work.
                'Open ' . mb_strtolower(function_exists('hreq_label') ? hreq_label('request', true) : 'hiring requests')
                . ' from the menu to raise one. An administrator can change this on '
                . 'Admin → System settings if this workspace recruits on a '
                . (function_exists('Tl') ? Tl('client') : 'client') . '’s order instead.');
        }
        if ($method === 'POST') {
            $b = $_POST;
            // M3 — resolve what was picked to the canonical Department. The
            // free-text column keeps the canonical CODE so every existing reader
            // is unaffected; department_id carries the identity, which survives a
            // rename. Wording the master does not recognise is preserved as typed
            // rather than invented into something it is not.
            if (function_exists('dept_form_save')) { $dsv = dept_form_save($b); $b['department'] = $dsv['department']; $b['department_id'] = $dsv['department_id']; }
            // Guard the percentage fields. Statutory and agency are a PER-CENT of
            // the wage, so a value over 100 is almost always a rupee amount typed
            // into a % box (e.g. 8000) — which would inflate the cost a hundredfold
            // and wreck the profit. Catch it before it is saved.
            $pctBad = [];
            foreach (['cost_statutory_pct' => 'Statutory & benefits', 'cost_agency_pct' => 'Agency service fee / markup'] as $pf => $plbl) {
                $pv = (float)($b[$pf] ?? 0);
                if ($pv > 100) $pctBad[] = $plbl . ' = ' . rtrim(rtrim(nf($pv, 2), '0'), '.') . '%';
            }
            if ($pctBad) {
                view('ops/requisition_form', [
                    'req' => array_merge($req ?: [], $b),
                    'form_err' => 'This looks like a rupee amount typed into a percentage box: ' . implode('; ', $pctBad)
                        . '. These are a PERCENT of the wage, so they cannot be over 100. Enter a percentage — e.g. 25 for 25% statutory.',
                    'offices' => offices_list(), 'inspectors' => inspectors_list(false), 'clients' => clients_list(),
                    'rccUsers' => function_exists('rcc_users') ? rcc_users() : [],
                    'rccDepts' => function_exists('rcc_departments') ? rcc_departments() : [],
                    'cfvals' => $req ? custom_values_map('requisition', $req['id']) : []]);
                return;
            }
            //  'team_role' — WHICH TEAM this requirement is for (owner decision 2).
            //  It rides in the ordinary field list because it is an ordinary
            //  attribute of the requirement; what makes it safe is that it has no
            //  database default, so "not decided" stays visibly not decided and
            //  acceptance asks rather than assuming.
            $base = ['office_id','sbu','designation','project_site','locations','req_type','outgoing_inspector_id','budgeted_cost','approved_by','approval_ref','approval_date','status','notes','quotation_ref','team_role'];
            $fields = array_merge($base, function_exists('req_extra_fields') ? req_extra_fields() : []);
            //  PHASE 3 · M5 — ACCOUNTABILITY NEVER RIDES IN THE BLIND FIELD LIST.
            //
            //  These two columns decide who is answerable for filling the
            //  requirement. Written here they were never validated, never audited,
            //  kept no history and lost a concurrent change silently; a POST that
            //  simply omitted them wiped the owner. They now leave this list and go
            //  through rasg_assign() — the one door — which asks every question in
            //  docs/phase3/M5-ACTION-PATH-MATRIX.md before anything moves.
            $m5own = ['recruiter_id' => 'REQ_RECRUITER', 'manager_id' => 'REQ_MANAGER'];
            $fields = array_values(array_diff($fields, array_keys($m5own)));
            // Type coercion: ints (ids, counts, yes/no flags) and money/number fields.
            $intF = ['office_id','outgoing_inspector_id','client_id','quantity','prov_travel','prov_accommodation','prov_food',
                     'sel_client_interview','sel_tech_interview','sel_hr_interview','client_approval_req','training_req',
                     'cmp_medical','cmp_pcc','cmp_gate_pass','cmp_safety','cmp_certification'];
            $numF = ['budgeted_cost','billing_rate','target_margin','negotiation_floor','duration_months','experience_min',
                     'cost_wage','cost_statutory_pct','cost_agency_pct','cost_reimburse','cost_oneoff'];
            $norm = function($f, $v) use ($intF, $numF) {
                if (in_array($f, ['office_id','outgoing_inspector_id','client_id','recruiter_id','manager_id','trade_id','skill_id'], true)) return $v === '' ? null : (int)$v;
                if (in_array($f, $intF, true)) return $v === '' ? 0 : (int)$v;
                if (in_array($f, $numF, true)) return $v === '' ? 0 : (float)$v;
                return $v;
            };
            //  Discipline / speciality: when one was picked from the master, write
            //  its LABEL to the old free-text column as well, so every existing
            //  reader (list screen, exports, job-description generator, careers
            //  posting) keeps showing words and needs no change. A value typed by
            //  hand is passed through untouched and stores no link.
            if (function_exists('req_vocab_sync')) $b = req_vocab_sync($b);
            // If the cost heads were filled but the flat "Est. cost/person/month"
            // was left blank (e.g. JS off), persist the built-up monthly figure so
            // the stored budgeted_cost matches the build-up shown on the form.
            if (function_exists('req_cost_buildup') && (float)($b['budgeted_cost'] ?? 0) <= 0) {
                $bu0 = req_cost_buildup($b);
                if (($bu0['monthly'] ?? 0) > 0) $b['budgeted_cost'] = $bu0['monthly'];
            }
            // Derived commercials — recomputed on every save so they never drift.
            $com = function_exists('req_commercials') ? req_commercials($b) : ['revenue'=>0,'profit'=>0,'months'=>0];
            $extraCols = ['expected_revenue','expected_profit','duration_months'];
            $extraVals = [$com['revenue'], $com['profit'], $com['months']];
            // 1f — keep the legacy prov_* booleans in step with the new "provided by"
            // selectors (US = we provide), so anything still reading the booleans is correct.
            $b['prov_food']          = (($b['prov_food_by']   ?? '') === 'US') ? 1 : 0;
            $b['prov_accommodation'] = (($b['prov_accom_by']  ?? '') === 'US') ? 1 : 0;
            $b['prov_travel']        = (($b['prov_travel_by'] ?? '') === 'US') ? 1 : 0;
            if ($req) {
                //  PHASE 3 · M4 §17 — an approved request awaiting re-approval may not
                //  have its execution record edited around the boundary.
                if (function_exists('hreq_req_block_reason')) {
                    $m4why = hreq_req_block_reason((int) $req['id']);
                    if ($m4why !== '') { flash($m4why); redirect('/requisition?id=' . (int) $req['id']); }
                }
                //  M5 — ownership first, and BEFORE the rest of the save. Doing it
                //  first means a refused ownership change refuses the whole save
                //  instead of half-applying it; the M4 gate G2 proved that a
                //  half-applied refusal is indistinguishable from a successful one.
                if (function_exists('rasg_assign')) {
                    foreach ($m5own as $m5col => $m5subj) {
                        $m5r = rasg_apply_posted($m5subj, (int) $req['id'], $b, $m5col, 'requisition-edit');
                        if ($m5r !== '') { flash($m5r, 'error'); redirect('/requisition?id=' . (int) $req['id']); }
                    }
                }
                //  What the door left in the columns is the ONLY authorised state,
                //  snapshotted from the service's own subject list so a mapping that
                //  loses an entry cannot quietly drop the protection with it.
                $m5auth = function_exists('rasg_authorised_now') ? rasg_authorised_now('requisitions', (int) $req['id']) : [];
                //  §14 — the headcount ceiling, on the EDIT path and not only on
                //  creation. This was the defect the M4 audit found.
                $m4prevQty = (int) ($req['quantity'] ?? 0);
                //  GATE 2 — CHANGE CONTROL ON AN APPROVED REQUIREMENT.
                //
                //  The same rule the hiring request now follows: a material change
                //  to an approved requirement does not edit it. It becomes a
                //  proposal, the approved version stays in force, and this save
                //  writes nothing. A non-material change takes the ordinary path
                //  below, which is what D7 allows.
                //
                //  A8 also applies here: a person specification dropping BELOW the
                //  approved hiring request's minimum is a weakening, and goes
                //  through change control even when it is not otherwise material.
                if (function_exists('rver_propose')) {
                    $g2in = [];
                    foreach (array_merge($fields, $extraCols) as $g2f)
                        if (array_key_exists($g2f, $b)) $g2in[$g2f] = $norm($g2f, $b[$g2f] ?? '');
                    $g2res = rver_gate_requisition_edit((int) $req['id'], $g2in, $b);
                    if (is_array($g2res)) { flash((string) $g2res[1], $g2res[0] ? 'success' : 'error');
                                            redirect('/requisition?id=' . (int) $req['id']); }
                }
                $set = implode(',', array_map(fn($f)=>"$f=?", $fields)) . ',' . implode(',', array_map(fn($f)=>"$f=?", $extraCols));
                $vals = array_merge(array_map(fn($f)=>$norm($f, $b[$f] ?? ''), $fields), $extraVals, [$req['id']]);
                $pdo->prepare("UPDATE requisitions SET $set WHERE id=?")->execute($vals);
                //  M5 — defence in depth: whatever else this save wrote, ownership is
                //  put back to what the door authorised. A blind field list that
                //  regrows an ownership column cannot change ownership.
                if (function_exists('rasg_enforce_table'))
                    foreach (rasg_enforce_table('requisitions', (int) $req['id'], $m5auth) as $m5rev) flash($m5rev, 'error');
                if (function_exists('hreq_qty_enforce_after_write')) {
                    $m4why = hreq_qty_enforce_after_write((int) $req['id'], $m4prevQty);
                    if ($m4why !== '') { flash($m4why); redirect('/requisition?id=' . (int) $req['id']); }
                }
                if (function_exists('custom_save')) custom_save('requisition', (int)$req['id'], $b);
                // 1c — deployment groups; when present, the total headcount is authoritative.
                if (function_exists('req_groups_save')) { $gt = req_groups_save((int)$req['id'], $b);
                    if ($gt > 0) {
                        //  §14 — deployment groups overwrite quantity outright, so the
                        //  ceiling is re-checked after them too. Without this the groups
                        //  are a second way past the control.
                        $m4before = (int) (ops_one("SELECT quantity FROM requisitions WHERE id=?", [(int)$req['id']])['quantity'] ?? 0);
                        $pdo->prepare("UPDATE requisitions SET quantity=? WHERE id=?")->execute([$gt, (int)$req['id']]);
                        if (function_exists('hreq_qty_enforce_after_write')) {
                            $m4why = hreq_qty_enforce_after_write((int)$req['id'], $m4before);
                            if ($m4why !== '') { flash($m4why); redirect('/requisition?id=' . (int)$req['id']); }
                        }
                    } }
                if (function_exists('reqf_sync')) reqf_sync((int)$req['id']);   // M3 — the quantity may have changed
                flash("Requisition {$req['req_code']} updated."); redirect('/requisition?id=' . $req['id']);
            } else {
                //  ADR-001 (decided) — the DIRECT path. Asked here, at the write,
                //  rather than on the route: a route is exactly where a control
                //  gets forgotten (invariant I27), and this branch is the only
                //  one that CREATES. The edit branch above is untouched, so a
                //  requisition raised before the policy was switched on stays
                //  fully workable.
                if (function_exists('hreq_direct_path_block_reason')
                    && ($m4Direct = hreq_direct_path_block_reason()) !== '') {
                    flash($m4Direct, 'error');
                    redirect('/hiring-requests');
                }
                $code = function_exists('recruit_req_code')
                    ? recruit_req_code(($b['office_id'] ?? '') !== '' ? (int)$b['office_id'] : 0,
                                       ($b['client_id'] ?? '') !== '' ? (int)$b['client_id'] : 0, date('Y-m-d'))
                    : ops_next_code('requisitions', 'req_code', 'REQ');
                $cols = array_merge(['req_code'], $fields, $extraCols, ['created_by','created_at']);
                $vals = array_merge([$code], array_map(fn($f)=>$norm($f, $b[$f] ?? ''), $fields), $extraVals, [user_name(current_user()), date('c')]);
                $ph = implode(',', array_fill(0, count($cols), '?'));
                $pdo->prepare("INSERT INTO requisitions (" . implode(',', $cols) . ") VALUES ($ph)")->execute($vals);
                $id = $pdo->lastInsertId();
                //  M5 — the requisition is created UNOWNED and the owner is then set
                //  through the one door, so creation is protected by exactly the same
                //  controls as an edit. A refused owner leaves the requirement
                //  unassigned and says so; it never writes ownership nobody holds.
                //  The INSERT is not allowed to have set ownership on its way past;
                //  only the door may, immediately below.
                if (function_exists('rasg_enforce_table'))
                    rasg_enforce_table('requisitions', (int) $id, rasg_unowned('requisitions'));
                $m5note = '';
                if (function_exists('rasg_assign')) {
                    foreach ($m5own as $m5col => $m5subj) {
                        if (!array_key_exists($m5col, $b)) continue;
                        $m5res = rasg_assign($m5subj, (int) $id, $b[$m5col], ['expect' => null, 'source' => 'requisition-new']);
                        if (!$m5res['ok']) $m5note .= ' ' . rasg_refusal($m5subj, $m5res['code']);
                    }
                }
                if (function_exists('custom_save')) custom_save('requisition', (int)$id, $b);
                if (function_exists('req_groups_save')) { $gt = req_groups_save((int)$id, $b); if ($gt > 0) $pdo->prepare("UPDATE requisitions SET quantity=? WHERE id=?")->execute([$gt, (int)$id]); }
                flash("$code created — now add candidates against it." . $m5note, $m5note !== '' ? 'error' : 'success'); redirect('/requisition?id=' . $id);
            }
        }
        view('ops/requisition_form', ['req' => $req, 'offices' => offices_list(), 'inspectors' => inspectors_list(false),
            'clients' => clients_list(),
            'rccUsers' => function_exists('rcc_users') ? rcc_users() : [],
            'rccDepts' => function_exists('rcc_departments') ? rcc_departments() : [],
            // 1c — existing deployment groups + the current client's contacts for the picker.
            'groups' => ($req && function_exists('req_groups')) ? req_groups((int)$req['id']) : [],
            'clientContacts' => ($req && !empty($req['client_id']))
                ? ops_all("SELECT id, name, designation, mobile, email FROM partner_contacts WHERE partner_id=? ORDER BY is_primary DESC, name", [(int)$req['client_id']]) : [],
            'cfvals' => $req ? custom_values_map('requisition', $req['id']) : []]); return;
    }
    if ($route === 'requisition') {
        $req = ops_one("SELECT r.*, o.name office_name, bp.display_name client_name, bp.legal_name client_legal
                        FROM requisitions r LEFT JOIN offices o ON o.id=r.office_id
                        LEFT JOIN business_partners bp ON bp.id=r.client_id WHERE r.id=?", [(int)($_GET['id'] ?? 0)]);
        if (!$req) { http_response_code(404); view('notfound'); return; }
        $outgoing = $req['outgoing_inspector_id'] ? ops_one("SELECT id,name,salary_ctc,agency_cost FROM inspectors WHERE id=?", [$req['outgoing_inspector_id']]) : null;
        $hired = $req['hired_inspector_id'] ? ops_one("SELECT id,name,salary_ctc,agency_cost,placement_fee,roll_type FROM inspectors WHERE id=?", [$req['hired_inspector_id']]) : null;
        $cands = ops_all("SELECT c.*, t.label trade_label, s.label skill_label FROM candidates c
                          LEFT JOIN lookup_values t ON t.id=c.trade_id LEFT JOIN lookup_values s ON s.id=c.skill_id
                          WHERE c.requisition_id=? ORDER BY c.id DESC", [$req['id']]) ?: [];
        // Phase 4 intelligence: requirement health + explainable fit + pool matches.
        $health = function_exists('recruit_req_health') ? recruit_req_health($req) : null;
        if (function_exists('recruit_fit_score')) foreach ($cands as &$cd) { $cd['fit'] = recruit_fit_score($cd, $req); } unset($cd);
        $pool = [];
        if (function_exists('recruit_fit_score')) {
            //  BRANCH BATCH B6 (owner, 16 Nov 2026) — this query had no scope at
            //  all (DEF-REC-003). The pool is the company's own and no branch owns
            //  a candidate, so with "Offices can see each other's candidate pool"
            //  ON (the default) every office is offered every candidate who has not
            //  joined; OFF, only its own office's (and unattached) candidates.
            //  rpool_list_clause() is the one definition; it needs the class join.
            [$poolW, $poolA] = function_exists('rpool_list_clause') ? rpool_list_clause('c') : ['1=1', []];
            //  BATCH 2 · point 9 (owner, 17 Nov 2026) — a candidate whose process
            //  ENDED (rejected, withdrawn, offer declined, did not join) is back in
            //  every office's Best matches. Only a person who was HIRED is left
            //  out — asked of the classification as well as the legacy stage.
            $hiredOut = function_exists('reqf_class_expr') ? "COALESCE(" . reqf_class_expr('c') . ",'') <> 'FILLED'" : '1=1';
            $others = ops_all("SELECT c.*, t.label trade_label, s.label skill_label FROM candidates c
                               LEFT JOIN lookup_values t ON t.id=c.trade_id LEFT JOIN lookup_values s ON s.id=c.skill_id"
                               . (function_exists('reqf_class_join') ? reqf_class_join('c') : '') . "
                               WHERE (c.requisition_id IS NULL OR c.requisition_id<>?)
                                 AND c.stage <> 'ACCEPTED' AND $hiredOut
                                 AND $poolW
                               ORDER BY c.id DESC LIMIT 80", array_merge([$req['id']], $poolA)) ?: [];
            foreach ($others as $o) { $f = recruit_fit_score($o, $req); if ($f['score'] >= 55) { $o['fit'] = $f; $pool[] = $o; } }
            usort($pool, fn($a, $b) => $b['fit']['score'] <=> $a['fit']['score']); $pool = array_slice($pool, 0, 5);
            //  B6 / batch 2 — every office sees who is locked, and with whom; an
            //  office kept out by the lock sees only the name and the badge.
            if (function_exists('cand_process_badge')) {
                $lockMap = function_exists('rpool_lock_map') ? rpool_lock_map() : null;
                foreach ($pool as &$pc) {
                    $pc['in_process'] = cand_process_badge($pc, $lockMap);
                    $pc['locked_out'] = function_exists('cand_locked_for_me') && cand_locked_for_me($pc, $lockMap) !== null;
                } unset($pc);
            }
        }
        // P1b — the same ranked shortlist, but from the MARKETPLACE professional bench.
        $proPool = function_exists('recruit_pro_pool') ? recruit_pro_pool($req) : [];
        // Phase 5 — commercial rollup across hires (planned vs approved vs actual) + per-candidate commercials for the table.
        $rollup = function_exists('recruit_req_commercial_rollup') ? recruit_req_commercial_rollup($req) : null;
        $candComm = [];
        if (function_exists('assignment_commercials')) {
            foreach ($cands as $c) if (($c['stage'] ?? '') === 'ACCEPTED' || !empty($c['inspector_id'])) $candComm[$c['id']] = assignment_commercials($c, $req);
        }
        view('ops/requisition_detail', ['req' => $req, 'outgoing' => $outgoing, 'hired' => $hired, 'cands' => $cands, 'health' => $health, 'pool' => $pool, 'proPool' => $proPool, 'rollup' => $rollup, 'candComm' => $candComm,
            'groups' => function_exists('req_groups') ? req_groups((int)$req['id']) : []]); return;
    }
}

// ---- CV / hiring pipeline (deputation resourcing) --------------------------
function candidate_name($c) {
    // Collapse the gap left by an empty middle name so a letter never shows
    // "Asha  Rao" with a double space.
    $n = trim(preg_replace('/\s+/', ' ', ($c['first_name'] ?? '') . ' ' . ($c['middle_name'] ?? '') . ' ' . ($c['last_name'] ?? '')));
    return $n !== '' ? $n : '(no name)';
}
function nzc_cand($f, $v) {
    if (in_array($f, ['client_id','call_id','trade_id','skill_id','requisition_id','recruiter_id','group_id'], true)) return $v === '' ? null : (int)$v;
    if (in_array($f, ['experience_years','expected_rate'], true)) return $v === '' ? 0 : $v;
    return $v;
}
// One door for the candidate module — the M14 pattern, applied to the one register
// it never covered. A candidate has no branch of its own; it inherits the branch of
// the requisition it is raised against, so that is what scope is judged on.
//
// Two directions matter, and both are checked here rather than in each route:
//   · the candidate being acted on must belong to a requisition in your scope;
//   · a requisition you are MOVING it to must also be in your scope — otherwise a
//     branch-A user could push work onto branch B, and (since M3) write a status
//     change to a requisition they cannot even see.
//
// BRANCH BATCH B6 (owner, 16 Nov 2026), LOCK RULE OF BATCH 2 (owner, 17 Nov 2026)
// — the candidate pool is the company's own, so the first direction has three
// parts:
//   · LOCKED (an office scheduled the first interview, through offer and
//     onboarding until the process ends): nobody whose scope does not cover that
//     office may open the page or use ANY candidate route, by any method —
//     refused naming the office (cand_lock_require()).
//   · READING (the candidate page itself): another office's candidate who is not
//     locked may be opened IN FULL while "Offices can see each other's candidate
//     pool" is ON (cand_pool_may_view()).
//   · WORKING (every other candidate route): asked of the one guard,
//     cand_other_office_block(). A candidate who is not locked but is on another
//     office's requisition is taken on by linking them to your own requisition.
function cand_scope_gate($route = '', $method = '') {
    if (!function_exists('scope_allows')) return;
    $reqOffice = function ($reqId) {
        $reqId = (int) $reqId; if ($reqId <= 0) return null;
        try { return ops_one("SELECT office_id, sbu FROM requisitions WHERE id=?", [$reqId]) ?: null; }
        catch (Throwable $e) { return null; }
    };
    $to = (int) ($_POST['requisition_id'] ?? $_GET['requisition_id'] ?? 0);
    // The candidate named on this request.
    $id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
    if ($id > 0) {
        $isPost = strtoupper((string) $method) === 'POST';
        if (function_exists('cand_other_office_block')) {
            if (function_exists('cand_lock_require')) cand_lock_require($id);
            if ($route === 'candidate' && !$isPost) {
                ops_require(cand_pool_may_view($id), 'This candidate belongs to a requisition outside your office / branch scope.');
            } else {
                cand_other_office_require($id, ['to_requisition' => $to, 'form' => ($route === 'candidate-edit' && !$isPost)]);
            }
        } else {
            try { $cand = ops_one("SELECT requisition_id FROM candidates WHERE id=?", [$id]); }
            catch (Throwable $e) { $cand = null; }
            if ($cand && !empty($cand['requisition_id'])) {
                $r = $reqOffice($cand['requisition_id']);
                if ($r) ops_require(scope_allows($r['office_id'] ?? null, $r['sbu'] ?? null),
                                    'This candidate belongs to a requisition outside your office / branch scope.');
            }
        }
    }
    // The requisition this request is attaching the candidate TO.
    if ($to > 0) {
        $r = $reqOffice($to);
        if ($r) ops_require(scope_allows($r['office_id'] ?? null, $r['sbu'] ?? null),
                            'That requisition is outside your office / branch scope.');
    }
}

function ops_candidates($route, $method) {
    cand_scope_gate($route, $method);   // M3 audit — branch scope, before anything reads an id (B6: + the other-office block)
    $pdo = db();

    // stage transition (+ optional hire = create inspector)
    if ($route === 'candidate-cv' && $method === 'POST') {
        ops_require(hiring_can_edit(), 'This needs the Recruitment edit tick (Who can do what) — to update CVs.');
        $id = (int)($_GET['id'] ?? 0); $cand = ops_one("SELECT * FROM candidates WHERE id=?", [$id]);
        if (!$cand) { http_response_code(404); view('notfound'); return; }
        $text = trim($_POST['cv_text'] ?? ''); $fileName = $cand['cv_file_name'] ?? ''; $note = '';
        if (!empty($_FILES['cv_file']['tmp_name']) && (int)$_FILES['cv_file']['error'] === 0) {
            [$ext, $n2] = cv_text_from_upload($_FILES['cv_file']['tmp_name'], $_FILES['cv_file']['name']);
            if ($ext !== '') $text = $ext; $fileName = $_FILES['cv_file']['name']; if ($n2) $note = $n2;
        }
        $kw = cv_extract_keywords($text);
        $pdo->prepare("UPDATE candidates SET cv_text=?, cv_keywords=?, cv_file_name=?, cv_analyzed_at=? WHERE id=?")->execute([$text, $kw, $fileName, date('c'), $id]);
        flash(($kw !== '' ? (substr_count($kw, ',') + 1) . ' keyword(s) extracted for search.' : 'CV saved (no keywords found — paste more text).') . ($note ? ' Note: ' . $note : ''));
        redirect('/candidate?id=' . $id);
    }
    if ($route === 'candidate-client' && $method === 'POST') {
        ops_require(hiring_can_edit(), 'This needs the Recruitment edit tick (Who can do what) — to update client tracking.');
        $id = (int)($_GET['id'] ?? 0); $cand = ops_one("SELECT * FROM candidates WHERE id=?", [$id]);
        if (!$cand) { http_response_code(404); view('notfound'); return; }
        $b = $_POST;
        // §12 submission guard — first time we mark this person submitted to this
        // client, warn if the same person was already submitted (avoid a double
        // client submission). "Submit anyway" (sub_ack) proceeds.
        $newSub = trim((string)($b['submitted_client_date'] ?? '')) !== '' && trim((string)($cand['submitted_client_date'] ?? '')) === '';
        if ($newSub && empty($b['sub_ack']) && function_exists('cand_submission_dupes')) {
            $sd = cand_submission_dupes($cand);
            if ($sd) {
                $who = implode(', ', array_map(fn($x) => $x['cand_code'] . ' (' . trim(($x['first_name'] ?? '') . ' ' . ($x['last_name'] ?? '')) . ', ' . ($x['submitted_client_date'] ?: '—') . ')', $sd));
                flash('Already submitted to this client — ' . $who . '. Check the submission history, then tick “submit anyway” to record it.', 'warning');
                redirect('/candidate?id=' . $id);
            }
        }
        $pdo->prepare("UPDATE candidates SET submitted_client_date=?, client_feedback=?, client_feedback_date=?, client_feedback_note=?, interview_required=?, interview_date=?, interview_done_date=?, interview_outcome=? WHERE id=?")
            ->execute([$b['submitted_client_date'] ?? '', $b['client_feedback'] ?? '', $b['client_feedback_date'] ?? '', trim($b['client_feedback_note'] ?? ''),
                !empty($b['interview_required']) ? 1 : 0, $b['interview_date'] ?? '', $b['interview_done_date'] ?? '', $b['interview_outcome'] ?? '', $id]);
        flash('Client submission / interview tracking updated.');
        redirect('/candidate?id=' . $id);
    }
    if ($route === 'candidate-credential' && $method === 'POST') {
        ops_require(hiring_can_edit(), 'This needs the Recruitment edit tick (Who can do what) — to send credential requests.');
        $id = (int)($_GET['id'] ?? 0); $cand = ops_one("SELECT * FROM candidates WHERE id=?", [$id]);
        if (!$cand) { http_response_code(404); view('notfound'); return; }
        [$ok, $msg] = cv_send_credential_request($cand);
        $pdo->prepare("UPDATE candidates SET credential_requested=1 WHERE id=?")->execute([$id]);
        flash($ok ? 'Credential-request e-mail sent to the candidate.' : ('Logged; ' . $msg), $ok ? 'success' : 'warning');
        redirect('/candidate?id=' . $id);
    }
    // ========================================================================
    //  RB-2 — MARK AS JOINED
    //
    //  Accepted (Hired) means the requirement was filled by a hired person. It
    //  says nothing about whether they actually turned up, and the business
    //  needs both numbers: "8 of 10 hired, 6 of them joined" is a sentence a
    //  manager can act on; "10 of 10 filled" when six people have started is
    //  not. Joining is therefore recorded by somebody who knows it happened,
    //  never derived from the stage.
    //
    //  Reversible, because people are marked joined by mistake and a date that
    //  cannot be corrected is worse than no date at all.
    // ========================================================================
    if ($route === 'candidate-joined') {
        ops_require(hiring_can_edit(), 'This needs the Recruitment edit tick (Who can do what) — to record a joining.');
        $id   = (int)($_GET['id'] ?? 0);
        $cand = ops_one("SELECT * FROM candidates WHERE id=?", [$id]);
        if (!$cand) { http_response_code(404); view('notfound'); return; }
        //  A record id is never proof of authorisation (invariant I25).
        if (function_exists('connect_identity_scope_ok') && !connect_identity_scope_ok('candidate', $id)) {
            http_response_code(404); view('notfound'); return;
        }
        if ($method !== 'POST') redirect('/candidate?id=' . $id);

        $undo = !empty($_POST['undo']);
        if ($undo) {
            //  GATE 5 — clearing a joining must also take the person back OFF the
            //  roster. Before this it cleared the date and left them ACTIVE, so
            //  the record said "has not joined" while the scheduler said
            //  "available for work" — the exact contradiction this gate removes.
            //
            //  The date and the operational status are ONE fact, so they move in
            //  ONE transaction: a cleared date with the person still schedulable
            //  is worse than changing nothing at all.
            $stoodDown = false; $cleared = false;
            try {
                db()->beginTransaction();
                //  Conditional, so pressing Undo twice is one event, not two.
                $st = db()->prepare("UPDATE candidates SET joined_at=NULL WHERE id=? AND joined_at IS NOT NULL AND joined_at<>''");
                $st->execute([$id]);
                $cleared = $st->rowCount() >= 1;
                if ($cleared) {
                    if ((int)($cand['inspector_id'] ?? 0) > 0 && function_exists('wf_join_stand_down'))
                        $stoodDown = wf_join_stand_down((int)$cand['inspector_id'], 'joining record removed');
                    if (function_exists('act_log')) {
                        try { act_log('CANDIDATE', $id, 'JOINING_CLEARED', 'Joining record removed'); } catch (Throwable $e) {}
                    }
                }
                db()->commit();
            } catch (Throwable $e) {
                try { db()->rollBack(); } catch (Throwable $e2) {}
                flash('That joining could not be removed. Nothing was changed — please try again.', 'error');
                redirect('/candidate?id=' . $id);
            }
            if ($cleared && function_exists('reqf_sync') && !empty($cand['requisition_id'])) { try { reqf_sync((int)$cand['requisition_id']); } catch (Throwable $e) {} }
            flash(!$cleared
                ? 'No joining was recorded for this person, so there was nothing to remove.'
                : ('Joining removed. This person is still recorded as hired'
                   . ($stoodDown ? ', and is no longer available for scheduling until a joining is recorded again.' : '.')));
            redirect('/candidate?id=' . $id);
        }

        //  Only a hired person can have joined, and only one who actually has a
        //  team record — otherwise "joined" would again mean something the
        //  system cannot back up.
        //  ASKED OF THE AUTHORITY, NOT OF THE ABANDONED COLUMN.
        //
        //  This compared candidates.stage with the literal 'ACCEPTED'. The
        //  configured pipeline stopped writing that column on purpose, so on the
        //  default pipeline a genuinely hired person — terminal stage, classified
        //  FILLED — was refused here, and the control was never even drawn.
        //  rpipe_cand_hired() asks the configured stage kind, and still answers
        //  yes for a pre-pipeline candidate whose legacy value is ACCEPTED.
        $isHired = function_exists('rpipe_cand_hired')
            ? rpipe_cand_hired($cand)
            : strtoupper((string)($cand['stage'] ?? '')) === 'ACCEPTED';
        if (!$isHired) {
            flash('Only somebody who has been hired can be marked as joined.', 'error');
            redirect('/candidate?id=' . $id);
        }
        //  A JOINING NEEDS SOMEBODY TO JOIN. This guard stays — "joined" must
        //  mean something the system can back up — but it is no longer a dead
        //  end. There is exactly ONE mechanism that creates a team record
        //  (rcv_convert, through the hire action), because it also runs the
        //  duplicate check, the employee number and the team-role questions.
        //  Inventing a second one here would bypass all of them, so the person
        //  is told what is missing and where it is done instead.
        if ((int)($cand['inspector_id'] ?? 0) <= 0) {
            flash('This person has reached the end of the recruitment process but has no team record yet, '
                . 'so there is nothing to put on the roster. Use "Move this candidate" to record the hire '
                . 'first — that is what creates their team record — then mark the joining.', 'error');
            redirect('/candidate?id=' . $id);
        }
        $when = trim((string)($_POST['joined_on'] ?? ''));
        if ($when === '') $when = date('Y-m-d');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $when)) {
            flash('That joining date could not be read. Use the date picker and try again.', 'error');
            redirect('/candidate?id=' . $id);
        }
        if (strtotime($when) > strtotime(date('Y-m-d'))) {
            flash('A joining date in the future cannot be recorded — mark them joined on the day they start.', 'error');
            redirect('/candidate?id=' . $id);
        }
        //  GATE 5 — JOINING IS THE ACTIVATION BOUNDARY.
        //
        //  This is the single place in the product where a hired person becomes
        //  an operationally active member of the workforce. The joining date and
        //  the operational status are one business fact and are written together:
        //  a date without the activation leaves operations unable to schedule
        //  somebody who has actually started, and an activation without the date
        //  puts somebody to work with no record of when they began.
        $activated = false; $isNew = false;
        try {
            db()->beginTransaction();
            //  Conditional first, so a genuine joining is distinguishable from a
            //  correction to a joining already recorded — and so two clicks a
            //  microsecond apart produce ONE joining rather than two.
            $st = db()->prepare("UPDATE candidates SET joined_at=? WHERE id=? AND (joined_at IS NULL OR joined_at='')");
            $st->execute([$when, $id]);
            $isNew = $st->rowCount() >= 1;
            if (!$isNew) db()->prepare("UPDATE candidates SET joined_at=? WHERE id=?")->execute([$when, $id]);
            //  Activation carries its own precondition (wf_join_activate), so
            //  correcting a date never re-activates somebody who has since left.
            if (function_exists('wf_join_activate'))
                $activated = wf_join_activate((int)$cand['inspector_id'], 'joined on ' . $when);
            if (function_exists('act_log')) {
                try {
                    act_log('CANDIDATE', $id, $isNew ? 'JOINED' : 'NOTE',
                        $isNew ? 'Recorded as joined on ' . $when : 'Joining date corrected to ' . $when);
                } catch (Throwable $e) {}
            }
            db()->commit();
        } catch (Throwable $e) {
            try { db()->rollBack(); } catch (Throwable $e2) {}
            flash('That joining could not be recorded. Nothing was changed — please try again.', 'error');
            redirect('/candidate?id=' . $id);
        }
        if (function_exists('reqf_sync') && !empty($cand['requisition_id'])) { try { reqf_sync((int)$cand['requisition_id']); } catch (Throwable $e) {} }
        //  Owner, 9 Nov 2026 — joined, so they belong to their department from now
        //  on: the department the candidate was recruited for (their own, or the
        //  requirement's, or its position's) goes onto their team record, and onto
        //  their login if they have one and it has none. A department already set
        //  by hand is never overwritten.
        $joinDept = '';
        if ($activated || $isNew) {
            $joinDept = function_exists('candidate_join_department') ? candidate_join_department($cand) : '';
            if ($joinDept !== '') {
                try {
                    db()->prepare("UPDATE inspectors SET department=? WHERE id=? AND COALESCE(department,'')=''")->execute([$joinDept, (int)$cand['inspector_id']]);
                    db()->prepare("UPDATE users SET department=? WHERE inspector_id=? AND COALESCE(department,'')=''")->execute([$joinDept, (int)$cand['inspector_id']]);
                    if (function_exists('act_log')) act_log('CANDIDATE', $id, 'NOTE', 'Placed in the ' . $joinDept . ' department on joining');
                } catch (Throwable $e) {}
            }
        }
        //  Say what actually happened. If the activation did NOT take effect the
        //  person will not appear for scheduling, and the one thing we must not do
        //  is report plain success and let somebody discover that next week.
        $nowSt = (string)ops_val("SELECT status FROM inspectors WHERE id=?", [(int)$cand['inspector_id']]);
        if ($activated) {
            flash('Recorded as joined on ' . $when . '. They are now on the team' . ($joinDept !== '' ? ', in the ' . $joinDept . ' department,' : '') . ' and available for scheduling.');
        } elseif (!function_exists('wf_is_active') || wf_is_active($nowSt)) {
            flash($isNew ? 'Recorded as joined on ' . $when . '.' : 'Joining date updated to ' . $when . '.');
        } else {
            flash('Joining recorded on ' . $when . ', but this person\'s team record is marked “'
                . (function_exists('wf_status_label') ? wf_status_label($nowSt) : $nowSt)
                . '”, so they will not appear for scheduling until that is changed.', 'warning');
        }
        redirect('/candidate?id=' . $id);
    }

    if ($route === 'candidate-stage') {
        ops_require(hiring_can_edit(), 'This needs the Recruitment edit tick (Who can do what) — to move a candidate.');
        $id = (int)($_GET['id'] ?? 0);
        $cand = ops_one("SELECT * FROM candidates WHERE id=?", [$id]);
        if (!$cand) { http_response_code(404); view('notfound'); return; }
        if ($method === 'POST') {
            $to = $_POST['to_stage'] ?? '';
            if (!isset(lk_options_or('candidate_stage', CAND_STAGES)[$to])) { flash('Unknown stage.', 'error'); redirect('/candidate?id=' . $id); }
            //  PHASE 3 · M4 §13 — THE EXECUTION BOUNDARY. Every stage move passes
            //  through this route — shortlist, interview, offer, hire — so this is
            //  the one place that has to ask. An adversarial probe shortlisted AND
            //  offered a candidate on a hiring request whose approval had been
            //  invalidated, because only candidate CREATION was gated.
            //
            //  Moving a candidate BACKWARDS or out of the pipeline is not
            //  recruitment execution and is not blocked: withdrawing, rejecting or
            //  holding a candidate while approval is pending is exactly what a
            //  coordinator should still be able to do. Advancing is the act that
            //  spends unapproved authority.
            //  PHASE 3 · M6 — the same advancing/closing split, now asking the
            //  INTEGRATED question: M4's approval boundary, the requirement's own
            //  state, and — for a joining — whether an approved seat is actually
            //  free. The M6 attack recorded three people joining a two-seat
            //  requirement, because the ceiling was enforced when the requisition
            //  was raised and never again.
            $m4Advancing = !in_array($to, ['REJECTED','WITHDRAWN','OFFER_DECLINED','HOLD'], true);
            $m6Joining   = in_array($to, function_exists('rexec_filled_stages') ? rexec_filled_stages() : ['ACCEPTED'], true);
            if ($m4Advancing && !empty($cand['requisition_id']) && function_exists('rexec_block_reason')) {
                $m6why = rexec_block_reason((int) $cand['requisition_id'], $m6Joining ? 'JOIN' : 'ADVANCE', $id);
                if ($m6why !== '') { flash($m6why, 'error'); redirect('/candidate?id=' . $id); }
            }
            $remark = trim($_POST['remark'] ?? '');
            $decided = in_array($to, ['ACCEPTED','REJECTED','WITHDRAWN','OFFER_DECLINED'], true) ? date('c') : ($cand['decided_at'] ?: '');
            // Phase 7 — when a candidate is lost, record WHERE (drop point) and WHY
            // (drop reason). Moving to a live stage clears any stale drop info.
            $lost = in_array($to, ['REJECTED','WITHDRAWN','OFFER_DECLINED','HOLD'], true);
            $dropPoint  = $lost ? substr(trim((string)($_POST['drop_point'] ?? '')), 0, 30) : '';
            $dropReason = $lost ? substr(trim((string)($_POST['drop_reason'] ?? '')), 0, 60) : '';
            //  Owner, 9 Nov 2026 — "an option if candidate is dropped or has dropped
            //  at any stage for whatsoever reason". Dropping is allowed from every
            //  stage, and is never silent: it needs a reason — chosen from the list
            //  or written in the remark. Where it happened is filled in when left blank.
            $isDrop = in_array($to, ['REJECTED', 'WITHDRAWN', 'OFFER_DECLINED'], true);
            $wasHired = function_exists('rpipe_cand_hired') ? rpipe_cand_hired($cand) : strtoupper((string)($cand['stage'] ?? '')) === 'ACCEPTED';
            if ($isDrop && $dropReason === '' && $remark === '') {
                flash('Say why this candidate is being dropped — choose a drop reason or write a remark. It is kept on the candidate and in the drop-off report.', 'error');
                redirect('/candidate?id=' . $id);
            }
            if ($isDrop && $wasHired && trim((string)($cand['joined_at'] ?? '')) !== '') {
                flash('This person has already joined, so they are no longer a candidate to drop. If they have left, record it on their team record.', 'error');
                redirect('/candidate?id=' . $id);
            }
            if ($isDrop && $dropPoint === '') {
                $fromSt = strtoupper((string)($cand['stage'] ?? ''));
                $dropPoint = $wasHired ? 'ACCEPTED_NO_JOIN' : (in_array($fromSt, ['RECEIVED', 'SUBMITTED', ''], true) ? 'INITIAL' : 'IN_BETWEEN');
            }

            //  GATE 1B — WHERE THIS MOVE IS ACTUALLY RECORDED.
            //
            //  This route stays the execution choke point: the approval boundary,
            //  the seat question, the joining transaction, the workforce record and
            //  the drop reason all live behind it, and Gate 0 showed what happens
            //  when that is disturbed. What changes is WHERE the move lands. The
            //  requested legacy target is translated into the candidate's own
            //  pipeline stage, and the pipeline position is what gets written —
            //  because the pipeline is now the current state.
            //
            //  $pipeTarget is null when no deterministic translation exists: the
            //  candidate is not in a pipeline at all (a pool candidate — D3, they
            //  must NOT be given one), or the requested value is an early step that
            //  names no single configured stage. The legacy column is then written
            //  exactly as before, because for those candidates it is the only
            //  record there is. It is never written as well as the pipeline.
            $pipeTarget = function_exists('rpipe_stage_for_legacy_target')
                ? rpipe_stage_for_legacy_target($cand, $to) : null;
            $priorPipeStage = (int) ($cand['pipeline_stage_id'] ?? 0);

            // ================================================================
            //  RB-3 · STEP 3 — A JOINING IS ONE TRANSACTION, OR IT IS NOTHING
            //
            //  Owner decision: every refusable check happens before the
            //  transaction; the stage transition, the KPI stage ledger, the
            //  workforce record, the employee number, the requirement's
            //  standing and the source credit all happen inside it.
            //
            //  Only a JOINING takes this path. Every other stage move —
            //  shortlist, interview, offer, reject, withdraw, hold — keeps the
            //  behaviour it has always had, a few lines down, untouched.
            // ================================================================
            $rqId     = (int)($cand['requisition_id'] ?? 0);
            //  RB-1 — EVERY ACCEPTED CANDIDATE GETS A WORKFORCE RECORD.
            //
            //  This used to test a posted "make inspector" flag: a hidden
            //  checkbox decided whether a hired person existed as a member of the
            //  team at all. Leave it unticked and the business had somebody marked
            //  Accepted (Hired) with nobody behind them — no employee number, no
            //  record, nothing for payroll, operations or reporting to work from.
            //  Whether a hire becomes a person was never a recruiter preference.
            //
            //  The checkbox is gone. `dup_ack` is NOT this checkbox and stays: it
            //  is the duplicate-match acknowledgement, which the owner requires.
            $wantHire = ($to === 'ACCEPTED'
                         && empty($cand['inspector_id']) && function_exists('rcv_convert'));
            $msg = 'Candidate moved to ' . lk_options_or('candidate_stage', CAND_STAGES)[$to] . '.';

            if ($m6Joining) {
                //  §7 — EVERY REFUSABLE CONDITION, SETTLED BEFORE THE TRANSACTION.
                //  An honest refusal should never have to open a transaction,
                //  write a stage and a ledger row, and then throw it all away.
                //  Nothing here is re-implemented: it calls the functions that
                //  already own each question, Step 2's included.
                if (function_exists('rcv_refusal_before_transaction')) {
                    $pre = rcv_refusal_before_transaction($cand, [
                        'want_hire' => $wantHire,
                        'dup_ack'   => (string)($_POST['dup_ack'] ?? ''),
                        'team_role' => (string)($_POST['team_role'] ?? ''),
                        'actor_id'  => (int)(current_user()['id'] ?? 0),
                    ]);
                    if ($pre !== '') {
                        if (function_exists('rcv_audit_or_report'))
                            rcv_audit_or_report($id, 'IDENTITY_REFUSED', 'Acceptance refused before any change — ' . $pre);
                        flash('Candidate could not be accepted. ' . $pre, 'error');
                        redirect('/candidate?id=' . $id);
                    }
                }
                //  BEFORE the transaction: every schema migration this path can
                //  reach. MariaDB commits implicitly on any DDL, so one firing
                //  inside would silently commit a half-finished acceptance.
                if (function_exists('rcv_prewarm_migrations')) rcv_prewarm_migrations();

                $tx = false; $cv = null; $insId = 0; $p4rev = '';
                try { $tx = (bool)$pdo->beginTransaction(); } catch (Throwable $e) { $tx = false; }
                try {
                    //  1 · THE SEAT, decided under a lock on the requirement.
                    //
                    //  LOCK ORDER — requirement, then candidate, then the
                    //  workforce insert. One direction, everywhere. Step 1 paid
                    //  for this lesson: inconsistent ordering between the
                    //  candidate row and the employee-number key produced an
                    //  InnoDB deadlock in three runs out of three.
                    //
                    //  SQLite needs no row lock: it serialises writers across
                    //  the whole database, so the first writer in is the only
                    //  one inside this block.
                    if ($rqId > 0) {
                        if (db_driver() !== 'sqlite')
                            $pdo->prepare("SELECT id FROM requisitions WHERE id=? FOR UPDATE")->execute([$rqId]);
                        $seatWhy = function_exists('rexec_block_reason')
                                 ? (string)rexec_block_reason($rqId, 'JOIN', $id) : '';
                        //  Re-asked HERE, holding the lock. The identical check a
                        //  few lines above is only an early courtesy refusal; this
                        //  is the one that decides, and it is why the loser is
                        //  stopped at the save rather than unwound after it.
                        if ($seatWhy !== '') throw new RuntimeException('SEAT|' . $seatWhy);
                    }

                    //  2 · THE STAGE — written as a PIPELINE POSITION when the
                    //      candidate has one, still inside this transaction, so a
                    //      joining remains one atomic act.
                    try {
                        if ($pipeTarget) {
                            $stw = $pdo->prepare("UPDATE candidates SET pipeline_id=?, pipeline_stage_id=?, decided_at=?, drop_point=?, drop_reason=? WHERE id=?");
                            $stw->execute([(int) $pipeTarget['pipeline_id'], (int) $pipeTarget['id'], $decided, $dropPoint, $dropReason, $id]);
                        } else {
                            $stw = $pdo->prepare("UPDATE candidates SET stage=?, decided_at=?, drop_point=?, drop_reason=? WHERE id=?");
                            $stw->execute([$to, $decided, $dropPoint, $dropReason, $id]);
                        }
                    } catch (Throwable $e) {
                        if ($pipeTarget) {
                            $stw = $pdo->prepare("UPDATE candidates SET pipeline_id=?, pipeline_stage_id=?, decided_at=? WHERE id=?");
                            $stw->execute([(int) $pipeTarget['pipeline_id'], (int) $pipeTarget['id'], $decided, $id]);
                        } else {
                            $stw = $pdo->prepare("UPDATE candidates SET stage=?, decided_at=? WHERE id=?");
                            $stw->execute([$to, $decided, $id]);
                        }
                    }
                    //  "Nothing was written AND it was not already there" still means
                    //  the row went away underneath us. Asked of whichever column
                    //  this move actually targeted.
                    $already = $pipeTarget
                        ? ($priorPipeStage === (int) $pipeTarget['id'])
                        : ((string) $cand['stage'] === (string) $to);
                    if ($stw->rowCount() < 1 && !$already)
                        throw new RuntimeException('GONE|That application is no longer there.');

                    //  3 · THE KPI STAGE LEDGER, inside — the owner named it
                    //      explicitly, so a ledger this path cannot write is an
                    //      acceptance that does not happen.
                    if (function_exists('rkpi_stage_log')
                        && !rkpi_stage_log($id, (string)$cand['stage'], $to, [
                               'from_code' => strtoupper((string)$cand['stage']), 'to_code' => strtoupper((string)$to),
                               'track' => 'LEGACY', 'kind' => 'MOVE',
                               'remark' => $remark, 'actor' => user_name(current_user())]))
                        throw new RuntimeException('LEDGER|The stage history could not be recorded, so nothing was changed.');

                    //  4 · THE WORKFORCE RECORD and its employee number.
                    //      rcv_convert() sees it is inside somebody else's
                    //      transaction, joins it, commits nothing, and RE-THROWS
                    //      on failure so this unwinds — the contract Batch 2 built.
                    if ($wantHire) {
                        $cv = rcv_convert($id, [
                            //  RB-3 Step 2 — the tick, carried to the action that
                            //  decides. The route is a courier, not a gate.
                            'dup_ack'       => (string)($_POST['dup_ack'] ?? ''),
                            'team_role'     => (string)($_POST['team_role'] ?? ''),
                            'agency_id'     => ($_POST['agency_id'] ?? '') !== '' ? (int)$_POST['agency_id'] : 0,
                            'roll_type'     => (string)($_POST['roll_type'] ?? ''),
                            'placement_fee' => ($_POST['placement_fee'] ?? '') !== '' ? (float)$_POST['placement_fee'] : 0,
                            'agency_cost'   => ($_POST['agency_cost'] ?? '') !== '' ? (float)$_POST['agency_cost'] : 0,
                        ]);
                        if (empty($cv['ok'])) throw new RuntimeException('CONV|' . (string)($cv['message'] ?? 'The hire could not be completed.'));
                        $insId = (int)$cv['inspector_id'];
                        if ($rqId > 0)
                            $pdo->prepare("UPDATE requisitions SET hired_inspector_id=? WHERE id=?")->execute([$insId, $rqId]);
                    }

                    //  5 · THE SOURCE CREDIT (Phase 4) and 6 · THE REQUIREMENT'S
                    //      STANDING (M3), both inside, so a rollback takes them
                    //      back with everything else.
                    if (function_exists('rful_enforce_candidate'))
                        $p4rev = (string)rful_enforce_candidate($id, (int)($cand['allocation_id'] ?? 0));
                    if ($rqId > 0 && function_exists('reqf_sync')) reqf_sync($rqId);

                    if ($tx) $pdo->commit();
                } catch (Throwable $e) {
                    if ($tx) { try { $pdo->rollBack(); } catch (Throwable $e2) {} }
                    //  NOTHING happened: no stage move, no team member, no
                    //  employee number consumed, no ledger row. The application
                    //  is exactly where it was.
                    $parts = explode('|', $e->getMessage(), 2);
                    $why = count($parts) === 2 ? $parts[1] : 'The acceptance could not be completed, so nothing was changed.';
                    //  Audited OUTSIDE the transaction that just disappeared —
                    //  a refusal nobody can see is not a refusal (decision 2).
                    if (function_exists('rcv_audit_or_report'))
                        rcv_audit_or_report($id, 'IDENTITY_REFUSED', 'Acceptance refused, nothing changed — ' . $why);
                    flash('Candidate could not be accepted. ' . $why, 'error');
                    redirect('/candidate?id=' . $id);
                }

                //  COMMITTED. Everything below only describes what happened.
                if ($p4rev !== '') flash($p4rev, 'error');
                if ($wantHire && $cv) {
                    if ($rqId > 0)
                        $msg .= function_exists('reqf_summary_text')
                              ? ' Requisition: ' . reqf_summary_text($rqId) . '.' : ' Requisition filled.';
                    $msg .= ' Added to ' . THP('engineer') . ' (' . ($cv['branch_source'] === 'requisition' ? 'branch from the requirement' : 'branch from the recruiter') . ') — you can now allocate ' . Tlp('job') . ' to them.';
                    //  BD2 — STATE B is never dressed up as STATE A.
                    if (($cv['identity'] ?? '') === 'NOT_ENTITLED')
                        $msg .= ' The cross-system identity record was not created (the marketplace add-on is not active); it can be linked later.';
                }
                flash($msg);
                redirect('/candidate?id=' . $id);
            }

            //  GATE 1B — the pipeline position when there is one, the legacy column
            //  only for candidates who have none. Never both.
            try {
                if ($pipeTarget) $pdo->prepare("UPDATE candidates SET pipeline_id=?, pipeline_stage_id=?, decided_at=?, drop_point=?, drop_reason=? WHERE id=?")
                    ->execute([(int) $pipeTarget['pipeline_id'], (int) $pipeTarget['id'], $decided, $dropPoint, $dropReason, $id]);
                else $pdo->prepare("UPDATE candidates SET stage=?, decided_at=?, drop_point=?, drop_reason=? WHERE id=?")
                    ->execute([$to, $decided, $dropPoint, $dropReason, $id]);
            } catch (Throwable $e) {
                if ($pipeTarget) $pdo->prepare("UPDATE candidates SET pipeline_id=?, pipeline_stage_id=?, decided_at=? WHERE id=?")
                    ->execute([(int) $pipeTarget['pipeline_id'], (int) $pipeTarget['id'], $decided, $id]);
                else $pdo->prepare("UPDATE candidates SET stage=?, decided_at=? WHERE id=?")->execute([$to, $decided, $id]);
            }
            //  PHASE 5 — the ledger records the move HERE, at the moment it
            //  happened, and not after the compensating checks below.
            //
            //  Two reasons, both found by reading the order rather than the code.
            //  The M6 gate can revert a joining and then redirect, which exits —
            //  so a move that was reverted used to leave NO ledger entry at all.
            //  And once the revert writes its own row, a move recorded after it
            //  would land second and the ledger would end at the joined stage
            //  again: the exact false claim Phase 5 is here to remove.
            if (function_exists('rkpi_stage_log'))
                rkpi_stage_log($id, (string) $cand['stage'], $to, [
                    'from_code' => strtoupper((string) $cand['stage']), 'to_code' => strtoupper((string) $to),
                    'track' => 'LEGACY', 'kind' => 'MOVE',
                    'remark' => $remark, 'actor' => user_name(current_user())]);
            //  M6 — the compensating check. Check-then-write is not atomic, so two
            //  processes recording a joining at the same instant both pass the gate
            //  above; this puts the loser back and says so. The same shape M4 used
            //  for the headcount ceiling and M5 for ownership.
            //  A JOINING never reaches here any more — it returned above, having
            //  settled its seat inside the transaction under a lock. This
            //  compensating revert stays exactly as it was for every other path
            //  that can still reach it.
            if ($m6Joining && function_exists('rexec_join_enforce_after_write')) {
                //  The prior position is handed over whole — legacy value AND pipeline
                //  stage, 0 meaning "they were not on a pipeline" — so a refused
                //  joining puts the row back exactly as it was found.
                $m6rev = rexec_join_enforce_after_write($id, (string) $cand['stage'],
                                                        (string) ($cand['decided_at'] ?? ''), $priorPipeStage);
                if ($m6rev !== '') { flash($m6rev, 'error'); redirect('/candidate?id=' . $id); }
            }
            //  PHASE 4 — the stage move is what CREDITS a source, so the source's
            //  own ceiling is settled here too. If the allocation has no seat left,
            //  the credit is dropped back to the direct path; the person keeps the
            //  seat M6 just gave them on the requirement. A source is never
            //  over-credited and an established credit is never displaced.
            if (function_exists('rful_enforce_candidate')) {
                $p4rev = rful_enforce_candidate($id, (int) ($cand['allocation_id'] ?? 0));
                if ($p4rev !== '') flash($p4rev, 'error');
            }
            // M3 — every stage move passes through here, so the requisition's
            // standing is recomputed here rather than only on the hire path.
            // Accepting without creating a workforce record, and reversing a hire,
            // both change how many seats are filled.
            //  A hired person who never started (owner, 9 Nov 2026): their team
            //  record was waiting to join — it is closed, so they are never
            //  scheduled or counted, and the seat goes back to the requirement.
            if ($isDrop && $wasHired && (int)($cand['inspector_id'] ?? 0) > 0 && function_exists('wf_status_move')) {
                try { wf_status_move((int)$cand['inspector_id'], WF_ST_JOINING, WF_ST_INACTIVE,
                        'Did not join — ' . ($dropReason !== '' ? ((function_exists('rcc_drop_reasons') ? rcc_drop_reasons() : [])[$dropReason] ?? $dropReason) : $remark)); } catch (Throwable $e) {}
            }
            if (!empty($cand['requisition_id']) && function_exists('reqf_sync')) reqf_sync((int)$cand['requisition_id']);
            //  Only NON-JOINING moves reach here. A joining returned above from
            //  the single transaction that performs it, so the conversion block
            //  that used to sit here — running AFTER the stage move had already
            //  committed, which is the defect this step removes — is gone rather
            //  than left behind to drift out of step with the path replacing it.
            flash($msg);
        }
        redirect('/candidate?id=' . $id);
    }

    // list + stage filter
    if ($route === 'candidates') {
        ops_require(hiring_can_view(), 'Opening the hiring pipeline needs the Recruitment view tick (Who can do what).');
        $q = trim($_GET['q'] ?? ''); $stage = $_GET['stage'] ?? '';
        $where = '1=1'; $args = [];
        if ($stage !== '' && isset(lk_options_or('candidate_stage', CAND_STAGES)[$stage])) { $where .= ' AND c.stage=?'; $args[] = $stage; }
        if ($q) { $where .= " AND (c.first_name LIKE ? OR c.last_name LIKE ? OR c.cand_code LIKE ? OR c.proposed_site LIKE ? OR c.cv_keywords LIKE ? OR c.cv_text LIKE ?)"; array_push($args, "%$q%","%$q%","%$q%","%$q%","%$q%","%$q%"); }
        $rows = ops_all("SELECT c.*, bp.legal_name client_name, bp.display_name client_disp, t.label trade_label
            FROM candidates c LEFT JOIN business_partners bp ON bp.id=c.client_id
            LEFT JOIN lookup_values t ON t.id=c.trade_id WHERE $where ORDER BY c.id DESC", $args);
        //  Batch 2 — a candidate locked with an office this person does not cover
        //  shows ONLY the name and the badge; the row opens nothing.
        if (function_exists('rpool_lock_map') && $rows) {
            $lockMap = rpool_lock_map();
            foreach ($rows as &$lr) {
                $lk = cand_locked_for_me($lr, $lockMap);
                $lr['locked_out'] = $lk ? (cand_lock_label($lk) ?: ('Joined — ' . ($lk['office'] ?: 'another office'))) : '';
            } unset($lr);
        }
        $counts = [];
        foreach (ops_all("SELECT stage, COUNT(*) n FROM candidates GROUP BY stage") as $r) $counts[$r['stage']] = (int)$r['n'];
        view('ops/candidate_list', ['rows' => $rows, 'q' => $q, 'stage' => $stage, 'counts' => $counts]);
        return;
    }

    // new / edit
    if ($route === 'candidate-new' || $route === 'candidate-edit') {
        ops_require(hiring_can_edit(), 'This needs the Recruitment edit tick (Who can do what) — to add candidates.');
        $cand = null;
        if ($route === 'candidate-edit') {
            $cand = ops_one("SELECT * FROM candidates WHERE id=?", [(int)($_GET['id'] ?? 0)]);
            if (!$cand) { http_response_code(404); view('notfound'); return; }
        }
        $dupBlock = []; $prefill = null; $cvBanner = null;
        if ($method === 'POST' && ($_POST['action'] ?? '') === 'cv_prefill' && !$cand) {
            // RÉSUMÉ AUTO-EXTRACT — read the pasted text or uploaded file, prefill the
            // blank fields, and re-render the form for the recruiter to review & Save.
            // Never creates a candidate; only fills the form.
            $b = $_POST;
            // M3 — resolve what was picked to the canonical Department. The
            // free-text column keeps the canonical CODE so every existing reader
            // is unaffected; department_id carries the identity, which survives a
            // rename. Wording the master does not recognise is preserved as typed
            // rather than invented into something it is not.
            if (function_exists('dept_form_save')) { $dsv = dept_form_save($b); $b['department'] = $dsv['department']; $b['department_id'] = $dsv['department_id']; }
            $cvText = trim((string)($b['cv_text'] ?? ''));
            if (!empty($_FILES['cv_file']['tmp_name']) && (int)$_FILES['cv_file']['error'] === 0) {
                $bytes = @file_get_contents($_FILES['cv_file']['tmp_name']);
                if ($bytes !== false && function_exists('connect_cv_extract_text'))
                    $cvText = connect_cv_extract_text($bytes, (string)($_FILES['cv_file']['type'] ?? ''), (string)($_FILES['cv_file']['name'] ?? ''));
            }
            $auto = function_exists('recruit_cv_autofill') ? recruit_cv_autofill($cvText) : [];
            $prefill = $b;                                   // keep whatever the recruiter already typed…
            foreach ($auto as $k => $v) { if ($v !== '' && $v !== null && trim((string)($prefill[$k] ?? '')) === '') $prefill[$k] = $v; } // …fill only the blanks
            $prefill['cv_text'] = $cvText;
            $sum = function_exists('recruit_cv_autofill_summary') ? recruit_cv_autofill_summary($auto) : '';
            $cvBanner = $cvText === '' ? 'Paste some résumé text (or choose a file) first, then press “Extract”.'
                      : ($sum !== '' ? 'Filled from the résumé: ' . $sum . '. Check everything, add the requisition, and Save.'
                                     : 'Could not read much from that file — type the details in, or paste the résumé text instead.');
        } elseif ($method === 'POST') {
            $b = $_POST;
            //  PHASE 3 · M4 §13 — attaching a candidate to a requisition is
            //  recruitment execution whether it happens on creation or on a later
            //  edit. Only the creation branch was gated, so an existing candidate
            //  could be moved onto a blocked requisition by editing it.
            if (!empty($b['requisition_id']) && function_exists('rexec_block_reason')) {
                //  M6 (adversarial pass 4) — WHICH ACTION IS THIS SAVE PERFORMING?
                //  Moving somebody who already holds a seat onto a different
                //  requirement is a JOINING on the one they arrive at, not an
                //  advance. Asked as an advance, it took a seat that did not
                //  exist: measured, two people joined against one approved seat.
                $m6act = ($cand && function_exists('rexec_move_action'))
                    ? rexec_move_action($cand, (int) $b['requisition_id']) : 'ADVANCE';
                //  On a MOVE the candidate holds no seat on the destination, so
                //  they must not be excused from its count.
                $m6self = ($m6act === 'JOIN') ? 0 : ($cand ? (int) $cand['id'] : 0);
                //  GATE 3 — the acting candidate is named EXPLICITLY, because $m6self
                //  is 0 on a move and a review belongs to a person, not to a seat.
                //  Without this, reallocating a candidate was a way past an
                //  unresolved requirement review.
                $m6why = rexec_block_reason((int) $b['requisition_id'], $m6act, $m6self,
                                            $cand ? (int) $cand['id'] : 0);
                if ($m6why !== '') {
                    flash($m6why, 'error');
                    redirect($cand ? '/candidate?id=' . (int)$cand['id'] : '/candidates');
                }
            }
            $fields = ['first_name','middle_name','last_name','client_id','call_id','trade_id','skill_id',
                'designation','source','agency','proposed_site','sbu','experience_years','email','mobile',
                'cv_link','expected_rate','rate_type','cv_received_date','remarks','requisition_id','group_id',
                'department','department_id','drop_reason','drop_point'];   // Phase 7 — why/where lost; group_id = which deployment group (1c)
            //  PHASE 3 · M5 — who is chasing this person is accountability, not a
            //  form field. It leaves the blind list for the same reasons the
            //  requisition's two owners did, and travels the same one door.
            $m5cand = ['recruiter_id' => 'CAND_RECRUITER'];
            // §11 duplicate guard — on a NEW candidate, stop and show look-alikes
            // (same mobile / email / name) before creating a second record for the
            // same person. "Save anyway" (dup_ack) proceeds.
            //  BATCH 2 · point 8 (owner, 17 Nov 2026) — but the same person (same
            //  mobile or e-mail) LOCKED with another office is not a question: a
            //  second record is refused, naming the office, "Save anyway" or not.
            $lockDup = (!$cand && function_exists('cand_duplicate_lock_block')) ? cand_duplicate_lock_block($b) : '';
            if ($lockDup !== '') { flash($lockDup, 'error'); $prefill = $b; }
            if ($lockDup === '' && !$cand && empty($b['dup_ack']) && function_exists('cand_find_duplicates')) {
                $dupBlock = cand_find_duplicates($b);
                if ($dupBlock) $prefill = $b;
            }
            if ($lockDup !== '') {
                // nothing is written; the form is drawn again with what was typed
            } elseif (!$dupBlock && $cand) {
                //  M5 — ownership before the rest of the save, refused as a whole.
                //  M5 (adversarial audit) — THE DESTINATION, NOT THE ORIGIN.
                //
                //  This one save can change the recruiter AND move the candidate to a
                //  different requirement. Asking the ownership question about where the
                //  candidate IS, while the save is about to put it somewhere else,
                //  let a branch-A-only recruiter end up accountable for branch-B work.
                //  The question is now asked about the record the save is producing.
                $m5dest = array_key_exists('requisition_id', $b)
                    ? ['requisition_id' => ($b['requisition_id'] === '' ? 0 : (int) $b['requisition_id'])] : [];
                if (function_exists('rasg_assign')) {
                    foreach ($m5cand as $m5col => $m5subj) {
                        $m5r = rasg_apply_posted($m5subj, (int) $cand['id'], $b, $m5col, 'candidate-edit', $m5dest);
                        if ($m5r !== '') { flash($m5r, 'error'); redirect('/candidate?id=' . (int) $cand['id']); }
                    }
                }
                //  And the owner who is NOT being changed still has to cover where the
                //  candidate is going. Moving a person's work across a branch boundary
                //  is a change of accountability even when nobody edited the name.
                if (function_exists('rasg_move_blocks')) {
                    $m5mv = rasg_move_blocks('CAND_RECRUITER', (int) $cand['id'], $m5dest);
                    if ($m5mv !== '') { flash($m5mv, 'error'); redirect('/candidate?id=' . (int) $cand['id']); }
                }
                //  PHASE 4 — WHICH SOURCE IS THIS PERSON ARRIVING THROUGH?
                //  A capacity and accountability link, so it leaves the blind field
                //  list exactly as ownership did and travels its own door — asked
                //  about the requirement the save is PRODUCING, not the one the
                //  candidate is leaving.
                if (function_exists('rful_apply_posted')) {
                    $p4r = rful_apply_posted((int) $cand['id'], $b,
                        array_key_exists('requisition_id', $b)
                            ? (($b['requisition_id'] === '' || $b['requisition_id'] === null) ? 0 : (int) $b['requisition_id'])
                            : (int) ($cand['requisition_id'] ?? 0), 'candidate-edit');
                    if ($p4r !== '') { flash($p4r, 'error'); redirect('/candidate?id=' . (int) $cand['id']); }
                }
                $p4prior = (int) ($cand['allocation_id'] ?? 0);
                $m5auth = function_exists('rasg_authorised_now') ? rasg_authorised_now('candidates', (int) $cand['id']) : [];
                $set = implode(',', array_map(fn($f) => "$f=?", $fields));
                $vals = array_map(fn($f) => nzc_cand($f, $b[$f] ?? ''), $fields); $vals[] = $cand['id'];
                $pdo->prepare("UPDATE candidates SET $set WHERE id=?")->execute($vals);
                //  Batch 2 — another office TOOK ON a candidate who was not locked:
                //  written on the candidate's history, so the office they left can
                //  see who has them now.
                $toReq = (int) ($b['requisition_id'] ?? 0); $fromReq = (int) ($cand['requisition_id'] ?? 0);
                if ($toReq > 0 && $fromReq > 0 && $toReq !== $fromReq && function_exists('rpool_req') && function_exists('act_log')) {
                    $rf = rpool_req($fromReq); $rt = rpool_req($toReq);
                    if ($rf && $rt && (int) $rf['office_id'] !== (int) $rt['office_id'])
                        try { act_log('CANDIDATE', (int) $cand['id'], 'NOTE', 'Taken on by the ' . ($rt['office_name'] ?: 'other') . ' office: moved from '
                              . $rf['req_code'] . ' (' . ($rf['office_name'] ?: '—') . ') to ' . $rt['req_code'] . ' (' . ($rt['office_name'] ?: '—') . ')'); }
                        catch (Throwable $e) {}
                }
                //  M5 — defence in depth, exactly as on the requisition save.
                if (function_exists('rasg_enforce_table'))
                    foreach (rasg_enforce_table('candidates', (int) $cand['id'], $m5auth) as $m5rev) flash($m5rev, 'error');
                //  M6 — the compensating check for a move. The destination can fill
                //  between the question and the write, so this puts the person back
                //  where they came from if the seat was not there.
                if (function_exists('rexec_move_enforce_after_write')) {
                    $m6mv = rexec_move_enforce_after_write((int) $cand['id'], (int) ($cand['requisition_id'] ?? 0));
                    if ($m6mv !== '') flash($m6mv, 'error');
                }
                //  PHASE 4 — defence in depth. Whatever wrote the row, a link that
                //  now points at another requirement's allocation, at a closed one,
                //  or at a source with no seat left is removed. It never removes
                //  anybody from a seat: M6 owns that, and still does.
                if (function_exists('rful_enforce_candidate')) {
                    $p4rev = rful_enforce_candidate((int) $cand['id'], $p4prior ?? 0);
                    if ($p4rev !== '') flash($p4rev, 'error');
                }
                // M3 — a candidate can be moved to a different requisition, which
                // changes the standing of BOTH the one it left and the one it joined.
                if (function_exists('reqf_sync')) {
                    foreach (array_unique(array_filter([(int)($cand['requisition_id'] ?? 0), (int)($b['requisition_id'] ?? 0)])) as $rq)
                        reqf_sync($rq);
                }
                if (function_exists('custom_save')) custom_save('candidate', (int)$cand['id'], $b);
                flash('Candidate updated.');
                redirect('/candidate?id=' . $cand['id']);
            } elseif (!$dupBlock) {
                //  PHASE 3 · M4 §13 — the execution boundary, asked at the WRITE.
                //  A crafted POST reaches this line exactly as the form does, so
                //  hiding the button is not what stops it.
                if (!empty($b['requisition_id']) && function_exists('rexec_block_reason')) {
                    $m6why = rexec_block_reason((int) $b['requisition_id'], 'ADVANCE');
                    if ($m6why !== '') { flash($m6why); redirect('/requisition?id=' . (int) $b['requisition_id']); }
                }
                $cReq = ($b['requisition_id'] ?? '') !== '' ? ops_one("SELECT id, req_code FROM requisitions WHERE id=?", [(int)$b['requisition_id']]) : null;
                $code = ($cReq && function_exists('recruit_cand_code')) ? recruit_cand_code($cReq) : ops_next_code('candidates', 'cand_code', 'CV');
                $cols = array_merge(['cand_code'], $fields, ['stage','created_by','created_at']);
                $vals = array_merge([$code], array_map(fn($f) => nzc_cand($f, $b[$f] ?? ''), $fields),
                    ['RECEIVED', user_name(current_user()), date('c')]);
                $ph = implode(',', array_fill(0, count($cols), '?'));
                $pdo->prepare("INSERT INTO candidates (" . implode(',', $cols) . ") VALUES ($ph)")->execute($vals);
                $id = $pdo->lastInsertId();
                //  M5 — the candidate is created unowned, then the recruiter is set
                //  through the one door. Same controls as the edit path.
                if (function_exists('rasg_enforce_table'))
                    rasg_enforce_table('candidates', (int) $id, rasg_unowned('candidates'));
                //  PHASE 4 — the candidate is created with no source link (the INSERT
                //  column list does not carry one), then the link is set through the
                //  one door, so a crafted POST cannot smuggle one past the controls.
                $p4note = '';
                if (function_exists('rful_apply_posted')) {
                    $p4note = rful_apply_posted((int) $id, $b,
                        ($b['requisition_id'] ?? '') !== '' ? (int) $b['requisition_id'] : 0, 'candidate-new');
                    if ($p4note !== '') $p4note = ' ' . $p4note;
                    //  …and the same defence in depth the edit and stage paths have.
                    //  This ran BEFORE the link was set, where it could only ever be a
                    //  no-op — the INSERT column list carries no allocation_id, so
                    //  there was never anything for it to find. Afterwards it is the
                    //  second line the other two paths already had: whatever wrote to
                    //  the row, a link that should not exist is removed. Found while
                    //  classifying the attach compensator; the same rule applied where
                    //  somebody remembered to apply it.
                    if (function_exists('rful_enforce_candidate')) {
                        $p4rev = rful_enforce_candidate((int) $id, 0);
                        if ($p4rev !== '' && $p4note === '') $p4note = ' ' . $p4rev;
                    }
                }
                $m5note = '';
                if (function_exists('rasg_assign')) {
                    foreach ($m5cand as $m5col => $m5subj) {
                        if (!array_key_exists($m5col, $b)) continue;
                        $m5res = rasg_assign($m5subj, (int) $id, $b[$m5col],
                            ['expect' => null, 'source' => 'candidate-new']
                            + (array_key_exists('requisition_id', $b) ? ['requisition_id' => ($b['requisition_id'] === '' ? 0 : (int) $b['requisition_id'])] : []));
                        if (!$m5res['ok']) $m5note .= ' ' . rasg_refusal($m5subj, $m5res['code']);
                    }
                }
                if (function_exists('reqf_sync') && !empty($b['requisition_id'])) reqf_sync((int)$b['requisition_id']);
                if (function_exists('custom_save')) custom_save('candidate', (int)$id, $b);
                // If the résumé text was carried through the prefill, save it and its
                // search keywords too, so the CV is on file from the moment of intake.
                $cvText = trim((string)($b['cv_text'] ?? ''));
                if ($cvText !== '') {
                    $kw = function_exists('cv_extract_keywords') ? cv_extract_keywords($cvText) : '';
                    try { $pdo->prepare("UPDATE candidates SET cv_text=?, cv_keywords=?, cv_analyzed_at=? WHERE id=?")->execute([$cvText, $kw, date('c'), $id]); } catch (Throwable $e) {}
                }
                if (function_exists('rkpi_stage_log'))
                    rkpi_stage_log($id, '', 'RECEIVED', ['to_code' => 'RECEIVED', 'track' => 'LEGACY',
                        'kind' => 'MOVE', 'remark' => 'CV received', 'actor' => user_name(current_user())]);
                //  IF WE ALREADY KNOW THIS PERSON, SAY SO — do not ask.
                //
                //  The matcher has always scored the evidence; the screen simply
                //  ignored the score and asked for the same manual tick whether it
                //  had found an exact mobile number or a shared surname. An exact
                //  match on a mobile or an e-mail is linked here, at the moment
                //  the record is created, and the person is told why. Anything
                //  weaker, or anything AMBIGUOUS, is still a question for a human
                //  on the candidate screen. Nothing is merged and Unlink is always
                //  there, which is what makes this safe rather than presumptuous.
                $autoNote = '';
                if (function_exists('candpool_autolink')) {
                    [$alOk, $alWhy] = candpool_autolink((int) $id);
                    if ($alOk) $autoNote = ' Also recognised on the marketplace — '
                        . (function_exists('candpool_reason_words') ? candpool_reason_words($alWhy) : $alWhy)
                        . ', so the two records are linked as one person.';
                }
                flash("$code added to the hiring pipeline." . $m5note . ($p4note ?? '') . $autoNote,
                      ($m5note !== '' || ($p4note ?? '') !== '') ? 'error' : 'success');
                redirect('/candidate?id=' . $id);
            }
        }
        // client's deputation calls (to link the candidate to a specific requirement)
        $depCalls = ops_all("SELECT id, call_code, inspection_type FROM calls ORDER BY id DESC");
        $agencies = array_values(array_filter(array_column(ops_all("SELECT DISTINCT agency FROM subcons WHERE agency<>'' ORDER BY agency"), 'agency')));
        $preReq = $cand ? ($cand['requisition_id'] ?? null) : (($_GET['req'] ?? '') !== '' ? (int)$_GET['req'] : null);
        // Each requirement's locations, so a received CV can be tagged to one of
        // them once its requisition is chosen.
        $reqLocations = [];
        try {
            foreach (ops_all("SELECT id, locations FROM requisitions WHERE COALESCE(locations,'')<>''") as $rr)
                $reqLocations[(int)$rr['id']] = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string)$rr['locations']))));
        } catch (Throwable $e) { /* locations column not present on an older install */ }
        // 1c — each requirement's deployment groups, so a CV can be tagged to the
        // group (reporting person / site) it fills once the requisition is chosen.
        $reqGroups = [];
        if (function_exists('req_groups')) {
            foreach (requisitions_list(true) as $rr) {
                $gs = req_groups((int)$rr['id']);
                if ($gs) $reqGroups[(int)$rr['id']] = array_map(fn($g) => ['id' => (int)$g['id'],
                    'label' => ((int)$g['headcount'] ? ((int)$g['headcount'] . ' × ') : '') . ($g['report_display'] ?: 'group') . ($g['site'] ? ' @ ' . $g['site'] : '')], $gs);
            }
        }
        view('ops/candidate_form', ['cand' => $cand, 'clients' => clients_list(), 'depCalls' => $depCalls, 'agencies' => $agencies,
            'requisitions' => requisitions_list(true), 'preReq' => $preReq, 'reqLocations' => $reqLocations, 'reqGroups' => $reqGroups,
            'cfvals' => $cand ? custom_values_map('candidate', $cand['id']) : [],
            'dupes' => $dupBlock ?? [], 'prefill' => $prefill ?? null, 'cvBanner' => $cvBanner ?? null,
            'rccUsers' => function_exists('rcc_users') ? rcc_users() : [], 'rccDepts' => function_exists('rcc_departments') ? rcc_departments() : [],
            'rccDropReasons' => function_exists('rcc_drop_reasons') ? rcc_drop_reasons() : [], 'rccDropPoints' => function_exists('rcc_drop_points') ? rcc_drop_points() : [],
            'trades' => lk_type('trade') ? lk_root_values(lk_type('trade')['id']) : [], 'skillsByTrade' => skills_by_trade()]);
        return;
    }

    // detail
    // Phase 5 — approve / actualise this placement's commercials.
    if ($route === 'candidate-commercial') {
        ops_require(hiring_can_edit(), 'This needs the Recruitment edit tick (Who can do what) — to set assignment commercials.');
        if (function_exists('asg_migrate')) asg_migrate();
        $id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
        $cand = ops_one("SELECT * FROM candidates WHERE id=?", [$id]);
        if (!$cand) { http_response_code(404); view('notfound'); return; }
        if ($method === 'POST') {
            if (($_POST['mode'] ?? '') === 'actual') {
                $pdo->prepare("UPDATE candidates SET asg_act_rev=?, asg_act_cost=?, asg_status='ACTUAL', asg_note=? WHERE id=?")
                    ->execute([num($_POST['act_rev'] ?? 0), num($_POST['act_cost'] ?? 0),
                               substr(trim($_POST['note'] ?? ''), 0, 400), $id]);
                flash('Actual revenue and cost recorded for this placement.');
            } else {
                //  An approval with no numbers in it used to be accepted: the
                //  screen then showed a green "Approved — locked for this hire"
                //  over three zeros, stamped with the approver's name, and every
                //  later variance was measured against nothing. Refuse it, say
                //  why in one sentence, and hand back what was typed so nobody
                //  re-keys a form they already filled.
                $why = function_exists('assignment_commercial_refusal')
                     ? assignment_commercial_refusal($_POST) : '';
                if ($why !== '') {
                    $_SESSION['asg_form'] = ['id' => $id, 'post' => array_intersect_key($_POST,
                        array_flip(['bill_rate','bill_basis','cost_rate','months','onetime','ref']))];
                    flash($why, 'error');
                    redirect('/candidate?id=' . $id);
                }
                $pdo->prepare("UPDATE candidates SET asg_bill_rate=?, asg_bill_basis=?, asg_cost_rate=?, asg_months=?, asg_onetime=?, asg_ref=?, asg_note=?, asg_status='APPROVED', asg_approved_by=?, asg_approved_at=? WHERE id=?")
                    ->execute([num($_POST['bill_rate'] ?? 0), substr((string)($_POST['bill_basis'] ?? 'MONTHLY'), 0, 20),
                               num($_POST['cost_rate'] ?? 0), num($_POST['months'] ?? 0), num($_POST['onetime'] ?? 0),
                               substr(trim($_POST['ref'] ?? ''), 0, 60), substr(trim($_POST['note'] ?? ''), 0, 400),
                               user_name(current_user()), date('c'), $id]);
                unset($_SESSION['asg_form']);
                flash('Placement commercials approved.');
            }
        }
        redirect('/candidate?id=' . $id);
    }

    // Phase 6 — thread two application rows together as the same person.
    //
    // Batch 1 adds the anchor scope check and the refusal ordering only. This
    // route writes candidates.person_ref, a DIFFERENT mechanism from the identity
    // ledger; its own audit, reversal and duplicate gaps are R18/R21 and are
    // deliberately not addressed here.
    if ($route === 'candidate-link-person') {
        ops_require(hiring_can_edit(), 'This needs the Recruitment edit tick (Who can do what) — to link applications.');
        $id    = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
        $other = (int)($_POST['other_id'] ?? 0);
        //  SCOPE — both applications must be ones this person may open. A record
        //  id is not authorisation, here as anywhere else.
        if ($method === 'POST' && function_exists('connect_identity_scope_ok')
            && !(connect_identity_scope_ok('candidate', $id) && connect_identity_scope_ok('candidate', $other))) {
            flash('No such application for this record.', 'error');
            redirect('/candidate?id=' . $id);
        }
        if ($method === 'POST' && $id && $other && function_exists('person_link_rows')) {
            $why = person_link_rows([$id, $other]);
            flash($why !== '' ? $why : 'Applications linked — they are now recorded as the same person.', $why !== '' ? 'error' : 'success');
        }
        redirect('/candidate?id=' . $id);
    }

    // P11 — confirm a candidate and a marketplace professional are the same person
    // (additive, reversible; nothing merged). Coordinator-gated like the person link.
    if ($route === 'candidate-link-pro') {
        ops_require(hiring_can_edit(), 'This needs the Recruitment edit tick (Who can do what) — to confirm a marketplace match.');
        $id  = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
        $pro = (int)($_POST['pro_id'] ?? 0);
        //  Entitlement and scope are enforced by the ledger itself, so this route
        //  cannot be weaker than the marketplace console that writes the same rows.
        if ($method === 'POST' && $id && $pro && function_exists('connect_identity_candidate_link_create')) {
            [$ok, $msg] = connect_identity_candidate_link_create($id, $pro, 'manual');
            flash($msg, $ok ? 'success' : 'error');
        }
        redirect('/candidate?id=' . $id);
    }
    if ($route === 'candidate-unlink-pro') {
        ops_require(hiring_can_edit(), 'This needs the Recruitment edit tick (Who can do what) — to remove a marketplace match.');
        $id   = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
        $link = (int)($_POST['link_id'] ?? 0);
        //  R24 — the posted link id is a REQUEST, not a permission. The ledger is
        //  told which candidate this screen is acting for and refuses any link
        //  that is not that candidate's, with the same words it uses for a link
        //  that does not exist. Until Batch 1 this removed ANY link in the
        //  workspace, including professional↔inspector links.
        if ($method === 'POST' && $link && function_exists('connect_identity_unlink')) {
            [$ok, $msg] = connect_identity_unlink($link, '', ['candidate_id' => $id]);
            flash($msg, $ok ? 'success' : 'error');
        }
        redirect('/candidate?id=' . $id);
    }

    if ($route === 'candidate') {
        ops_require(hiring_can_view(), 'Opening a candidate needs the Recruitment view tick (Who can do what).');
        // Self-heal: make sure the recruitment tables this screen reads exist,
        // even if a boot migration was skipped on this database.
        if (function_exists('recruit_iv_migrate')) recruit_iv_migrate();     // interviews + candidate_docs
        if (function_exists('recruit_offer_migrate')) recruit_offer_migrate(); // offers + salary structure
        $cand = ops_one("SELECT c.*, bp.legal_name client_name, bp.display_name client_disp,
            t.label trade_label, s.label skill_label, ca.call_code
            FROM candidates c LEFT JOIN business_partners bp ON bp.id=c.client_id
            LEFT JOIN lookup_values t ON t.id=c.trade_id LEFT JOIN lookup_values s ON s.id=c.skill_id
            LEFT JOIN calls ca ON ca.id=c.call_id WHERE c.id=?", [(int)($_GET['id'] ?? 0)]);
        if (!$cand) { http_response_code(404); view('notfound'); return; }
        $events = ops_all("SELECT * FROM candidate_events WHERE candidate_id=? ORDER BY id DESC", [$cand['id']]);
        $dupes    = function_exists('cand_find_duplicates') ? cand_find_duplicates($cand, (int)$cand['id']) : [];
        $subDupes = function_exists('cand_submission_dupes') ? cand_submission_dupes($cand) : [];
        // Phase 4 intelligence: fit against the linked requirement + deployment readiness.
        $linkReq = !empty($cand['requisition_id']) ? ops_one("SELECT * FROM requisitions WHERE id=?", [(int)$cand['requisition_id']]) : null;
        $fit = ($linkReq && function_exists('recruit_fit_score')) ? recruit_fit_score($cand, $linkReq) : null;
        $readiness = function_exists('recruit_deploy_readiness') ? recruit_deploy_readiness($cand, $linkReq) : null;
        // Phase 5 — this placement's commercials (estimate→approved→actual) + billing readiness.
        $asgComm = $asgPacket = null;
        if ($linkReq && function_exists('assignment_commercials')) {
            if (function_exists('asg_migrate')) asg_migrate();
            $cand = ops_one("SELECT c.*, bp.legal_name client_name, bp.display_name client_disp,
                t.label trade_label, s.label skill_label, ca.call_code
                FROM candidates c LEFT JOIN business_partners bp ON bp.id=c.client_id
                LEFT JOIN lookup_values t ON t.id=c.trade_id LEFT JOIN lookup_values s ON s.id=c.skill_id
                LEFT JOIN calls ca ON ca.id=c.call_id WHERE c.id=?", [(int)$cand['id']]);
            $asgComm   = assignment_commercials($cand, $linkReq);
            $asgPacket = assignment_billing_packet($cand, $linkReq);
        }
        // Phase 6 — this person's other application rows (same person, kept distinct).
        $personApps = function_exists('person_applications') ? person_applications($cand) : [];
        // P11 — is this person also a marketplace professional? (read-only convergence)
        $proMatches = function_exists('candpool_pro_matches') ? candpool_pro_matches($cand) : [];
        // P11 — has a coordinator already confirmed this candidate IS one of those professionals?
        $proLink = function_exists('connect_identity_of_candidate') ? connect_identity_of_candidate((int)$cand['id']) : null;
        // Gap-8 — the unified person across every linked pool (resolve-view, no merge).
        $person = function_exists('connect_person_summary') ? connect_person_summary('candidate', (int)$cand['id']) : null;
        //  RB-3 Step 2 — is this person already on the team? The token is issued
        //  HERE, bound to this application, this user and this evidence, and is
        //  carried as the tick's own value: an unticked box sends nothing, so
        //  the default state is always NOT ACKNOWLEDGED.
        $wfMatches = (function_exists('workforce_matches') && empty($cand['inspector_id'])) ? workforce_matches($cand) : [];
        $wfStrong  = $wfMatches ? workforce_strong_matches($wfMatches) : [];
        $wfAckTok  = $wfStrong ? workforce_ack_issue((int)$cand['id'], $wfMatches, $cand) : '';
        //  B6 — the in-process badge every office sees, and, for an office that
        //  may only LOOK (another office's process, or a candidate back in the
        //  pool from another office), why it cannot act here.
        $poolBadge = function_exists('cand_process_badge') ? cand_process_badge($cand) : '';
        $poolBlock  = function_exists('cand_other_office_block') ? cand_other_office_block($cand) : '';
        $poolLocked = function_exists('cand_other_office_block') && cand_other_office_block($cand, ['process_only' => true]) !== '';
        $poolEnded  = function_exists('reqf_classify') && reqf_classify($cand) === 'LOST';
        view('ops/candidate_detail', ['cand' => $cand, 'events' => $events, 'dupes' => $dupes, 'subDupes' => $subDupes,
            'poolBadge' => $poolBadge, 'poolBlock' => $poolBlock, 'poolLocked' => $poolLocked, 'poolEnded' => $poolEnded,
            'wfMatches' => $wfMatches, 'wfStrong' => $wfStrong, 'wfAckTok' => $wfAckTok,
            'fit' => $fit, 'readiness' => $readiness, 'linkReq' => $linkReq, 'asgComm' => $asgComm, 'asgPacket' => $asgPacket,
            'personApps' => $personApps, 'proMatches' => $proMatches, 'proLink' => $proLink, 'person' => $person,
            'rccDropPoints' => function_exists('rcc_drop_points') ? rcc_drop_points() : [], 'rccDropReasons' => function_exists('rcc_drop_reasons') ? rcc_drop_reasons() : []]);
        return;
    }
}

// ---- Monthly voucher (P3: auto-fill skeleton) ------------------------------
function my_inspector_id() { $u = current_user(); return $u['inspector_id'] ?? null; }
// The branch that invoices a job — the CONTRACTING office, decided once when the
// contract was registered and carried down. Resolution order: the job's own
// contracting office, the call's contracting / managing office, the contract's
// registered branch, then (only as last resorts) the executing office or the
// raiser's home office — so a same-office call, which has no separate executing
// branch, still lands on a real branch and gets a numbering series. Returns an
// office id, or 0 if nothing at all can be resolved.
function invoice_office_for($job, $call) {
    $job = (array)$job; $call = (array)$call;
    $contractNo = (string)($job['contract_number'] ?? ($call['contract_number'] ?? ''));
    $contractBranch = 0;
    if ($contractNo !== '') {
        try { $contractBranch = (int)ops_val("SELECT branch_id FROM partner_contracts WHERE contract_number=? AND branch_id IS NOT NULL ORDER BY id DESC LIMIT 1", [$contractNo]); }
        catch (Throwable $e) { $contractBranch = 0; }
    }
    return (int)($job['contracting_office_id'] ?? 0)
        ?: (int)($call['contracting_office_id'] ?? 0)
        ?: (int)($call['ibo_office_id'] ?? 0)
        ?: $contractBranch
        ?: (int)($job['executing_office_id'] ?? 0)
        ?: (int)($call['executing_office_id'] ?? 0)
        ?: (int)(current_user()['home_office_id'] ?? 0);
}
// Does this job have an issued (finalised) report? Used to decide it is "ready to
// close" — a job can carry several reports, so closing is its own step.
function job_has_issued_report($jobId) {
    try { return (int)ops_val("SELECT COUNT(*) FROM report_docs WHERE job_id=? AND COALESCE(deleted,0)=0 AND COALESCE(finalized,0)=1", [(int)$jobId]) > 0; }
    catch (Throwable $e) { return false; }
}
// Friendly, actionable message when an Inspector login has no inspector profile linked.
function inspector_link_msg() {
    return 'Your login is on the ' . Tl('engineer') . ' role but is not linked to a ' . Tl('engineer')
         . ' record yet, so "My ' . Tlp('job') . '" and "My ' . Tlp('voucher') . '" — the personal screens for field '
         . Tlp('engineer') . ' — cannot open. An administrator fixes this in two steps: '
         . '(1) if the ' . Tl('engineer') . ' record does not exist yet, add it under Masters → ' . THP('engineer') . '; '
         . '(2) open Users → your name → set "Linked ' . Tl('engineer') . '" to that record → Save. '
         . 'If this login is actually an owner / office user rather than a field ' . Tl('engineer') . ', change its Role away from '
         . Tl('engineer') . ' instead — then use the full ' . THP('job') . ' and ' . THP('voucher') . ' registers under Operations.';
}
function voucher_owner_is_me($v) { return my_inspector_id() && (int)$v['inspector_id'] === (int)my_inspector_id(); }
// ---- Who may do what with a voucher (docs/02 Vouchers row, footnote 3) -------
//  Branch batch R5 / DEF-OPS-031, 003, 033, 034 (16 Nov 2026). Before, every
//  voucher screen asked is_coordinator_level(): an inspector could not open
//  their own voucher (the module gate refused it), Finance could not read the
//  vouchers it pays, and the Business Director — View on the matrix — was
//  offered Approve and Reopen on every voucher in the company.
//
//  Batch 2 (owner, 17 Nov 2026 — plan 29 section A, Q3): "Every individual can
//  create, edit, submit their own vouchers … Assistant Manager can approve
//  vouchers of their own reportee. They cannot see anyone else." So no role
//  sees a branch's register because of its role or its Vouchers module any
//  more. Each person sees ONLY:
//   (a) their OWN vouchers — opens, edits while DRAFT and submits them (anyone
//       whose login is linked to a team-member record);
//   (b) the vouchers they must approve NOW (they, or a delegate, at the
//       current level of the chain);
//   (c) the vouchers they have approved or sent back in the chain.
//  Exceptions: the Master Admin and an Admin see, and may edit and submit,
//  every voucher (and open a month's voucher FOR someone); Finance sees the
//  vouchers that reach or passed a Finance level, in the offices it covers.
//  APPROVING is the chain alone (lib/voucher_approval.php), never a role.
function voucher_in_scope($v) {
    if (is_master()) return true;
    return !function_exists('scope_allows') || scope_allows(voucher_office_id($v) ?: null, voucher_sbu($v) ?: null);
}
// The Master Admin and an Admin (or a custom role built on Admin).
function voucher_sees_all() { return is_master() || user_role() === 'ADMIN'; }
// Finance, for a voucher at or past a Finance level, in an office it covers.
function voucher_finance_sees($v) {
    return user_role() === 'FINANCE' && voucher_in_scope($v)
        && function_exists('vappr_finance_reached') && vappr_finance_reached($v);
}
function can_view_voucher($v) {
    return voucher_owner_is_me($v) || voucher_sees_all() || voucher_finance_sees($v)
        || (function_exists('vappr_is_participant') && vappr_is_participant($v))
        // Expenses Phase 1 — a claim locked by a deadline, whose claimant asked
        // their N+1 to reopen it, is waiting for that N+1 to act on it now.
        || (function_exists('exp_reopen_waits_for_me') && exp_reopen_waits_for_me($v));
}
// "Pending" on the Operations home voucher tile (owner, 17 Nov 2026 — plan 29 A
// and Q3: strictly own + chain). Master Admin / Admin: every draft or waiting
// voucher. Everybody else: their own drafts and waiting vouchers, plus the ones
// waiting for them to approve now. Never a branch- or company-wide count.
function voucher_pending_count_for_me() {
    try {
        if (voucher_sees_all())
            return (int) ops_val("SELECT COUNT(*) FROM vouchers WHERE status IN ('DRAFT','SUBMITTED')");
        $n = 0;
        if (my_inspector_id())
            $n += (int) ops_val("SELECT COUNT(*) FROM vouchers WHERE inspector_id=? AND status IN ('DRAFT','SUBMITTED')", [(int) my_inspector_id()]);
        if (function_exists('voucher_waiting_on_me'))
            foreach (voucher_waiting_on_me() as $v) if (!voucher_owner_is_me($v)) $n++;
        return $n;
    } catch (Throwable $e) { return null; }
}
// Expenses Phase 1 — V2 (owner, 17 Nov 2026): "nobody edits someone else's
// voucher". Only the claimant submits their own draft, and only before the
// claim deadline (or within a reopen by their N+1). Administrators approve or
// send back; they no longer submit somebody else's draft.
function can_submit_voucher($v) {
    if (($v['status'] ?? '') !== 'DRAFT' || !voucher_owner_is_me($v)) return false;
    return !function_exists('exp_claim_lock') || exp_claim_lock($v) === '';
}
// C3 (owner, 16 Nov 2026) — Finance approves last and makes the payment, so
// Finance marks an APPROVED voucher Paid; the Master Admin and an Admin may too.
// Never the claimant, and only in the offices the person covers.
function can_mark_voucher_paid($v) {
    if (($v['status'] ?? '') !== 'APPROVED' || voucher_owner_is_me($v)) return false;
    $role = user_role();
    return (is_master() || in_array($role, ['ADMIN', 'FINANCE'], true)) && voucher_in_scope($v);
}
// Reopen (owner, 17 Nov 2026 — plan 29 points 2–3):
//   * APPROVED (not yet paid) → back to DRAFT: Finance in the offices it covers,
//     the Master Admin or an Admin;
//   * PAID → back to DRAFT: the Master Admin or an Admin only (settled money);
//   * SUBMITTED → back to DRAFT: the Master Admin or an Admin; everybody in
//     the chain uses Send back, with a reason, while it waits for them;
//   * nobody else — the Business Director and the Business Unit Head never
//     reopen — and never the claimant themself.
function can_reopen_voucher($v) {
    $st = (string)($v['status'] ?? '');
    if (!in_array($st, ['SUBMITTED', 'APPROVED', 'PAID'], true) || voucher_owner_is_me($v)) return false;
    if (voucher_sees_all()) return true;
    if ($st === 'APPROVED') return user_role() === 'FINANCE' && voucher_in_scope($v);
    return false;
}
// The module gate lets a voucher route through for somebody without the
// Vouchers module, so the handler's own checks above can decide: the claimant
// and the chain's approvers hold no module right. Every voucher handler asks
// can_view_voucher() / can_edit_voucher() on the record itself.
function voucher_route_owner_safe($route) {
    return in_array((string)$route, ['vouchers','voucher','voucher-generate','voucher-entry','voucher-save','voucher-header',
        'voucher-status','voucher-print','voucher-file','voucher-csv','voucher-quick-add','voucher-line-receipt',
        'voucher-day','voucher-line'], true);   // Expenses Phase 1 — the day close and a claimant's own line
}
// A voucher is the timesheet the whole cost run is built on. Once the month has
// been calculated and closed, changing a day behind it would make the stored
// allocation describe a month that no longer exists — the figures would still
// add up, and they would still be wrong. So a closed month closes its vouchers
// with it. Reopen the month if a day genuinely has to be corrected.
function voucher_month_frozen($v) {
    if (!function_exists('cost_month_frozen')) return false;
    $m = (string)($v['month'] ?? '');
    if (!preg_match('/^(\d{4})-(\d{2})$/', $m, $mm)) return false;
    $office = (int)($v['office_id'] ?? 0);
    if (!$office) $office = (int)ops_val("SELECT home_office_id FROM inspectors WHERE id=?", [(int)($v['inspector_id'] ?? 0)]);
    return $office ? cost_month_frozen((int)$mm[1], (int)$mm[2], $office) : false;
}
function voucher_lock_reason($v) {
    if (!voucher_month_frozen($v)) return '';
    return ucfirst(Tl('voucher')) . ' for ' . date('F Y', strtotime(($v['month'] ?? '') . '-01'))
         . ' cannot be changed: that month has been calculated and closed on the month-end cost run, '
         . 'and the costs already allocated were worked out from these days. '
         . 'Reopen the month first if a day really has to be corrected.';
}
// V2 (owner, 17 Nov 2026): only the claimant changes their own DRAFT — the
// Master Admin and an Admin view every voucher, approve and send back, but no
// longer edit somebody else's lines. The month freeze and the claim deadline
// (Expenses Phase 1, E4) also lock it.
function can_edit_voucher($v) {
    if (voucher_month_frozen($v)) return false;
    if (($v['status'] ?? '') !== 'DRAFT' || !voucher_owner_is_me($v)) return false;
    return !function_exists('exp_claim_lock') || exp_claim_lock($v) === '';
}

// Build the month's day rows from the inspector's jobs (idempotent — skips days
// already pulled for the same job). Returns how many rows were added.
function voucher_generate($v) {
    $pdo = db();
    [$y, $m] = array_map('intval', explode('-', $v['month']));
    $from = sprintf('%04d-%02d-01', $y, $m);
    $to = date('Y-m-t', strtotime($from));
    $insId = (int)$v['inspector_id'];

    // Job details for every job this inspector holds.
    $det = [];
    foreach (ops_all("SELECT j.id, j.boss_id, j.sbu, j.scheduled_date, j.inspection_dates, j.inspection_start_date,
            c.client_id, c.vendor_id, bn.boss_number,
            vn.display_name vdisp, vn.legal_name vleg, cl.display_name cdisp, cl.legal_name cleg
            FROM jobs j LEFT JOIN calls c ON c.id=j.call_id LEFT JOIN boss_numbers bn ON bn.id=j.boss_id
            LEFT JOIN business_partners vn ON vn.id=c.vendor_id LEFT JOIN business_partners cl ON cl.id=c.client_id
            WHERE j.inspector_id=?", [$insId]) as $j) $det[(int)$j['id']] = $j;

    // Build the (date, job) list the SAME way the My-Jobs schedule does — the actual
    // BOOKED visit dates — not each job's whole start→end span. Expanding the span
    // made a continuous deputation (e.g. a monthly posting) flood every single day of
    // the voucher, disagreeing with the schedule; using the booked dates keeps the
    // voucher and the calendar in step.
    $pairs = []; $covered = [];
    // 1) explicit per-inspector visit rows (multi-day jobs, reshuffled days)
    foreach (ops_all("SELECT visit_date, job_id FROM job_visits WHERE inspector_id=? AND substr(visit_date,1,10) BETWEEN ? AND ?", [$insId, $from, $to]) as $r) {
        $d = substr((string)$r['visit_date'], 0, 10); $jid = (int)$r['job_id'];
        if ($d === '' || !isset($det[$jid])) continue;
        $pairs[] = [$d, $jid]; $covered[$jid] = true;
    }
    // 2) jobs with no visit rows → their booked inspection_dates, else the scheduled
    //    day, else a single start day (never the whole range).
    foreach ($det as $jid => $j) {
        if (isset($covered[$jid])) continue;
        $dates = array_filter(array_map('trim', explode(',', (string)($j['inspection_dates'] ?? ''))));
        if (!$dates && trim((string)($j['scheduled_date'] ?? '')) !== '') $dates = [substr((string)$j['scheduled_date'], 0, 10)];
        if (!$dates && trim((string)($j['inspection_start_date'] ?? '')) !== '') $dates = [substr((string)$j['inspection_start_date'], 0, 10)];
        foreach ($dates as $d) { $d = substr($d, 0, 10); if ($d < $from || $d > $to) continue; $pairs[] = [$d, $jid]; }
    }

    $ins = $pdo->prepare("INSERT INTO voucher_entries (voucher_id,entry_date,day_type,job_id,boss_id,client_id,vendor_id,file_no,line_no,sbu,site_label,hours,is_auto)
        VALUES (?,?, 'WORK', ?,?,?,?,?,'',?,?, ?, 1)");
    $added = 0;
    foreach ($pairs as [$date, $jid]) {
        $j = $det[$jid];
        // A day already marked non-working (leave / in office) can't also be a site day.
        if ((int)ops_val("SELECT COUNT(*) FROM voucher_entries WHERE voucher_id=? AND entry_date=? AND day_type<>'WORK'", [$v['id'], $date])) continue;
        // Idempotent per JOB, not per date: several jobs on one day → a line for each
        // (its own file number, client/vendor and expenses).
        if ((int)ops_val("SELECT COUNT(*) FROM voucher_entries WHERE voucher_id=? AND entry_date=? AND job_id=?", [$v['id'], $date, $jid])) continue;
        // The day's 8 hours are counted ONCE — the first work line on the date carries
        // them; further jobs the same day carry 0 so attendance is not doubled.
        $dayHasWork = (int)ops_val("SELECT COUNT(*) FROM voucher_entries WHERE voucher_id=? AND entry_date=? AND day_type='WORK'", [$v['id'], $date]);
        $hours = $dayHasWork ? 0 : 8;
        $site = $j['vdisp'] ?: ($j['vleg'] ?: ($j['cdisp'] ?: ($j['cleg'] ?: '')));
        $ins->execute([$v['id'], $date, $jid, $j['boss_id'], $j['client_id'], $j['vendor_id'], $j['boss_number'] ?: '', $j['sbu'], $site, $hours]);
        $added++;
    }
    return $added;
}

// Travel modes / expense heads this inspector may use (entitlement-limited; if
// the Super Admin hasn't configured any, default to all active — usable out of the box).
//  Expenses Phase 1 — read through exp_entitlement(): the person's own row for
//  the date, else their band's, else (no band) today's rule — every active
//  type until the person has ticked some, then only those.
function voucher_modes_for($insId, $date = null) {
    if (function_exists('exp_allowed_modes')) return array_map(fn($m) => array_diff_key($m, ['_rate' => 1, '_src' => 1]), exp_allowed_modes($insId, $date));
    return ops_all("SELECT * FROM travel_modes WHERE active=1 ORDER BY id");
}
function voucher_heads_for($insId, $date = null) {
    $restrictive = function_exists('exp_person_restrictive') && !exp_person_band($insId) && exp_person_restrictive($insId, 'HEAD', $date ?: date('Y-m-d'));
    if (function_exists('exp_allowed_heads')) {
        $rows = array_map(fn($h) => array_diff_key($h, ['_rate' => 1, '_limit' => 1, '_src' => 1]), exp_allowed_heads($insId, $date));
    } else $rows = ops_all("SELECT * FROM expense_heads WHERE active=1 ORDER BY sort_order, id");
    if ($restrictive) {
        // Even under a narrow entitlement, every inspector needs somewhere to record
        // a genuine one-off — an incidental / miscellaneous expense the entitlement
        // list did not foresee. Always offer the catch-all "Others (specify)" head so
        // there is never "no option to add" an expense.
        $codes = array_map(fn($h) => strtoupper((string)$h['code']), $rows);
        if (!in_array('OTHER', $codes, true)) {
            $other = ops_one("SELECT * FROM expense_heads WHERE code='OTHER' AND active=1");
            if ($other) $rows[] = $other;
        }
    }
    return array_values(array_filter($rows, fn($h) => $h['code'] !== 'KMTRAVEL')); // travel is computed from mode × km
}
function voucher_mode_rates($insId, $date = null) {
    $out = [];
    foreach (voucher_modes_for($insId, $date) as $m) if ($m['basis'] === 'PER_KM') $out[$m['code']] = inspector_mode_rate($insId, $m['code'], $date);
    return $out;
}
function vendor_km_lookup($insId, $vendorId) {
    if (!$insId || !$vendorId) return null;
    return ops_one("SELECT mode_code, km FROM vendor_km_memory WHERE inspector_id=? AND vendor_id=?", [$insId, $vendorId]);
}
function vendor_km_remember($insId, $vendorId, $mode, $km) {
    if (!$insId || !$vendorId || $km <= 0) return;
    $pdo = db();
    $ex = ops_val("SELECT id FROM vendor_km_memory WHERE inspector_id=? AND vendor_id=?", [$insId, $vendorId]);
    // Expenses Phase 1 — an APPROVED usual distance is changed only by the next
    // approved claim (exp_on_approved), never by a draft being typed.
    if ($ex && (int)ops_val("SELECT COALESCE(approved,0) FROM vendor_km_memory WHERE id=?", [$ex]) === 1) return;
    if ($ex) $pdo->prepare("UPDATE vendor_km_memory SET mode_code=?, km=? WHERE id=?")->execute([$mode, $km, $ex]);
    else $pdo->prepare("INSERT INTO vendor_km_memory (inspector_id,vendor_id,mode_code,km) VALUES (?,?,?,?)")->execute([$insId, $vendorId, $mode, $km]);
}
// Roll the voucher's entries into the summary "particulars": travel + per head.
function voucher_summary($voucherId) {
    $travel = 0; $heads = [];
    foreach (ops_all("SELECT travel_amount, amounts FROM voucher_entries WHERE voucher_id=?", [$voucherId]) as $r) {
        $travel += (float)$r['travel_amount'];
        foreach (expense_extra_decode($r['amounts'] ?? '') as $c => $a) $heads[$c] = ($heads[$c] ?? 0) + (float)$a;
    }
    return ['travel' => $travel, 'heads' => $heads, 'grand' => $travel + array_sum($heads)];
}
function expense_head_label_map() {
    $out = ['KMTRAVEL' => 'Travel charges (KM × rate)'];
    foreach (ops_all("SELECT code, label FROM expense_heads") as $h) $out[$h['code']] = $h['label'];
    return $out;
}

// The vouchers register, per section A (owner, 17 Nov 2026): the Master Admin
// and an Admin see every voucher; anybody else sees their own, those waiting
// for them now and those they signed or sent back; Finance also sees those at
// or past a Finance level in the offices it covers. Never a branch's register
// because of a role or the Vouchers module. Newest month first.
function voucher_register_rows() {
    if (function_exists('vappr_migrate')) vappr_migrate();
    $sel = "SELECT v.*, i.name inspector_name, i.sbu FROM vouchers v LEFT JOIN inspectors i ON i.id=v.inspector_id";
    $byId = [];
    if (voucher_sees_all()) {
        foreach (ops_all($sel) ?: [] as $r) $byId[(int)$r['id']] = $r;
    } else {
        if (my_inspector_id())
            foreach (ops_all("$sel WHERE v.inspector_id=?", [(int)my_inspector_id()]) ?: [] as $r) $byId[(int)$r['id']] = $r;
        if (user_role() === 'FINANCE') {
            [$sw, $sa] = function_exists('scope_clause') ? scope_clause('COALESCE(v.office_id, i.home_office_id)', 'i.sbu') : ['1=1', []];
            foreach (ops_all("$sel WHERE $sw", $sa) ?: [] as $r)
                if (!isset($byId[(int)$r['id']]) && voucher_finance_sees($r)) $byId[(int)$r['id']] = $r;
        }
        $extra = [];
        $me = (int)(current_user()['id'] ?? 0);
        if ($me && function_exists('vappr_migrate')) {
            try { $extra = array_map('intval', array_column(ops_all("SELECT DISTINCT voucher_id FROM voucher_approval_log
                    WHERE (user_id=? OR on_behalf_user_id=?) AND action IN ('APPROVED','ALREADY_SIGNED','SENT_BACK')", [$me, $me]) ?: [], 'voucher_id')); }
            catch (Throwable $e) { $extra = []; }
            foreach (voucher_waiting_on_me() as $w) $extra[] = (int)$w['id'];
            // Expenses Phase 1 — a claim whose claimant asked their N+1 to reopen it
            // after a deadline waits for that N+1 (can_view_voucher decides).
            try { foreach (ops_all("SELECT id FROM vouchers WHERE status='DRAFT' AND COALESCE(reopen_asked_at,'')<>''") ?: [] as $rr) $extra[] = (int)$rr['id']; }
            catch (Throwable $e) {}
        }
        foreach (array_unique($extra) as $xid) {
            if (isset($byId[$xid])) continue;
            $r = ops_one("$sel WHERE v.id=?", [$xid]);
            if ($r && can_view_voucher($r)) $byId[$xid] = $r;
        }
    }
    $rows = array_values($byId);
    usort($rows, fn($a, $b) => [$b['month'], (string)$a['inspector_name']] <=> [$a['month'], (string)$b['inspector_name']]);
    return $rows;
}

function ops_vouchers($route, $method) {
    $pdo = db();

    if ($route === 'vouchers') {
        //  Owner, 7 Dec 2026: every designation raises its own vouchers — a login with no team record gets one now.
        if (!my_inspector_id() && current_user() && !voucher_ensure_own_team_record()) {
            $why = function_exists('team_member_last_refusal') ? (string) team_member_last_refusal() : '';
            if (is_field_inspector()) { flash(inspector_link_msg(), 'error'); redirect('/'); }
            if ($why !== '') flash($why . ' Until an administrator links your login to your team record, you cannot raise a ' . Tl('voucher') . '.', 'warning');
        }
        $rows = voucher_register_rows();
        $myIns = (int)my_inspector_id();
        $others = array_filter($rows, fn($r) => (int)$r['inspector_id'] !== $myIns);
        ops_require($rows || $myIns || can('mod.vouchers.view') || voucher_sees_all() || user_role() === 'FINANCE', 'You cannot view vouchers.');
        $waitIds = function_exists('voucher_waiting_on_me') ? array_map(fn($w) => (int)$w['id'], voucher_waiting_on_me()) : [];
        // An inspector who signs nobody's voucher keeps the short "My vouchers" page.
        $mine = is_field_inspector() && !$others;
        // V2 (owner, 17 Nov 2026): nobody opens a claim FOR someone else any more —
        // every individual raises their own; administrators view, approve, send back.
        // Expenses Phase 1 — a deadline reopen waiting for this N+1 is "your turn" too.
        foreach ($rows as $r) if (function_exists('exp_reopen_waits_for_me') && exp_reopen_waits_for_me($r)) $waitIds[] = (int)$r['id'];
        $nonJob = $myIns && function_exists('exp_allowed_heads') ? exp_allowed_heads($myIns, date('Y-m-d'), ['BILL', 'NOBILL'], 'NONJOB') : [];
        view('ops/voucher_list', ['rows' => $rows, 'mine' => $mine, 'waitIds' => array_values(array_unique($waitIds)), 'canCreate' => false,
            'canOwn' => $myIns > 0, 'seesAll' => voucher_sees_all(), 'isFinance' => user_role() === 'FINANCE',
            'inspectors' => [], 'nonJob' => $nonJob, 'myIns' => $myIns]);
        return;
    }

    if ($route === 'voucher') {
        $id = (int)($_GET['id'] ?? 0);
        if (!$id) { // find-or-create for inspector + month
            // Your own month always (anyone linked to a team-member record);
            // somebody else's only for the Master Admin or an Admin (batch 2,
            // owner 17 Nov 2026: every individual raises their own).
            // V2 (owner, 17 Nov 2026): your OWN claim only — nobody, the Master
            // Admin included, opens one FOR someone else any more.
            $insId = (int)my_inspector_id() ?: (int) voucher_ensure_own_team_record();
            if (!$insId) { flash(inspector_link_msg(), 'error'); redirect('/vouchers'); }
            if ((int)($_GET['ins'] ?? 0) && (int)$_GET['ins'] !== $insId) { flash('You can open only your own claim. Every person raises their own.', 'error'); redirect('/vouchers'); }
            // Expenses Phase 1 — the claim holding a DATE (its period: weekly,
            // fortnightly or monthly). ?month=YYYY-MM opens that month's claim
            // (today's, in the current month).
            $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['date'] ?? '')) ? $_GET['date'] : '';
            if ($date === '') {
                $month = preg_match('/^\d{4}-\d{2}$/', $_GET['month'] ?? '') ? $_GET['month'] : date('Y-m');
                $date = $month === date('Y-m') ? date('Y-m-d') : $month . '-01';
            }
            $v = exp_claim_for($insId, $date, true);
            $id = (int)$v['id'];
            // Module 30 — carry a job through so "log my expense for this job" lands on the
            // right month's voucher with the job pre-selected in the quick-add form.
            redirect('/voucher?id=' . $id . (isset($_GET['addjob']) ? '&addjob=' . (int)$_GET['addjob'] : ''));
        }
        if (function_exists('ensure_column')) {
            ensure_column('vouchers', 'submitted_by', "VARCHAR(20) DEFAULT ''");
            // Module 30 — a receipt photo per expense line (additive; old rows just have none).
            ensure_column('voucher_entries', 'receipt_data', 'LONGTEXT');
            ensure_column('voucher_entries', 'receipt_mime', "VARCHAR(80) DEFAULT ''");
            ensure_column('voucher_entries', 'receipt_name', "VARCHAR(200) DEFAULT ''");
        }
        $v = ops_one("SELECT v.*, i.name inspector_name, i.emp_code, i.sbu FROM vouchers v LEFT JOIN inspectors i ON i.id=v.inspector_id WHERE v.id=?", [$id]);
        if (!$v) { http_response_code(404); view('notfound'); return; }
        ops_require(can_view_voucher($v), 'You cannot view this voucher.');
        // Expenses Phase 1 — the claimant's own draft picks up the fixed-per-month types.
        if (voucher_owner_is_me($v) && can_edit_voucher($v)) { exp_claim_refresh($v); $v = ops_one("SELECT v.*, i.name inspector_name, i.emp_code, i.sbu FROM vouchers v LEFT JOIN inspectors i ON i.id=v.inspector_id WHERE v.id=?", [$id]); }
        $entries = ops_all("SELECT * FROM voucher_entries WHERE voucher_id=? ORDER BY entry_date, id", [$id]);
        // Branch batch R5 — the chain decides who approves (lib/voucher_approval.php);
        // the buttons ask exactly the questions the server asks.
        $progress = vappr_progress($v);
        $act = vappr_can_act($v, $progress);
        $canApproveThis = $act['ok'];
        // Module 30 — the inspector's recent jobs, for the quick-add "against a job" picker.
        $qaJobs = ops_all("SELECT j.id, j.job_code, bp.display_name client_name, bp.legal_name legal
                           FROM jobs j LEFT JOIN calls c ON c.id=j.call_id LEFT JOIN business_partners bp ON bp.id=c.client_id
                           WHERE j.inspector_id=? ORDER BY j.id DESC LIMIT 40", [(int)$v['inspector_id']]);
        [$vps, $vpe] = voucher_period($v);
        // Days of this period the claimant closed on their own jobs but has not yet
        // confirmed (a coordinator closed the job, say) — offered on the claim.
        $openDays = [];
        if (can_edit_voucher($v)) {
            $mine = (int)$v['inspector_id'];
            $seen = []; foreach ($entries as $e) if ((int)$e['job_id']) $seen[$e['entry_date'] . '|' . (int)$e['job_id']] = 1;
            foreach (ops_all("SELECT DISTINCT j.id FROM jobs j LEFT JOIN job_visits jv ON jv.job_id=j.id WHERE j.inspector_id=? OR jv.inspector_id=?", [$mine, $mine]) ?: [] as $jr) {
                $jj = exp_job((int)$jr['id']); if (!$jj) continue;
                foreach (exp_job_days($mine, $jj) as $d)
                    if ($d >= $vps && $d <= $vpe && $d <= date('Y-m-d') && !isset($seen[$d . '|' . (int)$jj['id']]) && exp_day_problem($mine, $jj, $d) === '')
                        $openDays[] = ['date' => $d, 'job' => $jj];
            }
        }
        $nonJob = can_edit_voucher($v) ? exp_allowed_heads((int)$v['inspector_id'], $vps, ['BILL', 'NOBILL'], 'NONJOB') : [];
        $legacyMonth = exp_is_legacy($v);
        //  Owner, 7 Dec 2026 — the claimant's marketing site visits in this claim's dates, so travel is claimed against them.
        $svUser = (int) ops_val("SELECT id FROM users WHERE inspector_id=? ORDER BY COALESCE(is_active,1) DESC, id LIMIT 1", [(int) $v['inspector_id']]);
        $siteVisits = ($svUser && function_exists('sv_visits_between')) ? sv_visits_between($svUser, $vps, $vpe) : [];
        view('ops/voucher_detail', ['v' => $v, 'entries' => $entries, 'canEdit' => can_edit_voucher($v), 'siteVisits' => $siteVisits,
            'period' => [$vps, $vpe], 'legacyMonth' => $legacyMonth, 'openDays' => $openDays, 'nonJob' => $nonJob,
            'warnings' => exp_warnings($v), 'groups' => exp_claim_groups($entries),
            'submitProblems' => $v['status'] === 'DRAFT' ? exp_submit_problems($v) : [],
            'claimLock' => $v['status'] === 'DRAFT' ? exp_claim_lock($v) : '', 'canAskReopen' => exp_can_ask_reopen($v),
            'canDeadlineReopen' => exp_can_deadline_reopen($v), 'n1' => vappr_user(exp_n1_uid($v)),
            'isOwner' => voucher_owner_is_me($v), 'rules' => exp_rules(),
            'leaveOpts' => lk_options_or('leave_type', LEAVE_TYPES), 'dayOpts' => lk_options_or('day_code', DAY_CODES),
            'heads' => voucher_heads_for($v['inspector_id']), 'modes' => voucher_modes_for($v['inspector_id']),
            'rates' => voucher_mode_rates($v['inspector_id']), 'sum' => voucher_summary($v['id']),
            'headLabels' => expense_head_label_map(), 'canApproveThis' => $canApproveThis, 'act' => $act,
            'progress' => $progress, 'history' => vappr_history($v['id']),
            'canSubmit' => can_submit_voucher($v), 'canPaid' => can_mark_voucher_paid($v), 'canReopen' => can_reopen_voucher($v),
            'qaJobs' => $qaJobs, 'addJob' => (int)($_GET['addjob'] ?? 0),
            'natureOpts' => ['REVENUE'=>'Revenue','NONREV'=>'Non-Revenue','SUPPORT'=>'Support function','MD'=>'MD']]);
        return;
    }

    if ($route === 'voucher-header' && $method === 'POST') {
        $v = ops_one("SELECT * FROM vouchers WHERE id=?", [(int)($_GET['id'] ?? 0)]);
        if (!$v) { http_response_code(404); view('notfound'); return; }
        ops_require(can_edit_voucher($v), voucher_lock_reason($v) ?: 'This voucher can no longer be edited.');
        // E6 (owner, 17 Nov 2026): the advance is entered by Finance when it marks
        // the claim paid — the claimant no longer types it, and the value already
        // on the voucher is kept as it is.
        $pdo->prepare("UPDATE vouchers SET nature=?, office_incurred=? WHERE id=?")
            ->execute([$_POST['nature'] ?? '', (float)($_POST['office_incurred'] ?? 0), $v['id']]);
        if (!empty($_FILES['support']['tmp_name']) && (int)$_FILES['support']['error'] === 0) {
            if ((int)$_FILES['support']['size'] <= 6 * 1024 * 1024) {
                $data = base64_encode(file_get_contents($_FILES['support']['tmp_name']));
                $pdo->prepare("UPDATE vouchers SET supporting_file=?, supporting_name=?, supporting_mime=? WHERE id=?")
                    ->execute([$data, substr($_FILES['support']['name'], 0, 200), $_FILES['support']['type'] ?: 'application/octet-stream', $v['id']]);
            } else { flash('Supporting file is larger than 6 MB — please compress it.', 'error'); redirect('/voucher?id=' . $v['id']); }
        }
        flash('Voucher details saved.');
        redirect('/voucher?id=' . $v['id']);
    }

    // Module 30 — the fast field path: add ONE expense (amount + type + optional job +
    // note + receipt photo) to THIS month's voucher, auto-filling claimant/date/currency.
    // Routes through can_edit_voucher, so every R5 lock (DRAFT-only, owner, month-frozen)
    // still applies — a submitted/paid month is refused, never silently written past.
    if ($route === 'voucher-quick-add' && $method === 'POST') {
        $insId = (int)($_POST['inspector_id'] ?? 0) ?: (int)my_inspector_id();
        $forOther = $insId !== (int)my_inspector_id();
        // V2 — your own claim only, whoever you are.
        if ($forOther || !$insId) { flash('You can add expenses only to your own claim.', 'error'); redirect('/vouchers'); }
        // Expenses Phase 1 — one line, through the same rules as the day close:
        // a type your band / profile allows; on a job, only a day you closed on
        // your own job; not for a job, only a type switched on for you (V1, E5);
        // no repeat (date + type + amount) and no photo used twice.
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_POST['entry_date'] ?? '')) ? $_POST['entry_date'] : date('Y-m-d');
        [$ok, $msg, $cv] = exp_add_line($insId, (string)($_POST['head'] ?? ''), $_POST['amount'] ?? 0, $date, (int)($_POST['job_id'] ?? 0),
                                        (string)($_POST['note'] ?? ''), $_FILES['receipt'] ?? null);
        flash($msg, $ok ? 'success' : 'error');
        if (!empty($_POST['back']) && preg_match('#^/voucher-day\?#', (string)$_POST['back'])) redirect((string)$_POST['back']);
        redirect($cv ? '/voucher?id=' . (int)$cv['id'] : '/vouchers');
    }
    // Module 30 — serve a line's receipt to a permitted viewer only.
    if ($route === 'voucher-line-receipt') {
        $e = ops_one("SELECT * FROM voucher_entries WHERE id=?", [(int)($_GET['id'] ?? 0)]);
        if (!$e || empty($e['receipt_data'])) { http_response_code(404); view('notfound'); return; }
        $v = ops_one("SELECT * FROM vouchers WHERE id=?", [(int)$e['voucher_id']]);
        if (!$v) { http_response_code(404); view('notfound'); return; }
        ops_require(can_view_voucher($v), 'You cannot view this receipt.');
        header('Content-Type: ' . ($e['receipt_mime'] ?: 'application/octet-stream'));
        header('Content-Disposition: inline; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', (string)($e['receipt_name'] ?: 'receipt')) . '"');
        echo base64_decode((string)$e['receipt_data']);
        return;
    }

    if ($route === 'voucher-csv') {
        $v = ops_one("SELECT v.*, i.name inspector_name, i.emp_code FROM vouchers v LEFT JOIN inspectors i ON i.id=v.inspector_id WHERE v.id=?", [(int)($_GET['id'] ?? 0)]);
        if (!$v) { http_response_code(404); echo 'Not found.'; return; }
        ops_require(can_view_voucher($v), 'You cannot download this voucher.');
        $heads = voucher_heads_for($v['inspector_id']);
        $entries = ops_all("SELECT * FROM voucher_entries WHERE voucher_id=? ORDER BY entry_date, id", [$v['id']]);
        // Expenses Phase 1 — every head a line carries gets its column, even one
        // that is no longer in the person's list, so the sheet adds up to the claim.
        $have = array_column($heads, 'code');
        foreach ($entries as $e) foreach (array_keys(expense_extra_decode($e['amounts'] ?? '')) as $c)
            if (!in_array($c, $have, true)) { $hr = ops_one("SELECT * FROM expense_heads WHERE code=?", [$c]) ?: ['code' => $c, 'label' => $c]; $heads[] = $hr; $have[] = $c; }
        $rows = [];
        $rows[] = ['Statement of Travelling Expenses'];
        $rows[] = ['Inspector', $v['inspector_name'], 'Emp code', $v['emp_code'], 'Month', $v['month'], 'Status', $v['status'], 'Period', implode(' to ', voucher_period($v))];
        $rows[] = [];
        $hdr = ['Date','Attendance / Site','File No (' . T('boss') . ')','Line No','Hours','Mode','KM','Travel'];
        foreach ($heads as $h) $hdr[] = $h['label'];
        $hdr[] = 'Row total';
        $rows[] = $hdr;
        $tTravel = 0; $grand = 0; $tHours = 0; $tHead = []; foreach ($heads as $h) $tHead[$h['code']] = 0;
        foreach ($entries as $e) {
            $amt = expense_extra_decode($e['amounts'] ?? '');
            $att = $e['day_type'] === 'WORK' ? ($e['site_label'] ?: '') : trim($e['day_type'] . ' ' . ($e['leave_code'] ?: $e['office_code'] ?: ''));
            $line = [$e['entry_date'], $att, $e['file_no'], $e['line_no'], (float)$e['hours'], $e['mode_code'], (float)$e['km'], (float)$e['travel_amount']];
            foreach ($heads as $h) { $val = (float)($amt[$h['code']] ?? 0); $line[] = $val; $tHead[$h['code']] += $val; }
            $line[] = (float)$e['row_total'];
            $rows[] = $line;
            $tTravel += (float)$e['travel_amount']; $grand += (float)$e['row_total']; $tHours += (float)$e['hours'];
        }
        $tot = ['TOTAL', '', '', '', $tHours, '', '', $tTravel];
        foreach ($heads as $h) $tot[] = $tHead[$h['code']];
        $tot[] = $grand;
        $rows[] = $tot;
        $rows[] = [];
        $rows[] = ['Less: Advance', (float)$v['advance']];
        $rows[] = ['Less: Office-incurred', (float)$v['office_incurred']];
        $rows[] = ['Balance to be paid / (recovered)', $grand - (float)$v['advance'] - (float)$v['office_incurred']];
        csv_download('Voucher-' . preg_replace('/[^A-Za-z0-9]/', '', (string)$v['inspector_name']) . '-' . $v['month'] . '.csv', $rows);
    }

    if ($route === 'voucher-file') {
        $v = ops_one("SELECT * FROM vouchers WHERE id=?", [(int)($_GET['id'] ?? 0)]);
        if (!$v || !$v['supporting_file']) { http_response_code(404); echo 'No supporting file.'; return; }
        ops_require(can_view_voucher($v), 'You cannot view this file.');
        send_uploaded_file(base64_decode($v['supporting_file']),
                           $v['supporting_name'] ?: 'support', $v['supporting_mime'] ?? '');
        return;
    }

    if ($route === 'voucher-status' && $method === 'POST') {
        $v = ops_one("SELECT * FROM vouchers WHERE id=?", [(int)($_GET['id'] ?? 0)]);
        if (!$v) { http_response_code(404); view('notfound'); return; }
        vappr_migrate();
        $v = ops_one("SELECT * FROM vouchers WHERE id=?", [(int)$v['id']]);
        ops_require(can_view_voucher($v), 'You cannot view this voucher.');
        $act = $_POST['action'] ?? '';
        if ($act === 'submit') {
            ops_require(can_submit_voucher($v), exp_claim_lock($v) ?: 'Only the person claiming submits their own claim.');
            // Expenses Phase 1 — a bill needs its photo, a no-bill line its note.
            $probs = exp_submit_problems($v);
            if ($probs) { flash('Not submitted yet — ' . implode(' ', $probs), 'error'); redirect('/voucher?id=' . $v['id']); }
            // R5 — the submitter is recorded so approval can enforce maker != checker,
            // and a new round starts: every level approves again.
            $v = vappr_submit($v);
            $p = vappr_progress($v);
            flash('Voucher submitted. It now waits for ' . vappr_waiting_text($p) . '.');
        } elseif ($act === 'approve') {
            ops_require($v['status'] === 'SUBMITTED', 'Only a submitted voucher can be approved.');
            // Maker != checker, the chain's order and delegation: vappr_can_act().
            [$ok, $msg] = vappr_approve($v, (string)($_POST['note'] ?? ''));
            // Expenses Phase 1 — once the whole chain has approved, its distances
            // become the usual distance for each site.
            if ($ok && (string)ops_val("SELECT status FROM vouchers WHERE id=?", [(int)$v['id']]) === 'APPROVED') exp_on_approved($v);
            flash($msg, $ok ? 'success' : 'error');
        } elseif ($act === 'sendback') {
            ops_require($v['status'] === 'SUBMITTED', 'Only a submitted voucher can be sent back.');
            [$ok, $msg] = vappr_send_back($v, (string)($_POST['reason'] ?? ''));
            flash($msg, $ok ? 'success' : 'error');
        } elseif ($act === 'paid') {
            ops_require(can_mark_voucher_paid($v), 'Only Finance (or an administrator) marks an approved voucher paid.');
            // E6 (owner, 17 Nov 2026) — Finance enters the advance already paid to the
            // claimant when it marks the claim paid. Left blank, the advance on the
            // voucher (an older one typed by the claimant) is kept as it is.
            $adv = trim((string)($_POST['advance'] ?? ''));
            if ($adv !== '' && (!is_numeric($adv) || (float)$adv < 0)) { flash('The advance must be an amount of 0 or more.', 'error'); redirect('/voucher?id=' . $v['id']); }
            $advance = $adv === '' ? (float)$v['advance'] : round((float)$adv, 2);
            $pdo->prepare("UPDATE vouchers SET status='PAID', advance=? WHERE id=? AND status='APPROVED'")->execute([$advance, $v['id']]);
            vappr_log($v, 'PAID', '', '', 'Advance ' . cur_sym() . nf($advance, 2) . ' · paid ' . cur_sym() . nf((float)$v['total'] - $advance - (float)$v['office_incurred'], 2));
            flash('Claim marked as paid.' . ($advance > 0 ? ' Advance of ' . cur_sym() . nf($advance, 0) . ' taken off.' : ''));
        } elseif ($act === 'ask_reopen') {
            // Expenses Phase 1 (E4) — past a deadline the claimant asks their N+1.
            ops_require(exp_can_ask_reopen($v), 'There is nothing to reopen on this claim.');
            $n1 = exp_n1_uid($v);
            if (!$n1) { flash('You have no "Reports to" on your record, so nobody can reopen this claim. Ask an administrator to fill in "Reports to".', 'error'); redirect('/voucher?id=' . $v['id']); }
            $pdo->prepare("UPDATE vouchers SET reopen_asked_at=? WHERE id=?")->execute([date('c'), $v['id']]);
            vappr_log($v, 'REOPEN_ASKED', 'DEADLINE', 'asked ' . vappr_name(vappr_user($n1)) . ' (N+1) to reopen after a deadline', trim((string)($_POST['reason'] ?? '')));
            flash('Asked ' . vappr_name(vappr_user($n1)) . ' to reopen your claim. You will be able to change it once they do.');
        } elseif ($act === 'deadline_reopen') {
            // Only the claimant's N+1, with a reason; logged. The existing reopen to
            // DRAFT (no new status): the claim stays a DRAFT and is open again for
            // the claim-deadline number of days from today.
            ops_require(exp_can_deadline_reopen($v), 'Only the claimant\'s N+1 can reopen a claim after its deadline.');
            $why = trim((string)($_POST['reason'] ?? ''));
            if ($why === '') { flash('Say why you are reopening it — it is kept in the claim\'s history.', 'error'); redirect('/voucher?id=' . $v['id']); }
            $r = exp_rules(); $until = exp_add_days(date('Y-m-d'), max(1, $r['claim_days']));
            $pdo->prepare("UPDATE vouchers SET deadline_open_until=?, reopen_asked_at='' WHERE id=?")->execute([$until, $v['id']]);
            vappr_log($v, 'REOPENED', 'DEADLINE', 'after a deadline, by N+1 — open until ' . fdate($until), $why);
            flash('Reopened. ' . voucher_claimant_name($v) . ' can change and submit it until ' . fdate($until) . '.');
        } elseif ($act === 'reopen') {
            // Batch 2 (owner, 17 Nov 2026) — a PAID voucher is settled money: only the
            // Master Admin or an Admin reopens it. An APPROVED one: Finance (offices it
            // covers), the Master Admin or an Admin. A SUBMITTED one: the Master Admin
            // or an Admin — approvers send back instead. The Business Director and
            // the Business Unit Head reopen nothing (can_reopen_voucher()).
            if ($v['status'] === 'PAID') {
                ops_require(can_reopen_voucher($v), 'A paid voucher can only be reopened by the Master Admin or an Admin.');
            } elseif ($v['status'] === 'APPROVED') {
                ops_require(can_reopen_voucher($v), 'An approved voucher can be reopened only by Finance or an administrator.');
            } else {
                ops_require(can_reopen_voucher($v), 'Only an administrator reopens a voucher waiting for approval — an approver uses "Send back" with a reason.');
            }
            // Clear the recorded submitter so the next submit re-establishes maker ≠ checker.
            $from = (string)$v['status'];
            $pdo->prepare("UPDATE vouchers SET status='DRAFT', submitted_by='' WHERE id=?")->execute([$v['id']]);
            vappr_log($v, 'REOPENED', 'FROM_' . $from, 'from ' . ucfirst(strtolower($from)), trim((string)($_POST['reason'] ?? '')));
            flash('Voucher reopened for editing.');
        }
        redirect('/voucher?id=' . $v['id']);
    }

    if ($route === 'voucher-print') {
        $v = ops_one("SELECT v.*, i.name inspector_name, i.emp_code, i.sbu, o.name office_name, o.city office_city FROM vouchers v LEFT JOIN inspectors i ON i.id=v.inspector_id LEFT JOIN offices o ON o.id=i.home_office_id WHERE v.id=?", [(int)($_GET['id'] ?? 0)]);
        if (!$v) { http_response_code(404); view('notfound'); return; }
        ops_require(can_view_voucher($v), 'You cannot view this voucher.');
        $entries = ops_all("SELECT * FROM voucher_entries WHERE voucher_id=? ORDER BY entry_date, id", [$v['id']]);
        $sum = voucher_summary($v['id']);
        $headLabels = expense_head_label_map();
        require __DIR__ . '/../views/ops/voucher_print.php';
        return;
    }

    if ($route === 'voucher-save' && $method === 'POST') {
        $v = ops_one("SELECT * FROM vouchers WHERE id=?", [(int)($_GET['id'] ?? 0)]);
        if (!$v) { http_response_code(404); view('notfound'); return; }
        ops_require(can_edit_voucher($v), voucher_lock_reason($v) ?: 'This voucher can no longer be edited.');
        $heads = voucher_heads_for($v['inspector_id']);
        $rates = voucher_mode_rates($v['inspector_id']);
        // Every figure on the sheet first. A negative hours row used to pull the
        // day's total back under the cap so another row on the same date could
        // claim 12 hours; a negative km or amount reduced the claim and hid what was
        // really spent on the head beside it (GAP-046).
        foreach (($_POST['rows'] ?? []) as $eid => $r) {
            $f = [[$r['hours'] ?? '', 'Hours', 0, hours_cap()], [$r['km'] ?? '', 'KM', 0, null]];
            foreach ((array)($r['amt'] ?? []) as $code => $a) $f[] = [$a, 'An amount', 0, null];
            if (($p = figures_problem($f)) !== '') { flash($p . ' Nothing was saved — correct the row and save again.', 'error'); redirect('/voucher?id=' . $v['id']); }
        }
        // 8.5-hour daily cap: no inspector may log more than DAILY_HOURS_CAP working
        // hours on any single date. Validate the whole submission before saving.
        $hoursByDate = [];
        foreach (($_POST['rows'] ?? []) as $eid => $r) {
            $e = ops_one("SELECT entry_date FROM voucher_entries WHERE id=? AND voucher_id=?", [(int)$eid, $v['id']]);
            if (!$e || !$e['entry_date']) continue;
            $hoursByDate[$e['entry_date']] = ($hoursByDate[$e['entry_date']] ?? 0) + (float)($r['hours'] ?? 0);
        }
        foreach ($hoursByDate as $d => $hrs) {
            if ($hrs > hours_cap() + 0.001) {
                flash('Hours on ' . fdate($d) . ' total ' . rtrim(rtrim(nf($hrs, 2), '0'), '.') . ' h — over the ' . hours_cap_disp() . ' h daily limit. Please reduce so no day exceeds ' . hours_cap_disp() . ' hours.', 'error');
                redirect('/voucher?id=' . $v['id']);
            }
        }
        $grand = 0;
        foreach (($_POST['rows'] ?? []) as $eid => $r) {
            $e = ops_one("SELECT * FROM voucher_entries WHERE id=? AND voucher_id=?", [(int)$eid, $v['id']]);
            if (!$e) continue;
            $mode = $r['mode'] ?? '';
            $km = (float)($r['km'] ?? 0);
            $travel = round($km * (float)($rates[$mode] ?? 0), 2);
            $amounts = [];
            // Fault found 17 Nov 2026: "Save all rows & totals" wiped an amount under
            // a head that is not (or no longer) in this person's list — the form has
            // no box for it, so it posted nothing. Keep every amount the form did not
            // carry; replace only the ones it did.
            $amounts = array_filter(expense_extra_decode($e['amounts'] ?? ''), fn($a) => (float)$a != 0);
            foreach ($heads as $h) {
                if (!array_key_exists($h['code'], (array)($r['amt'] ?? []))) continue;
                $a = (float)($r['amt'][$h['code']] ?? 0);
                if ($a != 0) $amounts[$h['code']] = $a; else unset($amounts[$h['code']]);
            }
            $rowTotal = $travel + array_sum($amounts);
            $pdo->prepare("UPDATE voucher_entries SET hours=?, line_no=?, file_no=?, mode_code=?, km=?, travel_amount=?, amounts=?, row_total=?, notes=? WHERE id=? AND voucher_id=?")
                ->execute([(float)($r['hours'] ?? 0), $r['line_no'] ?? '', $r['file_no'] ?? '', $mode, $km, $travel,
                    $amounts ? json_encode($amounts) : '', $rowTotal, substr(trim((string)($r['note'] ?? '')), 0, 255), $e['id'], $v['id']]);
            if ($e['day_type'] === 'WORK' && $e['vendor_id'] && $km > 0) vendor_km_remember($v['inspector_id'], $e['vendor_id'], $mode, $km);
            $grand += $rowTotal;
        }
        $pdo->prepare("UPDATE vouchers SET total=? WHERE id=?")->execute([$grand, $v['id']]);
        flash('Voucher saved. Total ₹' . nf($grand, 0) . '.');
        redirect('/voucher?id=' . $v['id']);
    }

    // ---- Expenses Phase 1 — screen 1, "Today's expenses" -----------------------
    //  GET shows the day: travel at the usual distance × his rate, the per-day
    //  allowances (by themselves, or tick boxes), "Add a bill", the total. POST
    //  confirms (or changes) it. Only the claimant, only his own allocated job,
    //  only a day already closed (the job page / visit close bring him here).
    if ($route === 'voucher-day') {
        $insId = (int)my_inspector_id();
        $jobId = (int)($_GET['job'] ?? $_POST['job'] ?? 0);
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['date'] ?? $_POST['date'] ?? '')) ? ($_GET['date'] ?? $_POST['date']) : date('Y-m-d');
        $job = exp_job($jobId);
        if (!$job) { http_response_code(404); view('notfound'); return; }
        ops_require($insId && exp_job_is_mine($insId, $job), 'Expenses go only on your own ' . Tlp('job') . ' — this one is not allocated to you.');
        if ($method === 'POST') {
            [$ok, $msg, $cv] = exp_day_confirm($insId, $jobId, $date, $_POST);
            flash($msg, $ok ? 'success' : 'error');
            redirect($ok && $cv ? '/voucher?id=' . (int)$cv['id'] : '/voucher-day?job=' . $jobId . '&date=' . $date);
        }
        $problem = exp_day_problem($insId, $job, $date);
        $cv = exp_claim_for($insId, $date, false);
        view('ops/voucher_day', ['job' => $job, 'date' => $date, 'plan' => exp_day_plan($insId, $job, $date), 'problem' => $problem,
            'lock' => $cv ? exp_line_change_problem($cv, $date) : (exp_day_lock(['status' => 'DRAFT'], $date)),
            'claim' => $cv, 'days' => exp_job_days($insId, $job), 'headLabels' => expense_head_label_map()]);
        return;
    }
    // A claimant's own line: change the amount / note / photo of a bill line, or remove a line.
    if ($route === 'voucher-line' && $method === 'POST') {
        $e = ops_one("SELECT * FROM voucher_entries WHERE id=?", [(int)($_POST['id'] ?? $_GET['id'] ?? 0)]);
        if (!$e) { http_response_code(404); view('notfound'); return; }
        $v = ops_one("SELECT * FROM vouchers WHERE id=?", [(int)$e['voucher_id']]);
        ops_require($v && can_view_voucher($v), 'You cannot view this claim.');
        $back = '/voucher?id=' . (int)$v['id'];
        if (($why = exp_line_change_problem($v, $e['entry_date'])) !== '') { flash($why, 'error'); redirect($back); }
        $do = (string)($_POST['_do'] ?? '');
        if ($do === 'del') {
            $pdo->prepare("DELETE FROM voucher_entries WHERE id=? AND voucher_id=?")->execute([(int)$e['id'], (int)$v['id']]);
            exp_recalc_total((int)$v['id']);
            flash('Line removed.');
        } elseif ($do === 'update') {
            $h = exp_head((string)$e['head_code']);
            if (!$h || !in_array(exp_kind($h), ['BILL', 'NOBILL'], true)) { flash('Change this day with "Change the day" — travel and allowances come from your band or profile.', 'error'); redirect($back); }
            $amt = round((float)($_POST['amount'] ?? 0), 2); $note = trim((string)($_POST['note'] ?? ''));
            if ($amt <= 0) { flash('Enter the amount.', 'error'); redirect($back); }
            if (exp_kind($h) === 'NOBILL' && $note === '') { flash('A "no bill" expense needs a short note.', 'error'); redirect($back); }
            if (exp_is_duplicate((int)$v['inspector_id'], $e['entry_date'], $h['code'], $amt, (int)$e['id'])) { flash('The same expense (date, type and amount) is already in your claim.', 'error'); redirect($back); }
            [$d, $mime, $name, $hash, $prob] = exp_read_photo($_FILES['receipt'] ?? []);
            if ($prob !== '') { flash($prob, 'error'); redirect($back); }
            if ($d !== null && exp_photo_used($hash, (int)$e['id'])) { flash('This photo has already been used for another bill — each bill is claimed once.', 'error'); redirect($back); }
            $pdo->prepare("UPDATE voucher_entries SET amounts=?, row_total=?, notes=? WHERE id=?")->execute([json_encode([$h['code'] => $amt]), $amt, substr($note, 0, 255), (int)$e['id']]);
            if ($d !== null) $pdo->prepare("UPDATE voucher_entries SET receipt_data=?, receipt_mime=?, receipt_name=?, photo_hash=? WHERE id=?")->execute([$d, $mime, $name, $hash, (int)$e['id']]);
            exp_recalc_total((int)$v['id']);
            flash('Line updated.');
        }
        redirect($back);
    }
    // ---- Expense setup (owner, 18 Nov 2026): ONE screen, four tabs — claim rules,
    //      expense types, bands (company policy) and people (band + personal
    //      allowances). Master Admin only, as before. Nothing else moved: the
    //      types are the same expense_heads / travel_modes rows the Masters lists show.
    if ($route === 'voucher-rules') {
        ops_require(exp_settings_can(), 'Only the Master Admin sets up expenses.');
        $do = (string)($_POST['_do'] ?? '');
        $go = fn($tab, $q = '') => redirect('/voucher-rules?tab=' . $tab . $q);
        $label = fn() => substr(trim(preg_replace('/\s+/', ' ', (string)($_POST['label'] ?? ''))), 0, 150);
        if ($method === 'POST' && $do === 'rules') {
            $per = strtoupper((string)($_POST['period'] ?? 'MONTHLY'));
            $nums = [['day_days', 'A day\'s deadline'], ['claim_days', 'The claim deadline'], ['km_tol', 'The distance tolerance']];
            foreach ($nums as [$k, $lab]) {
                $x = trim((string)($_POST[$k] ?? ''));
                if ($x === '' || !is_numeric($x) || (float)$x < 0) { flash($lab . ' must be a number of 0 or more.', 'error'); $go('rules'); }
            }
            if (!isset(EXP_PERIODS[$per])) $per = 'MONTHLY';
            setting_set('exp_claim_period', $per);
            setting_set('exp_day_deadline_days', (string)(int)$_POST['day_days']);
            setting_set('exp_claim_deadline_days', (string)(int)$_POST['claim_days']);
            setting_set('exp_km_tolerance_pct', (string)round((float)$_POST['km_tol'], 2));
            flash('Claim rules saved. New claims follow them; a claim already open keeps its own dates.');
            $go('rules');
        }
        //  Tab 2 — add or change a type, right here.
        if ($method === 'POST' && in_array($do, ['type_add', 'type_save'], true)) {
            $lab = $label();
            $kind = strtoupper((string)($_POST['kind'] ?? ''));
            $personal = !empty($_POST['personal']) ? 1 : 0;
            $editId = $do === 'type_save' ? (int)($_POST['id'] ?? 0) : 0;
            $cur = $editId ? ops_one("SELECT * FROM expense_heads WHERE id=?", [$editId]) : null;
            if ($do === 'type_save' && (!$cur || $cur['code'] === 'KMTRAVEL')) { flash('That expense type no longer exists.', 'error'); $go('types'); }
            if ($lab === '') { flash('Give the expense type a name, e.g. "Hotel".', 'error'); $go('types'); }
            $kinds = $personal ? ['PER_DAY', 'MONTHLY'] : ($cur ? ['BILL', 'NOBILL', 'PER_DAY', 'MONTHLY'] : ['PER_KM', 'BILL', 'NOBILL', 'PER_DAY', 'MONTHLY']);
            if (!in_array($kind, $kinds, true)) {
                flash($personal ? 'A personal allowance is paid for each site day or once a month — choose one of those.' : 'Choose what kind of expense it is.', 'error'); $go('types');
            }
            if ($kind === 'PER_KM') {
                if (ops_val("SELECT id FROM travel_modes WHERE LOWER(label)=LOWER(?)", [$lab])) { flash('"' . $lab . '" is already in the list.', 'error'); $go('types'); }
                $pdo->prepare("INSERT INTO travel_modes (code, label, basis, default_rate, active) VALUES (?,?,'PER_KM',0,1)")->execute([exp_new_code($lab), $lab]);
                flash('"' . $lab . '" added (per km). Now give each band its rate on the Bands tab.');
                $go('types');
            }
            if (ops_val("SELECT id FROM expense_heads WHERE LOWER(label)=LOWER(?) AND id<>?", [$lab, $editId])) { flash('"' . $lab . '" is already in the list.', 'error'); $go('types'); }
            $scope = $personal || $kind === 'MONTHLY' ? 'JOB' : (($_POST['scope'] ?? 'JOB') === 'NONJOB' ? 'NONJOB' : 'JOB');
            $mode = $kind === 'PER_DAY' && !$personal ? ((($_POST['add_mode'] ?? '') === 'AUTO') ? 'AUTO' : 'TICK') : ($personal && $kind === 'PER_DAY' ? 'AUTO' : '');
            $photo = $kind === 'BILL' && !empty($_POST['needs_receipt']) ? 1 : 0;
            if ($cur) {
                $active = !empty($_POST['active']) ? 1 : 0;
                $pdo->prepare("UPDATE expense_heads SET label=?, head_type=?, scope=?, add_mode=?, needs_receipt=?, personal=?, active=? WHERE id=?")
                    ->execute([$lab, $kind, $scope, $mode, $photo, $personal, $active, $editId]);
                if (function_exists('act_log')) try { act_log('EXPENSE_TYPE', $editId, 'CHANGED', 'Expense type "' . $lab . '" changed.'); } catch (Throwable $e) {}
                flash('"' . $lab . '" saved. Lines already in claims keep their amounts.');
            } else {
                $sort = (int)ops_val("SELECT COALESCE(MAX(sort_order),0) FROM expense_heads") + 10;
                $pdo->prepare("INSERT INTO expense_heads (code, label, head_type, default_rate, needs_receipt, sort_order, active, scope, add_mode, personal) VALUES (?,?,?,0,?,?,1,?,?,?)")
                    ->execute([exp_new_code($lab), $lab, $kind, $photo, $sort, $scope, $mode, $personal]);
                flash('"' . $lab . '" added. ' . ($personal ? 'Switch it on for a person on the People tab (or his team-member record), with his amount.' : 'Now say on the Bands tab which bands may claim it, and how much.'));
            }
            $go('types');
        }
        if ($method === 'POST' && $do === 'mode_save') {
            $m = ops_one("SELECT * FROM travel_modes WHERE id=? AND basis='PER_KM'", [(int)($_POST['id'] ?? 0)]);
            $lab = $label();
            if (!$m) { flash('That vehicle no longer exists.', 'error'); $go('types'); }
            if ($lab === '') { flash('Give it a name, e.g. "Own bike".', 'error'); $go('types'); }
            $pdo->prepare("UPDATE travel_modes SET label=?, active=? WHERE id=?")->execute([$lab, !empty($_POST['active']) ? 1 : 0, (int)$m['id']]);
            flash('"' . $lab . '" saved.');
            $go('types');
        }
        //  Tab 3 — bands: the company's policy.
        if ($method === 'POST' && $do === 'band_add') {
            $name = trim((string)($_POST['name'] ?? ''));
            if ($name === '') { flash('Give the band a name, e.g. "Field Inspector".', 'error'); $go('bands'); }
            if (ops_val("SELECT id FROM expense_bands WHERE LOWER(name)=LOWER(?)", [$name])) { flash('There is already a band called "' . $name . '".', 'error'); $go('bands'); }
            $pdo->prepare("INSERT INTO expense_bands (name, notes, sort_order, active, created_at) VALUES (?,?,?,1,?)")
                ->execute([substr($name, 0, 100), substr(trim((string)($_POST['notes'] ?? '')), 0, 255), 100, date('c')]);
            $nid = (int)$pdo->lastInsertId();
            $from = (int)($_POST['copy_from'] ?? 0);
            if ($from && ops_val("SELECT id FROM expense_bands WHERE id=?", [$from])) {
                $rows = [];
                foreach (['MODE' => "SELECT code FROM travel_modes", 'HEAD' => "SELECT code FROM expense_heads"] as $k => $sql)
                    foreach (ops_all($sql) ?: [] as $c) {
                        $r = exp_ent_latest('band', $from, $k, $c['code'], date('Y-m-d'));
                        if ($r) $rows[] = [$k, $c['code'], (int)$r['allowed'], $r['rate_override'], $r['limit_amount']];
                    }
                exp_save_rows('band', $nid, date('Y-m-d'), $rows);
            }
            flash('Band "' . $name . '" added' . ($from ? ' as a copy' : '') . '. Now set what it may claim, and how much.');
            $go('bands', '&band=' . $nid);
        }
        if ($method === 'POST' && $do === 'band_save') {
            $bid = (int)($_POST['band_id'] ?? 0);
            $band = ops_one("SELECT * FROM expense_bands WHERE id=?", [$bid]);
            if (!$band) { flash('That band no longer exists.', 'error'); $go('bands'); }
            $name = trim((string)($_POST['name'] ?? '')) ?: $band['name'];
            if (ops_val("SELECT id FROM expense_bands WHERE LOWER(name)=LOWER(?) AND id<>?", [$name, $bid])) { flash('There is already a band called "' . $name . '".', 'error'); $go('bands', '&band=' . $bid); }
            foreach (array_merge(array_values((array)($_POST['amt_head'] ?? [])), array_values((array)($_POST['amt_mode'] ?? []))) as $x)
                if (trim((string)$x) !== '' && (!is_numeric($x) || (float)$x < 0)) { flash('Each amount must be a number of 0 or more.', 'error'); $go('bands', '&band=' . $bid); }
            $pdo->prepare("UPDATE expense_bands SET name=?, notes=?, active=? WHERE id=?")
                ->execute([substr($name, 0, 100), substr(trim((string)($_POST['notes'] ?? '')), 0, 255), !empty($_POST['active']) ? 1 : 0, $bid]);
            $ef = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_POST['allow_from'] ?? '')) ? $_POST['allow_from'] : date('Y-m-d');
            exp_save_rows('band', $bid, $ef, exp_band_rows_from_post($_POST));
            flash('Band "' . $name . '" saved — these amounts apply from ' . fdate($ef) . '. Lines already confirmed keep their amounts.');
            $go('bands', '&band=' . $bid);
        }
        //  Tab 4 — the default band for each role, and each person's band.
        if ($method === 'POST' && $do === 'people_save') {
            exp_role_bands_save((array)($_POST['role_band'] ?? []));
            $n = 0;
            foreach ((array)($_POST['band'] ?? []) as $iid => $bv) {
                $iid = (int)$iid; $bv = (int)$bv;
                if ($bv && !ops_val("SELECT id FROM expense_bands WHERE id=?", [$bv])) continue;
                if (exp_own_band($iid) === $bv) continue;
                $pdo->prepare("UPDATE inspectors SET band_id=? WHERE id=?")->execute([$bv ?: null, $iid]);
                if (function_exists('act_log')) try { act_log('INSPECTOR', $iid, 'EXPENSE_BAND', $bv ? 'Band set to "' . ops_val("SELECT name FROM expense_bands WHERE id=?", [$bv]) . '".' : 'Band set to follow the role.'); } catch (Throwable $e) {}
                $n++;
            }
            flash('Saved.' . ($n ? ' ' . $n . ' ' . ($n === 1 ? 'person' : 'people') . ' changed.' : ''));
            $go('people');
        }
        $tab = in_array($_GET['tab'] ?? '', ['rules', 'types', 'bands', 'people'], true) ? $_GET['tab'] : 'rules';
        $bands = exp_bands();
        $bandId = (int)($_GET['band'] ?? 0) ?: (int)($bands[0]['id'] ?? 0);
        $band = $bandId ? ops_one("SELECT * FROM expense_bands WHERE id=?", [$bandId]) : null;
        $asOf = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['on'] ?? '')) ? $_GET['on'] : date('Y-m-d');
        $bandRows = ['HEAD' => [], 'MODE' => []]; $bandDates = [];
        if ($band) {
            foreach (['HEAD', 'MODE'] as $k)
                foreach (ops_all("SELECT code FROM " . ($k === 'HEAD' ? 'expense_heads' : 'travel_modes')) ?: [] as $c) {
                    $r = exp_ent_latest('band', $bandId, $k, $c['code'], $asOf);
                    if ($r) $bandRows[$k][$c['code']] = $r;
                }
            $bandDates = array_column(ops_all("SELECT DISTINCT COALESCE(effective_from,'') ef FROM inspector_allowances WHERE band_id=? ORDER BY ef DESC", [$bandId]) ?: [], 'ef');
        }
        $people = [];
        if ($tab === 'people') {
            $roleOf = [];
            foreach (ops_all("SELECT inspector_id, role FROM users WHERE is_active=1 AND inspector_id IS NOT NULL ORDER BY id DESC") ?: [] as $u) $roleOf[(int)$u['inspector_id']] = strtoupper((string)$u['role']);
            $pcount = array_column(ops_all("SELECT a.inspector_id, COUNT(DISTINCT a.code) n FROM inspector_allowances a JOIN expense_heads h ON h.code=a.code AND a.kind='HEAD'
                                            WHERE h.personal=1 AND a.allowed=1 AND (a.band_id IS NULL OR a.band_id=0) GROUP BY a.inspector_id") ?: [], 'n', 'inspector_id');
            foreach (ops_all("SELECT id, name, band_id FROM inspectors WHERE COALESCE(NULLIF(status,''),'ACTIVE')='ACTIVE' ORDER BY name") ?: [] as $i)
                $people[] = $i + ['role' => $roleOf[(int)$i['id']] ?? '', 'personal' => (int)($pcount[$i['id']] ?? 0)];
        }
        if (function_exists('nav_under')) nav_under('voucher-rules', 'admin');
        view('ops/voucher_rules', ['tab' => $tab, 'rules' => exp_rules(), 'bands' => $bands, 'band' => $band, 'bandRows' => $bandRows, 'bandDates' => $bandDates, 'asOf' => $asOf,
            'heads' => ops_all("SELECT * FROM expense_heads WHERE code<>'KMTRAVEL' ORDER BY sort_order, id") ?: [], 'modes' => ops_all("SELECT * FROM travel_modes WHERE basis='PER_KM' ORDER BY id") ?: [],
            'bandCount' => array_column(ops_all("SELECT band_id, COUNT(*) n FROM inspectors WHERE band_id IS NOT NULL GROUP BY band_id") ?: [], 'n', 'band_id'),
            'people' => $people, 'roles' => exp_team_roles(), 'roleBands' => exp_role_bands(), 'editId' => (int)($_GET['edit'] ?? 0), 'editMode' => (int)($_GET['mode'] ?? 0)]);
        return;
    }

    if ($route === 'voucher-generate' && $method === 'POST') {
        $v = ops_one("SELECT * FROM vouchers WHERE id=?", [(int)($_GET['id'] ?? 0)]);
        if (!$v) { http_response_code(404); view('notfound'); return; }
        ops_require(can_edit_voucher($v), voucher_lock_reason($v) ?: 'This voucher can no longer be edited.');
        $n = voucher_generate($v);
        flash($n ? "$n working day(s) pulled from jobs." : 'No new job days found for this month.');
        redirect('/voucher?id=' . $v['id']);
    }

    if ($route === 'voucher-entry' && $method === 'POST') {
        $v = ops_one("SELECT * FROM vouchers WHERE id=?", [(int)($_GET['id'] ?? 0)]);
        if (!$v) { http_response_code(404); view('notfound'); return; }
        ops_require(can_edit_voucher($v), voucher_lock_reason($v) ?: 'This voucher can no longer be edited.');
        $b = $_POST; $do = $b['_do'] ?? '';
        if (($do === 'update' || $do === 'add') && ($p = figures_problem([[$b['hours'] ?? '', 'Hours', 0, hours_cap()]])) !== '') {
            flash($p, 'error'); redirect('/voucher?id=' . $v['id']);
        }
        if ($do === 'update') {
            $ent = ops_one("SELECT entry_date FROM voucher_entries WHERE id=? AND voucher_id=?", [(int)$b['entry_id'], $v['id']]);
            if ($ent && $ent['entry_date']) {
                [$ok, , $cap, $tot] = hours_within_cap($v['inspector_id'], $ent['entry_date'], (float)($b['hours'] ?? 0), (int)$b['entry_id']);
                if (!$ok) { flash('Hours on ' . $ent['entry_date'] . ' would total ' . rtrim(rtrim(nf($tot, 2), '0'), '.') . ' h — over the ' . $cap . ' h daily limit.', 'error'); redirect('/voucher?id=' . $v['id']); }
            }
            $pdo->prepare("UPDATE voucher_entries SET hours=?, line_no=?, file_no=?, notes=? WHERE id=? AND voucher_id=?")
                ->execute([(float)($b['hours'] ?? 0), $b['line_no'] ?? '', $b['file_no'] ?? '', $b['notes'] ?? '', (int)$b['entry_id'], $v['id']]);
            flash('Row updated.');
        } elseif ($do === 'add') {
            $ed = $b['entry_date'] ?? '';
            if ($ed) {
                [$ok, , $cap, $tot] = hours_within_cap($v['inspector_id'], $ed, (float)($b['hours'] ?? 0));
                if (!$ok) { flash('Hours on ' . $ed . ' would total ' . rtrim(rtrim(nf($tot, 2), '0'), '.') . ' h — over the ' . $cap . ' h daily limit.', 'error'); redirect('/voucher?id=' . $v['id']); }
            }
            $dt = in_array($b['day_type'] ?? '', ['OFFICE','LEAVE','HOLIDAY','WEEKOFF','WORK'], true) ? $b['day_type'] : 'OFFICE';
            // A day happens once. The same date added twice — a second click, a
            // resend, or simply not noticing it was already on the sheet — put two
            // rows against one date, and a month sheet that double-counts a day is
            // a payroll problem, not a display one. The daily-hours cap caught it
            // only when the hours were big enough to breach the cap.
            $clash = ops_one("SELECT id, day_type, hours FROM voucher_entries WHERE voucher_id=? AND entry_date=?",
                             [$v['id'], $b['entry_date'] ?? '']);
            if ($clash) {
                $dayLbl = lk_options_or('day_code', DAY_CODES)[$clash['day_type']] ?? $clash['day_type'];
                flash(fdate($b['entry_date'] ?? '') . ' is already on this ' . Tl('voucher')
                    . ' as ' . $dayLbl . ' (' . rtrim(rtrim(nf((float)$clash['hours'], 2), '0'), '.') . ' h). '
                    . 'Edit that row rather than adding the day again.', 'warning');
                redirect('/voucher?id=' . $v['id']);
            }
            $pdo->prepare("INSERT INTO voucher_entries (voucher_id,entry_date,day_type,sbu,site_label,hours,leave_code,office_code,is_auto)
                VALUES (?,?,?,?,?,?,?,?,0)")
                ->execute([$v['id'], $b['entry_date'] ?? '', $dt, $b['sbu'] ?? '',
                    $dt === 'LEAVE' ? 'On leave' : ($dt === 'OFFICE' ? 'In office' : ucfirst(strtolower($dt))),
                    (float)($b['hours'] ?? 0), $dt === 'LEAVE' ? ($b['leave_code'] ?? '') : '', $dt === 'OFFICE' ? ($b['office_code'] ?? '') : '']);
            flash('Day added.');
        } elseif ($do === 'del') {
            $ent = ops_one("SELECT entry_date FROM voucher_entries WHERE id=? AND voucher_id=?", [(int)$b['entry_id'], $v['id']]);
            if ($ent && ($why = exp_day_lock($v, $ent['entry_date'])) !== '') { flash($why, 'error'); redirect('/voucher?id=' . $v['id']); }
            $pdo->prepare("DELETE FROM voucher_entries WHERE id=? AND voucher_id=?")->execute([(int)$b['entry_id'], $v['id']]);
            exp_recalc_total((int)$v['id']);
            flash('Row removed.');
        }
        redirect('/voucher?id=' . $v['id']);
    }
}

// ---- Jobs ------------------------------------------------------------------
function ops_jobs($route, $method) {
    $pdo = db();
    if ($route === 'jobs') {
        $q = trim($_GET['q'] ?? ''); $filter = $_GET['status'] ?? '';
        [$where, $args] = scope_clause('j.executing_office_id', 'j.sbu');
        if ($filter === 'open') $where .= " AND j.closed_flag=0";
        if ($filter === 'closed') $where .= " AND j.closed_flag=1";
        if ($q) { $where .= " AND (j.job_code LIKE ? OR bp.legal_name LIKE ?)"; array_push($args, "%$q%","%$q%"); }
        // §b.ix — narrow the allocation board by engineer, by month, or by a date
        // range, which is how a coordinator actually looks for a free slot.
        $fInsp = (int)($_GET['inspector'] ?? 0);
        if ($fInsp) { $where .= " AND j.inspector_id=?"; $args[] = $fInsp; }
        $fMonth = trim($_GET['month'] ?? '');           // YYYY-MM
        if ($fMonth !== '' && preg_match('/^\d{4}-\d{2}$/', $fMonth)) {
            $where .= " AND j.scheduled_date LIKE ?"; $args[] = $fMonth . '%';
        }
        $fFrom = trim($_GET['from'] ?? ''); $fTo = trim($_GET['to'] ?? '');
        if ($fFrom !== '') { $where .= " AND j.scheduled_date >= ?"; $args[] = $fFrom; }
        if ($fTo   !== '') { $where .= " AND j.scheduled_date <= ?"; $args[] = $fTo; }
        $fOffice = (int)($_GET['office'] ?? 0);
        if ($fOffice) { $where .= " AND j.executing_office_id=?"; $args[] = $fOffice; }
        //  Owner, 7 Dec 2026 — Business unit, among the units this person may see.
        $sbuOpts = reg_sbu_options(); $fSbu = trim((string)($_GET['sbu'] ?? '')); if (!isset($sbuOpts[$fSbu])) $fSbu = '';
        if ($fSbu !== '') { $where .= " AND j.sbu=?"; $args[] = $fSbu; }
        $fUnalloc = ($_GET['unallocated'] ?? '') === '1';
        if ($fUnalloc) $where .= " AND (j.inspector_id IS NULL AND (j.subcon_id IS NULL))";
        //  Stage 1 B1 (owner, 24 Nov 2026) — opened from an Operations-home card: the
        //  SAME definition (lib/opskpi.php) the card counted, under the register's own
        //  scope (which is the card's scope), so the card's number is the rows here.
        $fKpi = trim((string)($_GET['f'] ?? ''));
        if ($fKpi !== '' && function_exists('opk_job_pred') && opk_job_pred($fKpi) !== null) {
            $where .= ' AND ' . opk_job_pred($fKpi);
        } else $fKpi = '';
        $opkJ = function_exists('opk_job_pred')
            ? "(CASE WHEN " . opk_job_pred('jobs_overdue') . " THEN 1 ELSE 0 END) opk_jobs_overdue, "
            . "(CASE WHEN " . opk_job_live_sql('j') . " THEN 0 ELSE 1 END) opk_cancelled, "
            : '';
        $rows = ops_all("SELECT j.*, $opkJ c.call_code, bp.legal_name client_name, bp.display_name client_disp,
            i.name inspector_name, i.staff_kind, sc.agency subcon_agency FROM jobs j LEFT JOIN calls c ON c.id=j.call_id
            LEFT JOIN business_partners bp ON bp.id=c.client_id LEFT JOIN inspectors i ON i.id=j.inspector_id
            LEFT JOIN subcons sc ON sc.id=j.subcon_id
            WHERE $where ORDER BY j.id DESC", $args);
        if (wants_csv()) {
            $seeCredit = can('data.credit'); $today = date('Y-m-d');
            //  Owner, 29 Nov 2026 — headings in the company's own words.
            $csv = [array_merge([TH('job'), T('call'), T('client'), T('engineer'), 'Scheduled', 'Reporting'], $seeCredit ? ['Expected credit'] : [], ['TAT days','Status','Money'])];
            foreach ($rows as $j) {
                $money = $j['closed_flag'] ? (empty($j['invoice_raised']) ? 'Unbilled' : (empty($j['payment_received']) ? 'Awaiting payment' : 'Paid')) : '';
                $jst = !empty($j['opk_cancelled']) ? 'Cancelled' : ($j['closed_flag'] ? 'Closed' : (!empty($j['opk_jobs_overdue']) ? 'Overdue' : 'Open'));
                $csv[] = array_merge([$j['job_code'], $j['call_code'], $j['client_disp'] ?: $j['client_name'], $j['inspector_name'], $j['scheduled_date'], REPORT_FREQ[$j['reporting_frequency']] ?? ''],
                    $seeCredit ? [(float)$j['expected_credit']] : [], [$j['tat_days'], $jst, $money]);
            }
            csv_download('jobs-' . date('Y-m-d') . '.csv', $csv);
        }
        view('ops/jobs', ['rows' => $rows, 'q' => $q, 'filter' => $filter,
            'inspectors' => inspectors_list(), 'offices' => offices_list(),
            'fInsp' => $fInsp, 'fMonth' => $fMonth, 'fFrom' => $fFrom, 'fTo' => $fTo,
            'fOffice' => $fOffice, 'fUnalloc' => $fUnalloc, 'fKpi' => $fKpi, 'fSbu' => $fSbu, 'sbuOpts' => $sbuOpts]); return;
    }
    if ($route === 'job-new' || $route === 'job-edit') {
        //  B10-CL-1 — the button is now gated where it is drawn, but a bookmark or
        //  a stale page can still land here. Explain, the way B9-4 does, instead of
        //  bouncing to the dashboard. The predicate is untouched.
        if (!job_allocate_role_can()) {
            if (function_exists('ops_access_notice')) {
                return ops_access_notice('Allocate a ' . Tl('job'),
                    'Allocating a ' . Tl('job') . ' isn’t available to your role.');
            }
            ops_require(false, 'Only coordinators and admins can allocate jobs.');
        }
        $job = null; $call = null;
        if ($route === 'job-edit') {
            $job = ops_one("SELECT * FROM jobs WHERE id=?", [(int)($_GET['id'] ?? 0)]);
            if (!$job) { http_response_code(404); view('notfound'); return; }
            $call = ops_one("SELECT * FROM calls WHERE id=?", [$job['call_id']]);
        } else {
            $call = ops_one("SELECT * FROM calls WHERE id=?", [(int)($_GET['call'] ?? 0)]);
            if (!$call) { flash('Pick a call to allocate first.', 'error'); redirect('/calls'); }
            // A closed call is finished — it is not offered for a fresh allocation,
            // even by a stale link or a direct URL. (New work on the same customer
            // is a new call.)
            if (strtoupper((string)($call['status'] ?? '')) === 'CLOSED') {
                flash('This ' . Tl('call') . ' is closed — it cannot be allocated again. Raise a new ' . Tl('call') . ' for further work.', 'warning');
                redirect('/call?id=' . (int)$call['id']);
            }
            // D-12 — no new job for a customer who is blocked.
            if (($tb = partner_trade_block((int)($call['client_id'] ?? 0))) !== '') { flash($tb, 'error'); redirect('/call?id=' . (int)$call['id']); }
            //  Owner, 6 Dec 2026: a cancelled call, or one on hold, is not allocated.
            if (function_exists('cc_alloc_block') && ($cb = cc_alloc_block($call)) !== '') { flash($cb, 'error'); redirect('/call?id=' . (int)$call['id'] . '#cancel-hold'); }
        }
        // Only the executing office allocates. A contracting-office coordinator can
        // open and read the call but not raise work on it — that is the executing
        // office's responsibility.
        if ($call && !call_can_allocate($call)) {
            $eo = ops_val("SELECT name FROM offices WHERE id=?", [call_exec_office($call)]);
            $msg = 'This ' . Tl('call') . ' is carried out by ' . ($eo ?: 'another ' . Tl('office'))
                . '. Only that ' . Tl('office') . ' can allocate it — you can see it because your '
                . Tl('office') . ' contracts it and will invoice it.';
            flash($msg, 'error');
            redirect('/call?id=' . (int)$call['id']);
        }
        //  Owner, 29 Nov 2026 (Q-1 "Yes"): an inspection call worth ₹0 — no unit rate and
        //  no value on it — is not allocated. A deputation already allocated is untouched.
        if ($call && !$job && function_exists('call_value_missing') && call_value_missing($call)) {
            flash(call_value_missing_msg($call), 'error');
            redirect('/call?id=' . (int)$call['id']);
        }
        if ($method === 'POST') {
            $b = $_POST;
            // A job that ran out of time is fixed as it stands. Documents can
            // still be uploaded; figures cannot be rewritten weeks later.
            if ($job && ($why = job_lock_block($job)) !== '') { flash($why, 'error'); redirect('/job?id=' . $job['id']); }
            // Allocation must name WHO does the work — an internal inspector /
            // engineer (any staff kind) or a sub-contracting agency. Allowing a
            // job to be raised with nobody on it left calls "allocated" to no one.
            if (empty($b['inspector_id']) && empty($b['subcon_id'])) {
                // Field-finding #11 — on a re-render, land on the field that failed (the who-carries-it-out
                // picker on the Engineer tab), not the first tab. `error_field` tells the form which field
                // to open its tab on and focus.
                view('ops/job_form', array_merge(call_job_form_vars($job, $call),
                    ['error' => 'Choose who will carry out this ' . Tl('job') . ' — an inspector / engineer, or a '
                              . 'sub-contracting agency — before it can be allocated.',
                     'error_field' => 'inspector_id']));
                return;
            }
            $fields = job_save_fields();
            // As with calls: keep only columns that exist, so a partially-uploaded
            // jobs table degrades gracefully instead of crashing the allocation.
            if (function_exists('existing_columns_only')) $fields = existing_columns_only('jobs', $fields);
            // deliverables come as a checkbox array -> stored as CSV of codes
            $deliverables = implode(',', array_filter((array)($b['deliverables'] ?? [])));
            // §svc — the service line drives the report format on the job too.
            // Prefer what was posted; else carry the call/job's service line and
            // allocate the format(s) it owes when none were ticked by hand.
            $svcCode = trim((string)($b['service_code'] ?? ($job['service_code'] ?? ($call['service_code'] ?? ''))));
            if (function_exists('svc_report_codes') && $svcCode !== '' && trim($deliverables) === '') {
                $svcCodes = svc_report_codes($svcCode, (int)($call['client_id'] ?? 0));
                if ($svcCodes) $deliverables = implode(',', $svcCodes);
            }
            // Same shape for the chargeable headings. If the allocate form did
            // not post them at all, the call's agreement stands — never blank
            // them by accident, because blanking removes the bill requirement.
            $b['chargeable_heads'] = array_key_exists('chargeable_heads', $b)
                ? chargeable_heads_from_post($b['chargeable_heads'])
                : (string)($job['chargeable_heads'] ?? $call['chargeable_heads'] ?? '');
            // §when — the actual date is the only one chosen here; the end date
            // and the visit list follow from it and the shape of the engagement.
            // Move the actual date and the end date moves with it, which is the
            // whole reason the coordinator is not typing three dates by hand.
            $b['engagement_type'] = (string)($b['engagement_type'] ?? '')
                ?: (string)($call['engagement_type'] ?? 'SINGLE');
            if (!isset(ENGAGEMENT_TYPES[$b['engagement_type']])) $b['engagement_type'] = 'SINGLE';
            foreach (['days_count', 'months_count', 'pattern_kind', 'pattern_n', 'schedule_end_date'] as $k)
                if (($b[$k] ?? '') === '') $b[$k] = $call[$k] ?? '';
            $b['schedule_weekdays'] = implode(',', array_values(array_filter(array_map('intval',
                (array)($b['schedule_weekdays'] ?? [])))))
                ?: (string)($call['schedule_weekdays'] ?? '');
            $b['inspection_dates'] = implode(',', call_dates_parse(implode(',', (array)($b['inspection_dates'] ?? []))));
            if ($b['inspection_dates'] === '') $b['inspection_dates'] = (string)($call['inspection_dates'] ?? '');
            //  Owner, 4 Dec 2026: the Sundays / holidays ticked to be worked come from the drawn
            //  date panel (force_dates_seen). A Save before it loaded keeps the saved ticks —
            //  the deputation's own, or on a new allocation the call's.
            if (empty($b['force_dates_seen'])) $b['force_dates'] = call_dates_parse((string)(($job['force_dates'] ?? '') ?: ($job ? '' : ($call['force_dates'] ?? ''))));
            $b['force_dates'] = implode(',', call_dates_parse(implode(',', (array)($b['force_dates'] ?? []))));
            if (!isset(MANMONTH_BASES[(string)($b['manmonth_basis'] ?? '')]))
                $b['manmonth_basis'] = (string)($call['manmonth_basis'] ?? '');
            if (($b['manmonth_min_days'] ?? '') === '') $b['manmonth_min_days'] = (int)($call['manmonth_min_days'] ?? 0);
            $jExecForDates = ($b['executing_office_id'] ?? '') !== ''
                ? (int)$b['executing_office_id'] : (int)($call['executing_office_id'] ?? 0);
            $start = ($b['scheduled_date'] ?? '') ?: ($call['inspection_required_date'] ?? '');
            //  Deputation changes (owner, 4 Dec 2026): an extension, an early end and a suspension
            //  made on the Plan & changes card stay in force through an ordinary save — the
            //  dates are worked out with them, never back to the plan before the change.
            if ($job) {
                $b['_job_id'] = (int)$job['id'];
                foreach (['extend_until', 'billing_stop_on', 'billing_charge_suspension'] as $dk) $b[$dk] = $job[$dk] ?? '';
                //  A visit-days deputation keeps its own planned days unless the list was edited here.
                $b['plan_dates'] = ($b['engagement_type'] === 'MULTIPLE' && $b['inspection_dates'] === (string)($job['inspection_dates'] ?? '')) ? (string)($job['plan_dates'] ?? '') : '';
            }
            $jr = sched_resolve($b, $jExecForDates ?: null, $start ?: null, (int)($call['client_id'] ?? 0) ?: null);
            $jdates = $jr['dates'];
            //  The length of a deputation another office holds the contract for is changed by that
            //  office (extend / end early); the executing office asks for it on the card.
            if ($job && function_exists('dc_length_change_block') && ($dcErr = dc_length_change_block($job, $call, $jdates)) !== '') {
                flash($dcErr, 'error'); redirect('/job?id=' . (int)$job['id']);
            }
            $b['inspection_dates'] = implode(',', $jdates);
            if ($jdates) {
                $b['scheduled_date'] = $jdates[0];
                $b['inspection_start_date'] = $jdates[0];
                $b['inspection_end_date'] = count($jdates) > 1 ? end($jdates) : $jdates[0];
            }
            // §b.iv — the inter-office credit only exists when one office holds
            // the order and another does the work. On a job both ends of which
            // are the same office there is no credit to expect, and demanding a
            // figure greater than zero stopped the allocation dead: the button
            // did nothing, because the only thing wrong was a box that should
            // never have been asked for. Revenue for a same-office job is what
            // the client is billed, which the call already carries.
            $jMng = ($call['contracting_office_id'] ?? null) ?: ($call['ibo_office_id'] ?? null);
            $jExe = ($b['executing_office_id'] ?? '') !== '' ? (int)$b['executing_office_id'] : ($call['executing_office_id'] ?? null);
            $jCross = $jExe && $jMng && (int)$jMng !== (int)$jExe;
            // What the client is charged comes off the order or the quotation
            // via the call, and rides on the job from here on.
            $b['contracting_office_id'] = $jMng ?: null;
            //  Owner, 2 Dec 2026 (answers 2 and 3): on a call another office holds, the office
            //  carrying it out sees only its inter-office credit (job_commercial_view(), the rule the
            //  deputation page already follows). So from that office the save never changes the
            //  quotation link or types a client price: the quotation stays the call's / deputation's,
            //  and the client invoice value is either worked out by the system (rate × man-days, as
            //  always) or kept as the contracting office left it.
            $jComm = function_exists('job_commercial_view') ? job_commercial_view(['id' => (int)($job['id'] ?? 0), 'call_id' => (int)($call['id'] ?? 0),
                         'executing_office_id' => $jExe, 'contracting_office_id' => $jMng, 'invoice_value' => $job['invoice_value'] ?? 0]) : 'FULL';
            if ($jComm === 'CREDIT_ONLY') {
                $b['quotation_id'] = (($job['quotation_id'] ?? null) ?: ($call['quotation_id'] ?? null)) ?: null;
                if (($b['invoice_value_auto'] ?? '1') === '0') $b['invoice_value'] = $job ? ($job['invoice_value'] ?? 0) : ($call['billable_value'] ?? 0);
            }
            // §price — the man-days are the quantity. A deputation of six days
            // against a per-day rate is worth six days, not the one the call was
            // priced at when it was still a single visit. Recomputed here as
            // well as in the browser, because a figure that only exists if
            // JavaScript ran is a figure that will one day be wrong.
            $invAuto = ($b['invoice_value_auto'] ?? '1') !== '0';
            $unitRate = (float)($call['billable_rate'] ?? 0);
            //  Owner, 29 Nov 2026 (third message): HALF man-day only when the client's
            //  order, the quotation or the contract's quotation sells a "Half man-day"
            //  at its own price; that price is kept on the deputation. Full man-day can
            //  always be chosen. Without a half price the hours only book the engineer.
            $halfP = null;
            //  HM-05 (owner, 2 Dec 2026): the call's own quotation line decides full / half.
            if (function_exists('call_line_day_unit') && ($lineDu = call_line_day_unit($call)[0]) !== '') $b['day_unit'] = $lineDu;
            if (strtoupper(trim((string)($b['day_unit'] ?? ''))) === 'HALF') {
                $halfP = function_exists('call_half_day_price') ? call_half_day_price($call) : null;
                if (!$halfP) {
                    view('ops/job_form', array_merge(call_job_form_vars($job, $call), ['error' => 'Half man-day can be billed only when the '
                        . Tl('client') . '\'s order, the quotation or the contract has a "Half man-day" line with its price — this '
                        . Tl('call') . ' has none, so the day is billed as a full man-day. Choose "Full man-day", or add a Half man-day line to the quotation first. '
                        . 'The hours still book the ' . Tl('engineer') . '\'s day.', 'errorFields' => ['day_unit']]));
                    return;
                }
            }
            $b['half_day_rate'] = $halfP ? (float)$halfP['rate'] : 0;
            //  Owner, 4 Dec 2026: Full day / Day / Night.
            if (function_exists('sp_shift')) $b['shift'] = sp_shift($b);
            $mdQty = (float)($b['mandays'] ?? 0);
            $mdTyped = $mdQty > 0;
            //  A half man-day deputation counts each visit day as 0.5 man-day (owner, 29 Nov 2026).
            if ($mdQty <= 0) $mdQty = max(1, count($jdates)) * (function_exists('job_day_factor') ? job_day_factor($b) : 1);
            //  Special-day rates (owner, 4 Dec 2026): on a per-day price each night / Sunday / holiday
            //  counts at its multiplier (the higher one when two apply). $mdQty stays the real days.
            $spRow = $job ? array_merge($job, $b) : $b;
            $spOff = (int)($jExecForDates ?? 0) ?: null;
            $spCl = function_exists('sp_job_mults') ? sp_job_mults($job ? $spRow : [], 'client', $call) : null;
            $spCr = function_exists('sp_job_mults') ? sp_job_mults($job ? $spRow : [], 'credit', $call) : null;
            if (!$job && function_exists('sp_call_mults')) { $spCl = sp_call_mults($call, 'client'); $spCr = sp_call_mults($call, 'credit'); }
            $spF = function_exists('job_day_factor') ? job_day_factor($b) : 1;
            $mdW  = (!$mdTyped && $spCl && $jdates) ? sp_weighted_days($jdates, $b['shift'] ?? '', $spOff, $spCl, $spF) : $mdQty;
            $mdWc = (!$mdTyped && $spCr && $jdates) ? sp_weighted_days($jdates, $b['shift'] ?? '', $spOff, $spCr, $spF) : $mdQty;
            //  CR-02 (owner, 3 Dec 2026): the client price is counted in its own unit. Per man-day →
            //  the man-days; per man-month → the man-months (claimable on a posting, else the
            //  man-days ÷ the days of a man-month in force — answer 2 B). Never "3 months = 3 days".
            $jClient = (int)($call['client_id'] ?? 0) ?: null;
            $jBasis = strtoupper(trim((string)($call['billable_basis'] ?? '')));
            $jMmUnits = function () use ($b, $jr, $jClient, $mdQty) {
                if ((float)($b['mandays'] ?? 0) > 0) return round($mdQty / max(1, (int)manmonth_rule($b, $jClient)['min_days']), 4);
                return sched_manmonth_units($jr, $b, $jClient);
            };
            $jUnits = $jBasis === 'MANMONTH' ? $jMmUnits() : $mdW;
            if ($invAuto && $halfP) {
                //  Half days × the half man-day price (2 half days = 2 × ₹4,500, not 1 × ₹8,000).
                $b['invoice_value'] = round((float)$halfP['rate'] * ($mdW / 0.5), 2);
            } elseif ($invAuto && $unitRate > 0) {
                $b['invoice_value'] = round($unitRate * $jUnits, 2);
            } elseif (($b['invoice_value'] ?? '') === '') {
                $b['invoice_value'] = (float)($call['billable_value'] ?? 0);
            }
            //  An engineer added in addition that the contracting office said not to charge the
            //  client for (owner, 4 Dec 2026, 2 A) stays at no client value, whatever is posted.
            if ($job && !empty($job['extra_of_job_id']) && empty($job['extra_charged'])) $b['invoice_value'] = 0;
            // The credit is priced per man-day off the same man-days.
            if (($b['credit_rate'] ?? '') === '') $b['credit_rate'] = (float)($call['credit_rate'] ?? 0);
            //  CR-02 — per man-day × the man-days, per man-month × the man-months; a typed-over
            //  total stands only with the reason why (answer 1 B), kept on the deputation and in History.
            //  CR-03 — once the two offices have agreed the credit on the call, every deputation takes
            //  the agreed basis and rate; its total is the rate × its own real days, never typed over.
            if ($jCross && function_exists('credit_is_agreed') && credit_is_agreed($call) && credit_per_unit($call)) {
                $b['credit_type'] = (string)$call['credit_type']; $b['credit_rate'] = (string)$call['credit_rate'];
                $b['expected_credit_auto'] = '1'; $b['credit_override_reason'] = '';
            }
            if ($jCross) {
                $jCt = strtoupper(trim((string)($b['credit_type'] ?? '')));
                $jCrUnits = $jCt === 'MANMONTH' ? ($jBasis === 'MANMONTH' ? $jUnits : $jMmUnits()) : $mdWc;
                $jCrErr = credit_work_out($b, $jCrUnits);
                if ($jCrErr !== '') {
                    view('ops/job_form', array_merge(call_job_form_vars($job, $call), ['error' => $jCrErr, 'errorFields' => ['credit_override_reason']]));
                    return;
                }
            }
            if (!$jCross) { $b['credit_rate'] = 0; $b['credit_override_reason'] = ''; }
            if ($jCross && (($b['expected_credit'] ?? '') === '' || (float)$b['expected_credit'] <= 0)) {
                view('ops/job_form', array_merge(call_job_form_vars($job, $call),
                    ['error' => 'This ' . Tl('job') . ' is executed by a different ' . Tl('office')
                              . ' from the one holding the order, so the credit to the executing '
                              . Tl('office') . ' has to be stated before it is allocated.']));
                return;
            }
            if (!$jCross) {
                // One branch both holds the order and does the work. There is no
                // credit passing between offices, and a leftover figure in that
                // column would be counted as though there were.
                $b['expected_credit'] = 0;
                $b['credit_direction'] = '';
            }
            // ---- Specialist rules, if a pack is installed --------------------
            //
            // These used to be four hard calls into ISO/IEC 17020 modules. That
            // was right while this served one inspection body and wrong the
            // moment it became a product: a trading company allocating a
            // delivery must not meet a competence gate. The rules did not
            // change and did not soften — they moved behind a hook, and the
            // inspection pack registers them. No pack, no gate.
            //
            // Overrides still work the same way: a manager may proceed by
            // stating why, and the reason stays on the record, because refusing
            // outright teaches people to falsify the underlying document.
            $b['cert_override_note']    = trim((string)($b['cert_override_note'] ?? ''));
            $b['sitedoc_override_note'] = trim((string)($b['sitedoc_override_note'] ?? ''));
            if (!empty($b['inspector_id']) && function_exists('pack_fire')) {
                $onDate = function_exists('competence_job_date') ? competence_job_date($b, $call) : date('Y-m-d');
                $res = pack_fire('work.assign', [
                    'person_id'   => (int)$b['inspector_id'],
                    'partner_id'  => (int)($call['client_id'] ?? 0),
                    'vendor_id'   => (int)($call['vendor_id'] ?? 0),
                    'site_id'     => (int)($call['site_address_id'] ?? 0),
                    'work_type'   => (string)($b['inspection_type'] ?? $call['inspection_type'] ?? ''),
                    'activity_id' => (int)($b['activity_id'] ?? $call['activity_id'] ?? 0),
                    'on_date'     => $onDate,
                ]);
                $canOverride = function_exists('competence_can_override') && competence_can_override();
                foreach ($res['block'] as $blk) {
                    $why      = is_array($blk) ? (string)$blk['why'] : (string)$blk;
                    $field    = is_array($blk) ? (string)($blk['override'] ?? '') : '';
                    // The column recording WHO allowed it is cert_override_by,
                    // not cert_override_note_by — appending to the field name
                    // silently wrote a column that does not exist, so the
                    // override was kept with nobody's name against it. Which is
                    // the one thing an override must never be.
                    $byField  = preg_replace('/_note$/', '_by', $field);
                    $excused  = $field !== '' && trim((string)($b[$field] ?? '')) !== '' && $canOverride;
                    if ($excused) { $b[$byField] = user_name(current_user()); continue; }
                    $vars = array_merge(call_job_form_vars($job, $call), ['error' => $why
                        . ($field !== ''
                            ? ($canOverride
                                ? ' To go ahead anyway, state the reason in the box below.'
                                : ' A manager can allow it with a recorded reason.')
                            : ' Put somebody else on the work, or put the record right first.')]);
                    // Tell the form which override box to show, if any.
                    if ($field === 'cert_override_note')    $vars['certBlock']    = $why;
                    if ($field === 'sitedoc_override_note') $vars['siteDocBlock'] = $why;
                    view('ops/job_form', $vars);
                    return;
                }
                // Nothing to excuse — do not keep a reason for a gate that did
                // not fire, or the record claims a decision nobody made.
                foreach (['cert_override_note', 'sitedoc_override_note'] as $f) {
                    $fb = preg_replace('/_note$/', '_by', $f);
                    if (trim((string)($b[$f] ?? '')) !== '' && empty($b[$fb])) { $b[$f] = ''; $b[$fb] = ''; }
                }
                if ($res['warn'])
                    flash('Worth checking before they travel: ' . implode('; ', $res['warn']) . '.', 'warning');
            }
            // Who confirmed there was nothing to declare on THIS deputation.
            if (!empty($b['impartiality_ok'])) {
                $b['impartiality_ok'] = 1;
                $b['impartiality_by'] = user_name(current_user());
                $b['impartiality_at'] = date('c');
            } else {
                $b['impartiality_ok'] = 0;
                $b['impartiality_by'] = ''; $b['impartiality_at'] = '';
            }
            // ---- Double-booking guard (#2) ----------------------------------
            // Availability was always shown on this form (busy pills, a clash
            // count); now a clash on one of the job's own dates is a soft stop,
            // not just a hint — the same shape as the competence and site-document
            // overrides above. A manager may still go ahead by saying why, and the
            // reason is kept against the job. Nobody without that permission can
            // double-book. This is core (not a pack): two deputations on one
            // person on one day is wrong whatever the trade.
            //  Hours a day on this deputation (blank = the whole day) and how the day is counted.
            $b['day_unit'] = in_array(strtoupper((string)($b['day_unit'] ?? '')), ['FULL', 'HALF'], true) ? strtoupper((string)$b['day_unit']) : '';
            $dhRaw = trim((string)($b['day_hours'] ?? ''));
            if ($dhRaw !== '' && function_exists('day_book_hours_max') && ((float)$dhRaw <= 0 || (float)$dhRaw > day_book_hours_max())) {
                view('ops/job_form', array_merge(call_job_form_vars($job, $call), ['error' => 'Hours on site each day must be more than 0 and at most '
                    . hrs_txt(day_book_hours_max()) . ' — or leave the box empty for the whole day.', 'errorFields' => ['day_hours']]));
                return;
            }
            //  AL-10 (b), owner answer "A" (2 Dec 2026): a person marked "Back office — never sent
            //  to site" cannot be put on a deputation (the one already on it may stay).
            if (!empty($b['inspector_id']) && (int)$b['inspector_id'] !== (int)($job['inspector_id'] ?? 0)
                && !team_role_deputable((string)ops_val("SELECT COALESCE(team_role,'FIELD') FROM inspectors WHERE id=?", [(int)$b['inspector_id']]))) {
                $who = (string)ops_val("SELECT name FROM inspectors WHERE id=?", [(int)$b['inspector_id']]);
                view('ops/job_form', array_merge(call_job_form_vars($job, $call), ['error' => ($who ?: 'This person') . ' is marked "Back office — never sent to site" on their team record, so they cannot be allocated. '
                    . 'Pick ' . Tla('engineer') . ' who goes to site — or change their type on the team record if that is wrong.', 'errorFields' => ['inspector_id']]));
                return;
            }
            //  Owner, 2 Dec 2026 (cross-office): another office's engineer only with the admin-given
            //  right 'ops.engineer.all_offices' (the person already on the deputation may stay).
            if (!empty($b['inspector_id']) && (int)$b['inspector_id'] !== (int)($job['inspector_id'] ?? 0) && !can_see_other_office_engineers()
                && inspector_is_other_office((int)$b['inspector_id'], job_exec_office_for($job, $call, $b['executing_office_id'] ?? null))) {
                $whoR = ops_one("SELECT i.name, o.name office FROM inspectors i LEFT JOIN offices o ON o.id=i.home_office_id WHERE i.id=?", [(int)$b['inspector_id']]);
                $who = $whoR ? ($whoR['name'] . ' (' . ($whoR['office'] ?: 'another office') . ')') : '';
                view('ops/job_form', array_merge(call_job_form_vars($job, $call), ['error' => ($who ?: 'This person') . ' belongs to another office. '
                    . 'An office deputes its own ' . Tlp('engineer') . ' — deputing another office\'s needs the right "See and depute other offices\' ' . Tlp('engineer') . '", which the admin gives.', 'errorFields' => ['inspector_id']]));
                return;
            }
            //  Owner, 2 Dec 2026 (answer "B"): a deputation dated BEFORE today is allowed — the visit
            //  may really have happened on a phone instruction — but only with the reason it is
            //  entered late, and that reason goes into History with who entered it and when.
            $lateReason = trim((string)($b['late_reason'] ?? ''));
            $lateDates = array_values(array_filter($jdates, fn($d) => $d < date('Y-m-d')));
            $datesChanged = !$job || implode(',', $jdates) !== (string)($job['inspection_dates'] ?? '');
            if ($lateDates && $datesChanged && $lateReason === '') {
                view('ops/job_form', array_merge(call_job_form_vars($job, $call), ['error' => 'The date ' . implode(', ', array_map('fdate', $lateDates))
                    . (count($lateDates) > 1 ? ' are' : ' is') . ' before today. Say why this is entered late (for example: visit done on 30 Nov on the client\'s phone instruction) in the box "Why is this entered late?".',
                    'errorFields' => ['late_reason'], 'lateDates' => $lateDates]));
                return;
            }
            if (!$lateDates || !$datesChanged) $lateReason = '';
            $b['dblbook_override_note'] = trim((string)($b['dblbook_override_note'] ?? ''));
            if (!empty($b['inspector_id']) && !empty($jdates)) {
                //  Owner, 29 Nov 2026 — one, two or three calls a day, the hours of all of
                //  them together never above the day's limit. A deputation with no hours
                //  typed takes the whole day, so two of those still clash as before.
                $myHrs = function_exists('job_day_hours') ? job_day_hours($b) : 8;
                //  Owner, 6 Dec 2026: a leave day is never allocated — not even with the
                //  double-booking override below, which is for a busy day, not a day off.
                //  The day-by-day plan may put another engineer on some days — each day is checked
                //  for the person who will actually be on site that day.
                $dayWho = [];
                foreach ($jdates as $d) $dayWho[$d] = (int)$b['inspector_id'];
                foreach ((array)($_POST['visit_inspector'] ?? []) as $d => $iid)
                    if (isset($dayWho[(string)$d]) && (int)$iid) $dayWho[(string)$d] = (int)$iid;
                $onLeave = [];
                if (function_exists('inspector_leave_on')) foreach ($dayWho as $d => $iid) if (inspector_leave_on($iid, $d) !== '') $onLeave[$iid][] = $d;
                if ($onLeave) {
                    $parts = [];
                    foreach ($onLeave as $iid => $ds) $parts[] = ((string)ops_val("SELECT name FROM inspectors WHERE id=?", [(int)$iid]) ?: ucfirst(Tl('engineer'))) . ' is on leave on ' . implode(', ', array_map('fdate', $ds));
                    view('ops/job_form', array_merge(call_job_form_vars($job, $call), ['error' => implode('; ', $parts) . ' — pick another ' . Tl('engineer') . ' or another date.', 'errorFields' => ['inspector_id']]));
                    return;
                }
                $clash = []; $clashWhy = [];
                foreach ($jdates as $d) {
                    $why = function_exists('inspector_day_fits') ? inspector_day_fits((int)$b['inspector_id'], $d, $myHrs, (int)($job['id'] ?? 0), (string)($b['shift'] ?? '')) : '';
                    if ($why !== '') { $clash[] = $d; $clashWhy[] = $d . ': ' . $why; }
                }
                if ($clash) {
                    $canOv = function_exists('competence_can_override') && competence_can_override();
                    if ($b['dblbook_override_note'] !== '' && $canOv) {
                        $b['dblbook_override_by'] = user_name(current_user());
                    } else {
                        $who = ops_val("SELECT name FROM inspectors WHERE id=?", [(int)$b['inspector_id']]);
                        $why = ($who ?: ucfirst(Tl('engineer'))) . ' is already booked on ' . implode(', ', $clash) . ' — ' . implode('; ', $clashWhy) . '.';
                        $vars = array_merge(call_job_form_vars($job, $call), ['error' => $why
                            . ($canOv ? ' To go ahead anyway, state the reason in the box below.'
                                      : ' Pick ' . Tla('engineer') . ' who is free, or change the dates.')]);
                        if ($canOv) $vars['dblBookBlock'] = $why;
                        view('ops/job_form', $vars);
                        return;
                    }
                } elseif ($b['dblbook_override_note'] !== '' && empty($b['dblbook_override_by'])) {
                    // No clash — do not keep a reason for a gate that did not fire.
                    $b['dblbook_override_note'] = ''; $b['dblbook_override_by'] = '';
                }
            } elseif ($b['dblbook_override_note'] !== '' && empty($b['dblbook_override_by'])) {
                $b['dblbook_override_note'] = ''; $b['dblbook_override_by'] = '';
            }
            // The contract number comes down the chain and the register fills
            // itself, so nothing has to be chosen from a list that may be empty.
            $cn = contract_number_for($job ?: [], $call, (int)($b['quotation_id'] ?? 0));
            if ($cn !== '') {
                $b['contract_number'] = $cn;
                $ref = contract_ref_ensure($call['client_id'] ?? 0, $cn, (int)($b['quotation_id'] ?? 0));
                if ($ref) $b['boss_id'] = $ref;
            }
            // Contract cover: putting an engineer on site against an expired
            // contract, or one whose quantity is used up, is refused here. This is
            // the last point before it costs money, so it is the right gate — and
            // an existing job can still be corrected, only new work is stopped.
            $gateQid = (int)($b['quotation_id'] ?? 0) ?: (int)($call['quotation_id'] ?? 0);
            $gate = (!$job && $gateQid && function_exists('contract_gate')) ? contract_gate($gateQid, $call) : null;   // K — the call's own contract
            if ($gate && !$gate['allowed']) {
                view('ops/job_form', array_merge(call_job_form_vars($job, $call), [
                    'error' => $gate['reason'] . ' ' . ($gate['pending']
                        ? 'An exception has been requested and is ' . strtolower(OVERRIDE_STATUS[$gate['pending']['status']] ?? 'pending') . '.'
                        : 'Ask for an exception from the ' . Tl('call') . ' before allocating.'),
                    'gate' => $gate]));
                return;
            }
            if ($job) {
                // R9 — refuse the save if someone else changed this job since it was opened.
                if (($stale = stale_edit_block('jobs', $job['id'], $b['row_version'] ?? '')) !== '') {
                    view('ops/job_form', array_merge(call_job_form_vars($job, $call), ['error' => $stale]));
                    return;
                }
                $set = implode(',', array_map(fn($f)=>"$f=?", $fields));
                $vals = array_map(fn($f)=> nzc($f, $b[$f] ?? ''), $fields); $vals[] = $job['id'];
                $pdo->prepare("UPDATE jobs SET $set WHERE id=?")->execute($vals);
                $pdo->prepare("UPDATE jobs SET deliverables=? WHERE id=?")->execute([$deliverables, $job['id']]);
                touch_row_version('jobs', $job['id']);
                $jobId = $job['id'];
                credit_override_log('job', (int)$jobId, $b, $job);   // CR-02
                flash("Job {$job['job_code']} updated.");
            } else {
                $code = ops_next_code('jobs', 'job_code', 'JOB');
                $cols = array_merge(['job_code','call_id'], $fields, ['deliverables','created_by','created_at']);
                $vals = array_merge([$code, $call['id']], array_map(fn($f)=> nzc($f, $b[$f] ?? ''), $fields), [$deliverables, user_name(current_user()), date('c')]);
                $ph = implode(',', array_fill(0, count($cols), '?'));
                $pdo->prepare("INSERT INTO jobs (" . implode(',', $cols) . ") VALUES ($ph)")->execute($vals);
                $jobId = $pdo->lastInsertId();
                credit_override_log('job', (int)$jobId, $b);   // CR-02
                // §a.ix — stamp when the engineer was put on it, so the register can
                // show received -> forwarded -> allocated as three real lead times.
                $pdo->prepare("UPDATE calls SET status='ALLOCATED', allocated_at=? WHERE id=?")->execute([date('c'), $call['id']]);
                // An exception is spent when work is actually booked against it,
                // not when it is granted — that is what makes "allowed for 2
                // allocations" mean anything.
                if ($gate && !empty($gate['override'])) override_consume($gate['override']);
                flash("$code allocated."
                    . ($gate && !empty($gate['override']) ? ' One granted contract exception was used.' : ''));
            }
            if ($lateReason !== '') {
                try { act_log('JOB', (int)$jobId, 'SYSTEM', 'Entered late — dated ' . implode(', ', array_map('fdate', $lateDates)) . ', entered ' . fdate(date('Y-m-d')) . ' by ' . user_name(current_user()),
                              ['auto' => 1, 'body' => 'Why entered late: ' . $lateReason]); } catch (Throwable $e) {}
            }
            custom_save('job', $jobId, $b);
            //  Owner, 4 Dec 2026: the call's special-day figures are copied on to the deputation.
            if (function_exists('sp_stamp_job')) sp_stamp_job((int)$jobId, $call);
            //  A visit-days deputation whose list was edited here: that list is now its plan.
            if ($job && array_key_exists('plan_dates', $b) && (string)($job['plan_dates'] ?? '') !== (string)$b['plan_dates'])
                $pdo->prepare("UPDATE jobs SET plan_dates=? WHERE id=?")->execute([(string)$b['plan_dates'], (int)$jobId]);
            // One row per visit, so a multi-date deputation can carry a different
            // engineer on different days and the availability board is real.
            $perDate = [];
            foreach ((array)($_POST['visit_inspector'] ?? []) as $d => $iid)
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$d) && (int)$iid) $perDate[$d] = (int)$iid;
            job_visits_sync($jobId, (int)($b['inspector_id'] ?? 0), $perDate);
            // inherit advance / report-vs-payment conditions from a linked quotation
            if (function_exists('crm_apply_quote_to_job')) crm_apply_quote_to_job($jobId);
            // consume the linked PO line item by this job's man-days (new jobs only)
            if (!$job && $call && ($call['po_line_item_id'] ?? null)) {
                $jj0 = ops_one("SELECT * FROM jobs WHERE id=?", [$jobId]);
                $md = job_mandays($jj0);
                $pdo->prepare("UPDATE po_line_items SET consumed = consumed + ? WHERE id=?")->execute([$md, $call['po_line_item_id']]);
            }
            // comp-off if any inspection date is a Sunday
            ops_check_compoff($jobId);
            // assignment email when an inspector + schedule exist
            $jj = ops_one("SELECT * FROM jobs WHERE id=?", [$jobId]);
            if ($jj['inspector_id'] && $jj['scheduled_date']) {
                $mailSays = (string) send_assignment_email($jobId);
                if ($mailSays !== '') flash($mailSays, stripos($mailSays, 'NOT sent') !== false ? 'warning' : 'success');
            }
            // §WO-4 — days split across engineers: e-mail each the dates that are
            // theirs (the main inspector already got the full assignment above).
            if (!empty($perDate) && function_exists('send_per_date_assignment_emails')) {
                $others = array_values(array_unique(array_filter(array_map('intval', $perDate),
                    fn($iid) => $iid && $iid !== (int)$jj['inspector_id'])));
                if ($others) send_per_date_assignment_emails($jobId, $others);
            }
            //  Combined visit (owner, 5–6 Dec 2026): other calls at this vendor were ticked, or this was
            //  one of them — tie it to the visit and open the next call's form, the engineer chosen.
            if (!$job && function_exists('visit_after_allocate')) { $vNext = ''; try { $vNext = (string) visit_after_allocate((int)$jobId, $call, $_POST); } catch (Throwable $e) {} if ($vNext !== '') redirect($vNext); }
            redirect('/job?id=' . $jobId);
        }
        // Show the contract position before anything is typed, so a coordinator
        // is not filling a form that will be refused on submit.
        $gq = (int)($call['quotation_id'] ?? 0);
        view('ops/job_form', array_merge(call_job_form_vars($job, $call),
            ['gate' => (!$job && $gq && function_exists('contract_gate')) ? contract_gate($gq, $call) : null]));
        return;
    }
    if ($route === 'job-advance' && $method === 'POST') {
        ops_require(job_dayactions_can() || can('data.credit') || can('finance.reconcile'), 'Recording the advance needs the "Close a visit day" tick (or credit / reconciliation rights).');
        $job = ops_one("SELECT * FROM jobs WHERE id=?", [(int)($_GET['id'] ?? 0)]);
        if (!$job) { http_response_code(404); view('notfound'); return; }
        if (($why = job_lock_block($job)) !== '') { flash($why, 'error'); redirect('/job?id=' . $job['id']); }
        $pdo->prepare("UPDATE jobs SET adv_received=? WHERE id=?")->execute([!empty($_POST['adv_received']) ? 1 : 0, $job['id']]);
        flash(!empty($_POST['adv_received']) ? 'Advance marked received — scheduling can proceed.' : 'Advance marked NOT received.');
        redirect('/job?id=' . $job['id']);
    }
    if ($route === 'job-invoice') {
        ops_require(job_invoice_record_can(), 'Only Finance records an invoice or payment on a ' . Tl('job') . '.');
        $job = ops_one("SELECT * FROM jobs WHERE id=?", [(int)($_GET['id'] ?? 0)]);
        if (!$job) { http_response_code(404); view('notfound'); return; }
        job_scope_require($job, 'record an invoice or payment on');
        if ($method === 'POST') {
            $b = $_POST;
            //  XC-05 / C2 (owner, 5 Dec 2026): "credit received" is no longer ticked by hand — the
            //  credit books by itself with the invoice (here: with the hand-recorded one).
            $pdo->prepare("UPDATE jobs SET invoice_raised=?, invoice_number=?, invoice_date=?, invoice_due_date=?, invoice_amount=?,
                payment_received=?, payment_date=?, payment_amount=? WHERE id=?")
                ->execute([
                    !empty($b['invoice_raised']) ? 1 : 0, $b['invoice_number'] ?? '', $b['invoice_date'] ?? '', $b['invoice_due_date'] ?? '',
                    num($b['invoice_amount'] ?? ''), !empty($b['payment_received']) ? 1 : 0, $b['payment_date'] ?? '', num($b['payment_amount'] ?? ''),
                    $job['id']]);
            if (function_exists('ioc_sync_hand')) { try { ioc_sync_hand((int)$job['id']); } catch (Throwable $e) {} }
            flash('Invoice / payment updated.');
            redirect('/job?id=' . $job['id']);
        }
        redirect('/job?id=' . $job['id']);
    }
    // One click from a closed job to a real GST invoice in the Money module — the
    // amount comes straight off the job's quote/call figures (books_line_add reads
    // billable_rate/qty/value), so nobody re-keys it (#4 / #5).
    if ($route === 'job-bill' && $method === 'POST') {
        ops_require(can('finance.reconcile') || can('mod.invoicing.view') || is_master_of(['invoicing','reconcile']), 'You cannot raise invoices.');
        $job = ops_one("SELECT * FROM jobs WHERE id=?", [(int)($_GET['id'] ?? 0)]);
        if (!$job) { http_response_code(404); view('notfound'); return; }
        job_scope_require($job, 'raise an invoice on');
        if (!function_exists('books_invoice_create')) { flash('The Money module is not enabled on this installation.', 'error'); redirect('/job?id=' . $job['id']); }
        // A job billed by its man-days / man-month periods is billed whenever units
        // are DUE under its contract (month end, report issue, closure …) — not only
        // after closure — and may be billed many times, once per unit.
        $byUnits = function_exists('billunit_job') && ($bj = billunit_job((int)$job['id'])) && billunit_basis($bj) !== '' && !billunit_job_billed_whole((int)$job['id']);
        if (!$byUnits && empty($job['closed_flag'])) { flash('Close the ' . Tl('job') . ' before raising its invoice.', 'error'); redirect('/job?id=' . $job['id']); }
        // §33 — when the installation runs a strict invoice gate, a failing readiness
        // check (report not issued, release not accepted, …) blocks billing. Advisory
        // by default: with the gate off this is a no-op and the readiness panel just informs.
        if (function_exists('invoice_readiness_block') && ($why = invoice_readiness_block($job, $byUnits)) !== '') { flash($why, 'error'); redirect('/job?id=' . $job['id']); }
        // Already invoiced? Open THAT invoice instead of raising a second, empty one.
        // Pressing the button again used to create a fresh invoice whose job line was
        // then refused (a job bills once), leaving a blank draft — which read as
        // "nothing carried forward". Now the button is idempotent.
        $existingInv = (int)(function_exists('books_try')
            ? books_try(fn() => ops_val("SELECT i.id FROM invoice_lines l JOIN invoices i ON i.id=l.invoice_id WHERE l.job_id=? AND i.status<>'CANCELLED' ORDER BY i.id DESC LIMIT 1", [(int)$job['id']]), 0)
            : 0);
        if ($byUnits) {
            // Unit-billed: reuse a DRAFT that already holds this job's units, else raise a new invoice.
            $existingInv = (int)books_try(fn() => ops_val("SELECT i.id FROM invoice_lines l JOIN invoices i ON i.id=l.invoice_id WHERE l.job_id=? AND i.status='DRAFT' ORDER BY i.id DESC LIMIT 1", [(int)$job['id']]), 0);
            if ($existingInv) {
                $r = billunit_add_job_units($existingInv, (int)$job['id']);
                flash($r['added'] ? $r['added'] . ' more due unit(s) added to the draft invoice already open for this ' . Tl('job') . '.' : 'The draft invoice for this ' . Tl('job') . ' is open — ' . $r['err'], $r['added'] ? 'success' : 'info');
                redirect('/invoice?id=' . $existingInv);
            }
        }
        if ($existingInv) {
            //  Owner, 27 Nov 2026 (BL-10): the real invoice number, and only the action that is possible —
            //  a draft can take another line; an issued invoice never changes (GST).
            $ex = books_try(fn() => ops_one("SELECT invoice_no, status FROM invoices WHERE id=?", [$existingInv]), null) ?: [];
            $exNo = trim((string)($ex['invoice_no'] ?? '')) !== '' ? (string)$ex['invoice_no'] : 'a draft invoice';
            flash(($ex['status'] ?? '') === 'DRAFT'
                ? 'This ' . Tl('job') . ' is already on ' . $exNo . ' (not issued yet) — opened it here. Add a line to it to bill anything more.'
                : 'This ' . Tl('job') . ' is already billed on invoice ' . $exNo . ' — opened it here. To charge more, start a + New invoice for the extra; to reduce it, raise a credit note.', 'info');
            redirect('/invoice?id=' . $existingInv);
        }
        $call = ops_one("SELECT * FROM calls WHERE id=?", [$job['call_id']]);
        $contractNo = (string)($job['contract_number'] ?? ($call['contract_number'] ?? ''));
        $inv = books_invoice_create([
            'partner_id'      => (int)($call['client_id'] ?? 0),
            'office_id'       => invoice_office_for($job, $call) ?: null,
            'sbu'             => (string)($job['sbu'] ?? ($call['sbu'] ?? '')),
            'contract_number' => $contractNo,
            'po_number'       => (string)($call['po_number'] ?? ''),
            'quotation_id'    => (int)($job['quotation_id'] ?? ($call['quotation_id'] ?? 0)),
            //  Billed where the inspection call says (owner, 29 Nov 2026) — chosen once, at the call.
            'billing_address_id' => ($call && function_exists('custid_call_location')) ? custid_call_location($call) : 0,
        ]);
        if (!empty($inv['err'])) { flash($inv['err'], 'error'); redirect('/job?id=' . $job['id']); }
        $invId = (int)$inv['id'];
        $addErr = books_line_add($invId, ['job_id' => $job['id']]);   // amount auto-derived from the quote/call (unit-billed: its due units)
        if ($addErr !== '') {
            // Nothing could go on it: drop the empty draft rather than leave a blank invoice behind.
            if ($byUnits && !books_lines($invId)) { books_try(fn() => db()->prepare("DELETE FROM invoices WHERE id=? AND status='DRAFT'")->execute([$invId]), null); flash($addErr, 'warning'); redirect('/job?id=' . $job['id']); }
            flash($addErr, 'warning');
        }
        flash('Draft invoice raised from ' . TH('job') . ' ' . $job['job_code'] . ' — the amount is filled from the ' . Tl('quote') . '. Review the line and issue it.');
        redirect('/invoice?id=' . $invId);
    }
    // A duplicate expense line, removed. New ones cannot be created any more, but
    // the copies already on file have to be clearable — a claim that reads double
    // is worse than one with a line missing.
    if ($route === 'expense-delete') {
        ops_require(job_dayactions_can() || can('finance.reconcile'),
            'Removing an expense line needs the "Close a visit day" tick (or credit reconciliation).');
        $row = ops_one("SELECT * FROM expenses WHERE id=?", [(int)($_GET['id'] ?? 0)]);
        if (!$row) { flash('That expense line no longer exists.', 'warning'); redirect('/jobs'); }
        job_scope_require(ops_one("SELECT * FROM jobs WHERE id=?", [(int)$row['job_id']]), 'remove an expense line on');
        $pdo->prepare("DELETE FROM expenses WHERE id=?")->execute([(int)$row['id']]);
        flash('Expense line removed.');
        redirect('/job?id=' . (int)$row['job_id']);
    }
    if ($route === 'job-close') {
        // Inspector (or coordinator) closes: report + expenses required
        $job = ops_one("SELECT * FROM jobs WHERE id=?", [(int)($_GET['id'] ?? 0)]);
        if (!$job) { http_response_code(404); view('notfound'); return; }
        // R2 — closing a job records days & expenses and LOCKS it (a financial
        // effect), so it is gated on the permission designed for it — ops.job.close —
        // not merely on holding the jobs module. Before this, the module gate let
        // anyone with mod.jobs.view close a job, so FINANCE, SBU_HEAD,
        // BRANCH_APP_MANAGER and ASST_MANAGER — none of whom hold ops.job.close —
        // could close one, and the permission was inert. The assigned engineer may
        // still close their OWN job (the owner bypass that unblocks the field flow);
        // everyone else needs ops.job.close (coordinators, branch / operation
        // managers) or master. Gated for GET and POST so the form is not even shown
        // to someone who cannot act on it.
        ops_require(is_master() || can('ops.job.close') || job_owned_by_me((int)$job['id']),
            'You do not have permission to close this ' . Tl('job') . '. Ask a coordinator.');
        if (!job_owned_by_me((int)$job['id'])) job_scope_require($job, 'close');
        // Field-finding #24 — a job closes ONCE. This guard covers BOTH the GET (so the close/expense form
        // never re-appears for a job that is already closed — the "it let me enter expenses again"
        // confusion) and the POST (so a re-post / back-and-resend / offline re-send never files a second set
        // of expenses against the same day's work). To change a closed job, edit its expenses below or
        // Reopen it (6 Dec 2026); the close button is hidden on every list/detail once closed, and this closes the
        // one door those buttons don't cover (a stale page, the back button, a bookmarked form, a 2nd tab).
        if (!empty($job['closed_flag'])) {
            flash(ucfirst(Tl('job')) . ' ' . $job['job_code'] . ' is already closed'
                . (!empty($job['closed_at']) ? ' (' . fdate(substr((string)$job['closed_at'], 0, 10)) . ')' : '')
                . '. Nothing was recorded twice. To correct the expenses, edit them on the '
                . Tl('job') . ' below; to reopen it, a manager uses "Reopen" on the '
                . Tl('job') . ' below, while it is not invoiced.', 'warning');
            redirect('/job?id=' . $job['id']);
        }
        if ($method === 'POST') {
            $b = $_POST;
            // Past the deadline the engineer can no longer close it themselves —
            // the whole point of the lock is that late figures are not simply
            // typed in later as if nothing happened.
            if (($why = job_lock_block($job)) !== '') { flash($why, 'error'); redirect('/job?id=' . $job['id']); }
            // (the already-closed guard above the POST branch covers the double-close / double-expense case)
            $reportDate = $b['report_upload_date'] ?? '';
            //  Owner, 27 Nov 2026 (decision 3, step one): no report on file → a reason is
            //  required (checked below, after the blocks that are stronger than it), and
            //  there is no report date, TAT or report sign-off to record.
            if (function_exists('job_noreport_migrate')) job_noreport_migrate();
            $noRep = function_exists('job_close_needs_report_reason') && job_close_needs_report_reason($job, (string)($b['report_link'] ?? ''));
            $noRepWhy = trim((string)($b['no_report_reason'] ?? ''));
            if ($noRep) $reportDate = '';
            if ($job['reporting_frequency'] !== 'NOREPORT' && $reportDate === '' && !$noRep) {
                view('ops/job_close', ['job'=>$job,'error'=>'A report upload date is required before closing this job.']); return;
            }
            // Heads the coordinator declares were not incurred on this job (e.g.
            // travel on a job done locally). Recorded so the requirement is met
            // without a bill that will never exist — only heads actually agreed on
            // the job survive the clean.
            if (array_key_exists('nil_heads', $_POST)) {
                // Make sure the column exists before writing it — this handler must
                // not depend on another file's migration having been uploaded.
                if (function_exists('ensure_column')) ensure_column('jobs', 'nil_chargeable_heads', "VARCHAR(255) DEFAULT ''");
                $agreed  = chargeable_heads($job);
                $postedNil = chargeable_heads(['chargeable_heads' => chargeable_heads_from_post($_POST['nil_heads'])]);
                $nil = implode(',', array_values(array_intersect($agreed, $postedNil)));
                $pdo->prepare("UPDATE jobs SET nil_chargeable_heads=? WHERE id=?")->execute([$nil, $job['id']]);
                $job['nil_chargeable_heads'] = $nil;
            }
            // The client is being charged for these, so the bill has to exist
            // before the job is called finished. Checked on the server, not only
            // in the browser: this is a promise made to a customer. A head marked
            // "not incurred" above is satisfied without one.
            if (($why = job_bills_block($job)) !== '') {
                view('ops/job_close', ['job'=>$job,'error'=>$why]); return;
            }
            // Arrival and departure, where the company has asked for them. Off
            // by default — a body whose engineers hand their phones in at a
            // refinery gate cannot comply, and shipping it on would make the
            // software wrong for them from the first day.
            // §WO-9 — a job cannot be closed if either site check-in (arrival OR
            // departure) is missing. The inspector/coordinator is stopped; only a
            // manager may approve the close, must say why, and the lapse dents the
            // inspector's rating.
            //  Owner, 5 Dec 2026: a missed arrival / departure waiting for a manager holds the close — decided first, before any manager override.
            if (function_exists('mp_close_block') && ($mpw = mp_close_block($job)) !== '') { view('ops/job_close', ['job' => $job, 'error' => $mpw]); return; }
            $attMiss = function_exists('site_visit_close_missing') ? site_visit_close_missing($job) : [];
            if ($attMiss) {
                if (!can_close_attendance_missing($job)) {
                    view('ops/job_close', ['job'=>$job,
                        'error'=>site_visit_close_block($job) . (function_exists('attendance_is_own_job') && attendance_is_own_job($job)
                            ? ' You are the ' . Tl('engineer') . ' on this ' . Tl('job') . ', so you cannot approve your own missing check-in — another manager (operations, branch, or your reporting manager) must.'
                            : ' Only a manager (operations, branch, or this ' . Tl('engineer') . '\'s reporting manager) can approve closing it without the check-in.')]);
                    return;
                }
                $attReason = trim((string)($b['attendance_override_reason'] ?? ''));
                if ($attReason === '') {
                    view('ops/job_close', ['job'=>$job, 'needAttendanceReason'=>true, 'attMiss'=>$attMiss,
                        'error'=>'Missing ' . implode(' and ', $attMiss) . '. As a manager you may approve this close — enter the reason to proceed. It will be recorded and will affect the ' . Tl('engineer') . '\'s rating.']);
                    return;
                }
                $pdo->prepare("UPDATE jobs SET attendance_missing=1, attendance_override_by=?, attendance_override_reason=?, attendance_override_at=? WHERE id=?")
                    ->execute([user_name(current_user()), $attReason, date('c'), $job['id']]);
                $job['attendance_missing'] = 1;
                //  Owner, 5 Dec 2026 (B): the approval is in History, not only in a hidden column.
                if (function_exists('act_log'))
                    try { act_log('JOB', (int)$job['id'], 'SYSTEM', 'Closed without ' . implode(' and ', $attMiss) . ' — approved by ' . user_name(current_user()),
                        ['auto' => 1, 'body' => 'Reason: ' . $attReason]); } catch (Throwable $e) {}
            }
            // §WO-8 — a multi-day job cannot be closed while any of its visit days
            // is still open (each day is closed with its own report first).
            if (function_exists('job_visits_open_days')) {
                $openDays = job_visits_open_days($job);
                if ($openDays) {
                    view('ops/job_close', ['job'=>$job, 'error'=>'This ' . Tl('job') . ' still has ' . count($openDays)
                        . ' visit day(s) open: ' . implode(', ', array_map('fdate', array_slice($openDays, 0, 6)))
                        . (count($openDays) > 6 ? ' …' : '') . '. Close each day with its report first, or mark it "No inspection" (below the day-by-day plan).']);
                    return;
                }
            }
            // §WO-6 — the last day of an inspection needs the Final Inspection
            // Report and the Release Note before the job is closed. A terminated
            // job is the exception (owner, 8 Nov 2026) — and the record says so.
            // TPIA D7 (owner, 25 Nov 2026): only the ones ticked in "Types of report required".
            if (function_exists('job_final_docs_missing')) {
                $fd = job_final_docs_missing($job);
                if ($fd) {
                    view('ops/job_close', ['job'=>$job, 'error'=>'This ' . Tl('job') . ' was asked for '
                        . implode(' and ', $fd) . ' (ticked in its "Types of report required"), and '
                        . (count($fd) > 1 ? 'they are' : 'it is') . ' not on file yet. '
                        . 'Create ' . (count($fd) > 1 ? 'them' : 'it') . ' with "New report" on the ' . Tl('job') . ', then close it.']);
                    return;
                }
            }
            //  Owner, 28 Nov 2026: no Release Note owed (abortive visit, hold, rejected, balance work) —
            //  say why. Automatic when the record shows it; else the person picks and writes what is
            //  pending. When no report at all is on file, the no-report reason below covers it.
            $noRn = null; $noFir = null; $noRnKey = ''; $noRnNote = '';
            if (!$noRep && function_exists('job_final_docs_exceptions')) {
                $fx = job_final_docs_exceptions($job); $noRn = $fx['rn']; $noFir = $fx['fir'];
                if ($noRn) {
                    $rsn = job_norn_reasons();
                    $noRnKey = strtoupper(trim((string)($b['no_rn_reason'] ?? ''))) ?: (string)$noRn['auto'];
                    $noRnNote = trim((string)($b['no_rn_note'] ?? ''));
                    if ($noRnKey === '' || !isset($rsn[$noRnKey])) {
                        view('ops/job_close', ['job' => $job, 'error' => 'No Release Note can be issued on this ' . Tl('job') . ' yet — say why (for example "Balance activity pending") and what is pending. The reason is kept in its History.']);
                        return;
                    }
                    if (($noRn['auto'] === '' || in_array($noRnKey, ['BALANCE', 'OTHER'], true)) && mb_strlen($noRnNote) < JOB_NORN_NOTE_MIN) {
                        view('ops/job_close', ['job' => $job, 'error' => 'Write what is pending (at least ' . JOB_NORN_NOTE_MIN . ' characters) — e.g. "Hydro test of 3 valves pending — next visit".']);
                        return;
                    }
                }
            }
            if ($noRep && mb_strlen($noRepWhy) < JOB_NOREPORT_REASON_MIN) {
                view('ops/job_close', ['job' => $job, 'error' => 'No report is on file for this ' . Tl('job') . '. To close it without one, say why'
                    . ' (at least ' . JOB_NOREPORT_REASON_MIN . ' characters) — the reason is kept in its History. If the report exists, paste its link instead.']);
                return;
            }
            // Expenses Phase 1 (owner, 17 Nov 2026) — "Close the day": the claimant
            // confirms the day's expenses here, on his own job, and they land in his
            // claim for the period. They are written ONLY to the claim's lines
            // (voucher_entries), never to `expenses` as well, so profit counts the
            // cost once (doc 36; Money M3). Checked BEFORE the job closes, so a
            // missing reason for a different distance never leaves a half-closed day.
            // Field-finding #21 still holds: the day's lines are replaced, never
            // added twice, and a closed job is refused above (#24).
            $expIns = (int)my_inspector_id();
            $expMine = $expIns && exp_job_is_mine($expIns, $job);
            $expDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($b['exp_date'] ?? '')) ? $b['exp_date'] : exp_close_default_date($expIns, $job);
            $expNote = '';
            if ($expMine) {
                if (($p = exp_day_problem($expIns, exp_job((int)$job['id']), $expDate, true)) !== '') { view('ops/job_close', ['job' => $job, 'error' => $p]); return; }
                $cv = exp_claim_for($expIns, $expDate, false);
                $lock = $cv ? exp_line_change_problem($cv, $expDate) : exp_day_lock(['status' => 'DRAFT'], $expDate);
                if ($lock === '') {
                    [$p] = exp_day_check($expIns, exp_job((int)$job['id']), $expDate, $b);
                    if ($p !== '') { view('ops/job_close', ['job' => $job, 'error' => $p]); return; }
                } else $expNote = ' The day\'s expenses were not added: ' . $lock;
            }
            $tat = days_between($job['inspection_end_date'], $reportDate);
            // If a report was produced, route it to the inspector's reporting manager for sign-off.
            $needsApproval = ($job['reporting_frequency'] !== 'NOREPORT' && $reportDate !== '') ? 'PENDING' : '';
            $pdo->prepare("UPDATE jobs SET closed_flag=1, closed_at=?, report_upload_date=?, report_link=?, tat_days=?, report_approval=? WHERE id=?")
                ->execute([date('c'), $reportDate, $b['report_link'] ?? '', $tat, $needsApproval, $job['id']]);
            //  OA-05: the last month now counts its attendance (man-month credit, when switched on).
            if (function_exists('credit_attendance_refresh')) { try { credit_attendance_refresh((int)$job['id']); } catch (Throwable $e) {} }
            if ($noRep) {
                $pdo->prepare("UPDATE jobs SET closed_no_report_reason=?, closed_no_report_by=?, closed_no_report_at=? WHERE id=?")
                    ->execute([mb_substr($noRepWhy, 0, 500), user_name(current_user()), date('c'), $job['id']]);
                if (function_exists('act_log'))
                    try { act_log('JOB', (int)$job['id'], 'SYSTEM', 'Closed without a report — by ' . user_name(current_user()), ['auto' => 1, 'body' => 'Reason: ' . $noRepWhy]); } catch (Throwable $e) {}
            }
            if ($noRn) {
                $rsn = job_norn_reasons(); $lab = $rsn[$noRnKey] ?? $noRnKey;
                $pdo->prepare("UPDATE jobs SET closed_no_rn_reason=?, closed_no_rn_note=? WHERE id=?")
                    ->execute([$noRnKey, mb_substr($noRnNote !== '' ? $noRnNote : (string)$noRn['detail'], 0, 400), $job['id']]);
                if (function_exists('act_log'))
                    try { act_log('JOB', (int)$job['id'], 'SYSTEM', 'Closed without a Release Note — ' . $lab . ($noRnNote !== '' ? ': ' . $noRnNote : '') . ' — by ' . user_name(current_user()),
                        ['auto' => 1, 'body' => trim((string)$noRn['detail'])]); } catch (Throwable $e) {}
            }
            if ($noFir) {
                $pdo->prepare("UPDATE jobs SET closed_no_fir=1 WHERE id=?")->execute([$job['id']]);
                if (function_exists('act_log'))
                    try { act_log('JOB', (int)$job['id'], 'SYSTEM', 'Closed without a Final Inspection Report — Abortive visit — by ' . user_name(current_user()),
                        ['auto' => 1, 'body' => trim((string)$noFir['detail'])]); } catch (Throwable $e) {}
            }
            if (strtoupper((string)($job['billing_stop_kind'] ?? '')) === 'TERMINATED' && function_exists('act_log'))
                try { act_log('JOB', (int)$job['id'], 'CLOSED_TERMINATED', 'Closed as terminated (ended ' . ($job['billing_stop_on'] ?? '') . ') — no Final Inspection Report or Release Note needed.'); } catch (Throwable $e) {}
            // Phase 2 §30 — freeze this job's cost basis at close so its profit is reproducible.
            if (function_exists('job_cost_snapshot')) job_cost_snapshot((int)$job['id']);
            // Revamp P4b — queue this closed work as a billable candidate the moment
            // it closes (idempotent, and self-guarded so it can never block the close).
            if (function_exists('billable_on_job_closed')) billable_on_job_closed((int)$job['id']);
            send_closure_email($job['id']);
            if ($needsApproval === 'PENDING') report_approval_notify($job['id']);
            if ($expMine && $expNote === '') {
                [$eok, $emsg, $ecv] = exp_day_confirm($expIns, (int)$job['id'], $expDate, $b, true);
                flash("Job {$job['job_code']} closed" . ($noRep ? ' without a report (reason kept in its History)' : '') . ". " . $emsg, $eok ? 'success' : 'warning');
                redirect($eok && $ecv ? '/voucher?id=' . (int)$ecv['id'] : '/job?id=' . $job['id']);
            }
            flash("Job {$job['job_code']} closed" . ($noRep ? ' without a report — the reason is kept in its History; a report added later is recorded and the Operations Manager is told.' : '. TAT ' . ($tat === null ? '—' : $tat) . ' day(s).') . " Closure email sent."
                . ($expMine ? $expNote : ' The ' . Tl('engineer') . ' confirms the day\'s expenses on their own claim.'));
            redirect('/job?id=' . $job['id']);
        }
        view('ops/job_close', ['job'=>$job,'error'=>null]); return;
    }
    // Reshuffle: change who goes on which day AFTER a multi-day job is allocated,
    // without re-opening the whole allocation form. A coordinator does this the
    // morning an engineer calls in sick. It rewrites only the visit rows, never
    // the job's main inspector, so everything else the job carries is untouched.
    if ($route === 'job-visit-close' && $method === 'POST') {
        // §WO-8 — close one day of a multi-day job, with its report.
        // Expenses Phase 1 — the engineer allocated to THAT day closes it too (Jobs
        // "Close own", docs/02 fn 2): it is his own day on his own job, and closing
        // it is where he confirms the day's expenses (the next screen).
        $job = ops_one("SELECT * FROM jobs WHERE id=?", [(int)($_GET['id'] ?? 0)]);
        if (!$job) { http_response_code(404); view('notfound'); return; }
        $vDate = substr((string)($_POST['date'] ?? ''), 0, 10);
        $ownDay = exp_visit_is_mine((int)my_inspector_id(), $job, $vDate);
        ops_require(job_dayactions_can() || $ownDay, 'Closing someone else\'s visit day needs the "Close a visit day" tick (Who can do what).');
        if (!empty($job['closed_flag'])) { flash('This ' . Tl('job') . ' is already closed.', 'warning'); redirect('/job?id=' . $job['id'] . '#visits'); }
        $err = function_exists('job_visit_close') ? job_visit_close($job['id'], $_POST['date'] ?? '', $_POST['report_link'] ?? '', 0) : 'Per-day close is unavailable.';
        if ($err === '' && function_exists('billunit_on_job_changed')) billunit_on_job_changed((int)$job['id']);   // the closed day is an earned man-day
        flash($err !== '' ? $err : ('Visit of ' . fdate($_POST['date'] ?? '') . ' closed.' . ($ownDay ? ' Now confirm the day\'s expenses.' : '')), $err !== '' ? 'error' : 'success');
        if ($err === '' && $ownDay) redirect('/voucher-day?job=' . (int)$job['id'] . '&date=' . $vDate);
        redirect('/job?id=' . $job['id'] . '#visits');
    }
    // TPIA Phase 1 / D8 (owner, 25 Nov 2026) — close a planned day as "No
    // inspection" with a reason, optionally moving the visit to a new date. The
    // SAME people who may close a visit day may do this (the gate above), no one
    // else: whoever holds the "Close a visit day" tick (owner, 7 Dec 2026), or the engineer on that day.
    if ($route === 'job-visit-no-inspection' && $method === 'POST') {
        $job = ops_one("SELECT * FROM jobs WHERE id=?", [(int)($_GET['id'] ?? 0)]);
        if (!$job) { http_response_code(404); view('notfound'); return; }
        $vDate = substr((string)($_POST['date'] ?? ''), 0, 10);
        $ownDay = exp_visit_is_mine((int)my_inspector_id(), $job, $vDate);
        ops_require(job_dayactions_can() || $ownDay, 'Closing someone else\'s visit day needs the "Close a visit day" tick (Who can do what).');
        if (!empty($job['closed_flag'])) { flash('This ' . Tl('job') . ' is already closed.', 'warning'); redirect('/job?id=' . $job['id'] . '#visit-close'); }
        $err = function_exists('job_visit_no_inspection')
            ? job_visit_no_inspection($job['id'], $vDate, $_POST['reason'] ?? '', $_POST['reason_note'] ?? '', $_POST['new_date'] ?? '')
            : 'This is unavailable.';
        flash($err !== '' ? $err : ('Visit of ' . fdate($vDate) . ' closed as "No inspection". No report is owed for it.'
            . (trim((string)($_POST['new_date'] ?? '')) !== '' ? ' New date ' . fdate(substr((string)$_POST['new_date'], 0, 10)) . ' added.' : '')),
            $err !== '' ? 'error' : 'success');
        redirect('/job?id=' . $job['id'] . '#visit-close');
    }
    if ($route === 'job-reassign' && $method === 'POST') {
        ops_require(job_allocate_role_can(), 'You cannot reassign ' . Tlp('job') . '.');
        $job = ops_one("SELECT * FROM jobs WHERE id=?", [(int)($_GET['id'] ?? 0)]);
        if (!$job) { http_response_code(404); view('notfound'); return; }
        if (($why = job_lock_block($job)) !== '') { flash($why, 'error'); redirect('/job?id=' . $job['id']); }
        $perDate = [];
        foreach ((array)($_POST['visit_inspector'] ?? []) as $d => $iid)
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$d)) $perDate[$d] = (int)$iid;
        if (function_exists('job_visits_sync')) job_visits_sync($job['id'], (int)($job['inspector_id'] ?? 0), $perDate);
        // §WO-4 — e-mail each engineer just (re)assigned, with only their dates.
        $changed = array_values(array_unique(array_filter(array_map('intval', $perDate))));
        $sent = $changed && function_exists('send_per_date_assignment_emails')
            ? send_per_date_assignment_emails($job['id'], $changed) : 0;
        flash('Day-by-day assignment updated for ' . $job['job_code'] . '.'
            . ($sent ? ' ' . $sent . ' ' . Tl('engineer') . '(s) e-mailed their dates.' : ''));
        redirect('/job?id=' . $job['id'] . '#visits');
    }
    if ($route === 'job') {
        $job = ops_one("SELECT j.*, c.call_code, c.region, c.product_category, bp.legal_name client_name, bp.display_name client_disp,
            v.legal_name vendor_name, i.name inspector_name, i.salary_ctc, s.agency subcon_agency, bn.boss_number, o.name office_name
            FROM jobs j LEFT JOIN calls c ON c.id=j.call_id
            LEFT JOIN business_partners bp ON bp.id=c.client_id LEFT JOIN business_partners v ON v.id=c.vendor_id
            LEFT JOIN inspectors i ON i.id=j.inspector_id LEFT JOIN subcons s ON s.id=j.subcon_id
            LEFT JOIN boss_numbers bn ON bn.id=j.boss_id LEFT JOIN offices o ON o.id=j.executing_office_id
            WHERE j.id=?", [(int)($_GET['id'] ?? 0)]);
        if (!$job) { http_response_code(404); view('notfound'); return; }
        // Phase 2 §51 — the list layer is office/SBU-scoped; scope the fetch-by-id too.
        //  Owner, 9 Dec 2026 (opstest): the job's OWN inspector — main inspector or a
        //  per-day visit (job_owned_by_me) — opens it whichever office runs it. A Mumbai
        //  inspector allocated to an Ahmedabad order saw it in My Jobs and was then told
        //  it was outside his scope. The module gate, the close step and the report
        //  (idems_job_in_scope) already let the owner in; this page was the one step that
        //  still asked only for the branch. Nobody who is not on the job gains anything.
        ops_require(job_owned_by_me((int)$job['id']) || scope_allows($job['executing_office_id'] ?? null, $job['sbu'] ?? null),
            'This ' . Tl('job') . ' is outside your office / branch scope.');
        $expenses = ops_all("SELECT * FROM expenses WHERE job_id=? ORDER BY id", [$job['id']]);
        // The engineer standing at the gate needs to know who to ask for and where
        // to go. None of it was on this screen, so it lived in the assignment
        // e-mail or in a phone call to the coordinator.
        $jcall = $job['call_id'] ? ops_one("SELECT * FROM calls WHERE id=?", [(int)$job['call_id']]) : null;
        $siteAddr = ($jcall && !empty($jcall['site_address_id']))
            ? ops_one("SELECT * FROM partner_addresses WHERE id=?", [(int)$jcall['site_address_id']]) : null;
        // §xxiv — whatever the client sent with the order reaches the engineer here.
        // The per-day plan for a multi-day deputation, with a busy flag on each
        // date, so a coordinator can reshuffle who goes when without re-opening
        // the whole allocation form.
        $visits = function_exists('job_visits') ? job_visits($job['id']) : [];
        // A job allocated before per-visit rows existed (or a fresh multi-day job)
        // has no job_visits yet — synthesise the plan from its own dates so the
        // panel still shows, every day on the main inspector until reshuffled.
        if (!$visits) {
            $mainInsp = (int)($job['inspector_id'] ?? 0);
            $mainName = (string)($job['inspector_name'] ?? '');
            foreach (job_call_required_dates($job, $jcall ?: []) as $d)
                $visits[] = ['visit_date' => $d, 'inspector_id' => $mainInsp ?: null, 'inspector_name' => $mainName];
        }
        $visitPlan = [];
        foreach ($visits as $v) {
            $d = substr((string)$v['visit_date'], 0, 10);
            $insp = (int)($v['inspector_id'] ?? 0);
            $visitPlan[] = ['date' => $d, 'pretty' => function_exists('fdate') ? fdate($d) : $d,
                'weekday' => $d ? date('D', strtotime($d)) : '',
                'inspector_id' => $insp, 'inspector_name' => (string)($v['inspector_name'] ?? ''),
                'busy' => $insp && function_exists('inspector_busy_on') ? inspector_busy_on($insp, $d, $job['id']) : '',
                'working' => function_exists('is_working_day') ? is_working_day($d, $job['executing_office_id'] ?? null) : true,
                // §WO-8 per-day completion
                'status' => (string)($v['status'] ?? 'PLANNED'),
                'done' => (($v['status'] ?? '') === 'DONE'),
                // TPIA D8 — a day closed as "No inspection", with its reason
                'no_insp' => (($v['status'] ?? '') === 'NO_INSPECTION'),
                'status_label' => function_exists('visit_status_label') ? visit_status_label($v) : (string)($v['status'] ?? ''),
                'report_link' => (string)($v['report_link'] ?? ''),
                'closed_by' => (string)($v['closed_by'] ?? '')];
        }
        // Phase-7 deputation & site-ops panel — only when this job is a deputation
        // and the service is active. Reuses the existing job; adds a site-ops layer.
        $depIsDep = function_exists('pdso_is_deputation') && function_exists('pdso_enabled')
            && pdso_enabled() && pdso_is_deputation($job, $jcall);
        view('ops/job_detail', ['job'=>$job,'expenses'=>$expenses,'profit'=>job_profit($job),
            'glance'=>job_glance($job),
            'jcall'=>$jcall, 'siteAddr'=>$siteAddr,
            'clientInfo'=>$jcall ? partner_full($jcall['client_id']) : null,
            'vendorInfo'=>$jcall ? partner_full($jcall['vendor_id']) : null,
            'visitPlan'=>$visitPlan, 'inspectors'=>inspectors_list(),
            'booksInvoices'=>function_exists('books_invoices_for_job') ? books_invoices_for_job($job['id']) : [],
            'qaps'=>function_exists('job_qaps') ? job_qaps($job['id']) : [],
            'quoteDocs'=>function_exists('quote_docs_for_job') ? quote_docs_for_job($job['id']) : [],
            'dep'=> $depIsDep ? pdso_job_panel($job['id']) : null,
            'depStatuses'=> $depIsDep ? pdso_statuses() : [],
            'depMobStatuses'=> $depIsDep ? pdso_mob_statuses() : [],
            'depLogKinds'=> $depIsDep ? pdso_log_kinds() : [],
            'depApprovalStatuses'=> $depIsDep ? pdso_approval_statuses() : [],
            'depCanEdit'=> $depIsDep ? pdso_can_edit($job) : false]);
        return;
    }
}
// Everything the allocate-job screen needs. One place, because it is rendered
// again on each validation failure and a field missed here shows up as an
// undefined-variable warning on the re-render rather than at the happy path.
//  Owner, 2 Dec 2026 — whose engineers an office may depute.
//    · An office allocates its OWN engineers: those whose home office is the office
//      carrying out the deputation (a person with no home office is everyone's).
//    · Seeing and deputing ANOTHER office's engineers is the right
//      'ops.engineer.all_offices', which the admin gives or withholds (Master Admin always).
//  The person already on a deputation always stays visible, so a form never hides who it is.
function can_see_other_office_engineers() {
    if (function_exists('is_master') && is_master()) return true;
    //  Owner, 5 Dec 2026 (third message): "Every one can be given the access including
    //  coordinator duly configurable by the admin." So the right alone decides — for a
    //  Coordinator exactly as for a manager. Nobody has it until the admin ticks it.
    return function_exists('can') && can('ops.engineer.all_offices');
}
// The office carrying out this deputation: the job's own, else the call's executing office,
// else the contracting office (call_exec_office()).
function job_exec_office_for($job, $call, $posted = null) {
    if ($posted !== null && $posted !== '') return (int)$posted;
    if (!empty($job['executing_office_id'])) return (int)$job['executing_office_id'];
    return function_exists('call_exec_office') ? (int)call_exec_office($call) : (int)($call['executing_office_id'] ?? 0);
}
// True when $inspId belongs to an office other than $execOffice (and so needs the right).
function inspector_is_other_office($inspId, $execOffice) {
    $execOffice = (int)$execOffice; if (!$execOffice || !$inspId) return false;
    $home = (int)ops_val("SELECT COALESCE(home_office_id,0) FROM inspectors WHERE id=?", [(int)$inspId]);
    return $home > 0 && $home !== $execOffice;
}

function call_job_form_vars($job, $call) {
    // The dates this deputation needs cover, so an inspector already booked on
    // one of them shows a clash. Take the job's own dates if it has them, else
    // fall back to what the call asked for.
    $jobDates = job_call_required_dates($job, $call);
    // The discipline this deputation asks for, if one was set on the job. When
    // present the picker lists the engineers who hold that trade first; it never
    // hides anyone, so an unusual assignment is always still possible.
    $reqTrade = (int)($job['req_trade_id'] ?? 0);
    //  OA-01.4 (owner, 29 Nov 2026 — release 3): a new deputation takes its discipline
    //  from the call's product category (Masters → Product categories → usual
    //  disciplines). Only fills a blank; the coordinator can still change it.
    $reqTradeFrom = ''; $prodTradeLabels = [];
    $prodKey = (string)($call['product_category'] ?? '');
    if ($prodKey !== '' && function_exists('product_trades_for')) {
        $pt = product_trades_for($prodKey);
        if ($pt) {
            $topts = function_exists('trade_options') ? trade_options() : [];
            foreach ($pt as $tid) if (isset($topts[$tid])) $prodTradeLabels[] = $topts[$tid];
            if (!$job && !$reqTrade) { $reqTrade = (int) $pt[0]; $reqTradeFrom = (string)(lk_options_or('product', PRODUCT_CATS)[$prodKey] ?? $prodKey); }
        }
    }
    $inspectors = inspectors_list();
    //  AL-10 (b): a person marked "never sent to site" cannot be allocated. Owner, 8 Dec 2026: they
    //  are now LISTED under their own "Never sent to site" button, greyed and not pickable (marked
    //  `nosite`), so the coordinator can see why somebody is missing. The save still refuses them.
    //  The one already on this deputation stays an ordinary choice, so the form never hides who it is.
    $curIns = (int)($job['inspector_id'] ?? 0);
    $inspectors = array_map(function ($i) use ($curIns) {
        $i['nosite'] = !team_role_deputable($i['team_role'] ?? 'FIELD') && (int)$i['id'] !== $curIns;
        return $i;
    }, $inspectors);
    //  Owner, 2 Dec 2026: the carrying-out office's own engineers only; another office's
    //  engineers come only with the admin-given right, marked with their office.
    $execOff = job_exec_office_for($job, $call, $_POST['executing_office_id'] ?? null);
    $seeOther = can_see_other_office_engineers();
    $offName = []; foreach (offices_list() as $o) $offName[(int)$o['id']] = (string)$o['name'];
    $inspectors = array_values(array_filter(array_map(function ($i) use ($execOff, $curIns, $offName) {
        $h = (int)($i['home_office_id'] ?? 0);
        $i['other_office'] = ($execOff && $h > 0 && $h !== $execOff) ? ($offName[$h] ?? 'another office') : '';
        return $i;
    }, $inspectors), fn($i) => $i['other_office'] === '' || $seeOther || (int)$i['id'] === $curIns));
    if ($reqTrade) {
        // Stable matches-first sort for the full <select>, keeping the existing
        // field-first order within each group.
        $keyed = [];
        foreach ($inspectors as $ix => $iv) $keyed[] = [$ix, $iv];
        usort($keyed, fn($a, $b) => (((int)($b[1]['trade_id'] ?? 0) === $reqTrade ? 1 : 0)
                                     <=> ((int)($a[1]['trade_id'] ?? 0) === $reqTrade ? 1 : 0))
            ?: ($a[0] <=> $b[0]));
        $inspectors = array_map(fn($p) => $p[1], $keyed);
    }
    return [
        'job' => $job, 'call' => $call, 'error' => null, 'gate' => null,
        'halfPrice' => function_exists('call_half_day_price') ? call_half_day_price($call) : null,
        'offices' => offices_list(), 'inspectors' => $inspectors, 'subcons' => subcons_list(),
        'boss' => boss_for_client($call['client_id']),
        'clientInfo' => partner_full($call['client_id']),
        'vendorInfo' => partner_full($call['vendor_id']),
        'quotes' => job_linkable_quotes($call['client_id'], (int)(($job['quotation_id'] ?? 0) ?: ($call['quotation_id'] ?? 0))),
        'cfvals' => $job ? custom_values_map('job', $job['id']) : [],
        //  Suggestions come from the carrying-out office's own engineers (owner, 2 Dec 2026).
        'suggestions' => array_values(array_filter(inspector_suggestions($call, $jobDates, (int)($job['id'] ?? 0), $reqTrade),
                            fn($sg) => !inspector_is_other_office((int)$sg['id'], $execOff) || (int)$sg['id'] === $curIns)),
        'execOff' => $execOff, 'seeOtherOffices' => $seeOther,
        'jobDates' => $jobDates,
        'reqTrade' => $reqTrade, 'reqTradeFrom' => $reqTradeFrom, 'prodTradeLabels' => $prodTradeLabels,
        'tradeOpts' => function_exists('trade_options') ? trade_options() : [],
        'pendingSiblings' => pending_allocation_siblings($call),
    ];
}

// The dates a deputation needs to cover, as a de-duplicated list of Y-m-d.
// Prefers the job's own schedule; if the job is new (or has none yet) it uses
// the dates the inspection call asked for so a clash is caught before saving.
function job_call_required_dates($job, $call) {
    $out = [];
    $add = function ($v) use (&$out) {
        foreach (explode(',', (string)$v) as $d) { $d = substr(trim($d), 0, 10); if ($d !== '') $out[$d] = true; }
    };
    if (is_array($job)) { $add($job['scheduled_date'] ?? ''); $add($job['inspection_dates'] ?? ''); }
    if (!$out && is_array($call)) {
        $add($call['inspection_required_date'] ?? '');
        $add($call['inspection_dates'] ?? '');
    }
    return array_keys($out);
}

function nzc($f, $v) {
    if ($f === 'is_outstation') return empty($v) ? 0 : 1;   // an unticked box posts nothing
    $nullable = ['executing_office_id','contracting_office_id','inspector_id','subcon_id','boss_id','activity_id','req_trade_id','report_custom_days','quotation_id'];
    if (in_array($f, $nullable) && $v === '') return null;
    if (in_array($f, ['expected_credit','invoice_value','credit_rate','mandays','subcon_cost','other_cost','day_hours','half_day_rate']) && $v === '') return 0;
    if (in_array($f, ['days_count','months_count','pattern_n','manmonth_min_days'], true)) return $v === '' ? 0 : (int)$v;
    return $v;
}
// Full partner detail (record + contacts + addresses) for the allocate-job info panel.
function partner_full($id) {
    if (!$id) return null;
    $p = ops_one("SELECT * FROM business_partners WHERE id=?", [$id]);
    if (!$p) return null;
    return [
        'p' => $p,
        'contacts' => ops_all("SELECT * FROM partner_contacts WHERE partner_id=? ORDER BY is_primary DESC, id", [$id]),
        'addresses' => ops_all("SELECT * FROM partner_addresses WHERE partner_id=? ORDER BY is_primary DESC, id", [$id]),
    ];
}
function num($v) { return $v === '' || $v === null ? 0 : (float)$v; }

// The first figure in a set that no accountant would accept, as a sentence, or ''.
// Each entry is [raw value, label, min, max|null]; a blank is fine (it reads as 0).
// One rule for every claim and expense form, so an engineer's voucher, a day on the
// sheet and the expenses booked at job closure refuse the same things the same way.
function figures_problem(array $fields) {
    foreach ($fields as [$raw, $label, $min, $max]) {
        $raw = trim((string)$raw);
        if ($raw === '') continue;
        if (!is_numeric($raw) || !is_finite((float)$raw)) return $label . ' must be a number.';
        $v = (float)$raw;
        if ($v < $min) return $label . ($min == 0 ? ' cannot be negative.' : ' must be at least ' . $min . '.');
        if ($max !== null && $v > $max) return $label . ' cannot be more than ' . rtrim(rtrim(number_format((float)$max, 2, '.', ''), '0'), '.') . '.';
    }
    return '';
}

// Grant comp-off if any of the job's inspection dates falls on a Sunday.
function ops_check_compoff($jobId) {
    $j = ops_one("SELECT * FROM jobs WHERE id=?", [$jobId]);
    if (!$j || !$j['inspector_id']) return;
    $dates = array_filter([$j['scheduled_date'], $j['inspection_start_date'], $j['inspection_end_date'], $j['random_date1'], $j['random_date2'], $j['random_date3']]);
    foreach ($dates as $d) {
        $ts = strtotime($d); if ($ts === false) continue;
        if ((int)date('w', $ts) === 0) { // Sunday
            $exists = ops_val("SELECT COUNT(*) FROM attendance WHERE inspector_id=? AND att_date=? AND compoff_earned=1", [$j['inspector_id'], $d]);
            if (!$exists) {
                $expiry = date('Y-m-d', strtotime($d . ' +30 days'));
                db()->prepare("INSERT INTO attendance (att_date,inspector_id,status,remarks,compoff_earned,compoff_expiry,created_at)
                    VALUES (?,?,?,?,?,?,?)")->execute([$d, $j['inspector_id'], 'PRESENT_NB', "Sunday work on {$j['job_code']}", 1, $expiry, date('c')]);
                db()->prepare("UPDATE inspectors SET compoff_balance = compoff_balance + 1 WHERE id=?")->execute([$j['inspector_id']]);
            }
        }
    }
}

// ---- Inspector self-service: my jobs ---------------------------------------
// §WO-5 — an engineer's day-by-day schedule between two dates, drawn from the
// per-visit rows (a multi-day job may put them on some days and not others) and,
// for jobs with no per-visit rows, from the job's own dates. Keyed by date.
function inspector_date_schedule($insId, $from, $to) {
    $insId = (int)$insId; $out = []; $covered = [];
    $add = function ($d, $e) use (&$out) { $d = substr((string)$d, 0, 10); if ($d === '') return; $out[$d][] = $e; };
    try {
        foreach (ops_all("SELECT v.visit_date, v.status, j.id job_id, j.job_code, j.closed_flag,
                          bp.legal_name cl, bp.display_name cld, vp.legal_name site
                          FROM job_visits v JOIN jobs j ON j.id=v.job_id
                          LEFT JOIN calls c ON c.id=j.call_id
                          LEFT JOIN business_partners bp ON bp.id=c.client_id
                          LEFT JOIN business_partners vp ON vp.id=c.vendor_id
                          WHERE v.inspector_id=? AND substr(v.visit_date,1,10) BETWEEN ? AND ?
                          ORDER BY v.visit_date", [$insId, $from, $to]) as $r) {
            $covered[(int)$r['job_id']] = true;
            $add($r['visit_date'], ['job_id'=>(int)$r['job_id'], 'code'=>$r['job_code'], 'client'=>$r['cld'] ?: $r['cl'],
                'site'=>$r['site'], 'done'=>(($r['status'] ?? '') === 'DONE'), 'closed'=>(bool)$r['closed_flag']]);
        }
    } catch (Throwable $e) {}
    try {
        foreach (ops_all("SELECT j.id, j.job_code, j.scheduled_date, j.inspection_dates, j.closed_flag,
                          bp.legal_name cl, bp.display_name cld, vp.legal_name site
                          FROM jobs j LEFT JOIN calls c ON c.id=j.call_id
                          LEFT JOIN business_partners bp ON bp.id=c.client_id
                          LEFT JOIN business_partners vp ON vp.id=c.vendor_id
                          WHERE j.inspector_id=?", [$insId]) as $j) {
            if (isset($covered[(int)$j['id']])) continue;
            $dates = array_filter(array_map('trim', explode(',', (string)($j['inspection_dates'] ?? ''))));
            if (!$dates && trim((string)($j['scheduled_date'] ?? '')) !== '') $dates = [substr((string)$j['scheduled_date'], 0, 10)];
            foreach ($dates as $d) {
                $d = substr($d, 0, 10);
                if ($d < $from || $d > $to) continue;
                $add($d, ['job_id'=>(int)$j['id'], 'code'=>$j['job_code'], 'client'=>$j['cld'] ?: $j['cl'],
                    'site'=>$j['site'], 'done'=>false, 'closed'=>(bool)$j['closed_flag']]);
            }
        }
    } catch (Throwable $e) {}
    ksort($out);
    return $out;
}

//  The engineer's own deputations with the tile flags (lib/opskpi.php) — ONE query for
//  My Jobs and the engineer's home (owner's pictures, 2 Dec 2026), so they always agree.
function insp_my_jobs_rows($insId) {
    $opkJ = function_exists('opk_job_pred')
        ? "(CASE WHEN " . opk_job_pred('jobs_overdue') . " THEN 1 ELSE 0 END) opk_jobs_overdue, (CASE WHEN " . opk_job_pred('to_write') . " THEN 1 ELSE 0 END) opk_to_write, (CASE WHEN " . opk_job_live_sql('j') . " THEN 0 ELSE 1 END) opk_cancelled,"
        : '';
    return ops_all("SELECT j.*, $opkJ c.call_code, c.client_call_ref, c.po_id, c.inspection_type call_type, po.po_number, bp.legal_name client_name, bp.display_name client_disp,
            v.legal_name vendor_name, v.display_name vendor_disp
        FROM jobs j LEFT JOIN calls c ON c.id=j.call_id LEFT JOIN business_partners bp ON bp.id=c.client_id
        LEFT JOIN business_partners v ON v.id=c.vendor_id LEFT JOIN partner_purchase_orders po ON po.id=c.po_id
        WHERE j.inspector_id=? ORDER BY j.closed_flag, j.scheduled_date DESC", [(int)$insId]);
}
function ops_my_jobs() {
    $u = current_user();
    $insId = $u['inspector_id'] ?? null;
    if (!$insId && !is_coordinator_level()) {
        //  B10-CL-2 — this is an IDENTITY-LINK state, not a permission refusal and
        //  not "no jobs assigned": the login carries the field role but is not tied
        //  to an engineer record, so there is no "mine" to list. The application
        //  already has the precise wording (inspector_link_msg(), used by the My
        //  Work notice); it is now shown on the screen the person asked for,
        //  instead of flashing past on the way back to the dashboard.
        //  The access decision below is unchanged — nothing new is permitted.
        if (function_exists('ops_access_notice')) {
            return ops_access_notice('My ' . Tlp('job'),
                'This screen lists the ' . Tlp('job') . ' assigned to you, and your login is not linked to a '
                    . Tl('engineer') . ' record yet — so there is nothing it can show.',
                inspector_link_msg());
        }
        flash(inspector_link_msg(), 'error'); redirect('/');
    }
    //  Stage 1 B1: each job carries the flags the dashboard tiles count (lib/opskpi.php),
    //  so "Jobs overdue" / "Reports to write" open exactly the jobs the tile counted.
    $opkJ = function_exists('opk_job_pred')
        ? "(CASE WHEN " . opk_job_pred('jobs_overdue') . " THEN 1 ELSE 0 END) opk_jobs_overdue, (CASE WHEN " . opk_job_pred('to_write') . " THEN 1 ELSE 0 END) opk_to_write, (CASE WHEN " . opk_job_live_sql('j') . " THEN 0 ELSE 1 END) opk_cancelled,"
        : '';
    if ($insId) {
        $rows = insp_my_jobs_rows($insId);
    } else {
        $rows = ops_all("SELECT j.*, $opkJ c.call_code, bp.legal_name client_name, bp.display_name client_disp
            FROM jobs j LEFT JOIN calls c ON c.id=j.call_id LEFT JOIN business_partners bp ON bp.id=c.client_id
            WHERE j.closed_flag=0 ORDER BY j.scheduled_date DESC");
    }
    // §WO-5 — month schedule (navigable) for the week/month calendar views.
    $sched = null; $ym = '';
    if ($insId) {
        $ym = preg_match('/^\d{4}-\d{2}$/', (string)($_GET['ym'] ?? '')) ? $_GET['ym'] : date('Y-m');
        $first = $ym . '-01'; $last = date('Y-m-t', strtotime($first));
        $sched = inspector_date_schedule($insId, $first, $last);
    }
    view('ops/my_jobs', ['rows' => $rows, 'f' => $_GET['f'] ?? '', 'sched' => $sched, 'ym' => $ym]);
}

// My Work — one role-relevant landing page: everything waiting on the signed-in
// person, grouped into lanes. It is a launcher over ops_pending_tasks() (the single
// source used by the dashboard panel too) — it changes no state and adds no
// permission; each lane is already gated inside ops_pending_tasks().
function ops_my_work() {
    $u = current_user();
    if (!$u) { redirect('/'); }
    $tasks = ops_pending_tasks();
    $lanes = [];
    foreach ($tasks as $t) { $lanes[$t['lane'] ?? 'do'][] = $t; }
    view('ops/my_work', [
        'lanes'             => $lanes,
        'total'             => count($tasks),
        'actions'           => function_exists('action_centre') ? action_centre(10) : [],  // §19 — prioritised do-next list
        'isInspector'       => function_exists('is_field_inspector') && is_field_inspector(),
        'inspectorUnlinked' => function_exists('is_field_inspector') && is_field_inspector() && !my_inspector_id(),
        // NB: never call this key 'name' — view() extract()s these vars over its own
        // $name parameter, which is the view identifier. See docs/phase7/MY-WORK-DEFECT-FIX.md.
        'userName'          => function_exists('user_name') ? user_name($u) : '',
    ]);
}

// ---- Dashboards / reports (scoped + filtered) ------------------------------
function job_eff_date($j) { return ($j['scheduled_date'] ?? '') !== '' ? $j['scheduled_date'] : substr($j['created_at'] ?? '', 0, 10); }

// ---- Dashboard charts (dependency-free inline SVG, theme-reactive) ---------
function chart_color($i) { $c = CHART_COLORS; return $c[$i % count($c)]; }
function chart_no_data() { return '<p class="muted" style="padding:8px 0">No data for this filter.</p>'; }
// Horizontal colourful bars. $data = [label => value].
function svg_hbars($data, $money = false, $unit = '') {
    $data = array_filter($data, fn($v) => (float)$v != 0);
    if (!$data) return chart_no_data();
    arsort($data);
    $max = max(array_map('abs', array_map('floatval', $data)));
    $rowH = 24; $gap = 7; $labelW = 130; $barW = 240; $w = $labelW + $barW + 90;
    $h = count($data) * ($rowH + $gap) + 4; $y = 2; $i = 0;
    $svg = "<svg viewBox='0 0 $w $h' width='100%' style='max-width:560px' role='img'>";
    foreach ($data as $label => $val) {
        $bw = $max > 0 ? max(1, round(abs($val) / $max * $barW)) : 1; $col = chart_color($i); $vy = $y + $rowH * 0.68;
        $lab = htmlspecialchars(mb_strimwidth((string)$label, 0, 20, '…'), ENT_QUOTES);
        $vv = $money ? '₹' . nf((float)$val) : (rtrim(rtrim(number_format((float)$val, 1, '.', ''), '0'), '.') . $unit);
        $svg .= "<text x='0' y='$vy' font-size='12' fill='var(--muted)'>$lab</text>";
        $svg .= "<rect x='$labelW' y='$y' width='$bw' height='" . ($rowH - 5) . "' rx='4' fill='$col'></rect>";
        $svg .= "<text x='" . ($labelW + $bw + 6) . "' y='$vy' font-size='12' fill='var(--ink)'>$vv</text>";
        $y += $rowH + $gap; $i++;
    }
    return $svg . "</svg>";
}
// Donut with legend. $data = [label => value].
function svg_donut($data, $money = false) {
    $data = array_filter($data, fn($v) => (float)$v > 0);
    if (!$data) return chart_no_data();
    arsort($data);
    $total = array_sum(array_map('floatval', $data));
    $cx = 70; $cy = 75; $r = 52; $sw = 26; $C = 2 * M_PI * $r; $off = 0; $i = 0;
    $legH = max(150, count($data) * 18 + 20);
    $svg = "<svg viewBox='0 0 340 $legH' width='100%' style='max-width:440px' role='img'>";
    foreach ($data as $label => $val) {
        $len = $val / $total * $C; $col = chart_color($i);
        $svg .= "<circle cx='$cx' cy='$cy' r='$r' fill='none' stroke='$col' stroke-width='$sw' stroke-dasharray='$len " . ($C - $len) . "' stroke-dashoffset='" . (-$off) . "' transform='rotate(-90 $cx $cy)'></circle>";
        $off += $len; $i++;
    }
    $svg .= "<text x='$cx' y='" . ($cy + 4) . "' text-anchor='middle' font-size='13' font-weight='700' fill='var(--ink)'>" . ($money ? '₹' . nf($total) : rtrim(rtrim(number_format($total, 1, '.', ''), '0'), '.')) . "</text>";
    $ly = 22; $i = 0;
    foreach ($data as $label => $val) {
        $col = chart_color($i); $pct = round($val / $total * 100);
        $lab = htmlspecialchars(mb_strimwidth((string)$label, 0, 22, '…'), ENT_QUOTES);
        $svg .= "<rect x='158' y='" . ($ly - 9) . "' width='11' height='11' rx='2' fill='$col'></rect>";
        $svg .= "<text x='174' y='$ly' font-size='11.5' fill='var(--ink)'>$lab · $pct%</text>";
        $ly += 18; $i++;
    }
    return $svg . "</svg>";
}
// Big % ring (utilization / on-time). Accent-coloured.
function svg_gauge($pct, $label) {
    $pct = max(0, min(100, (float)$pct)); $r = 42; $C = 2 * M_PI * $r; $len = $pct / 100 * $C;
    $svg = "<svg viewBox='0 0 120 120' width='118' height='118' role='img'>";
    $svg .= "<circle cx='60' cy='60' r='$r' fill='none' stroke='var(--soft)' stroke-width='13'></circle>";
    $svg .= "<circle cx='60' cy='60' r='$r' fill='none' stroke='var(--accent)' stroke-width='13' stroke-linecap='round' stroke-dasharray='$len " . ($C - $len) . "' transform='rotate(-90 60 60)'></circle>";
    $svg .= "<text x='60' y='58' text-anchor='middle' font-size='21' font-weight='800' fill='var(--ink)'>" . round($pct) . "%</text>";
    $svg .= "<text x='60' y='76' text-anchor='middle' font-size='10' fill='var(--muted)'>" . htmlspecialchars($label, ENT_QUOTES) . "</text>";
    return $svg . "</svg>";
}
// Map Business Unit-coded aggregates to their labels for charts.
function chart_relabel_sbu($data) {
    $map = lk_options_or('sbu', OPS_SBUS); $out = [];
    foreach ($data as $k => $v) $out[$map[$k] ?? $k] = $v;
    return $out;
}

// ---- Profitability by contract number / contract number (P7) --------------------------
// Revenue − labour − expenses − subcon, rolling voucher expenses + job closure
// expenses into each contract number. Labour is only counted when salary is visible.
function boss_profit($bossId) {
    $seeSal = can_see_salary();
    $jobs = ops_all("SELECT * FROM jobs WHERE boss_id=?", [$bossId]);
    if (function_exists('revrecon_ledger_net_map')) {   // one query, then every reader below agrees
        $lm = revrecon_ledger_net_map(array_map(fn($j) => (int)$j['id'], $jobs));
        foreach ($jobs as &$j) $j['_ledger_net'] = $lm[(int)$j['id']] ?? 0.0; unset($j);
    }
    // Phase 2 §28 — with the financial-truth switch ON, the owner view reads the ONE canonical engine
    // (frozen per §30) instead of recomputing a loaded-labour, no-recovered, non-frozen figure of its
    // own. The engine's components map onto this view's lines so they still add up to the margin, the
    // margin becomes the canonical profit, and a closed job's owner P&L stops drifting when today's
    // rates change. OFF (default) is the exact historical calculation, unchanged.
    $unified = function_exists('finance_truth_unified') ? finance_truth_unified() : false;
    $revenue = 0; $labour = 0; $subcon = 0; $jobExp = 0; $invoiced = 0; $paid = 0; $contingency = 0; $vExp = 0;
    foreach ($jobs as $j) {
        $office = $j['executing_office_id'] ?? null;
        $invoiced += function_exists('job_invoiced_amount') ? (float)job_invoiced_amount($j, $j['_ledger_net'] ?? null) : (float)($j['invoice_amount'] ?? 0);
        $paid += !empty($j['payment_received']) ? (float)($j['payment_amount'] ?? 0) : 0;
        if ($unified) {
            // The whole per-job P&L from the canonical engine (full client charge = null office scope).
            $p = job_profit($j, null);
            $revenue     += (float)$p['revenue'];
            if ($seeSal) $labour += (float)$p['labour'] + (float)$p['overhead'];   // loaded, as this view always showed it
            $jobExp      += (float)$p['expenses'];
            $vExp        += (float)$p['voucher'];
            $subcon      += (float)$p['subcon'] + (float)$p['other'];
            $contingency += (float)$p['contingency'];
            $jobExp      -= (float)$p['recovered'];   // client-reimbursed expenses net off, as the engine does
            continue;
        }
        // The order is judged on what the client is charged for it, whichever
        // branch of ours did the work.
        $revenue += job_money($j)['invoice'];
        $jSub = function_exists('job_subcon_cost') ? job_subcon_cost($j) : (float)($j['subcon_cost'] ?? 0); $subcon += $jSub;
        $jLab = 0;
        if ($seeSal) {
            $sal = $j['inspector_id'] ? (float)ops_val("SELECT salary_ctc + COALESCE(agency_cost,0) FROM inspectors WHERE id=?", [$j['inspector_id']]) : 0;
            $jLab = ($sal ? inspector_daily_cost($sal, null, null, $office) : 0) * job_mandays($j);
            $labour += $jLab;
        }
        $jExp = job_expenses_total($j['id']); $jobExp += $jExp;
        $contingency += round(($jLab + $jExp + $jSub) * office_contingency_pct($office) / 100, 2);
    }
    if (!$unified) $vExp = (float)ops_val("SELECT COALESCE(SUM(row_total),0) FROM voucher_entries WHERE boss_id=?", [$bossId]);
    $expenses = $jobExp + $vExp;
    $margin = $revenue - $labour - $expenses - $subcon - $contingency;
    return ['jobs' => count($jobs), 'revenue' => $revenue, 'labour' => $labour, 'expenses' => $expenses,
        'vExp' => $vExp, 'jobExp' => $jobExp, 'subcon' => $subcon, 'contingency' => $contingency, 'margin' => $margin,
        'pct' => $revenue ? round($margin / $revenue * 100, 1) : null, 'invoiced' => $invoiced, 'paid' => $paid];
}
// Office money. Two tabs, and the difference between them matters:
//   · Actual costs — what the office really spent this month, head by head.
//     Real figures, allocated to the Business Units by the rule set on each head.
//   · Overhead %   — the old single multiplier, still there for an office that
//     has not entered real figures yet, so no branch is left without a number.
// The office decides which it is on by whether it has entered anything.
function ops_office_finance() {
    ops_require(is_master() || can('settings.manage'), 'Office finance settings need the "Manage system settings" tick.');
    $pdo = db();
    $global = is_master() || can('users.manage.global') || can('settings.manage');
    $myOffice = current_user()['home_office_id'] ?? null;
    $offices = $global ? ops_all("SELECT * FROM offices WHERE COALESCE(is_active,1)=1 ORDER BY is_ahmedabad DESC, name")
                       : ($myOffice ? ops_all("SELECT * FROM offices WHERE id=?", [$myOffice]) : []);
    $mayEdit = function ($oid) use ($global, $myOffice) { return $global || (int)$oid === (int)$myOffice; };

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $do = $_POST['_do'] ?? '';
        if (isset($_POST['global_default'])) {
            ops_require(can('settings.manage') || is_master(), 'Only an admin can set the global default.');
            setting_set('overhead_pct', ($_POST['overhead_pct'] ?? '') === '' ? '' : (string)(float)$_POST['overhead_pct']);
            setting_set('contingency_pct', ($_POST['contingency_pct'] ?? '') === '' ? '' : (string)(float)$_POST['contingency_pct']);
            flash('Global default saved.');
            redirect('/office-finance?tab=pct');
        }
        if (isset($_POST['work_spread'])) {
            ops_require(can('settings.manage') || is_master(), 'Only an admin can change this.');
            $d = trim((string)($_POST['work_spread_from'] ?? ''));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) || !strtotime($d)) { flash('Enter a date, e.g. 2026-04-01.', 'error'); redirect('/office-finance?tab=pct'); }
            setting_set('work_spread_from', $d);   // setting_set() records who changed it, on the audit trail
            flash('Saved. Jobs running across months are split by days from ' . date('j M Y', strtotime($d)) . '.');
            redirect('/office-finance?tab=pct');
        }
        $oid = (int)($_POST['office_id'] ?? 0);
        if (!$mayEdit($oid)) { flash('You can only edit your own ' . Tl('office') . '.', 'error'); redirect('/office-finance'); }

        if ($do === 'expenses' || $do === 'copy') {
            $m = trim((string)($_POST['m'] ?? ''));
            [$yr, $mon] = ym_parse($m);
            $back = '/office-finance?tab=actual&office=' . $oid . '&m=' . sprintf('%04d-%02d', $yr, $mon);
            if (cost_month_frozen($yr, $mon, $oid)) {
                flash('That month is frozen — reopen it on the month-end run before changing figures.', 'error');
                redirect($back);
            }
            if ($do === 'copy') {
                $p = ($mon > 1) ? [$yr, $mon - 1] : [$yr - 1, 12];
                $n = office_expenses_copy($oid, $p[0], $p[1], $yr, $mon);
                flash($n ? "Copied $n figure(s) from " . date('F Y', mktime(0,0,0,$p[1],1,$p[0])) . '. Edit anything that changed, then Save.'
                         : 'Nothing was entered for ' . date('F Y', mktime(0,0,0,$p[1],1,$p[0])) . ', so there was nothing to copy.',
                      $n ? 'success' : 'warning');
                redirect($back);
            }
            $n = office_expenses_save($oid, $yr, $mon, (array)($_POST['amt'] ?? []), (array)($_POST['note'] ?? []));
            flash('Saved ₹' . nf(office_expense_total($oid, $yr, $mon), 2) . ' of '
                  . Tl('office') . ' costs for ' . date('F Y', mktime(0,0,0,$mon,1,$yr)) . '.');
            redirect($back);
        }
        if ($do === 'sbus') {
            $all = lk_options_or('sbu', OPS_SBUS);
            $sel = array_values(array_intersect((array)($_POST['sbus'] ?? []), array_keys($all)));
            $idle = trim((string)($_POST['idle_basis'] ?? ''));
            if (!isset(IDLE_BASES[$idle])) $idle = '';
            $pdo->prepare("UPDATE offices SET sbus=?, idle_basis=? WHERE id=?")->execute([implode(',', $sel), $idle, $oid]);
            flash($sel ? count($sel) . ' ' . Tlp('sbu') . ' set for this ' . Tl('office') . '.'
                       : 'No ' . Tlp('sbu') . ' named, so this ' . Tl('office') . ' is treated as running all of them.');
            redirect('/office-finance?tab=sbus&office=' . $oid);
        }
        // default: the old overhead / contingency percentages
        $oh = ($_POST['overhead_pct'] ?? '') === '' ? null : (float)$_POST['overhead_pct'];
        $cg = ($_POST['contingency_pct'] ?? '') === '' ? null : (float)$_POST['contingency_pct'];
        $pdo->prepare("UPDATE offices SET overhead_pct=?, contingency_pct=? WHERE id=?")->execute([$oh, $cg, $oid]);
        flash('Office finance settings saved.');
        redirect('/office-finance?tab=pct');
    }

    $tab = $_GET['tab'] ?? 'actual';
    if (!in_array($tab, ['actual', 'sbus', 'pct'], true)) $tab = 'actual';
    $sel = (int)($_GET['office'] ?? 0);
    if (!$sel || !array_filter($offices, function ($o) use ($sel) { return (int)$o['id'] === $sel; }))
        $sel = (int)($offices[0]['id'] ?? 0);
    [$yr, $mon] = ym_parse($_GET['m'] ?? '');

    view('ops/office_finance', ['offices' => $offices, 'global' => $global, 'tab' => $tab,
        'sel' => $sel, 'yr' => $yr, 'mon' => $mon,
        'heads' => $sel ? expense_heads_for_month($sel, $yr, $mon) : expense_heads(true),
        'entered' => $sel ? office_expense_map($sel, $yr, $mon) : [],
        'spent' => $sel ? office_expense_total($sel, $yr, $mon) : 0,
        'frozen' => $sel ? cost_month_frozen($yr, $mon, $sel) : false,
        'allSbus' => lk_options_or('sbu', OPS_SBUS),
        'offSbus' => $sel ? array_keys(office_sbus($sel)) : [],
        'offSbuRaw' => $sel ? trim((string)ops_val("SELECT sbus FROM offices WHERE id=?", [$sel])) : '',
        'idleBasis' => $sel ? (string)ops_val("SELECT idle_basis FROM offices WHERE id=?", [$sel]) : '',
        'idleUsed' => $sel ? office_idle_basis($sel) : 'OFFICE_MIX',
        'basisText' => $sel ? office_cost_basis_text($sel) : '',
        'defOh' => global_overhead_pct(), 'defCg' => global_contingency_pct(),
        'canGlobal' => can('settings.manage') || is_master()]);
}

function ops_profitability() {
    ops_require(can('data.profitability'), 'You do not have access to profitability figures.');
    $bossId = (int)($_GET['boss'] ?? 0);
    if ($bossId) {
        $boss = ops_one("SELECT bn.*, bp.legal_name client_name, bp.display_name client_disp,
            old.id prev_id, old.boss_number prev_no, nw.id next_id, nw.boss_number next_no
            FROM boss_numbers bn LEFT JOIN business_partners bp ON bp.id=bn.client_id
            LEFT JOIN boss_numbers old ON old.id=bn.supersedes LEFT JOIN boss_numbers nw ON nw.id=bn.superseded_by
            WHERE bn.id=?", [$bossId]);
        if (!$boss) { http_response_code(404); view('notfound'); return; }
        $p = boss_profit($bossId);
        // expense drill-down (voucher lines) — which inspector visited which vendor, cost
        $lines = ops_all("SELECT e.entry_date, e.hours, e.km, e.travel_amount, e.amounts, e.row_total, e.line_no,
            i.name inspector_name, vn.display_name vendor_disp, vn.legal_name vendor_leg
            FROM voucher_entries e LEFT JOIN vouchers v ON v.id=e.voucher_id LEFT JOIN inspectors i ON i.id=v.inspector_id
            LEFT JOIN business_partners vn ON vn.id=e.vendor_id WHERE e.boss_id=? AND e.row_total>0 ORDER BY e.entry_date", [$bossId]);
        // invoice drill-down (jobs)
        $invLines = ops_all("SELECT j.job_code, j.invoice_number, j.invoice_amount, j.invoice_date, j.payment_received, j.payment_amount,
            i.name inspector_name FROM jobs j LEFT JOIN inspectors i ON i.id=j.inspector_id WHERE j.boss_id=? ORDER BY j.id", [$bossId]);
        view('ops/profitability_detail', ['boss' => $boss, 'p' => $p, 'lines' => $lines, 'invLines' => $invLines,
            'headLabels' => expense_head_label_map(), 'seeSal' => can_see_salary()]);
        return;
    }
    // list all contract numbers with profitability + renewal hierarchy (prev / next contract number)
    $rows = [];
    foreach (ops_all("SELECT bn.*, bp.display_name client_disp, bp.legal_name client_name,
                nw.boss_number next_no, old.boss_number prev_no
            FROM boss_numbers bn
            LEFT JOIN business_partners bp ON bp.id=bn.client_id
            LEFT JOIN boss_numbers nw ON nw.id=bn.superseded_by
            LEFT JOIN boss_numbers old ON old.id=bn.supersedes
            ORDER BY bn.boss_number") as $b) {
        $rows[] = $b + ['p' => boss_profit($b['id'])];
    }
    $seeSal = can_see_salary();
    if (wants_csv()) {
        $head = ['Sr No', T('boss'), 'Client','Status','Created on','Expires on','Renewed into','Jobs','Invoicing done','Expenses booked'];
        if ($seeSal) $head = array_merge($head, ['Salary costing','Profit INR','Profit %']);
        $csv = [$head];
        $sr = 0;
        foreach ($rows as $r) { $p = $r['p']; $sr++;
            $line = [$sr, $r['boss_number'], $r['client_disp'] ?: $r['client_name'], lk_options_or('boss_status', BOSS_STATUS)[$r['status']] ?? $r['status'],
                $r['start_date'], $r['end_date'], $r['next_no'] ?: '', (int)$p['jobs'], (float)$p['invoiced'], (float)$p['expenses']];
            if ($seeSal) $line = array_merge($line, [(float)$p['labour'], (float)$p['margin'], $p['pct'] === null ? '' : $p['pct']]);
            $csv[] = $line;
        }
        csv_download('boss-numbers-' . date('Y-m-d') . '.csv', $csv);
    }
    // Module 32 — the profit-engine consistency check, shown on the canonical
    // profitability screen. Salary-gated (it exposes overhead/contingency, which
    // are labour-derived). Guarded so a missing MIS lib never breaks the screen.
    $reconcile = ($seeSal && function_exists('profit_reconciliation')) ? profit_reconciliation() : null;
    // V68 (owner's demo, 10 Dec 2026) — this register covers each number's whole life; "Profit by work
    // order" opens on one financial year. Name the work on these numbers dated outside that year, so the
    // two totals are not read as a mistake. Read-only; no figure changes.
    $outFy = ['n' => 0, 'rev' => 0.0, 'eg' => null, 'fy' => current_fy()];
    if ($seeSal && function_exists('fy_month_range')) {
        try {
            [$fyFrom, $fyTo] = fy_month_range($outFy['fy'], '');
            // V69 — a job running across the year end counts only its days outside the year.
            foreach (ops_all("SELECT * FROM jobs WHERE boss_id IS NOT NULL AND boss_id<>0
                    AND (COALESCE(NULLIF(inspection_start_date,''), NULLIF(scheduled_date,''), inspection_end_date) < ?
                         OR COALESCE(NULLIF(inspection_end_date,''), NULLIF(inspection_start_date,''), scheduled_date) > ?)
                    ORDER BY invoice_value DESC", [$fyFrom, $fyTo]) as $oj) {
                $inShare = job_period_share($oj, $fyFrom, $fyTo);
                if ($inShare >= 0.999999) continue;
                $outFy['n']++; $outFy['rev'] += (float)(job_profit($oj, null)['revenue'] ?? 0) * (1 - $inShare);
                if (!$outFy['eg']) $outFy['eg'] = ['code' => $oj['job_code'], 'end' => $oj['inspection_end_date'] ?: ($oj['inspection_start_date'] ?: $oj['scheduled_date'])];
            }
        } catch (Throwable $e) { $outFy['n'] = 0; }
    }
    view('ops/profitability_list', ['rows' => $rows, 'seeSal' => $seeSal, 'reconcile' => $reconcile, 'outFy' => $outFy,
        'unified' => function_exists('finance_truth_unified') ? finance_truth_unified() : false]);
}

// P6 — Attendance reconciliation. Upload the HR payroll export (CSV); it is
// parsed IN MEMORY ONLY and NEVER stored — we keep only the comparison result.
function ops_attendance_recon() {
    ops_require(is_master() || can('mod.reconcile.view'), 'Attendance reconciliation needs the Reconciliation tick (Who can do what).');
    $month = preg_match('/^\d{4}-\d{2}$/', $_POST['month'] ?? '') ? $_POST['month'] : (preg_match('/^\d{4}-\d{2}$/', $_GET['month'] ?? '') ? $_GET['month'] : date('Y-m'));
    $result = null; $error = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (empty($_FILES['hr']['tmp_name']) || (int)$_FILES['hr']['error'] !== 0) {
            $error = 'Choose the HR export saved as a .csv file.';
        } else {
            [$hr, $error] = attendance_parse_csv($_FILES['hr']['tmp_name']);
            if (!$error) {
                // our side: distinct present/leave days per inspector for the month (from vouchers)
                $ours = [];
                foreach (ops_all("SELECT i.emp_code, i.name,
                    COUNT(DISTINCT CASE WHEN e.day_type IN ('WORK','OFFICE','WFH','TRAINING') THEN e.entry_date END) present,
                    COUNT(DISTINCT CASE WHEN e.day_type='LEAVE' THEN e.entry_date END) leaves
                    FROM voucher_entries e JOIN vouchers v ON v.id=e.voucher_id JOIN inspectors i ON i.id=v.inspector_id
                    WHERE v.month=? GROUP BY i.emp_code, i.name", [$month]) as $r) {
                    $ours[strtoupper(trim($r['emp_code']))] = $r;
                }
                $rows = []; $keys = array_unique(array_merge(array_keys($hr), array_keys($ours)));
                foreach ($keys as $code) {
                    if ($code === '') continue;
                    $h = $hr[$code] ?? null; $o = $ours[$code] ?? null;
                    $hp = $h ? (float)$h['present'] : null; $hl = $h ? (float)$h['leave'] : null;
                    $op = $o ? (int)$o['present'] : null; $ol = $o ? (int)$o['leaves'] : null;
                    $flag = 'OK';
                    if (!$h) $flag = 'In app only';
                    elseif (!$o) $flag = 'In HR only';
                    elseif ($hp !== (float)$op || $hl !== (float)$ol) $flag = 'MISMATCH';
                    $rows[] = ['code' => $code, 'name' => $h['name'] ?? ($o['name'] ?? ''),
                        'hrP' => $hp, 'hrL' => $hl, 'ourP' => $op, 'ourL' => $ol, 'flag' => $flag];
                }
                // mismatches / one-sided first
                usort($rows, fn($a, $b) => [$a['flag'] === 'OK' ? 1 : 0, $a['name']] <=> [$b['flag'] === 'OK' ? 1 : 0, $b['name']]);
                $result = ['rows' => $rows, 'hrCount' => count($hr), 'oursCount' => count($ours)];
            }
        }
    }
    view('ops/attendance_recon', ['month' => $month, 'result' => $result, 'error' => $error]);
}
// Parse the HR CSV in memory. Returns [ ['CODE'=>['name','present','leave'], ...], errorString ].
function attendance_parse_csv($tmp) {
    $all = [];
    if (($fh = fopen($tmp, 'r')) === false) return [[], 'Could not read the file.'];
    while (($r = fgetcsv($fh)) !== false) $all[] = $r;
    fclose($fh);
    if (!$all) return [[], 'The file is empty.'];
    // find the header row (first row containing an "employee code"/"code" cell)
    $hIdx = -1;
    foreach ($all as $i => $r) {
        foreach ($r as $c) { $cl = strtolower(trim((string)$c));
            if ($cl === 'employee code' || $cl === 'emp code' || $cl === 'employee id' || $cl === 'emp id' || $cl === 'code') { $hIdx = $i; break 2; } }
    }
    if ($hIdx < 0) return [[], 'Could not find an "Employee Code" column — please make sure the HR export has that header, saved as CSV.'];
    $header = array_map(fn($h) => strtolower(trim((string)$h)), $all[$hIdx]);
    $find = function($needles) use ($header) {
        foreach ($header as $i => $h) foreach ($needles as $n) if (strpos($h, $n) !== false) return $i;
        return -1;
    };
    $ci = $find(['employee code','emp code','employee id','emp id','code']);
    $ni = $find(['name']);
    $pi = $find(['present','payable','worked']);
    $li = $find(['leave','lop','absent']);
    if ($pi < 0 && $li < 0) return [[], 'Could not find a "Present days" or "Leave days" column in the HR export.'];
    $out = [];
    for ($i = $hIdx + 1; $i < count($all); $i++) {
        $r = $all[$i];
        $code = strtoupper(trim((string)($r[$ci] ?? '')));
        if ($code === '' || !ctype_alnum(str_replace(['-', '_', ' '], '', $code))) continue;
        $out[$code] = ['name' => trim((string)($r[$ni] ?? '')),
            'present' => $pi >= 0 ? (float)($r[$pi] ?? 0) : 0, 'leave' => $li >= 0 ? (float)($r[$li] ?? 0) : 0];
    }
    if (!$out) return [[], 'No employee rows found under the header.'];
    return [$out, ''];
}

// P8 — renew / carry a contract number/contract forward (ARC / renewal). Creates a new
// number linked to the old one, carries OPEN jobs forward, keeps the old visible.
function ops_boss_renew() {
    ops_require(can('data.profitability') || is_coordinator_level(), 'You cannot renew a contract.');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { redirect('/profitability'); }
    $pdo = db();
    $old = ops_one("SELECT * FROM boss_numbers WHERE id=?", [(int)($_POST['old_id'] ?? 0)]);
    if (!$old) { flash(T('boss') . ' not found.', 'error'); redirect('/profitability'); }
    if (!empty($old['superseded_by'])) { flash('This contract has already been renewed.', 'error'); redirect('/profitability?boss=' . $old['id']); }
    $newNo = trim($_POST['new_number'] ?? '');
    if ($newNo === '') { flash('Enter the new ' . Tl('boss') . '.', 'error'); redirect('/profitability?boss=' . $old['id']); }
    $pdo->prepare("INSERT INTO boss_numbers (client_id,boss_number,start_date,end_date,status,comments,supersedes,carried_at) VALUES (?,?,?,?, 'ACTIVE', ?, ?, ?)")
        ->execute([$old['client_id'], $newNo, $_POST['start_date'] ?? '', $_POST['end_date'] ?? '', 'Carried forward from ' . $old['boss_number'], $old['id'], date('c')]);
    $newId = $pdo->lastInsertId();
    $pdo->prepare("UPDATE boss_numbers SET superseded_by=?, status='CLOSED' WHERE id=?")->execute([$newId, $old['id']]);
    // carry OPEN jobs (and their voucher lines) to the new number
    $jobs = ops_all("SELECT id FROM jobs WHERE boss_id=? AND (closed_flag=0 OR closed_flag IS NULL)", [$old['id']]);
    foreach ($jobs as $j) {
        $pdo->prepare("UPDATE jobs SET boss_id=? WHERE id=?")->execute([$newId, $j['id']]);
        $pdo->prepare("UPDATE voucher_entries SET boss_id=?, file_no=? WHERE job_id=? AND boss_id=?")->execute([$newId, $newNo, $j['id'], $old['id']]);
    }
    flash("Renewed to {$newNo}. " . count($jobs) . " open job(s) carried forward; the old number {$old['boss_number']} stays visible.");
    redirect('/profitability?boss=' . $newId);
}

// ---------------------------------------------------------------------------
//  Pending tasks — the current user's actionable work, shown on every dashboard.
//  A short, honest list: what is waiting on ME right now (to vet, to approve, to
//  fix, to issue, to release), each a count linking straight to it. Scoped to the
//  user's offices/SBUs, and every count guarded so a missing module never breaks
//  the home page. Empty list → "all caught up".
// ---------------------------------------------------------------------------
function ops_pending_tasks() {
    $u = function_exists('current_user') ? current_user() : null;
    if (!$u) return [];
    $tasks = [];
    $cnt = function($sql, $args = []) { try { return (int) ops_val($sql, $args); } catch (Throwable $e) { return 0; } };
    // One place to add a task, so nothing shows a zero and nothing is added twice.
    // $lane groups the task on the My Work page (do / reports / jobs / money / quality).
    // It is an extra key only — the dashboard panel ignores it (backward compatible).
    // V76 (demo check, 12 Dec 2026) — a task is listed only when its screen opens for this
    // person (route_door_ok, the same door every menu tile and Home box uses). A task
    // whose screen would refuse them is no task: on Sales home the card was removed by
    // links_only_open() and left an empty "Your pending tasks" with no "caught up" line.
    $add = function($n, $icon, $label, $sub, $href, $tone, $lane = 'do') use (&$tasks) {
        $n = (int)$n; if ($n <= 0) return;
        if (function_exists('route_door_ok') && !(function_exists('is_master') && is_master()) && !route_door_ok((string)$href)) return;
        $tasks[] = ['icon'=>$icon, 'n'=>$n, 'label'=>$label, 'sub'=>$sub, 'href'=>$href, 'tone'=>$tone, 'lane'=>$lane];
    };
    $myId   = (int)($u['id'] ?? 0);
    $insId  = (int)($u['inspector_id'] ?? 0);
    // Name/username, used to match the free-text owner fields on CAPA & complaints.
    $myName = function_exists('user_name') ? trim((string)user_name($u)) : trim((string)($u['username'] ?? ''));

    // ---- My own written-down tasks (Phase 3 §26) ---------------------------
    // The one derived count fed back from the persisted task store, so a person's
    // own follow-ups sit alongside the system-derived approvals on My Work.
    if (function_exists('task_open_count'))
        $add(task_open_count($myId), '✅', 'my tasks', 'follow-ups you added and haven\'t ticked off', '/tasks', 'info', 'do');

    // Milestones reached and ready to bill (owner, 12 Nov 2026) — Finance's to-do.
    if (function_exists('ms_ready_to_bill_count') && function_exists('billunit_can_invoice') && billunit_can_invoice())
        $add(ms_ready_to_bill_count(), '🏁', 'milestones ready to bill', 'reached and confirmed — put them on an invoice', '/billable-events#due', 'warn', 'money');

    //  ---- INTERVIEWS I AM SITTING ON (UAT A9, 2026-10-18) -------------------
    //
    //    "Even the panel people are not reflected any details of the today
    //     scheduled interviews on there dashboard or daily task."
    //
    //  They could not be. The panel was stored as a comma-joined string of
    //  NAMES, so "which interviews is this person on" had no answer that was
    //  safe to give — two people share a name, people get renamed. The ids are
    //  kept now (see lib/recruit_iv.php), and this is the first thing to use
    //  them: an interviewer opens My Work and sees the ones they must attend.
    //
    //  Scoped to the person asking, so it reveals nobody else's panels, and the
    //  window is the next seven days — far enough ahead to prepare, near enough
    //  to still be "what I must do".
    if (function_exists('iv_my_upcoming')) {
        try {
            $ivMine = iv_my_upcoming($myId, 7);
            if ($ivMine) {
                $ivToday = 0;
                $today = date('Y-m-d');
                foreach ($ivMine as $r) if (substr((string)$r['scheduled_at'], 0, 10) === $today) $ivToday++;
                $add(count($ivMine), '🎤', count($ivMine) === 1 ? 'interview to attend' : 'interviews to attend',
                     $ivToday > 0 ? $ivToday . ' of them today — you are on the panel'
                                  : 'you are on the panel, in the next 7 days',
                     '/my-interviews', $ivToday > 0 ? 'warn' : 'info', 'do');
            }
        } catch (Throwable $e) { /* never let this take My Work down */ }
    }

    // ---- Costings sent back (owner, 14 Nov 2026: "notification shall be sent to the Y"; "Dashboard and email")
    //  The preparer: to revise it. Everyone who had approved it: it will come back to them. Until resubmitted.
    if (function_exists('pc_sent_back_for_me')) {
        $sb = pc_sent_back_for_me();
        if ($sb['revise'])   $add(count($sb['revise']), '↩', count($sb['revise']) === 1 ? 'costing sent back — revise it' : 'costings sent back — revise them',
            'sent back by an approver; open, revise and submit again', count($sb['revise']) === 1 ? '/project-costing?id=' . (int)$sb['revise'][0]['id'] : '/project-costings?status=REJECTED', 'bad');
        if ($sb['approved']) $add(count($sb['approved']), '↩', count($sb['approved']) === 1 ? 'costing you approved was sent back' : 'costings you approved were sent back',
            'being revised — it comes back to every level, yours included', count($sb['approved']) === 1 ? '/project-costing?id=' . (int)$sb['approved'][0]['id'] : '/project-costings?status=REJECTED', 'info');
    }

    // ---- Approvals waiting on ME -------------------------------------------
    //  Owner, 12 Nov 2026 — "All the pending task like Project costing approval is
    //  not shown on the dashboard of the Branch manager or the approval hierarchy.
    //  All approval pending under any designations or level must show as pending
    //  task on their individual dashboard." Only quotations were counted here;
    //  costings, recruitment, deal stages and lead reassignments were only on the
    //  Approvals page. Every queue now comes from the one list that page uses
    //  (approvals_hub_sections), so the dashboard and the page always agree.
    if (function_exists('approvals_hub_sections')) {
        $hubLook = [
            'quotes'        => ['🧾', 'quotes to approve', 'quotations waiting at your approval level', '/quotes?mine=approve'],
            'costings'      => ['📐', 'project costings to approve', 'costings waiting at your approval level', '/approvals'],
            'recruit'       => ['🧑‍💼', 'recruitment approvals', 'hiring requests, requisitions, offers or salaries waiting on you', '/my-approvals'],
            'gates'         => ['🛂', 'deals to approve', 'deals held at a stage until you agree', '/approvals'],
            'lead_reassign' => ['🔁', 'lead reassignments', 'leads waiting for you to approve a new owner', '/approvals'],
            'vouchers'      => ['🧾', 'vouchers to approve', 'expense vouchers waiting at your approval level', '/vouchers'],
        ];
        try {
            foreach (approvals_hub_sections() as $sec) {
                //  Contract openings are counted below, split into endorse / approve (Stage 4 lists them in the inbox too).
                if ($sec['key'] === 'contracts') continue;
                $lk = $hubLook[$sec['key']] ?? ['✔', strtolower((string)$sec['title']) . ' to approve', (string)$sec['sub'], '/approvals'];
                $n = count($sec['items']);
                //  One item: open it directly, so the approver is one tap from deciding.
                $href = $lk[3];
                if ($n === 1) {
                    $it = $sec['items'][0];
                    if ($sec['key'] === 'quotes' && !empty($it['id'])) $href = '/quote?id=' . (int)$it['id'];
                    elseif ($sec['key'] === 'costings' && !empty($it['id'])) $href = '/project-costing?id=' . (int)$it['id'];
                    elseif ($sec['key'] === 'vouchers' && !empty($it['id'])) $href = '/voucher?id=' . (int)$it['id'];
                }
                $add($n, $lk[0], $lk[1], $lk[2], $href, 'info');
            }
        } catch (Throwable $e) { /* never let this take the dashboard down */ }
    } elseif (function_exists('crm_quotes_awaiting_me')) {
        $add(crm_quotes_awaiting_me(), '🧾', 'quotes to approve', 'quotations awaiting your approval', '/quotes?mine=approve', 'info');
    }

    // Accepted quotes waiting for a contract number — the Accounts hand-off, so a
    // won order does not sit unregistered. Shown to whoever may register a
    // contract (Finance / admin).
    if (function_exists('quotes_awaiting_contract_count') && (can('crm.contract.register') || is_master()))
        $add(quotes_awaiting_contract_count(), '📄', 'contracts to register', 'accepted quotes waiting for a contract number', '/quotes?mine=contract', 'warn');
    //  Owner, 6 Dec 2026 (G-h): contracts whose value may still include GST — Finance checks and
    //  corrects each by amendment (the list is on Accounts' own contract screen).
    if (function_exists('contracts_value_may_include_gst') && (can('crm.contract.register') || is_master())) {
        $gstN = 0; try { $gstN = count(contracts_value_may_include_gst()); } catch (Throwable $e) {}
        $add($gstN, '₹', $gstN === 1 ? 'contract whose value may include GST' : 'contracts whose value may include GST',
             'saved before the no-GST rule — check and correct by amendment', '/contracts-to-register#gst', 'warn', 'money');
    }
    //  A contract opened, and nobody has raised its first work order: the coordinator's
    //  cue (it used to arrive by e-mail only). One contract → straight to its form.
    if (function_exists('contracts_awaiting_first_call') && (can('ops.call.create') || is_master())) {
        $freshC = contracts_awaiting_first_call();
        $add(count($freshC), '📂', count($freshC) === 1 ? 'contract opened — raise the ' . Tl('call') : 'contracts opened — raise the ' . Tlp('call'),
             'opened contracts with no ' . Tl('call') . ' raised yet',
             count($freshC) === 1 ? '/call-new?contract_id=' . (int)$freshC[0]['id'] . '&contract=' . urlencode((string)$freshC[0]['contract_number']) : '/raise-call', 'info');
    }
    //  Won deals handed to Accounts (no quotation) — registered on Accounts' own screen.
    if (function_exists('opps_awaiting_contract') && (can('crm.contract.register') || is_master())) {
        $dealsToReg = 0; try { $dealsToReg = count(opps_awaiting_contract()); } catch (Throwable $e) {}
        $add($dealsToReg, '🤝', 'won deals to register', 'won deals handed to Accounts, waiting for a contract number', '/contracts-to-register', 'warn');
    }

    // Contract openings — the company's own rule (Admin → Approvals → Sales → Contract):
    // two signatures, one, or none. Both act on the dedicated /contract-openings
    // screen, so a signer who cannot view quotations still reaches the buttons.
    // Each person is counted only what is theirs to sign NOW (contract_open_stage()),
    // so the number on the dashboard is the number of buttons on the screen.
    if (function_exists('contract_open_stage') && contract_is_signer()) {
        $first = 0; $final = 0; $midN = 0;
        try {
            foreach (ops_all("SELECT * FROM partner_contracts WHERE COALESCE(open_status,'')='PENDING' AND COALESCE(bm_approved_at,'')=''") ?: [] as $pcRow) {
                $sgNow = contract_open_stage($pcRow);
                if ($sgNow['primary'] === 'endorse') $first++; elseif ($sgNow['primary'] === 'sign') $midN++; elseif ($sgNow['primary'] === 'approve') $final++;
            }
        } catch (Throwable $e) {}
        $add($first, '✍', 'contracts to endorse', 'contract openings waiting for your first signature', '/contract-openings', 'warn');
        $add($midN, '✍', 'contracts to sign', 'contract openings waiting for your signature (between the first and the final)', '/contract-openings', 'warn');
        $add($final, '📝', 'contracts to approve', 'contract openings waiting for your approval', '/contract-openings', 'info');
    }
    // Vouchers to approve now come from the approval chain, through the hub
    // above (branch batch R5): each approver is counted the vouchers at THEIR
    // level, not every submitted voucher in the company. What is left here is
    // the payment: an approved voucher, for Finance (C3) in the offices it covers.
    if (function_exists('can_mark_voucher_paid') && (is_master() || in_array(user_role(), ['ADMIN', 'FINANCE'], true))
        && !(function_exists('licence_blocks') && licence_blocks('mod.vouchers.view'))) {
        $toPay = 0;
        try { foreach (ops_all("SELECT * FROM vouchers WHERE status='APPROVED'") ?: [] as $pv) if (can_mark_voucher_paid($pv)) $toPay++; }
        catch (Throwable $e) {}
        $add($toPay, '💳', 'vouchers to pay', 'approved expense vouchers waiting to be marked paid', '/vouchers', 'warn');
    }

    // ---- Reports (IDEMS) waiting on ME -------------------------------------
    [$scopeW, $scopeArgs] = function_exists('scope_clause') ? scope_clause('d.office_id', 'd.sbu') : ['1', []];
    $base = "FROM report_docs d WHERE d.deleted=0 AND $scopeW";
    // To vet — reports sitting with the vetting authority (only if I may vet).
    if (function_exists('idems_can_vet') && idems_can_vet())
        $add($cnt("SELECT COUNT(*) $base AND d.status='VETTING'", $scopeArgs),
            '⇋', 'to vet', 'reports with you for vetting', '/documents?status=VETTING', 'warn');
    // To approve — reports whose current step is waiting on me.
    if (function_exists('idems_awaiting_my_approval_clause')) {
        [$aw, $aa] = idems_awaiting_my_approval_clause();
        $add($cnt("SELECT COUNT(*) $base AND $aw", array_merge($scopeArgs, $aa)),
            '✔', 'reports to approve', 'reports awaiting your approval', '/documents?mine=approve', 'info');
    }
    // To issue — approved reports waiting to be finalised (only if I may finalise).
    //  V67 (owner, 10 Dec 2026): the same count as the coordinator's Home box (idems_easy_ready_to_send_count).
    if (is_master() || can('idems.finalize'))
        $add(function_exists('idems_easy_ready_to_send_count') ? idems_easy_ready_to_send_count() : $cnt("SELECT COUNT(*) $base AND d.status='APPROVED' AND COALESCE(d.finalized,0)=0", $scopeArgs),
            '📄', 'reports awaiting issue', 'approved reports to issue & send to the ' . Tl('client'), '/documents?status=APPROVED', 'ok');
    // To release — issued reports marked for a Release Note that have none yet.
    if (can('mod.idems.edit') || is_master_of('idems'))
        //  UD-08: counted under the register's own office rule (idems_doc_scope_sql), so the
        //  number equals the rows /documents?rn=pending lists.
        $add((function () use ($cnt) { [$dw, $da] = idems_doc_scope_sql(); return $cnt("SELECT COUNT(*) FROM report_docs d WHERE d.deleted=0 AND $dw AND " . idems_rn_pending_sql('d'), $da); })(),
            '📋', 'to release', 'issued reports needing a Release Note', '/documents?rn=pending', 'info');

    // ---- XC-07 (owner, 5 Dec 2026): closed deputations my office still has to invoice — its own,
    //      and the ones another office carried out for it. One number, opens exactly that list. ----
    if (can('data.credit') || can('finance.reconcile')) {
        $toInv = 0;
        try { [$bw, $ba] = billing_scope_clause('j'); $off9 = function_exists('scope_offices') ? scope_offices() : 'ALL';
              $mine = ($off9 === 'ALL' || !is_array($off9) || !$off9) ? '1=1' : billing_hold_office_sql('j') . ' IN (' . implode(',', array_map('intval', $off9)) . ')';
              $toInv = (int) ops_val("SELECT COUNT(*) FROM jobs j WHERE $bw AND $mine AND j.closed_flag=1 AND j.invoice_raised=0 AND j.credit_direction<>'GIVEN'", $ba); } catch (Throwable $e) {}
        $add($toInv, '🧾', $toInv === 1 ? 'closed ' . Tl('job') . ' to invoice' : 'closed ' . Tlp('job') . ' to invoice',
            'closed, not yet invoiced — including those another office carried out for your office', '/invoicing?f=pending', 'warn', 'money');
    }

    // ---- Owner, 6 Dec 2026: a late cancellation the coordinator marked "bill the client one visit" —
    //      Finance enters the charge (the existing "Add a charge"); the system never invents it. ----
    if (function_exists('cc_to_bill') && function_exists('billunit_can_adjust') && billunit_can_adjust()) {
        $ccB = []; try { $ccB = cc_to_bill(); } catch (Throwable $e) {}
        $add(count($ccB), '🧾', count($ccB) === 1 ? 'late cancellation to bill' : 'late cancellations to bill',
            'the coordinator chose "bill the client one visit as the contract allows" — add the charge on the ' . Tl('job') . ' (Money → Add a charge)',
            $ccB ? '/job?id=' . (int)$ccB[0]['job_id'] . '#billing' : '/invoicing', 'warn', 'money');
    }
    // ---- CR-03 (owner, 3 Dec 2026): inter-office credit waiting for MY office's answer ----
    if (function_exists('credit_waiting_for_me')) {
        $crW = 0; try { $crW = count(credit_waiting_for_me()); } catch (Throwable $e) {}
        $add($crW, '⇄', $crW === 1 ? 'credit to agree or counter' : 'credits to agree or counter',
            'another office is waiting for your answer on the inter-office credit', '/inter-office-credit#waiting', 'warn', 'money');
    }
    // ---- Owner, 4 Dec 2026: deputation changes another office asked for / instructed ----
    if (function_exists('dc_waiting_for_me')) {
        $dcW = []; try { $dcW = dc_waiting_for_me(); } catch (Throwable $e) {}
        $add(count($dcW), '⇄', count($dcW) === 1 ? 'deputation change to answer' : 'deputation changes to answer',
            'another office asked to extend, suspend or end a deputation early, or for an extra engineer', $dcW ? dc_request_link($dcW[0]) : '/jobs', 'warn', 'do');
        //  Combined visit (owner, 6 Dec 2026): the call that carried the travel left the visit — pick another.
        if (function_exists('visit_travel_to_pick')) { $vtp = []; try { $vtp = visit_travel_to_pick(); } catch (Throwable $e) {}
            $add(count($vtp), '🔗', count($vtp) === 1 ? 'combined visit needs its travel ' . Tl('call') . ' picked' : 'combined visits need their travel ' . Tl('call') . ' picked',
                'the ' . Tl('call') . ' that carried the journey was cancelled or taken out', $vtp ? '/job?id=' . (int)$vtp[0]['job_id'] . '#visit' : '/jobs', 'warn', 'do'); }
        //  Owner, 6 Dec 2026: a call I am on was cancelled, put on hold or resumed — read it, press Seen.
        if (function_exists('cc_pending_for_me')) { $ccP = []; try { $ccP = cc_pending_for_me(); } catch (Throwable $e) {}
            $add(count($ccP), '⚠', count($ccP) === 1 ? 'change to your work to acknowledge' : 'changes to your work to acknowledge',
                'a ' . Tl('call') . ' you are on was cancelled, put on hold or resumed — open Home and press Seen', '/#cc-card', 'warn', 'do'); }
        //  Owner, 5 Dec 2026 (Q5): … and the changes the other office already made (to know, not to answer).
        if (function_exists('dc_done_for_me')) { $dcD = []; try { $dcD = dc_done_for_me(); } catch (Throwable $e) {}
            $add(count($dcD), '⇄', count($dcD) === 1 ? 'deputation change done by the other office' : 'deputation changes done by the other office',
                'for your information — open it to see what changed', $dcD ? dc_request_link($dcD[0]) : '/jobs', 'info', 'do'); }
    }

    // ---- Owner, 6 Dec 2026 (d): leave marked on a day the engineer is already allocated — the
    //      executing office's coordinator changes the engineer. One card per deputation; gone once
    //      the engineer is changed for those days or the leave is taken off (read live).
    if (function_exists('leave_clashes_for_me')) {
        $lvC = []; try { $lvC = leave_clashes_for_me(); } catch (Throwable $e) {}
        foreach ($lvC as $lc) $add(count($lc['dates']), '🏖', e(leave_clash_text($lc)),
            'the leave was marked after the allocation — open the ' . Tl('job') . ' and use Change engineer', leave_clash_link($lc), 'bad', 'do');
    }
    // ---- Owner, 5 Dec 2026: missed arrivals / departures waiting for MY decision ----
    if (function_exists('mp_waiting_for_me')) {
        $mpW = 0; try { $mpW = count(mp_waiting_for_me()); } catch (Throwable $e) {}
        $add($mpW, '⏱', $mpW === 1 ? 'missed punch to approve' : 'missed punches to approve',
            'an engineer asked to add a forgotten arrival or departure', '/missed-punches', 'warn', 'do');
    }

    // ---- Owner, 6 Dec 2026: a client's portal request — only to the coordinators of the
    //      office it was routed to (the office holding its contract, else the client's home branch) ----
    if (function_exists('portal_request_waiting_for_me')) {
        $prW = []; try { $prW = portal_request_waiting_for_me(); } catch (Throwable $e) {}
        $add(count($prW), '📨', count($prW) === 1 ? 'client request to arrange' : 'client requests to arrange',
            'asked through the client portal — open it, and the ' . Tl('call') . ' form fills in', '/portal-users', 'warn', 'do');
    }
    // ---- Owner, 6 Dec 2026: a repeating schedule that could not make its call — and why ----
    if (function_exists('tosrm_recurring_problems_for_me')) {
        $rpW = []; try { $rpW = tosrm_recurring_problems_for_me(); } catch (Throwable $e) {}
        $add(count($rpW), '🔁', count($rpW) === 1 ? 'repeating ' . Tl('call') . ' not made' : 'repeating ' . Tlp('call') . ' not made',
            $rpW ? 'why: ' . $rpW[0]['last_problem'] : '', '/recurring', 'bad', 'do');
    }

    // ---- Nonconformity / customer work assigned to ME ----------------------
    // CAPA and complaints record the owner as a FREE-TEXT name, so we match on it.
    // Gate these on the EDIT capability, not just view: the screens (and their
    // handlers) require edit to act, so surfacing the task to a view-only user
    // would be a dead end — a task with no button. Showing it only to those who
    // can act keeps the list honest and avoids granting rights off a name match.
    if ($myName !== '') {
        $like = '%' . $myName . '%';
        if (can('mod.capa.edit') || is_master())
            $add($cnt("SELECT COUNT(*) FROM capa WHERE COALESCE(status,'') NOT IN ('CLOSED','CLOSED_FAILED') AND owner LIKE ?", [$like]),
                '🛠', 'corrective actions', 'CAPA assigned to you and still open', '/capa', 'warn', 'quality');
        if (can('mod.complaints.edit') || is_master())
            $add($cnt("SELECT COUNT(*) FROM complaints WHERE COALESCE(status,'')='OPEN' AND assigned_to LIKE ?", [$like]),
                '📣', 'complaints', 'complaints assigned to you to handle', '/complaints', 'warn', 'quality');
    }

    // ---- V76 — nonconformities whose next step is MINE ---------------------
    // The nonconformity page already names who does steps 1, 2 and 4 (contain, decide,
    // close — ncr_deciders(), V73). The same names now get it on their Home / My Work,
    // so the Quality Head no longer reads "all caught up" while one waits on her.
    // Step 3 (the corrective action) is the CAPA owner's and is counted above. Only a
    // person who may decide (ncr_user_can_decide) and is named for that one is counted.
    if (function_exists('ncr_user_can_decide') && function_exists('ncr_deciders') && function_exists('ncr_all')
        && function_exists('ncr_can_view') && ncr_can_view() && ncr_user_can_decide($u)) {
        try {
            $mineN = 0; $first = '';
            foreach (ncr_all('open') ?: [] as $n) {
                [$step, ] = ncr_step($n);
                if (!in_array($step, [1, 2, 4], true)) continue;
                $ids = array_map(fn($x) => (int)($x['id'] ?? 0), ncr_deciders($n));
                if (!in_array($myId, $ids, true)) continue;
                $mineN++;
                if ($first === '') $first = $n['ref'] . ' · step ' . $step . ' of 4';
            }
            $href = function_exists('ncdca_enabled') && ncdca_enabled() ? '/issues' : '/ncr';
            if (function_exists('route_door_ok') && !route_door_ok($href)) $href = '/ncr';
            if (!function_exists('route_door_ok') || route_door_ok($href))
                $add($mineN, '🧭', 'nonconformities waiting on you',
                    ($first !== '' ? $first . ' — ' : '') . 'contain it, decide what happens to the work, or close it', $href, 'warn', 'quality');
        } catch (Throwable $e) { /* a missing table never breaks Home */ }
    }

    // ---- MINE to act on (as the field engineer) ----------------------------
    if ($insId) {
        // Reports RETURNED for correction that were reset to DRAFT — a vetter returned
        // them, or an approver sent them back. Without this they look like ordinary new
        // drafts and the inspector is never told they came back. Kept separate from the
        // REJECTED tile below (disjoint status), so nothing is counted twice.
        $add($cnt("SELECT COUNT(*) FROM report_docs d WHERE d.deleted=0 AND d.status='DRAFT' AND d.inspector_id=?
                   AND (UPPER(COALESCE(d.vet_status,''))='RETURNED'
                        OR EXISTS(SELECT 1 FROM report_approvals a WHERE a.report_doc_id=d.id AND a.status='SENTBACK')"
                   //  V71 (owner, 11 Dec 2026): and a revision started because the client rejected the issued report.
                   . (function_exists('rcr_client_revision_sql') ? " OR " . rcr_client_revision_sql('d') : '') . ")", [$insId]),
            '↩', 'returned for correction', 'reports a reviewer or the client sent back to you to fix', '/documents?mine=returned', 'bad', 'reports');
        // My reports formally rejected (status stays REJECTED, shown as "Sent back").
        $add($cnt("SELECT COUNT(*) FROM report_docs d WHERE d.deleted=0 AND d.status='REJECTED' AND d.inspector_id=?", [$insId]),
            '↩', 'to fix &amp; resubmit', 'reports sent back to you', '/documents?status=REJECTED', 'bad', 'reports');
        // My open jobs still needing a report uploaded.
        $today = date('Y-m-d');
        //  TPIA Phase 1 item 18 — the same reading as "Reports to write" and the
        //  My jobs list this card opens (lib/opskpi.php), so the two always agree.
        $add(function_exists('opk_count_my_jobs') ? opk_count_my_jobs('to_write', $insId)
                 : $cnt("SELECT COUNT(*) FROM jobs WHERE inspector_id=? AND closed_flag=0 AND reporting_frequency<>'NOREPORT' AND (report_upload_date IS NULL OR report_upload_date='')", [$insId]),
            '📄', 'reports to upload', 'jobs of yours still needing a report', '/my-jobs?f=reports', 'warn', 'jobs');
        // My open jobs whose report is issued (or none needed) — ready to close and
        // record the day's expenses. Surfaced here because a job may carry several
        // reports, so closing is its own step, not a tail of issuing one report.
        $add($cnt("SELECT COUNT(*) FROM jobs j WHERE j.inspector_id=? AND j.closed_flag=0
                   AND (j.reporting_frequency='NOREPORT'
                        OR EXISTS(SELECT 1 FROM report_docs d WHERE d.job_id=j.id AND COALESCE(d.deleted,0)=0 AND COALESCE(d.finalized,0)=1))", [$insId]),
            '✅', 'jobs to close', 'work done — close the job &amp; record its expenses', '/my-jobs?f=toclose', 'info', 'jobs');
        // My vouchers still in draft (not yet submitted for approval).
        // Sent back by an approver (branch batch R5, Q3): the reason is on the voucher.
        $sentBack = 0; try { if (function_exists('vappr_migrate')) { vappr_migrate(); $sentBack = (int)ops_val("SELECT COUNT(*) FROM vouchers WHERE inspector_id=? AND status='DRAFT' AND COALESCE(sent_back_reason,'')<>''", [$insId]); } } catch (Throwable $e) {}
        $add($sentBack, '↩', $sentBack === 1 ? 'voucher sent back — correct it' : 'vouchers sent back — correct them',
            'an approver sent it back with a reason; correct and submit again', '/vouchers', 'bad', 'money');
        $add($cnt("SELECT COUNT(*) FROM vouchers WHERE inspector_id=? AND status='DRAFT'", [$insId]),
            '🧾', 'vouchers to submit', 'expense vouchers you have not submitted', '/vouchers', 'info', 'money');
    }
    return $tasks;
}
// Render the pending-tasks panel (safe to call on any dashboard).
function ops_render_pending_tasks() {
    $tasks = ops_pending_tasks();
    $tone = ['info'=>'var(--info)','warn'=>'var(--warn)','bad'=>'var(--bad)','ok'=>'var(--ok)'];
    ob_start(); ?>
    <div class="panel" style="margin-top:16px">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:<?= $tasks ? '10' : '0' ?>px">
        <h3 class="tab-sub" style="margin:0">Your pending tasks</h3>
        <a class="muted" style="font-size:12px" href="/my-work">See all in My Work →</a>
      </div>
      <?php if (!$tasks): ?>
        <p class="muted" style="margin:0;font-size:13px">✓ You’re all caught up — nothing is waiting on you right now.</p>
      <?php else: ?>
        <div style="display:flex;gap:10px;flex-wrap:wrap">
          <?php foreach ($tasks as $t): $c = $tone[$t['tone']] ?? 'var(--muted)'; ?>
            <a href="<?= e($t['href']) ?>" style="text-decoration:none;flex:1 1 150px;min-width:150px;border:1px solid var(--line);border-left:3px solid <?= $c ?>;border-radius:8px;padding:10px 12px;background:var(--soft)">
              <div style="font-size:20px;font-weight:700;color:<?= $c ?>"><?= (int)$t['n'] ?> <span style="font-size:13px;font-weight:600"><?= $t['icon'] ?></span></div>
              <div style="font-weight:600;font-size:13px;margin-top:1px"><?= $t['label'] /* pre-escaped labels */ ?></div>
              <div class="muted" style="font-size:11.5px"><?= e($t['sub']) ?></div>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
    <?php return ob_get_clean();
}

// Phase 3 §19 — the Action Centre. My Work already shows the derived "waiting on me" buckets as count
// cards; this unifies them with my individual §26 tasks into ONE priority-ordered "do this next" list —
// the thing the count cards cannot do (an overdue written-down task should out-rank a routine approval).
// It reuses ops_pending_tasks() and task_mine(); it computes no new counts of its own. Read-only.
function action_centre($limit = 12) {
    $today = date('Y-m-d');
    $soon  = date('Y-m-d', strtotime('+3 day'));
    $out = [];
    // My own written-down tasks (§26), each an individual actionable item.
    if (function_exists('task_mine')) foreach (task_mine() as $t) {
        $due = trim((string)($t['due_on'] ?? ''));
        $overdue = $due !== '' && $due < $today;
        $dueToday = $due === $today;
        // 0 overdue · 1 due today · 3 due soon · 5 dated later · 6 undated.
        $pri = $overdue ? 0 : ($dueToday ? 1 : ($due === '' ? 6 : ($due <= $soon ? 3 : 5)));
        $href = (!empty($t['entity_kind']) && !empty($t['entity_id']) && function_exists('route_for_entity'))
            ? route_for_entity($t['entity_kind'], (int)$t['entity_id']) : '/tasks';
        $out[] = ['kind'=>'task', 'priority'=>$pri, 'title'=>(string)$t['title'],
                  'sub'=>($due !== '' ? ('due ' . $due . ($overdue ? ' · overdue' : ($dueToday ? ' · today' : ''))) : 'no due date'),
                  'href'=>$href, 'tone'=>($overdue ? 'bad' : ($dueToday ? 'warn' : 'info')),
                  'due'=>$due, 'overdue'=>$overdue, 'n'=>1];
    }
    // The derived approval/action buckets, minus the §26 count (its individual items are already above).
    if (function_exists('ops_pending_tasks')) foreach (ops_pending_tasks() as $a) {
        if (($a['href'] ?? '') === '/tasks') continue;
        $tone = $a['tone'] ?? 'info';
        // A blocking/warning approval sits at 2 (below overdue/today tasks, above routine info at 4).
        $pri = ($tone === 'bad' || $tone === 'warn') ? 2 : 4;
        $out[] = ['kind'=>'approval', 'priority'=>$pri, 'title'=>trim((int)$a['n'] . ' ' . strip_tags((string)$a['label'])),
                  'sub'=>(string)($a['sub'] ?? ''), 'href'=>(string)$a['href'], 'tone'=>$tone,
                  'due'=>'', 'overdue'=>false, 'n'=>(int)$a['n'], 'icon'=>(string)($a['icon'] ?? '')];
    }
    // DEF-SAL-021 — a salesperson's own follow-ups were never here: a lead whose follow-up date has
    // come, an enquiry assigned to them with no quotation yet, a chase due on a quotation they own.
    foreach (action_centre_sales($today, $soon) as $it) $out[] = $it;
    // Priority first; within a priority, the more numerous / more overdue rises. Stable in PHP 8.
    usort($out, function ($x, $y) {
        return [$x['priority'], -(int)($x['n'] ?? 0)] <=> [$y['priority'], -(int)($y['n'] ?? 0)];
    });
    return $limit > 0 ? array_slice($out, 0, $limit) : $out;
}

// The current person's own Sales follow-ups, for action_centre(). Only what is THEIRS (they own the
// lead / quotation, or the enquiry is assigned to them), so nothing outside their own work shows.
function action_centre_sales($today, $soon) {
    $me = (int)(function_exists('current_user') ? (current_user()['id'] ?? 0) : 0);
    if (!$me) return [];
    $out = [];
    $item = function ($pri, $title, $sub, $href, $tone, $due, $n = 1) {
        return ['kind' => 'sales', 'priority' => $pri, 'title' => $title, 'sub' => $sub, 'href' => $href, 'tone' => $tone,
                'due' => $due, 'overdue' => $tone === 'bad', 'n' => $n, 'icon' => '🤝'];
    };
    try {
        $rows = ops_all("SELECT id, ref, company_name, next_action, next_action_on FROM leads
                         WHERE owner_user_id=? AND status='OPEN' AND COALESCE(next_action_on,'')<>'' AND next_action_on<=?
                         ORDER BY next_action_on LIMIT 6", [$me, $soon]) ?: [];
        foreach ($rows as $l) {
            $d = substr((string)$l['next_action_on'], 0, 10); $late = $d < $today;
            $out[] = $item($late ? 0 : ($d === $today ? 1 : 3), 'Follow up ' . $l['company_name'] . (trim((string)$l['next_action']) !== '' ? ' — ' . $l['next_action'] : ''),
                'lead ' . $l['ref'] . ' · ' . ($late ? 'was due ' . fdate($d) . ' · overdue' : ($d === $today ? 'today' : 'due ' . fdate($d))),
                '/lead?id=' . (int)$l['id'], $late ? 'bad' : ($d === $today ? 'warn' : 'info'), $d);
        }
    } catch (Throwable $e) {}
    try {
        $n = (int)ops_val("SELECT COUNT(*) FROM crm_inquiries WHERE assigned_to=? AND status='OPEN'", [$me]);
        if ($n > 0) $out[] = $item(2, $n . ' ' . ($n === 1 ? Tl('inquiry') : Tlp('inquiry')) . ' assigned to you, not quoted yet',
            'make the ' . Tl('quote') . ' or say why not', '/inquiries?st=OPEN', 'warn', '', $n);
    } catch (Throwable $e) {}
    try {
        $rows = ops_all("SELECT f.quote_id, f.due_date, f.note, q.quote_no, q.client_name FROM quote_followups f
                         JOIN quotations q ON q.id=f.quote_id
                         WHERE q.owner_id=? AND f.status='PENDING' AND COALESCE(f.due_date,'')<>'' AND f.due_date<=?
                           AND COALESCE(q.is_current,1)=1 AND q.status NOT IN ('ACCEPTED','LOST','EXPIRED')
                         ORDER BY f.due_date LIMIT 6", [$me, $today]) ?: [];
        foreach ($rows as $f) {
            $d = substr((string)$f['due_date'], 0, 10); $late = $d < $today;
            $out[] = $item($late ? 0 : 1, 'Chase ' . $f['client_name'] . ' on ' . $f['quote_no'] . (trim((string)$f['note']) !== '' ? ' — ' . $f['note'] : ''),
                ($late ? 'was due ' . fdate($d) . ' · overdue' : 'today'), '/quote?id=' . (int)$f['quote_id'] . '#revisions', $late ? 'bad' : 'warn', $d);
        }
    } catch (Throwable $e) {}
    return $out;
}

// Phase 3 §34 — the "at a glance" strip for a landing page. Dashboards already exist (Operations home,
// MIS, the §20 Command Centre); what the plain area landings lacked was any LIVE state above the
// navigation tiles. This composes what a viewer may see — their own next actions (§19), and, for a
// manager, a compact business pulse (attention count, money outstanding, platform health) — into one
// role-aware summary. It computes nothing new: it reuses action_centre / attention_summary /
// financial_rollup / system_status_worst, each already permission-aware. Read-only.
function dashboard_glance() {
    $out = ['actions' => function_exists('action_centre') ? action_centre(4) : [], 'mgmt' => null];
    $canFin = function_exists('can') && (can('dash.financial') || (function_exists('is_master') && is_master()));
    $canOps = function_exists('can') && (can('dash.operations') || (function_exists('is_admin_level') && is_admin_level()));
    if ($canFin || $canOps) {
        $attn = function_exists('attention_summary') ? attention_summary() : [];
        $hi = 0; foreach ($attn as $a) if (in_array($a['sev'] ?? '', ['bad', 'warn', 'risk'], true)) $hi++;
        $out['mgmt'] = [
            'attention'    => count($attn),
            'attention_hi' => $hi,
            'outstanding'  => ($canFin && function_exists('financial_rollup')) ? (float)(financial_rollup([])['outstanding'] ?? 0) : null,
            //  The platform's health is for the people who can open it (the
            //  system-status screen's own gate) — not a red light for everybody.
            'health'       => (function_exists('notifications_can_view') && notifications_can_view() && function_exists('system_status_worst')) ? system_status_worst() : null,
        ];
    }
    return $out;
}

// Module 34 — the business "needs attention" aggregation. Several modules already
// COMPUTE a due/overdue/expiring count, but each lived only on its own register
// screen, so a desk user's home showed open *totals* and never what was actually
// due. This fans those existing, canonical counts into one place — each item
// permission-gated by the same right its destination screen uses, each linking to
// its list, and the whole thing empty when nothing is outstanding. It is distinct
// from ops_pending_tasks() (personal approvals): this is the business signal.
// Read-only; reuses helpers, so it never re-implements a count with fresh SQL.
function attention_summary() {
    $out = [];
    $push = function ($key, $label, $n, $url, $sev = 'warn', $value = null, $sub = '') use (&$out) {
        if ((int)$n <= 0 && $value === null) return;
        $out[] = ['key' => $key, 'label' => $label, 'n' => (int)$n, 'url' => $url,
                  'sev' => $sev, 'value' => $value, 'sub' => $sub];
    };
    // Sales service-level: leads and inquiries past their agreed follow-up window.
    if (function_exists('leads_can_view') && leads_can_view()) {
        if (function_exists('leads_due_count'))     $push('leads_due', 'Leads due for follow-up', leads_due_count(), '/leads', 'speed', null, 'past their service level');
        if (function_exists('inquiries_due_count')) $push('inq_due', 'Inquiries awaiting a quote', inquiries_due_count(), '/inquiries', 'speed', null, 'past their service level');
    }
    // Commercial cover lapsing.
    if ((function_exists('can') && (can('crm.contract.register') || can('mod.clients.view'))) || is_master()) {
        if (function_exists('contracts_expiring_count')) $push('con_exp', 'Contracts expiring soon', contracts_expiring_count(), '/contract-openings', 'risk', null, 'within the warning window');
    }
    // M6 — crm.quote.create is not a module permission, and these tiles are built
    // for the pre-gate dashboard, so the Sales module is asked for first.
    if ((!function_exists('licence_module_live') || licence_module_live('quotes'))
        && ((function_exists('can') && (can('crm.quote.create') || can('mod.quotes.edit'))) || is_master())) {
        if (function_exists('quotes_expired_count')) $push('q_exp', 'Quotations lapsed', quotes_expired_count(), '/quotes', 'speed', null, 'expired without a decision');
    }
    // Money: real overdue receivables from the ledger (not the job-level proxy).
    if (function_exists('ar_can') && ar_can() && function_exists('ar_rows')) {
        try {
            $clients = ar_by_client(ar_rows('DUE', date('Y-m-d')));
            $t = ar_totals($clients);
            $od = (float)($t['overdue'] ?? 0);
            $odn = 0; foreach ($clients as $c) if ((float)$c['total'] - (float)$c['notdue'] > 0) $odn++;
            if ($od > 0) $push('ar_overdue', 'Overdue receivables', $odn, '/receivables', 'cash', fmoney_short($od), 'past due date');
        } catch (Throwable $e) {}
    }
    // Money: an invoice settled beyond its own value (GAP-035). Empty, and so
    // silent, on a clean ledger -- which is the answer the owner wants.
    if (function_exists('books_can') && books_can() && function_exists('books_overcredited')) {
        $oc = books_overcredited();
        if ($oc) $push('inv_overcredit', 'Invoices credited beyond their value', count($oc), '/invoices?f=overcredited', 'risk',
                       fmoney_short(array_sum(array_map(fn($o) => (float)$o['excess'], $oc))), 'payments and credit notes exceed the invoice');
    }
    // Competence: certificates lapsed across the workforce.
    if ((function_exists('can') && can('mod.users.view')) || (function_exists('is_admin_level') && is_admin_level()) || (function_exists('is_master_of') && is_master_of('users'))) {
        if (function_exists('competence_training_watch_counts')) {
            $c = competence_training_watch_counts();
            if (!empty($c['lapsed'])) $push('cert_lapsed', 'Certifications lapsed', (int)$c['lapsed'], '/competence', 'risk', null, 'inspectors need a refresh');
        }
    }
    // V71 (owner, 11 Dec 2026): reports a client rejected that are not yet sent back to the
    // inspector — the Client acceptance register's own door and the person's office scope.
    if (function_exists('rcr_can_view') && rcr_can_view() && function_exists('rcr_rejected_to_send_back')) {
        try { $rjN = count(rcr_rejected_to_send_back(500)); } catch (Throwable $e) { $rjN = 0; }
        $push('client_rejected', 'Client rejections not sent back', $rjN, '/report-reviews?f=rejected', 'risk', null, 'the coordinator sends each back to the inspector');
    }
    // Recruitment: interviews whose date passed with no outcome recorded.
    if ((function_exists('can') && can('mod.hiring.view')) || is_master_of('hiring')) {   // M6 — pre-gate tile
        if (function_exists('recruit_overdue_interviews_count'))
            $push('iv_overdue', 'Interviews awaiting an outcome', recruit_overdue_interviews_count(), '/recruitment', 'speed', null, 'the interview date has passed');
    }
    // Integrations: a connection that is failing or stuck (admin observability).
    if (function_exists('notifications_can_view') && notifications_can_view() && function_exists('integration_health_attention')) {
        $ib = integration_health_attention();
        if ($ib > 0) $push('integrations', 'Integrations need attention', $ib, '/integrations', 'risk', null, 'a sync is failing or stuck');
    }
    // Phase 3 §35 — self-marked attendance that looks off, for a coordinator/manager to review.
    if (function_exists('attend_review_can') && attend_review_can() && function_exists('attend_review_count')) {
        $ar = attend_review_count();
        if ($ar > 0) $push('attendance_review', 'Attendance to review', $ar, '/attendance-review', 'warn', null, 'self-marked entries that look off');
    }
    return $out;
}
// Module 46 — one passive (no network) health read across every external integration.
// Each integration already tracks its own last-sync / error / stuck-outbox, but those
// signals live only on that integration's own screen; there is no cross-integration
// view. This aggregates the existing signals (no sender/sync touched, no live API call)
// so a "did the sync break?" question is answerable in one place — the parallel of
// licence_health() (Module 36) and the notification log (Module 38).
function integration_health() {
    $out = [];
    $row = function ($key, $label, $sev, $last, $detail, $url) use (&$out) {
        $out[] = ['key'=>$key, 'label'=>$label, 'severity'=>$sev, 'last'=>(string)$last, 'detail'=>$detail, 'url'=>$url];
    };
    // Ads Pro — last successful sync + any changes that gave up retrying.
    if (function_exists('ads_on') && ads_on()) {
        $last = ''; $given = 0;
        try { $c = ads_counts(); $last = (string)($c['last'] ?? ''); } catch (Throwable $e) {}
        try { $ob = ads_outbox_counts(); $given = (int)($ob['GIVEN_UP'] ?? 0); } catch (Throwable $e) {}
        $row('adspro', 'Ads Pro', $given > 0 ? 'bad' : 'ok', $last,
             $given > 0 ? $given . ' change(s) failed to sync (gave up retrying)' : 'Syncing', '/adspro');
    }
    // MGH Books — stuck / queued outbox.
    if (function_exists('books_connected') && books_connected()) {
        $stuck = 0; $pending = 0;
        try { $b = books_outbox_counts(); $stuck = (int)($b['stuck'] ?? 0); $pending = (int)($b['PENDING'] ?? 0); } catch (Throwable $e) {}
        $row('books', 'MGH Books', $stuck > 0 ? 'bad' : ($pending > 0 ? 'warn' : 'ok'), '',
             $stuck > 0 ? $stuck . ' stuck in the outbox' : ($pending > 0 ? $pending . ' queued to push' : 'Up to date'), '/books-bridge');
    }
    // Licence auto-renew — last check-in + any error.
    if (function_exists('licsync_on') && licsync_on()) {
        $st = []; try { $st = licsync_status(); } catch (Throwable $e) {}
        $err = trim((string)($st['error'] ?? ''));
        $row('licence', 'Licence auto-renew', $err !== '' ? 'bad' : 'ok', (string)($st['last'] ?? ''),
             $err !== '' ? $err : 'Checking in', '/licence');
    }
    // Email (SMTP) — recent failed sends (from the Module 38 log).
    $smtpOn = false;
    try { $smtpOn = (bool)(function_exists('smtp_config') && smtp_config()); } catch (Throwable $e) {}
    if (!$smtpOn && getenv('OPS_MAIL_ENABLED')) $smtpOn = true;
    if ($smtpOn) {
        $failed = function_exists('email_failed_count') ? email_failed_count(7) : 0;
        $row('smtp', 'Email (SMTP)', $failed > 0 ? 'warn' : 'ok', '',
             $failed > 0 ? $failed . ' send(s) failed in the last 7 days' : 'Sending', '/notifications');
    }
    // The generic integration queue (§50) — any channel routed through it. Reports the same way the
    // bespoke outboxes do: given-up items are bad, a backlog is a warning.
    if (function_exists('webhookq_counts')) {
        try {
            $q = webhookq_counts();
            $queued = (int)($q['PENDING'] ?? 0) + (int)($q['FAILED'] ?? 0);
            $stuck  = (int)($q['stuck'] ?? 0);
            if ($stuck > 0 || $queued > 0)
                $row('webhookq', 'Integration queue', $stuck > 0 ? 'bad' : 'warn', '',
                     $stuck > 0 ? $stuck . ' gave up delivering' : $queued . ' waiting to deliver', '/integrations');
        } catch (Throwable $e) {}
    }
    // Presence-only integrations (no passive failure signal).
    if (function_exists('billing_configured') && billing_configured()) $row('billing', 'Razorpay billing', 'ok', '', 'Connected', '/billing');
    if (function_exists('ai_enabled') && ai_enabled())                 $row('ai', 'AI provider', 'ok', '', 'Enabled', '/ai-settings');
    return $out;
}
function integration_health_attention() {
    $n = 0; foreach (integration_health() as $r) if ($r['severity'] !== 'ok') $n++; return $n;
}
function ops_integrations($method) {
    ops_require(notifications_can_view(), 'You cannot view integration health.');
    view('ops/integrations', ['rows' => integration_health()]);
    return true;
}

// Module 50 — one read-only "is the platform OK?" board. Every health/verdict helper
// built across the programme lives on its own screen; this fans them all into one
// place — the system-health parallel of attention_summary() (business tasks) and the
// regulatory compliance board. It calls each helper read-only and guards every one,
// so a missing subsystem is skipped, never fatal. It touches no engine and stores nothing.
function system_status() {
    $out = [];
    $add = function ($key, $label, $sev, $headline, $detail, $url) use (&$out) {
        $out[] = ['key'=>$key, 'label'=>$label, 'severity'=>$sev, 'headline'=>$headline, 'detail'=>$detail, 'url'=>$url];
    };
    // Sealed audit chain.
    if (function_exists('idems_audit_verify')) {
        try { $c = idems_audit_verify();
            if (!empty($c['skipped'])) $add('audit_chain', 'Audit trail', 'warn', 'Chain check unavailable', 'The tamper-evidence columns are not migrated yet.', '/audit-log');
            elseif (!empty($c['ok']))  $add('audit_chain', 'Audit trail', 'ok', 'Sealed and intact', ((int)($c['checked'] ?? 0)) . ' entries verify against the one before.', '/audit-log');
            else $add('audit_chain', 'Audit trail', 'bad', 'Chain broken', (int)($c['broken'] ?? 0) . ' sealed entries failed verification.', '/audit-log');
        } catch (Throwable $e) {}
    }
    // §7.11 data-integrity checks.
    if (function_exists('integrity_summary')) {
        try { $s = integrity_summary();
            $stale = function_exists('integrity_run_stale') && integrity_run_stale();
            if ((int)($s['failed'] ?? 0) > 0) $add('integrity', 'Data integrity', 'bad', (int)$s['failed'] . ' check(s) failing', 'Referential / consistency checks found a problem.', '/data-control');
            elseif ($stale)                   $add('integrity', 'Data integrity', 'warn', 'Checks are stale', 'The self-test has not run recently.', '/data-control');
            else                              $add('integrity', 'Data integrity', 'ok', 'All checks pass', (int)($s['total'] ?? 0) . ' checks, none failing.', '/data-control');
        } catch (Throwable $e) {}
    }
    // ISO / legal compliance readiness.
    if (function_exists('compliance_status') && function_exists('compliance_counts')) {
        try { $cc = compliance_counts(compliance_status());
            $sev = (int)($cc['bad'] ?? 0) > 0 ? 'bad' : ((int)($cc['warn'] ?? 0) > 0 ? 'warn' : 'ok');
            $add('compliance', 'Compliance readiness', $sev,
                 $sev === 'ok' ? 'On track' : ((int)($cc['bad'] ?? 0)) . ' need attention',
                 (int)($cc['ok'] ?? 0) . ' ok · ' . (int)($cc['warn'] ?? 0) . ' watch · ' . (int)($cc['bad'] ?? 0) . ' attention', '/compliance');
        } catch (Throwable $e) {}
    }
    // Licence / subscription.
    if (function_exists('licence_health')) {
        try { $h = licence_health();
            $add('licence', 'Licence & subscription', $h['severity'] ?? 'ok',
                 !empty($h['needs_attention']) ? ($h['headline'] ?: 'Needs attention') : 'Active',
                 (string)($h['detail'] ?? ''), (string)($h['url'] ?? '/licence'));
        } catch (Throwable $e) {}
    }
    // External integrations (worst severity across the connected ones).
    if (function_exists('integration_health')) {
        try { $rows = integration_health();
            if ($rows) {
                $bad = 0; $warn = 0; foreach ($rows as $r) { if ($r['severity'] === 'bad') $bad++; elseif ($r['severity'] === 'warn') $warn++; }
                $sev = $bad > 0 ? 'bad' : ($warn > 0 ? 'warn' : 'ok');
                $add('integrations', 'Integrations', $sev,
                     $sev === 'ok' ? 'All syncing' : (($bad + $warn) . ' need attention'),
                     count($rows) . ' connected', '/integrations');
            }
        } catch (Throwable $e) {}
    }
    //  Phase 6 · Batch 1 — the two things that used to be handled silently.
    //
    //  Reading a list no longer invents a team member, and the migration no
    //  longer forces a unique index over data it found duplicated. Both of those
    //  are only safe if the resulting backlog is VISIBLE, so both are reported
    //  here rather than being fixed behind somebody's back.
    if (function_exists('team_unlinked_logins')) {
        try { $n = count(team_unlinked_logins());
            $add('team_links', 'Team member links', $n > 0 ? 'warn' : 'ok',
                 $n > 0 ? $n . ' login(s) not on the team list' : 'Every login is on the team list',
                 $n > 0 ? 'They will not be offered for inspection allocation until they are linked.'
                        : 'Every active inspector login has a team-member record.', '/users');
        } catch (Throwable $e) {}
    }
    if (function_exists('connect_identity_duplicates')) {
        try { $d = connect_identity_duplicates();
            $add('identity_dups', 'Identity relationships', $d ? 'warn' : 'ok',
                 $d ? count($d) . ' duplicate relationship(s)' : 'Protected',
                 $d ? 'Two live links describe the same person. Resolve them by hand — nothing is merged automatically — and the database protection rebuilds itself.'
                    : 'One live relationship per person, enforced by the database.', '/connect-identity');
        } catch (Throwable $e) {}
    }
    // Email delivery.
    if (function_exists('email_failed_count')) {
        try { $f = email_failed_count(7);
            $add('email', 'Email delivery', $f > 0 ? 'warn' : 'ok',
                 $f > 0 ? $f . ' failed in 7 days' : 'Sending', 'From the notification log.', '/notifications');
        } catch (Throwable $e) {}
    }
    // Profit-engine consistency (salary-gated, like /profitability).
    if (function_exists('profit_reconciliation') && function_exists('can_see_salary') && can_see_salary()) {
        try { $pr = profit_reconciliation();
            // §28 — when unified truth is on, every screen reads the canonical engine, so the drift the
            // partial formula would have shown is no longer live: report reconciled.
            $unified = function_exists('finance_truth_unified') && finance_truth_unified();
            $ok = $unified || !empty($pr['consistent']);
            $add('profit', 'Profit-figure consistency', $ok ? 'ok' : 'warn',
                 $ok ? ($unified ? 'Unified' : 'Reconciled') : 'Screens disagree',
                 $unified ? 'Every dashboard reads the one canonical engine (§28 unified truth is on).'
                          : (!empty($pr['consistent']) ? 'Every screen matches the canonical engine.' : 'Some screens overstate profit vs the canonical engine.'),
                 '/profitability');
        } catch (Throwable $e) {}
    }
    // §29 — recognised-revenue reconciliation: where a job's legacy invoice figure
    // matches neither the net nor the gross books-ledger total. Advisory only; it
    // changes no number (converging the readers is §28, sign-off-gated).
    if (function_exists('revrecon_count') && function_exists('can_see_salary') && can_see_salary()) {
        try { $rc = revrecon_count();
            $add('rev_recon', 'Revenue reconciliation', $rc > 0 ? 'warn' : 'ok',
                 $rc > 0 ? $rc . ' job(s) disagree' : 'Ledger reconciled',
                 $rc > 0 ? 'The legacy per-job invoice figure differs from the books ledger — review before it is trusted.'
                         : 'Every job\'s legacy invoice figure matches the books ledger.', '/data-control');
        } catch (Throwable $e) {}
    }
    // P8 — cost-side twin: where a job's legacy sub-contractor cost differs from the
    // committed cost ledger. Advisory only; changes no number.
    if (function_exists('costrecon_count') && function_exists('can_see_salary') && can_see_salary()) {
        try { $cc = costrecon_count();
            $add('cost_recon', 'Cost reconciliation', $cc > 0 ? 'warn' : 'ok',
                 $cc > 0 ? $cc . ' job(s) disagree' : 'Costs reconciled',
                 $cc > 0 ? 'A job\'s legacy sub-contractor cost differs from what a committed cost run put in the ledger — review before it is trusted.'
                         : 'Every job\'s sub-contractor cost matches the committed cost ledger.', '/cost-reconciliation');
        } catch (Throwable $e) {}
    }
    // P8 — reimbursables recorded on both doors (closure expenses + inspector voucher).
    // Advisory: profit sums both, so each flagged job needs a human to confirm they are
    // different trips, not the same one twice.
    if (function_exists('cost_dualwrite_count') && function_exists('can_see_salary') && can_see_salary()) {
        try { $dw = cost_dualwrite_count();
            $add('reimb_dedup', 'Reimbursable duplication', $dw > 0 ? 'warn' : 'ok',
                 $dw > 0 ? $dw . ' job(s) both-sided' : 'No duplication',
                 $dw > 0 ? 'Reimbursables sit on both the closure expenses and the voucher for these jobs — reconcile each before its profit is trusted.'
                         : 'No job records reimbursables on both doors.', '/reimbursable-dedup');
        } catch (Throwable $e) {}
    }
    return $out;
}
function system_status_worst() {
    $rank = ['ok'=>0, 'warn'=>1, 'bad'=>2]; $w = 'ok';
    foreach (system_status() as $r) if (($rank[$r['severity']] ?? 0) > $rank[$w]) $w = $r['severity'];
    return $w;
}
function ops_system_status($method) {
    ops_require(notifications_can_view(), 'You cannot view system status.');
    view('ops/system_status', ['rows' => system_status()]);
    return true;
}

// Phase 3 §20 — the Command Centre. The management counterpart to My Work's §19 Action Centre: one
// "state of the business" board that COMPOSES the three aggregators that already exist — the business
// "needs attention" band (attention_summary, Module 34), the money movement (financial_rollup, §27) and
// the platform health (system_status, Module 50) — into distinct sections. It keeps business and
// technical health SEPARATE (the §20/§21 rule) rather than blending them into one score. It computes
// nothing new; it reads the three and lays them out. Read-only.
function command_centre() {
    return [
        'business'     => function_exists('attention_summary') ? attention_summary() : [],
        'money'        => function_exists('financial_rollup') ? financial_rollup([]) : null,
        'health'       => function_exists('system_status') ? system_status() : [],
        'health_worst' => function_exists('system_status_worst') ? system_status_worst() : 'ok',
    ];
}
function ops_command_centre($method) {
    // Management surface — the same audience as the operations/financial dashboards.
    // B9-4 — explain rather than bounce (the decision itself is unchanged).
    if (!(((function_exists('can') && (can('dash.operations') || can('dash.financial'))) || is_admin_level()))) {
        if (function_exists('ops_access_notice')) return ops_access_notice('Command Centre', 'This board isn’t available to your role.');
        ops_require(false, 'You cannot open the command centre.');
    }
    view('ops/command_centre', command_centre());
    return true;
}

// Module 38 — who can read the notification log (the outbox over email_log).
function notifications_can_view() {
    return is_master()
        || (function_exists('can') && (can('idems.audit.view') || can('settings.manage')))
        || (function_exists('is_admin_level') && is_admin_level());
}
//  Owner, 9 Dec 2026 (V61 item 6c): an e-mail a test copy or the demo site holds back ON PURPOSE
//  (ops_mail writes "not sent: this is a test copy …") is not a failure. It is counted as "held";
//  "failed" is only a real send that did not go.
function email_held_sql() { return "COALESCE(error,'') LIKE 'not sent: this is a test copy%'"; }
// Module 38 — count of failed sends in the last N days (for a surface/alert).
function email_failed_count($days = 7) {
    try {
        $since = date('c', strtotime('-' . max(1, (int)$days) . ' days'));
        return (int)ops_val("SELECT COUNT(*) FROM email_log WHERE sent_ok=0 AND NOT (" . email_held_sql() . ") AND created_at >= ?", [$since]);
    } catch (Throwable $e) { return 0; }
}
// Module 38 — the notification / outbox log. Every ops_mail() call is already
// written to email_log (recipient, subject, kind, sent_ok, error) — but it was
// displayed NOWHERE, so "did the client actually get the report-issued email?" and
// "did last night's reminders go out, or did SMTP fail?" were answerable only by
// raw SQL. This is the read-only view over that existing table. It touches no
// sender and stores nothing new.
function ops_notifications($method) {
    ops_require(notifications_can_view(), 'You cannot view the notification log.');
    $kind   = trim((string)($_GET['kind'] ?? ''));
    $failed = ($_GET['failed'] ?? '') === '1';
    $q      = trim((string)($_GET['q'] ?? ''));
    $w = ['1=1']; $a = [];
    if ($kind !== '')  { $w[] = 'kind = ?';    $a[] = $kind; }
    if ($failed)       { $w[] = 'sent_ok = 0 AND NOT (' . email_held_sql() . ')'; }
    if ($q !== '')     { $w[] = '(to_addr LIKE ? OR cc_addr LIKE ? OR subject LIKE ?)';
                         $like = '%' . $q . '%'; array_push($a, $like, $like, $like); }
    $where = implode(' AND ', $w);
    $rows = [];
    try { $rows = ops_all("SELECT id, to_addr, cc_addr, subject, kind, sent_ok, error, created_at
                           FROM email_log WHERE $where ORDER BY id DESC LIMIT 400", $a) ?: []; }
    catch (Throwable $e) { $rows = []; }
    $since30 = date('c', strtotime('-30 days'));
    $stats = ['total'=>0, 'sent'=>0, 'failed'=>0, 'norecip'=>0, 'held'=>0];
    try {
        $stats['total']  = (int)ops_val("SELECT COUNT(*) FROM email_log WHERE created_at >= ?", [$since30]);
        $stats['sent']   = (int)ops_val("SELECT COUNT(*) FROM email_log WHERE created_at >= ? AND sent_ok=1", [$since30]);
        $stats['failed'] = (int)ops_val("SELECT COUNT(*) FROM email_log WHERE created_at >= ? AND sent_ok=0 AND NOT (" . email_held_sql() . ")", [$since30]);
        $stats['held']   = (int)ops_val("SELECT COUNT(*) FROM email_log WHERE created_at >= ? AND sent_ok=0 AND " . email_held_sql(), [$since30]);
        $stats['norecip']= (int)ops_val("SELECT COUNT(*) FROM email_log WHERE created_at >= ? AND sent_ok=0 AND error LIKE '%recipient%'", [$since30]);
    } catch (Throwable $e) {}
    $kinds = [];
    try { $kinds = array_column(ops_all("SELECT DISTINCT kind FROM email_log WHERE COALESCE(kind,'')<>'' ORDER BY kind") ?: [], 'kind'); }
    catch (Throwable $e) {}
    view('ops/notifications', ['rows'=>$rows, 'stats'=>$stats, 'kinds'=>$kinds,
        'kind'=>$kind, 'failed'=>$failed, 'q'=>$q]);
    return true;
}

function ops_reports() {
    ops_require(can('dash.operations') || can('dash.financial') || can('dash.utilization') || can('dash.people'), 'You do not have dashboard access.');
    $seeFin = can('dash.financial'); $seeSalary = can('data.salary');
    // ---- filters ----
    $F = [
        'fy'    => $_GET['fy'] ?? current_fy(),
        'month' => $_GET['month'] ?? '',
        'office'=> $_GET['office'] ?? '',
        'sbu'   => $_GET['sbu'] ?? '',
        'insp'  => $_GET['insp'] ?? '',
        'act'   => $_GET['act'] ?? '',
        'itype' => $_GET['itype'] ?? '',
        'client'=> $_GET['client'] ?? '',
    ];
    [$fyFrom, $fyTo] = fy_range($F['fy']);
    // ---- scoped data ----
    [$scopeW, $scopeArgs] = scope_clause('j.executing_office_id', 'j.sbu');
    //  Stage 1 B1/B2: the MIS reads the same definitions as the Operations home
    //  (lib/opskpi.php) — a cancelled job is not open or overdue; "No engineer yet"
    //  is the same rule as the card. The MIS keeps its own FY / month / office filters.
    $opkJ = function_exists('opk_job_pred')
        ? "(CASE WHEN " . opk_job_pred('jobs_overdue') . " THEN 1 ELSE 0 END) opk_jobs_overdue, (CASE WHEN " . opk_job_live_sql('j') . " THEN 0 ELSE 1 END) opk_cancelled,"
        : "0 opk_jobs_overdue, 0 opk_cancelled,";
    $opkC = function_exists('opk_call_pred')
        ? ", (CASE WHEN " . opk_call_pred('no_engineer') . " THEN 1 ELSE 0 END) opk_no_engineer"
        : ", NULL opk_no_engineer";
    $jobs = ops_all("SELECT j.*, $opkJ i.salary_ctc, i.name inspector_name, i.id ins_id, i.trade_id, bp.legal_name client_name, bp.display_name client_disp,
        c.client_id, c.region, o.name office_name, bn.boss_number FROM jobs j LEFT JOIN inspectors i ON i.id=j.inspector_id
        LEFT JOIN calls c ON c.id=j.call_id LEFT JOIN business_partners bp ON bp.id=c.client_id
        LEFT JOIN boss_numbers bn ON bn.id=j.boss_id
        LEFT JOIN offices o ON o.id=j.executing_office_id WHERE $scopeW", $scopeArgs);
    [$cScopeW, $cScopeArgs] = scope_clause('c.executing_office_id', 'c.sbu');
    $calls = ops_all("SELECT c.*, (SELECT COUNT(*) FROM jobs j WHERE j.call_id=c.id AND j.scheduled_date<>'') sched_jobs $opkC
        FROM calls c WHERE $cScopeW", $cScopeArgs);
    // ---- apply filters in PHP (FY/month/office/sbu/inspector/activity/type) ----
    $filt = function($rows) use ($F, $fyFrom, $fyTo) {
        return array_values(array_filter($rows, function($r) use ($F, $fyFrom, $fyTo) {
            $d = isset($r['job_code']) ? job_eff_date($r) : (($r['call_received_date'] ?? '') ?: substr($r['created_at'] ?? '', 0, 10));
            if ($d) { if ($d < $fyFrom || $d > $fyTo) return false; if ($F['month'] !== '' && (int)substr($d,5,2) !== (int)$F['month']) return false; }
            if ($F['office'] !== '' && (int)($r['executing_office_id'] ?? 0) !== (int)$F['office']) return false;
            if ($F['sbu'] !== '' && ($r['sbu'] ?? '') !== $F['sbu']) return false;
            if ($F['insp'] !== '' && (int)($r['inspector_id'] ?? 0) !== (int)$F['insp']) return false;
            if ($F['client'] !== '' && (int)($r['client_id'] ?? 0) !== (int)$F['client']) return false;
            if ($F['act'] !== '' && (int)($r['activity_id'] ?? 0) !== (int)$F['act']) return false;
            if ($F['itype'] !== '' && ($r['inspection_type'] ?? '') !== $F['itype']) return false;
            return true;
        }));
    };
    $jobs = $filt($jobs); $calls = $filt($calls);
    $tatThresh = (int)setting_get('tat_threshold_days', 3);

    // ---- OPERATIONS ----
    $op = ['calls'=>count($calls), 'pending'=>0, 'open'=>0, 'closed'=>0, 'overdue'=>0, 'tatOn'=>0, 'tatLate'=>0, 'tatTotal'=>0, 'tatSum'=>0];
    foreach ($calls as $c) {
        if ($c['opk_no_engineer'] !== null) { if ((int)$c['opk_no_engineer'] === 1) $op['pending']++; }
        elseif ((int)$c['sched_jobs'] === 0 && ($c['status'] ?? '') !== 'CLOSED') $op['pending']++;
    }
    $today = date('Y-m-d');
    foreach ($jobs as $j) {
        if (!empty($j['opk_cancelled'])) continue;   // a cancelled job is neither open, closed nor overdue
        if ($j['closed_flag']) { $op['closed']++; if ($j['tat_days']!==null){ $op['tatTotal']++; $op['tatSum']+=(int)$j['tat_days']; if ((int)$j['tat_days']<=$tatThresh) $op['tatOn']++; else $op['tatLate']++; } }
        else { $op['open']++; if ((int)$j['opk_jobs_overdue'] === 1) $op['overdue']++; }
    }

    // ---- FINANCIAL ----
    $fin = ['credit'=>0,'recv'=>0,'given'=>0,'labour'=>0,'exp'=>0,'subcon'=>0,'profit'=>0,'bySbu'=>[],'byOffice'=>[],'byClient'=>[],'byProject'=>[],'expHead'=>['travel'=>0,'local'=>0,'food'=>0,'lodging'=>0,'misc'=>0],'expHeadExtra'=>[],
        'invoiced'=>0,'paid'=>0,'outstanding'=>0,'overdue'=>0,'creditRecvCnt'=>0,'creditPendCnt'=>0];
    $byInspector=[]; $todayD=date('Y-m-d');
    foreach ($jobs as $j) {
        // The office whose books this reader is entitled to. job_profit() has always
        // accepted one and done the right thing with it — this report simply never
        // passed it, so every total here was the COMPANY's view handed to whoever
        // opened the page. One argument moves credit, revenue, the business-unit
        // split and the per-office split onto the right side of the boundary at once.
        $revOff = function_exists('reports_revenue_office') ? reports_revenue_office($j) : null;
        $p = job_profit($j, $revOff);
        $fin['credit']+=$p['credit']; $fin['labour']+=$p['labour']; $fin['exp']+=$p['expenses']; $fin['subcon']+=$p['subcon']; $fin['profit']+=$p['profit'];
        if (($j['credit_direction']??'')==='GIVEN') $fin['given']+=$p['credit']; else $fin['recv']+=$p['credit'];
        // invoicing / payment / inter-office credit
        // Invoicing and payment are the CONTRACTING office's business: it raises the
        // invoice to the client and receives the money. An office that only carried
        // the work out is owed a credit, not an invoice, so these figures are not
        // its own and are not added to its totals.
        $holdsInvoice = ($revOff === null) || (int)($j['contracting_office_id'] ?? 0) === (int)$revOff
                        || (int)($j['contracting_office_id'] ?? 0) === 0;
        if ($holdsInvoice && !empty($j['invoice_raised'])) { $fin['invoiced']+=(float)$j['invoice_amount']; if (empty($j['payment_received']) && ($j['invoice_due_date']??'') && $j['invoice_due_date']<$todayD) $fin['overdue']++; }
        if ($holdsInvoice && !empty($j['payment_received'])) $fin['paid']+=(float)$j['payment_amount'];
        if (($j['credit_direction']??'')!=='GIVEN' && (($j['executing_office_id']??null))) { if (!empty($j['credit_received'])) $fin['creditRecvCnt']++; else $fin['creditPendCnt']++; }
        $sk=$j['sbu']?:'—'; $fin['bySbu'][$sk]=($fin['bySbu'][$sk]??0)+$p['credit'];
        $ok=$j['office_name']?:'Ahmedabad'; $fin['byOffice'][$ok]=($fin['byOffice'][$ok]??0)+$p['credit'];
        // Revenue = invoiced value where raised, else expected credit. Grouped by
        // customer (top-10 chart) and by project/contract number (revenue-by-project chart).
        //
        // On a CROSS-OFFICE job the invoiced value belongs to the office that holds
        // the client's order, not to the office that carried the work out. The
        // detail screens have honoured that for a long time; this total did not, so
        // a branch manager could read another branch's client-billable figure off
        // the Top-10-customers chart with the customer named beside it. It asks the
        // same reader the job screen asks, for the office doing the reading.
        $rev = (float) ($p['revenue'] ?? 0);
        if ($rev<=0) $rev=$p['credit'];
        if ($rev!=0){ $ck=$j['client_disp']?:($j['client_name']?:'(no client)'); $fin['byClient'][$ck]=($fin['byClient'][$ck]??0)+$rev;
            $pk=$j['boss_number']?:('(no ' . Tl('boss') . ')'); $fin['byProject'][$pk]=($fin['byProject'][$pk]??0)+$rev; }
        foreach (ops_all("SELECT * FROM expenses WHERE job_id=?", [$j['id']]) as $x) {
            foreach (['travel','local','food','lodging','misc'] as $h) $fin['expHead'][$h]+=(float)$x[$h];
            foreach (expense_extra_decode($x['extra'] ?? '') as $code=>$amt) $fin['expHeadExtra'][$code]=($fin['expHeadExtra'][$code]??0)+(float)$amt;
        }
        $key=$j['ins_id']?:0;
        if (!isset($byInspector[$key])) $byInspector[$key]=['name'=>$j['inspector_name']?:'(unassigned)','credit'=>0,'cost'=>0,'exp'=>0,'profit'=>0,'jobs'=>0,'mandays'=>0];
        $byInspector[$key]['credit']+=$p['credit'];$byInspector[$key]['cost']+=$p['labour'];$byInspector[$key]['exp']+=$p['expenses'];$byInspector[$key]['profit']+=$p['profit'];$byInspector[$key]['jobs']++;$byInspector[$key]['mandays']+=$p['mandays'];
    }
    $recF=$F['fy']; // reconciliation is by month string; keep simple totals across scope for now
    $fin['reconRecv']=(float)ops_val("SELECT COALESCE(SUM(credit_actual),0) FROM credit_recon WHERE direction='RECEIVED'");
    $fin['reconGiven']=(float)ops_val("SELECT COALESCE(SUM(credit_actual),0) FROM credit_recon WHERE direction='GIVEN'");

    // ---- Loaded cost distributed across each engineer's tagged Business Units (monthly snapshot) ----
    // An inspector tagged to multiple Business Units has their monthly loaded cost split
    // equally across those Business Units, so cost shows where the head-count sits — not
    // only where jobs happened to land. Respects Business Unit scope + the Business Unit/inspector filter.
    $fin['costBySbu']=[]; $fin['costBySbuTotal']=0;
    if ($seeSalary) {
        $scopeSbuSet = scope_sbus();
        foreach (ops_all("SELECT id, sbus, sbu, home_office_id, salary_ctc + COALESCE(agency_cost,0) salary_ctc FROM inspectors WHERE COALESCE(NULLIF(status,''),'ACTIVE')='ACTIVE'") as $ins) {
            if ($F['insp']!=='' && (int)$ins['id']!==(int)$F['insp']) continue;
            $ctc=(float)($ins['salary_ctc'] ?? 0); if ($ctc<=0) continue;
            // The engineer's own office decides its overhead %, exactly as the
            // job-level cost does. Reading the constant here made this one panel
            // disagree with every other figure on the screen.
            $loadedMonthly=($ctc/12)*(1+office_overhead_pct($ins['home_office_id'] ?? null)/100);
            $sbus=array_values(array_filter(array_map('trim', explode(',', ($ins['sbus'] ?: ($ins['sbu'] ?? ''))))));
            if (!$sbus) $sbus=['—'];
            if ($scopeSbuSet!=='ALL') $sbus=array_values(array_intersect($sbus,$scopeSbuSet));
            if ($F['sbu']!=='') $sbus=in_array($F['sbu'],$sbus,true)?[$F['sbu']]:[];
            if (!$sbus) continue;
            $share=$loadedMonthly/count($sbus);
            foreach ($sbus as $s){ $fin['costBySbu'][$s]=($fin['costBySbu'][$s]??0)+$share; $fin['costBySbuTotal']+=$share; }
        }
    }

    // ---- UTILIZATION ----
    // The denominator is the PERIOD REPORTED, not the calendar month the screen is
    // opened in: a month filter → that month's working days; no month → the whole
    // financial year's. (Until 19 Oct 2026 this was always today's month — GAP-042.)
    //  Owner, 9 Dec 2026 (V61 item 4a): the same one definition as Home and MIS — field engineers only,
    //  and only the working days that have already passed (mis_working_days_elapsed).
    if ($F['month'] !== '') {
        $uy = (int)substr($fyFrom, 0, 4) + ((int)$F['month'] < (int)substr($fyFrom, 5, 2) ? 1 : 0);
        $uFrom = sprintf('%04d-%02d-01', $uy, (int)$F['month']);
        $wd = mis_working_days_elapsed($uFrom, date('Y-m-t', strtotime($uFrom)));
        $utilPeriod = date('M Y', strtotime($uFrom));
    } else {
        $wd = mis_working_days_elapsed($fyFrom, $fyTo);
        $utilPeriod = 'FY so far';
    }
    $util=[]; $mdBySbu=[]; $depMd=0;$inspMd=0;$subMd=0;
    foreach ($jobs as $j) { $md=job_mandays($j); $sk=$j['sbu']?:'—'; $mdBySbu[$sk]=($mdBySbu[$sk]??0)+$md;
        if (($j['job_type']??'')==='DEPUTATION') $depMd+=$md; else $inspMd+=$md; if ($j['subcon_id']) $subMd+=$md; }
    //  R2 (Gate 6B) — the per-person breakdown leaves out people who have not
    //  started yet. The rule lives in lib/mis.php beside the capacity denominator
    //  it has to agree with; see mis_person_utilisation() for why.
    $util = mis_person_utilisation($jobs, $wd, $F['insp']);

    // ---- PEOPLE & COMPLIANCE ----
    $certExp = ops_all("SELECT c.*, i.name inspector_name FROM inspector_certs c JOIN inspectors i ON i.id=c.inspector_id WHERE c.valid_to<>'' ORDER BY c.valid_to");
    $certSoon=[]; foreach ($certExp as $c){ $dleft=days_between($today,$c['valid_to']); if ($dleft!==null && $dleft<=90){ $c['days']=$dleft; $certSoon[]=$c; } }
    $byTrade=[]; foreach (ops_all("SELECT trade_id, COUNT(*) n FROM inspectors WHERE COALESCE(NULLIF(status,''),'ACTIVE')='ACTIVE' GROUP BY trade_id") as $r){ $byTrade[trade_label($r['trade_id'])]=$r['n']; }

    // ---- top-10 customers by revenue + revenue by project (contract number) ----
    arsort($fin['byClient']); $fin['byClientTop'] = array_slice($fin['byClient'], 0, 10, true);
    arsort($fin['byProject']); $fin['byProjectTop'] = array_slice($fin['byProject'], 0, 10, true);

    // ---- filter option lists (scope-limited) ----
    $clientOpts = ops_all("SELECT id, COALESCE(NULLIF(display_name,''), legal_name) name FROM business_partners WHERE is_client=1 AND " . partner_office_sql() . " ORDER BY name");
    $offOpts = scope_offices()==='ALL' ? offices_list() : array_filter(offices_list(), fn($o)=>in_array((int)$o['id'], scope_offices()));
    $sbuAll = lk_options_or('sbu', OPS_SBUS);
    $sbuOpts = scope_sbus()==='ALL' ? $sbuAll : array_intersect_key($sbuAll, array_flip(scope_sbus()));

    view('ops/reports', [
        'F'=>$F, 'seeFin'=>$seeFin, 'seeSalary'=>$seeSalary, 'tatThresh'=>$tatThresh,
        'op'=>$op, 'fin'=>$fin, 'byInspector'=>$byInspector, 'util'=>$util, 'utilPeriod'=>$utilPeriod ?? '', 'mdBySbu'=>$mdBySbu,
        'depMd'=>$depMd, 'inspMd'=>$inspMd, 'subMd'=>$subMd, 'certSoon'=>$certSoon, 'byTrade'=>$byTrade,
        'fyOpts'=>fy_options(6), 'offOpts'=>$offOpts, 'sbuOpts'=>$sbuOpts, 'clientOpts'=>$clientOpts,
        'inspOpts'=>inspectors_list(false), 'actType'=>lk_type('activity'),
        'itypeOpts'=>lk_options_or('inspection_type', INSPECTION_TYPES),
        'canOps'=>can('dash.operations'),'canUtil'=>can('dash.utilization'),'canPeople'=>can('dash.people'),
        'hideCerts'=>((current_user()['role'] ?? '')==='BUSINESS_DIRECTOR'),
    ]);
}

// ---- Users, roles, access --------------------------------------------------
// ---------------------------------------------------------------------------
//  Turning what was typed back into a user row
//
//  When a save is refused the form has to be redrawn with what the person
//  typed, or they lose it. But the posted data and the stored row are different
//  shapes: the tick-lists (permissions, offices, Business Units) arrive as arrays while
//  the row keeps them comma-separated, and the sentinel values from the
//  "+ add one" dropdowns are not ids at all. Handing the raw post straight to
//  the form crashes it on the first field that expects a string.
//
//  So the conversion happens here, once, in the direction the form needs.
// ---------------------------------------------------------------------------
function user_row_from_post(array $b, $existing = null) {
    $csv = function ($v) {
        if (is_array($v)) return implode(',', array_filter(array_map('strval', $v), function ($x) { return $x !== ''; }));
        return trim((string)$v);
    };
    $notSentinel = function ($v) { return ($v === '__new__' || $v === '') ? '' : $v; };

    $row = is_array($existing) ? $existing : [];
    $row['id']            = $existing['id'] ?? null;
    $row['username']      = trim((string)($b['username'] ?? ''));
    $row['first_name']    = trim((string)($b['first_name'] ?? ''));
    $row['last_name']     = trim((string)($b['last_name'] ?? ''));
    $row['email']         = trim((string)($b['email'] ?? ''));
    $row['role']          = (string)($b['role'] ?? ($existing['role'] ?? 'COORDINATOR'));
    $row['is_superuser']  = ($row['role'] === 'MASTER_ADMIN') ? 1 : 0;
    $row['is_active']     = !empty($b['is_active']) ? 1 : 0;
    $row['inspector_id']  = $notSentinel((string)($b['inspector_id'] ?? '')) ?: null;
    $row['home_office_id'] = $notSentinel((string)($b['home_office_id'] ?? '')) ?: null;
    // "Every office / every Business Unit" is stored as ALL; otherwise the ticked ids.
    $row['scope_offices'] = !empty($b['scope_offices_all']) ? 'ALL' : $csv($b['scope_offices'] ?? '');
    $row['scope_sbus']    = !empty($b['scope_sbus_all'])    ? 'ALL' : $csv($b['scope_sbus'] ?? '');
    $row['permissions']   = $csv($b['permissions'] ?? '');
    $row['reports_to_id'] = $notSentinel((string)($b['reports_to_id'] ?? '')) ?: null;
    $row['reports_to_name']     = trim((string)($b['reports_to_name'] ?? ''));
    $row['reports_to_position'] = trim((string)($b['reports_to_position'] ?? ''));
    $row['reports_to_email']    = trim((string)($b['reports_to_email'] ?? ''));
    $pt = trim((string)($b['position_title'] ?? ''));
    $row['position_title'] = ($pt === '__new__') ? trim((string)($b['position_title_new'] ?? '')) : $pt;
    $row['weekly_working_days'] = (string)($b['weekly_working_days'] ?? '6');
    $row['daily_hours']    = trim((string)($b['daily_hours'] ?? ''));
    $row['half_day_hours'] = trim((string)($b['half_day_hours'] ?? ''));
    $row['must_change_pwd'] = !empty($b['must_change_pwd']) ? 1 : 0;
    $row['monthly_ctc']    = trim((string)($b['monthly_ctc'] ?? ''));
    $row['is_production']  = !empty($b['is_production']) ? 1 : 0;
    $row['sbu_pct']        = (array)($b['sbu_pct'] ?? []);
    return $row;
}

function ops_users($route, $method) {
    ops_require(can('users.manage.branch') || can('users.manage.global'), 'You cannot manage users.');
    $pdo = db();
    $globalMgr = can('users.manage.global');          // Master Admin / Branch Manager (global)
    $myOffice = current_user()['home_office_id'] ?? null;
    if ($route === 'user-new' || $route === 'user-edit') {
        $user = null;
        if ($route === 'user-edit') {
            $user = ops_one("SELECT * FROM users WHERE id=?", [(int)($_GET['id'] ?? 0)]);
            if (!$user) { http_response_code(404); view('notfound'); return; }
            // branch app manager may only touch users in their own office
            if (!$globalMgr && (int)($user['home_office_id'] ?? 0) !== (int)$myOffice) { flash('You can only manage users in your own office.', 'error'); redirect('/users'); }
        }
        if ($method === 'POST') {
            $b = $_POST;
            $allowedRoles = $globalMgr
                ? array_merge(array_keys(ORG_ROLES), function_exists('custom_roles_all') ? array_keys(custom_roles_all()) : [])
                : ['OPERATION_MANAGER','ASST_MANAGER','COORDINATOR','INSPECTOR'];
            // "+ Add a role" — a global manager can name a new role inline (it copies
            // an existing role's permissions), exactly like "+ Add an office". The new
            // role is stored on the workspace and used for this person straight away.
            if ($globalMgr && ($b['role'] ?? '') === '__new__' && function_exists('custom_role_add')) {
                $newRoleKey = custom_role_add($b['new_role_label'] ?? '', $b['new_role_base'] ?? 'COORDINATOR');
                if ($newRoleKey !== '') { $b['role'] = $newRoleKey; $allowedRoles[] = $newRoleKey; }
                else flash('A new role needs a name, so none was added.', 'warning');
            }
            $role = in_array($b['role'] ?? '', $allowedRoles, true) ? $b['role'] : 'COORDINATOR';
            $isSuper = $role === 'MASTER_ADMIN' ? 1 : 0;
            // Module 02 (hard guard, B) — only a Master Admin may create or change a
            // Master Admin. A non-master user-manager can neither promote anyone
            // (including themselves) to Master Admin, nor edit an existing master's
            // account. Refused, not silently down-graded to another role.
            $targetWasMaster = $user && ((($user['role'] ?? '') === 'MASTER_ADMIN') || !empty($user['is_superuser']));
            if (!is_master() && ($isSuper || $targetWasMaster)) {
                flash('Only a Master Admin can create or change a Master Admin account.', 'error');
                redirect($user ? '/user-edit?id=' . (int)$user['id'] : '/users');
            }
            // An existing team member picked from the list; '__new__' or blank is
            // resolved below, once the home office is known, into either a newly
            // created team member or a blocking error (a login must belong to
            // the team).
            $insRaw = (string)($b['inspector_id'] ?? '');
            $insId = ($insRaw !== '' && $insRaw !== '__new__') ? (int)$insRaw : null;
            // scope: global managers set anything; branch managers pin to their office
            // "+ Add an office" on this form writes into the one office list,
            // so it is there for everybody the moment this person is saved.
            $homeRaw = (string)($b['home_office_id'] ?? '');
            if ($globalMgr && $homeRaw === '__new__') {
                $homeOffice = office_quick_create($b['new_office_name'] ?? '', $b['new_office_code'] ?? '',
                                                  $b['new_office_city'] ?? '', $b['new_office_type'] ?? 'BRANCH') ?: null;
                if (!$homeOffice) flash('The ' . Tl('office') . ' needs a name, so none was added.', 'warning');
            } else {
                $homeOffice = $globalMgr ? ($homeRaw !== '' ? (int)$homeRaw : null) : $myOffice;
            }
            // ---- Every login must belong to a team member (person) -----------
            // The rule the owner asked for: you cannot create a login for
            // somebody who is not in the team. Pick an existing team member, or
            // add them inline (their name + which team they are in). The only
            // exception is the system-owner (Master Admin) account, which is the
            // installation's root login rather than a deputable person.
            $requireTeam = !$isSuper;
            if ($insId === null) {                          // nothing picked from the list
                if ($user && !empty($user['inspector_id'])) $insId = (int)$user['inspector_id']; // keep the edit's link
                if ($insRaw === '__new__' || ($requireTeam && !$insId)) {
                    $pname = trim(($b['first_name'] ?? '') . ' ' . ($b['last_name'] ?? ''));
                    if ($pname === '') $pname = trim((string)($b['username'] ?? ''));
                    //  RC-03 (B1): no kind chosen → from the login's role, not always "Field".
                    $teamRole = team_role_valid($b['team_member_role'] ?? '') ?: team_role_for_login_role($isSuper ? 'MASTER_ADMIN' : $role);
                    if ($pname !== '') $insId = team_member_create($pname, $teamRole, $homeOffice ?: null, $b['email'] ?? '') ?: null;
                }
            }
            //  Owner, 8 Dec 2026 (N-31): "Can go to site?" on an already-linked login changes that team
            //  member's person type — for those who may edit Masters (where the team record lives).
            if ($insId && $user && (int)($user['inspector_id'] ?? 0) === (int)$insId && ($ltr = team_role_valid($b['linked_team_role'] ?? ''))
                && (is_master() || can('mod.masters.edit'))) {
                $oldTr = (string)(ops_val("SELECT team_role FROM inspectors WHERE id=?", [(int)$insId]) ?: 'FIELD');
                if (strtoupper($oldTr) !== $ltr) {
                    db()->prepare("UPDATE inspectors SET team_role=? WHERE id=?")->execute([$ltr, (int)$insId]);
                    if (function_exists('idems_log')) { try { idems_log('inspector', (int)$insId, 'TEAM_KIND', ['field' => 'team_role', 'old' => $oldTr, 'new' => $ltr, 'reason' => 'set on the user screen']); } catch (Throwable $e) {} }
                }
            }
            if ($requireTeam && !$insId) {
                flash('A login must belong to a team member. Pick the person from the team, or enter their name (first / last) so they are added to the team.', 'error');
                $mgrsE = ops_all("SELECT id, first_name, last_name, username, role, position_title FROM users WHERE is_active=1" . ($user ? " AND id<>" . (int)$user['id'] : "") . " ORDER BY first_name, last_name");
                view('ops/user_form', ['user' => user_row_from_post($b, $user), 'inspectors' => inspectors_list(false), 'offices' => offices_list(),
                    'sbuOpts' => lk_options_or('sbu', OPS_SBUS), 'globalMgr' => $globalMgr, 'managers' => $mgrsE,
                    'defaults' => role_defaults($role)] + user_cost_vars(user_row_from_post($b, $user)));
                return;
            }
            // Field-finding #22 — one team member = one login. Picking a team member who is ALREADY the
            // person behind another active login would point two logins at the same inspector record, so
            // both would see that inspector's jobs/schedule (a segregation leak). Refuse it and tell the
            // admin to add a distinct team member instead.
            if ($insId && function_exists('inspector_login_conflict')) {
                $conf = inspector_login_conflict((int)$insId, $user ? (int)$user['id'] : 0);
                if ($conf) {
                    flash('That team member is already the person behind the login “' . $conf . '”. Each person maps to one login — add a separate team member for this user instead of sharing one.', 'error');
                    $mgrsE = ops_all("SELECT id, first_name, last_name, username, role, position_title FROM users WHERE is_active=1" . ($user ? " AND id<>" . (int)$user['id'] : "") . " ORDER BY first_name, last_name");
                    view('ops/user_form', ['user' => user_row_from_post($b, $user), 'inspectors' => inspectors_list(false), 'offices' => offices_list(),
                        'sbuOpts' => lk_options_or('sbu', OPS_SBUS), 'globalMgr' => $globalMgr, 'managers' => $mgrsE,
                        'defaults' => role_defaults($role)] + user_cost_vars(user_row_from_post($b, $user)));
                    return;
                }
            }
            //  Branches, business units and permissions: ONE implementation,
            //  shared with "Who can do what" (lib/whocan.php, batch B, owner
            //  21 Nov 2026), so the two screens can never store different values
            //  for the same ticks. Unchanged behaviour, moved verbatim:
            //    · both scopes arrive as tick-lists; "Every…" wins and is stored
            //      as ALL (an office added next year is included); a branch-level
            //      manager's save stores '' (their own branch);
            //    · an administrator may toggle only the set they can see
            //      (assignable_permissions(), the SAME set the form renders);
            //      ticks that are exactly the role's are stored as '' — the person
            //      follows their role; R3 and R-20 live in user_perms_to_store();
            //    · "Reset access to the role default" (global managers) stores ''.
            [$perms, $scopeOffices, $scopeSbus] = user_access_from_post($b, $role, $user, $globalMgr);
            // Reporting manager (for the org hierarchy + approvals): a system user when
            // one exists, else a manual name/position/email for a manager without a login.
            // "+ add them" is not a person id — it means the manager has no login,
            // so the typed name/position/e-mail below are what we keep.
            $rtRaw = (string)($b['reports_to_id'] ?? '');
            $reportsTo = ($rtRaw !== '' && $rtRaw !== '__new__') ? (int)$rtRaw : null;
            if ($reportsTo && $user && $reportsTo === (int)$user['id']) $reportsTo = null; // no self-report
            $rtName = trim($b['reports_to_name'] ?? ''); $rtPos = trim($b['reports_to_position'] ?? ''); $rtEmail = trim($b['reports_to_email'] ?? '');
            // Designation comes from the master. "+ Add" writes it into the
            // master as well, so the next person picks it instead of typing a
            // second spelling of the same job.
            $posTitle = trim($b['position_title'] ?? '');
            if ($posTitle === '__new__') {
                $posTitle = trim($b['position_title_new'] ?? '');
                if ($posTitle !== '') {
                    // The Designation master may not exist yet on a fresh workspace
                    // (client copies start without the inspection company's lists).
                    // Create it on first use so "+ Add a designation" always sticks
                    // and the next person picks it instead of retyping it.
                    $dt = lk_type('designation');
                    if (!$dt && function_exists('lk_add_type')) {
                        lk_add_type('designation', 'Designation', null, 1, 50);
                        if (function_exists('lk_set_module')) lk_set_module('designation', 'People');
                        $dt = lk_type('designation');
                    }
                    if ($dt && !in_array($posTitle, lk_options_or('designation', DESIGNATIONS), true))
                        lk_add_value($dt['id'], null, strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $posTitle), 0, 20)), $posTitle);
                }
            }
            // 5.5 days means five full days plus one half day — not "alternate
            // Saturday off", which is what it used to say and is a different
            // arrangement. How long a full day and a half day are is typed, not
            // assumed, because a half day here is four hours and not half of 8.5.
            $uwwd = in_array((string)($b['weekly_working_days'] ?? ''), ['5','5.5','6'], true) ? (float)$b['weekly_working_days'] : 6;
            $dHours = trim((string)($b['daily_hours'] ?? ''));
            $dHours = ($dHours !== '' && (float)$dHours > 0 && (float)$dHours <= 16) ? (float)$dHours : null;
            $hHours = trim((string)($b['half_day_hours'] ?? ''));
            $hHours = ($hHours !== '' && (float)$hHours > 0 && (float)$hHours <= 12) ? (float)$hHours : null;
            if ($uwwd != 5.5) $hHours = null;      // meaningless on any other pattern
            // A password set by an administrator has to clear the same bar as one
            // somebody chooses for themselves; otherwise the rule is decorative.
            $newPw = (string)($b['password'] ?? '');
            if ($newPw !== '') {
                $bad = password_problem_text($newPw, $b['username'] ?? '', trim(($b['first_name'] ?? '') . ' ' . ($b['last_name'] ?? '')));
                if ($bad !== '') {
                    flash($bad, 'error');
                    $mgrs = ops_all("SELECT id, first_name, last_name, username, role, position_title FROM users WHERE is_active=1" . ($user ? " AND id<>" . (int)$user['id'] : "") . " ORDER BY first_name, last_name");
                    // Hand the form what it expects — a user ROW. Posted data is a
                    // different shape (permissions and the scope lists arrive as
                    // arrays, the row stores them comma-separated), so it has to be
                    // converted rather than passed straight through.
                    view('ops/user_form', ['user'=>user_row_from_post($b, $user), 'inspectors'=>inspectors_list(false), 'offices'=>offices_list(),
                        'sbuOpts'=>lk_options_or('sbu', OPS_SBUS), 'globalMgr'=>$globalMgr, 'managers'=>$mgrs,
                        'defaults'=>role_defaults($role)] + user_cost_vars(user_row_from_post($b, $user)));
                    return;
                }
            }
            // What this person costs, and which side of the line they are on.
            // Only somebody allowed to see salary may change it — otherwise a
            // form posted without the field would quietly wipe the figure.
            $canSalary = can_see_salary();
            $ctcRaw = trim((string)($b['monthly_ctc'] ?? ''));
            $ctc = ($ctcRaw === '') ? null : (float)str_replace([',', ' '], '', $ctcRaw);
            $isProd = !empty($b['is_production']) ? 1 : 0;

            // Whoever sets somebody else's password knows it. Ticking this means
            // they must replace it the moment they sign in, so it stops being shared.
            $mustChange = !empty($b['must_change_pwd']) ? 1 : 0;
            if ($user) {
                // Module 02 (hard guard, B) — never demote the last active Master Admin
                // on the edit form (the deactivate path already guards this; extend it to
                // a role change), and never let anyone strip their OWN user-management.
                $wasMaster = (($user['role'] ?? '') === 'MASTER_ADMIN') || !empty($user['is_superuser']);
                if ($wasMaster && !$isSuper) {
                    $otherMasters = (int)ops_val("SELECT COUNT(*) FROM users WHERE is_superuser=1 AND is_active=1 AND id<>?", [(int)$user['id']]);
                    if ($otherMasters < 1) {
                        flash('This is the last active Master Admin — create another Master Admin before changing this one\'s role.', 'error');
                        redirect('/user-edit?id=' . (int)$user['id']);
                    }
                }
                $meId = (int)(current_user()['id'] ?? 0);
                //  Read what the stored value GRANTS, not its text: since Q11 it is
                //  "@diff,+…,-…", in which "users.manage.branch" never appears as a
                //  bare word, so the text test refused every self-save that kept
                //  some other exception (and let a "-users.manage…" one through).
                if ((int)$user['id'] === $meId && !is_master() && $perms !== ''
                    && !user_access_keeps_user_mgmt($perms, $role)) {
                    flash('You cannot remove your own user-management access — ask another administrator to change it.', 'error');
                    redirect('/user-edit?id=' . (int)$user['id']);
                }
                $pdo->prepare("UPDATE users SET username=?,first_name=?,last_name=?,email=?,role=?,is_superuser=?,is_active=?,inspector_id=?,home_office_id=?,scope_offices=?,scope_sbus=?,permissions=?,reports_to_id=?,reports_to_name=?,reports_to_position=?,reports_to_email=?,position_title=?,weekly_working_days=?,daily_hours=?,half_day_hours=? WHERE id=?")
                    ->execute([$b['username'], $b['first_name'] ?? '', $b['last_name'] ?? '', $b['email'] ?? '', $role, $isSuper, !empty($b['is_active'])?1:0, $insId, $homeOffice, $scopeOffices, $scopeSbus, $perms, $reportsTo, $rtName, $rtPos, $rtEmail, $posTitle, $uwwd, $dHours, $hHours, $user['id']]);
                if (function_exists('custom_save')) custom_save('user', (int)$user['id'], $b);
                if (array_key_exists('discipline_id', $b)) user_discipline_save((int)$user['id'], $insId, $b['discipline_id'], $posTitle);
                // Module 02 (A) — record the access change on the sealed audit chain:
                // who granted whom which permission / role / scope, and when. Only when
                // something that affects authorization actually changed.
                $newRow = ['role' => $role, 'permissions' => $perms, 'is_superuser' => $isSuper,
                    'is_active' => !empty($b['is_active']) ? 1 : 0, 'scope_offices' => $scopeOffices, 'scope_sbus' => $scopeSbus];
                $adiff = function_exists('access_diff') ? access_diff($user, $newRow) : [];
                if ($adiff) idems_log('user', (int)$user['id'], 'ACCESS_CHANGED',
                    ['field' => $user['username'], 'reason' => 'by ' . user_name(current_user()), 'new' => $adiff]);
                if ($canSalary) {
                    $pdo->prepare("UPDATE users SET monthly_ctc=?, is_production=? WHERE id=?")
                        ->execute([$ctc, $isProd, $user['id']]);
                    if (!$isProd)
                        person_split_save($user['id'], (int)date('Y'), (int)date('n'),
                                          (array)($b['sbu_pct'] ?? []), (int)$homeOffice);
                }
                if ($newPw !== '') {
                    $pdo->prepare("UPDATE users SET password_hash=?, pwd_changed_at=? WHERE id=?")
                        ->execute([password_hash($newPw, PASSWORD_DEFAULT), date('c'), $user['id']]);
                    idems_log('user', $user['id'], 'PASSWORD_CHANGED', ['field'=>$user['username'], 'reason'=>'set by ' . user_name(current_user())]);
                }
                $pdo->prepare("UPDATE users SET must_change_pwd=? WHERE id=?")->execute([$mustChange, $user['id']]);
                // Department (interview-panel defaulting) — separate, guarded write
                // so the big statement above is never touched and an old schema
                // without the column can't break the save.
                try { $pdo->prepare("UPDATE users SET department=? WHERE id=?")->execute([trim((string)($b['department'] ?? '')), $user['id']]); } catch (Throwable $e) {}
                flash('User saved.');
            } else {
                // Seats. Checked here, at the one place a NEW active account is
                // created, rather than in the licence file guessing where that
                // might be. Editing an existing person is never blocked — that
                // would strand a customer who is over their seat count with no
                // way to correct anybody's details.
                // Cloud per-seat cap (a company on the shared platform, metered by
                // the plan + purchased seats pushed into its own store). Sits beside
                // the licence check below, which a SaaS company — having no signed
                // licence — never trips.
                if (function_exists('saas_seat_block') && ($seatErr = saas_seat_block($role)) !== '') {
                    flash($seatErr, 'error');
                    redirect('/users');
                }
                if (function_exists('lk_seat_block') && ($seatErr = lk_seat_block($role)) !== '') {
                    flash($seatErr, 'error');
                    redirect('/users');
                }
                // A brand-new account with no password typed gets one nobody knows
                // and is marked must-change, rather than a shared default.
                $hash = password_hash($newPw !== '' ? $newPw : bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
                $pdo->prepare("INSERT INTO users (username,password_hash,first_name,last_name,email,role,is_superuser,is_active,inspector_id,home_office_id,scope_offices,scope_sbus,permissions,reports_to_id,reports_to_name,reports_to_position,reports_to_email,position_title,weekly_working_days,daily_hours,half_day_hours,pwd_changed_at,must_change_pwd)
                    VALUES (?,?,?,?,?,?,?,1,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")->execute([$b['username'], $hash, $b['first_name'] ?? '', $b['last_name'] ?? '', $b['email'] ?? '', $role, $isSuper, $insId, $homeOffice, $scopeOffices, $scopeSbus, $perms, $reportsTo, $rtName, $rtPos, $rtEmail, $posTitle, $uwwd, $dHours, $hHours, date('c'), $newPw === '' ? 1 : $mustChange]);
                $newId = (int)$pdo->lastInsertId();
                if (function_exists('custom_save')) custom_save('user', $newId, $b);
                if (array_key_exists('discipline_id', $b)) user_discipline_save($newId, $insId, $b['discipline_id'], $posTitle);
                try { $pdo->prepare("UPDATE users SET department=? WHERE id=?")->execute([trim((string)($b['department'] ?? '')), $newId]); } catch (Throwable $e) {}
                // Module 02 (A) — record the new login's initial access on the audit chain.
                $adiff = function_exists('access_diff') ? access_diff(null,
                    ['role' => $role, 'permissions' => $perms, 'is_superuser' => $isSuper, 'is_active' => 1,
                     'scope_offices' => $scopeOffices, 'scope_sbus' => $scopeSbus]) : [];
                if ($adiff) idems_log('user', $newId, 'ACCESS_CHANGED',
                    ['field' => $b['username'], 'reason' => 'created by ' . user_name(current_user()), 'new' => $adiff]);
                if ($canSalary) {
                    $pdo->prepare("UPDATE users SET monthly_ctc=?, is_production=? WHERE id=?")
                        ->execute([$ctc, $isProd, $newId]);
                    if (!$isProd)
                        person_split_save($newId, (int)date('Y'), (int)date('n'),
                                          (array)($b['sbu_pct'] ?? []), (int)$homeOffice);
                }
                flash($newPw === ''
                    ? 'User created. No password was set, so use Edit to give them one — the account cannot be signed into until you do.'
                    : 'User created.');
            }
            redirect('/users');
        }
        $mgrs = ops_all("SELECT id, first_name, last_name, username, role, position_title FROM users WHERE is_active=1" . ($user ? " AND id<>" . (int)$user['id'] : "") . " ORDER BY first_name, last_name");
        view('ops/user_form', ['user'=>$user,'inspectors'=>inspectors_list(false),'offices'=>offices_list(),
            'sbuOpts'=>lk_options_or('sbu', OPS_SBUS),'globalMgr'=>$globalMgr,'managers'=>$mgrs,
            'defaults'=>role_defaults($user['role'] ?? 'COORDINATOR')] + user_cost_vars($user)); return;
    }
    //  Phase 6 · Batch 1 — the EXPLICIT reconciliation that replaced the silent
    //  one. Reading this screen no longer creates anybody; pressing this does,
    //  deliberately, by somebody who holds the right to manage people.
    if ($method === 'POST' && ($_POST['action'] ?? '') === 'link_team_members') {
        $n = function_exists('link_inspector_users') ? (int)link_inspector_users() : 0;
        flash($n > 0
            ? $n . ' login(s) added to the team list — they can now be allocated to inspections.'
            : 'Nothing to do: every active inspector login is already on the team list.',
            $n > 0 ? 'success' : 'info');
        redirect('/users');
    }
    $where = $globalMgr ? "1=1" : "home_office_id = " . (int)$myOffice;
    // Deactivated people drop to the bottom rather than sitting among the staff
    // who are actually here. They are never hidden: their work is still on file
    // and somebody will need to find them.
    //  THE BRANCH COMES WITH THE ROW.
    //
    //  The register showed username, name, e-mail, role and sign-in state but
    //  never WHICH BRANCH the person belongs to — so the one question an
    //  administrator asks of this list ("who is in Mumbai?") could only be
    //  answered by opening every record. It matters more since R-30: a person
    //  this matrix confines to their own branch, whom nobody has given one, now
    //  sees none of their work, and this is the screen where that is fixed.
    //  One LEFT JOIN, no second query, no change to who is listed.
    $rows = ops_all("SELECT u.*, o.name AS home_office_name
                       FROM users u LEFT JOIN offices o ON o.id = u.home_office_id
                      WHERE " . str_replace('home_office_id', 'u.home_office_id', $where) . "
                      ORDER BY u.is_active DESC, u.username");
    // The plan's login limit (inside a company), else the server's SEAT_LIMIT.
    $seats = function_exists('saas_login_counts') ? ((($lc = saas_login_counts())['limit']) > 0 ? (string) $lc['limit'] : '') : (getenv('SEAT_LIMIT') ?: '');
    view('ops/users', ['rows'=>$rows,'seats'=>$seats,'active'=>(int)ops_val("SELECT COUNT(*) FROM users WHERE is_active=1"),
        'globalMgr'=>$globalMgr, 'defaults'=>accounts_on_default_password(), 'locked'=>accounts_locked_now(),
        'unlinked'=>function_exists('team_unlinked_logins') ? team_unlinked_logins() : []]);
}

// ---- System settings (financial year, etc.) --------------------------------
function ops_settings($method) {
    ops_require(can('settings.manage'), 'Only admins can change settings.');
    if ($method === 'POST') {
        // Which parts of the product this installation runs. Master Admin only —
        // switching a module off hides it from everybody including the person
        // doing the switching, so it is not an ordinary admin setting.
        if (isset($_POST['mod_on']) || ($_POST['modules_form'] ?? '') === '1') {
            if (!is_master()) { flash('Only the Master Admin can change which modules are licensed.', 'error'); redirect('/settings'); }
            if (getenv('MODULES_OFF')) { flash('Modules are pinned by this server\'s configuration (MODULES_OFF) and cannot be changed here.', 'warning'); redirect('/settings'); }
            $off = licence_save($_POST);
            flash($off ? 'Modules updated. Switched off: ' . implode(', ', array_map(fn($k) => PRODUCT_MODULES[$k][0], $off)) . '.'
                       : 'Modules updated — every module is switched on.');
            redirect('/settings');
        }
        $m = (int)($_POST['fy_start_month'] ?? 4);
        setting_set('fy_start_month', ($m >= 1 && $m <= 12) ? $m : 4);
        // Global "current FY" the registers open on. AUTO / blank = follow today;
        // otherwise a well-formed FY label ("2026-27" or "2026"), else fall back.
        $fyc = strtoupper(trim((string)($_POST['fy_current'] ?? 'AUTO')));
        setting_set('fy_current', ($fyc === '' || $fyc === 'AUTO' || !preg_match('/^\d{4}(-\d{2})?$/', $fyc)) ? 'AUTO' : $fyc);
        setting_set('tat_threshold_days', (int)($_POST['tat_threshold_days'] ?? 3));
        setting_set('fy_revenue_target', (float)($_POST['fy_revenue_target'] ?? 0));
        setting_set('report_escalate_days', max(1, (int)($_POST['report_escalate_days'] ?? 3)));
        setting_set('contract_warn_days', min(365, max(1, (int)($_POST['contract_warn_days'] ?? 30))));
        // What a man-month means, company-wide, unless a client or a single
        // deputation says otherwise.
        $mmb = (string)($_POST['manmonth_basis'] ?? 'CALENDAR');
        setting_set('manmonth_basis', isset(MANMONTH_BASES[$mmb]) ? $mmb : 'CALENDAR');
        setting_set('manmonth_min_days', min(31, max(1, (int)($_POST['manmonth_min_days'] ?? 26))));
        //  OA-05 (owner, 12 Dec 2026): man-month credit follows attendance — on/off and from which month.
        if (isset($_POST['ioc_mm_attendance'])) {
            $was = (string)setting_get('ioc_mm_attendance', '0'); $on = $_POST['ioc_mm_attendance'] === '1' ? '1' : '0';
            $fm = trim((string)($_POST['ioc_mm_attendance_from'] ?? ''));
            if (!preg_match('/^\d{4}-\d{2}$/', $fm)) $fm = $on === '1' ? (string)(setting_get('ioc_mm_attendance_from', '') ?: date('Y-m')) : (string)setting_get('ioc_mm_attendance_from', '');
            setting_set('ioc_mm_attendance', $on); setting_set('ioc_mm_attendance_from', $fm);
            if ($was !== $on && function_exists('idems_log')) { try { idems_log('setting', 0, 'SETTING_CHANGED', ['field' => 'Man-month credit follows attendance', 'old' => $was === '1' ? 'Yes' : 'No', 'new' => ($on === '1' ? 'Yes, from ' . $fm : 'No')]); } catch (Throwable $e) {} }
        }
        setting_set('app_name', trim($_POST['app_name'] ?? ''));
        // Working norms & limits (were hard-coded before)
        $cap = (float)($_POST['daily_hours_cap'] ?? 8.5);
        setting_set('daily_hours_cap', ($cap > 0 && $cap <= 24) ? $cap : 8.5);
        // A half day is its own length — four hours here — not half of a full
        // day. Typed once for the company; anybody whose half day differs has
        // their own figure on their person record.
        $hh = (float)($_POST['half_day_hours'] ?? 4);
        setting_set('half_day_hours', ($hh > 0 && $hh <= 12) ? $hh : 4);
        $wd = (float)($_POST['default_weekly_days'] ?? 6);
        setting_set('default_weekly_days', in_array($wd, [5.0, 5.5, 6.0], true) ? $wd : 6);
        setting_set('emp_code_prefix', strtoupper(trim($_POST['emp_code_prefix'] ?? '')));
        //  Owner, 6 Dec 2026 — late cancellation cut-off and the choice already ticked.
        if (isset($_POST['late_cancel_cutoff']) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string)$_POST['late_cancel_cutoff'])) setting_set('late_cancel_cutoff', (string)$_POST['late_cancel_cutoff']);
        if (isset($_POST['late_cancel_preselect'])) setting_set('late_cancel_preselect', in_array((string)$_POST['late_cancel_preselect'], ['BILL', 'NONE'], true) ? (string)$_POST['late_cancel_preselect'] : '');
        //  Owner, 6 Dec 2026 (answer 1 B): also tell the executing office's Operation Manager and Branch Manager.
        if (isset($_POST['late_cancel_cutoff'])) setting_set('cc_tell_managers', !empty($_POST['cc_tell_managers']) ? '1' : '0');
        // How long an engineer has to close a job before it locks itself.
        $gd = trim((string)($_POST['job_close_grace_days'] ?? ''));
        if ($gd !== '') setting_set('job_close_grace_days', (string)max(0, min(365, (int)$gd)));
        setting_set('job_lock_enabled', !empty($_POST['job_lock_enabled']) ? '1' : '0');
        //  Q-OP-03 — only written when the form carried it (Operations plans only).
        if (isset($_POST['call_rate_max']) && trim((string)$_POST['call_rate_max']) !== '')
            setting_set('call_rate_max', (string) max(0, round((float)$_POST['call_rate_max'], 2)));
        //  Owner, 29 Nov 2026 — hours and calls one engineer may be booked in a day.
        if (isset($_POST['day_book_hours_max']) && (float)$_POST['day_book_hours_max'] > 0)
            setting_set('day_book_hours_max', (string) min(24, round((float)$_POST['day_book_hours_max'] * 2) / 2));
        if (isset($_POST['day_book_calls_max']) && (int)$_POST['day_book_calls_max'] > 0)
            setting_set('day_book_calls_max', (string) min(10, (int)$_POST['day_book_calls_max']));
        // P2 — e-mail the client when their report is issued (portal link + verify
        // code only, never the report itself). On by default; a customer can switch
        // it off here.
        setting_set('notify_client_on_issue', !empty($_POST['notify_client_on_issue']) ? '1' : '0');
        // ADR-001 (decided) — may recruitment start without an approved hiring
        // request? On for an employer hiring into its own establishment, where
        // the approval IS the control; off for a manpower business authorised by
        // its client's order. Only shown while the hiring module is licensed, so
        // the checkbox is only written when the form actually carried it.
        if (($_POST['recruit_policy_form'] ?? '') === '1')
            setting_set('requisition_requires_request', !empty($_POST['requisition_requires_request']) ? '1' : '0');
        // Configurable document numbering (prefix, separator, digits, FY, start).
        if (function_exists('numbering_types') && ($_POST['numbering_form'] ?? '') === '1')
            foreach (array_keys(numbering_types()) as $nk) numbering_save($nk, $_POST);
        // Default terms & conditions carried onto every new quote.
        if (isset($_POST['quote_terms'])) setting_set('quote_terms', (string)$_POST['quote_terms']);
        // Display
        setting_set('currency_symbol', trim($_POST['currency_symbol'] ?? '') ?: '₹');
        $df = trim($_POST['date_format'] ?? ''); setting_set('date_format', in_array($df, array_keys(DATE_FORMATS), true) ? $df : 'd M Y');
        // Availability look-ahead (owner, 3 Dec 2026 — answer 4 A, starting at 30 days; lib/rescap.php).
        // Only when the field was on the form; 1–365 or refused with the reason; every change in History.
        if (isset($_POST['availability_lookahead_days']) && function_exists('rc_lookahead_days')) {
            $raw = trim((string) $_POST['availability_lookahead_days']);
            $ah = ctype_digit($raw) ? (int) $raw : 0;
            $oldAh = rc_lookahead_days();
            if ($ah < 1 || $ah > 365) flash('Availability look-ahead not changed: pick a number of days between 1 and 365 (it stays ' . $oldAh . ').', 'warning');
            elseif ($ah !== $oldAh) {
                setting_set('availability_lookahead_days', (string) $ah);
                if (function_exists('idems_log')) { try { idems_log('setting', 0, 'AVAILABILITY_LOOKAHEAD', ['field' => 'availability_lookahead_days', 'old' => $oldAh, 'new' => $ah]); } catch (Throwable $e) {} }
            }
        }
        // Special-day rates — starting values (owner, 4 Dec 2026; lib/specialdays.php). Above 0, at most 10;
        // every change in History.
        if (isset($_POST['sp_night']) && function_exists('sp_defaults')) {
            $spOld = sp_defaults(); $spBad = [];
            foreach (array_keys(SP_KINDS) as $k) {
                $v = sp_clean($_POST['sp_' . $k] ?? '');
                if ($v === null) { $spBad[] = SP_KINDS[$k]; continue; }
                if ($v != $spOld[$k]) setting_set('sp_' . $k, (string) $v);
            }
            if ($spBad) flash('Special-day rates not changed for ' . implode(', ', $spBad) . ': type a number above 0 and at most 10 (1 = the normal rate).', 'warning');
            $spNew = sp_defaults();
            if ($spNew != $spOld && function_exists('idems_log')) { try { idems_log('setting', 0, 'SPECIAL_DAY_RATES', ['field' => 'special-day rates', 'old' => sp_summary($spOld), 'new' => sp_summary($spNew)]); } catch (Throwable $e) {} }
        }
        // Owner, 5 Dec 2026 (E1): the strict invoice gate, switched here; the change is in History.
        if (($_POST['invoice_gate_form'] ?? '') === '1' && function_exists('invoice_gate_strict')) {
            $igOld = invoice_gate_strict() ? '1' : '0'; $igNew = !empty($_POST['invoice_gate_strict']) ? '1' : '0';
            if ($igNew !== $igOld) {
                setting_set('invoice_gate_strict', $igNew);
                if (function_exists('idems_log')) { try { idems_log('setting', 0, 'SETTING_CHANGED', ['field' => 'invoice_gate_strict', 'old' => $igOld, 'new' => $igNew]); } catch (Throwable $e) {} }
            }
        }
        // Phone bottom bar per area (owner, 22 Nov 2026 — Operations answer 2: "admin can set that").
        // Only when the section was on the form; only screens each bar offers are kept (lib/areas.php).
        if (($_POST['bn_form'] ?? '') === '1' && function_exists('area_bn_save')) {
            $bnBad = area_bn_save((array) ($_POST['bn'] ?? []));
            if ($bnBad !== '') flash('Phone bottom bar: ' . $bnBad, 'warning');
        }
        // Reporting controls
        $esd = array_values(array_intersect(array_keys(SOURCE_DOC_TYPES), (array)($_POST['expected_source_docs'] ?? [])));
        setting_set('expected_source_docs', implode(',', $esd));
        $hr = array_values(array_intersect(AUDIT_ACTIONS_ALL, (array)($_POST['audit_high_risk'] ?? [])));
        setting_set('audit_high_risk', implode(',', $hr));
        // --- Security. Each of these only chooses how strict a guard is; none
        //     of them can switch a guard off. ---
        setting_set('pwd_min_len',       min(64, max(8, (int)($_POST['pwd_min_len'] ?? 10))));
        $age = (int)($_POST['pwd_max_age_days'] ?? 0);
        setting_set('pwd_max_age_days',  ($age >= 30 && $age <= 730) ? $age : 0);
        setting_set('session_idle_min',  min(1440, max(5, (int)($_POST['session_idle_min'] ?? 60))));
        setting_set('session_max_hours', min(168, max(1, (int)($_POST['session_max_hours'] ?? 12))));
        $tr = array_values(array_intersect(array_keys(ORG_ROLES), (array)($_POST['twofa_roles'] ?? [])));
        setting_set('twofa_roles', implode(',', $tr));
        setting_set('audit_retain_days', min(3650, max(180, (int)($_POST['audit_retain_days'] ?? 400))));
        setting_set('upload_max_mb',     min(64, max(1, (int)($_POST['upload_max_mb'] ?? 12))));
        // --- Compliance. Nothing here is written by the software; leaving it
        //     blank is itself what the compliance screen reports. ---
        setting_set('grievance_name',  trim($_POST['grievance_name'] ?? ''));
        setting_set('grievance_email', trim($_POST['grievance_email'] ?? ''));
        setting_set('grievance_phone', trim($_POST['grievance_phone'] ?? ''));
        if (isset($_POST['privacy_notice'])) setting_set('privacy_notice', (string)$_POST['privacy_notice']);
        setting_set('last_cert_audit', trim($_POST['last_cert_audit'] ?? ''));
        // Theme builder: preset + 4 colours + text colour + font size
        foreach (['c_primary','c_accent','c_bg','c_surface','c_text'] as $k) {
            $v = trim($_POST[$k] ?? '');
            if (preg_match('/^#[0-9a-fA-F]{6}$/', $v)) setting_set($k, $v);
        }
        $fs = (int)($_POST['font_size'] ?? 14); setting_set('font_size', ($fs >= 12 && $fs <= 20) ? $fs : 14);
        setting_set('theme_preset', trim($_POST['theme_preset'] ?? ''));
        // keep brand_color in sync (used as fallback + logo backdrop)
        if (preg_match('/^#[0-9a-fA-F]{6}$/', $_POST['c_primary'] ?? '')) setting_set('brand_color', $_POST['c_primary']);
        // Office 365 (SMTP) auto-send settings
        setting_set('smtp_host', trim($_POST['smtp_host'] ?? ''));
        setting_set('smtp_port', (int)($_POST['smtp_port'] ?? 587) ?: 587);
        setting_set('smtp_user', trim($_POST['smtp_user'] ?? ''));
        if (($_POST['smtp_pass'] ?? '') !== '') setting_set('smtp_pass', $_POST['smtp_pass']); // keep existing if left blank
        setting_set('smtp_from', trim($_POST['smtp_from'] ?? ''));
        // "Send test email": confirm the settings actually work before relying on
        // them (for password-reset links, reminders, etc.). Uses the settings just
        // saved above; reports the exact outcome, success or the SMTP error.
        if (($_POST['send_test'] ?? '') !== '') {
            $u = function_exists('current_user') ? current_user() : null;
            $to = trim((string) ($_POST['test_to'] ?? '')) ?: trim((string) ($u['email'] ?? ''));
            if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
                flash('Enter a valid address to send the test to (or set your own email on your profile first).', 'error');
            } elseif (!smtp_config()) {
                flash('Fill in the SMTP host, username and password first, then send the test.', 'error');
            } else {
                $app = function_exists('app_name') ? app_name() : 'Your workspace';
                $ok = ops_mail($to, $app . ' — test email', "This is a test email from " . $app . ".\n\nIf you are reading this, automatic email is working — password-reset links and reminders will be delivered.\n\n— " . $app, '', 'smtp_test');
                if ($ok) flash('Test email sent to ' . app_test_mail_lands($to) . '. Check the inbox (and spam). If it arrived, email is working.');
                else {
                    $last = ops_one("SELECT error FROM email_log WHERE kind='smtp_test' ORDER BY id DESC LIMIT 1");
                    flash('The test email could not be sent. ' . (($last && $last['error']) ? 'Reason: ' . $last['error'] : 'Check the host, port, username and password.'), 'error');
                }
            }
            redirect('/settings#prefs=security');
        }
        if (($_POST['clear_logo'] ?? '') === '1') setting_set('logo_data', '');
        // logo upload → stored as a data URI (works without file permissions)
        if (!empty($_FILES['logo']['tmp_name']) && is_uploaded_file($_FILES['logo']['tmp_name'])) {
            $sz = (int)($_FILES['logo']['size'] ?? 0);
            $info = @getimagesize($_FILES['logo']['tmp_name']);
            if ($info && $sz > 0 && $sz <= 600000 && in_array($info['mime'], ['image/png','image/jpeg','image/gif','image/webp','image/svg+xml'], true)) {
                $data = file_get_contents($_FILES['logo']['tmp_name']);
                setting_set('logo_data', 'data:' . $info['mime'] . ';base64,' . base64_encode($data));
            } else {
                flash('Logo must be a PNG/JPG/GIF/WEBP/SVG under 600 KB.', 'error');
            }
        }
        flash('Settings saved.');
        redirect('/settings');
    }
    view('ops/settings', []);
}

function ops_change_password($method) {
    $pdo = db(); $u = current_user();
    if ($method === 'POST') {
        $b = $_POST;
        if (!password_verify($b['current'] ?? '', $u['password_hash'])) {
            view('ops/change_password', ['error'=>'Current password is incorrect.']); return;
        }
        // The rule is applied at the moment the password is chosen. Refusing it
        // a year later, after it has been used on every screen, helps nobody.
        $bad = password_problem_text($b['new'] ?? '', $u['username'], user_name($u));
        if ($bad !== '') { view('ops/change_password', ['error'=>$bad]); return; }
        if (($b['new'] ?? '') !== ($b['confirm'] ?? '')) { view('ops/change_password', ['error'=>'New password and confirmation do not match.']); return; }
        if (password_verify($b['new'], $u['password_hash'])) { view('ops/change_password', ['error'=>'That is the password you are already using. Please choose a different one.']); return; }
        $pdo->prepare("UPDATE users SET password_hash=? WHERE id=?")->execute([password_hash($b['new'], PASSWORD_DEFAULT), $u['id']]);
        pwd_mark_changed($u['id']);
        idems_log('user', $u['id'], 'PASSWORD_CHANGED', ['field'=>$u['username']]);
        flash('Password changed.');
        redirect('/');
    }
    view('ops/change_password', ['error'=>null]);
}
