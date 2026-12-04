<?php
//  "Plan & changes" — one card on every deputation (owner, 4 Dec 2026; pictures W2M47Z9n).
//  Who works which day, where the deputation stands, and the five changes:
//  Change engineer · Add an engineer · Extend · Suspend / Resume · End early.
//  Each office sees the buttons for its own part; the executing office of a call another
//  office holds gets "Ask …" buttons for the contracting office's part.
//  Needs: $job (a jobs row). $dcBack = 'call' when rendered on the call page.
if (!function_exists('dc_migrate') || empty($job['id'])) return;
dc_migrate();
$dcJob  = ops_one("SELECT * FROM jobs WHERE id=?", [(int)$job['id']]) ?: $job;
$dcCall = ops_one("SELECT * FROM calls WHERE id=?", [(int)$dcJob['call_id']]) ?: [];
$dcC = dc_can_contract($dcJob, $dcCall); $dcX = dc_can_exec($dcJob, $dcCall); $dcCross = dc_is_cross($dcJob, $dcCall);
if (!$dcC && !$dcX) return;
$dcBack = $dcBack ?? 'job';
$dcId = (int)$dcJob['id'];
$dcHoldN = dc_office_name(dc_hold_office($dcJob, $dcCall)); $dcExeN = dc_office_name(dc_exec_office($dcJob, $dcCall));
$dcOpen = empty($dcJob['closed_flag']);
$dcDates = array_values(array_filter(explode(',', (string)$dcJob['inspection_dates'])));
[$dcState, $dcTone] = dc_state_words($dcJob);
$dcTl = dc_timeline($dcJob);
$dcReq = dc_requests_for_job($dcId);
$dcHist = dc_history($dcId);
$dcExtras = dc_extras($dcId);
$dcEng = $dcX ? dc_engineer_choices($dcJob, $dcCall) : [];
$dcSus = dc_suspension_open($dcId);
$dcAsk = !$dcC && $dcCross;                       // the executing office asks for the contracting office's part
$dcSeeCredit = $dcCross && (float)$dcJob['credit_rate'] > 0;
$dcAct = '/dep-change?id=' . $dcId;
$dcHid = function () use ($dcBack) { return '<input type="hidden" name="back" value="' . e($dcBack) . '">'; };
$dcToday = date('Y-m-d');
$dcSusN = count(array_filter($dcTl['cells'], fn($c) => $c['state'] === 'sus'));
$dcPeople = $dcTl['people'];
//  Owner, 4 Dec 2026 — the shift and what each kind of day comes to.
$dcShift = function_exists('sp_shift') ? sp_shift($dcJob) : '';
$dcNight = $dcShift === 'NIGHT';
$dcSp = function_exists('sp_breakdown') ? sp_breakdown($dcJob, $dcCall) : [];
$dcSpAny = false; foreach ($dcSp as $r) if ($r['mult'] != 1.0 || $r['cr_mult'] != 1.0) $dcSpAny = true;
?>
<div class="panel dc-card" id="<?= $dcBack === 'call' ? 'plan-' . $dcId : 'plan' ?>" data-dc-job="<?= $dcId ?>">
  <div class="dc-head">
    <div><h3 style="margin:0">Plan &amp; changes <?php if ($dcBack === 'call'): ?><span class="muted">· <?= e($dcJob['job_code']) ?></span><?php endif; ?></h3>
      <div class="muted dc-sub"><?php if (function_exists('sp_shift')): ?><span class="pill <?= $dcNight ? 'p-info' : 'p-mut' ?>"><?= $dcNight ? '🌙 Night shift' : ($dcShift === 'DAY' ? 'Day shift' : 'Full day') ?></span> · <?php endif; ?><?= $dcCross ? e($dcExeN) . ' does the work · ' . e($dcHoldN) . ' holds the contract' : e($dcExeN ?: $dcHoldN) . ' does the work and holds the contract' ?></div></div>
    <span class="pill <?= e($dcTone) ?>"><?= e($dcState) ?></span>
  </div>

  <?php // ---- Requests between the offices: the one waiting for me first ---------------------- ?>
  <?php foreach ($dcReq as $r): $rp = json_decode((string)$r['params'], true) ?: [];
        $mine = dc_request_can_answer($r, $dcJob, $dcCall); $fromMe = !$mine && dc_request_can_withdraw($r, $dcJob, $dcCall);
        $isInstr = $r['kind'] === 'ADD_ENG' && (int)$r['from_office_id'] === dc_hold_office($dcJob, $dcCall); ?>
    <div class="dc-req <?= $mine ? 'is-mine' : '' ?>">
      <div class="dc-req-t"><b><?= $isInstr ? 'Instruction' : 'Request' ?> from <?= e(dc_office_name((int)$r['from_office_id'])) ?>:</b> <?= e($r['summary']) ?>
        <div class="muted">“<?= e($r['reason']) ?>” — <?= e($r['by_name']) ?>, <?= e(dc_fd(substr((string)$r['at'], 0, 10))) ?></div></div>
      <?php if ($mine && $dcOpen): ?>
        <div class="dc-req-a">
        <?php if ($isInstr && $dcX): ?>
          <form method="post" action="<?= e($dcAct) ?>" class="dc-inline"><?= $dcHid() ?><input type="hidden" name="act" value="fulfil_add"><input type="hidden" name="request_id" value="<?= (int)$r['id'] ?>">
            <label class="sr-only" for="dcf<?= (int)$r['id'] ?>">Engineer</label>
            <select class="form-control" id="dcf<?= (int)$r['id'] ?>" name="inspector_id" required><option value="">Pick the extra engineer…</option>
              <?php foreach ($dcEng as $i): if ((int)$i['id'] === (int)$dcJob['inspector_id']) continue; ?><option value="<?= (int)$i['id'] ?>"><?= e($i['name']) ?></option><?php endforeach; ?></select>
            <button class="btn small" type="submit">Add the engineer</button></form>
        <?php elseif ($r['kind'] === 'ADD_ENG' && $dcC): ?>
          <form method="post" action="<?= e($dcAct) ?>" class="dc-inline"><?= $dcHid() ?><input type="hidden" name="act" value="agree_add"><input type="hidden" name="request_id" value="<?= (int)$r['id'] ?>">
            <label class="dc-chk"><input type="checkbox" name="charged" value="1" checked data-dc-charge> Charge the <?= e(Tl('client')) ?></label>
            <input class="form-control" name="nocharge_reason" placeholder="Why not charged" data-dc-nocharge hidden>
            <button class="btn small" type="submit">Agree</button></form>
        <?php elseif ($dcC): $k = ['EXTEND' => 'extend', 'END_EARLY' => 'end', 'SUSPEND' => 'suspend', 'RESUME' => 'resume'][$r['kind']] ?? ''; ?>
          <button class="btn small" type="button" data-dc-open="<?= e($k) ?>" data-dc-fill='<?= e(json_encode($rp + ['request_id' => (int)$r['id'], 'reason' => $r['reason']])) ?>'>Review &amp; do it</button>
        <?php endif; ?>
          <details class="dc-dec"><summary class="btn small secondary">Decline</summary>
            <form method="post" action="<?= e($dcAct) ?>" class="dc-inline"><?= $dcHid() ?><input type="hidden" name="act" value="decline"><input type="hidden" name="request_id" value="<?= (int)$r['id'] ?>">
              <input class="form-control" name="decline_reason" required placeholder="Why — <?= e(dc_office_name((int)$r['from_office_id'])) ?> reads this"><button class="btn small danger" type="submit">Decline</button></form></details>
        </div>
      <?php elseif ($fromMe): ?>
        <div class="dc-req-a"><span class="pill p-info">Waiting for <?= e(dc_office_name((int)$r['to_office_id'])) ?></span>
          <form method="post" action="<?= e($dcAct) ?>" class="dc-inline"><?= $dcHid() ?><input type="hidden" name="act" value="withdraw"><input type="hidden" name="request_id" value="<?= (int)$r['id'] ?>"><button class="btn small secondary" type="submit">Withdraw</button></form></div>
      <?php else: ?><div class="dc-req-a"><span class="pill p-info">Waiting for <?= e(dc_office_name((int)$r['to_office_id'])) ?></span></div><?php endif; ?>
    </div>
  <?php endforeach; ?>

  <?php // ---- The numbers ----------------------------------------------------------------------- ?>
  <div class="dc-facts">
    <div><span class="k">Working days</span><b><?= count($dcDates) ?></b><span class="muted"><?= $dcDates ? e(dc_fd($dcDates[0])) . ' – ' . e(dc_fd(end($dcDates))) : '—' ?></span></div>
    <div><span class="k"><?= count($dcPeople) > 1 ? 'Engineers' : 'Engineer' ?></span><b><?= count($dcPeople) ?: '—' ?></b><span class="muted"><?= e(implode(', ', array_map(fn($p) => $p['name'] . ' (' . $p['n'] . ')', array_slice($dcPeople, 0, 3)))) ?></span></div>
    <?php if ($dcSusN): ?><div><span class="k">Suspended days</span><b><?= $dcSusN ?></b><span class="muted">not worked, not credited</span></div><?php endif; ?>
    <?php if ($dcSeeCredit): ?><div><span class="k">Credit to <?= e($dcExeN) ?></span><b><?= e(dc_money($dcJob['expected_credit'])) ?></b><span class="muted"><?= e(dc_money($dcJob['credit_rate'])) ?> × the days worked</span></div><?php endif; ?>
    <?php if ($dcExtras): ?><div><span class="k">Extra engineers</span><b><?= count($dcExtras) ?></b><span class="muted">linked <?= e(Tlp('job')) ?></span></div><?php endif; ?>
  </div>

  <?php // ---- Timeline: one cell a day, coloured by engineer -------------------------------------- ?>
  <?php if ($dcTl['cells']): ?>
  <div class="dc-tl" role="img" aria-label="Day-by-day plan from <?= e(dc_fd($dcTl['first'])) ?> to <?= e(dc_fd($dcTl['last'])) ?>">
    <?php foreach ($dcTl['cells'] as $c):
      $t = dc_fd($c['d']) . ': ' . ['work' => $c['who'], 'ext' => $c['who'] . ' (extended)', 'sus' => 'suspended', 'cut' => 'after the early end', 'off' => 'not a working day'][$c['state']]; ?>
      <span class="dc-c s-<?= e($c['state']) ?><?= isset($c['idx']) ? ' e' . ((int)$c['idx'] % 5) : '' ?><?= $c['d'] === $dcToday ? ' today' : '' ?><?= !empty($c['done']) ? ' done' : '' ?><?= ($dcNight && in_array($c['state'], ['work', 'ext'], true)) ? ' night' : '' ?><?= !empty($c['hol']) ? ' hol' : '' ?>" title="<?= e($t . ($dcNight && in_array($c['state'], ['work', 'ext'], true) ? ' · night' : '') . (!empty($c['hol']) ? ' · Sunday / holiday worked' : '')) ?>"></span>
    <?php endforeach; ?>
  </div>
  <div class="dc-tl-x muted"><span><?= e(dc_fd($dcTl['first'])) ?></span><span><?= e(dc_fd($dcTl['last'])) ?></span></div>
  <div class="dc-legend">
    <?php foreach ($dcPeople as $p): ?><span><i class="dc-c s-work e<?= (int)$p['idx'] % 5 ?>"></i><?= e($p['name']) ?></span><?php endforeach; ?>
    <?php if (array_filter($dcTl['cells'], fn($c) => $c['state'] === 'ext')): ?><span><i class="dc-c s-ext e0"></i>extended</span><?php endif; ?>
    <?php if ($dcSusN): ?><span><i class="dc-c s-sus"></i>suspended</span><?php endif; ?>
    <?php if (array_filter($dcTl['cells'], fn($c) => $c['state'] === 'cut')): ?><span><i class="dc-c s-cut"></i>dropped (ended early)</span><?php endif; ?>
    <?php if ($dcNight): ?><span><i class="dc-c s-work e0 night"></i>night shift</span><?php endif; ?>
    <?php if (array_filter($dcTl['cells'], fn($c) => !empty($c['hol']))): ?><span><i class="dc-c s-work e0 hol"></i>Sunday / holiday worked</span><?php endif; ?>
    <span><i class="dc-c s-off"></i>Sunday / holiday</span>
  </div>
  <?php endif; ?>
  <?php // Owner, 4 Dec 2026 — what each kind of day comes to, only when some day is special. The
        // executing office sees the credit column only; the client column is the contracting office's. ?>
  <?php if ($dcSpAny): ?>
  <details class="fold dc-sp" open><summary>Special days <span class="sub">nights, Sundays and holidays at their rates</span></summary>
    <div class="fold-body"><div class="dt-scroll"><table class="dt"><thead><tr><th>Days</th><th>Kind</th><?php if ($dcC): ?><th class="num"><?= e(T('client')) ?></th><?php endif; ?><?php if ($dcCross): ?><th class="num">Credit to <?= e($dcExeN) ?></th><?php endif; ?></tr></thead><tbody>
    <?php $tC = 0; $tR = 0; $tD = 0; foreach ($dcSp as $r): $tC += $r['client']; $tR += $r['credit']; $tD += $r['days']; ?>
      <tr><td><?= (int)$r['days'] ?></td><td><?= e($r['label']) ?> · <?= e(sp_fmt($r['mult'])) ?><?= $dcCross && $r['cr_mult'] != $r['mult'] ? ' <span class="muted">(credit ' . e(sp_fmt($r['cr_mult'])) . ')</span>' : '' ?><?= $r['higher'] ? ' <span class="muted">— the higher of the two</span>' : '' ?></td>
        <?php if ($dcC): ?><td class="num"><?= e(dc_money($r['client'])) ?></td><?php endif; ?><?php if ($dcCross): ?><td class="num"><?= e(dc_money($r['credit'])) ?></td><?php endif; ?></tr>
    <?php endforeach; ?>
      <tr><th><?= (int)$tD ?></th><th></th><?php if ($dcC): ?><th class="num"><?= e(dc_money($tC)) ?></th><?php endif; ?><?php if ($dcCross): ?><th class="num"><?= e(dc_money($tR)) ?></th><?php endif; ?></tr>
    </tbody></table></div>
    <small class="muted">The <?= e(Tl('call')) ?>'s figures: <?= e(sp_summary(sp_job_mults($dcJob, 'client', $dcCall))) ?><?= $dcCross && sp_job_mults($dcJob, 'credit', $dcCall) != sp_job_mults($dcJob, 'client', $dcCall) ? ' · credit ' . e(sp_summary(sp_job_mults($dcJob, 'credit', $dcCall))) : '' ?>. A night that is also a Sunday or holiday takes the higher one.</small></div>
  </details>
  <?php endif; ?>

  <?php // ---- The five buttons ------------------------------------------------------------------- ?>
  <?php if ($dcOpen): $stopped = trim((string)($dcJob['billing_stop_on'] ?? '')) !== ''; ?>
  <div class="dc-btns">
    <?php if ($dcX): ?><button type="button" class="btn small" data-dc-open="change">Change engineer</button><?php endif; ?>
    <button type="button" class="btn small secondary" data-dc-open="add"><?= $dcC || !$dcCross ? 'Add an engineer' : 'Ask for an extra engineer' ?></button>
    <?php if (!$stopped): ?><button type="button" class="btn small secondary" data-dc-open="extend"><?= $dcAsk ? 'Ask to extend' : 'Extend' ?></button><?php endif; ?>
    <?php if ($dcSus !== ''): ?><button type="button" class="btn small secondary" data-dc-open="resume"><?= $dcAsk ? 'Ask to resume' : 'Resume' ?></button>
    <?php elseif (!$stopped): ?><button type="button" class="btn small secondary" data-dc-open="suspend"><?= $dcAsk ? 'Ask to suspend' : 'Suspend' ?></button><?php endif; ?>
    <?php if (!$stopped): ?><button type="button" class="btn small secondary" data-dc-open="end"><?= $dcAsk ? 'Ask to end early' : 'End early' ?></button><?php endif; ?>
  </div>
  <?php if ($dcAsk): ?><p class="muted dc-note">Extending, suspending or ending this <?= e(Tl('job')) ?> changes what <?= e($dcHoldN) ?> bills — so <?= e($dcHoldN) ?> does it. Your request shows on their Home; you see the answer here.</p><?php endif; ?>

  <?php // Change engineer — the executing office ?>
  <?php if ($dcX): ?>
  <form method="post" action="<?= e($dcAct) ?>" class="dc-form" data-dc-form="change" hidden><?= $dcHid() ?><input type="hidden" name="act" value="change_eng">
    <h4>Change engineer <span class="muted">— for some days or the rest of the <?= e(Tl('job')) ?>. The days, the credit and the <?= e(Tl('client')) ?>'s bill stay the same.</span></h4>
    <div class="dc-grid">
      <label>From<input class="form-control" type="date" name="from" required value="<?= e(max($dcToday, $dcDates[0] ?? $dcToday)) ?>" min="<?= e($dcDates[0] ?? '') ?>" max="<?= e(end($dcDates) ?: '') ?>"></label>
      <label>To<input class="form-control" type="date" name="to" required value="<?= e(end($dcDates) ?: '') ?>" min="<?= e($dcDates[0] ?? '') ?>" max="<?= e(end($dcDates) ?: '') ?>"></label>
      <label>Who takes over<select class="form-control" name="inspector_id" required><option value="">Pick…</option>
        <?php foreach ($dcEng as $i): ?><option value="<?= (int)$i['id'] ?>"><?= e($i['name']) ?><?= !empty($i['emp_code']) ? ' (' . e($i['emp_code']) . ')' : '' ?></option><?php endforeach; ?></select></label>
      <label>Why<select class="form-control" name="why" required><option value="">Pick…</option><?php foreach (DC_ENG_REASONS as $k => $v): ?><option value="<?= e($k) ?>"><?= e($v) ?></option><?php endforeach; ?></select></label>
      <label class="dc-wide">Note <span class="muted">(needed for “Other”)</span><input class="form-control" name="note" maxlength="300"></label>
      <label class="dc-wide" data-dc-late hidden>Those days are already past — why is this entered late?<input class="form-control" name="late_reason" maxlength="300"></label>
    </div>
    <p class="muted dc-note">The new engineer is checked for every day — another <?= e(Tl('job')) ?> or leave stops the change. A day already closed keeps whoever worked it. The earlier engineer is free on those days.</p>
    <div class="dc-foot"><button class="btn" type="submit">Change engineer</button><button class="btn secondary" type="button" data-dc-close>Cancel</button></div>
  </form>
  <?php endif; ?>

  <?php // Add an engineer — only on the contracting office's word ?>
  <form method="post" action="<?= e($dcAct) ?>" class="dc-form" data-dc-form="add" hidden><?= $dcHid() ?><input type="hidden" name="act" value="add_eng">
    <h4><?= $dcC || !$dcCross ? 'Add an engineer' : 'Ask for an extra engineer' ?> <span class="muted">— in addition to the present one<?= $dcCross ? ($dcC ? '. ' . e($dcExeN) . ' picks the person and adds him.' : '. Nothing is added until ' . e($dcHoldN) . ' agrees — the client pays for him.') : '' ?></span></h4>
    <div class="dc-grid">
      <label>From<input class="form-control" type="date" name="date_from" required value="<?= e(max($dcToday, $dcDates[0] ?? $dcToday)) ?>"></label>
      <label>To<input class="form-control" type="date" name="date_to" value=""></label>
      <?php if (function_exists('sp_shift')): ?>
      <div><span class="lab-like">Shift</span><div class="sp-seg" role="radiogroup" aria-label="Shift of the extra engineer">
        <?php foreach (SP_SHIFTS as $k => $v): ?><label><input type="radio" name="shift" value="<?= e($k) ?>" <?= $dcShift === $k ? 'checked' : '' ?>><span><?= $k === 'NIGHT' ? '🌙 ' : '' ?><?= e($v) ?></span></label><?php endforeach; ?>
      </div></div>
      <?php endif; ?>
      <?php if (!$dcCross && $dcX): ?>
      <label>Who<select class="form-control" name="inspector_id" required><option value="">Pick…</option>
        <?php foreach ($dcEng as $i): if ((int)$i['id'] === (int)$dcJob['inspector_id']) continue; ?><option value="<?= (int)$i['id'] ?>"><?= e($i['name']) ?></option><?php endforeach; ?></select></label>
      <?php endif; ?>
      <?php if ($dcC): ?>
      <label class="dc-chk dc-wide"><input type="checkbox" name="charged" value="1" checked data-dc-charge> Charge the <?= e(Tl('client')) ?> for the extra engineer <span class="muted">(<?= $dcCross ? e($dcExeN) . ' is credited for his days either way' : 'his days are billed' ?>)</span></label>
      <label class="dc-wide" data-dc-nocharge hidden>Why is the <?= e(Tl('client')) ?> not charged?<input class="form-control" name="nocharge_reason" maxlength="300"></label>
      <?php endif; ?>
      <label class="dc-wide">Why is an extra engineer needed?<input class="form-control" name="reason" required maxlength="400" placeholder="e.g. client asked for a second shift on the pour"></label>
    </div>
    <p class="muted dc-note">The working days between the two dates are taken — Sundays and holidays stepped over (leave “To” empty for one day). He goes on a linked <?= e(Tl('job')) ?> of his own, so his days, reports and expenses stay apart. A replacement is not this — use Change engineer.</p>
    <div class="dc-foot"><button class="btn" type="submit"><?= $dcCross ? ($dcC ? 'Send to ' . e($dcExeN) : 'Send to ' . e($dcHoldN)) : 'Add the engineer' ?></button><button class="btn secondary" type="button" data-dc-close>Cancel</button></div>
  </form>

  <?php // Extend ?>
  <form method="post" action="<?= e($dcAct) ?>" class="dc-form" data-dc-form="extend" hidden><?= $dcHid() ?><input type="hidden" name="act" value="extend"><input type="hidden" name="request_id" value="">
    <h4><?= $dcAsk ? 'Ask to extend' : 'Extend' ?> <span class="muted">— working days are added after <?= e(dc_fd(end($dcDates) ?: '')) ?>; Sundays and holidays are stepped over.</span></h4>
    <div class="dc-grid">
      <label class="dc-chk"><input type="radio" name="mode" value="DAYS" checked> By working days <input class="form-control dc-n" type="number" name="n" min="1" max="400" value="5"></label>
      <label class="dc-chk"><input type="radio" name="mode" value="DATE"> To a date <input class="form-control" type="date" name="to" min="<?= e(end($dcDates) ?: '') ?>"></label>
      <label class="dc-wide">Why<input class="form-control" name="reason" maxlength="400" <?= $dcAsk ? 'required' : '' ?> placeholder="e.g. client extended the pour by a week"></label>
    </div>
    <div class="dc-prev" data-dc-prev="extend" aria-live="polite"></div>
    <div class="dc-foot"><button class="btn" type="submit"><?= $dcAsk ? 'Send to ' . e($dcHoldN) : 'Extend' ?></button><button class="btn secondary" type="button" data-dc-close>Cancel</button></div>
  </form>

  <?php // Suspend / Resume ?>
  <form method="post" action="<?= e($dcAct) ?>" class="dc-form" data-dc-form="suspend" hidden><?= $dcHid() ?><input type="hidden" name="act" value="suspend"><input type="hidden" name="request_id" value="">
    <h4><?= $dcAsk ? 'Ask to suspend' : 'Suspend' ?> <span class="muted">— the engineer is free on those days and they are not credited; the end date stays (extend to add days back).</span></h4>
    <div class="dc-grid">
      <label>From<input class="form-control" type="date" name="from" required value="<?= e($dcToday) ?>"></label>
      <label>Work resumes on <span class="muted">(if known)</span><input class="form-control" type="date" name="resume"></label>
      <label class="dc-wide">Why<input class="form-control" name="reason" required maxlength="400" placeholder="e.g. client stopped the site for a statutory audit"></label>
    </div>
    <div class="dc-foot"><button class="btn" type="submit"><?= $dcAsk ? 'Send to ' . e($dcHoldN) : 'Suspend' ?></button><button class="btn secondary" type="button" data-dc-close>Cancel</button></div>
  </form>
  <form method="post" action="<?= e($dcAct) ?>" class="dc-form" data-dc-form="resume" hidden><?= $dcHid() ?><input type="hidden" name="act" value="resume"><input type="hidden" name="request_id" value="">
    <h4><?= $dcAsk ? 'Ask to resume' : 'Resume' ?> <span class="muted">— suspended since <?= e(dc_fd($dcSus)) ?>.</span></h4>
    <div class="dc-grid">
      <label>Work resumes on<input class="form-control" type="date" name="date" required value="<?= e($dcToday) ?>"></label>
      <label class="dc-wide">Note<input class="form-control" name="reason" maxlength="400" <?= $dcAsk ? 'required' : '' ?>></label>
    </div>
    <div class="dc-foot"><button class="btn" type="submit"><?= $dcAsk ? 'Send to ' . e($dcHoldN) : 'Resume' ?></button><button class="btn secondary" type="button" data-dc-close>Cancel</button></div>
  </form>

  <?php // End early ?>
  <form method="post" action="<?= e($dcAct) ?>" class="dc-form" data-dc-form="end" hidden><?= $dcHid() ?><input type="hidden" name="act" value="end"><input type="hidden" name="request_id" value="">
    <h4><?= $dcAsk ? 'Ask to end early' : 'End early' ?> <span class="muted">— the days after the last working day are dropped; the engineer is free from the next day.</span></h4>
    <div class="dc-grid">
      <label>Last working day<input class="form-control" type="date" name="date" required value="<?= e(max($dcToday, $dcDates[0] ?? $dcToday)) ?>" min="<?= e($dcDates[0] ?? '') ?>"></label>
      <label>What happened<select class="form-control" name="kind" required><option value="">Pick…</option><?php foreach ((defined('BILLUNIT_STOP_KINDS') ? BILLUNIT_STOP_KINDS : []) as $k => $v): ?><option value="<?= e($k) ?>"><?= e($v) ?></option><?php endforeach; ?></select></label>
      <label class="dc-wide">Why<input class="form-control" name="reason" required maxlength="400" placeholder="e.g. client cancelled the remaining fabrication"></label>
    </div>
    <div class="dc-prev" data-dc-prev="end" aria-live="polite"></div>
    <div class="dc-foot"><button class="btn danger" type="submit"><?= $dcAsk ? 'Send to ' . e($dcHoldN) : 'End early' ?></button><button class="btn secondary" type="button" data-dc-close>Cancel</button></div>
  </form>
  <?php endif; ?>

  <?php // ---- Extra engineers on this work ---------------------------------------------------------- ?>
  <?php if ($dcExtras): ?>
  <h4 class="dc-h4">Extra engineers</h4>
  <div class="dt-scroll"><table class="dt"><thead><tr><th><?= e(TH('job')) ?></th><th>Engineer</th><th>Days</th><th>Client charged</th><?php if ($dcCross): ?><th class="num">Credit</th><?php endif; ?></tr></thead><tbody>
    <?php foreach ($dcExtras as $x): $xd = array_values(array_filter(explode(',', (string)$x['inspection_dates']))); ?>
      <tr><td><?= scope_allows($x['executing_office_id'] ?? null, $x['sbu'] ?? null) ? '<a href="/job?id=' . (int)$x['id'] . '">' . e($x['job_code']) . '</a>' : e($x['job_code']) ?></td>
        <td><?= e($x['inspector_name'] ?: '—') ?></td><td><?= count($xd) ?> <span class="muted">· <?= $xd ? e(dc_fd($xd[0])) . ($xd[0] !== end($xd) ? ' – ' . e(dc_fd(end($xd))) : '') : '' ?></span></td>
        <td><?= !empty($x['extra_charged']) ? '<span class="pill p-ok">Yes</span>' : '<span class="pill p-mut">No</span>' ?></td>
        <?php if ($dcCross): ?><td class="num"><?= e(dc_money($x['expected_credit'])) ?></td><?php endif; ?></tr>
    <?php endforeach; ?></tbody></table></div>
  <?php endif; ?>

  <?php // ---- History -------------------------------------------------------------------------------- ?>
  <?php if ($dcHist): ?>
  <details class="fold dc-hist"><summary>Changes &amp; requests <span class="sub"><?= count($dcHist) ?> — who, when, why</span></summary>
    <div class="fold-body"><div class="dt-scroll"><table class="dt"><thead><tr><th>When</th><th>What</th><th>Why</th><th>By</th><th>Status</th></tr></thead><tbody>
    <?php foreach ($dcHist as $h): ?>
      <tr><td><?= e(dc_fd(substr((string)$h['at'], 0, 10))) ?></td>
        <td><b><?= e(($h['is_request'] ? ((int)$h['from_office_id'] === dc_hold_office($dcJob, $dcCall) && $h['kind'] === 'ADD_ENG' ? 'Instruction · ' : 'Request · ') : '') . (DC_KINDS[$h['kind']] ?? $h['kind'])) ?></b><br><span class="muted"><?= e($h['summary']) ?></span></td>
        <td><?= e($h['reason']) ?><?= $h['decline_reason'] !== '' ? '<br><span class="muted">Answer: ' . e($h['decline_reason']) . '</span>' : '' ?></td>
        <td><?= e($h['by_name']) ?><?= $h['decided_by'] !== '' ? '<br><span class="muted">answered by ' . e($h['decided_by']) . '</span>' : '' ?></td>
        <td><span class="pill <?= ['PENDING' => 'p-info', 'DONE' => 'p-ok', 'DECLINED' => 'p-bad', 'WITHDRAWN' => 'p-mut'][$h['status']] ?? 'p-mut' ?>"><?= e(DC_STATUSES[$h['status']] ?? $h['status']) ?></span></td></tr>
    <?php endforeach; ?></tbody></table></div></div>
  </details>
  <?php endif; ?>
