<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Package 17b (Felix's decisions 147C and 148B): per membership type, what joining in the middle of a shorter period pays (by
 * months from the month of joining, as before – or the full first period), and whether the invoices Kasmin makes by itself wait
 * for an approval (on, as before). The automation "Membership fees per period" therefore runs in the mode "automatic" and asks
 * the approvers for the types with the switch on; where it still has the mode of package 17 ("approval required", unchanged), it
 * is moved to "automatic" – the switch of every type is on, so nothing is invoiced without approval that was not before.
 * A second run finds everything in place.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('membership_types') && ! Schema::hasColumn('membership_types', 'first_period')) {
            Schema::table('membership_types', function (Blueprint $table) {
                $table->string('first_period', 16)->default('months');
                $table->boolean('fee_approval')->default(true);
            });
            if (Schema::hasTable('automations')) {
                DB::table('automations')->where('key', 'membership_period_invoices')->where('mode', 'confirm')->update(['mode' => 'automatic', 'updated_at' => now()]);
            }
        }
    }
};
