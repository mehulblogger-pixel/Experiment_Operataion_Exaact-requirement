<?php
// ============================================================================
//  NAV INDEX — the source for the "Go to anything" command palette.
//
//  The left rail is deliberately shallow: seven area links, each opening a Home
//  full of tiles. That is calm, but a person who knows exactly where they want
//  to go still has to remember which area holds it and take two hops. This file
//  flattens EVERY destination the current user may open into one searchable
//  list, so a command palette (top-bar 🧭, or Ctrl/⌘-K) can jump straight there.
//
//  It reuses the same gated definitions the rail already trusts — ops_area_def()
//  for the seven areas, and the same permission checks the Operations Home uses
//  — so the palette can never offer a screen the rail would have hidden. Purely
//  additive: the menu, the tiles and the record search all stay exactly as they
//  were.
// ============================================================================

// One flat, de-duplicated, permission-filtered list of destinations for the
// signed-in user. Each entry: label, url, area, icon, desc, kind ('screen' |
// 'action'). Cached per request AND per person: the list is permission-filtered,
// so a cache built for one signed-in person must never be handed to another
// within the same process ("log in as", a test run that signs in several people).
function ops_nav_index($fresh = false) {
    static $cache = null, $for = null;
    $u = function_exists('current_user') ? current_user() : null;
    $who = ($u ? (int) ($u['id'] ?? 0) : 0) . '@' . (function_exists('db_epoch') ? db_epoch() : 0);
    if ($cache !== null && !$fresh && $for === $who) return $cache;
    $for = $who;

    if (!$u) return $cache = [];

    $out = [];
    $seen = [];
    $add = function ($label, $url, $area, $icon = '•', $desc = '', $kind = 'screen') use (&$out, &$seen) {
        $label = trim((string)$label);
        $url   = trim((string)$url);
        if ($label === '' || $url === '' || $url === '#') return;
        if (function_exists('feat_on') && !feat_on($url)) return;   // plan 42 — switched off, not listed
        $key = strtolower($url . '|' . $label);
        if (isset($seen[$key])) return;
        $seen[$key] = true;
        $out[] = ['label' => $label, 'url' => $url, 'area' => $area,
                  'icon' => $icon, 'desc' => (string)$desc, 'kind' => $kind];
    };
    $can = fn($p) => function_exists('can') && can($p);
    $fx  = fn($f) => function_exists($f);
    // Terminology helper, guarded — the rail uses the same words.
    $thp = fn($k) => $fx('THP') ? THP($k) : ucfirst($k);
    $tnew = fn($k) => $fx('T_NEW') ? ucfirst(T_NEW($k)) : ('New ' . $k);

    $isInsp = $fx('is_field_inspector') ? is_field_inspector() : ($fx('is_inspector') && is_inspector());

    // ---- Always-there, cross-module destinations ---------------------------
    $add('Dashboard', '/', 'Home', '🏠', 'Your landing dashboard.');
    $add('My Work', '/my-work', 'Home', '📌', 'Everything waiting on you, in one place.');
    $add('My tasks', '/tasks', 'Home', '✅', 'Follow-ups you write down and tick off.');   // Phase 3 §26
    if (($can('dash.operations') || $can('dash.financial')) || ($fx('is_admin_level') && is_admin_level()))
        $add('Command Centre', '/command-centre', 'Home', '🛰️', 'The state of the business — attention, money, health.');  // Phase 3 §20
    $add('Search records', '/search', 'Home', '🔍', 'Search across every register.');
    if ($fx('adv_can') && adv_can())        $add('What to fix', '/advisor', 'Home', '🧭', 'The one action list, money attached.');
    if ($fx('chain_can') && chain_can())    $add('Where the flow is broken', '/flow-gaps', 'Home', '🔗', 'Hand-offs that were skipped.');
    $add('My signature', '/my-signature', 'Me', '✍️', 'The signature on your documents & quotations.');
    if (!empty(current_user()['inspector_id']) && function_exists('imp_self_on') && imp_self_on())
        $add('My impartiality declaration', '/my-declaration', 'Me', '🛡️', 'Your yearly statement of no conflict — update it any time.');
    $add('Change password', '/change-password', 'Me', '🔑', 'Update your password.');
    $add('Two-step sign-in', '/two-factor', 'Me', '🛡️', 'A phone code as well as a password.');

    // ---- Inspector's own short world ---------------------------------------
    if ($isInsp) {
        $add('My ' . $thp('job'), '/my-jobs', 'My work', '🗂', 'Your assigned work.');
        if ($can('mod.idems.view')) {
            $add('My ' . $thp('report'), '/documents', 'My work', '📑', 'Reports you are writing.');
            if ($can('mod.idems.edit')) $add($tnew('report'), '/document-new', 'My work', '➕', 'Start a new report.');
            $add($thp('endorsement'), '/endorsements', 'My work', '✅', 'Document endorsements.');
        }
        $add('My ' . $thp('voucher'), '/vouchers', 'My work', '🧾', 'Your field expenses.');
    }
    //  Owner, 7 Dec 2026 — a desk person who can also be sent to site: their own site work.
    if (!$isInsp && $fx('site_work_person') && site_work_person()) {
        $add('My ' . $thp('job'), '/my-jobs', 'My site work', '🗂', 'Your own site assignments.');
        $add('My ' . $thp('voucher'), '/vouchers', 'My site work', '🧾', 'Your own expenses.');
    }
    // Batch 2 (owner, 17 Nov 2026): every individual raises their own expense
    // voucher — a desk login linked to a team-member record finds it here even
    // without the Vouchers module (the list then shows only their own, plus any
    // waiting for their approval).
    if (!$isInsp && !$can('mod.vouchers.view') && !empty($u['inspector_id'])
        && !($fx('licence_blocks') && licence_blocks('mod.vouchers.view')))
        $add('My ' . $thp('voucher'), '/vouchers', 'Me', '🧾', 'Your own expense vouchers, and any waiting for your approval.');

    // ---- Operations screens (mirror of the Operations Home tiles) ----------
    if (!$isInsp && ($can('mod.calls.view') || $can('mod.jobs.view') || $can('mod.vouchers.view') || $can('mod.hiring.view') || $can('mod.reconcile.view'))) {
        $A = 'Operations';
        $add('Operations', '/operations', $A, '🛠️', 'The operations landing.');
        //  V70 (owner, 11 Dec 2026, DW-14): the Assignment register lives on the Operations home
        //  (tab "Backlog & registers"); found here by name, opening straight on it.
        $add('Assignment register', '/operations#assignments', $A, '👷', 'Every job with its engineer, date and whether they accepted — on Operations, tab Backlog & registers.');
        //  WHO THE WORK IS FOR, beside the work itself.
        //
        //  The client and vendor registers live in the Directory area, and that
        //  is where they are MAINTAINED. But a coordinator raising a work order
        //  needs to look a client up constantly, and reported not being able to
        //  reach them from Operations at all — they were behind a tile called
        //  "Directory", which does not say what is inside it. The register is one
        //  screen; which areas point AT it is a navigation question, and the
        //  answer is "every area whose users need it".
        if ($can('mod.clients.view')) $add($thp('client'), '/clients', $A, '🏢', 'Who the work is for.');
        if ($can('mod.vendors.view')) $add($thp('vendor'), '/vendors', $A, '🚚', 'Who the work is subcontracted to.');
        if ($can('mod.calls.view')) $add(function_exists('call_register_label') ? call_register_label() : $thp('call'), '/calls', $A, '📋', 'Every ' . (function_exists('Tl') ? Tl('call') : 'call') . ' received from clients, coloured by where it stands.');
        //  Owner, 29 Nov 2026 (bug fix) — offered only to those the New screen admits.
        if ($can('ops.call.create') || (function_exists('is_master') && is_master())) $add($tnew('call'), '/call-new', $A, '➕', 'Raise a new ' . (function_exists('Tl') ? Tl('call') : 'call') . '.', 'action');
        if ($can('mod.jobs.view'))  $add($thp('job'), '/jobs', $A, '🗂️', 'Allocation, execution & closure.');
        if ($fx('sched_board_can') && sched_board_can()) $add('Scheduling board', '/schedule', $A, '🗓️', 'Assign inspectors to dates — board, capacity and availability tabs.');
        if ($fx('tosrm_ops_desk_can') && tosrm_ops_desk_can()) {
            $add('Capacity outlook', '/capacity-outlook', $A, '📈', 'Who is free, who is stretched — a tab of the scheduling board.');
            //  Owner, 3 Dec 2026 (answer 8): the Register — the Capacity outlook's own gate.
            if ($fx('rc_capacity_can') && rc_capacity_can())
                $add('Weekly bookings', '/schedule-register', $A, '📒', 'Deputations booked week by week — demand, booked and free days, by client and by engineer — a tab of the scheduling board.');
        }
        //  CR-03 (owner, 3 Dec 2026): what this office will receive and must give — its own gate.
        if ($fx('credit_page_can') && credit_page_can())
            $add('Inter-office credit', '/inter-office-credit', $A, '⇄', 'Credit to receive from and give to other offices — tap an amount for its calls; agree or counter the credit waiting for you.');
        if ($can('mod.calls.view')) {
            $add('Recurring services', '/recurring', $A, '🔁', 'Contracts that raise work on a schedule.');
            $add('Contract exceptions', '/contract-overrides', $A, '🛑', 'Exhausted or expired contract overrides.');
        }
        if ($fx('contract_is_signer') && contract_is_signer())
            $add('Contract openings', '/contract-openings', $A, '✍', 'Endorse / approve won orders so they open to operations.');
        if ($fx('can_manage_availability') && can_manage_availability()) $add(($fx('TH') ? TH('engineer') : 'Engineer') . ' availability', '/availability', $A, '🟢', 'Daily availability board — a tab of the scheduling board.');
        //  Owner, 7 Dec 2026 — the Operations "Projects" tab: every long-term deputation (Resident /
        //  site posting) with client, person, discipline, from, to, days left, and who is leaving.
        if ($fx('pdso_enabled') && pdso_enabled() && $fx('pdso_can_view') && pdso_can_view())
            $add('Project deputations', '/deputations', $A, '🏗️', 'Long-term deputations — client, person, discipline, from, to, ending soon, and anyone leaving.');
        if ($can('mod.reconcile.view')) $add('Attendance reconciliation', '/attendance-recon', $A, '✅', 'Entry / exit vs billed.');
        if ($fx('timesheet_can') && timesheet_can()) $add('Timesheet', '/timesheet', $A, '⏱️', 'Hours logged against jobs.');
        if ($can('mod.vouchers.view')) $add($thp('voucher'), '/vouchers', $A, '🧾', 'Field expenses raised against a job.');
        if ($fx('rating_can') && rating_can()) $add('Inspector ratings', '/ratings', $A, '⭐', 'Post-job quality & conduct.');
        if ($can('mod.hiring.view')) {
            //  RECRUITMENT IS ITS OWN RAIL ITEM, SO SAY SO.
            //
            //  Every screen below was registered with $A — 'Operations' — while
            //  the left rail has carried a separate "Recruitment" item since
            //  R-14. So "Find a screen" answered "Candidates … Operations" and
            //  the menu beside it said Recruitment. That is the same defect the
            //  owner has now reported three times in different places: a screen
            //  filed under an area that has no route to it.
            //
            //  $A is left alone so the Operations entries above keep their area;
            //  these use their own.
            $R = 'Recruitment';
            // M4 correction §1 — the locked words. "Requirement" on its own is
            // ambiguous (a hiring request, a recruitment requisition and a
            // marketplace requirement are three different things), so the rail
            // names each one. hreq_label() honours a workspace's own wording and
            // only qualifies it when the word it chose is one of the ambiguous ones.
            $hl = fn($k, $pl = false) => $fx('hreq_label') ? hreq_label($k, $pl) : ($pl ? 'Requisitions' : 'Requisition');
            $add('Recruitment', '/recruitment', $R, '🧭', 'Everything recruitment and workforce — what needs doing today, then the analysis.');
            // M4 correction §3 — the GOVERNED path (request → approval → requisition)
            // and the DIRECT path (requisition raised straight away) are both real
            // and both shown. Which one a workspace uses is its own choice.
            $add('Hiring requests', '/hiring-requests', $R, '📝', 'What the business has asked to recruit, before it is approved.');
            $add($hl('requisition', true), '/requisitions', $R, '📌', 'Approved demand being recruited against.');
            $add('Candidates', '/candidates', $R, '👤', 'Candidate pipeline.');
            // Offer the two "create" actions only to someone who actually holds the
            // right to create. The rail is not the boundary — the routes and the
            // helpers refuse regardless — it simply stops offering a dead end.
            if ($can('mod.hiring.edit'))
                $add('New hiring request', '/hiring-request', $R, '➕', 'Ask to recruit — it becomes a ' . mb_strtolower($hl('requisition')) . ' once approved.', 'action');
            if ($fx('is_coordinator_level') && is_coordinator_level())
                $add('New ' . mb_strtolower($hl('requisition')), '/requisition-new', $R, '➕', 'Raise approved demand directly, without a hiring request.', 'action');
            $add('Add candidate', '/candidate-new', $R, '➕', 'Add a candidate.', 'action');
            $add('Positions', '/positions', $R, '🏷️', 'Position master — sanctioned roles & headcount.');
            $add('Departments', '/departments', $R, '🏛️', 'Designations, positions, headcount & people by department.');
            $add('Org chart', '/positions-org', $R, '🗂️', 'Reporting hierarchy from the position master.');
            if ($fx('is_coordinator_level') && is_coordinator_level())
                $add('Import org chart', '/positions-import', $R, '⬆️', 'Import an existing organogram from a spreadsheet.', 'action');
            $apc = ($fx('appr_inbox_count') ? (int)appr_inbox_count() : 0);
            $add('Interviews to attend', '/my-interviews', $R, '🎤', 'Interviews you are on the panel for.');
            $add('My approvals' . ($apc > 0 ? ' (' . $apc . ')' : ''), '/my-approvals', $R, '✅', 'Items waiting on your approval.');
            $add('Export data', '/recruit-export?dataset=candidates', $R, '⬇️', 'Download candidates, ' . mb_strtolower($hl('requisition', true)) . ' & offers as CSV.');
            if ($fx('hiring_admin_can') ? hiring_admin_can() : ($fx('is_admin_level') && is_admin_level())) {
                $add('Hiring workflows', '/recruit-pipelines', $R, '⇥', 'Configure the recruitment pipeline & stages.');
                $add('Compensation setup', '/comp-setup', $R, '₹', 'Configure salary headings & statutory components.');
                $add('Document templates', '/doc-templates', $R, '📄', 'Configure offer / appointment letter templates.');
                //  Named for what it governs — see the note in lib/areas.php on the
                //  quote & report screen, which carried the same name until R-33.
                $add('Recruitment approvals', '/recruit-approvals', $R, '🧷', 'Who approves ' . ($fx('Tlp') ? Tlp('requisition') : 'requisitions') . ', offers and salaries — the matrix, SLAs, escalations and the Review Required triggers.');
                $add('Approval delegation', '/approval-delegations', $R, '🤝', 'Who may approve for whom while somebody is away.');
                $add('Careers page', '/careers-admin', $R, '🌐', 'Publish openings to a public careers page.');
            }
        }
        if ($fx('pc_can') && pc_can())
            $add('Project costing', '/project-costings', $A, '🧮', 'Team cost build-ups → rates & margin.');
        // TPIA service lines from the Service Scope Engine — only those switched
        // on for this install, same rule the Operations Home uses.
        if ($fx('svc_catalog')) {
            try { foreach ((array)svc_catalog() as $s) {
                if ($fx('svc_globally_active') && !svc_globally_active($s['code'] ?? '')) continue;
                $add($s['name'] ?? '', $s['route'] ?? '', $A, ($s['icon'] ?? '') ?: '🧩', $s['description'] ?? '');
            } } catch (Throwable $e) {}
        }
    }

    //  ---- UAT 1.7.3 — the approval screens, which no longer have their own
    //  Admin tiles ----------------------------------------------------------
    //
    //  Admin used to carry a tile each for Quote & report approvals and the
    //  Approver map; they are now reached through the one Approvals workbench,
    //  which is what the owner asked for ("declutter the admin panel").
    //
    //  But THIS index is built from those same tiles, so removing them also
    //  removed both screens from "Find a screen" — and being unfindable is the
    //  original complaint (R-14, R-33: "recruitment approvals do not exist").
    //  Decluttering a menu must never cost a screen its findability, so they
    //  are registered here directly, behind the same questions their tiles
    //  asked. Searching "approval" still finds every one of them.
    if ($fx('apsetup_areas')) {
        foreach (apsetup_areas() as $ap) {
            if (empty($ap['can'])) continue;
            $add($ap['label'] . ' approvals', $ap['url'], 'Admin', $ap['icon'], $ap['what']);
        }
    }

    // ---- The seven flat areas, flattened from their gated tile lists --------
    if ($fx('ops_area_def')) {
        foreach (['sales', 'marketplace', 'quality', 'reporting', 'money', 'insights', 'directory', 'admin'] as $area) {
            // The same question the left rail asks before it shows an area: is
            // it switched on for this company, and does it hold anything for this
            // person? Without it the palette offered every area of a module the
            // company had not bought (owner, test book ONB-041).
            if ($fx('ops_area_has') && !ops_area_has($area)) continue;
            $def = ops_area_def($area);
            if (!$def) continue;
            $add($def['title'], '/' . $area, $def['title'], $def['icon'] ?: '📂', $def['sub'] ?? '');
            foreach ($def['sections'] as $sec) {
                foreach ($sec['tiles'] as $tile) {
                    if (!empty($tile['ext'])) continue;   // external links belong in their own tab, not a jump list
                    $add($tile['label'], $tile['route'], $def['title'], $tile['icon'] ?: '•', $tile['desc'] ?? '');
                }
            }
        }
    }

    return $cache = $out;
}
