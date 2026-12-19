<?php

namespace App\Support\System;

use App\Support\Audit\Audit;
use App\Support\Backup\DatabaseBackup;
use App\Support\Install\Requirements;
use App\Support\LocalTime;
use App\Support\Schema\SchemaGuard;
use FilesystemIterator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use Throwable;
use ZipArchive;

/**
 * Self-update for installations on plain web hosting (UP01). Not available in Docker (UP02).
 *
 * 1. precheck(): requirements of the target version (PHP, extensions, functions, writable directories, disk space)
 * 2. run(): download with SHA-256 check and – once a public key is configured (package 10) – the signature, database and
 *    code backup, replace the files (rollback on error), empty OPcache. N2 (3): download, check and unpacking are the stages of
 *    the set-up script (ks_job_step() in installer/kasmin-setup.php, one implementation): run() does them one after the other;
 *    the update page does one stage per request with a progress bar (begin(), advance(), install()) and goes on after a
 *    stopped request or a closed browser where it stopped (the state in storage/app/updates/job.json).
 * 3. finish(): runs in a new request with the new code – OPcache emptied once more, database migrations
 *    via kasmin:upgrade
 */
class Updater
{
    /** Directories and files that are replaced by an update; everything else (.env, storage) stays. */
    private const array REPLACE = ['app', 'bootstrap/app.php', 'bootstrap/providers.php', 'config', 'database', 'installer', 'lang', 'public', 'resources', 'routes', 'vendor', 'artisan', 'composer.json', 'composer.lock', 'requirements.json', 'VERSION', 'CHANGELOG.md', 'LICENSE', 'README.md'];

    public const MIN_FREE_BYTES = 400 * 1024 * 1024;

    /** The lock that lets only one update run at a time (review after 0.63), and how long it holds at most (seconds). */
    public const LOCK = 'kasmin.update';

    private const int LOCK_SECONDS = 900;

    /** @var list<string> what finish() changed (0.47.1: .env; package 07: the data, by the migrations), for the page that ends the update */
    public array $report = [];

    public function __construct(private readonly Releases $releases) {}

    public function available(): bool
    {
        return ! SystemStatus::runsInDocker();
    }

