<?php

namespace Tests\Feature\Lists;

use App\Filament\Resources\Events\Pages\EventListsPage;
use App\Models\ApiToken;
use App\Models\Event;
use App\Models\Form;
use App\Models\MembershipType;
use App\Models\Participation;
use App\Models\Person;
use App\Models\Role;
use App\Support\Events\Divisions;
use App\Support\Install\Defaults;
use App\Support\Lists\EventLists;
use App\Support\Lists\ListExport;
use App\Support\People\Children;
use App\Support\People\EmergencyContacts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * N11 (S1): a built-in list is offered only where there is something to show – the bus with a booked bus, divisions once there is one … – and who asks for
 * one all the same is told why it is not there. A list without rows says why it is empty.
 */
class ListsWithABasisTest extends TestCase
{
    use RefreshDatabase;

    private const array ALWAYS = ['participants', 'attendance', 'figures', 'contacts', 'birthdays'];

    /** The lists of fixed fields, which become own lists (N11, S1). */
    private const array FIXED = ['kitchen', 'medical', 'medication', 'insurance', 'swimmers', 'consents'];

    private Event $event;

    private Person $admin;

    private Person $member;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 12:00'));
        app(Defaults::class)->install('en', 'club');
        app()->setLocale('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        $admin = Person::factory()->create();
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($admin->id, 'admin@example.org');
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        $this->event = Event::query()->create(['title' => 'General meeting', 'starts_at' => '2027-06-01 18:00', 'ends_at' => '2027-06-01 21:00', 'status' => 'open']);
        $this->event->roles()->create(['role_key' => 'guest', 'name' => 'Guest', 'registered_by' => 'self']);
        $this->event->roles()->create(['role_key' => 'staff', 'name' => 'Team', 'kind' => 'team', 'registered_by' => 'admin']);
        $this->member = Person::factory()->create(['first_name' => 'Ann', 'last_name' => 'Ash', 'birth_date' => '1980-01-01']);
        $this->take($this->event);
    }

    private function take(Event $event, string $status = 'registered'): void
    {
        Participation::query()->create(['event_id' => $event->id, 'person_id' => $this->member->id, 'role_key' => 'guest', 'status' => $status, 'registered_at' => now()]);
    }

    /**
     * @return list<string> the built-in lists the event has besides those every event has
     *
     * @phpstan-impure
     */
    private function more(): array
    {
        $this->event->refresh();

        return array_values(array_diff(EventLists::keysFor($this->admin, $this->event), self::ALWAYS, self::FIXED));
    }

    public function test_every_list_comes_with_its_basis(): void
    {
        $this->assertSame(self::ALWAYS, array_values(array_diff(EventLists::keysFor($this->admin, $this->event), self::FIXED)), 'a general meeting has only what every event has');

        $this->event->update(['bus_seats' => 20]);
        $this->assertSame(['bus', 'not_on_bus'], $this->more());
        $this->event->update(['bus_seats' => null]);

        $division = app(Divisions::class)->create($this->event, 'Tables', 'groups', 2);
        $this->assertSame(['groups'], $this->more());
        $division->delete();

        // Answers: questions of the registration, or a form without health data – confidential questions alone are no basis.
        $questions = Form::query()->create(['kind' => 'registration', 'name' => 'Questions']);
        $diet = $questions->fields()->create(['label' => 'Diet', 'type' => 'text', 'sensitivity' => 'health', 'sort' => 1]);
        $this->event->roles()->where('role_key', 'guest')->update(['registration_form_id' => $questions->id]);
        $this->assertSame([], $this->more());
        $diet->update(['sensitivity' => 'normal']);
        $this->assertSame(['answers'], $this->more());
        $questions->update(['active' => false]);
        $this->assertSame([], $this->more());

        // Missing forms: only with a form that is asked for for events; the answers of one with health data are on no such list.
        $form = Form::query()->create(['name' => 'Health', 'track_missing' => true, 'health_data' => true]);
        $form->fields()->create(['label' => 'Asthma', 'type' => 'text', 'sort' => 1]);
        $this->assertSame(['missing'], $this->more());

        // Changes: only when somebody was at an event before.
        $earlier = Event::query()->create(['title' => 'Last year', 'starts_at' => '2026-06-01 18:00', 'ends_at' => '2026-06-01 21:00', 'status' => 'finished']);
        $earlier->roles()->create(['role_key' => 'guest', 'name' => 'Guest']);
        $this->assertSame(['missing'], $this->more());
        $this->take($earlier, 'attended');
        $this->assertSame(['missing', 'changes'], $this->more());
        $form->update(['active' => false]);
        $this->assertSame([], $this->more());

        // Emergency contacts: somebody has some, a form asks for them, or children are used.
        app(EmergencyContacts::class)->replace($this->member, [['name' => 'Robin', 'phone' => '+43 1 1']], 'test');
        $this->assertSame(['emergency'], $this->more());
        $this->member->emergencyContacts()->delete();
        $this->assertSame([], $this->more());
        $form->update(['active' => true, 'family_emergency_contacts' => true, 'track_missing' => false, 'health_data' => false]);
        $this->assertSame(['answers', 'emergency'], $this->more());
        $form->update(['active' => false]);
        Children::set(true, 'test');
        $this->assertSame(['emergency'], $this->more());
        Children::set(false, 'test');

        $type = MembershipType::query()->create(['name' => 'Guest member', 'validity' => 'event', 'pays_fee' => false]);
        $this->event->roles()->where('role_key', 'guest')->update(['event_membership_type_id' => $type->id]);
        $this->assertSame(['event_members'], $this->more());
    }

