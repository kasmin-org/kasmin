<?php

namespace Tests\Feature\Install;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\TestCase;
use ZipArchive;

/**
 * The set-up script installer/kasmin-setup.php (0.46.2: P01, P03, P04, P05 and the database version). Its functions are
 * loaded without running the script; the CI job "Installer" runs the whole script on the command line and in the browser.
 */
class SetupScriptTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        if (! defined('KASMIN_SETUP_FUNCTIONS_ONLY')) {
            define('KASMIN_SETUP_FUNCTIONS_ONLY', true);
        }
        require_once base_path('installer/kasmin-setup.php');
        $this->dir = sys_get_temp_dir().'/kasmin-setup-test-'.Str::random(8);
        File::ensureDirectoryExists($this->dir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    public function test_the_access_code_is_kept_in_a_php_file_that_shows_nothing_over_http(): void
    {
        file_put_contents($this->dir.'/kasmin-setup-code.txt', "ABCD1234\n"); // left by an older version
        $code = \ks_access_code($this->dir)['code'];

        $this->assertMatchesRegularExpression('/^[A-Z2-9]{4}-[A-Z2-9]{4}-[A-Z2-9]{4}$/', $code);
        $this->assertFileDoesNotExist($this->dir.'/kasmin-setup-code.txt', 'the readable file of older versions is removed');
        $file = $this->dir.'/kasmin-setup-code.php';
        $this->assertStringStartsWith('<?php exit;', (string) file_get_contents($file));
        $this->assertStringContainsString($code, (string) file_get_contents($file), 'readable via FTP');
        // What the web server delivers is what PHP outputs when it runs the file: nothing.
        $run = new Process([PHP_BINARY, $file]);
        $run->run();
        $this->assertSame('', $run->getOutput());
        $this->assertSame($code, \ks_access_code($this->dir)['code'], 'the code stays the same');
    }

    public function test_wrong_access_codes_are_counted_and_lock_the_script(): void
    {
        $code = \ks_access_code($this->dir)['code'];
        $this->assertTrue(\ks_check_access_code($this->dir, strtolower(str_replace('-', ' ', $code))), 'case and dashes do not matter');
        for ($i = 1; $i <= 5; $i++) {
            $this->assertFalse(\ks_check_access_code($this->dir, 'WRONG-CODE-'.$i));
            $this->assertSame($i, \ks_access_code($this->dir)['attempts']);
        }
        try {
            \ks_check_access_code($this->dir, $code);
            $this->fail('the script is locked after 5 wrong codes, also for the right one');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Too many wrong access codes', $e->getMessage());
        }

        unlink($this->dir.'/kasmin-setup-code.php'); // what the person does via FTP
        $new = \ks_access_code($this->dir)['code'];
        $this->assertNotSame($code, $new);
        $this->assertTrue(\ks_check_access_code($this->dir, $new));
        $this->assertFalse(\ks_check_access_code($this->dir, 'X'));
        $this->assertTrue(\ks_check_access_code($this->dir, $new));
        $this->assertSame(0, \ks_access_code($this->dir)['attempts'], 'the right code resets the count');
    }

    public function test_the_release_list_is_not_cached_in_the_temporary_folder_and_takes_only_kasmin_downloads(): void
    {
        $prefix = 'https://github.com/kasmin-org/kasmin/releases/download/';
        $release = fn (string $tag, string $zip, string $sha) => ['tag_name' => $tag, 'html_url' => 'https://github.com/kasmin-org/kasmin/releases/tag/'.$tag, 'published_at' => '2027-01-01T00:00:00Z',
            'assets' => [['name' => "kasmin-{$tag}.zip", 'browser_download_url' => $zip], ['name' => "kasmin-{$tag}.zip.sha256", 'browser_download_url' => $sha]]];
        // Another customer of a shared server places a list that points to their own package (older versions used it).
        $planted = sys_get_temp_dir().'/kasmin-setup-releases.json';
        file_put_contents($planted, (string) json_encode([$release('v9.9.9', 'https://evil.example/kasmin.zip', 'https://evil.example/kasmin.zip.sha256')]));
        touch($planted);
        try {
            $list = \ks_release_list(false, fn (string $url) => (string) json_encode([
                $release('v1.2.0', $prefix.'v1.2.0/kasmin-v1.2.0.zip', $prefix.'v1.2.0/kasmin-v1.2.0.zip.sha256'),
                $release('v1.1.0', 'https://evil.example/kasmin-v1.1.0.zip', 'https://evil.example/kasmin-v1.1.0.zip.sha256'),
                $release('v1.0.0', $prefix.'v0.9.0/kasmin-v1.0.0.zip', 'http://github.com/kasmin-org/kasmin/releases/download/v1.0.0/kasmin-v1.0.0.zip.sha256'),
            ]));
        } finally {
            @unlink($planted);
        }

        $this->assertSame(['v1.2.0', 'v1.1.0', 'v1.0.0'], array_column($list, 'tag'));
        $this->assertSame([$prefix.'v1.2.0/kasmin-v1.2.0.zip', null, null], array_column($list, 'zip'));
        $this->assertSame([$prefix.'v1.2.0/kasmin-v1.2.0.zip.sha256', null, null], array_column($list, 'sha'));
    }

    public function test_downloads_are_https_only(): void
    {
        $this->expectExceptionMessage('Only HTTPS downloads are allowed');
        \ks_http_get('http://github.com/kasmin-org/kasmin/releases/download/v1.0.0/kasmin-v1.0.0.zip');
    }

    public function test_a_package_without_a_checksum_or_with_a_wrong_one_is_not_installed(): void
    {
        $zip = $this->dir.'/package.zip';
        $archive = new ZipArchive;
        $archive->open($zip, ZipArchive::CREATE);
        $archive->addFromString('VERSION', '1.2.0');
        $archive->close();
        $hash = (string) hash_file('sha256', $zip);
        File::ensureDirectoryExists($this->dir.'/tmp');

        foreach ([null, ''] as $missing) {
            try {
                \ks_download_and_verify($zip, $missing, $this->dir.'/tmp');
                $this->fail('installed without a checksum');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('has no SHA-256 checksum', $e->getMessage());
            }
        }
        try {
            \ks_download_and_verify($zip, str_repeat('0', 64), $this->dir.'/tmp');
            $this->fail('installed with a wrong checksum');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Checksum mismatch', $e->getMessage());
        }
        file_put_contents($zip.'.sha256', $hash.'  package.zip'."\n");
        $this->assertFileExists(\ks_download_and_verify($zip, $zip.'.sha256', $this->dir.'/tmp'));
        $this->assertFileExists(\ks_download_and_verify($zip, strtoupper($hash), $this->dir.'/tmp'));
    }

    public function test_the_configuration_gets_a_one_time_token_for_install_and_a_daily_log(): void
    {
        copy(base_path('.env.example'), $this->dir.'/.env.example');
        $token = \ks_write_env($this->dir, ['driver' => 'mariadb', 'host' => 'localhost', 'port' => '3306', 'name' => 'kasmin', 'user' => 'kasmin', 'password' => 'p#ss'], 'https://camp.example.org');

        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $token);
        $env = (string) file_get_contents($this->dir.'/.env');
        $this->assertSame(1, substr_count($env, 'KASMIN_INSTALL_TOKEN='));
        $this->assertStringContainsString("\nKASMIN_INSTALL_TOKEN={$token}\n", $env);
        $this->assertStringContainsString("\nLOG_STACK=daily\n", $env);
        $this->assertStringContainsString("\nLOG_LEVEL=warning\n", $env);
        $this->assertStringContainsString("\nAPP_DEBUG=false\n", $env);
        $this->assertStringContainsString("\nAPP_ENV=production\n", $env);
    }

    public function test_the_version_of_the_database_server_is_read(): void
    {
        $this->assertSame(['MariaDB', '10.11.6'], \ks_database_version('10.11.6-MariaDB-1:10.11.6+maria~ubu2204'));
        $this->assertSame(['MariaDB', '10.6.12'], \ks_database_version('5.5.5-10.6.12-MariaDB'));
        $this->assertSame(['MySQL', '8.4.3'], \ks_database_version('8.4.3'));
        $this->assertSame(['MySQL', '8.0.36'], \ks_database_version('8.0.36-0ubuntu0.22.04.1'));
    }
}
