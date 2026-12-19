<?php

namespace App\Support\Forms;

use App\Models\Event;
use App\Models\FieldChoice;
use App\Models\Form;
use App\Models\FormField;
use App\Models\FormResponse;
use App\Models\Person;
use App\Support\Audit\Audit;
use App\Support\Fields\Choices;
use App\Support\Input\DateText;
use App\Support\Input\EmailAddress;
use App\Support\Mail\Notifier;
use App\Support\People\Guardianships;
use App\Support\People\PersonFields;
use App\Support\Webhooks\Webhooks;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Validation, versions, status and emergency contacts of person forms (safety sheet, profile forms).
 */
class Forms
{
    /** The people of a list, whose answers are read together (forPeople()); null: person by person. */
    private ?FormsOfPeople $people = null;

    /**
     * For a list of many people: what is asked about them is read at once, not once per person. Only for the moment – it does not see what is saved
     * later.
     *
     * @param  FormsOfPeople|iterable<Person>  $people
     */
    public function forPeople(FormsOfPeople|iterable $people): self
    {
        $forms = clone $this;
        $forms->people = $people instanceof FormsOfPeople ? $people : new FormsOfPeople($people);

        return $forms;
    }

    public function current(Form $form, Person $person): ?FormResponse
    {
        if ($this->people?->has($person) === true) {
            return $this->people->current($form, $person);
        }

        return FormResponse::query()->where('form_id', $form->id)->where('person_id', $person->id)->latest('id')->first();
    }

    /**
     * The fields somebody changed since the last event before this one; null without an earlier version to compare with.
     *
     * @return list<string>|null
     */
    public function changedSince(Form $form, Person $person, Event $event): ?array
    {
        $people = $this->people?->has($person) === true ? $this->people : new FormsOfPeople([$person]);
        $before = $people->before($form, $person, $event);
        $now = $before === null ? null : $this->current($form, $person);
        if ($before === null || $now === null) {
            return null;
        }

        return array_values(array_filter($form->fields->map(fn (FormField $field): string => $field->key)->all(),
            fn (string $key): bool => ! FormValue::same($before->values[$key] ?? null, $now->values[$key] ?? null)));
    }

    /** @var Collection<int, Event>|null upcoming events with an own confirmation period (SF16) */
    private ?Collection $periods = null;

    /**
     * The status as text (G9, 0.50; 61B): a form only for groups, only for children or only for adults that never was meant
     * for the person "does not apply"; a form that applied once (the person left the groups, grew up, or reached the age
     * limit) is "no longer needed".
     *
     *   form only for "Team"     never in Team ──► Does not apply      was in Team until May ──► No longer needed
     *   form only for children   adult, never a child here ──► Does not apply   guardianship ended ──► No longer needed
     *   form only for adults     a child ──► Does not apply
     */
    public function statusText(Form $form, Person $person, ?string $status = null): string
    {
        $status ??= $this->status($form, $person);
        // Too young for the form, or never meant for the person: "does not apply"; grown out of it: "no longer needed".
        $tooYoung = $form->min_age !== null && ($age = $person->ageAt()) !== null && $age < $form->min_age && $this->current($form, $person) === null;
        if ($status === 'not_applicable' && ($tooYoung || (! Audience::applies($form, $person) && ! $this->appliedOnce($form, $person)))) {
            return (string) __('forms.status.does_not_apply');
        }

        return (string) __('forms.status.'.$status);
    }

    /**
     * Whether the form was meant for the person once: a member of one of its groups (ended memberships are kept, GR04), a
     * child once (an ended guardianship), or the person has answers to it.
     */
    private function appliedOnce(Form $form, Person $person): bool
    {
        $appliesTo = $form->getAttribute('applies_to');

        return match (is_string($appliesTo) ? $appliesTo : 'all') {
            'groups' => $this->wasInGroups($form, $person),
            'children' => DB::table('guardianships')->where('child_id', $person->id)->exists() || $this->current($form, $person) !== null,
            'adults' => $this->current($form, $person) !== null,
            default => true,
        };
    }

