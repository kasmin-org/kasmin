<?php

namespace Tests\Feature\Lists;

use App\Filament\Resources\Events\Pages\EventListsPage;
use App\Models\AuditEvent;
use App\Models\Event;
use App\Models\Form;
use App\Models\FormField;
use App\Models\Group;
use App\Models\OwnList;
use App\Models\OwnListColumn;
use App\Models\Participation;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\RegistrationAnswer;
use App\Models\Role;
use App\Support\Events\Divisions;
use App\Support\Forms\Forms;
use App\Support\Forms\RegistrationAnswers;
use App\Support\Install\Defaults;
use App\Support\Lists\EventLists;
use App\Support\Lists\ListColumns;
use App\Support\Lists\ListExport;
use App\Support\Lists\ListTable;
use App\Support\Lists\OwnLists;
use App\Support\People\Children;
use App\Support\People\CoreFields;
use App\Support\People\Guardianships;
use App\Support\People\PersonFields;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\AnswersChoices;
use Tests\TestCase;
use ZipArchive;

/**
 * Own lists (N11, S1): put together from what every person has, own fields and questions; for every event. "Still missing" is never "nothing to report", a
 * confidential column makes the list confidential at once, and nobody sees a column without the right to it.
 */
class OwnListsTest extends TestCase
{
    use AnswersChoices;
    use RefreshDatabase;

    private Event $event;

    private Form $form;

    private Form $questions;

    /** @var array<string, Person> */
    private array $people = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-06-01 12:00'));
        app(Defaults::class)->install('en', 'children');
        app()->setLocale('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->form = Form::query()->create(['name' => 'Skills', 'max_age' => 60]);
        $this->form->fields()->create(['key' => 'licence', 'label' => 'Driving licence', 'type' => 'choice', 'sort' => 1, 'choices' => [['label' => 'None', 'means_none' => true], ['label' => 'Yes, namely:', 'with_text' => true]]]);
        $this->form->fields()->create(['key' => 'tools', 'label' => 'Tools', 'type' => 'repeater', 'sort' => 2, 'options' => ['fields' => ['what' => 'What', 'from' => 'From']]]);
        $this->questions = Form::query()->create(['kind' => 'registration', 'name' => 'Arrival']);
        $this->questions->fields()->create(['key' => 'how', 'label' => 'How do you travel?', 'type' => 'text', 'required' => true, 'sort' => 1]);
        $this->event = $this->event('Work weekend', $this->questions);
        foreach (['Änne' => 'Öhler', 'Ben' => 'Zobel', 'Cem' => 'Ahorn'] as $first => $last) {
            $this->people[$first] = $this->takesPart($first, $last);
        }
    }

    private function event(string $title, ?Form $questions = null): Event
    {
        $event = Event::query()->create(['title' => $title, 'starts_at' => '2027-08-01 09:00', 'ends_at' => '2027-08-03 16:00', 'status' => 'open']);
        $event->roles()->create(['role_key' => 'guest', 'name' => 'Guest', 'registration_form_id' => $questions?->id]);
        $event->roles()->create(['role_key' => 'staff', 'name' => 'Team', 'kind' => 'team']);

        return $event;
    }

    private function takesPart(string $first, string $last, string $role = 'guest', string $born = '1990-08-02'): Person
    {
        $person = Person::factory()->create(['first_name' => $first, 'last_name' => $last, 'birth_date' => $born]);
        Participation::query()->create(['event_id' => $this->event->id, 'person_id' => $person->id, 'role_key' => $role, 'status' => 'registered', 'registered_at' => now()]);

        return $person;
    }

    private function field(string $key, ?Form $form = null): FormField
    {
        return ($form ?? $this->form)->fields()->where('key', $key)->sole();
    }

    /**
     * @param  list<string|FormField|PersonField>  $columns
     * @param  array<string, mixed>  $more
     */
    private function list(string $name, array $columns, array $more = []): OwnList
    {
        $keys = array_map(fn (string|FormField|PersonField $column): string => match (true) {
            $column instanceof FormField => ListColumns::question($column),
            $column instanceof PersonField => ListColumns::ownField($column),
            default => $column,
        }, $columns);

        return OwnLists::save(null, $more + ['name' => $name, 'columns' => $keys]);
    }

