<?php

namespace App\Support\System;

use Closure;

/**
 * How long one request or one run of the cron job may work on a long task (0.45, limits of a web hosting). A task that is
 * not done stops after the unit it is working on and goes on with the next request or the next run of the cron job.
 *
 * - In a request (the import page, REST, MCP): two thirds of PHP's time limit, at most 20 seconds – 20 s at the usual 30 s
 *   of a web hoster.
 * - In a call of the cron job (0.48, review 0.45 / 13B): what is left of the one time budget that all tasks of the call share
 *   (Cron, CronBudget: measured at the hoster, 25 s until then). The runner sets its end here for the tasks it runs in its
 *   own process, and hands it to the PHP commands it starts as KASMIN_CRON_DEADLINE.
 */
final class TimeBudget
{
    /**
     * Called whenever a task asks how much time is left (review 0.48 / 8A): the call of the cron job that runs the task in
     * its own process notes a sign of life, so a long task is not taken for a call the hoster stopped.
     *
     * @var (Closure(): void)|null
     */
    public static ?Closure $heartbeat = null;

    /** Fixed number of seconds instead of the limit of PHP or the cron call (tests). */
    public static ?float $seconds = null;

    /** Environment variable with the end of the shared budget of the cron call (Unix time with milliseconds). */
    public const string DEADLINE_ENV = 'KASMIN_CRON_DEADLINE';

    /** End of the shared budget of the cron call that runs in this process (Unix time), null outside such a call. */
    private static ?float $deadline = null;

    private readonly float $until;

    public function __construct(?float $seconds = null)
    {
        $this->until = microtime(true) + ($seconds ?? self::seconds());
    }

    public static function seconds(): float
    {
        if (self::$seconds !== null) {
            return self::$seconds;
        }
        $deadline = self::deadline();
        if ($deadline !== null) {
            return max(0.0, $deadline - microtime(true));
        }
        $limit = (int) ini_get('max_execution_time');

        return $limit > 0 ? max(2.0, min(20.0, $limit * 2 / 3)) : 20.0;
    }

    /** The end of the shared budget of the cron call this process works for, or null (a request, the command line). */
    public static function deadline(): ?float
    {
        if (self::$deadline !== null) {
            return self::$deadline;
        }
        $env = getenv(self::DEADLINE_ENV);
        // Only a time of the last hour counts: a value left in .env by mistake must not end every budget at once.
        $value = is_string($env) && is_numeric($env) ? (float) $env : null;

        return $value !== null && abs($value - microtime(true)) < 3600 ? $value : null;
    }

    /**
     * Runs $task with the end of the shared budget of a cron call (the tasks the runner runs in its own process).
     *
     * @template T
     *
     * @param  Closure(): T  $task
     * @return T
     */
    public static function until(float $deadline, Closure $task): mixed
    {
        $before = self::$deadline;
        self::$deadline = $deadline;
        try {
            return $task();
        } finally {
            self::$deadline = $before;
        }
    }

    /** Seconds left (0 when the time is used up): whether another unit of a known length still fits (0.46, letters PDF). */
    public function remaining(): float
    {
        if (self::$heartbeat !== null) {
            (self::$heartbeat)();
        }

        return max(0.0, $this->until - microtime(true));
    }

    /** Whether the time is used up: finish the current unit, then stop. */
    public function over(): bool
    {
        if (self::$heartbeat !== null) {
            (self::$heartbeat)();
        }

        return microtime(true) >= $this->until;
    }
}
