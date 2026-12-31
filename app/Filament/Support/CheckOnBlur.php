<?php

namespace App\Filament\Support;

use Filament\Forms\Components\Field;
use Filament\Schemas\Contracts\HasSchemas;
use Livewire\Component;

/**
 * A field of the administration whose value only the server can judge – an e-mail address somebody else has, a day in a closed period. Its own
 * rules run on the server for this field only, with one request when it is left and has changed; everything a browser can check is checked there
 * for every field without this (FieldChecks). Saving checks every field again as before.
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
        return self::mark($field->live(onBlur: true)->afterStateUpdated(fn (Field $component, HasSchemas $livewire) => self::check($component, $livewire)));
    }

    /**
     * Says that the server is asked when the field is left, for a field that calls check() itself.
     *
     * @template T of Field
     *
     * @param  T  $field
     * @return T
     */
    public static function mark(Field $field): Field
    {
        return $field->extraFieldWrapperAttributes(['data-asks-server' => true], merge: true);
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
