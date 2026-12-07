<?php

use App\Support\Accounting\AccountingDefaults;
use App\Support\Accounting\Chart;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Package 19: groups of the chart of accounts – one level under the five types (e.g. Expenses → "Events" → Accommodation,
 * Food). Existing installations get the standard groups in the language of the installation; the accounts of Kasmin go into
 * them (Bank and Cash into "Cash and bank", Receivables into "Current assets" …), own accounts into a group "General" of
 * their type. The order of the chart stays as it was. "Use account numbers" is switched on where accounts have numbers
 * already (off for all others: the numbers are kept, only not shown). A second run changes nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('account_groups')) {
            Schema::create('account_groups', function (Blueprint $table) {
                $table->id();
                $table->string('type', 16); // asset, liability, equity, income, expense
                $table->string('name', 120);
                $table->unsignedInteger('sort')->default(0);
                $table->string('system_key', 32)->nullable(); // a standard group (never shown); "general" for own accounts of an update
                $table->datetimes(); // never TIMESTAMP (it ends in 2038)
                $table->unique(['type', 'name']);
            });
        }
        if (Schema::hasTable('accounts') && ! Schema::hasColumn('accounts', 'account_group_id')) {
            Schema::table('accounts', function (Blueprint $table) {
                $table->foreignId('account_group_id')->nullable()->after('type')->constrained('account_groups')->restrictOnDelete();
            });
        }
        if (! Schema::hasTable('accounts') || ! DB::table('accounts')->exists()) {
            return; // the chart is made with the installation
        }
        AccountingDefaults::install(); // in the language of the installation; makes the groups and puts every account into one
        $numbered = DB::table('accounts')->whereNotNull('number')->where('number', '!=', '')->exists();
        if (! DB::table('system_meta')->where('key', Chart::NUMBERS)->exists()) {
            DB::table('system_meta')->insert(['key' => Chart::NUMBERS, 'value' => $numbered ? '1' : '0', 'created_at' => now(), 'updated_at' => now()]);
        }
    }
};
