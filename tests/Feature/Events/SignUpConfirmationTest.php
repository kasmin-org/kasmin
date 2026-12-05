<?php

namespace Tests\Feature\Events;

use App\Mail\ConfirmSignUpMail;
use App\Mail\LoginLinkMail;
use App\Models\AuditEvent;
use App\Models\NotificationEvent;
use App\Models\Person;
use App\Models\RememberedDevice;
use App\Models\SignUp;
use App\Support\Auth\LoginLinks;
use App\Support\Auth\Logins;
use App\Support\Install\Defaults;
use App\Support\Mail\MailLinks;
use App\Support\People\SignUps;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * 02b (f): the confirmation mail of a sign-up carries a code like the login mail (subject, block, only in the browser that
 * signed up; the link anywhere), and confirming logs the person in.
 */
class SignUpConfirmationTest extends TestCase
{
    use RefreshDatabase;

    private string $formUrl = '';

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->formUrl = $this->openSignUp()->url();
    }

    /** This browser signs up; returns the confirmation mail. */
    private function signUp(string $email = 'robin@example.org'): ConfirmSignUpMail
    {
        Mail::fake();
        $this->post($this->formUrl, ['first_name' => 'Robin', 'last_name' => 'Example', 'email' => $email, 'privacy' => '1', 'age_confirmed' => '1'])
            ->assertRedirect('/login/code');
        $sent = null;
        Mail::assertSent(ConfirmSignUpMail::class, function (ConfirmSignUpMail $mail) use (&$sent) {
            $sent = $mail;

            return true;
        });
        $this->assertInstanceOf(ConfirmSignUpMail::class, $sent);

        return $sent;
    }

    private function otherBrowser(): void
    {
        auth()->forgetGuards();
        $this->flushSession();
    }

    public function test_the_mail_has_the_code_in_the_subject_and_in_a_block(): void
    {
        config(['app.url' => 'https://demo-en.example.org']); // the public address of the installation
        $mail = $this->signUp();
        $this->assertNotNull($mail->code);
        $this->assertSame('Confirmation code '.$mail->code.' and confirmation link for demo-en.example.org', $mail->envelope()->subject);
        app()->setLocale('de');
        $this->assertSame('Bestätigungs-Code '.$mail->code.' und Bestätigungs-Link für demo-en.example.org', $mail->envelope()->subject);
        app()->setLocale('en');
        $this->assertMatchesRegularExpression('/data-login-code[^>]*>.*monospace.*letter-spacing: 6px.*>'.preg_quote((string) $mail->code, '/').'</s', $mail->render());
        $this->assertStringNotContainsString((string) $mail->code, (string) SignUp::query()->sole()->getRawOriginal('data'), 'encrypted, and only its hash');
    }

    public function test_the_page_after_the_form_says_link_or_code(): void
    {
        $this->signUp();
        $this->get('/login/code')->assertOk()->assertSee('Please confirm your e-mail address')->assertSeeHtml('You have to <strong>either</strong> click the link in the e-mail <strong>OR</strong> enter the code here.')->assertSeeHtml('name="code"');
        // The same page for a known address (a login mail went out instead): nobody learns whether it was known.
        self::loginAddress(Person::factory()->create(), 'kim@example.org');
        $this->otherBrowser();
        $this->post($this->formUrl, ['first_name' => 'Kim', 'last_name' => 'Example', 'email' => 'kim@example.org', 'privacy' => '1', 'age_confirmed' => '1']);
        $this->get('/login/code')->assertOk()->assertSee('Please confirm your e-mail address');
        Mail::assertSent(LoginLinkMail::class, fn (LoginLinkMail $mail) => $mail->code !== null);
    }

    public function test_the_code_confirms_and_logs_in_only_in_the_browser_that_signed_up(): void
    {
        $mail = $this->signUp();
        $session = session()->all();

        // Another browser: refused, nothing created.
        $this->otherBrowser();
        session()->put('sign_up', $session['sign_up']);
        $this->post('/login/code', ['email' => 'robin@example.org', 'code' => $mail->code])->assertSessionHasErrors('code');
        $this->assertNull(Logins::find('robin@example.org'));
        $this->assertSame('other_browser', AuditEvent::query()->where('action', 'login.failed')->latest('id')->value('meta')['reason'] ?? null);

        // A wrong code in the right browser: refused.
        $this->otherBrowser();
        session()->put($session);
        $this->post('/login/code', ['email' => 'robin@example.org', 'code' => 'ZZZ-ZZZ'])->assertSessionHasErrors('code');

        // The right one: confirmed, logged in, to the portal, remembered like every full portal login.
        $this->post('/login/code', ['email' => 'robin@example.org', 'code' => strtolower((string) $mail->code)])->assertRedirect(route('portal'));
        $person = self::loginOf('robin@example.org');
        $this->assertAuthenticatedAs($person);
        $this->assertSame(0, SignUp::query()->count());
        $this->assertSame(1, RememberedDevice::query()->where('person_id', $person->id)->count());
        $this->assertSame('sign_up_code', AuditEvent::query()->where('action', 'login.succeeded')->latest('id')->value('meta')['method'] ?? null);
    }

    /**
     * Review before 0.52: the wrong codes count per address, not per sign-up – a new sign-up (a new mail with a new code) gives no
     * five more guesses. The link keeps working.
     */
    public function test_wrong_codes_count_for_all_sign_ups_of_an_address(): void
    {
        $this->signUp();
        for ($i = 0; $i < SignUps::CODE_FAILURES; $i++) {
            $this->post('/login/code', ['email' => 'robin@example.org', 'code' => 'ZZZ-ZZ'.$i])->assertSessionHasErrors('code');
        }
        $second = $this->signUp();
        $this->post('/login/code', ['email' => 'robin@example.org', 'code' => (string) $second->code])->assertSessionHasErrors('code');
        $this->assertNull(Logins::find('robin@example.org'));
        $this->assertGuest();

        $this->otherBrowser();
        $this->post((string) parse_url($second->url, PHP_URL_PATH))->assertRedirect(route('portal'));
        $this->assertAuthenticatedAs(self::loginOf('robin@example.org'));
    }

    /** Review before 0.52: the confirmation link is on the address of the installation, whatever host the form was sent to. */
    public function test_the_confirmation_link_is_on_the_address_of_the_installation(): void
    {
        config(['app.url' => 'https://camp.example.org']);
        Mail::fake();
        $this->post('http://evil.example'.parse_url($this->formUrl, PHP_URL_PATH), ['first_name' => 'Robin', 'last_name' => 'Example', 'email' => 'robin@example.org', 'privacy' => '1', 'age_confirmed' => '1'])
            ->assertRedirect();
        Mail::assertSent(ConfirmSignUpMail::class, fn (ConfirmSignUpMail $mail) => str_starts_with($mail->url, 'https://camp.example.org/') && str_ends_with((string) $mail->envelope()->subject, 'camp.example.org'));
    }

    /**
     * Review after 0.52: confirming notifies the administrators by mail; its link is on the address of the installation, not on the
     * host the confirming request named (a stranger signs up and confirms with "Host: evil.example").
     */
    public function test_the_notification_of_the_administrators_is_on_the_address_of_the_installation(): void
    {
        config(['app.url' => 'https://camp.example.org']);
        $mail = $this->signUp();
        $this->otherBrowser();
        $this->post('http://evil.example'.parse_url($mail->url, PHP_URL_PATH))->assertRedirect();
        $event = NotificationEvent::query()->where('topic', 'registrations')->sole();
        $this->assertStringStartsWith('https://camp.example.org/admin/people/', (string) $event->url);
        $this->assertSame('https://elsewhere.example/x', MailLinks::absolute('https://elsewhere.example/x'), 'other addresses stay');
    }

    public function test_the_link_confirms_and_logs_in_in_any_browser(): void
    {
        $mail = $this->signUp();
        $this->otherBrowser();
        $this->get((string) parse_url($mail->url, PHP_URL_PATH))->assertOk();
        $this->assertNull(Logins::find('robin@example.org'), 'opening the link confirms nothing');
        $this->post((string) parse_url($mail->url, PHP_URL_PATH))->assertRedirect(route('portal'));
        $this->assertAuthenticatedAs(self::loginOf('robin@example.org'));
        $this->get(route('portal'))->assertOk();
    }

    public function test_a_confirmation_where_somebody_else_is_logged_in_confirms_and_offers_the_choice(): void
    {
        $mail = $this->signUp();
        $kim = self::loginAddress(Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Example']), 'kim@example.org');

        $this->otherBrowser();
        $this->actingAs($kim)->post((string) parse_url($mail->url, PHP_URL_PATH))->assertOk()
            ->assertSee('This confirmation belongs to Robin Example; Kim Example is logged in in this browser.')
            ->assertSee('Enter the code in the other browser')
            ->assertDontSee('Log in here in this browser instead')->assertSee('Log out first'); // 19B: signed up in another browser
        $robin = self::loginOf('robin@example.org');
        $this->assertNotNull($robin->contactPoints()->where('value', 'robin@example.org')->value('verified_at'), 'the address is confirmed anyway');
        $this->assertAuthenticatedAs($kim);
        $this->assertTrue(AuditEvent::query()->where('action', 'login.link_other_person_shown')->exists());
    }

    public function test_the_code_shown_on_the_choice_works_in_the_browser_that_signed_up_and_the_button_switches(): void
    {
        $mail = $this->signUp();
        $session = session()->all();
        $kim = self::loginAddress(Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Example']), 'kim@example.org');

        $this->otherBrowser();
        $page = (string) $this->actingAs($kim)->post((string) parse_url($mail->url, PHP_URL_PATH))->assertOk()->getContent();
        $this->assertSame(1, preg_match('/data-login-code>([0-9A-Z]{3}-[0-9A-Z]{3})</', $page, $m));

        // In the browser that signed up: the sign-up is confirmed, the shown code is a login code bound to it.
        $this->otherBrowser();
        session()->put($session);
        $this->post('/login/code', ['email' => 'robin@example.org', 'code' => $m[1] ?? ''])->assertRedirect(route('portal'));
        $this->assertAuthenticatedAs(self::loginOf('robin@example.org'));
    }

    public function test_log_in_here_instead_after_a_confirmation(): void
    {
        $kim = self::loginAddress(Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Example']), 'kim@example.org');
        // 19B: confirmed in another browser where Kim is logged in – no switch, only the hint to log out first.
        $other = $this->signUp('sam@example.org');
        $this->otherBrowser();
        $elsewhere = (string) $this->actingAs($kim)->post((string) parse_url($other->url, PHP_URL_PATH))->getContent();
        $this->assertStringNotContainsString('/switch', $elsewhere);
        $this->assertStringContainsString('data-log-out-first', $elsewhere);

        // In the browser that signed up (Kim logged in there meanwhile): "Log in here instead".
        $this->otherBrowser();
        $mail = $this->signUp();
        $session = session()->all();
        $this->otherBrowser();
        session()->put($session);
        $page = (string) $this->actingAs($kim)->post((string) parse_url($mail->url, PHP_URL_PATH))->getContent();
        $this->assertSame(1, preg_match('#/login/link/([A-Za-z0-9]+)/switch#', $page, $link));
        $this->post('/login/link/'.($link[1] ?? '').'/switch')->assertRedirect(route('portal'));
        $this->assertAuthenticatedAs(self::loginOf('robin@example.org'));
    }

    public function test_a_sign_up_through_the_api_has_no_code(): void
    {
        config(['app.url' => 'https://demo-en.example.org']);
        $mail = new ConfirmSignUpMail('Robin Example', MailLinks::route('register.confirm', 'x'), 3);
        $this->assertStringNotContainsString('data-login-code', $mail->render());
        $this->assertStringNotContainsString('code', strtolower($mail->envelope()->subject ?? ''));
        // 30B: the subject names the host, as the one with a code does.
        $this->assertSame('Confirmation link for demo-en.example.org', $mail->envelope()->subject);
        app()->setLocale('de');
        $this->assertSame('Bestätigungs-Link für demo-en.example.org', $mail->envelope()->subject);
        app()->setLocale('en');
        $this->assertNull(app(LoginLinks::class)->issue(self::loginAddress(Person::factory()->create(), 'x@example.org'))['code']);
    }
}
