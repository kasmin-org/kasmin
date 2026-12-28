<?php

declare(strict_types=1);

namespace KasminCi\Dependencies;

/**
 * Are the packages of an update cleared? Decided twice from the same facts: for the report of the cycle and, on its own, by the job that
 * releases. "ok" needs all of it: nothing a program stops for, every file of every session read, no session with a finding – and after
 * a repair at least as many tests and assertions as before.
 *
 * Code of a package is never released because the scanner alone found nothing: a scanner knows patterns, not intentions. Without the
 * sessions only an update without such code goes on. Whether they start is decided in one place, lib.sh.
 */
final class Clearance
{
    /**
     * @param  array<array-key, mixed>  $input  input.json of sources.sh
     * @param  bool  $ai  the sessions of the review were started
     * @param  list<string>  $verdicts  of all sessions there can be, '' for those that were not needed
     * @param  string  $first  numbers of the tests before a repair, $last: at the end; both '' when nothing was repaired
     * @return array{state: 'ok'|'suspicious'|'unreviewed', reasons: list<string>}
     */
    public static function decide(array $input, bool $ai, array $verdicts, string $first, string $last): array
    {
        if (! array_is_list(Json::array($input, 'sessions')) || ! array_key_exists('sessions', $input) || ! array_key_exists('stop', $input) || ! array_key_exists('code', $input)) {
            return ['state' => 'unreviewed', 'reasons' => ['The facts about the packages are missing.']];
        }
        $sessions = array_map(fn (mixed $files): array => is_array($files) ? array_values(array_filter($files, is_string(...))) : [], Json::array($input, 'sessions'));
        $stop = Json::strings($input, 'stop');
        if ($first !== $last && ! self::enough($first, $last)) {
            $stop[] = "After the repair fewer tests or assertions ran than before, or more were skipped ({$first} → ".Json::first($last, 'unknown').').';
        }
        if ($ai) {
            return Verdict::decide(array_slice($verdicts, 0, count($sessions)), $sessions, $stop);
        }
        if ($stop !== []) {
            return ['state' => 'suspicious', 'reasons' => $stop];
        }
        $code = Json::strings($input, 'code');
        $look = Json::strings($input, 'look');

        return $code === [] && $look === []
            ? ['state' => 'ok', 'reasons' => []]
            : ['state' => 'unreviewed', 'reasons' => [
                'No pull request of Dependabot started this run, so nobody has read the changed code. Either read it and merge the pull request yourself, or wait: once Dependabot proposes the update, the next night reviews it.',
                ...($code === [] ? [] : ['Code changed in: '.implode(', ', array_slice($code, 0, 30)).(count($code) > 30 ? ' and '.(count($code) - 30).' more' : '').'.']),
                ...array_slice($look, 0, 20),
            ]];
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
