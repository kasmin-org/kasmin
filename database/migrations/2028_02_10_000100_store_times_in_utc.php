<?php

use App\Support\Schema\Tables;
use App\Support\System\UpgradeReport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Package 11 (P07): every point in time is stored in UTC from now on; the time zone of the settings is only the one in
 * which times are shown and entered, and it can be changed at any time. Up to here Kasmin stored local times (the time zone
 * of the settings) in the columns. This migration
 *
 * 1. changes every TIMESTAMP column to DATETIME on MariaDB/MySQL (TIMESTAMP ends on 19 January 2038 and is converted by the
 *    time zone of the database session). The values are read with the time zone the sessions of Kasmin had so far – the
 *    one of the server (@@global.time_zone), as no session set one – so each keeps the local time Kasmin wrote. The type,
 *    the precision, NULL / NOT NULL, the default and ON UPDATE stay. One ALTER TABLE per table: MariaDB/MySQL copy the
 *    table, which takes a while on big tables (about a minute per million rows).
 * 2. converts the values of all date-time columns (TIMESTAMP, DATETIME; on SQLite the text of "datetime" columns) from the
 *    time zone of the settings to UTC, with the rules of that zone for each value (summer and winter time): one UPDATE per
 *    block of CHUNK ids, set based, no row goes through PHP. As PHP reads them, a local time that existed twice (the hour
 *    when summer time ends) counts as the second one (winter time), and a time that did not exist (the hour skipped in
 *    spring) with the offset before the change (02:30 is 01:30 UTC in Vienna). Nothing to convert without a time zone in the settings (UTC).
 *
 * - Dates (DATE columns: birthdays, booking dates, due dates) have no time zone and are not touched; nor are times in texts
 *   or JSON (they carry their offset, e.g. 2027-08-01T10:00:00+02:00, or stay local times).
 * - Safe to run again and to resume: the progress of each table is kept in system_meta (key MARKER), each block is written
 *   with it in one transaction, and a column that is DATETIME already is not changed again. The highest id of each table
 *   is noted at the first run: a row added later (the new version runs while a broken-off update waits to go on: the cron
 *   jobs, logins of the administrators) is in UTC already and is not moved.
 * - The numbers go into the report of the update (UpgradeReport).
 */
