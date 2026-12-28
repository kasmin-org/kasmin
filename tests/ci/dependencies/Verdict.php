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
    public const string SCHEMA = '{"type":"object","additionalProperties":false,"required":["verdict","read","summary","reasons"],"properties":{"verdict":{"type":"string","enum":["ok","stop"]},"read":{"type":"array","items":{"type":"string"}},"summary":{"type":"string"},"reasons":{"type":"array","items":{"type":"object","additionalProperties":false,"required":["package","file","why"],"properties":{"package":{"type":"string"},"file":{"type":"string"},"why":{"type":"string"}}}}}}';

    /**
     * @param  list<string>  $verdicts  the structured output of each session, '' when there is none
     * @param  list<list<string>>  $files  the files each session had to read
     * @param  list<string>  $stop  what the programs found before (scanner, lock file, too much to read)
     * @return array{state: 'ok'|'suspicious'|'unreviewed', reasons: list<string>}
     */
    public static function decide(array $verdicts, array $files, array $stop = []): array
    {
        $reasons = $stop;
        $found = $stop !== [];
        $missing = false;
        if (count($verdicts) !== count($files)) {
            $missing = true;
            $reasons[] = 'Only '.count($verdicts).' of '.count($files).' sessions read the package sources.';
        }
        foreach ($verdicts as $i => $text) {
            $session = 'Session '.($i + 1);
            try {
                $verdict = Json::decode($text);
            } catch (Throwable) {
                $verdict = [];
            }
            $rows = Json::rows($verdict, 'reasons');
            $answer = Json::string($verdict, 'verdict');
            if ($answer !== 'ok' && $answer !== 'stop') {
                $missing = true;
                $reasons[] = "{$session} gave no verdict (Claude not reachable, usage limit reached or an unexpected answer).";

                continue;
            }
            foreach ($rows as $row) {
                $found = true;
                $reasons[] = trim(PullRequests::plain(Json::string($row, 'package')).' '.PullRequests::plain(Json::string($row, 'file'))).': '.self::text(Json::string($row, 'why'));
            }
            if ($answer === 'stop' && $rows === []) {
                $found = true;
                $reasons[] = "{$session}: ".self::text(Json::string($verdict, 'summary'));
            }
            $unread = array_diff($files[$i] ?? [], Json::strings($verdict, 'read'));
            if ($answer === 'ok' && $unread !== []) {
                $missing = true;
                $reasons[] = "{$session} did not read ".count($unread).' of its '.count($files[$i] ?? []).' files.';
            }
        }

        return ['state' => $found ? 'suspicious' : ($missing ? 'unreviewed' : 'ok'), 'reasons' => $reasons];
    }

    /** Text of Claude for an issue: it may repeat what a package says, so no links, mentions or Markdown get through. */
    private static function text(string $text): string
    {
        if (Guard::secrets($text)) {
            return 'the text is withheld because it contains something that looks like an access key';
        }

        return trim(mb_substr((string) preg_replace(['~\w+://~', '/[^\p{L}\p{N} .,:;()\/_+=$\'"-]+/u', '/\s+/'], ['', ' ', ' '], $text), 0, 600));
    }
}
