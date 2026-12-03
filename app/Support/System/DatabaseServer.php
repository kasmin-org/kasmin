<?php

namespace App\Support\System;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The version of the database server (0.46.2). Kasmin supports MariaDB from 10.11 and MySQL from 8.4 – the oldest
 * versions that still receive security updates and that the CI tests. Older servers behave differently in ways that
 * break data (MariaDB before 10.10 gives TIMESTAMP columns an ON UPDATE nobody asked for, see
 * 2027_11_30_000100_repair_timestamps_without_on_update). A new installation refuses them; an existing one gets a
 * warning in the system status, and the self-update installs no newer version there (tooOldMessage() says why and who
 * can solve it). SQLite (tests, small set-ups) is not checked.
 */
class DatabaseServer
{
    public const MIN_MARIADB = '10.11';

    public const MIN_MYSQL = '8.4';

    /**
     * Kind and version of the connected server, or null on SQLite or when the database cannot be reached.
     *
     * @return array{kind: string, version: string}|null
     */
    public function detect(): ?array
    {
        try {
            if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                return null;
            }
            $version = (string) (DB::selectOne('select version() as v')->v ?? '');
        } catch (Throwable) {
            return null;
        }

        return $version === '' ? null : self::parse($version);
    }

    /**
     * "10.11.6-MariaDB-1:10.11.6+maria~ubu2204" is MariaDB 10.11.6, "5.5.5-10.6.12-MariaDB" (old replication prefix)
     * MariaDB 10.6.12, "8.4.3" and "8.0.36-0ubuntu0.22.04.1" are MySQL.
     *
     * @return array{kind: string, version: string}
     */
    public static function parse(string $version): array
    {
        if (preg_match('/(?:^|-)(\d+\.\d+\.\d+)-MariaDB/i', $version, $m) === 1 || (stripos($version, 'mariadb') !== false && preg_match('/(\d+\.\d+\.\d+)/', $version, $m) === 1)) {
            return ['kind' => 'MariaDB', 'version' => $m[1]];
        }
        preg_match('/(\d+\.\d+(?:\.\d+)?)/', $version, $m);

        return ['kind' => 'MySQL', 'version' => $m[1] ?? $version];
    }

    public static function minimum(string $kind): string
    {
        return $kind === 'MariaDB' ? self::MIN_MARIADB : self::MIN_MYSQL;
    }

    /** @param  array{kind: string, version: string}  $server */
    public static function isSupported(array $server): bool
    {
        return version_compare($server['version'], self::minimum($server['kind']), '>=');
    }

    /** Whether the connected server is supported; null on SQLite or when it cannot be asked. */
    public function supported(): ?bool
    {
        $server = $this->detect();

        return $server === null ? null : self::isSupported($server);
    }

    /**
     * Why a server is too old, as a message an administrator can forward to the hoster or show as a screenshot (0.47.1,
     * review 0.46.2 / 6A): the server and its version, the minimum, why (no security updates; MariaDB before 10.10 also the
     * known error with time stamps), and that only the hoster can solve it. The same text on the update page, in the
     * mail of a failed automatic update and in the system status. $minimums: what the version to install needs, if it says
     * so (requirements.json: mariadb, mysql); otherwise what this version needs.
     *
     * @param  array{kind: string, version: string}  $server
     * @param  array<string, string>  $minimums
     */
    public static function tooOldMessage(array $server, array $minimums = [], ?string $locale = null): string
    {
        $mariadb = $minimums['mariadb'] ?? self::MIN_MARIADB;
        $mysql = $minimums['mysql'] ?? self::MIN_MYSQL;
        $values = ['server' => $server['kind'].' '.$server['version'], 'product' => $server['kind'], 'branch' => implode('.', array_slice(explode('.', $server['version']), 0, 2)),
            'mariadb' => $mariadb, 'mysql' => $mysql];
        $parts = [__('system.database_version.too_old', $values, $locale), __('system.database_version.why_security', $values, $locale)];
        if ($server['kind'] === 'MariaDB' && version_compare($server['version'], '10.10', '<')) {
            $parts[] = __('system.database_version.why_timestamp', $values, $locale);
        }
        $parts[] = __('system.database_version.who', $values, $locale);
        $parts[] = __('system.database_version.update_refused', $values, $locale);

        return implode(' ', array_map(strval(...), $parts));
    }

    /** The text of the check, e.g. "Database: MariaDB 10.6.28 (needed: MariaDB 10.11 or MySQL 8.4)". */
    public function label(): ?string
    {
        $server = $this->detect();

        return $server === null ? null : (string) __('install.database_version', ['server' => $server['kind'].' '.$server['version'], 'mariadb' => self::MIN_MARIADB, 'mysql' => self::MIN_MYSQL]);
    }
}