    /** @phpstan-impure */
    private function build(OwnList $list, ?string $role = null): ListTable
    {
        return app(EventLists::class)->build($this->event->refresh(), (string) $list->id, $role);
    }

    private function actAs(string $role, bool $own = false): Person
    {
        auth()->forgetUser(); // roles are assigned by the system here
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id'), 'event_id' => $own ? $this->event->id : null]);
        $user = self::loginAddress($person->id, $role.'@example.org');
        $this->actingAs($user)->withSession(['two_factor_passed' => true]);

        return $user;
    }

    /** @param  array<string, mixed>  $values */
    private function answer(string $who, array $values): void
    {
        app(Forms::class)->save($this->form->load('fields'), $this->people[$who], $values, null);
    }

    public function test_a_list_shows_the_chosen_columns_in_their_order_for_everybody_who_takes_part(): void
    {
        $number = PersonField::query()->create(['name' => 'Number', 'type' => 'number']);
        app(PersonFields::class)->setMany($this->people['Ben'], [$number->id => 7]);
        $this->people['Ben']->contactPoints()->create(['type' => 'phone', 'value' => '+43 1 234']);
        $this->people['Ben']->update(['street' => 'Lane 1', 'postal_code' => '1010', 'city' => 'Vienna', 'gender' => 'male']);
        $participation = Participation::query()->where('person_id', $this->people['Ben']->id)->sole();
        RegistrationAnswer::query()->create(['event_id' => $this->event->id, 'form_id' => $this->questions->id, 'participation_id' => $participation->id, 'form_version' => 1, 'values' => ['how' => 'Train']]);
        $division = app(Divisions::class)->create($this->event, 'Rooms', 'rooms', 2);
        app(Divisions::class)->move($division, $participation, $division->units()->orderBy('sort')->firstOrFail());
        $child = $this->takesPart('Dora', 'Zobel', born: '2016-01-01');
        app(Guardianships::class)->add($child, $this->people['Ben'], 'test');

        $list = $this->list('Everything', ['last_name', 'first_name', 'birth_date', 'age', 'gender', 'address', 'phone', 'role', 'status', 'division', 'guardians', 'guardian_phone', $number, $this->field('how', $this->questions)]);
        $table = $this->build($list);
        $this->assertSame('Everything', $table->title);
        $this->assertSame(['Last name', 'First name', 'Date of birth', 'Age', 'Gender', 'Address', 'Phone', 'Role', 'Status', 'Group / room', 'Legal guardian', 'Phone of the legal guardian', 'Number', 'How do you travel?'], $table->headers);
        $this->assertSame(['Ahorn', 'Zobel', 'Zobel', 'Öhler'], array_column($table->rows, 0), 'by last name, as every list');
        $this->assertSame(['Zobel', 'Ben', '02/08/1990', '36', 'male', 'Lane 1, 1010 Vienna', '+43 1 234', 'Guest', 'Registered', 'Room 1', '–', '–', '7', 'Train'], $table->rows[1]);
        $this->assertSame(['Dora', 'Ben Zobel', '+43 1 234', '–', 'Still missing'], [$table->rows[2][1], $table->rows[2][10], $table->rows[2][11], $table->rows[2][12], $table->rows[2][13]]);
        $this->assertFalse($table->confidential);
        foreach (ListExport::FORMATS as $format) {
            $this->assertNotSame('', app(ListExport::class)->render($table, $format, 'Work weekend'));
        }

        // Another order, another name – the same list.
        OwnLists::save($list, ['name' => 'Short', 'columns' => ['first_name', 'last_name']]);
        $this->assertSame(['Short', ['First name', 'Last name']], [$this->build($list->refresh())->title, $this->build($list)->headers]);
        $this->assertSame(2, OwnListColumn::query()->where('own_list_id', $list->id)->count());
    }

