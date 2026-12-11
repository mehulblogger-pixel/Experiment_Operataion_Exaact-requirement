<?php
// ============================================================================
//  CONNECT — Role-based client-portal dashboard  (K0+, additive)
//
//  A client-portal user sees tiles appropriate to their ROLE (technical manager,
//  project manager, commercial), every value COMPUTED LIVE from that client's own
//  data — never hard-coded. Scoped strictly to the signed-in client's party, so
//  no client sees another's figures. Reuses the existing tables (cx_requirements,
//  cx_applications, cx_pro_certs, jobs/calls/job_visits, dep_att_approval,
//  cx_engagements, billable_events, report_docs). DB-agnostic (MySQL + SQLite):
//  date bounds are computed in PHP and bound as parameters.
// ============================================================================

/** The dashboard role for a portal user, from role_preset then perms. */
function connect_client_dash_role($user) {
    $rp = strtoupper((string)($user['role_preset'] ?? ''));
    if (in_array($rp, ['TECHNICAL', 'QUALITY'], true)) return 'technical';
    if ($rp === 'PROJECT')    return 'project';
    if ($rp === 'COMMERCIAL') return 'commercial';
    if ($rp === 'READONLY')   return 'site';
    return 'admin';
}

/** Indian digit grouping (lakh/crore): 1250000 -> "12,50,000". */
function connect_inr_group($n) {
    $n = (string)(int)$n; $neg = false;
    if ($n[0] === '-') { $neg = true; $n = substr($n, 1); }
    if (strlen($n) <= 3) return ($neg ? '-' : '') . $n;
    $last3 = substr($n, -3); $rest = substr($n, 0, -3);
    $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
    return ($neg ? '-' : '') . $rest . ',' . $last3;
}

/** The sites a portal user is limited to (empty = every site), from the row. */
function connect_client_dash_sites($user) {
    $raw = trim((string)(is_array($user) ? ($user['site_ids'] ?? '') : ''));
    return $raw === '' ? [] : array_values(array_filter(array_map('intval', explode(',', $raw))));
}

/** The work-order site rule on `calls <alias>` for a site limit (empty = all). */
function connect_client_dash_site_sql(array $siteIds, $alias = 'c') {
    if (function_exists('pdso_portal_site_sql')) return pdso_portal_site_sql($siteIds, $alias);
    $ids = array_values(array_filter(array_map('intval', $siteIds)));
    return $ids ? "($alias.site_address_id IS NULL OR $alias.site_address_id IN (" . implode(',', $ids) . '))' : '1=1';
}

/**
 * The role tiles for one client party. Every value is a live COUNT/SUM.
 *
 * Point 12 (owner, 17 Nov 2026) — $siteIds is the signed-in person's SITE LIMIT
 * (Directory → Client portal → Change → "Which sites"; empty = every site). The
 * deputation and report tiles count only what that person's own lists show:
 * the same rule as /portal/deputations and /portal/reports (pdso_portal_site_sql
 * — the work order's site; a work order with no site, or a report with no work
 * order, stays counted).
 */
