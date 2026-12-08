<?php
// ============================================================================
//  Owner, 3 Dec 2026 — Availability · Capacity · Register in the Operations-home
//  look (lib/rescap.php). Answers 1 look · 2 A demand in days · 3 A project =
//  client · 4 Office filter · 5 Qualification filter · 6 A Allocate from a card ·
//  7 bottom-bar choices · 8 they replace /availability and /capacity-outlook, the
//  Register is its own page under the Capacity outlook's gate.
// ============================================================================
t_section('Owner 3 Dec 2026 — resource screens (Availability · Capacity · Register)');
$root = dirname(__DIR__);
$src = fn($rel) => (string) file_get_contents($root . '/' . $rel);
if (!function_exists('view')) { function view($tpl, $data = []) { $GLOBALS['__nv'] = $data; $GLOBALS['__nv_tpl'] = $tpl; } }
$pdo = db();
$tag = 'rc' . getmypid();
$prevSess = $_SESSION ?? []; $prevGet = $_GET; $prevPost = $_POST; $prevReq = $_REQUEST;
$prevBn = function_exists('setting_get') ? (string) setting_get('area_bottom_bar', '') : '';
$ids = ['usr' => [], 'ins' => [], 'off' => [], 'call' => [], 'job' => [], 'ql' => [], 'cert' => [], 'lv' => []];
$as = function ($uid) { $_SESSION['uid'] = $uid; current_user(true); ua(true); };
$render = function ($file, array $vars) use ($root) { extract($vars); ob_start(); try { include $root . '/views/ops/' . $file . '.php'; } catch (Throwable $e) { ob_end_clean(); return 'RENDER-ERROR: ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine(); } return (string) ob_get_clean(); };
if (function_exists('sched_migrate')) sched_migrate();
if (function_exists('competence_migrate')) competence_migrate();
if (function_exists('competence_spine_migrate')) competence_spine_migrate();
if (function_exists('tosrm_migrate_b')) tosrm_migrate_b();

// A fixed future week, Monday to Sunday, so the figures are exact.
$mon = '2027-03-01'; $sun = '2027-03-07';
$d = fn($n) => date('Y-m-d', strtotime($mon . " +$n days"));

try {
    // ---- fixtures --------------------------------------------------------------
    $mkOff = function ($name, $city) use ($pdo, &$ids) { $pdo->prepare("INSERT INTO offices (code, name, city) VALUES (?,?,?)")->execute([strtoupper(substr($name, 0, 3)), $name, $city]); return $ids['off'][] = (int) $pdo->lastInsertId(); };
    $O = $mkOff("RC Office $tag", 'Vadodara'); $O2 = $mkOff("RC Other $tag", 'Pune');
    $mkIns = function ($name, $off, $kind = 'ASSET') use ($pdo, &$ids) {
        $pdo->prepare("INSERT INTO inspectors (name, emp_code, status, home_office_id, staff_kind, team_role) VALUES (?,?,?,?,?,?)")->execute([$name, 'E' . count($ids['ins']), 'ACTIVE', $off, $kind, 'FIELD']);
        return $ids['ins'][] = (int) $pdo->lastInsertId();
    };
    $A = $mkIns("RC Asha $tag", $O); $B = $mkIns("RC Bhavin $tag", $O); $X = $mkIns("RC Other $tag", $O2); $F = $mkIns("RC Freelance $tag", $O, 'FREELANCER');
    $mkCall = function ($code, array $f) use ($pdo, &$ids, $O) {
        $f += ['call_code' => $code, 'executing_office_id' => $O, 'ibo_office_id' => $O, 'status' => 'OPEN', 'inspection_type' => 'INSPECTION', 'created_at' => date('c')];
        $pdo->prepare("INSERT INTO calls (" . implode(',', array_keys($f)) . ") VALUES (" . implode(',', array_fill(0, count($f), '?')) . ")")->execute(array_values($f));
        return $ids['call'][] = (int) $pdo->lastInsertId();
    };
    // Half man-day: a call raised on a quotation line sold per half man-day (HM-05).
    $pdo->prepare("INSERT INTO quote_lines (quote_id, line_no, unit, rate) VALUES (0, 1, 'HALF_MANDAY', 4500)")->execute();
    $qlHalf = $ids['ql'][] = (int) $pdo->lastInsertId();
    $cSingle = $mkCall("RC-1-$tag", ['engagement_type' => 'SINGLE', 'inspection_required_date' => $d(1)]);                                   // Tue · 1 day
    $cRun    = $mkCall("RC-2-$tag", ['engagement_type' => 'CONTINUOUS', 'days_count' => 3, 'inspection_required_date' => $d(2)]);           // Wed–Fri · 3 days
    $cHalf   = $mkCall("RC-3-$tag", ['engagement_type' => 'SINGLE', 'inspection_required_date' => $d(3), 'quote_line_id' => $qlHalf]);    // Thu · ½ day
    $cMulti  = $mkCall("RC-4-$tag", ['engagement_type' => 'MULTIPLE', 'inspection_dates' => $d(4) . ',' . date('Y-m-d', strtotime($mon . ' +20 days'))]); // 1 day in the week

    // ---- 2 A · demand in DAYS from each call's own dates ------------------------------
    $call = fn($id) => ops_one("SELECT * FROM calls WHERE id=?", [$id]);
    t_eq(rc_call_days($call($cSingle), $mon, $sun)['days'], 1.0, '2 A · a single-day call is 1 demand day');
    t_eq(rc_call_days($call($cRun), $mon, $sun)['days'], 3.0, '2 A · a run of 3 days is 3 demand days (its own dates)');
    t_eq(rc_call_days($call($cHalf), $mon, $sun)['days'], 0.5, '2 A · a call sold per half man-day counts ½');
    t_eq(rc_call_days($call($cMulti), $mon, $sun)['days'], 1.0, '2 A · chosen dates: only the ones inside the period count');
    t_eq([rc_signal(0, 0), rc_signal(3, 5), rc_signal(5, 5), rc_signal(5, 3), rc_signal(2, 0)], ['OK', 'OK', 'OK', 'PARTIAL', 'SHORTAGE'],
         '2 A · OK = free covers demand · Partial = some of it · Shortage = none of it');

    // ---- 2 A · Capacity: demand days and gap = demand − free ---------------------------
    $hz = tosrm_capacity_horizon([$O], $mon, $sun);
    $cap = rc_capacity([$O], $mon, $sun);
    t_eq(count($cap), 1, '2 A · one ISO week in a Monday–Sunday period');
    $w = $cap[0];
    t_eq([$w['supply'], $w['demand'], $w['gap'], $w['tight']], [$hz[0]['supply'], $hz[0]['demand'], $hz[0]['gap'], $hz[0]['tight']],
         '8 · the existing outlook figures (free inspector-days, unallocated demand, gap, Tight) are unchanged');
    t_eq($w['demand_days'], 5.5, '2 A · demand days of the week = 1 + 3 + ½ + 1');
    t_eq($w['gap_days'], 5.5 - $w['free'], '2 A · gap days = demand days − free days');
    t_eq($w['signal'], rc_signal(5.5, $w['free']), '2 A · the week signal follows the rule');
    //  Everyone on leave except Monday → fewer free days than demand → Partial; Monday too → Shortage.
    $leave = function ($days) use ($pdo, $A, $B) { foreach ([$A, $B] as $i) foreach ($days as $dd) $pdo->prepare("INSERT INTO inspector_day_status (inspector_id, day, status, note, set_by, created_at) VALUES (?,?,?,?,?,?)")->execute([$i, $dd, 'LEAVE', 'rc', 'test', date('c')]); };
    $leave([$d(1), $d(2), $d(3), $d(4), $d(5), $d(6)]);
    $w = rc_capacity([$O], $mon, $sun)[0];
    t_ok($w['free'] > 0 && $w['free'] < 5.5 && $w['signal'] === 'PARTIAL', '2 A · Partial when the free days cover only some of the demand (free ' . $w['free'] . ')');
    $leave([$d(0)]);
    $w = rc_capacity([$O], $mon, $sun)[0];
    t_eq([$w['free'], $w['signal']], [0, 'SHORTAGE'], '2 A · Shortage when nobody is free');
    $pdo->prepare("DELETE FROM inspector_day_status WHERE note='rc' AND set_by='test'")->execute();

    // ---- Register: bookings (Held / Booked), Demand · Booked · Free ----------------------
    $cBooked = $mkCall("RC-5-$tag", ['engagement_type' => 'SINGLE', 'inspection_required_date' => $d(0)]);
    $mkJob = function ($code, $callId, $ins, $date, $state, $unit = '') use ($pdo, &$ids, $O) {
        $pdo->prepare("INSERT INTO jobs (job_code, call_id, inspector_id, scheduled_date, executing_office_id, assign_state, day_unit, closed_flag, engagement_type, created_at) VALUES (?,?,?,?,?,?,?,0,'SINGLE',?)")
            ->execute([$code, $callId, $ins, $date, $O, $state, $unit, date('c')]);
        return $ids['job'][] = (int) $pdo->lastInsertId();
    };
    $jConf = $mkJob("RCJ-1-$tag", $cBooked, $A, $d(0), 'CONFIRMED');
    $jHeld = $mkJob("RCJ-2-$tag", $cBooked, $B, $d(1), 'TENTATIVE', 'HALF');
    $book = rc_bookings([$O], $mon, $sun);
    $bIds = array_map(fn($j) => (int) $j['id'], $book);
    t_ok(in_array($jConf, $bIds, true) && in_array($jHeld, $bIds, true), 'Register · deputations with a person in the period are bookings');
    t_eq(array_map(fn($j) => (int) $j['id'], rc_bookings([$O], $mon, $sun, 'HELD')), [$jHeld], 'Register · Status "Held" = Tentative only');
    t_ok(!in_array($jHeld, array_map(fn($j) => (int) $j['id'], rc_bookings([$O], $mon, $sun, 'BOOKED')), true), 'Register · Status "Booked" leaves the held one out');
    $rw = rc_register_weeks(rc_capacity([$O], $mon, $sun), $book);
    t_eq($rw[0]['booked_days'], 1.5, 'Register · booked days = 1 (full) + ½ (half man-day)');
    t_ok(in_array($cBooked, array_map(fn($c) => (int) $c['id'], rc_waiting_calls([$O])), true) === false, 'Register · a call with a person on it is not demand');
    t_ok(count(rc_bookings([$O2], $mon, $sun)) === 0, '4 · another office\'s Register does not show these bookings');

    // ---- 5 · Qualification filter: skills and VALID certificates -------------------------
    $st = lk_type('skill');
    $vis = $st ? (int) ops_val("SELECT id FROM lookup_values WHERE type_id=? AND label='Visual'", [(int) $st['id']]) : 0;
    if (!$vis && $st) { $vis = (int) lk_add_value($st['id'], null, '', 'Visual', 99); $ids['lv'][] = $vis; }
    t_ok(in_array('Visual', trade_skill_data()['NDT'], true) && !in_array('VT', trade_skill_data()['NDT'], true), '5 · VT is shown as "Visual" (the skills list)');
    $pdo->prepare("UPDATE inspectors SET skill_ids=? WHERE id=?")->execute([(string) $vis, $A]);
    $pdo->prepare("INSERT INTO inspector_certs (inspector_id, name, valid_to, created_at) VALUES (?,?,?,?)")->execute([$B, "CSWIP 3.1 $tag", date('Y-m-d', strtotime('+400 days')), date('c')]);
    $ids['cert'][] = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO inspector_certs (inspector_id, name, valid_to, created_at) VALUES (?,?,?,?)")->execute([$A, "ASNT II $tag", date('Y-m-d', strtotime('-3 days')), date('c')]);
    $ids['cert'][] = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO inspector_certs (inspector_id, name, valid_to, verify_status, created_at) VALUES (?,?,?,?,?)")->execute([$A, "Rejected $tag", date('Y-m-d', strtotime('+90 days')), 'REJECTED', date('c')]);
    $ids['cert'][] = (int) $pdo->lastInsertId();
    $q = rc_person_quals([$A, $B]);
    $cK = 'c:' . mb_strtolower("CSWIP 3.1 $tag");
    t_ok(isset($q[$A]['s:' . $vis]) && $q[$A]['s:' . $vis] === 'Visual', '5 · a skill counts (Visual)');
    t_ok(isset($q[$B][$cK]), '5 · a valid certificate counts');
    t_ok(!isset($q[$A]['c:' . mb_strtolower("ASNT II $tag")]) && !isset($q[$A]['c:' . mb_strtolower("Rejected $tag")]), '5 · an expired or rejected certificate does not');
    $people = [['id' => $A], ['id' => $B]];
    t_eq(array_column(rc_filter_qual($people, $cK, $q), 'id'), [$B], '5 · filtering on the certificate leaves only its holder');
    t_eq(array_column(rc_filter_qual($people, 's:' . $vis, $q), 'id'), [$A], '5 · filtering on the skill leaves only its holder');
    $qo = rc_qual_options($q);
    t_ok(isset($qo['skills']['s:' . $vis]) && isset($qo['certs'][$cK]), '5 · the filter offers what people in view hold — skills, then valid certificates');

    // ---- the Availability page as a coordinator of $O ------------------------------------
    $pdo->prepare("INSERT INTO users (username, first_name, role, is_active, home_office_id) VALUES (?,?,?,1,?)")->execute(["co_$tag", "co_$tag", 'COORDINATOR', $O]);
    $co = $ids['usr'][] = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO users (username, first_name, role, is_active, home_office_id) VALUES (?,?,?,1,?)")->execute(["fin_$tag", "fin_$tag", 'FINANCE', $O]);
    $fin = $ids['usr'][] = (int) $pdo->lastInsertId();
    $as($co);
    $today = date('Y-m-d');
    $_GET = ['day' => $today]; $_REQUEST = $_GET; $_POST = [];
    $GLOBALS['__nv'] = null;
    ops_inspector_availability('GET');
    $v = $GLOBALS['__nv'] ?? [];
    t_ok(is_array($v) && isset($v['rows'], $v['windows'], $v['quals'], $v['qualOpts'], $v['freeBoth'], $v['external']), 'Availability · the handler gives the cards, windows and qualifications as well as everything it gave before');
    $rowIds = array_map(fn($r) => (int) $r['id'], $v['rows'] ?? []);
    t_ok(in_array($A, $rowIds, true) && in_array($B, $rowIds, true) && !in_array($F, $rowIds, true), 'Availability · own office\'s field people listed; a freelancer is not counted as free');
    $wA = $v['windows'][$A] ?? null;
    t_ok($wA && $wA['free'] && rc_window_text($wA) !== '', 'Availability · each free person says how long they stay free ("' . ($wA ? rc_window_text($wA) : '') . '")');
    t_ok(rc_window_text(['free' => true, 'run' => 45, 'horizon' => 45, 'until' => $today, 'next_busy' => '']) === 'Free for the next 45 days'
      && strpos(rc_window_text(['free' => true, 'run' => 3, 'horizon' => 45, 'until' => '2027-03-03', 'next_busy' => '2027-03-04']), 'busy from') !== false,
         'Availability · "Free for the next 45 days", or "Free till … · busy from …"');
    // 5 · the qualification filter through the handler.
    $_GET = ['day' => $today, 'qual' => $cK]; $_REQUEST = $_GET;
    ops_inspector_availability('GET');
    t_eq(array_map(fn($r) => (int) $r['id'], $GLOBALS['__nv']['rows'] ?? []), [$B], '5 · /availability?qual=… narrows the board to the certificate holder');
    // 6 · Allocate from a card — the waiting calls this office may allocate.
    $_GET = ['day' => $today, 'alloc' => $A]; $_REQUEST = $_GET;
    ops_inspector_availability('GET');
    $v = $GLOBALS['__nv'];
    $acIds = array_map(fn($r) => (int) $r['id'], $v['allocCalls'] ?? []);
    t_ok((int) ($v['allocPerson']['id'] ?? 0) === $A && in_array($cSingle, $acIds, true) && !in_array($cBooked, $acIds, true),
         '6 · Allocate on a card lists the calls waiting for an engineer (not one already staffed)');
    // Render the page: every old section is still there.
    $mon2 = date('Y-m');
    $_GET = ['day' => date('Y-m-d', strtotime('+1 day')), 'alloc' => $A, 'month' => $mon2, 'check_from' => $today, 'check_days' => 2]; $_REQUEST = $_GET;
    ops_inspector_availability('GET');
    $v = $GLOBALS['__nv'];
    $v['joiningPending'] = 1; $v['joiningPendingPeople'] = [['name' => "Awaited $tag", 'office_name' => 'X']];
    $v['external'] = $v['external'] ?: [['name' => "Ext $tag", 'agency_name' => 'Ag', 'staff_kind' => 'FREELANCER', 'roll_type' => '']];
    $h = $render('availability', $v);
    t_ok(strpos($h, 'RENDER-ERROR') === false, 'Availability · the page renders' . (strpos($h, 'RENDER-ERROR') === 0 ? ' — ' . $h : ''));
    foreach ([
        'day picker ‹ date › Today'          => ['name="day"', 'aria-label="Day before"', 'aria-label="Day after"', '>Today</a>'],
        'filters q / office / SBU / status / discipline / qualification / month' => ['name="q"', 'name="office"', 'name="sbu"', 'name="status"', 'name="qual"', 'name="month"'],
        'not-yet-joined notice'              => ['not yet joined', "Awaited $tag"],
        'Free to allocate — today and tomorrow' => ['Free to allocate'],
        'Who is free on a date — and for how long' => ['Who is free on a date', 'name="check_from"', 'name="check_days"', 'can cover'],
        'the month grid'                     => ['at a glance', 'Green = free'],
        'Set status with its AJAX POST'      => ['class="form-control av-sel"', 'id="av-pill-' . $A . '"', 'id="av-note-' . $A . '"', "_csrf:'", "fetch('/availability?day="],
        'External — confirm with agency'     => ['External — confirm with agency'],
        'four KPI cards (the one KPI card)'  => ['data-k="free"', 'data-k="job"', 'data-k="leave"', 'data-k="other"', 'class="sxw-kp"'],
        'tabs Free today / Everyone'         => ['data-for="rcFree"', 'data-for="rcAll"'],
        'person card: initials, office city, Allocate' => ['class="rc-av"', 'Vadodara', 'inspector=' . $A],
        'tab strip Availability · Capacity · Register · Board' => ['href="/availability"', 'href="/capacity-outlook"', 'href="/schedule-register"', 'href="/schedule"'],
    ] as $what => $needles) {
        $miss = array_values(array_filter($needles, fn($n) => strpos($h, $n) === false));
        t_ok(!$miss, 'Availability · still / now on the page: ' . $what . ($miss ? ' — missing ' . implode(', ', $miss) : ''));
    }
    t_ok(strpos($h, 'href="/job-new?call=' . $cSingle . '&amp;inspector=' . $A . '"') !== false, '6 · the Allocate list opens /job-new?call=…&inspector=… for the call picked');
    t_ok(!preg_match('/#[0-9a-fA-F]{3,6}\b/', $src('views/ops/availability.php') . $src('views/ops/capacity_outlook.php') . $src('views/ops/schedule_register.php')),
         'Look · no typed-in colours on the three screens (the ONE COLOUR SET variables only)');

    // ---- the Set-status POST still works (own office), and is refused for another office ----
    $_GET = []; $_POST = ['inspector_id' => $A, 'status' => 'TRAINING', 'note' => "rc-note-$tag", 'ajax' => '1', 'day' => $today]; $_REQUEST = $_POST;
    ob_start(); ops_inspector_availability('POST'); $js = json_decode((string) ob_get_clean(), true);
    t_ok(($js['ok'] ?? false) === true && (string) ops_val("SELECT status FROM inspector_day_status WHERE inspector_id=? AND day=?", [$A, $today]) === 'TRAINING',
         'Set status · the AJAX POST still stores the day status');
    $_POST = ['inspector_id' => $A, 'status' => 'AVAILABLE', 'ajax' => '1', 'day' => $today]; $_REQUEST = $_POST;
    ob_start(); ops_inspector_availability('POST'); ob_end_clean();
    t_eq((int) ops_val("SELECT COUNT(*) FROM inspector_day_status WHERE inspector_id=? AND day=?", [$A, $today]), 0, 'Set status · back to Available clears the manual status');
    $_POST = ['inspector_id' => $X, 'status' => 'LEAVE', 'ajax' => '1', 'day' => $today]; $_REQUEST = $_POST;
    ob_start(); ops_inspector_availability('POST'); $js = json_decode((string) ob_get_clean(), true);
    t_ok(($js['ok'] ?? true) === false, 'Set status · another office\'s engineer is still refused (availability_can_set)');
    $_POST = []; $_REQUEST = [];

    // ---- 6 · the allocation screen honours ?inspector= and every check still runs ----------
    $_GET = ['call' => $cSingle, 'inspector' => $A]; $_REQUEST = $_GET;
    $fv = call_job_form_vars(null, $call($cSingle));
    $jf = $render('job_form', $fv);
    t_ok(strpos($jf, 'RENDER-ERROR') === false, '6 · the allocation form renders with ?inspector=' . (strpos($jf, 'RENDER-ERROR') === 0 ? ' — ' . $jf : ''));
    t_ok((bool) preg_match('/<option value="' . $A . '"[^>]*\sselected>/', $jf) && strpos($jf, 'Chosen from the availability board') !== false, '6 · the engineer from the card comes already chosen');
    //  (job_form.php declares a helper function, so it renders once per process.) Someone the
    //  picker does not offer — another office's engineer — cannot be forced in: the pre-select
    //  only ever picks from the list the picker already built, and the form says so.
    $offered = array_map(fn($i) => (int) $i['id'], $fv['inspectors'] ?? []);
    t_ok(in_array($A, $offered, true) && !in_array($X, $offered, true) && strpos($src('views/ops/job_form.php'), 'is not offered for this') !== false
      && strpos($src('views/ops/job_form.php'), "foreach ((\$inspectors ?? []) as \$pi) if ((int)\$pi['id'] === \$preInsp && empty(\$pi['nosite']))") !== false,
         '6 · someone the picker does not offer (another office) is not forced in — the form says so');
    $_GET = []; $_REQUEST = [];
    $ops = $src('lib/ops.php');
    $pNew = strpos($ops, "if (\$route === 'job-new' || \$route === 'job-edit') {");
    $saveBlock = $pNew !== false ? substr($ops, $pNew, strpos($ops, "\n    if (\$route === '", $pNew + 10) - $pNew) : '';
    t_ok($saveBlock !== '' && strpos($saveBlock, "\$_GET['inspector']") === false && strpos($src('lib/rescap.php'), "\$_GET['inspector']") === false,
         '6 · the save path never reads ?inspector= — only the form box is filled; every check on save is unchanged');
    $jfSrc = $src('views/ops/job_form.php');
    t_ok(strpos($jfSrc, "(!\$job && !isset(\$_POST['inspector_id'])) ? (int)(\$_GET['inspector'] ?? 0) : 0") !== false, '6 · only a NEW allocation, before anything is posted, takes the pre-selection');

    // ---- Capacity & Register pages render -------------------------------------------------
    $_GET = ['from' => $mon, 'to' => $sun]; $_REQUEST = $_GET;
    ops_tosrm_admin('capacity-outlook', 'GET');
    $cv = $GLOBALS['__nv'];
    t_eq($GLOBALS['__nv_tpl'] ?? '', 'ops/capacity_outlook', '8 · /capacity-outlook still opens the Capacity page');
    $ch = $render('capacity_outlook', $cv);
    t_ok(strpos($ch, 'RENDER-ERROR') === false && strpos($ch, 'Demand days') !== false && strpos($ch, 'Gap days') !== false && strpos($ch, 'Unallocated demand') !== false && strpos($ch, 'name="from"') !== false && strpos($ch, 'name="to"') !== false && strpos($ch, '>Show<') !== false,
         '2 A · Capacity keeps From / To / Show and its week table, and adds Demand days and Gap days' . (strpos($ch, 'RENDER-ERROR') === 0 ? ' — ' . $ch : ''));
    ops_tosrm_admin('schedule-register', 'GET');
    t_eq($GLOBALS['__nv_tpl'] ?? '', 'ops/schedule_register', '8 · /schedule-register opens the Register (through the Capacity outlook\'s handler)');
    $rv = $GLOBALS['__nv'];
    $rh = $render('schedule_register', $rv);
    t_ok(strpos($rh, 'RENDER-ERROR') === false && strpos($rh, 'data-for="rgWeek"') !== false && strpos($rh, 'data-for="rgClient"') !== false && strpos($rh, 'data-for="rgEng"') !== false && strpos($rh, 'data-for="rgList"') !== false,
         '3 A · the Register: By week · By client · By engineer · List' . (strpos($rh, 'RENDER-ERROR') === 0 ? ' — ' . $rh : ''));
    t_ok(strpos($rh, "RCJ-1-$tag") !== false && strpos($rh, '>Held<') !== false && strpos($rh, 'Demand') !== false && (strpos($rh, '>OK<') !== false || strpos($rh, '>Partial<') !== false || strpos($rh, '>Shortage<') !== false),
         '2 A · the Register shows Demand / Booked / Free with OK · Partial · Shortage, and Held / Booked');
    $_GET = []; $_REQUEST = [];

    // ---- 8 · gates: no new right ----------------------------------------------------------
    t_ok(rc_capacity_can(), '8 · a coordinator may open Capacity and the Register');
    $as($fin);
    t_ok(!rc_capacity_can(), '8 · Finance (no Calls edit, not coordinator level) may not — the Capacity outlook\'s own gate');
    $as($co);
    $tos = $src('lib/tosrm.php');
    $pGate = strpos($tos, "function ops_tosrm_admin("); $pReq = strpos($tos, 'ops_require(', $pGate); $pReg = strpos($tos, "\$route === 'schedule-register'", $pGate);
    t_ok($pGate && $pReq && $pReg && $pReq < $pReg, '8 · the Register is answered inside ops_tosrm_admin(), after its ops_require gate');
    t_eq(ops_route_module_map()['schedule-register'] ?? null, 'jobs', '8 · the Register takes the Jobs module gate, like /capacity-outlook');
    t_ok(strpos($ops, "['sla-targets','recurring','capacity-outlook','schedule-register']") !== false, '8 · the route is dispatched with the Capacity outlook');
    $perms = array_keys(all_permissions());
    $used = [];
    foreach (['lib/rescap.php', 'views/ops/availability.php', 'views/ops/capacity_outlook.php', 'views/ops/schedule_register.php'] as $f)
        if (preg_match_all("/can\\('([a-z0-9_.]+)'\\)/", $src($f), $mm)) foreach ($mm[1] as $k) $used[$k] = true;
    $unknown = array_values(array_filter(array_keys($used), fn($k) => !in_array($k, $perms, true)));
    t_eq($unknown, [], 'No new permission · every right the new screens check is an existing one (' . implode(', ', array_keys($used)) . ')');
    $wf = $src('lib/workforce.php');
    t_ok(strpos($wf, "ops_require(can_manage_availability(), 'You cannot manage '") !== false, '8 · /availability keeps its own gate (can_manage_availability)');

    // ---- 8 · the Operations home's Schedule register is a link, not a second list ----------
    $backlog = []; $schedule = [['job_id' => 1, 'job_code' => "RCJ-X-$tag", 'scheduled_date' => $today, 'client_name' => 'C', 'inspection_type' => 'INSPECTION', 'assign_state' => '', 'accept_state' => '', 'inspector_id' => 0, 'subcon_id' => 0]];
    $assignments = []; $dataquality = []; $from = $today; $to = $today;
    ob_start(); include $root . '/views/ops/_ops_registers.php'; $oh = (string) ob_get_clean();
    t_ok(strpos($oh, 'href="/schedule-register?') !== false && strpos($oh, "RCJ-X-$tag") === false && strpos($oh, 'id="schedule"') !== false,
         '8 · the Operations home links to the Register instead of repeating the list (the #schedule anchor stays)');
    $as($fin);
    ob_start(); include $root . '/views/ops/_ops_registers.php'; $oh2 = (string) ob_get_clean();
    t_ok(strpos($oh2, "RCJ-X-$tag") !== false, '8 · someone the Register would refuse still reads the list on the Operations home');
    $as($co);

    // ---- 7 · bottom-bar choices -------------------------------------------------------------
    t_eq([area_bn_look('/availability', 'x')[0], area_bn_look('/capacity-outlook', 'x')[0], area_bn_look('/schedule-register', 'x')[0]], ['Availability', 'Capacity', 'Weekly bookings'],
         '7 · the bar calls them Availability · Capacity · Weekly bookings (owner, 4 Dec 2026: was "Register")');
    $cand = area_bn_candidates('operations', 'office');
    t_ok(($cand['/availability'] ?? '') === 'Availability' && ($cand['/capacity-outlook'] ?? '') === 'Capacity' && ($cand['/schedule-register'] ?? '') === 'Weekly bookings' && isset($cand['/my-work']) && !isset($cand['/more']),
         '7 · Settings offers Availability, Capacity and Register; My work stays; there is no "More"');
    area_bn_save(['operations' => ['office' => ['/operations', '/availability', '/capacity-outlook', '/schedule-register', '/my-work']]]);
    t_eq(area_bn_routes('operations', 'office'), ['/operations', '/availability', '/capacity-outlook', '/schedule-register', '/my-work'], '7 · the admin can set Home · Availability · Capacity · Register · My work');
    t_eq(array_column(area_bn_items('operations', 'office'), 2), ['Home', 'Availability', 'Capacity', 'Weekly bookings', 'My work'], '7 · a coordinator then sees exactly that bar');
    $as($fin);
    t_ok(!in_array('/schedule-register', array_column(area_bn_items('operations', 'office'), 0), true), '7 · someone who may not open the Register never gets it on the bar');
    $as($co);
} finally {
    $_SESSION = $prevSess; $_GET = $prevGet; $_POST = $prevPost; $_REQUEST = $prevReq;
    if (function_exists('current_user')) current_user(true); if (function_exists('ua')) ua(true);
    if (function_exists('setting_set')) setting_set('area_bottom_bar', $prevBn);
    foreach ($ids['job'] as $i) $pdo->prepare("DELETE FROM jobs WHERE id=?")->execute([$i]);
    foreach ($ids['call'] as $i) $pdo->prepare("DELETE FROM calls WHERE id=?")->execute([$i]);
    foreach ($ids['cert'] as $i) $pdo->prepare("DELETE FROM inspector_certs WHERE id=?")->execute([$i]);
    foreach ($ids['ql'] as $i) $pdo->prepare("DELETE FROM quote_lines WHERE id=?")->execute([$i]);
    foreach ($ids['lv'] as $i) $pdo->prepare("DELETE FROM lookup_values WHERE id=?")->execute([$i]);
    foreach ($ids['ins'] as $i) { $pdo->prepare("DELETE FROM inspector_day_status WHERE inspector_id=?")->execute([$i]); $pdo->prepare("DELETE FROM inspectors WHERE id=?")->execute([$i]); }
    foreach ($ids['usr'] as $i) $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$i]);
    foreach ($ids['off'] as $i) $pdo->prepare("DELETE FROM offices WHERE id=?")->execute([$i]);
}

