<?php

namespace App\Filament\Support;

use App\Models\Person;
use App\Support\Api\Amount;
use App\Support\Finance\Currency;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\TextInput;

/**
 * Amount input in the currency unit (e.g. 12.50) stored as cents.
 */
class Money
{
    public static function input(string $name, string $label): TextInput
    {
        return self::asCents(self::typed($name, $label));
    }

    /** The field alone, its state as it is typed (12.50): where another field with the same state stores the cents (asCents()). */
    public static function typed(string $name, string $label): TextInput
    {
        // N1 (175B): at most two decimal places, as over REST – 0.125 is refused, not rounded.
        return TextInput::make($name)->label($label)->numeric()->step('0.01')->minValue(0)->suffix(fn (): string => Currency::symbol())->rule(Amount::rule());
    }

    /**
     * @template T of Field
     *
     * @param  T  $field
     * @return T
     */
    public static function asCents(Field $field): Field
    {
        return $field->formatStateUsing(fn ($state) => self::fromCents($state))->dehydrateStateUsing(fn ($state) => $state === null || $state === '' ? 0 : self::toCents($state));
    }

    /** Cents as a field shows them: 1250 is 12.50. */
    public static function fromCents(mixed $cents): ?string
    {
        return is_numeric($cents) ? number_format(((int) $cents) / 100, 2, '.', '') : null;
    }

    public static function toCents(mixed $value): int
    {
        return (int) round(((float) str_replace(',', '.', (string) $value)) * 100);
    }

    public static function canManage(): bool
    {
        $person = auth()->user();

        return $person instanceof Person && $person->canManageFinance();
    }

    public static function canView(): bool
    {
        $person = auth()->user();

        return $person instanceof Person && $person->canViewFinance();
    }
}
