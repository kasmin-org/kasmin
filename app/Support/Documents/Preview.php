<?php

namespace App\Support\Documents;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Package 20: the PDF of the live preview of the editor. It is kept a few minutes in the cache under a random token of the
 * person who made it; the frame of the editor loads it from an address only that person can open.
 */
final class Preview
{
    public const int MINUTES = 10;

    /** Stores the PDF and returns its token. */
    public static function store(int $person, string $pdf): string
    {
        $token = Str::random(40);
        Cache::put(self::key($person, $token), base64_encode($pdf), now()->addMinutes(self::MINUTES));

        return $token;
    }

    public static function get(int $person, string $token): ?string
    {
        if (preg_match('/^[A-Za-z0-9]{40}$/', $token) !== 1) {
            return null;
        }
        $data = Cache::get(self::key($person, $token));

        $pdf = is_string($data) ? base64_decode($data, true) : false;

        return $pdf === false || $pdf === '' ? null : $pdf;
    }

    public static function forget(int $person, ?string $token): void
    {
        if ($token !== null && preg_match('/^[A-Za-z0-9]{40}$/', $token) === 1) {
            Cache::forget(self::key($person, $token));
        }
    }

    private static function key(int $person, string $token): string
    {
        return 'document-preview:'.$person.':'.$token;
    }
}
