<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * 02b (c), login duration of the portal: a remembered device stays logged in for 30 days from its last use instead of
 * Laravel's 400 days. Every device has its own row (App\Support\Auth\RememberedDevices): its secret is renewed at most once
 * a day when it is used, so the list "Where you are logged in" shows until when each device stays logged in, and logging
 * out on one device leaves the others alone. Only the SHA-256 hash of the secret is stored. Cookies of older versions (one
 * remember token per person) are taken over at their next use (PersonGuard).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('remembered_devices') || ! Schema::hasTable('people')) {
            return;
        }
        Schema::create('remembered_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained('people')->cascadeOnDelete();
            $table->string('token_hash', 64);
            // The secret before the last renewal, accepted for two minutes: requests that were already on their way.
            $table->string('previous_hash', 64)->nullable();
            $table->string('session_id', 128)->nullable();
            $table->string('device', 100)->nullable(); // browser and system only (AuditRetention::shortAgent)
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('renewed_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
            $table->index(['person_id', 'expires_at']);
        });
    }
};
