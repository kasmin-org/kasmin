<?php

namespace Tests\Feature\Install;

use App\Http\Controllers\Auth\LoginController;
use App\Mail\LoginLinkMail;
use App\Models\AuditEvent;
use App\Models\MailAccount;
use App\Models\OutgoingMail;
use App\Models\Person;
use App\Models\Role;
use App\Models\SenderProfile;
use App\Support\Auth\LoginLinks;
use App\Support\Auth\Logins;
use App\Support\Install\ConfiguredMarker;
use App\Support\Install\InstallMail;
use App\Support\Mail\SmtpCheck;
use App\Support\Mail\SmtpCheckFailed;
use App\Support\RuntimeSettings;
use App\Support\System\EnvFile;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Mail\MailManager;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * 02b (review 0.50 / 1A): the installers ask for the mail server, test it (login and a test mail to the first administrator)
 * and store it as the one mail account of the installation – so that the first login works on web hosting.
 */
class InstallMailTest extends TestCase
{
    use OpensWizardSteps;

    /** @var list<array{smtp: array<string, mixed>, to: ?string, subject: ?string}> */
    public static array $checks = [];

    public static ?SmtpCheckFailed $failure = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        // Before the installation the limit of /install counts in files (EnsureSchemaIsCompatible); these tests post often.
        $this->withoutMiddleware(ThrottleRequests::class);
        Schema::dropAllTables();
        self::$checks = [];
        self::$failure = null;
        // The mail server of the tests: records what is checked, fails when told to.
        $this->app->instance(SmtpCheck::class, new class extends SmtpCheck
        {
            public function check(array $smtp, string $to, string $subject, string $text): void
            {
                InstallMailTest::record(['smtp' => $smtp, 'to' => $to, 'subject' => $subject]);
            }

            public function login(array $smtp): void
            {
                InstallMailTest::record(['smtp' => $smtp, 'to' => null, 'subject' => null]);
            }
        });
    }

    protected function tearDown(): void
    {
        Schema::dropAllTables();
        RefreshDatabaseState::$migrated = false;
        foreach ([...array_keys(InstallMail::ENV), 'KASMIN_MAIL_RATE_PER_HOUR', 'KASMIN_MAIL_REPLY_TO'] as $name) {
            putenv($name);
        }
        parent::tearDown();
    }

    /** @param  array{smtp: array<string, mixed>, to: ?string, subject: ?string}  $check */
    public static function record(array $check): void
    {
        self::$checks[] = $check;
        if (self::$failure !== null) {
            throw self::$failure;
        }
    }

    /** @return array<string, string> */
    private function smtp(): array
    {
        return ['organisation' => 'Example Camp Association', 'mail' => 'smtp', 'smtp_host' => 'smtp.example.org', 'smtp_port' => '', 'smtp_encryption' => 'tls', 'smtp_username' => 'camp@example.org',
            'smtp_password' => 'secret-Pass#1', 'mail_from_address' => 'Camp@Example.org', 'mail_from_name' => ''];
    }

    public function test_the_form_asks_for_the_mail_server_and_explains_what_cannot_be_checked(): void
    {
        // N2: step 5 of the wizard – SSL/TLS, STARTTLS, no encryption; N10 (11, 13): STARTTLS on port 587 to begin with, "Check" and
        // "Continue" apart.
        $this->wizardStep(5)->assertOk()->assertSee('5 · Mail server')->assertSeeHtml('name="smtp_host"')->assertSeeHtml('name="action" value="check"')
            ->assertSee('STARTTLS, usually port 587 (also 25)')->assertSee('no encryption')->assertSeeHtml('name="smtp_port" id="smtp_port" inputmode="numeric" maxlength="5" value="587"')
            ->assertSeeHtml('<option value="tls" selected>');
        $this->wizardStep(5, 'de')->assertOk()->assertSee('5 · Mailserver')->assertSeeHtml('>Prüfen</button>');
    }

    public function test_a_tested_mail_server_is_stored_as_the_mail_account_of_the_installation(): void
    {
        $this->assertInstalled($this->installInSteps($this->smtp() + ['mail_test_to' => 'Office@Example.org', 'admin_email' => 'Admin@Example.org']),
            'The test mail to office@example.org was sent.', 'The mail server is checked. When you open Kasmin, a mail goes to admin@example.org');

        $this->assertCount(1, self::$checks);
        $this->assertSame('office@example.org', self::$checks[0]['to']);
        $this->assertSame('Kasmin: test mail of the installation', self::$checks[0]['subject']);
        // The port of STARTTLS when none is given (N10: 587), the sender name of the organisation, the address in lower case.
        $this->assertSame(['host' => 'smtp.example.org', 'port' => 587, 'encryption' => 'tls', 'username' => 'camp@example.org', 'password' => 'secret-Pass#1',
            'from_address' => 'camp@example.org', 'from_name' => 'Example Camp Association via Kasmin'], self::$checks[0]['smtp']);

        $account = MailAccount::main();
        $this->assertNotNull($account);
        $this->assertSame(['smtp', 'smtp.example.org', 587, 'tls', 'camp@example.org'], [$account->delivery, $account->smtp_host, $account->smtp_port, $account->smtp_encryption, $account->smtp_username]);
        $this->assertSame('secret-Pass#1', $account->smtp_password);
        // Encrypted in the database, like the password entered in Settings → Mail.
        $stored = (string) DB::table('mail_accounts')->where('id', $account->id)->value('smtp_password');
        $this->assertStringNotContainsString('secret-Pass#1', $stored);
        $sender = SenderProfile::main();
        $this->assertSame(['camp@example.org', 'Example Camp Association via Kasmin', $account->id], [$sender?->from_address, $sender?->from_name, $sender?->mail_account_id]);
        // The mails with login links take this way (RuntimeSettings, applied on every request).
        RuntimeSettings::apply();
        $this->assertSame('smtp.example.org', config('mail.mailers.smtp.host'));
        $this->assertSame('camp@example.org', config('mail.from.address'));
    }

    public function test_a_failed_check_brings_the_step_back_without_the_password(): void
    {
        $said = 'Failed to authenticate on SMTP server with username "camp@example.org": 535 5.7.8 Authentication failed';
        self::$failure = new SmtpCheckFailed('login', $said);

        // Without JavaScript: back on the step, at the message – once, in plain words, with what the server said under the details.
        $this->installInSteps($this->smtp())->assertRedirect('/install?step=5#mail-result')->assertSessionHasNoErrors();
        $this->assertSame('smtp.example.org', session()->getOldInput('smtp_host'));
        $this->assertNull(session()->getOldInput('smtp_password'), 'the password is never kept in the session');
        $page = (string) $this->get('/install?step=5')->assertSee('User name or password is wrong.')->assertSee($said)->assertSee('Please enter it again')->getContent();
        $this->assertSame(1, substr_count($page, 'User name or password is wrong.'));
        $this->assertStringNotContainsString('data-errors', $page);

        // The server refused the test mail: the message names the sender.
        self::$failure = new SmtpCheckFailed('send', '550 5.7.1 Sender address rejected', ['from_address' => 'camp@example.org'], 'office@example.org');
        $this->installInSteps($this->smtp() + ['mail_test_to' => 'office@example.org'])->assertSessionHas('mail_problem');
        $this->get('/install?step=5')->assertSee('The server sends no mails from “camp@example.org”.');

        // Corrected: installed.
        self::$failure = null;
        $this->assertInstalled($this->installInSteps($this->smtp()));
        $this->assertCount(3, self::$checks);
    }

    public function test_the_page_checks_without_loading_again_and_keeps_the_password(): void
    {
        $this->wizardStep(5);
        $check = fn (array $more = []) => $this->postJson('/install', ['step' => 5, 'action' => 'check', ...$more, ...$this->smtp()]);
        self::$failure = new SmtpCheckFailed('login', '535 5.7.8 Authentication failed');
        $answer = $check()->assertOk()->assertExactJson(['ok' => false, 'message' => 'User name or password is wrong. The user name is often the whole e-mail address.', 'details' => '535 5.7.8 Authentication failed']);
        $this->assertStringNotContainsString('secret-Pass#1', (string) $answer->getContent());
        $this->assertStringNotContainsString('secret-Pass#1', serialize(session()->all()), 'never in the session as clear text');
        $this->postJson('/install', ['step' => 5, 'action' => 'check', 'mail' => 'smtp', 'smtp_host' => 'https://smtp.example.org'])->assertUnprocessable()->assertJsonValidationErrors(['smtp_host', 'mail_from_address']);

        self::$failure = null;
        $check(['mail_test_to' => 'office@example.org'])->assertOk()->assertExactJson(['ok' => true, 'message' => 'The check worked. The test mail to office@example.org was sent.']);
        // The same fields go on; another password is not the one that was checked.
        $this->post('/install', ['step' => 5, 'action' => 'next', 'smtp_password' => 'other'] + $this->smtp())->assertRedirect('/install?step=5#mail-result')->assertSessionHas('mail_unchecked');
        $this->post('/install', ['step' => 5, 'action' => 'next'] + $this->smtp())->assertRedirect('/install?step=6');
        $this->flushSession()->postJson('/install', ['step' => 5, 'action' => 'check'] + $this->smtp())->assertForbidden();
    }

    /**
     * The button "Open Kasmin" of the last page.
     *
     * @param  TestResponse<Response>  $done
     */
    private static function openLink(TestResponse $done): string
    {
        $html = $done->json('html');
        $found = preg_match('#href="(/install/open/[A-Za-z0-9]{48})"#', is_string($html) ? $html : '', $link);
        self::assertSame(1, $found, 'the last page leads into Kasmin');

        return $link[1];
    }

    public function test_whoever_installed_goes_on_logged_in_once_and_confirms_the_address_by_mail(): void
    {
        Mail::fake();
        $done = $this->installInSteps();
        $this->assertInstalled($done, 'Open Kasmin');
        $open = self::openLink($done);
        $this->assertGuest();

        $session = session()->getId();
        $before = null;
        Event::listen(RequestHandled::class, function () use (&$before): void {
            $before ??= Mail::sent(LoginLinkMail::class)->count();
        });
        $this->get($open)->assertRedirect('/admin');
        $this->assertSame(0, $before, 'the mail goes out after the answer: a silent mail server does not hold the login');
        $admin = Person::query()->sole();
        $this->assertAuthenticatedAs($admin);
        $this->assertNotSame($session, session()->getId(), 'a new session');
        $this->assertNull($admin->getRememberToken(), 'the device is not remembered');
        $this->assertSame(['installation'], AuditEvent::query()->where('action', 'login.succeeded')->get()->map(fn (AuditEvent $e): mixed => data_get($e->meta, 'method'))->all());

        // The address is not confirmed by that: a mail goes there, and Kasmin reminds of it on every page.
        $this->assertSame('admin@example.org', Logins::unconfirmed($admin));
        $url = '';
        Mail::assertSent(LoginLinkMail::class, function (LoginLinkMail $mail) use (&$url): bool {
            $url = $mail->url;

            return $mail->hasTo('admin@example.org') && str_contains($mail->render(), 'confirm your e-mail address');
        });
        $this->assertSame(0, OutgoingMail::query()->count(), 'no notice about a login to whoever installed');
        $this->get('/admin/people')->assertOk()->assertSeeHtml('data-unconfirmed-address')->assertSee('admin@example.org');
        $this->post('/login/confirm-address')->assertRedirect();
        Mail::assertSentCount(2);
        $this->get($url)->assertRedirect('/admin'); // opened in the same browser: the mail arrived
        $this->assertNull(Logins::unconfirmed($admin->refresh()));
        $this->get('/admin/people')->assertOk()->assertDontSeeHtml('data-unconfirmed-address');
        $this->post('/login/confirm-address');
        Mail::assertSentCount(2);

        // Once: the same address opens nothing in another browser.
        Auth::logout();
        $this->flushSession()->get($open)->assertRedirect('/login');
        $this->assertGuest();
    }

    /** The reminder is there because no mail arrives: sending it again says what is wrong, and when there were too many. */
    public function test_sending_the_mail_again_says_what_happened(): void
    {
        Mail::fake();
        $this->get(self::openLink($this->installInSteps()))->assertRedirect('/admin');
        $sent = 'The mail to admin@example.org is on its way.';
        foreach ([$sent, $sent, 'That was tried several times just now. Please wait a quarter of an hour, and meanwhile look into the spam folder as well.'] as $title) {
            $this->post('/login/confirm-address')->assertRedirect();
            Notification::assertNotified($title);
        }
        Mail::assertSentCount(3); // with the one after the login

        $this->travel(16)->minutes();
        Mail::swap(new MailManager($this->app));
        MailAccount::query()->update(['smtp_host' => 'smtp.example.org', 'smtp_port' => 465]);
        config(['mail.default' => 'broken', 'mail.mailers.broken' => ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 9, 'timeout' => 2]]);
        $this->post('/login/confirm-address')->assertRedirect();
        Notification::assertNotified('The mail to admin@example.org could not be sent.');
    }

    public function test_the_login_after_the_installation_ends_after_an_hour_and_skips_no_second_factor(): void
    {
        Mail::fake();
        $link = self::openLink($this->installInSteps());
        $this->travel(61)->minutes();
        $this->get($link)->assertRedirect('/login');
        $this->assertGuest();

        $admin = Person::query()->sole();
        config(['kasmin.second_factor' => true]);
        Role::query()->where('key', 'administrator')->update(['requires_second_factor' => true]);
        $this->assertTrue($admin->requiresSecondFactor());
        $token = app(LoginLinks::class)->issue($admin, LoginController::INSTALLATION, minutes: 60)['token'];
        $this->get('/install/open/'.$token)->assertRedirect(route('two-factor'));
        $this->get('/admin')->assertRedirect(route('two-factor'));
        // Only the link of the installer opens this way, no link of a mail.
        Auth::logout();
        $this->flushSession()->get('/install/open/'.app(LoginLinks::class)->issue($admin)['token'])->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_the_check_can_be_skipped_knowingly_with_a_warning(): void
    {
        self::$failure = new SmtpCheckFailed('login', 'Connection could not be established');
        $this->assertInstalled($this->installInSteps(['action' => 'next_unchecked'] + $this->smtp()), 'stored without the test', '#mail-server');
        $this->assertSame([], self::$checks);
        $this->assertSame('smtp.example.org', MailAccount::main()?->smtp_host);
    }

    public function test_without_a_mail_server_the_done_page_says_that_the_login_mail_does_not_arrive(): void
    {
        $this->assertInstalled($this->installInSteps(['mail' => 'later', 'smtp_host' => 'ignored']), 'No mail server is set up');
        $this->assertNull(MailAccount::main());
        $this->assertSame([], self::$checks);
    }

    public function test_the_fields_of_the_mail_server_are_validated(): void
    {
        $this->wizardStep(5);
        $this->post('/install', ['step' => 5, 'action' => 'check', 'mail' => 'smtp', 'smtp_host' => 'https://smtp.example.org:465', 'smtp_encryption' => 'plain', 'smtp_port' => '99999', 'mail_from_address' => 'no'])
            ->assertSessionHasErrors(['smtp_host', 'smtp_encryption', 'smtp_port', 'mail_from_address']);
        $this->post('/install', ['step' => 5, 'action' => 'next', 'mail' => 'smtp'])->assertSessionHasErrors(['smtp_host', 'smtp_encryption', 'mail_from_address']);
        $this->assertSame([], self::$checks);
    }

    public function test_the_data_of_the_set_up_script_fill_the_form_and_their_lines_leave_env(): void
    {
        $env = storage_path('framework/testing-install-mail.env');
        file_put_contents($env, "APP_NAME=Kasmin\nKASMIN_MAIL_HOST=mail.example.org\nKASMIN_MAIL_PASSWORD=from-setup\nKASMIN_ADMIN_EMAIL=admin@example.org\nKASMIN_INSTALL_TOKEN=x\n");
        putenv('KASMIN_MAIL_HOST=mail.example.org');
        putenv('KASMIN_MAIL_ENCRYPTION=ssl');
        putenv('KASMIN_MAIL_FROM_ADDRESS=camp@example.org');
        putenv('KASMIN_MAIL_PASSWORD=from-setup');

        // N2: no second question – shown, taken over or changed.
        $this->wizardStep(5)->assertOk()->assertSeeHtml('data-mail-given')->assertSee('Server mail.example.org, port 465, encryption: SSL/TLS')->assertDontSee('from-setup');
        $this->get('/install?step=5&change_mail=1&lang=en')->assertOk()->assertSeeHtml('value="mail.example.org"')
            ->assertSee(__('install.mail.password_given', [], 'en'))->assertDontSee('from-setup');
        // An empty password field takes the one of the set-up script.
        $this->assertInstalled($this->installInSteps(['mail' => 'smtp', 'smtp_host' => 'mail.example.org', 'smtp_encryption' => 'ssl', 'mail_from_address' => 'camp@example.org']));
        $this->assertSame('from-setup', self::$checks[0]['smtp']['password']);
        $this->assertSame(465, self::$checks[0]['smtp']['port']);

        InstallMail::forgetEnv(new EnvFile($env));
        $this->assertSame("APP_NAME=Kasmin\nKASMIN_INSTALL_TOKEN=x\n", file_get_contents($env));
        @unlink($env);
    }

    public function test_in_a_container_the_variables_add_to_the_tested_mail_server_and_make_no_second_account(): void
    {
        config(['kasmin.runtime' => 'docker']);
        putenv('KASMIN_MAIL_HOST=smtp.example.org');
        putenv('KASMIN_MAIL_RATE_PER_HOUR=200');
        putenv('KASMIN_MAIL_REPLY_TO=office@example.org');

        $this->assertInstalled($this->installInSteps($this->smtp()));
        $this->assertSame(1, MailAccount::query()->count());
        $this->assertSame(1, SenderProfile::query()->count());
        $this->assertSame([200, 'office@example.org', 'tls'], [MailAccount::main()?->rate_per_hour, SenderProfile::main()?->reply_to, MailAccount::main()?->smtp_encryption]);
    }

    public function test_the_command_line_installer_asks_tests_and_stores_the_mail_server(): void
    {
        $options = ['--organisation' => 'Example Camp Association', '--locale' => 'en', '--admin-name' => 'Alex Example',
            '--admin-email' => 'admin@example.org', '--accept-disclaimer' => true, '--template' => 'none', '--accounting' => 'no'];

        // Without a terminal and without options: no mail server, with a warning.
        @unlink(ConfiguredMarker::path());
        $this->artisan('kasmin:install', $options + ['--no-interaction' => true])->expectsOutputToContain('No mail server is set up')->assertSuccessful(); // @phpstan-ignore method.nonObject
        $this->assertFileExists(ConfiguredMarker::path(), 'N7 (211B): the set-up script opens nothing after an installation without it');
        $this->assertNull(MailAccount::main());

        // Options: tested; a failed test stops a script.
        Schema::dropAllTables();
        self::$failure = new SmtpCheckFailed('login', '535 Authentication failed');
        $smtp = ['--smtp-host' => 'smtp.example.org', '--smtp-encryption' => 'tls', '--smtp-username' => 'camp@example.org', '--smtp-password' => 'pw', '--mail-from' => 'camp@example.org', '--no-interaction' => true];
        $this->artisan('kasmin:install', $options + $smtp)->expectsOutputToContain('--skip-mail-test')->assertFailed(); // @phpstan-ignore method.nonObject
        $this->assertFalse(Schema::hasTable('mail_accounts'));
        self::$failure = null;
        $this->artisan('kasmin:install', $options + $smtp)->expectsOutputToContain('Test mail sent to admin@example.org')->assertSuccessful(); // @phpstan-ignore method.nonObject
        $account = MailAccount::query()->firstOrFail();
        $this->assertSame(['smtp.example.org', 587], [$account->smtp_host, $account->smtp_port]); // N10 (11): STARTTLS on port 587

        // In a terminal: asked; after a failed test the person corrects the data.
        Schema::dropAllTables();
        self::$checks = [];
        self::$failure = new SmtpCheckFailed('login', '535 Authentication failed');
        $command = $this->artisan('kasmin:install', $options);
        $command->expectsConfirmation('Set up the mail server (SMTP) for the login mails now? Without it the first administrator gets no login mail on web hosting', 'yes') // @phpstan-ignore method.nonObject
            ->expectsQuestion('Mail server (host), e.g. smtp.example.org', 'smtp.example.org')
            ->expectsChoice('Encryption', 'ssl', ['ssl' => 'TLS from the start, usually port 465', 'tls' => 'STARTTLS, usually port 25 or 587', 'none' => 'none – only a mail server of this machine or of the internal network'])
            ->expectsQuestion('Port', '465')
            ->expectsQuestion('User name (often the mail address; empty: none)', 'camp@example.org')
            ->expectsQuestion('Password', 'wrong')
            ->expectsQuestion('Sender address', 'camp@example.org')
            ->expectsQuestion('Sender name (empty: the name of the organisation)', '')
            ->expectsChoice('What now?', 'correct', ['correct' => 'Correct the data', 'skip' => 'Store them without the test (the login mail may not arrive)', 'none' => 'Install without a mail server']);
        // The server still refuses: stored without the test, as chosen.
        $command->expectsQuestion('Mail server (host), e.g. smtp.example.org', 'smtp.example.org') // @phpstan-ignore method.nonObject
            ->expectsChoice('Encryption', 'ssl', ['ssl' => 'TLS from the start, usually port 465', 'tls' => 'STARTTLS, usually port 25 or 587', 'none' => 'none – only a mail server of this machine or of the internal network'])
            ->expectsQuestion('Port', '465')
            ->expectsQuestion('User name (often the mail address; empty: none)', 'camp@example.org')
            ->expectsQuestion('Password', 'right')
            ->expectsQuestion('Sender address', 'camp@example.org')
            ->expectsQuestion('Sender name (empty: the name of the organisation)', '')
            ->expectsChoice('What now?', 'skip', ['correct' => 'Correct the data', 'skip' => 'Store them without the test (the login mail may not arrive)', 'none' => 'Install without a mail server'])
            ->assertSuccessful();
        $command->run(); // @phpstan-ignore method.nonObject
        $this->assertCount(2, self::$checks);
        $this->assertSame(['wrong', 'right'], array_map(fn (array $c) => $c['smtp']['password'], self::$checks));
        $this->assertSame('right', MailAccount::query()->firstOrFail()->smtp_password);
    }
}
