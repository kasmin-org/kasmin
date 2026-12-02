<?php

namespace App\Support\System;

use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Kasmin releases from GitHub (SN03, UP01): the latest one, all newer ones to choose from, and what changes.
 *
 * Asking GitHub (0.47.1, confirmed design): GitHub answers at most 60 requests per hour from one IP address without a
 * login – and on shared hosting many installations of many customers leave through the same address. So only check()
 * asks GitHub, with one request for the whole list:
 * - the cron job at most once per hour (INTERVAL_MINUTES) – also after a failure, which before was asked again every
 *   minute by the automatic update;
 * - "Check for updates" on the update page and the update hook of a pipeline once more (manual), at most once a minute;
 * - never while the limit of GitHub is reached: its headers (X-RateLimit-Remaining, X-RateLimit-Reset) say until when.
 * Everything else – the system status, the automatic update, the update page, the notifications – reads the list of the
 * last successful check, stored in the database. Every request is counted (24 hours) for the system status.
 */
class Releases
{
    public const REPOSITORY = 'kasmin-org/kasmin';

    /**
     * Packages, checksums and requirements are only taken from the releases of the Kasmin repository, over HTTPS – the
     * same rule as in the set-up script (P04, 0.46.2; the self-update since 0.46.3).
     */
    public const DOWNLOAD_PREFIX = 'https://github.com/'.self::REPOSITORY.'/releases/download/';

    /** Guzzle options for downloads: redirects (GitHub sends the files from another host) only to HTTPS addresses. */
    public const HTTPS_ONLY = ['allow_redirects' => ['max' => 5, 'protocols' => ['https'], 'strict' => true, 'referer' => false]];

    /** How often the cron job asks GitHub (minutes) – also after a failure. */
    public const INTERVAL_MINUTES = 60;

    /** A check by hand (update page, hook) asks at most this often (seconds). */
    public const MANUAL_SECONDS = 60;

    /** GitHub counts the requests of one hour: a reached limit never lasts longer (seconds). */
    public const LIMIT_WINDOW = 3600;

    /** The state of the checks (system_meta): last request, result, limit of GitHub, the requests of the last 24 hours. */
    public const STATE = 'github_check';

    /** The releases of the last successful check (system_meta). */
    public const LIST = 'github_releases';

    /** How many releases back the list for choosing a version reaches. */
    private const LISTED = 40;

    /**
     * Asks GitHub for the releases, if it is time to: the cron job once per INTERVAL_MINUTES, by hand ($manual) once per
     * MANUAL_SECONDS – and never before a reached limit ends. Returns whether GitHub was asked and answered.
     */
    public function check(bool $manual = false): bool
    {
        $lock = Cache::lock('kasmin.github_check', 30);
        if (! $lock->get()) {
            return false; // another request asks right now
        }
        try {
            $state = $this->state();
            $now = now()->getTimestamp();
            $last = (int) ($state['at'] ?? 0);
            // A check stored in the future – the clock of the server was set back – is not waited for (review before 0.47.1).
            if ($last <= $now && ((int) ($state['limited_until'] ?? 0) > $now || $last > $now - ($manual ? self::MANUAL_SECONDS : self::INTERVAL_MINUTES * 60))) {
                return false;
            }
            $requests = array_values(array_filter(array_map('intval', (array) ($state['requests'] ?? [])), fn (int $at) => $at > $now - 86400));
            $requests = array_slice([...$requests, $now], -500);
            $state = ['at' => $now, 'ok' => false, 'error' => null, 'limited_until' => null, 'remaining' => null, 'requests' => $requests];
            $this->save($state); // counted before it is sent: a request that hangs or fails counts as well
            try {
                $response = Http::timeout(10)->withHeaders(['User-Agent' => 'kasmin'])->acceptJson()
                    ->get('https://api.github.com/repos/'.self::REPOSITORY.'/releases', ['per_page' => self::LISTED]);
            } catch (Throwable $e) {
                $this->save(['error' => class_basename($e)] + $state);

                return false;
            }
            $remaining = $response->header('X-RateLimit-Remaining');
            $reset = $response->header('X-RateLimit-Reset');
            $state['remaining'] = ctype_digit($remaining) ? (int) $remaining : null;
            if ($remaining === '0') {
                // Used up (also when this answer still came through): nobody asks again before GitHub allows it.
                // GitHub's window is one hour: a reset further away (a wrong clock of the server) waits an hour, not days.
                $state['limited_until'] = ctype_digit($reset) ? min(max((int) $reset, $now + 60), $now + self::LIMIT_WINDOW) : $now + self::LIMIT_WINDOW;
            }
            if (! $response->successful()) {
                $this->save(['error' => $remaining === '0' ? 'rate_limit' : 'HTTP '.$response->status()] + $state);

                return false;
            }
            $list = collect((array) $response->json())->filter(fn ($r) => is_array($r) && ! ($r['draft'] ?? false) && ! ($r['prerelease'] ?? false) && preg_match('/^v\d+\.\d+\.\d+$/', (string) ($r['tag_name'] ?? '')) === 1)
                ->map(fn (array $r) => self::present($r))->values()->all();
            Settings::set(self::LIST, (string) json_encode($list));
            $this->save(['ok' => true] + $state);

            return true;
        } finally {
            $lock->release();
        }
    }

