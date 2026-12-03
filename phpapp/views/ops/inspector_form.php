<?php
  //  EDIT means "this row exists", not "$ins is truthy". When the add is
  //  refused as a possible duplicate the form is re-rendered with the values
  //  just typed, so $ins is populated but has no id — and the old truthiness
  //  test would have posted it to /m/inspectors/edit?id=0.
  $isEdit = !empty($ins['id']);
  $dupWarn = trim((string)($dupWarn ?? ''));
  $selSbus = ($ins && !empty($ins['sbus'])) ? explode(',', $ins['sbus']) : [];
  $selSkills = ($ins && !empty($ins['skill_ids'])) ? explode(',', $ins['skill_ids']) : [];
  $curTrade = $ins['trade_id'] ?? '';
  $trades = lk_type('trade') ? lk_root_values(lk_type('trade')['id']) : [];
?>
<div class="master-head">
  <div><h1><?= $isEdit ? 'Edit — ' . e($ins['name']) : 'Add ' . Tl('engineer') ?></h1></div>
  <div style="display:flex;gap:8px">
    <?php if ($isEdit && function_exists('iddoc_can_view') && iddoc_can_view()): ?>
      <a class="btn secondary" href="/identity?i=<?= (int)$ins['id'] ?>">Documents &amp; KYC →</a>
    <?php endif; ?>
    <a class="btn secondary" href="/m/inspectors">← Back to <?= e(THP('engineer')) ?></a>
  </div>
</div>

<div data-tabs data-tabs-key="inspector">
<form method="post" action="/m/inspectors/<?= $isEdit ? 'edit?id=' . (int)$ins['id'] : 'new' ?>" class="panel" data-tab="Details" enctype="multipart/form-data">
  <?php //  R20 — the SAME refusal the hiring path and the user form already give.
        //  Acknowledging is NOT merging (owner decision): the tick records that a
        //  human looked at the match and chose to proceed, and the second record
        //  is marked so the e-mail key lets it through deliberately. ?>
  <?php //  B4 — the chain, read backwards. The candidate screen has always said
      //  "this candidate is now Team Member #12"; from HERE there was nothing,
      //  so you could not tell whether somebody arrived through recruitment or
      //  was added by hand, nor which requirement they were hired against.
      //  Nothing new is stored — candidates.inspector_id is simply read the
      //  other way round. Silent when there is no recruitment behind them.
      if ($isEdit && function_exists('workforce_origin')):
        $wo = workforce_origin((int) $ins['id']);
        if ($wo): $wc = $wo['candidate']; $wr = $wo['requisition']; ?>
  <div class="panel" style="border-left:3px solid var(--focus);padding:10px 14px;margin-bottom:14px">
    Hired through recruitment as candidate
    <a href="/candidate?id=<?= (int) $wc['id'] ?>"><strong><?= e($wc['cand_code'] ?: ('#' . (int) $wc['id'])) ?></strong></a><?php
      if ($wr): ?>, recruited for
      <a href="/requisition?id=<?= (int) $wr['id'] ?>"><strong><?= e($wr['req_code']) ?></strong></a><?php
      endif; ?>.
    <span class="muted"><?= trim((string) ($wc['joined_at'] ?? '')) !== ''
        ? 'Joined on ' . e(substr((string) $wc['joined_at'], 0, 10)) . '.'
        : 'No joining date recorded yet — accepted is not the same as joined, so they are not yet available for scheduling or allocation.' ?></span>
  </div>
<?php endif; endif; ?>

