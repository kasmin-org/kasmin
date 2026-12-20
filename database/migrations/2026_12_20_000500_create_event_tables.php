<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Events: series and recurrences, roles with places, ages and prices, instalments, registrations, divisions into units
 * and documents; membership types, roles and groups, which events refer to, and forms with their fields. The choices of the fields of
 * forms and people, and the values of people, which refer to them. The own lists of events with their columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Events and their recurrences refer to each other.
        Schema::withoutForeignKeyConstraints(function () {
            Schema::create('membership_types', function (Blueprint $table) {
                $table->id();
                $table->string('key')->unique();
                $table->string('name', 150);
                $table->boolean('pays_fee')->default(false);
                $table->unsignedInteger('sort')->default(0);
                $table->unsignedInteger('fee_cents')->default(0);
                $table->unsignedBigInteger('revenue_account_id')->nullable()->index();
                $table->unsignedBigInteger('cost_center_id')->nullable()->index();
                $table->unsignedInteger('joining_fee_cents')->default(0);
                $table->unsignedTinyInteger('joining_fee_installments')->default(1);
                $table->string('first_year', 10)->default('full');
                $table->string('first_year_from', 5)->default('07-01');
                $table->unsignedTinyInteger('first_year_percent')->default(50);
                $table->text('consent_text')->nullable();
                $table->string('fee_interval', 16)->default('year');
                $table->string('fee_run', 16)->default('manual');
                $table->unsignedSmallInteger('fee_run_days')->default(0);
                $table->unsignedSmallInteger('fee_due_days')->nullable();
                $table->unsignedSmallInteger('joining_fee_due_days')->nullable();
                $table->string('first_period', 16)->default('months');
                $table->boolean('fee_approval')->default(true);
                $table->unsignedSmallInteger('nonpayment_end_days')->nullable();
                $table->datetimes();
            });

            Schema::create('forms', function (Blueprint $table) {
                $table->id();
                $table->string('key')->unique(); // safety_sheet, general_information, …
                $table->string('name', 200);
                $table->text('description')->nullable();
                $table->unsignedInteger('version')->default(1);
                $table->unsignedTinyInteger('max_age')->nullable();
                $table->unsignedSmallInteger('confirm_every_days')->nullable(); // yearly confirmation: 365
                $table->boolean('family_emergency_contacts')->default(false); // show the family's emergency contacts on top
                $table->boolean('active')->default(true);
                $table->unsignedInteger('sort')->default(0);
                $table->string('kind', 16)->default('person');
                $table->string('applies_to', 16)->default('all');
                $table->boolean('health_data')->default(false);
                $table->boolean('send_reminders')->default(false);
                $table->boolean('track_missing')->default(false);
                $table->unsignedTinyInteger('min_age')->nullable();
                $table->foreignId('request_template_id')->nullable()->constrained('mail_templates')->nullOnDelete();
                $table->foreignId('confirm_template_id')->nullable()->constrained('mail_templates')->nullOnDelete();
                $table->foreignId('reminder_template_id')->nullable()->constrained('mail_templates')->nullOnDelete();
                $table->foreignId('thanks_template_id')->nullable()->constrained('mail_templates')->nullOnDelete();
                $table->datetimes();
            });

            Schema::create('form_fields', function (Blueprint $table) {
                $table->id();
                $table->foreignId('form_id')->constrained()->cascadeOnDelete();
                $table->string('key');
                $table->string('type', 24);
                $table->string('label', 500);
                $table->text('help')->nullable(); // tooltip / description
                $table->longText('options')->nullable(); // multiline, multiple, limits, columns … (JSON, the order of the columns stays)
                $table->boolean('required')->default(false);
                $table->string('sensitivity', 16)->default('normal'); // normal, health, identity
                $table->boolean('carry_over')->default(true);
                $table->unsignedInteger('sort')->default(0);
                $table->string('scope', 16)->default('participant');
                $table->datetimes();
                $table->unique(['form_id', 'key']);
            });

            Schema::create('field_choices', function (Blueprint $table) {
                $table->id(); // answers and values hold it
                $table->foreignId('form_field_id')->nullable()->constrained()->cascadeOnDelete(); // exactly one of the two fields
                $table->foreignId('person_field_id')->nullable()->constrained()->cascadeOnDelete();
                $table->string('label', 200);
                $table->boolean('with_text')->default(false); // asks for a text as well: "Yes, namely:"
                $table->boolean('means_none')->default(false); // answered, but nothing to report: "None"
                $table->boolean('active')->default(true); // false: no longer offered, kept for the answers there are
                $table->unsignedInteger('sort')->default(0);
                $table->datetimes();
            });

            Schema::create('person_field_values', function (Blueprint $table) {
                $table->id();
                $table->foreignId('person_id')->constrained()->cascadeOnDelete();
                $table->foreignId('person_field_id')->constrained()->cascadeOnDelete();
                $table->foreignId('choice_id')->nullable()->constrained('field_choices')->cascadeOnDelete(); // one row per choice
                $table->string('text_value', 2000)->nullable(); // of a choice: only the text it asks for
                $table->decimal('number_value', 18, 4)->nullable();
                $table->date('date_value')->nullable();
                $table->string('unique_value')->nullable();
                $table->date('reminded_for')->nullable();
                $table->datetimes();
                $table->index(['person_field_id', 'date_value']);
                $table->index(['person_field_id', 'number_value']);
                $table->index(['person_field_id', 'choice_id']);
                $table->unique(['person_field_id', 'unique_value']);
                $table->index(['person_id', 'person_field_id']);
            });

            Schema::create('own_lists', function (Blueprint $table) {
                $table->id();
                $table->string('name', 100)->unique();
                $table->string('kind', 16)->default('all'); // who is on it: all, participant, team
                $table->boolean('only_filled')->default(false); // only people with something to report
                $table->boolean('confidential')->default(false); // ticked; with a confidential column it is confidential in any case
                $table->datetimes();
            });

            Schema::create('own_list_columns', function (Blueprint $table) {
                $table->id();
                $table->foreignId('own_list_id')->constrained()->cascadeOnDelete();
                $table->string('field', 32)->nullable(); // exactly one of the three: first_name, phone, role …
                $table->foreignId('person_field_id')->nullable()->constrained()->cascadeOnDelete();
                $table->foreignId('form_field_id')->nullable()->constrained()->cascadeOnDelete();
                $table->unsignedInteger('sort')->default(0);
                $table->datetimes();
            });

            Schema::create('event_series', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->unsignedBigInteger('cost_center_id')->nullable()->index();
                $table->datetimes();
            });

            Schema::create('event_recurrences', function (Blueprint $table) {
                $table->id();
                $table->string('frequency', 8); // daily, weekly, monthly
                $table->unsignedTinyInteger('every')->default(1); // every n days, weeks or months (the interval)
                $table->json('weekdays')->nullable(); // weekly: ISO days 1 (Monday) … 7 (Sunday)
                $table->string('monthly_by', 8)->nullable(); // monthly: day, weekday
                $table->unsignedTinyInteger('month_day')->nullable(); // monthly by day: 1 … 31
                $table->tinyInteger('week_of_month')->nullable(); // monthly by weekday: 1 … 4, -1 = last
                $table->unsignedTinyInteger('weekday')->nullable(); // monthly by weekday: ISO day
                $table->date('starts_on'); // first day the rule counts from
                $table->date('ends_on')->nullable(); // until this day, or
                $table->unsignedSmallInteger('times')->nullable(); // this number of dates (with the first one)
                $table->foreignId('source_event_id')->nullable()->constrained('events')->nullOnDelete();
                $table->foreignId('created_by_id')->nullable()->constrained('people')->nullOnDelete();
                $table->datetimes();
            });

            Schema::create('events', function (Blueprint $table) {
                $table->id();
                $table->ulid('public_id')->unique();
                $table->foreignId('event_series_id')->nullable()->constrained('event_series')->nullOnDelete();
                $table->string('title');
                $table->dateTime('starts_at');
                $table->dateTime('ends_at');
                $table->string('location')->nullable();
                $table->text('description')->nullable();
                $table->string('status', 16)->default('draft'); // draft, announced, open, closed, running, finished, archived
                $table->boolean('registration_binding')->default(true); // false: registrations are requests to be confirmed
                $table->date('age_reference_date')->nullable(); // null = event start
                $table->string('sibling_mode', 12)->default('none'); // none, staggered, all (SD01–SD03)
                $table->unsignedInteger('sibling_amount_cents')->default(0);
                $table->unsignedTinyInteger('sibling_cap_position')->nullable(); // staggered: discount stops growing here
                $table->unsignedTinyInteger('sibling_min_children')->default(2); // mode "all"
                $table->json('reminder_days_before')->nullable(); // default [3] (DU01)
                $table->unsignedInteger('cancellation_fee_cents')->default(0);
                $table->text('cancellation_text')->nullable(); // shown before cancelling (PA03)
                $table->date('answers_until')->nullable();
                $table->boolean('is_template')->default(false)->index();
                $table->dateTime('announce_at')->nullable();
                $table->dateTime('registration_opens_at')->nullable();
                $table->dateTime('registration_closes_at')->nullable();
                $table->dateTime('status_checked_at')->nullable(); // dates before this were already applied
                $table->string('address')->nullable();
                $table->string('map_url', 500)->nullable();
                $table->string('contact_name')->nullable();
                $table->string('contact_email')->nullable();
                $table->string('contact_phone', 40)->nullable();
                $table->string('image_path')->nullable();
                $table->boolean('public_page')->default(false);
                $table->unsignedSmallInteger('forms_confirm_days')->nullable(); // confirmation not older than … days before the start
                $table->unsignedInteger('bus_seats')->nullable(); // null = no bus is booked
                $table->boolean('deferrals_held')->default(false);
                $table->string('membership_fee', 10)->default('included');
                $table->foreignId('organiser_id')->nullable()->constrained('people')->nullOnDelete();
                $table->foreignId('recurrence_id')->nullable()->constrained('event_recurrences')->nullOnDelete();
                $table->date('recurrence_date')->nullable();
                $table->datetimes();
                $table->index(['recurrence_id', 'recurrence_date']);
            });

            Schema::create('groups', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->foreignId('parent_id')->nullable()->constrained('groups')->nullOnDelete();
                $table->string('kind', 16)->default('manual'); // manual, dynamic, event
                $table->json('filter')->nullable();
                $table->text('description')->nullable();
                $table->foreignId('event_id')->nullable()->constrained()->nullOnDelete();
                $table->dateTime('updated_members_at')->nullable();
                $table->boolean('has_waitlist')->default(false);
                $table->unsignedInteger('capacity')->nullable();
                $table->datetimes();
            });

            Schema::create('group_memberships', function (Blueprint $table) {
                $table->id();
                $table->foreignId('group_id')->constrained()->cascadeOnDelete();
                $table->foreignId('person_id')->constrained()->cascadeOnDelete();
                $table->date('starts_on')->nullable();
                $table->date('ends_on')->nullable();
                $table->string('source', 64)->nullable(); // manual, bulk, import, public_form, payment, automation, waitlist, api, or the kind of the group (dynamic, event)
                $table->unsignedBigInteger('ended_id')->default(0);
                $table->datetimes();
                $table->unique(['group_id', 'person_id', 'ended_id']);
                $table->index(['group_id', 'person_id']);
            });

            Schema::create('group_waitlist_entries', function (Blueprint $table) {
                $table->id();
                $table->foreignId('group_id')->constrained()->cascadeOnDelete();
                $table->foreignId('person_id')->constrained()->cascadeOnDelete();
                $table->string('status', 16)->default('waiting'); // waiting, offered, joined, declined, removed
                $table->dateTime('listed_at')->useCurrent();
                $table->boolean('priority')->default(false); // comes first on the waitlist
                $table->string('waitlist_note', 250)->nullable(); // why, or another note of the team
                $table->dateTime('skipped_at')->nullable();
                $table->string('skip_reason', 250)->nullable();
                $table->dateTime('offer_expires_at')->nullable();
                $table->datetimes();
                $table->index(['group_id', 'status']);
            });

            Schema::create('person_field_groups', function (Blueprint $table) {
                $table->id();
                $table->foreignId('person_field_id')->constrained()->cascadeOnDelete();
                $table->foreignId('group_id')->constrained()->cascadeOnDelete();
                $table->unique(['person_field_id', 'group_id']);
            });

            Schema::create('form_groups', function (Blueprint $table) {
                $table->id();
                $table->foreignId('form_id')->constrained()->cascadeOnDelete();
                $table->foreignId('group_id')->constrained()->cascadeOnDelete();
                $table->unique(['form_id', 'group_id']);
            });

            Schema::create('event_roles', function (Blueprint $table) {
                $table->id();
                $table->foreignId('event_id')->constrained()->cascadeOnDelete();
                $table->string('role_key', 32); // child, junior_counsellor, staff, guest
                $table->unsignedInteger('capacity')->nullable(); // null = unlimited
                $table->unsignedInteger('reserve_places')->default(0);
                $table->boolean('waitlist_first')->default(false); // new registrations go to the waitlist, the team gives the places
                $table->unsignedTinyInteger('min_age')->nullable();
                $table->unsignedTinyInteger('max_age')->nullable();
                $table->string('registered_by', 16); // guardian, self, admin
                $table->unsignedInteger('price_cents')->default(0);
                $table->foreignId('registration_form_id')->nullable()->constrained('forms')->nullOnDelete();
                $table->string('name', 100);
                $table->string('kind', 16)->default('participant'); // participant, team
                $table->unsignedSmallInteger('sort')->default(0);
                $table->foreignId('event_membership_type_id')->nullable()->constrained('membership_types')->nullOnDelete();
                $table->unsignedInteger('event_membership_fee_cents')->default(0); // what a membership for the duration of the event costs in this role
                $table->unsignedInteger('member_discount_cents')->default(0);
                $table->unsignedTinyInteger('member_discount_percent')->default(0);
                $table->datetimes();
                $table->unique(['event_id', 'role_key']);
            });

            Schema::create('event_prices', function (Blueprint $table) {
                $table->id();
                $table->foreignId('event_id')->constrained()->cascadeOnDelete();
                $table->string('role_key', 32);
                $table->unsignedTinyInteger('min_age')->nullable();
                $table->unsignedTinyInteger('max_age')->nullable();
                $table->date('from_date')->nullable(); // date of the registration: early bird, late price
                $table->date('until_date')->nullable();
                $table->unsignedInteger('price_cents');
                $table->unsignedSmallInteger('sort')->default(0);
                $table->datetimes();
            });

            Schema::create('event_installments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('event_id')->constrained()->cascadeOnDelete();
                $table->string('key', 32);
                $table->string('label', 200);
                $table->string('kind', 8); // fixed, rest
                $table->unsignedInteger('amount_cents')->nullable(); // fixed amount per participant
                $table->date('due_date')->nullable();
                $table->unsignedSmallInteger('due_days')->nullable(); // days after issuing
                $table->boolean('refundable')->default(true);
                $table->boolean('discounts_apply')->default(true); // the discounts are taken off here (SD06); on, as in the form of an event
                $table->unsignedSmallInteger('sort')->default(0);
                $table->unsignedSmallInteger('refund_until_days')->nullable(); // refundable until n days before the start; null = always
                $table->foreignId('membership_type_id')->nullable()->constrained()->nullOnDelete(); // kind "member"
                $table->boolean('confirms_place')->default(false);
                $table->foreignId('paid_add_group_id')->nullable()->constrained('groups')->nullOnDelete();
                $table->foreignId('paid_remove_group_id')->nullable()->constrained('groups')->nullOnDelete();
                $table->unsignedBigInteger('revenue_account_id')->nullable()->index();
                $table->unsignedBigInteger('cost_center_id')->nullable()->index();
                $table->datetimes();
                $table->unique(['event_id', 'key']);
            });

            Schema::create('participations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('event_id')->constrained()->cascadeOnDelete();
                $table->foreignId('person_id')->constrained()->cascadeOnDelete();
                $table->string('role_key', 32);
                $table->string('status', 16); // requested, registered, confirmed, waitlist, offered, cancelled, declined, attended, no_show
                $table->dateTime('registered_at');
                $table->foreignId('registered_by_id')->nullable()->constrained('people')->nullOnDelete();
                $table->boolean('reserve_place')->default(false);
                $table->string('reserve_reason')->nullable();
                $table->dateTime('offer_expires_at')->nullable();
                $table->unsignedInteger('price_cents')->nullable(); // reduced or free place
                $table->string('price_reason')->nullable();
                $table->dateTime('cancelled_at')->nullable();
                $table->string('cancel_reason')->nullable();
                $table->string('offer_reason')->nullable(); // offered by an administrator (RR03)
                $table->unsignedInteger('notified_position')->nullable();
                $table->boolean('priority')->default(false); // comes first on the waitlist
                $table->string('waitlist_note', 250)->nullable(); // why, or another note of the team
                $table->dateTime('skipped_at')->nullable();
                $table->string('skip_reason', 250)->nullable();
                $table->boolean('bus')->default(true); // has a seat on the bus of the event, if one is booked
                $table->boolean('quiet')->default(false); // came along from another event without being told: not in the portal while the event is a draft
                $table->dateTime('membership_consent_at')->nullable();
                $table->text('membership_consent_text')->nullable();
                $table->foreignId('membership_consent_by_id')->nullable()->constrained('people')->nullOnDelete();
                $table->datetimes();
                $table->unique(['event_id', 'person_id', 'role_key']);
                $table->index(['event_id', 'role_key', 'status']);
            });

            Schema::create('event_divisions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('event_id')->constrained()->cascadeOnDelete();
                $table->string('name', 120);
                $table->string('kind', 16); // groups, rooms, duty
                $table->json('options')->nullable();
                $table->unsignedInteger('sort')->default(0);
                $table->datetimes();
            });

            Schema::create('event_units', function (Blueprint $table) {
                $table->id();
                $table->foreignId('event_division_id')->constrained()->cascadeOnDelete();
                $table->string('name', 120);
                $table->unsignedInteger('capacity')->nullable();
                $table->string('note', 250)->nullable();
                $table->unsignedInteger('sort')->default(0);
                $table->datetimes();
            });

            Schema::create('event_unit_members', function (Blueprint $table) {
                $table->id();
                $table->foreignId('event_division_id')->constrained()->cascadeOnDelete();
                $table->foreignId('event_unit_id')->constrained()->cascadeOnDelete();
                $table->foreignId('participation_id')->constrained()->cascadeOnDelete();
                $table->datetimes();
                $table->unique(['event_division_id', 'participation_id']);
            });

            Schema::create('event_documents', function (Blueprint $table) {
                $table->id();
                $table->foreignId('event_id')->constrained()->cascadeOnDelete();
                $table->string('title');
                $table->string('path');
                $table->string('visibility', 16)->default('participants'); // participants, public
                $table->unsignedSmallInteger('sort')->default(0);
                $table->datetimes();
            });

            Schema::create('roles', function (Blueprint $table) {
                $table->id();
                $table->string('key')->unique();
                $table->string('name', 80);
                $table->boolean('is_admin')->default(false); // may use the admin interface
                $table->boolean('requires_second_factor')->default(true);
                $table->json('permissions')->nullable();
                $table->string('scope', 8)->default('all'); // all, own
                $table->json('audit_categories')->nullable();
                $table->boolean('create_own_events')->default(false);
                $table->datetimes();
            });

            Schema::create('role_assignments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('person_id')->constrained()->cascadeOnDelete();
                $table->foreignId('role_id')->constrained()->cascadeOnDelete();
                $table->date('starts_on')->nullable();
                $table->date('ends_on')->nullable();
                $table->foreignId('event_id')->nullable()->constrained()->cascadeOnDelete();
                $table->datetimes();
            });

            Schema::create('group_role_assignments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('group_id')->constrained()->cascadeOnDelete();
                $table->foreignId('role_id')->constrained()->cascadeOnDelete();
                $table->foreignId('event_id')->nullable()->constrained()->cascadeOnDelete();
                $table->datetimes();
                $table->index(['group_id', 'role_id']);
            });
        });
    }
};