    /**
     * What the system status shows about the checks.
     *
     * @return array{at: ?Carbon, ok: bool, error: ?string, limited_until: ?Carbon, remaining: ?int, requests: int, next: Carbon}
     */
    public function checks(): array
    {
        $state = $this->state();
        $now = now()->getTimestamp();
        $at = isset($state['at']) ? (int) $state['at'] : null;
        $limited = (int) ($state['limited_until'] ?? 0) > $now ? (int) $state['limited_until'] : null;
        $next = max($limited ?? 0, $at === null ? $now : $at + self::INTERVAL_MINUTES * 60);

        return [
            'at' => $at === null ? null : Carbon::createFromTimestamp($at), 'ok' => (bool) ($state['ok'] ?? false), 'error' => isset($state['error']) ? (string) $state['error'] : null,
            'limited_until' => $limited === null ? null : Carbon::createFromTimestamp($limited), 'remaining' => isset($state['remaining']) ? (int) $state['remaining'] : null,
            'requests' => count(array_filter(array_map('intval', (array) ($state['requests'] ?? [])), fn (int $t) => $t > $now - 86400)),
            'next' => Carbon::createFromTimestamp(max($next, $now)),
        ];
    }

    /** @return array{tag: string, version: string, url: string, zip: ?string, sha256: ?string, requirements: ?string, published_at: ?string}|null */
    public function latest(): ?array
    {
        $all = $this->all();
        usort($all, fn (array $a, array $b) => version_compare($b['version'], $a['version']));

        return $all[0] ?? null;
    }

    /**
     * All published versions that are newer than the installed one, newest first – to choose the version to update to.
     * Pre-releases and drafts are left out. From the last successful check (check()).
     *
     * @return list<array{tag: string, version: string, url: string, zip: ?string, sha256: ?string, requirements: ?string, published_at: ?string}>
     */
    public function newer(): array
    {
        $current = self::plain((string) config('kasmin.version'));
        $newer = array_values(array_filter($this->all(), fn (array $r) => version_compare($r['version'], $current, '>')));
        usort($newer, fn (array $a, array $b) => version_compare($b['version'], $a['version']));

        return $newer;
    }

    /** @return array{tag: string, version: string, url: string, zip: ?string, sha256: ?string, requirements: ?string, published_at: ?string}|null */
    public function find(string $version): ?array
    {
        $version = self::plain($version);
        foreach ($this->newer() as $release) { // Kasmin only goes forward
            if ($release['version'] === $version) {
                return $release;
            }
        }
        $latest = $this->latest();

        return $latest !== null && $latest['version'] === $version ? $latest : null;
    }

