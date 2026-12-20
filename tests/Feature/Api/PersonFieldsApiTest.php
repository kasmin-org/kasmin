<?php

namespace Tests\Feature\Api;

use App\Models\ApiToken;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\PersonFieldValue;
use App\Models\Role;
use App\Support\Install\Defaults;
use App\Support\People\PersonFields;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Testing\TestResponse;
use Tests\Support\AnswersChoices;
use Tests\TestCase;

/**
 * Custom fields in the REST API and MCP: the fields (people:read, settings:write), the values of a person (people:read/write plus
 * the scope of the field's area), the filter of the list of people and the automatic numbers.
 */
class PersonFieldsApiTest extends TestCase
{
    use AnswersChoices;
    use RefreshDatabase;

    private Person $user;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        PersonField::query()->delete(); // The fields of the standard content (member number …); these tests make their own
        app()->setLocale('en');
        $person = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Admin']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->user = self::loginAddress($person->id, 'alex@example.org');
    }

    /** @param  list<string>  $scopes */
    private function token(array $scopes, bool $mcp = false): string
    {
        return ApiToken::issue($this->user, 'test', $scopes, $mcp)['plain'];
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

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function tool(string $token, string $name, array $arguments = []): array
    {
        $response = $this->mcp($token, $name, $arguments)->assertOk();
        $text = (string) $response->json('result.content.0.text');
        $this->assertFalse((bool) $response->json('result.isError'), "{$name}: {$text}");

        return (array) json_decode($text, true);
    }

    public function test_fields_are_read_with_people_read_and_changed_with_settings_write(): void
    {
        $read = $this->token(['people:read']);
        $admin = $this->token(['people:read', 'settings:write']);
        $this->withToken($read)->postJson('/api/v1/person-fields', ['name' => 'Rank', 'type' => 'text'])->assertForbidden();

        $id = $this->withToken($admin)->postJson('/api/v1/person-fields', ['name' => 'Member number', 'type' => 'auto_number', 'number_format' => 'M-{number:3}', 'auto_assign' => 'manual'])
            ->assertCreated()->assertJsonPath('data.number_format', 'M-{number:3}')->assertJsonPath('data.unique', true)->json('data.id');
        // Removed settings of older clients: a lost reminder or uniqueness is ignored; another edit area would let more people
        // change the field than meant and is refused; an area outside the three is refused.
        $this->withToken($admin)->postJson('/api/v1/person-fields', ['name' => 'Badge', 'type' => 'date', 'view_area' => 'health', 'reminder_days' => 14, 'unique' => true])
            ->assertCreated()->assertJsonPath('data.scopes', ['read' => 'health:read', 'write' => 'health:write'])->assertJsonMissingPath('data.reminder_days')->assertJsonMissingPath('data.edit_area');
        $this->withToken($admin)->postJson('/api/v1/person-fields', ['name' => 'Card', 'type' => 'text', 'view_area' => 'health', 'edit_area' => 'people'])->assertUnprocessable()->assertJsonValidationErrors('edit_area');
        $this->withToken($admin)->postJson('/api/v1/person-fields', ['name' => 'Card', 'type' => 'text', 'edit_area' => 'settings'])->assertUnprocessable()->assertJsonValidationErrors('edit_area');
        $this->withToken($admin)->postJson('/api/v1/person-fields', ['name' => 'Card', 'type' => 'text', 'view_area' => 'audit'])->assertUnprocessable()->assertJsonValidationErrors('view_area');
        $this->assertFalse(PersonField::query()->where('name', 'Card')->exists());
        $this->withToken($admin)->postJson('/api/v1/person-fields', ['name' => 'Duties', 'type' => 'choice', 'multiple' => true, 'choices' => ['Kitchen', 'Tents']])->assertCreated()->assertJsonPath('data.multiple', true)->assertJsonPath('data.choices.1.label', 'Tents');
        $this->withToken($admin)->postJson('/api/v1/person-fields', ['name' => 'duties', 'type' => 'text'])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->withToken($admin)->postJson('/api/v1/person-fields', ['name' => 'Rank', 'type' => 'choice'])->assertUnprocessable()->assertJsonValidationErrors('choices');
        $this->withToken($admin)->postJson('/api/v1/person-fields', ['name' => 'Locker', 'type' => 'auto_number', 'number_format' => 'L'])->assertUnprocessable()->assertJsonValidationErrors('number_format');
        $this->withToken($admin)->postJson('/api/v1/person-fields', ['name' => 'Other', 'type' => 'colour'])->assertUnprocessable()->assertJsonValidationErrors('type');

        $list = $this->withToken($read)->getJson('/api/v1/person-fields')->assertOk()->json('data');
        $this->assertSame(['Member number', 'Badge', 'Duties'], array_column($list, 'name'));
        $this->assertSame([true, false, true], array_column($list, 'visible'), 'the badge needs health:read');
        $this->assertSame("{{ recipient.fields.member_number|default('') }}", $list[0]['placeholder']);

        $this->withToken($admin)->patchJson('/api/v1/person-fields/Member number', ['next_number' => 100, 'name' => 'Member no.'])->assertOk()->assertJsonPath('data.next_number', 100);
        $this->withToken($admin)->patchJson("/api/v1/person-fields/{$id}", ['type' => 'text'])->assertOk(); // no values yet
        $this->withToken($admin)->patchJson('/api/v1/person-fields/unknown', ['name' => 'x'])->assertNotFound();
    }

    public function test_values_need_the_scope_of_the_area_and_are_checked(): void
    {
        $spirit = PersonField::query()->create(['name' => 'Spirit name', 'type' => 'text']);
        $badge = PersonField::query()->create(['name' => 'Badge', 'type' => 'date', 'view_area' => 'health']);
        $duties = PersonField::query()->create(['name' => 'Duties', 'type' => 'choice', 'multiple' => true, 'choices' => ['Kitchen', 'Tents']]);
        $person = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Ash']);
        $people = $this->token(['people:read', 'people:write']);
        $health = $this->token(['people:read', 'people:write', 'health:read', 'health:write']);

        $this->withToken($this->token(['people:read']))->patchJson("/api/v1/people/{$person->public_id}/fields", ['values' => ['Spirit name' => 'Owl']])->assertForbidden();
        $this->withToken($people)->patchJson("/api/v1/people/{$person->public_id}/fields", ['values' => ['Spirit name' => 'Owl', 'Badge' => '2027-06-30']])->assertForbidden();
        $this->assertSame(0, PersonFieldValue::query()->count(), 'nothing stored when one field is not allowed');

        $this->withToken($people)->patchJson("/api/v1/people/{$person->public_id}/fields", ['values' => [$spirit->id => 'Owl', 'duties' => ['Tents', 'kitchen']]])->assertOk()
            ->assertJsonPath('data.0.value', 'Owl')->assertJsonPath('data.1.value', [self::chosen($duties, 'Kitchen') + ['label' => 'Kitchen'], self::chosen($duties, 'Tents') + ['label' => 'Tents']])->assertJsonPath('data.1.text', 'Kitchen; Tents')->assertJsonCount(2, 'data');
        $this->withToken($people)->patchJson("/api/v1/people/{$person->public_id}/fields", ['values' => ['Duties' => ['Cooking']]])->assertUnprocessable()->assertJsonValidationErrors('values.Duties');
        $this->withToken($people)->patchJson("/api/v1/people/{$person->public_id}/fields", ['values' => ['Nope' => 1]])->assertUnprocessable()->assertJsonValidationErrors('values.Nope');
        $this->withToken($health)->patchJson("/api/v1/people/{$person->public_id}/fields", ['values' => ['Badge' => '2027-06-30']])->assertOk()->assertJsonCount(3, 'data');

        $this->withToken($people)->getJson("/api/v1/people/{$person->public_id}/fields")->assertOk()->assertJsonCount(2, 'data');
        $this->withToken($health)->getJson("/api/v1/people/{$person->public_id}/fields")->assertOk()->assertJsonPath('data.1.value', '2027-06-30');
        $fields = $this->withToken($people)->getJson("/api/v1/people/{$person->public_id}")->assertOk()->json('data.fields');
        $this->assertSame(['Spirit name', 'Duties'], array_column($fields, 'name'), 'get_person has the fields the token may see');

        // Required fields cannot be emptied; null empties the others.
        $spirit->forceFill(['required' => true])->save();
        $this->withToken($people)->patchJson("/api/v1/people/{$person->public_id}/fields", ['values' => ['Spirit name' => null]])->assertUnprocessable();
        $this->withToken($people)->patchJson("/api/v1/people/{$person->public_id}/fields", ['values' => ['Duties' => null]])->assertOk();
        $this->assertArrayNotHasKey($duties->id, app(PersonFields::class)->values($person));
        $this->assertSame($badge->id, PersonFieldValue::query()->where('person_id', $person->id)->where('person_field_id', $badge->id)->value('person_field_id'));
    }

    /** POST /people (and create_person) takes custom fields and the country as PATCH does; a membership brings no fee. */
    public function test_creating_a_person_takes_custom_fields_and_the_country(): void
    {
        PersonField::query()->create(['name' => 'Spirit name', 'type' => 'text']);
        PersonField::query()->create(['name' => 'Badge', 'type' => 'date', 'view_area' => 'health']);
        PersonField::query()->create(['name' => 'Duties', 'type' => 'choice', 'multiple' => true, 'choices' => ['Kitchen', 'Tents']]);
        $people = $this->token(['people:read', 'people:write']);

        $created = $this->withToken($people)->postJson('/api/v1/people', ['first_name' => 'Kim', 'last_name' => 'Ash', 'country' => 'at',
            'fields' => ['Spirit name' => 'Owl', 'Duties' => ['Tents']]])->assertCreated();
        $kim = Person::query()->where('public_id', $created->json('data.id'))->sole();
        $this->assertSame('AT', $kim->country);
        $this->withToken($people)->getJson("/api/v1/people/{$kim->public_id}/fields")->assertOk()
            ->assertJsonPath('data.0.value', 'Owl')->assertJsonPath('data.1.value.0.label', 'Tents')->assertJsonCount(1, 'data.1.value');

        // Checked as PATCH checks them: nothing is created for a wrong field, value, right or country.
        $before = Person::query()->count();
        $this->withToken($people)->postJson('/api/v1/people', ['first_name' => 'Sam', 'last_name' => 'Ash', 'fields' => ['Nope' => 'x']])->assertUnprocessable();
        $this->withToken($people)->postJson('/api/v1/people', ['first_name' => 'Sam', 'last_name' => 'Ash', 'fields' => ['Duties' => ['Cooking']]])->assertUnprocessable();
        $this->withToken($people)->postJson('/api/v1/people', ['first_name' => 'Sam', 'last_name' => 'Ash', 'fields' => ['Badge' => '2027-06-30']])->assertUnprocessable();
        $this->withToken($people)->postJson('/api/v1/people', ['first_name' => 'Sam', 'last_name' => 'Ash', 'country' => 'Austria'])->assertUnprocessable()->assertJsonValidationErrors('country');
        $this->assertSame($before, Person::query()->count());

        // MCP passes the same through.
        Settings::set('ai_processing', 'non_confidential');
        $answer = $this->tool($this->token(['people:read', 'people:write'], true), 'create_person', ['first_name' => 'Robin', 'last_name' => 'Ash', 'country' => 'DE', 'fields' => ['Spirit name' => 'Fox']]);
        $robin = Person::query()->where('first_name', 'Robin')->sole();
        $this->assertSame('DE', $robin->country);
        $this->assertSame('Fox', data_get($answer, 'data.fields.0.value'));
    }

    public function test_the_list_of_people_filters_by_a_field(): void
    {
        $aid = PersonField::query()->create(['name' => 'First aid until', 'type' => 'date']);
        $rank = PersonField::query()->create(['name' => 'Rank', 'type' => 'choice', 'choices' => ['Private', 'Corporal']]);
        PersonField::query()->create(['name' => 'Swimmer', 'type' => 'text', 'view_area' => 'health']);
        $ann = Person::factory()->create(['last_name' => 'Ash']);
        $ben = Person::factory()->create(['last_name' => 'Birch']);
        app(PersonFields::class)->setMany($ann, [$aid->id => '2027-03-01', $rank->id => 'Private']);
        app(PersonFields::class)->setMany($ben, [$aid->id => '2028-03-01', $rank->id => 'Corporal']);
        $token = $this->token(['people:read']);

        $this->assertSame(['Ash'], array_column($this->withToken($token)->getJson('/api/v1/people?field=First aid until&field_to=2027-12-31')->assertOk()->json('data'), 'last_name'));
        $this->assertSame(['Birch'], array_column($this->withToken($token)->getJson('/api/v1/people?field='.$rank->id.'&field_value=corporal')->assertOk()->json('data'), 'last_name'));
        $this->withToken($token)->getJson('/api/v1/people?field=Rank&field_value=General')->assertUnprocessable();
        $this->withToken($token)->getJson('/api/v1/people?field=Nope&field_value=1')->assertUnprocessable();
        $this->withToken($token)->getJson('/api/v1/people?field=Swimmer&field_value=yes')->assertForbidden();

        // A field that is switched off is gone everywhere, also in the API: no filter, no values.
        $rank->update(['active' => false]);
        $this->withToken($token)->getJson('/api/v1/people?field='.$rank->id.'&field_value=corporal')->assertUnprocessable();
        $this->withToken($this->token(['people:read', 'people:write']))->patchJson("/api/v1/people/{$ann->public_id}/fields", ['values' => [$rank->id => 'Corporal']])->assertUnprocessable();
        $this->assertSame(self::chosen($rank, 'Private'), app(PersonFields::class)->values($ann)[$rank->id] ?? null);
    }

    public function test_numbers_and_deleting_a_field(): void
    {
        $number = PersonField::query()->create(['name' => 'Member number', 'type' => 'auto_number', 'auto_assign' => 'manual', 'number_format' => 'M{number}']);
        $ann = Person::factory()->create();
        $ben = Person::factory()->create();
        $write = $this->token(['people:read', 'people:write']);

        $this->withToken($this->token(['people:read']))->postJson("/api/v1/person-fields/{$number->id}/numbers")->assertForbidden();
        $this->withToken($write)->postJson("/api/v1/person-fields/{$number->id}/numbers", ['people' => [$ann->public_id]])->assertOk()->assertJsonPath('data.assigned', 1);
        $this->assertSame('M1', app(PersonFields::class)->values($ann)[$number->id] ?? null);
        $this->withToken($write)->postJson('/api/v1/person-fields/Member number/numbers')->assertOk()->assertJsonPath('data.assigned', 2)->assertJsonPath('data.next_number', 4);
        $this->assertSame('M2', app(PersonFields::class)->values($this->user)[$number->id] ?? null, 'in the order people were added');
        $this->assertSame('M3', app(PersonFields::class)->values($ben)[$number->id] ?? null);

        $settings = $this->token(['settings:write']);
        $this->withToken($settings)->deleteJson("/api/v1/person-fields/{$number->id}")->assertStatus(409)->assertJsonPath('people', 3);
        $this->assertTrue($number->exists());
        $this->withToken($settings)->deleteJson("/api/v1/person-fields/{$number->id}", ['confirm' => true])->assertOk()->assertJsonPath('data.values_of_people', 3);
        $this->assertSame(0, PersonFieldValue::query()->count());
        $this->assertNull(PersonField::query()->find($number->id));
    }

    public function test_mcp_tools_for_custom_fields(): void
    {
        Settings::set('ai_processing', 'non_confidential');
        $token = $this->token(['people:read', 'people:write', 'settings:write', 'health:read', 'health:write'], true);
        $created = $this->tool($token, 'create_person_field', ['name' => 'Spirit name', 'type' => 'text']);
        $this->tool($token, 'create_person_field', ['name' => 'Badge', 'type' => 'date', 'view_area' => 'health']);
        $this->tool($token, 'create_person_field', ['name' => 'Member number', 'type' => 'auto_number', 'auto_assign' => 'manual']);
        $this->assertCount(3, $this->tool($token, 'list_person_fields')['data'] ?? []);
        $this->tool($token, 'update_person_field', ['field' => 'Spirit name', 'help' => 'As used at the camp fire']);
        $this->assertSame('As used at the camp fire', PersonField::query()->whereKey($created['data']['id'])->value('help'));

        $person = Person::factory()->create(['last_name' => 'Ash']);
        $this->tool($token, 'set_person_field_values', ['id' => $person->public_id, 'values' => ['Spirit name' => 'Owl']]);
        $this->assertSame('Owl', $this->tool($token, 'get_person_field_values', ['id' => $person->public_id])['data'][0]['value'] ?? null);
        $this->assertSame(['Ash'], array_column($this->tool($token, 'search_people', ['field' => 'Spirit name', 'field_value' => 'owl'])['data'] ?? [], 'last_name'));
        $this->assertSame(2, $this->tool($token, 'assign_person_numbers', ['field' => 'Member number'])['data']['assigned'] ?? null);

        // A field of the area "health" is health data: via MCP only when the organisation allows all data.
        $this->assertTrue((bool) $this->mcp($token, 'set_person_field_values', ['id' => $person->public_id, 'values' => ['Badge' => '2027-06-30']])->json('result.isError'));
        $this->assertCount(2, $this->tool($token, 'get_person_field_values', ['id' => $person->public_id])['data'] ?? []);
        Settings::set('ai_processing', 'all');
        $this->tool($token, 'set_person_field_values', ['id' => $person->public_id, 'values' => ['Badge' => '2027-06-30']]);

        $refused = $this->mcp($token, 'delete_person_field', ['field' => 'Spirit name']);
        $this->assertTrue((bool) $refused->json('result.isError'));
        $this->assertStringContainsString('confirm', (string) $refused->json('result.content.0.text'));
        $this->tool($token, 'delete_person_field', ['field' => 'Spirit name', 'confirm' => true]);
        $this->assertCount(2, $this->tool($token, 'list_person_fields')['data'] ?? []);
    }
}
