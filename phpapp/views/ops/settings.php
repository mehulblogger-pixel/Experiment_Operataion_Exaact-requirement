<h1>System settings</h1>
<p class="sub">Company-wide options — financial year, branding and dashboards.
  <a href="/preflight">Server check &amp; version <?= e(APP_VERSION) ?> →</a></p>

<?php // Module 14 — every configuration change is now recorded on the sealed audit
      // chain (who, when, old → new). Secrets record the event, never the value. ?>
<?php if (is_master() || can('idems.audit.view')): ?>
<p class="muted" style="font-size:12px;margin:-4px 0 10px">🛡️ Changes here are recorded on the audit trail —
  <a href="/audit-log?action=SETTING_CHANGED">see who changed what →</a>
  &nbsp;·&nbsp; 📨 <a href="/notifications">Notification log</a> (what email went out)
  &nbsp;·&nbsp; 🔌 <a href="/integrations">Integration health</a> (are the syncs working)
  &nbsp;·&nbsp; 🩺 <a href="/system-status">System status</a> (is the platform healthy)</p>
<?php endif; ?>

<?php // Which parts of the product this installation runs. Its own form, because
      // switching a module off changes what everybody can see and should not be
      // saved by accident alongside a logo upload. ?>
<?php if (is_master()): ?>
<?php // Inside a customer workspace, features are managed in the one place — the
      //  Company setup → Features screen (with the paid-plan lock). So here we show
      //  a link, not a second editor. The raw editor stays on the owner/control
      //  install, where env-pinning and platform tweaks may still be needed.
      if (function_exists('current_tenant') && current_tenant() !== ''): ?>
<div class="panel settings-card">
  <h3 class="tab-sub" style="margin-top:0;">Features</h3>
  <p class="sub" style="margin-top:0">Turn the parts of the software your company uses on or off — all in one place, within your plan.</p>
  <a class="btn" href="/workspace/setup/modules">Manage features →</a>
</div>
<?php else: $mods = licence_summary(); $pinned = (bool)getenv('MODULES_OFF'); ?>
<form method="post" action="/settings" class="panel settings-form">
  <input type="hidden" name="modules_form" value="1">
  <h3 class="tab-sub" style="margin-top:0;">Modules</h3>
  <p class="sub" style="margin-top:0">What this installation has. Switching one off hides it from
    <strong>everybody, including you</strong> — the menu group disappears and its screens refuse.
    Nothing is deleted; switching it back on restores it exactly as it was.</p>
  <?php if ($pinned): ?>
    <div class="msg msg-warning">Modules are pinned by this server's configuration
      (<code>MODULES_OFF</code>) and cannot be changed from this screen.</div>
  <?php endif; ?>
  <div class="checkgrid" style="grid-template-columns:1fr">
    <?php foreach ($mods as $key => $m): ?>
      <label class="chk" style="align-items:flex-start;padding:7px 2px">
        <input type="checkbox" name="mod_on[<?= e($key) ?>]" value="1"
               <?= $m['on'] ? 'checked' : '' ?> <?= ($m['core'] || $pinned) ? 'disabled' : '' ?>>
        <span><strong><?= e($m['label']) ?></strong>
          <?php if ($m['core']): ?><span class="pill p-mut">always on</span><?php endif; ?>
          <br><span class="muted" style="font-size:12px"><?= e($m['desc']) ?></span></span>
      </label>
    <?php endforeach; ?>
  </div>
  <p class="muted" style="font-size:12px;margin:8px 2px">Operations and Administration cannot be switched off —
    a system without <?= e(Tlp('call')) ?>, <?= e(Tlp('job')) ?>, masters and users is not a smaller product.</p>
  <?php if (!$pinned): ?><button class="btn" type="submit">Save modules</button><?php endif; ?>
</form>
<?php endif; // tenant-link vs control-editor ?>
<?php endif; // is_master ?>

<form method="post" action="/settings" enctype="multipart/form-data" class="panel settings-form">
<div data-tabs data-tabs-key="prefs" data-tabs-order="Branding &amp; theme,Financial &amp; norms,Display &amp; terms,Numbering &amp; reports,Security">
<section class="fs-pane" data-tab="Branding &amp; theme">
  <h3 class="tab-sub" style="margin-top:0;">Branding</h3>
  <div class="form-grid">
    <?php //  TWO NAMES, AND THEY ARE NOT THE SAME THING (R-16). This one is what
          //  the software calls itself in the header; the company's own name, the
          //  one that goes on documents, lives on Your company. A tester read the
          //  two as a duplicate because neither field said which was which.
          $ckName = trim((string) setting_get('company_name', '')); ?>
    <div class="ff"><label>Application name <span class="muted">— shown in the header</span></label>
      <input class="form-control" name="app_name" value="<?= e(setting_get('app_name','')) ?>" placeholder="e.g. Exaact Inspection Ops">
      <small class="muted">What the software calls itself on screen. <strong>Leave it blank</strong> and the header uses your
        company name<?= $ckName !== '' ? ' — currently <strong>' . e($ckName) . '</strong>' : '' ?>.
        This is not the name on your invoices and letters: that is
        <a href="/company-profile">Your company</a>.</small></div>
    <?php $ownLogo = setting_get('logo_data','') !== ''; $coLogo = !$ownLogo && logo_src() !== ''; ?>
    <div class="ff"><label><?= $coLogo ? 'A different logo for the header <span class="muted">— optional</span>' : 'Logo (PNG/JPG/SVG, ≤600 KB)' ?></label><input class="form-control" type="file" name="logo" accept="image/*">
      <?php if ($coLogo): ?><small class="muted">Only if the header should show something other than your company logo.</small><?php endif; ?></div>
    <div class="ff">
      <?php if ($ownLogo): ?>
        <label>Current logo</label><div style="background:var(--brand);padding:8px;border-radius:8px;display:inline-block"><?= logo_html() ?></div>
        <label class="chk" style="margin-top:6px"><input type="checkbox" name="clear_logo" value="1"> Remove logo<?= setting_get('quote_lh_logo','') !== '' ? ' (the header then uses your company logo)' : '' ?></label>
      <?php elseif ($coLogo): ?>
        <label>Current logo</label><div style="background:var(--brand);padding:8px;border-radius:8px;display:inline-block"><?= logo_html() ?></div>
        <small class="muted" style="display:block;margin-top:6px">Your company logo, from <a href="/company-profile">Your company</a> — the one on your quotations and reports. Nothing to do here.</small>
      <?php else: ?><label class="muted">No logo yet. Add it on <a href="/company-profile">Your company</a> to use it on documents and here, or upload one just for the header.</label><?php endif; ?>
    </div>
  </div>

  <h3 class="tab-sub">Theme builder</h3>
  <p class="sub" style="margin-bottom:10px">Pick a ready-made theme, or set your own colours. Changes apply everywhere after you save.</p>
  <?php
    $cp = setting_get('c_primary','') ?: setting_get('brand_color','#1e40af');
    $ca = setting_get('c_accent','#0ea5e9'); $cbg = setting_get('c_bg','#f4f6f9');
    $cs = setting_get('c_surface','#ffffff'); $ct = setting_get('c_text','#1f2937');
    $curFs = (int)(setting_get('font_size','') ?: 14); $curPreset = setting_get('theme_preset','');
  ?>
  <div class="form-grid">
    <div class="ff ff-wide"><label>Built-in themes</label>
      <div class="theme-swatches" id="theme_presets">
        <?php foreach (THEME_PRESETS as $key=>$t): ?>
          <button type="button" class="theme-sw <?= $curPreset===$key?'sel':'' ?>" data-key="<?= e($key) ?>"
            data-primary="<?= e($t['primary']) ?>" data-accent="<?= e($t['accent']) ?>" data-bg="<?= e($t['bg']) ?>" data-surface="<?= e($t['surface']) ?>" data-text="<?= e($t['text']) ?>"
            title="<?= e($t['label']) ?>" style="background:<?= e($t['bg']) ?>">
            <span style="background:<?= e($t['primary']) ?>"></span><span style="background:<?= e($t['accent']) ?>"></span>
            <span style="background:<?= e($t['surface']) ?>;border:1px solid var(--line)"></span>
            <em><?= e($t['label']) ?></em>
          </button>
        <?php endforeach; ?>
      </div>
      <input type="hidden" name="theme_preset" id="theme_preset" value="<?= e($curPreset) ?>">
    </div>
    <div class="ff"><label>① Primary (top bar, buttons)</label><input class="form-control tc" type="color" id="c_primary" name="c_primary" value="<?= e($cp) ?>" style="height:42px;padding:4px"></div>
    <div class="ff"><label>② Accent (charts, highlights)</label><input class="form-control tc" type="color" id="c_accent" name="c_accent" value="<?= e($ca) ?>" style="height:42px;padding:4px"></div>
    <div class="ff"><label>③ Page background</label><input class="form-control tc" type="color" id="c_bg" name="c_bg" value="<?= e($cbg) ?>" style="height:42px;padding:4px"></div>
    <div class="ff"><label>④ Panels / cards</label><input class="form-control tc" type="color" id="c_surface" name="c_surface" value="<?= e($cs) ?>" style="height:42px;padding:4px"></div>
    <div class="ff"><label>Font colour</label><input class="form-control tc" type="color" id="c_text" name="c_text" value="<?= e($ct) ?>" style="height:42px;padding:4px"></div>
    <div class="ff"><label>Base font size</label>
      <select class="form-control" name="font_size" id="font_size">
        <?php foreach ([12=>'Small (12px)',13=>'13px',14=>'Default (14px)',15=>'15px',16=>'Comfortable (16px)',18=>'Large (18px)'] as $k=>$v): ?>
          <option value="<?= $k ?>" <?= $curFs===$k?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?>
      </select></div>
    <div class="ff ff-wide"><label>Live preview</label>
      <div id="theme_prev" style="border:1px solid var(--line);border-radius:10px;overflow:hidden">
        <div id="pv_bar" style="padding:8px 12px;color:#fff;font-weight:700">Top bar</div>
        <div id="pv_body" style="padding:12px">
          <div id="pv_card" style="border:1px solid #ddd;border-radius:8px;padding:10px;margin-bottom:8px">Panel / card text
            <div style="margin-top:6px"><span id="pv_btn" style="color:#fff;padding:4px 10px;border-radius:6px;font-size:13px">Button</span>
            <span id="pv_ac" style="color:#fff;padding:4px 10px;border-radius:6px;font-size:13px">Accent</span></div></div>
        </div>
      </div>
    </div>
  </div>

