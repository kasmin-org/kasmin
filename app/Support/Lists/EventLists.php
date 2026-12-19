<?php

namespace App\Support\Lists;

use App\Models\Event;
use App\Models\EventDivision;
use App\Models\EventRole;
use App\Models\Form;
use App\Models\FormField;
use App\Models\FormResponse;
use App\Models\Membership;
use App\Models\Participation;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\PersonFieldValue;
use App\Support\Auth\Permissions;
use App\Support\Events\Bus;
use App\Support\Events\Divisions;
use App\Support\Forms\Forms;
use App\Support\Forms\FormValue;
use App\Support\Forms\RegistrationAnswers;
use App\Support\People\CoreFields;
use App\Support\People\EventMemberships;
use App\Support\People\PersonFields;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Lists of an event (EC03, SF25, SF15, SF19a). Lists from the safety sheet are for the safety role and administrators only
 * (SF20); which fields appear where is set per form field ("list use").
 */
class EventLists
{
    /** Key => confidential. */
    public const LISTS = [
        'participants' => false, 'attendance' => false, 'figures' => false, 'contacts' => false, 'bus' => false, 'not_on_bus' => false, 'groups' => false, 'birthdays' => false, 'answers' => false, 'missing' => false,
        'emergency' => true, 'kitchen' => true, 'medical' => true, 'medication' => true, 'insurance' => true, 'swimmers' => true, 'consents' => true, 'changes' => true,
        'event_members' => false, // V3
    ];

    /** Participants that take part. */
    public const STATUSES = ['registered', 'confirmed', 'attended'];

    public function __construct(private readonly Forms $forms, private readonly RegistrationAnswers $answers) {}

    /** Without an event: whether there is any event for which the list may be seen. */
    public static function mayView(Person $user, string $key, ?int $eventId = null): bool
    {
        if (! array_key_exists($key, self::LISTS)) {
            return false;
        }

        $area = self::LISTS[$key] ? 'safety' : 'events';
        if (Permissions::allows($user, $area)) {
            return true;
        }
        $own = Permissions::ownEvents($user, $area);

        return $eventId === null ? $own !== [] : in_array($eventId, $own, true);
    }

    public static function mayViewSafety(Person $user, ?int $eventId = null): bool
    {
        return $eventId === null ? Permissions::allows($user, 'safety') : Permissions::allowsEvent($user, $eventId, 'view', 'safety');
    }

    /** Whether the person logged in sees any list of the event: it may view the event, or at least its health data. */
    public static function mayViewAny(int $eventId): bool
    {
        return Permissions::currentEvent($eventId) || Permissions::currentEvent($eventId, area: 'safety');
    }

    /**
     * The events of which the person logged in sees any list.
     *
     * @return Builder<Event>
     */
    public static function events(): Builder
    {
        $events = Permissions::restriction();
        $safety = Permissions::restriction('safety');

        return Event::query()->when($events !== null && $safety !== null, fn (Builder $query) => $query->whereIn('events.id', [...$events ?? [], ...$safety ?? []]));
    }

    /**
     * Whether the list has a basis in the event; one that has none is not offered and cannot be opened: the bus only where one is booked, the
     * members for the duration only where a role makes people members.
     */
    public static function applies(string $key, Event $event): bool
    {
        return match ($key) {
            'bus', 'not_on_bus' => Bus::booked($event),
            'event_members' => $event->roles->contains(fn (EventRole $role) => $role->event_membership_type_id !== null),
            default => true,
        };
    }

    /** @return list<string> the lists the person may see; of one event only those that apply to it */
    public static function keysFor(Person $user, ?Event $event = null): array
    {
        return array_values(array_filter(array_keys(self::LISTS), fn (string $key) => self::mayView($user, $key, $event?->id) && ($event === null || self::applies($key, $event))));
    }

