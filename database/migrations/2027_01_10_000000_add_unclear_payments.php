<?php

use App\Support\Accounting\AccountingDefaults;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Unclear payments (R18, 0.33.0): a payment that belongs to no invoice yet is booked from the bank account to the new system
 * account "Unclear payments" (a liability) on the day it was paid, so the bank in the books always matches the statement.
 * A payment that is no invoice payment at all (a donation, a grant, a transfer from an own account) is booked from there
 * to the account chosen for it: the account, cost centre, day and text of that booking are kept with the payment.
 * Existing installations get the account in their language; their payments that are not assigned yet are booked by the
 * next run of "Book missing documents" (every night).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('payments')) {
            foreach (['booked_account_id' => fn (Blueprint $t) => $t->foreignId('booked_account_id')->nullable()->constrained('accounts')->nullOnDelete(),
                'booked_cost_center_id' => fn (Blueprint $t) => $t->foreignId('booked_cost_center_id')->nullable()->constrained('cost_centers')->nullOnDelete(),
                'booked_on' => fn (Blueprint $t) => $t->date('booked_on')->nullable(),
                'booked_text' => fn (Blueprint $t) => $t->string('booked_text', 250)->nullable()] as $column => $add) {
                if (! Schema::hasColumn('payments', $column)) {
                    Schema::table('payments', function (Blueprint $table) use ($add) {
                        $add($table);
                    });
                }
            }
        }
        if (Schema::hasTable('accounts')) {
            // The new system account in the language of the installation (system_meta.default_locale, else APP_LOCALE).
            AccountingDefaults::install();
        }
    }
};
