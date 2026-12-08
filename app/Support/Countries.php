<?php

namespace App\Support;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Symfony\Component\Intl\Countries as IntlCountries;

/**
 * The countries of addresses (package N3): only valid ISO 3166-1 alpha-2 codes, shown as "AT – Österreich" (de) or
 * "AT – Austria" (en). The names come from symfony/intl (the data of the Unicode CLDR, updated with the package), so they
 * are maintained without Kasmin and exist in both languages for every country. Every way in uses the same list: the admin
 * interface, the portal, the public forms, REST and MCP and the import.
 */
final class Countries
{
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
     * The choices "AT – Österreich", sorted by the code, in the language of the installation.
     *
     * @return array<string, string>
     */
    public static function options(?string $locale = null): array
    {
        $locale ??= Language::current();
        if (! isset(self::$options[$locale])) {
            $names = IntlCountries::getNames($locale);
            ksort($names);
            $labels = [];
            foreach ($names as $code => $name) {
                $labels[$code] = $code.' – '.$name;
            }
            self::$options[$locale] = $labels;
        }

        return self::$options[$locale];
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
     * The rule for a country in validated input (after normalise()): a valid code, with a hint in the message. $stored is the
     * value the record has: an invalid code from before N3 may stay unchanged (only the organisation knows what was meant),
     * so that the rest of the record can still be saved; it cannot be chosen anew.
     */
    public static function rule(?string $stored = null): ValidationRule
    {
        return new readonly class($stored) implements ValidationRule
        {
            public function __construct(private ?string $stored) {}

            public function validate(string $attribute, mixed $value, Closure $fail): void
            {
                $code = Countries::normalise($value);
                if ($code !== null && ! Countries::valid($code) && $code !== $this->stored) {
                    $fail(__('people.country_invalid', ['code' => mb_substr($code, 0, 10)]));
                }
            }
        };
    }
}
