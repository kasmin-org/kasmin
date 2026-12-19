<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasChoices;
use App\Models\Concerns\HasInternalKey;
use App\Support\Forms\SensitivityGuard;
use App\Support\Forms\YearSinceBirth;
use App\Support\Lists\OwnLists;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A question of a form.
 *
 * @property int $id
 * @property int $form_id
 * @property string $key
 * @property string $type one of TYPES
 * @property string|null $label
 * @property string|null $help
 * @property array<string, mixed>|null $options by type – text: multiline, format; choice: multiple; number, date: min, max; person: number (asks for it), format;
 *                                              repeater: fields (key => label of a column); person_field: person_field (key of the custom field)
 * @property-read Collection<int, FieldChoice> $choices
 * @property bool $required
 * @property string $scope
 * @property string $sensitivity
 * @property bool $carry_over
 */
class FormField extends BaseModel
{
    use Auditable;
    use HasChoices;
    use HasInternalKey;

    public const TYPES = ['text', 'choice', 'number', 'date', YearSinceBirth::TYPE, 'phone', 'email', 'person', 'consent', 'repeater', 'person_field'];

    /** What makes a field confidential: health data, identity and insurance numbers (FB08). */
    public const array CONFIDENTIAL = ['health', 'identity'];

    protected $guarded = ['id'];

    protected $attributes = ['sensitivity' => 'normal', 'carry_over' => true, 'required' => false, 'scope' => 'participant'];

    protected function casts(): array
    {
        return ['options' => 'array', 'required' => 'boolean', 'carry_over' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::updating(fn (FormField $field) => SensitivityGuard::field($field));
        static::updated(fn (FormField $field) => $field->wasChanged('sensitivity') && ! $field->isConfidential() && $field->form?->health_data === true ? OwnLists::close([$field->id]) : null);
        static::deleting(fn (FormField $field) => SensitivityGuard::field($field, deleting: true));
    }

    /** @return BelongsTo<Form, $this> */
    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }

    /** Confidential fields never appear in mails, notifications or logs (FB08). */
    public function isConfidential(): bool
    {
        return in_array($this->sensitivity, self::CONFIDENTIAL, true);
    }

    /** The key of a field is made from its label once; answers and placeholders refer to it. */
    protected function internalKeySource(): string
    {
        return (string) $this->label;
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    protected function internalKeyScope(Builder $query): Builder
    {
        return $query->where('form_id', $this->form_id);
    }

    public function labelText(): string
    {
        return $this->label ?: $this->key;
    }

    public function helpText(): ?string
    {
        return $this->help ?: null;
    }

    /** A year since birth has choices besides the years, e.g. "No" and "Unknown". */
    public function takesChoices(): bool
    {
        return in_array($this->type, ['choice', YearSinceBirth::TYPE], true);
    }

    /** A text of several lines. */
    public function isMultiline(): bool
    {
        return $this->type === 'text' && (bool) ($this->options['multiline'] ?? false);
    }

    /** Several choices at once. */
    public function isMultiple(): bool
    {
        return $this->type === 'choice' && (bool) ($this->options['multiple'] ?? false);
    }

    /**
     * Whether the question without an answer is open: it is required, or it offers a choice for "nothing to report" – who has nothing to say could
     * have said so. Only then an empty answer is a missing one, never a "no" (N11, 47).
     */
    public function expectsAnswer(): bool
    {
        return $this->required || $this->asAsked()->choices->contains(fn (FieldChoice $choice): bool => $choice->active && $choice->means_none);
    }

    /** @return list<string> sub-field keys of a repeater */
    public function subFields(): array
    {
        return array_map(strval(...), array_keys((array) ($this->options['fields'] ?? [])));
    }

    public function subFieldLabel(string $key): string
    {
        $label = ((array) ($this->options['fields'] ?? []))[$key] ?? null;

        return is_scalar($label) && (string) $label !== '' ? (string) $label : $key;
    }

    private PersonField|false|null $custom = false;

    /** A question that stands for a custom field, so that a list shows and judges the field like a question (FormValue). */
    public static function asking(PersonField $field): self
    {
        $question = new self(['type' => 'person_field', 'label' => $field->name, 'required' => $field->required, 'options' => ['person_field' => $field->key]]);
        $question->custom = $field;

        return $question;
    }

    /**
     * The custom field of a question that writes into one (V8, type person_field), also one that is switched off – its answers can still be read;
     * null when it is gone. Read once per question, with its choices: the lists of an event ask for every person.
     */
    public function customField(): ?PersonField
    {
        if ($this->custom === false) {
            $key = $this->type === 'person_field' ? ($this->options['person_field'] ?? null) : null;
            $this->custom = is_string($key) && $key !== '' ? PersonField::query()->where('key', $key)->with('choices')->first() : null;
        }

        return $this->custom;
    }

    /** The custom field the question can be asked for: not one that is switched off. */
    public function personField(): ?PersonField
    {
        $field = $this->customField();

        return $field?->active === true ? $field : null;
    }

    private ?self $asked = null;

    /**
     * How the question is asked: one on a custom field like a question of the matching type (text, number, date, choice), with the choices of the
     * field. Other questions as they are.
     */
    public function asAsked(): self
    {
        if ($this->type !== 'person_field') {
            return $this;
        }
        if ($this->asked === null) {
            $field = $this->personField();
            $asked = $this->replicate();
            $asked->setAttribute('id', $this->getKey());
            $asked->type = in_array($field?->type, ['number', 'date', 'choice'], true) ? $field->type : 'text';
            $asked->options = $field?->isMultiple() === true ? ['multiple' => true] : null;
            $asked->help = $this->help ?: $field?->help;
            $asked->setRelation('choices', $field->choices ?? new Collection);
            $this->asked = $asked;
        }

        return $this->asked;
    }
}
