<?php

namespace Tests\Feature\Install;

use App\Models\MailAccount;
use App\Models\SenderProfile;
use App\Support\Install\Defaults;
use App\Support\Install\InstallationRefused;
use App\Support\Install\InstallationRequest;
use App\Support\Install\Installer;
use App\Support\Install\MailSuggestions;
use App\Support\Mail\MailEncryption;
use App\Support\Mail\SmtpCheck;
use App\Support\Mail\SmtpCheckFailed;
use App\Support\Schema\SchemaGuard;
use App\Support\Settings;
use App\Support\System\CronCommands;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

/**
 * N2: the web installer in steps (4 organisation, 5 mail server, 6 administrator, 7 content), the proposals for the mail server,
 * the one installation service of all three ways and the commands of the cron job.
 */
class InstallWizardTest extends TestCase
{
    use OpensWizardSteps;

    /** @var list<array{what: string, smtp: array<string, mixed>, to: ?string}> */
    private static array $checks = [];

    private static ?SmtpCheckFailed $failure = null;

    protected function installFromSchemaSnapshot(): bool
    {
        return false;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->withoutMiddleware(ThrottleRequests::class);
        Schema::dropAllTables();
        self::$checks = [];
        self::$failure = null;
        $this->app->instance(SmtpCheck::class, new class extends SmtpCheck
        {
            public function check(array $smtp, string $to, string $subject, string $text): void
            {
                InstallWizardTest::record('mail', $smtp, $to);
            }

            public function login(array $smtp): void
            {
                InstallWizardTest::record('login', $smtp, null);
            }
        });
    }

    protected function tearDown(): void
    {
        Schema::dropAllTables();
        RefreshDatabaseState::$migrated = false;
        parent::tearDown();
    }

    /** @param  array<string, mixed>  $smtp */
    public static function record(string $what, array $smtp, ?string $to): void
    {
        if (self::$failure !== null) {
            throw self::$failure;
        }
        self::$checks[] = ['what' => $what, 'smtp' => $smtp, 'to' => $to];
    }

    public function test_a_step_opens_only_after_the_steps_before_it_and_back_needs_no_valid_fields(): void
    {
        $this->get('/install?step=6&lang=en&token='.self::INSTALL_TOKEN)->assertOk()->assertSeeHtml('data-step="4"')
            ->assertSeeHtml('<li class="current" aria-current="step" data-step="4">')
            ->assertDontSeeHtml('href="'.url('/install').'?step=5"'); // a locked step is no link
        // A step that is not unlocked is not taken either.
        $this->post('/install', ['token' => self::INSTALL_TOKEN, 'step' => 7, 'template' => 'camp', 'defaults' => 'yes', 'accounting' => 'no'])->assertRedirect('/install?step=4');
        $this->assertFalse(Schema::hasTable('people'));
        // Forward only with valid fields.
        $this->post('/install', ['token' => self::INSTALL_TOKEN, 'step' => 4, 'action' => 'next', 'locale' => 'en', 'organisation' => '', 'public_url' => 'ftp://x'])
            ->assertSessionHasErrors(['organisation', 'public_url']);
        $this->post('/install', ['token' => self::INSTALL_TOKEN, 'step' => 4, 'action' => 'next', 'locale' => 'en', 'organisation' => 'Example Club', 'public_url' => 'https://camp.example.org'])
            ->assertRedirect('/install?step=5');
        // Back without valid fields; the steps 1–3 of the set-up script are done and no links.
        $this->post('/install', ['token' => self::INSTALL_TOKEN, 'step' => 5, 'action' => 'back', 'smtp_host' => 'https://wrong'])->assertRedirect('/install?step=4');
        $page = $this->get('/install?step=5&lang=en')->assertOk()->assertSeeHtml('href="'.url('/install').'?step=4"');
        $this->assertMatchesRegularExpression('/<li class="done" data-step="3"><span>/', (string) $page->getContent());
        $this->get('/install?step=4&lang=en')->assertSeeHtml('value="Example Club"')->assertSee('Server checked: PHP');
    }

