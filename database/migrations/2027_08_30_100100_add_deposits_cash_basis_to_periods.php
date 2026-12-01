<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 0.42 (Q37): in the income and expenditure account a deposit for a later event counts on its real account in the year the
 * money moves. A closing that was presented stays exactly as it was: periods already closed at the update keep the earlier
 * view (deposits under "other receipts and payments"); open periods and every later one use the new one.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('periods') || Schema::hasColumn('periods', 'deposits_cash_basis')) {
            return;
        }
        Schema::table('periods', fn (Blueprint $table) => $table->boolean('deposits_cash_basis')->default(true));
        DB::table('periods')->where('status', 'closed')->update(['deposits_cash_basis' => false]);
    }
};
