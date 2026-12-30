<?php

declare(strict_types=1);

// A mail server for SmtpCheckTest: php smtp-server.php '<json>'. Prints its port, then talks to one client:
// {"greeting": ["220 hi"], "ehlo": ["250-x", "250 AUTH LOGIN PLAIN"], "auth": "235 ok", "mail": "250 ok", "rcpt": "250 ok", "data": "250 ok",
//  "cert": a file with certificate and key: offers STARTTLS, "record": a file for what the client says,
//  "late": seconds before the answer to the mail itself, "flood": what: after this answer lines without an end,
//  "wait": milliseconds before every line, "byte": milliseconds before every byte, "silent": seconds to say nothing after taking the connection}

/** @var list<string> $argv */
$argv = $_SERVER['argv'];
/** @var array<string, int|string|list<string>> $given */
$given = json_decode($argv[1] ?? '{}', true, 8, JSON_THROW_ON_ERROR);
$says = $given + ['greeting' => '220 mail.example.org ESMTP', 'ehlo' => ['250-mail.example.org', '250 AUTH LOGIN PLAIN'], 'auth' => '235 2.7.0 ok', 'mail' => '250 ok', 'rcpt' => '250 ok', 'data' => '250 queued',
    'quit' => '221 bye', 'start' => '354 go on', 'other' => '250 ok', 'wait' => 0, 'byte' => 0, 'silent' => 0];
if (isset($given['cert'])) {
    $says['ehlo'] = $given['ehlo'] ?? ['250-mail.example.org', '250 STARTTLS'];
}
$server = stream_socket_server('tcp://127.0.0.1:0', $code, $error, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, stream_context_create(isset($given['cert']) ? ['ssl' => ['local_cert' => $given['cert']]] : []));
if ($server === false) {
    throw new RuntimeException('No port for the mail server of the test.');
}
echo substr((string) strrchr((string) stream_socket_get_name($server, false), ':'), 1), "\n";
$client = stream_socket_accept($server, 10);
if ($client !== false) {
    sleep((int) $says['silent']);
    $say = function (string $what) use ($client, $says): void {
        sleep($what === 'data' ? (int) ($says['late'] ?? 0) : 0);
        do {
            $more = ($says['flood'] ?? '') === $what && @fwrite($client, '250-'.str_repeat('x', 4000)."\r\n") !== false;
        } while ($more);
        foreach ((array) $says[$what] as $line) {
            usleep((int) $says['wait'] * 1000);
            foreach ($says['byte'] > 0 ? str_split($line."\r\n") : [$line."\r\n"] as $part) {
                usleep((int) $says['byte'] * 1000);
                @fwrite($client, $part); // the check may have gone meanwhile
            }
        }
    };
    $say('greeting');
    $mail = false;
    while (($line = fgets($client)) !== false) {
        $word = strtoupper(substr(trim($line), 0, 4));
        if (is_string($given['record'] ?? null)) {
            file_put_contents($given['record'], $line, FILE_APPEND);
        }
        if ($word === 'STAR' && isset($given['cert']) && ! $mail) {
            fwrite($client, "220 go on\r\n");
            stream_set_blocking($client, true);
            if (@stream_socket_enable_crypto($client, true, STREAM_CRYPTO_METHOD_TLS_SERVER) !== true) {
                break;
            }

            continue;
        }
        if ($mail && trim($line) !== '.') {
            continue;
        }
        $say($mail ? 'data' : match ($word) {
            'EHLO', 'HELO' => 'ehlo', 'AUTH' => 'auth', 'MAIL' => 'mail', 'RCPT' => 'rcpt', 'DATA' => 'start', 'QUIT' => 'quit', default => 'other',
        });
        $mail = ! $mail && $word === 'DATA';
    }
}
