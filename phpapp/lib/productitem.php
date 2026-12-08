<?php
// ============================================================================
//  PRODUCT TO INSPECT — the item under a product group (owner, 8 Dec 2026)
//
//    "It shall be the product customer is looking to get it inspected like Tubes,
//     Pipes, Pressure vessels and so on."
//
//  REUSE GATE (CLAUDE.md): the Product list (lookup 'product', PRODUCT_CATS) stays as
//  it is — its groups ("Pipes & Fittings", "Mechanical equipment" …) carry every
//  existing call, quotation, report and the group → engineer-discipline link
//  (product_trades_for()). The items are a CHILD list of it, in the lookup engine's
//  own two-level form (as Discipline → Skill): lookup type 'product_item' whose parent
//  type is 'product'. Editable in Masters like every list; the starter items below are
//  examples, seeded once and never re-added after an admin removes them.
//  Stored: calls.product_item_id and portal_requests.product_item_id (+ the client's
//  own words when they pick "Other"). The group is always the item's parent — picking
//  "Tubes" files the call under "Pipes & Fittings" automatically.
// ============================================================================

//  Starter items per product-group CODE (examples — the admin edits them in Masters).
function pitem_starter() {
    return [
        'PIPE'        => ['Pipes', 'Tubes', 'Fittings', 'Flanges', 'Pipe spools'],
        'MECH'        => ['Pressure vessels', 'Heat exchangers', 'Storage tanks', 'Boilers', 'Columns & reactors', 'Skids'],
        'STRUCT'      => ['Structural steel', 'Plates', 'Castings', 'Forgings', 'Fasteners'],
        'VALVE'       => ['Gate / globe / check valves', 'Ball valves', 'Butterfly valves', 'Safety & relief valves'],
        'PUMP'        => ['Pumps', 'Compressors', 'Motors', 'Fans & blowers', 'Gearboxes'],
        'TRANSFORMER' => ['Power transformers', 'Distribution transformers'],
        'CABLE'       => ['Power cables', 'Control & instrument cables'],
        'ELEC'        => ['Switchgear & panels', 'Batteries & UPS'],
        'INSTRUMENT'  => ['Field instruments', 'Control valves', 'Analysers'],
        'CIVIL'       => ['Concrete & cement', 'Reinforcement steel'],
    ];
}

function pitem_migrate() {
    static $doneAt = -1; $ep = function_exists('db_epoch') ? db_epoch() : 0; if ($doneAt === $ep) return; $doneAt = $ep;
    if (function_exists('ensure_column')) {
        try {
            ensure_column('calls', 'product_item_id', 'INT NULL');
            ensure_column('portal_requests', 'product_item_id', 'INT NULL');
            ensure_column('portal_requests', 'product_item_other', "VARCHAR(150) DEFAULT ''");
        } catch (Throwable $e) {}
    }
    try { pitem_seed_once(); } catch (Throwable $e) { /* never break a page load */ }
}

//  Once per workspace: the child list and its starter items, under the groups that exist.
//  Waits (does not mark itself done) while the Product list itself is not in the database.
function pitem_seed_once() {
    if (!function_exists('lk_type') || !function_exists('setting_get')) return;
    if (setting_get('product_items_seeded', '') === '1') return;
    $pt = lk_type('product');
    if (!$pt) return;
    $it = lk_type('product_item');
    $itId = $it ? (int)$it['id'] : (int)lk_add_type('product_item', 'Product to inspect', (int)$pt['id'], 0, (int)($pt['sort_order'] ?? 0) + 1);
    if (!$it && function_exists('lk_set_module')) { try { lk_set_module('product_item', 'Operations'); } catch (Throwable $e) {} }
    foreach (pitem_starter() as $code => $items) {
        $g = ops_one("SELECT id FROM lookup_values WHERE type_id=? AND code=? AND parent_value_id IS NULL", [(int)$pt['id'], $code]);
        if (!$g) continue;
        $i = 0;
        foreach ($items as $label) {
            if (!ops_val("SELECT id FROM lookup_values WHERE type_id=? AND parent_value_id=? AND LOWER(label)=?", [$itId, (int)$g['id'], strtolower($label)]))
                lk_add_value($itId, (int)$g['id'], '', $label, $i);
            $i++;
        }
    }
    setting_set('product_items_seeded', '1');
}

