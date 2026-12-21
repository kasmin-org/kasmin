<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Accounting: the chart of accounts, funds, cost centres, periods and the journal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_groups', function (Blueprint $table) {
            $table->id();
            $table->string('type', 16); // asset, liability, equity, income, expense
            $table->string('name', 120);
            $table->unsignedInteger('sort')->default(0);
            $table->string('system_key', 32)->nullable(); // a standard group (never shown)
            $table->datetimes();
            $table->unique(['type', 'name']);
        });

        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->nullable();
            $table->string('name', 120)->unique();
            $table->string('type', 16); // asset, liability, equity, income, expense
            $table->foreignId('account_group_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('money', 8)->nullable(); // bank, cash
            $table->string('iban', 42)->nullable();
            $table->string('system_key', 32)->nullable()->unique();
            $table->boolean('active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->datetimes();
        });

        Schema::create('funds', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->unique();
            $table->boolean('is_default')->default(false);
            $table->foreignId('account_id')->nullable()->constrained()->nullOnDelete(); // bank or cash account to compare with
            $table->text('note')->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->datetimes();
        });

        Schema::create('cost_centers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->unique();
            $table->boolean('is_default')->default(false);
            $table->boolean('carries')->default(true); // carries its result into a fund, or is allocated
            $table->foreignId('fund_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('active')->default(true); // inactive: not offered for new bookings and documents
            $table->datetimes();
        });

        Schema::create('periods', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->date('starts_on')->unique();
            $table->date('ends_on')->unique();
            $table->string('status', 8)->default('open'); // open, closed
            $table->dateTime('closed_at')->nullable();
            $table->foreignId('closed_by_id')->nullable()->constrained('people')->nullOnDelete();
            $table->text('reopened_reason')->nullable();
            $table->datetimes();
        });

        Schema::create('allocation_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('period_id')->constrained()->cascadeOnDelete();
            $table->foreignId('source_cost_center_id')->constrained('cost_centers')->cascadeOnDelete();
            $table->foreignId('target_cost_center_id')->constrained('cost_centers')->cascadeOnDelete();
            $table->string('kind', 8); // fixed, percent, share, rest
            $table->unsignedBigInteger('value')->default(0); // cents (fixed) or basis points (percent)
            $table->unique(['period_id', 'source_cost_center_id', 'target_cost_center_id']);
        });

        Schema::create('budgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('period_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cost_center_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->bigInteger('amount_cents'); // income positive, costs negative: the rows of a cost centre add up to its planned result
            $table->unique(['period_id', 'cost_center_id', 'account_id']);
        });

        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('number')->unique();
            $table->date('date')->index();
            $table->string('text', 250);
            $table->string('receipt', 120)->nullable();
            $table->string('receipt_path')->nullable();
            $table->string('kind', 32)->default('manual');
            $table->string('source_type', 40)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->foreignId('reverses_id')->nullable()->unique()->constrained('journal_entries')->nullOnDelete(); // one reversal per booking
            $table->foreignId('period_closing_id')->nullable()->constrained('periods')->nullOnDelete();
            $table->foreignId('created_by_id')->nullable()->constrained('people')->nullOnDelete();
            $table->dateTime('receipt_deleted_at')->nullable();
            $table->datetimes();
            $table->index(['source_type', 'source_id', 'kind']);
        });

        Schema::create('journal_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_entry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('debit_cents')->default(0);
            $table->unsignedBigInteger('credit_cents')->default(0);
            $table->foreignId('cost_center_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('fund_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('person_id')->nullable()->constrained()->nullOnDelete();
            $table->string('text', 250)->nullable();
            $table->unsignedBigInteger('supplier_id')->nullable()->index(); // payables kept per supplier
            $table->unsignedBigInteger('event_id')->nullable()->index();
            $table->unsignedBigInteger('deferred_account_id')->nullable()->index();
            $table->unsignedBigInteger('organisation_id')->nullable()->index();
            $table->date('deferred_until')->nullable();
            $table->index(['account_id', 'cost_center_id']);
        });

        // The note at a booking whose account or cost centre was changed afterwards (LineChanges): kept as long as the booking,
        // never changed and not deleted by the retention of the audit log. The names are kept as they were.
        Schema::create('journal_line_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_entry_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('journal_line_id')->index();
            $table->string('field', 16); // account, cost_center
            $table->unsignedBigInteger('old_id')->nullable();
            $table->unsignedBigInteger('new_id');
            $table->string('old_name', 255)->nullable();
            $table->string('new_name', 255);
            $table->string('reason', 250);
            $table->string('batch', 36)->index(); // the changes made together in one go
            $table->foreignId('changed_by_id')->nullable()->constrained('people')->nullOnDelete();
            $table->string('changed_by_name', 255)->nullable();
            $table->dateTime('changed_at');
        });

        Schema::create('opening_items', function (Blueprint $table) {
            $table->id();
            $table->string('source_type', 40);
            $table->unsignedBigInteger('source_id');
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->foreignId('person_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('cost_center_id')->nullable()->constrained()->nullOnDelete();
            $table->bigInteger('cents'); // debit positive, credit negative
            $table->string('text', 250)->nullable();
            $table->dateTime('created_at')->nullable();
            $table->unsignedBigInteger('organisation_id')->nullable()->index();
            $table->index(['source_type', 'source_id']);
        });
    }
};
