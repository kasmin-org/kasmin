<?php

namespace Tests\Feature\People;

use App\Filament\Resources\People\Pages\ViewPerson;
use App\Models\Person;
use App\Models\Role;
use App\Support\Install\Defaults;
use App\Support\LocalTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** The page of a person: only what is filled in, one line for the rest, a hint for a child without a legal guardian. */
class PersonPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
    }

    private function actingAsRole(Role $role): void
    {
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => $role->id]);
        $this->actingAs(self::loginAddress($person->id, 'viewer'.$person->id.'@example.org'));
    }

    public function test_empty_fields_are_named_in_one_line_with_a_link(): void
    {
        $this->actingAsRole(Role::query()->where('key', 'administrator')->firstOrFail());
        $person = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Sample', 'birth_date' => null, 'street' => null, 'postal_code' => null, 'city' => null, 'email' => null, 'mobile' => null]);

        $page = Livewire::test(ViewPerson::class, ['record' => $person->id])
            ->assertSee('Not filled in yet: Date of birth, Address, E-mail, Mobile number')
            ->assertSee('Fill in now')->assertDontSee('data-no-guardian', false);
        $instance = $page->instance();
        $this->assertInstanceOf(ViewPerson::class, $instance);
        $this->assertSame('Kim Sample', $instance->getTitle());

        $person->update(['birth_date' => '1980-05-04', 'email' => 'kim@example.org']);
        Livewire::test(ViewPerson::class, ['record' => $person->id])->assertSee('Not filled in yet: Address, Mobile number');
    }

    public function test_a_child_without_a_legal_guardian_gets_a_hint_and_who_may_not_edit_no_link(): void
    {
        $this->actingAsRole(Role::query()->create(['key' => 'reader', 'name' => 'Reader', 'is_admin' => true, 'permissions' => ['people' => 'view']]));
        $child = Person::factory()->create(['birth_date' => LocalTime::today()->subYears(9)]);

        Livewire::test(ViewPerson::class, ['record' => $child->id])->assertSee('data-no-guardian', false)
            ->assertSee('Not filled in yet:')->assertDontSee('Fill in now');
    }
}
