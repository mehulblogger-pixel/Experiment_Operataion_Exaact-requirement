<?php
// ============================================================================
//  Opportunities — the stage between "they are interested" and "here is a price"
//
//  Blueprint 001 P6. The owner confirmed these should be DISTINCT from
//  quotations, and that distinction is the whole point of the file, so it is
//  worth being precise about why rather than assuming it is obvious.
//
//  A quotation is a DOCUMENT. It has a number, a revision, a total, terms, and
//  it goes to the customer. An opportunity is a PIECE OF BUSINESS you are
//  trying to win. The two are not the same thing and the differences are the
//  reasons a pipeline built out of quotations reports nonsense:
//
//    * One opportunity often carries SEVERAL quotations — three options, or a
//      revision after a negotiation. Counting quotations counts the same deal
//      three times, and the forecast is three times too big.
//    * An opportunity exists BEFORE any quotation does. "Reliance are retendering
//      their vessel inspection in March, worth about 40 lakh" is a real thing to
//      forecast against, and there is no document to hang it on.
//    * An opportunity can be lost without a quotation ever being raised, and
//      that is the most important loss to record — it is the one where the
//      reason is "we never got to bid".
//    * A quotation has a value fixed by its lines. An opportunity has an
//      ESTIMATE, which moves as you learn more, and a PROBABILITY from its
//      stage. Weighted forecast is estimate × probability, and a quotation has
//      no honest place to keep either.
//
//  WHERE IT SITS. The flow was lead → enquiry → quotation. It is now
//  lead → opportunity → quotation, with the enquiry raised alongside so the
//  existing funnel keeps working. Winning an opportunity is what marks the deal
//  won; a quotation being accepted is what usually causes that.
//
//  REUSED, NOT REBUILT. Pipelines and stages already exist for leads, with
//  configurable stages carrying a probability, an SLA and a WON/LOST/OPEN kind.
//  Opportunities use the same two tables with entity_kind='OPPORTUNITY'. A
//  second stage engine would have been a second thing to keep in step.
// ============================================================================

const OPP_STATUS = ['OPEN' => 'Open', 'WON' => 'Won', 'LOST' => 'Lost'];
// How many days of closed (Won/Lost) deals the board keeps in view before
// folding the rest behind a "show all" link into the list.
const OPP_BOARD_DAYS = 90;

// A default pipeline so a new installation is usable without reading anything.
// Deliberately different from the lead stages: a lead is about whether they are
// real, an opportunity is about whether you will win it.
const OPP_DEFAULT_STAGES = [
    ['Qualified',        'OPEN',  10, 14],
    ['Needs understood', 'OPEN',  25, 14],
    ['Quotation sent',   'OPEN',  50, 10],
    ['Negotiation',      'OPEN',  75, 10],
    ['Won',              'WON',  100,  0],
    ['Lost',             'LOST',   0,  0],
];

// Why a deal was lost. Shares the quotation list so the two agree — a company
// that adds "price" as a reason should not have to add it twice.
function opp_lost_reasons() {
    return function_exists('lk_options_or') && defined('QUOTE_LOST_REASONS')
        ? lk_options_or('quote_lost_reason', QUOTE_LOST_REASONS)
        : ['PRICE_HIGH' => 'Price', 'NO_RESPONSE' => 'No response', 'OTHER' => 'Other'];
}

//  Foundation A (owner, 21 Nov 2026, Q3): Deals are a feature of their own — "View
//  deals" and "Add and edit deals" — instead of riding on Leads, Quotations or
//  Enquiries. On day one each is on for exactly the people the old rule let in
//  (docs/02 19r). Sales must still be in the plan, as it was for the old ticks.
function opp_sales_live() { return !function_exists('licence_module_live') || licence_module_live('leads'); }
function opp_can_view() { return (can('crm.deal.view') && opp_sales_live()) || is_master_of(['leads','quotes','inquiries']); }
function opp_can_edit() { return (can('crm.deal.edit') && opp_sales_live()) || is_master_of(['leads','quotes','inquiries']); }
//  Q6 — downloading the deal list is its own switch (on day one: everyone who could open it).
// Owner, 22 Nov 2026 (answer 9): a switch in the permission list, not a fixed rule —
// "Add a customer from a won deal that had no lead" (crm.deal.add_customer). On day one
// it is held by exactly the people the old rule let in (perm_split_rules()); module
// masters of Leads / Enquiries keep their usual override. docs/02 19y4.
function opp_can_add_customer() {
    if (is_master() || (function_exists('is_master_of') && is_master_of(['leads', 'inquiries']))) return true;
    //  The switch alone is not enough: the owner's 21 Nov rule (a88afc2) still holds — a person who
    //  only READS leads and deals (Branch Manager / SBU Head view) does not add customers from them.
    return can('crm.deal.add_customer') && (!function_exists('leads_works_leads') || leads_works_leads());
}
//  "Delete deals" (crm.deal.delete — owner, 24 Nov 2026, docs/02 19y7). It used to be any
//  management role (is_admin_level()), which let the Branch Manager and the SBU Head — view
//  and download only since 21 Nov — delete deals. The won and quoted blocks in the handler
//  are unchanged, and every deletion is still written to History.
function opp_can_delete() { return is_master() || can('crm.deal.delete'); }
//  What commercial work hangs on a deal (owner, 6 Dec 2026). The quotations the deal page itself lists —
//  attached, or raised off the deal's lead — count, so the page and the delete rule never disagree.
function opp_commercial_links($o) {
    $id = (int)($o['id'] ?? 0); $out = [];
    //  Both kinds count: the quotations the page lists, and every explicit link (even one whose
    //  quotation can no longer be read) — the larger of the two, so nothing linked is ever missed.
    $q = max(function_exists('opp_quotes') ? count(opp_quotes($id)) : 0,
             (int)ops_val("SELECT COUNT(*) FROM opportunity_quotes WHERE opportunity_id=?", [$id]));
    if ($q > 0) $out[] = $q . ' ' . ($q === 1 ? 'quotation' : 'quotations');
    try { $c = (int)ops_val("SELECT COUNT(*) FROM project_costings WHERE opportunity_id=?", [$id]); if ($c > 0) $out[] = $c . ' project costing' . ($c === 1 ? '' : 's'); } catch (Throwable $e) {}
    if ((int)($o['call_id'] ?? 0) > 0) $out[] = 'an order (' . Tl('call') . ')';
    if ((int)($o['contract_id'] ?? 0) > 0) $out[] = 'a contract';
    return $out;
}
function opp_can_export() { return is_master() || can('crm.deal.export'); }

function opp_try($fn, $fb = []) {
    try { return $fn(); }
    catch (Throwable $e) {
        $m = $e->getMessage();
        if (stripos($m, 'no such table') !== false || stripos($m, "doesn't exist") !== false
            || stripos($m, 'no such column') !== false || stripos($m, 'Unknown column') !== false) return $fb;
        throw $e;
    }
}

