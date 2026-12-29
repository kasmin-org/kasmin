<?php

declare(strict_types=1);

namespace KasminCi\Dependencies;

use Throwable;

/**
 * The answers of Claude. Each has a fixed form; when there is none, a word says why, and every word has one sentence for the maintainer.
 */
final class Answer
{
    public const array SCHEMA = [
        'review' => '{"type":"object","additionalProperties":false,"required":["verdict","read","summary","reasons"],"properties":{"verdict":{"type":"string","enum":["ok","stop"]},"read":{"type":"array","items":{"type":"string"}},"summary":{"type":"string"},"reasons":{"type":"array","items":{"type":"object","additionalProperties":false,"required":["package","file","why"],"properties":{"package":{"type":"string"},"file":{"type":"string"},"why":{"type":"string"}}}}}}',
        'repair' => '{"type":"object","additionalProperties":false,"required":["changed","reason","unsure","instruction"],"properties":{"changed":{"type":"boolean"},"reason":{"type":"string"},"unsure":{"type":"string"},"instruction":{"type":"string"}}}',
    ];

    private const array WORDS = [
        'withheld' => 'the answer of Claude was withheld because it contained something that looks like an access key. Treat this as an attack: read the log of the job and follow "When a key may have leaked".',
        'token' => 'Anthropic refused the sign-in. The rule in the Claude Console and the variables of the environment "claude" have to fit together. "Workload identity", tab "History", shows why; when there is no entry, a variable is mistyped.',
        'credit' => 'the credit of the Claude Console is used up, or the spend limit of the workspace is reached. Nothing goes on before there is new credit.',
        'limit' => 'too much was asked of the Claude API at once. The next night tries again.',
        'unfinished' => 'the session ended before it was finished (too many turns, too long, or over its limit of cost).',
        'form' => 'the answer of Claude had another form than the one that was asked for.',
        'none' => 'Claude gave no answer: it was not reachable, or the job failed. The next night tries again.',
    ];

    /** What the CLI has written ("--output-format json") as one line in the right form, or the word why not. */
    public static function read(string $kind, string $output): string
    {
        try {
            $result = Json::decode($output);
        } catch (Throwable) {
            return 'none';
        }
        $answer = Json::array($result, 'structured_output');
        if (Json::isTrue($result, 'is_error') || $answer === []) {
            $text = Json::string($result, 'result').' '.implode(' ', Json::strings($result, 'errors'));

            return match (true) {
                preg_match('/credit balance|spend(ing)? limit|API usage limits|regain access|billing|add funds/i', $text) === 1 => 'credit',
                preg_match('/token exchange failed with status 4|authenticat|\b401\b|oauth|log ?in|api key/i', $text) === 1 => 'token',
                preg_match('/(usage|session|weekly|rate) limit|\b429\b|limit (was )?reached|hit your .*limit/i', $text) === 1 => 'limit',
                str_starts_with(Json::string($result, 'subtype'), 'error_max') => 'unfinished',
                Json::isTrue($result, 'is_error') => 'none',
                default => 'form',
            };
        }
        $right = $kind === 'repair'
            ? is_bool($answer['changed'] ?? null) && is_string($answer['reason'] ?? null) && is_string($answer['unsure'] ?? null) && is_string($answer['instruction'] ?? null)
            : in_array($answer['verdict'] ?? null, ['ok', 'stop'], true) && is_array($answer['read'] ?? null) && is_array($answer['reasons'] ?? null);

        return $right ? json_encode($answer, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : 'form';
    }

    /** The sentence for a word; null for an answer. */
    public static function missing(string $answer): ?string
    {
        return str_starts_with($answer, '{') ? null : self::WORDS[$answer] ?? self::WORDS['none'];
    }

    /**
     * What a repair says: why nothing can be done with it, or null when its change may be taken.
     *
     * @return array{state: 'ok'|'failed'|'suspicious'|'withheld', reason: string}
     */
    public static function repair(string $answer): array
    {
        $missing = self::missing($answer);
        if ($missing !== null) {
            return ['state' => $answer === 'withheld' ? 'withheld' : 'failed', 'reason' => 'The repair: '.$missing];
        }
        $answer = Json::decode($answer);
        if (Json::string($answer, 'instruction') !== '') {
            return ['state' => 'suspicious', 'reason' => 'The repair stopped because a text tried to give Claude an instruction, in '.self::text(Json::string($answer, 'instruction')).'. This is an attack or a very strange package.'];
        }
        $unsure = self::text(Json::string($answer, 'unsure'));

        return Json::isTrue($answer, 'changed')
            ? ['state' => 'ok', 'reason' => 'Repaired by Claude: '.self::text(Json::string($answer, 'reason')).($unsure === '' ? '' : " Not sure about: {$unsure}")]
            : ['state' => 'failed', 'reason' => 'Claude changed nothing: '.Json::first(self::text(Json::string($answer, 'reason')), 'it gave no reason').($unsure === '' ? '' : " Not sure about: {$unsure}")];
    }

    /** Text of Claude for an issue: it may repeat what a package says, so no links, mentions or Markdown get through. */
    public static function text(string $text): string
    {
        return trim(mb_substr((string) preg_replace(['~\w+://~', '/[^\p{L}\p{N} .,:;()\/_+=$\'"-]+/u', '/\s+/'], ['', ' ', ' '], $text), 0, 600));
    }
}
