<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Answers to forms and the public forms; memberships.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('form_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('form_id')->constrained()->cascadeOnDelete();
            $table->foreignId('person_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('form_version');
            $table->longText('values'); // encrypted JSON
            $table->json('changed_keys')->nullable(); // fields changed compared with the previous version
            $table->dateTime('confirmed_at')->nullable();
            $table->foreignId('confirmed_by_id')->nullable()->constrained('people')->nullOnDelete();
            $table->datetimes();
            $table->index(['form_id', 'person_id', 'id']);
        });

        Schema::create('registration_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('form_id')->constrained()->cascadeOnDelete();
            $table->foreignId('participation_id')->constrained()->cascadeOnDelete(); // per participant
            $table->unsignedInteger('form_version');
            $table->json('values'); // not confidential
            $table->longText('confidential')->nullable(); // encrypted
            $table->json('consents')->nullable(); // text of the consents as it was shown
            $table->foreignId('answered_by_id')->nullable()->constrained('people')->nullOnDelete();
            $table->datetimes();
            $table->index(['event_id', 'form_id']);
            $table->unique(['participation_id', 'form_id']);
        });

        Schema::create('public_forms', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 64)->unique();
            $table->string('kind', 16); // event, application, newsletter, signup
            $table->string('title', 150);
            $table->text('intro')->nullable();
            $table->foreignId('event_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('role_key', 32)->nullable();
            $table->foreignId('form_id')->nullable()->constrained()->nullOnDelete(); // questions of an application
            $table->foreignId('group_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('membership_type_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('needs_approval')->default(true);
            $table->dateTime('opens_at')->nullable();
            $table->dateTime('closes_at')->nullable();
            $table->boolean('active')->default(false);
            $table->boolean('ask_newsletter')->default(false);
            $table->json('old_slugs')->nullable();
            $table->boolean('on_start_page')->default(false);
            $table->string('ask_address', 10)->default('no');
            $table->unsignedTinyInteger('min_age')->default(18);
            $table->datetimes();
        });

        Schema::create('public_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('public_form_id')->constrained()->cascadeOnDelete();
            $table->foreignId('person_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('participation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->string('status', 16)->default('unconfirmed'); // unconfirmed, pending, done, declined, failed
            $table->longText('data')->nullable(); // encrypted; removed once it is decided
            $table->string('note')->nullable();
            $table->dateTime('expires_at');
            $table->dateTime('confirmed_at')->nullable();
            $table->foreignId('decided_by_id')->nullable()->constrained('people')->nullOnDelete();
            $table->datetimes();
        });

        Schema::create('memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained()->cascadeOnDelete();
            $table->foreignId('membership_type_id')->constrained()->restrictOnDelete();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->unsignedInteger('joining_fee_cents')->default(0);
            $table->unsignedTinyInteger('joining_fee_installments')->default(1);
            $table->foreignId('participation_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('fee_paid_until')->nullable(); // the last year paid in the system used before: the fee runs skip it
            $table->datetimes();
        });
    }
};
