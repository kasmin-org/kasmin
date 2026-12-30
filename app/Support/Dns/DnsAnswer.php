<?php

namespace App\Support\Dns;

/**
 * An answer of the DNS. "nodata" (the name exists, but not this kind of record) and "nxdomain" (no such name) are definite;
 * "failed" says nothing about the record: nobody answered, or not in time.
 */
final readonly class DnsAnswer
{
    public const string FOUND = 'found';

    public const string NODATA = 'nodata';

    public const string NXDOMAIN = 'nxdomain';

    public const string FAILED = 'failed';

    /**
     * @param  list<string>  $values  addresses, names, texts; a mail server as "10 mail.example.org"
     * @param  bool  $direct  answered by the name servers of the zone; false: by a resolver, which may know an older state
     * @param  bool  $agree  every name server that answered says the same
     * @param  list<string>  $servers  the name servers that answered
     */
    public function __construct(
        public string $status,
        public array $values = [],
        public bool $direct = false,
        public bool $agree = true,
        public array $servers = [],
        public ?int $ttl = null,
    ) {}

    /** @param  list<string>  $values */
    public static function of(array $values, bool $direct = false): self
    {
        return new self($values === [] ? self::NODATA : self::FOUND, $values, $direct);
    }

    public static function none(bool $direct = false): self
    {
        return new self(self::NXDOMAIN, direct: $direct);
    }

    public static function failed(): self
    {
        return new self(self::FAILED);
    }

    /** Whether the DNS has said what there is, or that there is nothing. */
    public function definite(): bool
    {
        return $this->status !== self::FAILED;
    }

    /**
     * The mail servers of an MX answer, the most preferred first.
     *
     * @return list<string> an empty name is the "null MX" of a domain that takes no mail (RFC 7505)
     */
    public function mailServers(): array
    {
        $list = [];
        foreach ($this->values as $value) {
            [$priority, $host] = explode(' ', $value, 2) + [1 => ''];
            $list[] = [(int) $priority, $host];
        }
        usort($list, fn (array $a, array $b): int => $a <=> $b);

        return array_values(array_unique(array_column($list, 1)));
    }
}
