
<div class="master-head">
  <div><h1>Client portal</h1>
    <p class="sub" style="margin:2px 0 0">Who at your clients can sign in, and what they have asked us for.</p></div>
</div>

<div class="panel" style="border:1px solid var(--<?= $enabled ? 'ok' : 'warn' ?>);
     background:color-mix(in srgb,var(--<?= $enabled ? 'ok' : 'warn' ?>) 7%,transparent)">
  <form method="post" action="/portal-settings" style="display:flex;gap:14px;align-items:flex-start;flex-wrap:wrap">
    <div style="flex:1;min-width:280px">
      <b><?= $enabled ? 'The portal is on' : 'The portal is off' ?></b>
      <div class="muted" style="margin-top:4px;font-size:13.5px;line-height:1.65">
        <?php if ($enabled): ?>
          Clients you have invited can sign in at <code><?= e($base) ?>/portal</code>. Everybody else gets
          "not found" — being switched on is not the same as being open.
        <?php else: ?>
          Every portal address answers "not found", including for people already invited. Nothing is deleted;
          switching it back on restores their access exactly as it was.
        <?php endif; ?>
      </div>
    </div>
    <div>
      <input type="hidden" name="portal_enabled" value="<?= $enabled ? '0' : '1' ?>">
      <button class="btn" type="submit"><?= $enabled ? 'Switch it off' : 'Switch it on' ?></button>
    </div>
  </form>
</div>

<?php // CP-021 — only a brand-new invitation is shown here. "New link" is e-mailed to the person
      // themselves and never shown to staff (a link left in an old session is dropped unseen).
      $link = $invite['link'] ?? ''; unset($_SESSION['portal_invite_link']); ?>
<?php if ($link !== ''): ?>
<div class="panel" style="border:1px solid var(--info);background:color-mix(in srgb,var(--info) 7%,transparent)">
  <b>Send them this link — it works once, and lasts seven days</b>
  <div class="muted" style="margin-top:4px;font-size:13.5px;line-height:1.65">
    They set their own password on it. We never choose one and never e-mail one, so there is no password of
    theirs for anybody here to know, lose or be blamed for.
  </div>
  <p style="margin:10px 0 0"><code style="word-break:break-all"><?= e($link) ?></code></p>
</div>
<?php endif; ?>

