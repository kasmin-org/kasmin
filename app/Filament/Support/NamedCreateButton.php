<?php

namespace App\Filament\Support;

use Filament\Actions\Action;

/**
 * G35 (GUI review 12/2026): the button of a page that creates a record says what it creates – "Create person" / "Person
 * anlegen" instead of "Create" / "Anlegen". For a page of a resource (CreateRecord).
 */
trait NamedCreateButton
{
    protected function getCreateFormAction(): Action
    {
        $label = static::getResource()::getModelLabel();

        return parent::getCreateFormAction()->label(self::createLabel(is_string($label) ? $label : ''));
    }

    /** "Person anlegen" / "Create person": German nouns keep their capital, English ones are written small within the text. */
    public static function createLabel(string $label): string
    {
        return __('admin.create_named', ['label' => app()->getLocale() === 'de' ? $label : mb_strtolower($label)]);
    }
}