<?php if ($dupWarn !== ''): ?>
    <div class="msg msg-warning" style="margin:0 0 14px">
      <div style="font-weight:700;margin-bottom:4px">This person may already be on your team</div>
      <div><?= e($dupWarn) ?></div>
      <label style="display:flex;align-items:flex-start;gap:9px;margin-top:11px;min-height:44px;cursor:pointer">
        <input type="checkbox" name="dup_ack" value="1" style="width:20px;height:20px;margin-top:2px">
        <span>I have checked the team register — this is a different person, or a
              second engagement of the same person. Add them anyway.</span>
      </label>
    </div>
  <?php endif; ?>
  <?php //  B6 — progressive disclosure. NOTHING IS REMOVED: the fields that used
        //  to follow this block moved into the same fold component (details.fold)
        //  that 46 other views already use. Adding a team member went from 33
        //  boxes in one column to 13, and every other field is one click away.
        //  Folding is display only — a folded field stays in the DOM, still
        //  posts its value, and is still checked by the server. If one ever
        //  fails validation, app.js opens its fold rather than ringing it red
        //  where nobody can see it. ?>
  <div class="form-grid">
    <div class="ff"><label>First name *</label><input class="form-control" name="first_name" required value="<?= e($ins['first_name'] ?? '') ?>"></div>
    <div class="ff"><label>Middle name</label><input class="form-control" name="middle_name" value="<?= e($ins['middle_name'] ?? '') ?>"></div>
    <div class="ff"><label>Last name</label><input class="form-control" name="last_name" value="<?= e($ins['last_name'] ?? '') ?>"></div>
    <div class="ff"><label>Employee code</label><input class="form-control" id="emp_code" name="emp_code" value="<?= e($ins['emp_code'] ?? '') ?>" placeholder="auto">
      <small class="muted" id="emp_code_hint"><?= $isEdit ? 'Leave as-is to keep this code.' : 'Leave blank to auto-generate. Sub-contractors get <b>SC-###</b>, freelancers <b>FL-###</b>, staff <b>EMP##</b>.' ?></small></div>
    <div class="ff"><label>Email</label><input class="form-control" name="email" value="<?= e($ins['email'] ?? '') ?>"></div>
    <div class="ff"><label>Mobile</label><input class="form-control" name="mobile" value="<?= e($ins['mobile'] ?? '') ?>"></div>
    <div class="ff"><label>Designation</label>
      <select class="form-control searchable" name="designation"><option value="">—</option>
        <?php foreach (lk_options_or('designation', DESIGNATIONS) as $k=>$v): ?><option value="<?= e($k) ?>" <?= (($ins['designation'] ?? '')===$k)?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?>
      </select></div>
    <div class="ff"><label>Engineer type</label>
      <select class="form-control" name="staff_kind"><?php foreach (['ASSET'=>'Own employee','FREELANCER'=>'Freelancer','SUBCON'=>'Sub-contractor'] as $k=>$v): ?><option value="<?= $k ?>" <?= (($ins['staff_kind'] ?? 'ASSET')===$k)?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
    <?php // Where this person sits for deputation. A FIELD inspector goes to site
          // and is ranked to the top of every allocate list; a coordinator or
          // office person can still be deputed but sits below the field inspectors. ?>
    <div class="ff"><label>Team <span class="muted">— where they sit for site work</span></label>
      <select class="form-control" name="team_role">
        <?php foreach (['FIELD'=>'Field '.Tl('engineer').' — goes to site (top of the allocate list)','COORD'=>'Coordinator / office-based — deputable, listed below field '.Tlp('engineer'),'OFFICE'=>'Back office — deputable, listed last','NOSITE'=>'Back office — never sent to site (not on the allocate list)'] as $k=>$v): ?>
          <option value="<?= $k ?>" <?= ((string)($ins['team_role'] ?? 'FIELD')===$k)?'selected':'' ?>><?= e($v) ?></option>
        <?php endforeach; ?>
      </select>
      <?php //  B4 — pair 4 of the confusion audit: "workforce vs inspector". The
            //  rule is Q32 Model D §10 and it lived only in the code. This is
            //  the field the rule is ABOUT, so it is where the sentence belongs. ?>
      <small class="muted" style="display:block;margin-top:4px">Everyone here is
        <?= e(function_exists('Tl') ? Tl('workforce') : 'workforce') ?>. Choosing
        <b>Field</b> is what also makes somebody an
        <?= e(function_exists('Tl') ? Tl('inspector') : 'inspector') ?> — the ones who can be sent to site.</small></div>
    <div class="ff"><label>Trade / discipline</label>
      <select class="form-control searchable" id="trade_sel" name="trade_id"><option value="">—</option>
        <?php foreach ($trades as $t): ?><option value="<?= (int)$t['id'] ?>" <?= (string)$curTrade===(string)$t['id']?'selected':'' ?>><?= e($t['label']) ?></option><?php endforeach; ?>
      </select><small class="muted">Manage under <a href="/lookup?key=trade">Trade</a> / <a href="/lookup?key=skill">Skill</a>.</small></div>
    <div class="ff"><label>Status</label>
      <?php // Gate 5 — the option list IS the workforce vocabulary (wf_statuses()).
            // A <select> whose options omit the row's current value renders with
            // the first option pre-selected, so editing a joining-pending person's
            // phone number and pressing Save would silently have put them on the
            // roster weeks before their start date. ?>
      <select class="form-control" name="status"><?php foreach (wf_statuses() as $k=>$v): ?><option value="<?= $k ?>" <?= (($ins['status'] ?? 'ACTIVE')===$k)?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?></select>
      <?php if (($ins['status'] ?? '') === WF_ST_JOINING): ?><small class="muted">They become <b>Active</b> automatically when their joining is recorded on their candidate record.</small><?php endif; ?></div>

    <?php // Document checklist (gap 3) — presence-only, so it shows here without
          //   the identity-document permission. What is missing is one click from
          //   being filed. Only meaningful once the person exists. ?>
    <?php if ($isEdit && !empty($personDocs) && (int)$personDocs['total'] > 0): $pd = $personDocs; ?>
    <div class="ff ff-wide"><label>Document checklist
        <span class="muted">— <?= (int)$pd['have'] ?>/<?= (int)$pd['total'] ?> on file<?= $pd['complete'] ? ', complete' : '' ?></span></label>
      <div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:2px">
        <?php foreach ($pd['rows'] as $r): ?>
          <span class="pill <?= $r['ok'] ? 'p-ok' : 'p-warn' ?>"><?= $r['ok'] ? '✓' : '✗' ?> <?= e($r['label']) ?></span>
        <?php endforeach; ?>
      </div>
      <small class="muted"><?= $pd['complete'] ? 'All required documents are on file.' : ((int)$pd['need'] . ' missing.') ?>
        <?php if (function_exists('iddoc_can_view') && iddoc_can_view()): ?><a href="/identity?i=<?= (int)$ins['id'] ?>">File documents →</a><?php endif; ?></small></div>
    <?php endif; ?>

    <?php // Assets issued to this person (stamps, safety gear, devices…). ?>
    <?php if ($isEdit && !empty($personAssets)): $pa = $personAssets; ?>
    <div class="ff ff-wide"><label>Assets issued
        <span class="muted">— <?= (int)$pa['out'] ?> currently held<?= $pa['noack'] ? ', '.(int)$pa['noack'].' not acknowledged' : '' ?></span></label>
      <div>
        <?php if ((int)$pa['out'] === 0): ?><span class="muted">Nothing issued yet.</span>
        <?php else: // Gate 5 — only a LEAVER owes their kit back. A joiner who has
                    // been given a laptop before their first day holds it quite
                    // legitimately and must not be chased for it.
                    $left = wf_has_left($ins['status'] ?? ''); ?>
          <span class="pill <?= $left ? 'p-bad' : 'p-ok' ?>"><?= (int)$pa['out'] ?> in hand<?= $left ? ' — not returned' : '' ?></span>
          <?php if ($left): ?> <span class="pill p-bad">🚪 this person has left — collect their kit</span><?php endif; ?>
          <?php if ($pa['noack']): ?> <span class="pill p-warn"><?= (int)$pa['noack'] ?> awaiting sign-off</span><?php endif; ?>
        <?php endif; ?>
      </div>
      <?php if (function_exists('asset_can_view') && asset_can_view()): ?><small class="muted"><a href="/asset-register?person=<?= (int)$ins['id'] ?>">Issue / return assets →</a></small><?php endif; ?></div>
    <?php endif; ?>
  </div>
  <details class="fold" style="margin-top:12px">
    <summary><b>Skills and <?= e(TP("sbu")) ?></b> <span class="sub">— what they are qualified for, and whose cost they sit against</span></summary>
    <div class="fold-body"><div class="form-grid">
    <div class="ff ff-wide"><label><?= e(TP("sbu")) ?> (multi — monthly cost is distributed across these)</label>
      <div class="checkgrid">
        <?php foreach (lk_options_or('sbu', OPS_SBUS) as $k=>$v): ?>
          <label class="chk"><input type="checkbox" name="sbus[]" value="<?= e($k) ?>" <?= in_array($k, $selSbus, true)?'checked':'' ?>> <?= e($v) ?></label>
        <?php endforeach; ?>
      </div></div>
    <div class="ff ff-wide"><label>Skills (from the chosen trade)</label>
      <div class="skill-box" id="skills_box"><span class="muted">Pick a trade to see its skills.</span></div>
      <small class="muted">Skills come from the Trade you select. Add more under <a href="/lookup?key=skill">Skill</a>.</small></div>
    </div></div>
  </details>
  <details class="fold" style="margin-top:12px">
    <summary><b>Agency, posting and reporting line</b> <span class="sub">— leave these as they are for an own employee at the default office</span></summary>
    <div class="fold-body"><div class="form-grid">
    <?php // The sub-contracting / manpower agency this person is engaged through.
          //   A real link to the Agencies master (not a typed name), so a freelancer
          //   sits under an agency and the roster can group by it. Left "none" for
          //   an own employee. ?>
    <div class="ff"><label>Engaged via agency <span class="muted">— for a freelancer / sub-contractor</span></label>
      <select class="form-control searchable" name="agency_id">
        <option value="">— none / own employee —</option>
        <?php foreach (($agencies ?? []) as $ag): ?>
          <option value="<?= (int)$ag['id'] ?>" <?= ((int)($ins['agency_id'] ?? 0)===(int)$ag['id'])?'selected':'' ?>><?= e($ag['name']) ?><?= !empty($ag['agency_type']) ? ' ('.e($ag['agency_type']).')' : '' ?></option>
        <?php endforeach; ?>
      </select>
      <small class="muted">Add or edit agencies under <a href="/m/agencies" target="_blank">Masters → Agencies</a>.</small></div>
    <div class="ff"><label>Posted office <span class="muted">— shows on that office's availability board</span></label>
      <select class="form-control searchable" name="home_office_id"><option value="">—</option>
        <?php foreach (($offices ?? []) as $o): ?><option value="<?= (int)$o['id'] ?>" <?= ((int)($ins['home_office_id'] ?? 0)===(int)$o['id'])?'selected':'' ?>><?= e($o['name']) ?></option><?php endforeach; ?>
      </select></div>
    <div class="ff"><label>Weekly working days <span class="muted">— or leave at 6 to inherit the designation/office norm</span></label>
      <select class="form-control" name="weekly_working_days"><?php foreach (['6'=>'6 days (Mon–Sat) / inherit norm','5.5'=>'5.5 days (alternate Sat off)','5'=>'5 days (Mon–Fri)'] as $k=>$v): ?><option value="<?= $k ?>" <?= ((string)($ins['weekly_working_days'] ?? '6')===$k)?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
    <div class="ff"><label>Reporting manager <span class="muted">— for approvals & hierarchy</span></label>
      <select class="form-control searchable" name="reports_to_id"><option value="">—</option>
        <?php foreach (($managers ?? []) as $m): $nm=trim(($m['first_name']??'').' '.($m['last_name']??'')) ?: $m['username']; ?><option value="<?= (int)$m['id'] ?>" <?= ((int)($ins['reports_to_id'] ?? 0)===(int)$m['id'])?'selected':'' ?>><?= e($nm) ?> · <?= e(ORG_ROLES[$m['role']] ?? $m['role']) ?></option><?php endforeach; ?>
      </select></div>
    </div></div>
  </details>
  <?php if (can_see_salary()): ?>
  <details class="fold" style="margin-top:12px">
    <summary><b>Cost</b> <span class="sub">— annual CTC and any agency fee — only people with pay access see this</span></summary>
    <div class="fold-body"><div class="form-grid">
    <div class="ff"><label>Annual CTC (<?= e(cur_sym()) ?>) <span class="muted">— cost split across <?= e(Tlp("sbu")) ?></span></label><input class="form-control" type="number" step="0.01" name="salary_ctc" value="<?= e($ins['salary_ctc'] ?? '') ?>"></div>
    <div class="ff"><label>Agency hiring cost (<?= e(cur_sym()) ?>/yr) <span class="muted">— extra cost paid to the agency</span></label><input class="form-control" type="number" step="0.01" name="agency_cost" value="<?= e($ins['agency_cost'] ?? '') ?>"></div>
    </div></div>
  </details>
  <?php endif; ?>

  <?php if (!$isEdit): // §WO-7 — attach a first certificate (with its scan) right while adding ?>
  <details class="fold" style="margin-top:12px">
    <summary><b>First certificate</b> <span class="sub">— optional; you can add certificates after saving</span></summary>
    <div class="fold-body"><div class="form-grid">
      <div class="ff"><label>Certificate name</label><input class="form-control" name="cert_name" placeholder="e.g. CSWIP 3.1"></div>
      <div class="ff"><label>Number</label><input class="form-control" name="cert_number"></div>
      <div class="ff"><label>Valid from</label><input class="form-control" type="date" name="cert_valid_from"></div>
      <div class="ff"><label>Valid to</label><input class="form-control" type="date" name="cert_valid_to"></div>
      <div class="ff"><label>Certificate file <span class="muted">(PDF / image)</span></label><input class="form-control" type="file" name="cert_file" accept="application/pdf,image/*"></div>
      <div class="ff" style="align-self:end"><label class="chk"><input type="checkbox" name="cert_mandatory" value="1"> Required for work</label></div>
    </div>
    <small class="muted">The system warns the <?= e(Tl('engineer')) ?> and the QA/QC nominee a month before the "valid to" date.</small>
    </div>
  </details>
  <?php endif; ?>

  <?php // Form Designer — render any field this company added, and apply their
        // label / order / hide / required overrides to the built-in ones.
        if (function_exists('fd_extra_fields')) echo fd_extra_fields('inspector', $ins['id'] ?? 0); ?>
  <div style="margin-top:16px;">
    <button class="btn" type="submit"><?= $isEdit ? 'Save ' . Tl('engineer') : 'Add ' . Tl('engineer') ?></button>
    <a class="btn secondary" href="/m/inspectors">Cancel</a>
  </div>
