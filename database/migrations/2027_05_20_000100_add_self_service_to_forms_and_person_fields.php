<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Adults keep their own details (V7, 0.34) and custom fields everywhere (V8):
 * - forms.applies_to: whom a person form is for – "children" (people with a running legal guardian, filled in by the
 *   legal guardians), "adults" (people without one, filled in by the person itself) or "all". Existing forms get "all":
 *   who they apply to stays as before (the age limit still counts), only adults may now fill in their own.
 * - person_fields.portal: whether the person (and its legal guardians) see a custom field in the portal and may change
 *   it there – "hidden" (default), "visible" or "editable".
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('forms', 'applies_to')) {
            Schema::table('forms', function (Blueprint $table) {
                $table->string('applies_to', 16)->default('all');
            });
        }
        if (Schema::hasTable('person_fields') && ! Schema::hasColumn('person_fields', 'portal')) {
            Schema::table('person_fields', function (Blueprint $table) {
                $table->string('portal', 16)->default('hidden');
            });
        }
    }
};
