<?php

namespace Tests\Feature\People;

use App\Filament\Resources\Forms\Pages\EditForm;
use App\Filament\Resources\Groups\GroupResource;
use App\Filament\Resources\People\Pages\CreatePerson;
use App\Filament\Resources\People\Pages\EditPerson;
use App\Filament\Resources\People\Pages\ViewPerson;
use App\Filament\Resources\PersonFields\Pages\ManagePersonFields;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Event;
use App\Models\Form;
use App\Models\Group;
use App\Models\MembershipType;
use App\Models\Participation;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\PersonFieldSection;
use App\Models\PersonFieldValue;
use App\Models\Role;
use App\Support\Forms\Audience;
use App\Support\Forms\FormDefinitions;
use App\Support\Forms\Forms;
use App\Support\Install\Defaults;
use App\Support\People\GroupMembers;
use App\Support\People\PersonFields;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\AnswersChoices;
use Tests\TestCase;

/**
 * Sections of custom fields, person forms for groups, and when an automatic number is given out. A custom field is for
 * everybody.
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
        PersonField::query()->delete(); // The fields of the standard content (member number …); these tests make their own
        app()->setLocale('en');
        Settings::set('ai_processing', 'all');
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->team = Group::query()->create(['name' => 'Team', 'kind' => 'manual']);
        $this->shirt = $this->field('Hoodie size', 'choice', ['choices' => ['S', 'M', 'L'], 'portal' => 'editable']);
    }

    /** @param  array<string, mixed>  $attributes */
    private function field(string $name, string $type, array $attributes = []): PersonField
    {
        $field = new PersonField;
        $field->fill(['name' => $name, 'type' => $type] + $attributes)->save();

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

    public function test_a_field_is_for_everybody_and_requests_that_still_name_groups_are_refused(): void
    {
        $other = $this->person('Otto', false);
        $token = $this->token(['people:read', 'people:write', 'settings:write']);
        // No field is only for some groups: the former keys are refused as no longer supported, never ignored.
        $this->withToken($token)->postJson('/api/v1/person-fields', ['name' => 'Car', 'type' => 'text', 'applies_to' => 'groups', 'groups' => ['Team']])->assertUnprocessable()
            ->assertJsonValidationErrors(['applies_to' => 'no longer supported', 'groups' => 'no longer supported']);
        $car = $this->withToken($token)->postJson('/api/v1/person-fields', ['name' => 'Car', 'type' => 'text'])->assertCreated()->json('data');
        $this->assertSame([], array_intersect(['applies_to', 'groups'], array_keys((array) $car)));
        $read = $this->withToken($token)->patchJson('/api/v1/people/'.$other->public_id.'/fields', ['values' => ['Car' => 'VW', 'Hoodie size' => 'M']])->assertOk()->json('data');
        $read = (array) $read;
        $this->assertEquals(['Hoodie size' => 'M', 'Car' => 'VW'], array_column($read, 'text', 'name'));
        $this->assertArrayNotHasKey('applies', (array) reset($read));

        $this->actingAs($this->admin());
        Livewire::test(EditPerson::class, ['record' => $other->getRouteKey()])->assertFormFieldIsVisible('person_fields.f'.$this->shirt->id);
        Livewire::test(CreatePerson::class)->assertFormFieldIsVisible('person_fields.f'.$this->shirt->id);
        Livewire::test(ManagePersonFields::class)->mountAction('create')->assertFormFieldDoesNotExist('applies_to')->assertFormFieldDoesNotExist('groups');
    }

    public function test_administration_puts_fields_into_sections(): void
    {
        $this->actingAs($this->admin());
        $car = $this->field('Car', 'text');

        // The sections: one dialogue with headings in their order.
        Livewire::test(ManagePersonFields::class)->callAction('sections', data: ['sections' => [['id' => null, 'name' => 'For the camp'], ['id' => null, 'name' => 'Board']]])->assertHasNoActionErrors();
        Livewire::test(ManagePersonFields::class)->callAction('sections', data: ['sections' => [['id' => null, 'name' => 'Same'], ['id' => null, 'name' => 'same ']]])->assertHasActionErrors();
        $camp = PersonFieldSection::query()->where('name', 'For the camp')->sole();
        $board = PersonFieldSection::query()->where('name', 'Board')->sole();
        $this->assertSame([10, 20], [$camp->sort, $board->sort]);

        Livewire::test(ManagePersonFields::class)->callTableAction('edit', $car, data: ['section_id' => $camp->id])->assertHasNoTableActionErrors();
        $this->assertSame($camp->id, $car->refresh()->section_id);

        // Reordering and removing a section: its fields stay, without section.
        Livewire::test(ManagePersonFields::class)->callAction('sections', data: ['sections' => [['id' => $board->id, 'name' => 'Board only']]])->assertHasNoActionErrors();
        $this->assertSame(['Board only'], PersonFieldSection::query()->pluck('name')->all());
        $this->assertNull($car->refresh()->section_id);
        $this->assertTrue(PersonField::query()->whereKey($car->id)->exists());
    }

    /** Such a group may be deleted; it drops out of the setting (GroupDeletionTest). */
    public function test_a_group_used_by_a_form_can_be_deleted(): void
    {
        $this->actingAs($this->admin());
        $this->assertTrue(GroupResource::canDelete($this->team));
        $other = Group::query()->create(['name' => 'Kitchen', 'kind' => 'manual']);
        $form = Form::query()->create(['name' => 'Camp sheet', 'kind' => 'person', 'applies_to' => 'groups']);
        Audience::setGroups($form, 'groups', [$other->id]);
        $this->assertTrue(GroupResource::canDelete($other));
    }

    // --- REST, MCP -----------------------------------------------------------------------------------------------------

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

        // A field in a section, by its name.
        $car = $this->withToken($settings)->postJson('/api/v1/person-fields', ['name' => 'Car', 'type' => 'text', 'section' => 'For the camp'])->assertCreated()->json('data');
        $this->assertSame(['id' => $id, 'name' => 'For the camp'], $car['section']);
        $this->mcp($settings, 'update_person_field', ['field' => 'Car', 'clear' => ['section']])->assertOk()->assertJsonPath('result.isError', false);
        $car = PersonField::query()->where('name', 'Car')->sole();
        $this->assertNull($car->section_id);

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

    /** Never in the group – "Does not apply"; in it once – "No longer needed". */
    public function test_a_form_for_groups_does_not_apply_to_somebody_who_never_was_in_them(): void
    {
        $form = Form::query()->create(['name' => 'Camp sheet', 'kind' => 'person', 'applies_to' => 'groups', 'active' => true]);
        Audience::setGroups($form, 'groups', [$this->team->id]);
        $left = $this->person('Mia', true);
        GroupMembers::leave($this->team, $left->id);
        $never = $this->person('Otto', false);
        $forms = app(Forms::class);
        $this->assertSame(['not_applicable', 'not_applicable'], [$forms->status($form, $left), $forms->status($form, $never)]);
        $this->assertSame('No longer needed', $forms->statusText($form, $left));
        $this->assertSame('Does not apply', $forms->statusText($form, $never));
        $this->assertSame('Still missing', $forms->statusText($form, $this->person('Lia', true)));

        $admin = $this->admin();
        $this->actingAs($admin);
        // A form that does not apply (and has no answers) is not on the person page at all.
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
     * "Does not apply" also for forms only for children or only for adults that never were meant for the person; a child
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

    // --- Automatic numbers -------------------------------------------------------------------------------------------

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
