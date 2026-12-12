<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Package 21: a mailing chooses its ways – e-mail, post or both (both is what every mailing did before: a mail, else a
 * letter). Existing mailings keep both. AND/OR of groups and event lives in the JSON column "recipients" (key "combine");
 * a missing key is OR, as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mailings')) {
            return;
        }
        Schema::table('mailings', function (Blueprint $table): void {
            if (! Schema::hasColumn('mailings', 'by_email')) {
                $table->boolean('by_email')->default(true);
            }
            if (! Schema::hasColumn('mailings', 'by_post')) {
                $table->boolean('by_post')->default(true);
            }
        });
    }
};
