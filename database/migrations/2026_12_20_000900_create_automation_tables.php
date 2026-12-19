<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Automations with their runs and approvals, webhooks, imports and documents made in the background.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('automations', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique();
            $table->string('name', 200);
            $table->text('description')->nullable();
            $table->string('action', 32); // built-in action, see App\Support\Automations\Engine::ACTIONS
            $table->json('config')->nullable(); // parameters of the action (template, days, statuses …)
            $table->string('trigger', 32); // manual, daily, before_event, after_event, on:<event>
            $table->json('trigger_config')->nullable(); // time, days
            $table->string('mode', 12)->default('confirm'); // automatic, confirm, manual (AT02)
            $table->json('approver_roles')->nullable(); // default: board, administrator
            $table->unsignedInteger('max_items')->default(200); // above this, even automatic runs need approval (AT10)
            $table->boolean('active')->default(false);
            $table->boolean('is_standard')->default(false);
            $table->dateTime('last_run_at')->nullable();
            $table->unsignedTinyInteger('approvals_needed')->default(1);
            $table->datetimes();
        });

        Schema::create('automation_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('automation_id')->constrained()->cascadeOnDelete();
            $table->string('dedupe_key', 120)->nullable();
            $table->string('status', 20); // pending_approval, approved, denied, expired, done, failed
            $table->string('trigger', 64);
            $table->foreignId('event_id')->nullable()->constrained()->nullOnDelete();
            $table->json('plan'); // items: key, label, details
            $table->json('excluded')->nullable();
            $table->json('result')->nullable();
            $table->text('error')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->dateTime('reminded_at')->nullable();
            $table->foreignId('decided_by_id')->nullable()->constrained('people')->nullOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->string('comment', 500)->nullable();
            $table->dateTime('executed_at')->nullable();
            $table->json('context')->nullable(); // person and registration that started the run
            $table->datetimes();
            $table->unique(['automation_id', 'dedupe_key']);
            $table->index(['status', 'expires_at']);
        });

        Schema::create('automation_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('automation_id')->constrained()->cascadeOnDelete();
            $table->string('subject', 120); // e.g. "event:12:household:5"
            $table->unsignedInteger('count')->default(0);
            $table->dateTime('last_at')->nullable();
            $table->datetimes();
            $table->unique(['automation_id', 'subject']);
        });

        Schema::create('automation_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('automation_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('person_id')->constrained()->cascadeOnDelete();
            $table->json('excluded')->nullable();
            $table->datetimes();
            $table->unique(['automation_run_id', 'person_id']);
        });

        Schema::create('automation_approval_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('automation_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('person_id')->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->dateTime('expires_at');
            $table->dateTime('used_at')->nullable();
            $table->datetimes();
        });

        Schema::create('webhooks', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('url', 500);
            $table->json('events');
            $table->text('secret'); // encrypted
            $table->boolean('active')->default(true);
            $table->datetimes();
        });

        Schema::create('webhook_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('webhook_id')->constrained()->cascadeOnDelete();
            $table->uuid('uuid')->unique();
            $table->string('event', 64);
            $table->json('payload');
            $table->string('status', 12)->default('pending'); // pending, sent, failed
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedSmallInteger('response_code')->nullable();
            $table->string('error', 500)->nullable();
            $table->dateTime('next_attempt_at')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->datetimes();
            $table->index(['status', 'next_attempt_at']);
        });

        Schema::create('import_batches', function (Blueprint $table) {
            $table->id();
            $table->string('source', 64); // e.g. csv, webling, api
            $table->string('kind', 32); // people, participations
            $table->string('status', 16); // imported, rolled_back
            $table->json('stats')->nullable();
            $table->longText('pending')->nullable();
            $table->foreignId('created_by_id')->nullable()->constrained('people')->nullOnDelete();
            $table->unsignedBigInteger('api_token_id')->nullable();
            $table->dateTime('rolled_back_at')->nullable();
            $table->datetimes();
        });

        Schema::create('import_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_batch_id')->constrained('import_batches')->cascadeOnDelete();
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->string('action', 10); // created, updated
            $table->json('before')->nullable();
            $table->index(['model_type', 'model_id']);
        });

        Schema::create('print_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 10); // letters, labels
            $table->string('status', 10)->index(); // running, done, failed, expired
            $table->string('running_key', 64)->nullable()->unique();
            $table->json('mail_ids');
            $table->json('options')->nullable();
            $table->json('stats')->nullable();
            $table->unsignedInteger('blocks')->default(1);
            $table->unsignedInteger('done')->default(0);
            $table->string('file', 120)->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->string('error', 500)->nullable();
            $table->string('channel', 8)->default('page'); // page, api, mcp, cli: whose rights the blocks use
            $table->foreignId('created_by_id')->nullable()->constrained('people')->nullOnDelete();
            $table->unsignedBigInteger('api_token_id')->nullable();
            $table->json('watchers')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->foreignId('event_id')->nullable()->constrained()->cascadeOnDelete();
            $table->json('person_ids')->nullable();
            $table->datetimes();
        });
    }
};
