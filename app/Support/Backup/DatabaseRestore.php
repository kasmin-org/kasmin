<?php

namespace App\Support\Backup;

use App\Support\Schema\SchemaGuard;
use App\Support\Schema\Tables;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Brings a database backup made by Kasmin back, in the browser and without other tools (N07, no shell). Everything in
 * the database is replaced. Before that the current state is saved as a backup of its own, so a wrong click can be
 * undone. Only for MySQL and MariaDB – the databases Kasmin runs on in production.
 *
 * P10 (0.46.2): only the statements a backup of Kasmin consists of are run (allowed()), and the whole file is checked
 * before anything is changed. A prepared file cannot run GRANT, CREATE TRIGGER, SELECT … INTO OUTFILE, a table of the
 * CONNECT engine that reads files, or anything else the database user may do.
 *
 * 96A: only the tables of Kasmin are replaced (Tables::own()). The tables of other applications in a shared database stay
 * as they are. A backup without the table of the migrations with the prefix of this installation is refused: it was made with
 * another prefix, or is no backup of Kasmin. 107B: a backup with any other table is refused as a whole, never restored in part.
 *
 * N11 (F30): a backup of a version before 0.66 is refused as well – this version cannot bring its database up to date
 * (SchemaGuard::BASELINE). It is recognised by the first migration of those versions in its table of the migrations.
 */
class DatabaseRestore
{
    /** @var array<string, list<string>> the tables the foreign keys of each table of the last check() refer to */
    private array $references = [];

    public function __construct(private readonly DatabaseBackup $backup) {}