    public function test_the_whole_wizard_installs_with_one_question_each(): void
    {
        $this->wizardStep(5);
        // Step 5: the login at the server only, or a test mail to an address; the password is kept encrypted until step 7.
        $smtp = ['token' => self::INSTALL_TOKEN, 'step' => 5, 'action' => 'next', 'mail' => 'smtp', 'smtp_host' => 'w0123.webhost.example', 'smtp_port' => '25',
            'smtp_encryption' => 'none', 'smtp_username' => 'kasmin@camp.example.org', 'smtp_password' => 'pw-Secret#1', 'mail_from_address' => 'kasmin@example.org', 'mail_from_name' => ''];
        self::$failure = new SmtpCheckFailed('login', '535 Authentication failed');
        $this->post('/install', $smtp)->assertSessionHasErrors('mail');
        $this->assertStringNotContainsString('pw-Secret#1', (string) json_encode(session()->all()), 'never the password in the session in plain text');
        self::$failure = null;
        $this->post('/install', $smtp + ['mail_test_to' => 'Office@Example.org'])->assertRedirect('/install?step=6');
        $this->assertSame(['mail', 'office@example.org', 'none', 25], [self::$checks[0]['what'], self::$checks[0]['to'], self::$checks[0]['smtp']['encryption'], self::$checks[0]['smtp']['port']]);
        $this->assertStringNotContainsString('pw-Secret#1', (string) json_encode(session()->all()));
        $this->post('/install', ['token' => self::INSTALL_TOKEN, 'step' => 6, 'action' => 'next', 'admin_name' => 'Alex Example', 'admin_email' => 'Admin@Example.org'])->assertRedirect('/install?step=7');
        $this->get('/install?step=7&lang=en')->assertOk()->assertSeeHtml('data-accounting-parts');
        // On web hosting the installation writes a token for the web cron to .env (here: a file of the test).
        $env = sys_get_temp_dir().'/kasmin-wizard-env-'.bin2hex(random_bytes(4));
        mkdir($env);
        file_put_contents($env.'/.env', "APP_ENV=testing\n");
        $this->app->useEnvironmentPath($env);
        config(['kasmin.hook_token' => null, 'kasmin.cron_token' => null]);
        $done = $this->post('/install', ['token' => self::INSTALL_TOKEN, 'step' => 7, 'action' => 'next', 'template' => 'club', 'defaults' => 'yes', 'accounting' => 'no', 'budgets' => '1', 'disclaimer' => '1'])
            ->assertOk()->assertSee('Kasmin is installed')->assertSee('The test mail to office@example.org was sent.')->assertSeeHtml('data-install-cron');

        $account = MailAccount::main();
        $this->assertSame(['w0123.webhost.example', 25, 'none', 'pw-Secret#1'], [$account?->smtp_host, $account?->smtp_port, $account?->smtp_encryption, $account?->smtp_password]);
        $this->assertSame('Example Camp via Kasmin', SenderProfile::main()?->from_name, 'the proposed sender name');
        $this->assertSame(['0', '0'], [Settings::get('use_accounting'), Settings::get('use_budgets')], '"No" without the parts');
        // The cron job: the command line of this installation and the address of the web cron with its token.
        $done->assertSee(CronCommands::commandLine())->assertSeeHtml('data-cron-web');
        $this->assertNotNull(CronCommands::webUrl());
        // Review of N2: a token of its own, which opens only the web cron – never KASMIN_HOOK_TOKEN (it would switch the hooks on).
        $this->assertMatchesRegularExpression('/^KASMIN_CRON_TOKEN=[A-Za-z0-9]{48}$/m', (string) file_get_contents($env.'/.env'));
        $this->assertStringNotContainsString('KASMIN_HOOK_TOKEN', (string) file_get_contents($env.'/.env'));
        @unlink($env.'/.env');
        @rmdir($env);
        $this->get('/install')->assertRedirect('/');
    }

    public function test_the_mail_server_of_the_set_up_script_or_a_container_is_not_asked_again(): void
    {
        foreach (['KASMIN_MAIL_HOST=smtp.example.org', 'KASMIN_MAIL_ENCRYPTION=tls', 'KASMIN_MAIL_FROM_ADDRESS=camp@example.org', 'KASMIN_MAIL_PASSWORD=from-setup'] as $variable) {
            putenv($variable);
        }
        try {
            $this->wizardStep(5)->assertSeeHtml('data-mail-given')->assertSee('Server smtp.example.org, port 25, encryption: STARTTLS')->assertDontSeeHtml('name="smtp_host"');
            $this->post('/install', ['token' => self::INSTALL_TOKEN, 'step' => 5, 'mail' => 'given'])->assertRedirect('/install?step=6');
            $this->assertSame([], self::$checks, 'taken as it is');
            $this->get('/install?step=5&change_mail=1&lang=en')->assertSeeHtml('value="smtp.example.org"')->assertDontSee('from-setup');
        } finally {
            foreach (['KASMIN_MAIL_HOST', 'KASMIN_MAIL_ENCRYPTION', 'KASMIN_MAIL_FROM_ADDRESS', 'KASMIN_MAIL_PASSWORD'] as $name) {
                putenv($name);
            }
        }
    }

