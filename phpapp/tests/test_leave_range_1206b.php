<?php
// ============================================================================
//  Owner's decisions of 6 Dec 2026 ("All as recommended"):
//  D  Leave — the rest: mark a day kind for a From … To … range on Availability (in advance);
//     (d) leave on a day already allocated is saved and the executing office's coordinator sees
//     "JOB-… — <engineer> on leave on <date>, change the engineer" until it is sorted;
//     (e) a "Half day" is booked only up to the half-day hours from Settings.
//  G  (h) Finance's list "Contracts whose value may include GST" — nothing is changed by itself.
// ============================================================================
t_section('Owner 6 Dec (b) — leave for a range, leave on an allocated day, half day hours, contracts with GST');
$root = dirname(__DIR__); $src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$pdo = db(); $tag = 'lr' . getmypid();
$ids = ['ins' => [], 'job' => [], 'user' => [], 'pc' => [], 'po' => [], 'bp' => []];
if (function_exists('attend_migrate')) attend_migrate();
if (function_exists('contracts_migrate')) contracts_migrate();
$oldHalf = setting_get('half_day_hours', '');
t_as_admin();
try {
    // ---- the range ------------------------------------------------------------------
    $pdo->prepare("INSERT INTO inspectors (name, emp_code, status, staff_kind, team_role) VALUES (?,?,?,?,?)")->execute(["Ravi $tag", 'R' . $tag, 'ACTIVE', 'ASSET', 'FIELD']);
    $ravi = $ids['ins'][] = (int) $pdo->lastInsertId();
    $d1 = date('Y-m-d', strtotime('+30 day')); $d3 = date('Y-m-d', strtotime('+32 day'));
    $r = availability_mark_days($ravi, $d1, $d3, 'LEAVE', 'family function');
    t_eq($r['days'] ?? 0, 3, 'On leave for From … To … marks every day of the range in one go');
    t_eq((int) ops_val("SELECT COUNT(*) FROM inspector_day_status WHERE inspector_id=? AND status='LEAVE' AND day BETWEEN ? AND ?", [$ravi, $d1, $d3]), 3, '… one mark a day, in advance');
    t_ok(inspector_leave_on($ravi, date('Y-m-d', strtotime('+31 day'))) !== '', 'the middle day blocks booking like any leave day');
    availability_mark_days($ravi, $d1, $d3, 'TRAINING');
    t_eq((int) ops_val("SELECT COUNT(*) FROM inspector_day_status WHERE inspector_id=? AND status='TRAINING' AND day BETWEEN ? AND ?", [$ravi, $d1, $d3]), 3, 'the same for the other day kinds (Training here) — the old mark is replaced, not doubled');
    availability_mark_days($ravi, $d1, $d3, 'AVAILABLE');
    t_eq((int) ops_val("SELECT COUNT(*) FROM inspector_day_status WHERE inspector_id=? AND day BETWEEN ? AND ?", [$ravi, $d1, $d3]), 0, '"Available" over a range takes the marks off');
    t_ok(!empty(availability_mark_days($ravi, $d3, $d1, 'LEAVE')['error']), 'a To date before the From date is refused');
    t_ok(!empty(availability_mark_days($ravi, $d1, date('Y-m-d', strtotime('+500 day')), 'LEAVE')['error']), 'a range of more than a year (a typing slip) is refused');
    $wf = $src('lib/workforce.php'); $av = $src('views/ops/availability.php');
    t_ok(strpos($wf, 'availability_mark_days($id, $from, $to, $status, $note)') !== false && strpos($wf, 'if ($id && !availability_can_set($id))') !== false, 'the range goes through the same handler and the same "own office only" check');
    t_ok(strpos($av, 'id="av-sev-\' . $id') !== false /* owner, 7 Dec 2026: the box opens under each person */ && strpos($av, 'Save for these days') !== false && strpos($av, "availability_can_set(\$id)") !== false, 'Availability has the From … To … form, offering only people whose day you may set');

    // ---- (d) leave on a day already allocated ------------------------------------------
    $pdo->prepare("INSERT INTO jobs (job_code, inspector_id, engagement_type, scheduled_date, closed_flag, stage) VALUES (?,?,?,?,0,'ALLOCATED')")
        ->execute(["JOB-$tag", $ravi, 'SINGLE', $d1]);
    $job = $ids['job'][] = (int) $pdo->lastInsertId();
    t_eq(leave_allocation_clashes($ravi), [], 'no leave — no task');
    $r = availability_mark_days($ravi, $d1, $d1, 'LEAVE', '');
    t_eq((int) ops_val("SELECT COUNT(*) FROM inspector_day_status WHERE inspector_id=? AND day=? AND status='LEAVE'", [$ravi, $d1]), 1, 'leave on a day he is already allocated is SAVED');
    t_eq(count($r['clashes']), 1, '… and the allocation it falls on comes back to the person who marked it');
    $txt = $r['clashes'] ? leave_clash_text($r['clashes'][0]) : '';
    t_ok(strpos($txt, "JOB-$tag — Ravi $tag on leave on " . fdate($d1) . ', change the ' . Tl('engineer')) === 0, 'the words: "JOB-… — <engineer> on leave on <date>, change the engineer"');
    $mine = array_map(fn($c) => $c['job_id'], leave_clashes_for_me());
    t_ok(in_array($job, $mine, true), 'the coordinator of the executing office (here the Master Admin) sees it');
    $labels = array_map(fn($t) => html_entity_decode(strip_tags((string) $t['label'])), ops_pending_tasks());
    t_ok(count(array_filter($labels, fn($l) => strpos($l, "JOB-$tag") === 0)) === 1, '… in "Your pending tasks"');
    t_ok(strpos($src('views/ops/coord_home.php'), 'leave_clashes_for_me()') !== false, '… and on the Coordinator Home priorities');
    $pdo->prepare("INSERT INTO inspectors (name, emp_code, status, staff_kind, team_role) VALUES (?,?,?,?,?)")->execute(["Sita $tag", 'S' . $tag, 'ACTIVE', 'ASSET', 'FIELD']);
    $sita = $ids['ins'][] = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO job_visits (job_id, visit_date, inspector_id) VALUES (?,?,?)")->execute([$job, $d1, $sita]);
    t_eq(leave_allocation_clashes($ravi), [], 'gone once the engineer is changed for that day (Change engineer)');
    $pdo->prepare("DELETE FROM job_visits WHERE job_id=?")->execute([$job]);
    t_eq(count(leave_allocation_clashes($ravi)), 1, 'back if the change is undone …');
    availability_mark_days($ravi, $d1, $d1, 'AVAILABLE');
    t_eq(leave_allocation_clashes($ravi), [], '… and gone once the leave is taken off');
    $pdo->prepare("UPDATE jobs SET stage='CANCELLED' WHERE id=?")->execute([$job]);
    availability_mark_days($ravi, $d1, $d1, 'LEAVE');
    t_eq(leave_allocation_clashes($ravi), [], 'a cancelled deputation raises no task');
    availability_mark_days($ravi, $d1, $d1, 'AVAILABLE');

    // ---- (e) half day ---------------------------------------------------------------------
    setting_set('half_day_hours', 4);
    availability_mark_days($ravi, $d3, $d3, 'HALF_DAY');
    t_eq(inspector_day_fits($ravi, $d3, 4), '', 'a half day takes a booking up to the half-day hours (4 h in Settings)');
    t_ok(strpos(inspector_day_fits($ravi, $d3, 8), 'half day') !== false, '… a full day is refused');
    t_ok(strpos(inspector_day_fits($ravi, $d3, 6), 'at most 4 h') !== false, '… and so is anything over the half-day hours, saying how many are allowed');
    t_eq(inspector_busy_on($ravi, $d3, 0, 3), '', 'the allocation screen (hours known) treats a half day as a part day');
    setting_set('half_day_hours', 3);
    t_ok(inspector_day_fits($ravi, $d3, 4) !== '', 'the limit is the Settings value, not a fixed number (3 h now refuses 4 h)');
    $pdo->prepare("INSERT INTO users (username, password_hash, role, is_active, inspector_id, half_day_hours) VALUES (?,?,?,?,?,?)")->execute(["u$tag", 'x', 'INSPECTOR', 1, $ravi, 5]);
    $ids['user'][] = (int) $pdo->lastInsertId();
    t_eq(inspector_day_fits($ravi, $d3, 5), '', 'a person\'s own half-day hours (on his login) win over the company figure');
    t_eq(inspector_day_fits($ravi, date('Y-m-d', strtotime('+33 day')), 8), '', 'an ordinary day still holds the full day');

    // ---- G (h) contracts whose value may include GST --------------------------------------
    $pdo->prepare("INSERT INTO business_partners (legal_name, display_name) VALUES (?,?)")->execute(["Client $tag", "Client $tag"]);
    $bp = $ids['bp'][] = (int) $pdo->lastInsertId();
    $mkC = function ($no, $value) use ($pdo, $bp, &$ids) {
        $pdo->prepare("INSERT INTO partner_contracts (partner_id, contract_number, title, value, open_status) VALUES (?,?,?,?, 'OPEN')")->execute([$bp, $no, 'Test', $value]);
        return $ids['pc'][] = (int) $pdo->lastInsertId();
    };
    $mkPo = function ($cid, $no, $value, $base, $tax) use ($pdo, $bp, &$ids) {
        $pdo->prepare("INSERT INTO partner_purchase_orders (partner_id, contract_id, po_number, value) VALUES (?,?,?,?)")->execute([$bp, $cid, $no, $value]);
        $po = $ids['po'][] = (int) $pdo->lastInsertId();
        $pdo->prepare("INSERT INTO po_line_items (purchase_order_id, description, quantity, rate, gst_pct, base_amount, tax_amount, total_amount) VALUES (?,?,?,?,?,?,?,?)")
            ->execute([$po, 'Man-day', 10, $base / 10, $tax ? 18 : 0, $base, $tax, $base + $tax]);
        return $po;
    };
    $cGross = $mkC("C-G-$tag", 118000); $mkPo($cGross, "PO-G-$tag", 100000, 100000, 18000);   // contract = with GST
    $cPo    = $mkC("C-P-$tag", 100000); $mkPo($cPo, "PO-P-$tag", 118000, 100000, 18000);     // PO value = with GST
    $cOk    = $mkC("C-O-$tag", 100000); $mkPo($cOk, "PO-O-$tag", 100000, 100000, 18000);     // all before GST
    $cNoGst = $mkC("C-N-$tag", 50000);  $mkPo($cNoGst, "PO-N-$tag", 50000, 50000, 0);        // no GST at all
    $before = (float) ops_val("SELECT value FROM partner_contracts WHERE id=?", [$cGross]);
    $list = contracts_value_may_include_gst(); $got = array_column($list, null, 'id');
    t_ok(isset($got[$cGross]) && strpos(implode(' ', $got[$cGross]['why']), 'equals its orders') !== false, 'listed: the contract value equals its POs\' totals with GST');
    t_eq(isset($got[$cGross]) ? $got[$cGross]['before_gst'] : 0, 100000.0, '… with the value before GST beside it');
    t_ok(isset($got[$cPo]) && strpos(implode(' ', $got[$cPo]['why']), "PO-P-$tag") !== false, 'listed: a PO whose own value is its lines with GST');
    t_ok(!isset($got[$cOk]) && !isset($got[$cNoGst]), 'not listed: values already before GST, or no GST on the lines');
    t_eq((float) ops_val("SELECT value FROM partner_contracts WHERE id=?", [$cGross]), $before, 'nothing is changed automatically — correction is the normal amendment');
    $v = $src('views/ops/contracts_to_register.php');
    t_ok(strpos($v, 'Contracts whose value may include GST') !== false && strpos($v, 'id="gst"') !== false && strpos($v, 'Edit contract') !== false,
        'the list is on Accounts\' own contract screen (Contracts to register), pointing at Edit contract → amendment');
    t_ok(strpos($src('lib/opportunities.php'), "'gstRows' => function_exists('contracts_value_may_include_gst')") !== false, '… behind the same door and right (crm.contract.register)');
    $labels = array_map(fn($t) => (string) $t['label'], ops_pending_tasks());
    t_ok(in_array('contract whose value may include GST', $labels, true) || in_array('contracts whose value may include GST', $labels, true), 'Finance\'s pending tasks point at the list');

    // ---- docs and code agree -----------------------------------------------------------------
    $doc = $src('../docs/02-permission-matrix.md') . $src('../docs/03-object-lifecycles.md') . $src('../docs/04-flows/coordinator.md') . $src('../docs/04-flows/finance.md');
    t_ok(substr_count($doc, 'Owner, 6 Dec 2026 — leave for a range, half day, contracts with GST') >= 4, 'Docs and code agree (permission matrix, lifecycles, coordinator and finance flows)');
} finally {
    setting_set('half_day_hours', ($oldHalf === '' || $oldHalf === null) ? 4 : $oldHalf);
    foreach ($ids['po'] as $i) { $pdo->prepare("DELETE FROM po_line_items WHERE purchase_order_id=?")->execute([$i]); $pdo->prepare("DELETE FROM partner_purchase_orders WHERE id=?")->execute([$i]); }
    foreach ($ids['pc'] as $i) $pdo->prepare("DELETE FROM partner_contracts WHERE id=?")->execute([$i]);
    foreach ($ids['bp'] as $i) $pdo->prepare("DELETE FROM business_partners WHERE id=?")->execute([$i]);
    foreach ($ids['job'] as $i) { $pdo->prepare("DELETE FROM job_visits WHERE job_id=?")->execute([$i]); $pdo->prepare("DELETE FROM jobs WHERE id=?")->execute([$i]); }
    foreach ($ids['user'] as $i) $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$i]);
    foreach ($ids['ins'] as $i) { $pdo->prepare("DELETE FROM inspector_day_status WHERE inspector_id=?")->execute([$i]); $pdo->prepare("DELETE FROM inspectors WHERE id=?")->execute([$i]); }
    t_as_nobody();
}
