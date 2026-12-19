<?php

namespace App\Support\Forms;

use App\Models\Form;
use App\Models\FormField;
use App\Models\Group;
use App\Models\MailTemplate;
use App\Models\PersonField;
use App\Support\Audit\Audit;
use App\Support\Fields\ChoiceList;
use App\Support\Fields\ReadyChoices;
use App\Support\People\PersonFields;
use App\Support\Records\Records;
use App\Support\Records\UniqueName;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Form definitions as JSON, for exchange between installations and editing by API and MCP (SF09). Contains no answers.
 *
 * The file carries the internal keys of the form and its fields (B8): ids differ between installations, the keys stay
 * the same. On import a form is found by its key, otherwise by its exact name; fields are found by their key, a field
 * without a key is new (its key is made from the label). A form for groups names them by name ("groups"), as ids differ
 * too; every group must exist in the installation.
 *
 * The choices of a field are a list beside its options (N11, 47, ChoiceList). REST and MCP show them with their ids, so that a choice can be renamed; a
 * file has none, there the labels say which choice is meant.
 */
class FormDefinitions
{
    public const FORMAT = 'kasmin-form/1';

    private const array FORM = ['key', 'kind', 'name', 'description', 'applies_to', 'min_age', 'max_age', 'confirm_every_days', 'family_emergency_contacts', 'health_data', 'send_reminders', 'track_missing', 'active'];

    private const string KEY = '/^[A-Za-z0-9_-]+$/';

    private const array FIELD = ['key', 'type', 'label', 'help', 'options', 'required', 'scope', 'sensitivity', 'carry_over', 'list_use'];

    /**
     * @param  bool  $ids  with the ids of the choices (REST, MCP) – not for a file, which may go to another installation
     * @return array<string, mixed>
     */
    public function export(Form $form, bool $ids = false): array
    {
        // Groups by their names: ids differ between installations (P8, 0.43).
        $groups = $form->applies_to === 'groups' ? ['groups' => Group::query()->whereIn('id', Audience::groupIds($form))->orderBy('name')->pluck('name')->all()] : [];

        // The mail templates of the form by their internal keys (N4); null = the general templates.
        $mails = [];
        foreach (array_keys(Form::MAILS) as $kind) {
            $id = $form->getAttribute($kind.'_template_id');
            $mails[$kind] = $id !== null ? MailTemplate::query()->whereKey($id)->value('key') : null;
        }

        return ['format' => self::FORMAT] + $form->only(self::FORM) + $groups + ['mail_templates' => $mails, 'fields' => $form->fields()->get()->map(fn (FormField $f) => $f->only(self::FIELD)
            + ($f->takesChoices() ? ['choices' => ChoiceList::present($f->choices, $ids)] : []))->values()->all()];
    }

    /**
     * Creates the form or replaces the definition of the form (new version; answers stay): $into, else the form with the
     * key of the file, else the form with its exact name. Fields that are not in the definition are removed.
     *
     * @param  array<string, mixed>  $definition
     */
    public function import(array $definition, ?Form $into = null): Form
    {
        $data = validator($definition, $this->rules())->validate();
        if (isset($data['min_age'], $data['max_age']) && $data['max_age'] < $data['min_age']) {
            throw ValidationException::withMessages(['max_age' => [__('admin.form.max_age_below_min')]]);
        }
        /** @var array<array-key, array<string, mixed>> $fields */
        $fields = $data['fields'];
        // A label only once per form (R14).
        if (($double = FieldLabels::duplicates(array_column($fields, 'label'))) !== []) {
            throw ValidationException::withMessages(['fields' => [FieldLabels::message($double)]]);
        }
        $groups = $this->groups($data);
        $form = $into ?? (isset($data['key']) ? Form::query()->where('key', $data['key'])->first() : null)
            ?? Records::findByName(Form::query()->where('kind', $data['kind']), (string) $data['name'], 'name');
        // The kind of an existing form never changes (see below): its questions are checked against that kind.
        $this->checkCustomFields($fields, $form !== null ? (string) $form->kind : (string) $data['kind']);
        $this->checkChoices($fields, $form);
        validator(['name' => $data['name']], ['name' => [new UniqueName(Form::query(), $form?->getKey())]])->validate();

        return DB::transaction(function () use ($data, $fields, $form, $groups) {
            // Not while somebody else saves the form (the form editor does the same).
            $form = $form !== null ? Form::query()->whereKey($form->id)->lockForUpdate()->firstOrFail() : null;
            $attributes = array_intersect_key($data, array_flip(self::FORM)) + $this->mailTemplates($data);
            unset($attributes['key']); // the key of a form never changes
            if ($form === null) {
                $key = $data['key'] ?? null;
                $form = Form::query()->create($attributes + ['key' => $key !== null && Form::query()->where('key', $key)->doesntExist() ? $key : null, 'sort' => (int) Form::query()->max('sort') + 10]);
            } else {
                unset($attributes['kind']); // answers of one kind cannot become answers of another kind
                $form->update($attributes + ['version' => $form->version + 1]);
            }
            if ($groups !== null || array_key_exists('applies_to', $data)) {
                Audience::setGroups($form, (string) $form->applies_to, $groups ?? Audience::groupIds($form));
            }
            foreach ($form->fields()->whereNotIn('key', array_values(array_filter(array_column($fields, 'key'))))->get() as $removed) {
                $removed->delete();
            }
            foreach (array_values($fields) as $i => $field) {
                $values = array_intersect_key($field, array_flip([...self::FIELD, 'choices'])) + ['options' => null, 'help' => null, 'list_use' => null, 'sort' => ($i + 1) * 10];
                $existing = isset($field['key']) ? $form->fields()->where('key', $field['key'])->first() : null;
                $values['options'] = self::options($values['options'], $existing);
                if ($existing === null && $field['type'] === YearSinceBirth::TYPE) {
                    $values += ['choices' => ReadyChoices::besidesYears()]; // as the form editor proposes them
                }
                $existing?->update($values) ?? $form->fields()->create($values);
            }
            Audit::record('form.definition_imported', $form, null, ['fields' => count($fields)]);

            return $form->load('fields');
        });
    }

