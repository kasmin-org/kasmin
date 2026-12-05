<?php

use App\Models\Membership;
use App\Support\Audit\Audit;
use App\Support\System\UpgradeReport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Decision 4B: a membership for the duration of an event ends on the day before another membership of the person begins
 * during it (App\Support\People\EventMemberships::days()). Older versions kept such an overlap – an event moved over a
 * yearly membership that begins in its middle – and listed it on the system status page. This ends each of them the same
 * way, with an audit entry, and puts the number into the report of the update. Other overlaps (another membership covers
 * the first day, two yearly memberships) stay for the system status. A second run finds nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('memberships') || ! Schema::hasColumn('memberships', 'participation_id') || ! Schema::hasTable('membership_types')
            || ! Schema::hasColumn('membership_types', 'validity')) {
            return;
        }
        $forEvent = DB::table('memberships as m')->join('membership_types as t', 't.id', '=', 'm.membership_type_id')
            ->whereNotNull('m.participation_id')->where('t.validity', 'event')->orderBy('m.id')->get(['m.id', 'm.person_id', 'm.starts_on', 'm.ends_on']);
        $ended = 0;
        foreach ($forEvent as $row) {
            $id = is_numeric($row->id) ? (int) $row->id : 0;
            $first = Carbon::parse(is_string($row->starts_on) ? $row->starts_on : null)->toDateString();
            $last = is_string($row->ends_on) ? Carbon::parse($row->ends_on)->toDateString() : '9999-12-31';
            // DATE(): SQLite may keep "2020-01-01 00:00:00"; MariaDB/MySQL have real dates.
            $next = DB::table('memberships')->where('person_id', $row->person_id)->where('id', '!=', $id)
                ->whereRaw('DATE(starts_on) > ?', [$first])->whereRaw('DATE(starts_on) <= ?', [$last])->oldest('starts_on')->orderBy('id')->first(['id', 'starts_on']);
            if ($next === null || ! is_string($next->starts_on)) {
                continue;
            }
            $ends = Carbon::parse($next->starts_on)->subDay()->toDateString();
            DB::table('memberships')->where('id', $id)->update(['ends_on' => $ends, 'updated_at' => now()]);
            if (Schema::hasTable('audit_events')) {
                $membership = new Membership;
                $membership->setAttribute('id', $id);
                Audit::record('membership.ended_before_other', $membership, null, ['ends_on' => $ends, 'other' => is_numeric($next->id) ? (int) $next->id : 0, 'upgrade' => true], 'system');
            }
            $ended++;
        }
        if ($ended > 0) {
            UpgradeReport::add('event_memberships_ended_before_other', ['count' => $ended]);
        }
    }
};
