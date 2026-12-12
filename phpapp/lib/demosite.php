<?php
// ============================================================================
//  DEMO SITE — showing EXAACT to a client (owner, 8 Dec 2026).
//
//  The owner's answers: a SEPARATE demo site (a third install, never the live site
//  or the test copy), a NEW CLEAN STORY (no deliberately broken records), and a
//  calm "DEMO — sample data" bar. config.local.php on that site says
//  'demo_copy' => true; app_is_demo_copy() is then true, and so is
//  app_is_test_copy(), so no e-mail ever reaches a real person.
//
//  Reuse (Existing-functionality Reuse Gate):
//    · people  — tp_people_make() (lib/seed_testpack.php), the test-people set-up,
//                given the demo's own names;
//    · records — tp_client / tp_call / tp_job / tp_insert and the OPS-C helpers
//                tp_c_report / tp_c_checkins / tp_c_close_day / tp_c_voucher;
//    · reset   — backup_payload() / backup_restore_payload() (lib/backup.php).
//  Nothing new in the database: the start point is a backup file kept in its own
//  folder ("demo-start", beside this site's backups), which the keep-the-last-15
//  clean-up never reaches.
//
//  Prepare demo (once): the people, the client and vendors, the portal login →
//    the START POINT is saved → the story is made with today's dates.
//  Reset demo (after each showing): every record goes back to the start point,
//    the current Settings are kept (company name, logo, switches), the person
//    pressing Reset keeps their own login, and the story is made again for TODAY.
//
//  Every name, number and address below is a made-up example.
// ============================================================================

// Same shape as TP_PEOPLE: login, role, first, last, office, department, reports to,
// employee no., position, scope offices, scope SBUs.
const DEMO_PEOPLE = [
    ['anand',  'BUSINESS_DIRECTOR',    'Anand',  'Mehta', 'AHM', 'Management', '',       'DM01', 'Director',                     '',    'ALL'],
    ['kavita', 'FINANCE',              'Kavita', 'Joshi', 'AHM', 'Finance',    'anand',  'DM02', 'Finance Manager',              'ALL', 'ALL'],
    ['sanjay', 'OPERATION_MANAGER',    'Sanjay', 'Iyer',  'AHM', 'Operations', 'anand',  'DM03', 'Operations Manager',           '',    'ALL'],
    ['neha',   'COORDINATOR',          'Neha',   'Shah',  'AHM', 'Operations', 'sanjay', 'DM04', 'Coordinator',                  '',    'ALL'],
    ['pooja',  'BUSINESS_DEV_MANAGER', 'Pooja',  'Nair',  'AHM', 'Sales',      'anand',  'DM05', 'Business Development Manager', '',    'ALL'],
    ['vikram', 'SR_INSPECTOR',         'Vikram', 'Rao',   'AHM', 'Operations', 'sanjay', 'DM06', 'Sr. Inspector',                '',    'ALL'],
    ['ravi',   'INSPECTOR',            'Ravi',   'Patel', 'AHM', 'Operations', 'vikram', 'DM07', 'Inspector',                    '',    'ALL'],
    ['amit',   'INSPECTOR',            'Amit',   'Desai', 'AHM', 'Operations', 'vikram', 'DM08', 'Inspector (site posting)',     '',    'ALL'],
    //  The Mumbai branch (owner, 8 Dec 2026): a Branch Manager, a coordinator and an engineer —
    //  for the call Mumbai sends to Ahmedabad and for the Branch Manager's dashboard.
    ['rohit',  'BRANCH_MANAGER',       'Rohit',  'Kulkarni', 'MUM', 'Operations', 'anand', 'DM09', 'Branch Manager — Mumbai',     '',    'ALL'],
    ['meera',  'COORDINATOR',          'Meera',  'Pillai',   'MUM', 'Operations', 'rohit', 'DM10', 'Coordinator — Mumbai',        '',    'ALL'],
    ['imran',  'INSPECTOR',            'Imran',  'Qureshi',  'MUM', 'Operations', 'rohit', 'DM11', 'Inspector — Mumbai',          '',    'ALL'],
    //  V73 (owner, 11 Dec 2026, DS-22b): the person who works a nonconformity through its four
    //  steps — contain, decide, corrective action, close. Only the Quality / Technical Head may
    //  (owner's rule of 19 Oct 2026), and the demo had nobody holding that tick.
    ['kiran',  'QUALITY_HEAD',         'Kiran',  'Shah',     'AHM', 'Quality',    'anand', 'DM12', 'Quality Head',                '',    'ALL'],
];
//  "Can go to site?" for each demo person (TEAM_ROLES) — so the allocation list offers
//  the engineers first and never offers the Director, Finance or Sales.
const DEMO_TEAM_ROLES = ['anand' => 'NOSITE', 'kavita' => 'NOSITE', 'pooja' => 'NOSITE', 'sanjay' => 'COORD', 'neha' => 'COORD',
                         'vikram' => 'FIELD', 'ravi' => 'FIELD', 'amit' => 'FIELD',
                         'rohit' => 'COORD', 'meera' => 'COORD', 'imran' => 'FIELD', 'kiran' => 'NOSITE'];
const DEMO_MAIL      = 'demo.example';           // a reserved, never-delivered address domain
const DEMO_BY        = 'Neha Shah';              // "made by" on the story's records (the coordinator)
const DEMO_CLIENT    = 'Sunrise EPC Projects Pvt Ltd';
const DEMO_VENDOR    = 'Shreeji Tubes Pvt Ltd';
const DEMO_VENDOR2   = 'Om Pressure Vessels LLP';
const DEMO_PORTAL    = ['email' => 'priya@sunrise-epc.example', 'name' => 'Priya Menon', 'mobile' => '9800000101'];
//  More made-up companies for the year's history: a second Ahmedabad client, the Mumbai
//  branch's client and a Mumbai-area manufacturer.
const DEMO_CLIENT2   = 'Gulmohar Chemicals Pvt Ltd';
const DEMO_CLIENT_MUM = 'Seabreeze Process Plants Pvt Ltd';
const DEMO_VENDOR_MUM = 'Saptarishi Forge Works LLP';
//  EXAMPLE yearly salaries (cost to company, ₹) for the demo people — made up, only so the
//  demo's profit screens show a believable agency (about 30% margin on the year's example work).
const DEMO_SALARY_EXAMPLE = ['anand' => 1200000, 'sanjay' => 840000, 'rohit' => 720000, 'vikram' => 660000,
    'kavita' => 480000, 'pooja' => 480000, 'ravi' => 480000, 'amit' => 480000, 'imran' => 480000,
    'neha' => 360000, 'meera' => 360000];
const DEMO_ENGINEERS = ['ravi', 'vikram', 'amit', 'imran'];
const DEMO_STORY_AT  = 'demo_site_story_at';     // setting: when the story was last made
const DEMO_PREP_AT   = 'demo_site_prepared_at';  // setting: when Prepare demo ran

/** What each login shows in the demo — the panel and the demo script use it. */
function demo_people_roles() {
    return [
        'neha' => 'Coordinator — takes the call, allocates the engineer',
        'ravi' => 'Engineer on the phone — checks in, writes the report',
        'vikram' => 'Senior engineer — approves reports and Ravi\'s voucher',
        'sanjay' => 'Operations Manager — issues the report, sees the dashboards',
        'kavita' => 'Finance — invoice, approves and pays vouchers',
        'pooja' => 'Sales — inquiry, quotation, site visits',
        'anand' => 'Director — the management view',
        'amit' => 'Engineer on a long-term site posting',
        'rohit' => 'Branch Manager, Mumbai — the branch dashboard; tracks the call sent to Ahmedabad',
        'meera' => 'Coordinator, Mumbai — raised the call that Ahmedabad carries out',
        'imran' => 'Engineer, Mumbai',
        'kiran' => 'Quality Head — works a nonconformity through its four steps and closes it',
    ];
}

/** May the demo be prepared / reset here, by this person? '' = yes, else why not. */
function demo_site_refusal() {
    if (!function_exists('app_is_demo_copy') || !app_is_demo_copy())
        return 'This is only for the demo site (config.local.php \'demo_copy\' => true). It is refused on the live site and the test copy.';
    $master = false;
    try { $master = function_exists('is_master') && is_master(); } catch (Throwable $e) { $master = false; }
    if (!$master) return 'Only the Master Admin can prepare or reset the demo.';
    return '';
}

/** The start point's file — in its own folder, away from the rotating backups. */
function demo_start_file() {
    if (!function_exists('backup_dir')) return '';
    [$dir] = backup_dir();
    if ($dir === '') return '';
    $d = $dir . '/demo-start';
    if (!is_dir($d) && !@mkdir($d, 0750, true)) return '';
    return $d . '/start.json.gz';
}
function demo_site_prepared() { $f = demo_start_file(); return $f !== '' && is_file($f); }

function demo_site_status() {
    return ['prepared' => demo_site_prepared(),
            'prepared_at' => (string) (function_exists('setting_get') ? setting_get(DEMO_PREP_AT, '') : ''),
            'story_at' => (string) (function_exists('setting_get') ? setting_get(DEMO_STORY_AT, '') : ''),
            'people' => array_map(fn($p) => ['login' => $p[0], 'name' => $p[2] . ' ' . $p[3], 'does' => demo_people_roles()[$p[0]] ?? ''], DEMO_PEOPLE),
            'portal' => DEMO_PORTAL['email'],
            //  Clients / vendors on this site that are not the demo's own — e.g. a list loaded
            //  before 'demo_copy' was set. A visiting client could see them (shown as a warning).
            'others' => demo_other_partners()];
}
function demo_other_partners() {
    $ours = [DEMO_CLIENT, DEMO_VENDOR, DEMO_VENDOR2, DEMO_CLIENT2, DEMO_CLIENT_MUM, DEMO_VENDOR_MUM];
    try { return (int) ops_val("SELECT COUNT(*) FROM business_partners WHERE legal_name NOT IN (" . implode(',', array_fill(0, count($ours), '?')) . ")", $ours); }
    catch (Throwable $e) { return 0; }
}

/** Keep the test pack's ledger as it was: the demo uses its helpers, not its list. */
function demo_with_own_ledger(callable $fn) {
    $old = (string) setting_get(TP_LEDGER_KEY, '');
    setting_set(TP_LEDGER_KEY, '');
    try { $r = $fn(); $made = tp_ledger(); }
    finally { setting_set(TP_LEDGER_KEY, $old); }
    return [$r, $made];
}

/** A valid-looking example GSTIN (correct check letter) from a state code and PAN. */
function demo_gstin($state, $pan) {
    $first = $state . $pan . '1Z';
    return function_exists('commercial_gstin_check_char') ? $first . commercial_gstin_check_char($first) : '';
}

function demo_office_ahm() {
    return (int) (ops_val("SELECT id FROM offices WHERE LOWER(name) LIKE '%ahmedabad%' OR LOWER(city) LIKE '%ahmedabad%' ORDER BY id LIMIT 1") ?: 0);
}
function demo_partner($name) { return (int) (ops_val("SELECT id FROM business_partners WHERE legal_name=? ORDER BY id LIMIT 1", [$name]) ?: 0); }
function demo_ins($login) { return (int) (ops_val("SELECT inspector_id FROM users WHERE LOWER(username)=?", [$login]) ?: 0); }

// ---- The start point: client, vendors, contacts, the client's portal login ---------
function demo_masters($pw) {
    $ahm = demo_office_ahm();
    $client = tp_client(DEMO_CLIENT, ['is_vendor' => 0, 'gstin' => demo_gstin('24', 'AAXCS4821K'), 'pan' => 'AAXCS4821K',
        'state' => 'Gujarat', 'home_branch_id' => $ahm, 'industry' => 'EPC', 'description' => 'Example client for the demo.']);
    $v1 = tp_client(DEMO_VENDOR, ['is_client' => 0, 'gstin' => demo_gstin('24', 'AAMCS7310P'), 'pan' => 'AAMCS7310P',
        'state' => 'Gujarat', 'home_branch_id' => $ahm, 'description' => 'Example manufacturer for the demo.']);
    $v2 = tp_client(DEMO_VENDOR2, ['is_client' => 0, 'gstin' => demo_gstin('24', 'AAFFO2290L'), 'pan' => 'AAFFO2290L',
        'state' => 'Gujarat', 'home_branch_id' => $ahm, 'description' => 'Example manufacturer for the demo.']);
    $addr = [
        [$client, 'BILLING', 'Head office', '5th Floor, Sunrise House, Ashram Road', 'Ahmedabad', '380009', 1],
        [$v1, 'SITE', 'Works', 'Plot 44, GIDC Kathwada', 'Ahmedabad', '382430', 0],
        [$v2, 'SITE', 'Works', 'Survey 112, Changodar Industrial Estate', 'Ahmedabad', '382213', 0],
    ];
    foreach ($addr as [$pid, $type, $label, $line, $city, $pin, $bill])
        if (!ops_val("SELECT id FROM partner_addresses WHERE partner_id=? AND label=?", [$pid, $label]))
            tp_insert('partner_addresses', ['partner_id' => $pid, 'address_type' => $type, 'label' => $label, 'line1' => $line,
                'city' => $city, 'state' => 'Gujarat', 'state_code' => '24', 'pincode' => $pin, 'country' => 'India',
                'is_primary' => 1, 'is_billing' => $bill, 'site_lat' => 23.0225, 'site_lon' => 72.5714, 'geofence_m' => 500]);
    $contact = (int) (ops_val("SELECT id FROM partner_contacts WHERE partner_id=? AND email=?", [$client, DEMO_PORTAL['email']]) ?: 0);
    if (!$contact) $contact = tp_insert('partner_contacts', ['partner_id' => $client, 'name' => DEMO_PORTAL['name'], 'designation' => 'QA Manager',
        'department' => 'Quality', 'email' => DEMO_PORTAL['email'], 'mobile' => DEMO_PORTAL['mobile'], 'is_primary' => 1]);
    foreach ([[$v1, 'Mahesh Thakkar', 'Works Manager', 'works@shreeji-tubes.example', '9800000102'],
              [$v2, 'Farhan Shaikh', 'QA Head', 'qa@om-vessels.example', '9800000103']] as [$pid, $nm, $des, $em, $mob])
        if (!ops_val("SELECT id FROM partner_contacts WHERE partner_id=? AND email=?", [$pid, $em]))
            tp_insert('partner_contacts', ['partner_id' => $pid, 'name' => $nm, 'designation' => $des, 'email' => $em, 'mobile' => $mob, 'is_primary' => 1]);
    // The client's portal login, with the same password the owner chose for the demo people.
    setting_set('portal_enabled', '1');
    if (!ops_val("SELECT id FROM client_users WHERE LOWER(email)=?", [DEMO_PORTAL['email']]))
        tp_insert('client_users', ['partner_id' => $client, 'contact_id' => $contact ?: null, 'email' => DEMO_PORTAL['email'],
            'name' => DEMO_PORTAL['name'], 'password_hash' => password_hash((string) $pw, PASSWORD_DEFAULT), 'is_active' => 1,
            'must_change' => 0, 'invite_token' => '', 'invite_expires' => '', 'created_by' => 'demo', 'created_at' => date('c'), 'perms' => '']);
    return ['client' => $client, 'vendor' => $v1, 'vendor2' => $v2] + demo_masters_more();
}

