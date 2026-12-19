<?php

namespace Tests\Feature\People;

use App\Filament\Resources\Mailings\Pages\CreateMailing;
use App\Filament\Support\PersonPicker;
use App\Models\Event;
use App\Models\Group;
use App\Models\Mailing;
use App\Models\MailTemplate;
use App\Models\Participation;
use App\Models\Person;
use App\Models\Role;
use App\Support\Install\Defaults;
use App\Support\People\GroupMembers;
use App\Support\People\PersonChoice;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Package 22: the field "Choose people" – groups kept by hand as headings (a person in each of its groups), "No group",
 * 20 per group and "show N more", a flat search with every person once and the found part marked as text, groups and
 * events taken at once, only people and events within the rights, and a constant number of queries.
 */
class PersonPickerTest extends TestCase
{
    use RefreshDatabase;

    private Group $board;

    private Group $team;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-05 10:00', 'UTC'));
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->board = Group::query()->create(['name' => 'Board', 'kind' => 'manual']);
        $this->team = Group::query()->create(['name' => 'Counsellors', 'kind' => 'manual']);
    }

    private function person(string $first, string $last = 'Ash'): Person
    {
        return Person::factory()->create(['first_name' => $first, 'last_name' => $last, 'birth_date' => '1990-01-01']);
    }

    private function join(Group $group, Person ...$people): void
    {
        foreach ($people as $person) {
            GroupMembers::join($group, $person->id, 'manual', trigger: false);
        }
    }

    private function login(string $role, ?Event $event = null): Person
    {
        auth()->forgetUser();
        $person = $this->person('Login', ucfirst($role));
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id'), 'event_id' => $event?->id]);
        $user = self::loginAddress($person->id, uniqid().'@example.org');
        $this->actingAs($user)->withSession(['two_factor_passed' => true]);

        return $user;
    }

    private function event(string $title, string $starts, string $ends): Event
    {
        $event = Event::query()->create(['title' => $title, 'status' => 'open', 'starts_at' => $starts, 'ends_at' => $ends]);
        $event->roles()->create(['role_key' => 'child', 'name' => 'Child', 'capacity' => 50]);

        return $event;
    }

    private function take(Event $event, Person $person, string $status = 'registered'): void
    {
        Participation::query()->create(['event_id' => $event->id, 'person_id' => $person->id, 'role_key' => 'child', 'status' => $status, 'registered_at' => now()]);
    }

    /**
     * @param  array{groups: list<array{name: string, people: list<array{label: string}>}>}  $browse
     * @return array<string, list<string>> group name => names
     */
    private static function byGroup(array $browse): array
    {
        $groups = [];
        foreach ($browse['groups'] as $group) {
            $groups[$group['name']] = array_column($group['people'], 'label');
        }

        return $groups;
    }

    public function test_without_a_search_groups_by_hand_are_headings_a_person_is_in_each_and_the_rest_under_no_group(): void
    {
        $this->login('administrator');
        [$ann, $ben, $cyd] = [$this->person('Ann', 'Zed'), $this->person('Ben', 'Berg'), $this->person('Cyd', 'Abel')];
        $this->person('Dan', 'Moor');
        $gone = $this->person('Eve', 'Gone');
        $gone->forceFill(['anonymised_at' => now()])->saveQuietly();
        $this->join($this->board, $ann, $ben);
        $this->join($this->team, $ben, $cyd);
        // Not headings: groups with rules and groups of an event.
        $rules = Group::query()->create(['name' => 'Rule group', 'kind' => 'dynamic']);
        GroupMembers::join($rules, $ann->id, 'rule', trigger: false);
        $camp = $this->event('Camp', '2027-07-01', '2027-07-10');
        $room = Group::query()->create(['name' => 'Room 1', 'kind' => 'manual', 'event_id' => $camp->id]);
        $this->join($room, $ann);
        // An ended membership is history.
        $this->join($this->board, $cyd);
        DB::table('group_memberships')->where('group_id', $this->board->id)->where('person_id', $cyd->id)->update(['ends_on' => '2027-01-31']);

        $groups = self::byGroup((new PersonChoice)->browse());

        $this->assertSame(['Board', 'Counsellors', 'No group'], array_keys($groups));
        $this->assertSame(['Ben Berg', 'Ann Zed'], $groups['Board'], 'alphabetical by last name');
        $this->assertSame(['Cyd Abel', 'Ben Berg'], $groups['Counsellors'], 'Ben is in both groups');
        $this->assertContains('Dan Moor', $groups['No group']);
        $this->assertNotContains('Eve Gone', $groups['No group'], 'anonymised people are never offered');
        $this->assertNotContains('Ann Zed', $groups['No group']);
        $this->assertSame([], (new PersonChoice)->browse()['events'], 'events only when asked for (choosing several people)');
    }

    public function test_large_groups_show_twenty_and_then_the_next_ones(): void
    {
        $this->login('administrator');
        $people = [];
        for ($i = 1; $i <= 25; $i++) {
            $people[] = $this->person('P'.$i, sprintf('Name%02d', $i));
        }
        $this->join($this->board, ...$people);

        $board = (new PersonChoice)->browse()['groups'][0];
        $this->assertSame(25, $board['count']);
        $this->assertCount(PersonChoice::PAGE, $board['people']);
        $more = (new PersonChoice)->more('g'.$this->board->id, PersonChoice::PAGE);
        $this->assertSame(['P21 Name21', 'P22 Name22', 'P23 Name23', 'P24 Name24', 'P25 Name25'], array_column($more, 'label'));
    }

    public function test_a_search_lists_every_person_once_with_its_groups_and_the_found_part_as_text(): void
    {
        $this->login('administrator');
        $ben = $this->person('Ben', 'Maier');
        $this->join($this->board, $ben);
        $this->join($this->team, $ben);
        $this->person('Mara', 'Ash');
        $this->person('Zoe', 'Quinn');

        $hits = (new PersonChoice)->search('ma');
        $this->assertSame(['Mara Ash', 'Ben Maier'], array_column($hits['people'], 'label'));
        $this->assertSame('Board, Counsellors', $hits['people'][1]['groups'], 'once, the groups behind it');
        $this->assertSame([['Ben ', false], ['Ma', true], ['ier', false]], $hits['people'][1]['parts']);
        // First and last name together; the e-mail address finds as well and is shown then.
        $this->assertSame(['Ben Maier'], array_column((new PersonChoice)->search('ben mai')['people'], 'label'));
        self::loginAddress($this->person('Lou', 'Park')->id, 'lou.secret@example.org');
        $byMail = (new PersonChoice)->search('secret')['people'];
        $this->assertSame('lou.secret@example.org', $byMail[0]['via']);
    }

    public function test_the_marking_is_only_a_flag_never_html_and_multibyte_safe(): void
    {
        $this->assertSame([['<b>', false], ['Jü', true], ['rgen</b>', false]], PersonChoice::highlight('<b>Jürgen</b>', ['jü']));
        $this->assertSame([['Ann', true], ['a ', false], ['Ann', true], ['a', false]], PersonChoice::highlight('Anna Anna', ['ann']));
        $this->assertSame(['a', 'b', 'c', 'd', 'e'], PersonChoice::words("  a b\tc d e f "));

        // The view draws names with x-text only: no {!! !!} and no x-html.
        $view = (string) file_get_contents(resource_path('views/filament/forms/person-picker-person.blade.php'));
        $this->assertStringNotContainsString('x-html', $view);
        $this->assertStringNotContainsString('{!!', $view);
    }

    public function test_events_on_top_with_participants_parts_and_a_fixed_list_on_click(): void
    {
        $this->login('administrator');
        [$ann, $ben, $cyd] = [$this->person('Ann'), $this->person('Ben'), $this->person('Cyd')];
        $camp = $this->event('Summer camp 2027', '2027-07-01', '2027-07-10');
        $running = $this->event('Weekly meeting', '2027-03-01', '2027-03-31');
        $last = $this->event('Summer camp 2026', '2026-07-01', '2026-07-10');
        $old = $this->event('Summer camp 2025', '2025-07-01', '2025-07-10');
        $this->take($camp, $ann);
        $this->take($camp, $ben);
        $this->take($camp, $cyd, 'waitlist');
        $room = Group::query()->create(['name' => 'Room 1', 'kind' => 'manual', 'event_id' => $camp->id]);
        $this->join($room, $ben);

        $events = (new PersonChoice)->browse(true)['events'];
        $this->assertSame(['Weekly meeting', 'Summer camp 2027', 'Summer camp 2026'], array_column($events, 'title'), 'running, coming, the last 12 months');
        $this->assertSame('2 participants', $events[1]['participants'], 'the waiting list is not taking part');
        $this->assertSame(['Summer camp 2027', 'Summer camp 2026', 'Summer camp 2025'], array_column((new PersonChoice)->search('summer', true)['events'], 'title'), 'older ones by the search');
        $this->assertSame([], (new PersonChoice)->search('summer')['events']);

        $parts = (new PersonChoice)->eventParts($camp->id);
        $this->assertSame([['key' => $camp->id.':registered', 'name' => 'Registered', 'count' => 2], ['key' => $camp->id.':waitlist', 'name' => 'Waitlist', 'count' => 1]], $parts['statuses']);
        $this->assertSame([['key' => (string) $room->id, 'name' => 'Room 1', 'count' => 1]], $parts['groups']);

        $this->assertSame(['Ann Ash', 'Ben Ash'], array_column((new PersonChoice)->all('event', (string) $camp->id), 'label'));
        $this->assertSame(['Cyd Ash'], array_column((new PersonChoice)->all('status', $camp->id.':waitlist'), 'label'));
        $this->assertSame(['Ben Ash'], array_column((new PersonChoice)->all('event_group', (string) $room->id), 'label'));
        $this->assertSame([], (new PersonChoice)->all('status', $camp->id.':nonsense'));
        $this->join($this->board, $ann, $cyd);
        $this->assertSame(['Ann Ash', 'Cyd Ash'], array_column((new PersonChoice)->all('group', 'g'.$this->board->id), 'label'));
        $this->assertSame([], (new PersonChoice)->all('group', 'g'.$room->id), 'a group of an event is not a group heading');
        unset($old, $last, $running);
    }

    public function test_only_people_and_events_within_the_rights_and_no_names_or_numbers_beyond_them(): void
    {
        $mine = $this->event('My camp', '2027-07-01', '2027-07-10');
        $other = $this->event('Other camp', '2027-08-01', '2027-08-10');
        [$ann, $ben, $cyd] = [$this->person('Ann'), $this->person('Ben'), $this->person('Cyd')];
        $this->take($mine, $ann);
        $this->take($other, $ben);
        $this->take($other, $cyd);
        $this->join($this->board, $ann, $ben);
        $this->join($this->team, $cyd); // only people the camp leader may not see
        $secret = Group::query()->create(['name' => 'Room secret', 'kind' => 'manual', 'event_id' => $other->id]);
        $this->join($secret, $ben);
        $user = $this->login('camp_leader', $mine);

        $choice = new PersonChoice;
        $browse = $choice->browse(true);
        $groups = self::byGroup($browse);
        $this->assertSame(['Board', 'No group'], array_keys($groups), 'the group of people outside the rights is left out with its name');
        $this->assertSame(['Ann Ash'], $groups['Board']);
        $this->assertSame(1, $browse['groups'][0]['count'], 'counts only people within the rights');
        $this->assertSame(['Login Camp_leader'], $groups['No group'], 'oneself');
        $this->assertSame(['My camp'], array_column($browse['events'], 'title'));
        $this->assertSame([], $choice->search('ben', true)['people']);
        $this->assertSame([], $choice->search('other', true)['events']);
        $this->assertSame(['statuses' => [], 'groups' => []], $choice->eventParts($other->id));
        $this->assertSame([], $choice->all('event', (string) $other->id));
        $this->assertSame([], $choice->all('event_group', (string) $secret->id));
        $this->assertSame([], $choice->all('group', 'g'.$this->team->id));
        $this->assertSame([], $choice->rowsOf([$ben->id]));
        $this->assertTrue($choice->allowed([$ann->id, $user->id]));
        $this->assertFalse($choice->allowed([$ann->id, $ben->id]));
        $this->assertFalse(PersonPicker::make('payer_id')->choice()->allowed([$ben->id]), 'the field checks the same when saving');

        // Full access to an area of the field (finance for the payer of an invoice) shows everybody, as before.
        $treasurer = $this->login('auditor');
        $this->assertSame([], (new PersonChoice)->search('ben')['people']);
        $this->assertSame(['Ben Ash'], array_column((new PersonChoice(['finance']))->search('ben')['people'], 'label'));
        unset($treasurer);
    }

    public function test_the_list_needs_the_same_number_of_queries_for_many_groups_and_people(): void
    {
        $this->login('administrator');
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            (new PersonChoice)->browse(true);
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $queries;
        };
        $this->join($this->board, $this->person('Ann'));
        $this->take($this->event('Camp', '2027-07-01', '2027-07-10'), $this->person('Ben'));
        $count(); // the first call of the test reads the settings once
        $few = $count();
        for ($g = 0; $g < 8; $g++) {
            $group = Group::query()->create(['name' => 'Group '.$g, 'kind' => 'manual']);
            for ($i = 0; $i < 25; $i++) {
                $this->join($group, $this->person('P'.$g.'-'.$i));
            }
            $event = $this->event('Event '.$g, '2027-06-01', '2027-06-05');
            $this->take($event, $this->person('E'.$g));
        }
        $count(); // the roles are read again once after the changes above
        $this->assertSame($few, $count(), 'no query per group, person or event');

        (new PersonChoice)->search('P1');
        DB::flushQueryLog();
        DB::enableQueryLog();
        (new PersonChoice)->search('P1');
        $this->assertLessThanOrEqual(4, count(DB::getQueryLog()), 'people, their groups and e-mail addresses in one go each: '.implode(' | ', array_column(DB::getQueryLog(), 'query')));
        DB::disableQueryLog();
    }

    public function test_the_mailing_form_takes_single_people_and_refuses_people_outside_the_rights(): void
    {
        $this->login('administrator');
        $ann = $this->person('Ann');
        $template = MailTemplate::query()->where('key', 'newsletter')->value('id');
        $test = Livewire::test(CreateMailing::class);
        $page = $test->instance();
        $this->assertInstanceOf(CreateMailing::class, $page);
        $picker = collect($page->getSchema('form')?->getFlatComponents(withHidden: true) ?? [])->first(fn ($c) => $c instanceof PersonPicker);
        $this->assertInstanceOf(PersonPicker::class, $picker);
        $this->assertTrue($picker->isMultiple());
        $this->assertSame(['Ann Ash'], array_column($picker->searchPeople('ann')['people'], 'label'));
        $test->fillForm(['name' => 'Single', 'mail_template_id' => $template, 'recipients.person_ids' => [(string) $ann->id, $ann->id]])
            ->call('create')->assertHasNoFormErrors();
        $this->assertEquals([$ann->id], Mailing::query()->where('name', 'Single')->sole()->recipients['person_ids'] ?? null);

        // A person the field may not offer is refused when saving, whatever the browser sends.
        $gone = $this->person('Eve', 'Gone');
        $gone->forceFill(['anonymised_at' => now()])->saveQuietly();
        Livewire::test(CreateMailing::class)->fillForm(['name' => 'Refused', 'mail_template_id' => $template, 'recipients.person_ids' => [$gone->id]])
            ->call('create')->assertHasFormErrors(['recipients.person_ids']);
    }
}
