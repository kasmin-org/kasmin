<?php

namespace Tests\Feature\System;

use App\Models\Event;
use App\Models\Person;
use App\Support\RuntimeSettings;
use App\Support\Settings;
use App\Support\System\UpgradeReport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Package 11 (P07): the migration that moves stored local times to UTC – TIMESTAMP becomes DATETIME on MariaDB/MySQL (read
 * with the time zone the sessions had), values move from the time zone of the settings to UTC with the rule of each
 * value's day, dates stay, a second run changes nothing and a broken-off run goes on where it stopped.
 */
class UtcMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const string MIGRATION = '2028_02_10_000100_store_times_in_utc';

    private const string MARKER = 'utc_times_conversion';

    /** The time zone of the database sessions of the old installation (MariaDB/MySQL), not the one of the settings. */
    private const string LEGACY_SESSION = '+03:00';

    private function onMariaDbOrMySql(): bool
    {
        return in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
    }

    /** Runs the migration (again); $afterBlock is called after each block written. */
    private function migrate(?\Closure $afterBlock = null): void
    {
        $migration = require database_path('migrations/'.self::MIGRATION.'.php');
        $this->assertInstanceOf(Migration::class, $migration);
        $this->assertTrue(property_exists($migration, 'legacySessionZone') && property_exists($migration, 'afterBlock') && method_exists($migration, 'up'));
        $migration->legacySessionZone = self::LEGACY_SESSION;
        $migration->afterBlock = $afterBlock;
        $migration->up();
    }

    /**
     * An installation as before package 11: the columns TIMESTAMP again (MariaDB/MySQL), local times of the settings written
     * by sessions in the time zone of the server, the conversion not done yet.
     *
     * @return array{event: int, person: int, token: int}
     */
    private function legacy(?string $zone): array
    {
        DB::table('system_meta')->where('key', self::MARKER)->delete();
        Settings::set('timezone', $zone);
        RuntimeSettings::apply();
        if ($this->onMariaDbOrMySql()) {
            DB::statement('alter table '.DB::getQueryGrammar()->wrapTable('login_tokens').' modify `expires_at` timestamp not null');
            DB::statement('alter table '.DB::getQueryGrammar()->wrapTable('events').' modify `announce_at` timestamp null, modify `created_at` timestamp null, modify `updated_at` timestamp null');
            DB::statement("set time_zone = '".self::LEGACY_SESSION."'");
        }
        $person = DB::table('people')->insertGetId(['public_id' => (string) Str::ulid(), 'first_name' => 'Ann', 'last_name' => 'Example', 'birth_date' => '2010-03-28', 'created_at' => '2027-03-28 02:30:00', 'updated_at' => '2027-10-31 02:30:00']);
        $event = DB::table('events')->insertGetId([
            'public_id' => (string) Str::ulid(), 'title' => 'Camp', 'status' => 'open',
            'starts_at' => '2027-01-05 19:00:00', 'ends_at' => '2027-07-06 19:00:00', 'announce_at' => '2026-12-31 23:30:00',
            'age_reference_date' => '2027-07-06', 'created_at' => '2026-10-25 03:30:00', 'updated_at' => '2026-10-25 01:59:00',
        ]);
        $token = DB::table('login_tokens')->insertGetId(['person_id' => $person, 'token_hash' => hash('sha256', 'x'), 'purpose' => 'login', 'expires_at' => '2027-08-01 12:00:00']);
        if ($this->onMariaDbOrMySql()) {
            DB::statement("set time_zone = '+00:00'");
        }

        return ['event' => $event, 'person' => $person, 'token' => $token];
    }

    private function value(string $table, int $id, string $column): string
    {
        return substr(self::text(DB::table($table)->where('id', $id)->value($column)), 0, 19);
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /** @return array{type: string, nullable: string, extra: string} */
    private function info(string $table, string $column): array
    {
        $row = (array) DB::selectOne(
            'select DATA_TYPE as type, IS_NULLABLE as nullable, EXTRA as extra from information_schema.COLUMNS where TABLE_SCHEMA = database() and TABLE_NAME = ? and COLUMN_NAME = ?',
            [DB::getTablePrefix().$table, $column],
        );

        return ['type' => strtolower(self::text($row['type'] ?? null)), 'nullable' => self::text($row['nullable'] ?? null), 'extra' => self::text($row['extra'] ?? null)];
    }

    public function test_local_times_of_vienna_move_to_utc_and_dates_stay(): void
    {
        $ids = $this->legacy('Europe/Vienna');

        $this->migrate();

        $this->assertSame('2027-01-05 18:00:00', $this->value('events', $ids['event'], 'starts_at'), 'winter time: UTC+1');
        $this->assertSame('2027-07-06 17:00:00', $this->value('events', $ids['event'], 'ends_at'), 'summer time: UTC+2');
        $this->assertSame('2026-12-31 22:30:00', $this->value('events', $ids['event'], 'announce_at'), 'over the change of the year');
        $this->assertSame('2026-10-25 02:30:00', $this->value('events', $ids['event'], 'created_at'), 'after the end of summer time');
        $this->assertSame('2026-10-24 23:59:00', $this->value('events', $ids['event'], 'updated_at'), 'just before it');
        $this->assertSame('2027-03-28 01:30:00', $this->value('people', $ids['person'], 'created_at'), 'a time skipped in spring moves by the summer offset');
        $this->assertSame('2027-10-31 01:30:00', $this->value('people', $ids['person'], 'updated_at'), 'a time that was there twice: the second, as PHP reads it');
        $this->assertSame('2027-08-01 10:00:00', $this->value('login_tokens', $ids['token'], 'expires_at'));
        $this->assertSame('2010-03-28', substr($this->value('people', $ids['person'], 'birth_date'), 0, 10), 'dates have no time zone');
        $this->assertSame('2027-07-06', substr($this->value('events', $ids['event'], 'age_reference_date'), 0, 10));

        // The models show the local times of before.
        $event = Event::query()->findOrFail($ids['event']);
        $this->assertSame('2027-01-05 19:00', $event->starts_at->format('Y-m-d H:i'));
        $this->assertSame('2027-07-06 19:00', $event->ends_at->format('Y-m-d H:i'));
        $this->assertSame('2010-03-28', Person::query()->findOrFail($ids['person'])->birth_date?->toDateString());

        $report = implode(' ', UpgradeReport::pull());
        $this->assertStringContainsString('Europe/Vienna', $report);

        // A second run changes nothing.
        $this->migrate();
        $this->assertSame('2027-01-05 18:00:00', $this->value('events', $ids['event'], 'starts_at'));
        $this->assertSame('2027-08-01 10:00:00', $this->value('login_tokens', $ids['token'], 'expires_at'));
    }

    public function test_a_run_that_broke_off_goes_on_where_it_stopped(): void
    {
        $ids = $this->legacy('Europe/Vienna');
        // The events were converted, then the run stopped.
        DB::table('events')->where('id', $ids['event'])->update(['starts_at' => '2027-01-05 18:00:00']);
        DB::table('system_meta')->insert(['key' => self::MARKER, 'value' => json_encode(['zone' => 'Europe/Vienna', 'tables' => ['events' => 'done']])]);

        $this->migrate();

        $this->assertSame('2027-01-05 18:00:00', $this->value('events', $ids['event'], 'starts_at'), 'not moved twice');
        $this->assertSame('2027-08-01 10:00:00', $this->value('login_tokens', $ids['token'], 'expires_at'));
    }

    public function test_rows_the_new_version_adds_while_a_broken_off_run_waits_are_not_moved(): void
    {
        $ids = $this->legacy('Europe/Vienna');
        try {
            $this->migrate(fn (string $table) => throw new \RuntimeException('time limit of the hoster'));
            $this->fail('the run should have stopped');
        } catch (\RuntimeException $e) {
            $this->assertSame('time limit of the hoster', $e->getMessage());
        }
        // Before the update goes on, the new version (in UTC) logs somebody in: a link valid until 12:00 UTC.
        $new = DB::table('login_tokens')->insertGetId(['person_id' => $ids['person'], 'token_hash' => hash('sha256', 'new'), 'purpose' => 'login', 'expires_at' => '2027-08-01 12:00:00']);

        $this->migrate();

        $this->assertSame('2027-08-01 10:00:00', $this->value('login_tokens', $ids['token'], 'expires_at'), 'the local time of before moves');
        $this->assertSame('2027-08-01 12:00:00', $this->value('login_tokens', $new, 'expires_at'), 'the time in UTC stays');
        $this->assertSame('2027-01-05 18:00:00', $this->value('events', $ids['event'], 'starts_at'));
    }

    public function test_the_progress_of_a_run_is_kept_also_on_sqlite(): void
    {
        // Laravel runs a migration in one transaction where the database can (SQLite): a run that broke off would forget the
        // highest ids of its first run and move the rows written since. Each block commits on its own instead.
        $migration = require database_path('migrations/'.self::MIGRATION.'.php');
        $this->assertInstanceOf(Migration::class, $migration);
        $this->assertFalse($migration->withinTransaction);
    }

    public function test_without_a_time_zone_nothing_moves(): void
    {
        $ids = $this->legacy(null);

        $this->migrate();

        $this->assertSame('2027-01-05 19:00:00', $this->value('events', $ids['event'], 'starts_at'));
        $this->assertSame('2027-08-01 12:00:00', $this->value('login_tokens', $ids['token'], 'expires_at'));
        $state = json_decode(self::text(DB::table('system_meta')->where('key', self::MARKER)->value('value')), true);
        $this->assertSame(['zone' => 'UTC', 'finished' => true], array_intersect_key((array) $state, ['zone' => 1, 'finished' => 1]));
    }

    public function test_west_of_utc_the_times_move_forward(): void
    {
        $ids = $this->legacy('America/New_York');

        $this->migrate();

        $this->assertSame('2027-01-06 00:00:00', $this->value('events', $ids['event'], 'starts_at'), 'UTC-5 in winter');
        $this->assertSame('2027-07-06 23:00:00', $this->value('events', $ids['event'], 'ends_at'), 'UTC-4 in summer');
    }

    public function test_no_timestamp_column_is_left_and_columns_keep_null_and_defaults(): void
    {
        if (! $this->onMariaDbOrMySql()) {
            $this->markTestSkipped('MariaDB and MySQL only: SQLite has one date-time type');
        }
        $this->legacy('Europe/Vienna');
        $this->migrate();

        $left = DB::select("select TABLE_NAME as t, COLUMN_NAME as c from information_schema.COLUMNS where TABLE_SCHEMA = database() and DATA_TYPE = 'timestamp'");
        $this->assertSame([], $left, 'no TIMESTAMP column (ends in 2038)');
        $this->assertSame(['type' => 'datetime', 'nullable' => 'NO', 'extra' => ''], $this->info('login_tokens', 'expires_at'));
        $this->assertSame(['type' => 'datetime', 'nullable' => 'YES', 'extra' => ''], $this->info('events', 'announce_at'));
        $this->assertSame(['z' => '+00:00'], (array) DB::selectOne('select @@session.time_zone as z'), 'the session is UTC again');
    }

    public function test_a_date_after_2038_can_be_stored(): void
    {
        $id = DB::table('login_tokens')->insertGetId(['person_id' => Person::factory()->create()->id, 'token_hash' => hash('sha256', 'y'), 'purpose' => 'login', 'expires_at' => '2040-01-01 12:00:00']);
        $this->assertSame('2040-01-01 12:00:00', $this->value('login_tokens', $id, 'expires_at'));
    }
}
