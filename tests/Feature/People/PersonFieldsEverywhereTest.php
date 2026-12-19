<?php

namespace Tests\Feature\People;

use App\Filament\Pages\EventListsPage;
use App\Filament\Pages\ImportPeoplePage;
use App\Filament\Resources\Groups\Pages\CreateGroup;
use App\Filament\Resources\PersonFields\Pages\ManagePersonFields;
use App\Mail\ConfirmSubmissionMail;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Event;
use App\Models\Form;
use App\Models\Group;
use App\Models\Participation;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\PersonFieldValue;
use App\Models\PublicForm;
use App\Models\RegistrationAnswer;
use App\Models\Role;
use App\Support\Forms\FormDefinitions;
use App\Support\Import\PeopleImporter;
use App\Support\Install\Defaults;
use App\Support\Lists\EventLists;
use App\Support\People\GroupMembers;
use App\Support\People\Guardianships;
use App\Support\People\PersonFields;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\Support\AnswersChoices;
use Tests\TestCase;

/**
 * V8, second part: custom fields wherever people appear – in the portal, as columns of the list of participants, in the
 * rules of groups, in the import and as questions of forms; the area of a field limits who sees it everywhere.
 */
class PersonFieldsEverywhereTest extends TestCase
{
    use AnswersChoices;
    use RefreshDatabase;