    /**
     * What the release needs and whether this server has it. "problem" explains what the list of checks cannot: the database server
     * is too old ("reason" database), or another version has to be installed first (minimum_from).
     *
     * @return array{release: ?array<string, mixed>, checks: list<array{label: string, ok: bool}>, passes: bool, problem: ?string, reason: 'database'|'minimum_from'|null}
     */
    public function precheck(?string $version = null): array
    {
        $release = $version === null ? $this->releases->latest() : $this->releases->find($version);
        $target = $this->targetRequirements($release);
        $checks = [];
        $checks[] = ['label' => 'PHP '.PHP_VERSION.' >= '.$target['php'], 'ok' => version_compare(PHP_VERSION, $target['php'], '>=')];
        foreach ($target['extensions'] as $ext) {
            $checks[] = ['label' => (string) __('system.requirements.extension', ['name' => $ext]), 'ok' => extension_loaded($ext)];
        }
        foreach (['ZipArchive' => class_exists(ZipArchive::class), 'hash_file' => function_exists('hash_file'), 'set_time_limit' => function_exists('set_time_limit')] as $name => $ok) {
            $checks[] = ['label' => (string) __('system.requirements.function', ['name' => $name]), 'ok' => $ok];
        }
        foreach (self::REPLACE as $path) {
            $full = base_path($path);
            $checks[] = ['label' => (string) __('system.requirements.writable', ['path' => $path]), 'ok' => is_writable(file_exists($full) ? $full : dirname($full))];
        }
        $free = @disk_free_space(base_path());
        $checks[] = ['label' => (string) __('system.requirements.disk'), 'ok' => $free === false || $free >= self::MIN_FREE_BYTES];
        // N11 (F30): the oldest version the release can be installed over.
        $problem = $reason = null;
        $own = self::versionToUpdate();
        if ($target['minimum_from'] !== null) {
            $checks[] = ['label' => 'Kasmin '.$own.' >= '.$target['minimum_from'], 'ok' => $ok = version_compare($own, $target['minimum_from'], '>=')];
            if (! $ok) {
                $reason = 'minimum_from';
                $problem = (string) __('system.update.minimum_from', ['release' => $release['version'] ?? '', 'minimum' => $target['minimum_from'], 'version' => $own]);
            }
        }
        // 0.46.2: the database server the target version needs (requirements.json of newer releases names it; without it at
        // least what this version needs – a newer one never needs less). 0.47.1: a message to forward to the hoster.
        $server = app(DatabaseServer::class)->detect();
        if ($server !== null) {
            $minimum = $target['database'][strtolower($server['kind'])] ?? DatabaseServer::minimum($server['kind']);
            $ok = version_compare($server['version'], $minimum, '>=');
            $checks[] = ['label' => $server['kind'].' '.$server['version'].' >= '.$minimum, 'ok' => $ok];
            if (! $ok) {
                $reason = 'database';
                $problem = DatabaseServer::tooOldMessage($server, $target['database']);
            }
        }
        $checks[] = ['label' => (string) __('system.requirements.no_docker'), 'ok' => $this->available()];
        // A package and its checksum, both files of this release of the Kasmin repository (after 0.46.2).
        $checks[] = ['label' => (string) __('system.requirements.package'), 'ok' => $release !== null && Releases::isDownload((string) ($release['zip'] ?? ''), $release['tag'])
            && Releases::isDownload((string) ($release['sha256'] ?? ''), $release['tag'])];
        // Package 10: once Kasmin has a public key, a package is only installed with its signature, verified with ext-sodium.
        if (ReleaseSignature::required()) {
            $checks[] = ['label' => (string) __('system.requirements.signature'), 'ok' => $release !== null && Releases::isDownload($release['minisig'] ?? '', $release['tag'])];
            $checks[] = ['label' => (string) __('system.requirements.sodium'), 'ok' => ReleaseSignature::sodiumAvailable()];
        }

        return ['release' => $release, 'checks' => $checks, 'passes' => collect($checks)->every(fn ($c) => $c['ok']), 'problem' => $problem, 'reason' => $reason];
    }

    /**
     * The version of this installation as "minimum_from" of a release counts it: at least BASELINE – this code has its migrations, also
     * in a development build that still carries the number of the release before.
     */
    private static function versionToUpdate(): string
    {
        $version = (string) preg_replace('/[-+].*$/', '', config()->string('kasmin.version'));

        return version_compare($version, SchemaGuard::BASELINE, '<') ? SchemaGuard::BASELINE : $version;
    }

    /**
     * Downloads, verifies and installs the files of a release – the latest one, or the version that was chosen (any
     * newer one; versions in between need not be installed first). Returns the URL that finishes the update (database
     * migrations) in a new request.
     */
    public function run(?string $version = null): string
    {
        @set_time_limit(600);
        Requirements::moreMemory(); // where the server allows it; the update also fits into 128 MB
        $release = $this->checked($version);
        // Review after 0.63: one update at a time. Two runs (the automatic update, the hook of a pipeline that retries after a
        // timeout, a click on the update page) would replace the files at the same time – and, while both used the same file
        // for the package, the second download overwrote the package the first run had already verified (checksum and
        // signature), before the first one unpacked it. Each run now has a folder of its own as well.
        $lock = Cache::lock(self::LOCK, self::LOCK_SECONDS);
        if ($lock->get() !== true) {
            throw new RuntimeException((string) __('system.update.running'));
        }
        try {
            $this->begin($release, locked: true);
            while ($this->advance(locked: true)['phase'] !== 'unpacked') {
                // one stage after the other in this request (the automatic update, the hook of a pipeline)
            }

            return $this->install(locked: true);
        } finally {
            $this->forgetJob();
            $lock->release();
        }
    }