    /** Whether the person is or ever was a member of one of the groups of the form. */
    private function wasInGroups(Form $form, Person $person): bool
    {
        $groups = Audience::groupIds($form);

        return $groups !== [] && DB::table('group_memberships')->where('person_id', $person->id)->whereIn('group_id', $groups)->exists();
    }

    /**
     * not_applicable (not meant for children or adults like this person, V7, or younger or older than the form's ages), missing, expired
     * (confirmation too old) or confirmed.
     */
    public function status(Form $form, Person $person): string
    {
        if (! $this->applies($form, $person)) {
            return 'not_applicable';
        }
        $current = $this->current($form, $person);
        if ($current === null || $current->confirmed_at === null) {
            return 'missing';
        }

        return $this->periodOver($form, $person, $current->confirmed_at) ? 'expired' : 'confirmed';
    }

    /** Whether the form is for the person: meant for people like it, and for its age. */
    public function applies(Form $form, Person $person): bool
    {
        return Audience::applies($form, $person, $this->people?->has($person) === true ? $this->people->groups($person) : null) && $this->ageFits($form, $person);
    }

    /**
     * The age of the person is within the minimum and maximum age of the form (N4; both included). Without a birth date
     * the form applies.
     *
     *   min 6, max 15:   age 5 ──► not applicable   6 … 15 ──► applies   16 ──► not applicable
     */
    public function ageFits(Form $form, Person $person): bool
    {
        $age = $person->ageAt();

        return $age === null || (($form->min_age === null || $age >= $form->min_age) && ($form->max_age === null || $age <= $form->max_age));
    }

