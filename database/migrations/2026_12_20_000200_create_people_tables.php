<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * People: their data, legal guardians, emergency contacts, consents and the own fields of the organisation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('people', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('first_name');
            $table->string('last_name');
            $table->date('birth_date')->nullable();
            $table->string('gender', 32)->nullable();
            $table->string('locale', 5)->default('de');
            $table->dateTime('anonymised_at')->nullable();
            $table->text('payout_iban')->nullable(); // encrypted; for refunds of expenses (E1d.3)
            $table->string('street', 200)->nullable();
            $table->string('postal_code', 16)->nullable();
            $table->string('city', 120)->nullable();
            $table->string('country', 2)->nullable();
            $table->string('remember_token', 100)->nullable();
            $table->text('two_factor_secret')->nullable();
            $table->dateTime('two_factor_confirmed_at')->nullable();
            $table->dateTime('last_login_at')->nullable();
            $table->dateTime('login_locked_at')->nullable();
            $table->string('login_locked_reason', 500)->nullable();
            $table->foreignId('login_locked_by_id')->nullable()->constrained('people')->nullOnDelete();
            $table->dateTime('early_login_allowed_at')->nullable();
            $table->foreignId('early_login_allowed_by_id')->nullable()->constrained('people')->nullOnDelete();
            $table->dateTime('logins_valid_from')->nullable();
            $table->boolean('postal_mail')->default(false);
            $table->text('notes')->nullable();
            $table->datetimes();
            $table->index(['last_name', 'first_name']);
        });

        Schema::create('contact_points', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained()->cascadeOnDelete();
            $table->string('type', 16); // email, phone
            $table->string('value');
            $table->dateTime('verified_at')->nullable();
            $table->dateTime('bounced_at')->nullable()->index();
            $table->string('bounce_reason', 500)->nullable();
            $table->datetimes();
            $table->unique(['person_id', 'type']);
            $table->index(['type', 'value']);
        });

        Schema::create('guardianships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('guardian_id')->constrained('people')->cascadeOnDelete();
            $table->foreignId('child_id')->constrained('people')->cascadeOnDelete();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->datetimes();
            $table->unique(['guardian_id', 'child_id']);
        });

        Schema::create('emergency_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained()->cascadeOnDelete(); // who entered them; they apply to the person and its children
            $table->string('name', 120);
            $table->string('relation', 60)->nullable();
            $table->string('phone', 40);
            $table->string('note', 250)->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->string('email', 254)->nullable();
            $table->foreignId('from_person_id')->nullable()->constrained('people')->nullOnDelete();
            $table->datetimes();
        });

        Schema::create('consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 32); // newsletter, optout_group, optout_event_series, deletion_request
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->boolean('granted');
            $table->string('source', 64)->nullable(); // form, mail_link, portal, admin
            $table->string('text_version')->nullable();
            $table->text('text')->nullable();
            $table->datetimes();
            $table->index(['person_id', 'kind']);
        });

        Schema::create('duplicate_dismissals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('first_id')->constrained('people')->cascadeOnDelete();
            $table->foreignId('second_id')->constrained('people')->cascadeOnDelete();
            $table->datetimes();
            $table->unique(['first_id', 'second_id']);
        });

        Schema::create('archived_invoices', function (Blueprint $table) {
            $table->id();
            $table->string('number', 60)->unique();
            $table->date('issued_on')->nullable();
            $table->string('payer_name', 200)->nullable();
            $table->foreignId('person_id')->nullable()->constrained()->nullOnDelete();
            $table->bigInteger('total_cents')->default(0);
            $table->string('currency', 3)->default('EUR');
            $table->string('status', 16)->default('paid'); // paid, open, cancelled
            $table->date('paid_on')->nullable();
            $table->string('note', 250)->nullable();
            $table->string('pdf_path')->nullable();
            $table->datetimes();
        });

        Schema::create('person_field_sections', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->unsignedInteger('sort')->default(0);
            $table->datetimes();
        });

        Schema::create('person_fields', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique(); // internal (B8): placeholders of mails, never shown
            $table->string('name', 150);
            $table->string('type', 16); // text, number, date, choice, choices, auto_number
            $table->json('choices')->nullable();
            $table->string('help')->nullable();
            $table->boolean('required')->default(false);
            $table->boolean('is_unique')->default(false);
            $table->boolean('active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->string('view_area', 32)->default('people');
            $table->string('edit_area', 32)->default('people');
            $table->unsignedSmallInteger('reminder_days')->nullable(); // date fields: remind N days before
            $table->string('number_format', 64)->nullable(); // auto_number, e.g. M-{number:4}
            $table->unsignedBigInteger('next_number')->default(1);
            $table->json('numbers_pending')->nullable();
            $table->string('auto_assign', 16)->nullable(); // auto_number: new, members, manual
            $table->string('portal', 16)->default('hidden');
            $table->string('applies_to', 8)->default('all');
            $table->foreignId('section_id')->nullable()->constrained('person_field_sections')->nullOnDelete();
            $table->datetimes();
        });

        Schema::create('person_field_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained()->cascadeOnDelete();
            $table->foreignId('person_field_id')->constrained()->cascadeOnDelete();
            $table->string('text_value')->nullable();
            $table->decimal('number_value', 18, 4)->nullable();
            $table->date('date_value')->nullable();
            $table->string('unique_value')->nullable();
            $table->date('reminded_for')->nullable();
            $table->datetimes();
            $table->index(['person_field_id', 'date_value']);
            $table->index(['person_field_id', 'number_value']);
            $table->index(['person_field_id', 'text_value']);
            $table->unique(['person_field_id', 'unique_value']);
            $table->index(['person_id', 'person_field_id']);
        });
    }
};