</form>

<?php if ($isEdit): ?>
<div class="panel" data-tab="Signature">
  <h3 class="tab-sub" style="margin-top:0">Digital signature <span class="muted">— added automatically to this <?= e(Tl('engineer')) ?>'s reports (IDEMS)</span></h3>
  <?php if (!empty($ins['signature'])): ?><div style="margin-bottom:8px"><img src="<?= e($ins['signature']) ?>" alt="signature" style="max-width:240px;border:1px solid var(--line);border-radius:8px;background:var(--card)"></div><?php endif; ?>
  <form method="post" action="/m/inspectors/edit?id=<?= (int)$ins['id'] ?>" enctype="multipart/form-data">
    <input type="hidden" name="_do" value="signature">
    <canvas id="inspSig" width="420" height="130" style="border:1px solid var(--line);border-radius:8px;background:var(--card);touch-action:none;max-width:100%"></canvas>
    <input type="hidden" name="signature" id="inspSigV">
    <div style="margin:6px 0;display:flex;gap:6px;align-items:center"><button type="button" class="btn small secondary" onclick="inspSigClear()">Clear</button>
      <span class="muted">or upload:</span> <input type="file" name="sigfile" accept="image/*"></div>
    <button class="btn small" type="submit">Save signature</button>
    <?php if (!empty($ins['signature'])): ?><button class="btn small secondary" type="submit" name="_clear" value="1">Remove</button><?php endif; ?>
  </form>
  <script>(function(){var c=document.getElementById('inspSig'),x=c.getContext('2d'),d=false,dy=false;x.lineWidth=2.2;x.lineCap='round';function p(e){var r=c.getBoundingClientRect();var t=e.touches?e.touches[0]:e;return{x:(t.clientX-r.left)*(c.width/r.width),y:(t.clientY-r.top)*(c.height/r.height)};}function s(e){d=true;var q=p(e);x.beginPath();x.moveTo(q.x,q.y);e.preventDefault();}function m(e){if(!d)return;var q=p(e);x.lineTo(q.x,q.y);x.stroke();dy=true;e.preventDefault();}function en(){d=false;if(dy)document.getElementById('inspSigV').value=c.toDataURL('image/png');}c.addEventListener('mousedown',s);c.addEventListener('mousemove',m);window.addEventListener('mouseup',en);c.addEventListener('touchstart',s);c.addEventListener('touchmove',m);c.addEventListener('touchend',en);window.inspSigClear=function(){x.clearRect(0,0,c.width,c.height);document.getElementById('inspSigV').value='';};})();</script>