    public function test_only_people_with_something_to_report_and_who_has_not_answered(): void
    {
        $this->answer('Änne', ['licence' => ['option' => 'Yes, namely:', 'text' => 'C1'], 'tools' => [['what' => 'Saw', 'from' => 'Club'], ['what' => 'Drill', 'from' => '']]]);
        $this->answer('Ben', ['licence' => 'None']);
        $this->takesPart('Opa', 'Alt', born: '1950-01-01'); // too old for the form: not asked
        $list = $this->list('Licences', ['first_name', $this->field('licence'), $this->field('tools')], ['only_filled' => true]);
        $table = $this->build($list);
        $this->assertSame([['Cem', 'Still missing', 'Still missing'], ['Änne', 'Yes, namely: C1', "Saw · Club\nDrill"]], $table->rows, 'Ben has nothing to report; Cem has not answered');
        $this->assertSame(['One person has not answered everything yet (“Still missing”).', 'One person is not on the list: none of these questions is for them.'], $table->notes);

        // Everybody: Ben with "None" – and the question he may leave empty is not missing.
        OwnLists::save($list, ['only_filled' => false]);
        $this->assertSame([['Cem', 'Still missing', 'Still missing'], ['Ben', 'None', '–'], ['Änne', 'Yes, namely: C1', "Saw · Club\nDrill"]], $this->build($list->refresh())->rows);

        // With nothing to report at all, the empty list says so – and not while somebody has not answered.
        OwnLists::save($list, ['only_filled' => true]);
        Participation::query()->whereIn('person_id', [$this->people['Cem']->id, $this->people['Änne']->id])->delete();
        $this->assertSame([[], 'Nobody has anything to report.'], [$this->build($list->refresh())->rows, $this->build($list)->emptyText()]);
    }

    public function test_changes_since_the_last_event_are_marked_and_keep_the_person_on_the_list(): void
    {
        $earlier = $this->event('Last year');
        $earlier->update(['starts_at' => '2026-08-01 09:00', 'ends_at' => '2026-08-03 16:00']);
        Participation::query()->create(['event_id' => $earlier->id, 'person_id' => $this->people['Ben']->id, 'role_key' => 'guest', 'status' => 'attended', 'registered_at' => now()]);
        $this->travelTo(Carbon::parse('2026-06-01 12:00'));
        $this->answer('Ben', ['licence' => ['option' => 'Yes, namely:', 'text' => 'B']]);
        $this->travelTo(Carbon::parse('2027-06-01 12:00'));
        $this->answer('Ben', ['licence' => 'None']);
        $this->answer('Cem', ['licence' => 'None']);
        $this->answer('Änne', ['licence' => 'None']);
        $table = $this->build($this->list('Licences', ['first_name', 'last_name', $this->field('licence')], ['only_filled' => true]));
        $this->assertSame([['Ben', 'Zobel', 'None']], $table->rows, 'Ben had one last year');
        $this->assertSame(['0:2' => true], $table->marks);
    }

    /** Own fields are judged like questions: "None" is nothing, an empty required one is missing, and a field for a group asks nobody else. */
    public function test_own_fields_follow_the_same_rule(): void
    {
        $group = Group::query()->create(['name' => 'Kitchen crew', 'kind' => 'manual']);
        $course = PersonField::query()->create(['name' => 'Hygiene course', 'type' => 'choice', 'choices' => [['label' => 'No', 'means_none' => true], 'Yes']]);
        PersonFields::setAppliesTo($course, 'groups', [$group->id]);
        foreach (['Änne' => 'Yes', 'Ben' => null, 'Cem' => 'No'] as $name => $value) {
            $group->people()->attach($this->people[$name]->id, ['starts_on' => '2027-01-01', 'source' => 'manual']);
            if ($value !== null) {
                app(PersonFields::class)->setMany($this->people[$name], [$course->id => $value]);
            }
        }
        $this->takesPart('Not', 'Asked');
        $list = $this->list('Kitchen crew', ['first_name', $course], ['only_filled' => true]);
        $this->assertSame([['Ben', 'Still missing'], ['Änne', 'Yes']], $this->build($list)->rows);
        $this->assertSame(['One person has not answered everything yet (“Still missing”).', 'One person is not on the list: none of these questions is for them.'], $this->build($list)->notes);
        // Together with something else the field is simply empty for who is not in the group.
        $both = $this->list('Both', ['first_name', 'phone', $course, $this->field('how', $this->questions)]);
        $this->assertSame(['Not', '–', '–', 'Still missing'], $this->build($both)->rows[1]);
    }

