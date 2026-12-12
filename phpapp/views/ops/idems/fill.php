<?php
  // Fill the report body from the designed form schema.
  $bySection = [];
  foreach ($fields as $f) $bySection[(int)$f['section_id']][] = $f;
  $filesByField = [];
  foreach ($files as $fl) $filesByField[$fl['field_key']][] = $fl;

  $condAttr = function($f) {
    if (!$f['cond_field'] || !$f['cond_op']) return '';
    return ' data-cond="'.e($f['cond_field']).'" data-cond-op="'.e($f['cond_op']).'" data-cond-val="'.e($f['cond_val']).'"';
  };

  $sugg = $sugg ?? [];
  $auto = $auto ?? [];
  // RPT-07 — the box that "✨ Write it up" fills: the inspection write-up paragraph, on a form
  // that has a scope / QAP table to write it from (or typed points in the box itself).
  $writeupKey = '';
  $hasTable = false; foreach ($fields as $f) if (($f['ftype'] ?? '') === 'table') { $hasTable = true; break; }
  foreach ($fields as $f) if (($f['ftype'] ?? '') === 'textarea' && preg_match('/inspection carried out|observation|work carried out|work done/i', (string)$f['label'])) { $writeupKey = $f['fkey']; break; }
  if (!$hasTable) $writeupKey = '';
  $renderField = function($f) use ($data, $filesByField, $condAttr, $sugg, $auto, $doc, $writeupKey) {
    $k = $f['fkey']; $val = $data[$k] ?? '';
    $span = (int)$f['col_span'] === 2 ? ' ff-wide' : '';
    $req = $f['required'] ? ' <span style="color:var(--bad)">*</span>' : '';
    $autoTag = isset($auto[$k]) ? ' <span class="pill p-ok" style="padding:0 5px;font-size:10px" title="Filled in from the inspection call — change it if needed">auto</span>' : '';
    $reqAttr = $f['required'] ? ' data-req="1"' : '';
    if ($f['ftype'] === 'heading') { echo '<h3 class="tab-sub" style="grid-column:1/-1"'.$condAttr($f).'>'.e($f['label']).'</h3>'; return; }
    if ($f['ftype'] === 'note')    { echo '<p class="muted" style="grid-column:1/-1"'.$condAttr($f).'>'.e($f['label'] ?: $f['help']).'</p>'; return; }
    if ($f['ftype'] === 'richtext') {
      // A fixed disclaimer / standing instruction — printed on the report, shown
      // read-only here so the inspector reads it in context (no field to fill).
      echo '<div class="rt-static" style="grid-column:1/-1;border-left:3px solid var(--line);padding:4px 0 4px 10px;margin:2px 0"'.$condAttr($f).'>';
      if (trim((string)$f['label']) !== '') echo '<div style="font-weight:600;font-size:12.5px;margin-bottom:2px">'.e($f['label']).'</div>';
      foreach (preg_split('/\r?\n/', (string)($f['options'] ?? '')) as $ln) {
        if (trim($ln)==='') { echo '<div style="height:6px"></div>'; continue; }
        echo '<p class="muted" style="margin:0 0 3px;font-size:12px;line-height:1.4">'.e($ln).'</p>';
      }
      echo '</div>'; return;
    }
    echo '<div class="ff'.$span.'" id="fw-'.e($k).'" data-fieldwrap="'.e($k).'"'.$condAttr($f).'>';
    echo '<label>'.e($f['label']).$req.$autoTag.'</label>';
    $opts = idems_field_options($f, $doc);
    switch ($f['ftype']) {
      case 'textarea':
        $aiOn = function_exists('ai_enabled') && ai_enabled();
        echo '<textarea class="form-control ta-improve" id="ta_'.e($k).'" name="f['.e($k).']" data-key="'.e($k).'"'.$reqAttr.' rows="3" placeholder="'.e($f['placeholder']).'">'.e(is_array($val)?'':$val).'</textarea>';
        echo '<div class="ta-tools" style="margin-top:4px;display:flex;gap:6px;flex-wrap:wrap;align-items:center">';
        if ($k === $writeupKey) {
          echo '<button type="button" class="btn small" onclick="idemsWriteup(\''.e($k).'\',this)" title="Writes this paragraph from the scope / QAP rows above — or from the points you typed here, one per line. Read it and change anything before saving.">✨ Write it up from the QAP points'.($aiOn ? ' (AI)' : '').'</button>';
          echo '<button type="button" class="btn small secondary" id="wu_undo_'.e($k).'" style="display:none" onclick="idemsWriteupUndo(\''.e($k).'\')">↶ Undo</button>';
        }
        echo '<button type="button" class="btn small secondary dict-btn" onclick="idemsDictate(\''.e($k).'\',this)" style="display:none">🎤 Dictate</button>';
        if ($aiOn) echo '<button type="button" class="btn small secondary" onclick="idemsPolish(\''.e($k).'\',this)" title="Turn a rough or regional-language dictation into clear report English — nothing is invented or removed">✨ Polish / translate</button>';
        echo '<button type="button" class="btn small secondary" onclick="idemsImprove(\''.e($k).'\')">✒️ Improve wording</button>';
        echo '<span class="muted" style="font-size:11px">type or dictate — shorthand like “dimension ok” is fine</span>';
        echo '</div>';
        break;
      case 'number': case 'text': case 'date': case 'time': case 'qr':
        $t = $f['ftype']==='number'?'number':($f['ftype']==='date'?'date':($f['ftype']==='time'?'time':'text'));
        echo '<input class="form-control" type="'.$t.'" name="f['.e($k).']" data-key="'.e($k).'"'.$reqAttr.' value="'.e(is_array($val)?'':$val).'" placeholder="'.e($f['placeholder']).'">'; break;
      case 'instrument':
        // Master instruments as suggestions AND free typing (datalist): lab / NDT /
        // calibration pick a calibrated instrument; site inspectors type their own.
        $dl = 'instlist_'.preg_replace('/[^A-Za-z0-9_]/','',$k);
        echo '<input class="form-control" list="'.$dl.'" name="f['.e($k).']" data-key="'.e($k).'"'.$reqAttr.' value="'.e(is_array($val)?'':$val).'" placeholder="'.e($f['placeholder'] ?: 'Pick a calibrated instrument, or type one used on site').'">';
        echo '<datalist id="'.$dl.'">';
        if (function_exists('equipment_all')) foreach (equipment_all() as $eq) {
            $lbl = trim(($eq['name'] ?? '').($eq['serial_no'] ? ' — '.$eq['serial_no'] : '').($eq['code'] ? ' ['.$eq['code'].']' : ''));
            if ($lbl !== '') echo '<option value="'.e($lbl).'">';
        }
        echo '</datalist>';
        echo '<small class="muted">From the equipment master (calibrated), or type an instrument used at site.</small>'; break;
      case 'calc':
        echo '<input class="form-control" type="text" name="f['.e($k).']" data-key="'.e($k).'" data-calc="'.e($f['calc_expr']).'" value="'.e(is_array($val)?'':$val).'" readonly style="background:var(--soft)">'; break;
      case 'checkbox':
        echo '<label class="chk"><input type="checkbox" name="f['.e($k).']" data-key="'.e($k).'" value="1" '.(($val==='1'||$val===1||$val==='Yes')?'checked':'').'> Yes</label>'; break;
      case 'yesno':
        echo '<div class="chip-row" data-key="'.e($k).'">';
        foreach (['Yes','No','N/A'] as $yn) echo '<label class="chk" style="margin-right:12px"><input type="radio" name="f['.e($k).']" value="'.$yn.'" '.($val===$yn?'checked':'').'> '.$yn.'</label>';
        echo '</div>'; break;
      case 'select': case 'unit':
        echo '<select class="form-control searchable" name="f['.e($k).']" data-key="'.e($k).'"'.$reqAttr.'><option value="">—</option>';
        foreach ($opts as $ok=>$ol) echo '<option value="'.e($ok).'" '.($val===$ok?'selected':'').'>'.e($ol).'</option>';
        echo '</select>'; break;
      case 'radio':
        echo '<div class="chip-row" data-key="'.e($k).'">';
        foreach ($opts as $ok=>$ol) echo '<label class="chk" style="border:1px solid var(--line);padding:4px 8px;border-radius:8px"><input type="radio" name="f['.e($k).']" value="'.e($ok).'" '.($val===$ok?'checked':'').'> '.e($ol).'</label>';
        echo '</div>'; break;
      case 'multiselect':
        echo '<div class="checkgrid" data-key="'.e($k).'">';
        $arr = is_array($val)?$val:[];
        foreach ($opts as $ok=>$ol) echo '<label class="chk"><input type="checkbox" name="f['.e($k).'][]" value="'.e($ok).'" '.(in_array($ok,$arr,true)?'checked':'').'> '.e($ol).'</label>';
        echo '</div>'; break;
      case 'gps':
        echo '<div style="display:flex;gap:6px"><input class="form-control" name="f['.e($k).']" data-key="'.e($k).'" id="gps_'.e($k).'" value="'.e(is_array($val)?'':$val).'" placeholder="lat, long" readonly>';
        echo '<button type="button" class="btn small secondary" onclick="idemsGps(\''.e($k).'\')">📍 Capture</button></div>'; break;
      case 'photo': case 'file':
        if ($f['ftype']==='photo') {
          // Two ways in: take a photo (camera) OR upload from files — both are
          // auto-compressed (browser shrink + server re-encode) without visible
          // quality loss.
          //  RPT-04 (owner, 9 Dec 2026): each photo shows as a thumbnail the moment it is taken,
          //  more photos ADD to it (a second "Take photo" used to replace the first), the location
          //  is asked for as the camera opens, and the message says what happens on Save.
          echo '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">';
          echo '<label class="btn small secondary ph-btn" style="cursor:pointer" data-k="'.e($k).'">📷 Take photo<input type="file" data-photo-for="'.e($k).'" multiple accept="image/*" capture="environment" style="display:none"></label>';
          echo '<label class="btn small secondary ph-btn" style="cursor:pointer" data-k="'.e($k).'">⬆ Upload photo(s)<input type="file" data-photo-for="'.e($k).'" multiple accept="image/*" style="display:none"></label>';
          echo '</div>';
          echo '<input type="file" name="upl['.e($k).'][]" id="acc_'.e($k).'" multiple accept="image/*" style="display:none" tabindex="-1" aria-hidden="true">';
          echo '<div class="ph-new" id="phn_'.e($k).'"></div><div class="ph-msg" id="phm_'.e($k).'" role="status" aria-live="polite"></div>';
          echo '<small class="muted">Each photo is made smaller without losing clarity, and on Save gets a stamp: date &amp; time (server clock), location, '.e(Tl('job')).' and your name.</small>';
        } else {
          echo '<input class="form-control" type="file" name="upl['.e($k).'][]" multiple>';
        }
        echo '<input type="hidden" name="gps['.e($k).']" id="gps_'.e($k).'">';
        if (!empty($filesByField[$k])) { echo '<div class="ev-thumbs" style="display:flex;flex-wrap:wrap;gap:10px;margin-top:8px">'; foreach ($filesByField[$k] as $fl) {
          if (strpos($fl['mime'],'image/')===0) {
            echo '<div style="width:120px"><a href="/report-file?id='.(int)$fl['id'].'" target="_blank"><img src="/report-file?id='.(int)$fl['id'].'" class="ev-th" style="width:120px;height:90px;object-fit:cover;border-radius:6px"></a>';
            echo '<input class="form-control" name="cap['.(int)$fl['id'].']" value="'.e($fl['caption'] ?? '').'" placeholder="Name / caption" style="font-size:12px;margin-top:3px;padding:3px 6px"></div>';
          } else echo '<a class="pill p-info" href="/report-file?id='.(int)$fl['id'].'" target="_blank">📎 '.e($fl['file_name']).'</a> ';
        } echo '</div><small class="muted">Type a name under each photo — it prints below the photo on the report. Saved when you save the body.</small>'; }
        if ($f['ftype']==='photo') {
          // Photography denied by the client / vendor → statement instead of photos.
          $den = ($data[$k.'__photo_denied'] ?? '')==='1';
          echo '<label class="chk" style="margin-top:8px;display:flex;align-items:center;gap:6px"><input type="checkbox" name="pdenied['.e($k).']" value="1" '.($den?'checked':'').'> Photography was <b>not permitted / denied</b> by the client or vendor</label>';
          echo '<input class="form-control" name="pdenied_note['.e($k).']" value="'.e($data[$k.'__photo_denied_note'] ?? '').'" placeholder="Optional note (who denied, reason)" style="font-size:12px;margin-top:4px">';
        }
        break;
      case 'signature':
        $sig = $filesByField[$k][0] ?? null;
        echo '<div class="sig-wrap"><canvas class="sig-pad" id="sig_'.e($k).'" width="380" height="120" data-key="'.e($k).'"></canvas>';
        echo '<input type="hidden" name="sig['.e($k).']" id="sigv_'.e($k).'">';
        echo '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-top:4px">';
        echo '<button type="button" class="btn small secondary" onclick="idemsSigClear(\''.e($k).'\')">Clear</button>';
        echo '<label class="btn small secondary" style="cursor:pointer;margin:0">⬆ Upload image<input type="file" accept="image/*" style="display:none" onchange="idemsSigUpload(this,\''.e($k).'\')"></label>';
        echo '<span class="muted" style="font-size:11px">Draw above, or upload a PNG/JPG of the signature.</span>';
        if ($sig) echo '<span class="muted">· saved — sign/upload again to replace</span>';
        echo '</div></div>'; break;
      case 'sigblock':
        // Per-role sign-off (Prepared / Reviewed / Approved). Name & designation
        // auto-fill from the workflow actors; the author can override, and set the
        // date. The on-file signature image is applied automatically at print.
        static $__sbSigs = null;
        if ($__sbSigs === null) $__sbSigs = function_exists('idems_report_signatures') ? idems_report_signatures($doc) : [];
        $rows = idems_sigblock_rows($f, $data, $__sbSigs);
        echo '<div class="sigblock" style="grid-column:1/-1;display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px">';
        foreach ($rows as $r) {
          $role = $r['role']; $b = 'sb['.e($k).']['.e($role).']';
          echo '<div style="border:1px solid var(--line,#ddd);border-radius:8px;padding:10px">';
          echo '<div style="font-weight:600;font-size:12px;margin-bottom:6px">'.e($role).($r['img']?' <span class="pill p-ok" style="font-size:9px;padding:0 4px" title="Signature on file — stamped automatically">signed</span>':'').'</div>';
          // RP-03 (owner, 2 Dec 2026): Reviewed by / Approved by are PICKED from the
          // people allowed to sign them; the designation fills in from the person.
          $sk = function_exists('idems_signoff_kind') ? idems_signoff_kind($role) : '';
          if ($sk !== '') {
            $ppl = idems_signoff_people($sk, $doc);
            echo '<select class="form-control sb-pick" style="margin-bottom:5px" name="'.$b.'[name]" data-desig="sbd-'.e(md5($k.$role)).'">';
            echo '<option value="">— pick who ' . ($sk === 'approve' ? 'approves' : 'reviews') . ' —</option>';
            if ($r['name'] !== '' && !isset($ppl[$r['name']])) echo '<option value="'.e($r['name']).'" data-d="'.e($r['desig']).'" selected>'.e($r['name']).' (as saved)</option>';
            foreach ($ppl as $pn => $pd) echo '<option value="'.e($pn).'" data-d="'.e($pd).'"'.($r['name'] === $pn ? ' selected' : '').'>'.e($pn).($pd !== '' ? ' — '.e($pd) : '').'</option>';
            echo '</select>';
            if (!$ppl) echo '<small class="muted" style="display:block;margin-bottom:5px">Nobody has the report review right yet — Admin → Users → give it to the people who review and approve reports.</small>';
            echo '<input class="form-control" style="margin-bottom:5px" id="sbd-'.e(md5($k.$role)).'" name="'.$b.'[desig]" placeholder="Designation" value="'.e($r['desig']).'" readonly>';
          } else {
            echo '<input class="form-control" style="margin-bottom:5px" name="'.$b.'[name]" placeholder="Name" value="'.e($r['name']).'">';
            echo '<input class="form-control" style="margin-bottom:5px" name="'.$b.'[desig]" placeholder="Designation" value="'.e($r['desig']).'">';
          }
          echo '<input class="form-control" type="date" name="'.$b.'[date]" value="'.e($r['date']).'">';
          echo '</div>';
        }
        echo '</div>';
        echo '<script>document.querySelectorAll(".sb-pick").forEach(function(s){if(s.dataset.w)return;s.dataset.w=1;s.addEventListener("change",function(){var o=s.options[s.selectedIndex],d=document.getElementById(s.dataset.desig);if(d)d.value=o?(o.getAttribute("data-d")||""):"";});});</script>';
        break;
      case 'table':
        // Each column carries its own data type — a dropdown, number, date or
        // free text — so a "Result" column can be a Accepted/Rejected/Hold pick.
        $cdefs = idems_table_col_defs($f); $rows = is_array($val)?$val:[];
        echo '<div class="rep-table" data-key="'.e($k).'"><table class="dt"><thead><tr>';
        foreach ($cdefs as $ck=>$d) echo '<th>'.e($d['label']).'</th>'; echo '<th></th></tr></thead><tbody>';
        $cellInput = function($ck,$d,$cur,$ri) use ($k,$doc){
            // CRITICAL: every cell in one visual row must share ONE row index, else
            // PHP's bare tbl[key][] makes each cell its own row (a 12-column line
            // ends up as 12 one-cell rows). So the index is explicit per row.
            $name = 'tbl['.e($k).']['.e((string)$ri).']['.e($ck).']';
            $lblAttr = ' data-collabel="'.e(strtolower((string)$d['label'])).'"';
            if ($d['type']==='select') {
                // A column's options can be a single token pointing at a live
                // source (call:po_items), an editable master (lookup:inspection_disposition),
                // or the equipment register (equip:instruments) — which also auto-fills
                // the calibration columns in the same row.
                $opts = $d['options']; $isEquip = false;
                if (count($opts)===1 && (strpos((string)$opts[0],'call:')===0 || strpos((string)$opts[0],'lookup:')===0 || strpos((string)$opts[0],'equip:')===0)) {
                    $isEquip = strpos((string)$opts[0],'equip:')===0;
                    $opts = idems_col_options($doc, (string)$opts[0]);
                }
                if ($isEquip) {
                    // Instruments: BOTH options available — pick a registered
                    // instrument from the master (which auto-fills its calibration)
                    // OR just type one in. A free-text box with the register as
                    // suggestions (works even when the register is empty).
                    static $eqDlDone = false;
                    $h = '<input class="form-control equip-pick" list="equip_dl" name="'.$name.'"'.$lblAttr.' data-equip="1" value="'.e((string)$cur).'" placeholder="Pick from register or type…">';
                    if (!$eqDlDone) { $eqDlDone = true; $h .= '<datalist id="equip_dl">'; foreach ($opts as $o) $h .= '<option value="'.e($o).'">'; $h .= '</datalist>'; }
                    return $h;
                }
                $h = '<select class="form-control" name="'.$name.'"'.$lblAttr.'><option value=""></option>';
                foreach ($opts as $o) $h .= '<option value="'.e($o).'" '.((string)$cur===(string)$o?'selected':'').'>'.e($o).'</option>';
                return $h.'</select>';
            }
            if ($d['type']==='textarea') return '<textarea class="form-control" rows="1" name="'.$name.'"'.$lblAttr.'>'.e($cur).'</textarea>';
            $t = in_array($d['type'],['number','date'],true) ? $d['type'] : 'text';
            return '<input class="form-control" type="'.$t.'" name="'.$name.'"'.$lblAttr.' value="'.e($cur).'">';
        };
        $render_row = function($r,$ri) use ($cdefs,$cellInput){ echo '<tr>'; foreach ($cdefs as $ck=>$d) echo '<td>'.$cellInput($ck,$d,$r[$ck]??'',$ri).'</td>'; echo '<td><button type="button" class="btn small secondary" onclick="this.closest(\'tr\').remove()">✕</button></td></tr>'; };
        $ri = 0;
        if ($rows) { foreach ($rows as $r) { $render_row((array)$r, $ri); $ri++; } } else $render_row([], 0);
        echo '</tbody></table><button type="button" class="btn small secondary" onclick="idemsAddRow(this)">+ Add row</button>';
        // template row uses a placeholder index that idemsAddRow() replaces with a
        // fresh unique one, so each added row groups its own cells together.
        echo '<template>'; $render_row([], '__ROW__'); echo '</template></div>'; break;
      default:
        echo '<input class="form-control" name="f['.e($k).']" data-key="'.e($k).'" value="'.e(is_array($val)?'':$val).'">';
    }
    if ($f['help']) echo '<small class="muted">'.e($f['help']).'</small>';
    // ---- learned suggestions: what your team usually writes here (click to use) ----
    if (!empty($sugg[$k]) && in_array($f['ftype'], ['text','textarea'], true)) {
      echo '<div class="lrn-row"><span class="lrn-lab">Used before:</span>';
      foreach ($sugg[$k] as $s) {
        echo '<button type="button" class="lrn" data-target="'.e($k).'" data-text="'.e($s['text_value']).'" title="'.e($s['text_value']).'">'
           . e(mb_strimwidth($s['text_value'], 0, 46, '…')) . ' <span class="lrn-n">×'.(int)$s['uses'].'</span></button>';
      }
      echo '</div>';
    }
    echo '</div>';
  };
