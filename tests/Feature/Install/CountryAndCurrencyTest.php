<?php

namespace Tests\Feature\Install;

use App\Support\Install\ConfiguredMarker;
use App\Support\Install\EnvConfig;
use App\Support\Install\StagedInstallation;
use App\Support\Places\PlaceFile;
use App\Support\Places\PlaceUpdate;
use App\Support\Settings;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Every way to install asks for the country of the organisation, and the country says which currency is used. */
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
        putenv('KASMIN_ORGANISATION_COUNTRY');
        parent::tearDown();
    }

    /** @return list<string|null> */
    private function stored(): array
    {
        return [Settings::get('organisation_country'), Settings::get('currency')];
    }

    public function test_the_web_installer_proposes_both_and_stores_what_was_chosen(): void
    {
        // The language of the page proposes the country, whatever the browser says.
        $this->withHeader('Accept-Language', 'de-CH,de;q=0.9');
        $this->wizardStep(4, 'de')->assertOk()->assertSee('Land der Organisation')->assertSeeHtml('<option value="DE" selected>')->assertSeeHtml('<option value="EUR" selected>');
        $this->wizardStep(4, 'en')->assertOk()->assertSeeHtml('<option value="US" selected>');
        $this->post('/install', ['step' => 4, 'action' => 'next', 'locale' => 'de', 'organisation' => 'X', 'public_url' => 'https://club.example.org', 'country' => 'XX', 'currency' => 'USD'])
            ->assertSessionHasErrors(['country', 'currency']);

        $this->assertInstalled($this->installInSteps(['country' => 'CH']));
        $this->assertSame(['CH', 'CHF'], $this->stored());
    }

    public function test_the_suggestions_for_postal_codes_are_ticked_and_offered_where_kasmin_has_them(): void
    {
        $this->wizardStep(4, 'de')->assertSee('Postleitzahl und Ort vorschlagen')->assertSeeHtml('<div id="places-offer" >')->assertSeeHtml('name="place_directory" value="1" checked');
        $this->wizardStep(4, 'en')->assertSeeHtml('<div id="places-offer"  hidden >');
        $this->assertInstalled($this->installInSteps(['country' => 'AT', 'place_directory' => '0']));
        $this->assertSame('0', Settings::get('use_place_directory'));
    }

    public function test_they_are_on_without_an_answer(): void
    {
        $this->assertInstalled($this->installInSteps(['country' => 'AT']));
        $this->assertSame('1', Settings::get('use_place_directory'));
    }

    public function test_the_lists_are_loaded_when_the_installation_is_finished_and_answered(): void
    {
        PlaceUpdate::$atInstallation = true;
        PlaceFile::$folder = sys_get_temp_dir().'/kasmin-places-install-'.getmypid();
        $seen = null;
        Http::fake(function () use (&$seen) {
            $seen ??= [StagedInstallation::running(), is_file(ConfiguredMarker::path()), session()->has('install_finished')];

            return Http::response('', 500);
        });
        try {
            $this->assertInstalled($this->installInSteps(['country' => 'AT']));
        } finally {
            (new Filesystem)->deleteDirectory(PlaceFile::folder());
            PlaceFile::$folder = null;
        }
        $this->assertSame([false, true, true], $seen, 'nothing is left to do, and the last page can be shown again');
    }

    public function test_another_currency_than_the_one_of_the_country_can_be_chosen(): void
    {
        $this->assertInstalled($this->installInSteps(['country' => 'LI', 'currency' => 'EUR']));
        $this->assertSame(['LI', 'EUR'], $this->stored());
    }

    public function test_the_command_line_takes_both(): void
    {
        $options = ['--organisation' => 'Example Club', '--locale' => 'en', '--template' => 'none', '--admin-first-name' => 'Alex', '--admin-last-name' => 'Example', '--admin-email' => 'admin@example.org', '--accept-disclaimer' => true, '--no-mail' => true, '--no-interaction' => true];
        $this->assertSame(Command::FAILURE, Artisan::call('kasmin:install', $options + ['--country' => 'Switzerland']));
        $this->assertSame(Command::FAILURE, Artisan::call('kasmin:install', $options + ['--currency' => 'USD']));
        $this->assertSame(Command::FAILURE, Artisan::call('kasmin:install', $options + ['--place-directory' => 'maybe']));
        $this->assertSame(Command::SUCCESS, Artisan::call('kasmin:install', $options + ['--country' => 'ch', '--place-directory' => 'no']));
        $this->assertSame(['CH', 'CHF'], $this->stored());
        $this->assertSame('0', Settings::get('use_place_directory'));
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
