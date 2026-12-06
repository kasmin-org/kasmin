<?php

namespace App\Support\System;

use App\Support\Audit\Audit;
use App\Support\Backup\DatabaseBackup;
use App\Support\Install\Requirements;
use App\Support\LocalTime;
use FilesystemIterator;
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
 *    code backup, replace the files (rollback on error), empty OPcache
 * 3. finish(): runs in a new request with the new code – OPcache emptied once more, .env (EnvUpgrade), database migrations
 *    via kasmin:upgrade
 */
class Updater
{
    /** Directories and files that are replaced by an update; everything else (.env, storage) stays. */
    private const array REPLACE = ['app', 'bootstrap/app.php', 'bootstrap/providers.php', 'config', 'database', 'installer', 'lang', 'public', 'resources', 'routes', 'vendor', 'artisan', 'composer.json', 'composer.lock', 'VERSION', 'CHANGELOG.md', 'LICENSE', 'README.md'];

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
     * @return array{release: ?array<string, mixed>, checks: list<array{label: string, ok: bool}>, passes: bool, problem: ?string}
     */
    public function precheck(?string $version = null): array
    {
        $release = $version === null ? $this->releases->latest() : $this->releases->find($version);
        $target = $this->targetRequirements($release);
        $checks = [];
        $checks[] = ['label' => 'PHP '.PHP_VERSION.' >= '.$target['php'], 'ok' => version_compare(PHP_VERSION, $target['php'], '>=')];
        foreach ($target['extensions'] as $ext) {
            $checks[] = ['label' => 'PHP extension '.$ext, 'ok' => extension_loaded($ext)];
        }
        foreach (['ZipArchive' => class_exists(ZipArchive::class), 'hash_file' => function_exists('hash_file'), 'set_time_limit' => function_exists('set_time_limit')] as $name => $ok) {
            $checks[] = ['label' => 'PHP function '.$name, 'ok' => $ok];
        }
        foreach (self::REPLACE as $path) {
            $full = base_path($path);
            $checks[] = ['label' => 'writable: '.$path, 'ok' => is_writable(file_exists($full) ? $full : dirname($full))];
        }
        $free = @disk_free_space(base_path());
        $checks[] = ['label' => 'free disk space >= 400 MB', 'ok' => $free === false || $free >= self::MIN_FREE_BYTES];
        // 0.46.2: the database server the target version needs (requirements.json of newer releases names it; without it at
        // least what this version needs – a newer one never needs less). 0.47.1: a message to forward to the hoster.
        $server = app(DatabaseServer::class)->detect();
        $problem = null;
        if ($server !== null) {
            $minimum = $target['database'][strtolower($server['kind'])] ?? DatabaseServer::minimum($server['kind']);
            $ok = version_compare($server['version'], $minimum, '>=');
            $checks[] = ['label' => $server['kind'].' '.$server['version'].' >= '.$minimum, 'ok' => $ok];
            $problem = $ok ? null : DatabaseServer::tooOldMessage($server, $target['database']);
        }
        $checks[] = ['label' => 'not running in Docker', 'ok' => $this->available()];
        // A package and its checksum, both files of this release of the Kasmin repository (after 0.46.2).
        $checks[] = ['label' => 'release package available', 'ok' => $release !== null && Releases::isDownload((string) ($release['zip'] ?? ''), $release['tag'])
            && Releases::isDownload((string) ($release['sha256'] ?? ''), $release['tag'])];
        // Package 10: once Kasmin has a public key, a package is only installed with its signature, verified with ext-sodium.
        if (ReleaseSignature::required()) {
            $checks[] = ['label' => 'release signature available', 'ok' => $release !== null && Releases::isDownload($release['minisig'] ?? '', $release['tag'])];
            $checks[] = ['label' => 'PHP extension sodium (release signature)', 'ok' => ReleaseSignature::sodiumAvailable()];
        }

        return ['release' => $release, 'checks' => $checks, 'passes' => collect($checks)->every(fn ($c) => $c['ok']), 'problem' => $problem];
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
        $pre = $this->precheck($version);
        if (! $pre['passes'] || $pre['release'] === null) {
            // The automatic update mails this text, the hook answers with it: an old database server says why and who solves it.
            throw new RuntimeException($pre['problem'] ?? (string) __('system.update.precheck_failed'));
        }
        $release = $pre['release'];
        if (! version_compare((string) $release['version'], (string) preg_replace('/[-+].*$/', '', (string) config('kasmin.version')), '>')) {
            throw new RuntimeException((string) __('system.update.up_to_date')); // Kasmin only goes forward
        }
        // Review after 0.63: one update at a time. Two runs (the automatic update, the hook of a pipeline that retries after a
        // timeout, a click on the update page) would replace the files at the same time – and, while both used the same file
        // for the package, the second download overwrote the package the first run had already verified (checksum and
        // signature), before the first one unpacked it. Each run now has a folder of its own as well.
        $lock = Cache::lock(self::LOCK, self::LOCK_SECONDS);
        if ($lock->get() !== true) {
            throw new RuntimeException((string) __('system.update.running'));
        }
        $dir = storage_path('app/updates');
        $run = $dir.'/run-'.Str::random(16);
        try {
            File::ensureDirectoryExists($dir, 0700);
            File::ensureDirectoryExists($run, 0700);

            return $this->install($release, $dir, $run);
        } finally {
            File::deleteDirectory($run);
            $lock->release();
        }
    }

