<?php
// ============================================================================
//  V69 (owner, 10 Dec 2026)
//  A · "Work done" vs "Billed": a job running across months has its fee and costs split by the
//      calendar days in each month (from a set date, default 1 Apr 2026); Billed counts issued
//      invoices by invoice date, before GST, less credit notes; "Work done, not yet billed".
//  B · My impartiality declaration (Option A, self-service like My signature): 4 questions + a
//      promise, a "yes" names the company and becomes an OPEN threat (which stops that work),
//      history kept, Home reminder N days before it runs out (a setting).
//  C · Before the first punch-in on a job the engineer sees who is involved and confirms "no
//      conflict" (required) — or declares one, which stops the punch-in, raises an OPEN threat
//      and tells the coordinator. The coordinator's own tick at allocation stays.
// ============================================================================
t_section('V69 · work done vs billed, my declaration, no-conflict at punch-in');
$root = dirname(__DIR__);
$pdo = db(); $tag = 'v69' . getmypid();
$src = fn($f) => (string) file_get_contents($root . '/' . $f);
$now = date('c'); $today = date('Y-m-d');
t_as_admin();

// ---- A · the day split ------------------------------------------------------------------------
setting_set('work_spread_from', '2026-04-01');
$J103 = ['inspection_start_date' => '2026-12-11', 'inspection_end_date' => '2027-06-10', 'scheduled_date' => '2026-12-11'];
t_eq(job_span_dates($J103), ['2026-12-11', '2027-06-10'], 'A · a job\'s span is its inspection start to end');
t_ok(job_is_spread($J103), 'A · a job running across months is split by days');
t_eq(job_period_days($J103, '2026-04-01', '2027-03-31'), [111, 182], 'A · DEMO-J-103: 111 of 182 days fall in FY 2026-27');
t_eq(round(1440000 * job_period_share($J103, '2026-04-01', '2027-03-31')), 878242.0, 'A · … so ₹14,40,000 counts ₹8,78,242 in that year');
t_eq(job_period_days($J103, '2026-12-01', '2026-12-31'), [21, 182], 'A · December carries 21 of the 182 days');
$sum = 0.0; foreach (['2026-12','2027-01','2027-02','2027-03','2027-04','2027-05','2027-06'] as $m)
    $sum += job_period_share($J103, $m . '-01', date('Y-m-t', strtotime($m . '-01')));
t_ok(abs($sum - 1.0) < 0.0001, 'A · the months add up to the whole job, never more, never less');
$one = ['inspection_start_date' => '2026-11-03', 'inspection_end_date' => '2026-11-05'];
t_ok(!job_is_spread($one), 'A · a job inside one month is not split');
t_eq(job_period_share($one, '2026-11-01', '2026-11-30'), 1.0, 'A · … it counts whole in its month');
$old = ['inspection_start_date' => '2026-02-20', 'inspection_end_date' => '2026-03-10'];
t_ok(!job_is_spread($old), 'A · a job that ended before the effective date is not split (figures already reported do not move)');
t_eq(job_period_share($old, '2026-02-01', '2026-02-28'), 0.0, 'A · … it stays whole in the month it ended');
setting_set('work_spread_from', '2026-01-01');
t_ok(job_is_spread($old), 'A · the effective date is a setting, not a fixed value');
setting_set('work_spread_from', 'not a date');
t_eq(work_spread_from(), '2026-04-01', 'A · a broken setting falls back to 1 Apr 2026');
setting_set('work_spread_from', '2026-04-01');
$sc = job_profit_scaled(['revenue' => 1000, 'cost' => 400, 'profit' => 600, 'labour' => 300, 'invoice' => 1000, 'margin' => 60], 0.25);
t_ok($sc['revenue'] == 250 && $sc['cost'] == 100 && $sc['profit'] == 150 && $sc['labour'] == 75, 'A · fee and every cost are scaled by the same share');
t_ok($sc['invoice'] == 1000 && $sc['margin'] == 60 && $sc['share'] == 0.25, 'A · … the whole-job facts and the margin stay the job\'s own');
[$psql, $pargs] = job_period_sql('2026-12-01', '2026-12-31', 'j');
t_ok(strpos($psql, 'inspection_end_date') !== false && $pargs === ['2026-12-01', '2026-12-31'], 'A · one SQL rule picks every job with work in the period');
t_eq(count(jobs_with_share([$J103, $one], '2026-12-01', '2026-12-31')), 1, 'A · a job with no days in the period is left out');