    /**
     * @param  list<int|string>  $fields  custom fields (ids or internal keys) as further columns of the list of participants;
     *                                    only fields the user (or the token) may see are added
     */
    public function build(Event $event, string $key, ?string $role = null, array $fields = []): ListTable
    {
        $participants = $this->participants($event, $role);

        return match ($key) {
            'participants' => $this->participantList($event, $participants, $this->customFields($fields, $event->id)),
            'attendance' => app(AttendanceList::class)->build($event, $role), // with chosen columns: AttendanceList::build() (V12)
            'figures' => $this->figures($event, $participants),
            'contacts' => $this->contacts($participants),
            'bus', 'not_on_bus' => $this->bus($participants, $key === 'bus'),
            'groups' => $this->groups($event),
            'birthdays' => $this->birthdays($event, $participants),
            'answers' => $this->answers($participants),
            'missing' => $this->missing($participants),
            'emergency' => $this->emergency($event, $participants),
            'kitchen' => $this->fields($event, $participants, $key, fn (FormField $f) => in_array('kitchen', $f->list_use ?? [], true), onlyFilled: true),
            'medical' => $this->fields($event, $participants, $key, fn (FormField $f) => in_array('medical', $f->list_use ?? [], true) && $f->type !== 'repeater', onlyFilled: false),
            'medication' => $this->medication($event, $participants),
            'insurance' => $this->fields($event, $participants, $key, fn (FormField $f) => in_array('insurance', $f->list_use ?? [], true), onlyFilled: false),
            'swimmers' => $this->fields($event, $participants, $key, fn (FormField $f) => $f->key === 'swimmer' || in_array('swimmers', $f->list_use ?? [], true), onlyFilled: false),
            'consents' => $this->fields($event, $participants, $key, fn (FormField $f) => $f->type === 'consent', onlyFilled: false),
            'changes' => $this->changes($event, $participants),
            'event_members' => $this->eventMembers($event, $participants),
            default => throw new InvalidArgumentException('Unknown list '.$key),
        };
    }

    /**
     * @param  list<int>|null  $people  only these people (the camp folder in blocks, 0.49)
     * @return Collection<int, Participation>
     */
    public function participants(Event $event, ?string $role = null, ?array $people = null): Collection
    {
        return Participation::query()->where('event_id', $event->id)->whereIn('status', self::STATUSES)
            ->when($role !== null && $role !== '', fn ($q) => $q->where('role_key', $role))
            ->when($people !== null, fn ($q) => $q->whereIntegerInRaw('person_id', $people ?? []))
            ->with(['event', 'person.guardians.contactPoints', 'person.guardians.emergencyContacts', 'person.contactPoints', 'person.emergencyContacts'])->get()
            ->filter(fn (Participation $p) => $p->person !== null)
            ->sortBy(fn (Participation $p) => mb_strtolower($p->person?->last_name.' '.$p->person?->first_name))->values();
    }

    /** @return list<Form> the forms with health data (N4: before, the forms with emergency contacts), for the lists of the safety role */
    public function safetyForms(): array
    {
        return array_values(Form::withSetting('health_data')->with('fields')->get()->all());
    }

    /** @return list<Form> the forms asked for for events (N4): the list "Still missing" and its reminder */
    public function trackedForms(): array
    {
        return array_values(Form::withSetting('track_missing')->with('fields')->get()->all());
    }

    /**
     * Fields changed since the person's last event before this one; null without an earlier version to compare with.
     *
     * @return list<string>|null
     */
    public function changedSince(Form $form, Person $person, Event $event): ?array
    {
        $last = Participation::query()->where('person_id', $person->id)->where('event_id', '!=', $event->id)->whereIn('participations.status', self::STATUSES)
            ->join('events', 'events.id', '=', 'participations.event_id')->where('events.ends_at', '<', $event->starts_at)->max('events.ends_at');
        if ($last === null) {
            return null;
        }
        $before = FormResponse::query()->where('form_id', $form->id)->where('person_id', $person->id)->where('created_at', '<=', Carbon::parse((string) $last))->latest('id')->first();
        $now = $this->forms->current($form, $person);
        if ($before === null || $now === null) {
            return null;
        }
        $changed = [];
        foreach ($form->fields as $field) {
            if (! FormValue::same($before->values[$field->key] ?? null, $now->values[$field->key] ?? null)) {
                $changed[] = $field->key;
            }
        }

        return $changed;
    }