<div class="panel">
  <h2 style="margin:0 0 4px;font-size:17px">Invite somebody</h2>
  <p class="muted" style="margin:0 0 14px;font-size:13.5px">
    One person, one address. Give each person at the client their own sign-in rather than sharing one — a shared
    login cannot be withdrawn from the one who leaves.
  </p>
  <form method="post" action="/portal-users" class="form-grid" id="inviteForm" style="display:grid;gap:12px;
        grid-template-columns:repeat(auto-fit,minmax(200px,1fr));align-items:end">
    <input type="hidden" name="contact_id" id="inv_contact_id" value="">
    <div>
      <label class="muted" style="display:block;font-size:12.5px;margin-bottom:4px">Client company <a href="#" class="addlink" data-qa="client" data-target="select[name='partner_id']">+ Add new</a></label>
      <select class="form-control" name="partner_id" id="inv_partner" required>
        <option value="">Choose…</option>
        <?php foreach ($clients as $c): ?>
          <option value="<?= (int)$c['id'] ?>"><?= e($c['display_name'] ?: $c['legal_name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="muted" style="display:block;font-size:12.5px;margin-bottom:4px">Pick a saved contact <span style="opacity:.7">(optional)</span></label>
      <select class="form-control" id="inv_contact"><option value="">— type below instead —</option></select>
    </div>
    <div>
      <label class="muted" style="display:block;font-size:12.5px;margin-bottom:4px">Their name</label>
      <input class="form-control" name="name" id="inv_name" maxlength="150">
    </div>
    <div>
      <label class="muted" style="display:block;font-size:12.5px;margin-bottom:4px">Their e-mail</label>
      <input class="form-control" name="email" id="inv_email" type="email" required>
    </div>
    <div><button class="btn" type="submit">Create the invitation</button></div>
  </form>
  <p class="muted" style="margin:8px 0 0;font-size:12.5px">Picking a saved contact links the portal account to that
    person on the client record, so you keep one list of who they are — not two. A typed address that matches a
    saved contact is linked automatically.</p>
</div>

<script>
(function () {
  var byPartner = <?= json_encode($contactsByPartner ?? [], JSON_UNESCAPED_UNICODE) ?>;
  var partner = document.getElementById('inv_partner');
  var pick    = document.getElementById('inv_contact');
  var name    = document.getElementById('inv_name');
  var email   = document.getElementById('inv_email');
  var cid     = document.getElementById('inv_contact_id');
  if (!partner || !pick) return;
  function fill() {
    pick.innerHTML = '<option value="">— type below instead —</option>';
    cid.value = '';
    var list = byPartner[partner.value] || [];
    list.forEach(function (c) {
      var o = document.createElement('option');
      o.value = c.id; o.textContent = c.name + (c.desig ? ' · ' + c.desig : '') + ' — ' + c.email;
      o.dataset.name = c.name; o.dataset.email = c.email;
      pick.appendChild(o);
    });
    pick.disabled = list.length === 0;
  }
  partner.addEventListener('change', fill);
  pick.addEventListener('change', function () {
    var o = pick.options[pick.selectedIndex];
    if (pick.value) { cid.value = pick.value; name.value = o.dataset.name || ''; email.value = o.dataset.email || ''; }
    else { cid.value = ''; }
  });
  // Typing an address by hand means this is not the saved contact any more.
  email.addEventListener('input', function () { cid.value = ''; pick.value = ''; });
  fill();
})();
</script>

<div class="panel" style="padding:0;overflow:hidden">
  <div style="padding:16px 18px 0"><h2 style="margin:0;font-size:17px">Who can sign in</h2></div>
  <div class="tbl-scroll" style="overflow-x:auto">
  <table class="dt">
    <thead><tr><th>Client</th><th>Person</th><th>E-mail</th><th>State</th><th>What they can do</th><th>Last signed in</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><?= e($r['partner_name'] ?: '—') ?></td>
        <td><?= e($r['name'] ?: '—') ?>
          <?php if (!empty($r['contact_id']) && !empty($r['contact_name'])): ?>
            <br><span class="muted" style="font-size:11.5px" title="Linked to the contact on the client record">🔗 <?= e($r['contact_name']) ?><?= !empty($r['contact_desig']) ? ' · ' . e($r['contact_desig']) : '' ?></span>
          <?php endif; ?></td>
        <td><?= e($r['email']) ?>
          <?php //  Owner, 7 Dec 2026 (N-18) — what happened to the last sign-in e-mail for this person.
                $ms = function_exists('portal_mail_status') ? portal_mail_status((string)$r['email']) : null; ?>
          <?php if ($ms): ?><br><span style="font-size:11.5px" class="<?= !empty($ms['sent_ok']) ? 'up' : 'down' ?>"><?= stripos((string)$ms['subject'], 'invitation') !== false ? 'Invitation' : (stripos((string)$ms['subject'], 'new password') !== false ? 'Password' : 'Sign-in link') ?> e-mail <?= !empty($ms['sent_ok']) ? 'sent' : 'NOT sent' ?> <?= e(function_exists('portal_when') ? portal_when($ms['created_at']) : (string)$ms['created_at']) ?><?= empty($ms['sent_ok']) && (string)$ms['error'] !== '' ? ' — ' . e($ms['error']) : '' ?></span><?php endif; ?></td>
        <td><?php if (empty($r['is_active'])): ?>
              <span class="pill p-bad">withdrawn</span>
            <?php elseif ((string)$r['password_hash'] === ''): ?>
              <span class="pill p-warn">invited, not yet accepted</span>
            <?php else: ?>
              <span class="pill p-ok">active</span>
            <?php endif; ?></td>
        <?php
          // Blank means everything, so somebody invited before per-person
          // access existed does not silently lose it on upgrade. Said in
          // words, because a row of empty boxes would read as "no access".
          $held = trim((string)($r['perms'] ?? ''));
          $heldArr = $held === '' ? array_keys(PORTAL_PERMS) : array_filter(explode(',', $held));
          $sites = array_filter(explode(',', (string)($r['site_ids'] ?? '')));
        ?>
        <td style="max-width:260px">
          <?php if ($held === ''): ?><span class="pill p-warn">everything</span>
          <?php else: ?>
            <span style="font-size:12px"><?= e(implode(', ', array_map(fn($k) => portal_perm_labels()[$k] ?? $k, $heldArr))) ?></span>
          <?php endif; ?>
          <?php if ($sites): ?><br><span class="muted" style="font-size:12px"><?= count($sites) ?> site(s) only</span><?php endif; ?>
          <br><a href="/portal-user-perms?id=<?= (int)$r['id'] ?>" style="font-size:12px">Change</a>
        </td>
        <td><?= $r['last_login_at'] ? e(fdate(substr((string)$r['last_login_at'], 0, 10))) : '<span class="muted">never</span>' ?></td>
        <td style="white-space:nowrap">
          <form method="post" action="/portal-user-toggle" style="display:inline">
            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
            <button class="btn btn-sm" type="submit"><?= empty($r['is_active']) ? 'Restore' : 'Withdraw' ?></button>
          </form>
          <form method="post" action="/portal-user-reinvite" style="display:inline"
                onsubmit="return confirm('This cancels their current password and e-mails them a fresh sign-in link. Continue?')">
            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
            <button class="btn btn-sm" type="submit">New link</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?>
      <tr><td colspan="7" style="text-align:center;padding:24px" class="muted">Nobody invited yet.</td></tr>
    <?php endif; ?>
    </tbody>
  </table>
  </div>
</div>

<div class="panel" style="padding:0;overflow:hidden">
  <div style="padding:16px 18px 0" id="requests">
    <h2 style="margin:0;font-size:17px">What clients have asked for</h2>
    <p class="muted" style="margin:4px 0 0;font-size:13.5px">
      A request is not work. Somebody here reads it, decides, and raises the <?= e(Tl('call')) ?> — which is why
      a client cannot put a job into the register themselves.
    </p>
  </div>
  <div class="tbl-scroll" style="overflow-x:auto">
  <table class="dt">
    <thead><tr><th>Asked</th><th>Client</th><th>What for</th><th style="min-width:240px">Where</th><th>Wanted by</th>
      <th>State</th><th style="min-width:280px">Answer them</th></tr></thead>
    <tbody>
    <?php foreach ($requests as $r): ?>
      <tr>
        <td><?= e(fdate(substr((string)$r['created_at'], 0, 10))) ?></td>
        <td><?= e($r['partner_name'] ?: '—') ?></td>
        <td><?= e($r['subject']) ?>
          <?php //  Owner, 8 Dec 2026 (N-59) — a product the client typed: one click adds it to the list.
            if (trim((string)($r['product_item_other'] ?? '')) !== '' && !(int)($r['product_item_id'] ?? 0) && function_exists('preq_can_add_product') && preq_can_add_product()): ?>
            <form method="post" action="/portal-request-product" style="margin:6px 0;display:flex;flex-wrap:wrap;gap:6px;align-items:center;font-size:12.5px">
              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <span>New product:</span>
              <input class="form-control" name="label" value="<?= e($r['product_item_other']) ?>" maxlength="150" style="max-width:200px" aria-label="Product name">
              <select class="form-control" name="group" style="max-width:190px" aria-label="Group"><option value="">— under which group —</option>
                <?php foreach (lk_options_or('product', PRODUCT_CATS) as $gk => $gl): ?><option value="<?= e($gk) ?>"><?= e($gl) ?></option><?php endforeach; ?></select>
              <button class="btn btn-sm" type="submit">Add to the list</button>
            </form>
          <?php endif; ?>
          <div class="muted" style="font-size:12px;white-space:pre-wrap;max-width:38ch"><?= e($r['detail']) ?></div>
          <?php if ($r['contact_name'] || $r['contact_phone']): ?>
            <div class="muted" style="font-size:12px"><?= e(trim($r['contact_name'] . ' ' . $r['contact_phone'])) ?></div>
          <?php endif; ?></td>
        <td><?= e($r['site'] ?: '—') ?>
          <?php //  Owner, 8 Dec 2026 — a new vendor the client proposed, and the documents they sent.
            $nvD = function_exists('preq_nv') ? preq_nv($r) : null;
            if ($nvD): $nvSt = (string)($r['nv_status'] ?? ''); ?>
            <div class="preq-nv" style="margin-top:6px;font-size:12.5px;border-left:3px solid var(--amber);padding-left:8px">
              <b>New <?= e(Tl('vendor')) ?>:</b> <?= e($nvD['name']) ?><?= ($nvD['gstin'] ?? '') !== '' ? ' · GSTIN ' . e($nvD['gstin']) : '' ?><br>
              <?= e(function_exists('addr_text') ? addr_text($nvD) : trim(($nvD['line1'] ?? '') . ', ' . ($nvD['city'] ?? ''), ', ')) ?><br>
              <?= e(trim(($nvD['contact_name'] ?? '') . ' · ' . ($nvD['mobile'] ?? '') . ' · ' . ($nvD['email'] ?? ''), ' ·')) ?>
              <?php if (($nvD['lat'] ?? null) !== null): ?> · <a href="https://www.google.com/maps?q=<?= e($nvD['lat'] . ',' . $nvD['lon']) ?>" target="_blank" rel="noopener">map</a><?php endif; ?>
              <?php if ($nvSt === 'PENDING'):
                $nvM = (int)($r['nv_match_id'] ?? 0) ? ops_one("SELECT id, code, COALESCE(NULLIF(display_name,''), legal_name) nm, is_vendor FROM business_partners WHERE id=?", [(int)$r['nv_match_id']]) : null; ?>
                <?php if ($nvM): ?><div style="margin-top:4px"><b style="color:var(--amber)">Possible match on our register:</b> <?= e($nvM['code'] . ' — ' . $nvM['nm']) ?> (same <?= e(strtolower((string)$r['nv_match_by']) ?: 'name') ?>)</div><?php endif; ?>
                <?php if (function_exists('preq_staff_can_add_vendor') && preq_staff_can_add_vendor()): ?>
                <div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:6px">
                  <?php if ($nvM): ?>
                  <form method="post" action="/portal-request-vendor" style="margin:0">
                    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="partner_id" value="<?= (int)$nvM['id'] ?>">
                    <button class="btn btn-sm" type="submit">Use <?= e($nvM['nm']) ?></button>
                  </form>
                  <?php endif; ?>
                  <a class="btn btn-sm<?= $nvM ? ' secondary' : '' ?>" href="/partner-new?role=is_vendor&from_request=<?= (int)$r['id'] ?>">Add to <?= e(Tl('vendor')) ?> master</a>
                </div>
                <?php else: ?><div class="muted" style="margin-top:4px">Somebody who may add <?= e(Tlp('vendor')) ?> must check it before the <?= e(Tl('call')) ?> is raised.</div><?php endif; ?>
              <?php else: ?>
                <div style="margin-top:4px;color:var(--green)">✓ <?= e(PREQ_NV_STATUS[$nvSt] ?? $nvSt) ?><?php if ((int)($r['nv_partner_id'] ?? 0)): ?> — <a href="/partner?id=<?= (int)$r['nv_partner_id'] ?>">open</a><?php endif; ?></div>
              <?php endif; ?>
            </div>
          <?php endif; ?>
          <?php $rqF = function_exists('preq_files') ? preq_files((int)$r['id']) : []; if ($rqF): ?>
            <div style="margin-top:6px;font-size:12.5px"><b>📎 Documents:</b>
              <?php foreach ($rqF as $f): ?><br><a href="/portal-request-file?id=<?= (int)$f['id'] ?>" target="_blank" rel="noopener"><?= e($f['file_name']) ?></a>
                <span class="muted">(<?= e(preq_size_text($f['size_bytes'])) ?><?= (int)$f['original_bytes'] > (int)$f['size_bytes'] ? ', made smaller from ' . e(preq_size_text($f['original_bytes'])) : '' ?>)</span><?php endforeach; ?>
            </div>
          <?php endif; ?></td>
        <td><?= e(fdate($r['wanted_on'])) ?></td>
        <td><span class="pill <?= $r['status'] === 'NEW' ? 'p-warn' : ($r['status'] === 'DECLINED' ? 'p-bad' : 'p-ok') ?>">
              <?= e(PORTAL_REQ_STATUS[$r['status']] ?? $r['status']) ?></span>
            <?php if (!empty($r['handled_by'])): ?>
              <div class="muted" style="font-size:12px"><?= e($r['handled_by']) ?></div>
            <?php endif; ?></td>
        <td>
          <?php if ($r['status'] === 'NEW'): ?>
          <form method="post" action="/portal-request">
            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
            <input class="form-control" name="reply" placeholder="What shall we tell them?" style="margin-bottom:6px">
            <?php if (($r['nv_status'] ?? '') === 'PENDING'): ?><div class="muted" style="font-size:12px;margin-bottom:6px;color:var(--amber)">Check the new <?= e(Tl('vendor')) ?> first (beside), so the <?= e(Tl('call')) ?> opens with it.</div><?php endif; ?>
            <button class="btn btn-sm" type="submit" name="status" value="CONVERTED">Accept &amp; raise the call</button>
            <button class="btn btn-sm secondary" type="submit" name="status" value="ACCEPTED">Just acknowledge</button>
            <button class="btn btn-sm secondary" type="submit" name="status" value="DECLINED">Decline</button>
            <div class="muted" style="font-size:12px;margin-top:4px">Raising the call opens the New <?= e(Tl('call')) ?> form filled in
              from the request; it is linked to the request when you save it. Declining needs a reason — silence is why clients stop using a portal.</div>
          </form>
          <?php elseif ($r['status'] === 'ACCEPTED'): ?>
            <?php if (!empty($r['reply'])): ?><div class="muted" style="font-size:12px;margin-bottom:6px"><?= e($r['reply']) ?></div><?php endif; ?>
            <a class="btn btn-sm" href="/call-new?from_request=<?= (int)$r['id'] ?>">Raise the call now</a>
          <?php elseif ($r['status'] === 'CONVERTED' && !empty($r['call_id'])): ?>
            <a class="btn btn-sm secondary" href="/call?id=<?= (int)$r['call_id'] ?>">Open the call →</a>
            <?php if (!empty($r['reply'])): ?><div class="muted" style="font-size:12px;margin-top:4px"><?= e($r['reply']) ?></div><?php endif; ?>
          <?php else: ?>
            <span class="muted" style="font-size:13px"><?= e($r['reply'] ?: '—') ?></span>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$requests): ?>
      <tr><td colspan="7" style="text-align:center;padding:24px" class="muted">Nothing asked yet.</td></tr>
    <?php endif; ?>
    </tbody>
  </table>
  </div>
</div>