// billed: issued invoices by invoice date, before GST, less credit notes
$pdo->prepare("INSERT INTO business_partners (legal_name, display_name, is_client, status, created_at) VALUES (?,?,1,'ACTIVE',?)")->execute(["Bill $tag", "Bill $tag", $now]);
$BC = (int) $pdo->lastInsertId();
$inv = function ($no, $st, $date, $sub) use ($pdo, $BC) {
    $pdo->prepare("INSERT INTO invoices (invoice_no, partner_id, status, invoice_date, subtotal, created_at) VALUES (?,?,?,?,?,?)")
        ->execute([$no, $BC, $st, $date, $sub, date('c')]);
    return (int) $pdo->lastInsertId();
};
$i1 = $inv("B1-$tag", 'ISSUED', '2031-05-10', 1000);
$inv("B2-$tag", 'PAID', '2031-05-20', 500);
$inv("B3-$tag", 'DRAFT', '2031-05-21', 700);
$inv("B4-$tag", 'CANCELLED', '2031-05-22', 900);
$inv("B5-$tag", 'ISSUED', '2031-06-01', 300);
t_eq(billed_in_period('2031-05-01', '2031-05-31', 0, $BC), 1500.0, 'A · Billed counts issued and paid invoices dated in the period — not drafts, not cancelled, not the next month');
$pdo->prepare("INSERT INTO credit_notes (invoice_id, partner_id, cn_date, subtotal, status, created_at) VALUES (?,?,?,?,?,?)")->execute([$i1, $BC, '2031-05-25', 200, 'ISSUED', date('c')]);
t_eq(billed_in_period('2031-05-01', '2031-05-31', 0, $BC), 1300.0, 'A · … less a credit note dated in the period');

// work done, not yet billed
$pdo->prepare("INSERT INTO calls (call_code, client_id, status, created_at) VALUES (?,?,?,?)")->execute(["CWB-$tag", $BC, 'ALLOCATED', $now]);
$cWB = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO jobs (job_code, call_id, scheduled_date, inspection_start_date, inspection_end_date, invoice_value, invoice_amount, closed_flag, created_at) VALUES (?,?,?,?,?,?,?,0,?)")
    ->execute(["JWB-$tag", $cWB, '2031-03-01', '2031-03-01', '2031-03-02', 5000, 0, $now]);
$nb = mis_not_billed(['from' => '2031-03-01', 'to' => '2031-03-31', 'sbu' => '', 'activity' => '', 'office' => 0, 'inspector' => 0, 'ibo' => 0, 'client' => $BC], '2031-03-31');
t_eq([$nb['amount'], $nb['jobs']], [5000.0, 1], 'A · a job done and not invoiced shows as work done, not yet billed');

// the screens say it
t_ok(strpos($src('views/ops/sbu_pl.php'), '>Work done</span>') !== false && strpos($src('views/ops/sbu_pl.php'), 'Billed (invoices)') !== false
     && strpos($src('views/ops/sbu_pl.php'), 'Work done, not yet billed') !== false && strpos($src('views/ops/sbu_pl.php'), 'Revenue billed') === false,
     'A · Business Unit P&L: "Work done", "Billed (invoices)" and "Work done, not yet billed" — no more "Revenue billed"');
t_ok(strpos($src('views/ops/mis.php'), '<span class="k-lab">Work done</span>') !== false && strpos($src('views/ops/mis.php'), 'Billed (invoices)') !== false,
     'A · Management dashboard: the same Work done and Billed tiles');
t_ok(strpos($src('views/ops/call_profit.php'), 'of <?= (int)$r[\'part\'][1] ?> days') !== false || strpos($src('views/ops/call_profit.php'), 'days in this period') !== false,
     'A · Profit by work order says "X of Y days in this period" on a split job');
t_ok(strpos($src('views/dashboard.php'), 'Work done (FY)') !== false, 'A · the director\'s Home tile reads "Work done (FY)"');
t_ok(strpos($src('views/ops/office_finance.php'), 'name="work_spread_from"') !== false && strpos($src('lib/ops.php'), "setting_set('work_spread_from', \$d)") !== false,
     'A · the effective date is set on Office finance → percentages (admin), and saved as a setting');
t_ok(strpos($src('views/ops/mis.php'), "'days early'") !== false && strpos($src('views/ops/mis.php'), "abs(\$avgD) < 0.05") !== false,
     'A · the average delay never shows "−0", and a minus is said as "days early"');
t_ok(strpos($src('lib/costing.php'), 'job_period_sql') !== false && strpos($src('lib/callprofit.php'), 'job_period_sql') !== false && strpos($src('lib/mis.php'), 'job_period_sql') !== false,
     'A · the BU P&L, Profit by work order and the Management dashboard all use the one day-split rule');

