<?php

namespace Tests\Feature\Events;

use App\Models\ApiToken;
use App\Models\Person;
use App\Models\Role;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Guest invitations removed (review 0.44, PA05): the pages and routes of the invitations are gone, and neither REST nor MCP
 * knows the setting "guests per registration" or the switch "guests register in this role" any more.
 */
class GuestInvitationsRemovedTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
    }

    public function test_the_pages_routes_and_fields_are_gone(): void
    {
        foreach (['public.guest', 'public.guest.store', 'portal.child.guest'] as $name) {
            $this->assertFalse(Route::has($name), $name);
        }
        $this->get('/guest/'.str_repeat('a', 48))->assertNotFound();

        $person = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $admin = self::loginAddress($person->id, 'ada@example.org');
        $token = ApiToken::issue($admin, 'test', ['events:read', 'events:write'])['plain'];
        // An older client may still send the fields: they are ignored, and the answer no longer has them.
        $event = $this->withToken($token)->postJson('/api/v1/events', ['title' => 'Quest', 'starts_at' => '2027-09-01', 'ends_at' => '2027-09-04', 'max_guests' => 2,
            'roles' => [['name' => 'Seekers', 'registered_by' => 'self', 'for_guests' => true]]])->assertCreated()
            ->assertJsonMissingPath('data.max_guests')->assertJsonMissingPath('data.roles.0.for_guests')->json('data');
        $this->assertSame('Seekers', $event['roles'][0]['name']);

        Settings::set('ai_processing', 'non_confidential');
        $mcp = ApiToken::issue($admin, 'assistant', ['events:read', 'events:write'], true)['plain'];
        $tools = (array) $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertOk()->json('result.tools');
        $this->assertNotEmpty($tools);
        $schemas = (string) json_encode($tools);
        foreach (['max_guests', 'for_guests', 'guest_invitation', 'invite_guest'] as $gone) {
            $this->assertStringNotContainsString($gone, $schemas);
        }
    }
}
