<?php

namespace App\Models\Concerns;

use App\Models\BaseModel;
use App\Models\FieldChoice;
use App\Support\Fields\ChoiceList;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A field with choices (N11, 47): a question in a form or a custom field. The choices are records of their own, but they are given with the
 * field – fill(['choices' => ['S', 'M', ['label' => 'Other:', 'with_text' => true]]]) – and saved right after it by ChoiceList.
 *
 * @phpstan-require-extends BaseModel
 */
trait HasChoices
{
    /** @var array<array-key, mixed>|null the choices given with the field, until it is saved */
    private ?array $givenChoices = null;

    public static function bootHasChoices(): void
    {
        static::saved(function (self $field): void {
            $field->saveGivenChoices();
        });
    }

    /** Whether the type of the field has choices. */
    abstract public function takesChoices(): bool;

    /** @return HasMany<FieldChoice, $this> in their order, the ones no longer offered included */
    public function choices(): HasMany
    {
        return $this->hasMany(FieldChoice::class)->orderBy('sort')->orderBy('id');
    }

    /** @param  array<array-key, mixed>|null  $choices  the whole list, see ChoiceList::save(); null: they stay as they are */
    public function setChoicesAttribute(?array $choices): void
    {
        $this->givenChoices = $choices;
    }

    private function saveGivenChoices(): void
    {
        // Another type without choices: they go as if each was taken out.
        $choices = $this->takesChoices() ? $this->givenChoices : ($this->wasChanged('type') ? [] : null);
        $this->givenChoices = null;
        if ($choices !== null) {
            ChoiceList::save($this, $choices);
        }
    }
}
