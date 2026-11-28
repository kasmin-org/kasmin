<?php

use App\Support\Accounting\AccountingDefaults;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Supplier invoices (Eingangsrechnungen, 0.33.0): suppliers of their own (name, address, e-mail, IBAN encrypted), their
 * invoices with number, dates, account, cost centre and receipt, the payments (SEPA file, transfer or cash) and the
 * payables per supplier on the journal lines. The system account "Payables to suppliers" is added to existing charts in
 * the language of the installation; an account of the user with exactly its standard name becomes it instead.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('suppliers')) {
            Schema::create('suppliers', function (Blueprint $table) {
                $table->id();
                $table->string('name', 120)->unique();
                $table->text('address')->nullable();
                $table->string('email', 190)->nullable();
                $table->text('iban')->nullable(); // encrypted
                $table->string('bic', 11)->nullable();
                $table->string('customer_number', 60)->nullable(); // the number of the organisation at the supplier, in the transfer text
                $table->text('note')->nullable();
                $table->boolean('active')->default(true);
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('supplier_invoices')) {
            Schema::create('supplier_invoices', function (Blueprint $table) {
                $table->id();
                $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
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
                $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['supplier_id', 'number']); // one invoice per number and supplier, except cancelled ones (checked by Kasmin)
                $table->index(['status', 'due_on']);
            });
        }
        if (! Schema::hasTable('supplier_payments')) {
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
                $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }
        if (Schema::hasTable('journal_lines') && ! Schema::hasColumn('journal_lines', 'supplier_id')) {
            Schema::table('journal_lines', function (Blueprint $table) {
                $table->unsignedBigInteger('supplier_id')->nullable()->index(); // payables kept per supplier
            });
        }
        if (Schema::hasTable('accounts')) {
            $this->adopt('supplier_payables', 'liability');
            AccountingDefaults::install();
        }
    }

    /** An account of the user with the standard name (in either language) and the type becomes the system account. */
    private function adopt(string $key, string $type): void
    {
        if (DB::table('accounts')->where('system_key', $key)->exists()) {
            return;
        }
        $names = [trans('accounting.defaults.accounts.'.$key, [], 'de'), trans('accounting.defaults.accounts.'.$key, [], 'en')];
        $id = DB::table('accounts')->whereNull('system_key')->where('type', $type)->whereNull('money')->whereIn('name', $names)->orderBy('id')->value('id');
        if ($id !== null) {
            DB::table('accounts')->where('id', $id)->update(['system_key' => $key, 'updated_at' => now()]);
        }
    }
};