    /**
     * The release of $version (the latest one without) when the server can run it and it is newer than this version; otherwise
     * the message why not.
     *
     * @return array<string, mixed>
     */
    public function checked(?string $version = null): array
    {
        $pre = $this->precheck($version);
        if (! $pre['passes'] || $pre['release'] === null) {
            // The automatic update mails this text, the hook answers with it: an old database server says why and who solves it.
            throw new RuntimeException($pre['problem'] ?? (string) __('system.update.precheck_failed'));
        }
        $release = $pre['release'];
        if (! version_compare((string) $release['version'], (string) preg_replace('/[-+].*$/', '', (string) config('kasmin.version')), '>')) {
            throw new RuntimeException((string) __('system.update.up_to_date')); // Kasmin only goes forward
        }

        return $release;
    }

    /**
     * N2 (3): starts the stages of an update to $release (a release of precheck()): a working folder of its own, the state in
     * storage/app/updates/job.json. A job of before is dropped. Review of N2: not while another update runs (the automatic
     * update, the hook, a second page) – its folder and its state would be deleted under it.
     *
     * @param  array<string, mixed>  $release
     */
    public function begin(array $release, bool $locked = false): void
    {
        $lock = $locked ? null : Cache::lock(self::LOCK, 60);
        if ($lock !== null && $lock->get() !== true) {
            throw new RuntimeException((string) __('system.update.running'));
        }
        try {
            $this->start($release);
        } finally {
            $lock?->release();
        }
    }

    /** @param  array<string, mixed>  $release */
    private function start(array $release): void
    {
        SetupFunctions::load();
        // Only from the releases of the Kasmin repository, over HTTPS (also every redirect) – as the set-up script (after 0.46.2).
        $minisig = is_string($release['minisig'] ?? null) ? $release['minisig'] : '';
        foreach ([self::text($release['zip'] ?? null), self::text($release['sha256'] ?? null), ...(ReleaseSignature::required() ? [$minisig] : [])] as $url) {
            if (! Releases::isDownload($url, self::text($release['tag'] ?? null))) {
                throw new RuntimeException((string) __('system.update.precheck_failed'));
            }
        }
        $this->forgetJob();
        $dir = storage_path('app/updates');
        File::ensureDirectoryExists($dir, 0700);
        // Review after 0.63: each run has a folder of its own, so that the file that was verified is the file that is unpacked.
        $job = \ks_job_new($dir.'/run-'.Str::random(16), ['zip' => self::text($release['zip'] ?? null), 'sha' => self::text($release['sha256'] ?? null), 'sig' => $minisig,
            'name' => 'kasmin-'.self::text($release['tag'] ?? null).'.zip', 'allow_unsigned' => false]);
        File::put(self::jobFile(), (string) json_encode($job + ['release' => $release], JSON_UNESCAPED_SLASHES));
    }

    /**
     * The update that was started and is not installed yet (N2: the update page offers to go on), or null.
     *
     * @return array<string, mixed>|null
     */
    public function job(): ?array
    {
        $job = is_file(self::jobFile()) ? json_decode((string) file_get_contents(self::jobFile()), true) : null;
        if (! is_array($job) || ! is_array($job['release'] ?? null)) {
            return null;
        }
        $typed = [];
        foreach ($job as $key => $value) {
            $typed[(string) $key] = $value;
        }

        return $typed;
    }

