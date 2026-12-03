<?php
// ============================================================================
//  Owner, 2 Dec 2026 (second message) —
//    Part 1  hours only plan the day; full / half is chosen and billed as chosen;
//            a call on a quotation line sold per (half) man-day carries it (HM-05)
//    RP-02   our file number and the contract number on every report
//    RP-03   Reviewed by / Approved by picked from the people allowed
//    FD-04   site check-in only on the inspection day; none on a leave day;
//            "On site" only when a visit is due today
//    FD-05   the engineer's phone has a menu with Signature and Logout
//    Pictures  the engineer's home / My Jobs / My Work / Voucher on one aligned grid
// ============================================================================
t_section('Owner 2 Dec 2026 — billing by choice, report refs, sign-off pick, check-in day, engineer screens');
$root = dirname(__DIR__);
$src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$pdo = db(); t_as_admin();
$tag = 'zo2' . getmypid();
$today = date('Y-m-d'); $plus2 = date('Y-m-d', strtotime('+2 day'));

// ---- Part 1 / HM-05 -----------------------------------------------------------------
$js = $src('assets/js/app.js');
t_ok(strpos($js, "dUnit.value = (h > 0 && h <= half) ? 'HALF' : 'FULL'") === false, 'Part 1 · typing hours no longer switches the day to half man-day');
$q = $ql1 = $ql2 = 0;
try {
    $pdo->prepare("INSERT INTO quotations (quote_no, rev, is_current) VALUES (?,0,1)")->execute(["Q-$tag"]); $q = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO quote_lines (quote_id,line_no,service_type,qty,unit,rate,amount) VALUES (?,0,'STAGE',10,'MANDAY',8000,80000)")->execute([$q]); $ql1 = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO quote_lines (quote_id,line_no,service_type,qty,unit,rate,amount) VALUES (?,1,'STAGE',4,'HALF_MANDAY',4500,18000)")->execute([$q]); $ql2 = (int) $pdo->lastInsertId();
    t_eq(call_line_day_unit(['quote_line_id' => $ql2])[0], 'HALF', 'HM-05 · a call on the Half man-day line is billed half — carried to the end');
    t_eq(call_line_day_unit(['quote_line_id' => $ql1])[0], 'FULL', 'HM-05 · a call on the Man-day line is billed full');
    t_eq(call_line_day_unit(['quote_id' => $q])[0], '', 'HM-05 · a call with no line: the coordinator chooses');
    $p = call_half_day_price(['quotation_id' => $q, 'quote_line_id' => $ql2]);
    t_eq((float) ($p['rate'] ?? 0), 4500.0, 'HM-05 · the half price is the call\'s own line');
} finally {
    if ($q) { $pdo->prepare("DELETE FROM quote_lines WHERE quote_id=?")->execute([$q]); $pdo->prepare("DELETE FROM quotations WHERE id=?")->execute([$q]); }
}
t_ok(strpos($src('lib/ops.php'), "if (function_exists('call_line_day_unit') && (\$lineDu = call_line_day_unit(\$call)[0]) !== '') \$b['day_unit'] = \$lineDu;") !== false,
     'HM-05 · the server applies the call\'s line on save (not only the screen)');

// ---- RP-02 --------------------------------------------------------------------------
$call = 0; $job = 0;
try {
    $pdo->prepare("INSERT INTO calls (call_code, contract_number, created_at) VALUES (?,?,?)")->execute(["AHM-$tag-0001", "CT-$tag", date('c')]); $call = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO jobs (job_code, call_id, created_at) VALUES (?,?,?)")->execute(["JOB-$tag", $call, date('c')]); $job = (int) $pdo->lastInsertId();
    t_eq(idems_report_refs(['call_id' => $call, 'job_id' => $job]), ['Our file No.' => "AHM-$tag-0001", 'Contract No.' => "CT-$tag"],
         'RP-02 · every report carries our file number (the call) and the contract number');
    $ctx = idems_context_for($call, $job);
    t_eq($ctx['contract_number'] ?? '', "CT-$tag", 'RP-02 · the contract number comes from the call even with no quotation on the deputation');
} finally {
    if ($job) $pdo->prepare("DELETE FROM jobs WHERE id=?")->execute([$job]);
    if ($call) $pdo->prepare("DELETE FROM calls WHERE id=?")->execute([$call]);
}
t_ok(in_array('file_no', idems_field_aliases()['call_code'], true), 'RP-02 · a form field called "file_no" fills with our file number');
t_ok(strpos($src('lib/idems.php'), "foreach (idems_report_refs(\$doc) as \$refLbl => \$refVal)") !== false, 'RP-02 · printed beside the IRN on the PDF');

// ---- RP-03 --------------------------------------------------------------------------
t_eq([idems_signoff_kind('Reviewed by'), idems_signoff_kind('Approved by'), idems_signoff_kind('Prepared by')], ['review', 'approve', ''],
     'RP-03 · Reviewed / Approved are picked; Prepared stays the engineer');
$ppl = idems_signoff_people('review');
t_ok(is_array($ppl), 'RP-03 · the reviewer list is built from the people with the report review right');
$fill = $src('views/ops/idems/fill.php');
t_ok(strpos($fill, 'class="form-control sb-pick"') !== false && strpos($fill, "' (as saved)</option>'") !== false, 'RP-03 · a dropdown on the report form (an older typed name stays as saved)');
t_ok(strpos($src('lib/idems.php'), "if (\$pn !== '' && !isset(\$okNames[\$pn]) && \$pn !== trim((string)(\$prevSb[\$role]['name'] ?? '')))") !== false,
     'RP-03 · the server keeps out a name that is not on the list');

