<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/* For the tests of an update (Tests\Support\LaterVersion): a migration that a later version of Kasmin brings along. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('system_meta')->updateOrInsert(['key' => 'a_later_version'], ['value' => '1', 'created_at' => now(), 'updated_at' => now()]);
    }
};
