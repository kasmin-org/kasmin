<?php

namespace App\Support\System;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Who calls the cron job: the command line ("php artisan schedule:run", Docker) or the web address /system/cron. A web server
 * stops a request much earlier than the command line, so everything that is learned about the calls – the time between them,
 * the measured time, the budget – is kept apart for each (CronBudget). While the command line runs, the web address does
 * nothing: it needs no password, and nobody shall start runs beside a cron job that works.
 */
enum CronCaller: string
{
    case Web = 'web';

    case CommandLine = 'cli';

    /** The command line counts as running while it was seen within this time (seconds). */
    public const int ACTIVE_FOR = 600;

    private const string SEEN = 'cron_seen_';

    /** Notes a call of this kind (at its start, and as a sign of life while it works). */
    public function seen(): void
    {
        DB::table('system_meta')->updateOrInsert(['key' => self::SEEN.$this->value], ['value' => (string) now()->getTimestamp(), 'updated_at' => now(), 'created_at' => now()]);
    }

    /** The last call of this kind (Unix time), or null. */
    public function lastSeen(): ?int
    {
        $value = DB::table('system_meta')->where('key', self::SEEN.$this->value)->value('value');

        return is_numeric($value) ? (int) $value : null;
    }

    /** Whether a cron job of the command line is at work – a time far ahead (a clock that was set back) does not count. */
    public static function commandLineRuns(): bool
    {
        $seen = self::CommandLine->lastSeen();

        return $seen !== null && abs(now()->getTimestamp() - $seen) < self::ACTIVE_FOR;
    }

    /**
     * Whose calls the system status describes: the command line while it runs (the address does nothing then), else whoever
     * called last; the command line while nobody has called.
     */
    public static function current(): self
    {
        try {
            if (self::commandLineRuns()) {
                return self::CommandLine;
            }

            return (self::Web->lastSeen() ?? 0) > (self::CommandLine->lastSeen() ?? 0) ? self::Web : self::CommandLine;
        } catch (Throwable) {
            return self::CommandLine; // no database: the status says so itself
        }
    }
}
