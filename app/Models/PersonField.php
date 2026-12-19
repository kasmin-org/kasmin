<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasChoices;
use App\Models\Concerns\HasInternalKey;
use App\Support\LocalTime;
use App\Support\People\CoreFields;
use App\Support\People\PersonFields;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * An own field for people (V8): text, number, date, a choice (of one or several) or an automatic number (auto_number, e.g. the
 * member number). Administration decides the name, whether it is required, the order and
 * who sees and edits it (an area of the permissions). Unencrypted: confidential data belong into forms.
 *
 * @property int $id
 * @property string $key
 * @property string $name
 * @property string $type text, number, date, choice, auto_number – or core: a fixed field of Kasmin (N7, CoreFields)
 * @property bool $multiple a choice of several at once
 * @property-read Collection<int, FieldChoice> $choices
 * @property string|null $help
 * @property bool $required
 * @property bool $is_unique
 * @property bool $active
 * @property int $sort
 * @property string $view_area
 * @property string $edit_area
 * @property int|null $reminder_days
 * @property string|null $number_format
 * @property int $next_number
 * @property array{all?: bool, people?: list<int>}|null $numbers_pending whom numbers are still to be given (0.45, in blocks)
 * @property string|null $auto_assign when the field gets its value by itself (AUTO_ASSIGN)
 * @property string $portal hidden, visible or editable: what the person and its legal guardians do with it in the portal
 * @property string $applies_to all, or groups: only for the members of its groups (P8, 0.43)
 * @property int|null $section_id the section (heading) it is shown under, null: "More details"
 * @property Carbon|null $created_at
 */
class PersonField extends BaseModel
{
    use Auditable;
    use HasChoices;
    use HasInternalKey;

    public const TYPES = ['text', 'number', 'date', 'choice', 'auto_number'];

    /**
     * When a field gets its value by itself. An automatic number (P7, 0.43): for every new person, with the first yearly
     * membership (default), with the first membership of any kind (also one for the duration of an event), or only by hand.
     * A date (N11, 36), e.g. the day of joining: the first day of such a membership, while it is empty; only by hand by default.
     */
    public const array AUTO_ASSIGN = [
        'auto_number' => ['new', 'year_membership', 'any_membership', 'manual'],
        'date' => ['year_membership', 'any_membership', 'manual'],
    ];

    public const array DEFAULT_AUTO_ASSIGN = ['auto_number' => 'year_membership', 'date' => 'manual'];

    /** For whom the field is (P8, 0.43): everybody, or only the members of the chosen groups. */
    public const APPLIES_TO = ['all', 'groups'];

    public const DEFAULT_FORMAT = '{number}';

    /** In the portal: not shown, shown to the person (and its legal guardians), or changed by them (never automatic numbers). */
    public const PORTAL = ['hidden', 'visible', 'editable'];

    protected $guarded = ['id', 'key'];

    protected $attributes = ['multiple' => false, 'view_area' => 'people', 'edit_area' => 'people', 'required' => false, 'is_unique' => false, 'active' => true, 'sort' => 0, 'next_number' => 1, 'portal' => 'hidden', 'applies_to' => 'all'];

    /** N7 (204A): the global scope that leaves out the fixed fields (type "core", CoreFields) – everything else sees own fields only. */
    public const string CUSTOM = 'custom';

    protected static function booted(): void
    {
        static::addGlobalScope(self::CUSTOM, fn (Builder $query) => $query->where($query->qualifyColumn('type'), '!=', CoreFields::TYPE));
        // The fixed fields keep what Kasmin needs (CoreFields::guard), however they are changed; they are never deleted.
        static::saving(function (PersonField $field): void {
            if ($field->isCore() || $field->getOriginal('type') === CoreFields::TYPE) {
                $field->type = CoreFields::TYPE;
                CoreFields::guard($field);
            }
        });
        static::saved(fn (PersonField $field) => $field->isCore() ? CoreFields::flush() : null);
        // N7: a new own field without a place goes to the end of the one order of fixed and own fields (not before the names).
        static::creating(function (PersonField $field): void {
            if (! $field->isCore() && $field->sort === 0) {
                $max = PersonField::query()->withoutGlobalScope(self::CUSTOM)->max('sort');
                $field->sort = (is_numeric($max) ? (int) $max : 0) + 1;
            }
        });
        static::deleting(function (PersonField $field): void {
            if ($field->isCore()) {
                throw ValidationException::withMessages(['field' => __('person_fields.core.errors.not_deletable')]);
            }
        });
        // Who may see a field is its area: only who may change the field itself moves it to another area, changes what the
        // portal shows, or deletes it with its values (otherwise the settings would open e.g. a field of the area safety).
        static::updating(function (PersonField $field): void {
            if ($field->isDirty(['view_area', 'edit_area', 'portal'])) {
                PersonFields::guardArea((new PersonField)->setRawAttributes($field->getRawOriginal(), true), $field);
            }
        });
        static::deleting(fn (PersonField $field) => PersonFields::guardArea($field));
    }

