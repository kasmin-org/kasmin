<?php

namespace App\Support\Mail\Direct;

use App\Support\Dns\DnsName;

/** What the checks for direct delivery need to know – plain values, so that they also run before there is a database. */
final readonly class DirectSetup
{
    /** The domain of the sender as the DNS knows it, null when the address has none. */
    public ?string $domain;

    /**
     * @param  string  $sender  the address the mails come from
     * @param  DkimKey|null  $dkim  the key, when mails are to be signed
     * @param  string|null  $recipient  whose mail server port 25 is tried with, e.g. the person who sets Kasmin up; it gets no mail
     * @param  bool  $signs  Kasmin signs already, with this key or – while this one is new – with the one before
     */
    public function __construct(public string $sender, public ?DkimKey $dkim = null, public ?string $recipient = null, public bool $signs = false)
    {
        $this->domain = DnsName::ofAddress($sender);
    }

    /** The same for the same sender and key: a result belongs to what was checked. */
    public function fingerprint(): string
    {
        return hash('sha256', $this->domain.'|'.($this->dkim === null ? '' : $this->dkim->recordName().'|'.$this->dkim->record()));
    }
}