    /**
     * The custom fields chosen as columns (V8), in their order; fields the user may not see are left out.
     *
     * @param  list<int|string>  $refs
     * @return EloquentCollection<int, PersonField>
     */
    public function customFields(array $refs, ?int $eventId = null): EloquentCollection
    {
        if ($refs === []) {
            return new EloquentCollection;
        }
        $refs = array_map(strval(...), $refs);

        return app(PersonFields::class)->fields()->filter(fn (PersonField $f) => (in_array((string) $f->id, $refs, true) || in_array($f->key, $refs, true)) && PersonFields::visibleNow($f, $eventId))->values();
    }

    /**
     * @param  Collection<int, Participation>  $participants
     * @param  EloquentCollection<int, PersonField>  $fields
     */
    private function participantList(Event $event, Collection $participants, EloquentCollection $fields): ListTable
    {
        $service = app(PersonFields::class);
        $byId = $fields->keyBy('id');
        $values = $fields->isEmpty() ? collect() : PersonFieldValue::query()->whereIn('person_field_id', $fields->modelKeys())->whereIn('person_id', $participants->pluck('person_id'))->applying()->orderBy('id')->get()->groupBy('person_id');
        $rows = [];
        foreach ($participants as $i => $p) {
            $row = [(string) ($i + 1), $this->person($p)->last_name, $this->person($p)->first_name, $this->gender($this->person($p)), $this->date($this->person($p)->birth_date), (string) ($this->person($p)->ageAt($event->ageReferenceDate()) ?? '–'),
                $p->roleName(), (string) __('events.status.'.$p->status), $this->person($p)->guardians->map->fullName()->implode(', ')];
            if ($fields->isNotEmpty()) {
                $own = $service->values($this->person($p), $values->get($p->person_id, collect()), $byId);
                foreach ($fields as $field) {
                    $row[] = PersonFields::display($field, $own[$field->id] ?? null) ?: '–';
                }
            }
            $rows[] = $row;
        }

        return $this->table('participants', [__('lists.no'), CoreFields::label('last_name'), CoreFields::label('first_name'), CoreFields::label('gender'), CoreFields::label('birth_date'), __('admin.person.age'), __('admin.event.role'), __('admin.event.status'), __('people.guardianship.title'), ...$fields->map(fn (PersonField $f) => $f->name)->all()], $rows,
            fixed: [3 => 'gender', 4 => 'birth_date', 5 => 'birth_date']);
    }

    /**
     * Members for the duration of the event (V3): everybody in a role that makes non-members members, with the membership
     * (or that the person is a member already) and who consented when, with the text as it was shown – instead of a list on paper.
     *
     * @param  Collection<int, Participation>  $participants
     */
    private function eventMembers(Event $event, Collection $participants): ListTable
    {
        $roles = $event->roles()->whereNotNull('event_membership_type_id')->pluck('role_key')->all();
        $listed = $participants->filter(fn (Participation $p) => in_array($p->role_key, $roles, true))->values();
        $memberships = Membership::query()->whereIn('participation_id', $listed->pluck('id'))->with('type')->get()->keyBy('participation_id');
        $by = Person::query()->whereIn('id', $listed->pluck('membership_consent_by_id')->filter()->unique())->get()->keyBy('id');
        $rows = [];
        foreach ($listed as $i => $p) {
            $m = $memberships->get($p->id);
            $membership = $m !== null ? $m->type?->label().', '.$this->date($m->getAttribute('starts_on')).' – '.$this->date($m->getAttribute('ends_on'))
                : (EventMemberships::isMember($p->person_id, $event->starts_at) ? (string) __('event_memberships.list_member') : (string) __('event_memberships.list_none'));
            // Review rollen, RL8: a membership without a consent (special cases: the yearly membership ends before the first day,
            // the role gets its type later, a place offered and accepted …) is marked, so that the consent can be asked for.
            $consent = $p->membership_consent_at?->isoFormat('L LT') ?? ($m !== null ? (string) __('event_memberships.list_consent_missing') : '–');
            $rows[] = [(string) ($i + 1), $this->person($p)->fullName(), $p->roleName(), $membership,
                $consent, $by->get((int) $p->membership_consent_by_id)?->fullName() ?? '–', $p->membership_consent_text ?? '–'];
        }

        return $this->table('event_members', [__('lists.no'), __('lists.name'), __('admin.event.role'), __('event_memberships.list_membership'), __('event_memberships.list_consent'),
            __('event_memberships.list_consent_by'), __('event_memberships.list_consent_text')], $rows);
    }

