<?php
// ============================================================================
//  Shifts and special-day rates — owner, 4 Dec 2026 (pictures 6k2C8N8t, "Ok proceed").
//
//  SHIFT on every deputation and every added engineer: Full day (normal) · Day · Night.
//  Full day counts as a day shift. One engineer, one shift a date: never Day and Night
//  on the same date, never a Day shift the morning after a Night shift (answer 2 A).
//
//  SPECIAL-DAY MULTIPLIERS — night shift, weekly off (Sunday), public holiday:
//    Settings (starting values, 1.0 = the same rate)  →  the quotation  →  the call.
//  Every figure can be typed over (owner: most TPI agencies quote 1.5× and do not
//  charge it); a figure on the call different from its quotation is shown in yellow
//  with both figures. The credit to the executing office uses the same multipliers
//  unless the office that raised the call changes them (answer 1); they lock with the
//  agreed credit. A day that is both night and a holiday takes the HIGHER multiplier,
//  never both (answer 3 A). Applies to prices per man-day / half man-day only; a man-month
//  or lump-sum price already covers every day. A deputation keeps the multipliers it
//  was allocated with (copied on to it); changing Settings or the quotation later never
//  alters it — only the call's own figures flow to its open deputations.
// ============================================================================

const SP_SHIFTS = ['' => 'Full day', 'DAY' => 'Day', 'NIGHT' => 'Night'];
const SP_KINDS  = ['night' => 'Night shift', 'weekoff' => 'Weekly off (Sunday)', 'holiday' => 'Public holiday'];

function sp_migrate() {
    static $done = false; if ($done) return; $done = true;
    if (!function_exists('ensure_column')) return;
    foreach (['quotations', 'calls', 'jobs'] as $t)
        foreach (array_keys(SP_KINDS) as $k) ensure_column($t, 'sp_' . $k, 'DECIMAL(6,2) NULL');
    foreach (['calls', 'jobs'] as $t)
        foreach (array_keys(SP_KINDS) as $k) ensure_column($t, 'cr_sp_' . $k, 'DECIMAL(6,2) NULL');
    ensure_column('jobs', 'shift', "VARCHAR(8) DEFAULT ''");
}

// ---- the figures -----------------------------------------------------------------------------
//  A multiplier as typed: '' / null → not set; otherwise a number above 0 and at most 10.
function sp_clean($v) {
    if ($v === null) return null;
    $s = trim(str_replace(['×', 'x', 'X', ','], ['', '', '', '.'], (string)$v));
    if ($s === '' || !is_numeric($s)) return null;
    $f = round((float)$s, 2);
    return ($f > 0 && $f <= 10) ? $f : null;
}
function sp_fmt($m) { return rtrim(rtrim(number_format((float)$m, 2, '.', ''), '0'), '.') . '×'; }
function sp_defaults() {
    $o = [];
    foreach (array_keys(SP_KINDS) as $k) $o[$k] = sp_clean(function_exists('setting_get') ? setting_get('sp_' . $k, '') : '') ?? 1.0;
    return $o;
}
function sp_quote_mults($quoteId) {
    $d = sp_defaults(); $q = (int)$quoteId ? ops_one("SELECT * FROM quotations WHERE id=?", [(int)$quoteId]) : null;
    $o = [];
    foreach ($d as $k => $v) $o[$k] = $q ? (sp_clean($q['sp_' . $k] ?? null) ?? $v) : $v;
    return $o;
}
//  The call's figures: what the call says, else its quotation, else Settings. $side 'credit':
//  the credit's own figure, else the client's (answer 1 — "same, and adjustable").
function sp_call_mults($call, $side = 'client') {
    $base = sp_quote_mults((int)($call['quotation_id'] ?? 0));
    $o = [];
    foreach ($base as $k => $v) {
        $cl = sp_clean($call['sp_' . $k] ?? null) ?? $v;
        $o[$k] = $side === 'credit' ? (sp_clean($call['cr_sp_' . $k] ?? null) ?? $cl) : $cl;
    }
    return $o;
}
//  The deputation's figures: copied on to it at allocation (never changed by Settings or the
//  quotation afterwards); an older deputation without them reads its call.
function sp_job_mults($job, $side = 'client', $call = null) {
    $pre = $side === 'credit' ? 'cr_sp_' : 'sp_';
    $o = []; $miss = false;
    foreach (array_keys(SP_KINDS) as $k) { $v = sp_clean($job[$pre . $k] ?? null); if ($v === null) $miss = true; $o[$k] = $v; }
    if (!$miss) return $o;
    $call = $call ?: (ops_one("SELECT * FROM calls WHERE id=?", [(int)($job['call_id'] ?? 0)]) ?: []);
    $c = sp_call_mults($call, $side);
    foreach ($o as $k => $v) if ($v === null) $o[$k] = $c[$k];
    return $o;
}
//  Copy the call's figures on to a deputation (allocation, and when the call's figures change).
function sp_stamp_job($jobId, $call = null) {
    sp_migrate();
    $job = ops_one("SELECT * FROM jobs WHERE id=?", [(int)$jobId]); if (!$job || !empty($job['closed_flag'])) return;
    $call = $call ?: (ops_one("SELECT * FROM calls WHERE id=?", [(int)$job['call_id']]) ?: []);
    $cl = sp_call_mults($call, 'client'); $cr = sp_call_mults($call, 'credit');
    $set = []; $vals = [];
    foreach (array_keys(SP_KINDS) as $k) { $set[] = "sp_$k=?"; $vals[] = $cl[$k]; $set[] = "cr_sp_$k=?"; $vals[] = $cr[$k]; }
    $vals[] = (int)$jobId;
    db()->prepare("UPDATE jobs SET " . implode(',', $set) . " WHERE id=?")->execute($vals);
}

