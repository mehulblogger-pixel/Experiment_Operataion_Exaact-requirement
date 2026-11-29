<?php
// Pre-order control (part of B): a client can be put on hold or blocked, with a
// reason, so raising a quote or a call for them is warned/stopped. Guards the
// helpers: set, read, clear, and the block rule (blocks non-managers only).
t_section('client hold / blocked pre-order control');

$pdo = db();
$pdo->prepare("INSERT INTO business_partners (legal_name, is_client, status, created_at) VALUES ('Held Co', 1, 'ACTIVE', ?)")->execute([date('c')]);
$cid = (int)$pdo->lastInsertId();

// No hold by default.
t_ok(partner_hold($cid) === null, 'a client has no hold by default');

// Put on HOLD.
t_ok(partner_hold_set($cid, 'HOLD', 'Payments overdue'), 'a client can be put on hold');
$h = partner_hold($cid);
t_ok(is_array($h) && $h['status'] === 'HOLD', 'the hold reads back as HOLD');
t_eq($h['reason'], 'Payments overdue', 'the reason reads back');
t_ok($h['label'] === PARTNER_HOLD_STATES['HOLD'], 'the label resolves');

// HOLD warns but never blocks (even a non-manager).
t_ok(partner_hold_blocks($cid) === false, 'HOLD never blocks — it only warns');

// OA-04 (owner, 29 Nov 2026 — one status list): "Blocked" is no longer made; asking
// for it gives an ordinary hold. A client ALREADY stored as BLOCKED keeps that
// value and reason (nothing rewritten), reads "On hold", and is still refused new
// work by partner_trade_block() (rule D-12).
partner_hold_set($cid, 'BLOCKED', 'Legal dispute');
t_eq(partner_hold($cid)['status'], 'HOLD', 'asking for BLOCKED now makes an ordinary hold');
$pdo->prepare("UPDATE business_partners SET hold_status='BLOCKED', hold_reason='Legal dispute' WHERE id=?")->execute([$cid]);
t_eq([partner_hold($cid)['status'], partner_hold($cid)['label'], partner_hold($cid)['reason']], ['BLOCKED', 'On hold', 'Legal dispute'], 'a client stored as BLOCKED keeps its value and reason, and reads "On hold"');
// In the test run there is no logged-in manager, so a block bites.
t_ok(partner_hold_blocks($cid) === true, 'the stored BLOCKED still stops a non-manager (legacy check)');
t_ok(strpos(partner_trade_block($cid), 'on hold (Legal dispute)') !== false, 'and the D-12 refusal says "on hold" with the reason');
t_ok(!isset(PARTNER_HOLD_OFFER['BLOCKED']) && isset(PARTNER_HOLD_OFFER['HOLD']), 'the Client holds screen offers no hold / On hold only');

// Clear it.
partner_hold_set($cid, '', '');
t_ok(partner_hold($cid) === null, 'the hold can be cleared');
t_ok(partner_hold_blocks($cid) === false, 'a cleared client no longer blocks');

// An unknown status is treated as clear (never a silent invalid state).
partner_hold_set($cid, 'WEIRD', 'x');
t_ok(partner_hold($cid) === null, 'an invalid status clears the hold');

// A missing client id is safe.
t_ok(partner_hold(0) === null, 'a zero client id has no hold, without error');
