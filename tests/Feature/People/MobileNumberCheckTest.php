<?php

namespace Tests\Feature\People;

use App\Filament\Resources\People\Pages\EditPerson;
use App\Http\Controllers\PublicFormController;
use App\Models\ApiToken;
use App\Models\Person;
use App\Models\Role;
use App\Support\Import\PeopleImporter;
use App\Support\Install\Defaults;
use App\Support\People\ContactDetails;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * N7 (215A): a mobile number is checked the same everywhere it is typed in, on the trimmed value – digits, spaces and
 * + ( ) / . - only, at most 40 characters: the form of the administration (before: any text), the portal, public forms,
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

    public function test_the_one_check(): void
    {
        foreach (['+43 (0) 664/123.45-67', ' 0664 1234567 ', '', null, 6641234567] as $ok) {
            $this->assertTrue(ContactDetails::validMobile($ok), (string) json_encode($ok));
        }
        foreach (['0664 123 (Kim)', 'call me', '+43#1', str_repeat('1', 41), ['1']] as $bad) {
            $this->assertFalse(ContactDetails::validMobile($bad), (string) json_encode($bad));
        }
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

        // The import: the row is refused, as with an e-mail address that is none.
        $plan = app(PeopleImporter::class)->plan([['first_name' => 'Kim', 'last_name' => 'Ash', 'mobile' => '0664 (Kim)'], ['first_name' => 'Robin', 'last_name' => 'Ash', 'mobile' => '0664 1']], 'test', 'en');
        $this->assertSame(['error', 'create'], array_column($plan['rows'], 'action'));
    }
}
