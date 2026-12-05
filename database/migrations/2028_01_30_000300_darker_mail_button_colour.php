<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Package 09 (WCAG 2.2 AA): the standard colour of the buttons in the mails was the Kasmin green #1da029 – white text on it has
 * a contrast of 3.4:1, AA needs 4.5:1. The new standard is #187f22 (5.1:1). An installation that still has the old standard
 * stored (the settings page stores every field) gets the new one; a colour somebody chose stays. Upgrade-only.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('system_meta')) {
            return;
        }
        $stored = DB::table('system_meta')->where('key', 'mail_color')->value('value');
        if (is_string($stored) && strtolower(trim($stored)) === '#1da029') {
            DB::table('system_meta')->where('key', 'mail_color')->update(['value' => '#187f22', 'updated_at' => now()]);
        }
    }
};
