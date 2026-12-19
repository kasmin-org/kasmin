<?php

namespace Tests\Feature\Events;

use App\Models\Event;
use App\Models\PublicForm;
use App\Support\Input\EmailWithDomain;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Js;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * GUI review 12/2026 – the public forms:
 * - G2: messages below their field with the names the form shows ("Nachname", not "last name"), the field marked
 *   (aria-invalid, aria-describedby); "eva@x" is no e-mail address;
 * - G9: required fields have the red star, with a note above the form;
 * - G12: the browser checks a field when it is left (the script; the server checks again);
 * - G37: an empty tick "I am at least … years old" asks to confirm, in the form of address of the page ("Sie"); the text
 *   for children comes only with a date of birth that is too young.
 */
class PublicFormFieldMessagesTest extends TestCase
{
    use RefreshDatabase;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 12:00'));
        app(Defaults::class)->install('de');
        Settings::set('default_locale', 'de');
        app()->setLocale('de');
        Mail::fake();
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->event = Event::query()->create(['title' => 'Wanderwoche', 'starts_at' => '2027-07-01 09:00', 'ends_at' => '2027-07-04 16:00', 'status' => 'open']);
        $this->event->roles()->create(['role_key' => 'guest', 'name' => 'Guest', 'capacity' => 20, 'registered_by' => 'self']);
        PublicForm::query()->create(['slug' => 'wandern', 'kind' => 'event', 'event_id' => $this->event->id, 'role_key' => 'guest', 'title' => 'Wanderwoche',
            'active' => true, 'ask_address' => 'required']);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return TestResponse<Response>
     */
    private function send(array $data, string $url = '/f/wandern'): TestResponse
    {
        return $this->from($url)->post($url, $data + ['locale' => 'de']);
    }

    public function test_messages_stand_at_their_fields_with_the_names_the_form_shows(): void
    {
        $wrong = ['first_name' => 'Eva', 'last_name' => '', 'email' => 'eva@x', 'birth_date' => '1990-05-05', 'street' => 'Hauptstraße 1', 'postal_code' => '', 'city' => 'Wien'];
        $this->send($wrong)->assertSessionHasErrors([
            'last_name' => 'Das Feld Nachname ist ein Pflichtfeld.',
            'email' => 'Bitte geben Sie eine gültige E-Mail-Adresse an, z. B. name@example.org.',
            'privacy' => 'Bitte bestätigen Sie, dass Sie die Datenschutzerklärung gelesen haben.',
            'postal_code' => 'Das Feld PLZ ist ein Pflichtfeld.',
        ]);

        $page = $this->followingRedirects()->send($wrong)->assertOk();
        $page->assertSee('Bitte prüfen Sie die markierten Angaben.')->assertDontSee('last name')->assertDontSee('Das Feld privacy');
        // Each message in the paragraph below its field, which the field names and which marks it as wrong.
        $page->assertSeeHtml('<p id="last_name-error" class="mt-1 text-sm font-medium text-red-700 empty:hidden" data-field-error>Das Feld Nachname ist ein Pflichtfeld.</p>');
        $page->assertSeeHtml('<p id="email-error" class="mt-1 text-sm font-medium text-red-700 empty:hidden" data-field-error>Bitte geben Sie eine gültige E-Mail-Adresse an, z. B. name@example.org.</p>');
        $page->assertSeeHtml('id="privacy-error"')->assertSeeHtml('<p id="first_name-error" class="mt-1 text-sm font-medium text-red-700 empty:hidden" data-field-error></p>');
        $this->assertMatchesRegularExpression('/<input id="last_name" name="last_name"[^>]*aria-describedby="last_name-error"\s+aria-invalid="true"/', (string) $page->getContent());
        $this->assertDoesNotMatchRegularExpression('/<input id="first_name"[^>]*aria-invalid/', (string) $page->getContent());
        // What was typed stays, also the tick.
        $page->assertSeeHtml('value="Hauptstraße 1"');

        // With a real address and the tick, the form is taken.
        $this->send(['last_name' => 'Example', 'email' => 'eva@example.at', 'postal_code' => '1010', 'privacy' => '1'] + $wrong)->assertSessionHasNoErrors();
    }

    public function test_the_e_mail_address_needs_a_domain_with_a_dot(): void
    {
        foreach (['eva@x', 'eva@example', 'eva@example.a', 'eva example@example.org', 'eva@'] as $address) {
            $this->assertFalse(EmailWithDomain::valid($address), $address);
        }
        foreach (['eva@example.org', 'eva.maria@sub.example.co.at', 'jürgen@müller.de', ' eva@example.org '] as $address) {
            $this->assertTrue(EmailWithDomain::valid($address), $address);
        }
        // The sign-up (a public form of its own kind) checks the same.
        $signup = PublicForm::query()->where('kind', 'signup')->sole();
        $signup->update(['active' => true]);
        $this->send(['first_name' => 'Eva', 'last_name' => 'Example', 'email' => 'eva@x', 'privacy' => '1', 'age_confirmed' => '1'], '/f/'.$signup->slug)
            ->assertSessionHasErrors(['email' => 'Bitte geben Sie eine gültige E-Mail-Adresse an, z. B. name@example.org.']);
    }

