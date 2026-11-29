<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Advances (R37): the person can give the money back in parts, and a rest that does not come back is written off as an
 * expense with a reason. returned_cents keeps the sum of all returns; the write-off is kept next to it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('advances', 'written_off_cents')) {
            Schema::table('advances', function (Blueprint $table) {
                $table->bigInteger('written_off_cents')->default(0);
            });
        }
        if (! Schema::hasColumn('advances', 'write_off_reason')) {
            Schema::table('advances', function (Blueprint $table) {
                $table->text('write_off_reason')->nullable();
            });
        }
    }
};
