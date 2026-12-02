<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 0.47.2: the time of the automatic update – and, a few minutes before it, the daily check of GitHub for new releases – is
 * 05:00 for new installations (before 04:00). An existing installation that never chose a time keeps 04:00; a time chosen
 * in the settings stays as it is. A new installation (no schema version recorded yet) gets the new default.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('system_meta') || ! DB::table('system_meta')->where('key', 'schema_version')->exists()) {
            return;
        }
        if (DB::table('system_meta')->where('key', 'auto_update_time')->exists()) {
            return;
        }
        DB::table('system_meta')->insert(['key' => 'auto_update_time', 'value' => '04:00', 'created_at' => now(), 'updated_at' => now()]);
    }
};
