<?php

namespace Tests\Feature\Places;

use App\Filament\Pages\GlobalSettingsPage;
use App\Filament\Resources\People\Pages\CreatePerson;
use App\Models\ApiToken;
use App\Models\Person;
use App\Models\PublicForm;
use App\Models\Role;
use App\Support\Install\Defaults;
use App\Support\People\CoreFields;
use App\Support\Places\PlaceFile;
use App\Support\Places\Places;
use App\Support\Places\PlaceSource;
use App\Support\Settings;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Postal code ↔ place: from the lists that come with Kasmin, offered wherever an address is typed, never required. */
class PlacesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        PlaceFile::$folder = sys_get_temp_dir().'/kasmin-no-places';
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('organisation_country', 'AT');
    }

    protected function tearDown(): void
    {
        PlaceFile::$folder = null;
        parent::tearDown();
    }

    private function administrator(): Person
    {
        $person = Person::factory()->create();
        self::loginAddress($person, 'admin@example.org');
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id'), 'starts_on' => '2020-01-01']);

        return $person;
    }

    /** @return list<string> */
    private static function texts(string $country, string $name, string $code = ''): array
    {
        return array_map(fn (array $p): string => $p['postal_code'].' '.$p['city'], Places::search($country, $name, $code));
    }

    public function test_the_lists_that_come_with_kasmin_are_complete_and_say_where_they_are_from(): void
    {
        foreach (['AT' => 2000, 'CH' => 3500, 'DE' => 12000, 'LI' => 11] as $country => $minimum) {
            $about = PlaceFile::about(PlaceFile::shipped($country));
            $lines = file(PlaceFile::shipped($country), FILE_IGNORE_NEW_LINES);
            $this->assertNotNull($about);
            $this->assertIsArray($lines);
            $this->assertSame($country, $about['country']);
            $this->assertGreaterThan($minimum, $about['entries']);
            $this->assertCount($about['entries'] + 1, $lines);
            $this->assertStringContainsString((string) PlaceSource::ofCountry($country)?->licenceUrl, $lines[0]);
        }
        $this->assertSame(['AT' => 4, 'CH' => 4, 'DE' => 5, 'LI' => 4], Places::countries());
    }

    public function test_a_postal_code_has_its_places_and_a_place_its_postal_codes(): void
    {
        $this->assertSame([['postal_code' => '3400', 'city' => 'Klosterneuburg']], Places::ofCode('AT', '3400'));
        $this->assertSame(['Kappeln', 'Hasselberg'], array_slice(array_column(Places::ofCode('DE', '24376'), 'city'), 0, 2), 'the largest place first');
        $this->assertSame([], Places::ofCode('AT', '9490'), 'only the country of the form');
        $this->assertSame('Vaduz', Places::ofCode('LI', '9490')[0]['city']);
        $this->assertSame([], Places::ofCode('AT', '34'));
        $this->assertSame([], Places::ofCode('AT', '.*'));
        $this->assertSame([], Places::ofCode('FR', '75001'));

        $this->assertSame('3400 Klosterneuburg', self::texts('AT', 'KLOSTER')[0]);
        foreach (['sankt pölt', 'St. Pölt', 'st polt', 'St.poelt'] as $typed) {
            $this->assertSame('3100 St. Pölten', self::texts('AT', $typed)[0], $typed);
        }
        $this->assertStringContainsString(' St. ', self::texts('AT', 'Sankt')[0].' ', 'nothing typed after it yet');
        $this->assertSame([], array_filter(self::texts('AT', 'sankt'), fn (string $place): bool => ! str_contains($place, 'St. ')), 'and not Steyr');
        $this->assertStringEndsWith(' München', self::texts('DE', 'mün')[0]);
        $this->assertSame(['8001 Zürich'], self::texts('CH', 'Zürich', '8001'), 'with the postal code only its places');
        $this->assertSame('3400 Klosterneuburg', self::texts('AT', 'kloster', '1010')[0], '… unless none fits');
        $this->assertCount(Places::LIMIT, self::texts('DE', 'berlin'));
        $this->assertSame([], self::texts('AT', '  '));
        $this->assertSame([], self::texts('AT', 'xyzxyz'));
    }

    public function test_the_page_is_answered_without_a_login_or_a_session(): void
    {
        $answer = $this->get('/places?country=at&code=3400')->assertOk()->assertJsonPath('data.0.city', 'Klosterneuburg')->assertJsonPath('source', 'RTR-GmbH – data.rtr.at')->assertHeader('X-RateLimit-Limit', '120');
        $this->assertStringContainsString('max-age=86400', (string) $answer->headers->get('Cache-Control'));
        $this->assertSame([], $answer->headers->getCookies());
        $this->get('/places?country=DE&place=kapp&code=24')->assertOk()->assertJsonPath('data.0', ['postal_code' => '24376', 'city' => 'Kappeln']);
        foreach (['', '?country=FR&code=75001', '?country[]=AT&code[]=3400', '?country=AT&place='.str_repeat('a', 500)] as $query) {
            $this->get('/places'.$query)->assertOk()->assertJsonPath('data', []);
        }
        Settings::set(Places::SETTING, '0');
        $this->get('/places?country=AT&code=3400')->assertNotFound();
    }

    public function test_every_address_offers_them_until_it_is_switched_off(): void
    {
        $this->withoutMiddleware(AuthenticateSession::class);
        $admin = $this->administrator();
        $form = PublicForm::query()->create(['slug' => 'join', 'kind' => 'application', 'title' => 'Join', 'active' => true, 'ask_address' => 'optional']);

        $pages = fn (): array => [
            (string) $this->get('/f/'.$form->slug)->assertOk()->getContent(),
            (string) $this->actingAs($admin)->get('/portal/profile')->assertOk()->getContent(),
            Livewire::actingAs($admin)->test(CreatePerson::class)->html(),
            (string) $this->actingAs($admin)->get('/admin/settings/organisation')->assertOk()->getContent(),
        ];
        foreach ($pages() as $i => $html) {
            foreach ($i === 3 ? ['lines'] : ['code', 'city'] as $role) {
                $this->assertStringContainsString('data-place="'.$role.'" data-place-setup="{&quot;url&quot;:', $html, 'page '.$i);
            }
        }
        $this->assertStringContainsString('&quot;country&quot;:&quot;data.country&quot;', $pages()[2], 'the country chosen in the same form');

        Livewire::actingAs($admin)->test(GlobalSettingsPage::class)->set('data.'.Places::SETTING, false);
        $this->assertFalse(Places::used());
        foreach ($pages() as $html) {
            $this->assertStringNotContainsString('data-place', $html);
        }
    }

    public function test_a_form_without_the_country_looks_in_the_country_of_the_person(): void
    {
        $person = Person::factory()->create(['country' => 'CH']);
        self::loginAddress($person, 'person@example.org');
        $own = fn (): string => (string) $this->actingAs($person)->get('/portal/profile')->assertOk()->getContent();
        $this->assertStringContainsString('&quot;own&quot;:&quot;AT&quot;', $own(), 'the person chooses the country in the form');
        CoreFields::update('country', ['portal' => 'hidden']);
        $this->assertStringContainsString('&quot;own&quot;:&quot;CH&quot;', $own());
        $this->assertStringNotContainsString('&quot;own&quot;:&quot;AT&quot;', $own());
        $person->forceFill(['country' => null])->save();
        $this->assertStringContainsString('&quot;own&quot;:&quot;AT&quot;', $own());
    }

    public function test_any_other_place_can_be_saved(): void
    {
        $person = Person::factory()->create();
        self::loginAddress($person, 'person@example.org');
        $this->actingAs($person)->post('/portal/profile/address', ['street' => 'Lane 1', 'postal_code' => '3400', 'city' => 'Somewhere else', 'country' => 'AT'])->assertSessionHasNoErrors();
        $this->assertSame(['3400', 'Somewhere else'], [$person->refresh()->postal_code, $person->city]);
    }

    public function test_rest_answers_and_changes_the_switch(): void
    {
        $admin = $this->administrator();
        $token = ApiToken::issue($admin, 'Places', ['people:read', 'settings:write'])['plain'];
        $this->withToken($token)->getJson('/api/v1/places?postal_code=3400')->assertOk()->assertJsonPath('data.0.city', 'Klosterneuburg')->assertJsonPath('source', 'RTR-GmbH – data.rtr.at');
        $this->withToken($token)->getJson('/api/v1/places?country=de&city=Kappeln')->assertOk()->assertJsonPath('data.0.postal_code', '24376');
        $this->withToken($token)->getJson('/api/v1/places?country=FR&city=Paris')->assertJsonValidationErrors('country');
        $this->withToken($token)->getJson('/api/v1/places')->assertJsonValidationErrors('postal_code');
        $this->withToken($token)->patchJson('/api/v1/settings', [Places::SETTING => false])->assertOk()->assertJsonPath('data.'.Places::SETTING, '0');
        $this->assertFalse(Places::used());
    }
}
