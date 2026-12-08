<?php
// Database connection, schema creation, admin bootstrap and first-run seed.

// The app's clock is India time — set before anything reads the time (lib/timezone.php).
require_once __DIR__ . '/timezone.php';

// The database "epoch" — a counter bumped every time db(true) switches the live
// connection to a different store (choosing a company at login, provisioning a
// new company, pushing a change into a company). The per-request, run-once
// migration/seed guards key off this instead of a plain process-static, so a
// SECOND database opened in the same process (a fresh company's first request,
// or "Log in as") gets its FULL schema built too — the guards were "spent" on
// the first database otherwise, which left the company's own database empty and
// its login broken on multi-worker hosting right after a deploy.
function db_epoch() { return (int) ($GLOBALS['__db_epoch'] ?? 0); }

// How long a SQLite writer waits for the single database-wide write lock before
// giving up. SQLite's own default is ZERO — it does not wait at all — which is
// why two writers that never truly conflicted could still produce "database is
// locked". Five seconds is far longer than any write this application makes and
// far shorter than any human would notice.
//
// SQLITE ONLY. MariaDB is the authoritative production engine and has its own
// lock-wait handling; nothing here touches it. The value can be overridden with
// the SQLITE_BUSY_TIMEOUT environment variable so a test can prove the setting
// is really being applied rather than assumed.
if (!defined('SQLITE_BUSY_TIMEOUT_SEC')) {
    $__sbt = getenv('SQLITE_BUSY_TIMEOUT');
    define('SQLITE_BUSY_TIMEOUT_SEC', ($__sbt !== false && $__sbt !== '' && (int) $__sbt >= 0) ? (int) $__sbt : 5);
    unset($__sbt);
}
// WAL — READERS AND THE WRITER NO LONGER BLOCK EACH OTHER (owner's test copy,
// 29 Nov 2026: "SQLSTATE[HY000]: General error: 5 database is locked" when the
// test users signed in). In SQLite's default rollback-journal mode a page that is
// still READING (a dashboard, a long list) stops anybody else from SAVING; the
// save waits the busy timeout above and is then refused — a sign-in, which saves
// the sign-in time and a History line, was refused that way. Write-ahead logging
// (WAL) lets reads carry on while one write is saved, which is the mode SQLite
// itself recommends for a web application. The mode is stored in the database
// file, so this is a no-op once set; it adds two small companion files beside it
// (-wal, -shm) that belong with it. A host whose disk cannot do WAL (a network
// share) simply stays in the old mode. SQLITE_WAL=0 turns it off.
if (!defined('SQLITE_WAL')) {
    $__w = getenv('SQLITE_WAL');
    define('SQLITE_WAL', !($__w !== false && $__w !== '' && in_array(strtolower((string) $__w), ['0', 'off', 'no', 'false'], true)));
    unset($__w);
}

