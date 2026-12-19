<?php

namespace App\Support\Lists;

use App\Models\EmergencyContact;
use App\Models\Event;
use App\Models\EventDivision;
use App\Models\EventRole;
use App\Models\Form;
use App\Models\FormField;
use App\Models\Membership;
use App\Models\Participation;
use App\Models\Person;
use App\Models\PersonField;
use App\Support\Auth\Permissions;
use App\Support\Events\Bus;
use App\Support\Events\Divisions;
use App\Support\Forms\FormValue;
use App\Support\People\CoreFields;
use App\Support\People\EmergencyContacts;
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

    /** Whether the list is confidential – an own list (by its id) as its columns are now –; null when there is no such list. */
    public static function confidential(string $key): ?bool
    {
        return self::LISTS[$key] ?? OwnLists::find($key)?->isConfidential();
    }

    /** The name of the list, built in or own. */
    public static function title(string $key): string
    {
        return isset(self::LISTS[$key]) ? (string) __('lists.titles.'.$key) : (OwnLists::find($key)->name ?? $key);
    }

    /**
     * The list as the audit log names it: an own list with its name, which still says something when the list is gone.
     *
     * @return array<string, string>
     */
    public static function named(string $key, ListTable $list): array
    {
        return ['list' => $key] + (isset(self::LISTS[$key]) ? [] : ['name' => $list->title]);
    }

    /** Without an event: whether there is any event for which the list may be seen. */
    public static function mayView(Person $user, string $key, ?int $eventId = null): bool
    {
        $confidential = self::confidential($key);

        return $confidential !== null && self::mayViewArea($user, $confidential ? 'safety' : 'events', $eventId);
    }

    /** Health data for the confidential lists, events for the others. */
    private static function mayViewArea(Person $user, string $area, ?int $eventId): bool
    {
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

    /** Whether the list has a basis in the event: one that has none is not offered and cannot be opened. */
    public static function applies(string $key, Event $event): bool
    {
        return self::whyNot($key, $event) === null;
    }

    /** Why the event has no such list, for who asks for it all the same (an old link, REST, MCP); null when it has one. */
    public static function whyNot(string $key, Event $event): ?string
    {
        $own = OwnLists::find($key);
        if ($own !== null) {
            return OwnLists::whyNot($own, $event);
        }
        $has = match ($key) {
            'bus', 'not_on_bus' => Bus::booked($event),
            'groups' => EventDivision::query()->where('event_id', $event->id)->exists(),
            'answers' => self::asks($event),
            'missing' => Form::withSetting('track_missing')->exists(),
            'emergency' => EmergencyContacts::asked() || EmergencyContact::query()->whereIn('person_id', self::participating($event)->select('person_id'))->exists(),
            'changes' => Form::withSetting('health_data')->exists() && Participation::query()->whereIn('person_id', self::participating($event)->select('person_id'))
                ->whereIn('status', self::STATUSES)->whereHas('event', fn (Builder $query) => $query->where('ends_at', '<', $event->starts_at))->exists(),
            'event_members' => $event->roles->contains(fn (EventRole $role) => $role->event_membership_type_id !== null),
            default => true,
        };

        return $has ? null : (string) __('lists.not_here.'.($key === 'not_on_bus' ? 'bus' : $key));
    }

    /** @return Builder<Participation> who takes part */
    private static function participating(Event $event): Builder
    {
        return Participation::query()->where('event_id', $event->id)->whereIn('status', self::STATUSES);
    }

    /** Whether anybody is asked something that is on the list of answers: with the registration, or in a form without health data. */
    private static function asks(Event $event): bool
    {
        return FormField::query()->whereNotIn('sensitivity', FormField::CONFIDENTIAL)->whereHas('form', fn (Builder $form) => $form->where('active', true)
            ->where(fn (Builder $either) => $either->where(fn (Builder $person) => $person->where('kind', 'person')->where('health_data', false))
                ->orWhereIn('id', $event->roles->pluck('registration_form_id')->filter()->all())))->exists();
    }

    /** @return list<string> the keys of the lists the person may see; of one event only those that apply to it */
    public static function keysFor(Person $user, ?Event $event = null): array
    {
        return array_map(strval(...), array_keys(self::offered($user, $event)));
    }

    /**
     * The lists the person may see, the built-in ones first, then the own ones by name; of one event only those that apply to it.
     *
     * @return array<array-key, string> key => name
     */
    public static function offered(Person $user, ?Event $event = null): array
    {
        $may = [];
        foreach (['events' => false, 'safety' => true] as $area => $confidential) {
            $may[(int) $confidential] = self::mayViewArea($user, $area, $event?->id);
        }
        $lists = [];
        foreach (self::LISTS as $key => $confidential) {
            if ($may[(int) $confidential] && ($event === null || self::applies($key, $event))) {
                $lists[$key] = (string) __('lists.titles.'.$key);
            }
        }
        foreach ($may === [false, false] ? [] : OwnLists::all() as $own) {
            if ($may[(int) $own->isConfidential()] && ($event === null || OwnLists::whyNot($own, $event) === null)) {
                $lists[$own->id] = $own->name;
            }
        }

        return $lists;
    }

    /**
     * @param  list<int|string>  $fields  custom fields (ids or internal keys) as further columns of the list of participants;
     *                                    only fields the user (or the token) may see are added
     */
    public function build(Event $event, string $key, ?string $role = null, array $fields = []): ListTable
    {
        $role = $role === '' ? null : $role;
        $own = OwnLists::find($key);
        if ($own !== null) {
            return app(OwnLists::class)->build($event, $own, $role);
        }
        $participants = $this->participants($event, $role);
        $people = new ListPeople($event, $participants);
        $list = match ($key) {
            'participants' => $this->participantList($event, $people, $this->customFields($fields, $event->id)),
            'attendance' => app(AttendanceList::class)->build($event, $role), // with chosen columns: AttendanceList::build() (V12)
            'figures' => $this->figures($event, $participants),
            'contacts' => $this->contacts($participants),
            'bus', 'not_on_bus' => $this->bus($participants, $key === 'bus'),
            'groups' => $this->groups($event),
            'birthdays' => $this->birthdays($event, $participants),
            'answers' => $this->answers($people),
            'missing' => $this->missing($people),
            'emergency' => $this->emergency($people),
            'kitchen' => $this->fields($event, $people, $key, fn (FormField $f) => in_array('kitchen', $f->list_use ?? [], true), onlyFilled: true),
            'medical' => $this->fields($event, $people, $key, fn (FormField $f) => in_array('medical', $f->list_use ?? [], true) && $f->type !== 'repeater', onlyFilled: false),
            'medication' => $this->medication($event, $people),
            'insurance' => $this->fields($event, $people, $key, fn (FormField $f) => in_array('insurance', $f->list_use ?? [], true), onlyFilled: false),
            'swimmers' => $this->fields($event, $people, $key, fn (FormField $f) => $f->key === 'swimmer' || in_array('swimmers', $f->list_use ?? [], true), onlyFilled: false),
            'consents' => $this->fields($event, $people, $key, fn (FormField $f) => $f->type === 'consent', onlyFilled: false),
            'changes' => $this->changes($event, $people),
            'event_members' => $this->eventMembers($event, $participants),
            default => throw new InvalidArgumentException('Unknown list '.$key),
        };

        return $participants->isEmpty() ? $list->because((string) __($role === null ? 'lists.nobody' : 'lists.nobody_in_role')) : $list;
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

    /** @param  EloquentCollection<int, PersonField>  $fields */
    private function participantList(Event $event, ListPeople $people, EloquentCollection $fields): ListTable
    {
        $rows = [];
        foreach ($people->participations as $i => $p) {
            $row = [(string) ($i + 1), $this->person($p)->last_name, $this->person($p)->first_name, $this->gender($this->person($p)), $this->date($this->person($p)->birth_date), (string) ($this->person($p)->ageAt($event->ageReferenceDate()) ?? '–'),
                $p->roleName(), (string) __('events.status.'.$p->status), $this->person($p)->guardians->map->fullName()->implode(', ')];
            foreach ($fields as $field) {
                $value = PersonFields::display($field, $people->value($field, $this->person($p)));
                $row[] = $value === '' ? '–' : $value;
            }
            $rows[] = $row;
        }

        return $this->table('participants', [__('lists.no'), CoreFields::label('last_name'), CoreFields::label('first_name'), CoreFields::label('gender'), CoreFields::label('birth_date'), __('admin.person.age'), __('admin.event.role'), __('admin.event.status'), __('people.guardianship.title'), ...$fields->map(fn (PersonField $f) => $f->name)->all()], $rows,
            fixed: [3 => 'gender', 4 => 'birth_date', 5 => 'birth_date', 8 => 'guardian']);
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
        $members = EventMemberships::membersOn($listed->map(fn (Participation $p): int => $p->person_id)->all(), $event->starts_at->toDateString());
        $rows = [];
        foreach ($listed as $i => $p) {
            $m = $memberships->get($p->id);
            $membership = $m !== null ? $m->type?->label().', '.$this->date($m->getAttribute('starts_on')).' – '.$this->date($m->getAttribute('ends_on'))
                : (isset($members[$p->person_id]) ? (string) __('event_memberships.list_member') : (string) __('event_memberships.list_none'));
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

        return $this->table('contacts', [__('lists.name'), __('forms.legal_guardian'), __('lists.phone'), __('lists.email')], $rows, fixed: [1 => 'guardian', 2 => 'mobile']);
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

        return $this->table($rides ? 'bus' : 'not_on_bus', [__('lists.no'), __('lists.name'), __('forms.legal_guardian'), __('lists.phone'), ...($rides ? [__('lists.outward'), __('lists.return')] : [])], $rows, fixed: [2 => 'guardian', 3 => 'mobile']);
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

    /** All non-confidential answers to the questions of the event and of the forms without health data, e.g. how somebody arrives. */
    private function answers(ListPeople $people): ListTable
    {
        $questions = [];
        foreach ($people->roles() as $role) {
            foreach ($people->questions($role)->fields ?? [] as $field) {
                if (! $field->isConfidential() && self::visibleQuestion($field, $people->event->id)) {
                    $questions[$field->form_id.':'.$field->key] = $field;
                }
            }
        }
        $columns = [];
        foreach (Form::query()->where('kind', 'person')->where('active', true)->where('health_data', false)->orderBy('sort')->with('fields')->get() as $form) {
            foreach ($form->fields->reject(fn (FormField $f) => $f->isConfidential()) as $field) {
                $columns[] = [$form, $field];
            }
        }
        $rows = [];
        foreach ($people->participations as $p) {
            $person = $this->person($p);
            $row = [$person->fullName(), ...array_values(array_map(fn (FormField $field): string => $people->questionCell($field, $p), $questions))];
            foreach ($columns as [$form, $field]) {
                $row[] = $people->forms->applies($form, $person) ? FormValue::cell($field, $people->forms->current($form, $person)->values[$field->key] ?? null, names: $people->names($form, $field)) : '–';
            }
            $rows[] = $row;
        }

        return $this->table('answers', [__('lists.name'), ...array_values(array_map(fn (FormField $f) => $f->labelText(), $questions)), ...array_map(fn (array $c) => $c[1]->labelText(), $columns)], $rows);
    }

    /** "Still missing" (SF19a): no values, only the status. */
    private function missing(ListPeople $people): ListTable
    {
        $rows = [];
        $forms = $this->trackedForms();
        foreach ($people->participations as $p) {
            foreach ($forms as $form) {
                $status = $people->forms->status($form, $this->person($p));
                if (in_array($status, ['missing', 'expired'], true)) {
                    // Adults fill in their own sheet (V7): their own phone instead of a legal guardian's.
                    $guardian = $this->person($p)->guardians->first();
                    $rows[] = [$this->person($p)->fullName(), $form->label(), (string) __('forms.status.'.$status), $guardian?->fullName() ?? '–', $this->points($guardian ?? $this->person($p), 'phone')];
                }
            }
        }

        return $this->table('missing', [__('lists.name'), __('lists.form'), __('admin.event.status'), __('forms.legal_guardian'), __('lists.phone')], $rows, fixed: [3 => 'guardian', 4 => 'mobile']);
    }

    private function emergency(ListPeople $people): ListTable
    {
        $rows = [];
        foreach ($people->participations as $p) {
            $rows[] = [$this->person($p)->fullName(), $this->date($this->person($p)->birth_date), ListColumns::text('emergency_contacts', $people, $this->person($p), $p)];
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
     * @param  \Closure(FormField): bool  $filter
     */
    private function fields(Event $event, ListPeople $people, string $key, \Closure $filter, bool $onlyFilled): ListTable
    {
        $columns = [];
        foreach ($this->safetyForms() as $form) {
            foreach ($form->fields->filter($filter) as $field) {
                $columns[] = [$form, $field];
            }
        }
        $questions = $this->questionColumns($people, $key);
        $rows = [];
        $marks = [];
        foreach ($people->participations as $p) {
            $person = $this->person($p);
            $row = [$person->fullName()];
            $filled = false;
            $changedColumns = [];
            $applies = false;
            // Questions of the event marked for this list (V7), e.g. "Diet" asked at the registration: only for the
            // roles whose registration asks them.
            $own = $questions !== [] ? $people->questions($p->role_key) : null;
            $answers = $own !== null ? $people->answers($p) : [];
            foreach ($columns as $i => [$form, $field]) {
                if (! $people->forms->applies($form, $person)) {
                    $row[] = '–'; // from the age limit on, the sheet is no longer visible (SF20a)

                    continue;
                }
                $applies = true;
                $response = $people->forms->current($form, $person);
                $row[] = $people->formCell($form, $field, $person);
                $filled = $filled || $response === null || FormValue::reports($field, $response->values[$field->key] ?? null);
                if (in_array($field->key, $people->forms->changedSince($form, $person, $event) ?? [], true)) {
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
                $row[] = $people->questionCell($question, $p);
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

    /** @return list<FormField> the questions of the event (registration forms of the roles of the participants) that are marked for this list */
    private function questionColumns(ListPeople $people, string $list): array
    {
        $questions = [];
        foreach ($people->roles() as $role) {
            foreach ($people->questions($role)->fields ?? [] as $field) {
                if (in_array($list, $field->list_use ?? [], true) && $field->type !== 'repeater' && self::visibleQuestion($field, $people->event->id)) {
                    $questions[$field->form_id.':'.$field->key] = $field;
                }
            }
        }

        return array_values($questions);
    }

    /**
     * One row per medicine with dose and time (a repeatable group with list use "medical"), or – since package 02c – one row
     * per person with the free text of a field with list use "medication" (the safety sheet asks one free text). With fields
     * of both kinds, a row of a group shows its parts in one column.
     */
    private function medication(Event $event, ListPeople $people): ListTable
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
            foreach ($people->participations as $p) {
                $person = $this->person($p);
                if (! $people->forms->applies($form, $person)) {
                    continue;
                }
                $response = $people->forms->current($form, $person);
                $value = $response->values[$field->key] ?? null;
                if ($response === null || FormValue::missing($field, $value)) {
                    $rows[] = [$person->fullName(), (string) __('forms.status.missing'), ...array_map(fn () => '', array_slice($subs, 1))];

                    continue;
                }
                $changed = in_array($field->key, $people->forms->changedSince($form, $person, $event) ?? [], true);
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

    /** What changed since the last event, with the new value (SF15). */
    private function changes(Event $event, ListPeople $people): ListTable
    {
        $rows = [];
        $forms = $this->safetyForms(); // read once, with their questions and choices
        foreach ($people->participations as $p) {
            $person = $this->person($p);
            foreach ($forms as $form) {
                if (! $people->forms->applies($form, $person)) {
                    continue;
                }
                $current = $people->forms->current($form, $person);
                foreach ($people->forms->changedSince($form, $person, $event) ?? [] as $key) {
                    $field = $form->fields->firstWhere('key', $key);
                    if ($field !== null) {
                        $rows[] = [$person->fullName(), $field->labelText(), FormValue::text($field, $current->values[$key] ?? null, names: $people->names($form, $field)) ?? '–', $this->date($current?->created_at)];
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
     * 243A: the columns of fixed fields that are hidden in the administration are left out, as in the list of people (N8), and so are legal guardians
     * while they are not used (N11, S7). An empty list says why.
     *
     * @param  array<int, mixed>  $headers
     * @param  list<list<string>>  $rows
     * @param  array<string, true>  $marks  "row:column"
     * @param  array<int, string>  $fixed  the fixed field (CoreFields) of a column, by its index, or "guardian"; the age follows the date of birth
     */
    private function table(string $key, array $headers, array $rows, array $marks = [], array $fixed = []): ListTable
    {
        $hidden = array_keys(array_filter($fixed, fn (string $field) => ! ListColumns::fieldShown($field)));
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

        return new ListTable((string) __('lists.titles.'.$key), array_values(array_map(fn ($h) => (string) $h, $headers)), $rows, self::LISTS[$key], $marks, trans()->has('lists.nothing.'.$key) ? (string) __('lists.nothing.'.$key) : null);
    }
}
