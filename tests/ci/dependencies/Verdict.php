<?php

declare(strict_types=1);

namespace KasminCi\Dependencies;

use Throwable;

/**
 * The verdicts of the sessions that read the sources. They can only stop a release: a missing, unreadable or incomplete verdict
 * counts as a stop, and "ok" of every session is necessary but never sufficient (CI, scanner, Guard and the release job decide as well).
 */
final class Verdict
{
    /**
     * @param  list<string>  $verdicts  the output of answer.sh of each session, '' when there is none
     * @param  list<list<string>>  $files  the files each session had to read
     * @return array{state: 'ok'|'suspicious'|'unreviewed'|'withheld', reasons: list<string>}
     */
    public static function decide(array $verdicts, array $files): array
    {
        $reasons = [];
        $found = $missing = $withheld = false;
        if (count($verdicts) !== count($files)) {
            $missing = true;
            $reasons[] = 'Only '.count($verdicts).' of '.count($files).' sessions read the package sources.';
        }
        foreach ($verdicts as $i => $text) {
            $session = 'Session '.($i + 1);
            $none = Answer::missing($text);
            if ($none !== null) {
                $missing = true;
                $withheld = $withheld || $text === 'withheld';
                $reasons[] = "{$session}: {$none}";

                continue;
            }
            try {
                $verdict = Json::decode($text);
            } catch (Throwable) {
                $verdict = [];
            }
            $rows = Json::rows($verdict, 'reasons');
            $answer = Json::string($verdict, 'verdict');
            if ($answer !== 'ok' && $answer !== 'stop') {
                $missing = true;
                $reasons[] = "{$session}: ".Answer::missing('form');

                continue;
            }
            foreach ($rows as $row) {
                $found = true;
                $reasons[] = trim(PullRequests::plain(Json::string($row, 'package')).' '.PullRequests::plain(Json::string($row, 'file'))).': '.Answer::text(Json::string($row, 'why'));
            }
            if ($answer === 'stop' && $rows === []) {
                $found = true;
                $reasons[] = "{$session}: ".Answer::text(Json::string($verdict, 'summary'));
            }
            $unread = array_diff($files[$i] ?? [], array_map(basename(...), Json::strings($verdict, 'read')));
            if ($answer === 'ok' && $unread !== []) {
                $missing = true;
                $reasons[] = "{$session} did not read ".count($unread).' of its '.count($files[$i] ?? []).' files.';
            }
        }

        return ['state' => $withheld ? 'withheld' : ($found ? 'suspicious' : ($missing ? 'unreviewed' : 'ok')), 'reasons' => $reasons];
    }
}
