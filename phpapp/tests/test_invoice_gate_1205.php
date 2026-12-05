<?php
// ============================================================================
//  Owner, 5 Dec 2026 (E1 "ok"): with the strict invoice gate on, a deputation's work is invoiced
//  only when every report on it is issued — on the deputation's "Raise invoice" AND on
//  Money → + New invoice → add line (which used to skip the gate). Period billing of a running
//  posting and the finance / admin override still bill an open deputation, but not past an
//  unissued report. Advances (quotation milestone, receipt on account) are untouched.
// ============================================================================
t_section('Strict invoice gate — reports issued first, on every route; switch in Settings');
$root = dirname(__DIR__);
$src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$pdo = db(); $tag = 'ig' . getmypid(); $old = setting_get('invoice_gate_strict', '');
$ids = ['job' => [], 'rep' => []];
if (function_exists('idems_migrate')) idems_migrate();
try {
    $pdo->prepare("INSERT INTO jobs (job_code, closed_flag, stage, created_at) VALUES (?,1,'ALLOCATED',?)")->execute(["IGJ-$tag", date('c')]);
    $J = $ids['job'][] = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO jobs (job_code, closed_flag, stage, created_at) VALUES (?,0,'ALLOCATED',?)")->execute(["IGO-$tag", date('c')]);
    $JO = $ids['job'][] = (int) $pdo->lastInsertId();
    $rep = function ($job, $st) use ($pdo, &$ids) { $pdo->prepare("INSERT INTO report_docs (job_id, status, deleted) VALUES (?,?,0)")->execute([$job, $st]); return $ids['rep'][] = (int) $pdo->lastInsertId(); };
    $r1 = $rep($J, 'UNDER_REVIEW'); $rep($JO, 'DRAFT');
    $job = fn($id) => ops_one("SELECT * FROM jobs WHERE id=?", [$id]);

    setting_set('invoice_gate_strict', '0');
    t_eq(invoice_readiness_block($job($J)), '', 'switch off: advisory only, as before');
    setting_set('invoice_gate_strict', '1');
    t_ok(strpos(invoice_readiness_block($job($J)), 'Reports issued') !== false, 'switch on: a closed deputation with a report under review cannot be invoiced');
    $pdo->prepare("UPDATE report_docs SET status='ISSUED' WHERE id=?")->execute([$r1]);
    t_eq(invoice_readiness_block($job($J)), '', 'every report issued: it can be invoiced');
    t_ok(strpos(invoice_readiness_block($job($JO)), 'closed') !== false, 'an open deputation billed as a whole: close it first');
    t_ok(strpos(invoice_readiness_block($job($JO), true), 'Reports issued') !== false, 'a running posting billed by period: not stopped for being open, still stopped by an unissued report');

    $books = $src('lib/books.php');
    t_ok(strpos($books, "invoice_readiness_block(\$j, \$openOk)") !== false, 'Money → + New invoice → add line applies the same gate (it used to skip it)');
    t_ok(strpos($src('lib/ops.php'), "invoice_readiness_block(\$job, \$byUnits)") !== false, 'the deputation\'s own "Raise invoice" passes whether it bills by period');
    t_ok(strpos($src('views/ops/settings.php'), 'name="invoice_gate_strict"') !== false && strpos($src('lib/ops.php'), "'field' => 'invoice_gate_strict'") !== false,
         'the switch is in Settings → Financial & norms; a change is kept in History');
    t_ok(strpos($src('../docs/02-permission-matrix.md'), 'strict invoice gate') !== false, 'Docs and code agree');
} finally {
    setting_set('invoice_gate_strict', $old);
    foreach ($ids['rep'] as $i) $pdo->prepare("DELETE FROM report_docs WHERE id=?")->execute([$i]);
    foreach ($ids['job'] as $i) $pdo->prepare("DELETE FROM jobs WHERE id=?")->execute([$i]);
}
