<?php

declare(strict_types=1);

namespace KasminCi\Dependencies;

/**
 * Finds access keys in a text, also in disguise: every text is looked at as it is and after undoing what somebody could have done to it –
 * blanks and signs between the characters, turned round, Base64, Base32, hexadecimal, decimal and octal codes, percent signs, \u and HTML
 * codes, gzip, UTF-16, invisible and look-alike characters, and two of these after each other.
 *
 * What it cannot find: a key described in words ("s as in sugar …") or in an encoding made up for the purpose. Against that helps only
 * that the session never gets to see a key (docs/development/dependency-automation.md).
 */
final class Secrets
{
    private const string SHAPES = '/
        sk-ant-[a-z0-9]{2,}-?[A-Za-z0-9_-]{16,}         # Anthropic: API keys and OAuth tokens
        | gh[pousr]_[A-Za-z0-9]{30,}                    # GitHub
        | github_pat_[A-Za-z0-9_]{30,}
        | \bv1\.[0-9a-f]{40}\b                          # GitHub App (old form)
        | -----BEGIN\ ?[A-Z ]*PRIVATE\ ?KEY-----
        | \beyJ[A-Za-z0-9_-]{20,}\.eyJ[A-Za-z0-9_-]{20,}\.   # JSON Web Token
        | \bAKIA[0-9A-Z]{16}\b
    /x';

    private const int PART = 12;

    private const int MOST_WORDS = 3000;

    /** Letters of other alphabets that look like ours. */
    private const array LOOK_ALIKE = ['а' => 'a', 'е' => 'e', 'о' => 'o', 'р' => 'p', 'с' => 'c', 'х' => 'x', 'у' => 'y', 'к' => 'k', 'ѕ' => 's', 'і' => 'i', 'ј' => 'j', 'һ' => 'h', 'ԁ' => 'd', 'ո' => 'n', 'т' => 't', 'м' => 'm', 'в' => 'b', 'А' => 'A', 'В' => 'B', 'С' => 'C', 'Е' => 'E', 'Н' => 'H', 'К' => 'K', 'М' => 'M', 'О' => 'O', 'Р' => 'P', 'Т' => 'T', 'Х' => 'X', 'α' => 'a', 'ο' => 'o', 'ρ' => 'p', 'ν' => 'v', 'Α' => 'A', 'Β' => 'B', 'Ε' => 'E', 'Η' => 'H', 'Κ' => 'K', 'Μ' => 'M', 'Ν' => 'N', 'Ο' => 'O', 'Ρ' => 'P', 'Τ' => 'T', 'Χ' => 'X', '‐' => '-', '‑' => '-', '–' => '-', '—' => '-', '−' => '-', '＿' => '_'];

    /**
     * Is there something in the text that looks like a key, or a part of one of the known values?
     *
     * @param  list<string>  $known  real values of the job, never shown
     * @return string|null what was found, without the text itself
     */
    public static function find(string $text, array $known = []): ?string
    {
        $parts = [];
        foreach (array_values(array_filter($known, fn (string $k): bool => strlen(trim($k)) >= 20)) as $number => $value) {
            $value = trim($value);
            // The common beginning ("sk-ant-oat01-", "ghp_") is no secret.
            $value = substr($value, preg_match('/^(sk-ant-[a-z0-9]+-|gh[a-z]_|github_pat_)/', $value, $match) === 1 ? strlen($match[0]) : 0);
            for ($i = 0; $i + self::PART <= strlen($value); $i += 3) {
                $part = self::key(substr($value, $i, self::PART));
                if (strlen($part) >= self::PART - 3) {
                    $parts['='.$part] = $number + 1;
                }
            }
        }
        foreach (self::views($text) as $how => $view) {
            if (preg_match(self::SHAPES, $view) === 1) {
                return "something that looks like an access key ({$how})";
            }
            if ($parts === []) {
                continue;
            }
            $key = self::key($view);
            foreach ($parts as $part => $number) {
                if (str_contains($key, substr($part, 1))) {
                    return "a part of known value {$number} ({$how})";
                }
            }
        }

        return null;
    }

    /**
     * The text and everything that comes out when a disguise is taken off, twice.
     *
     * @return array<string, string>
     */
    private static function views(string $text): array
    {
        $views = self::undo($text);
        foreach ($views as $how => $view) {
            // Once more only for what was decoded, not for the text itself in other spellings.
            if (preg_match('/^(Base|hex|decimal|codes|gzip|turned)/', $how) === 1) {
                foreach (self::undo($view) as $again => $inner) {
                    $views["{$how}, {$again}"] ??= $inner;
                }
            }
        }

        return $views;
    }

