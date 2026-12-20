<?php

namespace App\Support\Lists;

use App\Models\Event;
use App\Models\EventDivision;
use App\Models\Form;
use App\Models\FormField;
use App\Models\Participation;
use App\Models\Person;
use App\Models\PersonField;
use App\Support\Forms\Forms;
use App\Support\Forms\FormsOfPeople;
use App\Support\Forms\FormValue;
use App\Support\Forms\RegistrationAnswers;
use App\Support\People\MemberDates;
use App\Support\People\PersonFields;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The people of a list of an event with what a list shows of them: their forms, their answers to the questions of the event, their own fields. Each is
 * read at once for everybody when it is first asked for – as many queries for fifty people as for five.
 *
 * @phpstan-import-type Dates from MemberDates
 */
final class ListPeople
{
    /** Their forms (App\Support\Forms\Forms), read together. */
    public readonly Forms $forms;

    private readonly FormsOfPeople $read;

    /** @var array<int, Person> by id */
    private array $people = [];

    /** @var array<string, Form|null> role => the form of its questions */
    private array $questions = [];

    /** @var array<int, array{values: array<string, mixed>, own: bool, family: bool}>|null id of the participation => answers to the questions of the event */
    private ?array $answers = null;

    /** @var array<int, array<int, mixed>> field id => person id => value */
    private array $values = [];

    /** @var array<int, string>|null id of the participation => its groups, rooms and duties */
    private ?array $units = null;

    /** @var array<string, array<string, string>> the names in the answers to a question for a person */
    private array $names = [];

    /** @var array<int, Dates>|null by person: since when and until when they are members */
    private ?array $memberDates = null;

    /**
     * @param  Collection<int, Participation>  $participations  with their people (EventLists::participants())
     * @param  array<array-key, Person>  $others  people on the list who are not registered
     */
    public function __construct(public readonly Event $event, public readonly Collection $participations, array $others = [])
    {
        foreach ([...$participations->map(fn (Participation $participation): ?Person => $participation->person)->all(), ...$others] as $person) {
            if ($person !== null) {
                $this->people[$person->id] = $person;
            }
        }
        $this->read = new FormsOfPeople($this->people);
        $this->forms = app(Forms::class)->forPeople($this->read);
    }

    /** @return list<string> the roles of the people on the list */
    public function roles(): array
    {
        return array_values(array_unique($this->participations->map(fn (Participation $participation): string => $participation->role_key)->all()));
    }

    /** The questions the registration with this role asks; null when it asks none. */
    public function questions(string $role): ?Form
    {
        if (! array_key_exists($role, $this->questions)) {
            $this->questions[$role] = app(RegistrationAnswers::class)->form($this->event, $role);
        }

        return $this->questions[$role];
    }

    /** @return array<string, mixed> the answers of the participant to the questions of its role, those of the family included */
    public function answers(Participation $participation): array
    {
        return $this->answer($participation)['values'] ?? [];
    }

    /**
     * Whether anybody has answered this question for the participant at all, also with nothing – not for who was registered by the team or came along from an
     * earlier event: nobody has asked them yet. A question for the family counts as answered with the brother or sister.
     */
    public function answered(Participation $participation, FormField $question): bool
    {
        $answer = $this->answer($participation);

        return $answer !== null && ($answer['own'] || ($question->scope === 'family' && $answer['family']));
    }

    /** @return array{values: array<string, mixed>, own: bool, family: bool}|null */
    private function answer(Participation $participation): ?array
    {
        if ($this->answers === null) {
            foreach ($this->roles() as $role) {
                $this->questions($role);
            }
            $this->answers = app(RegistrationAnswers::class)->valuesOfMany($this->event, $this->participations, $this->questions);
        }

        return $this->answers[$participation->id] ?? null;
    }

    /**
     * Since when and until when the person is a member, worked out from the memberships.
     *
     * @return Dates
     */
    public function memberDates(Person $person): array
    {
        $this->memberDates ??= MemberDates::forPeople(array_keys($this->people));

        return $this->memberDates[$person->id] ?? MemberDates::NEVER;
    }

    /** @return list<int> ids of the groups the person is a member of today */
    public function groups(Person $person): array
    {
        return $this->read->groups($person);
    }

    /** The value of the person in an own field; null without one, also when the field is not for the person (P8). */
    public function value(PersonField $field, Person $person): mixed
    {
        $this->values[$field->id] ??= array_map(fn (array $values): mixed => $values[$field->id] ?? null, app(PersonFields::class)->valuesOfMany(array_keys($this->people), collect([$field])));

        return $this->values[$field->id][$person->id] ?? null;
    }

    /**
     * The groups, rooms and duties the participant has a place in: "Red" – with several divisions one per line, each with its name ("Rooms: Room 3").
     */
    public function units(Participation $participation): string
    {
        if ($this->units === null) {
            $places = [];
            $rows = DB::table('event_unit_members')->join('event_units', 'event_units.id', '=', 'event_unit_members.event_unit_id')
                ->join('event_divisions', 'event_divisions.id', '=', 'event_unit_members.event_division_id')->where('event_divisions.event_id', $this->event->id)
                ->orderBy('event_divisions.sort')->orderBy('event_divisions.id')->get(['event_unit_members.participation_id', 'event_units.name as unit', 'event_divisions.name as division']);
            $several = EventDivision::query()->where('event_id', $this->event->id)->count() > 1;
            foreach ($rows as $row) {
                $unit = is_string($row->unit) ? $row->unit : '';
                $places[is_numeric($row->participation_id) ? (int) $row->participation_id : 0][] = $several && is_string($row->division) ? $row->division.': '.$unit : $unit;
            }
            $this->units = array_map(fn (array $names): string => implode("\n", $names), $places);
        }

        return $this->units[$participation->id] ?? '';
    }

    /** The answer of somebody to a question of a person form, for a list: "Still missing" also while there is no answer to the form at all. */
    public function formCell(Form $form, FormField $field, Person $person): string
    {
        $response = $this->forms->current($form, $person);

        return $response === null ? (string) __('forms.status.missing') : FormValue::cell($field, $response->values[$field->key] ?? null, names: $this->names($form, $field));
    }

    /** The answer of a participant to a question of the event, for a list; "–" for a role that is not asked. */
    public function questionCell(FormField $field, Participation $participation): string
    {
        $form = $this->questions($participation->role_key);

        return $form === null || $form->id !== $field->form_id ? '–' : FormValue::cell($field, $this->answers($participation)[$field->key] ?? null, names: $this->names(null, $field));
    }

    /**
     * The names of the people in all answers to a question for a person, read at once.
     *
     * @param  Form|null  $form  a person form; null: a question of the event
     * @return array<string, string>
     */
    public function names(?Form $form, FormField $field): array
    {
        if ($field->type !== 'person') {
            return [];
        }

        return $this->names[$field->form_id.':'.$field->key] ??= FormValue::names($form !== null
            ? array_map(fn (Person $person): mixed => $this->forms->current($form, $person)?->values[$field->key] ?? null, $this->people)
            : $this->participations->map(fn (Participation $participation): mixed => $this->questions($participation->role_key)?->id === $field->form_id ? ($this->answers($participation)[$field->key] ?? null) : null));
    }
}