function db($reset = false) {
    static $pdo = null;
    static $epoch = 0;
    // Additive: db(true) drops the cached connection so the NEXT db() rebuilds
    // it from config — used when a company is chosen at login and the live
    // database must switch to that company's own store. No existing caller
    // passes an argument, so this changes nothing for them.
    if ($reset) { $pdo = null; $epoch++; $GLOBALS['__db_epoch'] = $epoch; unset($GLOBALS['__db_driver']); return null; }
    if (!isset($GLOBALS['__db_epoch'])) $GLOBALS['__db_epoch'] = $epoch;
    if ($pdo) return $pdo;
    $cfg = require __DIR__ . '/../config.php';
    $d = $cfg['db'];
    //  DEF-24 (21 Nov 2026): remember which engine THIS connection is, so
    //  db_driver() never has to re-read config.php — re-reading it re-resolves
    //  the company and overwrote the active one ($GLOBALS['__tenant']) mid-run.
    $GLOBALS['__db_driver'] = (string) $d['driver'];
    if ($d['driver'] === 'sqlite') {
        $pdo = new PDO('sqlite:' . $cfg['sqlite_path']);
        // SQLITE TAKES ONE DATABASE-WIDE WRITE LOCK, AND WITHOUT A BUSY TIMEOUT
        // IT DOES NOT WAIT FOR IT. A second writer that arrives while the first
        // is mid-transaction is refused instantly with "database is locked",
        // even though the first would have finished in milliseconds. That is
        // not a real conflict — it is impatience, and it made concurrent tests
        // report failures that say nothing about the code under test.
        //
        // A timeout makes the second writer WAIT for the lock instead of giving
        // up on it. It changes nothing about who wins or what is written: the
        // writes still serialise exactly as before. MariaDB is unaffected — it
        // has its own lock-wait handling and is the authoritative engine.
        //  ONE mechanism, not two. PDO's ATTR_TIMEOUT *is* SQLite's busy
        //  timeout — setting the PRAGMA as well was a duplicate that changed
        //  nothing, and two interchangeable lines mean neither can be tested:
        //  removing either one left the behaviour intact. A mutation proved it.
        try { $pdo->setAttribute(PDO::ATTR_TIMEOUT, SQLITE_BUSY_TIMEOUT_SEC); } catch (Throwable $e) {}
        if (SQLITE_WAL) {
            try {
                if (strtolower((string) $pdo->query('PRAGMA journal_mode')->fetchColumn()) !== 'wal') $pdo->query('PRAGMA journal_mode=WAL')->fetchColumn();
                //  NORMAL is the setting SQLite pairs with WAL: still safe if the app or PHP stops
                //  mid-save; only a power cut at that instant can lose that last save.
                $pdo->exec('PRAGMA synchronous=NORMAL');
            } catch (Throwable $e) { /* stays in the old mode — never a reason to fail the page */ }
        }
    } else {
        $dsn = "mysql:host={$d['host']};dbname={$d['name']};charset=utf8mb4";
        // Every CREATE TABLE in this application omits a charset, so each table
        // takes the DATABASE default. On a host where that default is latin1 —
        // still common on cPanel — a rupee sign, a curly quote or any non-Latin
        // name is silently replaced with "?" as it is written, and no amount of
        // reading it back correctly will recover it. This makes new tables land
        // as utf8mb4 whatever the database default says.
        //
        // A SHARED MySQL SERVER MOMENTARILY OUT OF SLOTS SHOULD NOT BE AN ERROR
        // PAGE. "Too many connections" (1040) and "can't connect" (2002) on a
        // crowded host clear within a second, so we wait a beat and try again
        // rather than turning a half-second spike into a dead screen. Crucially
        // the wait happens BEFORE we hold any connection, so retrying costs the
        // shared server nothing. A real fault — wrong password (1045), unknown
        // database (1049) — is not transient and is thrown at once, unretried.
        $attempt = 0;
        while (true) {
            try { $pdo = new PDO($dsn, $d['user'], $d['pass']); break; }
            catch (PDOException $e) {
                $m = $e->getMessage();
                $transient = strpos($m, '1040') !== false || strpos($m, '2002') !== false || strpos($m, '1203') !== false;
                if (!$transient || ++$attempt >= 3) throw $e;
                usleep($attempt * 350000);   // 0.35s, then 0.70s — no DB slot held meanwhile
            }
        }
        // Belt to the DSN's braces, and the part that actually fixes new tables:
        // set the session's default charset so CREATE TABLE without an explicit
        // charset inherits utf8mb4 rather than whatever the database was made
        // with. Wrapped because a locked-down host may refuse SET, and a refused
        // charset must not stop the application from starting.
        try { $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci"); } catch (Throwable $e) {}
        // The whole application — schema, queries and the demo seed — is authored
        // against SQLite, which is typeless and lenient: an empty string '' is a
        // fine stand-in for a blank date or number. Modern MySQL/MariaDB defaults
        // to STRICT_TRANS_TABLES + NO_ZERO_DATE, which REJECT those rows outright,
        // so a seed block (or a real form save) that stores '' in a DATE/INT column
        // fails on production MySQL though it worked on the dev sandbox — the demo
        // "coverage" board showed exactly this (a handful of modules loading empty).
        // Relax the session to match the engine the code was written for. This is
        // a per-connection setting, so it changes nothing on the server itself, and
        // it is wrapped because a locked-down host may refuse SET.
        //
        // PIPES_AS_CONCAT: the app is authored in SQLite's dialect, where `||`
        // concatenates strings (e.g. first_name || ' ' || last_name). MySQL/MariaDB
        // default to reading `||` as a logical OR, which turns a person's name into
        // "0" on those servers. Turning on PIPES_AS_CONCAT — and ONLY that flag, so
        // STRICT_TRANS_TABLES / NO_ZERO_DATE stay OFF as before — makes every such
        // query behave identically on MySQL and SQLite, with no query rewrites.
        try { $pdo->exec("SET SESSION sql_mode = 'PIPES_AS_CONCAT'"); } catch (Throwable $e) {}
    }
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    return $pdo;
}

// Drop the cached connection so the next db() call reconnects from config. Used
// when the live company changes within a request (single-URL login). Additive.
function db_reset() { db(true); }

//  The engine of the live connection. Read once when the connection is made
//  (db()), never by re-running config.php: config.php also re-resolves the
//  company from the web address / session and writes it to $GLOBALS['__tenant'],
//  so calling it here (46 places) silently swapped the company a background run
//  or an owner-console walk had selected — and with it the plan limits that
//  company is held to (DEF-24). Before the first connection it falls back to
//  config, exactly as before.
function db_driver() {
    if (isset($GLOBALS['__db_driver']) && $GLOBALS['__db_driver'] !== '') return $GLOBALS['__db_driver'];
    $keep = $GLOBALS['__tenant'] ?? null;
    $cfg = require __DIR__ . '/../config.php';
    if ($keep !== null) $GLOBALS['__tenant'] = $keep;
    return $cfg['db']['driver'];
}

// Auto-increment primary key clause for both engines.
function pk_clause() {
    return db_driver() === 'sqlite'
        ? 'INTEGER PRIMARY KEY AUTOINCREMENT'
        : 'INT AUTO_INCREMENT PRIMARY KEY';
}

// ---- Columns that hold an uploaded file ------------------------------------
//  Uploads are held in the row, base64-encoded, so a move between servers takes
//  the files with the records. Base64 costs a third more than the raw bytes,
//  and MySQL's MEDIUMTEXT stops at 16,777,215 — so a file at the 12 MB upload
//  limit encodes to 16,777,216 characters and misses by a single byte. Worse,
//  MySQL outside strict mode TRUNCATES rather than complains: the file is
//  stored broken and nobody finds out until somebody opens it months later.
//  SQLite has no such ceiling, which is why this never showed up in testing.
//  LONGTEXT (4 GB) removes the ceiling; the upload limit stays the real cap.
const FILE_COLUMNS = [
    ['job_bills',        'file_data'],
    ['person_documents', 'file_data'],
    ['quote_files',      'file_data'],
    ['crm_templates',    'file_data'],
    ['report_files',     'data'],
    ['report_templates', 'file_data'],
    ['endorsement_files','data'],
    ['vouchers',         'supporting_file'],
];

// True while any of them is still the narrow type. Asserted by the boot probe,
// because a column that merely needs widening is not a *missing* column and
// nothing else would ever notice.
function file_columns_pending() {
    if (db_driver() === 'sqlite') return false;      // TEXT is unbounded there
    try {
        foreach (FILE_COLUMNS as [$t, $c]) {
            $q = db()->prepare("SHOW COLUMNS FROM `$t` LIKE ?");
            $q->execute([$c]);
            $row = $q->fetch();
            if ($row && stripos((string)($row['Type'] ?? ''), 'longtext') === false) return true;
        }
    } catch (Throwable $e) { return false; }          // table not built yet
    return false;
}

function widen_file_columns() {
    if (db_driver() === 'sqlite') return;
    foreach (FILE_COLUMNS as [$t, $c]) {
        try { db()->exec("ALTER TABLE `$t` MODIFY `$c` LONGTEXT"); }
        catch (Throwable $e) { /* table not built yet, or already wide */ }
    }
}

function ensure_schema() {
    $pdo = db();
    $pk = pk_clause();
    $tables = [
        "CREATE TABLE IF NOT EXISTS users (
            id $pk, username VARCHAR(150) UNIQUE, password_hash VARCHAR(255),
            first_name VARCHAR(120) DEFAULT '', last_name VARCHAR(120) DEFAULT '',
            email VARCHAR(200) DEFAULT '', role VARCHAR(40) DEFAULT 'ADMIN',
            is_superuser INT DEFAULT 0, is_active INT DEFAULT 1)",
        "CREATE TABLE IF NOT EXISTS business_partners (
            id $pk, code VARCHAR(60), legal_name VARCHAR(255), display_name VARCHAR(255) DEFAULT '',
            is_client INT DEFAULT 0, is_vendor INT DEFAULT 0, is_subcontractor INT DEFAULT 0,
            client_type VARCHAR(40) DEFAULT '', industry VARCHAR(40) DEFAULT '',
            ownership_type VARCHAR(40) DEFAULT '', status VARCHAR(20) DEFAULT 'ACTIVE',
            parent_id INT NULL, gstin VARCHAR(20) DEFAULT '', pan VARCHAR(15) DEFAULT '',
            cin VARCHAR(30) DEFAULT '', tan VARCHAR(15) DEFAULT '', msme_udyam VARCHAR(40) DEFAULT '',
            state VARCHAR(60) DEFAULT '', website VARCHAR(255) DEFAULT '', description TEXT,
            created_at VARCHAR(30) DEFAULT '')",
        "CREATE TABLE IF NOT EXISTS partner_contacts (
            id $pk, partner_id INT, address_id INT NULL, name VARCHAR(150), designation VARCHAR(120) DEFAULT '',
            department VARCHAR(120) DEFAULT '', email VARCHAR(200) DEFAULT '',
            mobile VARCHAR(40) DEFAULT '', phone VARCHAR(40) DEFAULT '', is_primary INT DEFAULT 0)",
        "CREATE TABLE IF NOT EXISTS partner_addresses (
            id $pk, partner_id INT, address_type VARCHAR(30) DEFAULT 'REGISTERED',
            label VARCHAR(150) DEFAULT '', line1 VARCHAR(255) DEFAULT '', line2 VARCHAR(255) DEFAULT '',
            city VARCHAR(120) DEFAULT '', state VARCHAR(120) DEFAULT '', pincode VARCHAR(15) DEFAULT '',
            country VARCHAR(80) DEFAULT 'India', is_primary INT DEFAULT 0)",
        "CREATE TABLE IF NOT EXISTS partner_registrations (
            id $pk, partner_id INT, doc_type VARCHAR(20) DEFAULT 'GSTIN', number VARCHAR(60) DEFAULT '',
            valid_to VARCHAR(20) DEFAULT '', notes VARCHAR(200) DEFAULT '')",
        "CREATE TABLE IF NOT EXISTS partner_notes (
            id $pk, partner_id INT, note TEXT, author_name VARCHAR(150) DEFAULT '',
            created_at VARCHAR(30) DEFAULT '')",
        "CREATE TABLE IF NOT EXISTS partner_contracts (
            id $pk, partner_id INT, contract_number VARCHAR(64), title VARCHAR(200) DEFAULT '',
            value DECIMAL(16,2) NULL, start_date VARCHAR(20) DEFAULT '', end_date VARCHAR(20) DEFAULT '',
            is_active INT DEFAULT 1, notes VARCHAR(255) DEFAULT '')",
        "CREATE TABLE IF NOT EXISTS partner_purchase_orders (
            id $pk, partner_id INT, contract_id INT NULL, po_number VARCHAR(64) DEFAULT '',
            po_type VARCHAR(20) DEFAULT 'REGULAR', title VARCHAR(200) DEFAULT '', value DECIMAL(16,2) NULL,
            start_date VARCHAR(20) DEFAULT '', end_date VARCHAR(20) DEFAULT '', is_active INT DEFAULT 1,
            notes VARCHAR(255) DEFAULT '')",
        "CREATE TABLE IF NOT EXISTS po_line_items (
            id $pk, purchase_order_id INT, description VARCHAR(200), item_type VARCHAR(20) DEFAULT 'MANDAY',
            quantity DECIMAL(12,2) DEFAULT 0, rate DECIMAL(12,2) NULL, consumed DECIMAL(12,2) DEFAULT 0)",
        "CREATE TABLE IF NOT EXISTS partner_relationships (
            id $pk, partner_id INT, related_id INT, relation_type VARCHAR(20) DEFAULT 'OTHER',
            notes VARCHAR(255) DEFAULT '')",
    ];
    foreach ($tables as $sql) $pdo->exec($sql);
}

