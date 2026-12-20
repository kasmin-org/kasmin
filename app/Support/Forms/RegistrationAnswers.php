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
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Questions and consents of an event.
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
     * Answers of a participant.
     *
     * @return array<string, mixed>
     */
    public function values(Participation $participation, Form $form): array
    {
        $values = [];
        foreach (RegistrationAnswer::query()->where('event_id', $participation->event_id)->where('form_id', $form->id)->where('participation_id', $participation->id)->get() as $answer) {
            $values += $answer->allValues();
        }

        return $values;
    }

    /**
     * The same for many participants of an event, read at once.
     *
     * @param  Collection<int, Participation>  $participations
     * @param  array<string, Form|null>  $forms  role => the form of its questions
     * @return array<int, array{values: array<string, mixed>, own: bool}> id of the participation => its answers, and whether the questions have been answered at all; only
     *                                                                    roles with questions
     */
    public function valuesOfMany(Event $event, Collection $participations, array $forms): array
    {
        $ids = array_values(array_unique(array_map(fn (Form $form): int => $form->id, array_filter($forms))));
        $own = $ids === [] ? new Collection : RegistrationAnswer::query()->where('event_id', $event->id)->whereIn('form_id', $ids)->whereNotNull('participation_id')->orderBy('id')->get()
            ->groupBy(fn (RegistrationAnswer $answer): string => $answer->form_id.':'.$answer->participation_id);
        $all = [];
        foreach ($participations as $participation) {
            $form = $forms[$participation->role_key] ?? null;
            if ($form === null) {
                continue;
            }
            $mine = $own->get($form->id.':'.$participation->id);
            $values = [];
            foreach ($mine ?? [] as $answer) {
                $values += $answer->allValues();
            }
            $all[$participation->id] = ['values' => $values, 'own' => $mine !== null];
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
            $changed = $this->store($participation, $form, $form->fields, $values, $by);
            if ($changed !== []) {
                Audit::record('registration.answers_saved', $participation, null, ['form' => $form->key, 'form_version' => $form->version, 'changed_fields' => $changed]); // keys only
            }
        });
    }

    /**
     * @param  Collection<int, FormField>  $fields
     * @param  array<string, mixed>  $values
     * @return list<string> changed fields
     */
    private function store(Participation $participation, Form $form, Collection $fields, array $values, ?Person $by): array
    {
        if ($fields->isEmpty()) {
            return [];
        }
        $answer = RegistrationAnswer::query()->firstOrNew(['event_id' => $participation->event_id, 'form_id' => $form->id, 'participation_id' => $participation->id]);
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
