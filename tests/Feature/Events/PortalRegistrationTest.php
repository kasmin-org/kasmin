<?php

namespace Tests\Feature\Events;

use App\Mail\ConfirmSignUpMail;
use App\Mail\LoginLinkMail;
use App\Models\Consent;
use App\Models\Event;
use App\Models\Person;
use App\Models\SignUp;
use App\Support\Install\Defaults;
use App\Support\People\Guardianships;
use App\Support\People\SignUps;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PortalRegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->installRoles();
        $this->openSignUp();
        app()->setLocale('en');
        config(['app.locale' => 'en']);
    }

    public function test_public_sign_up_creates_person_and_login_after_the_confirmation(): void
    {
        Mail::fake();
        Settings::set('newsletter_enabled', '1'); // the sign-up asks for the newsletter only while it is on (R26)
        $data = ['first_name' => 'Robin', 'last_name' => 'Example', 'email' => 'Robin@Example.org', 'locale' => 'en', 'privacy' => '1', 'age_confirmed' => '1', 'newsletter' => '1'];
        $people = Person::query()->count();
        $this->post('/f/sign-up', $data)->assertRedirect('/login/code');
        $this->assertSame($people, Person::query()->count(), 'nothing is created before the confirmation');
        $this->assertStringNotContainsString('robin@example.org', (string) DB::table('sign_ups')->get()->toJson(), 'encrypted');
        $token = '';
        Mail::assertSent(ConfirmSignUpMail::class, function (ConfirmSignUpMail $mail) use (&$token) {
            $token = basename($mail->url);

            return true;
        });
        $this->get('/register/confirm/'.$token)->assertOk();
        $this->assertSame($people, Person::query()->count(), 'opening the link (mail scanners) confirms nothing');
        $this->post('/register/confirm/'.$token)->assertRedirect(route('portal')); // confirmed and logged in (02b)
        $person = self::loginOf('robin@example.org');
        $this->assertAuthenticatedAs($person);
        auth()->logout();
        $this->assertSame(['Robin', 'Example'], [$person->first_name, $person->last_name]);
        $this->assertSame(0, $person->wards()->count(), 'children are added later in the portal');
        $this->assertSame(0, $person->guardians()->count());
        $consent = Consent::query()->where('kind', 'newsletter')->sole();
        $this->assertTrue($consent->granted);
        $this->assertNotEmpty($consent->getAttribute('text'));
        $this->post('/register/confirm/'.$token)->assertSee('no longer valid');

        // Same address again: no second account, but a login link.
        $this->post('/f/sign-up', $data);
        $this->assertSame(1, self::loginCount('robin@example.org'));
        Mail::assertSent(LoginLinkMail::class, 1);
    }

    public function test_unconfirmed_sign_ups_expire(): void
    {
        Mail::fake();
        $this->post('/f/sign-up', ['first_name' => 'A', 'last_name' => 'B', 'email' => 'a@example.org', 'locale' => 'en', 'privacy' => '1', 'age_confirmed' => '1']);
        $this->travel(4)->days();
        $this->assertSame(1, app(SignUps::class)->expire());
        $this->assertSame(0, SignUp::query()->count());
    }

    public function test_sign_up_needs_privacy_consent_and_ignores_bots(): void
    {
        Mail::fake();
        $this->post('/f/sign-up', ['first_name' => 'A', 'last_name' => 'B', 'email' => 'a@example.org', 'locale' => 'de'])->assertSessionHasErrors('privacy');
        $this->post('/f/sign-up', ['first_name' => 'A', 'last_name' => 'B', 'email' => 'bot@example.org', 'locale' => 'de', 'privacy' => '1', 'age_confirmed' => '1', 'website' => 'spam']);
        $this->assertFalse(self::canLogIn('bot@example.org'));
        Mail::assertNothingSent();
    }

    public function test_guardian_adds_a_child_and_registers_it_with_waitlist_position(): void
    {
        $guardian = Person::factory()->create();
        $user = self::loginAddress($guardian->id, 'g@example.org');
        $event = Event::query()->create(['title' => 'Summer camp 2027', 'starts_at' => now()->addMonths(6), 'ends_at' => now()->addMonths(6)->addWeek(), 'status' => 'open']);
        $event->roles()->create(['role_key' => 'child', 'name' => 'Child', 'capacity' => 0, 'min_age' => 8, 'max_age' => 13]);

        $this->actingAs($user)->post('/portal/children', ['first_name' => 'Kim', 'last_name' => 'Example', 'birth_date' => now()->subYears(10)->toDateString(), 'gender' => 'female'])
            ->assertRedirect();
        $child = $guardian->wards()->firstOrFail();

        $this->get('/portal/children/'.$child->public_id)->assertOk()->assertSee('Summer camp 2027')->assertSee('Join the waitlist');
        $this->post('/portal/children/'.$child->public_id.'/register', ['event' => $event->public_id, 'role' => 'child'])->assertRedirect();
        $this->get('/portal/children/'.$child->public_id)->assertSee('Position 1 of 1 on the waitlist');
        $this->get('/portal')->assertSee('Kim Example')->assertSee('Waitlist');
    }

    public function test_the_child_page_says_so_when_every_open_event_is_registered_already(): void
    {
        // Review after 0.44: once the child was registered for the only open event, the page showed the heading "Open events"
        // with nothing below it.
        $guardian = Person::factory()->create();
        $user = self::loginAddress($guardian->id, 'g@example.org');
        $event = Event::query()->create(['title' => 'Summer camp 2027', 'starts_at' => now()->addMonths(6), 'ends_at' => now()->addMonths(6)->addWeek(), 'status' => 'open']);
        $event->roles()->create(['role_key' => 'child', 'name' => 'Child', 'capacity' => 10, 'min_age' => 8, 'max_age' => 13]);
        $this->actingAs($user)->post('/portal/children', ['first_name' => 'Kim', 'last_name' => 'Example', 'birth_date' => now()->subYears(10)->toDateString(), 'gender' => 'female']);
        $child = $guardian->wards()->firstOrFail();
        $this->get('/portal/children/'.$child->public_id)->assertDontSee('There is currently no matching event open for registration.');
        $this->post('/portal/children/'.$child->public_id.'/register', ['event' => $event->public_id, 'role' => 'child'])->assertRedirect();
        $this->get('/portal/children/'.$child->public_id)->assertOk()->assertSee('There is currently no matching event open for registration.');
    }

    public function test_guardians_cannot_open_other_families_children(): void
    {
        $other = Person::factory()->create();
        $foreignChild = Person::factory()->create(['birth_date' => now()->subYears(9)]);
        app(Guardianships::class)->add($foreignChild, $other, 'test');

        $guardian = Person::factory()->create();
        $user = self::loginAddress($guardian->id, 'g2@example.org');

        $this->actingAs($user)->get('/portal/children/'.$foreignChild->public_id)->assertNotFound();

        // Only its legal guardian opens a child (P38: exactly one).
        $own = Person::factory()->create(['birth_date' => now()->subYears(8)]);
        app(Guardianships::class)->add($own, $guardian, 'portal'); // the guardian adds its own child in the portal
        $this->actingAs($user)->get('/portal/children/'.$own->public_id)->assertOk();
        $this->actingAs($user)->get('/portal/children/'.$foreignChild->public_id)->assertNotFound();
    }
}
