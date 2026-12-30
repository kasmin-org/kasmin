<?php

namespace App\Support\Install;

use Illuminate\Session\FileSessionHandler;

/**
 * The sessions of the installer. Laravel reads the whole session when a request begins and writes the whole of it at the end, and the last one
 * wins. In step 6 a request can take 25 seconds: what the person changes meanwhile in another step or window would be undone. So this handler
 * writes only what the request itself has changed, into the session as it is by then – with the file locked, so that nothing comes in between.
 */
final class InstallSessionHandler extends FileSessionHandler
{
    private ?string $id = null;

    /** @var array<array-key, mixed> the session as this request has read or last written it */
    private array $known = [];

    public function read($sessionId): string
    {
        $data = (string) parent::read($sessionId);
        [$this->id, $this->known] = [$sessionId, self::decoded($data) ?? []];

        return $data;
    }

    public function write($sessionId, $data): bool
    {
        $mine = self::decoded($data);
        $file = $mine === null || $this->id !== $sessionId ? false : @fopen($this->path.'/'.$sessionId, 'c+');
        if ($file === false) {
            [$this->id, $this->known] = [$sessionId, $mine ?? []];

            return parent::write($sessionId, $data); // a new session
        }
        try {
            flock($file, LOCK_EX);
            // One that has ended does not come back with what it held.
            $now = (fstat($file)['mtime'] ?? 0) < now()->getTimestamp() - $this->minutes * 60 ? [] : self::decoded((string) stream_get_contents($file)) ?? [];
            $text = json_encode(self::merged($this->known, $mine, $now), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
            rewind($file);
            ftruncate($file, 0);
            fwrite($file, $text);
            fflush($file);
        } finally {
            fclose($file); // releases the lock
        }
        $this->known = $mine; // what is written next is compared with what this request knows, not with what others have added

        return true;
    }

    /**
     * After the installation: the sessions of other and abandoned browsers hold names, an address and the encrypted password of a mailbox, and lead
     * nowhere any more. A request of such a browser that is still running reads or writes a file that is gone, which does no harm: the installer is
     * closed. The session of the browser that installs stays – its last page is in it.
     */
    public static function forgetOthers(?string $current): void
    {
        $dir = config()->string('session.files');
        foreach (is_dir($dir) ? (array) scandir($dir) : [] as $name) {
            if (preg_match('/^[A-Za-z0-9]{40}$/D', (string) $name) === 1 && $name !== $current) {
                @unlink($dir.'/'.$name);
            }
        }
    }

    /**
     * The session as it is stored now, also with what other requests have changed.
     *
     * @return array<array-key, mixed>
     */
    public function current(string $sessionId): array
    {
        return self::decoded((string) parent::read($sessionId)) ?? [];
    }

    /**
     * What this request has changed ($known to $mine), put into the session as it is now.
     *
     * @param  array<array-key, mixed>  $known
     * @param  array<array-key, mixed>  $mine
     * @param  array<array-key, mixed>  $now
     * @return array<array-key, mixed>
     */
    public static function merged(array $known, array $mine, array $now): array
    {
        foreach (array_keys($known + $mine) as $key) {
            if (! array_key_exists($key, $mine)) {
                unset($now[$key]);
            } elseif (! array_key_exists($key, $known) || $known[$key] !== $mine[$key]) {
                $parts = [$known[$key] ?? [], $mine[$key], $now[$key] ?? null];
                $now[$key] = is_array($parts[0]) && is_array($parts[1]) && is_array($parts[2]) && ! array_is_list($parts[1]) && ! array_is_list($parts[2])
                    ? self::merged($parts[0], $parts[1], $parts[2]) : $mine[$key];
            }
        }

        return $now;
    }

    /** @return array<array-key, mixed>|null */
    private static function decoded(string $data): ?array
    {
        $values = json_decode($data, true);

        return is_array($values) ? $values : null;
    }
}
