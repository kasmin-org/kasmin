<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Direct delivery: Kasmin signs with DKIM once the DNS has its key, and keeps what the last checks found.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('mail_accounts', 'dkim_state')) {
            Schema::table('mail_accounts', function (Blueprint $table) {
                $table->string('dkim_state', 8)->default('off'); // off, waiting (the key is not in the DNS yet: unsigned) or active (signs)
            });
            // Who signs already goes on signing; the next check of the record decides from then on.
            DB::table('mail_accounts')->whereNotNull('dkim_private_key')->update(['dkim_state' => 'waiting']);
            DB::table('mail_accounts')->whereNotNull('dkim_private_key')->where('delivery', 'direct')->update(['dkim_state' => 'active']);
        }
        if (! Schema::hasColumn('mail_accounts', 'direct_checks')) {
            Schema::table('mail_accounts', function (Blueprint $table) {
                $table->json('direct_checks')->nullable(); // DirectReport::toArray()
            });
        }
    }
};
