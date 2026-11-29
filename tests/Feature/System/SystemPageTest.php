<?php

namespace Tests\Feature\System;

use App\Models\AuditEvent;
use App\Models\Person;
use App\Models\Role;
use App\Models\SystemNotification;
use App\Support\Install\Defaults;
use App\Support\System\DatabaseEngine;
use App\Support\System\Disclaimer;
use App\Support\System\SystemNotifications;
use App\Support\System\SystemStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The system page in 0.34: the storage engine of the tables (R26) and "About Kasmin" with the disclaimer (N4).
 */
class SystemPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        Http::fake(['*' => Http::response([], 404)]);
    }

    private function user(string $role, string $email): Person
    {
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);

        return self::loginAddress($person->id, $email);
    }

    /** A MariaDB server with one table that was moved over as MyISAM. */
    private function fakeEngine(): DatabaseEngine
    {
        $engine = new class extends DatabaseEngine
        {
            /** @var array<string, string> */
            public array $tables = ['legacy_notes' => 'MyISAM', 'people' => 'MyISAM'];

            public function applies(): bool
            {
                return true;
            }

            public function innoDbAvailable(): ?bool
            {
                return true;
            }

            /** @return array<string, string> */
            public function tablesNotInnoDb(): array
            {
                return $this->tables;
            }

            public function convert(): array
            {
                $done = array_keys($this->tables);
                $this->tables = [];

                return $done;
            }
        };
        $this->app->instance(DatabaseEngine::class, $engine);

        return $engine;
    }

    public function test_sqlite_skips_the_engine_check(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->markTestSkipped('only on SQLite; MariaDB and MySQL run the engine check');
        }
        $this->assertNull(app(DatabaseEngine::class)->innoDbAvailable());
        $this->assertNull(app(DatabaseEngine::class)->tablesNotInnoDb());
        $this->assertNotContains('engine', array_column(app(SystemStatus::class)->checks(), 'key'));
        $this->assertSame('InnoDB', config('database.connections.mariadb.engine'));
        $this->assertSame('InnoDB', config('database.connections.mysql.engine'));
    }

    public function test_tables_without_innodb_are_an_error_and_administrators_convert_them(): void
    {
        $engine = $this->fakeEngine();
        $admin = $this->user('administrator', 'admin@example.org');
        $board = $this->user('board', 'board@example.org');

        $check = collect(app(SystemStatus::class)->checks())->firstWhere('key', 'engine');
        $this->assertSame('error', $check['status'] ?? null);
        $this->assertStringContainsString('2 tables do not use InnoDB: legacy_notes (MyISAM), people (MyISAM)', (string) $check['detail']);

        app(SystemStatus::class)->notify(app(SystemNotifications::class));
        $this->assertTrue(SystemNotification::query()->where('key', 'database_engine')->whereNull('resolved_at')->exists());

        $this->actingAs($admin)->withSession(['two_factor_passed' => true])->get('/admin/system')->assertOk()
            ->assertSee('data-convert-tables', false)->assertSee('Convert the tables to InnoDB');

        $this->actingAs($board)->withSession(['two_factor_passed' => true])->post('/admin/system/tables')->assertForbidden();
        $this->assertCount(2, (array) $engine->tablesNotInnoDb());

        $this->actingAs($admin)->withSession(['two_factor_passed' => true])->post('/admin/system/tables')->assertRedirect();
        $this->assertSame([], $engine->tablesNotInnoDb());
        $this->assertTrue(SystemNotification::query()->where('key', 'database_engine')->whereNotNull('resolved_at')->exists());
        $audit = AuditEvent::query()->where('action', 'system.tables_converted')->first();
        $this->assertNotNull($audit);
        $this->assertEquals(['legacy_notes', 'people'], $audit->meta['tables'] ?? null);
        $this->assertSame('ok', collect(app(SystemStatus::class)->checks())->firstWhere('key', 'engine')['status'] ?? null);
    }

    public function test_about_kasmin_shows_the_disclaimer_and_administrators_confirm_it(): void
    {
        $admin = $this->user('administrator', 'admin@example.org');
        $board = $this->user('board', 'board@example.org');

        $this->actingAs($admin)->withSession(['two_factor_passed' => true])->get('/admin/system')->assertOk()
            ->assertSee('About Kasmin')->assertSee('association management for organisations with events, especially children\'s and youth camps')
            ->assertSee('sections 15 and 16 of the AGPL')->assertSee('Not confirmed yet for this installation.')->assertSee('data-disclaimer-form', false);

        $this->actingAs($board)->withSession(['two_factor_passed' => true])->post('/admin/system/disclaimer', ['disclaimer' => '1'])->assertForbidden();
        $this->actingAs($admin)->withSession(['two_factor_passed' => true])->post('/admin/system/disclaimer', [])->assertSessionHasErrors('disclaimer');
        $this->assertNull(app(Disclaimer::class)->accepted());

        $this->actingAs($admin)->withSession(['two_factor_passed' => true])->post('/admin/system/disclaimer', ['disclaimer' => '1'])->assertRedirect();
        $this->assertSame('admin', app(Disclaimer::class)->accepted()['via'] ?? null);
        $this->actingAs($admin)->withSession(['two_factor_passed' => true])->get('/admin/system')->assertOk()
            ->assertSee('data-disclaimer-accepted', false)->assertSee(e($admin->fullName()).' &lt;admin@example.org&gt; (system page)', false)->assertDontSee('data-disclaimer-form', false);
    }

    public function test_a_confirmation_of_an_older_text_does_not_count(): void
    {
        DB::table('system_meta')->insert(['key' => Disclaimer::KEY, 'value' => json_encode(['version' => 0, 'at' => now()->toIso8601String(), 'name' => 'x', 'via' => 'web']), 'created_at' => now(), 'updated_at' => now()]);
        $this->assertNull(app(Disclaimer::class)->accepted());
    }
}
