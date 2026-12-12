<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * N7 (238): the history of the updates on Administration → Updates – per update the date, from which version to which, how
 * (automatic update, update in Kasmin, files replaced by hand) and the whole report (what the update changed in the data and
 * in .env). Kept for good. The report can name people (e.g. two people with the same address after N6): only administrators
 * see it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('update_history')) {
            return;
        }
        Schema::create('update_history', function (Blueprint $table): void {
            $table->id();
            $table->string('from_version', 40)->nullable(); // null: unknown (the database had no version yet)
            $table->string('to_version', 40);
            $table->string('kind', 16); // automatic, self_update, manual
            $table->string('status', 16); // done, failed
            $table->json('report')->nullable(); // the lines of the report, in the language of the installation
            $table->dateTime('started_at')->nullable();
            $table->dateTime('finished_at');
            $table->index('finished_at');
        });
    }
};
