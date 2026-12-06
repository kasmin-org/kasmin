<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * 02b, one membership per person on any day (review 0.50 / 3B): older versions allowed memberships of different types at
 * the same time. Nothing is changed or deleted – which of two memberships is right only the organisation knows. The upgrade
 * notes how many people have overlapping memberships (system_meta "membership_overlaps_at_upgrade"); the system status
 * lists them with their memberships and a link to the person (App\Support\People\MembershipOverlaps, computed on every
 * call, so a corrected person leaves the list at once), and a system notification tells the administrators.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('memberships') || ! Schema::hasTable('system_meta')) {
            return;
        }
        // 96A: through the grammar, which adds the prefix of the tables to the aliases as well (kasmin_a).
        $c = DB::getQueryGrammar()->wrap(...);
        $people = DB::table('memberships as a')
            ->join('memberships as b', fn ($join) => $join->on('a.person_id', '=', 'b.person_id')->on('a.id', '<', 'b.id'))
            ->whereRaw("DATE({$c('a.starts_on')}) <= COALESCE(DATE({$c('b.ends_on')}), '9999-12-31') AND DATE({$c('b.starts_on')}) <= COALESCE(DATE({$c('a.ends_on')}), '9999-12-31')")
            ->distinct()->count('a.person_id');
        if ($people === 0 || DB::table('system_meta')->where('key', 'membership_overlaps_at_upgrade')->exists()) {
            return; // nothing to report, or reported by an earlier run
        }
        DB::table('system_meta')->insert(['key' => 'membership_overlaps_at_upgrade', 'value' => json_encode(['people' => $people, 'at' => now()->toDateString()]), 'created_at' => now(), 'updated_at' => now()]);
    }
};
