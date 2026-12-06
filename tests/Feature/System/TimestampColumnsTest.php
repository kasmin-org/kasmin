<?php

namespace Tests\Feature\System;

use App\Models\Event;
use App\Models\LoginToken;
use App\Models\Participation;
use App\Models\Person;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 0.46.2: with explicit_defaults_for_timestamp off (MariaDB before 10.10, or set so by a hoster) the first NOT NULL
 * TIMESTAMP of a table got ON UPDATE CURRENT_TIMESTAMP – a place on the waiting list or the expiry of a login link changed
 * with every update of the row. Every connection now sets the variable, and a migration repairs the columns. Since
 * package 11 there is no TIMESTAMP column any more (DATETIME, values in UTC) and new migrations must not make one.
 */
class TimestampColumnsTest extends TestCase
{
    use RefreshDatabase;

    private const array COLUMNS = [
        'participations' => 'registered_at', 'login_tokens' => 'expires_at', 'sign_ups' => 'expires_at',
        'email_changes' => 'expires_at', 'public_submissions' => 'expires_at',
        'automation_approval_tokens' => 'expires_at', 'invoice_reminders' => 'sent_at',
    ];

    private const string MIGRATION = '2027_11_30_000100_repair_timestamps_without_on_update';

    private const string UTC_MIGRATION = '2028_02_10_000100_store_times_in_utc';

    private function onMariaDbOrMySql(): bool
    {
        return in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
    }

    public function test_every_connection_to_mariadb_or_mysql_sets_explicit_defaults_for_timestamp(): void
    {
        foreach (['mariadb', 'mysql'] as $connection) {
            $options = (array) config('database.connections.'.$connection.'.options');
            $this->assertStringContainsString('explicit_defaults_for_timestamp = 1', implode(' ', array_map(strval(...), $options)), $connection);
        }
        if ($this->onMariaDbOrMySql()) {
            $this->assertSame(1, (int) DB::selectOne('select @@session.explicit_defaults_for_timestamp as v')->v);
        }
    }

    public function test_the_columns_have_neither_a_default_nor_on_update(): void
    {
        if (! $this->onMariaDbOrMySql()) {
            $this->markTestSkipped('MariaDB and MySQL only: SQLite has no ON UPDATE');
        }
        foreach (self::COLUMNS as $table => $column) {
            $info = $this->column($table, $column);
            if ($info === null) {
                continue; // a table a newer version removed
            }
            $this->assertNull($this->presetOf($info), $table.'.'.$column.' has a default');
            $this->assertStringNotContainsStringIgnoringCase('on update', (string) $info->extra, $table.'.'.$column.' changes on update');
        }
    }

    public function test_the_time_of_registration_and_the_expiry_of_a_login_link_do_not_change_on_update(): void
    {
        $this->travelTo(Carbon::parse('2027-03-01 10:00:00'));
        $event = Event::query()->create(['title' => 'Camp', 'starts_at' => '2027-08-01 10:00', 'ends_at' => '2027-08-08 16:00', 'status' => 'open']);
        $child = Person::factory()->create();
        $participation = Participation::query()->create(['event_id' => $event->id, 'person_id' => $child->id, 'role_key' => 'child', 'status' => 'waitlist', 'registered_at' => now()]);
        $token = LoginToken::query()->forceCreate(['person_id' => $child->id, 'token_hash' => hash('sha256', Str::random(48)), 'purpose' => 'login', 'expires_at' => now()->addMinutes(30)]);

        $this->travelTo(Carbon::parse('2027-03-05 12:00:00'));
        $participation->update(['status' => 'offered']);
        $token->forceFill(['failed_attempts' => 1])->save();
        DB::table('participations')->where('id', $participation->id)->update(['reserve_place' => true]);
        DB::table('login_tokens')->where('id', $token->id)->update(['scope' => 'limited']);

        $this->assertSame('2027-03-01 10:00:00', $participation->fresh()?->registered_at?->format('Y-m-d H:i:s'));
        $this->assertSame('2027-03-01 10:30:00', $token->fresh()?->expires_at?->format('Y-m-d H:i:s'));
    }

