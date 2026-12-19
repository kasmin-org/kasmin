<?php

namespace Tests\Feature\Api;

use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Event;
use App\Models\Form;
use App\Models\FormField;
use App\Models\OwnList;
use App\Models\Participation;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\Role;
use App\Support\Forms\Forms;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Support\AnswersChoices;
use Tests\TestCase;

/**
 * Own lists over REST and MCP (N11, S1): made up with settings:write, read per event with events:read – confidential ones only with health:read and the
 * switch of the token, for an AI assistant only while the AI processing of all data is allowed –, and every read of a confidential one is logged.
 */
class OwnListsApiTest extends TestCase
{
    use AnswersChoices;
    use RefreshDatabase;

    private Person $admin;

    private Event $event;

    private FormField $allergies;

    private FormField $licence;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-06-01 12:00'));
        app(Defaults::class)->install('en', 'club');
        app()->setLocale('en');
        Settings::set('ai_processing', 'non_confidential');
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($person->id, 'admin@example.org');
        $this->event = Event::query()->create(['title' => 'Work weekend', 'starts_at' => '2027-08-01 09:00', 'ends_at' => '2027-08-03 16:00', 'status' => 'open']);
        $this->event->roles()->create(['role_key' => 'guest', 'name' => 'Guest']);
        $form = Form::query()->create(['name' => 'Skills']);
        $this->licence = $form->fields()->create(['key' => 'licence', 'label' => 'Driving licence', 'type' => 'text', 'sort' => 1]);
        $this->allergies = $form->fields()->create(['key' => 'allergies', 'label' => 'Allergies', 'type' => 'text', 'sensitivity' => 'health', 'sort' => 2]);
        $ann = Person::factory()->create(['first_name' => 'Ann', 'last_name' => 'Ash', 'birth_date' => '1990-01-01']);
        Participation::query()->create(['event_id' => $this->event->id, 'person_id' => $ann->id, 'role_key' => 'guest', 'status' => 'registered', 'registered_at' => now()]);
        app(Forms::class)->save($form->load('fields'), $ann, ['licence' => 'C1', 'allergies' => 'Nuts'], null);
    }

    /** @param  list<string>  $scopes */
    private function token(array $scopes, bool $mcp = false): string
    {
        return ApiToken::issue($this->admin, implode(' ', $scopes).($mcp ? ' mcp' : ''), $scopes, $mcp)['plain'];
    }

    private function url(string $path = ''): string
    {
        return '/api/v1/events/'.$this->event->public_id.'/lists'.$path;
    }

    private static function key(FormField $field): string
    {
        return 'question:'.$field->form_id.':'.$field->key;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array{error: bool, text: string, data: array<array-key, mixed>}
     */
    private function tool(string $token, string $name, array $arguments = []): array
    {
        $answer = $this->withToken($token)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => (object) $arguments]]); // a tool the token is not offered: 400
        $text = $answer->json('result.content.0.text');
        $text = is_string($text) ? $text : (string) $answer->getContent();

        return ['error' => ! $answer->isOk() || $answer->json('result.isError') === true, 'text' => $text, 'data' => (array) json_decode($text, true)];
    }

    public function test_own_lists_are_created_changed_read_and_deleted(): void
    {
        $token = $this->token(['settings:write', 'events:read', 'people:read']); // people:read: for the custom field
        $number = PersonField::query()->create(['name' => 'Number', 'type' => 'number']);
        $created = $this->withToken($token)->postJson('/api/v1/own-lists', ['name' => 'Licences', 'columns' => ['first_name', 'last_name', self::key($this->licence), 'field:'.$number->id]])
            ->assertCreated()->assertJson(['data' => ['name' => 'Licences', 'kind' => 'all', 'only_filled' => false, 'confidential' => false, 'confidential_because' => []]]);
        $id = $created->json('data.id');
        $this->assertIsInt($id);
        $this->assertSame(['key' => self::key($this->licence), 'name' => 'Driving licence', 'confidential' => false], $created->json('data.columns.2'));

        // Every event has it: by its id or its exact name, with the same content, and as a file.
        $this->withToken($token)->getJson($this->url())->assertOk()->assertJsonFragment(['key' => (string) $id, 'title' => 'Licences', 'own' => true, 'confidential' => false]);
        foreach ([$id, 'licences'] as $ref) {
            $this->withToken($token)->getJson($this->url('/'.$ref))->assertOk()->assertJsonPath('data.key', (string) $id)->assertJsonPath('data.title', 'Licences')
                ->assertJsonPath('data.headers', ['First name', 'Last name', 'Driving licence', 'Number'])->assertJsonPath('data.rows', [['Ann', 'Ash', 'C1', '–']]);
        }
        $this->assertStringContainsString('Ann;Ash;C1', (string) $this->withToken($token)->get($this->url('/'.$id.'/export?format=csv'))->assertOk()->getContent());

        // Only what is given changes; the columns are the whole list.
        $this->withToken($token)->patchJson('/api/v1/own-lists/Licences', ['only_filled' => true])->assertOk()->assertJsonPath('data.only_filled', true)->assertJsonCount(4, 'data.columns');
        $this->withToken($token)->patchJson('/api/v1/own-lists/'.$id, ['columns' => [self::key($this->licence), 'last_name']])->assertOk()->assertJsonPath('data.columns.*.name', ['Driving licence', 'Last name']);
        $choices = $this->withToken($token)->getJson('/api/v1/own-lists')->assertOk()->assertJsonPath('data.0.name', 'Licences')->json('columns');
        $this->assertContains(['key' => self::key($this->allergies), 'name' => 'Allergies', 'from' => 'Form “Skills”', 'confidential' => true], (array) $choices);
        $this->assertNotContains('guardians', array_column((array) $choices, 'key'), 'without children');

        // What is wrong is named at its place.
        $this->withToken($token)->postJson('/api/v1/own-lists', ['name' => 'LICENCES', 'columns' => ['first_name']])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->withToken($token)->postJson('/api/v1/own-lists', ['name' => 'New', 'columns' => ['first_name', 'question:1:nothing']])->assertUnprocessable()->assertJsonValidationErrors('columns.1');
        $this->withToken($token)->patchJson('/api/v1/own-lists/'.$id, ['columns' => []])->assertUnprocessable()->assertJsonValidationErrors('columns');

        $this->withToken($token)->deleteJson('/api/v1/own-lists/'.$id)->assertOk()->assertJsonPath('data.deleted', true);
        $this->withToken($token)->getJson($this->url('/'.$id))->assertNotFound();
        $this->withToken($token)->patchJson('/api/v1/own-lists/'.$id, ['name' => 'x'])->assertNotFound();
        $this->assertSame(['OwnList.created', 'OwnList.deleted'], AuditEvent::query()->whereIn('action', ['OwnList.created', 'OwnList.deleted'])->orderBy('id')->pluck('action')->all());
    }

    public function test_confidential_lists_need_the_right_to_health_data(): void
    {
        $write = $this->token(['settings:write']);
        $id = $this->withToken($write)->postJson('/api/v1/own-lists', ['name' => 'Kitchen', 'columns' => ['first_name', self::key($this->allergies)]])
            ->assertCreated()->assertJsonPath('data.confidential', true)->assertJsonPath('data.confidential_because', ['Allergies'])->json('data.id');
        $this->assertIsInt($id);
        // The tick cannot take it back.
        $this->withToken($write)->patchJson('/api/v1/own-lists/'.$id, ['confidential' => false])->assertOk()->assertJsonPath('data.confidential', true);

        $events = $this->token(['events:read', 'people:read']);
        $this->assertNotContains('Kitchen', (array) $this->withToken($events)->getJson($this->url())->assertOk()->json('data.*.title'));
        $this->withToken($events)->getJson('/api/v1/own-lists')->assertOk()->assertJsonCount(0, 'data');
        foreach (['/'.$id, '/Kitchen', '/'.$id.'/export?format=csv'] as $path) {
            $this->assertStringNotContainsString('Nuts', (string) $this->withToken($events)->getJson($this->url($path))->assertForbidden()->getContent());
        }
        $this->withToken($events)->postJson('/api/v1/own-lists', ['name' => 'Other', 'columns' => ['first_name']])->assertForbidden();
        $this->withToken($events)->patchJson('/api/v1/own-lists/'.$id, ['name' => 'Other'])->assertForbidden();
        $this->withToken($events)->deleteJson('/api/v1/own-lists/'.$id)->assertForbidden();
        $this->withToken($write)->getJson($this->url('/'.$id))->assertForbidden(); // who makes it up does not read it
        $this->assertSame(0, AuditEvent::query()->whereIn('action', ['list.viewed', 'list.exported'])->count());

        $health = $this->token(['events:read', 'health:read']);
        $this->withToken($health)->getJson($this->url())->assertOk()->assertJsonFragment(['key' => (string) $id, 'title' => 'Kitchen', 'own' => true, 'confidential' => true]);
        $this->withToken($health)->getJson($this->url('/'.$id))->assertOk()->assertJsonPath('data.rows', [['Ann', 'Nuts']])->assertJsonPath('data.confidential', true);
        $this->withToken($health)->get($this->url('/'.$id.'/export?format=pdf'))->assertOk();
        $logged = AuditEvent::query()->whereIn('action', ['list.viewed', 'list.exported'])->orderBy('id')->get();
        $this->assertSame([['list.viewed', 'health', 'Kitchen'], ['list.exported', 'health', 'Kitchen']], $logged->map(fn (AuditEvent $e): array => [$e->action, $e->category, $e->meta['name'] ?? null])->all());

        // The switch of the token.
        ApiToken::query()->update(['health_data' => false]);
        $this->withToken($health)->getJson($this->url('/'.$id))->assertForbidden();
        $this->assertNotContains('Kitchen', (array) $this->withToken($health)->getJson($this->url())->assertOk()->json('data.*.title'));
    }

    public function test_a_field_that_becomes_confidential_closes_the_list_at_once(): void
    {
        $this->withToken($this->token(['settings:write']))->postJson('/api/v1/own-lists', ['name' => 'Licences', 'columns' => ['first_name', self::key($this->licence)]])->assertCreated();
        $id = OwnList::query()->where('name', 'Licences')->sole()->id;
        $events = $this->token(['events:read']);
        $this->withToken($events)->getJson($this->url('/'.$id))->assertOk();
        $this->licence->update(['sensitivity' => 'identity']);
        $this->withToken($events)->getJson($this->url('/'.$id))->assertForbidden();
        $this->withToken($events)->getJson($this->url('/'.$id.'/export?format=xlsx'))->assertForbidden();
        $this->assertNotContains('Licences', (array) $this->withToken($events)->getJson($this->url())->json('data.*.title'));
    }

    /** The answers of a form with health data, also the ordinary ones: a token without health data puts them on a confidential list only. */
    public function test_a_token_without_health_data_opens_no_answers_of_such_a_form(): void
    {
        Form::query()->whereKey($this->licence->form_id)->update(['health_data' => true]);
        $data = ['name' => 'Licences', 'columns' => ['first_name', self::key($this->licence)]];
        $write = $this->token(['settings:write']);
        $this->withToken($write)->postJson('/api/v1/own-lists', $data)->assertUnprocessable()->assertJsonValidationErrors('confidential');
        $this->withToken($write)->postJson('/api/v1/own-lists', $data + ['confidential' => true])->assertCreated();
        $this->withToken($write)->patchJson('/api/v1/own-lists/Licences', ['confidential' => false])->assertUnprocessable()->assertJsonValidationErrors('confidential');
        $this->withToken($this->token(['settings:write', 'health:read']))->patchJson('/api/v1/own-lists/Licences', ['confidential' => false])->assertOk()->assertJsonPath('data.confidential', false);
    }

    /** The names of all questions and custom fields are only for who may read forms and fields; two questions with one name are told apart. */
    public function test_what_can_be_chosen_is_named_only_with_the_right_to_it(): void
    {
        $same = Form::query()->findOrFail($this->licence->form_id)->fields()->create(['key' => 'other', 'label' => 'Allergies', 'type' => 'text', 'sort' => 3]);
        $this->withToken($this->token(['events:read']))->getJson('/api/v1/own-lists')->assertOk()->assertJsonMissingPath('columns');
        foreach (['settings:write', 'people:read'] as $scope) {
            $columns = collect((array) $this->withToken($this->token(['events:read', $scope]))->getJson('/api/v1/own-lists')->assertOk()->json('columns'))->pluck('confidential', 'key');
            $this->assertSame([true, false], [$columns[self::key($this->allergies)], $columns[self::key($same)]], $scope);
        }
    }

    public function test_the_tools_for_ai_assistants_do_the_same(): void
    {
        $token = $this->token(['settings:write', 'events:read', 'health:read'], mcp: true);
        $this->assertContains('first_name', array_column((array) ($this->tool($token, 'list_own_lists')['data']['columns'] ?? []), 'key'));
        $created = $this->tool($token, 'create_own_list', ['name' => 'Licences', 'columns' => ['first_name', self::key($this->licence)], 'only_filled' => true]);
        $this->assertFalse($created['error'], $created['text']);
        $id = (string) OwnList::query()->where('name', 'Licences')->sole()->id;
        $this->assertStringContainsString('"rows":[["Ann","C1"]]', $this->tool($token, 'get_event_list', ['id' => $this->event->public_id, 'key' => $id])['text']);
        $this->tool($token, 'update_own_list', ['list' => 'Licences', 'columns' => ['first_name', self::key($this->allergies)]]);

        // Confidential now: while the organisation allows only the AI processing of other data, the assistant reads it on no way.
        $this->assertStringNotContainsString('Licences', $this->tool($token, 'list_event_lists', ['id' => $this->event->public_id])['text']);
        foreach (['get_event_list' => [], 'export_event_list' => ['format' => 'csv']] as $name => $more) {
            $refused = $this->tool($token, $name, ['id' => $this->event->public_id, 'key' => $id] + $more);
            $this->assertTrue($refused['error'], $name);
            $this->assertStringNotContainsString('Nuts', $refused['text']);
        }
        Settings::set('ai_processing', 'all');
        $this->assertStringContainsString('Nuts', $this->tool($token, 'get_event_list', ['id' => $this->event->public_id, 'key' => 'Licences'])['text']);
        $this->assertSame('mcp', AuditEvent::query()->where('action', 'list.viewed')->sole()->actor_type);
        $this->assertFalse($this->tool($token, 'delete_own_list', ['list' => $id])['error']);
        $this->assertSame(0, OwnList::query()->count());
        $this->assertStringContainsString('not found', $this->tool($this->token(['events:read'], mcp: true), 'create_own_list', ['name' => 'x', 'columns' => ['first_name']])['text'], 'not offered without settings:write');
        $this->assertSame(0, OwnList::query()->count());
    }
}
