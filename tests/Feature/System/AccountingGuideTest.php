<?php

namespace Tests\Feature\System;

use App\Filament\Pages\Dashboard;
use App\Filament\Pages\GlobalSettingsPage;
use App\Filament\Resources\People\Pages\ListPeople;
use App\Filament\Resources\Periods\PeriodResource;
use App\Filament\Support\AccountingGuide;
use App\Filament\Support\Areas;
use App\Models\Person;
use App\Models\Role;
use App\Support\Install\Defaults;
use App\Support\Settings;
use App\Support\System\Docs;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Package 16 (4b): the button "Guide" at the top right of every page of the accounting, to the matching section of the
 * documentation in the language of the installation – there instead of the link "Help for this page" (146B).
 */
class AccountingGuideTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        $this->artisan('kasmin:upgrade', ['--no-backup' => true])->run(); // @phpstan-ignore method.nonObject
        $this->withoutMiddleware(AuthenticateSession::class);
        Cache::put('kasmin.system_check', true, 600); // the checks of the system notifications are not part of this test
    }

    private function administrator(string $email): Person
    {
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);

        return self::loginAddress($person->id, $email);
    }

    public function test_every_page_of_the_accounting_has_the_button_guide_with_its_section(): void
    {
        $finance = array_keys(array_filter(Areas::ITEMS, fn (array $item) => $item[0] === 'finance'));
        $this->assertSame([], array_values(array_diff($finance, array_keys(AccountingGuide::SECTIONS))), 'every page of the area');
        // The anchors are in both languages of the documentation.
        foreach (AccountingGuide::SECTIONS as $class => [$page, $anchor]) {
            foreach (['docs', 'docs/de'] as $dir) {
                $file = base_path($dir.'/'.$page.'.md');
                $this->assertFileExists($file, $class);
                if ($anchor !== null) {
                    $this->assertStringContainsString('<a id="'.$anchor.'"></a>', (string) file_get_contents($file), $class.' '.$dir);
                }
            }
        }
        $this->assertSame(Docs::url('admin/accounting', 'de').'#periods', AccountingGuide::url(PeriodResource::class, 'de'));
        $this->assertNull(AccountingGuide::url(Dashboard::class));

        Settings::set('use_accounting', '1');
        $this->actingAs($this->administrator('admin@example.org'))->withSession(['two_factor_passed' => true]);
        foreach (['/admin/periods' => 'admin/accounting/#periods', '/admin/accounts' => 'admin/accounting/#chart-of-accounts', '/admin/settings/accounting' => 'admin/accounting/#accounting-settings',
            '/admin/invoices' => 'admin/invoices/"'] as $path => $target) {
            // 146B: the button is the only way to the documentation there – no second link "Help for this page"
            $this->get($path)->assertOk()->assertSeeHtml('data-guide-button')->assertSeeHtml($target)->assertSee('Guide')
                ->assertDontSeeHtml('data-help-link')->assertDontSee('Help for this page');
        }
        $this->get('/admin/people')->assertOk()->assertDontSeeHtml('data-guide-button')->assertSeeHtml('data-help-link')->assertSee('Help for this page');
    }

    /** Sorting a table or opening a dialog draws the page again, with a request of Livewire: the link to the help is still that of the page. */
    public function test_the_help_link_stays_when_the_page_is_drawn_again(): void
    {
        $this->actingAs($this->administrator('admin@example.org'))->withSession(['two_factor_passed' => true]);
        $help = 'href="'.Docs::url('admin/registration').'"';
        $this->get('/admin/people')->assertOk()->assertSeeHtml($help);
        Livewire::test(ListPeople::class)->assertSeeHtml($help)->call('sortTable', 'last_name')->assertSeeHtml($help);
        Livewire::test(GlobalSettingsPage::class)->assertSeeHtml('href="'.Docs::url('admin/system').'"');
    }

    public function test_the_guide_follows_the_language_of_the_installation(): void
    {
        app()->setLocale('de');
        $this->assertStringContainsString('/de/docs/', (string) AccountingGuide::url(PeriodResource::class));
        $this->assertStringEndsWith('admin/accounting/#periods', (string) AccountingGuide::url(PeriodResource::class));
    }
}
