<?php

namespace App\Support;

use Closure;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

/**
 * Answers of the database that one page asks for again and again – whether the person is an administrator, its roles, who
 * gets the system notifications, the counters of the menu – are worked out once per request.
 *
 * Nothing here may ever be out of date, as rights are among it. So nobody has to remember to forget: everything is forgotten
 * after every statement that writes or locks rows (whatever table, whoever wrote), when a transaction begins or is rolled back, at the end of a
 * request (also of one inside another, as the tools of the MCP server send), and before and after every command and task of
 * the cron job. Keys name the person, so another login never gets the answer of the one before.
 */
class RequestMemo
{
    /** The container key of the answers of this request (a scoped binding: Laravel also empties it between jobs). */
    public const string STORE = 'kasmin.request_memo';

    /** Counts the times everything was forgotten: an answer worked out while something was written is not kept. */
    private static int $forgotten = 0;

    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public static function remember(string $key, Closure $work): mixed
    {
        $store = app(self::STORE);
        if ($store->offsetExists($key)) {
            /** @var T $known what the same key has stored before */
            $known = $store[$key];

            return $known;
        }
        $before = self::$forgotten;
        $value = $work();
        if ($before === self::$forgotten) {
            $store[$key] = $value;
        }

        return $value;
    }

    /**
     * A counter of the menu: Filament asks for it several times per page (menu, tabs, tooltip).
     *
     * @param  Closure(): int  $count
     */
    public static function count(string $key, Closure $count): int
    {
        return self::remember($key, $count);
    }

    public static function forget(): void
    {
        self::$forgotten++;
        if (app()->resolved(self::STORE)) {
            app(self::STORE)->exchangeArray([]);
        }
    }

    /**
     * Whether a statement only reads. Everything else counts as writing, also what is not known here – and a select that
     * locks its rows: who locks wants to check again what somebody else may have changed while it waited for the lock.
     */
    public static function reads(string $sql): bool
    {
        return stripos(ltrim($sql, " \t\r\n("), 'select') === 0 && preg_match('/\bfor\s+(update|share)\b|\block\s+in\s+share\s+mode\b/i', $sql) !== 1;
    }

    /** Registered once when the application starts (AppServiceProvider). */
    public static function watch(): void
    {
        DB::listen(function (QueryExecuted $query): void {
            if (self::reads($query->sql)) {
                return;
            }
            self::forget();
            // The settings are read far more often than they change, also where much is written (a run of mails, of invoices):
            // they are only read again after a statement on their table.
            if (str_contains($query->sql, 'system_meta')) {
                Settings::flush();
            }
        });
        // SQLite has no locking select: there, and for everybody alike, a transaction starts with nothing known. The settings
        // only with the outermost one, as a run of many mails or invoices opens one inside the other for every row.
        Event::listen(TransactionBeginning::class, fn (TransactionBeginning $event) => $event->connection->transactionLevel() <= 1 ? self::end() : self::forget());
        Event::listen([TransactionRolledBack::class, RequestHandled::class, CommandStarting::class, CommandFinished::class, JobProcessing::class], fn () => self::end());
    }

    /** The end of a request, a command, a job or a task: nothing read so far counts for the next one. */
    public static function end(): void
    {
        self::forget();
        Settings::flush();
    }
}
