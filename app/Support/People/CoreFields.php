<?php

namespace App\Support\People;

use App\Models\PersonField;
use App\Models\PersonFieldSection;
use App\Support\Mail\Letters;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * N7 (204A): the fixed fields of a person – first and last name, date of birth, gender, e-mail address, mobile number,
 * address and country – on the page of the fields next to the own fields (V8), in one order. Each is a row of person_fields
 * of the type "core" (key "core:<field>"), which the model hides from everything that works with own fields (a global
 * scope): values, exports, placeholders, filters, forms and the REST endpoints of the own fields never see it.
 *
 * What can change: the name (empty: the standard name of the language), a help text, the place in the order and the section, whether the
 * administration shows it (column "active"), whether the portal shows it ("portal": visible/hidden) and whether it is
 * required. The type stays, it cannot be deleted. Rules that keep what Kasmin needs (guard(), for the interface, REST, MCP
 * and the switches of the list alike):
 * - first and last name and the e-mail address are always shown (admin and portal); the names are always required;
 * - the e-mail address is never required while children are used (they often have none of their own); what is set counts without;
 * - a required field is shown somewhere – required counts only where the field is shown.
 * Hiding something Kasmin uses (date of birth → age limits, …) is allowed after a warning (dependencies()).
 */
final class CoreFields
{
    public const string TYPE = 'core';

    public const string PREFIX = 'core:';

    /** In the standard order. */
    public const array KEYS = ['first_name', 'last_name', 'birth_date', 'gender', 'email', 'mobile', 'address', 'country'];

    /** Always shown, in the administration and in the portal. */
    public const array ALWAYS_SHOWN = ['first_name', 'last_name', 'email'];

    public const array ALWAYS_REQUIRED = ['first_name', 'last_name'];

    /** The columns of people behind each field (the address is three of them). */
    public const array COLUMNS = ['first_name' => ['first_name'], 'last_name' => ['last_name'], 'birth_date' => ['birth_date'], 'gender' => ['gender'],
        'email' => ['email'], 'mobile' => ['mobile'], 'address' => ['street', 'postal_code', 'city'], 'country' => ['country']];

    private const string CACHE = 'kasmin.core_fields';

    /**
     * The fixed fields by key, in the standard order of KEYS; without a database (an installer command) the defaults, not saved.
     *
     * @return Collection<string, PersonField>
     */
    public static function all(): Collection
    {
        if (app()->bound(self::CACHE)) {
            /** @var Collection<string, PersonField> */
            return app(self::CACHE);
        }
        $rows = collect();
        try {
            $rows = PersonField::query()->withoutGlobalScope(PersonField::CUSTOM)->where('type', self::TYPE)->get()->keyBy(fn (PersonField $f) => self::keyOf($f));
        } catch (Throwable) {
            // no database yet: the defaults
        }
        /** @var Collection<string, PersonField> $all */
        $all = collect(self::KEYS)->mapWithKeys(fn (string $key, int $i) => [$key => $rows[$key] ?? self::defaultRow($key, $i)]);
        app()->instance(self::CACHE, $all);

        return $all;
    }

    /** Forgets what all() read (after a change). */
    public static function flush(): void
    {
        app()->forgetInstance(self::CACHE);
    }

    public static function field(string $key): PersonField
    {
        return self::all()[$key] ?? throw new \InvalidArgumentException("No fixed field {$key}.");
    }

    /** "birth_date" of the row "core:birth_date". */
    public static function keyOf(PersonField $field): string
    {
        return substr($field->key, strlen(self::PREFIX));
    }

    /** The unsaved row of a field as the installation creates it. */
    public static function defaultRow(string $key, int $index): PersonField
    {
        $field = new PersonField;
        $field->forceFill(self::defaults($key, $index));

        return $field;
    }

    /** @return array<string, mixed> the columns of a new row */
    public static function defaults(string $key, int $index): array
    {
        return ['key' => self::PREFIX.$key, 'name' => '', 'type' => self::TYPE, 'required' => in_array($key, self::ALWAYS_REQUIRED, true), 'is_unique' => false,
            'active' => true, 'sort' => $index + 1, 'view_area' => 'people', 'edit_area' => 'people', 'portal' => 'visible', 'applies_to' => 'all', 'next_number' => 1];
    }

    /** The name shown: the own one, or the standard name in the language of the installation. */
    public static function label(string $key): string
    {
        $name = trim(self::field($key)->name);

        return $name !== '' ? $name : self::defaultLabel($key);
    }

