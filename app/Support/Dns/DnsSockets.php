<?php

namespace App\Support\Dns;

/** The connections to name servers, with the stream functions of PHP. Only questions of the DNS go out, always to port 53. */
class DnsSockets
{
    /**
     * Sends each server its question (UDP), a second time when it says nothing, and waits for all of them together.
     *
     * @param  array<string, string>  $questions  address of the server => question
     * @return array<string, string> address => answer
     */
    public function udp(array $questions, float $seconds): array
    {
        $sockets = [];
        foreach ($questions as $address => $question) {
            // A connected socket takes answers only from this address.
            $socket = @stream_socket_client('udp://'.self::host($address).':53', $code, $error, 1);
            if ($socket !== false) {
                stream_set_blocking($socket, false);
                @fwrite($socket, $question);
                $sockets[$address] = $socket;
            }
        }
        $answers = [];
        $started = microtime(true);
        $again = false;
        while ($sockets !== []) {
            $passed = microtime(true) - $started;
            if ($passed >= $seconds) {
                break;
            }
            if (! $again && $passed >= $seconds * 0.4) {
                foreach ($sockets as $address => $socket) {
                    @fwrite($socket, $questions[$address]);
                }
                $again = true;
            }
            $wait = max(0.001, ($again ? $seconds : $seconds * 0.4) - $passed);
            $read = $sockets;
            $write = $except = null;
            if ((int) @stream_select($read, $write, $except, (int) $wait, (int) (fmod($wait, 1) * 1e6)) === 0) {
                continue;
            }
            foreach (array_keys($read) as $address) {
                $answer = (string) @fread($sockets[$address], 65535);
                if ($answer !== '') {
                    $answers[$address] = $answer;
                }
                fclose($sockets[$address]); // an empty answer: the server refuses, nothing more comes
                unset($sockets[$address]);
            }
        }
        array_map(fclose(...), $sockets);

        return $answers;
    }

    /** The same question over TCP, for an answer that is too long for UDP. */
    public function tcp(string $address, string $question, float $seconds): ?string
    {
        $until = microtime(true) + $seconds;
        $socket = @stream_socket_client('tcp://'.self::host($address).':53', $code, $error, $seconds);
        if ($socket === false) {
            return null;
        }
        @fwrite($socket, pack('n', strlen($question)).$question);
        $answer = '';
        while (true) {
            $length = strlen($answer) >= 2 ? (ord($answer[0]) << 8) + ord($answer[1]) + 2 : 2;
            $left = $until - microtime(true);
            if (strlen($answer) >= $length || $left <= 0) {
                break;
            }
            stream_set_timeout($socket, (int) $left, (int) (fmod($left, 1) * 1e6));
            $part = (string) @fread($socket, max(1, $length - strlen($answer)));
            if ($part === '') {
                break;
            }
            $answer .= $part;
        }
        fclose($socket);

        return strlen($answer) > 2 ? substr($answer, 2) : null;
    }

    /**
     * The addresses of the resolvers this computer uses, as far as PHP may read them.
     *
     * @return list<string>
     */
    public function resolvers(): array
    {
        $file = '/etc/resolv.conf';
        $text = @is_readable($file) ? (string) @file_get_contents($file, false, null, 0, 20000) : '';
        preg_match_all('/^\s*nameserver\s+(\S+)/m', $text, $found);

        return array_slice(array_values(array_filter(array_map(Ip::normal(...), $found[1]), is_string(...))), 0, 3);
    }

    /**
     * The question to the resolver through PHP itself (which has no time limit of its own), where resolvers() finds none.
     *
     * @return list<string>|null null: no answer
     */
    public function system(string $name, string $type): ?array
    {
        if (! function_exists('dns_get_record')) {
            return null;
        }
        $kinds = ['A' => DNS_A, 'AAAA' => DNS_AAAA, 'MX' => DNS_MX, 'TXT' => DNS_TXT, 'PTR' => DNS_PTR, 'NS' => DNS_NS];
        $records = isset($kinds[$type]) ? @dns_get_record($name, $kinds[$type]) : false;
        if ($records === false) {
            return null;
        }
        $values = [];
        foreach ($records as $record) {
            if ($type === 'NS' && ($record['host'] ?? '') !== $name) {
                continue;
            }
            $value = match ($type) {
                'A' => $record['ip'] ?? null,
                'AAAA' => $record['ipv6'] ?? null,
                'TXT' => is_array($record['entries'] ?? null) ? implode('', array_filter($record['entries'], is_string(...))) : ($record['txt'] ?? null),
                default => $record['target'] ?? null,
            };
            if (! is_string($value)) {
                continue;
            }
            $value = match ($type) {
                'A', 'AAAA' => Ip::normal($value),
                'TXT' => (string) preg_replace('/[^\x20-\x7e]/', '?', $value),
                default => in_array($value, ['', '.'], true) ? '' : DnsName::normal($value),
            };
            if ($value !== null) {
                $values[] = $type === 'MX' ? (is_int($record['pri'] ?? null) ? $record['pri'] : 0).' '.$value : $value;
            }
        }

        return $values;
    }

    private static function host(string $address): string
    {
        return str_contains($address, ':') ? '['.$address.']' : $address;
    }
}
