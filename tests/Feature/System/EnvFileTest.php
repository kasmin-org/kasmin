<?php

namespace Tests\Feature\System;

use App\Support\System\EnvFile;
use App\Support\System\EnvUpgrade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Review before 0.47.1: the file .env holds the secrets of an installation (APP_KEY, the password of the database, of the
 * mail account). EnvFile changes it without a shell – it must never make it readable for more people, never replace it
 * when it was made read-only on purpose, keep a link (symlink) and its owner, and never lose a change made at the same time.
 */
class EnvFileTest extends TestCase
{
    private string $dir;

    private string $env;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/kasmin-envfile-test-'.Str::random(8);
        File::ensureDirectoryExists($this->dir);
        $this->env = $this->dir.'/.env';
    }

    protected function tearDown(): void
    {
        EnvFile::$beforeReplace = null;
        EnvFile::$ownerUsing = null;
        @chmod($this->dir, 0750);
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private static function mode(string $file): string
    {
        return substr(sprintf('%o', fileperms($file)), -4);
    }

    private static function root(): bool
    {
        return function_exists('posix_geteuid') && posix_geteuid() === 0;
    }

    public function test_the_secrets_are_never_in_a_file_that_more_people_may_read(): void
    {
        file_put_contents($this->env, "APP_KEY=base64:c2VjcmV0\nKASMIN_INSTALL_TOKEN=abc\n");
        chmod($this->env, 0600);
        $seen = [];
        EnvFile::$beforeReplace = function (string $temp) use (&$seen): void {
            $seen = [self::mode($temp), (string) file_get_contents($temp)];
        };
        $umask = umask(0022); // the usual default of a web host: new files readable by everybody
        try {
            $this->assertTrue((new EnvFile($this->env))->remove('KASMIN_INSTALL_TOKEN'));
        } finally {
            umask($umask);
        }
        $this->assertSame(['0600', "APP_KEY=base64:c2VjcmV0\n"], $seen, 'the content goes only into a file with the permissions of .env');
        $this->assertSame('0600', self::mode($this->env));
        $this->assertSame([], glob($this->dir.'/.env.kasmin-*'));
    }

    public function test_a_linked_env_file_stays_a_link_and_its_target_is_changed(): void
    {
        File::ensureDirectoryExists($this->dir.'/shared');
        file_put_contents($this->dir.'/shared/kasmin.env', "APP_KEY=base64:c2VjcmV0\nLOG_LEVEL=debug\n");
        symlink($this->dir.'/shared/kasmin.env', $this->env);

        $this->assertSame([['name' => 'LOG_LEVEL', 'from' => 'debug', 'to' => 'warning']], (new EnvFile($this->env))->replaceExact(['LOG_LEVEL' => ['debug', 'warning']]));
        $this->assertTrue(is_link($this->env), 'the link of a deployment stays');
        $this->assertSame("APP_KEY=base64:c2VjcmV0\nLOG_LEVEL=warning\n", file_get_contents($this->dir.'/shared/kasmin.env'));
        $this->assertSame([], glob($this->dir.'/.env.kasmin-*'));
        $this->assertSame([], glob($this->dir.'/shared/kasmin.env.kasmin-*'));
    }

    public function test_a_read_only_env_file_is_left_alone_even_in_a_writable_folder(): void
    {
        if (self::root()) {
            $this->markTestSkipped('root may write any file');
        }
        file_put_contents($this->env, "LOG_LEVEL=debug\nKASMIN_INSTALL_TOKEN=abc\n");
        chmod($this->env, 0440); // made read-only on purpose; the folder stays writable
        $file = new EnvFile($this->env);

        $this->assertSame([], $file->replaceExact(['LOG_LEVEL' => ['debug', 'warning']]));
        $this->assertFalse($file->remove('KASMIN_INSTALL_TOKEN'));
        $this->assertSame("LOG_LEVEL=debug\nKASMIN_INSTALL_TOKEN=abc\n", file_get_contents($this->env));
        $this->assertSame('0440', self::mode($this->env));
    }

    public function test_a_file_of_another_owner_is_written_in_place_so_that_owner_and_group_stay(): void
    {
        file_put_contents($this->env, "APP_KEY=base64:c2VjcmV0\nKASMIN_INSTALL_TOKEN=abc\n");
        chmod($this->env, 0660);
        $inode = fileinode($this->env);
        $real = (string) realpath($this->env);
        // As if .env belonged to the FTP user and PHP ran as another user of its group: a new file would belong to PHP.
        EnvFile::$ownerUsing = fn (string $file): array => $file === $real ? [(int) fileowner($file) + 1, (int) filegroup($file)] : [(int) fileowner($file), (int) filegroup($file)];

        $this->assertTrue((new EnvFile($this->env))->remove('KASMIN_INSTALL_TOKEN'));
        $this->assertSame("APP_KEY=base64:c2VjcmV0\n", file_get_contents($this->env));
        $this->assertSame($inode, fileinode($this->env), 'the same file (owner and group stay), not a new one');
        $this->assertSame('0660', self::mode($this->env));
        $this->assertSame([], glob($this->dir.'/.env.kasmin-*'));
    }

    public function test_a_change_made_at_the_same_time_is_not_lost(): void
    {
        file_put_contents($this->env, "APP_KEY=base64:c2VjcmV0\nKASMIN_INSTALL_TOKEN=abc\n");
        $ready = $this->dir.'/ready';
        // Another request (the cron job, the installer) that changes .env under the same lock: it reads, waits, writes.
        $other = new Process([PHP_BINARY, '-r', '$l = fopen($argv[1], "c"); flock($l, LOCK_EX); $c = file_get_contents($argv[2]); touch($argv[3]);'
            .' usleep(1500000); file_put_contents($argv[2], $c."MAIL_PASSWORD=x\n"); flock($l, LOCK_UN);', EnvFile::lockFile(), $this->env, $ready]);
        $other->start();
        $deadline = microtime(true) + 10;
        while (! is_file($ready) && microtime(true) < $deadline) {
            Sleep::usleep(20000);
        }
        $this->assertFileExists($ready);

        $this->assertTrue((new EnvFile($this->env))->remove('KASMIN_INSTALL_TOKEN'));
        $other->wait();
        $this->assertSame("APP_KEY=base64:c2VjcmV0\nMAIL_PASSWORD=x\n", file_get_contents($this->env), 'both changes are in the file');
    }

    public function test_a_pattern_that_fails_never_empties_the_file(): void
    {
        // Long lines, and PCRE gives up (backtrack limit): preg_replace_callback() answers null, which became an empty file.
        $env = "LOG_STACK=single\nAPP_KEY=base64:c2VjcmV0\n".str_repeat('LOG_LEVEL=debug'.str_repeat(' ', 2000)."x\n", 50);
        file_put_contents($this->env, $env);
        $jit = (string) ini_get('pcre.jit');
        $limit = (string) ini_get('pcre.backtrack_limit');
        ini_set('pcre.jit', '0');
        ini_set('pcre.backtrack_limit', '1000');
        try {
            $changed = (new EnvFile($this->env))->replaceExact(EnvUpgrade::LOG_DEFAULTS);
        } finally {
            ini_set('pcre.jit', $jit);
            ini_set('pcre.backtrack_limit', $limit);
        }
        $this->assertSame([], $changed);
        $this->assertSame($env, file_get_contents($this->env), 'nothing written');
    }
}
