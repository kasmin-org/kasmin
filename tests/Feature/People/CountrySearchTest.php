<?php

namespace Tests\Feature\People;

use App\Filament\Resources\People\Pages\EditPerson;
use App\Models\Person;
use App\Models\Role;
use App\Support\Countries;
use App\Support\Install\Defaults;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Typing in a country field brings the country that is meant to the top. */
class CountrySearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_best_match_comes_first(): void
    {
        // The code itself wins over the same letters inside another name (Emirate, Britische …, Australien).
        foreach (['AT' => 'AT', 'at' => 'AT', ' it ' => 'IT', 'ch' => 'CH', 'us' => 'US', 'hu' => 'HU', 'fr' => 'FR', 'öst' => 'AT', 'oest' => 'AT', 'ost' => 'AT', 'deu' => 'DE',
            'Vereinigte St' => 'US', 'königreich' => 'GB', 'AT – Österreich' => 'AT'] as $typed => $code) {
            $this->assertSame($code, array_key_first(Countries::search($typed, 'de')), $typed);
        }
        $this->assertSame('GB', array_key_first(Countries::search('united k', 'en')));
        $this->assertArrayHasKey('AE', Countries::search('at', 'de'), 'found, but further down');
        $this->assertSame([], Countries::search('xyz', 'de'));
        $this->assertSame(Countries::options('de'), Countries::search(' ', 'de'));
    }

    public function test_the_country_of_a_person_is_searched_that_way(): void
    {
        app(Defaults::class)->install('de');
        $admin = Person::factory()->create();
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->actingAs(self::loginAddress($admin->id, 'admin@example.org'));

        Livewire::test(EditPerson::class, ['record' => $admin->id])
            ->assertFormFieldExists('country', fn (Select $field): bool => array_key_first($field->getSearchResults('it')) === 'IT')
            ->fillForm(['country' => 'IT'])->call('save')->assertHasNoFormErrors()
            ->fillForm(['country' => 'XX'])->call('save')->assertHasFormErrors(['country']);
        $this->assertSame('IT', $admin->refresh()->country);
    }
}
