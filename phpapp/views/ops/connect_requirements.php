<?php
// Connect K2a — the manpower marketplace desk: post a technical-manpower
// requirement, and see every requirement with its live status. Zero-Training:
// counts up top, one clear primary action (Post), plain words, big controls.
$summary = $summary ?? []; $rows = $rows ?? []; $sectors = $sectors ?? [];
$disciplines = $disciplines ?? []; $partners = $partners ?? [];
$pill = function ($s) {
    $s = strtoupper((string)$s);
    $map = ['OPEN'=>'ok','SHORTLISTING'=>'ok','AWARDED'=>'info','DRAFT'=>'muted','CLOSED'=>'muted','CANCELLED'=>'bad','EXPIRED'=>'warn'];
    $cls = $map[$s] ?? 'muted';
    return '<span class="cxpill '.$cls.'">'.e(ucfirst(strtolower($s))).'</span>';
};
?>
<style>
  .cxpill{display:inline-block;padding:3px 9px;border-radius:20px;font-size:11.5px;font-weight:700}
  .cxpill.ok{background:var(--ok-bg);color:var(--ok-ink)}.cxpill.info{background:var(--info-bg);color:var(--info)}
  .cxpill.warn{background:var(--gold-bg);color:var(--gold)}.cxpill.bad{background:var(--bad-bg);color:var(--bad-ink)}.cxpill.muted{background:var(--brand-bg);color:var(--muted)}
  .cxform label{display:block;font-size:13px;font-weight:600;margin:10px 0 4px}
  .cxform input,.cxform select,.cxform textarea{width:100%;padding:11px;border:1px solid var(--line);border-radius:10px;font-size:15px;background:var(--card);color:inherit}
  .cxgrid{display:grid;grid-template-columns:1fr 1fr;gap:12px}
  @media(max-width:560px){.cxgrid{grid-template-columns:1fr}}
</style>
<div class="master-head">
  <div><h1>Manpower marketplace</h1>
    <p class="sub" style="margin:2px 0 0">Post a technical-manpower requirement, and manage who applies — from open to awarded. Read-only for the public until posted.</p></div>
</div>

<div class="kpi-row" style="margin-top:12px">
  <div class="kpi"><span class="kic">📋</span><div class="k">Requirements</div><div class="v"><?= (int)($summary['total'] ?? 0) ?></div></div>
  <div class="kpi"><span class="kic">🟢</span><div class="k">Open</div><div class="v"><?= (int)($summary['open'] ?? 0) ?></div></div>
  <div class="kpi"><span class="kic">📝</span><div class="k">Drafts</div><div class="v"><?= (int)($summary['draft'] ?? 0) ?></div></div>
  <div class="kpi"><span class="kic">🤝</span><div class="k">Awarded</div><div class="v"><?= (int)($summary['awarded'] ?? 0) ?></div></div>
  <div class="kpi"><span class="kic">🙋</span><div class="k">Applications</div><div class="v"><?= (int)($summary['apps'] ?? 0) ?></div></div>
</div>

<?php if (!empty($is_master) && function_exists('cx_req_open_days')): ?>
<details class="panel" style="margin-top:12px">
  <summary style="cursor:pointer;font-weight:600;font-size:14px">🗓 How long requirements stay open — <?= (int)cx_req_open_days() ?> days, reminder <?= (int)cx_req_remind_days() ?> days before</summary>
  <p class="cxmeta" style="margin:8px 0">Applications close the day before the work starts, or after this many days if that is sooner. The poster is reminded before, and can extend it. A requirement with nobody shortlisted by then closes as expired and applicants are told; one being shortlisted never closes by itself.</p>
  <form method="post" action="/connect-requirements" style="display:flex;gap:10px;align-items:end;flex-wrap:wrap;margin:0">
    <input type="hidden" name="action" value="set_closing_rules">
    <label style="font-size:13px">Stay open for (days)<input class="form-control" type="number" name="open_days" min="1" max="365" value="<?= (int)cx_req_open_days() ?>" style="width:110px"></label>
    <label style="font-size:13px">Remind (days before)<input class="form-control" type="number" name="remind_days" min="0" max="30" value="<?= (int)cx_req_remind_days() ?>" style="width:110px"></label>
    <button class="btn secondary" type="submit">Save</button>
  </form>
</details>
<?php endif; ?>
<?php // K21 — platform commission: the matchmaker's revenue + the rate control ?>
<?php $commission = $commission ?? null; $is_master = $is_master ?? false;
  if ($commission): $cinr = fn($n) => '₹' . nf((int)round((float)$n));
  $crate = rtrim(rtrim(nf((float)($commission['rate'] ?? 0), 2), '0'), '.'); ?>
