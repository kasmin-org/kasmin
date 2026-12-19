<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The database of Kasmin (0.66): the tables every other part builds on – the settings, the log, the sessions, the cache.
 *
 * These files create the whole database of a new installation; the versions up to 0.65 built it with 154 migrations, and a
 * database of such a version cannot be upgraded (SchemaGuard). A released file is never edited: later changes get migrations
 * of their own. On MariaDB and MySQL every table is created with one statement (App\Support\Schema\TableBlueprint).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('system_meta', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->text('value')->nullable();
            $table->datetimes();
        });

        Schema::create('cache', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->mediumText('value');
            $table->bigInteger('expiration')->index();
        });

        Schema::create('cache_locks', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->string('owner');
            $table->bigInteger('expiration')->index();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });

        Schema::create('jobs', function (Blueprint $table) {
            $table->id();
            $table->string('queue')->index();
            $table->longText('payload');
            $table->unsignedSmallInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });

        Schema::create('job_batches', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('name');
            $table->integer('total_jobs');
            $table->integer('pending_jobs');
            $table->integer('failed_jobs');
            $table->longText('failed_job_ids');
            $table->mediumText('options')->nullable();
            $table->integer('cancelled_at')->nullable();
            $table->integer('created_at');
            $table->integer('finished_at')->nullable();
        });

        Schema::create('failed_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('uuid')->unique();
            $table->string('connection');
            $table->string('queue');
            $table->longText('payload');
            $table->longText('exception');
            $table->dateTime('failed_at')->useCurrent();
            $table->index(['connection', 'queue', 'failed_at']);
        });

        Schema::create('update_history', function (Blueprint $table) {
            $table->id();
            $table->string('from_version', 40)->nullable(); // null: unknown (the database had no version yet)
            $table->string('to_version', 40);
            $table->string('kind', 16); // automatic, self_update, manual
            $table->string('status', 16); // done, failed
            $table->json('report')->nullable(); // the lines of the report, in the language of the installation
            $table->dateTime('started_at')->nullable();
            $table->dateTime('finished_at')->index();
        });

        Schema::create('audit_events', function (Blueprint $table) {
            $table->id();
            $table->dateTime('occurred_at')->useCurrent();
            $table->string('actor_type', 16); // user, system, automation, api
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('action', 64)->index();
            $table->string('category', 20)->default('system');
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('changes')->nullable();
            $table->json('meta')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->string('request_id', 36)->nullable();
            $table->index(['actor_type', 'actor_id']);
            $table->index(['category', 'id']);
            $table->index(['subject_type', 'subject_id']);
        });

        Schema::create('external_ids', function (Blueprint $table) {
            $table->id();
            $table->string('source', 64);
            $table->string('source_id', 191);
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->datetimes();
            $table->index(['model_type', 'model_id']);
            $table->unique(['source', 'source_id', 'model_type']);
        });
    }
};
