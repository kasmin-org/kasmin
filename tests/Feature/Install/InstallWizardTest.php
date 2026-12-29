<?php

namespace Tests\Feature\Install;

use App\Models\MailAccount;
use App\Support\Install\Defaults;
use App\Support\Install\InstallationRefused;
use App\Support\Install\InstallationRequest;
use App\Support\Install\Installer;
use App\Support\Install\MailSuggestions;
use App\Support\Install\NetworkLookup;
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
 * The web installer in steps (4 organisation, 5 mail server, 6 administrator, 7 content), the proposals for the mail server,
 * the one installation service of all three ways and the commands of the cron job.
 */
class InstallWizardTest extends TestCase
{
    use OpensWizardSteps;

    /** @var list<array{what: string, smtp: array<string, mixed>, to: ?string}> */
    private static array $checks = [];

    private static ?SmtpCheckFailed $failure = null;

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
        $this->post('/install', ['token' => self::INSTALL_TOKEN, 'step' => 7, 'template' => 'camp', 'accounting' => 'no'])->assertRedirect('/install?step=4');
        $this->assertFalse(Schema::hasTable('people'));
        // Forward only with valid fields.
        $this->post('/install', ['token' => self::INSTALL_TOKEN, 'step' => 4, 'action' => 'next', 'locale' => 'en', 'organisation' => '', 'public_url' => 'ftp://x'])
            ->assertSessionHasErrors(['organisation', 'public_url']);
        $this->post('/install', ['token' => self::INSTALL_TOKEN, 'step' => 4, 'action' => 'next', 'locale' => 'en', 'organisation' => 'Example Club', 'public_url' => 'https://club.example.org'])
            ->assertRedirect('/install?step=5');
        // Back without valid fields; the steps 1–3 of the set-up script are done and no links.
        $this->post('/install', ['token' => self::INSTALL_TOKEN, 'step' => 5, 'action' => 'back', 'smtp_host' => 'https://wrong'])->assertRedirect('/install?step=4');
        $page = $this->get('/install?step=5&lang=en')->assertOk()->assertSeeHtml('href="'.url('/install').'?step=4"');
        $this->assertMatchesRegularExpression('/<li class="done" data-step="3"><span>/', (string) $page->getContent());
        $this->get('/install?step=4&lang=en')->assertSeeHtml('value="Example Club"')->assertSee('Server checked: PHP');
    }

    public function test_going_on_without_a_mail_server_is_a_warning_and_the_name_has_two_fields(): void
    {
        $this->assertMatchesRegularExpression('/<p class="ki-warning text-sm" data-mail-later/', (string) $this->wizardStep(5)->getContent());
        $this->wizardStep(6)->assertSeeHtml('name="admin_first_name" required')->assertSeeHtml('name="admin_last_name" required')->assertDontSeeHtml('name="admin_name"');
    }

    public function test_the_whole_wizard_installs_with_one_question_each(): void
    {
        $this->wizardStep(5);
        // Step 5: "Check" logs in (or sends a test mail to an address) and stays on the step; the password is kept
        // encrypted until step 7.
        $smtp = ['token' => self::INSTALL_TOKEN, 'step' => 5, 'action' => 'check', 'mail' => 'smtp', 'smtp_host' => 'w0123.webhost.example', 'smtp_port' => '25',
            'smtp_encryption' => 'none', 'smtp_username' => 'kasmin@club.example.org', 'smtp_password' => 'pw-Secret#1', 'mail_from_address' => 'kasmin@example.org', 'mail_from_name' => ''];
        self::$failure = new SmtpCheckFailed('login', '535 Authentication failed');
        $this->post('/install', $smtp)->assertRedirect('/install?step=5#mail-result')->assertSessionHas('mail_problem');
        $this->assertStringNotContainsString('pw-Secret#1', (string) json_encode(session()->all()), 'never the password in the session in plain text');
        self::$failure = null;
        $this->post('/install', $smtp + ['mail_test_to' => 'Office@Example.org'])->assertRedirect('/install?step=5#mail-result');
        $this->assertSame(['mail', 'office@example.org', 'none', 25], [self::$checks[0]['what'], self::$checks[0]['to'], self::$checks[0]['smtp']['encryption'], self::$checks[0]['smtp']['port']]);
        $this->assertStringNotContainsString('pw-Secret#1', (string) json_encode(session()->all()));
        $checked = $this->get('/install?step=5&lang=en')->assertSee('The test mail to office@example.org was sent.')->assertSeeHtml('data-mail-checked');
        $this->assertMatchesRegularExpression('/class="ki-btn ki-secondary" data-check-mail/', (string) $checked->getContent(), '"Check" is no longer the green button');
        // "Continue" with the fields that were checked (the password field stays empty: the checked one is kept).
        $next = ['action' => 'next', 'smtp_password' => ''] + $smtp;
        $this->post('/install', $next)->assertRedirect('/install?step=6');
        $this->assertCount(1, self::$checks, 'continued without a second check');
        // Back from step 6: the step shows the checked state; a changed field needs a new check (or "Continue without a check").
        $this->get('/install?step=5&lang=en')->assertSeeHtml('data-mail-checked')->assertSeeHtml('value="w0123.webhost.example"')->assertSee('Leave empty to keep the password');
        $this->post('/install', ['smtp_port' => '587'] + $next)->assertRedirect('/install?step=5#mail-result')->assertSessionHas('mail_unchecked');
        $this->get('/install?step=5&lang=en')->assertSeeHtml('data-mail-unchecked')->assertDontSeeHtml('data-mail-checked>');
        $this->post('/install', $next)->assertRedirect('/install?step=6');
        $this->post('/install', ['token' => self::INSTALL_TOKEN, 'step' => 6, 'action' => 'next', 'admin_first_name' => 'Alex', 'admin_last_name' => 'Example', 'admin_email' => 'Admin@Example.org'])->assertRedirect('/install?step=7');
        $this->get('/install?step=7&lang=en')->assertOk()->assertSeeHtml('data-accounting')->assertDontSeeHtml('data-accounting-parts');
        // On web hosting the installation writes a token for the web cron to .env (here: a file of the test).
        $env = sys_get_temp_dir().'/kasmin-wizard-env-'.bin2hex(random_bytes(4));
        mkdir($env);
        file_put_contents($env.'/.env', "APP_ENV=testing\n");
        $this->app->useEnvironmentPath($env);
        config(['kasmin.hook_token' => null, 'kasmin.cron_token' => null]);
        // "Install" begins the installation in stages; the page shows the progress.
        $this->post('/install', ['token' => self::INSTALL_TOKEN, 'step' => 7, 'action' => 'next', 'template' => 'camp', 'accounting' => 'no', 'budgets' => '1', 'disclaimer' => '1'])
            ->assertRedirect('/install');
        $this->get('/install?lang=en')->assertOk()->assertSeeHtml('data-install-progress')->assertSee('Please keep this page open');
        $done = $this->runInstallation();
        $html = self::str($done->json('html'));
        $this->assertStringContainsString('Kasmin is installed', $html);
        $this->assertStringContainsString('The test mail to office@example.org was sent.', $html);
        $this->assertStringContainsString('data-install-cron', $html);

        $account = MailAccount::main();
        $this->assertSame(['w0123.webhost.example', 25, 'none', 'pw-Secret#1'], [$account?->smtp_host, $account?->smtp_port, $account?->smtp_encryption, $account?->smtp_password]);
        $this->assertSame('Example Camp via Kasmin', MailAccount::main()?->from_name, 'the proposed sender name');
        $this->assertSame(['0', '0'], [Settings::get('use_accounting'), Settings::get('use_budgets')], '"No": only invoices');
        // The cron job: the command line of this installation and the address of the web cron with its token.
        $this->assertStringContainsString(e(CronCommands::commandLine()), $html);
        $this->assertStringContainsString('data-cron-web', $html);
        $this->assertNotNull(CronCommands::webUrl());
        // A token of its own, which opens only the web cron – never KASMIN_HOOK_TOKEN (it would switch the hooks on).
        $this->assertMatchesRegularExpression('/^KASMIN_CRON_TOKEN=[A-Za-z0-9]{48}$/m', (string) file_get_contents($env.'/.env'));
        $this->assertStringNotContainsString('KASMIN_HOOK_TOKEN', (string) file_get_contents($env.'/.env'));
        @unlink($env.'/.env');
        @rmdir($env);
        $this->flushSession()->get('/install')->assertRedirect('/'); // closed for every other browser
    }

    public function test_the_disclaimer_of_the_set_up_script_is_not_asked_again_also_without_putenv(): void
    {
        // Where putenv() is disabled (all-inkl) the values of .env are only in $_ENV and $_SERVER.
        $this->assertFalse(getenv('KASMIN_DISCLAIMER_ACCEPTED'));
        $_ENV['KASMIN_DISCLAIMER_ACCEPTED'] = (string) mktime(12, 0, 0, 12, 16, 2026);
        try {
            $this->wizardStep(7)->assertOk()->assertSeeHtml('data-disclaimer-done')->assertSee('Disclaimer confirmed on 16 Dec 2026 (set-up script).')
                ->assertDontSeeHtml('name="disclaimer"');
        } finally {
            unset($_ENV['KASMIN_DISCLAIMER_ACCEPTED']);
        }
        $this->get('/install?step=7&lang=en')->assertSeeHtml('name="disclaimer"');
    }

    public function test_the_mail_server_of_the_set_up_script_or_a_container_is_not_asked_again(): void
    {
        foreach (['KASMIN_MAIL_HOST=smtp.example.org', 'KASMIN_MAIL_ENCRYPTION=tls', 'KASMIN_MAIL_FROM_ADDRESS=camp@example.org', 'KASMIN_MAIL_PASSWORD=from-setup'] as $variable) {
            putenv($variable);
        }
        try {
            $this->wizardStep(5)->assertSeeHtml('data-mail-given')->assertSee('Server smtp.example.org, port 587, encryption: STARTTLS')->assertDontSeeHtml('name="smtp_host"');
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
        // The MX of the domain (club.example.org has none, example.org has one) is the value the field starts with.
        $this->app->instance(NetworkLookup::class, new FakeNetwork(a: ['mx.example.org' => ['203.0.113.25'], 'mail.example.org' => ['203.0.113.26']], mx: ['example.org' => ['mx.example.org']]));
        $page = $this->wizardStep(5)->assertOk();
        // The sender starts empty, with proposals of the domain of this installation.
        $page->assertSeeHtml('data-sender="kasmin@example.org"')->assertSeeHtml('data-sender="no-reply@example.org"')->assertSeeHtml('value="Example Camp via Kasmin"')
            ->assertSeeHtml('data-suggest="mx.example.org"')->assertSee('mail server (MX) of example.org')->assertSeeHtml('value="mx.example.org"')
            ->assertSeeHtml('value="587"');
        $this->assertMatchesRegularExpression('/data-mail-warning data-own="[^"]*" data-check="[^"]*"\s+hidden/', (string) $page->getContent(), 'no warning with encryption');
        $this->post('/install', ['token' => self::INSTALL_TOKEN, 'step' => 5, 'action' => 'next', 'mail' => 'smtp', 'smtp_host' => 'mail.example.org', 'smtp_encryption' => 'none',
            'mail_from_address' => 'no'])->assertSessionHasErrors('mail_from_address');
        $again = $this->get('/install?step=5&lang=en');
        $this->assertDoesNotMatchRegularExpression('/data-mail-warning data-own="[^"]*" data-check="[^"]*"\s+hidden/', (string) $again->getContent(), 'the yellow warning for a foreign server');
        $again->assertSee('Encryption strongly recommended');
        // SSL/TLS on port 587 – a hint.
        $this->post('/install', ['token' => self::INSTALL_TOKEN, 'step' => 5, 'action' => 'next', 'mail' => 'smtp', 'smtp_host' => 'mail.example.org', 'smtp_encryption' => 'ssl',
            'smtp_port' => '587', 'mail_from_address' => 'no']);
        $this->assertDoesNotMatchRegularExpression('/data-port-mismatch\s+hidden/', (string) $this->get('/install?step=5&lang=en')->getContent());
    }

    public function test_the_proposals_for_the_mail_server_and_this_server(): void
    {
        $this->assertSame('kasmin.org', MailSuggestions::registrableDomain('demo-dev.kasmin.org'));
        $this->assertSame('verein.or.at', MailSuggestions::registrableDomain('lager.verein.or.at'));
        $this->assertSame('example.co.uk', MailSuggestions::registrableDomain('a.b.example.co.uk'));
        $this->assertSame('example.at', MailSuggestions::registrableDomain('EXAMPLE.AT.'));
        foreach (['co.at', 'localhost', 'camp.localhost', '192.0.2.10', '[2001:db8::1]', 'nodot', ''] as $none) {
            $this->assertNull(MailSuggestions::registrableDomain($none), $none);
        }
        $this->assertSame(['kasmin@verein.or.at', 'no-reply@verein.or.at'], MailSuggestions::senderAddresses('https://lager.verein.or.at'));
        $this->assertSame([], MailSuggestions::senderAddresses('https://192.0.2.10'), 'never another domain');
        $this->assertSame('Example Club via Kasmin', MailSuggestions::senderName(' Example Club '));
        $this->assertSame(['a.club.example.org', 'club.example.org', 'example.org'], MailSuggestions::mailDomains('https://a.club.example.org/x'));

        // The case of demo-dev (16.12.2026): the site behind Cloudflare, the MX of the parent domain is the web server itself.
        $server = ['SERVER_ADDR' => '85.13.157.89'];
        $net = new FakeNetwork(
            a: ['w0227623.kasserver.com' => ['85.13.157.89'], 'dd34520.kasserver.com' => ['85.13.157.89'], 'demo-dev.kasmin.org' => ['104.21.1.1', '172.67.1.1']],
            ptr: ['85.13.157.89' => 'dd34520.kasserver.com.', '192.168.1.5' => 'internal.lan'],
            mx: ['kasmin.org' => ['w0227623.kasserver.com.']],
            interfaces: ['85.13.157.89', '192.168.1.5', '127.0.0.1'],
        );
        $proposals = MailSuggestions::proposals('https://demo-dev.kasmin.org', $server, $net);
        $this->assertSame(['w0227623.kasserver.com', 'dd34520.kasserver.com'], array_column($proposals, 'host'), 'the MX first, then the PTR of the server; no PTR of an internal address');
        $this->assertSame(['mail server (MX) of kasmin.org, this server', 'reverse lookup (PTR) of 85.13.157.89, this server'], array_column($proposals, 'origin'));
        $this->assertSame([true, true], array_column($proposals, 'local'));
        $this->assertSame([587, 'tls'], [$proposals[0]['port'], $proposals[0]['encryption']], 'STARTTLS on port 587 to begin with');
        // A name that resolves to SERVER_ADDR is this server – no warning without encryption; the domain behind the proxy is not.
        $this->assertFalse(MailSuggestions::warn('none', 'w0227623.kasserver.com', $server, $net));
        $this->assertTrue(MailSuggestions::warn('none', 'demo-dev.kasmin.org', $server, $net), 'the addresses of the proxy are not this server');
        $this->assertTrue(MailSuggestions::warn('none', 'unknown.example.org', $server, $net), 'a name that does not resolve is not this server');
        foreach (['localhost', '127.0.0.1', '127.0.1.1', '::1', '85.13.157.89', '192.168.1.5'] as $local) {
            $this->assertFalse(MailSuggestions::warn('none', $local, $server, $net), $local);
        }
        $this->assertFalse(MailSuggestions::warn('tls', 'unknown.example.org', $server, $net));
        $this->assertTrue(MailSuggestions::isThisServer('w0227623.kasserver.com', MailSuggestions::ownAddresses(['SERVER_ADDR' => '::ffff:85.13.157.89'], new FakeNetwork(a: ['w0227623.kasserver.com' => ['85.13.157.89']]))));

        // Microsoft 365 and Google receive only: their server for sending instead; only names that resolve.
        $net = new FakeNetwork(a: ['smtp.office365.com' => ['52.97.1.1'], 'smtp.gmail.com' => ['142.250.1.1']],
            mx: ['verein.example' => ['verein-example.mail.protection.outlook.com'], 'club.example' => ['aspmx.l.google.com', 'alt1.aspmx.l.google.com'], 'none.example' => ['gone.example']]);
        $this->assertSame([['smtp.office365.com', 'Microsoft 365 (MX of verein.example), sending with STARTTLS, port 587', 587, 'tls']],
            array_map(fn (array $p) => [$p['host'], $p['origin'], $p['port'], $p['encryption']], MailSuggestions::proposals('https://lager.verein.example', [], $net)));
        $this->assertSame(['smtp.gmail.com'], MailSuggestions::hosts('https://club.example', [], $net));
        $this->assertSame([], MailSuggestions::hosts('https://none.example', [], $net), 'an MX that does not resolve is no proposal');

        // The usual ports, the coupling of port and encryption and the pairs that rarely work.
        $this->assertSame(['ssl', 'tls', 'none'], MailEncryption::VALUES);
        $this->assertSame([465, 587, 25], array_values(MailEncryption::PORTS));
        $this->assertSame(['tls', 587], [MailEncryption::DEFAULT, MailEncryption::DEFAULT_PORT]);
        $this->assertSame('465', MailEncryption::portAfterChange('tls', 'ssl', '587'));
        $this->assertSame('25', MailEncryption::portAfterChange('tls', 'none', '587'));
        $this->assertSame('587', MailEncryption::portAfterChange('ssl', 'tls', ''));
        $this->assertSame('2525', MailEncryption::portAfterChange('tls', 'ssl', '2525'), 'a port changed by hand stays');
        $this->assertTrue(MailEncryption::mismatch('ssl', '587'));
        $this->assertTrue(MailEncryption::mismatch('tls', 465));
        $this->assertFalse(MailEncryption::mismatch('tls', '25'));
        $this->assertFalse(MailEncryption::mismatch('none', '25'));
        $this->assertSame('auto_tls=false&require_tls=false', MailEncryption::query('none'));
        $this->assertSame('require_tls=true', MailEncryption::query('tls'));
    }

    public function test_a_typed_mail_server_is_asked_whether_it_is_this_server(): void
    {
        $this->app->instance(NetworkLookup::class, new FakeNetwork(a: ['w0123.webhost.example' => ['198.51.100.20'], 'other.example' => ['203.0.113.9']]));
        $this->wizardStep(5);
        $this->withServerVariables(['SERVER_ADDR' => '198.51.100.20']);
        $this->getJson('/install/mail-host?host=w0123.webhost.example')->assertOk()->assertExactJson(['local' => true]);
        $this->getJson('/install/mail-host?host=other.example')->assertExactJson(['local' => false]);
        $this->getJson('/install/mail-host?host='.urlencode('bad host;rm'))->assertExactJson(['local' => false]);
        $this->flushSession();
        $this->getJson('/install/mail-host?host=w0123.webhost.example')->assertForbidden();
    }

    public function test_the_cron_commands_name_the_php_and_the_folder_of_this_installation(): void
    {
        $this->assertSame('/usr/bin/php8.4', CronCommands::php('/usr/bin/php8.4', '/usr/bin', fn () => true));
        $this->assertSame('/usr/bin/php', CronCommands::php('/usr/sbin/php-fpm8.4', '/usr/bin', fn (string $p) => $p === '/usr/bin/php'), 'PHP-FPM cannot run artisan');
        $this->assertSame('/opt/lsphp/bin/php', CronCommands::php('/opt/lsphp/bin/lsphp', '/opt/lsphp/bin', fn (string $p) => $p === '/opt/lsphp/bin/php'));
        $this->assertSame('php', CronCommands::php('/usr/lib/cgi-bin/php-cgi', '/nowhere', fn () => false));
        // "php" is often another version than the one of the site – the one of the same version first.
        $this->assertSame('/usr/bin/php8.4', CronCommands::php('/usr/sbin/php-fpm8.4', '/usr/bin', fn () => true, '8.4'));
        $this->assertStringStartsWith('*/5 * * * * cd '.base_path().' && ', CronCommands::commandLine());
        $this->assertStringEndsWith(' artisan schedule:run >/dev/null 2>&1', CronCommands::commandLine());
        config(['kasmin.hook_token' => null, 'kasmin.cron_token' => null]);
        $this->assertNull(CronCommands::webUrl());
        config(['kasmin.hook_token' => str_repeat('t', 40)]);
        $this->assertNull(CronCommands::webUrl(), 'never with a token that can also start updates');
        config(['kasmin.cron_token' => str_repeat('c', 40)]);
        $this->assertStringEndsWith('/system/cron?token='.str_repeat('c', 40), (string) CronCommands::webUrl());
    }

    public function test_the_web_installer_kasmin_install_and_a_container_use_the_one_installation_service(): void
    {
        $requests = [];
        $installer = Mockery::mock(Installer::class, [app(SchemaGuard::class), app(Defaults::class)])->makePartial();
        $installer->shouldReceive('prepare')->andReturnUsing(function (InstallationRequest $request) use (&$requests) {
            $requests[] = $request;
            throw new InstallationRefused('database', 'stopped by the test');
        });
        $this->app->instance(Installer::class, $installer);

        $this->installInSteps(['organisation' => 'Web'])->assertSessionHasErrors(['database' => 'stopped by the test']);
        $this->artisan('kasmin:install', ['--organisation' => 'Cli', '--admin-first-name' => 'A', '--admin-last-name' => 'B', '--admin-email' => 'a@example.org', '--accept-disclaimer' => true, '--no-mail' => true, '--template' => 'camp', '--no-interaction' => true])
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

    /** A value of the database or of a JSON answer as text (PHPStan: no cast of mixed). */
    private static function str(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
