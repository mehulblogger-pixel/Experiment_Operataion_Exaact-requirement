<?php
// ============================================================================
//  Owner, 7 Dec 2026 — N-18 "Invitation email is not received … the link has expired within 2 to 3
//  minutes" and Q-49 "nothing to choose No charge or bill". Answers: build all five portal fixes;
//  keep the late-cancellation rule and say why there is no choice.
// ============================================================================
t_section('Owner 7 Dec — portal links say why they fail; valid-until; e-mail result in the register; team invite e-mailed; late-cancel note');
$root = dirname(__DIR__); $src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
portal_migrate();
$oldEn = setting_get('portal_enabled', '0'); setting_set('portal_enabled', '1');
$pid = (int) ops_val("SELECT id FROM business_partners ORDER BY id LIMIT 1");
if (!$pid) { db()->prepare("INSERT INTO business_partners (legal_name, is_client, status) VALUES ('Link Co',1,'ACTIVE')")->execute(); $pid = (int) db()->lastInsertId(); }
$em = 'link+' . getmypid() . '@portal.test'; $cu = 0;
$cap = []; $GLOBALS['__mail_capture'] = function ($to, $subject, $body, $kind) use (&$cap) { if ($kind === 'portal_reset') $cap[] = compact('to', 'subject', 'body'); };
try {
    // ---- 1 · expiry compared as real times ----------------------------------------------------
    t_ok(!portal_link_expired(date('Y-m-d H:i:s', time() + 600)) && !portal_link_expired(gmdate('Y-m-d\TH:i:s\Z', time() + 600)) && !portal_link_expired(date('c', time() + 600)),
         'a link still valid for 10 minutes is not called expired, whatever way the time is written (local, UTC "Z", or with +05:30)');
    t_ok(portal_link_expired(date('c', time() - 60)) && !portal_link_expired(''), 'one that ended a minute ago is expired; no end time = no expiry');

    // ---- invitation → new link (replaces) → accept (used) ---------------------------------------
    $tok1 = bin2hex(random_bytes(24));
    db()->prepare("INSERT INTO client_users (partner_id,email,name,password_hash,is_active,must_change,invite_token,invite_expires,created_by,created_at) VALUES (?,?,?,'',1,1,?,?,'Some Staff',?)")
        ->execute([$pid, $em, 'Link Person', $tok1, date('c', time() + 7 * 86400), date('c')]);
    $cu = (int) db()->lastInsertId();
    portal_link_note(hash('sha256', $tok1), 'ISSUED', $em);
    t_eq(portal_invite_problem($tok1), '', 'the invitation link works');
    $cap = []; portal_send_invite($cu, 'https://x.test/portal/accept?t=' . $tok1);
    t_ok($cap && strpos((string) end($cap)['body'], 'it works until ' . date('d M Y', time() + 7 * 86400)) !== false, 'the invitation e-mail says until when it works ("it works until <date in 7 days>, <time>")');
    //  "New link" replaces it (the same steps as the register's New link button)
    $tok2 = bin2hex(random_bytes(24));
    db()->prepare("UPDATE client_users SET invite_token=?, invite_expires=? WHERE id=?")->execute([$tok2, date('c', time() + 7 * 86400), $cu]);
    portal_link_note(hash('sha256', $tok1), 'REPLACED', $em); portal_link_note(hash('sha256', $tok2), 'ISSUED', $em);
    t_ok(strpos(portal_invite_problem($tok1), 'This link was replaced by a newer one on ') === 0, 'the first link now says: "This link was replaced by a newer one on <date, time> — open the newest e-mail …"');
    t_eq(portal_invite_problem($tok2), '', 'the newest link works');
    db()->prepare("UPDATE client_users SET invite_expires=? WHERE id=?")->execute([date('c', time() - 120), $cu]);
    t_ok(strpos(portal_invite_problem($tok2), 'That link expired on ') === 0, 'an invitation past its seven days says when it expired');
    db()->prepare("UPDATE client_users SET invite_expires=? WHERE id=?")->execute([date('c', time() + 7 * 86400), $cu]);
    t_eq(portal_accept($tok2, 'Link-Pass-2026!x', 'Link-Pass-2026!x'), '', 'the person accepts and chooses a password');
    t_ok(strpos(portal_invite_problem($tok2), 'This link was already used on ') === 0, 'opening it again says: "This link was already used on <date, time> to set the password — sign in …"');
    unset($_SESSION['portal_uid']);

    // ---- reset: asked twice → only the newest works; expiry words -------------------------------
    $cap = [];
    portal_reset_request($em); preg_match('#/portal/reset\?t=([a-f0-9]{48})#', (string) end($cap)['body'], $m1);
    t_ok(strpos((string) end($cap)['body'], 'it works until ') !== false && strpos((string) end($cap)['body'], "only the newest e-mail's link works") !== false,
         'the password e-mail says until when it works, and that only the newest link works');
    portal_reset_request($em); preg_match('#/portal/reset\?t=([a-f0-9]{48})#', (string) end($cap)['body'], $m2);
    t_ok(strpos(portal_reset_problem($m1[1] ?? ''), 'This link was replaced by a newer one on ') === 0, 'asking twice: the first password link says it was replaced (not "expired")');
    t_eq(portal_reset_problem($m2[1] ?? ''), '', 'the newest password link works');
    db()->prepare("UPDATE client_users SET reset_expires=? WHERE id=?")->execute([date('c', time() - 60), $cu]);
    t_ok(strpos(portal_reset_problem($m2[1] ?? ''), 'This link expired on ') === 0 && strpos(portal_reset_problem($m2[1] ?? ''), 'works for one hour') !== false, 'a password link past its hour says when it expired');
    db()->prepare("UPDATE client_users SET reset_expires=? WHERE id=?")->execute([date('c', time() + 3600), $cu]);
    t_eq(portal_reset_finish($m2[1] ?? '', 'Link-Pass-2027!y', 'Link-Pass-2027!y'), '', 'the password is set with the newest link');
    t_ok(strpos(portal_reset_problem($m2[1] ?? ''), 'This link was already used on ') === 0, 'used once, it then says so');
    unset($_SESSION['portal_uid']);
    t_ok(strpos((string) ops_val("SELECT GROUP_CONCAT(detail) FROM portal_audit WHERE action LIKE 'LINK_%'"), $m2[1] ?? 'zz') === false, 'the trail keeps only a fingerprint, never the link');

    // ---- 4 · the register shows the e-mail result --------------------------------------------------
    $ms = portal_mail_status($em);
    t_ok($ms && isset($ms['sent_ok']) && $ms['created_at'] !== '', 'the last sign-in e-mail for the person is found in the Notification log (sent or NOT sent, with the reason)');
    t_ok(strpos($src('views/ops/portal_users.php'), "portal_mail_status((string)\$r['email'])") !== false, 'the Client portal register shows it under each e-mail address');

    // ---- 5 · Portal → Team invitations are e-mailed ------------------------------------------------
    t_ok(strpos($src('lib/portal.php'), "\$sentT = portal_send_invite((int)\$r['id'], (string)\$r['link']);") !== false, 'a colleague invited from Portal → Team gets the invitation e-mail');

    // ---- Q-49 · Cancel says why there is no charge choice ----------------------------------------
    $cc = $src('lib/callcancel.php');
    t_ok(strpos($cc, "not a late cancellation, so there is nothing to charge.") !== false && strpos($cc, "'next inspection day '") !== false,
         'Cancel names each deputation that is not late, with its next day: "JOB-… — next inspection day 10 Dec 2026: not a late cancellation, so there is nothing to charge."');
    t_ok(strpos($src('../docs/03-object-lifecycles.md'), 'portal sign-in links say why they fail') !== false, 'Docs record it');
} finally {
    unset($GLOBALS['__mail_capture']); setting_set('portal_enabled', $oldEn); unset($_SESSION['portal_uid']);
    if ($cu) db()->prepare("DELETE FROM client_users WHERE id=?")->execute([$cu]);
}
