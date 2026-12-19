<?php

namespace Tests\Feature\People;

use App\Filament\Resources\People\Pages\ListPeople;
use App\Models\ApiToken;
use App\Models\Event;
use App\Models\EventSeries;
use App\Models\Participation;
use App\Models\Person;
use App\Models\Role;
use App\Support\Events\EventCopier;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * People by how often they took part and by their age on a day (N11): filter and column of the list of people, REST and MCP count alike.
 */
class PastEventsTest extends TestCase
{
    use RefreshDatabase;

    private EventSeries $camps;

    /** @var array<string, Event> */
    private array $events = [];

    /** @var array<string, Person> */
    private array $people = [];

    private Person $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-01-10 12:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->camps = EventSeries::query()->create(['name' => 'Holiday camp']);
        $other = EventSeries::query()->create(['name' => 'Weekend']);
        foreach (['2024' => $this->camps, '2025' => $this->camps, '2026' => $this->camps, 'weekend' => $other, 'next' => $this->camps] as $key => $series) {
            $start = $key === 'weekend' ? '2026-05-01' : ($key === 'next' ? '2027-08-01' : $key.'-08-01');
            $event = Event::query()->create(['title' => 'Event '.$key, 'event_series_id' => $series->id, 'starts_at' => $start, 'ends_at' => Carbon::parse($start)->addWeek(), 'status' => $key === 'next' ? 'open' : 'finished']);
            $event->roles()->createMany([['role_key' => 'child', 'name' => 'Child'], ['role_key' => 'staff', 'name' => 'Team', 'kind' => 'team']]);
            $this->events['event-'.$key] = $event;
        }
        $this->person('Thrice', '2013-07-15', ['2024' => 'child', '2025' => 'child', '2026' => 'child', 'next' => 'child']);
        $this->person('Twice', '2012-09-01', ['2025' => 'child', '2026' => 'child', 'weekend' => 'child']);
        $this->person('Team', '2001-01-01', ['2025' => 'staff', '2026' => 'staff']);
        $this->person('Both', '2000-01-01', ['2026' => 'child']);
        $this->join('Both', '2026', 'staff'); // two roles of one event count once
        $this->person('Never', '2013-07-15', []);
        foreach (['2024' => 'cancelled', '2025' => 'waitlist', '2026' => 'no_show'] as $key => $status) {
            $this->join('Never', (string) $key, 'child', $status);
        }
        $this->admin = Person::factory()->create(['last_name' => 'Zz admin', 'birth_date' => '1980-01-01']);
        $this->admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        self::loginAddress($this->admin, 'ada@example.org');
    }

    /** @param  array<int|string, string>  $took  event => role */
    private function person(string $name, string $born, array $took): void
    {
        $this->people[$name] = Person::factory()->create(['first_name' => $name, 'last_name' => 'Ash', 'birth_date' => $born]);
        foreach ($took as $event => $role) {
            $this->join($name, (string) $event, $role);
        }
    }

    private function join(string $name, string $event, string $role, string $status = 'attended'): void
    {
        Participation::query()->create(['event_id' => $this->events['event-'.$event]->id, 'person_id' => $this->people[$name]->id, 'role_key' => $role, 'status' => $status, 'registered_at' => now()->subYear()]);
    }

    /**
     * The names of the list with these filters, as the administration and as REST show them.
     *
     * @param  array<string, mixed>  $events
     * @param  array<string, mixed>  $age
     * @return list<string>
     */
    private function names(array $events, array $age = []): array
    {
        $this->actingAs($this->admin);
        $shown = $this->shown(Livewire::test(ListPeople::class)->filterTable('past_events', $events)->filterTable('age', $age));
        sort($shown);
        $query = array_filter(['events_min' => $events['min'] ?? null, 'events_max' => $events['max'] ?? null, 'events_series' => $events['series'] ?? null, 'events_kind' => $events['kind'] ?? null,
            'age_from' => $age['min'] ?? null, 'age_to' => $age['max'] ?? null, 'age_on' => $age['at'] ?? null, 'per_page' => 100], fn ($v) => $v !== null);
        $token = ApiToken::issue($this->admin, 'test', ['people:read'])['plain'];
        $rest = collect((array) $this->withToken($token)->getJson('/api/v1/people?'.http_build_query($query))->assertOk()->json('data'))->pluck('first_name')->sort()->values()->all();
        $this->assertSame($shown, $rest, 'REST finds the same people');

        return $shown;
    }

    /**
     * The first names in the list, in its order.
     *
     * @param  Testable<ListPeople>  $page
     * @return list<string>
     */
    private function shown(Testable $page): array
    {
        $list = $page->instance();
        $this->assertInstanceOf(ListPeople::class, $list);
        $records = $list->getTableRecords();

        return array_values(array_map(fn (mixed $person) => $person instanceof Person ? $person->first_name : '', $records instanceof Collection ? $records->all() : $records->items()));
    }

    public function test_people_by_the_number_of_their_past_events(): void
    {
        $camps = ['series' => $this->camps->id];
        $this->assertSame(['Thrice', 'Twice'], $this->names(['min' => 2, 'kind' => 'participant'] + $camps));
        $this->assertSame(['Thrice'], $this->names(['min' => 3] + $camps), 'the camp to come does not count');
        $this->assertSame(['Thrice', 'Twice'], $this->names(['min' => 3]), 'all series: the weekend too');
        $this->assertSame(['Both', 'Team'], $this->names(['min' => 1, 'kind' => 'team']));
        $this->assertSame(['Both'], $this->names(['min' => 1, 'max' => 1]), 'two roles of one event count once');
        $this->assertNotContains('Both', $this->names(['max' => 0]));
        $this->assertContains('Never', $this->names(['max' => 0]), 'cancelled, waiting and not having come do not count');

        // With the age on the first day of the camp: 14 to 15 years on 1 August 2027 (Thrice turned 14 in July, Twice is still 14).
        $this->assertSame(['Thrice', 'Twice'], $this->names(['min' => 2, 'kind' => 'participant'] + $camps, ['min' => 14, 'max' => 15, 'at' => '2027-08-01']));
        $this->assertSame(['Twice'], $this->names(['min' => 2, 'kind' => 'participant'] + $camps, ['min' => 14, 'max' => 15]), 'today Thrice is 13');
    }

    public function test_the_column_counts_what_the_filter_counts(): void
    {
        $this->actingAs($this->admin);
        $page = Livewire::test(ListPeople::class)->assertTableColumnExists('past_events');
        $list = $page->instance();
        $this->assertInstanceOf(ListPeople::class, $list);
        $this->assertTrue($list->isTableColumnToggledHidden('past_events'), 'switched on when needed');
        $page->set('tableColumns', array_map(fn (mixed $column) => ['isToggled' => true] + (array) $column, (array) $page->get('tableColumns')));
        $state = fn (string $name, int $count) => $page->assertTableColumnStateSet('past_events', $count, $this->people[$name]);
        $state('Twice', 3);
        $state('Both', 1);
        $state('Never', 0);
        $page->filterTable('past_events', ['series' => $this->camps->id]);
        $state('Twice', 2);
        $state('Team', 2);
        $page->assertSee('Participations (Holiday camp)');
        $page->filterTable('past_events', ['series' => $this->camps->id, 'kind' => 'participant', 'min' => 0, 'max' => 2]);
        $state('Team', 0);
        $page->assertSee('Participations (Holiday camp, as a participant): at least 0, at most 2');
        $page->sortTable('past_events', 'desc');
        $this->assertSame('Twice', $this->shown($page)[0] ?? null);
        $page->filterTable('age', ['min' => 14, 'max' => 15, 'at' => '2027-08-01'])->assertSee('Age on '.Carbon::parse('2027-08-01')->isoFormat('L').': 14–15');
    }

    public function test_rest_and_mcp_name_the_number_and_refuse_wrong_filters(): void
    {
        $token = ApiToken::issue($this->admin, 'test', ['people:read'])['plain'];
        $rows = $this->withToken($token)->getJson('/api/v1/people?events_min=2&events_series='.$this->camps->id)->assertOk()->json('data');
        $this->assertSame(['Team' => 2, 'Thrice' => 3, 'Twice' => 2], collect((array) $rows)->pluck('past_events', 'first_name')->sortKeys()->all());
        $this->withToken($token)->getJson('/api/v1/people?search=Thrice')->assertOk()->assertJsonMissingPath('data.0.past_events');
        $this->withToken($token)->getJson('/api/v1/people?events_kind=boss&events_series=999999&events_min=-1&age_from=200')->assertUnprocessable()->assertJsonValidationErrors(['events_kind', 'events_series', 'events_min', 'age_from']);

        Settings::set('ai_processing', 'non_confidential');
        $mcp = ApiToken::issue($this->admin, 'assistant', ['people:read'], true)['plain'];
        $text = $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'search_people', 'arguments' => ['events_min' => 3, 'events_series' => $this->camps->id, 'age_from' => 14, 'age_on' => '2027-08-01']]])
            ->assertOk()->json('result.content.0.text');
        $this->assertIsString($text);
        $this->assertSame(['Thrice'], data_get(json_decode($text, true), 'data.*.first_name'));
    }

    public function test_a_template_is_no_past_event(): void
    {
        $template = app(EventCopier::class)->copy($this->events['event-2024'], 'Template', Carbon::parse('2020-08-01'), asTemplate: true);
        Participation::query()->create(['event_id' => $template->id, 'person_id' => $this->people['Never']->id, 'role_key' => 'child', 'status' => 'attended', 'registered_at' => now()]);
        $this->assertNotContains('Never', $this->names(['min' => 1]));
    }
}