    /**
     * N2 (3): one stage of the started update – a piece of 5 MB of the download, the check of checksum and signature, or a block
     * of the unpacking. Returns the job with its phase (download, verify, extract, unpacked) and percent.
     *
     * @return array<string, mixed>
     */
    public function advance(bool $locked = false): array
    {
        SetupFunctions::load();
        $job = $this->job() ?? throw new RuntimeException((string) __('system.update.no_job'));
        $lock = $locked ? null : Cache::lock(self::LOCK, 60);
        if ($lock !== null && $lock->get() !== true) {
            return $job + ['percent' => \ks_job_percent($job), 'busy' => true];
        }
        try {
            @set_time_limit(120);
            /** @var array<string, mixed> $release */
            $release = $job['release'];
            $http = fn () => Http::timeout(60)->withOptions(Releases::HTTPS_ONLY)->withHeaders(['User-Agent' => 'kasmin']);
            $range = function (string $url, int $from, int $to) use ($http): array {
                $response = $http()->withHeaders(['Range' => 'bytes='.$from.'-'.$to])->get($url);
                $total = preg_match('#/(\d+)\s*$#', $response->header('Content-Range'), $m) === 1 ? (int) $m[1] : ($response->status() === 200 ? strlen($response->body()) : null);

                return [$response->status(), $response->body(), $total];
            };
            $verify = function (string $zip) use ($http, $release): void {
                $expected = strtolower((string) strtok(trim($http()->timeout(30)->get(self::text($release['sha256'] ?? null))->throw()->body()), " \t"));
                if (! hash_equals($expected, (string) hash_file('sha256', $zip))) {
                    @unlink($zip);
                    throw new RuntimeException((string) __('system.update.checksum'));
                }
                if (ReleaseSignature::required()) {
                    // The trusted comment names the file (kasmin-<tag>.zip, as the release workflow calls it): the signed package of
                    // another version is refused under this name.
                    $named = dirname($zip).'/kasmin-'.self::text($release['tag'] ?? null).'.zip';
                    rename($zip, $named);
                    try {
                        $this->verifySignature($named, self::text($release['minisig'] ?? null), $release['version'] ?? null);
                    } finally {
                        if (is_file($named)) {
                            rename($named, $zip);
                        }
                    }
                }
            };
            try {
                $job = \ks_job_step($job, $range, null, $verify);
            } catch (Throwable $e) {
                $this->forgetJob(); // a damaged download starts again
                throw $e instanceof RuntimeException ? $e : new RuntimeException($e->getMessage(), 0, $e);
            }
            File::put(self::jobFile(), (string) json_encode($job, JSON_UNESCAPED_SLASHES));

            return $job + ['percent' => \ks_job_percent($job)];
        } finally {
            $lock?->release();
        }
    }

    /**
     * How far a job is, 0–100.
     *
     * @param  array<string, mixed>  $job
     */
    public function percent(array $job): int
    {
        SetupFunctions::load();

        return \ks_job_percent($job);
    }

    /** The page drops a started update (review of N2: not while a stage of it runs). */
    public function discard(): void
    {
        $lock = Cache::lock(self::LOCK, 60);
        if ($lock->get() !== true) {
            throw new RuntimeException((string) __('system.update.running'));
        }
        try {
            $this->forgetJob();
        } finally {
            $lock->release();
        }
    }

