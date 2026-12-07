<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Package 16 (5b): the income account of a membership type is required. Types without one – or with an account that no longer
 * exists – booked on Membership fees anyway (DocumentBookings); they now name it. Without the system account (an installation
 * before the accounting) nothing changes. A second run finds nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('membership_types') || ! Schema::hasColumn('membership_types', 'revenue_account_id') || ! Schema::hasTable('accounts')) {
            return;
        }
        $fees = DB::table('accounts')->where('system_key', 'membership_fees')->value('id');
        if (! is_numeric($fees)) {
            return;
        }
        DB::table('membership_types')
            ->where(fn (Builder $q) => $q->whereNull('revenue_account_id')->orWhereNotIn('revenue_account_id', DB::table('accounts')->select('id')))
            ->update(['revenue_account_id' => (int) $fees, 'updated_at' => now()]);
    }
};