</section>
<section class="fs-pane" data-tab="Financial &amp; norms">
  <h3 class="tab-sub" style="margin-top:0">Financial &amp; operations</h3>
  <div class="form-grid">
    <div class="ff"><label>Financial year starts in</label>
      <select class="form-control" name="fy_start_month">
        <?php $months=['1'=>'January','2'=>'February','3'=>'March','4'=>'April','5'=>'May','6'=>'June','7'=>'July','8'=>'August','9'=>'September','10'=>'October','11'=>'November','12'=>'December'];
        //  PHP turns the numeric string keys above into integers, so comparing them
        //  against a (string) cast never matched and NO option was ever marked selected.
        //  The browser then showed the first one — January — whatever the setting said,
        //  and saving the tab wrote that back. Compare as integers, both sides.
        $cur=(int)fy_start_month(); foreach ($months as $k=>$v): ?><option value="<?= $k ?>" <?= (int)$k===$cur?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?>
      </select><small class="muted">India = April. This year (from today) = <strong><?= e(current_fy()) ?></strong>.</small></div>
    <div class="ff"><label>Current financial year <span class="muted">— what every register opens on</span></label>
      <select class="form-control" name="fy_current">
        <?php $fyPin = strtoupper(trim((string)setting_get('fy_current', ''))); ?>
        <option value="AUTO" <?= ($fyPin === '' || $fyPin === 'AUTO') ? 'selected' : '' ?>>Automatic — follow today (<?= e(current_fy()) ?>)</option>
        <?php foreach (fy_options() as $o): ?><option value="<?= e($o) ?>" <?= $fyPin === strtoupper($o) ? 'selected' : '' ?>>FY <?= e($o) ?></option><?php endforeach; ?>
      </select><small class="muted">Calls, quotes, jobs and invoices open on this year. A per-screen year filter still overrides it. Opening on <strong>FY <?= e(active_fy()) ?></strong><?= fy_is_pinned() ? ' (pinned)' : '' ?>.</small></div>
    <?php // TAT, revenue target, report escalation, man-month & contract-expiry are
          //  Operations / Money settings — hidden for a plan without those modules.
          if (!function_exists('licence_enabled') || licence_enabled('operations') || licence_enabled('money')): ?>
    <div class="ff"><label>On-time TAT threshold (days)</label>
      <input class="form-control" type="number" min="0" name="tat_threshold_days" value="<?= e(setting_get('tat_threshold_days', 3)) ?>"></div>
    <div class="ff"><label>Annual revenue target (<?= e(cur_sym()) ?>) <span class="muted">— shows on the leadership dashboard</span></label>
      <input class="form-control" type="number" min="0" step="1000" name="fy_revenue_target" value="<?= e(setting_get('fy_revenue_target', '')) ?>" placeholder="e.g. 50000000"></div>
    <div class="ff"><label>Report-overdue escalation (days) <span class="muted">— then e-mail the reporting manager</span></label>
      <input class="form-control" type="number" min="1" name="report_escalate_days" value="<?= e(setting_get('report_escalate_days', 3)) ?>"></div>
    <?php // A man-month is a commercial term, not a fact about the calendar,
          // and clients mean different things by it. This is the company
          // default; a client's record can override it, and a single deputation
          // can override that. Most specific wins, and the allocate screen says
          // which of the three it took. ?>
    <div class="ff"><label>What a man-month means <span class="muted">— company default</span></label>
      <select class="form-control" name="manmonth_basis">
        <?php $curMm = setting_get('manmonth_basis', 'CALENDAR');
              foreach (MANMONTH_BASES as $k => $v): ?>
          <option value="<?= e($k) ?>" <?= $curMm === $k ? 'selected' : '' ?>><?= e($v) ?></option>
        <?php endforeach; ?>
      </select>
      <small class="muted">Overridden on a <?= e(Tl('client') ) ?>'s record, and on a single <?= e(Tl('job')) ?>, when that client's contract says something different.</small></div>
    <div class="ff"><label>Minimum working days in a man-month</label>
      <input class="form-control" type="number" min="1" max="31" name="manmonth_min_days" value="<?= e(setting_get('manmonth_min_days', 26)) ?>">
      <small class="muted">Only used on the minimum-days basis. A month falling short of this is claimable pro-rata; a month exceeding it is still exactly one man-month.</small></div>
    <?php // OA-05 (owner, 12 Dec 2026): the man-month credit to the executing office follows attendance. ?>
    <div class="ff"><label>Man-month credit to the executing office follows attendance</label>
      <?php $attOn = (string)setting_get('ioc_mm_attendance', '0') === '1'; ?>
      <select class="form-control" name="ioc_mm_attendance">
        <option value="0" <?= $attOn ? '' : 'selected' ?>>No — the credit follows the plan</option>
        <option value="1" <?= $attOn ? 'selected' : '' ?>>Yes — a finished month counts the days the engineer was on site</option>
      </select>
      <small class="muted">E.g. credit ₹80,000 per man-month, March: a 26-day <?= e(Tl('client')) ?> with 22 days attended → ₹67,692; a calendar-month <?= e(Tl('client')) ?> with 22 of 27 working days → ₹65,185. Never more than one man-month. The <?= e(Tl('client')) ?>'s bill does not change; a credit already booked is not rewritten.</small></div>
    <div class="ff"><label>…from the month</label>
      <input class="form-control" type="month" name="ioc_mm_attendance_from" value="<?= e((string)setting_get('ioc_mm_attendance_from', '')) ?>" placeholder="YYYY-MM">
      <small class="muted">Months before this stay on their plan. Left empty when switching on: this month.</small></div>
    <div class="ff"><label>Contract expiry warning (days) <span class="muted">— how far ahead to start warning</span></label>
      <input class="form-control" type="number" min="1" max="365" name="contract_warn_days" value="<?= e(setting_get('contract_warn_days', 30)) ?>">
      <small class="muted">Everyone on the order is e-mailed once when a contract comes inside this window. Past the end
        date, scheduling stops until the Super Admin grants an exception.</small></div>
    <?php endif; // operations/money financial fields ?>
  </div>

  <?php if (!function_exists('licence_enabled') || licence_enabled('operations')): // working norms are a field-operations concept ?>
  <h3 class="tab-sub">Working norms &amp; limits</h3>
  <p class="sub" style="margin-bottom:10px">The ceiling and defaults the whole app enforces. Per-designation and per-<?= e(Tl('office')) ?> norms are set separately under <a href="/work-norms">Working norms</a>.</p>
  <div class="form-grid">
    <div class="ff"><label>Maximum hours a person may log in one day</label>
      <input class="form-control" type="number" step="0.25" min="1" max="24" name="daily_hours_cap" value="<?= e(hours_cap()) ?>">
      <small class="muted">Vouchers and timesheets are rejected above this.</small></div>
    <div class="ff"><label>Default weekly working days</label>
      <select class="form-control" name="default_weekly_days">
        <?php /* pairs, not an array key — PHP would truncate the 5.5 key to 5 */
              $dw = default_weekly_days(); foreach ([['6','6 days'], ['5.5','5.5 days'], ['5','5 days']] as [$k, $lbl]): ?>
          <option value="<?= e($k) ?>" <?= ((float)$dw === (float)$k) ? 'selected' : '' ?>><?= e($lbl) ?></option><?php endforeach; ?>
      </select><small class="muted">Used when a person has no norm of their own. 5.5 means five full days plus one half day.</small></div>
    <div class="ff"><label>Hours on a half day</label>
      <input class="form-control" type="number" step="0.25" min="0.5" max="12" name="half_day_hours" value="<?= e(company_half_day_hours()) ?>">
      <small class="muted">A half day is its own length, not half of a full one — four hours by default, against a full day of
        <?= e(hours_cap()) ?> h. Anybody whose half day differs has their own figure on their person record.</small></div>
    <?php // The deadline for closing a job, and whether it bites at all. Two days
          // is what was asked for; a business that works differently changes it
          // here rather than asking for a code change. ?>
    <div class="ff"><label>Days to close a <?= e(Tl('job')) ?> after the inspection ends</label>
      <input class="form-control" type="number" step="1" min="0" max="365" name="job_close_grace_days" value="<?= e((string)job_close_grace_days()) ?>">
      <small class="muted">Miss it and the <?= e(Tl('job')) ?> locks itself: dates, man-days, expenses and credit
        are fixed as they stand, and the <?= e(Tl('engineer')) ?>, coordinator, branch manager and administrators are told.
        Reports and photographs can still be uploaded. A manager can reopen it with a reason.</small></div>
    <div class="ff ff-check"><label><input type="checkbox" name="job_lock_enabled" value="1" <?= job_lock_enabled() ? 'checked' : '' ?>>
      Lock <?= e(Tlp('job')) ?> that are not closed in time</label>
      <small class="muted">Untick to turn the deadline off entirely — nothing locks, and no alerts are sent.</small></div>
    <?php // Owner, 22 Nov 2026 (Q-OP-03): "Call rates shall be max 2.5 lacs" — the owner's
          // value is the starting figure; an administrator changes it here, never in code. ?>
    <div class="ff"><label>Highest unit rate on a <?= e(Tl('call')) ?> (<?= e(cur_sym()) ?>)</label>
      <input class="form-control" type="number" step="1" min="0" name="call_rate_max" value="<?= e((string)(function_exists('call_rate_max') ? call_rate_max() : '')) ?>">
      <small class="muted">A rate above this is refused when a <?= e(Tl('call')) ?> is saved. Starting value <?= e(cur_sym()) ?>2,50,000 — the owner's figure of 22 Nov 2026.
        0 means no limit. <?= e(Tlp('call')) ?> already saved are not changed.</small></div>
    <?php // Owner, 6 Dec 2026 — late cancellation (B): after this time on the day before, or once the
          // engineer has punched in, the coordinator chooses "bill one visit" or "no charge". Example values. ?>
    <div class="ff"><label>Late cancellation — cut-off time on the day before</label>
      <input class="form-control" type="time" name="late_cancel_cutoff" value="<?= e(function_exists('cc_cutoff') ? cc_cutoff() : '18:00') ?>">
      <small class="muted">A <?= e(Tl('call')) ?> cancelled after this time on the day before the inspection, or after the <?= e(Tl('engineer')) ?>
        has punched in, is a late cancellation: the coordinator chooses "Bill the client one visit as the contract allows" (Finance then adds the charge)
        or "No charge" with a reason. Starting value 18:00 — an example; set your own.</small></div>
    <div class="ff"><label>Late cancellation — choice already ticked</label>
      <select class="form-control" name="late_cancel_preselect"><?php $lp = function_exists('cc_preselect') ? cc_preselect() : ''; ?>
        <option value="" <?= $lp === '' ? 'selected' : '' ?>>Nothing — the coordinator must choose</option>
        <option value="BILL" <?= $lp === 'BILL' ? 'selected' : '' ?>>Bill the client one visit</option>
        <option value="NONE" <?= $lp === 'NONE' ? 'selected' : '' ?>>No charge</option></select></div>
    <?php // Owner, 6 Dec 2026 (answer 1 B) — who else gets the "Seen" card when a call is held, resumed or cancelled. ?>
    <div class="ff"><label class="chk"><input type="checkbox" name="cc_tell_managers" value="1" <?= function_exists('cc_tell_managers') && cc_tell_managers() ? 'checked' : '' ?>>
      Also tell the Operation Manager and Branch Manager when an <?= e(Tl('call')) ?> is put on hold, resumed or cancelled</label>
      <small class="muted">The engineer and the executing office's coordinators are always told and press "Seen". Starting value: off.</small></div>
    <?php // Owner, 29 Nov 2026 — one, two or three inspection calls a day for one engineer, the
          // hours of all of them together never above the day's limit. The owner's figures
          // (8 h, 3 calls) are the starting values; an administrator changes them here. ?>
    <div class="ff"><label>Inspection hours one <?= e(Tl('engineer')) ?> may be booked in a day</label>
      <input class="form-control" type="number" step="0.5" min="1" max="24" name="day_book_hours_max" value="<?= e((string)(function_exists('day_book_hours_max') ? day_book_hours_max() : 8)) ?>">
      <small class="muted">The hours of every <?= e(Tl('job')) ?> on one day added together may not go above this. A <?= e(Tl('job')) ?> with no hours typed takes the whole day. Starting value 8 — the owner's figure of 29 Nov 2026.</small></div>
    <div class="ff"><label>Most <?= e(Tlp('call')) ?> for one <?= e(Tl('engineer')) ?> in a day</label>
      <input class="form-control" type="number" step="1" min="1" max="10" name="day_book_calls_max" value="<?= e((string)(function_exists('day_book_calls_max') ? day_book_calls_max() : 3)) ?>">
      <small class="muted">Starting value 3 — the owner's figure of 29 Nov 2026. A day up to "Hours on a half day" (above) is suggested as a half man-day.</small></div>
    <div class="ff"><label>Employee code prefix <span class="muted">(own staff)</span></label>
      <input class="form-control" name="emp_code_prefix" value="<?= e(setting_get('emp_code_prefix','')) ?>" placeholder="EMP">
      <small class="muted">Sub-contractors stay <code>SC-</code>, freelancers <code>FL-</code>.</small></div>
    <?php // Owner, 5 Dec 2026 (E1): no invoice for a deputation's work until every report on it is issued.
          // Advances are not affected: a quotation milestone ("10% advance") or a receipt on account. ?>
    <?php if (function_exists('invoice_gate_strict')): ?>
    <div class="ff ff-wide"><label>Invoicing a <?= e(Tl('job')) ?></label>
      <input type="hidden" name="invoice_gate_form" value="1">
      <label class="chk" style="font-weight:500"><input type="checkbox" name="invoice_gate_strict" value="1" <?= invoice_gate_strict() ? 'checked' : '' ?>>
        Raise an invoice for a <?= e(Tl('job')) ?> only when it is closed and <b>every <?= e(Tl('report')) ?> on it is issued</b></label>
      <small class="muted">On every route — the <?= e(Tl('job')) ?>'s own "Raise invoice" and Money → + New invoice. A posting billed month by month may still be billed while it runs, but not while a <?= e(Tl('report')) ?> on it is unissued. Advance payments are not affected: bill them as a <?= e(Tl('quote')) ?> milestone ("10% advance"), or record the money as a receipt on account and link it to the invoice later.</small></div>
    <?php endif; ?>
  </div>
  <?php endif; // working norms — operations only ?>

