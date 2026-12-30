<?php

namespace App\Support\System;

use App\Models\ImportBatch;
use App\Models\PrintJob;
use App\Support\Import\PeopleImporter;
use App\Support\Install\Requirements;
use App\Support\Mail\PrintJobs;
use App\Support\RequestMemo;
use App\Support\Schema\SchemaGuard;
use App\Support\Schema\SchemaStatus;
use Closure;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * One call of the cron job – from the command line ("php artisan schedule:run", Docker) or
 * the web address /system/cron. Every call:
 *
 *   1. notes its start (heartbeat, the time between calls), reads the result of a measurement the hoster stopped, and notices
 *      a call before that ended without finishing (then it measures again);
 *   2. takes the shared time budget (CronBudget: measured, 25 s until then) and runs the due tasks (CronTasks) one after the
 *      other within it: the release check and the automatic update first, then the others in turns – a call starts with the
 *      task the call before could not start any more, so no task waits for ever. A task starts only while some of the budget
 *      is left (RESERVE); every task that works in blocks stops after the block in which the budget ran out (TimeBudget);
 *   3. measures, once a day in a quiet call (CronBudget::probe()).
 *
 * What is learned about the calls is kept apart for the command line and the web address (CronCaller). While a call runs it
 * holds a file lock (RunLiveness): a later call sees at once that one is gone – also one the web server killed – and frees
 * the lock of the task it was working on.
 *
 * Each command runs as its own PHP command (fresh memory for each) where PHP may start one – proc_open() and a PHP for the
 * command line; otherwise in the call itself, one after the other (before, the web cron then ran nothing but the
 * heartbeat). The system status says which way the last call took.
 */
class Cron
{
    /** A task starts only while at least this much of the budget is left (seconds; a fifth of a smaller budget). */
    public const RESERVE = 5.0;

    /** A call that has not finished this long after its budget (or its probe) ended, was stopped by the hoster (seconds). */
    public const GRACE = 90;

    /** Where the next call starts among the tasks that take turns. */
    public const NEXT_KEY = 'cron_next';

    /** In the call itself, a task after the first starts only while less than this share of memory_limit is used. */
    public const MEMORY_SHARE = 0.5;

    /** The lock of the probe that runs (one at a time). */
    public const PROBE_LOCK = 'kasmin-cron-probe';

    /** Prefix of the mark of a call that runs (removed at its end). */
    public const RUN_PREFIX = 'cron_run:';

    /** Whether PHP may start processes (tests: as at a hoster that switched proc_open() off); null: ask PHP. */
    public static ?bool $procOpen = null;

    /** A call gives a sign of life this often while it works (seconds). */
    public const ALIVE_EVERY = 10;

    /** What Kasmin knows about the PHP for the command line. */
    public const PHP_KEY = 'cron_php';

    /** The PHP for the command line is checked again after this long (seconds), or when its path or the PHP of the call changes. */
    public const PHP_CHECK_EVERY = 86400;

    /** A PHP for the command line that did not answer at all is asked again after this long (seconds). */
    public const PHP_RECHECK_SILENT = 3600;

    /**
     * Tests: instead of starting the PHP for the command line, what it answers to the check ("<sapi> <major>.<minor>"), null as
     * if it could not be started.
     *
     * @var (Closure(string): ?string)|null
     */
    public static ?Closure $phpAnswer = null;

    /** @var list<CronTask> */
    private readonly array $tasks;

    private ?Carbon $started = null;

    private string $id = '';

    private ?Lock $probeLock = null;

    /** The brake of the web cron while this call runs through it, else null. */
    private ?WebCronBrake $brake = null;

    /** Whose call this is: through the web address (it has a brake), else from the command line. */
    private CronCaller $caller = CronCaller::CommandLine;

    /** The lock that says this call lives, where the file system allows one. */
    private ?RunLiveness $liveness = null;

    /** The last sign of life of this call (Unix time). */
    private int $aliveAt = 0;

    /** @param  list<CronTask>|null  $tasks  the tasks (tests); all of Kasmin by default */
    public function __construct(?array $tasks = null)
    {
        $this->tasks = $tasks ?? CronTasks::all();
    }

