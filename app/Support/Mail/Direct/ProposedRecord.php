<?php

namespace App\Support\Mail\Direct;

use App\Support\Dns\DnsName;
use App\Support\Install\MailSuggestions;

/** A TXT record as it should be: where it belongs, and which parts of it are new compared with what the DNS has now. */
final readonly class ProposedRecord
{
    /**
     * @param  string  $name  the full name, e.g. kasmin202612._domainkey.example.org
     * @param  list<array{text: string, added: bool}>  $parts
     */
    public function __construct(public string $name, public array $parts) {}

    public static function whole(string $name, string $value): self
    {
        return new self($name, [['text' => $value, 'added' => false]]);
    }

    public function value(): string
    {
        return implode(' ', array_column($this->parts, 'text'));
    }

    public function changed(): bool
    {
        return in_array(true, array_column($this->parts, 'added'), true);
    }

    /** The name as most DNS providers want it: without the domain, "@" for the domain itself. */
    public function shortName(): string
    {
        $domain = (string) preg_replace('/^.*_[^.]*\./', '', $this->name); // behind _domainkey and _dmarc
        $zone = MailSuggestions::registrableDomain($domain) ?? $domain;

        return $this->name === $zone ? '@' : (DnsName::isWithin($this->name, $zone) ? substr($this->name, 0, -strlen($zone) - 1) : $this->name);
    }
}
