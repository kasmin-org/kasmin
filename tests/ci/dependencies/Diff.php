<?php

declare(strict_types=1);

namespace KasminCi\Dependencies;

/**
 * The view of a change for the session that reads it, made from "git diff -U40". Two rules:
 *
 * - Every line that is new at its place is shown there. A block that only moved is shown completely where it stands now; only its old copy
 *   is replaced by a note. "It was in the old version already" is no reason to hide a line: it may have been dead code there, waiting for
 *   the next version to move it (attack test A-02).
 * - Around a change of a condition, a bracket or a jump the code it opens or closes is shown as well, not only the line itself.
 */
final class Diff
{
    private const int NEAR = 1;

    /** How far the code around a change is followed; as much as "git diff -U40" gives. */
    private const int WIDE = 40;

    private const int BEHIND = 8;

    /** Fewer lines than this are not worth a note. */
    private const int BLOCK = 8;

    /** At the end of a side these decide whether the code after them runs. */
    private const string DECIDES = '/^\s*(\}?\s*(if|else|elseif|while|for|foreach|switch|case|default|do)\b|return\b|exit\b|die\b|throw\b|break\b|continue\b|goto\b|\?>|<\?)|(&&|\|\||[?=]|=>|\breturn|!)\s*$/i';

    /**
     * @param  array<string, string>  $sections  number of the file => its part of the diff, without the head
     * @param  array<string, string>  $paths  number of the file => its path
     * @return array<string, string>
     */
    public static function views(array $sections, array $paths): array
    {
        $parsed = array_map(self::lines(...), $sections);
        $places = [];
        foreach ($parsed as $id => $lines) {
            foreach (self::runs($lines, '+') as $run) {
                for ($i = 0; $i + self::BLOCK <= count($run); $i++) {
                    $places[self::window($lines, $run, $i)] ??= [$id, $run, $i];
                }
            }
        }
        $views = [];
        foreach ($parsed as $id => $lines) {
            $views[$id] = self::view($lines, $parsed, $places, $paths, $id);
        }

        return $views;
    }

    /**
     * @param  list<array{string, string, int}>  $lines  sign, text, number in the new file (for "-": of the line it stood before)
     * @param  array<string, list<array{string, string, int}>>  $all
     * @param  array<string, array{string, list<int>, int}>  $places
     * @param  array<string, string>  $paths
     */
    private static function view(array $lines, array $all, array $places, array $paths, string $own): string
    {
        $notes = [];
        $silent = [];
        foreach (self::runs($lines, '-') as $run) {
            for ($i = 0; $i + self::BLOCK <= count($run); $i++) {
                $place = $places[self::window($lines, $run, $i)] ?? null;
                if ($place === null) {
                    continue;
                }
                [$id, $other, $start] = $place;
                $length = 0;
                while (isset($run[$i + $length], $other[$start + $length]) && $lines[$run[$i + $length]][1] === $all[$id][$other[$start + $length]][1]) {
                    $silent[$run[$i + $length]] = true;
                    $length++;
                }
                $notes[$run[$i]] = "- [{$length} lines that stood here are unchanged, and shown at ".($id === $own ? '' : ($paths[$id] ?? 'another file').', ').'line '.$all[$id][$other[$start]][2].']';
                $i += $length - 1;
            }
        }
        $keep = [];
        $count = count($lines);
        foreach (self::clusters($lines) as [$from, $to]) {
            $sides = ['-' => [], '+' => []];
            for ($i = $from; $i <= $to; $i++) {
                if ($lines[$i][0] !== ' ' && ! isset($silent[$i])) {
                    $sides[$lines[$i][0]][] = $lines[$i][1];
                }
            }
            $before = $after = self::NEAR;
            foreach ($sides as $side) {
                [$closes, $opens, $decides] = self::reach($side);
                $before = max($before, $closes === 0 ? 0 : self::partner($lines, $from, -1, $closes));
                $after = max($after, $opens === 0 ? 0 : self::partner($lines, $to, 1, $opens), $decides ? self::BEHIND : 0);
            }
            for ($i = max(0, $from - $before); $i <= min($count - 1, $to + $after); $i++) {
                $keep[$i] = true;
            }
        }
        $view = '';
        $last = -1;
        foreach ($lines as $i => [$sign, $text, $number]) {
            if (! isset($keep[$i])) {
                continue;
            }
            if ($i !== $last + 1 || $i === 0) {
                $view .= "@@ line {$number}\n";
            }
            $last = $i;
            if (isset($notes[$i])) {
                $view .= $notes[$i]."\n";
            }
            if (! isset($silent[$i])) {
                $view .= $sign.$text."\n";
            }
        }

        return $view;
    }

