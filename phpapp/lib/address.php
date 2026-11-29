<?php
// ============================================================================
//  One address, one set of boxes (owner, 29 Nov 2026).
//
//  "This shall be different boxes like Street 1, Street 2, Town, Village, City
//  & City metro … a drop down to fill the city … + Add your city at the end if
//  the user's city is not listed … No duplicate field or data entry."
//
//  Every screen that adds or changes an address of a client, vendor or site —
//  the Addresses tab, the Billing addresses box, the Sales customer page — draws
//  its boxes from addr_fields_html() and reads what was posted through
//  addr_from_post(). The way an address is written out (on an invoice, a site
//  label, a report) comes from addr_text(). So a box is added in one place and
//  turns up everywhere, and nobody types the same thing twice.
//
//  Storage (partner_addresses):
//    line1 Street 1 · line2 Street 2 · town_village Town · village Village (new)
//    city City · metro_city City (metro) (new) · district · state · pincode
//  An address saved before 29 Nov keeps every value it had: its old
//  "Town / Village / City" text now shows under Town.
// ============================================================================

/** Default city list (an editable master: Masters → Directory → City). Example values. */
const ADDR_CITIES = [
    'AGRA'=>'Agra','AHMEDABAD'=>'Ahmedabad','AHMEDNAGAR'=>'Ahmednagar','AJMER'=>'Ajmer','ALIGARH'=>'Aligarh','ALLAHABAD'=>'Prayagraj',
    'AMRAVATI'=>'Amravati','AMRITSAR'=>'Amritsar','ANAND'=>'Anand','ANKLESHWAR'=>'Ankleshwar','AURANGABAD'=>'Aurangabad (Chhatrapati Sambhajinagar)',
    'BANGALORE'=>'Bengaluru','BAREILLY'=>'Bareilly','BELGAUM'=>'Belagavi','BHARUCH'=>'Bharuch','BHAVNAGAR'=>'Bhavnagar','BHILAI'=>'Bhilai',
    'BHOPAL'=>'Bhopal','BHUBANESWAR'=>'Bhubaneswar','BHUJ'=>'Bhuj','BIKANER'=>'Bikaner','BOKARO'=>'Bokaro','CHANDIGARH'=>'Chandigarh',
    'CHENNAI'=>'Chennai','COIMBATORE'=>'Coimbatore','CUTTACK'=>'Cuttack','DAHEJ'=>'Dahej','DEHRADUN'=>'Dehradun','DELHI'=>'Delhi',
    'DHANBAD'=>'Dhanbad','DURGAPUR'=>'Durgapur','ERODE'=>'Erode','FARIDABAD'=>'Faridabad','GANDHIDHAM'=>'Gandhidham','GANDHINAGAR'=>'Gandhinagar',
    'GHAZIABAD'=>'Ghaziabad','GOA'=>'Goa (Panaji)','GORAKHPUR'=>'Gorakhpur','GULBARGA'=>'Kalaburagi','GUNTUR'=>'Guntur','GURGAON'=>'Gurugram',
    'GUWAHATI'=>'Guwahati','GWALIOR'=>'Gwalior','HALDIA'=>'Haldia','HAZIRA'=>'Hazira','HOSUR'=>'Hosur','HUBLI'=>'Hubballi-Dharwad',
    'HYDERABAD'=>'Hyderabad','INDORE'=>'Indore','JABALPUR'=>'Jabalpur','JAIPUR'=>'Jaipur','JALANDHAR'=>'Jalandhar','JALGAON'=>'Jalgaon',
    'JAMMU'=>'Jammu','JAMNAGAR'=>'Jamnagar','JAMSHEDPUR'=>'Jamshedpur','JODHPUR'=>'Jodhpur','KAKINADA'=>'Kakinada','KANDLA'=>'Kandla',
    'KANPUR'=>'Kanpur','KOCHI'=>'Kochi','KOLHAPUR'=>'Kolhapur','KOLKATA'=>'Kolkata','KOTA'=>'Kota','KOZHIKODE'=>'Kozhikode',
    'LUCKNOW'=>'Lucknow','LUDHIANA'=>'Ludhiana','MADURAI'=>'Madurai','MANGALORE'=>'Mangaluru','MEERUT'=>'Meerut','MEHSANA'=>'Mehsana',
    'MORBI'=>'Morbi','MUMBAI'=>'Mumbai','MUNDRA'=>'Mundra','MYSORE'=>'Mysuru','NAGPUR'=>'Nagpur','NASHIK'=>'Nashik',
    'NAVI_MUMBAI'=>'Navi Mumbai','NOIDA'=>'Noida','PANIPAT'=>'Panipat','PARADIP'=>'Paradip','PATNA'=>'Patna','PIMPRI_CHINCHWAD'=>'Pimpri-Chinchwad',
    'PONDICHERRY'=>'Puducherry','PUNE'=>'Pune','RAIPUR'=>'Raipur','RAJKOT'=>'Rajkot','RANCHI'=>'Ranchi','RATNAGIRI'=>'Ratnagiri',
    'ROURKELA'=>'Rourkela','SALEM'=>'Salem','SANAND'=>'Sanand','SILVASSA'=>'Silvassa','SOLAPUR'=>'Solapur','SRINAGAR'=>'Srinagar',
    'SURAT'=>'Surat','THANE'=>'Thane','THIRUVANANTHAPURAM'=>'Thiruvananthapuram','TIRUCHIRAPPALLI'=>'Tiruchirappalli','TIRUPATI'=>'Tirupati',
    'TIRUPPUR'=>'Tiruppur','UDAIPUR'=>'Udaipur','VADODARA'=>'Vadodara','VALSAD'=>'Valsad','VAPI'=>'Vapi','VARANASI'=>'Varanasi',
    'VASAI_VIRAR'=>'Vasai-Virar','VIJAYAWADA'=>'Vijayawada','VISAKHAPATNAM'=>'Visakhapatnam','WARANGAL'=>'Warangal',
];
/** Default metro-city list (an editable master: Masters → Directory → Metro city). Example values. */
const ADDR_METRO_CITIES = [
    'MUMBAI'=>'Mumbai','DELHI'=>'Delhi','KOLKATA'=>'Kolkata','CHENNAI'=>'Chennai',
    'BANGALORE'=>'Bengaluru','HYDERABAD'=>'Hyderabad','AHMEDABAD'=>'Ahmedabad','PUNE'=>'Pune',
];
const ADDR_ADD_CITY = '__add__';

