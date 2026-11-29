<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The event of a line of a booking (0.33): filled from the invoice, credit note, payment, refund, expense claim, flat rate
 * and supplier invoice it comes from, and chosen in typed bookings. A supplier invoice can name the event it is for.
 * Bookings made before keep no event.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('journal_lines') && ! Schema::hasColumn('journal_lines', 'event_id')) {
            Schema::table('journal_lines', function (Blueprint $table) {
                $table->unsignedBigInteger('event_id')->nullable()->index();
            });
        }
        if (Schema::hasTable('supplier_invoices') && ! Schema::hasColumn('supplier_invoices', 'event_id')) {
            Schema::table('supplier_invoices', function (Blueprint $table) {
                $table->unsignedBigInteger('event_id')->nullable()->index();
            });
        }
    }
};