</div>

<?php if ($isEdit): ?>
<div class="panel" id="certs" data-tab="Certificates">
  <h3 class="tab-sub" style="margin-top:0">Certifications &amp; validity</h3>
  <p class="sub">The system e-mails the <?= e(Tl('engineer')) ?> and the QA/QC nominee when a certificate is within a month of expiry. Once the hard copy is received, update the validity date here.
    Tick <strong>Required</strong> on the ones this person may not work without<?php if (function_exists('accredited_pack_on') && accredited_pack_on()): ?> — <?= e(accreditation_ref('competence')) ?><?php endif; ?>. A required certificate that has lapsed
    <strong>stops them being allocated</strong>; a manager can still allow it, but must say why, and the reason is kept on the <?= e(Tl('job')) ?>.</p>
  <table class="grid">
    <tr><th>Certificate</th><th>Number</th><th>Valid from</th><th>Valid to</th><th>File</th><th>Status</th><th>Required?</th><th>Actions</th></tr>
    <?php foreach ($certs as $c): $days = $c['valid_to'] ? (int)round((strtotime($c['valid_to']) - time())/86400) : null; ?>
    <tr>
      <td><strong><?= e($c['name']) ?></strong></td>
      <td><?= e($c['number'] ?: '—') ?></td>
      <td><?= e(($c['valid_from'] ?? '') ?: ($c['issued_date'] ?: '—')) ?></td>
      <td><?= e($c['valid_to'] ?: '—') ?></td>
      <td><?= trim((string)($c['file_name'] ?? '')) !== '' ? '<a href="/m/inspectors/cert-file?id=' . (int)$c['id'] . '" target="_blank" rel="noopener">view</a>' : '<span class="muted">—</span>' ?></td>
      <td><?php if ($days===null): ?>—<?php elseif ($days<0): ?><span class="badge RED">Expired</span><?php elseif ($days<=30): ?><span class="badge AMBER"><?= $days ?>d left</span><?php else: ?><span class="badge GREEN">Valid</span><?php endif; ?></td>
      <td><?= !empty($c['is_mandatory'])
            ? '<span class="pill ' . ($days !== null && $days < 0 ? 'p-bad' : 'p-info') . '">required</span>'
            : '<span class="muted">optional</span>' ?></td>
      <td class="row-actions">
        <form method="post" action="/m/inspectors/edit?id=<?= (int)$ins['id'] ?>" enctype="multipart/form-data" style="display:flex;gap:4px;align-items:center;flex-wrap:wrap">
          <input type="hidden" name="_do" value="cert_update"><input type="hidden" name="cert_id" value="<?= (int)$c['id'] ?>">
          <input class="form-control" style="width:100px" name="cert_number" value="<?= e($c['number']) ?>" placeholder="No.">
          <input class="form-control" style="width:140px" type="date" name="cert_valid_from" value="<?= e($c['valid_from'] ?? '') ?>" title="Valid from">
          <input class="form-control" style="width:140px" type="date" name="cert_valid_to" value="<?= e($c['valid_to']) ?>" title="Valid to">
          <input class="form-control" style="width:150px" type="file" name="cert_file" accept="application/pdf,image/*" title="Replace file">
          <label class="chk" style="white-space:nowrap"><input type="checkbox" name="cert_mandatory" value="1" <?= !empty($c['is_mandatory'])?'checked':'' ?>> Required</label>
          <button class="btn small" type="submit">Update</button>
        </form>
        <form method="post" action="/m/inspectors/edit?id=<?= (int)$ins['id'] ?>" onsubmit="return confirm('Remove this certificate?')">
          <input type="hidden" name="_do" value="cert_del"><input type="hidden" name="cert_id" value="<?= (int)$c['id'] ?>">
          <button class="btn small danger" type="submit">Delete</button>
        </form>
      </td>
    </tr>
    <?php endforeach; ?>
    <?php if (!$certs): ?><tr><td colspan="8">No certificates recorded.</td></tr><?php endif; ?>
  </table>
  <h3 class="tab-sub">Add a certificate</h3>
  <form method="post" action="/m/inspectors/edit?id=<?= (int)$ins['id'] ?>" class="inline-add" enctype="multipart/form-data">
    <input type="hidden" name="_do" value="cert_add">
    <div class="ff"><label>Certificate name *</label><input class="form-control" name="cert_name" required placeholder="e.g. CSWIP 3.1"></div>
    <div class="ff"><label>Number</label><input class="form-control" name="cert_number"></div>
    <div class="ff"><label>Valid from</label><input class="form-control" type="date" name="cert_valid_from"></div>
    <div class="ff"><label>Valid to</label><input class="form-control" type="date" name="cert_valid_to"></div>
    <div class="ff"><label>Certificate file <span class="muted">(PDF / image)</span></label><input class="form-control" type="file" name="cert_file" accept="application/pdf,image/*"></div>
    <div class="ff"><label>Required for work?</label>
      <label class="chk"><input type="checkbox" name="cert_mandatory" value="1"> They may not be allocated without it</label></div>
    <button class="btn small" type="submit">Add certificate</button>
  </form>
