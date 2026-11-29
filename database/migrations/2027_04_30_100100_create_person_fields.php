<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Own fields for people (V8, 0.34): text, number, date, a choice of one or several, and an automatic number (member
 * number). Unencrypted on purpose – they are filtered, listed, exported and put into mails; confidential data belong
 * into forms such as the safety sheet. One row per value; a field with several choices has one row per chosen
 * option. "unique_value" holds the value of a unique field (lower case), so the database itself refuses a number given
 * twice, also by two requests at the same moment. "reminded_for" is the date a reminder before expiry was sent for.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('person_fields')) {
            Schema::create('person_fields', function (Blueprint $table) {
                $table->id();
                $table->string('key', 64)->unique(); // internal (B8): placeholders of mails, never shown
                $table->string('name', 150);
                $table->string('type', 16); // text, number, date, choice, choices, auto_number
                $table->json('choices')->nullable();
                $table->string('help', 255)->nullable();
                $table->boolean('required')->default(false);
                $table->boolean('is_unique')->default(false);
                $table->boolean('active')->default(true);
                $table->unsignedInteger('sort')->default(0);
                $table->string('view_area', 32)->default('people');
                $table->string('edit_area', 32)->default('people');
                $table->unsignedSmallInteger('reminder_days')->nullable(); // date fields: remind N days before
                $table->string('number_format', 64)->nullable(); // auto_number, e.g. M-{number:4}
                $table->unsignedBigInteger('next_number')->default(1);
                $table->string('auto_assign', 16)->nullable(); // auto_number: new, members, manual
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('person_field_values')) {
            Schema::create('person_field_values', function (Blueprint $table) {
                $table->id();
                $table->foreignId('person_id')->constrained('people')->cascadeOnDelete();
                $table->foreignId('person_field_id')->constrained('person_fields')->cascadeOnDelete();
                $table->string('text_value', 255)->nullable();
                $table->decimal('number_value', 18, 4)->nullable();
                $table->date('date_value')->nullable();
                $table->string('unique_value', 255)->nullable();
                $table->date('reminded_for')->nullable();
                $table->timestamps();
                $table->index(['person_id', 'person_field_id']);
                $table->index(['person_field_id', 'text_value']);
                $table->index(['person_field_id', 'number_value']);
                $table->index(['person_field_id', 'date_value']);
                $table->unique(['person_field_id', 'unique_value']);
            });
        }
    }
};
