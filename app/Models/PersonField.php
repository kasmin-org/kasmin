<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasInternalKey;
use App\Support\People\PersonFields;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An own field for people (V8): text, number, date, a choice of one (choice) or several (choices), or an automatic
 * number (auto_number, e.g. the member number). Administration decides the name, whether it is required, the order and
 * who sees and edits it (an area of the permissions). Unencrypted: confidential data belong into forms.
 *
 * @property int $id
 * @property string $key
 * @property string $name
 * @property string $type
 * @property list<string>|null $choices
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
 * @property string|null $auto_assign
 * @property string $portal hidden, visible or editable: what the person and its legal guardians do with it in the portal
 * @property Carbon|null $created_at
 */
class PersonField extends Model
{
    use Auditable;
    use HasInternalKey;

    public const TYPES = ['text', 'number', 'date', 'choice', 'choices', 'auto_number'];

    /** When an automatic number is given out: to every new person, with the first membership, or only by hand. */
    public const AUTO_ASSIGN = ['new', 'members', 'manual'];

    public const DEFAULT_FORMAT = '{number}';

    /** In the portal: not shown, shown to the person (and its legal guardians), or changed by them (never automatic numbers). */
    public const PORTAL = ['hidden', 'visible', 'editable'];

    protected $guarded = ['id', 'key'];

    protected $attributes = ['view_area' => 'people', 'edit_area' => 'people', 'required' => false, 'is_unique' => false, 'active' => true, 'sort' => 0, 'next_number' => 1, 'portal' => 'hidden'];

    protected static function booted(): void
    {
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
        return ['choices' => 'array', 'required' => 'boolean', 'is_unique' => 'boolean', 'active' => 'boolean', 'sort' => 'integer', 'reminder_days' => 'integer', 'next_number' => 'integer'];
    }

    /** @return HasMany<PersonFieldValue, $this> */
    public function values(): HasMany
    {
        return $this->hasMany(PersonFieldValue::class);
    }

    public function label(): string
    {
        return $this->name;
    }

    public function isMultiple(): bool
    {
        return $this->type === 'choices';
    }

    /** Unique values: always for automatic numbers, for text and numbers when chosen. */
    public function isUnique(): bool
    {
        return $this->type === 'auto_number' || ($this->is_unique && in_array($this->type, ['text', 'number'], true));
    }

    /** The column of person_field_values that holds the value. */
    public function column(): string
    {
        return match ($this->type) {
            'number' => 'number_value',
            'date' => 'date_value',
            default => 'text_value',
        };
    }

    /** @return list<string> */
    public function choiceList(): array
    {
        return array_values(array_filter(array_map(fn ($c) => trim((string) $c), $this->choices ?? []), fn (string $c) => $c !== ''));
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
                return ($at ?? now())->format('Y');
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
