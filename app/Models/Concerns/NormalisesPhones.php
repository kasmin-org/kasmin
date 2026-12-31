<?php

namespace App\Models\Concerns;

use App\Support\Input\PhoneNumber;

/**
 * The telephone numbers of a model are stored with ordinary spaces and hyphens (PhoneNumber::normalise()), on every way in, because all of them save
 * the model. Only a new or changed value is touched. The model names its fields in phoneAttributes().
 */
trait NormalisesPhones
{
    /** @return list<string> the telephone fields of the model */
    abstract public function phoneAttributes(): array;

    protected static function bootNormalisesPhones(): void
    {
        static::saving(function (self $model): void {
            foreach ($model->phoneAttributes() as $attribute) {
                $value = $model->getAttribute($attribute);
                if ($model->isDirty($attribute) && is_string($value)) {
                    $model->setAttribute($attribute, PhoneNumber::normalise($value));
                }
            }
        });
    }
}
