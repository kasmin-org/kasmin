<?php

namespace App\Support\System;

use Illuminate\Database\ConcurrencyErrorDetector;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Database errors without the values of the query (0.46.2). The message of a QueryException contains the SQL with
 * every value put in – names, e-mail addresses, dates of birth – and the error of the server often repeats one ("Duplicate
 * entry 'alex@example.org'"). Kasmin never writes these to the log: bootstrap/app.php reports every QueryException – also
 * one wrapped in another exception (reportWrapped()) – through here, with the SQLSTATE, the error number of the server, its message with quoted values replaced by
 * "?", the SQL with its placeholders and where in Kasmin it happened.
 */
class DatabaseErrors
{
    private const int MAX_SQL = 2000;

    public static function report(QueryException $e): void
    {
        Log::error(self::describe($e), ['connection' => $e->getConnectionName(), 'at' => self::frames($e)]);
    }

    /**
     * The database error in the chain of $e: $e itself or one of the exceptions it wraps (after 0.46.2: Laravel wraps an
     * error in a template into a ViewException that repeats the message with the values; other code wraps, too).
     */
    public static function inChain(Throwable $e): ?QueryException
    {
        for ($current = $e, $depth = 0; $current !== null && $depth < 10; $current = $current->getPrevious(), $depth++) {
            if ($current instanceof QueryException) {
                return $current;
            }
        }

        return null;
    }

    /**
     * Logs an exception that wraps a database error ($query, see inChain()): its class and message with the message of
     * the database error replaced by describe() and the values of the query taken out, and where it happened.
     */
    public static function reportWrapped(Throwable $e, QueryException $query): void
    {
        if ($e === $query) {
            self::report($query);

            return;
        }
        Log::error($e::class.': '.self::describe($e), ['connection' => $query->getConnectionName(), 'at' => self::frames($e)]);
    }

    /** $text with every value of the query (two characters or more) replaced by "?". */
    private static function withoutValues(string $text, QueryException $e): string
    {
        $values = array_filter(array_map(fn ($v) => is_scalar($v) ? (string) $v : '', $e->getBindings()), fn (string $v) => strlen($v) >= 2);
        usort($values, fn (string $a, string $b) => strlen($b) <=> strlen($a));

        return str_replace($values, '?', $text);
    }

    /**
     * Whether $e is a lock in the database and no fault of what was written: a deadlock, a wait for a lock that took too
     * long, a SQLite file another request writes to. The same attempt works a moment later.
     */
    public static function busy(Throwable $e): bool
    {
        $detector = new ConcurrencyErrorDetector;
        for ($current = $e, $depth = 0; $current !== null && $depth < 10; $current = $current->getPrevious(), $depth++) {
            if ($current instanceof DeadlockException || $detector->causedByConcurrencyError($current)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The message of an error that may be written to a log or shown: without the values for a database error – also for
     * one that another exception wraps and repeats (a deadlock inside a nested transaction reaches Kasmin as a
     * DeadlockException with the message of the query, values included).
     */
    public static function describe(Throwable $e): string
    {
        if (! $e instanceof QueryException) {
            $query = self::inChain($e);
            if ($query === null) {
                return $e->getMessage();
            }

            return str_contains($e->getMessage(), $query->getMessage())
                ? str_replace($query->getMessage(), self::describe($query), $e->getMessage())
                : self::withoutValues($e->getMessage(), $query).' (caused by: '.self::describe($query).')';
        }
        $info = $e->errorInfo ?? [];
        $number = $info[1] ?? null;
        // The server does not escape a quote in a value it repeats ("Duplicate entry 'o'brien@example.org' for key …"), so
        // the pattern below alone would cut such a value in two and log the rest: first every value of
        // the query, the longest first; then everything between "Duplicate entry '" and "' for key" (the server shortens
        // long values and joins the parts of a key with "-"); then every quoted text that is left.
        $server = self::withoutValues((string) ($info[2] ?? ''), $e);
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
