<?php

namespace App\Support\Install;

use App\Support\Mail\Direct\DkimKey;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use RuntimeException;
use Throwable;

/**
 * The DKIM key of an installation that is not finished. Its record has to reach the DNS first, which can take longer than a session: the key
 * is kept in a file (encrypted with the key of the installation), so whoever comes back later, in another browser too, finds the same one,
 * and the record that was entered stays right. There is one key for the installation; the domain of the sender only changes the name of
 * the record. The file goes with the end of the installation, when the key is in the database (Installer::conclude()).
 */
final class InstallDkimKey
{
    /** @var array{private: string, selector: string, at: int, again: bool}|null */
    private ?array $kept = null;

    public static function file(): string
    {
        return storage_path('app/private/install-dkim.json');
    }

    /** The key for a domain, made when there is none yet. */
    public function for(string $domain, ?string $selector = null): DkimKey
    {
        $kept = $this->kept() ?? $this->make();

        return new DkimKey($kept['private'], $domain, $selector ?? $kept['selector']);
    }

    /** Keeps the name of the key that was typed, so that it is proposed again. */
    public function rename(string $selector): void
    {
        $kept = $this->kept();
        if ($kept !== null && $kept['selector'] !== $selector) {
            $this->write(['selector' => $selector] + $kept);
        }
    }

    /** The name to propose: the one used before, else kasmin and the month. */
    public function selector(): string
    {
        return $this->kept()['selector'] ?? DkimKey::proposedSelector();
    }

    public function madeAt(): ?Carbon
    {
        $kept = $this->kept();

        return $kept === null ? null : Carbon::createFromTimestampUTC($kept['at']);
    }

    /** Whether it took the place of one that could not be read any more: then a record that was entered is wrong. */
    public function replaced(): bool
    {
        return $this->kept()['again'] ?? false;
    }

    public static function forget(): void
    {
        @unlink(self::file());
    }

    /** @return array{private: string, selector: string, at: int, again: bool} */
    private function make(): array
    {
        return $this->write(['private' => DkimKey::generate('')->private, 'selector' => DkimKey::proposedSelector(), 'at' => time(), 'again' => is_file(self::file())]);
    }

    /** @return array{private: string, selector: string, at: int, again: bool}|null */
    private function kept(): ?array
    {
        if ($this->kept !== null || ! is_file(self::file())) {
            return $this->kept;
        }
        try {
            $data = json_decode((string) file_get_contents(self::file()), true, 4, JSON_THROW_ON_ERROR);
            if (is_array($data) && is_string($data['private'] ?? null) && is_string($data['selector'] ?? null) && is_int($data['at'] ?? null)) {
                $this->kept = ['private' => Crypt::decryptString($data['private']), 'selector' => $data['selector'], 'at' => $data['at'], 'again' => ($data['again'] ?? false) === true];
            }
        } catch (Throwable) {
            // another APP_KEY, or a file that was cut off: a new key takes its place
        }

        return $this->kept;
    }

    /**
     * @param  array{private: string, selector: string, at: int, again: bool}  $key
     * @return array{private: string, selector: string, at: int, again: bool}
     */
    private function write(array $key): array
    {
        @mkdir(dirname(self::file()), 0700, true);
        if (@file_put_contents(self::file(), json_encode(['private' => Crypt::encryptString($key['private'])] + $key, JSON_THROW_ON_ERROR), LOCK_EX) === false) {
            throw new RuntimeException('The DKIM key cannot be written: '.self::file());
        }
        @chmod(self::file(), 0600);

        return $this->kept = $key;
    }
}
