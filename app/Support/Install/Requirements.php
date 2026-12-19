<?php

namespace App\Support\Install;

use App\Support\System\DatabaseEngine;
use App\Support\System\DatabaseServer;

/**
 * Checks the server before installation. N2 (2): what this version needs comes from one source, requirements.json in the
 * root of the code – read here, built into the set-up script of a release (installer/build-setup.php), published with every
 * release (and signed) for the set-up script and the self-update of older installations.
 */
class Requirements
{
    /** @var array{php: string, extensions: list<string>, recommended_extensions: list<string>, memory_mb: int, recommended_memory_mb: int, database: array{mariadb: string, mysql: string}, minimum_from: string}|null */
    private static ?array $spec = null;

    /**
     * requirements.json of this version. "minimum_from" is the oldest version this one can be installed over.
     *
     * @return array{php: string, extensions: list<string>, recommended_extensions: list<string>, memory_mb: int, recommended_memory_mb: int, database: array{mariadb: string, mysql: string}, minimum_from: string}
     */
    public static function spec(): array
    {
        if (self::$spec === null) {
            $data = json_decode((string) file_get_contents(base_path('requirements.json')), true, 8, JSON_THROW_ON_ERROR);
            if (! is_array($data)) {
                throw new \RuntimeException('requirements.json cannot be read.');
            }
            $text = fn (mixed $v): string => is_scalar($v) ? (string) $v : '';
            $list = fn (string $key): array => array_values(array_map($text, (array) ($data[$key] ?? [])));
            $database = is_array($data['database'] ?? null) ? $data['database'] : [];
            self::$spec = ['php' => $text($data['php'] ?? ''), 'extensions' => $list('extensions'), 'recommended_extensions' => $list('recommended_extensions'),
                'memory_mb' => is_numeric($data['memory_mb'] ?? null) ? (int) $data['memory_mb'] : 128, 'recommended_memory_mb' => is_numeric($data['recommended_memory_mb'] ?? null) ? (int) $data['recommended_memory_mb'] : 256,
                'database' => ['mariadb' => $text($database['mariadb'] ?? ''), 'mysql' => $text($database['mysql'] ?? '')], 'minimum_from' => $text($data['minimum_from'] ?? '')];
        }

        return self::$spec;
    }

    /** The oldest PHP version. */
    public static function minPhp(): string
    {
        return self::spec()['php'];
    }

    /** @return list<string> the PHP extensions Kasmin needs */
    public static function extensions(): array
    {
        return self::spec()['extensions'];
    }

    /** memory_limit Kasmin needs: every heavy operation fits into it (CI job "Webhoster limits", 0.45). */
    public static function memoryMb(): int
    {
        return self::spec()['memory_mb'];
    }

    /** Recommended: room for large exports and reports and for the next versions (0.49: no function needs it any more). */
    public static function recommendedMemoryMb(): int
    {
        return self::spec()['recommended_memory_mb'];
    }

    /** PHP functions that some hosters switch off. */
    public const RECOMMENDED_FUNCTIONS = ['proc_open', 'set_time_limit', 'dns_get_record'];

    public const DIRECTORIES = ['storage', 'bootstrap/cache'];

    /**
     * Everything Kasmin needs from the server, one by one, with what it is used for (system status, documentation).
     *
     * @return list<array{kind: string, name: string, ok: bool, required: bool, purpose: string}>
     */
    public function details(): array
    {
        $items = [['kind' => 'php', 'name' => 'PHP '.self::minPhp().'+', 'ok' => version_compare(PHP_VERSION, self::minPhp(), '>='), 'required' => true, 'purpose' => (string) __('system.requirements.php', ['version' => PHP_VERSION])]];
        foreach (self::extensions() as $extension) {
            $items[] = ['kind' => 'extension', 'name' => $extension, 'ok' => extension_loaded($extension), 'required' => true, 'purpose' => (string) __('system.requirements.extensions.'.$extension)];
        }
        foreach (self::spec()['recommended_extensions'] as $extension) {
            $items[] = ['kind' => 'extension', 'name' => $extension, 'ok' => extension_loaded($extension), 'required' => false, 'purpose' => (string) __('system.requirements.extensions.'.$extension)];
        }
        $disabled = array_map(trim(...), explode(',', (string) ini_get('disable_functions')));
        foreach (self::RECOMMENDED_FUNCTIONS as $function) {
            $items[] = ['kind' => 'function', 'name' => $function.'()', 'ok' => function_exists($function) && ! in_array($function, $disabled, true), 'required' => false, 'purpose' => (string) __($function === 'proc_open' ? 'system.requirements_48.proc_open' : 'system.requirements.functions.'.$function)];
        }
        foreach (self::DIRECTORIES as $dir) {
            $items[] = ['kind' => 'directory', 'name' => $dir.'/', 'ok' => is_writable(base_path($dir)), 'required' => true, 'purpose' => (string) __('system.requirements.directories.'.$dir)];
        }

        return $items;
    }

