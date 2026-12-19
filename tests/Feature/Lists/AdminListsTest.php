<?php

namespace Tests\Feature\Lists;

use App\Filament\Resources\ApiTokens\Pages\ListApiTokens;
use App\Filament\Resources\AuditEvents\Pages\ListAuditEvents;
use App\Filament\Resources\Events\Pages\EventRegistrations;
use App\Filament\Resources\Events\Pages\ListEvents;
use App\Filament\Resources\Events\RelationManagers\ParticipationsRelationManager;
use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Filament\Resources\People\Pages\EditPerson;
use App\Filament\Resources\People\Pages\ListPeople;
use App\Filament\Resources\People\Pages\ViewPerson;
use App\Filament\Support\ListDefaults;
use App\Models\Event;
use App\Models\Participation;
use App\Models\Person;
use App\Models\Role;
use App\Support\Events\Registrations;
use App\Support\Install\Defaults;
use Filament\Actions\BulkActionGroup;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Package N9c (GUI review 12/2026): the lists of the administration keep search, filters and sorting (G16), show their filters
 * plainly (G17), name the selection at the bulk actions (G18), leave a "no" that is normal empty (G30) and show the essentials on
 * a phone (G32); the tabs below a person are a select list there (G34); the theme has the focus ring, readable placeholders
 * and large enough touch targets (G28, G29, G33).
 */
class AdminListsTest extends TestCase
{
    use RefreshDatabase;

