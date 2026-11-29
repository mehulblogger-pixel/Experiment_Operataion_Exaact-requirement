<?php
// ============================================================================
//  Configurable document numbering
//
//  Every reference the operations side mints — enquiry, quotation, inspection
//  call, deputation/job, requisition, candidate — flows through ops_next_code(),
//  which now consults a per-document scheme an admin controls from Settings:
//  the prefix, the separator, how many digits, whether the financial year is in
//  the number and in what style, and the number to start from.
//
//  Design choices that keep it safe:
//   - The sequence number is always the LAST part of the code, so finding the
//     current maximum stays a simple, gap-safe scan whatever the prefix or year.
//   - The scheme is keyed by a stable document type (CALL, JOB…), not by the
//     prefix text — so renaming the prefix does not lose the setting or the count.
//   - Defaults reproduce the old PREFIX-00001 format exactly, so an installation
//     that changes nothing keeps the numbers it already has, gap-free.
//   - Only codes whose tail after the stem is pure digits are counted, so an
//     imported lettered code (CALL-E0149) can never poison the next number.
// ============================================================================

// The document types that flow through ops_next_code(), with their defaults.
function numbering_types() {
    return [
        'INQ'  => ['label' => 'Enquiries',        'default_prefix' => 'INQ'],
        'Q'    => ['label' => 'Quotations',       'default_prefix' => 'Q'],
        //  Deals (owner, 19 Nov 2026: DEAL-2026-0001 instead of OPP-…). Numbers
        //  already given keep their OPP- form; the year is the financial year.
        'DEAL' => ['label' => 'Deals',            'default_prefix' => 'DEAL', 'fy_default' => 1, 'sep_default' => '-', 'pad_default' => 4, 'fy_style_default' => 'YYYY'],
        'CALL' => ['label' => 'Inspection calls', 'default_prefix' => 'CALL'],
        'JOB'  => ['label' => 'Deputations / jobs','default_prefix' => 'JOB'],
        'REQ'  => ['label' => 'Requisitions',     'default_prefix' => 'REQ'],
        'CV'   => ['label' => 'Candidates',       'default_prefix' => 'CV'],
        // Money documents. These reset each financial year (a GST requirement),
        // which happens automatically because the year is part of the number.
        'INV'  => ['label' => 'Invoices',       'default_prefix' => 'INV', 'money' => 1, 'fy_default' => 1, 'sep_default' => '/', 'pad_default' => 4, 'fy_style_default' => 'YYYYC', 'prefix_from' => 'the office code / invoice-series setting'],
        'RCP'  => ['label' => 'Receipts',       'default_prefix' => 'RCP', 'money' => 1, 'fy_default' => 1, 'sep_default' => '/', 'pad_default' => 4, 'fy_style_default' => 'YYYYC'],
        'CN'   => ['label' => 'Credit notes',   'default_prefix' => 'CN',  'money' => 1, 'fy_default' => 1, 'sep_default' => '/', 'pad_default' => 4, 'fy_style_default' => 'YYYYC'],
    ];
}
function numbering_has($key) { return isset(numbering_types()[$key]); }

// Which product module each document belongs to, so a workspace only sees the
// numbering for documents it actually raises. A recruitment agency has no
// enquiries, quotations, inspection calls, deputations or invoices — only
// Requirements and Candidates remain.
function numbering_module_map() {
    return ['INQ' => 'sales', 'Q' => 'sales', 'DEAL' => 'sales', 'CALL' => 'operations', 'JOB' => 'operations',
            'REQ' => 'hr', 'CV' => 'hr', 'INV' => 'money', 'RCP' => 'money', 'CN' => 'money'];
}
// The document types to show on THIS workspace — filtered by the enabled modules.
function numbering_types_visible() {
    $map = numbering_module_map();
    $out = [];
    foreach (numbering_types() as $k => $t) {
        $mod = $map[$k] ?? 'admin';
        if (!function_exists('licence_enabled') || licence_enabled($mod)) $out[$k] = $t;
    }
    return $out;
}

function numbering_fy_styles() {
    return ['YY-YY' => '26-27', 'YYYY-YY' => '2026-27', 'YYYYC' => '2627', 'YYYY' => '2026', 'YY' => '26'];
}

