<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * Package 10: minisign signatures for the tests, made with ext-sodium at run time. Every key pair is created for one test
 * and lives only in memory – no secret key is ever written anywhere.
 */
final class Minisign
{
    /** @return array{secret: non-empty-string, public: string, id: string, id_bytes: string} public: as the second line of minisign.pub */
    public static function keyPair(): array
    {
        $pair = sodium_crypto_sign_keypair();
        $id = random_bytes(8);
        $secret = sodium_crypto_sign_secretkey($pair);

        return ['secret' => $secret, 'public' => base64_encode('Ed'.$id.sodium_crypto_sign_publickey($pair)),
            'id' => strtoupper(bin2hex(strrev($id))), 'id_bytes' => $id];
    }

    /**
     * A .minisig of $content: "ED" (BLAKE2b-512 of the content, the default of minisign) or, with $hashed false, "Ed".
     * $idBytes: another key id in the signature than the one of the key.
     *
     * @param  array{secret: non-empty-string, public: string, id: string, id_bytes: string}  $key
     */
    public static function sign(array $key, string $content, string $comment, bool $hashed = true, ?string $idBytes = null): string
    {
        $message = $hashed ? sodium_crypto_generichash($content, '', SODIUM_CRYPTO_GENERICHASH_BYTES_MAX) : $content;
        $signature = sodium_crypto_sign_detached($message, $key['secret']);
        $global = sodium_crypto_sign_detached($signature.$comment, $key['secret']);

        return "untrusted comment: signature from minisign secret key\n".base64_encode(($hashed ? 'ED' : 'Ed').($idBytes ?? $key['id_bytes']).$signature)
            ."\ntrusted comment: {$comment}\n".base64_encode($global)."\n";
    }

    /** Replaces the trusted comment of a signature (the global signature stays the old one). */
    public static function withComment(string $minisig, string $comment): string
    {
        $lines = explode("\n", $minisig);
        $lines[2] = 'trusted comment: '.$comment;

        return implode("\n", $lines);
    }
}
