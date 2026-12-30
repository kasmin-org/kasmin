<?php

namespace App\Support\System;

use Throwable;

/**
 * Whether the process of a run of the cron job still lives. A sign of life in the database cannot tell: a task can be silent
 * for as long as it takes (a backup that is sent off the server, a download of an update) when it runs in the call itself.
 * So each run holds an exclusive file lock (flock) until it ends. The operating system releases it when the process goes –
 * also when the web server kills it, when nothing of PHP runs any more. Commands the run has started inherit the lock: while
 * one of them still works, the run counts as alive.
 *
 * Only trusted where it can be: a file system on which a second open of the file is not refused (some network file systems)
 * gets no lock at all, and a run is only judged on the computer it ran on (a shared file system may keep locks per
 * computer). Where nothing can be said, the run counts as possibly alive and the times of its mark decide, as before.
 */
final class RunLiveness
{
    /** @param  resource  $handle */
    private function __construct(private $handle, private readonly string $id) {}

    /** Holds the lock for this run, or null where the file system cannot be trusted with it. */
    public static function hold(string $id): ?self
    {
        try {
            $directory = self::directory();
            if (! is_dir($directory)) {
                @mkdir($directory, 0775, true);
            }
            $handle = @fopen(self::file($id), 'c');
            if ($handle === false) {
                return null;
            }
            // A second open of the same file must be refused, else flock says nothing here.
            if (flock($handle, LOCK_EX | LOCK_NB) && self::locked($id) === true) {
                return new self($handle, $id);
            }
            fclose($handle);
            @unlink(self::file($id));
        } catch (Throwable) {
            // without the lock the times decide
        }

        return null;
    }

    /** The name of this computer, stored with the mark of a run. */
    public static function host(): string
    {
        return (string) gethostname();
    }

    /**
     * Whether the process of the run lives: its file is there, on this computer, and somebody holds its lock (true) or
     * nobody does (false). Null: nothing can be said.
     */
    public static function alive(string $id, string $host): ?bool
    {
        return $host === self::host() ? self::locked($id) : null;
    }

    /** Removes the file of a run that has ended. */
    public static function forget(string $id): void
    {
        if (self::valid($id)) {
            @unlink(self::file($id));
        }
    }

    public function release(): void
    {
        self::forget($this->id);
        if (is_resource($this->handle)) {
            flock($this->handle, LOCK_UN);
            fclose($this->handle);
        }
    }

    /** Whether somebody holds the lock of the run; null: there is no such file, or it cannot be asked. */
    private static function locked(string $id): ?bool
    {
        if (! self::valid($id)) {
            return null;
        }
        $handle = @fopen(self::file($id), 'r');
        if ($handle === false) {
            return null;
        }
        // A shared lock: several who ask at the same moment do not get in each other's way.
        $free = flock($handle, LOCK_SH | LOCK_NB, $wouldBlock);
        if ($free) {
            flock($handle, LOCK_UN);
        }
        fclose($handle);

        return $free ? false : ($wouldBlock === 1 ? true : null);
    }

    private static function valid(string $id): bool
    {
        return preg_match('/^[A-Za-z0-9]{1,40}$/', $id) === 1;
    }

    private static function directory(): string
    {
        return storage_path('framework/cron');
    }

    private static function file(string $id): string
    {
        return self::directory().'/'.$id.'.lock';
    }
}
