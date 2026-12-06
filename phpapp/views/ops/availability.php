<?php
  // ==========================================================================
  //  Inspection engineer availability (Coordinator / Operation Manager / Branch
  //  Manager) — owner, 3 Dec 2026: the owner's phone picture in the Operations-home
  //  look. Four boxes (free today · on a deputation · on leave · office / training /
  //  other), search + Office + Discipline + Qualification, the tabs "Free today" and
  //  "Everyone" with a card per person (how long they stay free, their status, Set
  //  status and Allocate). Everything the board had is still here, below the cards:
  //  the day picker, the SBU / status filters, the not-yet-joined notice, "Free to
  //  allocate", "Who is free on a date", the month grid and the external people.
  //  Same handler, same gate, same POST (lib/workforce.php ops_inspector_availability).
  // ==========================================================================
  require_once __DIR__ . '/_sxw_ui.php';
  $opts = avail_status_options();
  $tonePill = ['ok'=>'p-ok','warn'=>'p-warn','bad'=>'p-bad','info'=>'p-info','mut'=>'p-mut'];
  // §a — the numbers a coordinator reads off this board (owner, 3 Dec 2026: four boxes).
  $sum = ['total'=>count($rows),'AVAILABLE'=>0,'ON_JOB'=>0,'LEAVE'=>0,'OFFICE'=>0,'TRAINING'=>0,'OTHER'=>0];
  foreach ($rows as $r) {
    $st = $r['eff_status'];
    if      ($st==='AVAILABLE') $sum['AVAILABLE']++;
    elseif  ($st==='ON_JOB')    $sum['ON_JOB']++;
    elseif  ($st==='LEAVE')     $sum['LEAVE']++;
    elseif  ($st==='OFFICE')    $sum['OFFICE']++;
    elseif  ($st==='TRAINING')  $sum['TRAINING']++;
    else                        $sum['OTHER']++;   // WFH / travel / half day
  }
  $offRows = []; foreach (($officeList ?? []) as $o) $offRows[(int)$o['id']] = $o;
  $offName = function($id) use ($offRows) { return $id ? (($offRows[$id]['name'] ?? '') ?: (ops_val("SELECT name FROM offices WHERE id=?", [$id]) ?: '—')) : 'Unassigned'; };
  $offCity = function($id) use ($offRows, $offName) { $o = $offRows[$id] ?? null; return $o ? (trim((string)($o['city'] ?? '')) ?: $o['name']) : $offName($id); };
  $isToday = ($day === date('Y-m-d'));
  $windows = $windows ?? []; $quals = $quals ?? []; $qualOpts = $qualOpts ?? ['skills' => [], 'certs' => []];
  $canAlloc = !empty($canAlloc);
  $sbuMap = lk_options_or('sbu', OPS_SBUS);
  //  The filters as they stand, so a link keeps them (Allocate, Clear, the KPI boxes).
  $keep = array_filter(['day' => $isToday ? '' : $day, 'q' => $fq ?? '', 'office' => (int)($fOffice ?? 0) ?: '', 'sbu' => $fSbu ?? '',
                        'status' => $fStatus ?? '', 'trade' => (int)($fTrade ?? 0) ?: '', 'qual' => $fQual ?? '', 'month' => $month ?? '',
                        'check_from' => $chkFrom ?? '', 'check_days' => ($chkFrom ?? '') !== '' ? (int)($chkDays ?? 1) : ''], fn($v) => $v !== '' && $v !== null);
  $href = fn(array $set) => '/availability' . (($q = http_build_query(array_filter(array_merge($keep, $set), fn($v) => $v !== '' && $v !== null))) !== '' ? '?' . $q : '');
  $trName = function ($tid) { $t = ((int)$tid && function_exists('trade_label')) ? trade_label((int)$tid) : ''; return $t === '—' ? '' : $t; };

  //  One person's card. $full: the Everyone tab — carries the Set-status control and the
  //  ids the quick update writes into (one card per person on the page).
  $markFor = (int)($markFor ?? 0);
  $card = function ($r, $full) use ($opts, $tonePill, $windows, $quals, $canAlloc, $href, $offCity, $trName, $sbuMap, $day, $markFor, $isToday) {
    $id = (int)$r['id']; $eff = $r['eff_status']; $tone = avail_tone($eff);
    $w = $windows[$id] ?? null;
    $when = $eff === 'AVAILABLE' ? rc_window_text($w) : (!empty($r['job_codes']) ? implode(', ', array_slice($r['job_codes'], 0, 3)) . (rc_window_text($w) !== '' ? ' · ' . rc_window_text($w) : '') : rc_window_text($w));
    $chips = array_values(array_filter($quals[$id] ?? [], fn($l, $k) => $k[0] === 's', ARRAY_FILTER_USE_BOTH));
    $tr = $trName($r['trade_id'] ?? 0);
    $sbu = trim((string)($r['sbu'] ?? '')) !== '' ? ($sbuMap[$r['sbu']] ?? $r['sbu']) : '';
    $h  = '<div class="rc-pc"' . ($full ? ' id="av-row-' . $id . '"' : '') . '><span class="rc-av" aria-hidden="true">' . e(rc_initials($r['name'])) . '</span><div style="min-width:0">';
    $h .= '<b>' . e($r['name']) . ($r['emp_code'] ? ' <span class="code">' . e($r['emp_code']) . '</span>' : '') . '</b>';
    $h .= '<small>' . rec_icon('pin', 's') . ' ' . e($offCity((int)($r['home_office_id'] ?? 0))) . ($tr !== '' ? ' · ' . e($tr) : '') . ($sbu !== '' ? ' · ' . e($sbu) : '') . '</small>';
    if ($chips) $h .= '<div class="rc-chips">' . implode('', array_map(fn($c) => '<span>' . e($c) . '</span>', $chips)) . '</div>';
    if ($full) $h .= '<small><span id="av-note-' . $id . '">' . e($r['note']) . '</span></small>';
    $h .= '</div><div class="rc-r">';
    $dis = $full && function_exists('availability_can_set') && !availability_can_set($id);
    //  Owner, 7 Dec 2026 — one place per person: where the status can be set, the drop-down IS the
    //  status (the same words are not shown twice); the pill stays where it cannot be set.
    $h .= '<span class="pill ' . ($tonePill[$tone] ?? 'p-mut') . '"' . ($full ? ' id="av-pill-' . $id . '"' : '') . ($full && !$dis ? ' hidden' : '') . '>' . e(avail_label($eff)) . '</span>';
    if ($when !== '') $h .= '<small>' . e($when) . '</small>';
    if ($full) {
      $h .= '<label class="av-day" for="av-sel-' . $id . '">' . e($isToday ? 'Today' : fdate($day)) . '</label>';
      $h .= '<select id="av-sel-' . $id . '" class="form-control av-sel" aria-label="Set status for ' . e($r['name']) . ' on ' . e(fdate($day)) . '" data-id="' . $id . '"'
          . ($eff === 'ON_JOB' && !$r['manual'] ? ' title="Auto: on a job today"' : '')
          . ($dis ? ' disabled title="Another office — their own office sets their day"' : '') . '>';
      foreach ($opts as $k => $lbl) { if ($k === 'ON_JOB' && !$r['manual']) continue; $h .= '<option value="' . e($k) . '"' . ($eff === $k ? ' selected' : '') . '>' . e($lbl) . '</option>'; }
      $h .= '</select>';
      if (!$dis) $h .= '<a class="sxw-bt" href="' . e($href(['mark' => $id])) . '#av-row-' . $id . '" data-sev="' . $id . '" aria-controls="av-sev-' . $id . '" aria-expanded="' . ($markFor === $id ? 'true' : 'false') . '" title="Mark leave or another day for several days">Several days</a>';
    }
    if ($canAlloc) $h .= '<a class="sxw-bt' . ($eff === 'AVAILABLE' ? ' p' : '') . '" href="' . e($href(['alloc' => $id])) . '#rcAlloc">' . rec_icon('users', 's') . 'Allocate</a>';
    $h .= '</div>';
    //  Owner, 7 Dec 2026 — "Several days" opens its From … To … box right under this person
    //  (the separate box at the bottom of the page is gone).
    if ($full && !$dis) {
      $h .= '<form method="post" action="/availability" class="av-sev rc-f" id="av-sev-' . $id . '"' . ($markFor === $id ? '' : ' hidden') . '>'
          . '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '"><input type="hidden" name="day" value="' . e($day) . '"><input type="hidden" name="range" value="1">'
          . '<input type="hidden" name="inspector_id" value="' . $id . '">'
          . '<b class="av-sev-t">' . e($r['name']) . ' — several days</b>'
          . '<label>Mark as<select name="status">';
      foreach ($opts as $k => $lbl) { if ($k === 'ON_JOB') continue; $h .= '<option value="' . e($k) . '"' . ($k === 'LEAVE' ? ' selected' : '') . '>' . e($k === 'AVAILABLE' ? 'Available — take the marks off' : $lbl) . '</option>'; }
      $h .= '</select></label>'
          . '<label>From<input type="date" name="from" value="' . e($day) . '" required></label>'
          . '<label>To<input type="date" name="to" value="' . e($day) . '" required></label>'
          . '<label>Note<input type="text" name="note" maxlength="200" placeholder="optional — e.g. family function"></label>'
          . '<span class="av-sev-b"><button class="sxw-bt p" type="submit">Save for these days</button><button class="sxw-bt" type="button" data-sev-close="' . $id . '">Cancel</button></span>'
          . '<p class="rc-note">Every day from From to To is marked. On leave, they cannot be booked on those days; if already allocated on one of them, the leave is still saved and the ' . e(Tl('job')) . ' goes to the coordinator\'s pending tasks to change the ' . e(Tl('engineer')) . '. A half day can be booked only up to the half-day hours in Settings.</p>'
          . '</form>';
    }
    return $h . '</div>';
  };
  $free = array_values(array_filter($rows, fn($r) => $r['eff_status'] === 'AVAILABLE'));
  usort($free, fn($a, $b) => (($windows[(int)$b['id']]['run'] ?? 0) <=> ($windows[(int)$a['id']]['run'] ?? 0)) ?: strcasecmp($a['name'], $b['name']));
  $moreOn = ($fSbu ?? '') !== '' || ($fStatus ?? '') !== '';
  $anyFilter = ($fq ?? '')!=='' || !empty($fOffice) || ($fSbu ?? '')!=='' || ($fStatus ?? '')!=='' || !empty($fTrade) || ($fQual ?? '')!=='' || ($month ?? '')!=='';
