<?php

declare(strict_types=1);

namespace KasminCi\Dependencies;

use RuntimeException;

/**
 * Turns the differences of two installations into texts for the sessions that read them. Every difference is shown completely, whatever kind of
 * file it is; what cannot be shown or does not fit makes the update wait for a person. The packages themselves (and a CLAUDE.md in them) never
 * lie in a folder Claude works in, only texts with names of our own.
 *
 * The tools for checks and tests never get into a release. They are shown last and only as far as there is room; what is left is named.
 *
 * @phpstan-import-type Difference from Trees
 *
 * @phpstan-type Prepared array{files: array<int, array{path: string, heading: string}>, stop: list<string>, wait: list<string>, unread: list<string>}
 */
final class Review
{
    /** The workflow has as many review jobs (dependency-cycle.yml). A session reads about a third of what its memory holds. */
    public const int SESSIONS = 12;

    public const int PER_SESSION = 330_000;

    /** What all sessions together can read, with room for the headings. */
    public const int MOST = self::SESSIONS * 297_000;

    /** So many sessions may be added for tools. */
    private const int FOR_TOOLS = 2;

    /**
     * Writes both sides of every difference as <out>/old/<n>.txt and <out>/new/<n>.txt, for "git diff", and binary files whose content might be a
     * program as a list for Node.
     *
     * @param  list<Difference>  $differences
     * @param  array<string, string>  $tree  the old installation
     * @param  bool  $release  tools are only named where a release would stop
     * @return Prepared
     */
    public static function prepare(array $differences, string $old, string $new, array $tree, string $out, bool $release): array
    {
        $files = $stop = $wait = $programs = [];
        $scan = new PackageScan;
        // Built files often get a new name. Whether something in them is new for the package is asked for the search only; they are shown as new.
        $gone = [];
        foreach ($differences as ['path' => $path, 'new' => $is]) {
            if ($is === '' && ! is_link("{$old}/{$path}")) {
                $gone[Trees::package($path)] = ($gone[Trees::package($path)] ?? '').self::read("{$old}/{$path}")."\n";
            }
        }
        foreach ($differences as $n => ['path' => $path, 'old' => $was, 'new' => $is]) {
            $before = is_link("{$old}/{$path}") || $was === '' ? '' : self::read("{$old}/{$path}");
            $after = is_link("{$new}/{$path}") || $is === '' ? '' : self::read("{$new}/{$path}");
            $heading = $was === '' ? "new {$is}" : ($is === '' ? "gone {$was}" : "{$was} → {$is}");
            if (str_starts_with($is, 'neither')) {
                $wait[] = "{$path}: neither a file nor a link";
            }
            $closed = Text::closed($after);
            if ($closed !== null || ! Text::isText($after)) {
                if ($closed !== null) {
                    $wait[] = "{$path}: {$closed}, which nobody can read";
                    $heading .= " [{$closed}]";
                    [$before, $after] = ['', '']; // its readable parts would only hide that the rest is not
                } elseif (Text::isPhp($after)) {
                    $stop[] = "{$path}: looks like no text, but PHP would run it";
                } else {
                    $programs[] = "{$new}/{$path}";
                }
            } else {
                // The text says it all: what a text is does not need a checksum.
                $heading = (string) preg_replace('/ \d+ bytes, SHA-256 [0-9a-f]{64}/', '', $heading);
                $found = $after === '' ? [] : $scan->look($path, $was === '' ? $gone[Trees::package($path)] ?? '' : $before, $after);
                $heading .= $found === [] ? '' : ' [the search found: '.implode(', ', $found).']';
            }
            $files[$n] = ['path' => $path, 'heading' => $heading];
            // An empty side as well, so that git has something to compare; what a file is stands in the heading.
            self::write(sprintf('%s/old/%05d.txt', $out, $n), Text::show($before));
            self::write(sprintf('%s/new/%05d.txt', $out, $n), Text::show($after));
        }
        self::write("{$out}/programs", implode("\0", $programs));
        array_push($stop, ...$scan->stops($old, $tree));

        if ($release) {
            return ['files' => $files, 'stop' => $stop, 'wait' => $wait, 'unread' => []];
        }
        $closed = array_count_values(array_map(Trees::package(...), $wait));

        return ['files' => $files, 'stop' => [], 'wait' => [], 'unread' => [...$stop, ...array_map(fn (string $p, int $n): string => "{$p}: {$n} compiled or packed files (a tool for checks and tests)", array_keys($closed), $closed)]];
    }

