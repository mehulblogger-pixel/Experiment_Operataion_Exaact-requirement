<?php
// The coordinator's Home (owner's mock-ups, 2 Dec 2026; approved 1 Ok · 2 A · 3 Ok · 4 Ok).
// Figures: lib/coorddash.php cd_data(). Laptop = .cd-desk (three columns that end level);
// phone = .cd-phone (glance, priorities, quick buttons, tabs Operations · People · Billing).
require_once __DIR__ . '/_rec_ui.php';
require_once __DIR__ . '/_sxw_ui.php';
$d = $d ?? []; $k = $d['k'] ?? [];
$u = current_user(); $first = trim((string)($u['first_name'] ?? $u['name'] ?? ''));
$h = (int) date('G'); $hello = $h < 12 ? 'Good morning' : ($h < 17 ? 'Good afternoon' : 'Good evening');
$offName = (string) ops_val("SELECT name FROM offices WHERE id=?", [(int)($u['home_office_id'] ?? 0)]);
$roleName = ORG_ROLES[user_role()] ?? user_role();
$cP = TP('call'); $jP = TP('job'); $cL = Tl('call'); $jL = Tl('job'); $eP = Tlp('engineer');
$canNew = can('ops.call.create') || is_master();
$prio = ['CRITICAL' => ['Critical', 'bad'], 'HIGH' => ['High', 'warn'], 'NORMAL' => ['Normal', 'info'], 'LOW' => ['Low', 'mut']];

// ---- pieces ---------------------------------------------------------------------------
//  Owner, 3 Dec 2026: the app's one KPI card (strip on top, white below), not a filled tile.
$tile = function ($n, $label, $icon, $tone, $href, $sub = '') {
    return sxw_kpi_html($tone, $icon, 'cd-' . $icon, $label, (string)(int)$n, $sub, $href);
};
$tiles8 = [
    [$k['open'] ?? 0, 'Open ' . Tlp('call'), 'file', 'info', '/calls?st=OPEN'],
    [$k['no_engineer'] ?? 0, 'Waiting for ' . Tl('engineer'), 'users', 'warn', '/calls?f=no_engineer'],
    [$k['today'] ?? 0, 'Due today', 'cal', 'ok', '/jobs?f=today'],
    [$k['wo_overdue'] ?? 0, 'Overdue', 'alert', 'bad', '/calls?f=wo_overdue', ($k['jobs_overdue'] ?? 0) ? '+' . (int)$k['jobs_overdue'] . ' ' . Tlp('job') . ' past end' : ''],
    [$k['to_write'] ?? 0, 'Reports to write', 'pen', 'purple', '/jobs?f=to_write'],
    [$k['signoff'] ?? 0, 'Reports to sign off', 'checkc', 'purple', '/jobs?f=signoff'],
    [$k['done_month'] ?? 0, TP('job') . ' closed this month', 'check', 'ok', '/jobs?f=closed_month'],
];
if (!empty($d['money'])) $tiles8[] = [$d['money']['pending'] ?? 0, 'Ready to bill', 'rupee', 'info', '/invoicing'];
$tiles6 = [$tiles8[1], $tiles8[2], $tiles8[3], $tiles8[6], $tiles8[4], [$k['clar'] ?? 0, 'Clarifications', 'msg', 'info', '/calls?f=clarification']];

$actions = [
    ['cal',   Tlp('call') . ' waiting for ' . Tl('engineer') . ' & date', $k['no_engineer'] ?? 0, 'warn', '/calls?f=no_engineer'],
    ['brief', Tlp('job') . ' due today', $k['today'] ?? 0, 'ok', '/jobs?f=today'],
    ['alert', Tlp('call') . ' overdue', $k['wo_overdue'] ?? 0, 'bad', '/calls?f=wo_overdue'],
    ['hour',  Tlp('job') . ' past their end date', $k['jobs_overdue'] ?? 0, 'bad', '/jobs?f=jobs_overdue'],
    ['pen',   'Reports to write (from ' . $eP . ')', $k['to_write'] ?? 0, 'purple', '/jobs?f=to_write'],
    ['msg',   'Client / vendor clarifications open', $k['clar'] ?? 0, 'info', '/calls?f=clarification'],
    ['users', 'Client confirmation pending', $k['confirm'] ?? 0, 'warn', '/jobs'],
];
//  CR-03 (owner, 3 Dec 2026): inter-office credit waiting for this office's answer.
if (function_exists('credit_waiting_for_me')) { $crWait = 0; try { $crWait = count(credit_waiting_for_me()); } catch (Throwable $e) {}
    $actions[] = ['rupee', 'Inter-office credit to agree or counter', $crWait, 'warn', '/inter-office-credit#waiting']; }