function demo_office_mum() {
    return (int) (ops_val("SELECT id FROM offices WHERE LOWER(name) LIKE '%mumbai%' OR LOWER(city) LIKE '%mumbai%' ORDER BY id LIMIT 1") ?: 0);
}

/** The second Ahmedabad client, the Mumbai branch's client and vendor, and each office's
 *  example GSTIN (only where the office has none) so the year's invoices can be issued. */
function demo_masters_more() {
    $ahm = demo_office_ahm(); $mum = demo_office_mum();
    foreach ([[$ahm, '24'], [$mum, '27']] as [$oid, $st])
        if ($oid) try { db()->prepare("UPDATE offices SET gstin=? WHERE id=? AND COALESCE(gstin,'')=''")->execute([demo_gstin($st, 'AAKCE5521M'), $oid]); } catch (Throwable $e) {}
    $c2 = tp_client(DEMO_CLIENT2, ['is_vendor' => 0, 'gstin' => demo_gstin('24', 'AAJCG6614R'), 'pan' => 'AAJCG6614R',
        'state' => 'Gujarat', 'home_branch_id' => $ahm, 'industry' => 'Chemicals', 'description' => 'Example client for the demo.']);
    $cm = tp_client(DEMO_CLIENT_MUM, ['is_vendor' => 0, 'gstin' => demo_gstin('27', 'AAPCS3307B'), 'pan' => 'AAPCS3307B',
        'state' => 'Maharashtra', 'home_branch_id' => $mum ?: $ahm, 'industry' => 'Oil & Gas', 'description' => 'Example client for the demo.']);
    $vm = tp_client(DEMO_VENDOR_MUM, ['is_client' => 0, 'gstin' => demo_gstin('27', 'ADSFS8842Q'), 'pan' => 'ADSFS8842Q',
        'state' => 'Maharashtra', 'home_branch_id' => $mum ?: $ahm, 'description' => 'Example manufacturer for the demo.']);
    foreach ([[$c2, 'BILLING', 'Head office', '12 Gulmohar Park, Vatva GIDC', 'Ahmedabad', 'Gujarat', '24', '382445', 1, 22.9604, 72.6311],
              [$cm, 'BILLING', 'Head office', '8th Floor, Seabreeze Tower, BKC', 'Mumbai', 'Maharashtra', '27', '400051', 1, 19.0662, 72.8656],
              [$vm, 'SITE', 'Works', 'Plot D-17, MIDC Taloja', 'Navi Mumbai', 'Maharashtra', '27', '410208', 0, 19.0646, 73.1171]]
             as [$pid, $type, $label, $line, $city, $state, $sc, $pin, $bill, $lat, $lon])
        if ($pid && !ops_val("SELECT id FROM partner_addresses WHERE partner_id=? AND label=?", [$pid, $label]))
            tp_insert('partner_addresses', ['partner_id' => $pid, 'address_type' => $type, 'label' => $label, 'line1' => $line,
                'city' => $city, 'state' => $state, 'state_code' => $sc, 'pincode' => $pin, 'country' => 'India',
                'is_primary' => 1, 'is_billing' => $bill, 'site_lat' => $lat, 'site_lon' => $lon, 'geofence_m' => 500]);
    foreach ([[$c2, 'Kiran Desai', 'Purchase Manager', 'purchase@gulmohar-chem.example', '9800000104'],
              [$cm, 'Sameer Joshi', 'Project QA Lead', 'qa@seabreeze-pp.example', '9800000105'],
              [$vm, 'Anil Rane', 'Works Manager', 'works@saptarishi-forge.example', '9800000106']] as [$pid, $nm, $des, $em, $mob])
        if ($pid && !ops_val("SELECT id FROM partner_contacts WHERE partner_id=? AND email=?", [$pid, $em]))
            tp_insert('partner_contacts', ['partner_id' => $pid, 'name' => $nm, 'designation' => $des, 'email' => $em, 'mobile' => $mob, 'is_primary' => 1]);
    return ['client2' => $c2, 'client_mum' => $cm, 'vendor_mum' => $vm];
}

/** A product from the product list (Masters), by words in its name; 0 if the list has none. */
function demo_product($words) {
    if (!function_exists('pitem_groups')) return 0;
    foreach (pitem_groups() as $g) foreach (($g['items'] ?? []) as $id => $label)
        if (stripos((string) $label, $words) !== false) return (int) $id;
    return 0;
}

// ---- The story: made again for TODAY on every Prepare and Reset -------------------
function demo_story() {
    if (function_exists('tp_seeders')) tp_seeders();     // loads the OPS-C helpers (tp_c_report, tp_c_checkins …)
    $ahm = demo_office_ahm();
    $C = demo_partner(DEMO_CLIENT); $V = demo_partner(DEMO_VENDOR); $V2 = demo_partner(DEMO_VENDOR2);
    if (!$C || !$V || !$V2) return ['error' => 'The demo client and vendors are missing — press Prepare demo first.'];
    $ravi = demo_ins('ravi'); $amit = demo_ins('amit');
    $addr = fn($pid) => (int) (ops_val("SELECT id FROM partner_addresses WHERE partner_id=? AND address_type='SITE' ORDER BY id LIMIT 1", [$pid]) ?: 0) ?: null;
    $bill = (int) (ops_val("SELECT id FROM partner_addresses WHERE partner_id=? AND is_billing=1 ORDER BY id LIMIT 1", [$C]) ?: 0) ?: null;
    $tube = demo_product('seamless') ?: demo_product('tube') ?: demo_product('pipe');
    $vessel = demo_product('pressure vessel') ?: demo_product('vessel');
    $note = 'Demo — example record.';
    $out = [];
    $hs = demo_history_start();

    // 1. Sales: an accepted quotation and the open contract made from it.
    $q = tp_insert('quotations', ['quote_no' => 'DEMO-Q-001', 'rev' => 0, 'is_current' => 1, 'client_id' => $C, 'client_name' => DEMO_CLIENT,
        'contact_name' => DEMO_PORTAL['name'], 'contact_email' => DEMO_PORTAL['email'], 'sbu' => 'IND', 'office_id' => $ahm,
        'subject' => 'Third-party inspection of tubes and pressure vessels — annual rate contract (example)', 'currency' => 'INR',
        'validity_days' => 30, 'status' => 'ACCEPTED', 'sent_at' => date('c', strtotime($hs . ' -14 days')), 'accepted_date' => date('Y-m-d', strtotime($hs . ' -6 days')),
        'subtotal' => 600000, 'gst_pct' => 18, 'gst_amount' => 108000, 'total_amount' => 708000,
        'contract_number' => 'DEMO-CT-001', 'created_by' => 'Pooja Nair', 'created_at' => date('c', strtotime($hs . ' -16 days')), 'updated_at' => date('c')]);
    $ct = tp_insert('partner_contracts', ['partner_id' => $C, 'contract_number' => 'DEMO-CT-001', 'title' => 'Annual inspection rate contract (example)',
        'quotation_id' => $q, 'start_date' => $hs, 'end_date' => date('Y-m-d', strtotime($hs . ' +1 year -1 day')), 'is_active' => 1, 'open_status' => 'OPEN', 'branch_id' => $ahm,
        'requested_by' => 'Pooja Nair', 'requested_at' => date('c', strtotime($hs . ' -5 days')), 'sbu' => 'IND', 'notes' => $note]);
    if ($q && $ct) db()->prepare("UPDATE quotations SET contract_id=? WHERE id=?")->execute([$ct, $q]);
    $base = ['client_id' => $C, 'office_id' => $ahm, 'quotation_id' => $q ?: null, 'contract_number' => 'DEMO-CT-001',
             'billing_address_id' => $bill, 'created_by' => DEMO_BY, 'notes' => $note, 'coordinator_id' => null,
             //  EXAMPLE rates for the demo only (the bar says every number is an example) — not a price rule.
             'billable_basis' => 'MANDAY', 'billable_rate' => 12000, 'billable_qty' => 1, 'billable_value' => 12000];

    // 2. Done last working day: Ravi inspected at Shreeji Tubes, report issued — the
    //    client downloads it, checks it on /verify, and accepts it.
    $past = tp_c_past(1, $ahm)[0] ?? tp_d(-1);
    $c100 = tp_call('DEMO-C-100', $base + ['vendor_id' => $V, 'site_address_id' => $addr($V), 'product_item_id' => $tube ?: null,
        'date' => $past, 'call_received_date' => tp_d(-4), 'client_call_ref' => 'SEPL/IC/0417', 'supply_po_ref' => 'SEPL-PO-2291',
        'offered_scope' => 'Seamless tubes ASTM A106 Gr. B, 120 nos — visual, dimensional, review of mill certificates (example)']);
    $j100 = tp_job('DEMO-J-100', $c100, ['inspector_id' => $ravi ?: null, 'date' => $past, 'invoice_value' => 12000, 'created_by' => DEMO_BY]);
    tp_c_checkins($j100, $ravi, $past, ['ENTRY', 'EXIT'], true);
    try { db()->prepare("UPDATE site_visits SET by_user='ravi', note='Arrived at the works' WHERE job_id=? AND kind='ENTRY'")->execute([$j100]);
          db()->prepare("UPDATE site_visits SET by_user='ravi', note='Left the works' WHERE job_id=? AND kind='EXIT'")->execute([$j100]); } catch (Throwable $e) {}
    $r100 = tp_c_report('DEMO-IR-0001', $j100, 'IR', ['status' => 'ISSUED', 'result' => 'ACCEPTED', 'release_status' => 'RELEASED', 'inspection_date' => $past]);
    if ($r100) {
        db()->prepare("UPDATE report_docs SET title=?, remarks=?, finalized_by='Sanjay Iyer', approved_by='Vikram Rao', created_by='Ravi Patel' WHERE id=?")
            ->execute(['Inspection report — seamless tubes, Lot 1', 'All 120 tubes accepted. Mill certificates reviewed (example).', $r100]);
        if (function_exists('verify_code_for')) verify_code_for(['id' => $r100]);
        if (function_exists('idems_seal_content')) try { idems_seal_content($r100); } catch (Throwable $e) {}
        tp_c_close_day($j100, $past, $r100);
        db()->prepare("UPDATE jobs SET closed_flag=1, closed_at=?, report_upload_date=?, tat_days=0, report_approval='APPROVED', report_approved_by='Vikram Rao', report_approved_at=? WHERE id=?")
            ->execute([date('c'), $past, date('c'), $j100]);
    }
    $out['done'] = 'DEMO-C-100';

    // 3. Today: Ravi is allocated at Om Pressure Vessels — he checks in on his phone
    //    and writes the report live in the demo.
    $c102 = tp_call('DEMO-C-102', $base + ['vendor_id' => $V2, 'site_address_id' => $addr($V2), 'product_item_id' => $vessel ?: null,
        'date' => tp_d(0), 'call_received_date' => tp_d(-2), 'client_call_ref' => 'SEPL/IC/0421', 'supply_po_ref' => 'SEPL-PO-2307',
        'offered_scope' => 'Pressure vessel, 12 m³ — hydrostatic test witness at 1.3 × design pressure (example)']);
    tp_job('DEMO-J-102', $c102, ['inspector_id' => $ravi ?: null, 'date' => tp_d(0), 'invoice_value' => 12000, 'created_by' => DEMO_BY]);
    $out['today'] = 'DEMO-C-102';

    // 4. Just received: Lot 2, waiting for the coordinator to allocate it.
    tp_call('DEMO-C-101', $base + ['vendor_id' => $V, 'site_address_id' => $addr($V), 'product_item_id' => $tube ?: null,
        'date' => tp_c_workdays_from(tp_d(2), 1, $ahm)[0] ?? tp_d(2), 'call_received_date' => tp_d(0),
        'client_call_ref' => 'SEPL/IC/0424', 'supply_po_ref' => 'SEPL-PO-2291', 'status' => 'OPEN',
        'offered_scope' => 'Seamless tubes ASTM A106 Gr. B, Lot 2, 80 nos — stage inspection (example)']);
    $out['to_allocate'] = 'DEMO-C-101';

    // 5. A long-term site posting: Amit is resident at the client's project for six
    //    months from today — saved as the call form saves one (a monthly engagement,
    //    weekly reports), so the register reads "Running", not "late".
    $from = tp_d(0); $to = date('Y-m-d', strtotime($from . ' +6 months -1 day'));
    $post = ['engagement_type' => 'MONTHLY', 'months_count' => 6, 'manmonth_basis' => 'CALENDAR', 'reporting_frequency' => 'WEEKLY',
             'inspection_dates' => $from, 'schedule_end_date' => $to];
    $c103 = tp_call('DEMO-C-103', $post + ['billable_basis' => 'MANMONTH', 'billable_rate' => 240000, 'billable_qty' => 6, 'billable_value' => 1440000] + $base + ['vendor_id' => $C, 'inspection_type' => 'DEPUTATION', 'date' => $from,
        'call_received_date' => tp_d(-10),
        'offered_scope' => 'Resident inspector at the refinery expansion project — piping and structural, 6 months (example)']);
    tp_job('DEMO-J-103', $c103, $post + ['inspector_id' => $amit ?: null, 'job_type' => 'DEPUTATION', 'date' => $from, 'invoice_value' => 1440000,
        'inspection_start_date' => $from, 'inspection_end_date' => $to, 'created_by' => DEMO_BY]);
    $out['posting'] = 'DEMO-C-103';

    // 6. The client asked through the portal this morning — on the coordinator's Home.
    $cu = (int) (ops_val("SELECT id FROM client_users WHERE LOWER(email)=?", [DEMO_PORTAL['email']]) ?: 0);
    if ($cu) tp_insert('portal_requests', ['partner_id' => $C, 'client_user_id' => $cu,
        'subject' => 'Seamless tubes — Lot 3 stage inspection', 'detail' => '60 nos ready for inspection at the works (example).',
        'site' => DEMO_VENDOR . ' — Plot 44, GIDC Kathwada, Ahmedabad', 'wanted_on' => tp_d(6), 'contact_name' => DEMO_PORTAL['name'],
        'contact_phone' => DEMO_PORTAL['mobile'], 'status' => 'NEW', 'created_at' => date('c', strtotime('-2 hours')),
        'contract_id' => $ct ?: null, 'inspection_type' => 'INSPECTION', 'vendor_id' => $V, 'site_address_id' => $addr($V),
        'office_id' => $ahm, 'product_item_id' => $tube ?: null]);
    $out['portal_request'] = 'Lot 3';

    // 7. Ravi's expense claim for the day at Shreeji Tubes — submitted, waiting for Vikram.
    if ($ravi && function_exists('exp_insert_line')) {
        [$vid] = tp_c_voucher($ravi, $past, 'DRAFT', 0);
        $job = function_exists('exp_job') ? exp_job($j100) : null;
        $head = fn($t) => (string) (ops_val("SELECT code FROM expense_heads WHERE active=1 AND head_type=? ORDER BY sort_order, id LIMIT 1", [$t]) ?: '');
        //  V76 — each line under the head it really is (Auto / local conveyance, Food bills); it was
        //  "Bus ticket — Lunch at site" because the first bill head in the list was taken.
        $byCode = fn($c) => (string) (ops_val("SELECT code FROM expense_heads WHERE active=1 AND code=?", [$c]) ?: '');
        foreach ([['NOBILL', 180, 'Auto to the works and back (example)', 'AUTO'], ['BILL', 320, 'Lunch at site (example)', 'FOODBILL']] as [$t, $amt, $txt, $want]) {
            $code = $byCode($want) ?: $head($t);
            if ($vid && $code !== '') {
                $line = exp_insert_line(['id' => $vid], ['date' => $past, 'job' => $job ?: null, 'code' => $code, 'amount' => $amt, 'note' => $txt, 'source' => 'MANUAL']);
                if ($line) tp_track('voucher_entries', $line);
            }
        }
        if ($vid) {
            if (function_exists('exp_recalc_total')) exp_recalc_total($vid);
            db()->prepare("UPDATE vouchers SET status='SUBMITTED', submitted_at=?, submitted_by='Ravi Patel', created_by='Ravi Patel' WHERE id=?")->execute([date('c'), $vid]);
        }
        $out['voucher'] = $vid ? 'Ravi Patel — submitted' : '';
    }

    // 8. The rest of the company: the Mumbai branch, a call between the two offices, an
    //    engineer changed midway, and the year's work behind every dashboard.
    $out += demo_story_more(['C' => $C, 'V' => $V, 'V2' => $V2, 'ct' => $ct, 'q' => $q, 'hs' => $hs, 'tube' => $tube, 'vessel' => $vessel]);
    $out['contract_numbers'] = demo_link_contract_numbers();

    setting_set(DEMO_STORY_AT, date('c'));
    return $out;
}