?>
<div class="rec sxw ox rc has-bn">
<?php sxw_nav('/availability', 'operations'); ?>
<?php
  //  The day picker (‹ date › Today), as before.
  //  RC-05 (owner, 5 Dec 2026: "There is no day picker") — it was here without a name; it now says "Day".
  $dayForm = '<form method="get" action="/availability" class="rc-day" aria-label="Day">'
    . '<label for="rcDay" class="rc-day-l">Day</label>'
    . '<a class="sxw-bt" href="/availability?day=' . e(date('Y-m-d', strtotime($day.' -1 day'))) . '" aria-label="Day before">‹</a>'
    . '<input type="date" id="rcDay" name="day" value="' . e($day) . '" onchange="this.form.submit()" aria-label="Day">'
    . '<a class="sxw-bt" href="/availability?day=' . e(date('Y-m-d', strtotime($day.' +1 day'))) . '" aria-label="Day after">›</a>'
    . (!$isToday ? '<a class="sxw-bt p" href="/availability">Today</a>' : '') . '</form>';
  sxw_head(TH('engineer') . ' availability', ($isToday ? 'Today' : date('l, d M Y', strtotime($day))) . ' · ' . (int)$sum['total'] . ' ' . Tlp('engineer') . ' shown — who is free, from when to when.', 'users', $dayForm);
