<?php

namespace App\Support\Forms;

use App\Models\Event;
use App\Models\Form;
use App\Models\FormField;
use App\Models\Participation;
use App\Models\Person;
use App\Models\RegistrationAnswer;
use App\Support\Audit\Audit;
use App\Support\LocalTime;
use App\Support\People\Families;
use App\Support\People\Guardianships;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Questions and consents of an event (FB01–FB05).
 */
class RegistrationAnswers
{
    public function __construct(private readonly Forms $forms) {}

    public function form(Event $event, string $roleKey): ?Form
    {
        $id = $event->roles()->where('role_key', $roleKey)->value('registration_form_id');

        return $id === null ? null : Form::query()->where('kind', 'registration')->where('active', true)->with('fields')->whereKey($id)->first();
    }

    /**
     * Family questions are asked once: not again for the next child of the same legal guardian (P38: the family is a legal
     * guardian and its children).
     */
    public function asksFamily(Event $event, Form $form, Person $person): bool
    {
        return $this->familyAnswer($event->id, $form, $person) === null;
    }

    /**
     * The answer to the family questions given for any child of the same legal guardian in the event; null for a person
     * without a legal guardian, who answers everything itself.
     */
    private function familyAnswer(int $eventId, Form $form, Person $person): ?RegistrationAnswer
    {
        $guardian = Guardianships::guardianId($person->id);

        return $guardian === null ? null : RegistrationAnswer::query()->where('event_id', $eventId)->where('form_id', $form->id)->whereNull('participation_id')
            ->whereIn('person_id', array_values(array_diff(Families::members($person->id), [$guardian])))->latest('id')->first();
    }

    /**
     * @param  Collection<int, FormField>|null  $fields
     * @param  array<string, mixed>  $before  the answers so far
     * @return array<string, mixed>
     */
    public function rules(Form $form, ?Collection $fields = null, ?Person $person = null, array $before = []): array
    {
        $rules = $this->forms->rules($form, $person, $before);
        foreach ($form->fields as $field) {
            $base = 'values.'.$field->key;
            if ($fields !== null && $fields->doesntContain('key', $field->key)) {
                unset($rules[$base]);

                continue;
            }
            if ($field->type === 'consent' && $field->required) {
                $rules[$base] = ['required', 'in:yes']; // a required consent must be given
            }
        }

        return $rules;
    }

    /**
     * The answers of a request as they are stored; what does not fit is left to rules(). What a page sends goes through Forms::fromPage() before.
     *
     * @param  array<string, mixed>  $before  the answers so far
     */
    public function normalise(Request $request, Form $form, ?Person $person = null, array $before = []): void
    {
        /** @var array<string, mixed> $values */
        $values = (array) $request->input('values', []);
        $request->merge(['values' => $this->forms->normalise($form, $values, $person, $before)]);
    }

    /**
     * Answers of a participant including those of the family.
     *
     * @return array<string, mixed>
     */
    public function values(Participation $participation, Form $form): array
    {
        $values = [];
        foreach (RegistrationAnswer::query()->where('event_id', $participation->event_id)->where('form_id', $form->id)->where('participation_id', $participation->id)->get() as $answer) {
            $values += $answer->allValues();
        }
        $family = $participation->person !== null ? $this->familyAnswer($participation->event_id, $form, $participation->person) : null;

        return $values + ($family?->allValues() ?? []);
    }

