<?php

declare(strict_types=1);

namespace KasminCi\Dependencies;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * What Composer and npm really install – asked of them, not worked out here.
 *
 * Before the review plan.sh lets both say what they would install, with and without the tools. After it installed.sh lets them install the
 * new lock files (no script, no plugin, no code of a package runs), and every file they have put down is compared with what the review was
 * shown. What was read is what gets installed, or the release stops.
 *
 * Side: the answers of plan.sh – "composer" and "build" (npm) without the tools, "npm" with them. Seen: a change with the files Archive.php
 * found, null when there was nothing to unpack.
 *
 * @phpstan-import-type Change from Locks
 * @phpstan-import-type Plan from Locks
 *
 * @phpstan-type Side array{composer: list<string>, npm: list<string>, build: list<string>, elsewhere: list<string>}
 * @phpstan-type Seen array{change: Change, files: array<string, string>|null}
 */
final class Installation
{
    /** Is this not part of "npm ci --omit=dev", then package.json does not separate the tools, and everything counts as part of the build. */
    private const string BUILDER = 'node_modules/vite';

    /** What Composer writes beside the packages. */
    private const string OF_COMPOSER = '~^(autoload\.php|bin/[^/]+|composer/(ClassLoader|InstalledVersions|autoload_[a-z0-9]+|installed|platform_check)\.php|composer/installed\.json|composer/LICENSE)$~D';

    private const string OF_NPM = '~^node_modules/(\.package-lock\.json|(.*/)?\.bin/[^/]+)$~D';

    /** @return Side the answers of plan.sh */
    public static function side(string $dir): array
    {
        $lines = fn (string $file): array => array_values(array_filter(explode("\n", (string) @file_get_contents("{$dir}/{$file}")), fn (string $l): bool => $l !== ''));

        return ['composer' => $lines('composer'), 'npm' => $lines('npm'), 'build' => $lines('npm-build'), 'elsewhere' => $lines('elsewhere')];
    }

    /**
     * Only what the installer itself leaves out is a tool or installed elsewhere.
     *
     * @param  Side  $old
     * @param  Side  $new
     * @param  array<array-key, mixed>  $oldLock  composer.lock
     * @param  array<array-key, mixed>  $newLock  composer.lock
     * @return Plan
     */
    public static function plan(array $old, array $new, array $oldLock, array $newLock): array
    {
        return [
            'composer' => ['old' => self::composerTools($old, $oldLock), 'new' => self::composerTools($new, $newLock)],
            'npm' => ['old' => self::npmTools($old), 'new' => self::npmTools($new)],
            // npm says so twice: the package does not fit this system, and it is not in the list of what would be installed.
            'elsewhere' => array_values(array_diff($new['elsewhere'], $new['npm'])),
        ];
    }

    /**
     * @param  Side  $side
     * @param  array<array-key, mixed>  $lock
     * @return list<string>
     */
    private static function composerTools(array $side, array $lock): array
    {
        return $side['composer'] === [] ? [] : array_values(array_diff(self::names($lock, 'packages', 'packages-dev'), $side['composer']));
    }

    /**
     * @param  Side  $side
     * @return list<string>
     */
    private static function npmTools(array $side): array
    {
        return in_array(self::BUILDER, $side['build'], true) ? array_values(array_diff($side['npm'], $side['build'])) : [];
    }

    /**
     * @param  string  $root  has node_modules, vendor, vendor.names (without the tools) and node_modules.names (without the tools)
     * @param  list<Seen>  $seen
     * @param  Side  $side
     * @param  array<array-key, mixed>  $composer  the lock files that were installed
     * @param  array<array-key, mixed>  $npm
     * @return array{broken: array<int, list<string>>, stop: list<string>} broken: by the number in $seen
     */
    public static function compare(string $root, array $seen, array $side, array $composer, array $npm): array
    {
        $stop = $broken = [];
        [$places, $odd] = self::composerPlaces("{$root}/vendor", $composer);
        array_push($stop, ...$odd);
        $locked = Locks::npm($npm);
        $own = array_keys(array_filter($locked, fn (array $p): bool => $p['code'] !== 'none'));
        $files = [
            'composer' => self::sort("{$root}/vendor", '', array_flip($places), self::OF_COMPOSER, $stop),
            'npm' => self::sort("{$root}/node_modules", 'node_modules/', array_combine($own, $own), self::OF_NPM, $stop),
        ];
        $names = fn (string $file): array => array_values(array_filter(explode("\n", (string) @file_get_contents("{$root}/{$file}")), fn (string $l): bool => $l !== ''));
        foreach ([
            'Composer' => [$side['composer'], $names('vendor.names')],
            'npm without the tools' => [$side['build'], $names('node_modules.names')],
            'npm' => [$side['npm'], array_keys($files['npm'])],
        ] as $who => [$planned, $real]) {
            foreach (array_diff($planned, $real) as $name) {
                $stop[] = "{$who} did not install {$name} although it said so";
            }
            foreach (array_diff($real, $planned) as $name) {
                // Bundled packages are named by npm in one of the lists only.
                if (! isset($locked[$name]) || $locked[$name]['code'] !== 'none') {
                    $stop[] = "{$who} installed {$name} although it did not say so";
                }
            }
        }
        foreach ($seen as $number => ['change' => $change, 'files' => $shown]) {
            $problems = [];
            foreach ($change['paths'] as $path) {
                $put = $files[$change['manager'] === 'npm' ? 'npm' : 'composer'][$path] ?? null;
                if ($shown === null) {
                    if ($put !== null) {
                        $problems[] = 'it is installed, but nobody was shown its files';
                    }
                } elseif ($put !== null) {
                    array_push($problems, ...self::differences($shown, $put));
                } elseif (in_array($path, [...$side['npm'], ...$side['composer']], true) || $change['manager'] === 'composer') {
                    $problems[] = 'it was not installed, so it could not be compared';
                }
            }
            if ($problems !== []) {
                $broken[$number] = array_slice(array_values(array_unique($problems)), 0, 10);
            }
        }

        return ['broken' => $broken, 'stop' => array_slice($stop, 0, 20)];
    }