function connect_client_dash($party, $role, array $siteIds = []) {
    $party = (int)$party;
    $today = date('Y-m-d'); $in60 = date('Y-m-d', strtotime('+60 days'));
    $n = function ($sql, $args = []) { try { return (int)ops_val($sql, $args); } catch (Throwable $e) { return 0; } };
    $site = connect_client_dash_site_sql($siteIds, 'c');
    $jobsOf = "(SELECT j.id FROM jobs j JOIN calls c ON c.id=j.call_id WHERE c.client_id=" . $party . " AND " . $site . ")";
    // Attendance periods and reports, within the same site limit.
    $depAp = "SELECT COUNT(*) FROM dep_att_approval a LEFT JOIN jobs j ON j.id=a.job_id LEFT JOIN calls c ON c.id=j.call_id
              WHERE a.client_id=? AND " . $site . " AND a.status=";
    $repIn = "FROM report_docs d LEFT JOIN calls c ON c.id=d.call_id WHERE d.client_id=? AND (d.call_id IS NULL OR " . $site . ")";

    if ($role === 'technical') {
        return [
            ['label' => 'My Open Requirements', 'value' => $n("SELECT COUNT(*) FROM cx_requirements WHERE poster_party_id=? AND status='OPEN'", [$party]), 'url' => '/portal/hire', 'tone' => ''],
            ['label' => 'Matching in Progress', 'value' => $n("SELECT COUNT(*) FROM cx_requirements r WHERE r.poster_party_id=? AND r.status='OPEN' AND (SELECT COUNT(*) FROM cx_applications a WHERE a.requirement_id=r.id)>0", [$party]), 'url' => '/portal/hire', 'tone' => 'info'],
            ['label' => 'Shortlisted', 'value' => $n("SELECT COUNT(*) FROM cx_applications a JOIN cx_requirements r ON r.id=a.requirement_id WHERE r.poster_party_id=? AND a.status='SHORTLISTED'", [$party]), 'url' => '/portal/hire', 'tone' => 'ok'],
            ['label' => 'Resource Requests Awaiting Action', 'value' => $n("SELECT COUNT(*) FROM cx_applications a JOIN cx_requirements r ON r.id=a.requirement_id WHERE r.poster_party_id=? AND a.status='APPLIED'", [$party]), 'url' => '/portal/hire', 'tone' => 'warn'],
            ['label' => 'Pending Technical Reviews', 'value' => $n("SELECT COUNT(*) $repIn AND d.status='ISSUED' AND COALESCE(d.client_decision,'')=''", [$party]), 'url' => '/portal/reports', 'tone' => 'warn'],
            ['label' => 'Expiring Resource Credentials', 'value' => $n("SELECT COUNT(*) FROM cx_pro_certs pc WHERE pc.pro_id IN (SELECT a.applicant_professional_id FROM cx_applications a JOIN cx_requirements r ON r.id=a.requirement_id WHERE r.poster_party_id=?) AND pc.expiry_date>=? AND pc.expiry_date<=?", [$party, $today, $in60]), 'url' => '/portal/find', 'tone' => 'warn'],
        ];
    }
    if ($role === 'project') {
        return [
            ['label' => 'Active Projects', 'value' => $n("SELECT COUNT(*) FROM jobs WHERE id IN $jobsOf AND dep_status='ACTIVE'"), 'url' => '/portal/deputations', 'tone' => ''],
            ['label' => 'Resources Deployed', 'value' => $n("SELECT COUNT(*) FROM job_visits WHERE status='ACTIVE' AND job_id IN $jobsOf"), 'url' => '/portal/deputations', 'tone' => 'ok'],
            ['label' => 'Upcoming Deployments', 'value' => $n("SELECT COUNT(*) FROM job_visits WHERE status='PLANNED' AND visit_date>? AND job_id IN $jobsOf", [$today]), 'url' => '/portal/deputations', 'tone' => 'info'],
            ['label' => 'Pending Mobilizations', 'value' => $n("SELECT COUNT(*) FROM jobs WHERE id IN $jobsOf AND dep_status='MOB_PENDING'"), 'url' => '/portal/deputations', 'tone' => 'warn'],
            ['label' => 'Schedule Conflicts', 'value' => $n("SELECT COUNT(*) FROM job_visits WHERE status='CONFLICT' AND job_id IN $jobsOf"), 'url' => '/portal/deputations', 'tone' => 'bad'],
            ['label' => 'Pending Site Actions', 'value' => $n($depAp . "'CLIENT_REVIEW'", [$party]), 'url' => '/portal/deputations', 'tone' => 'warn'],
        ];
    }
    if ($role === 'commercial') {
        return [
            ['label' => 'Pending Commercial Review', 'value' => $n("SELECT COUNT(*) FROM billable_events WHERE party_id=? AND status='PENDING'", [$party]), 'url' => '/portal/invoices', 'tone' => 'warn'],
            ['label' => 'Draft Engagements', 'value' => $n("SELECT COUNT(*) FROM cx_engagements WHERE poster_party_id=? AND status='BOOKED'", [$party]), 'url' => '/portal/hire', 'tone' => 'info'],
            ['label' => 'Pending Client Approval', 'value' => $n($depAp . "'SUBMITTED'", [$party]), 'url' => '/portal/deputations', 'tone' => 'warn'],
            ['label' => 'Invoices Awaiting Review', 'value' => $n("SELECT COUNT(*) FROM billable_events WHERE party_id=? AND status='APPROVED'", [$party]), 'url' => '/portal/invoices', 'tone' => 'warn'],
            ['label' => 'Approved Invoice Value', 'value' => '₹' . connect_inr_group($n("SELECT COALESCE(SUM(amount),0) FROM billable_events WHERE party_id=? AND status='BILLED'", [$party])), 'url' => '/portal/invoices', 'tone' => 'ok', 'money' => true],
        ];
    }
    return [
        ['label' => 'Open Requirements', 'value' => $n("SELECT COUNT(*) FROM cx_requirements WHERE poster_party_id=? AND status='OPEN'", [$party]), 'url' => '/portal/hire', 'tone' => ''],
        ['label' => 'Reports Issued', 'value' => $n("SELECT COUNT(*) $repIn AND d.finalized=1", [$party]), 'url' => '/portal/reports', 'tone' => 'ok'],
    ];
}

/** Owner, 10 Dec 2026 (V68-A) — what the CLIENT may see of the activity spine: only their own
 *  issued reports (issued / accepted / rejected by them) and their own issued invoices and credit
 *  notes. Never drafts, sales notes, calls, meetings, deals or anything about another client —
 *  every row is checked against the report's / invoice's OWN client, not only the note's link. */
