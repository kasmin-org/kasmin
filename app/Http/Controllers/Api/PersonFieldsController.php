<?php

namespace App\Http\Controllers\Api;

use App\Filament\Resources\PersonFields\PersonFieldResource;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\PersonFieldValue;
use App\Support\Auth\Permissions;
use App\Support\People\PersonFields;
use App\Support\Records\UniqueName;
use Closure;
use Dedoc\Scramble\Attributes\BodyParameter;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Own fields of people (V8). The fields themselves: read with people:read, created, changed and deleted with
 * settings:write (as on the page of the fields in the admin interface). The values of a person: people:read /
 * people:write – plus the scope of the field's area when it is not "people" (safety → health:read/health:write …).
 * A field is addressed by its id or its exact name.
 */
class PersonFieldsController extends ApiController
{
    public function __construct(private readonly PersonFields $fields) {}

    /** All fields with their settings (also switched-off ones); "visible" says whether this token sees their values. */
    public function index(): JsonResponse
    {
        $this->scope('people:read');

        return response()->json(['data' => $this->fields->fields(true)->map(fn (PersonField $f) => $this->present($f))->values()]);
    }

    /** Creates a custom field (V8). */
    #[BodyParameter('name', 'Name of the field (unique, at most 150 characters).', required: true, type: 'string')]
    #[BodyParameter('type', 'text, number, date, choice (one), choices (several) or auto_number; not changeable once the field has values.', required: true, type: 'string')]
    #[BodyParameter('choices', 'The choices of a choice field (up to 200 texts).', type: 'array')]
    #[BodyParameter('help', 'Help text below the field.', type: 'string')]
    #[BodyParameter('required', 'Required on the person page and in the API.', type: 'boolean')]
    #[BodyParameter('unique', 'No two people have the same value.', type: 'boolean')]
    #[BodyParameter('active', 'Switched off, the field is hidden everywhere and keeps its values.', type: 'boolean')]
    #[BodyParameter('sort', 'Order of the fields.', type: 'integer')]
    #[BodyParameter('view_area', 'Area of the permissions that sees the field (e.g. people, safety); its scope is needed to read it.', type: 'string')]
    #[BodyParameter('edit_area', 'Area of the permissions that changes the field.', type: 'string')]
    #[BodyParameter('reminder_days', 'Dates: notification of the topic Expiring dates this many days before (1–3650); null: none.', type: 'integer')]
    #[BodyParameter('number_format', 'Automatic number: format with {number} or {number:4} exactly once and optionally {year}, e.g. M-{number:4}.', type: 'string')]
    #[BodyParameter('next_number', 'Automatic number: the next number to give out.', type: 'integer')]
    #[BodyParameter('auto_assign', 'Automatic number: given to every new person (new), with the first membership (members) or only by hand (manual).', type: 'string')]
    #[BodyParameter('portal', 'In the portal: hidden (default), visible or editable by the person (legal guardians for their children).', type: 'string')]
    public function store(Request $request): JsonResponse
    {
        $this->scope('settings:write');
        $field = new PersonField;
        $field->fill($this->data($request, null))->save();

        return response()->json(['data' => $this->present($field->refresh())], 201);
    }

    /** Changes a custom field; only the fields given change. */
    #[BodyParameter('name', 'Name of the field (unique, at most 150 characters).', required: false, type: 'string')]
    #[BodyParameter('type', 'text, number, date, choice (one), choices (several) or auto_number; not changeable once the field has values.', required: false, type: 'string')]
    #[BodyParameter('choices', 'The choices of a choice field (up to 200 texts).', type: 'array')]
    #[BodyParameter('help', 'Help text below the field.', type: 'string')]
    #[BodyParameter('required', 'Required on the person page and in the API.', type: 'boolean')]
    #[BodyParameter('unique', 'No two people have the same value.', type: 'boolean')]
    #[BodyParameter('active', 'Switched off, the field is hidden everywhere and keeps its values.', type: 'boolean')]
    #[BodyParameter('sort', 'Order of the fields.', type: 'integer')]
    #[BodyParameter('view_area', 'Area of the permissions that sees the field (e.g. people, safety); its scope is needed to read it.', type: 'string')]
    #[BodyParameter('edit_area', 'Area of the permissions that changes the field.', type: 'string')]
    #[BodyParameter('reminder_days', 'Dates: notification of the topic Expiring dates this many days before (1–3650); null: none.', type: 'integer')]
    #[BodyParameter('number_format', 'Automatic number: format with {number} or {number:4} exactly once and optionally {year}, e.g. M-{number:4}.', type: 'string')]
    #[BodyParameter('next_number', 'Automatic number: the next number to give out.', type: 'integer')]
    #[BodyParameter('auto_assign', 'Automatic number: given to every new person (new), with the first membership (members) or only by hand (manual).', type: 'string')]
    #[BodyParameter('portal', 'In the portal: hidden (default), visible or editable by the person (legal guardians for their children).', type: 'string')]
    public function update(Request $request, string $field): JsonResponse
    {
        $this->scope('settings:write');
        $model = $this->field($field);
        $model->fill($this->data($request, $model))->save();

        return response()->json(['data' => $this->present($model->refresh())]);
    }

