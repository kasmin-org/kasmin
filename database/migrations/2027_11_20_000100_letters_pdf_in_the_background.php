<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * 0.46, letters PDF in the background (B10): a PDF of more than 40 letters (or their address labels) is made in blocks by
 * the page, the API or the cron job and joined into one file at the end (print_jobs). The selection is kept as the ids of
 * the letters (no addresses, no texts); the parts and the finished file lie in the private storage and are deleted after a
 * day. running_key is the selection of a running job: unique, so that a double click or a second person gets the running
 * job instead of a second one. A notification can be for one person only (person_id, read_at): "your PDF is ready".
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('print_jobs')) {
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
                $table->timestamp('finished_at')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->timestamps();
            });
        }
        if (Schema::hasTable('notification_events') && ! Schema::hasColumn('notification_events', 'person_id')) {
            Schema::table('notification_events', function (Blueprint $table) {
                $table->foreignId('person_id')->nullable()->constrained('people')->cascadeOnDelete();
                $table->timestamp('read_at')->nullable();
            });
        }
    }
};