    /**
     * Figures for the team meeting (ST05): roles by gender, new and returning people, waitlist. Counts only.
     *
     * @param  Collection<int, Participation>  $participants
     */
    private function figures(Event $event, Collection $participants): ListTable
    {
        $genders = ['female', 'male', 'diverse', 'unspecified'];
        $before = $event->event_series_id === null ? collect() : Participation::query()->whereIn('person_id', $participants->pluck('person_id'))->whereIn('status', self::STATUSES)
            ->whereHas('event', fn ($q) => $q->where('event_series_id', $event->event_series_id)->where('starts_at', '<', $event->starts_at))->pluck('person_id')->unique();
        $rows = [];
        foreach ($participants->groupBy('role_key') as $role => $group) {
            $count = fn (string $gender) => (string) $group->filter(fn (Participation $p) => ($this->person($p)->getAttribute('gender') ?: 'unspecified') === $gender)->count();
            $returning = $group->filter(fn (Participation $p) => $before->contains($p->person_id))->count();
            $waiting = Participation::query()->where('event_id', $event->id)->where('role_key', $role)->where('status', 'waitlist')->count();
            $rows[] = [EventRole::nameIn($event, (string) $role), ...array_map($count, $genders), (string) $group->count(), (string) $returning, (string) ($group->count() - $returning), (string) $waiting];
        }
        $rows[] = [(string) __('lists.total'), ...array_map(fn (int $i) => (string) array_sum(array_map(fn (array $r) => (int) $r[$i], $rows)), range(1, 8))];

        return $this->table('figures', [__('admin.event.role'), ...array_map(fn (string $g) => __('admin.genders.'.$g), $genders), __('lists.total'), __('lists.returning'), __('lists.new'), __('admin.event.waitlist_position')], $rows,
            fixed: [1 => 'gender', 2 => 'gender', 3 => 'gender', 4 => 'gender']);
    }

    private function gender(Person $person): string
    {
        $gender = (string) $person->getAttribute('gender');

        return $gender === '' ? '–' : (string) __('admin.genders.'.$gender);
    }

    /** @param  Collection<int, Participation>  $participants */
    private function contacts(Collection $participants): ListTable
    {
        $rows = [];
        foreach ($participants as $p) {
            $person = $this->person($p);
            $guardians = $person->guardians;
            foreach ($guardians->isEmpty() ? [$person] : $guardians as $contact) {
                $rows[] = [$person->fullName(), $contact->is($person) ? '–' : $contact->fullName(), $this->points($contact, 'phone'), $this->points($contact, 'email')];
            }
        }

        return $this->table('contacts', [__('lists.name'), __('forms.legal_guardian'), __('lists.phone'), __('lists.email')], $rows, fixed: [2 => 'mobile']);
    }

