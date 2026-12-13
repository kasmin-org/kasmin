<?php

namespace Tests\Feature\People;

use App\Filament\Resources\People\Pages\ListPeople;
use App\Models\Person;
use App\Models\Role;
use App\Support\Install\Defaults;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * G4, G35 (GUI review 12/2026): the bulk action "End membership" names how many people – and, for a few, who – and its
 * button what it does ("End 3 memberships" instead of "Confirm").
 */
class MembershipBulkEndTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_dialog_names_the_number_and_the_people_and_the_button_what_it_does(): void
    {
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $admin = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Admin']);
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->actingAs(self::loginAddress($admin->id, 'alex@example.org'))->withSession(['two_factor_passed' => true]);
        $people = collect(['Ann', 'Ben', 'Cleo'])->map(fn (string $name) => Person::factory()->create(['first_name' => $name, 'last_name' => 'Ash']));

        Livewire::test(ListPeople::class)->mountTableBulkAction('end_membership', $people->pluck('id')->all())
            ->assertMountedActionModalSee(['End the membership of 3 people', 'Concerns: Ann Ash, Ben Ash, Cleo Ash.', 'End 3 memberships']);

        $one = Livewire::test(ListPeople::class)->mountTableBulkAction('end_membership', [$people->first()?->id]);
        $one->assertMountedActionModalSee('End the membership of Ann Ash');
        $one->assertMountedActionModalDontSee('Concerns:');
    }
}
