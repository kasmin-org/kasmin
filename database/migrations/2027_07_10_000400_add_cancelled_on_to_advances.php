<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 0.39 (F7 of the review): an advance handed out by mistake can be cancelled while it has no receipts, returns or write-off;
 * the day of the cancellation closes it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('advances') || Schema::hasColumn('advances', 'cancelled_on')) {
            return;
        }
        Schema::table('advances', fn (Blueprint $table) => $table->date('cancelled_on')->nullable()->after('settled_on'));
    }
};
