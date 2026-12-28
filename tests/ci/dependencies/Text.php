<?php

declare(strict_types=1);

namespace KasminCi\Dependencies;

use RuntimeException;

/**
 * Makes the content of any file readable, completely: nothing is left out because of its name or kind. Only for a file that is no text the
 * readable parts are all there is to show.
 */
final class Text
{
    /** The reading tool of Claude cuts longer lines. */
    private const int LONG = 1500;

    /** Compiled or packed: nobody can read what it does. */
    private const array CLOSED = [
        "\x7FELF" => 'compiled code', 'MZ' => 'compiled code', "\xFE\xED\xFA" => 'compiled code', "\xCF\xFA\xED\xFE" => 'compiled code', "\xCE\xFA\xED\xFE" => 'compiled code', "\xCA\xFE\xBA\xBE" => 'compiled code', "\0asm" => 'compiled code',
        "PK\3\4" => 'an archive', "\x1F\x8B" => 'an archive', 'BZh' => 'an archive', "\xFD7zXZ" => 'an archive', "7z\xBC\xAF" => 'an archive', 'Rar!' => 'an archive', "\x28\xB5\x2F\xFD" => 'an archive',
    ];

    public static function isText(string $content): bool
    {
        return ! str_contains($content, "\0") || mb_check_encoding($content, 'UTF-8');
    }

    /** Why nobody can read a file; null for a text, and when only the readable parts are of interest (a picture, a font). */
    public static function closed(string $content): ?string
    {
        if (! str_contains($content, "\0")) {
            return null;
        }
        foreach (self::CLOSED as $start => $what) {
            if (str_starts_with($content, $start)) {
                return $what;
            }
        }

        return str_contains($content, '__HALT_COMPILER') || substr($content, 257, 5) === 'ustar' ? 'an archive' : null;
    }

    /** PHP runs whatever file it includes from its first "<?" on, also a picture. */
    public static function isPhp(string $content): bool
    {
        return self::count('/<\?(php|=|\s)/i', $content) > 0;
    }

    /**
     * What a session sees. What cannot be seen gets a name (NUL, signs that turn the direction of writing …), bytes that are no UTF-8 become
     * <E9>, and long lines are broken where a statement ends, with "⏎" at the break, so that built code can be compared line by line.
     */
    public static function show(string $content): string
    {
        if (! self::isText($content)) {
            preg_match_all('/[\x20-\x7E\t]{6,}/', $content, $match);

            return "[no text; its readable parts:]\n".self::lines(implode("\n", $match[0]));
        }
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = self::replace('/[\x80-\xFF]/', fn (array $m): string => '<'.strtoupper(bin2hex($m[0])).'>', $content);
        }
        $content = self::replace('/(?![\n\t])[\p{Cc}\p{Cf}\p{Co}\p{Cn}\x{2028}\x{2029}\x{3164}]/u', fn (array $m): string => sprintf('<U+%04X>', mb_ord($m[0], 'UTF-8')), $content);

        return self::lines($content);
    }

    private static function lines(string $text): string
    {
        $lines = explode("\n", $text);
        foreach ($lines as $i => $line) {
            if (strlen($line) > self::LONG) {
                $lines[$i] = implode("⏎\n", self::parts($line, ['/(?<=[;{}])/', '/(?<=,)/']));
            }
        }

        return implode("\n", $lines);
    }

    /**
     * @param  list<string>  $places  where to break, the best first
     * @return list<string>
     */
    private static function parts(string $line, array $places): array
    {
        if (strlen($line) <= self::LONG) {
            return [$line];
        }
        if ($places === []) {
            return mb_str_split($line, intdiv(self::LONG, 4), 'UTF-8');
        }
        $parts = preg_split(array_shift($places), $line);

        return $parts === false ? throw new RuntimeException('a line could not be taken apart: '.preg_last_error_msg()) : array_merge(...array_map(fn (string $part): array => self::parts($part, $places), $parts));
    }

    /** @param callable(array<string>): string $with */
    public static function replace(string $pattern, callable $with, string $text): string
    {
        return preg_replace_callback($pattern, $with, $text) ?? throw new RuntimeException('a text could not be searched: '.preg_last_error_msg());
    }

    /** A search that fails is no search that finds nothing. */
    public static function count(string $pattern, string $text): int
    {
        $count = preg_match_all($pattern, $text);

        return $count === false ? throw new RuntimeException('a text could not be searched: '.preg_last_error_msg()) : $count;
    }
}
