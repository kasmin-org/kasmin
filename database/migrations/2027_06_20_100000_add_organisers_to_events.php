<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The organiser of an event and the right to create own events (V14, 0.35):
 * - events.organiser_id: the person who organises the event (in lists, the calendar feed and the public list of dates);
 *   existing events have none. Deleting the person keeps the event without an organiser.
 * - roles.create_own_events: whoever has a role with it may enter events, only with itself as organiser, and edits only
 *   the events it organises.
 * - the standard role "Event organiser" (counts for the own events, people: view, events: edit, may create own events)
 *   for installations that have no role of that key yet; new installations get it from the installer.
 * Upgrade-only.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('events') && ! Schema::hasColumn('events', 'organiser_id')) {
            Schema::table('events', function (Blueprint $table) {
                $table->foreignId('organiser_id')->nullable()->constrained('people')->nullOnDelete();
            });
        }
        if (! Schema::hasTable('roles')) {
            return;
        }
        if (! Schema::hasColumn('roles', 'create_own_events')) {
            Schema::table('roles', function (Blueprint $table) {
                $table->boolean('create_own_events')->default(false);
            });
        }
        if (! DB::table('roles')->where('key', 'administrator')->exists() || DB::table('roles')->where('key', 'event_organiser')->exists()) {
            return; // not installed yet (the installer creates every standard role), or there already
        }
        $language = Schema::hasTable('system_meta') ? DB::table('system_meta')->where('key', 'default_locale')->value('value') : null;
        $language = in_array($language, ['de', 'en'], true) ? $language : (string) config('app.locale');
        $name = $language === 'de' ? 'Veranstalter:in' : 'Event organiser';
        // Names are unique: an own role with this name keeps it, the new one gets a number.
        $taken = [];
        foreach (DB::table('roles')->pluck('name') as $stored) {
            $decoded = json_decode((string) $stored, true); // one text, or texts per language of old versions
            foreach (is_array($decoded) ? $decoded : [is_string($decoded) ? $decoded : (string) $stored] as $text) {
                $taken[] = mb_strtolower(trim((string) (is_scalar($text) ? $text : '')));
            }
        }
        for ($i = 2, $unique = $name; in_array(mb_strtolower($unique), $taken, true); $i++) {
            $unique = $name.' '.$i;
        }
        $row = ['key' => 'event_organiser', 'name' => json_encode($unique, JSON_UNESCAPED_UNICODE), 'is_admin' => true, 'requires_second_factor' => true,
            'create_own_events' => true, 'created_at' => now(), 'updated_at' => now()];
        // Its permissions are the defaults of the key (people: view, events: edit), as for the other standard roles.
        foreach (['scope' => 'own', 'permissions' => null] as $column => $value) {
            if (Schema::hasColumn('roles', $column)) {
                $row[$column] = $value;
            }
        }
        DB::table('roles')->insert($row);
    }
};
