<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * BREAKING (0.33): an event has no cost centre of its own any more – it books on the cost centre of its series. A series
 * without one takes the cost centre of its latest event that had one, then the column of the events is dropped.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('events', 'cost_center_id')) {
            return;
        }
        if (Schema::hasColumn('event_series', 'cost_center_id')) {
            foreach (DB::table('event_series')->whereNull('cost_center_id')->pluck('id') as $series) {
                $center = DB::table('events')->where('event_series_id', $series)->whereNotNull('cost_center_id')->orderByDesc('starts_at')->value('cost_center_id');
                if ($center !== null && DB::table('cost_centers')->where('id', $center)->exists()) {
                    DB::table('event_series')->where('id', $series)->update(['cost_center_id' => $center]);
                }
            }
        }
        Schema::table('events', function (Blueprint $table) {
            $table->dropIndex(['cost_center_id']);
        });
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn('cost_center_id');
        });
    }
};
