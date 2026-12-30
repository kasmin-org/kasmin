<?php

namespace App\Support\Mail\Direct;

use App\Support\LocalTime;
use RuntimeException;
use SensitiveParameter;
use Symfony\Component\Mime\Crypto\DkimSigner;

/**
 * The key Kasmin signs its mails with, and the TXT record that lets the servers of the recipients check the signature. The key is always
 * made by Kasmin; the private part never leaves the server.
 */
final readonly class DkimKey
{
    public string $domain;

    public function __construct(#[SensitiveParameter] public string $private, string $domain, public string $selector)
    {
        $this->domain = strtolower($domain);
    }

    /** A new key of 2048 bits: shorter ones are no longer trusted, longer ones do not fit into the record at some providers. */
    public static function generate(string $domain, ?string $selector = null): self
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        if ($key === false || ! openssl_pkey_export($key, $private) || ! is_string($private)) {
            throw new RuntimeException('OpenSSL could not create a key.');
        }

        return new self($private, $domain, filled($selector) ? $selector : self::proposedSelector());
    }

    /**
     * The proposed name of a key: kasmin and the month. A new key gets a new name – the record of the old one stays, so mails that are still on
     * their way can be checked, and until the new record is there nothing is wrong.
     */
    public static function proposedSelector(?string ...$taken): string
    {
        $name = 'kasmin'.LocalTime::now()->format('Ym');

        foreach (['', ...range('b', 'z')] as $letter) {
            if (! in_array($name.$letter, $taken, true)) {
                return $name.$letter;
            }
        }

        return $name;
    }

    public static function validSelector(string $selector): bool
    {
        return preg_match('/^[A-Za-z0-9](?:[A-Za-z0-9_-]{0,61}[A-Za-z0-9])?$/D', $selector) === 1;
    }

    public static function supported(): bool
    {
        return extension_loaded('openssl');
    }

    /** The full name of the TXT record. */
    public function recordName(): string
    {
        return $this->selector.'._domainkey.'.$this->domain;
    }

    /** The value of the TXT record: "v=DKIM1; k=rsa; p=…". */
    public function record(): string
    {
        $key = openssl_pkey_get_private($this->private);
        $details = $key === false ? false : openssl_pkey_get_details($key);
        if ($details === false || ! is_string($details['key'] ?? null)) {
            throw new RuntimeException('The DKIM key cannot be read.');
        }

        return 'v=DKIM1; k=rsa; p='.preg_replace('/-----[^-]+-----|\s/', '', $details['key']);
    }

    public function signer(): DkimSigner
    {
        return new DkimSigner($this->private, $this->domain, $this->selector);
    }
}
