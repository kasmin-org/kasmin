<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 0.39 (Q3b): budgets are optional ("Use budgets" in the global settings, off for a new installation unless chosen in the
 * installer). An existing installation that has budgets keeps them on; one without budgets has them off. A value chosen
 * before (the migration ran already, or the installer set it) is never changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('system_meta') || ! Schema::hasTable('budgets')) {
            return;
        }
        if (DB::table('system_meta')->where('key', 'use_budgets')->exists() || ! DB::table('budgets')->exists()) {
            return; // without budgets the default applies: off
        }
        DB::table('system_meta')->insert(['key' => 'use_budgets', 'value' => '1', 'created_at' => now(), 'updated_at' => now()]);
    }
};
