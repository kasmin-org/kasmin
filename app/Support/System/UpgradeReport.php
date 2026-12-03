<?php

namespace App\Support\System;

use Illuminate\Support\Facades\DB;

/**
 * What a migration changed in the data, for the report of the update (package 07): the output of kasmin:upgrade (the
 * upgrade page shows it), the page that ends a self-update and the mail of an automatic update.
 *
 * A migration stores its counts (add(), with the query builder: the models may be newer than the tables); kasmin:upgrade
 * prints them in the language of the installation once the migrations are done and forgets them (pull()). Nothing is
 * stored for a new installation – its migrations find no data.
 */
final class UpgradeReport
{
    public const string KEY = 'upgrade_report';

    /** @var list<string> the lines kasmin:upgrade printed in this process, for the self-update that calls it */
    private static array $pulled = [];

    /**
     * Keeps a line of the report: the key of the text in system.upgrade_report and its numbers or names.
     *
     * @param  array<string, int|string>  $values
     */
    public static function add(string $key, array $values): void
    {
        $entries = self::entries();
        $entries[] = ['key' => $key, 'values' => $values];
        DB::table('system_meta')->updateOrInsert(['key' => self::KEY], ['value' => json_encode($entries), 'updated_at' => now()]);
    }

    /**
     * The lines of the report in the language of the installation; they are forgotten.
     *
     * @return list<string>
     *
     * @phpstan-impure
     */
    public static function pull(): array
    {
        $lines = array_map(fn (array $entry): string => (string) __('system.upgrade_report.'.$entry['key'], $entry['values']), self::entries());
        if ($lines !== []) {
            DB::table('system_meta')->where('key', self::KEY)->delete();
        }

        return $lines;
    }

    /**
     * kasmin:upgrade keeps what it printed for the self-update, which calls it with Artisan::call().
     *
     * @param  list<string>  $lines
     */
    public static function printed(array $lines): void
    {
        self::$pulled = [...self::$pulled, ...$lines];
    }

    /**
     * The lines that kasmin:upgrade printed in this process (Updater::finish() calls it with Artisan::call()); forgotten.
     *
     * @return list<string>
     *
     * @phpstan-impure
     */
    public static function pulled(): array
    {
        [$lines, self::$pulled] = [self::$pulled, []];

        return $lines;
    }

    /** @return list<array{key: string, values: array<string, int|string>}> */
    private static function entries(): array
    {
        $value = DB::table('system_meta')->where('key', self::KEY)->value('value');
        $entries = is_string($value) ? json_decode($value, true) : null;
        $valid = [];
        foreach (is_array($entries) ? $entries : [] as $entry) {
            if (is_array($entry) && is_string($entry['key'] ?? null) && is_array($entry['values'] ?? null)) {
                $values = [];
                foreach ($entry['values'] as $name => $v) {
                    if (is_string($name) && (is_int($v) || is_string($v))) {
                        $values[$name] = $v;
                    }
                }
                $valid[] = ['key' => $entry['key'], 'values' => $values];
            }
        }

        return $valid;
    }
}