    /**
     * A memory_limit to assume instead of the one of PHP (tests: the test process itself needs more than a request). Kasmin
     * then never changes the real limit; whether it could be raised follows KASMIN_MEMORY_RAISE.
     */
    public static ?string $assumedLimit = null;

    /** The memory one PHP process may use, in MB; null = no limit. */
    public static function memoryLimitMb(): ?int
    {
        $value = trim(self::$assumedLimit ?? (string) ini_get('memory_limit'));
        if ($value === '' || $value === '-1') {
            return null;
        }
        $number = (float) $value;

        return (int) round(match (strtolower(substr($value, -1))) {
            'g' => $number * 1024, 'm' => $number, 'k' => $number / 1024, default => $number / 1048576,
        });
    }

    /**
     * The check of memory_limit (MB, null = no limit) for the system status (0.45): a warning below 128 MB; from 128 MB ok,
     * with 256 MB recommended until they are reached.
     *
     * @return array{0: string, 1: string} status (ok, warning) and the key of the text
     */
    public static function memoryStatus(?int $mb): array
    {
        return match (true) {
            $mb === null => ['ok', 'system.requirements.memory_unlimited'],
            $mb < self::memoryMb() => ['warning', 'system.requirements.memory_low'],
            $mb < self::recommendedMemoryMb() => ['ok', 'system.requirements.memory_recommended_room'],
            default => ['ok', 'system.requirements.memory_ok'],
        };
    }

    /**
     * Large exports (long lists, reports of the accounting) take more than the usual 128 MB for a moment where the server
     * allows it: ask for it for this request only. Returns whether the server allowed it.
     */
    public static function moreMemory(int $mb = 256): bool
    {
        $limit = self::memoryLimitMb();
        if ($limit !== null && $limit < $mb && ! config('kasmin.memory_raise', true)) {
            return false; // like a hoster that fixes the limit of the package (CI job "Webhoster limits")
        }
        if (self::$assumedLimit !== null) {
            return true; // tests: the real limit stays as it is
        }

        // Some hosters switch ini_set() off; calling it then would be an error, not a refusal.
        return $limit === null || $limit >= $mb || (function_exists('ini_set') && @ini_set('memory_limit', $mb.'M') !== false);
    }

    /**
     * What an installation needs. $databaseVersion: whether the version of MariaDB/MySQL counts (0.46.2) – it does for a
     * new installation; an existing one only gets a warning in the system status.
     *
     * @return list<array{label: string, ok: bool}>
     */
    public function check(bool $databaseVersion = true): array
    {
        $checks = [['label' => 'PHP >= '.self::minPhp().' ('.PHP_VERSION.')', 'ok' => version_compare(PHP_VERSION, self::minPhp(), '>=')]];
        foreach (self::extensions() as $extension) {
            $checks[] = ['label' => (string) __('system.requirements.extension', ['name' => $extension]), 'ok' => extension_loaded($extension)];
        }
        foreach (['storage', 'bootstrap/cache'] as $dir) {
            $checks[] = ['label' => (string) __('system.requirements.writable', ['path' => $dir]), 'ok' => is_writable(base_path($dir))];
        }
        // MariaDB and MySQL: the tables need InnoDB (R26). Not asked for SQLite or while the database cannot be reached.
        $innoDb = app(DatabaseEngine::class)->innoDbAvailable();
        if ($innoDb !== null) {
            $checks[] = ['label' => (string) __('install.innodb'), 'ok' => $innoDb];
        }
        // 0.46.2: MariaDB 10.11 / MySQL 8.4 or newer. Not asked for SQLite or while the database cannot be reached.
        $server = $databaseVersion ? app(DatabaseServer::class)->detect() : null;
        if ($server !== null) {
            $checks[] = ['label' => (string) app(DatabaseServer::class)->label(), 'ok' => DatabaseServer::isSupported($server)];
        }

        return $checks;
    }

    public function passes(bool $databaseVersion = true): bool
    {
        return collect($this->check($databaseVersion))->every(fn (array $check) => $check['ok']);
    }
}
