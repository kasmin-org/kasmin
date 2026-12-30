<?php

namespace App\Support\System;

use App\Support\Audit\Audit;
use App\Support\LocalTime;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The one time budget that all tasks of a call of the cron job share, and how Kasmin measures it.
 *
 * A web hoster stops a request after some time – the time is nowhere to read: `max_execution_time` counts only the time PHP
 * computes (on Linux), the web server or PHP-FPM stop by the clock. So Kasmin measures it: once a day, in a quiet call of the
 * cron job (no mails, imports or PDFs waiting), the call goes on after its tasks and only waits – no load on the server –,
 * noting the time every second (probe()). If the hoster stops it, the next call reads the last time noted: that is how long a
 * call may run. The budget is that minus 10 %, rounded down to whole seconds.
 *
 * The cap: the probe never waits longer than 80 % of the time between two calls (Kasmin sees it from the calls: every 5
 * minutes → at most 240 s, every minute → 48 s) and never longer than 5 minutes – so a call ends before the next one starts.
 * If the hoster lets it run until then, the cap is the budget. Until the first measurement the budget is 25 seconds. Where
 * PHP's own `max_execution_time` cannot be lifted (set_time_limit() switched off), the budget stays below it as well.
 *
 * Measured again: every day (in the first quiet call), at once when a call ended without finishing (the hoster stopped it:
 * its mark was not removed, and it gave no sign of life for 90 s – a call that is still busy with one long
 * task is no stop) – unless the last measurement is less than an hour old –, and when an administrator asks for it on the
 * system page ("Measure now", with the next call). A change of the budget is written to the audit log.
 *
 * All of this is kept apart for the command line and the web address (CronCaller): what the command line may take says
 * nothing about a web request. The rows of the time before that are not read – it cannot be told who measured them.
 *
 * A single measurement below MIN_SECONDS is not trusted: something else may have ended the probe (a restart of
 * PHP-FPM). Kasmin measures again an hour later (request "confirm"); only when that measurement is below MIN_SECONDS as well
 * does tooShort() report it – red on the system status and a mail to the administrators.
 */
final class CronBudget
{
    /** The budget until the first measurement (seconds). */
    public const int START_SECONDS = 25;

    /**
     * A measured budget is never smaller (seconds; before: 10): a probe that something else than the limit of
     * the hoster ended just after it began (a restart of PHP-FPM or of the server) would otherwise leave a budget of a few
     * seconds, in which hardly a task can start – until the next measurement. A hoster that meets the minimum requirements
     * (MINIMUM_SECONDS) never stops a call that early; one that does gets a red notice in the system status (tooShort()).
     */
    public const int MIN_SECONDS = 20;

    /** What Kasmin requires of a call of the cron job (seconds; the minimum requirements in hosting.md). */
    public const int MINIMUM_SECONDS = 30;

    /** The budget is the measured time minus this share, rounded down. */
    public const float MARGIN = 0.1;

    /** At most this share of the time between two calls. */
    public const float CAP_SHARE = 0.8;

    /** Never more than this (seconds): the locks of the blocks of imports and PDFs last 10 minutes. */
    public const int MAX_SECONDS = 300;

    /** The time between two calls until Kasmin has seen enough calls (seconds). */
    public const int DEFAULT_INTERVAL = 300;

    /** Calls needed to know the time between them. */
    public const int CALLS_NEEDED = 4;

    /** Measurements kept for the system status. */
    public const int HISTORY = 10;

    /** A call that ended without finishing triggers a new measurement only when the last one is older (seconds). */
    public const int REMEASURE_AFTER = 3600;

    public const string STATE_KEY = 'cron_budget';

    public const string CALLS_KEY = 'cron_calls';

    public const string PROBE_KEY = 'cron_probe';

    /** Tests: instead of sleep() while the probe waits (e.g. travel in time, or throw to play the hoster that stops it). */
    public static ?Closure $sleep = null;

