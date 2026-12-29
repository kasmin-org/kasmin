<?php

namespace Tests\Unit\Ci;

use Dotenv\Dotenv;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Yaml\Yaml;
use ZipArchive;

/**
 * The deployment of the demo instances: after a release they update themselves and nothing is uploaded; a new installation is started by
 * hand, only on an empty web space with an empty database, and takes away what it brought (tests/ci/demo/).
 */
class DemoDeploymentTest extends TestCase
{
    private const string ID = '0123456789abcdef0123456789abcdef';

    private const array SETTINGS = [
        'tag' => 'v1.2.0', 'locale' => 'de', 'url' => 'https://demo.example.org', 'app_key' => 'base64:a2tra2tra2tra2tra2tra2tra2tra2tra2tra2tra2s=',
        'db_name' => 'demo', 'db_user' => 'demo', 'db_password' => 'a"b$c #1\\', 'mail_host' => 'mail.example.org', 'mail_user' => 'mailer',
        'mail_password' => '$x "y"\\z', 'hook_token' => '0123456789abcdef0123456789abcdef',
    ];

    private string $root;

    private string $work;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['KASMIN_SETUP_FUNCTIONS_ONLY', 'DEMO_FUNCTIONS_ONLY'] as $constant) {
            if (! defined($constant)) {
                define($constant, true);
            }
        }
        require_once dirname(__DIR__, 3).'/installer/kasmin-setup.php';
        require_once dirname(__DIR__, 2).'/ci/demo/start.php';
        // As reinstall.sh leaves it: the start file in public/, its folder beside it.
        $this->root = sys_get_temp_dir().'/kasmin-demo-'.bin2hex(random_bytes(6));
        $this->work = $this->root.'/.kasmin-setup-'.self::ID;
        mkdir($this->root.'/public', 0700, true);
        mkdir($this->work, 0700);
        touch($this->root.'/public/kasmin-start-'.self::ID.'.php');
    }

    protected function tearDown(): void
    {
        \ks_remove_tree($this->root);
        parent::tearDown();
    }

    public function test_after_a_release_the_demos_update_themselves_and_nothing_is_uploaded(): void
    {
        $on = $this->workflow()['on'] ?? null;
        $this->assertIsArray($on);
        $this->assertSame(['workflow_run', 'workflow_dispatch'], array_keys($on));
        $this->assertSame(['workflows' => ['Release packages'], 'types' => ['completed']], $on['workflow_run']);
        $by = [];
        foreach ($this->steps() as $step) {
            if (preg_match('/ftp|reinstall\.sh/i', Yaml::dump($step, 6)) === 1) {
                $this->assertMatchesRegularExpression("/^\\$\\{\\{ (always\\(\\) && )?inputs\\.method == 'reinstall' \\}\\}$/", $this->text($step, 'if'));
                $by[] = $this->text($step, 'name');
            }
        }
        $this->assertCount(3, $by, 'verify, install and clean');
        $file = $this->file('.github/workflows/deploy-demo.yml');
        $this->assertStringNotContainsString('mirror', $file, 'no upload file by file');
        $this->assertDoesNotMatchRegularExpression('/demo-dev|DEMO_DEV/', $file);
    }

    public function test_a_new_installation_is_started_by_hand_for_one_demo_and_always_cleans_up(): void
    {
        $on = $this->workflow()['on'] ?? null;
        $this->assertIsArray($on);
        $this->assertIsArray($on['workflow_dispatch']);
        $inputs = $on['workflow_dispatch']['inputs'] ?? null;
        $this->assertIsArray($inputs);
        $this->assertSame(['self', '-'], array_column($inputs, 'default'), 'nobody installs anew by accident');
        $steps = $this->steps();
        preg_match_all('/reinstall\.sh (\w+)/', implode("\n", array_map(fn (array $step): string => $this->text($step, 'run'), $steps)), $scripts);
        $this->assertSame(['verify', 'install', 'clean'], $scripts[1]);
        foreach ($steps as $step) {
            $run = $this->text($step, 'run');
            $this->assertStringNotContainsString('${{', $run, 'values reach a script through its environment');
            if (str_contains($run, 'reinstall.sh clean')) {
                $this->assertStringContainsString('always()', $this->text($step, 'if'));
            }
            if (str_contains($run, 'reinstall.sh verify')) {
                $this->assertStringNotContainsString('secrets.', Yaml::dump($step, 6), 'no secret before the signature is checked');
            }
            if (isset($step['uses'])) {
                $this->assertMatchesRegularExpression('/@[0-9a-f]{40}$/', $this->text($step, 'uses'), 'beside the secrets only a pinned action');
            }
        }
        $script = $this->file('tests/ci/demo/reinstall.sh');
        foreach (['set ftp:ssl-force true', 'set ftp:ssl-protect-data true', 'set ssl:verify-certificate true', 'ks_minisign_verify('] as $part) {
            $this->assertStringContainsString($part, $script);
        }
        $this->assertDoesNotMatchRegularExpression('/--insecure|curl -k|verify-certificate (no|false)|set -x/', $script);
        preg_match_all('/^rm .*$/m', $script, $removed);
        $this->assertSame(['rm -f public/kasmin-start-${id}.php', 'rm -r -f .kasmin-setup-${id}'], $removed[0], 'only what it uploaded');
        $this->assertStringContainsString('"tests/*"', $this->file('tests/ci/pack.sh'), 'the start file is not part of a release');
    }

    public function test_the_package_is_installed_with_the_settings_of_a_demo(): void
    {
        file_put_contents($this->root.'/.htaccess', "AddHandler php83-cgi .php\n"); // what a hoster may have put there
        mkdir($this->root.'/public/.well-known');
        $this->assertSame(['phase' => 'download', 'percent' => 0], $this->call('check'));
        $state = \ks_state_read($this->work);
        $zip = \KASMIN_DOWNLOAD_PREFIX.'v1.2.0/kasmin-v1.2.0.zip';
        $this->assertSame(['zip' => $zip, 'sha' => $zip.'.sha256', 'sig' => $zip.'.minisig', 'name' => 'kasmin-v1.2.0.zip', 'allow_unsigned' => false], $state['source'] ?? null);
        $this->assertStringNotContainsString(self::SETTINGS['db_password'], (string) json_encode($state));

        $this->assertSame('unpacked', $this->call('step')['phase'], 'the request ends before anything is moved');
        $this->assertFileDoesNotExist($this->root.'/VERSION');
        $this->assertSame(['phase' => 'done', 'percent' => 100], $this->call('step'));
        $this->assertSame(['phase' => 'done', 'percent' => 100], $this->call('step'), 'a lost answer is asked for again');
        foreach (['VERSION', 'public/index.php', 'public/.htaccess', 'storage/framework/sessions', 'public/kasmin-start-'.self::ID.'.php'] as $file) {
            $this->assertFileExists($this->root.'/'.$file);
        }
        $this->assertStringContainsString('AddHandler php83-cgi', (string) file_get_contents($this->root.'/.htaccess'));

        $env = Dotenv::parse((string) file_get_contents($this->root.'/.env'));
        $expected = ['APP_ENV' => 'demo', 'APP_DEBUG' => 'false', 'APP_URL' => self::SETTINGS['url'], 'APP_KEY' => self::SETTINGS['app_key'], 'APP_NAME' => 'Kasmin Demo', 'APP_LOCALE' => 'de', 'DB_CONNECTION' => 'mysql', 'DB_PASSWORD' => self::SETTINGS['db_password'],
            'DB_PREFIX' => '', 'SESSION_SECURE_COOKIE' => 'true', 'MAIL_SCHEME' => 'smtps', 'MAIL_PASSWORD' => self::SETTINGS['mail_password'], 'KASMIN_HOOK_TOKEN' => self::SETTINGS['hook_token'], 'KASMIN_DEMO_LOCALE' => 'de'];
        $this->assertSame($expected, array_intersect_key(array_replace($expected, $env), $expected));
        $this->assertArrayNotHasKey('KASMIN_INSTALL_TOKEN', $env);
        $this->assertSame(1, preg_match_all('/^APP_KEY=/m', (string) file_get_contents($this->root.'/.env')), 'the first line of a name counts');
        $this->assertSame(0600, fileperms($this->root.'/.env') & 0777);
    }

    /** @param list<string> $tables */
    #[DataProvider('occupied')]
    public function test_what_is_not_empty_is_refused_and_stays_as_it_is(?string $file, array $tables, string $message): void
    {
        if ($file !== null) {
            file_put_contents($this->root.'/'.$file, 'somebody else');
        }
        $before = $this->files();
        try {
            \demo_start($this->root, self::ID, 'check', self::SETTINGS, fn (): array => $tables);
            $this->fail('not refused');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }
        $this->assertSame($before, $this->files());
    }

    /** @return array<string, array{?string, list<string>, string}> */
    public static function occupied(): array
    {
        return [
            'a file in the web space' => ['wp-config.php', [], 'contains wp-config.php'],
            'a file in public' => ['public/index.html', [], 'public is not empty: index.html'],
            'an installed Kasmin' => ['.env', [], 'contains .env'],
            'a table' => [null, ['people'], 'database is not empty: 1 tables (people'],
        ];
    }

    public function test_something_that_came_during_the_download_stops_it_as_well(): void
    {
        $this->call('check');
        $this->call('step');
        file_put_contents($this->root.'/new.txt', 'x');
        try {
            $this->call('step');
            $this->fail('not refused');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('contains new.txt', $e->getMessage());
        }
        $this->assertFileDoesNotExist($this->root.'/VERSION');

        unlink($this->root.'/new.txt');
        \ks_state_write($this->work, ['phase' => 'moving'] + \ks_state_read($this->work));
        $this->expectExceptionMessage('Empty the web space and start again');
        $this->call('step');
    }

    public function test_a_damaged_package_is_named(): void
    {
        $this->call('check');
        $this->expectExceptionMessage('These files are not as in the package: app/a.php');
        for ($i = 0; $i < 2; $i++) {
            $this->call('step', ['app/a.php' => 'another content than in the list']);
        }
    }

    public function test_the_rest_of_a_killed_run_is_removed_and_nothing_else(): void
    {
        $old = str_repeat('ab', 16);
        mkdir($this->root.'/.kasmin-setup-'.$old.'/unpack', 0700, true);
        touch($this->root.'/public/kasmin-start-'.$old.'.php');
        mkdir($this->root.'/.kasmin-setup-0123456789abcdef'); // of a person who uses the set-up script
        $this->call('check');
        $this->assertSame(['.kasmin-setup-0123456789abcdef', '.kasmin-setup-'.self::ID, 'public'], array_values(array_diff((array) scandir($this->root), ['.', '..'])));
        $this->assertSame(['kasmin-start-'.self::ID.'.php'], array_values(array_diff((array) scandir($this->root.'/public'), ['.', '..'])));

        // While a request of that run is still at work, nothing is removed; it is told to stop.
        $lock = fopen($this->work.'/lock', 'c');
        $this->assertIsResource($lock);
        $this->assertTrue(flock($lock, LOCK_EX));
        $this->assertFalse(\demo_remove($this->work, 0));
        $this->assertFileExists($this->work.'/stop');
        $this->assertSame('download', $this->call('step', slow: true)['phase'], 'a stopped run does one piece at most');
        flock($lock, LOCK_UN);
        $this->assertTrue(\demo_remove($this->work, 0));
        $this->assertDirectoryDoesNotExist($this->work);
    }

    public function test_settings_that_are_missing_or_wrong_are_refused(): void
    {
        foreach ([['hook_token' => ''], ['tag' => 'v1.2.0-rc.1'], ['tag' => 'v1.2.0/../x'], ['locale' => 'fr'], ['db_password' => "a\nAPP_DEBUG=true"]] as $wrong) {
            try {
                \demo_settings($wrong + self::SETTINGS);
                $this->fail('accepted: '.json_encode($wrong));
            } catch (RuntimeException $e) {
                $this->assertStringNotContainsString('APP_DEBUG', $e->getMessage());
            }
        }
        $this->expectExceptionMessage('Nothing was checked yet');
        $this->call('step');
    }

    /**
     * One request; the package comes from memory instead of GitHub, its signature is the business of SignedUpdateTest and SetupScriptTest.
     *
     * @param  array<string, string>  $damage
     * @return array{phase: string, percent: int}
     */
    private function call(string $action, array $damage = [], bool $slow = false): array
    {
        $bytes = $this->package($damage);
        $size = $slow ? 100 : strlen($bytes);
        $range = fn (string $url, int $from): array => [206, substr($bytes, $from, $size), strlen($bytes)];

        return \demo_start($this->root, self::ID, $action, self::SETTINGS, fn (): array => [], fn (array $job): array => \ks_job_step($job, $range, null, fn (): null => null));
    }

    /** @param array<string, string> $damage */
    private function package(array $damage): string
    {
        $files = ['.htaccess' => "# kasmin-managed\n", 'VERSION' => "1.2.0\n", 'app/a.php' => '<?php', 'public/index.php' => '<?php', 'public/.htaccess' => 'x', '.env.example' => $this->file('.env.example')];
        $list = '';
        foreach ($files as $name => $content) {
            $list .= hash('sha256', $content).'  ./'.$name."\n";
        }
        $path = $this->root.'-package.zip';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ([...$files, \KASMIN_MANIFEST => $list, ...$damage] as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();
        $bytes = (string) file_get_contents($path);
        unlink($path);

        return $bytes;
    }

    /** @return list<string> */
    private function files(): array
    {
        $files = [];
        foreach (['', '/public', '/.kasmin-setup-'.self::ID] as $folder) {
            foreach (array_diff((array) scandir($this->root.$folder), ['.', '..']) as $name) {
                $files[] = $folder.'/'.$name;
            }
        }

        return $files;
    }

    private function file(string $path): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3).'/'.$path);
    }

    /** @return array<array-key, mixed> */
    private function workflow(): array
    {
        $workflow = Yaml::parse($this->file('.github/workflows/deploy-demo.yml'));
        $this->assertIsArray($workflow);

        return $workflow;
    }

    /** @return list<array<array-key, mixed>> the steps of all jobs */
    private function steps(): array
    {
        $steps = [];
        foreach ((array) ($this->workflow()['jobs'] ?? []) as $job) {
            foreach (is_array($job) && is_array($job['steps'] ?? null) ? $job['steps'] : [] as $step) {
                $this->assertIsArray($step);
                $steps[] = $step;
            }
        }

        return $steps;
    }

    /** @param array<array-key, mixed> $step */
    private function text(array $step, string $key): string
    {
        return is_string($step[$key] ?? null) ? $step[$key] : '';
    }
}
