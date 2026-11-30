<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The personal calendar feed (V14, 0.35): a secret link per person to subscribe to its own registrations, those of its
 * children, and the events it organises or leads. Only the hash of the link is stored; the person sees the link once
 * when making it, can make a new one (the old one stops working) or revoke it; administrators revoke it too, and the
 * emergency lock and anonymising end it. Upgrade-only.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('calendar_links')) {
            return;
        }
        Schema::create('calendar_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->unique()->constrained('people')->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->string('prefix', 12);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });
    }
};
