<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Feedback round 02e: the setting "Websites that may embed public pages" (embed_origins) is gone – the public pages in
 * embed mode may be shown by any website (frame-ancestors *), every other page only by Kasmin itself. The stored value
 * is removed. Upgrade-only, safe to run again.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('system_meta')) {
            DB::table('system_meta')->where('key', 'embed_origins')->delete();
        }
    }
};