    /** The own help text, shown below the field wherever somebody fills it in (N11, S6); null: none. */
    public static function help(string $key): ?string
    {
        $help = trim((string) self::field($key)->help);

        return $help !== '' ? $help : null;
    }

    /** N8 (241B): the fixed field a column of people belongs to ("street" → "address"); null for any other column. */
    public static function fieldOf(string $column): ?string
    {
        foreach (self::COLUMNS as $key => $columns) {
            if (in_array($column, $columns, true)) {
                return $key;
            }
        }

        return null;
    }

    /**
     * N8 (241B): the name of a column of a fixed field – the name of the field; a part of the address is named by its part
     * ("City"), after the own name of the address when it has one ("Home address – City").
     */
    public static function columnLabel(string $column): string
    {
        $key = self::fieldOf($column) ?? throw new \InvalidArgumentException("No column of a fixed field: {$column}.");
        if (count(self::COLUMNS[$key]) === 1) {
            return self::label($key);
        }
        $part = (string) __('admin.person.'.$column);

        return trim(self::field($key)->name) !== '' ? self::label($key).' – '.$part : $part;
    }

    public static function defaultLabel(string $key): string
    {
        return (string) __('admin.person.'.$key);
    }

    public static function shownInAdmin(string $key): bool
    {
        return in_array($key, self::ALWAYS_SHOWN, true) || self::field($key)->active;
    }

    public static function shownInPortal(string $key): bool
    {
        return in_array($key, self::ALWAYS_SHOWN, true) || self::field($key)->portal !== 'hidden';
    }

    /** Required where it is shown. */
    public static function required(string $key): bool
    {
        return in_array($key, self::ALWAYS_REQUIRED, true) || (! self::neverRequired($key) && self::field($key)->required);
    }

    /** N11 (31): children often have no address of their own, so it is never required while they are used; the setting stays for later. */
    private static function neverRequired(string $key): bool
    {
        return $key === 'email' && Children::used();
    }

    /** Why "required" or "shown" of a fixed field cannot be changed (N11, 31: said where the setting stands); null when it can. */
    public static function whyLocked(string $key, string $setting): ?string
    {
        $why = match (true) {
            $setting === 'required' => in_array($key, self::ALWAYS_REQUIRED, true) ? 'always_required' : (self::neverRequired($key) ? 'never_required' : null),
            ! in_array($key, self::ALWAYS_SHOWN, true) => null,
            default => $key === 'email' ? 'email_shown' : 'name_shown',
        };

        return $why === null ? null : (string) __('person_fields.core.why.'.$why);
    }

    public static function purpose(string $key): string
    {
        $text = 'person_fields.core.purpose.'.$key;

        return trans()->has($text.'_without_children') ? Children::text($text) : Letters::text($text);
    }

    /** What stops working when the field is hidden; empty for the fields that are always shown. */
    public static function dependencies(string $key): string
    {
        $text = Letters::text('person_fields.core.dependencies.'.$key);

        return $text !== 'person_fields.core.dependencies.'.$key ? $text : '';
    }

    /**
     * The keys in the order of the page of the fields: the order of the person form and the portal.
     *
     * @param  list<string>|null  $keys  only these
     * @return list<string>
     */
    public static function ordered(?array $keys = null): array
    {
        $all = self::all()->sortBy(fn (PersonField $f, string $key) => [$f->sort, array_search($key, self::KEYS, true)]);

        return array_values(array_filter(array_keys($all->all()), fn (string $k) => $keys === null || in_array($k, $keys, true)));
    }

    /**
     * Checks a fixed field before it is saved (model event: the form, the switches of the list, REST and MCP).
     *
     * @throws ValidationException
     */
    public static function guard(PersonField $field): void
    {
        $key = self::keyOf($field);
        if (! in_array($key, self::KEYS, true)) {
            throw ValidationException::withMessages(['key' => __('person_fields.core.errors.unknown', ['key' => $key])]);
        }
        $name = trim($field->name) !== '' ? $field->name : self::defaultLabel($key);
        if ($field->isDirty('type') && $field->exists) {
            $field->type = self::TYPE; // the type never changes
        }
        if (in_array($key, self::ALWAYS_SHOWN, true) && (! $field->active || $field->portal === 'hidden')) {
            throw ValidationException::withMessages(['active' => __('person_fields.core.errors.always_shown', ['name' => $name])]);
        }
        if (in_array($key, self::ALWAYS_REQUIRED, true) && ! $field->required) {
            throw ValidationException::withMessages(['required' => __('person_fields.core.errors.always_required', ['name' => $name])]);
        }
        if (self::neverRequired($key) && $field->required && $field->isDirty('required')) {
            throw ValidationException::withMessages(['required' => __('person_fields.core.errors.never_required', ['name' => $name])]);
        }
        if ($field->required && ! $field->active && $field->portal === 'hidden') {
            throw ValidationException::withMessages(['required' => __('person_fields.core.errors.required_hidden')]);
        }
        if (! in_array($field->portal, ['visible', 'hidden'], true)) {
            $field->portal = 'visible';
        }
        // Nothing of the own fields: the areas are those of people, for everybody, no numbers, no choices.
        $field->forceFill(['view_area' => 'people', 'edit_area' => 'people', 'applies_to' => 'all', 'multiple' => false, 'is_unique' => false, 'reminder_days' => null, 'number_format' => null, 'auto_assign' => null]);
    }