    /**
     * Do these lines open, close or decide about code that stands around them? A whole new function does not; one "if (…) {" more or less, a
     * bracket, the beginning of a comment, or a "return" at the end does.
     *
     * @param  list<string>  $lines
     * @return array{int, int, bool} brackets they close and do not open, brackets they open and do not close, whether they decide about the code behind them
     */
    private static function reach(array $lines): array
    {
        $lines = array_values(array_filter($lines, fn (string $line): bool => trim($line) !== ''));
        $closes = $opens = 0;
        foreach ($lines as $line) {
            foreach (self::brackets($line) as $bracket) {
                if ($bracket > 0) {
                    $opens++;
                } elseif ($opens > 0) {
                    $opens--;
                } else {
                    $closes++;
                }
            }
        }
        $text = implode("\n", $lines);
        $decides = $lines !== [] && (preg_match(self::DECIDES, $lines[count($lines) - 1]) === 1 || substr_count($text, '/*') !== substr_count($text, '*/') || substr_count($text, '`') % 2 === 1);

        return [$closes, $opens, $decides];
    }

    /**
     * How many lines away the partners of so many brackets stand, at most WIDE.
     *
     * @param  list<array{string, string, int}>  $lines
     */
    private static function partner(array $lines, int $at, int $direction, int $open): int
    {
        for ($distance = 1; $distance < self::WIDE; $distance++) {
            $line = $lines[$at + $distance * $direction] ?? null;
            if ($line === null) {
                break;
            }
            $brackets = self::brackets($line[1]);
            foreach ($direction > 0 ? $brackets : array_reverse($brackets) as $bracket) {
                $open += $bracket * $direction;
                if ($open === 0) {
                    return $distance;
                }
            }
        }

        return self::WIDE;
    }

    /** @return list<int> 1 for every bracket that opens, -1 for every one that closes */
    private static function brackets(string $line): array
    {
        preg_match_all('/[{(\[\])}]/', $line, $matches);

        return array_map(fn (string $b): int => str_contains('{([', $b) ? 1 : -1, $matches[0]);
    }

    /** @return list<array{string, string, int}> */
    private static function lines(string $section): array
    {
        $lines = [];
        $number = 0;
        foreach (explode("\n", $section) as $line) {
            if (preg_match('/^@@ -\d+(?:,\d+)? \+(\d+)/', $line, $match) === 1) {
                $number = (int) $match[1];
            } elseif ($line !== '' && $line[0] !== '\\') {
                $lines[] = [$line[0], substr($line, 1), $number];
                $number += $line[0] === '-' ? 0 : 1;
            }
        }

        return $lines;
    }

    /**
     * The numbers of the lines with one sign that follow each other.
     *
     * @param  list<array{string, string, int}>  $lines
     * @return list<list<int>>
     */
    private static function runs(array $lines, string $sign): array
    {
        $runs = [];
        $run = [];
        foreach ($lines as $i => $line) {
            if ($line[0] === $sign) {
                $run[] = $i;
            } elseif ($run !== []) {
                $runs[] = $run;
                $run = [];
            }
        }

        return $run === [] ? $runs : [...$runs, $run];
    }

    /**
     * @param  list<array{string, string, int}>  $lines
     * @param  list<int>  $run
     */
    private static function window(array $lines, array $run, int $at): string
    {
        $text = '';
        for ($i = $at; $i < $at + self::BLOCK; $i++) {
            $text .= $lines[$run[$i]][1]."\n";
        }

        return md5($text);
    }

    /**
     * First and last line of every group of changes.
     *
     * @param  list<array{string, string, int}>  $lines
     * @return list<array{int, int}>
     */
    private static function clusters(array $lines): array
    {
        $clusters = [];
        $from = null;
        foreach ($lines as $i => $line) {
            if ($line[0] !== ' ') {
                $from ??= $i;
            } elseif ($from !== null) {
                $clusters[] = [$from, $i - 1];
                $from = null;
            }
        }

        return $from === null ? $clusters : [...$clusters, [$from, count($lines) - 1]];
    }
}
