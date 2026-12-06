<?php

namespace App\Support\System;

use App\Support\Schema\Tables;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The storage engine of MariaDB and MySQL (R26): Kasmin needs InnoDB – transactions, row locks (numbers of invoices,
 * bookings and members are given out under a lock) and foreign keys. MyISAM has none of them and silently ignores
 * them, so a table that is MyISAM (for example after a move to another server with another default) can lose data or
 * hand out a number twice. The configuration creates every table with InnoDB; the installer refuses a server without
 * InnoDB, and the system status reports every table that is not InnoDB. SQLite (tests, small set-ups) has no engines:
 * every check is skipped there.
 */
class DatabaseEngine
{
    public const ENGINE = 'InnoDB';

    /** Whether the connection is MariaDB or MySQL, where the engine matters. */
    public function applies(): bool
    {
        try {
            return in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Whether the server can store tables with InnoDB: true, false, or null when it does not matter (SQLite) or the
     * database cannot be reached (then the installer reports the connection, not the engine).
     */
    public function innoDbAvailable(): ?bool
    {
        if (! $this->applies()) {
            return null;
        }
        try {
            $support = DB::selectOne('select SUPPORT as support from information_schema.ENGINES where ENGINE = ?', [self::ENGINE]);
        } catch (Throwable) {
            return null;
        }
        $value = is_object($support) ? strtoupper((string) ($support->support ?? '')) : '';

        return in_array($value, ['YES', 'DEFAULT'], true);
    }

    /**
     * The tables of Kasmin (physical names, with the prefix of the tables) that are not InnoDB, with their engine; null on SQLite or when the database
     * cannot be asked.
     *
     * @return array<string, string>|null table => engine
     */
    public function tablesNotInnoDb(): ?array
    {
        if (! $this->applies()) {
            return null;
        }
        try {
            $rows = DB::select("select TABLE_NAME as name, ENGINE as engine from information_schema.TABLES where TABLE_SCHEMA = database() and TABLE_TYPE = 'BASE TABLE' and (ENGINE is null or ENGINE <> ?) order by TABLE_NAME", [self::ENGINE]);
        } catch (Throwable) {
            return null;
        }
        $tables = [];
        $prefix = Tables::prefix();
        foreach ($rows as $row) {
            $name = (string) $row->name;
            // 96A: only the tables of Kasmin – those of other applications in the same database are none of its business.
            if (Tables::isOwn($name, $prefix)) {
                $tables[$name] = (string) ($row->engine ?? '?');
            }
        }

        return $tables;
    }

    /**
     * Converts the tables that are not InnoDB (system page, administrators only). Foreign keys that MyISAM ignored when
     * the table was created are not added afterwards; the data stays as it is.
     *
     * @return list<string> the converted tables
     */
    public function convert(): array
    {
        $done = [];
        foreach (array_keys($this->tablesNotInnoDb() ?? []) as $table) {
            if (preg_match('/^[A-Za-z0-9_]+$/', $table) !== 1) {
                continue; // Kasmin's tables have plain names; anything else is left to the database administrator
            }
            DB::statement('alter table `'.$table.'` engine = '.self::ENGINE);
            $done[] = $table;
        }

        return $done;
    }
}
