<?php

namespace App\Support;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Symfony\Component\Intl\Countries as IntlCountries;

/**
 * The countries of addresses: only valid ISO 3166-1 alpha-2 codes, shown as "AT – Österreich" (de) or
 * "AT – Austria" (en), the usual ones of the language first, then all others by their name. The names come from symfony/intl (the data of the Unicode CLDR, updated with the package), so they
 * are maintained without Kasmin and exist in both languages for every country. Every way in uses the same list: the admin
 * interface, the portal, the public forms, REST and MCP and the import.
 */
final class Countries
{
    /** The usual countries, first in every list, per language of the installation. */
    public const array FIRST = ['de' => ['AT', 'DE', 'CH'], 'en' => ['US', 'GB', 'IE']];

    /** The country the installer proposes, per language. */
    public const array PROPOSED = ['de' => 'DE', 'en' => 'US'];

    /** @var array<string, array<string, string>> the labels per language, built once per process */
    private static array $options = [];

    /** @return list<string> every valid code, in alphabetical order */
    public static function codes(): array
    {
        $codes = IntlCountries::getCountryCodes();
        sort($codes);

        return $codes;
    }

    /** Whether the code is a valid one (in capitals, as stored). */
    public static function valid(?string $code): bool
    {
        return $code !== null && strlen($code) === 2 && IntlCountries::exists($code);
    }

    /** Input as stored: trimmed and in capitals, null for nothing. Invalid codes stay as they are – the caller checks them. */
    public static function normalise(mixed $code): ?string
    {
        $code = is_scalar($code) ? mb_strtoupper(trim((string) $code)) : '';

        return $code !== '' ? $code : null;
    }

    /**
     * The choices "AT – Österreich" in the language of the installation: the usual countries first, then the others by their name.
     *
     * @return array<string, string>
     */
    public static function options(?string $locale = null): array
    {
        $locale ??= Language::current();
        if (! isset(self::$options[$locale])) {
            $names = IntlCountries::getNames($locale); // sorted by the name, as the language sorts
            $labels = [];
            foreach ([...self::first($locale), ...array_keys($names)] as $code) {
                $labels[$code] ??= $code.' – '.$names[$code];
            }
            self::$options[$locale] = $labels;
        }

        return self::$options[$locale];
    }

    /** @return list<string> the usual countries: a line separates them from the others */
    public static function first(?string $locale = null): array
    {
        return self::FIRST[$locale ?? Language::current()] ?? self::FIRST['en'];
    }

    /** "Österreich" for a code, the code itself for an invalid one. */
    public static function name(string $code, ?string $locale = null): string
    {
        return IntlCountries::exists($code) ? IntlCountries::getName($code, $locale ?? Language::current()) : $code;
    }

    /** "AT – Österreich" for a code, the code itself for an invalid one, null for none. */
    public static function label(?string $code, ?string $locale = null): ?string
    {
        if ($code === null || $code === '') {
            return null;
        }

        return self::options($locale)[$code] ?? $code;
    }

    /**
     * The rule for a country in validated input (after normalise()): a valid code, with a hint in the message.
     */
    public static function rule(): ValidationRule
    {
        return new class implements ValidationRule
        {
            public function validate(string $attribute, mixed $value, Closure $fail): void
            {
                $code = Countries::normalise($value);
                if ($code !== null && ! Countries::valid($code)) {
                    $fail(__('people.country_invalid', ['code' => mb_substr($code, 0, 10)]));
                }
            }
        };
    }
}
