<?php

namespace Tests\Feature\People;

use App\Filament\Resources\People\Pages\CreatePerson;
use App\Filament\Resources\People\Pages\EditPerson;
use App\Filament\Resources\People\PersonResource;
use App\Models\Person;
use App\Models\Role;
use App\Support\Install\Defaults;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Package N9b (GUI review 12/2026): the form of a person – every message at its field (G3), dates in the format of the
 * language (G7), the whole width (G11), checked when a field is left (G12), the whole name in the title (G20) and no
 * abbreviations (G22).
 */
class PersonFormTest extends TestCase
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
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
    }

    public function test_the_browser_leaves_the_checks_to_kasmin_and_dates_follow_the_language(): void
    {
        // G3: every form of the administration gets "novalidate" (also after Livewire updated it).
        $this->get(PersonResource::getUrl('create'))->assertOk()->assertSeeHtml('form.noValidate = true')
            ->assertSee('Create person'); // G35: the button says what it creates
        // G7: Filament's picker, which shows the date as the language writes it – not the browser's.
        $day = DatePicker::make('day');
        $at = DateTimePicker::make('at')->seconds(false);
        $this->assertFalse($day->isNative());
        $this->assertFalse($at->isNative());
        $this->assertSame(['j M Y', 'j M Y H:i'], [$day->getDisplayFormat(), $at->getDisplayFormat()], '31 Dec 2026');
        app()->setLocale('de');
        $this->assertSame(['d.m.Y', 'd.m.Y H:i'], [$day->getDisplayFormat(), $at->getDisplayFormat()], '31.12.2026');
    }

    public function test_fields_are_checked_when_they_are_left_and_all_messages_stand_at_their_fields(): void
    {
        // G12: e-mail address, mobile number and postcode are checked when the field is left, before saving.
        Livewire::test(CreatePerson::class)
            ->set('data.email', 'kein-mail')->assertHasFormErrors(['email'])
            ->set('data.email', 'eva@x')->assertHasFormErrors(['email'])
            ->set('data.email', 'eva@example.org')->assertHasNoFormErrors(['email'])
            ->set('data.mobile', 'abc')->assertHasFormErrors(['mobile'])
            ->set('data.postal_code', '12/34')->assertHasFormErrors(['postal_code'])
            ->assertHasNoFormErrors(['first_name']);
        // G3: sent empty, every required field has its message at once.
        Livewire::test(CreatePerson::class)->call('create')->assertHasFormErrors(['first_name' => 'required', 'last_name' => 'required']);
    }

    public function test_the_person_is_named_in_full_and_the_form_uses_the_whole_width(): void
    {
        // G20: "Julian Baumgartner", not "Baumgartner".
        $julian = Person::factory()->create(['first_name' => 'Julian', 'last_name' => 'Baumgartner']);
        $this->assertSame('Julian Baumgartner', PersonResource::getRecordTitle($julian));
        Livewire::test(EditPerson::class, ['record' => $julian->id])->assertSee('Edit Julian Baumgartner');

        // G22: "Country", no "(ISO)".
        $this->assertSame('Country', __('admin.person.country'));
        $this->assertSame('Waiting list', __('admin.event.waitlist_short'));

        // G11: the section "Person" spans the whole width like "Notes".
        $source = (string) file_get_contents(app_path('Filament/Resources/People/Schemas/PersonForm.php'));
        $this->assertStringContainsString("Section::make(__('admin.person.section_person'))->columnSpanFull()", $source);
    }
}
