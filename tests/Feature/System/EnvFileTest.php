<?php

namespace Tests\Feature\System;

use App\Support\System\EnvFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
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
        @chmod($this->dir, 0750);
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private static function mode(string $file): string
    {
        return substr(sprintf('%o', fileperms($file)), -4);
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
}
