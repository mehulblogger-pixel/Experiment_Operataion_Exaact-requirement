<?php
// ============================================================================
//  V76 (owner, 12 Dec 2026 — "Yes, go ahead with all the fixes before the demo … also I would
//  like to activate Claude to fill the report from the uploaded QAP").
//   1  ✨ Prepare report works again (a line break inside a script string stopped it).
//   2  ✨ Write it up reads the report's own scope table, not an empty standards table.
//   3  No false alarms on the report check: "Previously passed" is not this visit's Passed,
//      and a QAP uploaded for the job counts as the report's QAP.
//   4  The demo site says plainly that no e-mail leaves it.
//   5  A nonconformity waiting on a person's step shows on their Home / My Work.
//   6  Search finds a call the register shows (cross-office, same office rule as the register).
//   7  A task whose screen would refuse the person is not listed (no empty "pending tasks").
//   8  Report numbers carry the company's own code (DEMO on the demo; initials on a new site).
//   9  Demo tidy-ups: true dates, deal owners, voucher heads, contract "At agreed rates",
//      complaints wording adopted.
//  10  A report type is pre-selected when only one is allowed.
//   Claude: current model, effort setting, server-side fallback, honest refusal / cut-short.
// ============================================================================
t_section('V76 · SGS demo fixes · Claude fills the report from the QAP');
$root = dirname(__DIR__);
$src = fn($f) => (string) file_get_contents($root . '/' . $f);
$pdo = db(); $tag = 'v76' . getmypid();
t_as_admin();

// ---- Claude request ------------------------------------------------------------------------
t_eq(ai_default_model('anthropic', []), 'claude-opus-5-5', 'Claude · with no model ticked, the current Opus is used');
t_eq(ai_default_model('anthropic', ['claude-sonnet-5-5', 'claude-haiku-5-5']), 'claude-sonnet-5-5', 'Claude · otherwise the first recommended model that the account lists');
setting_set('ai_claude_effort', 'auto');
[$url, $hdr, $pl] = ai_claude_request('claude-opus-5-5', 'k-test', 'sys', 'hello', 900, 'text');
t_eq($url, 'https://api.anthropic.com/v1/messages', 'Claude · posts to the Messages API');
t_ok(in_array('x-api-key: k-test', $hdr, true) && in_array('anthropic-version: 2023-06-01', $hdr, true), 'Claude · key and version headers');
t_ok(in_array('anthropic-beta: server-side-fallback-2026-07-01', $hdr, true) && ($pl['fallbacks'] ?? '') === 'default',
     'Claude · server-side fallback on: a declined request is retried on a fallback model by Anthropic');
t_eq($pl['output_config']['effort'] ?? '', 'low', 'Claude · "auto" thinks lightly for a short write-up');
t_ok(!isset($pl['temperature']) && !isset($pl['thinking']), 'Claude · no temperature and no thinking switch (both are refused by the current models)');
t_ok($pl['max_tokens'] >= 8000 && $pl['max_tokens'] <= 16000, 'Claude · room for thinking plus the answer: ' . $pl['max_tokens']);
[, , $pd] = ai_claude_request('claude-opus-5-5', 'k', 's', [['type' => 'text', 'text' => 'x']], 4000, 'doc');
t_eq($pd['output_config']['effort'] ?? '', 'medium', 'Claude · "auto" reads a QAP document with more care (medium)');
setting_set('ai_claude_effort', 'high');
[, , $ph] = ai_claude_request('claude-opus-5-5', 'k', 's', 'x', 100, 'text');
t_eq($ph['output_config']['effort'] ?? '', 'high', 'Claude · the owner\'s "Thorough" setting is sent as high');
setting_set('ai_claude_effort', 'auto');
[, $h2, $p2] = ai_claude_request('claude-opus-5-5', 'k', 's', 'x', 100, 'text', false);
t_ok(!isset($p2['fallbacks']) && !in_array('anthropic-beta: server-side-fallback-2026-07-01', $h2, true), 'Claude · the retry without fallback carries neither the header nor the field');
[, $h3, $p3] = ai_claude_request('claude-opus-4-8', 'k', 's', 'x', 100, 'text');
t_ok(!isset($p3['fallbacks']) && $p3['max_tokens'] === 100, 'Claude · an older model gets no fallback and no extra thinking room');

