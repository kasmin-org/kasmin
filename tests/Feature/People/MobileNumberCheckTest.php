<?php

namespace Tests\Feature\People;

use App\Filament\Resources\People\Pages\EditPerson;
use App\Http\Controllers\PublicFormController;
use App\Models\ApiToken;
use App\Models\Event;
use App\Models\Person;
use App\Models\Role;
use App\Support\Import\PeopleImporter;
use App\Support\Install\Defaults;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * A mobile number is checked the same everywhere it is typed in, on the trimmed value – digits, spaces and
 * / ( ) - . , a + only at the beginning, at most 40 characters (PhoneNumber): the form of the administration (before: any text), the portal, public forms,
 * REST (also the numbers of legal guardians), MCP (REST) and the import.
 */
class MobileNumberCheckTest extends TestCase
{
    use RefreshDatabase;

    private Person $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $person = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Admin']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($person->id, 'alex@example.org');
    }

    public function test_every_way_in_refuses_other_characters(): void
    {
        $person = Person::factory()->create();
        // The form of the administration.
        $this->actingAs($this->admin);
        Livewire::test(EditPerson::class, ['record' => $person->getRouteKey()])->set('data.mobile', '0664 123 (Kim)')->call('save')->assertHasFormErrors(['mobile']);
        Livewire::test(EditPerson::class, ['record' => $person->getRouteKey()])->set('data.mobile', ' +43 664 123 ')->call('save')->assertHasNoFormErrors();
        $this->assertSame('+43 664 123', $person->fresh()?->mobile);

        // REST (MCP passes it through): the person and the legal guardians of a new one.
        $token = ApiToken::issue($this->admin, 'test', ['people:read', 'people:write'])['plain'];
        $this->withToken($token)->patchJson('/api/v1/people/'.$person->public_id, ['mobile' => 'call me'])->assertUnprocessable()->assertJsonValidationErrors('mobile');
        $this->withToken($token)->postJson('/api/v1/people', ['first_name' => 'Kim', 'last_name' => 'Ash', 'guardian1_first_name' => 'Sam', 'guardian1_mobile' => 'ask Sam'])
            ->assertUnprocessable()->assertJsonValidationErrors('guardian1_mobile');

        // Public forms.
        try {
            app(PublicFormController::class)->data(Request::create('/', 'POST', ['first_name' => 'Kim', 'last_name' => 'Ash', 'phone' => 'mobile: 0664', 'privacy' => '1']), null, false, false);
            $this->fail('a public form took the number');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('phone', $e->errors());
        }

    }

    /** The import says it before and after, and takes the person all the same: only the number is left out. */
    public function test_the_import_says_a_number_that_is_none_and_keeps_the_row(): void
    {
        $this->actingAs($this->admin);
        $rows = [['first_name' => 'Kim', 'last_name' => 'Ash', 'mobile' => '0664 (Kim)'], ['first_name' => 'Robin', 'last_name' => 'Ash', 'mobile' => '0664 1'],
            ['first_name' => 'Lou', 'last_name' => 'Ash', 'guardian1_first_name' => 'Sam', 'guardian1_mobile' => 'ask Sam', 'guardian2_first_name' => 'Alex', 'guardian2_mobile' => 'evenings']];
        $plan = app(PeopleImporter::class)->plan($rows, 'test');
        $this->assertSame(['create', 'create', 'create'], array_column($plan['rows'], 'action'));
        $this->assertStringContainsString('"0664 (Kim)"', implode(' ', $plan['rows'][0]['messages']));
        $this->assertSame([], $plan['rows'][1]['messages']);
        $this->assertStringContainsString('"ask Sam"', implode(' ', $plan['rows'][2]['messages']));

        $batch = app(PeopleImporter::class)->import($rows, 'test');
        $this->assertSame(['Kim' => null, 'Robin' => '0664 1', 'Sam' => null], Person::query()->whereIn('first_name', ['Kim', 'Robin', 'Sam'])->orderBy('first_name')->get()->mapWithKeys(fn (Person $p): array => [$p->first_name => $p->mobile])->all());
        $this->assertStringContainsString('evenings', (string) json_encode(data_get($batch->fresh()?->stats, 'errors.1.messages'), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /** What was stored before the rule is no reason to refuse the rest; REST answers 422 only for a new number. */
    public function test_rest_leaves_a_stored_number_alone(): void
    {
        $person = Person::factory()->create();
        $person->contactPoints()->create(['type' => 'phone', 'value' => '0664 123, evenings']);
        $event = Event::query()->create(['title' => 'Camp', 'starts_at' => '2027-07-05 09:00', 'ends_at' => '2027-07-12 18:00', 'status' => 'draft', 'contact_phone' => 'office 12', 'contact_email' => 'camp@intranet']);
        $person->emergencyContacts()->create(['name' => 'Oma', 'phone' => 'abends 1', 'sort' => 1]);
        $token = ApiToken::issue($this->admin, 'test', ['people:read', 'people:write', 'health:read', 'health:write', 'events:read', 'events:write'])['plain'];
        $this->withToken($token)->patchJson('/api/v1/people/'.$person->public_id, ['mobile' => '0664 123, evenings', 'city' => 'Graz'])->assertOk();
        $this->withToken($token)->patchJson('/api/v1/people/'.$person->public_id, ['mobile' => '0664 123, mornings'])->assertJsonValidationErrors('mobile');
        $this->withToken($token)->patchJson('/api/v1/events/'.$event->public_id, ['title' => 'Holiday camp', 'contact_phone' => 'office 12', 'contact_email' => 'camp@intranet'])->assertOk();
        $this->withToken($token)->patchJson('/api/v1/events/'.$event->public_id, ['contact_phone' => 'office 13', 'contact_email' => 'info@intranet'])->assertJsonValidationErrors(['contact_phone', 'contact_email']);
        $url = '/api/v1/people/'.$person->public_id.'/emergency-contacts';
        $this->withToken($token)->putJson($url, ['contacts' => [['name' => 'Grandma', 'phone' => 'abends 1']]])->assertOk();
        $this->withToken($token)->putJson($url, ['contacts' => [['name' => 'Grandma', 'phone' => 'call her']]])->assertJsonValidationErrors('contacts.0.phone');
    }
}
