<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\NormalisesEmails;
use App\Support\Dns\DnsName;
use App\Support\Mail\Direct\DirectReport;
use App\Support\Mail\Direct\DirectSettings;
use App\Support\Mail\Direct\DkimKey;
use Illuminate\Support\Str;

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
 * @property string $dkim_state off, waiting (the DNS does not have the key yet: mails go out unsigned) or active
 * @property array<string, mixed>|null $direct_checks what the last checks of direct delivery found (DirectReport)
 */
class MailAccount extends BaseModel
{
    use Auditable, NormalisesEmails;

    protected $guarded = ['id'];

    /** @var array<string, mixed> direct delivery has no server */
    protected $attributes = ['smtp_host' => '', 'dkim_state' => 'off'];

    protected $hidden = ['smtp_password', 'imap_password', 'dkim_private_key'];

    /** @var list<string> written by every check */
    protected array $auditIgnored = ['direct_checks'];

    protected function casts(): array
    {
        return ['smtp_password' => 'encrypted', 'imap_password' => 'encrypted', 'dkim_private_key' => 'encrypted', 'last_imap_check_at' => 'datetime', 'direct_checks' => 'array'];
    }

    /**
     * How mails leave Kasmin: through a mail server (of the provider, or a relay; a login is optional), or directly to the mail
     * servers of the recipients. Kasmin signs with DKIM only in direct delivery, and only while the DNS has its key: a mail
     * server signs with its own key or passes on what it gets.
     */
    public const DELIVERIES = ['smtp', 'direct'];

    public function isDirect(): bool
    {
        return $this->delivery === 'direct';
    }

    /** The domain of the DKIM signature: the field DKIM domain, else the domain of the sender address. */
    public function dkimDomain(): string
    {
        $domain = filled($this->dkim_domain) ? $this->dkim_domain : Str::afterLast((string) $this->from_address, '@');

        return DnsName::normal($domain) ?? strtolower($domain);
    }

    /** The key for DKIM, whether Kasmin signs with it already or not; null when there is none. */
    public function dkimKey(): ?DkimKey
    {
        return filled($this->dkim_private_key) && filled($this->dkim_selector) ? new DkimKey($this->dkim_private_key, $this->dkimDomain(), $this->dkim_selector) : null;
    }

    /** Whether the mails go out signed: only in direct delivery, and only once the DNS has the key (DirectMonitor). */
    public function signs(): bool
    {
        return $this->isDirect() && $this->dkim_state === 'active' && $this->dkimKey() !== null && DkimKey::supported();
    }

    /** Creates a new key; it signs once its record is found. Returns the value of the TXT record to publish. */
    public function generateDkimKey(?string $selector = null): string
    {
        $key = DkimKey::generate($this->dkimDomain(), filled($selector) ? $selector : $this->dkim_selector);
        $this->forceFill(['dkim_private_key' => $key->private, 'dkim_selector' => $key->selector, 'dkim_state' => 'waiting'])->save();

        return $key->record();
    }

    public function directReport(): ?DirectReport
    {
        return DirectReport::fromArray($this->direct_checks);
    }

    /** How this account delivers directly. */
    public function directSettings(): DirectSettings
    {
        return DirectSettings::of($this->directReport(), $this->signs() ? $this->dkimKey() : null);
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
