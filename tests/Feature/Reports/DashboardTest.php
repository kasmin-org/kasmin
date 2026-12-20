<?php

namespace Tests\Feature\Reports;

use App\Models\Event;
use App\Models\EventRole;
use App\Models\Form;
use App\Models\Invoice;
use App\Models\Participation;
use App\Models\Person;
use App\Models\Role;
use App\Support\Demo\DemoData;
use App\Support\Events\Bus;
use App\Support\Forms\Forms;
use App\Support\Install\Defaults;
use App\Support\Reports\DashboardData;
use Closure;
use Filament\Facades\Filament;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_shows_series_blocks_and_hides_finance_without_permission(): void
    {
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        app(DemoData::class)->generate('en', 6, 2);
        $blocks = app(DashboardData::class)->series(true);
        $camp = collect($blocks)->firstWhere('series', 'Holiday camp');
        $this->assertNotNull($camp);
        $this->assertGreaterThan(0, $camp['registrations']);
        $this->assertIsInt($camp['open_places'], 'roles without a limit (team) do not make the places infinite');
        $this->assertCount(min(3, $camp['registrations']), $camp['latest']);
        $this->assertSame($camp['finance']['paid']['count'] + $camp['finance']['open']['count'] + $camp['finance']['overdue']['count'], Invoice::query()->where('event_id', $camp['id'])->count());

        $this->withoutMiddleware(AuthenticateSession::class);
        $make = function (string $role): Person {
            auth()->forgetUser(); // roles are assigned by the system here
            $person = Person::factory()->create();
            $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);

            return self::loginAddress($person->id, $role.'@example.org');
        };
        $this->actingAs($make('treasurer'))->withSession(['two_factor_passed' => true])->get('/admin')
            ->assertOk()->assertSee('Holiday camp')->assertSee('Latest registrations')->assertSee('Invoices')->assertSee('To do');
        $leader = $make('leader');
        $leader->roleAssignments()->toBase()->update(['event_id' => $camp['id']]);
        $this->actingAs($leader)->withSession(['two_factor_passed' => true])->get('/admin')
            ->assertOk()->assertSee('Holiday camp')->assertDontSee('Last bank import')->assertDontSee('To do');
    }

    public function test_the_blocks_count_the_places_of_all_roles_at_once_and_say_what_each_role_says(): void
    {
        app(Defaults::class)->install('en');
        app(DemoData::class)->generate('en', 6, 2);
        $data = app(DashboardData::class);
        $count = function (Closure $work): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $work();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $before = $count(fn () => $data->series(true));
        // More roles with people, reserve places and a waitlist, and a bus: the same number of queries.
        $event = Event::query()->whereKey(data_get(collect($data->series(false))->firstWhere('series', 'Holiday camp'), 'id'))->firstOrFail();
        $event->update(['bus_seats' => 2]);
        foreach (['cook' => ['registered', 'confirmed', 'waitlist'], 'driver' => ['requested', 'offered', 'cancelled'], 'guest' => []] as $key => $statuses) {
            $event->roles()->create(['role_key' => $key, 'name' => ucfirst($key), 'capacity' => 4, 'reserve_places' => 1]);
            foreach ($statuses as $i => $status) {
                Participation::query()->create(['event_id' => $event->id, 'person_id' => Person::factory()->create()->id, 'role_key' => $key, 'status' => $status, 'reserve_place' => $i === 1, 'bus' => $i !== 0, 'registered_at' => now()]);
            }
        }
        $this->assertSame($before, $count(fn () => $data->series(true)));

        $blocks = $data->series(true);
        $this->assertNotEmpty($blocks);
        $places = fn (mixed $row): array => [data_get($row, 'occupied'), data_get($row, 'bookable_left'), data_get($row, 'reserve_left'), data_get($row, 'waitlist')];
        foreach ($blocks as $block) {
            $own = Event::query()->whereKey($block['id'])->firstOrFail();
            $this->assertSame(Bus::status($own), $block['bus']);
            $this->assertSame(Bus::summary($own), $block['bus_summary']);
            $rows = collect(is_array($block['roles']) ? $block['roles'] : []);
            $this->assertSame($own->roles()->count(), $rows->count());
            foreach ($rows as $row) {
                $role = EventRole::query()->whereKey(data_get($row, 'role_id'))->firstOrFail();
                $this->assertSame([$role->occupied(), $role->bookableLeft(), $role->reserveLeft(), $role->waitlistLength()], $places($row), $role->role_key);
            }
        }
        $camp = collect($blocks)->firstWhere('id', $event->id);
        $this->assertSame([2, 2, 0, 1], $places(collect((array) data_get($camp, 'roles'))->firstWhere('role', 'Cook')));
        $seated = fn (bool $bus): int => Participation::query()->where('event_id', $event->id)->whereIn('status', Bus::STATUSES)->where('bus', $bus)->count();
        $this->assertSame([2, $seated(true), $seated(false), $seated(true) - 2], [data_get($camp, 'bus.seats'), data_get($camp, 'bus.riders'), data_get($camp, 'bus.not_on_bus'), data_get($camp, 'bus.over')]);
        $this->assertGreaterThan(0, $seated(true) * $seated(false));
        // One block alone (the API, own events) says the same.
        $this->assertEquals($camp, $data->eventBlock($event->refresh(), 'Holiday camp', true));
    }

    public function test_the_forms_of_several_events_need_the_queries_of_one(): void
    {
        app(Defaults::class)->install('en');
        $this->travelTo('2027-03-01 12:00');
        $sheet = Form::withSetting('track_missing')->firstOrFail();
        $data = app(DashboardData::class);
        $event = function (string $title, string $day, int $people): Event {
            $event = Event::query()->create(['title' => $title, 'starts_at' => $day.' 09:00', 'ends_at' => $day.' 16:00', 'status' => 'open']);
            $event->roles()->create(['role_key' => 'child', 'name' => 'Child']);
            for ($i = 0; $i < $people; $i++) {
                Participation::query()->create(['event_id' => $event->id, 'person_id' => Person::factory()->create(['birth_date' => '2016-05-05'])->id, 'role_key' => 'child', 'status' => 'registered', 'registered_at' => now()]);
            }

            return $event;
        };
        $count = function () use ($data): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $data->forms();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $first = $event('Hike', '2027-04-01', 2);
        $one = $count();
        $event('Camp', '2027-05-01', 4);
        $event('Fair', '2027-06-01', 3);
        $this->assertSame($one, $count());

        app(Forms::class)->save($sheet, Person::query()->whereKey($first->participations()->value('person_id'))->firstOrFail(), [], null);
        $rows = collect($data->forms())->where('form', $sheet->label())->values();
        $this->assertSame(['Hike', 'Camp', 'Fair'], $rows->pluck('event')->all());
        $this->assertSame([[1, 1], [0, 4], [0, 3]], $rows->map(fn (array $row) => [$row['confirmed'], $row['missing']])->all());
    }

    public function test_todos_count_duplicates_bad_addresses_and_forms_to_review(): void
    {
        app(Defaults::class)->install('en');
        $before = app(DashboardData::class)->todos();
        $this->assertSame([0, 0, 0], [$before['duplicates'], $before['bad_addresses'], $before['submissions']]);

        $a = Person::factory()->create(['first_name' => 'Robin', 'last_name' => 'Ash', 'birth_date' => '2015-04-01']);
        Person::factory()->create(['first_name' => 'Robin', 'last_name' => 'Ash', 'birth_date' => '2015-04-01']);
        $a->contactPoints()->create(['type' => 'email', 'value' => 'robin@example.org'])->forceFill(['bounced_at' => now()])->save();

        $todos = app(DashboardData::class)->todos();
        $this->assertSame([1, 1], [$todos['duplicates'], $todos['bad_addresses']]);
        foreach (array_keys($todos) as $key) {
            $this->assertNotSame('dashboard.todo.'.$key, __('dashboard.todo.'.$key), $key);
        }
    }

    public function test_two_demo_legal_guardians_of_the_same_name_get_different_login_addresses(): void
    {
        $this->assertNotSame(DemoData::guardianEmail('Eleanor', 'Adams', 2, 1, 'example.org'), DemoData::guardianEmail('Eleanor', 'Adams', 2, 2, 'example.org'));
        $this->assertSame('eleanor.adams2@example.org', DemoData::guardianEmail('Eleanor', 'Adams', 2, 1, 'example.org'));
    }

    public function test_global_search_finds_people_events_and_invoices(): void
    {
        app(Defaults::class)->install('en');
        app(DemoData::class)->generate('en', 3, 1);
        $person = Person::query()->whereHas('contactPoints')->firstOrFail();
        $invoice = Invoice::query()->whereNotNull('number')->firstOrFail();
        $admin = Person::factory()->create();
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->actingAs(self::loginAddress($admin->id, 'admin@example.org'));

        $search = fn (string $q) => collect(Filament::getPanel('admin')?->getGlobalSearchProvider()?->getResults($q)?->getCategories() ?? [])
            ->flatten(1)->map(fn ($r) => $r->title)->all();
        $this->assertContains($person->fullName(), $search($person->last_name));
        $this->assertContains($person->fullName(), $search((string) $person->contactPoints()->value('value')));
        $this->assertContains((string) $invoice->number, $search((string) $invoice->reference));
        $this->assertNotEmpty($search('Holiday'));
    }
}
