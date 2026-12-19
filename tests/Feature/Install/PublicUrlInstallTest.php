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
    use OpensWizardSteps;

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

    public function test_the_form_shows_the_address_it_was_opened_with_for_confirmation(): void
    {
        $this->get('https://camp.example.org/install?lang=en&token='.self::INSTALL_TOKEN)->assertOk()->assertSeeHtml('name="public_url"')->assertSeeHtml('value="https://camp.example.org"')->assertSeeHtml('data-detect="1"')->assertSee(__('install.public_url_hint', [], 'en'));
        $this->get('http://localhost:8080/install?lang=de&token='.self::INSTALL_TOKEN)->assertOk()->assertSeeHtml('value="http://localhost:8080"')
            ->assertSee(__('install.public_url', [], 'de'));
    }

    public function test_the_confirmed_address_is_stored_and_wins_over_app_url(): void
    {
        config(['app.url' => 'http://localhost']);
        $this->assertInstalled($this->installInSteps(['public_url' => 'https://ferienlager.example.org/']));
        Settings::flush();
        $this->assertSame('https://ferienlager.example.org', Settings::get('public_url'));
        $this->assertSame('https://ferienlager.example.org', PublicUrl::get());
        $this->assertSame('ok', PublicUrl::check()['status']);
    }

    public function test_an_address_that_cannot_be_used_is_refused(): void
    {
        $this->get('https://camp.example.org/install?lang=en&token='.self::INSTALL_TOKEN);
        $step = ['step' => 4, 'locale' => 'en', 'organisation' => 'Example Camp'];
        $this->post('https://camp.example.org/install', $step + ['public_url' => 'http://camp.example.org'])->assertSessionHasErrors('public_url');
        $this->post('https://camp.example.org/install', $step + ['public_url' => 'https://camp.example.org/admin'])->assertSessionHasErrors('public_url');
        $this->post('https://camp.example.org/install', $step + ['public_url' => 'https://camp.example.org'])->assertRedirectContains('/install?step=5');
    }
}
