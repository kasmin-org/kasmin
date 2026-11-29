<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Roles through groups (0.34, V17): a role given to a group by hand counts for everybody who is a member of the group
 * today, optionally only for one event (as an assignment to a person). The role administrator is never given to a group.
 * Upgrade-only.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('group_role_assignments')) {
            return;
        }
        Schema::create('group_role_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            // Deleting the event must never turn the assignment into one for all events.
            $table->foreignId('event_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->index(['group_id', 'role_id']);
        });
    }
};
