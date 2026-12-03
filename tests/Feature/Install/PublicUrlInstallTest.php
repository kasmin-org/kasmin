<?php

namespace Tests\Feature\Install;

use App\Support\Install\InstallToken;
use App\Support\Settings;
use App\Support\System\PublicUrl;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Feedback round 02e, item 5: the installation asks for the public address – filled in with the address the page was opened
 * with, only to be confirmed – and stores it (it wins over APP_URL).
 */
class PublicUrlInstallTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Before the installation the limiter counts in files: other install tests of the process would use up its budget.
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->withoutVite();
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.47']); // the installer limits requests per address
        Schema::dropAllTables();
        Settings::flush();
        @unlink(InstallToken::file());
    }

    protected function tearDown(): void
    {
        Schema::dropAllTables();
        RefreshDatabaseState::$migrated = false;
        Settings::flush();
        @unlink(InstallToken::file());
        parent::tearDown();
    }

    /** @return array<string, string> */
    private function form(): array
    {
        return ['token' => self::INSTALL_TOKEN, 'organisation' => 'Example Camp', 'locale' => 'en', 'defaults' => 'none', 'admin_name' => 'Alex Example',
            'admin_email' => 'admin@example.org', 'disclaimer' => '1'];
    }

    public function test_the_form_shows_the_address_it_was_opened_with_for_confirmation(): void
    {
        $this->get('https://camp.example.org/install?lang=en&token='.self::INSTALL_TOKEN)->assertOk()
            ->assertSee('name="public_url"', false)->assertSee('value="https://camp.example.org"', false)
            ->assertSee('data-detect="1"', false)->assertSee(__('install.public_url_hint', [], 'en'));
        $this->get('http://localhost:8080/install?lang=de&token='.self::INSTALL_TOKEN)->assertOk()->assertSee('value="http://localhost:8080"', false)
            ->assertSee(__('install.public_url', [], 'de'));
    }

    public function test_the_confirmed_address_is_stored_and_wins_over_app_url(): void
    {
        config(['app.url' => 'http://localhost']);
        $this->post('https://camp.example.org/install', $this->form() + ['public_url' => 'https://lager.example.org/'])->assertOk()->assertSee('Kasmin is installed');
        Settings::flush();
        $this->assertSame('https://lager.example.org', Settings::get('public_url'));
        $this->assertSame('https://lager.example.org', PublicUrl::get());
        $this->assertSame('ok', PublicUrl::check()['status']);
    }

    public function test_an_address_that_cannot_be_used_is_refused(): void
    {
        $this->post('https://camp.example.org/install', $this->form() + ['public_url' => 'http://camp.example.org'])->assertSessionHasErrors('public_url');
        $this->post('https://camp.example.org/install', $this->form() + ['public_url' => 'https://camp.example.org/admin'])->assertSessionHasErrors('public_url');
        $this->assertFalse(Schema::hasTable('people'));
    }

    public function test_without_the_field_the_address_of_the_request_is_stored(): void
    {
        $this->post('https://camp.example.org/install', $this->form())->assertOk();
        Settings::flush();
        $this->assertSame('https://camp.example.org', Settings::get('public_url'));
    }
}