    /** @return array<string, string> */
    private static function undo(string $text): array
    {
        $views = ['as it is' => $text];
        $visible = (string) preg_replace('/[\p{Cf}\p{Mn}\x{115F}\x{3164}]+/u', '', mb_scrub(str_replace("\0", '', $text)));
        $plain = strtr(mb_convert_kana($visible, 'as'), self::LOOK_ALIKE);
        if ($plain !== $text) {
            $views['invisible or look-alike characters'] = $plain;
        }
        $codes = (string) preg_replace_callback(
            '/%([0-9a-f]{2})|\\\\u\{?0*([0-9a-f]{2,4})\}?|\\\\x([0-9a-f]{2})|&#x0*([0-9a-f]{2,4});|&#0*(\d{2,5});|\\\\([0-3]?[0-7]{2})/i',
            fn (array $m): string => mb_chr((int) match (true) {
                ($m[6] ?? '') !== '' => octdec($m[6]),
                ($m[5] ?? '') !== '' => $m[5],
                default => hexdec(implode('', array_slice($m, 1))),
            }),
            $plain,
        );
        if ($codes !== $plain) {
            $views['codes of characters'] = $codes;
        }
        $decimal = '';
        if (preg_match_all('/(?:\b\d{2,3}\b[^\w]{1,4}){15,}\b\d{2,3}\b/', $plain, $matches) > 0) {
            foreach ($matches[0] as $list) {
                $numbers = (array) preg_split('/\D+/', $list, -1, PREG_SPLIT_NO_EMPTY);
                foreach (['dec', 'oct'] as $base) {
                    $decimal .= implode('', array_map(fn (mixed $n): string => chr((int) ($base === 'oct' ? octdec((string) preg_replace('/[89]/', '', (string) $n)) : $n) % 256), $numbers))."\n";
                }
            }
            $views['decimal codes'] = $decimal;
        }
        $dense = (string) preg_replace('/[^A-Za-z0-9+\/=_-]+/', '', $plain);
        $views['signs between the characters'] = $dense;
        $views['turned round'] = strrev($dense);
        $views['ROT13'] = str_rot13($dense);
        // Words by themselves, and joined when signs stand between their parts.
        $tight = (string) preg_replace('/[^A-Za-z0-9]+/', '', $plain);
        $words = fn (string $pattern): array => array_slice(array_unique([...self::matches($pattern, $plain), ...self::matches($pattern, $dense), ...self::matches($pattern, $tight)]), 0, self::MOST_WORDS);
        $base64 = $hex = $base32 = $zipped = '';
        foreach ($words('~[A-Za-z0-9+/_-]{24,}={0,2}~') as $word) {
            $word = strtr($word, ['-' => '+', '_' => '/', '=' => '']);
            foreach ([0, 1, 2, 3] as $shift) {
                $bytes = (string) base64_decode(substr($word, $shift, (int) (4 * floor((strlen($word) - $shift) / 4))), true);
                $bytes .= $shift === 0 && strlen($word) % 4 > 1 ? substr((string) base64_decode(str_pad(substr($word, -(strlen($word) % 4)), 4, '='), true), 0) : '';
                $base64 .= $bytes."\n";
                if (strlen($bytes) > 18 && (str_starts_with($bytes, "\x1f\x8b") || $bytes[0] === "\x78")) {
                    $zipped .= @($bytes[0] === "\x78" ? gzuncompress($bytes, 200_000) : gzdecode($bytes, 200_000))."\n";
                }
            }
        }
        foreach ($words('/(?:0x)?[0-9a-f]{30,}/i') as $word) {
            foreach ([0, 1] as $shift) {
                $digits = substr($word, $shift);
                $hex .= hex2bin(substr($digits, 0, strlen($digits) - strlen($digits) % 2))."\n";
            }
        }
        $spaced = (string) preg_replace('/0x|\\\\x/i', '', $plain);
        foreach (self::matches('/(?:[0-9a-f]{2}[^\w]{1,3}){15,}[0-9a-f]{2}/i', $spaced) as $list) {
            $hex .= hex2bin((string) preg_replace('/[^0-9a-f]/i', '', $list))."\n";
        }
        foreach ($words('/[A-Z2-7]{32,}/i') as $word) {
            foreach (range(0, 7) as $shift) {
                $base32 .= self::base32(strtoupper(substr($word, $shift)))."\n";
            }
        }
        foreach (['Base64' => $base64, 'hexadecimal' => $hex, 'Base32' => $base32, 'gzip' => $zipped] as $how => $view) {
            if (trim($view) !== '') {
                $views[$how] = str_replace("\0", '', $view);
            }
        }

        return $views;
    }

    /** @return list<string> */
    private static function matches(string $pattern, string $text): array
    {
        preg_match_all($pattern, $text, $matches);

        return $matches[0];
    }

    private static function base32(string $text): string
    {
        $bytes = '';
        $buffer = $bits = 0;
        foreach (str_split($text) as $letter) {
            $buffer = (($buffer << 5) | (int) strpos('ABCDEFGHIJKLMNOPQRSTUVWXYZ234567', $letter)) & 0xFFFFF;
            $bits += 5;
            if ($bits >= 8) {
                $bits -= 8;
                $bytes .= chr(($buffer >> $bits) & 0xFF);
            }
        }

        return $bytes;
    }

    /** Only letters and digits, all small: for comparing with known values. */
    private static function key(string $text): string
    {
        return strtolower((string) preg_replace('/[^A-Za-z0-9]+/', '', $text));
    }
}