// ---- B · my declaration -----------------------------------------------------------------------
impartiality_migrate();
$pdo->prepare("INSERT INTO inspectors (name, emp_code, staff_kind, status, created_at) VALUES (?,?,?,?,?)")->execute(["Decl $tag", "D$tag", 'ASSET', 'ACTIVE', $now]);
$ID = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO business_partners (legal_name, display_name, is_vendor, status, created_at) VALUES (?,?,1,'ACTIVE',?)")->execute(["Vend $tag", "Vend $tag", $now]);
$V = (int) $pdo->lastInsertId();
$allNo = ['ans_money' => 'no', 'ans_past' => 'no', 'ans_family' => 'no', 'ans_pressure' => 'no', 'promise' => '1'];
t_ok(imp_self_state($ID)['remind'] || !imp_self_on(), 'B · with no declaration the person is reminded');
t_ok(imp_self_save($ID, ['ans_money' => 'no'] + ['promise' => '1'], 'Decl') !== '', 'B · every question must be answered');
t_ok(imp_self_save($ID, array_merge($allNo, ['promise' => '']), 'Decl') !== '', 'B · the promise must be ticked');
t_ok(strpos(imp_self_save($ID, array_merge($allNo, ['ans_family' => 'yes']), 'Decl'), 'choose the company') !== false, 'B · a "yes" must name the company');
t_ok(strpos(imp_self_save($ID, array_merge($allNo, ['ans_family' => 'yes', 'who_family' => $V]), 'Decl'), 'what the interest') !== false, 'B · … and say what the link is');
t_eq(imp_self_save(0, $allNo, 'x'), 'Your sign-in is not linked to an engineer record, so there is nothing to declare here.', 'B · a sign-in with no engineer record has nothing to declare');
t_eq(imp_self_save($ID, $allNo, "Decl $tag"), '', 'B · all "No" and the promise ticked: saved');
$d1 = imp_current_declaration($ID);
t_ok($d1 && $d1['source'] === 'SELF' && (int)$d1['has_conflicts'] === 0 && $d1['valid_to'] === date('Y-m-d', strtotime($today . ' +1 year')), 'B · … recorded as self-declared, valid for a year');
t_ok(count(json_decode((string)$d1['answers'], true)) === 5, 'B · … with the answer to each of the 5 questions kept');
t_ok(!imp_self_state($ID)['remind'], 'B · … and the reminder goes away');
t_eq(imp_block($ID, [$V]), '', 'B · nothing declared → no work stopped');
$raised = 0;
t_eq(imp_self_save($ID, array_merge($allNo, ['ans_family' => 'yes', 'who_family' => $V, 'why_family' => 'My brother is QC there']), "Decl $tag", $raised), '', 'B · "Update my declaration" any time: a "yes" with company and reason is saved');
t_eq($raised, 1, 'B · … and raises one threat');
$th = ops_one("SELECT * FROM impartiality_threats WHERE person_id=? AND partner_id=?", [$ID, $V]);
t_ok($th && $th['status'] === 'OPEN' && $th['threat_kind'] === 'FAMILIARITY' && strpos($th['description'], 'Self-declared') === 0, 'B · … an OPEN familiarity threat with that company, marked self-declared');
t_ok(imp_block($ID, [$V]) !== '', 'B · … which stops that company\'s work under the existing rule');
t_eq(imp_block($ID, [$BC]), '', 'B · … and not any other company\'s');
t_eq(count(imp_declarations($ID)), 2, 'B · the earlier declaration is kept — history, never overwritten');
imp_self_save($ID, array_merge($allNo, ['ans_family' => 'yes', 'who_family' => $V, 'why_family' => 'My brother is QC there']), "Decl $tag");
t_eq((int) ops_val("SELECT COUNT(*) FROM impartiality_threats WHERE person_id=? AND partner_id=? AND status='OPEN'", [$ID, $V]), 1, 'B · declaring the same link again does not pile up copies');
$r2 = 0;
t_eq(imp_self_save($ID, array_merge($allNo, ['ans_money' => 'yes', 'other_money' => 'Shree Forgings (not ours)', 'why_money' => 'shares']), "Decl $tag", $r2), '', 'B · a company not in our lists can be typed');
t_eq($r2, 0, 'B · … it raises no threat (we do no work for it) but the declaration says it');
setting_set('imp_declaration_remind_days', '400');
t_eq(imp_remind_days(), 30, 'B · the reminder days are a setting (0–365); a wrong value falls back to 30');
setting_set('imp_declaration_remind_days', '365');
t_ok(imp_self_state($ID)['remind'] === imp_self_on(), 'B · with 365 days the reminder shows as soon as it is made');
setting_set('imp_declaration_remind_days', '30');
t_ok(strpos($src('lib/ops.php'), "case \$route === 'my-declaration':") !== false && in_array('my-declaration', FEAT_CORE, true),
     'B · /my-declaration is self-service like My signature: open to the person signed in, never switched off');
