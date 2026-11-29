<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Retention of receipt files (R38): when the nightly run deletes the photo or PDF of an expense claim or of a typed
 * booking after the retention period, the claim and the booking keep everything else and remember when the file went.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['expense_claims', 'journal_entries'] as $name) {
            if (Schema::hasTable($name) && ! Schema::hasColumn($name, 'receipt_deleted_at')) {
                Schema::table($name, function (Blueprint $table) {
                    $table->timestamp('receipt_deleted_at')->nullable();
                });
            }
        }
    }
};