//  Owner, 4 Dec 2026: a deputation change another office asked for (extend, suspend, end
//  early, an extra engineer) — or instructed — waiting for this office.
if (function_exists('dc_waiting_for_me')) { $dcW = []; try { $dcW = dc_waiting_for_me(); } catch (Throwable $e) {}
    $actions[] = ['swap', 'Deputation changes to answer', count($dcW), 'warn', $dcW ? dc_request_link($dcW[0]) : '/jobs']; }
//  Owner, 5 Dec 2026: missed arrivals / departures an engineer asked to add, waiting for this person.
if (function_exists('mp_waiting_for_me')) { $mpW = 0; try { $mpW = count(mp_waiting_for_me()); } catch (Throwable $e) {}
    $actions[] = ['clock', 'Missed punches to approve', $mpW, 'warn', '/missed-punches']; }
//  Owner, 6 Dec 2026 (H): a client's portal request routed to this office's coordinators — the
//  same list as "Your pending tasks"; the screen opens the request and the call form fills in.
if (function_exists('portal_request_waiting_for_me')) { $prW = 0; try { $prW = count(portal_request_waiting_for_me()); } catch (Throwable $e) {}
    if ($prW) array_unshift($actions, ['msg', 'Client requests from the portal to arrange', $prW, 'warn', '/portal-users']); }
//  Owner, 6 Dec 2026 (E): a repeating schedule that could not make its call (contract expired,
//  quantity used up, ₹0 …) — nothing was made; the Recurring screen says why.
if (function_exists('tosrm_recurring_problems_for_me')) { $rpW = 0; try { $rpW = count(tosrm_recurring_problems_for_me()); } catch (Throwable $e) {}
    if ($rpW) $actions[] = ['alert', 'Repeating ' . Tlp('call') . ' not made — see why', $rpW, 'bad', '/recurring']; }
//  Owner, 6 Dec 2026: a combined visit whose travel call was cancelled or taken out while several
//  calls are left — somebody has to pick the call the journey is claimed on. Shown only when there is one.
if (function_exists('visit_travel_to_pick')) { $vtp = []; try { $vtp = visit_travel_to_pick(); } catch (Throwable $e) {}
    if ($vtp) array_unshift($actions, ['swap', 'Combined visit — pick the ' . Tl('call') . ' that carries the travel', count($vtp), 'warn', '/job?id=' . (int)$vtp[0]['job_id'] . '#visit']); }
//  Owner, 6 Dec 2026 (d): an engineer marked on leave on a day he is already allocated —
//  "JOB-… — <engineer> on leave on <date>, change the engineer", on top until it is sorted.
if (function_exists('leave_clashes_for_me')) { $lvC = []; try { $lvC = leave_clashes_for_me(); } catch (Throwable $e) {}
    foreach (array_reverse($lvC) as $lc) array_unshift($actions, ['users', leave_clash_text($lc), count($lc['dates']), 'bad', leave_clash_link($lc)]); }
//  V69 (owner, 10 Dec 2026): the engineer declared a conflict at punch-in — "JOB-… — <engineer>
//  declared a conflict, change the engineer", on top until somebody else is allocated.
if (function_exists('imp_eng_conflicts_for_me')) { $icf = []; try { $icf = imp_eng_conflicts_for_me(); } catch (Throwable $e) {}
    foreach (array_reverse($icf) as $ic) array_unshift($actions, ['alert', $ic['job_code'] . ' — ' . ($ic['impartiality_eng_by'] ?: Tl('engineer')) . ' declared a conflict, change the ' . Tl('engineer'), 1, 'bad', '/job?id=' . (int)$ic['id']]); }
//  V70 (owner, 11 Dec 2026, DW-12): a client rejected an issued report — "📬 IR-… rejected by
//  <client person> (<client>): '<note>'", on top until the coordinator presses "↩ Send back to the
//  inspector (Rev n)". The same list as Quality → Client acceptance, so the same door (rcr_can_view).
if (function_exists('rcr_rejected_to_send_back') && function_exists('rcr_can_view') && rcr_can_view()) { $rjx = [];
    try { $rjx = rcr_rejected_to_send_back(5); } catch (Throwable $e) {}
    foreach (array_reverse($rjx ?: []) as $rj) { $nt = trim((string)($rj['note'] ?? ''));
        array_unshift($actions, ['alert', '📬 ' . $rj['irn'] . ' rejected by ' . (($rj['decided_by_name'] ?? '') !== '' ? $rj['decided_by_name'] . ' (' . ($rj['client_name'] ?? Tl('client')) . ')' : ($rj['client_name'] ?? 'the ' . Tl('client')))
            . ($nt !== '' ? ': “' . (mb_strlen($nt) > 70 ? mb_substr($nt, 0, 70) . '…' : $nt) . '”' : '') . ' — send it back to the inspector'
            //  V73 (DS-22b): the nonconformity it raised and where it stands.
            . ((function_exists('ncr_step_line') && ($ncrL = ncr_step_line((int)($rj['ncr_id'] ?? 0), false)) !== '') ? ' · ' . $ncrL : ''),
            1, 'bad', '/document?id=' . (int)$rj['doc_id'] . '#client-comment']); } }