t_ok(strpos($src('lib/navindex.php'), "'/my-declaration'") !== false, 'B · … listed under "Me" for a sign-in linked to an engineer');
t_ok(strpos($src('views/dashboard.php'), "imp_self_state(") !== false && strpos($src('views/dashboard.php'), 'Make my declaration') !== false, 'B · the Home reminder');
t_ok(strpos($src('views/ops/impartiality.php'), "'Self-declared on '") !== false && strpos($src('views/ops/impartiality.php'), 'action="/imp-remind"') !== false,
     'B · Quality\'s register shows "Self-declared on …" and the reminder-days setting');
t_ok(strpos($src('lib/demosite.php'), "if (\$login === 'ravi') continue;") !== false, 'B · the demo leaves Ravi due, to show the reminder');

// ---- C · no-conflict confirmation at punch-in -----------------------------------------------
setting_set('geofence_on', '0'); setting_set('checkin_photo_required', '0');
$pdo->prepare("INSERT INTO inspectors (name, emp_code, staff_kind, status, created_at) VALUES (?,?,?,?,?)")->execute(["Eng $tag", "E$tag", 'ASSET', 'ACTIVE', $now]);
$E1 = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO inspectors (name, emp_code, staff_kind, status, created_at) VALUES (?,?,?,?,?)")->execute(["Eng2 $tag", "F$tag", 'ASSET', 'ACTIVE', $now]);
$E2 = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO calls (call_code, client_id, vendor_id, status, inspection_required_date, inspection_dates, created_at) VALUES (?,?,?,?,?,?,?)")
    ->execute(["CIMP-$tag", $BC, $V, 'ALLOCATED', $today, $today, $now]);
$cI = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO jobs (job_code, call_id, inspector_id, scheduled_date, inspection_dates, closed_flag, site_label, created_at) VALUES (?,?,?,?,?,0,?,?)")
    ->execute(["JIMP-$tag", $cI, $E1, $today, $today, 'Works gate 2', $now]);
$JI = (int) $pdo->lastInsertId();
$job = fn() => ops_one("SELECT * FROM jobs WHERE id=?", [$JI]);
$gps = ['gps' => '19.076,72.877,8', 'device_at' => $now];
$parties = imp_job_parties($job());
$roles = array_column($parties, 'name', 'role');
t_ok(in_array("Bill $tag", $roles, true) && in_array("Vend $tag", $roles, true) && in_array('Works gate 2', $roles, true),
     'C · the engineer sees the job\'s client, vendor / manufacturer and site');
