<?php

namespace Tests\Feature\Lists;

use App\Models\Event;
use App\Models\Form;
use App\Models\Group;
use App\Models\Membership;
use App\Models\MembershipType;
use App\Models\OwnList;
use App\Models\Participation;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\RegistrationAnswer;
use App\Support\Events\Divisions;
use App\Support\Forms\Forms;
use App\Support\Install\Defaults;
use App\Support\Lists\AttendanceList;
use App\Support\Lists\CampFolder;
use App\Support\Lists\EventLists;
use App\Support\Lists\MissingSheets;
use App\Support\Lists\OwnLists;
use App\Support\People\EmergencyContacts;
use App\Support\People\Guardianships;
use App\Support\People\PersonFields;
use App\Support\Reports\DashboardData;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\AnswersChoices;
use Tests\TestCase;

/**
 * N11 (6b): every list of an event asks the database as often for fifty people as for five – with everything filled in that a list looks at: forms for
 * groups, earlier events and answers, questions answered by a person and by a family, own fields, contacts, memberships.
 */
class ListQueriesTest extends TestCase
{
    use AnswersChoices;
    use RefreshDatabase;

    private Event $event;

    private Event $earlier;

    private Form $sheet;

    private Form $questions;

    private PersonField $number;

    private Group $group;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-06-01 12:00'));
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        $type = MembershipType::query()->create(['name' => 'Guest member', 'validity' => 'event', 'pays_fee' => false]);
        $this->questions = Form::query()->create(['kind' => 'registration', 'name' => 'Questions']);
        $this->questions->fields()->create(['key' => 'arrival', 'label' => 'Arrival', 'type' => 'text', 'sort' => 1, 'list_use' => ['attendance', 'kitchen']]);
        $this->questions->fields()->create(['key' => 'fetch', 'label' => 'Who fetches the child', 'type' => 'person', 'scope' => 'family', 'sort' => 2]);
        $this->earlier = $this->event('Camp 2026', '2026-08-01', '2026-08-08');
        $this->event = $this->event('Camp 2027', '2027-08-01', '2027-08-08', ['bus_seats' => 60]);
        $this->event->roles()->update(['registration_form_id' => $this->questions->id, 'event_membership_type_id' => $type->id]);
        $this->sheet = Form::query()->where('key', 'safety_sheet')->with('fields')->firstOrFail();
        $this->group = Group::query()->create(['name' => 'Choir', 'kind' => 'manual']);
        $travel = Form::query()->create(['name' => 'Journey', 'kind' => 'person', 'track_missing' => true]);
        $travel->fields()->create(['key' => 'how', 'label' => 'How', 'type' => 'text', 'sort' => 1]);
        $travel->groups()->attach($this->group);
        $travel->update(['applies_to' => 'groups']);
        $this->number = PersonField::query()->create(['name' => 'Number', 'type' => 'text']);
        app(Divisions::class)->create($this->event, 'Groups', 'groups', 3);
        // Own lists with every column there is, confidential and not.
        $columns = array_keys(array_merge(...array_values(OwnLists::choices())));
        foreach (array_chunk($columns, OwnLists::MAX_COLUMNS) as $i => $some) {
            OwnLists::save(null, ['name' => 'Part '.($i + 1), 'columns' => $some, 'only_filled' => $i === 0]);
        }
    }

    /** @param  array<string, mixed>  $more */
    private function event(string $title, string $from, string $to, array $more = []): Event
    {
        $event = Event::query()->create($more + ['title' => $title, 'starts_at' => $from.' 09:00', 'ends_at' => $to.' 16:00', 'status' => 'open', 'safety_confirm_days' => 90]);
        $event->roles()->create(['role_key' => 'child', 'name' => 'Child']);

        return $event;
    }

    /** Children with a legal guardian, and every third an adult without one. */
    private function people(int $from, int $to): void
    {
        $regular = MembershipType::query()->where('key', 'regular')->firstOrFail();
        foreach (range($from, $to) as $i) {
            $this->travelTo(Carbon::parse('2026-06-01 12:00'));
            $adult = $i % 3 === 0;
            $person = Person::factory()->create(['first_name' => 'P'.$i, 'last_name' => 'Ash', 'birth_date' => $adult ? '1990-08-03' : '2015-08-03']);
            $guardian = null;
            if (! $adult) {
                $guardian = Person::factory()->create(['first_name' => 'G'.$i, 'last_name' => 'Ash', 'birth_date' => '1980-01-01']);
                $guardian->contactPoints()->create(['type' => 'phone', 'value' => '+43 1 '.$i]);
                app(Guardianships::class)->add($person, $guardian, 'test');
            }
            app(EmergencyContacts::class)->replace($guardian ?? $person, [['name' => 'Gran', 'phone' => '+43 2 '.$i]], 'test');
            $this->group->people()->attach($person->id, ['starts_on' => '2026-01-01', 'source' => 'manual']);
            app(PersonFields::class)->setMany($person, [$this->number->id => 'N-'.$i]);
            Participation::query()->create(['event_id' => $this->earlier->id, 'person_id' => $person->id, 'role_key' => 'child', 'status' => 'attended', 'registered_at' => now()]);
            $this->answer($person, 'None');
            $this->travelTo(Carbon::parse('2027-06-01 12:00'));
            $participation = Participation::query()->create(['event_id' => $this->event->id, 'person_id' => $person->id, 'role_key' => 'child', 'status' => 'registered', 'registered_at' => now(), 'bus' => $i % 2 === 0]);
            $this->answer($person, self::yes('Nuts'), $guardian);
            $answer = ['event_id' => $this->event->id, 'form_id' => $this->questions->id, 'form_version' => 1];
            RegistrationAnswer::query()->create($answer + ['participation_id' => $participation->id, 'values' => ['arrival' => 'Train']]);
            if ($guardian !== null) {
                RegistrationAnswer::query()->create($answer + ['person_id' => $person->id, 'values' => ['fetch' => ['person' => $guardian->public_id, 'name' => 'old name']]]);
            } else {
                Membership::query()->create(['person_id' => $person->id, 'membership_type_id' => $regular->id, 'starts_on' => '2026-01-01']);
            }
        }
    }

    private function answer(Person $person, mixed $allergies, ?Person $guardian = null): void
    {
        $insured = $guardian === null ? [] : ['co_insured_with' => ['person' => $guardian->public_id, 'number' => '1234 010180']];
        app(Forms::class)->save($this->sheet, $person, $insured + ['diet' => 'Vegan', 'allergies' => $allergies, 'intolerances' => 'None', 'medical_needs' => 'None', 'swimmer' => 'Yes', 'photos_internal' => 'yes', 'photos_public' => 'no'], null);
    }

    /** @return array<string, Closure(): mixed> */
    private function lists(): array
    {
        $event = fn (): Event => Event::query()->findOrFail($this->event->id); // without the roles and the like that were read before
        $build = [];
        foreach (array_keys(EventLists::LISTS) as $key) {
            $build[$key] = fn (): mixed => app(EventLists::class)->build($event(), $key, null, $key === 'participants' ? [$this->number->id] : []);
        }
        $attendance = app(AttendanceList::class);
        foreach (OwnList::query()->get() as $own) {
            $build['own list '.$own->name] = fn (): mixed => app(EventLists::class)->build($event(), (string) $own->id);
        }

        return $build + [
            'attendance with every column' => fn (): mixed => $attendance->build($event(), null, ['columns' => array_keys($attendance->columns($this->event)), 'groups' => [$this->group->id], 'members' => true]),
            'folder' => fn (): mixed => app(CampFolder::class)->sheets($event()),
            'families to remind' => fn (): mixed => app(MissingSheets::class)->labels($event()),
            'dashboard' => fn (): mixed => app(DashboardData::class)->safetySheets(),
        ];
    }

    /** @return array<string, list<string>> list => the queries it makes */
    private function queries(): array
    {
        $queries = [];
        foreach ($this->lists() as $name => $build) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $build();
            $queries[$name] = array_column(DB::getQueryLog(), 'query');
            DB::disableQueryLog();
        }

        return $queries;
    }

    public function test_every_list_asks_the_database_as_often_for_fifty_people_as_for_five(): void
    {
        $this->people(1, 5);
        $this->queries(); // what is read once per request is there from now on, e.g. the fixed fields
        $five = $this->queries();
        $this->people(6, 50);
        $fifty = $this->queries();
        $more = [];
        foreach ($fifty as $name => $queries) {
            if (count($queries) !== count($five[$name])) {
                $often = array_filter(array_count_values($queries), fn (int $times): bool => $times > 5);
                $more[$name] = [count($five[$name]), count($queries), array_map(fn (string $query, int $times): string => $times.' × '.mb_substr($query, 0, 160), array_keys($often), $often)];
            }
        }
        $this->assertSame([], $more, 'list => queries for five people, for fifty, what is asked again and again');
        $this->assertSame([], array_filter(array_map(count(...), $fifty), fn (int $queries): bool => $queries > 50));
    }

    /** What is read for everybody at once is the same as read person by person. */
    public function test_read_at_once_the_lists_say_the_same(): void
    {
        $this->people(1, 4);
        $lists = app(EventLists::class);
        $answers = $lists->build($this->event, 'answers');
        $this->assertSame(['Name', 'Arrival', 'Who fetches the child', 'How'], $answers->headers);
        $this->assertSame([['P1 Ash', 'Train', 'G1 Ash', '–'], ['P2 Ash', 'Train', 'G2 Ash', '–'], ['P3 Ash', 'Train', '–', '–'], ['P4 Ash', 'Train', 'G4 Ash', '–']], $answers->rows, 'the name follows the person');
        $this->assertSame([['P1 Ash', 'Co-insured with', 'G1 Ash (1234 010180)'], ['P1 Ash', 'Known allergies', 'Yes, namely: Nuts']],
            array_values(array_map(fn (array $row): array => array_slice($row, 0, 3), array_filter($lists->build($this->event, 'changes')->rows, fn (array $row): bool => $row[0] === 'P1 Ash'))));
        $this->assertSame([(string) __('event_memberships.list_member')], array_values(array_unique(array_column(array_filter($lists->build($this->event, 'event_members')->rows, fn (array $row): bool => $row[1] === 'P3 Ash'), 3))));
        $this->assertSame(['Journey'], array_values(array_unique(array_column($lists->build($this->event, 'missing')->rows, 1))), 'a form for a group, asked of its members');
    }
}
