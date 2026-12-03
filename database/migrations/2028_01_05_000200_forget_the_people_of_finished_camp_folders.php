<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Review 0.49 / 7B (feedback round 02e): a camp folder job keeps its people (ids) only while it is made; when it ends only
 * their number stays (stats.people). Jobs that ended before the update forget them now.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('print_jobs') || ! Schema::hasColumn('print_jobs', 'person_ids')) {
            return;
        }
        DB::table('print_jobs')->whereIn('status', ['done', 'failed', 'expired'])->whereNotNull('person_ids')->orderBy('id')
            ->chunkById(100, function ($jobs) {
                foreach ($jobs as $job) {
                    $ids = json_decode((string) $job->person_ids, true);
                    $stats = json_decode((string) ($job->stats ?? ''), true);
                    $stats = is_array($stats) ? $stats : [];
                    $stats['people'] = is_array($ids) ? count($ids) : 0;
                    DB::table('print_jobs')->where('id', $job->id)->update(['person_ids' => null, 'stats' => json_encode($stats)]);
                }
            });
    }
};
