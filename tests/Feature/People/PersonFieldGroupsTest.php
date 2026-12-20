<?php

namespace Tests\Feature\People;

use App\Filament\Resources\Forms\Pages\EditForm;
use App\Filament\Resources\Groups\GroupResource;
use App\Filament\Resources\People\Pages\CreatePerson;
use App\Filament\Resources\People\Pages\EditPerson;
use App\Filament\Resources\People\Pages\ListPeople;
use App\Filament\Resources\People\Pages\ViewPerson;
use App\Filament\Resources\PersonFields\Pages\ManagePersonFields;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Event;
use App\Models\Form;
use App\Models\Group;
use App\Models\MembershipType;
use App\Models\NotificationEvent;
use App\Models\NotificationSubscription;
use App\Models\Participation;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\PersonFieldSection;
use App\Models\PersonFieldValue;
use App\Models\Role;
use App\Support\Forms\Audience;
use App\Support\Forms\FormDefinitions;
use App\Support\Forms\Forms;
use App\Support\Import\PeopleImporter;
use App\Support\Install\Defaults;
use App\Support\Lists\EventLists;
use App\Support\People\GroupMembers;
use App\Support\People\PersonFields;
use App\Support\Privacy\DataExport;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\AnswersChoices;
use Tests\TestCase;

/**
 * P8 (0.43): custom fields for the members of some groups only, sections of fields, person forms for groups; P7: when
 * an automatic number is given out. A field that is not for a person is hidden for that person everywhere – person
 * page, portal, lists, filters, mails, API – and not required; its stored value is kept.
 */
class PersonFieldGroupsTest extends TestCase
{
    use AnswersChoices;
    use RefreshDatabase;

    private int $tokens = 0;

    private Group $team;

