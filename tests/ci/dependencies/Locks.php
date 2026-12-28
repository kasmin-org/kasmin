<?php

declare(strict_types=1);

namespace KasminCi\Dependencies;

/**
 * What composer.lock and package-lock.json contain and how two of them differ.
 *
 * "role" says where the code of a package runs: "installed" (part of every installation), "build" (makes the JavaScript and styles
 * of a release), "tool" (only checks and tests). "code" says whether there is an archive to read: "archive", "none" (a package without
 * files, or one inside the archive of another), "elsewhere" (npm does not install it on the runners and in the Docker image) or "missing"
 * (Composer would clone a repository – the review cannot read that).
 *
 * What is installed where is never worked out here: Composer and npm say it themselves (plan.sh, Installation.php), and without their
 * answer a package counts as installed. Only for the lists people read the marks of the lock file are enough. Plan: what is certainly only a
 * tool in the old and the new lock file, and what npm leaves out.
 *
 * "stop": what the lock file alone shows and only a person may accept. "repository", "tag" and "commit": to compare the archive with
 * the tag of the repository (sources.sh).
 *
 * @phpstan-type Package array{version: string, url: string, integrity: string, role: 'installed'|'build'|'tool', code: 'archive'|'none'|'elsewhere'|'missing', entry: array<array-key, mixed>}
 * @phpstan-type Plan array{composer: array{old: list<string>, new: list<string>}, npm: array{old: list<string>, new: list<string>}, elsewhere: list<string>}
 * @phpstan-type Change array{manager: string, name: string, from: string, to: string, old_url: string, new_url: string, old_integrity: string, new_integrity: string, role: string, code: string, stop: list<string>, look: list<string>, repository: string, tag: string, commit: string, paths: list<string>, platform: bool}
 */
final class Locks
{
    private const array ROLES = ['installed', 'build', 'tool'];

    /**
     * @param  array<array-key, mixed>  $lock
     * @param  list<string>|null  $tools  what "composer install --no-dev" leaves out, null = believe the lock file
     * @return array<string, Package>
     */
    public static function composer(array $lock, ?array $tools = null): array
    {
        $packages = [];
        foreach (['packages' => 'installed', 'packages-dev' => 'tool'] as $key => $role) {
            foreach (Json::rows($lock, $key) as $package) {
                $url = Json::string($package, 'dist', 'url');
                $name = Json::string($package, 'name');
                $packages[$name] = [
                    'version' => ltrim(Json::string($package, 'version'), 'v'),
                    'url' => $url,
                    'integrity' => Json::string($package, 'dist', 'shasum'),
                    'role' => $role === 'tool' && $tools !== null && ! in_array($name, $tools, true) ? 'installed' : $role,
                    'code' => match (true) {
                        Json::string($package, 'type') === 'metapackage' => 'none',
                        $url === '' => 'missing',
                        default => 'archive',
                    },
                    'entry' => $package,
                ];
            }
        }
        unset($packages['']);

        return $packages;
    }

    /**
     * The path in node_modules is the key: npm may install a package several times in different versions. Kasmin ships no
     * JavaScript package itself.
     *
     * @param  array<array-key, mixed>  $lock
     * @param  list<string>|null  $tools  what "npm ci --omit=dev" leaves out, null = believe the lock file
     * @param  list<string>  $elsewhere  what npm leaves out on our systems
     * @return array<string, Package>
     */
    public static function npm(array $lock, ?array $tools = null, array $elsewhere = []): array
    {
        $entries = array_filter(Json::array($lock, 'packages'), is_array(...));
        $packages = [];
        foreach ($entries as $path => $package) {
            $path = (string) $path;
            if (! str_starts_with($path, 'node_modules/')) {
                continue;
            }
            $url = Json::string($package, 'resolved');
            $packages[$path] = [
                'version' => Json::string($package, 'version'),
                'url' => $url,
                'integrity' => Json::string($package, 'integrity'),
                'role' => ($tools === null ? Json::isTrue($package, 'dev') : in_array($path, $tools, true)) ? 'tool' : 'build',
                'code' => match (true) {
                    Json::isTrue($package, 'inBundle') => 'none',
                    in_array($path, $elsewhere, true) => 'elsewhere',
                    $url === '' => 'missing',
                    default => 'archive',
                },
                'entry' => $package,
            ];
        }

        return $packages;
    }

