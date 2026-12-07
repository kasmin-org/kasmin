<?php

/*
 * CI only: makes the MariaDB/MySQL test server of a job fast instead of durable (0.47).
 *
 * The data directory of the service container is already a tmpfs (--tmpfs /var/lib/mysql), so nothing reaches a disk.
 * GitHub service containers cannot get server options on the command line, so the rest is set here at runtime:
 * no flush of the redo log at every commit, no sync of the binary log, and no doublewrite buffer where the server
 * allows switching it off at runtime (MariaDB 11: OFF; MySQL 8.4: DETECT_ONLY, OFF needs a restart; MariaDB 10.11:
 * read-only, stays on). A crash of the server would lose the last second of data – irrelevant for a test database
 * that lives as long as the job. MySQL also gets a redo log of 1 GB instead of 100 MB (test review, December 2026): with four
 * test processes building schemas at the same time its log was full about 25 times per job ("Threads are unable to reserve
 * space in redo log"), and every write waited for the checkpoint; the log lives in the tmpfs, i.e. in memory.
 *
 * Usage: php tests/ci/fast-database.php <host> <port> <root password>
 */

$host = $argv[1] ?? '127.0.0.1';
$port = $argv[2] ?? '3306';
$password = $argv[3] ?? 'root';

$pdo = new PDO("mysql:host={$host};port={$port}", 'root', $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$query = function (string $sql) use ($pdo): array {
    $statement = $pdo->query($sql);

    return $statement === false ? [] : (array) $statement->fetch(PDO::FETCH_ASSOC);
};
$version = (string) ($query('SELECT VERSION() AS version')['version'] ?? '');
$mariadb = stripos($version, 'mariadb') !== false;

$settings = [
    'innodb_flush_log_at_trx_commit' => '0',
    'sync_binlog' => '0',
    'innodb_doublewrite' => $mariadb ? 'OFF' : 'DETECT_ONLY',
];
if (! $mariadb) {
    $settings['innodb_redo_log_capacity'] = (string) (1024 * 1024 * 1024); // dynamic since MySQL 8.0.30
}
foreach ($settings as $name => $value) {
    try {
        $pdo->exec("SET GLOBAL {$name} = {$value}");
    } catch (PDOException $e) {
        // e.g. innodb_doublewrite is read-only on MariaDB 10.11: the other settings still apply.
        echo "{$name}: not changed ({$e->getMessage()})\n";
    }
}

$row = $query('SELECT @@innodb_flush_log_at_trx_commit AS flush, @@sync_binlog AS sync_binlog, @@innodb_doublewrite AS doublewrite, @@log_bin AS log_bin'
    .($mariadb ? '' : ', @@innodb_redo_log_capacity AS redo_log'));
echo $version.': '.json_encode($row)."\n";
