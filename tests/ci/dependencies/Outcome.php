<?php

declare(strict_types=1);

namespace KasminCi\Dependencies;

/**
 * What becomes of a candidate, decided from the audits before and after and from what changed.
 *
 * none       nothing to update
 * waiting    the CI cannot get green yet: an advisory of Composer is open whose fix is younger than three days
 * blocked    the same, but a person has to know: a high or critical fix is held back by it, or it has been open for days
 * ready      may be tested
 *
 * Only an advisory of Composer blocks: the CI of a pull request runs "composer audit" and fails on every one. It does not run
 * "npm audit", so an open advisory of npm is reported, but it never holds back a release that closes others.
 *
 * @phpstan-import-type Advisory from Advisories
 */
final class Outcome
{
    private const int PATIENCE_DAYS = 3;

    /**
     * @param  list<Advisory>  $before
     * @param  list<Advisory>  $after
     * @return array{state: 'none'|'waiting'|'blocked'|'ready', reasons: list<string>, notices: list<string>}
     */
    public static function decide(array $before, array $after, bool $changed, int $now): array
    {
        $blocking = array_values(array_filter($after, fn (array $a): bool => $a['manager'] === 'composer'));
        $notices = [];
        foreach ($after as $advisory) {
            if ($advisory['manager'] === 'npm' && Advisories::urgent([$advisory])) {
                $notices[] = "npm: {$advisory['package']} has an open advisory that is {$advisory['severity']} ({$advisory['id']}), and no version closes it yet. It concerns only the build and the tests.";
            }
        }
        if ($blocking === []) {
            return ['state' => $changed ? 'ready' : 'none', 'reasons' => [], 'notices' => $notices];
        }
        $names = implode(', ', array_unique(array_map(fn (array $a): string => "{$a['package']} ({$a['id']}, {$a['severity']})", $blocking)));
        $reasons = [];
        if (Advisories::urgent($blocking)) {
            $reasons[] = "No version closes a high or critical advisory yet: {$names}.";
        }
        if (Advisories::urgent(Advisories::closed($before, $after))) {
            $reasons[] = "The fix of a high or critical advisory is ready, but the CI stays red because of: {$names}. An entry in config.audit.ignore of composer.json would let it through.";
        }
        $old = array_filter($blocking, fn (array $a): bool => $a['reported'] !== '' && strtotime($a['reported']) < $now - self::PATIENCE_DAYS * 86400);
        if ($reasons === [] && $old !== []) {
            $reasons[] = 'Open for more than '.self::PATIENCE_DAYS." days: {$names}.";
        }

        return ['state' => $reasons === [] ? 'waiting' : 'blocked', 'reasons' => $reasons, 'notices' => $notices];
    }
}
