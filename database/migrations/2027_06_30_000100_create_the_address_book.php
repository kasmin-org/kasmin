<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Invoices to organisations (V11, 0.35): the suppliers of the supplier invoices (0.33) become one address book of
 * organisations – firms, organisers, municipalities – each a supplier, a customer or both.
 * - suppliers is renamed to organisations (the foreign keys of supplier_invoices follow the table); every existing entry is a
 *   supplier. New: is_supplier, is_customer, vat_id (UID), contact_person and postal_mail (letters instead of mails, V10).
 * - invoices.organisation_id: an invoice or credit note to an organisation instead of a person; payer_vat_id keeps the VAT
 *   number of the recipient as it was when the invoice was made (an issued invoice never changes).
 * - payments.organisation_id: whose credit a payment is when it is more than an invoice of an organisation.
 * - journal_lines.organisation_id and opening_items.organisation_id: the receivables and credits are kept per organisation
 *   as they are per person (journal_lines.supplier_id stays the supplier of the payables).
 * - outgoing_mails.organisation_id: a mail (invoice, reminder, payment confirmation) to an organisation, in the mail log.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('suppliers') && ! Schema::hasTable('organisations')) {
            Schema::rename('suppliers', 'organisations');
        }
        // The unique index of the names keeps the name of the old table; on SQLite index names are global, so it is renamed
        // there (MariaDB and MySQL name indexes per table; older MariaDB versions cannot rename one).
        if (Schema::getConnection()->getDriverName() === 'sqlite' && Schema::hasTable('organisations')
            && in_array('suppliers_name_unique', array_column(Schema::getIndexes('organisations'), 'name'), true)) {
            Schema::table('organisations', function (Blueprint $table) {
                $table->renameIndex('suppliers_name_unique', 'organisations_name_unique');
            });
        }
        if (Schema::hasTable('organisations') && ! Schema::hasColumn('organisations', 'is_supplier')) {
            Schema::table('organisations', function (Blueprint $table) {
                $table->boolean('is_supplier')->default(false);
                $table->boolean('is_customer')->default(false);
                $table->string('vat_id', 20)->nullable();
                $table->string('contact_person', 120)->nullable();
                $table->boolean('postal_mail')->default(false);
            });
            DB::table('organisations')->update(['is_supplier' => true]); // the suppliers of before
        }
        if (Schema::hasTable('invoices') && ! Schema::hasColumn('invoices', 'organisation_id')) {
            Schema::table('invoices', function (Blueprint $table) {
                $table->foreignId('organisation_id')->nullable()->constrained('organisations')->restrictOnDelete();
                $table->string('payer_vat_id', 20)->nullable();
            });
        }
        if (Schema::hasTable('payments') && ! Schema::hasColumn('payments', 'organisation_id')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->unsignedBigInteger('organisation_id')->nullable()->index();
            });
        }
        if (Schema::hasTable('outgoing_mails') && ! Schema::hasColumn('outgoing_mails', 'organisation_id')) {
            Schema::table('outgoing_mails', function (Blueprint $table) {
                $table->foreignId('organisation_id')->nullable()->constrained('organisations')->nullOnDelete();
            });
        }
        foreach (['journal_lines', 'opening_items'] as $name) {
            if (Schema::hasTable($name) && ! Schema::hasColumn($name, 'organisation_id')) {
                Schema::table($name, function (Blueprint $table) {
                    $table->unsignedBigInteger('organisation_id')->nullable()->index();
                });
            }
        }
    }
};