    private Person $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 12:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->admin = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Admin', 'birth_date' => '1980-01-01']);
        $this->admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->actingAs(self::loginAddress($this->admin->id, 'alex@example.org'))->withSession(['two_factor_passed' => true]);
    }

    private function event(): Event
    {
        return Event::query()->firstOrCreate(['title' => 'Camp 2027'], ['starts_at' => '2027-08-01 09:00', 'ends_at' => '2027-08-08 16:00', 'status' => 'open']);
    }

    private function table(string $page): Table
    {
        $instance = Livewire::test($page)->instance();
        $this->assertInstanceOf(HasTable::class, $instance);

        return $instance->getTable();
    }

    public function test_every_list_keeps_search_filters_and_sorting_for_the_session(): void
    {
        foreach ([ListPeople::class, ListEvents::class, ListInvoices::class, ListAuditEvents::class] as $page) {
            $table = $this->table($page);
            $this->assertTrue($table->persistsSearchInSession(), $page);
            $this->assertTrue($table->persistsFiltersInSession(), $page);
            $this->assertTrue($table->persistsSortInSession(), $page);
        }

        // G16: searched, filtered and sorted – the list opened again (reloaded, or back from a person) shows the same.
        Person::factory()->create(['first_name' => 'Ann', 'last_name' => 'Miller', 'birth_date' => '2015-01-01']);
        Livewire::test(ListPeople::class)->searchTable('Miller')->filterTable('age', ['min' => 10, 'max' => 14])->sortTable('first_name', 'desc');
        $again = Livewire::test(ListPeople::class);
        $this->assertSame('Miller', $again->get('tableSearch'));
        $this->assertSame(10.0, $again->get('tableFilters.age.min')); // a number field keeps a number
        $this->assertSame('first_name:desc', $again->get('tableSort'));
        // A link with its own filters (e.g. from the dashboard) still wins.
        $this->assertSame('Other', Livewire::withQueryParams(['search' => 'Other'])->test(ListPeople::class)->get('tableSearch'));
    }

    /** N11: "No person yet" only when there is none; when the search or a filter leaves nobody over, the list says so and shows everything again. */
    public function test_an_empty_list_says_whether_there_is_nothing_or_nothing_fits(): void
    {
        Livewire::test(ListEvents::class)->assertSee('No event yet')->assertDontSee('No entry matches the search and the filters');
        $event = $this->event();
        Livewire::test(ListEvents::class)->assertCanSeeTableRecords([$event])->searchTable('Regatta')
            ->assertSee('No entry matches the search and the filters')->assertSee('Reset search and filters')->assertDontSee('No event yet')->assertSeeHtml('$wire.removeTableFilters()')
            ->call('removeTableFilters')->assertCanSeeTableRecords([$event])->assertDontSee('No entry matches the search and the filters');

        // Also where a list has no words of its own, and below a record.
        Livewire::test(ListInvoices::class)->assertDontSee('No entry matches the search and the filters')->searchTable('R-1')->assertDontSee('No entry matches the search and the filters');
        app(Registrations::class)->register($this->roleOf($event), $this->admin, 'guest', null, true);
        $list = Livewire::test(ParticipationsRelationManager::class, ['ownerRecord' => $event, 'pageClass' => EventRegistrations::class]);
        $list->assertDontSee('No entry matches the search and the filters')->searchTable('Nobody')->assertSee('No entry matches the search and the filters');
    }

    private function roleOf(Event $event): Event
    {
        $event->roles()->firstOrCreate(['role_key' => 'guest'], ['name' => 'Guest', 'capacity' => 10, 'registered_by' => 'self']);

        return $event;
    }

    public function test_the_filters_are_named_plainly_reset_neutrally_and_counted_only_when_on(): void
    {
        $table = $this->table(ListPeople::class);
        $this->assertSame('gray', $table->getFiltersResetAction()->getColor());
        $this->assertSame(['data-active-filters' => '0'], array_intersect_key($table->getFiltersTriggerAction()->getExtraAttributes(), ['data-active-filters' => true]));

        app()->setLocale('de');
        $html = Livewire::test(ListPeople::class)->html();
        $this->assertStringContainsString('Mitgliedsstatus', $html);
        $this->assertStringContainsString('Stichtag', $html);
        $this->assertStringNotContainsString('>Stand<', $html);
        $this->assertSame('Alle', __('filament-tables::table.filters.select.placeholder'));
        app()->setLocale('en');

        // An active filter is a chip above the list with its own "remove".
        $filtered = Livewire::test(ListPeople::class)->filterTable('membership_state', ['state' => 'running']);
        $instance = $filtered->instance();
        $this->assertInstanceOf(HasTable::class, $instance);
        $this->assertSame(1, $instance->getTable()->getActiveFiltersCount());
        $filtered->assertSeeHtml('data-active-filters="1"')->assertSee('Membership: running');
        Livewire::test(ListAuditEvents::class)->filterTable('action', ['prefix' => 'login.'])->assertSee(__('privacy.action_prefix').': login.')
            ->filterTable('date', ['from' => '2027-02-01'])->assertSee(__('privacy.from').': ');
    }

    public function test_the_bulk_actions_name_how_many_are_selected_in_a_wide_menu(): void
    {
        $page = Livewire::test(ListPeople::class);
        $instance = $page->instance();
        $this->assertInstanceOf(HasTable::class, $instance);
        $group = collect($instance->getTable()->getToolbarActions())->first(fn ($a) => $a instanceof BulkActionGroup);
        $this->assertInstanceOf(BulkActionGroup::class, $group);
        $this->assertSame(Width::Small, $group->getDropdownWidth());
        $this->assertSame('Bulk actions', $group->getLabel(), 'what shows before the browser counts');
        $attributes = $group->getExtraAttributes();
        $this->assertSame('Actions for 1 person|Actions for :count people', $attributes['data-bulk-label'] ?? null);
        $init = $attributes['x-init'] ?? null;
        $this->assertIsString($init);
        $this->assertStringContainsString('getSelectedRecordsCountLabel', $init);
        $this->assertStringContainsString('textContent = label', $init, 'written as text, never as HTML');
        $page->assertSeeHtml('data-bulk-label="Actions for 1 person|Actions for :count people"');

        app()->setLocale('de');
        $this->assertSame('Aktionen für 1 Person|Aktionen für :count Personen', ListDefaults::bulkPattern($this->table(ListPeople::class)));
        app()->setLocale('en');
        $this->assertSame('Actions for 1 entry|Actions for :count entries', ListDefaults::bulkPattern(null));
        $registrations = Livewire::test(ParticipationsRelationManager::class, ['ownerRecord' => $this->event(), 'pageClass' => EventRegistrations::class])->instance();
        $this->assertInstanceOf(HasTable::class, $registrations);
        $this->assertSame('Actions for 1 registration|Actions for :count registrations', ListDefaults::bulkPattern($registrations->getTable()));
    }

    public function test_a_normal_no_leaves_the_cell_empty_and_yes_is_a_neutral_badge(): void
    {
        $event = Event::query()->create(['title' => 'Camp 2027', 'starts_at' => '2027-08-01 09:00', 'ends_at' => '2027-08-08 16:00', 'status' => 'open']);
        $event->roles()->create(['role_key' => 'child', 'name' => 'Child', 'capacity' => 20, 'min_age' => 8, 'max_age' => 13]);
        $ann = Person::factory()->create(['first_name' => 'Ann', 'last_name' => 'Ash', 'birth_date' => '2016-05-01', 'gender' => 'female']);
        $ben = Person::factory()->create(['first_name' => 'Ben', 'last_name' => 'Birch', 'birth_date' => '2016-06-01', 'gender' => 'male']);
        app(Registrations::class)->register($event, $ann, 'child');
        app(Registrations::class)->register($event, $ben, 'child');
        $reserve = Participation::query()->where('person_id', $ben->id)->sole();
        $reserve->forceFill(['reserve_place' => true])->save();

        $list = Livewire::test(ParticipationsRelationManager::class, ['ownerRecord' => $event, 'pageClass' => EventRegistrations::class])
            ->assertTableColumnFormattedStateSet('reserve_place', 'Reserve place', $reserve);
        $list->assertTableColumnExists('reserve_place', fn (Column $column) => $column instanceof TextColumn && $column->getColor('1') === 'gray');
        $html = $list->html();
        $this->assertStringContainsString('<span class="sr-only">No</span>', $html, 'the empty cell still says "No" to screen readers');
        $this->assertStringNotContainsString('heroicon-o-x-circle', $html);

        Livewire::test(ListApiTokens::class)->assertTableColumnExists('mcp', fn (Column $column) => $column instanceof TextColumn)
            ->assertTableColumnExists('safety_data', fn (Column $column) => $column instanceof TextColumn);
    }

    public function test_phones_show_the_essentials_and_the_rest_from_a_tablet_on(): void
    {
        $from = fn (string $breakpoint) => fn (Column $column) => $column->getVisibleFrom() === $breakpoint;
        $always = fn (Column $column) => $column->getVisibleFrom() === null && $column->getHiddenFrom() === null;

        // People: one column with the name (and the age) on a phone, the membership badge; fewer columns at first.
        $people = Livewire::test(ListPeople::class)
            ->assertTableColumnExists('full_name', fn (Column $column) => $column->getHiddenFrom() === 'md')
            ->assertTableColumnExists('membership_type', $always)
            ->assertTableColumnExists('last_name', $from('md'))->assertTableColumnExists('first_name', $from('md'))->assertTableColumnExists('age', $from('md'))
            ->assertTableColumnExists('birth_date', fn (Column $column) => $column->getVisibleFrom() === 'md' && $column->isToggledHiddenByDefault())
            ->assertTableColumnExists('membership_since', fn (Column $column) => $column->isToggledHiddenByDefault())
            ->assertTableColumnExists('membership_until', fn (Column $column) => $column->isToggledHiddenByDefault())
            ->assertTableColumnStateSet('full_name', 'Admin Alex', $this->admin)
            ->assertTableColumnVisible('membership_type');
        $toggled = null;
        foreach ((array) $people->get('tableColumns') as $column) {
            if (is_array($column) && ($column['name'] ?? null) === 'birth_date') {
                $toggled = $column['isToggled'] ?? null;
            }
        }
        $this->assertFalse($toggled, 'the date of birth only on request');

        // The export shows what a computer shows, without the column of the phone.
        $export = $people->callAction('export_csv')->effects; // @phpstan-ignore property.notFound
        $content = is_array($export) && is_array($export['download'] ?? null) && is_string($export['download']['content'] ?? null) ? $export['download']['content'] : '';
        $header = (string) strtok(substr((string) base64_decode($content, true), 3), "\n");
        $this->assertStringContainsString('Last name', $header);
        $this->assertStringNotContainsString('Person', $header);

        Livewire::test(ListEvents::class)->assertTableColumnExists('title', $always)->assertTableColumnExists('status', $always)->assertTableColumnExists('occupied', $always)
            ->assertTableColumnExists('starts_at', $from('md'))->assertTableColumnExists('series.name', $from('md'));
        Livewire::test(ListInvoices::class)->assertTableColumnExists('payer_name', $always)->assertTableColumnExists('open', $always)->assertTableColumnExists('status', $always)
            ->assertTableColumnExists('number', $from('md'))->assertTableColumnExists('total_cents', $from('md'))->assertTableColumnExists('due_on', $from('md'));
        $event = Event::query()->create(['title' => 'Camp 2027', 'starts_at' => '2027-08-01 09:00', 'ends_at' => '2027-08-08 16:00', 'status' => 'open']);
        Livewire::test(ParticipationsRelationManager::class, ['ownerRecord' => $event, 'pageClass' => EventRegistrations::class])
            ->assertTableColumnExists('person.last_name', $always)->assertTableColumnExists('status', $always)
            ->assertTableColumnExists('role_key', $from('md'))->assertTableColumnExists('registered_at', $from('md'));
    }

    public function test_the_tabs_below_a_person_are_a_select_list_on_a_phone(): void
    {
        foreach ([EditPerson::class, ViewPerson::class] as $page) {
            $component = Livewire::test($page, ['record' => $this->admin->getRouteKey()]);
            $component->assertSeeHtml('data-relation-select')->assertSeeHtml('wire:model.live="activeRelationManager"')
                ->assertSeeHtml('kasmin-relation-tabs')->assertSee(__('admin.relation_tabs'))->assertSee('Memberships')->assertSee('Emergency contacts');
            $component->set('activeRelationManager', '1')->assertSet('activeRelationManager', '1');
        }
    }

    public function test_the_theme_has_the_focus_ring_readable_placeholders_and_large_touch_targets(): void
    {
        $css = (string) file_get_contents(resource_path('css/filament/admin/theme.css'));
        // G28, N10: one focus ring of 3 px in the focus colour, also around a field.
        $this->assertMatchesRegularExpression('/:focus-visible\s*\{\s*outline:\s*3px solid var\(--kasmin-focus\)/', $css);
        $this->assertMatchesRegularExpression('/\.fi-input-wrp[^{]*:focus-within[^{]*\{\s*outline:\s*3px solid var\(--kasmin-focus\)/', $css);
        $this->assertStringContainsString('outline-offset: 2px', $css);
        // G29: gray-500 on white is about 4.8:1.
        $this->assertMatchesRegularExpression('/::placeholder[^{]*\{\s*color:\s*var\(--color-gray-500\)/', $css);
        // G33 and G34: below 768 px.
        $phone = substr($css, (int) strpos($css, '@media (width < 48rem)'));
        $this->assertStringContainsString('min-height: 2.75rem', $phone);
        $this->assertStringContainsString('.kasmin-relation-tabs > .fi-tabs', $phone);
        // The cross that empties a select: an area of 24 px, on a phone of 44 px, instead of 16 px.
        $this->assertMatchesRegularExpression('/\.fi-select-input-value-remove-btn \{\s*width: 1\.5rem;\s*height: 1\.5rem;/', $css);
        $this->assertMatchesRegularExpression('/\.fi-select-input-value-remove-btn \{\s*width: 2\.75rem;\s*height: 2\.75rem;/', $phone);
        // G17 and G18.
        $this->assertStringContainsString("[data-active-filters='0'] .fi-icon-btn-badge-ctn", $css);
        $this->assertStringContainsString('.fi-ta-header-toolbar .fi-dropdown-list-item-label', $css);
        // The bell of the notifications is 44 px as well.
        $this->assertStringContainsString('min-h-11 min-w-11', (string) file_get_contents(resource_path('views/livewire/notification-bell.blade.php')));
    }
}
