<?php
  $curRole = $user ? (!empty($user['is_superuser'])?'MASTER_ADMIN':strtoupper($user['role'] ?? 'COORDINATOR')) : 'COORDINATOR';
  $roleBase = $globalMgr ? (function_exists('roles_all') ? roles_all() : ORG_ROLES) : ['OPERATION_MANAGER'=>ORG_ROLES['OPERATION_MANAGER'],'ASST_MANAGER'=>ORG_ROLES['ASST_MANAGER'],'COORDINATOR'=>ORG_ROLES['COORDINATOR'],'INSPECTOR'=>ORG_ROLES['INSPECTOR']];
  // A new person (no role chosen yet) starts on a role this company can use —
  // not a Coordinator in a company that bought Sales alone (ONB-041).
  if (!$user && empty($user['role']) && function_exists('roles_for_licence') && function_exists('role_default_for_licence')) {
      $offeredNew = roles_for_licence($roleBase);
      if ($offeredNew && !isset($offeredNew[$curRole])) $curRole = role_default_for_licence($offeredNew);
  }
  // Comma-separated when it comes from the database, already a list when a
  // refused save hands back what was typed. Accept either rather than trusting
  // the caller — getting this wrong takes the whole screen down.
  $permRaw  = $user['permissions'] ?? '';
  // Pre-tick what the login ACTUALLY has (R3): a refused save hands back the posted
  // list; an existing login shows its resolved effective set (so a no-op save
  // preserves access and a legacy set is not silently narrowed); a brand-new login
  // starts from the role defaults.
  if (is_array($permRaw)) {
      $curPerms = $permRaw;
  } elseif (!empty($user['id'])) {
      $curPerms = function_exists('user_effective_perms') ? user_effective_perms($user)
                : (trim((string)$permRaw) !== '' ? explode(',', (string)$permRaw) : ($defaults['perms'] ?? []));
  } elseif (trim((string)$permRaw) !== '') {
      $curPerms = explode(',', (string)$permRaw);
  } else {
      // A new person starts on their role's access: exactly what Roles &
      // permissions gives the role picked below, and the ticks follow the role
      // when it is changed. (It used to start from the role passed in — always
      // the Coordinator's for a new person — whatever role was then chosen.)
      $curPerms = function_exists('role_perm_set') ? role_perm_set($curRole) : ($defaults['perms'] ?? []);
  }
  // Only offer roles this company can actually use — a Recruitment company is not
  // shown Inspector / Marketing / Finance roles (their modules are off). The
  // person's current role is always kept, so editing a user never loses it.
  $roleList = function_exists('roles_for_licence') ? roles_for_licence($roleBase, $curRole) : $roleBase;
  // The set this administrator may toggle — shared with the save handler so the two
  // never drift (a permission the editor cannot see is preserved on save, not dropped).
  $allowPerms = function_exists('assignable_permissions') ? assignable_permissions($globalMgr)
    : ($globalMgr ? all_permissions() : []);
  $asCsv = function ($v) { return is_array($v) ? implode(',', $v) : trim((string)$v); };
  $scOff = $asCsv($user['scope_offices'] ?? '');
  $scSbu = $asCsv($user['scope_sbus'] ?? '');