?>
<div class="master-head"><div><h1>Fill <?= e(Tl('report')) ?> <?= e($doc['irn']) ?></h1>
  <p class="sub" style="margin:2px 0 0"><?= e($doc['title'] ?: $doc['type_code']) ?></p></div>
  <div style="display:flex;gap:6px;flex-wrap:wrap">
    <a class="btn secondary" href="/document-edit?id=<?= (int)$doc['id'] ?>" title="Client, vendor, PO, applicable standards, result &amp; release status">✎ Edit details</a>
    <a class="btn secondary" href="/my-signature" target="_blank" title="Draw or upload your signature — it is added to reports you sign automatically">✍️ My signature</a>
    <a class="btn secondary" href="<?= e(nav_back($cur)) ?>">← <?= e(nav_back_label($cur)) ?></a>
  </div>
</div>
<div class="panel" style="margin-bottom:12px;border-left:3px solid var(--brand);background:var(--soft);font-size:12.5px;padding:8px 12px">
  Header details — <b>Client, Vendor, PO, Applicable standards, Result &amp; Release status</b> — are on <a href="/document-edit?id=<?= (int)$doc['id'] ?>">✎ Edit details</a>. Your signature (draw or upload) is set once on <a href="/my-signature" target="_blank">My signature</a> and applied automatically.
