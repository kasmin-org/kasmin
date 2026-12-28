<?php

declare(strict_types=1);

namespace KasminCi\Dependencies;

/**
 * What composer.lock and package-lock.json contain and how two of them differ.
 *
 * @phpstan-type Change array{manager: string, name: string, from: string, to: string, old_url: string, new_url: string, dev: bool, platform: bool}
 */
final class Locks
{
    /**
     * @param  array<array-key, mixed>  $lock
     * @return array<string, array{version: string, url: string, dev: bool, platform: bool}>
     */
    public static function composer(array $lock): array
    {
        $packages = [];
        foreach (['packages' => false, 'packages-dev' => true] as $key => $dev) {
            foreach (Json::rows($lock, $key) as $package) {
                $packages[Json::string($package, 'name')] = [
                    'version' => ltrim(Json::string($package, 'version'), 'v'),
                    'url' => Json::string($package, 'dist', 'url'),
                    'dev' => $dev,
                    'platform' => false,
                ];
            }
        }
        unset($packages['']);

        return $packages;
    }

    /**
     * The path in node_modules is the key: npm may install a package several times in different versions. Kasmin ships no
     * JavaScript package, all of them only build and test it. "platform": a compiled program for one system.
     *
     * @param  array<array-key, mixed>  $lock
     * @return array<string, array{version: string, url: string, dev: bool, platform: bool}>
     */
    public static function npm(array $lock): array
    {
        $packages = [];
        foreach (Json::array($lock, 'packages') as $path => $package) {
            if (is_array($package) && str_starts_with((string) $path, 'node_modules/')) {
                $packages[(string) $path] = ['version' => Json::string($package, 'version'), 'url' => Json::string($package, 'resolved'), 'dev' => true, 'platform' => isset($package['os']) || isset($package['cpu'])];
            }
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
            $before = $from[$key] ?? ['version' => '', 'url' => ''];
            // A new archive under an old version is a change as well – the way of the attack on laravel-lang in May 2026.
            if ($before['version'] === $package['version'] && $before['url'] === $package['url']) {
                continue;
            }
            $parts = explode('node_modules/', $key);
            $changes[] = [
                'manager' => $manager,
                'name' => $manager === 'npm' ? end($parts) : $key,
                'from' => $before['version'],
                'to' => $package['version'],
                'old_url' => $before['url'],
                'new_url' => $package['url'],
                'dev' => $package['dev'],
                'platform' => $package['platform'],
            ];
        }
        $unique = [];
        foreach ($changes as $change) {
            $unique["{$change['name']} {$change['from']} {$change['to']} {$change['new_url']}"] = $change;
        }

        return array_values($unique);
    }

    /** Is the step from one version to the next a major one? Before 1.0 a new minor version counts as major. */
    public static function major(string $from, string $to): bool
    {
        if (preg_match('/^v?(\d+)\.(\d+)/', $from, $a) !== 1 || preg_match('/^v?(\d+)\.(\d+)/', $to, $b) !== 1) {
            return true;
        }

        return $a[1] !== $b[1] || ($a[1] === '0' && $a[2] !== $b[2]);
    }
}
