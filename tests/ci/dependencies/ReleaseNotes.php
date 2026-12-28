<?php

declare(strict_types=1);

namespace KasminCi\Dependencies;

use RuntimeException;

/**
 * VERSION and CHANGELOG.md of a release of the automation, and the changelog when main is merged into develop.
 *
 * @phpstan-import-type Change from Locks
 * @phpstan-import-type Advisory from Advisories
 */
final class ReleaseNotes
{
    private const string UNRELEASED = "## [Unreleased]\n";

    /** The next patch version. Nothing else is ever released automatically. */
    public static function next(string $version): string
    {
        if (preg_match('/^(\d+)\.(\d+)\.(\d+)$/D', trim($version), $part) !== 1) {
            throw new RuntimeException("The version {$version} is not X.Y.Z.");
        }

        return "{$part[1]}.{$part[2]}.".((int) $part[3] + 1);
    }

    /**
     * Moves the entries of [Unreleased] and those of the updates to the new release and renews the links at the end.
     *
     * @param  list<Change>  $changes
     * @param  list<Advisory>  $closed
     */
    public static function release(string $changelog, string $version, string $date, array $changes, array $closed): string
    {
        if (substr_count($changelog, self::UNRELEASED) !== 1 || str_contains($changelog, "## [{$version}]")) {
            throw new RuntimeException("CHANGELOG.md has no single section [Unreleased] or has {$version} already.");
        }
        [$head, $rest] = explode(self::UNRELEASED, $changelog, 2);
        $end = strpos($rest, "\n## [");
        $open = trim($end === false ? $rest : substr($rest, 0, $end));
        $after = $end === false ? '' : substr($rest, $end + 1);
        $entries = self::join($open, self::entries($changes, $closed));
        $changelog = $head.self::UNRELEASED."\n## [{$version}] - {$date}\n\n{$entries}\n\n".$after;
        $changelog = preg_replace(
            '~^\[Unreleased\]: (https://\S+/)compare/v[0-9.]+\.\.\.(\w+)$~m',
            "[Unreleased]: \$1compare/v{$version}...\$2\n[{$version}]: \$1releases/tag/v{$version}",
            $changelog, 1, $count,
        );
        if ($changelog === null || $count !== 1) {
            throw new RuntimeException('CHANGELOG.md has no link [Unreleased].');
        }

        return $changelog;
    }

    /**
     * @param  list<Change>  $changes
     * @param  list<Advisory>  $closed
     */
    public static function entries(array $changes, array $closed): string
    {
        $text = '';
        if ($closed !== []) {
            $items = array_map(fn (array $a): string => "  - {$a['package']}: ".Json::first((string) preg_replace('/^CVE-[\d-]+: /', '', $a['title']), 'advisory')." ({$a['id']}, {$a['severity']})", $closed);
            sort($items);
            $text .= "### Security\n\n- Dependency updates that close ".(count($closed) === 1 ? 'a published advisory' : count($closed).' published advisories').":\n".implode("\n", array_unique($items))."\n\n";
        }
        $lines = ['composer' => [], 'npm' => []];
        foreach ($changes as $change) {
            $lines[$change['manager']][] = "{$change['name']} {$change['to']}";
        }
        $list = '';
        foreach (['composer' => 'Composer', 'npm' => 'For the build and the tests (npm)'] as $manager => $title) {
            $names = self::short($lines[$manager]);
            $list .= $names === '' ? '' : "- {$title}: {$names}.\n";
        }

        return trim($text.($list === '' ? '' : "### Changed\n\n{$list}"));
    }

    /**
     * Both sides of the conflicts git left in the changelog: first the unreleased entries of develop, then the release of main.
     */
    public static function resolve(string $changelog): string
    {
        $resolved = preg_replace_callback(
            '/^<{7} [^\n]*\n(.*?)(?:^\|{7} [^\n]*\n.*?)?^={7}\n(.*?)^>{7} [^\n]*\n/ms',
            fn (array $side): string => trim($side[1]) === '' || trim($side[2]) === '' ? $side[1].$side[2] : rtrim($side[1])."\n\n".$side[2],
            $changelog,
        );
        if ($resolved === null || preg_match('/^(<{7}|={7}|>{7})/m', $resolved) !== 0) {
            throw new RuntimeException('The conflict in CHANGELOG.md has an unexpected form.');
        }

        return $resolved;
    }

    /** Adds the sections to those there are: a heading stands only once in a release. */
    private static function join(string $open, string $entries): string
    {
        $sections = fn (string $text): array => array_values(array_filter(array_map(trim(...), explode("\n### ", "\n".$text)), fn (string $part): bool => $part !== ''));
        $parts = $sections($open);
        foreach ($sections($entries) as $section) {
            [$heading, $text] = explode("\n", $section, 2) + [1 => ''];
            $known = array_key_first(array_filter($parts, fn (string $part): bool => explode("\n", $part, 2)[0] === $heading));
            if ($known === null) {
                $parts[] = $section;
            } else {
                $parts[$known] .= "\n".trim($text);
            }
        }

        // What stands before the first heading keeps its place without one.
        $lead = $open !== '' && ! str_starts_with($open, '### ') ? array_shift($parts) : null;

        return implode("\n\n", [...($lead === null ? [] : [$lead]), ...array_map(fn (string $part): string => "### {$part}", $parts)]);
    }

    /**
     * One entry per family (filament/*, @rolldown/*) instead of one per package.
     *
     * @param  list<string>  $packages  "name version"
     */
    private static function short(array $packages): string
    {
        $groups = [];
        foreach (array_unique($packages) as $package) {
            [$name, $version] = explode(' ', $package, 2);
            $vendor = str_contains($name, '/') ? strstr($name, '/', true) : $name;
            $groups["{$vendor} {$version}"][] = $name;
        }
        $names = [];
        foreach ($groups as $key => $members) {
            [$vendor, $version] = explode(' ', $key, 2);
            $names[] = (count($members) > 2 ? "{$vendor}/*" : implode(', ', $members))." {$version}";
        }
        sort($names);

        return str_replace("\n", "\n  ", wordwrap(str_replace('*', '\\*', implode(', ', $names)), 110));
    }
}
