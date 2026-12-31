<?php

namespace App\Support\System;

use App\Models\Person;
use App\Support\Audit\Audit;
use App\Support\LocalTime;
use App\Support\Mail\Placeholders;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Saving the key of the installation. Health forms, IBANs and the secrets of the settings are encrypted with the
 * APP_KEY of the file .env, which is not part of the database and therefore not part of a backup. Without the key a
 * backup restores everything except these data – they stay unreadable for good. On the backups page administrators
 * show the key once or download it as a file, encrypted with a password of their own if they want, to keep it apart from the
 * backups (e.g. in a password safe). Kasmin remembers when the key was saved last (with a fingerprint of the key, so a
 * new key counts as not saved) and reminds the administrators with a system notification while it was never saved.
 *
 * With a password the file is JSON and can be opened without Kasmin (docs/installation/backup.md): the password is stretched with Argon2id
 * (libsodium crypto_pwhash, 16 random bytes of salt) to a key of 32 bytes, which encrypts the lines for the file .env
 * with XChaCha20-Poly1305 (IETF, 24 random bytes of nonce; the tag of 16 bytes at the end of the ciphertext). A wrong
 * password or a changed file is noticed: decrypting fails. Without a password it is a text file with the lines for .env and a few
 * words about what they are.
 *
 * Deliberately not in the REST API or MCP: the key opens every encrypted value of the installation, also for whoever
 * only gets hold of the database. A token can be copied, is used by programs and assistants and never confirms anew;
 * the key is only given to an administrator who has just logged in with a mail (FreshLogin) or confirmed with a code by mail (Reconfirm).
 */
class KeyBackup
{
    public const FORMAT = 'kasmin-app-key';

    public const VERSION = 1;

    public const META_KEY = 'app_key_saved';

    /** How the key was saved: a file encrypted with a password, a file without one, shown on the screen. */
    private const array HOW = ['file', 'plain', 'shown'];

    public const MIN_PASSWORD = 12;

    public const MAX_PASSWORD = 200;

    /** Argon2id: 3 passes over 64 MiB – about a second, and within the memory of ordinary web hosting. */
    public const OPSLIMIT = 3;

    public const MEMLIMIT = 67108864;

    /** The section of the documentation, in the language of the interface. */
    public static function docsUrl(): string
    {
        return Docs::url('installation/backup').(app()->getLocale() === 'de' ? '#schlüssel-sichern' : '#saving-the-key');
    }

    /** The section on the backups page (on the system page before), where administrators save the key. */
    public static function pageUrl(): string
    {
        return url('/admin/backups').'#key-backup';
    }

    /** Whether the server can make the encrypted file (PHP extension sodium, part of PHP since 7.2). */
    public static function canEncrypt(): bool
    {
        return function_exists('sodium_crypto_pwhash') && function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_encrypt');
    }

    /** A short fingerprint of the key: shows which key a file holds, without giving it away. */
    public static function fingerprint(?string $key = null): string
    {
        return substr(hash('sha256', $key ?? (string) config('app.key')), 0, 16);
    }

    /** The lines for the file .env: the key and, if there are any, the earlier keys that still decrypt older data. */
    public static function envLines(): string
    {
        $lines = 'APP_KEY='.config('app.key')."\n";
        $previous = array_values(array_filter((array) config('app.previous_keys', [])));
        if ($previous !== []) {
            $lines .= 'APP_PREVIOUS_KEYS='.implode(',', $previous)."\n";
        }

        return $lines;
    }

