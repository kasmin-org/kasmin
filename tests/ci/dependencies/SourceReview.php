<?php

declare(strict_types=1);

namespace KasminCi\Dependencies;

/**
 * Divides what has to be read among the sessions: the changes of every package as text files with names of our own. The packages
 * themselves (and a CLAUDE.md in them) never lie in a folder Claude works in.
 *
 * What is part of an installation or builds its assets is shown completely; when it does not fit into the sessions, the release stops
 * and says so. Tools for checks and tests get what is left.
 *
 * @phpstan-import-type Change from Locks
 * @phpstan-import-type Facts from PackageFiles
 *
 * @phpstan-type Prepared array{change: Change, facts: Facts, diff: string}
 */
final class SourceReview
{
    /** The workflow has as many review jobs (dependency-cycle.yml). A session reads about a third of what its memory holds. */
    public const int SESSIONS = 12;

    private const int PER_SESSION = 330_000;

    private const int PIECE = 60_000;

    private const int PER_TOOL = 40_000;

    /**
     * @param  list<Prepared>  $packages
     * @param  string  $own  the repair of Kasmin's own code, without the baseline of PHPStan
     * @return array{sessions: list<array<string, string>>, stop: list<string>, look: list<string>, unread: list<string>, code: list<string>} sessions: file name => content; look: what somebody has to judge; code: the packages in which something changed that can run
     */
    public static function build(array $packages, string $own): array
    {
        $stop = $look = $unread = $code = $pieces = [];
        foreach (self::split(PackageFiles::wrap($own)) as $i => $text) {
            $pieces[] = ['needed' => true, 'name' => 'kasmin-own-changes-'.($i + 1), 'title' => "The repair of Kasmin's own code", 'about' => '', 'text' => $text];
        }
        // The packages of an installation first, the small ones before the large ones.
        usort($packages, fn (array $a, array $b): int => [self::rank($a), strlen($a['diff']), $a['change']['name']] <=> [self::rank($b), strlen($b['diff']), $b['change']['name']]);
        foreach ($packages as ['change' => $change, 'facts' => $facts, 'diff' => $diff]) {
            $title = PullRequests::plain($change['name']).' '.Json::first(PullRequests::plain($change['from']), 'new').' → '.PullRequests::plain($change['to']);
            foreach ([...$change['stop'], ...$facts['stop']] as $reason) {
                if ($change['role'] === 'tool') {
                    $unread[] = "{$title}: ".self::line($reason);
                } else {
                    $stop[] = "{$title}: ".self::line($reason);
                }
            }
            array_push($stop, ...array_map(fn (string $b): string => "{$title}: ".self::line($b), $facts['broken']));
            array_push($unread, ...array_map(fn (string $u): string => "{$title}: ".self::line($u), $facts['unread']));
            if ($change['code'] !== 'elsewhere' && ($facts['files'] !== [] || $facts['unread'] !== [] || $change['code'] === 'missing')) {
                $code[] = $title;
            }
            if ($change['role'] !== 'tool') {
                array_push($look, ...array_map(fn (string $l): string => "{$title}: ".self::line($l), $change['look']));
                foreach ($facts['files'] as $file) {
                    if ($file['look'] !== []) {
                        $look[] = "{$title}: ".self::line($file['path']).': '.implode(', ', $file['look']);
                    }
                }
            }
            $role = ['installed' => 'part of every installation', 'build' => 'builds the JavaScript and styles of a release', 'tool' => 'only checks and tests Kasmin'][$change['role']] ?? $change['role'];
            $about = implode("\n", array_map(self::line(...), [...$change['look'], ...$facts['notes'], ...array_map(fn (string $u): string => "Not shown completely: {$u}", $facts['unread'])]));
            $texts = [];
            $sections = Diff::views(self::sections($diff), array_column($facts['files'], 'path', 'id'));
            foreach ($facts['files'] as $file) {
                if (! isset($sections[$file['id']])) {
                    $stop[] = "{$title}: the change of ".self::line($file['path']).' could not be prepared';

                    continue;
                }
                $texts[] = ['rank' => $file['look'] === [] ? 1 : 0, 'text' => '=== '.self::line($file['path']).($file['look'] === [] ? '' : ' [the search found: '.implode(', ', $file['look']).']')."\n".$sections[$file['id']]];
            }
            usort($texts, fn (array $a, array $b): int => $a['rank'] <=> $b['rank']);
            $text = implode("\n", array_column($texts, 'text'));
            if ($change['role'] === 'tool' && strlen($text) > self::PER_TOOL) {
                $unread[] = "{$title}: only the first ".(self::PER_TOOL / 1000).' of '.(int) (strlen($text) / 1000).' kB of the changes';
                $text = mb_strcut($text, 0, self::PER_TOOL)."\n[the rest is not shown]\n";
            }
            $parts = $text === '' ? ["No change that can run.\n"] : self::split($text);
            foreach ($parts as $i => $part) {
                $pieces[] = [
                    'needed' => $change['role'] !== 'tool',
                    'name' => preg_replace('/[^a-z0-9.]+/i', '_', "{$change['name']}-{$change['to']}").(count($parts) > 1 ? '-part'.($i + 1) : ''),
                    'title' => "{$title} ({$change['manager']}, {$role})".(count($parts) > 1 ? ', part '.($i + 1).' of '.count($parts) : ''),
                    'about' => $i === 0 ? $about : '',
                    'text' => $part,
                ];
            }
        }
        $sessions = $sizes = [];
        foreach ($pieces as $number => $piece) {
            $length = strlen($piece['text']);
            $n = 0;
            while (isset($sizes[$n]) && $sizes[$n] + $length > self::PER_SESSION) {
                $n++;
            }
            if ($n >= self::SESSIONS) {
                if ($piece['needed']) {
                    $stop[] = "{$piece['title']}: too much to read in one night";
                } else {
                    $unread[] = "{$piece['title']}: too much to read in one night";
                }

                continue;
            }
            $file = sprintf('%03d-%s.txt', $number + 1, substr($piece['name'], 0, 80));
            $sizes[$n] = ($sizes[$n] ?? 0) + $length;
            $sessions[$n]['000-overview.txt'] = ($sessions[$n]['000-overview.txt'] ?? '')."## {$file}\n{$piece['title']}\n{$piece['about']}\n\n";
            $sessions[$n][$file] = $piece['text'];
        }

        return ['sessions' => array_values($sessions), 'stop' => $stop, 'look' => $look, 'unread' => $unread, 'code' => $code];
    }

