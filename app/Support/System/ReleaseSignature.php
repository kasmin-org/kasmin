<?php

declare(strict_types=1);

namespace App\Support\System;

/**
 * Signatures of the release packages (P05 of the review "PHP: The Right Way", package 10): the release workflow signs every
 * package with minisign (Ed25519); the self-update installs a package only when its signature verifies with one of the public
 * keys in config/kasmin.php (release_keys). The checksum (.sha256) is checked as well; it only finds damaged downloads, while
 * the signature also refuses a package that somebody with access to the releases or the token of GitHub replaced.
 *
 * Format (https://jedisct1.github.io/minisign/), verified with ext-sodium, no other library:
 *
 *     public key:  base64( "Ed" | key id (8 bytes) | Ed25519 public key (32 bytes) )
 *     .minisig:    untrusted comment: <text>
 *                  base64( "Ed" or "ED" | key id (8 bytes) | signature (64 bytes) )
 *                  trusted comment: <text>
 *                  base64( global signature (64 bytes) )
 *
 * "Ed" signs the file itself, "ED" (the default of minisign since 0.10) its BLAKE2b-512 hash. The global signature covers
 * the signature and the trusted comment, so the comment – it names the file – cannot be changed either.
 *
 * Transition: while release_keys is empty (before the maintainer configured the first key) the update checks the checksum
 * only, and the system status says so. Once a key is there, a package without a valid signature is never installed.
 */
class ReleaseSignature
{
    /** Errors (the code of SignatureFailure): what the system status, the audit log and the tests tell apart. */
    public const FORMAT = 'format';

    public const UNKNOWN_KEY = 'unknown_key';

    public const INVALID = 'invalid';

    public const COMMENT = 'comment';

    public const FILE = 'file';

    public const NO_SODIUM = 'no_sodium';

    /** Bytes read at a time while the BLAKE2b hash of a package is computed: the package is larger than the memory of PHP. */
    private const int CHUNK = 1048576;

