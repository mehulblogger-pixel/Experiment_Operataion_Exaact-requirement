<?php
//  Owner, 8 Dec 2026 — "Which team":
//   1. one name and one wording on Add user, Edit user and the team record;
//   2. the allocation form lists people by the four groups, as buttons (several at once),
//      Field engineers on at the start, "never sent to site" shown greyed and not pickable.
t_section('Which team — one name everywhere; the allocation form picks by group');
$root = dirname(__DIR__);
$src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$pdo = db(); t_as_admin();
$tag = 'tp8' . getmypid();

// ---- 1. the same name and the same four choices -------------------------------------
t_eq(array_keys(team_role_choices()), array_keys(TEAM_ROLES), 'the four choices are the four stored kinds — nothing added or removed');
t_eq(array_keys(team_role_groups()), array_keys(TEAM_ROLES), '… and the allocation buttons are the same four groups');
t_ok(TEAM_ROLE_LABEL === 'Which team' && TEAM_ROLE_HINT === 'sets where they sit for site work', 'the name: "Which team — sets where they sit for site work"');
$uf = $src('views/ops/user_form.php'); $if = $src('views/ops/inspector_form.php');
t_eq(substr_count($uf, '<?= e(TEAM_ROLE_LABEL) ?> <span class="muted">— <?= e(TEAM_ROLE_HINT) ?>'), 2, 'Add user and Edit user use that name');
t_ok(strpos($if, '<?= e(TEAM_ROLE_LABEL) ?> <span class="muted">— <?= e(TEAM_ROLE_HINT) ?></span>') !== false, '… and so does the team record');
t_eq(substr_count($uf, 'team_role_choices()'), 3, 'Add, Edit (can change) and Edit (read only) show the same four wordings');
t_ok(strpos($uf, 'Can go to site?') === false && strpos($if, "'NOSITE'=>'Back office — never sent to site (not on the allocate list)'") === false, 'the old wordings are gone');
t_ok(strpos($src('lib/formdesign.php'), "'team_role'           => \$F('Which team'") !== false, 'the form designer names it "Which team" too');
t_ok(strpos($uf, '$tmEdit = is_master() || can(\'mod.masters.edit\')') !== false, 'who may change it on Edit user is unchanged (Master Admin or "edit masters")');

// ---- 2. the allocation list ----------------------------------------------------------
$ids = [];
try {
    foreach (['FIELD', 'COORD', 'OFFICE', 'NOSITE'] as $k) {
        $pdo->prepare("INSERT INTO inspectors (name, status, team_role) VALUES (?, 'ACTIVE', ?)")->execute(["$k $tag", $k]);
        $ids[$k] = (int) $pdo->lastInsertId();
    }
    $by = []; foreach (call_job_form_vars(null, ['id' => 0, 'client_id' => 0, 'vendor_id' => 0])['inspectors'] as $i) $by[(int) $i['id']] = $i;
    t_ok(isset($by[$ids['FIELD']], $by[$ids['COORD']], $by[$ids['OFFICE']], $by[$ids['NOSITE']]), 'all four groups reach the allocation form');
    t_ok(empty($by[$ids['FIELD']]['nosite']) && empty($by[$ids['COORD']]['nosite']) && empty($by[$ids['OFFICE']]['nosite']) && !empty($by[$ids['NOSITE']]['nosite']),
         '… and only the "never sent to site" person is marked not pickable');
    $j = ['id' => 0, 'inspector_id' => $ids['NOSITE']];
    $by2 = []; foreach (call_job_form_vars($j, ['id' => 0, 'client_id' => 0, 'vendor_id' => 0])['inspectors'] as $i) $by2[(int) $i['id']] = $i;
    t_ok(isset($by2[$ids['NOSITE']]) && empty($by2[$ids['NOSITE']]['nosite']), 'the person already on a job stays an ordinary choice, so the form never hides who it is');
} finally {
    foreach ($ids as $id) $pdo->prepare("DELETE FROM inspectors WHERE id=?")->execute([$id]);
}
$jf = $src('views/ops/job_form.php'); $ops = $src('lib/ops.php');
t_ok(strpos($jf, "<?= !empty(\$i['nosite']) ? ' disabled data-nosite=\"1\"' : '' ?>") !== false
     && strpos($jf, "' — never sent to site (change their team to allow site work)'") !== false, 'a "never sent to site" person is greyed, with the reason');
t_ok(strpos($jf, "(int)\$pi['id'] === \$preInsp && empty(\$pi['nosite'])") !== false, '… and is never pre-chosen from the availability board');
t_ok(strpos($jf, "aria-pressed=\"<?= \$tk === 'FIELD' ? 'true' : 'false' ?>\"") !== false, 'Field engineers are switched on when the form opens; the others are off');
t_ok(strpos($jf, "ch.setAttribute('aria-pressed', ch.getAttribute('aria-pressed') === 'true' ? 'false' : 'true'); apply();") !== false,
     'each button switches its own group on or off — several can be on at once');
t_ok(strpos($jf, "var keep = !o.value || o.value === cur || (on[teamOf(o)] && tradeOk(o));") !== false, 'the list shows only the groups switched on (the chosen person always stays)');
t_ok(strpos($jf, "sp.textContent = '(' + n + ')';") !== false, 'each button shows how many people it holds');
t_ok(strpos($jf, '<div class="ff ff-wide team-pick-row">') !== false && strpos($jf, '<div class="ff ff-wide team-pick-row">') < strpos($jf, 'id="insp_pick"'),
     'the buttons have their own full-width row above the list, so they sit on one line on a laptop');
$css = $src('assets/css/app.css');
t_ok(strpos($css, '.info-panel .panel-split{grid-template-columns:minmax(0,1fr) minmax(0,1fr)}') !== false && strpos($css, '.info-panel .panel-split>*{min-width:0;overflow-x:auto}') !== false,
     'the Client & vendor details box no longer pushes the form wider than a 1024px laptop');
t_ok(strpos($ops, "' is marked \"Back office — never sent to site\" on their team record, so they cannot be allocated. '") !== false,
     'the save still refuses a "never sent to site" person (rule AL-10 unchanged)');
t_ok(strpos($jf, "o.disabled = !ok || o.getAttribute('data-nosite') === '1';") !== false && strpos($jf, "if (ok && o.getAttribute('data-nosite') !== '1') shown++;") !== false,
     'the own-employee / freelancer filter keeps them greyed and does not count them as engineers on file');
$js = $src('assets/js/app.js');
t_ok(strpos($js, "if (opt.disabled) { it.classList.add('ss-off');") !== false && strpos($js, ".ss-item:not(.ss-none):not(.ss-off)") !== false,
     'the searchable list draws a not-allowed option greyed and it cannot be chosen by mouse or keyboard');
t_ok(strpos($js, "if (opt.hidden) return;") !== false, '… and does not offer an option the screen has hidden');
