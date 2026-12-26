<?php

namespace App\Support\Places;

use Generator;
use RuntimeException;
use ZipArchive;

/**
 * Where a directory of postal codes and places comes from: an open file that may be shipped with Kasmin, with its licence and the reference
 * the licence asks for. An installation downloads only the official directories again; the one of Germany, a very large file of a
 * community project, comes new with the releases of Kasmin (tests/ci/build-places.php).
 */
final readonly class PlaceSource
{
    /**
     * @param  list<string>  $countries  the countries whose places the file holds
     * @param  string  $credit  the reference shown with the data, as the licence asks for it
     * @param  bool  $renewed  whether an installation downloads it again; else it comes only with Kasmin
     */
    private function __construct(
        public string $key,
        public array $countries,
        public string $url,
        public string $credit,
        public string $creditUrl,
        public string $licence,
        public string $licenceUrl,
        public bool $renewed = true,
    ) {}

    /** Larger than this (also unpacked) a file is not taken. */
    public const int MAX_BYTES = 5_000_000;

    /** A line of a list has about 100 characters. */
    private const int MAX_LINE = 2000;

    /** @return array<string, self> */
    public static function all(): array
    {
        return [
            'AT' => new self('AT', ['AT'], 'https://data.rtr.at/api/v1/tables/plz.json', 'RTR-GmbH – data.rtr.at', 'https://www.data.gv.at/katalog/dataset/f76ed887-00d6-450f-a158-9f8b1cbbeebf',
                'CC BY 4.0', 'https://creativecommons.org/licenses/by/4.0/'),
            'CH' => new self('CH', ['CH', 'LI'], 'https://data.geo.admin.ch/ch.swisstopo-vd.ortschaftenverzeichnis_plz/ortschaftenverzeichnis_plz/ortschaftenverzeichnis_plz_4326.csv.zip',
                '© swisstopo', 'https://www.swisstopo.admin.ch/en/official-directory-of-towns-and-cities',
                'swisstopo OGD', 'https://www.swisstopo.admin.ch/en/terms-of-use-free-geodata-and-geoservices'),
            'DE' => new self('DE', ['DE'], 'https://raw.githubusercontent.com/openpotato/openplzapi.data/main/src/de/osm/streets.updated.csv',
                'OpenPLZ API Data, © OpenStreetMap contributors', 'https://github.com/openpotato/openplzapi.data',
                'ODbL 1.0', 'https://opendatacommons.org/licenses/odbl/1-0/', renewed: false),
        ];
    }

    /** @return array<string, self> the sources an installation asks for newer data */
    public static function renewed(): array
    {
        return array_filter(self::all(), fn (self $source): bool => $source->renewed);
    }

    public static function ofCountry(string $country): ?self
    {
        foreach (self::all() as $source) {
            if (in_array($country, $source->countries, true)) {
                return $source;
            }
        }

        return null;
    }

    /**
     * The rows of a downloaded file: country, postal code, place. The return value is the date of the data, null when the file does not say it.
     *
     * @return Generator<int, array{string, string, string}, mixed, ?string>
     */
    public function rows(string $file): Generator
    {
        return match ($this->key) {
            'AT' => self::rtr($file),
            'CH' => self::swisstopo($file),
            default => throw new RuntimeException('Comes only with Kasmin'),
        };
    }

    /** @return Generator<int, array{string, string, string}, mixed, ?string> */
    private static function rtr(string $file): Generator
    {
        $answer = json_decode((string) file_get_contents($file), true, 16);
        $rows = is_array($answer) ? $answer['data'] ?? null : null;
        if (! is_array($rows)) {
            throw new RuntimeException('Unexpected format');
        }
        $version = $answer['version'] ?? null;
        $published = is_array($version) && is_string($version['published'] ?? null) ? substr($version['published'], 0, 10) : null;
        foreach ($rows as $row) {
            if (! is_array($row) || ! array_key_exists('plz', $row) || ! array_key_exists('ort', $row)) {
                throw new RuntimeException('Unexpected format');
            }
            $ended = is_string($row['gueltigbis'] ?? null) && $published !== null && $row['gueltigbis'] < $published;
            if (($row['adressierbar'] ?? 'Ja') === 'Ja' && ! $ended) {
                yield ['AT', self::text($row['plz']), self::text($row['ort'])];
            }
        }

        return $published;
    }

    /** @return Generator<int, array{string, string, string}, mixed, ?string> */
    private static function swisstopo(string $file): Generator
    {
        $zip = new ZipArchive;
        if ($zip->open($file, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('Not a ZIP file');
        }
        try {
            $name = null;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->statIndex($i);
                if (is_array($entry) && str_ends_with(strtolower($entry['name']), '.csv')) {
                    $name = $entry['name'];
                }
            }
            $stream = $name !== null ? $zip->getStream($name) : false;
            if ($stream === false) {
                throw new RuntimeException('Unexpected format');
            }
            // Counted while it is unpacked: what the archive says about the size need not be true.
            $csv = fopen('php://temp/maxmemory:1048576', 'w+');
            if ($csv === false || stream_copy_to_stream($stream, $csv, self::MAX_BYTES + 1) > self::MAX_BYTES) {
                throw new RuntimeException('File too large');
            }
            rewind($csv);
            foreach (self::csv($csv, ['PLZ4', 'Ortschaftsname', 'Kantonskürzel']) as [$code, $place, $canton]) {
                yield [$canton === '' ? 'LI' : 'CH', $code, $place]; // Liechtenstein is part of the directory, without a canton
            }
        } finally {
            $zip->close();
        }

        return null;
    }

    /**
     * The columns with these names, row by row.
     *
     * @param  resource  $stream
     * @param  non-empty-list<string>  $columns
     * @return Generator<int, list<string>>
     */
    private static function csv($stream, array $columns): Generator
    {
        $head = fgetcsv($stream, self::MAX_LINE, ';', '"', '');
        $head = is_array($head) ? array_map(fn (?string $name): string => trim((string) $name, "\u{FEFF} \""), $head) : [];
        $places = array_map(fn (string $name): int|false => array_search($name, $head, true), $columns);
        if (in_array(false, $places, true)) {
            throw new RuntimeException('Unexpected format');
        }
        while (is_array($row = fgetcsv($stream, self::MAX_LINE, ';', '"', ''))) {
            if ($row !== [null]) {
                yield array_map(fn (int $place): string => trim($row[$place] ?? ''), $places);
            }
        }
        fclose($stream);
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }
}
