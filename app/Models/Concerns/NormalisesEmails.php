<?php

namespace App\Models\Concerns;

use App\Support\Input\EmailAddress;

/**
 * The e-mail fields of a model are stored in one spelling (N6, App\Support\Input\EmailAddress): trimmed, NFC, small letters –
 * on every way in (admin interface, portal, public forms, import, REST, MCP, installer), because all of them save the model.
 * Only a new or changed value is touched: a value nobody changed stays as it is.
 *
 * The model names its fields in emailAttributes().
 */
trait NormalisesEmails
{
    /** @return list<string> the e-mail fields of the model */
    abstract public function emailAttributes(): array;

    protected static function bootNormalisesEmails(): void
    {
        static::saving(function (self $model): void {
            foreach ($model->emailAttributes() as $attribute) {
                if ($model->isDirty($attribute)) {
                    $model->setAttribute($attribute, EmailAddress::value($model->getAttribute($attribute)));
                }
            }
        });
    }
}