?>
<?php if (function_exists('sched_tabs')) sched_tabs('availability'); ?>

<div class="sxw-kp" style="--n:4">
<?php
  sxw_kpi('ok', 'checkc', 'free', 'Free today', (string)$sum['AVAILABLE'], 'can be allocated', $href(['status' => 'AVAILABLE', 'alloc' => '']));
  sxw_kpi('info', 'brief', 'job', 'On a ' . Tl('job'), (string)$sum['ON_JOB'], 'busy ' . ($isToday ? 'today' : 'this day'), $href(['status' => 'ON_JOB', 'alloc' => '']));
  sxw_kpi('warn', 'cal', 'leave', 'On leave', (string)$sum['LEAVE'], $isToday ? 'today' : 'this day', $href(['status' => 'LEAVE', 'alloc' => '']));
  sxw_kpi('bad', 'x', 'other', 'Office / training / other', (string)($sum['OFFICE'] + $sum['TRAINING'] + $sum['OTHER']), 'in office ' . (int)$sum['OFFICE'] . ' · training · travel · WFH · half day', '');
?>
</div>

<?php //  D2 (Gate 6) — EXPLAIN AN ABSENCE.
      //  Somebody hired who has not started is deliberately not on this board.
      //  Saying nothing about them is how a coordinator concludes the record was
      //  lost, or worse, goes looking for a way to schedule them anyway. This
      //  states the fact and points at the list where their joining is recorded.
      //  It reports; it decides nothing. The roster above is unchanged.
      //  NAMED, not counted: they are named here, in their own group, with no
      //  controls — present, so nobody is hidden, and plainly not bookable.
  $jp   = (int) ($joiningPending ?? 0);
  $jpWho = is_array($joiningPendingPeople ?? null) ? $joiningPendingPeople : [];
  if ($jp > 0): ?>
  <div class="msg msg-info" style="margin:0 0 14px">
    <div><strong><?= $jp ?></strong> <?= $jp === 1 ? 'person has' : 'people have' ?> been hired but
      <strong>not yet joined</strong>, so they are not available for
      scheduling until their joining is recorded.</div>
    <?php if ($jpWho): ?>
      <div style="margin-top:7px;display:flex;flex-wrap:wrap;gap:6px">
        <?php foreach ($jpWho as $p): ?>
          <span class="pill p-warn" style="font-size:11.5px">
            <?= e($p['name'] ?: 'Unnamed') ?><?= !empty($p['office_name']) ? ' · ' . e($p['office_name']) : '' ?>
            <span class="muted">— awaited</span>
          </span>
        <?php endforeach; ?>
        <?php if ($jp > count($jpWho)): ?>
          <span class="muted" style="font-size:11.5px">and <?= $jp - count($jpWho) ?> more</span>
        <?php endif; ?>
      </div>
    <?php endif; ?>
    <div style="margin-top:6px"><a href="/m/inspectors?status=<?= e(WF_ST_JOINING) ?>">Open the team register &rarr;</a></div>
  </div>
