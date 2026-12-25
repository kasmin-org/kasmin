<?php

namespace App\Support\Places;

use Generator;
use RuntimeException;
use ZipArchive;

/**
 * Where a directory of postal codes and places comes from: an open file that may be shipped with Kasmin and downloaded again, with its
 * licence and the reference the licence asks for. Each source has its own format; rows() reads it line by line.
 */
final readonly class PlaceSource
{
    /**
     * @param  list<string>  $countries  the countries whose places the file holds
     * @param  string  $credit  the reference shown with the data, as the licence asks for it
     * @param  int  $maxBytes  larger than this (unpacked) the file is not taken
     * @param  bool  $large  too large for the installation, which must not wait: only the cron job downloads it
     */
    private function __construct(
        public string $key,
        public array $countries,
        public string $url,
        public string $credit,
        public string $creditUrl,
        public string $licence,
        public string $licenceUrl,
        public int $maxBytes,
        public bool $large = false,
    ) {}

    /** @return array<string, self> */
    public static function all(): array
    {
        return [
            'AT' => new self('AT', ['AT'], 'https://data.rtr.at/api/v1/tables/plz.json', 'RTR-GmbH – data.rtr.at', 'https://www.data.gv.at/katalog/dataset/f76ed887-00d6-450f-a158-9f8b1cbbeebf',
                'CC BY 4.0', 'https://creativecommons.org/licenses/by/4.0/', 5_000_000),
            'CH' => new self('CH', ['CH', 'LI'], 'https://data.geo.admin.ch/ch.swisstopo-vd.ortschaftenverzeichnis_plz/ortschaftenverzeichnis_plz/ortschaftenverzeichnis_plz_4326.csv.zip',
                '© swisstopo', 'https://www.swisstopo.admin.ch/en/official-directory-of-towns-and-cities',
                'swisstopo OGD', 'https://www.swisstopo.admin.ch/en/terms-of-use-free-geodata-and-geoservices', 5_000_000),
            'DE' => new self('DE', ['DE'], 'https://raw.githubusercontent.com/openpotato/openplzapi.data/main/src/de/osm/streets.updated.csv',
                'OpenPLZ API Data, © OpenStreetMap contributors', 'https://github.com/openpotato/openplzapi.data',
                'ODbL 1.0', 'https://opendatacommons.org/licenses/odbl/1-0/', 150_000_000, large: true),
        ];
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
     * The rows of a downloaded file: country, postal code, place. A place that comes several times counts more (the streets of a German
     * postal code). The return value is the date of the data, null when the file does not say it.
     *
     * @return Generator<int, array{string, string, string}, mixed, ?string>
     */
    public function rows(string $file): Generator
    {
        return match ($this->key) {
            'AT' => self::rtr($file),
            'CH' => self::swisstopo($file),
            default => self::openPlz($file),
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
                    if ($entry['size'] > 5_000_000) {
                        throw new RuntimeException('File too large');
                    }
                    $name = $entry['name'];
                }
            }
            $stream = $name !== null ? $zip->getStream($name) : false;
            if ($stream === false) {
                throw new RuntimeException('Unexpected format');
            }
            foreach (self::csv($stream, ';', ['PLZ4', 'Ortschaftsname', 'Kantonskürzel']) as [$code, $place, $canton]) {
                yield [$canton === '' ? 'LI' : 'CH', $code, $place]; // Liechtenstein is part of the directory, without a canton
            }
        } finally {
            $zip->close();
        }

        return null;
    }

    /** @return Generator<int, array{string, string, string}, mixed, ?string> */
    private static function openPlz(string $file): Generator
    {
        $stream = fopen($file, 'r');
        if ($stream === false) {
            throw new RuntimeException('The file cannot be read');
        }
        foreach (self::csv($stream, ',', ['PostalCode', 'Locality']) as [$code, $place]) {
            yield ['DE', $code, $place];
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
    private static function csv($stream, string $separator, array $columns): Generator
    {
        $head = fgetcsv($stream, null, $separator, '"', '');
        $head = is_array($head) ? array_map(fn (?string $name): string => trim((string) $name, "\u{FEFF} \""), $head) : [];
        $places = array_map(fn (string $name): int|false => array_search($name, $head, true), $columns);
        if (in_array(false, $places, true)) {
            throw new RuntimeException('Unexpected format');
        }
        while (is_array($row = fgetcsv($stream, null, $separator, '"', ''))) {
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
