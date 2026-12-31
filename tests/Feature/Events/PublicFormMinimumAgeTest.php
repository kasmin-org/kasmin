<?php

namespace Tests\Feature\Events;

use App\Filament\Resources\PublicForms\Pages\ListPublicForms;
use App\Mail\ConfirmSignUpMail;
use App\Mail\ConfirmSubmissionMail;
use App\Models\ApiToken;
use App\Models\Event;
use App\Models\MembershipType;
use App\Models\Participation;
use App\Models\Person;
use App\Models\PublicForm;
use App\Models\PublicSubmission;
use App\Models\Role;
use App\Support\Install\Defaults;
use App\Support\People\Children;
use App\Support\People\CoreFields;
use App\Support\People\EventMemberships;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Every public form has a minimum age – new forms the age at which guardianships end (18 by default). Who is
 * younger is not taken: "Please let your legal guardian register you", with a link to the login of the portal. Forms
 * without a date of birth (newsletter, sign-up) ask for a tick "I am at least … years old". The way of 0.37 (minors name a
 * legal guardian, who confirms by mail) is gone. The address of the form becomes the address of the person.
 * The example of docs/events/registration.md: Mia (12) and Alex (36) send the form of the vision quest.
 */
class PublicFormMinimumAgeTest extends TestCase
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
        $this->event->roles()->create(['role_key' => 'guest', 'name' => 'Guest', 'capacity' => 20, 'min_age' => 10, 'registered_by' => 'self']);
    }

    /** @param  array<string, mixed>  $more */
    private function form(string $address = 'no', array $more = []): PublicForm
    {
        return PublicForm::query()->create(['slug' => 'quest', 'kind' => 'event', 'event_id' => $this->event->id, 'role_key' => 'guest', 'title' => 'Vision quest',
            'active' => true, 'ask_address' => $address] + $more);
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

    /** @return array<string, string> Alex, 36 */
    private function adult(): array
    {
        return ['birth_date' => '1990-05-05', 'first_name' => 'Alex', 'email' => 'alex@example.org'];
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

    public function test_a_new_form_has_the_age_of_majority_as_minimum_age_and_younger_people_are_refused(): void
    {
        $form = $this->form();
        $this->assertSame(18, $form->refresh()->min_age, 'the age at which guardianships end');
        $this->get('/f/quest')->assertOk()->assertSee('This form is for people aged 18 or older. Children are registered by their legal guardian in the portal.')->assertDontSeeHtml('guardian_email');

        // Mia (12): not taken – nothing is sent, the page says what to do and links to the login of the portal.
        $this->submit()->assertSessionHasErrors(['too_young' => 'This form is for people aged 18 or older. Please let your legal guardian register you.']);
        Mail::assertNothingSent();
        $this->assertSame(0, PublicSubmission::query()->count());
        $this->followingRedirects()->submit()->assertSee('To the login of the portal (for your legal guardian)')->assertSeeHtml('href="'.route('login').'"');
        // Fields of a legal guardian (0.37) are ignored: they do not make a minor old enough.
        $this->submit(['guardian_first_name' => 'Sam', 'guardian_last_name' => 'Lee', 'guardian_email' => 'sam@example.org', 'guardian_consent' => '1'])->assertSessionHasErrors('too_young');

        // On the 18th birthday the person is old enough; the day before not.
        $this->travel(61)->seconds(); // at most 5 forms a minute
        $this->submit(['birth_date' => '2009-03-02', 'first_name' => 'Kai'])->assertSessionHasErrors('too_young');
        $this->submit(['birth_date' => '2009-03-01', 'first_name' => 'Kai'])->assertSessionHasNoErrors();
        $this->submit($this->adult())->assertSessionHasNoErrors();
        $this->assertSame(2, PublicSubmission::query()->count());
    }

    public function test_without_children_and_legal_guardians_nobody_is_sent_to_a_legal_guardian(): void
    {
        // A club without children (switch off) has no legal guardians who could register anybody in the
        // portal; the form said "Children are registered by their legal guardian in the portal" and sent a 16-year-old there.
        Children::set(false, 'test');
        $this->form();
        $this->get('/f/quest')->assertOk()->assertSee('This form is for people aged 18 or older.')->assertDontSee('legal guardian');
        $this->submit(['birth_date' => '2011-01-01'])->assertSessionHasErrors(['too_young' => 'This form is for people aged 18 or older.']);
        $this->followingRedirects()->submit(['birth_date' => '2011-01-01'])->assertDontSee('legal guardian')->assertDontSee('To the login of the portal');
        Settings::set('newsletter_enabled', '1');
        PublicForm::query()->create(['slug' => 'news', 'kind' => 'newsletter', 'title' => 'News', 'active' => true, 'min_age' => 16]);
        $this->from('/f/news')->post('/f/news', ['first_name' => 'Mia', 'last_name' => 'Lee', 'email' => 'mia@example.org', 'locale' => 'en', 'privacy' => '1'])
            ->assertSessionHasErrors(['age_confirmed' => 'Please confirm that you are at least 16 years old.']);
    }

    public function test_the_minimum_age_is_chosen_per_form_and_0_takes_everybody(): void
    {
        $form = $this->form(more: ['min_age' => 10]);
        $this->get('/f/quest')->assertOk()->assertSee('people aged 10 or older');
        $this->submit(['birth_date' => '2018-01-01'])->assertSessionHasErrors('too_young');
        $this->submit()->assertSessionHasNoErrors(); // Mia is 12
        $this->confirmSubmission();
        $mia = Person::query()->where('first_name', 'Mia')->sole();
        $this->assertSame('registered', Participation::query()->where('person_id', $mia->id)->sole()->status);
        $this->assertSame(0, $mia->guardians()->count(), 'a form never links a legal guardian');
        $this->assertSame(0, DB::table('consents')->where('kind', 'guardian_consent')->count());

        $form->update(['min_age' => 0]);
        $this->get('/f/quest')->assertOk()->assertDontSee('people aged');
        $this->submit(['birth_date' => '2024-01-01', 'first_name' => 'Tiny', 'email' => 'tiny@example.org'])->assertSessionHasNoErrors();
    }

    public function test_the_minimum_age_is_checked_again_when_the_address_is_confirmed(): void
    {
        $form = $this->form(more: ['min_age' => 10]);
        $this->submit()->assertSessionHasNoErrors();
        $form->update(['min_age' => 14]); // raised before Mia confirms
        $this->confirmSubmission();
        $submission = PublicSubmission::query()->sole();
        $this->assertSame(['failed', 'This form is for people aged 14 or older. Please let your legal guardian register you.', null], [$submission->status, $submission->note, $submission->data]);
        $this->assertSame(0, Person::query()->where('first_name', 'Mia')->count());
        $this->assertDatabaseHas('audit_events', ['action' => 'public_form.too_young']);
    }

    /**
     * A child Kasmin knows (here 12, with its own login address) cannot pass the minimum age with an older date of birth on
     * the form: the link finds the known person, and its stored date of birth counts too. Nothing about it changes.
     */
    public function test_a_known_child_cannot_pass_the_minimum_age_with_another_date_of_birth(): void
    {
        $this->form(more: ['min_age' => 16]);
        $mia = Person::factory()->create(['first_name' => 'Mia', 'last_name' => 'Lee', 'birth_date' => '2014-05-05']);
        $mia->contactPoints()->create(['type' => 'email', 'value' => 'mia@example.org', 'verified_at' => now()]);
        $this->submit(['birth_date' => '1990-05-05'])->assertSessionHasNoErrors(); // the page cannot know her
        $this->confirmSubmission();

        $submission = PublicSubmission::query()->sole();
        $this->assertSame(['failed', 'This form is for people aged 16 or older. Please let your legal guardian register you.', null], [$submission->status, $submission->note, $submission->data]);
        $this->assertSame(0, Participation::query()->count(), 'not registered');
        $this->assertSame('2014-05-05', $mia->refresh()->birth_date?->toDateString());
        $this->assertSame(1, Person::query()->count(), 'no second person either');
    }

    public function test_forms_without_a_date_of_birth_ask_for_a_tick(): void
    {
        // The newsletter form: a tick "I am at least 16 years old".
        Settings::set('newsletter_enabled', '1');
        PublicForm::query()->create(['slug' => 'news', 'kind' => 'newsletter', 'title' => 'News', 'active' => true, 'min_age' => 16]);
        $this->get('/f/news')->assertOk()->assertSee('I am at least 16 years old.')->assertSeeHtml('name="age_confirmed"')->assertDontSeeHtml('name="birth_date"');
        $mail = ['first_name' => 'Mia', 'last_name' => 'Lee', 'email' => 'mia@example.org', 'locale' => 'en', 'privacy' => '1'];
        // A tick left empty asks to confirm – it does not assume a child (that text comes only with a date of birth).
        $this->from('/f/news')->post('/f/news', $mail)->assertSessionHasErrors(['age_confirmed' => 'Please confirm that you are at least 16 years old.']);
        $this->followingRedirects()->from('/f/news')->post('/f/news', $mail)->assertDontSee('Please let your legal guardian register you')
            ->assertDontSee('To the login of the portal')->assertSeeHtml('id="age_confirmed-error"');
        $this->from('/f/news')->post('/f/news', $mail + ['age_confirmed' => '1'])->assertSessionHasNoErrors();
        PublicForm::query()->where('slug', 'news')->update(['min_age' => 0]);
        $this->get('/f/news')->assertOk()->assertDontSeeHtml('name="age_confirmed"');

        // The sign-up form: the same tick.
        $signup = PublicForm::query()->where('kind', 'signup')->sole();
        $signup->update(['active' => true]);
        $this->assertSame(18, $signup->min_age);
        $this->get('/f/'.$signup->slug)->assertOk()->assertSee('I am at least 18 years old.');
        $data = ['first_name' => 'Robin', 'last_name' => 'Lee', 'email' => 'robin@example.org', 'privacy' => '1'];
        $this->from('/f/'.$signup->slug)->post('/f/'.$signup->slug, $data)->assertSessionHasErrors('age_confirmed');
        Mail::assertNotSent(ConfirmSignUpMail::class);
        $this->post('/f/'.$signup->slug, $data + ['age_confirmed' => '1'])->assertSessionHasNoErrors();
        Mail::assertSent(ConfirmSignUpMail::class);
    }

    public function test_the_address_is_optional_or_required_and_becomes_the_address_of_the_person(): void
    {
        $form = $this->form('required');
        $this->get('/f/quest')->assertOk()->assertSeeHtml('name="street"')->assertSeeHtml('name="city"');
        $this->submit($this->adult())->assertSessionHasErrors(['street', 'postal_code', 'city']);
        $form->update(['ask_address' => 'optional']);
        $this->submit($this->adult() + ['street' => 'Elm road 1'])->assertSessionHasErrors(['postal_code' => 'Please enter the postcode as well.', 'city' => 'Please enter the city as well.']); // all or nothing
        $this->submit($this->adult() + ['city' => 'Hilltown'])->assertSessionHasErrors(['street' => 'Please enter the street and number as well.']);
        $this->submit($this->adult() + ['street' => 'Elm road 1', 'postal_code' => '1234', 'city' => 'Hilltown', 'country' => 'de'])->assertSessionHasNoErrors();
        $this->confirmSubmission();
        $alex = Person::query()->where('first_name', 'Alex')->sole();
        $this->assertSame(['Elm road 1', '1234', 'Hilltown', 'DE'], [$alex->street, $alex->postal_code, $alex->city, $alex->country]);
        $form->update(['ask_address' => 'no']);
        $this->get('/f/quest')->assertDontSeeHtml('name="street"');
        $this->assertFalse($form->refresh()->asksAddress());
    }

    /** The form names the fixed fields by their own names and leaves out those hidden in the portal. */
    public function test_the_form_follows_the_names_and_the_hiding_of_the_fixed_fields(): void
    {
        $form = $this->form('required');
        CoreFields::update('first_name', ['name' => 'Given name']);
        CoreFields::update('mobile', ['portal' => 'hidden']);
        CoreFields::update('country', ['portal' => 'hidden']);
        $this->get('/f/quest')->assertOk()->assertSee('Given name')->assertDontSeeHtml('name="phone"')->assertSeeHtml('name="street"')->assertDontSeeHtml('name="country"');
        $this->getJson('/api/v1/public/forms/quest')->assertOk()->assertJsonPath('data.asks_phone', false)->assertJsonPath('data.asks_country', false)->assertJsonPath('data.ask_address', 'required');

        CoreFields::update('address', ['portal' => 'hidden']);
        CoreFields::update('birth_date', ['portal' => 'hidden']);
        $this->assertFalse($form->refresh()->asksAddress());
        $this->get('/f/quest')->assertOk()->assertDontSeeHtml('name="street"')->assertDontSeeHtml('name="birth_date"')->assertSeeHtml('name="age_confirmed"');
        $this->submit(['first_name' => 'Alex', 'email' => 'alex@example.org', 'age_confirmed' => '1', 'phone' => '+43 664 1234567', 'country' => 'de'])->assertSessionHasNoErrors();
        $this->confirmSubmission();
        $alex = Person::query()->where('first_name', 'Alex')->sole();
        $this->assertSame([null, null, null], [$alex->birth_date, $alex->mobile, $alex->country], 'what is not asked is not taken');
    }

    public function test_the_consent_to_a_membership_for_the_duration_comes_with_the_address(): void
    {
        // A role that makes non-members members for the duration of the event, in a form with the address.
        $type = MembershipType::query()->create(['name' => 'Quest member', 'pays_fee' => true, 'fee_cents' => 500]);
        $this->event->roles()->update(['event_membership_type_id' => $type->id, 'event_membership_fee_cents' => 500]);
        $this->form('required', ['min_age' => 10]);
        $this->get('/f/quest')->assertOk()->assertSeeHtml('name="membership_consent"')->assertSeeHtml('name="street"');
        $address = ['street' => 'Garden lane 4', 'postal_code' => '1234', 'city' => 'Hilltown'];
        $this->submit($address)->assertSessionHasErrors('membership_consent');
        $this->submit($address + ['membership_consent' => '1'])->assertSessionHasNoErrors();
        $this->confirmSubmission();

        $mia = Person::query()->where('first_name', 'Mia')->sole();
        $p = Participation::query()->where('person_id', $mia->id)->sole();
        $this->assertSame(['registered', 'Garden lane 4', $mia->id], [$p->status, $mia->street, (int) $p->membership_consent_by_id]);
        $this->assertSame($type->consentText(), $p->membership_consent_text);
        $this->assertSame([$type->id, '2027-07-01', '2027-07-04'], [(int) EventMemberships::of($p)?->membership_type_id, EventMemberships::of($p)?->getAttribute('starts_on')?->toDateString(), EventMemberships::of($p)?->getAttribute('ends_on')?->toDateString()]);
    }

    public function test_the_admin_interface_and_the_api_show_the_minimum_age(): void
    {
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $admin = self::loginAddress($person->id, 'admin@example.org');
        $this->actingAs($admin);
        Livewire::test(ListPublicForms::class)->callAction('create', ['kind' => 'event', 'slug' => 'camp', 'title' => 'Camp', 'event_id' => $this->event->id, 'role_key' => 'guest',
            'ask_address' => 'required', 'min_age' => 14, 'active' => true])->assertHasNoActionErrors();
        $this->assertSame(['required', 14], [PublicForm::query()->where('slug', 'camp')->value('ask_address'), (int) PublicForm::query()->where('slug', 'camp')->value('min_age')]);
        Livewire::test(ListPublicForms::class)->callAction('create', ['kind' => 'event', 'slug' => 'old', 'title' => 'Old', 'event_id' => $this->event->id, 'role_key' => 'guest',
            'min_age' => 120, 'active' => true])->assertHasActionErrors(['min_age']);
        Livewire::test(ListPublicForms::class)->assertSee('from 14');

        $token = ApiToken::issue($admin, 'script', ['people:read'])['plain'];
        $this->withToken($token)->getJson('/api/v1/public-forms')->assertOk()->assertJsonFragment(['slug' => 'camp', 'ask_address' => 'required', 'min_age' => 14]);
    }

    /** The public REST API of the forms (for websites) asks what the page asks: the address and the minimum age. */
    public function test_the_public_api_asks_for_the_address_and_the_minimum_age_too(): void
    {
        $this->form('required');
        $this->getJson('/api/v1/public/forms/quest')->assertOk()->assertJsonPath('data.ask_address', 'required')->assertJsonPath('data.min_age', 18)
            ->assertJsonPath('data.asks_birth_date', true)->assertJsonPath('data.asks_age_confirmation', false)->assertJsonPath('data.login_url', route('login'))
            ->assertJsonMissingPath('data.minors_born_after');
        $mia = ['first_name' => 'Mia', 'last_name' => 'Lee', 'email' => 'mia@example.org', 'birth_date' => '2014-05-05', 'privacy' => true];
        $address = ['street' => 'Garden lane 4', 'postal_code' => '1234', 'city' => 'Hilltown'];
        $this->postJson('/api/v1/public/forms/quest', $mia)->assertUnprocessable()->assertJsonValidationErrors(['street', 'city']);
        $this->postJson('/api/v1/public/forms/quest', $mia + $address)->assertUnprocessable()->assertJsonValidationErrors(['too_young']);
        $this->postJson('/api/v1/public/forms/quest', ['birth_date' => '1990-05-05', 'first_name' => 'Alex'] + $mia + $address)->assertStatus(202);
        $this->confirmSubmission();
        $this->assertSame('Garden lane 4', Person::query()->where('first_name', 'Alex')->sole()->street);
    }
}
