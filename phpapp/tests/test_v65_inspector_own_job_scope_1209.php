<?php
// ============================================================================
//  The assigned inspector opens their own job, whichever office it is run from.
//
//  Owner, 9 Dec 2026 (opstest): "When inspector of Mumbai on test copy opens the
//  allocated call to prepare the job he is unable to open the job it shows
//  outside your scope." The job was on an Ahmedabad order (AHM-ORBIT-…), the
//  Mumbai inspector was allocated to it, My Jobs listed it — and opening it said
//  "This job is outside your office / branch scope".
//
//  Why: the job page checked only the office running the job. The module gate
//  already lets an assigned inspector in to their own job (job_owned_by_me), and
//  the close step already skips the branch check for them — the page itself was
//  the one step that still refused. The fix lets the job's OWN inspector (main
//  inspector or a per-day visit) open it; nobody else gains anything: a Mumbai
//  inspector who is NOT on the job is still refused.
//
//  Driven as REAL logins through the production dispatcher.
// ============================================================================
t_section('the assigned inspector opens their own job, whichever office runs it');

$root   = dirname(__DIR__);
$engine = $GLOBALS['__test_engine'] ?? 'sqlite';
$env    = $engine === 'sqlite'
    ? 'DB_DRIVER=sqlite SQLITE_PATH=' . escapeshellarg((string) getenv('SQLITE_PATH'))
    : 'DB_DRIVER=mysql DB_HOST=' . escapeshellarg((string) getenv('DB_HOST')) . ' DB_NAME=' . escapeshellarg((string) getenv('DB_NAME'))
      . ' DB_USER=' . escapeshellarg((string) getenv('DB_USER')) . ' DB_PASS=' . escapeshellarg((string) getenv('DB_PASS'));
$drive = function ($uid, $route, array $get = [], array $needles = []) use ($root, $env) {
    $cmd = $env . ' php ' . escapeshellarg($root . '/tests/_sales_route_worker.php') . ' ' . (int) $uid . ' ' . escapeshellarg($route)
         . ' GET ' . escapeshellarg(json_encode((object) $get)) . ' ' . escapeshellarg('{}') . ' ' . escapeshellarg(json_encode($needles));
    $raw = (string) shell_exec($cmd . ' 2>&1');
    foreach (array_reverse(explode("\n", trim($raw))) as $l) { $d = json_decode(trim($l), true); if (is_array($d)) return $d; }
    return ['flash' => [], 'done' => 'no-json', 'error' => substr($raw, 0, 300), 'has' => []];
};
$said = fn($r) => implode(' | ', array_map(fn($f) => (string)($f['text'] ?? ''), $r['flash'] ?? [])) . (isset($r['error']) ? ' [' . $r['error'] . ']' : '');
$refused = fn($r) => strpos($said($r), 'outside your office') !== false;

$pdo = db();
$tag = 'ioj' . getmypid();
$ahm = (int) (ops_val("SELECT id FROM offices WHERE is_ahmedabad=1 LIMIT 1") ?: 0);
if (!$ahm) { $pdo->prepare("INSERT INTO offices (name, is_ahmedabad) VALUES (?,1)")->execute(['IOJ Ahmedabad ' . $tag]); $ahm = (int) $pdo->lastInsertId(); }
$pdo->prepare("INSERT INTO offices (name, is_ahmedabad) VALUES (?,0)")->execute(['IOJ Mumbai ' . $tag]);
$mum = (int) $pdo->lastInsertId();

// Two Mumbai inspectors: Ravi is on the job, Sunil is not.
$mkIns = function ($name) use ($pdo, $mum, $tag) {
    $pdo->prepare("INSERT INTO inspectors (name) VALUES (?)")->execute([$name . ' ' . $tag]);
    $iid = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO users (username, first_name, last_name, email, role, inspector_id, is_active, is_superuser, home_office_id)
                   VALUES (?,?,?,?,'INSPECTOR',?,1,0,?)")->execute([$tag . '_' . strtolower($name), $name, 'Ioj', '', $iid, $mum]);
    return [$iid, (int) $pdo->lastInsertId()];
};
[$raviIns, $RAVI]  = $mkIns('Ravi');
[$sunilIns, $SUNIL] = $mkIns('Sunil');
[$daysIns, $DAYS]  = $mkIns('Divya');   // on the job for one day only (a per-day visit)

