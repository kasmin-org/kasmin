<?php

namespace App\Support\Places;

use App\Support\Countries;
use App\Support\LocalTime;
use App\Support\Settings;
use App\Support\System\Docs;
use App\Support\System\Releases;
use App\Support\System\TimeBudget;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Downloads the official directories of postal codes and places (PlaceSource::renewed()): once at the installation, then every
 * 30 days by the cron job. A source may say in one short answer that nothing has changed. A new file is taken only when it is
 * plausible (PlaceFile::build()); otherwise, and when a source does not answer, the one in use stays, and the system status says why.
 * Only the plain address of the source is asked for.
 */
final class PlaceUpdate
{
    /** What is known of the downloads, as JSON: per source the time of the last try, of the last success and the last error. */
    public const string STATE = 'place_directories';

    public const int DAYS = 30;

    /** After this many days without a successful download the system status warns. */
    public const int STALE_DAYS = 100;

    /** Seconds the installation waits for one source at most. */
    private const int INSTALL_SECONDS = 6;

    /** Tests: no download at the installation unless a test asks for it. */
    public static bool $atInstallation = true;

    /** After the installation has answered (Installer::conclude()): the current directories. */
    public static function install(): void
    {
        foreach (self::$atInstallation && Places::used() ? PlaceSource::renewed() : [] as $source) {
            // A server that reaches nothing must not wait for every source.
            if (! self::refresh($source, self::INSTALL_SECONDS)) {
                break;
            }
        }
    }

    /** The source that waits longest: never downloaded or 30 days ago; after a failure again a day later. Null: none is due. */
    public static function due(): ?PlaceSource
    {
        $due = [];
        foreach (Places::used() ? PlaceSource::renewed() : [] as $source) {
            $state = self::state($source);
            if (($state['at'] === null || $state['at']->lt(now()->subDays(self::DAYS))) && ($state['tried'] === null || $state['tried']->lt(now()->subDay()))) {
                $due[$source->key] = $state['tried']?->getTimestamp() ?? 0;
            }
        }
        asort($due);

        return $due === [] ? null : PlaceSource::renewed()[array_key_first($due)];
    }

    /** Asks a source now; false when it failed (the reason is in the state). */
    public static function refresh(PlaceSource $source, ?float $seconds = null): bool
    {
        $folder = PlaceFile::folder();
        $file = $folder.'/'.$source->key.'.download';
        try {
            if (! is_dir($folder) && ! @mkdir($folder, 0775, true) && ! is_dir($folder)) {
                throw new RuntimeException('The folder storage/app/private/places cannot be created');
            }
            self::download($source, $file, new TimeBudget($seconds));
            self::remember($source, null);

            return true;
        } catch (Throwable $e) {
            while ($e->getPrevious() !== null) {
                $e = $e->getPrevious(); // the reason itself, e.g. "File too large", not that the download was stopped
            }
            self::remember($source, mb_substr($e->getMessage(), 0, 200));

            return false;
        } finally {
            @unlink($file);
        }
    }

    private static function download(PlaceSource $source, string $file, TimeBudget $budget): void
    {
        $about = PlaceFile::about((string) PlaceFile::current($source->countries[0]));
        $response = Http::connectTimeout(4)->timeout(max(1, (int) $budget->remaining()))->withUserAgent('Kasmin')
            ->withHeaders(($about['etag'] ?? null) !== null ? ['If-None-Match' => $about['etag']] : [])
            // Not compressed on the way: what is counted is what lands on the disk.
            ->withOptions(Releases::HTTPS_ONLY + ['sink' => $file, 'decode_content' => false, 'progress' => function (int|float $total, int|float $done) use ($budget): void {
                if ($total > PlaceSource::MAX_BYTES || $done > PlaceSource::MAX_BYTES) {
                    throw new RuntimeException('File too large');
                }
                $budget->remaining(); // a sign of life for the call of the cron job
            }])->get($source->url);
        if ($response->status() === 304) {
            return;
        }
        if (! $response->ok()) {
            throw new RuntimeException('HTTP '.$response->status());
        }
        clearstatcache(true, $file);
        if ((int) filesize($file) > PlaceSource::MAX_BYTES) {
            throw new RuntimeException('File too large');
        }
        $etag = $response->header('ETag');
        foreach (PlaceFile::build($source, $source->rows($file), $etag !== '' ? $etag : null, self::date($response->header('Last-Modified'))) as $country => $text) {
            $target = PlaceFile::downloaded($country);
            if (@file_put_contents($target.'.new', $text) !== strlen($text) || ! @rename($target.'.new', $target)) {
                @unlink($target.'.new');
                throw new RuntimeException('The folder storage/app/private/places cannot be written');
            }
        }
    }

    /** The date of a file whose content does not say it: when the source changed it, else today. */
    private static function date(string $changed): string
    {
        $time = $changed !== '' ? strtotime($changed) : false;

        return ($time !== false && $time <= now()->getTimestamp() ? Carbon::createFromTimestampUTC($time) : now())->toDateString();
    }

    private static function remember(PlaceSource $source, ?string $error): void
    {
        $all = self::states();
        $all[$source->key] = ['tried' => now()->toIso8601String(), 'at' => $error === null ? now()->toIso8601String() : ($all[$source->key]['at'] ?? null), 'error' => $error];
        Settings::set(self::STATE, (string) json_encode($all));
    }

    /** @return array<string, array<mixed>> */
    private static function states(): array
    {
        $all = json_decode((string) Settings::get(self::STATE), true);

        return is_array($all) ? array_filter($all, fn (mixed $state, int|string $key): bool => is_array($state) && is_string($key), ARRAY_FILTER_USE_BOTH) : [];
    }

    /** @return array{tried: ?Carbon, at: ?Carbon, error: ?string} */
    public static function state(PlaceSource $source): array
    {
        $state = self::states()[$source->key] ?? [];
        $time = fn (string $key): ?Carbon => is_string($state[$key] ?? null) ? Carbon::parse($state[$key]) : null;

        return ['tried' => $time('tried'), 'at' => $time('at'), 'error' => is_string($state['error'] ?? null) ? $state['error'] : null];
    }

    /**
     * The line of the system status: how old the data of every country are, and what went wrong at the last try.
     * What comes only with Kasmin has no downloads and no warning.
     *
     * @return list<array{key: string, label: string, status: string, detail: string, url: string}>
     */
    public static function checks(): array
    {
        if (! Places::used()) {
            return [];
        }
        $stale = false;
        $lines = [];
        $installed = Settings::get('installed_at');
        $limit = now()->subDays(self::STALE_DAYS);
        foreach (PlaceSource::all() as $source) {
            $state = self::state($source);
            $stale = $stale || ($state['error'] !== null && ($state['at'] ?? Carbon::parse($installed ?? now()))->lt($limit));
            foreach ($source->countries as $country) {
                $about = PlaceFile::about((string) PlaceFile::current($country));
                $lines[] = __($source->renewed ? 'places.status.country' : 'places.status.shipped', ['country' => Countries::name($country), 'date' => $about !== null ? Carbon::parse($about['date'])->isoFormat('LL') : '–', 'source' => $source->credit]);
            }
            if ($state['error'] !== null) {
                $lines[] = __('places.status.failed', ['source' => $source->credit, 'time' => LocalTime::local($state['tried'])?->isoFormat('LL') ?? '–', 'error' => $state['error']]);
            }
        }

        return [['key' => 'places', 'label' => (string) __('places.status.label'), 'status' => $stale ? 'warning' : 'ok', 'detail' => implode(' ', $lines), 'url' => Docs::url('people/people')]];
    }
}