<?php endif; ?>

<?php //  Owner, 3 Dec 2026 (answer 6) — Allocate from a person's card: the calls waiting for an
      //  engineer that your office allocates. Picking one opens that call's own allocation
      //  screen with this person already chosen; saving there runs every check as before.
  if (!empty($allocPerson) && $canAlloc):
    rec_card_open('Allocate ' . $allocPerson['name'] . ' — pick a waiting ' . Tl('call'), 'users', '<a class="sxw-bt" href="' . e($href(['alloc' => ''])) . '">Close</a>', 'id="rcAlloc"', 'rc-alloc');
    if (!$allocCalls): ?>
      <p class="muted" style="margin:0">No <?= e(Tlp('call')) ?> are waiting for an <?= e(Tl('engineer')) ?> in your <?= e(Tlp('office')) ?>.</p>
    <?php else: foreach ($allocCalls as $ac): ?>
      <div class="ox-row"><div class="c"><b><?= e($ac['call_code'] ?: ('#' . $ac['id'])) ?></b><small><?= e($ac['client_name'] ?: '—') ?></small></div>
        <div class="s"><small><?= e($ac['when'] ?? '') ?></small><?php if (!empty($ac['inspection_required_date'])): ?><small>Needed by <?= e(fdate($ac['inspection_required_date'])) ?></small><?php endif; ?></div><span></span>
        <a class="sxw-bt p" href="<?= e(rc_alloc_href((int)$ac['id'], (int)$allocPerson['id'])) ?>">Allocate</a></div>
    <?php endforeach; endif; ?>
    <p class="rc-note">The <?= e(Tl('call')) ?>'s allocation screen opens with <?= e($allocPerson['name']) ?> chosen. Saving it still checks the dates, certificates, office and everything else, as always.</p>
  <?php rec_card_close(); endif; ?>