//  [group code => ['label' => group label, 'items' => [item id => label]]], active only,
//  in the Masters order. Groups with no items are left out.
function pitem_groups() {
    static $cache = null, $at = -1;
    $ep = function_exists('db_epoch') ? db_epoch() : 0;
    if ($cache !== null && $at === $ep) return $cache;
    $at = $ep; $cache = [];
    pitem_migrate();
    $pt = function_exists('lk_type') ? lk_type('product') : null; $it = function_exists('lk_type') ? lk_type('product_item') : null;
    if (!$pt || !$it) return $cache;
    $groups = ops_all("SELECT id, code, label FROM lookup_values WHERE type_id=? AND parent_value_id IS NULL AND active=1 ORDER BY sort_order, label", [(int)$pt['id']]) ?: [];
    foreach ($groups as $g) {
        $items = ops_all("SELECT id, label FROM lookup_values WHERE type_id=? AND parent_value_id=? AND active=1 ORDER BY sort_order, label", [(int)$it['id'], (int)$g['id']]) ?: [];
        if (!$items) continue;
        $key = (string)$g['code'] !== '' ? (string)$g['code'] : (string)$g['id'];
        $cache[$key] = ['label' => (string)$g['label'], 'items' => array_column($items, 'label', 'id')];
    }
    return $cache;
}

//  One item: ['id', 'label', 'group' => group code, 'group_label'] or null.
function pitem_get($id) {
    $id = (int)$id; if ($id <= 0) return null;
    foreach (pitem_groups() as $code => $g) if (isset($g['items'][$id]))
        return ['id' => $id, 'label' => $g['items'][$id], 'group' => (string)$code, 'group_label' => $g['label']];
    //  An item switched off later still names itself on old records.
    $v = function_exists('lk_value') ? lk_value($id) : null;
    $it = function_exists('lk_type') ? lk_type('product_item') : null;
    if (!$v || !$it || (int)$v['type_id'] !== (int)$it['id']) return null;
    $g = $v['parent_value_id'] ? lk_value((int)$v['parent_value_id']) : null;
    return ['id' => $id, 'label' => (string)$v['label'], 'group' => $g ? ((string)$g['code'] !== '' ? (string)$g['code'] : (string)$g['id']) : '',
            'group_label' => $g ? (string)$g['label'] : ''];
}
function pitem_label($id) { $p = pitem_get($id); return $p ? $p['label'] : ''; }

//  The call form's post: an item chosen files the call under that item's group, so the
//  two can never disagree. Nothing chosen leaves the group as the person set it.
function pitem_normalize(array $b) {
    if (!array_key_exists('product_item_id', $b)) return $b;
    $id = (int)$b['product_item_id'];
    if ($id <= 0) { $b['product_item_id'] = ''; return $b; }
    $p = pitem_get($id);
    if (!$p) { $b['product_item_id'] = ''; return $b; }
    $b['product_item_id'] = $id;
    if ($p['group'] !== '') $b['product_category'] = $p['group'];
    return $b;
}

//  The grouped <option> list (optgroup per group), with the chosen item selected.
function pitem_options_html($selected = 0) {
    $o = '';
    foreach (pitem_groups() as $code => $g) {
        $o .= '<optgroup label="' . e($g['label']) . '" data-group="' . e($code) . '">';
        foreach ($g['items'] as $id => $label)
            $o .= '<option value="' . (int)$id . '" data-group="' . e($code) . '"' . ((int)$selected === (int)$id ? ' selected' : '') . '>' . e($label) . '</option>';
        $o .= '</optgroup>';
    }
    return $o;
}

//  How a call's product reads anywhere: "Tubes (Pipes & Fittings)", else the group, else the
//  typed "Others" text, else ''.
function pitem_call_label(array $c) {
    $grp = function_exists('lk_options_or') ? (lk_options_or('product', defined('PRODUCT_CATS') ? PRODUCT_CATS : [])[$c['product_category'] ?? ''] ?? '') : '';
    $p = (int)($c['product_item_id'] ?? 0) ? pitem_get((int)$c['product_item_id']) : null;
    if ($p) return $p['label'] . ($p['group_label'] !== '' ? ' (' . $p['group_label'] . ')' : '');
    return (string)($grp ?: ($c['product_other'] ?? ''));
}
