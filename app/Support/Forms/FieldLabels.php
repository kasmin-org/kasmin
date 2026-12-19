<?php

namespace App\Support\Forms;

/**
 * A label appears only once in a form (R14): two fields "Allergies" in one form cannot be told apart in lists, exports, mail
 * placeholders and the summary. Labels count as the same without regard to case and spaces at the ends or in between.
 */
final class FieldLabels
{
    public static function normalise(mixed $label): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', is_scalar($label) ? (string) $label : '')));
    }

    /**
     * The labels that appear more than once, as written the first time.
     *
     * @param  iterable<mixed>  $labels
     * @return list<string>
     */
    public static function duplicates(iterable $labels): array
    {
        $seen = [];
        $double = [];
        foreach ($labels as $label) {
            $key = self::normalise($label);
            if ($key === '') {
                continue;
            }
            if (isset($seen[$key]) && ! isset($double[$key])) {
                $double[$key] = $seen[$key];
            }
            $seen[$key] ??= is_scalar($label) ? trim((string) $label) : '';
        }

        return array_values($double);
    }

    /**
     * The message for a form with these labels twice.
     *
     * @param  list<string>  $duplicates
     */
    public static function message(array $duplicates): string
    {
        return (string) __('forms.duplicate_labels', ['labels' => implode(', ', $duplicates)]);
    }
}
