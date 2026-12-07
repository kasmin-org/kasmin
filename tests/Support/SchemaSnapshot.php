<?php

namespace Tests\Support;

use App\Support\Schema\Tables;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\File;

/**
 * A copy of the schema the migrations build, kept in the memory of one test process (0.51).
 *
 * MySQL needs 25–30 seconds to run Kasmin's migrations (`migrate:fresh`), MariaDB about 6 and SQLite about 2, and a run
 * of the suite builds the schema about 60 times: the first test of every process, and every test class after one that
 * dropped the tables (installer, restore, hook and upgrade tests). The first build of a process runs the real migrations;
 * this class then reads back what they left – the statement that creates every table and index, and every row (settings,
 * roles, templates, the table `migrations` ...). Every later `migrate:fresh` of the same process with the same options
 * drops all tables and replays these statements and rows instead, which takes MySQL about 2 seconds.
 *
 * Since 136A the installer, demo hook and setup tests use it too: their `migrate` on a database without Kasmin's tables
 * builds the same schema as `migrate:fresh` and replays the same snapshot (SnapshotMigrateCommand), without dropping the
 * tables of other applications. An upgrade (`migrate` on a database with Kasmin's tables) always runs the real
 * migrations. A test class can switch the snapshot off (TestCase::useSchemaSnapshot, TestCase::installFromSchemaSnapshot):
 * the tests of the installer itself and of single migrations do. Views, triggers and generated columns are not copied:
 * when the migrations ever create one, no snapshot is taken and every build runs the migrations again (slower, never
 * wrong).
 */
final class SchemaSnapshot
{
    /** @var array<string, array{statements: list<string>, rows: array<string, array<int, array<string, mixed>>>}> */
    private static array $snapshots = [];

    /** How many builds of this process replayed a snapshot and how many ran the migrations (for the tests of this class). */
    public static int $restored = 0;

    public static int $migrated = 0;

    /** Whether `migrate:fresh` of the tests is running: its `migrate` runs the migrations, the snapshot is kept by it (136A). */
    public static bool $inFresh = false;

    /**
     * The key of a build: connection, database, prefix of the tables, the language of the application, the migration
     * files and the options of `migrate:fresh` – a different set of migrations or options builds something else. The
     * prefix is in every statement of the snapshot; a few migrations write texts of an empty installation in the language
     * of the application (136A: the installer tests install in German and English).
     *
     * @param  list<string>  $paths
     * @param  array<string, mixed>  $options
     */
    public static function key(Connection $connection, array $paths, array $options): string
    {
        $files = [];
        foreach (array_unique([database_path('migrations'), ...$paths]) as $path) {
            if (is_dir($path)) {
                foreach (File::files($path) as $file) {
                    $files[] = $file->getPathname().':'.$file->getSize().':'.$file->getMTime();
                }
            }
        }
        sort($files);
        ksort($options);

        $locale = config('app.locale');

        return hash('sha256', implode('|', [$connection->getName(), $connection->getDriverName(), $connection->getDatabaseName(), $connection->getTablePrefix(), is_string($locale) ? $locale : '', json_encode($options), ...$files]));
    }

    public static function has(string $key): bool
    {
        return isset(self::$snapshots[$key]);
    }

    /** Forgets one snapshot of this process, or every one (tests of this class). */
    public static function forget(?string $key = null): void
    {
        if ($key === null) {
            self::$snapshots = [];
        } else {
            unset(self::$snapshots[$key]);
        }
    }

    /** Reads back what the migrations built. Takes nothing when the schema has something the copy cannot repeat. */
    public static function capture(Connection $connection, string $key): void
    {
        self::$migrated++;
        $statements = match ($connection->getDriverName()) {
            'mysql', 'mariadb' => self::mysqlStatements($connection),
            'sqlite' => self::sqliteStatements($connection),
            default => null,
        };
        if ($statements === null) {
            return;
        }
        $rows = [];
        foreach ($statements['tables'] as $table) {
            // 96A: the names of the database, with the prefix of the tables – the query builder must not add it again.
            $rows[$table] = array_map(fn (object $row): array => (array) $row, $connection->table(self::builderName($connection, $table))->get()->all());
            if ($table === 'sqlite_sequence') {
                // only the counters of Kasmin's tables (136A)
                $rows[$table] = array_values(array_filter($rows[$table], fn (array $row): bool => in_array($row['name'] ?? null, $statements['tables'], true)));
            }
        }
        self::$snapshots[$key] = ['statements' => $statements['statements'], 'rows' => $rows];
    }