// ---- FD-04 --------------------------------------------------------------------------
$was = (string) setting_get('checkin_date_guard', '');
$ins = 0; $j2 = 0; $att = 0;
try {
    setting_set('checkin_date_guard', '');
    t_ok(checkin_date_guard(), 'FD-04 · the inspection-day rule is on unless a company switches it off');
    $pdo->prepare("INSERT INTO inspectors (name, status) VALUES (?, 'ACTIVE')")->execute(["Insp $tag"]); $ins = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO jobs (job_code, inspector_id, scheduled_date, created_at) VALUES (?,?,?,?)")->execute(["JOB-$tag-2", $ins, $plus2, date('c')]); $j2 = (int) $pdo->lastInsertId();
    $jr = ops_one("SELECT * FROM jobs WHERE id=?", [$j2]);
    t_ok(strpos(site_checkin_day_block($jr, $ins), 'cannot be recorded in advance') !== false, 'FD-04 · two days before the visit: no site check-in, with the date it opens');
    t_eq(site_checkin_day_block($jr, $ins, $plus2), '', 'FD-04 · on the inspection day it is open');
    t_ok(strpos(site_checkin_day_block($jr, $ins, date('Y-m-d', strtotime('+5 day'))), 'only on the day itself') !== false, 'FD-04 · after the day: refused, ask the coordinator to move it');
    $pdo->prepare("INSERT INTO attendance (att_date, inspector_id, status, source, created_at) VALUES (?,?,'LEAVE','SELF',?)")->execute([$plus2, $ins, date('c')]); $att = (int) $pdo->lastInsertId();
    t_ok(strpos(site_checkin_day_block($jr, $ins, $plus2), 'On leave') !== false, 'FD-04 · on a day marked On leave: no site check-in or check-out');
    $r = attend_punch($ins, $today, 'IN', 'SITE', ['lat' => '23.0', 'lon' => '72.5']);
    t_ok(empty($r['ok']) && strpos((string) ($r['error'] ?? ''), 'No site visit is scheduled for you today') !== false, 'FD-04 · "On site" cannot be marked on a day with no visit');
} finally {
    setting_set('checkin_date_guard', $was);
    if ($att) $pdo->prepare("DELETE FROM attendance WHERE id=?")->execute([$att]);
    $pdo->prepare("DELETE FROM attendance WHERE inspector_id=?")->execute([$ins]);
    if ($j2) $pdo->prepare("DELETE FROM jobs WHERE id=?")->execute([$j2]);
    if ($ins) $pdo->prepare("DELETE FROM inspectors WHERE id=?")->execute([$ins]);
}
t_ok(strpos($src('lib/trust.php'), "if ((\$why = site_checkin_day_block(\$job, \$actor)) !== '') return \$why;") !== false, 'FD-04 · the server refuses it, not only the screen');
t_ok(strpos($src('views/ops/job_detail.php'), 'site_checkin_day_block($job') !== false, 'FD-04 · the job page shows the reason instead of "Record this"');

// ---- FD-05 --------------------------------------------------------------------------
// Owner, 2 Dec 2026 (later): the account button is now there for every role on a phone (one menu for everyone).
t_ok(strpos($src('views/layout_top.php'), 'class="tb-me"') !== false && strpos($src('assets/css/app.css'), '.topbar-slim .tb-me{display:inline-flex') !== false,
     'FD-05 · on a phone the engineer has an account button (Signature · Change password · Two-step · Logout)');

// ---- The engineer's screens ---------------------------------------------------------
$d = $src('views/dashboard.php');
t_ok(strpos($d, "include __DIR__ . '/ops/_insp_home.php';") !== false, 'Pictures · the engineer\'s home is the new grid');
$ih = $src('views/ops/_insp_home.php');
t_ok(strpos($ih, 'attend_render_widget($u)') !== false && strpos($ih, 'ops_render_pending_tasks()') !== false && strpos($ih, 'insp_my_jobs_rows($myId)') !== false
  && strpos($ih, 'inspector_date_schedule(') !== false && strpos($ih, 'My Ratings') !== false && strpos($ih, 'Next Actions') === false,
     'Pictures · attendance, four boxes, Your pending tasks, My Jobs, My Schedule, Quick links (Ratings kept) — no "Next Actions"');
t_ok(strpos($src('views/ops/my_jobs.php'), 'data-mjtab="sched"') !== false && strpos($src('views/ops/my_jobs.php'), 'Month view') !== false,
     'Pictures · My Jobs: My Schedule / To Do / Completed, month view kept');
t_ok(strpos($src('views/ops/my_work.php'), "'Vouchers Pending'") !== false, 'Pictures · My Work opens with the four boxes');
//  Owner, 3 Dec 2026: one KPI card and one card grid for the whole app (2 a row on a phone,
//  4 equal cards on a laptop) — the engineer screens follow it like every other screen.
t_ok(strpos($src('assets/css/app.css'), '@media (min-width:700px){.kpi-row,.sxw-kp,.cd-tiles,.jb-top,.mw-top,.ih-top{grid-template-columns:repeat(4,minmax(0,1fr)) !important}}') !== false
  && strpos($src('assets/css/app.css'), 'body.inspector .kpi-row') === false, 'Pictures · count boxes line up the same way on every engineer screen (the one card grid)');
if (function_exists('t_as_nobody')) t_as_nobody();