    private PersonField $shirt;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 10:00'));
        app(Defaults::class)->install('en');
        PersonField::query()->delete(); // N10: the fields of the standard content (member number …); these tests make their own
        app()->setLocale('en');
        Settings::set('ai_processing', 'all');
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->team = Group::query()->create(['name' => 'Team', 'kind' => 'manual']);
        $this->shirt = $this->field('Hoodie size', 'choice', ['choices' => ['S', 'M', 'L'], 'required' => true, 'portal' => 'editable'], [$this->team->id]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<int>|null  $groups  null: for everybody
     */
    private function field(string $name, string $type, array $attributes = [], ?array $groups = null): PersonField
    {
        $field = new PersonField;
        $field->fill(['name' => $name, 'type' => $type] + $attributes)->save();
        if ($groups !== null) {
            PersonFields::setAppliesTo($field, 'groups', $groups);
        }

        return $field->refresh();
    }

    private function admin(): Person
    {
        $person = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Admin']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);

        return self::loginAddress($person->id, 'admin'.(++$this->tokens).'@example.org');
    }

    private function person(string $first, bool $inTeam): Person
    {
        $person = Person::factory()->create(['first_name' => $first, 'last_name' => 'Doe', 'birth_date' => '1995-05-01']);
        if ($inTeam) {
            GroupMembers::join($this->team, $person->id, 'manual');
        }

        return $person;
    }

    /** Stores a value whatever the groups say (as an earlier membership or a form would have). */
    private function store(Person $person, PersonField $field, mixed $value): void
    {
        app(PersonFields::class)->setMany($person, [$field->id => $value]);
    }

    /** @param  list<string>  $scopes */
    private function token(array $scopes, bool $mcp = false): string
    {
        return ApiToken::issue($this->admin(), 'test', $scopes, $mcp)['plain'];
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

    // --- Settings of a field ------------------------------------------------------------------------------------------

    public function test_administration_makes_a_field_for_groups_and_puts_fields_into_sections(): void
    {
        $this->actingAs($this->admin());
        $create = fn (array $data) => Livewire::test(ManagePersonFields::class)->callAction('create', data: $data + ['view_area' => 'people', 'edit_area' => 'people', 'active' => true, 'portal' => 'hidden']);
        $create(['name' => 'Car', 'type' => 'text', 'applies_to' => 'groups', 'groups' => []])->assertHasActionErrors(['groups' => 'required']);
        $create(['name' => 'Car', 'type' => 'text', 'applies_to' => 'groups', 'groups' => [$this->team->id]])->assertHasNoActionErrors();
        $car = PersonField::query()->where('name', 'Car')->sole();
        $this->assertSame('groups', $car->applies_to);
        $this->assertSame([$this->team->id], PersonFields::groupIds($car));
        $this->assertEquals(['groups' => ['Team']], AuditEvent::query()->where('action', 'person.field_groups_changed')->latest('id')->value('meta'));

        // The sections: one dialogue with headings in their order.
        Livewire::test(ManagePersonFields::class)->callAction('sections', data: ['sections' => [['id' => null, 'name' => 'For the camp'], ['id' => null, 'name' => 'Board']]])->assertHasNoActionErrors();
        Livewire::test(ManagePersonFields::class)->callAction('sections', data: ['sections' => [['id' => null, 'name' => 'Same'], ['id' => null, 'name' => 'same ']]])->assertHasActionErrors();
        $camp = PersonFieldSection::query()->where('name', 'For the camp')->sole();
        $board = PersonFieldSection::query()->where('name', 'Board')->sole();
        $this->assertSame([10, 20], [$camp->sort, $board->sort]);

        // Back to all people, into a section; the groups are dropped.
        Livewire::test(ManagePersonFields::class)->callTableAction('edit', $car, data: ['applies_to' => 'all', 'section_id' => $camp->id])->assertHasNoTableActionErrors();
        $car->refresh();
        $this->assertSame(['all', $camp->id, []], [$car->applies_to, $car->section_id, PersonFields::groupIds($car)]);
        $this->assertSame(0, DB::table('person_field_groups')->where('person_field_id', $car->id)->count());

        // Reordering and removing a section: its fields stay, without section.
        Livewire::test(ManagePersonFields::class)->callAction('sections', data: ['sections' => [['id' => $board->id, 'name' => 'Board only']]])->assertHasNoActionErrors();
        $this->assertSame(['Board only'], PersonFieldSection::query()->pluck('name')->all());
        $this->assertNull($car->refresh()->section_id);
        $this->assertTrue(PersonField::query()->whereKey($car->id)->exists());
    }

    /** G2 (0.50): such a group may be deleted; it drops out of the setting (GroupDeletionTest). */
    public function test_a_group_used_by_a_field_or_a_form_can_be_deleted(): void
    {
        $this->actingAs($this->admin());
        $this->assertTrue(GroupResource::canDelete($this->team));
        $other = Group::query()->create(['name' => 'Kitchen', 'kind' => 'manual']);
        $form = Form::query()->create(['name' => 'Camp sheet', 'kind' => 'person', 'applies_to' => 'groups']);
        Audience::setGroups($form, 'groups', [$other->id]);
        $this->assertTrue(GroupResource::canDelete($other));
    }

    // --- Person page, portal ------------------------------------------------------------------------------------------

    public function test_the_person_page_shows_a_field_for_groups_only_to_their_members_and_requires_it_only_there(): void
    {
        $this->actingAs($this->admin());
        $section = PersonFieldSection::query()->create(['name' => 'For the camp', 'sort' => 10]);
        $this->shirt->forceFill(['section_id' => $section->id])->save();
        $nick = $this->field('Nickname', 'text');
        $member = $this->person('Mia', true);
        $other = $this->person('Otto', false);
        $this->store($other, $this->shirt, 'S'); // e.g. from an earlier membership of the team

        // Not a member: no field, nothing required, the kept value stays.
        Livewire::test(EditPerson::class, ['record' => $other->getRouteKey()])->assertFormFieldIsHidden('person_fields.f'.$this->shirt->id)
            ->set('data.person_fields.f'.$nick->id, 'Ot')->call('save')->assertHasNoFormErrors();
        $this->assertSame([$nick->id => 'Ot'], app(PersonFields::class)->values($other));
        $this->assertSame([$this->shirt->id => self::chosen($this->shirt, 'S'), $nick->id => 'Ot'], app(PersonFields::class)->values($other, all: true));
        Livewire::test(ViewPerson::class, ['record' => $other->getRouteKey()])->assertOk()->assertSee('More details')->assertDontSee('For the camp')->assertDontSee('Hoodie size');

        // A member: required, shown in its section.
        Livewire::test(EditPerson::class, ['record' => $member->getRouteKey()])->assertFormFieldIsVisible('person_fields.f'.$this->shirt->id)
            ->call('save')->assertHasFormErrors(['person_fields.f'.$this->shirt->id => 'required']);
        Livewire::test(EditPerson::class, ['record' => $member->getRouteKey()])->set('data.person_fields.f'.$this->shirt->id, self::chosen($this->shirt, 'M')['option'])->call('save')->assertHasNoFormErrors();
        Livewire::test(ViewPerson::class, ['record' => $member->getRouteKey()])->assertOk()->assertSeeInOrder(['More details', 'For the camp', 'Hoodie size', 'M']);

        // Leaving the group hides the value, joining again shows it again.
        GroupMembers::leave($this->team, $member->id);
        $this->assertSame([], app(PersonFields::class)->values($member));
        GroupMembers::join($this->team, $member->id, 'manual');
        $this->assertSame([$this->shirt->id => self::chosen($this->shirt, 'M')], app(PersonFields::class)->values($member));

        // A new person is in no group yet: only the fields for everybody.
        Livewire::test(CreatePerson::class)->assertFormFieldIsHidden('person_fields.f'.$this->shirt->id)
            ->assertFormFieldIsVisible('person_fields.f'.$nick->id);
    }

    public function test_the_portal_shows_and_changes_a_field_for_groups_only_for_their_members(): void
    {
        $section = PersonFieldSection::query()->create(['name' => 'For the camp', 'sort' => 10]);
        $this->shirt->forceFill(['section_id' => $section->id])->save();
        $this->field('Nickname', 'text', ['portal' => 'editable']);
        $member = self::loginAddress($this->person('Mia', true)->id, 'mia@example.org');
        $other = self::loginAddress($this->person('Otto', false)->id, 'otto@example.org');
        $this->store($other, $this->shirt, 'S');

        $this->actingAs($member)->get('/portal/profile')->assertOk()->assertSeeInOrder(['More details', 'Nickname', 'For the camp', 'Hoodie size']);
        $this->post('/portal/people/'.$member->public_id.'/fields', ['fields' => [$this->shirt->id => 'L']])->assertSessionHasNoErrors();
        $this->assertSame(self::chosen($this->shirt, 'L'), app(PersonFields::class)->values($member)[$this->shirt->id] ?? null);

        $this->actingAs($other)->get('/portal/profile')->assertOk()->assertSee('Nickname')->assertDontSee('Hoodie size')->assertDontSee('For the camp');
        $this->post('/portal/people/'.$other->public_id.'/fields', ['fields' => [$this->shirt->id => 'L']])->assertSessionHasNoErrors();
        $this->assertSame(self::chosen($this->shirt, 'S'), app(PersonFields::class)->values($other, all: true)[$this->shirt->id], 'not for the person: ignored, the kept value stays');
    }

    // --- Lists, filters, mails, rules, reminders, privacy ------------------------------------------------------------------

    public function test_lists_filters_mails_and_rules_leave_a_field_empty_for_people_it_is_not_for(): void
    {
        $this->actingAs($this->admin());
        $member = $this->person('Mia', true);
        $other = $this->person('Otto', false);
        $this->store($member, $this->shirt, 'M');
        $this->store($other, $this->shirt, 'M');

        Livewire::test(ListPeople::class)->toggleAllTableColumns()
            ->assertTableColumnStateSet('person_field_'.$this->shirt->id, 'M', $member)
            ->assertTableColumnStateNotSet('person_field_'.$this->shirt->id, 'M', $other);
        $rule = ['type' => 'person_field_'.$this->shirt->id, 'data' => ['operator' => 'is', 'settings' => ['values' => [self::chosen($this->shirt, 'M')['option']]]]];
        Livewire::test(ListPeople::class)->set('tableFilters.queryBuilder.rules', ['r' => $rule])
            ->assertCanSeeTableRecords([$member])->assertCanNotSeeTableRecords([$other]);

        // REST filter, mail placeholders, rules of groups: only the member.
        $token = $this->token(['people:read']);
        $this->assertSame(['Mia'], array_column($this->withToken($token)->getJson('/api/v1/people?field=Hoodie size&field_value=M')->assertOk()->json('data'), 'first_name'));
        $this->assertSame('M', app(PersonFields::class)->placeholders($member)['hoodie_size']);
        $this->assertSame('', app(PersonFields::class)->placeholders($other)['hoodie_size']);
        $rules = Group::query()->create(['name' => 'Size M', 'kind' => 'dynamic', 'filter' => ['match' => 'all', 'rules' => [['field' => 'person_field', 'person_field' => $this->shirt->id, 'op' => 'equals', 'field_value' => 'M']]]]);
        $this->assertSame([$member->id], app(GroupMembers::class)->matching($rules)->all());

        // The copy of the own data has every stored value (Art. 15 GDPR).
        $this->assertSame([['field' => 'Hoodie size', 'value' => 'M']], app(PersonFields::class)->export($other));
        $this->assertContains(['field' => 'Hoodie size', 'value' => 'M'], app(DataExport::class)->for($other)['person']['fields']);
    }

    public function test_the_list_of_participants_leaves_the_column_empty_for_people_it_is_not_for(): void
    {
        $this->actingAs($this->admin());
        $event = Event::query()->create(['title' => 'Summer 2027', 'starts_at' => '2027-07-01 09:00', 'ends_at' => '2027-07-08 16:00', 'status' => 'open']);
        $event->roles()->create(['role_key' => 'guest', 'name' => 'Guest', 'registered_by' => 'self']);
        $member = $this->person('Mia', true);
        $other = $this->person('Otto', false);
        foreach ([$member, $other] as $person) {
            Participation::query()->create(['event_id' => $event->id, 'person_id' => $person->id, 'role_key' => 'guest', 'status' => 'registered', 'registered_at' => now()]);
            $this->store($person, $this->shirt, 'M');
        }

        $rows = array_column(app(EventLists::class)->build($event, 'participants', null, [$this->shirt->id])->rows, null, 2);
        $this->assertSame('M', Arr::last($rows['Mia']));
        $this->assertSame('–', Arr::last($rows['Otto']));
    }

    public function test_a_hidden_date_is_not_reminded_of(): void
    {
        $badge = $this->field('Lifeguard badge until', 'date', ['reminder_days' => 30], [$this->team->id]);
        $member = $this->person('Mia', true);
        $other = $this->person('Otto', false);
        $this->store($member, $badge, '2027-03-20');
        $this->store($other, $badge, '2027-03-20');
        NotificationSubscription::query()->create(['person_id' => $this->admin()->id, 'topic' => 'field_reminders', 'frequency' => 'immediate', 'last_sent_at' => now()]);

        $this->assertSame(1, app(PersonFields::class)->remind());
        $this->assertStringContainsString('Mia', (string) NotificationEvent::query()->where('topic', 'field_reminders')->sole()->summary);
    }

    // --- REST, MCP, import ----------------------------------------------------------------------------------------------

    public function test_rest_and_mcp_refuse_a_value_for_a_person_the_field_is_not_for(): void
    {
        $member = $this->person('Mia', true);
        $other = $this->person('Otto', false);
        $token = $this->token(['people:read', 'people:write'], true);

        $this->withToken($token)->patchJson('/api/v1/people/'.$other->public_id.'/fields', ['values' => ['Hoodie size' => 'M']])
            ->assertUnprocessable()->assertJsonValidationErrors(['values.Hoodie size' => 'only for members of Team']);
        $this->assertSame(0, PersonFieldValue::query()->count());
        $this->mcp($token, 'set_person_field_values', ['id' => $other->public_id, 'values' => ['Hoodie size' => 'M']])->assertOk()->assertJsonPath('result.isError', true);
        $this->withToken($token)->patchJson('/api/v1/people/'.$member->public_id.'/fields', ['values' => ['Hoodie size' => 'M']])->assertOk();

        // Emptying is allowed: a kept value can be removed.
        $this->store($other, $this->shirt, 'S');
        $this->withToken($token)->patchJson('/api/v1/people/'.$other->public_id.'/fields', ['values' => [(string) $this->shirt->id => null]])->assertOk();
        $this->assertSame([], app(PersonFields::class)->values($other, all: true));

        // Reading: the field is there with "applies" and without value for whom it is not for.
        $this->store($other, $this->shirt, 'S');
        $read = $this->withToken($token)->getJson('/api/v1/people/'.$other->public_id.'/fields')->assertOk()->json('data');
        $this->assertEquals([false, null], [Arr::first($read, fn ($f) => $f['id'] === $this->shirt->id)['applies'], Arr::first($read, fn ($f) => $f['id'] === $this->shirt->id)['value']]);
        $read = $this->withToken($token)->getJson('/api/v1/people/'.$member->public_id.'/fields')->assertOk()->json('data');
        $this->assertEquals([true, self::chosen($this->shirt, 'M') + ['label' => 'M']], [Arr::first($read, fn ($f) => $f['id'] === $this->shirt->id)['applies'], Arr::first($read, fn ($f) => $f['id'] === $this->shirt->id)['value']]);
    }

    public function test_groups_with_rules_are_recalculated_for_the_person_before_a_value_is_refused(): void
    {
        $adults = Group::query()->create(['name' => 'Adults', 'kind' => 'dynamic', 'filter' => ['match' => 'all', 'rules' => [['field' => 'age', 'min' => 18]]]]);
        $car = $this->field('Car', 'text', [], [$adults->id]);
        $grown = $this->person('Gina', false); // 31, but the hourly run did not put her into the group yet
        $child = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Doe', 'birth_date' => '2017-01-01']);
        $token = $this->token(['people:read', 'people:write']);

        $this->withToken($token)->patchJson('/api/v1/people/'.$grown->public_id.'/fields', ['values' => ['Car' => 'VW']])->assertOk();
        $this->assertTrue($adults->people()->whereKey($grown->id)->exists(), 'the group was recalculated for her');
        $this->assertSame('VW', app(PersonFields::class)->values($grown)[$car->id] ?? null);
        $this->withToken($token)->patchJson('/api/v1/people/'.$child->public_id.'/fields', ['values' => ['Car' => 'VW']])->assertUnprocessable();
    }

    public function test_the_import_leaves_out_a_value_for_a_person_the_field_is_not_for(): void
    {
        $batch = app(PeopleImporter::class)->import([
            ['source_id' => '1', 'first_name' => 'Mia', 'last_name' => 'Doe', 'groups' => 'Team', 'field:Hoodie size' => 'M'],
            ['source_id' => '2', 'first_name' => 'Otto', 'last_name' => 'Doe', 'field:Hoodie size' => 'L'],
        ], 'old');
        $mia = Person::query()->where('first_name', 'Mia')->sole();
        $otto = Person::query()->where('first_name', 'Otto')->sole();
        $this->assertSame([$this->shirt->id => self::chosen($this->shirt, 'M')], app(PersonFields::class)->values($mia), 'the groups of the row count');
        $this->assertSame([], app(PersonFields::class)->values($otto, all: true));
        $this->assertStringContainsString('Hoodie size is only for members of Team', implode(' ', Arr::flatten($batch->refresh()->stats['errors'] ?? [])));
    }

    public function test_field_settings_and_sections_via_rest_and_mcp(): void
    {
        $settings = $this->token(['people:read', 'settings:write'], true);
        $people = $this->token(['people:read', 'people:write']);

        // Sections: settings:write to change, people:read to read.
        $this->withToken($people)->postJson('/api/v1/person-field-sections', ['name' => 'For the camp'])->assertForbidden();
        $id = $this->withToken($settings)->postJson('/api/v1/person-field-sections', ['name' => 'For the camp', 'sort' => 5])->assertCreated()->json('data.id');
        $this->withToken($settings)->postJson('/api/v1/person-field-sections', ['name' => 'for the CAMP'])->assertUnprocessable();
        $this->mcp($settings, 'create_person_field_section', ['name' => 'Board'])->assertOk()->assertJsonPath('result.isError', false);
        $this->mcp($settings, 'update_person_field_section', ['section' => 'Board', 'sort' => 50])->assertOk()->assertJsonPath('result.isError', false);
        $this->assertSame(['For the camp', 'Board'], array_column($this->withToken($people)->getJson('/api/v1/person-field-sections')->assertOk()->json('data'), 'name'));

        // A field for groups, in a section, by names.
        $this->withToken($settings)->postJson('/api/v1/person-fields', ['name' => 'Car', 'type' => 'text', 'applies_to' => 'groups'])->assertUnprocessable()->assertJsonValidationErrors(['groups']);
        $this->withToken($settings)->postJson('/api/v1/person-fields', ['name' => 'Car', 'type' => 'text', 'groups' => ['Nobody']])->assertUnprocessable()->assertJsonValidationErrors(['groups.0']);
        $car = $this->withToken($settings)->postJson('/api/v1/person-fields', ['name' => 'Car', 'type' => 'text', 'groups' => ['Team'], 'section' => 'For the camp'])->assertCreated()->json('data');
        $this->assertSame(['groups', [['id' => $this->team->id, 'name' => 'Team']], ['id' => $id, 'name' => 'For the camp']], [$car['applies_to'], $car['groups'], $car['section']]);
        $this->mcp($settings, 'update_person_field', ['field' => 'Car', 'applies_to' => 'all', 'clear' => ['section']])->assertOk()->assertJsonPath('result.isError', false);
        $car = PersonField::query()->where('name', 'Car')->sole();
        $this->assertSame(['all', null], [$car->applies_to, $car->section_id]);

        // Deleting a section keeps its fields.
        $car->forceFill(['section_id' => $id])->save();
        $this->withToken($settings)->deleteJson('/api/v1/person-field-sections/'.$id)->assertOk()->assertJsonPath('data.fields', 1);
        $this->assertNull($car->refresh()->section_id);
        $this->mcp($settings, 'delete_person_field_section', ['section' => 'Board'])->assertOk()->assertJsonPath('result.isError', false);
        $this->assertSame(0, PersonFieldSection::query()->count());
    }

    // --- Forms --------------------------------------------------------------------------------------------------------------

    public function test_a_person_form_only_for_members_of_groups(): void
    {
        $form = Form::query()->create(['name' => 'Camp sheet', 'kind' => 'person', 'applies_to' => 'groups']);
        Audience::setGroups($form, 'groups', [$this->team->id]);
        $member = $this->person('Mia', true);
        $other = $this->person('Otto', false);
        $this->assertSame('missing', app(Forms::class)->status($form->refresh(), $member));
        $this->assertSame('not_applicable', app(Forms::class)->status($form, $other));
        $this->assertEquals(['groups' => ['Team']], AuditEvent::query()->where('action', 'form.groups_changed')->latest('id')->value('meta'));

        $this->expectException(ValidationException::class);
        Audience::setGroups($form, 'groups', []);
    }

    /** G9 (0.50): never in the group – "Does not apply"; in it once – "No longer needed". */
    public function test_a_form_for_groups_does_not_apply_to_somebody_who_never_was_in_them(): void
    {
        $form = Form::query()->create(['name' => 'Camp sheet', 'kind' => 'person', 'applies_to' => 'groups', 'active' => true]);
        Audience::setGroups($form, 'groups', [$this->team->id]);
        $left = $this->person('Mia', true);
        GroupMembers::leave($this->team, $left->id, 'manual');
        $never = $this->person('Otto', false);
        $forms = app(Forms::class);
        $this->assertSame(['not_applicable', 'not_applicable'], [$forms->status($form, $left), $forms->status($form, $never)]);
        $this->assertSame('No longer needed', $forms->statusText($form, $left));
        $this->assertSame('Does not apply', $forms->statusText($form, $never));
        $this->assertSame('Still missing', $forms->statusText($form, $this->person('Lia', true)));

        $admin = $this->admin();
        $this->actingAs($admin);
        // N4: a form that does not apply (and has no answers) is not on the person page at all.
        Livewire::test(ViewPerson::class, ['record' => $never->getRouteKey()])->assertOk()->assertDontSee('Camp sheet');
        Livewire::test(ViewPerson::class, ['record' => $left->getRouteKey()])->assertOk()->assertDontSee('Camp sheet');
        $token = ApiToken::issue($admin, 'test', ['people:read'])['plain'];
        $this->withToken($token)->getJson('/api/v1/people/'.$never->public_id.'/forms')->assertOk()
            ->assertJsonPath('data.0.status', 'not_applicable')->assertJsonPath('data.0.status_text', 'Does not apply');
        $this->withToken($token)->getJson('/api/v1/people/'.$left->public_id.'/forms/'.$form->id)->assertOk()->assertJsonPath('data.status_text', 'No longer needed');
        app()->setLocale('de');
        $this->assertSame(['Gilt nicht', 'Nicht mehr nötig'], [$forms->statusText($form, $never), $forms->statusText($form, $left)]);
    }

    /**
     * 61B: "Does not apply" also for forms only for children or only for adults that never were meant for the person; a child
     * that grew up (ended guardianship) or a person with answers sees "No longer needed".
     */
    public function test_a_form_only_for_children_or_adults_does_not_apply_to_the_others(): void
    {
        $forms = app(Forms::class);
        $children = Form::query()->create(['name' => 'Children sheet', 'kind' => 'person', 'applies_to' => 'children', 'active' => true]);
        $adults = Form::query()->create(['name' => 'Adults sheet', 'kind' => 'person', 'applies_to' => 'adults', 'active' => true]);
        $adult = $this->person('Ada', false);
        $guardian = $this->person('Gus', false);
        $child = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Doe', 'birth_date' => '2016-05-01']);
        $child->guardians()->attach($guardian->id, ['starts_on' => '2016-05-01']);
        $grown = $this->person('Gil', false);
        $grown->guardians()->attach($guardian->id, ['starts_on' => '2000-01-01', 'ends_on' => '2013-01-01']);

        $this->assertSame(['not_applicable', 'not_applicable'], [$forms->status($children, $adult), $forms->status($adults, $child)]);
        $this->assertSame('Does not apply', $forms->statusText($children, $adult));
        $this->assertSame('Does not apply', $forms->statusText($adults, $child));
        $this->assertSame('No longer needed', $forms->statusText($children, $grown), 'a child once');
        $this->assertSame('Still missing', $forms->statusText($children, $child));
        $this->assertSame('Still missing', $forms->statusText($adults, $adult));

        // Answers given while the form applied: no longer needed.
        $forms->save($adults, $guardian, [], null);
        $guardian->guardians()->attach($adult->id, ['starts_on' => '2026-01-01']);
        $this->assertSame('No longer needed', $forms->statusText($adults, $guardian->fresh() ?? $guardian));

        $token = ApiToken::issue($this->admin(), 'test', ['people:read'])['plain'];
        $this->withToken($token)->getJson('/api/v1/people/'.$adult->public_id.'/forms/'.$children->id)->assertOk()
            ->assertJsonPath('data.status', 'not_applicable')->assertJsonPath('data.status_text', 'Does not apply');
        app()->setLocale('de');
        $this->assertSame('Gilt nicht', $forms->statusText($children, $adult));
    }

    public function test_forms_for_groups_in_the_builder_the_api_and_the_definition(): void
    {
        $this->actingAs($this->admin());
        $form = Form::query()->create(['name' => 'Camp sheet', 'kind' => 'person', 'applies_to' => 'all']);
        $form->fields()->create(['key' => 'diet', 'type' => 'text', 'label' => 'Diet', 'sort' => 10]);
        Livewire::test(EditForm::class, ['record' => $form->id])->fillForm(['applies_to' => 'groups', 'groups' => []])->call('save')->assertHasFormErrors(['groups' => 'required']);
        Livewire::test(EditForm::class, ['record' => $form->id])->fillForm(['applies_to' => 'groups', 'groups' => [$this->team->id]])->call('save')->assertHasNoFormErrors();
        $this->assertSame([$this->team->id], Audience::groupIds($form->refresh()));
        Livewire::test(EditForm::class, ['record' => $form->id])->assertFormSet(['applies_to' => 'groups', 'groups' => [$this->team->id]]);

        // The definition names the groups by name; another installation must have them.
        $definition = app(FormDefinitions::class)->export($form);
        $this->assertSame(['groups', ['Team']], [$definition['applies_to'], $definition['groups']]);
        $token = $this->token(['people:read', 'settings:write']);
        $this->withToken($token)->putJson('/api/v1/forms/Kitchen sheet/definition', ['name' => 'Kitchen sheet', 'groups' => ['Nobody']] + $definition)->assertUnprocessable()->assertJsonValidationErrors(['groups.0']);
        $copy = $this->withToken($token)->putJson('/api/v1/forms/Kitchen sheet/definition', array_merge($definition, ['key' => null, 'name' => 'Kitchen sheet']))->assertOk()->json('data');
        $this->assertSame(['groups', ['Team']], [$copy['applies_to'], $copy['groups']]);
        $listed = (array) $this->withToken($token)->getJson('/api/v1/forms')->assertOk()->json('data');
        $this->assertSame(['Team'], Arr::first($listed, fn (array $f) => $f['name'] === 'Kitchen sheet')['groups'] ?? null);
        // Back to everybody: the groups are dropped.
        $this->withToken($token)->putJson('/api/v1/forms/Kitchen sheet/definition', array_merge($definition, ['key' => null, 'name' => 'Kitchen sheet', 'applies_to' => 'all']))->assertOk();
        $this->assertSame([], Audience::groupIds(Form::query()->get()->firstOrFail(fn (Form $f) => $f->label() === 'Kitchen sheet')));
    }

    // --- Automatic numbers (P7) -------------------------------------------------------------------------------------------

    public function test_numbers_with_the_first_yearly_membership_with_any_membership_or_by_hand(): void
    {
        $yearly = MembershipType::query()->create(['name' => 'Member']);
        $guest = MembershipType::query()->create(['name' => 'Camp guest']);
        $year = $this->field('Member number', 'auto_number', ['number_format' => 'M-{number}', 'auto_assign' => 'year_membership']);
        $any = $this->field('Club number', 'auto_number', ['number_format' => 'C-{number}', 'auto_assign' => 'any_membership']);
        $manual = $this->field('Locker', 'auto_number', ['auto_assign' => 'manual']);
        $fields = app(PersonFields::class);

        $ann = Person::factory()->create();
        $camp = Event::query()->create(['title' => 'Camp', 'starts_at' => '2027-03-01 10:00', 'ends_at' => '2027-03-10 16:00']);
        $registration = Participation::query()->create(['event_id' => $camp->id, 'person_id' => $ann->id, 'role_key' => 'guest', 'status' => 'registered', 'registered_at' => now()]);
        $ann->memberships()->create(['membership_type_id' => $guest->id, 'participation_id' => $registration->id, 'starts_on' => '2027-03-01', 'ends_on' => '2027-03-10']);
        $this->assertSame([$any->id => 'C-1'], $fields->values($ann), 'a membership for an event counts only for "any membership"');
        $ann->memberships()->create(['membership_type_id' => $yearly->id, 'starts_on' => '2027-04-01']);
        $this->assertEquals([$year->id => 'M-1', $any->id => 'C-1'], $fields->values($ann), 'the first yearly membership; no second number');

        // Everybody without one, by the mode of the field.
        $ben = Person::factory()->create();
        $his = Participation::query()->create(['event_id' => $camp->id, 'person_id' => $ben->id, 'role_key' => 'guest', 'status' => 'registered', 'registered_at' => now()]);
        $ben->memberships()->create(['membership_type_id' => $guest->id, 'participation_id' => $his->id, 'starts_on' => '2027-03-01', 'ends_on' => '2027-03-10']);
        PersonFieldValue::query()->where('person_id', $ben->id)->delete();
        $cid = Person::factory()->create();
        $this->assertSame(0, $fields->assignMissing($year->refresh()), 'Ben is a member for an event only, Cid not at all');
        $this->assertSame(1, $fields->assignMissing($any->refresh()));
        $this->assertSame('C-3', $fields->values($ben)[$any->id] ?? null, 'C-2 was his, deleted: numbers are never given again');
        $this->assertArrayNotHasKey($manual->id, $fields->values($cid));
        $this->assertSame(Person::query()->count(), $fields->assignMissing($manual->refresh()), 'by hand: everybody without one');
    }
}