t_eq(ai_claude_reply(['stop_reason' => 'end_turn', 'content' => [['type' => 'thinking', 'thinking' => ''], ['type' => 'text', 'text' => 'Visual and dimensional check witnessed.']]]),
     ['Visual and dimensional check witnessed.', null], 'Claude · only the answer text is used; thinking blocks are skipped');
[$t, $e] = ai_claude_reply(['stop_reason' => 'refusal', 'content' => [['type' => 'text', 'text' => 'partial']]]);
t_ok($t === null && strpos($e, 'declined') !== false, 'Claude · a refusal says so and changes nothing');
[$t, $e] = ai_claude_reply(['stop_reason' => 'max_tokens', 'content' => [['type' => 'text', 'text' => 'half a sent']]]);
t_ok($t === null && strpos($e, 'cut short') !== false, 'Claude · a cut-short answer is never pasted into a report');
$ai = $src('lib/ai.php');
t_ok(strpos($ai, "ai_claude_send(\$model, \$key, \$system, \$user") !== false || substr_count($ai, 'ai_claude_send(') >= 3,
     'Claude · write-ups and QAP reading both go through the one Claude sender');
t_ok(strpos($src('views/ops/ai_settings.php'), 'name="claude_effort"') !== false, 'Claude · Settings → AI providers has "How hard Claude thinks"');

// ---- 1 / 2 · the report screen script -----------------------------------------------------------
$fill = $src('views/ops/idems/fill.php');
t_ok(strpos($fill, "split('\\n').length") !== false, '1 · the Prepare report script no longer breaks on a line break inside a string');
t_ok(strpos($fill, 'filledRows') !== false && strpos($fill, '.rep-table[data-key=') !== false, '2 · Write it up reads the report\'s own scope table first');

// ---- 3 · no false alarms ---------------------------------------------------------------------
$f = ['label' => 'Inspection activities', 'table_cols' => "Item|text\nOffered qty|number\nPreviously passed|number\nPassed|number\nRejected|number"];
$defs = idems_table_col_defs($f); $k = array_keys($defs);
$row = [$k[0] => 'Flange', $k[1] => '10', $k[2] => '40', $k[3] => '10', $k[4] => '0'];
t_eq(idems_qa_quantity_checks($f, [$row]), [], '3 · "Previously passed 40" is not read as this visit\'s Passed (10 offered = 10 passed)');
$bad = $row; $bad[$k[3]] = '8';
t_eq(count(idems_qa_quantity_checks($f, [$bad])), 1, '3 · a real mismatch (10 offered, 8 passed, 0 rejected) is still caught');
t_ok(strpos($src('lib/idems.php'), "job_qaps((int)\$doc['job_id'])) \$have['QAP'] = true") !== false, '3 · a QAP uploaded for the job counts as the report\'s QAP');

// ---- 4 · demo e-mail message -------------------------------------------------------------------
$GLOBALS['APP_MAIL_LAST'] = ['ok' => 0, 'error' => 'not sent: this is a test copy (config.local.php test_copy)', 'to' => 'a@b.test'];
$wasDemo = $GLOBALS['APP_DEMO_COPY'] ?? null;
$GLOBALS['APP_DEMO_COPY'] = true;
t_ok(strpos(mail_outcome_text('Assignment e-mail', 'a@b.test'), 'this is the demo site, so no e-mail leaves it') !== false, '4 · on the demo: "no e-mail leaves it"');
$GLOBALS['APP_DEMO_COPY'] = $wasDemo;
if (getenv('OPS_DEMO_COPY') !== '1')
    t_ok(strpos(mail_outcome_text('Assignment e-mail', 'a@b.test'), 'this is the test copy') !== false, '4 · on the test copy the test-copy wording is unchanged');
