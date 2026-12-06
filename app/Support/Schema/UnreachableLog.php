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

    /**
     * Writes the line unless one was written in the last 10 minutes; returns whether it did. Under a lock of the file (review
     * before 0.65): of many requests at the same moment only one checks and writes, the others skip – without it each of them
     * saw the old time and wrote its own line. The file holds the time of the last line (an empty file: none yet).
     */
    public static function report(Throwable $error): bool
    {
        $file = self::file();
        File::ensureDirectoryExists(dirname($file));
        $handle = @fopen($file, 'c');
        if ($handle === false) {
            Log::error('Database not reachable', self::describe($error)); // storage not writable: unthrottled, as the cause matters more

            return true;
        }
        try {
            if (! flock($handle, LOCK_EX | LOCK_NB)) {
                return false; // another request is checking or writing right now
            }
            clearstatcache(true, $file);
            if ((int) @filesize($file) > 0 && time() - (int) @filemtime($file) < self::SECONDS) {
                return false;
            }
            ftruncate($handle, 0);
            fwrite($handle, (string) time());
            fflush($handle);
            @touch($file);
            Log::error('Database not reachable', self::describe($error));

            return true;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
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
            $code ??= isset($m[2]) ? (int) $m[2] : null;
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
