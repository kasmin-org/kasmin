<?php

namespace Tests\Feature\Install;

use App\Models\Person;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The installation itself, through the web and the command line, on every database of the CI.
 */
class InstallerTest extends TestCase
{
    use OpensWizardSteps;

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
        $this->wizardStep(7)->assertOk()->assertSee('No standard content');
    }

    public function test_web_installer_installs_kasmin(): void
    {
        // Like a real installation: no cache table yet, database cache store configured.
        config(['cache.default' => 'database']);
        $this->assertInstalled($this->installInSteps(['organisation' => 'Example Camp Association', 'template' => 'camp', 'admin_email' => 'Admin@Example.org']));

        $this->assertSame('admin@example.org', Person::query()->mayLogIn()->first()?->loginEmail());
        $this->assertSame('camp', DB::table('system_meta')->where('key', 'installed_template')->value('value'));
        $this->get('/')->assertOk();
        $this->flushSession()->get('/install')->assertRedirect('/'); // closed for every other browser
    }

    public function test_web_installer_validates_input(): void
    {
        $this->get('/install?token='.self::INSTALL_TOKEN);
        $this->post('/install', ['step' => 4, 'organisation' => '', 'locale' => 'xx'])->assertSessionHasErrors(['organisation', 'locale', 'public_url']);
        $this->wizardStep(6);
        $this->post('/install', ['step' => 6, 'admin_email' => 'no'])->assertSessionHasErrors(['admin_first_name', 'admin_last_name', 'admin_email']);
        $this->wizardStep(7);
        $this->post('/install', ['step' => 7, 'template' => 'all', 'accounting' => 'maybe'])->assertSessionHasErrors(['template', 'accounting', 'disclaimer']);
        $this->assertFalse(Schema::hasTable('migrations'));
    }

    public function test_one_request_with_every_field_installs_nothing(): void
    {
        $this->post('/install', ['token' => self::INSTALL_TOKEN, 'organisation' => 'Example Camp', 'locale' => 'en', 'public_url' => 'https://club.example.org', 'mail' => 'later',
            'admin_first_name' => 'Alex', 'admin_last_name' => 'Example', 'admin_email' => 'admin@example.org', 'template' => 'camp', 'accounting' => 'no', 'disclaimer' => '1'])->assertRedirect('/install?step=4');
        $this->assertFalse(Schema::hasTable('migrations'));
    }

    public function test_first_and_last_name_of_the_first_administrator_are_separate_fields(): void
    {
        $this->artisan('kasmin:install', ['--organisation' => 'Example', '--admin-first-name' => 'Alex Maria', '--admin-last-name' => 'Example',
            '--admin-email' => 'admin@example.org', '--accept-disclaimer' => true, '--template' => 'none', '--no-mail' => true, '--no-interaction' => true])
            ->assertSuccessful(); // @phpstan-ignore method.nonObject

        $person = Person::query()->firstOrFail();
        $this->assertSame(['Alex Maria', 'Example'], [$person->first_name, $person->last_name]);
    }

    public function test_cli_installer_installs_kasmin(): void
    {
        $this->artisan('kasmin:install', [
            '--organisation' => 'Example Camp Association',
            '--locale' => 'de',
            '--admin-first-name' => 'Alex', '--admin-last-name' => 'Example',
            '--admin-email' => 'admin@example.org',
            '--accept-disclaimer' => true,
            '--template' => 'none',
            '--accounting' => 'yes', '--no-mail' => true,
        ])->assertSuccessful(); // @phpstan-ignore method.nonObject

        $this->assertSame(1, Person::query()->mayLogIn()->count());
        $this->artisan('kasmin:install', ['--organisation' => 'x', '--admin-first-name' => 'x', '--admin-last-name' => 'x', '--admin-email' => 'a@b.c'])->assertFailed(); // @phpstan-ignore method.nonObject
    }
}
