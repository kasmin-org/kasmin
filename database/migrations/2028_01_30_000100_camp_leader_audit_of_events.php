<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * P40 (package 09): the standard role "Camp leader" gets the permission "Audit log" for the category "Events and
 * registrations", so that the timeline of a person page shows it the changes of the registrations of its own events again.
 * The permission comes from Permissions::DEFAULTS for a role whose permissions were never changed (permissions null); this
 * migration limits it to that category (audit_categories null would mean all). A role whose permissions were changed by
 * hand, or whose categories were chosen, stays as it is. Upgrade-only.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('roles') || ! Schema::hasColumn('roles', 'audit_categories') || ! Schema::hasColumn('roles', 'permissions')) {
            return;
        }
        DB::table('roles')->where('key', 'camp_leader')->whereNull('permissions')->whereNull('audit_categories')
            ->update(['audit_categories' => json_encode(['events']), 'updated_at' => now()]);
    }
};
