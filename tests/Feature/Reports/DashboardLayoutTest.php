<?php

namespace Tests\Feature\Reports;

use App\Filament\Pages\Dashboard;
use App\Filament\Support\Switches\Undo;
use App\Livewire\DashboardBlock;
use App\Livewire\SystemNotificationsPopup;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\DashboardLayout;
use App\Models\Event;
use App\Models\Form;
use App\Models\Group;
use App\Models\Invoice;
use App\Models\MembershipType;
use App\Models\Participation;
use App\Models\Person;
use App\Models\Role;
use App\Support\Dashboard\Block;
use App\Support\Dashboard\BlockTypes;
use App\Support\Dashboard\Dashboards;
use App\Support\Dashboard\Grid;
use App\Support\Install\Defaults;
use App\Support\People\CoreFields;
use App\Support\People\Duplicates;
use App\Support\People\GroupMembers;
use App\Support\Privacy\DataExport;
use App\Support\Privacy\Privacy;
use App\Support\Reports\DashboardData;
use App\Support\Settings;
use App\Support\System\Releases;
use App\Support\System\SystemNotifications;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * The dashboard is arranged by who uses it: a general area only administrators change, and a personal one only the person sees. A block shows
 * only what the viewer may see, wherever it stands and whoever placed it.
 */
class DashboardLayoutTest extends TestCase
{
    use RefreshDatabase;