</div>
<?php if (empty($GLOBALS['__dc_js'])): $GLOBALS['__dc_js'] = 1; ?>
<script>
(function () {
  function card(el) { return el.closest('.dc-card'); }
  document.addEventListener('click', function (e) {
    var o = e.target.closest('[data-dc-open]');
    if (o) {
      var c = card(o), k = o.getAttribute('data-dc-open');
      c.querySelectorAll('[data-dc-form]').forEach(function (f) { f.hidden = f.getAttribute('data-dc-form') !== k; });
      var f = c.querySelector('[data-dc-form="' + k + '"]'); if (!f) return;
      var fill = o.getAttribute('data-dc-fill');
      if (fill) { try { var d = JSON.parse(fill); Object.keys(d).forEach(function (n) {
        var ins = f.querySelectorAll('[name="' + n + '"]'); ins.forEach(function (i) { if (i.type === 'radio') i.checked = i.value === d[n]; else i.value = d[n]; }); }); } catch (x) {} }
      f.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); var first = f.querySelector('input:not([type=hidden]),select'); if (first) first.focus();
      preview(f); return;
    }
    var x = e.target.closest('[data-dc-close]'); if (x) { x.closest('[data-dc-form]').hidden = true; }
  });
  document.addEventListener('change', function (e) {
    var ch = e.target.closest('[data-dc-charge]');
    if (ch) { var w = ch.closest('form').querySelector('[data-dc-nocharge]'); if (w) { w.hidden = ch.checked; var i = w.tagName === 'INPUT' ? w : w.querySelector('input'); if (i) i.required = !ch.checked; } }
    var f = e.target.closest('[data-dc-form]'); if (f) preview(f);
    if (f && f.getAttribute('data-dc-form') === 'change') {
      var late = f.querySelector('[data-dc-late]'), from = f.querySelector('[name=from]').value, today = new Date().toISOString().slice(0, 10);
      if (late) { late.hidden = !(from && from < today); late.querySelector('input').required = !late.hidden; }
    }
  });
  var timer;
  function preview(f) {
    var k = f.getAttribute('data-dc-form'), box = f.querySelector('[data-dc-prev]'); if (!box) return;
    var job = card(f).getAttribute('data-dc-job'), q = '/dep-change-preview?id=' + job + '&act=' + k;
    if (k === 'extend') { var m = f.querySelector('[name=mode]:checked').value; q += '&mode=' + m + '&n=' + encodeURIComponent(f.querySelector('[name=n]').value) + '&to=' + encodeURIComponent(f.querySelector('[name=to]').value); }
    else q += '&date=' + encodeURIComponent(f.querySelector('[name=date]').value);
    clearTimeout(timer); timer = setTimeout(function () {
      fetch(q, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (p) {
        var h = '';
        if (k === 'extend' && p.from_txt) h = 'Adds <b>' + p.n_add + '</b> working day' + (p.n_add === 1 ? '' : 's') + ': ' + p.from_txt + ' – ' + p.to_txt + ' · <b>' + p.total + '</b> days in all';
        if (k === 'end' && p.date_txt) h = '<b>' + p.worked + '</b> days worked, <b>' + p.dropped + '</b> dropped · engineer free from <b>' + p.free_from_txt + '</b>';
        if (p.credit_new_txt) h += ' · credit ' + p.credit_now_txt + ' → <b>' + p.credit_new_txt + '</b>';
        if (p.warn) h += '<div class="msg msg-warning" style="margin:6px 0 0">' + p.warn + '</div>';
        if (p.error) h = '<div class="msg msg-error" style="margin:0">' + p.error + '</div>';
        box.innerHTML = h;
      }).catch(function () { box.textContent = ''; });
    }, 250);
  }
})();
</script>
<?php endif; ?>
