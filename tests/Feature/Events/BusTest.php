<?php

namespace Tests\Feature\Events;

use App\Filament\Resources\Events\Pages\EventListsPage;
use App\Filament\Resources\Events\Pages\EventRegistrations;
use App\Filament\Resources\Events\RelationManagers\ParticipationsRelationManager;
use App\Models\ApiToken;
use App\Models\Event;
use App\Models\Participation;
use App\Models\Person;
use App\Models\Role;
use App\Support\Events\Bus;
use App\Support\Install\Defaults;
use App\Support\Lists\EventLists;
use App\Support\Reports\DashboardData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The bus of an event: everybody who takes part has a seat until the tick is taken away; without a booked bus there is
 * no trace of it.
 */
class BusTest extends TestCase
{
    use RefreshDatabase;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-05-01 12:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->event = Event::query()->create(['title' => 'Camp 2027', 'starts_at' => '2027-08-01 09:00', 'ends_at' => '2027-08-08 16:00', 'status' => 'open', 'bus_seats' => 3]);
    }

    private function join(string $name, string $born, string $role = 'child', string $status = 'registered'): Participation
    {
        $person = Person::factory()->create(['first_name' => $name, 'last_name' => 'Ash', 'birth_date' => $born]);

        return Participation::query()->create(['event_id' => $this->event->id, 'person_id' => $person->id, 'role_key' => $role, 'status' => $status, 'registered_at' => now()]);
    }

    private function admin(): Person
    {
        $admin = Person::factory()->create();
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);

        return self::loginAddress($admin->id, 'admin@example.org');
    }

    public function test_everybody_has_a_seat_until_the_tick_is_taken_away(): void
    {
        $child = $this->join('Child', '2016-01-01');
        $this->join('Second', '2015-01-01');
        $this->join('Waiting', '2015-01-01', status: 'waitlist');
        $adult = $this->join('Adult', '1990-01-01', 'staff');
        $this->join('Other', '1985-01-01', 'staff');

        $this->assertSame(['seats' => 3, 'riders' => 4, 'free' => 0, 'over' => 1, 'not_on_bus' => 0], Bus::status($this->event));
        $this->assertSame('Bus overbooked: 4 people for 3 seats, 1 too many. Not on the bus: 0.', Bus::summary($this->event));
        $this->assertSame(Bus::summary($this->event), app(DashboardData::class)->eventBlock($this->event, null, false)['bus_summary']);
        $this->assertSame('Bus overbooked: Camp 2027 – 1 too many', app(DashboardData::class)->warnings()[0]['text'] ?? null);

        $adult->update(['bus' => false]);
        $child->update(['bus' => false]);
        $this->assertSame('Bus: 2 of 3 seats taken, 1 free. Not on the bus: 2.', Bus::summary($this->event));
        $this->assertSame([], app(DashboardData::class)->warnings());
    }

    /** A child is listed with its legal guardian, an adult with its own number; who waits is on neither list. */
    public function test_the_two_lists_of_the_bus(): void
    {
        $guardian = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Ash']);
        $guardian->contactPoints()->create(['type' => 'phone', 'value' => '+43 1 234']);
        $child = $this->join('Child', '2016-01-01');
        $child->person?->guardians()->attach($guardian->id);
        $adult = $this->join('Adult', '1990-01-01', 'staff');
        $adult->person?->contactPoints()->create(['type' => 'phone', 'value' => '+43 1 999']);
        $this->join('Rider', '2015-01-01');
        $this->join('Waiting', '2015-01-01', status: 'waitlist')->update(['bus' => false]);
        $child->update(['bus' => false]);
        $adult->update(['bus' => false]);

        $lists = app(EventLists::class);
        $this->assertSame([['1', 'Adult Ash', '–', '+43 1 999'], ['2', 'Child Ash', 'Kim Ash', '+43 1 234']], $lists->build($this->event, 'not_on_bus')->rows);
        $this->assertSame('Not on the bus', $lists->build($this->event, 'not_on_bus')->title);
        $this->assertSame([['1', 'Rider Ash', '–', '–', '☐', '☐']], $lists->build($this->event, 'bus')->rows);
    }

    public function test_the_team_ticks_it_in_the_list_of_registrations(): void
    {
        $this->actingAs($this->admin());
        $child = $this->join('Child', '2016-01-01');
        $adult = $this->join('Adult', '1990-01-01', 'staff');
        $waiting = $this->join('Waiting', '2015-01-01', status: 'waitlist');

        $table = Livewire::test(ParticipationsRelationManager::class, ['ownerRecord' => $this->event, 'pageClass' => EventRegistrations::class]);
        $table->assertTableColumnStateSet('bus', true, $child)->assertTableColumnStateSet('bus', false, $waiting)->assertSee('Bus: 2 of 3 seats taken, 1 free. Not on the bus: 0.');
        $table->call('updateTableColumnState', 'bus', (string) $adult->id, false)->assertSee('Bus: 1 of 3 seats taken, 2 free. Not on the bus: 1.');
        $this->assertFalse($adult->refresh()->bus);
        // Who has no place has no seat either: there is nothing to tick.
        $table->call('updateTableColumnState', 'bus', (string) $waiting->id, false);
        $this->assertTrue($waiting->refresh()->bus);

        // "Change several": who has no place is named and stays as it is.
        $table->mountTableBulkAction('bulk_edit', [$adult, $child, $waiting])->setTableBulkActionData(['change_bus' => true, 'bus' => 0])
            ->assertMountedActionModalSee(['2 change.', '1 does not: Waiting Ash – Waitlist has no place']);
        Livewire::test(ParticipationsRelationManager::class, ['ownerRecord' => $this->event, 'pageClass' => EventRegistrations::class])
            ->callTableBulkAction('bulk_edit', [$adult, $child, $waiting], ['change_bus' => true, 'bus' => 0])->assertHasNoTableBulkActionErrors()->assertNotified('2 changed.');
        $this->assertSame([false, false, true], [$adult->refresh()->bus, $child->refresh()->bus, $waiting->refresh()->bus]);
        Livewire::test(ParticipationsRelationManager::class, ['ownerRecord' => $this->event, 'pageClass' => EventRegistrations::class])
            ->callTableBulkAction('bulk_edit', [$adult, $child], ['change_bus' => true, 'bus' => 1])->assertNotified('2 changed.');
        $this->assertSame([true, true], [$adult->refresh()->bus, $child->refresh()->bus]);
    }

    public function test_who_may_only_look_cannot_tick(): void
    {
        $member = Person::factory()->create();
        $member->roleAssignments()->create(['role_id' => Role::query()->where('key', 'treasurer')->value('id')]);
        $this->actingAs(self::loginAddress($member->id, 'treasurer@example.org'));
        $child = $this->join('Child', '2016-01-01');
        Livewire::test(ParticipationsRelationManager::class, ['ownerRecord' => $this->event, 'pageClass' => EventRegistrations::class])
            ->call('updateTableColumnState', 'bus', (string) $child->id, false)->assertTableBulkActionHidden('bulk_edit');
        $this->assertTrue($child->refresh()->bus);
    }

    public function test_without_a_booked_bus_there_is_no_trace_of_it(): void
    {
        $this->event->update(['bus_seats' => null]);
        $child = $this->join('Child', '2016-01-01');
        $this->assertNull(Bus::status($this->event));
        $this->assertNull(Bus::summary($this->event));

        $admin = $this->admin();
        $this->actingAs($admin)->withSession(['two_factor_passed' => true]);
        Livewire::test(ParticipationsRelationManager::class, ['ownerRecord' => $this->event, 'pageClass' => EventRegistrations::class])
            ->assertTableColumnHidden('bus')->assertDontSee('Bus:');
        $this->assertSame([], array_intersect(['bus', 'not_on_bus'], EventLists::keysFor($admin, $this->event)));
        Livewire::test(EventListsPage::class, ['record' => $this->event->id])->assertDontSee('Bus list')->assertDontSee('Not on the bus');

        $token = ApiToken::issue($admin, 'app', ['events:read', 'events:write'])['plain'];
        $url = '/api/v1/events/'.$this->event->public_id;
        $offered = $this->withToken($token)->getJson($url.'/lists')->assertOk()->json('data.*.key');
        $this->assertIsArray($offered);
        $this->assertContains('contacts', $offered);
        foreach (['bus', 'not_on_bus'] as $key) {
            $this->assertNotContains($key, $offered);
            $this->withToken($token)->getJson($url.'/lists/'.$key)->assertNotFound();
            $this->withToken($token)->getJson($url.'/lists/'.$key.'/export?format=csv')->assertNotFound();
            $this->get(route('admin.lists.export', [$this->event, $key, 'csv']))->assertNotFound();
        }
        $this->withToken($token)->getJson($url)->assertOk()->assertJsonPath('data.bus_seats', null)->assertJsonPath('data.bus', null);
        $this->withToken($token)->getJson($url.'/participations')->assertOk()->assertJsonPath('data.0.bus', null);
        $this->withToken($token)->patchJson('/api/v1/participations/'.$child->id, ['bus' => false])->assertUnprocessable()->assertJsonValidationErrors('bus');

        // With a bus all of it is there again.
        $this->event->update(['bus_seats' => 10]);
        $this->assertSame(['bus', 'not_on_bus'], array_values(array_intersect(EventLists::keysFor($admin, $this->event), ['bus', 'not_on_bus'])));
        $this->withToken($token)->getJson($url.'/lists/not_on_bus')->assertOk()->assertJsonPath('data.title', 'Not on the bus');
        $this->withToken($token)->patchJson('/api/v1/participations/'.$child->id, ['bus' => false])->assertOk()->assertJsonPath('data.bus', false)->assertJsonPath('data.status', 'registered');
        $this->withToken($token)->getJson($url)->assertOk()->assertJsonPath('data.bus', ['seats' => 10, 'riders' => 0, 'free' => 10, 'over' => 0, 'not_on_bus' => 1]);
    }
}
