<?php

namespace App\Support\Backup;

use App\Support\LocalTime;
use App\Support\Schema\Tables;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Writes a gzip-compressed SQL dump of the database using PHP only (no mysqldump needed on shared hosting).
 *
 * 96A: only the tables of Kasmin (Tables::own()) – with a prefix of the tables those with it, without one those its
 * migrations create. A database shared with other applications keeps their tables out of the backup, so a restore never
 * brings back or replaces them either.
 */
class DatabaseBackup
{
    /** Last line of a complete backup. */
    public const END = '-- End of backup';

    public function create(string $label): string
    {
        $connection = DB::connection();
        $driver = $connection->getDriverName();
        $relative = trim((string) config('kasmin.backup_path'), '/').'/kasmin-'.$label.'-'.LocalTime::now()->format('Ymd-His').'.sql.gz';
        $absolute = Storage::disk('local')->path($relative);
        @mkdir(dirname($absolute), 0700, true);

        // Written under another name first, so an interrupted backup is never mistaken for a complete one.
        $part = $absolute.'.part';
        $gz = gzopen($part, 'wb6');
        if ($gz === false) {
            throw new RuntimeException("Cannot write backup file {$absolute}");
        }
        @chmod($part, 0600);

        $write = function (string $sql) use ($gz, $absolute): void {
            if (gzwrite($gz, $sql) !== strlen($sql)) {
                throw new RuntimeException("Cannot write backup file {$absolute}"); // e.g. disk full
            }
        };
        $mysql = $driver !== 'sqlite';
        // The time in UTC: DatabaseRestore::writtenInUtc() tells by it a backup of 0.64 or later from one of an older version.
        $write("-- Kasmin database backup ({$driver}), ".now()->utc()->toIso8601String()."\n");
        // 96A: the prefix of the tables, for the message of a restore into an installation with another one.
        $write('-- Table prefix: '.(Tables::prefix() === '' ? '(none)' : Tables::prefix())."\n");
        // Without this, restoring stops at the first table that refers to a later one.
        $write($mysql ? "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n" : "PRAGMA foreign_keys=OFF;\n");
        // 0.64.2: TIMESTAMP columns (before the change to UTC of package 11 has run) are read in UTC here; restored with
        // mysql or phpMyAdmin, a session in another time zone would otherwise move each of their values by its offset.
        if ($mysql && $this->hasTimestampColumns()) {
            $write("SET time_zone='+00:00';\n");
        }

        try {
            // One transaction: all tables are read at the same point in time.
            $connection->transaction(function () use ($driver, $write, $connection) {
                foreach (Tables::own() as $table) {
                    $physical = Tables::prefix().$table; // the builder below adds the prefix itself
                    $write("\n".$this->createStatement($driver, $physical).";\n");
                    $query = DB::table($table);
                    $columns = Schema::getColumnListing($table);
                    // A complete order, otherwise rows could be missed or doubled between two chunks.
                    foreach (in_array('id', $columns, true) ? ['id'] : $columns as $column) {
                        $query->orderBy($column);
                    }
                    $query->chunk(500, function ($rows) use ($write, $physical, $connection) {
                        foreach ($rows as $row) {
                            $values = array_map(
                                fn ($v) => $v === null ? 'NULL' : $connection->getPdo()->quote((string) $v),
                                (array) $row,
                            );
                            $columns = implode(',', array_map(fn ($c) => '`'.$c.'`', array_keys((array) $row)));
                            $write("INSERT INTO `{$physical}` ({$columns}) VALUES (".implode(',', $values).");\n");
                        }
                    });
                }
            });
            $write("\n".($mysql ? "SET FOREIGN_KEY_CHECKS=1;\n" : "PRAGMA foreign_keys=ON;\n").self::END."\n");
            gzclose($gz);
        } catch (\Throwable $e) {
            @unlink($part);

            throw $e;
        }
        rename($part, $absolute);

        return $absolute;
    }

    /** Whether a table of Kasmin still has a TIMESTAMP column (MariaDB/MySQL, before the change to UTC). */
    private function hasTimestampColumns(): bool
    {
        $rows = DB::select("SELECT DISTINCT TABLE_NAME AS name FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = database() AND DATA_TYPE = 'timestamp'");
        foreach ($rows as $row) {
            $name = ((array) $row)['name'] ?? null;
            if (is_string($name) && Tables::isOwn($name)) {
                return true;
            }
        }

        return false;
    }

    protected function createStatement(string $driver, string $table): string
    {
        if ($driver === 'sqlite') {
            return (string) DB::table('sqlite_master')->where('name', $table)->value('sql');
        }
        $row = (array) DB::selectOne("SHOW CREATE TABLE `{$table}`");

        return 'DROP TABLE IF EXISTS `'.$table."`;\n".array_values($row)[1];
    }
}