function addr_migrate() {
    static $at = -1; if (function_exists('db_epoch') && $at === db_epoch()) return; $at = function_exists('db_epoch') ? db_epoch() : 0;
    ensure_column('partner_addresses', 'town_village', "VARCHAR(150) DEFAULT ''");
    ensure_column('partner_addresses', 'district', "VARCHAR(150) DEFAULT ''");
    ensure_column('partner_addresses', 'village', "VARCHAR(150) DEFAULT ''");
    ensure_column('partner_addresses', 'metro_city', "VARCHAR(120) DEFAULT ''");
}

/**
 * The city dropdown: the City master plus every city already saved on an address,
 * so a city added once with "+ Add your city" is offered to everybody after that.
 * Returns plain names, sorted, without duplicates (case ignored).
 */
function addr_city_options() {
    addr_migrate();
    $seen = [];
    foreach (lk_options_or('address_city', ADDR_CITIES) as $v) { $v = trim((string) $v); if ($v !== '') $seen[strtolower($v)] = $v; }
    try {
        foreach (ops_all("SELECT DISTINCT city FROM partner_addresses WHERE COALESCE(city,'')<>''") ?: [] as $r) {
            $v = trim((string) $r['city']); if ($v !== '' && !isset($seen[strtolower($v)])) $seen[strtolower($v)] = $v;
        }
    } catch (Throwable $e) {}
    $out = array_values($seen);
    natcasesort($out);
    return array_values($out);
}
function addr_metro_options() {
    $out = [];
    foreach (lk_options_or('metro_city', ADDR_METRO_CITIES) as $v) { $v = trim((string) $v); if ($v !== '') $out[] = $v; }
    return $out;
}

/** The fields of an address, in the order they are typed. */
function addr_field_keys() { return ['line1', 'line2', 'town_village', 'village', 'city', 'metro_city', 'district', 'state', 'pincode']; }

/**
 * What was posted for one address, cleaned. The city dropdown posts `city_pick`;
 * "+ Add your city" posts the typed name in `city`. Lengths match the columns.
 */
