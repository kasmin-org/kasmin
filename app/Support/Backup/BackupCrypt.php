<?php

namespace App\Support\Backup;

use RuntimeException;

/**
 * Encrypts backups with a passphrase (N07). Since 0.46.2 (P10) with an integrity check and a stronger key:
 *
 *     KASMIN-BACKUP-2\n                     (16 bytes)
 *     <HMAC-SHA256 in hex>\n                 (65 bytes) over the first line and everything after this one
 *     Salted__<salt><AES-256-CBC data>       the file format of OpenSSL, key and IV by PBKDF2-SHA256, 600,000 rounds
 *
 * Encrypt, then MAC: a changed file is refused before anything is decrypted (with a wrong passphrase the MAC does not
 * match either). The key of the MAC is derived from the key of the encryption (HKDF), so it costs no second PBKDF2. The
 * part after the header can still be opened without Kasmin (without the check):
 * tail -c +82 file.sql.gz.enc | openssl enc -d -aes-256-cbc -pbkdf2 -iter 600000 -md sha256 -out file.sql.gz
 *
 * Backups made before 0.46.2 (only "Salted__…", 100,000 rounds, no MAC) are still opened.
 */
class BackupCrypt
{
    public const MAGIC = "KASMIN-BACKUP-2\n";

    public const ROUNDS = 600000;

    /** Rounds of the format before 0.46.2. */
    public const LEGACY_ROUNDS = 100000;

    public static function encrypt(string $data, string $passphrase): string
    {
        $salt = random_bytes(8);
        [$key, $iv] = self::keys($passphrase, $salt, self::ROUNDS);
        $cipher = openssl_encrypt($data, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
        if ($cipher === false) {
            throw new RuntimeException('The backup could not be encrypted.');
        }
        // No copy of the encrypted data besides the result: a backup may take a good part of the 128 MB PHP may use.
        $mac = self::mac($key, $salt, 'Salted__'.$salt, $cipher, 0);

        return self::MAGIC.$mac."\n".'Salted__'.$salt.$cipher;
    }

    /** Whether the bytes are an encrypted backup (of any version). */
    public static function isEncrypted(string $data): bool
    {
        return str_starts_with($data, self::MAGIC) || str_starts_with($data, 'Salted__');
    }

    /** Null if the passphrase is wrong, the file was changed, or it is not an encrypted backup. */
    public static function decrypt(string $data, string $passphrase): ?string
    {
        if (str_starts_with($data, self::MAGIC)) {
            $start = strlen(self::MAGIC) + 65; // where "Salted__" begins
            $mac = substr($data, strlen(self::MAGIC), 64);
            if (strlen($data) < $start + 32 || substr($data, $start, 8) !== 'Salted__' || $data[$start - 1] !== "\n") {
                return null;
            }
            $salt = substr($data, $start + 8, 8);
            [$key, $iv] = self::keys($passphrase, $salt, self::ROUNDS);
            // The MAC over the file as it is, in parts: no copy of it (memory, see encrypt()).
            if (! hash_equals(self::mac($key, $salt, '', $data, $start), $mac)) {
                return null; // changed, or another passphrase
            }

            return self::open(substr($data, $start + 16), $key, $iv);
        }
        if (! str_starts_with($data, 'Salted__') || strlen($data) < 32) {
            return null;
        }
        [$key, $iv] = self::keys($passphrase, substr($data, 8, 8), self::LEGACY_ROUNDS);

        return self::open(substr($data, 16), $key, $iv);
    }

    private static function open(string $cipher, string $key, string $iv): ?string
    {
        $plain = openssl_decrypt($cipher, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);

        return $plain === false || ! str_starts_with($plain, "\x1f\x8b") ? null : $plain; // a backup is a gzip file
    }

    /**
     * HMAC-SHA256 over MAGIC, $head and $data from $offset on – the same as over MAGIC."Salted__".salt.cipher – fed in
     * parts of 1 MB, so the data is never copied as a whole.
     */
    private static function mac(string $key, string $salt, string $head, string $data, int $offset): string
    {
        $context = hash_init('sha256', HASH_HMAC, hash_hkdf('sha256', $key, 32, 'kasmin backup mac', $salt));
        hash_update($context, self::MAGIC.$head);
        for ($length = strlen($data), $at = $offset; $at < $length; $at += 1048576) {
            hash_update($context, substr($data, $at, 1048576));
        }

        return hash_final($context);
    }

    /**
     * @param  int<1, max>  $rounds
     * @return array{string, string}
     */
    private static function keys(string $passphrase, string $salt, int $rounds): array
    {
        $bytes = hash_pbkdf2('sha256', $passphrase, $salt, $rounds, 48, true);

        return [substr($bytes, 0, 32), substr($bytes, 32, 16)];
    }
}