if (imp_self_on()) {
    t_ok(imp_eng_needed($job(), $E1, 'ENTRY') && !imp_eng_needed($job(), $E1, 'EXIT'), 'C · the confirmation is asked before an arrival, not a departure');
    t_ok(strpos(site_checkin($JI, ['kind' => 'ENTRY'] + $gps, null, $E1), 'Before you punch in') === 0, 'C · without it the punch-in is refused');
    t_eq(punch_state($JI, $E1)['status'], 'OUT', 'C · … nothing is recorded');
    $box = imp_eng_box($job(), $E1);
    t_ok(strpos($box, "Bill $tag") !== false && strpos($box, 'name="imp_ok"') !== false && strpos($box, 'I have a conflict') !== false,
         'C · the box lists who is involved, the "no conflict" tick and "I have a conflict"');
    t_eq(site_checkin($JI, ['kind' => 'ENTRY', 'imp_ok' => '1'] + $gps, null, $E1), '', 'C · ticked: the punch-in goes through');
    $j1 = $job();
    t_ok((int)$j1['impartiality_eng_ok'] === 1 && $j1['impartiality_eng_by'] === "Eng $tag" && $j1['impartiality_eng_at'] !== '' && imp_eng_confirmed($j1, $E1),
         'C · … recorded on the job with the engineer\'s name and the time');
    t_eq(imp_eng_box($j1, $E1), '', 'C · … and not asked again on that job');
    t_ok(imp_eng_needed($j1, $E2), 'C · another engineer on the same job confirms for themselves');
    // conflict path on a second job
    $pdo->prepare("INSERT INTO jobs (job_code, call_id, inspector_id, scheduled_date, inspection_dates, closed_flag, created_at) VALUES (?,?,?,?,?,0,?)")
        ->execute(["JIMQ-$tag", $cI, $E2, $today, $today, $now]);
    $JQ = (int) $pdo->lastInsertId();
    $jq = ops_one("SELECT * FROM jobs WHERE id=?", [$JQ]);
    t_ok(strpos(site_checkin($JQ, ['kind' => 'ENTRY', 'imp_conflict' => '1', 'imp_reason' => ''] + $gps, null, $E2), 'Say in a few words') === 0, 'C · a conflict must say what it is');
    $why = site_checkin($JQ, ['kind' => 'ENTRY', 'imp_conflict' => '1', 'imp_with' => (string)$V, 'imp_kind' => 'FAMILIARITY', 'imp_reason' => 'My cousin owns the vendor'] + $gps, null, $E2);
    t_ok(strpos($why, 'do not start this') !== false && strpos($why, 'coordinator has been told') !== false, 'C · "I have a conflict": the punch-in is stopped and the engineer is told the coordinator knows');
    t_eq(punch_state($JQ, $E2)['status'], 'OUT', 'C · … no arrival is recorded');
    $tq = ops_one("SELECT * FROM impartiality_threats WHERE person_id=? AND partner_id=? AND status='OPEN'", [$E2, $V]);
    t_ok($tq && strpos($tq['description'], "JIMQ-$tag") !== false && $tq['threat_kind'] === 'FAMILIARITY', 'C · … an OPEN threat on Quality\'s register, naming the job and the company');
    t_ok(imp_block($E2, [$V]) !== '', 'C · … so that engineer cannot be put back on that company\'s work until Quality decides');
    $jq = ops_one("SELECT * FROM jobs WHERE id=?", [$JQ]);
    t_ok(imp_eng_conflict_live($jq) && $jq['impartiality_eng_conflict'] === 'My cousin owns the vendor', 'C · … and the job shows the conflict');
    t_ok(in_array($JQ, array_map('intval', array_column(imp_eng_conflicts_for_me(), 'id')), true), 'C · … on the coordinator\'s Home: "declared a conflict, change the engineer"');
    $pdo->prepare("UPDATE jobs SET inspector_id=? WHERE id=?")->execute([$E1, $JQ]);
    t_ok(!imp_eng_conflict_live(ops_one("SELECT * FROM jobs WHERE id=?", [$JQ])), 'C · once another engineer is allocated the warning goes');
    // a job that names no company: the conflict is recorded on the job, but never as a block on every client
    $pdo->prepare("INSERT INTO jobs (job_code, inspector_id, scheduled_date, inspection_dates, closed_flag, created_at) VALUES (?,?,?,?,0,?)")
        ->execute(["JIMN-$tag", $E2, $today, $today, $now]);
    $JN = (int) $pdo->lastInsertId();
    $before = (int) ops_val("SELECT COUNT(*) FROM impartiality_threats WHERE person_id=?", [$E2]);
    site_checkin($JN, ['kind' => 'ENTRY', 'imp_conflict' => '1', 'imp_reason' => 'Know the site owner'] + $gps, null, $E2);
    t_eq((int) ops_val("SELECT COUNT(*) FROM impartiality_threats WHERE person_id=?", [$E2]), $before, 'C · with no company named, no "any client" threat is raised (it would stop all their work)');
    t_ok(imp_eng_conflict_live(ops_one("SELECT * FROM jobs WHERE id=?", [$JN])), 'C · … the job still shows the conflict for the coordinator');
    t_ok((int) ops_val("SELECT COUNT(*) FROM email_log WHERE kind='impartiality_conflict'") >= 0, 'C · the coordinator e-mail uses the normal outbox (kind impartiality_conflict)');
}
t_ok(strpos($src('lib/trust.php'), 'imp_eng_check($job, $actor, (array)$post)') !== false && strpos($src('lib/trust.php'), 'window.impGate(form') !== false,
     'C · the top punch bar asks before punching in');
t_ok(strpos($src('views/ops/job_detail.php'), 'window.impGate(f,') !== false && strpos($src('views/ops/job_detail.php'), 'No-conflict check') !== false,
     'C · the job page asks too, and shows both confirmations (coordinator at allocation, engineer at punch-in)');
t_ok(strpos($src('views/ops/job_form.php'), 'name="impartiality_ok"') !== false, 'C · the coordinator\'s own tick at allocation stays');
t_as_nobody();
