<?php

namespace Tests\Feature\System;

use App\Models\ContactPoint;
use App\Models\MailTemplate;
use App\Models\Person;
use App\Models\User;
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

        $this->postJson('/system/hooks/demo', [], $headers)->assertNotFound(); // testing environment ≠ demo

        $this->app['env'] = 'demo';
        $this->postJson('/system/hooks/demo', [], $headers)->assertOk()->assertJson(['installed' => true]);
        $this->assertTrue(User::query()->where('email', 'admin@demo.example.org')->exists());
        // Families of the demo: children with their legal guardians, the first one pays; every person has its own address.
        $child = Person::query()->whereNotNull('payer_id')->firstOrFail();
        $this->assertTrue($child->guardians()->whereKey($child->payer_id)->exists());
        $this->assertTrue($child->hasAddress());
        $this->assertSame(0, ContactPoint::query()->where('type', 'email')->where('value', 'not like', '%demo.example.org')->count());

        $this->assertSame('1', Settings::get('auto_update_days'), 'demos follow a release after one day');
        Settings::set('auto_update_days', '10');
        $this->postJson('/system/hooks/demo', [], $headers)->assertOk()->assertJson(['installed' => false]);
        $this->assertSame('1', Settings::get('auto_update_days'));
        $admin = User::query()->where('email', 'admin@demo.example.org')->value('id');
        User::query()->whereKey($admin)->update(['name' => 'Changed']);
        config(['cache.default' => 'database']); // as on shared hosting: the cache table is deleted with everything else
        $this->postJson('/system/hooks/demo?reset=1', [], $headers)->assertOk()->assertJson(['installed' => true]);
        config(['cache.default' => 'array']);
        $this->assertSame('Demo Admin', User::query()->where('email', 'admin@demo.example.org')->value('name'));
        $this->assertGreaterThan(10, MailTemplate::query()->count());
        $this->postJson('/system/hooks/upgrade', [], $headers)->assertOk()->assertJson(['ok' => true]);
        $this->getJson('/system/cron?token='.$this->token)->assertOk()->assertJson(['ok' => true]);
    }
}
