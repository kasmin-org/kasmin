<?php

declare(strict_types=1);

namespace KasminCi\Dependencies;

/**
 * What composer.lock and package-lock.json name. Only for lists people read, for the names to update, and for the origin of a package – the one
 * thing two installations cannot show. What is installed is never worked out from a lock file.
 *
 * @phpstan-type Package array{version: string, entry: array<array-key, mixed>}
 * @phpstan-type Update array{manager: string, name: string, from: string, to: string, platform: bool}
 */
final class Locks
{
    /**
     * @param  array<array-key, mixed>  $lock
     * @return array<string, Package> by name, those of npm by their folder
     */
    public static function packages(string $manager, array $lock): array
    {
        $packages = [];
        if ($manager === 'npm') {
            foreach (array_filter(Json::array($lock, 'packages'), is_array(...)) as $path => $entry) {
                if (str_starts_with((string) $path, 'node_modules/')) {
                    $packages[(string) $path] = ['version' => Json::string($entry, 'version'), 'entry' => $entry];
                }
            }

            return $packages;
        }
        foreach ([...Json::rows($lock, 'packages'), ...Json::rows($lock, 'packages-dev')] as $entry) {
            $packages[Json::string($entry, 'name')] = ['version' => ltrim(Json::string($entry, 'version'), 'v'), 'entry' => $entry];
        }

        return $packages;
    }

    /**
     * @param  array<array-key, mixed>  $old
     * @param  array<array-key, mixed>  $new
     * @return list<Update>
     */
    public static function updates(string $manager, array $old, array $new): array
    {
        $before = self::packages($manager, $old);
        $updates = [];
        foreach (self::packages($manager, $new) as $key => ['version' => $version, 'entry' => $entry]) {
            $from = $before[$key]['version'] ?? '';
            if ($from !== $version) {
                $name = self::name($key);
                $updates["{$name} {$from} {$version}"] = ['manager' => $manager, 'name' => $name, 'from' => $from, 'to' => $version, 'platform' => array_intersect_key($entry, ['os' => 1, 'cpu' => 1, 'libc' => 1]) !== []];
            }
        }

        return array_values($updates);
    }

    /** Is the step from one version to the next a major one? Before 1.0 a new minor version counts as major. */
    public static function major(string $from, string $to): bool
    {
        if (preg_match('/^v?(\d+)\.(\d+)/', $from, $a) !== 1 || preg_match('/^v?(\d+)\.(\d+)/', $to, $b) !== 1) {
            return true;
        }

        return $a[1] !== $b[1] || ($a[1] === '0' && $a[2] !== $b[2]);
    }

    /**
     * Where the archives of new versions come from.
     *
     * @param  array<array-key, mixed>  $old
     * @param  array<array-key, mixed>  $new
     * @return array{stop: list<string>, tags: list<array{name: string, repository: string, version: string, commit: string}>} tags: does the tag of the repository name the commit?
     */
    public static function origins(string $manager, array $old, array $new): array
    {
        $before = self::packages($manager, $old);
        $stop = $tags = [];
        foreach (self::packages($manager, $new) as $key => ['entry' => $entry]) {
            $was = $before[$key]['entry'] ?? [];
            $name = self::name($key);
            if ($manager === 'npm') {
                // A bundled package comes in the archive of another; its files are compared like all others.
                if (Json::isTrue($entry, 'inBundle') || (Json::string($was, 'resolved') === Json::string($entry, 'resolved') && Json::string($was, 'integrity') === Json::string($entry, 'integrity') && $was !== [])) {
                    continue;
                }
                if (Json::string($entry, 'resolved') !== "https://registry.npmjs.org/{$name}/-/".basename($name).'-'.Json::string($entry, 'version').'.tgz' || ! str_starts_with(Json::string($entry, 'integrity'), 'sha512-')) {
                    $stop[] = "{$name}: it is another package under this name, or does not come from the registry of npm with a checksum";
                }

                continue;
            }
            $reference = Json::string($entry, 'dist', 'reference');
            if ($was !== [] && Json::same(Json::array($was, 'dist'), Json::array($entry, 'dist')) && Json::string($was, 'version') === Json::string($entry, 'version')) {
                continue;
            }
            if (Json::string($entry, 'type') === 'metapackage' && Json::array($entry, 'dist') === []) {
                continue;
            }
            $archive = array_diff_key(Json::array($entry, 'dist'), ['shasum' => 1]);
            $repository = self::repository($entry);
            if (preg_match('/^[0-9a-f]{40}$/D', $reference) !== 1 || ! Json::same($archive, ['type' => 'zip', 'url' => "https://api.github.com/repos/{$repository}/zipball/{$reference}", 'reference' => $reference])
                || ! in_array(Json::string($entry, 'source', 'url'), ['', "https://github.com/{$repository}.git", "https://github.com/{$repository}"], true)) {
                $stop[] = "{$name}: its archive is not the one GitHub makes of the commit in the lock file";
            } elseif ($was !== [] && self::repository($was) !== $repository) {
                $stop[] = "{$name}: it comes from another repository, {$repository} instead of ".self::repository($was);
            } elseif ($was !== [] && Json::string($was, 'version') === Json::string($entry, 'version') && Json::string($was, 'dist', 'reference') !== $reference) {
                $stop[] = "{$name}: the same version has another commit now: its tag was moved";
            } else {
                $tags[] = ['name' => $name, 'repository' => $repository, 'version' => Json::string($entry, 'version'), 'commit' => $reference];
            }
        }

        return ['stop' => $stop, 'tags' => $tags];
    }

    /** @param array<array-key, mixed> $entry */
    private static function repository(array $entry): string
    {
        return preg_match('~^https://api\.github\.com/repos/([\w.-]+/[\w.-]+)/zipball/~', Json::string($entry, 'dist', 'url'), $match) === 1 ? $match[1] : '';
    }

    private static function name(string $key): string
    {
        $cut = strrpos($key, 'node_modules/');

        return $cut === false ? $key : substr($key, $cut + strlen('node_modules/'));
    }
}