// ============================================================================
//  The rest of the company (owner, 8 Dec 2026: "inspector changed in between, counter
//  office inspection calls … demo data for director, operation manager, branch manager
//  … full filled dashboard"). Every record below is made the way the app's own screens
//  make it, and every figure on a dashboard is then WORKED OUT by the app from them —
//  nothing on a dashboard is typed in. All names, rates and amounts are examples.
// ============================================================================

/** Where the year's history starts: 1 April of this financial year — and never fewer
 *  than six months back, so a demo early in the year still has a history to show. */
function demo_history_start() {
    $fy = function_exists('fy_range') && function_exists('current_fy') ? fy_range(current_fy())[0] : date('Y') . '-04-01';
    $six = date('Y-m-01', strtotime(date('Y-m-01') . ' -6 months'));
    return min($fy, $six);
}

/** A call's credit to the executing office, agreed between the two offices (lib/settlement.php
 *  statuses: PROPOSED → COUNTERED → AGREED). EXAMPLE: ₹9,000 per man-day. */
function demo_credit_agreed($days, $at) {
    return ['credit_type' => 'MANDAY', 'credit_rate' => 9000, 'expected_credit' => 9000 * $days, 'credit_offer' => 9000,
            'credit_status' => 'AGREED', 'credit_agreed_at' => $at, 'credit_agreed_by' => DEMO_BY];
}

/** A finished job: visit days closed with the report, the report issued on time (or late),
 *  the job closed and its reporting manager's sign-off — the same columns the app writes. */
function demo_finish_job($jobId, array $days, $irn, $approver, $reportedOn) {
    $last = end($days);
    $r = tp_c_report($irn, $jobId, 'IR', ['status' => 'ISSUED', 'result' => 'ACCEPTED', 'release_status' => 'RELEASED', 'inspection_date' => $last]);
    if ($r) db()->prepare("UPDATE report_docs SET title=?, remarks=?, issue_date=?, approved_by=?, finalized_by=?, finalized_at=?, approved_at=?, submitted_at=? WHERE id=?")
        ->execute(['Inspection report — ' . $irn, 'Accepted (example).', $reportedOn, $approver, $approver,
                   $reportedOn . 'T16:00:00', $reportedOn . 'T12:00:00', $reportedOn . 'T10:00:00', $r]);
    //  The client's answer, through the app's own acceptance step — for reports older than a
    //  week; the newest stay "awaiting a client answer", as they would in real life.
    if ($r && $reportedOn <= tp_d(-7) && function_exists('rcr_decide')) {
        $doc = ops_one("SELECT * FROM report_docs WHERE id=?", [$r]);
        $who = ops_one("SELECT name, email FROM partner_contacts WHERE partner_id=? ORDER BY is_primary DESC, id LIMIT 1", [(int) ($doc['client_id'] ?? 0)]) ?: [];
        try {
            if ($doc && rcr_decide($doc, ['decision' => 'ACCEPTED'], ['partner_id' => (int) $doc['client_id'], 'id' => 0,
                    'name' => (string) ($who['name'] ?? ''), 'email' => (string) ($who['email'] ?? '')]) === '') {
                $at = date('Y-m-d', strtotime($reportedOn . ' +2 days')) . 'T11:30:00';
                db()->prepare("UPDATE report_client_reviews SET decided_at=?, ip='' WHERE report_doc_id=?")->execute([$at, $r]);
                db()->prepare("UPDATE report_docs SET client_decision_at=? WHERE id=?")->execute([$at, $r]);
            }
        } catch (Throwable $e) {}
    }
    foreach ($days as $d) tp_c_close_day($jobId, $d, $r);
    //  tat_days the way a real closure sets it (lib/ops.php job-close: inspection end → report date),
    //  so the report turnaround figures have something to read (V61 item 6a).
    $tat = function_exists('days_between') ? days_between($last, $reportedOn) : null;
    db()->prepare("UPDATE jobs SET closed_flag=1, closed_at=?, report_upload_date=?, report_approval='APPROVED', report_approved_by=?, report_approved_at=?, stage='CLOSED', tat_days=? WHERE id=?")
        ->execute([$last . 'T18:00:00', $reportedOn, $approver, $reportedOn . 'T12:00:00', $tat, $jobId]);
    $callId = (int) ops_val("SELECT call_id FROM jobs WHERE id=?", [$jobId]);
    if ($callId && function_exists('tosrm_set_status')) try {
        if (tosrm_set_status($callId, 'CLOSED', 'Inspection done and report issued (example)', DEMO_BY, true)) {
            //  Dated the day the report went out, not the day the demo was made — otherwise every
            //  past call reads "closed this month" on the coordinator's Home. (Made-up history: the
            //  call is shown as closed in the normal way, not as an override.)
            db()->prepare("UPDATE call_status_events SET at=?, reason='Inspection done and report issued (example)' WHERE call_id=? AND new_status='CLOSED'")
                ->execute([date('c', strtotime($reportedOn . ' 18:00')), $callId]);
            db()->prepare("UPDATE calls SET updated_at=? WHERE id=?")->execute([date('c', strtotime($reportedOn . ' 18:00')), $callId]);
        }
    } catch (Throwable $e) {}
    return $r;
}

/** V61 item 6b (owner, 9 Dec 2026): example deals, so the Sales dashboard, the funnel and the deal
 *  win rate have something to show. Made with the app's own opp_create / opp_link_quote / opp_move,
 *  like a salesperson would. Every name and amount is an example.
 *  Owner, 9 Dec 2026 (T-20): a deal and its quotation are ONE piece of business — so each deal of the
 *  year is built from this year's quotation (same client, same value before GST, same outcome, same
 *  day), linked to it, and a won deal's close date is the day it was won. Deals won this year then
 *  equal quotations won this year (₹4.2 L, 2 won / 2 lost) on every screen. Two early deals have no
 *  quotation yet — that is normal at their stage. */