    /** Groups, rooms and duties of the event with their people (EC04). */
    private function groups(Event $event): ListTable
    {
        $service = app(Divisions::class);
        $rows = [];
        foreach (EventDivision::query()->where('event_id', $event->id)->orderBy('sort')->with('units')->get() as $division) {
            $people = $service->people($division);
            $placed = $service->placed($division);
            foreach ($division->units as $unit) {
                foreach ($people->filter(fn (Participation $p) => ($placed[$p->id] ?? null) === $unit->id) as $p) {
                    $person = $this->person($p);
                    $rows[] = [$division->name, $unit->name.($unit->note ? ' – '.$unit->note : ''), $person->fullName(), (string) ($person->ageAt($event->starts_at) ?? '–'), $this->gender($person), $p->roleName()];
                }
            }
        }

        return $this->table('groups', [__('events.divisions.division'), __('events.divisions.unit'), __('lists.name'), __('admin.person.age'), CoreFields::label('gender'), __('admin.event.role')], $rows,
            fixed: [3 => 'birth_date', 4 => 'gender']);
    }

    /**
     * Who takes the bus, with boxes to tick for both journeys – or who does not (45): whom the team need not wait for, and whom to call.
     *
     * @param  Collection<int, Participation>  $participants
     */
    private function bus(Collection $participants, bool $rides): ListTable
    {
        $rows = [];
        foreach ($participants->filter(fn (Participation $p) => $p->bus === $rides)->values() as $i => $p) {
            $person = $this->person($p);
            $guardian = $person->guardians->first();
            $rows[] = [(string) ($i + 1), $person->fullName(), $guardian?->fullName() ?? '–', $this->points($guardian ?? $person, 'phone'), ...($rides ? ['☐', '☐'] : [])];
        }

        return $this->table($rides ? 'bus' : 'not_on_bus', [__('lists.no'), __('lists.name'), __('forms.legal_guardian'), __('lists.phone'), ...($rides ? [__('lists.outward'), __('lists.return')] : [])], $rows, fixed: [3 => 'mobile']);
    }

    /** @param  Collection<int, Participation>  $participants */
    private function birthdays(Event $event, Collection $participants): ListTable
    {
        $rows = [];
        for ($day = $event->starts_at->copy()->startOfDay(); $day->lte($event->ends_at); $day->addDay()) {
            foreach ($participants as $p) {
                $birth = $this->person($p)->birth_date;
                // Born on 29 February: celebrated on 1 March in other years.
                $celebrated = $birth?->format('m-d') === '02-29' && ! $day->isLeapYear() ? '03-01' : $birth?->format('m-d');
                if ($celebrated === $day->format('m-d')) {
                    $rows[] = [$this->date($day), $this->person($p)->fullName(), (string) ($day->year - $birth->year)];
                }
            }
        }

        return $this->table('birthdays', [__('lists.date'), __('lists.name'), __('lists.turns')], $rows);
    }

    /**
     * All non-confidential answers of the forms without health data, e.g. how somebody arrives.
     *
     * @param  Collection<int, Participation>  $participants
     */
    private function answers(Collection $participants): ListTable
    {
        $columns = [];
        foreach (Form::query()->where('kind', 'person')->where('active', true)->where('health_data', false)->orderBy('sort')->with('fields')->get() as $form) {
            foreach ($form->fields->reject(fn (FormField $f) => $f->isConfidential()) as $field) {
                $columns[] = [$form, $field];
            }
        }
        // Questions of the event (FB04); confidential answers are not on this list.
        $questions = [];
        $forms = [];
        foreach ($participants as $p) {
            $forms[$p->role_key] ??= $p->event !== null ? $this->answers->form($p->event, $p->role_key) : null;
            foreach ($forms[$p->role_key]?->fields->reject(fn (FormField $f) => $f->isConfidential() || ! self::visibleQuestion($f, $p->event_id)) ?? [] as $field) {
                $questions[$field->form_id.':'.$field->key] = $field;
            }
        }
        $rows = [];
        foreach ($participants as $p) {
            $row = [$this->person($p)->fullName()];
            $answers = isset($forms[$p->role_key]) ? $this->answers->values($p, $forms[$p->role_key]) : [];
            foreach ($questions as $field) {
                $row[] = $field->form_id === $forms[$p->role_key]?->id ? (FormValue::text($field, $answers[$field->key] ?? null) ?? '–') : '–';
            }
            foreach ($columns as [$form, $field]) {
                $row[] = FormValue::text($field, $this->forms->current($form, $this->person($p))->values[$field->key] ?? null) ?? '–';
            }
            $rows[] = $row;
        }

        return $this->table('answers', [__('lists.name'), ...array_values(array_map(fn (FormField $f) => $f->labelText(), $questions)), ...array_map(fn (array $c) => $c[1]->labelText(), $columns)], $rows);
    }

