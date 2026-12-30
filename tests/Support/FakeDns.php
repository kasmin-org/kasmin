<?php

namespace Tests\Support;

use App\Support\Dns\DnsAnswer;
use App\Support\Dns\DnsResolver;

/** A DNS out of an array: name => type => values. A name that is not in it does not exist; "fail" as the value: no answer. */
class FakeDns implements DnsResolver
{
    /** @var list<string> what was asked: "TXT example.org" */
    public array $asked = [];

    /** @param  array<string, array<string, list<string>|DnsAnswer|'fail'>>  $records */
    public function __construct(public array $records = [], public bool $direct = true) {}

    public function query(string $name, string $type, bool $direct = false): DnsAnswer
    {
        $this->asked[] = $type.' '.$name;
        $record = $this->records[$name] ?? null;
        $direct = $direct && $this->direct;
        if ($record === null) {
            return DnsAnswer::none($direct);
        }
        $values = $record[$type] ?? [];

        return $values instanceof DnsAnswer ? $values : ($values === 'fail' ? DnsAnswer::failed() : DnsAnswer::of($values, $direct));
    }

    /** @param  list<string>|DnsAnswer|'fail'|null  $values  null removes the record */
    public function set(string $name, string $type, array|DnsAnswer|string|null $values): void
    {
        if ($values === null) {
            unset($this->records[$name][$type]);

            return;
        }
        $this->records[$name][$type] = $values;
    }
}