    /**
     * The file to download, encrypted with the password; without one as readable text.
     *
     * @return array{name: string, text: string}
     */
    public function file(#[\SensitiveParameter] ?string $password): array
    {
        $host = (string) preg_replace('/[^a-z0-9.-]+/', '-', strtolower((string) parse_url(config()->string('app.url'), PHP_URL_HOST)));

        return [
            'name' => 'kasmin-key-'.($host !== '' ? $host : 'installation').'-'.LocalTime::now()->format('Y-m-d').($password !== null ? '.json' : '.txt'),
            'text' => $password !== null ? $this->encrypt($password) : self::plain(),
        ];
    }

    /** The readable file: the lines for .env, above them comments in the language of the interface. */
    private static function plain(): string
    {
        $comments = [
            __('system.key_backup.file_title', ['organisation' => Placeholders::organisationName()]), config()->string('app.url').' · '.LocalTime::now()->isoFormat('LL'),
            __('system.key_backup.fingerprint_short', ['fingerprint' => self::fingerprint()]), __('system.key_backup.file_use'), __('system.key_backup.shown_warning'),
        ];

        // One line each: a line break in a name must not begin a line of its own in a file that is copied into .env.
        return implode('', array_map(fn (string $line): string => '# '.trim((string) preg_replace('/[\p{C}\p{Z}]+/u', ' ', mb_scrub($line)))."\n", $comments))."\n".self::envLines();
    }

    /** The encrypted file (JSON). */
    public function encrypt(#[\SensitiveParameter] string $password): string
    {
        if (! self::canEncrypt()) {
            throw new RuntimeException('The PHP extension sodium is missing.');
        }
        $salt = random_bytes(SODIUM_CRYPTO_PWHASH_SALTBYTES);
        $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $key = sodium_crypto_pwhash(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES, $password, $salt, self::OPSLIMIT, self::MEMLIMIT, SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13);
        $cipher = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt(self::envLines(), '', $nonce, $key);
        sodium_memzero($key);

        return json_encode([
            'format' => self::FORMAT, 'version' => self::VERSION,
            'organisation' => Placeholders::organisationName(), 'url' => (string) config('app.url'), 'created_at' => now()->toIso8601String(),
            'fingerprint' => self::fingerprint(),
            'kdf' => 'argon2id13', 'opslimit' => self::OPSLIMIT, 'memlimit' => self::MEMLIMIT, 'salt' => base64_encode($salt),
            'cipher' => 'xchacha20poly1305-ietf', 'nonce' => base64_encode($nonce), 'ciphertext' => base64_encode($cipher),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";
    }

    /** The lines for .env from a file, or null for a wrong password or a file that is not a key file. */
    public static function decrypt(string $file, #[\SensitiveParameter] string $password): ?string
    {
        $data = json_decode($file, true);
        if (! is_array($data) || ($data['format'] ?? null) !== self::FORMAT || ! self::canEncrypt()) {
            return null;
        }
        $salt = base64_decode((string) ($data['salt'] ?? ''), true);
        $nonce = base64_decode((string) ($data['nonce'] ?? ''), true);
        $cipher = base64_decode((string) ($data['ciphertext'] ?? ''), true);
        $ops = (int) ($data['opslimit'] ?? 0);
        $mem = (int) ($data['memlimit'] ?? 0);
        if (! is_string($salt) || strlen($salt) !== SODIUM_CRYPTO_PWHASH_SALTBYTES || ! is_string($nonce) || strlen($nonce) !== SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES
            || ! is_string($cipher) || $ops < 1 || $ops > 10 || $mem < 8192 || $mem > 1073741824) {
            return null;
        }
        try {
            $key = sodium_crypto_pwhash(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES, $password, $salt, $ops, $mem, SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13);
            $plain = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt($cipher, '', $nonce, $key);
        } catch (Throwable) {
            return null;
        }

        return is_string($plain) ? $plain : null;
    }

    /**
     * When the key that is in use now was saved last, or null.
     *
     * @return array{at: Carbon, name: string, how: string}|null
     *
     * @phpstan-impure
     */
    public function lastSaved(): ?array
    {
        try {
            $value = json_decode((string) DB::table('system_meta')->where('key', self::META_KEY)->value('value'), true);
        } catch (Throwable) {
            return null;
        }
        if (! is_array($value) || ($value['fingerprint'] ?? null) !== self::fingerprint() || ! is_string($value['at'] ?? null)) {
            return null; // never, or an earlier key (a new key has to be saved again)
        }

        return ['at' => LocalTime::fromDatabase($value['at']) ?? now(), 'name' => (string) ($value['name'] ?? ''), 'how' => in_array($value['how'] ?? null, self::HOW, true) ? $value['how'] : 'shown'];
    }

    /** When, by whom and how the key was saved last, in words; null: never. */
    public function lastSavedText(): ?string
    {
        $saved = $this->lastSaved();

        return $saved === null ? null : (string) __('system.key_backup.saved', ['date' => $saved['at']->isoFormat('LL'), 'name' => $saved['name'], 'how' => __('system.key_backup.how_'.$saved['how'])]);
    }

    public function isSaved(): bool
    {
        return $this->lastSaved() !== null;
    }

    /**
     * Remembers that the key was saved, writes the audit log and ends the reminder.
     *
     * @param  'file'|'plain'|'shown'  $how
     * @param  'login'|'code'  $confirmed  how the person confirmed: a login of the last minutes, or a code by mail
     */
    public function markSaved(Person $person, string $how, string $confirmed): void
    {
        DB::table('system_meta')->updateOrInsert(['key' => self::META_KEY], ['value' => (string) json_encode([
            'at' => now()->toIso8601String(), 'person_id' => $person->id, 'name' => $person->fullName(), 'how' => $how, 'fingerprint' => self::fingerprint(),
        ]), 'created_at' => now(), 'updated_at' => now()]);
        Audit::record($how === 'shown' ? 'system.key_shown' : 'system.key_downloaded', $person, null, ['fingerprint' => self::fingerprint(), 'confirmed' => $confirmed] + ($how === 'shown' ? [] : ['encrypted' => $how === 'file']));
        app(SystemNotifications::class)->resolve('app_key_not_saved');
    }
}