?>
<div class="master-head">
  <div style="display:flex;align-items:flex-start;gap:12px">
    <a class="btn secondary" href="<?= e(nav_back($cur)) ?>" title="Back" style="margin-top:2px">← <?= e(nav_back_label($cur)) ?></a>
    <div><h1><?= $user ? 'Edit ' . e(trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')) ?: $user['username']) : 'Add a person' ?></h1>
      <p class="sub" style="margin:2px 0 0">One person: who they are, what they can see, where they sit and who they report to.</p></div>
  </div>
</div>
<?php if (!$user && function_exists('saas_login_strip_html')) echo saas_login_strip_html(); ?>
<form method="post" action="<?= (!empty($user['id'])) ? '/user-edit?id=' . (int)$user['id'] : '/user-new' ?>" class="panel">
<div data-tabs data-tabs-key="userform" class="form-tabs">
<section class="fs-pane" data-tab="Who they are">
  <h3 class="tab-sub" style="margin-top:0">Who they are</h3>
  <div class="form-grid">
    <div class="ff"><label>Username *</label><input class="form-control" name="username" autocapitalize="none" autocorrect="off" spellcheck="false" required value="<?= e($user['username'] ?? '') ?>"></div>
    <div class="ff"><label>Password <?= $user ? '(blank = keep)' : '' ?></label>
      <input class="form-control" type="text" name="password" placeholder="<?= $user ? '••••••' : 'set a password' ?>">
      <span class="muted" style="font-size:11.5px">At least <?= (int)pwd_min_len() ?> characters, with a letter and a number, and not their own name.</span></div>
    <?php // Whoever types a password here knows it. This makes the person replace
          // it at their first sign-in, so it stops being a password two people share. ?>
    <div class="ff ff-check"><label><input type="checkbox" name="must_change_pwd" value="1"
        <?= !empty($user['must_change_pwd']) ? 'checked' : '' ?>> They must choose their own at the next sign-in</label></div>
    <div class="ff"><label>First name</label><input class="form-control" name="first_name" value="<?= e($user['first_name'] ?? '') ?>"></div>
    <div class="ff"><label>Last name</label><input class="form-control" name="last_name" value="<?= e($user['last_name'] ?? '') ?>"></div>
    <div class="ff"><label>Email</label><input class="form-control" name="email" value="<?= e($user['email'] ?? '') ?>"></div>
    <div class="ff"><label>Role <span class="muted">— what they can see &amp; do</span></label>
      <select class="form-control searchable" name="role" id="u_role"><?php foreach ($roleList as $k=>$v): ?><option value="<?= $k ?>" <?= $curRole===$k?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?><?php if ($globalMgr): ?><option value="__new__">+ Add a role not on this list…</option><?php endif; ?></select></div>
    <?php // A company can name its own role. It is never a blank cheque: it copies
          //  an existing role's permissions (its "base"), so it always means
          //  something definite, and its switches stay those of the base role (owner,
          //  26 Nov 2026: the old words promised fine-tuning that never applied). Added
          //  inline, like a new office, so nothing typed on this form is lost. ?>
    <?php if ($globalMgr): ?>
    <div class="ff ff-wide" id="u_role_new" style="display:none">
      <div class="panel" style="margin:0;padding:12px;background:var(--field)">
        <b style="font-size:13px">New role</b>
        <div class="muted" style="font-size:12.5px;margin:2px 0 8px">Give it a name and choose the role it should behave like. It always has exactly that role's switches — to change what it can do, change the base role under <a href="/who-can">Who can do what</a>, or give one person their own exceptions there (People tab).</div>
        <div class="form-grid" style="margin:0">
          <div class="ff"><label>Role name *</label><input class="form-control" name="new_role_label" placeholder="e.g. Sourcing Lead"></div>
          <div class="ff"><label>Same permissions as</label>
            <select class="form-control" name="new_role_base">
              <?php foreach ($roleList as $k=>$v): if ($k==='__new__' || $k==='MASTER_ADMIN') continue; ?>
                <option value="<?= e($k) ?>"<?= $k==='COORDINATOR'?' selected':'' ?>><?= e($v) ?></option>
              <?php endforeach; ?>
            </select></div>
        </div>
      </div>
    </div>
    <script>
      (function () {
        var s = document.getElementById('u_role'), box = document.getElementById('u_role_new');
        if (!s || !box) return;
        function sync() {
          var isNew = s.value === '__new__';
          box.style.display = isNew ? '' : 'none';
          var n = box.querySelector('input[name=new_role_label]');
          if (isNew && n) n.focus();
        }
        s.addEventListener('change', sync); sync();
      })();
    </script>
    <?php endif; ?>
    <?php // The same offices the Organisation screen owns — one table, so one
          // added here shows up there and in every other dropdown at once. And
          // it can be added here, because being sent to another screen halfway
          // through this form loses everything already typed. ?>
    <div class="ff"><label>Home <?= e(Tl('office')) ?></label>
      <select class="form-control searchable" name="home_office_id" id="u_home_off" <?= $globalMgr?'':'disabled' ?>><option value="">—</option>
        <?php foreach ($offices as $o): ?><option value="<?= (int)$o['id'] ?>" <?= (($user['home_office_id'] ?? '')==$o['id'])?'selected':'' ?>><?= e($o['name']) ?></option><?php endforeach; ?>
        <?php if ($globalMgr): ?><option value="__new__">+ Add an <?= e(Tl('office')) ?> not on this list…</option><?php endif; ?>
      </select><?php if (!$globalMgr): ?><small class="muted">Fixed to your <?= e(Tl('office')) ?>.</small><?php endif; ?></div>
    <?php // Department — used to default an interview panel to the candidate's
          //  own department. Optional; drawn from the Department master list. ?>
    <div class="ff"><label>Department <span class="muted" style="font-weight:400">— optional</span></label>
      <?php $deptOpts = function_exists('lk_options_or') ? lk_options_or('department', []) : []; $curDept = trim((string)($user['department'] ?? '')); ?>
      <input class="form-control" name="department" list="u_dept_list" value="<?= e($curDept) ?>" placeholder="e.g. Engineering" autocomplete="off">
      <?php if ($deptOpts): ?><datalist id="u_dept_list"><?php foreach ($deptOpts as $dv): ?><option value="<?= e($dv) ?>"></option><?php endforeach; ?></datalist><?php endif; ?>
      <small class="muted">Interviews auto-suggest people from the candidate's department.</small></div>
    <?php if ($globalMgr): ?>
    <div class="ff ff-wide" id="u_home_off_new" style="display:none">
      <div class="panel" style="margin:0;padding:12px;background:var(--field)">
        <b style="font-size:13px">New <?= e(Tl('office')) ?></b>
        <div class="muted" style="font-size:12.5px;margin:2px 0 8px">Added to the one <?= e(Tl('office')) ?> list, so it appears
          under <a href="/hierarchy?tab=offices">Organisation &amp; people</a> and in every other dropdown straight away.</div>
        <div class="form-grid" style="margin:0">
          <div class="ff"><label>Name *</label><input class="form-control" name="new_office_name" placeholder="e.g. Surat"></div>
          <div class="ff"><label>Code</label><input class="form-control" name="new_office_code" placeholder="e.g. SUR"></div>
          <div class="ff"><label>City</label><input class="form-control" name="new_office_city"></div>
          <div class="ff"><label>Type</label>
            <select class="form-control" name="new_office_type">
              <?php foreach (OFFICE_TYPES as $ok => $ol): ?>
                <option value="<?= e($ok) ?>"<?= $ok === 'BRANCH' ? ' selected' : '' ?>><?= e($ol) ?></option>
              <?php endforeach; ?>
            </select></div>
        </div>
      </div>
    </div>
    <script>
      (function () {
        var s = document.getElementById('u_home_off'), box = document.getElementById('u_home_off_new');
        if (!s || !box) return;
        function sync() {
          var isNew = s.value === '__new__';
          box.style.display = isNew ? '' : 'none';
          var n = box.querySelector('input[name=new_office_name]');
          if (isNew && n) n.focus();
        }
        s.addEventListener('change', sync); sync();
      })();
    </script>
    <?php endif; ?>
    <?php // Every login must belong to a team member (person). Pick an existing
          // one, or add this person to the team right here — one screen adds them
          // and creates their login together. A new team member defaults to the
          // person's own name (typed above). The Master-Admin owner account is the
          // only one the server lets through without a team member.
          $curLink = $user ? (int)($user['inspector_id'] ?? 0) : 0; ?>
    <div class="ff"><label>Team member * <span class="muted">— every login must belong to one</span></label>
      <select class="form-control searchable" name="inspector_id" id="u_team">
        <option value="__new__" <?= $curLink ? '' : 'selected' ?>>➕ Add this person to the team (use the name above)</option>
        <?php foreach ($inspectors as $i): ?>
          <option value="<?= (int)$i['id'] ?>" <?= $curLink === (int)$i['id'] ? 'selected' : '' ?>><?= e($i['name']) ?><?= !empty($i['team_role']) && $i['team_role'] !== 'FIELD' ? ' (' . e(strtolower(team_role_short($i['team_role']))) . ')' : '' ?></option>
        <?php endforeach; ?>
      </select>
      <small class="muted">Choose the person from the team, or leave “Add this person…” to create their team record from the name above.</small></div>
    <?php // "Which team / site work" is a field-deployment concept (who goes to
          // site). A company without Operations does no site work, so the choice is
          // hidden and the person is simply recorded as office-based. ?>
    <?php if (!function_exists('licence_enabled') || licence_enabled('operations')): ?>
    <div class="ff" id="u_team_role" style="<?= $curLink ? 'display:none' : '' ?>"><label>Which team <span class="muted">— sets where they sit for site work</span></label>
      <select class="form-control" name="team_member_role">
        <option value="">Decide from their role — Inspector: goes to site · Coordinator / Asst. Manager: office-based, can be deputed · others: never sent to site</option>
        <option value="FIELD">Field <?= e(Tl('engineer')) ?> — goes to site (top of the allocate list)</option>
        <option value="COORD">Coordinator / office-based — can still be deputed, listed below field <?= e(Tlp('engineer')) ?></option>
        <option value="OFFICE">Back office — can still be deputed, listed last</option>
        <option value="NOSITE">Back office — never sent to site (not on the allocate list)</option>
      </select></div>
    <?php //  Owner, 8 Dec 2026 (N-31: "unable to find the setting to turn on the person can be deputed at
          //  site"). For a login ALREADY linked to a team member, the same choice is shown here; it
          //  changes that team member's person type (those who may edit Masters), else it is shown
          //  with a link to the team record. ?>
    <?php if ($curLink && ($tm = ops_one("SELECT id, name, team_role FROM inspectors WHERE id=?", [$curLink]))):
          $tmEdit = is_master() || can('mod.masters.edit'); $tmCur = strtoupper((string)($tm['team_role'] ?: 'FIELD')); ?>
    <div class="ff" id="u_team_role_linked"><label for="u_trl">Can go to site? <span class="muted">— <?= e($tm['name']) ?>'s person type</span></label>
      <?php if ($tmEdit): ?>
      <select class="form-control" name="linked_team_role" id="u_trl">
        <?php foreach (TEAM_ROLES as $k => $v): ?><option value="<?= e($k) ?>"<?= $tmCur === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
      </select>
      <small class="muted">"Field" or "can be deputed" puts them on the allocation list; their My jobs and "Your today's work" appear while they have site work.</small>
      <?php else: ?>
      <div><b><?= e(TEAM_ROLES[$tmCur] ?? $tmCur) ?></b> · <a href="/m/inspectors/edit?id=<?= (int)$tm['id'] ?>">change on the team record</a></div>
      <?php endif; ?>
    </div>
    <?php endif; ?>
    <?php else: ?>
      <input type="hidden" name="team_member_role" value="OFFICE">
    <?php endif; ?>
    <script>
      (function () {
        var t = document.getElementById('u_team'), box = document.getElementById('u_team_role');
        if (!t || !box) return;
        function sync() { box.style.display = t.value === '__new__' ? '' : 'none'; }
        t.addEventListener('change', sync); sync();
      })();
    </script>
    <div class="ff ff-check"><input type="checkbox" name="is_active" <?= (!$user || $user['is_active'])?'checked':'' ?>><label>Active</label></div>
  </div>
</section>

  <?php if ($globalMgr): ?>
<section class="fs-pane" data-tab="Data scope">
  <h3 class="tab-sub" style="margin-top:0">Data scope</h3>
  <?php // These were two free-text boxes asking for "comma-separated office ids".
        // Nobody knows an office id, and a typo silently gave somebody the wrong
        // data. Both are now tick-lists built from the same masters the rest of
        // the app reads, so what you can pick is what exists. ?>
  <?php $offSel = array_filter(array_map('trim', explode(',', $scOff)));
        $sbuSel = array_filter(array_map('trim', explode(',', $scSbu)));
        $offAll = in_array('ALL', array_map('strtoupper', $offSel), true);
        $sbuAll = $scSbu === '' || in_array('ALL', array_map('strtoupper', $sbuSel), true); ?>
  <div class="form-grid">
    <div class="ff ff-wide"><label><?= e(THP('office')) ?> this person can see
        <span class="muted">— tick as many as apply; none ticked = their home <?= e(Tl('office')) ?> only</span></label>
      <label class="ff-check" style="margin-bottom:6px"><input type="checkbox" name="scope_offices_all" value="1"
        id="sc_off_all" <?= $offAll ? 'checked' : '' ?>> <b>Every <?= e(Tl('office')) ?></b> — now and any added later</label>
      <div class="chip-row" id="sc_off_list" style="<?= $offAll ? 'opacity:.45;pointer-events:none' : '' ?>">
        <?php foreach ($offices as $o): ?>
          <label class="ff-check"><input type="checkbox" name="scope_offices[]" value="<?= (int)$o['id'] ?>"
            <?= in_array((string)$o['id'], $offSel, true) ? 'checked' : '' ?>> <?= e($o['name']) ?></label>
        <?php endforeach; ?>
      </div></div>

    <?php // Business Unit scope is an operations concept (profitability, allocation
          // by business unit). A company without Operations doesn't use it, so the
          // whole block is hidden and the person simply keeps every unit by default.
          if (!function_exists('licence_enabled') || licence_enabled('operations')): ?>
    <div class="ff ff-wide"><label><?= e(THP('sbu')) ?> this person can see
        <span class="muted">— from the <?= e(Tl('sbu')) ?> master</span></label>
      <label class="ff-check" style="margin-bottom:6px"><input type="checkbox" name="scope_sbus_all" value="1"
        id="sc_sbu_all" <?= $sbuAll ? 'checked' : '' ?>> <b>Every <?= e(Tl('sbu')) ?></b></label>
      <div class="chip-row" id="sc_sbu_list" style="<?= $sbuAll ? 'opacity:.45;pointer-events:none' : '' ?>">
        <?php foreach (lk_options_or('sbu', OPS_SBUS) as $code => $lbl): ?>
          <label class="ff-check"><input type="checkbox" name="scope_sbus[]" value="<?= e($code) ?>"
            <?= in_array((string)$code, $sbuSel, true) ? 'checked' : '' ?>> <?= e($lbl) ?></label>
        <?php endforeach; ?>
      </div>
      <small class="muted">Missing one? Add it to the <a href="/lookup?key=sbu"><?= e(Tl('sbu')) ?> master</a> and it appears here.</small></div>
    <?php else: ?>
      <input type="hidden" name="scope_sbus_all" value="1">
    <?php endif; ?>
  </div>
  <script>
    // "Every office" and the individual ticks contradict each other, so one
    // greys the other out rather than letting both be set and guessing later.
    (function () {
      [['sc_off_all','sc_off_list'],['sc_sbu_all','sc_sbu_list']].forEach(function (p) {
        var a = document.getElementById(p[0]), l = document.getElementById(p[1]);
        if (!a || !l) return;
        a.addEventListener('change', function () {
          l.style.opacity = a.checked ? '.45' : '';
          l.style.pointerEvents = a.checked ? 'none' : '';
        });
      });
    })();
  </script>
</section>
  <?php endif; ?>

<section class="fs-pane" data-tab="Position &amp; pay">
  <h3 class="tab-sub" style="margin-top:0">Reporting &amp; position <span class="muted">— builds the organisation hierarchy (N+1) and drives approvals</span></h3>
  <div class="form-grid">
    <?php // Designation comes from the master so everybody's card reads the same
          // way and reports can group by it. A title genuinely not on the list can
          // be added here, and it goes into the master — not just onto this row. ?>
    <?php $desigOpts = lk_options_or('designation', DESIGNATIONS);
          $curDesig = trim((string)($user['position_title'] ?? ''));
          $known = in_array($curDesig, $desigOpts, true) || isset($desigOpts[$curDesig]); ?>
    <div class="ff"><label>Position / designation <span class="muted">— from the master</span></label>
      <select class="form-control searchable" name="position_title" id="u_desig">
        <option value="">— not set —</option>
        <?php foreach ($desigOpts as $code => $lbl): ?>
          <option value="<?= e($lbl) ?>" <?= $curDesig === $lbl ? 'selected' : '' ?>><?= e($lbl) ?></option>
        <?php endforeach; ?>
        <?php if ($curDesig !== '' && !$known): ?>
          <option value="<?= e($curDesig) ?>" selected><?= e($curDesig) ?> (not on the master)</option>
        <?php endif; ?>
        <option value="__new__">+ Add a designation not on this list…</option>
      </select>
      <input class="form-control" name="position_title_new" id="u_desig_new" style="display:none;margin-top:6px"
             placeholder="Type the new designation — it is added to the master">
      <small class="muted"><a href="/lookup?key=designation">Manage the designation master</a></small></div>
    <?php // MOD-REP (owner, 9 Nov 2026) — "Inspector – Mechanical or Electrical". The
          // discipline is the team member's trade (Masters → Trade / discipline), so
          // job matching and the team register read the same value. ?>
    <?php $discOpts = (function_exists('lk_type') && lk_type('trade') && function_exists('lk_root_values')) ? lk_root_values(lk_type('trade')['id']) : [];
          $curDisc = $user && function_exists('user_discipline_id') ? user_discipline_id($user) : 0; ?>
    <div class="ff"><label for="u_disc">Discipline <span class="muted">— e.g. Mechanical, Electrical</span></label>
      <select class="form-control searchable" name="discipline_id" id="u_disc">
        <option value="">— not set —</option>
        <?php foreach ($discOpts as $dv): ?><option value="<?= (int)$dv['id'] ?>" <?= $curDisc === (int)$dv['id'] ? 'selected' : '' ?>><?= e($dv['label']) ?></option><?php endforeach; ?>
      </select>
      <small class="muted">Shown with the designation, e.g. “Inspector — Mechanical”. It is the team member's discipline too. <a href="/lookup?key=trade">Manage the discipline list</a></small></div>

    <?php // 5.5 days is five full days plus one half day. It was mislabelled
          // "alternate Sat off", which is a different arrangement altogether and
          // not one used here. The half day is a real half day, and how long it
          // is gets typed rather than assumed to be half of a full one. ?>
    <?php $wwdCur = rtrim(rtrim((string)($user['weekly_working_days'] ?? '6'), '0'), '.') ?: '6'; ?>
    <div class="ff"><label>Working days a week</label>
      <select class="form-control" name="weekly_working_days" id="u_wwd">
        <?php foreach (['6'=>'6 days (Mon–Sat)', '5.5'=>'5.5 days (5 full + 1 half day)', '5'=>'5 days (Mon–Fri)'] as $k => $v): ?>
          <option value="<?= $k ?>" <?= $wwdCur === $k ? 'selected' : '' ?>><?= e($v) ?></option>
        <?php endforeach; ?>
      </select></div>
    <div class="ff"><label>Working hours a full day</label>
      <input class="form-control" type="number" step="0.25" min="1" max="16" name="daily_hours"
             value="<?= e((string)($user['daily_hours'] ?? '') !== '' ? $user['daily_hours'] : setting_get('daily_hours_cap', '8.5')) ?>">
      <small class="muted">Set per person. Blank falls back to the company figure in Settings
        (<?= e(setting_get('daily_hours_cap', '8.5')) ?> h). This is what utilisation and the daily cap are measured against.</small></div>
    <div class="ff" id="u_half_wrap" style="<?= $wwdCur === '5.5' ? '' : 'display:none' ?>">
      <label>Hours on the half day</label>
      <input class="form-control" type="number" step="0.25" min="0.5" max="12" name="half_day_hours"
             value="<?= e((string)($user['half_day_hours'] ?? '') !== '' ? $user['half_day_hours'] : setting_get('half_day_hours', '4')) ?>">
      <small class="muted">Not simply half of a full day — a half day here is
        <?= e(setting_get('half_day_hours', '4')) ?> hours by default. Change it per person if theirs differs.</small></div>
    <script>
      // The half-day box only means anything on a 5.5-day week.
      (function () {
        var w = document.getElementById('u_wwd'), h = document.getElementById('u_half_wrap');
        if (!w || !h) return;
        function sync() { h.style.display = w.value === '5.5' ? '' : 'none'; }
        w.addEventListener('change', sync); sync();
      })();
    </script>

    <?php // ---- What this person costs, and where that cost belongs -------
          // Two different kinds of people. An inspection engineer's cost follows
          // the work they did, day by day, and needs no percentages. Everybody
          // else has to say where their cost belongs, because no single job
          // caused it. That is the whole difference, so it is one tick box. ?>
    <?php // The month-end cost run / profitability machinery belongs to Money and
          // Operations. A company without either (e.g. a pure recruitment agency)
          // does not run it, so the whole cost-allocation block is hidden.
          if ($canSalary && (!function_exists('licence_enabled') || licence_enabled('money') || licence_enabled('operations'))): ?>
    <div class="ff-wide" style="border-top:1px solid var(--line);padding-top:14px;margin-top:6px">
      <h3 class="tab-sub" style="margin-top:0">Cost &amp; where it belongs</h3>
      <p class="sub">Used by the month-end cost run to work out profit by <?= e(Tl('sbu')) ?>, activity code and <?= e(T('boss')) ?> number. Leave the salary blank and this person is simply left out of the calculation.</p>
    </div>
    <div class="ff"><label>Cost to the company, per month (₹)</label>
      <input class="form-control" type="number" step="0.01" min="0" name="monthly_ctc" id="u_ctc"
             value="<?= e((string)($user['monthly_ctc'] ?? '')) ?>">
      <small class="muted">Everything the company pays for this person in a month, not just the take-home.</small></div>
    <div class="ff ff-check">
      <label><input type="checkbox" name="is_production" id="u_prod" value="1"
        <?= !empty($user['is_production']) ? 'checked' : '' ?>>
        This person is field / production staff — their cost follows the days they work</label>
      <small class="muted">Tick it and their cost follows the days they worked. Leave it and you set the split below.</small></div>

    <div class="ff-wide" id="u_split_wrap" style="<?= !empty($user['is_production']) ? 'display:none' : '' ?>">
      <label><?= e(TP('sbu')) ?> split for <?= e(date('F Y')) ?>
        <span class="muted">— where this person's cost belongs</span></label>
      <?php if ($splitCarried && $splitNow): ?>
        <div class="msg-info" style="margin:6px 0">Carried forward from the last month it was set. Save to make it this month's own figure, or change it first.</div>
      <?php endif; ?>
      <div class="checkgrid">
        <?php foreach ($splitSbus as $code => $label): ?>
          <div class="ff" style="margin:0">
            <label style="font-weight:normal"><?= e($label) ?></label>
            <input class="form-control split-pct" type="number" step="0.01" min="0" max="100"
                   name="sbu_pct[<?= e($code) ?>]" value="<?= e((string)($splitNow[$code] ?? '')) ?>" placeholder="0">
          </div>
        <?php endforeach; ?>
      </div>
      <p class="muted" style="margin-top:6px">Total: <strong id="u_split_total">0</strong>% — it has to come to 100.
        Equal across all of them is fine; so is 40/40/10/10. Set it fresh each month; if you do not, last month's carries forward and past months are never changed.</p>
    </div>
    <script>
      (function () {
        var prod = document.getElementById('u_prod'), wrap = document.getElementById('u_split_wrap');
        if (prod && wrap) {
          var sync = function () { wrap.style.display = prod.checked ? 'none' : ''; };
          prod.addEventListener('change', sync); sync();
        }
        var boxes = document.querySelectorAll('.split-pct'), out = document.getElementById('u_split_total');
        if (!boxes.length || !out) return;
        var tot = function () {
          var t = 0;
          Array.prototype.forEach.call(boxes, function (b) { t += parseFloat(b.value) || 0; });
          out.textContent = Math.round(t * 100) / 100;
          out.style.color = (t === 0 || Math.abs(t - 100) < 0.01) ? '' : '#b91c1c';
        };
        Array.prototype.forEach.call(boxes, function (b) { b.addEventListener('input', tot); });
        tot();
      })();
    </script>
    <?php endif; ?>

    <?php // Manager is picked from the people already on file. Their e-mail and
          // position come with them, so the same manager cannot end up recorded
          // three different ways on three different rows. ?>
    <div class="ff ff-wide"><label>Reports to <span class="muted">— pick from the people already on file</span></label>
      <select class="form-control searchable" name="reports_to_id" id="u_mgr">
        <option value="">— nobody / top of the chain —</option>
        <?php foreach (($managers ?? []) as $m): $nm = trim(($m['first_name'] ?? '') . ' ' . ($m['last_name'] ?? '')) ?: $m['username']; ?>
          <option value="<?= (int)$m['id'] ?>" data-name="<?= e($nm) ?>" data-email="<?= e($m['email'] ?? '') ?>"
                  data-pos="<?= e($m['position_title'] ?? (ORG_ROLES[$m['role']] ?? $m['role'])) ?>"
                  <?= ((int)($user['reports_to_id'] ?? 0) === (int)$m['id']) ? 'selected' : '' ?>>
            <?= e($nm) ?> · <?= e($m['position_title'] ?: (ORG_ROLES[$m['role']] ?? $m['role'])) ?><?= $m['email'] ? ' · ' . e($m['email']) : '' ?></option>
        <?php endforeach; ?>
        <option value="__new__">+ The manager is not on this list — add them…</option>
      </select></div>
  </div>

  <div class="form-grid" id="u_mgr_manual" style="<?= (int)($user['reports_to_id'] ?? 0) ? 'display:none' : '' ?>">
    <p class="muted ff-wide" style="margin:0 0 4px">A manager with no login of their own: they still appear on the chart
      and still receive approval e-mails. Saving this also adds them to the people list, so next time they are in the dropdown.</p>
    <div class="ff"><label>Manager name</label><input class="form-control" name="reports_to_name" id="u_mgr_name" value="<?= e($user['reports_to_name'] ?? '') ?>"></div>
    <div class="ff"><label>Manager position</label><input class="form-control" name="reports_to_position" id="u_mgr_pos" value="<?= e($user['reports_to_position'] ?? '') ?>"></div>
    <div class="ff"><label>Manager e-mail</label><input class="form-control" type="email" name="reports_to_email" id="u_mgr_email" value="<?= e($user['reports_to_email'] ?? '') ?>"></div>
  </div>
  <script>
    (function () {
      var d = document.getElementById('u_desig'), dn = document.getElementById('u_desig_new');
      if (d) d.addEventListener('change', function () {
        var isNew = d.value === '__new__';
        dn.style.display = isNew ? '' : 'none';
        if (isNew) dn.focus();
      });
      var m = document.getElementById('u_mgr'), box = document.getElementById('u_mgr_manual');
      function fill() {
        var o = m.options[m.selectedIndex], isNew = m.value === '__new__', picked = m.value && !isNew;
        box.style.display = picked ? 'none' : '';
        if (picked) {   // carry the manager's own details across, so one person is recorded one way
          document.getElementById('u_mgr_name').value  = o.getAttribute('data-name') || '';
          document.getElementById('u_mgr_email').value = o.getAttribute('data-email') || '';
          document.getElementById('u_mgr_pos').value   = o.getAttribute('data-pos') || '';
        } else if (isNew) {
          ['u_mgr_name','u_mgr_email','u_mgr_pos'].forEach(function (id) { document.getElementById(id).value = ''; });
          document.getElementById('u_mgr_name').focus();
        }
      }
      if (m) m.addEventListener('change', fill);
    })();
  </script>
</section>

<section class="fs-pane" data-tab="Permissions">
  <style>
    .perm-i{display:inline-block;width:18px;height:18px;line-height:18px;text-align:center;font-size:12px;
      color:var(--muted);cursor:pointer;opacity:.75;margin-left:2px}
    .perm-i:hover,.perm-i:focus{opacity:1;color:var(--accent);outline:none}
    .permgroup .chk{align-items:center}
    /* Tap-friendly help popover (works on phones, where title tooltips never show) */
    .perm-tip{position:fixed;z-index:1000;max-width:280px;background:var(--ink);color:var(--on-brand);
      padding:8px 10px;border-radius:8px;font-size:12px;line-height:1.45;
      box-shadow:0 6px 24px rgba(0,0,0,.3);display:none}
    .perm-tip.show{display:block}
  </style>
  <div style="display:flex;align-items:baseline;gap:12px;flex-wrap:wrap">
    <h3 class="tab-sub" style="margin:0">Permissions <span class="muted">— ticked = what this person can do; grouped like the menu; tap the ⓘ on any item to see what it grants and who needs it</span></h3>
    <label class="chk" style="margin-left:auto;font-weight:600"><input type="checkbox" id="perm_all_toggle"> Select <b style="margin:0 3px">everything</b> (full access)</label>
  </div>
  <?php // A per-login permission set REPLACES the role's defaults — so a save that
        //  left a box unticked can narrow an admin. This clears the override and
        //  returns the login to its ROLE's full default access (and any modules
        //  added later). The one-click recovery when access was accidentally lost. ?>
  <?php // Says, in words, whether this person follows their role or has their own
        //  access, and offers the one-click way back. Kept current as ticks and the
        //  role change (script below). The role sets come from role_perm_set(), the
        //  same function the save compares against. ?>
  <?php $rolePermSets = [];
        if (function_exists('role_perm_set')) foreach (array_keys($roleList) as $rk) $rolePermSets[$rk] = array_values(role_perm_set($rk)); ?>
  <script type="application/json" id="role_perm_sets"><?= json_encode($rolePermSets, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
  <div id="perm_status" class="note-inline" role="status" aria-live="polite"
       data-existing="<?= !empty($user['id']) ? '1' : '0' ?>"
       style="margin:10px 0 0;padding:8px 12px;border-radius:8px;border:1px solid var(--line);font-size:13px;display:none"></div>
  <?php if (!empty($globalMgr) && !empty($user['id'])): ?>
    <label class="chk" style="margin:6px 0 0;color:var(--accent);font-weight:600">
      <input type="checkbox" name="reset_perms" value="1"> ↺ Reset this login's access to its <b><?= e(ORG_ROLES[$curRole] ?? $curRole) ?></b> role default
      <span class="muted" style="font-weight:400">— clears any custom permissions; on save this login gets its full role access back</span></label>
  <?php endif; ?>
  <?php
    // Render the permissions under the same headings as the main navigation, so
    // this reads like the menu instead of one long list. Only permissions this
    // manager is allowed to grant ($allowPerms) are shown; anything a group does
    // not claim still appears, under "Other", so nothing is ever hidden.
    //
    // Each group carries a "Select all" toggle in its heading, so giving a Sales
    // manager the whole Sales module is one tick, not many.
    $navGroups = function_exists('permission_nav_groups') ? permission_nav_groups() : [];
    $shown = [];
    $hStyle = 'display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin:16px 0 6px;border-bottom:1px solid var(--line);padding-bottom:4px';
    $hLabel = 'font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:var(--muted)';
    $allStyle = 'margin-left:auto;font-size:12px;font-weight:600;color:var(--accent)';
    $renderGroup = function($gname, $pairs) use ($curPerms, $hStyle, $hLabel, $allStyle) {
        // $pairs: [key => label]
        ?>
        <div class="permgroup">
          <div style="<?= $hStyle ?>">
            <span style="<?= $hLabel ?>"><?= e($gname) ?></span>
            <?php if (count($pairs) > 1): ?>
              <label class="chk grp-all-label" style="<?= $allStyle ?>"><input type="checkbox" class="grp-all"> All of <?= e($gname) ?></label>
            <?php endif; ?>
          </div>
          <div class="checkgrid">
            <?php foreach ($pairs as $k => $lbl): $help = function_exists('perm_help') ? perm_help($k) : ''; ?>
              <label class="chk"><input type="checkbox" class="perm-box" name="permissions[]" value="<?= e($k) ?>" <?= in_array($k, $curPerms, true)?'checked':'' ?>> <?= e($lbl) ?><?php if ($help !== ''): ?> <span class="perm-i" tabindex="0" role="button" aria-label="<?= e($help) ?>" title="<?= e($help) ?>" data-help="<?= e($help) ?>">ⓘ</span><?php endif; ?></label>
            <?php endforeach; ?>
          </div>
        </div>
        <?php
    };
    //  R-20 — module access is now six verbs, not two, so rendering it as a flat
    //  list of tickboxes would have turned this screen into a wall of ~190 of
    //  them. It is drawn as the same grid the role editor uses (one shared
    //  partial, because R-14 was two permission screens drifting apart), and only
    //  the fine-grained business rights stay as a list.
    //
    //  A key used by the grid must NOT also appear in the list below it: the
    //  seven sign-off rights ARE the Approve column, and showing each twice
    //  would let one copy look ticked while the other looked clear.
    $pvHas   = fn($k) => in_array($k, $curPerms, true);
    $pvAllow = fn($k) => isset($allowPerms[$k]);
    $pvField = fn($k) => 'name="permissions[]" value="' . e($k) . '"';
    foreach ($navGroups as $gname => $keys):
        // the modules this heading owns, and every key the grid will draw for them
        $pvModules = [];
        foreach (array_keys(ACCESS_MODULES) as $m)
            if (in_array("mod.$m.view", $keys, true)) $pvModules[] = $m;
        $gridKeys = [];
        foreach ($pvModules as $m)
            foreach (access_module_verbs($m) as $v) $gridKeys[perm_verb_key($m, $v)] = true;

        $inThis = array_values(array_filter($keys,
            fn($k) => isset($allowPerms[$k]) && !isset($gridKeys[$k])));
        if (!$pvModules && !$inThis) continue;

        if ($pvModules) {
            // Only draw the grid if this manager may grant at least one cell in
            // it — a grid of nothing but padlocks tells somebody they are
            // blocked from something they were never offered.
            $anyGrantable = false;
            foreach (array_keys($gridKeys) as $k) if (isset($allowPerms[$k])) { $anyGrantable = true; break; }
            if ($anyGrantable) {
                $pvGroup = $gname;
                include __DIR__ . '/_perm_verb_grid.php';
                foreach (array_keys($gridKeys) as $k) $shown[$k] = true;
            }
        }
        if ($inThis) {
            $pairs = [];
            foreach ($inThis as $k) { $pairs[$k] = $allowPerms[$k]; $shown[$k] = true; }
            $renderGroup($pvModules ? $gname . ' — what they can do' : $gname, $pairs);
        }
    endforeach;
    $orphans = array_diff_key($allowPerms, $shown);
    if ($orphans) $renderGroup('Other', $orphans);
    include __DIR__ . '/_perm_verb_grid_assets.php';
  ?>
  <script>(function(){
    // The ⓘ explains each permission. A title tooltip only shows on hover, so on a
    // phone (no hover) tapping it did nothing — and, being inside the label, the tap
    // toggled the checkbox. This shows the text on tap/click for touch AND desktop,
    // and stops the tap from flipping the permission.
    var tip = document.createElement('div'); tip.className = 'perm-tip';
    document.body.appendChild(tip);
    function hide(){ tip.classList.remove('show'); }
    document.addEventListener('click', function(e){
      var i = e.target.closest ? e.target.closest('.perm-i') : null;
      if (!i){ hide(); return; }
      e.preventDefault(); e.stopPropagation();          // don't toggle the checkbox
      var txt = i.getAttribute('data-help') || i.getAttribute('title') || '';
      if (!txt){ hide(); return; }
      tip.textContent = txt; tip.classList.add('show');
      var r = i.getBoundingClientRect(), tw = tip.offsetWidth, th = tip.offsetHeight;
      var left = Math.min(Math.max(8, r.left), window.innerWidth - tw - 8);
      var top = r.bottom + 6; if (top + th > window.innerHeight - 8) top = r.top - th - 6;
      tip.style.left = left + 'px'; tip.style.top = Math.max(8, top) + 'px';
    });
    document.addEventListener('keydown', function(e){
      if (e.key === 'Enter' && document.activeElement && document.activeElement.classList && document.activeElement.classList.contains('perm-i'))
        document.activeElement.click();
      if (e.key === 'Escape') hide();
    });
    window.addEventListener('scroll', hide, true);
    window.addEventListener('resize', hide);
  })();</script>

</section>
</div><!-- /.form-tabs -->
  <?php // Form Designer — render any field this company added, and apply their
        // label / order / hide / required overrides to the built-in ones.
        if (function_exists('fd_extra_fields')) echo fd_extra_fields('user', $user['id'] ?? 0); ?>
  <div class="fs-actions" style="margin-top:16px;">
    <button class="btn" type="submit">Save user</button>
    <a class="btn secondary" href="/users">Cancel</a>
  </div>
</form>

<script>
(function(){
  // "Select all" for each permission group, and one master toggle for everything.
  // Purely client-side — the individual permission checkboxes are what post.
  var groups = [].slice.call(document.querySelectorAll('.permgroup'));
  var master = document.getElementById('perm_all_toggle');
  var allBoxes = [].slice.call(document.querySelectorAll('.perm-box'));

  function syncGroup(g){
    var all = g.querySelector('.grp-all');
    if (!all) return;
    var boxes = [].slice.call(g.querySelectorAll('.perm-box'));
    var on = boxes.filter(function(b){ return b.checked; }).length;
    all.checked = on === boxes.length && boxes.length > 0;
    all.indeterminate = on > 0 && on < boxes.length;
  }
  function syncMaster(){
    if (!master) return;
    var on = allBoxes.filter(function(b){ return b.checked; }).length;
    master.checked = on === allBoxes.length && allBoxes.length > 0;
    master.indeterminate = on > 0 && on < allBoxes.length;
  }

  groups.forEach(function(g){
    var all = g.querySelector('.grp-all');
    if (all) all.addEventListener('change', function(){
      g.querySelectorAll('.perm-box').forEach(function(b){ b.checked = all.checked; });
      syncMaster();
    });
    g.querySelectorAll('.perm-box').forEach(function(b){
      b.addEventListener('change', function(){ syncGroup(g); syncMaster(); });
    });
    syncGroup(g);
  });

  if (master) master.addEventListener('change', function(){
    allBoxes.forEach(function(b){ b.checked = master.checked; });
    groups.forEach(syncGroup);
    showStatus();
  });
  syncMaster();

  // ---- Follow the role ----------------------------------------------------------
  //  Ticks that equal the chosen role's set are saved as "follows the role". When
  //  the role changes, a person who was following their role moves to the new
  //  role's ticks; a person with their own access keeps theirs and is told how
  //  they differ, with one button back to the role.
  var setsEl = document.getElementById('role_perm_sets');
  var sets = {}; try { sets = JSON.parse(setsEl ? setsEl.textContent : '{}') || {}; } catch (e) { sets = {}; }
  var roleSel = document.getElementById('u_role');
  var status = document.getElementById('perm_status');
  function roleKey(){ return roleSel ? roleSel.value : ''; }
  function roleLabel(){ var o = roleSel && roleSel.options[roleSel.selectedIndex]; return o ? o.text : 'this role'; }
  function roleSet(k){ var s = sets[k]; if (!s) return null; var m = {}; s.forEach(function(p){ m[p] = 1; }); return m; }
  function diff(k){
    var s = roleSet(k); if (!s) return null;
    var more = 0, fewer = 0;
    allBoxes.forEach(function(b){ var inRole = !!s[b.value]; if (b.checked && !inRole) more++; if (!b.checked && inRole) fewer++; });
    return {more: more, fewer: fewer};
  }
  function applyRole(k){
    var s = roleSet(k); if (!s) return;
    allBoxes.forEach(function(b){ b.checked = !!s[b.value]; });
    groups.forEach(syncGroup); syncMaster(); showStatus();
  }
  function showStatus(){
    if (!status) return;
    var d = diff(roleKey());
    if (!d) { status.style.display = 'none'; return; }
    status.style.display = '';
    status.textContent = '';
    if (!allBoxes.some(function(b){ return b.checked; })) {
      status.style.borderColor = 'var(--warn)';
      status.appendChild(document.createTextNode('Nothing is ticked, so on save they get the full ' + roleLabel() + ' role\'s access. To stop someone signing in, use Deactivate instead.'));
      return;
    }
    if (!d.more && !d.fewer) {
      status.style.borderColor = 'var(--ok)';
      status.appendChild(document.createTextNode('✓ Exactly what the ' + roleLabel() + ' role gives. The person follows the role — a later change under Roles & permissions reaches them too. Change a tick only to make an exception for this one person.'));
      return;
    }
    status.style.borderColor = 'var(--warn)';
    var parts = [];
    if (d.more) parts.push(d.more + ' more');
    if (d.fewer) parts.push(d.fewer + ' fewer');
    status.appendChild(document.createTextNode('⚠ Their own access: ' + parts.join(' and ') + ' than the ' + roleLabel() + ' role gives. Changes to the role will not reach them. '));
    var btn = document.createElement('button');
    btn.type = 'button'; btn.className = 'btn secondary'; btn.style.marginLeft = '6px';
    btn.textContent = 'Use the ' + roleLabel() + ' role\'s access';
    btn.addEventListener('click', function(){ applyRole(roleKey()); });
    status.appendChild(btn);
  }
  var lastRole = roleKey();
  if (roleSel) roleSel.addEventListener('change', function(){
    var was = diff(lastRole);
    var following = was && !was.more && !was.fewer;
    if (following && sets[roleKey()]) applyRole(roleKey()); else showStatus();
    lastRole = roleKey();
  });
  allBoxes.forEach(function(b){ b.addEventListener('change', showStatus); });
  groups.forEach(function(g){ var a = g.querySelector('.grp-all'); if (a) a.addEventListener('change', showStatus); });
  showStatus();

  // R3 — a save that would take away a module the login CURRENTLY holds asks first.
  // Pre-ticking the effective set already means a no-op save preserves access; this
  // catches the deliberate untick, which is how access was lost before. Skipped when
  // "reset to role default" is on (that intentionally restores full role access).
  //  Only for someone who already exists: a new person holds nothing yet, so
  //  there is nothing to take away (and the pre-ticks are only the role's).
  if (allBoxes.length && status && status.getAttribute('data-existing') === '1'){
    var form = allBoxes[0].form;
    var heldModules = allBoxes.filter(function(b){ return b.checked && b.value.indexOf('mod.') === 0; })
                             .map(function(b){ return b.value; });
    if (form) form.addEventListener('submit', function(e){
      var reset = document.querySelector('input[name="reset_perms"]');
      if (reset && reset.checked) return;                       // reset restores everything
      var removed = allBoxes.filter(function(b){
        return !b.checked && b.value.indexOf('mod.') === 0 && heldModules.indexOf(b.value) !== -1;
      }).map(function(b){
        var l = b.closest ? b.closest('label') : null;
        return l ? l.textContent.replace(/[\sⓘⓘ]+$/,'').trim() : b.value;
      });
      if (removed.length && !window.confirm('This will remove access to: ' + removed.join(', ')
          + '.\nThe person will lose these modules. Continue?')) e.preventDefault();
    });
  }
})();
</script>

<?php
//  ACCOUNT STATUS — the lifecycle actions, on the person's own screen (R-13).
//  Deactivate, reactivate, remove the sign-in and reset two-step all existed,
//  but only as buttons on a row of the /users list. Open somebody's record to
//  look at them — which is what you do when deciding — and there was no way to
//  act on what you just read; you had to go back and find their row again. The
//  business UAT reported exactly that: "there is not option on the screen where
//  we reactivate the user".
//
//  Same endpoints, same wording, same confirmations as the list. This adds no
//  permission and no new rule: /user-retire already refuses deactivating your
//  own account and removing the last Master Admin, and the route guards itself.
if (!empty($user['id'])): $uid = (int)$user['id']; $left = function_exists('user_delete_wait') ? user_delete_wait($user) : null; ?>
<div class="panel" style="margin-top:16px">
  <div class="ctitle" style="margin-top:0"><h3 style="margin:0">Account status</h3>
    <span class="pill <?= !empty($user['is_active']) ? 'p-ok' : 'p-warn' ?>">
      <?= !empty($user['is_active']) ? 'Can sign in' : 'Cannot sign in' ?></span></div>
  <p class="muted" style="margin:6px 0 10px;font-size:13.5px">
    Switching somebody off takes away the sign-in and nothing else. Every report, voucher and
    audit entry in their name stays exactly as it is, and you can switch them back on at any time.</p>
  <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
    <?php if (!empty($user['is_active'])): ?>
      <form method="post" action="/user-retire" style="display:inline"
            onsubmit="return confirm('Deactivate <?= e($user['username'] ?? '') ?>?\n\nThey can no longer sign in. Every report, voucher and audit entry in their name stays exactly as it is, and you can switch them back on at any time.')">
        <input type="hidden" name="_do" value="deactivate"><input type="hidden" name="id" value="<?= $uid ?>">
        <button class="btn secondary" type="submit">Deactivate</button>
      </form>
    <?php else: ?>
      <form method="post" action="/user-retire" style="display:inline">
        <input type="hidden" name="_do" value="reactivate"><input type="hidden" name="id" value="<?= $uid ?>">
        <button class="btn" type="submit">Reactivate</button>
      </form>
      <?php if ($left !== null && (int)$left === 0): ?>
        <form method="post" action="/user-retire" style="display:inline"
              onsubmit="return confirm('Remove the sign-in for <?= e($user['username'] ?? '') ?>?\n\nOnly the login goes. Their reports, vouchers and audit trail stay — those are records this company has to keep. This cannot be undone.')">
          <input type="hidden" name="_do" value="delete"><input type="hidden" name="id" value="<?= $uid ?>">
          <button class="btn secondary" type="submit">Remove sign-in</button>
        </form>
      <?php elseif ($left !== null): ?>
        <span class="muted" style="font-size:12.5px">Removable in <?= (int)$left ?> day(s) — an account is kept for
          <?= (int)(function_exists('user_retire_days') ? user_retire_days() : 0) ?> days after it is switched off,
          so anything raised about their work can still be traced to them.</span>
      <?php endif; ?>
    <?php endif; ?>
    <?php if (!empty($user['totp_enabled']) && (is_master() || can('users.manage.global'))): ?>
      <form method="post" action="/user-2fa-reset" style="display:inline"
            onsubmit="return confirm('Clear two-step sign-in for <?= e($user['username'] ?? '') ?>? Do this only when you are sure who you are speaking to — it removes a lock on their account.')">
        <input type="hidden" name="id" value="<?= $uid ?>">
        <button class="btn secondary" type="submit">Reset two-step</button>
      </form>
    <?php endif; ?>
    <a class="btn secondary" href="/users">All people</a>
  </div>
</div>
<?php endif; ?>
