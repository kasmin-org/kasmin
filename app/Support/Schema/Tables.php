<?php

namespace App\Support\Schema;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * The tables of this installation and those of others in the same database (96A, 83A).
 *
 * Kasmin may share its database with other applications (cheap web hosting often offers a single one). Its tables then
 * carry a prefix (DB_PREFIX, e.g. kasmin_). An installation owns exactly the tables its migrations create or ever created
 * (known()), with its prefix in front – with the prefix kasmin_ the table kasmin_people, without a prefix (all
 * installations before 0.66) the table people. Everything else in the database belongs to somebody else. Backups, restores, the system status, the
 * conversion to InnoDB, the merge of duplicates and the demo reset only ever touch the own tables.
 *
 * Names: a "name" is what the code uses (people, migrations); a "physical" name is what the database holds
 * (kasmin_people). Laravel adds the prefix itself to everything that goes through the query and schema builders.
 */
final class Tables
{
    /** The longest prefix the installers accept: the longest table name of Kasmin plus the prefix stays within 64 characters. */
    public const int MAX_PREFIX = 20;

    /** The prefix the installers propose for a new installation. */
    public const string PROPOSED_PREFIX = 'kasmin_';

    /** @var list<string>|null */
    private static ?array $known = null;

    /** The prefix of this installation's tables ('' without one). */
    public static function prefix(?Connection $connection = null): string
    {
        return ($connection ?? DB::connection())->getTablePrefix();
    }

    /**
     * Whether a prefix can be used: letters, digits and the underscore, at most MAX_PREFIX characters, not starting with a
     * digit ('' is valid: no prefix). Upper case letters are refused – MariaDB and MySQL on Linux tell kasmin_ and Kasmin_
     * apart, on Windows and macOS they do not.
     */
    public static function validPrefix(string $prefix): bool
    {
        return $prefix === '' || preg_match('/^[a-z_][a-z0-9_]{0,'.(self::MAX_PREFIX - 1).'}$/D', $prefix) === 1; // D: no line break before the end
    }

    /**
     * Every table name (without prefix) the migrations of Kasmin create or ever created (since 0.66), read from the migration
     * files – also tables a later migration renamed or dropped, so that a backup of an older version is still recognised.
     *
     * @return list<string>
     */
    public static function known(): array
    {
        if (self::$known !== null) {
            return self::$known;
        }
        // The table of the migrations is made by Laravel itself, not by a migration.
        $migrations = config('database.migrations.table');
        $names = [is_string($migrations) && $migrations !== '' ? $migrations : 'migrations'];
        $files = glob(database_path('migrations/*.php'));
        foreach ($files === false ? [] : $files as $file) {
            preg_match_all("/Schema::rename\(\s*'([A-Za-z0-9_]+)'\s*,\s*'([A-Za-z0-9_]+)'/", (string) file_get_contents($file), $renamed);
            array_push($names, ...self::createdBy($file), ...$renamed[1], ...$renamed[2]);
        }
        $names = array_values(array_unique($names));
        sort($names);

        return self::$known = $names;
    }

    /**
     * The tables a migration creates, by their names without prefix.
     *
     * @return list<string>
     */
    public static function createdBy(string $file): array
    {
        preg_match_all("/Schema::create\(\s*'([A-Za-z0-9_]+)'/", (string) file_get_contents($file), $created);

        return $created[1];
    }

    /**
     * The physical names of all base tables of the database – also those of other applications (no views, nothing of
     * SQLite itself).
     *
     * @return list<string>
     */
    public static function inDatabase(): array
    {
        $names = array_column(Schema::getTables(Schema::getCurrentSchemaName()), 'name');
        $names = array_values(array_filter(array_map(strval(...), $names), fn (string $name): bool => ! str_starts_with($name, 'sqlite_')));
        sort($names);

        return $names;
    }

    /**
     * Whether a table of the database (physical name) belongs to this installation: the prefix followed by a name of
     * known(). A table that only starts with the prefix is not one (kasmin_two_people of a second installation with the
     * prefix kasmin_two_ next to one with kasmin_, or a table somebody added by hand).
     */
    public static function isOwn(string $physical, ?string $prefix = null): bool
    {
        $prefix ??= self::prefix();

        return str_starts_with($physical, $prefix) && in_array(substr($physical, strlen($prefix)), self::known(), true);
    }

