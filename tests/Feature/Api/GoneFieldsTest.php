<?php

namespace Tests\Feature\Api;

use App\Models\ApiToken;
use App\Models\Event;
use App\Models\Form;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\Role;
use App\Support\Api\GoneFields;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * One rule for the fields the admin interface no longer has: REST and MCP refuse them with 422 and name them as no longer
 * supported, with what to do instead – never ignored, whatever the value. The list is GoneFields.
 */
class GoneFieldsTest extends TestCase
{
    use RefreshDatabase;

    private Person $admin;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($person->id, 'owner@example.org');
        $this->token = ApiToken::issue($this->admin, 'test', ApiToken::SCOPES)['plain'];
    }

    /** The route of an endpoint of the list, by its controller and method. */
    private static function route(string $action): ?Route
    {
        foreach (Router::getRoutes()->getRoutes() as $route) {
            if ($route->getActionName() === $action && str_starts_with($route->uri(), 'api/v1/')) {
                return $route;
            }
        }

        return null;
    }

    /**
     * The input with the field at its path: "roles.*.role_discount" gives {"roles": [{"role_discount": true}]}.
     *
     * @return array<mixed>
     */
    private static function input(string $path): array
    {
        $value = [Str::afterLast($path, '.') => true];
        foreach (array_reverse(array_slice(explode('.', $path), 0, -1)) as $segment) {
            $value = $segment === '*' ? [$value] : [$segment => $value];
        }

        return $value;
    }

    public function test_every_gone_field_of_every_endpoint_is_refused_with_its_name(): void
    {
        $this->assertNotSame([], GoneFields::all());
        foreach (GoneFields::all() as $action => $paths) {
            $route = self::route($action);
            $this->assertNotNull($route, "{$action} is an endpoint of the API");
            $method = strtolower(array_values(array_diff($route->methods(), ['HEAD']))[0]);
            $uri = '/'.preg_replace('/\{[^}]+\}/', '1', $route->uri());
            foreach ($paths as $path => $instead) {
                $found = str_replace('*', '0', $path);
                $errors = (array) $this->withToken($this->token)->json($method, $uri, self::input($path))->assertStatus(422)->json('errors');
                $this->assertSame([GoneFields::message(Str::afterLast($path, '.'), $instead)], $errors[$found] ?? null, "{$method} {$uri}: {$path}");
            }
        }
    }

    public function test_nothing_of_a_request_with_a_gone_field_is_done(): void
    {
        $event = ['title' => 'Summer camp', 'starts_at' => '2027-07-01 10:00', 'ends_at' => '2027-07-08 16:00'];
        // A role discount ignored would be the full price; a registration "not binding" ignored would be binding.
        $this->withToken($this->token)->postJson('/api/v1/events', $event + ['roles' => [['name' => 'Child', 'price' => 300, 'role_discount' => 50]]])
            ->assertUnprocessable()->assertJsonValidationErrors(['roles.0.role_discount' => 'no longer supported']);
        $this->withToken($this->token)->postJson('/api/v1/events', $event + ['registration_binding' => false])->assertUnprocessable()->assertJsonValidationErrors('registration_binding');
        $this->assertSame(0, Event::query()->count());
        // Whatever the value: also false, null or the value that was the default.
        foreach ([false, null, 'or'] as $value) {
            $this->withToken($this->token)->postJson('/api/v1/mailings', ['name' => 'News', 'combine' => $value])->assertUnprocessable()->assertJsonValidationErrors('combine');
        }
        $this->withToken($this->token)->patchJson('/api/v1/settings', ['use_account_numbers' => true, 'organisation_name' => 'Changed'])->assertUnprocessable()
            ->assertJsonValidationErrors(['use_account_numbers' => 'no longer supported']);
        $this->assertNotSame('Changed', Settings::get('organisation_name'));
        // A form definition of an older version: refused, the form stays as it is.
        $form = Form::query()->create(['key' => 'questions', 'kind' => 'registration', 'name' => 'Questions']);
        $form->fields()->create(['key' => 'diet', 'type' => 'text', 'label' => 'Diet']);
        $definition = (array) $this->withToken($this->token)->getJson("/api/v1/forms/{$form->id}/definition")->assertOk()->json('data');
        data_set($definition, 'fields.0.sensitivity', 'normal');
        $this->withToken($this->token)->putJson("/api/v1/forms/{$form->id}/definition", (array) $definition)->assertUnprocessable()
            ->assertJsonValidationErrors(['fields.0.sensitivity' => 'confidential']);
        $this->assertSame(1, $form->refresh()->version);
    }

    public function test_mcp_passes_the_refusal_on(): void
    {
        Settings::set('ai_processing', 'all');
        $token = ApiToken::issue($this->admin, 'assistant', ['settings:write'], true)['plain'];
        $answer = $this->withToken($token)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'update_settings', 'arguments' => ['use_account_numbers' => true]]])->assertOk();
        $this->assertTrue((bool) $answer->json('result.isError'));
        $this->assertStringContainsString('use_account_numbers is no longer supported', (string) json_encode($answer->json('result.content')));
    }

    /** Reading, changing and sending back works: no answer has a field the request would refuse. */
    public function test_no_answer_contains_a_gone_field(): void
    {
        PersonField::query()->create(['name' => 'Member number', 'type' => 'auto_number', 'number_format' => 'M-{number}', 'next_number' => 1]);
        $event = Event::query()->create(['title' => 'Summer camp', 'starts_at' => now()->addMonth(), 'ends_at' => now()->addMonth()->addWeek(), 'status' => 'open']);
        $event->roles()->create(['role_key' => 'child', 'name' => 'Child', 'capacity' => 10, 'price_cents' => 30000]);
        $event->installments()->create(['key' => 'deposit', 'label' => 'Deposit', 'kind' => 'fixed', 'amount_cents' => 10000, 'due_days' => 14]);
        $form = Form::query()->firstOrFail();
        $person = Person::factory()->create();
        $api = 'App\\Http\\Controllers\\Api\\';
        // The answer (one object, or a list of them) => the endpoint that takes it back.
        foreach ([["/api/v1/events/{$event->public_id}", 'EventsController@update', false], ['/api/v1/event-templates', 'EventsController@updateTemplate', true],
            ['/api/v1/person-fields', 'PersonFieldsController@update', true], ['/api/v1/membership-types', 'MembershipTypesController@update', true],
            ['/api/v1/settings', 'SettingsController@update', false], ["/api/v1/forms/{$form->id}/definition", 'FormsController@saveDefinition', false],
            ['/api/v1/mail-templates/invoice', 'MailController@updateTemplate', false], ["/api/v1/people/{$person->public_id}", 'PeopleController@update', false]] as [$url, $action, $list]) {
            $paths = GoneFields::of($api.$action);
            $this->assertNotSame([], $paths, $action);
            $data = (array) $this->withToken($this->token)->getJson($url)->assertOk()->json('data');
            foreach ($list ? $data : [$data] as $object) {
                $this->assertSame([], GoneFields::find((array) $object, $paths), $url);
            }
        }
        $this->assertArrayNotHasKey('unique', (array) $this->withToken($this->token)->getJson('/api/v1/person-fields')->json('data.0'), 'an automatic number shows its type');
    }
}
