<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Bank reconciliation of outgoing payments (0.33.0): the outgoing lines of an imported bank statement, the bookings each
 * one confirms (a payout counts as paid when it is triggered; the line only confirms its booking), and the SEPA files
 * Kasmin made, so that a line with the total of a whole file is recognised.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('outgoing_payments')) {
            Schema::create('outgoing_payments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('bank_import_id')->nullable()->index();
                $table->foreignId('account_id')->constrained()->restrictOnDelete(); // the bank account of the statement
                $table->date('booked_on');
                $table->bigInteger('amount_cents'); // what left the account, positive
                $table->string('reference', 250)->nullable();
                $table->string('name', 250)->nullable();
                $table->text('iban')->nullable(); // encrypted
                $table->string('hash', 64)->unique(); // the same line imported twice is recognised
                $table->string('status', 12)->default('unmatched'); // unmatched, suggested, matched, ignored
                $table->string('match', 10)->nullable(); // auto, confirmed, manual, booked
                $table->boolean('auto_match')->default(true); // false after a reset: only suggestions, never matched by itself again
                $table->text('suggestion')->nullable(); // ids of the bookings suggested (JSON, read in PHP)
                $table->string('note', 250)->nullable();
                $table->foreignId('matched_by_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('matched_at')->nullable();
                $table->timestamps();
                $table->index(['status', 'booked_on']);
            });
        }
        if (! Schema::hasTable('outgoing_payment_entries')) {
            Schema::create('outgoing_payment_entries', function (Blueprint $table) {
                $table->foreignId('outgoing_payment_id')->constrained()->cascadeOnDelete();
                $table->foreignId('journal_entry_id')->unique()->constrained()->cascadeOnDelete(); // a booking is confirmed by one line
                $table->primary(['outgoing_payment_id', 'journal_entry_id']);
            });
        }
        if (! Schema::hasTable('transfer_batches')) {
            Schema::create('transfer_batches', function (Blueprint $table) {
                $table->id();
                $table->string('message_id', 35)->unique(); // the identifier of the SEPA file
                $table->foreignId('account_id')->constrained()->restrictOnDelete();
                $table->date('execution_on');
                $table->bigInteger('total_cents');
                $table->unsignedInteger('count');
                $table->string('kind', 20); // expense_claims, supplier_invoices
                $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('transfer_batch_entries')) {
            Schema::create('transfer_batch_entries', function (Blueprint $table) {
                $table->foreignId('transfer_batch_id')->constrained()->cascadeOnDelete();
                $table->foreignId('journal_entry_id')->constrained()->cascadeOnDelete();
                $table->primary(['transfer_batch_id', 'journal_entry_id']);
            });
        }
    }
};