// ---- the days ---------------------------------------------------------------------------------
function sp_shift($row) { $s = strtoupper(trim((string)($row['shift'] ?? ''))); return isset(SP_SHIFTS[$s]) ? $s : ''; }
function sp_is_night($shift) { return strtoupper((string)$shift) === 'NIGHT'; }
//  Which special kinds a working day is: night (the shift), weekly off (a Sunday), holiday
//  (the office's holiday list) — the same calendar every schedule already uses.
function sp_day_kinds($date, $shift, $office = null) {
    $k = [];
    if (sp_is_night($shift)) $k[] = 'night';
    $t = strtotime((string)$date);
    if ($t !== false && (int)date('N', $t) === 7) $k[] = 'weekoff';
    if (function_exists('office_holidays') && isset(office_holidays($office)[date('Y-m-d', $t)])) $k[] = 'holiday';
    return $k;
}
//  The multiplier of one day: the higher of the kinds that apply (answer 3 A), else 1.
function sp_day_mult($date, $shift, $office, array $mults) {
    $best = null; $why = '';
    foreach (sp_day_kinds($date, $shift, $office) as $k) if ($best === null || $mults[$k] > $best) { $best = $mults[$k]; $why = $k; }
    return [$best ?? 1.0, $why];
}
//  Days × their multipliers (× 0.5 each for a half man-day).
function sp_weighted_days(array $dates, $shift, $office, array $mults, $factor = 1.0) {
    $n = 0.0; foreach ($dates as $d) $n += sp_day_mult($d, $shift, $office, $mults)[0] * $factor;
    return round($n, 4);
}
//  What a deputation's days come to, grouped: [ ['label','days','mult','client','credit'], … ].
function sp_breakdown($job, $call = null) {
    $call = $call ?: (ops_one("SELECT * FROM calls WHERE id=?", [(int)($job['call_id'] ?? 0)]) ?: []);
    $dates = array_values(array_filter(explode(',', (string)($job['inspection_dates'] ?? ''))));
    $office = (int)(($job['executing_office_id'] ?? 0) ?: ($call['executing_office_id'] ?? 0)) ?: null;
    $shift = sp_shift($job); $mc = sp_job_mults($job, 'client', $call); $mr = sp_job_mults($job, 'credit', $call);
    $f = function_exists('job_day_factor') ? job_day_factor($job) : 1.0;
    $hr = function_exists('job_half_day_rate') ? job_half_day_rate($job) : 0.0;
    $rate = $hr > 0 ? $hr : (float)($call['billable_rate'] ?? 0) * $f;
    $cr = (float)($job['credit_rate'] ?? 0) * $f;
    $perDay = sp_price_per_day($call);
    $crPerDay = strtoupper((string)(($job['credit_type'] ?? '') ?: ($call['credit_type'] ?? ''))) !== 'MANMONTH';
    $g = [];
    foreach ($dates as $d) {
        [$m, $why] = sp_day_mult($d, $shift, $office, $mc); [$m2] = sp_day_mult($d, $shift, $office, $mr);
        $kinds = sp_day_kinds($d, $shift, $office);
        $label = $kinds ? implode(' + ', array_map(fn($k) => ['night' => 'Night', 'weekoff' => 'Sunday', 'holiday' => 'Holiday'][$k], $kinds)) : ($shift === 'DAY' ? 'Day' : 'Normal day');
        $key = $label . '|' . $m . '|' . $m2;
        if (!isset($g[$key])) $g[$key] = ['label' => $label, 'days' => 0, 'mult' => $m, 'cr_mult' => $m2, 'client' => 0.0, 'credit' => 0.0, 'higher' => count($kinds) > 1];
        $g[$key]['days']++;
        $g[$key]['client'] += $perDay ? round($rate * $m, 2) : 0;
        $g[$key]['credit'] += $crPerDay ? round($cr * $m2, 2) : 0;
    }
    return array_values($g);
}
//  Special-day multipliers apply to prices per man-day / half man-day only.
function sp_price_per_day($call) { return in_array(strtoupper((string)($call['billable_basis'] ?? '')), ['MANDAY', 'HALF_MANDAY', ''], true); }
//  Does this deputation have any special day at all? (the card shows the table only then)
function sp_has_special($job, $call = null) {
    foreach (sp_breakdown($job, $call) as $r) if ($r['mult'] != 1.0 || $r['cr_mult'] != 1.0) return true;
    return false;
}

