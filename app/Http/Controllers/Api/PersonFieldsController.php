<?php

namespace App\Http\Controllers\Api;

use App\Filament\Resources\PersonFields\PersonFieldResource;
use App\Models\Group;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\PersonFieldSection;
use App\Models\PersonFieldValue;
use App\Support\Auth\Permissions;
use App\Support\Fields\ChoiceList;
use App\Support\People\CoreFields;
use App\Support\People\PersonFields;
use App\Support\Records\Records;
use App\Support\Records\UniqueName;
use Closure;
use Dedoc\Scramble\Attributes\BodyParameter;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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

    /**
     * N7 (204A): the fixed fields of a person (first_name, last_name, birth_date, gender, email, mobile, address, country) with
     * their names, place in the order (sort: the same scale as the own fields), section, whether the administration and the
     * portal show them, required, what Kasmin needs them for and what stops working when one is hidden.
     */
    public function coreIndex(): JsonResponse
    {
        $this->scope('people:read');

        return response()->json(['data' => array_map(CoreFields::present(...), CoreFields::ordered())]);
    }

    /** N7 (204A): changes a fixed field; only what is given changes. The type stays, a fixed field is never deleted. */
    #[BodyParameter('name', 'Own name (at most 150 characters); null or empty: the standard name of the language.', type: 'string')]
    #[BodyParameter('help', 'Help text shown below the field where somebody fills it in (at most 255 characters); null or empty: none.', type: 'string')]
    #[BodyParameter('sort', 'Place in the order of the person form and the portal (the same scale as "sort" of the own fields).', type: 'integer')]
    #[BodyParameter('section', 'The section (id or exact name, see GET /person-field-sections); null: none.', type: 'string')]
    #[BodyParameter('shown_in_admin', 'Shown in the form and the view of a person (first_name, last_name, email: always).', type: 'boolean')]
    #[BodyParameter('portal', 'visible or hidden: whether the portal asks for it (first_name, last_name, email: always visible).', type: 'string')]
    #[BodyParameter('required', 'Required wherever it is shown (first_name, last_name: always; email: never). A required field is shown somewhere.', type: 'boolean')]
    public function coreUpdate(Request $request, string $key): JsonResponse
    {
        $this->scope('settings:write');
        abort_unless(in_array($key, CoreFields::KEYS, true), 404, (string) __('person_fields.core.errors.unknown', ['key' => $key]));
        /** @var array<string, mixed> $data */
        $data = $request->validate([
            'name' => ['sometimes', 'nullable', 'string', 'max:150'], 'help' => ['sometimes', 'nullable', 'string', 'max:255'], 'sort' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
            'section' => ['sometimes', 'nullable'], 'shown_in_admin' => ['sometimes', 'boolean'], 'portal' => ['sometimes', 'string', 'in:visible,hidden'],
            'required' => ['sometimes', 'boolean'],
        ]);
        if (array_key_exists('section', $data)) {
            $data['section_id'] = $data['section'] === null || $data['section'] === '' ? null : Records::require(PersonFieldSection::query(), $data['section'], 'section')->getKey();
            unset($data['section']);
        }
        CoreFields::update($key, $data);

        return response()->json(['data' => CoreFields::present($key)]);
    }

    /** Creates a custom field (V8). */
    #[BodyParameter('name', 'Name of the field (unique, at most 150 characters).', required: true, type: 'string')]
    #[BodyParameter('type', 'text, number, date, choice or auto_number; not changeable once the field has values.', required: true, type: 'string')]
    #[BodyParameter('multiple', 'Choice: several at once. Back to one only while nobody has more than one.', type: 'boolean')]
    #[BodyParameter('choices', 'Choice: the whole list (up to 200), each a label or {id, label, with_text, means_none}. An id renames that choice and changes no value; without an id the choice with this label is meant, else it is new; what is left out is deleted, or only no longer offered while people have it.', type: 'array')]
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
    #[BodyParameter('auto_assign', 'Automatic number: given to every new person (new), with the first open-ended membership (year_membership, default), with the first membership of any kind, also one for the duration of an event (any_membership), or only by hand (manual). Date: filled in with the first day of the first such membership while it is empty (year_membership, any_membership), or only by hand (manual, default).', type: 'string')]
    #[BodyParameter('portal', 'In the portal: hidden (default), visible or editable by the person (legal guardians for their children).', type: 'string')]
    #[BodyParameter('applies_to', 'For whom the field is: all (default) or groups – only the members of the groups in "groups"; for everybody else it is hidden and not required.', type: 'string')]
    #[BodyParameter('groups', 'With applies_to groups: the groups (ids or exact names, at least one); giving groups alone sets applies_to to groups.', type: 'array')]
    #[BodyParameter('section', 'The section (heading) the field is shown under: id or exact name, see GET /person-field-sections; null: none ("More details").', type: 'string')]
    public function store(Request $request): JsonResponse
    {
        $this->scope('settings:write');
        $field = new PersonField;
        [$data, $groups] = [$this->data($request, null), $this->groups($request, null)];
        DB::transaction(function () use ($field, $data, $groups): void {
            $field->fill($data)->save();
            if ($groups !== null) {
                PersonFields::setAppliesTo($field, ...$groups);
            }
        });

        return response()->json(['data' => $this->present($field->refresh())], 201);
    }

    /** Changes a custom field; only the fields given change. */
    #[BodyParameter('name', 'Name of the field (unique, at most 150 characters).', required: false, type: 'string')]
    #[BodyParameter('type', 'text, number, date, choice or auto_number; not changeable once the field has values.', required: false, type: 'string')]
    #[BodyParameter('multiple', 'Choice: several at once. Back to one only while nobody has more than one.', type: 'boolean')]
    #[BodyParameter('choices', 'Choice: the whole list (up to 200), each a label or {id, label, with_text, means_none}. An id renames that choice and changes no value; without an id the choice with this label is meant, else it is new; what is left out is deleted, or only no longer offered while people have it.', type: 'array')]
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
    #[BodyParameter('auto_assign', 'Automatic number: given to every new person (new), with the first open-ended membership (year_membership, default), with the first membership of any kind, also one for the duration of an event (any_membership), or only by hand (manual). Date: filled in with the first day of the first such membership while it is empty (year_membership, any_membership), or only by hand (manual, default).', type: 'string')]
    #[BodyParameter('portal', 'In the portal: hidden (default), visible or editable by the person (legal guardians for their children).', type: 'string')]
    #[BodyParameter('applies_to', 'For whom the field is: all (default) or groups – only the members of the groups in "groups"; for everybody else it is hidden and not required.', type: 'string')]
    #[BodyParameter('groups', 'With applies_to groups: the groups (ids or exact names, at least one); giving groups alone sets applies_to to groups.', type: 'array')]
    #[BodyParameter('section', 'The section (heading) the field is shown under: id or exact name, see GET /person-field-sections; null: none ("More details").', type: 'string')]
    public function update(Request $request, string $field): JsonResponse
    {
        $this->scope('settings:write');
        $model = $this->field($field);
        [$data, $groups] = [$this->data($request, $model), $this->groups($request, $model)];
        DB::transaction(function () use ($model, $data, $groups): void {
            $model->fill($data)->save();
            if ($groups !== null) {
                PersonFields::setAppliesTo($model, ...$groups);
            }
        });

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
     * a number (by the mode of the field: with year_membership everybody with an open-ended membership, with any_membership
     * everybody with any membership). A date with one of these two modes is filled in the same way, with the first day of the
     * first such membership of everybody whose date is empty. Works within the time limit of the request (0.45): "remaining"
     * people still wait, and get their numbers with the cron job in the next minutes or with the next call.
     */
    public function numbers(Request $request, string $field): JsonResponse
    {
        $this->scope('people:write');
        $model = $this->field($field);
        if (! PersonFields::apiMayEdit($model)) {
            throw new AuthorizationException('The token lacks the scope '.PersonFields::apiScope($model->edit_area, 'edit').' for this field.');
        }
        if (! $model->fillsItself()) {
            throw ValidationException::withMessages(['field' => 'Only an automatic number, or a date with auto_assign year_membership or any_membership, can be filled in for everybody.']);
        }
        $data = $request->validate(['people' => ['sometimes', 'array', 'max:5000'], 'people.*' => ['string', 'max:40']]);
        $ids = array_key_exists('people', $data) ? Person::query()->whereIn('public_id', $data['people'])->whereNull('anonymised_at')->pluck('id')->map(fn ($id) => (int) $id)->all() : null;
        $ids = $ids !== null ? array_values($ids) : null;
        // Within the time limit of the request (0.45): remaining > 0 means the rest follows in blocks with the cron job (every
        // minute), or with the next call.
        $result = $this->fields->assignInTime($model, $ids);

        return response()->json(['data' => ['assigned' => $result['assigned'], 'remaining' => $result['remaining'], 'next_number' => $model->type === 'auto_number' ? (int) $model->refresh()->next_number : null]]);
    }

    /** The values of a person: only the fields the token may see. A choice is {"option": id, "label": …} with its "text", several are a list of them. */
    public function values(string $person): JsonResponse
    {
        $this->scope('people:read');

        return response()->json(['data' => $this->fields->forApi($this->person($person))]);
    }

    /**
     * Sets values: {"values": {"<id or name>": value}}; null or "" empties a field (not a required one). A choice is named by its
     * id (a number) or its exact label, with its text as {"option": …, "text": …}; several as a list. All values are checked first; nothing is
     * stored when one is wrong. A field only for some groups refuses
     * a value for a person who is in none of them (422); emptying it is allowed.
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
                throw new AuthorizationException(__('person_fields.errors.not_allowed', ['field' => $field->name]).' Scope: '.PersonFields::apiScope($field->edit_area, 'edit'));
            }
        }
        // A field only for some groups takes no value for anybody else (P8): it would be hidden at once.
        $this->fields->refuseNotApplying($model, $data['values']);
        $this->fields->setMany($model, $data['values']);

        return response()->json(['data' => $this->fields->forApi($model)]);
    }

    // --- Sections (P8, 0.43) --------------------------------------------------------------------------------------

    /** The sections of custom fields (headings on the person page and in the portal), in their order, with their fields. */
    public function sections(): JsonResponse
    {
        $this->scope('people:read');

        return response()->json(['data' => PersonFieldSection::query()->orderBy('sort')->orderBy('id')->get()->map(fn (PersonFieldSection $s) => $this->presentSection($s))->values()]);
    }

    /** Creates a section of custom fields. */
    #[BodyParameter('name', 'Heading of the section, unique (at most 150 characters), e.g. "For the camp".', required: true, type: 'string')]
    #[BodyParameter('sort', 'Order of the sections (lower first).', type: 'integer')]
    public function storeSection(Request $request): JsonResponse
    {
        $this->scope('settings:write');
        $section = PersonFieldSection::query()->create($this->sectionData($request, null));

        return response()->json(['data' => $this->presentSection($section)], 201);
    }

    /** Renames or moves a section of custom fields. */
    #[BodyParameter('name', 'Heading of the section, unique (at most 150 characters).', type: 'string')]
    #[BodyParameter('sort', 'Order of the sections (lower first).', type: 'integer')]
    public function updateSection(Request $request, string $section): JsonResponse
    {
        $this->scope('settings:write');
        $model = $this->section($section);
        $model->fill($this->sectionData($request, $model))->save();

        return response()->json(['data' => $this->presentSection($model)]);
    }

    /** Deletes a section; its fields and their values stay (shown under "More details"). */
    public function destroySection(string $section): JsonResponse
    {
        $this->scope('settings:write');
        $model = $this->section($section);
        $fields = $model->fields()->count();
        $model->delete();

        return response()->json(['data' => ['deleted' => true, 'fields' => $fields]]);
    }

    private function section(string $ref): PersonFieldSection
    {
        return Records::findOrFail(PersonFieldSection::query(), $ref, 'section');
    }

    /** @return array<string, mixed> */
    private function sectionData(Request $request, ?PersonFieldSection $model): array
    {
        return $request->validate([
            'name' => [$model === null ? 'required' : 'sometimes', 'string', 'max:150', new UniqueName(PersonFieldSection::query(), $model?->getKey())],
            'sort' => ['sometimes', 'integer', 'min:0', 'max:100000'],
        ]);
    }

    /** @return array<string, mixed> */
    private function presentSection(PersonFieldSection $s): array
    {
        return ['id' => $s->id, 'name' => $s->name, 'sort' => $s->sort, 'fields' => $s->fields()->orderBy('sort')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->values()->all()];
    }

    private function field(string $ref): PersonField
    {
        return $this->fields->find($ref) ?? abort(404, 'Unknown field: give its id or its exact name.');
    }

    /** @return array<string, mixed> */
    private function data(Request $request, ?PersonField $model): array
    {
        $need = $model === null ? 'required' : 'sometimes';
        $wanted = $request->input('type', $model?->type);
        $data = $request->validate([
            'name' => [$need, 'string', 'max:150', new UniqueName(PersonField::query(), $model?->getKey())],
            'type' => [$need, Rule::in(PersonField::TYPES)],
            'multiple' => ['sometimes', 'boolean'], 'choices' => ['sometimes', 'nullable', 'array'], // its entries: ChoiceList::errors()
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
            'auto_assign' => ['sometimes', Rule::in(PersonField::AUTO_ASSIGN[is_string($wanted) ? $wanted : ''] ?? PersonField::AUTO_ASSIGN['auto_number'])],
            'portal' => ['sometimes', Rule::in(PersonField::PORTAL)],
            'section' => ['sometimes', 'nullable'],
        ]);
        if (array_key_exists('section', $data)) {
            $data['section_id'] = $data['section'] === null || $data['section'] === '' ? null
                : Records::require(PersonFieldSection::query(), $data['section'], 'section')->getKey();
            unset($data['section']);
        }
        if (array_key_exists('unique', $data)) {
            $data['is_unique'] = $data['unique'];
            unset($data['unique']);
        }
        if ($model !== null && array_key_exists('type', $data) && $data['type'] !== $model->type && $model->values()->exists()) {
            throw ValidationException::withMessages(['type' => (string) __('person_fields.type_locked')]);
        }
        $type = (string) ($data['type'] ?? $model?->type);
        // When the field gets its value by itself means something else for another type: it starts with the default there.
        $merged = $data + ($model?->only(['multiple', 'number_format', 'required', 'is_unique', 'reminder_days', 'portal', ...($type === $model->type ? ['auto_assign'] : [])]) ?? []);
        $clean = PersonFieldResource::clean(['type' => $type] + $merged, $model);
        if ($type === 'choice') {
            $this->checkChoices($clean, $model);
        }

        return array_intersect_key($clean, array_flip(['name', 'type', 'multiple', 'choices', 'help', 'required', 'is_unique', 'active', 'sort', 'view_area', 'edit_area', 'reminder_days', 'number_format', 'next_number', 'auto_assign', 'portal', 'section_id']));
    }

    /**
     * The choices as ChoiceList takes them (its rules hold for every way), at least one of them offered, and one choice only while nobody has several.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    private function checkChoices(array $data, ?PersonField $model): void
    {
        $given = $data['choices'] ?? null;
        $errors = is_array($given) ? ChoiceList::errors($given, $model?->choices) : [];
        $offered = is_array($given) ? array_filter($given, fn (mixed $choice): bool => ! is_array($choice) || ($choice['active'] ?? true) !== false) : $model?->choices->where('active', true)->all();
        if ($offered === null || $offered === []) {
            $errors += ['choices' => (string) __('fields.errors.needed')];
        }
        $several = $model === null ? null : PersonFieldResource::severalProblem($model, (bool) ($data['multiple'] ?? false));
        $errors += $several === null ? [] : ['multiple' => $several];
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * For whom the field is: [applies_to, group ids], or null when the request changes neither.
     *
     * @return array{0: string, 1: list<int>}|null
     */
    private function groups(Request $request, ?PersonField $model): ?array
    {
        $data = $request->validate([
            'applies_to' => ['sometimes', Rule::in(PersonField::APPLIES_TO)],
            'groups' => ['sometimes', 'nullable', 'array', 'max:100'], 'groups.*' => ['required'],
        ]);
        if (! array_key_exists('applies_to', $data) && ! array_key_exists('groups', $data)) {
            return null;
        }
        $appliesTo = (string) ($data['applies_to'] ?? (($data['groups'] ?? []) !== [] ? 'groups' : ($model->applies_to ?? 'all')));
        $ids = array_key_exists('groups', $data)
            ? array_map(fn (mixed $ref, int|string $i) => (int) Records::require(Group::query(), $ref, 'groups.'.$i)->getKey(), array_values((array) $data['groups']), array_keys(array_values((array) $data['groups'])))
            : ($model !== null ? PersonFields::groupIds($model) : []);

        return [$appliesTo, $ids];
    }

    /** @return array<string, mixed> */
    private function present(PersonField $f): array
    {
        return [
            'id' => $f->id, 'name' => $f->name, 'type' => $f->type, 'multiple' => $f->isMultiple(), 'choices' => $f->takesChoices() ? ChoiceList::present($f->choices) : null, 'help' => $f->help,
            'required' => $f->required, 'unique' => $f->isUnique(), 'active' => $f->active, 'sort' => $f->sort,
            'view_area' => $f->view_area, 'edit_area' => $f->edit_area,
            'scopes' => ['read' => PersonFields::apiScope($f->view_area), 'write' => PersonFields::apiScope($f->edit_area, 'edit')],
            'visible' => PersonFields::apiMayView($f), 'editable' => PersonFields::apiMayEdit($f),
            'reminder_days' => $f->reminder_days, 'number_format' => $f->type === 'auto_number' ? $f->number_format : null,
            'next_number' => $f->type === 'auto_number' ? $f->next_number : null, 'auto_assign' => PersonField::autoAssignOf($f->type, $f->auto_assign), 'portal' => $f->portal,
            'applies_to' => $f->applies_to, 'groups' => $f->forGroups() ? $f->groups()->orderBy('name')->get(['groups.id', 'groups.name'])->map(fn (Group $g) => ['id' => $g->id, 'name' => $g->name])->values()->all() : [],
            'section' => $f->section_id !== null ? ['id' => $f->section_id, 'name' => (string) PersonFieldSection::query()->whereKey($f->section_id)->value('name')] : null,
            'placeholder' => '{{ '.PersonFields::placeholder($f).' }}',
        ];
    }
}