    public function test_who_asks_for_a_list_without_a_basis_is_told_why(): void
    {
        $token = ApiToken::issue($this->admin, 'app', ['events:read', 'health:read'])['plain'];
        $url = '/api/v1/events/'.$this->event->public_id.'/lists';
        $missing = array_diff(array_keys(EventLists::LISTS), self::ALWAYS, self::FIXED);
        $offered = $this->withToken($token)->getJson($url)->assertOk()->json('data.*.key');
        foreach ($missing as $key) {
            $why = EventLists::whyNot($key, $this->event);
            $this->assertIsString($why);
            $this->assertStringNotContainsString('lists.not_here', $why, $key);
            $this->assertNotContains($key, (array) $offered);
            $this->withToken($token)->getJson($url.'/'.$key)->assertNotFound()->assertJsonPath('message', $why);
            $this->withToken($token)->getJson($url.'/'.$key.'/export?format=csv')->assertNotFound()->assertJsonPath('message', $why);
            $this->get(route('admin.lists.export', [$this->event, $key, 'csv']))->assertNotFound();
            Livewire::withQueryParams(['list' => $key])->test(EventListsPage::class, ['record' => $this->event->id])->assertSet('list', $key)->assertSee($why)->assertSee(__('lists.titles.'.$key));
        }
        // A list that does not exist at all leads to the first one.
        Livewire::withQueryParams(['list' => 'unknown'])->test(EventListsPage::class, ['record' => $this->event->id])->assertSet('list', 'participants')->assertSee('Ann');
    }

    public function test_a_list_without_rows_says_why(): void
    {
        $lists = app(EventLists::class);
        $this->event->update(['bus_seats' => 20]);
        $this->assertSame('Everybody takes the bus.', $lists->build($this->event, 'not_on_bus')->emptyText());
        $this->assertSame('Nobody has a birthday during the event, as far as the date of birth is known.', $lists->build($this->event, 'birthdays')->emptyText());
        $this->assertSame('Nobody takes part in this role.', $lists->build($this->event, 'participants', 'staff')->emptyText());
        Livewire::withQueryParams(['list' => 'not_on_bus'])->test(EventListsPage::class, ['record' => $this->event->id])->assertSee('Everybody takes the bus.');
        $token = ApiToken::issue($this->admin, 'app', ['events:read'])['plain'];
        $url = '/api/v1/events/'.$this->event->public_id.'/lists/';
        $this->withToken($token)->getJson($url.'not_on_bus')->assertOk()->assertJsonPath('data.rows', [])->assertJsonPath('data.empty', 'Everybody takes the bus.');
        $this->withToken($token)->getJson($url.'bus')->assertOk()->assertJsonMissingPath('data.empty');

        $this->event->participations()->delete();
        $nobody = $lists->build($this->event, 'bus');
        $this->assertSame('Nobody takes part yet. Listed is who is registered or confirmed, or took part.', $nobody->emptyText());
        $this->assertStringContainsString('Nobody takes part yet.', view('pdf.list', ['list' => $nobody, 'subtitle' => ''])->render());
        $this->assertStringStartsWith('%PDF', app(ListExport::class)->render($nobody, 'pdf'));
    }
}
