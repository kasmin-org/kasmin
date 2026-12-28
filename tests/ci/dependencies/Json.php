<?php

declare(strict_types=1);

namespace KasminCi\Dependencies;

use RuntimeException;

/** Reads JSON of other programs: a wrong shape becomes an empty value or a clear error, never a guess. */
final class Json
{
    /** @return array<array-key, mixed> */
    public static function file(string $file): array
    {
        return self::decode((string) @file_get_contents($file), $file);
    }

    /** @return array<array-key, mixed> */
    public static function decode(string $json, string $what = 'JSON'): array
    {
        $data = json_decode($json, true, 512);
        if (! is_array($data)) {
            throw new RuntimeException("{$what} is no JSON object or list.");
        }

        return $data;
    }

    /** @param array<array-key, mixed> $data */
    public static function encode(array $data): string
    {
        return json_encode($data, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    public static function array(array $data, string|int ...$path): array
    {
        $value = self::at($data, ...$path);

        return is_array($value) ? $value : [];
    }

    /** @param array<array-key, mixed> $data */
    public static function string(array $data, string|int ...$path): string
    {
        $value = self::at($data, ...$path);

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * The entries of a list that are objects or lists themselves.
     *
     * @param  array<array-key, mixed>  $data
     * @return list<array<array-key, mixed>>
     */
    public static function rows(array $data, string|int ...$path): array
    {
        return array_values(array_filter(self::array($data, ...$path), is_array(...)));
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return list<string>
     */
    public static function strings(array $data, string|int ...$path): array
    {
        return array_values(array_filter(self::array($data, ...$path), is_string(...)));
    }

    /** @param array<array-key, mixed> $data */
    public static function isTrue(array $data, string|int ...$path): bool
    {
        return self::at($data, ...$path) === true;
    }

    /**
     * Do two entries say the same, whatever the order of their keys is?
     *
     * @param  array<array-key, mixed>  $a
     * @param  array<array-key, mixed>  $b
     */
    public static function same(array $a, array $b): bool
    {
        return self::encode(self::sorted($a)) === self::encode(self::sorted($b));
    }

    /** The first text that is not empty. */
    public static function first(string ...$texts): string
    {
        foreach ($texts as $text) {
            if ($text !== '') {
                return $text;
            }
        }

        return '';
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    private static function sorted(array $data): array
    {
        if (! array_is_list($data)) {
            ksort($data);
        }

        return array_map(fn (mixed $value): mixed => is_array($value) ? self::sorted($value) : $value, $data);
    }

    /** @param array<array-key, mixed> $data */
    private static function at(array $data, string|int ...$path): mixed
    {
        $value = $data;
        foreach ($path as $key) {
            if (! is_array($value) || ! array_key_exists($key, $value)) {
                return null;
            }
            $value = $value[$key];
        }

        return $value;
    }
}
