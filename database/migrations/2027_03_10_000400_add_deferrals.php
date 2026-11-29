<?php

use App\Support\Accounting\AccountingDefaults;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Deposits for later events (0.33): a line of income or expenses whose event lies in a later period is booked on the new
 * system accounts "Prepaid expenses" (asset) or "Deferred income" (liability) with its real account, and moved there when
 * the period of the event starts. An event can hold its deferrals (e.g. it is cancelled). An account of the user with
 * exactly the standard name and the type becomes the system account instead of a second one.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('journal_lines') && ! Schema::hasColumn('journal_lines', 'deferred_account_id')) {
            Schema::table('journal_lines', function (Blueprint $table) {
                $table->unsignedBigInteger('deferred_account_id')->nullable()->index();
            });
        }
        if (Schema::hasTable('events') && ! Schema::hasColumn('events', 'deferrals_held')) {
            Schema::table('events', function (Blueprint $table) {
                $table->boolean('deferrals_held')->default(false);
            });
        }
        if (Schema::hasTable('accounts')) {
            $this->adopt('prepaid_expenses', 'asset');
            $this->adopt('deferred_income', 'liability');
            AccountingDefaults::install();
        }
    }

    /** An account of the user with the standard name (in either language) and the type becomes the system account. */
    private function adopt(string $key, string $type): void
    {
        if (DB::table('accounts')->where('system_key', $key)->exists()) {
            return;
        }
        $names = [trans('accounting.defaults.accounts.'.$key, [], 'de'), trans('accounting.defaults.accounts.'.$key, [], 'en')];
        $id = DB::table('accounts')->whereNull('system_key')->where('type', $type)->whereNull('money')->whereIn('name', $names)->orderBy('id')->value('id');
        if ($id !== null) {
            DB::table('accounts')->where('id', $id)->update(['system_key' => $key, 'updated_at' => now()]);
        }
    }
};