    public function test_who_is_on_the_list(): void
    {
        $this->takesPart('Tom', 'Team', 'staff');
        $names = fn (string $kind, ?string $role = null): array => array_column($this->build(OwnLists::save(null, ['name' => $kind.$role, 'kind' => $kind, 'columns' => ['first_name']]), $role)->rows, 0);
        $this->assertSame(['Cem', 'Tom', 'Ben', 'Änne'], $names('all'));
        $this->assertSame(['Cem', 'Ben', 'Änne'], $names('participant'));
        $this->assertSame(['Tom'], $names('team'));
        $this->assertSame([], $names('team', 'guest'));
        $this->assertSame(['Tom'], $names('all', 'staff'));
    }

    public function test_a_question_of_a_registration_is_only_at_events_that_ask_it(): void
    {
        $other = $this->event('Choir');
        $list = $this->list('Arrival', ['first_name', 'last_name', $this->field('how', $this->questions)]);
        $person = $this->actAs('board');
        $this->assertContains((string) $list->id, EventLists::keysFor($person, $this->event));
        $this->assertNotContains((string) $list->id, EventLists::keysFor($person, $other));
        Livewire::withQueryParams(['list' => (string) $list->id])->test(EventListsPage::class, ['record' => $other->id])->assertSee('Nothing of this is asked at this event.');
        $this->get(route('admin.lists.export', [$other, $list->id, 'csv']))->assertNotFound();
        // With something else on it, the list is there, without the column.
        $phone = $this->list('Phones', ['first_name', 'phone', $this->field('how', $this->questions)]);
        $this->assertSame(['First name', 'Phone'], app(EventLists::class)->build($other, (string) $phone->id)->headers);
        $this->assertSame(['First name', 'Phone', 'How do you travel?'], $this->build($phone)->headers);
        // The form is switched off: nobody is asked any more.
        $this->questions->update(['active' => false]);
        $this->assertNotContains((string) $list->id, EventLists::keysFor($person, $this->event));
        $this->assertSame(['First name', 'Phone'], $this->build($phone)->headers);
    }

    public function test_a_confidential_column_makes_the_list_confidential_and_so_does_the_tick(): void
    {
        $open = $this->list('Licences', ['first_name', $this->field('licence')]);
        $ticked = $this->list('Secret phones', ['first_name', 'phone'], ['confidential' => true]);
        $contacts = $this->list('Own contacts', ['first_name', 'emergency_contacts']);
        $this->assertSame([false, true, true], array_map(fn (OwnList $list): bool => $list->isConfidential(), [$open, $ticked, $contacts]));
        $this->assertSame([[], [], ['Emergency contacts']], array_map(fn (OwnList $list): array => $list->confidentialColumns(), [$open, $ticked, $contacts]));
        $this->assertFalse($contacts->confidential, 'nobody ticked it');
        $keys = fn (Person $person): array => array_values(array_filter(EventLists::keysFor($person, $this->event), ctype_digit(...)));
        $this->assertSame([(string) $open->id], $keys($this->actAs('board')), 'the board sees no health data');
        foreach ([$ticked, $contacts] as $list) {
            $this->get(route('admin.lists.export', [$this->event, $list->id, 'csv']))->assertForbidden();
            Livewire::withQueryParams(['list' => (string) $list->id])->test(EventListsPage::class, ['record' => $this->event->id])->assertSet('list', 'participants')->assertDontSee($list->name);
        }
        $this->assertContains((string) $contacts->id, $keys($this->actAs('health_officer')));
    }

    /** A field that becomes confidential later: from this moment on the list is confidential on every way, also for a page that is open. */
    public function test_a_field_that_becomes_confidential_counts_at_once(): void
    {
        $this->answer('Änne', ['licence' => ['option' => 'Yes, namely:', 'text' => 'after the stroke']]);
        $list = $this->list('Licences', ['first_name', $this->field('licence')]);
        $logged = fn (string $action): int => AuditEvent::query()->where('action', $action)->get()->filter(fn (AuditEvent $e): bool => ($e->meta['list'] ?? null) === (string) $list->id)->count();

        $this->actAs('board');
        $page = Livewire::withQueryParams(['list' => (string) $list->id])->test(EventListsPage::class, ['record' => $this->event->id])->assertSee('after the stroke');
        $this->get(route('admin.lists.export', [$this->event, $list->id, 'csv']))->assertOk()->assertSee('after the stroke');
        $this->assertSame([0, 1], [$logged('list.viewed'), $logged('list.exported')]);

        $this->field('licence')->update(['sensitivity' => 'health']);
        $page->call('$refresh')->assertSet('list', 'participants')->assertDontSee('after the stroke')->assertDontSee('Licences');
        $this->get(route('admin.lists.export', [$this->event, $list->id, 'csv']))->assertForbidden();

        $this->actAs('health_officer');
        Livewire::withQueryParams(['list' => (string) $list->id])->test(EventListsPage::class, ['record' => $this->event->id])->assertSee('after the stroke')->assertSee('Confidential');
        $this->get(route('admin.lists.export', [$this->event, $list->id, 'pdf']))->assertOk();
        $this->assertSame([1, 2], [$logged('list.viewed'), $logged('list.exported')]);
        $entry = AuditEvent::query()->where('action', 'list.exported')->latest('id')->firstOrFail();
        $this->assertSame(['health', 'Licences', true], [$entry->category, $entry->meta['name'] ?? null, $entry->meta['confidential'] ?? null]);
        $this->assertStringNotContainsString('stroke', AuditEvent::query()->get()->toJson());
    }

