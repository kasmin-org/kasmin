<?php

namespace App\Filament\Support;

use App\Support\Input\DateText;
use App\Support\Input\TypedDateCast;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Schemas\Components\StateCasts\DateTimeStateCast;

/**
 * N11 (33): every date field of the administration – DatePicker, DateTimePicker, TimePicker, also in filters – is a text to type
 * into with a calendar next to it (view filament-forms::components.date-time-picker, resources/js/date-admin.js). The fields are
 * declared as before. The browser turns what is typed into 2026-12-18 or "2026-12-18 14:00"; anything else is no date and is
 * refused here with an example.
 */
final class DateField
{
    public static function configure(): void
    {
        // Text that is no date may stand in a form until it is saved: reading it gives nothing instead of an error.
        app()->bind(DateTimeStateCast::class, TypedDateCast::class);
        DateTimePicker::configureUsing(function (DateTimePicker $picker): void {
            $picker->native() // the state without seconds, as the field writes it
                ->seconds(false)
                ->validationMessages(['date' => fn (): string => DateText::message()])
                ->rule(static fn (DateTimePicker $component): Closure => function (string $attribute, mixed $value, Closure $fail) use ($component): void {
                    if (is_string($value) && ! self::written($value, $component->hasDate())) {
                        $fail($component->hasDate() ? DateText::message() : (string) __('dates.invalid_time'));
                    }
                });
        });
    }

    /** For the date of birth: a year of two digits is never in the future (3.5.48 is 1948). */
    public static function birthDate(string $name): DatePicker
    {
        return DatePicker::make($name)->extraInputAttributes(['data-birth-date' => true], merge: true);
    }

    /**
     * Whether the state is written as the field writes it. The rule "date" also takes what only PHP understands (12/18/2026,
     * "tomorrow 10:00"); what it refuses itself is left to it, so that there is one message.
     */
    private static function written(string $value, bool $withDate): bool
    {
        return preg_match($withDate ? '/^\d{4}-\d{2}-\d{2}([ T]\d{2}:\d{2}(:\d{2})?)?$/D' : '/^\d{2}:\d{2}(:\d{2})?$/D', $value) === 1
            || ($withDate && validator(['date' => $value], ['date' => 'date'])->fails());
    }
}