    /**
     * The releases of the last successful check; what is not a file of this release of the Kasmin repository is left out
     * again (the list is stored in the database).
     *
     * @return list<array{tag: string, version: string, url: string, zip: ?string, sha256: ?string, requirements: ?string, published_at: ?string}>
     */
    private function all(): array
    {
        Settings::flush();
        $list = json_decode((string) Settings::get(self::LIST), true);
        $all = [];
        foreach (is_array($list) ? $list : [] as $r) {
            if (! is_array($r) || preg_match('/^v\d+\.\d+\.\d+$/', (string) ($r['tag'] ?? '')) !== 1) {
                continue;
            }
            $tag = (string) $r['tag'];
            $file = fn (string $key) => is_string($r[$key] ?? null) && self::isDownload($r[$key], $tag) ? $r[$key] : null;
            $all[] = ['tag' => $tag, 'version' => ltrim($tag, 'v'), 'url' => (string) ($r['url'] ?? ''), 'zip' => $file('zip'), 'sha256' => $file('sha256'),
                'requirements' => $file('requirements'), 'published_at' => isset($r['published_at']) ? (string) $r['published_at'] : null];
        }

        return $all;
    }

    /** @return array<string, mixed> */
    private function state(): array
    {
        Settings::flush();

        return (array) json_decode((string) Settings::get(self::STATE), true);
    }

    /** @param  array<string, mixed>  $state */
    private function save(array $state): void
    {
        Settings::set(self::STATE, (string) json_encode($state));
    }

    /**
     * What changes between the installed version and $version, as HTML: the changelog of that version (it holds all
     * earlier ones, too). Empty if it cannot be loaded.
     */
    public function changes(string $version): string
    {
        $version = self::plain($version);
        $markdown = Cache::remember('kasmin.changelog.'.$version, now()->addHours(6), function () use ($version) {
            try {
                return Http::timeout(10)->withHeaders(['User-Agent' => 'kasmin'])->get('https://raw.githubusercontent.com/'.self::REPOSITORY.'/v'.$version.'/CHANGELOG.md')->throw()->body();
            } catch (Throwable) {
                return null;
            }
        });

        return $markdown === null ? '' : Changelog::between((string) $markdown, (string) config('kasmin.version'), $version);
    }

    /**
     * @param  array<string, mixed>  $r
     * @return array{tag: string, version: string, url: string, zip: ?string, sha256: ?string, requirements: ?string, published_at: ?string}
     */
    private static function present(array $r): array
    {
        $tag = (string) $r['tag_name'];
        // Only files of this release in the Kasmin repository; anything else is left out, as if the release had no such file.
        $assets = collect((array) ($r['assets'] ?? []))->filter(fn ($a) => is_array($a) && self::isDownload((string) ($a['browser_download_url'] ?? ''), $tag));
        $find = fn (string $suffix) => $assets->first(fn ($a) => str_ends_with((string) ($a['name'] ?? ''), $suffix))['browser_download_url'] ?? null;

        return [
            'tag' => $tag,
            'version' => ltrim((string) $r['tag_name'], 'v'),
            'url' => (string) ($r['html_url'] ?? ''),
            'zip' => $find('.zip'),
            'sha256' => $find('.zip.sha256'),
            'requirements' => $find('requirements.json'),
            'published_at' => $r['published_at'] ?? null,
        ];
    }

    /** Whether $url is a file of the release $tag of the Kasmin repository, over HTTPS. */
    public static function isDownload(string $url, string $tag): bool
    {
        return $tag !== '' && ! str_contains($tag, '/') && str_starts_with($url, self::DOWNLOAD_PREFIX.$tag.'/') && ! str_contains($url, '..');
    }

    private static function plain(string $version): string
    {
        return (string) preg_replace('/[-+].*$/', '', ltrim($version, 'v'));
    }

    public function updateAvailable(): bool
    {
        $latest = $this->latest();
        $current = (string) config('kasmin.version');

        return $latest !== null && version_compare($latest['version'], preg_replace('/[-+].*$/', '', $current) ?? $current, '>');
    }
}
