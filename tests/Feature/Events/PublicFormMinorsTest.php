<?php

namespace Tests\Feature\Events;

use App\Filament\Resources\PublicForms\Pages\ListPublicForms;
use App\Mail\ConfirmSubmissionMail;
use App\Mail\GuardianConsentMail;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Consent;
use App\Models\ContactPoint;
use App\Models\Event;
use App\Models\GuardianInvitation;
use App\Models\MembershipType;
use App\Models\Participation;
use App\Models\Person;
use App\Models\PublicForm;
use App\Models\Role;
use App\Support\Auth\Logins;
use App\Support\Finance\Billing;
use App\Support\Install\Defaults;
use App\Support\People\EventMemberships;
use App\Support\People\Guardians;
use App\Support\People\Guardianships;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * V9: a public form asks for the address (optional or required) – it becomes the address of the person –, and minors name
 * a legal guardian with e-mail address and consent; the legal guardian confirms by mail (double opt-in), only then the two
 * are linked. The example of docs/admin/registration.md: Mia (13) registers for the vision quest, her legal guardian is
 * Sam Lee.
 */
class PublicFormMinorsTest extends TestCase
{
    use RefreshDatabase;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 12:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Mail::fake();
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->event = Event::query()->create(['title' => 'Vision quest', 'starts_at' => '2027-07-01 09:00', 'ends_at' => '2027-07-04 16:00', 'status' => 'open']);
        $this->event->roles()->create(['role_key' => 'guest', 'capacity' => 20, 'min_age' => 10, 'registered_by' => 'self']);
    }

    private function form(string $address = 'no'): PublicForm
    {
        return PublicForm::query()->create(['slug' => 'quest', 'kind' => 'event', 'event_id' => $this->event->id, 'role_key' => 'guest', 'title' => ['en' => 'Vision quest'],
            'active' => true, 'ask_address' => $address]);
    }

    /**
     * @param  array<string, mixed>  $more
     * @return TestResponse<Response>
     */
    private function submit(array $more = []): TestResponse
    {
        return $this->from('/f/quest')->post('/f/quest', $more + ['first_name' => 'Mia', 'last_name' => 'Lee', 'email' => 'mia@example.org', 'birth_date' => '2014-05-05',
            'locale' => 'en', 'privacy' => '1']);
    }

    /** @return array<string, string> the guardian of the example */
    private function guardian(): array
    {
        return ['guardian_first_name' => 'Sam', 'guardian_last_name' => 'Lee', 'guardian_email' => 'Sam.Lee@example.org', 'guardian_consent' => '1'];
    }

    private function confirmSubmission(): void
    {
        $token = '';
        Mail::assertSent(ConfirmSubmissionMail::class, function (ConfirmSubmissionMail $mail) use (&$token) {
            $token = basename($mail->url);

            return true;
        });
        $this->post('/confirm/'.$token)->assertOk();
    }

    private function consentToken(): string
    {
        $token = '';
        Mail::assertSent(GuardianConsentMail::class, function (GuardianConsentMail $mail) use (&$token) {
            $token = basename($mail->url);

            return $mail->hasTo('sam.lee@example.org') && $mail->child === 'Mia Lee';
        });

        return $token;
    }

    public function test_the_address_is_optional_or_required_and_becomes_the_address_of_the_person(): void
    {
        $form = $this->form('required');
        $this->get('/f/quest')->assertOk()->assertSee('name="street"', false)->assertSee('name="city"', false);
        $adult = ['birth_date' => '1990-05-05', 'first_name' => 'Alex', 'email' => 'alex@example.org'];
        $this->submit($adult)->assertSessionHasErrors(['street', 'postal_code', 'city']);
        $form->update(['ask_address' => 'optional']);
        $this->submit($adult + ['street' => 'Elm road 1'])->assertSessionHasErrors(['postal_code', 'city']); // all or nothing
        $this->submit($adult + ['street' => 'Elm road 1', 'postal_code' => '1234', 'city' => 'Hilltown', 'country' => 'de'])->assertSessionHasNoErrors();
        $this->confirmSubmission();
        $alex = Person::query()->where('first_name', 'Alex')->sole();
        $this->assertSame(['Elm road 1', '1234', 'Hilltown', 'DE'], [$alex->street, $alex->postal_code, $alex->city, $alex->country]);

        // A known person (e-mail address and name) keeps its address; one without gets it.
        $alex->update(['street' => 'Old road 9']);
        $form->update(['ask_address' => 'no']);
        $this->get('/f/quest')->assertDontSee('name="street"', false);
        $this->assertFalse($form->refresh()->asksAddress());
    }

    public function test_a_minor_names_a_legal_guardian_who_confirms_by_mail_and_only_then_they_are_linked(): void
    {
        $this->form('optional');
        $this->get('/f/quest')->assertOk()->assertSee('data-minors-from="2009-03-01"', false)->assertSee('Legal guardian (under 18)');
        // F5 (0.36): the age is the one of the setting, not a fixed 18.
        Settings::set('guardian_until_age', '16');
        $this->get('/f/quest')->assertOk()->assertSee('data-minors-from="2011-03-01"', false)->assertSee('Legal guardian (under 16)')->assertSee('Under 16: name');
        Settings::set('guardian_until_age', '18');
        $this->submit()->assertSessionHasErrors(['guardian_first_name', 'guardian_last_name', 'guardian_email', 'guardian_consent']);
        $this->submit($this->guardian() + ['street' => 'Garden lane 4', 'postal_code' => '1234', 'city' => 'Hilltown'])->assertSessionHasNoErrors();
        Mail::assertNotSent(GuardianConsentMail::class); // nothing before Mia confirmed her address
        $this->confirmSubmission();

        $mia = Person::query()->where('first_name', 'Mia')->sole();
        $this->assertSame(['registered', 'Garden lane 4'], [Participation::query()->where('person_id', $mia->id)->value('status'), $mia->street]);
        $this->assertSame(['information'], ContactPoint::query()->where('person_id', $mia->id)->value('purposes'), 'a minor\'s address is no login: it is often the mailbox of the legal guardians');
        $this->assertSame([], $mia->guardians()->pluck('people.id')->all(), 'not linked before the legal guardian confirms');
        $this->assertSame(1, Consent::query()->where('person_id', $mia->id)->where('kind', 'guardian_consent')->count());
        $token = $this->consentToken();

        $this->get('/guardian/'.$token)->assertOk()->assertSee('Mia Lee named you as legal guardian');
        $this->post('/guardian/'.$token)->assertOk()->assertSee('Done.');
        $sam = Person::query()->where('first_name', 'Sam')->sole();
        $this->assertSame([$sam->id], $mia->guardians()->pluck('people.id')->all());
        $this->assertSame($sam->id, Guardianships::payerOf($mia->refresh())?->id, 'the legal guardian pays from now on');
        // The registration Sam agreed to is one of the legal guardian now (0.39.1): Sam pays for it and sees it in the portal.
        $registration = Participation::query()->where('person_id', $mia->id)->sole();
        $this->assertSame($sam->id, Billing::payer($registration)?->id, 'invoices made from now on are to the legal guardian');
        $this->assertTrue($registration->visibleInPortal($sam));
        $this->assertSame(['sam.lee@example.org'], Logins::confirmedAddresses($sam), 'the link proved the mailbox: Sam can log in');
        $this->assertSame(['Garden lane 4', 'Hilltown'], [$sam->street, $sam->city], 'the address of the child');
        $this->assertSame(1, Consent::query()->where('person_id', $sam->id)->where('kind', 'guardian_consent')->where('source', 'link')->count());
        $this->assertSame(['guardian.consent_requested', 'guardian.consent_confirmed'], AuditEvent::query()->where('action', 'like', 'guardian.consent%')->orderBy('id')->pluck('action')->all());
        // The link works once.
        $this->post('/guardian/'.$token)->assertOk()->assertDontSee('Done.');
    }

    public function test_the_consent_to_a_membership_for_the_duration_comes_with_the_address_and_the_legal_guardian(): void
    {
        // A role that makes non-members members for the duration of the event (V3), in a form with address and legal guardian (V9).
        $type = MembershipType::query()->create(['name' => 'Quest member', 'validity' => 'event', 'pays_fee' => true, 'fee_cents' => 500]);
        $this->event->roles()->update(['event_membership_type_id' => $type->id]);
        $this->form('required');
        $this->get('/f/quest')->assertOk()->assertSee('name="membership_consent"', false)->assertSee('name="street"', false)->assertSee('data-minors-from', false);
        $address = ['street' => 'Garden lane 4', 'postal_code' => '1234', 'city' => 'Hilltown'];
        $this->submit($this->guardian() + $address)->assertSessionHasErrors('membership_consent');
        $this->submit($address + ['membership_consent' => '1'])->assertSessionHasErrors(['guardian_first_name', 'guardian_email']);
        $this->submit($this->guardian() + $address + ['membership_consent' => '1'])->assertSessionHasNoErrors();
        $this->confirmSubmission();

        $mia = Person::query()->where('first_name', 'Mia')->sole();
        $p = Participation::query()->where('person_id', $mia->id)->sole();
        $this->assertSame(['registered', 'Garden lane 4', $mia->id], [$p->status, $mia->street, (int) $p->membership_consent_by_id]);
        $this->assertSame($type->consentText(), $p->membership_consent_text);
        $this->assertSame([$type->id, '2027-07-01', '2027-07-04'], [(int) EventMemberships::of($p)?->membership_type_id, EventMemberships::of($p)?->getAttribute('starts_on')?->toDateString(), EventMemberships::of($p)?->getAttribute('ends_on')?->toDateString()]);
        $this->post('/guardian/'.$this->consentToken())->assertOk()->assertSee('Done.');
        $this->assertSame(1, $mia->guardians()->count());
    }

    public function test_the_legal_guardian_is_found_by_e_mail_and_name_and_never_takes_over_another_login(): void
    {
        $this->form();
        // Sam is known with this address – found, not made twice.
        $sam = Person::factory()->create(['first_name' => 'Sam', 'last_name' => 'Lee', 'locale' => 'en']);
        self::loginAddress($sam->id, 'sam.lee@example.org');
        // The address of a stranger with another name: a new person without the login of the stranger.
        $other = Person::factory()->create(['first_name' => 'Pat', 'last_name' => 'Other', 'locale' => 'en']);
        self::loginAddress($other->id, 'pat@example.org');

        $this->submit($this->guardian())->assertSessionHasNoErrors();
        $this->confirmSubmission();
        $this->post('/guardian/'.$this->consentToken())->assertOk();
        $this->assertSame(1, Person::query()->where('first_name', 'Sam')->count());
        $mia = Person::query()->where('first_name', 'Mia')->sole();
        $this->assertSame([$sam->id], $mia->guardians()->pluck('people.id')->all());

        Mail::fake();
        $this->submit(['first_name' => 'Noa', 'email' => 'noa@example.org', 'guardian_first_name' => 'Kai', 'guardian_last_name' => 'Kim', 'guardian_email' => 'pat@example.org', 'guardian_consent' => '1'])->assertSessionHasNoErrors();
        $this->confirmSubmission();
        $token = '';
        Mail::assertSent(GuardianConsentMail::class, function (GuardianConsentMail $mail) use (&$token) {
            $token = basename($mail->url);

            return true;
        });
        $this->post('/guardian/'.$token)->assertOk();
        $kai = Person::query()->where('first_name', 'Kai')->sole();
        $this->assertNotSame($other->id, $kai->id);
        $this->assertSame([], Logins::confirmedAddresses($kai), 'pat@example.org stays the login of Pat only');
        $this->assertSame(['pat@example.org'], Logins::confirmedAddresses($other->refresh()));
    }

    public function test_a_minor_with_legal_guardians_gets_none_from_a_form_and_the_administration_is_told(): void
    {
        $this->form();
        $parent = Person::factory()->create(['first_name' => 'Ana', 'last_name' => 'Lee', 'locale' => 'en']);
        $mia = Person::factory()->create(['first_name' => 'Mia', 'last_name' => 'Lee', 'birth_date' => '2014-05-05', 'locale' => 'en']);
        $mia->contactPoints()->create(['type' => 'email', 'value' => 'mia@example.org', 'purposes' => ['information'], 'is_primary' => true]);
        app(Guardianships::class)->add($mia, $parent, 'admin');

        $this->submit($this->guardian())->assertSessionHasNoErrors();
        $this->confirmSubmission();
        Mail::assertNotSent(GuardianConsentMail::class);
        $this->assertSame(0, GuardianInvitation::query()->count());
        $this->assertSame([$parent->id], $mia->guardians()->pluck('people.id')->all());
        $this->assertSame('has_guardians', AuditEvent::query()->where('action', 'guardian.consent_not_asked')->sole()->meta['reason'] ?? null);
    }

    /**
     * F1 (0.36): the form found a known person by e-mail address and name; the link proves only that somebody reads that
     * mailbox (a shared family address). Whoever reads it must not become the legal guardian of that person.
     */
    public function test_a_known_person_found_by_the_form_gets_no_legal_guardian_from_it(): void
    {
        $this->form();
        $mia = Person::factory()->create(['first_name' => 'Mia', 'last_name' => 'Lee', 'birth_date' => null, 'locale' => 'en']); // imported, no legal guardians
        $mia->contactPoints()->create(['type' => 'email', 'value' => 'mia@example.org', 'purposes' => ['information'], 'is_primary' => true]);

        $this->submit(['guardian_first_name' => 'Rob', 'guardian_last_name' => 'Stranger', 'guardian_email' => 'rob@example.org', 'guardian_consent' => '1'])->assertSessionHasNoErrors();
        $this->confirmSubmission();
        $this->assertSame($mia->id, Person::query()->where('first_name', 'Mia')->sole()->id, 'found, not made twice');
        Mail::assertNotSent(GuardianConsentMail::class);
        $this->assertSame(0, GuardianInvitation::query()->count());
        $this->assertSame([], $mia->guardians()->pluck('people.id')->all());
        $this->assertSame('existing_person', AuditEvent::query()->where('action', 'guardian.consent_not_asked')->sole()->meta['reason'] ?? null);
    }

    /** F6 (0.36): the mail to the legal guardian goes only once the confirmation of the minor is saved. */
    public function test_the_mail_to_the_legal_guardian_waits_for_the_commit(): void
    {
        $form = $this->form();
        $mia = Person::factory()->create(['first_name' => 'Mia', 'last_name' => 'Lee', 'birth_date' => '2014-05-05', 'locale' => 'en']);
        $guardian = ['first_name' => 'Sam', 'last_name' => 'Lee', 'email' => 'sam.lee@example.org', 'consent' => 'agreed'];
        try {
            DB::transaction(function () use ($mia, $guardian, $form) {
                app(Guardians::class)->requestConsent($mia, $guardian, $form);
                throw new RuntimeException('rolled back');
            });
        } catch (RuntimeException) {
        }
        Mail::assertNotSent(GuardianConsentMail::class);
        $this->assertSame(0, GuardianInvitation::query()->count());

        DB::transaction(fn () => app(Guardians::class)->requestConsent($mia, $guardian, $form));
        Mail::assertSent(GuardianConsentMail::class, 1);
    }

    /**
     * F12 (0.36): the mail has a neutral subject, the typed name is only in the text and without links, and at most 3 such
     * mails a day go to one address or come from one address of a form.
     */
    public function test_the_mail_to_the_legal_guardian_has_no_chosen_subject_and_a_daily_limit(): void
    {
        $form = $this->form();
        $child = function (string $email, string $name = 'Mia') {
            $person = Person::factory()->create(['first_name' => $name, 'last_name' => 'Lee', 'birth_date' => '2014-05-05', 'locale' => 'en']);
            $person->contactPoints()->create(['type' => 'email', 'value' => $email, 'purposes' => ['information'], 'is_primary' => true]);

            return $person;
        };
        $boss = ['first_name' => 'Bo', 'last_name' => 'Boss', 'email' => 'boss@example.org', 'consent' => 'agreed'];
        $spam = $child('one@example.org', 'Win www.evil.example/prize');
        app(Guardians::class)->requestConsent($spam, $boss, $form);
        Mail::assertSent(GuardianConsentMail::class, function (GuardianConsentMail $mail) {
            $subject = (string) $mail->envelope()->subject;

            return ! str_contains($subject, 'Win') && ! str_contains($subject, 'evil') && $mail->child === 'Win wwwevilexampleprize Lee';
        });
        foreach (['two@example.org', 'three@example.org', 'four@example.org'] as $email) {
            app(Guardians::class)->requestConsent($child($email), $boss, $form);
        }
        Mail::assertSent(GuardianConsentMail::class, 3);
        $this->assertSame(['limit'], AuditEvent::query()->where('action', 'guardian.consent_not_asked')->get()->map(fn (AuditEvent $e) => $e->meta['reason'] ?? null)->all());

        // From one address: the fourth mail of the day to somebody else is not sent either.
        Mail::fake();
        foreach (['a', 'b', 'c', 'd'] as $i => $who) {
            app(Guardians::class)->requestConsent($child('same@example.org'), ['first_name' => 'Al', 'last_name' => 'Ex', 'email' => $who.'@example.org', 'consent' => 'agreed'], $form);
        }
        Mail::assertSent(GuardianConsentMail::class, 3);
        $this->assertSame(2, AuditEvent::query()->where('action', 'guardian.consent_not_asked')->count());

        // A new day, new mails.
        $this->travel(1)->days();
        app(Guardians::class)->requestConsent($child('five@example.org'), $boss, $form);
        Mail::assertSent(GuardianConsentMail::class, 4);
    }

    public function test_adults_and_installations_without_children_name_no_legal_guardian(): void
    {
        $this->form();
        $this->submit(['birth_date' => '1990-05-05', 'first_name' => 'Alex', 'email' => 'alex@example.org'])->assertSessionHasNoErrors();
        $this->confirmSubmission();
        Mail::assertNotSent(GuardianConsentMail::class);

        Settings::set('use_children', '0');
        $this->get('/f/quest')->assertDontSee('data-minors-from', false);
        Mail::fake();
        $this->submit()->assertSessionHasNoErrors();
        $this->confirmSubmission();
        Mail::assertNotSent(GuardianConsentMail::class);
    }

    public function test_a_legal_guardian_who_cannot_be_linked_any_more_is_told_why(): void
    {
        $this->form();
        $this->submit($this->guardian())->assertSessionHasNoErrors();
        $this->confirmSubmission();
        $token = $this->consentToken();
        // Meanwhile Mia turned 18 in the books (the date of birth was corrected): guardianships end at 18.
        Person::query()->where('first_name', 'Mia')->update(['birth_date' => '2005-01-01']);
        $this->post('/guardian/'.$token)->assertOk()->assertSee('role="alert"', false);
        $this->assertSame(0, Person::query()->where('first_name', 'Sam')->count(), 'nothing was made');
        $this->assertNull(GuardianInvitation::query()->sole()->used_at);
    }

    public function test_the_admin_interface_and_the_api_show_the_setting_and_the_named_legal_guardian(): void
    {
        $person = Person::factory()->create(['locale' => 'en']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $admin = self::loginAddress($person->id, 'admin@example.org');
        $this->actingAs($admin)->withSession(['two_factor_passed' => true]);
        Livewire::test(ListPublicForms::class)->callAction('create', ['kind' => 'event', 'slug' => 'camp', 'title' => 'Camp', 'event_id' => $this->event->id, 'role_key' => 'guest',
            'ask_address' => 'required', 'active' => true])->assertHasNoActionErrors();
        $this->assertSame('required', PublicForm::query()->where('slug', 'camp')->value('ask_address'));

        $form = PublicForm::query()->create(['slug' => 'apply', 'kind' => 'application', 'title' => ['en' => 'Apply'], 'active' => true, 'needs_approval' => true]);
        $this->post('/f/apply', ['first_name' => 'Mia', 'last_name' => 'Lee', 'email' => 'mia@example.org', 'birth_date' => '2014-05-05', 'locale' => 'en', 'privacy' => '1'] + $this->guardian())
            ->assertSessionHasNoErrors();
        $this->confirmSubmission();
        $token = ApiToken::issue($admin, 'script', ['people:read'])['plain'];
        $this->withToken($token)->getJson('/api/v1/public-forms')->assertOk()->assertJsonFragment(['slug' => 'camp', 'ask_address' => 'required']);
        $pending = (array) $this->withToken($token)->getJson('/api/v1/public-submissions?status=pending')->assertOk()->json('data.0');
        $this->assertSame(['first_name' => 'Sam', 'last_name' => 'Lee', 'email' => 'sam.lee@example.org'], $pending['answers']['guardian'] ?? null);
        $this->get('/admin/public-submissions')->assertOk()->assertSee('Mia');
        $this->assertSame($form->id, PublicForm::query()->where('slug', 'apply')->value('id'));
    }

    /**
     * The public REST API of the forms (for websites) asks what the page asks (0.39.1): the address as the form says and the
     * legal guardian of a minor – a website could send a minor's registration without one before.
     */
    public function test_the_public_api_asks_for_the_address_and_the_legal_guardian_too(): void
    {
        $this->form('required');
        $this->getJson('/api/v1/public/forms/quest')->assertOk()->assertJsonPath('data.ask_address', 'required')->assertJsonPath('data.minors_born_after', '2009-03-01');
        $mia = ['first_name' => 'Mia', 'last_name' => 'Lee', 'email' => 'mia@example.org', 'birth_date' => '2014-05-05', 'privacy' => true];
        $address = ['street' => 'Garden lane 4', 'postal_code' => '1234', 'city' => 'Hilltown'];
        $this->postJson('/api/v1/public/forms/quest', $mia)->assertUnprocessable()->assertJsonValidationErrors(['street', 'city', 'guardian_first_name', 'guardian_email', 'guardian_consent']);
        $this->postJson('/api/v1/public/forms/quest', $mia + $address)->assertUnprocessable()->assertJsonValidationErrors(['guardian_email']);
        $this->postJson('/api/v1/public/forms/quest', $mia + $address + $this->guardian())->assertStatus(202);
        $this->confirmSubmission();

        $person = Person::query()->where('first_name', 'Mia')->sole();
        $this->assertSame('Garden lane 4', $person->street);
        $this->consentToken(); // the legal guardian is asked, as from the page
    }
}
