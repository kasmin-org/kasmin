<?php

namespace App\Support\Install;

use App\Models\Person;
use Closure;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * N10 (22): the web installer creates the database in stages, like the set-up script downloads the package in step 3: each
 * request runs the migrations for a few seconds (BUDGET; at least one), the page shows "Setting up the database 57/153", then one
 * request creates the content (settings, roles, standard content, the first person with administration rights, the mail server –
 * in one transaction). Before, one request did everything and took minutes on shared hosting; Cloudflare and many proxies stop
 * a request after 100 seconds.
 *
 * Resumable: the answers of the wizard are kept in a file (storage/app/private, the password of the mail server encrypted as in
 * the session), the migrations table says how far it got – a reload, another browser (with the token) or a request that was
 * stopped go on where it ended. While the file exists the database counts as not installed (SchemaGuard), so the installer stays
 * open and the session stays in files. Only one stage at a time: a lock file; a second request is answered "busy".
 */
final class StagedInstallation
{
    /** Seconds of migrations per request: no new migration starts after them (one may take longer on a slow database). */
    public const float BUDGET = 6.0;

    /** Tests: fewer seconds per stage (0: one migration per request). */
    public static ?float $budget = null;

    /** Tests: another file for the state. */
    public static ?string $path = null;

    public function __construct(private readonly Installer $installer, private readonly Migrator $migrator) {}

    public static function file(): string
    {
        return self::$path ?? storage_path('app/private/install-running.json');
    }

    /** Whether an installation in stages has begun and not ended. */
    public static function running(): bool
    {
        return is_file(self::file());
    }

    /**
     * Begins: the answers of the wizard (InstallController) are kept for the stages.
     *
     * @param  array<string, mixed>  $data
     */
    public static function begin(array $data): void
    {
        self::write(['started_at' => time(), 'data' => $data, 'after' => AfterMigrations::export()]);
    }

    /** @return array<string, mixed> the answers of the wizard given to begin() */
    public static function data(): array
    {
        $data = self::read()['data'] ?? [];

        return is_array($data) ? self::keyed($data) : [];
    }

    /** Ends without installing (tests, or a state that cannot be used). */
    public static function forget(): void
    {
        @unlink(self::file());
    }

    /**
     * One stage. "migrate": migrations ran, more are left; "content": the migrations are done, the next request creates the
     * content; "done": installed ($person is the first administrator); "busy": another request is running a stage.
     *
     * @param  Closure(): InstallationRequest  $request  the answers, for the last stage
     * @return array{phase: string, done: int, total: int, person?: Person}
     */
    public function step(Closure $request, ?float $budget = null): array
    {
        $budget ??= self::$budget ?? self::BUDGET;
        if (! self::running()) {
            throw new RuntimeException('No installation is running.');
        }
        @mkdir(dirname(self::file()), 0700, true);
        $lock = fopen(self::file().'.lock', 'c');
        if ($lock === false) {
            throw new RuntimeException('The lock file of the installation cannot be written: '.self::file().'.lock');
        }
        try {
            if (! flock($lock, LOCK_EX | LOCK_NB)) {
                return ['phase' => 'busy'] + $this->progress();
            }
            if (! self::stillRunning()) { // the request before finished it while this one waited
                return ['phase' => 'done'] + $this->progress();
            }
            if (PHP_SAPI !== 'cli' && function_exists('set_time_limit')) {
                @set_time_limit(120); // where the hoster allows it; a stage takes some seconds only (never in a long CLI process)
            }
            [$pending, $total] = $this->pending();
            if ($pending !== []) {
                $this->migrateFor($pending, $budget);
                $left = count($this->pending()[0]);

                return ['phase' => $left === 0 ? 'content' : 'migrate', 'done' => $total - $left, 'total' => $total];
            }
            $person = $this->content($request());

            return ['phase' => 'done', 'done' => $total, 'total' => $total, 'person' => $person];
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** Whether the file is still there – asked again after the wait for the lock (another request may have ended it). */
    private static function stillRunning(): bool
    {
        clearstatcache(true, self::file());

        return is_file(self::file());
    }

    /** @return array{done: int, total: int} */
    public function progress(): array
    {
        [$pending, $total] = $this->pending();

        return ['done' => $total - count($pending), 'total' => $total];
    }

    /** @return array{0: list<string>, 1: int} the files of the migrations that have not run, and the number of all */
    private function pending(): array
    {
        $files = $this->migrator->getMigrationFiles(array_merge([database_path('migrations')], $this->migrator->paths()));
        $repository = $this->migrator->getRepository();
        $ran = $repository->repositoryExists() ? $repository->getRan() : [];
        $pending = array_values(array_filter($files, fn (string $file) => ! in_array($this->migrator->getMigrationName($file), $ran, true)));

        return [$pending, count($files)];
    }

    /**
     * Runs migrations one by one until the budget is used (at least one). What they request for after all migrations is kept
     * in the file (AfterMigrations).
     *
     * @param  list<string>  $pending
     */
    private function migrateFor(array $pending, float $budget): void
    {
        $start = microtime(true);
        $state = self::read();
        AfterMigrations::reset();
        AfterMigrations::import(is_array($state['after'] ?? null) ? self::keyed($state['after']) : []);
        AfterMigrations::$hold = true;
        try {
            $repository = $this->migrator->getRepository();
            if (! $repository->repositoryExists()) {
                $repository->createRepository();
            }
            foreach ($pending as $file) {
                $this->migrator->requireFiles([$file]);
                $this->migrator->runPending([$file]);
                if (microtime(true) - $start >= $budget) {
                    break;
                }
            }
        } finally {
            AfterMigrations::$hold = false;
            $state['after'] = AfterMigrations::export();
            AfterMigrations::reset();
            self::write($state);
        }
    }

    /** The last stage: what was requested after the migrations, then the content – in one transaction; the file goes. */
    private function content(InstallationRequest $request): Person
    {
        $state = self::read();
        $person = DB::transaction(function () use ($state, $request): Person {
            AfterMigrations::reset();
            AfterMigrations::import(is_array($state['after'] ?? null) ? self::keyed($state['after']) : []);
            AfterMigrations::run();

            return $this->installer->setUp($request->organisation, $request->locale, $request->defaults, $request->adminName, $request->adminEmail,
                $request->template, $request->accounting, $request->mail);
        });
        $this->installer->conclude($request);
        self::forget();

        return $person;
    }

    /** @return array<string, mixed> */
    private static function read(): array
    {
        try {
            $state = json_decode((string) @file_get_contents(self::file()), true, 32, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return [];
        }

        return is_array($state) ? self::keyed($state) : [];
    }

    /** @param  array<string, mixed>  $state */
    private static function write(array $state): void
    {
        @mkdir(dirname(self::file()), 0700, true);
        if (@file_put_contents(self::file(), json_encode($state, JSON_THROW_ON_ERROR), LOCK_EX) === false) {
            throw new RuntimeException('The state of the installation cannot be written: '.self::file());
        }
        @chmod(self::file(), 0600);
    }

    /**
     * @param  array<mixed>  $array
     * @return array<string, mixed>
     */
    private static function keyed(array $array): array
    {
        $result = [];
        foreach ($array as $key => $value) {
            $result[(string) $key] = $value;
        }

        return $result;
    }
}