<form method="get" action="/availability" class="rc-f" role="search">
  <input type="hidden" name="day" value="<?= e($day) ?>">
  <?php if (($month ?? '') !== ''): ?><input type="hidden" name="month" value="<?= e($month) ?>"><?php endif; ?>
  <input class="sxw-srch" type="search" name="q" value="<?= e($fq ?? '') ?>" placeholder="Search by name or code" aria-label="Search by name or code">
  <label><?= e(T('office')) ?><select name="office" onchange="this.form.submit()">
    <option value="">All my <?= e(Tlp('office')) ?></option>
    <?php foreach (($scopeOffices ?? $officeList ?? []) as $o): ?>
      <option value="<?= (int)$o['id'] ?>" <?= ((int)($fOffice ?? 0)===(int)$o['id'])?'selected':'' ?>><?= e($o['name']) ?></option>
    <?php endforeach; ?>
  </select></label>
  <?php if (!empty($tradeOpts)): ?>
  <label>Discipline<select name="trade" onchange="this.form.submit()" title="Filter by trade / discipline">
    <option value="">All</option>
    <?php foreach ($tradeOpts as $tid=>$tlabel): ?>
      <option value="<?= (int)$tid ?>" <?= ((int)($fTrade ?? 0)===(int)$tid)?'selected':'' ?>><?= e($tlabel) ?></option>
    <?php endforeach; ?>
  </select></label>
  <?php endif; ?>
  <label>Qualification<select name="qual" onchange="this.form.submit()" title="A skill, or a valid certificate">
    <option value="">All</option>
    <?php if ($qualOpts['skills']): ?><optgroup label="Skill">
      <?php foreach ($qualOpts['skills'] as $k => $l): ?><option value="<?= e($k) ?>" <?= ($fQual ?? '') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
    </optgroup><?php endif; ?>
    <?php if ($qualOpts['certs']): ?><optgroup label="Valid certificate">
      <?php foreach ($qualOpts['certs'] as $k => $l): ?><option value="<?= e($k) ?>" <?= ($fQual ?? '') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
    </optgroup><?php endif; ?>
  </select></label>
  <details class="sxw-fold"<?= $moreOn ? ' open' : '' ?>><summary><span class="x">More filters — <?= e(T('sbu')) ?>, status</span><?= rec_icon('down', 's chev') ?></summary>
    <div class="fb">
      <label><?= e(T('sbu')) ?><select name="sbu" onchange="this.form.submit()">
        <option value="">Any <?= e(T('sbu')) ?></option>
        <?php foreach (($sbuOpts ?? []) as $k=>$v): ?>
          <option value="<?= e($k) ?>" <?= (($fSbu ?? '')===$k)?'selected':'' ?>><?= e($v) ?></option>
        <?php endforeach; ?>
      </select></label>
      <label>Status<select name="status" onchange="this.form.submit()">
        <option value="">Any status</option>
        <?php foreach ($opts as $k=>$v): ?>
          <option value="<?= e($k) ?>" <?= (($fStatus ?? '')===$k)?'selected':'' ?>><?= e($v) ?></option>
        <?php endforeach; ?>
      </select></label>
    </div>
  </details>
  <button class="sxw-bt p" type="submit">Apply</button>
  <?php if ($anyFilter): ?><a class="sxw-bt" href="/availability?day=<?= e($day) ?>">Clear</a><?php endif; ?>
</form>

<?php if (!$rows): ?>
  <?php rec_card_open(''); ?><p class="muted" style="margin:0">No active <?= e(Tlp('engineer')) ?> <?= $anyFilter ? 'match these filters' : 'are posted to your office(s) yet' ?>. <?php if (!$anyFilter): ?>Set a <?= e(Tl('engineer')) ?>'s <strong>posted office</strong> on the Inspector master so they appear here.<?php endif; ?></p><?php rec_card_close(); ?>
<?php else: ?>
<nav class="sxw-tabs" data-sxw-tabs aria-label="Who to show">
  <button type="button" data-for="rcFree" class="on">Free <?= $isToday ? 'today' : 'this day' ?> <em><?= count($free) ?></em></button>
  <button type="button" data-for="rcAll">Everyone <em><?= (int)$sum['total'] ?></em></button>
</nav>
<?php rec_card_open('', '', '', 'id="rcFree"'); ?>
  <?php if (!$free): ?><p class="muted" style="margin:0">Nobody is free <?= $isToday ? 'today' : 'on this day' ?>. "Who is free on a date" below finds the next opening.</p><?php endif; ?>
  <?php foreach ($free as $r) echo $card($r, false); ?>
<?php rec_card_close(); ?>
<?php rec_card_open('', '', '', 'id="rcAll" hidden'); ?>
  <?php // Everyone, grouped by office as the board always was — with Set status per person.
    $byOff = [];
    foreach ($rows as $r) $byOff[(int)($r['home_office_id'] ?? 0)][] = $r;
    ksort($byOff);
    foreach ($byOff as $oid => $list): ?>
    <h4 class="rc-grp"><?= e($offName($oid)) ?> (<?= count($list) ?>)</h4>
    <?php foreach ($list as $r) echo $card($r, true); ?>
  <?php endforeach; ?>
