<?php

declare(strict_types=1);

namespace KasminCi\Dependencies;

use RuntimeException;

/**
 * phpstan-baseline.neon after an update of the analysis tools. A better Larastan or PHPStan describes the errors of the old code
 * differently: entries disappear, a few new ones appear. The baseline may follow, but it must not hide new kinds of errors:
 * the total must not grow, and a new entry is accepted only when it says that a type is described less exactly than expected.
 * What is not accepted stays an error of the check and is repaired in the code.
 *
 * The file is written anew from the entries that were read. Anything else in it – another setting, a pattern that fits many errors –
 * is refused: it could switch off the whole analysis.
 */
final class Baseline
{
    private const array TYPES = ['argument.type', 'return.type', 'assign.propertyType', 'missingType.iterableValue'];

    private const string HEAD = "parameters:\n\tignoreErrors:\n";

    private const string ENTRY = "/\\G\t\t-\n\t\t\t(message|rawMessage): ([^\n]+)\n\t\t\tidentifier: ([A-Za-z0-9.]+)\n\t\t\tcount: (\\d+)\n\t\t\tpath: ([A-Za-z0-9_.\\/-]+)\n\n?/";

    /**
     * @return array{baseline: string, refused: int}
     *
     * @throws RuntimeException when one of them is not what PHPStan writes, or the number of errors grows
     */
    public static function follow(string $old, string $new): array
    {
        $before = self::entries($old);
        $after = self::entries($new);
        if (array_sum(array_column($after, 'count')) > array_sum(array_column($before, 'count'))) {
            throw new RuntimeException('the number of errors in the baseline of PHPStan grows');
        }
        $refused = 0;
        $text = self::HEAD;
        foreach ($after as $key => $entry) {
            $known = $before[$key]['count'] ?? 0;
            $count = $entry['count'] <= $known || in_array($entry['identifier'], self::TYPES, true) ? $entry['count'] : $known;
            $refused += $entry['count'] - $count;
            if ($count > 0) {
                $text .= "\t\t-\n\t\t\t{$entry['kind']}: {$entry['message']}\n\t\t\tidentifier: {$entry['identifier']}\n\t\t\tcount: {$count}\n\t\t\tpath: {$entry['path']}\n\n";
            }
        }

        return ['baseline' => rtrim($text, "\n")."\n", 'refused' => $refused];
    }

    /**
     * @return array<string, array{kind: string, message: string, identifier: string, count: int, path: string}>
     *
     * @throws RuntimeException
     */
    public static function entries(string $baseline): array
    {
        if (! str_starts_with($baseline, self::HEAD)) {
            throw new RuntimeException('the baseline of PHPStan does not begin as PHPStan writes it');
        }
        $entries = [];
        $at = strlen(self::HEAD);
        while ($at < strlen($baseline)) {
            if (preg_match(self::ENTRY, $baseline, $match, 0, $at) !== 1) {
                throw new RuntimeException('the baseline of PHPStan has something else than entries of PHPStan (byte '.$at.')');
            }
            [$text, $kind, $message, $identifier, $count, $path] = $match;
            // A pattern names exactly one message: every character with a meaning is escaped, as PHPStan writes it.
            $literal = preg_match("/^'#\\^(.*)\\\$#'\$/D", $message, $inner) === 1 && preg_match('/[.*+?\[\](){}|^$]/', (string) preg_replace('/\\\\./', '', $inner[1])) !== 1;
            if ($kind === 'message' && ! $literal) {
                throw new RuntimeException("the baseline of PHPStan has a pattern that fits more than one message ({$path})");
            }
            $entries["{$path} {$identifier} {$message}"] = ['kind' => $kind, 'message' => $message, 'identifier' => $identifier, 'count' => (int) $count, 'path' => $path];
            $at += strlen($text);
        }

        return $entries;
    }
}
