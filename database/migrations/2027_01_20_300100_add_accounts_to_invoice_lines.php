<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * A line of a single invoice says which income account and which cost centre it is booked on (R20). Empty for the
 * lines of invoices of events and membership fees: their booking follows the instalment, the membership type, the
 * event and its series. Lines written before stay empty: single invoices were booked on "Other income" with its
 * standard cost centre or the standard cost centre, which is also what an empty line of a single invoice means.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['revenue_account_id', 'cost_center_id'] as $column) {
            if (! Schema::hasColumn('invoice_lines', $column)) {
                Schema::table('invoice_lines', function (Blueprint $table) use ($column) {
                    $table->unsignedBigInteger($column)->nullable()->index();
                });
            }
        }
    }
};
