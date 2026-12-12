<?php

declare(strict_types=1);

namespace Tests\Feature\System;

use App\Models\AuditEvent;
use App\Support\Backup\DatabaseBackup;
use App\Support\Install\Defaults;
use App\Support\System\Releases;
use App\Support\System\Updater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Mockery;
use RuntimeException;
use Tests\Support\Minisign;
use Tests\TestCase;

/**
 * Package 10: once Kasmin has a public key, the self-update installs a package only with a valid signature. Before (no key
 * configured) the checksum alone decides, as since 0.46.2.
 */
class SignedUpdateTest extends TestCase
{
    use RefreshDatabase;

    private const string BASE = 'https://github.com/kasmin-org/kasmin/releases/download/v1.2.0/';

    private static ?string $zip = null;

    /** N2: a real package – the self-update unpacks it (in stages) before the backup that marks "accepted". */
    private static function package(): string
    {
        if (self::$zip === null) {
            $file = tempnam(sys_get_temp_dir(), 'kspkg');
            $archive = new \ZipArchive;
            $archive->open((string) $file, \ZipArchive::OVERWRITE);
            $archive->addFromString('VERSION', "1.2.0\n");
            $archive->close();
            self::$zip = (string) file_get_contents((string) $file);
            @unlink((string) $file);
        }

        return self::$zip;
    }

