<?php

namespace App\Filament\Support;

use Filament\Forms\Components\Field;
use Filament\Schemas\Contracts\HasSchemas;
use Livewire\Component;

/**
 * G12 (GUI review 12/2026): a field of the administration that is checked when it is left – e-mail address, mobile number,
 * postcode and dates. Its own rules run on the server for this field only; the message stands at the field at once, and
 * disappears as soon as the value is right. Saving checks every field again as before.
 */
final class CheckOnBlur
{
    /**
     * @template T of Field
     *
     * @param  T  $field
     * @return T
     */
    public static function apply(Field $field): Field
    {
        $field->live(onBlur: true)->afterStateUpdated(fn (Field $component, HasSchemas $livewire) => self::check($component, $livewire));

        return $field;
    }

    /** Checks this one field now, with the messages and the name it also has when the form is saved. */
    public static function check(Field $component, HasSchemas $livewire): void
    {
        if (! $livewire instanceof Component) {
            return;
        }
        $path = $component->getStatePath();
        $messages = [];
        foreach ($component->getValidationMessages() as $rule => $message) {
            $messages[$path.'.'.$rule] = $message;
        }
        $livewire->validateOnly($path, messages: $messages, attributes: [$path => $component->getValidationAttribute()]);
    }
}