    /** A confirmation given then is too old: older than the period of the form, or than the period of an upcoming event. */
    private function periodOver(Form $form, Person $person, CarbonInterface $confirmedAt): bool
    {
        if ($form->confirm_every_days !== null && $confirmedAt->lt(now()->subDays($form->confirm_every_days))) {
            return true;
        }
        // Upcoming events may ask for a newer confirmation, from that number of days before the start (SF16).
        if ($form->track_missing && $this->periods()->isNotEmpty()) {
            $people = $this->people?->has($person) === true ? $this->people : new FormsOfPeople([$person]);
            foreach ($people->events($person) as $id) {
                $event = $this->periods()->get($id);
                if ($event === null) {
                    continue;
                }
                $from = $event->starts_at->copy()->subDays((int) $event->safety_confirm_days)->startOfDay();
                if ($from->isPast() && $confirmedAt->lt($from)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @return Collection<int, Event> */
    private function periods(): Collection
    {
        return $this->periods ??= Event::query()->whereNotNull('safety_confirm_days')->where('ends_at', '>', now())->whereNotIn('status', ['draft', 'cancelled'])->get()->keyBy('id')->toBase();
    }

    /** The entry "another person" in the list of a question for a person; its name is in the text field beside it. */
    public const string OTHER_PERSON = 'other';

    /**
     * What the page of a form sent (portal, public form) as answers in the request: the texts of choices and the name of another person stand
     * beside the values there, and the ids of choices arrive as text.
     */
    public function fromPage(Form $form, Request $request): void
    {
        $values = (array) $request->input('values', []);
        $texts = (array) $request->input('texts', []);
        $other = (array) $request->input('other', []);
        foreach ($form->fields as $question) {
            $field = $question->asAsked();
            $value = $values[$field->key] ?? null;
            if (is_array($value) && array_key_exists('option', $value)) {
                continue; // an answer as it is stored
            }
            if ($field->type === 'choice') {
                $values[$field->key] = Choices::fromPage($field->choices, $value, $texts[$field->key] ?? null);
            } elseif ($field->type === YearSinceBirth::TYPE) {
                $values[$field->key] = YearSinceBirth::fromPage($field->choices, $value, $texts[$field->key] ?? null);
            } elseif ($field->type === 'person' && is_array($value) && ($value['person'] ?? '') !== '') {
                // A free name belongs to "another person" only.
                unset($values[$field->key]['name']);
                if ($value['person'] === self::OTHER_PERSON) {
                    $name = $other[$field->key] ?? '';
                    $values[$field->key] = ['name' => is_scalar($name) ? trim((string) $name) : ''] + (isset($value['number']) ? ['number' => $value['number']] : []);
                }
            }
        }
        $request->merge(['values' => $values]);
    }

    /**
     * The answers as they are stored: a choice by its id, a year as a number, a date as YYYY-MM-DD. What does not fit a question stays as it is and is
     * refused by the rules, with a message at the question.
     *
     * @param  array<string, mixed>  $values
     * @param  array<string, mixed>  $before  the answers of the person so far
     * @return array<string, mixed>
     */
    public function normalise(Form $form, array $values, ?Person $person = null, array $before = []): array
    {
        foreach ($form->fields as $field) {
            if (! array_key_exists($field->key, $values)) {
                continue;
            }
            try {
                $values[$field->key] = $this->read($field, $values[$field->key], $person, $before[$field->key] ?? null);
            } catch (InvalidArgumentException) {
            }
        }

        return $values;
    }

    /** @throws InvalidArgumentException with a message for people, for an answer that does not fit a choice or a custom field */
    private function read(FormField $field, mixed $value, ?Person $person, mixed $before): mixed
    {
        $custom = $field->personField();
        if ($custom !== null) {
            $value = $custom->type === 'date' && is_string($value) ? (DateText::parse($value) ?? $value) : $value; // as it is typed (N11, 33)
            // A choice the person has already – in the field or as an answer – stays possible when it is no longer offered.
            $current = $person?->exists === true && $custom->takesChoices() ? app(PersonFields::class)->values($person, all: true)[$custom->id] ?? null : null;

            return app(PersonFields::class)->normalise($custom, $value, [...Choices::entries($before), ...Choices::entries($current)]);
        }

        if ($field->type === 'person_field' && ! is_scalar($value) && $value !== null) {
            throw new InvalidArgumentException((string) __('person_fields.errors.text')); // the field is gone: the answer is a text
        }

        return match (true) {
            $field->type === 'choice' => Choices::read($field->choices, $value, $field->isMultiple(), $before),
            $field->type === YearSinceBirth::TYPE => YearSinceBirth::read($field->choices, $value, $person, $before),
            $field->type === 'date' && is_string($value) => DateText::parse($value) ?? $value,
            default => $value,
        };
    }

    /**
     * The legal guardians that can be picked in a person field, with the number already given for another child of the
     * person filling in the form (SF12).
     *
     * @return list<array{id: string, name: string, number: string|null}>
     */
    public function personOptions(Form $form, FormField $field, Person $person, Person $by): array
    {
        $numbers = [];
        if ($field->options['number'] ?? false) {
            foreach ($by->wards()->whereKeyNot($person->id)->get() as $sibling) {
                $value = $this->status($form, $sibling) === 'not_applicable' ? null : ($this->current($form, $sibling)->values[$field->key] ?? null);
                if (is_array($value) && ! empty($value['person']) && ! empty($value['number'])) {
                    $numbers[(string) $value['person']] = (string) $value['number'];
                }
            }
        }

        return array_values($person->guardians()->get()->map(fn (Person $g) => ['id' => $g->public_id, 'name' => $g->fullName(), 'number' => $numbers[$g->public_id] ?? null])->all());
    }

    /**
     * Values to pre-fill: the current version, without fields that are not carried over once a new period starts. A field
     * "person" that names somebody who is no longer the legal guardian (a change, or the other legal guardian after the upgrade
     * to 0.44) names that person as "another person" with its stored name: the choice offers the legal guardian only.
     *
     * Whether the period is over follows the last confirmed version (12B): a change without a confirmation (the
     * administration, REST/MCP) does not bring last year's notes back. Such a field stays when its value was changed after
     * that confirmation – then it is new.
     *
     *   confirmed 2026 "Broken arm"   changed 2027 (no confirmation)     prefill 2027
     *   notes: Broken arm             allergies: Pollen, notes unchanged   notes: –        allergies: Pollen
     *   notes: Broken arm             notes: Afraid of the dark            notes: Afraid of the dark
     *
     * A question that takes only one choice since is asked again when there are several: which one counts is not for Kasmin to say.
     *
     * @return array<string, mixed>
     */
    public function prefill(Form $form, Person $person): array
    {
        $current = $this->current($form, $person);
        if ($current === null) {
            return [];
        }
        $values = $current->values;
        $confirmed = $current->confirmed_at !== null ? $current : FormResponse::query()->where('form_id', $form->id)
            ->where('person_id', $person->id)->whereNotNull('confirmed_at')->latest('id')->first();
        $confirmedValues = $confirmed->values ?? [];
        $over = $confirmed?->confirmed_at !== null && $this->periodOver($form, $person, $confirmed->confirmed_at);
        $guardian = null;
        foreach ($form->fields as $field) {
            if ($over && ! $field->carry_over && FormValue::same($values[$field->key] ?? null, $confirmedValues[$field->key] ?? null)) {
                unset($values[$field->key]);
            } elseif ($field->takesChoices() && ! $field->isMultiple() && count(Choices::entries($values[$field->key] ?? null)) > 1) {
                unset($values[$field->key]);
            } elseif ($field->type === 'person' && is_array($values[$field->key] ?? null) && ! empty($values[$field->key]['person'])) {
                $guardian ??= (string) Guardianships::guardianOf($person)?->public_id;
                if ($values[$field->key]['person'] !== $guardian) {
                    $values[$field->key] = array_filter(['name' => (string) ($values[$field->key]['name'] ?? ''), 'number' => $values[$field->key]['number'] ?? null], fn ($v) => $v !== null && $v !== '');
                }
            }
        }

        return $values;
    }

    /**
     * The rules for the "values" of a request; a reference to a person: only the legal guardians of $person.
     *
     * @param  array<string, mixed>  $before  the answers of the person so far: a choice that is no longer offered stays possible
     * @return array<string, mixed>
     */
    public function rules(Form $form, ?Person $person = null, array $before = []): array
    {
        $rules = [];
        foreach ($form->fields as $field) {
            $base = 'values.'.$field->key;
            $presence = $field->required ? 'required' : 'nullable';
            $rules[$base] = match ($field->type) {
                'text' => [$presence, 'string', 'max:'.($field->isMultiline() ? 5000 : 500), ...$this->format($field)],
                'phone' => [$presence, 'string', 'max:500'],
                'email' => [$presence, 'email', 'max:254'],
                'number' => [$presence, 'numeric', ...$this->range($field, 'min', 'max')],
                'date' => [$presence, 'date', ...$this->range($field, 'after_or_equal', 'before_or_equal')],
                'choice', YearSinceBirth::TYPE, 'person_field' => [$presence, $this->readable($field, $person, $before[$field->key] ?? null)],
                'consent' => [$presence, 'in:yes,no'],
                'repeater' => [$presence, 'array', 'max:20'],
                'person' => [$presence, 'array:person,name,number', $this->personRule($field)],
                default => [$presence],
            };
            if ($field->type === 'person') {
                $rules[$base.'.person'] = ['nullable', 'string', Rule::in($person?->guardians()->pluck('people.public_id')->all() ?? [])];
                $rules[$base.'.name'] = ['nullable', 'string', 'max:200'];
                $rules[$base.'.number'] = ['nullable', 'string', 'max:60', ...$this->format($field)];
            }
            if ($field->type === 'repeater') {
                foreach ($field->subFields() as $sub) {
                    $rules[$base.'.*.'.$sub] = ['nullable', 'string', 'max:500'];
                }
            }
        }

        return $rules;
    }

    /**
     * The names of the questions for the messages of rules(), as the form shows them.
     *
     * @return array<string, string>
     */
    public function attributes(Form $form): array
    {
        return $form->fields->mapWithKeys(fn (FormField $field): array => ['values.'.$field->key => $field->labelText()])->all();
    }

    /** A choice, a year or a custom field takes what read() takes; the message is the one of read(). */
    private function readable(FormField $field, ?Person $person, mixed $before): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($field, $person, $before): void {
            try {
                $this->read($field, $value, $person, $before);
            } catch (InvalidArgumentException $e) {
                $fail($e->getMessage());
            }
        };
    }

    private function personRule(FormField $field): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($field): void {
            if ($field->required && is_array($value) && blank($value['person'] ?? null) && blank($value['name'] ?? null)) {
                $fail(__('validation.required', ['attribute' => $field->labelText()]));
            }
        };
    }

    /** @return list<Closure> */
    private function format(FormField $field): array
    {
        $format = (string) ($field->options['format'] ?? '');

        return $format === '' ? [] : [function (string $attribute, mixed $value, Closure $fail) use ($format): void {
            if (! Formats::valid($format, (string) $value)) {
                $fail(__('forms.format_invalid', ['format' => Formats::options()[$format] ?? $format]));
            }
        }];
    }

    /** @return list<string> */
    private function range(FormField $field, string $min, string $max): array
    {
        return array_values(array_filter([
            filled($field->options['min'] ?? null) ? $min.':'.$field->options['min'] : null,
            filled($field->options['max'] ?? null) ? $max.':'.$field->options['max'] : null,
        ]));
    }

    /**
     * Saves a new version. $confirm marks it as confirmed by the given person (yearly confirmation). The answers were checked before (rules()).
     *
     * @param  array<string, mixed>  $values
     *
     * @throws ValidationException when a choice was taken out of the form at the same moment
     */
    public function save(Form $form, Person $person, array $values, ?Person $by, bool $confirm = true, ?string $action = null): FormResponse
    {
        return DB::transaction(fn (): FormResponse => $this->store($form, $person, $values, $by, $confirm, $action));
    }

    /**
     * Keeps the choices of the answers until the answers are saved: whoever takes one out of the form at the same moment waits, sees the answers and
     * only stops offering it (ChoiceList). A choice that is gone by now is refused, unless the person had it.
     *
     * @param  array<string, mixed>  $values
     * @param  array<string, mixed>  $before
     *
     * @throws ValidationException
     */
    public function holdChoices(Form $form, array $values, array $before): void
    {
        $wanted = [];
        foreach ($form->fields as $field) {
            $had = array_column(Choices::entries($before[$field->key] ?? null), 'option');
            foreach ($field->asAsked()->takesChoices() ? Choices::entries($values[$field->key] ?? null) : [] as $entry) {
                if (! in_array($entry['option'], $had, true)) {
                    $wanted[$entry['option']] = $field->key;
                }
            }
        }
        $there = $wanted === [] ? [] : FieldChoice::query()->whereKey(array_keys($wanted))->sharedLock()->get(['id'])->keyBy('id')->all();
        foreach (array_diff_key($wanted, $there) as $key) {
            throw ValidationException::withMessages(['values.'.$key => (string) __('fields.errors.deleted')]);
        }
    }

    /** @param  array<string, mixed>  $values */
    private function store(Form $form, Person $person, array $values, ?Person $by, bool $confirm, ?string $action): FormResponse
    {
        $previous = $this->current($form, $person);
        $values = $this->normalise($form, $values, $person, $previous->values ?? []);
        $clean = [];
        foreach ($form->fields as $field) {
            $value = $values[$field->key] ?? null;
            if ($field->type === 'repeater' && is_array($value)) {
                $value = array_values(array_filter($value, fn ($row) => is_array($row) && array_filter($row, fn ($v) => $v !== null && $v !== '') !== []));
            }
            if ($field->type === 'email') {
                $value = EmailAddress::value($value); // an address in one spelling (N6), as everywhere
            }
            if ($field->type === 'person' && is_array($value)) {
                $value = array_filter(array_intersect_key($value, array_flip(['person', 'name', 'number'])), fn ($v) => $v !== null && $v !== '');
                if (isset($value['person'])) {
                    $value['name'] = Person::query()->where('public_id', $value['person'])->first()?->fullName() ?? '';
                }
                ksort($value);
            }
            if (FormValue::given($value)) {
                $clean[$field->key] = $value;
            }
        }
        $this->holdChoices($form, $clean, $previous->values ?? []);

        $changed = [];
        // Only questions of the form count: an answer to a question that was removed since is no change (package 02c).
        foreach ($form->fields as $field) {
            if (! FormValue::same($previous->values[$field->key] ?? null, $clean[$field->key] ?? null)) {
                $changed[] = $field->key;
            }
        }

        $response = FormResponse::query()->create([
            'form_id' => $form->id,
            'person_id' => $person->id,
            'form_version' => $form->version,
            'values' => $clean,
            'changed_keys' => $changed,
            'confirmed_at' => $confirm ? now() : null,
            'confirmed_by_id' => $confirm ? $by?->id : null,
        ]);

        // Only field keys are logged; confidential values never reach the audit log (FB08, SF21).
        // A form with confidential fields (the safety sheet) is safety data: its entries are in that category (Q6).
        Audit::record($action ?? ($changed === [] ? 'form.confirmed_unchanged' : 'form.saved'), $person, null, [
            'form' => $form->key, 'response_id' => $response->id, 'changed_fields' => $changed,
        ] + ($form->fields->contains(fn (FormField $f) => $f->isConfidential()) ? ['confidential' => true] : []));

        // Never values or field names: the receiver asks the API, with its own scopes (X06, SF28).
        if ($confirm) {
            app(Webhooks::class)->emit('form.confirmed', [
                'form' => $form->key, 'person' => $person->public_id, 'changed' => $changed !== [],
                'confirmed_at' => $response->confirmed_at?->toIso8601String(),
            ]);
        }

        // Admin notification with field labels only, never values (NT03).
        if ($changed !== []) {
            $labels = $form->fields->whereIn('key', $changed)->map(fn (FormField $f) => $f->labelText())->implode(', ');
            app(Notifier::class)->event($form->health_data ? 'safety_updates' : 'profile_updates',
                __('forms.notify_changed', ['form' => $form->label(), 'name' => $person->fullName(), 'fields' => $labels]), url('/admin/people/'.$person->id));
        }

        return $response;
    }

    public function logView(Form $form, Person $person): void
    {
        if ($form->fields->contains(fn (FormField $f) => $f->isConfidential())) {
            Audit::record('form.viewed', $person, null, ['form' => $form->key]);
        }
    }

    /**
     * Emergency contacts of a person (SF10, SF11, P38): its legal guardian first (automatically, with its phone numbers),
     * then the further contacts of the person itself (e.g. the other legal guardian, with phone and e-mail), then those its legal
     * guardian entered (they apply to its children). A contact entered twice appears once.
     *
     * @return list<array{name: string, relation: string, phone: string, email: string, note: string}>
     */
    public function emergencyContacts(Person $person): array
    {
        $contacts = [];
        // Lists load the running legal guardian with the people: none is none.
        $guardian = $person->relationLoaded('guardians') && $person->guardians->isEmpty() ? null : Guardianships::guardianOf($person);
        $guardian?->loadMissing(['contactPoints', 'emergencyContacts']);
        if ($guardian !== null) {
            $contacts[] = ['name' => $guardian->fullName(), 'relation' => (string) __('forms.legal_guardian'), 'phone' => (string) $guardian->mobile, 'email' => (string) $guardian->email, 'note' => ''];
        }
        $seen = [];
        // The contacts loaded with the person (lists of an event) or read now; both in the order of the relation.
        $own = $person->relationLoaded('emergencyContacts') ? $person->emergencyContacts : $person->emergencyContacts()->get();
        foreach ([...$own->all(), ...($guardian?->emergencyContacts->all() ?? [])] as $contact) {
            $key = mb_strtolower(trim($contact->name)).'|'.preg_replace('/\D/', '', $contact->phone);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $contacts[] = ['name' => $contact->name, 'relation' => (string) $contact->relation, 'phone' => $contact->phone, 'email' => (string) $contact->email, 'note' => (string) $contact->note];
        }

        return $contacts;
    }
}
