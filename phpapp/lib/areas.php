<?php
// ============================================================================
//  AREA HOMES — the flat-navigation engine.
//
//  The left rail is a flat list of areas; tapping one navigates to that area's
//  Home, a page that lays out every screen in the area as a tile (instead of a
//  folding menu group). This file is the single source of truth for what each
//  area contains: the same permission and feature gates the sidebar used, in
//  one place, so the rail link and the landing page can never disagree.
//
//  Tiles can carry a live count badge and are grouped into sections; a big area
//  (Quality, Reporting, Admin) reads as a few labelled groups rather than a
//  wall. Operations has its own richer Home (ops_operations_home).
//
//  Nothing is removed — each tile links to the screen that already exists.
// ============================================================================

// Build the definition for one area: title, icon, subtitle, the visible tiles
// grouped into sections (already filtered by permission), and the route
// prefixes that mark the rail link "current". Only tiles the user may open are
// returned, so an empty area means "no access".
function ops_area_def($area) {
    $inspPack = !function_exists('accredited_pack_on') || accredited_pack_on();
    $fx = fn($f) => function_exists($f);
    // A positive integer or null. Never let a count query break the page.
    $num = function ($fn) { try { $v = (int)$fn(); return $v > 0 ? $v : null; } catch (Throwable $e) { return null; } };

    $sections = [];
    // Start a new (optionally labelled) section.
    $sec = function ($label = '') use (&$sections) { $sections[] = ['label' => $label, 'tiles' => []]; };
    // Append a tile to the current section. $count -> a badge; $tone one of
    // 'red' | 'amber' | 'green' | '' (neutral). $ext opens in a new tab.
    $t = function ($show, $icon, $label, $route, $desc = '', $count = null, $tone = '', $ext = false) use (&$sections) {
        if (!$show) return;
        //  Plan 42 step A — a screen whose feature is switched off is not a tile.
        if (!$ext && function_exists('feat_on') && !feat_on($route)) return;
        //  Owner, 7 Dec 2026 — a tile is drawn only if its screen lets this person in: the same door
        //  check every link on the page passes (route_door_ok), so a tile can never lead to a refusal.
        if (!$ext && function_exists('route_door_ok') && !(function_exists('is_master') && is_master()) && !route_door_ok($route)) return;
        if (empty($sections)) $sections[] = ['label' => '', 'tiles' => []];
        $sections[count($sections) - 1]['tiles'][] = [
            'icon' => $icon, 'label' => $label, 'route' => $route, 'desc' => $desc,
            'count' => $count, 'tone' => $tone, 'ext' => $ext,
        ];
    };

    switch ($area) {
        case 'marketplace':
            // Connect — the technical-manpower marketplace, dissolved into EXAACT.
            // The whole area appears only when the module is enabled and the
            // viewer is coordinator/master (connect_market_can). One integrated
            // area, cleanly optional.
            $title = 'Marketplace'; $icon = '🧑‍🏭';
            //  Owner, 10 Nov 2026 — "Marketplace seems ... not understood and very
            //  very complex". The fourteen tiles sat in one list, daily work mixed
            //  with one-time setup and back-office desks. They are now grouped by
            //  what the person is trying to do, and the page says how it works.
            $sub = 'When you have no one free for a job: 1 · post what you need → 2 · people apply, or you invite them → 3 · shortlist and award → 4 · record the booking → 5 · they work, you approve their vouchers, bill the client and rate them.';
            $routes = ['connect-requirements','connect-requirement','connect-concierge','connect-talent','connect-orgs','passport-share','connect-taxonomy','connect-taxonomy-admin','connect-qualifications','connect-verify','connect-messages','connect-channels','connect-bench','connect-analytics','rating-disputes','access-requests','connect-identity','connect-source','connect-capabilities'];
            $on = $fx('connect_market_can') && connect_market_can();
            if ($on) {
                $sec('Hire people');
                $t(true, '📋', 'Marketplace requirements', '/connect-requirements', 'Post what you need and follow each one from open to awarded and billed.',
                    $num(fn() => $fx('cx_market_summary') ? (cx_market_summary()['open'] ?? 0) : 0), 'green');
                $t(true, '💬', 'Guided post', '/connect-concierge', 'Not sure what to write? Answer five questions and it is posted for you.');
                $t(true, '🔎', 'Find professionals', '/connect-talent', 'Search the people who listed themselves, and invite them to a requirement.',
                    $num(fn() => $fx('connect_pro_pool_count') ? connect_pro_pool_count() : 0));
                $t(true, '✉️', 'Messages', '/connect-messages', 'Chat with applicants, one thread per requirement.',
                    $num(fn() => $fx('connect_msg_staff_unread') ? connect_msg_staff_unread() : 0));

                $sec('Your people and partners');
                $t(true, '🏗️', 'Agency bench', '/connect-bench', 'People an agency keeps ready for you — allocate them to a requirement.');
                //  Point 14 / D (owner, 17 Nov 2026) — no "Team passports" tile:
                //  passports are for Marketplace professionals; a company's own
                //  team members do not have one (/passport-share now says so).

                $sec('Checks and trust');
                $t(true, '✅', 'Verification desk', '/connect-verify', 'Check the certificates and identity people upload, then verify or reject.',
                    $num(fn() => $fx('connect_verify_pending_count') ? connect_verify_pending_count() : 0), 'amber');
                $t(true, '⚖️', 'Rating complaints', '/rating-disputes', 'Ratings someone says are unfair — look into them and decide.',
                    $num(fn() => $fx('cx_rating_disputes_open_count') ? cx_rating_disputes_open_count() : 0), 'amber');
                $t(is_master(), '🔑', 'Access requests', '/access-requests', 'People who signed up for a company you already work with — decide, then invite them the usual way.',
                    $num(fn() => $fx('connect_access_requests_count') ? connect_access_requests_count() : 0), 'amber');

                $sec('Set up (once)');
                $t(true, '🏭', 'Industry lists', '/connect-taxonomy', 'Sectors, equipment, materials, disciplines, standards and certifications people choose from.');
                $t(true, '🎓', 'Qualifications and roles', '/connect-qualifications', 'The ITI → diploma → engineer ladder, job families and roles.');
                $t(true, '📲', 'Alerts (WhatsApp / SMS / e-mail)', '/connect-channels', 'What message goes out when, and the log of what was sent.');
                $t(is_master(), '🏢', 'Organisations', '/connect-orgs', 'Companies and agencies on the marketplace, and what each may do.',
                    $num(fn() => $fx('connect_org_pending_count') ? connect_org_pending_count() : 0), 'amber');

                $sec('Insight');
                $t(true, '📊', 'Market figures', '/connect-analytics', 'Requirements vs people, how fast jobs are filled, rates paid.');
            }
            break;
        case 'sales':
            $title = 'Sales'; $icon = '🎯';
            $sub = 'Leads, ' . Tlp('opportunity') . ', ' . strtolower(THP('inquiry')) . ', ' . strtolower(THP('quote')) . ' and the pipeline.';
            $routes = ['sales','sales-home','sales-today','sales-board','sales-dashboard','sales-lead','sales-log','sales-visit','site-visits','sales-orders','sales-renewals','sales-targets','sales-settings','leads','lead','opportunities','opportunity','inquiries','inquiry','quotes','quote','pipelines','pipeline','approvals','stage-gates','ads-roi','project-costings','project-costing','project-costing-heads','preorder-checklist','templates'];
            //  Plan 42 step C (owner, 18 Nov 2026) — the owner's Excel CRM: start here.
            $sxOk = $fx('sx_can') && sx_can();
            $sec('Start here');
            $t($sxOk, '🏠', 'Sales home', '/sales-home', 'Right now, your daily routine, where to go and data health.');
            $t($sxOk, '⏰', 'Today', '/sales-today', 'Every follow-up, stale deal, payment and renewal due — worked top to bottom.');
            $t($sxOk, '🧭', 'Pipeline board', '/sales-board', 'Every open lead and deal by stage.');
            $t($sxOk && (!$fx('crmdash_can') || crmdash_can()), '📊', 'Sales dashboard', '/sales-dashboard', 'Leads, wins, win rate, forecast, targets, sources, losses and collections.');
            $t($sxOk && $fx('leads_can_edit') && leads_can_edit() && (!$fx('leads_works_leads') || leads_works_leads()), '➕', 'New lead', '/sales-lead', 'Company, mobile, source — saved in seconds.');
            $t($sxOk, '💰', 'Orders & payments', '/sales-orders', 'Orders won, billed, received and overdue.');
            $t($sxOk, '🔁', 'Renewals', '/sales-renewals', 'Contracts ending soon, by days left.');
            $t($sxOk, '🎯', 'Targets', '/sales-targets', 'Monthly target per person and what was won.');
            $t($sxOk && $fx('sx_settings_can') && sx_settings_can(), '⚙️', 'Sales settings', '/sales-settings', 'Follow-up days, weekly off, who gets new leads.');
            //  Owner, 7 Dec 2026 — marketing site visits: record one (phone first) and the register management reads.
            $t($fx('sv_can_log') && sv_can_log(), '📍', 'New site visit', '/sales-visit', 'At the customer: whom you met, when, why, what was said, next step.');
            $t($fx('sv_can_open') && sv_can_open(), '🗺️', 'Site visits', '/site-visits', 'Every marketing visit — who went, whom they met, when, for how long, and what happens next.');
            //  Owner, 7 Dec 2026 — the Ads Pro page opens read-only for everyone who sees leads; its tile sat
            //  only under Admin (for those who change it), so they had no way to it. Shown here for them.
            $t($sxOk && $fx('ads_can_view') && ads_can_view() && !($fx('ads_can_manage') && ads_can_manage()), '📢', 'Ads Pro connection', '/adspro', 'Where advertising leads come from and when they last synced.');
            $sec('Records');
            //  The ONE client register (Directory → Clients), opened with Sales columns.
            $t($sxOk && can('mod.clients.view'), '🏢', T_REG('client'), '/clients?view=sales', 'The one customer list — open deals, won this year, owed, last contact.');
            $t($fx('leads_can_view') && leads_can_view(), '🎯', 'Leads', '/leads', 'A company worth pursuing — before any specific job.',
                $num(fn() => $fx('leads_due_count') ? leads_due_count() : 0), 'amber');
            //  The deals and pipelines screens sit behind the Leads module's own route
            //  gate (ops_route_module_map), so the tile asks the same question.
            $t($fx('opp_can_view') && opp_can_view() && can('mod.leads.view'), '💡', TP('opportunity'), '/opportunities', 'A live deal you are working to win or lose.');
            $t(can('mod.inquiries.view'), '📨', THP('inquiry'), '/inquiries', 'A specific request to quote — a ' . strtolower(Tl('quote')) . ' is raised from it.',
                $num(fn() => $fx('inquiries_due_count') ? inquiries_due_count() : 0), 'amber');
            $t(can('mod.quotes.view'), '📝', THP('quote'), '/quotes', 'Quotations, revisions and approvals.',
                $num(fn() => $fx('quotes_awaiting_contract_count') ? quotes_awaiting_contract_count() : 0), 'amber');
            // R11 — document / template library for marketing (crm.template.manage) moved
            // here from Admin, so a marketing manager reaches it in Sales — where their work
            // is — instead of via an Admin area that implied administrative power.
            // M11 — name the destination and ask for it explicitly, so the Sales tile
            // always opens quotation templates and the Reporting tile always opens
            // report templates. One authoritative route, two unambiguous doors.
            $t(can('crm.template.manage') || is_master(), '📝', ucfirst(Tl('quote')) . ' templates', '/templates?kind=quote', 'Letter and covering-note templates for ' . Tlp('quote') . '.');
            $t(is_master() || can('settings.manage') || can('crm.quote.approve'), '🧭', 'Set up Sales', '/sales-setup', 'A few plain questions: who approves ' . Tlp('quote') . ', and how requests are reviewed.');
            $t(is_master() || can('settings.manage') || can('crm.quote.approve'), '☑', 'Pre-order checklist', '/preorder-checklist', 'Enquiry / tender / contract review before a quote is approved.');
            $t(function_exists('pc_can') && pc_can(), '🧮', 'Project costing', '/project-costings', 'Team cost build-ups → man-month / man-day / lump rates and margin.');
            $t($fx('gate_can_view') && gate_can_view(), '🛂', 'Approvals', '/approvals', 'Deals held at a stage gate.',
                $num(fn() => $fx('gate_pending_count') ? gate_pending_count() : 0), 'amber');
            // Sales dashboard now lives under Insights (one dashboards home).
            $t($fx('pipe_can_view') && pipe_can_view() && can('mod.leads.view'), '🪜', 'Pipelines & funnels', '/pipelines', 'Stages and conversion.');
            $t($fx('roi_available') && roi_available() && $fx('roi_can') && roi_can(), '💸', 'Advertising return', '/ads-roi', 'Spend against leads produced.');
            break;

        // Stage 6 Combination Engine: the quality area's ISO/inspection registers
        // ($inspPack tiles) show only when the operating company does inspection —
        // a pure recruiter/staffer never sees them. Permissive until an operating
        // company is designated. (connect_cap_owner_does_inspection, connect_capability.php)
        case 'quality':
            $title = 'Quality & Accreditation'; $icon = '🛡️';
            $sub = 'Two halves: the everyday quality work you touch during jobs, and the accreditation registers an assessor asks for.';
            $routes = ['quality','equipment','samples','sample','methods','method','drules','drule','cdocs','cdoc','risks','risk','retention','disclosure','competence','impartiality','complaints','complaint','satisfaction','confidentiality','conf-breach','site-docs','report-reviews','ncr','issues','departures','hold-points','capa','internal-audits','internal-audit','management-reviews','management-review','evidence-review','data-control','identity','sla-targets'];
            if (function_exists('connect_cap_owner_does_inspection')) $inspPack = $inspPack && connect_cap_owner_does_inspection();

            // ── Everyday quality — the things you touch during live jobs. ──
            $sec('Everyday quality');
            $t(can('mod.complaints.view'), '📮', 'Complaints & appeals', '/complaints', 'Complaints and appeals register.',
                $num(fn() => $fx('cmp_all') ? count(cmp_all(['status' => 'OPEN'])) : 0), 'amber');
            $t($fx('rcr_can_view') && rcr_can_view(), '📬', 'Client acceptance', '/report-reviews', 'Reports accepted or rejected.',
                $num(fn() => $fx('rcr_counts') ? rcr_counts()['rejected'] : 0), 'red');
            $t($fx('sat_can_view') && sat_can_view(), '⭐', 'Customer satisfaction', '/satisfaction', 'Surveys and follow-up.',
                $num(fn() => $fx('sat_summary') ? sat_summary()['followup'] : 0), 'amber');
            $t($fx('sample_can_view') && sample_can_view(), '📦', 'Items & samples', '/samples', 'Items received for verification.',
                $num(fn() => $fx('sample_counts') ? sample_counts()['open'] : 0), 'amber');
            $t($fx('hwp_can_view') && hwp_can_view(), '✋', 'Hold & witness points', '/hold-points', 'Points where work pauses for us.',
                $num(fn() => $fx('hwp_open_all') ? count(hwp_open_all($fx('scope_offices') && is_array(scope_offices()) ? scope_offices() : null)) : 0), 'amber');
            $t($inspPack && $fx('trust_can_review') && trust_can_review(), '📍', 'Evidence review', '/evidence-review', 'Field evidence awaiting review.',
                $num(fn() => $fx('trust_readiness') ? trust_readiness()['pending'] : 0), 'amber');
            // Issues, NCRs, corrective actions and departures are one family — now
            // one tabbed workspace. The tile lands on the umbrella Issue register
            // and the tab strip carries you across NCR / CAPA / Departures. The
            // count badge is open nonconformities, the thing worth chasing.
            //
            //  AUDIT 2026-10, measured: this tile was offered on ncr OR capa but
            //  always pointed at an NCR-gated route, so a Branch Manager,
            //  Operation Manager and Coordinator — who hold capa and not ncr —
            //  were each shown a door that answered 403. Three roles, one dead
            //  end, and "the screen does not work" is exactly how it reads.
            //
            //  The tile now goes where the person can actually go, and says what
            //  they will actually find. Nobody gains or loses a right here: a
            //  CAPA-only reader kept their only link to /capa, which gating the
            //  tile on mod.ncr.view would have taken away.
            $ncrOk = can('mod.ncr.view');
            $t($inspPack && ($ncrOk || can('mod.capa.view')), '⚠',
                $ncrOk ? 'Nonconformity workspace' : 'Corrective actions',
                $ncrOk ? (($fx('ncdca_enabled') && ncdca_enabled()) ? '/issues' : '/ncr') : '/capa',
                $ncrOk ? 'Issues, NCRs, corrective actions and departures — one screen with tabs.'
                       : 'Corrective actions raised against nonconformities.',
                //  The badge counts open NONconformities. Showing it to somebody
                //  who may not open one is a number they cannot act on, so a
                //  CAPA-only reader gets no badge rather than a false errand.
                $ncrOk ? $num(fn() => $fx('ncr_counts') ? ncr_counts()['open'] : 0) : null, 'red');

            // ── Accreditation registers — the set-once/periodic records an assessor asks for. ──
            $sec('Accreditation registers');
            $t($inspPack && can('mod.equipment.view'), '📏', 'Equipment & calibration', '/equipment', 'Instruments and calibration status.');
            $t($fx('method_can_view') && method_can_view(), '📚', 'Method library', '/methods', 'Standards and methods applied.');
            $t($fx('drule_can_view') && drule_can_view(), '⚖️', 'Decision rules', '/drules', 'Statements of conformity rules.');
            $t($fx('cdoc_can_view') && cdoc_can_view(), '📄', 'Controlled documents', '/cdocs', 'The controlled document set.',
                $num(fn() => $fx('cdoc_counts') ? cdoc_counts()['review_due'] : 0), 'amber');
            $t($fx('retention_can_view') && retention_can_view(), '🗄️', 'Retention schedule', '/retention', 'How long records are kept.');
            $t($inspPack && can('mod.datacontrol.view'), '🗃', 'Data & information control', '/data-control', 'Information management controls.');
            $t($fx('risk_can_view') && risk_can_view(), '🎲', 'Risks & opportunities', '/risks', 'The risk register.',
                $num(fn() => $fx('risk_counts') ? risk_counts()['high'] : 0), 'red');
            $t($inspPack && can('mod.competence.view'), '🎓', 'Competence & authorisation', '/competence', 'Training, assessment and authorisation.',
                $num(fn() => $fx('competence_due_counts') ? (competence_due_counts()['expired'] ?? 0) : 0), 'red');
            $t($inspPack && can('mod.impartiality.view'), '⚖️', 'Impartiality', '/impartiality', 'Threats to impartiality and controls.');
            $t($fx('disclosure_can_view') && disclosure_can_view(), '📢', 'Disclosure consent', '/disclosure', 'Consents to disclose.',
                $num(fn() => $fx('disclosure_counts') ? disclosure_counts()['pending'] : 0), 'amber');
            $t($inspPack && can('mod.audits.view'), '🔍', 'Internal audits', '/internal-audits', 'The internal audit programme.');
            $t($inspPack && can('mod.audits.view'), '🏛', 'Management review', '/management-reviews', 'Management review records.');
            $t(can('mod.confidentiality.view') || can('mod.identity.view') || is_master_of(['confidentiality','identity']), '🔒', 'Confidentiality', '/confidentiality', 'Undertakings, NDAs and breaches.',
                $num(fn() => $fx('conf_open_breach_count') ? conf_open_breach_count() : 0), 'red');
            $t($fx('sitedocs_can_view') && licence_enabled('operations') && sitedocs_can_view(), '🛂', 'Site entry documents', '/site-docs', 'Papers needed for site access.');
            $t(can('mod.identity.view') && $fx('iddoc_can_view') && iddoc_can_view(), '🪪', 'Identity documents', '/identity', 'ID that gates site access.');
            // R11 — SLA / turnaround targets moved here from Admin. It is a
            // service-delivery setting, not core administration, so surfacing it here
            // stops it forcing coordinators and asst. managers into the Admin area
            // (which implied administrative power they do not have).
            $t(can('settings.manage') || is_master() || ($fx('is_coordinator_level') && is_coordinator_level()), '⏳', 'SLA targets', '/sla-targets', 'Turnaround targets for service delivery.');
            // Client & vendor portal administration now lives under Directory (it is
            // portal admin, not a quality register). Analytics lives under Insights;
            // the duplicate that was here is parked in Admin.
            break;

        // Stage 6 Combination Engine: the inspection Reporting area shows only when
        // the operating company's capabilities produce reports (inspection work or
        // freelance-inspector supply). Permissive until an operating company is set.
        case 'reporting':
            $title = 'Reporting'; $icon = '📑';
            $sub = 'Where inspection reports are written, endorsed, expedited and the formats that govern them.';
            $routes = ['reporting','documents','document','endorsements','endorsement','vendors','vendor-profile','expediting','expediting-projects','writing-assistant','phrase-library','learning'];
            if ((!function_exists('connect_cap_owner_shows') || connect_cap_owner_shows('reporting')) && can('mod.idems.view')) {
                $sec('Reports');
                $t(true, '📑', T_REG('report'), '/documents', 'The report register.',
                    $num(fn() => $fx('idems_awaiting_my_approval_count') ? idems_awaiting_my_approval_count() : 0), 'amber');
                $t(can('mod.idems.edit') || is_master_of('idems'), '➕', ucfirst(T_NEW('report')), '/document-new', 'Start a new report.');
                $t(true, '✅', T_REG('endorsement'), '/endorsements', 'Manufacturer document endorsements.');
                // Vendor register lives under Directory; the duplicate that was here is parked in Admin.

                $sec('Expediting');
                $t(!$fx('svc_globally_active') || svc_globally_active('EXPEDITING'), '🚚', 'Expediting register', '/expediting', 'Chasing vendor delivery.');
                $t(!$fx('svc_globally_active') || svc_globally_active('EXPEDITING'), '🗂️', 'Project delivery', '/expediting-projects', 'Multi-vendor projects by milestone.');

                $sec('Writing');
                $t(true, '✒️', 'Technical writing', '/writing-assistant', 'Phrase library and writing help.');
                $t(true, '🧠', 'Learning insights', '/learning', 'Suggestions learned from past reports.');
                // Approver mapping, Approval rules, Document templates and the audit
                // trail are set-once configuration — they now live under Admin so
                // Reporting stays about writing reports.

                // "Governance" (the data-protection and cyber-security checklist and
                // the incident register) is not about inspection reports, which is why
                // it confused the owner here (MOD-REP, 9 Nov 2026). It now sits in
                // Admin → "Data protection & security", for the same people.
            }
            break;

        case 'money':
            $title = 'Money'; $icon = '💰';
            $sub = 'From what is waiting to be billed, through invoices and money in, to the profit each ' . strtolower(Tl('sbu')) . ' makes.';
            $routes = ['money','invoicing','to-bill','invoices','invoice','receipts','receipt','receivables','tally','profitability','sbu-pl','office-finance','cost-run','call-profit','billable-events','revenue-reconciliation','cost-reconciliation','reimbursable-dedup'];
            $sec('Billing');
            // Revamp P4 — the operational→commercial bridge: approved work on its
            // way to an invoice, so nothing done is lost before it is billed.
            if (can('mod.invoicing.view') && $fx('billable_can') && billable_can()) {
                $t(true, '🧾', 'Billable events', '/billable-events', 'Approved operational work waiting to be invoiced.',
                    $num(fn() => $fx('billable_pending_count') ? billable_pending_count() : 0), 'amber');
            }
            // A quick per-job tracker (invoiced? paid? credit received?) that feeds
            // profitability — kept as its own tile because everyone uses it.
            $t(can('mod.invoicing.view'), '💳', 'Invoice tracker', '/invoicing', 'Tick each job: invoiced, paid, inter-office credit.');
            //  Owner, 4 Dec 2026: the inter-office credit page, for Finance too (its own gate).
            $t($fx('credit_page_can') && credit_page_can(), '⇄', 'Inter-office credit', '/inter-office-credit', 'Credit to receive from and give to other offices, and the calls behind each amount.');
            // The five accounts screens are now one tabbed workspace — bill closed
            // work, raise invoices, match money in, watch ageing, export to Tally.
            // Every route still resolves; the tab strip carries you across them.
            if (can('mod.invoicing.view') && (can('finance.reconcile') || can('data.credit') || is_master())) {
                $t(true, '🧾', 'Billing workspace', '/to-bill', 'Bill, invoice, collect, age and export — one screen with tabs.');
            }
            $t($fx('books_switch_ready') && books_switch_ready(), '📗', 'Accounts & GST ↗', ($fx('books_app_url') ? books_app_url() : '#'), 'Open MGH Books, already signed in.', null, '', true);
            // Revamp §29 — where the legacy invoice snapshot disagrees with the ledger.
            $t(($fx('can_see_salary') && can_see_salary()) || can('finance.reconcile') || can('data.revenue') || is_master(), '⚖️', 'Revenue reconciliation', '/revenue-reconciliation', 'Where a job’s legacy invoice figure disagrees with the books ledger.',
                $num(fn() => $fx('revrecon_count') ? revrecon_count() : 0), 'amber');

            // Costs & margins — moved here from Admin so all of money lives together.
            $sec('Costs & margins');
            //  Owner, 10 Dec 2026 (V68-E): the screen people open first — one line per job — leads
            //  the section; it used to sit last, under an often-empty contract-number register.
            $t(can('mod.profitability.view'), '🧾', 'Profit by ' . strtolower(Tl('call')), '/call-profit', 'What each inspection made — one line per job.');
            $t(can('mod.profitability.view'), '📊', T('sbu') . ' profit & loss', '/sbu-pl', 'P&L by business unit — is the branch ahead?');
            $t(can('mod.profitability.view'), '💹', T_REG('boss'), '/profitability', 'Profit and margin by ' . Tl('boss') . '.');
            $t(can('mod.overheads.view'), '📐', TH('office') . ' costs & overheads', '/office-finance', 'Per-office cost model.');
            $t(can('mod.overheads.view'), '🧮', 'Month-end cost run', '/cost-run', 'Roll up costs for the month.');
            // Revamp P8 — where a job's legacy sub-contractor cost disagrees with what a committed cost run put in the ledger.
            $t(($fx('can_see_salary') && can_see_salary()) || can('finance.reconcile') || can('data.revenue') || is_master(), '⚖️', 'Cost reconciliation', '/cost-reconciliation', 'Where a job’s legacy sub-contractor cost disagrees with the committed cost ledger.',
                $num(fn() => $fx('costrecon_count') ? costrecon_count() : 0), 'amber');
            // Revamp P8 — reimbursables recorded on both doors (closure expenses + inspector voucher); reconcile before profit is trusted.
            $t(($fx('can_see_salary') && can_see_salary()) || can('finance.reconcile') || can('mod.profitability.view') || is_master_of(['profitability','reconcile']), '🧾', 'Reimbursable duplication', '/reimbursable-dedup', 'Jobs whose reimbursables are recorded on both doors — reconcile so profit is not double-charged.',
                $num(fn() => $fx('cost_dualwrite_count') ? cost_dualwrite_count() : 0), 'amber');
            break;

        case 'insights':
            $title = 'Insights'; $icon = '📊';
            $sub = 'One home for every dashboard — role views, the sales view, the management overview and the live analytics hub.';
            $routes = ['insights','reports','analytics','analytics-kpis','analytics-quality','analytics-drill','crm-dashboard','mis'];
            $t(can('mod.reports.view'), '📊', 'Dashboards', '/reports', 'Role dashboards across the business.');
            // The analytics hub was buried under Quality and hard to find; surface it here too.
            $t($fx('tapi_can') && tapi_can(), '📈', 'Analytics & performance', '/analytics', 'KPI cards, trends and drill-down.');
            // Dashboards gathered here from Sales and Admin so there is one home for them.
            $t($fx('crmdash_can') && crmdash_can(), '📈', 'Sales funnel report', '/crm-dashboard', 'The funnel, win rates, stuck deals and why we lose — over the last 30 days to 2 years.');
            $t(licence_enabled('operations') && $fx('mis_can') && mis_can(), '📉', 'Management dashboard', '/mis', 'The MIS overview.');
            break;

        case 'directory':
            $title = 'Directory'; $icon = '🏢';
            $sub = 'The people and companies the work is done with — and the portals they sign in to.';
            $routes = ['directory','activities','clients','client','vendors','vendor','client-holds','asset-register','duplicates','portal-users','vendor-users'];
            $t($fx('act_can_view') && act_can_view(), '🕘', 'Activity', '/activities', 'A timeline of what happened.');
            $t(can('mod.clients.view'), '🏢', T_REG('client'), '/clients', 'The client register.');
            $t(can('mod.vendors.view'), '🚚', T_REG('vendor'), '/vendors', 'The vendor register.');
            $t(is_master() || can('settings.manage') || ($fx('is_coordinator_level') && is_coordinator_level()), '⛔', 'Client holds', '/client-holds', 'Put a client on hold (with a reason) before ordering.');
            $t(($fx('is_admin_level') && is_admin_level()) || can('mod.clients.edit') || can('mod.vendors.edit'),
               '🔍', 'Find duplicates', '/duplicates',
               'Companies recorded twice — review and merge them.');   // M11 — was reachable only by typing the address
            $t($fx('asset_can_view') && asset_can_view(), '📦', 'Asset issuance', '/asset-register', 'Stamps, diaries, safety gear & devices issued to engineers — acknowledged and tracked.');

            // Portal administration — moved here from Quality (it manages the people
            // who sign in to the client/vendor portals, not a quality register).
            $sec('Portals');
            $t(can('mod.portal.view'), '🌐', 'Client portal', '/portal-users', 'Client portal users and requests.',
                $num(fn() => $fx('portal_requests_all') ? count(portal_requests_all('NEW')) : 0), 'amber');
            $t(can('mod.portal.view'), '🏭', 'Vendor portal', '/vendor-users', 'Vendor portal access.');
            break;

        case 'admin':
            $title = 'Admin'; $icon = '⚙️';
            $sub = 'For administrators: masters, people, access, licensing and system configuration.';
            $routes = ['admin','report-types','report-type-edit','irn-rules','compliance','incidents','incident','incident-new','incident-edit','consents','data-requests','workspace/setup','workspace/setup/modules','masters','m/','lookups','custom-fields','cforms','cform','form-designer','ai-forms','users','user-new','user-edit','hierarchy','access','who-can','who-can-person','role-workspaces','adspro','sso','licence','product-package','pricing-usage','settings','terminology','service-scope','service-formats','company-profile','backup','ai-settings','books-bridge','approvals-setup','voucher-rules','approver-map','approval-rules','idems-approval-rules','templates','report-templates','audit-log'];

            // Phase 1 — the Company Setup Cockpit is the single front door to all
            // configuration below. Shown first so a non-technical admin starts here.
            $sec('Set up your workspace');
            $t(($fx('cockpit_can') && cockpit_can()), '🚀', 'Company setup', '/workspace/setup', 'Configure your whole workspace in one place — features, forms, dropdowns, people, wording and setup health.');
            //  THE JOB, NAMED AS THE JOB.
            //
            //  Turning a part of the software on or off already existed, and
            //  worked, at /workspace/setup/modules — but the only way in was a
            //  tile called "Company setup", so an owner looking for modules
            //  could not find it and reported there was no such control at all
            //  (UAT 1.6.3). A menu should name the job somebody came to do, in
            //  the words they would use for it. Same screen, one honest door.
            $t(($fx('cockpit_can') && cockpit_can()), '🧰', 'Modules & features', '/workspace/setup/modules',
               'Turn parts of the software on or off for your company — Operations, Sales, Money, Recruitment and the rest.');

            $sec('Masters');
            $t(can('mod.masters.view'), '📋', 'Masters', '/masters', 'The lists behind every dropdown.');
            // Office costs, month-end cost run, business-unit P&L and profit-by-call
            // now live under Money (all of money in one place).
            // Management dashboard (MIS) now lives under Insights (one dashboards home).

            $sec('People');
            $t(can('mod.users.view'), '👥', T_REG('user'), '/users', 'People who can sign in.');
            $t(can('mod.users.view'), '🗂️', 'Organisation', '/hierarchy', 'The reporting hierarchy.');
            //  "Who can do what" (batch B, owner 21 Nov 2026) replaces the Roles &
            //  permissions tile: roles, people and branches on one screen. The old
            //  screen stays reachable from it ("Old layout") for one release.
            $t(is_master() || (can('mod.users.view') && (can('users.manage.branch') || can('users.manage.global'))),
               '🔐', 'Who can do what', '/who-can', 'Roles, people and branches — what each can see and do.');
            $t(is_master(), '🧭', 'Role workspaces', '/role-workspaces', 'Per-role landing page & quick-access launchpad.');
            $t($fx('sso_on') && (can('users.manage.global') || is_master()), '🔑', 'Single sign-on', '/sso', 'Identity provider settings.');

            $sec('Configuration');
            $t(can('mod.settings.view') && can('settings.manage'), '⚙️', 'System settings', '/settings', 'Company-wide settings and terminology.');
            $t(is_master() || can('settings.manage'), '💾', 'Backup & restore', '/backup',
               'Download a copy of this workspace, or restore one.');   // M11 — was reachable only by typing the address
            $t(is_master() || can('settings.manage'), '🤖', 'AI settings', '/ai-settings',
               'Connect and tune the assistant used by the form and document builders.');   // M11 — same
            $t(can('settings.manage'), '🔤', 'Terminology / wording', '/terminology', 'Rename what things are called on every screen — e.g. “Requirement”, “Candidate”, “Client” — to match your business.');
            $t(($fx('fd_can') && fd_can()), '🧱', 'Form Designer', '/form-designer', 'Build your Requirement & Candidate forms end to end — add or delete a field, create a dropdown with its options, rename, reorder, hide or require — all on one screen, no coding.');
            $t(($fx('fd_can') && fd_can() && (!$fx('licence_enabled') || licence_enabled('hr'))), '✨', 'Build forms with AI', '/ai-forms', 'Describe your recruitment process and let AI suggest the extra fields and dropdown lists to capture it — you review and approve before anything is added.');
            // Service scope and its report formats are field-operations / inspection
            // concepts (which inspection services are offered, and the report format
            // each allocates). They belong to the Operations and Reporting modules —
            // gate them there so a Recruitment-only company (both modules off) is not
            // shown inspection configuration it can never use. A bare is_master()
            // here used to walk straight past the licence and surface both tiles.
            $t(licence_enabled('operations') && (can('settings.manage') || is_master()), '🧩', 'Service scope', '/service-scope', 'Which services are offered and where.');
            $t(licence_enabled('reporting') && (can('settings.manage') || is_master()), '📄', 'Report formats by service', '/service-formats', 'The report format each service allocates.');
            // R11 — SLA targets moved to Quality (service delivery) so it no longer pulls
            // coordinators / asst. managers into Admin. See the 'quality' area above.
            $t(can('settings.manage') || is_master(), '🏢', 'Company profile', '/company-profile', 'Legal name, logo and details.');
            //  Expense setup (owner, 18 Nov 2026): "not accessible directly" — its own tile.
            $t($fx('exp_settings_can') && exp_settings_can() && (!$fx('licence_blocks') || !licence_blocks('mod.vouchers.view')),
               '🧾', 'Expense setup', '/voucher-rules', 'Claim period, expense types, bands (company policy) and each person\'s personal allowances.');

            //  APPROVALS IS NOT REPORT CONFIGURATION.
            //
            //  The one Approvals entry was dropped into the existing "Report
            //  configuration" section, because that is where the quote & report
            //  approval tile it replaced had always lived. But the entry it
            //  became reaches recruitment, quotations, reports AND delegation,
            //  so filing it under reporting tells an administrator looking for
            //  hiring approvals to look somewhere they have no reason to open.
            //  The owner found it there and asked, reasonably: "Really under
            //  reporting???" It gets its own heading.
            $sec('Approvals');
            //  UAT 1.7.3 — Admin carried TWO approval tiles and two more lived in
            //  other areas, so "where do I change who approves this?" had four
            //  answers in three places. One entry now, and it lists whichever of
            //  the four this person may actually open. The individual screens keep
            //  their routes and their own gates; only the way in is unified.
            $t(function_exists('apsetup_open') ? (bool) apsetup_open() : false,
               '✅', 'Approvals', '/approvals-setup',
               'Who signs off what — recruitment, quotations, reports and delegation, in one place.',
               $num(fn() => $fx('appr_cond_unarmed_count') ? appr_cond_unarmed_count() : 0), 'amber');

            $sec('Report configuration');
            //  TWO SCREENS WERE BOTH CALLED "Approval rules".
            //
            //  This one routes QUOTES and REPORTS. A second, at /recruit-approvals
            //  under Operations, routes RECRUITMENT and carries the Review Required
            //  triggers. Same name, two areas, different jobs — so an owner opened
            //  this one, saw only quotes and reporting, and reported that
            //  recruitment approvals did not exist (UAT 1.7.1), and separately
            //  could not find the Review Required switch at all (UAT-G6B-01).
            //  R-14 a third time. Each screen is now named for what it governs.
            //  (The quote & report tile folded into the Approvals entry above.)
            // R11 — the crm.template.manage grant moved to Sales (Document templates), so
            // holding only that permission no longer forces a marketing manager into Admin.
            $t(licence_enabled('reporting') && (can('idems.type.manage') || is_master()), '📝', 'Report templates', '/templates?kind=report', 'The report template library.');   // M11 — explicit destination
            $t(licence_enabled('reporting') && (can('idems.audit.view') || is_master()), '🛡️', 'Report audit trail', '/audit-log', 'Who changed what, and when.');
            // MOD-REP (owner, 9 Nov 2026) — "there is no direct access to report types
            // from Admin", nor to the IRN rules or the phrase library: all three were
            // reachable only through buttons on the report register. They are set-up
            // screens, so they are here too, each for exactly the people its own
            // handler already lets in (docs/02 row 18 — no permission changes).
            $t(licence_enabled('reporting') && (is_master() || can('idems.type.manage') || can('master.manage')), '🧾', 'Report types', '/report-types', 'The kinds of inspection report, their forms — and the ready-made report.');
            $t(licence_enabled('reporting') && (is_master() || can('idems.type.manage')), '🔢', 'IRN numbering rules', '/irn-rules', 'How report numbers (IRN) are built, per branch.');
            $t(licence_enabled('reporting') && (is_master() || can('idems.type.manage') || can('master.manage')), '💬', 'Phrase library', '/phrase-library', 'Standard wording inspectors drop into reports.');

            $sec('Data protection & security');
            // Was the "Governance" tab under Reporting. India's IT Act, CERT-In
            // directions and the DPDP Act: a live checklist of what is met, and the
            // registers those laws ask for. Same gate as before (settings.manage).
            $t(is_master() || can('settings.manage'), '⚖️', 'Where we stand', '/compliance', 'Data-protection and cyber-security obligations, checked live.');
            $t(is_master() || can('settings.manage'), '🚨', 'Security incident register', '/incidents', 'Data breaches and cyber incidents — the 6-hour CERT-In clock.');
            $t(is_master() || can('settings.manage'), '✋', 'Consent register', '/consents', 'Who agreed to what use of their personal data.');
            $t(is_master() || can('settings.manage'), '📨', 'Personal-data requests', '/data-requests', 'People asking to see, correct or erase their data.');

            $sec('Super admin');
            $t($fx('superadmin_can') && superadmin_can(), '🛰️', 'Control panel', '/super-admin', 'Licence, seats, modules, subscription, tenants and system tools in one place.');
            $t($fx('superadmin_can') && superadmin_can(), '🏢', 'Companies', '/companies', 'Every company on the platform — plan, seats, modules, suspend and log in as. (Super-Admin.)');
            $t($fx('can_manage_tenants') && can_manage_tenants(), '🌐', 'Cloud workspaces & requests', '/tenants', 'Base address, workspace requests and the "Online registration" switch.');
            // Revamp P6 — pick which EXAACT this install is (TPIA / Staffing / Recruitment / Enterprise).
            $t($fx('product_package_can') && product_package_can(), '📦', 'Product package', '/product-package', 'TPIA, Staffing, Recruitment or Enterprise — set the pack & bundles in one click.');

            $sec('Connections');
            // Ads Pro is the advertising source that feeds the Sales pipeline (its
            // only consumer, Advertising return, lives under Sales). With Sales off
            // the connection is an orphan, so gate it to the Sales module — a
            // Recruitment-only company is not shown an advertising integration.
            $t(licence_enabled('sales') && $fx('ads_can_manage') && ads_can_manage(), '📢', 'Ads Pro connection', '/adspro', 'Connect the advertising source.');
            // Product licence is a platform-owner concern — never shown inside a
            // client company (its entitlement comes from its plan/subscription).
            $t($fx('superadmin_can') && superadmin_can() && $fx('lk_can_manage') && lk_can_manage(), '📜', 'Licence', '/licence', 'The product licence and its state.');
            // A cloud company's own plan: what it has, and buying modules / seats
            // online. A company on its free trial has no seat limit yet, and the
            // tile used to need one — so a trial company had no way in at all
            // (owner, test book ONB-046).
            $t($fx('billing_can_manage') && billing_can_manage() && $fx('setting_get')
                && ((int) setting_get('saas_seat_limit', 0) > 0 || ($fx('saas_is_selfserve') && saas_is_selfserve())),
                '💳', 'Your subscription', '/subscription', (function () {
                    $c = function_exists('saas_login_counts') ? saas_login_counts() : null;
                    return ($c && $c['limit'] > 0 ? 'Logins: ' . $c['limit'] . ' in your plan · ' . $c['used'] . ' created · ' . $c['left'] . ' left. ' : '')
                        . 'Your plan, its modules and logins, until when it runs — and changing it or paying online.';
                })());
            $t((can('settings.manage') || is_master()) && $fx('books_licensed') && books_licensed(), '📗', 'MGH Books', '/books-bridge', 'The accounts bridge.',
                $num(fn() => $fx('books_outbox_counts') ? (books_outbox_counts()['stuck'] ?? 0) : 0), 'red');

            // Parked-duplicates review complete: the two duplicate menu tiles
            // (Analytics under Quality, Vendors under Reporting) were dropped.
            // Both screens keep their canonical homes — Insights → Analytics and
            // Directory → Vendors — and their routes are untouched.
            break;

        default:
            return null;
    }

    // Drop any section that ended up empty (all its tiles were gated away).
    $sections = array_values(array_filter($sections, fn($s) => !empty($s['tiles'])));
    return ['key' => $area, 'title' => $title, 'icon' => $icon, 'sub' => $sub, 'sections' => $sections, 'routes' => $routes];
}