    public function test_the_mail_step_proposes_server_sender_and_warns_without_encryption(): void
    {
        $page = $this->wizardStep(5)->assertOk();
        $page->assertSeeHtml('value="kasmin@example.org"')->assertSeeHtml('value="Example Camp via Kasmin"')->assertSeeHtml('data-suggest="mail.example.org"');
        $this->assertMatchesRegularExpression('/data-mail-warning data-own="[^"]*"\s+hidden/', (string) $page->getContent(), 'no warning with encryption');
        $this->post('/install', ['token' => self::INSTALL_TOKEN, 'step' => 5, 'action' => 'next', 'mail' => 'smtp', 'smtp_host' => 'mail.example.org', 'smtp_encryption' => 'none',
            'mail_from_address' => 'no'])->assertSessionHasErrors('mail_from_address');
        $again = $this->get('/install?step=5&lang=en');
        $this->assertDoesNotMatchRegularExpression('/data-mail-warning data-own="[^"]*"\s+hidden/', (string) $again->getContent(), 'the yellow warning for a foreign server');
        $again->assertSee('Encryption strongly recommended');
    }

    public function test_the_registrable_domain_the_ptr_name_and_the_warning(): void
    {
        $this->assertSame('kasmin.org', MailSuggestions::registrableDomain('demo-dev.kasmin.org'));
        $this->assertSame('verein.or.at', MailSuggestions::registrableDomain('lager.verein.or.at'));
        $this->assertSame('example.co.uk', MailSuggestions::registrableDomain('a.b.example.co.uk'));
        $this->assertSame('example.at', MailSuggestions::registrableDomain('EXAMPLE.AT.'));
        foreach (['co.at', 'localhost', 'camp.localhost', '192.0.2.10', '[2001:db8::1]', 'nodot', ''] as $none) {
            $this->assertNull(MailSuggestions::registrableDomain($none), $none);
        }
        $this->assertSame('kasmin@verein.or.at', MailSuggestions::senderAddress('https://lager.verein.or.at'));
        $this->assertSame('Example Club via Kasmin', MailSuggestions::senderName(' Example Club '));

        // PTR: only the own public address – forward, then backwards (a mock instead of the DNS).
        $asked = [];
        $resolve = function (string $host) use (&$asked): array {
            $asked[] = $host;

            return $host === 'camp.example.org' ? ['198.51.100.20'] : [];
        };
        $reverse = fn (string $ip): ?string => $ip === '198.51.100.20' ? 'w0123.webhost.example.' : null;
        $this->assertSame(['mail.example.org', 'w0123.webhost.example'], MailSuggestions::hosts('https://camp.example.org', $resolve, $reverse));
        $this->assertSame(['camp.example.org'], $asked, 'nothing but the own address');
        $this->assertNull(MailSuggestions::ptrName('camp.example.org', fn () => ['10.0.0.5'], $reverse), 'no PTR of an internal address');
        $this->assertNull(MailSuggestions::ptrName('camp.example.org', $resolve, fn () => '198.51.100.20'), 'an address is no name');
        $this->assertNull(MailSuggestions::ptrName('camp.example.org', $resolve, fn () => 'bad name;rm'));

        // The warning: without encryption and not this server.
        $own = MailSuggestions::ownHosts('https://camp.example.org', ['198.51.100.20'], $resolve, $reverse);
        $this->assertTrue(MailSuggestions::warn('none', 'mail.example.org', 'https://camp.example.org', $own));
        foreach (['localhost', '127.0.0.1', '127.0.1.1', '::1', 'camp.example.org', 'w0123.webhost.example', '198.51.100.20'] as $local) {
            $this->assertFalse(MailSuggestions::warn('none', $local, 'https://camp.example.org', $own), $local);
        }
        $this->assertFalse(MailSuggestions::warn('tls', 'mail.example.org', 'https://camp.example.org', $own));
        $this->assertSame(['ssl', 'tls', 'none'], MailEncryption::VALUES);
        $this->assertSame([465, 25, 25], array_values(MailEncryption::PORTS));
        $this->assertSame('auto_tls=false&require_tls=false', MailEncryption::query('none'));
        $this->assertSame('require_tls=true', MailEncryption::query('tls'));
    }