</section>
<section class="fs-pane" data-tab="Display &amp; terms">
  <h3 class="tab-sub" style="margin-top:0">Display</h3>
  <div class="form-grid">
    <div class="ff"><label>Currency symbol</label>
      <input class="form-control" name="currency_symbol" value="<?= e(setting_get('currency_symbol','')) ?>" placeholder="<?= e(cur_sym()) ?>" maxlength="4"></div>
    <div class="ff"><label>Date format</label>
      <select class="form-control" name="date_format">
        <?php $cdf = date_fmt(); foreach (DATE_FORMATS as $k=>$sample): ?>
          <option value="<?= e($k) ?>" <?= $cdf===$k?'selected':'' ?>><?= e($sample) ?></option><?php endforeach; ?>
      </select></div>
    <div class="ff"><label>Wording used across the app</label>
      <a class="btn small secondary" href="/terminology" style="margin-top:2px">Open terminology</a>
      <small class="muted">Rename <?= e(Tlp('client')) ?>, <?= e(Tlp('call')) ?>, <?= e(Tlp('job')) ?> and every other business word.</small></div>
    <?php // Owner, 3 Dec 2026 (answer 4 A, "30 days is ok"): how far ahead Availability reads each
          // person's calendar — the cards' "Free for the next N days" and "Who is free on a date".
    if (function_exists('rc_lookahead_days')): ?>
    <div class="ff"><label for="av-ahead">Availability looks ahead</label>
      <span style="display:flex;gap:6px;align-items:center"><input id="av-ahead" class="form-control" type="number" name="availability_lookahead_days" min="1" max="365" required value="<?= (int) rc_lookahead_days() ?>" style="max-width:90px"> <span class="muted">days</span></span>
      <small class="muted">How far ahead each <?= e(Tl('engineer')) ?>'s calendar is read: "Free for the next <?= (int) rc_lookahead_days() ?> days" on Availability, and "Who is free on a date". 1 to 365.</small></div>
    <?php endif; ?>
    <?php // Owner, 4 Dec 2026 — special-day rates: the starting values every new quotation takes
          // (1 = the normal rate). Each quotation and each call can change them. ?>
    <?php if (function_exists('sp_defaults')): $spD = sp_defaults(); ?>
    <div class="ff ff-wide"><label>Special-day rates — starting values <span class="muted">(× the man-day rate; 1 = the normal rate)</span></label>
      <span style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
        <?php foreach (['night' => '🌙 Night shift', 'weekoff' => 'Weekly off (Sunday)', 'holiday' => 'Public holiday'] as $k => $v): ?>
          <label style="display:flex;gap:6px;align-items:center;font-weight:500"><?= e($v) ?> <input class="form-control" type="number" step="0.05" min="0.05" max="10" name="sp_<?= e($k) ?>" value="<?= e(rtrim(rtrim(number_format($spD[$k], 2, '.', ''), '0'), '.')) ?>" style="max-width:80px" required> ×</label>
        <?php endforeach; ?></span>
      <small class="muted">Every new <?= e(Tl('quote')) ?> starts with these; each <?= e(Tl('quote')) ?> and each <?= e(Tl('call')) ?> can change them. Changing them here never alters a <?= e(Tl('quote')) ?>, <?= e(Tl('call')) ?> or <?= e(Tl('job')) ?> already made.</small></div>
    <?php endif; ?>
  </div>

  <?php // Phone bottom bar (owner, 22 Nov 2026 — Operations answer 2: "make it configurable,
        // admin can set that"). Which screens each area's phone bar carries, in order, at most
        // AREA_BN_MAX. A person still sees only the ones they may open; Punch in / out is added
        // by itself for anyone who may punch today. Saved with the rest of this form.
  if (function_exists('area_bn_candidates')): ?>
  <h3 class="tab-sub" id="bottom-bar">Phone bottom bar</h3>
  <p class="sub" style="margin-bottom:10px">The buttons along the bottom of the screen on a phone. Pick up to <?= (int) AREA_BN_MAX ?>, in order; leave a position empty to skip it. Each person still sees only the screens they may open, and anyone who may punch in or out today also gets a <b>Punch</b> button.</p>
  <input type="hidden" name="bn_form" value="1">
  <div class="bn-sets" style="display:grid;gap:14px">
  <?php foreach (AREA_BN_SETS as $bnArea => $bnSets):
          if (function_exists('licence_enabled') && !licence_enabled($bnArea === 'operations' ? 'operations' : 'sales')) continue;
          foreach ($bnSets as $bnSet => $bnWho):
            $bnOpts = area_bn_candidates($bnArea, $bnSet);
            $bnCur = area_bn_routes($bnArea, $bnSet); ?>
    <fieldset class="bn-set" style="border:1px solid var(--line);border-radius:10px;padding:10px 12px;margin:0;min-width:0">
      <legend style="font-weight:700;padding:0 4px"><?= e($bnArea === 'operations' ? 'Operations' : 'Sales') ?> — <?= e($bnWho) ?></legend>
      <div class="form-grid">
      <?php for ($bi = 0; $bi < AREA_BN_MAX; $bi++): $bv = $bnCur[$bi] ?? ''; ?>
        <div class="ff"><label for="bn_<?= e($bnArea . '_' . $bnSet . '_' . $bi) ?>">Position <?= $bi + 1 ?></label>
          <select class="form-control" id="bn_<?= e($bnArea . '_' . $bnSet . '_' . $bi) ?>" name="bn[<?= e($bnArea) ?>][<?= e($bnSet) ?>][]">
            <option value="">— empty —</option>
            <?php foreach ($bnOpts as $br => $bl): ?><option value="<?= e($br) ?>"<?= $bv === $br ? ' selected' : '' ?>><?= e($bl) ?></option><?php endforeach; ?>
            <?php if ($bv !== '' && !isset($bnOpts[$bv])): ?><option value="<?= e($bv) ?>" selected><?= e($bv) ?> (not available to you)</option><?php endif; ?>
          </select></div>
      <?php endfor; ?>
      </div>
    </fieldset>
  <?php endforeach; endforeach; ?>
  </div>
  <?php endif; ?>

  <?php if (!function_exists('licence_enabled') || licence_enabled('sales')): // quotation T&C is a Sales concept ?>
  <h3 class="tab-sub">Default terms &amp; conditions</h3>
  <p class="sub" style="margin-bottom:10px">Carried onto every new <?= e(Tl('quote')) ?>, where it can still be edited for that one <?= e(Tl('quote')) ?>. Changing it here does not alter <?= e(Tlp('quote')) ?> already written.</p>
  <textarea class="form-control" name="quote_terms" rows="10" style="font-family:inherit"><?= e(setting_get('quote_terms','') !== '' ? setting_get('quote_terms') : crm_default_terms()) ?></textarea>
  <?php endif; // quote terms — sales only ?>

  <?php if (function_exists('numbering_types')): ?>
