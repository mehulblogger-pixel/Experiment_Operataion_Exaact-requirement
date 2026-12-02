<?php
// ============================================================================
//  Owner, 2 Dec 2026 — "This type of tables I asked you to remove from all
//  screens": the seven step lists still drawn as a tall stack become the one step
//  bar, and who is sent to "Welcome". Answers 1 Ok · 2 Ok · 3 A · 4 Ok:
//    1  Welcome "Getting started" and the admin's Setup "Get started" as circles
//    2  dashboard "Finish setting up", Org "Start here", contract signatures and
//       the costing approval trail as circles
//    3  A — only the person who can finish setup is sent to it at sign-in;
//       everyone else goes straight to their own Home
//    4  the go-live checklist, close / invoice-readiness conditions, tick-it-yourself
//       checklists and the hiring-request table stay as they are
// ============================================================================
t_section('Owner 2 Dec 2026 — every remaining step list as circles; who is sent to Welcome');
$root = dirname(__DIR__);
$src = fn($rel) => (string) file_get_contents($root . '/' . $rel);

// ---- 1 ----
t_ok(strpos($src('views/ops/welcome.php'), "echo stepbar(\$bar, ['id' => 'onb', 'aria' => 'Getting started']);") !== false, '1 · Welcome "Getting started" is the step bar');
t_ok(strpos($src('views/ops/welcome.php'), 'flex-direction:column;gap:10px') === false, '1 · …and no longer a stack of boxes');
t_ok(strpos($src('views/ops/cockpit_home.php'), "echo stepbar(\$ckBar, ['id' => 'ckgs', 'aria' => 'Get started']);") !== false
  && strpos($src('views/ops/cockpit_home.php'), "\$ckShort = ['Tell us what your company does' => 'Profile'") !== false, '1 · the admin\'s Setup "Get started": Profile · Team · People · First call · Requirement · Bench');

// ---- 2 ----
$steps = [];
foreach (['Say who you are', 'Set your currency and financial year', 'Set up your offices', 'Check the designation list', 'Check the department list',
          'Add the people who sign in', 'Give everyone a home office', 'Check who can do what', 'Turn on e-mail', 'Decide who approves a hire'] as $i => $t)
    $steps[] = ['n' => $i + 1, 'title' => $t, 'why' => 'why ' . $i, 'state' => $i < 3 ? 'done' : 'not yet', 'href' => '/x' . $i, 'cta' => 'Open ' . $i, 'done' => $i < 3];
$h = ops_setup_bar($steps, 'tsj');
t_eq(substr_count($h, 'class="sbar-step'), 10, '2 · "Finish setting up": one circle per step');
t_ok(strpos($h, 'class="sbar sbar-many"') !== false, '2 · more than six circles slide sideways on a phone (never squeezed)');
t_ok(strpos($h, '<span class="sbar-cap">Company</span>') !== false && strpos($h, '<span class="sbar-cap">Titles</span>') !== false && strpos($h, '<span class="sbar-cap">Home office</span>') !== false,
     '2 · short names under the circles (Company · … · Titles · … · Home office …)');
t_ok(preg_match('#id="tsj-p3" aria-labelledby="tsj-t3">#', $h) === 1 && strpos($h, 'Open 3</a>') !== false && strpos($h, 'why 3') !== false,
     '2 · the first step not done opens by itself, with the same sentence and button as the old row');
t_eq(stepbar([['short' => 'a', 'state' => 'done'], ['short' => 'b', 'state' => 'todo']]) !== '' && strpos(stepbar([['short' => 'a', 'state' => 'done']]), 'sbar-many') === false, true, '2 · six or fewer circles stay on one row');
t_ok(strpos($src('views/dashboard.php'), "ops_setup_bar(\$sjSteps, 'sj')") !== false && strpos($src('views/ops/hierarchy.php'), "ops_setup_bar(\$steps, 'ssh')") !== false,
     '2 · dashboard "Finish setting up" and Org "Start here — in this order" use it');
$ch = [['name' => 'First signature', 'state' => 'done', 'by' => 'A', 'at' => '2026-12-01T10:00:00', 'who' => ''], ['name' => 'Final approval', 'state' => 'now', 'by' => '', 'at' => '', 'who' => 'B']];
$full = contract_sig_chain_html($ch); $compact = contract_sig_chain_html($ch, true);
t_ok(strpos($full, 'sigchain-bar') !== false && strpos($full, 'aria-selected="true"') !== false && strpos($compact, 'sigchain-bar compact') !== false && strpos($compact, 'aria-selected="true"') === false,
     '2 · contract signatures: the contract page opens the one waiting; the Approvals list shows the row only');
t_ok(strpos($src('views/ops/project_costing.php'), "echo stepbar(\$tb, ['id' => 'pctrail', 'aria' => 'Approval trail']);") !== false
  && strpos($src('views/ops/project_costing.php'), "'word' => \$st === 'done' ? 'Approved' : (\$st === 'blocked' ? 'Sent back'") !== false,
     '2 · costing approval trail: Prepared · Submitted · one circle per level · Quotation; sent back = red');

// ---- 3 A ----
$ws = $src('lib/workspace.php');
t_ok(strpos($ws, "'mode' => 'welcome'") === false && strpos($ws, "&& function_exists('cockpit_can') && cockpit_can() && onboarding_incomplete()") !== false,
     '3 A · only someone who can finish setup is sent to it; nobody is sent to Welcome at sign-in');
$prev = $_SESSION ?? [];
try {
    $uid = (int) ops_val("SELECT id FROM users WHERE role='COORDINATOR' AND COALESCE(is_active,1)=1 ORDER BY id LIMIT 1");
    if ($uid) { $_SESSION['uid'] = $uid; current_user(true); ua(true);
        t_ok(ops_landing_decide(current_user(), false, true)['mode'] !== 'welcome', '3 A · a coordinator is never sent to Welcome, whatever the setup state'); }
} finally { $_SESSION = $prev; current_user(true); ua(true); }
t_ok(strpos($src('lib/onboarding.php'), "case \$route === 'welcome'") === false && strpos($src('lib/ops.php'), "case \$route === 'welcome':") !== false, '3 A · the Welcome page itself still opens when visited');

// ---- 4: left as they are ----
t_ok(strpos($src('views/ops/platform_setup.php'), 'ps-list') !== false, '4 · the platform go-live checklist stays a list');
t_ok(strpos($src('../docs/05-ui-ux-blueprint.md'), 'Left as lists on purpose') !== false && strpos($src('../docs/04-flows/master_admin_and_admin.md'), 'who is sent to setup at sign-in (answer A)') !== false,
     'Docs and code agree (blueprint, admin flow)');
