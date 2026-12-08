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
];
//  "Can go to site?" for each demo person (TEAM_ROLES) — so the allocation list offers
//  the engineers first and never offers the Director, Finance or Sales.
const DEMO_TEAM_ROLES = ['anand' => 'NOSITE', 'kavita' => 'NOSITE', 'pooja' => 'NOSITE', 'sanjay' => 'COORD', 'neha' => 'COORD',
                         'vikram' => 'FIELD', 'ravi' => 'FIELD', 'amit' => 'FIELD'];
const DEMO_MAIL      = 'demo.example';           // a reserved, never-delivered address domain
const DEMO_BY        = 'Neha Shah';              // "made by" on the story's records (the coordinator)
const DEMO_CLIENT    = 'Sunrise EPC Projects Pvt Ltd';
const DEMO_VENDOR    = 'Shreeji Tubes Pvt Ltd';
const DEMO_VENDOR2   = 'Om Pressure Vessels LLP';
const DEMO_PORTAL    = ['email' => 'priya@sunrise-epc.example', 'name' => 'Priya Menon', 'mobile' => '9800000101'];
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
            'portal' => DEMO_PORTAL['email']];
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
    return ['client' => $client, 'vendor' => $v1, 'vendor2' => $v2];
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

    // 1. Sales: an accepted quotation and the open contract made from it.
    $q = tp_insert('quotations', ['quote_no' => 'DEMO-Q-001', 'rev' => 0, 'is_current' => 1, 'client_id' => $C, 'client_name' => DEMO_CLIENT,
        'contact_name' => DEMO_PORTAL['name'], 'contact_email' => DEMO_PORTAL['email'], 'sbu' => 'IND', 'office_id' => $ahm,
        'subject' => 'Third-party inspection of tubes and pressure vessels — annual rate contract (example)', 'currency' => 'INR',
        'validity_days' => 30, 'status' => 'ACCEPTED', 'sent_at' => date('c', strtotime('-25 days')), 'accepted_date' => tp_d(-20),
        'contract_number' => 'DEMO-CT-001', 'created_by' => 'Pooja Nair', 'created_at' => date('c', strtotime('-27 days')), 'updated_at' => date('c')]);
    $ct = tp_insert('partner_contracts', ['partner_id' => $C, 'contract_number' => 'DEMO-CT-001', 'title' => 'Annual inspection rate contract (example)',
        'quotation_id' => $q, 'start_date' => tp_d(-20), 'end_date' => tp_d(345), 'is_active' => 1, 'open_status' => 'OPEN', 'branch_id' => $ahm,
        'requested_by' => 'Pooja Nair', 'requested_at' => date('c', strtotime('-20 days')), 'sbu' => 'IND', 'notes' => $note]);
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
        foreach ([['NOBILL', 180, 'Auto to the works and back (example)'], ['BILL', 320, 'Lunch at site (example)']] as [$t, $amt, $txt]) {
            $code = $head($t);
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

    setting_set(DEMO_STORY_AT, date('c'));
    return $out;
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
    $snap = backup_payload('demo_start');
    if (isset($snap['error'])) return ['err' => $snap['error']];
    $json = json_encode($snap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false || @file_put_contents($file, function_exists('gzencode') ? gzencode($json, 6) : $json) === false)
        return ['err' => 'The demo start point could not be saved. The people are made; press Prepare demo again.'];
    @chmod($file, 0640);
    [$story, $made] = demo_with_own_ledger('demo_story');
    demo_tidy($made);
    demo_audit('Demo site prepared');
    return ['ok' => true, 'people' => $people, 'story' => $story];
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
    [$story, $made] = demo_with_own_ledger('demo_story');
    if (!empty($story['error'])) return ['err' => $story['error']];
    demo_tidy($made);
    demo_audit('Demo site reset to the start');
    return ['ok' => true, 'story' => $story, 'restored' => (int) ($r['restored'] ?? 0)];
}