</div>

<?php // Voice dictation bar — revealed by JS only where the browser supports speech
      // input. Dictate in your own language on any paragraph field, then Polish /
      // translate turns it into report English. ?>
<div id="dictBar" class="panel" style="display:none;margin-bottom:12px;padding:8px 12px;font-size:12.5px;gap:8px;flex-wrap:wrap;align-items:center">
  🎤 <b>Dictation</b> — speak instead of typing on any paragraph field. Language:
  <select id="dictLang" class="form-control" style="max-width:210px;display:inline-block;width:auto">
    <option value="en-IN">English (India)</option>
    <option value="en-US">English (US/UK)</option>
    <option value="hi-IN">हिन्दी — Hindi</option>
    <option value="gu-IN">ગુજરાતી — Gujarati</option>
    <option value="mr-IN">मराठी — Marathi</option>
    <option value="ta-IN">தமிழ் — Tamil</option>
    <option value="te-IN">తెలుగు — Telugu</option>
    <option value="bn-IN">বাংলা — Bengali</option>
    <option value="kn-IN">ಕನ್ನಡ — Kannada</option>
    <option value="ml-IN">മലയാളം — Malayalam</option>
    <option value="pa-IN">ਪੰਜਾਬੀ — Punjabi</option>
  </select>
  <span class="muted">Speak in your language, then <b>✨ Polish / translate</b> turns it into clear report English.</span>
</div>

<?php // Where the report stands + the approval trail + Submit — all on this screen,
      // so the inspector no longer bounces to another page to see or move it (T13).
  $st = (string)($doc['status'] ?? 'DRAFT');
  $stLabel = lk_options_or('report_status', IDEMS_STATUS)[$st] ?? $st;
  $canSubmit = in_array($st, ['DRAFT', 'REJECTED'], true) && (function_exists('idems_can_edit_doc') ? idems_can_edit_doc($doc) : true)
      && (function_exists('idems_can_submit_doc') ? idems_can_submit_doc($doc) : true);
  $approvals = $approvals ?? []; $curStep = $curStep ?? null;
  $stepPill = fn($a) => ($a['status'] ?? '') === 'APPROVED' ? 'p-ok'
      : (($a['status'] ?? '') === 'REJECTED' ? 'p-bad'
      : (($curStep && (int)$curStep['id'] === (int)$a['id']) ? 'p-info' : 'p-mut')); ?>
<div class="panel" style="margin-bottom:14px;display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between">
  <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
    <span class="pill <?= idems_status_pill($st) ?>"><?= e($stLabel) ?></span>
    <?php if (!empty($doc['submitted_at'])): ?><span class="muted" style="font-size:12px">Submitted <?= e(substr((string)$doc['submitted_at'], 0, 10)) ?></span><?php endif; ?>
    <?php if ($curStep): $cn = trim(((string)($curStep['first_name'] ?? '')).' '.((string)($curStep['last_name'] ?? ''))) ?: ($curStep['username'] ?? ''); ?>
      <span class="muted" style="font-size:12px">· with <b><?= e($cn ?: 'the approver') ?></b> now</span><?php endif; ?>
  </div>
  <?php if ($canSubmit && $fields): ?>
    <?php // RPT-09 (owner, 9 Dec 2026): one press SAVES what is on the screen — the Reviewed by /
          // Approved by picks included — and then submits. It used to be a separate form, so
          // picks made but not saved were dropped and the report went to the pre-filled approver. ?>
    <button class="btn" type="submit" form="fillform" name="_then_submit" value="1" onclick="return confirm('Save and submit this <?= e(Tl('report')) ?> for approval? Any empty fields are recorded as NA.');">Save &amp; submit for approval →</button>
  <?php elseif ($canSubmit): ?>
    <form method="post" action="/document-submit?id=<?= (int)$doc['id'] ?>" onsubmit="return confirm('Submit this <?= e(Tl('report')) ?> for approval? Any empty fields are recorded as NA.');" style="margin:0">
      <button class="btn" type="submit">Submit for approval →</button>
    </form>
  <?php endif; ?>
</div>
<?php if ($approvals): ?>
<div class="panel" style="margin-bottom:14px">
  <div class="ctitle" style="margin-top:0"><h3>Approval trail</h3></div>
  <div style="display:flex;flex-wrap:wrap;gap:8px">
    <?php foreach ($approvals as $a):
      $nm = trim(((string)($a['first_name'] ?? '')).' '.((string)($a['last_name'] ?? ''))) ?: ((string)($a['username'] ?? '') ?: ('Level '.(int)($a['level'] ?? 0)));
      $when = trim((string)($a['acted_at'] ?? '')); ?>
      <div style="border:1px solid var(--line);border-radius:9px;padding:8px 12px;min-width:150px">
        <div class="muted" style="font-size:10.5px;text-transform:uppercase;letter-spacing:.04em">Level <?= (int)($a['level'] ?? 0) ?><?= $a['approver_role'] ? ' · '.e($a['approver_role']) : '' ?></div>
        <div style="font-weight:650;font-size:13.5px"><?= e($nm) ?></div>
        <span class="pill <?= $stepPill($a) ?>" style="font-size:10.5px"><?= e(ucfirst(strtolower((string)($a['status'] ?? 'pending')))) ?></span>
        <?php if ($when): ?><span class="muted" style="font-size:11px"> · <?= e(substr($when, 0, 10)) ?></span><?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<?php if ($auto): ?>
