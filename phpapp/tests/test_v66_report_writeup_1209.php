<?php
// ============================================================================
//  RPT-07 (owner, 9 Dec 2026): "QAP when typed point wise shall create an inspection activity
//  write up accordingly below in the text box. We must have less text boxes."
//  · "✨ Write it up" turns the scope / QAP rows (or points typed in the box) into the
//    "Details of inspection carried out" paragraph — standard wording, AI when switched on.
//  · The inspection form shows two paragraph boxes; the three used now and then fold under
//    "+ More boxes" (the form designer's existing "Hidden by default" tick). Nothing deleted.
// ============================================================================
t_section('Write it up from the QAP points · fewer text boxes');
$root = dirname(__DIR__);
$pdo = db(); $tag = 'wu' . getmypid(); $prev = $_SESSION ?? [];
if (function_exists('idems_migrate')) idems_migrate();
$engine = $GLOBALS['__test_engine'] ?? 'sqlite';
$env = $engine === 'sqlite'
    ? 'DB_DRIVER=sqlite SQLITE_PATH=' . escapeshellarg((string) getenv('SQLITE_PATH'))
    : 'DB_DRIVER=mysql DB_HOST=' . escapeshellarg((string) getenv('DB_HOST')) . ' DB_NAME=' . escapeshellarg((string) getenv('DB_NAME'))
      . ' DB_USER=' . escapeshellarg((string) getenv('DB_USER')) . ' DB_PASS=' . escapeshellarg((string) getenv('DB_PASS'));
$drive = function ($uid, $route, $method, array $get, array $post, array $needles = []) use ($root, $env) {
    $cmd = $env . ' php ' . escapeshellarg($root . '/tests/_sales_route_worker.php') . ' ' . (int) $uid . ' ' . escapeshellarg($route)
         . ' ' . $method . ' ' . escapeshellarg(json_encode((object) $get)) . ' ' . escapeshellarg(json_encode((object) $post)) . ' ' . escapeshellarg(json_encode($needles));
    $raw = (string) shell_exec($cmd . ' 2>&1');
    foreach (array_reverse(explode("\n", trim($raw))) as $l) { $d = json_decode(trim($l), true); if (is_array($d)) return $d; }
    return ['flash' => [], 'done' => 'no-json', 'error' => substr($raw, 0, 300)];
};

// ---- 1. Standard wording from the scope / QAP rows ---------------------------------------
$rows = [
    ['itp / clause no.' => '4.1', 'sub-clause' => 'a', 'description of activity' => 'Visual inspection of welds', 'quantum of check' => '100%',
     'inspection type' => 'Witness', 'observation' => 'no visible defects found', 'disposition' => 'Accepted'],
    ['itp / clause no.' => '4.2', 'description of activity' => 'Dimensional check', 'quantum of check' => '10% random',
     'inspection type' => 'Witness', 'observation' => 'Within drawing tolerance', 'disposition' => 'Accepted'],
    ['itp / clause no.' => '5.3', 'description of activity' => 'Hydro test at 15 bar', 'observation' => 'Test pending at vendor', 'disposition' => 'Hold'],
    ['itp / clause no.' => '', 'description of activity' => '', 'observation' => ''],          // an empty row is skipped
];
$r = idems_writeup_rules($rows, '', ['qap_rev' => '2', 'period' => '07 Dec 2026 10:00 to 09 Dec 2026 17:30 (3 days)']);
$t = (string) ($r['text'] ?? '');
t_ok($r['ok'] && $r['count'] === 3, 'three filled QAP rows give three points (the empty row is left out)');
t_ok(strpos($t, 'as per the approved QAP / ITP (rev. 2) on 07 Dec 2026') !== false, 'it opens with the QAP revision and the inspection period');
t_ok(strpos($t, '1. Visual inspection of welds (clause 4.1, sub-clause a) — Witness, 100%.') !== false, 'each point names the activity, the clause, the type and the quantum: ' . strtok($t, "\n"));
t_ok(strpos($t, 'Disposition: Hold.') !== false && strpos($t, 'Hydro test at 15 bar') !== false, 'the disposition and every number are kept exactly');
t_ok(strpos($t, 'Of the 3 activities inspected, 2 accepted, 1 on hold.') !== false, 'it closes with the count: 2 accepted, 1 on hold');

// ---- 2. Points typed in the box ---------------------------------------------------------
$r = idems_writeup_rules([], "- dimension ok\n- visual ok\n3) marking as per drawing");
t_ok($r['ok'] && $r['source'] === 'points' && $r['count'] === 3, 'with no rows, the points typed in the box (one per line) are written up');
t_ok(preg_match('/^1\. .+\n2\. .+\n3\. /m', (string) $r['text']) === 1, 'as numbered points under one opening sentence');
$r = idems_writeup_rules([], '');
t_ok(!$r['ok'] && stripos($r['error'], 'Auto-fill from QAP') !== false, 'nothing to write from: a plain message tells the inspector what to do');