    /**
     * The public keys from config/kasmin.php: key id (16 hexadecimal digits, as minisign prints it) => public key (the second
     * line of minisign.pub). A key whose id does not match the key itself is left out (problems() names it).
     *
     * @return list<array{id: string, key: string}> key: the raw Ed25519 public key (32 bytes)
     */
    public static function keys(): array
    {
        $keys = [];
        foreach (self::configured() as [$id, $encoded]) {
            $key = self::parsePublicKey($encoded);
            if ($key !== null && $key['id'] === $id) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /**
     * The configured pairs of key id and public key. A list, not a map: PHP turns a key id of decimal digits only into a number.
     *
     * @return list<array{0: string, 1: string}>
     */
    private static function configured(): array
    {
        $configured = config('kasmin.release_keys');
        $keys = [];
        foreach (is_array($configured) ? $configured : [] as $id => $encoded) {
            if (is_string($encoded) && trim($encoded) !== '') {
                $keys[] = [strtoupper((string) $id), trim($encoded)];
            }
        }

        return $keys;
    }

    /** Whether a package needs a valid signature: as soon as a public key is configured. */
    public static function required(): bool
    {
        return self::configured() !== [];
    }

    public static function sodiumAvailable(): bool
    {
        return function_exists('sodium_crypto_sign_verify_detached') && function_exists('sodium_crypto_generichash_init');
    }

    /**
     * Configured keys that cannot be used: a wrong line, or a key id that does not belong to the key.
     *
     * @return list<string> their key ids
     */
    public static function problems(): array
    {
        $problems = [];
        foreach (self::configured() as [$id, $encoded]) {
            if ((self::parsePublicKey($encoded)['id'] ?? null) !== $id) {
                $problems[] = $id;
            }
        }

        return $problems;
    }

    /**
     * A minisign public key (the line after "untrusted comment:" in minisign.pub); null when it is none.
     *
     * @return array{id: string, key: string}|null id: 16 hexadecimal digits as minisign prints them
     */
    public static function parsePublicKey(string $encoded): ?array
    {
        $raw = base64_decode(trim($encoded), true);
        if ($raw === false || strlen($raw) !== 42 || ! str_starts_with($raw, 'Ed')) {
            return null;
        }

        return ['id' => self::keyId(substr($raw, 2, 8)), 'key' => substr($raw, 10, 32)];
    }

    /** minisign prints the 8 bytes of a key id as a little-endian number in hexadecimal. */
    public static function keyId(string $bytes): string
    {
        return strtoupper(bin2hex(strrev($bytes)));
    }

    /**
     * Reads a .minisig file.
     *
     * @return array{algorithm: string, id: string, signature: non-empty-string, comment: string, global: non-empty-string}
     *
     * @throws SignatureFailure
     */
    public static function parse(string $text): array
    {
        $lines = explode("\n", str_replace("\r\n", "\n", trim($text)));
        if (count($lines) !== 4 || ! str_starts_with($lines[0], 'untrusted comment:') || ! str_starts_with($lines[2], 'trusted comment: ')) {
            throw new SignatureFailure(self::FORMAT);
        }
        $signature = base64_decode(trim($lines[1]), true);
        $global = base64_decode(trim($lines[3]), true);
        if ($signature === false || strlen($signature) !== 74 || ! in_array(substr($signature, 0, 2), ['Ed', 'ED'], true) || $global === false || strlen($global) !== 64) {
            throw new SignatureFailure(self::FORMAT);
        }
        $bytes = substr($signature, 10, 64);
        if ($bytes === '') {
            throw new SignatureFailure(self::FORMAT); // never: the lengths are checked above
        }

        return ['algorithm' => substr($signature, 0, 2), 'id' => self::keyId(substr($signature, 2, 8)), 'signature' => $bytes,
            'comment' => substr($lines[2], strlen('trusted comment: ')), 'global' => $global];
    }

    /**
     * Verifies the signature $text of the file $file with one of $keys (default: the configured ones). $name: the name of the
     * file the signature must be for (the trusted comment of the release workflow and of minisign names it as "file:<name>"),
     * so that the signed package of another version cannot be passed off under this name. Returns the id of the key.
     *
     * @param  list<array{id: string, key: string}>|null  $keys  default: keys()
     *
     * @throws SignatureFailure
     */
    public static function verify(string $file, string $text, ?string $name = null, ?array $keys = null): string
    {
        if (! self::sodiumAvailable()) {
            throw new SignatureFailure(self::NO_SODIUM);
        }
        $signature = self::parse($text);
        $key = null;
        foreach ($keys ?? self::keys() as $candidate) {
            if ($candidate['id'] === $signature['id']) {
                $key = $candidate['key'];
            }
        }
        if ($key === null || strlen($key) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            throw new SignatureFailure(self::UNKNOWN_KEY, $signature['id']);
        }
        if (! is_file($file)) {
            throw new SignatureFailure(self::INVALID, $signature['id']);
        }
        $message = $signature['algorithm'] === 'ED' ? self::blake2b($file) : (string) file_get_contents($file);
        if (! sodium_crypto_sign_verify_detached($signature['signature'], $message, $key)) {
            throw new SignatureFailure(self::INVALID, $signature['id']);
        }
        if (! sodium_crypto_sign_verify_detached($signature['global'], $signature['signature'].$signature['comment'], $key)) {
            throw new SignatureFailure(self::COMMENT, $signature['id']);
        }
        if ($name !== null && ! in_array('file:'.$name, (array) preg_split('/\s+/', $signature['comment']), true)) {
            throw new SignatureFailure(self::FILE, $signature['id']);
        }

        return $signature['id'];
    }

    /** BLAKE2b-512 of a file, read in pieces (the "ED" signatures of minisign). */
    private static function blake2b(string $file): string
    {
        $handle = @fopen($file, 'rb');
        if ($handle === false) {
            return '';
        }
        $state = sodium_crypto_generichash_init('', SODIUM_CRYPTO_GENERICHASH_BYTES_MAX);
        while (! feof($handle)) {
            $chunk = fread($handle, self::CHUNK);
            if ($chunk === false) {
                break;
            }
            sodium_crypto_generichash_update($state, $chunk);
        }
        fclose($handle);

        return sodium_crypto_generichash_final($state, SODIUM_CRYPTO_GENERICHASH_BYTES_MAX);
    }

    /**
     * For the system status: whether packages are verified, and why not.
     *
     * @return array{status: string, text: string}
     */
    public static function status(): array
    {
        if (! self::required()) {
            return ['status' => 'info', 'text' => (string) __('system.signature.no_key')];
        }
        if (($problems = self::problems()) !== []) {
            return ['status' => 'error', 'text' => (string) __('system.signature.bad_key', ['ids' => implode(', ', $problems)])];
        }
        if (! self::sodiumAvailable()) {
            return ['status' => 'error', 'text' => (string) __('system.signature.no_sodium')];
        }

        return ['status' => 'ok', 'text' => (string) __('system.signature.on', ['ids' => implode(', ', array_column(self::keys(), 'id'))])];
    }
}