    /** Drops a started update: its working folder and its state. */
    public function forgetJob(): void
    {
        $job = $this->job();
        if ($job !== null && str_starts_with(self::text($job['work'] ?? null), storage_path('app/updates/run-'))) {
            File::deleteDirectory(self::text($job['work']));
        }
        @unlink(self::jobFile());
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    private static function jobFile(): string
    {
        return storage_path('app/updates/job.json');
    }

    /**
     * N2 (3): installs the unpacked files of the started update (advance() reached "unpacked"): database and code backup, the
     * files swapped (rollback on error), OPcache emptied. Returns the URL that finishes the update (database migrations) in a
     * new request.
     */
    public function install(bool $locked = false): string
    {
        $job = $this->job();
        if ($job === null || $job['phase'] !== 'unpacked') {
            throw new RuntimeException((string) __('system.update.no_job'));
        }
        $lock = $locked ? null : Cache::lock(self::LOCK, self::LOCK_SECONDS);
        if ($lock !== null && $lock->get() !== true) {
            throw new RuntimeException((string) __('system.update.running'));
        }
        try {
            @set_time_limit(600);
            /** @var array<string, mixed> $release */
            $release = $job['release'];
            // Review of N2: a job can wait for days (a closed page, "Go on" later) – meanwhile this or a newer version may have
            // been installed. Kasmin only goes forward, also here.
            if (! version_compare(self::text($release['version'] ?? null), (string) preg_replace('/[-+].*$/', '', self::text(config('kasmin.version'))), '>')) {
                throw new RuntimeException((string) __('system.update.up_to_date'));
            }
            $dir = storage_path('app/updates');

            return $this->swap($release, $dir, self::text($job['work']).'/unpack');
        } finally {
            $this->forgetJob();
            $lock?->release();
        }
    }

    /**
     * Replaces the files with the unpacked ones of $release in $staging, with a backup of the database and the code before.
     *
     * @param  array<string, mixed>  $release
     */
    private function swap(array $release, string $dir, string $staging): string
    {
        app(DatabaseBackup::class)->create('before-update-'.$release['version']);
        $backup = $this->backupCode($dir.'/code-before-'.$release['version'].'-'.LocalTime::now()->format('YmdHis').'.zip');

        // While the files are swapped nobody gets a page built from half of the old and half of the new version.
        $maintenance = storage_path('framework/maintenance.php');
        @copy(resource_path('maintenance/updating.php'), $maintenance);
        try {
            foreach (self::REPLACE as $path) {
                if (! file_exists($staging.'/'.$path)) {
                    continue;
                }
                $target = base_path($path);
                if (is_dir($staging.'/'.$path)) {
                    $old = $target.'.old-'.Str::random(6);
                    if (is_dir($target)) {
                        rename($target, $old);
                    }
                    rename($staging.'/'.$path, $target);
                    File::deleteDirectory($old);
                } else {
                    copy($staging.'/'.$path, $target);
                }
            }
            // P02 (0.46.2): the .htaccess of the folder of Kasmin – written when it is missing, replaced only when Kasmin wrote it.
            WebProtection::replaceRoot($staging.'/.htaccess', base_path('.htaccess'));
            foreach (glob(base_path('bootstrap/cache/*.php')) ?: [] as $cached) {
                @unlink($cached);
            }
            // P06 (0.46.2): no compiled code of the old version keeps running next to the new files.
            Opcache::reset();
        } catch (Throwable $e) {
            $this->restoreCode($backup);
            throw new RuntimeException((string) __('system.update.rolled_back', ['error' => $e->getMessage()]));
        } finally {
            @unlink($maintenance);
            File::deleteDirectory($staging);
        }

        $token = Str::random(48);
        File::put(storage_path('framework/kasmin-update.json'), (string) json_encode(['token' => hash('sha256', $token), 'expires' => now()->addMinutes(30)->timestamp, 'version' => $release['version'], 'started' => now()->toIso8601String()]));

        return url('/system/update/finish?token='.$token);
    }

    /**
     * Package 10: the signature of the package, with one of the public keys of this version (ReleaseSignature). A signature
     * that does not verify leaves the installation as it is, is recorded in the audit log and named in the error.
     */
    private function verifySignature(string $zip, string $url, mixed $version): void
    {
        try {
            $text = Http::timeout(30)->withOptions(Releases::HTTPS_ONLY)->withHeaders(['User-Agent' => 'kasmin'])->get($url)->throw()->body();
            ReleaseSignature::verify($zip, $text, basename($zip));
        } catch (Throwable $e) {
            @unlink($zip);
            $reason = $e instanceof SignatureFailure ? $e->reason : 'download';
            Audit::record('system.update_signature_failed', null, null, ['version' => $version, 'reason' => $reason, 'key' => $e instanceof SignatureFailure ? $e->keyId : null], 'system');

            throw new RuntimeException((string) __('system.update.signature', ['reason' => $e instanceof SignatureFailure ? $e->getMessage() : (string) __('system.signature.failed.download')]));
        }
    }

    /** Second step in a new request: migrations with the new code. */
    public function finish(string $token): bool
    {
        $file = storage_path('framework/kasmin-update.json');
        $state = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (! is_array($state) || ! hash_equals((string) $state['token'], hash('sha256', $token)) || (int) $state['expires'] < time()) {
            return false;
        }
        @unlink($file);
        Opcache::reset(); // another PHP process may have compiled old files in the meantime (P06)
        UpdateHistory::selfUpdate(isset($state['started']) && is_string($state['started']) ? Carbon::parse($state['started']) : null); // N7 (238): kasmin:upgrade writes the entry

        $ok = Artisan::call('kasmin:upgrade', ['--no-backup' => true]) === 0;
        // Package 07: what the migrations changed in the data, on the page that ends the update and in the mail of the automatic one.
        $this->report = UpgradeReport::pulled();
        AutoUpdate::keepReport($this->report); // the page of this request is seen by nobody when the automatic update calls it

        return $ok;
    }

    /**
     * @param  array<string, mixed>|null  $release
     * @return array{php: string, extensions: list<string>, database: array<string, string>, minimum_from: string|null}
     */
    private function targetRequirements(?array $release): array
    {
        $fallback = ['php' => Requirements::minPhp(), 'extensions' => Requirements::extensions(), 'database' => [], 'minimum_from' => null];
        if (empty($release['requirements']) || ! Releases::isDownload((string) $release['requirements'], (string) ($release['tag'] ?? ''))) {
            return $fallback;
        }
        try {
            $url = self::text($release['requirements']);
            $get = fn (string $u): string => Http::timeout(15)->withOptions(Releases::HTTPS_ONLY)->withHeaders(['User-Agent' => 'kasmin'])->get($u)->throw()->body();
            $text = $get($url);
            // N7 (212B): once a release key is configured, the file of a stable release counts only with a valid signature (fail
            // closed: without one, or with one that does not verify, the requirements of this version count) – as the set-up script.
            if (ReleaseSignature::required() && preg_match('/^v\d+\.\d+\.\d+$/', self::text($release['tag'] ?? null)) === 1) {
                $file = (string) tempnam(sys_get_temp_dir(), 'ksreq');
                try {
                    file_put_contents($file, $text);
                    ReleaseSignature::verify($file, $get($url.'.minisig'), 'requirements.json');
                } finally {
                    @unlink($file);
                }
            }
            $data = json_decode($text, true);
            // As the set-up script (review of N2): the signature names only the file – its version must be the one of the release.
            if (! is_array($data) || (isset($data['version']) && (! is_scalar($data['version']) || (string) $data['version'] !== ltrim(self::text($release['tag'] ?? null), 'v')))) {
                return $fallback;
            }

            // What is no name of an extension is a line for the updaters before 0.66 (ks_published_requirements()).
            $extensions = [];
            foreach ((array) ($data['extensions'] ?? $fallback['extensions']) as $name) {
                if (is_string($name) && preg_match('/^[a-z0-9_]+$/', $name) === 1) {
                    $extensions[] = $name;
                }
            }
            $database = [];
            foreach ((array) ($data['database'] ?? []) as $kind => $version) {
                if (is_scalar($version)) {
                    $database[(string) $kind] = (string) $version;
                }
            }
            $from = self::text($data['minimum_from'] ?? null);

            return ['php' => (string) ($data['php'] ?? $fallback['php']), 'extensions' => $extensions, 'database' => $database,
                'minimum_from' => preg_match('/^\d+\.\d+\.\d+$/', $from) === 1 ? $from : null];
        } catch (Throwable) {
            return $fallback;
        }
    }

    private function backupCode(string $file): string
    {
        $zip = new ZipArchive;
        $zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach (self::REPLACE as $path) {
            $full = base_path($path);
            if (is_file($full)) {
                $zip->addFile($full, $path);
            } elseif (is_dir($full)) {
                // One file at a time – a list of all files (tens of thousands) would not fit into 128 MB.
                $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($full, FilesystemIterator::SKIP_DOTS));
                foreach ($files as $f) {
                    if ($f instanceof SplFileInfo && $f->isFile()) {
                        $zip->addFile($f->getPathname(), $path.'/'.ltrim(str_replace('\\', '/', substr($f->getPathname(), strlen($full))), '/'));
                    }
                }
            }
        }
        $zip->close();

        return $file;
    }

    private function restoreCode(string $backup): void
    {
        $zip = new ZipArchive;
        if ($zip->open($backup) === true) {
            $zip->extractTo(base_path());
            $zip->close();
        }
    }
}
