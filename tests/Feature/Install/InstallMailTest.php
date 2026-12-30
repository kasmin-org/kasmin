<?php

namespace Tests\Feature\Install;

use App\Mail\ConfirmLoginAddressMail;
use App\Models\AuditEvent;
use App\Models\MailAccount;
use App\Models\OutgoingMail;
use App\Models\Person;
use App\Support\Auth\LoginLinks;
use App\Support\Auth\Logins;
use App\Support\Install\ConfiguredMarker;
use App\Support\Install\InstallMail;
use App\Support\Mail\SmtpCheckFailed;
use App\Support\RuntimeSettings;
use App\Support\System\EnvFile;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Mail\MailManager;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * What the installers do with the mail server: it becomes the one mail account of the installation, and whoever installed goes on logged in,
 * with an address that is confirmed already. The step itself: MailStepTest.
 */
class InstallMailTest extends TestCase
{
    use OpensWizardSteps;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        // Before the installation the limit of /install counts in files (EnsureSchemaIsCompatible); these tests post often.
        $this->withoutMiddleware(ThrottleRequests::class);
        Schema::dropAllTables();
    }

    protected function tearDown(): void
    {
        Schema::dropAllTables();
        RefreshDatabaseState::$migrated = false;
        foreach (array_keys(InstallMail::ENV) as $name) {
            putenv($name);
        }
        parent::tearDown();
    }

    public function test_the_mail_server_that_sent_the_code_is_the_mail_account_of_the_installation(): void
    {
        $this->assertInstalled($this->installInSteps(['organisation' => 'Example Camp Association', 'smtp_port' => '', 'mail_from_address' => 'Camp@Example.org', 'admin_email' => 'Admin@Example.org']));

        $this->assertCount(1, $this->mailServer->sent, 'one mail in the whole installation');
        $this->assertSame('admin@example.org', $this->mailServer->sent[0]['to']);
        // The port of STARTTLS when none is given (587), the sender name of the organisation, the address in lower case.
        $this->assertSame(['host' => 'smtp.example.org', 'port' => 587, 'encryption' => 'tls', 'username' => 'camp@example.org', 'password' => 'secret-Pass#1',
            'from_address' => 'camp@example.org', 'from_name' => 'Example Camp Association via Kasmin'], $this->mailServer->sent[0]['smtp']);

        $account = MailAccount::main();
        $this->assertNotNull($account);
        $this->assertSame(['smtp', 'smtp.example.org', 587, 'tls', 'camp@example.org'], [$account->delivery, $account->smtp_host, $account->smtp_port, $account->smtp_encryption, $account->smtp_username]);
        $this->assertSame('secret-Pass#1', $account->smtp_password);
        // Encrypted in the database, like the password entered in Settings → Mail.
        $stored = (string) DB::table('mail_accounts')->where('id', $account->id)->value('smtp_password');
        $this->assertStringNotContainsString('secret-Pass#1', $stored);
        $this->assertSame(['camp@example.org', 'Example Camp Association via Kasmin'], [$account->from_address, $account->from_name]);
        // The mails with login links take this way (RuntimeSettings, applied on every request).
        RuntimeSettings::apply();
        $this->assertSame('smtp.example.org', config('mail.mailers.smtp.host'));
        $this->assertSame('camp@example.org', config('mail.from.address'));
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

    public function test_whoever_installed_goes_on_logged_in_once_with_a_confirmed_address(): void
    {
        Mail::fake();
        $done = $this->installInSteps();
        $this->assertInstalled($done, 'Open Kasmin');
        $open = self::openLink($done);
        $this->assertGuest();

        $session = session()->getId();
        $this->get($open)->assertRedirect('/admin');
        $admin = Person::query()->sole();
        $this->assertAuthenticatedAs($admin);
        $this->assertNotSame($session, session()->getId(), 'a new session');
        $this->assertNull($admin->getRememberToken(), 'the device is not remembered');
        $this->assertSame(['installation'], AuditEvent::query()->where('action', 'login.succeeded')->get()->map(fn (AuditEvent $e): mixed => data_get($e->meta, 'method'))->all());
        $this->assertSame(0, OutgoingMail::query()->count(), 'no notice about a login to whoever installed');

        // The code of the installer has proved the address: no mail, no yellow bar.
        $this->assertNull(Logins::unconfirmed($admin));
        $this->assertSame(['installation'], AuditEvent::query()->where('action', 'address.confirmed_by_login')->get()->map(fn (AuditEvent $e): mixed => data_get($e->meta, 'method'))->all());
        $this->get('/admin/people')->assertOk()->assertDontSeeHtml('data-unconfirmed-address');
        Mail::assertNothingSent();

        // Once: the same address opens nothing in another browser.
        Auth::logout();
        $this->flushSession()->get($open)->assertRedirect('/login');
        $this->assertGuest();
    }

    /** Without the code – an installation on the command line – Kasmin reminds of the address until the mail it sends was opened. */
    public function test_an_address_that_nobody_proved_is_confirmed_by_mail(): void
    {
        Mail::fake();
        $admin = $this->installedOnTheCommandLine();
        $this->assertSame('admin@example.org', Logins::unconfirmed($admin));
        $this->get('/admin/people')->assertOk()->assertSeeHtml('data-unconfirmed-address')->assertSee('admin@example.org');
        $this->post('/login/confirm-address')->assertRedirect();
        $url = '';
        $host = (string) parse_url(config()->string('app.url'), PHP_URL_HOST);
        Mail::assertSent(ConfirmLoginAddressMail::class, function (ConfirmLoginAddressMail $mail) use (&$url, $host): bool {
            $url = $mail->url;
            $html = $mail->render();

            // The person is logged in already: the button says what it is for, and nothing speaks of a login that was asked for.
            return $mail->hasTo('admin@example.org') && $mail->envelope()->subject === 'Please confirm your e-mail address for '.$host
                && str_contains($html, 'Confirm e-mail address') && ! str_contains($html, 'Log in now') && ! str_contains($html, 'did not request a login');
        });
        $this->get($url)->assertRedirect('/admin'); // opened in the same browser: the mail arrived
        $this->assertNull(Logins::unconfirmed($admin->refresh()));
        $this->get('/admin/people')->assertOk()->assertDontSeeHtml('data-unconfirmed-address');
        $this->post('/login/confirm-address');
        Mail::assertSentCount(1);
    }

    private function installedOnTheCommandLine(): Person
    {
        $this->artisan('kasmin:install', ['--organisation' => 'Example Camp', '--locale' => 'en', '--admin-first-name' => 'Alex', '--admin-last-name' => 'Example', '--admin-email' => 'admin@example.org',
            '--accept-disclaimer' => true, '--template' => 'none', '--accounting' => 'no', '--no-mail' => true, '--no-interaction' => true])->assertSuccessful(); // @phpstan-ignore method.nonObject
        $admin = Person::query()->sole();
        $this->actingAs($admin);

        return $admin;
    }

    /** The reminder is there because no mail arrives: sending it again says what is wrong, and when there were too many. */
    public function test_sending_the_mail_again_says_what_happened(): void
    {
        Mail::fake();
        $this->installedOnTheCommandLine();
        $sent = 'The mail to admin@example.org is on its way.';
        foreach ([$sent, $sent, $sent, 'That was tried several times just now. Please wait a quarter of an hour, and meanwhile look into the spam folder as well.'] as $title) {
            $this->post('/login/confirm-address')->assertRedirect();
            Notification::assertNotified($title);
        }
        Mail::assertSentCount(3);

        $this->travel(16)->minutes();
        Mail::swap(new MailManager($this->app));
        config(['mail.default' => 'broken', 'mail.mailers.broken' => ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 9, 'timeout' => 2]]);
        $this->post('/login/confirm-address')->assertRedirect();
        Notification::assertNotified('The mail to admin@example.org could not be sent.');
    }

    public function test_the_login_after_the_installation_ends_after_an_hour_and_only_the_link_of_the_installer_opens_it(): void
    {
        Mail::fake();
        $link = self::openLink($this->installInSteps());
        $this->travel(61)->minutes();
        $this->get($link)->assertRedirect('/login');
        $this->assertGuest();

        $admin = Person::query()->sole();
        // Only the link of the installer opens this way, no link of a mail.
        $this->flushSession()->get('/install/open/'.app(LoginLinks::class)->issue($admin)['token'])->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_the_lines_of_the_set_up_script_leave_env(): void
    {
        $env = storage_path('framework/testing-install-mail.env');
        file_put_contents($env, "APP_NAME=Kasmin\nKASMIN_MAIL_HOST=mail.example.org\nKASMIN_MAIL_PASSWORD=from-setup\nKASMIN_ADMIN_EMAIL=admin@example.org\nKASMIN_INSTALL_TOKEN=x\n");
        InstallMail::forgetEnv(new EnvFile($env));
        $this->assertSame("APP_NAME=Kasmin\nKASMIN_INSTALL_TOKEN=x\n", file_get_contents($env));
        @unlink($env);
    }

    public function test_in_a_container_the_tested_mail_server_is_the_only_account(): void
    {
        config(['kasmin.runtime' => 'docker']);
        putenv('KASMIN_MAIL_HOST=smtp.example.org');

        $this->assertInstalled($this->installInSteps());
        $this->assertSame(1, MailAccount::query()->count());
        $this->assertSame('camp@example.org', MailAccount::query()->value('from_address'), 'the sender is part of the one account');
        $this->assertSame('tls', MailAccount::main()?->smtp_encryption);
    }

    public function test_the_command_line_installer_asks_tests_and_stores_the_mail_server(): void
    {
        $options = ['--organisation' => 'Example Camp Association', '--locale' => 'en', '--admin-first-name' => 'Alex', '--admin-last-name' => 'Example',
            '--admin-email' => 'admin@example.org', '--accept-disclaimer' => true, '--template' => 'none', '--accounting' => 'no'];

        // Without a terminal and without options: no mail server, with a warning.
        @unlink(ConfiguredMarker::path());
        $this->artisan('kasmin:install', $options + ['--no-interaction' => true])->expectsOutputToContain('No mail server is set up')->assertSuccessful(); // @phpstan-ignore method.nonObject
        $this->assertFileExists(ConfiguredMarker::path(), 'N7 (211B): the set-up script opens nothing after an installation without it');
        $this->assertNull(MailAccount::main());

        // Options: tested; a failed test stops a script.
        Schema::dropAllTables();
        $this->mailServer->failure = new SmtpCheckFailed('login', '535 Authentication failed');
        $smtp = ['--smtp-host' => 'smtp.example.org', '--smtp-encryption' => 'tls', '--smtp-username' => 'camp@example.org', '--smtp-password' => 'pw', '--mail-from' => 'camp@example.org', '--no-interaction' => true];
        $this->artisan('kasmin:install', $options + $smtp)->expectsOutputToContain('--skip-mail-test')->assertFailed(); // @phpstan-ignore method.nonObject
        $this->assertFalse(Schema::hasTable('mail_accounts'));
        $this->mailServer->failure = null;
        $this->artisan('kasmin:install', $options + $smtp)->expectsOutputToContain('Test mail sent to admin@example.org')->assertSuccessful(); // @phpstan-ignore method.nonObject
        $account = MailAccount::query()->firstOrFail();
        $this->assertSame(['smtp.example.org', 587], [$account->smtp_host, $account->smtp_port]); // STARTTLS on port 587

        // In a terminal: asked; after a failed test the person corrects the data.
        Schema::dropAllTables();
        $this->mailServer->sent = [];
        $this->mailServer->failure = new SmtpCheckFailed('login', '535 Authentication failed');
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
        $this->assertSame([], $this->mailServer->sent, 'refused both times');
        $this->assertSame('right', MailAccount::query()->firstOrFail()->smtp_password);
    }
}