<?php rec_card_close(); ?>
<?php endif; ?>

<?php //  Owner, 7 Dec 2026 — the "Mark leave … several days" box that was here now opens under each person (Several days). ?>

<details class="sxw-fold" id="rcFreeBoth"><summary><span class="x">Free to allocate — free <?= $isToday ? 'today' : 'this day' ?> <em>and</em> tomorrow (<?= e(fdate($tomorrow)) ?>) · <?= count($freeBoth) ?></span><?= rec_icon('down', 's chev') ?></summary>
  <div class="fb">
    <?php if (!$freeBoth): ?>
      <p class="muted">Nobody is free across both days. Widen the filters, or use the date check below to find the next opening.</p>
    <?php else: ?>
      <div class="rc-fold-tbl"><table class="rc-tbl">
        <thead><tr><th><?= e(T('engineer')) ?></th><th class="l"><?= e(T('sbu')) ?></th><th class="l"><?= e(T('office')) ?></th><th></th></tr></thead>
        <tbody>
        <?php foreach ($freeBoth as $r): ?>
          <tr>
            <td><strong><?= e($r['name']) ?></strong><?= $r['emp_code'] ? ' <span class="muted">'.e($r['emp_code']).'</span>' : '' ?></td>
            <td class="l muted"><?= e($sbuMap[$r['sbu']] ?? $r['sbu'] ?? '—') ?></td>
            <td class="l muted"><?= e($offName((int)($r['home_office_id'] ?? 0))) ?></td>
            <td><span class="pill p-ok">free 2 days</span></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <p class="rc-note"><?= count($freeBoth) ?> of <?= (int)$sum['total'] ?> can take work starting today or tomorrow.</p>
    <?php endif; ?>
  </div>
</details>

<details class="sxw-fold" id="rcCheck"<?= $check ? ' open' : '' ?>><summary><span class="x">Who is free on a date — and for how long</span><?= rec_icon('down', 's chev') ?></summary>
  <div class="fb">
    <form method="get" action="/availability" class="rc-f" style="margin-top:10px">
      <input type="hidden" name="day" value="<?= e($day) ?>">
      <?php foreach (['q'=>$fq ?? '','office'=>$fOffice ?? '','sbu'=>$fSbu ?? '','trade'=>$fTrade ?? 0,'qual'=>$fQual ?? ''] as $k=>$v): ?>
        <?php if ($v !== '' && $v !== 0): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endif; ?>
      <?php endforeach; ?>
      <label>From<input type="date" name="check_from" value="<?= e($chkFrom ?: $day) ?>"></label>
      <label>Days needed<input type="number" min="1" max="30" name="check_days" value="<?= (int)($chkDays ?: 1) ?>" style="width:110px"></label>
      <button class="sxw-bt p" type="submit">Check</button>
    </form>
    <?php if ($check): ?>
      <p class="sub" style="margin:4px 0 6px">
        <b><?= (int)$check['fit'] ?></b> can cover <b><?= (int)$check['days'] ?> day(s)</b> from <b><?= e(fdate($check['from'])) ?></b>.
      </p>
      <div class="rc-fold-tbl"><table class="rc-tbl">
        <thead><tr><th><?= e(T('engineer')) ?></th><th class="l">From <?= e(fdate($check['from'])) ?></th><th class="l">Free until</th><th class="l">Then</th></tr></thead>
        <tbody>
        <?php foreach ($check['rows'] as $r): $w = $r['win']; ?>
          <tr<?= $r['covers'] ? ' style="background:color-mix(in srgb,var(--ok) 7%,transparent)"' : '' ?>>
            <td><strong><?= e($r['name']) ?></strong><?= $r['emp_code'] ? ' <span class="muted">'.e($r['emp_code']).'</span>' : '' ?></td>
            <td class="l">
              <?php if (!$w['free']): ?><span class="pill p-bad"><?= e(avail_label($w['next_reason'] ?: 'ON_JOB')) ?></span>
              <?php else: ?><span class="pill <?= $r['covers'] ? 'p-ok' : 'p-warn' ?>"><?= (int)$w['run'] ?> day(s) free</span><?php endif; ?>
            </td>
            <td class="l muted"><?= $w['free'] ? e(fdate($w['until'])) : '—' ?></td>
            <td class="l muted"><?= $w['next_busy'] ? e(fdate($w['next_busy'])) . ' · ' . e(avail_label($w['next_reason'])) : '<span class="muted">nothing booked</span>' ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <p class="rc-note">Green rows are free for the whole period asked for. Looks ahead <?= (int) rc_lookahead_days() ?> days (Settings → Display &amp; terms).</p>
    <?php else: ?>
      <p class="rc-note">Pick a date and how many days the <?= e(Tl('call')) ?> needs. You will get everyone who is free from that date, how long each stays free, and what they are on next.</p>
    <?php endif; ?>
  </div>
