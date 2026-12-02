<?php
// ============================================================================
//  Owner, 2 Dec 2026 — the Step Bar (answers 1 Yes · 2 Yes · 3 Yes · 4 Yes · 5 Yes):
//    1  the three playbooks (report, deputation, quotation) as numbered circles;
//       tap one to see what is pending and how to do it
//    2  the report approval chain and the voucher approval chain as circles
//    3  the bars that already went across in the same look
//    4  the short names under the circles, as proposed
//    5  a finished record shows every circle green with its note under it
// ============================================================================
t_section('Owner 2 Dec 2026 — the step bar: numbered circles, tap for the detail');
$root = dirname(__DIR__);
$src = fn($rel) => (string) file_get_contents($root . '/' . $rel);

// ---- the shared component -------------------------------------------------------------
$steps = [
    ['short' => 'Opened',    'label' => 'Report opened',      'state' => 'done',    'body' => '<p>opened</p>'],
    ['short' => 'Fill in',   'label' => 'Fill in the report', 'state' => 'now',     'body' => '<p>fill</p>'],
    ['short' => 'Signature', 'label' => 'Signature ready',    'state' => 'done',    'body' => '<p>sig</p>'],
    ['short' => 'Submit',    'label' => 'Submit for review',  'state' => 'blocked', 'body' => '<p>blocked</p>'],
    ['short' => 'Approval',  'label' => 'Approval',           'state' => 'todo',    'body' => '<p>later</p>'],
];
$h = stepbar($steps, ['id' => 'tst', 'aria' => 'Test steps']);
t_eq(substr_count($h, 'class="sbar-step'), 5, '1 · one circle per step');
t_ok(strpos($h, '<span class="sbar-cap">Fill in</span>') !== false && strpos($h, '<span class="sbar-cap">Signature</span>') !== false, '4 · the short name is under each circle');
t_ok(strpos($h, 'sbar-step st-done') !== false && strpos($h, 'sbar-step st-now') !== false && strpos($h, 'sbar-step st-blocked') !== false && strpos($h, 'sbar-step st-todo') !== false,
     '1 · done / do now / blocked / later each get their own colour');
t_ok(strpos($h, '<span class="sbar-st">Do now</span>') !== false && strpos($h, '<span class="sbar-st">Blocked</span>') !== false && strpos($h, '<span class="sbar-st">Next</span>') !== false,
     '1 · a one-word state under each name');
t_eq(stepbar_pick($steps), 1, '1 · the step to do now opens by itself');
t_ok(preg_match('#id="tst-p1" aria-labelledby="tst-t1">#', $h) === 1 && preg_match('#id="tst-p0" aria-labelledby="tst-t0" hidden>#', $h) === 1,
     '1 · only that step\'s detail is shown; the others open on a tap');
t_ok(strpos($h, '<div class="sbar-of">Step 4 of 5</div><div class="sbar-body"><p>blocked</p></div>') !== false, '1 · the detail says "Step n of N" and carries the same text and buttons');
t_ok(strpos($h, 'sbar-step st-blocked prev-done') !== false && strpos($h, 'sbar-step st-done') !== false, '1 · the line turns green once the step before it is done');
t_ok(strpos($h, 'role="tablist"') !== false && strpos($h, 'aria-selected="true"') !== false, 'Accessibility · circles are tabs a screen reader can use');
t_eq(stepbar_pick(array_map(fn($s) => ['state' => 'done'] + $s, $steps)), -1, '5 · a finished record opens nothing — the row only, with its note');
$x = stepbar([['short' => '<b>x</b>', 'label' => 'a"b', 'state' => 'done']]);
t_ok(strpos($x, '<b>x</b>') === false && strpos($x, '&lt;b&gt;x&lt;/b&gt;') !== false && strpos($x, 'role="list"') !== false, 'Safety · names are escaped; with no detail it is a plain list (nothing to tap)');
t_eq(stepbar([]), '', 'An empty list draws nothing');

// ---- 1: the three playbooks use it ------------------------------------------------------
$idems = $src('lib/idems.php'); $tosrm = $src('lib/tosrm.php'); $crm = $src('lib/crm.php');
t_ok(strpos($idems, "echo stepbar(\$pbBar, ['id' => 'rpb'") !== false && strpos($tosrm, "echo stepbar(\$pbBar, ['id' => 'jpb'") !== false && strpos($crm, "echo stepbar(\$pbBar, ['id' => 'qpb'") !== false,
     '1 · report, deputation and quotation playbooks are drawn by the one step bar');