    /**
     * What is stored: measured (seconds until the hoster stopped a call, or null), reached (the cap the probe reached without
     * being stopped, or null), measured_at, history (newest first: at, seconds, stopped, cap), budget and source (of the last
     * call, for the audit log), max_execution_time and time_limit (as the last call saw them), mode (processes, in_process),
     * request (manual, stopped: measure with the next call; confirm: measure again from confirm_at), requested_by.
     *
     * @return array<string, mixed>
     */
    public static function state(?CronCaller $caller = null): array
    {
        try {
            $value = DB::table('system_meta')->where('key', self::key(self::STATE_KEY, $caller ?? CronCaller::current()))->value('value');
        } catch (Throwable) {
            return [];
        }
        $state = is_string($value) ? json_decode($value, true) : null;

        return is_array($state) ? $state : [];
    }

    /** The key of system_meta of one kind of caller. */
    public static function key(string $key, CronCaller $caller): string
    {
        return $key.'_'.$caller->value;
    }

    /** @param  array<string, mixed>  $changes */
    public static function update(array $changes, ?CronCaller $caller = null): void
    {
        $caller ??= CronCaller::current();
        $state = array_replace(self::state($caller), $changes);
        DB::table('system_meta')->updateOrInsert(['key' => self::key(self::STATE_KEY, $caller)], ['value' => (string) json_encode($state), 'updated_at' => now(), 'created_at' => now()]);
    }

    /** Notes the start of a call (for the time between calls). */
    public static function recordCall(Carbon $at, ?CronCaller $caller = null): void
    {
        $caller ??= CronCaller::current();
        $calls = array_slice([...self::calls($caller), $at->getTimestamp()], -12);
        DB::table('system_meta')->updateOrInsert(['key' => self::key(self::CALLS_KEY, $caller)], ['value' => (string) json_encode($calls), 'updated_at' => now(), 'created_at' => now()]);
    }

    /** @return list<int> the starts of the last calls (Unix time) */
    public static function calls(?CronCaller $caller = null): array
    {
        $value = DB::table('system_meta')->where('key', self::key(self::CALLS_KEY, $caller ?? CronCaller::current()))->value('value');
        $calls = is_string($value) ? json_decode($value, true) : null;

        return is_array($calls) ? array_values(array_map(intval(...), $calls)) : [];
    }

    /**
     * The time between two calls (seconds, whole minutes): the median of the gaps of the last calls; gaps under 30 seconds (a
     * second call in the same minute) do not count. Null until CALLS_NEEDED calls were seen.
     */
    public static function interval(?CronCaller $caller = null): ?int
    {
        $calls = self::calls($caller);
        sort($calls);
        $gaps = [];
        for ($i = 1; $i < count($calls); $i++) {
            if ($calls[$i] - $calls[$i - 1] >= 30) {
                $gaps[] = $calls[$i] - $calls[$i - 1];
            }
        }
        if (count($gaps) < self::CALLS_NEEDED - 1) {
            return null;
        }
        sort($gaps);
        $middle = intdiv(count($gaps), 2);
        $median = count($gaps) % 2 === 1 ? $gaps[$middle] : ($gaps[$middle - 1] + $gaps[$middle]) / 2;

        return max(60, (int) round($median / 60) * 60);
    }

    /** The longest a call may run, whatever was measured: 80 % of the time between calls, at most 5 minutes (seconds). */
    public static function cap(?CronCaller $caller = null): int
    {
        return min(self::MAX_SECONDS, (int) floor(self::CAP_SHARE * (self::interval($caller) ?? self::DEFAULT_INTERVAL)));
    }

    /**
     * The limit of PHP itself where a call cannot lift it (seconds), or null: max_execution_time as the last call saw it, when
     * set_time_limit() was not available to it – then the budget stays 10 % below it.
     *
     * @param  array<string, mixed>|null  $state
     */
    public static function phpLimit(?array $state = null, ?CronCaller $caller = null): ?int
    {
        $state ??= self::state($caller);
        $limit = (int) ($state['max_execution_time'] ?? 0);

        return $limit > 0 && ! ($state['time_limit'] ?? true) ? max(1, (int) floor($limit * (1 - self::MARGIN))) : null;
    }

