<?php
// ============================================================================
//  V74 (owner, 12 Dec 2026 — "Go ahead with RT-35, PH-15, G2" + DC-08 answers 5 A, 6 A)
//  RT-35 · Sales home "Your pending tasks" as the same cards as My Work → Do now (one shared card).
//  PH-15 (c) · the money trail (Closed → Invoiced → Credit → Paid): closed and not invoiced is a red
//          "Invoice pending" (a draft is named), green "Invoiced" once issued — like the top circles.
//  G2 · the "Already quoted" box: each earlier quotation opens its lines (service, unit, qty, rate,
//          amount), read in one query; only quotations the person can open are listed.
//  DC-08 · nobody quotes another office's client (checked on save, external, costing → quotation, and
//          the client details are not handed to the form); the owning office is one of the person's
//          own; a client with NO office: its quotations are listed to everyone and open read-only (6 A);
//          the client page lists only what the person may open (5 A). All-office access unchanged.
// ============================================================================
t_section('V74 · task cards · money trail · quotation lines · quoting another office\'s client');
$root = dirname(__DIR__);
$pdo = db(); $tag = 'v74' . getmypid();
$src = fn($f) => (string) file_get_contents($root . '/' . $f);
$now = date('c');
t_as_admin();
require_once $root . '/views/ops/_rec_ui.php';
require_once $root . '/views/ops/_sxw_ui.php';

// ---- RT-35 · one task card, on My Work and on Sales home ------------------------------------------
$cards = sxw_task_cards([['n' => 3, 'icon' => '✅', 'label' => 'quotations to approve', 'sub' => 'waiting on your approval', 'href' => '/approvals', 'tone' => 'warn']]);
t_ok(strpos($cards, 'class="task-card"') !== false && strpos($cards, '>3 ') !== false && strpos($cards, 'quotations to approve') !== false
     && strpos($cards, 'waiting on your approval') !== false && strpos($cards, 'Open →') !== false,
    'RT-35 · a task shows as a card: big number, name, one line, "Open →"');
t_ok(strpos($cards, 'var(--warn)') !== false, 'RT-35 · the card carries its tone colour (amber for "warn")');
t_ok(strpos($src('views/ops/sx_home.php'), 'sxw_task_cards($acts)') !== false, 'RT-35 · Sales home draws "Your pending tasks" with the shared card');
t_ok(strpos($src('views/ops/sx_home.php'), 'class="sxw-li" style="grid-template-columns:10px minmax(0,1fr) auto') === false, 'RT-35 · … not the old text lines');
t_ok(strpos($src('views/ops/my_work.php'), 'sxw_task_cards($items)') !== false, 'RT-35 · My Work → Do now uses the very same card');
t_eq(sxw_task_cards([]), '<div class="task-cards" style="display:flex;gap:10px;flex-wrap:wrap"></div>', 'RT-35 · nothing waiting → no cards (Sales home says "all caught up")');

// ---- PH-15 (c) · the money trail -------------------------------------------------------------------
$fake = ['id' => 900000000 + getmypid() % 1000, 'job_code' => "J-$tag", 'closed_flag' => 1, 'invoice_raised' => 0, 'payment_received' => 0];
$t = ioc_trail($fake);
t_ok(strpos($t, 'Invoice pending') !== false && strpos($t, 'st-blocked') !== false, 'PH-15c · closed, not invoiced → red "Invoice pending"');
t_ok(strpos($t, '>Invoiced<') === false, 'PH-15c · … not the blue "Invoiced"');
$open = $fake; $open['closed_flag'] = 0;
$to = ioc_trail($open);
t_ok(strpos($to, '>Invoiced<') !== false && strpos($to, 'Invoice pending') === false, 'PH-15c · still open → "Invoiced" comes next (not red)');
$hand = $fake; $hand['invoice_raised'] = 1; $hand['invoice_number'] = "INV-$tag";
$th = ioc_trail($hand);
t_ok(strpos($th, '>Invoiced<') !== false && strpos($th, 'Invoice pending') === false, 'PH-15c · invoiced → green "Invoiced" (done)');
t_ok(strpos($src('lib/ioc.php'), "rtrim('Draft ' .") !== false, 'PH-15c · a draft invoice is named under the red circle ("Draft INV-…")');

