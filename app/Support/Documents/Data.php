<?php

namespace App\Support\Documents;

/**
 * Package 20: typed reads of the settings of a block or a page after Blocks::normalise() / Page::normalise() – the values
 * are known to be of their type then; these helpers only say so to the code (and fall back to an empty value otherwise).
 */
final class Data
{
    /** @param  array<array-key, mixed>  $data */
    public static function num(array $data, string $key): float
    {
        $value = $data[$key] ?? null;

        return is_int($value) || is_float($value) ? (float) $value : (is_numeric($value) ? (float) $value : 0.0);
    }

    /** @param  array<array-key, mixed>  $data */
    public static function str(array $data, string $key): string
    {
        $value = $data[$key] ?? null;

        return is_scalar($value) ? (string) $value : '';
    }

    /** @param  array<array-key, mixed>  $data */
    public static function flag(array $data, string $key): bool
    {
        return ($data[$key] ?? false) === true;
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return list<array{label: string, value: string}>
     */
    public static function rows(array $data): array
    {
        $rows = [];
        foreach (is_array($data['rows'] ?? null) ? $data['rows'] : [] as $row) {
            if (is_array($row)) {
                $rows[] = ['label' => self::str($row, 'label'), 'value' => self::str($row, 'value')];
            }
        }

        return $rows;
    }
}
