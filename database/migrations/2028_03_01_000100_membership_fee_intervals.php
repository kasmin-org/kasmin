<?php

use App\Support\Install\AfterMigrations;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Package 17: the interval of the membership fee (month, quarter, half year, year), when its invoices are made (by hand for a
 * chosen year, on the first day of the period or some days before), the days until the invoices of the fee and of the joining
 * fee are due; the period of a line of a membership fee; the first day of the period a deferred line without an event waits for.
 *
 * Existing types stay as they were: yearly, invoiced by hand, due after the days of the invoice settings (null). The joining fee
 * has its own switch now and no longer needs the membership fee: a type without membership fee had no joining fee charged before,
 * so a joining fee left over in such a type is set to 0. Existing invoice lines keep their year (no days: the whole year).
 * A second run finds everything in place.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('membership_types') && ! Schema::hasColumn('membership_types', 'fee_interval')) {
            Schema::table('membership_types', function (Blueprint $table) {
                $table->string('fee_interval', 16)->default('year');
                $table->string('fee_run', 16)->default('manual');
                $table->unsignedSmallInteger('fee_run_days')->default(0);
                $table->unsignedSmallInteger('fee_due_days')->nullable();
                $table->unsignedSmallInteger('joining_fee_due_days')->nullable();
            });
            DB::table('membership_types')->where('pays_fee', false)->where('joining_fee_cents', '>', 0)->update(['joining_fee_cents' => 0, 'joining_fee_installments' => 1, 'updated_at' => now()]);
        }
        if (Schema::hasTable('invoice_lines') && ! Schema::hasColumn('invoice_lines', 'period_starts_on')) {
            Schema::table('invoice_lines', function (Blueprint $table) {
                $table->date('period_starts_on')->nullable();
                $table->date('period_ends_on')->nullable();
            });
        }
        if (Schema::hasTable('journal_lines') && ! Schema::hasColumn('journal_lines', 'deferred_until')) {
            Schema::table('journal_lines', function (Blueprint $table) {
                $table->date('deferred_until')->nullable();
            });
        }
        AfterMigrations::automations('membership_period_invoices', 'joining_fee_invoices');
    }
};