    /**
     * @param  array<array-key, mixed>  $old
     * @param  array<array-key, mixed>  $new
     * @param  Plan|null  $plan  needed wherever something is decided; without it the list is only for people
     * @return list<Change>
     */
    public static function changes(string $manager, array $old, array $new, ?array $plan = null): array
    {
        [$from, $to] = $manager === 'npm'
            ? [self::npm($old, $plan['npm']['old'] ?? null), self::npm($new, $plan['npm']['new'] ?? null, $plan['elsewhere'] ?? [])]
            : [self::composer($old, $plan['composer']['old'] ?? null), self::composer($new, $plan['composer']['new'] ?? null)];
        $changes = [];
        foreach ($to as $key => $package) {
            $before = $from[$key] ?? null;
            // Of a tool not everything was read. When it becomes part of a release, all of it is new.
            $risen = $plan !== null && $before !== null && $before['role'] === 'tool' && $package['role'] !== 'tool';
            if ($risen) {
                $before = null;
            }
            // The whole entry counts, not only the version: another archive, checksum or autoload under an old version is a change.
            // Only what describes the package for people is left out.
            $facts = fn (array $entry): array => array_diff_key($entry, array_flip(['time', 'published-time', 'support', 'funding', 'homepage', 'keywords', 'authors', 'description', 'license', 'notification-url', 'deprecated', 'engines', 'peer', 'dev', 'devOptional', 'optional']));
            if ($before !== null && Json::same($facts($before['entry']), $facts($package['entry']))) {
                continue;
            }
            $parts = explode('node_modules/', $key);
            $name = $manager === 'npm' ? end($parts) : $key;
            [$stop, $look] = $manager === 'npm' ? self::compareNpm($before['entry'] ?? null, $package['entry']) : self::compareComposer($before['entry'] ?? null, $package['entry']);
            if ($risen) {
                $look[] = 'until now only a tool, from now on part of a release';
            }
            $programs = array_diff(self::programs($package), $before === null ? [] : self::programs($before));
            foreach ($manager === 'npm' ? $programs : [] as $program) {
                foreach ($to as $other => $rival) {
                    // Both would lie as node_modules/.bin/<name>: which of them "npm run" starts is anybody's guess.
                    if ($other !== $key && self::level($other) === self::level($key) && in_array($program, self::programs($rival), true)) {
                        $stop[] = "it brings the program {$program}, which {$other} has as well";
                    }
                }
            }
            if ($manager === 'npm' && $package['code'] === 'none') {
                $parent = self::parent($key, $to);
                if ($parent === null || Json::same($facts($from[$parent]['entry'] ?? []), $facts($to[$parent]['entry']))) {
                    $stop[] = 'it changed inside of an archive that did not change';
                }
            }
            if ($before !== null && $before['version'] === $package['version'] && ($before['url'] !== $package['url'] || $before['integrity'] !== $package['integrity'])) {
                $stop[] = 'another archive under the same version';
            }
            $change = [
                'manager' => $manager,
                'name' => $name,
                'from' => $before['version'] ?? '',
                'to' => $package['version'],
                'old_url' => $before['url'] ?? '',
                'new_url' => $package['url'],
                'old_integrity' => $before['integrity'] ?? '',
                'new_integrity' => $package['integrity'],
                'role' => $package['role'],
                'code' => $package['code'],
                'stop' => $stop,
                'look' => $look,
                'repository' => preg_match('~^https://github\.com/([\w.-]+/[\w.-]+?)(\.git)?$~D', Json::string($package['entry'], 'source', 'url'), $match) === 1 ? $match[1] : '',
                'tag' => $manager === 'npm' ? '' : Json::string($package['entry'], 'version'),
                'commit' => Json::string($package['entry'], 'dist', 'reference'),
                'paths' => [$key],
                'platform' => array_intersect_key($package['entry'], ['os' => 1, 'cpu' => 1, 'libc' => 1]) !== [],
            ];
            // The same package at several places is read once, for its most important role.
            $id = "{$name} {$change['from']} {$change['to']} {$change['old_url']} {$change['new_url']}";
            $known = $changes[$id] ?? null;
            if ($known !== null) {
                $change['stop'] = array_values(array_unique([...$known['stop'], ...$change['stop']]));
                if (array_search($known['role'], self::ROLES, true) < array_search($change['role'], self::ROLES, true)) {
                    $change['role'] = $known['role'];
                }
                if ($known['code'] === 'archive') {
                    $change['code'] = 'archive';
                }
                $change['paths'] = [...$known['paths'], ...$change['paths']];
            }
            $changes[$id] = $change;
        }

        return array_values($changes);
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
     * How Composer loads a package stands in the lock file, not in the composer.json of the archive.
     *
     * @param  array<array-key, mixed>|null  $old
     * @param  array<array-key, mixed>  $new
     * @return array{list<string>, list<string>} stop, look
     */
    private static function compareComposer(?array $old, array $new): array
    {
        $before = $old ?? [];
        $stop = $look = [];
        $dist = Json::string($new, 'dist', 'url');
        $source = Json::string($new, 'source', 'url');
        if (in_array(Json::string($new, 'type'), ['composer-plugin', 'composer-installer'], true) && Json::string($before, 'type') !== Json::string($new, 'type')) {
            $stop[] = 'it is a plugin of Composer now, whose code runs during every installation of packages';
        }
        foreach (Json::strings($new, 'autoload', 'files') as $file) {
            if (! in_array($file, Json::strings($before, 'autoload', 'files'), true)) {
                $stop[] = "it loads {$file} in every request now";
            }
        }
        foreach (Json::strings($new, 'bin') as $file) {
            if (! in_array($file, Json::strings($before, 'bin'), true)) {
                $stop[] = "it brings the program {$file}";
            }
        }
        if ($old !== null && Json::string($before, 'source', 'url') !== $source) {
            $stop[] = 'it comes from another repository: '.Json::first($source, 'none').' instead of '.Json::first(Json::string($before, 'source', 'url'), 'none');
        }
        $odd = array_diff_key(Json::array($new, 'dist'), ['type' => 1, 'url' => 1, 'reference' => 1, 'shasum' => 1]);
        if (($dist !== '' && Json::string($new, 'dist', 'type') !== 'zip') || $odd !== [] || isset($new['transport-options'])) {
            $stop[] = 'Composer would load its archive in an unusual way (dist: '.implode(', ', array_map(strval(...), array_keys(Json::array($new, 'dist')))).')';
        }
        if ($dist !== '' && ! str_contains($dist, Json::first(Json::string($new, 'dist', 'reference'), '?'))) {
            $stop[] = 'its archive is not addressed by the commit of the lock file';
        }
        foreach (['autoload', 'include-path', 'target-dir', 'extra', 'replace', 'provide'] as $key) {
            $value = fn (array $entry): array => $key === 'extra' ? array_diff_key(Json::array($entry, 'extra'), ['branch-alias' => 1, 'branch-version' => 1]) : (array) ($entry[$key] ?? []);
            if ($value($before) !== $value($new)) {
                $look[] = "lock file, {$key}: ".json_encode($value($before), JSON_UNESCAPED_SLASHES).' → '.json_encode($value($new), JSON_UNESCAPED_SLASHES);
            }
        }

        return [$stop, $look];
    }

    /**
     * @param  array<array-key, mixed>|null  $old
     * @param  array<array-key, mixed>  $new
     * @return array{list<string>, list<string>} stop, look
     */
    private static function compareNpm(?array $old, array $new): array
    {
        $stop = $look = [];
        if (Json::isTrue($new, 'hasInstallScript') && ! Json::isTrue($old ?? [], 'hasInstallScript')) {
            $stop[] = 'it has a script now that npm runs during the installation';
        }
        if (Json::isTrue($new, 'link')) {
            $stop[] = 'it is a link to a folder';
        }
        $url = Json::string($new, 'resolved');
        if ($url !== '' && ! str_starts_with($url, 'https://registry.npmjs.org/')) {
            $stop[] = 'it does not come from the registry of npm';
        }
        if ($url !== '' && ! str_starts_with(Json::string($new, 'integrity'), 'sha512-')) {
            $stop[] = 'the lock file has no checksum for it';
        }
        $programs = array_diff(array_map(strval(...), array_keys((array) ($new['bin'] ?? []))), array_map(strval(...), array_keys((array) ($old['bin'] ?? []))));
        if ($programs !== []) {
            $look[] = 'new programs: '.implode(', ', $programs);
        }

        return [$stop, $look];
    }

    /**
     * @param  Package  $package
     * @return list<string>
     */
    private static function programs(array $package): array
    {
        return array_map(strval(...), array_keys((array) ($package['entry']['bin'] ?? [])));
    }

    private static function level(string $path): string
    {
        return substr($path, 0, (int) strrpos($path, 'node_modules/'));
    }

    /**
     * The package whose archive a bundled one comes in.
     *
     * @param  array<string, Package>  $packages
     */
    private static function parent(string $path, array $packages): ?string
    {
        while (($cut = strrpos($path, '/node_modules/')) !== false) {
            $path = substr($path, 0, $cut);
            if (isset($packages[$path]) && $packages[$path]['code'] !== 'none') {
                return $path;
            }
        }

        return null;
    }
}
