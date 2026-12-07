<?php
// ============================================================================
//  PDSO (Phase 7) — Project Deputation & Site Operations — the GAPS only.
//  Boots the real app on a throwaway SQLite db, then verifies each genuinely-
//  missing piece, built ON the existing deputation (job) spine, reusing
//  attendance / expenses / personnel / billing / template builder untouched:
//    1. Migration: masters + additive columns + gap tables; nothing rebuilt.
//    2. Lifecycle status + history on the existing job.
//    3. Mobilization / demobilization checklist + readiness gate.
//    4. Manpower plan & gap.
//    5. Site registers (observation/issue/instruction/meeting) — NOT auto-NCR.
//    6. Activity timesheet (beside the existing day-status attendance).
//    7. Client attendance approval -> billing sign-off workflow.
//    8. Resource conflict (overlapping postings) over the existing jobs.
//    9. Deputation report types build & render via the template builder.
//   10. Advisory QA (item 17) flags, never invents/approves.
//   11. Independence: works with every other service switched off.
// ============================================================================
$__standalone = empty($GLOBALS['__test_db']);
if ($__standalone) { require __DIR__ . '/lib.php'; require __DIR__ . '/bootstrap.php'; }
if (!function_exists('ok'))   { function ok($cond, $msg) { return t_ok($cond, $msg); } }
if (!function_exists('head')) { function head($t) { t_section($t); } }

$pdo = db();
// A minimal deputation posting = a DEPUTATION-type job on a call (reusing the
// existing spine; PDSO adds nothing to how a job is created).
$pdo->prepare("INSERT INTO calls (call_code,client_id,inspection_type,created_at) VALUES (?,?,?,?)")
    ->execute(['CALL-DEP-1', 501, 'DEPUTATION', date('c')]);
