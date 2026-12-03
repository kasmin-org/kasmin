<?php

use App\Models\ExpenseClaim;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * When a payout was recorded in Kasmin (R38): the retention of IBAN copies counts from this moment, not from the day of
 * the payout typed in, which can lie in the past or the future. Claims paid before get the time of their payout booking.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('expense_claims', 'paid_at')) {
            Schema::table('expense_claims', function (Blueprint $table) {
                $table->timestamp('paid_at')->nullable();
            });
        }
        $claims = DB::table('expense_claims')->where('status', 'paid')->whereNull('paid_at')->get(['id', 'updated_at']);
        foreach ($claims as $claim) {
            $booked = Schema::hasTable('journal_entries') ? DB::table('journal_entries')->where('kind', 'expense_payout')->where('source_id', $claim->id)
                ->where('source_type', ExpenseClaim::class)->min('created_at') : null;
            DB::table('expense_claims')->where('id', $claim->id)->update(['paid_at' => $booked ?? $claim->updated_at ?? now()]);
        }
    }
};
