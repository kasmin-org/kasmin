<?php

/*
 * CI only: a mail server that takes every mail and gives it to nobody (job "Installer"). The installer proves the sending of mails with a
 * code; the job reads the code from the subject of the last mail, which is written to a file.
 *
 * Usage: php tests/ci/mail-server.php <port> <file for the subject>
 */

$file = $argv[2] ?? '/tmp/mail-subject';
$server = stream_socket_server('tcp://127.0.0.1:'.($argv[1] ?? '2525'));
if ($server === false) {
    exit(1);
}
while (($client = @stream_socket_accept($server, 600)) !== false) { // ends when nobody has come for ten minutes
    $say = fn (string $line) => fwrite($client, $line."\r\n");
    $say('220 mail.example.org ESMTP');
    while (($line = fgets($client)) !== false) {
        $command = strtoupper(substr(trim($line), 0, 4));
        if ($command === 'DATA') {
            $say('354 go ahead');
            $mail = '';
            while (($line = fgets($client)) !== false && rtrim($line, "\r\n") !== '.') {
                $mail .= $line;
            }
            preg_match('/^Subject: (.*(?:\r?\n[ \t].*)*)/m', $mail, $subject);
            file_put_contents($file, preg_replace('/\r?\n[ \t]+/', ' ', $subject[1] ?? ''));
            $say('250 taken');
        } elseif ($command === 'QUIT') {
            $say('221 bye');
            break;
        } else {
            $say('250 ok');
        }
    }
    fclose($client);
}
