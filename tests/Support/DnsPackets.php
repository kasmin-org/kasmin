<?php

namespace Tests\Support;

use App\Support\Dns\DnsMessage;
use App\Support\Dns\DnsSockets;

/** Name servers and a resolver in the memory of the test, which speak the real format of the DNS. */
class DnsPackets extends DnsSockets
{
    /** @var list<string> "udp 192.0.2.1 TXT example.org" */
    public array $sent = [];

    /**
     * @param  array<string, array<string, list<string>>>  $servers  address => "TXT example.org" => values; a name without an entry does not exist
     * @param  list<string>  $silent  addresses that never answer
     */
    public function __construct(public array $servers, public array $silent = [], public bool $truncate = false, public bool $wrongId = false) {}

    public function udp(array $questions, float $seconds): array
    {
        $answers = [];
        foreach ($questions as $address => $question) {
            $answer = $this->answer('udp', $address, $question, $this->truncate);
            if ($answer !== null) {
                $answers[$address] = $answer;
            }
        }

        return $answers;
    }

    public function tcp(string $address, string $question, float $seconds): ?string
    {
        return $this->answer('tcp', $address, $question, false);
    }

    public function resolvers(): array
    {
        return ['127.0.0.53'];
    }

    private function answer(string $way, string $address, string $question, bool $truncate): ?string
    {
        $labels = [];
        $at = 12;
        while (($length = ord($question[$at])) > 0) {
            $labels[] = substr($question, $at + 1, $length);
            $at += $length + 1;
        }
        $name = implode('.', $labels);
        /** @var array{type: int} $asked */
        $asked = unpack('ntype', $question, $at + 1);
        $type = (string) array_search($asked['type'], DnsMessage::TYPES, true);
        assert(isset(DnsMessage::TYPES[$type]));
        $this->sent[] = $way.' '.$address.' '.$type.' '.$name;
        if (in_array($address, $this->silent, true)) {
            return null;
        }
        $records = $this->servers[$address] ?? [];
        $values = $truncate ? [] : ($records[$type.' '.$name] ?? null);
        $kind = $type;
        if ($values === null && isset($records['CNAME '.$name])) {
            [$values, $kind] = [$records['CNAME '.$name], 'CNAME'];
        }
        $exists = $values !== null || array_filter(array_keys($records), fn (string $key): bool => str_ends_with($key, ' '.$name)) !== [];
        $body = '';
        foreach ($values ?? [] as $value) {
            $data = self::data($kind, $value);
            $body .= "\xc0\x0c".pack('n2Nn', DnsMessage::TYPES[$kind], 1, 300, strlen($data)).$data;
        }
        $id = $this->wrongId ? pack('n', (ord($question[0]) << 8 | ord($question[1])) ^ 1) : substr($question, 0, 2);

        return $id.pack('n5', 0x8000 | ($address === '127.0.0.53' ? 0 : 0x0400) | ($truncate ? 0x0200 : 0) | ($exists ? 0 : 3), 1, count($values ?? []), 0, 0).substr($question, 12, $at + 5 - 12).$body;
    }

    private static function data(string $type, string $value): string
    {
        if ($type === 'TXT') {
            return implode('', array_map(fn (string $part): string => chr(strlen($part)).$part, str_split($value, 255)));
        }
        if ($type === 'MX') {
            [$priority, $value] = explode(' ', $value, 2);

            return pack('n', (int) $priority).self::name($value);
        }

        return in_array($type, ['A', 'AAAA'], true) ? (string) inet_pton($value) : self::name($value);
    }

    private static function name(string $name): string
    {
        return implode('', array_map(fn (string $label): string => chr(strlen($label)).$label, array_filter(explode('.', $name), fn (string $label): bool => $label !== '')))."\0";
    }
}
