<?php

namespace Tests\Feature\People;

use App\Filament\Resources\People\Pages\EditPerson;
use App\Http\Controllers\PublicFormController;
use App\Models\ApiToken;
use App\Models\Event;
use App\Models\Person;
use App\Models\Role;
use App\Support\Finance\BicCode;
use App\Support\Finance\Iban;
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

    /** The import never loses a number, a person or an emergency contact: what is no clean number is kept as it is, named in the row and counted. */
    public function test_the_import_keeps_a_number_that_is_none_and_says_so(): void
    {
        $this->actingAs($this->admin);
        $long = '0664 123, only in the evenings and never on Sundays';
        $rows = [['first_name' => 'Kim', 'last_name' => 'Ash', 'mobile' => '0664 – (Kim)'], ['first_name' => 'Robin', 'last_name' => 'Ash', 'mobile' => "(+43)\u{a0}664\u{202f}1–2"],
            ['first_name' => 'Lou', 'last_name' => 'Ash', 'guardian1_first_name' => 'Sam', 'guardian1_mobile' => 'ask Sam', 'guardian2_first_name' => 'Alex', 'guardian2_mobile' => $long],
            ['first_name' => 'Jo', 'last_name' => 'Elm', 'guardian1_first_name' => 'Pat', 'guardian1_mobile' => '1', 'guardian2_first_name' => 'Max', 'guardian2_mobile' => '(+43) 664 77']];
        $plan = app(PeopleImporter::class)->plan($rows, 'test');
        $this->assertSame(['create' => 4, 'update' => 0, 'error' => 0, 'hints' => 2], $plan['summary']);
        $this->assertStringContainsString('"0664 – (Kim)"', implode(' ', $plan['rows'][0]['messages']));
        $this->assertSame([[], []], [$plan['rows'][1]['messages'], $plan['rows'][3]['messages']]);
        $this->assertStringContainsString('"ask Sam"', implode(' ', $plan['rows'][2]['messages']));

        $stats = app(PeopleImporter::class)->import($rows, 'test')->fresh()?->stats;
        $this->assertSame([2, 0], [data_get($stats, 'hints'), data_get($stats, 'skipped')]);
        $this->assertStringContainsString($long, (string) json_encode(data_get($stats, 'errors.1.messages')));
        $mobile = fn (string $name): ?string => Person::query()->where('first_name', $name)->sole()->mobile;
        $this->assertSame(['0664 – (Kim)', '(+43) 664 1-2', 'ask Sam'], [$mobile('Kim'), $mobile('Robin'), $mobile('Sam')]);
        $contact = fn (string $child): array => Person::query()->where('first_name', $child)->sole()->emergencyContacts()->sole()->only(['name', 'phone', 'note']);
        $this->assertSame(['name' => 'Alex Ash', 'phone' => mb_substr($long, 0, 40), 'note' => $long], $contact('Lou'));
        $this->assertSame(['name' => 'Max Elm', 'phone' => '(+43) 664 77', 'note' => null], $contact('Jo'));

        // Again, with a worse number for somebody who has a good one meanwhile: the good one stays, and the row says so.
        $kim = Person::query()->where('first_name', 'Kim')->sole();
        $kim->fill(['mobile' => '0664 5'])->save();
        $again = [['source_id' => '7'] + $rows[1], ['mobile' => 'call me'] + $rows[1]];
        app(PeopleImporter::class)->import([$again[0]], 'again');
        $batch = app(PeopleImporter::class)->import([['source_id' => '7'] + $again[1]], 'again');
        $this->assertSame(1, data_get($batch->fresh()?->stats, 'hints'));
        $this->assertStringContainsString('keeps the number (+43) 664 1-2', (string) json_encode($batch->fresh()?->stats));
        $this->assertSame(0, Person::query()->whereHas('contactPoints', fn ($query) => $query->where('value', 'call me'))->count());
    }

    /** Copied from contacts or Word: signs that look the same are read and stored as the ordinary ones, on every way in. */
    public function test_a_copied_number_is_stored_with_ordinary_signs(): void
    {
        $copied = "\u{202a}+43\u{a0}664\u{202f}123\u{2013}45\u{202c}";
        $clean = '+43 664 123-45';
        $person = Person::factory()->create();
        $event = Event::query()->create(['title' => 'Camp', 'starts_at' => '2027-07-05 09:00', 'ends_at' => '2027-07-12 18:00', 'status' => 'draft']);
        $this->actingAs($this->admin);
        Livewire::test(EditPerson::class, ['record' => $person->getRouteKey()])->set('data.mobile', $copied)->call('save')->assertHasNoFormErrors();
        $this->assertSame($clean, $person->refresh()->mobile);
        $token = ApiToken::issue($this->admin, 'test', ['people:read', 'people:write', 'health:read', 'health:write', 'events:read', 'events:write'])['plain'];
        $this->withToken($token)->patchJson('/api/v1/people/'.$person->public_id, ['mobile' => '(+43) 664'."\u{a0}".'9'])->assertOk();
        $this->withToken($token)->patchJson('/api/v1/events/'.$event->public_id, ['contact_phone' => $copied])->assertOk();
        $this->withToken($token)->putJson('/api/v1/people/'.$person->public_id.'/emergency-contacts', ['contacts' => [['name' => 'Oma', 'phone' => $copied]]])->assertOk();
        $this->assertSame(['(+43) 664 9', $clean, $clean], [$person->refresh()->mobile, $event->refresh()->contact_phone, $person->emergencyContacts()->sole()->phone]);
        // What breaks the rule stays as somebody wrote it, also when the record is saved again.
        $contact = $person->emergencyContacts()->create(['name' => 'Opa', 'phone' => '0664 – abends', 'sort' => 2]);
        $contact->update(['note' => 'x', 'phone' => '0664 – abends']);
        $this->assertSame('0664 – abends', $contact->refresh()->phone);

        $this->assertSame(['AT611904300234573201', 'GIBAATWWXXX'], [Iban::normalise("AT61\u{a0}1904 3002\u{202f}3457 3201\u{200e}"), BicCode::normalise("gibaatww\u{a0}xxx")]);
        $this->withToken(ApiToken::issue($this->admin, 'money', ['finance:read', 'finance:write'])['plain'])
            ->postJson('/api/v1/organisations', ['name' => 'Publisher', 'is_supplier' => true, 'iban' => "AT61\u{a0}1904\u{a0}3002\u{a0}3457\u{a0}3201", 'bic' => "GIBAATWW\u{a0}XXX"])->assertCreated()->assertJsonPath('data.bic', 'GIBAATWWXXX');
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
