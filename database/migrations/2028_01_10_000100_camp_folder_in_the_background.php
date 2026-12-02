<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * 0.49, camp folder in the background (review 0.48 / 1A): the camp folder of a whole event is made in blocks like the
 * letters PDF (0.46), by the same print jobs (kind "folder"). The job names its event and keeps the people of the folder
 * in the order of its pages – only ids, never names or health data; mail_ids stays an empty list for it. A deleted event
 * takes its jobs with it (their files are deleted by the cron job as files of no job).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('print_jobs') && ! Schema::hasColumn('print_jobs', 'event_id')) {
            Schema::table('print_jobs', function (Blueprint $table) {
                $table->foreignId('event_id')->nullable()->constrained('events')->cascadeOnDelete();
                $table->json('person_ids')->nullable();
            });
        }
    }
};
