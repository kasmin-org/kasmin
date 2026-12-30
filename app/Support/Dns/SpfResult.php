<?php

namespace App\Support\Dns;

/** What an SPF record says about one address (RFC 7208, section 2.6). */
final readonly class SpfResult
{
    /**
     * @param  'none'|'neutral'|'pass'|'fail'|'softfail'|'temperror'|'permerror'  $result
     * @param  string  $reason  of an error: two (records), syntax, lookups, void, redirect or include (without a record), dns
     * @param  string  $term  the term of the record itself that decided, or that is wrong
     * @param  int  $lookups  questions to the DNS up to there; more than ten are not allowed
     */
    public function __construct(public string $result, public string $reason = '', public string $term = '', public int $lookups = 0) {}

    public function passes(): bool
    {
        return $this->result === 'pass';
    }
}
