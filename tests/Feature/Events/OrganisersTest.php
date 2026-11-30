<?php

namespace Tests\Feature\Events;

use App\Filament\Resources\Events\EventResource;
use App\Filament\Resources\Events\Pages\CreateEvent;
use App\Filament\Resources\Events\Pages\EditEvent;
use App\Filament\Resources\Events\Pages\ListEvents;
use App\Filament\Resources\Roles\Pages\ManageRoles;
use App\Models\ApiToken;
use App\Models\Event;
use App\Models\EventTemplate;
use App\Models\Group;
use App\Models\GroupRoleAssignment;
use App\Models\Participation;
use App\Models\Person;
use App\Models\Role;
use App\Support\Auth\Permissions;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The organiser of an event and the right "create own events" (V14): who has it enters events with itself as organiser and
 * edits only these; administrators and whoever may edit all events enter any person. The same rules in the admin interface,
 * through roles of groups, the REST API and MCP.
 */
class OrganisersTest extends TestCase
{
    use RefreshDatabase;

    private Event $others;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->others = $this->event('Evening of somebody else');
    }

    private function event(string $title, ?Person $organiser = null): Event
    {
        $event = Event::query()->create(['title' => $title, 'status' => 'open', 'starts_at' => now()->addDays(20)->setTime(19, 0), 'ends_at' => now()->addDays(20)->setTime(21, 0), 'organiser_id' => $organiser?->id]);
        $event->roles()->create(['role_key' => 'guest', 'capacity' => 10, 'registered_by' => 'self']);

        return $event;
    }

    private function person(string $first): Person
    {
        return Person::factory()->create(['first_name' => $first, 'last_name' => 'Example', 'birth_date' => '1990-01-01']);
    }

    private function login(Person $person): Person
    {
        auth()->forgetUser();
        $user = self::loginAddress($person->id, strtolower($person->first_name).uniqid().'@example.org');
        $this->actingAs($user)->withSession(['two_factor_passed' => true]);

        return $user;
    }

    private function withRole(string $first, string $role): Person
    {
        $person = $this->person($first);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);

        return $this->login($person);
    }

    /** @return array<string, mixed> */
    private function form(string $title): array
    {
        return ['title' => $title, 'status' => 'draft', 'starts_at' => '2027-03-02 19:00', 'ends_at' => '2027-03-02 21:00', 'max_guests' => 0,
            'sibling_mode' => 'none', 'sibling_order' => 'oldest', 'roles' => [['name' => 'Guest', 'kind' => 'participant', 'role_key' => 'guest', 'registered_by' => 'self']]];
    }

    public function test_the_standard_role_event_organiser(): void
    {
        $role = Role::query()->where('key', 'event_organiser')->firstOrFail();
        $this->assertSame(['Event organiser', true, true, true], [$role->label(), $role->is_admin, $role->ownEventsOnly(), $role->create_own_events]);
        $this->assertSame(['people' => 'view', 'events' => 'edit'], Permissions::ofRole($role));
        $this->assertFalse(Role::query()->where('key', 'camp_leader')->value('create_own_events'), 'only the new role has it');

        // Existing installations get it once, with a name of its own.
        $migration = require database_path('migrations/2027_06_20_100000_add_organisers_to_events.php');
        $migration->up();
        $this->assertSame(1, Role::query()->where('key', 'event_organiser')->count());
        DB::table('roles')->where('id', $role->id)->delete();
        Role::query()->create(['key' => 'own_mine', 'name' => 'Event organiser', 'is_admin' => true]);
        $migration->up();
        $created = Role::query()->where('key', 'event_organiser')->sole();
        $this->assertSame(['Event organiser 2', 'own', true, null], [$created->label(), $created->scope, $created->create_own_events, $created->permissions]);
    }

    public function test_an_organiser_creates_events_only_with_itself_and_edits_only_these(): void
    {
        $other = $this->person('Robin');
        $me = $this->withRole('Alex', 'event_organiser');
        $this->get('/admin/events')->assertOk()->assertDontSee('Evening of somebody else');
        $this->get('/admin/events/create')->assertOk();

        // The field cannot be changed: the event is the own one, whatever is sent.
        Livewire::test(CreateEvent::class)->assertFormFieldIsDisabled('organiser_id')->fillForm($this->form('Open evening') + ['organiser_id' => $other->id])->call('create')->assertHasNoFormErrors();
        $mine = Event::query()->where('title', 'Open evening')->sole();
        $this->assertSame($me->id, $mine->organiser_id);
        $this->get('/admin/events')->assertOk()->assertSee('Open evening')->assertSee('Alex Example');
        $this->get('/admin/events/'.$mine->id.'/edit')->assertOk();
        $this->get('/admin/events/'.$this->others->id.'/edit')->assertNotFound();
        Livewire::test(EditEvent::class, ['record' => $mine->getRouteKey()])->fillForm(['title' => 'Open evening, new'])->call('save')->assertHasNoFormErrors();
        $this->assertSame(['Open evening, new', $me->id], [$mine->refresh()->title, $mine->organiser_id]);

        // Never to somebody else, also not past the form.
        try {
            $mine->update(['organiser_id' => $other->id]);
            $this->fail('the organiser was given away');
        } catch (AuthorizationException) {
            $this->assertSame($me->id, $mine->refresh()->organiser_id);
        }
        $this->expectException(AuthorizationException::class);
        $mine->update(['organiser_id' => null]);
    }

    public function test_copies_and_templates_of_an_organiser_are_its_own(): void
    {
        $other = $this->person('Robin');
        $template = EventTemplate::query()->create(['title' => 'Evening template', 'status' => 'draft', 'is_template' => true, 'starts_at' => '2027-01-05 19:00', 'ends_at' => '2027-01-05 21:00', 'organiser_id' => $other->id]);
        $me = $this->withRole('Alex', 'event_organiser');
        Livewire::test(ListEvents::class)->callAction('from_template', data: ['template' => $template->id, 'title' => 'From the template', 'starts_on' => '2027-02-02'])->assertHasNoActionErrors();
        $this->assertSame($me->id, Event::query()->where('title', 'From the template')->sole()->organiser_id);
        $mine = Event::query()->where('title', 'From the template')->sole();
        Livewire::test(ListEvents::class)->callTableAction('copy', $mine, data: ['title' => 'Copy of mine', 'starts_on' => '2027-03-02'])->assertHasNoTableActionErrors();
        $this->assertSame($me->id, Event::query()->where('title', 'Copy of mine')->sole()->organiser_id);
    }

    public function test_an_organiser_deletes_own_events_only_while_nobody_is_registered(): void
    {
        $me = $this->withRole('Alex', 'event_organiser');
        $mine = $this->event('Mine', $me);
        $this->assertTrue(EventResource::canDelete($mine));
        $this->assertFalse(EventResource::canDelete($this->others));
        Participation::query()->create(['event_id' => $mine->id, 'person_id' => $this->person('Kim')->id, 'role_key' => 'guest', 'status' => 'registered', 'registered_at' => now()]);
        $this->assertFalse(EventResource::canDelete($mine), 'registrations stay');
    }

    public function test_full_rights_enter_and_change_any_organiser(): void
    {
        $other = $this->person('Robin');
        $this->withRole('Bo', 'board');
        Livewire::test(CreateEvent::class)->assertFormFieldIsEnabled('organiser_id')->fillForm($this->form('Board evening') + ['organiser_id' => $other->id])->call('create')->assertHasNoFormErrors();
        $event = Event::query()->where('title', 'Board evening')->sole();
        $this->assertSame($other->id, $event->organiser_id);
        $event->update(['organiser_id' => null]);
        $this->assertNull($event->refresh()->organiser_id);
        $this->get('/admin/events/'.$this->others->id.'/edit')->assertOk();
    }

    public function test_view_of_all_events_and_editing_the_own_ones(): void
    {
        $role = Role::query()->create(['key' => 'own_members', 'name' => 'Members who organise', 'is_admin' => true, 'scope' => 'all', 'permissions' => ['events' => 'view'], 'create_own_events' => true]);
        $person = $this->person('Sam');
        $person->roleAssignments()->create(['role_id' => $role->id]);
        $me = $this->login($person);
        $mine = $this->event('Sam evening', $me);
        $this->get('/admin/events')->assertOk()->assertSee('Sam evening')->assertSee('Evening of somebody else');
        $this->get('/admin/events/'.$mine->id.'/edit')->assertOk();
        $this->assertTrue(Permissions::allowsEvent($me, $mine->id, 'edit'));
        $this->assertFalse(Permissions::allowsEvent($me, $this->others->id, 'edit'));
        $this->assertTrue(Permissions::allowsEvent($me, $this->others->id), 'sees all');
        $this->get('/admin/events/create')->assertOk();
    }

    public function test_organised_events_count_for_events_and_people_only(): void
    {
        // Safety and finance for the own events; the person may create own events and organises one itself.
        $own = Role::query()->create(['key' => 'own_camp_safety', 'name' => 'Camp safety and cash', 'is_admin' => true, 'scope' => 'own',
            'permissions' => ['people' => 'view', 'events' => 'edit', 'safety' => 'view', 'finance' => 'view']]);
        $lee = $this->person('Lee');
        $lee->roleAssignments()->create(['role_id' => $own->id]);
        $lee->roleAssignments()->create(['role_id' => Role::query()->where('key', 'event_organiser')->value('id')]);
        $organised = $this->event('Organised by Lee', $lee);
        $assigned = $this->event('Lee leads it');
        $lee->roleAssignments()->create(['role_id' => $own->id, 'event_id' => $assigned->id]);
        $me = $this->login($lee);

        $this->assertEqualsCanonicalizing([$organised->id, $assigned->id], Permissions::ownEvents($me, 'events'));
        $this->assertEqualsCanonicalizing([$organised->id, $assigned->id], Permissions::ownEvents($me, 'people'));
        // Safety and finance only through the role for the event: an event one creates oneself does not give them.
        $this->assertSame([$assigned->id], Permissions::ownEvents($me, 'safety'));
        $this->assertSame([$assigned->id], Permissions::ownEvents($me, 'finance'));
        $this->assertFalse(Permissions::allowsEvent($me, $organised->id, 'view', 'safety'));
    }

    public function test_roles_for_the_own_events_count_the_organised_ones(): void
    {
        $leader = $this->person('Lee');
        $camp = Role::query()->where('key', 'camp_leader')->value('id');
        $leader->roleAssignments()->create(['role_id' => $camp]);
        $organised = $this->event('Organised by Lee', $leader);
        $assigned = $this->event('Assigned to Lee');
        $foreign = $this->event('Of Robin', $this->person('Robin'));
        $leader->roleAssignments()->create(['role_id' => $camp, 'event_id' => $assigned->id]);
        $leader->roleAssignments()->create(['role_id' => $camp, 'event_id' => $foreign->id]);
        $me = $this->login($leader);
        $this->assertEqualsCanonicalizing([$organised->id, $assigned->id, $foreign->id], Permissions::ownEvents($me));
        $this->get('/admin/events')->assertOk()->assertSee('Organised by Lee')->assertDontSee('Evening of somebody else');
        $this->get('/admin/events/create')->assertForbidden();

        // An event without organiser may get the own person, but an organiser once entered stays.
        $assigned->update(['organiser_id' => $me->id]);
        $this->assertSame($me->id, $assigned->refresh()->organiser_id);
        $this->expectException(AuthorizationException::class);
        $foreign->update(['organiser_id' => $me->id]);
    }

    public function test_the_right_through_a_group(): void
    {
        $group = Group::query()->create(['name' => 'Organisers', 'kind' => 'manual']);
        GroupRoleAssignment::query()->create(['group_id' => $group->id, 'role_id' => Role::query()->where('key', 'event_organiser')->value('id')]);
        $member = $this->person('Gil');
        DB::table('group_memberships')->insert(['group_id' => $group->id, 'person_id' => $member->id, 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);
        $me = $this->login($member);
        $this->assertTrue(Permissions::createsOwnEvents($me));
        $this->get('/admin/events/create')->assertOk();
        DB::table('group_memberships')->where('person_id', $member->id)->update(['ends_on' => now()->subDay()->toDateString()]);
        $this->assertFalse(Permissions::createsOwnEvents($me), 'leaving the group ends it');
    }

    public function test_the_right_in_the_role_form(): void
    {
        $this->withRole('Ada', 'administrator');
        $board = Role::query()->where('key', 'board')->firstOrFail();
        Livewire::test(ManageRoles::class)->callTableAction('edit', $board, ['create_own_events' => true])->assertHasNoTableActionErrors();
        $this->assertTrue($board->refresh()->create_own_events);
        Livewire::test(ManageRoles::class)->assertSee('May create own events');
        $counsellor = Role::query()->where('key', 'counsellor')->firstOrFail();
        Livewire::test(ManageRoles::class)->callTableAction('edit', $counsellor, ['create_own_events' => true, 'is_admin' => false])->assertHasNoTableActionErrors();
        $this->assertFalse($counsellor->refresh()->create_own_events, 'only with the admin interface');
    }

    public function test_rest_and_mcp_enter_the_organiser(): void
    {
        $admin = $this->withRole('Ada', 'administrator');
        $robin = $this->person('Robin');
        $token = ApiToken::issue($admin, 'test', ['events:read', 'events:write', 'people:read'], mcp: true)['plain'];
        Settings::set('ai_processing', 'non_confidential'); // a token for AI assistants is refused on REST too while AI processing is off (0.40)
        $headers = ['Authorization' => 'Bearer '.$token];
        $created = $this->postJson('/api/v1/events', ['title' => 'API evening', 'starts_at' => '2027-04-06 19:00', 'ends_at' => '2027-04-06 21:00', 'organiser' => $robin->public_id], $headers)->assertCreated();
        $this->assertSame(['id' => $robin->public_id, 'name' => 'Robin Example'], $created->json('data.organiser'));
        $id = (string) $created->json('data.id');
        $this->patchJson('/api/v1/events/'.$id, ['organiser' => 'nobody'], $headers)->assertUnprocessable()->assertJsonValidationErrors('organiser');
        $this->getJson('/api/v1/events?organiser='.$robin->public_id, $headers)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'API evening');
        $this->patchJson('/api/v1/events/'.$id, ['organiser' => null], $headers)->assertOk()->assertJsonPath('data.organiser', null);
        $this->getJson('/api/v1/roles', $headers)->assertOk()->assertJsonFragment(['name' => 'Event organiser', 'own_events_only' => true, 'create_own_events' => true]);

        Settings::set('ai_processing', 'non_confidential');
        $mcp = $headers + ['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'];
        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'update_event', 'arguments' => ['id' => $id, 'organiser' => $robin->public_id]]], $mcp)->assertOk()->assertJsonPath('result.isError', false);
        $this->assertSame($robin->id, Event::query()->where('public_id', $id)->value('organiser_id'));
        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call', 'params' => ['name' => 'update_event', 'arguments' => ['id' => $id, 'clear' => ['organiser']]]], $mcp)->assertOk()->assertJsonPath('result.isError', false);
        $this->assertNull(Event::query()->where('public_id', $id)->value('organiser_id'));
        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call', 'params' => ['name' => 'list_events', 'arguments' => ['organiser' => $robin->public_id]]], $mcp)->assertOk()->assertJsonPath('result.isError', false);
    }
}