//  V67 (owner, 10 Dec 2026, item 7): approved reports waiting to be issued & sent — shown only
//  to a person with the issue tick (idems.finalize); same count as "Your pending tasks".
if (function_exists('idems_easy_ready_to_send_count') && (is_master() || can('idems.finalize'))) { $rtsN = idems_easy_ready_to_send_count();
    if ($rtsN) array_unshift($actions, ['file', 'Approved — ready to send to the ' . Tl('client'), $rtsN, 'ok', '/documents?status=APPROVED']); }
$actionList = function ($max = 99) use ($actions) {
    $rows = array_filter($actions, fn($a) => $a[2] > 0); $tot = count($rows);
    $h = '<div class="cd-card"><div class="cd-hd"><h3>Today\'s priorities</h3><span class="cd-badge">' . $tot . ' to do</span></div><ul class="cd-act">';
    foreach (array_slice($actions, 0, $max) as $a)
        $h .= '<li' . ($a[2] ? '' : ' class="zero"') . '><a href="' . e($a[4]) . '">' . rec_icon($a[0]) . '<span>' . e(ucfirst($a[1])) . '</span><b class="cd-n n-' . $a[3] . '">' . (int)$a[2] . '</b><span class="chev" aria-hidden="true"></span></a></li>';
    //  Owner, 5 Dec 2026 (Q5): changes the OTHER office already made on a deputation we share —
    //  for information, each a clickable number, "new" until it is opened.
    return $h . '</ul></div>' . (function_exists('dc_done_card') ? dc_done_card() : '');
};
$pipeline = function () use ($d, $cP) {
    $h = '<div class="cd-card"><div class="cd-hd"><h3>Where every open ' . e(Tl('call')) . ' stands</h3><span class="muted">and how many closed in ' . date('M Y') . '</span></div><div class="cd-pipe">';
    foreach ($d['pipe'] as $i => $p) $h .= ($i ? '<span class="cd-arr" aria-hidden="true">→</span>' : '') . '<div class="cd-ps t-' . $p[2] . '"><b>' . (int)$p[1] . '</b><span>' . e($p[0]) . '</span></div>';
    return $h . '</div></div>';
};
$pendingTbl = function ($max = 5) use ($d, $prio, $cP) {
    $h = '<div class="cd-card"><div class="cd-hd"><h3>Waiting for ' . e(Tla('engineer')) . ' &amp; date</h3><a href="/calls?f=no_engineer">View all →</a></div>';
    if (!$d['pending']) return $h . '<p class="muted cd-empty">Nothing waiting — every ' . e(Tl('call')) . ' has someone on it.</p></div>';
    $h .= '<div class="cd-tw"><table class="cd-tbl"><thead><tr><th>Priority</th><th>' . e(T('call')) . ' · PO</th><th>Client</th><th>Needed by</th><th></th></tr></thead><tbody>';
    foreach (array_slice($d['pending'], 0, $max) as $r) {
        $p = $prio[strtoupper((string)($r['priority'] ?? ''))] ?? ['Normal', 'mut'];
        $need = (string)($r['inspection_required_date'] ?? ''); $days = $need !== '' ? (int) floor((strtotime($need) - strtotime(date('Y-m-d'))) / 86400) : null;
        $age = $days === null ? '' : ($days < 0 ? '<span class="cd-pill bad">' . (-$days) . 'd late</span>' : ($days === 0 ? '<span class="cd-pill warn">today</span>' : '<span class="cd-pill mut">in ' . $days . 'd</span>'));
        $h .= '<tr><td><span class="cd-pill ' . $p[1] . '">' . e($p[0]) . '</span></td>'
            . '<td class="cd-code"><a href="/call?id=' . (int)$r['id'] . '">' . e($r['call_code']) . '</a><div class="muted">' . e(($r['supply_po_ref'] ?? '') ?: ($r['client_call_ref'] ?? '') ?: '') . '</div></td>'
            . '<td class="cl">' . e($r['client_name'] ?? '') . (!empty($r['vendor_name']) ? '<div class="muted">at ' . e($r['vendor_name']) . '</div>' : '') . '</td>'
            . '<td class="nw">' . ($need !== '' ? e(fdate($need)) : '—') . '<div>' . $age . '</div></td>'
            . '<td><a class="btn small" href="/job-new?call=' . (int)$r['id'] . '">Allocate</a></td></tr>';
    }
    return $h . '</tbody></table></div></div>';
};
$pendingCards = function ($max = 3) use ($d, $prio) {
    $h = '<div class="cd-card"><div class="cd-hd"><h3>Waiting for an ' . e(Tl('engineer')) . '</h3><a href="/calls?f=no_engineer">View all →</a></div>';
    if (!$d['pending']) return $h . '<p class="muted cd-empty">Nothing waiting.</p></div>';
    foreach (array_slice($d['pending'], 0, $max) as $r) {
        $p = $prio[strtoupper((string)($r['priority'] ?? ''))] ?? ['Normal', 'mut'];
        $need = (string)($r['inspection_required_date'] ?? ''); $days = $need !== '' ? (int) floor((strtotime($need) - strtotime(date('Y-m-d'))) / 86400) : null;
        $h .= '<div class="cd-prow"><span class="cd-pill ' . $p[1] . '">' . e($p[0]) . '</span><div class="cd-pm"><a href="/call?id=' . (int)$r['id'] . '">' . e($r['call_code']) . '</a>'
            . '<div class="muted">' . e($r['client_name'] ?? '') . ($need !== '' ? ' · needed ' . e(fdate($need)) : '') . ($days !== null && $days < 0 ? ' · <b class="tx-bad">' . (-$days) . 'd late</b>' : '') . '</div></div>'
            . '<a class="btn small" href="/job-new?call=' . (int)$r['id'] . '">Allocate</a></div>';
    }
    return $h . '</div>';
};
$schedList = function () use ($d, $jP) {
    $h = '<div class="cd-card"><div class="cd-hd"><h3>Today\'s schedule <span class="muted">(' . count($d['sched']) . ')</span></h3><a href="/schedule">Board →</a></div>';
    if (!$d['sched']) return $h . '<p class="muted cd-empty">No ' . e(Tlp('job')) . ' today.</p></div>';
    foreach ($d['sched'] as $r) {
        $day = strtoupper((string)($r['day_unit'] ?? '')) === 'HALF' ? 'Half day' : ((float)($r['day_hours'] ?? 0) > 0 ? rtrim(rtrim(number_format((float)$r['day_hours'], 1), '0'), '.') . ' h' : 'Full day');
        $who = $r['inspector_name'] ?: ($r['subcon_agency'] ?: 'nobody yet');
        $conf = (int)($r['client_confirm_required'] ?? 0) === 1 ? ((int)($r['client_confirmed'] ?? 0) === 1 ? '<span class="cd-pill ok">Client confirmed</span>' : '<span class="cd-pill warn">Client to confirm</span>') : '';
        $h .= '<div class="cd-srow"><div class="cd-pm"><div class="cd-sl"><span class="cd-sd">' . e($day) . '</span><a href="/job?id=' . (int)$r['job_id'] . '">' . e($r['job_code']) . '</a>' . $conf . '</div>'
            . '<div>' . e($r['client_name'] ?? '') . '</div>'
            . '<div class="muted">' . e($who) . (!empty($r['site_label']) ? ' · ' . e($r['site_label']) : '') . (!empty($r['supply_po_ref']) ? ' · PO ' . e($r['supply_po_ref']) : '') . '</div></div></div>';
    }
    return $h . '</div>';
};
$availCard = function ($compact = false) use ($d) {
    $a = $d['avail'];
    $cells = [['checkc', $a['AVAILABLE'] ?? 0, 'Free today', 'ok'], ['brief', $a['ON_JOB'] ?? 0, 'On a ' . Tl('job'), 'info'], ['cal', $a['LEAVE'] ?? 0, 'On leave', 'warn'], ['hour', $a['ENDING'] ?? 0, 'Finishing today', 'purple']];
    $h = '<div class="cd-card"><div class="cd-hd"><h3>' . e(TP('engineer')) . ' availability</h3><a href="/availability">Board →</a></div><div class="cd-av">';
    foreach ($cells as $c) $h .= '<a class="cd-avc t-' . $c[3] . '" href="/availability">' . rec_icon($c[0]) . '<b>' . (int)$c[1] . '</b><span>' . e($c[2]) . '</span></a>';
    return $h . '</div></div>';
};
$moneyCard = function () use ($d) {
    if (empty($d['money'])) return '';
    $m = $d['money']; $inr = fn($v) => '₹' . (function_exists('inr') ? inr($v) : number_format((float)$v));
    return '<div class="cd-card"><div class="cd-hd"><h3>Billing snapshot</h3><a href="/invoicing">Money desk →</a></div><div class="cd-mo">'
        . '<a class="cd-moc t-ok" href="/invoicing?f=pending"><b>' . (int)$m['pending'] . '</b><span>' . e(Tlp('job')) . ' ready to bill</span><i>' . $inr($m['unbilled']) . ' to invoice</i></a>'
        . '<a class="cd-moc t-warn" href="/invoicing?f=awaiting"><b>' . (int)$m['awaiting'] . '</b><span>invoices awaiting payment</span><i>' . $inr($m['outstanding']) . ' outstanding</i></a>'
        . '<a class="cd-moc t-bad" href="/invoicing?f=overdue"><b>' . (int)$m['overdue'] . '</b><span>past due date</span></a>'
        . '<a class="cd-moc t-purple" href="/invoicing?f=credit"><b>' . (int)$m['credit'] . '</b><span>inter-office credit not booked yet</span></a>'
        . '</div></div>';
};
$trendCard = function () use ($d) {
    $t = $d['trend']; $max = max(1, max(array_map(fn($r) => max($r['rec'], $r['done']), $t)));
    $h = '<div class="cd-card"><div class="cd-hd"><h3>Last 6 months</h3><span class="cd-leg"><i class="l1"></i>' . e(TP('call')) . ' received <i class="l2"></i>' . e(TP('job')) . ' closed</span></div><div class="cd-bars">';
    foreach ($t as $r) $h .= '<div class="cd-bm"><div class="cd-bb"><span class="b1" style="height:' . round(100 * $r['rec'] / $max) . '%" title="' . (int)$r['rec'] . ' received"><em>' . (int)$r['rec'] . '</em></span><span class="b2" style="height:' . round(100 * $r['done'] / $max) . '%" title="' . (int)$r['done'] . ' closed"><em>' . (int)$r['done'] . '</em></span></div><small>' . e($r['m']) . '</small></div>';
    return $h . '</div></div>';
};
$donutCard = function () use ($d) {
    $dn = $d['donut']; $tot = array_sum($dn);
    $col = ['Closed' => 'var(--ok)', 'In progress' => 'var(--info)', 'Not started' => 'var(--gold)', 'Overdue' => 'var(--bad)'];
    $h = '<div class="cd-card"><div class="cd-hd"><h3>' . e(TP('job')) . ' this month</h3><span class="muted">scheduled in ' . date('M') . '</span></div><div class="cd-dn">';
    $acc = 0; $grad = [];
    foreach ($dn as $kk => $v) { if (!$tot) break; $a0 = $acc; $acc += 360 * $v / $tot; $grad[] = $col[$kk] . ' ' . round($a0, 1) . 'deg ' . round($acc, 1) . 'deg'; }
    $h .= '<div class="cd-ring" style="background:' . ($grad ? 'conic-gradient(' . implode(',', $grad) . ')' : 'var(--line)') . '"><div><b>' . (int)$tot . '</b><span>total</span></div></div><ul>';
    foreach ($dn as $kk => $v) $h .= '<li><i style="background:' . $col[$kk] . '"></i>' . e($kk) . '<b>' . (int)$v . ($tot ? ' <span class="muted">(' . round(100 * $v / $tot) . '%)</span>' : '') . '</b></li>';
    return $h . '</ul></div></div>';
};
$alertsCard = function () use ($d) {
    $h = '<div class="cd-card"><div class="cd-hd"><h3>Needs a nudge</h3></div>';
    if (!$d['alerts']) return $h . '<p class="muted cd-empty">Nothing needs a nudge.</p></div>';
    $h .= '<ul class="cd-al">'; foreach ($d['alerts'] as $a) $h .= '<li><i class="dot ' . $a[0] . '"></i><a href="' . e($a[2]) . '">' . e($a[1]) . '</a></li>';
    return $h . '</ul></div>';
};
$quick = function () use ($canNew) {
    $q = [];
    if ($canNew) $q[] = ['plus', 'New ' . Tl('call'), '/call-new'];
    $q[] = ['users', 'Allocate', '/calls?f=no_engineer']; $q[] = ['cal', 'Schedule', '/schedule']; $q[] = ['file', 'Reports', '/jobs?f=signoff'];
    $h = '<div class="cd-quick">'; foreach ($q as $x) $h .= '<a href="' . e($x[2]) . '">' . rec_icon($x[0]) . '<span>' . e($x[1]) . '</span></a>';
    return $h . '</div>';
};
?>
<style>
.cd{--purple:#7c3aed;--purple-bg:#f5f3ff;--mut-bg:#f3f4f6}
.cd h3{margin:0;font-size:16.5px;font-weight:800}
.cd svg.rec-i{width:20px;height:20px;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round;flex:none;vertical-align:middle}
.cd-top{display:flex;justify-content:space-between;align-items:flex-end;gap:12px;flex-wrap:wrap;margin:0 0 14px}
.cd-top h1{margin:0;font-size:24px} .cd-top .sub{margin:2px 0 0;color:var(--muted)}
.cd-date{border:1px solid var(--line);background:var(--card);border-radius:12px;padding:7px 12px;font-weight:700;font-size:13px;display:flex;gap:8px;align-items:center}
.cd-date .rec-i{width:18px;height:18px}
.cd-card{background:var(--card);border:1px solid var(--line);border-radius:14px;padding:14px 16px;min-width:0}
.cd-hd{display:flex;justify-content:space-between;align-items:baseline;gap:10px;margin:0 0 10px;flex-wrap:wrap}
.cd-hd a{font-size:13px;font-weight:700;color:var(--brand-ink);text-decoration:none}
.cd-hd .muted{font-size:12.5px}
.cd-badge{background:var(--bad);color:var(--on-brand);border-radius:999px;font-size:11.5px;font-weight:800;padding:2px 9px}
/* .cd-tiles: the app's one KPI card grid (app.css) — 2 a row on a phone, 4 on a laptop */
.cd-act{list-style:none;margin:0;padding:0}
.cd-act li a{display:grid;grid-template-columns:22px 1fr auto 16px;gap:10px;align-items:center;padding:11px 2px;border-top:1px solid var(--line);color:var(--ink);text-decoration:none;font-size:13.5px}
.cd-act li:first-child a{border-top:0} .cd-act li.zero{opacity:.55}
.cd-act svg.rec-i{width:20px;height:20px;color:var(--muted)} .cd-act .chev{width:8px;height:8px;border-right:2px solid var(--muted);border-top:2px solid var(--muted);transform:rotate(45deg);justify-self:center}
.cd-pane[hidden]{display:none!important}
.cd-n{min-width:30px;text-align:center;border-radius:999px;padding:1px 8px;font-size:13px}
.n-warn{background:var(--warn-bg);color:var(--warn)} .n-ok{background:var(--ok-bg);color:var(--ok)} .n-bad{background:var(--bad-bg);color:var(--bad)} .n-info{background:var(--info-bg);color:var(--info)} .n-purple{background:var(--purple-bg);color:var(--purple)}
.cd-pipe{display:flex;align-items:stretch;gap:6px}
.cd-ps{flex:1 1 0;min-width:0;border-radius:12px;padding:10px 6px;text-align:center;border:1px solid var(--line)}
.cd-ps b{display:block;font-size:26px;line-height:1.1} .cd-ps span{font-size:11.5px;font-weight:600;line-height:1.2;display:block;margin-top:3px}
.cd-arr{align-self:center;color:var(--muted);font-weight:800}
.cd-tw{overflow-x:auto} .cd-tbl{width:100%;border-collapse:collapse;font-size:14px}
.cd-tbl th{font-size:11.5px;text-transform:uppercase;letter-spacing:.04em;color:var(--muted);text-align:left;padding:6px 8px;border-bottom:1px solid var(--line)}
.cd-tbl td{padding:8px;border-bottom:1px solid var(--line);vertical-align:middle} .cd-tbl td.nw{white-space:nowrap} .cd-tbl .cd-code{max-width:190px} .cd-tbl .cd-code a{font-weight:700;font-size:13px;overflow-wrap:anywhere} .cd-tbl td.cl{min-width:200px} .cd-tbl td .muted{font-size:12px}
.cd-pill{display:inline-block;font-size:11.5px;font-weight:700;padding:2px 8px;border-radius:7px;white-space:nowrap}
.cd-pill.bad{background:var(--bad-bg);color:var(--bad)} .cd-pill.warn{background:var(--warn-bg);color:var(--warn)} .cd-pill.ok{background:var(--ok-bg);color:var(--ok)} .cd-pill.info{background:var(--info-bg);color:var(--info)} .cd-pill.mut{background:var(--mut-bg);color:var(--muted)}
.tx-bad{color:var(--bad)}
.cd-srow,.cd-prow{display:flex;gap:10px;align-items:center;padding:10px 0;border-top:1px solid var(--line);font-size:14px}
.cd-srow:first-of-type,.cd-prow:first-of-type{border-top:0}
.cd-pm{flex:1;min-width:0} .cd-pm .muted{font-size:12px} .cd-pm a{font-weight:700}
.cd-sl{display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-bottom:2px} .cd-sl .cd-pill{margin-left:auto}
.cd-sd{font-size:11.5px;font-weight:800;color:var(--brand-ink);background:var(--soft);border:1px solid var(--line);border-radius:7px;padding:2px 7px}
.cd-av{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px}
.cd-avc{display:flex;flex-direction:column;align-items:center;gap:2px;padding:10px 4px;border-radius:12px;border:1px solid var(--line);text-decoration:none;color:var(--ink);text-align:center}
.cd-avc svg.rec-i{width:22px;height:22px} .cd-avc b{font-size:24px} .cd-avc span{font-size:11.5px;font-weight:600;line-height:1.2}
.cd-mo{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}
.cd-moc{display:flex;flex-direction:column;padding:10px 12px;border-radius:12px;border:1px solid var(--line);text-decoration:none;color:var(--ink)}
.cd-moc b{font-size:24px} .cd-moc span{font-size:13px;font-weight:600} .cd-moc i{font-style:normal;font-size:12px;color:var(--muted)}
.cd-leg{font-size:12px;color:var(--muted)} .cd-leg i{display:inline-block;width:10px;height:10px;border-radius:2px;margin:0 4px 0 10px;vertical-align:-1px}
.cd-leg .l1,.cd-bb .b1{background:var(--info-line)} .cd-leg .l2,.cd-bb .b2{background:var(--ok)}
.cd-bars{display:grid;grid-template-columns:repeat(6,1fr);gap:14px;height:230px;align-items:end;padding-top:8px}
.cd-bm{display:flex;flex-direction:column;align-items:center;height:100%} .cd-bm small{font-size:11.5px;color:var(--muted);margin-top:4px}
.cd-bb{flex:1;width:100%;display:flex;align-items:flex-end;justify-content:center;gap:4px;border-bottom:1px solid var(--line)}
.cd-bb span{width:26px;min-height:2px;border-radius:4px 4px 0 0;position:relative} .cd-bb em{position:absolute;top:-16px;left:50%;transform:translateX(-50%);font-style:normal;font-size:10.5px;font-weight:700;color:var(--muted)}
.cd-dn{display:flex;align-items:center;gap:18px;flex-wrap:wrap}
.cd-ring{width:150px;height:150px;border-radius:50%;display:grid;place-items:center;flex:none}
.cd-ring>div{width:96px;height:96px;border-radius:50%;background:var(--card);display:flex;flex-direction:column;align-items:center;justify-content:center}
.cd-ring b{font-size:24px;line-height:1} .cd-ring span{font-size:11.5px;color:var(--muted)}
.cd-dn ul{list-style:none;margin:0;padding:0;flex:1;min-width:150px} .cd-dn li{display:flex;align-items:center;gap:8px;font-size:13px;padding:3px 0}
.cd-dn li i{width:11px;height:11px;border-radius:3px;flex:none} .cd-dn li b{margin-left:auto}
.cd-al{list-style:none;margin:0;padding:0} .cd-al li{display:flex;gap:9px;align-items:flex-start;padding:7px 0;border-top:1px solid var(--line);font-size:13px}
.cd-al li:first-child{border-top:0} .cd-al .dot{width:9px;height:9px;border-radius:50%;margin-top:5px;flex:none;border:2px solid}
.dot.bad{border-color:var(--bad)} .dot.warn{border-color:var(--warn)} .dot.info{border-color:var(--info)}
.cd-al a{color:var(--ink);text-decoration:none} .cd-al a:hover{text-decoration:underline}
.cd-empty{margin:4px 0;font-size:13px}
.cd-quick{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}
.cd-quick a{display:flex;flex-direction:column;align-items:center;gap:6px;padding:12px 4px;border:1px solid var(--line);border-radius:14px;background:var(--card);text-decoration:none;color:var(--ink);font-size:12.5px;font-weight:700;text-align:center}
.cd-quick .rec-i{width:26px;height:26px;color:var(--brand)}
/* laptop: three columns */
/* owner, 2 Dec 2026: no empty space under a column — the three columns end level, the last box in each stretches */
.cd-grid{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.9fr) minmax(0,1.15fr);gap:16px;align-items:stretch}
.cd-col{display:flex;flex-direction:column;gap:16px;min-width:0} .cd-col>.cd-card:last-child{flex:1 1 auto;display:flex;flex-direction:column}
.cd-col>.cd-card:last-child>.cd-mo{flex:1;grid-auto-rows:1fr}
.cd-col>.cd-card:last-child>.cd-bars{flex:1;height:auto;min-height:220px}
.cd-col>.cd-card:last-child>.cd-dn{flex:1;flex-direction:column;justify-content:center;align-items:stretch} .cd-col>.cd-card:last-child>.cd-dn .cd-ring{align-self:center;width:180px;height:180px} .cd-col>.cd-card:last-child>.cd-dn .cd-ring>div{width:116px;height:116px}
.cd-split{display:grid;grid-template-columns:minmax(0,1.2fr) minmax(0,1fr);gap:14px}
.cd-phone{display:none}
@media (max-width:1180px){ .cd-grid{grid-template-columns:minmax(0,1fr) minmax(0,1.5fr)} .cd-grid>.cd-col:last-child{grid-column:1/-1;display:grid;grid-template-columns:1fr 1fr} }
@media (max-width:760px){
  .cd-desk{display:none} .cd-phone{display:grid;gap:12px}
  .cd-top h1{font-size:21px}
  .cd-glance{background:var(--card);border:1px solid var(--line);border-radius:14px;overflow:hidden}
  .cd-glance h3{background:var(--brand);color:var(--on-brand);padding:10px 14px;font-size:15px}
  .cd-glance .cd-tiles{padding:10px;margin:0}
  .cd-glance .cd-ts{display:none}
  .cd-two{display:grid;grid-template-columns:1fr 1fr;gap:10px}
  .cd-mini{display:block;background:var(--card);border:1px solid var(--line);border-radius:14px;padding:12px;text-decoration:none;color:var(--ink)}
  .cd-mini h4{margin:0 0 6px;font-size:13.5px;display:flex;gap:6px;align-items:center} .cd-mini h4 .rec-i{width:18px;height:18px;color:var(--brand)}
  .cd-mini b{font-size:22px} .cd-mini p{margin:0;font-size:12.5px;line-height:1.35}
  .cd-tabs{display:flex;background:var(--soft);border:1px solid var(--line);border-radius:999px;padding:3px}
  .cd-tabs button{flex:1;border:0;background:none;border-radius:999px;padding:8px 4px;font:inherit;font-weight:700;font-size:13.5px;color:var(--ink);cursor:pointer}
  .cd-tabs button[aria-selected=true]{background:var(--brand);color:var(--on-brand)}
  .cd-pane{display:grid;gap:12px}
  .cd-pipe{flex-wrap:wrap} .cd-pipe .cd-arr{display:none} .cd-ps{flex:1 1 calc(33% - 6px)}
  .cd-av{grid-template-columns:repeat(2,1fr)} .cd-mo{grid-template-columns:1fr 1fr}
}
</style>
<div class="cd">
  <div class="cd-top">
    <div><h1><?= e($hello) ?>, <?= e($first ?: 'there') ?> 👋</h1><p class="sub"><?= e($roleName) ?><?= $offName !== '' ? ' · ' . e($offName) : '' ?></p></div>
    <div class="cd-date"><?= rec_icon('cal') ?><?= e(date('D, d M Y')) ?></div>
  </div>

  <?= function_exists('cc_card') ? cc_card() : '' /* owner, 6 Dec 2026: a call I am on was cancelled / held / resumed */ ?>
  <!-- ===== laptop ===== -->
  <div class="cd-desk">
    <div class="cd-tiles"><?php foreach ($tiles8 as $t) echo $tile(...$t); ?></div>
    <div class="cd-grid">
      <div class="cd-col"><?= $actionList() ?><?= $alertsCard() ?><?= $moneyCard() ?></div>
      <div class="cd-col"><?= $pipeline() ?><?= $pendingTbl(5) ?><?= $trendCard() ?></div>
      <div class="cd-col"><?= $schedList() ?><?= $availCard() ?><?= $donutCard() ?></div>
    </div>
  </div>

  <!-- ===== phone ===== -->
  <div class="cd-phone">
    <div class="cd-glance"><h3>Today at a glance</h3><div class="cd-tiles"><?php foreach ($tiles6 as $t) echo $tile(...$t); ?></div></div>
    <?= $actionList(4) ?>
    <div class="cd-two">
      <a class="cd-mini" href="/schedule"><h4><?= rec_icon('cal') ?>Today's schedule</h4><b><?= count($d['sched']) ?></b><p><?= e(Tlp('job')) ?> today</p></a>
      <a class="cd-mini" href="/availability"><h4><?= rec_icon('users') ?>Availability</h4><p><b><?= (int)($d['avail']['AVAILABLE'] ?? 0) ?></b> free · <b><?= (int)($d['avail']['ON_JOB'] ?? 0) ?></b> on a <?= e(Tl('job')) ?></p></a>
    </div>
    <?= $quick() ?>
    <div class="cd-tabs" role="tablist" aria-label="More">
      <button type="button" role="tab" aria-selected="true" data-cdt="ops">Operations</button>
      <button type="button" role="tab" aria-selected="false" data-cdt="res">People</button>
      <?php if (!empty($d['money'])): ?><button type="button" role="tab" aria-selected="false" data-cdt="com">Billing</button><?php endif; ?>
    </div>
    <div class="cd-pane" data-cdp="ops"><?= $pipeline() ?><?= $pendingCards(3) ?><?= $donutCard() ?></div>
    <div class="cd-pane" data-cdp="res" hidden><?= $schedList() ?><?= $availCard() ?><?= $alertsCard() ?></div>
    <?php if (!empty($d['money'])): ?><div class="cd-pane" data-cdp="com" hidden><?= $moneyCard() ?><?= $trendCard() ?></div><?php endif; ?>
  </div>
</div>
<script>
document.querySelectorAll('[data-cdt]').forEach(function (b) { b.addEventListener('click', function () {
  document.querySelectorAll('[data-cdt]').forEach(function (x) { x.setAttribute('aria-selected', x === b ? 'true' : 'false'); });
  document.querySelectorAll('[data-cdp]').forEach(function (p) { p.hidden = p.getAttribute('data-cdp') !== b.getAttribute('data-cdt'); });
}); });
</script>
<?php sxw_bottom('/', null, 'operations'); ?>
