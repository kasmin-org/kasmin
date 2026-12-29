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

    /** Compiled or packed: nobody can read what it does. Only for the sentence that says so. */
    private const array CLOSED = [
        "\x7FELF" => 'compiled code', 'MZ' => 'compiled code', "\xFE\xED\xFA" => 'compiled code', "\xCF\xFA\xED\xFE" => 'compiled code', "\xCE\xFA\xED\xFE" => 'compiled code', "\xCA\xFE\xBA\xBE" => 'compiled code', "\0asm" => 'compiled code',
        "PK\3\4" => 'an archive', "\x1F\x8B" => 'an archive', 'BZh' => 'an archive', "\xFD7zXZ" => 'an archive', "7z\xBC\xAF" => 'an archive', 'Rar!' => 'an archive', "\x28\xB5\x2F\xFD" => 'an archive',
    ];

    /** Signs nobody sees, or takes for a blank, besides the kinds Cc, Cf, Co, Cn, Zl and Zp of Unicode. */
    private const string UNSEEN = '\x{034F}\x{115F}\x{1160}\x{17B4}\x{17B5}\x{180B}-\x{180F}\x{2800}\x{3164}\x{FE00}-\x{FE0F}\x{FFA0}\x{E0100}-\x{E01EF}\x{00A0}\x{1680}\x{2000}-\x{200A}\x{202F}\x{205F}\x{3000}';

    public static function isText(string $content): bool
    {
        return ! str_contains($content, "\0") || mb_check_encoding($content, 'UTF-8');
    }

    /**
     * Why nobody can read a file, null when a session can: a text, or a picture or font of a known kind that is complete and has nothing behind its
     * end. Every other file that is no text waits for a person, whatever it is.
     */
    public static function closed(string $content): ?string
    {
        foreach (str_contains($content, "\0") ? self::CLOSED : [] as $start => $what) {
            if (str_starts_with($content, $start)) {
                return $what;
            }
        }
        if (self::isText($content)) {
            return null;
        }
        if (str_contains($content, '__HALT_COMPILER') || substr($content, 257, 5) === 'ustar') {
            return 'an archive';
        }

        return self::isPicture($content) ? null : 'neither a text nor a picture or font';
    }

    private static function isPicture(string $content): bool
    {
        $number = fn (int $at, string $form = 'N'): int => is_int($n = ((array) unpack($form, substr($content, $at, 4)."\0\0\0\0"))[1] ?? null) ? $n : -1;
        $size = strlen($content);
        if (str_starts_with($content, "\x89PNG\r\n\x1A\n")) {
            for ($at = 8; $at + 12 <= $size; $at += 12 + $number($at)) {
                if (substr($content, $at + 4, 4) === 'IEND') {
                    return $at + 12 === $size;
                }
            }

            return false;
        }
        $start = substr($content, 0, 4);
        if (in_array($start, ["\0\1\0\0", 'OTTO', 'true'], true)) {
            $end = 0;
            for ($table = 0; $table < $number(4, 'n'); $table++) {
                $end = max($end, $number(12 + 16 * $table + 8) + $number(12 + 16 * $table + 12));
            }

            return $end > 0 && $size >= $end && $size - $end < 4;
        }

        return match ($start) {
            'wOF2', 'wOFF' => $number(8) === $size,
            'RIFF' => substr($content, 8, 4) === 'WEBP' && $number(4, 'V') + 8 === $size,
            'GIF8' => str_ends_with($content, "\0;"),
            default => str_starts_with($content, "\xFF\xD8\xFF") && str_ends_with($content, "\xFF\xD9"),
        };
    }

    /** Is there anything in it PHP would run? For the scanner. */
    public static function isPhp(string $content): bool
    {
        return self::count('/<\?(php|=|\s)/i', $content) > 0;
    }

    /**
     * What a session sees. What cannot be seen gets a name (NUL, signs that turn the direction of writing …), bytes that are no UTF-8 become
     * <E9>, and long lines are broken where a statement ends, with "⏎" at the break, so that built code can be compared line by line. Where these
     * words stand in the file themselves, they get a name as well: two different contents never look the same.
     */
    public static function show(string $content): string
    {
        if (! self::isText($content)) {
            preg_match_all('/[\x20-\x7E\t]{6,}/', $content, $match);

            return "[a picture or font; its readable parts:]\n".self::lines(implode("\n", $match[0]));
        }
        $content = self::replace('/<(?=U\+[0-9A-F]{4,6}>|[0-9A-F]{2}>)|\xE2\x8F\x8E/', fn (array $m): string => $m[0] === '<' ? '<U+003C>' : '<U+23CE>', $content);
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = self::replace('/[\x80-\xFF]/', fn (array $m): string => '<'.strtoupper(bin2hex($m[0])).'>', $content);
        }

        return self::lines(self::replace('/(?![\n\t])[\p{Cc}\p{Cf}\p{Co}\p{Cn}\p{Zl}\p{Zp}'.self::UNSEEN.']/u', fn (array $m): string => sprintf('<U+%04X>', mb_ord($m[0], 'UTF-8')), $content));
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