    /** @param Prepared $package */
    private static function rank(array $package): int
    {
        return ['installed' => 0, 'build' => 1][$package['change']['role']] ?? 2;
    }

    /**
     * The parts of "git diff --no-index show/old show/new" by the number that is their file name. The names come from us and every line
     * of a content begins with a space, "+", "-" or "\", so no content can look like the beginning of a part.
     *
     * @return array<string, string>
     */
    private static function sections(string $diff): array
    {
        $sections = [];
        foreach (array_slice((array) preg_split('/^(?=diff --git )/m', "\n".$diff), 1) as $part) {
            $part = (string) $part;
            if (preg_match('~^diff --git a/show/(?:old|new)/(\d{5}\.txt) b/show/(?:old|new)/(\d{5}\.txt)$~m', $part, $match) !== 1) {
                continue;
            }
            $start = strpos($part, "\n@@ ");
            $sections[$match[2]] = $start === false ? "(only the file itself changed)\n" : substr($part, $start + 1);
        }

        return $sections;
    }

    /** @return list<string> */
    private static function split(string $text): array
    {
        $pieces = [];
        $piece = '';
        foreach (explode("\n", $text) as $line) {
            if (strlen($piece) + strlen($line) > self::PIECE) {
                $pieces[] = $piece;
                $piece = '';
            }
            $piece .= $line."\n";
        }

        return trim($piece) === '' ? $pieces : [...$pieces, $piece];
    }

    /** A name or text from outside in one printable line. */
    private static function line(string $text): string
    {
        return mb_substr((string) preg_replace('/[\p{C}\p{Z}\s]+/u', ' ', mb_scrub($text)), 0, 400);
    }
}
