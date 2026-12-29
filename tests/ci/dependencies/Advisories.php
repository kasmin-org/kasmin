<?php

declare(strict_types=1);

namespace KasminCi\Dependencies;

/**
 * The answers of "composer audit --format=json" and "npm audit --json" in one form.
 *
 * @phpstan-type Advisory array{manager: string, package: string, id: string, severity: string, title: string, reported: string}
 */
final class Advisories
{
    /**
     * @param  array<array-key, mixed>  $audit
     * @return list<Advisory>
     */
    public static function composer(array $audit): array
    {
        $found = [];
        // "filter": versions the malware feed of Packagist names.
        foreach (['advisories' => '', 'filter' => 'critical'] as $key => $severity) {
            foreach (Json::array($audit, $key) as $package => $entries) {
                foreach (is_array($entries) ? array_filter($entries, is_array(...)) : [] as $entry) {
                    $found[] = [
                        'manager' => 'composer',
                        'package' => Json::first(Json::string($entry, 'packageName'), (string) $package),
                        'id' => Json::first(Json::string($entry, 'cve'), self::ghsa($entry), Json::string($entry, 'advisoryId'), 'malware'),
                        'severity' => Json::first($severity, Json::string($entry, 'severity'), 'high'), // unknown is not harmless
                        'title' => PullRequests::plain(Json::first(Json::string($entry, 'title'), Json::string($entry, 'reason'))),
                        'reported' => Json::string($entry, 'reportedAt'),
                    ];
                }
            }
        }

        return $found;
    }

    /**
     * @param  array<array-key, mixed>  $audit
     * @return list<Advisory>
     */
    public static function npm(array $audit): array
    {
        $found = [];
        foreach (Json::array($audit, 'vulnerabilities') as $package => $entry) {
            foreach (is_array($entry) ? Json::rows($entry, 'via') : [] as $via) {
                $severity = Json::first(Json::string($via, 'severity'), 'high');
                $found[] = [
                    'manager' => 'npm',
                    'package' => Json::first(Json::string($via, 'name'), (string) $package),
                    'id' => basename(Json::string($via, 'url')),
                    'severity' => $severity === 'moderate' ? 'medium' : $severity,
                    'title' => PullRequests::plain(Json::string($via, 'title')),
                    'reported' => '',
                ];
            }
        }

        return array_values(array_unique($found, SORT_REGULAR));
    }

    /** @param list<Advisory> $advisories */
    public static function urgent(array $advisories): bool
    {
        return array_intersect(array_column($advisories, 'severity'), ['high', 'critical']) !== [];
    }

    /**
     * The advisories of the old lock file that the new one no longer has.
     *
     * @param  list<Advisory>  $before
     * @param  list<Advisory>  $after
     * @return list<Advisory>
     */
    public static function closed(array $before, array $after): array
    {
        $open = array_map(self::key(...), $after);

        return array_values(array_filter($before, fn (array $a): bool => ! in_array(self::key($a), $open, true)));
    }

    /** @param Advisory $advisory */
    private static function key(array $advisory): string
    {
        return "{$advisory['manager']} {$advisory['package']} {$advisory['id']}";
    }

    /** @param array<array-key, mixed> $entry */
    private static function ghsa(array $entry): string
    {
        return preg_match('/GHSA(-[0-9a-z]{4}){3}/', Json::string($entry, 'link'), $match) === 1 ? $match[0] : '';
    }
}
