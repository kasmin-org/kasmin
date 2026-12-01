<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * At most one running membership of a person in a group (review 0.43, F8). Memberships are ended, never deleted (the
 * history), so the unique index cannot be on group and person alone: "ended_id" is 0 while the membership runs and its own
 * id once it is ended – unique (group, person, ended_id) allows one running membership and any number of ended ones.
 *
 * Two requests at the same moment (an API call and the hourly run of the groups by rules) could add a person twice; such
 * doubles are cleaned up first: the earliest running row stays, the later ones are deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('group_memberships', 'ended_id')) {
            Schema::table('group_memberships', function (Blueprint $table) {
                $table->unsignedBigInteger('ended_id')->default(0);
            });
        }
        $today = now()->toDateString();
        DB::table('group_memberships')->where('ended_id', 0)->whereNotNull('ends_on')->where('ends_on', '<', $today)->update(['ended_id' => DB::raw('id')]);

        $doubles = DB::table('group_memberships')->where('ended_id', 0)->select('group_id', 'person_id')->selectRaw('min(id) as keep')
            ->groupBy('group_id', 'person_id')->havingRaw('count(*) > 1')->get();
        foreach ($doubles as $double) {
            DB::table('group_memberships')->where('group_id', $double->group_id)->where('person_id', $double->person_id)
                ->where('ended_id', 0)->where('id', '!=', $double->keep)->delete();
        }

        if (! Schema::hasIndex('group_memberships', ['group_id', 'person_id', 'ended_id'], 'unique')) {
            Schema::table('group_memberships', function (Blueprint $table) {
                $table->unique(['group_id', 'person_id', 'ended_id']);
            });
        }
    }
};