    /**
     * The same for many participants of an event, read at once.
     *
     * @param  Collection<int, Participation>  $participations
     * @param  array<string, Form|null>  $forms  role => the form of its questions
     * @return array<int, array{values: array<string, mixed>, own: bool, family: bool}> id of the participation => its answers, and whether the questions for itself
     *                                                                                  and those for the whole family have been answered at all; only roles with questions
     */
    public function valuesOfMany(Event $event, Collection $participations, array $forms): array
    {
        $ids = array_values(array_unique(array_map(fn (Form $form): int => $form->id, array_filter($forms))));
        $answers = $ids === [] ? new Collection : RegistrationAnswer::query()->where('event_id', $event->id)->whereIn('form_id', $ids)->orderBy('id')->get()->toBase();
        $ofFamily = $answers->whereNull('participation_id')->whereNotNull('person_id');
        // The family is a legal guardian and its children, as in familyAnswer(): the key of a child is its legal guardian.
        $families = Families::keys([...$participations->map(fn (Participation $participation): int => $participation->person_id)->all(), ...$ofFamily->map(fn (RegistrationAnswer $answer): int => (int) $answer->person_id)->all()]);
        $own = $answers->whereNotNull('participation_id')->groupBy(fn (RegistrationAnswer $answer): string => $answer->form_id.':'.$answer->participation_id);
        $family = $ofFamily->filter(fn (RegistrationAnswer $answer): bool => $families[(int) $answer->person_id] !== $answer->person_id)
            ->keyBy(fn (RegistrationAnswer $answer): string => $answer->form_id.':'.$families[(int) $answer->person_id]); // the newest counts
        $all = [];
        foreach ($participations as $participation) {
            $form = $forms[$participation->role_key] ?? null;
            if ($form === null) {
                continue;
            }
            $mine = $own->get($form->id.':'.$participation->id);
            $guardian = $families[$participation->person_id] ?? $participation->person_id;
            $shared = $guardian !== $participation->person_id ? $family->get($form->id.':'.$guardian) : null;
            $values = [];
            foreach ($mine ?? [] as $answer) {
                $values += $answer->allValues();
            }
            $all[$participation->id] = ['values' => $values + ($shared?->allValues() ?? []), 'own' => $mine !== null, 'family' => $shared !== null];
        }

        return $all;
    }

    public function editable(Event $event): bool
    {
        $until = $event->answers_until ?? $event->starts_at;

        return LocalTime::today()->toDateString() <= $until->toDateString();
    }

    /** @param  array<string, mixed>  $values */
    public function save(Participation $participation, Form $form, array $values, ?Person $by): void
    {
        DB::transaction(function () use ($participation, $form, $values, $by) {
            $this->forms->holdChoices($form, $values, $this->values($participation, $form));
            $person = $participation->person;
            $inFamily = $person !== null && Guardianships::guardianId($person->id) !== null;
            $family = $form->fields->where('scope', 'family');
            $own = ! $inFamily ? $form->fields : $form->fields->where('scope', '!=', 'family');
            $changed = $this->store($participation, $form, $own, $values, $by, ['participation_id' => $participation->id, 'person_id' => null]);
            if ($inFamily && $family->contains(fn (FormField $f) => array_key_exists($f->key, $values))) {
                // Kept at the child they were first given for; another child of the same legal guardian changes the same answer.
                $existing = $this->familyAnswer($participation->event_id, $form, $person);
                $changed = array_merge($changed, $this->store($participation, $form, $family, $values, $by, ['participation_id' => null, 'person_id' => $existing->person_id ?? $person->id]));
            }
            if ($changed !== []) {
                Audit::record('registration.answers_saved', $participation, null, ['form' => $form->key, 'form_version' => $form->version, 'changed_fields' => $changed]); // keys only
            }
        });
    }

    /**
     * @param  Collection<int, FormField>  $fields
     * @param  array<string, mixed>  $values
     * @param  array{participation_id: int|null, person_id: int|null}  $owner
     * @return list<string> changed fields
     */
    private function store(Participation $participation, Form $form, Collection $fields, array $values, ?Person $by, array $owner): array
    {
        if ($fields->isEmpty()) {
            return [];
        }
        $answer = RegistrationAnswer::query()->firstOrNew(['event_id' => $participation->event_id, 'form_id' => $form->id] + $owner);
        $before = $answer->exists ? $answer->allValues() : [];
        $normal = $confidential = $consents = [];
        foreach ($fields as $field) {
            $value = $values[$field->key] ?? null;
            if (! FormValue::given($value)) {
                continue;
            }
            $field->isConfidential() ? $confidential[$field->key] = $value : $normal[$field->key] = $value;
            if ($field->type === 'consent') {
                $consents[$field->key] = trim($field->labelText().' – '.$field->helpText(), ' –');
            }
        }
        $after = $normal + $confidential;
        $answer->fill(['values' => $normal, 'confidential' => $confidential === [] ? null : $confidential, 'consents' => $consents === [] ? null : $consents, 'form_version' => $form->version, 'answered_by_id' => $by?->id])->save();

        return array_values(array_filter($fields->pluck('key')->map('strval')->all(), fn (string $key) => ! FormValue::same($before[$key] ?? null, $after[$key] ?? null)));
    }
}