    /**
     * "Still missing" (SF19a): no values, only the status.
     *
     * @param  Collection<int, Participation>  $participants
     */
    private function missing(Collection $participants): ListTable
    {
        $rows = [];
        $forms = $this->trackedForms();
        foreach ($participants as $p) {
            foreach ($forms as $form) {
                $status = $this->forms->status($form, $this->person($p));
                if (in_array($status, ['missing', 'expired'], true)) {
                    // Adults fill in their own sheet (V7): their own phone instead of a legal guardian's.
                    $guardian = $this->person($p)->guardians->first();
                    $rows[] = [$this->person($p)->fullName(), $form->label(), (string) __('forms.status.'.$status), $guardian?->fullName() ?? '–', $this->points($guardian ?? $this->person($p), 'phone')];
                }
            }
        }

        return $this->table('missing', [__('lists.name'), __('lists.form'), __('admin.event.status'), __('forms.legal_guardian'), __('lists.phone')], $rows, fixed: [4 => 'mobile']);
    }

    /** @param  Collection<int, Participation>  $participants */
    private function emergency(Event $event, Collection $participants): ListTable
    {
        $rows = [];
        foreach ($participants as $p) {
            $contacts = array_map(fn (array $c) => trim($c['name'].($c['relation'] !== '' ? ' ('.$c['relation'].')' : '').' '.($c['phone'] !== '' ? $c['phone'] : $c['email'])), $this->forms->emergencyContacts($this->person($p)));
            $rows[] = [$this->person($p)->fullName(), $this->date($this->person($p)->birth_date), implode("\n", $contacts)];
        }

        return $this->table('emergency', [__('lists.name'), CoreFields::label('birth_date'), __('forms.emergency_contacts')], $rows, fixed: [1 => 'birth_date']);
    }

    /**
     * The questions of a list, one row per person. An answer that is missing says so and keeps the person on the list, also where only people with
     * something to report are: nobody must take it for "nothing to report" (N11, 47).
     *
     *   Kitchen            Diet             Allergies
     *   Ann                None             Yes, namely: nuts
     *   Ben                Still missing    Still missing          ← has not answered
     *   (Cem: None, None – nothing to report, not listed)
     *
     * @param  Collection<int, Participation>  $participants
     * @param  \Closure(FormField): bool  $filter
     */
    private function fields(Event $event, Collection $participants, string $key, \Closure $filter, bool $onlyFilled): ListTable
    {
        $columns = [];
        foreach ($this->safetyForms() as $form) {
            foreach ($form->fields->filter($filter) as $field) {
                $columns[] = [$form, $field];
            }
        }
        [$questions, $questionForms] = $this->questionColumns($participants, $key);
        $rows = [];
        $marks = [];
        foreach ($participants as $p) {
            $person = $this->person($p);
            $row = [$person->fullName()];
            $filled = false;
            $changedColumns = [];
            $applies = false;
            // Questions of the event marked for this list (V7), e.g. "Diet" asked at the registration: only for the
            // roles whose registration asks them.
            $own = $questionForms[$p->role_key] ?? null;
            $answers = $own !== null && $questions !== [] ? $this->answers->values($p, $own) : [];
            foreach ($columns as $i => [$form, $field]) {
                if ($this->forms->status($form, $person) === 'not_applicable') {
                    $row[] = '–'; // from the age limit on, the sheet is no longer visible (SF20a)

                    continue;
                }
                $applies = true;
                $response = $this->forms->current($form, $person);
                $value = $response->values[$field->key] ?? null;
                $row[] = $response === null ? (string) __('forms.status.missing') : FormValue::cell($field, $value);
                $filled = $filled || $response === null || FormValue::reports($field, $value);
                if (in_array($field->key, $this->changedSince($form, $person, $event) ?? [], true)) {
                    $changedColumns[] = $i + 1;
                    $filled = true;
                }
            }
            foreach ($questions as $question) {
                if ($own === null || $question->form_id !== $own->id) {
                    $row[] = '–';

                    continue;
                }
                $applies = true;
                $value = $answers[$question->key] ?? null;
                $row[] = FormValue::cell($question, $value);
                $filled = $filled || FormValue::reports($question, $value);
            }
            if (! $applies || ($onlyFilled && ! $filled)) {
                continue;
            }
            foreach ($changedColumns as $column) {
                $marks[count($rows).':'.$column] = true;
            }
            $rows[] = $row;
        }

        return $this->table($key, [__('lists.name'), ...array_map(fn (array $c) => $c[1]->labelText(), $columns), ...array_map(fn (FormField $q) => $q->labelText(), $questions)], $rows, $marks);
    }

