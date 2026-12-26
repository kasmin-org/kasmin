<?php

/*
 * Builds the directories of postal codes and places that are part of Kasmin (resources/places/*.txt) from their sources, with the same
 * code that updates them in an installation (App\Support\Places). The same downloads always give the same files. Run it before every
 * release (docs/development/versioning.md): installations renew the official lists by themselves, but the one of Germany comes only with Kasmin.
 *
 * Usage: php tests/ci/build-places.php <folder>
 *   <folder>  an empty folder for the downloads; a file that is there already (AT, CH, DE) is not downloaded again
 *
 * Sources and licences: resources/places/README.md
 */

use App\Support\Places\PlaceFile;
use App\Support\Places\PlaceSource;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Http;

require __DIR__.'/../../vendor/autoload.php';
(require __DIR__.'/../../bootstrap/app.php')->make(Kernel::class)->bootstrap();

$folder = rtrim((string) ($argv[1] ?? ''), '/');
if (! is_dir($folder)) {
    fwrite(STDERR, "Usage: php tests/ci/build-places.php <folder>\n");
    exit(1);
}
$client = fn () => Http::timeout(300)->withUserAgent('Kasmin')->withHeaders(['Accept-Encoding' => 'gzip'])->throw();
/** The streets of Germany (OpenPLZ): every street counts for the municipality it is in. */
$streets = function (string $file): Generator {
    $stream = fopen($file, 'r');
    $head = array_flip(fgetcsv($stream, null, ',', '"', ''));
    while (is_array($row = fgetcsv($stream, null, ',', '"', ''))) {
        yield ['DE', $row[$head['PostalCode']], $row[$head['Locality']]];
    }

    return null;
};
foreach (PlaceSource::all() as $source) {
    $file = $folder.'/'.$source->key;
    if (! is_file($file)) {
        $response = $client()->withOptions(['sink' => $file.'.part'])->get($source->url);
        $changed = $response->header('Last-Modified');
        if ($source->key === 'DE') { // GitHub says when a file was changed only in its list of commits
            $changed = $client()->get('https://api.github.com/repos/openpotato/openplzapi.data/commits?per_page=1&path=src/de/osm/streets.updated.csv')->json('0.commit.committer.date');
        }
        file_put_contents($file.'.json', json_encode(['etag' => $response->header('ETag') ?: null, 'date' => gmdate('Y-m-d', $changed ? strtotime($changed) : time())]));
        rename($file.'.part', $file);
    }
    $about = json_decode((string) file_get_contents($file.'.json'), true);
    foreach (PlaceFile::build($source, $source->renewed ? $source->rows($file) : $streets($file), $source->renewed ? $about['etag'] : null, $about['date']) as $country => $text) {
        file_put_contents(PlaceFile::shipped($country), $text);
        echo $country, ': ', substr_count($text, "\n") - 1, ' places, ', strlen($text), " bytes\n";
    }
}
