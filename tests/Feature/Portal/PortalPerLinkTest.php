<?php

namespace Tests\Feature\Portal;

use App\Models\MembershipType;
use App\Models\Person;
use App\Support\Install\Defaults;
use App\Support\Mail\Newsletter;
use App\Support\People\Guardianships;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * What the portal shows depends on the links of the person (V17): everybody who may log in sees the own data, the copy of
 * the data, the deletion request and – with the newsletter on – the newsletter switch; members also their membership;
 * legal guardians their children.
 */
class PortalPerLinkTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
    }

    private function person(string $first, string $email, string $born = '1990-01-01'): Person
    {
        return self::loginAddress(Person::factory()->create(['first_name' => $first, 'last_name' => 'Example', 'birth_date' => $born]), $email);
    }

    public function test_somebody_only_on_the_newsletter_sees_the_own_things(): void
    {
        $nora = $this->person('Nora', 'nora@example.org');
        Newsletter::set($nora, true, 'admin');
        $this->actingAs($nora)->withSession(['login_scope' => 'full'])->get('/portal')->assertOk()
            ->assertSee(route('portal.profile'))->assertDontSee('data-child', false)->assertDontSee('data-memberships', false);
        $page = $this->actingAs($nora)->withSession(['login_scope' => 'full'])->get('/portal/profile')->assertOk()
            ->assertSee('nora@example.org')->assertSee(route('portal.profile.export'))->assertSee('data-deletion-form', false);
        if (Newsletter::enabled()) {
            $page->assertSee('data-newsletter', false);
        }
    }

    public function test_members_see_their_membership_and_legal_guardians_their_children(): void
    {
        $type = MembershipType::query()->firstOrFail();
        $mia = $this->person('Mia', 'mia@example.org');
        $mia->memberships()->create(['membership_type_id' => $type->id, 'starts_on' => '2026-01-01']);
        $this->actingAs($mia)->withSession(['login_scope' => 'full'])->get('/portal')->assertOk()
            ->assertSee('data-memberships', false)->assertSee($type->label())->assertSee('since 1 January 2026');

        $gus = $this->person('Gus', 'gus@example.org');
        $kid = Person::factory()->create(['first_name' => 'Kid', 'last_name' => 'Example', 'birth_date' => now()->subYears(8)->toDateString()]);
        app(Guardianships::class)->add($kid, $gus, 'test');
        $this->actingAs($gus)->withSession(['login_scope' => 'full'])->get('/portal')->assertOk()->assertSee('data-child', false)->assertSee('Kid')->assertDontSee('data-memberships', false);
        // The child itself cannot log in yet (minimum age) – the legal guardian sees it.
        $this->assertFalse($kid->mayLogIn());
    }
}