<div class="panel" style="border:1px solid var(--ok);background:color-mix(in srgb,var(--ok) 6%,transparent)">
  <b style="color:var(--ok)">✓ <?= count($auto) ?> field(s) filled in for you</b>
  <span class="muted">— taken from the <?= e(Tl('call')) ?>, the <?= e(Tl('job')) ?> and this report's details. They are marked <span class="pill p-ok" style="padding:0 5px;font-size:10px">auto</span>; change any of them if the site differs.</span>
</div>
<?php endif; ?>

<?php // §R1-D — the QAP(s) for this job, so the inspector can read them while
      // writing the report without leaving the screen. Read-only here. ?>
<?php $qaps = $qaps ?? [];
      // The QAP-autofill targets on this report type: the inspection-scope table
      // and the PO / items table. The button shows if either exists.
      $scopeField = function_exists('idems_scope_target_field') ? idems_scope_target_field((int)$doc['report_type_id']) : null;
      $itemsField = function_exists('idems_items_target_field') ? idems_items_target_field((int)$doc['report_type_id']) : null;
      $autoTarget = $scopeField || $itemsField;
      $aiOn = function_exists('ai_enabled') && ai_enabled();
      // V67 (owner, 8 Dec 2026: "there is no such button to prefill the QAP in report") — the
      // panel now always shows on a report with a scope / items table, with an Upload box, so
      // the QAP is attached and read from HERE (no trip to the job page).
      $qapUpload = $autoTarget && !empty($doc['job_id']) && function_exists('job_qap_can') && (job_qap_can() || (function_exists('job_owned_by_me') && job_owned_by_me((int)$doc['job_id'])));
      if ($qaps || $qapUpload): ?>
<div class="panel" style="border-left:3px solid var(--brand);background:var(--soft);margin-bottom:14px">
  <div class="ctitle" style="margin-top:0" id="qap-panel"><h3 style="margin:0">📋 QAP for this <?= e(Tl('job')) ?> <span class="muted">(<?= count($qaps) ?>)</span></h3></div>
  <?php if ($qapUpload): ?>
  <form method="post" action="/job-qap-upload" enctype="multipart/form-data" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:4px 0 10px">
    <input type="hidden" name="job_id" value="<?= (int)$doc['job_id'] ?>">
    <input type="hidden" name="report_id" value="<?= (int)$doc['id'] ?>">
    <input class="form-control" type="file" name="qap[]" required accept=".xlsx,.csv,.pdf,.docx,.txt,application/pdf" style="max-width:320px">
    <input class="form-control" name="note" placeholder="Rev. (optional) e.g. R0" style="width:140px">
    <button class="btn" type="submit">⬆ Upload QAP &amp; fill the activities</button>
    <span class="muted" style="font-size:11.5px;flex-basis:100%">An <b>Excel (.xlsx) or CSV</b> QAP fills clause, sub-clause, activity, quantum of check and inspection type (W / H / R) straight from its columns — no AI needed. A PDF fills the numbered clauses<?= $aiOn ? ' (AI reads the rest)' : ' (switch AI on to read more of a PDF)' ?>.</span>
  </form>
  <?php endif; ?>
  <p class="sub" style="margin:2px 0 8px">Open the Quality Assurance Plan while you write — the method, acceptance criteria and hold points to inspect against.<?php if ($autoTarget): ?> Or let the app read the report out of it for you.<?php endif; ?></p>
  <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
    <?php foreach ($qaps as $q): ?>
      <span style="display:inline-flex;gap:4px;align-items:center;border:1px solid var(--line);border-radius:9px;padding:3px 4px 3px 8px;background:var(--card)">
        <a href="/job-qap?id=<?= (int)$q['id'] ?>" target="_blank" rel="noopener" title="<?= e($q['note'] ?: '') ?>" style="text-decoration:none">📄 <?= e($q['po_line'] ? $q['po_line'].' — ' : '') ?><?= e($q['file_name'] ?: 'QAP') ?></a>
        <?php if ($autoTarget):
              // Field #27 (stage c) — if the scope table already has rows, a fresh QAP
              // OVERWRITES them (a revised QAP / added item on the inspection day). That
              // is destructive to the typed scope, so it is only done after an explicit
              // pop-up confirmation, and it sends overwrite=1. Hold/witness points are
              // kept regardless (they live on hw_points, not in the scope table). An empty
              // scope just fills (append), with the lighter confirmation. ?>
          <?php $scopeHasRows = $scopeField && !empty($data[$scopeField['fkey']] ?? null) && is_array($data[$scopeField['fkey']]); ?>
          <form method="post" action="/document-scope-from-qap?id=<?= (int)$doc['id'] ?>" style="margin:0"
                onsubmit="return confirm(<?= $scopeHasRows
                    ? "'⚠ This will OVERWRITE the current inspection scope with the scope read from this (revised) QAP. Your hold / witness points are KEPT. This cannot be undone — continue?'"
                    : "'Read the inspection scope (and items, where available) from this QAP and add them to the report? You can edit or remove any row afterwards.'" ?>);">
            <input type="hidden" name="id" value="<?= (int)$doc['id'] ?>">
            <input type="hidden" name="qap_id" value="<?= (int)$q['id'] ?>">
            <?php if ($scopeHasRows): ?><input type="hidden" name="overwrite" value="1"><?php endif; ?>
            <button class="btn small<?= $scopeHasRows ? ' secondary' : '' ?>" type="submit" title="<?= $scopeHasRows ? 'Replace the current scope with a revised QAP (hold points kept)' : ($aiOn ? 'AI reads the QAP and fills the scope (and items) tables' : 'Reads the numbered clauses from the QAP into the scope table') ?>"><?= $scopeHasRows ? '♻️ Overwrite scope from revised QAP' : '✨ Auto-fill from QAP' ?></button>
          </form>
        <?php endif; ?>
      </span>
    <?php endforeach; ?>
  </div>
  <?php if ($autoTarget): ?>
    <p class="muted" style="font-size:11.5px;margin:8px 2px 0">
      “Auto-fill from QAP” fills
      <?php if ($scopeField): ?>the <b><?= e($scopeField['label'] ?: 'inspection scope') ?></b> table (clause, activity, quantum, inspection type)<?php endif; ?>
      <?php if ($scopeField && $itemsField): ?> and <?php endif; ?>
      <?php if ($itemsField): ?>the <b><?= e($itemsField['label'] ?: 'items') ?></b> table<?php endif; ?>
      — so you only add the observations.
      <?php if ($itemsField): ?>Items come straight from the linked purchase order when there is one (no AI needed).<?php endif; ?>
      <?php if ($aiOn): ?>Scope uses your configured AI once per QAP, then reuses it for free next time.
      <?php else: ?><a href="/ai-settings">Enable an AI provider</a> for richer extraction; without it, only the numbered clauses are read.<?php endif; ?>
    </p>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if (!$fields): ?>
  <div class="panel"><p class="muted">No form has been designed for this report type yet. An administrator can design it under <a href="/report-builder?type=<?= (int)$doc['report_type_id'] ?>">Form builder</a>.</p></div>
<?php else: ?>
<?php // RPT-05 (owner, 9 Dec 2026): arriving from "Fix →" / "Show me everything missing", every
      // missing field is marked red and the page scrolls to the first; a mark clears once filled. ?>
