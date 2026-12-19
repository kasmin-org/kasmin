<?php

namespace App\Support\Input;

use Carbon\Exceptions\InvalidFormatException;
use Filament\Schemas\Components\StateCasts\DateTimeStateCast;

/**
 * N11 (33): the state of a date field may be a text that is no date (typed, not saved yet). Filament's cast stops with an error
 * when another field asks for it meanwhile ($get); here it is simply no date. Saving refuses it (DateField).
 */
final class TypedDateCast extends DateTimeStateCast
{
    public function get(mixed $state): ?string
    {
        try {
            return parent::get($state);
        } catch (InvalidFormatException) {
            return null;
        }
    }
}
