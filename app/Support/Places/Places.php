<?php

namespace App\Support\Places;

use App\Support\Countries;
use App\Support\Settings;

/**
 * Postal code ↔ place for every address that is typed in: the postal code offers its places, the place its postal codes. Answered from
 * files on this server (PlaceFile); nothing of an address is sent to anybody. Only an offer: any other value can be entered.
 */
final class Places
{
    /** "Suggest postal code and town" in the global settings, on by default. */
    public const string SETTING = 'use_place_directory';

    public const int LIMIT = 50;

    /** Letters as somebody types them who does not have them on the keyboard, the same for the text and for what is looked for. */
    private const array PLAIN = ['ä' => 'a', 'ö' => 'o', 'ü' => 'u', 'ß' => 'ss', 'à' => 'a', 'á' => 'a', 'â' => 'a', 'ç' => 'c', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e', 'ì' => 'i', 'í' => 'i',
        'î' => 'i', 'ï' => 'i', 'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ae' => 'a', 'oe' => 'o', 'ue' => 'u', '.' => ' ', '-' => ' ', '/' => ' ', "'" => ' ', '’' => ' ', '(' => ' ', ')' => ' '];

    public static function used(): bool
    {
        return Settings::bool(self::SETTING);
    }

    /** @return array<string, int> the countries with a directory and how many digits their postal codes have */
    public static function countries(): array
    {
        return array_map(fn (string $form): int => $form === PlaceFile::CODES['DE'] ? 5 : 4, array_filter(PlaceFile::CODES, fn (string $country): bool => PlaceFile::current($country) !== null, ARRAY_FILTER_USE_KEY));
    }

    /** The country an address without one is in: the one of the organisation. */
    public static function ownCountry(): string
    {
        return (string) Countries::normalise(Settings::get('organisation_country'));
    }

    /**
     * The places of a complete postal code, the largest first where the source says so.
     *
     * @return list<array{postal_code: string, city: string}>
     */
    public static function ofCode(string $country, string $code): array
    {
        $text = self::text($country);
        $found = [];
        if (preg_match(PlaceFile::CODES[$country] ?? '/(?!)/', $code) === 1) {
            preg_match_all('/^'.$code.'\t(.+)$/m', $text, $matches);
            foreach ($matches[1] as $city) {
                $found[] = ['postal_code' => $code, 'city' => $city];
            }
        }

        return $found;
    }

    /**
     * The places whose name, or a word of it, begins like this – with or without umlauts and accents, "St." like "Sankt". With the
     * (beginning of a) postal code only those with it, when there are any.
     *
     * @return list<array{postal_code: string, city: string}>
     */
    public static function search(string $country, string $name, string $code = ''): array
    {
        $name = mb_strtolower(trim($name));
        $wanted = trim(self::plain($name));
        $wanted = (string) preg_replace('/(^| )sankt$/', '$1st ', $wanted); // nothing typed after it yet; "st ": not Steyr
        $text = $wanted !== '' ? self::text($country) : '';
        if ($text === '') {
            return [];
        }
        $lines = explode("\n", $text);
        $found = [];
        foreach (explode("\n", self::plain($text)) as $i => $line) {
            $tab = strpos($line, "\t");
            if ($tab === false) {
                continue;
            }
            $place = ' '.trim(substr($line, $tab + 1));
            $at = strpos($place, ' '.$wanted);
            if ($at !== false) {
                [$postalCode, $city] = explode("\t", $lines[$i], 2);
                $written = str_starts_with(mb_strtolower($city), $name) ? 0 : 1; // "mün": München before Mundelsheim
                $found[] = [$at > 0 ? 2 : (strlen($place) === strlen($wanted) + 1 ? 0 : 1), $written, $city, $postalCode];
            }
        }
        $codes = array_count_values(array_column($found, 2));
        $matching = $code !== '' ? array_filter($found, fn (array $f): bool => str_starts_with($f[3], $code)) : [];
        $found = $matching !== [] ? $matching : $found;
        // A town with many postal codes comes before a small one.
        usort($found, fn (array $a, array $b): int => [$a[0], $a[1], $codes[$b[2]], $a[2], $a[3]] <=> [$b[0], $b[1], $codes[$a[2]], $b[2], $b[3]]);

        return array_map(fn (array $f): array => ['postal_code' => $f[3], 'city' => $f[2]], array_slice($found, 0, self::LIMIT));
    }

    /** Lower case without umlauts and accents; line breaks and tabs stay where they are. */
    private static function plain(string $text): string
    {
        $text = strtr(mb_strtolower($text), self::PLAIN);

        return str_replace(['   ', '  ', 'sankt '], [' ', ' ', 'st '], $text);
    }

    private static function text(string $country): string
    {
        $file = PlaceFile::current($country);
        $text = $file !== null ? (string) file_get_contents($file) : '';

        return substr($text, (int) strpos($text, "\n") + 1); // without the first line
    }
}