// ---- 3. Through the screen's own call --------------------------------------------------
$pdo->prepare("INSERT INTO report_types (code, name) VALUES (?,?)")->execute(["W$tag", "IR $tag"]); $T = (int) $pdo->lastInsertId();
idems_install_inspection_sections($T);
$BOSS = (int) ops_val("SELECT id FROM users WHERE is_superuser=1 AND is_active=1 ORDER BY id LIMIT 1");
$pdo->prepare("INSERT INTO report_docs (irn, type_code, report_type_id, status, data, deleted, qap_rev, created_at) VALUES (?,?,?,'DRAFT','[]',0,'1',?)")
    ->execute(["WU-$tag", "W$tag", $T, date('c')]);
$D = (int) $pdo->lastInsertId();
if ($BOSS) {
    $_SESSION['uid'] = $BOSS; current_user(true);
    $_POST = ['doc' => $D, 'rows' => json_encode($rows), 'typed' => '', '_csrf' => csrf_token()];
    ob_start(); ops_idems_writeup('POST'); $j = json_decode((string) ob_get_clean(), true);
    t_ok(!empty($j['ok']) && strpos((string) $j['text'], 'Dimensional check') !== false, 'the Write it up button returns the paragraph for the report' . (empty($j['ok']) ? ' — ' . ($j['error'] ?? '') : ''));
    t_eq((string) ops_val("SELECT data FROM report_docs WHERE id=?", [$D]), '[]', 'nothing is saved by it — the inspector reads and edits, then saves');
    $_POST = ['doc' => $D, 'rows' => '[]', 'typed' => 'x', '_csrf' => 'wrong'];
    ob_start(); ops_idems_writeup('POST'); $j = json_decode((string) ob_get_clean(), true);
    t_ok(empty($j['ok']), 'a request without the page\'s security token is refused');
    $_POST = [];
}

// ---- 4. Fewer text boxes ---------------------------------------------------------------
$hid = ops_all("SELECT fkey FROM report_fields WHERE report_type_id=? AND ftype='textarea' AND COALESCE(hidden,0)=1 ORDER BY sort_order", [$T]);
t_eq(implode(',', array_column($hid, 'fkey')), 'prev_holdpoint_status,current_holdpoints,general_remarks,attendees', 'a new inspection form folds the three now-and-then boxes (and V67 Attendees)');
$open = ops_all("SELECT fkey FROM report_fields WHERE report_type_id=? AND ftype='textarea' AND COALESCE(hidden,0)=0 ORDER BY sort_order", [$T]);
t_eq(implode(',', array_column($open, 'fkey')), 'observations,conclusion', 'two boxes stay open: inspection carried out, and conclusion');
// A box an administrator renamed is never ticked by the one-time fold.
$pdo->prepare("INSERT INTO report_types (code, name) VALUES (?,?)")->execute(["X$tag", "Own $tag"]); $T2 = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO report_fields (report_type_id, fkey, label, ftype, sort_order) VALUES (?,?,?,?,1)")->execute([$T2, 'general_remarks', 'Client instructions', 'textarea']);
idems_fold_secondary_boxes($T2);
t_eq((int) ops_val("SELECT hidden FROM report_fields WHERE report_type_id=?", [$T2]), 0, 'a box the administrator re-labelled is left as it is');
if ($BOSS) {
    $r = $drive($BOSS, 'document-fill', 'GET', ['id' => $D], [], ['+ More boxes (2)', '+ More boxes (1)', 'Write it up from the QAP points', 'id="ta_observations"', 'id="ta_general_remarks"']);
    //  V67 (10 Dec 2026): the optional Attendees box folds beside General remarks → that section shows "(2)".
    t_ok(!empty($r['has']['+ More boxes (2)']), 'the fill screen folds the boxes under "+ More boxes" (2 hold-point boxes; remarks + V67 Attendees)' . (!empty($r['error']) ? ' [' . $r['error'] . ']' : ''));
    t_ok(!empty($r['has']['id="ta_general_remarks"']), 'the folded boxes are still there to open (nothing removed)');
    t_ok(!empty($r['has']['Write it up from the QAP points']), 'the Write it up button sits under the inspection write-up box');
    $pdo->prepare("UPDATE report_docs SET data=? WHERE id=?")->execute([json_encode(['general_remarks' => 'Vendor to repaint']), $D]);
    $r = $drive($BOSS, 'document-fill', 'GET', ['id' => $D], [], ['+ More boxes (2)', '+ More boxes (1)', 'id="ta_attendees"']);
    t_ok(!empty($r['has']['+ More boxes (2)']) && !empty($r['has']['+ More boxes (1)']) && !empty($r['has']['id="ta_attendees"']), 'a folded box that already holds text always shows open (only Attendees stays folded beside it)');
}
$_SESSION = $prev;
