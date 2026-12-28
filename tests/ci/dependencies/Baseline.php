<?php

declare(strict_types=1);

namespace KasminCi\Dependencies;

/**
 * phpstan-baseline.neon after an update of the analysis tools. A better Larastan or PHPStan describes the errors of the old code
 * differently: entries disappear, a few new ones appear. The baseline may follow, but it must not hide new kinds of errors:
 * the total must not grow, and a new entry is accepted only when it says that a type is described less exactly than expected.
 * What is not accepted stays an error of the check and is repaired in the code.
 */
final class Baseline
{
    private const array TYPES = ['argument.type', 'return.type', 'assign.propertyType', 'missingType.iterableValue'];

    private const string ENTRY = '/^\t\t-\n(?:\t\t\t[^\n]*\n)+/m';

    /** @return array{baseline: string, accepted: bool, refused: int} */
    public static function follow(string $old, string $new): array
    {
        $before = self::entries($old);
        if (array_sum(array_column(self::entries($new), 'count')) > array_sum(array_column($before, 'count'))) {
            return ['baseline' => $old, 'accepted' => false, 'refused' => 0];
        }
        $refused = 0;
        $baseline = (string) preg_replace_callback(self::ENTRY, function (array $match) use ($before, &$refused): string {
            $entry = self::entry($match[0]);
            $known = $before[$entry['key']]['count'] ?? 0;
            if ($entry['count'] <= $known || in_array($entry['identifier'], self::TYPES, true)) {
                return $match[0];
            }
            $refused += $entry['count'] - $known;

            // The old number of the same error stays, the rest is reported.
            return $known === 0 ? '' : (string) preg_replace('/^(\t\t\tcount: )\d+$/m', '${1}'.$known, $match[0]);
        }, $new);

        return ['baseline' => $baseline, 'accepted' => true, 'refused' => $refused];
    }

    /** @return array<string, array{key: string, identifier: string, count: int}> */
    public static function entries(string $baseline): array
    {
        preg_match_all(self::ENTRY, $baseline, $matches);
        $entries = [];
        foreach ($matches[0] as $text) {
            $entry = self::entry($text);
            $entries[$entry['key']] = $entry;
        }

        return $entries;
    }

    /** @return array{key: string, identifier: string, count: int} */
    private static function entry(string $text): array
    {
        $value = fn (string $key): string => preg_match("/^\\t\\t\\t{$key}: (.*)\$/m", $text, $match) === 1 ? $match[1] : '';

        return ['key' => $value('path').' '.$value('identifier').' '.Json::first($value('message'), $value('rawMessage')), 'identifier' => $value('identifier'), 'count' => (int) $value('count')];
    }
}
