<?php

namespace Tests\Feature\Auth;

use App\Mail\LoginLinkMail;
use App\Models\AuditEvent;
use App\Models\Form;
use App\Models\LoginToken;
use App\Models\OutgoingMail;
use App\Models\Person;
use App\Models\Role;
use App\Support\Auth\LoginLinks;
use App\Support\Install\Defaults;
use App\Support\Install\MailTemplateDefaults;
use App\Support\Mail\Composer;
use App\Support\Mail\MailLinks;
use App\Support\People\Guardianships;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('kasmin:upgrade', ['--no-backup' => true])->run(); // @phpstan-ignore method.nonObject
        app(Defaults::class)->install('en');
    }

    private function guardian(string $email = 'guardian@example.org'): Person
    {
        $person = Person::factory()->create(['first_name' => 'Robin', 'last_name' => 'Example']);
        $person->contactPoints()->create(['type' => 'email', 'value' => $email, 'purposes' => ['login']]);

        return self::loginAddress($person->id, $email);
    }

    /**
     * A login mail as this browser asks for it: its code works here (02b).
     *
     * @return array{token: string, code: string|null, model: LoginToken}
     */
    private function issueHere(Person $person): array
    {
        return app(LoginLinks::class)->issue($person, browser: LoginLinks::browser(app('session.store')));
    }

    public function test_unknown_address_gets_the_same_answer_and_no_mail(): void
    {
        Mail::fake();
        $this->post('/login', ['email' => 'nobody@example.org'])->assertRedirect('/login/code');
        Mail::assertNothingSent();
    }

    /**
     * P27: an address Kasmin knows without the purpose "login" (e.g. of a merged duplicate) gets a short notice – once a day,
     * without the right address – and the page answers as for every other address. 79B: the notice goes into the mail queue
     * (the cron job sends it), never during the request – its time would show that the address is known.
     */
    public function test_a_known_address_without_login_gets_a_notice_once_a_day(): void
    {
        Mail::fake();
        $person = $this->guardian();
        $person->contactPoints()->create(['type' => 'email', 'value' => 'old@example.org', 'purposes' => ['information']]);
        $answer = $this->post('/login', ['email' => 'nobody@example.org']);
        $this->post('/login', ['email' => 'Old@Example.org'])->assertRedirect('/login/code')->assertSessionHas('status', session('status'));
        $this->assertSame($answer->headers->get('Location'), $this->post('/login', ['email' => 'old@example.org'])->headers->get('Location'));

        Mail::assertNothingSent(); // nothing during the request
        $notices = OutgoingMail::query()->where('to_address', 'old@example.org')->get();
        $this->assertCount(1, $notices);
        $notice = $notices->firstOrFail();
        $this->assertSame('queued', $notice->status);
        $this->assertSame('transactional', $notice->kind);
        $this->assertNull($notice->to_name, 'the mail names nobody');
        $this->assertStringContainsString('not possible with this address', $notice->html);
        $this->assertStringNotContainsString('guardian@example.org', $notice->html);
        $this->assertStringNotContainsString('Robin', $notice->html.$notice->subject);
        $this->assertSame(0, OutgoingMail::query()->where('to_address', 'nobody@example.org')->count());
        Mail::assertNotSent(LoginLinkMail::class);
        $this->assertTrue(AuditEvent::query()->where('action', 'login.no_login_address')->exists());

        // The next day once more.
        $this->travel(25)->hours();
        $this->post('/login', ['email' => 'old@example.org']);
        $this->assertSame(2, OutgoingMail::query()->where('to_address', 'old@example.org')->count());
    }

    /** 79B: the cron job sends the queued notice with its next run. */
    public function test_the_cron_job_sends_the_queued_notice(): void
    {
        $person = $this->guardian();
        $person->contactPoints()->create(['type' => 'email', 'value' => 'old@example.org', 'purposes' => ['information']]);
        $this->post('/login', ['email' => 'old@example.org'])->assertRedirect('/login/code');
        $this->assertSame('queued', OutgoingMail::query()->where('to_address', 'old@example.org')->value('status'));

        $this->artisan('kasmin:mail:send')->assertSuccessful(); // @phpstan-ignore method.nonObject
        $this->assertSame('sent', OutgoingMail::query()->where('to_address', 'old@example.org')->value('status'));
    }

    /**
     * Review before 0.52: whoever asks for a login mail chooses the Host header of the request. The link (and the host in the
     * subject) is on the address of the installation, never on that host – otherwise the token would go to a server of theirs.
     */
    public function test_the_link_of_a_login_mail_is_on_the_address_of_the_installation_not_on_the_host_of_the_request(): void
    {
        config(['app.url' => 'https://camp.example.org']);
        $this->guardian();
        Mail::fake();
        $this->post('http://evil.example/login', ['email' => 'guardian@example.org'])->assertRedirect();
        Mail::assertSent(LoginLinkMail::class, function (LoginLinkMail $mail) {
            $this->assertStringStartsWith('https://camp.example.org/login/link/', $mail->url);
            $this->assertStringEndsWith('login link for camp.example.org', (string) $mail->envelope()->subject);

            return true;
        });
    }

    public function test_magic_link_needs_a_click_and_works_once(): void
    {
        Mail::fake();
        $user = $this->guardian();
        $this->post('/login', ['email' => 'Guardian@Example.org'])->assertRedirect('/login/code');

        $url = null;
        Mail::assertSent(LoginLinkMail::class, function (LoginLinkMail $mail) use (&$url) {
            $url = $mail->url;

            return true;
        });
        $path = (string) parse_url((string) $url, PHP_URL_PATH);

        $this->get($path)->assertOk()->assertSee('Continue');
        $this->assertGuest();

        $this->post($path)->assertRedirect('/portal');
        $this->assertAuthenticatedAs($user);
        $event = AuditEvent::query()->where('action', 'login.succeeded')->firstOrFail();
        $this->assertSame('magic_link', $event->meta['method'] ?? null);
        $this->assertNotNull($event->meta['token_id'] ?? null);

        auth()->logout();
        $this->post($path)->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_cli_login_link_works_once_and_is_audited(): void
    {
        $user = self::loginAddress(Person::factory()->create()->id, 'robin@example.org');
        $this->artisan('kasmin:login-link', ['email' => 'nobody@example.org'])->assertExitCode(1); // @phpstan-ignore method.nonObject
        $this->artisan('kasmin:login-link', ['email' => 'Robin@Example.org'])->assertExitCode(0); // @phpstan-ignore method.nonObject
        $token = $user->loginTokens()->latest('id')->firstOrFail();
        $this->assertSame('cli', $token->purpose);
        $this->assertTrue(AuditEvent::query()->where('action', 'login.token_issued')->exists());

        // The plain token is only printed; issue a known one the same way to test the flow.
        ['token' => $plain] = app(LoginLinks::class)->issue($user, 'cli');
        $this->post('/login/link/'.$plain)->assertRedirect();
        $this->assertAuthenticatedAs($user);
        auth()->logout();
        $this->post('/login/link/'.$plain)->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_rate_limits_are_separate_per_purpose(): void
    {
        // Ten invalid link attempts must not block requesting a login link (own counter per purpose).
        for ($i = 0; $i < 10; $i++) {
            $this->post('/login/link/invalid-'.$i);
        }
        $this->post('/login', ['email' => 'nobody@example.org'])->assertRedirect('/login/code');
    }

    public function test_code_login_and_brute_force_protection(): void
    {
        $user = $this->guardian();
        ['code' => $code] = $this->issueHere($user);
        $this->assertMatchesRegularExpression('/^[0-9A-HJ-NP-RTV-Z]{3}-[0-9A-HJ-NP-RTV-Z]{3}$/', (string) $code);
        $wrong = $code === '111-111' ? '222-222' : '111-111';

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login/code', ['email' => $user->loginEmail(), 'code' => $wrong])->assertSessionHasErrors('code');
        }
        // After five wrong attempts the code entry is closed for this person – also for a fresh code …
        $this->post('/login/code', ['email' => $user->loginEmail(), 'code' => $code])->assertSessionHasErrors('code');
        ['code' => $fresh, 'token' => $link] = $this->issueHere($user);
        $this->post('/login/code', ['email' => $user->loginEmail(), 'code' => $fresh])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->assertDatabaseHas('audit_events', ['action' => 'login.code_locked']);

        // … while the link in the mail still works, and after 30 minutes codes work again.
        $this->post('/login/link/'.$link)->assertRedirect('/portal');
        $this->assertAuthenticatedAs($user);
        auth()->logout();
        $this->travel(31)->minutes();
        ['code' => $later] = $this->issueHere($user);
        $this->post('/login/code', ['email' => $user->loginEmail(), 'code' => $later])->assertRedirect('/portal');
        $this->assertAuthenticatedAs($user);
    }

    public function test_wrong_codes_do_not_lock_the_link_of_the_same_mail(): void
    {
        $user = $this->guardian();
        ['code' => $code, 'token' => $link] = $this->issueHere($user);
        $wrong = $code === '111-111' ? '222-222' : '111-111';
        for ($i = 0; $i < 6; $i++) {
            $this->post('/login/code', ['email' => $user->loginEmail(), 'code' => $wrong])->assertSessionHasErrors('code');
        }
        // Someone who only knows the address cannot lock the person out: the link of that very mail still works.
        $this->post('/login/link/'.$link)->assertRedirect('/portal');
        $this->assertAuthenticatedAs($user);
    }

    public function test_the_portal_copy_of_a_mail_shows_no_placeholder_of_the_link_date(): void
    {
        $user = $this->guardian();
        $mail = app(Composer::class)->queueRaw((string) $user->loginEmail(), 'Robin', 'Your invoice', '<p>Hello</p>', 'en', 'invoice', $user->id);
        $mail->update(['text' => "Hello\n\nThe link is valid until ".MailLinks::UNTIL_PLACEHOLDER.".\n\nSee you"]);
        $this->actingAs($user)->get('/portal/mails/'.$mail->uuid)->assertOk()->assertSee('See you')->assertDontSeeHtml(MailLinks::UNTIL_PLACEHOLDER);
    }

    public function test_codes_may_be_typed_in_lower_case_without_hyphen_and_with_look_alikes(): void
    {
        $user = $this->guardian();
        ['code' => $code] = $this->issueHere($user);
        $typed = strtr(strtolower(str_replace('-', ' ', (string) $code)), ['0' => 'o', '1' => 'i', '5' => 's', 'v' => 'u']);
        $this->post('/login/code', ['email' => $user->loginEmail(), 'code' => $typed])->assertRedirect('/portal');
        $this->assertAuthenticatedAs($user);
    }

    public function test_only_the_code_of_the_newest_mail_counts_but_older_links_work(): void
    {
        $user = $this->guardian();
        ['code' => $old, 'token' => $oldLink] = $this->issueHere($user);
        ['code' => $new] = $this->issueHere($user);
        if ($old !== $new) {
            $this->post('/login/code', ['email' => $user->loginEmail(), 'code' => $old])->assertSessionHasErrors('code');
        }
        $this->post('/login/link/'.$oldLink)->assertRedirect('/portal');
        $this->assertAuthenticatedAs($user);
    }

    public function test_many_requested_mails_give_no_more_guesses(): void
    {
        $user = $this->guardian();
        $codes = [];
        for ($i = 0; $i < 10; $i++) {
            $codes[] = $this->issueHere($user)['code'];
        }
        // Wrong guesses are counted per person, not per open code.
        // From many IP addresses, so the limit per address of the requests does not hide it.
        for ($i = 0; $i < 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.1.0.'.$i])->post('/login/code', ['email' => $user->loginEmail(), 'code' => 'ZZZ-ZZ'.$i])->assertSessionHasErrors('code');
        }
        foreach ($codes as $n => $code) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.2.0.'.$n])->post('/login/code', ['email' => $user->loginEmail(), 'code' => $code])->assertSessionHasErrors('code');
        }
        $this->assertGuest();
    }

    public function test_login_mails_to_one_address_are_limited_whatever_the_ip(): void
    {
        Mail::fake();
        $user = $this->guardian();
        foreach (['10.0.0.1', '10.0.0.2', '10.0.0.3', '10.0.0.4', '10.0.0.5'] as $ip) {
            $this->withServerVariables(['REMOTE_ADDR' => $ip])->post('/login', ['email' => $user->loginEmail()])->assertRedirect('/login/code');
        }
        Mail::assertSent(LoginLinkMail::class, 3);
        $this->travel(16)->minutes();
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.9'])->post('/login', ['email' => $user->loginEmail()]);
        Mail::assertSent(LoginLinkMail::class, 4);
    }

    public function test_administrators_need_a_second_factor_if_it_is_switched_on(): void
    {
        config(['kasmin.second_factor' => true]);
        $user = $this->guardian('admin@example.org');
        $user->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        ['token' => $token] = $this->issueHere($user);

        $this->post('/login/link/'.$token)->assertRedirect('/two-factor');
        $this->get('/admin')->assertRedirect('/two-factor');
        $this->get('/two-factor')->assertOk()->assertSee('QR');

        $secret = (string) session('two_factor_setup_secret');
        $this->post('/two-factor', ['code' => (new Google2FA)->getCurrentOtp($secret)])->assertRedirect('/admin');
        $this->assertNotNull($user->fresh()?->two_factor_confirmed_at);
        $this->get('/admin')->assertOk();
        foreach (['/admin/people', '/admin/membership-types', '/admin/events', '/admin/event-series', '/admin/groups'] as $page) {
            $this->get($page)->assertOk();
        }
        $this->get('/admin/households')->assertNotFound(); // families are not stored any more (0.34)
    }

    public function test_guardians_cannot_open_the_admin_interface(): void
    {
        $user = $this->guardian();
        $this->actingAs($user)->get('/admin')->assertForbidden();
    }

    public function test_portal_shows_the_children_of_the_legal_guardian(): void
    {
        $user = $this->guardian();
        $child = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Example', 'birth_date' => now()->subYears(10)]);
        app(Guardianships::class)->add($child, $user, 'test');

        $this->actingAs($user)->get('/portal')->assertOk()->assertSee(__('portal.children'))->assertSee('Kim Example')->assertSee(__('portal.age', ['age' => 10]));
    }

    private function admin(string $role, string $email): Person
    {
        app(Defaults::class)->installRoles();
        $person = Person::factory()->create(['locale' => 'en']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);

        return self::loginAddress($person->id, $email);
    }

    public function test_every_administrative_login_is_reported_to_all_administrators(): void
    {
        app(MailTemplateDefaults::class)->install();
        $this->admin('administrator', 'a1@example.org');
        $this->admin('administrator', 'a2@example.org');
        $treasurer = $this->admin('treasurer', 't@example.org');
        ['token' => $token] = app(LoginLinks::class)->issue($treasurer);
        $this->post('/login/link/'.$token)->assertRedirect('/admin');

        $mails = OutgoingMail::query()->where('subject', 'Administrator login: '.$treasurer->fullName())->get();
        $this->assertEqualsCanonicalizing(['a1@example.org', 'a2@example.org'], $mails->pluck('to_address')->all());
        $this->assertStringContainsString('t@example.org', $mails->first()->html ?? '');
        $this->assertStringContainsString('127.0.0.1', $mails->first()->html ?? '');
        $this->assertEmpty($treasurer->refresh()->getRememberToken(), 'administrative roles are not remembered');
        auth()->logout();

        $guardian = self::loginAddress(Person::factory()->create()->id, 'g@example.org');
        ['token' => $token] = app(LoginLinks::class)->issue($guardian);
        $this->post('/login/link/'.$token);
        $this->assertSame(2, OutgoingMail::query()->where('subject', 'like', 'Administrator login%')->count(), 'not for other people');
    }

    public function test_links_in_mails_do_not_open_the_admin_interface_or_safety_sheets(): void
    {
        Mail::fake();
        $admin = $this->admin('administrator', 'a1@example.org');
        $child = Person::factory()->create(['birth_date' => now()->subYears(9)]);
        $child->guardians()->attach($admin->id);
        ['token' => $token] = app(LoginLinks::class)->issue($admin, 'mail_link', 'limited');
        $this->post('/login/link/'.$token)->assertRedirect(route('portal'));
        $this->assertEmpty($admin->refresh()->getRememberToken());

        $this->get('/portal')->assertOk();
        foreach (['/admin', '/admin/people', '/portal/children/'.$child->public_id.'/forms/'.self::formId('safety_sheet'), '/portal/children/new'] as $page) {
            $this->get($page)->assertRedirect(route('step-up'));
        }
        $this->post('/portal/children', ['first_name' => 'X', 'last_name' => 'Y', 'birth_date' => '2016-01-01', 'gender' => 'male'])->assertRedirect(route('step-up'));
        $this->assertFalse(Person::query()->where('first_name', 'X')->exists());

        // Fresh link to the own address, then the page that was asked for.
        $this->get('/admin/people');
        $this->get('/login/confirm')->assertOk();
        $this->post('/login/confirm')->assertRedirect('/login/code');
        $this->assertGuest();
        $code = null;
        Mail::assertSent(LoginLinkMail::class, function (LoginLinkMail $mail) use (&$code) {
            $code = $mail->code;

            return $mail->hasTo('a1@example.org');
        });
        $this->post('/login/code', ['email' => 'a1@example.org', 'code' => $code])->assertRedirect('/admin/people');
        $this->get('/admin/people')->assertOk();
    }

    public function test_approval_requests_are_not_shown_among_the_mails_in_the_portal(): void
    {
        $admin = $this->admin('administrator', 'a1@example.org');
        $mail = app(Composer::class)->queueRaw('a1@example.org', 'A', 'Approval needed: secret run', '<p>x</p>', 'en', 'notification', $admin->id);
        $this->actingAs($admin)->get('/portal')->assertOk()->assertDontSee('secret run');
        $this->actingAs($admin)->get('/portal/mails/'.$mail->uuid)->assertNotFound();
    }

    /** Portal addresses name a form by its number (R15). */
    private static function formId(string $key): int
    {
        return (int) Form::query()->where('key', $key)->value('id');
    }
}