// ---- the engineer's rest (answer 2 A) -------------------------------------------------------------
//  '' when the engineer may work $shift on $date beside what he already has, else why not.
//  $load = inspector_day_load() output, which carries each booking's shift.
function sp_rest_clash(array $load, $date, $shift) {
    $mine = sp_is_night($shift) ? 'N' : 'D';
    $day = substr((string)$date, 0, 10);
    $word = fn($s) => $s === 'N' ? 'night' : 'day';
    foreach (($load[$day]['shifts'] ?? []) as $code => $s) if ($s !== $mine)
        return 'on the ' . $word($s) . ' shift of ' . $code . ' that date — not also on the ' . $word($mine) . ' shift';
    if ($mine === 'D') {
        $prev = date('Y-m-d', strtotime($day . ' -1 day'));
        foreach (($load[$prev]['shifts'] ?? []) as $code => $s) if ($s === 'N')
            return 'on the night shift of ' . $code . ' the night before (' . (function_exists('fdate') ? fdate($prev) : $prev) . ') — he needs rest, not a day shift the morning after';
    } else {
        $next = date('Y-m-d', strtotime($day . ' +1 day'));
        foreach (($load[$next]['shifts'] ?? []) as $code => $s) if ($s === 'D')
            return 'on the day shift of ' . $code . ' the next morning (' . (function_exists('fdate') ? fdate($next) : $next) . ') — he needs rest after a night shift';
    }
    return '';
}

// ---- reading the screens ---------------------------------------------------------------------------
//  The three (or six) boxes posted from a quotation / call form → the row's columns.
function sp_from_post(array $b, $withCredit = false) {
    $o = [];
    foreach (array_keys(SP_KINDS) as $k) {
        $o['sp_' . $k] = sp_clean($b['sp_' . $k] ?? null);
        if ($withCredit) $o['cr_sp_' . $k] = sp_clean($b['cr_sp_' . $k] ?? null);
    }
    return $o;
}
//  The one-line summary: "night 1.5× · Sunday 1.5× · holiday 2.0×".
function sp_summary(array $m) { return 'night ' . sp_fmt($m['night']) . ' · Sunday ' . sp_fmt($m['weekoff']) . ' · holiday ' . sp_fmt($m['holiday']); }

