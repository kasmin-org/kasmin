<?php

namespace App\Support\System;

/**
 * OPcache keeps the compiled PHP files in memory (P06, 0.46.2). Many hosters switch the check for changed files off
 * (opcache.validate_timestamps=0) or check only every few minutes: after an update the old compiled code of changed
 * files would keep running next to the new one – until PHP is restarted, which nobody can do on shared hosting. So the
 * update empties the cache after the files are replaced and again before the migrations. The system status shows it.
 */
class Opcache
{
    /** Tests replace opcache_reset() (OPcache is off on the command line). */
    public static ?\Closure $resetUsing = null;

    public static function available(): bool
    {
        $disabled = array_map(trim(...), explode(',', (string) ini_get('disable_functions')));

        return function_exists('opcache_reset') && ! in_array('opcache_reset', $disabled, true);
    }

    /** Empties the cache of compiled files, where the server allows it. Returns whether it was emptied. */
    public static function reset(): bool
    {
        if (self::$resetUsing !== null) {
            return (bool) (self::$resetUsing)();
        }
        if (! self::available() || ! filter_var(ini_get('opcache.enable'), FILTER_VALIDATE_BOOLEAN)) {
            return false;
        }

        return @opcache_reset();
    }

    /**
     * For the system status: on, whether changed files are noticed, and how often.
     *
     * @return array{enabled: bool, validate_timestamps: bool, revalidate_freq: int}
     */
    public static function status(): array
    {
        $enabled = filter_var(ini_get(PHP_SAPI === 'cli' ? 'opcache.enable_cli' : 'opcache.enable'), FILTER_VALIDATE_BOOLEAN) && extension_loaded('Zend OPcache');

        return [
            'enabled' => $enabled,
            'validate_timestamps' => filter_var(ini_get('opcache.validate_timestamps'), FILTER_VALIDATE_BOOLEAN),
            'revalidate_freq' => (int) ini_get('opcache.revalidate_freq'),
        ];
    }
}