function addr_from_post(array $b) {
    $lim = ['line1' => 255, 'line2' => 255, 'town_village' => 150, 'village' => 150, 'city' => 120, 'metro_city' => 120, 'district' => 150, 'state' => 60, 'pincode' => 15];
    $pick = trim((string) ($b['city_pick'] ?? ''));
    $city = trim((string) ($b['city'] ?? ''));
    if ($pick !== '' && $pick !== ADDR_ADD_CITY) $city = $pick;
    $b['city'] = $city;
    $out = [];
    foreach ($lim as $k => $n) {
        $v = preg_replace('/\s+/', ' ', trim((string) ($b[$k] ?? '')));
        $out[$k] = mb_substr($v, 0, $n);
    }
    return $out;
}

/**
 * An address written out on one line, for labels and reports. Repeats are dropped.
 * $sep ' ' gives the tax-invoice form (words separated by spaces, as invoices have
 * always printed — so an old invoice reads exactly as before).
 */
function addr_text($a, $withState = true, $sep = ', ') {
    if (!$a || !is_array($a)) return '';
    $parts = []; $seen = [];
    $keys = ['line1', 'line2', 'village', 'town_village', 'city', 'district'];
    if ($withState) { $keys[] = 'state'; }
    foreach ($keys as $k) {
        $v = trim((string) ($a[$k] ?? ''));
        if ($v === '' || isset($seen[strtolower($v)])) continue;
        $seen[strtolower($v)] = 1; $parts[] = $v;
    }
    $s = implode($sep, $parts);
    $pin = trim((string) ($a['pincode'] ?? ''));
    return trim($s . ($pin !== '' ? ' ' . $pin : ''));
}

/**
 * The address boxes, laid out in the form grid so they line up:
 *   Street 1 · Street 2 · Town · Village · City (dropdown, + Add your city) ·
 *   City (metro) · District · State · PIN code
 * $a = the saved address (or []), $id = a unique prefix for the box ids.
 * $opt['state_from_gstin'] = true hides the State box (a billing address takes
 * its state from its GSTIN, so it is never typed twice).
 */
function addr_fields_html(array $a, $id, array $opt = []) {
    $id = preg_replace('/[^a-z0-9-]/i', '', (string) $id) ?: 'addr';
    $v = fn($k) => e((string) ($a[$k] ?? ''));
    $h = '';
    $box = function ($k, $label, $extra = '', $wide = false) use ($id, $v) {
        return '<div class="ff' . ($wide ? ' ff-wide' : '') . '"><label for="' . $id . '-' . $k . '">' . $label . '</label>'
             . '<input class="form-control" id="' . $id . '-' . $k . '" name="' . $k . '" value="' . $v($k) . '"' . $extra . '></div>';
    };
    $h .= $box('line1', 'Street 1', ' maxlength="255" placeholder="e.g. Plot 12, GIDC Estate" autocomplete="address-line1"');
    $h .= $box('line2', 'Street 2 <span class="muted">— optional</span>', ' maxlength="255" placeholder="e.g. Near Makarpura Depot" autocomplete="address-line2"');
    $h .= $box('town_village', 'Town', ' maxlength="150" placeholder="e.g. Karjan"');
    $h .= $box('village', 'Village', ' maxlength="150" placeholder="e.g. Sanpa"');
    // City — pick from the list; "+ Add your city" opens a box to type one that is not there.
    $cities = addr_city_options();
    $cur = trim((string) ($a['city'] ?? ''));
    $inList = $cur === '' || in_array(strtolower($cur), array_map('strtolower', $cities), true);
    $h .= '<div class="ff"><label for="' . $id . '-city_pick">City</label>'
        . '<select class="form-control searchable" id="' . $id . '-city_pick" name="city_pick" data-city-pick="' . $id . '-city">'
        . '<option value="">—</option>';
    foreach ($cities as $c) $h .= '<option value="' . e($c) . '"' . (strcasecmp($c, $cur) === 0 ? ' selected' : '') . '>' . e($c) . '</option>';
    $h .= '<option value="' . ADDR_ADD_CITY . '"' . (!$inList ? ' selected' : '') . '>+ Add your city</option></select>'
        . '<input class="form-control" id="' . $id . '-city" name="city" maxlength="120" value="' . e($inList ? '' : $cur) . '" placeholder="Type the city name"'
        . ($inList ? ' hidden' : '') . ' style="margin-top:6px">'
        . '<small class="muted city-add-note"' . ($inList ? ' hidden' : '') . '>Saved with this address, and offered in the list from then on.</small></div>';
    // City (metro)
    $metros = addr_metro_options();
    $curM = trim((string) ($a['metro_city'] ?? ''));
    $h .= '<div class="ff"><label for="' . $id . '-metro_city">City (metro) <span class="muted">— the metro it comes under; optional</span></label>'
        . '<select class="form-control" id="' . $id . '-metro_city" name="metro_city"><option value="">—</option>';
    $mSeen = false;
    foreach ($metros as $m) { $s = strcasecmp($m, $curM) === 0; $mSeen = $mSeen || $s; $h .= '<option value="' . e($m) . '"' . ($s ? ' selected' : '') . '>' . e($m) . '</option>'; }
    if ($curM !== '' && !$mSeen) $h .= '<option value="' . e($curM) . '" selected>' . e($curM) . '</option>';
    $h .= '</select></div>';
    $h .= $box('district', 'District', ' maxlength="150" placeholder="e.g. Vadodara"');
    if (empty($opt['state_from_gstin'])) {
        $curS = trim((string) ($a['state'] ?? ''));
        $h .= '<div class="ff" data-af-state><label for="' . $id . '-state">State</label><select class="form-control searchable" id="' . $id . '-state" name="state"><option value="">—</option>';
        $sSeen = false;
        foreach (lk_options_or('gst_state', GST_STATES) as $sn) { $s = strcasecmp($sn, $curS) === 0; $sSeen = $sSeen || $s; $h .= '<option value="' . e($sn) . '"' . ($s ? ' selected' : '') . '>' . e($sn) . '</option>'; }
        if ($curS !== '' && !$sSeen) $h .= '<option value="' . e($curS) . '" selected>' . e($curS) . '</option>';
        $h .= '</select></div>';
    }
    $h .= $box('pincode', 'PIN code', ' maxlength="15" inputmode="numeric" placeholder="e.g. 390010" autocomplete="postal-code"');
    return $h;
}

