<?php

namespace App\Support\System;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Database errors without the values of the query (P08, 0.46.2). The message of a QueryException contains the SQL with
 * every value put in – names, e-mail addresses, dates of birth – and the error of the server often repeats one ("Duplicate
 * entry 'alex@example.org'"). Kasmin never writes these to the log: bootstrap/app.php reports every QueryException
 * through report() here, with the SQLSTATE, the error number of the server, its message with quoted values replaced by
 * "?", the SQL with its placeholders and where in Kasmin it happened.
 */
class DatabaseErrors
{
    private const MAX_SQL = 2000;

    public static function report(QueryException $e): void
    {
        Log::error(self::describe($e), ['connection' => $e->getConnectionName(), 'at' => self::frames($e)]);
    }

    /** The message of an error that may be written to a log or shown: without the values for a database error. */
    public static function describe(Throwable $e): string
    {
        if (! $e instanceof QueryException) {
            return $e->getMessage();
        }
        $info = $e->errorInfo ?? [];
        $number = $info[1] ?? null;
        // The server does not escape a quote in a value it repeats ("Duplicate entry 'o'brien@example.org' for key …"), so
        // the pattern below alone would cut such a value in two and log the rest (review of 0.46.2): first every value of
        // the query, the longest first; then everything between "Duplicate entry '" and "' for key" (the server shortens
        // long values and joins the parts of a key with "-"); then every quoted text that is left.
        $values = array_filter(array_map(fn ($v) => is_scalar($v) ? (string) $v : '', $e->getBindings()), fn (string $v) => strlen($v) >= 2);
        usort($values, fn (string $a, string $b) => strlen($b) <=> strlen($a));
        $server = str_replace($values, '?', (string) ($info[2] ?? ''));
        $server = (string) preg_replace(["/Duplicate entry '.*' for key /s", "/'(?:[^'\\\\]|\\\\.|'')*'/s", '/"(?:[^"\\\\]|\\\\.)*"/s'], ["Duplicate entry '?' for key ", "'?'", '"?"'], $server);
        $sql = $e->getSql();

        return 'Database error (SQLSTATE '.$e->getCode().($number !== null ? ', error '.$number : '').')'
            .($server !== '' ? ': '.$server : '')
            .' in: '.(mb_strlen($sql) > self::MAX_SQL ? mb_substr($sql, 0, self::MAX_SQL).' …' : $sql);
    }

    /**
     * Where it happened: file and line of the frames in Kasmin's own code (without arguments, which may hold values).
     *
     * @return list<string>
     */
    private static function frames(Throwable $e): array
    {
        $base = base_path().DIRECTORY_SEPARATOR;
        $frames = [];
        foreach ($e->getTrace() as $frame) {
            $file = (string) ($frame['file'] ?? '');
            if ($file !== '' && str_starts_with($file, $base) && ! str_starts_with($file, $base.'vendor'.DIRECTORY_SEPARATOR)) {
                $frames[] = substr($file, strlen($base)).':'.($frame['line'] ?? '?');
            }
        }

        return array_slice($frames, 0, 10);
    }
}