</details>

<details class="sxw-fold" id="rcMonth"<?= $grid ? ' open' : '' ?>><summary><span class="x"><?= $grid ? e(date('F Y', strtotime($grid['month'] . '-01'))) . ' at a glance' : 'A whole month at a glance' ?></span><?= rec_icon('down', 's chev') ?></summary>
  <div class="fb">
    <form method="get" action="/availability" class="rc-f" style="margin-top:10px">
      <input type="hidden" name="day" value="<?= e($day) ?>">
      <?php foreach (['q'=>$fq ?? '','office'=>$fOffice ?? '','sbu'=>$fSbu ?? '','status'=>$fStatus ?? '','trade'=>$fTrade ?? 0,'qual'=>$fQual ?? ''] as $k=>$v): ?>
        <?php if ($v !== '' && $v !== 0): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endif; ?>
      <?php endforeach; ?>
      <label>Month<input type="month" name="month" value="<?= e($month ?? '') ?>" title="Show the whole month"></label>
      <button class="sxw-bt p" type="submit">Show</button>
    </form>
<?php if ($grid && $grid['people']): ?>
  <div class="tbl-scroll" style="overflow-x:auto">
    <table class="dt" style="font-size:12px">
      <thead><tr><th style="position:sticky;left:0;background:var(--card);min-width:170px"><?= e(T('engineer')) ?></th>
        <?php foreach ($grid['days'] as $d): $wd=(int)date('N', strtotime($d)); ?>
          <th class="num" style="padding:6px 4px<?= $wd>=6?';color:var(--muted)':'' ?>"><?= (int)date('j', strtotime($d)) ?><br><span style="font-weight:400"><?= e(substr(date('D', strtotime($d)),0,1)) ?></span></th>
        <?php endforeach; ?>
        <th class="num">Free</th></tr></thead>
      <tbody>
      <?php foreach ($grid['people'] as $p): $pid=(int)$p['id']; $freeN=0; ?>
        <tr>
          <td style="position:sticky;left:0;background:var(--card)"><strong><?= e($p['name']) ?></strong></td>
          <?php foreach ($grid['days'] as $d):
            $st = $grid['matrix'][$pid][$d] ?? 'AVAILABLE';
            if ($st === 'AVAILABLE') $freeN++;
            $bg = $st === 'AVAILABLE' ? 'var(--ok)' : ($st === 'ON_JOB' ? 'var(--brand)' : ($st === 'LEAVE' ? 'var(--bad)' : 'var(--warn)'));
            $op = $st === 'AVAILABLE' ? '18%' : '55%';
          ?>
            <td class="num" title="<?= e(fdate($d)) ?> · <?= e(avail_label($st)) ?>"
                style="padding:4px 3px;background:color-mix(in srgb,<?= $bg ?> <?= $op ?>,transparent)"></td>
          <?php endforeach; ?>
          <td class="num"><b><?= $freeN ?></b></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <p class="rc-note">Green = free · blue = on a <?= e(Tl('job')) ?> · red = leave · amber = office, training, travel or WFH. Hover any cell for the date and status.</p>
<?php elseif ($grid): ?>
  <p class="rc-note">Nobody matches these filters in <?= e(date('F Y', strtotime($grid['month'] . '-01'))) ?>.</p>
<?php else: ?>
  <p class="rc-note">Pick a month to see every day of it, person by person.</p>
<?php endif; ?>
  </div>
</details>

