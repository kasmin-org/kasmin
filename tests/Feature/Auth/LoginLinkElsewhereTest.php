<?php

namespace Tests\Feature\Auth;

use App\Mail\LoginLinkMail;
use App\Models\AuditEvent;
use App\Models\LoginToken;
use App\Models\Person;
use App\Models\RememberedDevice;
use App\Support\Auth\LoginLinks;
use App\Support\Install\Defaults;
use Illuminate\Contracts\Session\Session;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 02b (d, e): the code in the subject of the login mail, valid only in the browser that asked for it; a login link opened
 * in a browser where somebody else is logged in.
 */
class LoginLinkElsewhereTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
    }

    private function person(string $first, string $email): Person
    {
        return self::loginAddress(Person::factory()->create(['first_name' => $first, 'last_name' => 'Example', 'locale' => 'en']), $email);
    }

    /** This browser asks for a login mail; returns the mail. */
    private function requestMail(string $email): LoginLinkMail
    {
        Mail::fake();
        $this->post('/login', ['email' => $email])->assertRedirect('/login/code');
        $sent = null;
        Mail::assertSent(LoginLinkMail::class, function (LoginLinkMail $mail) use (&$sent) {
            $sent = $mail;

            return true;
        });
        $this->assertInstanceOf(LoginLinkMail::class, $sent);

        return $sent;
    }

    private function path(LoginLinkMail $mail): string
    {
        return (string) parse_url($mail->url, PHP_URL_PATH);
    }

    /** Another browser: no session of its own yet. */
    private function otherBrowser(): void
    {
        auth()->forgetGuards();
        $this->flushSession();
    }

    public function test_the_subject_carries_the_code_and_the_host_of_the_public_address(): void
    {
        config(['app.url' => 'https://demo-de.example.org']); // the public address of the installation
        $this->person('Robin', 'robin@example.org');
        $mail = $this->requestMail('robin@example.org');
        $this->assertNotNull($mail->code);
        $this->assertMatchesRegularExpression('/^[0-9A-HJ-NP-RTV-Z]{3}-[0-9A-HJ-NP-RTV-Z]{3}$/', $mail->code);
        $this->assertSame('Login code '.$mail->code.' and login link for demo-de.example.org', $mail->envelope()->subject);

        app()->setLocale('de');
        $this->assertSame('Anmelde-Code '.$mail->code.' und Anmelde-Link für demo-de.example.org', $mail->envelope()->subject);
    }

    public function test_the_body_shows_the_code_in_a_block_with_a_hint_where_to_enter_it(): void
    {
        $this->person('Robin', 'robin@example.org');
        $mail = $this->requestMail('robin@example.org');
        $html = $mail->render();
        $this->assertMatchesRegularExpression('/data-login-code[^>]*>.*monospace.*letter-spacing: 6px.*>'.preg_quote((string) $mail->code, '/').'</s', $html);
        $this->assertStringContainsString('in the same browser in which you requested the login', $html);
        $text = view('mail.login-link-text', ['name' => 'Robin', 'url' => $mail->url, 'code' => $mail->code, 'minutes' => 30])->render();
        $this->assertStringContainsString('Your login code:', $text);
        $this->assertStringContainsString('    '.$mail->code, $text);
    }

    public function test_the_code_works_only_in_the_browser_that_asked_and_the_link_anywhere(): void
    {
        $robin = $this->person('Robin', 'robin@example.org');
        $mail = $this->requestMail('robin@example.org');
        $secret = session(LoginLinks::BROWSER_KEY);
        $this->assertIsString($secret);
        $this->assertNotNull(LoginToken::query()->latest('id')->value('browser_hash'));

        // Seen on the lock screen and typed into another browser: refused, not counted as a guess.
        $this->otherBrowser();
        $this->post('/login/code', ['email' => 'robin@example.org', 'code' => $mail->code])
            ->assertSessionHasErrors(['code' => __('auth_link.code_other_browser')]);
        $this->assertGuest();
        $this->assertSame('other_browser', AuditEvent::query()->where('action', 'login.failed')->latest('id')->value('meta')['reason'] ?? null);

        // In the browser that asked it works.
        $this->otherBrowser();
        session()->put(LoginLinks::BROWSER_KEY, $secret);
        $this->post('/login/code', ['email' => 'robin@example.org', 'code' => $mail->code])->assertRedirect('/portal');
        $this->assertAuthenticatedAs($robin);

        // The link of a second mail works in any browser.
        auth()->logout();
        $second = $this->requestMail('robin@example.org');
        $this->otherBrowser();
        $this->post($this->path($second))->assertRedirect('/portal');
        $this->assertAuthenticatedAs($robin);
    }

    public function test_mails_nobody_asked_for_in_a_browser_carry_only_the_link(): void
    {
        $robin = $this->person('Robin', 'robin@example.org');
        ['token' => $token, 'code' => $code, 'model' => $model] = app(LoginLinks::class)->issue($robin, sentTo: 'robin@example.org');
        $this->assertNull($code);
        $this->assertNull($model->getAttribute('code_hash'));
        $mail = new LoginLinkMail('Robin', route('login.link', $token), null, 30);
        $this->assertSame('Login link for localhost', $mail->envelope()->subject);
        $this->assertStringNotContainsString('data-login-code', $mail->render());
        $this->assertStringNotContainsString('Your login code', view('mail.login-link-text', ['name' => 'Robin', 'url' => $mail->url, 'code' => null, 'minutes' => 30])->render());
    }

    public function test_a_link_where_somebody_else_is_logged_in_shows_the_page_and_uses_nothing(): void
    {
        $this->person('Robin', 'robin@example.org');
        $kim = $this->person('Kim', 'kim@example.org');
        $mail = $this->requestMail('robin@example.org');
        $secret = session(LoginLinks::BROWSER_KEY);

        // The link opened on a computer where Kim is logged in.
        $this->otherBrowser();
        $this->actingAs($kim)->get($this->path($mail))->assertOk()
            ->assertSee('This login link belongs to Robin Example; Kim Example is logged in in this browser.')
            ->assertSee('Enter the code in the other browser')
            ->assertSee((string) $mail->code)
            // 19B: asked for in another browser – no switch, only the hint to log out first.
            ->assertDontSee('Log in here in this browser instead')->assertDontSeeHtml(route('login.link.switch', basename($this->path($mail))))
            ->assertSee('Log out first')->assertSee('first log Kim Example out (menu → Log out), then open the link again');
        $this->assertAuthenticatedAs($kim);
        // Nor does a POST of the button switch.
        $this->post(route('login.link.switch', basename($this->path($mail))))->assertRedirect(route('login.link', basename($this->path($mail))));
        $this->assertAuthenticatedAs($kim);
        $this->assertTrue(AuditEvent::query()->where('action', 'login.switch_refused')->exists());
        $this->assertNull(LoginToken::query()->latest('id')->value('used_at'), 'showing the page uses nothing');
        $this->assertTrue(AuditEvent::query()->where('action', 'login.link_other_person_shown')->exists());
        // A plain POST of the link does not log Kim out either: back to the page.
        $this->post($this->path($mail))->assertRedirect(route('login.link', basename($this->path($mail))));
        $this->assertAuthenticatedAs($kim);

        // The code shown there works in the browser that asked for the mail.
        $this->otherBrowser();
        session()->put(LoginLinks::BROWSER_KEY, $secret);
        $this->post('/login/code', ['email' => 'robin@example.org', 'code' => $mail->code])->assertRedirect('/portal');
    }

    public function test_the_switch_needs_a_login_mail_asked_for_before_the_other_person_logged_in_here(): void
    {
        // 19B as the documentation describes it: the login page only opens while nobody is logged in, so a login mail that may
        // switch was asked for in this browser before the other person logged in here.
        $robin = $this->person('Robin', 'robin@example.org');
        $kim = $this->person('Kim', 'kim@example.org');
        $mail = $this->requestMail('robin@example.org');
        ['token' => $kimLink] = app(LoginLinks::class)->issue($kim);
        $this->post('/login/link/'.$kimLink)->assertRedirect('/portal');
        $this->assertAuthenticatedAs($kim);

        // Logged in, this browser cannot ask for another login mail.
        $tokens = LoginToken::query()->count();
        $this->post('/login', ['email' => 'robin@example.org'])->assertRedirect();
        $this->assertSame($tokens, LoginToken::query()->count());

        $this->get($this->path($mail))->assertOk()->assertSee('Log in here in this browser instead')->assertDontSee('Log out first');
        $this->post(route('login.link.switch', basename($this->path($mail))))->assertRedirect('/portal');
        $this->assertAuthenticatedAs($robin);
    }

    public function test_log_in_here_instead_logs_out_the_other_person(): void
    {
        $robin = $this->person('Robin', 'robin@example.org');
        $kim = $this->person('Kim', 'kim@example.org');
        ['token' => $kimLink] = app(LoginLinks::class)->issue($kim);
        $this->post('/login/link/'.$kimLink)->assertRedirect('/portal'); // Kim, remembered on this computer
        $this->assertSame([$kim->id], RememberedDevice::query()->pluck('person_id')->all());
        // Robin asks for a login mail in this browser, where Kim is logged in (19B: only then the switch).
        ['token' => $token] = app(LoginLinks::class)->issue($robin, browser: LoginLinks::browser(app(Session::class)));

        auth()->forgetGuards();
        $this->get('/login/link/'.$token)->assertOk()->assertSee('Robin Example')->assertSee('Log in here in this browser instead')->assertDontSee('Log out first');
        $this->post(route('login.link.switch', $token))->assertRedirect('/portal')
            ->assertSessionHas('status', 'Kim Example was logged out; Robin Example is now logged in.');
        $this->assertAuthenticatedAs($robin);
        // Kim's remembered device of this browser ended; Robin's is new (the cookie is replaced).
        $this->assertSame([$robin->id], RememberedDevice::query()->pluck('person_id')->all());
        $this->assertTrue(AuditEvent::query()->where('action', 'login.switched')->where('subject_id', $robin->id)->exists());
        $this->assertTrue(AuditEvent::query()->where('action', 'logout')->where('subject_id', $kim->id)->exists());
        $this->assertNotNull(LoginToken::query()->whereNotNull('used_at')->latest('id')->first());

        // Used once: the same link again shows that it is no longer valid.
        auth()->forgetGuards();
        $this->get('/login/link/'.$token)->assertOk()->assertSee(__('auth_link.invalid'));
        $this->assertAuthenticatedAs($robin);
    }

    public function test_the_same_person_simply_goes_on(): void
    {
        $robin = $this->person('Robin', 'robin@example.org');
        ['token' => $token] = app(LoginLinks::class)->issue($robin);
        $this->actingAs($robin)->get('/login/link/'.$token)->assertRedirect('/portal');
        $this->post('/login/link/'.$token)->assertRedirect('/portal');
        $this->assertNull(LoginToken::query()->latest('id')->value('used_at'));
    }

    public function test_a_limited_login_of_the_same_person_becomes_full_with_a_login_link(): void
    {
        $robin = $this->person('Robin', 'robin@example.org');
        ['token' => $mailLink] = app(LoginLinks::class)->issue($robin, 'mail_link', 'limited');
        $this->post('/login/link/'.$mailLink)->assertRedirect('/portal');
        $this->assertSame('limited', session('login_scope'));
        // Another mail link changes nothing; a login link asks for the click and gives the full login.
        ['token' => $other] = app(LoginLinks::class)->issue($robin, 'mail_link', 'limited');
        auth()->forgetGuards();
        $this->get('/login/link/'.$other)->assertRedirect('/portal');
        ['token' => $full] = app(LoginLinks::class)->issue($robin);
        auth()->forgetGuards();
        $this->get('/login/link/'.$full)->assertOk()->assertSee('Continue');
        $this->post('/login/link/'.$full)->assertRedirect('/portal');
        $this->assertSame('full', session('login_scope'));
    }

    public function test_mail_links_work_the_same_but_without_a_code(): void
    {
        $robin = $this->person('Robin', 'robin@example.org');
        $kim = $this->person('Kim', 'kim@example.org');
        ['token' => $token] = app(LoginLinks::class)->issue($robin, 'mail_link', 'limited');
        LoginLinks::browser(app(Session::class)); // also in the browser that asked for something before
        $this->actingAs($kim)->get('/login/link/'.$token)->assertOk()
            ->assertSee('This login link belongs to Robin Example')
            ->assertDontSee('Enter the code in the other browser')
            ->assertSee('open the link in another browser')
            // 19B: a long link of a mail never switches – only the hint to log out first.
            ->assertDontSee('Log in here in this browser instead')->assertSee('A link in a notification never logs in somebody else here');
        $this->post(route('login.link.switch', $token))->assertRedirect(route('login.link', $token));
        $this->assertAuthenticatedAs($kim);
        $this->assertNull(LoginToken::query()->latest('id')->value('used_at'));

        // Logged out first, the link logs Robin in as before.
        $this->post('/logout');
        auth()->forgetGuards();
        $this->post('/login/link/'.$token)->assertRedirect('/portal');
        $this->assertAuthenticatedAs($robin);
        $this->assertSame('limited', session('login_scope'));
        $this->assertSame(0, RememberedDevice::query()->where('person_id', $robin->id)->count(), 'mail links are never remembered');
    }

    public function test_the_switch_needs_post_with_the_form_token(): void
    {
        $robin = $this->person('Robin', 'robin@example.org');
        ['token' => $token] = app(LoginLinks::class)->issue($robin);
        $this->get('/login/link/'.$token.'/switch')->assertStatus(405);
        $this->assertNull(LoginToken::query()->latest('id')->value('used_at'));
    }

    public function test_the_migration_adds_the_column_once(): void
    {
        $this->assertTrue(Schema::hasColumn('login_tokens', 'browser_hash'));
        $migration = require database_path('migrations/2028_01_02_000300_bind_login_codes_to_the_browser.php');
        $migration->up(); // again: nothing happens
        $this->assertTrue(Schema::hasColumn('login_tokens', 'browser_hash'));
    }
}
