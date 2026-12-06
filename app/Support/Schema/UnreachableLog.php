<?php

namespace App\Support\Schema;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use PDOException;
use Throwable;

/**
 * 85B: why the database does not answer, in the error log – at most one line every 10 minutes.
 *
 * The page "Database currently not reachable" (26B) says nothing about the cause, on purpose. The administrators find it in the
 * error log (storage/logs, or the log page of the system status): the class of the error, the SQLSTATE and the error number of
 * the driver (e.g. 2002 = connection refused, 1045 = access denied, 1049 = unknown database). Never the message of the driver:
 * it names the host, the port, the user and sometimes the database – the password never, but the line must not help anybody
 * who reads a log that was shared for help.
 *
 * Throttled with a file (the cache may be in the database that does not answer): every request while the database is down
 * would otherwise write a line – thousands an hour on a busy site.
 */
class UnreachableLog
{
    public const int SECONDS = 600;

    /** Writes the line unless one was written in the last 10 minutes; returns whether it did. */
    public static function report(Throwable $error): bool
    {
        $file = self::file();
        $last = is_file($file) ? (int) @filemtime($file) : 0;
        if ($last > 0 && time() - $last < self::SECONDS) {
            return false;
        }
        File::ensureDirectoryExists(dirname($file));
        @touch($file);
        Log::error('Database not reachable', self::describe($error));

        return true;
    }

    /**
     * The class, the SQLSTATE and the error number of the driver – nothing else of the error.
     *
     * @return array{class: class-string, sqlstate: ?string, driver_code: ?int, previous: ?class-string}
     */
    public static function describe(Throwable $error): array
    {
        $pdo = $error instanceof PDOException ? $error : ($error->getPrevious() instanceof PDOException ? $error->getPrevious() : null);
        $info = $pdo?->errorInfo;
        $sqlstate = is_array($info) && is_string($info[0] ?? null) ? $info[0] : null;
        $code = is_array($info) && is_numeric($info[1] ?? null) ? (int) $info[1] : null;
        // On connecting PDO leaves errorInfo empty; the message begins with "SQLSTATE[HY000] [2002] …" – only these two are taken.
        if (preg_match('/SQLSTATE\[([0-9A-Z]{5})\](?:\s*\[(\d+)\])?/', $error->getMessage(), $m) === 1) {
            $sqlstate ??= $m[1];
            $code ??= isset($m[2]) && $m[2] !== '' ? (int) $m[2] : null;
        }
        if ($sqlstate === null && $pdo !== null && preg_match('/^[0-9A-Z]{5}$/', (string) $pdo->getCode()) === 1) {
            $sqlstate = (string) $pdo->getCode();
        }

        return ['class' => $error::class, 'sqlstate' => $sqlstate, 'driver_code' => $code, 'previous' => $error->getPrevious() !== null ? $error->getPrevious()::class : null];
    }

    public static function file(): string
    {
        return storage_path('framework/kasmin-db-unreachable');
    }
}