    private int $tokens = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 10:00'));
        app(Defaults::class)->install('en');
        PersonField::query()->delete(); // N10: the fields of the standard content (member number …); these tests make their own
        app()->setLocale('en');
        $this->withoutMiddleware(AuthenticateSession::class);
    }

    /** @param  array<string, mixed>  $attributes */
    private function field(string $name, string $type, array $attributes = []): PersonField
    {
        $field = new PersonField;
        $field->fill(['name' => $name, 'type' => $type] + $attributes)->save();

        return $field->refresh();
    }

    private function user(string $role, string $mail): Person
    {
        $person = Person::factory()->create(['first_name' => ucfirst($role), 'last_name' => 'Holder']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);

        return self::loginAddress($person->id, $mail);
    }

    /** @return array{0: Person, 1: Person} */
    private function member(string $first = 'Sam'): array
    {
        $person = Person::factory()->create(['first_name' => $first, 'last_name' => 'Doe', 'birth_date' => '1990-05-01']);
        $user = self::loginAddress($person->id, strtolower($first).'@example.org');

        return [$user, $person];
    }

    /** @param  list<string>  $scopes */
    private function token(array $scopes, bool $mcp = false): string
    {
        return ApiToken::issue($this->user('administrator', 'api'.(++$this->tokens).'@example.org'), 'test', $scopes, $mcp)['plain'];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return TestResponse<JsonResponse>
     */
    private function mcp(string $token, string $name, array $arguments = []): TestResponse
    {
        return $this->withToken($token)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $arguments]]);
    }

    // --- Portal ------------------------------------------------------------------------------------------------------

    public function test_the_portal_shows_and_changes_only_what_each_field_allows(): void
    {
        $spirit = $this->field('Spirit name', 'text', ['portal' => 'editable']);
        $size = $this->field('Size', 'choice', ['choices' => ['S', 'M', 'L'], 'portal' => 'editable', 'required' => true]);
        $number = $this->field('Member number', 'auto_number', ['auto_assign' => 'manual', 'portal' => 'visible']);
        $rank = $this->field('Rank', 'text', ['portal' => 'visible']);
        $secret = $this->field('Board note', 'text');
        [$user, $person] = $this->member();
        app(PersonFields::class)->setMany($person, [$rank->id => 'Corporal', $secret->id => 'internal', $size->id => 'M']);
        app(PersonFields::class)->assignNumber($person, $number);

        $this->actingAs($user)->get('/portal/profile')->assertOk()->assertSeeHtml('data-portal-fields')->assertSee('Spirit name')->assertSee('Corporal')->assertSeeHtml('data-field-value="'.$number->id.'">1<')->assertDontSee('Board note')->assertDontSee('internal');

        $this->post('/portal/people/'.$person->public_id.'/fields', ['fields' => [
            $spirit->id => 'Swift Otter', $size->id => (string) self::chosen($size, 'L')['option'], $rank->id => 'General', $secret->id => 'hacked', $number->id => '999',
        ]])->assertRedirect()->assertSessionHasNoErrors();
        $values = app(PersonFields::class)->values($person);
        $this->assertSame('Swift Otter', $values[$spirit->id]);
        $this->assertSame(self::chosen($size, 'L'), $values[$size->id]);
        $this->assertSame('Corporal', $values[$rank->id], 'only visible: not changed');
        $this->assertSame('internal', $values[$secret->id], 'hidden: not changed');
        $this->assertEquals('1', $values[$number->id], 'automatic numbers are never changed in the portal');
        $this->assertEquals(['fields' => ['spirit_name', 'size']], AuditEvent::query()->where('action', 'person.fields_changed')->latest('id')->value('meta'));

        // Checked like on the person page: a required field stays filled, a choice must be one of the choices.
        $this->post('/portal/people/'.$person->public_id.'/fields', ['fields' => [$size->id => '']])->assertSessionHasErrors('fields.'.$size->id);
        $this->post('/portal/people/'.$person->public_id.'/fields', ['fields' => [$size->id => 'XXL']])->assertSessionHasErrors('fields.'.$size->id);
        $this->assertSame(self::chosen($size, 'L'), app(PersonFields::class)->values($person)[$size->id]);
    }

    public function test_legal_guardians_change_the_fields_of_their_children_only(): void
    {
        $spirit = $this->field('Spirit name', 'text', ['portal' => 'editable']);
        [$user, $guardian] = $this->member('Robin');
        $child = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Doe', 'birth_date' => '2016-01-01']);
        app(Guardianships::class)->add($child, $guardian, 'test');
        $stranger = Person::factory()->create();

        $this->actingAs($user)->get('/portal/children/'.$child->public_id)->assertOk()->assertSee('Spirit name');
        $this->post('/portal/people/'.$child->public_id.'/fields', ['fields' => [$spirit->id => 'Little Bear']])->assertRedirect();
        $this->assertSame('Little Bear', app(PersonFields::class)->values($child)[$spirit->id]);
        $this->post('/portal/people/'.$stranger->public_id.'/fields', ['fields' => [$spirit->id => 'Nope']])->assertNotFound();
        $this->assertSame([], app(PersonFields::class)->values($stranger));
    }

    public function test_hidden_is_the_default_and_automatic_numbers_are_never_editable_in_the_portal(): void
    {
        $this->assertSame('hidden', $this->field('Plot', 'number')->portal);
        $this->assertSame('hidden', (new PersonField)->portal);
        $admin = $this->token(['people:read', 'settings:write']);
        $id = $this->withToken($admin)->postJson('/api/v1/person-fields', ['name' => 'Number', 'type' => 'auto_number', 'portal' => 'editable'])->assertCreated()
            ->assertJsonPath('data.portal', 'visible')->json('data.id');
        $this->withToken($admin)->patchJson('/api/v1/person-fields/'.$id, ['portal' => 'hidden'])->assertOk()->assertJsonPath('data.portal', 'hidden');
        $this->withToken($admin)->postJson('/api/v1/person-fields', ['name' => 'Kraft', 'type' => 'text', 'portal' => 'everywhere'])->assertUnprocessable()->assertJsonValidationErrors('portal');
        $this->withToken($admin)->postJson('/api/v1/person-fields', ['name' => 'Kraft', 'type' => 'text', 'portal' => 'editable'])->assertCreated()->assertJsonPath('data.portal', 'editable');

        Settings::set('ai_processing', 'non_confidential');
        $mcp = $this->token(['people:read', 'settings:write'], true);
        $this->mcp($mcp, 'update_person_field', ['field' => 'Kraft', 'portal' => 'visible'])->assertOk();
        $this->assertSame('visible', PersonField::query()->where('name', 'Kraft')->value('portal'));

        $this->actingAs($this->user('administrator', 'boss@example.org'));
        Livewire::test(ManagePersonFields::class)->callAction('create', data: ['name' => 'Rank', 'type' => 'text', 'view_area' => 'people', 'edit_area' => 'people', 'portal' => 'editable', 'active' => true])->assertHasNoActionErrors();
        $this->assertSame('editable', PersonField::query()->where('name', 'Rank')->value('portal'));
    }

    // --- Lists of an event -------------------------------------------------------------------------------------------

    private function event(): Event
    {
        $event = Event::query()->create(['title' => 'Summer 2027', 'starts_at' => '2027-07-01 09:00', 'ends_at' => '2027-07-08 16:00', 'status' => 'open']);
        $event->roles()->create(['role_key' => 'guest', 'name' => 'Guest', 'registered_by' => 'self']);

        return $event;
    }

    public function test_the_list_of_participants_takes_the_chosen_fields_the_user_may_see(): void
    {
        $event = $this->event();
        $size = $this->field('Size', 'choice', ['choices' => ['S', 'M', 'L']]);
        $badge = $this->field('Lifeguard badge until', 'date', ['view_area' => 'safety', 'edit_area' => 'safety']);
        [, $sam] = $this->member();
        [, $pat] = $this->member('Pat');
        foreach ([$sam, $pat] as $person) {
            Participation::query()->create(['event_id' => $event->id, 'person_id' => $person->id, 'role_key' => 'guest', 'status' => 'registered', 'registered_at' => now()]);
        }
        app(PersonFields::class)->setMany($sam, [$size->id => 'M', $badge->id => '2028-05-31']);
        $board = $this->user('board', 'board@example.org');

        $this->actingAs($this->user('safety_officer', 'safety@example.org'));
        $list = app(EventLists::class)->build($event, 'participants', null, [$size->id, $badge->key]);
        $this->assertSame(['Size', 'Lifeguard badge until'], array_slice($list->headers, -2));
        $rows = array_column($list->rows, null, 2);
        $this->assertSame(['M', '31 May 2028'], array_slice($rows['Sam'], -2));
        $this->assertSame(['–', '–'], array_slice($rows['Pat'], -2));

        // The board does not see a field of the area "safety": the column is left out, also in the export.
        $this->actingAs($board);
        $this->assertSame('Size', app(EventLists::class)->build($event, 'participants', null, [$size->id, $badge->id])->headers[9]);
        $this->assertCount(10, app(EventLists::class)->build($event, 'participants', null, [$size->id, $badge->id])->headers);
        $csv = (string) $this->get(route('admin.lists.export', ['event' => $event->id, 'key' => 'participants', 'format' => 'csv', 'fields' => [$size->id, $badge->id]]))->assertOk()->getContent();
        $this->assertStringContainsString('Size', $csv);
        $this->assertStringNotContainsString('Lifeguard', $csv);
        Livewire::test(EventListsPage::class, ['event' => $event->id, 'list' => 'participants'])
            ->assertSee('Size')->assertDontSee('Lifeguard badge until')->set('fields', [(string) $size->id])->assertSee('M');
    }

    public function test_a_role_for_the_own_events_shows_a_field_only_in_the_lists_of_those_events(): void
    {
        $mine = $this->event();
        $other = $this->event();
        $badge = $this->field('Lifeguard badge until', 'date', ['view_area' => 'safety', 'edit_area' => 'safety']);
        [, $sam] = $this->member();
        foreach ([$mine, $other] as $event) {
            Participation::query()->create(['event_id' => $event->id, 'person_id' => $sam->id, 'role_key' => 'guest', 'status' => 'registered', 'registered_at' => now()]);
        }
        app(PersonFields::class)->setMany($sam, [$badge->id => '2028-05-31']);
        // The board (all people and events, no safety) leads one camp with a role for the own events that has safety.
        $board = $this->user('board', 'board@example.org');
        $leader = Role::query()->create(['key' => 'camp_safety', 'name' => 'Camp safety', 'is_admin' => true, 'scope' => 'own', 'permissions' => ['events' => 'view', 'safety' => 'view']]);
        $board->roleAssignments()->create(['role_id' => $leader->id, 'event_id' => $mine->id]);
        $this->actingAs($board);

        $this->assertFalse(PersonFields::mayView($board, $badge), 'not for everybody (person page, list of people)');
        $this->assertTrue(PersonFields::mayView($board, $badge, $mine->id));
        $this->assertContains('Lifeguard badge until', app(EventLists::class)->build($mine, 'participants', null, [$badge->id])->headers);
        $this->assertNotContains('Lifeguard badge until', app(EventLists::class)->build($other, 'participants', null, [$badge->id])->headers, 'not in the list of another event');
        $csv = (string) $this->get(route('admin.lists.export', ['event' => $other->id, 'key' => 'participants', 'format' => 'csv', 'fields' => [$badge->id]]))->assertOk()->getContent();
        $this->assertStringNotContainsString('2028', $csv);
    }

    public function test_the_list_of_participants_with_fields_via_rest_and_mcp(): void
    {
        $event = $this->event();
        $size = $this->field('Size', 'choice', ['choices' => ['S', 'M', 'L']]);
        $badge = $this->field('Lifeguard badge until', 'date', ['view_area' => 'safety', 'edit_area' => 'safety']);
        [, $sam] = $this->member();
        Participation::query()->create(['event_id' => $event->id, 'person_id' => $sam->id, 'role_key' => 'guest', 'status' => 'registered', 'registered_at' => now()]);
        app(PersonFields::class)->setMany($sam, [$size->id => 'S']);

        // A custom field needs the scope of its area besides events:read: people:read, health:read for "safety".
        $this->withToken($this->token(['events:read']))->getJson('/api/v1/events/'.$event->public_id.'/lists/participants?fields=Size')->assertForbidden();
        $token = $this->token(['events:read', 'people:read']);
        $data = $this->withToken($token)->getJson('/api/v1/events/'.$event->public_id.'/lists/participants?fields=Size')->assertOk()->json('data');
        $this->assertSame('Size', $data['headers'][9]);
        $this->assertSame('S', $data['rows'][0][9]);
        $this->withToken($token)->getJson('/api/v1/events/'.$event->public_id.'/lists/participants?fields='.$badge->id)->assertForbidden();
        $this->withToken($token)->getJson('/api/v1/events/'.$event->public_id.'/lists/participants?fields=Shoe size')->assertUnprocessable();
        $this->withToken($token)->getJson('/api/v1/events/'.$event->public_id.'/lists/contacts?fields=Size')->assertUnprocessable();
        $health = $this->token(['events:read', 'people:read', 'health:read']);
        $this->withToken($health)->getJson('/api/v1/events/'.$event->public_id.'/lists/participants?fields[]=Size&fields[]='.$badge->id)->assertOk()->assertJsonPath('data.headers.10', 'Lifeguard badge until');

        Settings::set('ai_processing', 'non_confidential');
        $mcp = $this->token(['events:read', 'people:read'], true);
        $text = (string) $this->mcp($mcp, 'get_event_list', ['id' => $event->public_id, 'key' => 'participants', 'fields' => ['Size']])->assertOk()->json('result.content.0.text');
        $this->assertSame('S', json_decode($text, true)['data']['rows'][0][9]);
    }

    // --- Rules of groups ---------------------------------------------------------------------------------------------

    /**
     * @param  list<array<string, mixed>>  $rules
     * @return list<string> first names of the members
     */
    private function members(array $rules, string $match = 'all'): array
    {
        $group = Group::query()->create(['name' => 'By rules '.uniqid(), 'kind' => 'dynamic', 'filter' => ['match' => $match, 'rules' => $rules]]);

        return array_values(array_map(strval(...), Person::query()->whereIn('id', app(GroupMembers::class)->matching($group))->orderBy('first_name')->pluck('first_name')->all()));
    }

    public function test_rules_of_groups_on_custom_fields(): void
    {
        $rank = $this->field('Rank', 'choice', ['choices' => ['Private', 'Corporal', 'Sergeant']]);
        $plot = $this->field('Plot', 'number');
        $course = $this->field('First aid course until', 'date');
        $spirit = $this->field('Spirit name', 'text');
        $duties = $this->field('Duties', 'choice', ['multiple' => true, 'choices' => ['Kitchen', 'Tents']]);
        $fields = app(PersonFields::class);
        foreach ([
            'Ann' => [$rank->id => 'Corporal', $plot->id => 17, $course->id => '2027-03-20', $spirit->id => 'Swift Otter', $duties->id => ['Kitchen', 'Tents']],
            'Ben' => [$rank->id => 'Private', $plot->id => 4.5, $course->id => '2029-01-01', $duties->id => ['Tents']],
            'Cid' => [],
        ] as $first => $values) {
            $fields->setMany(Person::factory()->create(['first_name' => $first, 'last_name' => 'Doe']), $values);
        }

        $this->assertSame(['Ann', 'Ben'], $this->members([['field' => 'person_field', 'person_field' => $rank->id, 'op' => 'filled']]));
        $this->assertSame(['Cid'], $this->members([['field' => 'person_field', 'person_field' => $rank->id, 'op' => 'filled', 'not' => true]]));
        $this->assertSame(['Ann'], $this->members([['field' => 'person_field', 'person_field' => 'Rank', 'op' => 'equals', 'field_value' => 'corporal']]));
        $this->assertSame(['Ann', 'Ben'], $this->members([['field' => 'person_field', 'person_field' => $duties->key, 'op' => 'equals', 'field_value' => 'Tents']]));
        $this->assertSame(['Ann'], $this->members([['field' => 'person_field', 'person_field' => $spirit->id, 'op' => 'contains', 'field_value' => 'otter']]));
        $this->assertSame(['Ben'], $this->members([['field' => 'person_field', 'person_field' => $plot->id, 'op' => 'range', 'to' => '10']]));
        $this->assertSame(['Ben'], $this->members([['field' => 'person_field', 'person_field' => $plot->id, 'op' => 'equals', 'field_value' => '4,5']]));
        // Relative dates: whose first aid course runs out within the next 30 days.
        $this->assertSame(['Ann'], $this->members([['field' => 'person_field', 'person_field' => $course->id, 'op' => 'range', 'from' => 'today', 'to' => 'today+30']]));
        $this->assertSame(['Ann', 'Ben'], $this->members([['field' => 'person_field', 'person_field' => $course->id, 'op' => 'range', 'from' => '2027-01-01']]));
        // Combined with other rules; a field that is switched off fits nobody.
        $this->assertSame(['Ann', 'Ben', 'Cid'], $this->members([['field' => 'person_field', 'person_field' => $rank->id, 'op' => 'filled'], ['field' => 'person_field', 'person_field' => $spirit->id, 'op' => 'filled', 'not' => true]], 'any'));
        $rank->update(['active' => false]);
        $this->assertSame([], $this->members([['field' => 'person_field', 'person_field' => $rank->id, 'op' => 'filled']]));
        $this->assertSame([], $this->members([['field' => 'person_field', 'person_field' => $rank->id, 'op' => 'filled', 'not' => true]]), 'also as "not": never everybody');
    }

    public function test_rules_on_custom_fields_via_rest_mcp_and_the_page(): void
    {
        $rank = $this->field('Rank', 'text');
        $badge = $this->field('Lifeguard badge until', 'date', ['view_area' => 'safety', 'edit_area' => 'safety']);
        $fields = app(PersonFields::class);
        $fields->setMany(Person::factory()->create(['first_name' => 'Ann']), [$rank->id => 'Corporal']);

        $token = $this->token(['people:read', 'people:write']);
        $id = $this->withToken($token)->postJson('/api/v1/groups', ['name' => 'Corporals', 'kind' => 'dynamic', 'filter' => ['match' => 'all', 'rules' => [['field' => 'person_field', 'person_field' => 'Rank', 'op' => 'equals', 'field_value' => 'Corporal']]]])
            ->assertCreated()->json('data.id');
        $this->assertSame(1, Group::query()->findOrFail((int) $id)->people()->count());
        $this->withToken($token)->postJson('/api/v1/groups', ['name' => 'X', 'kind' => 'dynamic', 'filter' => ['rules' => [['field' => 'person_field', 'person_field' => 'Shoe size']]]])->assertUnprocessable();
        $this->withToken($token)->postJson('/api/v1/groups', ['name' => 'Y', 'kind' => 'dynamic', 'filter' => ['rules' => [['field' => 'person_field', 'person_field' => $rank->id, 'op' => 'bigger']]]])->assertUnprocessable();
        $this->withToken($token)->postJson('/api/v1/groups', ['name' => 'Z', 'kind' => 'dynamic', 'filter' => ['rules' => [['field' => 'person_field', 'person_field' => $badge->id, 'op' => 'filled']]]])->assertForbidden();
        $this->withToken($this->token(['people:read', 'people:write', 'health:read']))->postJson('/api/v1/groups', ['name' => 'Z', 'kind' => 'dynamic', 'filter' => ['rules' => [['field' => 'person_field', 'person_field' => $badge->id, 'op' => 'filled']]]])->assertCreated();

        // Conditions of own automations are the same rules.
        $automations = $this->token(['automations:read', 'automations:write', 'people:read']);
        $own = ['name' => 'Corporal reminder', 'trigger' => 'daily', 'trigger_config' => ['time' => '07:00'], 'config' => ['target' => ['source' => 'people'], 'conditions' => ['match' => 'all', 'rules' => [['field' => 'person_field', 'person_field' => 'Rank', 'op' => 'filled']]], 'steps' => [['type' => 'notify_team', 'text' => 'Check']]]];
        $this->withToken($automations)->postJson('/api/v1/automations', $own)->assertCreated();
        $own['name'] = 'Badges';
        $own['config']['conditions']['rules'][0]['person_field'] = $badge->id;
        $this->withToken($automations)->postJson('/api/v1/automations', $own)->assertForbidden();

        Settings::set('ai_processing', 'non_confidential');
        $mcp = $this->token(['people:read', 'people:write'], true);
        $this->mcp($mcp, 'create_group', ['name' => 'Corporals by MCP', 'kind' => 'dynamic', 'filter' => ['match' => 'all', 'rules' => [['field' => 'person_field', 'person_field' => 'Rank', 'op' => 'filled']]]])->assertOk()->assertJsonPath('result.isError', false);
        $this->assertTrue(Group::query()->where('name', 'Corporals by MCP')->exists());

        $this->actingAs($this->user('administrator', 'boss@example.org'));
        Livewire::test(CreateGroup::class)->fillForm(['name' => 'By page', 'kind' => 'dynamic', 'filter' => ['match' => 'all', 'rules' => [['field' => 'person_field', 'person_field' => $rank->id, 'op' => 'equals', 'field_value' => 'Corporal']]]])
            ->call('create')->assertHasNoFormErrors();
        $group = Group::query()->where('name', 'By page')->firstOrFail();
        $this->assertEquals(['field' => 'person_field', 'person_field' => $rank->id, 'op' => 'equals', 'field_value' => 'Corporal'], array_intersect_key($group->filter['rules'][0] ?? [], array_flip(['field', 'person_field', 'op', 'field_value'])));
        app(GroupMembers::class)->update($group);
        $this->assertSame(1, $group->people()->count());
    }

    // --- Import ------------------------------------------------------------------------------------------------------

    public function test_the_import_fills_custom_fields_and_the_rollback_restores_them(): void
    {
        $number = $this->field('Member number', 'auto_number', ['number_format' => 'M-{number:3}', 'auto_assign' => 'new']);
        $rank = $this->field('Rank', 'choice', ['choices' => ['Private', 'Corporal']]);
        $since = $this->field('Member since', 'date');
        $importer = app(PeopleImporter::class);
        $rows = [
            ['source_id' => '1', 'first_name' => 'Ann', 'last_name' => 'Doe', 'field:member_number' => 'M-500', 'field:Rank' => 'corporal', 'field:'.$since->id => '01.03.2001'],
            ['source_id' => '2', 'first_name' => 'Ben', 'last_name' => 'Doe', 'field:rank' => ''],
            ['source_id' => '3', 'first_name' => 'Cid', 'last_name' => 'Doe', 'field:Rank' => 'General'],
            ['source_id' => '4', 'first_name' => 'Dan', 'last_name' => 'Doe', 'field:Shoe size' => '42'],
        ];
        $plan = $importer->plan($rows, 'old');
        $this->assertSame(['create', 'create', 'error', 'error'], array_column($plan['rows'], 'action'));
        $this->assertStringContainsString('Rank', implode(' ', $plan['rows'][2]['messages']));
        $this->assertSame(['unknown custom field Shoe size'], $plan['rows'][3]['messages']);

        $batch = $importer->import($rows, 'old');
        $ann = Person::query()->where('first_name', 'Ann')->firstOrFail();
        $ben = Person::query()->where('first_name', 'Ben')->firstOrFail();
        $values = app(PersonFields::class);
        $this->assertSame([$number->id => 'M-500', $rank->id => self::chosen($rank, 'Corporal'), $since->id => '2001-03-01'], $values->values($ann));
        $this->assertSame([$number->id => 'M-001'], $values->values($ben), 'the number from the file is taken; others get the next one');
        $this->assertSame(2, $number->refresh()->next_number);

        // A number taken by Ben is refused; the custom fields of the row stay all as they were (all or none).
        $this->travel(1)->minutes();
        $refused = $importer->import([['source_id' => '1', 'first_name' => 'Ann', 'last_name' => 'Doe', 'field:Rank' => 'Private', 'field:member_number' => 'M-001']], 'old');
        $this->assertSame([self::chosen($rank, 'Corporal'), 'M-500'], [$values->values($ann)[$rank->id], $values->values($ann)[$number->id]]);
        $this->assertStringContainsString('Member number', implode(' ', Arr::flatten($refused->refresh()->stats['errors'] ?? [])));
        // A second import changes a value; its rollback restores the value before.
        $second = $importer->import([['source_id' => '1', 'first_name' => 'Ann', 'last_name' => 'Doe', 'field:Rank' => 'Private']], 'old');
        $this->assertSame(self::chosen($rank, 'Private'), $values->values($ann)[$rank->id]);
        $this->travel(1)->minutes();
        $importer->rollback($second);
        $this->assertSame(self::chosen($rank, 'Corporal'), $values->values($ann)[$rank->id]);
        $importer->rollback($refused->refresh());
        $importer->rollback($batch->refresh());
        $this->assertSame(0, PersonFieldValue::query()->count());
        $this->assertSame(0, Person::query()->where('last_name', 'Doe')->count());
    }

    public function test_the_import_takes_only_fields_the_user_or_token_may_change(): void
    {
        $badge = $this->field('Lifeguard badge until', 'date', ['view_area' => 'safety', 'edit_area' => 'safety']);
        $rank = $this->field('Rank', 'text', ['edit_area' => 'settings']);
        $rows = [['first_name' => 'Ann', 'last_name' => 'Doe', 'field:'.$badge->name => '2028-01-01', 'field:Rank' => 'Corporal']];

        $import = $this->token(['import:write', 'people:read', 'people:write']);
        $plan = $this->withToken($import)->postJson('/api/v1/imports/people/preview', ['source' => 'api', 'rows' => $rows])->assertOk()->json('data.rows.0');
        $this->assertSame('error', $plan['action']);
        $this->assertContains('custom field Lifeguard badge until: no right to change it', $plan['messages']);
        $this->assertContains('custom field Rank: no right to change it', $plan['messages']);
        $all = $this->token(['import:write', 'people:read', 'people:write', 'health:read', 'health:write', 'settings:write']);
        $this->withToken($all)->postJson('/api/v1/imports/people', ['source' => 'api', 'rows' => $rows])->assertCreated()->assertJsonPath('data.stats.created', 1);
        $this->assertSame('Corporal', app(PersonFields::class)->values(Person::query()->where('first_name', 'Ann')->firstOrFail())[$rank->id]);

        // The wizard offers the fields the user may change, guessed by their name.
        $this->travelBack(); // uploads in tests get no file type in a travelled time
        $admin = $this->user('administrator', 'boss@example.org');
        $this->actingAs($this->user('board', 'board@example.org'));
        Storage::fake('local');
        $list = UploadedFile::fake()->createWithContent('list.csv', "first_name;last_name;source_id;Rank;Lifeguard badge until\nUla;Vogt;7;Private;2029-01-01\n"); // an upload: a stored path in the state is refused
        $page = Livewire::test(ImportPeoplePage::class)->fillForm(['type' => 'file', 'source' => 'old-list', 'file' => $list])->call('read');
        $this->assertSame(['rank' => 'rank'], array_filter((array) $page->get('data.mapping.fields')), 'the board may change the rank (settings), not the badge (safety)');
        $this->actingAs($admin);
        $list = UploadedFile::fake()->createWithContent('list.csv', "first_name;last_name;source_id;Rank;Lifeguard badge until\nUla;Vogt;7;Private;2029-01-01\n"); // an upload: a stored path in the state is refused
        Livewire::test(ImportPeoplePage::class)->fillForm(['type' => 'file', 'source' => 'old-list', 'file' => $list])->call('read')
            ->assertSet('data.mapping.fields.rank', 'rank')->assertSet('data.mapping.fields.lifeguard_badge_until', 'lifeguard badge until')
            ->call('preview')->assertSet('plan.summary.create', 1)->call('import');
        $this->assertSame([$badge->id => '2029-01-01', $rank->id => 'Private'], app(PersonFields::class)->values(Person::query()->where('first_name', 'Ula')->firstOrFail()));
    }

    // --- Questions that write into custom fields ---------------------------------------------------------------------

    private function questions(): Form
    {
        $form = Form::query()->create(['kind' => 'registration', 'name' => 'Application questions']);
        foreach (['Spirit name' => 'spirit', 'Member since' => 'since', 'Rank' => 'rank'] as $name => $key) {
            $field = PersonField::query()->where('name', $name)->firstOrFail();
            $form->fields()->create(['key' => $key, 'type' => 'person_field', 'label' => $name, 'options' => ['person_field' => $field->key], 'required' => $key === 'rank', 'sort' => 10]);
        }

        return $form->load('fields');
    }

    public function test_a_public_form_fills_custom_fields_but_never_overwrites_them(): void
    {
        Mail::fake();
        $spirit = $this->field('Spirit name', 'text');
        $since = $this->field('Member since', 'date');
        $rank = $this->field('Rank', 'choice', ['choices' => ['Private', 'Corporal']]);
        PublicForm::query()->create(['slug' => 'join', 'kind' => 'application', 'title' => 'Join us', 'active' => true, 'needs_approval' => false, 'form_id' => $this->questions()->id]);
        $send = fn (array $values) => $this->post('/f/join', ['first_name' => 'Robin', 'last_name' => 'Example', 'email' => 'robin@example.org', 'birth_date' => '1990-05-05', 'privacy' => '1', 'values' => $values]);

        $this->get('/f/join')->assertOk()->assertSee('Spirit name')->assertSeeHtml('type="radio" name="values[rank]" value="'.self::chosen($rank, 'Corporal')['option'].'"')->assertSeeHtml('data-date-field');
        $send(['spirit' => 'Swift Otter', 'rank' => 'General'])->assertSessionHasErrors('values.rank');
        $send(['spirit' => 'Swift Otter', 'since' => '2027-02-01', 'rank' => 'corporal'])->assertSessionHasNoErrors();
        $this->post('/confirm/'.$this->confirmToken())->assertOk();
        $robin = Person::query()->where('first_name', 'Robin')->sole();
        $this->assertEquals([$spirit->id => 'Swift Otter', $since->id => '2027-02-01', $rank->id => self::chosen($rank, 'Corporal')], app(PersonFields::class)->values($robin));

        // The same person again: known values stay, what is missing is filled.
        app(PersonFields::class)->setMany($robin, [$since->id => null]);
        Mail::fake();
        $send(['spirit' => 'Someone else', 'since' => '2020-01-01', 'rank' => 'Private'])->assertSessionHasNoErrors();
        $this->post('/confirm/'.$this->confirmToken())->assertOk();
        $this->assertEquals([$spirit->id => 'Swift Otter', $since->id => '2020-01-01', $rank->id => self::chosen($rank, 'Corporal')], app(PersonFields::class)->values($robin));
        $this->assertSame(1, Person::query()->where('first_name', 'Robin')->count());

        // The public API describes the question like one of its type.
        $fields = array_column((array) $this->getJson('/api/v1/public/forms/join')->assertOk()->json('data.fields'), null, 'key');
        $this->assertSame(['choice', false, ['Private', 'Corporal']], [data_get($fields, 'rank.type'), data_get($fields, 'rank.multiple'), data_get($fields, 'rank.choices.*.label')]);
        $this->assertSame(self::chosen($rank, 'Private')['option'], data_get($fields, 'rank.choices.0.id'));
        $this->assertSame('date', data_get($fields, 'since.type'));
    }

    /** 0.34.1: the API showed the answer to a question on a custom field of the area Safety to every token with people:read. */
    public function test_submissions_via_rest_and_mcp_show_answers_on_custom_fields_only_with_the_scope_of_the_field(): void
    {
        Mail::fake();
        $this->field('Spirit name', 'text');
        $this->field('Member since', 'date', ['view_area' => 'safety', 'edit_area' => 'safety']);
        $this->field('Rank', 'choice', ['choices' => ['Private', 'Corporal']]);
        PublicForm::query()->create(['slug' => 'join', 'kind' => 'application', 'title' => 'Join us', 'active' => true, 'needs_approval' => true, 'form_id' => $this->questions()->id]);
        $this->post('/f/join', ['first_name' => 'Robin', 'last_name' => 'Example', 'email' => 'robin@example.org', 'birth_date' => '1990-05-05', 'privacy' => '1',
            'values' => ['spirit' => 'Swift Otter', 'since' => '2027-02-01', 'rank' => 'Corporal']])->assertSessionHasNoErrors();
        $this->post('/confirm/'.$this->confirmToken())->assertOk();

        $people = $this->withToken($this->token(['people:read']))->getJson('/api/v1/public-submissions')->assertOk()->json('data.0');
        $this->assertEquals(['spirit' => 'Swift Otter', 'rank' => 'Corporal'], $people['answers']['values']);
        $this->assertSame(['since'], $people['hidden']);
        $health = $this->withToken($this->token(['people:read', 'health:read']))->getJson('/api/v1/public-submissions')->assertOk()->json('data.0');
        $this->assertSame('1 February 2027', $health['answers']['values']['since'] ?? null);
        $this->assertSame([], $health['hidden']);

        Settings::set('ai_processing', 'non_confidential');
        $text = (string) $this->mcp($this->token(['people:read'], true), 'list_public_submissions')->assertOk()->json('result.content.0.text');
        $this->assertStringContainsString('Swift Otter', $text);
        $this->assertStringNotContainsString('February 2027', $text);
    }

    private function confirmToken(): string
    {
        $token = '';
        Mail::assertSent(ConfirmSubmissionMail::class, function (ConfirmSubmissionMail $mail) use (&$token) {
            $token = basename($mail->url);

            return true;
        });

        return $token;
    }

    public function test_questions_in_the_portal_replace_only_what_the_person_may_change(): void
    {
        $spirit = $this->field('Spirit name', 'text', ['portal' => 'editable']);
        $since = $this->field('Member since', 'date', ['view_area' => 'safety', 'edit_area' => 'safety']);
        $rank = $this->field('Rank', 'choice', ['choices' => ['Private', 'Corporal']]);
        $event = $this->event();
        $questions = $this->questions();
        $questions->fields()->where('key', 'since')->update(['list_use' => json_encode(['medical'])]);
        $event->roles()->where('role_key', 'guest')->update(['registration_form_id' => $questions->id]);
        [$user, $person] = $this->member();
        app(PersonFields::class)->setMany($person, [$spirit->id => 'Old Name', $rank->id => 'Private']);

        $this->actingAs($user)->get('/portal/children/'.$person->public_id.'/register/'.$event->public_id.'/guest')->assertOk()->assertSeeHtml('value="Old Name"')->assertDontSeeHtml('value="'.self::chosen($rank, 'Private')['option'].'" checked'); // Rank is not shown in the portal
        $this->post('/portal/children/'.$person->public_id.'/register', ['event' => $event->public_id, 'role' => 'guest', 'values' => ['spirit' => 'New Name', 'since' => '2026-05-01', 'rank' => 'Corporal']])
            ->assertSessionHasNoErrors()->assertRedirect();
        $values = app(PersonFields::class)->values($person);
        $this->assertSame('New Name', $values[$spirit->id], 'changed by the person: the answer replaces it');
        $this->assertSame(self::chosen($rank, 'Private'), $values[$rank->id], 'not changeable in the portal: the value stays');
        $this->assertSame('2026-05-01', $values[$since->id], 'empty: filled');
        $answers = RegistrationAnswer::query()->sole();
        $this->assertSame(self::chosen($rank, 'Corporal'), $answers->allValues()['rank'], 'the answer itself is kept');

        // The answers list shows the answer only to who may see the field.
        auth()->forgetUser();
        $board = $this->user('board', 'board@example.org');
        $this->actingAs($this->user('safety_officer', 'safety@example.org'));
        $this->assertContains('Member since', app(EventLists::class)->build($event, 'answers')->headers);
        $this->assertContains('1 May 2026', app(EventLists::class)->build($event, 'answers')->rows[0]);
        $this->actingAs($board);
        $this->assertNotContains('Member since', app(EventLists::class)->build($event, 'answers')->headers);
        $this->assertContains('Rank', app(EventLists::class)->build($event, 'answers')->headers);
    }

    public function test_questions_on_custom_fields_in_form_definitions(): void
    {
        $rank = $this->field('Rank', 'text');
        $number = $this->field('Member number', 'auto_number');
        $badge = $this->field('Badge', 'date', ['view_area' => 'safety', 'edit_area' => 'safety']);
        $definition = fn (string $kind, string $key) => ['format' => FormDefinitions::FORMAT, 'kind' => $kind, 'name' => 'Q '.$kind.$key, 'fields' => [['type' => 'person_field', 'label' => 'Rank', 'sensitivity' => 'normal', 'options' => ['person_field' => $key]]]];
        $token = $this->token(['people:read', 'people:write', 'settings:write']);
        $this->withToken($token)->putJson('/api/v1/forms/Q/definition', $definition('registration', $rank->key))->assertOk()->assertJsonPath('data.fields.0.options.person_field', 'rank');
        $this->withToken($token)->putJson('/api/v1/forms/Q2/definition', $definition('person', $rank->key))->assertUnprocessable();
        $this->withToken($token)->putJson('/api/v1/forms/Q3/definition', $definition('registration', 'shoe_size'))->assertUnprocessable();
        $this->withToken($token)->putJson('/api/v1/forms/Q4/definition', $definition('registration', $number->key))->assertUnprocessable();
        $this->withToken($token)->putJson('/api/v1/forms/Q5/definition', $definition('registration', $badge->key))->assertForbidden();
        $this->withToken($this->token(['people:read', 'settings:write']))->putJson('/api/v1/forms/Q6/definition', $definition('registration', $rank->key))->assertForbidden();
    }
}
