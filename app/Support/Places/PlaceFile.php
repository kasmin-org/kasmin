<?php

namespace App\Support\Places;

use Generator;
use RuntimeException;

/**
 * The postal codes and places of one country in a small text file: the first line says what it is (JSON after "# "), every other line
 * is "postal code, tab, place", sorted by the postal code. A file and no table: looking something up takes a few milliseconds without the
 * database, nothing is inserted at the installation, and no backup grows. One copy is part of Kasmin (resources/places), so that it works
 * without the internet; a downloaded one (storage/app/private/places) is used when its data are not older.
 */
final class PlaceFile
{
    /** The countries and the form of their postal codes. */
    public const array CODES = ['AT' => '/^[1-9]\d{3}$/', 'CH' => '/^[1-9]\d{3}$/', 'DE' => '/^\d{5}$/', 'LI' => '/^94\d\d$/'];

    /** Tests: another folder for the downloaded files. */
    public static ?string $folder = null;

    public static function shipped(string $country): string
    {
        return resource_path('places/'.$country.'.txt');
    }

    public static function downloaded(string $country): string
    {
        return self::folder().'/'.$country.'.txt';
    }

    public static function folder(): string
    {
        return self::$folder ?? storage_path('app/private/places');
    }

    /** The file in use for a country, null when there is none. */
    public static function current(string $country): ?string
    {
        if (! isset(self::CODES[$country])) {
            return null;
        }
        [$downloaded, $shipped] = [self::about(self::downloaded($country)), self::about(self::shipped($country))];
        if ($downloaded !== null && self::isDate($downloaded['date']) && ($shipped === null || $downloaded['date'] >= $shipped['date'])) {
            return self::downloaded($country);
        }

        return $shipped !== null ? self::shipped($country) : null;
    }

    /**
     * What the first line says, null for a file that is missing or no such file.
     *
     * @return array{country: string, date: string, entries: int, etag: ?string}|null
     */
    public static function about(string $path): ?array
    {
        $stream = is_file($path) ? @fopen($path, 'r') : false;
        if ($stream === false) {
            return null;
        }
        $line = (string) fgets($stream, 4096);
        fclose($stream);
        $about = str_starts_with($line, '# ') ? json_decode(substr($line, 2), true) : null;
        if (! is_array($about) || ! is_string($about['country'] ?? null) || ! is_string($about['date'] ?? null) || ! self::isDay($about['date']) || ! is_int($about['entries'] ?? null)) {
            return null;
        }

        return ['country' => $about['country'], 'date' => $about['date'], 'entries' => $about['entries'], 'etag' => is_string($about['etag'] ?? null) ? $about['etag'] : null];
    }

    /**
     * The files of a source, one per country, as text. Refuses rows that are not plausible: too few or far too many places (compared
     * with the copy that is part of Kasmin), or more than a few that are no postal code or no place. A place that comes several times
     * counts more (the streets of a German postal code).
     *
     * @param  Generator<int, array{string, string, string}, mixed, ?string>  $rows  PlaceSource::rows()
     * @return array<string, string>
     */
    public static function build(PlaceSource $source, Generator $rows, ?string $etag, string $date): array
    {
        $found = array_fill_keys($source->countries, []);
        [$good, $bad] = [0, 0];
        foreach ($rows as [$country, $code, $place]) {
            if (! isset($found[$country]) || preg_match(self::CODES[$country], $code) !== 1 || ! self::isPlace($place)) {
                $bad++;

                continue;
            }
            $good++;
            $key = $code."\t".$place;
            $found[$country][$key] = ($found[$country][$key] ?? 0) + 1;
        }
        if ($bad > $good / 100) {
            throw new RuntimeException('Unexpected values');
        }
        $stated = $rows->getReturn();
        $date = $stated ?? $date;
        if (! self::isDate($date)) {
            throw new RuntimeException('Unexpected date');
        }
        $files = [];
        foreach ($found as $country => $places) {
            $expected = self::about(self::shipped($country))['entries'] ?? null;
            if ($places === [] || ($expected !== null && (count($places) < $expected * 0.8 || count($places) > $expected * 3))) {
                throw new RuntimeException('Unexpected number of places: '.$country.' '.count($places));
            }
            // By the postal code; within one the place with the most streets first.
            uksort($places, fn (string $a, string $b): int => [strtok($a, "\t"), $places[$b], $a] <=> [strtok($b, "\t"), $places[$a], $b]);
            $files[$country] = '# '.json_encode(['country' => $country, 'date' => $date, 'entries' => count($places), 'etag' => $etag, 'source' => $source->credit, 'licence' => $source->licence,
                'licence_url' => $source->licenceUrl, 'url' => $source->url], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n".implode("\n", array_keys($places))."\n";
        }

        return $files;
    }

    /** A day of the calendar as 2027-03-10. */
    private static function isDay(string $date): bool
    {
        return preg_match('/^(\d{4})-(\d\d)-(\d\d)$/D', $date, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    /** … and not in the future: such a list would win over every newer one. A day more, for the time zones. */
    private static function isDate(string $date): bool
    {
        return self::isDay($date) && $date <= now()->addDay()->toDateString();
    }

    private static function isPlace(string $place): bool
    {
        return mb_strlen($place) <= 80 && preg_match("/^\\p{L}[\\p{L}\\p{M}\\p{N} .,'’()\\/&-]+$/u", $place) === 1;
    }
}
