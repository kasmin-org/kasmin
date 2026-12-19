<?php

namespace Tests\Feature\People;

use App\Filament\Resources\People\Pages\CreatePerson;
use App\Filament\Resources\People\Pages\EditPerson;
use App\Filament\Resources\PersonFields\Pages\ManagePersonFields;
use App\Models\ApiToken;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\Role;
use App\Support\Install\Defaults;
use App\Support\People\Children;
use App\Support\People\CoreFields;
use App\Support\People\Guardianships;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * N7 (204A): the fixed fields of a person on the page of the fields – one order with the own fields, rename, hide (admin and
 * portal apart), required, a lock on what Kasmin needs; the person form, the portal, REST and MCP follow.
 */
class CoreFieldsTest extends TestCase
{
    use RefreshDatabase;

    private Person $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        PersonField::query()->delete(); // N10: the fields of the standard content (member number …); these tests make their own
        app()->setLocale('en');
        $person = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Admin']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($person->id, 'alex@example.org');
    }

    private function core(string $key): PersonField
    {
        return PersonField::query()->withoutGlobalScope(PersonField::CUSTOM)->where('key', CoreFields::PREFIX.$key)->sole();
    }

    /** @param  list<string>  $scopes */
    private function token(array $scopes, bool $mcp = false): string
    {
        return ApiToken::issue($this->admin, 'test', $scopes, $mcp)['plain'];
    }

    public function test_the_fixed_fields_are_rows_of_their_own_that_the_own_fields_never_see(): void
    {
        $this->assertSame(CoreFields::KEYS, CoreFields::ordered(), 'the migration made all of them, in the order of the old form');
        $this->assertSame(0, PersonField::query()->count(), 'the model leaves them out everywhere else');
        $this->assertSame(['visible', true, false], [$this->core('mobile')->portal, $this->core('mobile')->active, $this->core('mobile')->required]);
        $this->assertTrue($this->core('first_name')->required);

        // A new own field goes to the end of the one order and never takes a key of a fixed field.
        $own = new PersonField;
        $own->fill(['name' => 'Core first name', 'type' => 'text'])->save();
        $this->assertGreaterThan($this->core('country')->sort, $own->sort);
        $this->assertSame('core_first_name', $own->key);

        // A fixed field is never deleted.
        $this->expectException(ValidationException::class);
        $this->core('gender')->delete();
    }

    public function test_the_page_lists_them_with_the_own_fields_and_keeps_what_kasmin_needs(): void
    {
        $this->actingAs($this->admin);
        $own = new PersonField;
        $own->fill(['name' => 'Shirt size', 'type' => 'text'])->save();
        $page = Livewire::test(ManagePersonFields::class)->assertCanSeeTableRecords([$this->core('first_name'), $this->core('country'), $own])
            ->assertSee(__('person_fields.core.type'))->assertSee(CoreFields::purpose('birth_date'))
            ->assertTableActionHidden('delete', $this->core('birth_date'))->assertTableActionVisible('delete', $own);

        // Rename, section, hide in the portal, required – in the dialog of the field.
        $page->callTableAction('edit', $this->core('mobile'), data: ['name' => 'Phone', 'portal' => 'hidden', 'required' => true, 'active' => true])->assertHasNoTableActionErrors();
        $this->assertSame(['Phone', 'hidden', true], [CoreFields::label('mobile'), $this->core('mobile')->portal, CoreFields::required('mobile')]);
        $page->callTableAction('edit', $this->core('mobile'), data: ['name' => ''])->assertHasNoTableActionErrors();
        $this->assertSame('Mobile number', CoreFields::label('mobile'), 'empty: the standard name');

        // N11 (S6): a help text of its own, shown with the field in the form of a person, in the portal and in public forms.
        $this->assertNull(CoreFields::help('mobile'));
        $page->callTableAction('edit', $this->core('mobile'), data: ['help' => ' Only for emergencies. '])->assertHasNoTableActionErrors();
        $this->assertSame('Only for emergencies.', CoreFields::help('mobile'));
        CoreFields::update('address', ['help' => 'Where letters reach you.']);
        Livewire::test(CreatePerson::class)->assertSee('Only for emergencies.')->assertSee('Where letters reach you.');
        $page->callTableAction('edit', $this->core('mobile'), data: ['help' => ''])->assertHasNoTableActionErrors();
        $this->assertNull(CoreFields::help('mobile'));

        // The rules: names and e-mail address always shown, names always required, the e-mail address never; a required field is shown somewhere.
        foreach ([['first_name', ['shown_in_admin' => false]], ['email', ['portal' => 'hidden']], ['last_name', ['required' => false]], ['email', ['required' => true]],
            ['mobile', ['required' => true, 'shown_in_admin' => false, 'portal' => 'hidden']]] as [$key, $change]) {
            try {
                CoreFields::update($key, $change);
                $this->fail($key.' '.json_encode($change));
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertTrue(CoreFields::shownInAdmin('first_name'));

        // The switch "Active" of a fixed field Kasmin uses names what stops working first; names and e-mail have no switch.
        Livewire::test(ManagePersonFields::class)->call('updateTableColumnState', 'active', (string) $this->core('birth_date')->id, false)->assertActionMounted('confirmSwitchOff');
        $this->assertTrue(CoreFields::shownInAdmin('birth_date'), 'not before the question is answered');
        Livewire::test(ManagePersonFields::class)->mountAction('confirmSwitchOff', ['record' => $this->core('birth_date')->id])->callMountedAction();
        $this->assertStringContainsString('age limits', CoreFields::dependencies('birth_date'));
        $this->assertFalse(CoreFields::shownInAdmin('birth_date'));
        Livewire::test(ManagePersonFields::class)->call('updateTableColumnState', 'active', (string) $this->core('email')->id, false);
        $this->assertTrue($this->core('email')->active);
    }

    public function test_the_person_form_follows_the_order_the_names_the_hidden_and_the_required_fields(): void
    {
        $this->actingAs($this->admin);
        $own = new PersonField;
        $own->fill(['name' => 'Shirt size', 'type' => 'text'])->save();
        CoreFields::update('country', ['sort' => 0]);
        CoreFields::update('first_name', ['name' => 'Given name']);
        $own->forceFill(['sort' => 1])->save(); // between the first and the last name (a tie: the fixed field first)
        CoreFields::update('birth_date', ['shown_in_admin' => false]);
        CoreFields::update('mobile', ['required' => true]);
        $person = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Ash', 'birth_date' => '2015-03-04']);

        $page = Livewire::test(EditPerson::class, ['record' => $person->getRouteKey()]);
        $html = $page->html();
        $positions = array_map(fn (string $label) => mb_strpos($html, $label), ['Country', 'Given name', 'Shirt size', 'Last name']);
        $this->assertNotContains(false, $positions);
        $sorted = $positions;
        sort($sorted);
        $this->assertSame($sorted, $positions, 'country first, the own field between the names');
        $this->assertStringNotContainsString('Date of birth', $html);

        $page->set('data.mobile', '')->call('save')->assertHasFormErrors(['mobile' => 'required']);
        $page->set('data.mobile', '+43 664 1')->set('data.last_name', 'Birch')->call('save')->assertHasNoFormErrors();
        $this->assertSame(['Birch', '2015-03-04', '+43 664 1'], [$person->fresh()?->last_name, $person->fresh()?->birth_date?->toDateString(), $person->fresh()?->mobile], 'a hidden field keeps its value');
    }

    /** N11 (31): what is locked says why, and without children the e-mail address can be required. */
    public function test_locked_settings_say_why_and_the_email_address_can_be_required_without_children(): void
    {
        $this->actingAs($this->admin);
        $why = 'Not required while “Use children and legal guardians” is on: children often have no address of their own.';
        $page = Livewire::test(ManagePersonFields::class)->assertSeeHtml('Always required: without a name nobody can be told apart.')->mountTableAction('edit', $this->core('email'));
        $page->assertSee($why)->assertSee('Always shown: the address is what people log in with.')->assertFormFieldDisabled('required')->assertFormFieldDisabled('active');
        Livewire::test(ManagePersonFields::class)->mountTableAction('edit', $this->core('mobile'))->assertFormFieldEnabled('required')->assertFormFieldEnabled('active');

        Children::set(false, 'test');
        $this->assertFalse(CoreFields::required('email'), 'not required until somebody says so');
        Livewire::test(ManagePersonFields::class)->callTableAction('edit', $this->core('email'), data: ['required' => true])->assertHasNoTableActionErrors();
        $this->assertTrue(CoreFields::required('email'));
        $person = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Ash']);
        Livewire::test(EditPerson::class, ['record' => $person->getRouteKey()])->fillForm(['email' => null])->call('save')->assertHasFormErrors(['email' => 'required']);
        $person->contactPoints()->create(['type' => 'email', 'value' => 'kim@example.org']);
        $this->withToken($this->token(['people:read', 'people:write']))->patchJson('/api/v1/people/'.$person->public_id, ['email' => null])->assertUnprocessable()->assertJsonValidationErrors(['email']);

        // Children used again: not required any more; what was set is kept and changes nothing.
        $this->actingAs($this->admin);
        Children::set(true, 'test');
        $this->assertFalse(CoreFields::required('email'));
        CoreFields::update('email', ['name' => 'Mail']);
        $this->assertTrue($this->core('email')->required);
        $this->withToken($this->token(['people:read']))->getJson('/api/v1/person-core-fields')->assertJsonPath('data.4.required', false)->assertJsonPath('data.4.locked_because.required', $why);
        Children::set(false, 'test');
        $this->assertTrue(CoreFields::required('email'));
    }

    /** N11 (35): one line for the street with the number, named so everywhere. */
    public function test_the_street_is_asked_with_its_number(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(EditPerson::class, ['record' => $this->admin->getRouteKey()])->assertSee('Street and number')->assertSeeHtml('placeholder="Sample Street 12/3/5"');
        $this->get('/portal/profile')->assertOk()->assertSee('Street and number')->assertSeeHtml('placeholder="Sample Street 12/3/5"');
    }

    public function test_the_portal_asks_only_for_what_it_shows(): void
    {
        $guardian = Person::factory()->create(['first_name' => 'Sam', 'last_name' => 'Birch']);
        $user = self::loginAddress($guardian->id, 'sam@example.org');
        app(Guardianships::class)->add(Person::factory()->create(['first_name' => 'Robin', 'last_name' => 'Birch', 'birth_date' => '2016-05-05']), $guardian, 'admin'); // adds further children without a sign-up form
        CoreFields::update('mobile', ['portal' => 'hidden']);
        CoreFields::update('address', ['name' => 'Home address']);
        $this->actingAs($user)->get('/portal/profile')->assertOk()->assertSee('Home address')->assertDontSeeHtml('data-core-field="mobile"');
        $this->post('/portal/profile/mobile', ['mobile' => '+43 664 9'])->assertNotFound();

        // Date of birth and gender: asked (and required) while the portal shows them.
        $this->get('/portal/children/new')->assertSeeHtml('name="birth_date"')->assertSeeHtml('name="gender"');
        $this->post('/portal/children', ['first_name' => 'Kim', 'last_name' => 'Birch'])->assertSessionHasErrors(['birth_date', 'gender']);
        CoreFields::update('birth_date', ['portal' => 'hidden']);
        CoreFields::update('gender', ['portal' => 'hidden']);
        $this->get('/portal/children/new')->assertDontSeeHtml('name="birth_date"')->assertDontSeeHtml('name="gender"');
        $this->post('/portal/children', ['first_name' => 'Kim', 'last_name' => 'Birch', 'birth_date' => '2016-01-01', 'gender' => 'female'])->assertSessionHasNoErrors()->assertRedirect();
        $child = $guardian->wards()->where('first_name', 'Kim')->firstOrFail();
        $this->assertSame([null, null], [$child->birth_date, $child->gender], 'what the portal does not show is not taken from it');

        // A required address is required in the portal as well.
        CoreFields::update('address', ['required' => true]);
        $this->post('/portal/profile/address', ['street' => '', 'postal_code' => '1010', 'city' => 'Vienna'])->assertSessionHasErrors('street');
    }

    public function test_rest_and_mcp_read_and_change_them_with_the_same_rules(): void
    {
        $read = $this->token(['people:read']);
        $write = $this->token(['people:read', 'settings:write', 'people:write']);
        $list = (array) $this->withToken($read)->getJson('/api/v1/person-core-fields')->assertOk()->json('data');
        $this->assertSame(CoreFields::KEYS, array_column($list, 'key'));
        $this->assertSame(['hide' => true, 'required' => true, 'type' => true, 'delete' => true], $this->withToken($read)->getJson('/api/v1/person-core-fields')->json('data.0.locked'));
        $this->assertSame([], $this->withToken($read)->getJson('/api/v1/person-fields')->assertOk()->json('data'), 'never among the own fields');

        $this->withToken($read)->patchJson('/api/v1/person-core-fields/mobile', ['required' => true])->assertForbidden();
        $this->withToken($write)->patchJson('/api/v1/person-core-fields/mobile', ['required' => true, 'name' => 'Phone', 'help' => 'Only for emergencies.'])->assertOk()->assertJsonPath('data.required', true)->assertJsonPath('data.name', 'Phone')->assertJsonPath('data.help', 'Only for emergencies.');
        $this->withToken($write)->patchJson('/api/v1/person-core-fields/first_name', ['shown_in_admin' => false])->assertUnprocessable();
        $this->withToken($write)->patchJson('/api/v1/person-core-fields/nickname', ['required' => true])->assertNotFound();

        // A required fixed field is not emptied over REST.
        $person = Person::factory()->create();
        $this->withToken($write)->patchJson('/api/v1/people/'.$person->public_id, ['mobile' => ''])->assertUnprocessable()->assertJsonValidationErrors('mobile');
        $this->withToken($write)->patchJson('/api/v1/people/'.$person->public_id, ['mobile' => '+43 1 234'])->assertOk();

        // MCP passes REST through: the same answer.
        Settings::set('ai_processing', 'non_confidential');
        $mcp = $this->token(['people:read', 'settings:write'], mcp: true);
        /** @return array<string, mixed> */
        $answer = function (string $name, array $arguments) use ($mcp): array {
            $text = $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
                ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $arguments]])->assertOk()->json('result.content.0.text');

            return (array) json_decode(is_string($text) ? $text : '', true);
        };
        $this->assertEquals($this->withToken($read)->getJson('/api/v1/person-core-fields')->json('data'), $answer('list_person_core_fields', [])['data'] ?? null);
        $this->assertSame('hidden', data_get($answer('update_person_core_field', ['key' => 'gender', 'portal' => 'hidden']), 'data.portal'));
        $this->assertFalse(CoreFields::shownInPortal('gender'));
    }
}