<div class="panel" style="margin-top:12px;display:flex;flex-wrap:wrap;gap:18px 26px;align-items:center;justify-content:space-between">
  <div style="display:flex;flex-wrap:wrap;gap:18px 26px;align-items:baseline">
    <div><div class="sub" style="font-size:12px">Commission rate</div><div style="font-size:22px;font-weight:800"><?= e($crate) ?>%</div><?php $cshare = function_exists('connect_commission_client_share') ? connect_commission_client_share() : 50; $nf = fn($n) => rtrim(rtrim(nf((float)$n, 2), '0'), '.'); ?><div class="sub" style="font-size:11px">on the fee · client <?= e($nf($cshare)) ?>% / professional <?= e($nf(100 - $cshare)) ?>%</div></div>
    <div><div class="sub" style="font-size:12px">Earned (accepted)</div><div style="font-size:22px;font-weight:800;color:var(--ok-ink)"><?= e($cinr($commission['earned'] ?? 0)) ?></div></div>
    <div><div class="sub" style="font-size:12px">Settled</div><div style="font-size:22px;font-weight:800"><?= e($cinr($commission['settled'] ?? 0)) ?></div></div>
    <div><div class="sub" style="font-size:12px">In review</div><div style="font-size:22px;font-weight:800;color:var(--gold)"><?= e($cinr($commission['pipeline'] ?? 0)) ?></div></div>
  </div>
  <?php if ($is_master): ?>
  <form method="post" action="/connect-requirements" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin:0">
    <input type="hidden" name="action" value="set_commission">
    <label style="font-size:13px;color:var(--muted)">Set rate
      <input type="number" name="commission_pct" value="<?= e($crate) ?>" min="0" max="100" step="0.25" style="width:80px;padding:8px;border:1px solid var(--line);border-radius:8px;margin-left:6px">%
    </label>
    <label style="font-size:13px;color:var(--muted)" title="The rest is taken from the professional's fee">Client pays
      <input type="number" name="client_share" value="<?= e($nf($cshare)) ?>" min="0" max="100" step="5" style="width:70px;padding:8px;border:1px solid var(--line);border-radius:8px;margin-left:6px">% of it
    </label>
    <button class="btn secondary" type="submit">Save</button>
  </form>
  <?php else: ?>
    <div class="sub" style="font-size:12px">The platform is a matchmaker — it only takes this commission for the match.</div>
  <?php endif; ?>
</div>
<?php endif; ?>

<div style="margin-top:12px"><a class="btn" href="/connect-concierge">💬 Guided post — answer a few questions</a></div>

<details class="panel" style="margin-top:12px">
  <summary style="cursor:pointer;font-weight:600;font-size:16px">➕ Post a requirement (full form)</summary>
  <form class="cxform" method="post" action="/connect-requirements" style="margin-top:10px">
    <label>What do you need? *</label>
    <input type="text" name="title" placeholder="e.g. Welding inspector for a pressure-vessel FAT at Dahej" required>
    <div class="cxgrid">
      <div><label>Client <span class="muted" style="font-weight:400">— needed to bill them; blank for your own work</span></label>
        <select name="poster_party_id"><option value="0">— our own work —</option>
          <?php foreach ($partners as $p): ?><option value="<?= (int)$p['id'] ?>"><?= e($p['nm']) ?></option><?php endforeach; ?>
        </select></div>
      <div><label>Work type</label>
        <select name="work_type">
          <?php foreach ((function_exists('cx_pro_work_types') ? cx_pro_work_types() : ['per_visit' => 'Per visit']) as $k=>$v): ?>
            <option value="<?= $k ?>"><?= e($v) ?></option>
          <?php endforeach; ?>
        </select></div>
      <div><label>Sector</label>
        <select name="sector_code"><option value="">— any —</option>
          <?php foreach ($sectors as $s): ?><option value="<?= e($s['code']) ?>"><?= e($s['name']) ?></option><?php endforeach; ?>
        </select></div>
      <div><label>Discipline</label>
        <select name="discipline_code"><option value="">— any —</option>
          <?php foreach ($disciplines as $d): ?><option value="<?= e($d['code']) ?>"><?= e($d['name']) ?></option><?php endforeach; ?>
        </select></div>
      <div><label>Location</label><input type="text" name="location" placeholder="e.g. Dahej, Gujarat"></div>
      <div><label>Positions</label><input type="number" name="positions" value="1" min="1"></div>
      <div><label>Start date</label><input type="date" name="start_date"></div>
      <div><label>End date</label><input type="date" name="end_date"></div>
      <div><label>Rate from (₹)</label><input type="number" name="rate_min" min="0" step="1"></div>
      <div><label>Rate to (₹)</label><input type="number" name="rate_max" min="0" step="1"></div>
    </div>
    <label>Details</label>
    <textarea name="description" rows="3" placeholder="Standards, stage, material, what the professional will do…"></textarea>
    <div style="display:flex;gap:10px;margin-top:14px;flex-wrap:wrap">
      <button type="submit" name="action" value="create_post" class="btn">Post it — open for applications</button>
      <button type="submit" name="action" value="create" class="btn secondary">Save as draft</button>
    </div>
  </form>
</details>

<div class="panel" style="margin-top:12px">
  <h3 style="margin:0 0 8px">All requirements</h3>
  <?php if (!$rows): ?>
    <p class="muted" style="margin:0">No requirements yet. Post the first one above.</p>
  <?php else: ?>
    <div class="tbl-wrap"><table class="tbl">
      <?php $office_names = $office_names ?? []; ?>
      <thead><tr><th>Ref</th><th>Requirement</th><th>Office</th><th>Location</th><th>Positions</th><th>Status</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><a href="/connect-requirement?id=<?= (int)$r['id'] ?>"><?= e($r['ref_code']) ?></a></td>
          <td><a href="/connect-requirement?id=<?= (int)$r['id'] ?>"><?= e($r['title']) ?></a></td>
          <td><?= ($rOff = (int)($r['office_id'] ?? 0)) > 0 ? e($office_names[$rOff] ?? '—') : '<span class="muted">Any office</span>' ?></td>
          <td><?= e($r['location']) ?></td>
          <td><?= (int)$r['positions'] ?></td>
          <td><?= $pill($r['status']) ?><?php $cxL = (in_array(strtoupper((string)$r['status']), ['OPEN','SHORTLISTING'], true) && function_exists('cx_req_days_left')) ? cx_req_days_left($r) : null;
                if ($cxL !== null && $cxL <= 7): ?> <span class="muted" style="font-size:11.5px;white-space:nowrap"><?= $cxL < 0 ? 'applications closed' : ($cxL === 0 ? 'closes today' : 'closes in ' . $cxL . 'd') ?></span><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>
</div>