// An Ahmedabad order, run by Ahmedabad, with the Mumbai inspector allocated.
$pdo->prepare("INSERT INTO calls (call_code, ibo_office_id, executing_office_id) VALUES (?,?,?)")->execute(['AHM-IOJ-' . $tag, $ahm, $ahm]);
$call = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO jobs (job_code, call_id, inspector_id, executing_office_id, created_at) VALUES (?,?,?,?,?)")
    ->execute(['JOB-IOJ-' . $tag, $call, $raviIns, $ahm, date('c')]);
$job = (int) $pdo->lastInsertId();
// The same, with the executing office left blank (read as Ahmedabad by the scope rule).
$pdo->prepare("INSERT INTO jobs (job_code, call_id, inspector_id, executing_office_id, created_at) VALUES (?,?,?,NULL,?)")
    ->execute(['JOB-IOJ2-' . $tag, $call, $raviIns, date('c')]);
$jobBlank = (int) $pdo->lastInsertId();
try { $pdo->prepare("INSERT INTO job_visits (job_id, inspector_id, visit_date) VALUES (?,?,?)")->execute([$job, $daysIns, date('Y-m-d')]); }
catch (Throwable $e) { t_ok(false, 'could not add a per-day visit: ' . $e->getMessage()); }

$code = 'JOB-IOJ-' . $tag;

$r = $drive($RAVI, 'job', ['id' => $job], [$code]);
t_ok(!$refused($r), 'the Mumbai inspector allocated to an Ahmedabad job is NOT told it is outside their scope (' . $said($r) . ')');
t_ok(!empty($r['has'][$code]), 'their job page is drawn, with the job number on it');

$r = $drive($RAVI, 'job', ['id' => $jobBlank], ['JOB-IOJ2-' . $tag]);
t_ok(!$refused($r) && !empty($r['has']['JOB-IOJ2-' . $tag]), 'the same when the job has no executing office recorded (' . $said($r) . ')');

$r = $drive($DAYS, 'job', ['id' => $job], [$code]);
t_ok(!$refused($r) && !empty($r['has'][$code]), 'an inspector on the job for one day (a per-day visit) opens it too (' . $said($r) . ')');

// Nobody else gains anything.
$r = $drive($SUNIL, 'job', ['id' => $job], [$code]);
t_ok(empty($r['has'][$code]), 'a Mumbai inspector who is NOT on the job still cannot open it');

// The page's own source: the owner exception sits on the scope check, nowhere wider.
$ops = (string) file_get_contents($root . '/lib/ops.php');
t_ok(preg_match("/ops_require\\(job_owned_by_me\\(\\(int\\)\\\$job\\['id'\\]\\)\\s*\\|\\|\\s*scope_allows\\(\\\$job\\['executing_office_id'\\]/", $ops) === 1,
    'the job page: its own inspector, or someone whose branch covers the office running it');

// The QAP / ITP the inspector reads while preparing the job: their own job's file opens; another's does not.
try {
    $pdo->prepare("INSERT INTO job_qaps (job_id, file_name, mime, data) VALUES (?,?,?,?)")->execute([$job, 'qap-' . $tag . '.pdf', 'application/pdf', 'x']);
    $qap = (int) $pdo->lastInsertId();
    $_SESSION['uid'] = $RAVI; current_user(true); ua(true);
    t_ok(job_qap_authorized($qap) !== null, 'the job\'s own inspector opens its QAP / ITP file');
    $_SESSION['uid'] = $SUNIL; current_user(true); ua(true);
    t_ok(job_qap_authorized($qap) === null, 'an inspector not on the job cannot open it');
    unset($_SESSION['uid']); current_user(true); ua(true);
} catch (Throwable $e) { t_ok(false, 'QAP check could not run: ' . $e->getMessage()); }

$idm = (string) file_get_contents($root . '/lib/idems.php');
t_ok(strpos($idm, "if (function_exists('job_scope_require') && !job_owned_by_me(\$jobId)) job_scope_require(\$j, 'attach documents to');") !== false,
    'attaching a QAP: the branch is checked for everyone except the job\'s own inspector');
t_ok(strpos($idm, "if (function_exists('job_scope_require') && !job_owned_by_me((int)\$f['job_id']))") !== false,
    'removing a QAP: the same');
t_ok(strpos($idm, "ops_require(job_qap_can(), 'You cannot attach QAP / ITP documents.');") !== false,
    'who may attach a QAP at all is unchanged');
$tr = (string) file_get_contents($root . '/lib/trust.php');
t_ok(strpos($tr, "|| (function_exists('job_owned_by_me') && job_owned_by_me((int)\$v['job_id'])),") !== false,
    'a check-in photo: the job\'s own inspector sees it too');