    private Person $admin;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-01 12:00');
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        Cache::put('kasmin.system_check', true, 600);
        $this->admin = $this->person('administrator');
        $this->event = Event::query()->create(['title' => 'Camp 2027', 'starts_at' => '2027-04-01 09:00', 'ends_at' => '2027-04-08 16:00', 'status' => 'open', 'location' => 'Lakeside']);
        $this->event->roles()->create(['role_key' => 'child', 'name' => 'Child', 'capacity' => 20]);
        $this->event->roles()->create(['role_key' => 'team', 'name' => 'Team']);
        $this->actingAs($this->admin);
    }

    private function person(string $role, ?int $event = null): Person
    {
        auth()->forgetUser(); // roles are given by the system here
        $person = Person::factory()->create(['birth_date' => '1980-11-11']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id'), 'event_id' => $event]);

        return self::loginAddress($person->id, $role.$person->id.'@example.org');
    }

    private function guest(string $first, string $birth, Event $event): Person
    {
        $guest = Person::factory()->create(['first_name' => $first, 'last_name' => 'Ash', 'birth_date' => $birth]);
        Participation::query()->create(['event_id' => $event->id, 'person_id' => $guest->id, 'role_key' => 'child', 'status' => 'registered', 'registered_at' => now()->subDay()]);

        return $guest;
    }

    /** @param  list<string>  $scopes */
    private function token(array $scopes, bool $mcp = false): string
    {
        return ApiToken::issue($this->admin, 'x', $scopes, $mcp)['plain'];
    }

    private function dashboards(): Dashboards
    {
        return app(Dashboards::class);
    }

    /** @return list<string> */
    private function types(string $area, bool $visible = true): array
    {
        return array_map(fn (Block $block): string => $block->type, $visible ? $this->dashboards()->visible($area) : $this->dashboards()->blocks($area));
    }

    public function test_nobody_has_to_set_anything_up(): void
    {
        $this->assertSame([], $this->types('general'));
        $this->assertSame(['tasks', 'events', 'finance', 'automations', 'forms'], $this->types('personal'));
        $this->get('/admin')->assertOk()->assertSee('To do today')->assertSee('Next events')->assertDontSee('Personal area');
        $this->assertSame(0, DashboardLayout::query()->count(), 'looking stores nothing');

        $this->actingAs($this->person('leader', $this->event->id));
        $this->assertSame(['events', 'forms'], $this->types('personal'), 'a role for its own events');
        $this->actingAs($this->person('treasurer'));
        $this->assertSame(['tasks', 'events', 'finance', 'forms'], $this->types('personal'));
    }

    /** @return array<string, array{string, list<string>}> role => the blocks it sees; "own" has its role only for the event */
    public static function roles(): array
    {
        $everybody = ['text', 'notes', 'todo', 'links', 'news'];

        return [
            'administrator' => ['administrator', array_keys(BlockTypes::ALL)],
            'board' => ['board', array_values(array_diff(array_keys(BlockTypes::ALL), ['system']))],
            'treasurer' => ['treasurer', [...$everybody, 'birthdays', 'counter', 'tasks', 'events', 'finance', 'forms']],
            'auditor' => ['auditor', [...$everybody, 'tasks', 'events', 'finance', 'forms']],
            'leader of one event' => ['own:leader', [...$everybody, 'birthdays', 'counter', 'calendar', 'events', 'registrations', 'forms']],
        ];
    }

    /** @param  list<string>  $sees */
    #[DataProvider('roles')]
    public function test_every_block_of_the_general_area_is_shown_by_the_rights_of_the_viewer(string $role, array $sees): void
    {
        foreach (array_keys(BlockTypes::ALL) as $type) {
            $this->dashboards()->add('general', $type);
        }
        $ids = array_column(array_map(fn (Block $block): array => ['type' => $block->type, 'id' => $block->id], $this->dashboards()->blocks('general')), 'id', 'type');
        $viewer = str_starts_with($role, 'own:') ? $this->person(substr($role, 4), $this->event->id) : $this->person($role);
        $this->actingAs($viewer);
        $this->assertEqualsCanonicalizing($sees, $this->types('general'));
        $html = (string) $this->get('/admin')->assertOk()->getContent();
        foreach (array_keys(BlockTypes::ALL) as $type) {
            $seen = in_array($type, $sees, true);
            $this->assertSame($seen, str_contains($html, 'data-type="'.$type.'"'), $type.' on the page');
            // Its content too is refused, not only left out of the page.
            $this->assertSame($seen, str_contains(Livewire::test(DashboardBlock::class, ['area' => 'general', 'block' => $ids[$type]])->assertOk()->html(), 'data-block-content="'.$type.'"'), $type);
        }
        $settled = $this->dashboards()->visible('general');
        $this->assertEquals($settled, Grid::settle($settled), 'no gaps where a block is missing');
    }

    public function test_a_role_for_its_own_events_sees_only_their_people_and_registrations(): void
    {
        $other = Event::query()->create(['title' => 'Course', 'starts_at' => '2027-05-01 09:00', 'ends_at' => '2027-05-02 16:00', 'status' => 'open']);
        $other->roles()->create(['role_key' => 'child', 'name' => 'Child']);
        $this->guest('Mia', '2016-03-05', $this->event);
        $this->guest('Noah', '2016-03-06', $other);
        $ids = [];
        foreach (['birthdays', 'counter', 'registrations', 'calendar'] as $type) {
            $ids[$type] = $this->dashboards()->add('general', $type)['id'];
        }
        $this->dashboards()->configure('general', $ids['counter'], ['count' => 'people']);
        $see = fn (string $type) => Livewire::test(DashboardBlock::class, ['area' => 'general', 'block' => $ids[$type]]);

        $see('birthdays')->assertSee('Mia Ash')->assertSee('Noah Ash')->assertSee('turns 11');
        $see('counter')->assertSeeHtml('data-count>'.Person::query()->count().'<');
        $see('calendar')->assertSee('Camp 2027')->assertSee('Lakeside')->assertDontSee('Course');
        $this->dashboards()->configure('general', $ids['calendar'], ['days' => 90]);
        $this->actingAs($this->person('leader', $this->event->id));
        $see('birthdays')->assertSee('Mia Ash')->assertDontSee('Noah Ash');
        $see('counter')->assertSeeHtml('data-count>1<');
        $see('registrations')->assertSee('Mia Ash')->assertDontSee('Noah Ash')->assertSee('1 registration');
        $see('calendar')->assertSee('Camp 2027')->assertDontSee('Course');
        // The groups of the organisation are not for this role: neither in the dialog nor by their number.
        $group = Group::query()->create(['name' => 'Choir', 'kind' => 'manual']);
        $own = $this->dashboards()->add('personal', 'counter')['id'];
        Livewire::test(Dashboard::class)->callAction('arrange')->mountAction('configureBlock', ['area' => 'personal', 'id' => $own])->assertDontSee('People of a group');
        $this->assertThrows(fn () => $this->dashboards()->configure('personal', $own, ['count' => 'group', 'group' => $group->id]), ValidationException::class);
    }

    public function test_the_tasks_name_only_lists_the_person_may_open(): void
    {
        $twin = fn () => Person::factory()->create(['first_name' => 'Robin', 'last_name' => 'Elm', 'birth_date' => '2015-04-01']);
        $twin();
        $twin();
        $this->assertCount(1, app(Duplicates::class)->all());
        Livewire::test(DashboardBlock::class, ['block' => 'tasks'])->assertSeeHtml('data-todo="duplicates"');
        $this->actingAs($this->person('auditor'));
        Livewire::test(DashboardBlock::class, ['block' => 'tasks'])->assertDontSeeHtml('data-todo="duplicates"');
    }

    public function test_blocks_of_functions_not_used_disappear(): void
    {
        $this->dashboards()->add('personal', 'birthdays');
        Form::withSetting('track_missing')->get()->each(fn (Form $form) => $form->update(['track_missing' => false]));
        $this->assertNotContains('forms', $this->types('personal'));
        $this->assertContains('birthdays', $this->types('personal'));
        CoreFields::field('birth_date')->forceFill(['active' => false])->save();
        CoreFields::flush();
        $this->assertNotContains('birthdays', $this->types('personal'));
        Livewire::test(Dashboard::class)->callAction('arrange')->assertSee('The function is not used, so the block is missing on the dashboard.');
    }

    public function test_the_birthdays_go_over_the_turn_of_the_year_and_know_the_29_february(): void
    {
        $this->travelTo('2027-02-20 12:00');
        $group = Group::query()->create(['name' => 'Choir', 'kind' => 'manual']);
        foreach (['Leap' => '2012-02-29', 'Spring' => '2010-03-02', 'Late' => '2010-12-31'] as $name => $birth) {
            $person = Person::factory()->create(['first_name' => $name, 'last_name' => 'Fir', 'birth_date' => $birth]);
            if ($name !== 'Leap') {
                GroupMembers::join($group, $person->id, 'manual');
            }
        }
        $id = $this->dashboards()->add('personal', 'birthdays')['id'];
        $see = fn () => Livewire::test(DashboardBlock::class, ['block' => $id]);
        $see()->assertSeeInOrder(['Leap Fir', 'Su 28/02/2027', 'Spring Fir', 'Tu 02/03/2027'])->assertDontSee('Late Fir');
        $this->dashboards()->configure('personal', $id, ['group' => $group->id, 'limit' => 5]);
        $see()->assertSee('Spring Fir')->assertDontSee('Leap Fir');
        $this->travelTo('2026-12-30 12:00');
        $this->dashboards()->configure('personal', $id, ['days' => 70]);
        $see()->assertSeeInOrder(['Late Fir', 'turns 16', 'Leap Fir', 'turns 15', 'Spring Fir', 'turns 17']);
        $this->dashboards()->configure('personal', $id, ['days' => 70, 'limit' => 1]);
        $see()->assertSee('Late Fir')->assertDontSee('Leap Fir');
        $this->dashboards()->configure('personal', $id, ['group' => $group->id]);
        $group->delete();
        $see()->assertSee('The group no longer exists.');
    }

    public function test_the_counter_counts_members_everybody_or_a_group_with_its_subgroups(): void
    {
        $type = MembershipType::query()->firstOrFail();
        $team = Group::query()->create(['name' => 'Team', 'kind' => 'manual']);
        $kitchen = Group::query()->create(['name' => 'Kitchen', 'kind' => 'manual', 'parent_id' => $team->id]);
        foreach ([[$team, '2020-01-01', null], [$kitchen, '2020-01-01', '2021-12-31'], [$kitchen, '2028-01-01', null]] as [$group, $from, $to]) {
            $person = Person::factory()->create();
            $person->memberships()->create(['membership_type_id' => $type->id, 'starts_on' => $from, 'ends_on' => $to]);
            GroupMembers::join($group, $person->id, 'manual');
        }
        $id = $this->dashboards()->add('personal', 'counter')['id'];
        $count = function (array $settings, int $count) use ($id): void {
            $this->dashboards()->configure('personal', $id, $settings);
            Livewire::test(DashboardBlock::class, ['block' => $id])->assertSeeHtml('data-count>'.$count.'<');
        };
        $count([], 1);
        $count(['count' => 'people'], 4);
        $count(['count' => 'group', 'group' => $team->id], 3);
        $count(['count' => 'group', 'group' => $team->id, 'subgroups' => false], 1);
        $this->assertSame('Team', BlockTypes::heading($this->dashboards()->find('personal', $id) ?? $this->fail()));
    }

    public function test_open_invoices_new_registrations_and_the_next_event(): void
    {
        $payer = $this->guest('Mia', '2016-05-05', $this->event);
        Invoice::query()->forceCreate(['type' => 'invoice', 'status' => 'issued', 'number' => 'R1', 'payer_id' => $payer->id, 'payer_name' => 'Mia Ash', 'issued_on' => '2027-02-01', 'due_on' => '2027-04-01', 'total_cents' => 12000, 'paid_cents' => 0, 'currency' => 'EUR']);
        Livewire::test(DashboardBlock::class, ['block' => 'finance'])->assertSee('Open')->assertSee('1 (120,00');
        Livewire::test(DashboardBlock::class, ['block' => 'events'])->assertSee('Camp 2027')->assertSee('Mia Ash');
        $id = $this->dashboards()->add('personal', 'registrations')['id'];
        Livewire::test(DashboardBlock::class, ['block' => $id])->assertSee('Mia Ash')->assertSee('1 registration in the last 7 days');
    }

    public function test_only_administrators_change_the_general_area_and_nobody_a_personal_one_of_somebody_else(): void
    {
        $note = $this->dashboards()->add('personal', 'notes')['id'];
        $this->dashboards()->configure('personal', $note, ['text' => 'Only mine']);
        $text = $this->dashboards()->add('general', 'text')['id'];
        $todo = $this->dashboards()->add('general', 'todo')['id'];
        $this->dashboards()->configure('general', $todo, ['items' => [['id' => 'a', 'text' => 'Order tents']]]);

        $board = $this->person('board');
        $this->actingAs($board);
        $page = Livewire::test(Dashboard::class)->call('$refresh')->callAction('arrange')->assertSee('Only administrators change this area.')->assertDontSee('Only mine');
        $page->call('removeBlock', 'general', $text)->assertForbidden();
        foreach ([fn () => $this->dashboards()->add('general', 'text'), fn () => $this->dashboards()->remove('general', $text), fn () => $this->dashboards()->arrange('general', []),
            fn () => $this->dashboards()->reset('general'), fn () => $this->dashboards()->configure('general', $text, []), fn () => $this->dashboards()->replace('general', []), fn () => $this->dashboards()->add('elsewhere', 'text')] as $change) {
            $this->assertThrows($change, AuthorizationException::class);
        }
        Livewire::test(DashboardBlock::class, ['area' => 'general', 'block' => $todo])->assertSee('Order tents')->assertDontSee('New to-do')->call('tick', 'a', true)->assertForbidden();
        // The id of a block of somebody else finds nothing, for administrators as for everybody.
        Livewire::test(DashboardBlock::class, ['block' => $note])->assertDontSee('Only mine')->call('saveNote', 'x', Dashboards::version(''))->assertReturned(['gone' => true]);
        $this->actingAs($this->person('administrator'));
        Livewire::test(DashboardBlock::class, ['block' => $note])->assertDontSee('Only mine');
        $this->get('/admin')->assertOk()->assertDontSee('Only mine');
        $this->assertStringNotContainsString('Only mine', (string) json_encode(AuditEvent::query()->get()));
        $this->assertSame(0, AuditEvent::query()->where('action', 'settings.dashboard_changed')->where('actor_id', $board->id)->count());
        $this->assertGreaterThan(0, AuditEvent::query()->where('action', 'settings.dashboard_changed')->count());

        // Who has no role for the admin interface has no dashboard at all.
        $this->actingAs(self::loginAddress(Person::factory()->create()->id, 'nobody@example.org'));
        $this->assertThrows(fn () => $this->dashboards()->blocks('personal'), AuthorizationException::class);
    }

    public function test_blocks_are_added_moved_set_and_removed_and_undo_takes_it_back(): void
    {
        $page = Livewire::test(Dashboard::class)->assertDontSeeHtml('kasmin-grip')->callAction('arrange')->assertSee('General area')->assertSeeHtml('kasmin-grip');
        $undo = function () use ($page): void {
            $token = array_key_last((array) session('kasmin.undo'));
            $page->dispatch('kasmin-undo', token: (string) $token);
        };
        $page->mountAction('addBlock', ['area' => 'personal'])->assertMountedActionModalSee('A slip of paper: type, and it is saved.')->call('addBlock', 'personal', 'notes')->assertNotified('Block added and saved');
        $this->assertContains('notes', $this->types('personal'));
        $undo();
        $this->assertNotContains('notes', $this->types('personal'));
        $this->assertNull(Undo::take(Dashboard::class, 'made-up'));

        // Places come from the browser: out of the grid, unknown or no numbers at all, nothing of it breaks the page.
        $page->call('arrangeBlocks', 'personal', [['id' => 'finance', 'x' => 99, 'y' => -5, 'w' => 1, 'h' => 5000, 'fit' => false], ['id' => 'events', 'x' => 'a', 'w' => null], ['id' => 'nothing', 'x' => 1], 'text'])->assertNotified('Saved');
        $finance = $this->dashboards()->find('personal', 'finance');
        $this->assertSame([Grid::COLUMNS - Grid::MIN_WIDTH, Grid::MIN_WIDTH, Grid::MAX_HEIGHT, false], [$finance?->x, $finance?->w, $finance?->h, $finance?->fit]);
        $undo();
        $this->assertSame(0, DashboardLayout::query()->count(), 'back to the standard: nothing is stored');

        $page->call('addBlock', 'personal', 'text')->assertActionMounted('configureBlock');
        $text = collect($this->dashboards()->blocks('personal'))->firstWhere('type', 'text');
        $this->assertNotNull($text);
        $page->fillForm(['title' => 'Welcome', 'html' => '<p>Hello <strong>all</strong></p>'])->callMountedAction()->assertHasNoFormErrors()->assertSee('Welcome');
        $this->assertEquals(['title' => 'Welcome', 'html' => '<p>Hello <strong>all</strong></p>'], $this->dashboards()->find('personal', $text->id)?->settings);
        Livewire::test(DashboardBlock::class, ['block' => $text->id])->assertSeeHtml('<strong>all</strong>');
        $page->call('removeBlock', 'personal', $text->id)->assertNotified('Block removed');
        $this->assertNull($this->dashboards()->find('personal', $text->id));
        $undo();
        $this->assertSame('Welcome', $this->dashboards()->find('personal', $text->id)?->title());

        $page->callAction('resetArea', arguments: ['area' => 'personal']);
        $this->assertSame(['tasks', 'events', 'finance', 'automations', 'forms'], $this->types('personal'));
    }

    public function test_links_and_groups_are_chosen_in_the_dialog(): void
    {
        $page = Livewire::test(Dashboard::class)->callAction('arrange');
        $page->call('addBlock', 'general', 'links')->assertActionMounted('configureBlock')
            ->fillForm(['items' => [['label' => 'Bad', 'url' => 'javascript:alert(1)']]])->callMountedAction()->assertHasFormErrors(['items.0.url']);
        $page->fillForm(['items' => [['label' => 'People', 'url' => '/admin/people'], ['label' => 'Website', 'url' => 'https://example.org/a?b=c']]])->callMountedAction()->assertHasNoFormErrors();
        $links = $this->dashboards()->blocks('general')[0];
        $this->assertEquals([['label' => 'People', 'url' => '/admin/people'], ['label' => 'Website', 'url' => 'https://example.org/a?b=c']], $links->items());
        Livewire::test(DashboardBlock::class, ['area' => 'general', 'block' => $links->id])->assertSeeHtml('href="/admin/people"')->assertSeeHtml('target="_blank" rel="noopener noreferrer"');

        $group = Group::query()->create(['name' => 'Choir', 'kind' => 'manual']);
        $counter = $this->dashboards()->add('general', 'counter')['id'];
        $page->mountAction('configureBlock', ['area' => 'general', 'id' => $counter])->fillForm(['count' => 'group'])->callMountedAction()->assertHasFormErrors(['group' => 'required']);
        $page->fillForm(['count' => 'group', 'group' => $group->id])->callMountedAction()->assertHasNoFormErrors();
        $this->assertEquals(['count' => 'group', 'group' => $group->id, 'subgroups' => true], $this->dashboards()->find('general', $counter)?->settings);
        $page->mountAction('configureBlock', ['area' => 'general', 'id' => $counter])->fillForm(['count' => 'people'])->callMountedAction()->assertHasNoFormErrors();
        $this->assertArrayNotHasKey('group', $this->dashboards()->find('general', $counter)->settings ?? []);
    }

    public function test_to_dos_and_notes_are_changed_in_their_block(): void
    {
        $todo = $this->dashboards()->add('personal', 'todo')['id'];
        $items = fn (): array => array_map(fn (array $item): array => [$item['text'], $item['done']], $this->dashboards()->find('personal', $todo)?->items() ?? []);
        $block = Livewire::test(DashboardBlock::class, ['block' => $todo])->set('newTodo', '  Order tents ')->call('addTodo')->assertSet('newTodo', '')->assertSee('Order tents')
            ->set('newTodo', ' ')->call('addTodo')->set('newTodo', '<b>Bus</b>')->call('addTodo')->assertSeeHtml('&lt;b&gt;Bus&lt;/b&gt;');
        $this->assertSame([['Order tents', false], ['<b>Bus</b>', false]], $items());
        $id = data_get($this->dashboards()->find('personal', $todo)?->items(), '0.id');
        $block->call('tick', $id, true)->assertSee('Remove 1 done to-do')->call('removeDone', [$id]);
        $this->assertSame([['<b>Bus</b>', false]], $items());
        $block->dispatch('kasmin-undo', token: (string) array_key_last((array) session('kasmin.undo')));
        $this->assertSame([['Order tents', true], ['<b>Bus</b>', false]], $items());
        $block->set('newTodo', str_repeat('x', 201))->call('addTodo')->assertNotified('Not changed');
        $this->assertCount(2, $items());

        $note = $this->dashboards()->add('personal', 'notes')['id'];
        Livewire::test(DashboardBlock::class, ['block' => $note])->call('saveNote', "Key at Anna's", Dashboards::version(''));
        Livewire::test(DashboardBlock::class, ['block' => $note])->assertSee("Key at Anna's")->call('saveNote', str_repeat('x', 5001), Dashboards::version("Key at Anna's"))->assertNotified('Not changed');
        $this->assertSame("Key at Anna's", $this->dashboards()->find('personal', $note)?->text('text'));
    }

    public function test_a_note_changed_elsewhere_is_never_overwritten_without_a_word(): void
    {
        $id = $this->dashboards()->add('general', 'notes')['id'];
        $note = fn (): string => $this->dashboards()->find('general', $id)?->text('text') ?? '';
        $mine = Livewire::test(DashboardBlock::class, ['area' => 'general', 'block' => $id]);
        $empty = Dashboards::version('');
        // Another administrator writes first.
        $this->actingAs($this->person('administrator'));
        Livewire::test(DashboardBlock::class, ['area' => 'general', 'block' => $id])->call('saveNote', 'Key at Anna', $empty)->assertReturned(['seen' => Dashboards::version('Key at Anna')]);
        $this->actingAs($this->admin);
        $mine->call('saveNote', 'Key at Ben', $empty)->assertReturned(['newer' => 'Key at Anna', 'seen' => Dashboards::version('Key at Anna')]);
        $this->assertSame('Key at Anna', $note(), 'nothing is stored');
        // The person has seen the newer text and decides for its own; the same text twice is no conflict.
        $mine->call('saveNote', 'Key at Ben', Dashboards::version('Key at Anna'))->assertReturned(['seen' => Dashboards::version('Key at Ben')]);
        $mine->call('saveNote', 'Key at Ben ', $empty)->assertReturned(['seen' => Dashboards::version('Key at Ben')]);
        $this->assertSame('Key at Ben', $note());
        // A new title meanwhile is no other note, and it stays.
        $this->dashboards()->configure('general', $id, ['title' => 'Keys']);
        $mine->call('saveNote', 'Key at Eva', Dashboards::version('Key at Ben'))->assertReturned(['seen' => Dashboards::version('Key at Eva')]);
        $this->assertSame(['Keys', 'Key at Eva'], [$this->dashboards()->find('general', $id)?->title(), $note()]);
        $this->dashboards()->remove('general', $id);
        $mine->call('saveNote', 'Key at Ida', Dashboards::version('Key at Eva'))->assertReturned(['gone' => true]);
        $this->assertSame([], $this->dashboards()->blocks('general'));
    }

    public function test_two_people_with_the_same_dialog_or_list_open_do_not_lose_anything(): void
    {
        $text = $this->dashboards()->add('general', 'text')['id'];
        $page = Livewire::test(Dashboard::class)->callAction('arrange')->mountAction('configureBlock', ['area' => 'general', 'id' => $text])->fillForm(['title' => 'Mine', 'html' => '<p>Mine</p>']);
        $this->dashboards()->configure('general', $text, ['title' => 'Theirs']);
        $page->callMountedAction()->assertNotified('Not changed')->assertActionMounted('configureBlock');
        $this->assertSame('Theirs', $this->dashboards()->find('general', $text)?->title());
        $page->callMountedAction()->assertHasNoFormErrors();
        $this->assertSame('Mine', $this->dashboards()->find('general', $text)?->title(), 'saving once more is a decision');

        // A tick between opening and saving the dialog of the list stays, and "Remove done" takes only what the page showed as done.
        $todo = $this->dashboards()->add('general', 'todo')['id'];
        $write = fn (array $items): array => $this->dashboards()->update('general', $todo, fn (Block $block): array => BlockTypes::settings('todo', ['items' => $items] + $block->settings));
        $write([['id' => 'a', 'text' => 'A', 'done' => true], ['id' => 'b', 'text' => 'B']]);
        $list = Livewire::test(DashboardBlock::class, ['area' => 'general', 'block' => $todo])->assertSee('Remove 1 done to-do');
        $page->mountAction('configureBlock', ['area' => 'general', 'id' => $todo])->fillForm(['title' => 'Camp']);
        $write([['id' => 'a', 'text' => 'A', 'done' => true], ['id' => 'b', 'text' => 'B', 'done' => true]]);
        $page->callMountedAction()->assertHasNoFormErrors();
        $list->call('removeDone', ['a']);
        $block = $this->dashboards()->find('general', $todo);
        $this->assertSame('Camp', $block?->title());
        $this->assertSame([['id' => 'b', 'text' => 'B', 'done' => true]], $block->items());
    }

    public function test_undo_takes_back_its_own_change_and_nothing_that_came_after(): void
    {
        $d = $this->dashboards();
        $todo = $d->add('general', 'todo')['id'];
        $set = fn (array $items): array => $d->update('general', $todo, fn (Block $block): array => BlockTypes::settings('todo', ['items' => $items] + $block->settings));
        [$a, $b, $c] = [['id' => 'a', 'text' => 'A', 'done' => true], ['id' => 'b', 'text' => 'B', 'done' => false], ['id' => 'c', 'text' => 'C', 'done' => false]];
        $set([$a, $b]);
        $undo = $set([$b]);
        $set([['done' => true] + $b, $c]);
        $this->assertTrue($d->restore($undo));
        $this->assertSame([$a, ['id' => 'b', 'text' => 'B', 'done' => true], $c], $d->find('general', $todo)?->items());
        $this->assertFalse($d->restore($undo), 'nothing left to take back');

        // A title is taken back; the arrangement somebody made since stays, and so does a newer title.
        $text = $d->add('general', 'text')['id'];
        $undo = $d->configure('general', $text, ['title' => 'First']);
        $d->arrange('general', [['id' => $text, 'x' => 3, 'y' => 0, 'w' => 9, 'h' => 9, 'fit' => false], ['id' => $todo, 'x' => 0, 'y' => 20]]);
        $places = fn (): array => array_map(fn (Block $block): array => ['id' => $block->id] + $block->place(), $d->blocks('general'));
        $arranged = $places();
        $this->assertTrue($d->restore($undo));
        $this->assertSame($arranged, $places());
        $this->assertNull($d->find('general', $text)?->title());
        $undo = $d->configure('general', $text, ['title' => 'Second', 'html' => '<p>x</p>']);
        $d->configure('general', $text, ['title' => 'Third', 'html' => '<p>x</p>']);
        $this->assertTrue($d->restore($undo));
        $this->assertSame(['title' => 'Third'], $d->find('general', $text)?->settings);

        // A move is taken back only where the block still stands where it was moved to.
        $undo = $d->arrange('general', [['id' => $text, 'x' => 0, 'w' => 6]]);
        $d->arrange('general', [['id' => $text, 'x' => 5, 'w' => 7]]);
        $this->assertFalse($d->restore($undo));
        $this->assertSame(5, $d->find('general', $text)?->x);

        // A block removed since does not come back with its settings, one removed by the change itself does.
        $undo = $d->configure('general', $text, ['title' => 'Fourth']);
        $removed = $d->remove('general', $text);
        $this->assertFalse($d->restore($undo));
        $this->assertNull($d->find('general', $text));
        $this->assertTrue($d->restore($removed));
        $this->assertSame('Fourth', $d->find('general', $text)?->title());

        // An added block somebody has filled since stays; what is there once at most does not come back beside a new one.
        ['id' => $new, 'undo' => $undo] = $d->add('general', 'text');
        $d->configure('general', $new, ['title' => 'Filled']);
        $this->assertFalse($d->restore($undo));
        $news = $d->add('general', 'news')['id'];
        $undo = $d->remove('general', $news);
        $d->add('general', 'news');
        $this->assertFalse($d->restore($undo));
        $this->assertCount(1, array_filter($this->types('general'), fn (string $type): bool => $type === 'news'));
    }

    public function test_only_changes_of_the_blocks_are_in_the_audit_log_not_every_tick_and_word(): void
    {
        $count = fn (): int => AuditEvent::query()->where('action', 'settings.dashboard_changed')->count();
        $note = $this->dashboards()->add('general', 'notes')['id'];
        $todo = $this->dashboards()->add('general', 'todo')['id'];
        $this->assertSame(2, $count());
        Livewire::test(DashboardBlock::class, ['area' => 'general', 'block' => $note])->call('saveNote', 'a', Dashboards::version(''))->call('saveNote', 'ab', Dashboards::version('a'));
        $list = Livewire::test(DashboardBlock::class, ['area' => 'general', 'block' => $todo])->set('newTodo', 'A')->call('addTodo');
        $id = data_get($this->dashboards()->find('general', $todo)?->items(), '0.id');
        $list->call('tick', $id, true)->call('removeDone', [$id])->dispatch('kasmin-undo', token: (string) array_key_last((array) session('kasmin.undo')));
        $this->assertCount(1, $this->dashboards()->find('general', $todo)?->items() ?? []);
        $this->dashboards()->arrange('general', [['id' => $note, 'x' => 5]]);
        $this->assertSame(2, $count());
        $this->dashboards()->configure('general', $note, ['title' => 'Keys']);
        $this->dashboards()->remove('general', $note);
        $this->dashboards()->replace('general', [['type' => 'text']]);
        $this->dashboards()->reset('general');
        $this->assertSame(6, $count());
    }

    public function test_a_group_the_person_may_no_longer_choose_is_neither_named_nor_in_the_way(): void
    {
        $this->guest('Mia', '2016-03-05', $this->event);
        $group = Group::query()->create(['name' => 'Choir', 'kind' => 'manual']);
        $leader = $this->person('treasurer');
        $this->actingAs($leader);
        $birthdays = $this->dashboards()->add('personal', 'birthdays')['id'];
        $counter = $this->dashboards()->add('personal', 'counter')['id'];
        $this->dashboards()->configure('personal', $birthdays, ['group' => $group->id, 'days' => 20]);
        $this->dashboards()->configure('personal', $counter, ['count' => 'group', 'group' => $group->id]);
        $this->get('/admin')->assertOk()->assertSee('Choir');

        auth()->forgetUser();
        $leader->roleAssignments()->delete();
        $leader->roleAssignments()->create(['role_id' => Role::query()->where('key', 'leader')->value('id'), 'event_id' => $this->event->id]);
        $this->actingAs($leader->fresh() ?? $leader);
        $this->get('/admin')->assertOk()->assertDontSee('Choir');
        Livewire::test(DashboardBlock::class, ['block' => $birthdays])->assertSee('Mia Ash');
        $page = Livewire::test(Dashboard::class)->callAction('arrange')->assertDontSee('Choir');
        foreach ([$birthdays => ['title' => 'Cake', 'days' => 20], $counter => ['title' => 'Count', 'count' => 'people', 'subgroups' => true]] as $id => $settings) {
            $page->mountAction('configureBlock', ['area' => 'personal', 'id' => $id])->fillForm(['title' => $settings['title']])->callMountedAction()->assertHasNoFormErrors();
            $stored = $this->dashboards()->find('personal', $id)->settings ?? [];
            $this->assertSame($settings['title'], $stored['title'] ?? null);
            $this->assertArrayNotHasKey('group', $stored);
        }
        // Also in the general area the name of a group is only for who may see the groups.
        $this->actingAs($this->admin);
        $general = $this->dashboards()->add('general', 'counter')['id'];
        $this->dashboards()->configure('general', $general, ['count' => 'group', 'group' => $group->id]);
        $this->get('/admin')->assertSee('Choir');
        $this->actingAs($leader->fresh() ?? $leader)->get('/admin')->assertOk()->assertSeeHtml('data-type="counter"')->assertDontSee('Choir');

        // A group that was deleted is no obstacle for the title either.
        $this->actingAs($this->admin);
        $own = $this->dashboards()->add('personal', 'birthdays')['id'];
        $this->dashboards()->configure('personal', $own, ['group' => $group->id]);
        $group->delete();
        Livewire::test(Dashboard::class)->callAction('arrange')->mountAction('configureBlock', ['area' => 'personal', 'id' => $own])->fillForm(['title' => 'Cake'])->callMountedAction()->assertHasNoFormErrors();
        $this->assertSame(['title' => 'Cake'], $this->dashboards()->find('personal', $own)?->settings);
    }

    public function test_a_broken_block_never_takes_the_dashboard_down(): void
    {
        $place = ['x' => 0, 'y' => 0, 'w' => 6, 'h' => 4, 'fit' => true];
        $rows = [
            ['id' => 'l', 'type' => 'links', 'settings' => ['items' => [['label' => 'No address'], ['label' => 'Bad', 'url' => 'javascript:alert(1)'], 'text', null, ['label' => 'Good', 'url' => '/admin/people']]]] + $place,
            ['id' => 't', 'type' => 'todo', 'settings' => ['items' => [['text' => 'No id'], ['id' => "a'b", 'text' => 'Bad id'], ['id' => 'ok', 'text' => 'Fine'], ['id' => 'ok', 'text' => 'Twice'], ['id' => 'x', 'text' => ['a']]]]] + $place,
            ['id' => 'b', 'type' => 'birthdays', 'settings' => ['days' => 999999999, 'limit' => -5, 'group' => 'x']] + $place,
            ['id' => 'c', 'type' => 'counter', 'settings' => ['count' => ['x'], 'title' => 5]] + $place,
            ['id' => 'n', 'type' => 'news', 'settings' => 'text', 'x' => 99, 'y' => -1, 'w' => 0, 'h' => 'a'], ['id' => 'n', 'type' => 'notes'] + $place, ['id' => "o'", 'type' => 'notes'] + $place, ['type' => 'notes'], 'text', null,
        ];
        DashboardLayout::query()->create(['person_id' => null, 'blocks' => $rows]);
        $this->assertCount(5, $this->dashboards()->blocks('general'));
        $this->get('/admin')->assertOk()->assertSee('Good')->assertSee('Fine')->assertDontSee('No address')->assertDontSeeHtml('javascript:alert')->assertDontSee('No id')->assertDontSee('Twice');
        foreach (['l', 't', 'b', 'c', 'n'] as $id) {
            Livewire::test(DashboardBlock::class, ['area' => 'general', 'block' => $id])->assertOk()->assertDontSeeHtml('data-block-broken');
        }
        Livewire::test(Dashboard::class)->callAction('arrange')->assertOk()->mountAction('configureBlock', ['area' => 'general', 'id' => 'l'])->assertOk();
        DashboardLayout::query()->toBase()->update(['blocks' => 'null']);
        $this->get('/admin')->assertOk();

        // Whatever fails in a block, a sentence stands there and the error is in the log.
        Exceptions::fake();
        app()->bind(DashboardData::class, fn () => throw new RuntimeException('broken'));
        $this->get('/admin')->assertOk()->assertSee('This block cannot be shown right now.')->assertSee('To do today');
        Exceptions::assertReported(RuntimeException::class);
    }

    public function test_a_text_is_made_safe_on_the_server(): void
    {
        $id = $this->dashboards()->add('general', 'text')['id'];
        $this->dashboards()->configure('general', $id, ['html' => '<h1>Hi</h1><p onclick="x()">A <a href="javascript:alert(1)">bad</a> <a href="https://example.org" style="x">good</a></p><img src="https://spy.example/x.png"><script>alert(1)</script><iframe src="https://x.example"></iframe>']);
        $html = $this->dashboards()->find('general', $id)?->text('html') ?? '';
        foreach (['script', 'alert', 'onclick', 'img', 'iframe', 'style', '<h1'] as $gone) {
            $this->assertStringNotContainsString($gone, $html);
        }
        $this->assertStringContainsString('Hi', $html);
        $this->assertStringContainsString('href="https://example.org"', $html);
        // Also what came into the database another way.
        DashboardLayout::query()->update(['blocks' => json_encode([['id' => $id, 'type' => 'text', 'x' => 0, 'y' => 0, 'w' => 6, 'h' => 4, 'fit' => true, 'settings' => ['html' => '<p>ok<img src=x onerror=alert(1)></p>']], ['id' => 'old', 'type' => 'gone']])]);
        Livewire::test(DashboardBlock::class, ['area' => 'general', 'block' => $id])->assertSee('ok')->assertDontSeeHtml('onerror');
        $this->get('/admin')->assertOk();
    }

    /** @return array<string, array{string, array<string, mixed>}> */
    public static function refused(): array
    {
        return [
            'long title' => ['tasks', ['title' => str_repeat('x', 101)]], 'long text' => ['text', ['html' => str_repeat('x', 20001)]], 'long note' => ['notes', ['text' => str_repeat('x', 5001)]],
            'too many to-dos' => ['todo', ['items' => array_fill(0, 51, ['text' => 'x'])]], 'too many links' => ['links', ['items' => array_fill(0, 21, ['label' => 'x', 'url' => '/x'])]],
            'address of another server as page' => ['links', ['items' => [['label' => 'x', 'url' => '//evil.example']]]], 'data address' => ['links', ['items' => [['label' => 'x', 'url' => 'data:text/html,x']]]],
            'days' => ['birthdays', ['days' => 400]], 'entries' => ['registrations', ['limit' => 51]], 'unknown group' => ['birthdays', ['group' => 999999]], 'group missing' => ['counter', ['count' => 'group']], 'versions' => ['news', ['limit' => 11]],
        ];
    }

    /** @param  array<string, mixed>  $settings */
    #[DataProvider('refused')]
    public function test_settings_have_limits(string $type, array $settings): void
    {
        $this->expectException(ValidationException::class);
        BlockTypes::settings($type, $settings);
    }

    public function test_an_area_has_limits(): void
    {
        for ($i = 0; $i < Dashboards::MAX_BLOCKS; $i++) {
            $this->dashboards()->add('general', 'notes');
        }
        $this->assertThrows(fn () => $this->dashboards()->add('general', 'notes'), ValidationException::class);
        Livewire::test(Dashboard::class)->call('addBlock', 'general', 'notes')->assertNotified('Not changed');
        $this->assertThrows(fn () => $this->dashboards()->add('personal', 'tasks'), ValidationException::class);
        $this->assertCount(Dashboards::MAX_BLOCKS, $this->dashboards()->blocks('general'));
        $blocks = $this->dashboards()->blocks('general');
        foreach ($blocks as $i => $a) {
            foreach (array_slice($blocks, $i + 1) as $b) {
                $this->assertFalse($a->x < $b->x + $b->w && $b->x < $a->x + $a->w && $a->y < $b->y + $b->h && $b->y < $a->y + $a->h, 'no two overlap');
            }
        }
    }

    public function test_what_the_general_area_shows_is_not_loaded_a_second_time(): void
    {
        $this->assertContains('tasks', $this->types('personal'));
        $this->dashboards()->add('general', 'tasks');
        $this->assertNotContains('tasks', $this->types('personal'));
        $this->assertSame(1, substr_count((string) $this->get('/admin')->getContent(), 'data-type="tasks"'));
        Livewire::test(Dashboard::class)->callAction('arrange')->assertSee('This block is in the general area already and appears only there.');
    }

    public function test_the_notices_stand_in_their_block_or_at_the_top(): void
    {
        app(SystemNotifications::class)->raise('cron_missing', 'danger', ['en' => 'Cron job not configured', 'de' => 'x'], ['en' => 'No cron job.', 'de' => 'x']);
        $count = fn (): int => substr_count((string) $this->get('/admin')->assertOk()->getContent(), 'data-system-notification="cron_missing"');
        $this->assertSame(1, $count());
        $id = $this->dashboards()->add('personal', 'system')['id'];
        $this->assertSame(1, $count());
        Livewire::test(DashboardBlock::class, ['block' => $id])->assertSeeHtml('data-system-notification="cron_missing"');
        Livewire::test(SystemNotificationsPopup::class, ['dashboard' => true])->assertDontSee('No open notices.');
    }

    public function test_the_news_come_from_the_installed_changelog_without_asking_anybody(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        if (preg_match('/^## \[(\d+\.\d+\.\d+)\] - (\d{4}-\d\d\-\d\d)$/m', (string) file_get_contents(base_path('CHANGELOG.md')), $newest) !== 1) {
            $this->fail('The changelog names no release.');
        }
        [, $version, $date] = $newest;
        $id = $this->dashboards()->add('personal', 'news')['id'];
        Livewire::test(DashboardBlock::class, ['block' => $id])->assertSee('Kasmin '.$version)->assertSeeHtml('/blob/main/CHANGELOG.md#'.str_replace('.', '', $version).'---'.$date)->assertDontSee('is out');
        DB::table('system_meta')->updateOrInsert(['key' => Releases::LIST], ['value' => json_encode([['tag' => 'v99.0.0', 'version' => '99.0.0', 'url' => 'https://example.org', 'zip' => null, 'sha256' => null, 'minisig' => null, 'requirements' => null, 'published_at' => null]])]);
        app()->forgetInstance(Releases::class);
        Livewire::test(DashboardBlock::class, ['block' => $id])->assertSee('Kasmin 99.0.0 is out');
        Http::assertNothingSent();
    }

    public function test_the_personal_area_is_in_the_copy_of_the_own_data_only_and_goes_with_the_person(): void
    {
        $board = $this->person('board');
        $this->actingAs($board);
        $id = $this->dashboards()->add('personal', 'notes')['id'];
        $this->dashboards()->configure('personal', $id, ['text' => 'Call Anna']);
        $export = fn (): string => (string) json_encode(app(DataExport::class)->for($board));
        $this->assertStringContainsString('Call Anna', $export());
        $this->actingAs($this->admin);
        $this->assertStringNotContainsString('Call Anna', $export());
        $this->assertStringContainsString('Only the person itself sees the personal area', $export());
        $this->assertSame([], app(DataExport::class)->for($this->admin)['dashboard']);

        $board->roleAssignments()->delete();
        $this->assertSame(1, app(Privacy::class)->plan($board)['delete']['dashboard']);
        app(Privacy::class)->anonymise($board, 'test');
        $this->assertSame(0, DashboardLayout::query()->where('person_id', $board->id)->count());

        $treasurer = $this->person('treasurer');
        $this->actingAs($treasurer);
        $this->dashboards()->add('personal', 'notes');
        auth()->forgetUser();
        $treasurer->roleAssignments()->delete();
        $treasurer->delete();
        $this->assertSame(0, DashboardLayout::query()->count());
    }

    public function test_rest_and_mcp_read_and_set_both_areas(): void
    {
        $other = $this->person('administrator');
        $this->actingAs($other);
        $this->dashboards()->add('personal', 'notes');
        auth()->forgetUser();
        $url = '/api/v1/dashboard/layout';
        $this->withToken($this->token(['events:read']))->getJson($url)->assertForbidden();
        $this->withToken($this->token(['people:read']))->getJson($url)->assertOk()->assertJsonPath('data.general.blocks', [])->assertJsonPath('data.general.standard', true)
            ->assertJsonPath('data.personal', null)->assertJsonCount(count(BlockTypes::ALL), 'types');
        $this->withToken($this->token(['people:read', 'notes:read']))->getJson($url)->assertOk()->assertJsonPath('data.personal.standard', true)->assertJsonPath('data.personal.blocks.0.type', 'tasks');

        // The private area has a right of its own, that of people is not enough.
        $this->withToken($this->token(['people:write']))->putJson($url.'/personal', ['blocks' => []])->assertForbidden();
        $write = $this->token(['notes:write']);
        $this->withToken($write)->putJson($url.'/general', ['blocks' => []])->assertForbidden();
        $this->withToken($this->token(['settings:write']))->putJson($url.'/personal', ['blocks' => []])->assertForbidden();
        $this->withToken($write)->putJson($url.'/elsewhere', ['blocks' => []])->assertNotFound();
        $this->withToken($write)->putJson($url.'/personal', [])->assertUnprocessable()->assertJsonValidationErrors('blocks');
        $this->withToken($write)->putJson($url.'/personal', ['blocks' => [['type' => 'magic'], ['type' => 'text', 'w' => 2]]])->assertUnprocessable()->assertJsonValidationErrors(['blocks.0.type', 'blocks.1.w']);
        $this->withToken($write)->putJson($url.'/personal', ['blocks' => [['type' => 'news'], ['type' => 'links', 'settings' => ['items' => [['label' => 'x', 'url' => 'javascript:x']]]]]])->assertUnprocessable()->assertJsonValidationErrors('blocks.1.settings.items.0.url');
        $this->withToken($write)->putJson($url.'/personal', ['blocks' => [['type' => 'tasks'], ['type' => 'tasks']]])->assertUnprocessable();
        // A rule about another field of the same block, in any place of the list.
        $this->withToken($write)->putJson($url.'/personal', ['blocks' => [['type' => 'counter', 'settings' => ['count' => 'people']], ['type' => 'notes'], ['type' => 'counter', 'settings' => ['count' => 'group']]]])
            ->assertUnprocessable()->assertJsonValidationErrors('blocks.2.settings.group')->assertJsonMissingValidationErrors('blocks.0.settings.group');
        $this->withToken($write)->putJson($url.'/personal', ['blocks' => [['type' => 'notes'], ['type' => 'todo', 'settings' => ['items' => [['id' => 'a', 'text' => 'x'], ['id' => 'a', 'text' => 'y']]]]]])->assertUnprocessable()->assertJsonValidationErrors('blocks.1.settings.items.0.id');
        $this->withToken($write)->putJson($url.'/personal', ['blocks' => array_fill(0, 21, ['type' => 'notes'])])->assertUnprocessable();

        $blocks = $this->withToken($write)->putJson($url.'/personal', ['blocks' => [['type' => 'notes', 'w' => 6, 'settings' => ['text' => 'Mine']], ['type' => 'todo', 'w' => 6, 'h' => 8, 'settings' => ['items' => [['text' => 'Tents', 'done' => true]]]]]])
            ->assertOk()->assertJsonPath('data.blocks.1.x', 6)->assertJsonPath('data.blocks.1.fit', false)->assertJsonPath('data.blocks.0.fit', true)->assertJsonPath('data.blocks.1.settings.items.0.done', true)->json('data.blocks');
        $this->withToken($write)->putJson($url.'/personal', ['blocks' => [['id' => data_get($blocks, '0.id'), 'type' => 'notes', 'x' => 3]]])->assertOk()->assertJsonCount(1, 'data.blocks')->assertJsonPath('data.blocks.0.settings.text', 'Mine')->assertJsonPath('data.blocks.0.x', 3);

        $mcp = fn (string $token, string $tool, array $arguments = []) => $this->withToken($token)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => (object) $arguments]]);
        Settings::set('ai_processing', 'all');
        $general = $this->token(['settings:write', 'people:read'], true);
        $mcp($general, 'update_dashboard_layout', ['area' => 'general', 'blocks' => [['type' => 'text', 'settings' => ['html' => '<p>Welcome</p>']]]])->assertJsonPath('result.isError', false);
        $mcp($general, 'update_dashboard_layout', ['area' => 'personal', 'blocks' => []])->assertJsonPath('result.isError', true);
        $mcp($general, 'get_dashboard_layout')->assertJsonPath('result.isError', false)->assertSee('Welcome')->assertDontSee('Mine');
        $mcp($this->token(['people:read', 'notes:read'], true), 'get_dashboard_layout')->assertJsonPath('result.isError', false)->assertSee('Mine');
        $this->withToken($write)->putJson($url.'/personal', ['standard' => true])->assertOk()->assertJsonPath('data.standard', true)->assertJsonCount(5, 'data.blocks');
        $this->assertSame(1, DashboardLayout::query()->where('person_id', $other->id)->count(), 'the area of somebody else is untouched');
    }

    public function test_the_page_asks_for_the_layout_once_and_moving_asks_for_no_figures(): void
    {
        $queries = function (callable $work): array {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $work();
            DB::disableQueryLog();

            return array_column(DB::getQueryLog(), 'query');
        };
        foreach (['birthdays', 'counter', 'registrations', 'calendar'] as $type) {
            $this->dashboards()->add('personal', $type);
        }
        $this->get('/admin')->assertOk();
        $page = $queries(fn () => $this->get('/admin')->assertOk());
        $this->assertCount(1, array_filter($page, fn (string $query): bool => str_contains($query, 'dashboard_layouts')));
        // The figures of "finance", "forms", "birthdays" and others come after the page.
        $this->assertCount(0, array_filter($page, fn (string $query): bool => str_contains($query, 'automation_runs') && str_contains($query, 'failed')));
        $component = Livewire::test(Dashboard::class)->callAction('arrange');
        $move = $queries(fn () => $component->call('arrangeBlocks', 'personal', [['id' => 'finance', 'x' => 4]]));
        $this->assertCount(0, array_filter($move, fn (string $query): bool => preg_match('/from \W?\w*(participations|invoices|contact_points)\W/', $query) === 1), implode("\n", $move));
    }
}
