<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Guest invitations removed (review 0.44, PA05, BREAKING): participants no longer invite guests ("+1") from the portal.
 * External guests register through a public form and are recorded with a membership for the duration of an event. The
 * table of the invitations, the setting "guests per registration" of an event, the switch "guests register in this role"
 * of a role and the link of a guest's registration to the inviting one are dropped; their data is discarded. Every step
 * only runs when the table or column is still there (installations of any older version, fresh installations).
 */
return new class extends Migration
{
    /**
     * Not in one transaction: on SQLite, dropping the foreign key of guest_of_id rebuilds "participations", and the checks of
     * the foreign keys can only be switched off for that outside a transaction (as in merge_logins_into_people). MySQL and
     * MariaDB commit every change of the schema anyway.
     */
    public $withinTransaction = false;

    public function up(): void
    {
        Schema::dropIfExists('guest_invitations');
        if (Schema::hasTable('participations') && Schema::hasColumn('participations', 'guest_of_id')) {
            Schema::table('participations', fn (Blueprint $table) => $table->dropConstrainedForeignId('guest_of_id'));
        }
        if (Schema::hasTable('events') && Schema::hasColumn('events', 'max_guests')) {
            Schema::table('events', fn (Blueprint $table) => $table->dropColumn('max_guests'));
        }
        if (Schema::hasTable('event_roles') && Schema::hasColumn('event_roles', 'for_guests')) {
            Schema::table('event_roles', fn (Blueprint $table) => $table->dropColumn('for_guests'));
        }
    }
};
