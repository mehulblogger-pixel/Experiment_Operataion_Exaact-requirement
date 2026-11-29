<?php
// Owner's test copy, 29 Nov 2026 — "SQLSTATE[HY000]: General error: 5 database is
// locked" (lib/db.php) when the test users signed in. In SQLite's default
// rollback-journal mode a page still READING stops anybody else from SAVING; the
// save waits the busy timeout and is refused. Write-ahead logging (WAL) lets reads
// carry on while one write is saved. These checks prove the app opens SQLite in WAL
// and that a save goes through while another connection holds a long read.
t_section('SQLite: reads never lock out a save (WAL) — "database is locked" on sign-in');

$src = (string) file_get_contents(dirname(__DIR__) . '/lib/db.php');
t_ok(strpos($src, "PRAGMA journal_mode=WAL") !== false && strpos($src, "PRAGMA synchronous=NORMAL") !== false,
     'db() switches a SQLite database to WAL (with the synchronous level SQLite pairs with it)');
t_ok(strpos($src, "getenv('SQLITE_WAL')") !== false, 'SQLITE_WAL=0 can turn it off on a host whose disk cannot do WAL');
t_ok(strpos($src, 'stays in the old mode') !== false, 'a host that refuses WAL stays in the old mode — the page never fails because of it');

if (db_driver() === 'sqlite') {
    $mode = strtolower((string) db()->query('PRAGMA journal_mode')->fetchColumn());
    t_eq($mode, 'wal', 'the database the app opened is in WAL mode');
    $path = (string) (db()->query('PRAGMA database_list')->fetch()['file'] ?? '');
    if ($path !== '' && is_file($path)) {
        // A second connection — another person's page — opens a read and keeps it open.
        $reader = new PDO('sqlite:' . $path);
        $reader->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $reader->exec('BEGIN');
        $reader->query('SELECT COUNT(*) FROM settings')->fetchColumn();
        // Meanwhile a save (like a sign-in recording its time) must not wait or fail.
        $t = microtime(true); $ok = true;
        try { setting_set('wal_probe', (string) time()); } catch (Throwable $e) { $ok = false; }
        $took = microtime(true) - $t;
        t_ok($ok && $took < 2.0, sprintf('a save goes through while another page holds a long read (%.2fs; before: refused after the 5 s wait)', $took));
        $reader->exec('COMMIT');
        $reader = null;
        try { db()->prepare("DELETE FROM settings WHERE skey='wal_probe'")->execute(); } catch (Throwable $e) {}
    } else {
        t_ok(true, 'in-memory database — the two-connection check needs a file (skipped)');
    }
} else {
    t_ok(true, 'MariaDB run — WAL is a SQLite setting (MariaDB has its own row locking)');
}
