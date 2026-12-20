<?php

namespace Tests\Feature\Auth;

use App\Filament\Resources\Groups\GroupResource;
use App\Filament\Support\PeopleBulkActions;
use App\Models\ApiToken;
use App\Models\AutomationRun;
use App\Models\Event;
use App\Models\Group;
use App\Models\Participation;
use App\Models\Person;
use App\Models\Role;
use App\Support\Accounting\FourEyes;
use App\Support\Auth\Permissions;
use App\Support\Automations\Approvals;
use App\Support\Calendar\Feeds;
use App\Support\Install\Defaults;
use App\Support\People\GroupMembers;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\WholeAccounting;
use Tests\TestCase;

/**
 * A role is given to a person, with its first and last day and, where it counts for the own events, for one event.
 * Everything that asks who has a role reads only that: a group never gives rights.
 */
class RolesOfPeopleTest extends TestCase
{
    use RefreshDatabase;
    use WholeAccounting;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        $this->withoutMiddleware(AuthenticateSession::class);
    }

    private function person(string $name): Person
    {
        $person = Person::factory()->create(['first_name' => $name, 'last_name' => 'Tester', 'birth_date' => '1985-01-01']);

        return self::loginAddress($person->id, strtolower($name).'@example.org');
    }

    private function role(string $key): int
    {
        return Role::query()->where('key', $key)->firstOrFail()->id;
    }

    private function event(string $title): Event
    {
        $event = Event::query()->create(['title' => $title, 'status' => 'open', 'starts_at' => now()->addDays(30), 'ends_at' => now()->addDays(37)]);
        $event->roles()->create(['role_key' => 'child', 'name' => 'Child', 'capacity' => 10]);
        $event->roles()->create(['role_key' => 'staff', 'name' => 'Team', 'kind' => 'team', 'capacity' => 10]);

        return $event;
    }

    /** @return list<string> the titles of the events in the personal calendar because of a role */
    private function calendar(Person $person): array
    {
        return array_values(array_map(fn ($entry) => $entry->event->title, app(Feeds::class)->personal($person)));
    }

    /**
     * Everything that asks who has the role "board" today, at once.
     *
     * @return array<string, bool>
     */
    private function readers(Person $person): array
    {
        $rules = Group::query()->firstOrCreate(['name' => 'With the role'], ['kind' => 'dynamic', 'filter' => ['match' => 'all', 'rules' => [['field' => 'role', 'value' => $this->role('board')]]]]);

        return [
            'keys' => $person->activeRoleKeys() === ['board'],
            'rights' => Permissions::allows($person, 'people', 'edit') && Permissions::allows($person, 'finance', 'edit'),
            'finance' => $person->canManageFinance(),
            'admin interface' => $person->isAdministrative(),
            'holders' => in_array($person->id, Permissions::holders([$this->role('board')]), true),
            'expense claims' => FourEyes::approvers()->contains('id', $person->id),
            'automations' => app(Approvals::class)->approvers(new AutomationRun)->contains('id', $person->id),
            'group by rules' => app(GroupMembers::class)->matching($rules)->contains($person->id),
            'group by rules, one person' => app(GroupMembers::class)->matching($rules, $person->id)->contains($person->id),
        ];
    }

    /** @return array<string, array{int|null, int|null, bool, bool}> first and last day (from today), counts today, counts today or later */
    public static function periods(): array
    {
        return [
            'without dates' => [null, null, true, true],
            'from today until today' => [0, 0, true, true],
            'ended yesterday' => [null, -1, false, false],
            'begins tomorrow' => [1, null, false, true],
        ];
    }

    #[DataProvider('periods')]
    public function test_everybody_who_asks_reads_the_period_of_the_role(?int $from, ?int $until, bool $today, bool $orLater): void
    {
        $person = $this->person('Bo');
        $this->assertNotContains(true, $this->readers($person), 'without a role');
        $person->roleAssignments()->create(['role_id' => $this->role('board'),
            'starts_on' => $from === null ? null : now()->addDays($from)->toDateString(), 'ends_on' => $until === null ? null : now()->addDays($until)->toDateString()]);

        $this->assertNotContains(! $today, $this->readers($person));
        $this->assertSame($orLater, Permissions::administrativeNowOrLater($person));
    }

    public function test_the_same_role_twice_counts_once(): void
    {
        $person = $this->person('Bo');
        $person->roleAssignments()->create(['role_id' => $this->role('board'), 'ends_on' => now()->addDay()->toDateString()]);
        $person->roleAssignments()->create(['role_id' => $this->role('board')]);
        $this->assertSame(['board'], $person->activeRoleKeys());
        $this->assertSame([$person->id], Permissions::holders([$this->role('board')]));
        $this->assertSame([], Permissions::holders([]));
    }

    /** However somebody comes into a group, whatever its name: it changes no right. */
    public function test_no_membership_of_a_group_gives_a_right(): void
    {
        $board = $this->person('Bea');
        $board->roleAssignments()->create(['role_id' => $this->role('board')]);
        $event = $this->event('Camp');
        $group = Group::query()->create(['name' => 'Administrators', 'kind' => 'manual', 'has_waitlist' => true, 'capacity' => 50]);
        $this->actingAs($board);
        foreach (['manual', 'api', 'import', 'automation', 'public_form', 'payment', 'waitlist'] as $source) {
            $member = $this->person(ucfirst(str_replace('_', '', $source)));
            $this->assertTrue(GroupMembers::join($group, $member->id, $source), $source);
            $this->assertNotContains(true, $this->readers($member), $source);
            $this->assertFalse(Permissions::administrativeNowOrLater($member), $source);
            $this->assertSame([], Permissions::ownEvents($member), $source);
            $this->assertFalse(Permissions::allowsEvent($member, $event->id), $source);
            $this->assertSame([], $this->calendar($member), $source);
        }
        // Whoever may edit people changes the members of every group, also its own membership, and gains nothing by it.
        $this->assertSame(1, PeopleBulkActions::addToGroup($group->id, [$board->id]));
        $this->assertSame(['board'], $board->activeRoleKeys());
        $this->assertFalse($board->isAdministrator());
        $this->assertFalse(Permissions::allows($board, 'audit'));
        $this->assertSame(1, PeopleBulkActions::removeFromGroup($group->id, [$board->id]));
        $this->assertTrue(GroupResource::canDelete($group));
        $this->assertSame(['board'], $board->activeRoleKeys());
    }

    public function test_a_role_for_one_event_counts_only_for_that_event_and_in_its_period(): void
    {
        $mine = $this->event('My camp');
        $other = $this->event('Other camp');
        $cora = $this->person('Cora');
        $role = $cora->roleAssignments()->create(['role_id' => $this->role('leader'), 'event_id' => $mine->id]);

        $this->assertSame([$mine->id], Permissions::ownEvents($cora, 'events', 'edit'));
        $this->assertFalse(Permissions::allowsEvent($cora, $other->id));
        $this->assertFalse(Permissions::allows($cora, 'events'));
        $this->assertSame(['My camp'], $this->calendar($cora));

        foreach ([['ends_on' => now()->subDay()->toDateString()], ['ends_on' => null, 'starts_on' => now()->addDay()->toDateString()]] as $period) {
            $role->update($period);
            $this->assertSame([], Permissions::ownEvents($cora));
            $this->assertSame([], $this->calendar($cora));
        }
    }

    /**
     * The team of an event has its rights through the registration in the team: with the role "Team" or "Leader" without an
     * event, every event in whose team the person is confirmed is its own, and only these. No group is needed.
     */
    public function test_the_team_has_its_rights_through_the_registration(): void
    {
        $mine = $this->event('My camp');
        $this->event('Other camp');
        $register = fn (Person $person, string $role, string $status = 'confirmed'): Participation => Participation::query()->create([
            'event_id' => $mine->id, 'person_id' => $person->id, 'role_key' => $role, 'status' => $status, 'registered_at' => now()]);
        $portal = fn (Person $person): array => Permissions::ownEvents($person, 'events', 'view', admin: false);

        $tim = $this->person('Tim');
        $tim->roleAssignments()->create(['role_id' => $this->role('team')]);
        $lee = $this->person('Lee');
        $lee->roleAssignments()->create(['role_id' => $this->role('leader')]);
        $this->assertSame([[], []], [$portal($tim), Permissions::ownEvents($lee)], 'not registered yet');

        $place = $register($tim, 'staff');
        $register($lee, 'staff');
        $this->assertSame(0, Group::query()->whereHas('people', fn ($q) => $q->whereKey([$tim->id, $lee->id]))->count());
        $this->assertSame([$mine->id], $portal($tim));
        $this->assertSame([], Permissions::ownEvents($tim), 'the role Team has no admin interface');
        $this->assertSame([$mine->id], Permissions::ownEvents($lee, 'events', 'edit'));
        $this->assertFalse(Permissions::allows($lee, 'events'), 'no other event');

        // Out of the team, or without the role any more: nothing is left.
        $place->update(['status' => 'cancelled']);
        $this->assertSame([], $portal($tim));
        $lee->roleAssignments()->firstOrFail()->update(['ends_on' => now()->subDay()->toDateString()]);
        $this->assertSame([], Permissions::ownEvents($lee));

        // The registration alone gives nothing, nor does a place as a participant.
        $guest = $this->person('Gus');
        $register($guest, 'staff');
        $child = $this->person('Kit');
        $child->roleAssignments()->create(['role_id' => $this->role('leader')]);
        $register($child, 'child');
        $this->assertSame([[], [], []], [$portal($guest), Permissions::ownEvents($guest), Permissions::ownEvents($child)]);
    }

    public function test_the_rest_api_knows_roles_of_people_only(): void
    {
        $admin = $this->person('Ada');
        $admin->roleAssignments()->create(['role_id' => $this->role('administrator')]);
        $this->actingAs($admin);
        $group = Group::query()->create(['name' => 'Team', 'kind' => 'manual']);
        $member = $this->person('Mia');
        $token = ApiToken::issue($admin, 'all', ['people:read', 'people:write', 'roles:write'])['plain'];
        $people = ApiToken::issue($admin, 'people', ['people:read', 'people:write'])['plain'];

        $this->withToken($token)->getJson('/api/v1/groups/'.$group->id.'/roles')->assertNotFound();
        $this->withToken($token)->postJson('/api/v1/groups/'.$group->id.'/roles', ['role' => 'Team'])->assertNotFound();
        $this->withToken($people)->postJson('/api/v1/groups/'.$group->id.'/members', ['person' => $member->public_id])->assertCreated()->assertJsonMissingPath('data.roles');
        $this->withToken($people)->getJson('/api/v1/people/'.$member->public_id.'/roles')->assertOk()->assertJsonCount(0, 'data')->assertJsonMissingPath('via_groups');
        $this->withToken($people)->postJson('/api/v1/people/'.$member->public_id.'/roles', ['role' => $this->role('team')])->assertForbidden();
        $this->withToken($token)->postJson('/api/v1/people/'.$member->public_id.'/roles', ['role' => $this->role('team')])->assertCreated()->assertJsonCount(1, 'data');
        $this->withToken($people)->deleteJson('/api/v1/groups/'.$group->id.'/members/'.$member->public_id)->assertOk();
        $this->assertSame(['team'], $member->activeRoleKeys(), 'a role of the person stays when it leaves a group');
    }
}