    public function test_the_cron_commands_name_the_php_and_the_folder_of_this_installation(): void
    {
        $this->assertSame('/usr/bin/php8.4', CronCommands::php('/usr/bin/php8.4', '/usr/bin', fn () => true));
        $this->assertSame('/usr/bin/php', CronCommands::php('/usr/sbin/php-fpm8.4', '/usr/bin', fn (string $p) => $p === '/usr/bin/php'), 'PHP-FPM cannot run artisan');
        $this->assertSame('/opt/lsphp/bin/php', CronCommands::php('/opt/lsphp/bin/lsphp', '/opt/lsphp/bin', fn (string $p) => $p === '/opt/lsphp/bin/php'));
        $this->assertSame('php', CronCommands::php('/usr/lib/cgi-bin/php-cgi', '/nowhere', fn () => false));
        // Review of N2: "php" is often another version than the one of the site – the one of the same version first.
        $this->assertSame('/usr/bin/php8.4', CronCommands::php('/usr/sbin/php-fpm8.4', '/usr/bin', fn () => true, '8.4'));
        $this->assertStringStartsWith('*/5 * * * * cd '.base_path().' && ', CronCommands::commandLine());
        $this->assertStringEndsWith(' artisan schedule:run >/dev/null 2>&1', CronCommands::commandLine());
        config(['kasmin.hook_token' => null, 'kasmin.cron_token' => null]);
        $this->assertNull(CronCommands::webUrl());
        config(['kasmin.hook_token' => str_repeat('t', 40)]);
        $this->assertStringEndsWith('/system/cron?token='.str_repeat('t', 40), (string) CronCommands::webUrl(), 'an installation from before keeps its address');
        config(['kasmin.cron_token' => str_repeat('c', 40)]);
        $this->assertStringEndsWith('/system/cron?token='.str_repeat('c', 40), (string) CronCommands::webUrl(), 'the token of the web cron first');
    }

    public function test_the_web_installer_kasmin_install_and_a_container_use_the_one_installation_service(): void
    {
        $requests = [];
        $installer = Mockery::mock(Installer::class, [app(SchemaGuard::class), app(Defaults::class)])->makePartial();
        $installer->shouldReceive('complete')->andReturnUsing(function (InstallationRequest $request) use (&$requests) {
            $requests[] = $request;
            throw new InstallationRefused('database', 'stopped by the test');
        });
        $this->app->instance(Installer::class, $installer);

        $this->post('/install', ['token' => self::INSTALL_TOKEN, 'organisation' => 'Web', 'locale' => 'en', 'defaults' => 'en', 'admin_name' => 'A B', 'admin_email' => 'a@example.org', 'disclaimer' => '1'])
            ->assertSessionHasErrors(['database' => 'stopped by the test']);
        $this->artisan('kasmin:install', ['--organisation' => 'Cli', '--admin-name' => 'A B', '--admin-email' => 'a@example.org', '--accept-disclaimer' => true, '--no-mail' => true, '--template' => 'camp', '--no-interaction' => true])
            ->assertFailed(); // @phpstan-ignore method.nonObject
        putenv('KASMIN_ORGANISATION=Container');
        putenv('KASMIN_ADMIN_EMAIL=a@example.org');
        try {
            $this->artisan('kasmin:container:setup')->assertFailed(); // @phpstan-ignore method.nonObject
        } finally {
            putenv('KASMIN_ORGANISATION');
            putenv('KASMIN_ADMIN_EMAIL');
        }
        $this->assertSame(['Web', 'Cli', 'Container'], array_map(fn (InstallationRequest $r) => $r->organisation, $requests));
        $this->assertSame(['web', 'cli', null], array_map(fn (InstallationRequest $r) => $r->disclaimer, $requests));
    }
}
