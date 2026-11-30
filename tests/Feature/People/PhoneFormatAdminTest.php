<?php

namespace Tests\Feature\People;

use App\Filament\Resources\People\Pages\EditPerson;
use App\Models\Person;
use App\Models\Role;
use App\Support\Install\Defaults;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * 0.39.1 (older than 0.36): the portal, public forms, the import and REST take any phone number (text, up to 40 characters);
 * the person form of the admin interface checked it with the pattern of tel(), so a person with "(02133) 40421" or
 * "+44(0)3639 44928" (also from kasmin:demo) could no longer be saved there, even when only something else changed.
 */
class PhoneFormatAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_phone_number_accepted_elsewhere_blocks_saving_the_person_in_the_admin(): void
    {
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $ada = self::loginAddress(Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin', 'birth_date' => '1980-01-01']), 'ada@example.org', young: false);
        $ada->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        foreach (['(02133) 40421', '+44(0)3639 44928'] as $phone) {
            $person = Person::factory()->create(['first_name' => 'Robin', 'last_name' => 'Example', 'birth_date' => '1985-01-01']);
            $person->contactPoints()->create(['type' => 'phone', 'value' => $phone, 'purposes' => ['emergency']]); // as from the portal, a form or the import
            Livewire::actingAs($ada)->test(EditPerson::class, ['record' => $person->getRouteKey()])
                ->set('data.first_name', 'Robin-Lee')->call('save')
                ->assertHasNoFormErrors();
        }
    }
}
