<?php

namespace Tests\Feature\Install;

use App\Support\Install\EnvConfig;
use App\Support\Settings;
use Illuminate\Console\Command;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** N11 (F37): every way to install asks for the country of the organisation, and the country says which currency is used. */
class CountryAndCurrencyTest extends TestCase
{
    use OpensWizardSteps;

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
        foreach (['KASMIN_ORGANISATION_COUNTRY', 'KASMIN_CURRENCY'] as $name) {
            putenv($name);
        }
        parent::tearDown();
    }

    /** @return list<string|null> */
    private function stored(): array
    {
        return [Settings::get('organisation_country'), Settings::get('currency')];
    }

    public function test_the_web_installer_proposes_both_and_stores_what_was_chosen(): void
    {
        $this->withHeader('Accept-Language', 'de-CH,de;q=0.9');
        $this->wizardStep(4, 'de')->assertOk()->assertSee('Land der Organisation')->assertSeeHtml('<option value="CH" selected>')->assertSeeHtml('<option value="CHF" selected>');
        $this->withHeader('Accept-Language', 'de');
        $this->wizardStep(4, 'de')->assertOk()->assertDontSeeHtml('<option value="CH" selected>')->assertSeeHtml('<option value="EUR" selected>');
        $this->post('/install', ['step' => 4, 'action' => 'next', 'locale' => 'de', 'organisation' => 'X', 'public_url' => 'https://camp.example.org', 'country' => 'XX', 'currency' => 'USD'])
            ->assertSessionHasErrors(['country', 'currency']);

        $this->assertInstalled($this->installInSteps(['country' => 'CH']));
        $this->assertSame(['CH', 'CHF'], $this->stored());
    }

    public function test_another_currency_than_the_one_of_the_country_can_be_chosen(): void
    {
        $this->assertInstalled($this->installInSteps(['country' => 'LI', 'currency' => 'EUR']));
        $this->assertSame(['LI', 'EUR'], $this->stored());
    }

    public function test_the_command_line_takes_both(): void
    {
        $options = ['--organisation' => 'Example Club', '--locale' => 'en', '--defaults' => 'none', '--template' => 'club', '--admin-name' => 'Alex Example', '--admin-email' => 'admin@example.org', '--accept-disclaimer' => true, '--no-mail' => true, '--no-interaction' => true];
        $this->assertSame(Command::FAILURE, Artisan::call('kasmin:install', $options + ['--country' => 'Switzerland']));
        $this->assertSame(Command::FAILURE, Artisan::call('kasmin:install', $options + ['--currency' => 'USD']));
        $this->assertSame(Command::SUCCESS, Artisan::call('kasmin:install', $options + ['--country' => 'ch']));
        $this->assertSame(['CH', 'CHF'], $this->stored());
    }

    public function test_a_container_is_told_by_its_variables(): void
    {
        putenv('KASMIN_ORGANISATION_COUNTRY=XX');
        $this->assertStringContainsString('KASMIN_ORGANISATION_COUNTRY', implode(' ', EnvConfig::problems()));
        putenv('KASMIN_ORGANISATION_COUNTRY=ch');
        $this->assertSame([], EnvConfig::problems());
        $this->assertSame('CH', EnvConfig::form()['country'] ?? null);
    }
}