    /** @var array{secret: non-empty-string, public: string, id: string, id_bytes: string} */
    private array $key;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        Cache::flush();
        config(['kasmin.version' => '1.0.0', 'kasmin.runtime' => null]);
        $this->key = Minisign::keyPair();
        // The database backup is the step right after the checks: reaching it means the package was accepted.
        $backup = Mockery::mock(DatabaseBackup::class);
        $backup->shouldReceive('create')->andThrow(new RuntimeException('package accepted'));
        $this->app->instance(DatabaseBackup::class, $backup);
        // The tests run in a container: the self-update is allowed here all the same.
        $updater = Mockery::mock(Updater::class, [app(Releases::class)])->makePartial();
        $updater->shouldReceive('available')->andReturn(true);
        $this->app->instance(Updater::class, $updater);
    }

    /** The release v1.2.0 with its package, checksum and – when given – signature. */
    private function release(?string $minisig): void
    {
        $assets = [['name' => 'kasmin-v1.2.0.zip', 'browser_download_url' => self::BASE.'kasmin-v1.2.0.zip'], ['name' => 'kasmin-v1.2.0.zip.sha256', 'browser_download_url' => self::BASE.'kasmin-v1.2.0.zip.sha256']];
        if ($minisig !== null) {
            $assets[] = ['name' => 'kasmin-v1.2.0.zip.minisig', 'browser_download_url' => self::BASE.'kasmin-v1.2.0.zip.minisig'];
        }
        Http::fake([
            'api.github.com/repos/kasmin-org/kasmin/releases?*' => Http::response([['tag_name' => 'v1.2.0', 'html_url' => 'https://example.org/1.2.0', 'published_at' => '2027-02-01T10:00:00Z', 'assets' => $assets]]),
            self::BASE.'kasmin-v1.2.0.zip' => Http::response(self::package()),
            self::BASE.'kasmin-v1.2.0.zip.sha256' => Http::response(hash('sha256', self::package()).'  kasmin-v1.2.0.zip'),
            self::BASE.'kasmin-v1.2.0.zip.minisig' => Http::response((string) $minisig),
        ]);
        $this->assertTrue(app(Releases::class)->check(Releases::BY_HOOK)); // asks every time
    }

    /** @return list<string> the paths below storage/ that match $pattern */
    private static function files(string $pattern): array
    {
        $files = glob(storage_path($pattern));

        return $files === false ? [] : $files;
    }

    private function failure(): string
    {
        try {
            app(Updater::class)->run('1.2.0');
        } catch (RuntimeException $e) {
            return $e->getMessage();
        }
        $this->fail('the update went on');
    }

    public function test_without_a_public_key_the_checksum_decides_as_before(): void
    {
        $this->release(null);
        $this->assertSame(['release package available'], array_values(array_filter(array_column(app(Updater::class)->precheck('1.2.0')['checks'], 'label'), fn (string $l) => str_starts_with($l, 'release '))));
        $this->assertSame('package accepted', $this->failure());
    }

    public function test_with_a_public_key_a_release_without_a_signature_is_not_installed(): void
    {
        config(['kasmin.release_keys' => [$this->key['id'] => $this->key['public']]]);
        $this->release(null);
        $checks = app(Updater::class)->precheck('1.2.0');
        $this->assertContains(['label' => 'release signature available', 'ok' => false], $checks['checks']);
        $this->assertContains(['label' => 'PHP extension sodium (release signature)', 'ok' => true], $checks['checks']);
        $this->assertFalse($checks['passes']);
        $this->assertSame((string) __('system.update.precheck_failed'), $this->failure());
        Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), '.zip'));
    }

    public function test_with_a_public_key_a_package_with_a_wrong_signature_is_refused_and_recorded(): void
    {
        config(['kasmin.release_keys' => [$this->key['id'] => $this->key['public']]]);
        $other = Minisign::keyPair();
        foreach ([
            'invalid' => Minisign::sign($this->key, 'another package', 'file:kasmin-v1.2.0.zip'),
            'unknown_key' => Minisign::sign($other, self::package(), 'file:kasmin-v1.2.0.zip'),
            'file' => Minisign::sign($this->key, self::package(), 'file:kasmin-v1.1.0.zip'),
            'comment' => Minisign::withComment(Minisign::sign($this->key, self::package(), 'file:kasmin-v1.1.0.zip'), 'file:kasmin-v1.2.0.zip'),
            'format' => 'not a signature',
        ] as $reason => $minisig) {
            Http::swap(new Factory);
            $this->release($minisig);
            $message = $this->failure();
            $this->assertStringStartsWith('Signature invalid – the package was not installed: ', $message, $reason);
            $this->assertStringContainsString((string) __('system.signature.failed.'.$reason, ['id' => $reason === 'unknown_key' ? $other['id'] : $this->key['id']]), $message);
            $audit = AuditEvent::query()->where('action', 'system.update_signature_failed')->latest('id')->firstOrFail();
            // compare field by field: MySQL keeps the keys of a JSON column in its own order
            $this->assertSame('1.2.0', $audit->meta['version'] ?? null, $reason);
            $this->assertSame($reason, $audit->meta['reason'] ?? null);
            $this->assertSame([], self::files('app/updates/run-*'), 'the refused package is deleted, with the folder of its run');
        }
    }

    public function test_with_a_public_key_a_correctly_signed_package_is_installed(): void
    {
        config(['kasmin.release_keys' => [$this->key['id'] => $this->key['public']]]);
        $this->release(Minisign::sign($this->key, self::package(), "timestamp:1767711627\tfile:kasmin-v1.2.0.zip\thashed"));
        $this->assertSame([], array_values(array_filter(app(Updater::class)->precheck('1.2.0')['checks'], fn (array $c) => ! $c['ok'])));
        $this->assertSame('package accepted', $this->failure());
        $this->assertSame(0, AuditEvent::query()->where('action', 'system.update_signature_failed')->count());
    }

    /**
     * Review after 0.63: two runs at the same time used the same file for the package – the download of the second one
     * overwrote the package the first one had verified, before the first one unpacked it. One update at a time now, and each
     * run keeps its package in a folder of its own.
     */
    public function test_only_one_update_runs_at_a_time_and_each_run_keeps_its_own_package(): void
    {
        config(['kasmin.release_keys' => [$this->key['id'] => $this->key['public']]]);
        $this->release(Minisign::sign($this->key, self::package(), 'file:kasmin-v1.2.0.zip'));
        $backup = Mockery::mock(DatabaseBackup::class);
        // Right after the checks (checksum and signature) and the unpacking into the folder of the run: a second run starts.
        $backup->shouldReceive('create')->andReturnUsing(function () {
            $packages = self::files('app/updates/run-*/package.zip'); // N2: the stages of the set-up script (ks_job_step())
            $this->assertCount(1, $packages, 'the package lies in the folder of this run');
            $this->assertNotSame(storage_path('app/updates/kasmin-v1.2.0.zip'), $packages[0]);
            try {
                app(Updater::class)->run('1.2.0');
                $this->fail('a second update ran at the same time');
            } catch (RuntimeException $e) {
                $this->assertSame((string) __('system.update.running'), $e->getMessage());
            }
            $this->assertSame(self::package(), file_get_contents($packages[0]), 'the verified package is unchanged');
            throw new RuntimeException('package accepted');
        });
        $this->app->instance(DatabaseBackup::class, $backup);

        $this->assertSame('package accepted', $this->failure());
        Http::assertSentCount(4); // the list of releases, then package, checksum and signature once: the second run downloaded nothing
        $this->assertSame([], self::files('app/updates/run-*'), 'the folder of the run is removed');
        $this->assertTrue(Cache::lock(Updater::LOCK, 10)->get(), 'the lock is released after the run');
    }

    /**
     * Review of N2: the update in stages could wait for days (a closed page, "Go on" later) and was then installed even when this
     * or a newer version had come meanwhile – a downgrade. And a second page (or the automatic update) could start a new update
     * or drop the started one while a stage of it ran, deleting its folder under it.
     */
    public function test_review_n2_a_started_update_never_goes_back_and_is_not_dropped_while_another_runs(): void
    {
        $this->release(null);
        $updater = app(Updater::class);
        $updater->begin($updater->checked('1.2.0'));
        $work = $updater->job()['work'] ?? null;

        $lock = Cache::lock(Updater::LOCK, 10);
        $this->assertTrue($lock->get());
        foreach (['begin' => fn () => $updater->begin($updater->checked('1.2.0')), 'discard' => $updater->discard(...)] as $what => $call) {
            try {
                $call();
                $this->fail($what.' ran while another update held the lock');
            } catch (RuntimeException $e) {
                $this->assertSame((string) __('system.update.running'), $e->getMessage(), $what);
            }
            $this->assertSame($work, $updater->job()['work'] ?? null, $what.' left the started update alone');
        }
        $lock->release();

        while ($updater->advance()['phase'] !== 'unpacked') {
            // the stages of the page
        }
        config(['kasmin.version' => '1.2.0']); // installed meanwhile in another way
        try {
            $updater->install();
            $this->fail('the files of 1.2.0 were swapped again');
        } catch (RuntimeException $e) {
            $this->assertSame((string) __('system.update.up_to_date'), $e->getMessage(), 'no backup, no swap: Kasmin only goes forward');
        }
        $this->assertNull($updater->job(), 'the old job is dropped');
    }

    /** N7 (212B): with a public key, the requirements.json of a release counts only with a valid signature (fail closed). */
    public function test_n7_with_a_public_key_the_requirements_of_a_release_count_only_with_their_signature(): void
    {
        config(['kasmin.release_keys' => [$this->key['id'] => $this->key['public']]]);
        $json = '{"version":"1.2.0","php":"99.0.0","extensions":[],"database":{}}';
        $php = function (?string $minisig) use ($json): string {
            $assets = [['name' => 'kasmin-v1.2.0.zip', 'browser_download_url' => self::BASE.'kasmin-v1.2.0.zip'], ['name' => 'requirements.json', 'browser_download_url' => self::BASE.'requirements.json']];
            Http::swap(new Factory);
            Http::fake([
                'api.github.com/repos/kasmin-org/kasmin/releases?*' => Http::response([['tag_name' => 'v1.2.0', 'html_url' => 'https://example.org/1.2.0', 'published_at' => '2027-02-01T10:00:00Z', 'assets' => $assets]]),
                self::BASE.'requirements.json' => Http::response($json),
                self::BASE.'requirements.json.minisig' => $minisig === null ? Http::response('', 404) : Http::response($minisig),
            ]);
            Cache::flush();
            $this->assertTrue(app(Releases::class)->check(Releases::BY_HOOK));
            $label = collect(app(Updater::class)->precheck('1.2.0')['checks'])->first(fn (array $c) => str_starts_with($c['label'], 'PHP '.PHP_VERSION));

            return $label['label'] ?? '';
        };
        $this->assertStringEndsWith('>= 99.0.0', $php(Minisign::sign($this->key, $json, 'timestamp:1 file:requirements.json tag:v1.2.0')), 'signed: its requirements count');
        $this->assertStringEndsNotWith('>= 99.0.0', $php(null), 'without a signature: the requirements of this version');
        $this->assertStringEndsNotWith('>= 99.0.0', $php(Minisign::sign($this->key, '{"php":"1.0"}', 'timestamp:1 file:requirements.json tag:v1.2.0')), 'a signature of another file');
    }
}