// The effective scheme for a document type: defaults overlaid with the saved
// settings, then sanitised so a half-filled form can never mint a broken code.
function numbering_scheme($key) {
    $t = numbering_types()[$key] ?? ['label' => $key, 'default_prefix' => $key];
    $s = [
        'prefix'   => $t['default_prefix'],
        'sep'      => $t['sep_default'] ?? '-',
        'pad'      => $t['pad_default'] ?? 5,
        'fy'       => $t['fy_default'] ?? 0,
        'fy_style' => $t['fy_style_default'] ?? 'YY-YY',
        'start'    => 0,     // optional floor: the first number to hand out
        'label'    => $t['label'] ?? $key,
        'money'    => !empty($t['money']) ? 1 : 0,
        'prefix_from' => $t['prefix_from'] ?? '',
    ];
    $saved = json_decode((string)setting_get('numbering_' . $key, ''), true);
    if (is_array($saved)) $s = array_merge($s, $saved);
    $s['prefix']   = substr(trim((string)$s['prefix']), 0, 20);
    if ($s['prefix'] === '') $s['prefix'] = $t['default_prefix'];
    $s['sep']      = substr((string)$s['sep'], 0, 3);           // '' allowed (no separator)
    $s['pad']      = max(1, min(12, (int)$s['pad']));
    $s['fy']       = !empty($s['fy']) ? 1 : 0;
    if (!isset(numbering_fy_styles()[$s['fy_style']])) $s['fy_style'] = 'YY-YY';
    $s['start']    = max(0, (int)$s['start']);
    $s['label']    = $t['label'] ?? $key;
    return $s;
}

// The financial-year start year, from the fy_start_month setting.
function numbering_fy_year() {
    $m = (int)setting_get('fy_start_month', 4);
    if ($m < 1 || $m > 12) $m = 4;
    $Y = (int)date('Y'); $mo = (int)date('n');
    return $mo >= $m ? $Y : $Y - 1;
}
// Format a specific financial-year start year in a given style. The money
// documents pass their own year (an invoice may be back-dated into last year),
// so the number lands in the right GST series rather than today's.
function numbering_fy_string_for($startYear, $style) {
    $y = (int)$startYear; $y2 = $y + 1;
    switch ($style) {
        case 'YYYY-YY': return sprintf('%04d-%02d', $y, $y2 % 100);
        case 'YYYYC':   return sprintf('%02d%02d', $y % 100, $y2 % 100);   // 2627, the Books default
        case 'YYYY':    return sprintf('%04d', $y);
        case 'YY':      return sprintf('%02d', $y % 100);
        case 'YY-YY': default: return sprintf('%02d-%02d', $y % 100, $y2 % 100);
    }
}
function numbering_fy_string($style) { return numbering_fy_string_for(numbering_fy_year(), $style); }

// Everything before the sequence number. Pass an explicit FY string to override
// the current-year default (used by back-dated money documents).
function numbering_stem($scheme, $fyStr = null) {
    if ($fyStr === null) $fyStr = !empty($scheme['fy']) ? numbering_fy_string($scheme['fy_style']) : '';
    $s = $scheme['prefix'];
    if (!empty($scheme['fy']) && $fyStr !== '') $s .= $scheme['sep'] . $fyStr;
    return $s . $scheme['sep'];
}

// Format one specific sequence number in a type's scheme (used by callers that
// have their own collision handling, e.g. the quotation number).
function numbering_format_seq($key, $seq) {
    $sc = numbering_scheme($key);
    return numbering_stem($sc) . str_pad((string)max(0, (int)$seq), $sc['pad'], '0', STR_PAD_LEFT);
}

// A sample the Settings screen shows so an admin sees the shape before saving.
function numbering_preview($key) { return numbering_format_seq($key, 42); }

