<?php

namespace Tests\Feature\System;

use App\Filament\Resources\People\Pages\EditPerson;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\OutgoingPayment;
use App\Models\Payment;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\PublicForm;
use App\Models\PublicSubmission;
use App\Models\Role;
use App\Support\Accounting\Periods;
use App\Support\Finance\Payments;
use App\Support\Import\PeopleImporter;
use App\Support\Input\TrimInput;
use App\Support\Install\Defaults;
use App\Support\People\PersonFields;
use App\Support\Privacy\Privacy;
use App\Support\Settings;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Package 07: spaces, line breaks and invisible characters at the beginning and end of what people enter are removed on every
 * way in – the admin interface (where Livewire skips TrimStrings), the portal, public forms, REST, MCP, the people import, the
 * bank import and the own fields of people. Text inside a value stays; secrets are never changed.
 */
class TrimInputTest extends TestCase
{
    use RefreshDatabase;

    /** A no-break space, a zero-width space and the byte order mark: PHP's trim() keeps them, a spreadsheet brings them. */
    private const string NBSP = "\u{00A0}";

    private Person $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        $person = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin', 'locale' => 'en', 'birth_date' => '1980-01-01']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($person, 'ada@example.org', young: false);
    }

    public function test_the_admin_interface_trims_what_it_saves_but_not_while_typing(): void
    {
        $field = new PersonField;
        $field->fill(['name' => 'Spirit name', 'type' => 'text'])->save();
        $person = Person::factory()->create(['first_name' => 'Robin', 'last_name' => 'Example', 'birth_date' => '1985-01-01']);
        $point = $person->contactPoints()->create(['type' => 'email', 'value' => 'robin@example.org']);
        $person->contactPoints()->create(['type' => 'phone', 'value' => '+43 1']);

        $page = Livewire::actingAs($this->admin)->test(EditPerson::class, ['record' => $person->getRouteKey()])
            ->set('data.first_name', '  Robin'.self::NBSP)
            ->set('data.last_name', "Example\n")
            ->set('data.street', "\t Elm road 1 ")
            ->set('data.country', 'AT') // N3: a choice of the list of countries
            ->set('data.email', ' Robin.New@example.org ')
            ->set('data.mobile', "\t+43 664 2 ")
            ->set('data.person_fields.f'.$field->id, " Swift  Otter \u{200B}")
            ->assertSet('data.first_name', '  Robin'.self::NBSP); // what is typed stays as it is until it is saved
        $page->call('save')->assertHasNoFormErrors();

        $person->refresh();
        $this->assertSame(['Robin', 'Example', 'Elm road 1', 'AT'], [$person->first_name, $person->last_name, $person->street, $person->country]);
        $this->assertSame('robin.new@example.org', $point->fresh()?->value);
        $this->assertSame('+43 664 2', $person->mobile);
        $this->assertSame('Swift Otter', app(PersonFields::class)->values($person)[$field->id]);

        // Only spaces are no name: "required" sees the trimmed value.
        Livewire::actingAs($this->admin)->test(EditPerson::class, ['record' => $person->getRouteKey()])
            ->set('data.first_name', '   ')->call('save')->assertHasFormErrors(['first_name' => 'required']);
    }

    public function test_the_exceptions_of_the_admin_interface_are_declared_where_the_fields_are(): void
    {
        $this->assertTrue(TextInput::make('name')->isTrimmed());
        $this->assertTrue(Textarea::make('note')->isTrimmed());
        $this->assertTrue(TagsInput::make('choices')->isTrimmed());
        $this->assertFalse(TextInput::make('smtp_password')->password()->isTrimmed(), 'a password may end with a space');
        $this->assertFalse(TextInput::make('then')->trim(false)->isTrimmed(), 'a field says trim(false) where its spaces matter');

        // The texts of a condition in a mail template are put into a sentence: " and your sibling" keeps its space.
        $inserts = (string) file_get_contents(app_path('Filament/Resources/MailTemplates/TemplateInserts.php'));
        $this->assertMatchesRegularExpression("/Textarea::make\\('then'\\)[^\n]*->trim\\(false\\)/", $inserts);
        $this->assertMatchesRegularExpression("/Textarea::make\\('otherwise'\\)[^\n]*->trim\\(false\\)/", $inserts);
    }

    public function test_http_trims_every_field_except_secrets(): void
    {
        $request = Request::create('/', 'POST', ['name' => " Ada\n", 'passphrase' => ' secret ', 'smtp_password' => 'pw ', 'password' => ' pw', 'nested' => ['city' => ' Vienna ']]);
        $seen = [];
        app(TrimStrings::class)->handle($request, function (Request $request) use (&$seen): Response {
            $seen = $request->all();

            return response('');
        });
        $this->assertSame(['name' => 'Ada', 'passphrase' => ' secret ', 'smtp_password' => 'pw ', 'password' => ' pw', 'nested' => ['city' => 'Vienna']], $seen);
        foreach (TrimInput::HTTP_EXCEPT as $name) {
            $this->assertStringNotContainsString($name, (string) json_encode(Settings::DEFAULTS), 'a secret is not a plain setting');
        }
    }

    public function test_the_portal_trims_the_address_and_phones(): void
    {
        $this->actingAs($this->admin);
        $guardian = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Ash', 'locale' => 'en', 'birth_date' => '1985-01-01']);
        $guardian = self::loginAddress($guardian, 'alex@example.org', young: false);
        $this->actingAs($guardian)->get('/portal/profile')->assertOk();
        $this->post('/portal/profile/address', ['street' => " Lane 1\n", 'postal_code' => ' 1010', 'city' => 'Vienna '.self::NBSP, 'country' => ' at'])->assertSessionHasNoErrors();
        $this->post('/portal/profile/mobile', ['mobile' => ' +43 664 2 '])->assertSessionHasNoErrors();
        $guardian->refresh();
        $this->assertSame(['Lane 1', '1010', 'Vienna', 'AT'], [$guardian->street, $guardian->postal_code, $guardian->city, $guardian->country]);
        $this->assertSame(['+43 664 2'], $guardian->contactPoints()->where('type', 'phone')->pluck('value')->all());
    }

    public function test_a_public_form_trims_its_answers(): void
    {
        Mail::fake();
        Settings::set('newsletter_enabled', '1');
        PublicForm::query()->create(['slug' => 'news', 'kind' => 'newsletter', 'title' => ['en' => 'News'], 'active' => true]);
        $this->post('/f/news', ['first_name' => ' Alex ', 'last_name' => "Example\t", 'email' => ' alex@example.org ', 'privacy' => '1', 'age_confirmed' => '1'])
            ->assertSessionHasNoErrors();
        $data = PublicSubmission::query()->sole()->data ?? [];
        $this->assertSame(['Alex', 'Example', 'alex@example.org'], [$data['first_name'] ?? null, $data['last_name'] ?? null, $data['email'] ?? null]);
    }

    public function test_rest_and_mcp_trim_what_they_change(): void
    {
        $person = Person::factory()->create(['first_name' => 'Rey', 'last_name' => 'Rest', 'birth_date' => '1985-01-01']);
        $token = ApiToken::issue($this->admin, 'script', ['people:read', 'people:write'])['plain'];
        $this->withToken($token)->patchJson('/api/v1/people/'.$person->public_id, ['first_name' => ' Reya ', 'city' => "Hilltown\n"])->assertOk();
        $person->refresh();
        $this->assertSame(['Reya', 'Hilltown'], [$person->first_name, $person->city]);

        Settings::set('ai_processing', 'non_confidential');
        $assistant = ApiToken::issue($this->admin, 'assistant', ['people:read', 'people:write'], true)['plain'];
        $this->withToken($assistant)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'update_person', 'arguments' => ['id' => $person->public_id, 'last_name' => '  Mcp ', 'street' => ' Elm road 2'.self::NBSP]]])
            ->assertOk()->assertJsonPath('result.isError', false);
        $person->refresh();
        $this->assertSame(['Mcp', 'Elm road 2'], [$person->last_name, $person->street]);
    }

    public function test_the_people_import_trims_every_cell_also_invisible_characters(): void
    {
        $this->actingAs($this->admin);
        app(PeopleImporter::class)->import([
            ['first_name' => "\u{FEFF}Ina".self::NBSP, 'last_name' => ' Import ', 'email' => " ina@example.org\u{200B}", 'city' => "Vienna\r\n"],
        ], 'file', 'en');
        $ina = Person::query()->where('last_name', 'Import')->sole();
        $this->assertSame(['Ina', 'Import', 'Vienna'], [$ina->first_name, $ina->last_name, $ina->city]);
        $this->assertSame(['ina@example.org'], $ina->contactPoints()->where('type', 'email')->pluck('value')->all());
    }

    public function test_the_bank_import_trims_name_and_purpose_and_still_knows_a_file_imported_before(): void
    {
        $this->travelTo('2027-07-15 10:00');
        Settings::set('organisation_iban', 'AT611904300234573201');
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $mapping = ['date' => 0, 'amount' => 1, 'reference' => 2, 'name' => 3, 'iban' => 4, 'skip_rows' => 1, 'delimiter' => ';', 'date_format' => 'd.m.Y'];
        $path = (string) tempnam(sys_get_temp_dir(), 'statement');
        file_put_contents($path, "Date;Amount;Reference;Name;IBAN\n"
            .'05.07.2027;40,00;'.self::NBSP.' Camp fee Kim '.self::NBSP.';  Alex Ash'.self::NBSP.";\n"
            .'06.07.2027;-12,40;Account fees June'.self::NBSP.'; Bank'.self::NBSP.";\n");
        $first = app(Payments::class)->import($path, 'statement.csv', $mapping);
        $again = app(Payments::class)->import($path, 'statement.csv', $mapping);
        @unlink($path);

        $this->assertSame([1, 1], [$first['imported'], $first['outgoing']]);
        $this->assertSame([0, 0, 2], [$again['imported'], $again['outgoing'], $again['duplicates']], 'the same file brings nothing twice');
        $payment = Payment::query()->sole();
        $this->assertSame(['Camp fee Kim', 'Alex Ash'], [$payment->reference, $payment->payer_name]);
        $line = OutgoingPayment::query()->sole();
        $this->assertSame(['Account fees June', 'Bank'], [$line->reference, $line->name]);
    }

    public function test_own_fields_of_people_trim_their_values_on_every_way(): void
    {
        $text = new PersonField;
        $text->fill(['name' => 'Spirit name', 'type' => 'text'])->save();
        $choice = new PersonField;
        $choice->fill(['name' => 'Shirt', 'type' => 'choice', 'choices' => ['S', 'M']])->save();
        $person = Person::factory()->create();
        app(PersonFields::class)->setMany($person, [$text->id => "\u{FEFF} Swift Otter".self::NBSP, $choice->id => ' m'.self::NBSP]);
        $values = app(PersonFields::class)->values($person);
        $this->assertSame(['Swift Otter', 'M'], [$values[$text->id], $values[$choice->id]]);
    }

    public function test_the_reason_of_an_anonymisation_is_trimmed(): void
    {
        $person = Person::factory()->create(['first_name' => 'Gone', 'last_name' => 'Away']);
        $this->actingAs($this->admin);
        app(Privacy::class)->anonymise($person, "  Asked for it\n");
        $this->assertSame('Asked for it', AuditEvent::query()->where('action', 'privacy.anonymised')->sole()->meta['reason'] ?? null);
    }
}
