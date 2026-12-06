<?php
// Operations redesign (owner, 28/29 Nov 2026 — "go ahead … all the input boxes shall be
// aligned … nothing shall be missed, no rule shall be overridden, nothing deleted").
//   A. Inspection call register (8 main columns + Columns chooser + chip filters + CSV
//      with every column + phone cards) and form (numbered steps, red * boxes checked on
//      the server for new calls, step-5 duplicate removed, Main PO no. in the PO box,
//      report types: suggested + "Show all").
//   B. Allocation: 4 steps, call values read-only with "Change for this deputation",
//      credit boxes follow the offices, eligibility uses the call's unit / type, typed
//      values kept after a refused Save.
//   C. Deputation page: one Next-step card (stage bar + closing checklist), More menu,
//      renamed Close; chips only jump to panels that exist.
//   D. Operations home: 4 headline cards + 5 smaller figures; the menu in four groups;
//      buttons only for those the screens admit.
//   + Branch check on close / invoice / payment / report sign-off / expense delete / QAP.
t_section('Operations redesign (29 Nov 2026)');

$root = dirname(__DIR__);
$src = fn($rel) => (string) file_get_contents($root . '/' . $rel);

// ---- A. the red-* boxes are checked on the server ------------------------------------
$req = call_required_fields();
t_eq(array_keys($req), ['client_id', 'vendor_id', 'sbu', 'activity_id', 'inspection_type', 'call_received_date', 'inspection_required_date', 'engagement_type', 'billable_rate', 'billable_basis'],
     'the red-* boxes are the ones the owner approved (Q1, 28 Nov; vendor / site added 29 Nov)');
[$m, $bad] = call_required_problems([], null);
t_eq(count($bad), 10, 'a new call with nothing filled names all ten boxes');
t_ok(strpos($m, 'Nothing was saved yet') !== false, '… and says nothing was saved');
$full = ['client_id' => 5, 'vendor_id' => 5, 'sbu' => 'IND', 'activity_id' => 3, 'inspection_type' => 'TPI', 'call_received_date' => date('Y-m-d'),
         'inspection_required_date' => date('Y-m-d'), 'engagement_type' => 'SINGLE', 'billable_rate' => '0', 'billable_basis' => 'MANDAY'];
t_eq(call_required_problems($full, null), ['', []], 'every box filled (a rate of 0 counts as filled) → saves');
$old = ['id' => 9, 'client_id' => 5, 'sbu' => '', 'activity_id' => ''];
t_eq(call_required_problems(['client_id' => 5], $old)[1], [], 'an OLD call missing values it never had is not stopped');
t_eq(call_required_problems(['client_id' => ''], $old)[1], ['client_id'], 'emptying a box on an old call is stopped');

// ---- A. form markup -------------------------------------------------------------------
t_as_admin();
$tpl = $root . '/views/ops/call_form.php';
$vars = call_form_vars(null, []); $vars['cur'] = 'call-new'; $vars['isEdit'] = false;
ob_start();
try { (function () use ($tpl, $vars) { extract($vars); include $tpl; })(); } catch (Throwable $e) { echo 'THREW ' . $e->getMessage(); }
$h = (string) ob_get_clean();
t_ok(strpos($h, 'THREW') === false && strpos($h, 'data-tabs-style="stepper"') !== false, 'the call form uses the numbered step bar');
t_eq(substr_count($h, ' data-required'), 10, 'all ten red-* boxes carry the browser check on a new call');
t_eq(substr_count($h, 'name="quote_line_id"'), 1, 'the quotation line is asked ONCE (the step-5 duplicate is gone)');
t_ok(preg_match('/id="po_chain".*Main PO no\..*name="supply_po_ref"/s', $h) === 1, '"Main PO no." sits inside the Purchase orders box');
t_ok(strpos($h, 'Show all') !== false && strpos($h, 'report types') !== false && strpos($h, 'id="rt_pick"') !== false, 'report types: suggested first, every type under "Show all"');
t_ok(substr_count($h, 'name="deliverables[]"') >= count(deliverable_options()) - 4, 'every active report type is still selectable');
t_ok(strpos($h, 'Also e-mail the branch manager on forwarding</label>') !== false, 'the notify-manager tick sits with its words');