// ---- wiring & docs ----------------------------------------------------------------------
t_ok(strpos($src('index.php'), "require __DIR__ . '/lib/rescap.php';") !== false, 'lib/rescap.php is loaded by the front controller');
t_ok(strpos($src('lib/schedboard.php'), "if (function_exists('rc_tabs')) { rc_tabs(\$active); return; }") !== false, '1 · the scheduling tab strip is Availability · Capacity · Register · Board');
t_ok(strpos($src('views/ops/_sxw_ui.php'), 'function sxw_kpi_html(') !== false && substr_count($src('views/ops/availability.php') . $src('views/ops/capacity_outlook.php') . $src('views/ops/schedule_register.php'), 'sxw_kpi(') === 12,
     'Look · four KPI cards on each screen, all the one KPI card (sxw_kpi)');
t_ok(strpos($src('../docs/04-flows/coordinator.md'), 'Owner, 3 Dec 2026 — Availability · Capacity · Register') !== false
  && strpos($src('../docs/04-flows/asst_manager.md'), 'Availability · Capacity · Register') !== false
  && strpos($src('../docs/05-ui-ux-blueprint.md'), 'resource screens') !== false
  && strpos($src('../docs/02-permission-matrix.md'), '/schedule-register') !== false,
     'Docs and code agree (coordinator, assistant manager, blueprint, permission matrix)');