    public function test_a_column_is_left_out_for_who_may_not_see_it(): void
    {
        $badge = PersonField::query()->create(['name' => 'Badge', 'type' => 'text', 'view_area' => 'health', 'edit_area' => 'health']);
        app(PersonFields::class)->setMany($this->people['Ben'], [$badge->id => 'B-7']);
        $this->people['Ben']->update(['street' => 'Lane 1', 'postal_code' => '1010', 'city' => 'Vienna']);
        $list = $this->list('Badges', ['first_name', 'address', $badge]);
        $this->actAs('board');
        $this->assertSame(['First name', 'Address'], $this->build($list)->headers);
        $this->get(route('admin.lists.export', [$this->event, $list->id, 'csv']))->assertOk()->assertDontSee('B-7')->assertSee('Lane 1');
        $this->actAs('health_officer');
        $this->assertSame(['First name', 'Address', 'Badge'], $this->build($list)->headers);
        // The address is on the page of a person: not for who sees no people.
        Role::query()->create(['key' => 'events_only', 'name' => 'Events only', 'is_admin' => true, 'permissions' => ['events' => 'view']]);
        $this->actAs('events_only');
        $this->assertSame(['First name'], $this->build($list)->headers);
        // Hidden in the administration, or switched off: for nobody.
        CoreFields::update('address', ['shown_in_admin' => false]);
        $badge->update(['active' => false]);
        $this->actAs('administrator');
        $this->assertSame(['First name'], $this->build($list)->headers);
    }

    public function test_a_deleted_field_takes_its_column_along(): void
    {
        $number = PersonField::query()->create(['name' => 'Number', 'type' => 'number']);
        $list = $this->list('Mixed', ['first_name', $number, $this->field('licence'), $this->field('tools')]);
        $number->delete();
        $this->field('licence')->delete();
        $this->assertSame(['First name', 'Tools'], $list->refresh()->columns->map(fn (OwnListColumn $column): string => $column->label())->all());
        $list->delete();
        $this->assertSame(0, OwnListColumn::query()->where('own_list_id', $list->id)->count());
    }

    public function test_what_is_wrong_is_refused(): void
    {
        $this->list('Licences', ['first_name', $this->field('licence')]);
        $refused = function (array $data, string $field): void {
            try {
                OwnLists::save(null, $data);
                $this->fail('saved: '.json_encode($data));
            } catch (ValidationException $e) {
                $this->assertSame([$field], array_keys($e->errors()), (string) json_encode($e->errors()));
                $this->assertStringNotContainsString('lists.own', (string) json_encode($e->errors()));
            }
        };
        $refused(['name' => 'licences', 'columns' => ['first_name']], 'name');
        $refused(['columns' => ['first_name']], 'name');
        $refused(['name' => 'New', 'columns' => []], 'columns');
        $refused(['name' => 'New', 'columns' => ['first_name', 'nonsense']], 'columns.1');
        $refused(['name' => 'New', 'columns' => ['question:'.$this->form->id.':gone']], 'columns.0');
        $refused(['name' => 'New', 'kind' => 'nobody', 'columns' => ['first_name']], 'kind');
        $this->assertSame(1, OwnList::query()->where('name', 'like', '%icences')->count());
        try {
            OwnLists::save(null, ['name' => 'New', 'columns' => ['phone', 'phone']]);
            $this->fail('a column twice');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }
        $this->assertFalse(OwnList::query()->where('name', 'New')->exists(), 'nothing is left of a list that was refused');
    }