    /**
     * How the commands run: "processes" (each its own PHP command) or "in_process" (in the call itself). KASMIN_CRON_MODE =
     * in_process forces the second. The PHP that PHP finds for the command line must be the same version as
     * the PHP of the call and a PHP for the command line (not php-cgi) – at some hosters "php" is an old version or the CGI,
     * and every task failed with it; then the tasks run in the call itself and the system status warns (phpProblem()).
     */
    public static function mode(): string
    {
        $disabled = array_map(trim(...), explode(',', (string) ini_get('disable_functions')));
        $procOpen = self::$procOpen ?? (function_exists('proc_open') && ! in_array('proc_open', $disabled, true));
        if (config('kasmin.cron_mode') === 'in_process' || ! $procOpen) {
            // Not because of the PHP for the command line: an earlier check must not warn about it any more.
            DB::table('system_meta')->where('key', self::PHP_KEY)->delete();

            return 'in_process';
        }
        if (self::php() === null) {
            // A PHP_BINARY in .env that is no program (a typo in the fix the system status suggests) is named like a PHP that
            // does not answer; without one, the server simply has no PHP for the command line.
            $set = getenv('PHP_BINARY');
            is_string($set) && $set !== ''
                ? self::storePhpCheck($set, null)
                : DB::table('system_meta')->where('key', self::PHP_KEY)->delete();

            return 'in_process';
        }

        return self::checkPhp()['ok'] ? 'processes' : 'in_process';
    }

    /**
     * Checks the PHP for the command line once a day (and when its path or the PHP of the call changes): it answers with its
     * kind (PHP_SAPI) and version, and must be "cli" with the major and minor version of the PHP that runs the call.
     *
     * @return array{path: string, expected: string, sapi: ?string, version: ?string, ok: bool, at: int}
     */
    public static function checkPhp(): array
    {
        $path = (string) self::php();
        $expected = PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION;
        $known = self::phpCheck();
        // A PHP that did not answer is asked again after an hour: a server under load can miss the 15 s once, and the tasks
        // should not run in the call itself for a whole day because of it.
        $every = $known !== null && $known['sapi'] === null ? self::PHP_RECHECK_SILENT : self::PHP_CHECK_EVERY;
        if ($known !== null && $known['path'] === $path && $known['expected'] === $expected && $known['at'] > now()->getTimestamp() - $every) {
            return $known;
        }

        return self::storePhpCheck($path, self::$phpAnswer !== null ? (self::$phpAnswer)($path) : self::askPhp($path));
    }

    /**
     * Stores the answer of the PHP for the command line ("<sapi> <major>.<minor>", null: none) as the last check.
     *
     * @return array{path: string, expected: string, sapi: ?string, version: ?string, ok: bool, at: int}
     */
    private static function storePhpCheck(string $path, ?string $answer): array
    {
        $expected = PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION;
        $parts = $answer !== null && preg_match('/^([a-z0-9-]+) (\d+\.\d+)$/', trim($answer), $m) === 1 ? [$m[1], $m[2]] : [null, null];
        $check = ['path' => $path, 'expected' => $expected, 'sapi' => $parts[0], 'version' => $parts[1],
            'ok' => $parts[0] === 'cli' && $parts[1] === $expected, 'at' => now()->getTimestamp()];
        DB::table('system_meta')->updateOrInsert(['key' => self::PHP_KEY], ['value' => (string) json_encode($check), 'updated_at' => now(), 'created_at' => now()]);

        return $check;
    }

    /**
     * The last check of the PHP for the command line, or null.
     *
     * @return array{path: string, expected: string, sapi: ?string, version: ?string, ok: bool, at: int}|null
     */
    public static function phpCheck(): ?array
    {
        $value = DB::table('system_meta')->where('key', self::PHP_KEY)->value('value');
        $check = is_string($value) ? json_decode($value, true) : null;
        if (! is_array($check) || ! isset($check['path'], $check['expected'], $check['at'])) {
            return null;
        }

        return ['path' => (string) $check['path'], 'expected' => (string) $check['expected'], 'sapi' => isset($check['sapi']) ? (string) $check['sapi'] : null,
            'version' => isset($check['version']) ? (string) $check['version'] : null, 'ok' => (bool) ($check['ok'] ?? false), 'at' => (int) $check['at']];
    }

    /**
     * The problem with the PHP for the command line that made the last call run its tasks in the call itself, or null.
     *
     * @return array{path: string, expected: string, sapi: ?string, version: ?string, ok: bool, at: int}|null
     */
    public static function phpProblem(): ?array
    {
        $check = self::phpCheck();

        return $check !== null && ! $check['ok'] && (CronBudget::state()['mode'] ?? null) === 'in_process' ? $check : null;
    }

