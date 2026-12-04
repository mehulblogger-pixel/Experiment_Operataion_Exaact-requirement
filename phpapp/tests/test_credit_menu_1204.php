<?php
// ============================================================================
//  Owner, 4 Dec 2026 — "there is no way to access the page": the Inter-office credit
//  page is in the Operations menu (Work) and on the Money home, for the people who
//  may open it (credit_page_can()), and nowhere for anyone else.
// ============================================================================
t_section('Inter-office credit — a visible way in (Operations → Work, Money home)');
$order = array_column(area_bar_order('operations'), 1, 0);
$grp = area_bar_groups('operations');
t_eq($order['/inter-office-credit'] ?? '', 'Inter-office credit', 'the Operations menu lists "Inter-office credit"');
t_ok(in_array('/inter-office-credit', $grp['Work'] ?? [], true), '… under Work, next to Scheduling board and Availability');
t_ok(strpos((string) file_get_contents(dirname(__DIR__) . '/lib/areas.php'), "\$t(\$fx('credit_page_can') && credit_page_can(), '⇄', 'Inter-office credit', '/inter-office-credit'") !== false,
     'the Money home has the tile for Finance, behind the page\'s own gate');
$pdo = db(); $tag = 'cm' . getmypid(); $prev = $_SESSION ?? []; $ids = [];
try {
    foreach (['COORDINATOR' => true, 'ASST_MANAGER' => false] as $role => $want) {
        $pdo->prepare("INSERT INTO users (username, first_name, role, is_active, home_office_id) VALUES (?,?,?,1,1)")->execute(["{$tag}_$role", $role, $role]);
        $ids[] = $id = (int) $pdo->lastInsertId(); $_SESSION['uid'] = $id; current_user(true); ua(true);
        $tiles = area_screen_tiles('operations');
        t_eq(isset($tiles['/inter-office-credit']), $want, "$role: " . ($want ? 'sees' : 'does not see') . ' the menu entry (same gate as the page)');
    }
} finally {
    $_SESSION = $prev; current_user(true); ua(true);
    foreach ($ids as $i) $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$i]);
}
