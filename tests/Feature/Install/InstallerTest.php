<?php

namespace Tests\Feature\Install;

use App\Models\Person;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The installation itself, through the web and the command line, with the real migrations on every database of the CI –
 * the other installer tests replay the snapshot of the schema (136A).
 */
class InstallerTest extends TestCase
{
    use OpensWizardSteps;

    protected function installFromSchemaSnapshot(): bool
    {
        return false;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->withoutMiddleware(ThrottleRequests::class); // the limit of the installer is kept in a file across the tests of a run
        Schema::dropAllTables();
    }

    protected function tearDown(): void
    {
        Schema::dropAllTables();
        // Other tests use RefreshDatabase; make it migrate again.
        RefreshDatabaseState::$migrated = false;
        parent::tearDown();
    }

    public function test_empty_database_redirects_to_installer(): void
    {
        $this->get('/')->assertRedirect('/install');
        $this->get('/install?token='.self::INSTALL_TOKEN)->assertOk()->assertSee('Kasmin installieren');
        $this->wizardStep(7)->assertOk()->assertSee('No defaults (not recommended)');
    }

    public function test_web_installer_installs_kasmin(): void
    {
        // Like a real installation: no cache table yet, database cache store configured.
        config(['cache.default' => 'database']);
        $this->post('/install', ['token' => self::INSTALL_TOKEN] + [
            'organisation' => 'Example Camp Association',
            'locale' => 'en',
            'defaults' => 'en',
            'admin_name' => 'Alex Example',
            'admin_email' => 'Admin@Example.org',
            'disclaimer' => '1',
        ])->assertOk()->assertSee('Kasmin is installed');

        $this->assertSame('admin@example.org', Person::query()->mayLogIn()->first()?->loginEmail());
        $this->assertSame('en', DB::table('system_meta')->where('key', 'installed_defaults')->value('value'));
        $this->get('/')->assertOk();
        $this->get('/install')->assertRedirect('/');
    }

    public function test_web_installer_validates_input(): void
    {
        $this->post('/install', ['token' => self::INSTALL_TOKEN] + ['organisation' => '', 'locale' => 'xx', 'defaults' => 'all', 'admin_email' => 'no'])
            ->assertSessionHasErrors(['organisation', 'locale', 'defaults', 'admin_name', 'admin_email']);
    }

    public function test_cli_installer_installs_kasmin(): void
    {
        $this->artisan('kasmin:install', [
            '--organisation' => 'Example Camp Association',
            '--locale' => 'de',
            '--defaults' => 'none',
            '--admin-name' => 'Alex Example',
            '--admin-email' => 'admin@example.org',
            '--accept-disclaimer' => true,
            '--template' => 'camp',
            '--accounting' => 'yes', '--budgets' => 'no', '--cost-centers' => 'no', '--no-mail' => true,
        ])->assertSuccessful(); // @phpstan-ignore method.nonObject

        $this->assertSame(1, Person::query()->mayLogIn()->count());
        $this->artisan('kasmin:install', ['--organisation' => 'x', '--admin-name' => 'x', '--admin-email' => 'a@b.c'])->assertFailed(); // @phpstan-ignore method.nonObject
    }
}
