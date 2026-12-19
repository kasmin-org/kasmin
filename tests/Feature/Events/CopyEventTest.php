<?php

namespace Tests\Feature\Events;

use App\Filament\Resources\Events\Pages\ListEvents;
use App\Models\AuditEvent;
use App\Models\Event;
use App\Models\Invoice;
use App\Models\OutgoingMail;
use App\Models\Participation;
use App\Models\Person;
use App\Models\Role;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\TakesOver;
use Tests\TestCase;

/**
 * N11 (S12): "Copy" at an event and "Create event → use an existing event" ask in a second step who of the participants comes along.
 */
class CopyEventTest extends TestCase
{
    use RefreshDatabase;
    use TakesOver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->camp();
        $this->withoutMiddleware(AuthenticateSession::class);
    }

    private function login(string $role = 'administrator'): Person
    {
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);
        $this->actingAs($user = self::loginAddress($person->id, $role.'@example.org'))->withSession(['two_factor_passed' => true]);

        return $user;
    }

    /** @return array{int, int, int} events, registrations and mails */
    private static function counts(): array
    {
        return [Event::query()->count(), Participation::query()->count(), OutgoingMail::query()->count()];
    }

    public function test_the_second_step_asks_who_comes_along_role_by_role_and_by_name(): void
    {
        $this->login();
        $ann = $this->join('Ann', '2017-01-01', on: '2027-01-02');
        $old = $this->join('Old', '2013-01-01', on: '2027-01-03');
        $ben = $this->join('Ben', '2017-01-01', on: '2027-01-04');
        $wes = $this->join('Wes', '2017-01-01', 'waitlist', '2027-01-20');
        $this->join('Nobody', '2017-01-01', guardian: false);
        $cook = $this->join('Cook', '1990-01-01', role: 'staff', guardian: false);
        $before = self::counts();

        $page = Livewire::test(ListEvents::class)->mountTableAction('copy', $this->event)
            ->assertSet('mountedActions.0.data.title', 'Camp 2028')->assertSet('mountedActions.0.data.starts_on', '2028-07-30')
            ->assertMountedActionModalSee(['Child (4 with a place, 1 on the waitlist)', 'Team (1 with a place, 0 on the waitlist)', 'Create event'])
            ->assertMountedActionModalDontSee(['Ann Ash', 'Send a confirmation']);
        $page->set('mountedActions.0.data.roles', ['child'])
            ->assertSet('mountedActions.0.data.people.child', [(string) $ann->id, (string) $ben->id, (string) $wes->id])
            ->assertMountedActionModalSee(['Ann Ash, 11 years', 'Old Ash, 15 years', 'on the waitlist since 20/01/2027', 'Nobody Ash: has no legal guardian any more', 'Create and take over 3 people'])
            ->assertMountedActionModalDontSee('Cook Ash');
        // Too old, but chosen by name; now nobody but who waited stands on the waitlist.
        $page->set('mountedActions.0.data.people.child', [(string) $ann->id, (string) $old->id, (string) $ben->id, (string) $wes->id])->assertMountedActionModalSee('Create and take over 4 people');
        $this->assertSame($before, self::counts(), 'nothing is made before the last button');

        $page->callMountedTableAction()->assertHasNoTableActionErrors()->assertNotified('Event created: 3 registered, 1 on the waitlist.');
        $new = Event::query()->where('title', 'Camp 2028')->sole();
        $this->assertSame(['Ann' => 'registered', 'Old' => 'registered', 'Ben' => 'registered', 'Wes' => 'waitlist'], self::statuses($new));
        $this->assertSame(['draft', '2028-07-30', '2028-08-06'], [$new->status, $new->starts_at->toDateString(), $new->ends_at->toDateString()]);
        $this->assertSame([$before[0] + 1, $before[1] + 4, $before[2]], self::counts(), 'nobody is told');
        $this->assertSame(0, Invoice::query()->count());
        $this->assertEquals(['from' => $this->event->id, 'places' => 3, 'waitlist' => 1, 'mails' => 0], AuditEvent::query()->where('action', 'event.participants_taken_over')->sole()->meta);
        $this->assertSame('registered', $cook->refresh()->status);
    }

    public function test_from_an_existing_event_with_the_confirmation_only_when_ticked(): void
    {
        $this->login();
        $ann = $this->join('Ann', '2017-01-01');
        $page = Livewire::test(ListEvents::class)->mountAction('from_event')->assertMountedActionModalDontSee('Child (1 with a place');
        $page->set('mountedActions.0.data.event', $this->event->id)->assertSet('mountedActions.0.data.title', 'Camp 2028')->assertMountedActionModalSee('Child (1 with a place');
        $page->set('mountedActions.0.data.roles', ['child'])->assertMountedActionModalSee('Send a confirmation')->set('mountedActions.0.data.confirm', true)
            ->callMountedAction()->assertHasNoActionErrors();
        $new = Event::query()->where('title', 'Camp 2028')->sole();
        $this->assertSame(['Ann' => 'registered'], self::statuses($new));
        $this->assertSame(['ann@example.org'], OutgoingMail::query()->pluck('to_address')->all());
        $this->assertSame('registered', $ann->refresh()->status);

        // Another day has other ages: who was chosen before is asked again.
        $page = Livewire::test(ListEvents::class)->mountTableAction('copy', $this->event)->set('mountedActions.0.data.roles', ['child'])->assertMountedActionModalSee('Create and take over 1 person')
            ->set('mountedActions.0.data.starts_on', '2035-07-29')->assertSet('mountedActions.0.data.roles', [])->assertMountedActionModalSee('Create event');
        $page->set('mountedActions.0.data.roles', ['child'])->assertSet('mountedActions.0.data.people.child', [])->assertMountedActionModalSee('too old (8–13 years)');
    }

    /** The people belong to who may edit the event; a copy without them is made by everybody who may create events. */
    public function test_only_who_may_edit_the_event_takes_its_people_along(): void
    {
        $ann = $this->join('Ann', '2017-01-01');
        Role::query()->create(['key' => 'reader', 'name' => 'Reader', 'is_admin' => true, 'create_own_events' => true, 'permissions' => ['events' => 'view']]);
        $this->login('reader');
        Livewire::test(ListEvents::class)->mountTableAction('copy', $this->event)->assertMountedActionModalDontSee(['Child (1 with a place', 'Take over participants'])
            ->setTableActionData(['title' => 'Camp 2028', 'starts_on' => '2028-07-30', 'roles' => ['child'], 'people' => ['child' => [(string) $ann->id]]])
            ->callMountedTableAction()->assertHasNoTableActionErrors();
        $this->assertSame([], self::statuses(Event::query()->where('title', 'Camp 2028')->sole()), 'also when the fields are sent past the form');
    }

    /** Who may see only the health data of an event finds it in the list, with its lists – but does not take its description, prices and documents along. */
    public function test_an_event_that_is_closed_to_me_cannot_be_copied(): void
    {
        Role::query()->create(['key' => 'first_aid', 'name' => 'First aid', 'is_admin' => true, 'create_own_events' => true, 'permissions' => ['health' => 'view']]);
        $this->login('first_aid');
        Livewire::test(ListEvents::class)->assertCanSeeTableRecords([$this->event])->assertTableActionHidden('copy', $this->event);
    }

    public function test_without_participants_there_is_no_second_step(): void
    {
        $this->login();
        $this->join('Gone', '2017-01-01', 'cancelled');
        Livewire::test(ListEvents::class)->mountTableAction('copy', $this->event)->assertMountedActionModalDontSee('Take over participants')
            ->callMountedTableAction()->assertHasNoTableActionErrors();
        $this->assertSame([], self::statuses(Event::query()->where('title', 'Camp 2028')->sole()));
    }
}
