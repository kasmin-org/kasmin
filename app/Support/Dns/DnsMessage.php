<?php

namespace App\Support\Dns;

/**
 * Questions and answers as they go over the wire (RFC 1035, 6891). An answer is data of a stranger: every length is checked, a pointer
 * only leads backwards, and what does not belong to the question is left out.
 */
final class DnsMessage
{
    public const array TYPES = ['A' => 1, 'NS' => 2, 'CNAME' => 5, 'PTR' => 12, 'MX' => 15, 'TXT' => 16, 'AAAA' => 28];

    private const int MOST_RECORDS = 200;

    private const int LONGEST_TEXT = 8192;

    private int $at = 12;

    private function __construct(private readonly string $packet) {}

    /** @param  bool  $recursive  the server may ask others (a resolver); false for a name server of the zone */
    public static function question(int $id, string $name, string $type, bool $recursive, bool $edns = true): string
    {
        $packet = pack('n6', $id, $recursive ? 0x0100 : 0, 1, 0, 0, $edns ? 1 : 0).self::encode($name).pack('n2', self::TYPES[$type], 1);

        return $edns ? $packet."\0".pack('n2Nn', 41, 1232, 0, 0) : $packet; // answers of up to 1232 bytes come in one piece
    }

    /**
     * Null when the packet is not an answer to this question.
     *
     * @return array{code: int, authoritative: bool, truncated: bool, records: list<array{name: string, type: string, ttl: int, value: string}>}|null
     */
    public static function read(string $packet, int $id, string $name, string $type): ?array
    {
        if (strlen($packet) < 12) {
            return null;
        }
        /** @var array{id: int, flags: int, questions: int, answers: int} $head */
        $head = unpack('nid/nflags/nquestions/nanswers', $packet);
        if ($head['id'] !== $id || ($head['flags'] & 0x8000) === 0 || ($head['flags'] & 0x7800) !== 0) {
            return null;
        }
        $reader = new self($packet);
        $code = $head['flags'] & 15;
        if ($head['questions'] === 1) {
            $asked = $reader->name();
            $kind = $reader->numbers('ntype/nclass', 4);
            if ($asked !== $name || $kind === null || $kind['type'] !== self::TYPES[$type] || $kind['class'] !== 1) {
                return null;
            }
        } elseif ($head['questions'] !== 0 || $code === 0) {
            return null;
        }
        $records = [];
        for ($i = 0; $i < min($head['answers'], self::MOST_RECORDS); $i++) {
            $record = $reader->record();
            if ($record === null) {
                break; // cut off or damaged: what came before counts
            }
            if ($record !== []) {
                $records[] = $record;
            }
        }

        return ['code' => $code, 'authoritative' => ($head['flags'] & 0x0400) !== 0, 'truncated' => ($head['flags'] & 0x0200) !== 0, 'records' => $records];
    }

    private static function encode(string $name): string
    {
        $encoded = '';
        foreach (explode('.', $name) as $label) {
            $encoded .= chr(strlen($label)).$label;
        }

        return $encoded."\0";
    }

    /** @return array{name: string, type: string, ttl: int, value: string}|array{}|null null: the packet ends here; empty: a record of another kind */
    private function record(): ?array
    {
        $name = $this->name();
        $head = $this->numbers('ntype/nclass/Nttl/nlength', 10);
        if ($name === null || $head === null || $this->at + $head['length'] > strlen($this->packet)) {
            return null;
        }
        $end = $this->at + $head['length'];
        $type = array_search($head['type'], self::TYPES, true);
        $value = $head['class'] === 1 && $type !== false ? $this->value($type, $end) : null;
        $this->at = $end;

        return $value === null ? [] : ['name' => $name, 'type' => $type, 'ttl' => min($head['ttl'], 604800), 'value' => $value];
    }

    private function value(string $type, int $end): ?string
    {
        $data = substr($this->packet, $this->at, $end - $this->at);

        return match ($type) {
            'A', 'AAAA' => strlen($data) === ($type === 'A' ? 4 : 16) ? (string) inet_ntop($data) : null,
            'MX' => ($priority = $this->numbers('npriority', 2)) !== null && ($host = $this->name()) !== null ? $priority['priority'].' '.$host : null,
            'TXT' => self::text($data),
            default => $this->name(),
        };
    }

    /** The parts of a text (each at most 255 bytes) in one; what is not a printable character becomes "?". */
    private static function text(string $data): string
    {
        $text = '';
        for ($i = 0; $i < strlen($data) && strlen($text) < self::LONGEST_TEXT; $i += $length + 1) {
            $length = ord($data[$i]);
            $text .= substr($data, $i + 1, $length);
        }

        return (string) preg_replace('/[^\x20-\x7e]/', '?', $text);
    }

    /**
     * @return array<string, int>|null
     */
    private function numbers(string $format, int $length): ?array
    {
        if ($this->at + $length > strlen($this->packet)) {
            return null;
        }
        /** @var array<string, int> $numbers */
        $numbers = unpack($format, $this->packet, $this->at);
        $this->at += $length;

        return $numbers;
    }

    /** The name at the current place ("" for the root), null when it is damaged or no name a computer can have. */
    private function name(): ?string
    {
        $labels = [];
        $at = $this->at;
        $after = null;
        for ($steps = 0; $steps < 128; $steps++) {
            if ($at >= strlen($this->packet)) {
                return null;
            }
            $length = ord($this->packet[$at]);
            if ($length === 0) {
                $this->at = $after ?? $at + 1;
                $name = implode('.', $labels);

                return $name === '' ? '' : DnsName::normal($name);
            }
            if ($length >= 192) {
                $target = $at + 1 < strlen($this->packet) ? (($length & 63) << 8) | ord($this->packet[$at + 1]) : $at;
                if ($target >= $at) {
                    return null;
                }
                $after ??= $at + 2;
                $at = $target;
            } elseif ($length > 63 || $at + $length >= strlen($this->packet)) {
                return null;
            } else {
                $label = substr($this->packet, $at + 1, $length);
                if (str_contains($label, '.')) {
                    return null;
                }
                $labels[] = $label;
                $at += $length + 1;
            }
        }

        return null;
    }
}
