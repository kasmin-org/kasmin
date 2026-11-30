<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Membership for the duration of an event (0.35, V3/P2). A membership type is valid for a calendar year (as before) or for
 * the duration of an event (validity "event", with the text of the consent people give when they register); a role of an
 * event makes whoever is no member at its start a member of such a type (event_roles.event_membership_type_id); per event the
 * fee is part of the price or extra (events.membership_fee). The membership remembers the registration it belongs to
 * (memberships.participation_id), and the registration the consent: when, by whom and the text as it was shown. Upgrade-only.
 */
return new class extends Migration
{
    public function up(): void
    {
        $add = function (string $table, string $column, Closure $definition): void {
            if (Schema::hasTable($table) && ! Schema::hasColumn($table, $column)) {
                Schema::table($table, fn (Blueprint $t) => $definition($t));
            }
        };
        $add('membership_types', 'validity', fn (Blueprint $t) => $t->string('validity', 8)->default('year')); // year, event
        $add('membership_types', 'consent_text', fn (Blueprint $t) => $t->text('consent_text')->nullable()); // null = the standard text
        $add('event_roles', 'event_membership_type_id', fn (Blueprint $t) => $t->foreignId('event_membership_type_id')->nullable()->constrained('membership_types')->nullOnDelete());
        $add('events', 'membership_fee', fn (Blueprint $t) => $t->string('membership_fee', 10)->default('included')); // included, extra
        $add('memberships', 'participation_id', fn (Blueprint $t) => $t->foreignId('participation_id')->nullable()->constrained('participations')->cascadeOnDelete());
        $add('participations', 'membership_consent_at', fn (Blueprint $t) => $t->timestamp('membership_consent_at')->nullable());
        $add('participations', 'membership_consent_text', fn (Blueprint $t) => $t->text('membership_consent_text')->nullable());
        $add('participations', 'membership_consent_by_id', fn (Blueprint $t) => $t->foreignId('membership_consent_by_id')->nullable()->constrained('people')->nullOnDelete());
    }
};