    /**
     * Asks the PHP for the command line for its kind and version ("<sapi> <major>.<minor>"), null when it cannot be started or
     * does not answer. php-cgi knows no "-r" (it prints its usage and fails): then "-v" tells what it is
     * ("PHP 7.4.33 (cgi-fcgi) (built: …)"), so the system status can say "php-cgi" instead of "does not answer".
     */
    private static function askPhp(string $path): ?string
    {
        try {
            $process = new Process([$path, '-r', 'echo PHP_SAPI, " ", PHP_MAJOR_VERSION, ".", PHP_MINOR_VERSION;'], base_path(), null, null, 15.0);
            $process->run();
            if ($process->isSuccessful() && preg_match('/^[a-z0-9-]+ \d+\.\d+$/', trim($process->getOutput())) === 1) {
                return trim($process->getOutput());
            }
            $process = new Process([$path, '-v'], base_path(), null, null, 15.0);
            $process->run();

            // a PHP for the command line that cannot run code does not count as one that answered
            return preg_match('/^PHP (\d+\.\d+)\.\S* \(([a-z0-9-]+)\)/m', $process->getOutput(), $m) === 1 && $m[2] !== 'cli' ? $m[2].' '.$m[1] : null;
        } catch (Throwable) {
            return null; // cannot be started, or did not answer in time
        }
    }

    /** Now, as Unix time with milliseconds (the clock of Laravel, so that tests can move it). */
    private static function clock(): float
    {
        return now()->getTimestampMs() / 1000;
    }

    /** The PHP for the command line, for the commands of the tasks; null if there is none to find. */
    public static function php(): ?string
    {
        $php = (new PhpExecutableFinder)->find(false);

        return is_string($php) && $php !== '' ? $php : null;
    }

    /**
     * Runs one call. $probeNow false: a measurement that is due is left to the caller (the web cron answers first and measures
     * after the answer, see HookController); the answer says so in "probe". $maxSeconds: the budget of this call at most (a
     * call through Cloudflare; source "proxy"). $brake: what let a call through the web address start (renewed while the call
     * works, released at its end).
     *
     * @return array{mode: string, budget: int, source: string, ran: list<string>, failed: list<string>, deferred: list<string>, probe: bool}
     */
    public function run(bool $probeNow = true, ?int $maxSeconds = null, ?WebCronBrake $brake = null): array
    {
        $this->brake = $brake;
        $caller = $this->caller = $brake !== null ? CronCaller::Web : CronCaller::CommandLine;
        $started = $this->started = now();
        $this->id = Str::random(12);
        $caller->seen(); // first: the web address stands back from now on
        $mode = self::mode();
        SystemStatus::heartbeat();
        CronBudget::recordCall($started, $caller);
        CronBudget::readStoppedProbe();
        $this->noticeStoppedCalls();
        $timeLimit = function_exists('set_time_limit') && ! in_array('set_time_limit', array_map(trim(...), explode(',', (string) ini_get('disable_functions'))), true);
        CronBudget::update(['max_execution_time' => (int) ini_get('max_execution_time'), 'time_limit' => $timeLimit, 'mode' => $mode], $caller);
        CronBudget::noteBudget(caller: $caller);
        $budget = CronBudget::current(caller: $caller);
        // A call through Cloudflare must answer within its 100 seconds (HookController); the measurement is not changed.
        if ($maxSeconds !== null && $budget['seconds'] > $maxSeconds) {
            $budget = ['seconds' => $maxSeconds, 'source' => 'proxy'];
        }
        if ($timeLimit) {
            @set_time_limit(CronBudget::cap($caller) + self::GRACE); // PHP's own limit never ends the call before the hoster does
        }
        $deadline = $started->getTimestampMs() / 1000 + $budget['seconds'];
        $this->liveness = RunLiveness::hold($this->id);
        $this->mark(['started' => $started->getTimestamp(), 'budget' => $budget['seconds'], 'probe' => false]);
        $this->brake?->hold($budget['seconds'] + WebCronBrake::MARGIN, $this->liveness !== null ? $this->id : null);
        TimeBudget::$heartbeat = fn () => $this->alive();

        $result = ['mode' => $mode, 'budget' => $budget['seconds'], 'source' => $budget['source'], 'ran' => [], 'failed' => [], 'deferred' => [], 'probe' => false];
        $reserve = min(self::RESERVE, $budget['seconds'] / 5);
        $stop = false;
        $worked = false; // a task after the first ones ran in this call
        $pending = null; // whether an upgrade of the database is pending (asked once, after the first tasks)
        foreach ($this->ordered() as $task) {
            // While the files of a new version wait for their upgrade, only the release check and the automatic
            // update run. The other tasks would write with the new code into the database of the old version (times in UTC
            // into rows the UTC migration then moves once more; and on columns the migrations have not made yet).
            if (! $task->first && ! $stop) {
                $pending ??= app(SchemaGuard::class)->status(fresh: true) === SchemaStatus::UpgradeRequired;
                $stop = $pending;
            }
            if ($stop || $deadline - self::clock() < $reserve || ($worked && ! $task->first && $mode === 'in_process' && self::memoryLow())) {
                $result['deferred'][] = $task->name;

                continue;
            }
            $outcome = $this->runTask($task, $mode, $deadline);
            if ($outcome === null) {
                continue; // not due, or still running in another call
            }
            $worked = $worked || ! $task->first;
            $result[$outcome[0] ? 'ran' : 'failed'][] = $task->name;
            // The automatic update replaced the files: the other tasks run with the new code, in the next call.
            $stop = $task->name === 'kasmin-auto-update' && in_array($outcome[1], ['installed', 'upgrade pending'], true);
        }
        $this->remember($result['deferred']);

        // The daily measurement needs a quiet call (nothing waits that the probe would hold up), not one in which every task
        // ran: with a budget too small for all of them, it would never come again. Never in a call that
        // installed an update (its code is the old one), and only one at a time.
        $result['probe'] = ! $stop && CronBudget::measureNow(self::quiet(), $caller) && $this->claimProbe();
        if (! $result['probe']) {
            $this->finish();
        } elseif ($probeNow) {
            $this->probe();
        }

        return $result;
    }