    public static function available(): bool
    {
        return in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);
    }

    /**
     * Checks a backup file without changing anything. Returns what it is, or throws with the reason it cannot be used.
     *
     * @return array{driver: string, made_at: string, statements: int, tables: list<string>}
     */
    public function inspect(string $gzFile): array
    {
        $first = '';
        $last = '';
        $count = 0;
        $prefix = '?';
        $old = false;
        foreach ($this->lines($gzFile) as $line) {
            if ($first === '') {
                $first = $line;
            }
            if (trim($line) !== '') {
                $last = trim($line);
            }
            if ($prefix === '?' && preg_match('/^-- Table prefix: (\S+)/', $line, $p) === 1) {
                $prefix = $p[1] === '(none)' ? (string) __('system.restore.no_prefix') : $p[1];
            }
            $old = $old || (str_contains($line, "'".SchemaGuard::FIRST_MIGRATION_BEFORE."'") && preg_match('/^INSERT INTO `[A-Za-z0-9_]*migrations` /', $line) === 1);
            $count += str_starts_with($line, 'INSERT INTO') || str_starts_with($line, 'CREATE TABLE') ? 1 : 0;
        }
        if (preg_match('/^-- Kasmin database backup \((\w+)\), (\S+)/', $first, $m) !== 1) {
            throw new RuntimeException((string) __('system.restore.not_a_backup'));
        }
        if ($last !== DatabaseBackup::END) {
            throw new RuntimeException((string) __('system.restore.incomplete'));
        }
        if ($old) {
            throw new RuntimeException((string) __('system.restore.too_old', ['version' => SchemaGuard::BASELINE]));
        }
        $driver = DB::connection()->getDriverName();
        if (in_array($m[1], ['mysql', 'mariadb'], true) !== in_array($driver, ['mysql', 'mariadb'], true)) {
            throw new RuntimeException((string) __('system.restore.other_database', ['backup' => $m[1], 'here' => $driver]));
        }
        $tables = $this->check($gzFile);
        $own = array_values(array_filter($tables, fn (string $table): bool => Tables::isOwn($table)));
        // 96A: without the table of the migrations of this installation the backup holds no Kasmin of this prefix – restoring
        // it would leave an empty database (another prefix: Kasmin cannot change the prefix of a backup, docs/admin/database.md).
        if (! in_array(Tables::prefix().'migrations', $own, true)) {
            throw new RuntimeException((string) __('system.restore.other_prefix', [
                'backup' => $prefix, 'here' => Tables::prefix() === '' ? __('system.restore.no_prefix') : Tables::prefix(),
            ]));
        }
        // Review before 0.66: a table of Kasmin refers only to tables of Kasmin. A foreign key to a table of another
        // application (or database) – never written by Kasmin – would let a prepared backup stop that application from
        // deleting its own rows, or make them disappear from Kasmin with ON DELETE CASCADE.
        $quoted = array_map(fn (string $t): string => '`'.$t.'`', $own);
        foreach ($own as $table) {
            foreach ($this->references[$table] ?? [] as $other) {
                if (! in_array($other, $quoted, true)) {
                    throw new RuntimeException((string) __('system.restore.foreign_reference', ['table' => $table, 'other' => trim($other, '`')]));
                }
            }
        }

        // 107B: tables that are not Kasmin's: the backup is refused as a whole – restoring only a part would leave the other
        // application at another point in time without a word.
        $foreign = array_values(array_diff($tables, $own));
        if ($foreign !== []) {
            throw new RuntimeException((string) __('system.restore.foreign_tables', [
                'count' => count($foreign), 'tables' => implode(', ', array_slice($foreign, 0, 20)).(count($foreign) > 20 ? ', …' : ''),
            ]));
        }

        return ['driver' => $m[1], 'made_at' => $m[2], 'statements' => $count, 'tables' => $own];
    }

    /** The table a statement of a backup is about (DROP TABLE, CREATE TABLE, INSERT INTO); null for SET. */
    public static function tableOf(string $statement): ?string
    {
        return preg_match('/^(?:DROP TABLE IF EXISTS|CREATE TABLE|INSERT INTO) `([A-Za-z0-9_]{1,64})`/', ltrim($statement), $m) === 1 ? $m[1] : null;
    }

    /**
     * Replaces the database with the backup. Returns the name of the backup made of the state before.
     */
    public function restore(string $gzFile): string
    {
        if (! self::available()) {
            throw new RuntimeException((string) __('system.restore.only_mysql'));
        }
        $info = $this->inspect($gzFile);
        $before = basename($this->backup->create('before-restore'));
        @set_time_limit(0);
        rescue(fn () => Cache::flush(), report: false); // the cache may live in the database
        // 96A: every table of Kasmin goes (also those the backup does not know), the tables of other applications stay.
        Tables::dropOwn();
        $pdo = DB::connection()->getPdo();
        try {
            foreach ($this->statements($gzFile) as $statement) {
                $table = self::tableOf($statement);
                if ($table !== null && ! in_array($table, $info['tables'], true)) {
                    continue; // never reached (inspect() refuses such a backup, 107B) – a table of another application is never touched
                }
                $pdo->exec($statement);
            }
        } catch (Throwable $e) {
            throw new RuntimeException((string) __('system.restore.failed', ['backup' => $before, 'error' => mb_substr($e->getMessage(), 0, 200)]), 0, $e);
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        return $before;
    }

    /**
     * Throws if a statement of the backup is not one Kasmin writes (allowed()), with its number and beginning. Returns the
     * tables of the backup (96A).
     *
     * @return list<string>
     */
    public function check(string $gzFile): array
    {
        $number = 0;
        $tables = [];
        $this->references = [];
        foreach ($this->statements($gzFile) as $statement) {
            $number++;
            if (! self::allowed($statement)) {
                throw new RuntimeException((string) __('system.restore.not_allowed', ['number' => $number, 'start' => mb_substr((string) preg_replace('/\s+/', ' ', $statement), 0, 60)]));
            }
            if (($table = self::tableOf($statement)) !== null) {
                $tables[$table] = true;
                // Review before 0.66: the tables a CREATE TABLE refers to with a foreign key (checked in inspect()).
                foreach (str_starts_with(ltrim($statement), 'CREATE TABLE') ? self::references($statement) : [] as $other) {
                    $this->references[$table][] = $other;
                }
            }
        }

        return array_map(strval(...), array_keys($tables));
    }

    /**
     * The tables the foreign keys of a CREATE TABLE refer to (review before 0.66), as written: `name`, or `database`.`name`
     * for one in another database. Texts (a COMMENT '… REFERENCES `x` …') do not count.
     *
     * @return list<string>
     */
    public static function references(string $statement): array
    {
        $sql = self::bare($statement, keepNames: true) ?? '';
        preg_match_all('/\bREFERENCES\s+(`(?:[^`]|``)*`(?:\s*\.\s*`(?:[^`]|``)*`)?|[^\s(]+)/i', $sql, $m);

        return array_map(fn (string $name): string => (string) preg_replace('/\s+/', '', $name), $m[1]);
    }

    /**
     * Whether a statement is one of those a backup of Kasmin (DatabaseBackup) consists of: SET NAMES, SET
     * FOREIGN_KEY_CHECKS, SET SQL_MODE, DROP TABLE IF EXISTS, CREATE TABLE (InnoDB, MyISAM or Aria, without SELECT,
     * folders or connections) and INSERT INTO with quoted values or NULL. Table names are plain names in the database of
     * the installation (no "other_database.table").
     *
     * The check must read a statement exactly as the server does, otherwise a text can hide SQL from it (0.46.2 review):
     * only the SQL mode Kasmin writes is accepted (NO_BACKSLASH_ESCAPES or ANSI_QUOTES would change where a text ends),
     * texts in double quotes are texts as on the server, and a double quote, a comment or a second ENGINE outside of
     * texts is refused – a backup of Kasmin contains none of them. The engine is named once (the server takes the last
     * one, also written as ENGINE 'CONNECT' or ENGINE `CONNECT`).
     */
    public static function allowed(string $statement): bool
    {
        $statement = trim($statement);
        $name = '`[A-Za-z0-9_]{1,64}`';
        if (preg_match('/^SET (NAMES utf8mb4|FOREIGN_KEY_CHECKS=[01]|SQL_MODE=\'NO_AUTO_VALUE_ON_ZERO\');$/', $statement) === 1
            || preg_match('/^DROP TABLE IF EXISTS '.$name.';$/', $statement) === 1) {
            return true;
        }
        // Texts and quoted names are taken out, so that only keywords, types and numbers are checked.
        $bare = self::bare($statement);
        // A comment or a text in double quotes: never written by Kasmin, and the way to hide SQL from this check. A NUL
        // byte: the server may stop reading there.
        if ($bare === null || preg_match('/["#\x00]|\/\*|--/', $bare) === 1) {
            return false;
        }
        if (preg_match('/^INSERT INTO '.$name.' \((?:`[^`]+`)(?:,`[^`]+`)*\) VALUES /', $statement) === 1) {
            return preg_match("/^INSERT INTO `` \(``(?:,``)*\) VALUES \((?:''|NULL)(?:,(?:''|NULL))*\);$/", $bare) === 1;
        }
        if (preg_match('/^CREATE TABLE '.$name.' \(/', $statement) === 1) {
            // The engine exactly once: the server takes the last one, and it may be written without "=", in quotes or in
            // backticks ("ENGINE=InnoDB ENGINE 'CONNECT'", review after 0.46.2).
            return preg_match('/\)\s*ENGINE=(InnoDB|MyISAM|Aria)\b[^;()]*;$/s', $bare) === 1
                && preg_match_all('/\bENGINE\b/i', $bare) === 1
                && preg_match('/\b(SELECT|DIRECTORY|CONNECTION|UNION|TABLESPACE|PARTITION|ENCRYPTION_KEY_ID|DEFINER|TRIGGER|PROCEDURE|FUNCTION|EVENT|LOAD_FILE)\b|;.*;/is', $bare) !== 1;
        }

        return false;
    }

    /**
     * The statement with every text ('…' and "…", as MariaDB and MySQL read them) and quoted name (`…`) emptied ($keepNames:
     * the names stay) – a scan, not a regular expression, so that texts
     * of megabytes do not hit the limits of PCRE. Null if a text or name does not end.
     */
    private static function bare(string $sql, bool $keepNames = false): ?string
    {
        $out = '';
        $i = 0;
        $n = strlen($sql);
        while ($i < $n) {
            $plain = strcspn($sql, "'\"`", $i);
            $out .= substr($sql, $i, $plain);
            $i += $plain;
            if ($i >= $n) {
                break;
            }
            $start = $i;
            $quote = $sql[$i++];
            while (true) {
                $i += strcspn($sql, $quote === '`' ? '`' : $quote.'\\', $i);
                if ($i >= $n) {
                    return null;
                }
                if ($sql[$i] === '\\') {
                    $i += 2; // an escaped character

                    continue;
                }
                if ($i + 1 < $n && $sql[$i + 1] === $quote) {
                    $i += 2; // a doubled quote

                    continue;
                }
                $i++;

                break;
            }
            $out .= $keepNames && $quote === '`' ? substr($sql, $start, $i - $start) : $quote.$quote;
        }

        return $out;
    }

    /**
     * The statements of a backup, one by one. A statement ends with ";" at the end of a line outside of a text – texts
     * can hold line breaks and semicolons themselves.
     *
     * @return \Generator<int, string>
     */
    public function statements(string $gzFile): \Generator
    {
        $buffer = '';
        $inText = false;
        foreach ($this->lines($gzFile) as $line) {
            if ($buffer === '' && (str_starts_with($line, '--') || trim($line) === '')) {
                continue;
            }
            $length = strlen($line);
            for ($i = 0; $i < $length; $i++) {
                if ($inText && $line[$i] === '\\') {
                    $i++; // the next character is escaped
                } elseif ($line[$i] === "'") {
                    $inText = ! $inText; // a doubled quote switches twice
                }
            }
            $buffer .= $line;
            if (! $inText && str_ends_with(rtrim($line, "\r\n"), ';')) {
                yield rtrim($buffer);
                $buffer = '';
            }
        }
        if (trim($buffer) !== '') {
            throw new RuntimeException((string) __('system.restore.incomplete'));
        }
    }

    /** @return \Generator<int, string> */
    private function lines(string $gzFile): \Generator
    {
        $gz = @gzopen($gzFile, 'rb');
        if ($gz === false) {
            throw new RuntimeException((string) __('system.restore.not_a_backup'));
        }
        try {
            while (! gzeof($gz)) {
                $line = gzgets($gz);
                if ($line === false) {
                    break;
                }
                yield $line;
            }
        } finally {
            gzclose($gz);
        }
    }
}
