<?php
// ============================================================================
//  The step bar — one row of numbered circles, the detail of one step below it.
//
//  Owner, 2 Dec 2026 (answers 1–5 all "Yes" on the Step Bar proposal):
//    "this long vertical text box is not at all suitable to the screen either on
//     laptop or mobile. We can have a circle with number and then mentioning below
//     it a small comment of the stage; when clicked it shows what is pending, how
//     to do it etc. … I need all this kind of play books across all modules."
//
//  ONE renderer for every "how to get this done" list in the app, so a screen
//  added later gets the same look by calling it:
//    report        idems_render_report_playbook()   lib/idems.php
//    deputation    tosrm_render_playbook()           lib/tosrm.php
//    quotation     crm_render_quote_playbook()        lib/crm.php
//    approvals     report Approvals tab               views/ops/idems/doc_detail.php
//                  voucher approval chain              views/ops/voucher_detail.php
//  The bars that already went across (deputation stage bar, form steppers,
//  quotation top steps, requisition, recruitment, lead/deal path) keep their own
//  markup and take the same circles and colours from the "STEP BAR STANDARD"
//  block in assets/css/app.css.
//
//  It only lays out what the caller already decided: it never works out a state,
//  a rule, a permission or a button. Each step's body is the caller's own markup
//  (trusted, already escaped) — the same text and the same buttons as before.
//
//  Colours: done = green ✓ · now = brand with a ring · blocked = red ·
//  todo = grey (comes later) · info = grey, dashed (for information only).
// ============================================================================

const STEPBAR_WORDS = ['done' => 'Done', 'now' => 'Do now', 'blocked' => 'Blocked', 'todo' => 'Next', 'info' => 'Info'];

// Which step opens by itself: the first one to do now or blocked; otherwise none
// (a finished record shows the row only — owner's answer 5).
function stepbar_pick(array $steps) {
    foreach ($steps as $i => $s) if (in_array((string)($s['state'] ?? ''), ['now', 'blocked'], true)) return (int)$i;
    return -1;
}

// $steps: list of [
//     'short' => caption under the circle (falls back to 'label'),
//     'label' => full name (tooltip / screen readers),
//     'state' => done | now | blocked | todo | info,
//     'word'  => optional word under the caption (default from STEPBAR_WORDS),
//     'body'  => optional HTML for the detail box (trusted — the caller escapes),
//     'panel_class' => optional extra class on the detail box ]
// $opts: 'id' (DOM id prefix), 'aria' (label), 'select' (index; default stepbar_pick),
//        'class' (extra class on the wrapper).
function stepbar(array $steps, array $opts = []) {
    $steps = array_values($steps);
    $n = count($steps);
    if ($n === 0) return '';
    static $seq = 0; $seq++;
    $id  = preg_replace('/[^a-z0-9_-]/i', '', (string)($opts['id'] ?? '')) ?: ('sbar' . $seq);
    $sel = array_key_exists('select', $opts) ? (int)$opts['select'] : stepbar_pick($steps);
    $hasBody = false; foreach ($steps as $s) if (trim((string)($s['body'] ?? '')) !== '') $hasBody = true;
    $esc = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES);

    $h  = '<div class="sbar' . (!empty($opts['class']) ? ' ' . $esc($opts['class']) : '') . '" data-sbar id="' . $id . '">';
    $h .= '<div class="sbar-track" style="--n:' . $n . '"' . ($hasBody ? ' role="tablist"' : ' role="list"')
        . ' aria-label="' . $esc($opts['aria'] ?? 'Steps') . '">';
    foreach ($steps as $i => $s) {
        $st   = (string)($s['state'] ?? 'todo');
        if (!isset(STEPBAR_WORDS[$st])) $st = 'todo';
        $prev = $i > 0 ? (string)($steps[$i - 1]['state'] ?? '') : '';
        $cls  = 'sbar-step st-' . $st . ($prev === 'done' ? ' prev-done' : '') . ($i === $sel && $hasBody ? ' sel' : '');
        $dot  = $st === 'done' ? '✓' : ($st === 'blocked' ? '!' : (string)($i + 1));
        $cap  = trim((string)($s['short'] ?? '')) !== '' ? $s['short'] : ($s['label'] ?? '');
        $word = $s['word'] ?? STEPBAR_WORDS[$st];
        $inner = '<span class="sbar-dot" aria-hidden="true">' . $esc($dot) . '</span>'
               . '<span class="sbar-cap">' . $esc($cap) . '</span>'
               . '<span class="sbar-st">' . $esc($word) . '</span>'
               . '<span class="sbar-sr"> — ' . $esc($s['label'] ?? $cap) . ', step ' . ($i + 1) . ' of ' . $n . ', ' . $esc($word) . '</span>';
        if ($hasBody) {
            $h .= '<button type="button" class="' . $cls . '" role="tab" id="' . $id . '-t' . $i . '" aria-controls="' . $id . '-p' . $i . '"'
                . ' aria-selected="' . ($i === $sel ? 'true' : 'false') . '" tabindex="' . ($i === max(0, $sel) ? '0' : '-1') . '"'
                . ' data-sbar-i="' . $i . '" title="' . $esc($s['label'] ?? $cap) . '">' . $inner . '</button>';
        } else {
            $h .= '<span class="' . $cls . '" role="listitem" title="' . $esc($s['label'] ?? $cap) . '">' . $inner . '</span>';
        }
    }
    $h .= '</div>';
    if ($hasBody) {
        foreach ($steps as $i => $s) {
            $st = (string)($s['state'] ?? 'todo'); if (!isset(STEPBAR_WORDS[$st])) $st = 'todo';
            $h .= '<div class="sbar-panel st-' . $st . (!empty($s['panel_class']) ? ' ' . $esc($s['panel_class']) : '') . '" role="tabpanel"'
                . ' id="' . $id . '-p' . $i . '" aria-labelledby="' . $id . '-t' . $i . '"' . ($i === $sel ? '' : ' hidden') . '>'
                . '<div class="sbar-of">Step ' . ($i + 1) . ' of ' . $n . '</div>'
                . '<div class="sbar-body">' . (string)($s['body'] ?? '') . '</div></div>';
        }
    }
    return $h . '</div>';
}
