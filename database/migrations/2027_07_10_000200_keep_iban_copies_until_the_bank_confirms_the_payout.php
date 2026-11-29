<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 0.35 (Q17): IBAN copies of expense claims are deleted once the bank statement confirms the payout, at the latest 60 days
 * after it. The default before was 0 (the night after the payout): an installation that still has it gets the new default;
 * another number or "kept for good" stays as it was chosen.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('system_meta')) {
            return;
        }
        DB::table('system_meta')->where('key', 'retention_iban_days')->where('value', '0')->update(['value' => '60', 'updated_at' => now()]);
    }
};
