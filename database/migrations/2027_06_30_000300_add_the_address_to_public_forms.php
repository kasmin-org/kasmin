<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Public forms: address and minors (V9, 0.35). public_forms.ask_address: "no" (as before), "optional" or "required" – the
 * address becomes the address of the person. Minors (with children and legal guardians in use) name a legal guardian on
 * every form with a date of birth; that needs no column (the confirmation of the legal guardian is an invitation of the
 * table guardian_invitations).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('public_forms') && ! Schema::hasColumn('public_forms', 'ask_address')) {
            Schema::table('public_forms', function (Blueprint $table) {
                $table->string('ask_address', 10)->default('no');
            });
        }
    }
};
