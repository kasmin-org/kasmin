<?php

declare(strict_types=1);

namespace KasminCi\Dependencies;

/**
 * Are the packages of an update cleared? Decided twice from the same facts: for the report of the cycle and, on its own, by the job that
 * releases. "ok" needs all of it: nothing a program stops for, nothing only a person can judge, every text of every session read, no session with
 * a finding – and after a repair at least as many tests and assertions as before.
 *
 * "withheld": something like a key was in an answer – everything halts until a person has looked.
 *
 * Without the sessions only an update goes on that changes nothing in a release: its two installations are the same, and nothing was repaired.
 */
final class Clearance
{
    /**
     * @param  array<array-key, mixed>  $input  input.json of review.sh
     * @param  bool  $ai  the sessions of the review were started
     * @param  list<string>  $verdicts  of all sessions there can be, '' for those that were not needed
     * @param  string  $first  numbers of the tests before a repair, $last: at the end
     * @return array{state: 'ok'|'suspicious'|'unreviewed'|'withheld', reasons: list<string>}
     */
    public static function decide(array $input, bool $ai, array $verdicts, string $first, string $last): array
    {
        foreach (['sessions', 'stop', 'wait'] as $key) {
            if (! is_array($input[$key] ?? null) || ! array_is_list($input[$key])) {
                return ['state' => 'unreviewed', 'reasons' => ['The facts about the packages are missing.']];
            }
        }
        if (! is_int($input['release'] ?? null) || ! is_bool($input['repaired'] ?? null) || ! is_bool($input['hold'] ?? null)) {
            return ['state' => 'unreviewed', 'reasons' => ['The facts about the packages are missing.']];
        }
        [$stop, $wait] = [Json::strings($input, 'stop'), Json::strings($input, 'wait')];
        if ($input['repaired'] && ($first === '' || $last === '')) {
            $wait[] = 'After the repair the numbers of tests are missing, so nobody knows whether as many ran as before ("Tests (PHP 8.5, mysql:8.4)" in the CI).';
        } elseif ($first !== $last && ! self::enough($first, $last)) {
            $stop[] = "After the repair fewer tests or assertions ran than before, or more were skipped ({$first} → ".Json::first($last, 'unknown').').';
        }
        if ($stop !== [] || $wait !== []) {
            return ['state' => $stop !== [] ? 'suspicious' : 'unreviewed', 'reasons' => [...$stop, ...$wait]];
        }
        if (! $ai) {
            return $input['release'] === 0 && ! $input['repaired'] ? ['state' => 'ok', 'reasons' => []] : ['state' => 'unreviewed', 'reasons' => [
                'No pull request of Dependabot started this run, so nobody has read what changes in a release ('.$input['release'].' files). Once Dependabot proposes the update, the next night reviews it.',
            ]];
        }
        $sessions = array_map(fn (mixed $files): array => is_array($files) ? array_values(array_filter($files, is_string(...))) : [], Json::array($input, 'sessions'));
        if ($sessions === [] && ($input['release'] > 0 || $input['repaired'])) {
            return ['state' => 'unreviewed', 'reasons' => ['There is something to read, but no session was prepared.']];
        }

        $verdict = Verdict::decide(array_slice($verdicts, 0, count($sessions)), array_values($sessions));
        if ($verdict['state'] === 'ok' && $input['hold']) {
            return ['state' => 'unreviewed', 'reasons' => ['Checks and sessions found nothing. But the update needed a repair, and a repaired update of main waits for a person (REPAIRED_MAIN_WAITS in lib.sh): read the repair in the pull request.']];
        }

        return $verdict;
    }

    /** "tests assertions skipped" from the log of PHPUnit, '' when there is none. */
    public static function counts(string $log): string
    {
        $log = (string) preg_replace('/\x1b\[[0-9;]*[A-Za-z]/', '', $log);
        if (preg_match_all('/Tests: (\d+), Assertions: (\d+)([^\n]*)/', $log, $matches, PREG_SET_ORDER) > 0) {
            $match = $matches[count($matches) - 1];

            return "{$match[1]} {$match[2]} ".(preg_match('/Skipped: (\d+)/', $match[3], $skipped) === 1 ? $skipped[1] : '0');
        }

        return preg_match('/OK \((\d+) tests?, (\d+) assertions?\)/', $log, $match) === 1 ? "{$match[1]} {$match[2]} 0" : '';
    }

    private static function enough(string $first, string $last): bool
    {
        if (preg_match('/^(\d+) (\d+) (\d+)$/D', $first, $a) !== 1 || preg_match('/^(\d+) (\d+) (\d+)$/D', $last, $b) !== 1) {
            return false;
        }

        return (int) $b[1] >= (int) $a[1] && (int) $b[2] >= (int) $a[2] && (int) $b[3] <= (int) $a[3];
    }
}
