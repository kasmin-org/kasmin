<?php

namespace Tests\Feature\People;

use App\Filament\Resources\People\Pages\ListPeople;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\PersonFieldValue;
use App\Models\Role;
use App\Support\Install\Defaults;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * "Change several" in the list of people (since 0.66): own fields of the kinds text, number, date and choice, through the
 * rules of a single change; never unique fields, automatic numbers or fields of another area (health).
 */
class PeopleBulkEditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        $person = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->actingAs(self::loginAddress($person->id, 'ada@example.org'))->withSession(['two_factor_passed' => true]);
    }

    public function test_own_fields_for_several_people(): void
    {
        $honour = PersonField::query()->create(['name' => 'Honour 2027', 'type' => 'choice', 'choices' => ['Silver', 'Gold']]);
        $course = PersonField::query()->create(['name' => 'First aid course', 'type' => 'date']);
        $unique = PersonField::query()->create(['name' => 'Locker', 'type' => 'text', 'is_unique' => true]);
        $health = PersonField::query()->create(['name' => 'Allergy', 'type' => 'text', 'view_area' => 'health', 'edit_area' => 'health']);
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Kale']);
        $lou = Person::factory()->create(['first_name' => 'Lou', 'last_name' => 'Lane']);
        $gone = Person::factory()->create(['first_name' => 'Gone', 'last_name' => 'Away', 'anonymised_at' => now()]);
        $silver = $honour->choices()->where('label', 'Silver')->value('id');

        $page = Livewire::test(ListPeople::class)->mountTableBulkAction('bulk_edit', [$kim, $lou]);
        $page->assertMountedActionModalSee(['Honour 2027', 'First aid course'])->assertMountedActionModalDontSee(['Locker', 'Allergy']);
        $this->assertNotNull($unique->id);
        $this->assertNotNull($health->id);

        $data = ['change_field_'.$honour->id => true, 'field_'.$honour->id => $silver, 'change_field_'.$course->id => true, 'field_'.$course->id => '2027-03-12'];
        Livewire::test(ListPeople::class)->callTableBulkAction('bulk_edit', [$kim, $lou, $gone], $data)->assertNotified('2 changed.');
        $value = fn (Person $p, PersonField $f) => PersonFieldValue::query()->where('person_id', $p->id)->where('person_field_id', $f->id)->first();
        $this->assertSame([$silver, $silver], [$value($kim, $honour)?->choice_id, $value($lou, $honour)?->choice_id]);
        $this->assertSame('2027-03-12', $value($kim, $course)?->date_value?->toDateString());
        $this->assertNull($value($gone, $honour), 'anonymised: left out');
    }
}