</section>
<section class="fs-pane" data-tab="Numbering &amp; reports">
  <h3 class="tab-sub" style="margin-top:0">Document numbering</h3>
  <p class="sub" style="margin-bottom:10px">Set how each reference is built — the prefix, the separator, how many digits,
    whether the financial year is in it, and the number to start from. The example updates as you change it. Numbers already
    issued are never renumbered; new ones follow the scheme from the next one on.</p>
  <input type="hidden" name="numbering_form" value="1">
  <?php // Show a document's numbering only where that document exists on this
        // workspace (numbering_types_visible filters by the enabled modules) — a
        // recruitment agency sees only Requirements and Candidates. ?>
  <div class="tbl-scroll" style="overflow-x:auto">
  <table class="grid" style="min-width:720px">
    <tr><th>Document</th><th>Prefix</th><th>Separator</th><th>Digits</th><th>Financial year</th><th>Start&nbsp;from</th><th>Example</th></tr>
    <?php foreach (numbering_types_visible() as $nk => $nt): $sc = numbering_scheme($nk); $fromOffice = !empty($sc['prefix_from']); ?>
    <tr data-num="<?= e($nk) ?>">
      <td><b><?= e($nt['label']) ?></b><?php if (!empty($sc['money'])): ?><br><span class="muted" style="font-size:11px">resets each financial year</span><?php endif; ?></td>
      <td><?php if ($fromOffice): ?>
            <span class="muted" style="font-size:12px">from office code</span>
            <input type="hidden" data-f="prefix" name="num_<?= e($nk) ?>_prefix" value="<?= e($sc['prefix']) ?>">
          <?php else: ?>
            <input class="form-control num-in" data-f="prefix" style="width:90px" name="num_<?= e($nk) ?>_prefix" value="<?= e($sc['prefix']) ?>" maxlength="20">
          <?php endif; ?></td>
      <td><input class="form-control num-in" data-f="sep" style="width:56px;text-align:center" name="num_<?= e($nk) ?>_sep" value="<?= e($sc['sep']) ?>" maxlength="3"></td>
      <td><input class="form-control num-in" data-f="pad" type="number" min="1" max="12" style="width:64px" name="num_<?= e($nk) ?>_pad" value="<?= (int)$sc['pad'] ?>"></td>
      <td style="white-space:nowrap">
        <label class="ff-check" style="display:inline-flex;gap:5px"><input type="checkbox" class="num-in" data-f="fy" name="num_<?= e($nk) ?>_fy" value="1" <?= $sc['fy'] ? 'checked' : '' ?>> in number</label>
        <select class="form-control num-in" data-f="fy_style" name="num_<?= e($nk) ?>_fy_style" style="width:110px;margin-top:4px">
          <?php foreach (numbering_fy_styles() as $sv => $sample): ?>
            <option value="<?= e($sv) ?>" <?= $sc['fy_style'] === $sv ? 'selected' : '' ?>><?= e($sample) ?></option>
          <?php endforeach; ?>
        </select>
      </td>
      <td><input class="form-control num-in" data-f="start" type="number" min="0" style="width:80px" name="num_<?= e($nk) ?>_start" value="<?= (int)$sc['start'] ?>" placeholder="auto"></td>
      <td><code class="num-eg" style="font-size:14px"><?= e(numbering_preview($nk)) ?></code></td>
    </tr>
    <?php endforeach; ?>
  </table>
  </div>
  <?php // Release 3 (owner, 29 Nov 2026): the inspection call number's layout and the
        //  month its two running numbers start again. ?>
  <?php if (function_exists('call_number_settings') && isset(numbering_types_visible()['CALL'])): $cns = call_number_settings(); ?>
  <div class="panel" style="margin-top:10px;padding:10px 14px">
    <b>Inspection call number</b>
    <div class="form-grid" style="margin-top:6px">
      <div class="ff"><label for="num_CALL_layout">Layout</label>
        <select class="form-control" id="num_CALL_layout" name="num_CALL_layout">
          <option value="BRANCH" <?= $cns['layout'] === 'BRANCH' ? 'selected' : '' ?>>Branch – client – date – branch no. – company no.</option>
          <option value="CLASSIC" <?= $cns['layout'] === 'CLASSIC' ? 'selected' : '' ?>>Classic (the row above, e.g. <?= e(numbering_preview('CALL')) ?>)</option>
        </select></div>
      <div class="ff"><label for="num_CALL_reset_month">Both running numbers start again on 1</label>
        <select class="form-control" id="num_CALL_reset_month" name="num_CALL_reset_month">
          <?php for ($mi = 1; $mi <= 12; $mi++): ?><option value="<?= $mi ?>" <?= $cns['reset_month'] === $mi ? 'selected' : '' ?>><?= e(date('F', mktime(0, 0, 0, $mi, 1))) ?></option><?php endfor; ?>
        </select></div>
    </div>
    <small class="muted">Example: <code style="font-size:13px"><?= e(call_number_example()) ?></code> — branch AHM, client TBPHA, entered today, the branch's 42nd and the company's 315th call since the restart. Numbers already given never change.</small>
  </div>
  <?php endif; ?>
  <?php $reportingOn = !function_exists('licence_enabled') || licence_enabled('reporting') || licence_enabled('operations'); ?>
  <?php if ($reportingOn): ?>
  <p class="muted" style="font-size:12.5px;margin-top:8px"><b><?= e(Tl('report')) ?> numbers (IRN)</b> use a richer token
    template (company, branch, year, client, type, serial) configured under
    <a href="/irn-rules">Reports → IRN numbering rules</a>. Contract numbers are entered by hand from the client's PO.</p>
  <?php endif; ?>
  <script>
  (function(){
    var fyNow = <?= json_encode(array_map(fn($s)=>numbering_fy_string($s), array_combine(array_keys(numbering_fy_styles()), array_keys(numbering_fy_styles())))) ?>;
    document.querySelectorAll('tr[data-num]').forEach(function(row){
      function redraw(){
        var g=function(f){return row.querySelector('[data-f="'+f+'"]');};
        var prefix=(g('prefix').value||'').trim(), sep=g('sep').value||'', pad=Math.max(1,Math.min(12,parseInt(g('pad').value)||5));
        var fy=g('fy').checked, style=g('fy_style').value, start=parseInt(g('start').value)||42;
        var stem=prefix + (fy ? sep + (fyNow[style]||'') : '') + sep;
        var num=String(Math.max(1,start)).padStart(pad,'0');
        row.querySelector('.num-eg').textContent = stem + num;
      }
      row.querySelectorAll('.num-in').forEach(function(el){ el.addEventListener('input',redraw); el.addEventListener('change',redraw); });
    });
  })();
  </script>
  <?php endif; ?>

  <?php $reportingOn = $reportingOn ?? (!function_exists('licence_enabled') || licence_enabled('reporting') || licence_enabled('operations'));
        if ($reportingOn): // the inspection-pack, compliance-reviewer and report-issue controls only apply where Reporting / Operations is on ?>
  <h3 class="tab-sub">Reporting controls</h3>
  <div class="form-grid">
    <div class="ff ff-wide"><label>Source documents a complete inspection pack must contain</label>
      <div class="chip-row">
        <?php $esd = expected_source_docs(); foreach (lk_options_or('source_doc_type', SOURCE_DOC_TYPES) as $k=>$lbl): ?>
          <label class="ff-check"><input type="checkbox" name="expected_source_docs[]" value="<?= e($k) ?>" <?= in_array($k,$esd,true)?'checked':'' ?>> <?= e($lbl) ?></label>
        <?php endforeach; ?>
      </div>
      <small class="muted">Missing ones are flagged on the report review screen.</small></div>
    <div class="ff ff-wide"><label>Actions a compliance reviewer should always see</label>
      <div class="chip-row">
        <?php $hr = audit_high_risk(); foreach (AUDIT_ACTIONS_ALL as $a): ?>
          <label class="ff-check"><input type="checkbox" name="audit_high_risk[]" value="<?= e($a) ?>" <?= in_array($a,$hr,true)?'checked':'' ?>> <?= e(audit_action_label($a)) ?></label>
        <?php endforeach; ?>
      </div>
      <small class="muted">These are highlighted in red on the audit trail and counted as "high-risk".</small></div>
    <div class="ff ff-check"><label><input type="checkbox" name="notify_client_on_issue" value="1" <?= setting_get('notify_client_on_issue','1') !== '0' ? 'checked' : '' ?>>
      E-mail the <?= e(Tl('client')) ?> when a <?= e(Tl('report')) ?> is issued</label>
      <small class="muted">A short note that it is ready, with a link to sign in to the portal and the public
        verification code — never the <?= e(Tl('report')) ?> itself or any finding. Sent to the portal users who
        can see reports, or the primary contact if none.</small></div>
  </div>
  <?php endif; // reporting controls ?>

  <?php // ADR-001 (decided) — how recruitment is allowed to start. Only offered
        // where the hiring module is licensed; the hidden marker tells the save
        // handler the checkbox was on this form, so an unchecked box means "off"
        // rather than "the form never carried it".
        if (!function_exists('licence_enabled') || licence_enabled('hiring') || licence_enabled('hr')): ?>
  <div class="card">
    <h2><?= e(function_exists('hreq_label') ? hreq_label('request', true) : 'Hiring requests') ?> &amp; approval</h2>
    <input type="hidden" name="recruit_policy_form" value="1">
    <div class="ff ff-check"><label><input type="checkbox" name="requisition_requires_request" value="1"
      <?= setting_get('requisition_requires_request','1') === '1' ? 'checked' : '' ?>>
      Recruitment may only start from an approved <?= e(mb_strtolower(function_exists('hreq_label') ? hreq_label('request') : 'hiring request')) ?></label>
      <small class="muted">
        <b>On</b> — every requirement begins as a <?= e(mb_strtolower(function_exists('hreq_label') ? hreq_label('request') : 'hiring request')) ?>,
        is approved, and only then becomes a <?= e(mb_strtolower(function_exists('hreq_label') ? hreq_label('requisition') : 'requisition')) ?>.
        The approval is the control, which is what an employer hiring into its own establishment needs.
        <br>
        <b>Off</b> — a <?= e(mb_strtolower(function_exists('hreq_label') ? hreq_label('requisition') : 'requisition')) ?>
        may also be raised directly. Suits a manpower business whose authorisation is the
        <?= e(Tl('client')) ?>'s own order rather than an internal approval.
        <br>
        Either way, requirements raised <b>before</b> you change this are unaffected — they stay editable,
        recruitable and closeable.
      </small></div>
  </div>
  <?php endif; // recruitment policy ?>

</section>
<section class="fs-pane" data-tab="Security">
  <h3 class="tab-sub" style="margin-top:0">Security</h3>
  <p class="sub" style="margin-bottom:10px">
    These choose how strict each guard is. None of them switches a guard off — a password is always
    scrambled before it is stored, every save is always checked for where it came from, and every
    sign-in is always recorded, whatever is set here.
  </p>
  <div class="form-grid">
    <div class="ff"><label>Shortest password allowed</label>
      <input class="form-control" type="number" min="8" max="64" name="pwd_min_len" value="<?= (int)pwd_min_len() ?>">
      <small class="muted">Applied the moment a password is chosen. A letter and a number are always required.</small></div>
    <div class="ff"><label>Force a new password after (days)</label>
      <input class="form-control" type="number" min="0" max="730" name="pwd_max_age_days" value="<?= (int)pwd_max_age_days() ?>" placeholder="0 = never">
      <small class="muted">0 means never. Set 90 or 180 only if a client contract asks for it — forced rotation tends to push people towards weaker passwords they can remember.</small></div>
    <div class="ff"><label>Sign out after idle (minutes)</label>
      <input class="form-control" type="number" min="5" max="1440" name="session_idle_min" value="<?= (int)session_idle_min() ?>">
      <small class="muted">A laptop left open at a client's plant is the real risk here.</small></div>
    <div class="ff"><label>Sign out after (hours) regardless</label>
      <input class="form-control" type="number" min="1" max="168" name="session_max_hours" value="<?= (int)session_max_hours() ?>">
      <small class="muted">Ends even a session somebody keeps awake.</small></div>
    <div class="ff"><label>Keep the audit trail for (days)</label>
      <input class="form-control" type="number" min="180" max="3650" name="audit_retain_days" value="<?= (int)audit_retain_days() ?>">
      <small class="muted">The CERT-In directions require at least 180 days, so that is the floor. 400 covers a full year plus an audit cycle.</small></div>
    <div class="ff ff-wide"><label>Roles that must use two-step sign-in</label>
      <div class="chip-row" id="twofaRoles">
        <?php $tr = twofa_required_roles(); foreach ((function_exists('roles_for_licence') ? roles_for_licence() : ORG_ROLES) as $rk=>$rl): ?>
          <label class="ff-check"><input type="checkbox" name="twofa_roles[]" value="<?= e($rk) ?>" <?= in_array($rk,$tr,true)?'checked':'' ?>> <?= e($rl) ?></label>
        <?php endforeach; ?>
      </div>
      <div style="margin-top:8px;display:flex;gap:8px;flex-wrap:wrap">
        <?php $money = twofa_money_roles(); ?>
        <button type="button" class="btn secondary" style="font-size:12.5px;padding:5px 11px"
          onclick="twofaPick(<?= e(json_encode($money)) ?>)">🔒 Require it for the money roles</button>
        <button type="button" class="btn secondary" style="font-size:12.5px;padding:5px 11px"
          onclick="twofaPick([])">Clear all</button>
      </div>
      <script>
      function twofaPick(list){
        document.querySelectorAll('#twofaRoles input[name="twofa_roles[]"]').forEach(function(cb){
          cb.checked = list.indexOf(cb.value) !== -1;
        });
      }
      </script>
      <small class="muted">People in these roles are asked to set it up at their next sign-in and cannot turn it off themselves. The <b>money roles</b> button ticks the accounts that move money, change permissions or issue a report in the company's name — then press <b>Save</b>.</small></div>
    <div class="ff"><label>Largest attachment allowed (MB)</label>
      <input class="form-control" type="number" min="1" max="64" name="upload_max_mb" value="<?= (int)upload_max_mb() ?>">
      <small class="muted">Applies everywhere a file can be attached.</small></div>
  </div>

  <h3 class="tab-sub">Compliance</h3>
  <p class="sub" style="margin-bottom:10px">
    None of this is written by the software, and leaving it blank is itself what
    <a href="/compliance">Where we stand</a> will report. The DPDP Act requires a named person to complain to and
    a notice saying what is collected and why; the CERT-In directions require an independent audit once a year.
  </p>
  <div class="form-grid">
    <div class="ff"><label>Grievance officer — name</label>
      <input class="form-control" name="grievance_name" value="<?= e(setting_get('grievance_name','')) ?>" placeholder="The person a complaint goes to"></div>
    <div class="ff"><label>Their e-mail</label>
      <input class="form-control" type="email" name="grievance_email" value="<?= e(setting_get('grievance_email','')) ?>" placeholder="privacy@yourcompany.com">
      <small class="muted">Use an address that is actually read. It is published on the privacy page.</small></div>
    <div class="ff"><label>Their phone</label>
      <input class="form-control" name="grievance_phone" value="<?= e(setting_get('grievance_phone','')) ?>"></div>
    <div class="ff"><label>Date of the last independent security audit</label>
      <input class="form-control" type="date" name="last_cert_audit" value="<?= e(setting_get('last_cert_audit','')) ?>">
      <small class="muted">By a CERT-In empanelled auditor. The list is published on cert-in.org.in.</small></div>
    <div class="ff ff-wide"><label>Privacy notice <span class="muted">— shown at /privacy</span></label>
      <?php // A draft rather than a blank box. A notice nobody can start writing
            // is a notice that never gets written, and the Act does not care why. ?>
      <textarea class="form-control" name="privacy_notice" rows="10" placeholder="<?= e(