$callId = (int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO jobs (job_code,call_id,inspector_id,job_type,inspection_start_date,inspection_end_date,created_at) VALUES (?,?,?,?,?,?,?)")
    ->execute(['JOB-DEP-1', $callId, 900, 'DEPUTATION', '2026-08-01', '2026-08-31', date('c')]);
$jobId = (int)$pdo->lastInsertId();

// ---------------------------------------------------------------------------
head('1. Migration — masters, additive columns & gap tables (nothing rebuilt)');
ok(count(pdso_statuses()) >= 12, 'deputation_status lifecycle master seeded (' . count(pdso_statuses()) . ')');
ok((int)(t_table_exists('dep_site_log') ? 1 : 0) === 1, 'dep_site_log table created');
ok((int)(t_table_exists('dep_timesheet') ? 1 : 0) === 1, 'dep_timesheet table created');
// Additive columns on the EXISTING tables (reuse, not rebuild).
$jobCols = array_map(fn($r)=>$r['name'], t_columns_rows('jobs'));
ok(in_array('dep_status', $jobCols, true), 'jobs gained an additive dep_status column (existing job reused)');
$attCols = array_map(fn($r)=>$r['name'], t_columns_rows('attendance'));
ok(in_array('job_id', $attCols, true), 'existing attendance gained an optional job_id scope (attendance NOT rebuilt)');

// ---------------------------------------------------------------------------
head('2. Lifecycle status + history on the existing job');
ok(pdso_status_of($jobId) === '', 'a fresh job has no deputation status (backward compatible)');
pdso_set_status($jobId, 'MOBILIZED', 'client approval received');
pdso_set_status($jobId, 'ACTIVE', 'reported to site');
ok(pdso_status_of($jobId) === 'ACTIVE', 'status advances to ACTIVE');
$hist = pdso_status_history($jobId);
ok(count($hist) === 2, 'every transition is recorded in history (' . count($hist) . ')');
ok($hist[0]['new_status'] === 'ACTIVE' && $hist[0]['old_status'] === 'MOBILIZED', 'history keeps old→new (no silent change)');
ok(!pdso_set_status($jobId, 'NONSENSE', ''), 'an unknown status is rejected');

// ---------------------------------------------------------------------------
head('3. Mobilization / demobilization checklist + readiness');
$n = pdso_checklist_seed($jobId, 'MOB');
ok($n === count(PDSO_MOB_DEFAULTS), "mobilization checklist seeded ($n items, all editable)");
ok(pdso_checklist_seed($jobId, 'MOB') === 0, 'checklist seed is idempotent');
$rdy = pdso_mob_readiness($jobId, 'MOB');
ok($rdy['required_open'] > 0 && !$rdy['ready'], 'mobilization is not ready while required items are open');
// Complete every required item.
foreach (pdso_checklist($jobId, 'MOB') as $c) if ((int)$c['required'] === 1) pdso_checklist_set($c['id'], 'COMPLETED');
$rdy = pdso_mob_readiness($jobId, 'MOB');
ok($rdy['ready'], 'mobilization becomes ready once required items are completed');
ok(pdso_checklist_seed($jobId, 'DEMOB') === count(PDSO_DEMOB_DEFAULTS), 'demobilization checklist is a separate phase');

// ---------------------------------------------------------------------------
head('4. Manpower plan & gap');
$pdo->prepare("INSERT INTO dep_manpower (client_id,project,position,required,planned,mobilized) VALUES (?,?,?,?,?,?)")->execute([501,'Alpha','QC Inspector',4,4,2]);
$pdo->prepare("INSERT INTO dep_manpower (client_id,project,position,required,planned,mobilized) VALUES (?,?,?,?,?,?)")->execute([501,'Alpha','Document Controller',1,1,1]);
$gap = pdso_manpower_gap(501, 'Alpha');
ok($gap['required'] === 5 && $gap['mobilized'] === 3 && $gap['gap'] === 2, 'manpower gap computed (5 required, 3 mobilized, gap 2)');
ok($gap['shortfall'] === true, 'a shortfall is flagged');
$rows = pdso_manpower(501, 'Alpha');
$qc = null; foreach ($rows as $r) if ($r['position'] === 'QC Inspector') $qc = $r;
ok($qc && $qc['gap'] === 2, 'per-position gap is exposed (QC Inspector: required 4 − mobilized 2 = 2)');

// ---------------------------------------------------------------------------
head('5. Site registers — observation/issue/instruction/meeting (NOT auto-NCR)');
$obsId = pdso_site_log_add(['job_id'=>$jobId,'client_id'=>501,'kind'=>'OBSERVATION','detail'=>'Loose scaffold tag','risk'=>'Medium','action'=>'Retag','responsible'=>'Site','due_on'=>'2026-08-05','status'=>'OPEN']);
pdso_site_log_add(['job_id'=>$jobId,'client_id'=>501,'kind'=>'INSTRUCTION','detail'=>'Client asked for daily photos','responsible'=>'RE','due_on'=>'2026-08-02','status'=>'OPEN']);
pdso_site_log_add(['job_id'=>$jobId,'client_id'=>501,'kind'=>'MEETING','detail'=>'Weekly progress meeting','status'=>'CLOSED']);
ok(count(pdso_site_log($jobId)) === 3, 'all three site-log kinds recorded in one register');
ok(count(pdso_site_log($jobId, 'OBSERVATION')) === 1, 'register filters by kind');
$obs = ops_one("SELECT ncr_id FROM dep_site_log WHERE id=?", [$obsId]);
ok((int)$obs['ncr_id'] === 0, 'a site observation is NOT automatically an NCR (ncr_id=0)');
$overdue = array_values(array_filter(pdso_open_actions($jobId, '2026-08-10'), fn($a)=>$a['overdue']));
ok(count($overdue) >= 1, 'overdue open actions are surfaced');

// ---------------------------------------------------------------------------
head('6. Activity timesheet (beside the existing day-status attendance)');
pdso_timesheet_add(['job_id'=>$jobId,'inspector_id'=>900,'ts_date'=>'2026-08-01','activity'=>'Witness FAT','hours'=>8,'ot_hours'=>1]);
pdso_timesheet_add(['job_id'=>$jobId,'inspector_id'=>900,'ts_date'=>'2026-08-02','activity'=>'Document review','hours'=>6]);
$tot = pdso_timesheet_totals($jobId);
ok($tot['hours'] === 14.0 && $tot['ot_hours'] === 1.0 && $tot['days'] === 2, 'timesheet totals: 14h + 1 OT over 2 days');

// ---------------------------------------------------------------------------
head('7. Client attendance approval -> billing sign-off');
$apId = pdso_att_approval_add(['job_id'=>$jobId,'client_id'=>501,'period_from'=>'2026-08-01','period_to'=>'2026-08-31','basis'=>'MANDAY','billable_days'=>22]);
ok((int)ops_val("SELECT COUNT(*) FROM dep_att_approval WHERE status='DRAFT'") === 1, 'approval starts as DRAFT');
pdso_att_approval_set_status($apId, 'SUBMITTED');
pdso_att_approval_set_status($apId, 'APPROVED', 'Client PM', 'Confirmed 22 man-days');
$ap = ops_one("SELECT * FROM dep_att_approval WHERE id=?", [$apId]);
ok($ap['status'] === 'APPROVED' && $ap['approved_on'] !== '' && $ap['source'] === 'CLIENT', 'approval reaches APPROVED with client sign-off + date + CLIENT provenance');
ok((float)$ap['billable_days'] === 22.0, 'billable quantity is preserved for billing support (not recomputed)');

// ---------------------------------------------------------------------------
head('8. Resource conflict — overlapping postings (over the existing jobs)');
ok(pdso_resource_conflicts(900) === [], 'no conflict with a single posting');
// A second overlapping posting for the same person.
$pdo->prepare("INSERT INTO calls (call_code,client_id,inspection_type,created_at) VALUES (?,?,?,?)")->execute(['CALL-DEP-2', 502, 'DEPUTATION', date('c')]);
$c2 = (int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO jobs (job_code,call_id,inspector_id,job_type,dep_site,inspection_start_date,inspection_end_date,dep_status,created_at) VALUES (?,?,?,?,?,?,?,?,?)")
    ->execute(['JOB-DEP-2', $c2, 900, 'DEPUTATION', 'Site B', '2026-08-15', '2026-09-15', 'ACTIVE', date('c')]);
pdso_set_status($jobId, 'ACTIVE', '');
$pdo->prepare("UPDATE jobs SET dep_site='Site A' WHERE id=?")->execute([$jobId]);
$conf = pdso_resource_conflicts(900);
ok(count($conf) === 1, 'an overlapping second posting is flagged as a conflict');
ok($conf[0]['severity'] === 'high', 'different sites make it high severity');
ok($conf[0]['from'] === '2026-08-15' && $conf[0]['to'] === '2026-08-31', 'the overlap window is computed');

// ---------------------------------------------------------------------------
head('9. Deputation report types build & render via the template builder');
$samples = array_map(fn($s)=>$s[0], PDSO_SAMPLE_TYPES);
ok(count($samples) === 5, 'five deputation report types (daily/weekly/fortnightly/monthly/final)');
$rendered = 0;
$repData = ['dep_project'=>'Alpha','dep_site'=>'Site A',
    'dep_activities_tbl'=>[['Date'=>'2026-08-01','Activity'=>'Witness FAT','Hours'=>'8']],
    'dep_attendance_tbl'=>[['Person'=>'A. Kumar','Present'=>'22']]];
foreach ($samples as $code) {
    $tid = (int)ops_val("SELECT id FROM report_types WHERE code=?", [$code]);
    if (!$tid) { echo "  FAIL sample $code did not build\n"; continue; }
    $pdo->prepare("INSERT INTO report_docs (report_type_id,type_code,irn,title,status,data,client_id,created_at) VALUES (?,?,?,?,?,?,?,?)")
        ->execute([$tid,$code,'REND-'.$code,'Render '.$code,'DRAFT',json_encode($repData),501,date('c')]);
    $rid = (int)$pdo->lastInsertId(); $rdoc = ops_one("SELECT * FROM report_docs WHERE id=?", [$rid]);
    try { $bytes = report_pdf_build($rdoc, idems_sections($tid), idems_fields($tid), $repData, [], [], []);
        if (is_string($bytes) && strncmp($bytes,'%PDF',4)===0 && strlen($bytes)>800) $rendered++; } catch (Throwable $e) { echo "  FAIL $code render: ".$e->getMessage()."\n"; }
}
ok($rendered === 5, "all $rendered/5 deputation report PDFs rendered");

// ---------------------------------------------------------------------------
head('10. Advisory QA (item 17) flags, never invents or approves');
$dailyTid = (int)ops_val("SELECT id FROM report_types WHERE code='PDSO_WEEKLY'");
$flds = idems_fields($dailyTid);
// Attendance present but NO activities → should flag.
$bad = ['dep_project'=>'Alpha','dep_attendance_tbl'=>[['Person'=>'A','Present'=>'5']],'dep_activities_tbl'=>[]];
$qa = pdso_qa_checks(['report_type_id'=>$dailyTid], $flds, $bad);
$titles = implode(' | ', array_map(fn($q)=>$q['title'], $qa));
ok(stripos($titles,'no activities')!==false, 'QA flags attendance-with-no-activities');
// Data is untouched (advisory only).
ok($bad['dep_activities_tbl'] === [], 'QA invents nothing — the empty activity list is left empty');
ok(pdso_qa_checks(['report_type_id'=>0], [], []) === [], 'QA self-gates (inert on a non-deputation report)');
$run = idems_qa_run(['report_type_id'=>$dailyTid,'data'=>json_encode($bad)], $flds, $bad);
ok(in_array($run['status'],['BLOCKED','REVIEW','READY'],true), 'idems_qa_run integrates PDSO checks (status=' . $run['status'] . ')');

// ---------------------------------------------------------------------------
head('11. Independence — works with every other service switched off');
if (function_exists('svc_set_global')) {
    foreach (['INSPECTION','VENDOR_ASSESSMENT','VENDOR_AUDIT','EXPEDITING','RELEASE'] as $c) svc_set_global($c, false);
    ok(pdso_enabled(), 'deputation still enabled with every other service off');
    ok(pdso_status_of($jobId) === 'ACTIVE' && count(pdso_site_log($jobId)) === 3, 'deputation data & lifecycle keep working with other services off');
    // NCR service off must not break the site register (no auto-NCR dependency).
    $okAdd = pdso_site_log_add(['job_id'=>$jobId,'kind'=>'ISSUE','detail'=>'works without NCR service']);
    ok($okAdd > 0, 'a site issue can be raised with the NCR service inactive (no forced link)');
    foreach (['INSPECTION','VENDOR_ASSESSMENT','VENDOR_AUDIT','EXPEDITING','RELEASE'] as $c) svc_set_global($c, true);
} else { ok(true, 'service scope engine not present — independence trivially holds'); }

// ---------------------------------------------------------------------------
head('12. Dashboard aggregates + register view render');
$dash = pdso_dashboard();
ok($dash['active'] >= 1, 'dashboard counts active postings (' . $dash['active'] . ')');
ok($dash['manpower_gap'] === 2, 'dashboard rolls up the manpower gap (2)');
ok($dash['overdue_actions'] >= 1, 'dashboard counts overdue site actions');
ok($dash['conflict_people'] >= 1, 'dashboard counts double-booked people');
// Render the register/dashboard view without error.
//  Owner, 7 Dec 2026: the page is now Operations → Projects, built by pdso_view_data() — the KPI
//  cards (Running · Ending soon · End date passed · Person leaving) replace the old KPI row.
$html = (function () { extract(pdso_view_data(['show' => 'all'])); ob_start(); require __DIR__ . '/../views/ops/deputations.php'; return ob_get_clean(); })();
ok(strpos($html, 'Project deputations') !== false && strpos($html, 'Ending soon') !== false && strpos($html, 'Manpower plan') !== false, 'deputation dashboard view renders the KPI cards and keeps the manpower plan');
ok(strpos($html, 'JOB-DEP-1') !== false || strpos($html, 'Deputations') !== false, 'the register lists the deputation postings');

// ---------------------------------------------------------------------------
head('13. Per-job site-ops panel (data + render)');
//  Owner, 5 Dec 2026 (Q4): a status alone no longer makes a site posting — Suspend on an ordinary
//  inspection writes one and used to switch the whole site-operations panel on.
ok(pdso_is_deputation(['dep_status'=>'ACTIVE']) === false, 'a status alone does not make an inspection a site posting (owner, 5 Dec 2026)');
ok(pdso_is_deputation(['dep_status'=>'ACTIVE','job_type'=>'DEPUTATION']) === true && pdso_is_deputation(['job_type'=>'INSPECTION'], ['inspection_type'=>'DEPUTATION']) === true, 'a site-posting job, or a job of a site-posting call, is');
ok(pdso_is_deputation(['job_type'=>'DEPUTATION']) === true, 'a DEPUTATION-type job is a deputation');
ok(pdso_is_deputation(['job_type'=>'INSPECTION']) === false, 'an inspection job is not a deputation');
$panel = pdso_job_panel($jobId);
ok(isset($panel['status'],$panel['mob'],$panel['site_log'],$panel['timesheet'],$panel['approvals'],$panel['conflicts']), 'pdso_job_panel returns the whole panel dataset in one read');
// Render the panel partial.
$job = ops_one("SELECT j.*, c.client_id FROM jobs j LEFT JOIN calls c ON c.id=j.call_id WHERE j.id=?", [$jobId]);
$jcall = ops_one("SELECT * FROM calls WHERE id=?", [$callId]);
$dep = $panel; $depStatuses = pdso_statuses(); $depMobStatuses = pdso_mob_statuses();
$depLogKinds = pdso_log_kinds(); $depApprovalStatuses = pdso_approval_statuses(); $depCanEdit = true;
ob_start(); require __DIR__ . '/../views/ops/_deputation_panel.php'; $ph = ob_get_clean();
ok(strpos($ph,'/dep-status')!==false && strpos($ph,'/dep-site-log')!==false && strpos($ph,'/dep-timesheet')!==false && strpos($ph,'/dep-approval')!==false, 'panel renders all site-ops action forms');
ok(strpos($ph,'id="deputation"')!==false, 'panel carries the #deputation anchor for the job-detail link');
// Read-only render (an inspector who is not the assigned person) hides the forms.
$depCanEdit = false; ob_start(); require __DIR__ . '/../views/ops/_deputation_panel.php'; $ph2 = ob_get_clean();
ok(strpos($ph2,'/dep-status')===false, 'read-only view hides the write forms (permission-gated)');

// ---------------------------------------------------------------------------
head('14. Manpower-plan editor (add / update / delete)');
$mpId = pdso_manpower_add(['client_id'=>501,'project'=>'Beta','position'=>'Site Engineer','required'=>3,'planned'=>3,'mobilized'=>1]);
ok($mpId > 0, 'a position can be added to the manpower plan');
$row = ops_one("SELECT * FROM dep_manpower WHERE id=?", [$mpId]);
ok((int)$row['required'] === 3 && (int)$row['mobilized'] === 1, 'the position stores required & mobilized');
pdso_manpower_update($mpId, ['required'=>3,'planned'=>3,'mobilized'=>3]);
ok((int)pdso_manpower_gap(501,'Beta')['gap'] === 0, 'updating mobilized closes the gap');
pdso_manpower_del($mpId);
ok(ops_one("SELECT id FROM dep_manpower WHERE id=?", [$mpId]) === false, 'a position can be removed');

// ---------------------------------------------------------------------------
head('15. Client-portal deputation reads (tenant-isolated)');
// Approvals for client 501 (the jobId call above is client 501).
$myDeps = pdso_portal_deputations(501);
ok(count($myDeps) >= 1, 'the client sees their own deputations (' . count($myDeps) . ')');
// A DIFFERENT client sees nothing of client 501's.
ok(pdso_portal_deputations(999) === [], 'another client sees none of this client’s deputations (isolation)');
$myAppr = pdso_portal_approvals(501);
ok(count($myAppr) >= 1, 'the client sees their attendance approval periods');
ok(pdso_portal_approvals(999) === [], 'attendance periods are tenant-isolated');
// The decision guard proves ownership.
$anAppr = $myAppr[0];
ok(pdso_portal_approval((int)$anAppr['id'], 501) !== null, 'the portal decision guard finds an owned approval');
ok(pdso_portal_approval((int)$anAppr['id'], 999) === null, 'the portal decision guard rejects a non-owned approval (no cross-client action)');
// Render the portal view (with a pending period so the approve form shows).
pdso_att_approval_add(['job_id'=>$jobId,'client_id'=>501,'period_from'=>'2026-09-01','period_to'=>'2026-09-30','basis'=>'MANDAY','billable_days'=>20,'status'=>'SUBMITTED']);
$rows = $myDeps; $approvals = pdso_portal_approvals(501); $canApprove = true; $statuses = pdso_statuses();
if (!function_exists('fdate')) { function fdate($s){ return (string)$s; } }
ob_start(); require __DIR__ . '/../views/portal/deputations.php'; $pv = ob_get_clean();
ok(strpos($pv,'People deputed to you')!==false && strpos($pv,'/portal/dep-approve')!==false, 'portal deputation view renders with the approve action');

// ---------------------------------------------------------------------------
if ($__standalone) {
    $g = $GLOBALS['__t'];
    echo "\n==================== PDSO: {$g['pass']} passed, {$g['fail']} failed ====================\n";
    exit($g['fail'] === 0 ? 0 : 1);
}