<?php // Stage 1 B4 — external people in their own group, never counted as free. ?>
<?php if (!empty($external)): ?>
<details class="sxw-fold" id="rcExternal"><summary><span class="x">External — confirm with agency (<?= count($external) ?>)</span><?= rec_icon('down', 's chev') ?></summary>
  <div class="fb">
  <p class="rc-note" style="margin:8px 0">Freelancers and sub-contractors. Their diary is not ours, so they are not counted as free above — ask the agency before booking.</p>
  <ul style="margin:0;padding-left:18px">
    <?php foreach ($external as $x): ?>
      <li><?= e($x['name']) ?><?= ($x['agency_name'] ?? '') !== '' ? ' <span class="muted">· ' . e($x['agency_name']) . '</span>' : '' ?>
        <span class="pill p-mut" style="margin-left:4px"><?= e(res_class($x)['label']) ?></span>
        <?php if (strtoupper((string)($x['roll_type'] ?? '')) === 'OWN'): ?><span class="pill p-warn" title="Data health: an external person is also marked &quot;own roll&quot; — correct one of the two on the person's record. Nothing is changed automatically.">check: also marked own roll</span><?php endif; ?></li>
    <?php endforeach; ?>
  </ul>
  </div>
</details>
<?php endif; ?>

<div class="rc-acts">
  <?php if (function_exists('sched_board_can') && sched_board_can()): ?><a class="sxw-bt" href="/schedule"><?= rec_icon('cal', 's') ?>Scheduling board</a><?php endif; ?>
  <?php if ($canAlloc): ?><a class="sxw-bt p" href="/calls?f=no_engineer"><?= rec_icon('users', 's') ?>Allocate a waiting <?= e(Tl('call')) ?></a><?php endif; ?>
</div>

<form id="av-post" method="post" action="/availability?day=<?= e($day) ?>" style="display:none">
  <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
  <input type="hidden" name="inspector_id" id="av-post-id">
  <input type="hidden" name="status" id="av-post-status">
  <input type="hidden" name="note" id="av-post-note">
</form>
</div>

<script>
//  Owner, 7 Dec 2026 — "Several days" opens / closes the From … To … box under that person.
(function(){
  document.addEventListener('click', function(ev){
    var a = ev.target.closest('[data-sev]'), c = ev.target.closest('[data-sev-close]');
    if (!a && !c) return;
    var id = (a || c).getAttribute(a ? 'data-sev' : 'data-sev-close'), f = document.getElementById('av-sev-' + id);
    if (!f) return; ev.preventDefault();
    f.hidden = c ? true : !f.hidden;
    var b = document.querySelector('[data-sev="' + id + '"]'); if (b) b.setAttribute('aria-expanded', f.hidden ? 'false' : 'true');
    if (!f.hidden) { var x = f.querySelector('input[name=from]'); if (x) x.focus(); }
  });
})();
</script>
<script>
(function(){
  var day = <?= json_encode($day) ?>;
  var labels = <?= json_encode($opts) ?>;
  var tones = <?= json_encode(['AVAILABLE'=>'p-ok','ON_JOB'=>'p-info','LEAVE'=>'p-bad','HALF_DAY'=>'p-warn','TRAINING'=>'p-warn','WFH'=>'p-warn','TRAVEL'=>'p-warn','OFFICE'=>'p-warn']) ?>;
  document.querySelectorAll('.av-sel').forEach(function(sel){
    sel.addEventListener('change', function(){
      var id = this.getAttribute('data-id'), status = this.value;
      var note = '';
      if (['LEAVE','TRAINING','WFH','TRAVEL','HALF_DAY','OFFICE'].indexOf(status) >= 0) {
        note = prompt('Note for this status (optional):', document.getElementById('av-note-'+id).textContent.trim()) || '';
      }
      // Field #14 (same root cause) — carry the CSRF token, or the global CSRF gate
      // rejects this POST and redirects to HTML, so r.json() throws and the pill never updates.
      var body = new URLSearchParams({inspector_id:id, status:status, note:note, ajax:'1', day:day, _csrf:'<?= e(csrf_token()) ?>'});
      fetch('/availability?day='+encodeURIComponent(day), {method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body:body.toString()})
        .then(function(r){ return r.json(); })
        .then(function(d){
          if (d && d.ok === false) { alert(d.error || 'Not changed.'); return; }
          if (d && d.warn) alert(d.warn);
          var pill = document.getElementById('av-pill-'+id);
          pill.textContent = d.label || labels[status] || status;
          pill.className = 'pill ' + (tones[status] || 'p-mut');
          document.getElementById('av-note-'+id).textContent = note;
        })
        .catch(function(){ /* fall back to full submit */
          document.getElementById('av-post-id').value = id;
          document.getElementById('av-post-status').value = status;
          document.getElementById('av-post-note').value = note;
          document.getElementById('av-post').submit();
        });
    });
  });
})();
</script>
<?php sxw_script(); sxw_bottom('/availability', null, 'operations'); ?>