    /** A question on a custom field (V8) shows its answers only to who may see the field. */
    public static function visibleQuestion(FormField $field, ?int $eventId = null): bool
    {
        $custom = $field->type === 'person_field' ? $field->personField() : null;

        return $custom === null || PersonFields::visibleNow($custom, $eventId);
    }

    /**
     * The questions of the event (registration forms of its roles) that are marked for this list, and the form of each
     * role of the participants.
     *
     * @param  Collection<int, Participation>  $participants
     * @return array{0: list<FormField>, 1: array<string, Form|null>}
     */
    private function questionColumns(Collection $participants, string $list): array
    {
        $forms = [];
        $questions = [];
        foreach ($participants as $p) {
            if (! array_key_exists($p->role_key, $forms)) {
                $forms[$p->role_key] = $p->event !== null ? $this->answers->form($p->event, $p->role_key) : null;
            }
            foreach ($forms[$p->role_key]->fields ?? [] as $field) {
                if (in_array($list, $field->list_use ?? [], true) && $field->type !== 'repeater' && self::visibleQuestion($field, $p->event_id)) {
                    $questions[$field->form_id.':'.$field->key] = $field;
                }
            }
        }

        return [array_values($questions), $forms];
    }

    /**
     * One row per medicine with dose and time (a repeatable group with list use "medical"), or – since package 02c – one row
     * per person with the free text of a field with list use "medication" (the safety sheet asks one free text). With fields
     * of both kinds, a row of a group shows its parts in one column.
     *
     * @param  Collection<int, Participation>  $participants
     */
    private function medication(Event $event, Collection $participants): ListTable
    {
        $fields = [];
        foreach ($this->safetyForms() as $form) {
            foreach ($form->fields as $field) {
                $group = $field->type === 'repeater' && in_array('medical', $field->list_use ?? [], true);
                if ($group || ($field->type !== 'repeater' && in_array('medication', $field->list_use ?? [], true))) {
                    $fields[] = [$form, $field];
                }
            }
        }
        $groupsOnly = $fields !== [] && collect($fields)->every(fn (array $f) => $f[1]->type === 'repeater');
        $subs = $groupsOnly ? $fields[0][1]->subFields() : [];
        $rows = [];
        $marks = [];
        foreach ($fields as [$form, $field]) {
            foreach ($participants as $p) {
                $person = $this->person($p);
                if ($this->forms->status($form, $person) === 'not_applicable') {
                    continue;
                }
                $response = $this->forms->current($form, $person);
                $value = $response->values[$field->key] ?? null;
                if ($response === null || FormValue::missing($field, $value)) {
                    $rows[] = [$person->fullName(), (string) __('forms.status.missing'), ...array_map(fn () => '', array_slice($subs, 1))];

                    continue;
                }
                $changed = in_array($field->key, $this->changedSince($form, $person, $event) ?? [], true);
                $group = $field->type === 'repeater';
                foreach ($group ? (is_array($value) ? $value : []) : (FormValue::reports($field, $value) ? [$value] : []) as $item) {
                    if ($changed) {
                        $marks[count($rows).':1'] = true;
                    }
                    $cells = $group && is_array($item) ? array_map(fn (mixed $cell): string => is_scalar($cell) ? (string) $cell : '', $item) : [];
                    $rows[] = match (true) {
                        ! $group => [$person->fullName(), FormValue::cell($field, $item)],
                        $groupsOnly => [$person->fullName(), ...array_map(fn (string $s): string => ($cells[$s] ?? '') ?: '–', $subs)],
                        default => [$person->fullName(), implode(' · ', array_filter($cells, fn (string $cell): bool => $cell !== '')) ?: '–'],
                    };
                }
            }
        }
        $headers = match (true) {
            $groupsOnly => [__('lists.name'), ...array_map(fn (string $s) => $fields[0][1]->subFieldLabel($s), $subs)],
            $fields !== [] => [__('lists.name'), count($fields) === 1 ? $fields[0][1]->labelText() : __('lists.titles.medication')],
            default => [__('lists.name')],
        };

        return $this->table('medication', $headers, $rows, $marks);
    }

