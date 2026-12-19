<?php

namespace Tests\Feature\Events;

use App\Filament\Resources\Events\Pages\CreateEvent;
use App\Filament\Resources\Events\Pages\EditEvent;
use App\Models\ApiToken;
use App\Models\Automation;
use App\Models\Event;
use App\Models\EventDivision;
use App\Models\EventRole;
use App\Models\Participation;
use App\Models\Person;
use App\Models\Role;
use App\Support\Accounting\FlatRates;
use App\Support\Events\Bus;
use App\Support\Events\Divisions;
use App\Support\Events\Registrations;
use App\Support\Install\Defaults;
use App\Support\Lists\EventLists;
use App\Support\People\Children;
use App\Support\Reports\Statistics;
use App\Support\Settings;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Own participant roles (V4): a free name, several per event, each with its kind, price, ages and places; four templates for
 * new roles; logic reads the properties of a role, and REST/MCP address roles by id or name.
 */
class ParticipantRolesTest extends TestCase
{
    use RefreshDatabase;

    private Person $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Mail::fake();
        $person = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin', 'birth_date' => '1980-01-01']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($person->id, 'ada@example.org');
    }

    private function event(string $title = 'Vision quest'): Event
    {
        return Event::query()->create(['title' => $title, 'starts_at' => now()->addMonths(2), 'ends_at' => now()->addMonths(2)->addDays(4), 'status' => 'open']);
    }

    /** @param  list<string>  $scopes */
    private function token(array $scopes, bool $mcp = false): string
    {
        return ApiToken::issue($this->admin, 'test', $scopes, $mcp)['plain'];
    }

    private function adult(string $first = 'Robin'): Person
    {
        return Person::factory()->create(['first_name' => $first, 'last_name' => 'Rowan', 'birth_date' => '1990-05-01']);
    }

    public function test_a_new_role_takes_the_key_of_a_role_with_the_same_name_and_never_one_of_its_event(): void
    {
        $first = $this->event('Quest 2027');
        $role = $first->roles()->create(['name' => 'Vision seekers', 'registered_by' => 'self']);
        $this->assertSame('vision_seekers', $role->role_key);
        $this->assertSame('participant', $role->kind);

        $second = $this->event('Quest 2028');
        $this->assertSame('vision_seekers', $second->roles()->create(['name' => ' vision SEEKERS '])->role_key, 'the same role across the events');
        $this->assertSame('child', $second->roles()->create(['name' => 'Child'])->role_key, 'the name of a template');
        $this->assertSame('vision_seekers_2', EventRole::keyFor('Vision seekers', $second->id));
        $this->assertSame('role', EventRole::keyFor('!!!'));

        $template = $second->roles()->create(EventRole::template('staff'));
        $this->assertSame(['Team', 'team'], [$template->name, $template->kind]);
        $this->assertSame('vision SEEKERS', EventRole::catalogue()['vision_seekers'], 'the newest name, trimmed');
        $this->assertSame('vision_seekers', EventRole::catalogueKey('VISION seekers'));
        $this->assertSame('junior_counsellor', EventRole::catalogueKey('Junior counsellor'));
        $this->assertNull(EventRole::catalogueKey('junior_counsellor'), 'never by the internal key');
        $this->assertNull(EventRole::catalogueKey('Nobody'));
        $this->assertSame(['Child', 'Junior counsellor', 'Team', 'Guest'], array_values(EventRole::templates()));
    }

    public function test_care_and_team_are_the_team_of_the_event_whatever_their_name(): void
    {
        $event = $this->event();
        $event->roles()->createMany([
            ['name' => 'Seekers', 'kind' => 'participant', 'registered_by' => 'self'],
            ['name' => 'Supporters', 'kind' => 'care', 'registered_by' => 'self'],
            ['name' => 'Kitchen', 'kind' => 'team', 'registered_by' => 'admin'],
        ]);
        $people = [];
        foreach (['seekers' => 'Sam', 'supporters' => 'Sue', 'kitchen' => 'Kit'] as $key => $first) {
            $people[$key] = $this->adult($first);
            Participation::query()->create(['event_id' => $event->id, 'person_id' => $people[$key]->id, 'role_key' => $key, 'status' => 'registered', 'registered_at' => now()]);
        }
        $this->assertEqualsCanonicalizing([$people['supporters']->id, $people['kitchen']->id], array_keys(FlatRates::team($event)));

        // Without a date of birth, who is registered by legal guardians counts as a minor on the bus.
        $event->roles()->create(['name' => 'Kids', 'kind' => 'participant', 'registered_by' => 'guardian']);
        $kid = Person::factory()->create(['birth_date' => null]);
        $kidOn = Participation::query()->create(['event_id' => $event->id, 'person_id' => $kid->id, 'role_key' => 'kids', 'status' => 'registered', 'registered_at' => now()]);
        $this->assertFalse(Bus::adult($kidOn->load('event.roles', 'person')));
        $grown = Person::factory()->create(['birth_date' => null]);
        $grownOn = Participation::query()->create(['event_id' => $event->id, 'person_id' => $grown->id, 'role_key' => 'kitchen', 'status' => 'registered', 'registered_at' => now()]);
        $this->assertTrue(Bus::adult($grownOn->load('event.roles', 'person')));
    }

    public function test_divisions_take_participants_and_care_and_spread_care_first(): void
    {
        $event = $this->event();
        $event->roles()->createMany([
            ['name' => 'Kids', 'kind' => 'participant'], ['name' => 'Helpers', 'kind' => 'care'], ['name' => 'Cooks', 'kind' => 'team'],
        ]);
        $this->assertSame(['kids', 'helpers'], EventDivision::defaultRoles($event, 'groups'));
        $this->assertSame(['kids'], EventDivision::defaultRoles($event, 'rooms'));
        $join = function (string $role, int $age) use ($event): Participation {
            $person = Person::factory()->create(['birth_date' => $event->starts_at->copy()->subYears($age)->subMonth()]);

            return Participation::query()->create(['event_id' => $event->id, 'person_id' => $person->id, 'role_key' => $role, 'status' => 'registered', 'registered_at' => now()]);
        };
        $helpers = [$join('helpers', 15), $join('helpers', 15)];
        foreach ([9, 10, 11, 12] as $age) {
            $join('kids', $age);
        }
        $join('cooks', 40);
        $division = app(Divisions::class)->create($event, 'Groups', 'groups', 2);
        $this->assertSame(['kids', 'helpers'], $division->option('roles'));
        $this->assertSame(6, app(Divisions::class)->people($division)->count(), 'the team is not divided');
        app(Divisions::class)->propose($division);
        $placed = app(Divisions::class)->placed($division);
        $this->assertNotSame($placed[$helpers[0]->id], $placed[$helpers[1]->id], 'one helper per group before a second one');
    }

    public function test_the_portal_offers_every_role_that_fits_with_its_name(): void
    {
        $event = $this->event();
        $event->roles()->createMany([
            ['name' => 'Vision seekers', 'registered_by' => 'self', 'price_cents' => 45000],
            ['name' => 'Supporters', 'registered_by' => 'self', 'kind' => 'care', 'price_cents' => 20000],
            ['name' => 'Kitchen', 'registered_by' => 'admin', 'kind' => 'team'],
        ]);
        $person = self::loginAddress($this->adult(), 'robin@example.org');
        $open = app(Registrations::class)->openFor($person, 'self');
        $this->assertSame(['Vision seekers', 'Supporters'], array_map(fn (array $o) => $o['role']->name, $open));

        $this->actingAs($person)->get(route('portal.child', $person->public_id))->assertOk()
            ->assertSee('Vision quest · Vision seekers')->assertSee('Vision quest · Supporters')->assertDontSee('Kitchen');
        $this->actingAs($person)->get(route('portal.child.register.form', [$person->public_id, $event->public_id, 'supporters']))->assertOk()->assertSee('Supporters');
    }

    public function test_who_registers_in_the_portal_takes_one_role_of_the_event(): void
    {
        $event = $this->event();
        $event->roles()->createMany([
            ['name' => 'Vision seekers', 'registered_by' => 'self', 'price_cents' => 45000],
            ['name' => 'Supporters', 'registered_by' => 'self', 'kind' => 'care', 'price_cents' => 20000],
        ]);
        $person = self::loginAddress($this->adult(), 'robin@example.org');
        $url = route('portal.child.register', $person->public_id);
        $this->actingAs($person)->post($url, ['event' => $event->public_id, 'role' => 'vision_seekers'])->assertRedirect();
        // A second tab or a form sent again: no second place, invoice line or membership fee in another role.
        $this->actingAs($person)->post($url, ['event' => $event->public_id, 'role' => 'supporters'])->assertSessionHasErrors();
        $this->assertSame(['vision_seekers'], Participation::query()->where('person_id', $person->id)->pluck('role_key')->all());

        // After a cancellation the other role is open; the team may register somebody in a second role on purpose.
        app(Registrations::class)->cancel(Participation::query()->sole());
        app(Registrations::class)->register($event, $person, 'supporters', $person);
        app(Registrations::class)->register($event, $person, 'vision_seekers');
        $this->assertSame(2, Participation::query()->where('person_id', $person->id)->where('status', 'registered')->count());
    }

    public function test_statistics_take_the_roles_of_the_kind_participant_by_default(): void
    {
        $event = $this->event();
        $event->roles()->createMany([['name' => 'Kids'], ['name' => 'Guests of honour'], ['name' => 'Helpers', 'kind' => 'care']]);
        $event->load('roles');
        $this->assertSame(['kids', 'guests_of_honour'], Statistics::roleKeys($event, 'participants'));
        $this->assertSame([], Statistics::roleKeys($event, 'all'));
        $this->assertSame(['helpers'], Statistics::roleKeys($event, 'Helpers'));
        $this->assertSame(['helpers'], Statistics::roleKeys($event, (string) $event->roles->firstWhere('role_key', 'helpers')?->id));
        $this->expectException(ValidationException::class);
        Statistics::roleKeys($event, 'Nobody');
    }

    public function test_lists_show_the_names_of_the_roles(): void
    {
        $event = $this->event();
        $event->roles()->create(['name' => 'Vision seekers', 'registered_by' => 'self']);
        Participation::query()->create(['event_id' => $event->id, 'person_id' => $this->adult()->id, 'role_key' => 'vision_seekers', 'status' => 'registered', 'registered_at' => now()]);
        $this->actingAs($this->admin);
        $list = app(EventLists::class)->build($event, 'participants');
        $this->assertContains('Vision seekers', $list->rows[0]);
        $figures = app(EventLists::class)->build($event, 'figures');
        $this->assertSame('Vision seekers', $figures->rows[0][0]);
    }

    public function test_a_role_with_registrations_is_never_removed_and_keeps_its_key(): void
    {
        $event = $this->event();
        $seekers = $event->roles()->create(['name' => 'Vision seekers', 'registered_by' => 'self', 'price_cents' => 45000]);
        $event->roles()->create(['name' => 'Team', 'kind' => 'team', 'registered_by' => 'admin']);
        app(Registrations::class)->register($event, $this->adult(), 'vision_seekers');
        // The form hides the delete button; a request that leaves the role out or sends another key changes nothing.
        $this->actingAs($this->admin);
        Livewire::test(EditEvent::class, ['record' => $event->id])->set('data.roles', [])->call('save');
        $this->assertTrue(EventRole::query()->whereKey($seekers->id)->exists());
        $seekers->refresh()->update(['role_key' => 'other', 'name' => 'Seekers']);
        $this->assertSame(['vision_seekers', 'Seekers'], [$seekers->refresh()->role_key, $seekers->name]);
        $this->expectException(ValidationException::class);
        $seekers->delete();
    }

    public function test_the_event_form_saves_free_roles_with_unique_names(): void
    {
        $this->actingAs($this->admin);
        $base = ['title' => 'Quest', 'status' => 'draft', 'starts_at' => '2027-09-01 09:00', 'ends_at' => '2027-09-04 16:00', 'sibling_mode' => 'none', 'sibling_order' => 'oldest'];
        Livewire::test(CreateEvent::class)->fillForm($base + ['roles' => [
            ['name' => 'Seekers', 'kind' => 'participant', 'registered_by' => 'self'],
            ['name' => ' seekers', 'kind' => 'care', 'registered_by' => 'self'],
        ]])->call('create')->assertHasFormErrors();
        $this->assertSame(0, Event::query()->where('title', 'Quest')->count());

        Livewire::test(CreateEvent::class)->fillForm($base + ['roles' => [
            ['name' => 'Seekers', 'kind' => 'participant', 'registered_by' => 'self'],
            ['name' => 'Supporters', 'kind' => 'care', 'registered_by' => 'self'],
        ]])->call('create')->assertHasNoFormErrors();
        $roles = Event::query()->where('title', 'Quest')->sole()->roles()->get();
        $this->assertSame(['Seekers', 'Supporters'], $roles->pluck('name')->all());
        $this->assertSame(['seekers', 'supporters'], $roles->pluck('role_key')->all());
        $this->assertSame(['participant', 'care'], $roles->pluck('kind')->all());
        $this->assertSame([1, 2], $roles->pluck('sort')->map(fn ($s) => (int) $s)->all());
    }

    public function test_a_template_fills_in_a_new_role_in_the_form(): void
    {
        $this->actingAs($this->admin);
        $page = Livewire::test(CreateEvent::class)->fillForm(['title' => 'Quest', 'status' => 'draft', 'starts_at' => '2027-09-01 09:00', 'ends_at' => '2027-09-04 16:00',
            'sibling_mode' => 'none', 'sibling_order' => 'oldest']);
        $item = (string) array_key_first((array) $page->get('data.roles'));
        $page->set("data.roles.{$item}.template", 'staff')
            ->assertSet("data.roles.{$item}.name", 'Team')->assertSet("data.roles.{$item}.kind", 'team')->assertSet("data.roles.{$item}.registered_by", 'admin')
            ->assertSet("data.roles.{$item}.role_key", 'staff')
            ->set("data.roles.{$item}.name", 'Kitchen team')->assertSet("data.roles.{$item}.role_key", 'kitchen_team')
            ->call('create')->assertHasNoFormErrors();
        $role = Event::query()->where('title', 'Quest')->sole()->roles()->sole();
        $this->assertSame(['Kitchen team', 'kitchen_team', 'team', 'admin'], [$role->name, $role->role_key, $role->kind, $role->registered_by]);
    }

    /** Who registers when nothing is given follows the kind of the role – the same in the form, REST and models (templates, copies). */
    public function test_who_registers_follows_the_kind_of_the_role(): void
    {
        $event = $this->event();
        $usual = fn () => [$event->roles()->create(['name' => 'Riders '.uniqid()])->registered_by, $event->roles()->create(['name' => 'Kitchen '.uniqid(), 'kind' => 'team'])->registered_by];
        $this->assertSame(['guardian', 'admin'], $usual());

        $this->actingAs($this->admin);
        $page = Livewire::test(CreateEvent::class);
        $item = (string) array_key_first((array) $page->get('data.roles'));
        $page->assertSet("data.roles.{$item}.registered_by", 'guardian')
            ->set("data.roles.{$item}.kind", 'team')->assertSet("data.roles.{$item}.registered_by", 'admin')
            ->set("data.roles.{$item}.kind", 'participant')->assertSet("data.roles.{$item}.registered_by", 'guardian')
            // What somebody chose stays.
            ->set("data.roles.{$item}.registered_by", 'self')->set("data.roles.{$item}.kind", 'team')->assertSet("data.roles.{$item}.registered_by", 'self');

        Children::set(false, 'test');
        $this->assertSame(['self', 'admin'], $usual());
        $this->withToken($this->token(['events:read', 'events:write']))->postJson('/api/v1/events', ['title' => 'Quest', 'starts_at' => '2027-09-01', 'ends_at' => '2027-09-04',
            'roles' => [['name' => 'Seekers'], ['name' => 'Cooks', 'kind' => 'team'], ['name' => 'Helpers', 'kind' => 'team', 'registered_by' => 'self']]])->assertCreated()
            ->assertJsonPath('data.roles.0.registered_by', 'self')->assertJsonPath('data.roles.1.registered_by', 'admin')->assertJsonPath('data.roles.2.registered_by', 'self');
    }

    /** P42: without children and legal guardians the form offers no templates a legal guardian registers. */
    public function test_without_children_the_form_offers_no_templates_of_children(): void
    {
        $this->assertSame(['Child', 'Junior counsellor', 'Team', 'Guest'], array_values(EventRole::offeredTemplates()));
        Children::set(false, 'test');
        $this->assertSame(['staff' => 'Team', 'guest' => 'Guest'], EventRole::offeredTemplates());
        $this->actingAs($this->admin);
        $page = Livewire::test(CreateEvent::class);
        $item = (string) array_key_first((array) $page->get('data.roles'));
        $page->assertFormFieldExists("roles.{$item}.template", fn (Select $field) => array_keys($field->getOptions()) === ['staff', 'guest']);
    }

    public function test_rest_creates_and_changes_roles_by_name_or_id(): void
    {
        $token = $this->token(['events:read', 'events:write']);
        $created = $this->withToken($token)->postJson('/api/v1/events', ['title' => 'Quest', 'starts_at' => '2027-09-01', 'ends_at' => '2027-09-04', 'roles' => [
            ['name' => 'Vision seekers', 'kind' => 'participant', 'registered_by' => 'self', 'price' => 450, 'min_age' => 18],
            ['name' => 'Supporters', 'kind' => 'care', 'registered_by' => 'self', 'price' => 200],
            ['name' => 'Team', 'kind' => 'team', 'registered_by' => 'admin'],
        ], 'prices' => [['role' => 'Vision seekers', 'until_date' => '2027-05-01', 'price' => 400]]])->assertCreated()
            ->assertJsonPath('data.roles.0.name', 'Vision seekers')->assertJsonPath('data.roles.0.kind', 'participant')->assertJsonPath('data.roles.0.price', 450)
            ->assertJsonMissingPath('data.roles.1.for_guests')->assertJsonPath('data.roles.2.name', 'Team')->assertJsonPath('data.roles.2.kind', 'team')->assertJsonPath('data.roles.2.registered_by', 'admin')
            ->assertJsonPath('data.prices.0.role', 'Vision seekers')->assertJsonMissingPath('data.roles.0.role')->json('data');
        $event = Event::query()->where('public_id', $created['id'])->sole();
        $this->assertSame(['vision_seekers', 'supporters', 'staff'], $event->roles()->pluck('role_key')->all());
        $this->assertSame($created['roles'][0]['id'], $created['prices'][0]['role_id']);

        // Renamed by its id, the key stays; a role that is not listed goes.
        $url = '/api/v1/events/'.$event->public_id;
        $this->withToken($token)->patchJson($url, ['roles' => [['id' => $created['roles'][0]['id'], 'name' => 'Seekers'], ['name' => 'Supporters']]])->assertOk()
            ->assertJsonCount(2, 'data.roles')->assertJsonPath('data.roles.0.name', 'Seekers')->assertJsonPath('data.roles.0.price', 450)->assertJsonPath('data.prices.0.role', 'Seekers');
        $this->assertSame(['vision_seekers', 'supporters'], $event->roles()->pluck('role_key')->all());

        // Refused: two roles of one name, an unknown id, a new role without a name, a price for no role.
        $this->withToken($token)->patchJson($url, ['roles' => [['name' => 'Cooks'], ['name' => ' cooks ']]])->assertUnprocessable()->assertJsonValidationErrors('roles.1.name');
        $this->withToken($token)->patchJson($url, ['roles' => [['id' => 999999]]])->assertUnprocessable()->assertJsonValidationErrors('roles.0.id');
        $this->withToken($token)->patchJson($url, ['roles' => [['kind' => 'team']]])->assertUnprocessable()->assertJsonValidationErrors('roles.0.name');
        $this->withToken($token)->patchJson($url, ['prices' => [['role' => 'Cooks', 'price' => 10]]])->assertUnprocessable()->assertJsonValidationErrors('prices.0.role');
        $this->withToken($token)->patchJson($url, ['roles' => [['name' => 'Seekers', 'kind' => 'boss']]])->assertUnprocessable()->assertJsonValidationErrors('roles.0.kind');

        // Registering, listing and offering by name or id; a role with registrations stays.
        $event->update(['status' => 'open']);
        $person = $this->adult();
        $this->withToken($token)->postJson($url.'/registrations', ['person' => $person->public_id, 'role' => 'Nobody'])->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->withToken($token)->postJson($url.'/registrations', ['person' => $person->public_id, 'role' => 'supporters'])->assertCreated()
            ->assertJsonPath('data.role', 'Supporters')->assertJsonPath('data.role_id', $created['roles'][1]['id']);
        $this->withToken($token)->getJson($url.'/participations?role='.$created['roles'][1]['id'])->assertOk()->assertJsonCount(1, 'data');
        $this->withToken($token)->getJson($url.'/participations?role=Seekers')->assertOk()->assertJsonCount(0, 'data');
        $this->withToken($token)->patchJson($url, ['roles' => [['name' => 'Seekers']]])->assertUnprocessable()->assertJsonValidationErrors('roles');
        $this->withToken($token)->getJson($url.'/lists/participants?role=Supporters')->assertOk()->assertJsonCount(1, 'data.rows');
        $this->withToken($token)->putJson($url.'/rounds', ['rounds' => [['role' => 'Seekers', 'kind' => 'open', 'opens_at' => '2027-01-01']]])->assertOk()
            ->assertJsonPath('data.0.role', 'Seekers');
        $this->withToken($token)->putJson($url.'/rounds', ['rounds' => [['role' => 'Cooks', 'kind' => 'open', 'opens_at' => '2027-01-01']]])->assertUnprocessable()->assertJsonValidationErrors('rounds.0.role');
    }

    public function test_automations_and_groups_name_roles_of_all_events(): void
    {
        $event = $this->event();
        $event->roles()->create(['name' => 'Vision seekers', 'registered_by' => 'self']);
        $token = $this->token(['automations:read', 'automations:write', 'people:read', 'people:write', 'approvals:decide']);
        $automation = Automation::query()->where('key', 'start_season')->sole();
        $this->withToken($token)->patchJson('/api/v1/automations/'.$automation->id, ['config' => ['role' => 'Vision seekers', 'next_role' => 'Junior counsellor']])->assertOk()
            ->assertJsonPath('data.config.role', 'Vision seekers')->assertJsonPath('data.config.next_role', 'Junior counsellor');
        $this->assertSame('vision_seekers', $automation->refresh()->setting('role'));
        $this->withToken($token)->patchJson('/api/v1/automations/'.$automation->id, ['config' => ['role' => 'Nobody']])->assertUnprocessable();

        $group = $this->withToken($token)->postJson('/api/v1/groups', ['name' => 'Seekers', 'kind' => 'event', 'event' => $event->public_id, 'filter' => ['roles' => ['Vision seekers']]])->assertCreated()
            ->assertJsonPath('data.filter.roles', ['Vision seekers'])->json('data');
        $this->assertSame(['vision_seekers'], DB::table('groups')->where('id', $group['id'])->value('filter') !== null ? json_decode((string) DB::table('groups')->where('id', $group['id'])->value('filter'), true)['roles'] : null);
        $this->withToken($token)->postJson('/api/v1/groups', ['name' => 'Wrong', 'kind' => 'event', 'event' => $event->public_id, 'filter' => ['roles' => ['Nobody']]])->assertUnprocessable()->assertJsonValidationErrors('filter.roles.0');
        $this->withToken($token)->postJson('/api/v1/groups', ['name' => 'Veterans', 'kind' => 'dynamic', 'filter' => ['rules' => [['field' => 'events', 'value' => 'Vision seekers', 'min' => 2]]]])->assertCreated()
            ->assertJsonPath('data.filter.rules.0.value', 'Vision seekers');
    }

    public function test_mcp_registers_in_a_role_by_its_name(): void
    {
        Settings::set('ai_processing', 'non_confidential');
        $event = $this->event();
        $event->roles()->create(['name' => 'Vision seekers', 'registered_by' => 'self']);
        $person = $this->adult();
        $response = $this->withToken($this->token(['events:read', 'events:write', 'people:read'], true))
            ->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'register_participant', 'arguments' => ['id' => $event->public_id, 'person' => $person->public_id, 'role' => 'Vision seekers']]])
            ->assertOk();
        $this->assertStringContainsString('Vision seekers', (string) $response->json('result.content.0.text'));
        $this->assertSame('vision_seekers', Participation::query()->sole()->role_key);
    }
}
