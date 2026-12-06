<?php
// ============================================================================
//  Combined visit — several inspection calls at one vendor, one engineer, one day.
//
//  Owner, 5 Dec 2026: "There is no option to combine the two inspection calls either
//  of same or different client / customer at the same manufacturer or vendor."
//  Picture GXXN7DgCYksihzxAhSJWHv; answers D1 (each client billed as sold), D2 ("Call
//  the Coordinator to Pick" — the call that carries the travel), D3 (a report per call,
//  as each client requires); Q1–Q3 "Ok"; Q4 settled on 6 Dec ("advance claim on the
//  inspection call cannot be done" — so only two cases remain, below).
//
//  WHAT A VISIT IS. Nothing but a label that ties deputations together: every call keeps
//  its own deputation, report, invoice, client, credit and reporting rhythm. The visit is
//  used for exactly three things — the coordinator sees the calls side by side, the
//  engineer punches ONCE for all of them, and the journey is claimed ONCE.
//
//  REUSE GATE. Existing: one deputation per call (jobs.call_id); a note about other
//  waiting calls of the same client (pending_allocation_siblings()); the day limit of
//  calls and hours per engineer (inspector_day_fits()). Why they cannot be extended: a
//  note cannot be ticked, sees only one client, and nothing records that two deputations
//  belong to one journey. The exact gap: a tie between deputations and which of them
//  carries the travel. Added: TWO columns on jobs (visit_code, visit_travel) — no table,
//  no status, no permission. Whoever may allocate a call may tie or untie it.
//
//  TRAVEL (owner, D2 + 6 Dec). Exactly one deputation of a visit carries the journey.
//    · It is cancelled or taken out → one call left: the travel moves to it by itself;
//      several left: the coordinator picks (asked on the visit box and in pending tasks).
//    · Whether a client is charged for the journey follows THAT call's own order
//      (its chargeable heads) — if it does not pay travel, the journey is our cost there.
//  An expense can only be added on a day already worked and closed, so nothing is ever
//  claimed in advance and there is no "claimed before the cancellation" case.
// ============================================================================