// ---- A. register + CSV ----------------------------------------------------------------
$cv = $src('views/ops/calls.php');
t_ok(strpos($cv, 'min-width:1650px') === false, 'the register no longer forces a 1,650px table (phone cards fit)');
t_ok(substr_count($cv, '<th data-col="') === 25 && substr_count($cv, '<td data-col="') === 25, 'every register column (head and row) can be chosen (owner, 4 Dec 2026: + Waiting with, Completed on, Stage)');
t_ok(strpos($cv, "\$colMain = ['call', 'client', 'engineer', 'waiting', 'scheduled', 'completed', 'stage'];") !== false, 'the main columns of the Call register (owner, 4 Dec 2026), plus Open/Edit');
t_ok(strpos($cv, 'action="/dt-columns"') !== false && strpos($cv, "value=\"calls\"") !== false, 'the Columns choice is the shared per-person register preference');
t_ok(strpos($cv, 'class="stg-chips"') !== false && strpos($cv, 'href="/calls?f=wo_overdue"') !== false, 'the chips filter the register (owner, 4 Dec 2026: one per colour; Overdue kept)');
t_ok(strpos($src('assets/css/app.css'), 'table.rtable{min-width:0!important}') !== false, 'phone cards never inherit a desktop minimum width');
$ops = $src('lib/ops.php');
t_ok(strpos($ops, "\"'s call no.\", T('client') . ' PO no.', 'Contract no.', 'Reporting', 'Report types', 'Engagement', 'Ends'") !== false, 'the CSV carries the columns it used to leave out');
t_ok(strpos($src('views/ops/call_detail.php'), 'Ahmedabad') === false, 'the call page no longer prints a branch name typed into the screen');

// ---- B. allocation --------------------------------------------------------------------
$jf = $src('views/ops/job_form.php');
foreach (['Who goes', 'When', 'Money', 'Reporting &amp; site'] as $st) t_ok(strpos($jf, 'data-tab="' . $st . '"') !== false, 'allocation step: ' . html_entity_decode($st));
t_ok(strpos($jf, 'data-tab="Assignment"') === false && strpos($jf, 'data-tab="Engineer"') === false, 'Assignment + Engineer are one step ("Who goes")');
t_ok(strpos($jf, 'Change for this <?= e(Tl(\'job\')) ?>') !== false, 'call values show as text with "Change for this deputation"');
t_ok(strpos($jf, "\$cross = \$exe && \$mng && (int)\$mng !== (int)\$exe;") !== false
     && strpos($ops, "\$jCross = \$jExe && \$jMng && (int)\$jMng !== (int)\$jExe;") !== false, 'the screen and Save use the same "two offices" test');
t_ok(strpos($jf, "bx.readOnly = false") !== false, 'the credit boxes open when the executing office is changed to another office');
t_ok(strpos($jf, "'sbu'             => (string)(\$curSbu") !== false, 'eligibility on a new allocation uses the call\'s business unit and type');
t_ok(strpos($jf, 'var R = <?= json_encode($restore') !== false, 'after a refused Save every box shows what was typed');
t_ok(strpos($jf, 'insp_all_link') !== false, 'inspection type: limited to what the quotation sold, with "Show every type"');

// ---- C. deputation page ---------------------------------------------------------------
$jd = $src('views/ops/job_detail.php');
t_ok(strpos($jd, '>Close job<') === false && strpos($jd, '>Close <?= e(Tl(\'job\')) ?></a>') !== false, '"Close job" reads in the company\'s word');
t_ok(strpos($jd, 'class="more-menu"') !== false && strpos($jd, 'ob_get_clean()') !== false, 'rarely used actions sit under "More" (left out when empty)');
t_ok(strpos($jd, 'class="panel nextcard"') !== false && strpos($jd, 'stage-bar') !== false, 'one Next-step card with the stage bar');
foreach (['job_visits_open_days', 'job_final_docs_missing', 'job_bills_missing', 'job_lock_text'] as $fn)
    t_ok(preg_match('/close-check.*|' . $fn . '/s', $jd) && strpos($jd, $fn . '(') !== false, 'closing checklist reads the Close screen\'s own check: ' . $fn);
t_ok(strpos($jd, 'is being edited elsewhere') === false && strpos($jd, 'Locked — the close deadline has passed') !== false, 'the lock is called a lock (not "edited elsewhere")');
t_ok(strpos($jd, 'The visit date (') !== false, 'a passed visit date with nothing on file says so (no "engineer goes to site")');
t_ok(strpos($src('lib/tosrm.php'), 'Desk steps done.') !== false, 'the playbook stops saying "Ready to run" once the field part started');
t_ok(strpos($ops, "'href'=>'#expenses'") !== false, 'the expenses chip jumps to the Expenses fold');

