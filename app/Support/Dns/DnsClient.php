<?php

namespace App\Support\Dns;

use Closure;

/**
 * Asks the DNS without anything but PHP's stream functions. A direct question goes to all name servers of the zone at once, so
 * neither a cache nor a single server that is behind can hide a record that was just entered. Where port 53 is closed (some web
 * hosting), the usual resolver answers instead, and the answer says so. All questions of one object together wait no longer than the time it
 * is given, and each is asked once: a check takes a new object.
 */
class DnsClient implements DnsResolver
{
    /** At most this many name servers of a zone are asked. */
    private const int MOST_SERVERS = 6;

    private const int MOST_ALIASES = 5;

    /** Seconds waited so far. */
    private float $waited = 0.0;

    /** Whether port 53 of name servers on the internet answers; null: not known yet. When the first ones stay silent, no others are waited for. */
    private ?bool $open = null;

    /** @var array<string, DnsAnswer> */
    private array $known = [];

    /** @var array<string, array<string, string>> zone => address => name of the name server */
    private array $zones = [];

    public function __construct(private readonly DnsSockets $sockets = new DnsSockets, private readonly float $total = 8.0, private readonly float $each = 2.0) {}

    public function query(string $name, string $type, bool $direct = false): DnsAnswer
    {
        $name = DnsName::normal($name);
        if ($name === null || ! isset(DnsMessage::TYPES[$type])) {
            return DnsAnswer::none();
        }

        return $this->known[$name.'|'.$type.'|'.($direct ? 1 : 0)] ??= ($direct ? $this->direct($name, $type) : null) ?? $this->resolver($name, $type);
    }

    /** What the name servers of the zone say; null when none of them could be asked. */
    private function direct(string $name, string $type, int $aliases = 0): ?DnsAnswer
    {
        $servers = $this->open === false ? [] : $this->serversOf($name);
        if ($servers === []) {
            return null;
        }
        $answers = [];
        $said = $this->ask(array_keys($servers), $name, $type, false);
        $this->open = $said !== [] ? true : ($this->open ?? false);
        foreach ($said as $address => $answer) {
            if ($answer['authoritative'] && in_array($answer['code'], [0, 3], true)) {
                $answers[$address] = self::follow($answer['records'], $name, $type) + ['code' => $answer['code']];
            }
        }
        if ($answers === []) {
            return null;
        }
        $same = [];
        foreach ($answers as $address => $answer) {
            $values = $answer['values'];
            sort($values);
            $same[(string) json_encode([$values, $values === [] ? [$answer['alias'], $answer['code']] : null])][] = $address;
        }
        uasort($same, fn (array $a, array $b): int => count($b) <=> count($a)); // what most of them say
        $answer = $answers[array_values($same)[0][0]];
        $names = array_values(array_unique(array_map(fn (string $address): string => $servers[$address], array_keys($answers))));
        if ($answer['values'] === [] && $answer['alias'] !== $name) {
            // An alias (CNAME) that leads to another zone.
            $target = $aliases >= self::MOST_ALIASES ? DnsAnswer::failed() : ($this->direct($answer['alias'], $type, $aliases + 1) ?? $this->resolver($answer['alias'], $type));

            return new DnsAnswer($target->status, $target->values, $target->direct, $target->agree && count($same) === 1, $names, $target->ttl);
        }

        return new DnsAnswer($answer['values'] !== [] ? DnsAnswer::FOUND : ($answer['code'] === 3 ? DnsAnswer::NXDOMAIN : DnsAnswer::NODATA), $answer['values'], true, count($same) === 1, $names, $answer['ttl']);
    }

    private function resolver(string $name, string $type): DnsAnswer
    {
        $resolvers = $this->sockets->resolvers();
        if ($resolvers === []) {
            $values = $this->left() > 1 ? $this->wait(fn (): ?array => $this->sockets->system($name, $type)) : null;

            return $values === null ? DnsAnswer::failed() : DnsAnswer::of($values);
        }
        foreach ($resolvers as $resolver) {
            foreach ($this->ask([$resolver], $name, $type, true) as $answer) {
                if (in_array($answer['code'], [0, 3], true)) {
                    $found = self::follow($answer['records'], $name, $type);

                    return new DnsAnswer($found['values'] !== [] ? DnsAnswer::FOUND : ($answer['code'] === 3 ? DnsAnswer::NXDOMAIN : DnsAnswer::NODATA), $found['values'], ttl: $found['ttl']);
                }
            }
        }

        return DnsAnswer::failed();
    }