function visit_migrate() {
    static $done = false; if ($done || !function_exists('ensure_column')) return; $done = true;
    ensure_column('jobs', 'visit_code', "VARCHAR(20) DEFAULT ''");
    ensure_column('jobs', 'visit_travel', 'INT DEFAULT 0');
}
function visit_next_code() {
    visit_migrate();
    $max = 0;
    foreach (ops_all("SELECT DISTINCT visit_code FROM jobs WHERE COALESCE(visit_code,'')<>''") ?: [] as $r)
        if (preg_match('/(\d+)$/', (string)$r['visit_code'], $m)) $max = max($max, (int)$m[1]);
    return 'V-' . str_pad((string)($max + 1), 4, '0', STR_PAD_LEFT);
}
//  Is this deputation still part of the work? (Not cancelled.)
function visit_job_live($j) { return strtoupper((string)($j['stage'] ?? '')) !== 'CANCELLED'; }
function visit_who_may($job = null) {
    if (function_exists('is_master') && is_master()) return true;
    if (!(function_exists('job_allocate_role_can') && job_allocate_role_can())) return false;
    return !$job || scope_allows($job['executing_office_id'] ?? null, $job['sbu'] ?? null);
}
//  The deputations of a visit, with their call and client, oldest first.
function visit_jobs($code) {
    visit_migrate(); $code = trim((string)$code); if ($code === '') return [];
    return ops_all("SELECT j.*, c.call_code, c.vendor_id, c.client_id, c.site_address_id, bp.display_name client_disp, bp.legal_name client_name, i.name inspector_name
                      FROM jobs j LEFT JOIN calls c ON c.id=j.call_id LEFT JOIN business_partners bp ON bp.id=c.client_id LEFT JOIN inspectors i ON i.id=j.inspector_id
                     WHERE j.visit_code=? ORDER BY j.id", [$code]) ?: [];
}
function visit_dates($row) {
    $d = array_values(array_filter(array_map(fn($x) => substr(trim($x), 0, 10), explode(',', (string)($row['inspection_dates'] ?? '')))));
    if (!$d) foreach (['scheduled_date', 'inspection_start_date', 'inspection_required_date'] as $k) { $v = substr((string)($row[$k] ?? ''), 0, 10); if ($v !== '') { $d = [$v]; break; } }
    return $d;
}
//  "This column equals N, where an empty column counts as none" — written so the database compares
//  numbers with numbers (an expression compared with a bound value is text on SQLite, and 0 ≠ '0').
function visit_eq($col, $n, array &$params) {
    $n = (int)$n;
    if ($n <= 0) return "($col IS NULL OR $col=0)";
    $params[] = $n; return "$col=?";
}
//  The travel rule, applied: exactly one live deputation carries the journey; with one
//  live deputation left it is that one; with several and none marked, nobody (the
//  coordinator is asked). A visit left with a single deputation is no longer a visit.
//  A member that no longer matches the visit: another engineer than the call it is measured
//  against, or no day in common with it. Returns [job, why] pairs. The measure is the live
//  call that carries the travel, else the first live call.
function visit_misfits(array $jobs) {
    $live = array_values(array_filter($jobs, 'visit_job_live')); if (count($live) < 2) return [];
    $ref = $live[0]; foreach ($live as $j) if (!empty($j['visit_travel'])) { $ref = $j; break; }
    $refDays = visit_dates($ref); $out = [];
    foreach ($live as $j) {
        if ((int)$j['id'] === (int)$ref['id']) continue;
        if ((int)$j['inspector_id'] !== (int)$ref['inspector_id']) $out[] = [$j, 'its ' . Tl('engineer') . ' is no longer the one doing the visit'];
        elseif ($refDays && !array_intersect($refDays, visit_dates($j))) $out[] = [$j, 'it no longer shares a day with the visit'];
    }
    return $out;
}
function visit_tidy($code) {
    $jobs = visit_jobs($code); if (!$jobs) return;
    $pdo = db();
    //  A combined visit is one engineer on a shared day. A call whose engineer or dates were
    //  changed afterwards (Change engineer, Change dates …) is an ordinary call again — it
    //  leaves the visit by itself, with the reason in History; it can be linked again.
    $gone = visit_misfits($jobs);
    foreach ($gone as [$j, $why]) {
        $pdo->prepare("UPDATE jobs SET visit_code='', visit_travel=0 WHERE id=?")->execute([(int)$j['id']]);
        if (function_exists('act_log')) { try { act_log('JOB', (int)$j['id'], 'SYSTEM', 'Taken out of combined visit ' . $code . ' — ' . $why . '. Link it again if it still belongs.', ['auto' => 1]); } catch (Throwable $e) {} }
    }
    if ($gone) { $jobs = visit_jobs($code); if (!$jobs) return; }
    if (count($jobs) === 1) { $pdo->prepare("UPDATE jobs SET visit_code='', visit_travel=0 WHERE id=?")->execute([(int)$jobs[0]['id']]); return; }
    $live = array_values(array_filter($jobs, 'visit_job_live'));
    $marked = array_values(array_filter($live, fn($j) => !empty($j['visit_travel'])));
    foreach ($jobs as $j) if (!empty($j['visit_travel']) && (!visit_job_live($j) || ($marked && (int)$j['id'] !== (int)$marked[0]['id'])))
        $pdo->prepare("UPDATE jobs SET visit_travel=0 WHERE id=?")->execute([(int)$j['id']]);
    if (!$marked && count($live) === 1) {
        $pdo->prepare("UPDATE jobs SET visit_travel=1 WHERE id=?")->execute([(int)$live[0]['id']]);
        if (function_exists('act_log')) { try { act_log('JOB', (int)$live[0]['id'], 'SYSTEM', 'Combined visit ' . $code . ': the travel moved here — it is the only ' . Tl('call') . ' left on the visit', ['auto' => 1]); } catch (Throwable $e) {} }
    }
}
//  Everything a screen needs about one deputation's visit; null when it is in none.
function visit_info($job) {
    visit_migrate();
    $code = trim((string)($job['visit_code'] ?? '')); if ($code === '') return null;
    $jobs = visit_jobs($code); if (count($jobs) < 2) return null;
    if (visit_misfits($jobs)) {      // an engineer or a date changed since it was combined
        visit_tidy($code); $jobs = visit_jobs($code);
        if (count($jobs) < 2 || !in_array((int)($job['id'] ?? 0), array_map(fn($j) => (int)$j['id'], $jobs), true)) return null;
    }
    $live = array_values(array_filter($jobs, 'visit_job_live'));
    //  One live call left (the others cancelled): to the people using it this is an ordinary
    //  single call again — no visit box, no pick. Its number stays on the record for History.
    if (count($live) < 2) return null;
    $travel = null; foreach ($live as $j) if (!empty($j['visit_travel'])) { $travel = $j; break; }
    return ['code' => $code, 'jobs' => $jobs, 'live' => $live, 'travel' => $travel, 'needs_pick' => !$travel && count($live) > 1];
}
//  Tie deputations into one visit: the same engineer, the same vendor site and executing
//  office, and at least one common day. Returns [code, ''] or ['', why not].
function visit_link(array $jobIds, $travelJobId = 0) {
    visit_migrate();
    $ids = array_values(array_unique(array_filter(array_map('intval', $jobIds))));
    if (count($ids) < 2) return ['', 'Pick at least two ' . Tlp('job') . ' to combine.'];
    $jobs = [];
    foreach ($ids as $id) {
        $j = ops_one("SELECT j.*, c.vendor_id, c.site_address_id, c.call_code FROM jobs j LEFT JOIN calls c ON c.id=j.call_id WHERE j.id=?", [$id]);
        if (!$j) return ['', 'One of those ' . Tlp('job') . ' no longer exists.'];
        if (!visit_who_may($j)) return ['', 'You cannot change ' . $j['job_code'] . ' — it is outside your office.'];
        if (!visit_job_live($j) || !empty($j['closed_flag'])) return ['', $j['job_code'] . ' is closed or cancelled — it cannot be added to a visit.'];
        $jobs[] = $j;
    }
    $a = $jobs[0]; $codes = array_values(array_unique(array_filter(array_map(fn($j) => (string)$j['visit_code'], $jobs))));
    if (count($codes) > 1) return ['', 'Those ' . Tlp('job') . ' are already on two different visits (' . implode(', ', $codes) . '). Take one out first.'];
    $common = visit_dates($a);
    foreach ($jobs as $j) {
        if (!(int)$a['vendor_id'] || (int)$j['vendor_id'] !== (int)$a['vendor_id']) return ['', 'A combined visit is for ' . Tlp('call') . ' at the SAME ' . Tl('vendor') . ' — ' . $j['job_code'] . ' is at another one.'];
        if ((int)($j['site_address_id'] ?? 0) !== (int)($a['site_address_id'] ?? 0)) return ['', $j['job_code'] . ' is at another site of that ' . Tl('vendor') . ' — a combined visit is one site.'];
        if ((int)$j['executing_office_id'] !== (int)$a['executing_office_id']) return ['', $j['job_code'] . ' is carried out by another ' . Tl('office') . '.'];
        if (!(int)$j['inspector_id'] || (int)$j['inspector_id'] !== (int)$a['inspector_id']) return ['', 'A combined visit is ONE ' . Tl('engineer') . ' — ' . $j['job_code'] . ' has another one (or none). Use Change engineer first.'];
        $common = array_values(array_intersect($common, visit_dates($j)));
    }
    if (!$common) return ['', 'Those ' . Tlp('job') . ' have no day in common — a combined visit shares at least one day.'];
    $code = $codes[0] ?? visit_next_code();
    $pdo = db();
    foreach ($jobs as $j) if ((string)$j['visit_code'] !== $code) {
        $pdo->prepare("UPDATE jobs SET visit_code=?, visit_travel=0 WHERE id=?")->execute([$code, (int)$j['id']]);
        if (function_exists('act_log')) { try { act_log('JOB', (int)$j['id'], 'SYSTEM', 'Added to combined visit ' . $code . ' by ' . user_name(current_user()), ['auto' => 1]); } catch (Throwable $e) {} }
    }
    $all = visit_jobs($code); $has = false; foreach ($all as $j) if (!empty($j['visit_travel']) && visit_job_live($j)) $has = true;
    if (!$has) {
        $t = (int)$travelJobId; if (!$t || !in_array($t, array_map(fn($j) => (int)$j['id'], $all), true)) $t = (int)$all[0]['id'];
        $pdo->prepare("UPDATE jobs SET visit_travel=CASE WHEN id=? THEN 1 ELSE 0 END WHERE visit_code=?")->execute([$t, $code]);
    }
    visit_tidy($code);
    return [$code, ''];
}
//  Take one deputation out of its visit.
function visit_unlink($jobId) {
    visit_migrate();
    $j = ops_one("SELECT * FROM jobs WHERE id=?", [(int)$jobId]); if (!$j || trim((string)$j['visit_code']) === '') return 'It is not on a combined visit.';
    if (!visit_who_may($j)) return 'You cannot change this ' . Tl('job') . ' — it is outside your office.';
    $code = (string)$j['visit_code'];
    db()->prepare("UPDATE jobs SET visit_code='', visit_travel=0 WHERE id=?")->execute([(int)$jobId]);
    if (function_exists('act_log')) { try { act_log('JOB', (int)$jobId, 'SYSTEM', 'Taken out of combined visit ' . $code . ' by ' . user_name(current_user()), ['auto' => 1]); } catch (Throwable $e) {} }
    visit_tidy($code);
    return '';
}
//  D2: the coordinator picks the call that carries the travel.
function visit_set_travel($code, $jobId) {
    visit_migrate();
    $jobs = visit_jobs($code); $pick = null; foreach ($jobs as $j) if ((int)$j['id'] === (int)$jobId) $pick = $j;
    if (!$pick) return 'That ' . Tl('job') . ' is not on this visit.';
    if (!visit_who_may($pick)) return 'You cannot change this visit — it is outside your office.';
    if (!visit_job_live($pick)) return $pick['job_code'] . ' is cancelled — pick another ' . Tl('call') . ' for the travel.';
    //  A journey already claimed stays where it was claimed (nothing is rewritten, nothing claimed twice).
    foreach ($jobs as $j) if (!empty($j['visit_travel']) && (int)$j['id'] !== (int)$jobId && visit_travel_claimed((int)$j['id']))
        return 'The journey is already claimed on ' . $j['job_code'] . ' — it stays there.';
    db()->prepare("UPDATE jobs SET visit_travel=CASE WHEN id=? THEN 1 ELSE 0 END WHERE visit_code=?")->execute([(int)$jobId, $code]);
    if (function_exists('act_log')) { try { act_log('JOB', (int)$jobId, 'SYSTEM', 'Combined visit ' . $code . ': the travel is claimed on this ' . Tl('call') . ' — picked by ' . user_name(current_user()), ['auto' => 1]); } catch (Throwable $e) {} }
    return '';
}
function visit_travel_claimed($jobId) {
    try { return (int)ops_val("SELECT COUNT(*) FROM voucher_entries WHERE job_id=? AND (head_code IN ('KMTRAVEL','TRAVEL') OR COALESCE(km,0)>0) AND COALESCE(row_total,0)>0", [(int)$jobId]) > 0; }
    catch (Throwable $e) { return false; }
}
//  The journey is claimed once: '' when this deputation may carry a travel line, else why not.
//  Who works this deputation on that day: the day's own engineer where the day plan names one
//  (a reliever for some days), else the deputation's engineer.
function visit_worker_on($job, $date) {
    try { $r = ops_one("SELECT inspector_id FROM job_visits WHERE job_id=? AND substr(visit_date,1,10)=? AND COALESCE(inspector_id,0)>0 ORDER BY id LIMIT 1", [(int)$job['id'], substr((string)$date, 0, 10)]);
          if ($r) return (int)$r['inspector_id']; } catch (Throwable $e) {}
    return (int)($job['inspector_id'] ?? 0);
}
function visit_travel_block($job, $date = '', $insId = 0) {
    $v = visit_info($job); if (!$v) return '';
    $date = substr((string)$date, 0, 10);
    if ($date !== '') {
        //  Day by day: only the calls of the visit worked on THAT day BY THE SAME PERSON share its
        //  journey (a reliever who came for one call made his own journey).
        $me = (int)$insId ?: visit_worker_on($job, $date);
        $that = array_values(array_filter($v['live'], fn($j) => in_array($date, visit_dates($j), true) && visit_worker_on($j, $date) === $me));
        $mineThatDay = false; foreach ($that as $j) if ((int)$j['id'] === (int)$job['id']) $mineThatDay = true;
        if (!$mineThatDay || count($that) < 2) return '';                   // the only call of the visit that day: its own journey
        $car = null; foreach ($that as $j) if (!empty($j['visit_travel'])) { $car = $j; break; }
        if (!$car && $v['travel']) $car = $that[0];                         // the travel call is not there that day: the first call that is
        if ($car) return (int)$car['id'] === (int)$job['id'] ? ''
            : 'The journey for combined visit ' . $v['code'] . ' is claimed once, on ' . $car['job_code'] . ' (' . $car['call_code'] . '). Leave the travel empty here.';
        return 'The coordinator has not picked which ' . Tl('call') . ' of combined visit ' . $v['code'] . ' carries the travel yet. Ask them, then claim the journey there.';
    }
    if (!empty($job['visit_travel'])) return '';
    if ($v['travel']) return 'The journey for combined visit ' . $v['code'] . ' is claimed once, on ' . $v['travel']['job_code'] . ' (' . $v['travel']['call_code'] . '). Leave the travel empty here.';
    return 'The coordinator has not picked which ' . Tl('call') . ' of combined visit ' . $v['code'] . ' carries the travel yet. Ask them, then claim the journey there.';
}

//  ---- Allocation: the other calls at this vendor (picture, section 1; Q1) ----------------------
//  Calls at the same vendor site and executing office, not closed or cancelled, with no live
//  deputation yet. 'same' = shares a day with $dates (tickable); 'other' = shown only, with the
//  reason in '_why' (another day · no unit rate yet).
function visit_candidates($call, array $dates) {
    visit_migrate();
    $vendor = (int)($call['vendor_id'] ?? 0); if (!$vendor) return ['same' => [], 'other' => []];
    $exe = (int)($call['executing_office_id'] ?? 0);
    $p = [$vendor, (int)($call['id'] ?? 0)];
    $siteQ = visit_eq('c.site_address_id', (int)($call['site_address_id'] ?? 0), $p);
    $exeQ  = visit_eq('c.executing_office_id', $exe, $p);
    $rows = ops_all("SELECT c.*, bp.display_name client_disp, bp.legal_name client_name FROM calls c LEFT JOIN business_partners bp ON bp.id=c.client_id
                      WHERE c.vendor_id=? AND c.id<>? AND $siteQ AND $exeQ
                        AND UPPER(COALESCE(c.status,'')) NOT IN ('CLOSED','CANCELLED','DELETED')
                        AND NOT EXISTS (SELECT 1 FROM jobs j WHERE j.call_id=c.id AND COALESCE(j.stage,'')<>'CANCELLED')
                      ORDER BY c.inspection_required_date, c.id LIMIT 40", $p) ?: [];
    $out = ['same' => [], 'other' => []];
    foreach ($rows as $c) {
        if (function_exists('scope_allows') && !scope_allows($c['executing_office_id'] ?? null, $c['sbu'] ?? null)) continue;
        $cd = function_exists('sched_resolve') ? (array)(sched_resolve($c, $exe ?: null, null, (int)($c['client_id'] ?? 0) ?: null)['dates'] ?? []) : [];
        if (!$cd) $cd = visit_dates($c);
        $c['_dates'] = $cd; $c['_client'] = (string)(($c['client_disp'] ?: $c['client_name']) ?: '—');
        //  Not tickable, with the reason shown: another day, or a call the allocation form itself
        //  would turn away (worth nothing until its unit rate is typed — owner, 29 Nov 2026).
        $why = !array_intersect($cd, $dates) ? 'another day' : ((function_exists('call_value_missing') && call_value_missing($c)) ? 'no unit rate yet' : '');
        $c['_why'] = $why;
        $out[$why === '' ? 'same' : 'other'][] = $c;
    }
    return $out;
}
//  Deputations already allocated separately that could be tied to this one (the same engineer,
//  vendor site, office and a common day; not on a visit yet or on this one's).
function visit_link_candidates($job) {
    visit_migrate();
    $call = ops_one("SELECT * FROM calls WHERE id=?", [(int)($job['call_id'] ?? 0)]); if (!$call || !(int)($call['vendor_id'] ?? 0) || !(int)($job['inspector_id'] ?? 0)) return [];
    if (!empty($job['closed_flag']) || !visit_job_live($job)) return [];
    $p = [(int)$call['vendor_id']];
    $siteQ = visit_eq('c.site_address_id', (int)($call['site_address_id'] ?? 0), $p);
    $p[] = (int)$job['id']; $p[] = (int)$job['inspector_id'];
    $exeQ = visit_eq('j.executing_office_id', (int)($job['executing_office_id'] ?? 0), $p);
    $p[] = (string)($job['visit_code'] ?? '') ?: '-';
    $rows = ops_all("SELECT j.*, c.call_code, bp.display_name client_disp, bp.legal_name client_name FROM jobs j JOIN calls c ON c.id=j.call_id LEFT JOIN business_partners bp ON bp.id=c.client_id
                      WHERE c.vendor_id=? AND $siteQ AND j.id<>? AND j.inspector_id=? AND $exeQ
                        AND (j.closed_flag IS NULL OR j.closed_flag=0) AND COALESCE(j.stage,'')<>'CANCELLED' AND (j.extra_of_job_id IS NULL OR j.extra_of_job_id=0)
                        AND (COALESCE(j.visit_code,'')='' OR j.visit_code<>?)", $p) ?: [];
    $mine = visit_dates($job); $out = [];
    foreach ($rows as $r) if (array_intersect($mine, visit_dates($r))) $out[] = $r;
    return $out;
}

//  ---- The guided allocation: one call after another, the engineer already chosen ---------------
//  Each call goes through the SAME allocation form and every one of its checks (discipline,
//  the day's hours, competence, credit, contract …); nothing is created behind the form.
function visit_queue() { return (isset($_SESSION['visit_queue']) && is_array($_SESSION['visit_queue'])) ? $_SESSION['visit_queue'] : null; }
function visit_queue_clear() { unset($_SESSION['visit_queue']); }
//  Called right after a NEW deputation is saved. Returns where to go next ('' = the usual page).
function visit_after_allocate($jobId, $call, array $post) {
    visit_migrate();
    $job = ops_one("SELECT * FROM jobs WHERE id=?", [(int)$jobId]); if (!$job) return '';
    $q = visit_queue();
    //  (a) this save was a step of a visit being put together
    if ($q && (int)($post['visit_step'] ?? 0) === 1 && in_array((int)$call['id'], array_map('intval', $q['calls']), true)) {
        [$code, $err] = visit_link(array_merge(array_map('intval', $q['jobs']), [(int)$jobId]), (int)$q['jobs'][0]);
        if ($err !== '') { flash('Allocated, but not added to the combined visit: ' . $err, 'warning'); }
        else { $q['code'] = $code; $q['jobs'][] = (int)$jobId; }
        $q['calls'] = array_values(array_diff(array_map('intval', $q['calls']), [(int)$call['id']]));
        return visit_queue_next($q);
    }
    //  (b) the first call of a new visit: other calls were ticked on its form
    $ticked = array_values(array_unique(array_filter(array_map('intval', (array)($post['visit_calls'] ?? [])))));
    if (!$ticked || !(int)$job['inspector_id']) return '';
    $ok = array_map(fn($c) => (int)$c['id'], visit_candidates($call, visit_dates($job))['same']);
    $ticked = array_values(array_intersect($ticked, $ok));
    if (!$ticked) return '';
    return visit_queue_next(['code' => '', 'jobs' => [(int)$jobId], 'calls' => $ticked, 'inspector' => (int)$job['inspector_id'], 'total' => count($ticked) + 1]);
}
function visit_queue_next(array $q) {
    if (!$q['calls']) {
        visit_queue_clear();
        $n = count($q['jobs']);
        if ($n > 1 && $q['code'] !== '') flash('Combined visit ' . $q['code'] . ' — ' . $n . ' ' . Tlp('call') . ' allocated together. The travel is claimed on the first one; change it on the visit box if needed.');
        return '/job?id=' . (int)$q['jobs'][0] . '#visit';
    }
    $_SESSION['visit_queue'] = $q;
    return '/job-new?call=' . (int)$q['calls'][0] . '&inspector=' . (int)$q['inspector'] . '&visit=1';
}
//  The banner on the allocation form while a visit is being put together (null otherwise).
function visit_queue_for_call($callId) {
    $q = visit_queue(); if (!$q || empty($_GET['visit']) && empty($_POST['visit_step'])) return null;
    if (!in_array((int)$callId, array_map('intval', $q['calls']), true)) return null;
    $first = ops_one("SELECT j.job_code, c.call_code, i.name FROM jobs j LEFT JOIN calls c ON c.id=j.call_id LEFT JOIN inspectors i ON i.id=j.inspector_id WHERE j.id=?", [(int)$q['jobs'][0]]) ?: [];
    return ['n' => count($q['jobs']) + 1, 'total' => (int)$q['total'], 'left' => count($q['calls']) - 1, 'engineer' => (string)($first['name'] ?? ''), 'first' => (string)($first['call_code'] ?? '')];
}

//  ---- One punch for the whole visit (picture, section 3; Q2) ---------------------------------
//  The arrival / departure just recorded on one deputation is recorded on the other deputations
//  of the same visit that have today as a working day for this engineer — the same time and
//  place, no second tap. Each deputation keeps its own record, so its own rules still hold.
//  $srcId: the punch to copy (default: the newest of that kind on the call). A missed punch a
//  manager accepted later is copied the same way, for its own day.
function visit_punch_fanout($jobId, $inspectorId, $kind, $srcId = 0) {
    visit_migrate();
    if (!in_array($kind, ['ENTRY', 'EXIT'], true) || !(int)$inspectorId) return 0;
    $job = ops_one("SELECT * FROM jobs WHERE id=?", [(int)$jobId]); $v = $job ? visit_info($job) : null; if (!$v) return 0;
    $src = (int)$srcId > 0
        ? ops_one("SELECT * FROM site_visits WHERE id=? AND job_id=? AND inspector_id=? AND kind=?", [(int)$srcId, (int)$jobId, (int)$inspectorId, $kind])
        : ops_one("SELECT * FROM site_visits WHERE job_id=? AND inspector_id=? AND kind=? ORDER BY id DESC LIMIT 1", [(int)$jobId, (int)$inspectorId, $kind]);
    if (!$src) return 0;
    $n = 0; $today = substr((string)$src['at'], 0, 10) ?: date('Y-m-d');      // the punch's own day
    foreach ($v['live'] as $s) {
        if ((int)$s['id'] === (int)$jobId || !empty($s['closed_flag'])) continue;
        $on = (int)$s['inspector_id'] === (int)$inspectorId;
        if (!$on) { try { $on = (int)ops_val("SELECT COUNT(*) FROM job_visits WHERE job_id=? AND inspector_id=?", [(int)$s['id'], (int)$inspectorId]) > 0; } catch (Throwable $e) {} }
        if (!$on) continue;
        if (function_exists('site_checkin_day_block') && site_checkin_day_block($s, (int)$inspectorId, $today) !== '') continue;      // not its day
        $st = punch_state((int)$s['id'], (int)$inspectorId, $today);
        if (($kind === 'ENTRY' && $st['in']) || ($kind === 'EXIT' && (!$st['in'] || $st['out']))) continue;
        db()->prepare("INSERT INTO site_visits (job_id,inspector_id,kind,lat,lon,accuracy,device_at,at,clock_skew,flags,note,by_user,ip,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
            ->execute([(int)$s['id'], (int)$inspectorId, $kind, $src['lat'], $src['lon'], $src['accuracy'], (string)$src['device_at'], (string)$src['at'], (int)$src['clock_skew'],
                       trim((string)$src['flags'] . ',VISIT', ','), 'One punch for combined visit ' . $v['code'] . ' — recorded on ' . $job['job_code'], (string)$src['by_user'], (string)($src['ip'] ?? ''), date('c')]);
        $n++;
    }
    return $n;
}

//  ---- What the screens show ------------------------------------------------------------------
//  [call_id => ['code','n']] for the Call register, in one read.
function visit_call_map() {
    visit_migrate(); $out = []; $cnt = [];
    foreach (ops_all("SELECT call_id, visit_code FROM jobs WHERE COALESCE(visit_code,'')<>''") ?: [] as $r) { $cnt[$r['visit_code']] = ($cnt[$r['visit_code']] ?? 0) + 1; $out[(int)$r['call_id']] = (string)$r['visit_code']; }
    foreach ($out as $cid => $code) $out[$cid] = ['code' => $code, 'n' => $cnt[$code]];
    return array_filter($out, fn($x) => $x['n'] > 1);
}
//  A small label for a deputation that is on a visit — for the engineer's cards and lists.
function visit_pill($job) {
    $code = trim((string)($job['visit_code'] ?? '')); if ($code === '') return '';
    static $n = []; if (!isset($n[$code])) $n[$code] = count(array_filter(visit_jobs($code), 'visit_job_live'));
    if ($n[$code] < 2) return '';
    return '<span class="pill p-ok" style="font-size:11px" title="One arrival and departure counts for every ' . htmlspecialchars(Tl('call'), ENT_QUOTES) . ' of this visit">🔗 ' . htmlspecialchars($code, ENT_QUOTES) . ' · ' . $n[$code] . ' ' . htmlspecialchars(Tlp('call'), ENT_QUOTES) . ' · one punch</span>';
}
//  Visits whose travel the signed-in coordinator still has to pick.
function visit_travel_to_pick() {
    visit_migrate(); $out = [];
    if (!visit_who_may()) return $out;
    foreach (ops_all("SELECT DISTINCT visit_code FROM jobs WHERE COALESCE(visit_code,'')<>'' AND COALESCE(closed_flag,0)=0") ?: [] as $r) {
        $jobs = visit_jobs($r['visit_code']); if (!$jobs) continue;
        $v = visit_info($jobs[0]); if (!$v || !$v['needs_pick']) continue;
        foreach ($v['live'] as $j) if (visit_who_may($j)) { $out[] = ['code' => $v['code'], 'job_id' => (int)$j['id'], 'job_code' => $j['job_code']]; break; }
    }
    return $out;
}
//  The visit box on a deputation (and on its call): the calls side by side, who carries the
//  travel, add / take out. Returns '' when there is nothing to show.
function visit_box($job, $back = 'job') {
    visit_migrate();
    if (!$job || (function_exists('is_field_inspector') && is_field_inspector())) return '';
    $e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES);
    $v = visit_info($job); $may = visit_who_may($job);
    $cands = $may ? visit_link_candidates($job) : [];
    if (!$v && !$cands) return '';
    $hid = '<input type="hidden" name="back" value="' . $e($back) . '"><input type="hidden" name="job_id" value="' . (int)$job['id'] . '">';
    $h = '<div class="panel visit-box" id="visit">';
    if ($v) {
        $day = visit_dates($job);
        $h .= '<div class="dc-head"><div><h3 style="margin:0">🔗 Combined visit ' . $e($v['code']) . '</h3><div class="muted dc-sub">' . count($v['live']) . ' ' . $e(Tlp('call')) . ' at one ' . $e(Tl('vendor'))
            . ' · one ' . $e(Tl('engineer')) . ', one arrival and departure, the journey claimed once. Each ' . $e(Tl('call')) . ' keeps its own report and invoice.</div></div></div>';
        if ($v['needs_pick']) $h .= '<div class="msg msg-warning" style="margin:8px 0">The ' . $e(Tl('call')) . ' that carried the travel is no longer on this visit. <b>Pick which ' . $e(Tl('call')) . ' the journey is claimed on.</b></div>';
        $h .= '<div class="dt-scroll"><table class="dt"><thead><tr><th>' . $e(T('call')) . '</th><th>' . $e(T('job')) . '</th><th>' . $e(T('client')) . '</th><th>Days</th><th class="num">Hours a day</th><th>Travel</th>' . ($may ? '<th></th>' : '') . '</tr></thead><tbody>';
        foreach ($v['jobs'] as $j) {
            $live = visit_job_live($j); $d = visit_dates($j); $canOpen = scope_allows($j['executing_office_id'] ?? null, $j['sbu'] ?? null);
            $h .= '<tr' . ($live ? '' : ' style="opacity:.55"') . '><td><a href="/call?id=' . (int)$j['call_id'] . '"><b>' . $e($j['call_code']) . '</b></a></td>'
                . '<td>' . ($canOpen ? '<a href="/job?id=' . (int)$j['id'] . '">' . $e($j['job_code']) . '</a>' : $e($j['job_code'])) . ((int)$j['id'] === (int)$job['id'] ? ' <span class="muted">(this one)</span>' : '') . '</td>'
                . '<td>' . $e(($j['client_disp'] ?: $j['client_name']) ?: '—') . '</td>'
                . '<td>' . ($d ? $e(fdate($d[0])) . (count($d) > 1 ? ' – ' . $e(fdate(end($d))) : '') : '—') . '</td>'
                . '<td class="num">' . ((float)($j['day_hours'] ?? 0) > 0 ? $e(rtrim(rtrim(number_format((float)$j['day_hours'], 1), '0'), '.')) . ' h' : '<span class="muted">whole day</span>') . '</td><td>';
            if (!$live) $h .= '<span class="pill p-mut">Cancelled</span>';
            elseif (!empty($j['visit_travel'])) $h .= '<span class="pill p-ok">Travel is claimed here</span>';
            elseif ($may) $h .= '<form method="post" action="/visit" style="margin:0">' . $hid . '<input type="hidden" name="act" value="travel"><input type="hidden" name="pick" value="' . (int)$j['id'] . '"><button class="btn small secondary" type="submit">Claim travel here</button></form>';
            else $h .= '<span class="muted">' . ($v['travel'] ? 'on ' . $e($v['travel']['call_code']) : 'not picked yet') . '</span>';
            $h .= '</td>';
            if ($may) $h .= '<td>' . ($live ? '<form method="post" action="/visit" style="margin:0">' . $hid . '<input type="hidden" name="act" value="out"><input type="hidden" name="pick" value="' . (int)$j['id'] . '"><button class="btn small secondary" type="submit">Take out</button></form>' : '') . '</td>';
            $h .= '</tr>';
        }
        $h .= '</tbody></table></div>';
    }
    if ($cands) {
        $h .= '<form method="post" action="/visit" style="margin-top:' . ($v ? '12' : '0') . 'px">' . $hid . '<input type="hidden" name="act" value="link">'
            . '<h3 style="margin:0 0 4px;font-size:15px">' . ($v ? 'Add another ' . $e(Tl('call')) . ' to this visit' : '🔗 Link as one visit') . '</h3>'
            . '<p class="muted" style="margin:0 0 8px;font-size:12.5px">' . $e(ucfirst(Tlp('job'))) . ' of the same ' . $e(Tl('engineer')) . ' at this ' . $e(Tl('vendor')) . ' on a day this one shares. One arrival and departure will count for all; the journey is claimed once.</p>';
        foreach ($cands as $c) { $d = visit_dates($c);
            $h .= '<label class="visit-chk"><input type="checkbox" name="jobs[]" value="' . (int)$c['id'] . '"> <span><b>' . $e($c['call_code']) . '</b> · ' . $e($c['job_code']) . ' <small class="muted">' . $e(($c['client_disp'] ?: $c['client_name']) ?: '—')
                . ($d ? ' · ' . $e(fdate($d[0])) . (count($d) > 1 ? ' – ' . $e(fdate(end($d))) : '') : '') . ((string)$c['visit_code'] !== '' ? ' · on ' . $e($c['visit_code']) : '') . '</small></span></label>'; }
        $h .= '<button class="btn small" type="submit" style="margin-top:8px">' . ($v ? 'Add to the visit' : 'Link as one visit') . '</button></form>';
    }
    return $h . '</div>';
}
//  The panel on the allocation form: the other calls at this vendor (tick the same-day ones).
function visit_form_panel($call, $job) {
    visit_migrate();
    if ($job || !$call) return '';
    $e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES);
    $q = visit_queue_for_call((int)$call['id']);
    if ($q) {
        return '<div class="ff ff-wide"><div class="msg msg-info visit-step"><input type="hidden" name="visit_step" value="1">'
             . '<b>🔗 Combined visit — ' . $e(Tl('call')) . ' ' . (int)$q['n'] . ' of ' . (int)$q['total'] . '.</b> ' . $e($q['engineer']) . ' is already chosen (the same ' . $e(Tl('engineer')) . ' as ' . $e($q['first']) . '). '
             . 'Type this ' . $e(Tl('call')) . '\'s hours and Save' . ($q['left'] > 0 ? ' — the next ' . $e(Tl('call')) . ' opens by itself.' : ' — it is the last one.')
             . ' <a class="btn small secondary" style="margin-left:6px" href="/visit?act=skip&amp;call=' . (int)$call['id'] . '">Leave this ' . $e(Tl('call')) . ' out</a></div></div>';
    }
    $dates = function_exists('sched_resolve') ? (array)(sched_resolve($call, ($call['executing_office_id'] ?? null) ?: null, null, (int)($call['client_id'] ?? 0) ?: null)['dates'] ?? []) : [];
    if (!$dates) $dates = visit_dates($call);
    $c = visit_candidates($call, $dates); if (!$c['same'] && !$c['other']) return '';
    $ticked = array_map('intval', (array)($_POST['visit_calls'] ?? []));
    $h = '<div class="ff ff-wide"><div class="visit-pick"><b>🔗 Other ' . $e(Tlp('call')) . ' at this ' . $e(Tl('vendor')) . '</b>'
       . '<p class="muted" style="margin:2px 0 8px;font-size:12.5px">Tick the ones the same ' . $e(Tl('engineer')) . ' should do on the same visit — any ' . $e(Tl('client')) . '. After you save this one, each ticked ' . $e(Tl('call')) . ' opens in turn with the ' . $e(Tl('engineer')) . ' already chosen; you type its hours and save. One arrival and departure counts for all, and the journey is claimed once.</p>';
    foreach ($c['same'] as $x) {
        $d = $x['_dates'];
        $h .= '<label class="visit-chk"><input type="checkbox" name="visit_calls[]" value="' . (int)$x['id'] . '"' . (in_array((int)$x['id'], $ticked, true) ? ' checked' : '') . '> <span><b>' . $e($x['call_code']) . '</b> <small class="muted">' . $e($x['_client'])
            . ($d ? ' · ' . $e(fdate($d[0])) . (count($d) > 1 ? ' – ' . $e(fdate(end($d))) : '') : '') . '</small></span></label>';
    }
    foreach ($c['other'] as $x) {
        $d = $x['_dates'];
        $h .= '<label class="visit-chk is-off"><input type="checkbox" disabled> <span><a href="/call?id=' . (int)$x['id'] . '"><b>' . $e($x['call_code']) . '</b></a> <small class="muted">' . $e($x['_client'])
            . ($d ? ' · ' . $e(fdate($d[0])) : '') . '</small> <span class="pill p-warn" style="font-size:11px">' . $e($x['_why'] ?? 'another day') . '</span></span></label>';
    }
    return $h . '</div></div>';
}

//  ---- POST /visit (travel · take out · link) and GET /visit?act=skip ---------------------------
function ops_visit($method) {
    visit_migrate();
    $act = (string)($_POST['act'] ?? $_GET['act'] ?? '');
    if ($act === 'skip') {
        $q = visit_queue(); $cid = (int)($_GET['call'] ?? 0);
        if ($q) { $q['calls'] = array_values(array_diff(array_map('intval', $q['calls']), [$cid])); $q['total'] = max(1, (int)$q['total'] - 1); redirect(visit_queue_next($q)); }
        redirect('/calls');
    }
    $job = ops_one("SELECT * FROM jobs WHERE id=?", [(int)($_POST['job_id'] ?? 0)]);
    if (!$job) { http_response_code(404); view('notfound'); return true; }
    ops_require(visit_who_may($job), 'Only the people who allocate this ' . Tl('job') . ' can change its combined visit.');
    $back = ((string)($_POST['back'] ?? '') === 'call' ? '/call?id=' . (int)$job['call_id'] : '/job?id=' . (int)$job['id']) . '#visit';
    if ($method !== 'POST') redirect($back);
    $err = ''; $ok = '';
    if ($act === 'travel') { $err = visit_set_travel((string)$job['visit_code'], (int)($_POST['pick'] ?? 0)); $ok = 'The journey of this visit is now claimed on that ' . Tl('call') . '.'; }
    elseif ($act === 'out') { $err = visit_unlink((int)($_POST['pick'] ?? 0)); $ok = 'Taken out of the visit. It keeps its own ' . Tl('engineer') . ', dates and report.';
        if ($err === '' && (int)($_POST['pick'] ?? 0) === (int)$job['id']) $back = '/job?id=' . (int)$job['id']; }
    elseif ($act === 'link') { [$code, $err] = visit_link(array_merge([(int)$job['id']], array_map('intval', (array)($_POST['jobs'] ?? [])))); $ok = 'Combined visit ' . $code . ' — one arrival and departure for all of them, the journey claimed once.'; }
    else $err = 'Unknown.';
    flash($err !== '' ? $err : $ok, $err !== '' ? 'error' : 'success');
    redirect($back);
    return true;
}