// ---- saving ---------------------------------------------------------------------------------------
//  The call's special-day figures, from its form (only posted when the line was on the form). The
//  credit figures follow the agreed credit's lock (CR-03). A change goes to History and to the
//  call's open deputations, which then count their days again.
function sp_call_save($callId, array $b, $oldCall = null) {
    sp_migrate();
    if (!isset($b['sp_present'])) return;
    $call = ops_one("SELECT * FROM calls WHERE id=?", [(int)$callId]); if (!$call) return;
    $new = sp_from_post($b, true);
    $locked = function_exists('credit_is_agreed') && credit_is_agreed($call);
    if ($locked) foreach (array_keys(SP_KINDS) as $k) $new['cr_sp_' . $k] = sp_clean($oldCall['cr_sp_' . $k] ?? ($call['cr_sp_' . $k] ?? null));
    //  A credit box left equal to the client's figure follows the client (blank).
    if (!$locked) {
        $effC = sp_call_mults(array_merge($call, $new), 'client');
        foreach (array_keys(SP_KINDS) as $k) if ($new['cr_sp_' . $k] !== null && $new['cr_sp_' . $k] == $effC[$k]) $new['cr_sp_' . $k] = null;
    }
    $beforeC = sp_call_mults($oldCall ?: $call, 'client'); $beforeR = sp_call_mults($oldCall ?: $call, 'credit');
    $set = implode(',', array_map(fn($c) => "$c=?", array_keys($new)));
    db()->prepare("UPDATE calls SET $set WHERE id=?")->execute(array_merge(array_values($new), [(int)$callId]));
    $after = ops_one("SELECT * FROM calls WHERE id=?", [(int)$callId]);
    $afterC = sp_call_mults($after, 'client'); $afterR = sp_call_mults($after, 'credit');
    if ($beforeC == $afterC && $beforeR == $afterR) return;
    if (function_exists('idems_log')) { try { idems_log('call', (int)$callId, 'SPECIAL_DAY_RATES', ['field' => 'special days',
        'old' => 'client ' . sp_summary($beforeC) . ' / credit ' . sp_summary($beforeR), 'new' => 'client ' . sp_summary($afterC) . ' / credit ' . sp_summary($afterR)]); } catch (Throwable $e) {} }
    foreach (ops_all("SELECT id FROM jobs WHERE call_id=? AND COALESCE(closed_flag,0)=0", [(int)$callId]) ?: [] as $j) {
        sp_stamp_job((int)$j['id'], $after);
        if (function_exists('dc_refresh')) dc_refresh((int)$j['id']);
    }
}
//  The quotation's three figures (blank = Settings).
function sp_quote_save($quoteId, array $b) {
    sp_migrate();
    if (!isset($b['sp_present'])) return;
    $old = sp_quote_mults($quoteId);
    $new = sp_from_post($b, false);
    $set = implode(',', array_map(fn($c) => "$c=?", array_keys($new)));
    db()->prepare("UPDATE quotations SET $set WHERE id=?")->execute(array_merge(array_values($new), [(int)$quoteId]));
    $now = sp_quote_mults($quoteId);
    if ($old != $now && function_exists('idems_log')) { try { idems_log('quote', (int)$quoteId, 'SPECIAL_DAY_RATES', ['field' => 'special days', 'old' => sp_summary($old), 'new' => sp_summary($now)]); } catch (Throwable $e) {} }
}

