<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The permission "Audit log" of a role counts for all categories or for the ones chosen (Q6): roles.audit_categories, null
 * = all, so every role that has the permission keeps seeing everything. An installation gets the standard role "Auditor with
 * audit log" (the auditor with the category Finance and accounting) if it has no role of that key yet; new installations get
 * it from the installer. Upgrade-only.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('roles')) {
            return;
        }
        if (! Schema::hasColumn('roles', 'audit_categories')) {
            Schema::table('roles', function (Blueprint $table) {
                $table->json('audit_categories')->nullable();
            });
        }
        if (! DB::table('roles')->where('key', 'administrator')->exists() || DB::table('roles')->where('key', 'auditor_with_log')->exists()) {
            return; // not installed yet (the installer creates every standard role), or there already
        }
        $language = Schema::hasTable('system_meta') ? DB::table('system_meta')->where('key', 'default_locale')->value('value') : null;
        $language = in_array($language, ['de', 'en'], true) ? $language : (string) config('app.locale');
        $name = $language === 'de' ? 'Rechnungsprüfung mit Protokoll' : 'Auditor with audit log';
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
        $row = ['key' => 'auditor_with_log', 'name' => json_encode($unique, JSON_UNESCAPED_UNICODE), 'is_admin' => true, 'requires_second_factor' => true,
            'audit_categories' => json_encode(['finance']), 'created_at' => now(), 'updated_at' => now()];
        foreach (['scope' => 'all', 'permissions' => null] as $column => $value) {
            if (Schema::hasColumn('roles', $column)) {
                $row[$column] = $value;
            }
        }
        DB::table('roles')->insert($row);
    }
};