function opp_migrate() {
    static $doneAt = -1; if ($doneAt === db_epoch()) return; $doneAt = db_epoch();
    if (function_exists('leads_migrate')) leads_migrate();   // pipelines/stages live there
    $pdo = db(); $pk = pk_clause();
    $pdo->exec("CREATE TABLE IF NOT EXISTS opportunities (
        id $pk, ref VARCHAR(40) DEFAULT '',
        name VARCHAR(255) DEFAULT '',
        partner_id INT NULL, partner_name VARCHAR(200) DEFAULT '',
        lead_id INT NULL, inquiry_id INT NULL,
        pipeline_id INT NULL, stage_id INT NULL,
        value DECIMAL(16,2) DEFAULT 0, currency VARCHAR(8) DEFAULT 'INR',
        probability INT DEFAULT 0,
        expected_close VARCHAR(20) DEFAULT '',
        source VARCHAR(20) DEFAULT '', requirement TEXT,
        competitor VARCHAR(200) DEFAULT '',
        contact_name VARCHAR(150) DEFAULT '', contact_email VARCHAR(200) DEFAULT '',
        contact_phone VARCHAR(60) DEFAULT '',
        owner_user_id INT NULL, owner_name VARCHAR(150) DEFAULT '',
        office_id INT NULL, sbu VARCHAR(20) DEFAULT '',
        status VARCHAR(20) DEFAULT 'OPEN',
        stage_since VARCHAR(30) DEFAULT '',
        next_action_on VARCHAR(20) DEFAULT '', next_action VARCHAR(255) DEFAULT '',
        lost_reason VARCHAR(40) DEFAULT '', lost_note VARCHAR(500) DEFAULT '',
        lost_to VARCHAR(200) DEFAULT '',
        won_at VARCHAR(30) DEFAULT '', won_by VARCHAR(150) DEFAULT '',
        won_quotation_id INT NULL, call_id INT NULL,
        created_by VARCHAR(150) DEFAULT '', created_at VARCHAR(30) DEFAULT '',
        updated_at VARCHAR(30) DEFAULT '')");
    // Which quotations belong to which opportunity. A join table rather than a
    // column on the quotation, because a quotation raised before opportunities
    // existed has none and must not be forced to invent one.
    $pdo->exec("CREATE TABLE IF NOT EXISTS opportunity_quotes (
        id $pk, opportunity_id INT, quotation_id INT,
        linked_by VARCHAR(150) DEFAULT '', linked_at VARCHAR(30) DEFAULT '')");
    $pdo->exec("CREATE TABLE IF NOT EXISTS opportunity_stage_history (
        id $pk, opportunity_id INT, from_stage_id INT NULL, to_stage_id INT NULL,
        from_name VARCHAR(120) DEFAULT '', to_name VARCHAR(120) DEFAULT '',
        days_in_previous INT DEFAULT 0,
        moved_by VARCHAR(150) DEFAULT '', moved_at VARCHAR(30) DEFAULT '')");
    if (function_exists('act_index')) {
        act_index('opportunities', 'idx_opp_stage', '(stage_id, status)');
        act_index('opportunities', 'idx_opp_partner', '(partner_id, status)');
        act_index('opportunity_quotes', 'idx_oq_opp', '(opportunity_id)');
        act_index('opportunity_quotes', 'idx_oq_quote', '(quotation_id)');
    }
    // Added after the table shipped, so an existing install gains it.
    ensure_column('opportunities', 'call_id', 'INT NULL');
    // A deal WON without a quotation can be handed to Accounts to register a
    // contract, exactly like a quoted win. sent_to_accounts_at records the handoff
    // (drives Finance's queue); contract_id links the registered contract back.
    ensure_column('opportunities', 'sent_to_accounts_at', "VARCHAR(30) DEFAULT ''");
    ensure_column('opportunities', 'contract_id', 'INT NULL');
    opp_seed_pipeline();
    //  Owner, 19 Nov 2026: a deal's first stage was "Enquiry received", which reads
    //  like the separate Enquiry record. Renamed once to "New deal" — only where the
    //  stage still carries that exact default name; a name a company chose stays.
    opp_rename_first_stage();
}
function opp_rename_first_stage() {
    try {
        if ((string) (setting_get('opp_stage_rename_v1', '') ?? '') === '') {
            db()->exec("UPDATE pipeline_stages SET name='New deal' WHERE name='Enquiry received'
                        AND pipeline_id IN (SELECT id FROM pipelines WHERE entity_kind='OPPORTUNITY')");
            //  …and the pipeline itself, where it still has the old default name.
            db()->exec("UPDATE pipelines SET name='Deal pipeline' WHERE entity_kind='OPPORTUNITY' AND name='Opportunity pipeline'");
            setting_set('opp_stage_rename_v1', date('c'));
        }
    } catch (Throwable $e) { /* tried again on the next boot */ }
}

function opp_seed_pipeline() {
    try {
        if ((int)ops_val("SELECT COUNT(*) FROM pipelines WHERE entity_kind='OPPORTUNITY'") > 0) return;
        db()->prepare("INSERT INTO pipelines (name,entity_kind,is_default,active,created_by,created_at)
                       VALUES ('Deal pipeline','OPPORTUNITY',1,1,'system',?)")->execute([date('c')]);
        $pid = (int)db()->lastInsertId();
        $st = db()->prepare("INSERT INTO pipeline_stages (pipeline_id,seq,name,kind,probability,sla_days,active)
                             VALUES (?,?,?,?,?,?,1)");
        foreach (OPP_DEFAULT_STAGES as $i => [$n, $k, $p, $sla]) $st->execute([$pid, $i + 1, $n, $k, $p, $sla]);
    } catch (Throwable $e) { /* built on the next boot */ }
}

function opp_ref_next() {
    //  Settings → Numbering → Deals decides the form (default DEAL-2026-0001).
    if (function_exists('numbering_has') && numbering_has('DEAL')) return numbering_next('DEAL', 'opportunities', 'ref');
    $y = date('Y');
    $last = opp_try(fn() => ops_val("SELECT ref FROM opportunities WHERE ref LIKE ? ORDER BY ref DESC LIMIT 1", ["OPP-$y-%"]), '');
    $n = $last ? ((int)substr((string)$last, strrpos((string)$last, '-') + 1)) + 1 : 1;
    return sprintf('OPP-%s-%04d', $y, $n);
}

// ---- Reading ----------------------------------------------------------------
const OPP_FROM = "FROM opportunities o
         LEFT JOIN pipeline_stages s ON s.id = o.stage_id
         LEFT JOIN pipelines p ON p.id = o.pipeline_id
         LEFT JOIN offices f ON f.id = o.office_id
         LEFT JOIN business_partners bp ON bp.id = o.partner_id";

const OPP_SELECT = "SELECT o.*, s.name stage_name, s.kind stage_kind, s.probability stage_prob,
                s.sla_days, s.seq stage_seq, p.name pipeline_name, f.name office_name,
                COALESCE(bp.display_name, bp.legal_name) client_name ";

function opp_where(array $f = []) {
    [$sw, $sa] = scope_sales_clause('o');
    $w = [$sw]; $a = $sa;
    if (!empty($f['status']))   { $w[] = 'o.status = ?'; $a[] = $f['status']; }
    if (!empty($f['open']))     { $w[] = "o.status = 'OPEN'"; }
    if (!empty($f['pipeline'])) { $w[] = 'o.pipeline_id = ?'; $a[] = (int)$f['pipeline']; }
    if (!empty($f['partner']))  { $w[] = 'o.partner_id = ?'; $a[] = (int)$f['partner']; }
    //  A KPI card's own rows (owner, 26 Nov 2026 — R-03): the ids it counted, or the
    //  won and lost of the win-rate window (opp_win_rate()'s own date rule).
    if (array_key_exists('ids', $f)) {
        $ids = array_values(array_filter(array_map('intval', (array)$f['ids'])));
        $w[] = $ids ? 'o.id IN (' . implode(',', $ids) . ')' : '1=0';
    }
    if (!empty($f['closed_since'])) {
        $w[] = "o.status IN ('WON','LOST') AND COALESCE(NULLIF(o.won_at,''), o.updated_at, o.created_at) >= ?"; $a[] = $f['closed_since'];
    }
    if (!empty($f['q'])) {
        $w[] = '(o.ref LIKE ? OR o.name LIKE ? OR o.partner_name LIKE ? OR o.contact_name LIKE ?)';
        $like = '%' . $f['q'] . '%'; array_push($a, $like, $like, $like, $like);
    }
    // Financial-year window (empty when "All years").
    if (!empty($f['fy_from']))    { $w[] = 'o.created_at >= ?'; $a[] = $f['fy_from']; }
    if (!empty($f['fy_to_excl'])) { $w[] = 'o.created_at < ?';  $a[] = $f['fy_to_excl']; }
    return [implode(' AND ', $w), $a];
}

function opp_all(array $f = [], $tail = '') {
    opp_migrate();
    [$w, $a] = opp_where($f);
    return opp_try(fn() => ops_all(OPP_SELECT . OPP_FROM . " WHERE $w "
        . ($tail ?: "ORDER BY (o.status='OPEN') DESC, s.seq, o.value DESC, o.id DESC"), $a));
}

function opp_count(array $f = []) {
    opp_migrate();
    [$w, $a] = opp_where($f);
    return (int)opp_try(fn() => ops_val("SELECT COUNT(*) " . OPP_FROM . " WHERE $w", $a), 0);
}

function opp_row($id) {
    opp_migrate();
    return opp_try(fn() => ops_one(OPP_SELECT . OPP_FROM . " WHERE o.id=?", [(int)$id]), null) ?: null;
}

function opp_quotes($oppId) {
    opp_migrate();
    // A quotation belongs to a deal two ways: an explicit opportunity_quotes link,
    // OR — the common case — it was raised off the same lead this deal came from
    // (quotations.lead_id = the deal's lead_id). The explicit link is only written
    // when the quote is ACCEPTED (crm.php sync-on-accept), so a merely submitted
    // lead-quote used to be invisible here: the deal still said "still to quote"
    // and offered "Generate quotation" while its own activity log showed the quote
    // submitted/won. quote_linked_deal_id() already resolves the deal from the lead;
    // this makes the deal's quote list agree with it, so one definition of "which
    // quotes are on this deal" is used everywhere (list, delete-guard, order-of-record).
    return opp_try(fn() => ops_all(
        "SELECT q.id, q.quote_no, q.rev, q.status, q.subtotal, q.total_amount, q.is_current, q.created_at, q.contract_number
         FROM quotations q
         WHERE q.id IN (SELECT quotation_id FROM opportunity_quotes WHERE opportunity_id=?)
            OR q.lead_id = (SELECT lead_id FROM opportunities WHERE id=?)
         ORDER BY q.quote_no, q.rev", [(int)$oppId, (int)$oppId]));
}

function opp_history($oppId) {
    return opp_try(fn() => ops_all(
        "SELECT * FROM opportunity_stage_history WHERE opportunity_id=? ORDER BY id DESC", [(int)$oppId]));
}

function opp_days_in_stage($o, $today = null) {
    $since = trim((string)($o['stage_since'] ?? '')) ?: (string)($o['created_at'] ?? '');
    if ($since === '') return 0;
    $t = strtotime($since); if ($t === false) return 0;
    return max(0, (int)floor((strtotime($today ?: date('Y-m-d')) - $t) / 86400));
}

function opp_stalled($o, $today = null) {
    if (($o['status'] ?? '') !== 'OPEN') return false;
    $sla = (int)($o['sla_days'] ?? 0);
    return $sla > 0 && opp_days_in_stage($o, $today) > $sla;
}

// The number a sales manager is actually asked for. Value alone over-promises;
// the stage's own probability is the only honest weighting available, and it is
// configurable per stage rather than guessed here.
function opp_weighted($o) {
    $p = (int)($o['probability'] ?: $o['stage_prob'] ?? 0);
    return round((float)$o['value'] * max(0, min(100, $p)) / 100, 2);
}

//  OS22-06 / R-03 (owner, 26 Nov 2026: "Deals … tiles are not clickable"). Each card
//  opens exactly the deals it counted (opp_counts() / opp_win_rate()). [filter, words].
function opp_tile_filter($tile, $days = 365) {
    switch ((string)$tile) {
        case 'open':    return [['open' => 1], 'open ' . Tlp('opportunity')];
        case 'stalled': return [['ids' => array_column(array_values(array_filter(opp_all(['open' => 1]), 'opp_stalled')), 'id')],
                                'open ' . Tlp('opportunity') . " past their stage's service level"];
        case 'closed':  return [['closed_since' => date('Y-m-d', strtotime("-$days days"))], Tlp('opportunity') . ' won or lost in the last 12 months'];
    }
    return null;
}

function opp_counts() {
    opp_migrate();
    $open = opp_all(['open' => 1]);
    $value = $weighted = 0.0; $stalled = 0;
    foreach ($open as $o) {
        $value += (float)$o['value'];
        $weighted += opp_weighted($o);
        if (opp_stalled($o)) $stalled++;
    }
    [$sw, $sa] = scope_sales_clause('o');
    $n = fn($extra) => (int)opp_try(fn() => ops_val("SELECT COUNT(*) FROM opportunities o WHERE $sw AND ($extra)", $sa), 0);
    return ['open' => count($open), 'value' => $value, 'weighted' => $weighted,
            'stalled' => $stalled, 'won' => $n("o.status='WON'"), 'lost' => $n("o.status='LOST'")];
}

// Won and lost over a window, which is the only way to state a win rate that
// means anything — a lifetime figure never moves and nobody looks at it twice.
function opp_win_rate($days = 365) {
    opp_migrate();
    $cut = date('Y-m-d', strtotime("-$days days"));
    [$sw, $sa] = scope_sales_clause('o');
    $q = fn($st) => opp_try(fn() => ops_one(
        "SELECT COUNT(*) n, COALESCE(SUM(o.value),0) v FROM opportunities o
         WHERE $sw AND o.status=? AND COALESCE(NULLIF(o.won_at,''), o.updated_at, o.created_at) >= ?",
        array_merge($sa, [$st, $cut])), ['n' => 0, 'v' => 0]);
    $w = $q('WON'); $l = $q('LOST');
    $tot = (int)$w['n'] + (int)$l['n'];
    return ['won' => (int)$w['n'], 'lost' => (int)$l['n'],
            'won_value' => (float)$w['v'], 'lost_value' => (float)$l['v'],
            'rate' => $tot ? round((int)$w['n'] * 100 / $tot) : null, 'days' => $days];
}

// Why deals are lost, counted. The question behind every sales review, and it
// could not be answered at all before — a lost quotation had a reason, but a
// deal lost before anybody quoted had nowhere to record one.
function opp_loss_reasons($days = 365) {
    opp_migrate();
    $cut = date('Y-m-d', strtotime("-$days days"));
    [$sw, $sa] = scope_sales_clause('o');
    $labels = opp_lost_reasons();
    $out = [];
    foreach (opp_try(fn() => ops_all(
        "SELECT o.lost_reason, COUNT(*) n, COALESCE(SUM(o.value),0) v FROM opportunities o
         WHERE $sw AND o.status='LOST' AND COALESCE(NULLIF(o.won_at,''), o.updated_at, o.created_at) >= ?
         GROUP BY o.lost_reason ORDER BY n DESC", array_merge($sa, [$cut]))) as $r)
        $out[] = ['reason' => $labels[$r['lost_reason']] ?? ($r['lost_reason'] ?: 'Not recorded'),
                  'n' => (int)$r['n'], 'value' => (float)$r['v']];
    return $out;
}

function opp_board($pipelineId = 0) {
    opp_migrate();
    $pipe = $pipelineId ?: (int)(pipeline_default('OPPORTUNITY')['id'] ?? 0);
    $stages = pipeline_stages($pipe);
    // Every deal on the pipeline, not only the open ones — otherwise the Won and
    // Lost columns (whose deals are, by definition, NOT open) always render empty
    // while the list view shows them, which reads as a bug. Each deal buckets into
    // its own stage column below, so won deals land under the Won stage.
    //
    // A closing stage (Won / Lost) keeps only the last OPP_BOARD_DAYS of history
    // on the board — older wins pile up forever otherwise — and reports how many
    // it hid so the column can offer a "show all" link into the full list.
    $rows = opp_all(['pipeline' => $pipe]);
    $cutoff = date('c', strtotime('-' . OPP_BOARD_DAYS . ' days'));
    $by = [];
    foreach ($stages as $s) $by[(int)$s['id']] = ['stage' => $s, 'rows' => [], 'value' => 0.0, 'weighted' => 0.0, 'total' => 0, 'hidden' => 0];
    foreach ($rows as $r) {
        $sid = (int)$r['stage_id'];
        if (!isset($by[$sid])) continue;
        $by[$sid]['total']++;
        // Only Won/Lost columns are windowed; open stages always show everything.
        if (in_array($by[$sid]['stage']['kind'], ['WON', 'LOST'], true)) {
            $when = (string)($r['won_at'] ?: ($r['updated_at'] ?: $r['created_at']));
            if ($when !== '' && $when < $cutoff) { $by[$sid]['hidden']++; continue; }
        }
        $by[$sid]['rows'][] = $r;
        $by[$sid]['value'] += (float)$r['value'];
        $by[$sid]['weighted'] += opp_weighted($r);
    }
    return ['pipeline' => $pipe, 'stages' => $stages, 'columns' => $by, 'window_days' => OPP_BOARD_DAYS];
}

// ---- Writing ----------------------------------------------------------------
function opp_create(array $b) {
    opp_migrate();
    $name = trim((string)($b['name'] ?? ''));
    if ($name === '') return ['err' => 'Give the ' . Tl('opportunity') . ' a name — what is the piece of business?'];
    //  Only in an office this person works for (test book SALA-017).
    if ((int)($b['office_id'] ?? 0) && current_user() && function_exists('scope_office_allows') && !scope_office_allows((int)$b['office_id']))
        return ['err' => 'You can open ' . Tl('opportunity') . 's only for your own office / branch.'];
    $pid = (int)($b['partner_id'] ?? 0);
    $pname = trim((string)($b['partner_name'] ?? ''));
    if (!$pid && $pname === '') return ['err' => 'Say which customer, or who it is for.'];
    if ($pid && $pname === '') {
        $p = ops_one("SELECT display_name, legal_name FROM business_partners WHERE id=?", [$pid]);
        $pname = $p ? (string)($p['display_name'] ?: $p['legal_name']) : '';
    }
    $pipe = (int)($b['pipeline_id'] ?? 0) ?: (int)(pipeline_default('OPPORTUNITY')['id'] ?? 0);
    //  A new deal opens on the funnel's first OPEN stage, never on a won or lost one (SALA-036).
    $stage = (int)($b['stage_id'] ?? 0);
    if (!$stage) { foreach (($pipeline_stages = pipeline_stages($pipe)) as $ps) if (($ps['kind'] ?? 'OPEN') === 'OPEN') { $stage = (int)$ps['id']; break; }
                   if (!$stage) $stage = (int)($pipeline_stages[0]['id'] ?? 0); }
    $u = current_user();
    $ref = opp_ref_next();
    db()->prepare("INSERT INTO opportunities
        (ref,name,partner_id,partner_name,lead_id,inquiry_id,pipeline_id,stage_id,value,probability,
         expected_close,source,requirement,competitor,contact_name,contact_email,contact_phone,
         owner_user_id,owner_name,office_id,sbu,status,stage_since,next_action_on,next_action,
         created_by,created_at,updated_at)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?, 'OPEN', ?,?,?,?,?,?)")
      ->execute([$ref, $name, $pid ?: null, $pname,
                 (int)($b['lead_id'] ?? 0) ?: null, (int)($b['inquiry_id'] ?? 0) ?: null,
                 $pipe ?: null, $stage ?: null,
                 (float)($b['value'] ?? 0), (int)($b['probability'] ?? 0),
                 (string)($b['expected_close'] ?? ''), (string)($b['source'] ?? ''),
                 (string)($b['requirement'] ?? ''), (string)($b['competitor'] ?? ''),
                 (string)($b['contact_name'] ?? ''), (string)($b['contact_email'] ?? ''),
                 (string)($b['contact_phone'] ?? ''),
                 $u ? (int)$u['id'] : null,
                 trim((string)($b['owner_name'] ?? '')) ?: ($u ? user_name($u) : ''),
                 (int)($b['office_id'] ?? 0) ?: ($u['home_office_id'] ?? null),
                 (string)($b['sbu'] ?? ''),
                 date('c'), (string)($b['next_action_on'] ?? ''), (string)($b['next_action'] ?? ''),
                 $u ? user_name($u) : '', date('c'), date('c')]);
    $id = (int)db()->lastInsertId();
    if (function_exists('custom_save')) custom_save('opportunity', $id, $b);
    if (function_exists('act_log'))
        act_log('OPPORTUNITY', $id, 'SYSTEM', T('opportunity') . ' ' . $ref . ' opened — ' . $name,
                ['auto' => 1, 'partner_id' => $pid ?: null]);
    return ['id' => $id, 'ref' => $ref];
}

function opp_record_move($o, $to) {
    opp_try(fn() => db()->prepare(
        "INSERT INTO opportunity_stage_history
         (opportunity_id,from_stage_id,to_stage_id,from_name,to_name,days_in_previous,moved_by,moved_at)
         VALUES (?,?,?,?,?,?,?,?)")
      ->execute([(int)$o['id'], (int)$o['stage_id'] ?: null, (int)$to['id'],
                 (string)($o['stage_name'] ?? ''), (string)$to['name'],
                 opp_days_in_stage($o), user_name(current_user()), date('c')]), null);
}

// ---- D3 (owner, 21 Nov 2026 — findings J4-02, "as recommended") ---------------
//  "Quotation sent" and every later OPEN stage need a quotation on the deal — or the
//  person ticks "Sent outside EXAACT" and says why (kept in the deal's history).
//  WHICH stage is "a quotation has gone" is not a stage name: each industry template
//  marks its own quotation step ('quote' in INDUSTRY_TEMPLATES — Quotation sent 50%,
//  Offer submitted 55%, Proposal sent 45%, Tender submitted 30% …; none for staffing
//  or real estate). A funnel's quotation stage is its first OPEN stage whose chance of
//  winning reaches that step's — so a company that renames a stage, or adds one, keeps
//  the rule. The template is the funnel's own (its name, as the template created it),
//  else the company's industry, else the general template. Sending a quotation moves
//  the deal to this same stage (crm.php), so "sending moves it there" and "getting
//  there needs a quotation" always point at one stage.
function opp_quote_stage_pct($pipelineId = 0) {
    if (!defined('INDUSTRY_TEMPLATES')) return (int) OPP_DEFAULT_STAGES[2][2];
    $tpl = null;
    $pname = $pipelineId ? (string) opp_try(fn() => ops_val("SELECT name FROM pipelines WHERE id=?", [(int) $pipelineId]), '') : '';
    if ($pname !== '') foreach (INDUSTRY_TEMPLATES as $t)
        foreach (array_merge([(string) $t['label']], (array) ($t['old_labels'] ?? [])) as $lbl)
            if (strpos($pname, $lbl . ' — ') === 0) { $tpl = $t; break 2; }
    if (!$tpl) $tpl = INDUSTRY_TEMPLATES[(string) (function_exists('setting_get') ? setting_get('industry_template', '') : '')] ?? INDUSTRY_TEMPLATES['generic'] ?? null;
    if (!$tpl || !array_key_exists('quote', $tpl)) return (int) OPP_DEFAULT_STAGES[2][2];
    return $tpl['quote'] === null ? null : (int) $tpl['funnel'][(int) $tpl['quote']][2];
}
//  ['idx' => position in $stages, 'stage' => row] of the funnel's quotation stage, or null.
function opp_quote_stage(array $stages, $pipelineId = 0) {
    $pct = opp_quote_stage_pct($pipelineId);
    if ($pct === null) return null;
    foreach (array_values($stages) as $i => $s)
        if (($s['kind'] ?? '') === 'OPEN' && (int) $s['probability'] >= $pct) return ['idx' => $i, 'stage' => $s];
    return null;
}
//  Does moving deal $o to $to need a quotation it does not have? Returns the quotation stage's name, or ''.
function opp_needs_quote_for($o, $to) {
    if (($to['kind'] ?? '') !== 'OPEN') return '';
    $stages = array_values(pipeline_stages((int) $o['pipeline_id']) ?: []);
    $qs = opp_quote_stage($stages, (int) $o['pipeline_id']);
    if (!$qs) return '';
    $ti = -1; foreach ($stages as $i => $s) if ((int) $s['id'] === (int) $to['id']) $ti = $i;
    if ($ti < $qs['idx']) return '';
    return opp_quotes((int) $o['id']) ? '' : (string) $qs['stage']['name'];
}

// Moving to a WON or LOST stage is not the same as moving between open stages:
// it closes the deal, and a loss needs a reason. The stage's `kind` decides,
// which is why stages are configurable and the rule is not.
// $bypassGate is passed only by the approval itself, replaying a move somebody
// already asked for and somebody else agreed to. Nothing else may pass it, which
// is why it is the last parameter and not part of $b — a value in $b comes from
// $_POST, and a gate a form could switch off is not a gate.
function opp_move($oppId, $stageId, array $b = [], $bypassGate = false) {
    opp_migrate();
    $o = opp_row($oppId);
    if (!$o) return ['err' => 'That ' . Tl('opportunity') . ' no longer exists.'];
    if ($o['status'] !== 'OPEN') return ['err' => 'That ' . Tl('opportunity') . ' is already ' . strtolower(OPP_STATUS[$o['status']] ?? $o['status']) . '.'];
    $to = stage_row((int)$stageId);
    if (!$to) return ['err' => 'Choose a stage to move it to.'];
    //  A stage of this deal's own funnel only (as for leads) — a stage of another funnel, from an
    //  old tab or a typed form, made the deal vanish from its board (test book SALA-020).
    if ((int)($o['pipeline_id'] ?? 0) && (int)$to['pipeline_id'] !== (int)$o['pipeline_id'])
        return ['err' => 'That stage belongs to another funnel. Pick a stage of this ' . Tl('opportunity') . '\'s own funnel (or change its funnel first).'];

    // Refuse a move to the stage it is already in. The dropdown pre-selects the
    // current stage, so pressing "Move it" without changing anything used to go
    // straight through: it flashed "Moved.", wrote a history row reading
    // "Enquiry received → Enquiry received", and — the real damage — reset
    // stage_since, so "in this stage: 0 days" and every stalled-deal and
    // service-level figure that counts from it silently went back to zero.
    // From the outside it looked like the button did nothing. It did worse.
    if ((int)$to['id'] === (int)$o['stage_id'])
        return ['err' => 'This deal is already at "' . $to['name'] . '". Pick a different stage to move it to.'];

    $kind = (string)$to['kind'];
    if ($kind === 'LOST' && trim((string)($b['lost_reason'] ?? '')) === '')
        return ['err' => 'A deal marked lost needs a reason — it is the only thing that makes the loss useful later.'];

    //  D3 — the quotation stage and later need a quotation, or "Sent outside EXAACT"
    //  with a reason. Asked before the stage gate, so an approval request carries it.
    //  (The approval replay and sending a quotation pass $bypassGate: the first was
    //  checked when it was asked, the second has its quotation.)
    $outside = '';
    if (!$bypassGate && ($qName = opp_needs_quote_for($o, $to)) !== '') {
        if (empty($b['sent_outside']))
            return ['err' => 'A deal reaches "' . $qName . '" (and later) only with a ' . Tl('quote') . ' on it. Make or link the ' . Tl('quote')
                           . ' first — or, if it went to the ' . Tl('client') . ' outside EXAACT, tick "Sent outside EXAACT" and say why.'];
        $outside = trim((string) ($b['outside_reason'] ?? ''));
        if ($outside === '') return ['err' => 'You ticked "Sent outside EXAACT" — say why (for example "e-mailed from Outlook on 18 Nov, ref ABC/123"). It is kept in the deal\'s history.'];
    } elseif (!empty($b['sent_outside'])) $outside = trim((string) ($b['outside_reason'] ?? ''));

    // The gate. Checked after the reason is demanded, so a request that is going
    // to need one carries it, rather than the approver being asked to invent why
    // somebody else's deal was lost.
    if (!$bypassGate && function_exists('gate_match')) {
        if ($held = gate_open_request('OPPORTUNITY', (int)$o['id']))
            return ['err' => 'This deal is already waiting on an approval to move. Withdraw that request first.'];
        $g = gate_match('OPPORTUNITY', $to, (float)$o['value'], (string)$o['sbu'], (int)$o['pipeline_id']);
        if ($g) return gate_request('OPPORTUNITY', (int)$o['id'], $g, (int)$o['stage_id'], $to,
                                    (float)$o['value'], (string)$o['sbu'], $b, (string)($b['gate_note'] ?? ''));
    }

    $status = $kind === 'WON' ? 'WON' : ($kind === 'LOST' ? 'LOST' : 'OPEN');
    $u = current_user();
    // Who won it. On an ordinary move that is whoever pressed the button. On an
    // approved move it is the person who ASKED, not the person who agreed — a
    // manager who approves forty wins a quarter would otherwise appear on the
    // dashboard to have won all forty, and the sales figures would be nonsense.
    // Only the approval replay may set this, which is why it is read solely when
    // $bypassGate is true; $b is $_POST on every other path.
    $actor = $u ? user_name($u) : '';
    if ($bypassGate && trim((string)($b['_actor'] ?? '')) !== '') $actor = substr(trim((string)$b['_actor']), 0, 150);
    opp_record_move($o, $to);
    db()->prepare("UPDATE opportunities SET stage_id=?, status=?, probability=?, stage_since=?,
                   lost_reason=?, lost_note=?, lost_to=?, won_at=?, won_by=?, updated_at=? WHERE id=?")
       ->execute([(int)$to['id'], $status, (int)$to['probability'], date('c'),
                  $kind === 'LOST' ? (string)($b['lost_reason'] ?? '') : (string)$o['lost_reason'],
                  $kind === 'LOST' ? (string)($b['lost_note'] ?? '') : (string)$o['lost_note'],
                  $kind === 'LOST' ? (string)($b['lost_to'] ?? '') : (string)$o['lost_to'],
                  $status !== 'OPEN' ? date('c') : (string)$o['won_at'],
                  $status !== 'OPEN' ? $actor : (string)$o['won_by'],
                  date('c'), (int)$o['id']]);
    if (function_exists('act_log'))
        act_log('OPPORTUNITY', (int)$o['id'], 'SYSTEM',
                'Moved to ' . $to['name'] . ($status !== 'OPEN' ? ' — ' . strtolower(OPP_STATUS[$status]) : ''),
                ['auto' => 1, 'partner_id' => $o['partner_id'] ?: null,
                 'outcome' => $status === 'WON' ? 'won' : ($status === 'LOST' ? 'lost' : '')]);
    //  D3 — moved on without a quotation in EXAACT: the reason goes into the history.
    if ($outside !== '' && function_exists('act_log'))
        act_log('OPPORTUNITY', (int)$o['id'], 'SYSTEM', 'Moved to ' . $to['name'] . ' with no ' . Tl('quote') . ' in EXAACT — sent outside EXAACT ('
                . ($actor !== '' ? 'by ' . $actor : '') . '): ' . mb_substr($outside, 0, 400),
                ['auto' => 1, 'partner_id' => $o['partner_id'] ?: null, 'body' => $outside]);
    //  A won deal closes the lead it came from (owner, 12 Nov 2026).
    $leadNote = ($status === 'WON' && function_exists('lead_close_for_won_deal')) ? lead_close_for_won_deal((int)$o['id']) : '';
    return ['ok' => true, 'status' => $status, 'lead_note' => $leadNote];
}

// D-22 — a manager reopens a won or lost deal, with a reason, back to the stage
// it left. A won deal that has already become an order or a contract is not
// reopened: that work is under way, and is changed where it is.
function opp_reopen($oppId, $reason) {
    opp_migrate();
    $o = opp_row($oppId);
    if (!$o) return ['err' => 'That ' . Tl('opportunity') . ' no longer exists.'];
    if (!leads_can_reopen()) return ['err' => 'Only a manager can reopen a closed deal.'];
    if (!in_array((string)$o['status'], ['WON', 'LOST'], true)) return ['err' => 'This deal is still open.'];
    if ($o['status'] === 'WON' && (trim((string)($o['sent_to_accounts_at'] ?? '')) !== '' || (int)($o['contract_id'] ?? 0) || (int)($o['call_id'] ?? 0)))
        return ['err' => 'This deal has already become an order or a contract, so it is not reopened — change the order or contract instead.'];
    $reason = trim((string)$reason);
    if ($reason === '') return ['err' => 'Say why the deal is being reopened — it is written in its history.'];
    $to = closed_reopen_stage('opportunity_stage_history', 'opportunity_id', (int)$o['id'], (int)$o['pipeline_id']);
    if (!$to) return ['err' => 'This deal\'s pipeline has no open stage to return it to.'];
    opp_record_move($o, $to);
    db()->prepare("UPDATE opportunities SET status='OPEN', stage_id=?, probability=?, stage_since=?, lost_reason='', lost_note='', lost_to='',
                   won_at='', won_by='', updated_at=? WHERE id=?")
       ->execute([(int)$to['id'], (int)$to['probability'], date('c'), date('c'), (int)$o['id']]);
    if (function_exists('act_log'))
        act_log('OPPORTUNITY', (int)$o['id'], 'SYSTEM', 'Reopened by ' . user_name(current_user()) . ' — ' . $reason,
                ['auto' => 1, 'partner_id' => $o['partner_id'] ?: null,
                 'body' => 'It had been ' . strtolower((string)$o['status']) . ($o['status'] === 'LOST' ? ': ' . trim((string)$o['lost_reason'] . ' ' . (string)$o['lost_note']) : ' by ' . (string)$o['won_by'])]);
    return ['ok' => true, 'stage' => $to['name']];
}

function opp_update($oppId, array $b) {
    opp_migrate();
    $o = opp_row($oppId);
    if (!$o) return 'That ' . Tl('opportunity') . ' no longer exists.';
    if (($mp = opp_form_err(array_intersect_key($b, ['contact_phone' => 1]), (string) ($o['contact_phone'] ?? ''))) !== '') return $mp;

    // ---- The pipeline, which used to be permanent -------------------------
    //  Reported: "once the pipeline is selected nothing can be changed". True —
    //  pipeline_id was never in this UPDATE, so a deal put on the wrong pipeline
    //  by one wrong click at creation stayed there for ever, and the only way
    //  out was to abandon it and re-key the whole thing.
    //
    //  Changing it cannot be a simple field write: the stage the deal is sitting
    //  in belongs to the OLD pipeline, and leaving it there would give a deal a
    //  stage from one pipeline and a pipeline from another — which every board,
    //  funnel and forecast then disagrees about. So the deal is moved to the
    //  first open stage of the new pipeline and the change is recorded in the
    //  history, where somebody can see it happened.
    $newPipe = (int)($b['pipeline_id'] ?? 0);
    $pipeMoved = false;
    if ($newPipe && $newPipe !== (int)$o['pipeline_id']) {
        if (($o['status'] ?? 'OPEN') !== 'OPEN')
            return 'This deal is already closed, so its pipeline cannot be changed. Its history has to stay as it was decided.';
        // Never trust the dropdown for this: a lead pipeline would hand the deal
        // stages that no funnel or forecast expects to find on an opportunity.
        $pk = ops_val("SELECT entity_kind FROM pipelines WHERE id=?", [$newPipe]);
        if ((string)$pk !== 'OPPORTUNITY')
            return 'That is a lead pipeline, not a deal pipeline. Pick one built for ' . Tlp('opportunity') . '.';
        $stages = function_exists('pipeline_stages') ? pipeline_stages($newPipe) : [];
        $first = null;
        foreach ($stages as $st) if (($st['kind'] ?? 'OPEN') === 'OPEN') { $first = $st; break; }
        if (!$first) return 'That pipeline has no open stage to move the deal into. Add one first under Pipelines & funnels.';
        // Recorded BEFORE the row changes, because opp_record_move() reads the
        // stage it is moving away from off the row it is given.
        opp_record_move($o, $first);
        db()->prepare("UPDATE opportunities SET pipeline_id=?, stage_id=?, probability=?, stage_since=? WHERE id=?")
           ->execute([$newPipe, (int)$first['id'], (int)($first['probability'] ?? 0), date('c'), (int)$o['id']]);
        if (function_exists('act_log'))
            act_log('OPPORTUNITY', (int)$o['id'], 'PIPELINE', 'Moved onto a different pipeline, and to its first open stage.');
        $pipeMoved = true;
    }

    // ---- Allocation, not a typed name -------------------------------------
    //  owner_name was free text here too, so owner_user_id — which "my deals"
    //  and every reminder read — could say one person while the screen said
    //  another.
    $ownerId = ($b['owner_user_id'] ?? '') !== '' ? (int)$b['owner_user_id'] : (int)($o['owner_user_id'] ?? 0);
    $ownerNm = (string)($o['owner_name'] ?? '');
    if ($ownerId) {
        $ou = ops_one("SELECT * FROM users WHERE id=? AND is_active=1", [$ownerId]);
        if (!$ou) return 'That person is not an active user, so the deal cannot be allocated to them.';
        $ownerNm = user_name($ou);
    } else { $ownerNm = ''; }

    // ---- The customer -----------------------------------------------------
    //  Only settable at creation until now, so a deal opened from a lead had
    //  none — and the lead conversion, which is what makes the customer, ran
    //  afterwards and never came back to say so. That deal reached Won and
    //  stopped: no customer, no order, and no field anywhere to fix it.
    //
    //  Changing it once an order exists would leave the order pointing at one
    //  customer and the deal at another, so that is refused. Everything before
    //  the order is still being decided, and may be corrected.
    if (array_key_exists('partner_id', $b)) {
        $newPartner = (int)$b['partner_id'];
        if ($newPartner !== (int)($o['partner_id'] ?? 0)) {
            if (!empty($o['call_id']))
                return 'An order has already been raised from this deal, so its customer cannot be changed now.';
            $pn = '';
            if ($newPartner) {
                $bp = ops_one("SELECT id, display_name, legal_name FROM business_partners
                               WHERE id=? AND is_client=1", [$newPartner]);
                if (!$bp) return 'That customer is not on the master, so the deal cannot be pointed at them.';
                $pn = (string)($bp['display_name'] ?: $bp['legal_name']);
            }
            db()->prepare("UPDATE opportunities SET partner_id=?, partner_name=? WHERE id=?")
               ->execute([$newPartner ?: null, $pn, (int)$o['id']]);
            if (function_exists('act_log'))
                act_log('OPPORTUNITY', (int)$o['id'], 'CUSTOMER',
                        $newPartner ? 'Customer set to ' . $pn . '.' : 'Customer cleared.');
        }
    }

    // A FIELD THE FORM DID NOT POST IS NOT A FIELD SOMEBODY CLEARED. The values
    // below read `?? $o[...]` rather than `?? ''`, so a form carrying only part
    // of the deal leaves the rest alone. `??` falls back only when the key is
    // ABSENT, so a box the user genuinely emptied still posts '' and is still
    // cleared — the full form behaves exactly as it did.
    //  The same checks as when the deal was opened (test book SALA-019 / SALA-017).
    if (array_key_exists('name', $b) && trim((string)$b['name']) === '') return 'Give the ' . Tl('opportunity') . ' a name — what is the piece of business?';
    //  Sales redesign Stage 3 (owner, 21 Nov 2026, approved backend items 6 and 7): the deal's
    //  boxes get the lead form's own checks — a value of 0 or more and real calendar dates —
    //  and the business unit can be set (DEF-15), from the units this person's scope covers.
    //  A unit the form did not send, or sent unchanged, is left as it is.
    if (($fe = opp_form_err($b)) !== '') return $fe;
    if (array_key_exists('sbu', $b) && (string)$b['sbu'] !== (string)($o['sbu'] ?? '') && ($se = opp_sbu_err($b['sbu'])) !== '') return $se;
    $newOff = (int)($b['office_id'] ?? $o['office_id']);
    if ($newOff && $newOff !== (int)$o['office_id'] && function_exists('scope_office_allows') && !scope_office_allows($newOff))
        return 'You can move ' . Tla('opportunity') . ' only to an office / branch you work for.';
    //  Owner, 26 Nov 2026 (LP-20): the person it is with must be able to open it in its
    //  (new) branch and unit — asked when the person, the branch or the unit changes.
    $newSbu = (string)($b['sbu'] ?? $o['sbu']);
    if ($ownerId && !empty($ou) && function_exists('sales_handover_problem')
        && ($ownerId !== (int)($o['owner_user_id'] ?? 0) || $newOff !== (int)($o['office_id'] ?? 0) || $newSbu !== (string)($o['sbu'] ?? ''))
        && ($hp = sales_handover_problem($ou, $newOff, $newSbu, Tl('opportunity'))) !== '')
        return $hp;
    db()->prepare("UPDATE opportunities SET name=?, value=?, expected_close=?, requirement=?, competitor=?,
                   contact_name=?, contact_email=?, contact_phone=?, owner_user_id=?, owner_name=?, office_id=?, sbu=?,
                   next_action_on=?, next_action=?, updated_at=? WHERE id=?")
       ->execute([trim((string)($b['name'] ?? $o['name'])), (float)($b['value'] ?? $o['value']),
                  (string)($b['expected_close'] ?? $o['expected_close']), (string)($b['requirement'] ?? $o['requirement']),
                  (string)($b['competitor'] ?? $o['competitor']), (string)($b['contact_name'] ?? $o['contact_name']),
                  (string)($b['contact_email'] ?? $o['contact_email']), (string)($b['contact_phone'] ?? $o['contact_phone']),
                  $ownerId ?: null, $ownerNm, (int)($b['office_id'] ?? $o['office_id']) ?: null,
                  (string)($b['sbu'] ?? $o['sbu']), (string)($b['next_action_on'] ?? $o['next_action_on']),
                  (string)($b['next_action'] ?? $o['next_action']), date('c'), (int)$o['id']]);
    return $pipeMoved ? '' : '';
}

// Attaching a quotation is what makes "one deal, three quotations" countable.
function opp_link_quote($oppId, $quoteId) {
    opp_migrate();
    $o = opp_row($oppId);
    if (!$o) return 'That ' . Tl('opportunity') . ' no longer exists.';
    $q = opp_try(fn() => ops_one("SELECT id, quote_no, office_id FROM quotations WHERE id=?", [(int)$quoteId]), null);
    if (!$q) return 'That quotation no longer exists.';
    if (!empty($q['office_id']) && function_exists('scope_office_allows') && !scope_office_allows((int)$q['office_id']))
        return 'That ' . Tl('quote') . ' belongs to another office / branch.';
    if (opp_try(fn() => ops_val("SELECT id FROM opportunity_quotes WHERE opportunity_id=? AND quotation_id=?",
                                [(int)$oppId, (int)$quoteId]), null)) return 'It is already attached.';
    db()->prepare("INSERT INTO opportunity_quotes (opportunity_id,quotation_id,linked_by,linked_at) VALUES (?,?,?,?)")
       ->execute([(int)$oppId, (int)$quoteId, user_name(current_user()), date('c')]);
    if (function_exists('act_log'))
        act_log('OPPORTUNITY', (int)$oppId, 'SYSTEM', 'Quotation ' . $q['quote_no'] . ' attached',
                ['auto' => 1, 'partner_id' => $o['partner_id'] ?: null]);
    return '';
}

function opp_unlink_quote($oppId, $quoteId) {
    opp_migrate();
    //  An accepted quotation is how this deal was won and is already with Accounts;
    //  detaching it would let the same sale be sent to Accounts a second time.
    $st = (string)opp_try(fn() => ops_val("SELECT status FROM quotations WHERE id=?", [(int)$quoteId]), '');
    if ($st === 'ACCEPTED') return 'An accepted ' . Tl('quote') . ' is how this ' . Tl('opportunity') . ' was won, so it stays attached (one sale, one contract).';
    db()->prepare("DELETE FROM opportunity_quotes WHERE opportunity_id=? AND quotation_id=?")
       ->execute([(int)$oppId, (int)$quoteId]);
    return '';
}

// Create a fresh DRAFT quotation straight from the deal — the forward step the
// pipeline was missing (you could only attach an existing one). It carries the
// customer, the deal name and the working value across, links itself back to the
// opportunity so the forecast stays joined, and lands on the quote so line items
// can be added and it can be submitted. Returns ['id','no'] or ['err'].
//  A customer the company has stopped trading with (on hold, blocked …) gets no quotation —
//  the same rule as the quotation form and the enquiry form (D-12; test book SALA-029).
function opp_trade_block(array $o) {
    return (!empty($o['partner_id']) && function_exists('partner_trade_block')) ? (string)partner_trade_block((int)$o['partner_id']) : '';
}
function opp_create_quote($oppId) {
    opp_migrate();
    $o = opp_row($oppId);
    if (!$o) return ['err' => 'That ' . Tl('opportunity') . ' no longer exists.'];
    if (($tb = opp_trade_block($o)) !== '') return ['err' => $tb];
    //  Owner, 13 Nov 2026 (bounce list 2.1): a deal could not quote until it had a customer
    //  RECORD, and for a new prospect the only way to get one was to mark its lead "won"
    //  before anything was sold. A quotation made straight from a lead never needed that:
    //  it carries the typed name, and the customer record is created by itself at the
    //  moment the quotation is accepted (quote_land_on_client), which also puts it on the
    //  deal. A deal now works the same way — one rule for both roads.
    $pid = (int)($o['partner_id'] ?? 0);
    $clientName = $pid ? (string) ops_val("SELECT COALESCE(display_name, legal_name) FROM business_partners WHERE id=?", [$pid])
                       : trim((string)($o['partner_name'] ?? ''));
    if ($clientName === '')
        return ['err' => 'Type the customer\'s name on the deal first (Actions → Edit the details) — the ' . Tl('quote') . ' is addressed to them.'];
    try {
        $no = ops_next_code('quotations', 'quote_no', 'Q');
        $val = (float)($o['value'] ?? 0);
        db()->prepare("INSERT INTO quotations
            (quote_no, rev, is_current, client_id, client_name, office_id, subject, site_location,
             currency, validity_days, subtotal, gst_pct, gst_amount, total_amount, status, created_by, created_at)
            VALUES (?,0,1,?,?,?,?, '', 'INR',30, ?,0,0,?, 'DRAFT', ?,?)")
          ->execute([$no, $pid ?: null, $clientName, (int)($o['office_id'] ?? 0) ?: null,
                     trim((string)$o['name']) ?: ('Deal ' . (string)$o['ref']), $val, $val,
                     function_exists('user_name') ? user_name(current_user()) : '', date('c')]);
        $qid = (int)db()->lastInsertId();
        if (function_exists('crm_quote_seed_terms')) crm_quote_seed_terms($qid);
        opp_link_quote($oppId, $qid);        // keep the deal and the quote joined
        if (function_exists('crm_log_created')) crm_log_created($qid, 'from deal ' . (string)$o['ref']);
        return ['id' => $qid, 'no' => $no];
    } catch (Throwable $e) { return ['err' => 'The quotation could not be created: ' . $e->getMessage()]; }
}

// A lead that is worth pursuing becomes an opportunity. This replaces going
// straight to an enquiry: the enquiry is still raised, because the existing
// funnel reads it, but the DEAL now has somewhere to live while it is being won.
function opp_from_lead($leadId, array $b = []) {
    opp_migrate();
    if (!function_exists('lead_row')) return ['err' => 'Leads are not available on this installation.'];
    $l = lead_row($leadId);
    if (!$l) return ['err' => 'That lead no longer exists.'];
    //  Only a lead of an office this person works for (test book SALA-031).
    if (!empty($l['office_id']) && current_user() && function_exists('scope_office_allows') && !scope_office_allows((int)$l['office_id']))
        return ['err' => 'That lead belongs to another office / branch.'];
    $existing = opp_try(fn() => ops_val("SELECT id FROM opportunities WHERE lead_id=?", [(int)$leadId]), null);
    if ($existing) return ['id' => (int)$existing, 'existing' => true];

    $r = opp_create([
        'name'           => trim((string)($b['name'] ?? '')) ?: ($l['company_name'] . ' — ' . ($l['requirement'] ? mb_substr((string)$l['requirement'], 0, 60) : Tl('opportunity'))),
        'partner_id'     => (int)($b['partner_id'] ?? 0) ?: (int)($l['partner_id'] ?? 0),
        'partner_name'   => (string)$l['company_name'],
        'lead_id'        => (int)$l['id'],
        'value'          => (float)($b['value'] ?? $l['value']),
        'expected_close' => (string)($b['expected_close'] ?? $l['expected_close']),
        'source'         => (string)$l['source'],
        'requirement'    => (string)$l['requirement'],
        'contact_name'   => (string)$l['contact_name'],
        'contact_email'  => (string)$l['contact_email'],
        'contact_phone'  => (string)$l['contact_phone'],
        'owner_name'     => (string)$l['owner_name'],
        'office_id'      => (int)($l['office_id'] ?? 0),
        'sbu'            => (string)$l['sbu'],
    ]);
    return $r;
}

// ---- Winning a deal, and what happens next ---------------------------------
//  This is the handover the whole flow was missing. `calls.quotation_id` existed
//  and was empty on all 160 orders, because nothing ever created an order FROM
//  the sale — somebody keyed a fresh one and the link was never made.
//
//  Raising the order from the won deal carries across, in one act:
//      the customer · the accepted quotation · its contract number ·
//      the value that was agreed · the branch · the requirement as the notes
//
//  MODULE BOUNDARY. Operations may not be installed — the CRM is sold on its
//  own. So this is offered only when the operations module is licensed AND the
//  person can create an order. On a Sales-only install a won deal simply
//  closes, and nothing on screen refers to work that installation cannot do.

// Can this deal become an order at all, and if not, why not.
function opp_order_block($o) {
    if (!function_exists('licence_enabled') || !licence_enabled('operations'))
        return 'not-installed';                       // Sales-only: say nothing about orders
    if (($o['status'] ?? '') !== 'WON') return 'Only a won ' . Tl('opportunity') . ' becomes an order.';
    if (empty($o['partner_id']))
        return 'It has no customer on the master yet, so an order has nowhere to point. Add them as a customer first.';
    if (!empty($o['call_id'])) return 'An order has already been raised from this deal.';
    return '';
}

// The one next step for a WON deal, in the same words the deal screen shows
// (owner, test book SAL-030, 12 Nov 2026: the message "Won. Raise the order
// when the customer confirms." contradicted the banner "… said yes" and the
// button the screen actually offered, "Send to Accounts to register the
// contract"). A win goes to Accounts first; a direct order is the side path.
//  THE QUOTATION THAT CARRIES THIS DEAL'S SALE (owner, 13 Nov 2026 — bounce list 2.2).
//  A deal won because its quotation was accepted goes to Accounts THROUGH that
//  quotation: Accounts register the contract on the quotation. The deal did not know
//  this. It went on saying "send it to Accounts", accepted the press, and Accounts were
//  then asked to register a second contract for the same sale.
//  Returns the accepted quotation (or one that already has a contract), with the
//  contract's own state when there is one — or null for a deal with no such quotation.
function opp_winning_quote($oppId) {
    $pick = null;
    foreach (opp_quotes($oppId) ?: [] as $q) {
        $has = trim((string)($q['contract_number'] ?? '')) !== '';
        if ($has) { $pick = $q; break; }                                   // a contract already — that settles it
        if ((string)$q['status'] === 'ACCEPTED' && (!$pick || !empty($q['is_current']))) $pick = $q;
    }
    if (!$pick) return null;
    $pick['contract'] = trim((string)($pick['contract_number'] ?? '')) !== ''
        ? (opp_try(fn() => ops_one("SELECT pc.* FROM partner_contracts pc JOIN quotations q ON q.contract_id=pc.id WHERE q.id=?", [(int)$pick['id']]), null)
           ?: opp_try(fn() => ops_one("SELECT * FROM partner_contracts WHERE contract_number=? ORDER BY id DESC LIMIT 1", [(string)$pick['contract_number']]), null) ?: null)
        : null;
    $pick['label'] = (string)$pick['quote_no'] . ((int)$pick['rev'] > 0 ? ' r' . (int)$pick['rev'] : '');
    return $pick;
}
//  WHERE THE DEAL'S QUOTATION STANDS, in one line (bounce list 2.3). An open deal went on
//  reading "No next step noted" while its quotation was approved and waiting to be sent;
//  a lead already says "Your quote Q-… is approved — ready to send". Same words here.
//  Returns ['id','label','status','text'] for the newest live quotation, or null.
function opp_quote_now($oppId) {
    $live = null;
    foreach (opp_quotes($oppId) ?: [] as $q) {
        if (isset($q['is_current']) && !(int)$q['is_current']) continue;        // an earlier revision
        if (!$live || (int)$q['id'] > (int)$live['id']) $live = $q;
    }
    if (!$live) return null;
    $say = ['DRAFT' => 'is being prepared — finish it and submit it for approval', 'PENDING_APPROVAL' => 'is waiting for approval',
            'APPROVED' => 'is approved — ready to send to them', 'SENT' => 'is sent — waiting for their answer',
            'REJECTED' => 'was sent back by the approver — correct it and submit again', 'ACCEPTED' => 'is accepted',
            'LOST' => 'was not accepted', 'EXPIRED' => 'has expired — raise a revision to send a fresh one'];
    $st = (string)$live['status']; $label = (string)$live['quote_no'] . ((int)$live['rev'] > 0 ? ' r' . (int)$live['rev'] : '');
    return ['id' => (int)$live['id'], 'label' => $label, 'status' => $st, 'text' => ucfirst(Tl('quote')) . ' ' . $label . ' ' . ($say[$st] ?? strtolower($st)) . '.'];
}

//  Why this deal must not be handed to Accounts (or registered) on its own: '' when it may.
function opp_own_contract_block(array $o) {
    $w = opp_winning_quote((int)$o['id']);
    if (!$w) return '';
    return trim((string)($w['contract_number'] ?? '')) !== ''
        ? 'This deal was won through ' . Tl('quote') . ' ' . $w['label'] . ', which already has contract ' . $w['contract_number'] . '. One sale, one contract — there is nothing more to register from the deal.'
        : 'This deal was won through ' . Tl('quote') . ' ' . $w['label'] . ', so it is already with Accounts: they register the contract on that ' . Tl('quote') . '. Sending the deal as well could give one sale two contracts.';
}

function opp_won_next(array $o) {
    if (!empty($o['call_id'])) return 'The work order is raised — open it from this deal.';
    //  Won through a quotation: the contract lives on the quotation, not on the deal.
    if (empty($o['contract_id']) && !empty($o['id']) && ($w = opp_winning_quote((int)$o['id']))) {
        if (trim((string)($w['contract_number'] ?? '')) === '')
            return 'It is with Accounts through ' . Tl('quote') . ' ' . $w['label'] . ' — they register the contract there. Nothing more for you to do here.';
        $wos = strtoupper((string)($w['contract']['open_status'] ?? '') ?: 'OPEN');
        return 'Contract ' . $w['contract_number'] . ' (from ' . Tl('quote') . ' ' . $w['label'] . ') is '
             . ($wos === 'OPEN' ? 'open — the orders are raised from it.' : ($wos === 'PENDING' ? 'registered and waiting for approval; then the orders are raised from it.'
                                                                                            : 'registered but not open (' . strtolower(CONTRACT_OPEN_STATES[$wos] ?? $wos) . ').'));
    }
    if (!empty($o['contract_id'])) {
        $os = strtoupper((string)(ops_val("SELECT open_status FROM partner_contracts WHERE id=?", [(int)$o['contract_id']]) ?: 'OPEN'));
        return $os === 'OPEN' ? 'The contract is registered and open — the orders are raised from it.'
                              : ($os === 'PENDING' ? 'The contract is registered and waiting for approval; then the orders are raised from it.'
                                                   : 'The contract is registered but not open (' . strtolower(CONTRACT_OPEN_STATES[$os] ?? $os) . ') — see it under Actions.');
    }
    if (trim((string)($o['sent_to_accounts_at'] ?? '')) !== '')
        //  Said to whoever is reading: the person who registers contracts must not be told
        //  "nothing more for you to do" on the very deal that is waiting for them (3.4).
        return (function_exists('can') && (can('crm.contract.register') || is_master()))
            ? 'Yours to do — register the contract (Actions tab here, or your "Contracts to register" list).'
            : 'It is with Accounts to register the contract — nothing more for you to do here.';
    if (empty($o['partner_id'])) return 'Next: add the customer to the master (Actions tab), then send it to Accounts to register the contract.';
    return 'Next: on the Actions tab, send it to Accounts to register the contract.';
}

// Which quotation the order should carry: the accepted one, else the newest
// attached. Stated on screen either way, because guessing silently is how the
// wrong rate ends up on a job.
function opp_order_quote($oppId) {
    $qs = opp_quotes($oppId);
    if (!$qs) return null;
    foreach ($qs as $q) if (strtoupper((string)$q['status']) === 'ACCEPTED') return $q;
    return $qs[count($qs) - 1];
}

//  Owner, 6 Dec 2026 ("no ₹0 call"): "Raise order" no longer inserts a work order by
//  itself. It checks the deal may become an order and returns the address of the normal
//  New inspection call form, filled in from the deal (opp_order_prefill()); the form's
//  own checks apply (unit rate above 0 and the rest) and the deal is linked to the call
//  when it is saved (opp_link_order(), called from call_new_link_origin()).
function opp_raise_order($oppId, array $b = []) {
    $p = opp_order_prefill($oppId, $b);
    if (!empty($p['err'])) return $p;
    $q = ['from_opp' => (int)$oppId];
    if ((int)($b['executing_office_id'] ?? 0)) $q['opp_exec'] = (int)$b['executing_office_id'];
    if (trim((string)($b['contract_number'] ?? '')) !== '') $q['opp_cn'] = trim((string)$b['contract_number']);
    if (trim((string)($b['inspection_required_date'] ?? '')) !== '') $q['opp_wanted'] = substr(trim((string)$b['inspection_required_date']), 0, 10);
    return ['ok' => true, 'url' => '/call-new?' . http_build_query($q), 'call' => $p['call'], 'quote' => $p['quote']];
}
// What the New inspection call form opens with for a won deal: ['call' => fields, 'quote' => row]
// or ['err' => why]. The customer, the quotation (accepted, else the newest) with its contract
// number, the deal's branch as the contracting office, the executing branch chosen on the deal,
// the business unit, the wanted-by date, and — when the quotation has one line — that line.
function opp_order_prefill($oppId, array $b = []) {
    opp_migrate();
    $o = opp_row($oppId);
    if (!$o) return ['err' => 'That ' . Tl('opportunity') . ' no longer exists.'];
    $why = opp_order_block($o);
    if ($why === 'not-installed') return ['err' => 'Operations is not switched on for this installation.'];
    if ($why !== '') return ['err' => $why];
    // D-12 — no new work order for a customer who is blocked.
    if (!empty($o['partner_id']) && function_exists('partner_trade_block') && ($tb = partner_trade_block((int)$o['partner_id'])) !== '') return ['err' => $tb];
    $q = opp_order_quote((int)$o['id']);
    $call = ['client_id' => (int)$o['partner_id'], 'from_opp' => (int)$o['id'],
             'sbu' => (string)($o['sbu'] ?? ''),
             'notes' => trim('Raised from ' . Tl('opportunity') . ' ' . $o['ref'] . ' — ' . $o['name'] . ' ' . preg_replace('/\s+/', ' ', (string)($o['requirement'] ?? '')))];
    if ((int)($o['office_id'] ?? 0)) $call['ibo_office_id'] = (int)$o['office_id'];
    $ex = (int)($b['executing_office_id'] ?? 0) ?: (int)($o['office_id'] ?? 0);
    if ($ex) $call['executing_office_id'] = $ex;
    $cn = trim((string)($b['contract_number'] ?? '')) ?: trim((string)($q['contract_number'] ?? ''));
    if ($cn !== '') $call['contract_number'] = $cn;
    $want = substr(trim((string)($b['inspection_required_date'] ?? '')), 0, 10);
    if ($want !== '') $call['inspection_required_date'] = $want;
    if ($q) {
        $call['quotation_id'] = (int)$q['id'];
        if (!empty($q['vendor_id'])) $call['vendor_id'] = (int)$q['vendor_id'];
        $lines = ops_all("SELECT id, sbu, activity_id, rate, unit FROM quote_lines WHERE quote_id=? ORDER BY line_no, id", [(int)$q['id']]) ?: [];
        if (count($lines) === 1) {
            $l = $lines[0];
            $call['quote_line_id'] = (int)$l['id'];
            if ((int)($l['activity_id'] ?? 0)) $call['activity_id'] = (int)$l['activity_id'];
            if ($call['sbu'] === '' && trim((string)$l['sbu']) !== '') $call['sbu'] = (string)$l['sbu'];
            if ((float)$l['rate'] > 0) $call['billable_rate'] = (float)$l['rate'];
            $u = strtoupper(trim((string)$l['unit']));
            if (isset(CREDIT_TYPES[$u])) $call['billable_basis'] = $u;
        }
    }
    return ['ok' => true, 'call' => $call, 'quote' => $q];
}
// The deal is linked to the work order saved from its pre-filled form — as the old direct
// door did: opportunities.call_id + won_quotation_id, and a line on both timelines. Only a
// won deal with no order yet, for the same customer. Returns words for the save message.
function opp_link_order($oppId, $callId, $clientId, $quoteId = 0) {
    $o = opp_row($oppId);
    if (!$o || opp_order_block($o) !== '' || (int)$o['partner_id'] !== (int)$clientId) return '';
    $code = (string)ops_val("SELECT call_code FROM calls WHERE id=?", [(int)$callId]);
    $qid = (int)$quoteId ?: (int)(opp_order_quote((int)$o['id'])['id'] ?? 0);
    db()->prepare("UPDATE opportunities SET call_id=?, won_quotation_id=?, updated_at=? WHERE id=?")
       ->execute([(int)$callId, $qid ?: null, date('c'), (int)$o['id']]);
    if (function_exists('act_log')) {
        act_log('OPPORTUNITY', (int)$o['id'], 'SYSTEM', 'Order ' . $code . ' raised from this deal',
                ['auto' => 1, 'partner_id' => $o['partner_id'] ?: null]);
        act_log('CALL', (int)$callId, 'SYSTEM', 'Raised from ' . Tl('opportunity') . ' ' . $o['ref'],
                ['auto' => 1, 'partner_id' => $o['partner_id'] ?: null]);
    }
    return ' Linked to ' . Tl('opportunity') . ' ' . $o['ref'] . '.';
}

// ---- Direct win (no quotation) → Accounts registers the contract ------------
//  A deal can be won without ever raising a quotation (an order received direct).
//  Rather than let it skip Finance and drop straight onto a call, the sales owner
//  hands it to Accounts here; Accounts then register a contract straight from the
//  deal, which runs the SAME PENDING → endorse → approve → OPEN lifecycle a quoted
//  win does. Calls are raised from the OPEN contract, not from the deal.

// Sales hands the won deal to Accounts (no call created; no contract yet).
function opp_send_to_accounts($oppId) {
    opp_migrate();
    $o = opp_row($oppId);
    if (!$o) return ['err' => 'That ' . Tl('opportunity') . ' no longer exists.'];
    if (($o['status'] ?? '') !== 'WON') return ['err' => 'Only a won deal is handed to Accounts.'];
    if (empty($o['partner_id'])) return ['err' => 'Add the customer to the master first, so the contract has somewhere to point.'];
    if (!empty($o['call_id'])) return ['err' => 'A work order has already been raised from this deal.'];
    if (!empty($o['contract_id'])) return ['err' => 'A contract has already been registered for this deal.'];
    if (($why = opp_own_contract_block($o)) !== '') return ['err' => $why];
    db()->prepare("UPDATE opportunities SET sent_to_accounts_at=?, updated_at=? WHERE id=?")
        ->execute([date('c'), date('c'), (int)$o['id']]);
    if (function_exists('act_log')) act_log('OPPORTUNITY', (int)$o['id'], 'SYSTEM',
        'Handed to Accounts to register the contract (won without a quotation)', ['auto' => 1, 'partner_id' => $o['partner_id'] ?: null]);
    return ['ok' => true];
}

// Accounts register the contract from the deal. Mirrors the quote→contract path
// (crm.php quote-contract): a NEW number is registered PENDING and held for the
// two-signature endorse→approve before it OPENs; an existing OPEN number for the
// same client (rate-contract draw-down) is reused. The contract links back to the deal.
function opp_register_contract($oppId, array $b = []) {
    opp_migrate();
    $o = opp_row($oppId);
    if (!$o) return ['err' => 'That ' . Tl('opportunity') . ' no longer exists.'];
    if (($o['status'] ?? '') !== 'WON') return ['err' => 'Only a won deal becomes a contract.'];
    if (empty($o['partner_id'])) return ['err' => 'Add the customer to the master first.'];
    if (!empty($o['contract_id'])) return ['err' => 'A contract has already been registered for this deal.'];
    if (($why = opp_own_contract_block($o)) !== '') return ['err' => $why];
    // D-12 — no contract for a customer who is blocked.
    if (function_exists('partner_trade_block') && ($tb = partner_trade_block((int)$o['partner_id'])) !== '') return ['err' => $tb];
    $pdo = db();
    $cid = (int)$o['partner_id'];
    $branchId = (int)($b['branch_id'] ?? 0) ?: (($o['office_id'] ?? null) ?: null);
    $contractNo = trim((string)($b['contract_number'] ?? ''));
    if (function_exists('contract_numbers_external') && contract_numbers_external()) {
        if ($contractNo === '') return ['err' => contract_number_external_msg()];
    } elseif (!empty($b['auto_contract']) || $contractNo === '') {
        $contractNo = function_exists('gen_contract_number') ? gen_contract_number($branchId) : $contractNo;
    }
    if ($contractNo === '') return ['err' => 'Enter the contract number, or tick auto-generate.'];
    // Point 1 — the same duplicate check the quotation path uses, so the
    // won-without-a-quotation route cannot register a duplicate either.
    $dupWarn = [];
    if (function_exists('contract_duplicate_check')) {
        $dup = contract_duplicate_check($cid, $contractNo, null, $b);
        if ($dup['block'] !== '') return ['err' => $dup['block']];
        $dupWarn = $dup['warn'];
    }
    $ex = ops_one("SELECT id, open_status FROM partner_contracts WHERE partner_id=? AND contract_number=?", [$cid, $contractNo]);
    if ($ex) {
        $contractId = (int)$ex['id']; $openStatus = $ex['open_status'] ?: 'OPEN';
    } else {
        $me = user_name(current_user()); $meId = (int)(current_user()['id'] ?? 0);
        $pdo->prepare("INSERT INTO partner_contracts (partner_id,contract_number,title,value,start_date,end_date,notes,branch_id,open_status,requested_by,requested_by_id,requested_at,is_active) VALUES (?,?,?,?,?,?,?,?, 'PENDING', ?,?,?, 0)")
            ->execute([$cid, $contractNo, (string)$o['name'], (float)$o['value'], (string)($b['start_date'] ?? ''), (string)($b['end_date'] ?? ''),
                       'From ' . Tl('opportunity') . ' ' . $o['ref'] . ' (won without a quotation)', $branchId, $me, $meId, date('c')]);
        $contractId = (int)$pdo->lastInsertId();
        $openStatus = function_exists('contract_after_register') ? contract_after_register($contractId) : 'PENDING';
    }
    $pdo->prepare("UPDATE opportunities SET contract_id=?, updated_at=? WHERE id=?")->execute([$contractId, date('c'), (int)$o['id']]);
    if (function_exists('act_log')) act_log('OPPORTUNITY', (int)$o['id'], 'SYSTEM',
        'Contract ' . $contractNo . ' registered from this deal (no quotation)', ['auto' => 1, 'partner_id' => $cid]);
    return ['ok' => true, 'contract_id' => $contractId, 'contract_no' => $contractNo, 'open_status' => $openStatus,
            'partner_id' => $cid, 'warn' => $dupWarn];
}

// Deals WON without a quotation, handed to Accounts, still needing a contract —
// Finance's queue for the direct-win path (mirrors quotes_awaiting_contract()).
function opps_awaiting_contract() {
    opp_migrate();
    $rows = ops_all(
        "SELECT o.*, b.legal_name partner_legal, b.display_name partner_disp
           FROM opportunities o LEFT JOIN business_partners b ON b.id=o.partner_id
          WHERE o.status='WON' AND COALESCE(o.sent_to_accounts_at,'')<>''
            AND COALESCE(o.contract_id,0)=0 AND COALESCE(o.call_id,0)=0
          ORDER BY o.sent_to_accounts_at") ?: [];
    //  A deal won through a quotation is NOT "without a quote": its contract is
    //  registered on the quotation, and listing it here asked Accounts for a second
    //  contract for the same sale (bounce list 2.2, 13 Nov 2026).
    return array_values(array_filter($rows, fn($o) => !opp_winning_quote((int)$o['id'])));
}

//  ADD THE CUSTOMER FROM THE WON DEAL (owner, 13 Nov 2026 — bounce list 3.2). A deal
//  won for a company that is not on the client master said "Add them as a customer
//  first" and offered no way to do it. This creates the same short customer record a
//  won lead creates (lead_convert): name, State, the deal's contact — to be completed
//  before the first work order, as now — with the same duplicate guard. For a deal that
//  came from a lead, the lead's own conversion remains the way (it also raises the
//  enquiry); this is for a deal with no lead behind it.
function opp_add_customer($oppId, array $b = []) {
    opp_migrate();
    $o = opp_row($oppId);
    if (!$o) return ['err' => 'That ' . Tl('opportunity') . ' no longer exists.'];
    if (($o['status'] ?? '') !== 'WON') return ['err' => 'The customer is added once the deal is won.'];
    if (!empty($o['partner_id'])) return ['err' => 'This deal already has its customer.'];
    if (!empty($o['lead_id'])) return ['err' => 'This deal came from a lead — make the lead a customer, and the deal takes it from there.'];
    $name = trim((string)($b['company_name'] ?? '')); if ($name === '') $name = trim((string)($o['partner_name'] ?? ''));
    if ($name === '') return ['err' => 'The customer needs a name.'];
    $name = mb_substr($name, 0, 200); $state = mb_substr(trim((string)($b['state'] ?? '')), 0, 60);
    //  Owner, 21 Nov 2026 (D1–D4): the customer's GSTIN and PAN (or a recorded
    //  reason), matched against the central customer list. The same PAN with a new
    //  GSTIN is a billing location of the customer on file, never a second one.
    $res = custid_resolve_new_customer($name, $b);
    if (!empty($res['err'])) return ['err' => $res['err'], 'loc_offer' => (int) ($res['offer']['id'] ?? 0)];
    if (!empty($res['attach'])) {
        $pid = (int) $res['attach'];
        $claim = db()->prepare("UPDATE opportunities SET partner_id=?, partner_name=?, updated_at=? WHERE id=? AND COALESCE(partner_id,0)=0");
        $claim->execute([$pid, (string) (ops_val("SELECT legal_name FROM business_partners WHERE id=?", [$pid]) ?: $name), date('c'), (int) $o['id']]);
        if ($claim->rowCount() !== 1) return ['err' => 'Someone else has just set the customer on this deal.'];
        if (function_exists('act_log')) act_log('OPPORTUNITY', (int) $o['id'], 'CUSTOMER', 'Customer set to the one already on file with this PAN; GSTIN ' . $res['cid']['gstin'] . ' added as its billing location.');
        return ['partner_id' => $pid];
    }
    $near = $res['near'] ?? null;
    if ($res['cid']['state'] !== '') $state = mb_substr($res['cid']['state'], 0, 60);
    //  A name that matches one already on file is evidence, not proof. A person is
    //  standing here with the list of customers right below — so stop ONCE and ask,
    //  rather than quietly create what may be a second record for the same company.
    if ($near && empty($b['confirm_new']))
        return ['err' => 'A customer with this name is already on file: ' . trim((string)($near['code'] ?? '')) . ' — ' . (string)($near['legal_name'] ?? '')
                       . '. If it is the same company, pick it from the list below. If it really is a different company, tick "It is a different company" and press again.',
                'near' => $near];
    $pdo = db(); $own = !$pdo->inTransaction(); if ($own) $pdo->beginTransaction();
    try {
        $code = gen_partner_code(($o['office_id'] ?? '') !== '' ? (int) $o['office_id'] : null, $name); // the one numbering rule
        $pdo->prepare("INSERT INTO business_partners (code,legal_name,display_name,is_client,is_vendor,status,state,created_at) VALUES (?,?,?,1,0,'ACTIVE',?,?)")
            ->execute([$code, $name, $name, $state, date('c')]);
        $pid = (int)$pdo->lastInsertId();
        custid_save($pid, $res['cid']);
        //  Two people pressing at once: only the first one's customer is kept.
        $claim = $pdo->prepare("UPDATE opportunities SET partner_id=?, partner_name=?, updated_at=? WHERE id=? AND COALESCE(partner_id,0)=0");
        $claim->execute([$pid, $name, date('c'), (int)$o['id']]);
        if ($claim->rowCount() !== 1) { if ($own) $pdo->rollBack(); return ['err' => 'Someone else has just set the customer on this deal.']; }
        if (trim((string)($o['contact_name'] ?? '')) !== '') {
            try { $pdo->prepare("INSERT INTO partner_contacts (partner_id,name,email,mobile,is_primary) VALUES (?,?,?,?,1)")
                      ->execute([$pid, $o['contact_name'], (string)($o['contact_email'] ?? ''), (string)($o['contact_phone'] ?? '')]); }
            catch (Throwable $e) { /* contact shape differs on an older install */ }
            //  Same flag as the registration form: this person already at another firm.
            if (function_exists('partner_contact_clash') && function_exists('flash')) {
                try { $cl = partner_contact_clash((string) ($o['contact_phone'] ?? ''), (string) ($o['contact_email'] ?? ''), $pid);
                      if ($cl) flash(partner_contact_clash_msg($cl), 'warning'); } catch (Throwable $e) {}
            }
        }
        if ($own) $pdo->commit();
    } catch (Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    if (function_exists('partner_audit_created'))
        partner_audit_created($pid, 'Created from won deal ' . (string)$o['ref']
            . ($near ? '. It looks similar to ' . trim((string)($near['code'] ?? '')) . ' — ' . (string)($near['legal_name'] ?? '') . ', which was already on file' : ''));
    if (function_exists('act_log')) act_log('OPPORTUNITY', (int)$o['id'], 'SYSTEM', $name . ' added to the client master from this deal (' . $code . ')', ['auto' => 1, 'partner_id' => $pid]);
    return ['ok' => true, 'partner_id' => $pid, 'code' => $code, 'name' => $name, 'near' => $near];
}

//  ACCOUNTS' OWN SCREEN FOR WON DEALS (owner, 13 Nov 2026 — bounce list 3.1). The
//  dashboard offered Accounts "Register" on a won deal and sent them to the deal page,
//  which the standard Finance login may not open ("Sales & CRM — restricted"). The
//  registration now happens here, on a screen behind the right Accounts already hold
//  (crm.contract.register) — it shows only what the dashboard already showed them about
//  the deal (reference, name, customer, value) and the one form. No new permission.
function ops_contracts_to_register($method) {
    ops_require(can('crm.contract.register') || is_master(), 'Only Accounts / back-office register contracts.');
    opp_migrate();
    $deals = array_values(array_filter(opps_awaiting_contract(), fn($o) => !function_exists('scope_office_allows') || scope_office_allows($o['office_id'] ?? null)));
    $quotes = function_exists('quotes_awaiting_contract') ? (quotes_awaiting_contract() ?: []) : [];
    view('ops/contracts_to_register', [
        'deals' => $deals, 'quotes' => $quotes,
        'calls' => function_exists('calls_awaiting_contract') ? calls_awaiting_contract() : [],
        'offices' => function_exists('offices_list') ? (offices_list() ?: []) : [],
        'ruleWords' => function_exists('contract_rule_sentence') ? contract_rule_sentence() : '',
        //  Owner, 6 Dec 2026 (G-h): contracts whose value may include GST — to correct by amendment.
        'gstRows' => function_exists('contracts_value_may_include_gst') ? contracts_value_may_include_gst() : [],
    ]);
    return true;
}

// Generate a quotation-of-record from a deal — so even an order won WITHOUT a
// quotation can carry one (traceability), retroactively. One is enough: if the deal
// already has a quotation, this refuses. The draft opens for the owner to finalise.
function opp_generate_quote($oppId) {
    opp_migrate();
    $o = opp_row($oppId);
    if (!$o) return ['err' => 'That ' . Tl('opportunity') . ' no longer exists.'];
    if (empty($o['partner_id'])) return ['err' => 'Add the customer first, so the quotation has a client.'];
    if (($tb = opp_trade_block($o)) !== '') return ['err' => $tb];
    if (($o['status'] ?? '') === 'LOST') return ['err' => 'A lost deal does not get a quotation.'];
    if (opp_quotes((int)$o['id'])) return ['err' => 'This deal already has a quotation.'];
    $pdo = db();
    $qno = function_exists('crm_next_quote_no') ? crm_next_quote_no() : ops_next_code('quotations', 'quote_no', 'Q');
    $me  = user_name(current_user());
    $val = (float)($o['value'] ?? 0);
    // Only the columns guaranteed by the base schema — the draft is finalised on the
    // quote screen (lines added, GST applied), which recomputes the totals.
    $pdo->prepare("INSERT INTO quotations (quote_no, rev, is_current, client_id, client_name, sbu, office_id, subject, subtotal, total_amount, status, created_by, created_at)
                   VALUES (?,0,1,?,?,?,?,?,?,?, 'DRAFT', ?, ?)")
        ->execute([$qno, (int)$o['partner_id'], (string)($o['partner_name'] ?? ''), (string)($o['sbu'] ?? ''),
                   ($o['office_id'] ?? null) ?: null, (string)($o['name'] ?? ''), $val, $val, $me, date('c')]);
    $qid = (int)$pdo->lastInsertId();
    if (function_exists('crm_quote_seed_terms')) crm_quote_seed_terms($qid);
    opp_link_quote((int)$o['id'], $qid);
    if (function_exists('crm_log_created')) crm_log_created($qid, 'from deal ' . (string)$o['ref'] . ' (quotation of record for a direct order)');
    if (function_exists('act_log')) act_log('OPPORTUNITY', (int)$o['id'], 'SYSTEM',
        'Quotation ' . $qno . ' generated (quote-of-record for a direct order)', ['auto' => 1, 'partner_id' => $o['partner_id'] ?: null]);
    return ['ok' => true, 'quote_id' => $qid, 'quote_no' => $qno];
}

// ---- The register's columns -------------------------------------------------
function opp_dt_columns() {
    return [
        'ref' => ['label' => 'Ref', 'sort' => 'o.ref', 'render' => fn($o) =>
            '<a href="/opportunity?id=' . (int)$o['id'] . '"><b>' . e($o['ref']) . '</b></a>'],
        'name' => ['label' => T('opportunity'), 'sort' => 'o.name', 'render' => function ($o) {
            $h = '<a href="/opportunity?id=' . (int)$o['id'] . '">' . e($o['name']) . '</a>';
            $h .= '<br><span class="muted" style="font-size:12px">'
                . e($o['client_name'] ?: $o['partner_name']) . '</span>';
            return $h;
        }],
        'stage' => ['label' => 'Stage', 'sort' => 's.seq', 'render' => fn($o) => e($o['stage_name'] ?: '—')],
        'value' => ['label' => 'Estimate', 'sort' => 'o.value', 'num' => true,
            'render' => fn($o) => (float)$o['value'] ? e(fmoney($o['value'])) : '—'],
        'weighted' => ['label' => 'Weighted', 'num' => true, 'render' => fn($o) =>
            '<span title="Estimate × the stage probability">' . e(fmoney(opp_weighted($o))) . '</span>'],
        'prob' => ['label' => '%', 'sort' => 'o.probability', 'num' => true, 'optional' => true,
            'render' => fn($o) => (int)($o['probability'] ?: $o['stage_prob']) . '%'],
        'close' => ['label' => 'Expected close', 'sort' => 'o.expected_close',
            'render' => fn($o) => $o['expected_close'] ? e(fdate($o['expected_close'])) : '<span class="muted">—</span>'],
        'owner' => ['label' => 'Owner', 'sort' => 'o.owner_name', 'render' => fn($o) => e($o['owner_name'] ?: '—')],
        'branch' => ['label' => 'Branch', 'sort' => 'f.name', 'optional' => true,
            'render' => fn($o) => e($o['office_name'] ?: '—')],
        'competitor' => ['label' => 'Against', 'sort' => 'o.competitor', 'optional' => true,
            'render' => fn($o) => e($o['competitor'] ?: '—')],
        'instage' => ['label' => 'In stage', 'sort' => 'o.stage_since', 'num' => true,
            'render' => fn($o) => opp_days_in_stage($o) . ' d'
                . (opp_stalled($o) ? '<br><span class="pill p-bad">late</span>' : '')],
        'status' => ['label' => 'Status', 'sort' => 'o.status', 'render' => fn($o) =>
            '<span class="pill ' . ($o['status'] === 'WON' ? 'p-ok' : ($o['status'] === 'LOST' ? 'p-bad' : 'p-warn'))
            . '">' . e(OPP_STATUS[$o['status']] ?? $o['status']) . '</span>'],
    ];
}

// ---- The form's own checks (Sales redesign Stage 3, owner 21 Nov 2026) -------
//  The deal form gets the checks the lead form already has (backend item 6): one
//  rule for both, so a value or a date refused on a lead is refused on a deal.
function opp_form_err(array $b, $oldPhone = null) {
    if (!function_exists('lead_fields_err')) return '';
    $e = lead_fields_err(array_intersect_key($b, array_flip(['value', 'expected_close', 'next_action_on'])));
    //  D4 (owner, 21 Nov 2026): the deal's "Mobile", when given (or changed), is a mobile.
    if ($e === '' && function_exists('sales_mobile_problem') && array_key_exists('contact_phone', $b)
        && ($oldPhone === null || trim((string) $b['contact_phone']) !== trim((string) $oldPhone))) $e = sales_mobile_problem($b['contact_phone']);
    return $e;
}
//  DEF-15 — a deal's business unit, from the same list the lead form offers
//  (the company's units, narrowed to the units this person's data scope covers).
function opp_sbu_options() { return function_exists('lead_sbu_options') ? lead_sbu_options() : (function_exists('lk_options_or') ? lk_options_or('sbu', OPS_SBUS) : OPS_SBUS); }
function opp_sbu_err($sbu) { return function_exists('lead_sbu_err') ? lead_sbu_err($sbu) : ''; }

// ---- Screens ----------------------------------------------------------------
// M14 — ONE door for the whole module; see lead_scope_gate() for the reasoning.
// Every opportunity route names its object as `id`; opportunity-from-lead names
// a lead_id instead and creates a new deal, so there is nothing here to guard.
function opp_scope_gate($route) {
    $id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
    if ($id <= 0) return;
    $row = opp_try(fn() => ops_one("SELECT office_id, sbu, owner_user_id FROM opportunities WHERE id=?", [$id]), false);
    if (!$row) return;                          // no such deal — the route's own 404 answers
    $office = $row['office_id'];
    ops_require(scope_office_allows($office), 'This ' . Tl('opportunity') . ' is outside your office / branch scope.');
    //  An SBU Head (every branch, some units) opens the deals of their units (owner, 21 Nov 2026).
    ops_require(!function_exists('scope_sales_allows') || scope_sales_allows($office, (string) ($row['sbu'] ?? '')),
                'This ' . Tl('opportunity') . ' belongs to another business unit.');
    //  Q10 — a person set to "own" or "team" records opens only those (owner, 21 Nov 2026).
    ops_require(!function_exists('sales_owner_allows') || sales_owner_allows((int) ($row['owner_user_id'] ?? 0)),
                'This ' . Tl('opportunity') . ' belongs to someone outside the records you see (your "whose records" setting).');
}

function ops_opportunities($route, $method) {
    opp_scope_gate($route);   // M14 — object-level branch scope, before anything reads an id
    //  Accounts register a won deal's contract from their own list ("Contracts to register") without
    //  opening deals at all (bounce list 3.1). D1 (owner, 21 Nov 2026) took "View deals" away from
    //  Finance, so that one action must not sit behind the register's view check: it carries its own
    //  (crm.contract.register, below) and the branch scope above. Contract registration is unchanged by D1.
    $accountsRegister = $route === 'opportunity-contract' && $method === 'POST' && (can('crm.contract.register') || is_master());
    ops_require($accountsRegister || opp_can_view(), 'You cannot open the ' . Tl('opportunity') . ' register.');
    opp_migrate();
    $canEdit = opp_can_edit() && leads_works_leads();   // BM / SBU Head read only (owner, 21 Nov 2026)

    if ($route === 'opportunities') {
        $view = $_GET['v'] ?? 'board';
        $cols = opp_dt_columns();
        $dt   = dt_state('opportunities', $cols, ['default_sort' => 'value', 'default_dir' => 'desc', 'per' => 50]);
        $fy   = fy_filter();
        $filter = ['status' => (string)($_GET['status'] ?? ''), 'q' => $dt['q'],
                   'fy_from' => $fy['all'] ? '' : $fy['from'], 'fy_to_excl' => $fy['all'] ? '' : $fy['to_excl']];
        //  A KPI card was pressed (R-03): the list of exactly the deals it counted.
        $tile = (string)($_GET['tile'] ?? ''); $tileWords = '';
        if ($tile !== '' && ($tf = opp_tile_filter($tile))) { $view = 'list'; $filter = $tf[0] + ['q' => $dt['q']]; $tileWords = $tf[1]; }
        else $tile = '';

        if (wants_csv()) {
            ops_require(opp_can_export(), 'Downloading the ' . Tl('opportunity') . ' list needs the "Download deals to Excel / CSV" permission.');
            $csv = [['Ref',T('opportunity'),'Customer','Stage','Status','Estimate','Weighted','%','Expected close',
                     'Owner','Branch','Against','Days in stage','Lost reason']];
            foreach (opp_all($filter) as $o)
                $csv[] = [$o['ref'], $o['name'], $o['client_name'] ?: $o['partner_name'], $o['stage_name'],
                          OPP_STATUS[$o['status']] ?? $o['status'], (float)$o['value'], opp_weighted($o),
                          (int)($o['probability'] ?: $o['stage_prob']), $o['expected_close'], $o['owner_name'],
                          $o['office_name'], $o['competitor'], opp_days_in_stage($o), $o['lost_reason']];
            csv_download('opportunities-' . date('Y-m-d') . '.csv', $csv);
        }
        $rows = $total = null;
        if ($view === 'list') {
            $total = opp_count($filter);
            $rows  = opp_all($filter, dt_sql_tail($dt, $cols, "(o.status='OPEN') DESC, s.seq, o.value DESC, o.id DESC"));
        }
        view('ops/opportunities', [
            'view' => $view, 'rows' => $rows ?: [], 'total' => (int)$total, 'fy' => $fy['fy'],
            'dt' => $dt, 'cols' => $cols, 'counts' => opp_counts(),
            'board' => $view === 'list' ? ['pipeline' => null, 'stages' => [], 'columns' => []] : opp_board((int)($_GET['pipeline'] ?? 0)),
            'pipelines' => pipelines_all('OPPORTUNITY'), 'canEdit' => $canEdit,
            'win' => opp_win_rate(365), 'losses' => opp_loss_reasons(365), 'tile' => $tile, 'tileWords' => $tileWords,
        ]);
        return true;
    }

    // Deleting an opportunity — administrators only, and never once it is WON or
    // has quotations linked to it (those are the record of real business).
    if ($route === 'opportunity-delete' && $method === 'POST') {
        ops_require(opp_can_delete(), 'Deleting ' . Tlp('opportunity') . ' needs the "Delete deals" permission.');
        $id = (int)($_POST['id'] ?? 0);
        $o  = $id ? opp_row($id) : null;
        if (!$o) { flash('That ' . Tl('opportunity') . ' no longer exists.', 'error'); redirect('/opportunities'); }
        //  Owner, 6 Dec 2026: deleted only when no commercial activity hangs on it — not won, no
        //  quotation (attached, or raised off its lead), no costing, no order, no contract.
        $used = opp_commercial_links($o);
        if ($o['status'] === 'WON' || $used) {
            flash('This ' . Tl('opportunity') . ' ' . ($o['status'] === 'WON' ? 'is won' : 'has ' . implode(', ', $used))
                . ', so it is part of the record and cannot be deleted. Mark it lost instead if it should not be chased.', 'error');
            redirect('/opportunity?id=' . $id);
        }
        if (function_exists('act_log')) act_log('OPPORTUNITY', $id, 'DELETED', T('opportunity') . ' ' . $o['ref'] . ' deleted — ' . $o['name'] . ' (by ' . user_name(current_user()) . ')', ['office_id' => (int)($o['office_id'] ?? 0) ?: '', 'sbu' => (string)($o['sbu'] ?? ''), 'match_name' => trim((string)($o['partner_name'] ?? '')) !== '' ? (string)$o['partner_name'] : (string)((int)($o['lead_id'] ?? 0) ? (ops_val("SELECT company_name FROM leads WHERE id=?", [(int)$o['lead_id']]) ?: '') : '')]);
        try { db()->prepare("DELETE FROM opportunity_stage_history WHERE opportunity_id=?")->execute([$id]); } catch (Throwable $e) {}
        db()->prepare("DELETE FROM opportunities WHERE id=?")->execute([$id]);
        flash(T('opportunity') . ' ' . $o['ref'] . ' deleted.');
        redirect('/opportunities');
    }

    if ($route === 'opportunity') {
        $o = opp_row($_GET['id'] ?? 0);
        if (!$o) { http_response_code(404); view('notfound'); return true; }
        view('ops/opportunity_detail', [
            'o' => $o, 'quotes' => opp_quotes((int)$o['id']), 'history' => opp_history((int)$o['id']),
            'stages' => pipeline_stages((int)$o['pipeline_id']),
            'timeline' => function_exists('act_for_entity') ? act_for_entity('OPPORTUNITY', (int)$o['id'], 40) : [],
            //  D2: someone who may edit deals but not THIS one reads it, with the reason.
            'lostReasons' => opp_lost_reasons(), 'sbus' => opp_sbu_options(),
            'canEdit' => $canEdit && (!function_exists('sales_record_can_work') || sales_record_can_work((int) ($o['owner_user_id'] ?? 0))),
            'workNote' => $canEdit && function_exists('sales_record_can_work') && !sales_record_can_work((int) ($o['owner_user_id'] ?? 0))
                          ? sales_record_lock_words((int) $o['owner_user_id']) : '',
            'costing' => function_exists('pc_for_opportunity') ? pc_for_opportunity((int)$o['id']) : null,
            'costingUnlinked' => function_exists('pc_unlinked') ? pc_unlinked(100, 'opportunity', (int)($o['client_id'] ?? 0)) : [],
            'costingCan' => function_exists('pc_can') && pc_can(),
            // Who a deal can be allocated to, and which pipeline it can be put on.
            //  Owner, 26 Nov 2026 (LP-20): only people who could open this deal in its branch
            //  and unit, plus whoever holds it now.
            'users' => (function () use ($o) {
                $all = ops_all("SELECT id, first_name, last_name, username FROM users
                                WHERE is_active=1 ORDER BY first_name, last_name");
                return function_exists('sales_people_covering')
                    ? sales_people_covering($all, (int)($o['office_id'] ?? 0), (string)($o['sbu'] ?? ''), (int)($o['owner_user_id'] ?? 0)) : $all;
            })(),
            // OPPORTUNITY pipelines only. pipe_all() returns lead pipelines too, and
            // putting a deal on a lead pipeline would give it stages that no funnel,
            // board or forecast expects to find there.
            'pipelines' => function_exists('pipe_all')
                ? array_values(array_filter(pipe_all(), fn($pl) => ($pl['entity_kind'] ?? '') === 'OPPORTUNITY'))
                : [],
            'orderBlock' => opp_order_block($o), 'orderQuote' => opp_order_quote((int)$o['id']),
            'tradeBlock' => opp_trade_block($o),
            'canOrder' => function_exists('licence_enabled') && licence_enabled('operations')
                          && (can('mod.calls.edit') || is_master_of('calls')),
            'days' => opp_days_in_stage($o), 'stalled' => opp_stalled($o),
            // A deal held at a gate must say so on its own screen. Finding out
            // only by pressing Move again and being refused is how a control
            // gets described as "the system is broken".
            'gate' => function_exists('gate_open_request') ? gate_open_request('OPPORTUNITY', (int)$o['id']) : null,
            'gateCanAct' => function_exists('gate_can_act') && gate_can_act(
                                function_exists('gate_open_request') ? gate_open_request('OPPORTUNITY', (int)$o['id']) : null),
            'gateWaiting' => function_exists('gate_open_request') && ($gq = gate_open_request('OPPORTUNITY', (int)$o['id']))
                                ? gate_waiting_on($gq) : '',
            'offices' => array_values(array_filter(ops_all("SELECT id, name FROM offices WHERE is_active=1 ORDER BY name") ?: [], fn($of) => !function_exists('scope_office_allows') || scope_office_allows((int)$of['id']) || (int)$of['id'] === (int)($o['office_id'] ?? 0))),
            // The customer, which used to be settable only at creation. A deal
            // opened from a lead has none until the lead is converted, and
            // without this there was no screen anywhere that could supply one.
            'clients' => opp_try(fn() => ops_all(
                "SELECT id, display_name, legal_name FROM business_partners
                 WHERE is_client=1 AND " . partner_office_sql() . " AND status='ACTIVE' ORDER BY display_name, legal_name"), []),
            // Effort — this deal's logged time plus the lead it came from.
            'effort' => function_exists('act_effort')
                ? act_effort([['OPPORTUNITY', (int)$o['id']], ['LEAD', (int)($o['lead_id'] ?? 0)]])
                : ['mins' => 0, 'touches' => 0],
            // "Attach an existing quotation": the client's quotes that are NOT already
            // on this deal — neither explicitly linked nor already shown via the shared
            // lead (opp_quotes now includes those), so we never offer to attach a quote
            // the deal already lists.
            'openQuotes' => $o['partner_id'] ? opp_try(fn() => ops_all(
                "SELECT id, quote_no, rev, status, total_amount FROM quotations
                 WHERE client_id=? AND id NOT IN (SELECT quotation_id FROM opportunity_quotes WHERE opportunity_id=?)
                   AND (CAST(? AS INTEGER) = 0 OR COALESCE(lead_id,0) <> CAST(? AS INTEGER))
                 ORDER BY id DESC LIMIT 40",
                [(int)$o['partner_id'], (int)$o['id'], (int)($o['lead_id'] ?? 0), (int)($o['lead_id'] ?? 0)])) : [],
            // Direct-win → contract path: who may register, and the contract already
            // registered from this deal (if any) so its state can be shown.
            'canRegisterContract' => can('crm.contract.register') || is_master(),
            'winQuote' => opp_winning_quote((int)$o['id']),
            'quoteNow' => opp_quote_now((int)$o['id']),
            'canAddCustomer' => opp_can_add_customer(),
            'contractRow' => !empty($o['contract_id'])
                ? ops_one("SELECT * FROM partner_contracts WHERE id=?", [(int)$o['contract_id']])
                : null,
        ]);
        return true;
    }

    //  THIS DOOR COMES BEFORE "can you change a deal?" — on purpose. Registering the
    //  contract is Accounts' act, guarded by its own right (crm.contract.register), and
    //  Accounts do not edit deals. It used to sit below that check, so the standard
    //  Finance login was turned away with "You cannot change an opportunity" — found by
    //  walking it as Finance on the practice copy, 13 Nov 2026.
    // Accounts register the contract straight from the won deal (no quotation).
    if ($route === 'opportunity-contract' && $method === 'POST') {
        $id = (int)($_POST['id'] ?? 0);
        ops_require(can('crm.contract.register') || is_master(), 'Only Accounts / back-office can register the contract.');
        //  Pressed on Accounts' own list → back to that list (that one address only).
        //  Accounts may not be able to open the deal page at all.
        $oppBack = (($_POST['from'] ?? '') === 'list') ? '/contracts-to-register' : '/opportunity?id=' . $id;
        $r = opp_register_contract($id, $_POST);
        if (!empty($r['err'])) { flash($r['err'], 'error'); redirect($oppBack); }
        foreach (($r['warn'] ?? []) as $w) flash($w, 'warning');
        if (($r['open_status'] ?? '') === 'PENDING') {
            flash('Contract ' . $r['contract_no'] . ' ' . contract_registered_words((int)$r['contract_id']) . ' The ' . Tlp('call') . ' are raised from it once it is open.', 'warning');
        } else {
            flash('Contract ' . $r['contract_no'] . ' ' . (function_exists('contract_registered_words') ? contract_registered_words((int)$r['contract_id']) : 'registered.') . ' Raise the ' . Tlp('call') . ' from it whenever the work comes in.');
        }
        redirect($oppBack);
    }


    ops_require($canEdit, 'You cannot change ' . Tla('opportunity') . '.');

    //  D2 (owner, 21 Nov 2026): working ONE deal — its stage, its details, quoting,
    //  ordering, handing to Accounts, adding its customer — is for the person handling
    //  it, the people above them and an administrator; everyone else reads it.
    //  "Work this as a deal" follows the LEAD it comes from. Reopening a closed deal
    //  (a manager's act), deleting it and Accounts' contract registration keep their rules.
    if ($method === 'POST' && function_exists('sales_record_can_work')) {
        $wOwner = null; $wBack = '';
        if (in_array($route, ['opportunity-edit', 'opportunity-move', 'opportunity-new-quote', 'opportunity-quote', 'opportunity-raise-order',
                              'opportunity-send-to-accounts', 'opportunity-generate-quote', 'opportunity-add-customer'], true)) {
            $wid = (int) ($_POST['id'] ?? 0);
            $wOwner = opp_try(fn() => ops_val("SELECT owner_user_id FROM opportunities WHERE id=?", [$wid]), null); $wBack = '/opportunity?id=' . $wid;
        } elseif ($route === 'opportunity-from-lead') {
            $wid = (int) ($_POST['lead_id'] ?? 0);
            $wOwner = function_exists('leads_try') ? leads_try(fn() => ops_val("SELECT owner_user_id FROM leads WHERE id=?", [$wid]), null) : null; $wBack = '/lead?id=' . $wid;
        }
        if ($wBack !== '' && $wOwner !== null && $wOwner !== false && !sales_record_can_work((int) $wOwner)) {
            flash(sales_record_lock_words((int) $wOwner), 'error');
            redirect($wBack);
        }
    }

    if ($route === 'opportunity-new') {
        // On a first visit we prefill from the query string (e.g. opened from a
        // lead). On a POST that fails validation we prefill from what they just
        // typed and show the error ON the form — never redirect the entry away and
        // lose everything they filled in.
        $prefill = $_GET;
        $formErr = ''; $picks = [];
        if ($method === 'POST') {
            //  DEF-15 (owner, 21 Nov 2026): a deal's win % follows its stage — a typed one is
            //  not taken (no form shows it). Items 6/7: the lead form's value and date checks,
            //  and the business unit from the person's own units.
            $post = $_POST; unset($post['probability']);
            //  Owner, 28 Nov 2026: a typed "who it is for" that is a customer of ours attaches the
            //  deal to that customer (one exact match); two or more are asked about here, once.
            $lk = function_exists('sales_link_typed') ? sales_link_typed($post, 'partner_id', 'partner_name') : [];
            $r = !empty($lk['many']) ? ['err' => 'More than one customer on file is called “' . trim((string) ($_POST['partner_name'] ?? '')) . '” — pick which one below, or say it is a new company.']
               : (($fe = opp_form_err($post)) !== '' ? ['err' => $fe]
               : (($se = opp_sbu_err($post['sbu'] ?? '')) !== '' ? ['err' => $se] : opp_create($post)));
            if (empty($r['err'])) {
                if (function_exists('sales_link_note')) sales_link_note('OPPORTUNITY', (int) $r['id'], $lk);
                flash(T('opportunity') . ' ' . $r['ref'] . ' opened.' . (!empty($lk['note']) ? ' ' . $lk['note'] : ''));
                redirect('/opportunity?id=' . $r['id']);
            }
            $prefill = $post; unset($prefill['use_partner'], $prefill['new_company']);
            $formErr = $r['err'];
            $picks = $lk['many'] ?? [];
        }
        view('ops/opportunity_form', [
            'pipelines' => pipelines_all('OPPORTUNITY'), 'prefill' => $prefill, 'form_err' => $formErr, 'picks' => $picks,
            'sbus' => opp_sbu_options(),
            'stagesByPipe' => array_map(fn($pl) => pipeline_stages((int)$pl['id']), array_column(pipelines_all('OPPORTUNITY') ?: [], null, 'id')),
            'offices' => array_values(array_filter(ops_all("SELECT id, name FROM offices WHERE is_active=1 ORDER BY name") ?: [], fn($of) => !function_exists('scope_office_allows') || scope_office_allows((int)$of['id']))),
            'clients' => ops_all("SELECT id, display_name, legal_name FROM business_partners WHERE is_client=1 AND " . partner_office_sql() . " AND status='ACTIVE' ORDER BY COALESCE(display_name, legal_name) LIMIT 800"),
            'sources' => function_exists('lk_options_or') && defined('LEAD_SOURCES') ? lk_options_or('lead_source', LEAD_SOURCES) : [],
        ]);
        return true;
    }

    if ($route === 'opportunity-edit' && $method === 'POST') {
        $id = (int)($_POST['id'] ?? 0);
        if (($e = opp_update($id, $_POST)) !== '') flash($e, 'error'); else flash('Saved.');
        redirect('/opportunity?id=' . $id);
    }

    if ($route === 'opportunity-reopen' && $method === 'POST') {
        $id = (int)($_POST['id'] ?? 0);
        $r = opp_reopen($id, (string)($_POST['reason'] ?? ''));
        flash(!empty($r['err']) ? $r['err'] : 'Reopened — back at "' . $r['stage'] . '".', !empty($r['err']) ? 'error' : 'success');
        redirect('/opportunity?id=' . $id);
    }

    if ($route === 'opportunity-move' && $method === 'POST') {
        $id = (int)($_POST['id'] ?? 0);
        $r = opp_move($id, (int)($_POST['stage_id'] ?? 0), $_POST);
        if (!empty($r['err'])) flash($r['err'], 'error');
        elseif (!empty($r['pending']))
            // The deal has NOT moved, and the message says so rather than
            // congratulating somebody on a win that has not been agreed.
            flash('Not moved yet — “' . $r['gate']['name'] . '” applies to a deal this size, so the move to '
                  . $r['stage']['name'] . ' is waiting on approval.', 'warning');
        else flash($r['status'] === 'WON'
                 ? (function () use ($id, $r) { $o = opp_row($id) ?: [];
                       $who = trim((string)($o['client_name'] ?? '') ?: (string)($o['partner_name'] ?? ''));
                       return 'Won — ' . ($who !== '' ? $who : 'the customer') . ' said yes. ' . opp_won_next($o) . (!empty($r['lead_note']) ? ' ' . $r['lead_note'] : ''); })()
                 : ($r['status'] === 'LOST' ? 'Recorded as lost, with the reason.' : 'Moved.'));
        //  Stage 3: a win lands on Actions (what to do next), a loss on Overview (why it was lost).
        redirect('/opportunity?id=' . $id . ($r['status'] === 'WON' ? '#opp=actions' : ($r['status'] === 'LOST' ? '#opp=overview' : '')));
    }

    if ($route === 'opportunity-new-quote' && $method === 'POST') {
        $id = (int)($_POST['id'] ?? 0);
        $r = opp_create_quote($id);
        if (!empty($r['err'])) { flash($r['err'], 'error'); redirect('/opportunity?id=' . $id); }
        flash('Quotation ' . $r['no'] . ' drafted from this deal — add the line items and submit it for approval.');
        redirect('/quote?id=' . $r['id']);
    }

    if ($route === 'opportunity-quote' && $method === 'POST') {
        $id = (int)($_POST['id'] ?? 0);
        $e = ($_POST['act'] ?? '') === 'unlink'
             ? opp_unlink_quote($id, (int)($_POST['quotation_id'] ?? 0))
             : opp_link_quote($id, (int)($_POST['quotation_id'] ?? 0));
        if ($e !== '') flash($e, 'error');
        redirect('/opportunity?id=' . $id);
    }

    if ($route === 'opportunity-raise-order' && $method === 'POST') {
        $id = (int)($_POST['id'] ?? 0);
        //  The same rule the deal page uses to show the button (canOrder): a work
        //  order is Operations' work, so it needs the Work orders edit right.
        ops_require(function_exists('licence_enabled') && licence_enabled('operations') && (can('mod.calls.edit') || is_master_of('calls')),
            'Raising the work order is for Operations (the Work orders right). Send the won deal to Accounts instead.');
        $r = opp_raise_order($id, $_POST);
        if (!empty($r['err'])) { flash($r['err'], 'error'); redirect('/opportunity?id=' . $id); }
        //  Owner, 6 Dec 2026 — the normal New inspection call form, filled in from the deal.
        flash('Complete the ' . Tl('call') . ' and save it'
            . ($r['quote'] ? ' — it carries quotation ' . $r['quote']['quote_no'] : ' — no quotation is attached, so type the unit rate')
            . '. The deal is linked to it when you save.');
        redirect($r['url']);
    }

    // Sales hand a direct win (no quotation) to Accounts to register the contract.
    if ($route === 'opportunity-send-to-accounts' && $method === 'POST') {
        $id = (int)($_POST['id'] ?? 0);
        $r = opp_send_to_accounts($id);
        if (!empty($r['err'])) { flash($r['err'], 'error'); redirect('/opportunity?id=' . $id); }
        flash('Sent to Accounts — they will register the contract for this deal, and the order opens to operations once it is approved. Nothing more for Sales to do here.');
        redirect('/opportunity?id=' . $id);
    }

    // Generate a quotation-of-record from the deal (even for a direct order).
    if ($route === 'opportunity-generate-quote' && $method === 'POST') {
        $id = (int)($_POST['id'] ?? 0);
        $r = opp_generate_quote($id);
        if (!empty($r['err'])) { flash($r['err'], 'error'); redirect('/opportunity?id=' . $id); }
        flash('Quotation ' . $r['quote_no'] . ' generated as a draft — finish the lines and rate here, then it is on record for this deal.');
        redirect('/quote-edit?id=' . $r['quote_id']);
    }

    //  Add the customer to the master from a won deal that has no lead behind it.
    //  The same people who may make a lead a customer — nobody new.
    if ($route === 'opportunity-add-customer' && $method === 'POST') {
        $id = (int)($_POST['id'] ?? 0);
        ops_require(opp_can_add_customer(), 'Adding a customer from a won deal is not switched on for you (Who can do what → "Add a customer from a won deal that had no lead").');
        $r = opp_add_customer($id, $_POST);
        if (!empty($r['err'])) { flash($r['err'], 'error'); redirect('/opportunity?id=' . $id . (!empty($r['near']) ? '&samename=1' : '') . (!empty($r['loc_offer']) ? '&loc=' . (int) $r['loc_offer'] : '') . '#opp=actions'); }
        if (empty($r['code'])) {   // the same PAN: it is the customer already on file, billed at a new location
            flash('This is the ' . Tl('client') . ' already on file with this PAN — the deal now points at it, and the GSTIN is added as its billing location.');
            redirect('/opportunity?id=' . $id . '#opp=actions');
        }
        flash($r['name'] . ' is now a customer (' . $r['code'] . '), with its GSTIN and PAN. Next: send the deal to Accounts to register the contract. The address and e-mail are completed on the customer record before the first ' . Tl('call') . '.'
            . (!empty($r['near']) ? ' You confirmed it is a different company from ' . trim((string)($r['near']['legal_name'] ?? '')) . ', already on file — that is recorded on the new customer.' : ''));
        redirect('/opportunity?id=' . $id . '#opp=actions');
    }

    if ($route === 'opportunity-from-lead' && $method === 'POST') {
        $r = opp_from_lead((int)($_POST['lead_id'] ?? 0), $_POST);
        if (!empty($r['err'])) { flash($r['err'], 'error'); redirect_back('/leads'); }
        flash(!empty($r['existing'])
              ? 'That lead already has ' . Tla('opportunity') . ' — here it is.'
              : T('opportunity') . ' opened from the lead. The lead stays as the record of where it came from.');
        redirect('/opportunity?id=' . $r['id']);
    }

    return false;
}