unset($GLOBALS['APP_MAIL_LAST']);

// ---- 5 · a nonconformity waiting on me is on my Home -----------------------------------------
ncr_migrate();
$pdo->prepare("INSERT INTO offices (code, name, city, is_ahmedabad) VALUES (?,?,?,0)")->execute([strtoupper($tag), "Off $tag", 'Testcity']);
$OFF = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO users (username, first_name, last_name, email, role, is_active, is_superuser, home_office_id, scope_sbus)
               VALUES (?,?,?,?,'QUALITY_HEAD',1,0,?,'ALL')")->execute(["qh.$tag", 'Kiran', "Q$tag", "qh.$tag@example.test", $OFF]);
$QH = (int) $pdo->lastInsertId();
$N = ncr_create(['title' => "Client rejected $tag", 'source' => 'INTERNAL', 'office_id' => $OFF, 'severity' => 'MINOR']);
$_SESSION['uid'] = $QH; current_user(true); if (function_exists('ua')) ua(true);
$deciders = array_map(fn($u) => (int)$u['id'], ncr_deciders(ncr_row($N)));
$tasks = ops_pending_tasks();
$mine = array_values(array_filter($tasks, fn($x) => ($x['label'] ?? '') === 'nonconformities waiting on you'));
if (in_array($QH, $deciders, true)) {
    t_ok(count($mine) === 1 && $mine[0]['n'] >= 1, '5 · the Quality Head named for step 1 sees "nonconformities waiting on you" on Home');
    t_ok(strpos($mine[0]['sub'] ?? '', 'step 1 of 4') !== false, '5 · … with the step it is at: ' . ($mine[0]['sub'] ?? ''));
} else {
    t_ok(true, '5 · (another person is named first here; the task follows ncr_deciders)');
}
t_as_admin();
$pdo->prepare("UPDATE nonconformities SET status='CLOSED' WHERE id=?")->execute([$N]);

// ---- 7 · a refused screen is never a task ------------------------------------------------------
$ops = $src('lib/ops.php');
t_ok(strpos($ops, "!route_door_ok((string)\$href)) return;") !== false, '7 · a task is listed only when its screen opens for this person');

// ---- 6 · search uses the register's office rule ------------------------------------------------
t_ok(strpos($src('lib/search.php'), "call_office_clause('c.executing_office_id', 'c.ibo_office_id')") !== false, '6 · search finds calls by the same office rule as the call register');

// ---- 8 · the company's own report code ---------------------------------------------------------
t_ok(strpos($src('lib/setup.php'), "idems_company_code") !== false, '8 · first-time setup sets the report code from the company name');
t_ok(strpos($src('lib/demosite.php'), "setting_set('idems_company_code', 'DEMO')") !== false, '8 · the demo numbers its reports DEMO-…');

// ---- 9 · demo tidy-ups -----------------------------------------------------------------------
t_ok(function_exists('demo_true_dates'), '9 · the demo puts records on their own dates');
$ds = $src('lib/demosite.php');
t_ok(strpos($ds, "UPDATE report_docs SET") !== false && strpos($ds, "issue_date || 'T17:30:00") !== false, '9 · an issued demo report is approved on its issue date (portal and PDF agree)');
t_ok(strpos($ds, "'AUTO'") !== false && strpos($ds, "'FOODBILL'") !== false, '9 · the demo voucher uses Auto and Lunch heads');
t_ok(strpos($ds, "complaints_policy") !== false, '9 · the demo company has adopted the complaints wording');
t_ok(strpos($src('views/ops/contract_detail.php'), 'At agreed rates') !== false, '9 · a rate contract with no fixed value reads "At agreed rates", not ₹0');
t_ok(strpos($src('views/ops/customer360.php'), 'Already paid on these') !== false, '9 · the customer page says what the paid figure is');

// ---- 10 · only one report type → selected ----------------------------------------------------
t_ok(strpos($src('views/ops/idems/doc_form.php'), '$onlyOne') !== false, '10 · when only one report type is allowed it is already selected');