"What we hold, and why\n\n" .
"We are an inspection company. To do the work you or your employer asked for, this system holds:\n" .
"  · the name, designation, e-mail and phone number of the people we deal with at client and vendor companies, so that inspections can be arranged and reports sent;\n" .
"  · for our own staff, the details needed to employ them and to schedule work;\n" .
"  · the inspection records themselves — dates, findings, photographs taken on site, and who approved what.\n\n" .
"Why we are allowed to hold it\n" .
"Most of it is needed to perform a contract. Inspection records are kept because our clients, and the standards we work to, require them to be kept.\n\n" .
"How long we keep it\n" .
"Contact details for as long as we work with that company. Inspection records and the trail of who changed what for the period our clients and the applicable standards require.\n\n" .
"Who else sees it\n" .
"Nobody outside this company, except where a client is entitled to the report of their own inspection, or where the law requires it. The system sends nothing to any other service.\n\n" .
"What you can ask for\n" .
"A copy of what we hold about you, a correction, deletion, or the withdrawal of consent you gave earlier. Write to the person named below and we will log it and answer.\n\n" .
"Where it is kept\n" .
"On our hosting account in India."
      ) ?>"><?= e(setting_get('privacy_notice','')) ?></textarea>
      <small class="muted">The grey text is a starting draft written for an inspection business — read it, change what is not true of you, and paste it in.</small></div>
  </div>

  <h3 class="tab-sub" id="email-settings">Email — automatic sending (SMTP)</h3>
  <p class="sub" style="margin-bottom:10px">Fill these so the app can send email <strong>automatically</strong> from your mailbox — <strong>password-reset links</strong>, assignment / closure / reminder emails and more. Leave blank and emails are only logged (nothing is sent).</p>
  <div class="form-grid">
    <div class="ff"><label>SMTP host</label><input class="form-control" name="smtp_host" value="<?= e(setting_get('smtp_host','')) ?>" placeholder="smtp.hostinger.com"></div>
    <div class="ff"><label>Port</label><input class="form-control" type="number" name="smtp_port" value="<?= e(setting_get('smtp_port', 587)) ?>" placeholder="587"></div>
    <div class="ff"><label>Username (mailbox)</label><input class="form-control" name="smtp_user" value="<?= e(setting_get('smtp_user','')) ?>" placeholder="no-reply@yourcompany.com" autocomplete="off"></div>
    <div class="ff"><label>Password / app password</label><input class="form-control" type="password" name="smtp_pass" value="" placeholder="<?= setting_get('smtp_pass','') ? '•••••••• (leave blank to keep)' : 'enter to enable' ?>" autocomplete="new-password"></div>
    <div class="ff ff-wide"><label>From address <span class="muted">(usually same as the mailbox)</span></label><input class="form-control" name="smtp_from" value="<?= e(setting_get('smtp_from','')) ?>" placeholder="no-reply@yourcompany.com"></div>
  </div>
  <p class="muted" style="margin:6px 2px">
    Common hosts — <strong>MilesWeb / cPanel:</strong> your domain's mail server (e.g. <code>mail.yourcompany.com</code> or the one shown in cPanel → Email Accounts → Connect Devices), port <code>587</code> (TLS) or <code>465</code> (SSL).
    <strong>Hostinger:</strong> <code>smtp.hostinger.com</code>:587. <strong>Office 365:</strong> <code>smtp.office365.com</code>:587. <strong>Gmail:</strong> <code>smtp.gmail.com</code>:587 with an app password.
    <br><?= smtp_config() ? '<strong style="color:var(--ok)">✓ SMTP is configured — emails will auto-send.</strong>' : '<strong style="color:var(--warn)">Not configured yet — emails are logged only (password-reset links will not reach anyone until this is filled in and saved).</strong>' ?>
  </p>
  <div style="display:flex;gap:8px;align-items:flex-end;flex-wrap:wrap;margin-top:8px">
    <div class="ff" style="margin:0"><label>Send a test email to</label><input class="form-control" name="test_to" type="email" placeholder="<?= e(setting_get('smtp_user','') ?: 'you@yourcompany.com') ?>"></div>
    <button class="btn ghost" type="submit" name="send_test" value="1" style="height:40px">✉️ Save &amp; send test email</button>
  </div>
  <p class="muted" style="margin:4px 2px;font-size:12px">This saves the settings above and sends one test message, then tells you exactly whether it worked — so you can confirm email before relying on it.</p>

</section>
</div><!-- /.prefs tabs -->
  <div style="margin-top:16px;"><button class="btn" type="submit">Save settings</button></div>
</form>

<?php // Phase 2 §47 — governance reference: what the behavioural settings are for and what they affect. ?>
<?php if (function_exists('setting_meta_render') && (is_admin_level() || is_master())) setting_meta_render(); ?>

<?php if (is_master()): ?>
<h3 class="tab-sub" style="margin:20px 0 2px">Admin &amp; configuration</h3>
<p class="sub" style="margin-top:0">Set up how your workspace works — each opens its own screen.</p>
<div class="set-tiles">
<?php
  // A dense, tappable tile instead of a tall paragraph card, so this list stays
  // short on a phone. Titles/descriptions are trusted static HTML (not escaped);
  // hrefs are escaped. Every tile below repeats the SAME gating the cards had.
  $setTile = function (string $href, string $icon, string $titleHtml, string $descHtml, bool $danger = false) {
    echo '<a class="set-tile' . ($danger ? ' danger' : '') . '" href="' . e($href) . '">'
       . '<span class="set-ic">' . $icon . '</span>'
       . '<span class="set-tx"><b>' . $titleHtml . '</b><em>' . $descHtml . '</em></span>'
       . '<span class="set-go">›</span></a>';
  };
  if (function_exists('lk_console_allowed') && lk_console_allowed()) {
    $setTile('/vendor', '🛠️', 'Super Admin', 'Cloud workspaces, licences &amp; signing');
    $setTile('/pricing-usage', '📊', 'Plans, pricing &amp; usage', 'What each workspace uses');
  }
  $setTile('/cforms', '🧩', 'Custom forms', 'Build a new register — no coding');
  $setTile('/company-profile', '🏢', 'Your company', 'Legal name, address, GSTIN &amp; logo');
  // "Your industry" builds SALES pipelines and INSPECTION accreditation rules —
  // only where sales or operations is on. A recruitment workspace sets its wording
  // under Terminology instead, so the tile is hidden.
  if (!function_exists('licence_enabled') || licence_enabled('sales') || licence_enabled('operations')) {
    $curIndT = function_exists('industry_current') ? (string) industry_current() : '';
    $indLbl  = ($curIndT && defined('INDUSTRY_TEMPLATES') && isset(INDUSTRY_TEMPLATES[$curIndT])) ? INDUSTRY_TEMPLATES[$curIndT]['label'] : 'Not set';
    $setTile('/industry', '🧭', 'Your industry', 'Now: ' . e($indLbl));
  }
  if (function_exists('billing_can_manage') && billing_can_manage()) {
    // A company's cloud workspace buys logins with its plan ("Your subscription");
    // the per-person screen is for the platform's own install only.
    if (function_exists('current_tenant') && current_tenant() !== '') {
      $setTile('/subscription', '💳', 'Your subscription', 'Your plan, its logins and modules — add or renew online');
    } else {
      $bcfg = (function_exists('billing_configured') && billing_configured());
      $setTile('/billing', '💳', 'Users &amp; billing', $bcfg ? 'Add or renew seats online' : 'Set price &amp; keys to switch on');
    }
  }
  $setTile('/who-can', '🔐', 'Who can do what', 'Roles, people and branches — who can see and do what');
  $setTile('/terminology', '🔤', 'Terminology', 'Rename the words the app uses');
  $setTile('/ai-settings', '🤖', 'AI providers &amp; models', 'API keys &amp; model selection');
  $setTile('/backup', '💾', 'Backup &amp; restore', 'Download a safe copy &amp; restore anytime');
  $setTile('/reset-data', '🧹', 'Clear records', 'Empty record groups to start clean', true);
  if (function_exists('can_manage_tenants') && can_manage_tenants()) {
    $setTile('/tenants', '☁️', 'Cloud workspaces', (function_exists('saas_enabled') && saas_enabled()) ? 'Cloud mode is on' : 'Run many businesses on one copy');
  }
?>
</div>

<div class="settings-cards">
<?php // The industry packs are inspection/lab accreditation rule-sets (ISO 17020 /
      // 17025). They only make sense where inspection reporting or field operations
      // is on — a recruitment company never meets them, so the whole card is hidden.
      if (!function_exists('licence_enabled') || licence_enabled('reporting') || licence_enabled('operations')): ?>
<div class="panel settings-card">
  <h3 class="tab-sub" style="margin-top:0;">Industry packs</h3>
  <p class="sub" style="margin-bottom:10px">This application is general. A pack adds the rules of one industry —
    and a business that is not in that industry should not meet them. Switching a pack off leaves every register
    and every record in place; it only stops the gates firing.</p>
  <form method="post" action="/packs-save">
    <?php foreach (packs_available() as $k => $p): ?>
      <label style="display:flex;gap:9px;align-items:flex-start;margin:8px 0;font-size:14px">
        <input type="checkbox" name="packs[]" value="<?= e($k) ?>" <?= pack_on($k) ? 'checked' : '' ?>>
        <span><b><?= $p['label'] ?></b><br><span class="muted" style="font-size:12.5px"><?= $p['desc'] ?></span></span>
      </label>
    <?php endforeach; ?>
    <button class="btn" style="margin-top:10px">Save</button>
  </form>
  <p class="muted" style="margin-top:10px;font-size:12.5px">Inside a pack the rules are <b>not</b> negotiable — an
    inspection body cannot untick §8.7.3. Choosing packs is an installation decision; softening a standard is not
    a decision anybody gets to make.</p>
</div>
<?php endif; // industry packs — inspection/lab only ?>

<?php // DEMO SITE (owner, 8 Dec 2026) — Prepare / Reset demo. Only on the demo site,
      // only for the Master Admin (the engine refuses anyone else, lib/demosite.php).
if (function_exists('app_is_demo_copy') && app_is_demo_copy() && is_master() && function_exists('demo_site_status')):
  $dm = demo_site_status(); ?>
<div class="panel settings-card demo-panel" id="demo">
  <h3 class="tab-sub" style="margin-top:0;">Demo for clients</h3>
  <?php if (!empty($dm['others'])): ?>
    <p role="status" style="margin:0 0 10px;background:var(--warn-soft);border:1px solid var(--line);border-radius:9px;padding:9px 12px">⚠ This site holds <?= (int) $dm['others'] ?> client / vendor
      name<?= (int) $dm['others'] === 1 ? '' : 's' ?> that are not the demo's own. A visiting client could see them. The demo site
      should start from an empty database of its own — never a copy of the live site or the test copy
      (<code>docs/go-live-guide.md</code>, "The demo site"). Nothing is deleted by this message.</p>
  <?php endif; ?>
  <?php if (!$dm['prepared']): ?>
    <p class="sub" style="margin:0 0 6px">Makes a tidy example company to show a client: <?= count(DEMO_PEOPLE) ?> example people in
      Ahmedabad and Mumbai, the client <b>Sunrise EPC Projects</b> with its portal login, and today's work — one call to
      allocate, one engineer on site today, one report already issued, a long-term site posting, a client request, a
      voucher, a call Mumbai sends to Ahmedabad and an engineer changed because of leave. It also fills the months
      since the year began with finished jobs, invoices, payments and quotations, so the dashboards are full.</p>
    <ol class="demo-steps">
      <li>First set your company name and logo (Settings above) — they stay through every reset.</li>
      <li>Choose one password for all the demo logins (you type it in the demo; never use a real password).</li>
      <li>Press <b>Prepare demo</b>. It takes up to a minute.</li>
    </ol>
    <form method="post" action="/demo-prepare" class="form-grid" style="max-width:520px">
      <label>Password for the demo logins <input type="password" name="pw" autocomplete="new-password" required></label>
      <label>Type it again <input type="password" name="pw2" autocomplete="new-password" required></label>
      <div><button class="btn" type="submit">Prepare demo</button></div>
    </form>
  <?php else: ?>
    <p class="sub" style="margin:0 0 6px"><span class="pill p-ok">Ready</span>
      Prepared <?= e(fdate(substr($dm['prepared_at'], 0, 10))) ?> · today's story made <?= e($dm['story_at'] ? date('j M Y, H:i', strtotime($dm['story_at'])) : '—') ?></p>
    <table class="demo-logins">
      <thead><tr><th>Sign in as</th><th>Who</th><th>Shows</th></tr></thead>
      <tbody>
      <?php foreach ($dm['people'] as $p): ?>
        <tr><td><code><?= e($p['login']) ?></code></td><td><?= e($p['name']) ?></td><td><?= e($p['does']) ?></td></tr>
      <?php endforeach; ?>
        <tr><td><code><?= e($dm['portal']) ?></code></td><td>Priya Menon</td><td>The client, on the client portal (/portal)</td></tr>
      </tbody>
    </table>
    <p class="muted" style="margin:0 0 10px">All use the password you chose at Prepare. After each showing press
      <b>Reset demo</b>: every record goes back to the start and today's dates are put in again. Your Settings
      (company name, logo, switches) and your own login stay as they are.</p>
    <form method="post" action="/demo-reset" onsubmit="return confirm('Reset the demo? Everything done since the start (calls, reports, vouchers, people changed) goes back to the start, with today\'s dates. Your Settings and your own login are kept.')">
      <button class="btn" type="submit">↻ Reset demo</button>
    </form>
  <?php endif; ?>