/**
 * Change one ordinary address (head office, plant, site …) of a partner.
 * A billing address keeps its GSTIN and is changed through
 * custid_update_location(), which also refuses a duplicate under one GSTIN.
 * Returns '' when done, else the reason in plain words.
 */
function addr_update($partnerId, $addrId, array $b) {
    addr_migrate();
    $a = ops_one("SELECT * FROM partner_addresses WHERE id=? AND partner_id=?", [(int) $addrId, (int) $partnerId]);
    if (!$a) return 'That address is not on this record.';
    if ((int) ($a['is_billing'] ?? 0) === 1 && function_exists('custid_update_location'))
        return custid_update_location((int) $partnerId, (int) $addrId, $b);
    $f = addr_from_post($b);
    if (!partner_address_usable($f)) return 'Type at least a street, a town, a village or a city — otherwise nobody can find the place.';
    $type = (string) ($b['address_type'] ?? $a['address_type']);
    if (!array_key_exists($type, lk_options_or('address_type', ADDRESS_TYPES))) $type = (string) $a['address_type'];
    if ($type === 'BILLING' && (int) ($a['is_billing'] ?? 0) !== 1) $type = (string) $a['address_type'];   // a billing address needs its GSTIN: added, not renamed into one
    $label = mb_substr(trim((string) ($b['label'] ?? '')), 0, 150);
    db()->prepare("UPDATE partner_addresses SET address_type=?, label=?, line1=?, line2=?, town_village=?, village=?, city=?, metro_city=?, district=?, state=?, pincode=? WHERE id=?")
        ->execute([$type, $label, $f['line1'], $f['line2'], $f['town_village'], $f['village'], $f['city'], $f['metro_city'], $f['district'], $f['state'], $f['pincode'], (int) $addrId]);
    $was = addr_text($a); $now = addr_text($f);
    if (function_exists('act_log')) act_log('PARTNER', (int) $partnerId, 'ADDRESS', 'Address changed' . ($label !== '' ? ' (' . $label . ')' : '') . ': ' . ($was ?: '—') . ' → ' . ($now ?: '—'), ['partner_id' => (int) $partnerId]);
    return '';
}