    /** Deletes a field with its values; with values only with "confirm": true (the answer of the refusal counts them). */
    public function destroy(Request $request, string $field): JsonResponse
    {
        $this->scope('settings:write');
        $model = $this->field($field);
        $people = PersonFieldValue::query()->where('person_field_id', $model->id)->distinct()->count('person_id');
        if ($people > 0 && ! $request->boolean('confirm')) {
            return response()->json(['message' => "{$people} people have a value in this field. Send \"confirm\": true to delete the field with these values.", 'people' => $people], 409);
        }
        $model->delete();

        return response()->json(['data' => ['deleted' => true, 'values_of_people' => $people]]);
    }

    /**
     * Gives out the next numbers of an automatic field: to the people named in "people" (ids), or to everybody without
     * a number (with the mode "members": every member without one).
     */
    public function numbers(Request $request, string $field): JsonResponse
    {
        $this->scope('people:write');
        $model = $this->field($field);
        if (! PersonFields::apiMayEdit($model)) {
            throw new AuthorizationException('The token lacks the scope '.PersonFields::apiScope($model->edit_area, 'edit').' for this field.');
        }
        if ($model->type !== 'auto_number') {
            throw ValidationException::withMessages(['field' => 'Only an automatic number gives out numbers.']);
        }
        $data = $request->validate(['people' => ['sometimes', 'array', 'max:5000'], 'people.*' => ['string', 'max:40']]);
        $ids = array_key_exists('people', $data) ? Person::query()->whereIn('public_id', $data['people'])->whereNull('anonymised_at')->pluck('id')->map(fn ($id) => (int) $id)->all() : null;
        $ids = $ids !== null ? array_values($ids) : null;
        $count = $this->fields->assignMissing($model, $ids);

        return response()->json(['data' => ['assigned' => $count, 'next_number' => (int) $model->refresh()->next_number]]);
    }

    /** The values of a person: only the fields the token may see. */
    public function values(string $person): JsonResponse
    {
        $this->scope('people:read');

        return response()->json(['data' => $this->fields->forApi($this->person($person))]);
    }

    /**
     * Sets values: {"values": {"<id or name>": value}}; null or "" empties a field (not a required one); several choices
     * as a list. All values are checked first; nothing is stored when one is wrong.
     */
    public function setValues(Request $request, string $person): JsonResponse
    {
        $this->scope('people:write');
        $model = $this->person($person);
        $data = $request->validate(['values' => ['required', 'array', 'max:100']]);
        foreach (array_keys($data['values']) as $ref) {
            $field = $this->fields->find($ref);
            if ($field !== null && ! $field->active) {
                throw ValidationException::withMessages(['values.'.$ref => (string) __('person_fields.errors.unknown', ['field' => (string) $ref])]); // switched off: gone everywhere
            }
            if ($field !== null && ! PersonFields::apiMayEdit($field)) {
                throw new AuthorizationException((string) __('person_fields.errors.not_allowed', ['field' => $field->name]).' Scope: '.PersonFields::apiScope($field->edit_area, 'edit'));
            }
        }
        $this->fields->setMany($model, $data['values']);

        return response()->json(['data' => $this->fields->forApi($model)]);
    }

    private function field(string $ref): PersonField
    {
        return $this->fields->find($ref) ?? abort(404, 'Unknown field: give its id or its exact name.');
    }

