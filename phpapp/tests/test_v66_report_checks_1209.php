<?php
// ============================================================================
//  RPT-05 (owner, 9 Dec 2026): "completeness status shows 9/11, the list shows different things
//  and ✓ and ✕ show different things … when clicked on missing things it shall highlight all the
//  missing, including remaining, with red highlight."
//  The list now holds exactly what the number counts; not-applicable checks fold away; every ✕
//  has "Fix →" to where it is fixed; one button opens the report with every missing field red.
// ============================================================================
t_section('Completeness: one list that matches its number, with Fix links and red marks');
$root = dirname(__DIR__);
$pdo = db(); $tag = 'rc' . getmypid();
if (function_exists('idems_migrate')) idems_migrate();
$T = (int) (ops_val("SELECT id FROM report_types WHERE code='IR'") ?: 0);
t_ok($T > 0, 'the Inspection Report (IR) type is installed');
$pdo->prepare("INSERT INTO report_docs (irn, type_code, report_type_id, status, data, deleted, created_at) VALUES (?,?,?,'DRAFT','[]',0,?)")
    ->execute(["RC-$tag", 'IR', $T, date('c')]);
$D = (int) $pdo->lastInsertId();
$doc = ops_one("SELECT * FROM report_docs WHERE id=?", [$D]);
$c = idems_completeness_check($doc);
$app = array_values(array_filter($c['checks'], fn($x) => $x['status'] !== 'NA'));
t_eq(count($app), (int) $c['applicable'], 'the list of counted checks has exactly as many rows as the number says');
$byKey = []; foreach ($c['checks'] as $x) $byKey[$x['key']] = $x;
t_ok(($byKey['scope']['status'] ?? '') === 'FAIL' && strpos((string) ($byKey['scope']['fix'][0] ?? ''), '/document-fill?id=' . $D . '&missing=') === 0,
    'an empty scope: ✕ with "Fix in the report" that opens the body with that field marked');
t_ok(($byKey['inspector']['fix'][0] ?? '') === '/document-edit?id=' . $D, 'a missing inspector: fixed under Edit details');
t_ok(($byKey['signature']['fix'][0] ?? '') === '/my-signature', 'a missing signature: Add my signature');
$qa = idems_qa_run($doc);
$scopeIssue = null; foreach ($qa['issues'] as $i) if (strpos((string) $i['title'], 'Scope of inspection') === 0) $scopeIssue = $i;
t_ok($scopeIssue && strpos(idems_qa_fix_link($scopeIssue, $D)['href'], '/document-fill?id=' . $D . '&missing=') === 0,
    'the QA card for the same gap goes to the same place (it said "Edit details" for everything)');

$dd = (string) file_get_contents($root . '/views/ops/idems/doc_detail.php');
t_ok(strpos($dd, "Not needed for this <?= e(Tl('report')) ?> (<?= count(\$cNa) ?>) — not counted") !== false, 'not-applicable checks fold away under "Not needed for this report", marked "not counted"');
t_ok(strpos($dd, 'Show me everything missing in the report (marked red)') !== false, 'one button opens the report with every missing field marked');
t_ok(strpos($dd, "<?= (int)\$comp['passed'] ?> of <?= (int)\$comp['applicable'] ?> done") !== false, 'the heading line says "9 of 11 done · 2 still to do" in words');
$fl = (string) file_get_contents($root . '/views/ops/idems/fill.php');
t_ok(strpos($fl, "id=\"fw-'.e(\$k).'\" data-fieldwrap=") !== false && strpos($fl, "w.classList.add('fill-missing')") !== false, 'the report body marks each missing field red and scrolls to the first');
$pdo->prepare("DELETE FROM report_docs WHERE id=?")->execute([$D]);