    /**
     * The budget of the next call and where it comes from: start (not measured yet), measured (the hoster stops calls), cap (no
     * stop up to the cap – or the measured time is longer than the cap), php (max_execution_time cannot be lifted).
     *
     * @param  array<string, mixed>|null  $state
     * @return array{seconds: int, source: string}
     */
    public static function current(?array $state = null, ?CronCaller $caller = null): array
    {
        $caller ??= CronCaller::current();
        $state ??= self::state($caller);
        $cap = self::cap($caller);
        [$seconds, $source] = match (true) {
            isset($state['measured']) => [max(self::MIN_SECONDS, (int) floor((int) $state['measured'] * (1 - self::MARGIN))), 'measured'],
            isset($state['reached']) => [(int) $state['reached'], 'cap'],
            default => [self::START_SECONDS, 'start'],
        };
        if ($seconds > $cap) {
            [$seconds, $source] = [$cap, 'cap'];
        }
        $php = self::phpLimit($state);
        if ($php !== null && $php < $seconds) {
            [$seconds, $source] = [$php, 'php'];
        }

        return ['seconds' => max(1, $seconds), 'source' => $source];
    }

    /**
     * The seconds after which the hoster stops a call when that is below MIN_SECONDS, else null: the last
     * measurement ended by a stop of the hoster, or PHP's max_execution_time that a call cannot lift. Such a hoster does not
     * meet the minimum requirements – the system status shows it in red, with a text for the hoster.
     *
     * @param  array<string, mixed>|null  $state
     */
    public static function tooShort(?array $state = null, ?CronCaller $caller = null): ?int
    {
        $state ??= self::state($caller);
        // Confirmed by the measurement before it – both stopped by the hoster below MIN_SECONDS.
        if (isset($state['measured']) && (int) $state['measured'] < self::MIN_SECONDS && self::shortStops($state) >= 2) {
            return (int) $state['measured'];
        }
        $limit = (int) ($state['max_execution_time'] ?? 0);

        return $limit > 0 && $limit < self::MIN_SECONDS && ! ($state['time_limit'] ?? true) ? $limit : null;
    }

    /**
     * A single measurement below MIN_SECONDS that waits for its confirmation: the seconds and when Kasmin measures again;
     * null otherwise.
     *
     * @param  array<string, mixed>|null  $state
     * @return array{seconds: int, again_at: Carbon}|null
     */
    public static function unconfirmedShort(?array $state = null, ?CronCaller $caller = null): ?array
    {
        $state ??= self::state($caller);
        $measured = is_numeric($state['measured'] ?? null) ? (int) $state['measured'] : null;
        if ($measured === null || $measured >= self::MIN_SECONDS || self::shortStops($state) >= 2) {
            return null;
        }

        return ['seconds' => $measured, 'again_at' => self::confirmAt($state)];
    }

    /**
     * How many measurements in a row, from the newest, the hoster stopped below MIN_SECONDS.
     *
     * @param  array<string, mixed>  $state
     */
    private static function shortStops(array $state): int
    {
        $count = 0;
        foreach ((array) ($state['history'] ?? []) as $measurement) {
            $seconds = is_array($measurement) && is_numeric($measurement['seconds'] ?? null) ? (int) $measurement['seconds'] : self::MIN_SECONDS;
            if (! is_array($measurement) || ($measurement['stopped'] ?? false) !== true || $seconds >= self::MIN_SECONDS) {
                break;
            }
            $count++;
        }

        return $count;
    }

    /**
     * When the confirmation of a short measurement is due: confirm_at, else an hour after the measurement; now when unknown.
     *
     * @param  array<string, mixed>  $state
     */
    private static function confirmAt(array $state): Carbon
    {
        if (is_string($state['confirm_at'] ?? null)) {
            return Carbon::parse($state['confirm_at']);
        }

        // A short measurement stored before 0.61 (an update from 0.60) has no confirm_at – an hour after it.
        return is_string($state['measured_at'] ?? null) ? Carbon::parse($state['measured_at'])->addSeconds(self::REMEASURE_AFTER) : now();
    }

