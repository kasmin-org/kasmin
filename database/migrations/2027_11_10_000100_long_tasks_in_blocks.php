<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * 0.45, limits of a web hosting (30 seconds per request): long tasks work in blocks and go on with the next request or the
 * cron job. An import of people keeps the rows still to do in its batch (encrypted, removed with the last block); an
 * automatic number keeps whom it still has to give numbers to.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('import_batches') && ! Schema::hasColumn('import_batches', 'pending')) {
            Schema::table('import_batches', function (Blueprint $table) {
                $table->longText('pending')->nullable()->after('stats');
            });
        }
        if (Schema::hasTable('person_fields') && ! Schema::hasColumn('person_fields', 'numbers_pending')) {
            Schema::table('person_fields', function (Blueprint $table) {
                $table->json('numbers_pending')->nullable()->after('next_number');
            });
        }
    }
};
