<?php

namespace Tests\Feature\System;

use App\Filament\Pages\OrganisationSettingsPage;
use App\Filament\Resources\People\Pages\EditPerson;
use App\Filament\Resources\People\Pages\ListPeople;
use App\Filament\Resources\People\PersonResource;
use App\Filament\Support\FloatingSave;
use App\Models\Person;
use App\Models\Role;
use App\Support\Install\Defaults;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * N7 (229, supplement): the floating "Save" bottom right – on forms (create, edit) and settings pages, not on lists; a
 * normal button with a label, a status message for screen readers, sends the form of the page.
 */
class FloatingSaveTest extends TestCase
{
    use RefreshDatabase;

    public function test_forms_and_settings_pages_have_it_lists_do_not(): void
    {
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->actingAs(self::loginAddress($person->id, 'admin@example.org'))->withSession(['two_factor_passed' => true]);

        $this->assertTrue(FloatingSave::on([EditPerson::class, PersonResource::class]));
        $this->assertTrue(FloatingSave::on([OrganisationSettingsPage::class]));
        $this->assertFalse(FloatingSave::on([ListPeople::class, PersonResource::class]));

        foreach ([PersonResource::getUrl('edit', ['record' => $person]), PersonResource::getUrl('create'), OrganisationSettingsPage::getUrl()] as $url) {
            $this->get($url)->assertOk()->assertSeeHtml('data-floating-save')->assertSeeHtml('role="status"')->assertSee('Unsaved changes')
                ->assertSeeHtml('data-floating-save-button')->assertSeeHtml('requestSubmit()');
        }
        $this->get(PersonResource::getUrl('index'))->assertOk()->assertDontSeeHtml('data-floating-save');
    }
}