// Allocate the next free code for a document type against its table/column.
// Gap-safe (scans the real maximum), collision-checked (steps past a taken code),
// and honours the "start from" floor. $fyStartYear overrides the current FY (for
// back-dated money documents); $prefixOverride replaces the scheme prefix (so an
// invoice keeps its office-specific series while the rest of the format is
// configured centrally).
function numbering_next($key, $table, $col, $fyStartYear = null, $prefixOverride = null) {
    $sc = numbering_scheme($key);
    if ($prefixOverride !== null && $prefixOverride !== '') $sc['prefix'] = $prefixOverride;
    $fyStr = !empty($sc['fy'])
        ? ($fyStartYear !== null ? numbering_fy_string_for($fyStartYear, $sc['fy_style']) : numbering_fy_string($sc['fy_style']))
        : '';
    $stem = numbering_stem($sc, $fyStr);
    $max  = 0;
    foreach (ops_all("SELECT $col FROM $table WHERE $col LIKE ?", [$stem . '%']) ?: [] as $r) {
        if (preg_match('/^' . preg_quote($stem, '/') . '(\d+)$/', (string)$r[$col], $m))
            $max = max($max, (int)$m[1]);
    }
    if ($sc['start'] > 0) $max = max($max, $sc['start'] - 1);
    for ($try = 1; $try <= 50; $try++) {
        $code = $stem . str_pad((string)($max + $try), $sc['pad'], '0', STR_PAD_LEFT);
        if (!ops_val("SELECT 1 FROM $table WHERE $col=? LIMIT 1", [$code])) return $code;
    }
    throw new RuntimeException("Could not allocate a free $key number. Try again.");
}

// Save one scheme from a Settings POST (fields prefixed num_<key>_*).
function numbering_save($key, array $post) {
    if (!numbering_has($key)) return;
    $s = [
        'prefix'   => (string)($post["num_{$key}_prefix"] ?? ''),
        'sep'      => (string)($post["num_{$key}_sep"] ?? '-'),
        'pad'      => (int)($post["num_{$key}_pad"] ?? 5),
        'fy'       => !empty($post["num_{$key}_fy"]) ? 1 : 0,
        'fy_style' => (string)($post["num_{$key}_fy_style"] ?? 'YY-YY'),
        'start'    => (int)($post["num_{$key}_start"] ?? 0),
    ];
    // Release 3 — the inspection call's layout and the month its running numbers restart.
    if ($key === 'CALL') {
        $s['layout'] = (($post['num_CALL_layout'] ?? 'BRANCH') === 'CLASSIC') ? 'CLASSIC' : 'BRANCH';
        $rm = (int) ($post['num_CALL_reset_month'] ?? 0); if ($rm >= 1 && $rm <= 12) $s['reset_month'] = $rm;
    }
    setting_set('numbering_' . $key, json_encode($s));
}

