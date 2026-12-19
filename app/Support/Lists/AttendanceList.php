<?php

namespace App\Support\Lists;

use App\Models\Event;
use App\Models\FormField;
use App\Models\Group;
use App\Models\Participation;
use App\Models\Person;
use App\Support\Events\Organisers;
use App\Support\Forms\FormValue;
use App\Support\Forms\RegistrationAnswers;
use App\Support\People\PersonFields;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The attendance list of an event (V12): everybody who takes part, with a column to sign – as a PDF to print, and as
 * XLSX/CSV. The columns are chosen: details of the person (role, status, date of birth, age, gender, legal guardians,
 * phone, e-mail, address), custom fields the user may see (V8) and questions of the event – e.g. a proxy ("I authorise …
 * to vote for me"); they are the columns of own lists (ListColumns). Confidential questions (health, identity) are never on
 * it: the list goes round the room. Optionally one part per group of people (e.g. the groups of
 * a garden colony), with the members of the groups who are not registered, and empty rows for people who come unannounced.
 */
final readonly class AttendanceList
{
    public const array STANDARD = ['role', 'status', 'birth_date', 'age', 'gender', 'guardians', 'phone', 'email', 'address'];

    public const int MAX_BLANK = 50;

    public function __construct(private RegistrationAnswers $answers, private PersonFields $personFields) {}

    /**
     * The columns that can be chosen for the event: key => name. Keys: the standard ones, "field:<id>" for a custom field,
     * "question:<form>:<key>" for a question of the event.
     *
     * @return array<string, string>
     */
    public function columns(Event $event): array
    {
        $columns = [];
        foreach (self::STANDARD as $key) {
            if (ListColumns::shown($key, $event)) {
                $columns[$key] = ListColumns::label($key);
            }
        }
        foreach ($this->personFields->fields() as $field) {
            if (PersonFields::visibleNow($field, $event->id)) {
                $columns[ListColumns::ownField($field)] = $field->name;
            }
        }
        foreach ($this->questions($event) as $key => $question) {
            $columns[$key] = $question->labelText();
        }

        return $columns;
    }

    /**
     * @param  array{columns?: list<string>|null, groups?: list<int>, members?: bool, blank?: int}  $options  columns null or [] = only the role
     */
    public function build(Event $event, ?string $role = null, array $options = []): AttendanceTable
    {
        $available = $this->columns($event);
        $chosen = array_values(array_filter(array_unique($options['columns'] ?? []) ?: ['role'], fn (string $c) => isset($available[$c])));
        $groups = Group::query()->whereKey($options['groups'] ?? [])->orderBy('name')->get();
        $blank = max(0, min(self::MAX_BLANK, (int) ($options['blank'] ?? 0)));
        $participants = app(EventLists::class)->participants($event, $role);
        $headers = [(string) __('lists.no'), (string) __('lists.name'), ...array_map(fn (string $c) => $available[$c], $chosen), (string) __('calendar.attendance.signature')];

        /** @var list<array{title: string, registered: array<int, Participation>, others: list<Person>, blank: int}> $parts */
        $parts = [];
        if ($groups->isEmpty()) {
            $parts[] = ['title' => '', 'registered' => $participants->all(), 'others' => [], 'blank' => $blank];
        } else {
            $day = $event->starts_at->toDateString();
            $members = DB::table('group_memberships')->whereIn('group_id', $groups->modelKeys())
                ->where(fn ($q) => $q->whereNull('starts_on')->orWhereDate('starts_on', '<=', $day))->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $day))
                ->get(['group_id', 'person_id'])->groupBy('group_id')->map(fn (Collection $rows) => $rows->pluck('person_id')->map(fn ($id) => (int) $id)->unique()->all());
            $placed = [];
            foreach ($groups as $group) {
                $ids = $members->get($group->id, []);
                $in = $participants->filter(fn (Participation $p) => in_array($p->person_id, $ids, true))->values()->all();
                $others = ($options['members'] ?? false) ? $this->notRegistered($event, $ids) : [];
                $placed = [...$placed, ...$ids];
                $parts[] = ['title' => $group->name, 'registered' => $in, 'others' => $others, 'blank' => $blank];
            }
            $rest = $participants->reject(fn (Participation $p) => in_array($p->person_id, $placed, true))->values()->all();
            if ($rest !== []) {
                $parts[] = ['title' => (string) __('calendar.attendance.other'), 'registered' => $rest, 'others' => [], 'blank' => 0];
            }
        }
        $cells = $this->cells(new ListPeople($event, $participants, array_merge(...array_column($parts, 'others'))), $chosen);
        $sections = array_map(fn (array $part): array => ['title' => $part['title'], 'rows' => $this->rows($part['registered'], $part['others'], $cells, $part['blank'])], $parts);
        $grouped = $groups->isNotEmpty();
        $flat = [];
        foreach ($sections as $section) {
            foreach ($section['rows'] as $row) {
                $flat[] = $grouped ? [$section['title'], ...$row] : $row;
            }
        }

        return new AttendanceTable((string) __('lists.titles.attendance'), $grouped ? [(string) __('calendar.attendance.group'), ...$headers] : $headers, $flat, $sections, $headers, $this->subtitle($event));
    }

    /**
     * The questions of the event that may be on the list: not confidential, not a list of entries, visible to the user.
     *
     * @return array<string, FormField>
     */
    private function questions(Event $event): array
    {
        $questions = [];
        foreach ($event->roles()->pluck('role_key')->unique() as $role) {
            foreach ($this->answers->form($event, (string) $role)->fields ?? [] as $field) {
                if (! $field->isConfidential() && $field->type !== 'repeater' && EventLists::visibleQuestion($field, $event->id)) {
                    $questions[ListColumns::question($field)] = $field;
                }
            }
        }

        return $questions;
    }

    /**
     * What each chosen column shows for a participation (or for a person who is not registered: null).
     *
     * @param  list<string>  $chosen
     * @return list<\Closure(Person, Participation|null): string>
     */
    private function cells(ListPeople $people, array $chosen): array
    {
        $event = $people->event;
        $questions = $this->questions($event);
        $fields = $this->personFields->fields()->keyBy('id');

        return array_map(fn (string $column) => match (true) {
            isset(ListColumns::fixed()[$column]) => fn (Person $p, ?Participation $r): string => ListColumns::text($column, $people, $p, $r),
            // For the participants with the rights for this event; for members of a group who are not registered (they are
            // no people of the event) only with the rights for everybody.
            str_starts_with($column, 'field:') => fn (Person $p, ?Participation $r) => ($f = $fields->get((int) substr($column, 6))) !== null && ($r !== null || PersonFields::visibleNow($f))
                ? PersonFields::display($f, $people->value($f, $p)) : '',
            default => function (Person $p, ?Participation $r) use ($column, $questions, $people): string {
                $question = $questions[$column] ?? null;
                if ($question === null || $r === null || $people->questions($r->role_key)?->id !== $question->form_id) {
                    return '';
                }

                return FormValue::text($question, $people->answers($r)[$question->key] ?? null, names: $people->names(null, $question)) ?? '';
            },
        }, $chosen);
    }

    /**
     * @param  array<int, Participation>  $participants
     * @param  list<Person>  $others  people who are not registered
     * @param  list<\Closure(Person, Participation|null): string>  $cells
     * @return list<list<string>>
     */
    private function rows(array $participants, array $others, array $cells, int $blank): array
    {
        $rows = [];
        $number = 0;
        $entries = [...array_map(fn (Participation $p) => [$p->person, $p], $participants), ...array_map(fn (Person $p) => [$p, null], $others)];
        foreach ($entries as [$person, $participation]) {
            if ($person === null) {
                continue;
            }
            $rows[] = [(string) ++$number, $person->last_name.' '.$person->first_name, ...array_map(fn (\Closure $cell) => $cell($person, $participation), $cells), ''];
        }
        for ($i = 0; $i < $blank; $i++) {
            $rows[] = [(string) ++$number, '', ...array_fill(0, count($cells), ''), ''];
        }

        return $rows;
    }

    /**
     * Members of a group who are not registered for the event (no participation that takes part), by name.
     *
     * @param  array<int, int>  $ids
     * @return list<Person>
     */
    private function notRegistered(Event $event, array $ids): array
    {
        $taking = Participation::query()->where('event_id', $event->id)->whereIn('status', EventLists::STATUSES)->pluck('person_id')->map(fn ($id) => (int) $id)->all();

        return array_values(Person::query()->whereKey(array_diff($ids, $taking))->whereNull('anonymised_at')->with(['contactPoints', 'guardians'])
            ->orderBy('last_name')->orderBy('first_name')->get()->all());
    }

    private function subtitle(Event $event): string
    {
        $parts = [$event->title, $event->starts_at->isoFormat('LLL'), (string) $event->getAttribute('location')];
        if (($organiser = Organisers::name($event)) !== null) {
            $parts[] = __('calendar.organiser.label').': '.$organiser;
        }

        return implode(' · ', array_filter($parts, fn (string $p) => trim($p) !== ''));
    }
}