    /** The answers of a form with health data are seen only by who may see health data – also the ordinary ones. Only such a person opens them to others. */
    public function test_ordinary_answers_of_a_form_with_health_data_are_opened_only_by_who_may_see_them(): void
    {
        $this->form->update(['health_data' => true]);
        $data = ['name' => 'Licences', 'columns' => ['first_name', ListColumns::question($this->field('licence'))]];
        $this->actAs('board');
        try {
            OwnLists::save(null, $data);
            $this->fail('opened by the board');
        } catch (ValidationException $e) {
            $this->assertSame(['confidential'], array_keys($e->errors()));
        }
        $list = OwnLists::save(null, $data + ['confidential' => true]);
        $this->expectExceptionObject(ValidationException::withMessages(['confidential' => (string) __('lists.own.must_be_confidential')]));
        OwnLists::save($list, ['confidential' => false]);
    }

    /** Ordinary answers of a form with health data are open only because somebody who may see them decided so – never because something else has changed. */
    public function test_a_list_never_opens_by_itself(): void
    {
        $this->form->update(['health_data' => true]);
        $allergies = $this->form->fields()->create(['key' => 'allergies', 'label' => 'Allergies', 'type' => 'text', 'sensitivity' => 'health', 'sort' => 9]);
        $helper = Form::query()->create(['name' => 'Helper'])->fields()->create(['key' => 'x', 'label' => 'x', 'type' => 'text', 'sensitivity' => 'health', 'sort' => 1]);

        // The board may not open them, also not with a confidential column of its own that goes again.
        $this->actAs('board');
        $board = $this->list('Board', ['first_name', $this->field('licence'), $helper]);
        $this->actAs('administrator');
        $safety = $this->list('Safety', ['first_name', $this->field('licence'), $allergies]);
        $alone = $this->list('Allergies', ['first_name', $allergies]);
        $this->assertSame([true, true, false], [$board->confidential, $safety->confidential, $alone->confidential], 'ticked where an ordinary answer stands beside a confidential one');
        $helper->delete();
        $allergies->update(['sensitivity' => 'normal']); // no longer confidential itself, but an answer of a form with health data
        $closed = fn (OwnList $list): bool => OwnList::query()->findOrFail($list->id)->isConfidential();
        $this->assertSame([true, true, true], [$closed($board), $closed($safety), $closed($alone)]);

        // A form that gets health data later closes the lists with its questions; who may see health data opens them again.
        $this->form->update(['health_data' => false]);
        $open = $this->list('Open', ['first_name', $this->field('licence')]);
        $other = $this->list('Phones', ['first_name', 'phone']);
        $this->assertFalse($closed($open));
        $this->form->update(['health_data' => true]);
        $this->assertSame([true, false], [$closed($open), $closed($other)]);
        $this->assertFalse(OwnLists::save($open, ['confidential' => false])->isConfidential());
        $allergies->delete();
        $this->assertFalse($closed($open), 'opened on purpose: it stays open');

        // What is open may be renamed and lose columns without the right to health data; more of these answers may not come onto it.
        $tools = $this->field('tools');
        $this->actAs('board');
        $this->assertSame('Licences', OwnLists::save($open, ['name' => 'Licences'])->name);
        $this->assertFalse(OwnLists::save($open, ['columns' => [ListColumns::question($this->field('licence')), 'last_name']])->isConfidential());
        $this->expectExceptionObject(ValidationException::withMessages(['confidential' => (string) __('lists.own.must_be_confidential')]));
        OwnLists::save($open, ['columns' => ['first_name', ListColumns::question($this->field('licence')), ListColumns::question($tools)]]);
    }

    /** Somebody the team has registered, or who came along from an earlier event: nobody has put the questions of the registration to them yet. */
    public function test_who_was_never_asked_at_the_registration_is_still_missing(): void
    {
        $food = $this->questions->fields()->create(['key' => 'food', 'label' => 'Allergies', 'type' => 'text', 'sort' => 2]);
        $seats = $this->questions->fields()->create(['key' => 'seats', 'label' => 'Seats in the car', 'type' => 'text', 'scope' => 'family', 'sort' => 3]);
        $list = $this->list('Food and seats', ['first_name', $food, $seats], ['only_filled' => true]);
        $this->assertEqualsCanonicalizing([['Änne', 'Still missing', 'Still missing'], ['Ben', 'Still missing', 'Still missing'], ['Cem', 'Still missing', 'Still missing']], $this->build($list)->rows);

        // Answered with nothing: nothing to report.
        $ben = Participation::query()->where('person_id', $this->people['Ben']->id)->sole();
        app(RegistrationAnswers::class)->save($ben, $this->questions->load('fields'), ['how' => 'By train'], null);
        $this->assertEqualsCanonicalizing(['Änne', 'Cem'], array_column($this->build($list)->rows, 0));
    }