    /** Asks for a measurement with the next call of the cron job (the button on the system page, administrators). */
    public static function requestMeasurement(string $by, ?CronCaller $caller = null): void
    {
        self::update(['request' => 'manual', 'requested_by' => $by], $caller);
        Audit::record('system.cron_measure_requested');
    }

    /**
     * Whether this call measures: asked for (the button, a call that was stopped), or the first quiet call of a day – always
     * only once the time between calls is known (before, the cap could be longer than that time; a request waits for it).
     */
    public static function measureNow(bool $quiet, ?CronCaller $caller = null): bool
    {
        $caller ??= CronCaller::current();
        if (self::interval($caller) === null) {
            return false;
        }
        $state = self::state($caller);
        if (($state['request'] ?? null) === 'confirm') {
            // A measurement below MIN_SECONDS is measured again an hour later – not earlier, also not by the daily one.
            return ! now()->isBefore(self::confirmAt($state));
        }
        if (($state['request'] ?? null) !== null) {
            return true;
        }
        // A single short measurement without the request "confirm" (stored by 0.60) is measured again the
        // same way, an hour after it – not only with the first quiet call of the next day.
        if (self::unconfirmedShort($state) !== null) {
            return ! now()->isBefore(self::confirmAt($state));
        }
        $last = isset($state['measured_at']) ? Carbon::parse((string) $state['measured_at']) : null;

        return $quiet && ($last === null || ! $last->isSameDay(now()));
    }

    /**
     * Reads the result of a probe that the hoster stopped (called at the start of every call): the time from the start of
     * its call to the last second it noted. A probe that still notes its seconds (another call) is left alone.
     */
    public static function readStoppedProbe(): void
    {
        foreach (CronCaller::cases() as $caller) {
            $probe = self::probeRecord($caller);
            if ($probe === null || (float) $probe['tick'] > now()->getTimestamp() - 10) {
                continue;
            }
            DB::table('system_meta')->where('key', self::key(self::PROBE_KEY, $caller))->delete();
            self::store($caller, (int) floor((float) $probe['tick'] - (float) $probe['started']), true, (int) $probe['cap']);
        }
    }

    /**
     * The probe (at the end of a call, see the class): waits second by second until the cap, noting each second; the hoster
     * may stop the process meanwhile – then readStoppedProbe() of the next call reads the result. Reaching the cap means: no
     * stop up to the cap. $tick: called with every second (the brake of the web cron).
     */
    public static function probe(Carbon $callStarted, ?Closure $tick = null, ?CronCaller $caller = null): void
    {
        $caller ??= CronCaller::current();
        $cap = self::cap($caller);
        $started = $callStarted->getTimestampMs() / 1000;
        self::writeProbe($caller, $started, $cap);
        while (now()->getTimestampMs() / 1000 - $started < $cap) {
            self::$sleep !== null ? (self::$sleep)(1) : sleep(1);
            self::writeProbe($caller, $started, $cap);
            if ($tick !== null) {
                $tick();
            }
        }
        DB::table('system_meta')->where('key', self::key(self::PROBE_KEY, $caller))->delete();
        self::store($caller, $cap, false, $cap);
    }

    /** Stores a measurement (seconds, whether the hoster stopped the call), the new budget, and writes a change to the log. */
    private static function store(CronCaller $caller, int $seconds, bool $stopped, int $cap): void
    {
        $state = self::state($caller);
        $history = array_slice([['at' => now()->toIso8601String(), 'seconds' => $seconds, 'stopped' => $stopped, 'cap' => $cap], ...(array) ($state['history'] ?? [])], 0, self::HISTORY);
        $state = array_replace($state, ['measured' => $stopped ? max(1, $seconds) : null, 'reached' => $stopped ? null : $cap, 'measured_at' => now()->toIso8601String(),
            'history' => $history, 'request' => null, 'requested_by' => null, 'confirm_at' => null]);
        // The first measurement below MIN_SECONDS is measured again an hour later before it counts (tooShort()).
        if (self::shortStops($state) === 1) {
            $state = array_replace($state, ['request' => 'confirm', 'confirm_at' => now()->addSeconds(self::REMEASURE_AFTER)->toIso8601String()]);
            Audit::record('system.cron_budget_short_once', null, null, ['seconds' => $seconds], 'system');
        }
        self::update($state, $caller);
        self::noteBudget($state, $caller);
    }