// The existing columns of a table, as a name => true map. Lets a dynamic
// INSERT/UPDATE skip a column that is missing on a partially-uploaded install
// (some files new, some old) instead of crashing the whole save with "Unknown
// column". The column is added on the next boot() migrate, so this is only a
// safety net for the brief window of a piecemeal upload.
function table_columns($table) {
    static $cache = [];
    if (isset($cache[$table])) return $cache[$table];
    $pdo = db(); $out = [];
    try {
        if (db_driver() === 'sqlite') {
            foreach ($pdo->query("PRAGMA table_info(`$table`)")->fetchAll() as $c) $out[(string)$c['name']] = true;
        } else {
            foreach ($pdo->query("SHOW COLUMNS FROM `$table`")->fetchAll() as $c) $out[(string)$c['Field']] = true;
        }
    } catch (Throwable $e) { /* unknown table → empty map, caller falls back */ }
    return $cache[$table] = $out;
}

// Keep only the field names that really exist as columns on $table. Returns the
// list unchanged when introspection finds nothing (so a mis-detected table never
// blanks a save). Use for dynamic column lists on partially-upgraded installs.
function existing_columns_only($table, array $fields) {
    $have = table_columns($table);
    if (!$have) return $fields;
    return array_values(array_filter($fields, fn($f) => isset($have[$f])));
}

// Add a column to an existing table if it's missing (safe on upgrades).
function ensure_column($table, $col, $def) {
    $pdo = db();
    if (db_driver() === 'sqlite') {
        foreach ($pdo->query("PRAGMA table_info($table)")->fetchAll() as $c) {
            if ($c['name'] === $col) return;
        }
    } else {
        $q = $pdo->prepare("SHOW COLUMNS FROM `$table` LIKE ?");
        $q->execute([$col]);
        if ($q->fetch()) return;
    }
    try {
        $pdo->exec("ALTER TABLE $table ADD COLUMN $col $def");
    } catch (Throwable $e) {
        // Idempotent: if the column already exists (e.g. two requests both ran
        // boot() at once, or the check raced the add), that's fine — swallow the
        // "duplicate column" error (MySQL 1060 / SQLSTATE 42S21). Re-throw the rest.
        $m = $e->getMessage();
        if (stripos($m, 'duplicate column') === false && strpos($m, '1060') === false && strpos($m, '42S21') === false) throw $e;
    }
}


// ===========================================================================
//  DATABASE-ENFORCED UNIQUENESS OVER A COMPUTED KEY
//  Phase 6 · Batch 3 corrective (A1 · A6 · Q24 · §5 · §6)
//
//  A rule kept in PHP is a rule a second writer can race, a retry can repeat and
//  a future caller can forget. These helpers move the rule into the database: a
//  GENERATED column computes the key from the row itself, and a UNIQUE index over
//  it makes the illegal state unrepresentable. No writer has to remember.
//
//  Why this lives here rather than in each module: the same three mistakes were
//  made independently in two places, so the mechanism is written once.
//
//  A6 — the defect these helpers exist to end. SQLite's `PRAGMA table_info` does
//  NOT list generated columns. Code that asked it "is my column already there?"
//  was told "no" on every boot, re-ran the ALTER, the ALTER failed with
//  "duplicate column", the handler said `continue` — and the UNIQUE INDEX behind
//  it was skipped forever. The protection silently never existed.
//  `PRAGMA table_xinfo` does list them. So:
//    · detection and repair are separate steps, never one `try`;
//    · a failed ALTER is re-checked before it is believed;
//    · the index is verified to EXIST before the guard reports success;
//    · the outcome of every guard is recorded where a human can read it.
//  A safety migration that cannot be completed must be visible. It must never
//  report success.
// ===========================================================================

/**
 * Column names on a table INCLUDING generated/virtual columns, on either engine.
 *
 * Deliberately NOT merged into table_columns(): that one feeds write paths,
 * which must keep NOT seeing generated columns — you cannot INSERT into one.
 * This is for schema migration only.
 */