    /** A list whose form is switched off shows nothing at any event – who manages lists finds it all the same, to change or delete it: its name is taken. */
    public function test_who_manages_lists_finds_those_without_anything_to_show(): void
    {
        $list = $this->list('Licences', ['first_name', $this->field('licence')]);
        $this->form->update(['active' => false]);
        $this->assertNotContains('Licences', EventLists::offered($this->actAs('leader', own: true), $this->event->refresh()));
        Livewire::test(EventListsPage::class, ['record' => $this->event->id])->assertOk()->assertDontSee('Licences');
        $this->actAs('administrator');
        Livewire::test(EventListsPage::class, ['record' => $this->event->id])->assertSet('list', 'participants')->assertSee('Licences (nothing to show here)')
            ->set('list', (string) $list->id)->assertSeeHtml('data-why-not')->assertActionVisible('editOwnList')->callAction('deleteOwnList')->assertSet('list', 'participants')->assertDontSee('Licences');
        $this->assertFalse(OwnList::query()->whereKey($list->id)->exists());
    }

    /** MariaDB takes "Bar" and "Bär" for one name, and somebody else may create the same list at this moment: a message at the field, no error page. */
    public function test_a_name_that_only_the_database_refuses_is_said_at_the_field(): void
    {
        $done = false;
        OwnList::creating(function () use (&$done): void {
            if (! $done) {
                $done = true;
                OwnList::query()->create(['name' => 'Bar']);
            }
        });
        try {
            $this->list('Bar', ['first_name', 'phone']);
            $this->fail('two lists with one name');
        } catch (ValidationException $e) {
            $this->assertSame(['name' => [(string) __('admin.form.name_taken')]], $e->errors());
        }
        OwnList::flushEventListeners();
    }

    /** What stands below a list is in the spreadsheet as well; a CSV file has only the table. */
    public function test_the_spreadsheet_says_how_many_have_not_answered(): void
    {
        $table = $this->build($this->list('Licences', ['first_name', $this->field('licence')]));
        $note = trans_choice('lists.own.open', 3, ['count' => 3]);
        $this->assertContains($note, $table->notes);
        $path = (string) tempnam(sys_get_temp_dir(), 'own-list');
        file_put_contents($path, app(ListExport::class)->render($table, 'xlsx', 'Work weekend'));
        $zip = new ZipArchive;
        $zip->open($path);
        $this->assertStringContainsString(e($note), $zip->getFromName('xl/worksheets/sheet1.xml').$zip->getFromName('xl/sharedStrings.xml'));
        $zip->close();
        unlink($path);
        $this->assertStringNotContainsString($note, app(ListExport::class)->render($table, 'csv', 'Work weekend'));
    }