<div class="msg-error fill-miss-banner" id="fill-miss-banner" hidden style="margin-bottom:12px"></div>
<style>
.ph-new{display:flex;flex-wrap:wrap;gap:8px;margin-top:8px}
.ph-item{position:relative;width:96px}
.ph-item img{width:96px;height:72px;object-fit:cover;border-radius:6px;border:2px solid var(--ok,#15803d);display:block}
.ph-item small{display:block;font-size:10.5px;color:var(--muted,#64748b);text-align:center}
.ph-rm{position:absolute;top:-6px;right:-6px;width:22px;height:22px;border-radius:50%;border:0;background:var(--bad,#b91c1c);color:#fff;font-size:12px;line-height:22px;padding:0;cursor:pointer}
.ph-msg{font-size:12.5px;margin-top:4px}
.ph-msg.on{color:var(--ok,#15803d);font-weight:600}
.fill-missing{outline:2px solid var(--bad,#b91c1c);outline-offset:4px;border-radius:8px;background:color-mix(in srgb,var(--bad,#b91c1c) 6%,transparent)}
.fill-missing > label::after{content:" — missing";color:var(--bad,#b91c1c);font-weight:700}
</style>
<script>document.addEventListener('DOMContentLoaded', function(){
  var m = new URLSearchParams(location.search).get('missing'); if (!m) return;
  var keys = m.split(',').filter(Boolean), found = [];
  keys.forEach(function(k){ var w = document.querySelector('[data-fieldwrap="' + (window.CSS && CSS.escape ? CSS.escape(k) : k) + '"]'); if (w) { var dt = w.closest('details'); if (dt) dt.open = true; w.classList.add('fill-missing'); found.push(w); } });
  if (!found.length) return;
  var b = document.getElementById('fill-miss-banner');
  if (b) { b.hidden = false; b.textContent = found.length + (found.length === 1 ? ' thing is' : ' things are') + ' missing — marked in red below. Fill ' + (found.length === 1 ? 'it' : 'them') + ', then Save & submit.'; }
  found.forEach(function(w){ w.addEventListener('input', function(){ w.classList.remove('fill-missing'); }, { once: true }); w.addEventListener('change', function(){ w.classList.remove('fill-missing'); }, { once: true }); });
  setTimeout(function(){ found[0].scrollIntoView({ behavior: 'smooth', block: 'center' }); }, 150);
});</script>
<?php // V67 (owner, 10 Dec 2026: "error proof, less work, fast and prompt") — the whole report in
      // four steps, then ONE button writes the boxes and suggests the result.
      $ezT = function_exists('idems_easy_tables') ? idems_easy_tables($fields) : ['items' => null, 'scope' => null, 'instruments' => null];
      $ezB = function_exists('idems_easy_text_boxes') ? idems_easy_text_boxes($fields) : [];
      $ezPhoto = ''; foreach ($fields as $f) if (($f['ftype'] ?? '') === 'photo') { $ezPhoto = $f['fkey']; break; }
      $ezCan = ($ezT['scope'] || $ezT['items']) && array_filter($ezB);
      if ($ezCan):
        $ezRes = lk_options_or('inspection_result', IDEMS_RESULTS); ?>
<style>#ez-steps [hidden]{display:none!important}</style>
<div class="panel ez-steps" id="ez-steps">
  <div class="ez-row">
    <a class="ez-step" href="/document-edit?id=<?= (int)$doc['id'] ?>"><b>1</b><span>Header<small>filled from the <?= e(Tl('job')) ?> ✓</small></span></a>
    <?php if ($ezT['items']): ?><a class="ez-step" href="#fw-<?= e($ezT['items']['fkey']) ?>"><b>2</b><span>Items<small>type Offered · Passed · Rejected · Hold</small></span></a><?php endif; ?>
    <?php if ($ezT['scope']): ?><a class="ez-step" href="#<?= $qapUpload || $qaps ? 'qap-panel' : 'fw-' . e($ezT['scope']['fkey']) ?>"><b>3</b><span>Activities<small>upload QAP · mark Done / Pending / Hold · observation</small></span></a><?php endif; ?>
    <a class="ez-step" href="#<?= $ezPhoto ? 'fw-' . e($ezPhoto) : ($ezT['instruments'] ? 'fw-' . e($ezT['instruments']['fkey']) : 'fillform') ?>"><b>4</b><span>Photos &amp; instruments<small>pick from the register</small></span></a>
  </div>
  <div class="ez-go">
    <button type="button" class="btn" id="ez-prepare" onclick="idemsPrepare(this)">✨ Prepare report</button>
    <span class="muted" style="font-size:12px">Writes <?= e(implode(', ', array_filter([$ezB['writeup'] ? 'the inspection write-up' : '', $ezB['holds'] ? 'current hold points / deviations' : '', $ezB['prev'] ? 'status of previous hold points' : '', $ezB['conclusion'] ? 'the conclusion' : '']))) ?> from your rows, and suggests the result. Read it, change anything, then Save.</span>
    <span id="ez-result" hidden style="display:inline-flex;gap:6px;align-items:center">Result:
      <select class="form-control" name="_easy_result" form="fillform" id="ez-result-pick" style="width:auto" disabled>
        <?php foreach ($ezRes as $rk => $rl): ?><option value="<?= e($rk) ?>"><?= e($rl) ?></option><?php endforeach; ?>
      </select></span>
    <button type="button" class="btn small secondary" id="ez-undo" hidden onclick="idemsPrepareUndo()">↶ Undo</button>
  </div>
  <div class="muted" id="ez-note" style="font-size:12px;margin-top:6px"></div>
</div>
<style>
.ez-steps{margin-bottom:14px}
.ez-row{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:8px}
.ez-step{display:flex;gap:10px;align-items:flex-start;border:1px solid var(--line);border-radius:10px;padding:9px 11px;text-decoration:none;color:var(--ink);background:var(--card)}
.ez-step:hover{border-color:var(--brand,#2563eb)}
.ez-step b{flex:none;width:24px;height:24px;border-radius:50%;background:var(--brand,#2563eb);color:#fff;display:grid;place-items:center;font-size:12.5px}
.ez-step span{display:flex;flex-direction:column;font-weight:650;font-size:13.5px;min-width:0}
.ez-step small{font-weight:400;color:var(--muted,#64748b);font-size:11.5px}
.ez-go{display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-top:10px}
</style>
<script>
(function(){
  var undo = null;
  function rowsOf(t){
    var out = []; if (!t) return out;
    t.querySelectorAll('tbody tr').forEach(function(tr){
      var r = {}, any = false;
      tr.querySelectorAll('[data-collabel]').forEach(function(el){ var v = (el.value || '').trim(); if (v) any = true; r[el.getAttribute('data-collabel')] = v; });
      if (any) out.push(r);
    });
    return out;
  }
  window.idemsPrepare = function(btn){
    var scope = document.querySelector('.rep-table[data-key="<?= e($ezT['scope']['fkey'] ?? '') ?>"]');
    var items = document.querySelector('.rep-table[data-key="<?= e($ezT['items']['fkey'] ?? '') ?>"]');
    var wu = document.getElementById('ta_<?= e($ezB['writeup'] ?? '') ?>');
    var body = new URLSearchParams({ doc: '<?= (int)$doc['id'] ?>', all: '1', rows: JSON.stringify(rowsOf(scope)), items: JSON.stringify(rowsOf(items)), typed: wu ? wu.value : '', _csrf: '<?= e(csrf_token()) ?>' });
    var old = btn.textContent; btn.disabled = true; btn.textContent = 'Preparing…';
    fetch('/document-writeup', {method: 'POST', headers: {'Content-Type': 'application/x-www-form-urlencoded'}, body: body.toString()})
      .then(function(r){ return r.json(); })
      .then(function(d){
        btn.disabled = false; btn.textContent = old;
        if (!d || !d.ok) { alert((d && d.error) || 'Could not prepare the report.'); return; }
        undo = {};
        Object.keys(d.boxes || {}).forEach(function(k){
          var ta = document.getElementById('ta_' + k); if (!ta) return;
          undo[k] = ta.value; ta.value = d.boxes[k];
          ta.rows = Math.min(18, Math.max(3, d.boxes[k].split('\n').length + 1));
          var dt = ta.closest('details'); if (dt) dt.open = true;
          ta.dispatchEvent(new Event('input', {bubbles: true}));
        });
        var pick = document.getElementById('ez-result-pick'), wrap = document.getElementById('ez-result');
        if (pick && d.result) { pick.disabled = false; pick.value = d.result; wrap.hidden = false; }
        document.getElementById('ez-undo').hidden = false;
        var c = d.counts || {};
        document.getElementById('ez-note').textContent = '✓ Prepared from your rows' + (d.mode === 'ai' ? ' (AI)' : '') + ': ' + (c.done || 0) + ' done, ' + ((c.pending || 0) + (c.hold || 0)) + ' pending / on hold, ' + (c.rejected || 0) + ' rejected' + (c.open_points ? ', ' + c.open_points + ' open hold point(s) on this order' : '') + '. Suggested result: ' + (d.result_label || d.result) + ' — change it if needed. Read the boxes below, then Save.' + (d.ai_note ? ' ' + d.ai_note : '');
      })
      .catch(function(){ btn.disabled = false; btn.textContent = old; alert('Could not reach the server — check the connection and try again.'); });
  };
  window.idemsPrepareUndo = function(){
    if (!undo) return;
    Object.keys(undo).forEach(function(k){ var ta = document.getElementById('ta_' + k); if (ta) { ta.value = undo[k]; ta.dispatchEvent(new Event('input', {bubbles: true})); } });
    undo = null;
    var pick = document.getElementById('ez-result-pick'); if (pick) pick.disabled = true;
    document.getElementById('ez-result').hidden = true; document.getElementById('ez-undo').hidden = true;
    document.getElementById('ez-note').textContent = 'Put back as it was.';
  };
})();
</script>
<?php endif; ?>
<form method="post" action="/document-fill?id=<?= (int)$doc['id'] ?>" enctype="multipart/form-data" id="fillform" data-autosave="report-<?= (int)$doc['id'] ?>" class="field-form">
  <?php // V67 item 11 (owner, 10 Dec 2026) — one tick: every activity from every past report of the order, as per the QAP.
    if (in_array(strtoupper((string)($doc['type_code'] ?? '')), ['RN', 'IRN'], true) && function_exists('idems_easy_rn_carry_all')):
      $rnCarryOn = (($data['rn_carry_all'] ?? '') === '1'); ?>
    <div class="panel" id="rn-carry" style="margin-bottom:14px;border:1px solid <?= $rnCarryOn ? 'var(--ok)' : 'var(--line)' ?>">
      <input type="hidden" name="_rn_carry_all" value="0">
      <label style="display:flex;gap:10px;align-items:flex-start;cursor:pointer;margin:0">
        <input type="checkbox" name="_rn_carry_all" value="1" <?= $rnCarryOn ? 'checked' : '' ?> style="margin-top:3px">
        <span><b>Carry forward all activities from all past reports (as per QAP)</b><br>
        <span class="muted" style="font-size:12.5px"><?= $rnCarryOn
          ? 'Done — the activities table below lists every activity of this order with the report it was done in, and the QAP completeness. Untick and save to stop; the table is kept.'
          : 'Tick and save: every activity from every inspection report on this order comes into the activities table, each with its report number and date, and “N of M QAP activities completed” is filled in. Some clients ask for this completeness as per the approved QAP.' ?></span></span>
      </label>
    </div>
  <?php endif; ?>
  <?php foreach ($sections as $s): if (empty($bySection[(int)$s['id']])) continue; ?>
    <div class="panel" style="margin-bottom:14px"<?= $condAttr($s) ?> data-sectionwrap>
      <div class="ctitle" style="margin-top:0"><h3><?= e($s['title']) ?></h3></div>
      <?php if ($s['help']): ?><p class="muted" style="margin:0 0 8px"><?= e($s['help']) ?></p><?php endif; ?>
      <?php
        // RPT-07 — a paragraph box ticked "Hidden by default" in the form designer and still
        // empty folds under "+ More boxes"; one holding text always shows.
        $open = []; $fold = [];
        foreach ($bySection[(int)$s['id']] as $f) {
          $fv = $data[$f['fkey']] ?? '';
          if (($f['ftype'] ?? '') === 'textarea' && !empty($f['hidden']) && empty($f['required']) && trim(is_array($fv) ? '' : (string)$fv) === '') $fold[] = $f; else $open[] = $f;
        }
      ?>
      <div class="form-grid"><?php foreach ($open as $f) $renderField($f); ?></div>
      <?php if ($fold): ?>
        <details class="more-boxes">
          <summary>+ More boxes (<?= count($fold) ?>) — <?= e(implode(' · ', array_map(fn($f) => $f['label'], $fold))) ?> <span class="muted">· only if needed</span></summary>
          <div class="form-grid" style="margin-top:8px"><?php foreach ($fold as $f) $renderField($f); ?></div>
        </details>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
  <?php if (!empty($bySection[0])): ?>
    <div class="panel" style="margin-bottom:14px"><div class="form-grid"><?php foreach ($bySection[0] as $f) $renderField($f); ?></div></div>
  <?php endif; ?>
  <div style="margin-top:8px"><button class="btn" type="submit">Save report body</button>
    <?php if (!empty($canSubmit)): ?><button class="btn" type="submit" name="_then_submit" value="1" style="background:var(--ok,#15803d)" onclick="return confirm('Save and submit this <?= e(Tl('report')) ?> for approval? Any empty fields are recorded as NA.');">Save &amp; submit for approval →</button><?php endif; ?>
    <?php // §R1 — see the report in your uploaded format at any point while writing
          // (save first; it fills your layout with what you've entered so far). ?>
    <?php if (function_exists('idems_pick_template') && idems_pick_template($doc)): ?>
      <a class="btn secondary" href="/document-docx?id=<?= (int)$doc['id'] ?>" target="_blank" title="Save first, then this opens the report in your uploaded format">📄 See in your format</a>
    <?php endif; ?>
    <a class="btn secondary" href="/document?id=<?= (int)$doc['id'] ?>">Cancel</a></div>
</form>
<?php endif; ?>

<style>
  .ev-thumbs{display:flex;gap:6px;flex-wrap:wrap;margin-top:6px}
  .ev-th{width:64px;height:64px;object-fit:cover;border-radius:8px;border:1px solid var(--line)}
  .sig-pad{border:1px solid var(--line);border-radius:8px;touch-action:none;background:#fff;max-width:100%}
  /* Repeatable tables: scroll sideways instead of breaking the page; each column
     stays wide enough to read. A hint shows on phones that it scrolls. */
  .rep-table{overflow-x:auto;-webkit-overflow-scrolling:touch;border:1px solid var(--line);border-radius:10px}
  .rep-table table{width:auto;min-width:max-content;margin:0}
  .rep-table th,.rep-table td{white-space:nowrap;padding:6px 8px;vertical-align:top}
  .rep-table td .form-control{min-width:110px}
  .rep-table td textarea.form-control{min-width:160px}
  .more-boxes{margin-top:10px;border:1px dashed var(--line);border-radius:8px;padding:8px 12px}
  .more-boxes>summary{cursor:pointer;font-weight:600;font-size:13px;color:var(--brand);list-style:none}
  .more-boxes>summary::-webkit-details-marker{display:none}
  .more-boxes[open]>summary{margin-bottom:4px}
  .rep-table + button{margin-top:8px}
  /* ---- learned suggestions ---- */
  .lrn-row{display:flex;flex-wrap:wrap;gap:4px;align-items:center;margin-top:5px}
  .lrn-lab{font-size:11px;color:var(--muted)}
  .lrn{font-size:11px;padding:3px 8px;border:1px solid var(--line);border-radius:12px;background:var(--soft);cursor:pointer;max-width:100%;text-align:left}
  .lrn:hover{border-color:var(--brand);color:var(--brand)}
  .lrn-n{color:var(--muted);font-size:10px}
  /* ---- field mode: large, touch-friendly controls on phones & tablets ---- */
  @media (max-width: 820px) {
    .field-form .form-grid{grid-template-columns:1fr}
    .field-form .form-control{font-size:16px;padding:11px 12px;min-height:46px}   /* 16px stops iOS zooming on focus */
    .field-form textarea.form-control{min-height:104px}
    .field-form label{font-size:14px}
    .field-form .chk{display:flex;align-items:center;gap:8px;padding:9px 0;font-size:15px}
    .field-form .chk input[type=checkbox],.field-form .chk input[type=radio]{width:22px;height:22px}
    .field-form .btn{min-height:44px;padding:10px 16px}
    .field-form .btn.small{min-height:38px}
    .field-form .rep-table{overflow-x:auto}
    .field-form .rep-table .form-control{min-width:120px}
    .field-form .ev-th{width:76px;height:76px}
    body{padding-bottom:44px}                                                     /* room for the connection bar */
  }
</style>
<script>
// Equipment register (active instruments + their latest calibration) — picking an
// instrument in a master-linked table auto-fills the serial / calibration columns.
window.__equipReg = <?= json_encode(function_exists('idems_equipment_active') ? idems_equipment_active() : (object)[], JSON_UNESCAPED_UNICODE) ?>;
document.addEventListener('change', function(ev){
  var sel = ev.target; if(!sel.matches || !sel.matches('[data-equip]')) return;
  var reg = window.__equipReg || {}; var rec = reg[sel.value]; if(!rec) return;
  var tr = sel.closest('tr'); if(!tr) return;
  tr.querySelectorAll('[data-collabel]').forEach(function(cell){
    if(cell===sel) return;
    var L = cell.getAttribute('data-collabel')||''; var v = null;
    if(/traceab/.test(L)) v = rec.traceable;
    else if(/due/.test(L)) v = rec.cal_due;
    else if(/calibrat/.test(L) && /(on|date)/.test(L)) v = rec.cal_on;
    else if(/(serial|sr\.?\s*no|identif)/.test(L)) v = rec.serial;
    else if(/cert/.test(L)) v = rec.cert;
    else if(/(lab|agency|body)/.test(L)) v = rec.body;
    if(v!=null && v!=='' && (cell.value===''||cell.dataset.autofilled==='1')){ cell.value=v; cell.dataset.autofilled='1'; }
  });
});
function idemsGps(k){ if(!navigator.geolocation){alert('GPS not available');return;} navigator.geolocation.getCurrentPosition(function(p){ var v=p.coords.latitude.toFixed(6)+', '+p.coords.longitude.toFixed(6); document.getElementById('gps_'+k).value=v; },function(){alert('Could not get location');}); }
// Technical writing assistant: convert shorthand in this box to engineering language.
function idemsImprove(k){
  var ta=document.getElementById('ta_'+k); if(!ta||!ta.value.trim())return;
  // Field #14 — this POST must carry the CSRF token like every other. Without it the
  // global CSRF gate (index.php) rejected the request and redirected to the HTML page,
  // so `r.json()` threw and the button reported "could not reach the writing assistant"
  // — which read as an AI failure, though this rule-based helper never touches AI.
  var body=new URLSearchParams({text:ta.value, ajax:'1', _csrf:'<?= e(csrf_token()) ?>'});
  fetch('/writing-assistant',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:body.toString()})
    .then(function(r){return r.json();}).then(function(d){ if(d&&d.text) ta.value=d.text; })
    .catch(function(){ alert('Could not reach the writing assistant.'); });
}
// ---- Voice dictation (browser speech → text) + AI polish / translate -------
(function(){
  var SR = window.SpeechRecognition || window.webkitSpeechRecognition;
  var bar = document.getElementById('dictBar'), langSel = document.getElementById('dictLang');
  if (SR) {
    if (bar) bar.style.display = 'flex';
    Array.prototype.forEach.call(document.querySelectorAll('.dict-btn'), function(b){ b.style.display=''; });
    try { var saved = localStorage.getItem('dictLang'); if (saved && langSel) langSel.value = saved; } catch(e){}
    if (langSel) langSel.addEventListener('change', function(){ try{ localStorage.setItem('dictLang', langSel.value); }catch(e){} });
  }
  var rec = null, recKey = null;
  window.idemsDictate = function(k, btn){
    if (!SR) { alert('Voice input is not supported in this browser. Chrome (Android or desktop) works best.'); return; }
    var ta = document.getElementById('ta_'+k); if (!ta) return;
    if (rec && recKey === k) { try{ rec.stop(); }catch(e){} return; }   // toggle off
    if (rec) { try{ rec.stop(); }catch(e){} }
    rec = new SR();
    rec.lang = (langSel && langSel.value) || 'en-IN';
    rec.continuous = true; rec.interimResults = true;
    var base = ta.value ? (ta.value.replace(/\s*$/,'') + ' ') : '';
    function stopUI(){ rec = null; recKey = null; if (btn){ btn.textContent = '🎤 Dictate'; btn.style.borderColor=''; btn.style.color=''; } }
    rec.onresult = function(ev){
      var finalT = '', interim = '';
      for (var i = ev.resultIndex; i < ev.results.length; i++){
        if (ev.results[i].isFinal) finalT += ev.results[i][0].transcript; else interim += ev.results[i][0].transcript;
      }
      if (finalT) base = base + finalT.trim() + ' ';
      ta.value = base + interim;
      ta.dispatchEvent(new Event('input', {bubbles:true}));
    };
    rec.onerror = function(e){ var err = e && e.error; stopUI(); if (err === 'not-allowed' || err === 'service-not-allowed') alert('Microphone permission is needed to dictate.'); };
    rec.onend = stopUI;
    recKey = k;
    if (btn){ btn.textContent = '⏹ Stop'; btn.style.borderColor='var(--bad)'; btn.style.color='var(--bad)'; }
    try { rec.start(); } catch(e){ stopUI(); }
  };
  window.idemsPolish = function(k, btn){
    var ta = document.getElementById('ta_'+k); if (!ta || !ta.value.trim()) return;
    var body = new URLSearchParams({ text: ta.value, field: k, doc: '<?= (int)$doc['id'] ?>', _csrf: '<?= e(csrf_token()) ?>' });
    var old = btn.textContent; btn.disabled = true; btn.textContent = 'Polishing…';
    fetch('/document-polish-text', {method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body: body.toString()})
      .then(function(r){ return r.json(); })
      .then(function(d){ btn.disabled = false;
        if (d && d.ok && d.text){ ta.value = d.text; ta.dispatchEvent(new Event('input',{bubbles:true})); btn.textContent = '✓ Polished'; setTimeout(function(){ btn.textContent = old; }, 1600); }
        else { btn.textContent = old; alert((d && d.error) || 'Could not polish the text.'); } })
      .catch(function(){ btn.disabled = false; btn.textContent = old; alert('Could not reach the writing assistant.'); });
  };
})();
// RPT-07 — "✨ Write it up": the scope / QAP rows on screen (saved or not) → the paragraph.
(function(){
  var undo = {};
  // V76 — read the report's own scope / QAP table first (the same one ✨ Prepare report
  // reads). Only when the form has no such table, fall back to the first table with
  // FILLED rows whose headings say activity / observation (then clause) — so an empty
  // "Applicable standards — clause(s) applied" table is never picked by mistake.
  function filledRows(t){
    var out = []; if (!t) return out;
    t.querySelectorAll('tbody tr').forEach(function(tr){
      var r = {}, any = false;
      tr.querySelectorAll('[data-collabel]').forEach(function(el){
        var v = (el.value || '').trim(); if (v) any = true;
        r[el.getAttribute('data-collabel')] = v;
      });
      if (any) out.push(r);
    });
    return out;
  }
  function scopeRows(){
    var own = <?= json_encode((string)(isset($ezT) ? ($ezT['scope']['fkey'] ?? '') : '')) ?>;
    if (own) { var t0 = document.querySelector('.rep-table[data-key="' + own + '"]'); var r0 = filledRows(t0); if (r0.length) return r0; }
    var tables = Array.prototype.slice.call(document.querySelectorAll('.rep-table'));
    var pats = [/activit|observ/, /clause/];
    for (var i = 0; i < pats.length; i++) {
      for (var j = 0; j < tables.length; j++) {
        var labs = Array.prototype.map.call(tables[j].querySelectorAll('thead th'), function(th){ return th.textContent.toLowerCase(); }).join('|');
        if (!pats[i].test(labs)) continue;
        var rows = filledRows(tables[j]); if (rows.length) return rows;
      }
    }
    return [];
  }
  window.idemsWriteup = function(k, btn){
    var ta = document.getElementById('ta_'+k); if (!ta) return;
    var body = new URLSearchParams({ doc: '<?= (int)$doc['id'] ?>', rows: JSON.stringify(scopeRows()), typed: ta.value, _csrf: '<?= e(csrf_token()) ?>' });
    var old = btn.textContent; btn.disabled = true; btn.textContent = 'Writing…';
    fetch('/document-writeup', {method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body: body.toString()})
      .then(function(r){ return r.json(); })
      .then(function(d){ btn.disabled = false; btn.textContent = old;
        if (d && d.ok && d.text){
          undo[k] = ta.value; ta.value = d.text; ta.rows = Math.min(18, Math.max(5, d.text.split('\n').length + 1));
          ta.dispatchEvent(new Event('input',{bubbles:true}));
          var u = document.getElementById('wu_undo_'+k); if (u) u.style.display = '';
          var n = document.getElementById('wu_note_'+k);
          if (!n){ n = document.createElement('small'); n.id = 'wu_note_'+k; n.className = 'muted'; n.style.display = 'block'; ta.parentNode.insertBefore(n, ta.nextSibling); }
          n.textContent = '✓ Written from ' + (d.source === 'rows' ? d.count + ' scope / QAP row' + (d.count === 1 ? '' : 's') : 'your ' + d.count + ' point' + (d.count === 1 ? '' : 's')) + (d.mode === 'ai' ? ' (AI)' : ' (standard wording)') + ' — read it, change anything, then Save.' + (d.ai_note ? ' ' + d.ai_note : '');
          ta.focus();
        } else alert((d && d.error) || 'Could not write it up.');
      })
      .catch(function(){ btn.disabled = false; btn.textContent = old; alert('Could not reach the writing assistant.'); });
  };
  window.idemsWriteupUndo = function(k){
    var ta = document.getElementById('ta_'+k); if (!ta || !(k in undo)) return;
    ta.value = undo[k]; delete undo[k]; ta.dispatchEvent(new Event('input',{bubbles:true}));
    var u = document.getElementById('wu_undo_'+k); if (u) u.style.display = 'none';
    var n = document.getElementById('wu_note_'+k); if (n) n.textContent = 'Put back as it was.';
  };
})();
function idemsAddRow(btn){ var wrap=btn.closest('.rep-table'); var tpl=wrap.querySelector('template'); var tb=wrap.querySelector('tbody');
  // give the new row a unique index so all its cells POST together as ONE row.
  window.__rowSeq=(window.__rowSeq||1000)+1;
  tb.insertAdjacentHTML('beforeend', tpl.innerHTML.replace(/__ROW__/g, 'r'+window.__rowSeq)); }
// Learned suggestions: click to insert wording your team has used before.
document.querySelectorAll('.lrn').forEach(function(b){
  b.addEventListener('click', function(){
    var k=b.getAttribute('data-target'), t=b.getAttribute('data-text');
    var el=document.querySelector('[data-key="'+k+'"]'); if(!el) return;
    el.value = el.value && el.value.trim() ? (el.value.replace(/\s*$/,'') + ' ' + t) : t;
    el.dispatchEvent(new Event('input',{bubbles:true}));
    el.focus();
  });
});
// ---- Smart evidence: shrink big camera photos in the browser before upload, and
// auto-capture the location once a photo is chosen (saves data on site connections).
(function(){
  var MAXD = 1600, Q = 0.82;
  function shrink(file){
    return new Promise(function(res){
      if (!file.type || file.type.indexOf('image/') !== 0 || file.size < 400*1024) return res(file);
      var img = new Image(), url = URL.createObjectURL(file);
      img.onload = function(){
        var w = img.width, h = img.height, s = (w > MAXD || h > MAXD) ? MAXD/Math.max(w,h) : 1;
        if (s === 1 && file.size < 1200*1024) { URL.revokeObjectURL(url); return res(file); }
        var c = document.createElement('canvas'); c.width = Math.round(w*s); c.height = Math.round(h*s);
        var x = c.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0,0,c.width,c.height); x.drawImage(img,0,0,c.width,c.height);
        c.toBlob(function(b){ URL.revokeObjectURL(url);
          if (!b || b.size >= file.size) return res(file);
          res(new File([b], file.name.replace(/\.(png|heic|heif|webp)$/i,'.jpg'), {type:'image/jpeg', lastModified: file.lastModified}));
        }, 'image/jpeg', Q);
      };
      img.onerror = function(){ URL.revokeObjectURL(url); res(file); };
      img.src = url;
    });
  }
  //  RPT-04 — photos collect per field in one hidden input (acc_<key>); each one shows at once.
  var bag = {}, canDT = (function(){ try { return !!new DataTransfer(); } catch(e) { return false; } })();
  function locate(key){
    var g = document.getElementById('gps_'+key);
    if (!g || g.value || !navigator.geolocation) return;
    navigator.geolocation.getCurrentPosition(function(p){
      g.value = p.coords.latitude.toFixed(6)+', '+p.coords.longitude.toFixed(6)+', '+Math.round(p.coords.accuracy||0);
      show(key);
    }, function(){ show(key); }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 60000 });
  }
  function kb(n){ return n >= 1048576 ? (n/1048576).toFixed(1)+' MB' : Math.max(1, Math.round(n/1024))+' KB'; }
  function show(key){
    var list = bag[key] || [], box = document.getElementById('phn_'+key), msg = document.getElementById('phm_'+key), acc = document.getElementById('acc_'+key);
    if (acc && canDT) { var dt = new DataTransfer(); list.forEach(function(x){ dt.items.add(x.file); }); try { acc.files = dt.files; } catch(e) {} }
    if (box) {
      box.innerHTML = '';
      list.forEach(function(x, i){
        var d = document.createElement('div'); d.className = 'ph-item';
        var im = document.createElement('img'); im.src = x.url; im.alt = 'New photo ' + (i+1);
        var rm = document.createElement('button'); rm.type = 'button'; rm.className = 'ph-rm'; rm.setAttribute('aria-label', 'Remove this photo'); rm.textContent = '✕';
        rm.onclick = function(){ URL.revokeObjectURL(x.url); list.splice(i, 1); show(key); };
        var sz = document.createElement('small'); sz.textContent = kb(x.file.size);
        d.appendChild(im); d.appendChild(rm); d.appendChild(sz); box.appendChild(d);
      });
    }
    if (msg) {
      var g = document.getElementById('gps_'+key), loc = g && g.value ? '📍 location captured' : '📍 location not captured yet — allow location for this site';
      msg.className = 'ph-msg' + (list.length ? ' on' : '');
      msg.textContent = list.length ? ('✓ ' + list.length + ' new photo' + (list.length === 1 ? '' : 's') + ' ready — press Save to attach ' + (list.length === 1 ? 'it' : 'them') + '. ' + loc + '.') : '';
    }
  }
  document.querySelectorAll('.ph-btn').forEach(function(l){ l.addEventListener('click', function(){ locate(l.getAttribute('data-k')); }); });
  document.querySelectorAll('input[type=file][data-photo-for]').forEach(function(inp){
    var key = inp.getAttribute('data-photo-for');
    if (!canDT) { inp.name = 'upl['+key+'][]'; }       // very old browser: send what was picked, as before
    inp.addEventListener('change', function(){
      if (!inp.files || !inp.files.length) return;
      locate(key);
      var msg = document.getElementById('phm_'+key); if (msg) { msg.className = 'ph-msg on'; msg.textContent = 'Preparing ' + inp.files.length + ' photo(s)…'; }
      Promise.all(Array.prototype.map.call(inp.files, shrink)).then(function(list){
        if (!canDT) { show(key); return; }
        bag[key] = (bag[key] || []).concat(list.map(function(f){ return { file: f, url: URL.createObjectURL(f) }; }));
        try { inp.value = ''; } catch(e) {}
        show(key);
      });
    });
  });
})();
// signature pads
document.querySelectorAll('.sig-pad').forEach(function(c){
  var ctx=c.getContext('2d'), drawing=false, dirty=false; ctx.lineWidth=2; ctx.lineCap='round'; ctx.strokeStyle='#111';
  function pos(e){ var r=c.getBoundingClientRect(); var t=e.touches?e.touches[0]:e; return {x:(t.clientX-r.left)*(c.width/r.width), y:(t.clientY-r.top)*(c.height/r.height)}; }
  function start(e){ drawing=true; var p=pos(e); ctx.beginPath(); ctx.moveTo(p.x,p.y); e.preventDefault(); }
  function move(e){ if(!drawing)return; var p=pos(e); ctx.lineTo(p.x,p.y); ctx.stroke(); dirty=true; e.preventDefault(); }
  function end(){ drawing=false; if(dirty) document.getElementById('sigv_'+c.dataset.key).value=c.toDataURL('image/png'); }
  c.addEventListener('mousedown',start); c.addEventListener('mousemove',move); window.addEventListener('mouseup',end);
  c.addEventListener('touchstart',start); c.addEventListener('touchmove',move); c.addEventListener('touchend',end);
});
function idemsSigClear(k){ var c=document.getElementById('sig_'+k); c.getContext('2d').clearRect(0,0,c.width,c.height); document.getElementById('sigv_'+k).value=''; }
// Upload a signature image: draw it onto the pad (fit) and store it as the value,
// so it saves through the same path as a drawn signature.
function idemsSigUpload(input,k){
  var f=input.files&&input.files[0]; if(!f) return;
  var r=new FileReader();
  r.onload=function(ev){
    var img=new Image();
    img.onload=function(){
      var c=document.getElementById('sig_'+k), ctx=c.getContext('2d');
      ctx.clearRect(0,0,c.width,c.height);
      var s=Math.min(c.width/img.width, c.height/img.height);
      var w=img.width*s, h=img.height*s;
      ctx.drawImage(img,(c.width-w)/2,(c.height-h)/2,w,h);
      document.getElementById('sigv_'+k).value=c.toDataURL('image/png');
    };
    img.src=ev.target.result;
  };
  r.readAsDataURL(f);
}
// conditional visibility + calculated fields
(function(){
  var form=document.getElementById('fillform'); if(!form) return;
  function valOf(key){ var el=form.querySelector('[data-key="'+key+'"]'); if(!el) { var chk=form.querySelector('[name="f['+key+']"]:checked'); return chk?chk.value:''; }
    if(el.type==='checkbox') return el.checked?'1':''; return el.value||''; }
  function evalConds(){
    form.querySelectorAll('[data-cond]').forEach(function(el){
      var f=el.getAttribute('data-cond'), op=el.getAttribute('data-cond-op'), cv=el.getAttribute('data-cond-val'), v=valOf(f), show=true;
      if(op==='eq') show=(v==cv); else if(op==='ne') show=(v!=cv); else if(op==='in') show=cv.split(',').map(function(s){return s.trim();}).indexOf(v)>=0; else if(op==='nonempty') show=!!v; else if(op==='empty') show=!v;
      el.style.display=show?'':'none';
    });
  }
  function evalCalcs(){
    form.querySelectorAll('[data-calc]').forEach(function(el){
      var expr=el.getAttribute('data-calc');
      var safe=expr.replace(/[a-zA-Z_][a-zA-Z0-9_]*/g,function(m){ var n=parseFloat(valOf(m)); return isNaN(n)?'0':n; });
      if(/^[0-9+\-*/().\s]*$/.test(safe)){ try{ var r=Function('return ('+safe+')')(); el.value=(isFinite(r)?Math.round(r*100)/100:''); }catch(e){} }
    });
  }
  form.addEventListener('input',function(){ evalConds(); evalCalcs(); });
  form.addEventListener('change',function(){ evalConds(); evalCalcs(); });
  evalConds(); evalCalcs();
})();
</script>
<?php // V67 (owner, 10 Dec 2026) — the two balances are worked out live as Offered / Passed /
      // Rejected / Hold are typed (the server works them out again on Save):
      //   Balance Qty           = PO Qty − Previously passed − Passed
      //   Balance in this offer = Offered − Passed − Rejected − Hold
      $easyItems = function_exists('idems_easy_tables') ? (idems_easy_tables($fields)['items'] ?? null) : null;
      if ($easyItems): ?>
<script>
(function(){
  var cfg = <?= json_encode(['fkey' => $easyItems['fkey'], 'cols' => $easyItems['cols']]) ?>;
  var wrap = document.querySelector('.rep-table[data-key="' + cfg.fkey + '"]'); if (!wrap) return;
  function num(v){ v = String(v || '').replace(/,/g, '').toLowerCase().trim(); if (!v || v === 'nil' || v === 'na') return 0; var m = v.match(/-?\d+(\.\d+)?/); return m ? parseFloat(m[0]) : 0; }
  function fmt(n){ n = Math.round(n * 1000) / 1000; return String(n); }
  function cell(tr, key){ return key ? tr.querySelector('[name$="[' + key + ']"]') : null; }
  function has(el){ return el && String(el.value || '').trim() !== ''; }
  function calc(tr){
    var c = cfg.cols, off = cell(tr, c.offered), pas = cell(tr, c.passed), rej = cell(tr, c.rejected), hld = cell(tr, c.hold),
        po = cell(tr, c.po_qty), prev = cell(tr, c.prev), bal = cell(tr, c.balance), balo = cell(tr, c.balance_offer);
    var used = num(pas && pas.value) + num(rej && rej.value) + num(hld && hld.value);
    if (balo && has(off)) balo.value = fmt(Math.max(0, num(off.value) - used));
    if (bal) {
      if (has(po)) bal.value = fmt(Math.max(0, num(po.value) - num(prev && prev.value) - num(pas && pas.value)));
      else if (has(off) && !balo) bal.value = fmt(Math.max(0, num(off.value) - used));
    }
    // HARD STOP shown at once: Passed + Rejected + Hold more than Offered.
    var bad = has(off) && used > num(off.value) + 0.0005;
    [pas, rej, hld].forEach(function(el){ if (el) { el.style.borderColor = bad ? 'var(--bad,#b91c1c)' : ''; el.title = bad ? 'Passed + Rejected + Hold (' + fmt(used) + ') is more than Offered (' + fmt(num(off.value)) + ')' : ''; } });
  }
  function lock(tr){
    [cfg.cols.balance, cfg.cols.balance_offer].forEach(function(k){ var el = cell(tr, k); if (el && !el.dataset.calc) { el.dataset.calc = 1; el.readOnly = true; el.style.background = 'color-mix(in srgb, var(--accent,#2563eb) 6%, transparent)'; el.title = 'Worked out — not typed'; } });
  }
  function all(){ wrap.querySelectorAll('tbody tr').forEach(function(tr){ lock(tr); calc(tr); }); }
  wrap.addEventListener('input', function(e){ var tr = e.target.closest('tr'); if (tr) { lock(tr); calc(tr); } });
  new MutationObserver(all).observe(wrap.querySelector('tbody'), {childList: true});
  all();
  var note = document.createElement('div'); note.className = 'muted'; note.style.cssText = 'font-size:12px;margin:4px 0 0';
  note.textContent = 'Type only Offered / Passed / Rejected / Hold. Balance Qty = PO Qty − Previously passed − Passed; Balance in this offer = Offered − Passed − Rejected − Hold — both worked out for you.' + (cfg.cols.prev ? ' Previously passed comes from the earlier reports of this PO (change it if it is wrong).' : '');
  wrap.parentNode.insertBefore(note, wrap.nextSibling);
})();
</script>
<?php endif; ?>
