<?php
// Owner, 29 Nov 2026 — "build the set up test people button". A second test company
// starts with nobody in it; the test pack looks people up and never makes them. One
// button makes the missing ones (19 test logins, a staff record each, Ahmedabad and
// Mumbai offices) with one password typed by the Master Admin. Test copy + Master
// Admin only; nothing that exists is changed; the company's login limit is respected.
t_section('Test pack — "Set up the test people first"');

$root = dirname(__DIR__);
$pdo = db();
$pw = 'Tp-' . substr(md5((string) mt_rand()), 0, 8) . '9x';
$madeUsers = []; $keepTest = $GLOBALS['APP_TEST_COPY'] ?? null;
$master = (int) (ops_val("SELECT id FROM users WHERE is_superuser=1 AND is_active=1 ORDER BY id LIMIT 1") ?: 0);
$asMaster = function () use ($master) { $_SESSION['uid'] = $master; current_user(true); ua(true); };
// Logins of TP_PEOPLE already in this database are left alone and never removed by this test.
$before = array_column(ops_all("SELECT LOWER(username) u FROM users WHERE username LIKE 'test.%'") ?: [], 'u');
try {
    $asMaster();
    // ---- refusals ------------------------------------------------------------------
    $GLOBALS['APP_TEST_COPY'] = false; putenv('OPS_TEST_COPY');
    $r = tp_people_setup($pw, $pw);
    t_ok(!empty($r['err']) && strpos($r['err'], 'test copy') !== false, 'refused on a site that is not the test copy');
    $GLOBALS['APP_TEST_COPY'] = true;
    t_ok(strpos((string) (tp_people_setup($pw, $pw . 'x')['err'] ?? ''), 'not the same') !== false, 'refused when the two passwords differ — nothing made');
    t_ok(!empty(tp_people_setup('abc', 'abc')['err']), 'refused for a weak password (the app\'s own password rule)');
    t_eq((int) ops_val("SELECT COUNT(*) FROM users WHERE username LIKE 'test.%'"), count($before), 'after the refusals nobody was made');

    // ---- the login limit is respected ------------------------------------------------
    $active = (int) ops_val("SELECT COUNT(*) FROM users WHERE is_active=1");
    setting_set('saas_seat_limit', (string) $active);
    $r = tp_people_setup($pw, $pw);
    t_ok(empty($r['made']) && count($r['blocked']) === count(TP_PEOPLE) - count($before) && $r['why_blocked'] !== '',
         'with the company\'s login limit reached, nothing is made and the reason is given');
    setting_set('saas_seat_limit', '0');

    // ---- make the missing ones ---------------------------------------------------------
    $r = tp_people_setup($pw, $pw);
    $madeUsers = $r['made'] ?? [];
    t_eq(count($madeUsers) + count($r['there'] ?? []), count(TP_PEOPLE), 'every test person is now here (made + already there = ' . count(TP_PEOPLE) . ')');
    t_eq(count($r['there'] ?? []), count($before), 'the ones that were already here are left exactly as they were');
    t_eq(tp_people_missing()['logins'], [], 'nobody is missing afterwards');
    if (in_array('test.asstmgr', $madeUsers, true)) {
        $u = ops_one("SELECT * FROM users WHERE username='test.asstmgr'");
        t_eq([$u['role'], (int) $u['is_active'], (int) $u['is_superuser']], ['ASST_MANAGER', 1, 0], 'test.asstmgr: Asst. Manager, active, not a superuser');
        t_ok(password_verify($pw, (string) $u['password_hash']), 'the password typed on the screen signs it in');
        t_ok((int) $u['inspector_id'] > 0 && (int) $u['home_office_id'] > 0, 'it has its staff record and its office');
        t_eq((string) ops_val("SELECT username FROM users WHERE id=?", [(int) $u['reports_to_id']]), 'test.opsmgr', 'it reports to test.opsmgr, as on the main test company');
        t_eq((string) ops_val("SELECT username FROM users WHERE id=(SELECT reports_to_id FROM inspectors WHERE id=?)", [(int) $u['inspector_id']]), 'test.opsmgr',
             'its team-member record says the same — "Reports to" holds the manager\'s login (fix, 29 Nov 2026)');
        t_ok(substr((string) $u['email'], -strlen('@' . TP_PEOPLE_MAIL)) === '@' . TP_PEOPLE_MAIL, 'its e-mail is on a reserved address that is never delivered');
    }
    t_eq(tp_people_missing()['offices'], [], 'the Ahmedabad and Mumbai offices exist');
    t_ok(empty(tp_ctx()['missing_logins']), 'the test pack now finds every login it looks for');

    // ---- running it again changes nothing ---------------------------------------------
    $r2 = tp_people_setup($pw, $pw);
    t_eq([count($r2['made']), count($r2['there'])], [0, count(TP_PEOPLE)], 'pressed again: nothing new, nothing changed');

    // ---- a real person's employee number is never borrowed ----------------------------
    $src = (string) file_get_contents($root . '/lib/seed_testpack.php');
    t_ok(strpos($src, "'TEST-' . \$emp") !== false, 'an employee number already used by someone else is not taken — the test record gets TEST-EMPnn');

    // ---- the screen and the door --------------------------------------------------------
    $ops = (string) file_get_contents($root . '/lib/ops.php');
    t_ok(preg_match("~route === 'testpack-people'.{0,200}is_master\(\).{0,200}app_is_test_copy\(\)~s", $ops) === 1, 'the button\'s door: Master Admin and the test copy only (no new right)');
    $set = (string) file_get_contents($root . '/views/ops/settings.php');
    t_ok(strpos($set, 'action="/testpack-people"') !== false && strpos($set, 'type="password" id="tp_pw"') !== false && strpos($set, 'id="tp_pw2"') !== false,
         'the test pack box has "Set up the test people first" with the password typed twice');
    t_ok(strpos($set, 'Set up the test people first') !== false && strpos($set, 'tp_people_missing()') !== false, 'it shows only while somebody is missing');
} finally {
    $GLOBALS['APP_TEST_COPY'] = $keepTest;
    setting_set('saas_seat_limit', '0');
    foreach ($madeUsers as $u) {
        $row = ops_one("SELECT id, inspector_id FROM users WHERE username=?", [$u]);
        if (!$row) continue;
        $pdo->prepare("DELETE FROM users WHERE id=?")->execute([(int) $row['id']]);
        if ((int) $row['inspector_id']) $pdo->prepare("DELETE FROM inspectors WHERE id=? AND email LIKE ?")->execute([(int) $row['inspector_id'], '%@' . TP_PEOPLE_MAIL]);
    }
}