function table_columns_incl_generated($table) {
    $pdo = db(); $out = [];
    try {
        if (db_driver() === 'sqlite') {
            //  table_xinfo, not table_info: the latter omits generated columns,
            //  which is the whole of defect A6.
            foreach ($pdo->query("PRAGMA table_xinfo(`$table`)")->fetchAll() as $c) $out[] = (string)$c['name'];
        } else {
            $q = $pdo->prepare("SELECT column_name AS name FROM information_schema.columns
                                 WHERE table_schema = DATABASE() AND table_name = ?");
            $q->execute([$table]);
            foreach ($q->fetchAll() as $c) $out[] = (string)$c['name'];
        }
    } catch (Throwable $e) { return []; }
    return $out;
}

/** Does this table exist and can it be read? */
function table_is_readable($table) {
    try { db()->query("SELECT COUNT(*) FROM `$table`")->fetchColumn(); return true; }
    catch (Throwable $e) { return false; }
}

/** Index names on a table, on either engine. */
function table_index_names($table) {
    $pdo = db(); $out = [];
    try {
        if (db_driver() === 'sqlite') {
            foreach ($pdo->query("PRAGMA index_list(`$table`)")->fetchAll() as $r) $out[] = (string)$r['name'];
        } else {
            $q = $pdo->prepare("SELECT DISTINCT index_name AS n FROM information_schema.statistics
                                 WHERE table_schema = DATABASE() AND table_name = ?");
            $q->execute([$table]);
            foreach ($q->fetchAll() as $r) $out[] = (string)$r['n'];
        }
    } catch (Throwable $e) { return []; }
    return $out;
}

/**
 * The ledger of database-enforced guards.
 *
 * Its purpose is honesty. Without it a skipped constraint is invisible: the boot
 * succeeds, the screens work, and nothing anywhere says that the rule protecting
 * the data is not actually installed. Each guard records what it wanted, what
 * happened, and when — so "is the primary-contact rule really enforced on this
 * workspace?" has an answer that is read rather than assumed.
 */
function schema_guard_migrate() {
    static $doneAt = -1;
    if ($doneAt === db_epoch()) return;
    try {
        db()->exec("CREATE TABLE IF NOT EXISTS schema_guards (
            guard VARCHAR(64) PRIMARY KEY, table_name VARCHAR(64) DEFAULT '',
            column_name VARCHAR(64) DEFAULT '', expr_hash VARCHAR(40) DEFAULT '',
            state VARCHAR(12) DEFAULT '', detail VARCHAR(400) DEFAULT '',
            checked_at VARCHAR(40) DEFAULT '')");
        $doneAt = db_epoch();
    } catch (Throwable $e) { /* recorded on the next attempt */ }
}

/** Read one guard's last recorded outcome, or null. */
function schema_guard_read($guard) {
    schema_guard_migrate();
    try {
        $q = db()->prepare("SELECT * FROM schema_guards WHERE guard=?");
        $q->execute([$guard]);
        return $q->fetch() ?: null;
    } catch (Throwable $e) { return null; }
}

/** Record what a guard actually achieved. */
function schema_guard_write($guard, $table, $col, $hash, $state, $detail = '') {
    schema_guard_migrate();
    try {
        db()->prepare("DELETE FROM schema_guards WHERE guard=?")->execute([$guard]);
        db()->prepare("INSERT INTO schema_guards (guard,table_name,column_name,expr_hash,state,detail,checked_at)
                       VALUES (?,?,?,?,?,?,?)")
            ->execute([$guard, $table, $col, $hash, $state, substr((string)$detail, 0, 400), date('c')]);
    } catch (Throwable $e) { /* the guard's own bookkeeping must never break a boot */ }
}

/** Every guard that is not fully installed — for an operator, and for tests. */
function schema_guards_not_ok() {
    schema_guard_migrate();
    try {
        $r = db()->query("SELECT * FROM schema_guards WHERE state <> 'OK'")->fetchAll();
        return $r ?: [];
    } catch (Throwable $e) { return []; }
}

/** Values of $col held by more than one row — i.e. what blocks the unique index. */
function generated_key_collisions($table, $col, $limit = 20) {
    $limit = max(1, (int)$limit);
    try {
        return db()->query("SELECT `$col` AS v, COUNT(*) n FROM `$table`
                             WHERE `$col` IS NOT NULL GROUP BY `$col` HAVING COUNT(*) > 1 LIMIT $limit")->fetchAll() ?: [];
    } catch (Throwable $e) { return []; }
}

/**
 * Make $table carry generated column $col computing $expr, with a UNIQUE index
 * $index over it. Idempotent: run it once, twice, after a partial failure or
 * after a restart and it converges on the same schema.
 *
 * $reconcile is an optional callable invoked ONCE when existing rows collide.
 * It is the caller's deterministic, non-destructive repair — this helper never
 * invents one, never deletes a row and never picks a survivor by itself.
 *
 * Returns:
 *   'OK'       column and unique index are both verified present
 *   'ABSENT'   the table does not exist yet — nothing to guard, not a failure
 *   'DIRTY'    the key exists but live rows collide, so the index was NOT built
 *   'FAILED'   the protection could not be established
 * Every outcome but 'ABSENT' is recorded in schema_guards.
 */
function ensure_unique_generated_index($table, $col, $expr, $index, ?callable $reconcile = null) {
    $pdo  = db();
    $hash = sha1(strtolower(preg_replace('/\s+/', ' ', trim($expr))));
    if (!table_is_readable($table)) return 'ABSENT';

    $haveCol = in_array($col, table_columns_incl_generated($table), true);

    //  The stored key was computed by an older rule (e.g. before e-mail keys
    //  learned to TRIM). Rebuild it rather than leave a key that no longer means
    //  what the code thinks it means. Dropping a GENERATED column destroys no
    //  data: every value in it is derived from columns that stay.
    //  No ledger entry means this key predates the ledger, so nothing records
    //  which rule computed it — and a key whose rule is unknown cannot be
    //  trusted to mean what the code now thinks it means. Rebuild it once; from
    //  then on the entry answers the question.
    $prev = schema_guard_read($index);
    if ($haveCol && (!$prev || (string)$prev['expr_hash'] !== $hash)) {
        try { $pdo->exec("DROP INDEX " . (db_driver() === 'sqlite' ? "`$index`" : "`$index` ON `$table`")); } catch (Throwable $e) {}
        try { $pdo->exec("ALTER TABLE `$table` DROP COLUMN `$col`"); $haveCol = false; } catch (Throwable $e) {}
        if ($haveCol && in_array($col, table_columns_incl_generated($table), true) === false) $haveCol = false;
    }

    if (!$haveCol) {
        $type = db_driver() === 'sqlite' ? 'TEXT' : 'VARCHAR(255)';
        try {
            $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$col` $type GENERATED ALWAYS AS ($expr) VIRTUAL");
        } catch (Throwable $e) {
            //  A6: do NOT believe the exception. Two boots racing each other both
            //  ALTER, one loses, and the loser's column is present all the same.
            //  Ask the schema, not the error — and carry on to the index, which
            //  is the part that actually protects anything.
            if (!in_array($col, table_columns_incl_generated($table), true)) {
                schema_guard_write($index, $table, $col, $hash, 'FAILED',
                    'The uniqueness key could not be added: ' . $e->getMessage());
                return 'FAILED';
            }
        }
        if (!in_array($col, table_columns_incl_generated($table), true)) {
            schema_guard_write($index, $table, $col, $hash, 'FAILED', 'The uniqueness key is still not present after ALTER.');
            return 'FAILED';
        }
    }

    //  Rows that already collide. The index cannot be built over them, and
    //  failing the boot for data we found here would be worse than the gap — so
    //  the caller gets one chance to repair it deterministically, and if it
    //  still collides the guard says so out loud instead of pretending.
    $bad = generated_key_collisions($table, $col);
    if ($bad && $reconcile !== null) {
        try { $reconcile($table, $col, $bad); } catch (Throwable $e) {}
        $bad = generated_key_collisions($table, $col);
    }
    if ($bad) {
        schema_guard_write($index, $table, $col, $hash, 'DIRTY',
            count($bad) . ' existing key(s) are held by more than one row, so the rule is not yet enforced here.');
        return 'DIRTY';
    }

    if (!in_array($index, table_index_names($table), true)) {
        try { $pdo->exec("CREATE UNIQUE INDEX `$index` ON `$table` (`$col`)"); }
        catch (Throwable $e) { /* verified below — the error is not the evidence */ }
    }
    //  Verify. "CREATE INDEX did not throw" is not the same fact as "the index is
    //  there", and it is the second one that protects the data.
    if (!in_array($index, table_index_names($table), true)) {
        schema_guard_write($index, $table, $col, $hash, 'FAILED', 'The unique index could not be created.');
        return 'FAILED';
    }
    schema_guard_write($index, $table, $col, $hash, 'OK', '');
    return 'OK';
}

// Idempotent: create tables, apply column migrations.
function migrate() {
    ensure_schema();
    ensure_column('partner_contacts', 'address_id', 'INT NULL');
}

function ensure_admin() {
    $cfg = require __DIR__ . '/../config.php';
    $pdo = db();
    $u = $pdo->prepare("SELECT id FROM users WHERE username = ?");
    $u->execute([$cfg['admin']['user']]);
    $hash = password_hash($cfg['admin']['pass'], PASSWORD_DEFAULT);
    if ($row = $u->fetch()) {
        // Keep the admin a superuser and active, but do NOT overwrite the
        // password here. This used to re-hash the config password on every
        // boot, which meant an unrelated code upload could silently reset a
        // password the admin had chosen in the app. Applying the config
        // password is now a deliberate, change-detected step in
        // admin_sync_from_config(), so it happens when — and only when — the
        // config password actually changes.
        $pdo->prepare("UPDATE users SET is_superuser=1, is_active=1, role='ADMIN' WHERE id=?")
            ->execute([$row['id']]);
    } else {
        $pdo->prepare("INSERT INTO users (username,password_hash,role,is_superuser,is_active,email)
            VALUES (?,?,?,1,1,?)")
            ->execute([$cfg['admin']['user'], $hash, 'ADMIN', 'admin@mghaiapps.com']);
        // A brand-new install still holds the shared factory-default password
        // from config.php. Flag the freshly created admin to replace it before
        // doing anything else (enforced in index.php). This affects ONLY a newly
        // created admin — one who later sets their own password clears the flag
        // through the normal change-password flow, and existing installs are
        // never touched because we only reach here when the admin did not exist.
        try {
            $nid = $pdo->prepare("SELECT id FROM users WHERE username=?");
            $nid->execute([$cfg['admin']['user']]);
            if ($id = $nid->fetchColumn())
                $pdo->prepare("UPDATE users SET must_change_pwd=1 WHERE id=?")->execute([$id]);
        } catch (Throwable $e) { /* column may not exist on a very early boot; harmless */ }
    }
}

// Apply the admin password from config.php the moment it CHANGES — reliably,
// and without the heavy schema probe. The recurring "config password won't let
// me in" came from ensure_admin() running only when the code fingerprint moved:
// edit the password in config.php and, if no code file's size or timestamp
// happened to change, nothing applied it and the old password stayed live.
// This runs on every request but does real work only when the config
// credentials differ from what was last applied (otherwise a single indexed
// settings read). It never touches a password changed inside the app, because
// that leaves the config signature unchanged.
function admin_sync_from_config() {
    // NEVER inside a company workspace. The config admin credential belongs to the
    // control install (the platform owner); syncing it into a company would reset
    // that company's own owner login to the platform password on every request.
    if (function_exists('current_tenant') && current_tenant() !== '') return;
    try {
        $cfg  = require __DIR__ . '/../config.php';
        $user = (string) ($cfg['admin']['user'] ?? 'admin');
        $pass = (string) ($cfg['admin']['pass'] ?? '');
        if ($user === '' || $pass === '') return;
        $sig  = md5($user . "\x00" . $pass);
        $seen = null;
        try { $seen = ops_val("SELECT svalue FROM settings WHERE skey='admin_cfg_sig'"); }
        catch (Throwable $e) { return; }             // no settings table yet — boot() will handle it
        if ($seen === $sig) return;                  // config password unchanged since last applied
        $pdo  = db();
        $hash = password_hash($pass, PASSWORD_DEFAULT);
        $q = $pdo->prepare("SELECT id FROM users WHERE username=?");
        $q->execute([$user]);
        $id = $q->fetchColumn();
        if ($id) {
            $pdo->prepare("UPDATE users SET password_hash=?, is_superuser=1, is_active=1, role='ADMIN' WHERE id=?")->execute([$hash, $id]);
            try { $pdo->prepare("UPDATE users SET must_change_pwd=0 WHERE id=?")->execute([$id]); } catch (Throwable $e) {}
        } else {
            $pdo->prepare("INSERT INTO users (username,password_hash,role,is_superuser,is_active,email) VALUES (?,?, 'ADMIN', 1,1,?)")
                ->execute([$user, $hash, 'admin@mghaiapps.com']);
        }
        @setting_set('admin_cfg_sig', $sig);
        if (function_exists('idems_log')) idems_log('user', $id ?: null, 'ADMIN_CONFIG_SYNC', ['field' => $user]);
    } catch (Throwable $e) { /* never let this break the page */ }
}

// One-shot admin recovery from a file — for a non-technical admin who is locked
// out and cannot run a command. They create "reset-admin.txt" in the app folder
// (cPanel File Manager, point and click) with the new password on the first
// line; the next page load reads it, sets the password, and DELETES the file.
// Requires file access to the server, which is the same trust level as holding
// config.php, so it needs no in-app permission and shows nothing in the browser.
function admin_recovery_from_file() {
    $file = __DIR__ . '/../reset-admin.txt';
    if (!is_file($file)) return;                     // the common case: cheap and silent
    $new = trim((string) @file_get_contents($file));
    @unlink($file);                                  // gone whether or not the reset succeeds
    try {
        $cfg  = require __DIR__ . '/../config.php';
        $user = (string) ($cfg['admin']['user'] ?? 'admin');
        if ($new === '') $new = (string) ($cfg['admin']['pass'] ?? '');   // empty file = reset to config
        if ($new === '') return;
        $pdo  = db();
        $hash = password_hash($new, PASSWORD_DEFAULT);
        $row  = $pdo->prepare("SELECT id FROM users WHERE username=?");
        $row->execute([$user]);
        if ($id = $row->fetchColumn()) {
            $pdo->prepare("UPDATE users SET password_hash=?, is_superuser=1, is_active=1 WHERE id=?")->execute([$hash, $id]);
            try { $pdo->prepare("UPDATE users SET must_change_pwd=0, pwd_changed_at=? WHERE id=?")->execute([date('c'), $id]); } catch (Throwable $e) {}
        } else {
            $pdo->prepare("INSERT INTO users (username,password_hash,role,is_superuser,is_active,email) VALUES (?,?, 'ADMIN', 1,1,?)")
                ->execute([$user, $hash, 'admin@example.com']);
        }
        if (function_exists('idems_log')) idems_log('user', null, 'ADMIN_RECOVERY_FILE', ['field' => $user]);
    } catch (Throwable $e) { /* never let recovery break the page */ }
}

function auto_seed() {
    // A client company must NEVER receive EXAACT's demo clients and vendors — a
    // fresh company workspace starts with no business partners at all.
    if (function_exists('current_tenant') && current_tenant() !== '') return;
    //  Nor the DEMO site (owner, 8 Dec 2026): a visiting client must never see the company's
    //  own list of clients and vendors there. It holds only the demo's made-up names.
    if (!empty($GLOBALS['APP_DEMO_COPY']) || (string) getenv('OPS_DEMO_COPY') === '1') return;
    $pdo = db();
    // Seeded once, and remembered. Without the flag this ran again the moment
    // the table was empty — which is exactly the state right after somebody
    // deliberately cleared the clients and vendors, so they came straight back
    // and the delete looked as though it had not worked.
    try { if (ops_val("SELECT svalue FROM settings WHERE skey='partners_seeded'")) return; } catch (Throwable $e) {}
    $n = (int)$pdo->query("SELECT COUNT(*) FROM business_partners")->fetchColumn();
    if ($n > 0) { @setting_set('partners_seeded', '1'); return; }
    $file = __DIR__ . '/../data/seed_data.json';
    if (!is_file($file)) return;
    $data = json_decode(file_get_contents($file), true);
    $byNorm = [];
    $ins = $pdo->prepare("INSERT INTO business_partners (code,legal_name,is_client,is_vendor,status,created_at) VALUES (?,?,?,?, 'ACTIVE', ?)");
    $findMax = function($token) use ($pdo) {
        $q = $pdo->prepare("SELECT code FROM business_partners WHERE code LIKE ? ORDER BY code DESC LIMIT 1");
        $q->execute(["GEN-$token-%"]);
        $last = $q->fetchColumn();
        return $last ? ((int)substr($last, strrpos($last, '-') + 1)) + 1 : 1;
    };
    $ensure = function($name, $isClient, $isVendor) use (&$byNorm, $pdo, $ins, $findMax) {
        $key = normalize_name($name);
        if (isset($byNorm[$key])) {
            $id = $byNorm[$key];
            $pdo->prepare("UPDATE business_partners SET is_client=is_client|?, is_vendor=is_vendor|? WHERE id=?")
                ->execute([$isClient, $isVendor, $id]);
            return;
        }
        $token = short_token($name);
        $seq = $findMax($token);
        $code = sprintf("GEN-%s-%04d", $token, $seq);
        $ins->execute([$code, substr($name, 0, 255), $isClient, $isVendor, date('c')]);
        $byNorm[$key] = $pdo->lastInsertId();
    };
    $pdo->beginTransaction();
    foreach (($data['clients'] ?? []) as $name) $ensure($name, 1, 0);
    foreach (($data['vendors'] ?? []) as $row) $ensure(is_array($row) ? $row['name'] : $row, 0, 1);
    $pdo->commit();
}

// The whole schema build/upgrade, in one ordered pass. $withSeeds distinguishes
// the two callers that share this exact sequence:
//   boot()        — fresh install / full run: schema DDL *and* the seed data
//                   (master lists, expense heads, module dropdowns, demo rows).
//   migrate_all() — a code upgrade on an existing database: run every schema
//                   migration so any newly added table/column is created, but
//                   NEVER re-seed (re-seeding could resurrect master data an
//                   admin has deliberately cleared). The migrations are all
//                   idempotent DDL (ensure_column / ensure_table), so this is
//                   safe to run on every deploy.
// Keeping ONE sequence means a migration added in future is picked up by both
// paths automatically — the blind spot that left `team_role` unmigrated cannot
// recur.
function run_schema($withSeeds = true) {
    migrate();
    if (function_exists('ops_migrate')) { ops_migrate(); if ($withSeeds) ops_seed(); }
    if (function_exists('lk_migrate')) { lk_migrate(); if ($withSeeds) lk_seed(); }
    // M3 — the controlled-vocabulary layer sits directly on the lookup engine,
    // so it is created immediately after it.
    if (function_exists('vocab_migrate')) vocab_migrate();
    if (function_exists('access_migrate')) access_migrate();
    if (function_exists('crm_migrate')) crm_migrate();   // after lookups exist (masters)
    if (function_exists('idems_migrate')) idems_migrate();   // IDEMS report engine
    if (function_exists('urfe_migrate')) urfe_migrate();     // URFE — universal report foundation (shared field/section library, metadata)
    if (function_exists('uire_migrate')) uire_migrate();     // UIRE — universal inspection engine (inspection-type master + criteria library)
    if (function_exists('urade_migrate')) urade_migrate();   // URADE — universal release/acceptance engine (eligibility rules + release masters)
    if (function_exists('uvae_migrate')) uvae_migrate();     // UVAE — universal vendor assessment engine (assessment-type master + criteria library)
    if (function_exists('uvaae_migrate')) uvaae_migrate();   // UVAAE — universal vendor audit / MS-audit engine (audit-type master + audit criteria library + conclusion rules)
    if (function_exists('services_migrate')) services_migrate(); // Service Scope engine — service independence, activation & override (catalog + per-scope + optional dependencies)
    if (function_exists('pdso_migrate')) pdso_migrate();
    if (function_exists('sp_migrate')) sp_migrate();         // Shifts and special-day rates (owner, 4 Dec 2026)
    if (function_exists('dc_migrate')) dc_migrate();         // Deputation changes (owner, 4 Dec 2026): extend / end early / suspend / change or add an engineer     // PDSO — project deputation & site operations (gap-filler on the existing deputation/job spine: lifecycle, mobilization, manpower, site registers, timesheet, client approval, deputation reports)
    if (function_exists('ncdca_migrate')) ncdca_migrate();   // NCDCA — universal issue engine (elevates NCR+CAPA: issue types, deviation/concession/waiver, dispute, due-date extension, issue reports)
    if (function_exists('attend_migrate')) attend_migrate();
    if (function_exists('cvp_migrate')) cvp_migrate();       // CVP Phase 10 — Client & Vendor Portal (confidentiality spine + vendor portal + external issue loop + notifications + governance)
    if (function_exists('tapi_migrate')) tapi_migrate();     // TAPI Phase 11 — Analytics & Performance Intelligence (KPI master + safe formula engine + metric registry)
    if (function_exists('tapi_score_migrate')) tapi_score_migrate();  // TAPI targets + management scorecard + threshold alerts
    if (function_exists('tapi_gov_migrate')) tapi_gov_migrate();      // TAPI KPI versioning + period snapshots/closure + Phase-12 metadata
    if (function_exists('tosrm_migrate_d')) tosrm_migrate_d(); // TOSRM Phase 9 — service-request lifecycle + assignment lifecycle + readiness/confirmation/competence + SLA/TAT/delay/recurring/capacity (chains A→B→C→D)
    elseif (function_exists('tosrm_migrate')) tosrm_migrate();
    if (function_exists('tosrm_xo_migrate')) tosrm_xo_migrate();  // TOSRM exception tools (folded into the request lifecycle)
    if (function_exists('pc_migrate')) pc_migrate();              // project costing header + role/cost-head lines
    if (function_exists('orgadmin_migrate')) orgadmin_migrate();   // office tree + heads
    if (function_exists('contracts_migrate')) contracts_migrate();  // contract validity gates
    if (function_exists('security_migrate')) security_migrate();    // password age, second factor
    if (function_exists('compliance_migrate')) compliance_migrate(); // incident register, consent, data requests
    if (function_exists('costing_migrate')) costing_migrate();       // salary + overhead allocation to Business Units
    if (function_exists('joblock_migrate')) joblock_migrate();       // close-on-time lock
    if (function_exists('po_migrate')) po_migrate();                 // an order remembers its quotation
    if (function_exists('pochain_migrate')) pochain_migrate();       // order chain — other POs on an inspection call (owner, 25 Nov 2026)
    if (function_exists('ch_migrate')) ch_migrate();                 // costing-head library and templates (owner, 9 Nov 2026)
    widen_file_columns();                                            // uploads need LONGTEXT, not MEDIUMTEXT
    if (function_exists('bills_migrate')) bills_migrate();             // chargeable expenses + their bills
    if (function_exists('billable_migrate')) billable_migrate();       // Revamp P4 — Billable Event ledger (operational→commercial bridge)
    if (function_exists('ms_migrate')) ms_migrate();                   // Billing by milestones on a quotation / contract (owner, 12 Nov 2026)
    if (function_exists('connect_taxonomy_migrate')) { connect_taxonomy_migrate(); connect_taxonomy_seed(); }  // Connect K0 — marketplace industry taxonomy (idempotent, insert-if-empty)
    if (function_exists('connect_qualtax_migrate')) { connect_qualtax_migrate(); connect_qualtax_seed(); }     // Connect K13 / #2 — qualification & role taxonomy (ITI→MBA ladder; idempotent, insert-if-empty)
    if (function_exists('connect_tax_graph_migrate')) { connect_tax_graph_migrate(); if (function_exists('connect_tax_generalize')) connect_tax_generalize(); }  // Connect K0+ — build the unified taxonomy graph from the flat masters (idempotent, marker-guarded)
    if (function_exists('connect_geo_migrate')) { connect_geo_migrate(); if (function_exists('connect_geo_seed')) connect_geo_seed(); }  // Connect K-GEO — structured location master + mobility columns (idempotent)
    if (function_exists('connect_cred_migrate')) connect_cred_migrate();  // Connect K0+ — passport certifications & project experience (idempotent)
    if (function_exists('connect_passport_migrate')) connect_passport_migrate();  // Connect K1 — inspectors.passport_token (public passport share key)
    if (function_exists('connect_market_migrate')) connect_market_migrate();      // Connect K2a — cx_requirements + cx_applications (marketplace)
    if (function_exists('connect_ratings_migrate')) connect_ratings_migrate();    // Connect K9 — cx_ratings (two-way marketplace ratings)
    if (function_exists('connect_disputes_migrate')) connect_disputes_migrate();  // Connect K9b — cx_disputes (marketplace disputes)
    if (function_exists('connect_rating_disputes_migrate')) connect_rating_disputes_migrate(); // Review & Reputation — cx_rating_disputes
    if (function_exists('connect_govern_migrate')) connect_govern_migrate();      // Connect K10 — cx_terms + cx_readiness (Part-F F1/F3)
    if (function_exists('connect_pro_migrate')) connect_pro_migrate();            // Connect A1 — cx_professionals (self-registered freelancer pool)
    if (function_exists('connect_qualtax_augment_professional')) connect_qualtax_augment_professional();  // #2 — add ITI→MBA profile columns once cx_professionals exists
    if (function_exists('connect_geo_augment_professional')) connect_geo_augment_professional();  // Connect K-GEO — structured base/mobility columns on cx_professionals (after the table exists)
    if (function_exists('connect_verify_migrate')) connect_verify_migrate();                              // Connect K14 / #3 — cx_verifications + verified_at (after cx_professionals exists)
    if (function_exists('connect_privacy_migrate')) connect_privacy_migrate();                            // Connect K0+ — professional privacy columns + contact-reveal grants (after cx_professionals)
    if (function_exists('connect_hiring_migrate')) connect_hiring_migrate();                              // Connect K0+ — client saved-search table for the hiring home
    if (function_exists('connect_identity_migrate')) connect_identity_migrate();                          // Connect K0+ — professional↔inspector identity link ledger (after both person tables)
    if (function_exists('connect_client_bench_migrate')) connect_client_bench_migrate();                  // Connect K0+ — client private bench / roster (demand-side)
    if (function_exists('connect_deploy_migrate')) connect_deploy_migrate();                              // Connect K0+ — award→deployment bridge columns on jobs (after jobs + pdso)
    if (function_exists('connect_reqtemplates_migrate')) connect_reqtemplates_migrate();                  // Connect K0+ — saved requirement templates (client reuse)
    if (function_exists('connect_msg_migrate')) connect_msg_migrate();                                    // Connect K15 / #4 — cx_messages + cx_message_reads (in-app messaging)
    if (function_exists('connect_channels_migrate')) { connect_channels_migrate(); connect_channels_seed(); } // Connect K16 / #5 — channel templates + outbound log + consent (after cx_professionals)
    if (function_exists('connect_bench_migrate')) connect_bench_migrate();                                    // Connect K18 / #7 — cx_bench + cx_bench_alloc (agency private roster)
    if (function_exists('connect_engage_migrate')) connect_engage_migrate();                                  // Connect K20 — cx_engagements (booking basis on award)
    if (function_exists('connect_engv_migrate')) connect_engv_migrate();                                      // Connect K21 — cx_engagement_vouchers + lines (inclusive/exclusive claims)
    if (function_exists('connect_crew_migrate')) connect_crew_migrate();          // Connect M10 — cx_positions (crew manifest)
    if (function_exists('connect_org_migrate')) connect_org_migrate();            // Connect B0 — cx_organisations (org accounts + entitlements)
    if (function_exists('connect_cap_migrate')) connect_cap_migrate();            // Connect — cx_org_capabilities (multi-select company capabilities)
    if (function_exists('mkt_plans_migrate')) mkt_plans_migrate();                // Marketplace subscription plans & limits (Super-Admin owned)
    if (function_exists('mkt_subs_migrate')) mkt_subs_migrate();                  // Marketplace subscriptions, access & usage
    if (function_exists('mkt_credits_migrate')) mkt_credits_migrate();            // Marketplace credit packs (top-ups when limits exhaust)
    if (function_exists('mkt_pay_migrate')) mkt_pay_migrate();                    // Marketplace payment capture (Razorpay orders)
    if (function_exists('mkt_escrow_migrate')) mkt_escrow_migrate();              // Marketplace escrow lifecycle (hold → release/refund)
    if (function_exists('mkt_rules_migrate')) mkt_rules_migrate();                // Compliance rule master (versioned, effective-dated)
    if (function_exists('mkt_fees_migrate')) mkt_fees_migrate();                  // Marketplace fee-rule engine
    if (function_exists('mkt_ledger_migrate')) mkt_ledger_migrate();              // Financial ledger + state machine
    if (function_exists('mkt_billing_migrate')) mkt_billing_migrate();            // Subscription lifecycle + coupons
    if (function_exists('tenant_signup_migrate')) tenant_signup_migrate();        // Public workspace signup inbox (tenant_requests → PENDING → approve)
    if (function_exists('pdso_gate_migrate')) pdso_gate_migrate();                // Stage 7 — dep_gate_pass (mobilization gate pass)
    if (function_exists('books_migrate')) books_migrate();             // ensure the books ledger tables exist before anything stamps them
    if (function_exists('engagement_migrate')) engagement_migrate();   // Revamp — first-class Engagement entity (additive; dual-read with contract_number)
    if (function_exists('competence_migrate')) competence_migrate();   // required certificates gate allocation
    if (function_exists('equipment_migrate')) equipment_migrate();     // measuring & test equipment, §6.2
    if (function_exists('samples_migrate')) samples_migrate();         // §7.2 inspection items & samples
    if (function_exists('methods_migrate')) methods_migrate();         // §7.1 controlled method & standard library
    if (function_exists('drules_migrate')) drules_migrate();           // §7.4 decision rules & acceptance criteria
    if (function_exists('cdocs_migrate')) cdocs_migrate();             // §8.3 controlled documents
    if (function_exists('risks_migrate')) risks_migrate();             // §8.5 risks & opportunities
    if (function_exists('retention_migrate')) retention_migrate();     // §8.4 record-retention schedule
    if (function_exists('disclosure_migrate')) disclosure_migrate();   // §4.2 public-disclosure consent
    if (function_exists('sat_migrate')) sat_migrate();                 // ISO 9001 §9.1.2 customer satisfaction
    if (function_exists('competence_spine_migrate')) competence_spine_migrate();
    if (function_exists('competence_cycle_migrate')) competence_cycle_migrate();  // basis, review cycle, witnessing interval  // authorisation matrix, §6.1
    if (function_exists('impartiality_migrate')) impartiality_migrate();  // §4.1 threats & declarations
    if (function_exists('identity_migrate')) identity_migrate();
    if (function_exists('sv_migrate')) sv_migrate();                   // marketing site visits (owner, 7 Dec 2026)
    if (function_exists('dep_relief_migrate')) dep_relief_migrate();
    if (function_exists('pitem_migrate')) pitem_migrate();             // product to inspect (owner, 8 Dec 2026)
    if (function_exists('preq_migrate')) preq_migrate();               // portal request: new vendor + documents (owner, 8 Dec 2026)   // person leaving a deputation (owner, 7 Dec 2026)
    if (function_exists('assets_migrate')) assets_migrate();           // kit issued to engineers — stamps, safety gear, devices
    if (function_exists('sitedoc_migrate')) sitedoc_migrate();         // what a site demands before the gate opens       // passports & IDs, held under DPDP guardrails
    if (function_exists('complaints_migrate')) complaints_migrate();   // §7.5 complaints, §7.6 appeals
    if (function_exists('capa_migrate')) capa_migrate();
    if (function_exists('ncr_migrate')) ncr_migrate();
    if (function_exists('hwp_migrate')) hwp_migrate();                 // hold / witness points — first-class intervention points
    if (function_exists('conf_migrate')) conf_migrate();
    if (function_exists('act_migrate')) act_migrate();
    if (function_exists('leads_migrate')) leads_migrate();               // leads, pipelines, configurable stages                   // the activity spine — Customer 360 reads this                // §4.2 undertakings, client NDAs, breaches                 // the event, before the corrective action               // §8.7 nonconformity & corrective action
    if (function_exists('opp_migrate')) opp_migrate();
    if (function_exists('sx_more_migrate')) sx_more_migrate();      // Simple Sales: sales_targets (per person, per month; history kept)                 // opportunities — the deal, distinct from the quotation
    if (function_exists('books_migrate')) books_migrate();             // invoices, receipts, allocations, credit notes
    if (function_exists('booksbridge_migrate')) booksbridge_migrate(); // MGH Books connector: outbox + link columns
    if (function_exists('licissue_migrate')) licissue_migrate();       // Super Admin licence console: issued_licences
    if (function_exists('licbeat_migrate')) licbeat_migrate();         // self-hosted install heartbeats
    if (function_exists('cforms_migrate')) cforms_migrate();           // no-code custom forms + custom_records
    if (function_exists('fd_migrate')) fd_migrate();                   // Form Designer — per-company field overrides
    if (function_exists('cockpit_migrate')) cockpit_migrate();         // Company Setup Cockpit — business capabilities
    if (function_exists('saas_entitlement_ensure')) saas_entitlement_ensure(); // grandfather existing tenants onto their paid module ceiling
    if (function_exists('billing_migrate')) billing_migrate();         // SaaS billing/subscriptions
    if (function_exists('form_tokens_migrate')) form_tokens_migrate(); // CSRF form tokens
    if (function_exists('login_attempts_migrate')) login_attempts_migrate(); // brute-force throttle
    if (function_exists('geofence_migrate')) geofence_migrate();       // site coordinates on party + job, geofenced attendance
    if (function_exists('dt_migrate')) dt_migrate();                   // per-user register settings (columns, page size)
    if (function_exists('gate_migrate')) gate_migrate();               // approval rules standing between a deal and a stage
    if (function_exists('ads_migrate')) ads_migrate();                 // Ads Pro link: imported leads, cached spend, sync log
    if (function_exists('ads_sync_migrate')) ads_sync_migrate();       // the outbox, and the link columns two-way sync needs
    if (function_exists('sso_migrate')) sso_migrate();                 // single sign-on handoffs, accepted and refused
    if (function_exists('audits_migrate')) audits_migrate();           // §8.8 internal audit, §8.9 management review
    if (function_exists('datacontrol_migrate')) datacontrol_migrate(); // §7.11 control of data & information (2026)
    if (function_exists('trust_migrate')) trust_migrate();             // evidence bound to place and time
    if (function_exists('mp_migrate')) mp_migrate();                   // Missed arrival / departure requests (owner, 5 Dec 2026) — after site_visits exists
    if (function_exists('team_role_backfill_by_role')) team_role_backfill_by_role();   // RC-03 (owner, 5 Dec 2026, B1) — once: unmarked people take their kind from their login role
    if (function_exists('cc_migrate')) cc_migrate();                   // Cancel · Hold · Resume — call_notices / call_notice_to (owner, 6 Dec 2026)
    if (function_exists('visit_migrate')) visit_migrate();             // Combined visit (owner, 5–6 Dec 2026) — jobs.visit_code / visit_travel
    if (function_exists('ioc_migrate')) ioc_migrate();                 // XC-05 (owner, 5 Dec 2026) — ioc_entries: the inter-office credit booked at invoicing
    if (function_exists('ioc_backfill_once')) ioc_backfill_once();     // XC-05 (owner, 5 Dec 2026) — once: live invoices issued before the rule get their credit booking
    if (function_exists('portal_migrate')) portal_migrate();
    if (function_exists('rcr_migrate')) rcr_migrate();                   // the client's answer to an issued report           // the client's own sign-in, its own table
    if (function_exists('sched_migrate')) sched_migrate();           // engagement shapes, holidays by office, visits
    if (function_exists('req_groups_migrate')) req_groups_migrate();  // 1c — requisition deployment groups (headcount + reporting contact + site)
    if (function_exists('recruitpipe_migrate')) recruitpipe_migrate(); // Phase 2 — configurable recruitment pipelines + stages
    if (function_exists('rver_migrate')) rver_migrate();          // Gate 2 — requirement versions + change proposals (hiring request + requisition)
    if (function_exists('crev_migrate')) crev_migrate();          // Gate 3 — requirement reviews raised on candidates by a stricter approved version
    if (function_exists('position_migrate')) position_migrate();       // Phase 3 — position master + requisition.position_id
    if (function_exists('recruit_iv_migrate')) recruit_iv_migrate();   // Phase 4 — interviews + candidate_docs
    if (function_exists('comp_migrate')) comp_migrate();               // Phase 5.1A — salary_component_defs (configurable compensation)
    if (function_exists('recruit_offer_migrate')) recruit_offer_migrate(); // Phase 5 — salary_structures + hr_discussions + job_offers
    if (function_exists('doc_tpl_migrate')) doc_tpl_migrate();          // Phase 5.1B — doc_templates (configurable letters)
    // M3 — requisition structure (quantity, start_date, department_id and the rest)
    // was created lazily, only once somebody opened a requisition route. A fresh
    // install therefore had a requisitions table that did not yet carry the
    // columns the requisition screens need. It is additive and epoch-guarded, so
    // running it at boot is idempotent and makes the schema deterministic.
    if (function_exists('req_migrate')) req_migrate();                 // M2 finding: was route-triggered only
    if (function_exists('reqf_migrate')) reqf_migrate();               // M3 — multi-vacancy fulfilment columns
    if (function_exists('hreq_migrate')) hreq_migrate();               // M4 — the hiring request layer
    if (function_exists('appr_migrate')) appr_migrate();               // Phase 6 — configurable approval rules/levels/requests/steps
    if (function_exists('vappr_migrate')) vappr_migrate();             // Branch batch R5 — voucher_approval_log + voucher chain columns
    if (function_exists('exp_migrate')) exp_migrate();                 // Expenses Phase 1 — expense_bands, periods, line flags, band/effective-from rates
    if (function_exists('rasg_migrate')) rasg_migrate();               // M5 — the recruiter accountability ledger
    if (function_exists('rful_migrate')) rful_migrate();               // Phase 4 — multi-source fulfilment allocations
    if (function_exists('careers_migrate')) careers_migrate();         // Phase 7 — requisitions.careers_published/careers_summary
    if (function_exists('workspace_migrate')) workspace_migrate();     // Configurable role workspaces — users.start_route
    if (function_exists('jd_migrate')) jd_migrate();                   // Auto job-description — requisitions.responsibilities
    if (function_exists('tally_migrate')) tally_migrate();             // what has already been handed to Tally
    if (function_exists('tasks_migrate')) tasks_migrate();             // Phase 3 §26 — persisted user tasks
    if (function_exists('pwreset_migrate')) pwreset_migrate();         // self-service forgot/reset password tokens
    if (function_exists('webhookq_migrate')) webhookq_migrate();       // Phase 3 §50 — generic integration queue
    // Register every remaining dropdown as an editable master list. Runs last:
    // it needs the base lists seeded and the CRM/IDEMS constants loaded.
    if ($withSeeds && function_exists('lk_register_module_lists')) lk_register_module_lists();
    // Remove any dropdown lists a hosted workspace accumulated for modules its
    // plan does not include (e.g. inspection / vendor / NCR lists in a recruitment
    // copy). Self-healing: if that module is later bought, its setup re-creates
    // the list. Never touches the control / single-business install.
    if ($withSeeds && function_exists('lk_prune_offplan_lists')) lk_prune_offplan_lists();
    // Correct the people lists' CONTENT for a recruitment workspace seeded on an
    // older build with the inspection defaults (Inspector/Engineer designations,
    // etc.). Only touches an untouched shipped default; never the control install.
    if ($withSeeds && function_exists('lk_fix_recruitment_content')) lk_fix_recruitment_content();
    // SaaS control plane — the cross-company directory used by single-URL login
    // and the super-admin console. Additive; empty on a single-company install.
    if (function_exists('saas_tenants_migrate')) saas_tenants_migrate();
    if (function_exists('selfserve_migrate')) selfserve_migrate();      // self-serve trial facts, sign-up codes, orders, deletions log
    if (function_exists('saas_payments_migrate')) saas_payments_migrate();   // company payments: refunds, second payments, order columns (lib/saas_payments.php)
    //  Batch 3 · Q26 — the queue a public sign-up lands in when the organisation
    //  is already ours. Built here rather than on first use, so a workspace that
    //  has never had such a sign-up still has somewhere to put the first one.
    if (function_exists('connect_access_request_migrate')) connect_access_request_migrate();
    if (function_exists('call_seq_migrate')) call_seq_migrate();     // release 3 — the call number's two running counters (lib/numbering.php)
    // Secondary indexes, last of all: every table it references now exists.
    if (function_exists('indexes_migrate')) indexes_migrate();
    ensure_admin();
    if ($withSeeds) auto_seed();
    // Delivery edition (e.g. a Recruitment-only build) configures itself once,
    // on a fresh install. No marker present = the full platform, unchanged.
    if ($withSeeds && function_exists('edition_autoapply')) edition_autoapply();
}

// Fresh install / full run — schema + seed data.
function boot() { run_schema(true); }

// Code upgrade on an existing database — schema DDL only, never re-seed.
function migrate_all() { run_schema(false); }