// ---- the folded line (quotation and call forms) ----------------------------------------------------
//  One line, folded: "Special days: night 1.5× · Sunday 1.5× · holiday 2.0× (from the quotation) — Change".
//  $credit: show the credit column (a call between two offices). $ref: the figures each box is
//  compared with (the quotation's) — a box that differs turns yellow with both figures.
function sp_render_line(array $row, array $ref, $refWord, $credit = false, $creditLocked = false) {
    $cl = []; $cr = [];
    foreach (array_keys(SP_KINDS) as $k) { $cl[$k] = sp_clean($row['sp_' . $k] ?? null); $cr[$k] = sp_clean($row['cr_sp_' . $k] ?? null); }
    $eff = []; $effR = [];
    foreach ($ref as $k => $v) { $eff[$k] = $cl[$k] ?? $v; $effR[$k] = $cr[$k] ?? $eff[$k]; }
    $diff = false; foreach ($ref as $k => $v) if ($eff[$k] != $v || ($credit && $effR[$k] != $eff[$k])) $diff = true;
    $h = '<details class="sp-line" data-sp' . ($diff ? ' open' : '') . '><input type="hidden" name="sp_present" value="1">'
       . '<summary><b>Special days</b> <span data-sp-sum>' . e(sp_summary($eff)) . ($credit && $effR != $eff ? ' · credit ' . e(sp_summary($effR)) : '') . '</span>'
       . ' <span class="muted">(' . e($refWord) . ')</span> <span class="sp-ch">Change</span></summary>'
       . '<div class="sp-grid' . ($credit ? '' : ' no-cr') . '"><span class="h"></span><span class="h">' . e($credit ? 'Client pays' : '× the rate') . '</span>' . ($credit ? '<span class="h">Credit</span>' : '');
    $names = ['night' => '🌙 Night shift', 'weekoff' => 'Weekly off (Sunday)', 'holiday' => 'Public holiday'];
    foreach ($ref as $k => $v) {
        $h .= '<span>' . e($names[$k]) . '</span>'
            . '<input class="form-control" inputmode="decimal" name="sp_' . $k . '" data-ref="' . e((string)$v) . '" value="' . e(rtrim(rtrim(number_format($eff[$k], 2, '.', ''), '0'), '.')) . '" aria-label="' . e($names[$k]) . ' — client">';
        if ($credit) $h .= '<input class="form-control" inputmode="decimal" name="cr_sp_' . $k . '" data-follow="sp_' . $k . '" value="' . e(rtrim(rtrim(number_format($effR[$k], 2, '.', ''), '0'), '.')) . '"' . ($creditLocked ? ' readonly title="Locked with the agreed credit"' : '') . ' aria-label="' . e($names[$k]) . ' — credit">';
        $h .= '<span class="sp-warn" data-warn="sp_' . $k . '" hidden></span>';
    }
    $h .= '</div><small class="muted">1 = the normal rate. A night that is also a Sunday or holiday takes the higher figure.' . ($creditLocked ? ' The credit figures are locked with the agreed credit.' : '') . '</small></details>';
    static $js = false;
    if (!$js) { $js = true; $h .= '<script>(function(){function upd(box){var refs={},s=[];box.querySelectorAll("input[data-ref]").forEach(function(i){var r=parseFloat(i.dataset.ref),v=parseFloat(i.value),w=box.querySelector("[data-warn=\""+i.name+"\"]");var bad=!(v>0&&v<=10);var d=!bad&&Math.abs(v-r)>0.0001;i.classList.toggle("sp-diff",d||bad);if(w){w.hidden=!(d||bad);w.textContent=bad?"Type a number above 0 (1 = the normal rate).":"⚠ The quotation says "+r+"× — you chose "+v+"×.";}});var g=function(n){var i=box.querySelector("input[name="+n+"]");return i?i.value+"×":"";},sm=box.querySelector("[data-sp-sum]");if(sm)sm.textContent="night "+g("sp_night")+" · Sunday "+g("sp_weekoff")+" · holiday "+g("sp_holiday");}'
        . 'document.querySelectorAll("details[data-sp]").forEach(function(box){upd(box);box.addEventListener("input",function(e){var t=e.target;if(t.dataset&&t.dataset.ref!==undefined){var f=box.querySelector("[data-follow=\""+t.name+"\"]");if(f&&!f.readOnly&&f.dataset.touched!=="1")f.value=t.value;}if(t.dataset&&t.dataset.follow)t.dataset.touched="1";upd(box);});});})();</script>'; }
    return $h;
}