    protected function casts(): array
    {
        return ['multiple' => 'boolean', 'required' => 'boolean', 'is_unique' => 'boolean', 'active' => 'boolean', 'sort' => 'integer', 'reminder_days' => 'integer', 'next_number' => 'integer', 'numbers_pending' => 'array'];
    }

    /** N7 (204A): a fixed field of Kasmin (first name, …), not an own field. */
    public function isCore(): bool
    {
        return $this->type === CoreFields::TYPE;
    }

    /**
     * The internal key of a new own field is unique among all rows, the fixed ones ("core:…") included.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    protected function internalKeyScope(Builder $query): Builder
    {
        return $query->withoutGlobalScope(self::CUSTOM);
    }

    /** @return HasMany<PersonFieldValue, $this> */
    public function values(): HasMany
    {
        return $this->hasMany(PersonFieldValue::class);
    }

    /** @return BelongsToMany<Group, $this> the groups whose members the field is for (with applies_to "groups") */
    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class, 'person_field_groups');
    }

    /** @return BelongsTo<PersonFieldSection, $this> */
    public function section(): BelongsTo
    {
        return $this->belongsTo(PersonFieldSection::class, 'section_id');
    }

    /** Whether the field is only for the members of some groups. */
    public function forGroups(): bool
    {
        return $this->applies_to === 'groups';
    }

    public function label(): string
    {
        return $this->name;
    }

    public function takesChoices(): bool
    {
        return $this->type === 'choice';
    }

    public function isMultiple(): bool
    {
        return $this->type === 'choice' && $this->multiple;
    }

    /** Unique values: always for automatic numbers, for text and numbers when chosen. */
    public function isUnique(): bool
    {
        return $this->type === 'auto_number' || ($this->is_unique && in_array($this->type, ['text', 'number'], true));
    }

    /** When a field of this type gets its value by itself: as given, else the default of the type; null: types without that. */
    public static function autoAssignOf(string $type, mixed $given): ?string
    {
        $default = self::DEFAULT_AUTO_ASSIGN[$type] ?? null;

        return is_string($given) && in_array($given, self::AUTO_ASSIGN[$type] ?? [], true) ? $given : $default;
    }

    /** Whether Kasmin can fill the field in for everybody without a value: a number always, a date that follows the memberships. */
    public function fillsItself(): bool
    {
        return $this->type === 'auto_number' || ($this->type === 'date' && self::autoAssignOf($this->type, $this->auto_assign) !== 'manual');
    }

    /** The column of person_field_values that holds the value. */
    public function column(): string
    {
        return match ($this->type) {
            'number' => 'number_value',
            'date' => 'date_value',
            'choice' => 'choice_id',
            default => 'text_value',
        };
    }

    /**
     * The number in the format of the field: {number} the plain number, {number:4} at least four digits with leading
     * zeros, {year} the year it is given out. "M-{number:4}" gives M-0042.
     */
    public function formatNumber(int $number, ?Carbon $at = null): string
    {
        $format = trim((string) ($this->number_format ?: self::DEFAULT_FORMAT));

        return (string) preg_replace_callback('/\{(number)(?::(\d{1,2}))?\}|\{year\}/', function (array $m) use ($number, $at): string {
            if ($m[0] === '{year}') {
                return ($at ?? LocalTime::now())->format('Y');
            }

            return ($m[2] ?? '') !== '' ? str_pad((string) $number, (int) $m[2], '0', STR_PAD_LEFT) : (string) $number;
        }, $format);
    }

    /** Whether a format can give out numbers: it holds {number} or {number:N} exactly once. */
    public static function validFormat(?string $format): bool
    {
        return preg_match_all('/\{number(?::\d{1,2})?\}/', (string) ($format ?: self::DEFAULT_FORMAT)) === 1
            && mb_strlen((string) $format) <= 64 && ! str_contains(str_replace(['{number}', '{year}'], '', (string) preg_replace('/\{number:\d{1,2}\}/', '', (string) $format)), '{');
    }
}
