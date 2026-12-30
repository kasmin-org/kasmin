<?php

namespace App\Support\Dns;

/** Questions to the DNS. One interface, so that tests answer them without a network. */
interface DnsResolver
{
    /**
     * @param  string  $type  A, AAAA, MX, TXT, PTR, NS
     * @param  bool  $direct  ask the name servers of the zone themselves instead of the resolver of this computer, so that no cache is in between
     */
    public function query(string $name, string $type, bool $direct = false): DnsAnswer;
}
