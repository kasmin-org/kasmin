<?php

namespace App\Support\System;

use Closure;

/**
 * Small, careful changes of the file .env of an installation (0.47.1) – without a shell, by Kasmin itself. Only whole lines
 * of one variable are touched; every other byte of the file stays as it was (comments, order, empty lines, line endings,
 * the other values). The file is written to a new file next to it and renamed over the old one, so that a request that
 * reads it in the same moment gets either the old or the new file, never half of one; its permissions are kept – the new
 * file has them before the content is written into it, so the secrets of .env are never readable for more people. A link
 * stays a link, a read-only file stays unchanged, and a file of another user (or group) is written in place, so that its
 * owner stays.
 */
class EnvFile
{
    /** Tests: called with the new file while it holds the new content, right before it replaces .env. */
    public static ?Closure $beforeReplace = null;

    /** Tests: user and group of a file, [uid, gid] (otherwise fileowner() and filegroup()). */
    public static ?Closure $ownerUsing = null;

    public function __construct(private readonly string $path) {}

    public static function ofInstallation(): self
    {
        return new self(app()->environmentFilePath());
    }

    public function path(): string
    {
        return $this->path;
    }

    public function exists(): bool
    {
        return is_file($this->path);
    }

    /**
     * Replaces values, but only where a variable has exactly the given old value (also in quotes): NAME => [old, new].
     * Any other value – also one that differs only in upper and lower case – stays. Returns what was changed.
     *
     * @param  array<string, array{0: string, 1: string}>  $changes
     * @return list<array{name: string, from: string, to: string}>
     */
    public function replaceExact(array $changes): array
    {
        return $this->locked(function () use ($changes): array {
            $content = $this->read();
            if ($content === null) {
                return [];
            }
            $done = [];
            foreach ($changes as $name => [$old, $new]) {
                // NAME=old, NAME="old" or NAME='old' as a whole line; the line ending (\n or \r\n) stays.
                $pattern = '/^('.preg_quote($name, '/').'[ \t]*=[ \t]*)(["\']?)'.preg_quote($old, '/').'\2([ \t]*)(?=\r?$)/m';
                $content = preg_replace_callback($pattern, function (array $m) use ($name, $old, $new, &$done) {
                    $done[$name] = ['name' => $name, 'from' => $old, 'to' => $new];

                    return $m[1].$m[2].$new.$m[2].$m[3];
                }, $content);
                if ($content === null) {
                    return []; // PCRE gave up (a very long line): never write what is left – that was an empty file
                }
            }

            return $done !== [] && $this->write($content) ? array_values($done) : [];
        });
    }

    /**
     * Sets a variable to a value (96A: DB_PREFIX, chosen in the installer): the first line that sets it is replaced, further
     * ones are removed; without one, a line is added at the end. Only for plain values (letters, digits, "_", "-", "."), which
     * need no quotes. Returns whether the file was written.
     */
    public function set(string $name, string $value): bool
    {
        if (preg_match('/^[A-Za-z0-9_.-]*$/D', $value) !== 1) { // D: a line break at the end is no plain value either
            return false;
        }

        return $this->locked(function () use ($name, $value): bool {
            $content = $this->read();
            if ($content === null) {
                return false;
            }
            $first = true;
            $new = preg_replace_callback('/^'.preg_quote($name, '/').'[ \t]*=[^\r\n]*(?:\r?\n|\r?$)/m', function (array $m) use ($name, $value, &$first): string {
                if (! $first) {
                    return '';
                }
                $first = false;
                $ending = preg_match('/\r?\n$/', $m[0], $e) === 1 ? $e[0] : '';

                return $name.'='.$value.$ending;
            }, $content);
            if ($new === null) {
                return false;
            }
            if ($first) {
                $new = $content.($content === '' || str_ends_with($content, "\n") ? '' : "\n").$name.'='.$value."\n";
            }

            return $this->write($new);
        });
    }

    /** Removes every line that sets the variable (with its line break). Returns whether there was one. */
    public function remove(string $name): bool
    {
        return $this->locked(function () use ($name): bool {
            $content = $this->read();
            if ($content === null) {
                return false;
            }
            $new = preg_replace('/^'.preg_quote($name, '/').'[ \t]*=.*(?:\r?\n|\r?$)/m', '', $content, -1, $count);

            return $new !== null && $count > 0 && $this->write($new);
        });
    }

    /**
     * The lock of every change of .env (review before 0.47.1): the cron job, an update in the browser and the installer may
     * change it at the same moment – each reads the file and writes it back whole, so without the lock one of them would
     * write back what it read before the other one's change, and that change would be lost.
     */
    public static function lockFile(): string
    {
        return storage_path('framework/kasmin-env.lock');
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $change
     * @return T
     */
    private function locked(Closure $change): mixed
    {
        $lock = @fopen(self::lockFile(), 'c');
        if ($lock === false) {
            return $change(); // storage is not writable: Kasmin hardly works then; the change is still made, as before
        }
        try {
            flock($lock, LOCK_EX);

            return $change();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** Whether a line sets the variable (comments do not count). */
    public function has(string $name): bool
    {
        return preg_match('/^'.preg_quote($name, '/').'[ \t]*=/m', (string) $this->read()) === 1;
    }

    private function read(): ?string
    {
        if (! is_file($this->path) || ! is_readable($this->path)) {
            return null;
        }
        $content = file_get_contents($this->path);

        return $content === false ? null : $content;
    }

    private function write(string $content): bool
    {
        // Review before 0.47.1: a link (a deployment that keeps .env in a shared folder) stays a link – the file it points to
        // is changed; and a file made read-only on purpose stays as it is (the rename below would replace it all the same).
        $path = realpath($this->path);
        if ($path === false || ! is_writable($path)) {
            return false;
        }
        $mode = @fileperms($path);
        $temp = $path.'.kasmin-'.bin2hex(random_bytes(8));
        // The new file gets the permissions of .env while it is still empty – created with the umask of the web host (often
        // readable by everybody) and filled at once, the secrets in it were readable by others for a moment, and for good if
        // the request ended before the rename. 'x': never a file that is there already.
        $handle = $mode === false ? false : @fopen($temp, 'x');
        if ($handle !== false) {
            // Owner and group stay: a new file belongs to the user of PHP. Where .env belongs to another one (the FTP user, a
            // group through which the web server reads it), the file itself is written below.
            $owner = $this->owner($path);
            if ($this->owner($temp)[1] !== $owner[1] && $owner[1] !== false) {
                @chgrp($temp, $owner[1]);
            }
            $written = $this->owner($temp) === $owner && @chmod($temp, $mode & 0777) && @fwrite($handle, $content) === strlen($content) && @fflush($handle);
            @fclose($handle);
            if ($written && self::$beforeReplace !== null) {
                (self::$beforeReplace)($temp);
            }
            if ($written && @rename($temp, $path)) {
                return true;
            }
            @unlink($temp);
        }

        // The folder may not be writable while the file is, or the file belongs to another user: the file itself, under a lock.
        return @file_put_contents($path, $content, LOCK_EX) === strlen($content);
    }

    /** @return array{0: int|false, 1: int|false} user and group of a file */
    private function owner(string $file): array
    {
        clearstatcache(true, $file);

        return self::$ownerUsing !== null ? (self::$ownerUsing)($file) : [@fileowner($file), @filegroup($file)];
    }
}
