<?php
// ============================================================================
//  Owner, 7 Dec 2026 — (1) a marketing site-visit record with everything management needs and a
//  register to read it; (2) My jobs / reports / "Your today's work" only while a person — any
//  designation — has site work; (3) every designation can raise its own vouchers.
// ============================================================================
t_section('Owner 7 Dec — site visits, today\'s work, vouchers for everyone');
$root = dirname(__DIR__); $src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$pdo = db(); $tag = 'sv' . getmypid(); $prev = $_SESSION ?? []; $ids = []; $parts = []; $offs = []; $insp = []; $jobsMade = [];
try {
    $pdo->prepare("INSERT INTO offices (name,is_active) VALUES (?,1)")->execute(["SV Office $tag"]); $off = (int) $pdo->lastInsertId(); $offs[] = $off;
    $mkU = function ($n, $role, $perms = '') use ($pdo, &$ids, $off) {
        $pdo->prepare("INSERT INTO users (username, first_name, last_name, email, role, is_active, permissions, home_office_id) VALUES (?,?,?,?,?,1,?,?)")
            ->execute([$n, 'SV', $n, "$n@example.test", $role, $perms, $off]);
        return $ids[] = (int) $pdo->lastInsertId();
    };
    $as = function ($uid) { $_SESSION['uid'] = $uid; current_user(true); ua(true); };
    $pdo->prepare("INSERT INTO business_partners (legal_name, display_name, is_client, home_branch_id) VALUES (?,?,1,?)")->execute(["Kesar SV $tag", "Kesar SV $tag", $off]);
    $kesar = (int) $pdo->lastInsertId(); $parts[] = $kesar;
    $bdm = $mkU("svBDM_$tag", 'BUSINESS_DEV_MANAGER', '@diff,-mod.crm_reports.view');
    $bdm2 = $mkU("svBDM2_$tag", 'BUSINESS_DEV_MANAGER', '@diff,-mod.crm_reports.view');
    $mm = $mkU("svMM_$tag", 'MARKETING_MANAGER');
    $fin = $mkU("svFI_$tag", 'FINANCE');

    // 1 — record a visit.
    $as($bdm);
    t_ok(sv_can_log() && !sv_can_see_all(), 'a Business Development Manager (without the Sales reports tick) may record visits and sees only their own');
    $ok = ['partner_id' => $kesar, 'visit_date' => date('Y-m-d'), 'time_in' => '11:10', 'time_out' => '12:05', 'place' => 'Plant 2, GIDC Vatva',
           'met_name' => 'R. Shah', 'met_designation' => 'Purchase Manager', 'met_phone' => '9876543210', 'met_email' => 'shah@kesar.test',
           'purpose' => 'NEW_BUSINESS', 'summary' => 'Wants third-party inspection of 4 vessels in January.', 'next_step' => 'Send quotation', 'next_on' => date('Y-m-d', strtotime('+3 days')),
           'lat' => '23.0225', 'lon' => '72.5714', 'accuracy' => '18'];
    foreach ([['visit_date' => date('Y-m-d', strtotime('+1 day'))], ['met_name' => ''], ['met_phone' => '', 'met_email' => ''], ['time_out' => '10:00'],
              ['purpose' => 'NOPE'], ['summary' => ''], ['time_in' => '25:99'], ['met_email' => 'not-an-email']] as $bad)
        t_ok(!empty(sv_save(array_merge($ok, $bad))['err']), 'refused: ' . json_encode($bad));
    $r = sv_save($ok);
    t_ok(!empty($r['ok']), 'a complete visit saves');
    $row = $pdo->query("SELECT * FROM sales_visits WHERE id=" . (int) $r['ok'])->fetch(PDO::FETCH_ASSOC);
    t_ok($row && $row['met_designation'] === 'Purchase Manager' && $row['time_in'] === '11:10' && $row['time_out'] === '12:05' && abs((float) $row['lat'] - 23.0225) < 0.001,
         'it keeps whom, designation, arrival / leaving time and the location');
    $act = $pdo->query("SELECT * FROM activities WHERE id=" . (int) $row['activity_id'])->fetch(PDO::FETCH_ASSOC);
    t_ok($act && $act['kind'] === 'VISIT' && (int) $act['partner_id'] === $kesar && (int) $act['duration_mins'] === 55 && strpos($act['with_whom'], 'Purchase Manager') !== false,
         'it is on the customer\'s timeline as a Site visit of 55 minutes with R. Shah (Purchase Manager)');
    t_ok(!empty($r['contact_added']) && (int) $pdo->query("SELECT COUNT(*) FROM partner_contacts WHERE partner_id=$kesar AND name='R. Shah'")->fetchColumn() === 1, 'R. Shah joins Kesar\'s contacts …');
    $r2 = sv_save(array_merge($ok, ['time_in' => '15:00', 'time_out' => '15:30']));
    t_ok(!empty($r2['ok']) && empty($r2['contact_added']) && (int) $pdo->query("SELECT COUNT(*) FROM partner_contacts WHERE partner_id=$kesar AND name='R. Shah'")->fetchColumn() === 1, '… once only');
    $r3 = sv_save(array_merge($ok, ['partner_id' => '', 'company_name' => "Shree Ram SV $tag", 'lat' => '', 'lon' => '']));
    t_ok(!empty($r3['ok']) && $pdo->query("SELECT lat FROM sales_visits WHERE id=" . (int) $r3['ok'])->fetchColumn() === null, 'a company not yet a customer is recorded by name; no location is "no location"');

    // 2 — the register: own visits always; everyone's with the Sales reports tick; nothing for Finance.
    t_ok(count(sv_rows(['from' => date('Y-m-01'), 'to' => date('Y-m-d')])) === 3, 'the BDM sees their three visits');
    $as($bdm2); t_ok(count(sv_rows(['from' => date('Y-m-01'), 'to' => date('Y-m-d')])) === 0 && sv_row_for_me((int) $r['ok']) === null, 'another BDM sees none of them (not even by number)');
    $as($mm); t_ok(sv_can_see_all() && count(sv_rows(['from' => date('Y-m-01'), 'to' => date('Y-m-d'), 'q' => 'Kesar SV']) ) >= 2, 'the Marketing Manager (Sales reports) sees everyone\'s, and can search');
    $as($fin); t_ok(!sv_can_open() && !route_door_ok('/site-visits') && !route_door_ok('/sales-visit'), 'Finance has neither door, so no link either');

    // 3 — today's work follows site work, not the job title.
    $as($bdm);
    $me = current_user();
    t_ok(!site_work_now(), 'with no deputation and no report to finish there is no "today\'s work"');
    $pdo->prepare("INSERT INTO jobs (job_code, inspector_id, inspection_start_date, inspection_end_date, closed_flag, stage) VALUES (?,?,?,?,0,'ALLOCATED')")
        ->execute(["SVJ-$tag", (int) ($me['inspector_id'] ?: 0), date('Y-m-d'), date('Y-m-d', strtotime('+2 days'))]);
    $jobsMade[] = (int) $pdo->lastInsertId();

    // 4 — vouchers for every designation: a login with no team record gets one, never on an allocation.
    $tid = voucher_ensure_own_team_record();
    $u2 = current_user(true);
    $tr = $pdo->query("SELECT team_role, name FROM inspectors WHERE id=" . (int) $tid)->fetch(PDO::FETCH_ASSOC);
    if ($tid) $insp[] = $tid;
    t_ok($tid > 0 && (int) $u2['inspector_id'] === $tid && $tr['team_role'] === 'NOSITE', 'the BDM\'s first "My vouchers" creates and links a team record: Back office — never sent to site');
    t_ok(voucher_ensure_own_team_record() === $tid, '… once (a second visit reuses it)');
    $pdo->prepare("UPDATE jobs SET inspector_id=? WHERE id=?")->execute([$tid, end($jobsMade)]);
    $_SESSION['uid'] = $bdm; current_user(true);
    t_ok(count(site_work_upcoming(5)) === 1, 'once deputed (any designation), the person has today\'s work');
    $top = $src('views/layout_top.php');
    t_ok(strpos($top, "site_work_now()") !== false && strpos($top, 'Today\'s work</div>') !== false, 'the menu\'s My jobs / reports ask site_work_now(), for engineers and desk staff alike');
    t_ok(substr_count($top, 'href="/vouchers"') >= 2 && strpos($top, "My <?= e(Tlp('voucher')) ?> / Expenses</span></a>\n") !== false, '"My vouchers / Expenses" is on every desk menu, not only for site work');
    t_ok(strpos($src('lib/ops.php'), "Your today\\'s work") !== false, 'Home\'s box is called "Your today\'s work"');
    t_ok(strpos($src('../docs/02-permission-matrix.md'), 'sales_visits') !== false, 'Docs record the site-visit record and who sees it');
} finally {
    $_SESSION = $prev; if (function_exists('current_user')) current_user(true); if (function_exists('ua')) ua(true);
    foreach ($jobsMade as $j) $pdo->prepare("DELETE FROM jobs WHERE id=?")->execute([$j]);
    $pdo->exec("DELETE FROM sales_visits WHERE company_name LIKE '%SV $tag%'");
    foreach ($parts as $p) { $pdo->prepare("DELETE FROM partner_contacts WHERE partner_id=?")->execute([$p]); $pdo->prepare("DELETE FROM business_partners WHERE id=?")->execute([$p]); }
    foreach ($insp as $i) $pdo->prepare("DELETE FROM inspectors WHERE id=?")->execute([$i]);
    foreach ($ids as $i) $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$i]);
    foreach ($offs as $o) $pdo->prepare("DELETE FROM offices WHERE id=?")->execute([$o]);
}