// Total visible tiles across all sections.
function ops_area_tile_count($area) {
    //  Not cached: the licence or a person's ticks can change within one request (and do, in the tests).
    $d = ops_area_def($area);
    if (!$d) return 0;
    $n = 0; foreach ($d['sections'] as $s) $n += count($s['tiles']);
    return $n;
}

//  Owner, 7 Dec 2026 — "once we tick any accessibility to any person … it should show that screen on
//  the dashboard and left navigation menu". The areas this person may open, in menu order, each with
//  how many of its screens they hold. The SAME test the left menu uses (ops_area_has), so the Home
//  strip and the menu can never disagree: tick a screen → its area appears in both; untick the last
//  one → it goes from both.
//  The Operations rail item has no tile list of its own (its Home is views/ops/operations_home.php), so its
//  rule lives here, asked by the menu and the Home strip alike.
function menu_shows_operations() {
    return (!function_exists('licence_enabled') || licence_enabled('operations'))
        //  The Operations home's own door (lib/tosrm.php ops_operations_home): Inspection calls or assignments,
        //  or the Operations desk. Vouchers / reconciliation alone opened a menu link that the page refused.
        && (can('mod.calls.view') || can('mod.jobs.view') || (function_exists('tosrm_ops_desk_can') && tosrm_ops_desk_can()))
        && (!function_exists('connect_cap_owner_shows') || connect_cap_owner_shows('operations'));
}
function home_area_list() {
    $T = fn($k, $d) => function_exists('TP') ? (TP($k) ?: $d) : $d;
    $sales = (function_exists('sx_can') && sx_can() && (!function_exists('feat_on') || feat_on('/sales-home'))) ? '/sales-home' : '/sales';
    $all = [
        ['sales', '🎯', 'Sales', $sales], ['marketplace', '🧑‍🏭', 'Marketplace', '/marketplace'],
        ['operations', '🛠️', 'Operations', '/operations'], ['quality', '🛡️', 'Quality & Accreditation', '/quality'],
        ['reporting', '📑', 'Reporting', '/reporting'], ['money', '💰', 'Money', '/money'],
        ['insights', '📊', 'Insights', '/insights'], ['directory', '🏢', 'Directory', '/directory'], ['admin', '⚙️', 'Admin', '/admin'],
    ];
    $out = [];
    foreach ($all as [$a, $ic, $label, $href]) {
        if ($a === 'operations') { if (menu_shows_operations()) $out[] = ['area' => $a, 'icon' => $ic, 'label' => $label, 'href' => $href, 'n' => null]; continue; }
        try { if (!ops_area_has($a)) continue; } catch (Throwable $e) { continue; }
        $out[] = ['area' => $a, 'icon' => $ic, 'label' => $label, 'href' => $href, 'n' => ops_area_tile_count($a)];
    }
    if (function_exists('can') && can('mod.hiring.view') && (!function_exists('connect_cap_owner_shows') || connect_cap_owner_shows('hr')))
        $out[] = ['area' => 'recruitment', 'icon' => '🧑‍💼', 'label' => 'Recruitment', 'href' => '/recruitment', 'n' => null];
    return $out;
}
//  The strip at the foot of Home: one box per area, opening that area's page of screens.
function home_screens_strip() {
    if (!function_exists('current_user') || !current_user()) return '';
    $path = rtrim((string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/'), '/');
    if (!in_array($path, ['', '/dashboard', '/home'], true)) return '';
    $list = home_area_list(); if (!$list) return '';
    $h = '<section class="panel hs-strip" aria-label="Your screens"><div class="hs-hd"><h3 style="margin:0">Your screens</h3>'
       . '<span class="muted" style="font-size:12px">Everything you have been given, by area</span></div><div class="hs-grid">';
    foreach ($list as $x)
        $h .= '<a class="hs-box" href="' . e($x['href']) . '"><span class="hs-ic" aria-hidden="true">' . $x['icon'] . '</span><span class="hs-tx"><b>' . e($x['label']) . '</b>'
            . ($x['n'] ? '<small>' . (int) $x['n'] . ' screen' . ((int) $x['n'] === 1 ? '' : 's') . '</small>' : '') . '</span></a>';
    return $h . '</div></section>';
}

// Does this user have any access to the area? Drives both the rail link and the
// route gate.
// A whole area belongs to a saleable module; when that module is not licensed,
// the area is gone — nav link AND route — no matter what individual tiles do.
// This closes a leak: dozens of tiles guard with a bare is_master(), which walks
// straight past the licence (see the note in lib/licence.php), so a master on a
// Recruitment-only install was still shown Sales, Operations, Quality and Money.
// Gating the area once, here, is the root-cause fix. Core areas (Admin, its
// Directory) and self-gating areas (Marketplace) are never touched, and on a
// full install every module is enabled so nothing changes.
function ops_area_licence_ok($area) {
    if (!function_exists('licence_enabled')) return true;
    switch ($area) {
        case 'sales':      return licence_enabled('sales');
        case 'operations': return licence_enabled('operations');
        case 'quality':    return licence_enabled('operations'); // accreditation packs are Operations access-modules
        case 'reporting':  return licence_enabled('reporting');
        case 'money':      return licence_enabled('money');
        case 'insights':   // pure analytics OVER other modules — hide only when none of them is on
            return licence_enabled('operations') || licence_enabled('sales')
                || licence_enabled('reporting')  || licence_enabled('money');
        default:           return true; // marketplace, directory, admin, hr/recruitment, …
    }
}
function ops_area_has($area) { return ops_area_licence_ok($area) && ops_area_tile_count($area) > 0; }

// The route prefixes that mark this area "current" in the rail.
function ops_area_routes($area) {
    $d = ops_area_def($area);
    return $d ? $d['routes'] : [$area];
}


// ---------------------------------------------------------------------------
//  B9-4 — an access OUTCOME instead of a silent bounce to the dashboard.
//
//  ops_require() flashes and redirects to "/", which is right for a deep action
//  route but wrong for a destination somebody deliberately navigated to: an
//  inspector tapping "Money" in the rail just reappeared on the home screen.
//  This renders a short explanation and offers somewhere they CAN go.
//
//  It changes no permission and opens no door. It is used only by the home
//  destinations (the area homes, the Operations home, the Command Centre);
//  every other ops_require() call site is untouched.
//
//  Two outcomes are distinguished, because they are genuinely different and the
//  application already models the difference:
//    · the module is not enabled for this workspace  → licence
//    · the module is on, but this role has nothing in it → role
//  Neither reveals a permission name, a count, or whether any record exists.
function ops_access_notice($title, $why, $sub = '') {
    http_response_code(403);
    $links = [['href' => '/', 'label' => 'Back to home', 'primary' => 1]];
    // My Work is open to anyone signed in, so it is always a safe offer.
    $links[] = ['href' => '/my-work', 'label' => 'My Work'];
    view('ops/access_notice', ['noticeTitle' => $title, 'noticeWhy' => $why, 'noticeSub' => $sub, 'noticeLinks' => $links]);
    return true;
}

// The outcome for an area home the viewer cannot open.
function ops_area_denied($area) {
    $def   = ops_area_def($area);
    $title = $def['title'] ?? ucfirst(str_replace('-', ' ', (string)$area));
    if (function_exists('ops_area_licence_ok') && !ops_area_licence_ok($area)) {
        return ops_access_notice($title, 'This area is not switched on for your organisation.');
    }
    return ops_access_notice($title, 'This area isn’t available to your role.');
}

// Render an area Home.
function ops_area_home($area, $method) {
    $def = ops_area_def($area);
    // B9-4 — explain rather than bounce. The decision itself is unchanged.
    if (!$def || !ops_area_has($area)) return ops_area_denied($area);
    view('ops/area_home', ['def' => $def]);
    return true;
}

// ============================================================================
//  AREA WORKSPACE BAR + PHONE BOTTOM BAR — shared by Sales and Operations
//  (owner, 22 Nov 2026 — Operations Batch 1, answers 1–3 and 5).
//
//  1. "Use the same [bar] to make it universal" — every area workspace (Sales,
//     Operations, and any area that adopts the kit later) draws the same dark
//     bar in the theme's own colour (app.css --area-bar). Which screens it lists
//     is read from the permission-filtered sources that already exist, never a
//     second list: ops_area_def() for the flat areas, ops_nav_index() for
//     Operations (whose home is its own handler, not an area definition).
//  2. "Make [the phone bottom bar] configurable — admin can set that." The
//     items of each area's phone bottom bar are a company setting
//     (area_bottom_bar), edited on Settings → Display & terms by whoever already
//     manages settings. A person still sees only the items they may open.
//  3. "Ease of access to punch in and punch out from mobile and laptop." The
//     bottom bar adds a Punch button for anyone who may punch TODAY under the
//     existing rules (lib/trust.php: a team-member record and a visit due today).
//     It drives the same punch bar at the top of the page — same photo, same
//     geofence, same server time. Nobody who could not punch before can now.
// ============================================================================

// Would the dispatcher's module gate let this person through this address? (ops_route_module_map)
function area_route_open($route) {
    $base = ltrim((string) strtok((string) $route, '?#'), '/');
    if ($base === '') return true;
    $mod = function_exists('ops_route_module_map') ? (ops_route_module_map()[$base] ?? null) : null;
    if ($mod === null && function_exists('ops_module_family')) $mod = ops_module_family($base);
    return !$mod || can("mod.$mod.view");
}
//  Owner, 7 Dec 2026 ("if under who does what we allow something is not at all updated"): ONE answer
//  to "would this person be let into this screen?", for every link the app draws. It asks what the
//  screen itself asks at its door: the module right (area_route_open, the dispatcher's map), the
//  licence, and — for a screen whose handler adds its own check — that very check (route_doors()).
//  Grants nothing and takes nothing: a link is shown exactly when its screen would open.
function route_doors() {
    $f = fn($n) => function () use ($n) { return function_exists($n) && $n(); };
    $c = fn(...$p) => function () use ($p) { foreach ($p as $x) if (function_exists('can') && can($x)) return true; return function_exists('is_master') && is_master(); };
    $tosrm = function () { return (function_exists('can') && can('mod.calls.edit')) || (function_exists('is_coordinator_level') && is_coordinator_level()) || (function_exists('is_master') && is_master()); };
    return [
        'inter-office-credit' => $f('credit_page_can'),        // lib/settlement.php ops_inter_office_credit
        'receivables'         => $f('ar_can'),                 // lib/receivables.php
        'users'               => $c('users.manage.branch', 'users.manage.global'),
        'user-new'            => $c('users.manage.branch', 'users.manage.global'),
        'portal-users'        => $f('portal_can_manage'),
        'vendor-users'        => $f('cvp_vendor_can_manage'),
        'ratings'             => $f('rating_can'),
        'activities'          => $f('act_can_view'),
        'site-docs'           => $f('sitedocs_can_view'),
        'duplicates'          => function () { return (function_exists('is_admin_level') && is_admin_level()) || can('mod.clients.edit') || can('mod.vendors.edit'); },
        'system-status'       => $f('notifications_can_view'),
        'billable-events'     => $f('billable_can'),
        'command-centre'      => function () { return can('dash.operations') || can('dash.financial') || (function_exists('is_admin_level') && is_admin_level()); },
        'stage-gates'         => $f('gate_can_manage'),
        'to-bill'             => $f('books_can'),
        'call-new'            => $c('ops.call.create'),
        'recurring'           => $tosrm,                       // lib/tosrm.php ops_tosrm_admin
        'sla-targets'         => $tosrm,
        'clients'             => $c('mod.clients.view'),       // index.php
        'vendors'             => $c('mod.vendors.view'),
        //  Owner, 7 Dec 2026 — the screens that moved from a job title onto a tick.
        'masters'             => $c('mod.masters.view'),
        'lookups'             => $c('settings.manage'),
        'lookup'              => $c('settings.manage'),
        'custom-fields'       => $c('settings.manage'),
        'preflight'           => $c('settings.manage'),
        'office-finance'      => $c('settings.manage'),
        'candidates'          => $c('mod.hiring.view'),
        'candidate'           => $c('mod.hiring.view'),
        'requisition-new'     => $c('mod.hiring.edit'),
        'requisition-edit'    => $c('mod.hiring.edit'),
        'positions-org'       => $c('mod.hiring.edit'),
        'attendance-recon'    => $c('mod.reconcile.view'),
        //  Screens whose own door the robot found links to for people it refuses (7 Dec 2026, depth-2 run).
        'compliance'          => $c('settings.manage'),                          // lib/compliance.php
        'settings'            => $c('settings.manage'),                          // ops_settings
        'licence'             => $f('lk_can_manage'),                            // lib/licencekey.php
        'mis'                 => $f('mis_can'),                                  // lib/mis.php
        'audit-log'           => $c('idems.audit.view'),                         // ops_idems_audit
        'phrase-library'      => $c('idems.type.manage', 'master.manage'),       // ops_idems_phrases
        'report-types'        => $c('idems.type.manage', 'master.manage'),       // ops_idems_report_types
        'cost-run'            => function () { return (function_exists('can_see_salary') && can_see_salary()) || (function_exists('is_admin_level') && is_admin_level()); },
        'sbu-pl'              => function () { return can('data.profitability') || (function_exists('can_see_salary') && can_see_salary()) || (function_exists('is_admin_level') && is_admin_level()); },
        'sales-visit'         => $f('sv_can_log'),                               // lib/sitevisit.php
        'site-visits'         => $f('sv_can_open'),
        'asset-register'      => $f('asset_can_view'),
        'deputations'         => function () { return function_exists('pdso_enabled') && pdso_enabled() && function_exists('pdso_can_view') && pdso_can_view(); },   // lib/pdso.php ops_pdso
        'operations'          => $f('menu_shows_operations'),                    // lib/tosrm.php ops_operations_home                           // lib/assets.php (owner, 7 Dec 2026: ticks)
        'ai-forms'            => $c('settings.manage'),                          // lib/ai_formgen.php
        'adspro'              => $f('ads_can_view'),                             // lib/adspro.php (read-only for lead viewers)
        'revenue-reconciliation' => function () { return (function_exists('can_see_salary') && can_see_salary()) || can('finance.reconcile') || can('data.revenue') || (function_exists('is_master') && is_master()); },
        'cost-reconciliation'    => function () { return (function_exists('can_see_salary') && can_see_salary()) || can('finance.reconcile') || can('data.revenue') || (function_exists('is_master') && is_master()); },
        'agency-staff'        => function () { return can('mod.identity.view') || (function_exists('iddoc_can_view') && iddoc_can_view()) || (function_exists('is_master') && is_master()); },
    ];
}
function route_door_ok($route) {
    static $memo = [];
    $base = trim((string) strtok((string) $route, '?#'), '/');
    if ($base === '') return true;
    $u = function_exists('current_user') ? current_user() : null;
    //  Remembered per person AND per what they hold: ticks change within one request (an admin saving
    //  access, the one-time carry-overs, the tests), and a stale "yes" would draw a link that refuses.
    $fp = function_exists('ua') ? md5(serialize(ua())) : '';
    $k = ($u ? (int) ($u['id'] ?? 0) : 0) . '|' . $fp . '|' . (function_exists('db_epoch') ? db_epoch() : 0) . '|' . $base;
    if (isset($memo[$k])) return $memo[$k];
    $ok = true;
    $mod = function_exists('ops_route_module_map') ? (ops_route_module_map()[$base] ?? null) : null;
    if ($mod === null && function_exists('ops_module_family')) $mod = ops_module_family($base);
    //  The dispatcher's own exception: a person's own vouchers open without the module.
    $ownVoucher = $mod === 'vouchers' && function_exists('voucher_route_owner_safe') && voucher_route_owner_safe($base);
    if ($mod && !$ownVoucher && !(function_exists('can') && can("mod.$mod.view"))) $ok = false;
    if ($ok && function_exists('ops_module_gate') && !ops_module_gate($base, true)) $ok = false;
    $d = route_doors();
    if ($ok && isset($d[$base])) $ok = (bool) $d[$base]();
    return $memo[$k] = $ok;
}
//  The page on its way out: a link to a screen this person would be refused is not drawn. A button,
//  card or menu item goes; a link inside a sentence keeps its words, without the link. Only plain
//  screen links are judged — a link to one record (?id=, ?job=, …) is left to that record's own rules.
function links_only_open($html) {
    if (!function_exists('current_user') || !current_user() || (function_exists('is_master') && is_master())) return $html;
    $safeQ = ['f', 'st', 'tab', 'status', 'view', 'month', 'from', 'to', 'q', 'page', 'per', 'mine', 'area', 'sort', 'show', 'export', 'key', 'sbu', 'branch', 'year', 'period', 'office', 'm', 'fy'];
    return preg_replace_callback('~<a\b([^>]*?)\shref="(/[a-z0-9][a-z0-9\-/]*)(\?[^"#]*)?(#[^"]*)?"([^>]*)>(.*?)</a>~si',
        function ($m) use ($safeQ) {
            $route = $m[2];
            if ($m[3] !== '') {
                parse_str(html_entity_decode(substr($m[3], 1)), $qs);
                foreach (array_keys($qs) as $qk) if (!in_array($qk, $safeQ, true)) return $m[0];
            }
            if (route_door_ok($route)) return $m[0];
            $attrs = $m[1] . ' ' . $m[5];
            if (preg_match('/class="[^"]*\b(btn|kpi|tile|card|chip|sxw-bt|s-item|stg-chip|cd-|kb-|bn-|ox-)/i', $attrs)) return '';
            return '<span>' . $m[6] . '</span>';
        }, $html) ?? $html;
}
// The screens of one area this person may open, keyed by route:
// route => ['label','route','section','count'?]. Cached per request and person.
function area_screen_tiles($area) {
    static $cache = [];
    $u = function_exists('current_user') ? current_user() : null;
    $key = $area . '|' . ($u ? (int) ($u['id'] ?? 0) : 0) . '|' . (function_exists('db_epoch') ? db_epoch() : 0);
    if (isset($cache[$key])) return $cache[$key];
    //  Test-book findings F-01 / F-02 (21 Nov 2026): a tile whose screen would refuse this person
    //  at the door is left out — the dispatcher's own first question, the route's module gate
    //  (ops_route_module_map).
    $modOk = fn($r) => area_route_open($r) && (!function_exists('route_door_ok') || route_door_ok($r));   // and the screen's own door
    $t = [];
    if ($area === 'operations') {
        foreach ((function_exists('ops_nav_index') ? ops_nav_index() : []) as $e)
            if (($e['area'] ?? '') === 'Operations' && ($e['kind'] ?? '') === 'screen' && $modOk($e['url']) && !isset($t[$e['url']]))
                $t[$e['url']] = ['label' => $e['label'], 'route' => $e['url'], 'section' => 'Operations'];
        //  Answer 5 — the TPIA dashboards (the analytics hub, which lives in Insights) are
        //  linked from the Operations bar too. A link only: same address, same gate (tapi_can).
        if (function_exists('tapi_can') && tapi_can() && $modOk('/analytics') && (!function_exists('feat_on') || feat_on('/analytics')))
            $t['/analytics'] = ['label' => 'TPIA dashboards', 'route' => '/analytics', 'section' => 'Insights'];
    } else {
        $def = function_exists('ops_area_def') ? ops_area_def($area) : null;
        foreach (($def['sections'] ?? []) as $s) foreach ($s['tiles'] as $tile)
            if ($modOk($tile['route'])) $t[$tile['route']] = $tile + ['section' => $s['label']];
    }
    return $cache[$key] = $t;
}

// The bar's fixed order per area: [route, label]. A screen the person may not
// open is simply skipped; anything not named here is still one tap away under
// "All … screens". Labels follow the company's own wording where it has one.
function area_bar_order($area) {
    $T = fn($k, $d) => function_exists('THP') ? THP($k) : $d;
    if ($area === 'operations') return [
        ['/operations', 'Operations home'], ['/calls', (function_exists('call_register_label') ? call_register_label() : $T('call', 'Calls'))], ['/jobs', $T('job', 'Jobs')],   // owner, 4 Dec 2026: "Call Register"
        ['/schedule', 'Scheduling board'], ['/availability', 'Availability'], ['/deputations', 'Projects'], ['/recurring', 'Recurring'],   // owner, 7 Dec 2026: "operations project tab"
        ['/inter-office-credit', 'Inter-office credit'],   // owner, 4 Dec 2026: it had no visible way in
        ['/contract-overrides', 'Contract exceptions'], ['/contract-openings', 'Contract openings'],
        ['/attendance-recon', 'Attendance'], ['/timesheet', 'Timesheet'], ['/vouchers', $T('voucher', 'Vouchers')],
        ['/ratings', 'Ratings'], ['/expediting', 'Expediting'], ['/issues', 'NC & CAPA'], ['/analytics', 'TPIA dashboards'],
    ];
    return [['/sales-home', 'Sales home'], ['/sales-today', 'Today'], ['/sales-board', 'Pipeline board'], ['/sales-dashboard', 'Sales dashboard'],
            ['/leads', 'Leads'], ['/opportunities', function_exists('TP') ? TP('opportunity') : 'Deals'], ['/quotes', $T('quote', 'Quotes')],
            ['/inquiries', $T('inquiry', 'Inquiries')], ['/sales-orders', 'Orders & payments'], ['/sales-renewals', 'Renewals'],
            ['/sales-targets', 'Targets'], ['/site-visits', 'Site visits'], ['/clients?view=sales', function_exists('T_REG') ? T_REG('client') : 'Client register'],
            ['/sales-settings', 'Sales settings']];
}
// The Operations menu groups (owner, 29 Nov 2026). Every route of
// area_bar_order('operations') except the home is in exactly one group, so no
// screen can drop off the bar (tests/test_ops_redesign_1129.php checks this).
function area_bar_groups($area) {
    if ($area !== 'operations') return [];
    return [
        'Work'      => ['/calls', '/jobs', '/schedule', '/availability', '/deputations', '/recurring', '/inter-office-credit'],
        'Field'     => ['/attendance-recon', '/timesheet', '/vouchers', '/expediting'],
        'Quality'   => ['/issues', '/ratings', '/analytics'],
        'Contracts' => ['/contract-overrides', '/contract-openings'],
    ];
}
//  V70 (owner, 11 Dec 2026, DW-14 "Where else can I find the assignment register?"): links to a
//  part of a screen, not a screen of their own — [group, href, label, the screen whose door it is].
//  Shown only when that screen is open to the person (the same tile check as the rest of the bar).
function area_bar_group_extras($area) {
    if ($area !== 'operations') return [];
    return ['Work' => [['/operations#assignments', 'Assignment register', '/operations']]];
}
// Where "All … screens" goes: the area's own page of every screen.
function area_bar_all($area, $current = '') {
    if ($area === 'operations') return ['label' => 'All Operations screens', 'href' => ($current === '/operations' ? '#screens' : '/operations#screens')];
    return ['label' => 'All Sales screens', 'href' => '/sales'];
}

// ---- Phone bottom bar: the setting -----------------------------------------
//  Sets per area. "field" is the field engineer's bar (the one that replaced the
//  drawer on a phone — layout_bottom.php); everyone else gets "office".
//  CD-05 / CD-06 (owner, 5 Dec 2026, Q2 "Yes in all the user screens appropriate to their
//  role"): the bar is on EVERY screen of a signed-in office person, and which set they get
//  follows their role (area_bn_role_area) — Operations, Finance, Managers & Director, Sales.
const AREA_BN_SETS = [
    'sales'      => ['office' => 'Sales staff — on every screen'],
    'operations' => ['office' => 'Operations staff (Coordinator, Asst. Manager, Operation Manager) — on every screen', 'field' => 'Field staff (inspectors) — on every screen'],
    'money'      => ['office' => 'Finance — on every screen'],
    'managers'   => ['office' => 'Managers and Director (Branch Manager, Business Unit Head, Director, Quality / Technical Head, Admin) — on every screen'],
];
//  Today's items as the starting point (the Operations ones as approved in the
//  Batch 1 design, 22 Nov 2026). An administrator changes them on Settings.
const AREA_BN_DEFAULTS = [
    'sales'      => ['office' => ['/sales-home', '/leads', '/sales-board', '/sales-today', '/sales-dashboard']],
    'operations' => ['office' => ['/operations', '/calls', '/jobs', '/schedule', '/my-work'],
                     'field'  => ['/', '/my-jobs', '/vouchers', '/my-work']],
    'money'      => ['office' => ['/', '/to-bill', '/invoices', '/receipts', '/my-work']],
    'managers'   => ['office' => ['/', '/approvals', '/calls', '/money', '/my-work']],
];

//  Which office set a person gets (CD-05/06). A role the list does not name (a custom role
//  is first read as the built-in role it is based on) gets the Operations set. Field
//  engineers keep their own bar (layout_bottom.php). Grants nothing: each item still shows
//  only when the person may open that screen.
function area_bn_role_area($u = null) {
    $u = $u ?: (function_exists('current_user') ? current_user() : null);
    if (!$u) return '';
    $role = !empty($u['is_superuser']) ? 'MASTER_ADMIN' : strtoupper((string) ($u['role'] ?? ''));
    if (function_exists('role_effective_key')) $role = role_effective_key($role);
    if (defined('SALES_ROLES') && in_array($role, SALES_ROLES, true)) return 'sales';
    if ($role === 'FINANCE') return 'money';
    if (in_array($role, ['MASTER_ADMIN', 'ADMIN', 'BUSINESS_DIRECTOR', 'SBU_HEAD', 'BRANCH_MANAGER', 'BRANCH_APP_MANAGER', 'QUALITY_HEAD', 'TECHNICAL_HEAD'], true)) return 'managers';
    return 'operations';
}
const AREA_BN_MAX = 5;

// The screens a set may offer: [route => label]. For an office set, the area's
// own screens (as the person configuring them may open them) plus My Work; for
// the field set, the field engineer's own screens.
function area_bn_candidates($area, $set) {
    $T = fn($k, $d) => function_exists('THP') ? THP($k) : $d;
    if ($area === 'operations' && $set === 'field') return [
        '/' => 'Home', '/my-jobs' => 'My ' . $T('job', 'Jobs'), '/vouchers' => $T('voucher', 'Vouchers'), '/my-work' => 'My Work',
        '/documents' => 'My ' . $T('report', 'Reports'), '/endorsements' => $T('endorsement', 'Endorsements'),
    ];
    //  CD-05/06: Finance and the Managers' sets. Home ('/') is everyone's own Home.
    if ($area === 'money' || $area === 'managers') {
        $out = ['/' => 'Home'];
        if ($area === 'managers') {
            if (function_exists('approvals_hub_can_view') && approvals_hub_can_view()) $out['/approvals'] = 'Approvals';
            foreach (area_screen_tiles('operations') as $r => $tile) $out[$r] = $tile['label'];
            if (function_exists('call_register_label') && isset($out['/calls'])) $out['/calls'] = call_register_label();
            if (function_exists('ops_area_has') && ops_area_has('money')) $out['/money'] = 'Money';
        }
        foreach (area_screen_tiles('money') as $r => $tile) $out[$r] = $out[$r] ?? $tile['label'];
        if (function_exists('ops_area_has') && ops_area_has('money')) {
            foreach (['/to-bill' => 'To bill', '/invoices' => 'Invoices', '/receipts' => 'Receipts'] as $r => $l)
                if (!isset($out[$r]) && area_route_open($r)) $out[$r] = $l;
        }
        $out['/my-work'] = 'My Work';
        return $out;
    }
    $out = [];
    $names = [];
    foreach (area_bar_order($area) as [$r, $l]) $names[$r] = $l;
    //  Owner, 3 Dec 2026 (answer 7): the three resource screens are offered by their short
    //  names — Availability · Capacity · Register — wherever the person configuring may open them.
    if ($area === 'operations') $names += ['/capacity-outlook' => 'Capacity', '/schedule-register' => 'Weekly bookings'];   // owner, 4 Dec 2026: was "Register"
    foreach (area_screen_tiles($area) as $r => $tile) $out[$r] = $names[$r] ?? $tile['label'];
    $out['/my-work'] = 'My Work';
    return $out;
}

// The configured routes of one set, in order (the default when nothing is saved).
function area_bn_routes($area, $set) {
    $def = AREA_BN_DEFAULTS[$area][$set] ?? [];
    $raw = function_exists('setting_get') ? (string) setting_get('area_bottom_bar', '') : '';
    $cfg = $raw !== '' ? json_decode($raw, true) : null;
    $got = is_array($cfg) && isset($cfg[$area][$set]) && is_array($cfg[$area][$set]) ? $cfg[$area][$set] : null;
    if ($got === null) return $def;
    $out = [];
    foreach ($got as $r) { $r = (string) $r; if ($r !== '' && !in_array($r, $out, true)) $out[] = $r; }
    return array_slice($out, 0, AREA_BN_MAX);
}

// Save from the Settings form: bn[area][set][] = route (in order). Only a
// route the set offers is kept; repeats dropped; at most AREA_BN_MAX. Returns
// the list of problems ('' when none). An empty set is allowed (no bar).
function area_bn_save($post) {
    $cfg = [];
    $raw = function_exists('setting_get') ? (string) setting_get('area_bottom_bar', '') : '';
    $old = $raw !== '' ? (json_decode($raw, true) ?: []) : [];
    $bad = [];
    foreach (AREA_BN_SETS as $area => $sets) foreach ($sets as $set => $_) {
        if (!isset($post[$area][$set]) || !is_array($post[$area][$set])) { if (isset($old[$area][$set])) $cfg[$area][$set] = $old[$area][$set]; continue; }
        $ok = area_bn_candidates($area, $set);
        //  A screen already in the bar stays allowed even if the person saving may not open it
        //  themselves (their own access must not quietly strip another role's bar).
        foreach (area_bn_routes($area, $set) as $keep) $ok[$keep] = $ok[$keep] ?? $keep;
        $list = [];
        foreach ($post[$area][$set] as $r) {
            $r = trim((string) $r);
            if ($r === '') continue;
            if (!isset($ok[$r])) { $bad[] = $r; continue; }
            if (!in_array($r, $list, true)) $list[] = $r;
        }
        if (count($list) > AREA_BN_MAX) { $bad[] = 'more than ' . AREA_BN_MAX . ' items'; $list = array_slice($list, 0, AREA_BN_MAX); }
        $cfg[$area][$set] = $list;
    }
    if (function_exists('setting_set')) setting_set('area_bottom_bar', json_encode($cfg));
    return $bad ? 'Not kept: ' . implode(', ', $bad) . '.' : '';
}

// ---- Phone bottom bar: what one person sees ----------------------------------
//  A short label and an icon per known route; anything else uses its own name.
function area_bn_look($route, $label) {
    $T = fn($k, $d) => function_exists('THP') ? THP($k) : $d;
    $m = ['/sales-home' => ['Home', 'home'], '/leads' => ['Leads', 'users'], '/sales-board' => ['Pipeline', 'flow'],
          '/sales-today' => ['Actions', 'task'], '/sales-dashboard' => ['Reports', 'chart'],
          '/operations' => ['Home', 'home'], '/calls' => [(function_exists('call_register_label') ? call_register_label() : $T('call', 'Calls')), 'file'], '/jobs' => [$T('job', 'Jobs'), 'brief'],
          '/schedule' => ['Schedule', 'cal'], '/my-work' => ['My work', 'task'], '/vouchers' => [$T('voucher', 'Vouchers'), 'rupee'],
          '/availability' => ['Availability', 'users'], '/timesheet' => ['Timesheet', 'clock'], '/analytics' => ['Dashboards', 'chart'],
          //  Owner, 3 Dec 2026 (answer 7) — the resource screens, with the icons of their tab strip.
          '/capacity-outlook' => ['Capacity', 'chart'], '/schedule-register' => ['Weekly bookings', 'list'],
          //  CD-05/06 — Finance and Managers' items.
          '/' => ['Home', 'home'], '/approvals' => ['Approvals', 'checkc'], '/money' => ['Money', 'rupee'],
          '/to-bill' => ['To bill', 'rupee'], '/invoices' => ['Invoices', 'file'], '/receipts' => ['Receipts', 'check']];
    return $m[$route] ?? [$label, 'file'];
}

// The items one person sees in an office set: [route, icon, label], only the
// screens they may open (My Work is open to everyone signed in).
function area_bn_items($area, $set = 'office') {
    $tiles = area_screen_tiles($area);
    $names = area_bn_candidates($area, $set);
    $out = [];
    foreach (area_bn_routes($area, $set) as $r) {
        //  Only a screen this person may open: the candidates are built from their own tiles.
        if ($r !== '/my-work' && !isset($tiles[$r]) && !(($area === 'money' || $area === 'managers') && isset($names[$r]))) continue;
        [$lab, $ic] = area_bn_look($r, $names[$r] ?? ($tiles[$r]['label'] ?? $r));
        $out[] = [$r, $ic, $lab];
    }
    return $out;
}

// The field engineer's bar: [route, icon, label] — only what they may open. The icons
// are the same line-icon set as the Sales / Operations bar (owner, 2 Dec 2026).
function area_bn_field_items() {
    $emoji = ['/' => 'home', '/my-jobs' => 'brief', '/vouchers' => 'rupee', '/my-work' => 'task', '/documents' => 'file', '/endorsements' => 'checkc'];
    //  The words the bar has always used for its first three items are kept.
    $words = ['/' => 'Home', '/my-jobs' => 'My Jobs', '/vouchers' => 'Voucher', '/my-work' => 'My Work'];
    $names = area_bn_candidates('operations', 'field');
    $out = [];
    foreach (area_bn_routes('operations', 'field') as $r) {
        if (!isset($names[$r])) continue;
        if (in_array($r, ['/documents', '/endorsements'], true) && !(function_exists('can') && can('mod.idems.view'))) continue;
        $out[] = [$r, $emoji[$r] ?? 'file', $words[$r] ?? $names[$r]];
    }
    return $out;
}

// Punch — for someone who may punch TODAY under the existing rules (a
// team-member record and a visit due today; lib/trust.php). Returns null or
// ['label' => 'Punch in' | 'Punch out' | 'Punched', 'href' => …].
function area_bn_punch() {
    if (!function_exists('punch_user_inspector_id') || !function_exists('punch_today_jobs') || !function_exists('site_checkin')) return null;
    $insp = punch_user_inspector_id();
    if (!$insp) return null;
    $jobs = punch_today_jobs($insp);
    if (!$jobs) return null;
    $next = 'DONE';
    foreach ($jobs as $j) {
        $st = punch_state((int) $j['id'], $insp)['status'] ?? 'OUT';
        if ($st === 'ON_SITE') { $next = 'EXIT'; break; }
        if ($st === 'OUT') $next = 'ENTRY';
    }
    return ['label' => $next === 'EXIT' ? 'Punch out' : ($next === 'ENTRY' ? 'Punch in' : 'Punched'), 'href' => '/my-work#punchBar', 'next' => $next];
}
