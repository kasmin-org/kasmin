<?php

namespace Tests\Feature\People;

use App\Filament\Resources\People\Pages\ViewPerson;
use App\Filament\Resources\People\RelationManagers\EmergencyContactsRelationManager;
use App\Models\Form;
use App\Models\Person;
use App\Models\Role;
use App\Support\Install\Defaults;
use App\Support\People\Children;
use App\Support\People\EmergencyContacts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** N11 (S16): emergency contacts are offered only where somebody needs them. */
class EmergencyContactsOfferedTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_club_of_adults_is_not_bothered_until_a_form_asks_or_there_are_some(): void
    {
        app()->setLocale('de');
        app(Defaults::class)->installRoles();
        Form::query()->delete();
        $person = Person::factory()->create(['birth_date' => '1980-01-01']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->actingAs(self::loginAddress($person->id, 'kim@example.org'))->withSession(['login_scope' => 'full', 'two_factor_passed' => true]);
        $offered = fn (): array => [
            str_contains((string) $this->get('/portal')->assertOk()->getContent(), 'Notfallkontakte'),
            EmergencyContactsRelationManager::canViewForRecord($person->refresh(), ViewPerson::class),
        ];
        $this->assertSame([true, true], $offered(), 'children are used');
        Children::set(false, 'test');
        $this->assertSame([false, false], $offered());
        $this->get('/portal/emergency-contacts')->assertOk(); // the address works all the same, e.g. from a bookmark

        $form = Form::query()->create(['key' => 'trip', 'kind' => 'person', 'name' => 'Ausflug', 'active' => true, 'family_emergency_contacts' => true]);
        $this->assertSame([true, true], $offered(), 'a form shows them');
        $form->update(['active' => false]);
        $this->assertSame([false, false], $offered());
        app(EmergencyContacts::class)->replace($person, [['name' => 'Sam', 'phone' => '+43 1 234']], 'admin');
        $this->assertSame([true, true], $offered(), 'the person has some');
    }
}