    /** The measurement at the end of a call (see CronBudget::probe()); the mark of the call says that it waits on purpose. */
    public function probe(): void
    {
        $started = $this->started;
        if ($started === null) {
            return;
        }
        $this->mark(['started' => $started->getTimestamp(), 'budget' => CronBudget::cap($this->caller), 'probe' => true]);
        TimeBudget::$heartbeat = null; // the probe has a mark of its own kind
        try {
            $brake = $this->brake;
            $brake?->hold(WebCronBrake::PROBE_LEASE);
            CronBudget::probe($started, function () use ($brake): void {
                $brake?->hold(WebCronBrake::PROBE_LEASE);
                $this->alive();
            }, $this->caller);
        } finally {
            $this->finish();
            $this->probeLock?->release();
            $this->probeLock = null;
        }
    }

    /**
     * One probe at a time: until a probe has stored its result, the request for it stays and the day
     * has no measurement yet – every call that overlaps it (a second cron service, a cron service that asks again after its
     * own timeout, many calls with the token) would start one more and hold one more PHP process for minutes. The lock ends
     * by itself after the longest a probe can take, if the hoster stopped it.
     */
    private function claimProbe(): bool
    {
        $lock = Cache::lock(self::PROBE_LOCK, CronBudget::cap($this->caller) + self::GRACE);
        if (! $lock->get()) {
            return false;
        }
        $this->probeLock = $lock;

        return true;
    }

    /** Whether nothing waits: no mails to send, no import, letters PDF or numbers in blocks (the daily measurement waits for it). */
    public static function quiet(): bool
    {
        return ! DB::table('outgoing_mails')->where('status', 'queued')->where(fn ($q) => $q->whereNull('send_after')->orWhere('send_after', '<=', now()))->exists()
            && ! ImportBatch::query()->where('status', PeopleImporter::RUNNING)->exists()
            && ! PrintJob::query()->where('status', PrintJobs::RUNNING)->exists()
            && ! DB::table('person_fields')->whereNotNull('numbers_pending')->exists();
    }

    /**
     * The tasks in the order of this call: the first ones, then the others starting with the one the call before could not
     * start any more.
     *
     * @return list<CronTask>
     */
    private function ordered(): array
    {
        $first = array_values(array_filter($this->tasks, fn (CronTask $t) => $t->first));
        $others = array_values(array_filter($this->tasks, fn (CronTask $t) => ! $t->first));
        $next = DB::table('system_meta')->where('key', self::NEXT_KEY)->value('value');
        $at = array_search($next, array_map(fn (CronTask $t) => $t->name, $others), true);
        if (is_int($at)) {
            $others = [...array_slice($others, $at), ...array_slice($others, 0, $at)];
        }

        return [...$first, ...$others];
    }

