<?php

namespace App\Support\Auth;

/**
 * Base32H (https://base32h.github.io): 32 digits that are easy to read aloud and to type – 0–9 and A–Z without I, O,
 * S and U. Reading is lenient: lower case counts as upper case, O is read as 0, I as 1, S as 5, U as V, and every other
 * character (hyphens, spaces) is ignored. Used for every code that Kasmin sends by mail and people type: login, sign-up, installation and
 * saving the key. The field for it is <x-code-field>; resources/js/code-text.js reads the same way in the browser.
 */
final class Base32H
{
    public const string DIGITS = '0123456789ABCDEFGHJKLMNPQRTVWXYZ';

    private const array ALIASES = ['O' => '0', 'I' => '1', 'S' => '5', 'U' => 'V'];

    /** How many digits the codes in mails have. */
    public const int CODE_LENGTH = 6;

    /** A pasted text is searched for its code only up to this length. */
    public const int LONGEST_TEXT = 2000;

    /**
     * How a code stands in a longer text, the surest way first. In capitals with a hyphen it is written in the mails; "%s" is a digit of a code.
     */
    private const array IN_TEXT = [
        '/(?<![A-Za-z0-9-])%s{3}[-\x{2010}-\x{2014}\x{2212}]%s{3}(?![A-Za-z0-9-])/u',
        '/(?<![A-Za-z0-9-])[A-Za-z0-9]{3}[-\x{2010}-\x{2014}\x{2212}][A-Za-z0-9]{3}(?![A-Za-z0-9-])/u',
        '/(?<![A-Za-z0-9-])(?=[A-Z]*[0-9])%s{6}(?![A-Za-z0-9-])/u',
        '/(?<![A-Za-z0-9-])%s{3} %s{3}(?![A-Za-z0-9-])/u',
    ];

    /** A random code of the given number of digits, from a cryptographically secure source. */
    public static function random(int $length = 6): string
    {
        $code = '';
        for ($i = 0; $i < $length; $i++) {
            $code .= self::DIGITS[random_int(0, 31)];
        }

        return $code;
    }

    /** A code of the given number of digits (at most 12) taken from the leading bits of the bytes, e.g. of a hash. */
    public static function fromBytes(string $bytes, int $length = 6): string
    {
        $bits = '';
        foreach (str_split(substr($bytes, 0, (int) ceil($length * 5 / 8))) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }
        $code = '';
        for ($i = 0; $i < $length; $i++) {
            $code .= self::DIGITS[(int) bindec(substr($bits, $i * 5, 5))];
        }

        return $code;
    }

    /** The canonical digits of what someone typed: upper case, aliases replaced, everything else left out. */
    public static function normalize(string $input): string
    {
        $out = '';
        foreach (str_split(strtoupper($input)) as $char) {
            $char = self::ALIASES[$char] ?? $char;
            if (str_contains(self::DIGITS, $char)) {
                $out .= $char;
            }
        }

        return $out;
    }

    /**
     * The six digits of a code as somebody typed or pasted it, or null. From a longer text – a line of the mail – only a code that stands there
     * unmistakably: nothing is cut off, and of two codes none is taken.
     */
    public static function code(string $typed): ?string
    {
        $typed = mb_scrub($typed);
        $digits = self::normalize($typed);
        if (strlen($digits) <= self::CODE_LENGTH || strlen($typed) > self::LONGEST_TEXT) {
            return strlen($digits) === self::CODE_LENGTH ? $digits : null;
        }
        foreach (self::IN_TEXT as $pattern) {
            preg_match_all(str_replace('%s', '['.self::DIGITS.']', $pattern), $typed, $found);
            $codes = array_values(array_unique(array_map(self::normalize(...), $found[0])));
            if ($codes !== []) {
                return count($codes) === 1 ? $codes[0] : null;
            }
        }

        return null;
    }

    /** For reading: groups of three, joined by a hyphen (K7M-2QX). */
    public static function format(string $code): string
    {
        return implode('-', str_split(self::normalize($code), 3));
    }
}
