<?php

namespace Tests\Feature\Api;

use App\Mcp\ApiTool;
use App\Models\ApiToken;
use App\Models\Automation;
use App\Models\Event;
use App\Models\OutgoingMail;
use App\Models\Participation;
use App\Models\Person;
use App\Models\Role;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Testing\TestResponse;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use ReflectionClass;
use Tests\Support\ListsMcpTools;
use Tests\TestCase;

/**
 * REST and MCP for the registrations of an event (change several, quiet registration, one tool for a registration), the tools of the
 * functions that are switched off, the Idempotency-Key of MCP calls, the limit of calls and what /me says.
 */
class EventsAndSwitchesApiTest extends TestCase
{
    use ListsMcpTools;
    use RefreshDatabase;

    private Person $user;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('ai_processing', 'non_confidential');
        $person = Person::factory()->create(['birth_date' => '1980-01-01']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->user = self::loginAddress($person->id, 'owner@example.org');
        $this->event = Event::query()->create(['title' => 'Summer camp', 'starts_at' => now()->addMonths(3), 'ends_at' => now()->addMonths(3)->addWeek(), 'status' => 'open', 'bus_seats' => 10]);
        $this->event->roles()->create(['role_key' => 'child', 'name' => 'Child', 'capacity' => 20]);
    }

    /** @param  list<string>  $scopes */
    private function token(array $scopes, bool $mcp = false): string
    {
        return ApiToken::issue($this->user, 'test', $scopes, $mcp)['plain'];
    }