    public function test_the_migration_repairs_a_column_with_on_update_and_leaves_healthy_ones(): void
    {
        $migration = require database_path('migrations/'.self::MIGRATION.'.php');
        if (! $this->onMariaDbOrMySql()) {
            $migration->up(); // nothing to do on SQLite
            $this->addToAssertionCount(1);

            return;
        }
        // As a server with explicit_defaults_for_timestamp off created them (MariaDB 10.6: "on update current_timestamp()").
        DB::statement('alter table '.DB::getQueryGrammar()->wrapTable('participations').' modify `registered_at` timestamp not null default current_timestamp on update current_timestamp');
        DB::statement('alter table '.DB::getQueryGrammar()->wrapTable('login_tokens').' modify `expires_at` timestamp not null default current_timestamp');
        $this->assertStringContainsStringIgnoringCase('on update', (string) $this->column('participations', 'registered_at')?->extra);
        $untouched = $this->column('sign_ups', 'expires_at');

        $migration->up();
        $migration->up(); // a second run changes nothing

        foreach (['participations' => 'registered_at', 'login_tokens' => 'expires_at', 'sign_ups' => 'expires_at'] as $table => $column) {
            $info = $this->column($table, $column);
            $this->assertNotNull($info);
            $this->assertNull($this->presetOf($info), $table);
            $this->assertStringNotContainsStringIgnoringCase('on update', (string) $info->extra, $table);
            $this->assertSame('NO', strtoupper((string) $info->nullable), $table);
        }
        $this->assertEquals($untouched, $this->column('sign_ups', 'expires_at'));
    }

    public function test_no_column_is_timestamp_any_more(): void
    {
        if (! $this->onMariaDbOrMySql()) {
            $this->markTestSkipped('MariaDB and MySQL only: SQLite has one date-time type');
        }
        // Package 11: DATETIME everywhere – TIMESTAMP ends on 19 January 2038 and depends on the time zone of the session.
        $left = DB::select("select TABLE_NAME as t, COLUMN_NAME as c from information_schema.COLUMNS where TABLE_SCHEMA = database() and DATA_TYPE = 'timestamp'");
        $this->assertSame([], $left);
        $this->assertSame(['z' => '+00:00'], (array) DB::selectOne('select @@session.time_zone as z'), 'the session works in UTC');
    }

    public function test_new_migrations_use_date_time_columns(): void
    {
        $offending = [];
        $older = 0;
        $files = glob(database_path('migrations/*.php'));
        foreach ($files === false ? [] : $files as $file) {
            $code = (string) file_get_contents($file);
            if (preg_match('/->(timestamps|nullableTimestamps|timestampsTz|timestamp|timestampTz|softDeletes|softDeletesTz)\(/', $code) !== 1) {
                continue;
            }
            if (strcmp(basename($file, '.php'), self::UTC_MIGRATION) <= 0) {
                $older++; // older migrations made TIMESTAMP columns, which this one changed

                continue;
            }
            $offending[] = basename($file);
        }
        $this->assertSame([], $offending, 'use ->datetimes(), ->dateTime() and ->softDeletesDatetime() (no TIMESTAMP: it ends in 2038)');
        // A new migration dated before the conversion (a package that took an earlier date) runs after it on installations
        // that have it already: its TIMESTAMP columns would stay. The 47 older ones are those of before package 11.
        $this->assertSame(47, $older, 'a migration dated before '.self::UTC_MIGRATION.' was added with timestamp columns: use DATETIME there too');
    }

    private function column(string $table, string $column): ?\stdClass
    {
        /** @var \stdClass|null */
        return DB::selectOne(
            'select IS_NULLABLE as nullable, COLUMN_DEFAULT as preset, EXTRA as extra from information_schema.COLUMNS where TABLE_SCHEMA = database() and TABLE_NAME = ? and COLUMN_NAME = ?',
            [DB::getTablePrefix().$table, $column],
        );
    }

    private function presetOf(\stdClass $info): ?string
    {
        $preset = $info->preset ?? null;

        return $preset === null || strtoupper((string) $preset) === 'NULL' ? null : (string) $preset;
    }
}
