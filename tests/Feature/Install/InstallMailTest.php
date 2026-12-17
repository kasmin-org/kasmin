<?php

namespace Tests\Feature\Install;

use App\Models\MailAccount;
use App\Models\SenderProfile;
use App\Support\Install\ConfiguredMarker;
use App\Support\Install\InstallMail;
use App\Support\Mail\SmtpCheck;
use App\Support\Mail\SmtpCheckFailed;
use App\Support\RuntimeSettings;
use App\Support\System\EnvFile;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 02b (review 0.50 / 1A): the installers ask for the mail server, test it (login and a test mail to the first administrator)
 * and store it as the one mail account of the installation – so that the first login works on web hosting.
 */
class InstallMailTest extends TestCase
{
    use OpensWizardSteps;

    /** @var list<array{smtp: array<string, mixed>, to: string, subject: string}> */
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
                InstallMailTest::$checks[] = ['smtp' => $smtp, 'to' => $to, 'subject' => $subject];
                if (InstallMailTest::$failure !== null) {
                    throw InstallMailTest::$failure;
                }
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

    /**
     * @param  array<string, string>  $mail
     * @return array<string, mixed>
     */
    private function form(array $mail = []): array
    {
        return ['token' => self::INSTALL_TOKEN, 'organisation' => 'Example Camp Association', 'locale' => 'en', 'defaults' => 'none',
            'admin_name' => 'Alex Example', 'admin_email' => 'Admin@Example.org', 'disclaimer' => '1'] + $mail;
    }

    /** @return array<string, string> */
    private function smtp(): array
    {
        return ['mail' => 'smtp', 'smtp_host' => 'smtp.example.org', 'smtp_port' => '', 'smtp_encryption' => 'tls', 'smtp_username' => 'camp@example.org',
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
        $this->post('/install', $this->form($this->smtp()))->assertOk()->assertSee('Kasmin is installed')->assertSee('The mail server is checked. The mail with your login link to admin@example.org');

        $this->assertCount(1, self::$checks);
        $this->assertSame('admin@example.org', self::$checks[0]['to']);
        $this->assertSame('Kasmin: test mail of the installation', self::$checks[0]['subject']);
        // The port of STARTTLS when none is given (N10: 587), the sender name of the organisation, the address in lower case.
        $this->assertSame(['host' => 'smtp.example.org', 'port' => 587, 'encryption' => 'tls', 'username' => 'camp@example.org', 'password' => 'secret-Pass#1',
            'from_address' => 'camp@example.org', 'from_name' => 'Example Camp Association via Kasmin'], self::$checks[0]['smtp']);

        $account = MailAccount::main();
        $this->assertNotNull($account);
        $this->assertSame(['smtp', 'smtp.example.org', 587, 'tls', 'camp@example.org', true], [$account->delivery, $account->smtp_host, $account->smtp_port, $account->smtp_encryption, $account->smtp_username, $account->is_default]);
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

    public function test_a_failed_test_installs_nothing_and_brings_the_form_back_without_the_password(): void
    {
        self::$failure = new SmtpCheckFailed('login', 'Failed to authenticate on SMTP server with username "camp@example.org": 535 5.7.8 Authentication failed');

        $response = $this->from('/install')->post('/install', $this->form($this->smtp()));
        $response->assertRedirect('/install')->assertSessionHasErrors('mail');
        $error = (string) session('errors')->first('mail');
        $this->assertStringContainsString('535 5.7.8 Authentication failed', $error);
        $this->assertStringContainsString('continue without a check', $error);
        $this->assertFalse(Schema::hasTable('people'), 'nothing is installed');
        $this->assertSame('smtp.example.org', session()->getOldInput('smtp_host'));
        $this->assertNull(session()->getOldInput('smtp_password'), 'the password is never kept in the session');

        // The server refused the test mail: the message says so and names the address.
        self::$failure = new SmtpCheckFailed('send', '550 5.7.1 Sender address rejected');
        $this->from('/install')->post('/install', $this->form($this->smtp()))->assertSessionHasErrors('mail');
        $this->assertStringContainsString('refused the test mail to admin@example.org', (string) session('errors')->first('mail'));

        // Corrected: installed.
        self::$failure = null;
        $this->post('/install', $this->form($this->smtp()))->assertOk()->assertSee('Kasmin is installed');
        $this->assertCount(3, self::$checks);
    }

    public function test_the_test_can_be_skipped_knowingly_with_a_warning(): void
    {
        self::$failure = new SmtpCheckFailed('login', 'Connection could not be established');
        $this->post('/install', $this->form($this->smtp() + ['mail_skip_test' => '1']))->assertOk()->assertSee('Kasmin is installed')->assertSeeHtml('stored without the test')->assertSeeHtml('#mail-server');
        $this->assertSame([], self::$checks);
        $this->assertSame('smtp.example.org', MailAccount::main()?->smtp_host);
    }

    public function test_without_a_mail_server_the_done_page_says_that_the_login_mail_does_not_arrive(): void
    {
        $this->post('/install', $this->form(['mail' => 'later', 'smtp_host' => 'ignored']))->assertOk()->assertSee('No mail server is set up');
        $this->assertNull(MailAccount::main());
        $this->assertSame([], self::$checks);
        // As before 02b: a form without the question installs without a mail server.
        Schema::dropAllTables();
        $this->post('/install', $this->form())->assertOk()->assertSee('No mail server is set up');
    }

    public function test_the_fields_of_the_mail_server_are_validated(): void
    {
        $this->post('/install', $this->form(['mail' => 'smtp', 'smtp_host' => 'https://smtp.example.org:465', 'smtp_encryption' => 'plain', 'smtp_port' => '99999', 'mail_from_address' => 'no']))
            ->assertSessionHasErrors(['smtp_host', 'smtp_encryption', 'smtp_port', 'mail_from_address']);
        $this->post('/install', $this->form(['mail' => 'smtp']))->assertSessionHasErrors(['smtp_host', 'smtp_encryption', 'mail_from_address']);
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
        $this->post('/install', $this->form(['mail' => 'smtp', 'smtp_host' => 'mail.example.org', 'smtp_encryption' => 'ssl', 'mail_from_address' => 'camp@example.org']))->assertOk();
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

        $this->post('/install', $this->form($this->smtp()))->assertOk();
        $this->assertSame(1, MailAccount::query()->count());
        $this->assertSame(1, SenderProfile::query()->count());
        $this->assertSame([200, 'office@example.org', 'tls'], [MailAccount::main()?->rate_per_hour, SenderProfile::main()?->reply_to, MailAccount::main()?->smtp_encryption]);
    }

    public function test_the_command_line_installer_asks_tests_and_stores_the_mail_server(): void
    {
        $options = ['--organisation' => 'Example Camp Association', '--locale' => 'en', '--defaults' => 'none', '--admin-name' => 'Alex Example',
            '--admin-email' => 'admin@example.org', '--accept-disclaimer' => true, '--template' => 'camp', '--accounting' => 'no'];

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