</div>
<?php endif; ?>
<?php endif; ?>

<?php if ($isEdit && is_master()): ?>
<div class="panel" data-tab="Expenses" id="expenses" style="border:1px solid var(--warn-line);background:var(--panel)">
  <h3 class="tab-sub" style="margin-top:0">Expenses <span class="muted">— Master Admin only. Not visible to anyone else.</span></h3>
  <?php // Expense setup (owner, 18 Nov 2026): the BAND is the company's policy and
        // nobody changes it on a person; his own top-up is a PERSONAL allowance,
        // always added on top of the band. A person with no band (and no role
        // band) keeps the old per-person rates below, unchanged. ?>
  <?php $bandsList = function_exists('exp_bands') ? exp_bands(true) : [];
        [$effBand, $bandFrom] = function_exists('exp_band_of') ? exp_band_of((int)$ins['id']) : [0, ''];
        $myBand = (int)($ins['band_id'] ?? 0);
        $roleBand = 0; if (function_exists('exp_person_role')) { $rk = exp_person_role((int)$ins['id']); $roleBand = (int)(exp_role_bands()[$rk] ?? 0); }
        $roleBandName = $roleBand ? (string)ops_val("SELECT name FROM expense_bands WHERE id=?", [$roleBand]) : '';
        $persHeads = ops_all("SELECT * FROM expense_heads WHERE COALESCE(personal,0)=1 ORDER BY sort_order, id") ?: [];
        $follow = $effBand ? 'Follows band' : 'Standard'; ?>
  <form method="post" action="/m/inspectors/edit?id=<?= (int)$ins['id'] ?>">
    <input type="hidden" name="_do" value="allow_save">
    <div class="form-grid" style="margin-bottom:6px">
      <div class="ff"><label>Band (company policy)</label>
        <select class="form-control" name="band_id"><option value=""><?= $roleBandName !== '' ? '— ' . e($roleBandName) . ' (from role) —' : '— no band —' ?></option>
          <?php foreach ($bandsList as $bd): ?><option value="<?= (int)$bd['id'] ?>" <?= $myBand === (int)$bd['id'] ? 'selected' : '' ?>><?= e($bd['name']) ?></option><?php endforeach; ?></select>
        <small class="muted"><a href="/voucher-rules?tab=bands<?= $effBand ? '&amp;band=' . (int)$effBand : '' ?>">See or change the bands</a></small></div>
      <div class="ff"><label>Changes apply from</label><input class="form-control" type="date" name="allow_from" value="<?= e(date('Y-m-d')) ?>" required>
        <small class="muted">Older claims keep the amounts of their day.</small></div>
    </div>
    <?php if ($effBand): $sum = exp_band_summary($effBand); ?>
      <p class="sub" style="margin:4px 0 12px">Policy for this band: <?= $sum ? e(implode(' · ', $sum)) : '<span class="muted">nothing set yet</span>' ?>. The same for everyone in the band.</p>
    <?php endif; ?>

    <h4 class="tab-sub" style="margin-top:10px">Personal allowances (only for <?= e($ins['name']) ?>)</h4>
    <p class="muted" style="margin:0 0 8px;font-size:13px">His own top-up, e.g. a site allowance to adjust his pay. Always <strong>added on top</strong> of his band; it never changes the band.</p>
    <?php if (!$persHeads): ?>
      <p class="muted">No personal allowance type yet. Add one in <a href="/voucher-rules?tab=types&amp;add=1">Expense setup → Expense types</a> (tick "Personal allowance").</p>
    <?php else: ?>
    <table class="grid">
      <tr><th>On</th><th>Allowance</th><th>Amount (<?= e(cur_sym()) ?>)</th><th>Paid for</th><th>From</th></tr>
      <?php foreach ($persHeads as $h): $cur = exp_ent_latest('person', (int)$ins['id'], 'HEAD', $h['code'], date('Y-m-d')); $on = $cur && (int)$cur['allowed'] === 1; ?>
      <tr><td><input type="checkbox" name="pa_on[<?= e($h['code']) ?>]" value="1" <?= $on ? 'checked' : '' ?> aria-label="<?= e($h['label']) ?> on" style="width:22px;height:22px"></td>
        <td><strong><?= e($h['label']) ?></strong><?= (int)$h['active'] ? '' : ' <span class="muted">· type off</span>' ?></td>
        <td><input class="form-control" style="width:130px" type="number" step="0.01" min="0" name="pa_amt[<?= e($h['code']) ?>]" value="<?= e($on ? rtrim(rtrim(number_format((float)$cur['rate_override'], 2, '.', ''), '0'), '.') : '') ?>" placeholder="__"></td>
        <td class="muted"><?= exp_kind($h) === 'MONTHLY' ? 'once a month' : 'each site day' ?></td>
        <td class="muted"><?= $on ? e(($cur['effective_from'] ?? '') !== '' ? fdate($cur['effective_from']) : 'the start') : '—' ?></td></tr>
      <?php endforeach; ?>
    </table>
    <?php endif; ?>

    <?php if (!$effBand): ?>
    <details style="margin-top:14px"><summary class="btn secondary" style="display:inline-flex">No band: this person's own rates (the old way)</summary>
    <input type="hidden" name="legacy" value="1">
    <p class="muted" style="font-size:13px">Used only while he has no band. Give him a band (or his role a default band) and the band decides instead.</p>
    <h4 class="tab-sub" style="margin-top:6px">Travel modes (per-km)</h4>
    <table class="grid">
      <tr><th>Allowed</th><th>Mode</th><th>Basis</th><th>Default</th><th>This <?= e(Tl('engineer')) ?>'s rate (<?= e(cur_sym()) ?>/km)</th></tr>
      <?php foreach ($travelModes as $m): $a = $allowMap['MODE'][$m['code']] ?? null; $av = $a ? (int)$a['allowed'] : -1; ?>
      <tr>
        <td><select class="form-control" style="width:140px" name="allow_mode[<?= e($m['code']) ?>]" aria-label="<?= e($m['label']) ?> allowed">
          <option value=""><?= e($follow) ?></option><option value="1" <?= $av === 1 ? 'selected' : '' ?>>Yes, his own</option><option value="0" <?= $av === 0 ? 'selected' : '' ?>>No</option></select></td>
        <td><strong><?= e($m['label']) ?></strong> <span class="muted">(<?= e($m['code']) ?>)</span></td>
        <td><?= e(lk_options_or('travel_basis', TRAVEL_BASIS)[$m['basis']] ?? $m['basis']) ?></td>
        <td><?= $m['basis']==='PER_KM' ? cur_sym().e($m['default_rate']).'/km' : '—' ?></td>
        <td><?php if ($m['basis']==='PER_KM'): ?><input class="form-control" style="width:130px" type="number" step="0.01" name="mode_rate[<?= e($m['code']) ?>]" value="<?= e($a['rate'] ?? '') ?>" placeholder="<?= e($m['default_rate']) ?>"><?php else: ?><span class="muted">actual bill</span><?php endif; ?></td>
      </tr>
      <?php endforeach; ?>
    </table>

    <h4 class="tab-sub" style="margin-top:14px">Expense heads</h4>
    <table class="grid">
      <tr><th>Allowed</th><th>Head</th><th>Type</th><th>His own amount/rate (<?= e(cur_sym()) ?>)</th><th>His own limit (<?= e(cur_sym()) ?>)</th></tr>
      <?php foreach ($expHeads as $h): if (function_exists('exp_is_personal') && exp_is_personal($h)) continue; $a = $allowMap['HEAD'][$h['code']] ?? null; $av = $a ? (int)$a['allowed'] : -1;
            $hk = function_exists('exp_kind') ? exp_kind($h) : $h['head_type']; ?>
      <tr>
        <td><select class="form-control" style="width:140px" name="allow_head[<?= e($h['code']) ?>]" aria-label="<?= e($h['label']) ?> allowed">
          <option value=""><?= e($follow) ?></option><option value="1" <?= $av === 1 ? 'selected' : '' ?>>Yes, his own</option><option value="0" <?= $av === 0 ? 'selected' : '' ?>>No</option></select></td>
        <td><strong><?= e($h['label']) ?></strong> <span class="muted">(<?= e($h['code']) ?>)</span></td>
        <td><?= e(function_exists('exp_kind_label') ? exp_kind_label($h) : (EXP_HEAD_TYPES[$h['head_type']] ?? $h['head_type'])) ?></td>
        <td><?php if (!in_array($hk, ['BILL', 'NOBILL'], true)): ?><input class="form-control" style="width:130px" type="number" step="0.01" min="0" name="head_rate[<?= e($h['code']) ?>]" value="<?= e($a['rate'] ?? '') ?>" placeholder="follows band"><?php else: ?><span class="muted">the bill amount</span><?php endif; ?></td>
        <td><?php if (in_array($hk, ['BILL', 'NOBILL'], true)): ?><input class="form-control" style="width:120px" type="number" step="0.01" min="0" name="head_limit[<?= e($h['code']) ?>]" value="<?= e($a['limit'] ?? '') ?>" placeholder="follows band"><?php else: ?><span class="muted">—</span><?php endif; ?></td>
      </tr>
      <?php endforeach; ?>
    </table>
    </details>
    <?php endif; ?>
    <div style="margin-top:12px"><button class="btn" type="submit">Save</button></div>
  </form>
</div>
<?php endif; ?>
</div><!-- /data-tabs (inspector) -->

<script>
window.SKILLS = <?= json_encode(skills_by_trade()) ?>;
window.SKILLS_SELECTED = <?= json_encode(array_map('intval', $selSkills)) ?>;
<?php if (!$isEdit): ?>
(function(){
  var kindSel=document.querySelector('select[name="staff_kind"]'), code=document.getElementById('emp_code'), hint=document.getElementById('emp_code_hint');
  var PFX={ASSET:'EMP##',SUBCON:'SC-###',FREELANCER:'FL-###'};
  function sync(){ if(!hint) return; var k=kindSel?kindSel.value:'ASSET';
    hint.innerHTML = code && code.value.trim() ? 'Using the code you typed.' : ('Blank → auto <b>'+(PFX[k]||'EMP##')+'</b> on save.'); }
  if(kindSel) kindSel.addEventListener('change', sync);
  if(code) code.addEventListener('input', sync);
  sync();
})();
<?php endif; ?>
</script>
