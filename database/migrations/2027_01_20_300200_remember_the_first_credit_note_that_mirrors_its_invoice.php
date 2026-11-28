<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * A credit note mirrors the invoice it cancels (R5): every line with its amount before the discount, the discount as its
 * own position with the opposite sign, the number of the cancelled invoice, and no "paid" stamp. Issued documents never
 * change their look: credit notes made before the update keep theirs. Kasmin remembers the first id after the update; a
 * new installation starts at 1, so every credit note there mirrors its invoice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('system_meta') || ! Schema::hasTable('invoices')) {
            return;
        }
        if (! DB::table('system_meta')->where('key', 'credit_note_mirror_from')->exists()) {
            DB::table('system_meta')->insert([
                'key' => 'credit_note_mirror_from', 'value' => (string) (((int) DB::table('invoices')->max('id')) + 1),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }
};