// ---- D. Operations home and menus -----------------------------------------------------
$grp = area_bar_groups('operations');
$inGroups = array_merge(...array_values($grp));
$bar = array_map(fn($x) => $x[0], area_bar_order('operations'));
t_eq(array_values(array_diff($bar, array_merge(['/operations'], $inGroups))), [], 'every Operations screen is in one of the four groups — none dropped');
t_eq(count($inGroups), count(array_unique($inGroups)), '… and in only one');
t_eq(array_keys($grp), ['Work', 'Field', 'Quality', 'Contracts'], 'the four groups');
$oh = $src('views/ops/operations_home.php');
t_ok(strpos($oh, "(can('ops.call.create') || is_master()) ? '<a class=\"sxw-bt p\" href=\"/call-new\">'") !== false, '"New inspection call" only for those the New screen admits');
t_ok(strpos($oh, 'style="--n:4"') !== false && strpos($oh, 'ox-more-figs') !== false, 'four headline cards + "More figures"');
t_ok(strpos($src('views/ops/_ops_registers.php'), 'tosrm_assign_label($a[') !== false, 'the assignment register shows labels, not raw codes');
t_ok(strpos($src('lib/navindex.php'), "\$can('ops.call.create')") !== false, 'the "Go to" list offers New only to those who may create');

// ---- smaller fixes ---------------------------------------------------------------------
t_ok(strpos($src('views/ops/raise_call.php'), 'Raise an inspection <?=') === false, 'no more "Raise an inspection inspection call"');
t_ok(strpos($src('views/ops/job_close.php'), "' (optional)' ?></label>") === false && strpos($src('views/ops/job_close.php'), 'needed (10+ characters) when the reason is') !== false, 'the close form no longer calls a needed note optional');
t_ok(strpos($src('views/ops/my_jobs.php'), "Cancelled <span class=\"muted\">") !== false, 'My work lists a cancelled deputation as Cancelled, not To do');
t_ok(strpos($ops, "[TH('job'), T('call'), T('client'), T('engineer'), 'Scheduled'") !== false, 'the deputation CSV uses the company\'s words (and, owner 7 Dec 2026, carries the call number)');

// ---- Branch check (the same scope the page view uses) ---------------------------------
t_ok(function_exists('job_scope_require'), 'one shared branch check for deputation actions');
foreach (["job_scope_require(\$job, 'close')", "job_scope_require(\$job, 'record an invoice or payment on')", "job_scope_require(\$job, 'raise an invoice on')", "'remove an expense line on'"] as $needle)
    t_ok(strpos($ops, $needle) !== false, 'branch checked on: ' . $needle);
t_ok(strpos($src('lib/workforce.php'), "job_scope_require(\$job, 'sign off the report of')") !== false, 'branch checked on report sign-off');
t_ok(substr_count($src('lib/idems.php'), 'job_scope_require(') === 2, 'branch checked on QAP upload and delete');

// Live: an Ahmedabad coordinator cannot close a Mumbai deputation through a direct link.
require_once __DIR__ . '/_bbv_fixture.php';
$f = bbv_fixture();
$pdo = db(); $jid = 0;
putenv('BBV_RAW=1');
try {
    $pdo->prepare("INSERT INTO jobs (job_code, executing_office_id, inspector_id, scheduled_date, reporting_frequency, closed_flag, created_at)
                   VALUES (?,?,?,?, 'NOREPORT', 0, ?)")->execute(['TP-RD-' . $f['tag'], $f['mum'], $f['amit_ins'], date('Y-m-d'), date('c')]);
    $jid = (int) $pdo->lastInsertId();
    $r = bbv_route('job-close', 'GET', $f['co_ahm'], 0, [], ['id' => $jid]);
    $txt = strtolower(json_encode($r));
    t_ok(strpos($txt, 'outside your office') !== false || !empty($r['restricted']), 'Ahmedabad coordinator → Mumbai deputation close: refused (outside your branch)');
    t_eq((int) ops_val("SELECT closed_flag FROM jobs WHERE id=?", [$jid]), 0, '… and the deputation stays open');
    $r2 = bbv_route('job', 'GET', $f['neha'], 0, [], ['id' => $jid]);
    $h2 = (string) ($r2['html'] ?? '');
    t_ok(strpos($h2, 'nextcard') !== false && strpos($h2, 'Before this') !== false, 'Mumbai coordinator sees the Next-step card with the closing checklist');
    t_ok(strpos($h2, 'More ▾') !== false, '… and the More menu');
} finally {
    putenv('BBV_RAW');
    if ($jid) $pdo->exec("DELETE FROM jobs WHERE id=" . (int) $jid);
    bbv_cleanup($f);
}
