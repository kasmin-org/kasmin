<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The standard role "Auditor" reads the accounting and nothing else (0.33): finance "view" – no longer the audit log and
 * the privacy pages, which hold logins, IP addresses and deletion requests of people. An installation without the role
 * gets it (new installations get it from the installer); a role that still has the permissions of the old standard
 * gets the new standard. A role an administrator changed keeps its permissions. Upgrade-only.
 */
return new class extends Migration
{
    /** The standard of the versions before, as stored when an administrator saved the role unchanged. */
    private const array OLD = ['audit' => 'view', 'finance' => 'view', 'privacy' => 'view'];

    public function up(): void
    {
        if (! Schema::hasTable('roles') || ! DB::table('roles')->where('key', 'administrator')->exists()) {
            return; // not installed yet: the installer creates every standard role
        }
        $role = DB::table('roles')->where('key', 'auditor')->first();
        if ($role === null) {
            $language = Schema::hasTable('system_meta') ? DB::table('system_meta')->where('key', 'default_locale')->value('value') : null;
            $language = in_array($language, ['de', 'en'], true) ? $language : (string) config('app.locale');
            $row = ['key' => 'auditor', 'name' => json_encode($language === 'de' ? 'Rechnungsprüfung' : 'Auditor', JSON_UNESCAPED_UNICODE), 'is_admin' => true,
                'requires_second_factor' => true, 'created_at' => now(), 'updated_at' => now()];
            foreach (['scope' => 'all', 'permissions' => null] as $column => $value) {
                if (Schema::hasColumn('roles', $column)) {
                    $row[$column] = $value;
                }
            }
            DB::table('roles')->insert($row);

            return;
        }
        if (! Schema::hasColumn('roles', 'permissions') || ! is_string($role->permissions)) {
            return; // null: the standard applies anyway
        }
        // JSON is compared in PHP: MariaDB and MySQL store and compare it differently.
        $stored = json_decode($role->permissions, true);
        if (is_array($stored)) {
            ksort($stored);
            if ($stored === self::OLD) {
                DB::table('roles')->where('id', $role->id)->update(['permissions' => null, 'updated_at' => now()]);
            }
        }
    }
};
