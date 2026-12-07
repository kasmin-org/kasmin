<?php

namespace App\Support\Files;

use Illuminate\Filesystem\LocalFilesystemAdapter;
use Illuminate\Support\Facades\Storage;

/**
 * Paths of stored files (security review of the uploads, 12/2026).
 *
 * A stored path in a form comes from the browser (the state of an upload field can be changed), and the private disk also
 * holds the backups, the receipts and the files of other records. So every upload field accepts only a new upload or a file
 * of its own record (App\Filament\Support\Uploads), and whatever reads, serves, mails or deletes a stored file checks with
 * this class first that the path lies in the folder of its kind (defence in depth, also for paths saved before).
 */
final class StoredFiles
{
    /**
     * Whether the path names a file inside one of the folders: relative, below the folder, without "." or ".." parts, empty
     * parts, backslashes or control characters. Says nothing about whether the file exists.
     *
     * @param  string|list<string>  $folders
     */
    public static function isIn(mixed $path, string|array $folders): bool
    {
        if (! is_string($path) || $path === '' || strlen($path) > 1024 || preg_match('/[\\\\\x00-\x1F\x7F]/', $path) === 1) {
            return false;
        }
        foreach ((array) $folders as $folder) {
            $folder = trim($folder, '/');
            if ($folder === '' || ! str_starts_with($path, $folder.'/')) {
                continue;
            }
            $parts = explode('/', substr($path, strlen($folder) + 1));
            if (array_filter($parts, fn (string $part): bool => in_array($part, ['', '.', '..'], true)) === []) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the file may be read, served or mailed: inside one of the folders and there – on a local disk really inside
     * (a symbolic link that leads out of the folder does not count).
     *
     * @param  string|list<string>  $folders
     */
    public static function usable(mixed $path, string|array $folders, string $disk = 'local'): bool
    {
        if (! is_string($path) || ! self::isIn($path, $folders)) {
            return false;
        }
        $storage = Storage::disk($disk);
        if (! $storage->exists($path)) {
            return false;
        }
        if (! $storage instanceof LocalFilesystemAdapter) {
            return true;
        }
        $real = realpath($storage->path($path));
        foreach ((array) $folders as $folder) {
            $base = realpath($storage->path(trim($folder, '/')));
            if ($real !== false && $base !== false && str_starts_with($real, $base.DIRECTORY_SEPARATOR)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Deletes the file when it lies inside one of the folders – never another file (a backup, the receipt of another record).
     *
     * @param  string|list<string>  $folders
     */
    public static function delete(mixed $path, string|array $folders, string $disk = 'local'): bool
    {
        return is_string($path) && self::isIn($path, $folders) && Storage::disk($disk)->delete($path);
    }
}
