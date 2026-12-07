<?php
// ============================================================================
//  Owner, 7 Dec 2026 — approving a job offer and the asset register move from the job title to ticks
//  (given to exactly the same people); a wrong asset entry is cancelled with a reason, never deleted.
// ============================================================================
t_section('Owner 7 Dec — offer approval and asset register on ticks; asset cancel instead of delete');
$root = dirname(__DIR__); $src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$pdo = db(); $tag = 'oa' . getmypid(); $prev = $_SESSION ?? []; $ids = []; $assets = [];
try {
    $mkU = function ($n, $role, $perms = '') use ($pdo, &$ids) { $pdo->prepare("INSERT INTO users (username, first_name, role, is_active, permissions) VALUES (?,?,?,1,?)")->execute([$n, $n, $role, $perms]); return $ids[] = (int) $pdo->lastInsertId(); };
    $as = function ($uid) { $_SESSION['uid'] = $uid; current_user(true); ua(true); };
    foreach (['hiring.offer.approve', 'assets.view', 'assets.manage'] as $p) t_ok(isset(PERMISSIONS[$p]), "the tick $p exists");
    $diff = [];
    foreach (array_keys(ORG_ROLES) as $r) {
        if ($r === 'MASTER_ADMIN') continue;
        $as($mkU("oa_{$r}_$tag", $r));
        if (is_admin_level() !== can('hiring.offer.approve')) $diff[] = "$r offer";
        if (is_coordinator_level() !== asset_can_view() || is_coordinator_level() !== asset_can_manage()) $diff[] = "$r assets";
    }
    t_ok(!$diff, 'every role keeps exactly what it had: ' . ($diff ? implode(', ', $diff) : 'no change for any role'));
    $as($mkU("oaBM0_$tag", 'BRANCH_MANAGER', '@diff,-hiring.offer.approve,-assets.view,-assets.manage'));
    t_ok(!can('hiring.offer.approve') && !asset_can_view() && !route_door_ok('/asset-register'), 'untick them for a Branch Manager → no Approve, no asset register, no link');
    $as($mkU("oaBDM_$tag", 'BUSINESS_DEV_MANAGER', '@diff,+assets.view'));
    t_ok(asset_can_view() && !asset_can_manage(), 'tick "See the asset issuance register" for a BDM → they see it, read-only');

    // Cancel instead of delete.
    $as($mkU("oaCO_$tag", 'COORDINATOR'));
    assets_migrate();
    $pdo->prepare("INSERT INTO asset_issues (asset_type, asset_name, person_id, issued_on, status, created_at) VALUES ('SAFETY_HELMET','Helmet $tag',1,?, 'ISSUED', ?)")->execute([date('Y-m-d'), date('c')]);
    $aid = (int) $pdo->lastInsertId(); $assets[] = $aid;
    t_ok(asset_cancel($aid, 'no') !== '', 'a cancel without a real reason is refused');
    t_ok(asset_cancel($aid, 'entered against the wrong person') === '', 'a cancel with a reason is accepted');
    $row = $pdo->query("SELECT * FROM asset_issues WHERE id=$aid")->fetch(PDO::FETCH_ASSOC);
    t_ok($row && $row['status'] === 'CANCELLED' && $row['cancel_reason'] === 'entered against the wrong person' && $row['cancelled_by'] !== '', 'the line stays, marked Cancelled, with who and why');
    t_ok(asset_cancel($aid, 'again by mistake') !== '', 'a cancelled line cannot be cancelled again');
    $a = $src('lib/assets.php');
    t_ok(strpos($a, "DELETE FROM asset_issues") === false && strpos($a, "'asset-issue-delete'") === false, 'there is no delete of an asset record any more');
    t_ok(strpos($src('lib/recruit_offer.php'), "can('hiring.offer.approve')") !== false && strpos($src('lib/recruit_offer.php'), 'is_admin_level()') === false, 'the offer Approve button and its action ask the tick');
    t_ok(strpos($src('../docs/03-object-lifecycles.md'), 'Asset issue (`asset_issues.status`)') !== false && strpos($src('../docs/02-permission-matrix.md'), 'hiring.offer.approve') !== false, 'Docs record both');
} finally {
    $_SESSION = $prev; if (function_exists('current_user')) current_user(true); if (function_exists('ua')) ua(true);
    foreach ($assets as $i) $pdo->prepare("DELETE FROM asset_issues WHERE id=?")->execute([$i]);
    foreach ($ids as $i) $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$i]);
}