    /** @param  list<string>  $deferred */
    private function remember(array $deferred): void
    {
        $first = array_map(fn (CronTask $t) => $t->name, array_filter($this->tasks, fn (CronTask $t) => $t->first));
        $others = array_values(array_diff($deferred, $first));
        if ($others === []) {
            DB::table('system_meta')->where('key', self::NEXT_KEY)->delete();
        } else {
            DB::table('system_meta')->updateOrInsert(['key' => self::NEXT_KEY], ['value' => $others[0], 'updated_at' => now(), 'created_at' => now()]);
        }
    }

    /**
     * Runs a task if it is due and not running elsewhere: whether it worked and what a function returned; null when it did not
     * run.
     *
     * @return array{0: bool, 1: mixed}|null
     */
    private function runTask(CronTask $task, string $mode, float $deadline): ?array
    {
        $lock = $task->lockMinutes > 0 ? Cache::lock('kasmin-cron:'.$task->name, $task->lockMinutes * 60) : null;
        if ($lock !== null && ! $lock->get()) {
            return null;
        }
        $level = DB::transactionLevel();
        $noted = false;
        // Many tasks run in one process: none works with what the one before has read about rights and settings.
        RequestMemo::end();
        try {
            if ($task->due !== null && ! ($task->due)()) {
                return null;
            }
            // Whose lock it is, so that a later call can free it when this one is gone.
            if ($lock !== null) {
                $this->note(['lock' => ['task' => $task->name, 'owner' => $lock->owner()]]);
                $noted = true;
            }
            if ($task->run !== null) {
                return [true, TimeBudget::until($deadline, $task->run)];
            }
            if ($mode === 'processes') {
                $process = new Process([(string) self::php(), base_path('artisan'), $task->name, '--no-interaction'], base_path(),
                    [TimeBudget::DEADLINE_ENV => sprintf('%.3f', $deadline)], null, max(60.0, $deadline - self::clock() + 120));
                $process->disableOutput();
                $process->start();
                // A task that takes longer than the budget is no stop of the hoster – the call says it lives.
                while ($process->isRunning()) {
                    $process->checkTimeout();
                    Sleep::usleep(200_000);
                    $this->alive();
                }

                return [$process->isSuccessful(), $process->getExitCode()];
            }
            $code = TimeBudget::until($deadline, fn () => Artisan::call($task->name));
            $this->alive();

            return [$code === 0, $code];
        } catch (Throwable $e) {
            report($e);

            return [false, null];
        } finally {
            // A task in this process that failed inside a transaction of its own must not leave it open: every later task of
            // the call would write into it, and all of that would be lost at the end of the call.
            try {
                while (DB::transactionLevel() > $level) {
                    DB::rollBack();
                }
            } catch (Throwable $e) {
                report($e); // the connection was lost: Laravel then counts no transaction any more
            }
            $lock?->release();
            if ($noted) {
                $this->note(['lock' => null]);
            }
        }
    }

    /**
     * Whether the memory of this process is half used (only when the tasks run in the call itself, 128 MB at a hoster): the
     * tasks after the first then wait for the next call, which starts with them in fresh memory – rather than one of them
     * running out of memory and stopping the whole call.
     */
    public static function memoryLow(): bool
    {
        $limit = Requirements::memoryLimitMb();
        if ($limit === null) {
            return false;
        }
        gc_collect_cycles(); // what the tasks before left behind in cycles is not in use any more

        return memory_get_usage() > $limit * 1048576 * self::MEMORY_SHARE;
    }