// ============================================================================
//  INSPECTION CALL NUMBER — release 3 (owner, 29 Nov 2026: decision 6, picture B,
//  "Yes ofcourse"): BRANCH-CLIENT-DDMMYY-BRANCHNO-COMPANYNO, e.g.
//      AHM-TBPHA-291126-0042-00315
//    AHM     the contracting (raising) office's code        branch_abbr()
//    TBPHA   the client's five letters, as in its client code AHM-26-TBPHA-00002
//    291126  the day the call is entered (a later date edit never renumbers it)
//    0042    this branch's running number in the period
//    00315   the company's running number in the period (all branches)
//  Both running numbers restart on the first day of the reset month (default:
//  the financial-year start month). Numbers already given never change. The
//  "Classic" layout (CALL-00001, the scheme above) stays one setting away.
//
//  The two running numbers come from a small counter table, taken inside a
//  transaction: two coordinators saving at the same moment can never be given
//  the same company number (a scan of existing codes could not promise that,
//  because their stems differ by branch and client).
// ============================================================================
function call_number_settings() {
    $saved = json_decode((string) setting_get('numbering_CALL', ''), true);
    $saved = is_array($saved) ? $saved : [];
    $m = (int) ($saved['reset_month'] ?? 0);
    if ($m < 1 || $m > 12) { $m = (int) setting_get('fy_start_month', 4); if ($m < 1 || $m > 12) $m = 4; }
    return ['layout' => (($saved['layout'] ?? 'BRANCH') === 'CLASSIC') ? 'CLASSIC' : 'BRANCH', 'reset_month' => $m];
}
// First day of the running-number period that $ts falls in.
function call_number_period_start($ts = null) {
    $ts = $ts ?? time(); $m = call_number_settings()['reset_month'];
    $Y = (int) date('Y', $ts); $mo = (int) date('n', $ts);
    return sprintf('%04d-%02d-01', $mo >= $m ? $Y : $Y - 1, $m);
}
function call_seq_migrate() {
    static $done = null;
    if ($done === db_epoch()) return;
    db()->exec("CREATE TABLE IF NOT EXISTS call_number_seq (seq_key VARCHAR(80) PRIMARY KEY, last_no INT NOT NULL DEFAULT 0)");
    $done = db_epoch();
}
// The client's five letters: from its client code when it has one, else from its name.
function call_client_letters($clientId) {
    $p = (int) $clientId ? ops_one("SELECT code, legal_name, display_name FROM business_partners WHERE id=?", [(int) $clientId]) : null;
    if ($p && preg_match('/^[A-Z0-9]+-\d{2}-([A-Z0-9]{2,8})-\d+$/', strtoupper(trim((string) $p['code'])), $m)) return $m[1];
    $nm = $p ? (($p['display_name'] ?? '') ?: ($p['legal_name'] ?? '')) : '';
    return $nm !== '' && function_exists('partner_short_name') ? partner_short_name($nm) : 'XXXXX';
}
const CALL_NUMBER_RE = '/^([A-Z0-9]+)-([A-Z0-9]+)-(\d{6})-(\d{4,})-(\d{5,})$/';
// Take the next value of one counter. $seed() gives the highest number already
// used, for a counter seen for the first time (codes made before the table).
function call_seq_take($key, callable $seed) {
    call_seq_migrate();
    $pdo = db(); $own = !$pdo->inTransaction();
    if ($own) $pdo->beginTransaction();
    try {
        $up = $pdo->prepare("UPDATE call_number_seq SET last_no = last_no + 1 WHERE seq_key=?");
        $up->execute([$key]);
        if ($up->rowCount() === 0) {
            try { $pdo->prepare("INSERT INTO call_number_seq (seq_key, last_no) VALUES (?, ?)")->execute([$key, (int) $seed() + 1]); }
            catch (Throwable $e) { $up->execute([$key]); }      // someone created it a moment ago
        }
        $n = (int) ops_val("SELECT last_no FROM call_number_seq WHERE seq_key=?", [$key]);
        if ($own) $pdo->commit();
        return $n;
    } catch (Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}
// The highest branch / company running number already used in a period.
function call_number_seen($period, $branch = null) {
    $max = 0;
    foreach (ops_all("SELECT call_code FROM calls WHERE created_at >= ?", [$period]) ?: [] as $r) {
        if (!preg_match(CALL_NUMBER_RE, (string) $r['call_code'], $m)) continue;
        $max = max($max, (int) ($branch === null ? $m[5] : ($m[1] === $branch ? $m[4] : 0)));
    }
    return $max;
}
// The next inspection call number for a call raised by office $officeId for $clientId.
function call_code_next($officeId, $clientId) {
    if (call_number_settings()['layout'] === 'CLASSIC') return ops_next_code('calls', 'call_code', 'CALL');
    $br = function_exists('branch_abbr') ? branch_abbr((int) $officeId ?: null) : 'HO';
    $cl = call_client_letters($clientId);
    $period = call_number_period_start();
    for ($try = 0; $try < 20; $try++) {
        $bn = call_seq_take('B:' . $br . ':' . $period, fn() => call_number_seen($period, $br));
        $cn = call_seq_take('C:' . $period, fn() => call_number_seen($period));
        $code = $br . '-' . $cl . '-' . date('dmy') . '-' . str_pad((string) $bn, 4, '0', STR_PAD_LEFT) . '-' . str_pad((string) $cn, 5, '0', STR_PAD_LEFT);
        if (!ops_val("SELECT 1 FROM calls WHERE call_code=? LIMIT 1", [$code])) return $code;
    }
    throw new RuntimeException('Could not allocate a free inspection call number. Try again.');
}
// What the Settings screen shows as the example.
function call_number_example() {
    return call_number_settings()['layout'] === 'CLASSIC' ? numbering_preview('CALL') : 'AHM-TBPHA-' . date('dmy') . '-0042-00315';
}