    /**
     * Changes a fixed field (the dialog of the page, REST, MCP): name (null or empty: the standard name), help text, sort, section
     * (id or null), shown_in_admin, portal (visible/hidden), required. Only what is given changes.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public static function update(string $key, array $data): PersonField
    {
        $field = self::field($key);
        $values = [];
        if (array_key_exists('name', $data)) {
            $values['name'] = is_string($data['name']) ? mb_substr(trim($data['name']), 0, 150) : '';
        }
        if (array_key_exists('help', $data)) {
            $values['help'] = is_string($data['help']) && trim($data['help']) !== '' ? mb_substr(trim($data['help']), 0, 255) : null;
        }
        if (array_key_exists('sort', $data)) {
            $values['sort'] = is_numeric($data['sort']) ? max(0, (int) $data['sort']) : 0;
        }
        if (array_key_exists('section_id', $data)) {
            $section = $data['section_id'];
            $values['section_id'] = $section === null || $section === '' ? null : (PersonFieldSection::query()->find(is_numeric($section) ? (int) $section : 0)->id
                ?? throw ValidationException::withMessages(['section' => __('validation.exists', ['attribute' => 'section'])]));
        }
        foreach (['shown_in_admin' => 'active', 'required' => 'required'] as $in => $column) {
            if (array_key_exists($in, $data)) {
                $values[$column] = (bool) $data[$in];
            }
        }
        if (array_key_exists('portal', $data)) {
            $values['portal'] = in_array($data['portal'], ['visible', 'hidden'], true) ? $data['portal']
                : throw ValidationException::withMessages(['portal' => __('validation.in', ['attribute' => 'portal'])]);
        }
        $field->fill($values)->save();
        self::flush();

        return $field;
    }

    /**
     * REST and MCP (PATCH /people/{id}): a required fixed field is not emptied – as the own fields (PersonFields::setMany()).
     * The columns given empty whose field is required are refused with 422.
     *
     * @param  array<string, mixed>  $data  columns of a person
     *
     * @throws ValidationException
     */
    public static function refuseEmptying(array $data): void
    {
        $errors = [];
        foreach (self::COLUMNS as $key => $columns) {
            if (! self::required($key)) {
                continue;
            }
            foreach ($columns as $column) {
                if (array_key_exists($column, $data) && trim((string) (is_scalar($data[$column]) ? $data[$column] : '')) === '') {
                    $errors[$column] = __('validation.required', ['attribute' => self::label($key)]);
                }
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * A fixed field for REST and MCP.
     *
     * @return array<string, mixed>
     */
    public static function present(string $key): array
    {
        $field = self::field($key);

        return ['key' => $key, 'name' => self::label($key), 'own_name' => trim($field->name) !== '' ? $field->name : null, 'standard_name' => self::defaultLabel($key),
            'help' => self::help($key), 'type' => self::TYPE, 'sort' => $field->sort, 'section_id' => $field->section_id, 'shown_in_admin' => self::shownInAdmin($key), 'portal' => self::shownInPortal($key) ? 'visible' : 'hidden',
            'required' => self::required($key), 'columns' => self::COLUMNS[$key],
            'locked' => ['hide' => self::whyLocked($key, 'shown') !== null, 'required' => self::whyLocked($key, 'required') !== null, 'type' => true, 'delete' => true],
            'locked_because' => ['hide' => self::whyLocked($key, 'shown'), 'required' => self::whyLocked($key, 'required')],
            'purpose' => self::purpose($key), 'dependencies' => self::dependencies($key) !== '' ? self::dependencies($key) : null];
    }
}
