<?php

namespace Tests\Feature\Install;

use App\Support\Install\Requirements;
use App\Support\System\DatabaseServer;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Pdo\Mysql;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\Support\Minisign;
use Tests\TestCase;
use ZipArchive;

/**
 * The set-up script in steps – which step may be opened, the requirements (requirements.json, built in at the release), the
 * download in pieces of 5 MB with resume, the check and the unpacking in blocks, the check of a package unpacked by hand, the
 * encrypted connection to the database and the copy public/setup.php of the ZIP way. The downloads are mocked.
 */
class SetupStagesTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        if (! defined('KASMIN_SETUP_FUNCTIONS_ONLY')) {
            define('KASMIN_SETUP_FUNCTIONS_ONLY', true);
        }
        require_once base_path('installer/kasmin-setup.php');
        $this->dir = sys_get_temp_dir().'/kasmin-stages-'.Str::random(8);
        File::ensureDirectoryExists($this->dir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    public function test_a_step_opens_only_after_the_steps_before_it_and_back_is_always_possible(): void
    {
        $this->assertTrue(\ks_step_allowed(1, []));
        $this->assertFalse(\ks_step_allowed(2, []), 'the database only after the requirements');
        $this->assertFalse(\ks_step_allowed(3, [1]), 'the version only after the database');
        $this->assertTrue(\ks_step_allowed(3, [1, 2]));
        $this->assertTrue(\ks_step_allowed(1, [1, 2]), 'back at any time');
        $this->assertFalse(\ks_step_allowed(4, [1, 2, 3]), 'steps 4–7 are the web installer');
        $this->assertSame(1, \ks_current_step(3, []));
        $this->assertSame(2, \ks_current_step(null, [1]));
        $this->assertSame(1, \ks_current_step(1, [1, 2]));

        $bar = \ks_step_bar(2, [1], 'en');
        $this->assertStringContainsString('<a href="?step=1">', $bar, 'a done step is a link');
        $this->assertStringNotContainsString('href="?step=3"', $bar, 'a locked step cannot be clicked');
        $this->assertStringContainsString('aria-current="step" data-step="2"', $bar);
        $this->assertSame(7, substr_count($bar, '<li '), 'one bar over the set-up script and the web installer');
        $this->assertStringContainsString('Mail server', $bar);
        $this->assertStringNotContainsString('<a ', \ks_step_bar(3, [1, 2], 'en', true), 'no link while the download runs');
    }

    public function test_the_requirements_come_from_requirements_json_and_are_built_into_the_script_of_a_release(): void
    {
        /** @var array{php: string, extensions: list<string>, database: array{mariadb: string, mysql: string}} $json */
        $json = json_decode((string) file_get_contents(base_path('requirements.json')), true);
        $spec = \ks_requirements_spec();
        $this->assertSame([$json['php'], $json['extensions'], $json['database']], [$spec['php'], $spec['extensions'], $spec['database']]);
        $this->assertSame($json['php'], Requirements::minPhp(), 'Kasmin reads the same file');
        $this->assertSame($json['database']['mariadb'], DatabaseServer::minimum('MariaDB'));

        // Compact: PHP, the extensions (details to open), the folder.
        $checks = \ks_requirements($this->dir, $spec, fn (string $ext) => $ext !== 'intl');
        $groups = \ks_requirements_groups($checks);
        $this->assertSame(['php', 'extensions', 'writable'], array_keys($groups));
        $this->assertFalse($groups['extensions']['ok']);
        $this->assertTrue($groups['writable']['ok']);

        // The script of a release has requirements and texts built in: it needs no other file.
        $built = $this->dir.'/kasmin-setup.php';
        (new Process([PHP_BINARY, base_path('installer/build-setup.php'), $built]))->mustRun();
        file_put_contents($this->dir.'/run.php', '<?php define("KASMIN_SETUP_FUNCTIONS_ONLY", true); require __DIR__."/kasmin-setup.php"; echo json_encode([ks_requirements_spec()["php"], ks_t("steps.5", "de"), ks_t("step2.check", "en"), ks_t("code.explain", "de", ["file" => "X.php"])]);');
        $run = new Process([PHP_BINARY, $this->dir.'/run.php']);
        $run->mustRun();
        /** @var array{0: string, 1: string, 2: string, 3: string} $built */
        $built = json_decode($run->getOutput(), true);
        [$php, $mail, $check, $code] = $built;
        $this->assertSame([$json['php'], 'Mailserver', 'Check and continue'], [$php, $mail, $check]);
        $this->assertStringContainsString('Zugangscode. Er steht in der Datei X.php', $code);
        $this->assertStringContainsString("\n\nSo kommen Sie an den Code", $code, 'line breaks survive the build');
    }

    public function test_a_version_this_server_cannot_run_is_red_with_the_reason(): void
    {
        $spec = ['php' => '8.3.0', 'extensions' => ['zip'], 'database' => ['mariadb' => '10.11', 'mysql' => '8.4']];
        $this->assertSame([], \ks_release_problems($spec, ['MariaDB', '11.4.2'], 'en'));
        $problems = \ks_release_problems(['php' => '99.0.0', 'extensions' => ['zip', 'nothere'], 'database' => ['mariadb' => '12.0', 'mysql' => '9.0']], ['MariaDB', '11.4.2'], 'en', fn (string $e) => $e === 'zip');
        $this->assertCount(3, $problems);
        $this->assertStringContainsString('It needs PHP 99.0.0 or newer', $problems[0]);
        $this->assertStringContainsString('nothere', $problems[1]);
        $this->assertStringContainsString('It needs MariaDB 12.0 or newer, the database is MariaDB 11.4.2', $problems[2]);
        $this->assertStringContainsString('choose an older version', $problems[2]);

        // The requirements.json of a release: only the asset of that release; one that cannot be read checks with the own ones. Without a public
        // key ([]) nothing is signed; with the key of the project an unsigned one does not count.
        $release = ['tag' => 'v1.2.0', 'req' => \KASMIN_DOWNLOAD_PREFIX.'v1.2.0/requirements.json', 'reqsig' => null];
        $this->assertSame('9.9.0', \ks_release_requirements($release, fn () => '{"php":"9.9.0","extensions":["zip"],"database":{"mariadb":"11.0"}}', [])['php'] ?? null);
        $this->assertNull(\ks_release_requirements($release, fn () => '{"php":"9.9.0","extensions":["zip"],"database":{"mariadb":"11.0"}}'));
        $this->assertNull(\ks_release_requirements(['tag' => 'v1.2.0', 'req' => 'https://example.org/requirements.json'], fn () => '{}'));
        $this->assertNull(\ks_release_requirements($release, fn () => throw new RuntimeException('offline')));
        $list = \ks_release_list(false, null, [['tag_name' => 'v1.2.0', 'assets' => [['browser_download_url' => $release['req']], ['browser_download_url' => $release['req'].'.minisig']]]]);
        $this->assertSame([$release['req'], $release['req'].'.minisig'], [$list[0]['req'], $list[0]['reqsig']]);
    }

    /** A package of $files entries and its checksum. */
    private function package(int $files = 1200): string
    {
        $zip = new ZipArchive;
        $file = $this->dir.'/source.zip';
        $zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('.htaccess', "# kasmin-managed\n");
        $zip->addFromString('VERSION', "1.2.0\n");
        for ($i = 0; $i < $files; $i++) {
            $zip->addFromString('app/file'.$i.'.php', random_bytes(10000)); // not compressible: a package of several MB
        }
        $zip->close();

        return (string) file_get_contents($file);
    }

    public function test_the_download_comes_in_pieces_of_5_mb_goes_on_after_a_stop_and_is_unpacked_in_blocks(): void
    {
        $bytes = $this->package();
        $this->assertGreaterThan(2 * \KASMIN_CHUNK_BYTES, strlen($bytes), 'at least three pieces');
        $url = \KASMIN_DOWNLOAD_PREFIX.'v1.2.0/kasmin-v1.2.0.zip';
        $requests = [];
        $range = function (string $u, int $from, int $to) use ($bytes, $url, &$requests): array {
            $this->assertSame($url, $u);
            $requests[] = [$from, $to];

            return [206, substr($bytes, $from, $to - $from + 1), strlen($bytes)];
        };
        $work = $this->dir.'/.kasmin-setup-0123456789abcdef';
        $job = \ks_job_new($work, ['zip' => $url, 'sha' => hash('sha256', $bytes), 'sig' => null, 'name' => 'kasmin-v1.2.0.zip', 'allow_unsigned' => true]);
        $job = \ks_job_step($job, $range);
        $this->assertSame(['download', \KASMIN_CHUNK_BYTES, strlen($bytes)], [$job['phase'], $job['offset'], $job['total']]);
        $this->assertSame([[0, \KASMIN_CHUNK_BYTES - 1]], $requests);
        $this->assertGreaterThan(0, \ks_job_percent($job));

        // A stopped request: half of the next piece arrived, the state is the one of before – it goes on at the real size.
        file_put_contents($work.'/package.zip', substr($bytes, \KASMIN_CHUNK_BYTES, 1000), FILE_APPEND);
        $job = \ks_job_step($job, $range);
        $this->assertContains(\KASMIN_CHUNK_BYTES + 1000, array_column($requests, 0), 'resumed where the file ends');
        while ($job['phase'] === 'download') {
            $job = \ks_job_step($job, $range);
        }
        $this->assertSame('verify', $job['phase']);
        $this->assertSame($bytes, file_get_contents($work.'/package.zip'));
        $this->assertSame(60, \ks_job_percent($job));

        $job = \ks_job_step($job, $range); // checksum
        $this->assertSame(['extract', null], [$job['phase'], $job['count']]);
        $job = \ks_job_step($job); // every path checked
        $this->assertSame(1202, $job['count']);
        $blocks = 0;
        while ($job['phase'] === 'extract') {
            $job = \ks_job_step($job);
            $blocks++;
        }
        $this->assertSame(3, $blocks, 'blocks of '.\KASMIN_EXTRACT_BLOCK.' entries');
        $this->assertSame('unpacked', $job['phase']);
        $this->assertFileExists($work.'/unpack/app/file1199.php');
        $this->assertSame(100, \ks_job_percent($job));

        // Moved into the folder: the .htaccess first, the empty folders of Laravel created.
        \ks_move_unpacked($work.'/unpack', $this->dir.'/site');
        $this->assertFileExists($this->dir.'/site/VERSION');
        $this->assertDirectoryExists($this->dir.'/site/storage/framework/sessions');
    }

    public function test_a_damaged_download_or_an_unsafe_package_is_refused(): void
    {
        $bytes = $this->package(3);
        $range = fn (string $u, int $from, int $to): array => [200, $bytes, null]; // a server that ignores the range
        $work = $this->dir.'/work';
        $job = \ks_job_step(\ks_job_new($work, ['zip' => \KASMIN_DOWNLOAD_PREFIX.'v1.2.0/kasmin-v1.2.0.zip', 'sha' => hash('sha256', 'other'), 'sig' => null, 'name' => null, 'allow_unsigned' => true]), $range);
        $this->assertSame('verify', $job['phase'], 'the whole file at once');
        try {
            \ks_job_step($job);
            $this->fail('a wrong checksum was accepted');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Checksum mismatch', $e->getMessage());
        }
        $this->assertFileDoesNotExist($work.'/package.zip', 'the damaged file goes, the next try starts again');

        $this->expectExceptionMessage('Download failed (404)');
        \ks_job_step(\ks_job_new($work, ['zip' => \KASMIN_DOWNLOAD_PREFIX.'x', 'sha' => 'x', 'sig' => null, 'name' => null, 'allow_unsigned' => true]), fn () => [404, '', null]);
    }

    public function test_the_zip_way_checks_the_unpacked_files_against_the_checksums_of_the_package(): void
    {
        $root = $this->dir.'/site';
        File::ensureDirectoryExists($root.'/installer');
        File::ensureDirectoryExists($root.'/app');
        $lines = [];
        for ($i = 0; $i < 700; $i++) {
            File::put($root.'/app/f'.$i.'.php', 'file '.$i);
            $lines[] = hash('sha256', 'file '.$i).'  ./app/f'.$i.'.php';
        }
        File::put($root.'/'.\KASMIN_MANIFEST, implode("\n", $lines)."\n");
        File::put($root.'/app/f5.php', 'changed by an incomplete upload');
        File::delete($root.'/app/f600.php');
        $job = \ks_job_check($root);
        $steps = 0;
        while ($job['phase'] === 'check') {
            $job = \ks_job_step($job);
            $steps++;
        }
        $this->assertSame(2, $steps, 'blocks of '.\KASMIN_CHECK_BLOCK.' files');
        $this->assertSame(['checked', ['app/f5.php', 'app/f600.php']], [$job['phase'], $job['bad']]);

        // The ZIP way: Kasmin is found in the folder (VERSION, artisan, vendor) and the copy public/setup.php is locked once
        // .env exists (an installed Kasmin keeps the file).
        $this->assertNull(\ks_unpacked_version($root));
        File::put($root.'/artisan', '');
        File::put($root.'/VERSION', "1.2.0\n");
        File::ensureDirectoryExists($root.'/vendor');
        File::put($root.'/vendor/autoload.php', '<?php');
        $this->assertSame('1.2.0', \ks_unpacked_version($root));
        $stub = (string) file_get_contents(base_path('public/setup.php'));
        $this->assertStringContainsString("define('KASMIN_SETUP_TARGET', dirname(__DIR__));", $stub);
        $web = (string) file_get_contents(base_path('installer/kasmin-setup.php'));
        $this->assertStringContainsString('if (ks_setup_locked($target)) {', $web);
    }

    public function test_the_copy_in_the_package_opens_nothing_once_kasmin_is_configured(): void
    {
        // The copy public/setup.php of this repository: .env exists here, so the page is locked (403) and shows no form.
        $run = new Process([PHP_BINARY, '-d', 'display_errors=0', base_path('public/setup.php')], null, ['REQUEST_METHOD' => 'GET']);
        $run->run();
        $this->assertSame('', $run->getErrorOutput());
        $this->assertStringNotContainsString('name="db_host"', $run->getOutput());
        $this->assertFileExists(base_path('.env'));
    }

    public function test_the_connection_to_the_database_can_be_encrypted(): void
    {
        $this->assertSame([], \ks_database_tls_options(['tls' => 'none']));
        $options = \ks_database_tls_options(['tls' => 'tls', 'ca' => '']);
        $this->assertContains(true, $options, 'the certificate of the server is checked');
        file_put_contents($this->dir.'/ca.pem', 'PEM');
        $this->assertContains($this->dir.'/ca.pem', \ks_database_tls_options(['tls' => 'tls', 'ca' => $this->dir.'/ca.pem']));
        try {
            \ks_database_tls_options(['tls' => 'tls', 'ca' => '/nowhere/ca.pem']);
            $this->fail('a missing CA file was accepted');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('cannot be read on this server', $e->getMessage());
        }
        // The form: the CA field only counts with TLS; .env gets DB_SSL and the CA for Kasmin (config/database.php reads both).
        $this->assertSame(['tls', ''], array_values(array_intersect_key(\ks_database_input(['db_tls' => 'tls', 'db_ca' => '']), ['tls' => 1, 'ca' => 1])));
        $this->assertSame(['none', ''], array_values(array_intersect_key(\ks_database_input(['db_tls' => 'none', 'db_ca' => '/x']), ['tls' => 1, 'ca' => 1])));
        copy(base_path('.env.example'), $this->dir.'/.env.example');
        \ks_write_env($this->dir, ['driver' => 'mariadb', 'host' => 'db.example.net', 'port' => '3306', 'name' => 'k', 'user' => 'k', 'password' => 'p', 'tls' => 'tls', 'ca' => $this->dir.'/ca.pem'], 'https://club.example.org', true);
        $env = (string) file_get_contents($this->dir.'/.env');
        $this->assertMatchesRegularExpression('/^DB_SSL=tls$/m', $env);
        $this->assertMatchesRegularExpression('#^MYSQL_ATTR_SSL_CA=.*/ca\.pem$#m', $env);
        $this->assertMatchesRegularExpression('/^KASMIN_DISCLAIMER_ACCEPTED=\d+$/m', $env, 'the disclaimer of step 1 for /install');
        $this->assertStringContainsString("env('DB_SSL') === 'tls'", (string) file_get_contents(base_path('config/database.php')));
        // A semicolon in the CA path could add a key to the DSN: refused like in host and name.
        $this->expectExceptionMessage('semicolon');
        \ks_database_connect(['host' => 'localhost', 'port' => '3306', 'name' => 'k', 'user' => 'k', 'password' => 'p', 'tls' => 'tls', 'ca' => '/a;host=evil']);
    }

    /**
     * The ZIP way checks the files in the folder of Kasmin itself – going back to step 2 and checking the database
     * again (or choosing again after the check) deleted that "working folder": the whole unpacked package. Only the folder of a
     * download is dropped now.
     */
    public function test_dropping_a_job_never_deletes_the_folder_of_kasmin(): void
    {
        $root = $this->dir.'/kasmin';
        File::ensureDirectoryExists($root.'/vendor');
        File::put($root.'/artisan', '');
        foreach (['check', 'checked'] as $phase) {
            \ks_job_drop(['phase' => $phase] + \ks_job_check($root));
            $this->assertFileExists($root.'/artisan', 'the files of Kasmin stay after a job of the phase '.$phase);
        }
        $work = $root.'/'.\KASMIN_WORK_PREFIX.'0123456789abcdef';
        $download = \ks_job_new($work, ['zip' => 'https://example.org/k.zip', 'sha' => null, 'sig' => null, 'name' => null, 'allow_unsigned' => false]);
        File::ensureDirectoryExists($work.'/unpack');
        \ks_job_drop($download);
        $this->assertDirectoryDoesNotExist($work, 'the folder of a download goes');
        \ks_job_drop(['work' => $root] + $download);
        $this->assertFileExists($root.'/artisan', 'never a folder that is not a working folder of the script');
        // The page drops jobs only this way.
        $this->assertStringNotContainsString("ks_remove_tree((string) \$state['job']['work'])", (string) file_get_contents(base_path('installer/kasmin-setup.php')));
    }

    /** Without the list of checksums every folder passed the check of the ZIP way. */
    public function test_the_files_of_the_zip_way_are_not_taken_without_their_list_of_checksums(): void
    {
        File::ensureDirectoryExists($this->dir.'/app');
        File::put($this->dir.'/app/a.php', 'a');
        try {
            \ks_job_step(\ks_job_check($this->dir));
            $this->fail('a folder without installer/files.sha256 passed');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('files.sha256 is missing', $e->getMessage());
        }
        File::ensureDirectoryExists($this->dir.'/installer');
        File::put($this->dir.'/.htaccess', 'h');
        File::put($this->dir.'/'.\KASMIN_MANIFEST, hash('sha256', 'a')."  ./app/a.php\n".hash('sha256', 'h')."  ./.htaccess\n".hash('sha256', 'x')."  ./../outside.php\n");
        $job = \ks_job_step(\ks_job_check($this->dir));
        $this->assertSame('checked', $job['phase']);
        // A file with a dot at the start (.htaccess, .env.example – in every package) is found (the check took the dot away).
        $this->assertSame(['./../outside.php'], $job['bad'], 'only the line that leaves the folder counts as damaged');
    }

    /**
     * PDO asks for TLS only with a CA file – "check the certificate" alone connected unencrypted (measured against
     * MariaDB 11.8: Ssl_cipher empty), so the set-up refused every TLS database without a CA file, and Kasmin (config/database.php,
     * the key default_cafile does not exist) ran unencrypted with DB_SSL=tls.
     */
    public function test_an_encrypted_connection_always_has_a_ca_file(): void
    {
        $ca = Mysql::ATTR_SSL_CA;
        $options = \ks_database_tls_options(['tls' => 'tls', 'ca' => '']);
        $this->assertArrayHasKey($ca, $options, 'the CA file of the system');
        $this->assertSame(\ks_default_ca(), $options[$ca]);
        $this->assertFileIsReadable($options[$ca]);

        $set = function (?string $value): void {
            foreach (['DB_SSL' => $value, 'MYSQL_ATTR_SSL_CA' => null] as $name => $v) {
                putenv($v === null ? $name : $name.'='.$v);
                if ($v === null) {
                    unset($_ENV[$name], $_SERVER[$name]);
                } else {
                    $_ENV[$name] = $_SERVER[$name] = $v;
                }
            }
        };
        $set('tls');
        try {
            /** @var array{connections: array{mariadb: array{options: array<int, mixed>}}} $config */
            $config = require base_path('config/database.php');
        } finally {
            $set(null);
        }
        $this->assertSame(\ks_default_ca(), $config['connections']['mariadb']['options'][$ca] ?? null, 'Kasmin finds the same file');
        $verify = constant(Mysql::class.'::ATTR_SSL_VERIFY_SERVER_CERT');
        $this->assertIsInt($verify);
        $this->assertTrue($config['connections']['mariadb']['options'][$verify] ?? false);
    }

    /**
     * Public/setup.php was locked only by .env – a web space moved by FTP without hidden files (no .env, and a new
     * modification time: the 60 minutes without access code again) opened the set-up of an installed Kasmin. ks_write_env() now
     * leaves a mark in storage/.
     */
    public function test_the_set_up_stays_locked_when_env_goes_missing(): void
    {
        $this->assertFalse(\ks_setup_locked($this->dir, ''));
        $this->assertTrue(\ks_setup_locked($this->dir, 'docker'));
        copy(base_path('.env.example'), $this->dir.'/.env.example');
        \ks_write_env($this->dir, ['driver' => 'mariadb', 'host' => 'localhost', 'port' => '3306', 'name' => 'k', 'user' => 'k', 'password' => 'p'], 'https://club.example.org');
        $this->assertTrue(\ks_setup_locked($this->dir, ''));
        unlink($this->dir.'/.env');
        $this->assertFileExists($this->dir.'/'.\KASMIN_CONFIGURED_MARKER);
        $this->assertTrue(\ks_setup_locked($this->dir, ''), 'locked without .env as well');
    }

    /** The signature names only the file requirements.json – the one of another release is not taken. */
    public function test_the_requirements_of_a_release_must_name_its_version(): void
    {
        $release = ['tag' => 'v1.2.0', 'req' => \KASMIN_DOWNLOAD_PREFIX.'v1.2.0/requirements.json', 'reqsig' => null];
        $json = fn (string $version) => fn (string $url): string => (string) json_encode(['version' => $version, 'php' => '8.4', 'extensions' => ['intl'], 'database' => ['mariadb' => '11.4']]);
        $this->assertSame('8.4', \ks_release_requirements($release, $json('1.2.0'), [])['php'] ?? null);
        $this->assertNull(\ks_release_requirements($release, $json('1.1.0'), []), 'the file of another release');
    }

    /** Once a release key is configured, requirements.json counts only with a valid signature (fail closed). */
    public function test_n7_with_a_release_key_the_requirements_count_only_with_a_valid_signature(): void
    {
        $key = Minisign::keyPair();
        $keys = [$key['id'] => $key['public']];
        $url = \KASMIN_DOWNLOAD_PREFIX.'v1.2.0/requirements.json';
        $json = '{"version":"1.2.0","php":"8.4","extensions":["intl"],"database":{"mariadb":"11.4"}}';
        $files = [$url => $json, $url.'.minisig' => Minisign::sign($key, $json, 'timestamp:1 file:requirements.json tag:v1.2.0')];
        $get = function (string $u) use (&$files): string {
            return $files[$u] ?? throw new RuntimeException('not found');
        };
        $signed = ['tag' => 'v1.2.0', 'req' => $url, 'reqsig' => $url.'.minisig'];
        $this->assertSame('8.4', \ks_release_requirements($signed, $get, $keys)['php'] ?? null);
        $this->assertNull(\ks_release_requirements(['reqsig' => null] + $signed, $get, $keys), 'no signature: the own requirements');
        $this->assertSame('8.4', \ks_release_requirements(['reqsig' => null] + $signed, $get, [])['php'] ?? null, 'without a key as before');
        $files[$url.'.minisig'] = Minisign::sign($key, '{"version":"1.2.0","php":"7.0"}', 'timestamp:1 file:requirements.json tag:v1.2.0');
        $this->assertNull(\ks_release_requirements($signed, $get, $keys), 'a signature of another content');
        $other = Minisign::keyPair();
        $files[$url.'.minisig'] = Minisign::sign($other, $json, 'timestamp:1 file:requirements.json tag:v1.2.0');
        $this->assertNull(\ks_release_requirements($signed, $get, $keys), 'signed with an unknown key');
    }
}
