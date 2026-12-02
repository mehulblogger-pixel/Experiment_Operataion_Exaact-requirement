<?php
// ============================================================================
//  Owner, 1 Dec 2026 — Operations test book results:
//    CP-01  the call number started "DAB" (office with no short code)
//    S-04   a company workspace had no Product category list in Masters
//    Q-04   only "Your pending tasks" — "Your next actions" removed everywhere
//    Q-06   the whole signature chain on a contract
//    IC-14  vendors by their plain name
//    CP-05  call page tabs all visible on a phone
//    Q-01   quotation: where is the inspection, several vendors, sites fill, line BU
// ============================================================================
t_section('Owner results 1 Dec 2026 — call number, product list, pending tasks, signature chain, quotation sites');
$root = dirname(__DIR__);
$src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$pdo = db(); t_as_admin();
$tag = 'zo1' . getmypid();

// ---- CP-01 ------------------------------------------------------------------------
$offs = [];
try {
    foreach ([['Ahmedabad ' . $tag, ''], ['Mumbai ' . $tag, ''], ['Vadodara ' . $tag, 'BRD']] as [$nm, $code]) {
        $pdo->prepare("INSERT INTO offices (name, code, is_active) VALUES (?,?,1)")->execute([$nm, $code]); $offs[] = (int) $pdo->lastInsertId();
    }
    t_eq([branch_abbr($offs[0]), branch_abbr($offs[1]), branch_abbr($offs[2])], ['AHM', 'MUM', 'BRD'],
         'CP-01 · an office with no short code uses the first three letters of its name (Ahmedabad → AHM, not DAB); a code typed is used as typed');
} finally { foreach ($offs as $id) $pdo->prepare("DELETE FROM offices WHERE id=?")->execute([$id]); }
t_ok(strpos($src('views/ops/hierarchy.php'), 'Short code <span class="muted">— starts every number') !== false, 'CP-01 · the office form says what the short code is for');

// ---- S-04 -------------------------------------------------------------------------
t_ok(strpos($src('lib/lookups.php'), "['product', 'Product category', defined('PRODUCT_CATS') ? PRODUCT_CATS : []") !== false,
     'S-04 · every company with Operations (or Sales) gets the Product category list in Masters, with the built-in codes');
t_ok((bool) lk_type('product'), 'S-04 · the list exists here');

// ---- Q-04 -------------------------------------------------------------------------
$gs = $src('views/ops/_glance_strip.php');
t_ok(strpos($gs, "foreach (\$gsGlance['actions']") === false && strpos($gs, "if (\$gsGlance['mgmt']): ?>") !== false, 'Q-04 · the ranked "Your next actions" list is no longer drawn (only the managers\' pulse)');
$hits = [];
foreach (glob($root . '/views/{,*/,*/*/}*.php', GLOB_BRACE) as $f) {
    foreach (file($f) as $n => $line) if (strpos($line, 'Your next actions') !== false && !preg_match('~^\s*(//|\*|<\?php\s*//)~', $line)) $hits[] = basename($f) . ':' . ($n + 1);
}
t_eq($hits, [], 'Q-04 · no screen shows a "Your next actions" heading');
t_ok(strpos($src('views/ops/sx_home.php'), "rec_card_open('Your pending tasks'") !== false && strpos($src('views/ops/area_home.php'), 'ops_render_pending_tasks()') !== false,
     'Q-04 · Sales home and the area homes show "Your pending tasks"');

