<?php

namespace Tests\Feature\Install;

use App\Support\System\DatabaseEngine;
use App\Support\System\Disclaimer;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * N4 and R26 at the installation: the disclaimer is shown and confirmed before installing (the confirmation is
 * stored), and a database server without InnoDB is refused with a clear message.
 */
class DisclaimerAndInnoDbTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Schema::dropAllTables();
    }

    protected function tearDown(): void
    {
        Schema::dropAllTables();
        RefreshDatabaseState::$migrated = false;
        parent::tearDown();
    }

    /**
     * @param  array<string, string>  $more
     * @return array<string, string>
     */
    private function form(array $more = []): array
    {
        return ['organisation' => 'Example Camp Association', 'locale' => 'en', 'defaults' => 'none', 'admin_name' => 'Alex Example', 'admin_email' => 'admin@example.org'] + $more;
    }

    private function withoutInnoDb(): void
    {
        $this->app->instance(DatabaseEngine::class, new class extends DatabaseEngine
        {
            public function applies(): bool
            {
                return true;
            }

            public function innoDbAvailable(): ?bool
            {
                return false;
            }
        });
    }

    public function test_the_web_installer_shows_the_disclaimer_and_needs_the_confirmation(): void
    {
        $this->get('/install?lang=en&token='.self::INSTALL_TOKEN)->assertOk()->assertSee('data-disclaimer', false)->assertSee('sections 15 and 16 of the AGPL')
            ->assertSee('There is no claim to support, replacement, damages, warranty or guarantee');
        $this->get('/install?token='.self::INSTALL_TOKEN)->assertOk()->assertSee('Haftungsausschluss')->assertSee('Die Nutzung erfolgt auf eigene Gefahr, auch bei Datenverlust.');

        $this->post('/install', ['token' => self::INSTALL_TOKEN] + $this->form())->assertSessionHasErrors(['disclaimer' => 'Please confirm the disclaimer.']);
        $this->assertFalse(Schema::hasTable('people'), 'nothing is installed without the confirmation');

        $this->post('/install', ['token' => self::INSTALL_TOKEN] + $this->form(['disclaimer' => '1']))->assertOk()->assertSee('Kasmin is installed');
        $accepted = app(Disclaimer::class)->accepted();
        $this->assertNotNull($accepted);
        $this->assertSame('web', $accepted['via']);
        $this->assertSame('Alex Example <admin@example.org>', $accepted['name']);
        $this->assertTrue(DB::table('audit_events')->where('action', 'system.disclaimer_accepted')->exists());
    }

    public function test_a_server_without_innodb_is_refused_with_a_clear_message(): void
    {
        $this->withoutInnoDb();
        $this->get('/install?lang=en&token='.self::INSTALL_TOKEN)->assertOk()->assertSee('data-innodb-missing', false)->assertSee('Kasmin needs InnoDB')
            ->assertSee('✗ Database: storage engine InnoDB (MariaDB/MySQL)', false);

        $this->post('/install', ['token' => self::INSTALL_TOKEN] + $this->form(['disclaimer' => '1']))->assertSessionHasErrors(['database']);
        $this->assertFalse(Schema::hasTable('people'));

        $this->artisan('kasmin:install', ['--organisation' => 'x', '--admin-name' => 'x', '--admin-email' => 'a@b.c', '--accept-disclaimer' => true])->assertFailed(); // @phpstan-ignore method.nonObject
        $this->assertFalse(Schema::hasTable('people'));
    }

    public function test_the_update_converts_tables_that_are_not_innodb_before_the_new_tables_of_0_34(): void
    {
        $engine = new class extends DatabaseEngine
        {
            /** @var list<string> */
            public array $converted = [];

            public function applies(): bool
            {
                return true;
            }

            /** @return array<string, string> */
            public function tablesNotInnoDb(): array
            {
                return $this->converted === [] ? ['people' => 'MyISAM', 'groups' => 'MyISAM'] : [];
            }

            public function convert(): array
            {
                return $this->converted = ['people', 'groups'];
            }
        };
        $this->app->instance(DatabaseEngine::class, $engine);
        $files = glob(database_path('migrations/*.php')) ?: [];
        sort($files);
        $convert = array_values(array_filter($files, fn (string $f) => str_contains($f, 'convert_tables_to_innodb')));
        $this->assertCount(1, $convert, 'a migration converts the tables');
        // New tables of 0.34 have foreign keys to people, groups, roles and events: InnoDB refuses them towards MyISAM.
        $this->assertLessThan(array_search(database_path('migrations/2027_04_10_000100_replace_families_by_guardianships.php'), $files, true), array_search($convert[0], $files, true));
        $migration = require $convert[0];
        $migration->up();
        $this->assertSame(['people', 'groups'], $engine->converted);
    }

    public function test_the_cli_installer_asks_for_the_disclaimer(): void
    {
        $question = 'I have read the disclaimer and accept it';
        $this->artisan('kasmin:install', ['--organisation' => 'x', '--locale' => 'en', '--defaults' => 'none', '--admin-name' => 'Alex Example', '--admin-email' => 'admin@example.org', '--template' => 'camp', '--accounting' => 'no', '--no-mail' => true])
            ->expectsOutputToContain('sections 15 and 16 of the AGPL')->expectsConfirmation($question, 'no')->assertFailed(); // @phpstan-ignore method.nonObject
        $this->assertFalse(Schema::hasTable('people'));

        $this->artisan('kasmin:install', ['--organisation' => 'x', '--locale' => 'en', '--defaults' => 'none', '--admin-name' => 'Alex Example', '--admin-email' => 'admin@example.org', '--template' => 'camp', '--accounting' => 'no', '--no-mail' => true])
            ->expectsConfirmation($question, 'yes')->assertSuccessful(); // @phpstan-ignore method.nonObject
        $this->assertSame('cli', app(Disclaimer::class)->accepted()['via'] ?? null);
    }

    public function test_a_script_without_a_terminal_installs_and_leaves_the_confirmation_to_the_system_page(): void
    {
        $this->artisan('kasmin:install', ['--organisation' => 'x', '--locale' => 'en', '--defaults' => 'none', '--admin-name' => 'Alex Example', '--admin-email' => 'admin@example.org', '--no-interaction' => true])
            ->expectsOutputToContain('The disclaimer is not confirmed yet')->assertSuccessful(); // @phpstan-ignore method.nonObject
        $this->assertNull(app(Disclaimer::class)->accepted());
    }
}