    /**
     * Builds the schema of the snapshot, with its rows. Drops every table before ($drop, as `migrate:fresh` does) or none
     * (136A: `migrate` on a database without Kasmin's tables, where tables of other applications stay).
     */
    public static function restore(Connection $connection, string $key, bool $dropViews, bool $drop = true): void
    {
        $snapshot = self::$snapshots[$key];
        $schema = $connection->getSchemaBuilder();
        if ($dropViews) {
            $schema->dropAllViews();
        }
        if ($drop) {
            $schema->dropAllTables();
        }
        $schema->withoutForeignKeyConstraints(function () use ($connection, $snapshot): void {
            foreach ($snapshot['statements'] as $statement) {
                $connection->getPdo()->exec($statement);
            }
            foreach ($snapshot['rows'] as $table => $rows) {
                if ($table === 'sqlite_sequence') {
                    // the inserts above have just written their own counters: the ones of the real build replace them
                    $connection->table(self::builderName($connection, $table))->whereIn('name', array_keys($snapshot['rows']))->delete();
                }
                // 100 rows per statement stay far below the limit of placeholders of every database.
                foreach (array_chunk($rows, 100) as $chunk) {
                    $connection->table(self::builderName($connection, $table))->insert($chunk);
                }
            }
        });
        self::$restored++;
    }

    /** 96A: the name the query builder takes for a table of the database – without the prefix, which the builder adds. */
    private static function builderName(Connection $connection, string $table): string
    {
        $prefix = $connection->getTablePrefix();

        return $prefix !== '' && str_starts_with($table, $prefix) ? substr($table, strlen($prefix)) : $table;
    }

    /**
     * MySQL and MariaDB: SHOW CREATE TABLE of every table. It keeps foreign keys, checks, the character set and the next
     * AUTO_INCREMENT value, so the ids after a restore are the ids after a real build.
     *
     * @return array{statements: list<string>, tables: list<string>}|null
     */
    private static function mysqlStatements(Connection $connection): ?array
    {
        $others = $connection->selectOne(
            "SELECT (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE <> 'BASE TABLE')
                + (SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE())
                + (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND (EXTRA LIKE '%VIRTUAL GENERATED%' OR EXTRA LIKE '%STORED GENERATED%')) AS n"
        );
        if ((int) ($others->n ?? 1) > 0) {
            return null;
        }
        /** @var list<string> $tables */
        $tables = [];
        // 96A: raw – the builder would put the prefix of the tables in front of information_schema.TABLES
        foreach ($connection->select("SELECT TABLE_NAME AS name FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME") as $row) {
            $name = (string) (((array) $row)['name'] ?? '');
            // Review before 0.66: only Kasmin's tables. Tables of another prefix left in the test database (a run without
            // DB_PREFIX before one with it) were copied and their rows replayed into the prefixed tables (duplicate keys).
            if (Tables::isOwn($name, $connection->getTablePrefix())) {
                $tables[] = $name;
            }
        }
        $statements = [];
        foreach ($tables as $table) {
            $row = (array) $connection->selectOne('SHOW CREATE TABLE '.$connection->getQueryGrammar()->wrap($table));
            $statements[] = (string) ($row['Create Table'] ?? array_values($row)[1]);
        }

        return ['statements' => $statements, 'tables' => $tables];
    }

    /**
     * SQLite: the statements in sqlite_master – tables first, then their indexes – and the counters of AUTOINCREMENT
     * (sqlite_sequence), which SQLite creates with the first such table and which takes rows like any other table. Only
     * Kasmin's tables and their indexes (136A: an installer test may have put a table of another application next to them).
     *
     * @return array{statements: list<string>, tables: list<string>}|null
     */
    private static function sqliteStatements(Connection $connection): ?array
    {
        $entries = $connection->select("SELECT type, name, tbl_name, sql FROM sqlite_master WHERE sql IS NOT NULL AND name NOT LIKE 'sqlite_%' ORDER BY CASE type WHEN 'table' THEN 0 ELSE 1 END, rowid");
        $statements = [];
        $tables = [];
        foreach ($entries as $entry) {
            if (! in_array($entry->type, ['table', 'index'], true)) {
                return null; // a view or trigger
            }
            $table = ((array) $entry)['tbl_name'] ?? null;
            if (! is_string($table) || ! Tables::isOwn($table, $connection->getTablePrefix())) {
                continue;
            }
            $statements[] = (string) $entry->sql;
            if ($entry->type === 'table') {
                $tables[] = (string) $entry->name;
            }
        }
        foreach ($tables as $table) {
            foreach ($connection->select('SELECT hidden FROM pragma_table_xinfo(?)', [$table]) as $column) {
                if ((int) $column->hidden > 1) {
                    return null; // a generated column
                }
            }
        }
        if ($connection->selectOne("SELECT name FROM sqlite_master WHERE name = 'sqlite_sequence'") !== null) {
            $tables[] = 'sqlite_sequence';
        }

        return ['statements' => $statements, 'tables' => $tables];
    }
}