    /**
     * Writes the budget into the state, and into the audit log when it changed (not the very first one).
     *
     * @param  array<string, mixed>|null  $state
     */
    public static function noteBudget(?array $state = null, ?CronCaller $caller = null): void
    {
        $caller ??= CronCaller::current();
        $state ??= self::state($caller);
        $current = self::current($state, $caller);
        $before = isset($state['budget']) ? (int) $state['budget'] : null;
        if ($before === $current['seconds'] && ($state['source'] ?? null) === $current['source']) {
            return;
        }
        self::update(['budget' => $current['seconds'], 'source' => $current['source']], $caller);
        if ($before !== null && $before !== $current['seconds']) {
            Audit::record('system.cron_budget_changed', null, ['budget' => [$before, $current['seconds']]],
                ['source' => $current['source'], 'measured' => $state['measured'] ?? null, 'reached' => $state['reached'] ?? null, 'interval' => self::interval($caller), 'calls' => $caller->value], 'system');
        }
    }

    /** @return array{started: float, tick: float, cap: int}|null */
    private static function probeRecord(CronCaller $caller): ?array
    {
        $value = DB::table('system_meta')->where('key', self::key(self::PROBE_KEY, $caller))->value('value');
        $probe = is_string($value) ? json_decode($value, true) : null;

        return is_array($probe) && isset($probe['started'], $probe['tick'], $probe['cap']) ? ['started' => (float) $probe['started'], 'tick' => (float) $probe['tick'], 'cap' => (int) $probe['cap']] : null;
    }

    private static function writeProbe(CronCaller $caller, float $started, int $cap): void
    {
        DB::table('system_meta')->updateOrInsert(['key' => self::key(self::PROBE_KEY, $caller)], ['value' => (string) json_encode(['started' => $started, 'tick' => now()->getTimestampMs() / 1000, 'cap' => $cap]),
            'updated_at' => now(), 'created_at' => now()]);
    }

    /**
     * Everything the system page shows about the budget.
     *
     * @return array{caller: CronCaller, seconds: int, source: string, measured: ?int, reached: ?int, measured_at: ?Carbon, interval: ?int, cap: int, php: ?int, max_execution_time: ?int, mode: ?string, history: list<array{at: Carbon, seconds: int, stopped: bool, cap: int}>, request: ?string}
     */
    public static function report(?CronCaller $caller = null): array
    {
        $caller ??= CronCaller::current();
        $state = self::state($caller);
        $current = self::current($state, $caller);

        return $current + [
            'caller' => $caller,
            'measured' => isset($state['measured']) ? (int) $state['measured'] : null,
            'reached' => isset($state['reached']) ? (int) $state['reached'] : null,
            'measured_at' => isset($state['measured_at']) ? LocalTime::fromDatabase((string) $state['measured_at']) : null,
            'interval' => self::interval($caller), 'cap' => self::cap($caller), 'php' => self::phpLimit($state),
            'max_execution_time' => isset($state['max_execution_time']) ? (int) $state['max_execution_time'] : null,
            'mode' => isset($state['mode']) ? (string) $state['mode'] : null,
            'history' => array_values(array_map(fn ($m) => ['at' => LocalTime::fromDatabase((string) ($m['at'] ?? '')) ?? LocalTime::now(), 'seconds' => (int) ($m['seconds'] ?? 0), 'stopped' => (bool) ($m['stopped'] ?? false), 'cap' => (int) ($m['cap'] ?? 0)],
                array_filter((array) ($state['history'] ?? []), is_array(...)))),
            'request' => isset($state['request']) ? (string) $state['request'] : null,
        ];
    }
}
