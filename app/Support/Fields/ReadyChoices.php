<?php

namespace App\Support\Fields;

use App\Support\Countries;
use App\Support\Settings;
use Illuminate\Support\Str;

/**
 * Choices to put into a field with one click (N11, 47): ordinary choices afterwards, to change and take out like any other.
 *
 * @phpstan-type Row array{label: string, with_text?: bool, means_none?: bool}
 */
final class ReadyChoices
{
    /** Health insurances by country; their names are the same in every language. */
    private const array INSURANCES = [
        'AT' => ['ÖGK', 'BVAEB', 'SVS', 'KFA Wien', 'KFL Oberösterreich', 'KFA (Gemeinde, Land)'],
        'DE' => ['Techniker Krankenkasse', 'BARMER', 'DAK-Gesundheit', 'AOK', 'IKK', 'BKK', 'KKH', 'HEK', 'hkk', 'Knappschaft', 'Private Krankenversicherung'],
        'CH' => ['CSS', 'Helsana', 'SWICA', 'CONCORDIA', 'Visana', 'Sanitas', 'KPT', 'Groupe Mutuel', 'Assura', 'Sympany', 'Atupri', 'ÖKK'],
    ];

    /** @return list<Row> "No" has nothing to report */
    public static function yesNo(): array
    {
        return [['label' => (string) __('forms.yes')], ['label' => (string) __('forms.no'), 'means_none' => true]];
    }

    /** @return list<Row> what a year since birth offers besides the years */
    public static function besidesYears(): array
    {
        return [['label' => (string) __('forms.no')], ['label' => (string) __('fields.unknown')]];
    }

    /** @return list<Row> */
    public static function insurances(string $country): array
    {
        return array_map(fn (string $name): array => ['label' => $name], self::INSURANCES[$country] ?? []);
    }

    /** @return array<string, string> the countries with a list of health insurances, code => name, the one of the organisation first */
    public static function insuranceCountries(): array
    {
        $own = Settings::get('organisation_country');
        $countries = array_map(fn (string $code): string => Str::after((string) Countries::label($code), ' – '), array_combine(array_keys(self::INSURANCES), array_keys(self::INSURANCES)));

        return is_string($own) && isset($countries[$own]) ? [$own => $countries[$own]] + $countries : $countries;
    }
}