    /**
     * Calls before that ended without finishing: the hoster stopped them (or PHP, or the memory). A stopped probe is a
     * measurement (read by CronBudget::readStoppedProbe()); any other asks for a new measurement of its kind of call, unless
     * the last one is younger than an hour. Only a real stop counts. Where the lock of a call says whether it lives
     * (RunLiveness), that decides, at once – and the lock of the task it was working on is freed, which would else stay for
     * up to a day. Elsewhere a call is stopped when its budget has ended and it gave no sign of life for GRACE seconds; one
     * that is still busy with a long task notes the time every ALIVE_EVERY seconds (between the blocks of a task in the
     * call itself, every few seconds while a task runs as its own command) – a single long step can be silent longer, so
     * its lock is left alone.
     */
    private function noticeStoppedCalls(): void
    {
        $now = now()->getTimestamp();
        foreach (DB::table('system_meta')->where('key', 'like', self::RUN_PREFIX.'%')->get(['key', 'value']) as $row) {
            $run = json_decode((string) $row->value, true);
            $run = is_array($run) ? $run : [];
            $key = is_string($row->key) ? $row->key : '';
            $id = substr($key, strlen(self::RUN_PREFIX));
            $host = is_string($run['host'] ?? null) ? $run['host'] : '';
            $alive = ($run['flock'] ?? false) === true ? RunLiveness::alive($id, $host) : null;
            $recent = max((int) ($run['started'] ?? 0) + (int) ($run['budget'] ?? 0), (int) ($run['alive'] ?? 0)) + self::GRACE > $now;
            // Its lock is held: alive, however long it has been silent. Nothing known: the times decide.
            if ($alive === true || ($alive === null && $recent)) {
                continue;
            }
            $dead = $alive === false;
            if ($dead) {
                $this->free($run);
            }
            DB::table('system_meta')->where('key', $key)->delete();
            RunLiveness::forget($id);
            $caller = CronCaller::tryFrom(is_string($run['caller'] ?? null) ? $run['caller'] : '');
            if ($caller === null) {
                continue; // a mark of a version before: nothing of it is measured any more
            }
            $state = CronBudget::state($caller);
            $last = isset($state['measured_at']) ? Carbon::parse((string) $state['measured_at'])->getTimestamp() : 0;
            if (! ($run['probe'] ?? false) && $last < $now - CronBudget::REMEASURE_AFTER) {
                CronBudget::update(['request' => 'stopped', 'requested_by' => null], $caller);
            }
        }
    }

    /**
     * Frees the lock of the task a dead call was working on – only that very lock: one that ran out and was taken again has
     * another owner.
     *
     * @param  array<mixed>  $run
     */
    private function free(array $run): void
    {
        $lock = $run['lock'] ?? null;
        if (! is_array($lock) || ! is_string($lock['task'] ?? null) || ! is_string($lock['owner'] ?? null)) {
            return;
        }
        try {
            Cache::restoreLock('kasmin-cron:'.$lock['task'], $lock['owner'])->release();
        } catch (Throwable $e) {
            report($e); // the lock ends by itself
        }
    }

    /** @param  array<string, mixed>  $run */
    private function mark(array $run): void
    {
        $this->aliveAt = now()->getTimestamp();
        $run += ['alive' => $this->aliveAt, 'caller' => $this->caller->value, 'flock' => $this->liveness !== null, 'host' => RunLiveness::host()];
        DB::table('system_meta')->updateOrInsert(['key' => self::RUN_PREFIX.$this->id], ['value' => (string) json_encode($run), 'updated_at' => now(), 'created_at' => now()]);
    }

    /** Notes a sign of life in the mark of this call – at most every ALIVE_EVERY seconds. */
    public function alive(): void
    {
        $now = now()->getTimestamp();
        if ($this->id === '' || $now - $this->aliveAt < self::ALIVE_EVERY) {
            return;
        }
        $this->aliveAt = $now;
        $this->brake?->extend(WebCronBrake::RENEW);
        try {
            if ($this->caller === CronCaller::CommandLine) {
                $this->caller->seen(); // a long run of the command line is still one
            }
        } catch (Throwable) {
            // a sign of life is not worth stopping a task for
        }
        $this->note(['alive' => $now]);
    }

    /** @param  array<string, mixed>  $changes  written into the mark of this call, if it has one */
    private function note(array $changes): void
    {
        try {
            $value = DB::table('system_meta')->where('key', self::RUN_PREFIX.$this->id)->value('value');
            $run = is_string($value) ? json_decode($value, true) : null;
            if (is_array($run)) {
                DB::table('system_meta')->where('key', self::RUN_PREFIX.$this->id)->update(['value' => (string) json_encode($changes + $run), 'updated_at' => now()]);
            }
        } catch (Throwable) {
            // nor is the mark
        }
    }

    private function finish(): void
    {
        TimeBudget::$heartbeat = null;
        DB::table('system_meta')->where('key', self::RUN_PREFIX.$this->id)->delete();
        $this->brake?->release();
        $this->brake = null;
        $this->liveness?->release();
        $this->liveness = null;
    }
}