    /**
     * The choices of every field, each mistake with its place ("fields.3.choices.0.id"): an id of another field or of another installation is refused,
     * never taken for the choice that happens to have it here.
     *
     * @param  array<array-key, array<string, mixed>>  $fields
     *
     * @throws ValidationException
     */
    private function checkChoices(array $fields, ?Form $form): void
    {
        $errors = [];
        foreach (array_values($fields) as $i => $field) {
            $existing = isset($field['key']) ? $form?->fields->firstWhere('key', $field['key']) : null;
            $choices = $field['choices'] ?? null;
            if (is_array($choices) && in_array($field['type'], ['choice', YearSinceBirth::TYPE], true)) {
                $errors += ChoiceList::errors($choices, $existing?->choices, 'fields.'.$i.'.choices');
            }
            $offered = is_array($choices) ? collect($choices)->reject(fn (mixed $choice): bool => is_array($choice) && ($choice['active'] ?? true) === false) : $existing?->choices->where('active', true);
            if ($field['type'] === 'choice' && ($offered === null || $offered->isEmpty())) {
                $errors += ['fields.'.$i.'.choices' => (string) __('fields.errors.needed')];
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * The options of a field as they are stored. The columns of a repeatable group are key => label; a list of labels is taken too: a column that has
     * this label already keeps its key, as answers refer to it, a new one gets its own (Columns).
     *
     * @return array<string, mixed>|null
     */
    private static function options(mixed $options, ?FormField $existing): ?array
    {
        if (! is_array($options)) {
            return null;
        }
        if (is_array($options['fields'] ?? null) && array_is_list($options['fields'])) {
            $options['fields'] = Columns::keyed(array_map(fn (mixed $label): array => ['label' => $label], $options['fields']), (array) ($existing->options['fields'] ?? []));
        }

        /** @var array<string, mixed> $options */
        return $options;
    }

    /**
     * The chosen mail templates as columns; a kind that is not in the definition stays as it is.
     *
     * @param  array<array-key, mixed>  $data
     * @return array<string, int|null>
     */
    private function mailTemplates(array $data): array
    {
        $columns = [];
        foreach ((array) ($data['mail_templates'] ?? []) as $kind => $key) {
            $id = $key === null ? null : MailTemplate::query()->where('key', $key)->value('id');
            $columns[$kind.'_template_id'] = is_numeric($id) ? (int) $id : null;
        }

        return $columns;
    }

    /**
     * Questions on custom fields (V8): only in questions of an event, on a custom field that exists here (by its internal
     * key), is no automatic number, and that whoever saves the form may change.
     *
     * @param  array<array-key, array<string, mixed>>  $fields
     *
     * @throws ValidationException|AuthorizationException
     */
    private function checkCustomFields(array $fields, string $kind): void
    {
        foreach (array_values($fields) as $i => $field) {
            if ($field['type'] === YearSinceBirth::TYPE && $kind !== 'person') {
                throw ValidationException::withMessages(["fields.{$i}.type" => 'A year since birth belongs to person forms (kind person), which know the birth date.']);
            }
            if ($field['type'] !== 'person_field') {
                continue;
            }
            if ($kind !== 'registration') {
                throw ValidationException::withMessages(["fields.{$i}.type" => 'Questions on custom fields belong to questions of an event (kind registration).']);
            }
            $key = is_array($field['options'] ?? null) ? ($field['options']['person_field'] ?? null) : null;
            $custom = is_string($key) ? PersonField::query()->where('key', $key)->first() : null;
            if ($custom === null || $custom->type === 'auto_number') {
                throw ValidationException::withMessages(["fields.{$i}.options.person_field" => 'Name a custom field by its internal key (see GET /person-fields); automatic numbers cannot be asked.']);
            }
            if (! PersonFields::editableNow($custom)) {
                throw new AuthorizationException('A question on the custom field '.$custom->name.' needs the right to change it ('.PersonFields::apiScope($custom->edit_area, 'edit').').');
            }
        }
    }

    /**
     * The groups of a form for groups (P8, 0.43): ids or exact names; every one must exist here.
     *
     * @param  array<string, mixed>  $data
     * @return list<int>|null null when the definition names none
     *
     * @throws ValidationException
     */
    private function groups(array $data): ?array
    {
        if (! array_key_exists('groups', $data)) {
            return null;
        }
        $ids = [];
        foreach (array_values((array) $data['groups']) as $i => $ref) {
            $ids[] = (int) Records::require(Group::query(), $ref, 'groups.'.$i)->getKey();
        }

        return $ids;
    }

    /** @return array<string, mixed> */
    private function rules(): array
    {
        $key = ['sometimes', 'nullable', 'string', 'max:64', 'regex:'.self::KEY];

        return [
            'format' => ['required', Rule::in([self::FORMAT])],
            'key' => $key,
            'kind' => ['required', Rule::in(array_keys((array) __('admin.form.kinds')))],
            'name' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:2000'],
            'applies_to' => ['sometimes', Rule::in(Audience::VALUES)],
            'groups' => ['sometimes', 'nullable', 'array', 'max:100'], 'groups.*' => ['required'],
            'min_age' => ['nullable', 'integer', 'min:0', 'max:120'],
            'max_age' => ['nullable', 'integer', 'min:0', 'max:120'],
            'health_data' => ['boolean'], 'send_reminders' => ['boolean'], 'track_missing' => ['boolean'],
            'mail_templates' => ['sometimes', 'nullable', 'array:'.implode(',', array_keys(Form::MAILS))],
            // N7 (225B): only templates of the groups the admin interface offers (Forms, Event); others are refused with 422.
            'mail_templates.*' => ['nullable', 'string', Rule::exists('mail_templates', 'key')->whereIn('group', Form::MAIL_TEMPLATE_GROUPS)],
            'confirm_every_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'family_emergency_contacts' => ['boolean'], 'active' => ['boolean'],
            'fields' => ['required', 'array', 'min:1', 'max:200'],
            'fields.*.key' => [...$key, 'distinct'],
            'fields.*.type' => ['required', Rule::in(FormField::TYPES)],
            'fields.*.label' => ['required', 'string', 'max:500'],
            'fields.*.help' => ['nullable', 'string', 'max:2000'],
            'fields.*.options' => ['nullable', 'array:multiline,multiple,fields,format,number,min,max,person_field'],
            'fields.*.options.person_field' => ['nullable', 'string', 'max:64'],
            'fields.*.choices' => ['sometimes', 'array'], // its entries: ChoiceList::errors()
            'fields.*.options.fields' => ['nullable', 'array', 'max:10'],
            'fields.*.options.fields.*' => ['string', 'max:200'],
            'fields.*.options.multiline' => ['nullable', 'boolean'], 'fields.*.options.multiple' => ['nullable', 'boolean'], 'fields.*.options.number' => ['nullable', 'boolean'],
            'fields.*.options.format' => ['nullable', 'string', 'max:64'],
            'fields.*.options.min' => ['nullable', 'regex:/^-?\d+(\.\d+)?$|^\d{4}-\d{2}-\d{2}$/'], 'fields.*.options.max' => ['nullable', 'regex:/^-?\d+(\.\d+)?$|^\d{4}-\d{2}-\d{2}$/'],
            'fields.*.required' => ['boolean'], 'fields.*.carry_over' => ['boolean'],
            'fields.*.scope' => ['string', Rule::in(array_keys((array) __('admin.form.scopes')))],
            'fields.*.sensitivity' => ['required', Rule::in(['normal', 'health', 'identity'])],
            'fields.*.list_use' => ['nullable', 'array'], 'fields.*.list_use.*' => ['string', 'max:32'],
        ];
    }
}
