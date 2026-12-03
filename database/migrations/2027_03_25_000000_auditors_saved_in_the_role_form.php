<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The standard role "Auditor" reads the accounting and nothing else (0.33). The update to 0.33.0 gave the new standard only
 * to a role whose permissions were stored as exactly the three areas of the old standard, but the role form stores every
 * area – the ones without access as empty – so an auditor role that an administrator had saved unchanged kept the audit
 * log and the privacy pages. Empty areas count as no access here: the old standard becomes the new one. A role changed by
 * an administrator keeps its permissions. Upgrade-only.
 */
return new class extends Migration
{
    /** The standard of the versions before 0.33. */
    private const array OLD = ['audit' => 'view', 'finance' => 'view', 'privacy' => 'view'];

    public function up(): void
    {
        if (! Schema::hasTable('roles') || ! Schema::hasColumn('roles', 'permissions')) {
            return;
        }
        $role = DB::table('roles')->where('key', 'auditor')->first();
        if ($role === null || ! is_string($role->permissions)) {
            return; // missing (created by the update to 0.33.0) or null: the standard applies anyway
        }
        // JSON is compared in PHP: MariaDB and MySQL store and compare it differently.
        $stored = json_decode($role->permissions, true);
        if (! is_array($stored)) {
            return;
        }
        $granted = array_filter($stored, fn ($level) => in_array($level, ['view', 'edit'], true));
        ksort($granted);
        if ($granted === self::OLD) {
            DB::table('roles')->where('id', $role->id)->update(['permissions' => null, 'updated_at' => now()]);
        }
    }
};