    private function place(string $status = 'registered'): Participation
    {
        return Participation::query()->create(['event_id' => $this->event->id, 'person_id' => Person::factory()->create(['birth_date' => '2016-01-01'])->id, 'role_key' => 'child', 'status' => $status, 'registered_at' => now()]);
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return TestResponse<JsonResponse>
     */
    private function callTool(string $token, string $name, array $arguments = []): TestResponse
    {
        return $this->withToken($token)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $arguments]]);
    }

    public function test_several_registrations_change_at_once_with_a_preview_and_reasons(): void
    {
        $token = $this->token(['events:read', 'events:write']);
        [$a, $b, $waiting, $other] = [$this->place(), $this->place('confirmed'), $this->place('waitlist'), $this->place()];
        $other->forceFill(['event_id' => Event::query()->create(['title' => 'Other', 'starts_at' => now()->addYear(), 'ends_at' => now()->addYear()->addDay(), 'status' => 'open'])->id])->save();
        $url = "/api/v1/events/{$this->event->public_id}/participations/change";
        $ids = [$a->id, $b->id, $waiting->id, $other->id];

        $preview = $this->withToken($token)->postJson($url, ['participations' => $ids, 'status' => 'attended', 'dry_run' => true])->assertOk()
            ->assertJsonPath('data.dry_run', true)->assertJsonPath('data.changed', 2);
        $this->assertCount(2, (array) $preview->json('data.refused'));
        $this->assertSame(['registered', 'confirmed'], [$a->refresh()->status, $b->refresh()->status], 'a preview changes nothing');

        $this->withToken($token)->postJson($url, ['participations' => $ids, 'status' => 'attended'])->assertOk()->assertJsonPath('data.changed', 2)->assertJsonPath('data.dry_run', false);
        $this->assertSame(['attended', 'attended', 'waitlist'], [$a->refresh()->status, $b->refresh()->status, $waiting->refresh()->status]);

        $this->withToken($token)->postJson($url, ['participations' => [$a->id, $b->id], 'bus' => false])->assertOk()->assertJsonPath('data.changed', 2);
        $this->assertFalse($a->refresh()->bus);
        $this->assertSame('attended', $a->status, 'what is not sent stays');
        $this->withToken($token)->postJson($url, ['participations' => [$waiting->id], 'bus' => false])->assertOk()->assertJsonPath('data.changed', 0);

        $this->withToken($token)->postJson($url, ['participations' => [$a->id]])->assertUnprocessable();
        $this->withToken($token)->postJson($url, ['participations' => [$a->id], 'status' => 'cancelled'])->assertUnprocessable();
        $this->withToken($token)->postJson($url, ['participations' => range(1, 501), 'status' => 'attended'])->assertUnprocessable();
        $this->withToken($this->token(['events:read']))->postJson($url, ['participations' => [$a->id], 'status' => 'attended'])->assertForbidden();
        $this->event->update(['bus_seats' => null]);
        $this->withToken($token)->postJson($url, ['participations' => [$a->id], 'bus' => true])->assertUnprocessable()->assertJsonValidationErrors('bus');
    }

    public function test_the_tool_changes_several_registrations_like_rest(): void
    {
        $token = $this->token(['events:read', 'events:write'], true);
        $place = $this->place();
        $result = $this->callTool($token, 'change_participations', ['id' => $this->event->public_id, 'participations' => [$place->id], 'status' => 'confirmed'])->assertOk();
        $this->assertFalse((bool) $result->json('result.isError'));
        $this->assertSame('confirmed', $place->refresh()->status);
    }

    public function test_one_tool_changes_a_registration_and_the_old_three_are_gone(): void
    {
        $token = $this->token(['events:read', 'events:write'], true);
        $names = $this->offeredTools($token);
        $this->assertContains('update_participation', $names);
        $this->assertSame([], array_intersect(['update_participation_status', 'set_reduced_place', 'set_participation_bus'], $names));
        $place = $this->place();
        $this->callTool($token, 'update_participation', ['id' => $place->id, 'status' => 'attended', 'bus' => false])->assertOk();
        $this->assertSame(['attended', false], [$place->refresh()->status, $place->bus]);
        $this->assertTrue((bool) $this->callTool($token, 'update_participation', ['id' => $place->id, 'price' => 5, 'price_reason' => 'x'])->json('result.isError'), 'the price needs finance:write');
    }

    public function test_a_quiet_registration_sends_no_mail_and_ignores_the_registration_period(): void
    {
        $token = $this->token(['people:read', 'events:read', 'events:write']);
        $this->event->update(['status' => 'closed', 'starts_at' => now()->subYear(), 'ends_at' => now()->subYear()->addWeek()]);
        $kim = Person::factory()->create(['birth_date' => '2016-01-01', 'email' => 'kim@example.org']);
        $url = "/api/v1/events/{$this->event->public_id}/registrations";

        $this->withToken($token)->postJson($url, ['person' => $kim->public_id, 'role' => 'child'])->assertUnprocessable();
        $before = OutgoingMail::query()->count();
        $this->withToken($token)->postJson($url, ['person' => $kim->public_id, 'role' => 'child', 'quiet' => true, 'status' => 'attended'])->assertCreated()->assertJsonPath('data.status', 'attended');
        $this->assertSame($before, OutgoingMail::query()->count(), 'nobody is told');
        // Nor does an automation on the status start: taking over history mails nobody and invoices nothing.
        Automation::query()->create(['key' => 'on_attended', 'name' => 'Mail at once', 'action' => 'custom', 'trigger' => 'on_status', 'trigger_config' => ['statuses' => ['attended', 'registered']],
            'config' => ['target' => ['source' => 'subject'], 'steps' => [['type' => 'send_mail', 'template' => 'event_information', 'to' => 'guardians']]], 'mode' => 'automatic', 'active' => true]);
        $lee = Person::factory()->create(['birth_date' => '2016-01-01', 'email' => 'lee@example.org']);
        $this->withToken($token)->postJson($url, ['person' => $lee->public_id, 'role' => 'child', 'quiet' => true, 'status' => 'attended'])->assertCreated();
        $this->assertSame($before, OutgoingMail::query()->count(), 'no automation ran');
        $this->withToken($token)->postJson($url, ['person' => Person::factory()->create(['birth_date' => '2016-01-01'])->public_id, 'role' => 'child', 'status' => 'attended'])->assertUnprocessable();
        $this->withToken($token)->postJson($url, ['person' => Person::factory()->create(['birth_date' => '2016-01-01'])->public_id, 'role' => 'child', 'quiet' => true, 'status' => 'cancelled'])->assertUnprocessable();
    }

    public function test_the_tools_of_a_function_that_is_switched_off_are_not_listed(): void
    {
        $token = $this->token(ApiToken::SCOPES, true);
        Settings::set('use_accounting', '0');
        Settings::set('use_letters', '0');
        Settings::set('use_children', '0');
        $off = $this->offeredTools($token);
        foreach (['list_accounts', 'list_cost_centers', 'list_funds', 'get_budgets', 'list_expense_claims', 'list_fixed_assets', 'list_letters', 'list_guardians', 'create_supplier_invoice'] as $name) {
            $this->assertNotContains($name, $off, $name);
        }
        $this->assertContains('list_invoices', $off);
        $this->assertContains('update_participation', $off);

        Settings::set('use_accounting', '1');
        Settings::set('use_letters', '1');
        Settings::set('use_children', '1');
        Settings::set('use_cost_centers', '1');
        Settings::set('use_funds', '1');
        $on = $this->offeredTools($token);
        foreach (['list_accounts', 'list_letters', 'list_guardians', 'create_supplier_invoice', 'list_cost_centers', 'list_funds'] as $name) {
            $this->assertContains($name, $on, $name);
        }

        // The parts of the accounting each follow their own switch.
        Settings::set('use_cost_centers', '0');
        Settings::set('use_budgets', '0');
        Settings::set('use_expenses', '0');
        $parts = $this->offeredTools($token);
        foreach (['list_cost_centers', 'list_funds', 'get_budgets', 'list_expense_claims'] as $name) {
            $this->assertNotContains($name, $parts, $name);
        }
        $this->withToken($token)->getJson('/api/v1/accounting/cost-centers')->assertStatus(409);
        $this->withToken($this->token(['people:read']))->getJson('/api/v1/accounting/cost-centers')->assertForbidden(); // the scope first: nothing is learned without it
        $this->withToken($token)->getJson('/api/v1/people/'.$this->user->public_id.'/guardians')->assertOk();
        Settings::set('use_children', '0');
        $this->assertNotContains('list_guardians', $this->offeredTools($token), 'REST answers as before, the tool is not listed');
    }

    public function test_every_tool_that_can_send_a_mail_is_marked_destructive(): void
    {
        $found = [];
        foreach (array_filter((array) glob(base_path('app/Mcp/Tools/*.php')), is_string(...)) as $file) {
            $class = 'App\\Mcp\\Tools\\'.basename($file, '.php');
            if (! class_exists($class) || ! is_subclass_of($class, ApiTool::class)) {
                continue;
            }
            $reflection = new ReflectionClass($class);
            $name = $reflection->getAttributes(Name::class)[0]->newInstance()->value;
            if (in_array($name, ['register_participant', 'record_payment', 'send_invoice', 'offer_places', 'update_participation', 'change_participations'], true)) {
                $this->assertNotSame([], $reflection->getAttributes(IsDestructive::class), "{$name} is destructive");
                $found[] = $name;
            }
        }
        $this->assertCount(6, $found);
    }

    public function test_a_repeated_call_with_the_same_idempotency_key_registers_once(): void
    {
        $token = $this->token(['people:read', 'events:read', 'events:write'], true);
        $kim = Person::factory()->create(['birth_date' => '2016-01-01']);
        $args = ['id' => $this->event->public_id, 'person' => $kim->public_id, 'role' => 'child', 'idempotency_key' => 'import-kim-1'];
        $first = $this->callTool($token, 'register_participant', $args)->assertOk();
        $second = $this->callTool($token, 'register_participant', $args)->assertOk();
        $this->assertFalse((bool) $first->json('result.isError'));
        $this->assertSame($first->json('result.content.0.text'), $second->json('result.content.0.text'), 'the first answer comes back');
        $this->assertSame(1, Participation::query()->where('person_id', $kim->id)->count());
        // Without a key a repetition is refused as before (already registered).
        $this->assertTrue((bool) $this->callTool($token, 'register_participant', array_diff_key($args, ['idempotency_key' => 1]))->json('result.isError'));

        $tools = (array) $this->withToken($token)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list', 'params' => []])->json('result.tools');
        $properties = fn (string $tool): array => (array) data_get(collect($tools)->firstWhere('name', $tool), 'inputSchema.properties');
        $this->assertArrayHasKey('idempotency_key', $properties('register_participant'));
        $this->assertArrayNotHasKey('idempotency_key', $properties('whoami'), 'a tool that only reads has none');
    }

    public function test_a_tool_call_counts_once_against_the_limit(): void
    {
        $token = $this->token(['people:read'], true);
        for ($i = 0; $i < 70; $i++) {
            $this->assertFalse((bool) $this->callTool($token, 'whoami')->assertOk()->json('result.isError'), "call {$i}");
        }
    }

    public function test_me_says_which_functions_are_switched_on(): void
    {
        $token = $this->token(['people:read'], true);
        Settings::set('use_accounting', '0');
        Settings::set('use_letters', '1');
        Settings::set('use_children', '1');
        $me = $this->withToken($token)->getJson('/api/v1/me')->assertOk();
        $me->assertJsonPath('data.features.accounting', false)->assertJsonPath('data.features.letters', true)->assertJsonPath('data.features.children', true)
            ->assertJsonPath('data.features.funds', false)->assertJsonPath('data.ai_processing', 'non_confidential')->assertJsonPath('data.hold_mails', true);
        foreach (['accounting', 'cost_centers', 'funds', 'budgets', 'expenses', 'balance_sheet', 'letters', 'children'] as $feature) {
            $me->assertJsonStructure(['data' => ['features' => [$feature]]]);
        }
    }
}
