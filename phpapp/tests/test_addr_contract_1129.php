<?php
// Owner, 29 Nov 2026 — six points, one release (2026.11.11):
//   A1  "usable address": any address with a street, town, village or city counts;
//   A2  a contract made from a quotation carries its business unit and line items,
//       and the screen says so where the quotation has none;
//   A3  the short forms (Edit contract, addresses) line up;
//   A4  ONE address form: Street 1, Street 2, Town, Village, City (+ Add your city),
//       City (metro), District, State, PIN — add AND edit, billing addresses too;
//   A5  an inspection call names its Bill to; the invoice from its deputation uses it;
//   A6  the call's business unit comes from the quotation's line items when its own
//       box is empty.
// Made-up data only.
t_section('Owner 29 Nov — address check, contract from quote, one address form, Bill to, unit from lines');

require_once __DIR__ . '/_bbv_fixture.php';
$f = bbv_fixture();
$made = ['bp' => [], 'q' => [], 'ct' => [], 'call' => []];
$pdo = db();
$root = dirname(__DIR__);
$G = function ($state, $pan, $ent = '1') { $first = $state . $pan . $ent . 'Z'; return $first . commercial_gstin_check_char($first); };
$PAN = 'AAACS' . str_pad((string) (abs(crc32($f['tag'] . 's')) % 10000), 4, '0', STR_PAD_LEFT) . 'E';
$guj = $G('24', $PAN); $mah = $G('27', $PAN); $tn = $G('33', $PAN);
$render = function ($file, array $vars) {
    extract($vars);
    ob_start();
    try { include $file; } catch (Throwable $e) { echo 'RENDER-ERROR ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine(); }
    return (string) ob_get_clean();
};
try {
    bbv_as($f['master']); custid_migrate(); addr_migrate();
    $pdo->prepare("INSERT INTO business_partners (code,legal_name,display_name,is_client,is_vendor,status,gstin,pan,created_at) VALUES (?,?,?,1,0,'ACTIVE',?,?,?)")
        ->execute(['SV-' . $f['tag'], 'Sunrise Valves Pvt Ltd ' . $f['tag'], 'Sunrise Valves ' . $f['tag'], $guj, $PAN, date('c')]);
    $sv = (int) $pdo->lastInsertId(); $made['bp'][] = $sv;
    $pdo->prepare("INSERT INTO partner_contacts (partner_id,name,mobile,email) VALUES (?,?,?,?)")->execute([$sv, 'R. Shah', '9825012345', 'r.shah@example.test']);

    // ---- A1 — the owner's case: first address is a GSTIN-only billing location -------
    $r = custid_add_location($sv, ['gstin' => $tn, 'label' => 'Chennai works']);
    t_ok(!empty($r['id']), 'A1 · a billing location saved with only its GSTIN (allowed)');
    $miss = partner_missing($sv);
    t_eq(count($miss), 1, 'A1 · with only that, the client still lacks a usable address');
    t_ok(strpos($miss[0], 'usable address') !== false && strpos($miss[0], 'Chennai works') !== false && strpos($miss[0], 'no street, town, village or city') !== false,
         'A1 · the warning names the incomplete address and what it lacks: ' . $miss[0]);
    $pdo->prepare("INSERT INTO partner_addresses (partner_id,address_type,label,line1,city,state,pincode) VALUES (?,'REGISTERED','Head office','Plot 12, GIDC','Vadodara','Gujarat','390010')")->execute([$sv]);
    t_eq(partner_missing($sv), [], 'A1 · a full head office added AFTER it → complete (before: still warned, it only read the first)');
    $pdo->prepare("DELETE FROM partner_addresses WHERE partner_id=? AND COALESCE(is_billing,0)=0")->execute([$sv]);
    $pdo->prepare("INSERT INTO partner_addresses (partner_id,address_type,label,town_village,district,state,pincode) VALUES (?,'PLANT','Works','Karjan','Vadodara','Gujarat','391240')")->execute([$sv]);
    t_eq(partner_missing($sv), [], 'A1 · an address with only Town + District counts (before: warned)');
    $pdo->prepare("UPDATE partner_addresses SET town_village='' WHERE partner_id=? AND label='Works'")->execute([$sv]);
    t_eq(count(partner_missing($sv)), 1, 'A1 · State + PIN alone is still not enough — nothing got looser');
    $pdo->prepare("UPDATE partner_addresses SET village='Sanpa' WHERE partner_id=? AND label='Works'")->execute([$sv]);
    t_eq(partner_missing($sv), [], 'A1 · a Village alone counts');
    t_ok(partner_address_usable(['line2' => 'Near depot']) && !partner_address_usable(['state' => 'Gujarat', 'pincode' => '390010']), 'A1 · the rule in one place: partner_address_usable()');

    // ---- A4 — the address boxes, posting and writing out -----------------------------
    $p1 = addr_from_post(['city_pick' => 'Vadodara', 'city' => '', 'line1' => '  Plot 7 ,  GIDC ']);
    t_eq([$p1['city'], $p1['line1']], ['Vadodara', 'Plot 7 , GIDC'], 'A4 · a city picked from the list is saved; spaces tidied');
    $p2 = addr_from_post(['city_pick' => ADDR_ADD_CITY, 'city' => 'Zzpur ' . $f['tag']]);
    t_eq($p2['city'], 'Zzpur ' . $f['tag'], 'A4 · "+ Add your city" saves the typed city');
    t_eq(array_keys($p1), ['line1', 'line2', 'town_village', 'village', 'city', 'metro_city', 'district', 'state', 'pincode'], 'A4 · the boxes, in the order they are typed');
    t_eq(addr_text(['line1' => 'Plot 7', 'line2' => 'Near depot', 'village' => 'Sanpa', 'town_village' => 'Karjan', 'city' => 'Vadodara', 'district' => 'Vadodara', 'state' => 'Gujarat', 'pincode' => '391240']),
         'Plot 7, Near depot, Sanpa, Karjan, Vadodara, Gujarat 391240', 'A4 · written out once — the district equal to the city is not repeated');
    $h = addr_fields_html(['city' => 'Vadodara', 'metro_city' => 'Ahmedabad'], 'tt');
    foreach (['Street 1', 'Street 2', 'Town', 'Village', 'City', 'City (metro)', 'District', 'State', 'PIN code'] as $lab)
        t_ok(strpos($h, '>' . $lab) !== false, 'A4 · box "' . $lab . '" is on the form');
    t_ok(strpos($h, 'data-city-pick="tt-city"') !== false && strpos($h, '+ Add your city') !== false && strpos($h, 'value="Vadodara" selected') !== false,
         'A4 · City is a dropdown, the saved city chosen, "+ Add your city" last');
    t_ok(strpos(addr_fields_html([], 'tb', ['state_from_gstin' => true]), 'name="state"') === false, 'A4 · a billing address has no State box (its GSTIN gives it)');
    $pdo->prepare("INSERT INTO partner_addresses (partner_id,address_type,label,line1,city) VALUES (?,'SITE','Yard',?,?)")->execute([$sv, 'Gate 2', 'Zzpur ' . $f['tag']]);
    t_ok(in_array('Zzpur ' . $f['tag'], addr_city_options(), true), 'A4 · a city added once is offered in the list from then on');
    t_ok(in_array('Vadodara', addr_city_options(), true) && in_array('Mumbai', addr_metro_options(), true), 'A4 · the starting City and Metro city lists (editable in Masters)');
    $lt = array_column(lk_module_lists(), 0);
    t_ok(in_array('address_city', $lt, true) && in_array('metro_city', $lt, true), 'A4 · both lists are master lists an admin can edit');

    // edit an ordinary address
    $yard = (int) ops_val("SELECT id FROM partner_addresses WHERE partner_id=? AND label='Yard'", [$sv]);
    t_eq(addr_update($sv, $yard, ['address_type' => 'SITE', 'label' => 'Yard', 'line1' => 'Gate 3', 'line2' => 'Behind weighbridge', 'village' => 'Sanpa',
         'city_pick' => 'Vadodara', 'metro_city' => 'Ahmedabad', 'district' => 'Vadodara', 'state' => 'Gujarat', 'pincode' => '391240']), '', 'A4 · Edit saves an ordinary address');
    $y = ops_one("SELECT * FROM partner_addresses WHERE id=?", [$yard]);
    t_eq([$y['line1'], $y['line2'], $y['village'], $y['city'], $y['metro_city']], ['Gate 3', 'Behind weighbridge', 'Sanpa', 'Vadodara', 'Ahmedabad'], 'A4 · every box is stored');
    t_ok(addr_update($sv, $yard, ['label' => 'Yard', 'state' => 'Gujarat', 'pincode' => '391240']) !== '', 'A4 · Edit refuses to blank out street, town, village and city');
    t_ok(addr_update($sv, $yard, ['address_type' => 'BILLING', 'line1' => 'Gate 3']) === '' && ops_val("SELECT address_type FROM partner_addresses WHERE id=?", [$yard]) === 'SITE',
         'A4 · an ordinary address is never turned into a billing address by Edit (that needs its GSTIN)');
    $other = (int) ops_val("SELECT id FROM partner_addresses WHERE partner_id<>? ORDER BY id LIMIT 1", [$sv]);
    if ($other) t_ok(addr_update($sv, $other, ['line1' => 'x']) !== '', 'A4 · another record\'s address cannot be changed through this one');
    t_ok((bool) ops_val("SELECT COUNT(*) FROM activities WHERE partner_id=? AND subject LIKE 'Address changed%'", [$sv]) || !function_exists('act_log'), 'A4 · the change is in History');
    // a billing address: edit keeps the GSTIN, saves the new boxes
    $loc = (int) $r['id'];
    t_eq(addr_update($sv, $loc, ['label' => 'Chennai works', 'line1' => 'SIPCOT', 'town_village' => 'Sriperumbudur', 'city_pick' => 'Chennai', 'pincode' => '602105']), '', 'A4 · a billing address is changed with the same form');
    $l = ops_one("SELECT * FROM partner_addresses WHERE id=?", [$loc]);
    t_eq([$l['gstin'], $l['line1'], $l['town_village'], $l['city'], (int) $l['is_billing']], [$tn, 'SIPCOT', 'Sriperumbudur', 'Chennai', 1], 'A4 · … its GSTIN stays; street, town and city are saved');
    $r2 = custid_add_location($sv, ['gstin' => $mah, 'label' => 'Mumbai plant', 'line1' => 'MIDC Andheri', 'village' => 'Marol', 'city_pick' => 'Mumbai', 'metro_city' => 'Mumbai', 'pincode' => '400093']);
    $m = ops_one("SELECT * FROM partner_addresses WHERE id=?", [(int) ($r2['id'] ?? 0)]);
    t_eq([$m['village'] ?? '', $m['city'] ?? '', $m['metro_city'] ?? ''], ['Marol', 'Mumbai', 'Mumbai'], 'A4 · a new billing address takes the same boxes (village, city from the list, metro)');
    t_ok(strpos(custid_print_address($m), 'Marol') !== false, 'A4 · and the invoice prints them (start to end, typed once)');

    // the screens
    $tabVars = function ($pid, $tab) {
        $pp = ops_one("SELECT * FROM business_partners WHERE id=?", [$pid]);
        return ['p' => $pp, 'tab' => $tab, 'viewLevel' => 'FULL', 'parent' => null, 'subsidiaries' => [],
                'addresses' => ops_all("SELECT * FROM partner_addresses WHERE partner_id=? ORDER BY id", [$pid]),
                'contacts' => [], 'registrations' => [], 'notes' => [], 'contracts' => [], 'cityList' => [], 'awaiting' => [],
                'relationships' => [], 'pos' => [], 'projects' => [], 'timeline' => []];
    };
    $ha = $render($root . '/views/detail.php', $tabVars($sv, 'addresses'));
    t_ok(strpos($ha, 'RENDER-ERROR') === false, 'A4 · the Addresses tab renders' . (strpos($ha, 'RENDER-ERROR') !== false ? ' — ' . substr($ha, strpos($ha, 'RENDER-ERROR'), 160) : ''));
    t_ok(substr_count($ha, 'class="addr-edit"') === count(ops_all("SELECT id FROM partner_addresses WHERE partner_id=?", [$sv])), 'A4 · ✎ Edit on every address');
    t_ok(strpos($ha, 'id="addr-edit-' . $loc . '"') !== false && strpos($ha, 'action="/partner-billing-location?id=' . $sv . '"') !== false, 'A4 · a billing address\'s Edit saves through the billing path');
    t_ok(strpos($ha, 'action="/partner-address-edit?id=' . $sv . '"') !== false, 'A4 · an ordinary address\'s Edit saves through /partner-address-edit');
    t_eq(substr_count($ha, 'action="/partner-add?id=' . $sv . '&amp;kind=address"') + substr_count($ha, 'action="/partner-add?id=' . $sv . '&kind=address"'), 1, 'A4 · ONE "Add an address" form on the tab (no second billing form)');
    $haAdd = (string) substr($ha, (int) strpos($ha, 'kind=address'));
    t_ok(preg_match('~name="address_type" data-af-type>.*?</select>~s', $haAdd, $sel) === 1 && strpos($sel[0], 'value="BILLING"') !== false && strpos($sel[0], 'value="PLANT"') !== false,
         'A4 · its Type offers Billing address (opens the GSTIN box) as well as office, plant, site …');
    t_ok(strpos($ha, 'name="town_village"') !== false && strpos($ha, 'name="village"') !== false && strpos($ha, 'name="metro_city"') !== false && strpos($ha, 'City (metro)') !== false,
         'A4 · Town, Village and City (metro) are separate boxes');
    $hb = $render($root . '/views/ops/_billing_locations.php', ['p' => ops_one("SELECT * FROM business_partners WHERE id=?", [$sv])]);
    t_ok(strpos($hb, 'tab=addresses#addr-edit-') !== false, 'A4 · "✎ Change head office" opens that address\'s own Edit');
    t_ok(strpos($hb, 'stays — it is what this address is') !== false && strpos($hb, 'data-city-pick') !== false, 'A4 · the billing box\'s Change uses the same boxes, GSTIN fixed');

    // ---- A2 — contract from a quotation ----------------------------------------------
    $mkQ = function ($no, $head, array $lineUnits) use ($pdo, $sv, &$made) {
        $pdo->prepare("INSERT INTO quotations (client_id,quote_no,rev,is_current,status,sbu,subject,total_amount,subtotal,contract_number,created_at) VALUES (?,?,0,1,'ACCEPTED',?,?,1000,1000,'',?)")
            ->execute([$sv, $no, $head, 'Test ' . $no, date('c')]);
        $id = (int) $pdo->lastInsertId(); $made['q'][] = $id;
        foreach ($lineUnits as $i => $u) $pdo->prepare("INSERT INTO quote_lines (quote_id,line_no,sbu,service_type,description,qty,unit,rate,amount) VALUES (?,?,?,?,?,5,'MANDAY',100,500)")
            ->execute([$id, $i, $u, '', 'Stage inspection ' . ($i + 1)]);
        return $id;
    };
    $sbus = array_keys(lk_options_or('sbu', OPS_SBUS));
    $qH = $mkQ('ZQH-' . $f['tag'], $sbus[0], [$sbus[1]]);
    $qL = $mkQ('ZQL-' . $f['tag'], '', [$sbus[1], $sbus[1]]);
    $qM = $mkQ('ZQM-' . $f['tag'], '', [$sbus[0], $sbus[1]]);
    $qN = $mkQ('ZQN-' . $f['tag'], '', ['']);
    t_eq(quote_business_unit($qH)['unit'], $sbus[0], 'A2/A6 · the quotation\'s own Business unit box wins');
    t_eq(quote_business_unit($qL)['unit'], $sbus[1], 'A2/A6 · empty box, one unit on its lines → that unit (before: blank)');
    t_eq([quote_business_unit($qM)['unit'], count(quote_business_unit($qM)['units'])], ['', 2], 'A2/A6 · two units on its lines → not guessed; both listed for the note');
    t_eq(quote_business_unit($qN), ['unit' => '', 'units' => []], 'A2/A6 · no unit anywhere → blank, and the screen asks');
    $pdo->prepare("INSERT INTO partner_contracts (partner_id,contract_number,title,start_date,end_date) VALUES (?,?,?,?,?)")->execute([$sv, 'ZC-' . $f['tag'], 'T', date('Y-m-d'), date('Y-m-d', strtotime('+1 year'))]);
    $ct = (int) $pdo->lastInsertId(); $made['ct'][] = $ct;
    t_ok(contract_link_quotation($ct, $qL), 'A2 · contract linked to its quotation');
    $c = ops_one("SELECT * FROM partner_contracts WHERE id=?", [$ct]);
    t_eq($c['sbu'], $sbus[1], 'A2 · the contract takes the quotation\'s business unit');
    t_eq(array_column(ops_all("SELECT description FROM contract_line_items WHERE contract_id=? ORDER BY sort_order, id", [$ct]), 'description'), ['Stage inspection 1', 'Stage inspection 2'],
         'A2 · and its line items as Quantity sold');
    $pdo->prepare("UPDATE partner_contracts SET sbu=? WHERE id=?")->execute([$sbus[2] ?? $sbus[0], $ct]);
    contract_fill_from_quote($ct, $qH);
    t_eq(ops_val("SELECT sbu FROM partner_contracts WHERE id=?", [$ct]), $sbus[2] ?? $sbus[0], 'A2 · a unit someone chose on the contract is never overwritten');
    t_eq((int) ops_val("SELECT COUNT(*) FROM contract_line_items WHERE contract_id=?", [$ct]), 2, 'A2 · nor its lines');
    $src = (string) file_get_contents($root . '/views/partner_contract_new.php');
    t_ok(strpos($src, 'data-sbu=') !== false && strpos($src, 'data-lines=') !== false && strpos($src, 'id="ct_sbu_note"') !== false && strpos($src, 'id="ct_lines_note"') !== false,
         'A2 · the New contract screen carries the unit and lines, and has the two notes');
    t_ok(strpos($src, 'has no \' + TERM_SBU') !== false && strpos($src, 'covers \' + o.dataset.units') !== false, 'A2 · the notes: "has no business unit" / "covers X and Y"');

    // ---- A3 — the short forms line up -----------------------------------------------
    $js = (string) file_get_contents($root . '/assets/js/app.js');
    t_ok(strpos($js, "document.querySelectorAll('.form-grid, .inline-add')") !== false && strpos($js, 'ff-rows-aligned') !== false, 'A3 · the line-up covers the short forms (Edit contract, addresses)');
    t_ok(strpos((string) file_get_contents($root . '/assets/css/app.css'), '.inline-add.ff-rows-aligned{align-items:start}') !== false, 'A3 · boxes start at the same line once labels match');
    t_ok(strpos($js, "select[data-city-pick]") !== false && strpos($js, "select[data-af-type]") !== false, 'A4 · the city "+ Add" box and the Type → GSTIN switch');

    // ---- A5 — Bill to on the inspection call ------------------------------------------
    $locM = (int) $r2['id'];
    $pdo->prepare("UPDATE quotations SET billing_address_id=? WHERE id=?")->execute([$locM, $qH]);
    $pdo->prepare("INSERT INTO calls (client_id,quotation_id,contract_number,status,created_at) VALUES (?,?,?,'NEW',?)")->execute([$sv, $qH, '', date('c')]);
    $call = (int) $pdo->lastInsertId(); $made['call'][] = $call;
    $cr = ops_one("SELECT * FROM calls WHERE id=?", [$call]);
    t_eq(custid_call_location($cr), $locM, 'A5 · a call with no Bill to of its own is billed where its quotation says');
    custid_call_set_location($call, $loc);
    t_eq(custid_call_location(ops_one("SELECT * FROM calls WHERE id=?", [$call])), $loc, 'A5 · Bill to chosen on the call wins');
    $otherLoc = (int) ops_val("SELECT id FROM partner_addresses WHERE is_billing=1 AND partner_id<>? LIMIT 1", [$sv]);
    if ($otherLoc) { custid_call_set_location($call, $otherLoc); t_eq((int) ops_val("SELECT billing_address_id FROM calls WHERE id=?", [$call]), 0, 'A5 · another client\'s billing address is refused (falls back to main)'); }
    $ops = (string) file_get_contents($root . '/lib/ops.php');
    t_ok(preg_match("~'billing_address_id' => \(\\\$call && function_exists\('custid_call_location'\)\) \? custid_call_location\(\\\$call\)~", $ops) === 1, 'A5 · the invoice from a deputation is made out to the call\'s Bill to');
    t_ok(strpos((string) file_get_contents($root . '/lib/billunits.php'), 'custid_call_location($call)') !== false, 'A5 · … and so is the invoice from billable units');
    t_ok(strpos($ops, "custid_call_set_location((int)\$id, (int)\$b['billing_address_id'])") !== false && strpos($ops, "custid_call_set_location((int)\$call['id'], (int)\$b['billing_address_id'])") !== false,
         'A5 · Bill to is saved when a call is created and when it is edited');
    $cf = (string) file_get_contents($root . '/views/ops/call_form.php');
    t_ok(strpos($cf, 'id="call_bill_sel"') !== false && strpos($cf, 'custid_location_map()') !== false && strpos($cf, '__callBillFromQuote') !== false, 'A5 · step 4 shows Bill to, set from the quotation');
    t_ok(strpos((string) file_get_contents($root . '/views/ops/call_detail.php'), '<span class="k">Bill to</span>') !== false, 'A5 · the call page shows Bill to');

    // ---- A6 — call's business unit from the quotation's lines -------------------------
    t_ok(strpos($ops, "'unit'             => \$qbu['unit']") !== false && strpos($ops, "'units_label'") !== false, 'A6 · the quotation details sent to the call form carry the unit of its lines');
    t_ok(strpos($cf, 'var qUnit = ctx.sbu || ctx.unit') !== false && strpos($cf, 'id="sbu_q_note"') !== false, 'A6 · the call form uses it, and says so when it cannot');

    // ---- the gate on the new route ----------------------------------------------------
    $idx = (string) file_get_contents($root . '/index.php');
    t_ok(preg_match("~route === 'partner-address-edit' && \\\$method === 'POST'.{0,500}mod\.clients\.edit.{0,400}partner_can_write~s", $idx) === 1, 'A4 · Edit asks the same right and office boundary as adding an address (no new right)');
    t_ok(preg_match("~strtoupper\(\(string\) \(\\\$b\['address_type'\] \?\? ''\)\) === 'BILLING' && !empty\(\\\$p\['is_client'\]\) && function_exists\('custid_add_location'\)~", $idx) === 1,
         'A4 · a client\'s Billing address from the one form goes through the GSTIN-checking billing path');
} finally {
    bbv_as($f['master']);
    foreach ($made['call'] as $id) $pdo->prepare("DELETE FROM calls WHERE id=?")->execute([$id]);
    foreach ($made['ct'] as $id) { $pdo->prepare("DELETE FROM contract_line_items WHERE contract_id=?")->execute([$id]); $pdo->prepare("DELETE FROM partner_contracts WHERE id=?")->execute([$id]); }
    foreach ($made['q'] as $id) { $pdo->prepare("DELETE FROM quote_lines WHERE quote_id=?")->execute([$id]); $pdo->prepare("DELETE FROM quotations WHERE id=?")->execute([$id]); }
    if ($made['bp']) {
        $in = implode(',', array_map('intval', $made['bp']));
        $pdo->exec("DELETE FROM partner_addresses WHERE partner_id IN ($in)");
        $pdo->exec("DELETE FROM partner_contacts WHERE partner_id IN ($in)");
        $pdo->exec("DELETE FROM business_partners WHERE id IN ($in)");
    }
    bbv_cleanup($f);
}
