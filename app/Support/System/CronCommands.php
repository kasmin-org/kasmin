<?php

namespace App\Support\System;

use Illuminate\Support\Str;
use Throwable;

/**
 * N2: the ready commands of the cron job of this installation – the line for the crontab with the real path of PHP and of
 * Kasmin, and the address for a web cron service with the token. Shown with a copy button on the system status page, at the
 * end of the installer and linked from the system notice "cron job not set up".
 */
final class CronCommands
{
    /** The command line for the crontab: every 5 minutes, with the PHP of this server and the folder of this installation. */
    public static function commandLine(): string
    {
        return '*/5 * * * * cd '.self::quote(base_path()).' && '.self::quote(self::php()).' artisan schedule:run >/dev/null 2>&1';
    }

    /**
     * The PHP program for the command line. A web request runs in PHP-FPM, CGI or LiteSpeed, whose program cannot run artisan:
     * then the php of the same version next to it (review of N2: php8.4 before php – on a server with several versions plain
     * "php" is often another, older one), else plain "php".
     */
    public static function php(?string $binary = null, ?string $bindir = null, ?callable $exists = null, ?string $version = null): string
    {
        $binary ??= PHP_BINARY;
        $bindir ??= PHP_BINDIR;
        $exists ??= is_executable(...);
        $version ??= PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION;
        $name = strtolower(basename($binary));
        if ($binary !== '' && ! str_contains($name, 'fpm') && ! str_contains($name, 'cgi') && ! str_starts_with($name, 'lsphp') && ! str_contains($name, 'httpd') && ! str_contains($name, 'apache')) {
            return $binary;
        }
        $short = str_replace('.', '', $version); // php84 (e.g. on all-inkl.com)
        foreach ([$bindir.'/php'.$version, dirname($binary).'/php'.$version, $bindir.'/php'.$short, $bindir.'/php', dirname($binary).'/php'] as $candidate) {
            if (! in_array(dirname($candidate), ['/', '.'], true) && $exists($candidate) === true) {
                return $candidate;
            }
        }

        return 'php';
    }

    /**
     * The address for a web cron service (with the token), or null while no token is set. The token of the web cron
     * (KASMIN_CRON_TOKEN) – review of N2: it opens only the web cron; an installation from before that only has KASMIN_HOOK_TOKEN
     * keeps the address it has.
     */
    public static function webUrl(): ?string
    {
        $token = self::token();

        return strlen($token) < 32 ? null : rtrim(PublicUrl::get() ?? url('/'), '/').'/system/cron?token='.$token;
    }

    /**
     * On web hosting: a token for the web cron where none is set, written to .env (KASMIN_CRON_TOKEN). In a container the
     * scheduler runs by itself – nothing to do. Review of N2: never KASMIN_HOOK_TOKEN – the address goes to a cron service, and
     * that token would also let it start updates; it switched the hooks on in every installation.
     */
    public static function ensureToken(): void
    {
        if (config('kasmin.runtime') === 'docker' || strlen(self::configured('kasmin.cron_token')) >= 32) {
            return;
        }
        $token = Str::random(48);
        try {
            if (EnvFile::ofInstallation()->set('KASMIN_CRON_TOKEN', $token)) {
                config(['kasmin.cron_token' => $token]);
            }
        } catch (Throwable) {
            // .env not writable: the page shows the command line only
        }
    }

    /** Whether the cron job of this installation is a separate one at all (in a container the scheduler runs by itself). */
    public static function needed(): bool
    {
        return config('kasmin.runtime') !== 'docker';
    }

    private static function token(): string
    {
        $cron = self::configured('kasmin.cron_token');

        return strlen($cron) >= 32 ? $cron : self::configured('kasmin.hook_token');
    }

    private static function configured(string $key): string
    {
        $token = config($key);

        return is_string($token) ? $token : '';
    }

    private static function quote(string $path): string
    {
        return preg_match('#^[A-Za-z0-9_./+-]+$#', $path) === 1 ? $path : escapeshellarg($path);
    }
}
