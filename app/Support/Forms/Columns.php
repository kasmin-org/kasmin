<?php

namespace App\Support\Forms;

use Illuminate\Support\Str;

/**
 * The columns of a repeatable group (N11, 47): people see and change only their labels. The answers name a column by its key, which is made from its first
 * label once and never changes; it is never shown in the form editor.
 */
final class Columns
{
    /**
     * The columns as they are stored, key => label.
     *
     * @param  array<array-key, mixed>  $rows  the columns in their order, each {label, key?}; without a key the one with this label is meant, else it is new
     * @param  array<array-key, mixed>  $stored  the columns so far, key => label
     * @return array<string, string>
     */
    public static function keyed(array $rows, array $stored = []): array
    {
        $taken = array_flip(array_map(strval(...), array_keys($stored)));
        $byLabel = [];
        foreach ($stored as $key => $label) {
            $byLabel[FieldLabels::normalise($label)] = (string) $key;
        }
        $columns = [];
        foreach ($rows as $row) {
            $row = is_array($row) ? $row : [];
            $label = is_scalar($row['label'] ?? null) ? trim((string) $row['label']) : '';
            if ($label === '') {
                continue;
            }
            $key = is_string($row['key'] ?? null) && isset($taken[$row['key']]) ? $row['key'] : ($byLabel[FieldLabels::normalise($label)] ?? null);
            $columns[$key === null || isset($columns[$key]) ? self::newKey($label, $taken + $columns) : $key] = $label;
        }

        return $columns;
    }

    /** @param  array<array-key, mixed>  $taken */
    private static function newKey(string $label, array $taken): string
    {
        $slug = trim(substr(Str::slug($label, '_'), 0, 40), '_');
        $base = preg_match('/^[a-z]/', $slug) === 1 ? $slug : rtrim('column_'.$slug, '_'); // never a number: those are places in a list
        $key = $base;
        for ($n = 2; isset($taken[$key]); $n++) {
            $key = $base.'_'.$n;
        }

        return $key;
    }
}
