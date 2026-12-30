<?php

namespace Tests\Feature\System;

use App\Models\ContactPoint;
use App\Models\MailTemplate;
use App\Models\Person;
use App\Support\Demo\DemoData;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class HookTest extends TestCase
{
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->token = str_repeat('a1B2', 10);
        Schema::dropAllTables();
    }

    protected function tearDown(): void
    {
        Schema::dropAllTables();
        RefreshDatabaseState::$migrated = false;
        parent::tearDown();
    }

    public function test_hooks_are_disabled_without_or_with_a_wrong_token(): void
    {
        config(['kasmin.hook_token' => null]);
        $this->postJson('/system/hooks/upgrade')->assertNotFound();
        config(['kasmin.hook_token' => $this->token]);
        $this->postJson('/system/hooks/upgrade', [], ['Authorization' => 'Bearer wrong'])->assertNotFound();
        config(['kasmin.hook_token' => 'short']);
        $this->postJson('/system/hooks/upgrade', [], ['Authorization' => 'Bearer short'])->assertNotFound();
    }

    public function test_demo_hook_installs_demo_data_once_and_only_in_demo_environments(): void
    {
        config(['kasmin.hook_token' => $this->token, 'kasmin.demo.locale' => 'de', 'kasmin.demo.admin_email' => 'admin@demo.example.org', 'kasmin.demo.email_domain' => 'demo.example.org']);
        $headers = ['Authorization' => 'Bearer '.$this->token];
        // The hook asks for the demo of the real instances (30 families, 15 staff); the test makes 3 and 2 of them, which
        // shows the same (0.47: two demos of 30 families took most of the time of this test).
        $demo = new class extends DemoData
        {
            /** @var list<array{int, int}> */
            public array $asked = [];

            public function generate(string $locale = 'de', int $families = 30, int $staff = 15, int $seed = 2026, string $emailDomain = 'example.org'): array
            {
                $this->asked[] = [$families, $staff];

                return parent::generate($locale, min($families, 3), min($staff, 2), $seed, $emailDomain);
            }
        };
        $this->app->instance(DemoData::class, $demo);

        $this->postJson('/system/hooks/demo', [], $headers)->assertNotFound(); // testing environment ≠ demo

        $this->app['env'] = 'demo';
        $this->postJson('/system/hooks/demo', [], $headers)->assertOk()->assertJson(['installed' => true]);
        $this->assertTrue(self::canLogIn('admin@demo.example.org'));
        // Families of the demo: children with exactly one legal guardian, who pays; every person has its own address.
        $child = Person::query()->whereHas('guardians')->firstOrFail();
        $this->assertSame(1, $child->guardians()->count());
        $this->assertTrue($child->hasAddress());
        $this->assertSame(0, ContactPoint::query()->where('type', 'email')->where('value', 'not like', '%demo.example.org')->count());

        $this->assertSame('1', Settings::get('auto_update_days'), 'demos follow a release after one day');
        Settings::set('auto_update_days', '10');
        $this->postJson('/system/hooks/demo', [], $headers)->assertOk()->assertJson(['installed' => false]);
        $this->assertSame('1', Settings::get('auto_update_days'));
        Person::query()->whereKey(self::loginOf('admin@demo.example.org')->id)->update(['first_name' => 'Changed']);
        config(['cache.default' => 'database']); // as on shared hosting: the cache table is deleted with everything else
        $this->postJson('/system/hooks/demo?reset=1', [], $headers)->assertOk()->assertJson(['installed' => true]);
        config(['cache.default' => 'array']);
        $this->assertSame('Demo Admin', self::loginOf('admin@demo.example.org')->fullName());
        $this->assertGreaterThan(10, MailTemplate::query()->count());
        $this->assertSame([[30, 15], [30, 15]], $demo->asked, 'the real demo: 30 families and 15 staff, made twice');
        $this->postJson('/system/hooks/upgrade', [], $headers)->assertOk()->assertJson(['ok' => true]);
        $this->getJson('/system/cron?token='.$this->token)->assertOk()->assertJson(['ok' => true]);
    }

    /** The web cron needs no token; the hooks stay closed without the hook token. */
    public function test_the_web_cron_is_open_and_the_hooks_stay_closed(): void
    {
        config(['kasmin.hook_token' => null]);
        foreach (['upgrade', 'update', 'demo'] as $hook) {
            $this->postJson('/system/hooks/'.$hook)->assertNotFound();
            $this->postJson('/system/hooks/'.$hook.'?token[]=x')->assertNotFound();
        }
        $this->getJson('/system/cron')->assertStatus(503)->assertExactJson(['ok' => false, 'message' => 'Not installed.']); // nothing installed here
    }
}