    /**
     * @param  array<string, string>  $shown
     * @param  array<string, string>  $put
     * @return list<string>
     */
    private static function differences(array $shown, array $put): array
    {
        // npm calls a .gitignore .npmignore. Neither is code, but the content has to be one that was there.
        foreach ($put as $path => $hash) {
            if (basename($path) === '.npmignore' && ! isset($shown[$path]) && ($shown[$git = substr($path, 0, -10).'.gitignore'] ?? null) === $hash) {
                unset($put[$path], $shown[$git]);
            }
        }
        $found = [];
        foreach ([
            'it is installed, but the archive does not show it' => array_diff_key($put, $shown),
            'the archive shows it, but it is not installed' => array_diff_key($shown, $put),
            'something else is installed than the archive shows' => array_diff_assoc(array_intersect_key($put, $shown), $shown),
        ] as $what => $files) {
            foreach (array_slice(array_keys($files), 0, 5) as $path) {
                $found[] = "{$path}: {$what}";
            }
        }

        return $found;
    }

    /**
     * Where Composer has put which package, in its own words.
     *
     * @param  array<array-key, mixed>  $lock
     * @return array{array<string, string>, list<string>} name => folder below vendor; what is odd about it
     */
    private static function composerPlaces(string $vendor, array $lock): array
    {
        $places = $stop = [];
        $installed = is_file("{$vendor}/composer/installed.json") ? Json::file("{$vendor}/composer/installed.json") : [];
        foreach (Json::rows($installed, 'packages') as $package) {
            $name = Json::string($package, 'name');
            $path = Json::string($package, 'install-path');
            if ($path === '') {
                if (Json::string($package, 'type') !== 'metapackage') {
                    $stop[] = "Composer says nowhere where it has put {$name}";
                }

                continue;
            }
            $folder = str_starts_with($path, '../') ? substr($path, 3) : "composer/{$path}";
            $folder = str_starts_with($path, './') ? 'composer/'.substr($path, 2) : $folder;
            if ($folder !== $name || in_array($folder, $places, true)) {
                $stop[] = "Composer has put {$name} in an unusual place: {$path}";
            }
            if (Json::string($package, 'installation-source') !== 'dist') {
                $stop[] = "Composer has loaded {$name} from its repository instead of the archive";
            }
            $places[$name] = $folder;
        }
        $missing = array_diff(self::names($lock, 'packages', 'packages-dev'), self::names($installed, 'packages'));
        $more = array_diff(self::names($installed, 'packages'), self::names($lock, 'packages', 'packages-dev'));
        foreach ([...$missing, ...$more] as $name) {
            $stop[] = "Composer has installed something else than the lock file says: {$name}";
        }

        return [$places, $stop];
    }

    /**
     * Gives every file to the package in whose folder it lies, the innermost one.
     *
     * @param  string  $prefix  in front of every path below $root
     * @param  array<string, string>  $places  folder => name of the package
     * @param  list<string>  $stop
     * @return array<string, array<string, string>> name => path in the package => checksum, or "link:" and the target
     *
     * @param-out list<string> $stop
     */
    private static function sort(string $root, string $prefix, array $places, string $others, array &$stop): array
    {
        $sorted = [];
        $strays = 0;
        foreach (is_dir($root) ? new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) : [] as $file) {
            if (! $file instanceof SplFileInfo) {
                continue;
            }
            $path = $prefix.substr($file->getPathname(), strlen($root) + 1);
            // What the installer has made itself: also its folder for programs inside of a package.
            if (preg_match($others, $path) === 1) {
                continue;
            }
            $folder = dirname($path);
            while ($folder !== '.' && ! isset($places[$folder])) {
                $folder = dirname($folder);
            }
            if ($folder === '.') {
                if ($strays++ < 5) {
                    $stop[] = "a file that belongs to no package was installed: {$path}";
                }

                continue;
            }
            $sorted[$places[$folder]][substr($path, strlen($folder) + 1)] = $file->isLink() ? 'link:'.readlink($file->getPathname()) : (string) hash_file('sha256', $file->getPathname());
        }

        return $sorted;
    }

    /**
     * @param  array<array-key, mixed>  $lock
     * @return list<string>
     */
    private static function names(array $lock, string ...$keys): array
    {
        $names = [];
        foreach ($keys as $key) {
            foreach (Json::rows($lock, $key) as $package) {
                $names[] = Json::string($package, 'name');
            }
        }

        return $names;
    }
}