</div>
<?php endif; // demo site ?>

<?php // Developer / demo tooling — the sample-data loader, the DEMO-Sxx scenarios,
      // the install-mode switch and the QA self-checks below. A hosted customer must
      // never load demo data into their live workspace or touch deployment internals,
      // so this whole block is shown ONLY on the control / owner install.
if ((!function_exists('current_tenant') || current_tenant() === '') && !(function_exists('app_is_demo_copy') && app_is_demo_copy())): ?>
<div class="panel settings-card">
  <h3 class="tab-sub" style="margin-top:0;">Demo / sample data</h3>
  <?php if (function_exists('demo_flag_is_stale') && demo_flag_is_stale()): ?>
    <?php // The flag says loaded and the records are not there — a load that was
          // cut off part-way, which on a shared host means the page hit its time
          // limit. This state used to be a dead end: load refused as "already
          // loaded", and "remove" had nothing to remove. ?>
    <p class="sub" style="margin:0 0 6px"><span class="pill p-bad">Half loaded</span>
      The system is marked as having demo data, but the records are not there — the last load was almost
      certainly cut short by this server's page time limit.</p>
    <p class="muted" style="margin:0 0 10px">Load it again below. If it stops short a second time, run it from
      the command line instead, where there is no time limit:
      <code>php tools/seed-demo.php --force</code> (cPanel → Terminal). <code>php tools/seed-demo.php --status</code>
      says what is currently there.</p>
    <form method="post" action="/seed-demo">
      <input type="hidden" name="force" value="1">
      <button class="btn" type="submit">Load demo data again</button>
    </form>
  <?php elseif (demo_seeded()): ?>
    <p class="sub" style="margin:0 0 6px"><span class="pill p-ok">Loaded</span> The sample dataset is already in the system.</p>
    <p class="muted" style="margin:0 0 10px">Demo logins: <code>director</code>, <code>bmanager</code>, <code>account</code>, <code>coord.amd</code>, <code>insp.ravi</code> … — all with password <code>demo12345</code>.</p>
    <form method="post" action="/seed-demo-remove" onsubmit="return confirm('Remove ALL demo/sample data (offices left in place)? Your own real records are not touched. You can load the demo again later.')">
      <button class="btn danger" type="submit">🗑 Remove demo data</button>
    </form>
    <p class="muted" style="margin-top:8px;font-size:12px">Deletes the seeded records across every module — <?= e(Tlp('call')) ?>, <?= e(Tlp('job')) ?>, vouchers, quotations, <?= e(Tlp('report')) ?> and their evidence, equipment, authorisations, complaints, corrective actions, audits, reviews, portal logins — plus the demo inspectors, clients/vendors, <?= e(Tlp("boss")) ?> and demo logins, and switches the client portal back off. The three demo offices are left in place (delete them under Masters if you want).</p>
  <?php else: ?>
    <p class="sub" style="margin-bottom:10px">One-click load of a complete example across <strong>every module</strong> — offices, users of every role, <?= e(Tlp('engineer')) ?>, clients, <?= e(Tlp("boss")) ?>, <?= e(Tlp('call')) ?>, <?= e(Tlp('job')) ?>, vouchers, invoicing &amp; credit, quotations, <?= e(Tlp('report')) ?> with evidence, equipment and calibration, authorisations, impartiality, complaints and appeals, corrective actions, internal audit, management review and the client portal. Roughly half the records are deliberately awkward — an expired calibration, a lapsed authorisation, a complaint nobody acknowledged in time, a corrective action that did not work — because a register of tidy rows cannot show you whether a rule is working. See <code>docs/DEMO-TEST-PACK.md</code> for what each one should do on screen.</p>
    <form method="post" action="/seed-demo" onsubmit="return confirm('Load the demo/sample dataset now? This adds example records across the whole app.')">
      <button class="btn" type="submit">Load demo data</button>
    </form>
    <p class="muted" style="margin-top:8px">Creates demo logins (director, sbuhead, bmanager, appmanager, opmanager, asstmgr, coord.amd, coord.pun, account, insp.ravi, insp.anil) — all password <code>demo12345</code>. Use a fresh/test install, not a database that already holds real data.</p>
    <p class="muted" style="margin-top:6px;font-size:12px">It writes a few thousand rows. If this server stops the page before it finishes, load it from the command line instead — <code>php tools/seed-demo.php</code> — where there is no time limit.</p>
  <?php endif; ?>

  <?php
  // What the demo actually reaches, checked against the database rather than
  // remembered. This module once fell two years behind — the seed filled
  // Operations and every register added afterwards loaded empty — and nothing
  // said so. Now it does, on the screen where somebody would notice.
  $cov = function_exists('demo_coverage') ? demo_coverage() : [];
  $gaps = array_filter($cov, fn($c) => $c['state'] !== 'ok');
  $seedFail = [];
  if (function_exists('setting_get')) { $sf = setting_get('demo_seed_last_fail', ''); if ($sf) { $seedFail = json_decode((string)$sf, true) ?: []; } }
  ?>
  <?php if ($gaps && $seedFail): ?>
  <div class="msg msg-error" style="margin-top:14px;font-size:12.5px;line-height:1.55">
    <b>Why some registers loaded empty</b> — the last “Load demo data” reported these errors. Send this text and it can be fixed precisely:
    <ul style="margin:6px 0 0;padding-left:18px">
      <?php foreach (array_slice($seedFail, 0, 12) as $f): ?><li style="font-family:ui-monospace,monospace;font-size:11.5px"><?= e($f) ?></li><?php endforeach; ?>
    </ul>
  </div>
  <?php endif; ?>
  <?php if ($cov): ?>
  <details style="margin-top:14px">
    <summary style="cursor:pointer;font-size:13px" class="muted">
      Module coverage —
      <?= $gaps
        ? '<span class="pill p-warn">' . count($gaps) . ' of ' . count($cov) . ' with no demo data</span>'
        : '<span class="pill p-ok">all ' . count($cov) . ' modules covered</span>' ?>
    </summary>
    <div style="margin-top:10px">
      <?php if ($gaps): ?>
        <p class="muted" style="font-size:12.5px;line-height:1.6;margin:0 0 8px">
          These registers hold nothing, so a demonstration shows them empty. If a module was added recently,
          its rows belong in <code>demo_seed_modules()</code> in <code>lib/seed_demo.php</code>.
        </p>
      <?php endif; ?>
      <div style="display:grid;gap:2px 14px;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));font-size:12.5px">
        <?php foreach ($cov as $label => $c): ?>
          <div style="display:flex;justify-content:space-between;gap:8px">
            <span><?= $c['state'] === 'ok' ? '✓' : '·' ?> <?= e($label) ?></span>
            <span class="muted"><?= $c['state'] === 'missing' ? 'not installed' : (int)$c['rows'] ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </details>
  <?php endif; ?>
</div>

<?php if (function_exists('tp_status') && is_master() && function_exists('app_is_test_copy') && app_is_test_copy() && !(function_exists('app_is_demo_copy') && app_is_demo_copy())):
  $tp = tp_status(); $tpMap = tp_map(); $tpN = array_sum($tp['counts'] ?? []); ?>
<div class="panel settings-card" id="test-pack">
  <h3 class="tab-sub" style="margin-top:0;">Test pack (Operations)</h3>
  <p class="sub" style="margin-bottom:8px">Ready-made records for the Operations test book, so each check can be opened and tried without typing the set-up first. It uses the test logins that already exist; the pack itself makes no logins — if they are missing, <b>Step 1</b> below makes them, with a password you type. <strong>Only on this test copy</strong> — the live site refuses it.</p>
  <?php // Set up the test people first (owner, 29 Nov 2026): a second test company starts with
        // nobody in it, and the pack looks people up — it never makes them. One button makes the
        // missing ones: the 19 test logins with their roles, offices and reporting lines, a staff
        // record for each, and the Ahmedabad and Mumbai offices. Nothing that exists is changed.
    $tpPeople = function_exists('tp_people_missing') ? tp_people_missing() : ['logins' => [], 'offices' => []]; ?>
  <?php if ($tpPeople['logins'] || $tpPeople['offices']): ?>
    <div class="msg msg-warning" style="margin:0 0 10px">
      <b>Step 1 — set up the test people first.</b>
      <?= count($tpPeople['logins']) ?> of <?= count(TP_PEOPLE) ?> test logins are not in this company<?= $tpPeople['offices'] ? ', nor the ' . e(implode(' and ', $tpPeople['offices'])) . ' office' . (count($tpPeople['offices']) > 1 ? 's' : '') : '' ?>.
      This makes only the missing ones — the same people, roles and offices as the main test company — and changes nothing that is already here.
      Type one password for all the new test logins (it is not shown or kept anywhere else).
      <form method="post" action="/testpack-people" class="inline-add" style="margin-top:8px" autocomplete="off">
        <div class="ff"><label for="tp_pw">Password for the new test logins</label><input class="form-control" type="password" id="tp_pw" name="tp_pw" required autocomplete="new-password"></div>
        <div class="ff"><label for="tp_pw2">Type it again</label><input class="form-control" type="password" id="tp_pw2" name="tp_pw2" required autocomplete="new-password"></div>
        <button class="btn" type="submit">Set up the test people first</button>
      </form>
      <details style="margin-top:6px"><summary class="muted" style="font-size:12.5px">Who will be made (<?= count($tpPeople['logins']) ?>)</summary>
        <p class="muted" style="font-size:12.5px;margin:4px 0 0"><?= e(implode(', ', $tpPeople['logins'])) ?></p></details>
    </div>
  <?php else: ?>
    <p class="sub" style="margin:0 0 8px"><span class="pill p-ok">Test people</span> all <?= count(TP_PEOPLE) ?> test logins and the Ahmedabad and Mumbai offices are here.</p>
  <?php endif; ?>
  <?php if (!empty($tp['missing_logins'])): ?>
    <p class="sub" style="margin:0 0 8px"><span class="pill p-warn">Missing logins</span> <?= e(implode(', ', $tp['missing_logins'])) ?> — create them in Users first; jobs for a missing engineer are left without one.</p>
  <?php endif; ?>
  <?php if (!empty($tp['loaded'])): ?>
    <p class="sub" style="margin:0 0 8px"><span class="pill p-ok">Loaded</span> <?= (int)$tpN ?> records · <?= (int)$tp['tests'] ?> tests mapped · since <?= e(str_replace('T', ' ', substr((string)$tp['loaded_at'], 0, 16))) ?>. Records are tagged <code>TP-</code>.</p>
    <div style="display:flex;gap:10px;flex-wrap:wrap">
      <form method="post" action="/testpack-load" style="margin:0" onsubmit="return confirm('Start the test pack again from a clean set? The pack\'s records — and anything done on them since — are removed and made fresh.')"><input type="hidden" name="fresh" value="1"><button class="btn" type="submit">↻ Start again (fresh pack)</button></form>
      <form method="post" action="/testpack-remove" style="margin:0" onsubmit="return confirm('Remove the test pack? Only its own records (and what was done on them) are deleted. Your other records are not touched.')"><button class="btn danger" type="submit">🗑 Remove test pack</button></form>
    </div>
    <?php if ($tpMap): ?>
    <details style="margin-top:10px"><summary class="muted">What to open for each test (<?= count($tpMap) ?>)</summary>
      <div class="table-wrap" style="margin-top:6px"><table class="table">
        <thead><tr><th>Test</th><th>Kind</th><th>What to open</th></tr></thead>
        <tbody>
        <?php foreach ($tpMap as $id => $row): $k = (string)($row['kind'] ?? ''); ?>
          <tr><td><strong><?= e($id) ?></strong></td>
              <td><?= e(['record' => 'Ready-made record', 'none' => 'No record needed', 'type' => 'Type the value'][$k] ?? $k) ?></td>
              <td><?= e($row['text'] ?? '') ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
    </details>
    <?php endif; ?>
  <?php else: ?>
    <form method="post" action="/testpack-load" onsubmit="return confirm('Load the Operations test pack now? It adds TP- tagged records and can be removed in one click.')">
      <button class="btn" type="submit">Load test pack</button>
    </form>
  <?php endif; ?>
  <p class="muted" style="margin-top:8px;font-size:12px">Groups: <?= e(implode(' · ', array_keys($tp['groups'] ?? []))) ?>. Command line: <code>php tools/seed-testpack.php</code> — <code>--status</code> / <code>--remove</code>.</p>