    /** @return array<string, mixed> */
    private function data(Request $request, ?PersonField $model): array
    {
        $need = $model === null ? 'required' : 'sometimes';
        $data = $request->validate([
            'name' => [$need, 'string', 'max:150', new UniqueName(PersonField::query(), $model?->getKey())],
            'type' => [$need, Rule::in(PersonField::TYPES)],
            'choices' => ['sometimes', 'nullable', 'array', 'max:200'], 'choices.*' => ['string', 'max:255'],
            'help' => ['sometimes', 'nullable', 'string', 'max:255'],
            'required' => ['sometimes', 'boolean'], 'unique' => ['sometimes', 'boolean'], 'active' => ['sometimes', 'boolean'],
            'sort' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'view_area' => ['sometimes', Rule::in(Permissions::AREAS)], 'edit_area' => ['sometimes', Rule::in(Permissions::AREAS)],
            'reminder_days' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:3650'],
            'number_format' => ['sometimes', 'nullable', 'string', 'max:64', function (string $attribute, mixed $value, Closure $fail): void {
                if (! PersonField::validFormat(is_string($value) ? $value : null)) {
                    $fail('The format needs {number} (or {number:4}) exactly once; other braces are only {year}.');
                }
            }],
            'next_number' => ['sometimes', 'integer', 'min:1', 'max:'.PersonFields::MAX_NUMBER],
            'auto_assign' => ['sometimes', Rule::in(PersonField::AUTO_ASSIGN)],
            'portal' => ['sometimes', Rule::in(PersonField::PORTAL)],
        ]);
        if (array_key_exists('unique', $data)) {
            $data['is_unique'] = $data['unique'];
            unset($data['unique']);
        }
        if ($model !== null && array_key_exists('type', $data) && $data['type'] !== $model->type && $model->values()->exists()) {
            throw ValidationException::withMessages(['type' => (string) __('person_fields.type_locked')]);
        }
        $type = (string) ($data['type'] ?? $model?->type);
        $merged = $data + ($model?->only(['choices', 'number_format', 'auto_assign', 'required', 'is_unique', 'reminder_days', 'portal']) ?? []);
        $clean = PersonFieldResource::clean(['type' => $type] + $merged, $model);
        if (in_array($type, ['choice', 'choices'], true) && ($clean['choices'] ?? []) === []) {
            throw ValidationException::withMessages(['choices' => (string) __('person_fields.choices_needed')]);
        }
        if ($model !== null && in_array($type, ['choice', 'choices'], true)) {
            $kept = array_map('mb_strtolower', (array) $clean['choices']);
            foreach (PersonFieldValue::query()->where('person_field_id', $model->id)->distinct()->pluck('text_value') as $used) {
                if (! in_array(mb_strtolower((string) $used), $kept, true)) {
                    throw ValidationException::withMessages(['choices' => (string) __('person_fields.choice_in_use', ['choice' => (string) $used])]);
                }
            }
        }

        return array_intersect_key($clean, array_flip(['name', 'type', 'choices', 'help', 'required', 'is_unique', 'active', 'sort', 'view_area', 'edit_area', 'reminder_days', 'number_format', 'next_number', 'auto_assign', 'portal']));
    }

    /** @return array<string, mixed> */
    private function present(PersonField $f): array
    {
        return [
            'id' => $f->id, 'name' => $f->name, 'type' => $f->type, 'choices' => $f->choiceList() ?: null, 'help' => $f->help,
            'required' => $f->required, 'unique' => $f->isUnique(), 'active' => $f->active, 'sort' => $f->sort,
            'view_area' => $f->view_area, 'edit_area' => $f->edit_area,
            'scopes' => ['read' => PersonFields::apiScope($f->view_area), 'write' => PersonFields::apiScope($f->edit_area, 'edit')],
            'visible' => PersonFields::apiMayView($f), 'editable' => PersonFields::apiMayEdit($f),
            'reminder_days' => $f->reminder_days, 'number_format' => $f->type === 'auto_number' ? $f->number_format : null,
            'next_number' => $f->type === 'auto_number' ? $f->next_number : null, 'auto_assign' => $f->auto_assign, 'portal' => $f->portal,
            'placeholder' => '{{ '.PersonFields::placeholder($f).' }}',
        ];
    }
}
