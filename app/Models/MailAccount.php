<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\NormalisesEmails;
use App\Support\LocalTime;

/**
 * SMTP account for sending and optionally IMAP for copies of sent mails and for notices of undeliverable ones. The account
 * also holds the sender every mail goes out with (name, address, reply-to); only administrators change it.
 *
 * @property int $id
 * @property string $name
 * @property string|null $from_name
 * @property string|null $from_address
 * @property string|null $reply_to
 * @property string $smtp_host
 * @property int $smtp_port
 * @property string $smtp_encryption
 * @property string|null $smtp_username
 * @property string|null $smtp_password
 * @property string|null $imap_host
 * @property int|null $imap_port
 * @property string|null $imap_username
 * @property string|null $imap_password
 * @property string|null $imap_sent_folder
 * @property int|null $rate_per_minute
 * @property int|null $rate_per_hour
 * @property int|null $rate_per_day
 * @property string $delivery smtp (a mail server: of the provider or a relay) or direct (to the mail servers of the recipients)
 * @property string|null $dkim_domain
 * @property string|null $dkim_selector
 * @property string|null $dkim_private_key
 */
class MailAccount extends BaseModel
{
    use Auditable, NormalisesEmails;

    protected $guarded = ['id'];

    protected $hidden = ['smtp_password', 'imap_password', 'dkim_private_key'];

    protected function casts(): array
    {
        return ['smtp_password' => 'encrypted', 'imap_password' => 'encrypted', 'dkim_private_key' => 'encrypted', 'last_imap_check_at' => 'datetime'];
    }

    /**
     * How mails leave Kasmin: through a mail server (of the provider, or a relay; a login is optional), or directly to the mail
     * servers of the recipients. Kasmin signs with DKIM only in direct delivery, and only when a key was generated: a mail
     * server signs with its own key or passes on what it gets.
     */
    public const DELIVERIES = ['smtp', 'direct'];

    public function isDirect(): bool
    {
        return $this->delivery === 'direct';
    }

    /** The domain of the DKIM signature: the field DKIM domain, else the domain of the sender address. */
    public function dkimDomain(?string $senderDomain = null): string
    {
        return strtolower((string) ($this->dkim_domain ?: $senderDomain ?: ''));
    }

    /**
     * Creates a new 2048-bit DKIM key pair and returns the DNS TXT record value to publish.
     */
    public function generateDkimKey(): string
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        if ($key === false || ! openssl_pkey_export($key, $private)) {
            throw new \RuntimeException('OpenSSL could not create a key.');
        }
        $this->forceFill(['dkim_private_key' => $private, 'dkim_selector' => $this->dkim_selector ?: 'kasmin'.LocalTime::now()->format('Ym')])->save();

        return $this->dkimRecord() ?? '';
    }

    /** DNS TXT record value for the public key, e.g. "v=DKIM1; k=rsa; p=…". */
    public function dkimRecord(): ?string
    {
        if (! $this->dkim_private_key) {
            return null;
        }
        $details = openssl_pkey_get_details(openssl_pkey_get_private($this->dkim_private_key) ?: throw new \RuntimeException('Invalid key'));
        $public = preg_replace('/-----[^-]+-----|\s/', '', (string) ($details['key'] ?? ''));

        return 'v=DKIM1; k=rsa; p='.$public;
    }

    public function canReceive(): bool
    {
        return $this->imap_host !== null && $this->imap_host !== '';
    }

    /** @return list<string> */
    public function emailAttributes(): array
    {
        return ['from_address', 'reply_to'];
    }

    /** The mail account of the installation: there is one. */
    public static function main(): ?self
    {
        return self::query()->orderBy('id')->first();
    }
}
