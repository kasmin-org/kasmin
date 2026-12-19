<?php

namespace Tests\Feature\System;

use App\Filament\Pages\SystemStatusPage;
use App\Models\MailAccount;
use App\Models\OutgoingMail;
use App\Models\Person;
use App\Models\Role;
use App\Models\SystemNotification;
use App\Support\Backup\DatabaseRestore;
use App\Support\Install\Defaults;
use App\Support\Install\Requirements;
use App\Support\Mail\MailDns;
use App\Support\Mail\Sender;
use App\Support\System\DatabaseServer;
use App\Support\System\Docs;
use App\Support\System\PhpSupport;
use App\Support\System\Releases;
use App\Support\System\SystemNotifications;
use App\Support\System\SystemStatus;
use App\Support\System\Updater;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Mockery;
use ReflectionProperty;
use Tests\Support\Minisign;
use Tests\TestCase;

class SystemStatusTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        $this->artisan('kasmin:upgrade', ['--no-backup' => true])->run(); // @phpstan-ignore method.nonObject
        Http::fake([
            'endoflife.date/*' => Http::response([
                ['cycle' => PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION, 'eol' => now()->addMonths(10)->toDateString()],
                ['cycle' => '9.9', 'eol' => now()->addYears(3)->toDateString()],
            ]),
            'api.github.com/*' => Http::response([['tag_name' => 'v99.0.0', 'html_url' => 'https://github.com/kasmin-org/kasmin/releases/tag/v99.0.0', 'assets' => []]]),
        ]);
        Cache::flush();
        app(Releases::class)->check(); // what the cron job does once per hour (0.47.1)
    }

    /** The first page of a new installation has several notices: their mails must not hold it up, also when the mail server says nothing. */
    public function test_the_mail_about_a_notice_goes_out_after_the_page(): void
    {
        $this->user('administrator', 'admin@example.org');
        $sent = fn (string $subject): array => OutgoingMail::query()->where('subject', 'Kasmin: '.$subject)->pluck('status')->all();
        $raise = fn (string $title): SystemNotification => app(SystemNotifications::class)->raise(Str::slug($title), 'warning', ['de' => $title, 'en' => $title], ['de' => 'x', 'en' => 'x']);
        $raise('From the cron job');
        $this->assertSame(['sent'], $sent('From the cron job'), 'a command sends it at once');

        $console = new ReflectionProperty(Application::class, 'isRunningInConsole');
        $console->setValue(app(), false); // as in a request of a browser
        $raise('From a page');
        $this->assertSame(['queued'], $sent('From a page'));
        app(DeferredCallbackCollection::class)->invoke();
        $console->setValue(app(), true);
        $this->assertSame(['sent'], $sent('From a page'));
    }

    /** The cron job may take the mail out of the queue before the page gets to it: one of both sends it. */
    public function test_the_mail_about_a_notice_goes_out_once_also_when_the_cron_job_is_faster(): void
    {
        $this->user('administrator', 'admin@example.org');
        $console = new ReflectionProperty(Application::class, 'isRunningInConsole');
        $console->setValue(app(), false);
        app(SystemNotifications::class)->raise('faster', 'warning', ['de' => 'Faster', 'en' => 'Faster'], ['de' => 'x', 'en' => 'x']);
        $console->setValue(app(), true);
        $mail = OutgoingMail::query()->where('subject', 'Kasmin: Faster')->sole();
        $this->assertSame(1, app(Sender::class)->process()['sent']);
        app(DeferredCallbackCollection::class)->invoke();
        $this->assertSame(['sent', 1], [$mail->refresh()->status, $mail->attempts], 'sent once');
    }

    private function user(string $role, string $email): Person
    {
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);

        return self::loginAddress($person->id, $email);
    }

    private function databaseServer(string $kind, string $version): void
    {
        $this->app->instance(DatabaseServer::class, new class($kind, $version) extends DatabaseServer
        {
            public function __construct(private readonly string $kind, private readonly string $version) {}

            /** @return array{kind: string, version: string} */
            public function detect(): array
            {
                return ['kind' => $this->kind, 'version' => $this->version];
            }
        });
    }

    public function test_an_old_database_server_is_a_red_error_on_an_existing_installation(): void
    {
        $this->assertNull(collect(app(SystemStatus::class)->checks())->firstWhere('key', 'database_version'));
        $this->databaseServer('MariaDB', '10.6.28');
        $checks = app(SystemStatus::class)->checks();
        $check = collect($checks)->firstWhere('key', 'database_version');
        // 0.47.2 (review 0.47.1 / 4B): red, not yellow – no security updates, and the self-update installs nothing newer.
        $this->assertSame('error', $check['status'] ?? null);
        $this->assertStringContainsString('Database server: MariaDB 10.6.28. Needed: at least MariaDB 10.11 or MySQL 8.4.', (string) $check['detail']);
        $this->assertStringContainsString('The hoster (the operator of the web space) has to upgrade the database server', (string) $check['detail'], 'the text of the update page (0.47.1)');
        $this->assertStringEndsWith('/admin/hosting/', (string) $check['url']);
        // Kasmin keeps working: the requirements of the installation are not failed for it.
        $this->assertNull(collect($checks)->firstWhere('key', 'requirement'));
        $this->assertTrue(app(Requirements::class)->passes(databaseVersion: false));
        $this->assertFalse(app(Requirements::class)->passes());
    }

    public function test_an_old_database_server_raises_a_system_notification_mailed_once_and_resolved_after_the_upgrade(): void
    {
        // 0.47.2 (review 0.47.1 / 4B).
        $this->user('administrator', 'admin@example.org');
        $check = fn () => $this->artisan('kasmin:system:check')->run(); // @phpstan-ignore method.nonObject
        $this->databaseServer('MySQL', '8.0.40');
        $check();
        $notification = SystemNotification::query()->where('key', 'database_version')->sole();
        $this->assertSame(['danger', null], [$notification->level, $notification->resolved_at]);
        $this->assertStringContainsString('Database server: MySQL 8.0.40. Needed: at least MariaDB 10.11 or MySQL 8.4.', $notification->text('message', 'en'));
        $this->assertStringContainsString('Please forward this message or a screenshot of it to your hoster.', $notification->text('message', 'en'));
        $this->assertStringContainsString('Datenbankserver: MySQL 8.0.40.', $notification->text('message', 'de'));
        $this->assertSame('Der Datenbankserver ist zu alt', $notification->text('title', 'de'));
        $mails = fn () => OutgoingMail::query()->where('subject', 'Kasmin: The database server is too old')->count();
        $this->assertSame(1, $mails());

        // The check runs every hour: one notification, one mail.
        $this->travel(1)->hours();
        $check();
        $this->assertSame(1, SystemNotification::query()->where('key', 'database_version')->count());
        $this->assertSame(1, $mails());

        // A server that cannot be asked changes nothing; the upgraded one resolves it.
        $this->app->instance(DatabaseServer::class, new class extends DatabaseServer
        {
            public function detect(): ?array
            {
                return null;
            }
        });
        $this->travel(1)->hours();
        $check();
        $this->assertNull($notification->refresh()->resolved_at);
        $this->databaseServer('MySQL', '8.4.3');
        $this->travel(1)->hours();
        $check();
        $this->assertNotNull($notification->refresh()->resolved_at);
        $this->assertNull(collect(app(SystemStatus::class)->checks())->firstWhere('key', 'database_version'));
    }

    public function test_lowest_php_version_and_new_release_are_detected(): void
    {
        $this->assertTrue(app(PhpSupport::class)->isLowestSupported());
        $this->assertTrue(app(Releases::class)->updateAvailable());
    }

    public function test_system_notifications_go_only_to_administrators_and_are_mailed_once(): void
    {
        $admin = $this->user('administrator', 'admin@example.org');
        $this->user('board', 'board@example.org');

        app(SystemStatus::class)->notify(app(SystemNotifications::class));
        app(SystemStatus::class)->notify(app(SystemNotifications::class));

        $this->assertTrue(SystemNotification::query()->where('key', 'cron_missing')->exists());
        $this->assertTrue(SystemNotification::query()->where('key', 'like', 'php_lowest:%')->exists());
        $this->assertTrue(SystemNotification::query()->where('key', 'kasmin_update:99.0.0')->exists());
        $this->assertTrue(SystemNotification::query()->where('key', 'app_key_not_saved')->exists(), 'S1: the key was never saved');
        $this->assertTrue(SystemNotification::query()->where('key', 'public_url_missing')->exists(), '02e: no public address set');
        $this->assertSame(5, OutgoingMail::query()->where('to_address', 'admin@example.org')->count());
        $this->assertSame(0, OutgoingMail::query()->where('to_address', 'board@example.org')->count());

        $open = app(SystemNotifications::class)->openFor($admin);
        $this->assertCount(5, $open);
        $first = $open->first();
        $this->assertNotNull($first);
        app(SystemNotifications::class)->dismiss($first, $admin);
        $this->assertCount(4, app(SystemNotifications::class)->openFor($admin));

        // Scheduler runs → cron notification resolved.
        SystemStatus::heartbeat();
        app(SystemStatus::class)->notify(app(SystemNotifications::class));
        $this->assertNotNull(SystemNotification::query()->where('key', 'cron_missing')->value('resolved_at'));
    }

    public function test_status_page_only_for_administrators(): void
    {
        $this->withoutMiddleware(AuthenticateSession::class);
        $admin = $this->user('administrator', 'admin@example.org');
        $board = $this->user('board', 'board@example.org');

        $this->actingAs($board)->withSession(['two_factor_passed' => true])->get('/admin/system')->assertForbidden();
        $this->actingAs($admin)->withSession(['two_factor_passed' => true])->get('/admin/system')
            ->assertOk()->assertSee('Cron job')->assertSee('Mail: DNS records')->assertSee('Cron job not configured');
    }

    /** Without the token of the web cron the page makes it on request – never an address with the token that can start updates. */
    public function test_the_status_page_creates_the_address_of_the_web_cron(): void
    {
        $dir = sys_get_temp_dir().'/kasmin-cron-token-'.Str::random(8);
        File::ensureDirectoryExists($dir);
        file_put_contents($dir.'/.env', "APP_ENV=production\n");
        config(['kasmin.runtime' => 'webhost', 'kasmin.cron_token' => null, 'kasmin.hook_token' => str_repeat('h', 40)]);
        $this->actingAs($this->user('administrator', 'admin@example.org'));
        try {
            // .env is missing: the page says how to add the line by hand.
            $page = Livewire::test(SystemStatusPage::class)->assertSeeHtml('data-cron-no-token')->assertDontSee(str_repeat('h', 40))->assertSee('KASMIN_CRON_TOKEN=')
                ->call('createCronAddress')->assertNotified('Kasmin cannot change the file .env.')->assertSeeHtml('data-cron-no-token');

            $this->app->useEnvironmentPath($dir);
            $page->call('createCronAddress')->assertNotified('The address for the web cron has been created.')->assertSeeHtml('data-cron-web')->assertDontSeeHtml('data-cron-no-token');
            $this->assertMatchesRegularExpression('/^APP_ENV=production\nKASMIN_CRON_TOKEN=([A-Za-z0-9]{48})\n$/', $env = (string) file_get_contents($dir.'/.env'));
            $page->call('createCronAddress');
            $this->assertSame($env, file_get_contents($dir.'/.env'), 'a token that is there stays');
        } finally {
            File::deleteDirectory($dir);
        }
        $this->actingAs($this->user('board', 'board@example.org'));
        Livewire::test(SystemStatusPage::class)->assertForbidden();
    }

    public function test_dns_check_suggests_records_and_warns_about_weak_dmarc(): void
    {
        $records = [
            'example.org' => [['txt' => 'v=spf1 mx -all']],
            '_dmarc.example.org' => [['txt' => 'v=DMARC1; p=none']],
        ];
        $dns = new MailDns(fn (string $name) => $records[$name] ?? []);
        $account = MailAccount::query()->create(['name' => 'Direct', 'delivery' => 'direct', 'smtp_host' => '', 'dkim_selector' => 'kasmin1', 'dkim_domain' => 'example.org']);
        $record = $account->generateDkimKey();

        $report = $dns->check('example.org', $account);
        $checks = [];
        foreach ($report['checks'] as $c) {
            $checks[$c['record']] = $c;
        }
        $this->assertSame('ok', $checks['SPF']['status']);
        $this->assertSame('error', $checks['DKIM']['status']);
        $this->assertStringContainsString($record, (string) $checks['DKIM']['suggestion']);
        $this->assertSame('warning', $checks['DMARC']['status']);
        $this->assertStringContainsString('p=reject', (string) $checks['DMARC']['suggestion']);
        $this->assertTrue(MailDns::canSignDkim());
    }

    public function test_updater_is_disabled_in_docker_and_checks_requirements(): void
    {
        config(['kasmin.runtime' => 'docker']);
        $pre = app(Updater::class)->precheck();
        $this->assertFalse($pre['passes']);
        $this->assertFalse(app(Updater::class)->available());

        config(['kasmin.runtime' => null]);
        $this->assertTrue(collect(app(Updater::class)->precheck()['checks'])->contains(fn ($c) => str_starts_with($c['label'], 'PHP '.PHP_VERSION)));
        $this->assertFalse(app(Updater::class)->finish('wrong-token'));
        app()->setLocale('de');
        $labels = array_column(app(Updater::class)->precheck()['checks'], 'label');
        $this->assertContains('PHP-Erweiterung intl', $labels);
        $this->assertSame([], preg_grep('/extension|function|writable|disk|running|release|system\./', $labels), 'in the language of the page');
    }

    public function test_package_10_the_status_says_whether_updates_are_checked_by_their_signature(): void
    {
        $updater = Mockery::mock(Updater::class, [app(Releases::class)])->makePartial();
        $updater->shouldReceive('available')->andReturn(true); // not in Docker
        $this->app->instance(Updater::class, $updater);
        /** @return array<string, mixed>|null */
        $check = fn (): ?array => collect(app(SystemStatus::class)->checks())->firstWhere('key', 'release_signature');
        $this->assertSame(['info', __('system.signature.no_key')], [$check()['status'] ?? null, $check()['detail'] ?? null], 'no key yet: the checksum only');

        $key = Minisign::keyPair();
        config(['kasmin.release_keys' => [$key['id'] => $key['public']]]);
        $this->assertSame(['ok', __('system.signature.on', ['ids' => $key['id']])], [$check()['status'] ?? null, $check()['detail'] ?? null]);
        config(['kasmin.release_keys' => ['0123456789ABCDEF' => $key['public']]]);
        $this->assertSame('error', $check()['status'] ?? null, 'a key that does not match its id');

        config(['kasmin.runtime' => 'docker']);
        $this->app->forgetInstance(Updater::class);
        $this->assertNull($check(), 'Docker: the image is updated, not the files');
    }

    public function test_requirements_name_every_item_and_the_database_version_and_memory_are_shown(): void
    {
        /** @var array<string, array{items: list<array{name: string, purpose: string}>, detail: string}> $checks */
        $checks = collect(app(SystemStatus::class)->checks())->keyBy('key')->all();
        $names = array_column($checks['requirements']['items'], 'name');
        foreach (['pdo_mysql', 'dom', 'zip', 'curl', 'proc_open()', 'storage/', 'bootstrap/cache/'] as $name) {
            $this->assertContains($name, $names);
        }
        foreach ($checks['requirements']['items'] as $item) {
            $this->assertNotSame('', $item['purpose'], $item['name']);
            $this->assertStringNotContainsString('system.requirements', $item['purpose'], 'missing text for '.$item['name']);
        }
        $this->assertMatchesRegularExpression('/(MariaDB|MySQL|SQLite) \d+\.\d+/', $checks['database']['detail']);
        $this->assertArrayHasKey('memory', $checks);
        $this->assertGreaterThanOrEqual(128, Requirements::memoryMb());

        $this->withoutMiddleware(AuthenticateSession::class);
        $this->actingAs($this->user('administrator', 'admin@example.org'))->withSession(['two_factor_passed' => true])->get('/admin/system')->assertOk()->assertSeeHtml('data-requirements')->assertSee('pdo_mysql')->assertSee('exact amounts of money')->assertSeeHtml(route('admin.phpinfo'));
        // Backups have their own page since B11.
        $backups = $this->withSession(['two_factor_passed' => true])->get('/admin/backups')->assertOk()->assertSeeHtml('data-backups');
        if (DatabaseRestore::available()) { // only on MariaDB/MySQL
            $backups->assertSeeHtml('<strong>restore</strong>');
        }
    }

    public function test_phpinfo_only_for_administrators_and_without_the_environment(): void
    {
        $this->withoutMiddleware(AuthenticateSession::class);
        $admin = $this->user('administrator', 'admin@example.org');
        $board = $this->user('board', 'board@example.org');
        $this->actingAs($board)->withSession(['two_factor_passed' => true])->get('/admin/system/phpinfo')->assertForbidden();
        putenv('KASMIN_TEST_SECRET=must-not-show');
        $_ENV['KASMIN_TEST_SECRET'] = $_SERVER['KASMIN_TEST_SECRET'] = 'must-not-show';
        $response = $this->actingAs($admin)->withSession(['two_factor_passed' => true])->get('/admin/system/phpinfo')->assertOk();
        $this->assertStringContainsString('memory_limit', (string) $response->getContent());
        $this->assertStringNotContainsString('must-not-show', (string) $response->getContent());
        $this->assertDatabaseHas('audit_events', ['action' => 'system.phpinfo_viewed']);
    }

    public function test_help_links_follow_the_language_of_the_interface(): void
    {
        $this->assertStringStartsWith('https://www.kasmin.org/docs/', Docs::url('admin/hosting'));
        app()->setLocale('de');
        $this->assertStringStartsWith('https://www.kasmin.org/de/docs/', Docs::url('admin/hosting'));
        $this->assertStringEndsWith('/admin/hosting/', Docs::url('admin/hosting'));
    }

    public function test_the_page_shown_while_files_are_replaced_needs_no_framework(): void
    {
        $stub = base_path('resources/maintenance/updating.php');
        $run = function (string $uri, string $accept = 'text/html') use ($stub): string {
            $copy = sys_get_temp_dir().'/kasmin-maintenance-'.bin2hex(random_bytes(4)).'.php';
            copy($stub, $copy);
            $code = '$_SERVER["REQUEST_URI"]='.var_export($uri, true).';$_SERVER["HTTP_ACCEPT"]='.var_export($accept, true).';$_SERVER["HTTP_ACCEPT_LANGUAGE"]="de-AT";require '.var_export($copy, true).';echo "PASSED-ON";';
            $out = (string) shell_exec(escapeshellarg(PHP_BINARY).' -r '.escapeshellarg($code));
            unlink($copy);

            return $out;
        };
        $this->assertStringContainsString('Kasmin wird gerade aktualisiert', $run('/admin/people'));
        $this->assertStringNotContainsString('PASSED-ON', $run('/admin/people'));
        $this->assertStringContainsString('"message"', $run('/api/v1/people', 'application/json'));
        $this->assertStringContainsString('PASSED-ON', $run('/system/update/finish'));
        $this->assertStringContainsString('PASSED-ON', $run('/system/hooks/demo-reset'));
    }
}
