<?php

namespace Tests\Feature\Install;

use App\Support\Install\InstallToken;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * P03 (0.46.2): /install needs a one-time token. Without it, anybody who finds the address between unpacking and
 * installing could create the organisation and make themselves the first administrator.
 */
class InstallTokenTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        // An address of its own: the installer allows 10 requests a minute per address, counted in files across tests.
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.46']);
        Schema::dropAllTables();
        @unlink(InstallToken::file());
    }

    protected function tearDown(): void
    {
        Schema::dropAllTables();
        RefreshDatabaseState::$migrated = false;
        @unlink(InstallToken::file());
        parent::tearDown();
    }

    /** @return array<string, string> */
    private function form(): array
    {
        return ['organisation' => 'Example Camp', 'locale' => 'en', 'defaults' => 'none', 'admin_name' => 'Alex Example', 'admin_email' => 'admin@example.org', 'disclaimer' => '1'];
    }

    public function test_without_the_token_nothing_is_installed(): void
    {
        $this->post('/install', $this->form())->assertForbidden()->assertSeeHtml('data-install-token');
        $this->post('/install', ['token' => 'guessed'] + $this->form())->assertForbidden()->assertSee('This token is not right');
        $this->assertFalse(Schema::hasTable('people'));

        $this->get('/install?lang=en')->assertForbidden()->assertSee('The installation needs its one-time token.')
            ->assertSee('KASMIN_INSTALL_TOKEN')->assertDontSee(self::INSTALL_TOKEN)->assertDontSeeHtml('name="organisation"');
        $this->get('/install?lang=en&token=wrong')->assertForbidden()->assertSee('This token is not right');
        $this->get('/install')->assertForbidden()->assertSee('Die Installation braucht ihr Einmal-Token.');

        $this->get('/install?lang=en&token='.self::INSTALL_TOKEN)->assertOk()->assertSeeHtml('name="organisation"');
        $this->post('/install', ['token' => self::INSTALL_TOKEN] + $this->form())->assertOk()->assertSee('Kasmin is installed');
        $this->assertTrue(Schema::hasTable('people'));
    }

    public function test_without_a_configured_token_kasmin_writes_one_to_a_file_that_is_deleted_after_the_installation(): void
    {
        config(['kasmin.install_token' => null]);
        $this->get('/install?lang=en')->assertForbidden()->assertSee('storage/app/private/install-token.txt');
        $this->assertFileExists(InstallToken::file());
        $token = trim((string) file_get_contents(InstallToken::file()));
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $token);
        $this->assertSame($token, app(InstallToken::class)->expected(), 'the same token until the installation');

        $this->post('/install', ['token' => $token] + $this->form())->assertOk()->assertSee('Kasmin is installed');
        $this->assertFileDoesNotExist(InstallToken::file());
    }

    public function test_the_line_of_the_token_in_the_env_file_is_removed_after_the_installation(): void
    {
        // 0.47.1 (review 0.46.2 / 3B): the set-up script wrote it; once Kasmin is installed it opens nothing and goes.
        $dir = sys_get_temp_dir().'/kasmin-install-env-'.Str::random(8);
        File::ensureDirectoryExists($dir);
        $this->app->useEnvironmentPath($dir);
        file_put_contents($dir.'/.env', "APP_ENV=production\nKASMIN_INSTALL_TOKEN=".self::INSTALL_TOKEN."\nDB_DATABASE=kasmin\n");
        try {
            $this->post('/install', ['token' => self::INSTALL_TOKEN] + $this->form())->assertOk()->assertSee('Kasmin is installed');
            // N2: the token of the web cron is added (CronCommands), the one of /install goes.
            $this->assertMatchesRegularExpression('/^APP_ENV=production\nDB_DATABASE=kasmin\n(KASMIN_CRON_TOKEN=[A-Za-z0-9]{48}\n)?$/', (string) file_get_contents($dir.'/.env'));

            // The same on the command line (set-up script with --target, then kasmin:install).
            Schema::dropAllTables();
            file_put_contents($dir.'/.env', "APP_ENV=production\nKASMIN_INSTALL_TOKEN=".self::INSTALL_TOKEN."\n");
            $this->artisan('kasmin:install', ['--organisation' => 'Example Camp', '--admin-name' => 'Alex Example', '--admin-email' => 'admin@example.org', '--accept-disclaimer' => true, '--no-interaction' => true])->assertSuccessful(); // @phpstan-ignore method.nonObject
            $this->assertMatchesRegularExpression('/^APP_ENV=production\n(KASMIN_CRON_TOKEN=[A-Za-z0-9]{48}\n)?$/', (string) file_get_contents($dir.'/.env'));
        } finally {
            File::deleteDirectory($dir);
        }
    }

    public function test_02f_the_set_up_script_hands_the_token_over_in_a_post_request(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.47']); // the installer allows 10 requests a minute per address
        // The set-up script sends it from its own page: no CSRF token of Kasmin, the token itself is the secret.
        $this->assertStringContainsString("'install/handover'])", (string) file_get_contents(base_path('bootstrap/app.php')));

        $this->post('/install/handover', ['token' => 'guessed', 'lang' => 'en'])->assertForbidden()->assertSee('This token is not right');
        $this->get('/install?lang=en')->assertForbidden();

        $this->post('/install/handover', ['token' => self::INSTALL_TOKEN, 'lang' => 'en'])->assertStatus(303)->assertRedirect('/install?lang=en');
        // The form opens without the token in its address (no access log, no history, no Referer) and installs.
        $this->get('/install?lang=en')->assertOk()->assertSeeHtml('name="organisation"')->assertDontSee('token='.self::INSTALL_TOKEN);
        $this->post('/install', $this->form())->assertOk()->assertSee('Kasmin is installed');
        $this->post('/install/handover', ['token' => self::INSTALL_TOKEN])->assertRedirect('/');
    }

    public function test_02f_the_token_page_sends_the_token_with_post_and_says_the_script_opens_install_by_itself(): void
    {
        $this->get('/install?lang=en')->assertForbidden()->assertSeeHtml('method="post" action="'.url('/install/handover').'"')
            ->assertSee('opens this page with the token by itself');
        $this->get('/install')->assertSee('öffnet diese Seite mit dem Token von selbst');
    }

    public function test_the_container_prints_the_address_with_the_token(): void
    {
        $this->artisan('kasmin:container:setup')->expectsOutputToContain('/install?token='.self::INSTALL_TOKEN)->assertSuccessful(); // @phpstan-ignore method.nonObject
    }
}