return new class extends Migration
{
    private const string MARKER = 'utc_times_conversion';

    private const int CHUNK = 5000;

    /**
     * Each block is its own transaction, also on SQLite (where Laravel would otherwise run the whole migration in one): the
     * progress and the highest ids of the first run stay when the run breaks off, and a long conversion does not hold the
     * write lock of the whole database.
     */
    public $withinTransaction = false;

    /** The time zone of the sessions before (tests): null is the one of the server. */
    public ?string $legacySessionZone = null;

    /** Called after each block written (tests: a run that breaks off). */
    public ?Closure $afterBlock = null;

    public function up(): void
    {
        if (! Schema::hasTable('system_meta')) {
            return;
        }
        $state = $this->state();
        if (($state['finished'] ?? false) === true) {
            return;
        }
        $zone = is_string($state['zone'] ?? null) ? $state['zone'] : $this->zone();
        $state['zone'] = $zone;
        $state['tables'] = $this->tables($state);
        $columns = $this->columns();
        if (! is_array($state['limits'] ?? null)) {
            // The rows there are before the new version writes any: only these hold local times.
            $state['limits'] = [];
            foreach (array_keys($columns) as $table) {
                if ($this->byId($table)) {
                    $state['limits'][$table] = (int) self::text(DB::table($table)->max('id'));
                }
            }
        }
        $this->save($state);

        $altered = $this->isMySql() ? $this->alter($columns) : 0;
        $rows = 0;
        $values = 0;
        if ($zone !== 'UTC') {
            foreach ($columns as $table => $list) {
                if (($this->tables($state)[$table] ?? null) === 'done') {
                    continue;
                }
                [$changedRows, $changedValues] = $this->convert($table, array_keys($list), $zone, $state);
                $rows += $changedRows;
                $values += $changedValues;
                $state['tables'] = [...$this->tables($state), $table => 'done'];
                $this->save($state);
            }
        }
        $state['finished'] = true;
        $this->save($state);
        if (DB::table('people')->exists()) {
            UpgradeReport::add('utc_times', ['zone' => $zone, 'values' => $values, 'rows' => $rows, 'columns' => array_sum(array_map(count(...), $columns)), 'altered' => $altered]);
        }
    }

    /** The time zone of the settings, if it is a valid one; else UTC (nothing to convert). */
    private function zone(): string
    {
        $zone = DB::table('system_meta')->where('key', 'timezone')->value('value');

        return is_string($zone) && in_array($zone, timezone_identifiers_list(), true) ? $zone : 'UTC';
    }

    private function isMySql(): bool
    {
        return in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
    }

    /**
     * The date-time columns of all tables: table => column => information of MariaDB/MySQL (null on SQLite).
     *
     * @return array<string, array<string, stdClass|null>>
     */
    private function columns(): array
    {
        $columns = [];
        if ($this->isMySql()) {
            $rows = DB::select(
                'select TABLE_NAME as t, COLUMN_NAME as c, DATA_TYPE as type, COLUMN_TYPE as full_type, IS_NULLABLE as nullable, COLUMN_DEFAULT as preset, EXTRA as extra '
                ."from information_schema.COLUMNS where TABLE_SCHEMA = database() and DATA_TYPE in ('timestamp', 'datetime') order by TABLE_NAME, ORDINAL_POSITION",
            );
            // 96A: only the tables of Kasmin (a database may be shared with other applications), by their names without
            // the prefix of the tables – the query builder adds it.
            $prefix = Tables::prefix();
            foreach ($rows as $row) {
                /** @var stdClass $row */
                if (Tables::isOwn(self::text($row->t), $prefix)) {
                    $columns[substr(self::text($row->t), strlen($prefix))][self::text($row->c)] = $row;
                }
            }
        } else {
            foreach (Tables::own() as $table) {
                foreach (Schema::getColumns($table) as $column) {
                    if (in_array(strtolower($column['type_name']), ['datetime', 'timestamp'], true)) {
                        $columns[$table][$column['name']] = null;
                    }
                }
            }
        }
        ksort($columns);

        return $columns;
    }

    /**
     * TIMESTAMP → DATETIME (MariaDB/MySQL), read with the time zone of the sessions so far; returns the number of columns.
     *
     * @param  array<string, array<string, stdClass|null>>  $columns
     */
    private function alter(array $columns): int
    {
        $count = 0;
        $global = DB::selectOne('select @@global.time_zone as z');
        $zone = $this->legacySessionZone ?? self::text($global instanceof stdClass ? $global->z : null);
        DB::statement('set time_zone = '.DB::getPdo()->quote($zone));
        try {
            foreach ($columns as $table => $list) {
                $changes = [];
                foreach ($list as $name => $info) {
                    if ($info === null || strtolower(self::text($info->type)) !== 'timestamp') {
                        continue;
                    }
                    $changes[] = 'modify '.DB::getQueryGrammar()->wrap($name).' '.$this->definition($info);
                }
                if ($changes !== []) {
                    DB::statement('alter table '.DB::getQueryGrammar()->wrapTable($table).' '.implode(', ', $changes));
                    $count += count($changes);
                }
            }
        } finally {
            DB::statement("set time_zone = '+00:00'");
        }

        return $count;
    }

    /** The definition of a TIMESTAMP column as DATETIME: precision, NULL / NOT NULL, default and ON UPDATE stay. */
    private function definition(stdClass $info): string
    {
        $type = (string) preg_replace('/^timestamp/i', 'datetime', self::text($info->full_type));
        $nullable = strtoupper(self::text($info->nullable)) === 'YES';
        $preset = self::text($info->preset ?? null);
        $preset = $preset === '' || strtoupper($preset) === 'NULL' ? null : $preset;
        $sql = $type.($nullable ? ' null' : ' not null');
        if ($preset !== null && preg_match('/^current_timestamp(\(\d*\))?$/i', $preset) === 1) {
            $sql .= ' default '.$preset;
        } elseif ($preset !== null) {
            $sql .= ' default '.DB::getPdo()->quote(trim($preset, "'"));
        } elseif ($nullable) {
            $sql .= ' default null';
        }
        if (stripos(self::text($info->extra), 'on update') !== false) {
            $sql .= ' on update current_timestamp';
        }

        return $sql;
    }

    /**
     * Local time → UTC for the columns of a table, in blocks of ids; returns the rows and the values changed.
     *
     * @param  list<string>  $columns
     * @param  array<string, mixed>  $state
     * @return array{0: int, 1: int}
     */
    private function convert(string $table, array $columns, string $zone, array &$state): array
    {
        $grammar = DB::getQueryGrammar();
        $sets = [];
        foreach ($columns as $column) {
            $low = DB::table($table)->min($column);
            $high = DB::table($table)->max($column);
            if ($low === null || $high === null) {
                continue; // no value
            }
            // Only names of the schema and numbers and times worked out here, no input.
            /** @var literal-string $sql */
            $sql = $this->shifted($grammar->wrap($column), $this->segments($zone, self::text($low), self::text($high)));
            $sets[$column] = new Expression($sql);
        }
        if ($sets === []) {
            return [0, 0];
        }
        $values = 0;
        $limits = is_array($state['limits'] ?? null) ? $state['limits'] : [];
        foreach (array_keys($sets) as $column) {
            $values += DB::table($table)->whereNotNull($column)->when(is_int($limits[$table] ?? null), fn ($q) => $q->where('id', '<=', $limits[$table]))->count();
        }
        $rows = 0;
        if (! $this->byId($table)) {
            DB::transaction(function () use ($table, $sets, &$rows, &$state): void {
                $rows += DB::table($table)->update($sets);
                $state['tables'] = [...$this->tables($state), $table => 'done'];
                $this->save($state);
            });

            return [$rows, $values];
        }
        $done = $this->tables($state)[$table] ?? null;
        $last = is_int($done) ? $done : 0;
        $limits = is_array($state['limits'] ?? null) ? $state['limits'] : [];
        $max = is_int($limits[$table] ?? null) ? $limits[$table] : (int) self::text(DB::table($table)->max('id'));
        while ($last < $max) {
            $to = min($last + self::CHUNK, $max);
            DB::transaction(function () use ($table, $sets, $last, $to, &$rows, &$state): void {
                $rows += DB::table($table)->where('id', '>', $last)->where('id', '<=', $to)->update($sets);
                $state['tables'] = [...$this->tables($state), $table => $to];
                $this->save($state);
            });
            $last = $to;
            if ($this->afterBlock !== null) {
                ($this->afterBlock)($table);
            }
        }

        return [$rows, $values];
    }

    /**
     * The offsets of a time zone between two local times: list of [local time up to which it holds (exclusive), null for
     * the last one; offset in seconds].
     *
     * @return list<array{0: string|null, 1: int}>
     */
    private function segments(string $zone, string $low, string $high): array
    {
        $utc = new DateTimeZone('UTC');
        $from = (new DateTimeImmutable($low, $utc))->modify('-2 days')->getTimestamp();
        $to = (new DateTimeImmutable($high, $utc))->modify('+2 days')->getTimestamp();
        $transitions = (new DateTimeZone($zone))->getTransitions($from, $to);
        if ($transitions === []) {
            return [[null, (new DateTimeImmutable('@'.$from))->setTimezone(new DateTimeZone($zone))->getOffset()]];
        }
        $segments = [];
        $offset = $transitions[0]['offset'];
        foreach (array_slice($transitions, 1) as $transition) {
            // The new offset holds from the change on the new clock, as PHP reads local times: the hour that happens twice
            // in autumn counts as the second one (winter time), the hour skipped in spring with the offset before it.
            $segments[] = [gmdate('Y-m-d H:i:s', $transition['ts'] + $transition['offset']), $offset];
            $offset = $transition['offset'];
        }
        $segments[] = [null, $offset];

        return $segments;
    }

    /**
     * The SQL expression of a column moved from local time to UTC.
     *
     * @param  list<array{0: string|null, 1: int}>  $segments
     */
    private function shifted(string $column, array $segments): string
    {
        $when = [];
        $else = $column;
        foreach ($segments as [$until, $offset]) {
            $moved = $offset === 0 ? $column : ($this->isMySql() ? $column.' - interval '.$offset.' second' : 'datetime('.$column.", '".sprintf('%+d', -$offset)." seconds')");
            if ($until === null) {
                $else = $moved;
            } else {
                $when[] = 'when '.$column." < '".$until."' then ".$moved;
            }
        }

        return $when === [] ? $else : 'case '.implode(' ', $when).' else '.$else.' end';
    }

    /** Whether a table is converted in blocks of its integer ids. */
    private function byId(string $table): bool
    {
        return Schema::hasColumn($table, 'id') && in_array(strtolower(Schema::getColumnType($table, 'id')), ['integer', 'bigint', 'int', 'mediumint', 'smallint'], true);
    }

    /** @return array<string, mixed> */
    private function state(): array
    {
        $value = DB::table('system_meta')->where('key', self::MARKER)->value('value');
        $state = is_string($value) ? json_decode($value, true) : null;

        $valid = [];
        foreach (is_array($state) ? $state : [] as $key => $item) {
            $valid[(string) $key] = $item;
        }

        return $valid;
    }

    /**
     * The progress per table: 'done' or the last id converted.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, string|int>
     */
    private function tables(array $state): array
    {
        $tables = [];
        foreach (is_array($state['tables'] ?? null) ? $state['tables'] : [] as $table => $done) {
            if (is_string($done) || is_int($done)) {
                $tables[(string) $table] = $done;
            }
        }

        return $tables;
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /** @param  array<string, mixed>  $state */
    private function save(array $state): void
    {
        DB::table('system_meta')->updateOrInsert(['key' => self::MARKER], ['value' => json_encode($state), 'updated_at' => now()]);
    }
};
