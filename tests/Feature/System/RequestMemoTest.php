<?php

namespace Tests\Feature\System;

use App\Models\Group;
use App\Models\Person;
use App\Models\Role;
use App\Support\Auth\Permissions;
use App\Support\Install\Defaults;
use App\Support\RequestMemo;
use App\Support\Settings;
use App\Support\System\Cron;
use App\Support\System\CronTask;
use App\Support\System\SystemNotifications;
use Closure;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithConsoleEvents;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * What a request asks the database again and again (settings, rights, who gets the system notifications) is asked once – and
 * is never out of date: not after a change in the same request, not in the next request, command or task of the same process,
 * not for another person.
 */
class RequestMemoTest extends TestCase
{
    use RefreshDatabase;
    use WithConsoleEvents;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        $this->withoutMiddleware(AuthenticateSession::class);
    }

    private function person(?string $role, string $email): Person
    {
        $person = Person::factory()->create();
        if ($role !== null) {
            $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);
        }

        return self::loginAddress($person->id, $email);
    }

    /** How often the database is asked while the function runs. */
    private function queries(Closure $work): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $work();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }

    /** A change the application does not see happening: another visitor, another process. */
    private function elsewhere(Closure $write): void
    {
        $connection = DB::connection();
        $events = $connection->getEventDispatcher(); // null inside another call of this function
        $connection->unsetEventDispatcher();
        try {
            $write();
        } finally {
            if ($events !== null) {
                $connection->setEventDispatcher($events);
            }
        }
    }

    public function test_rights_are_asked_once_and_again_after_anything_was_written(): void
    {
        $admin = $this->person('administrator', 'admin@example.org');
        $this->assertSame(1, $this->queries(function () use ($admin): void {
            for ($i = 0; $i < 5; $i++) {
                $this->assertTrue($admin->isAdministrator());
            }
        }));
        $this->assertTrue(Permissions::allows($admin, 'finance', 'edit'));
        $this->assertSame(0, $this->queries(fn () => [Permissions::allows($admin, 'finance', 'edit'), $admin->isAdministrative(), $admin->activeRoleKeys()]));

        // Taken away without a model, as lists and imports write: gone at once.
        DB::table('role_assignments')->where('person_id', $admin->id)->delete();
        $this->assertFalse($admin->isAdministrator());
        $this->assertFalse($admin->isAdministrative());
        $this->assertFalse(Permissions::allows($admin, 'finance'));
        $this->assertSame([], $admin->activeRoleKeys());
        $this->assertFalse(app(SystemNotifications::class)->administrators()->contains('id', $admin->id));
    }

    public function test_a_right_given_in_a_transaction_that_is_rolled_back_is_gone(): void
    {
        $person = $this->person(null, 'robin@example.org');
        $this->assertFalse($person->isAdministrator());
        DB::beginTransaction();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->assertTrue($person->isAdministrator());
        $this->assertTrue(Permissions::allows($person, 'settings', 'edit'));
        DB::rollBack();
        $this->assertFalse($person->isAdministrator());
        $this->assertFalse(Permissions::allows($person, 'settings', 'edit'));
    }

    public function test_who_locks_rows_or_begins_a_transaction_asks_again(): void
    {
        $this->assertTrue(RequestMemo::reads('select * from "people" where "id" = ?'));
        $this->assertTrue(RequestMemo::reads('(select "key" from "roles") union (select "key" from "groups")'));
        foreach (['select * from `people` where `id` = ? for update', 'SELECT * FROM people FOR UPDATE', 'select * from people for  share', 'select * from people lock in share mode',
            'select * from "people" for update skip locked', 'update "people" set "x" = ?', 'insert into "people" ("x") values (?)', 'delete from "people"', 'with x as (select 1) update people set a = 1'] as $sql) {
            $this->assertFalse(RequestMemo::reads($sql), $sql);
        }

        $admin = $this->person('administrator', 'admin@example.org');
        $other = $this->person('administrator', 'other@example.org');
        Settings::set('organisation_name', 'One');
        $state = fn (): array => [$admin->isAdministrator(), Permissions::allows($admin, 'settings', 'edit'), count(app(SystemNotifications::class)->administrators()), Settings::get('organisation_name')];
        $elsewhere = fn (string $name, ?string $ends) => $this->elsewhere(function () use ($admin, $name, $ends): void {
            DB::table('role_assignments')->where('person_id', $admin->id)->update(['ends_on' => $ends]);
            DB::table('system_meta')->where('key', 'organisation_name')->update(['value' => $name]);
        });

        // Asked, then changed by somebody else, then the transaction begins: everything is asked again.
        $this->assertSame([true, true, 2, 'One'], $state());
        $elsewhere('Two', '2000-01-01');
        $this->assertSame([true, true, 2, 'One'], $state());
        DB::transaction(function () use ($state, $elsewhere, $other): void {
            $this->assertSame([false, false, 1, 'One'], $state(), 'rights with every transaction, the settings with the outermost one (the test itself runs in one)');
            // Asked inside the transaction, changed by somebody else, then the lock (as MariaDB and MySQL say it; SQLite has no such words).
            $elsewhere('Three', null);
            $this->assertSame([false, false, 1, 'One'], $state());
            DB::getEventDispatcher()?->dispatch(new QueryExecuted('select * from `roles` where `key` = ? for update', ['administrator'], 1.0, DB::connection()));
            $this->assertSame([true, true, 2, 'One'], $state());
            DB::getEventDispatcher()?->dispatch(new QueryExecuted('select `value` from `system_meta` where `key` = ? for update', ['x'], 1.0, DB::connection()));
            $this->assertSame([true, true, 2, 'Three'], $state(), 'the lock of a setting');
            // The check of the last administrator under its lock.
            $elsewhere('Three', '2000-01-01');
            DB::table('roles')->where('key', 'administrator')->lockForUpdate()->first();
            DB::getEventDispatcher()?->dispatch(new QueryExecuted('select * from `roles` where `key` = ? for update', ['administrator'], 1.0, DB::connection()));
            $this->assertSame([$other->id], Permissions::administrators());
            $this->assertSame([false, false, 1, 'Three'], $state());
        });
    }

    public function test_the_next_request_of_the_same_process_asks_again(): void
    {
        $admin = $this->person('administrator', 'admin@example.org');
        $other = $this->person('administrator', 'other@example.org');
        $this->actingAs($admin)->withSession(['two_factor_passed' => true])->get('/admin/roles')->assertOk();
        $this->assertTrue($admin->isAdministrator());
        // Somebody else takes the role away between two requests.
        $this->elsewhere(fn () => DB::table('role_assignments')->where('person_id', $admin->id)->delete());
        $this->assertTrue($admin->isAdministrator(), 'the test itself: within one request nothing is asked twice');
        $this->actingAs($admin)->withSession(['two_factor_passed' => true])->get('/admin/roles')->assertForbidden();
        $this->assertFalse($admin->isAdministrator());
        $this->actingAs($other)->withSession(['two_factor_passed' => true])->get('/admin/roles')->assertOk();
    }

    public function test_another_person_never_gets_the_answer_of_the_one_before(): void
    {
        $admin = $this->person('administrator', 'admin@example.org');
        $treasurer = $this->person('treasurer', 'treasurer@example.org');
        $guardian = $this->person(null, 'guardian@example.org');
        // In one request, as the preview "view as" and lists of people ask about several people.
        $this->assertSame([true, false, false], [$admin->isAdministrator(), $treasurer->isAdministrator(), $guardian->isAdministrator()]);
        $this->assertSame([true, true, false], [Permissions::allows($admin, 'finance', 'edit'), Permissions::allows($treasurer, 'finance', 'edit'), Permissions::allows($guardian, 'finance')]);
        $this->assertSame([true, false], [Permissions::allows($admin, 'settings'), Permissions::allows($treasurer, 'settings')]);

        $this->actingAs($admin)->withSession(['two_factor_passed' => true])->get('/admin/roles')->assertOk();
        $this->actingAs($treasurer)->withSession(['two_factor_passed' => true])->get('/admin/roles')->assertForbidden();
        $this->actingAs($treasurer)->withSession(['two_factor_passed' => true])->get('/admin/invoices')->assertOk();
        $this->actingAs($guardian)->withSession(['two_factor_passed' => true])->get('/admin/invoices')->assertForbidden();
    }

    public function test_a_locked_administrator_gets_no_system_notification_from_then_on(): void
    {
        $admin = $this->person('administrator', 'admin@example.org');
        $second = $this->person('administrator', 'second@example.org');
        $notifications = app(SystemNotifications::class);
        $this->assertSame([$admin->id, $second->id], $notifications->administrators()->pluck('id')->all());
        $this->assertSame(0, $this->queries(fn () => $notifications->administrators()));
        DB::table('people')->where('id', $second->id)->update(['login_locked_at' => now()]);
        $this->assertSame([$admin->id], $notifications->administrators()->pluck('id')->all());
        $this->assertSame([$admin->id], Permissions::administrators());
    }

    public function test_a_role_through_a_group_ends_with_the_membership(): void
    {
        $person = $this->person(null, 'robin@example.org');
        $group = Group::query()->create(['name' => 'Board', 'kind' => 'manual']);
        DB::table('group_role_assignments')->insert(['group_id' => $group->id, 'role_id' => Role::query()->where('key', 'board')->value('id'), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('group_memberships')->insert(['group_id' => $group->id, 'person_id' => $person->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertTrue(Permissions::allows($person, 'people', 'edit'));
        DB::table('group_memberships')->where('person_id', $person->id)->delete();
        $this->assertFalse(Permissions::allows($person, 'people'));
    }

    public function test_settings_are_read_with_one_query_and_again_after_a_change(): void
    {
        Settings::set('organisation_name', 'Club');
        Settings::flush();
        $this->assertSame(1, $this->queries(fn () => [Settings::get('organisation_name'), Settings::get('currency'), Settings::bool('use_children'), Settings::get('never_stored'), Settings::get('default_locale')]));
        $this->assertSame('Club', Settings::get('organisation_name'));
        $this->assertNull(Settings::get('never_stored'));
        $this->assertSame('fallback', Settings::get('never_stored', 'fallback'));

        // Written by the class: known without asking again, with everything read before.
        Settings::set('organisation_name', 'Choir');
        $this->assertSame(0, $this->queries(fn () => $this->assertSame(['Choir', 'EUR'], [Settings::get('organisation_name'), Settings::get('currency')])));
        // Written past the class, as some pages do: read again.
        DB::table('system_meta')->where('key', 'organisation_name')->update(['value' => 'Band']);
        $this->assertSame('Band', Settings::get('organisation_name'));
        // Writing other tables does not make the settings be read again.
        $this->person(null, 'robin@example.org');
        $this->assertSame(0, $this->queries(fn () => Settings::get('organisation_name')));
        // A change that is rolled back.
        DB::beginTransaction();
        Settings::set('organisation_name', 'Orchestra');
        $this->assertSame('Orchestra', Settings::get('organisation_name'));
        DB::rollBack();
        $this->assertSame('Band', Settings::get('organisation_name'));
    }

    public function test_long_values_are_only_read_when_asked_for(): void
    {
        $long = str_repeat('x', 5000);
        Settings::set('long_value', $long);
        Settings::set('organisation_name', 'Club');
        Settings::flush();
        $this->assertSame(1, $this->queries(fn () => Settings::get('organisation_name')));
        $this->assertSame(1, $this->queries(fn () => $this->assertSame($long, Settings::get('long_value'))));
        $this->assertSame(0, $this->queries(fn () => $this->assertSame($long, Settings::get('long_value'))));
        Settings::set('long_value', 'short');
        $this->assertSame('short', Settings::get('long_value'));
        Settings::flush();
        $this->assertSame('short', Settings::get('long_value'));
    }

    public function test_nothing_outlives_a_request_a_command_or_a_task_of_the_cron_job(): void
    {
        $admin = $this->person('administrator', 'admin@example.org');
        $state = fn (): array => [Settings::get('organisation_name'), $admin->isAdministrator()];
        $change = fn (string $name, bool $administrator) => $this->elsewhere(function () use ($name, $administrator, $admin): void {
            DB::table('system_meta')->updateOrInsert(['key' => 'organisation_name'], ['value' => $name]);
            DB::table('role_assignments')->where('person_id', $admin->id)->update(['ends_on' => $administrator ? null : '2000-01-01']);
        });
        $change('One', true);
        RequestMemo::end();
        $this->assertSame(['One', true], $state());

        $change('Two', false);
        $this->assertSame(['One', true], $state());
        $this->get('/login');
        $this->assertSame(['Two', false], $state(), 'after a request');

        $change('Three', true);
        Artisan::call('list');
        $this->assertSame(['Three', true], $state(), 'after a command');

        // Two tasks in one call of the cron job: the second does not work with what the first has read.
        $seen = [];
        $cron = new Cron([
            new CronTask('first', function () use (&$seen, $state, $change): void {
                $seen[] = $state();
                $change('Four', false);
                $seen[] = $state();
            }),
            new CronTask('second', function () use (&$seen, $state): void {
                $seen[] = $state();
            }),
        ]);
        $this->elsewhere(fn () => $cron->run());
        $this->assertSame([['Three', true], ['Three', true], ['Four', false]], $seen);
    }
}