function demo_sales_pipeline($C, $C2, $CM, $ahm, $mum, $hsAgo, array &$warn, array $Q = []) {
    if (!function_exists('opp_create') || !function_exists('opp_move')) return [];
    $made = 0;
    $stageOf = function ($pipe, $kind, $nth = 0) {
        $i = 0;
        foreach (pipeline_stages($pipe) as $s) if (($s['kind'] ?? 'OPEN') === $kind) { if ($i === $nth) return (int)$s['id']; $i++; }
        return 0;
    };
    $quoteStage = function ($pipe) {
        $qs = function_exists('opp_quote_stage') ? opp_quote_stage(array_values(pipeline_stages($pipe) ?: []), $pipe) : null;
        return $qs ? (int)$qs['stage']['id'] : 0;
    };
    //  [name, partner, office, value (= the quotation before GST), where it ends (OPEN stage number |
    //   'QUOTE' = the quotation stage | WON | LOST), days ago it got there (= the quotation's day),
    //   lost reason, the quotation]
    $deals = [
        ['Hydro-test witness, 6 vessels',     $C,  $ahm, 120000, 'WON',   (int)($hsAgo * 0.5),  '',           $Q['q4'] ?? 0],
        ['Vendor audit and expediting',       $CM, $mum, 300000, 'WON',   (int)($hsAgo * 0.3),  '',           $Q['q5'] ?? 0],
        ['Shutdown inspection support',       $C2, $ahm, 100000, 'LOST',  (int)($hsAgo * 0.4),  'PRICE_HIGH', $Q['q6'] ?? 0],
        ['Storage tank inspection',           $CM, $mum, 180000, 'LOST',  (int)($hsAgo * 0.2),  'TIMELINE',   $Q['q7'] ?? 0],
        ['Structural steel inspection — new unit', $C, $ahm, 200000, 'QUOTE', 6,                '',           $Q['q8'] ?? 0],
        ['Shutdown inspection 2027',          $C,  $ahm, 380000, 1,       12,                   '',           0],
        ['Vendor assessment — 5 new suppliers', $CM, $mum, 140000, 0,     8,                    '',           0],
    ];
    foreach ($deals as [$name, $pid, $off, $val, $end, $ago, $why, $qid]) {
        if (!$pid) continue;
        if (ops_val("SELECT id FROM opportunities WHERE name=?", [$name . ' (example)'])) continue;
        $closeOn = in_array($end, ['WON', 'LOST'], true) ? date('Y-m-d', strtotime("-$ago days")) : date('Y-m-d', strtotime('+' . max(10, 40 - $ago) . ' days'));
        $r = opp_create(['name' => $name . ' (example)', 'partner_id' => $pid, 'office_id' => $off, 'sbu' => 'IND', 'value' => $val,
            'source' => 'Referral', 'owner_name' => 'Pooja Nair', 'expected_close' => $closeOn,
            'requirement' => 'Example deal for the demo.']);
        if (empty($r['id'])) { $warn[] = 'Example deal not made: ' . ($r['err'] ?? $name); continue; }
        $id = (int)$r['id']; $made++;
        if ($qid && function_exists('opp_link_quote')) { $e = opp_link_quote($id, $qid); if ($e !== '') $warn[] = 'Example deal not linked to its quotation: ' . $e; }
        $pipe = (int)ops_val("SELECT pipeline_id FROM opportunities WHERE id=?", [$id]);
        $to = $end === 'QUOTE' ? $quoteStage($pipe) : (is_int($end) ? $stageOf($pipe, 'OPEN', $end) : $stageOf($pipe, $end));
        if ($to && $to !== (int)ops_val("SELECT stage_id FROM opportunities WHERE id=?", [$id])) {
            $m = opp_move($id, $to, $end === 'LOST' ? ['lost_reason' => $why, 'lost_note' => 'Example.'] : [], true);
            if (!empty($m['err'])) $warn[] = 'Example deal not moved: ' . $m['err'];
        }
        //  Dated in the past, as a real year's deals would be; a won deal names its quotation.
        $at = date('c', strtotime("-$ago days"));
        db()->prepare("UPDATE opportunities SET created_at=?, stage_since=?, expected_close=?, won_at=CASE WHEN status<>'OPEN' THEN ? ELSE won_at END, won_by=CASE WHEN status<>'OPEN' THEN 'Pooja Nair' ELSE won_by END,
                       won_quotation_id=CASE WHEN status='WON' THEN ? ELSE won_quotation_id END WHERE id=?")
            ->execute([date('c', strtotime('-' . ($ago + 20) . ' days')), $at, $closeOn, $at, $qid ?: null, $id]);
        //  V76 (demo check, 12 Dec 2026) — the deal belongs to its salesperson, not to whoever
        //  pressed Prepare: an Ahmedabad deal is Pooja's, a Mumbai deal the Mumbai branch
        //  manager's (Rohit). Pooja's Sales home read "Open pipeline ₹0" because every deal was
        //  the preparer's.
        $ownerU = ops_one("SELECT id, first_name, last_name, username FROM users WHERE username=? AND is_active=1", [$off === $mum ? 'rohit' : 'pooja']);
        if ($ownerU) {
            $nm = trim(($ownerU['first_name'] ?? '') . ' ' . ($ownerU['last_name'] ?? '')) ?: $ownerU['username'];
            db()->prepare("UPDATE opportunities SET owner_user_id=?, owner_name=?, won_by=CASE WHEN status<>'OPEN' THEN ? ELSE won_by END WHERE id=?")
                ->execute([(int)$ownerU['id'], $nm, $nm, $id]);
        }
    }
    return ['deals' => $made];
}

function demo_story_more(array $x) {
    $ahm = demo_office_ahm(); $mum = demo_office_mum();
    $C = $x['C']; $V = $x['V']; $V2 = $x['V2']; $hs = $x['hs'];
    $C2 = demo_partner(DEMO_CLIENT2); $CM = demo_partner(DEMO_CLIENT_MUM); $VM = demo_partner(DEMO_VENDOR_MUM);
    if (!$mum || !$C2 || !$CM || !$VM) return ['more' => 'The Mumbai branch is missing — press Prepare demo on a fresh demo site.'];
    $ravi = demo_ins('ravi'); $vikram = demo_ins('vikram'); $amit = demo_ins('amit'); $imran = demo_ins('imran');
    $site = fn($pid) => (int) (ops_val("SELECT id FROM partner_addresses WHERE partner_id=? AND address_type='SITE' ORDER BY id LIMIT 1", [$pid]) ?: 0) ?: null;
    $bill = fn($pid) => (int) (ops_val("SELECT id FROM partner_addresses WHERE partner_id=? AND is_billing=1 ORDER BY id LIMIT 1", [$pid]) ?: 0) ?: null;
    $note = 'Demo — example record.';
    $out = [];
    $warn = [];

    // ---- 1. Sales: the other quotations of the year (won, lost, awaiting reply) -------------
    //  EXAMPLE values. A quotation's figures: subtotal + 18% GST = total.
    $quote = function ($no, $pid, $name, $off, $subject, $sub, $status, $sentDaysAgo, $acceptedOn = '', $contract = '', $lost = '') {
        return tp_insert('quotations', ['quote_no' => $no, 'rev' => 0, 'is_current' => 1, 'client_id' => $pid, 'client_name' => $name,
            'sbu' => 'IND', 'office_id' => $off, 'subject' => $subject . ' (example)', 'currency' => 'INR', 'validity_days' => 30,
            'subtotal' => $sub, 'gst_pct' => 18, 'gst_amount' => round($sub * 0.18), 'total_amount' => round($sub * 1.18),
            'status' => $status, 'lost_reason' => $lost, 'sent_at' => date('c', strtotime("-$sentDaysAgo days")),
            'accepted_date' => $acceptedOn, 'contract_number' => $contract, 'created_by' => 'Pooja Nair',
            'created_at' => date('c', strtotime('-' . ($sentDaysAgo + 2) . ' days')), 'updated_at' => date('c')]);
    };
    $hsAgo = max(10, (int) floor((time() - strtotime($hs)) / 86400));
    $q2 = $quote('DEMO-Q-002', $C2, DEMO_CLIENT2, $ahm, 'Inspection of process vessels — rate contract', 220000, 'ACCEPTED', $hsAgo + 6, date('Y-m-d', strtotime($hs . ' -2 days')), 'DEMO-CT-002');
    $q3 = $quote('DEMO-Q-003', $CM, DEMO_CLIENT_MUM, $mum, 'Forgings and piping inspection — rate contract', 400000, 'ACCEPTED', $hsAgo + 8, date('Y-m-d', strtotime($hs . ' -3 days')), 'DEMO-CT-003');
    $q4 = $quote('DEMO-Q-004', $C, DEMO_CLIENT, $ahm, 'Hydro-test witness, 6 vessels', 120000, 'ACCEPTED', (int) ($hsAgo * 0.55), tp_d(-(int) ($hsAgo * 0.5)), 'DEMO-CT-001');
    $q5 = $quote('DEMO-Q-005', $CM, DEMO_CLIENT_MUM, $mum, 'Vendor audit and expediting', 300000, 'ACCEPTED', (int) ($hsAgo * 0.35), tp_d(-(int) ($hsAgo * 0.3)), 'DEMO-CT-003');
    $q6 = $quote('DEMO-Q-006', $C2, DEMO_CLIENT2, $ahm, 'Shutdown inspection support', 100000, 'LOST', (int) ($hsAgo * 0.45), '', '', 'Price — the client chose a local agency (example)');
    $q7 = $quote('DEMO-Q-007', $CM, DEMO_CLIENT_MUM, $mum, 'Storage tank inspection', 180000, 'LOST', (int) ($hsAgo * 0.25), '', '', 'Timing — the project was postponed (example)');
    $q8 = $quote('DEMO-Q-008', $C, DEMO_CLIENT, $ahm, 'Structural steel inspection — new unit', 200000, 'SENT', 6);
    //  G2 (owner, 12 Dec 2026): lines on the quotations that carry no contract, so the "Already quoted"
    //  box shows unit, qty and rate. EXAMPLE values; each set adds up to its quotation's figure before
    //  GST, so no total moves. The contracted quotations stay without lines (their contract quantities
    //  are unchanged).
    $qLines = function ($qid, array $ls) {
        if (!$qid) return;
        foreach ($ls as $i => [$svc, $desc, $qty, $unit, $rate]) {
            tp_insert('quote_lines', ['quote_id' => $qid, 'line_no' => $i + 1, 'sbu' => 'IND', 'service_type' => $svc, 'description' => $desc . ' (example)',
                'order_type' => 'LINE', 'qty' => $qty, 'unit' => $unit, 'rate' => $rate, 'amount' => $qty * $rate]);
        }
    };
    $qLines($q6, [['SITE_SUP', 'Shutdown inspection support — inspector on site', 10, 'MANDAY', 8500], ['WITNESS', 'Pressure-test witness', 3, 'VISIT', 5000]]);
    $qLines($q7, [['INSPECTION', 'Tank shell and floor inspection', 12, 'MANDAY', 9000], ['NDT', 'NDT witnessing — weld seams', 6, 'VISIT', 12000]]);
    $qLines($q8, [['INSPECTION', 'Third-party inspection — structural steel', 16, 'MANDAY', 9000], ['WELDING', 'Welding inspection — visual and NDT witness', 8, 'MANDAY', 7000]]);
    $mkContract = function ($pid, $no, $title, $q, $off) use ($hs, $note) {
        $id = tp_insert('partner_contracts', ['partner_id' => $pid, 'contract_number' => $no, 'title' => $title . ' (example)', 'quotation_id' => $q,
            'start_date' => $hs, 'end_date' => date('Y-m-d', strtotime($hs . ' +1 year -1 day')), 'is_active' => 1, 'open_status' => 'OPEN',
            'branch_id' => $off, 'requested_by' => 'Pooja Nair', 'requested_at' => date('c', strtotime($hs)), 'sbu' => 'IND', 'notes' => $note]);
        if ($q && $id) db()->prepare("UPDATE quotations SET contract_id=? WHERE id=?")->execute([$id, $q]);
        return $id;
    };
    $mkContract($C2, 'DEMO-CT-002', 'Process vessel inspection rate contract', $q2, $ahm);
    $mkContract($CM, 'DEMO-CT-003', 'Forgings and piping inspection rate contract', $q3, $mum);
    $out['quotes'] = 8;
    $out += demo_sales_pipeline($C, $C2, $CM, $ahm, $mum, $hsAgo, $warn, ['q4' => $q4, 'q5' => $q5, 'q6' => $q6, 'q7' => $q7, 'q8' => $q8]);

    // ---- 2. The year's work, month by month: each engineer busy most days -------------------
    //  About 15 working days a month each — what a real agency's engineers do — so the profit
    //  screens show a believable business, not a loss. Each line: [contracting office, executing
    //  office, client, contract, vendor, engineer, approver, working day of the month to start,
    //  days, EXAMPLE rate per man-day]. Lines for one engineer never overlap.
    $plan = [
        [$ahm, $ahm, $C,  'DEMO-CT-001', $V,  $ravi,   'Vikram Rao',      0, 3, 12000],
        //  Mumbai holds the contract; the works are in Ahmedabad, so Ahmedabad's engineer goes.
        [$mum, $ahm, $CM, 'DEMO-CT-003', $V,  $ravi,   'Vikram Rao',      4, 3, 14000],
        [$ahm, $ahm, $C,  'DEMO-CT-001', $V2, $ravi,   'Vikram Rao',      8, 4, 12000],
        [$ahm, $ahm, $C2, 'DEMO-CT-002', $V2, $ravi,   'Vikram Rao',     13, 3, 11000],
        [$ahm, $ahm, $C,  'DEMO-CT-001', $V,  $ravi,   'Vikram Rao',     17, 2, 12000],
        [$ahm, $ahm, $C,  'DEMO-CT-001', $V2, $vikram, 'Sanjay Iyer',     1, 4, 12000],
        [$ahm, $ahm, $C2, 'DEMO-CT-002', $V2, $vikram, 'Sanjay Iyer',     6, 3, 11000],
        [$ahm, $ahm, $C,  'DEMO-CT-001', $V,  $vikram, 'Sanjay Iyer',    10, 4, 12000],
        [$mum, $ahm, $CM, 'DEMO-CT-003', $V,  $vikram, 'Sanjay Iyer',    16, 3, 14000],
        [$ahm, $ahm, $C2, 'DEMO-CT-002', $V2, $amit,   'Vikram Rao',      0, 4, 11000],
        [$ahm, $ahm, $C,  'DEMO-CT-001', $V,  $amit,   'Vikram Rao',      5, 4, 12000],
        [$ahm, $ahm, $C2, 'DEMO-CT-002', $V,  $amit,   'Vikram Rao',     10, 4, 11000],
        [$ahm, $ahm, $C,  'DEMO-CT-001', $V2, $amit,   'Vikram Rao',     15, 4, 12000],
        [$mum, $mum, $CM, 'DEMO-CT-003', $VM, $imran,  'Rohit Kulkarni',  0, 4, 14000],
        [$mum, $mum, $CM, 'DEMO-CT-003', $VM, $imran,  'Rohit Kulkarni',  5, 4, 14000],
        [$mum, $mum, $CM, 'DEMO-CT-003', $VM, $imran,  'Rohit Kulkarni', 10, 4, 14000],
        [$mum, $mum, $CM, 'DEMO-CT-003', $VM, $imran,  'Rohit Kulkarni', 15, 4, 14000],
    ];
    $latePi = 13;                       // Imran's first job of the third month: the late report
    $worked = [];                       // [engineer][month] => [[day, job id], …] — for the vouchers
    $eq = demo_equipment();             // the instruments, so Vikram's reports name the one he used
    $months = [];
    for ($m = strtotime(substr($hs, 0, 7) . '-01'); $m < strtotime(date('Y-m-01')); $m = strtotime(date('Y-m-d', $m) . ' +1 month')) $months[] = date('Y-m-01', $m);
    $quoteOf = ['DEMO-CT-001' => $x['q'] ?: null, 'DEMO-CT-002' => $q2 ?: null, 'DEMO-CT-003' => $q3 ?: null];   // each call carries its contract's quotation
    $jobsBy = [];                       // [month][contracting office][client] => job ids — for the invoices
    $n = 0;
    foreach ($months as $mi => $mFirst) {
        $wd = tp_c_workdays_from($mFirst, 23, $ahm);
        foreach ($plan as $pi => [$hold, $exe, $cl, $ctNo, $ven, $ins, $appr, $start, $len, $rate]) {
            $days = array_slice($wd, $start, $len);
            if (count($days) < $len || end($days) >= tp_d(0)) continue;
            $code = date('ym', strtotime($mFirst)) . '-' . ($pi + 1);
            $cross = $hold !== $exe;
            //  V61 item 6a (owner, 9 Dec 2026): realistic made-up history. A call comes in two days
            //  before its first visit (one in six four days — late against the example target), it is
            //  given to an engineer (or forwarded to the other office) the next day.
            $gap = (($pi + $mi) % 6 === 0) ? 4 : 2;
            $rcv = date('Y-m-d', strtotime($days[0] . " -$gap days"));
            $handed = date('c', strtotime($rcv . ' +1 day 11:00'));
            $call = ['client_id' => $cl, 'office_id' => $hold, 'executing_office_id' => $exe, 'contract_number' => $ctNo, 'quotation_id' => $quoteOf[$ctNo] ?? null,
                'vendor_id' => $ven, 'site_address_id' => $site($ven), 'billing_address_id' => $bill($cl),
                'call_received_date' => $rcv, 'allocated_at' => $handed, 'created_by' => $hold === $mum ? 'Meera Pillai' : DEMO_BY,
                'notes' => $note, 'offered_scope' => 'Stage inspection (example)', 'supply_po_ref' => 'PO-' . $code,
                'billable_basis' => 'MANDAY', 'billable_rate' => $rate, 'billable_qty' => $len, 'billable_value' => $rate * $len]
                + ($cross ? demo_credit_agreed($len, $handed) + ['forwarded_at' => $handed] : []);
            $callId = tp_call('DEMO-C-' . $code, tp_c_multi($days, $call));
            $jobId = tp_job('DEMO-J-' . $code, $callId, tp_c_multi($days, ['inspector_id' => $ins ?: null, 'invoice_value' => $rate * $len,
                'created_by' => $exe === $mum ? 'Meera Pillai' : DEMO_BY] + ($cross ? ['expected_credit' => 9000 * $len] : [])));
            //  Allocating the job stamps calls.allocated_at with today; put back the history date (V61 6a).
            db()->prepare("UPDATE calls SET allocated_at=? WHERE id=?")->execute([$handed, $callId]);
            //  Reports go in the next working day; one Mumbai report in the third month went in
            //  five days late — the client's concern about it is below.
            $late = ($mi === 2 && $pi === $latePi);
            $next = tp_c_workdays_from(date('Y-m-d', strtotime(end($days) . ' +1 day')), $late ? 5 : 1, $exe);
            $reportedOn = min(end($next), tp_d(0));
            $rep = demo_finish_job($jobId, $days, 'DEMO-IR-' . $code, $appr, $reportedOn);
            if ($ins) foreach ($days as $d) $worked[$ins][$mFirst][] = [$d, $jobId];
            //  Vikram's thickness gauge was in calibration then; his reports record that they used it.
            if ($rep && $ins === $vikram && !empty($eq['ut']) && function_exists('report_equipment_add'))
                report_equipment_add($rep, $eq['ut'], end($days));
            $jobsBy[$mFirst][$hold][$cl][] = $jobId;
            $n++;
        }
    }
    $out['history_jobs'] = $n;

    // ---- 3. Invoices for each month's work, issued early next month; money received ---------
    //  Through the app's own books: create → a line per job → issue (this also books the
    //  credit between the offices) → payment. EXAMPLE terms: 30 days.
    $u = current_user();
    $paidBy = fn($inv, $amt, $on) => books_invoice_pay($inv, ['amount' => $amt, 'receipt_date' => $on, 'mode' => 'NEFT', 'reference' => 'UTR-DEMO-' . $inv]);
    $inv = 0; $last = end($months);
    foreach ($jobsBy as $mFirst => $byOffice) {
        $on = tp_c_workdays_from(date('Y-m-d', strtotime($mFirst . ' +1 month')), 2, $ahm)[1] ?? '';
        if ($on === '' || $on > tp_d(0)) continue;
        foreach ($byOffice as $off => $byClient) foreach ($byClient as $cl => $jobIds) {
            if ($mFirst === $last && $cl === $C2) continue;            // last month's Gulmohar job: still to bill
            $r = books_invoice_create(['partner_id' => $cl, 'office_id' => $off, 'sbu' => 'IND', 'invoice_date' => $on, 'credit_days' => 30,
                'payment_terms' => '30 days from invoice (example)', 'notes' => $note]);
            if (!empty($r['err'])) { $warn[] = $r['err']; continue; }
            $id = (int) $r['id'];
            foreach ($jobIds as $j) if (($e = books_line_add($id, ['job_id' => $j])) !== '') $warn[] = $e;
            if (($e = books_issue($id)) !== '') { $warn[] = $e; continue; }
            db()->prepare("UPDATE invoices SET created_by='Kavita Joshi', issued_by='Kavita Joshi', issued_at=? WHERE id=?")->execute([$on . 'T11:00:00', $id]);
            $inv++;
            $total = (float) ops_val("SELECT total FROM invoices WHERE id=?", [$id]);
            $age = (int) floor((time() - strtotime($on)) / 86400);
            //  Who pays when (examples): most pay in about 4 weeks; Gulmohar's invoice from three
            //  months back is unpaid and overdue; Sunrise's invoice from two months back is half paid;
            //  last month's invoices are not due yet.
            $overdueOne = ($cl === $C2 && $mFirst === ($months[count($months) - 4] ?? ''));
            $halfOne = ($cl === $C && $mFirst === ($months[count($months) - 2] ?? ''));
            if ($overdueOne || $age < 35) continue;
            $payOn = date('Y-m-d', strtotime($on . ' +' . (24 + ($off === $mum ? 6 : 0)) . ' days'));
            $paidBy($id, $halfOne ? round($total / 2) : $total, min($payOn, tp_d(-1)));
        }
    }
    try { db()->prepare("UPDATE receipts SET created_by='Kavita Joshi' WHERE reference LIKE 'UTR-DEMO-%'")->execute(); } catch (Throwable $e) {}
    $out['invoices'] = $inv;

    // ---- 4. Two client concerns: one answered and closed, one open --------------------------
    $lateJob = (int) (ops_val("SELECT id FROM jobs WHERE job_code=?", ['DEMO-J-' . date('ym', strtotime($months[2] ?? $hs)) . '-' . ($latePi + 1)]) ?: 0);
    $cmp = function (array $r) { return tp_insert('complaints', $r + ['kind' => 'COMPLAINT', 'source' => 'CLIENT', 'anonymous' => 0, 'created_at' => date('c')]); };
    $cmp(['ref' => 'DEMO-CMP-001', 'channel' => 'EMAIL', 'partner_id' => $CM, 'complainant_name' => 'Sameer Joshi', 'complainant_email' => 'qa@seabreeze-pp.example',
          'subject' => 'Report reached us five days after the inspection', 'description' => 'Our despatch waited for the report (example).',
          'received_on' => date('Y-m-d', strtotime(($months[2] ?? $hs) . ' +25 days')), 'received_by' => 'Meera Pillai', 'job_id' => $lateJob ?: null,
          'inspector_id' => $imran ?: null, 'office_id' => $mum, 'validity' => 'VALID', 'validity_by' => 'Rohit Kulkarni',
          'investigation' => 'The engineer went to two sites back to back with no time to write the report (example).',
          'root_cause' => 'No report-writing time planned between visits (example).', 'outcome' => 'UPHELD',
          'decision_note' => 'Upheld. Report time is now planned into every schedule (example).', 'decided_by' => 'Rohit Kulkarni',
          'status' => 'CLOSED', 'closed_on' => date('Y-m-d', strtotime(($months[2] ?? $hs) . ' +35 days')), 'closed_by' => 'Rohit Kulkarni']);
    $cmp(['ref' => 'DEMO-CMP-002', 'channel' => 'PHONE', 'partner_id' => $C2, 'complainant_name' => 'Kiran Desai', 'complainant_email' => 'purchase@gulmohar-chem.example',
          'subject' => 'Engineer reached the works two hours late', 'description' => 'The vendor\'s team waited for the start of the test (example).',
          'received_on' => tp_d(-3), 'received_by' => DEMO_BY, 'office_id' => $ahm, 'validity' => 'PENDING', 'outcome' => 'PENDING', 'status' => 'OPEN']);
    $out['concerns'] = 2;

    // ---- 5. Engineers' expense claims, month by month: one line per day worked, approved and paid
    //  Each line names its job, so "Profit by work order" sees the job's own travel and the
    //  month-end run sees the days worked. EXAMPLE amounts: local travel and meals per day.
    $code = (string) (ops_val("SELECT code FROM expense_heads WHERE active=1 ORDER BY sort_order, id LIMIT 1") ?: '');
    foreach ($worked as $who => $byMonth) foreach ($byMonth as $mFirst => $daysJobs) {
        [$vid, , $reused] = tp_c_voucher($who, $daysJobs[0][0], 'PAID', 0);
        if (!$vid || $reused || !function_exists('exp_insert_line')) continue;
        if ($code !== '') foreach ($daysJobs as [$d, $jid]) {
            $line = exp_insert_line(['id' => $vid], ['date' => $d, 'job' => ops_one("SELECT * FROM jobs WHERE id=?", [$jid]), 'code' => $code,
                'amount' => 400 + 50 * ($who % 4), 'hours' => 8, 'note' => 'Local travel and meals (example)', 'source' => 'MANUAL']);
            if ($line) tp_track('voucher_entries', $line);
        }
        if (function_exists('exp_recalc_total')) exp_recalc_total($vid);
        $paidOn = min(date('Y-m-d', strtotime($mFirst . ' +1 month +5 days')), tp_d(-1));
        try { db()->prepare("UPDATE vouchers SET status='PAID', paid_at=?, paid_by='Kavita Joshi' WHERE id=?")->execute([$paidOn . 'T12:00:00', $vid]); }
        catch (Throwable $e) { db()->prepare("UPDATE vouchers SET status='PAID' WHERE id=?")->execute([$vid]); }
    }

    // ---- 5a. EXAMPLE yearly salaries (cost to company) and each past month's cost run --------
    //  Only so the profit screens have something to show: Profit by work order, Contract number
    //  register and Business Unit P&L. Run through the app's own month-end cost run.
    //  Engineers' cost sits on their team-member record (costed by the days they work); everyone
    //  else's is a monthly salary on their login, all on the Industrial business unit — the two
    //  places the app keeps them, so the P&L shows "Engineers" and "Other salary" apart.
    $first = $months[0] ?? date('Y-m-01');
    foreach (DEMO_SALARY_EXAMPLE as $login => $ctc) {
        if (in_array($login, DEMO_ENGINEERS, true)) {
            db()->prepare("UPDATE inspectors SET salary_ctc=? WHERE id=(SELECT inspector_id FROM users WHERE LOWER(username)=?)")->execute([$ctc, $login]);
            continue;
        }
        $uid = (int) (ops_val("SELECT id FROM users WHERE LOWER(username)=?", [$login]) ?: 0);
        if (!$uid) continue;
        db()->prepare("UPDATE users SET monthly_ctc=? WHERE id=?")->execute([round($ctc / 12), $uid]);
        if (function_exists('person_split_save')) try {
            person_split_save($uid, (int) date('Y', strtotime($first)), (int) date('n', strtotime($first)), ['IND' => 100],
                (int) (ops_val("SELECT home_office_id FROM users WHERE id=?", [$uid]) ?: 0));
        } catch (Throwable $e) {}
    }
    if (function_exists('costing_run')) {
        if (function_exists('costing_migrate')) try { costing_migrate(); } catch (Throwable $e) {}
        foreach ($months as $mFirst) foreach ([$ahm, $mum] as $off) {
            if (!$off) continue;
            try {
                costing_run((int) date('Y', strtotime($mFirst)), (int) date('n', strtotime($mFirst)), $off, true);
                db()->prepare("UPDATE cost_runs SET run_by='Kavita Joshi', run_at=? WHERE yr=? AND mon=? AND office_id=?")
                    ->execute([date('Y-m-d', strtotime($mFirst . ' +1 month +3 days')) . 'T17:00:00', (int) date('Y', strtotime($mFirst)), (int) date('n', strtotime($mFirst)), $off]);
            } catch (Throwable $e) { $warn[] = 'Cost run ' . substr($mFirst, 0, 7) . ': ' . $e->getMessage(); }
        }
    }

    // ---- 5b. Everyone's confidentiality undertaking, signed when the year began ---------------
    if (function_exists('conf_migrate')) try { conf_migrate(); } catch (Throwable $e) {}
    foreach (DEMO_PEOPLE as $p) {
        $pid = demo_ins($p[0]);
        if ($pid && !ops_val("SELECT id FROM confidentiality_undertakings WHERE person_kind='INSPECTOR' AND person_id=?", [$pid]))
            tp_insert('confidentiality_undertakings', ['person_kind' => 'INSPECTOR', 'person_id' => $pid, 'person_name' => $p[2] . ' ' . $p[3],
                'kind' => 'EMPLOYEE', 'wording_ref' => 'Confidentiality & impartiality undertaking (example)',
                'signed_on' => date('Y-m-d', strtotime($hs . ' -10 days')), 'valid_to' => '', 'note' => $note,
                'recorded_by' => 'Anand Mehta', 'created_at' => date('c')]);
    }

    // ---- 6. Today: Mumbai's own job, and the call Mumbai sends to Ahmedabad ------------------
    $baseM = ['client_id' => $CM, 'office_id' => $mum, 'contract_number' => 'DEMO-CT-003', 'quotation_id' => $q3 ?: null, 'billing_address_id' => $bill($CM),
              'created_by' => 'Meera Pillai', 'notes' => $note, 'billable_basis' => 'MANDAY', 'billable_rate' => 14000, 'billable_qty' => 1, 'billable_value' => 14000];
    $c202 = tp_call('DEMO-C-202', $baseM + ['vendor_id' => $VM, 'site_address_id' => $site($VM), 'date' => tp_d(0), 'call_received_date' => tp_d(-2),
        'supply_po_ref' => 'SPP-PO-7781', 'offered_scope' => 'Forged flanges, 40 nos — dimensional and hardness check (example)']);
    tp_job('DEMO-J-202', $c202, ['inspector_id' => $imran ?: null, 'date' => tp_d(0), 'invoice_value' => 14000, 'created_by' => 'Meera Pillai']);
    $need = tp_c_workdays_from(tp_d(3), 1, $ahm)[0] ?? tp_d(3);
    tp_call('DEMO-C-201', $baseM + demo_credit_agreed(1, date('c', strtotime('-1 day'))) + [
        'executing_office_id' => $ahm, 'vendor_id' => $V, 'site_address_id' => $site($V), 'product_item_id' => $x['tube'] ?: null,
        'date' => $need, 'call_received_date' => tp_d(-1), 'forwarded_at' => date('c', strtotime('-1 day')), 'status' => 'OPEN',
        'client_call_ref' => 'SPP/IC/0098', 'supply_po_ref' => 'SPP-PO-7790',
        'offered_scope' => 'Seamless tubes for the Mumbai project, 50 nos — made in Ahmedabad, inspected there (example)']);
    $out['cross_office'] = 'DEMO-C-201';

    // ---- 7. The engineer changed midway: Ravi is on leave, so Neha moves DEMO-J-104 to Vikram -
    //  Two working days after DEMO-C-101's date, so Ravi is free for C-101 in scene 3.
    $on = tp_c_workdays_from(tp_d(2), 3, $ahm)[2] ?? tp_d(4);
    $c104 = tp_call('DEMO-C-104', ['client_id' => $C, 'office_id' => $ahm, 'contract_number' => 'DEMO-CT-001', 'quotation_id' => $x['q'] ?: null,
        'billing_address_id' => $bill($C), 'created_by' => DEMO_BY, 'notes' => $note, 'vendor_id' => $V2, 'site_address_id' => $site($V2),
        'product_item_id' => $x['vessel'] ?: null, 'date' => $on, 'call_received_date' => tp_d(-3), 'client_call_ref' => 'SEPL/IC/0426',
        'supply_po_ref' => 'SEPL-PO-2311', 'offered_scope' => 'Pressure vessel, 8 m³ — internal visual and hydro-test (example)',
        'billable_basis' => 'MANDAY', 'billable_rate' => 12000, 'billable_qty' => 1, 'billable_value' => 12000]);
    $j104 = tp_job('DEMO-J-104', $c104, ['inspector_id' => $ravi ?: null, 'date' => $on, 'invoice_value' => 12000, 'created_by' => DEMO_BY]);
    if ($ravi && $vikram && function_exists('tosrm_reassign')) {
        if (!ops_val("SELECT id FROM inspector_day_status WHERE inspector_id=? AND day=?", [$ravi, $on]))
            tp_insert('inspector_day_status', ['inspector_id' => $ravi, 'day' => $on, 'status' => 'LEAVE', 'note' => 'Family function (example)',
                'set_by' => 'Ravi Patel', 'created_at' => date('c', strtotime('-1 day'))]);
        //  The app's own "Change engineer" (lib/depchange.php): the job, its visit day and the
        //  history all move to Vikram; Ravi stays on record as the one first allocated.
        $job = ops_one("SELECT * FROM jobs WHERE id=?", [$j104]);
        if ($job && (int) $job['inspector_id'] === $ravi && function_exists('dc_change_engineer')) {
            $e = dc_change_engineer($job, $on, $on, $vikram, 'LEAVE', 'family function (example)');
            if ($e === '') {
                $at = date('c', strtotime('yesterday 16:40'));
                db()->prepare("UPDATE assignment_events SET actor=?, at=? WHERE job_id=? AND kind='REASSIGN'")->execute([DEMO_BY, $at, $j104]);
                try { db()->prepare("UPDATE dep_changes SET by_name=?, at=? WHERE job_id=? AND kind='CHANGE_ENG'")->execute([DEMO_BY, $at, $j104]); } catch (Throwable $ex) {}
            }
            else $warn[] = 'DEMO-J-104: ' . $e;
        }
    }
    $out['changed_engineer'] = 'DEMO-J-104';
    demo_fill_activity($V2);
    $out += demo_spotlights(['C' => $C, 'C2' => $C2, 'CM' => $CM, 'V' => $V, 'V2' => $V2, 'ahm' => $ahm, 'mum' => $mum, 'hs' => $hs,
        'ravi' => $ravi, 'vikram' => $vikram, 'amit' => $amit, 'imran' => $imran, 'eq' => $eq, 'note' => $note, 'bill' => $bill, 'site' => $site], $warn);
    demo_fill_activity($V2);
    if ($warn) $out['warnings'] = array_values(array_unique($warn));
    return $out;
}

/** Every demo call and job carries an Activity code and the shape of the engagement, as the call form requires — "Final
 *  inspection" at the pressure-vessel works, "Stage inspection" elsewhere (the app's own list). */
function demo_fill_activity($finalVendor) {
    $acts = function_exists('activity_options_by_sbu') ? (activity_options_by_sbu()['IND'] ?? []) : [];
    $by = []; foreach ($acts as $a) $by[strtolower($a['label'])] = (int) $a['id'];
    $stage = $by['stage inspection'] ?? ($acts[0]['id'] ?? 0); $final = $by['final inspection'] ?? $stage;
    if (!$stage) return;
    db()->prepare("UPDATE calls SET activity_id=CASE WHEN vendor_id=? THEN ? ELSE ? END WHERE call_code LIKE 'DEMO-C-%' AND COALESCE(activity_id,0)=0")
        ->execute([(int) $finalVendor, $final, $stage]);
    db()->prepare("UPDATE jobs SET activity_id=(SELECT c.activity_id FROM calls c WHERE c.id=jobs.call_id) WHERE job_code LIKE 'DEMO-J-%' AND COALESCE(activity_id,0)=0")->execute();
    db()->exec("UPDATE calls SET engagement_type=CASE WHEN COALESCE(inspection_dates,'') LIKE '%,%' THEN 'MULTIPLE' ELSE 'SINGLE' END
                WHERE call_code LIKE 'DEMO-C-%' AND COALESCE(engagement_type,'')=''");
}

/** The demo's measuring instruments (made-up, ISO/IEC 17020 §6.2): one in date, one expiring
 *  in 12 days, one that ran out 9 days ago (a report naming it cannot be issued), one in Mumbai.
 *  Returns ['ut' => thickness gauge id, …]. Calibration dates follow today, so they stay true. */
function demo_equipment() {
    if (!function_exists('equipment_migrate')) return [];
    try { equipment_migrate(); } catch (Throwable $e) { return []; }
    $ahm = demo_office_ahm(); $mum = demo_office_mum();
    $lab = 'Example Calibration Laboratory (NABL accredited — example)';
    $list = [
        'pg'  => ['DEMO-EQ-01', 'Pressure gauge 0–250 bar', 'Pressure gauge', 'PG-25081', '0–250 bar', '±0.5% FS', $ahm, 'ravi',   200],
        'ut'  => ['DEMO-EQ-02', 'Ultrasonic thickness gauge', 'Thickness gauge', 'UTG-7731', '1–300 mm', '±0.05 mm', $ahm, 'vikram', -9],
        'dft' => ['DEMO-EQ-03', 'Coating thickness (DFT) gauge', 'Coating gauge', 'DFT-4410', '0–1500 µm', '±2%', $ahm, 'amit', 12],
        'tp'  => ['DEMO-EQ-04', 'Measuring tape 5 m', 'Measuring tape', 'MT-0592', '0–5 m', 'Class II', $mum, 'imran', 300],
    ];
    $ids = [];
    foreach ($list as $k => [$codeNo, $name, $kind, $serial, $range, $acc, $off, $holder, $daysLeft]) {
        $id = (int) (ops_val("SELECT id FROM equipment WHERE code=?", [$codeNo]) ?: 0);
        if (!$id) $id = (int) tp_insert('equipment', ['code' => $codeNo, 'name' => $name, 'kind' => $kind, 'make' => 'Example make', 'model' => '',
            'serial_no' => $serial, 'range_spec' => $range, 'accuracy' => $acc, 'office_id' => $off ?: null,
            'inspector_id' => demo_ins($holder) ?: null, 'status' => 'ACTIVE', 'cal_interval_months' => 12, 'owned_by' => 'OWN',
            'notes' => 'Demo — example instrument.', 'created_by' => 'Vikram Rao', 'created_at' => date('c')]);
        if (!$id) continue;
        $ids[$k] = $id;
        if ((int) ops_val("SELECT COUNT(*) FROM equipment_calibrations WHERE equipment_id=?", [$id])) continue;
        $to = tp_d($daysLeft); $from = date('Y-m-d', strtotime($to . ' -1 year +1 day'));
        //  The previous year's certificate too — kept, never overwritten.
        foreach ([[date('Y-m-d', strtotime($from . ' -1 year')), date('Y-m-d', strtotime($from . ' -1 day')), 'A'], [$from, $to, 'B']] as [$cd, $vt, $sfx])
            tp_insert('equipment_calibrations', ['equipment_id' => $id, 'cert_no' => 'CAL-' . substr($codeNo, -2) . '-' . date('y', strtotime($cd)) . $sfx,
                'cal_date' => $cd, 'valid_to' => $vt, 'cal_body' => $lab, 'traceable_to' => 'National standards (example)',
                'result' => 'PASS', 'remarks' => 'Example certificate.', 'uploaded_by' => 'Vikram Rao', 'uploaded_at' => $cd . 'T12:00:00']);
    }
    return $ids;
}

/** The everyday-problem spotlights (owner, 8 Dec 2026), as records the app's own screens show:
 *  certificates (one lapsed, one expiring), turnaround targets, impartiality, an internal audit,
 *  client feedback, a report that cannot be issued (expired gauge), a monthly repeat order and
 *  a client on hold for an overdue invoice. Every value is an example. */
function demo_spotlights(array $x, array &$warn) {
    $out = [];
    $ahm = $x['ahm']; $mum = $x['mum']; $hs = $x['hs']; $note = $x['note'];
    $insName = fn($id) => (string) (ops_val("SELECT name FROM inspectors WHERE id=?", [(int) $id]) ?: '');

    // ---- Certificates (§6.1): one lapsed (Amit cannot be allocated), one expiring soon ---------
    $certs = [
        [$x['ravi'],   'NDT Level II — Ultrasonic testing (example)', 'UT2-7781', -400, 500],
        [$x['ravi'],   'Confined space entry — training (example)',   'CSE-2203', -345, 20],
        [$x['vikram'], 'Welding inspector — CSWIP 3.1 (example)',     'CSW-55190', -900, 400],
        [$x['amit'],   'NDT Level II — Ultrasonic testing (example)', 'UT2-6604', -1120, -25],
        [$x['imran'],  'NDT Level II — Magnetic particle (example)',  'MT2-3318', -300, 300],
    ];
    foreach ($certs as [$ins, $name, $no, $fromD, $toD]) {
        if (!$ins || ops_val("SELECT id FROM inspector_certs WHERE inspector_id=? AND number=?", [$ins, $no])) continue;
        tp_insert('inspector_certs', ['inspector_id' => $ins, 'name' => $name, 'number' => $no, 'issued_date' => tp_d($fromD),
            'valid_from' => tp_d($fromD), 'valid_to' => tp_d($toD), 'status' => $toD < 0 ? 'EXPIRED' : 'VALID', 'is_mandatory' => 1,
            'updated_by' => 'Sanjay Iyer', 'created_at' => date('c')]);
    }
    $out['certificate_lapsed'] = $insName($x['amit']);

    // ---- Turnaround targets (days) — EXAMPLES the owner of an agency would set ----------------
    if (function_exists('tosrm_migrate_d')) try { tosrm_migrate_d(); } catch (Throwable $e) {}
    //  CLOSURE 10 (was 5): a 2–4 day visit plus its report cannot close within 5 days of the call,
    //  so every example call looked late (V61 item 6a).
    foreach (['RESPONSE' => 1, 'SCHEDULING' => 2, 'REPORT' => 2, 'CLOSURE' => 10] as $stage => $days) {
        $st = defined('TOSRM_SLA_STAGES') && isset(TOSRM_SLA_STAGES[$stage]) ? $stage : '';
        if ($st !== '' && !ops_val("SELECT id FROM sla_targets WHERE client_id=0 AND stage=?", [$st]))
            tp_insert('sla_targets', ['client_id' => 0, 'stage' => $st, 'target_days' => $days, 'note' => 'Example target',
                'updated_by' => 'Sanjay Iyer', 'updated_at' => date('c', strtotime($hs))]);
    }

    // ---- Impartiality (§4.1): every engineer's yearly declaration, one threat decided ---------
    if (function_exists('impartiality_migrate')) try { impartiality_migrate(); } catch (Throwable $e) {}
    foreach (array_column(DEMO_PEOPLE, 0) as $login) {
        //  V69 (owner, 10 Dec 2026): Ravi is left due, so the demo shows the Home reminder and
        //  "My impartiality declaration" from the engineer's side.
        if ($login === 'ravi') continue;
        $pid = demo_ins($login);
        if ($pid && !ops_val("SELECT id FROM impartiality_declarations WHERE person_id=?", [$pid]))
            tp_insert('impartiality_declarations', ['person_kind' => 'INSPECTOR', 'person_id' => $pid, 'declared_on' => date('Y-m-d', strtotime($hs . ' -10 days')),
                'valid_to' => date('Y-m-d', strtotime($hs . ' +1 year -11 days')), 'has_conflicts' => $login === 'imran' ? 1 : 0,
                'statement' => $login === 'imran' ? 'My cousin is a director of a forging company in Thane (example). It is not one of our vendors today.'
                                                 : 'I have no interest in any client or manufacturer we inspect for or at (example).',
                'signed_name' => $insName($pid), 'created_at' => date('c', strtotime($hs . ' -10 days'))]);
    }
    if ($x['imran'] && !ops_val("SELECT id FROM impartiality_threats WHERE person_id=? AND person_kind='INSPECTOR'", [$x['imran']]))
        tp_insert('impartiality_threats', ['threat_kind' => 'FAMILIARITY', 'person_kind' => 'INSPECTOR', 'person_id' => $x['imran'], 'office_id' => $mum ?: null,
            'description' => 'Imran Qureshi\'s cousin is a director of a forging company in Thane (example).', 'raised_by' => 'Rohit Kulkarni',
            'raised_on' => date('Y-m-d', strtotime($hs . ' -9 days')), 'status' => 'MITIGATED',
            'safeguards' => 'Imran does not inspect at that company; any order there goes to another engineer (example).',
            'decided_by' => 'Anand Mehta', 'decided_on' => date('Y-m-d', strtotime($hs . ' -8 days'))]);

    // ---- An internal audit, carried out and closed, with what it found (§8.8) ---------------
    if (function_exists('audits_migrate')) try { audits_migrate(); } catch (Throwable $e) {}
    $ia = (int) (ops_val("SELECT id FROM internal_audits WHERE ref='DEMO-IA-001'") ?: 0);
    if (!$ia) {
        $on = tp_c_workdays_from(date('Y-m-d', strtotime($hs . ' +4 months')), 1, $ahm)[0] ?? date('Y-m-d', strtotime($hs . ' +4 months'));
        if ($on < tp_d(-20)) {
            $ia = (int) tp_insert('internal_audits', ['ref' => 'DEMO-IA-001', 'planned_on' => $on, 'carried_out_on' => $on, 'clauses' => '6.1,6.2,7.3,7.4',
                'scope' => 'Ahmedabad office — competence, instruments, inspection records and reports (example)', 'office_id' => $ahm ?: null,
                'area_owner' => 'Sanjay Iyer', 'auditor' => 'Kavita Joshi', 'method' => 'Sampled 10 closed jobs and their reports (example).',
                'summary' => 'Records complete; one report did not name the instrument used — corrected (example).', 'status' => 'CLOSED',
                'reported_on' => date('Y-m-d', strtotime($on . ' +2 days')), 'closed_on' => date('Y-m-d', strtotime($on . ' +12 days')),
                'closed_by' => 'Anand Mehta', 'created_by' => 'Anand Mehta', 'created_at' => $on . 'T10:00:00']);
            if ($ia) {
                tp_insert('audit_findings', ['audit_id' => $ia, 'clause' => '7.4', 'kind' => 'OBSERVATION',
                    'detail' => 'One report did not name the instrument used for the thickness readings — added the same day (example).',
                    'evidence' => 'Sampled report from the second month (example).', 'raised_by' => 'Kavita Joshi', 'raised_on' => date('Y-m-d', strtotime($on . ' +2 days'))]);
                tp_insert('audit_findings', ['audit_id' => $ia, 'clause' => '6.2', 'kind' => 'CONFORMS',
                    'detail' => 'Every instrument sampled was within calibration on the day used (example).', 'evidence' => 'Equipment register.',
                    'raised_by' => 'Kavita Joshi', 'raised_on' => date('Y-m-d', strtotime($on . ' +2 days'))]);
            }
        }
    }

    //  The second audit of the year covers the rest of the standard, so nothing reads "never looked at".
    if (!ops_val("SELECT id FROM internal_audits WHERE ref='DEMO-IA-002'")) {
        $on2 = tp_c_workdays_from(date('Y-m-d', strtotime($hs . ' +6 months')), 1, $ahm)[0] ?? date('Y-m-d', strtotime($hs . ' +6 months'));
        if ($on2 < tp_d(-20)) {
            $rest = array_values(array_diff(array_keys(defined('AUDIT_CLAUSES') ? AUDIT_CLAUSES : []), ['6.1', '6.2', '7.3', '7.4']));
            $ia2 = (int) tp_insert('internal_audits', ['ref' => 'DEMO-IA-002', 'planned_on' => $on2, 'carried_out_on' => $on2, 'clauses' => implode(',', $rest),
                'scope' => 'Both offices — impartiality, confidentiality, organisation, methods, complaints and the management system (example)',
                'office_id' => null, 'area_owner' => 'Anand Mehta', 'auditor' => 'External auditor (example)',
                'method' => 'Interviews and record sampling in Ahmedabad and Mumbai (example).',
                'summary' => 'No nonconformity found (example).', 'status' => 'CLOSED',
                'reported_on' => date('Y-m-d', strtotime($on2 . ' +3 days')), 'closed_on' => date('Y-m-d', strtotime($on2 . ' +3 days')),
                'closed_by' => 'Anand Mehta', 'created_by' => 'Anand Mehta', 'created_at' => $on2 . 'T10:00:00']);
            if ($ia2) tp_insert('audit_findings', ['audit_id' => $ia2, 'clause' => '4.1', 'kind' => 'CONFORMS',
                'detail' => 'Yearly impartiality declarations checked (one engineer still to make theirs); the one declared threat decided (example).',
                'evidence' => 'Impartiality register.', 'raised_by' => 'External auditor (example)', 'raised_on' => date('Y-m-d', strtotime($on2 . ' +3 days'))]);
        }
    }

    // ---- What the clients said (ISO 9001 §9.1.2) — scores out of the site's own scale -------
    if (function_exists('sat_migrate')) try { sat_migrate(); } catch (Throwable $e) {}
    $scale = function_exists('sat_scale') ? sat_scale() : 5;
    $fb = [
        ['DEMO-FB-001', $x['C'],  'Priya Menon',  'QA Manager', $scale,     'Y', 'Reports arrive the next day and the QR check saves us calls (example).', 0, ''],
        ['DEMO-FB-002', $x['CM'], 'Sameer Joshi', 'QA Head',    max(1, $scale - 2), 'Y', 'Good engineers; one report came late (example).', 1, 'Rohit to call the client about the late report (example).'],
    ];
    foreach ($fb as $i => [$codeNo, $pid, $who, $role, $score, $rec, $cmt, $fu, $fuNote])
        if ($pid && !ops_val("SELECT id FROM satisfaction_surveys WHERE survey_code=?", [$codeNo]))
            tp_insert('satisfaction_surveys', ['survey_code' => $codeNo, 'client_id' => $pid, 'about' => 'Inspections this year (example)',
                'office_id' => $pid === $x['CM'] ? $mum : $ahm, 'sbu' => 'IND', 'status' => 'RECEIVED',
                'requested_on' => tp_d(-40 + $i * 5), 'requested_by' => 'Pooja Nair', 'respondent' => $who, 'respondent_role' => $role,
                'received_on' => tp_d(-35 + $i * 5), 'score' => $score, 'recommend' => $rec, 'comments' => $cmt,
                'followup_needed' => $fu, 'followup_note' => $fuNote, 'followup_done' => 0,
                'created_by' => 'Pooja Nair', 'created_at' => date('c', strtotime('-40 days')), 'updated_at' => date('c', strtotime('-35 days'))]);
    if ($x['C2'] && !ops_val("SELECT id FROM satisfaction_surveys WHERE survey_code='DEMO-FB-003'"))
        tp_insert('satisfaction_surveys', ['survey_code' => 'DEMO-FB-003', 'client_id' => $x['C2'], 'about' => 'Inspections this year (example)',
            'office_id' => $ahm, 'sbu' => 'IND', 'status' => 'REQUESTED', 'requested_on' => tp_d(-6), 'requested_by' => 'Pooja Nair',
            'created_by' => 'Pooja Nair', 'created_at' => date('c', strtotime('-6 days')), 'updated_at' => date('c', strtotime('-6 days'))]);

    // ---- A report that cannot be issued: Vikram's thickness survey used the gauge that ran out --
    $yday = tp_c_workdays_from(tp_d(-3), 3, $ahm);
    $yday = array_values(array_filter($yday, fn($d) => $d < tp_d(0)));
    $day = end($yday) ?: tp_d(-1);
    if ($x['vikram'] && !ops_val("SELECT id FROM calls WHERE call_code='DEMO-C-105'")) {
        $c105 = tp_call('DEMO-C-105', ['client_id' => $x['C'], 'office_id' => $ahm, 'contract_number' => 'DEMO-CT-001', 'created_by' => DEMO_BY, 'notes' => $note,
            'vendor_id' => $x['V2'], 'site_address_id' => ($x['site'])($x['V2']), 'billing_address_id' => ($x['bill'])($x['C']), 'date' => $day,
            'call_received_date' => date('Y-m-d', strtotime($day . ' -3 days')), 'supply_po_ref' => 'SEPL-PO-2318', 'client_call_ref' => 'SEPL/IC/0431',
            'offered_scope' => 'Shell thickness survey, storage vessel 12 m³ (example)', 'billable_basis' => 'MANDAY', 'billable_rate' => 12000,
            'billable_qty' => 1, 'billable_value' => 12000]
            + (($q = (int) (ops_val("SELECT id FROM quotations WHERE quote_no='DEMO-Q-001'") ?: 0)) ? ['quotation_id' => $q] : []));
        $j105 = tp_job('DEMO-J-105', $c105, ['inspector_id' => $x['vikram'], 'date' => $day, 'invoice_value' => 12000, 'created_by' => DEMO_BY]);
        $rep = $j105 ? tp_c_report('DEMO-IR-0105', $j105, 'IR', ['status' => 'APPROVED', 'result' => 'ACCEPTED', 'inspection_date' => $day]) : 0;
        if ($rep) {
            db()->prepare("UPDATE report_docs SET title=?, remarks=?, approved_by='Anand Mehta', approved_at=?, submitted_at=? WHERE id=?")
                ->execute(['Thickness survey — DEMO-IR-0105', 'Shell readings within the minimum required (example).', date('c', strtotime('-3 hours')), $day . 'T18:00:00', $rep]);
            if (!empty($x['eq']['ut']) && function_exists('report_equipment_add')) report_equipment_add($rep, $x['eq']['ut'], $day);
            demo_approved_step($rep, 'anand', 'Anand Mehta', date('c', strtotime('-3 hours')));
            if (function_exists('tp_c_close_day')) try { tp_c_close_day($j105, $day, $rep); } catch (Throwable $e) {}
        }
        $out['cannot_issue'] = 'DEMO-IR-0105';
    }

    // ---- Owner, 10 Dec 2026 (V68-B) — a report READY to issue and send: Ravi's hydro test witness,
    //  approved, instrument in calibration, two example documents attached — so "📤 Issue & send to
    //  client" can be shown (DEMO-IR-0105 above is the one that is deliberately stopped).
    $day6 = $yday[0] ?? tp_d(-2);
    if ($x['ravi'] && !ops_val("SELECT id FROM calls WHERE call_code='DEMO-C-106'")) {
        $c106 = tp_call('DEMO-C-106', ['client_id' => $x['C'], 'office_id' => $ahm, 'contract_number' => 'DEMO-CT-001', 'created_by' => DEMO_BY, 'notes' => $note,
            'vendor_id' => $x['V'], 'site_address_id' => ($x['site'])($x['V']), 'billing_address_id' => ($x['bill'])($x['C']), 'date' => $day6,
            'call_received_date' => date('Y-m-d', strtotime($day6 . ' -3 days')), 'supply_po_ref' => 'SEPL-PO-2322', 'client_call_ref' => 'SEPL/IC/0436',
            'offered_scope' => 'Hydrostatic test witness, seamless tubes Lot 1 (example)', 'billable_basis' => 'MANDAY', 'billable_rate' => 12000,
            'billable_qty' => 1, 'billable_value' => 12000]
            + (($q = (int) (ops_val("SELECT id FROM quotations WHERE quote_no='DEMO-Q-001'") ?: 0)) ? ['quotation_id' => $q] : []));
        $j106 = tp_job('DEMO-J-106', $c106, ['inspector_id' => $x['ravi'], 'date' => $day6, 'invoice_value' => 12000, 'created_by' => DEMO_BY]);
        $rep6 = $j106 ? tp_c_report('DEMO-IR-0106', $j106, 'IR', ['status' => 'APPROVED', 'result' => 'ACCEPTED', 'inspection_date' => $day6]) : 0;
        if ($rep6) {
            db()->prepare("UPDATE report_docs SET title=?, remarks=?, approved_by='Vikram Rao', approved_at=?, submitted_at=? WHERE id=?")
                ->execute(['Hydro test witness — DEMO-IR-0106', 'All 40 tubes held 120 bar for 10 seconds with no leak (example).', date('c', strtotime('-2 hours')), $day6 . 'T18:00:00', $rep6]);
            if (!empty($x['eq']['pg']) && function_exists('report_equipment_add')) report_equipment_add($rep6, $x['eq']['pg'], $day6);
            // V68-B — the approval step itself (status alone is not enough: "Issue & send" needs an
            // approved step and none waiting), and Ravi's example signature so the PDF is signed.
            demo_approved_step($rep6, 'vikram', 'Vikram Rao', date('c', strtotime('-2 hours')));
            demo_example_signature('ravi', 'Ravi Patel');
            foreach ([['Mill test certificate — heat 4471 (example).pdf', 'Mill test certificate - heat 4471 - EXAMPLE ONLY'],
                      ['Hydro test chart (example).pdf', 'Hydro test chart - 120 bar, 10 s hold - EXAMPLE ONLY']] as [$fn, $txt])
                if (!ops_val("SELECT id FROM report_files WHERE report_doc_id=? AND file_name=?", [$rep6, $fn]))
                    tp_track('report_files', tp_insert('report_files', ['report_doc_id' => $rep6, 'field_key' => 'attachments', 'kind' => 'file',
                        'file_name' => $fn, 'mime' => 'application/pdf', 'data' => 'data:application/pdf;base64,' . base64_encode(demo_tiny_pdf($txt)),
                        'note' => 'Example document', 'created_by' => 'Ravi Patel', 'created_at' => $day6 . 'T17:30:00']));
            if (function_exists('tp_c_close_day')) try { tp_c_close_day($j106, $day6, $rep6); } catch (Throwable $e) {}
        }
        $out['ready_to_send'] = 'DEMO-IR-0106';
    }

    // ---- A monthly repeat order: Sunrise's routine stage inspection raises itself ------------
    $c100 = (int) (ops_val("SELECT id FROM calls WHERE call_code='DEMO-C-100'") ?: 0);
    if ($c100 && function_exists('tosrm_recurring_from_call') && !ops_val("SELECT id FROM recurring_services WHERE source_call_id=?", [$c100])) {
        $first = tp_c_workdays_from(date('Y-m-01', strtotime('first day of next month')), 1, $ahm)[0] ?? date('Y-m-01', strtotime('first day of next month'));
        [$rid, $why] = tosrm_recurring_from_call($c100, ['frequency' => 'MONTHLY', 'interval_n' => 1, 'start_date' => $first,
            'title' => 'Monthly stage inspection — Sunrise EPC Projects (example)']);
        if ($rid) { tp_track('recurring_services', $rid); db()->prepare("UPDATE recurring_services SET created_by=? WHERE id=?")->execute([DEMO_BY, $rid]); }
        elseif ($why !== '') $warn[] = 'Monthly repeat: ' . $why;
    }

    // ---- A client on hold: Gulmohar's invoice is long overdue — nothing new until it is cleared
    if ($x['C2'] && function_exists('partner_hold_set'))
        partner_hold_set($x['C2'], 'HOLD', 'Invoice overdue for more than 90 days (example)');
    $out['on_hold'] = DEMO_CLIENT2;
    $out += demo_setup_complete($ahm, $warn);
    return $out;
}

/** Owner, 9 Dec 2026: a client watching the demo must not see "Finish setting up — currency not set —
 *  DO NOW" on Home. The demo completes the set-up steps for real, as a company would: the currency,
 *  a home branch for every login, and one EXAMPLE hire-approval rule (the Branch Manager approves job
 *  offers). E-mail is the one step the demo never turns on — no e-mail leaves the demo — so that step
 *  says so instead (setup_journey()). Demo site only: demo_story runs nowhere else. */
function demo_setup_complete($ahm, array &$warn) {
    if (trim((string) setting_get('currency_symbol', '')) === '') setting_set('currency_symbol', '₹');
    //  V76 — new reports on the demo are numbered DEMO/AHM/2026/…, not with the built-in "MGH"
    //  company code (the demo is shown to other companies). Only an unset or built-in code is
    //  replaced; a code the owner typed under Report numbering stays.
    if (in_array(strtoupper(trim((string) setting_get('idems_company_code', ''))), ['', 'MGH'], true)) setting_set('idems_company_code', 'DEMO');
    // V76 — the made-up company has adopted the complaints description as its own, so the
    // "still the wording this app shipped with" warning does not sit on the demo's complaints page.
    if (function_exists('cmp_policy_is_default') && cmp_policy_is_default() && defined('CMP_POLICY_DEFAULT')) {
        setting_set('complaints_policy', str_replace('{company}', (string) setting_get('app_name', 'Demo Inspection Services'), CMP_POLICY_DEFAULT));
    }
    if ($ahm) db()->prepare("UPDATE users SET home_office_id=? WHERE is_active=1 AND COALESCE(home_office_id,0)=0")->execute([(int) $ahm]);
    if (function_exists('appr_rule_save') && function_exists('appr_level_save') && function_exists('appr_config_can') && appr_config_can()
        && !(int) ops_val("SELECT COUNT(*) FROM recruit_approval_rules")) {
        $rid = appr_rule_save(0, ['entity' => 'OFFER', 'name' => 'Job offers — the Branch Manager approves (example)']);
        if ($rid) appr_level_save(['rule_id' => $rid, 'seq' => 1, 'label' => 'Branch Manager', 'approver_role' => 'BRANCH_MANAGER', 'sla_days' => 2, 'reminder_days' => 1]);
        else $warn[] = 'Example hire-approval rule not made.';
    }
    return ['setup' => 'complete'];
}


/** V76 (demo check, 12 Dec 2026) — the demo's made-up history carries its real dates everywhere.
 *  The story is built in one go "today", so the customer timeline ("What has happened") said
 *  every invoice, payment, report and deal happened today, and every history work order read as
 *  raised today. Each is moved to the date of its own record: the invoice date, the payment date,
 *  the report's issue date, the deal's last move, the work order's received date. Only rows dated
 *  today whose record is older are moved. Demo site only (called from Prepare / Reset demo). */
function demo_true_dates() {
    $today = date('Y-m-d');
    $map = [
        'INVOICE'     => "(SELECT COALESCE(NULLIF(i.invoice_date,''), substr(i.issued_at,1,10)) FROM invoices i WHERE i.id=activities.entity_id)",
        'RECEIPT'     => "(SELECT r.receipt_date FROM receipts r WHERE r.id=activities.entity_id)",
        'REPORT'      => "(SELECT COALESCE(NULLIF(d.issue_date,''), substr(d.approved_at,1,10), NULLIF(d.inspection_date,'')) FROM report_docs d WHERE d.id=activities.entity_id)",
        'OPPORTUNITY' => "(SELECT substr(COALESCE(NULLIF(o.won_at,''), NULLIF(o.stage_since,''), o.created_at),1,10) FROM opportunities o WHERE o.id=activities.entity_id)",
    ];
    $n = 0;
    foreach ($map as $kind => $sub) {
        try {
            $st = db()->prepare("UPDATE activities SET occurred_at = $sub || 'T11:00:00', created_at = $sub || 'T11:00:00'
                                 WHERE entity_kind=? AND substr(occurred_at,1,10)=? AND COALESCE($sub,'') <> '' AND $sub < ?");
            $st->execute([$kind, $today, $today]); $n += $st->rowCount();
        } catch (Throwable $e) {}
    }
    try {
        $st = db()->prepare("UPDATE calls SET created_at = call_received_date || 'T09:30:00'
                             WHERE call_code LIKE 'DEMO-C-%' AND COALESCE(call_received_date,'') <> '' AND call_received_date < substr(created_at,1,10)");
        $st->execute(); $n += $st->rowCount();
    } catch (Throwable $e) {}
    // Reports issued on an earlier day were stamped "submitted / approved / issued" at the moment the
    // demo was prepared, so the portal said "today" while the PDF said the issue date. The times follow
    // the report's own dates now (not part of the content seal, which covers content and dates only).
    try {
        $tz = date('P');
        $st = db()->prepare("UPDATE report_docs SET
                created_at   = COALESCE(NULLIF(inspection_date,''), issue_date) || 'T10:00:00$tz',
                submitted_at = CASE WHEN COALESCE(submitted_at,'') <> '' THEN issue_date || 'T15:00:00$tz' ELSE submitted_at END,
                approved_at  = CASE WHEN COALESCE(approved_at,'')  <> '' THEN issue_date || 'T17:30:00$tz' ELSE approved_at END,
                finalized_at = CASE WHEN COALESCE(finalized_at,'') <> '' THEN issue_date || 'T17:30:00$tz' ELSE finalized_at END
              WHERE COALESCE(issue_date,'') <> '' AND issue_date < ? AND substr(created_at,1,10) = ?");
        $st->execute([$today, $today]); $n += $st->rowCount();
    } catch (Throwable $e) {}
    return $n;
}

/** The story's own words in place of the test pack's ("test pack" → the demo people). */
function demo_tidy(array $made) {
    foreach ($made as $table => $ids) {
        $ids = array_values(array_filter(array_map('intval', (array) $ids)));
        if (!$ids) continue;
        $cols = function_exists('table_columns') ? table_columns($table) : [];
        $in = implode(',', $ids);
        foreach (['created_by', 'finalized_by', 'approved_by', 'submitted_by', 'by_user', 'requested_by'] as $c)
            if (isset($cols[$c])) try { db()->exec("UPDATE $table SET $c=" . db()->quote(DEMO_BY) . " WHERE $c=" . db()->quote(TP_BY) . " AND id IN ($in)"); } catch (Throwable $e) {}
        foreach (['notes', 'remarks', 'note', 'title', 'description'] as $c)
            if (isset($cols[$c])) try { db()->exec("UPDATE $table SET $c=REPLACE(REPLACE($c,'Test pack (TP) — ',''),'Test pack (TP)','Demo') WHERE id IN ($in)"); } catch (Throwable $e) {}
    }
}

/** Owner, 10 Dec 2026 (V68-C) — the demo's jobs carry their work order's contract number into the
 *  register, through the app's own contract_ref_ensure() — the same step allocation runs — so
 *  Money → PO / contract no. register shows DEMO-CT-001/002/003 with their figures instead of 0.
 *  Only the demo's own jobs (DEMO-CT-… numbers) that have no register link yet are touched. */
function demo_link_contract_numbers() {
    if (!function_exists('contract_ref_ensure')) return 0;
    $n = 0;
    foreach (ops_all("SELECT j.id, c.client_id, c.contract_number, c.quotation_id FROM jobs j JOIN calls c ON c.id=j.call_id
                      WHERE c.contract_number LIKE 'DEMO-CT-%' AND (j.boss_id IS NULL OR j.boss_id=0)") ?: [] as $r) {
        $ref = contract_ref_ensure((int) $r['client_id'], (string) $r['contract_number'], (int) ($r['quotation_id'] ?? 0));
        if (!$ref) continue;
        db()->prepare("UPDATE jobs SET boss_id=?, contract_number=? WHERE id=?")->execute([$ref, (string) $r['contract_number'], (int) $r['id']]);
        $n++;
    }
    foreach (ops_all("SELECT id FROM boss_numbers WHERE boss_number LIKE 'DEMO-CT-%'") ?: [] as $b) tp_track('boss_numbers', (int) $b['id']);
    return $n;
}

/** A one-page PDF carrying one line of text — the example "documents" on the demo report. */
// V68-B — one APPROVED approval step on a seeded report, the way a real approval is stored
// (report_approvals), so the report page and "Issue & send" treat it as approved.
function demo_approved_step($repId, $username, $byName, $at) {
    if (!$repId || ops_val("SELECT id FROM report_approvals WHERE report_doc_id=?", [(int) $repId])) return;
    $uid = (int) (ops_val("SELECT id FROM users WHERE username=?", [$username]) ?: 0);
    if (!$uid) return;
    tp_track('report_approvals', tp_insert('report_approvals', ['report_doc_id' => (int) $repId, 'level' => 1, 'approver_kind' => 'USER',
        'approver_role' => '', 'approver_user_id' => $uid, 'resolved_user_id' => $uid, 'status' => 'APPROVED', 'acted_by' => $byName,
        'acted_at' => $at, 'remarks' => 'Approved for issue (example).', 'sla_due' => $at, 'created_at' => $at]));
}
// V68-B — an example signature (a drawn line with the words "example signature") for a demo
// person who has none, saved where "My signature" saves it (user + linked inspector).
function demo_example_signature($username, $name) {
    $u = ops_one("SELECT id, inspector_id, signature FROM users WHERE username=?", [$username]);
    if (!$u || trim((string) ($u['signature'] ?? '')) !== '' || !function_exists('imagecreatetruecolor')) return;
    $im = imagecreatetruecolor(360, 110); imagesavealpha($im, true);
    imagefill($im, 0, 0, imagecolorallocatealpha($im, 255, 255, 255, 127));
    $ink = imagecolorallocate($im, 20, 40, 110); imagesetthickness($im, 3);
    $px = 20; $py = 70;
    for ($i = 1; $i <= 40; $i++) { $nx = 20 + $i * 8; $ny = (int) (60 + 22 * sin($i / 2.2) - ($i % 7 === 0 ? 18 : 0));
        imageline($im, $px, $py, $nx, $ny, $ink); $px = $nx; $py = $ny; }
    imagestring($im, 3, 22, 92, $name . ' - example signature', $ink);
    ob_start(); imagepng($im); $png = ob_get_clean(); imagedestroy($im);
    $sig = 'data:image/png;base64,' . base64_encode($png);
    db()->prepare("UPDATE users SET signature=? WHERE id=?")->execute([$sig, (int) $u['id']]);
    if (!empty($u['inspector_id'])) db()->prepare("UPDATE inspectors SET signature=? WHERE id=?")->execute([$sig, (int) $u['inspector_id']]);
}
function demo_tiny_pdf($text) {
    $t = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], (string) $text);
    $stream = "BT /F1 14 Tf 60 760 Td ($t) Tj ET";
    $objs = ['<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 5 0 R >> >> /Contents 4 0 R >>',
        "<< /Length " . strlen($stream) . " >>\nstream\n$stream\nendstream", '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>'];
    $pdf = "%PDF-1.4\n"; $off = [];
    foreach ($objs as $i => $o) { $off[] = strlen($pdf); $pdf .= ($i + 1) . " 0 obj\n$o\nendobj\n"; }
    $x = strlen($pdf); $pdf .= "xref\n0 " . (count($objs) + 1) . "\n0000000000 65535 f \n";
    foreach ($off as $o) $pdf .= sprintf("%010d 00000 n \n", $o);
    return $pdf . "trailer\n<< /Size " . (count($objs) + 1) . " /Root 1 0 R >>\nstartxref\n$x\n%%EOF";
}

function demo_audit($what) {
    if (function_exists('act_log')) try { act_log('SYSTEM', 0, 'SYSTEM', $what . ' by ' . user_name(current_user())); } catch (Throwable $e) {}
}

/** Prepare demo — once. Returns ['err' => …] or ['ok' => true, 'people' => …, 'story' => …]. */
function demo_site_prepare($pw, $pw2) {
    if (($why = demo_site_refusal()) !== '') return ['err' => $why];
    if (demo_site_prepared()) return ['err' => 'The demo is already prepared. Use "Reset demo" to put it back to the start.'];
    $file = demo_start_file();
    if ($file === '') return ['err' => 'No place to keep the demo start point was found on the server (the backups folder is not writable). Nothing was made.'];
    $people = tp_people_make(DEMO_PEOPLE, $pw, $pw2, DEMO_MAIL, 'demo site set-up');
    if (!empty($people['err'])) return ['err' => $people['err']];
    foreach (DEMO_TEAM_ROLES as $login => $role)
        db()->prepare("UPDATE inspectors SET team_role=? WHERE id=(SELECT inspector_id FROM users WHERE LOWER(username)=?)")->execute([$role, $login]);
    [, $made] = demo_with_own_ledger(fn() => demo_masters($pw));
    demo_tidy($made);
    setting_set(DEMO_PREP_AT, date('c'));
    if (($e = demo_save_start($file)) !== '') return ['err' => $e . ' The people are made; press Prepare demo again.'];
    [$story, $made] = demo_with_own_ledger('demo_story');
    demo_tidy($made);
    demo_true_dates();
    demo_audit('Demo site prepared');
    return ['ok' => true, 'people' => $people, 'story' => $story];
}

/** Save the demo's start point (everything before today's story). '' when saved. */
function demo_save_start($file) {
    $snap = backup_payload('demo_start');
    if (isset($snap['error'])) return (string) $snap['error'];
    $json = json_encode($snap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false || @file_put_contents($file, function_exists('gzencode') ? gzencode($json, 6) : $json) === false)
        return 'The demo start point could not be saved.';
    @chmod($file, 0640);
    return '';
}

/** A demo prepared by an older version has fewer people and names (2026.11.54 added the
 *  Mumbai branch: Rohit, Meera, Imran and three companies). Add what is missing — once —
 *  and save the start point again, so nobody has to prepare the demo afresh after an
 *  update. The new logins get the same password as the others (copied from Neha's). */
function demo_start_top_up($file) {
    $missing = array_values(array_filter(DEMO_PEOPLE, fn($p) => !ops_val("SELECT id FROM users WHERE LOWER(username)=?", [strtolower($p[0])])));
    $needNames = !ops_val("SELECT id FROM business_partners WHERE legal_name=?", [DEMO_CLIENT_MUM]);
    if (!$missing && !$needNames) return '';
    if ($missing) {
        $hash = (string) (ops_val("SELECT password_hash FROM users WHERE LOWER(username)='neha'") ?: '');
        if ($hash === '') return 'The demo\'s own logins were not found — press Prepare demo on a fresh database.';
        $tmp = 'Up#' . bin2hex(random_bytes(6)) . 'aZ9';             // replaced at once by the shared password
        $r = tp_people_make(DEMO_PEOPLE, $tmp, $tmp, DEMO_MAIL, 'demo site update');
        if (!empty($r['err'])) return (string) $r['err'];
        foreach ($missing as $p) {
            db()->prepare("UPDATE users SET password_hash=? WHERE LOWER(username)=?")->execute([$hash, strtolower($p[0])]);
            if (isset(DEMO_TEAM_ROLES[$p[0]]))
                db()->prepare("UPDATE inspectors SET team_role=? WHERE id=(SELECT inspector_id FROM users WHERE LOWER(username)=?)")->execute([DEMO_TEAM_ROLES[$p[0]], $p[0]]);
        }
    }
    [, $made] = demo_with_own_ledger('demo_masters_more');
    demo_tidy($made);
    return demo_save_start($file);
}

/** Reset demo — after each showing. */
function demo_site_reset() {
    if (($why = demo_site_refusal()) !== '') return ['err' => $why];
    $file = demo_start_file();
    if ($file === '' || !is_file($file)) return ['err' => 'The demo has not been prepared yet — press Prepare demo first.'];
    $raw = @file_get_contents($file);
    $dec = $raw !== false ? (function_exists('gzdecode') ? (@gzdecode($raw) ?: $raw) : $raw) : '';
    $start = $dec !== '' ? json_decode($dec, true) : null;
    if (!is_array($start)) return ['err' => 'The demo start point could not be read. Nothing was changed.'];
    // Kept across a reset: the Settings as they are now, and the resetter's own login.
    $settings = ops_all("SELECT * FROM settings") ?: [];
    $me = current_user();
    $meRow = !empty($me['id']) ? (ops_one("SELECT * FROM users WHERE id=?", [(int) $me['id']]) ?: null) : null;
    $r = backup_restore_payload($start, 'demo-start');
    if (!empty($r['error'])) return ['err' => $r['error']];
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->exec("DELETE FROM settings");
        foreach ($settings as $s) {
            $k = array_keys($s);
            $pdo->prepare("INSERT INTO settings (" . implode(',', $k) . ") VALUES (" . implode(',', array_fill(0, count($k), '?')) . ")")->execute(array_values($s));
        }
        if ($meRow) {
            $cols = array_diff(array_keys($meRow), ['id']);
            if (ops_val("SELECT id FROM users WHERE id=?", [(int) $meRow['id']]))
                $pdo->prepare("UPDATE users SET " . implode(',', array_map(fn($c) => "$c=?", $cols)) . " WHERE id=?")
                    ->execute(array_merge(array_map(fn($c) => $meRow[$c], $cols), [(int) $meRow['id']]));
        }
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); return ['err' => 'Reset stopped part-way: ' . $e->getMessage()]; }
    if (function_exists('db_epoch_bump')) try { db_epoch_bump(); } catch (Throwable $e) {}
    if (($e = demo_start_top_up($file)) !== '') return ['err' => 'The demo could not be brought up to date: ' . $e];
    [$story, $made] = demo_with_own_ledger('demo_story');
    if (!empty($story['error'])) return ['err' => $story['error']];
    demo_tidy($made);
    demo_true_dates();
    demo_audit('Demo site reset to the start');
    return ['ok' => true, 'story' => $story, 'restored' => (int) ($r['restored'] ?? 0)];
}