    /**
     * What changed since the last event, with the new value (SF15).
     *
     * @param  Collection<int, Participation>  $participants
     */
    private function changes(Event $event, Collection $participants): ListTable
    {
        $rows = [];
        $forms = $this->safetyForms(); // read once, with their questions and choices
        foreach ($participants as $p) {
            $person = $this->person($p);
            foreach ($forms as $form) {
                if ($this->forms->status($form, $person) === 'not_applicable') {
                    continue;
                }
                $current = $this->forms->current($form, $person);
                foreach ($this->changedSince($form, $person, $event) ?? [] as $key) {
                    $field = $form->fields->firstWhere('key', $key);
                    if ($field !== null) {
                        $rows[] = [$person->fullName(), $field->labelText(), FormValue::text($field, $current->values[$key] ?? null) ?? '–', $this->date($current?->created_at)];
                    }
                }
            }
        }

        return $this->table('changes', [__('lists.name'), __('lists.field'), __('lists.new_value'), __('lists.date')], $rows);
    }

    private function person(Participation $participation): Person
    {
        return $participation->person ?? throw new InvalidArgumentException('Participation without person');
    }

    private function points(Person $person, string $type): string
    {
        return $person->contactPoints->firstWhere('type', $type)->value ?? '–';
    }

    private function date(?Carbon $date): string
    {
        return $date?->isoFormat('L') ?? '–';
    }

    /**
     * 243A: the columns of fixed fields that are hidden in the administration are left out, as in the list of people (N8).
     *
     * @param  array<int, mixed>  $headers
     * @param  list<list<string>>  $rows
     * @param  array<string, true>  $marks  "row:column"
     * @param  array<int, string>  $fixed  the fixed field (CoreFields) of a column, by its index; the age follows the date of birth
     */
    private function table(string $key, array $headers, array $rows, array $marks = [], array $fixed = []): ListTable
    {
        $hidden = array_keys(array_filter($fixed, fn (string $field) => ! CoreFields::shownInAdmin($field)));
        if ($hidden !== []) {
            $keep = array_values(array_diff(array_keys($headers), $hidden));
            $headers = array_map(fn (int $i) => $headers[$i], $keep);
            $rows = array_map(fn (array $row) => array_map(fn (int $i) => $row[$i] ?? '', $keep), $rows);
            $moved = [];
            foreach (array_keys($marks) as $mark) {
                [$row, $column] = array_map(intval(...), explode(':', $mark) + [1 => '0']);
                $at = array_search($column, $keep, true);
                if ($at !== false) {
                    $moved[$row.':'.$at] = true;
                }
            }
            $marks = $moved;
        }

        return new ListTable((string) __('lists.titles.'.$key), array_values(array_map(fn ($h) => (string) $h, $headers)), $rows, self::LISTS[$key], $marks);
    }
}
