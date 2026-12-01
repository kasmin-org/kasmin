<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Custom fields for some people only, sections of fields, member numbers per mode (0.43, P7/P8):
 *
 * - "applies_to" of a custom field: all (default) or groups – then only the members of the groups in person_field_groups
 *   see and fill in the field; values of others are kept, only hidden.
 * - Sections (person_field_sections): a heading and an order; a field belongs to at most one section.
 * - Forms: applies_to gets the value "groups" with the groups in form_groups.
 * - Automatic numbers: "with the first membership" (members) becomes "with the first yearly membership"
 *   (year_membership), as it always counted; new are any_membership (also for the duration of an event).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('person_field_sections')) {
            Schema::create('person_field_sections', function (Blueprint $table) {
                $table->id();
                $table->string('name', 150);
                $table->unsignedInteger('sort')->default(0);
                $table->timestamps();
            });
        }
        if (! Schema::hasColumn('person_fields', 'applies_to')) {
            Schema::table('person_fields', function (Blueprint $table) {
                $table->string('applies_to', 8)->default('all');
            });
        }
        if (! Schema::hasColumn('person_fields', 'section_id')) {
            Schema::table('person_fields', function (Blueprint $table) {
                $table->foreignId('section_id')->nullable()->constrained('person_field_sections')->nullOnDelete();
            });
        }
        if (! Schema::hasTable('person_field_groups')) {
            Schema::create('person_field_groups', function (Blueprint $table) {
                $table->id();
                $table->foreignId('person_field_id')->constrained('person_fields')->cascadeOnDelete();
                $table->foreignId('group_id')->constrained('groups')->cascadeOnDelete();
                $table->unique(['person_field_id', 'group_id']);
            });
        }
        if (! Schema::hasTable('form_groups')) {
            Schema::create('form_groups', function (Blueprint $table) {
                $table->id();
                $table->foreignId('form_id')->constrained('forms')->cascadeOnDelete();
                $table->foreignId('group_id')->constrained('groups')->cascadeOnDelete();
                $table->unique(['form_id', 'group_id']);
            });
        }
        DB::table('person_fields')->where('auto_assign', 'members')->update(['auto_assign' => 'year_membership']);
    }
};
