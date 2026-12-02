<?php
// ============================================================================
//  Owner, 2 Dec 2026 — after uploading 2026.11.20:
//    S-04   "not found" — an UPDATED company workspace never received the
//           Product category list (only a fresh one did)
//    AL-07  "e-mail not received" — the allocation said "Assignment email sent"
//           before anything was sent; now it says what really happened
// ============================================================================
t_section('Owner results 2 Dec 2026 — product list on an updated company, honest assignment e-mail message');
$root = dirname(__DIR__);
$src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
$pdo = db(); t_as_admin();

// ---- S-04 -------------------------------------------------------------------------
$keys = array_column(lk_ops_sales_lists(), 0);
t_eq($keys, ['sbu', 'product'], 'S-04 · Business Unit and Product category are due in a company with Operations or Sales');
$was = ops_one("SELECT id, type_key FROM lookup_types WHERE type_key='product'");
t_ok((bool) $was, 'S-04 · the list exists here to begin with');
t_eq(lk_lists_pending(), false, 'S-04 · nothing pending while it exists');
try {
    $pdo->prepare("UPDATE lookup_types SET type_key='product_zz1202' WHERE id=?")->execute([(int) $was['id']]);
    t_eq(lk_lists_pending(), true, 'S-04 · an updated workspace WITHOUT the list is now noticed (before: never, so it never arrived)');
} finally {
    $pdo->prepare("UPDATE lookup_types SET type_key='product' WHERE id=?")->execute([(int) $was['id']]);
}
t_eq(lk_lists_pending(), false, 'S-04 · and the check clears once the list is there (no endless re-run)');
$lv = $src('views/ops/lookup_values.php');
t_ok(strpos($lv, 'This box appears once your <a href="/lookup?key=trade">Trade / discipline</a> list has at least one value') !== false,
     'S-04 · with no disciplines yet, the page says why the box is not there instead of showing nothing');

// ---- AL-07 ------------------------------------------------------------------------
unset($GLOBALS['APP_MAIL_LAST']);
t_eq(mail_outcome_text('Assignment e-mail', ''), 'Assignment e-mail not sent — this person has no e-mail address on their record.',
     'AL-07 · engineer without an e-mail address → said so');
$GLOBALS['APP_MAIL_LAST'] = ['ok' => 0, 'error' => 'not sent: this is a test copy (config.local.php test_copy)', 'to' => 'a@b.test'];
t_ok(strpos(mail_outcome_text('Assignment e-mail', 'a@b.test'), 'NOT sent — this is the test copy and no test inbox is set') === 0 + strlen('Assignment e-mail '),
     'AL-07 · test copy with no test inbox → says where to set it');
$GLOBALS['APP_MAIL_LAST'] = ['ok' => 0, 'error' => 'mail disabled (configure Office 365 SMTP in Settings, or set OPS_MAIL_ENABLED=1)', 'to' => 'a@b.test'];
t_ok(strpos(mail_outcome_text('Assignment e-mail', 'a@b.test'), 'no mail server is set up yet') !== false, 'AL-07 · no mail server → said so');
$GLOBALS['APP_MAIL_LAST'] = ['ok' => 0, 'error' => 'SMTP: 535 authentication failed', 'to' => 'a@b.test'];
t_ok(strpos(mail_outcome_text('Assignment e-mail', 'a@b.test'), 'the mail server refused it: 535 authentication failed') !== false, 'AL-07 · server refused → its reason');
t_ok(strpos(mail_outcome_text('Assignment e-mail', 'a@b.test'), 'Admin → Settings → Notification log') !== false, 'AL-07 · … and where every e-mail is listed');
$GLOBALS['APP_MAIL_LAST'] = ['ok' => 1, 'error' => '', 'to' => 'a@b.test'];
t_ok(strpos(mail_outcome_text('Assignment e-mail', 'a@b.test'), 'Assignment e-mail sent to ') === 0, 'AL-07 · really sent → "sent to …"');
unset($GLOBALS['APP_MAIL_LAST']);
$ops = $src('lib/ops.php');
t_ok(strpos($ops, 'flash("$code allocated. Assignment email sent') === false, 'AL-07 · the allocation no longer claims an e-mail before sending it');
t_ok(strpos($ops, "\$mailSays = (string) send_assignment_email(\$jobId);") !== false, 'AL-07 · the message comes from the real outcome');
if (function_exists('t_as_nobody')) t_as_nobody();