</div>
<?php endif; ?>

<div class="panel settings-card">
  <?php $s01 = function_exists('seed_s01_status') ? seed_s01_status() : ['loaded'=>false]; ?>
  <h3 class="tab-sub" style="margin-top:0;">DEMO-S01 — marketplace scenario</h3>
  <p class="sub" style="margin-bottom:8px">A complete, interconnected <strong>test scenario</strong>: a transmission-technician professional (Arjun Mehta) is discovered on the marketplace, selected by a client, linked to an internal inspector, deployed on a 220&nbsp;kV substation job, inspects, raises a finding, and the client receives an issued report — the whole journey through the <strong>existing</strong> engines, nothing duplicated.</p>
  <p class="muted" style="margin:0 0 10px">Everything is tagged <code>DEMO-S01</code> and removes cleanly. Logins (password <code>demo12345</code>): professional <code>arjun.s01@demo.test</code> (/pro/login), client <code>client.s01@demo.test</code> (/portal/login), staff <code>coord.s01@demo.test</code> / <code>admin.s01@demo.test</code> / <code>reviewer.s01@demo.test</code> / <code>approver.s01@demo.test</code> (/login).</p>
  <?php if (!empty($s01['loaded']) || (int)($s01['pros'] ?? 0) > 0): ?>
    <p class="sub" style="margin:0 0 8px"><span class="pill p-ok">Loaded</span> <?= (int)($s01['pros'] ?? 0) ?> professionals · <?= (int)($s01['report'] ?? 0) ?> report. Re-load to refresh, or remove.</p>
    <div style="display:flex;gap:10px;flex-wrap:wrap">
      <form method="post" action="/seed-scenario-s01" style="margin:0"><button class="btn" type="submit">↻ Reload DEMO-S01</button></form>
      <form method="post" action="/seed-scenario-s01-remove" style="margin:0" onsubmit="return confirm('Remove all DEMO-S01 scenario data? Your real records are not touched.')"><button class="btn danger" type="submit">🗑 Remove DEMO-S01</button></form>
    </div>
  <?php else: ?>
    <form method="post" action="/seed-scenario-s01" onsubmit="return confirm('Load the DEMO-S01 marketplace scenario now? It adds namespaced demo records and can be removed in one click.')">
      <button class="btn" type="submit">Load DEMO-S01 scenario</button>
    </form>
  <?php endif; ?>
  <p class="muted" style="margin-top:8px;font-size:12px">Command line (no time limit): <code>php tools/seed-scenario-s01.php</code> — <code>--status</code> / <code>--remove</code>. Full guide: <code>docs/demo-scenario-s01.md</code>.</p>
</div>

<div class="panel settings-card">
  <?php $s02 = function_exists('seed_s02_status') ? seed_s02_status() : ['loaded'=>false]; ?>
  <h3 class="tab-sub" style="margin-top:0;">DEMO-S02 — agency / bench scenario</h3>
  <p class="sub" style="margin-bottom:8px">The <strong>manpower-provider</strong> journey: an inspection agency (Apex) keeps a 6-person <strong>bench</strong>, receives a client requirement for 2 inspectors, searches its bench first, finds one strong internal match, spots a <strong>gap of 1</strong>, supplements from the marketplace, both are approved, they convert to one ops job, get scheduled over 30 days (with a conflict + a replacement), inspect, raise a major finding, produce a URFE report with a correction cycle, and the client receives it — margins kept staff-only.</p>
  <p class="muted" style="margin:0 0 10px">Tagged <code>DEMO-S02</code>, removes cleanly. Logins (password <code>demo12345</code>): Apex staff <code>rajesh.s02@demo.test</code> / <code>priya.s02@demo.test</code> / <code>vikram.s02@demo.test</code> / <code>kavita.s02@demo.test</code> (/login); agency portal <code>agency.s02@demo.test</code> and client <code>client.s02@demo.test</code> (/portal/login).</p>
  <?php if (!empty($s02['loaded']) || (int)($s02['bench'] ?? 0) > 0): ?>
    <p class="sub" style="margin:0 0 8px"><span class="pill p-ok">Loaded</span> <?= (int)($s02['bench'] ?? 0) ?> bench professionals · <?= (int)($s02['report'] ?? 0) ?> report.</p>
    <div style="display:flex;gap:10px;flex-wrap:wrap">
      <form method="post" action="/seed-scenario-s02" style="margin:0"><button class="btn" type="submit">↻ Reload DEMO-S02</button></form>
      <form method="post" action="/seed-scenario-s02-remove" style="margin:0" onsubmit="return confirm('Remove all DEMO-S02 scenario data? Your real records are not touched.')"><button class="btn danger" type="submit">🗑 Remove DEMO-S02</button></form>
    </div>
  <?php else: ?>
    <form method="post" action="/seed-scenario-s02" onsubmit="return confirm('Load the DEMO-S02 agency scenario now? Adds namespaced demo records; removable in one click.')">
      <button class="btn" type="submit">Load DEMO-S02 scenario</button>
    </form>
  <?php endif; ?>
  <p class="muted" style="margin-top:8px;font-size:12px">Command line: <code>php tools/seed-scenario-s02.php</code> — <code>--status</code> / <code>--remove</code>. Full guide: <code>docs/demo-scenario-s02.md</code>.</p>
</div>

<div class="panel settings-card">
  <?php $s03 = function_exists('seed_s03_status') ? seed_s03_status() : ['loaded'=>false]; ?>
  <h3 class="tab-sub" style="margin-top:0;">DEMO-S03 — client &amp; client-portal foundation</h3>
  <p class="sub" style="margin-bottom:8px">The <strong>client-side foundation</strong> reused by later scenarios: 6 client organisations (EPC, refinery, manufacturing, power/transmission, renewable, small) — each a single master that is also marketplace-enabled — with branches, 12 locations, 30 contacts across 20+ departments, 20 portal users in five role types (admin / technical / project / commercial / site) with invited/active/suspended lifecycle, and a spread of requirements (5 active · 2 draft · 2 completed · 1 cancelled) for the next prompts to match against.</p>
  <p class="muted" style="margin:0 0 10px">Tagged <code>DEMO-S03</code>, removes cleanly. Portal logins (password <code>demo12345</code>, /portal/login): e.g. <code>epc.admin.s03@demo.test</code>, <code>epc.tech.s03@demo.test</code>, <code>power.tech.s03@demo.test</code>, <code>epc.commercial.s03@demo.test</code>.</p>
  <?php if (!empty($s03['loaded']) || (int)($s03['clients'] ?? 0) > 0): ?>
    <p class="sub" style="margin:0 0 8px"><span class="pill p-ok">Loaded</span> <?= (int)($s03['clients'] ?? 0) ?> clients · <?= (int)($s03['users'] ?? 0) ?> portal users.</p>
    <div style="display:flex;gap:10px;flex-wrap:wrap">
      <form method="post" action="/seed-scenario-s03" style="margin:0"><button class="btn" type="submit">↻ Reload DEMO-S03</button></form>
      <form method="post" action="/seed-scenario-s03-remove" style="margin:0" onsubmit="return confirm('Remove all DEMO-S03 client foundation data? Your real records are not touched.')"><button class="btn danger" type="submit">🗑 Remove DEMO-S03</button></form>
    </div>
  <?php else: ?>
    <form method="post" action="/seed-scenario-s03" onsubmit="return confirm('Load the DEMO-S03 client foundation now? Adds namespaced demo clients; removable in one click.')">
      <button class="btn" type="submit">Load DEMO-S03 client foundation</button>
    </form>
  <?php endif; ?>
  <p class="muted" style="margin-top:8px;font-size:12px">Command line: <code>php tools/seed-scenario-s03.php</code> — <code>--status</code> / <code>--remove</code>. Full guide: <code>docs/demo-scenario-s03.md</code>.</p>
</div>

<?php if (function_exists('install_mode') && is_master()): $im = install_mode(); $imo = install_mode_options(); ?>
<div class="panel settings-card">
  <h3 class="tab-sub" style="margin-top:0;">Install mode <span class="pill <?= $im === 'licence' ? 'p-info' : 'p-ok' ?>" style="font-size:11px"><?= e($imo[$im] ?? $im) ?></span></h3>
  <p class="sub" style="margin-bottom:8px">Is this the <strong>hosted cloud platform</strong> (companies join a shared marketplace) or a <strong>private licence copy</strong> a customer runs on their own server or laptop (their own operations only, no external marketplace)? Onboarding and the marketplace adapt to this. Set once at install; rarely changed.</p>
  <form method="post" action="/install-mode-set" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
    <?php foreach ($imo as $k => $label): ?>
      <label style="display:inline-flex;align-items:center;gap:6px;font-size:13.5px;<?= $k === $im ? 'font-weight:600' : '' ?>">
        <input type="radio" name="install_mode" value="<?= e($k) ?>" <?= $k === $im ? 'checked' : '' ?>> <?= e($label) ?>
      </label>
    <?php endforeach; ?>
    <button class="btn secondary" type="submit" style="padding:4px 12px">Apply</button>
  </form>
  <p class="muted" style="margin-top:8px;font-size:12px"><?= $im === 'licence'
      ? 'Local-only: this copy manages this company’s own people, clients and work. The shared marketplace is off (a future “Marketplace Connect” add-on can bridge to the cloud pool).'
      : 'Cloud: companies self-register and meet in the shared marketplace.' ?></p>
</div>
<?php endif; ?>

<div class="panel settings-card">
  <?php $s04 = function_exists('seed_s04_status') ? seed_s04_status() : ['loaded'=>false]; ?>
  <h3 class="tab-sub" style="margin-top:0;">DEMO-S04 — marketplace lifecycle (new engines)</h3>
  <p class="sub" style="margin-bottom:8px">One walkable thread that lights up every capability from this revamp: a multi-capability <strong>supplier agency</strong> with a bench (so applicants show their <em>supplier type</em>), a requirement whose applicants carry a <em>schedule-conflict</em> flag, an awarded requirement <em>deployed to operations</em> (no re-keying), a job that is <em>not cleared for site entry</em> vs one with a <em>gate pass</em>, a <em>no-show</em> engagement that needs cover, a <em>credential verification ladder</em>, and a <em>billing-mismatch</em> flag. Prints a real 10-point PASS/FAIL dashboard.</p>
  <p class="muted" style="margin:0 0 10px">Tagged <code>DEMO-S04</code>, removes cleanly. Client login (password <code>demo12345</code>, /portal/login): <code>s04.tech@demo.test</code>.</p>
  <?php if (!empty($s04['loaded']) || (int)($s04['pros'] ?? 0) > 0): ?>
    <p class="sub" style="margin:0 0 8px"><span class="pill p-ok">Loaded</span> <?= (int)($s04['pros'] ?? 0) ?> applicants · <?= (int)($s04['reqs'] ?? 0) ?> requirements.</p>
    <div style="display:flex;gap:10px;flex-wrap:wrap">
      <form method="post" action="/seed-scenario-s04" style="margin:0"><button class="btn" type="submit">↻ Reload DEMO-S04</button></form>
      <form method="post" action="/seed-scenario-s04-remove" style="margin:0" onsubmit="return confirm('Remove all DEMO-S04 marketplace data? Your real records are not touched.')"><button class="btn danger" type="submit">🗑 Remove DEMO-S04</button></form>
    </div>
  <?php else: ?>
    <form method="post" action="/seed-scenario-s04" onsubmit="return confirm('Load the DEMO-S04 marketplace lifecycle now? Adds namespaced demo data; removable in one click.')">
      <button class="btn" type="submit">Load DEMO-S04 marketplace lifecycle</button>
    </form>
  <?php endif; ?>
  <p class="muted" style="margin-top:8px;font-size:12px">Command line: <code>php tools/seed-scenario-s04.php</code> — <code>--status</code> / <code>--remove</code>. Full guide: <code>docs/demo-scenario-s04.md</code>.</p>