function connect_client_dash_acts($party, $limit = 8) {
    if ($party <= 0) return [];
    //  The date shown is the record's own date — the invoice date, the report's issue date, the
    //  client's decision date — not the moment the note was written (a bulk import or the demo
    //  wrote every note "today").
    return ops_all("SELECT a.kind, a.subject,
            CASE WHEN a.entity_kind='INVOICE' THEN COALESCE(NULLIF(i.invoice_date,''), a.occurred_at)
                 WHEN a.subject LIKE '% by the client' THEN COALESCE(NULLIF(d.client_decision_at,''), a.occurred_at)
                 ELSE COALESCE(NULLIF(d.issue_date,''), a.occurred_at) END AS occurred_at,
            a.entity_kind
        FROM activities a
        LEFT JOIN invoices i ON a.entity_kind='INVOICE' AND i.id=a.entity_id
        LEFT JOIN report_docs d ON a.entity_kind='REPORT' AND d.id=a.entity_id
        WHERE a.partner_id=? AND (
            (a.entity_kind='REPORT' AND a.kind='SYSTEM' AND d.client_id=a.partner_id AND d.finalized=1)
         OR (a.entity_kind='INVOICE' AND (a.subject LIKE 'Invoice % issued for %' OR a.subject LIKE 'Credit note %')
               AND i.partner_id=a.partner_id))
        ORDER BY 3 DESC, a.id DESC LIMIT " . (int)$limit, [(int)$party]) ?: [];
}

/** Render the role tiles + a recent-activity feed (reuses the activity spine).
 *  V73 — the portal overview draws the activity in its own card, so it asks for the tiles only
 *  ($withActs false) and leaves out a tile it already shows in its summary ($skip, by label). */
function connect_client_dash_render($party, $user, $withActs = true, array $skip = []) {
    $role = connect_client_dash_role($user);
    $tiles = connect_client_dash($party, $role, connect_client_dash_sites($user));   // point 12 — their site limit
    if ($skip) $tiles = array_values(array_filter($tiles, fn($t) => !in_array($t['label'], $skip, true)));
    $roleLabel = ['technical' => 'Technical Manager', 'project' => 'Project Manager', 'commercial' => 'Commercial', 'site' => 'Site', 'admin' => 'Administrator'][$role];
    $acts = [];
    if ($withActs) { try { $acts = connect_client_dash_acts((int)$party); } catch (Throwable $e) {} }
    if (!$tiles && !$acts) return;
    ?>
    <div class="ccd">
      <div class="ccd-head"><span class="ccd-role"><?= e($roleLabel) ?> dashboard</span></div>
      <div class="ccd-tiles">
        <?php foreach ($tiles as $t): ?>
          <a class="ccd-tile <?= e($t['tone'] ?? '') ?>" href="<?= e($t['url'] ?? '#') ?>">
            <div class="ccd-val"><?= is_string($t['value']) ? e($t['value']) : (int)$t['value'] ?></div>
            <div class="ccd-lab"><?= e($t['label']) ?></div>
          </a>
        <?php endforeach; ?>
      </div>
      <?php if ($acts): ?>
        <div class="ccd-acts">
          <div class="ccd-acts-h">Recent activity</div>
          <?php foreach ($acts as $a): ?>
            <div class="ccd-act"><span class="ccd-act-t"><?= e(function_exists('fdate') ? fdate(substr((string)$a['occurred_at'], 0, 10)) : substr((string)$a['occurred_at'], 0, 10)) ?></span> <?= e($a['subject']) ?></div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
    <style>
      .ccd{margin:6px 0 20px}
      .ccd-head{margin:0 0 10px}
      .ccd-role{font-weight:700;font-size:15px;color:var(--ink,#17242b)}
      .ccd-tiles{display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(180px,1fr))}
      .ccd-tile{display:block;background:var(--card,#fff);border:1px solid var(--line,#e3ebea);border-radius:13px;padding:15px 16px;text-decoration:none;color:inherit;border-left:4px solid #c9d3d2}
      .ccd-tile.ok{border-left-color:#0f7d5a}.ccd-tile.warn{border-left-color:#c98a12}.ccd-tile.bad{border-left-color:#9a2a2a}.ccd-tile.info{border-left-color:#1858a8}
      .ccd-val{font-size:26px;font-weight:800;letter-spacing:-.02em;font-variant-numeric:tabular-nums}
      .ccd-lab{color:var(--muted,#5b6b72);font-size:12.5px;margin-top:2px}
      .ccd-acts{margin-top:16px;background:var(--card,#fff);border:1px solid var(--line,#e3ebea);border-radius:12px;padding:12px 15px}
      .ccd-acts-h{font-weight:700;font-size:13px;margin-bottom:6px}
      .ccd-act{font-size:13px;padding:4px 0;border-bottom:1px solid var(--line,#eef1f0)}
      .ccd-act:last-child{border-bottom:0}
      .ccd-act-t{color:var(--muted,#5b6b72);font-family:ui-monospace,monospace;font-size:11.5px;margin-right:8px}
    </style>
    <?php
}
