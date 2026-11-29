<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The kind of a booking had room for 16 characters; "deferral_postponed" (0.33) has 18. MariaDB and MySQL refuse longer
 * values (SQLite does not check), so the column gets room for 32.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('journal_entries', 'kind')) {
            Schema::table('journal_entries', function (Blueprint $table) {
                $table->string('kind', 32)->default('manual')->change();
            });
        }
    }
};
