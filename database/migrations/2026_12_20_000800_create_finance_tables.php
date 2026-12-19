<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Invoices, payments and the way money goes out: refunds, supplier invoices, expenses, transfers and fixed assets.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('number')->nullable()->unique(); // set when issued (IN03)
            $table->string('type', 12)->default('invoice'); // invoice, credit_note
            $table->foreignId('payer_id')->nullable()->constrained('people')->nullOnDelete();
            $table->foreignId('event_id')->nullable()->constrained()->nullOnDelete();
            $table->string('installment_key', 32)->nullable();
            $table->foreignId('installment_id')->nullable()->constrained('event_installments')->nullOnDelete();
            $table->string('status', 16)->default('draft'); // draft, issued, partially_paid, paid, cancelled, corrected
            $table->string('currency', 3)->default('EUR');
            $table->integer('total_cents')->default(0);
            $table->integer('paid_cents')->default(0);
            $table->string('reference')->nullable()->index(); // structured creditor reference (RF…)
            $table->date('issued_on')->nullable();
            $table->date('due_on')->nullable();
            $table->string('payer_name')->nullable();
            $table->text('payer_address')->nullable();
            $table->foreignId('corrects_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->foreignId('created_by_id')->nullable()->constrained('people')->nullOnDelete();
            $table->foreignId('fee_for_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->foreignId('organisation_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('payer_vat_id', 20)->nullable();
            $table->boolean('fee_waived')->default(false);
            $table->datetimes();
        });

        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('participation_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('person_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description');
            $table->integer('amount_cents'); // after discount
            $table->integer('discount_cents')->default(0);
            $table->string('discount_kind', 12)->nullable(); // sibling, role
            $table->unsignedSmallInteger('sort')->default(0);
            $table->foreignId('membership_type_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('period')->nullable(); // year of the membership fee
            $table->string('discount_label', 200)->nullable();
            $table->unsignedTinyInteger('discount_position')->nullable();
            $table->string('kind', 20)->nullable(); // null = what is charged, cancellation_fee
            $table->unsignedBigInteger('revenue_account_id')->nullable()->index();
            $table->unsignedBigInteger('cost_center_id')->nullable()->index();
            $table->integer('member_discount_cents')->default(0);
            $table->string('member_discount_label', 200)->nullable();
            $table->date('period_starts_on')->nullable();
            $table->date('period_ends_on')->nullable();
            $table->datetimes();
        });

        Schema::create('invoice_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 16); // before_due, overdue
            $table->smallInteger('days'); // days before (positive) or after (negative) the due date
            $table->dateTime('sent_at');
            $table->unique(['invoice_id', 'kind', 'days']);
        });

        Schema::create('bank_imports', function (Blueprint $table) {
            $table->id();
            $table->string('account')->nullable();
            $table->string('file_name');
            $table->json('mapping');
            $table->unsignedInteger('rows')->default(0);
            $table->foreignId('created_by_id')->nullable()->constrained('people')->nullOnDelete();
            $table->datetimes();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->integer('amount_cents');
            $table->date('paid_on');
            $table->string('method', 12)->default('bank'); // bank, cash, other
            $table->string('reference')->nullable();
            $table->string('payer_name')->nullable();
            $table->string('iban', 34)->nullable();
            $table->foreignId('bank_import_id')->nullable()->constrained()->nullOnDelete();
            $table->string('hash', 64)->nullable()->unique(); // duplicate detection of bank rows (PY01)
            $table->string('match', 12)->default('manual'); // auto, suggested, manual, unmatched
            $table->foreignId('suggested_invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->text('note')->nullable();
            $table->foreignId('created_by_id')->nullable()->constrained('people')->nullOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('payments')->nullOnDelete(); // part of a split transfer
            $table->foreignId('booked_account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->foreignId('booked_cost_center_id')->nullable()->constrained('cost_centers')->nullOnDelete();
            $table->date('booked_on')->nullable();
            $table->string('booked_text', 250)->nullable();
            $table->date('move_due_on')->nullable();
            $table->foreignId('payer_id')->nullable()->constrained('people')->nullOnDelete(); // whose credit it is (R22)
            $table->unsignedBigInteger('organisation_id')->nullable()->index();
            $table->datetimes();
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payer_id')->nullable()->constrained('people')->nullOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete(); // the credit that is paid back
            $table->unsignedInteger('amount_cents');
            $table->string('currency', 3)->default('EUR');
            $table->string('iban', 34)->nullable();
            $table->string('payer_name')->nullable();
            $table->string('reason');
            $table->string('status', 10)->default('proposed'); // proposed, done, declined
            $table->date('done_on')->nullable();
            $table->foreignId('decided_by_id')->nullable()->constrained('people')->nullOnDelete();
            $table->datetimes();
        });

        Schema::create('supplier_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained('organisations')->restrictOnDelete();
            $table->string('number', 60); // the number the supplier gave the invoice
            $table->date('issued_on');
            $table->date('due_on')->nullable();
            $table->bigInteger('amount_cents');
            $table->foreignId('account_id')->constrained()->restrictOnDelete(); // an expense account, or an asset account for a fixed asset
            $table->foreignId('cost_center_id')->nullable()->constrained()->nullOnDelete();
            $table->string('text', 250);
            $table->string('receipt_path')->nullable();
            $table->string('status', 16)->default('open'); // open, partially_paid, paid, cancelled
            $table->bigInteger('paid_cents')->default(0);
            $table->bigInteger('cancelled_cents')->default(0);
            $table->date('cancelled_on')->nullable();
            $table->text('cancel_reason')->nullable();
            $table->foreignId('created_by_id')->nullable()->constrained('people')->nullOnDelete();
            $table->unsignedBigInteger('event_id')->nullable()->index();
            $table->datetimes();
            $table->index(['status', 'due_on']);
            $table->index(['supplier_id', 'number']);
        });

        Schema::create('supplier_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_invoice_id')->constrained()->restrictOnDelete();
            $table->bigInteger('amount_cents');
            $table->date('paid_on');
            $table->foreignId('account_id')->constrained()->restrictOnDelete(); // bank or cash paid from
            $table->string('method', 8); // sepa (in a SEPA file), transfer (paid in online banking, by direct debit), cash
            $table->text('iban')->nullable(); // encrypted copy of the IBAN of the supplier at the payment
            $table->date('reversed_on')->nullable();
            $table->text('reversal_reason')->nullable();
            $table->foreignId('created_by_id')->nullable()->constrained('people')->nullOnDelete();
            $table->datetimes();
        });

        Schema::create('fixed_assets', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->date('acquired_on');
            $table->bigInteger('cost_cents');
            $table->unsignedSmallInteger('useful_life_years');
            $table->foreignId('account_id')->constrained()->restrictOnDelete(); // the asset account
            $table->foreignId('depreciation_account_id')->constrained('accounts')->restrictOnDelete(); // the expense account
            $table->foreignId('cost_center_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('supplier_invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->string('acquisition', 8)->default('existing'); // invoice, booking (typed by Kasmin from the form), existing (booked otherwise)
            $table->unsignedBigInteger('acquisition_entry_id')->nullable(); // the booking Kasmin typed in for the acquisition
            $table->bigInteger('opening_value_cents')->nullable(); // book value on the first day of the accounting (bought before)
            $table->date('disposed_on')->nullable();
            $table->bigInteger('disposal_proceeds_cents')->nullable();
            $table->foreignId('disposal_account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->text('disposal_note')->nullable();
            $table->text('note')->nullable();
            $table->foreignId('created_by_id')->nullable()->constrained('people')->nullOnDelete();
            $table->datetimes();
            $table->index(['disposed_on', 'acquired_on']);
        });

        Schema::create('event_flat_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->bigInteger('amount_cents'); // per unit
            $table->string('unit', 30)->nullable(); // km, day, night, hour, piece, once
            $table->foreignId('account_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('cost_center_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('sort')->default(0);
            $table->datetimes();
            $table->index(['event_id', 'sort']);
        });

        Schema::create('advances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained()->restrictOnDelete();
            $table->bigInteger('amount_cents');
            $table->date('paid_on');
            $table->foreignId('account_id')->constrained()->restrictOnDelete(); // bank or cash paid from
            $table->string('purpose', 250)->nullable();
            $table->bigInteger('returned_cents')->default(0);
            $table->date('settled_on')->nullable();
            $table->date('cancelled_on')->nullable();
            $table->foreignId('created_by_id')->nullable()->constrained('people')->nullOnDelete();
            $table->bigInteger('written_off_cents')->default(0);
            $table->text('write_off_reason')->nullable();
            $table->datetimes();
        });

        Schema::create('expense_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->constrained()->restrictOnDelete();
            $table->foreignId('submitted_by_id')->nullable()->constrained('people')->nullOnDelete();
            $table->date('date');
            $table->bigInteger('amount_cents');
            $table->string('purpose', 250);
            $table->foreignId('account_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('cost_center_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('event_id')->nullable()->constrained()->nullOnDelete();
            $table->string('receipt_path')->nullable();
            $table->boolean('flat')->default(false);
            $table->string('status', 12)->default('submitted'); // submitted, approved, rejected, paid, donated, settled
            $table->text('iban')->nullable(); // encrypted copy at the time of the payout
            $table->string('account_holder', 120)->nullable();
            $table->foreignId('advance_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('decided_by_id')->nullable()->constrained('people')->nullOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->text('reason')->nullable();
            $table->foreignId('paid_from_account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->date('paid_on')->nullable();
            $table->string('flat_rate', 80)->nullable();
            $table->boolean('waived')->default(false);
            $table->boolean('advance_rest')->default(false);
            $table->dateTime('receipt_deleted_at')->nullable();
            $table->foreignId('event_flat_rate_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('quantity', 10, 2)->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->datetimes();
            $table->index(['status', 'person_id']);
        });

        Schema::create('transfer_batches', function (Blueprint $table) {
            $table->id();
            $table->string('message_id', 35)->unique(); // the identifier of the SEPA file
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->date('execution_on');
            $table->bigInteger('total_cents');
            $table->unsignedInteger('count');
            $table->string('kind', 20); // expense_claims, supplier_invoices
            $table->foreignId('created_by_id')->nullable()->constrained('people')->nullOnDelete();
            $table->datetimes();
        });

        Schema::create('transfer_batch_entries', function (Blueprint $table) {
            $table->foreignId('transfer_batch_id')->constrained('transfer_batches')->cascadeOnDelete();
            $table->foreignId('journal_entry_id')->constrained()->cascadeOnDelete();
            $table->primary(['transfer_batch_id', 'journal_entry_id']);
        });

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
            $table->foreignId('matched_by_id')->nullable()->constrained('people')->nullOnDelete();
            $table->dateTime('matched_at')->nullable();
            $table->datetimes();
            $table->index(['status', 'booked_on']);
        });

        Schema::create('outgoing_payment_entries', function (Blueprint $table) {
            $table->foreignId('outgoing_payment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('journal_entry_id')->unique()->constrained()->cascadeOnDelete(); // a booking is confirmed by one line
            $table->primary(['outgoing_payment_id', 'journal_entry_id']);
        });

        Schema::create('document_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->unique();
            $table->string('kind', 16); // invoice, letter
            $table->string('design', 40);
            $table->json('page')->nullable();
            $table->json('blocks')->nullable();
            $table->dateTime('edited_at')->nullable(); // null: a standard template as Kasmin made it
            $table->foreignId('created_by_id')->nullable()->constrained('people')->nullOnDelete();
            $table->datetimes();
        });
    }
};
