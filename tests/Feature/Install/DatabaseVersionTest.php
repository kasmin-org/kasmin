<?php

namespace Tests\Feature\Install;

use App\Support\System\DatabaseServer;
use App\Support\System\SystemStatus;
use App\Support\System\Updater;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/**
 * 0.46.2: Kasmin supports MariaDB from 10.11 and MySQL from 8.4. A new installation refuses older servers (web installer,
 * kasmin:install, kasmin:requirements); an existing installation gets a warning in the system status (SystemStatusTest).
 */
class DatabaseVersionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        // An address of its own: the installer allows 10 requests a minute per address, counted in files across tests.
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.47']);
        Schema::dropAllTables();
    }

    protected function tearDown(): void
    {
        Schema::dropAllTables();
        RefreshDatabaseState::$migrated = false;
        parent::tearDown();
    }

    private function server(string $kind, string $version): void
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

    /** @return array<string, string> */
    private function form(): array
    {
        return ['organisation' => 'Example Camp Association', 'locale' => 'en', 'defaults' => 'none', 'admin_name' => 'Alex Example', 'admin_email' => 'admin@example.org', 'disclaimer' => '1'];
    }

    public function test_the_version_string_of_the_server_is_read(): void
    {
        $this->assertSame(['kind' => 'MariaDB', 'version' => '10.11.6'], DatabaseServer::parse('10.11.6-MariaDB-1:10.11.6+maria~ubu2204'));
        $this->assertSame(['kind' => 'MariaDB', 'version' => '10.6.12'], DatabaseServer::parse('5.5.5-10.6.12-MariaDB'));
        $this->assertSame(['kind' => 'MariaDB', 'version' => '11.8.9'], DatabaseServer::parse('11.8.9-MariaDB-ubu2404'));
        $this->assertSame(['kind' => 'MySQL', 'version' => '8.4.3'], DatabaseServer::parse('8.4.3'));
        $this->assertSame(['kind' => 'MySQL', 'version' => '8.0.36'], DatabaseServer::parse('8.0.36-0ubuntu0.22.04.1'));

        foreach (['MariaDB 10.11.0' => true, 'MariaDB 11.4.2' => true, 'MariaDB 10.10.7' => false, 'MariaDB 10.6.28' => false,
            'MySQL 8.4.0' => true, 'MySQL 9.1.0' => true, 'MySQL 8.0.40' => false, 'MySQL 5.7.44' => false] as $server => $supported) {
            [$kind, $version] = explode(' ', $server);
            $this->assertSame($supported, DatabaseServer::isSupported(['kind' => $kind, 'version' => $version]), $server);
        }
    }

    public function test_the_installation_refuses_mariadb_before_10_11(): void
    {
        $this->server('MariaDB', '10.6.28');
        $this->get('/install?lang=en&token='.self::INSTALL_TOKEN)->assertOk()->assertSee('data-database-too-old', false)
            ->assertSee('✗ Database: MariaDB 10.6.28 (needed: MariaDB 10.11 or MySQL 8.4 or newer)', false);

        $this->post('/install', ['token' => self::INSTALL_TOKEN] + $this->form())->assertSessionHasErrors(['database' => 'The database server is MariaDB 10.6.28. Kasmin needs MariaDB 10.11 or MySQL 8.4 or newer (older versions no longer receive security updates and store times differently) and was not installed. Ask your hoster for a newer database server.']);
        $this->assertFalse(Schema::hasTable('people'));

        $this->artisan('kasmin:install', ['--organisation' => 'x', '--admin-name' => 'x', '--admin-email' => 'a@b.c', '--accept-disclaimer' => true])->expectsOutputToContain('MariaDB 10.6.28')->assertFailed(); // @phpstan-ignore method.nonObject
        $this->assertFalse(Schema::hasTable('people'));
    }

    public function test_the_installation_refuses_mysql_before_8_4_and_accepts_newer_servers(): void
    {
        $this->server('MySQL', '8.0.40');
        $this->post('/install', ['token' => self::INSTALL_TOKEN] + $this->form())->assertSessionHasErrors(['database']);
        $this->assertFalse(Schema::hasTable('people'));
        $this->assertSame(1, Artisan::call('kasmin:requirements'), 'kasmin:requirements fails');
        preg_match('/\{.*\}/s', Artisan::output(), $m);
        $json = (array) json_decode($m[0] ?? '', true);
        $this->assertSame(['mariadb' => '10.11', 'mysql' => '8.4'], $json['database'] ?? null);

        $this->server('MySQL', '8.4.3');
        $this->get('/install?lang=en&token='.self::INSTALL_TOKEN)->assertOk()->assertDontSee('data-database-too-old', false)->assertSee('✓ Database: MySQL 8.4.3', false);
        $this->assertSame(0, Artisan::call('kasmin:requirements'));
        $this->post('/install', ['token' => self::INSTALL_TOKEN] + $this->form())->assertOk()->assertSee('Kasmin is installed');
    }

    public function test_the_self_update_checks_the_database_server_the_new_version_needs(): void
    {
        config(['kasmin.runtime' => null]);
        $assets = 'https://github.com/kasmin-org/kasmin/releases/download/v99.0.0/';
        Http::fake([
            'api.github.com/*' => Http::response(['tag_name' => 'v99.0.0', 'html_url' => 'https://github.com/kasmin-org/kasmin/releases/tag/v99.0.0', 'assets' => [
                ['name' => 'kasmin-v99.0.0.zip', 'browser_download_url' => $assets.'kasmin-v99.0.0.zip'],
                ['name' => 'kasmin-v99.0.0.zip.sha256', 'browser_download_url' => $assets.'kasmin-v99.0.0.zip.sha256'],
                ['name' => 'requirements.json', 'browser_download_url' => $assets.'requirements.json'],
            ]]),
            $assets.'requirements.json' => Http::response(['php' => '8.3.0', 'extensions' => [], 'database' => ['mariadb' => '10.11', 'mysql' => '8.4']]),
        ]);
        $this->server('MariaDB', '10.6.28');
        $pre = app(Updater::class)->precheck();
        $this->assertContains(['label' => 'MariaDB 10.6.28 >= 10.11', 'ok' => false], $pre['checks']);
        $this->assertFalse($pre['passes']);

        $this->server('MySQL', '8.4.3');
        $this->assertContains(['label' => 'MySQL 8.4.3 >= 8.4', 'ok' => true], app(Updater::class)->precheck()['checks']);
    }

    public function test_an_old_database_server_gets_a_message_to_forward_to_the_hoster_on_the_update_page_and_in_the_status(): void
    {
        // 0.47.1 (review 0.46.2 / 6A): server and version, the minimum, why, and that only the hoster can solve it.
        $this->server('MariaDB', '10.6.28');
        app()->setLocale('en');
        $en = DatabaseServer::tooOldMessage(['kind' => 'MariaDB', 'version' => '10.6.28']);
        foreach (['Database server: MariaDB 10.6.28.', 'Needed: at least MariaDB 10.11 or MySQL 8.4.', 'MariaDB 10.6 no longer receives security updates',
            'known error with time stamps', 'The hoster (the operator of the web space) has to upgrade the database server or offer a newer database',
            'forward this message or a screenshot', 'installs no newer version of Kasmin, also no security patch'] as $part) {
            $this->assertStringContainsString($part, $en);
        }
        $de = DatabaseServer::tooOldMessage(['kind' => 'MariaDB', 'version' => '10.6.28'], [], 'de');
        foreach (['Datenbankserver: MariaDB 10.6.28.', 'Nötig: mindestens MariaDB 10.11 oder MySQL 8.4.', 'keine Sicherheitsupdates mehr', 'Fehler mit Zeitstempeln',
            'Das Hosting (der Betreiber des Webspace) muss den Datenbankserver aktualisieren oder eine neuere Datenbank anbieten', 'Screenshot'] as $part) {
            $this->assertStringContainsString($part, $de);
        }
        // MySQL 8.0 has no error with time stamps – only the security updates are named; the minimum of the release counts.
        $mysql = DatabaseServer::tooOldMessage(['kind' => 'MySQL', 'version' => '8.0.40'], ['mariadb' => '11.4', 'mysql' => '8.4']);
        $this->assertStringContainsString('MySQL 8.0 no longer receives security updates', $mysql);
        $this->assertStringContainsString('at least MariaDB 11.4 or MySQL 8.4', $mysql);
        $this->assertStringNotContainsString('time stamps', $mysql);

        // The self-update: the precheck and the refusal (also the mail of the automatic update) carry the text.
        config(['kasmin.runtime' => null]);
        $assets = 'https://github.com/kasmin-org/kasmin/releases/download/v99.0.0/';
        Http::fake([
            'api.github.com/*' => Http::response([['tag_name' => 'v99.0.0', 'html_url' => 'https://github.com/kasmin-org/kasmin/releases/tag/v99.0.0', 'published_at' => '2027-01-01T00:00:00Z', 'assets' => [
                ['name' => 'kasmin-v99.0.0.zip', 'browser_download_url' => $assets.'kasmin-v99.0.0.zip'],
                ['name' => 'kasmin-v99.0.0.zip.sha256', 'browser_download_url' => $assets.'kasmin-v99.0.0.zip.sha256'],
                ['name' => 'requirements.json', 'browser_download_url' => $assets.'requirements.json'],
            ]]]),
            $assets.'requirements.json' => Http::response(['php' => '8.3.0', 'extensions' => [], 'database' => ['mariadb' => '10.11', 'mysql' => '8.4']]),
        ]);
        $this->artisan('migrate', ['--force' => true])->run(); // @phpstan-ignore method.nonObject
        $pre = app(Updater::class)->precheck('99.0.0');
        $this->assertFalse($pre['passes']);
        $this->assertSame($en, $pre['problem']);
        try {
            app(Updater::class)->run('99.0.0');
            $this->fail('refused');
        } catch (RuntimeException $e) {
            $this->assertSame($en, $e->getMessage());
        }
        // Without a requirements.json the minimum of this version counts: a newer version never needs less.
        Http::fake([$assets.'requirements.json' => Http::response('', 404)]);
        $this->assertFalse(app(Updater::class)->precheck('99.0.0')['passes']);

        // The system status shows the same text.
        $check = collect(app(SystemStatus::class)->checks())->firstWhere('key', 'database_version');
        $this->assertSame($en, $check['detail'] ?? null);
    }
}