    /**
     * Downloads, verifies and installs the files of $release (run()): the package goes to the folder $run of this run only, so
     * that the file that was verified is the file that is unpacked.
     *
     * @param  array<string, mixed>  $release
     */
    private function install(array $release, string $dir, string $run): string
    {
        // Only from the releases of the Kasmin repository, over HTTPS (also every redirect) – as the set-up script (after 0.46.2).
        $signed = ReleaseSignature::required();
        $minisig = is_string($release['minisig'] ?? null) ? $release['minisig'] : '';
        foreach ([(string) $release['zip'], (string) $release['sha256'], ...($signed ? [$minisig] : [])] as $url) {
            if (! Releases::isDownload($url, (string) $release['tag'])) {
                throw new RuntimeException((string) __('system.update.precheck_failed'));
            }
        }
        // The name of the release workflow (kasmin-<tag>.zip): the signature must name it.
        $zip = $run.'/kasmin-'.$release['tag'].'.zip';
        // Written to the file while it arrives: the package is larger than the memory PHP may use on many servers.
        Http::timeout(300)->withOptions(Releases::HTTPS_ONLY)->withHeaders(['User-Agent' => 'kasmin'])->sink($zip)->get((string) $release['zip'])->throw();
        $expected = strtolower((string) strtok(trim(Http::timeout(30)->withOptions(Releases::HTTPS_ONLY)->withHeaders(['User-Agent' => 'kasmin'])->get((string) $release['sha256'])->throw()->body()), " \t"));
        if (! hash_equals($expected, (string) hash_file('sha256', $zip))) {
            @unlink($zip);
            throw new RuntimeException((string) __('system.update.checksum'));
        }
        if ($signed) {
            // The trusted comment names the file (kasmin-<tag>.zip, as the release workflow calls it): the signed package of
            // another version is refused under this name.
            $this->verifySignature($zip, $minisig, $release['version']);
        }

        app(DatabaseBackup::class)->create('before-update-'.$release['version']);
        $backup = $this->backupCode($dir.'/code-before-'.$release['version'].'-'.LocalTime::now()->format('YmdHis').'.zip');

        $staging = $run.'/new';
        $archive = new ZipArchive;
        if ($archive->open($zip) !== true) {
            throw new RuntimeException('The package cannot be opened.');
        }
        for ($i = 0; $i < $archive->numFiles; $i++) {
            $name = (string) $archive->getNameIndex($i);
            if (str_contains($name, '..') || str_starts_with($name, '/')) {
                throw new RuntimeException('The package contains an unsafe path.');
            }
        }
        $archive->extractTo($staging);
        $archive->close();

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
            @unlink($zip);
        }

        $token = Str::random(48);
        File::put(storage_path('framework/kasmin-update.json'), (string) json_encode(['token' => hash('sha256', $token), 'expires' => now()->addMinutes(30)->timestamp, 'version' => $release['version']]));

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
        $this->report = app(EnvUpgrade::class)->apply(); // 0.47.1: kasmin:upgrade does it as well, then there is nothing left
        AutoUpdate::keepReport($this->report); // the page of this request is seen by nobody when the automatic update calls it

        $ok = Artisan::call('kasmin:upgrade', ['--no-backup' => true]) === 0;
        // Package 07: what the migrations changed in the data, on the page that ends the update and in the mail of the automatic one.
        $changed = UpgradeReport::pulled();
        $this->report = [...$this->report, ...$changed];
        AutoUpdate::keepReport($changed);

        return $ok;
    }

    /**
     * @param  array<string, mixed>|null  $release
     * @return array{php: string, extensions: list<string>, database: array<string, string>}
     */
    private function targetRequirements(?array $release): array
    {
        $fallback = ['php' => Requirements::MIN_PHP, 'extensions' => Requirements::EXTENSIONS, 'database' => []];
        if (empty($release['requirements']) || ! Releases::isDownload((string) $release['requirements'], (string) ($release['tag'] ?? ''))) {
            return $fallback;
        }
        try {
            $data = Http::timeout(15)->withOptions(Releases::HTTPS_ONLY)->withHeaders(['User-Agent' => 'kasmin'])->get((string) $release['requirements'])->throw()->json();

            return ['php' => (string) ($data['php'] ?? $fallback['php']), 'extensions' => array_values(array_map(strval(...), (array) ($data['extensions'] ?? $fallback['extensions']))),
                'database' => array_map(strval(...), array_filter((array) ($data['database'] ?? []), is_scalar(...)))];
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
