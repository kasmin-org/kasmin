<?php

namespace App\Support\Install;

use App\Support\System\EnvFile;
use Illuminate\Support\Facades\File;

/**
 * One-time token of the web installer /install (0.46.2). Between unpacking Kasmin (the .env with the database access
 * exists already) and the first visit of the person installing, anyone who knows the address could otherwise create the
 * organisation and make themselves the first administrator.
 *
 * Where the token comes from, the first one counts:
 * 1. KASMIN_INSTALL_TOKEN in .env – the set-up script writes it and shows the link /install?token=…; in Docker the
 *    variable of the container.
 * 2. Otherwise Kasmin creates one in storage/app/private/install-token.txt – readable via FTP or the file manager of
 *    the hoster (never over HTTP: storage is not public), and printed by the container at its start.
 * After the installation the file is deleted and the line KASMIN_INSTALL_TOKEN is removed from .env (0.47.1, review 0.46.2 /
 * 3B: a token that opens nothing any more need not lie around); /install is closed anyway once Kasmin is installed.
 */
class InstallToken
{
    public const SESSION_KEY = 'install_token';

    public static function file(): string
    {
        return storage_path('app/private/install-token.txt');
    }

    /** The token that opens /install (created on the first call when none is configured). */
    public function expected(): string
    {
        $configured = trim((string) config('kasmin.install_token'));
        if ($configured !== '') {
            return $configured;
        }
        $file = self::file();
        $token = is_file($file) ? trim((string) file_get_contents($file)) : '';
        if ($token === '') {
            File::ensureDirectoryExists(dirname($file), 0700);
            $token = bin2hex(random_bytes(16));
            File::put($file, $token."\n");
            @chmod($file, 0600);
        }

        return $token;
    }

    public function valid(?string $given): bool
    {
        $given = trim((string) $given);

        return $given !== '' && hash_equals($this->expected(), $given);
    }

    /** Whether the token comes from the configuration (set-up script, container) rather than from the file. */
    public function configured(): bool
    {
        return trim((string) config('kasmin.install_token')) !== '';
    }

    public function link(): string
    {
        return url('/install?token='.$this->expected());
    }

    /** After the installation: the file and the line in .env are no longer needed (the other lines of .env stay as they are). */
    public function forget(?EnvFile $env = null): void
    {
        @unlink(self::file());
        ($env ?? EnvFile::ofInstallation())->remove('KASMIN_INSTALL_TOKEN');
    }
}
