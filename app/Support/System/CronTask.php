<?php

namespace App\Support\System;

use Closure;

/**
 * One task of the cron job (0.48): an Artisan command, started as its own PHP command where the server allows it, or a
 * function that runs in the call itself.
 */
final class CronTask
{
    /**
     * @param  string  $name  the command ("kasmin:mail:send") or a name for a function ("kasmin-release-check")
     * @param  (Closure(): mixed)|null  $run  a function instead of the command
     * @param  (Closure(): bool)|null  $due  whether it is due now (DueOnce: once a day, an hour …); null: every call. Asked only
     *                                       right before the task starts, so a task left for the next call loses nothing
     * @param  int  $lockMinutes  at most one run at a time; the lock ends by itself after this time when the hoster stopped the
     *                            call in the middle (0.45.1); 0: no lock
     * @param  bool  $first  runs before every other task, in this order, in every call (the release check and the automatic
     *                       update: an update to finish must not meet commands that need the new database)
     */
    public function __construct(
        public readonly string $name,
        public readonly ?Closure $run = null,
        public readonly ?Closure $due = null,
        public readonly int $lockMinutes = 0,
        public readonly bool $first = false,
    ) {}

    public function isCommand(): bool
    {
        return $this->run === null;
    }
}
