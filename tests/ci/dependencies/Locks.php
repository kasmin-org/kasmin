<?php

declare(strict_types=1);

namespace KasminCi\Dependencies;

/**
 * What composer.lock and package-lock.json contain and how two of them differ.
 *
 * "role" says where the code of a package runs: "installed" (part of every installation), "build" (makes the JavaScript and styles
 * of a release), "tool" (only checks and tests). "code" says whether there is an archive to read: "archive", "none" (a package without
 * files, or one inside the archive of another), "elsewhere" (a compiled program for another system than the runners of GitHub) or
 * "missing" (Composer would clone a repository – the review cannot read that).
 *
 * "stop": what the lock file alone shows and only a person may accept. "repository", "tag" and "commit": to compare the archive with
 * the tag of the repository (sources.sh).
 *
 * @phpstan-type Package array{version: string, url: string, integrity: string, role: 'installed'|'build'|'tool', code: 'archive'|'none'|'elsewhere'|'missing', entry: array<array-key, mixed>}
 * @phpstan-type Change array{manager: string, name: string, from: string, to: string, old_url: string, new_url: string, old_integrity: string, new_integrity: string, role: string, code: string, stop: list<string>, look: list<string>, repository: string, tag: string, commit: string}
 */
final class Locks
{
    /** Named in package.json, but no part of "vite build". Everything else package.json names counts as part of the build. */
    private const array NPM_TOOLS = ['@playwright/test', '@axe-core/playwright', 'typescript', 'concurrently', '@laravel/multiplex'];

    private const array ROLES = ['installed', 'build', 'tool'];

    /**
     * @param  array<array-key, mixed>  $lock
     * @return array<string, Package>
     */
    public static function composer(array $lock): array
    {
        $packages = [];
        foreach (['packages' => 'installed', 'packages-dev' => 'tool'] as $key => $role) {
            foreach (Json::rows($lock, $key) as $package) {
                $url = Json::string($package, 'dist', 'url');
                $packages[Json::string($package, 'name')] = [
                    'version' => ltrim(Json::string($package, 'version'), 'v'),
                    'url' => $url,
                    'integrity' => Json::string($package, 'dist', 'shasum'),
                    'role' => $role,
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
     * @return array<string, Package>
     */
    public static function npm(array $lock): array
    {
        $entries = array_filter(Json::array($lock, 'packages'), is_array(...));
        $build = self::build($entries);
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
                'role' => isset($build[$path]) ? 'build' : 'tool',
                'code' => match (true) {
                    Json::isTrue($package, 'inBundle') => 'none',
                    ! self::here($package) => 'elsewhere',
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
     * @return list<Change>
     */
    public static function changes(string $manager, array $old, array $new): array
    {
        [$from, $to] = $manager === 'npm' ? [self::npm($old), self::npm($new)] : [self::composer($old), self::composer($new)];
        $changes = [];
        foreach ($to as $key => $package) {
            $before = $from[$key] ?? null;
            // The whole entry counts, not only the version: another archive, checksum or autoload under an old version is a change.
            // Only what describes the package for people is left out.
            $facts = fn (array $entry): array => array_diff_key($entry, array_flip(['time', 'published-time', 'support', 'funding', 'homepage', 'keywords', 'authors', 'description', 'license', 'notification-url', 'deprecated', 'engines', 'peer', 'dev', 'devOptional', 'optional']));
            if ($before !== null && Json::same($facts($before['entry']), $facts($package['entry']))) {
                continue;
            }
            $parts = explode('node_modules/', $key);
            $name = $manager === 'npm' ? end($parts) : $key;
            [$stop, $look] = $manager === 'npm' ? self::compareNpm($before['entry'] ?? null, $package['entry']) : self::compareComposer($before['entry'] ?? null, $package['entry']);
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
            ];
            // The same package at several places is read once, for its most important role.
            $id = "{$name} {$change['from']} {$change['to']} {$change['old_url']} {$change['new_url']}";
            $known = $changes[$id] ?? null;
            if ($known !== null) {
                $change['stop'] = array_values(array_unique([...$known['stop'], ...$change['stop']]));
                if (array_search($known['role'], self::ROLES, true) < array_search($change['role'], self::ROLES, true)) {
                    $change['role'] = $known['role'];
                }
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
        if ($dist !== '' && ! str_contains($dist, Json::first(Json::string($new, 'dist', 'reference'), '?'))) {
            $stop[] = 'its archive is not addressed by the commit of the lock file';
        }
        foreach (['autoload', 'include-path', 'target-dir', 'extra'] as $key) {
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
        if ($old !== null && $programs !== []) {
            $look[] = 'new programs: '.implode(', ', $programs);
        }

        return [$stop, $look];
    }

    /**
     * Does npm install the package on the runners and in the Docker image (Linux, x64, glibc)?
     *
     * @param  array<array-key, mixed>  $package
     */
    private static function here(array $package): bool
    {
        foreach (['os' => 'linux', 'cpu' => 'x64', 'libc' => 'glibc'] as $key => $value) {
            $allowed = Json::strings($package, $key);
            $named = array_filter($allowed, fn (string $a): bool => ! str_starts_with($a, '!'));
            if (in_array("!{$value}", $allowed, true) || ($named !== [] && ! in_array($value, $named, true))) {
                return false;
            }
        }

        return true;
    }

    /**
     * Everything "vite build" may load: what package.json names, without the tools, and all it needs.
     *
     * @param  array<array-key, array<array-key, mixed>>  $entries
     * @return array<string, true>
     */
    private static function build(array $entries): array
    {
        $needs = fn (array $package, string ...$keys): array => array_map(strval(...), array_keys(array_merge(...array_map(fn (string $k): array => Json::array($package, $k), $keys))));
        $open = array_map(
            fn (string $name): array => ['', $name],
            array_values(array_diff($needs($entries[''] ?? [], 'dependencies', 'devDependencies', 'optionalDependencies'), self::NPM_TOOLS)),
        );
        $found = [];
        while ($open !== []) {
            [$base, $name] = array_pop($open);
            // As Node looks for a package: in the own folder first, then in those above.
            while (true) {
                $path = ($base === '' ? '' : $base.'/')."node_modules/{$name}";
                if (isset($entries[$path]) || $base === '') {
                    break;
                }
                $cut = strrpos($base, '/node_modules/');
                $base = $cut === false ? '' : substr($base, 0, $cut);
            }
            if (! isset($entries[$path]) || isset($found[$path])) {
                continue;
            }
            $found[$path] = true;
            foreach ($needs($entries[$path], 'dependencies', 'optionalDependencies', 'peerDependencies') as $next) {
                $open[] = [$path, $next];
            }
        }

        return $found;
    }
}