    /**
     * The tables of this installation in the database, by their names without prefix (as the code uses them).
     *
     * @return list<string>
     */
    public static function own(): array
    {
        $prefix = self::prefix();

        return array_values(array_map(
            fn (string $physical): string => substr($physical, strlen($prefix)),
            array_filter(self::inDatabase(), fn (string $physical): bool => self::isOwn($physical, $prefix)),
        ));
    }

    /**
     * The tables of the database that do not belong to this installation (physical names): of other applications, or of
     * another installation of Kasmin with another prefix.
     *
     * @return list<string>
     */
    public static function foreign(): array
    {
        $prefix = self::prefix();

        return array_values(array_filter(self::inDatabase(), fn (string $physical): bool => ! self::isOwn($physical, $prefix)));
    }

    /**
     * Tables that stand in the way of an installation (physical names): a table of Kasmin with this prefix that exists
     * already, although the database has no table of the migrations – a failed installation, or another application that
     * uses the same names. Installing would stop at the first of them.
     *
     * @return list<string>
     */
    public static function conflicting(?string $prefix = null): array
    {
        $prefix ??= self::prefix();
        $wanted = array_map(fn (string $name): string => $prefix.$name, self::known());

        return array_values(array_intersect(self::inDatabase(), $wanted));
    }

    /**
     * What the installers show before an installation (83A), for the prefix that is going to be used: the tables of other
     * applications that are left alone, the tables that would stop it, and the prefixes of other installations of Kasmin in
     * the database (a table of the migrations and system_meta with the same prefix in front). Never throws: a database that
     * cannot be asked gives empty lists.
     *
     * @return array{foreign: list<string>, conflicting: list<string>, installations: list<string>, prefix: string}
     */
    public static function beforeInstallation(?string $prefix = null): array
    {
        $prefix ??= self::prefix();
        try {
            $all = self::inDatabase();
            $conflicting = self::conflicting($prefix);
            $installations = [];
            foreach ($all as $table) {
                if (str_ends_with($table, 'system_meta')) {
                    $other = substr($table, 0, -strlen('system_meta'));
                    if ($other !== $prefix && in_array($other.'migrations', $all, true)) {
                        $installations[] = $other;
                    }
                }
            }

            return ['foreign' => array_values(array_diff($all, $conflicting)), 'conflicting' => $conflicting, 'installations' => $installations, 'prefix' => $prefix];
        } catch (Throwable) {
            return ['foreign' => [], 'conflicting' => [], 'installations' => [], 'prefix' => $prefix];
        }
    }

    /**
     * Drops every table of this installation – and only those (the restore of a backup, the reset of a demo). The tables
     * of other applications in the same database stay.
     */
    public static function dropOwn(): void
    {
        self::drop(self::own());
    }

    /** @param  list<string>  $tables  names without prefix; one that is not there is skipped */
    public static function drop(array $tables): void
    {
        $tables = array_values(array_intersect($tables, self::own()));
        if ($tables === []) {
            return;
        }
        Schema::withoutForeignKeyConstraints(function () use ($tables): void {
            foreach ($tables as $table) {
                Schema::drop($table);
            }
        });
    }

    /**
     * Raw SQL with the names of tables and columns in braces – {journal_lines.debit_cents} – quoted by the grammar, which
     * puts the prefix of the tables in front of the table (and of an alias, as the query builder does with "people as a").
     * Only for names written in the code, never for input.
     *
     * @param  literal-string  $sql
     * @return literal-string
     */
    public static function sql(string $sql): string
    {
        $grammar = DB::getQueryGrammar();
        /** @var literal-string $result names of the code, quoted by the grammar */
        $result = (string) preg_replace_callback('/\{([a-z_]+(?:\.[a-z_]+)?)\}/', fn (array $m): string => $grammar->wrap($m[1]), $sql);

        return $result;
    }

    /** Tests: forget the list read from the migration files. */
    public static function forget(): void
    {
        self::$known = null;
    }
}
