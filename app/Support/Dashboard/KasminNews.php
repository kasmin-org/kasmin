<?php

namespace App\Support\Dashboard;

use App\Filament\Pages\UpdatePage;
use App\Support\System\Releases;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * The latest versions of Kasmin with the way to what changed in each: from the changelog that came with the installed version, and a
 * newer version when the daily check for updates found one. Nothing is asked from another server while the page loads.
 */
final class KasminNews
{
    public const string CHANGELOG = 'https://github.com/'.Releases::REPOSITORY.'/blob/main/CHANGELOG.md';

    /** @return array{installed: string, newer: array{version: string, url: string}|null, versions: list<array{version: string, date: Carbon|null, url: string}>, changelog: string} */
    public static function latest(int $limit): array
    {
        $newer = UpdatePage::canAccess() ? (app(Releases::class)->newer()[0] ?? null) : null;

        return [
            'installed' => is_string($version = config('kasmin.version')) ? $version : '',
            'newer' => $newer === null ? null : ['version' => $newer['version'], 'url' => UpdatePage::getUrl()],
            'versions' => array_map(fn (array $v): array => ['version' => $v[0], 'date' => $v[1] !== '' ? Carbon::parse($v[1]) : null, 'url' => self::link($v[0], $v[1])], array_slice(self::versions(), 0, $limit)),
            'changelog' => self::CHANGELOG,
        ];
    }

    /**
     * Version and day of the newest sections of the changelog, read once per version of the file: it has half a megabyte.
     *
     * @return list<array{string, string}>
     */
    private static function versions(): array
    {
        $file = base_path('CHANGELOG.md');
        if (! is_file($file)) {
            return [];
        }

        return Cache::remember('kasmin.dashboard_news.'.filemtime($file).'.'.filesize($file), now()->addDays(30), function () use ($file): array {
            preg_match_all('/^## \[(\d+\.\d+\.\d+)\](?: - (\d{4}-\d{2}-\d{2}))?/m', (string) file_get_contents($file), $found, PREG_SET_ORDER);

            return array_map(fn (array $m): array => [$m[1], $m[2] ?? ''], array_slice($found, 0, 10));
        });
    }

    /** GitHub names the section "## [0.65.4] - 2026-12-17" in the address "#0654---2026-12-17". */
    private static function link(string $version, string $date): string
    {
        return self::CHANGELOG.'#'.str_replace('.', '', $version).($date !== '' ? '---'.$date : '');
    }
}
