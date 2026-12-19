<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Logging in: a person is the login – links and codes by mail, remembered devices, a changed address; tokens of the API,
 * notifications for the team and saved views of lists.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('login_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->string('code_hash', 64)->nullable();
            $table->string('purpose', 32); // login, mail_link
            $table->string('scope', 16)->default('full'); // full, limited
            $table->string('sent_to', 254)->nullable();
            $table->dateTime('expires_at');
            $table->dateTime('used_at')->nullable();
            $table->unsignedSmallInteger('failed_attempts')->default(0);
            $table->string('created_ip', 45)->nullable();
            $table->unsignedBigInteger('event_id')->nullable()->index();
            $table->string('browser_hash', 64)->nullable();
            $table->datetimes();
            $table->index(['person_id', 'expires_at']);
        });

        Schema::create('remembered_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64);
            $table->string('previous_hash', 64)->nullable();
            $table->string('session_id', 128)->nullable();
            $table->string('device', 100)->nullable(); // browser and system only (AuditRetention::shortAgent)
            $table->string('ip_address', 45)->nullable();
            $table->dateTime('renewed_at')->nullable();
            $table->dateTime('last_used_at')->nullable();
            $table->dateTime('expires_at')->nullable()->index();
            $table->datetimes();
            $table->index(['person_id', 'expires_at']);
        });

        Schema::create('email_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_point_id')->nullable()->constrained()->cascadeOnDelete(); // null = additional address
            $table->string('token_hash', 64)->unique();
            $table->text('email'); // encrypted
            $table->dateTime('expires_at');
            $table->datetimes();
        });

        Schema::create('sign_ups', function (Blueprint $table) {
            $table->id();
            $table->string('token_hash', 64)->unique();
            $table->longText('data'); // encrypted
            $table->dateTime('expires_at');
            $table->datetimes();
        });

        Schema::create('api_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('token_hash', 64)->unique();
            $table->string('prefix', 12); // first characters, to recognise a token in lists
            $table->json('scopes');
            $table->boolean('mcp')->default(false); // may be used by AI assistants via MCP
            $table->boolean('safety_data')->default(false);
            $table->boolean('hold_mails')->default(false); // what it would send waits for an approval (HeldMails)
            $table->dateTime('expires_at')->nullable();
            $table->dateTime('last_used_at')->nullable();
            $table->string('last_used_ip', 45)->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->datetimes();
        });

        Schema::create('api_idempotency_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('api_token_id')->constrained()->cascadeOnDelete();
            $table->string('key_hash', 64);
            $table->string('request_hash', 64);
            $table->unsignedSmallInteger('status')->nullable(); // null = still running
            $table->longText('body')->nullable(); // encrypted
            $table->datetimes();
            $table->unique(['api_token_id', 'key_hash']);
        });

        Schema::create('system_notifications', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique(); // e.g. php_lowest:8.3, kasmin_update:0.6.0, cron_missing
            $table->string('level', 16); // info, warning, danger
            $table->json('title');
            $table->json('message');
            $table->string('url')->nullable();
            $table->string('action', 64)->nullable();
            $table->string('second_url')->nullable();
            $table->string('second_action', 64)->nullable();
            $table->dateTime('resolved_at')->nullable();
            $table->datetimes();
        });

        Schema::create('system_notification_person', function (Blueprint $table) {
            $table->id();
            $table->foreignId('system_notification_id')->constrained()->cascadeOnDelete();
            $table->foreignId('person_id')->constrained()->cascadeOnDelete();
            $table->dateTime('mailed_at')->nullable();
            $table->dateTime('dismissed_at')->nullable();
            $table->unique(['system_notification_id', 'person_id']);
        });

        Schema::create('notification_events', function (Blueprint $table) {
            $table->id();
            $table->string('topic', 48)->index();
            $table->text('summary');
            $table->string('url')->nullable();
            $table->dateTime('created_at')->useCurrent()->index();
            $table->string('area', 32)->nullable();
            $table->foreignId('person_id')->nullable()->constrained()->cascadeOnDelete();
            $table->dateTime('read_at')->nullable();
            $table->string('ref', 80)->nullable()->index();
        });

        Schema::create('notification_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained()->cascadeOnDelete();
            $table->string('topic', 48);
            $table->string('frequency', 16)->default('daily'); // immediate, daily, weekly, off
            $table->dateTime('last_sent_at')->nullable();
            $table->datetimes();
            $table->unique(['person_id', 'topic']);
        });

        Schema::create('saved_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained()->cascadeOnDelete();
            $table->string('page', 64);
            $table->string('name', 80);
            $table->boolean('shared')->default(false);
            $table->json('state');
            $table->datetimes();
            $table->index(['page', 'person_id']);
        });

        Schema::create('calendar_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->string('prefix', 12);
            $table->dateTime('last_used_at')->nullable();
            $table->datetimes();
        });
    }
};
