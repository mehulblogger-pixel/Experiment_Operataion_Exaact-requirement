<?php
// ============================================================================
//  DEMO SITE (owner, 8 Dec 2026) — a separate site for showing clients, a clean
//  story, a calm DEMO bar, Prepare demo / Reset demo (lib/demosite.php).
// ============================================================================
t_section('Demo site — prepare, reset, refused elsewhere, start point kept');
$root = dirname(__DIR__); $src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$pdo = db(); $prevSess = $_SESSION ?? [];
$as = function ($uid) { unset($_SESSION['cuid']); $_SESSION['uid'] = (int) $uid; current_user(true); ua(true); };
$tmp = sys_get_temp_dir() . '/exaact_demo_' . bin2hex(random_bytes(4));
$savedDir = (string) setting_get('backup_dir', '');
$pre = null; $tmpUsers = [];
portal_migrate(); if (function_exists('pitem_migrate')) pitem_migrate(); if (function_exists('preq_migrate')) preq_migrate(); if (function_exists('exp_migrate')) exp_migrate();
try {
    // ---- Not the demo site: refused ----
    putenv('OPS_DEMO_COPY=');
    $admin = (int) (ops_val("SELECT id FROM users WHERE is_superuser=1 OR role='MASTER_ADMIN' ORDER BY id LIMIT 1") ?: 0);
    $as($admin);
    t_ok(!app_is_demo_copy() && demo_site_refusal() !== '', 'outside the demo site, Prepare / Reset demo is refused (live site and test copy)');
    t_ok(!empty(demo_site_prepare('Demo-Show#2026x', 'Demo-Show#2026x')['err']) && !empty(demo_site_reset()['err']), '… by the engine itself, not only the screen');

    // ---- The demo site ----
    setting_set('backup_dir', $tmp);
    $pre = backup_payload('before_demo_test');                // put back at the end
    putenv('OPS_DEMO_COPY=1');
    t_ok(app_is_demo_copy() && app_is_test_copy(), 'the demo site is a test copy too — no e-mail can reach a real person');
    $coord = (int) $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
    $pdo->prepare("INSERT INTO users (username,first_name,last_name,email,role,is_active) VALUES (?,?,?,?,?,1)")->execute(['dm_co_' . getmypid(), 'C', 'T', 'dmco' . getmypid() . '@example.test', 'COORDINATOR']);
    $co = (int) $pdo->lastInsertId(); $tmpUsers[] = $co;
    $as($co);
    t_ok(demo_site_refusal() !== '', 'on the demo site only the Master Admin may prepare or reset it');
    $as($admin);
    t_ok(!empty(demo_site_prepare('Demo-Show#2026x', 'Different#2026x')['err']), 'two different passwords: nothing is made');
    t_ok(!empty(demo_site_reset()['err']), 'Reset before Prepare is refused');

    $r = demo_site_prepare('Demo-Show#2026x', 'Demo-Show#2026x');
    t_ok(!empty($r['ok']), 'Prepare demo works' . (!empty($r['err']) ? ': ' . $r['err'] : ''));
    $u = fn($n) => ops_one("SELECT * FROM users WHERE LOWER(username)=?", [$n]);
    $neha = $u('neha'); $ravi = $u('ravi'); $vik = $u('vikram');
    t_ok($neha && $neha['role'] === 'COORDINATOR' && $ravi && (int) $ravi['inspector_id'] > 0 && password_verify('Demo-Show#2026x', (string) $ravi['password_hash']),
         'the 8 example people are made with the chosen password (Neha the coordinator, Ravi the engineer …)');
    $tr = fn($n) => (string) ops_val("SELECT i.team_role FROM inspectors i JOIN users u ON u.inspector_id=i.id WHERE LOWER(u.username)=?", [$n]);
    t_ok($tr('ravi') === 'FIELD' && $tr('neha') === 'COORD' && $tr('kavita') === 'NOSITE' && $tr('anand') === 'NOSITE',
         '"Which team" is set: the engineers go to site, Finance and the Director never do');
    t_ok($ravi && $vik && (int) $ravi['reports_to_id'] === (int) $vik['id'], '… with their reporting lines (Ravi → Vikram), so vouchers and reports go to the right person');
    $cu = ops_one("SELECT * FROM client_users WHERE LOWER(email)='priya@sunrise-epc.example'");
    t_ok($cu && password_verify('Demo-Show#2026x', (string) $cu['password_hash']) && (int) $cu['must_change'] === 0 && setting_get('portal_enabled', '') === '1',
         'the client\'s portal login (Priya Menon, Sunrise EPC Projects) works with the same password');
    $call = fn($c) => ops_one("SELECT * FROM calls WHERE call_code=?", [$c]);
    $c100 = $call('DEMO-C-100'); $c101 = $call('DEMO-C-101'); $c102 = $call('DEMO-C-102'); $c103 = $call('DEMO-C-103');
    t_ok($c100 && $c101 && $c102 && $c103 && $c101['status'] === 'OPEN' && $c102['status'] === 'ALLOCATED', 'the story: a call to allocate, one engineer on site today, one done, one long-term posting');
    $j102 = ops_one("SELECT * FROM jobs WHERE job_code='DEMO-J-102'");
    t_ok($j102 && substr((string) $j102['scheduled_date'], 0, 10) === date('Y-m-d') && (int) $j102['inspector_id'] === (int) $ravi['inspector_id'], '… Ravi\'s job is dated TODAY');
    $j103 = ops_one("SELECT * FROM jobs WHERE job_code='DEMO-J-103'");
    t_ok($j103 && $j103['job_type'] === 'DEPUTATION' && function_exists('pdso_is_deputation') && pdso_is_deputation($j103, $c103), '… the site posting counts as a long-term deputation (Projects page, Site postings)');
    $rep = ops_one("SELECT * FROM report_docs WHERE irn='DEMO-IR-0001'");
    t_ok($rep && (int) $rep['finalized'] === 1 && strlen((string) $rep['verify_code']) === 19 && (int) $rep['client_id'] === (int) $c100['client_id'],
         'the issued report carries a verification code and belongs to the client (portal download, /verify)');
    $j100 = ops_one("SELECT * FROM jobs WHERE job_code='DEMO-J-100'");
    t_ok($j100 && (int) $j100['closed_flag'] === 1, '… its job is closed');
    //  V68-B / C (owner, 10 Dec 2026) — a report READY to issue & send, and every demo job tied to its contract number.
    $r106 = ops_one("SELECT * FROM report_docs WHERE irn='DEMO-IR-0106'");
    t_ok($r106 && $r106['status'] === 'APPROVED' && empty($r106['finalized'])
         && (int) ops_val("SELECT COUNT(*) FROM report_approvals WHERE report_doc_id=? AND status='APPROVED'", [(int) $r106['id']]) === 1
         && (int) ops_val("SELECT COUNT(*) FROM report_approvals WHERE report_doc_id=? AND status IN ('PENDING','SENTBACK')", [(int) $r106['id']]) === 0,
         'V68-B · DEMO-IR-0106 is approved with its approval step on record, so "📤 Issue & send" shows');
    t_eq($r106 ? (int) ops_val("SELECT COUNT(*) FROM report_files WHERE report_doc_id=? AND kind='file'", [(int) $r106['id']]) : 0, 2,
         'V68-B · … with two example documents to tick (mill test certificate, hydro test chart)');
    t_ok(strpos((string) inspector_signature((int) $ravi['inspector_id']), 'data:image/png;base64,') === 0, 'V68-B · Ravi has an example signature, so the issued PDF is signed');
    $r105 = ops_one("SELECT id FROM report_docs WHERE irn='DEMO-IR-0105'");
    t_ok($r105 && (int) ops_val("SELECT COUNT(*) FROM report_approvals WHERE report_doc_id=? AND status='APPROVED'", [(int) $r105['id']]) === 1,
         'V68-B · DEMO-IR-0105 has its approval too — what stops it is only the gauge out of calibration');
    t_eq((int) ops_val("SELECT COUNT(*) FROM jobs j JOIN calls c ON c.id=j.call_id WHERE c.contract_number LIKE 'DEMO-CT-%' AND COALESCE(j.boss_id,0)=0"), 0,
         'V68-C · every demo job is tied to its contract number (the register is not ₹0)');
    t_ok((int) ops_val("SELECT COUNT(*) FROM boss_numbers WHERE boss_number LIKE 'DEMO-CT-%'") >= 3, 'V68-C · … DEMO-CT-001/002/003 are in the contract number register');
    t_ok((int) ops_val("SELECT COUNT(*) FROM portal_requests WHERE status='NEW' AND partner_id=?", [(int) $c100['client_id']]) === 1, 'the client\'s portal request waits on the coordinator\'s Home');
    //  Ravi also has paid claims from past months (the history); this month's claim is the one waiting.
    $v = ops_one("SELECT * FROM vouchers WHERE inspector_id=? AND status='SUBMITTED' ORDER BY id DESC LIMIT 1", [(int) $ravi['inspector_id']]);
    t_ok($v && (int) ops_val("SELECT COUNT(*) FROM vouchers WHERE inspector_id=? AND status='SUBMITTED'", [(int) $ravi['inspector_id']]) === 1,
         'Ravi\'s voucher is submitted, waiting for Vikram');

    // ---- The fuller demo (owner, 8 Dec 2026): Mumbai, a call between offices, a changed engineer, history ----
    $rohit = $u('rohit'); $meera = $u('meera'); $imran = $u('imran');
    $mum = demo_office_mum();
    $home = fn($usr) => $usr ? (int) ops_val("SELECT home_office_id FROM inspectors WHERE id=?", [(int) $usr['inspector_id']]) : 0;
    t_ok($rohit && $rohit['role'] === 'BRANCH_MANAGER' && $mum > 0 && $home($rohit) === $mum, 'Rohit is the Branch Manager of the Mumbai office');
    t_ok($meera && $meera['role'] === 'COORDINATOR' && $home($meera) === $mum && $imran && $imran['role'] === 'INSPECTOR' && $home($imran) === $mum,
         '… with Meera (coordinator) and Imran (engineer) in Mumbai');
    $c201 = ops_one("SELECT * FROM calls WHERE call_code='DEMO-C-201'");
    t_ok($c201 && (int) $c201['ibo_office_id'] === $mum && (int) $c201['executing_office_id'] !== $mum && (int) $c201['executing_office_id'] > 0,
         'DEMO-C-201: Mumbai takes the order, Ahmedabad is asked to carry it out');
    t_ok($c201 && (string) $c201['credit_status'] === 'AGREED' && (float) $c201['expected_credit'] > 0, '… with the inter-office credit already agreed');
    $j104 = ops_one("SELECT * FROM jobs WHERE job_code='DEMO-J-104'");
    t_ok($j104 && (int) $j104['inspector_id'] === (int) $vik['inspector_id'], 'DEMO-J-104 now has Vikram — the engineer changed midway');
    t_ok($j104 && (int) ops_val("SELECT COUNT(*) FROM job_visits WHERE job_id=? AND inspector_id=?", [(int) $j104['id'], (int) $ravi['inspector_id']]) === 0,
         '… no visit day is left with Ravi, so no "on leave" clash shows');
    $dc = $j104 ? ops_one("SELECT * FROM dep_changes WHERE job_id=? AND kind='CHANGE_ENG'", [(int) $j104['id']]) : null;
    t_ok($dc && $dc['by_name'] === 'Neha Shah' && stripos((string) $dc['reason'], 'leave') !== false, '… recorded as changed by Neha, with the reason');
    t_ok($j104 && (int) ops_val("SELECT COUNT(*) FROM assignment_events WHERE job_id=? AND kind='REASSIGN' AND actor='Neha Shah'", [(int) $j104['id']]) === 1,
         '… and shown in the job\'s history');
    t_ok((int) ops_val("SELECT COUNT(*) FROM jobs WHERE job_code LIKE 'DEMO-J-2%' AND job_code NOT IN ('DEMO-J-201','DEMO-J-202') AND closed_flag=1") >= 20,
         'past months hold closed jobs, so the dashboards are full');
    t_ok((int) ops_val("SELECT COUNT(*) FROM jobs WHERE job_code LIKE 'DEMO-J-2%' AND executing_office_id=?", [$mum]) > 0, '… for Mumbai too');
    $inv = fn($st) => (int) ops_val("SELECT COUNT(*) FROM invoices WHERE status=?", [$st]);
    t_ok($inv('PAID') > 0 && $inv('PART_PAID') === 1 && $inv('ISSUED') > 0, 'invoices are issued, paid and one part-paid');
    t_ok((int) ops_val("SELECT COUNT(*) FROM invoices WHERE status='ISSUED' AND due_date < ?", [date('Y-m-d')]) >= 1, '… and at least one is overdue');
    t_ok((int) ops_val("SELECT COUNT(*) FROM ioc_entries") > 0, 'the work Ahmedabad did for Mumbai earns inter-office credit');
    t_eq((int) ops_val("SELECT COUNT(*) FROM quotations WHERE quote_no LIKE 'DEMO-Q-%' AND status='ACCEPTED'"), 5, 'five quotations won');
    t_eq((int) ops_val("SELECT COUNT(*) FROM quotations WHERE quote_no LIKE 'DEMO-Q-%' AND status='LOST'"), 2, 'two quotations lost, with a reason');
    t_ok((int) ops_val("SELECT COUNT(*) FROM complaints WHERE ref LIKE 'DEMO-CMP-%' AND status='OPEN'") === 1
         && (int) ops_val("SELECT COUNT(*) FROM complaints WHERE ref LIKE 'DEMO-CMP-%' AND status='CLOSED'") === 1, 'one complaint open, one closed');
    t_ok((int) ops_val("SELECT COUNT(*) FROM confidentiality_undertakings WHERE person_kind='INSPECTOR'") >= 3, 'every engineer has signed the confidentiality undertaking');
    t_ok(function_exists('connect_kpi_board') && connect_kpi_board(['audience' => 'staff'])['raw']['rating_avg'] !== null,
         'the Ratings tile on the dashboards shows a figure worked out from the year\'s work');
    // ---- Everyday TPIA spotlights (owner, 8 Dec 2026) — the app's own checks refuse, on made-up records ----
    $eq = fn($code) => (int) (ops_val("SELECT id FROM equipment WHERE code=?", [$code]) ?: 0);
    t_eq((int) ops_val("SELECT COUNT(*) FROM equipment WHERE code LIKE 'DEMO-EQ-%'"), 4, 'four measuring instruments, each held by someone');
    t_eq((int) ops_val("SELECT COUNT(*) FROM equipment_calibrations WHERE equipment_id IN (SELECT id FROM equipment WHERE code LIKE 'DEMO-EQ-%')"), 8,
         '… each with its previous and current calibration certificate');
    t_ok((string) ops_val("SELECT MAX(valid_to) FROM equipment_calibrations WHERE equipment_id=?", [$eq('DEMO-EQ-02')]) < date('Y-m-d'),
         'the ultrasonic gauge\'s calibration has lapsed');
    $dft = (string) ops_val("SELECT MAX(valid_to) FROM equipment_calibrations WHERE equipment_id=?", [$eq('DEMO-EQ-03')]);
    t_ok($dft >= date('Y-m-d') && $dft <= date('Y-m-d', strtotime('+31 days')), '… and the coating gauge\'s runs out within the month');
    $amit = ops_one("SELECT * FROM users WHERE LOWER(username)='amit'");
    $c101 = ops_one("SELECT * FROM calls WHERE call_code='DEMO-C-101'");
    $insA = $amit ? ops_one("SELECT * FROM inspectors WHERE id=?", [(int) $amit['inspector_id']]) : null;
    t_ok($insA && function_exists('competence_block') && competence_block((int) $insA['id'], date('Y-m-d')) !== '',
         'Amit\'s required certificate has lapsed, so the app refuses to put him on work (the allocation check)');
    $insR = ops_one("SELECT * FROM inspectors WHERE id=?", [(int) $ravi['inspector_id']]);
    t_ok($insR && competence_block((int) $insR['id'], date('Y-m-d')) === '', '… while Ravi\'s certificates are all in date');
    $ir = ops_one("SELECT * FROM report_docs WHERE irn='DEMO-IR-0105'");
    t_ok($ir && $ir['status'] === 'APPROVED' && (int) $ir['finalized'] === 0 && $ir['approved_by'] === 'Anand Mehta', 'DEMO-IR-0105 is approved by Anand and waiting to be issued');
    $eb = $ir && function_exists('report_equipment_block') ? (string) report_equipment_block($ir) : '';
    t_ok(stripos($eb, 'DEMO-EQ-02') !== false, '… and will not issue: it names the gauge that was out of calibration');
    t_eq((int) ops_val("SELECT COUNT(*) FROM report_equipment re JOIN report_docs d ON d.id=re.report_doc_id WHERE d.irn <> 'DEMO-IR-0105' AND d.finalized=1 AND re.equipment_id=?", [$eq('DEMO-EQ-02')]) > 0, true,
         'the gauge is named on Vikram\'s past reports too, when it was still in calibration');
    t_eq((int) ops_val("SELECT COUNT(*) FROM sla_targets WHERE client_id=0"), 4, 'four service-level targets (example days)');
    $gul = (int) (ops_val("SELECT id FROM business_partners WHERE legal_name LIKE 'Gulmohar%' OR display_name LIKE 'Gulmohar%'") ?: 0);
    t_ok($gul && stripos((string) partner_trade_block($gul), 'on hold') !== false, 'Gulmohar is on hold for an overdue invoice — nothing new can be raised for them');
    t_eq((int) ops_val("SELECT COUNT(*) FROM recurring_services WHERE source_call_id=?", [(int) ops_val("SELECT id FROM calls WHERE call_code='DEMO-C-100'")]), 1,
         'Sunrise\'s stage inspection repeats every month');
    //  V69 (owner, 10 Dec 2026): Ravi is left due, so the demo shows "My impartiality declaration".
    t_eq((int) ops_val("SELECT COUNT(DISTINCT person_id) FROM impartiality_declarations WHERE valid_to >= ?", [date('Y-m-d')]), count(DEMO_PEOPLE) - 1,
         'every person but Ravi has a current impartiality declaration');
    t_ok(imp_self_state(demo_ins('ravi'))['remind'], '… Ravi is reminded on Home to make one');
    t_eq((int) ops_val("SELECT COUNT(*) FROM impartiality_threats WHERE status IN ('MITIGATED','ACCEPTED')"), 1, '… and the one declared conflict is decided, with safeguards');
    $cov = [];
    foreach (ops_all("SELECT clauses FROM internal_audits WHERE ref LIKE 'DEMO-IA-%' AND status='CLOSED'") as $a) foreach (explode(',', $a['clauses']) as $cl) $cov[trim($cl)] = 1;
    t_eq(array_values(array_diff(array_keys(AUDIT_CLAUSES), array_keys($cov))), [], 'the two internal audits cover the whole standard');
    t_eq((int) ops_val("SELECT COUNT(*) FROM audit_findings WHERE kind IN ('NC_MAJOR','NC_MINOR') AND COALESCE(capa_id,0)=0 AND COALESCE(capa_ref,'')=''"), 0,
         '… with no nonconformity left without an action');
    t_eq((int) ops_val("SELECT COUNT(*) FROM satisfaction_surveys WHERE status='RECEIVED'"), 2, 'two clients have answered the feedback request, one is still to');
    t_ok((int) ops_val("SELECT COUNT(*) FROM cost_runs") >= 2, 'the month-end cost run is done for the past months');
    $eng = (int) ops_val("SELECT COUNT(*) FROM inspectors i JOIN users u ON u.inspector_id=i.id WHERE LOWER(u.username) IN ('ravi','vikram','amit','imran') AND i.salary_ctc > 0");
    $stf = (int) ops_val("SELECT COUNT(*) FROM users WHERE LOWER(username) IN ('anand','kavita','sanjay','neha','pooja','rohit','meera') AND monthly_ctc > 0");
    $dbl = (int) ops_val("SELECT COUNT(*) FROM users u JOIN inspectors i ON i.id=u.inspector_id WHERE COALESCE(u.monthly_ctc,0) > 0 AND COALESCE(i.salary_ctc,0) > 0");
    t_ok($eng === 4 && $stf === 7 && $dbl === 0, 'example salaries: engineers on their team-member record, the office team as a monthly salary — nobody counted twice');
    t_eq((int) ops_val("SELECT COUNT(*) FROM cost_allocations WHERE source_kind='STAFF_SALARY'") > 0, true,
         '… so the business-unit profit shows "Other salary" as well as engineers');
    $before = [];
    foreach (['jobs', 'invoices', 'quotations', 'complaints', 'dep_changes', 'ioc_entries', 'vouchers', 'equipment', 'equipment_calibrations', 'report_equipment',
              'inspector_certs', 'sla_targets', 'impartiality_declarations', 'impartiality_threats', 'internal_audits', 'audit_findings', 'satisfaction_surveys',
              'recurring_services', 'cost_runs', 'person_sbu_split'] as $tb) $before[$tb] = (int) $pdo->query("SELECT COUNT(*) FROM $tb")->fetchColumn();
    $txt = implode(' ', array_map(fn($r) => implode(' ', $r), ops_all("SELECT COALESCE(notes,''), COALESCE(created_by,'') FROM calls WHERE call_code LIKE 'DEMO-C-%'") ?: []))
         . ' ' . ($rep['title'] ?? '') . ' ' . ($rep['remarks'] ?? '') . ' ' . ($rep['finalized_by'] ?? '');
    t_ok(stripos($txt, 'test pack') === false && stripos($txt, 'TP)') === false, 'no "test pack" words anywhere the client could see');
    t_ok((string) setting_get(TP_LEDGER_KEY, '') === '', 'the test pack\'s own list is not touched');
    $file = demo_start_file();
    t_ok($file !== '' && is_file($file) && strpos($file, '/demo-start/') !== false, 'the start point is saved in its own folder');
    t_ok(!empty(demo_site_prepare('Demo-Show#2026x', 'Demo-Show#2026x')['err']), 'Prepare a second time is refused — Reset is the way back');

    // ---- A "live demo" changes things … ----
    $pdo->prepare("INSERT INTO calls (call_code,client_id,status,created_at) VALUES ('LIVE-DEMO-1',?,'OPEN',?)")->execute([(int) $c100['client_id'], date('c')]);
    $pdo->prepare("UPDATE calls SET status='ALLOCATED' WHERE call_code='DEMO-C-101'")->execute();
    $pdo->prepare("UPDATE users SET first_name='Changed' WHERE id=?")->execute([(int) $neha['id']]);
    setting_set('demo_test_company_name', 'Owner Co (kept)');
    $adminHash = (string) ops_val("SELECT password_hash FROM users WHERE id=?", [$admin]);
    $pdo->prepare("UPDATE users SET password_hash=? WHERE id=?")->execute([password_hash('Owner-Changed#2026', PASSWORD_DEFAULT), $admin]);
    $as($admin);
    // … and the backups rotate many times; the start point must survive.
    for ($i = 0; $i < BACKUP_MAX_KEEP + 3; $i++) { usleep(1100); backup_create('manual', true); }
    t_ok(is_file($file), 'the start point survives the keep-the-last-15 clean-up of backups');

    // ---- Reset ----
    $r = demo_site_reset();
    t_ok(!empty($r['ok']), 'Reset demo works' . (!empty($r['err']) ? ': ' . $r['err'] : ''));
    t_ok(!ops_val("SELECT id FROM calls WHERE call_code='LIVE-DEMO-1'"), 'a call made during the demo is gone');
    t_ok((string) ops_val("SELECT status FROM calls WHERE call_code='DEMO-C-101'") === 'OPEN', 'the call allocated during the demo is back to "to allocate"');
    t_ok((string) ops_val("SELECT first_name FROM users WHERE id=?", [(int) $neha['id']]) === 'Neha', 'a person changed during the demo is back as at the start');
    t_ok((int) ops_val("SELECT COUNT(*) FROM calls WHERE call_code='DEMO-C-100'") === 1 && (int) ops_val("SELECT COUNT(*) FROM report_docs WHERE irn='DEMO-IR-0001'") === 1,
         'the story is made again once — no double records');
    t_ok(setting_get('demo_test_company_name', '') === 'Owner Co (kept)', 'the Settings changed after Prepare are kept (company name, logo, switches)');
    t_ok(password_verify('Owner-Changed#2026', (string) ops_val("SELECT password_hash FROM users WHERE id=?", [$admin])), 'the person who pressed Reset keeps their own login (a changed password is not undone)');
    t_ok(substr((string) ops_val("SELECT scheduled_date FROM jobs WHERE job_code='DEMO-J-102'"), 0, 10) === date('Y-m-d'), 'today\'s job is dated today again');
    $after = [];
    foreach (array_keys($before) as $tb) $after[$tb] = (int) $pdo->query("SELECT COUNT(*) FROM $tb")->fetchColumn();
    t_ok($after === $before, 'after Reset the history is the same size — no double jobs, invoices, quotations or credit' . ($after !== $before ? ' ' . json_encode([$before, $after]) : ''));
    t_ok($after['dep_changes'] === $before['dep_changes'], '… and the engineer change is recorded once');
    $pdo->prepare("UPDATE users SET password_hash=? WHERE id=?")->execute([$adminHash, $admin]);

    // ---- A demo prepared by an older version (before the Mumbai branch) is brought up to date by Reset ----
    $raw = (string) file_get_contents($file); $st = json_decode((string) (@gzdecode($raw) ?: $raw), true);
    $mInsp = (int) $meera['inspector_id'];
    $st['data']['users'] = array_values(array_filter($st['data']['users'], fn($r) => strtolower((string) $r['username']) !== 'meera'));
    $st['data']['inspectors'] = array_values(array_filter($st['data']['inspectors'], fn($r) => (int) $r['id'] !== $mInsp));
    file_put_contents($file, gzencode(json_encode($st, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 6));
    $as($admin);
    $r = demo_site_reset();
    $m2 = $u('meera');
    t_ok(!empty($r['ok']) && $m2 && $m2['role'] === 'COORDINATOR' && $home($m2) === $mum,
         'an older demo without Meera: Reset adds her once, in Mumbai' . (!empty($r['err']) ? ': ' . $r['err'] : ''));
    t_ok($m2 && hash_equals((string) ops_val("SELECT password_hash FROM users WHERE LOWER(username)='neha'"), (string) $m2['password_hash']),
         '… with the same demo password as everyone else');
    t_eq((int) ops_val("SELECT COUNT(*) FROM users WHERE LOWER(username)='meera'"), 1, '… and only once');
    $r = demo_site_reset();
    t_ok(!empty($r['ok']) && (int) ops_val("SELECT COUNT(*) FROM users WHERE LOWER(username)='meera'") === 1, 'the next Reset keeps her — the start point was saved again');

    // ---- The screens ----
    $set = $src('views/ops/settings.php');
    $dbs = $src('lib/db.php'); $as0 = strpos($dbs, 'function auto_seed(');
    t_ok($as0 !== false && strpos(substr($dbs, $as0, 1500), "getenv('OPS_DEMO_COPY')") !== false,
         'the demo site never loads the built-in list of clients and vendors (only the demo\'s made-up names)');
    t_ok(strpos($set, 'action="/demo-prepare"') !== false && strpos($set, 'action="/demo-reset"') !== false
         && strpos($set, "app_is_demo_copy() && is_master() && function_exists('demo_site_status')") !== false,
         'Settings → Demo for clients: shown only on the demo site, only to the Master Admin');
    t_ok(substr_count($set, "!(function_exists('app_is_demo_copy') && app_is_demo_copy())") === 2,
         'on the demo site the old sample data (with its deliberate faults) and the test pack are not offered');
    $lt = $src('views/layout_top.php');
    t_ok(strpos($lt, 'class="demo-bar">DEMO — sample data.') !== false && strpos($lt, "elseif (function_exists('app_is_test_copy') && app_is_test_copy())") !== false,
         'the demo site shows the calm DEMO bar instead of the red TEST COPY bar');
    t_ok(strpos($src('config.php'), "if (!empty(\$local['demo_copy'])) { \$GLOBALS['APP_DEMO_COPY'] = true; \$GLOBALS['APP_TEST_COPY'] = true; }") !== false,
         'config.local.php \'demo_copy\' => true turns it on (and test-copy mode with it)');
    t_ok(strpos($src('lib/backup.php'), "/exaact_backups_demo'") !== false && strpos($src('lib/tenant_migrate.php'), "/exaact_data_demo'") !== false,
         'the demo site keeps its own data and backups folders — never the test copy\'s or the live site\'s');
} catch (Throwable $e) {
    t_ok(false, 'demo site test stopped: ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine());
} finally {
    if ($pre && !isset($pre['error'])) { $as($admin ?? 0); try { backup_restore_payload($pre, 'before-demo-test'); } catch (Throwable $e) {} }
    foreach ($tmpUsers as $id) try { $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$id]); } catch (Throwable $e) {}
    putenv('OPS_DEMO_COPY=');
    setting_set('backup_dir', $savedDir);
    foreach (array_merge(glob($tmp . '/*/*/*') ?: [], glob($tmp . '/*/*') ?: []) as $f) if (is_file($f)) @unlink($f);
    foreach (array_merge(glob($tmp . '/*/*', GLOB_ONLYDIR) ?: [], glob($tmp . '/*', GLOB_ONLYDIR) ?: []) as $d) { @unlink($d . '/.htaccess'); @rmdir($d); }
    @unlink($tmp . '/.htaccess'); @rmdir($tmp);
    $_SESSION = $prevSess; current_user(true);
}