    public function test_required_fields_are_marked_and_the_browser_checks_a_field_when_it_is_left(): void
    {
        $page = $this->get('/f/wandern')->assertOk();
        $page->assertSee('Felder mit * müssen ausgefüllt werden.');
        // Vorname, Nachname, E-Mail-Adresse, Geburtsdatum, Straße, PLZ, Ort and the consent to the privacy policy.
        $this->assertSame(8, substr_count((string) $page->getContent(), '<span class="text-red-700" aria-hidden="true"> *</span>'));
        // G12: the check of the browser – in the form, with the texts of the installation and the rule of the server.
        $page->assertSeeHtml('form.noValidate = true')->assertSeeHtml("addEventListener('blur'")
            ->assertSee('Bitte füllen Sie dieses Feld aus.')->assertSeeHtml(Js::from(EmailWithDomain::JS_PATTERN)->toHtml())
            ->assertSeeHtml('data-required-message="Bitte bestätigen Sie, dass Sie die Datenschutzerklärung gelesen haben."');
        // The optional address has no stars.
        PublicForm::query()->where('slug', 'wandern')->update(['ask_address' => 'optional']);
        $this->assertSame(5, substr_count((string) $this->get('/f/wandern')->getContent(), '<span class="text-red-700" aria-hidden="true"> *</span>'));
    }

    public function test_an_empty_age_tick_asks_to_confirm_and_children_are_addressed_like_everybody(): void
    {
        Settings::set('newsletter_enabled', '1');
        PublicForm::query()->create(['slug' => 'news', 'kind' => 'newsletter', 'title' => 'Newsletter', 'active' => true, 'min_age' => 16]);
        $data = ['first_name' => 'Eva', 'last_name' => 'Example', 'email' => 'eva@example.org', 'privacy' => '1'];
        $this->send($data, '/f/news')->assertSessionHasErrors(['age_confirmed' => 'Bitte bestätigen Sie, dass Sie mindestens 16 Jahre alt sind.']);
        $this->followingRedirects()->send($data, '/f/news')->assertSee('Bitte bestätigen Sie, dass Sie mindestens 16 Jahre alt sind.')
            ->assertDontSee('erziehungsberechtigten Person anmelden')->assertDontSee('Zur Anmeldung im Portal');

        // A date of birth under the minimum age: now the text for children – with "Sie", like the rest of the page.
        $this->travel(61)->seconds(); // at most 5 forms a minute
        $young = ['first_name' => 'Mia', 'last_name' => 'Example', 'email' => 'mia@example.org', 'birth_date' => '2014-05-05', 'street' => 'Hauptstraße 1', 'postal_code' => '1010', 'city' => 'Wien', 'privacy' => '1'];
        $this->send($young)->assertSessionHasErrors(['too_young' => 'Dieses Formular ist für Personen ab 18 Jahren. Bitte lassen Sie sich von Ihrer erziehungsberechtigten Person anmelden.']);
        $page = $this->followingRedirects()->send($young)->assertOk();
        $page->assertSeeHtml('<p id="birth_date-error" class="mt-1 text-sm font-medium text-red-700 empty:hidden" data-field-error>Dieses Formular ist für Personen ab 18 Jahren.')
            ->assertSee('Zur Anmeldung im Portal (für Ihre erziehungsberechtigte Person)')->assertDontSee('lass dich')->assertDontSee('deine');
        $this->assertMatchesRegularExpression('/<input type="text" inputmode="numeric" id="birth_date"[^>]*aria-describedby="birth_date-age birth_date-error"\s+aria-invalid="true"/', (string) $page->getContent());
    }

    public function test_the_embedded_form_shows_the_messages_at_the_fields_too(): void
    {
        // Embedded (?embed=1), the errors come with the page itself – no session in a frame.
        $page = $this->post('/f/wandern?embed=1', ['first_name' => 'Eva', 'last_name' => '', 'email' => 'eva@example.org', 'birth_date' => '1990-05-05', 'street' => 'A 1', 'postal_code' => '1010', 'city' => 'Wien', 'privacy' => '1', 'locale' => 'de'])->assertOk();
        $page->assertSeeHtml('<p id="last_name-error" class="mt-1 text-sm font-medium text-red-700 empty:hidden" data-field-error>Das Feld Nachname ist ein Pflichtfeld.</p>');
    }
}
