<?php

use App\Support\Accounting\AccountingDefaults;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * BH5 (package 08): the system account "Other receivables" (asset) for money others owe back that is no invoice – e.g. a
 * supplier paid twice. Existing installations get it as well; an own account with exactly its standard name (in either
 * language) and the type asset becomes the system account instead of a second one. Installations without a chart of
 * accounts yet get it with the chart.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('accounts') && Schema::hasColumn('accounts', 'system_key') && DB::table('accounts')->exists()) {
            AccountingDefaults::install();
        }
    }
};