t_ok(strpos($idems, "'open' => 'Opened', 'fill' => 'Fill in', 'sign' => 'Signature', 'submit' => 'Submit', 'vet' => 'Vetting'") !== false
  && strpos($idems, "'approve' => 'Approval', 'issue' => 'Issue', 'release' => 'Release Note'") !== false, '4 · report: Opened · Fill in · Signature · Submit · Approval · Issue');
t_ok(strpos($tosrm, "'assigned' => 'Engineer', 'commit' => 'Commit', 'date' => 'Visit date', 'confirm' => 'Confirm client'") !== false
  && strpos($tosrm, "'ready' => 'Readiness', 'handoff' => 'Hand off'") !== false, '4 · deputation: Engineer · Commit · Visit date · Confirm client · Readiness · Hand off');
t_ok(strpos($crm, "'draft' => 'Build & submit', 'approve' => 'Approval', 'send' => 'Send', 'answer' => 'Answer'") !== false
  && strpos($crm, "'contract' => 'Contract no.', 'order' => 'Raise call'") !== false, '4 · quotation: Build & submit · Approval · Send · Answer · Contract no. · Raise call');
foreach (['lib/idems.php' => 'Work down the steps — one is highlighted as your next move.', 'lib/tosrm.php' => 'Your desk for getting this', 'lib/crm.php' => 'From draft to a live order'] as $f => $old)
    t_ok(strpos($src($f), '<details class="pb-how"><summary>ⓘ How this works</summary><p>' . $old) !== false, "Nothing deleted · the old explanation stays behind \"ⓘ How this works\" ($f)");
t_ok(strpos($idems, "if (\$pb['issued'] && (\$s['key'] ?? '') === 'release') continue;") !== false && strpos($idems, "'select' => \$pb['issued'] ? -1 : stepbar_pick(\$pbBar)") !== false,
     '5 · an issued report: every circle green, the Issued note and its Release Note box under it');
t_ok(strpos($tosrm, "\$st = \$pb['closed'] ? 'done' : \$s['state'];") !== false, '5 · a closed deputation: every circle green with the Closed note');
t_ok(strpos($crm, "'select' => (\$pb['all_done'] || \$pb['lost']) ? -1 : stepbar_pick(\$pbBar)") !== false, '5 · a won (or lost) quotation shows the row with its note');

// ---- 2: approval chains ----------------------------------------------------------------
t_ok(strpos($src('views/ops/idems/doc_detail.php'), "echo stepbar(\$acBar, ['id' => 'appr'") !== false, '2 · the report approval chain is a row of circles (one per approver)');
t_ok(strpos($src('views/ops/voucher_detail.php'), "echo stepbar(\$vcBar, ['id' => 'vch'") !== false, '2 · the voucher approval chain is a row of circles (one per level)');
t_ok(strpos($src('views/ops/idems/doc_detail.php'), 'action="/document-approve" class="appr-act"') !== false, '2 · the Approve / Send back / Reject form is unchanged');

// ---- 3: the same look everywhere -------------------------------------------------------
$css = $src('assets/css/app.css');
t_ok(strpos($css, 'STEP BAR STANDARD') !== false && strpos($css, '.sbar-step.st-done .sbar-dot{background:var(--ok)') !== false, '3 · one style block for the step bar');
t_ok(strpos($css, '.tabbar.stepper:not(.numbered) .tabbtn.done .st-num{background:var(--ok)') !== false, '3 · stage bar and form steppers: green ✓ circles');
t_ok(strpos($css, '.rec-st.now .rec-dot{background:var(--brand)') !== false && strpos($css, '.sxl-path li::after{content:""') !== false, '3 · recruitment / lead / deal stage strips and the lead path');
t_ok(strpos($src('views/ops/crm/quote_detail.php'), '.q2-steps li.done::before{content:"✓";background:var(--ok)') !== false, '3 · quotation top steps');
t_ok(strpos($src('views/ops/requisition_form.php'), '<span class="k" data-n="1">Step 1</span>') !== false && strpos($src('views/ops/requisition_form.php'), '.rq-steps button.done .k{background:var(--ok') !== false,
     '3 · requisition steps');
$js = $src('assets/js/app.js');
t_ok(strpos($js, "e.target.closest('button[data-sbar-i]')") !== false && strpos($js, "e.key !== 'ArrowRight'") !== false, '1 · tap a circle to open it, tap again to close; arrow keys move along');
t_ok(strpos($src('index.php'), "require __DIR__ . '/lib/stepbar.php';") !== false, 'The shared step bar is loaded by the app');
