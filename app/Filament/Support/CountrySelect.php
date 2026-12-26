<?php

namespace App\Filament\Support;

use App\Support\Countries;
use Filament\Forms\Components\Select;

/**
 * The country in a form of the administration: found by the code and the name, the usual countries first, then a line and all others by
 * their name. What is typed is looked up by Countries::search(), so that the code and the beginning of a name count first. Only valid codes are taken.
 */
final class CountrySelect
{
    private const string LINE = '-';

    public static function make(string $name): Select
    {
        return Select::make($name)->searchable()->placeholder('–')->options(self::options(...))->optionsLimit(300)
            ->getSearchResultsUsing(fn (string $search): array => Countries::search($search))->searchDebounce(200)
            ->disableOptionWhen(fn (string $value): bool => $value === self::LINE)
            ->rule(Countries::rule())->dehydrateStateUsing(fn (?string $state) => Countries::normalise($state));
    }

    /** @return array<string, string> */
    private static function options(): array
    {
        $first = array_flip(Countries::first());

        return array_intersect_key(Countries::options(), $first) + [self::LINE => '──────────'] + Countries::options();
    }
}