// ---- Q-06 -------------------------------------------------------------------------
$keys = ['contract_open_signatures', 'contract_same_person', 'contract_sig1_roles', 'contract_sig1_user', 'contract_sig2_roles', 'contract_sig2_user'];
$was = []; foreach ($keys as $k) $was[$k] = (string) setting_get($k, '');
try {
    setting_set('contract_open_signatures', '2'); foreach (array_slice($keys, 1) as $k) setting_set($k, '');
    $c = ['id' => 0, 'branch_id' => 0, 'mgr_endorsed_by' => 'Asha Rao', 'mgr_endorsed_by_id' => 99999, 'mgr_endorsed_at' => '2026-12-01T10:12:00+05:30', 'bm_approved_at' => ''];
    $ch = contract_sig_chain($c);
    t_eq(array_column($ch, 'state'), ['done', 'now'], 'Q-06 · first signature given → step 1 done, step 2 waiting now');
    t_eq([$ch[0]['name'], $ch[0]['by'], $ch[1]['name']], ['First signature', 'Asha Rao', 'Final approval'], 'Q-06 · each step is named, with who signed');
    $html = contract_sig_chain_html($ch);
    //  Owner, 2 Dec 2026 (step lists → circles, answer 2): one circle per signature —
    //  Signed (green ✓) · Waiting; the who / when is in the circle's detail.
    t_ok(strpos($html, '✓') !== false && strpos($html, '<span class="sbar-st">Signed</span>') !== false && strpos($html, '<span class="sbar-st">Waiting</span>') !== false
         && strpos($html, 'Given by <b>Asha Rao</b>') !== false && strpos($html, 'Waiting with <b>') !== false,
         'Q-06 · drawn as circles: ✓ Signed (given by …) / Waiting (with …)');
    $c['bm_approved_at'] = '2026-12-01T11:00:00+05:30'; $c['bm_approved_by'] = 'Vikram Shah';
    t_eq(array_column(contract_sig_chain($c), 'state'), ['done', 'done'], 'Q-06 · both given → both done');
    setting_set('contract_open_signatures', '3');
    t_eq(count(contract_sig_chain(['id' => 0, 'mgr_endorsed_at' => '', 'bm_approved_at' => ''])), 3, 'Q-06 · three signatures → three steps');
} finally { foreach ($was as $k => $v) setting_set($k, $v); }
t_ok(strpos($src('views/ops/_contract_sign.php'), 'contract_sig_chain_html($sgChain, $sgCompact)') !== false
  && strpos($src('views/ops/approvals.php'), 'contract_sig_chain_html(contract_sig_chain($it), true)') !== false
  && strpos($src('views/ops/contract_detail.php'), 'Opening signatures') !== false,
     'Q-06 · shown on the quotation, Contract openings, Approvals and the contract page');

// ---- IC-14 ------------------------------------------------------------------------
t_ok(strpos($src('lib/ops.php'), "' — near ' . \$v['office_name']") === false, 'IC-14 · no "— near <office>" after a vendor\'s name');

// ---- CP-05 ------------------------------------------------------------------------
$css = $src('assets/css/app.css');
t_ok(strpos($css, ".tabbar.stepper.numbered{display:grid;grid-template-columns:repeat(3,minmax(0,1fr))") !== false && strpos($css, 'min-height:48px') !== false,
     'CP-05 · on a phone the call page tabs are a grid of 3 per row, every tab on screen, 48 px tall');

// ---- Q-01 -------------------------------------------------------------------------
$qf = $src('views/ops/crm/quote_form.php');
t_ok(strpos($qf, 'name="insp_where" value="VENDOR"') !== false && strpos($qf, 'name="insp_where" value="CLIENT"') !== false, 'Q-01 · "Where is the inspection?" — vendor works or the client\'s own premises');
t_ok(strpos($qf, 'id="qv_pick"') !== false && strpos($qf, 'name="vendor_id" id="qv_main"') !== false, 'Q-01 · several vendors; the first stays the quotation\'s vendor (carried to the call)');
t_ok(strpos($qf, "function apply(tr, force)") !== false, 'Q-01 · each line starts with the header\'s business unit');
t_ok(strpos($src('lib/crm.php'), "if (function_exists('partner_readable') && !partner_readable(\$pid)) {") !== false,
     'Q-01 · another office\'s vendor is picked by name; its address stays with its own office');
$doc = (string) file_get_contents(dirname($root) . '/docs/02-permission-matrix.md');
t_ok(strpos($doc, '19ab11.') !== false, 'docs/02 records these changes');
if (function_exists('t_as_nobody')) t_as_nobody();
