<?php

namespace Tests\Feature\Lists;

use App\Filament\Resources\Events\EventResource;
use App\Filament\Resources\Events\Pages\EventListsPage;
use App\Filament\Resources\Events\Pages\ListEvents;
use App\Filament\Widgets\TodoOverview;
use App\Models\AuditEvent;
use App\Models\Event;
use App\Models\Form;
use App\Models\Participation;
use App\Models\Person;
use App\Models\Role;
use App\Support\Forms\Forms;
use App\Support\Install\Defaults;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\AnswersChoices;
use Tests\Support\FindsOwnLists;
use Tests\TestCase;

/**
 * N11 (44): the lists are a tab of the event. Who saw lists before reaches them – from the list of events, by the address of the tab and by its
 * downloads –, also with a role for the own events or for the health data only, and nobody else does.
 */
class ListsOfAnEventTest extends TestCase
{
    use AnswersChoices;
    use FindsOwnLists;
    use RefreshDatabase;

    private Event $mine;

    private Event $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-06-01 12:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->mine = $this->event('My camp');
        $this->other = $this->event('Other camp');
        $sheet = Form::query()->where('key', 'safety_sheet')->with('fields')->firstOrFail();
        foreach ([[$this->mine, 'Ann'], [$this->other, 'Ben']] as [$event, $name]) {
            $child = Person::factory()->create(['first_name' => $name, 'last_name' => 'Ash', 'birth_date' => '2015-08-03']);
            Participation::query()->create(['event_id' => $event->id, 'person_id' => $child->id, 'role_key' => 'child', 'status' => 'registered', 'registered_at' => now()]);
            app(Forms::class)->save($sheet, $child, ['diet' => 'Vegan', 'allergies' => self::yes('Nuts of '.$name), 'intolerances' => 'None', 'medical_needs' => 'None', 'swimmer' => 'Yes'], null);
        }
    }

    private function event(string $title): Event
    {
        $event = Event::query()->create(['title' => $title, 'starts_at' => '2027-08-01 09:00', 'ends_at' => '2027-08-08 16:00', 'status' => 'open']);
        $event->roles()->create(['role_key' => 'child', 'name' => 'Child', 'capacity' => 40]);

        return $event;
    }

    /** @param  array<string, string>|null  $permissions  null: the standard role with this key */
    private function actAs(string $key, ?array $permissions = null, bool $own = false): Person
    {
        auth()->forgetUser(); // roles are assigned by the system here
        $role = $permissions === null ? Role::query()->where('key', $key)->sole()
            : Role::query()->create(['key' => $key, 'name' => $key, 'is_admin' => true, 'scope' => $own ? 'own' : 'all', 'permissions' => $permissions]);
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => $role->id, 'event_id' => $own ? $this->mine->id : null]);
        $user = self::loginAddress($person->id, $key.'@example.org');
        $this->actingAs($user)->withSession(['two_factor_passed' => true]);

        return $user;
    }

    /**
     * Role, its permissions (null: the standard role), only for the own event, what it sees of it: open the event, the normal lists, the confidential ones.
     *
     * @return array<string, array{0: string, 1: array<string, string>|null, 2: bool, 3: bool, 4: bool, 5: bool}>
     */
    public static function roles(): array
    {
        return [
            'administrator' => ['administrator', null, false, true, true, true],
            'board' => ['board', null, false, true, true, false],
            'safety officer' => ['safety_officer', null, false, true, true, true],
            'leader of the own event' => ['camp_leader', null, true, true, true, false],
            'organiser of own events' => ['event_organiser', null, true, true, true, false],
            'health data only' => ['first_aid', ['safety' => 'view'], false, false, false, true],
            'health data of the own event only' => ['own_first_aid', ['safety' => 'view'], true, false, false, true],
            'events and health data of the own event' => ['own_both', ['events' => 'view', 'safety' => 'view'], true, true, true, true],
            'finance only' => ['treasurer', null, false, true, false, false],
            'people only' => ['people', ['people' => 'view'], false, false, false, false],
        ];
    }

    /** @param  array<string, string>|null  $permissions */
    #[DataProvider('roles')]
    public function test_every_role_reaches_its_lists_and_no_others(string $key, ?array $permissions, bool $own, bool $opens, bool $normal, bool $confidential): void
    {
        $this->actAs($key, $permissions, $own);
        $sees = $normal || $confidential;

        // The list of events: who sees only the health data finds the event there, with the action "Lists" alone.
        if ($opens || $sees) {
            $events = Livewire::test(ListEvents::class)->assertCanSeeTableRecords([$this->mine]);
            $own ? $events->assertCanNotSeeTableRecords([$this->other]) : $events->assertCanSeeTableRecords([$this->other]);
            $sees ? $events->assertTableActionVisible('lists', $this->mine)->assertTableActionHasUrl('lists', EventResource::getUrl('lists', ['record' => $this->mine]), $this->mine)
                : $events->assertTableActionHidden('lists', $this->mine);
            $opens ? $events->assertTableActionVisible('registrations', $this->mine)->assertSee('Child: 1/40')
                : $events->assertTableActionHidden('registrations', $this->mine)->assertTableActionHidden('edit', $this->mine)->assertDontSee('Child: 1/40');
            // The row itself leads to a page the person may open.
            $row = EventResource::canEdit($this->mine) ? 'edit' : ($opens ? 'registrations' : 'lists');
            $list = $events->instance();
            $this->assertInstanceOf(ListEvents::class, $list);
            $this->assertSame(EventResource::getUrl($row, ['record' => $this->mine]), $list->getTable()->getRecordUrl($this->mine));
            $this->get(EventResource::getUrl($row, ['record' => $this->mine]))->assertOk();
        } else {
            $this->get('/admin/events')->assertForbidden();
        }

        // The tab by its address, with the tabs of the pages the person may open, and the downloads.
        $address = '/admin/events/'.$this->mine->id.'/lists';
        $page = $this->get($address);
        if ($sees) {
            $page->assertOk()->assertSee('Lists: My camp');
            foreach (['registrations', 'schedule', 'groups'] as $tab) {
                $link = EventResource::getUrl($tab, ['record' => $this->mine]);
                $opens ? $page->assertSeeHtml('href="'.$link.'"') : $page->assertDontSeeHtml('href="'.$link.'"');
                $opens ? $this->get($link)->assertOk() : $this->assertContains($this->get($link)->getStatusCode(), [403, 404], $tab);
            }
            $lists = Livewire::test(EventListsPage::class, ['record' => $this->mine->id]);
            $normal ? $lists->assertSet('list', 'participants')->assertSee('Ann') : $lists->assertSet('list', 'emergency');
            $lists->set('list', 'participants');
            $normal ? $lists->assertSet('list', 'participants') : $lists->assertSet('list', 'emergency')->assertDontSee('Participants');
            $lists->set('list', self::listKey('Kitchen'));
            $confidential ? $lists->assertSee('Nuts of Ann')->assertSee('Event folder') : $lists->assertSet('list', 'participants')->assertDontSee('Nuts')->assertDontSee('Event folder');
        } else {
            $this->assertContains($page->getStatusCode(), [403, 404]);
        }
        $csv = fn (Event $event, string $list): int => $this->get(route('admin.lists.export', [$event, $list, 'csv']))->getStatusCode();
        $this->assertSame([$normal ? 200 : 403, $confidential ? 200 : 403], [$csv($this->mine, 'participants'), $csv($this->mine, self::listKey('Kitchen'))]);
        $this->assertSame($confidential ? 200 : 403, $this->get(route('admin.lists.folder', [$this->mine]))->getStatusCode());

        // Another event: only with a role for all.
        $all = ! $own;
        $this->assertSame($sees && $all ? 200 : 404, $opens || $sees ? $this->get('/admin/events/'.$this->other->id.'/lists')->getStatusCode() : 404);
        $this->assertSame([$normal && $all ? 200 : 403, $confidential && $all ? 200 : 403], [$csv($this->other, 'participants'), $csv($this->other, self::listKey('Kitchen'))]);
    }

    /** A confidential list is logged once each time it is looked at, not again while the page only draws it anew. */
    public function test_every_view_of_a_confidential_list_is_logged(): void
    {
        $this->actAs('safety_officer');
        $views = fn (): array => AuditEvent::query()->where('action', 'list.viewed')->orderBy('id')->get()->map(fn (AuditEvent $e): mixed => $e->meta['name'] ?? $e->meta['list'] ?? null)->all();
        $this->get('/admin/events/'.$this->mine->id.'/lists')->assertOk();
        $this->assertSame([], $views(), 'the list of participants is not confidential');
        [$kitchen, $medical] = [self::listKey('Kitchen'), self::listKey('Medical needs')];
        $this->get('/admin/events/'.$this->mine->id.'/lists?list='.$kitchen)->assertOk()->assertSee('Nuts of Ann');
        $this->assertSame(['Kitchen'], $views(), 'opened by its address');

        $page = Livewire::test(EventListsPage::class, ['record' => $this->mine->id])->set('list', $kitchen)->set('selected', [])->call('$refresh');
        $this->assertSame(['Kitchen', 'Kitchen'], $views());
        $page->set('role', 'child')->set('list', $medical)->set('list', 'participants')->set('list', $medical);
        $this->assertSame(['Kitchen', 'Kitchen', 'Kitchen', 'Medical needs', 'Medical needs'], $views());
        $this->assertStringNotContainsString('Nuts', AuditEvent::query()->get()->toJson());
    }

    public function test_the_rights_are_asked_again_with_every_request_of_an_open_page(): void
    {
        $user = $this->actAs('own_first_aid', ['safety' => 'view'], own: true);
        $page = Livewire::test(EventListsPage::class, ['record' => $this->mine->id])->set('list', self::listKey('Kitchen'))->assertSee('Nuts of Ann');
        auth()->forgetUser();
        $user->roleAssignments()->get()->each->delete();
        $this->actingAs($user);
        $page->set('list', 'emergency')->assertNotFound();
    }

    public function test_the_old_page_and_its_menu_entry_are_gone_and_the_dashboard_leads_to_the_list(): void
    {
        $this->actAs('board');
        $this->get('/admin/lists')->assertNotFound();
        $this->get('/admin/events')->assertOk()->assertDontSee('/admin/lists"', false);
        $child = Person::factory()->create(['first_name' => 'Cem', 'last_name' => 'Ash', 'birth_date' => '2015-08-03']);
        Participation::query()->create(['event_id' => $this->mine->id, 'person_id' => $child->id, 'role_key' => 'child', 'status' => 'registered', 'registered_at' => now()]);
        $link = e(EventResource::getUrl('lists', ['record' => $this->mine, 'list' => 'missing']));
        Livewire::test(TodoOverview::class)->assertSeeHtml('href="'.$link.'"');
        $this->get(html_entity_decode($link))->assertOk()->assertSee('Forms still missing (1)')->assertSee('Cem Ash');
        $this->actAs('treasurer');
        Livewire::test(TodoOverview::class)->assertSee('My camp')->assertDontSeeHtml('href="'.$link.'"');
    }
}
