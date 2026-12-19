<?php

namespace Tests\Feature\Lists;

use App\Filament\Pages\EventListsPage;
use App\Filament\Pages\StatisticsPage;
use App\Models\Event;
use App\Models\Person;
use App\Models\Role;
use App\Support\Install\Defaults;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Blade;
use Livewire\Livewire;
use Tests\Support\WholeAccounting;
use Tests\TestCase;

/**
 * Feedback round 02e, item 2: the filters at the top of the Lists page (event, list, role) – and the other selects that can
 * have many entries – are searchable: typing filters the options, only existing entries can be chosen.
 */
class SearchableFiltersTest extends TestCase
{
    use RefreshDatabase;
    use WholeAccounting;

    private Event $camp;

    private Event $trip;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-06-01 12:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->camp = Event::query()->create(['title' => 'Camp 2027', 'starts_at' => '2027-08-01 09:00', 'ends_at' => '2027-08-08 16:00', 'status' => 'open']);
        $this->camp->roles()->create(['role_key' => 'child', 'name' => 'Child', 'capacity' => 40]);
        $this->camp->roles()->create(['role_key' => 'team', 'name' => 'team', 'capacity' => 8]);
        $this->trip = Event::query()->create(['title' => 'Weekend trip', 'starts_at' => '2027-09-01 09:00', 'ends_at' => '2027-09-03 16:00', 'status' => 'open']);
        $this->trip->roles()->create(['role_key' => 'child', 'name' => 'Child', 'capacity' => 20]);
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->actingAs(self::loginAddress($person->id, 'admin@example.org'))->withSession(['two_factor_passed' => true]);
    }

    public function test_the_lists_page_shows_comboboxes_with_only_the_existing_entries(): void
    {
        $page = Livewire::test(EventListsPage::class, ['event' => $this->camp->id])->assertOk()
            ->assertSeeHtml('role="combobox"')->assertSeeHtml('role="listbox"')->assertSeeHtml('aria-controls="kasmin-combobox-event-list"')
            ->assertSeeHtml('value="Camp 2027"')->assertDontSeeHtml('<select wire:model.live="event"');
        $html = $page->html();
        $this->assertStringContainsString('Weekend trip', $html);
        $this->assertSame(3, substr_count($html, 'role="combobox"'), 'event, list and role');

        // A role the new event does not have falls back to all roles.
        $page->set('role', 'team')->assertSet('role', 'team')->set('event', $this->trip->id)->assertSet('role', '');
        $page->set('role', 'nonsense')->assertSet('role', '');
        $page->set('role', 'child')->assertSet('role', 'child');
    }

    public function test_the_statistics_use_the_combobox_too(): void
    {
        Livewire::test(StatisticsPage::class)->assertOk()->assertSeeHtml('role="combobox"')->assertSeeHtml('aria-controls="kasmin-combobox-role-list"');
    }

    public function test_the_component_renders_the_current_label_and_the_options_in_order(): void
    {
        $html = Blade::render('<x-combobox wire:model.live="role" :options="$options" current="" label="Role" />', ['options' => ['' => 'All roles', 'child' => 'Child', 'team' => 'Team']]);
        $this->assertStringContainsString('value="All roles"', $html);
        $this->assertStringContainsString('for="kasmin-combobox-role"', $html);
        $this->assertStringContainsString('x-modelable="value"', $html);
        $this->assertLessThan(strpos($html, 'Team'), strpos($html, 'Child'));
    }

    /**
     * The rule: a select whose options are events, groups, series, templates, forms, membership types, accounts, cost
     * centres, funds or periods – lists that grow – is searchable. Checked in the code of the admin, so a new
     * select follows the rule as well. The few money accounts (bank, cash) stay a plain select.
     */
    public function test_the_selects_with_many_entries_are_searchable(): void
    {
        $grows = '/(Event|EventTemplate|EventSeries|Group|CostCenter|Fund|MembershipType|MailTemplate|Form|PublicForm|Period|Account)::query\(|->relationship\(|FixedAssets::\w+Accounts\(/';
        $plain = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path('Filament')));
        foreach ($files as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $code = (string) file_get_contents($file->getPathname());
            preg_match_all('/\b(?:Select|SelectFilter)::make\(/', $code, $found, PREG_OFFSET_CAPTURE);
            foreach ($found[0] as [$match, $offset]) {
                // The statement up to the comma (or bracket) that ends it.
                $depth = 1;
                for ($i = $offset + strlen($match); $i < strlen($code); $i++) {
                    $char = $code[$i];
                    $depth += match ($char) {
                        '(', '[', '{' => 1, ')', ']', '}' => -1, default => 0
                    };
                    if ($depth < 0 || ($depth === 0 && ($char === ',' || $char === ';'))) {
                        break;
                    }
                }
                $statement = substr($code, $offset, $i - $offset);
                if (preg_match($grows, $statement) === 1 && ! str_contains($statement, '->searchable(')) {
                    $plain[] = str_replace(app_path(), 'app', $file->getPathname()).':'.(substr_count(substr($code, 0, $offset), "\n") + 1);
                }
            }
        }
        sort($plain);
        $this->assertSame([], $plain, 'selects with growing lists that are not searchable');
    }

    /**
     * Filament hands a closure its arguments by name: the query of a filter only as $query. A closure "fn (Builder $q)" gets
     * a new, empty builder, so the filter changed nothing and the list showed all entries (audit log by date, overdue
     * invoices).
     */
    public function test_filters_take_the_query_by_its_name(): void
    {
        $offending = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path('Filament')));
        foreach ($files as $file) {
            if ($file instanceof \SplFileInfo && $file->getExtension() === 'php'
                && preg_match_all('/->(query|modifyQueryUsing|modifyBaseQueryUsing)\(\s*(static\s+)?(fn|function)\s*\(\s*(\??[\\\\\w]+\s+)?\$(?!query\b)\w+/', (string) file_get_contents($file->getPathname()), $found) > 0) {
                $offending[] = $file->getFilename().': '.implode(', ', $found[0]);
            }
        }
        $this->assertSame([], $offending, 'name the query parameter $query');
    }
}
