<?php

namespace App\Support\Install;

use App\Support\System\DatabaseEngine;
use App\Support\System\DatabaseServer;

/**
 * Checks the server before installation.
 */
class Requirements
{
    public const MIN_PHP = '8.3.0';

    public const EXTENSIONS = ['pdo_mysql', 'intl', 'mbstring', 'openssl', 'zip', 'gd', 'bcmath', 'fileinfo', 'tokenizer', 'xml', 'dom', 'xmlreader', 'ctype', 'json', 'iconv', 'zlib'];

    /** Useful, but Kasmin works without them (what is lost is told in the system status). */
    public const RECOMMENDED_EXTENSIONS = ['curl', 'sodium'];

    /** PHP functions that some hosters switch off. */
    public const RECOMMENDED_FUNCTIONS = ['proc_open', 'set_time_limit', 'dns_get_record'];

    public const DIRECTORIES = ['storage', 'bootstrap/cache'];

    /** memory_limit Kasmin needs: every heavy operation fits into it (CI job "Webhoster limits", 0.45). */
    public const MEMORY_MB = 128;

    /** Recommended: room for large PDFs (camp folder of many people) and for the next versions. */
    public const RECOMMENDED_MEMORY_MB = 256;

    /**
     * Everything Kasmin needs from the server, one by one, with what it is used for (system status, documentation).
     *
     * @return list<array{kind: string, name: string, ok: bool, required: bool, purpose: string}>
     */
    public function details(): array
    {
        $items = [['kind' => 'php', 'name' => 'PHP '.self::MIN_PHP.'+', 'ok' => version_compare(PHP_VERSION, self::MIN_PHP, '>='), 'required' => true, 'purpose' => (string) __('system.requirements.php', ['version' => PHP_VERSION])]];
        foreach (self::EXTENSIONS as $extension) {
            $items[] = ['kind' => 'extension', 'name' => $extension, 'ok' => extension_loaded($extension), 'required' => true, 'purpose' => (string) __('system.requirements.extensions.'.$extension)];
        }
        foreach (self::RECOMMENDED_EXTENSIONS as $extension) {
            $items[] = ['kind' => 'extension', 'name' => $extension, 'ok' => extension_loaded($extension), 'required' => false, 'purpose' => (string) __('system.requirements.extensions.'.$extension)];
        }
        $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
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
            $mb < self::MEMORY_MB => ['warning', 'system.requirements.memory_low'],
            $mb < self::RECOMMENDED_MEMORY_MB => ['ok', 'system.requirements.memory_recommended'],
            default => ['ok', 'system.requirements.memory_ok'],
        };
    }

    /**
     * Large PDFs (camp folder, long lists) need more than the usual 128 MB for a moment: ask for it for this request
     * only. Returns whether the server allowed it.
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
     * Whether this request could get $mb of memory (0.48): the limit is high enough already, or PHP lets it be raised –
     * asked by raising it and setting it back at once, so nothing changes. False where the hoster fixes the limit
     * (php_admin_value, ini_set() switched off) or Kasmin may not ask (KASMIN_MEMORY_RAISE=false, the webhoster tests).
     */
    public static function canRaiseMemory(int $mb): bool
    {
        $limit = self::memoryLimitMb();
        if ($limit === null || $limit >= $mb) {
            return true;
        }
        if (! config('kasmin.memory_raise', true) || ! function_exists('ini_set')) {
            return false;
        }
        if (self::$assumedLimit !== null) {
            return true; // tests: the real limit stays as it is
        }
        $before = (string) ini_get('memory_limit');
        if (@ini_set('memory_limit', $mb.'M') === false) {
            return false;
        }
        @ini_set('memory_limit', $before);

        return true;
    }

    /**
     * What an installation needs. $databaseVersion: whether the version of MariaDB/MySQL counts (0.46.2) – it does for a
     * new installation; an existing one only gets a warning in the system status.
     *
     * @return list<array{label: string, ok: bool}>
     */
    public function check(bool $databaseVersion = true): array
    {
        $checks = [['label' => 'PHP >= '.self::MIN_PHP.' ('.PHP_VERSION.')', 'ok' => version_compare(PHP_VERSION, self::MIN_PHP, '>=')]];
        foreach (self::EXTENSIONS as $extension) {
            $checks[] = ['label' => 'PHP extension '.$extension, 'ok' => extension_loaded($extension)];
        }
        foreach (['storage', 'bootstrap/cache'] as $dir) {
            $checks[] = ['label' => 'writable: '.$dir, 'ok' => is_writable(base_path($dir))];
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
