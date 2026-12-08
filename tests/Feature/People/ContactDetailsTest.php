<?php

namespace Tests\Feature\People;

use App\Filament\Resources\People\Pages\CreatePerson;
use App\Filament\Resources\People\Pages\EditPerson;
use App\Models\ApiToken;
use App\Models\Event;
use App\Models\Person;
use App\Models\Role;
use App\Support\Auth\Logins;
use App\Support\Countries;
use App\Support\Import\PeopleImporter;
use App\Support\Install\Defaults;
use App\Support\Mail\Composer;
use App\Support\People\Duplicates;
use App\Support\Settings;
use App\Support\System\UpgradeReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/**
 * N3 (decision 200B): every person has exactly one e-mail address and one mobile number, for the login, information and
 * invoices (the update of older data: OneEmailPerPersonMigrationTest). And the country of an address is a valid ISO 3166-1
 * code everywhere ("AT – Austria").
 */
class ContactDetailsTest extends TestCase
{
    use RefreshDatabase;

    private const string COUNTRIES = 'migrations/2028_04_10_000100_normalise_countries.php';

    private Person $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $person = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin', 'birth_date' => '1980-01-01']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($person, 'ada@example.org', young: false);
    }

    private function migrate(string $file): void
    {
        $migration = require database_path($file);
        $this->assertTrue(is_object($migration) && method_exists($migration, 'up'));
        $migration->up();
    }

    public function test_one_address_and_one_number_in_the_admin_interface(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(CreatePerson::class)
            ->fillForm(['first_name' => 'Robin', 'last_name' => 'Oak', 'email' => ' Robin@Example.org ', 'mobile' => '+43 660 1', 'country' => 'AT', 'notes' => 'Prefers calls'])
            ->assertFormSet(['postal_mail' => false]) // "by post" follows the address of a new person
            ->call('create')->assertHasNoFormErrors();
        $robin = Person::query()->where('first_name', 'Robin')->sole();
        $this->assertSame(['robin@example.org', '+43 660 1', 'AT', 'Prefers calls'], [$robin->email, $robin->mobile, $robin->country, $robin->notes]);
        $this->assertTrue(Logins::find('robin@example.org')?->is($robin), 'the address is the login');

        // Another person's address is refused at the field; a new one replaces the old one.
        Livewire::test(EditPerson::class, ['record' => $robin->getRouteKey()])
            ->assertSet('data.email', 'robin@example.org')->assertSet('data.mobile', '+43 660 1')
            ->set('data.email', 'ada@example.org')->call('save')->assertHasFormErrors(['email']);
        Livewire::test(EditPerson::class, ['record' => $robin->getRouteKey()])
            ->set('data.email', 'robin.oak@example.org')->set('data.mobile', '')->call('save')->assertHasNoFormErrors();
        $this->assertSame(['robin.oak@example.org'], $robin->contactPoints()->pluck('value')->all());
        $this->get('/admin/people/'.$robin->id)->assertOk()->assertSee('robin.oak@example.org')->assertSee('Prefers calls');
    }

    public function test_mails_go_to_the_one_address(): void
    {
        $robin = Person::factory()->create(['first_name' => 'Robin', 'last_name' => 'Oak', 'birth_date' => '1985-01-01']);
        $robin->fill(['email' => 'robin@example.org'])->save();
        $event = Event::query()->create(['title' => 'Camp', 'starts_at' => '2027-07-01 10:00', 'ends_at' => '2027-07-08 16:00', 'status' => 'open']);
        $this->assertSame('robin@example.org', app(Composer::class)->queue('event_information', $robin, ['event' => $event])?->to_address);
        $this->assertTrue($robin->mayLogIn());
    }

    public function test_rest_and_mcp_set_the_same_fields_and_check_the_country(): void
    {
        Settings::set('ai_processing', 'non_confidential');
        $token = ApiToken::issue($this->admin, 'assistant', ['people:read', 'people:write'], true)['plain'];
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Ash', 'birth_date' => '1990-01-01']);
        $lou = Person::factory()->create(['first_name' => 'Lou', 'last_name' => 'Ash', 'birth_date' => '1990-01-01']);
        $fields = ['email' => 'x@example.org', 'mobile' => '+43 1 2', 'country' => 'at', 'notes' => 'Note'];

        $this->withToken($token)->patchJson("/api/v1/people/{$kim->public_id}", ['email' => 'kim@example.org'] + $fields)->assertOk();
        $answer = $this->withToken($token)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'update_person', 'arguments' => ['id' => $lou->public_id, 'email' => 'lou@example.org'] + $fields]]);
        $this->assertFalse((bool) $answer->json('result.isError'), (string) json_encode($answer->json('result.content.0.text')));
        $get = fn (Person $p) => array_intersect_key((array) $this->withToken($token)->getJson("/api/v1/people/{$p->public_id}")->assertOk()->json('data'), array_flip(['mobile', 'notes', 'email_confirmed']));
        $this->assertSame($get($kim), $get($lou));
        $this->assertSame(['kim@example.org', 'AT', 'lou@example.org', 'AT'], [$kim->refresh()->email, $kim->country, $lou->refresh()->email, $lou->country]);

        $this->withToken($token)->patchJson("/api/v1/people/{$kim->public_id}", ['country' => 'XX'])->assertUnprocessable()->assertJsonValidationErrors('country')
            ->assertSee('ISO 3166-1');
        $this->withToken($token)->patchJson("/api/v1/people/{$kim->public_id}", ['country' => 'Austria'])->assertUnprocessable();
        $this->withToken($token)->patchJson("/api/v1/people/{$kim->public_id}", ['email' => 'lou@example.org'])->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->withToken($token)->postJson('/api/v1/people', ['first_name' => 'Ola', 'last_name' => 'Fir', 'country' => 'ZZ'])->assertUnprocessable();
        $this->withToken($token)->postJson('/api/v1/people', ['first_name' => 'Ola', 'last_name' => 'Fir', 'country' => 'ch', 'email' => 'ola@example.org', 'mobile' => '+41 1'])->assertCreated()
            ->assertJsonPath('data.address.country', 'CH')->assertJsonPath('data.email', 'ola@example.org')->assertJsonPath('data.mobile', '+41 1');
        $this->assertSame('AT', $kim->refresh()->country);
    }

    public function test_the_import_sets_the_one_address_and_checks_the_country(): void
    {
        $this->actingAs($this->admin);
        $confirmed = Person::factory()->create(['first_name' => 'Gil', 'last_name' => 'Oak', 'birth_date' => '1980-01-01']);
        self::loginAddress($confirmed, 'gil@example.org', young: false);
        $rows = [
            // "phone" is still read as mobile (columns before N3).
            ['first_name' => 'Pat', 'last_name' => 'Fir', 'email' => 'pat@example.org', 'phone' => '+43 1 5', 'country' => 'de', 'source_id' => 'p1'],
            ['first_name' => 'Ann', 'last_name' => 'Fir', 'email' => 'ada@example.org', 'source_id' => 'a1'],
            ['first_name' => 'Bea', 'last_name' => 'Fir', 'country' => 'Germany', 'source_id' => 'b1'],
        ];
        $plan = app(PeopleImporter::class)->plan($rows, 'test');
        $this->assertSame('error', $plan['rows'][2]['action']);
        $this->assertSame(['country "GERMANY" is not a country code (ISO 3166-1 alpha-2, two letters, e.g. AT)'], $plan['rows'][2]['messages']);
        app(PeopleImporter::class)->import($rows, 'test');
        $pat = Person::query()->where('first_name', 'Pat')->sole();
        $this->assertSame(['pat@example.org', '+43 1 5', 'DE'], [$pat->email, $pat->mobile, $pat->country]);
        $this->assertNull(Person::query()->where('first_name', 'Ann')->sole()->email, 'the address of another person is not stored');
        $this->assertFalse(Person::query()->where('first_name', 'Bea')->exists());

        // Again with other values: an address not confirmed yet is replaced, a confirmed one stays (the person changes it).
        $again = app(PeopleImporter::class)->plan([
            ['first_name' => 'Pat', 'last_name' => 'Fir', 'email' => 'pat.fir@example.org', 'mobile' => '+43 1 6', 'source_id' => 'p1'],
            ['first_name' => 'Gil', 'last_name' => 'Oak', 'email' => 'gil.new@example.org'],
        ], 'test');
        $this->assertSame([], $again['rows'][0]['messages']);
        app(PeopleImporter::class)->import([['first_name' => 'Pat', 'last_name' => 'Fir', 'email' => 'pat.fir@example.org', 'mobile' => '+43 1 6', 'source_id' => 'p1']], 'test');
        $this->assertSame(['pat.fir@example.org', '+43 1 6'], [$pat->refresh()->email, $pat->mobile]);
        $this->assertSame(1, $pat->contactPoints()->where('type', 'email')->count());
        $this->assertSame('gil@example.org', $confirmed->refresh()->email);
    }

    public function test_merging_keeps_one_address_chosen_by_the_administration(): void
    {
        $this->actingAs($this->admin);
        $keep = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Ash', 'birth_date' => '1990-01-01']);
        $keep->fill(['email' => 'kim@example.org', 'mobile' => '+43 1 1'])->save();
        $double = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Ash', 'birth_date' => '1990-01-01']);
        $double->fill(['email' => 'kim.ash@example.org', 'mobile' => '+43 1 2'])->save();

        app(Duplicates::class)->merge($keep, $double, ['email' => 'kim.ash@example.org']);
        $keep->refresh();
        $this->assertSame(['kim.ash@example.org', '+43 1 1'], [$keep->email, $keep->mobile]);
        $this->assertNull($keep->contactPoints()->where('type', 'email')->value('verified_at'), 'not confirmed by the merge');
        $this->assertStringContainsString('kim@example.org', (string) $keep->notes);
        $this->assertStringContainsString('+43 1 2', (string) $keep->notes);

        // A confirmed address of the kept person is not replaced by a merge.
        self::loginAddress($keep, 'kim.ash@example.org');
        $third = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Ash', 'birth_date' => '1990-01-01']);
        $third->fill(['email' => 'other@example.org'])->save();
        $this->expectException(RuntimeException::class);
        app(Duplicates::class)->merge($keep, $third, ['email' => 'other@example.org']);
    }

    public function test_countries_are_valid_codes_with_their_names_in_both_languages(): void
    {
        $this->assertSame('AT – Austria', Countries::options('en')['AT']);
        $this->assertSame('AT – Österreich', Countries::options('de')['AT']);
        $this->assertSame('CH – Schweiz', Countries::label('CH', 'de'));
        $this->assertGreaterThan(240, count(Countries::codes()));
        $this->assertSame(Countries::codes(), array_keys(Countries::options('de')), 'every country in both languages, sorted by the code');
        $this->assertFalse(Countries::valid('XX'));
        $this->assertFalse(Countries::valid('at'), 'stored in capitals');
        $this->assertSame('AT', Countries::normalise(' at '));

        // The admin interface: a searchable choice; the portal and the public forms: a list of the same codes.
        $this->actingAs($this->admin);
        $robin = Person::factory()->create(['first_name' => 'Robin', 'last_name' => 'Oak', 'birth_date' => '1985-01-01']);
        Livewire::test(EditPerson::class, ['record' => $robin->getRouteKey()])->set('data.country', 'XX')->call('save')->assertHasFormErrors(['country']);
        Livewire::test(EditPerson::class, ['record' => $robin->getRouteKey()])->set('data.country', 'CH')->call('save')->assertHasNoFormErrors();
        $this->assertSame('CH', $robin->refresh()->country);
        $guardian = self::loginAddress(Person::factory()->create(['first_name' => 'Gil', 'last_name' => 'Oak', 'birth_date' => '1980-01-01']), 'gil@example.org', young: false);
        $this->actingAs($guardian)->get('/portal/profile')->assertOk()->assertSeeHtml('<option value="AT"')->assertSee('AT – Austria');
        $this->post('/portal/profile/address', ['street' => 'Lane 1', 'postal_code' => '1010', 'city' => 'Vienna', 'country' => 'XX'])->assertSessionHasErrors('country');
        $this->post('/portal/profile/address', ['street' => 'Lane 1', 'postal_code' => '1010', 'city' => 'Vienna', 'country' => 'de'])->assertSessionHasNoErrors();
        $this->assertSame('DE', $guardian->refresh()->country);
    }

    public function test_the_update_writes_countries_in_capitals_and_reports_invalid_ones(): void
    {
        UpgradeReport::pull();
        $a = Person::factory()->create(['first_name' => 'Ann', 'last_name' => 'Ash']);
        $b = Person::factory()->create(['first_name' => 'Ben', 'last_name' => 'Ash']);
        $c = Person::factory()->create(['first_name' => 'Cleo', 'last_name' => 'Ash']);
        DB::table('people')->where('id', $a->id)->update(['country' => 'at']);
        DB::table('people')->where('id', $b->id)->update(['country' => 'XX']);
        DB::table('people')->where('id', $c->id)->update(['country' => '']);

        $this->migrate(self::COUNTRIES);

        $this->assertSame(['AT', 'XX', null], [$a->refresh()->country, $b->refresh()->country, $c->refresh()->country], 'an invalid value is kept, not deleted');
        $report = UpgradeReport::pull();
        $this->assertCount(2, $report);
        $this->assertStringContainsString('2 stored values', $report[0]);
        $this->assertStringContainsString('Ben Ash (#'.$b->id.'): XX', $report[1]);
        $this->migrate(self::COUNTRIES);
        $stored = DB::table('system_meta')->where('key', 'upgrade_report')->value('value');
        $this->assertSame(['countries_invalid'], array_column((array) json_decode(is_string($stored) ? $stored : '', true), 'key'), 'only the invalid one is reported again');
    }
}
