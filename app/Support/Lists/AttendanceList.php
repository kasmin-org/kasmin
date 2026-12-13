<?php

namespace App\Support\Lists;

use App\Models\Event;
use App\Models\EventRole;
use App\Models\Form;
use App\Models\FormField;
use App\Models\Group;
use App\Models\Participation;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\PersonFieldValue;
use App\Support\Api\ApiContext;
use App\Support\Auth\Permissions;
use App\Support\Events\Organisers;
use App\Support\Forms\FormValue;
use App\Support\Forms\RegistrationAnswers;
use App\Support\People\CoreFields;
use App\Support\People\PersonFields;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The attendance list of an event (V12): everybody who takes part, with a column to sign – as a PDF to print, and as
 * XLSX/CSV. The columns are chosen: details of the person (role, status, date of birth, age, gender, legal guardians,
 * phone, e-mail, address), custom fields the user may see (V8) and questions of the event – e.g. a proxy ("I authorise …
 * to vote for me"). Questions marked "Attendance list" in the form are columns by default. Confidential questions (health,
 * identity) are never on it: the list goes round the room. Optionally one part per group of people (e.g. the groups of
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
        // 243A: a fixed field hidden in the administration is no column (the age follows the date of birth), as in the list of people.
        $fixed = ['birth_date' => 'birth_date', 'age' => 'birth_date', 'gender' => 'gender', 'phone' => 'mobile', 'address' => 'address'];
        foreach (self::STANDARD as $key) {
            if (isset($fixed[$key]) && ! CoreFields::shownInAdmin($fixed[$key])) {
                continue;
            }
            // The address is on the person page, not on the lists of an event: only with the area People for this event.
            if ($key !== 'address' || self::mayPeople($event)) {
                $columns[$key] = (string) __('calendar.attendance.columns.'.$key);
            }
        }
        foreach ($this->personFields->fields() as $field) {
            if (PersonFields::visibleNow($field, $event->id)) {
                $columns['field:'.$field->id] = $field->name;
            }
        }
        foreach ($this->questions($event) as $key => $question) {
            $columns[$key] = $question->labelText();
        }

        return $columns;
    }

    /** Whether whoever asks now may see the people of the event (People: view, also for the own events; via the API people:read). */
    private static function mayPeople(Event $event): bool
    {
        if (ApiContext::token() !== null) {
            return ApiContext::allows('people:read');
        }
        $user = auth()->user();

        return ! $user instanceof Person || Permissions::allowsEvent($user, $event->id, 'view', 'people');
    }

    /** @return list<string> the role and the questions marked for the attendance list (e.g. the proxy) */
    public function defaults(Event $event): array
    {
        $marked = array_keys(array_filter($this->questions($event), fn (FormField $f) => in_array('attendance', $f->list_use ?? [], true)));

        return ['role', ...$marked];
    }

    /**
     * @param  array{columns?: list<string>|null, groups?: list<int>, members?: bool, blank?: int}  $options  columns null or [] = the defaults
     */
    public function build(Event $event, ?string $role = null, array $options = []): AttendanceTable
    {
        $available = $this->columns($event);
        $chosen = array_values(array_filter(array_unique($options['columns'] ?? []) ?: $this->defaults($event), fn (string $c) => isset($available[$c])));
        $groups = Group::query()->whereKey($options['groups'] ?? [])->orderBy('name')->get();
        $blank = max(0, min(self::MAX_BLANK, (int) ($options['blank'] ?? 0)));
        $participants = app(EventLists::class)->participants($event, $role);
        $headers = [(string) __('lists.no'), (string) __('lists.name'), ...array_map(fn (string $c) => $available[$c], $chosen), (string) __('calendar.attendance.signature')];
        $cells = $this->cells($event, $chosen);

        $sections = [];
        if ($groups->isEmpty()) {
            $sections[] = ['title' => '', 'rows' => $this->rows($participants->all(), [], $cells, $blank)];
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
                $sections[] = ['title' => $group->name, 'rows' => $this->rows($in, $others, $cells, $blank)];
            }
            $rest = $participants->reject(fn (Participation $p) => in_array($p->person_id, $placed, true))->values()->all();
            if ($rest !== []) {
                $sections[] = ['title' => (string) __('calendar.attendance.other'), 'rows' => $this->rows($rest, [], $cells, 0)];
            }
        }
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
                    $questions['question:'.$field->form_id.':'.$field->key] = $field;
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
    private function cells(Event $event, array $chosen): array
    {
        $questions = $this->questions($event);
        $fields = $this->personFields->fields()->keyBy('id');
        $points = fn (Person $p, string $type) => (string) $p->contactPoints->firstWhere('type', $type)?->value;
        $values = [];
        $stored = $all = $registered = null;
        $fieldValue = function (Person $person, PersonField $field) use (&$values, &$stored, &$all, &$registered, $event): string {
            // The stored values of everybody of the event at once, not one query per person (0.39.1).
            $registered ??= Participation::query()->where('event_id', $event->id)->pluck('person_id')->map(fn ($id) => (int) $id)->flip();
            $stored ??= PersonFieldValue::query()->whereIn('person_id', Participation::query()->where('event_id', $event->id)->select('person_id'))->applying()->orderBy('id')->get()->groupBy('person_id');
            $all ??= $this->personFields->fields(true)->keyBy('id');
            if (! isset($values[$person->id])) {
                $rows = $registered->has($person->id) ? $stored->get($person->id, collect()) : PersonFieldValue::query()->where('person_id', $person->id)->applying()->orderBy('id')->get();
                $values[$person->id] = $this->personFields->values($person, $rows, $all);
            }

            return PersonFields::display($field, $values[$person->id][$field->id] ?? null);
        };
        // Shared by the closures of all question columns: objects, as the arrow function below copies arrays.
        /** @var \ArrayObject<string, Form|null> $forms */
        $forms = new \ArrayObject;
        /** @var \ArrayObject<int, array<string, mixed>> $answers */
        $answers = new \ArrayObject;

        return array_map(fn (string $column) => match (true) {
            $column === 'role' => fn (Person $p, ?Participation $r) => $r !== null ? EventRole::nameIn($event, $r->role_key) : '', // its name (V4)
            $column === 'status' => fn (Person $p, ?Participation $r) => $r !== null ? (string) __('events.status.'.$r->status) : (string) __('calendar.attendance.not_registered'),
            $column === 'birth_date' => fn (Person $p) => $p->birth_date?->isoFormat('L') ?? '',
            $column === 'age' => fn (Person $p) => (string) ($p->ageAt($event->ageReferenceDate()) ?? ''),
            $column === 'gender' => fn (Person $p) => ($g = (string) $p->getAttribute('gender')) !== '' ? (string) __('admin.genders.'.$g) : '',
            $column === 'guardians' => fn (Person $p) => $p->guardians->map->fullName()->implode(', '),
            $column === 'phone' => fn (Person $p) => $points($p, 'phone'),
            $column === 'email' => fn (Person $p) => $points($p, 'email'),
            $column === 'address' => fn (Person $p) => str_replace("\n", ', ', $p->addressLines()),
            // For the participants with the rights for this event; for members of a group who are not registered (they are
            // no people of the event) only with the rights for everybody.
            str_starts_with($column, 'field:') => fn (Person $p, ?Participation $r) => ($f = $fields->get((int) substr($column, 6))) !== null && ($r !== null || PersonFields::visibleNow($f))
                ? $fieldValue($p, $f) : '',
            default => function (Person $p, ?Participation $r) use ($column, $questions, $event, $forms, $answers): string {
                $question = $questions[$column] ?? null;
                if ($question === null || $r === null) {
                    return '';
                }
                $forms[$r->role_key] ??= $this->answers->form($event, $r->role_key);
                $form = $forms[$r->role_key];

                if ($form === null || $form->id !== $question->form_id) {
                    return '';
                }
                // The answers of a registration once for all its question columns, not once per column (0.39.1).
                $answers[$r->id] ??= $this->answers->values($r, $form);

                return FormValue::text($question, $answers[$r->id][$question->key] ?? null) ?? '';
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
