<?php

namespace Tests\Feature\Events;

use App\Filament\Resources\Events\Pages\EditEvent;
use App\Filament\Resources\Events\RelationManagers\WaitlistRelationManager;
use App\Filament\Resources\Groups\Pages\EditGroup;
use App\Filament\Resources\Groups\RelationManagers\WaitlistRelationManager as GroupWaitlistManager;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Automation;
use App\Models\Event;
use App\Models\EventSeries;
use App\Models\Group;
use App\Models\GroupWaitlistEntry;
use App\Models\OutgoingMail;
use App\Models\Participation;
use App\Models\Person;
use App\Models\Role;
use App\Support\Automations\Engine;
use App\Support\Events\RegistrationException;
use App\Support\Events\ReservePlaces;
use App\Support\Events\Waitlist;
use App\Support\Install\Defaults;
use App\Support\People\GroupWaitlist;
use App\Support\People\Guardianships;
use App\Support\Privacy\Privacy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Waitlists: rules, flags, skipping, reserve places, waitlists of groups.
 */
class WaitlistRulesTest extends TestCase
{
    use RefreshDatabase;

    private EventSeries $series;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        $this->series = EventSeries::query()->create(['name' => 'Summer']);
    }

    private function event(int $capacity = 2, int $reserve = 0, int $inDays = 100): Event
    {
        $event = Event::query()->create(['title' => 'Camp', 'event_series_id' => $this->series->id, 'status' => 'open', 'starts_at' => now()->addDays($inDays), 'ends_at' => now()->addDays($inDays + 7)]);
        $event->roles()->create(['role_key' => 'child', 'name' => 'Child', 'capacity' => $capacity, 'reserve_places' => $reserve]);

        return $event;
    }

    private function child(string $name): Person
    {
        $child = Person::factory()->create(['first_name' => $name, 'last_name' => 'Example', 'birth_date' => now()->subYears(10)]);
        $guardian = Person::factory()->create();
        $guardian->contactPoints()->create(['type' => 'email', 'value' => strtolower($name).'@example.org', 'verified_at' => now()]);
        app(Guardianships::class)->add($child, $guardian, 'test');

        return $child;
    }

    private function join(Event $event, Person $person, string $status = 'waitlist', int $minute = 0): Participation
    {
        return Participation::query()->create(['event_id' => $event->id, 'person_id' => $person->id, 'role_key' => 'child', 'status' => $status, 'registered_at' => now()->subDays(10)->addMinutes($minute)]);
    }

    /** The place is counted, the list is sorted: both by the same order, also for people who came in at the same second. */
    public function test_the_place_of_a_person_is_the_one_on_the_list(): void
    {
        $event = $this->event();
        foreach (['Ann' => 5, 'Ben' => 1, 'Cleo' => 5, 'Dan' => 3, 'Eve' => 9, 'Finn' => 1] as $name => $minute) {
            $this->join($event, $this->child($name), minute: $minute)->update(['priority' => in_array($name, ['Cleo', 'Eve'], true)]);
        }
        $this->join($event, $this->child('Gus'), 'registered');
        $list = app(Waitlist::class)->ofEvent($event, 'child');

        $this->assertSame(['Cleo', 'Eve', 'Ben', 'Finn', 'Dan', 'Ann'], array_map(fn (array $place): ?string => $place['entry']->person?->first_name, $list));
        foreach ($list as $place) {
            $this->assertSame($place['position'], Participation::query()->findOrFail($place['entry']->id)->waitlistPosition());
        }
        $this->assertNull($event->participations()->where('status', 'registered')->sole()->waitlistPosition());
    }

    private function login(string $role = 'administrator'): Person
    {
        auth()->forgetUser();
        $person = Person::factory()->create();
        $person->contactPoints()->create(['type' => 'email', 'value' => $role.'@example.org', 'verified_at' => now()]);
        $user = self::loginAddress($person->id, $role.'@example.org');
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);
        $this->actingAs($user)->withSession(['two_factor_passed' => true]);

        return $user;
    }

    /** @return list<string> */
    private function names(Event $event): array
    {
        return array_map(fn (array $p) => (string) $p['entry']->person?->first_name, app(Waitlist::class)->ofEvent($event, 'child'));
    }

    public function test_the_registration_date_counts_and_priority_comes_first(): void
    {
        $event = $this->event();
        $late = $this->join($event, $this->child('Late'), minute: 5);
        $early = $this->join($event, $this->child('Early'), minute: 1);
        $this->assertSame(['Early', 'Late'], $this->names($event));
        $this->assertSame([2, 1, null], [$late->waitlistPosition(), $early->waitlistPosition(), $this->join($event, $this->child('In'), 'registered')->waitlistPosition()]);

        // Priority first; among those with priority the date again.
        $late->update(['priority' => true, 'waitlist_note' => 'Lives in the village']);
        $this->join($event, $this->child('Later'), minute: 9)->update(['priority' => true]);
        $this->assertSame(['Late', 'Later', 'Early'], $this->names($event));
        $this->assertSame([1, 3], [$late->refresh()->waitlistPosition(), $early->refresh()->waitlistPosition()]);
    }

    public function test_earlier_events_do_not_change_the_order(): void
    {
        $previous = $this->event(inDays: -400);
        $event = $this->event();
        $once = $this->child('LastYear');
        $this->join($previous, $once, 'attended');
        $this->join($event, $this->child('New'), minute: 1);
        $this->join($event, $once, minute: 2);
        $this->assertSame(['New', 'LastYear'], $this->names($event));
    }

    public function test_siblings_that_take_part_are_shown_but_do_not_change_the_order(): void
    {
        $event = $this->event();
        $brother = $this->child('Brother');
        $shared = $brother->guardians()->firstOrFail();
        $taking = $this->join($event, $brother, 'registered');
        $first = $this->join($event, $this->child('First'), minute: 1);
        // A sister: the same legal guardian as the brother – the same family.
        $sister = $this->child('Sister');
        app(Guardianships::class)->change($sister, $shared, 'test');
        $this->join($event, $sister, minute: 2);
        // An ended guardianship links nobody any more: no sibling.
        $former = $this->child('Former');
        app(Guardianships::class)->change($former, $shared, 'test');
        app(Guardianships::class)->end($former, $shared, 'test');
        $this->join($event, $former, minute: 3);
        $this->assertSame(['First', 'Sister', 'Former'], $this->names($event));
        $people = [$first->person_id, $sister->id, $former->id];
        $this->assertSame([$sister->id], app(Waitlist::class)->withSiblings($event, $people));

        $this->login();
        $page = fn () => Livewire::test(WaitlistRelationManager::class, ['ownerRecord' => $event, 'pageClass' => EditEvent::class]);
        $page()->assertSee('Sibling takes part');
        // What the brother registered itself stays private.
        $taking->update(['registered_by_id' => $brother->id]);
        $this->assertSame([], app(Waitlist::class)->withSiblings($event, $people));
        $page()->assertDontSee('Sibling takes part');
    }

    /** Nobody is skipped any more: the first in line gets the offer; whoever should not, is not on the list. */
    public function test_the_first_in_line_gets_the_offer_and_nobody_can_be_skipped(): void
    {
        $event = $this->event(capacity: 1);
        $first = $this->join($event, $this->child('First'), minute: 1);
        $this->join($event, $this->child('Second'), minute: 2);
        $this->assertFalse(Schema::hasColumn('participations', 'skipped_at'));
        $this->assertFalse(Schema::hasColumn('group_waitlist_entries', 'skipped_at'));
        $automation = Automation::query()->where('action', 'waitlist_offer')->firstOrFail();
        $plan = app(Engine::class)->preview($automation, $event);
        $this->assertSame(['participation:'.$first->id], array_column($plan, 'key'));
        $token = ApiToken::issue($this->login('administrator'), 'rest', ['events:write'])['plain'];
        $this->withToken($token)->patchJson('/api/v1/participations/'.$first->id, ['status' => 'confirmed', 'skip_reason' => 'Family asked'])->assertUnprocessable()->assertJsonValidationErrors('skip_reason');
        $this->assertSame('waitlist', $first->refresh()->status);
    }

    public function test_the_waitlist_moves_after_the_registration_is_closed(): void
    {
        $event = $this->event(capacity: 1);
        $event->update(['status' => 'closed']);
        $this->join($event, $this->child('First'));
        $this->assertCount(1, app(Engine::class)->preview(Automation::query()->where('action', 'waitlist_offer')->firstOrFail()));
    }

    public function test_reserve_places_are_released_by_hand_with_a_reason(): void
    {
        $event = $this->event(capacity: 3, reserve: 2);
        $role = $event->roles()->firstOrFail();
        $this->assertSame(2, app(ReservePlaces::class)->release($role, 5, 'Not needed'));
        $this->assertSame([0, 3], [$role->fresh()?->reserve_places, $role->fresh()?->bookableLeft()]);
        $this->expectException(RegistrationException::class);
        app(ReservePlaces::class)->release($role, 1, ' ');
    }

    public function test_waitlist_page_shows_the_order_and_manual_actions(): void
    {
        $event = $this->event(capacity: 1);
        $first = $this->join($event, $this->child('First'), minute: 1);
        $second = $this->join($event, $this->child('Second'), minute: 2);
        $this->login('leader')->roleAssignments()->toBase()->update(['event_id' => $event->id]);
        $page = fn () => Livewire::test(WaitlistRelationManager::class, ['ownerRecord' => $event, 'pageClass' => EditEvent::class]);
        $page()->assertOk()->assertCanSeeTableRecords([$first, $second], inOrder: true);
        $page()->assertSee('Order: priority first, then the date of registration.');
        $page()->callTableAction('priority', $second, ['priority' => true, 'note' => ''])->assertHasTableActionErrors(['note' => 'required']);
        $page()->callTableAction('priority', $second, ['priority' => true, 'note' => 'Please talk to us'])->assertHasNoTableActionErrors();
        $this->assertStringNotContainsString('talk to us', AuditEvent::query()->where('action', 'Participation.updated')->get()->toJson(), 'the reason is not in the log');
        $this->assertSame(1, $second->fresh()?->waitlistPosition());
        $page()->assertCanSeeTableRecords([$second, $first], inOrder: true);
        foreach (['offer_now', 'reserve'] as $action) {
            $page()->mountTableAction($action, $second)->assertMountedActionModalSee('For the team; never in the mail, but in the copy of the data of the person. Please no health data.');
        }
        $page()->assertTableActionDoesNotExist('skip', record: $second);
        $page()->callTableAction('offer_now', $first, ['until' => now()->addDays(5)->toDateString(), 'reason' => 'Out of turn'])->assertHasNoTableActionErrors();
        $this->assertSame('offered', $first->fresh()?->status);
        $this->assertTrue(OutgoingMail::query()->where('subject', 'like', 'A place is free%')->exists());
        $page()->assertCanSeeTableRecords([$first, $second], inOrder: true); // the open offer is first

        // Internal notes and flags never reach the portal.
        $child = Person::query()->findOrFail($second->person_id);
        $guardian = $child->guardians()->firstOrFail();
        $user = self::loginAddress($guardian->id, 'second@example.org');
        auth()->forgetUser();
        $this->actingAs($user)->get('/portal/children/'.$child->public_id)->assertOk()->assertSee('Position 1 of 1')->assertSee('Order: priority first, then the date of registration.')->assertDontSee('Please talk to us')->assertDontSee('On holiday');
    }

    public function test_waitlist_of_a_group_with_offer_deadline_and_portal(): void
    {
        $group = Group::query()->create(['name' => 'Junior team', 'kind' => 'manual', 'has_waitlist' => true, 'capacity' => 1]);
        $service = app(GroupWaitlist::class);
        $one = $this->child('One');
        $two = $this->child('Two');
        $first = $service->add($group, $one);
        $second = $service->add($group, $two);
        try {
            $service->add($group, $one);
            $this->fail('listed twice');
        } catch (RegistrationException) {
            $this->assertSame(2, $service->position($second));
        }

        $automation = Automation::query()->where('action', 'group_waitlist_offer')->firstOrFail();
        $plan = app(Engine::class)->preview($automation);
        $this->assertSame(['entry:'.$first->id], array_column($plan, 'key'));
        app(Engine::class)->action($automation)->execute($automation, $plan[0], null);
        $this->assertSame('offered', $first->fresh()?->status);
        $this->assertTrue(OutgoingMail::query()->where('subject', 'A place is free: Junior team')->exists());
        $this->assertSame([], app(Engine::class)->preview($automation), 'the place is taken by the offer');

        $user = self::loginAddress($one->guardians()->firstOrFail()->id, 'one@example.org');
        $this->actingAs($user)->get('/portal/children/'.$one->public_id)->assertOk()->assertSee('Junior team')->assertSee('Accept');
        $this->post('/portal/children/'.$one->public_id.'/waitlists/'.$second->id, ['answer' => 'accept'])->assertNotFound();
        $this->post('/portal/children/'.$one->public_id.'/waitlists/'.$first->id, ['answer' => 'accept'])->assertRedirect();
        $this->assertTrue($group->people()->whereKey($one->id)->exists());
        $this->assertSame('joined', GroupWaitlistEntry::query()->findOrFail($first->id)->status);

        // The same order as at events: priority first.
        $third = $service->add($group, $this->child('Three'));
        $third->update(['priority' => true, 'waitlist_note' => 'Trained already']);
        $this->assertSame([1, 2], [$service->position($third), $service->position($second->refresh())]);
        $third->delete();
        $group->update(['capacity' => 2]);
        $this->assertTrue($service->offer($second->refresh(), now()->addDay()));
        $this->travel(2)->days();
        $this->artisan('kasmin:events:status');
        $this->assertSame('declined', $second->fresh()?->status);
    }

    public function test_group_waitlist_page_and_privacy(): void
    {
        $group = Group::query()->create(['name' => 'Junior team', 'kind' => 'manual', 'has_waitlist' => true, 'capacity' => 1]);
        $person = $this->child('One');
        $this->login();
        Livewire::test(GroupWaitlistManager::class, ['ownerRecord' => $group, 'pageClass' => EditGroup::class])->callTableAction('add', null, ['person_id' => $person->id, 'note' => 'internal'])->assertHasNoTableActionErrors();
        $this->assertSame(1, GroupWaitlistEntry::query()->where('person_id', $person->id)->count());
        $this->assertFalse(GroupWaitlistManager::canViewForRecord(Group::query()->create(['name' => 'X', 'kind' => 'manual']), EditGroup::class));
        app(Privacy::class)->anonymise($person, 'request');
        $this->assertSame(0, GroupWaitlistEntry::query()->count());
    }
}
