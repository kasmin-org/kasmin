<?php

namespace Tests\Feature\People;

use App\Filament\Resources\People\Pages\ViewPerson;
use App\Filament\Resources\People\RelationManagers\EmergencyContactsRelationManager;
use App\Models\Person;
use App\Models\Role;
use App\Support\Demo\DemoData;
use App\Support\Install\Defaults;
use App\Support\People\Guardianships;
use App\Support\People\Overview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\Middleware\AuthenticateSession;
use Tests\TestCase;

/**
 * The person page shows everything in one place, each block only with the right for it (AD20, AD22).
 */
class OverviewTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): Person
    {
        auth()->forgetUser();
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);

        return self::loginAddress($person->id, $role.'@example.org');
    }

    public function test_blocks_follow_the_rights_of_the_viewer(): void
    {
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        app(DemoData::class)->generate('en', 6, 2);
        $child = Person::query()->whereHas('guardians')->whereHas('participations')->firstOrFail();
        $payer = Guardianships::guardianOf($child);
        $this->assertNotNull($payer);
        $admin = $this->user('administrator');
        $treasurer = $this->user('treasurer');
        $safety = $this->user('safety_officer');

        $forAdmin = app(Overview::class)->person($child, $admin);
        $this->assertNotSame([], $forAdmin['guardians']);
        $this->assertSame([$payer->fullName()], array_column($forAdmin['guardians'], 'name'), 'the legal guardian, who pays (P38)');
        $this->assertArrayNotHasKey('payer', $forAdmin);
        $this->assertNotSame([], $forAdmin['events']);
        $this->assertIsArray($forAdmin['invoices']);
        $this->assertIsArray($forAdmin['consents']);
        $this->assertContains($child->fullName(), array_column(app(Overview::class)->person($payer, $admin)['children'], 'name'));
        $this->assertNull(app(Overview::class)->person($child, $safety)['invoices'], 'no finance without the right');
        $this->assertIsArray(app(Overview::class)->person($payer, $treasurer)['invoices']);
        // Emergency contacts only with the safety right or the right to change people.
        foreach ([[$treasurer, false], [$safety, true], [$admin, true]] as [$viewer, $sees]) {
            $this->actingAs($viewer);
            $this->assertSame($sees, EmergencyContactsRelationManager::canViewForRecord($child, ViewPerson::class), $viewer->fullName());
        }

        $this->withoutMiddleware(AuthenticateSession::class);
        $this->actingAs($admin)->withSession(['two_factor_passed' => true])->get('/admin/people/'.$child->id)->assertOk()->assertSee('data-person-overview', false)
            ->assertSee($forAdmin['guardians'][0]['name'])->assertSee('Legal guardian');
        $this->get('/admin/people/'.$payer->id)->assertOk()->assertSee($child->fullName());
    }
}
