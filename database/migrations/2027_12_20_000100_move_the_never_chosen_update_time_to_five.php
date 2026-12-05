<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 0.48 (review 0.47.2 / 1B): an existing installation that never chose the time of the automatic update moves to 05:00 as
 * well, like a new one. 2027_12_10_000100 (0.47.2) stored 04:00 for it, the old default; a time an administrator chose is
 * never changed.
 *
 * The settings store no "chosen" marker (Settings::set() writes the value and both timestamps; the settings page saves all
 * of its fields), so the row of 0.47.2 is told apart by when it was written – nobody can save the settings during an
 * upgrade (maintenance), and every later save of the settings page writes a later time:
 *
 * - the installation went to 0.47.2 or later before: the row still says 04:00 and was written in the same run of the upgrade
 *   that recorded the schema version 0.47.x (at most SAME_RUN seconds apart);
 * - the installation comes from before 0.47.2: the migration of 0.47.2 wrote the row in this very run, seconds ago.
 *
 * Anything else – another time, a row written by the settings page after that upgrade, a row from before 0.47.2 (then the
 * migration of 0.47.2 left it alone: chosen, or saved with the page) – stays as it is.
 */
return new class extends Migration
{
    /** Seconds between the row of 2027_12_10_000100 and the end of its upgrade, or before now in this run. */
    private const int SAME_RUN = 120;

    public function up(): void
    {
        if (! Schema::hasTable('system_meta')) {
            return;
        }
        $row = DB::table('system_meta')->where('key', 'auto_update_time')->first();
        $schema = DB::table('system_meta')->where('key', 'schema_version')->first();
        if ($row === null || $schema === null || $row->value !== '04:00' || $row->updated_at === null) {
            return; // a new installation (the default is 05:00 already), or no row of 0.47.2
        }
        $written = Carbon::parse((string) $row->updated_at);
        $recorded = $schema->updated_at !== null ? Carbon::parse((string) $schema->updated_at) : null;
        $version = (string) preg_replace('/[-+].*$/', '', (string) $schema->value);
        // The migration of 0.47.2 runs before its upgrade records the version: the row is never younger than the record. A
        // save of the settings page soon after that upgrade (an administrator who chose 04:00) is younger – it stays.
        $sinceRow = $recorded !== null ? $recorded->getTimestamp() - $written->getTimestamp() : -1;
        $sameRunAsUpgrade = version_compare($version, '0.47.2', '>=') && $sinceRow >= 0 && $sinceRow <= self::SAME_RUN;
        $age = now()->getTimestamp() - $written->getTimestamp();
        $thisRun = version_compare($version, '0.47.2', '<') && $age >= 0 && $age <= self::SAME_RUN;
        if ($sameRunAsUpgrade || $thisRun) {
            DB::table('system_meta')->where('key', 'auto_update_time')->where('value', '04:00')->update(['value' => '05:00', 'updated_at' => now()]);
        }
    }
};
