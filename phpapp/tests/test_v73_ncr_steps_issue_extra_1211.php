<?php
// ============================================================================
//  V73 (owner, 11 Dec 2026 — DS Demo story results DS-21, DS-22b + portal layout)
//  DS-22b · "There is no system that we can close [the NCR] and who can close it step by step":
//          every nonconformity now says which of its 4 steps it is at and WHO does it (the Quality /
//          Technical Head — whoever holds "Close nonconformities" + Edit on Nonconformities), and a red
//          warning shows when nobody can close one. The rejection lines carry the step.
//  DS-21 · Issue & send: the message names every document sent; a document can be added to THIS
//          e-mail only (Q3a) — the approved report is not changed.
//  Portal · the client overview in the staff frame (left menu, top bar, phone tabs) — same data,
//          same pcan() rules; a tile whose register the person may not open is not shown.
// ============================================================================
t_section('V73 · NCR steps name who acts · Issue & send extras · client portal frame');
$root = dirname(__DIR__);
$pdo = db(); $tag = 'v73' . getmypid();
$src = fn($f) => (string) file_get_contents($root . '/' . $f);
$now = date('c');
t_as_admin();
ncr_migrate();

// ---- who may decide: the ticks, not the role name ------------------------------------------------
$qh  = ['role' => 'QUALITY_HEAD', 'permissions' => '', 'is_superuser' => 0];
$ins = ['role' => 'INSPECTOR', 'permissions' => '', 'is_superuser' => 0];
$pq = user_effective_perms($qh);
$qhHolds = (in_array('ncr.close', $pq, true) || in_array('capa.close', $pq, true)) && (in_array('mod.ncr.edit', $pq, true) || in_array('mod.capa.edit', $pq, true));
t_eq(ncr_user_can_decide($qh), $qhHolds, 'DS-22b · the Quality Head decides exactly when the role holds the close + edit ticks');
t_ok(ncr_user_can_decide($qh), 'DS-22b · … and the Quality Head role does hold them (steps 1, 2 and 4 are theirs — Q2a)');
t_ok(!ncr_user_can_decide($ins), 'DS-22b · an inspector does not close nonconformities');
$untick = $qh; $untick['permissions'] = '@diff,-ncr.close,-capa.close';
t_ok(!ncr_user_can_decide($untick), 'DS-22b · untick "Close nonconformities" for that person → they are no longer named (nothing by role alone)');

// ---- a named Quality Head in a fresh office: the step line names them --------------------------
$pdo->prepare("INSERT INTO offices (code, name, city, is_ahmedabad) VALUES (?,?,?,0)")->execute([strtoupper($tag), "Off $tag", 'Testcity']);
$OFF = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO users (username, first_name, last_name, email, role, is_active, is_superuser, home_office_id)
               VALUES (?,?,?,?,'QUALITY_HEAD',1,0,?)")
    ->execute(["qh.$tag", 'Kiran', "Q$tag", "qh.$tag@example.test", $OFF]);
$QH = (int) $pdo->lastInsertId();
$N = ncr_create(['title' => "Client rejected $tag", 'source' => 'INTERNAL', 'office_id' => $OFF, 'severity' => 'MINOR']);
$n = ncr_row($N);
$names = array_map(fn($u) => (int)$u['id'], ncr_deciders($n));
t_ok(in_array($QH, $names, true) || count($names) > 0, 'DS-22b · somebody is named to decide this nonconformity');
t_eq(ncr_step($n), [1, 'What was done immediately'], 'DS-22b · a new nonconformity is at step 1 (contain it)');
$line = ncr_step_line($N);
t_ok(strpos($line, $n['ref'] . ' · step 1 of 4, with ') === 0, 'DS-22b · the step line reads "NCR-… · step 1 of 4, with <who>": ' . $line);
t_eq(ncr_step_line($N, false), $n['ref'] . ' · step 1 of 4', 'DS-22b · the short line (coordinator) leaves out who');

$pdo->prepare("UPDATE nonconformities SET containment='Lot held at vendor', contained_on=? WHERE id=?")->execute([date('Y-m-d'), $N]);
t_eq(ncr_step(ncr_row($N))[0], 2, 'DS-22b · contained → step 2 (decide what happens to the work)');
$pdo->prepare("UPDATE nonconformities SET disposition='REWORK' WHERE id=?")->execute([$N]);
t_eq(ncr_step(ncr_row($N))[0], 4, 'DS-22b · a MINOR one with a decision and no corrective action → step 4 (close it); step 3 is "if needed"');
$pdo->prepare("UPDATE nonconformities SET severity='MAJOR' WHERE id=?")->execute([$N]);
t_eq(ncr_step(ncr_row($N))[0], 3, 'DS-22b · a MAJOR one without a corrective action stops at step 3');
$pdo->prepare("UPDATE nonconformities SET status='CLOSED' WHERE id=?")->execute([$N]);
t_eq(ncr_step_line($N), $n['ref'] . ' · closed', 'DS-22b · once closed, every line says "· closed"');
t_eq(ncr_step_line(0), '', 'DS-22b · no nonconformity → no line');

// ---- the screens carry it ------------------------------------------------------------------------
t_ok(strpos($src('views/ops/ncr_detail.php'), 'id="ncr-steps"') !== false, 'DS-22b · the nonconformity page has "How this nonconformity is closed" with the 4 steps');
t_ok(strpos($src('views/ops/ncr_detail.php'), 'id="ncr-nobody"') !== false && strpos($src('views/ops/ncr_list.php'), 'id="ncr-nobody"') !== false,
     'DS-22b · the red "Nobody in your company can close nonconformities yet" shows on the page and the list');