    /**
     * @param  Prepared  $release
     * @param  Prepared  $tools
     * @param  string  $dir  has release.diff, tools.diff and own.patch
     * @param  bool  $anyway  write the texts although a person has to look, for the attack tests
     * @return array{sessions: list<list<string>>, stop: list<string>, wait: list<string>, unread: list<string>, release: int} sessions: the names of the texts, written to <dir>/input/session-<n>/
     */
    public static function sessions(array $release, array $tools, string $dir, bool $anyway = false): array
    {
        $wait = $release['wait'];
        $unread = $tools['unread'];
        $needed = (int) filesize("{$dir}/release.diff") + (int) filesize("{$dir}/own.patch");
        if ($needed > self::MOST) {
            $sizes = [];
            foreach (self::sections("{$dir}/release.diff", $release) as ['path' => $path, 'text' => $text]) {
                $package = Trees::package($path);
                $sizes[$package] = ($sizes[$package] ?? 0) + strlen($text);
            }
            arsort($sizes);
            $largest = implode(', ', array_map(fn (string $p, int $s): string => $p.' '.self::size($s), array_keys(array_slice($sizes, 0, 5)), array_slice($sizes, 0, 5)));
            $wait[] = 'There is more to read than '.self::SESSIONS.' sessions can: '.self::size($needed).' of changes, at most '.self::size(self::MOST).". The largest: {$largest}.";
        }
        $result = ['sessions' => [], 'stop' => $release['stop'], 'wait' => $wait, 'unread' => $unread, 'release' => count($release['files'])];
        // Whatever the sessions said, a person has to look: then it would only cost.
        if (($release['stop'] !== [] || $wait !== []) && ! $anyway) {
            return $result;
        }
        $texts = new Sessions("{$dir}/input");
        if (filesize("{$dir}/own.patch") > 0) {
            $texts->add('kasmin-own-changes', "The repair of Kasmin's own code", Text::show(self::read("{$dir}/own.patch")));
        }
        foreach (self::sections("{$dir}/release.diff", $release) as ['title' => $title, 'text' => $text]) {
            $texts->add('release', $title, $text);
        }
        $most = min(self::SESSIONS, $texts->count() + self::FOR_TOOLS);
        $left = [];
        foreach (self::sections("{$dir}/tools.diff", $tools) as ['path' => $path, 'title' => $title, 'text' => $text]) {
            if (! $texts->add('tools', $title, $text, $most)) {
                $left[Trees::package($path)] = ($left[Trees::package($path)] ?? 0) + 1;
            }
        }
        foreach ($left as $package => $count) {
            $result['unread'][] = "{$package}: {$count} changed files (a tool for checks and tests)";
        }

        $sessions = $texts->finish();

        return count($sessions) > self::SESSIONS ? ['wait' => ['There is more to read than '.self::SESSIONS.' sessions can.']] + $result : ['sessions' => $sessions] + $result;
    }

    /**
     * The parts of "git diff old new" with their headings. The names in it are ours, and every line of a content begins with a blank, "+", "-" or
     * "\", so no content can look like the beginning of a part.
     *
     * @param  Prepared  $prepared
     * @return iterable<array{path: string, title: string, text: string}>
     */
    private static function sections(string $file, array $prepared): iterable
    {
        $diff = fopen($file, 'rb');
        $n = null;
        $text = '';
        $part = function (int $n, string $text) use ($prepared): array {
            $known = $prepared['files'][$n] ?? throw new RuntimeException('a change has no heading');

            return ['path' => $known['path'], 'title' => self::line($known['path']).': '.$known['heading'], 'text' => $text];
        };
        $shown = [];
        while ($diff !== false && ($line = fgets($diff)) !== false) {
            if (preg_match('~^diff --git a/(?:old|new)/(\d{5})\.txt b/(?:old|new)/\1\.txt$~', $line, $match) === 1) {
                if ($n !== null) {
                    yield $part($n, $text);
                }
                [$n, $text] = [(int) $match[1], ''];
                $shown[$n] = true;
            } elseif (preg_match('/^(index |--- |\+\+\+ |new file|deleted file|old mode|new mode)/', $line) !== 1 || str_contains($text, '@@ ')) {
                $text .= $line;
            }
        }
        if ($n !== null) {
            yield $part($n, $text);
        }
        // Only the mode or a link changed, or nobody can read it: the heading says it all.
        foreach (array_keys(array_diff_key($prepared['files'], $shown)) as $other) {
            yield $part($other, "(nothing more to show)\n");
        }
    }

    private static function read(string $file): string
    {
        $content = file_get_contents($file);

        return $content === false ? throw new RuntimeException("{$file} cannot be read") : $content;
    }

    /** Never believed: a full disk cuts a file without a word. */
    public static function write(string $file, string $text): void
    {
        if (file_put_contents($file, $text) !== strlen($text)) {
            throw new RuntimeException("{$file} could not be written completely");
        }
    }

    private static function size(int $bytes): string
    {
        return $bytes < 1_000_000 ? (int) ceil($bytes / 1000).' kB' : round($bytes / 1_000_000, 1).' MB';
    }

    /** A name from outside in one printable line. */
    private static function line(string $text): string
    {
        return str_replace("\n", '<U+000A>', Text::show($text));
    }
}
