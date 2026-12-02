<?php

namespace App\Support\System;

/**
 * Small, careful changes of the file .env of an installation (0.47.1) – without a shell, by Kasmin itself. Only whole lines
 * of one variable are touched; every other byte of the file stays as it was (comments, order, empty lines, line endings,
 * the other values). The file is written to a new file next to it and renamed over the old one, so that a request that
 * reads it in the same moment gets either the old or the new file, never half of one; its permissions are kept.
 */
class EnvFile
{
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
        $content = $this->read();
        if ($content === null) {
            return [];
        }
        $done = [];
        foreach ($changes as $name => [$old, $new]) {
            // NAME=old, NAME="old" or NAME='old' as a whole line; the line ending (\n or \r\n) stays.
            $pattern = '/^('.preg_quote($name, '/').'[ \t]*=[ \t]*)(["\']?)'.preg_quote($old, '/').'\2([ \t]*)(?=\r?$)/m';
            $content = (string) preg_replace_callback($pattern, function (array $m) use ($name, $old, $new, &$done) {
                $done[$name] = ['name' => $name, 'from' => $old, 'to' => $new];

                return $m[1].$m[2].$new.$m[2].$m[3];
            }, $content);
        }

        return $done !== [] && $this->write($content) ? array_values($done) : [];
    }

    /** Removes every line that sets the variable (with its line break). Returns whether there was one. */
    public function remove(string $name): bool
    {
        $content = $this->read();
        if ($content === null) {
            return false;
        }
        $new = (string) preg_replace('/^'.preg_quote($name, '/').'[ \t]*=.*(?:\r?\n|\r?$)/m', '', $content, -1, $count);

        return $count > 0 && $this->write($new);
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
        $mode = @fileperms($this->path);
        $temp = $this->path.'.kasmin-'.bin2hex(random_bytes(4));
        if (@file_put_contents($temp, $content, LOCK_EX) === strlen($content)) {
            if ($mode !== false) {
                @chmod($temp, $mode & 0777);
            }
            if (@rename($temp, $this->path)) {
                return true;
            }
        }
        @unlink($temp);

        // The folder may not be writable while the file is: then the file itself, under a lock.
        return is_writable($this->path) && @file_put_contents($this->path, $content, LOCK_EX) === strlen($content);
    }
}