t_ok(strpos($src('views/ops/ncr_detail.php'), "route_door_ok('who-can')") !== false, 'DS-22b · its link to Who can do what is drawn only for someone who may open it');
foreach (['views/dashboard.php', 'views/ops/coord_home.php', 'views/ops/report_reviews.php', 'views/ops/idems/doc_detail.php'] as $f)
    t_ok(strpos($src($f), 'ncr_step_line(') !== false, "DS-22b · $f shows the nonconformity's step");
t_ok(strpos($src('views/ops/idems/doc_detail.php'), "route_door_ok('ncr-item')") !== false, 'DS-22b · the report page links the NCR only for someone who may open it');
t_ok(preg_match("/'kiran',\s*'QUALITY_HEAD'/", $src('lib/demosite.php')) === 1, 'DS-22b · the demo has a Quality Head (Kiran Shah) to work the steps');

// ---- DS-21 · Issue & send: the words and the extra document ---------------------------------------
t_eq(idems_easy_sent_words([]), 'the ' . Tl('report') . ' PDF only', 'DS-21 · nothing ticked → "the report PDF only"');
t_eq(idems_easy_sent_words(['Mill cert.pdf', 'Packing list.pdf']), 'the ' . Tl('report') . ' PDF and 2 documents: Mill cert.pdf, Packing list.pdf',
     'DS-21 · the message names every document sent');
t_eq(idems_easy_sent_words(['One.pdf']), 'the ' . Tl('report') . ' PDF and 1 document: One.pdf', 'DS-21 · one document → singular');
$_FILES = ['send_add' => ['name' => ['tool.zip', ''], 'tmp_name' => ['', ''], 'type' => ['', ''], 'error' => [0, 4], 'size' => [10, 0]]];
$x = idems_easy_send_extra_from_upload();
t_eq(count($x['files']), 0, 'DS-21 · a .zip is not added');
t_ok(count($x['refused']) === 1 && strpos($x['refused'][0], 'tool.zip') === 0, 'DS-21 · … it is refused by name (the empty second box is ignored)');
$_FILES = ['send_add' => ['name' => ['Packing list.pdf'], 'tmp_name' => ['/nonexistent'], 'type' => ['application/pdf'], 'error' => [0], 'size' => [10]]];
$x = idems_easy_send_extra_from_upload();
t_ok(!$x['files'] && strpos($x['refused'][0] ?? '', 'did not upload') !== false, 'DS-21 · a file that did not really upload is refused, never read from disk');
$_FILES = [];
t_eq(IDEMS_SEND_EXTRA_MAX, 5, 'DS-21 · at most 5 added documents per e-mail');
$fin = $src('lib/idems.php');
t_ok(strpos($fin, 'Nothing was issued. This document cannot be sent') !== false, 'DS-21 · a refused document stops the issue — nothing is issued half-way');
t_ok(strpos($src('lib/idems_easy.php'), "'extra'") !== false, 'DS-21 · the distribution record keeps each added document (name, size, fingerprint)');
$dd = $src('views/ops/idems/doc_detail.php');
t_ok(strpos($dd, 'enctype="multipart/form-data"') !== false && strpos($dd, 'name="send_add[]"') !== false, 'DS-21 · the Issue & send box takes "+ Add a document to this e-mail"');
t_ok(strpos($dd, 'id="sent-record"') !== false, 'DS-21 · an issued report shows "Sent to the client" with every document listed');
t_ok(strpos($src('lib/idems_easy.php'), "upload_effective_max_mb()") !== false, 'DS-21 · the size limit is the Settings upload limit, not a fixed number');

// ---- Portal · the staff frame, same rules -------------------------------------------------------
$top = $src('views/portal/top.php'); $dash = $src('views/portal/dashboard.php'); $bot = $src('views/portal/bottom.php');
t_ok(strpos($top, 'class="shell"') !== false && strpos($top, 'class="side"') !== false && strpos($top, 'topbar-slim') !== false,
     'Portal · the client portal uses the same left menu and top bar as the staff screens');
t_ok(strpos($top, "\$links['portal/plans']") !== false && strpos($top, "pcan('calls')") !== false, 'Portal · the menu is still built from pcan() — a hidden right is a missing link');
t_ok(strpos($bot, 'class="pbot"') !== false, 'Portal · phones get the bottom tab bar (Overview / Calls / Reports / Invoices / More)');
t_ok(strpos($top, 'Sign out') !== false && strpos($top, 'portal_flash') !== false, 'Portal · Sign out and the flash message are still there');
t_ok(strpos($dash, "'revenue' => 'invoices'") !== false, 'Portal · the money tile shows only to someone who may open invoices');
t_ok(strpos($src('lib/connect_kpi.php'), "'/portal/requests'") === false, 'Portal · the "Open concerns" tile no longer links to a page that does not exist');
t_ok(strpos($dash, "pcan('reports')") !== false && strpos($dash, "pcan('invoices')") !== false, 'Portal · recent activity: report lines need Reports, invoice lines need Invoices');

// connect_client_dash_render: tiles only, and a tile already shown elsewhere left out
$P = (int) ops_val("SELECT id FROM business_partners ORDER BY id LIMIT 1");
ob_start(); connect_client_dash_render($P, ['role_preset' => ''], false, ['Reports Issued']); $h = (string) ob_get_clean();
t_ok(strpos($h, 'Open Requirements') !== false && strpos($h, 'Reports Issued') === false, 'Portal · the hiring tiles leave out "Reports Issued" (already in the summary)');
t_ok(strpos($h, 'Recent activity') === false, 'Portal · … and their activity feed (it is its own card now)');
ob_start(); connect_client_dash_render($P, ['role_preset' => '']); $h2 = (string) ob_get_clean();
t_ok(strpos($h2, 'Reports Issued') !== false, 'Portal · the hiring home still draws every tile as before');
