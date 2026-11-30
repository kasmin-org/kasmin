<?php

namespace App\Support\Forms;

use App\Models\Event;
use App\Models\Form;
use App\Models\FormField;
use App\Models\Participation;
use App\Models\Person;
use App\Models\RegistrationAnswer;
use App\Support\Audit\Audit;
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
     * Family questions are asked once: not again for the next child of the family (everybody linked through legal
     * guardians, R2).
     */
    public function asksFamily(Event $event, Form $form, Person $person): bool
    {
        return $this->familyAnswer($event->id, $form, $person) === null;
    }

    /**
     * The answer to the family questions given for any child of the family; null for a person without legal guardians
     * or children (it answers everything itself).
     */
    private function familyAnswer(int $eventId, Form $form, Person $person): ?RegistrationAnswer
    {
        $family = Families::members($person->id);
        if (count($family) < 2) {
            return null;
        }
        // Shared only between children with exactly the same legal guardians (running guardianships): in a patchwork family
        // the legal guardians of a half sibling must not read or overwrite what the other side answered. The sibling
        // discount still counts the whole family (Billing).
        $mine = self::guardiansOf($person->id);
        foreach (RegistrationAnswer::query()->where('event_id', $eventId)->where('form_id', $form->id)->whereNull('participation_id')
            ->whereIn('person_id', $family)->latest('id')->get() as $answer) {
            if ((int) $answer->person_id === $person->id || ($mine !== [] && self::guardiansOf((int) $answer->person_id) === $mine)) {
                return $answer;
            }
        }

        return null;
    }

    /**
     * The running legal guardians of a person, sorted: answers "once per family" are shared only by children for whom this
     * is the same (and not empty).
     *
     * @return list<int>
     */
    public static function guardiansOf(int $personId): array
    {
        $ids = Guardianships::guardianIds($personId);
        sort($ids);

        return $ids;
    }

    /**
     * @param  Collection<int, FormField>|null  $fields
     * @return array<string, mixed>
     */
    public function rules(Form $form, ?Collection $fields = null, ?Person $person = null): array
    {
        $rules = $this->forms->rules($form, $person);
        foreach ($form->fields as $field) {
            $base = 'values.'.$field->key;
            if ($fields !== null && ! $fields->contains('key', $field->key)) {
                unset($rules[$base]);

                continue;
            }
            if ($field->type === 'consent' && $field->required) {
                $rules[$base] = ['required', 'in:yes']; // a required consent must be given
            }
        }

        return $rules;
    }

    /** Moves the free texts of choices with "other" into the values (SF02). */
    public function normalise(Request $request, Form $form): void
    {
        $request->merge(['values' => $this->forms->normalise($form, (array) $request->input('values', []), (array) $request->input('other', []))]);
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

    public function editable(Event $event): bool
    {
        $until = $event->answers_until ?? $event->starts_at;

        return now()->toDateString() <= $until->toDateString();
    }

    /** @param  array<string, mixed>  $values */
    public function save(Participation $participation, Form $form, array $values, ?Person $by): void
    {
        DB::transaction(function () use ($participation, $form, $values, $by) {
            $person = $participation->person;
            $inFamily = $person !== null && count(Families::members($person->id)) > 1;
            $family = $form->fields->where('scope', 'family');
            $own = ! $inFamily ? $form->fields : $form->fields->where('scope', '!=', 'family');
            $changed = $this->store($participation, $form, $own, $values, $by, ['participation_id' => $participation->id, 'person_id' => null]);
            if ($inFamily && $family->contains(fn (FormField $f) => array_key_exists($f->key, $values))) {
                // Kept at the child they were first given for; another child of the family changes the same answer.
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
            if ($value === null || $value === '' || $value === []) {
                continue;
            }
            $field->isConfidential() ? $confidential[$field->key] = $value : $normal[$field->key] = $value;
            if ($field->type === 'consent') {
                $consents[$field->key] = trim($field->labelText().' – '.$field->helpText(), ' –');
            }
        }
        $after = $normal + $confidential;
        $answer->fill(['values' => $normal, 'confidential' => $confidential === [] ? null : $confidential, 'consents' => $consents === [] ? null : $consents, 'form_version' => $form->version, 'answered_by_id' => $by?->id])->save();

        return array_values(array_filter($fields->pluck('key')->map('strval')->all(), fn (string $key) => ($before[$key] ?? null) != ($after[$key] ?? null)));
    }
}