    /**
     * The name servers of the zone a name belongs to: of the name itself, else of the nearest name above it.
     *
     * @return array<string, string> address => name
     */
    private function serversOf(string $name): array
    {
        $labels = explode('.', $name);
        while (count($labels) >= 2) {
            $zone = implode('.', $labels);
            if (! isset($this->zones[$zone])) {
                $this->zones[$zone] = [];
                foreach (array_slice($this->query($zone, 'NS')->values, 0, self::MOST_SERVERS) as $server) {
                    $address = $this->publicAddress($server);
                    if ($address !== null) {
                        $this->zones[$zone][$address] = $server;
                    }
                }
            }
            if ($this->zones[$zone] !== []) {
                return $this->zones[$zone];
            }
            array_shift($labels);
        }

        return [];
    }

    /** Only addresses of the internet: whoever owns a domain chooses its name servers, and must not lead Kasmin into the network it stands in. */
    private function publicAddress(string $server): ?string
    {
        foreach (['A', 'AAAA'] as $type) {
            foreach ($server === '' ? [] : $this->query($server, $type)->values as $address) {
                if (Ip::isPublic($address)) {
                    return $address;
                }
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $addresses
     * @return array<string, array{code: int, authoritative: bool, truncated: bool, records: list<array{name: string, type: string, ttl: int, value: string}>}>
     */
    private function ask(array $addresses, string $name, string $type, bool $recursive, bool $edns = true): array
    {
        $ids = $questions = $answers = $old = [];
        foreach ($addresses as $address) {
            $ids[$address] = random_int(0, 65535);
            $questions[$address] = DnsMessage::question($ids[$address], $name, $type, $recursive, $edns);
        }
        if ($this->left() < 0.05) {
            return [];
        }
        foreach ($this->wait(fn (): array => $this->sockets->udp($questions, min($this->each, $this->left()))) as $address => $packet) {
            $answer = DnsMessage::read($packet, $ids[$address], $name, $type);
            if ($answer !== null && $answer['truncated'] && $this->left() > 0.05) {
                $packet = $this->wait(fn (): ?string => $this->sockets->tcp($address, $questions[$address], min($this->each, $this->left())));
                $answer = $packet === null ? null : DnsMessage::read($packet, $ids[$address], $name, $type);
            }
            if ($answer !== null && $edns && in_array($answer['code'], [1, 4], true)) {
                $old[] = $address; // an old server that does not know the longer answers
            } elseif ($answer !== null) {
                $answers[$address] = $answer;
            }
        }

        return $answers + ($old === [] ? [] : $this->ask($old, $name, $type, $recursive, false));
    }

    /**
     * The values for the name in one answer, along the aliases (CNAME) in it.
     *
     * @param  list<array{name: string, type: string, ttl: int, value: string}>  $records
     * @return array{values: list<string>, ttl: int|null, alias: string} alias: the name the search ended at
     */
    private static function follow(array $records, string $name, string $type): array
    {
        for ($i = 0; $i <= self::MOST_ALIASES; $i++) {
            $values = $ttl = [];
            $alias = null;
            foreach ($records as $record) {
                if ($record['name'] === $name && $record['type'] === $type) {
                    $values[] = $record['value'];
                    $ttl[] = $record['ttl'];
                } elseif ($record['name'] === $name && $record['type'] === 'CNAME' && $record['value'] !== '') {
                    $alias = $record['value'];
                }
            }
            if ($values !== [] || $alias === null || $alias === $name) {
                return ['values' => $values, 'ttl' => $ttl === [] ? null : min($ttl), 'alias' => $name];
            }
            $name = $alias;
        }

        return ['values' => [], 'ttl' => null, 'alias' => $name];
    }

    private function left(): float
    {
        return $this->total - $this->waited;
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $question
     * @return T
     */
    private function wait(Closure $question): mixed
    {
        $started = microtime(true);
        try {
            return $question();
        } finally {
            $this->waited += microtime(true) - $started;
        }
    }
}
