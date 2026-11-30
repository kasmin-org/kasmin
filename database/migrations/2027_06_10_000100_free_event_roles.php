<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Own participant roles (0.35, V4). A role of an event has a free name, a kind (participant, care or team), the switch "guests
 * register in this role" and an order. The internal key stays (participations, prices and rounds refer to it, copies keep it,
 * so the same role is recognised across a series) but is never shown. The roles of earlier versions get the name of their old
 * role in the language of the installation: child and guest are participants, the junior counsellor is care, staff is the team;
 * guests are invited into the role "guest". Upgrade-only.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('event_roles')) {
            return;
        }
        $columns = [
            'name' => fn (Blueprint $t) => $t->string('name', 100)->default(''),
            'kind' => fn (Blueprint $t) => $t->string('kind', 16)->default('participant'), // participant, care, team
            'for_guests' => fn (Blueprint $t) => $t->boolean('for_guests')->default(false),
            'sort' => fn (Blueprint $t) => $t->unsignedSmallInteger('sort')->default(0),
        ];
        foreach ($columns as $column => $add) {
            if (! Schema::hasColumn('event_roles', $column)) {
                Schema::table('event_roles', fn (Blueprint $table) => $add($table));
            }
        }
        $language = Schema::hasTable('system_meta') ? DB::table('system_meta')->where('key', 'default_locale')->value('value') : null;
        $language = in_array($language, ['de', 'en'], true) ? $language : (string) config('app.locale');
        $names = $language === 'de'
            ? ['child' => 'Kind', 'junior_counsellor' => 'Nachwuchs-Betreuung', 'staff' => 'Team', 'guest' => 'Gast']
            : ['child' => 'Child', 'junior_counsellor' => 'Junior counsellor', 'staff' => 'Team', 'guest' => 'Guest'];
        $kinds = ['junior_counsellor' => 'care', 'staff' => 'team'];
        $order = ['child' => 1, 'junior_counsellor' => 2, 'staff' => 3, 'guest' => 4];
        foreach (DB::table('event_roles')->where('name', '')->get(['id', 'role_key']) as $row) {
            $key = (string) $row->role_key;
            DB::table('event_roles')->where('id', $row->id)->update([
                'name' => $names[$key] ?? $key, 'kind' => $kinds[$key] ?? 'participant', 'for_guests' => $key === 'guest', 'sort' => $order[$key] ?? 9,
            ]);
        }
    }
};
