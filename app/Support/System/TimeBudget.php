<?php

namespace App\Support\System;

/**
 * How long one request or one run of the cron job may work on a long task (0.45, limits of a web hosting): two thirds of
 * PHP's time limit, at most 20 seconds – 20 s at the usual 30 s of a web hoster, also without a limit (command line), so
 * that the web cron, which runs all due tasks in one call, stays short. A task that is not done stops after the unit it is
 * working on and goes on with the next request or the next run of the cron job.
 */
final class TimeBudget
{
    /** Fixed number of seconds instead of the limit of PHP (tests). */
    public static ?float $seconds = null;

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
        $limit = (int) ini_get('max_execution_time');

        return $limit > 0 ? max(2.0, min(20.0, $limit * 2 / 3)) : 20.0;
    }

    /** Whether the time is used up: finish the current unit, then stop. */
    public function over(): bool
    {
        return microtime(true) >= $this->until;
    }
}
