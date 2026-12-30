<?php

namespace App\Support\System;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * The brake of the web cron. Its address needs no password, so anybody can call it, as often as they like: a run starts at
 * most every INTERVAL seconds (from start to start), and none while a run started through the address is still working. The
 * command line ("php artisan schedule:run") knows no brake.
 *
 * One row of system_meta, changed only by a conditional update: of any number of calls at the same moment exactly one wins,
 * in MariaDB, MySQL and SQLite and with every number of PHP processes. Not the cache: a run needs the database anyway, so
 * the brake fails only when a run could not happen either – no cache that is emptied, not writable or of another kind can
 * open it. A call that is refused reads this one row.
 *
 * "Still working" is a lease that the run renews (Cron). A run the hoster killed removes nothing: the lease ends by itself,
 * like the mark of a call (its budget and Cron::GRACE; while the daily measurement waits, PROBE_LEASE).
 */
final class WebCronBrake
{
    public const string KEY = 'cron_web';

    /**
     * Seconds from one start to the next. Clearly under 60: cron services are never exact to the second, and a job set to
     * every minute must not lose every second call.
     */
    public const int INTERVAL = 50;

    /** The lease of the measurement, which notes a sign of life every second (seconds). */
    public const int PROBE_LEASE = 30;

    /** No lease lasts longer: a stored time further ahead (a clock that was set back) is not believed (seconds). */
    public const int MAX_LEASE = CronBudget::MAX_SECONDS + Cron::GRACE;

    /** @param  string  $value  what this run has stored; a change is written only while it is still there */
    private function __construct(private string $value, private readonly int $at, private int $until) {}

    /**
     * Lets this call start a run, or null: one started a moment ago or is still working. Throws when the database cannot
     * be read or written – then no run starts.
     *
     * @phpstan-impure
     */
    public static function claim(): ?self
    {
        $now = self::now();
        $row = DB::table('system_meta')->where('key', self::KEY)->first(['value']);
        $stored = $row !== null && is_string($row->value) ? $row->value : null;
        if ($stored !== null && self::blocks($stored, $now)) {
            return null;
        }
        $until = $now + Cron::GRACE * 1000; // until the run knows its budget
        $value = self::encode($now, $until);
        $times = ['updated_at' => now(), 'created_at' => now()];
        $won = $row === null
            ? DB::table('system_meta')->insertOrIgnore(['key' => self::KEY, 'value' => $value] + $times)
            : DB::table('system_meta')->where('key', self::KEY)->where('value', $row->value)->update(['value' => $value] + $times);

        return $won === 1 ? new self($value, $now, $until) : null;
    }

    /** The run works for at most this long from now, unless it says so again. */
    public function hold(int $seconds): void
    {
        $this->write(self::now() + $seconds * 1000);
    }

    /** A sign of life: the run works for at least this long from now. */
    public function extend(int $seconds): void
    {
        $this->write(max($this->until, self::now() + $seconds * 1000));
    }

    /** The run has ended. The time since its start still counts. */
    public function release(): void
    {
        $this->write(0);
    }

    private function write(int $until): void
    {
        try {
            $value = self::encode($this->at, $until, $this->value);
            if (DB::table('system_meta')->where('key', self::KEY)->where('value', $this->value)->update(['value' => $value, 'updated_at' => now()]) === 1) {
                $this->value = $value;
                $this->until = $until;
            }
        } catch (Throwable $e) {
            report($e); // the lease ends by itself
        }
    }

    private static function blocks(string $stored, int $now): bool
    {
        $state = self::decode($stored);
        if ($state === null) {
            return false; // damaged: never closed for ever
        }
        $at = $state['at'];
        $left = $state['until'] - $now;

        return abs($now - $at) < self::INTERVAL * 1000 || ($left > 0 && $left <= self::MAX_LEASE * 1000);
    }

    /** With an id of its own for each run, so that a run never changes the row of another one. */
    private static function encode(int $at, int $until, ?string $before = null): string
    {
        $id = $before !== null ? (self::decode($before)['id'] ?? '') : '';

        return (string) json_encode(['at' => $at, 'until' => $until, 'id' => $id !== '' ? $id : Str::random(12)]);
    }

    /** @return array{at: int, until: int, id: string}|null */
    private static function decode(string $stored): ?array
    {
        $state = json_decode($stored, true);

        return is_array($state) ? [
            'at' => is_numeric($state['at'] ?? null) ? (int) $state['at'] : 0,
            'until' => is_numeric($state['until'] ?? null) ? (int) $state['until'] : 0,
            'id' => is_string($state['id'] ?? null) ? $state['id'] : '',
        ] : null;
    }

    /** Unix time in milliseconds (the clock of Laravel, so that tests can move it). */
    private static function now(): int
    {
        return now()->getTimestampMs();
    }
}
