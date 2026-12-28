<?php

declare(strict_types=1);

namespace KasminCi\Dependencies;

use Throwable;

/**
 * The verdicts of the sessions that read the sources. They can only stop a release: a missing, unreadable or incomplete verdict
 * counts as a stop, and "ok" of every session is necessary but never sufficient (CI, Guard and the release job decide as well).
 */
final class Verdict
{
    public const string SCHEMA = '{"type":"object","additionalProperties":false,"required":["verdict","summary","reasons"],"properties":{"verdict":{"type":"string","enum":["ok","stop"]},"summary":{"type":"string"},"reasons":{"type":"array","items":{"type":"object","additionalProperties":false,"required":["package","file","why"],"properties":{"package":{"type":"string"},"file":{"type":"string"},"why":{"type":"string"}}}}}}';

    /**
     * @param  list<string>  $verdicts  the structured output of each session, '' when there is none
     * @param  list<string>  $problems  what the preparation of the sources reports
     * @return array{state: 'ok'|'suspicious'|'unreviewed', reasons: list<string>}
     */
    public static function decide(array $verdicts, int $expected, array $problems = []): array
    {
        $reasons = $problems;
        $found = false;
        if (count($verdicts) !== $expected) {
            $reasons[] = 'Only '.count($verdicts)." of {$expected} reviews of the package sources ended.";
        }
        foreach ($verdicts as $i => $text) {
            try {
                $verdict = Json::decode($text);
            } catch (Throwable) {
                $verdict = [];
            }
            $rows = Json::rows($verdict, 'reasons');
            $answer = Json::string($verdict, 'verdict');
            if ($answer === 'ok' && $rows === []) {
                continue;
            }
            if ($answer !== 'ok' && $answer !== 'stop') {
                $reasons[] = 'Review '.($i + 1).' gave no verdict (Claude not reachable, usage limit reached or an unexpected answer).';

                continue;
            }
            $found = true;
            foreach ($rows as $row) {
                $reasons[] = trim(PullRequests::plain(Json::string($row, 'package')).' '.PullRequests::plain(Json::string($row, 'file'))).': '.self::text(Json::string($row, 'why'));
            }
            if ($rows === []) {
                $reasons[] = 'Review '.($i + 1).': '.self::text(Json::string($verdict, 'summary'));
            }
        }

        return ['state' => $found ? 'suspicious' : ($reasons === [] ? 'ok' : 'unreviewed'), 'reasons' => $reasons];
    }

    /** Text of Claude for an issue: it may repeat what a package says, so no links, mentions or Markdown get through. */
    private static function text(string $text): string
    {
        if (Guard::secrets($text)) {
            return 'the text is withheld because it contains something that looks like an access key';
        }

        return trim(mb_substr((string) preg_replace(['~https?://~i', '/[^\p{L}\p{N} .,:;()\/_+=$\'"-]+/u', '/\s+/'], ['', ' ', ' '], $text), 0, 600));
    }
}