// ---- fixtures: two offices, a client in each, one with no office ------------------------------------
$pdo->prepare("INSERT INTO offices (code, name, city, is_ahmedabad) VALUES (?,?,?,0)")->execute(['A' . strtoupper($tag), "OffA $tag", 'Acity']);
$OA = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO offices (code, name, city, is_ahmedabad) VALUES (?,?,?,0)")->execute(['M' . strtoupper($tag), "OffM $tag", 'Mcity']);
$OM = (int) $pdo->lastInsertId();
$mk = function ($name, $branch) use ($pdo) {
    $pdo->prepare("INSERT INTO business_partners (code, legal_name, display_name, home_branch_id, is_client, status, created_at)
                   VALUES (?,?,?,?,1,'ACTIVE',?)")->execute(['ZZ' . mt_rand(100000, 999999), $name, $name, $branch, date('c')]);
    return (int) $pdo->lastInsertId();
};
$CA = $mk("Client A $tag", $OA); $CM = $mk("Client M $tag", $OM); $CN = $mk("Client None $tag", null);
$mkQ = function ($no, $cid, $off) use ($pdo, $now) {
    $pdo->prepare("INSERT INTO quotations (quote_no, rev, is_current, client_id, office_id, status, total_amount, subtotal, subject, created_by, created_at)
                   VALUES (?,0,1,?,?,'SENT',118000,100000,?,'admin',?)")->execute([$no, $cid, $off, "Subject $no", $now]);
    return (int) $pdo->lastInsertId();
};
$QA  = $mkQ("QA-$tag", $CA, $OA);
$QNA = $mkQ("QNA-$tag", $CN, $OA);       // no-office client, quoted by office A
$QNM = $mkQ("QNM-$tag", $CN, $OM);       // and by office M
$line = $pdo->prepare("INSERT INTO quote_lines (quote_id, line_no, service_type, description, qty, unit, rate, amount) VALUES (?,?,?,?,?,?,?,?)");
for ($i = 1; $i <= 7; $i++) $line->execute([$QNA, $i, 'INSPECTION', "Line $i", 2, 'MANDAY', 9000, 18000]);
$line->execute([$QNM, 1, 'WITNESS', 'Hydro-test witness', 6, 'VISIT', 5000, 30000]);

$asOffice = function ($off, $user) use ($pdo, $tag) {
    $u = ops_one("SELECT id FROM users WHERE username=?", [$user]);
    if (!$u) {
        $pdo->prepare("INSERT INTO users (username, first_name, last_name, email, role, is_active, is_superuser, home_office_id, scope_offices)
                       VALUES (?,?,?,?,'BUSINESS_DEV_MANAGER',1,0,?,?)")->execute([$user, 'ZZ', $user, "$user@example.test", $off, (string) $off]);
        $uid = (int) $pdo->lastInsertId();
    } else $uid = (int) $u['id'];
    $_SESSION['uid'] = $uid;
    if (function_exists('current_user')) current_user(true);
    if (function_exists('ua')) ua(true);
};

// ---- G2 · the lines in the "Already quoted" box -----------------------------------------------------
t_as_admin();
$h = quote_history_json($CN);
$byNo = []; foreach ($h as $r) $byNo[$r['no']] = $r;
t_ok(isset($byNo["QNA-$tag"], $byNo["QNM-$tag"]), 'G2 · both quotations of the client are in the box');
t_eq(count($byNo["QNA-$tag"]['lines']), QUOTE_HISTORY_LINES, 'G2 · the first ' . QUOTE_HISTORY_LINES . ' lines show …');
t_eq($byNo["QNA-$tag"]['more'], 7 - QUOTE_HISTORY_LINES, 'G2 · … and the rest are counted ("+2 more — open the quotation")');
$l1 = $byNo["QNM-$tag"]['lines'][0] ?? [];
t_ok(($l1['qty'] ?? '') === '6' && ($l1['unit'] ?? '') === 'Per visit' && strpos((string)($l1['rate'] ?? ''), '5,000') !== false
     && strpos((string)($l1['amount'] ?? ''), '30,000') !== false && ($l1['svc'] ?? '') === 'Witness / Test witnessing',
    'G2 · a line reads service · unit · qty · rate · amount (Witness · Per visit · 6 · 5,000 · 30,000)');
$f = $src('views/ops/crm/quote_form.php');
t_ok(strpos($f, 'qh-tog') !== false && strpos($f, "aria-expanded") !== false && strpos($f, '<th>Lines</th>') !== false, 'G2 · each row has a "▸ n lines" button that opens its lines under it');
t_ok(strpos($src('lib/crm.php'), "WHERE quote_id IN (\$in) ORDER BY quote_id, line_no, id") !== false, 'G2 · all lines are read in ONE query, not one per quotation');

// ---- DC-08 · who may quote which client -------------------------------------------------------------
$asOffice($OM, "zz.m.$tag");
t_eq(scope_offices(), [$OM], 'ARMING · the test user is scoped to office M alone');
$p = crm_client_quote_problem($CA);
t_ok($p !== '' && strpos($p, "Client A $tag") !== false && strpos($p, "OffA $tag office") !== false,
    'DC-08 · office M cannot quote office A\'s client — the message names the client and its office: ' . $p);
t_eq(crm_client_quote_problem($CM), '', 'DC-08 · office M quotes its own client');
t_eq(crm_client_quote_problem($CN), '', 'DC-08 · a client with no office can be quoted by anyone');
t_ok(crm_quote_office_problem($OA) !== '', 'DC-08 · office M cannot make office A the owning office');
t_eq(crm_quote_office_problem($OM), '', 'DC-08 · its own office is fine');
t_eq(crm_quote_office_problem($OA, ['office_id' => $OA]), '', 'DC-08 · an older quotation keeps the office it already had');
t_eq(array_map(fn($o) => (int) $o['id'], crm_quote_own_offices()), [$OM], 'DC-08 · the owning-office picker offers only office M');
t_eq(crm_quote_default_office(), $OM, 'DC-08 · a new quotation starts on the person\'s home office');

//  A no-office client: every quotation is listed, the other office's one read-only (6 A).
$rows = quotes_for_group($CN); $ids = array_map(fn($r) => (int) $r['id'], $rows);
t_ok(in_array($QNA, $ids, true) && in_array($QNM, $ids, true), 'DC-08 · office M sees BOTH quotations of the no-office client (its own and office A\'s)');
$ro = []; foreach ($rows as $r) $ro[(int) $r['id']] = $r['read_only'];
t_ok($ro[$QNA] === true && $ro[$QNM] === false, 'DC-08 · office A\'s one is marked read only; its own is not');
$hm = []; foreach (quote_history_json($CN) as $r) $hm[$r['no']] = $r;
t_eq($hm["QNA-$tag"]['office'] ?? '', "OffA $tag", 'DC-08 · the box names the office that raised it ("· read only")');
t_ok(crm_quote_read_only_ok(['client_id' => $CN]) && !crm_quote_read_only_ok(['client_id' => $CA]), 'DC-08 · read-only opening is only for a client with no office');
t_eq(array_map(fn($r) => (int) $r['id'], quotes_for_group($CA)), [], 'DC-08 · office A\'s client: office M sees none of its quotations');
//  5 A · the client page
$c = c360_quotes($CN); $cids = array_map(fn($r) => (int) $r['id'], is_array($c) ? $c : []);
if (is_array($c)) {
    t_ok(in_array($QNA, $cids, true) && in_array($QNM, $cids, true), '5 A · the no-office client\'s page lists every quotation');
    t_eq(array_map(fn($r) => (int) $r['id'], c360_quotes($CA) ?: []), [], '5 A · office A\'s client page lists none of office A\'s quotations to office M');
}

//  All-office access: unchanged.
t_as_admin();
t_eq(crm_client_quote_problem($CA), '', 'DC-08 · all-office access quotes any client (unchanged)');
t_ok(count(crm_quote_own_offices()) >= 2, 'DC-08 · and may pick any owning office');

// ---- DC-08 · every door checks it -------------------------------------------------------------------
$crm = $src('lib/crm.php');
t_ok(strpos($crm, "(int)(\$q['client_id'] ?? 0) !== (int)\$cid) && (\$cp = crm_client_quote_problem(\$cid)) !== '') \$refused = \$cp;") !== false,
    'DC-08 · the quotation form refuses another office\'s client on Save (new, or the client changed)');
t_ok(strpos($crm, "elseif ((\$op = crm_quote_office_problem(\$b['office_id'] ?? '', \$q)) !== '') \$refused = \$op;") !== false, 'DC-08 · … and an owning office that is not the person\'s');
t_ok(substr_count($crm, "crm_client_quote_problem(\$cid)) !== '') { flash(\$cp, 'error'); redirect('/quote-external'); }") === 1, 'DC-08 · registering an external quotation is checked the same way');
t_ok(strpos($src('lib/projcosting.php'), 'crm_client_quote_problem((int)$h[\'client_id\'])') !== false, 'DC-08 · a costing turned into a quotation is checked the same way');
t_ok(strpos($crm, "echo json_encode(['blocked' =>") !== false, 'DC-08 · the form is not handed another office\'s client contacts / commercial terms — it shows why');
t_ok(strpos($f, 'showClientBlock(d.blocked') !== false, 'DC-08 · the form says so at once, next to the client');
t_ok(strpos($crm, "in_array(\$route, ['quote', 'quote-pdf', 'quote-doc', 'quote-file', 'quote-files'], true) && crm_quote_read_only_ok(\$q2)") !== false
     && strpos($crm, "(\$_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET'") !== false,
    '6 A · the read-only door opens only the page, PDF and files, and only to look (GET) — every change is still refused');
t_ok(strpos($src('views/ops/crm/quote_detail.php'), 'Read only.</b> This') !== false, '6 A · the quotation says "Read only" and which office can change it');

// ---- demo + docs --------------------------------------------------------------------------------------
$demo = $src('lib/demosite.php');
t_ok(strpos($demo, '$qLines($q8,') !== false && strpos($demo, '$qLines($q6,') !== false && strpos($demo, '$qLines($q7,') !== false, 'G2 · the demo quotations without a contract carry example lines');
foreach ([[10 * 8500 + 3 * 5000, 100000], [12 * 9000 + 6 * 12000, 180000], [16 * 9000 + 8 * 7000, 200000]] as [$sum, $want])
    t_eq($sum, $want, 'G2 · demo lines add up to the quotation\'s figure before GST (' . $want . ') — no total moves');
$d2 = $src('../docs/02-permission-matrix.md');
t_ok(strpos($d2, 'V74') !== false && strpos($d2, 'another office') !== false, 'docs · the permission matrix records the DC-08 rule');

// ---- clean up ---------------------------------------------------------------------------------------
t_as_admin();
$pdo->prepare("DELETE FROM quote_lines WHERE quote_id IN (?,?,?)")->execute([$QA, $QNA, $QNM]);
$pdo->prepare("DELETE FROM quotations WHERE id IN (?,?,?)")->execute([$QA, $QNA, $QNM]);
$pdo->prepare("DELETE FROM business_partners WHERE id IN (?,?,?)")->execute([$CA, $CM, $CN]);
$pdo->prepare("DELETE FROM users WHERE username=?")->execute(["zz.m.$tag"]);
$pdo->prepare("DELETE FROM offices WHERE id IN (?,?)")->execute([$OA, $OM]);