    public function test_own_lists_are_made_changed_and_deleted_in_the_tab(): void
    {
        $this->actAs('administrator');
        $licence = ListColumns::question($this->field('licence'));
        $page = Livewire::test(EventListsPage::class, ['record' => $this->event->id])->assertActionHidden('editOwnList')->assertActionHidden('deleteOwnList')
            ->mountAction('createOwnList')->assertSchemaStateSet(['kind' => 'all', 'only_filled' => false, 'confidential' => false])
            ->setActionData(['name' => 'Licences', 'only_filled' => true])->set('mountedActions.0.data.columns', ['a' => ['column' => 'first_name'], 'b' => ['column' => $licence]])
            ->callMountedAction()->assertHasNoActionErrors();
        $list = OwnList::query()->where('name', 'Licences')->sole();
        $page->assertSet('list', (string) $list->id)->assertSee('Licences (3)')->assertSee('Still missing');
        $this->assertSame([['first_name', $licence], true], [$list->columns->map(fn (OwnListColumn $column): string => $column->key())->all(), $list->only_filled]);

        // Another order and name; the dialog shows what is saved.
        $page->mountAction('editOwnList')->assertSchemaStateSet(['name' => 'Licences', 'only_filled' => true])
            ->setActionData(['name' => 'Licences of the team'])->set('mountedActions.0.data.columns', ['b' => ['column' => $licence], 'a' => ['column' => 'first_name']])
            ->callMountedAction()->assertHasNoActionErrors()->assertSee('Licences of the team (3)');
        $this->assertSame([$licence, 'first_name'], $list->refresh()->columns->map(fn (OwnListColumn $column): string => $column->key())->all());
        $this->assertSame(1, AuditEvent::query()->where('action', 'OwnList.updated')->count());
        $changed = AuditEvent::query()->where('action', 'list.columns_changed')->latest('id')->firstOrFail();
        $this->assertEquals([['columns' => ['old' => ['First name', 'Driving licence'], 'new' => ['Driving licence', 'First name']]], 'events'], [$changed->changes, $changed->category]);

        // What is wrong is said at the field.
        $page->mountAction('createOwnList')->setActionData(['name' => 'licences of the TEAM'])->set('mountedActions.0.data.columns', ['a' => ['column' => 'phone'], 'b' => ['column' => 'phone']])->callMountedAction()
            ->assertHasActionErrors(['name', 'columns.a.column', 'columns.b.column'])->unmountAction();
        $page->callAction('deleteOwnList')->assertSet('list', 'participants')->assertDontSee('Licences of the team');
        $this->assertFalse(OwnList::query()->whereKey($list->id)->exists());
    }

    /** The buttons above a list ask for it again and again while the page is drawn: it is read once for all of them. */
    public function test_the_page_does_not_read_an_own_list_for_every_button(): void
    {
        $this->actAs('administrator');
        $list = $this->list('Phones', ['first_name', 'phone']);
        $asked = 0;
        DB::listen(function (QueryExecuted $query) use (&$asked): void {
            $asked += (int) (preg_match('/from \S+own_lists. where \S+own_lists.\..id. =/', $query->sql) === 1);
        });
        Livewire::withQueryParams(['list' => (string) $list->id])->test(EventListsPage::class, ['record' => $this->event->id])->assertSee('Phones (3)');
        $this->assertGreaterThan(0, $asked);
        $this->assertLessThanOrEqual(6, $asked);
    }

    public function test_who_may_manage_own_lists(): void
    {
        $list = $this->list('Phones', ['first_name', 'phone']);
        foreach (['board' => true, 'health_officer' => false, 'leader' => false] as $role => $may) {
            $this->actAs($role, own: $role === 'leader');
            $page = Livewire::withQueryParams(['list' => (string) $list->id])->test(EventListsPage::class, ['record' => $this->event->id])->assertSee('Phones (3)');
            foreach (['createOwnList', 'editOwnList', 'deleteOwnList'] as $action) {
                $may ? $page->assertActionVisible($action) : $page->assertActionHidden($action);
            }
        }
        // Who may manage lists but sees no health data creates a confidential list, and is told that it is not shown to them.
        $this->actAs('board');
        Livewire::test(EventListsPage::class, ['record' => $this->event->id])->mountAction('createOwnList')
            ->setActionData(['name' => 'Emergency'])->set('mountedActions.0.data.columns', ['a' => ['column' => 'first_name'], 'b' => ['column' => 'emergency_contacts']])->callMountedAction()->assertHasNoActionErrors()
            ->assertSet('list', 'participants')->assertNotified('The list “Emergency” has been created.');
        $this->assertTrue(OwnList::query()->where('name', 'Emergency')->sole()->isConfidential());
    }

    public function test_without_children_there_is_no_column_for_legal_guardians(): void
    {
        $keys = fn (): array => array_keys(array_merge(...array_values(OwnLists::choices())));
        $this->assertContains('guardians', $keys());
        $list = $this->list('Guardians', ['first_name', 'guardians', 'guardian_phone']);
        Children::set(false, 'test');
        $this->assertNotContains('guardians', $keys());
        $this->assertSame(['First name'], $this->build($list)->headers);
        // What a list has already stays in the editor, apart from the others.
        $this->assertSame(['guardians', 'guardian_phone'], array_keys(OwnLists::choices($list)['Switched off at the moment']));
    }
}