</div>

<div class="panel settings-card">
  <?php $s05 = function_exists('seed_s05_status') ? seed_s05_status() : ['loaded'=>false]; ?>
  <h3 class="tab-sub" style="margin-top:0;">DEMO-S05 — convergence &amp; reconciliation (read-only detectors)</h3>
  <p class="sub" style="margin-bottom:8px">One walkable thread that lights up every <strong>read-only dual-truth detector</strong> from this revamp, with live drifting data: a <em>revenue-reconciliation</em> job whose legacy invoice disagrees with the ledger, a <em>cost-reconciliation</em> job whose sub-contractor cost disagrees with the committed cost ledger, and a recruitment candidate who is also a marketplace professional on the <em>candidate pool</em> — each seeded alongside a reconciled control row, so the detectors prove they flag the drift and leave the matching rows alone. Prints a real 10-point PASS/FAIL dashboard.</p>
  <p class="muted" style="margin:0 0 10px">Tagged <code>DEMO-S05</code>, removes cleanly. See it at <code>/revenue-reconciliation</code>, <code>/cost-reconciliation</code> and <code>/candidate-pool</code>.</p>
  <?php if (!empty($s05['loaded']) || (int)($s05['jobs'] ?? 0) > 0): ?>
    <p class="sub" style="margin:0 0 8px"><span class="pill p-ok">Loaded</span> <?= (int)($s05['jobs'] ?? 0) ?> jobs · <?= (int)($s05['cands'] ?? 0) ?> candidates · <?= (int)($s05['pros'] ?? 0) ?> professional.</p>
    <div style="display:flex;gap:10px;flex-wrap:wrap">
      <form method="post" action="/seed-scenario-s05" style="margin:0"><button class="btn" type="submit">↻ Reload DEMO-S05</button></form>
      <form method="post" action="/seed-scenario-s05-remove" style="margin:0" onsubmit="return confirm('Remove all DEMO-S05 data? Your real records are not touched.')"><button class="btn danger" type="submit">🗑 Remove DEMO-S05</button></form>
    </div>
  <?php else: ?>
    <form method="post" action="/seed-scenario-s05" onsubmit="return confirm('Load the DEMO-S05 convergence scenario now? Adds namespaced demo data; removable in one click.')">
      <button class="btn" type="submit">Load DEMO-S05 convergence &amp; reconciliation</button>
    </form>
  <?php endif; ?>
  <p class="muted" style="margin-top:8px;font-size:12px">Command line: <code>php tools/seed-scenario-s05.php</code> — <code>--status</code> / <code>--remove</code>. Full guide: <code>docs/demo-scenario-s05.md</code>.</p>
</div>

<div class="panel settings-card">
  <?php $s06 = function_exists('seed_s06_status') ? seed_s06_status() : ['loaded'=>false]; ?>
  <h3 class="tab-sub" style="margin-top:0;">DEMO-S06 — gap-closure showcase (the eight residual gaps)</h3>
  <p class="sub" style="margin-bottom:8px">One walkable thread that lights up every gap closed in the controlled gap-closure program: a marketplace deployment <em>threaded into the engagement &amp; finance spine</em>, the <em>taxonomy counting in inspector matching</em>, an <em>engagement status transition machine</em>, <em>shift-aware conflict</em> (day vs night), the <em>one credential ladder</em> across pools, <em>near-duplicate requirement</em> detection, a <em>part-billed</em> event, and <em>one person resolved across all three identity pools</em>. Prints a real 10-point PASS/FAIL dashboard.</p>
  <p class="muted" style="margin:0 0 10px">Tagged <code>DEMO-S06</code>, removes cleanly. See it at <code>/candidate</code> (the linked person), <code>/connect-requirements</code>, <code>/billable-events</code>.</p>
  <?php if (!empty($s06['loaded']) || (int)($s06['reqs'] ?? 0) > 0): ?>
    <p class="sub" style="margin:0 0 8px"><span class="pill p-ok">Loaded</span> <?= (int)($s06['reqs'] ?? 0) ?> requirements · <?= (int)($s06['pros'] ?? 0) ?> professionals · <?= (int)($s06['jobs'] ?? 0) ?> jobs.</p>
    <div style="display:flex;gap:10px;flex-wrap:wrap">
      <form method="post" action="/seed-scenario-s06" style="margin:0"><button class="btn" type="submit">↻ Reload DEMO-S06</button></form>
      <form method="post" action="/seed-scenario-s06-remove" style="margin:0" onsubmit="return confirm('Remove all DEMO-S06 data? Your real records are not touched.')"><button class="btn danger" type="submit">🗑 Remove DEMO-S06</button></form>
    </div>
  <?php else: ?>
    <form method="post" action="/seed-scenario-s06" onsubmit="return confirm('Load the DEMO-S06 gap-closure showcase now? Adds namespaced demo data; removable in one click.')">
      <button class="btn" type="submit">Load DEMO-S06 gap-closure showcase</button>
    </form>
  <?php endif; ?>
  <p class="muted" style="margin-top:8px;font-size:12px">Command line: <code>php tools/seed-scenario-s06.php</code> — <code>--status</code> / <code>--remove</code>. Full guide: <code>docs/demo-scenario-s06.md</code>.</p>
</div>

<div class="panel settings-card">
  <h3 class="tab-sub" style="margin-top:0;">Traceability check</h3>
  <p class="sub" style="margin-bottom:8px">Builds <strong>one</strong> record and follows it the whole way through — customer, lead, contact, deal, quotation, accept, contract number, work-order, job, site check-in, report, invoice, money-in — then reads the database back and shows you, place by place, that every link was saved and every figure is right.</p>
  <p class="muted" style="margin:0 0 10px">Safe to run on a live system: everything it writes is one demo customer (<code><?= e(defined('TRACE_CLIENT_CODE') ? TRACE_CLIENT_CODE : 'GT-CLIENT') ?></code>) and can be removed again in one click on the results page. Use it to prove the flow end-to-end, or after any change to check nothing broke.</p>
  <form method="post" action="/trace-thread">
    <button class="btn" type="submit">Build &amp; check the thread</button>
  </form>
  <p class="muted" style="margin-top:8px;font-size:12px">Command line, no time limit: <code>php tools/trace-thread.php</code> — add <code>--remove</code> to take it out, <code>--check</code> to re-verify.</p>
</div>

<div class="panel settings-card">
  <h3 class="tab-sub" style="margin-top:0;">Audit &amp; compliance check</h3>
  <p class="sub" style="margin-bottom:8px">The inspection-pack twin of the check above. Builds one compliance chain — <strong>internal audit → finding → corrective action</strong> (with owner &amp; due date, verified and closed), a nonconformity and a complaint that each raise their own corrective action, and a management review — then <strong>fires the accreditation gates on purpose</strong> (a lapsed certificate, an out-of-calibration instrument, an open impartiality threat, the pack's own assign-hook) and confirms each one blocks.</p>
  <p class="muted" style="margin:0 0 10px">Safe on a live system; removable in one click on the results page. Proves the inspection &amp; audit pack holds together end to end.</p>
  <form method="post" action="/trace-audit">
    <button class="btn" type="submit">Build &amp; check the audit thread</button>
  </form>
  <p class="muted" style="margin-top:8px;font-size:12px">Command line: <code>php tools/trace-audit.php</code> — add <code>--remove</code> to take it out.</p>
</div>
<?php endif; // end developer / demo block (control-install only) ?>
</div><?php // .settings-cards — "Clear records" and "Cloud workspaces" now live in the tile grid above ?>
<?php endif; ?>

<style>
  /* Settings uses the full working width instead of a narrow left column.
     The two big forms span the page and let their fields flow into as many
     columns as fit; the small admin panels tile as cards. */
  .settings-form{max-width:none}
  .settings-form .form-grid{grid-template-columns:repeat(auto-fit,minmax(260px,1fr))}
  /* Free-text blocks (terms, privacy notice, live preview) read badly at full
     width — hold them to a comfortable measure and let them span the row. */
  .settings-form textarea.form-control{max-width:920px}
  .settings-form .ff-wide{max-width:none}
  .settings-cards{display:grid;grid-template-columns:repeat(auto-fill,minmax(340px,1fr));
    gap:16px;margin-top:18px;align-items:start}
  .settings-cards:empty{display:none}
  .settings-cards .settings-card{margin:0}
  /* Compact admin tiles — a dense, tappable list instead of tall paragraph cards,
     so the settings screen stays short on a phone. */
  .set-tiles{display:grid;grid-template-columns:repeat(auto-fill,minmax(250px,1fr));gap:10px;margin:8px 0 6px}
  .set-tile{min-width:0}
  /* Arriving from the setup page (/settings#demo): the heading stays clear of the sticky top bar. */
  #demo{scroll-margin-top:110px}
  .set-tile{display:flex;align-items:center;gap:12px;padding:12px 14px;border:1px solid var(--line,#e5e9f0);
    border-radius:12px;background:var(--card,#fff);text-decoration:none;color:inherit;box-shadow:0 1px 2px rgba(16,24,40,.04);transition:border-color .12s,box-shadow .12s}
  .set-tile:hover{border-color:var(--brand);box-shadow:0 2px 8px rgba(16,24,40,.08)}
  .set-tile .set-ic{font-size:20px;flex:0 0 auto;width:24px;text-align:center;line-height:1}
  .set-tile .set-tx{display:flex;flex-direction:column;min-width:0;flex:1 1 auto}
  .set-tile .set-tx b{font-size:14px;font-weight:650;line-height:1.25}
  .set-tile .set-tx em{font-style:normal;color:var(--muted);font-size:12px;line-height:1.35;margin-top:1px;
    overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
  .set-tile .set-go{margin-left:auto;color:var(--muted);font-size:20px;flex:0 0 auto;line-height:1}
  .set-tile.danger:hover{border-color:var(--danger,#d92d20)}
  .set-tile.danger .set-ic{filter:none}
  @media(max-width:720px){
    .settings-form .form-grid{grid-template-columns:1fr}
    .settings-cards{grid-template-columns:1fr}
    .set-tiles{grid-template-columns:minmax(0,1fr)}
  }
  .theme-swatches{display:flex;flex-wrap:wrap;gap:10px}
  .theme-sw{cursor:pointer;border:2px solid var(--line);border-radius:10px;padding:8px;display:flex;flex-direction:column;gap:5px;align-items:center;min-width:90px}
  .theme-sw.sel{border-color:var(--brand);box-shadow:0 0 0 2px rgba(0,0,0,.06)}
  .theme-sw span{display:inline-block;width:20px;height:20px;border-radius:5px;margin:0 2px}
  .theme-sw > span{display:inline-block}
  .theme-sw em{font-size:11px;font-style:normal;color:var(--muted)}
  .theme-sw div{display:flex}
</style>
<script>
(function(){
  var ids=['c_primary','c_accent','c_bg','c_surface','c_text'];
  var map={primary:'c_primary',accent:'c_accent',bg:'c_bg',surface:'c_surface',text:'c_text'};
  function el(id){return document.getElementById(id);}
  function preview(){
    var p=el('c_primary').value,a=el('c_accent').value,bg=el('c_bg').value,s=el('c_surface').value,t=el('c_text').value;
    el('pv_bar').style.background=p; el('pv_body').style.background=bg; el('pv_body').style.color=t;
    el('pv_card').style.background=s; el('pv_card').style.color=t;
    el('pv_btn').style.background=p; el('pv_ac').style.background=a;
  }
  ids.forEach(function(id){ el(id).addEventListener('input', preview); });
  document.querySelectorAll('.theme-sw').forEach(function(b){
    b.addEventListener('click', function(){
      Object.keys(map).forEach(function(k){ el(map[k]).value=b.dataset[k]; });
      el('theme_preset').value=b.dataset.key;
      document.querySelectorAll('.theme-sw').forEach(function(x){x.classList.remove('sel');});
      b.classList.add('sel'); preview();
    });
  });
  preview();
})();
</script>
